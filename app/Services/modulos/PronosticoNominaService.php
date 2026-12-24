<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\PronosticoNominaRepository;
use App\repositories\modulos\RolPagoRepository;

/**
 * Pestaña Nómina de Pronósticos: lo que costará cada mes. Solo lectura y solo totales: nunca
 * devuelve el sueldo de una persona.
 *
 * Una nómina no se pronostica como las ventas: se sabe quién trabaja y cuánto gana. Por eso
 * cada mes se calcula con el mismo motor de Roles de Pago (RolCalculoService) sobre las
 * fichas de hoy, más el promedio de lo que varía (horas extra, comisiones, vacaciones) según
 * los roles del último año. Los meses que ya tienen rol usan ese rol.
 *
 * Costo del mes = ingresos del rol + lo que la empresa paga al IESS (aporte patronal y fondos
 * de reserva por planilla). Los décimos acumulados salen aparte, en el mes en que se pagan.
 */
class PronosticoNominaService
{
    /** Meses cerrados que se leen: el último año, y con ellos el período de cualquier décimo. */
    private const MESES_ATRAS = 13;

    /** Desde qué diferencia (%) entre el último rol y lo estimado se avisa. */
    private const DIFERENCIA_AVISO = 15.0;

    private const SUMAN = ['personas', 'rol', 'iess', 'decimos', 'total', 'apartar'];

    /** @var array<int,array> tarifas por año */
    private array $salarios = [];

    public function __construct(
        private RolPagoRepository $roles,
        private PronosticoNominaRepository $repo,
        private RolCalculoService $motor = new RolCalculoService(),
        private DecimoTerceroCalculoService $tercero = new DecimoTerceroCalculoService(),
        private DecimoCuartoCalculoService $cuarto = new DecimoCuartoCalculoService()
    ) {
    }

    public static function crear(): self
    {
        return new self(new RolPagoRepository(), new PronosticoNominaRepository());
    }

    /**
     * @param int[] $idsEmpresa
     * @param array<string,float> $ventas 'AAAA-MM' => venta real o pronosticada; vacío = sin comparar
     */
    public function pronostico(array $idsEmpresa, int $horizonte, array $ventas, string $hoy): array
    {
        $mesActual = substr($hoy, 0, 7);
        $meses = $historia = $decimos = [];
        $avisos = ['sin_periodo' => 0, 'sin_sueldo' => 0];
        $conRoles = false;
        $empleados = 0;
        foreach ($idsEmpresa as $id) {
            $x = $this->deEmpresa((int) $id, $mesActual, $horizonte);
            $empleados += $x['empleados'];
            $conRoles = $conRoles || $x['historia'] !== [];
            foreach ($avisos as $k => $n) {
                $avisos[$k] = $n + $x['avisos'][$k];
            }
            $meses    = self::sumar($meses, $x['meses']);
            $historia = self::sumar($historia, $x['historia']);
            foreach ($x['decimos'] as $k => $d) {
                $decimos[$k] = isset($decimos[$k])
                    ? ['valor' => round($decimos[$k]['valor'] + $d['valor'], 2), 'personas' => $decimos[$k]['personas'] + $d['personas']] + $d + $decimos[$k]
                    : $d;
            }
        }
        ksort($historia);
        ksort($decimos);

        $filas    = $this->conVenta($meses, $ventas);
        $historia = $this->conVenta(array_slice($historia, -12, null, true), $ventas);
        $out = [
            'estado'   => $empleados > 0 ? 'ok' : 'sin_empleados',
            'filas'    => $filas,
            'historia' => $historia,
            'decimos'  => array_map(static fn (array $d): array => $d + ['faltan' => self::mesesEntre($mesActual, $d['clave'])], array_values($decimos)),
            'avisos'   => $avisos + ['sin_roles' => !$conRoles, 'diferencia' => self::diferencia($historia, $filas)],
            'sbu'      => $this->basicoDesactualizado(PronosticoCalculo::sumarMeses($mesActual, $horizonte)),
        ];
        if ($out['estado'] !== 'ok') {
            return $out;
        }

        $costo = $vendido = 0.0;
        foreach ($filas as $f) {
            if ($f['venta'] !== null && $f['venta'] > 0) {
                $costo   += $f['rol'] + $f['iess'] + $f['apartar'];
                $vendido += $f['venta'];
            }
        }
        $pesado = $filas[0];
        foreach ($filas as $f) {
            $pesado = $f['total'] > $pesado['total'] ? $f : $pesado;
        }
        return $out + [
            'horizonte' => $horizonte,
            'mes'       => ['nombre' => $filas[0]['mes'], 'costo' => round($filas[0]['rol'] + $filas[0]['iess'], 2)],
            'apartar'   => $filas[1]['apartar'],
            'pesado'    => ['nombre' => $pesado['mes'], 'total' => $pesado['total'], 'decimos' => $pesado['decimos']],
            'peso'      => $vendido > 0 ? round($costo / $vendido * 100, 1) : null,
        ];
    }

    /** Todo lo de una empresa: meses desde el actual, roles cerrados y décimos por venir. */
    private function deEmpresa(int $idEmpresa, string $mesActual, int $horizonte): array
    {
        $desde = PronosticoCalculo::sumarMeses($mesActual, -self::MESES_ATRAS);
        $ultimo = PronosticoCalculo::sumarMeses($mesActual, max(12, $horizonte));
        $inicio = $desde . '-01';
        $fin    = date('Y-m-t', (int) strtotime($ultimo . '-01'));

        $empleados = $this->roles->getEmpleadosActivos($idEmpresa, $inicio, $fin);
        $ids       = array_map(static fn (array $e): int => (int) $e['id'], $empleados);
        $fijos     = $this->roles->getRubrosFijosMasivo($idEmpresa, $ids);
        $regiones  = $this->repo->getRegiones($idEmpresa);
        $calculados = $this->repo->getDecimosCalculados($idEmpresa, (int) substr($desde, 0, 4));

        $lineas = []; // [mes][empleado]
        foreach ($this->repo->getLineasRol($idEmpresa, $desde, $ultimo) as $l) {
            $lineas[(string) $l['mes']][(int) $l['id_empleado']] = $l;
        }
        $variable = $this->variableHabitual($lineas, $fijos, $mesActual);

        // Lo que daría el rol de cada empleado y mes con su ficha de hoy.
        $estimado = $periodos = [];
        $sinSueldo = 0;
        foreach ($empleados as $e) {
            $id = (int) $e['id'];
            $periodos[$id] = json_decode((string) ($e['periodos_json'] ?? ''), true) ?: [];
            $vigente = false;
            for ($m = $desde; $m <= $ultimo; $m = PronosticoCalculo::sumarMeses($m, 1)) {
                $x = $this->estimar($e, $periodos[$id], $m, $fijos[$id] ?? [], $m >= $mesActual ? ($variable[$id] ?? [0.0, 0.0]) : [0.0, 0.0]);
                if ($x !== null) {
                    $estimado[$m][$id] = $x;
                    $vigente = $vigente || $m >= $mesActual;
                }
            }
            $sinSueldo += $vigente && (float) $e['sueldo_base'] <= 0 ? 1 : 0;
        }

        $decimos = $this->decimos($empleados, $periodos, $regiones, $lineas, $estimado, $calculados, $desde, $mesActual, $ultimo);
        $pagoMes = [];
        foreach ($decimos as $d) {
            $pagoMes[$d['clave']] = ($pagoMes[$d['clave']] ?? 0.0) + $d['valor'];
        }

        $meses = [];
        $hasta = PronosticoCalculo::sumarMeses($mesActual, $horizonte);
        for ($m = $mesActual; $m <= $hasta; $m = PronosticoCalculo::sumarMeses($m, 1)) {
            $real = isset($lineas[$m]);
            $meses[$m] = ['tipo' => $real ? 'Rol generado' : 'Estimado'] + $this->mes($m, $real ? $lineas[$m] : $estimado[$m] ?? [], $pagoMes[$m] ?? 0.0);
        }
        $historia = [];
        foreach ($lineas as $m => $filas) {
            if ($m < $mesActual) {
                $historia[$m] = $this->mes($m, $filas, $pagoMes[$m] ?? 0.0);
            }
        }
        return [
            'empleados' => array_sum(array_column($meses, 'personas')),
            'meses'     => $meses,
            'historia'  => $historia,
            'decimos'   => array_filter($decimos, static fn (array $d): bool => $d['clave'] >= $mesActual),
            'avisos'    => [
                'sin_periodo' => count($this->roles->getEmpleadosActivosSinPeriodo($idEmpresa, $mesActual . '-01', date('Y-m-t', (int) strtotime($mesActual . '-01')))),
                'sin_sueldo'  => $sinSueldo,
            ],
        ];
    }

    /**
     * Rol de un empleado en un mes, con la forma de una línea de getLineasRol(); null si no
     * trabaja ese mes.
     *
     * @param array{0:float,1:float} $variable lo que varía al mes: [gravado, no gravado]
     */
    private function estimar(array $e, array $periodos, string $mes, array $fijos, array $variable): ?array
    {
        [$anio, $n] = [(int) substr($mes, 0, 4), (int) substr($mes, 5, 2)];
        $inicio = $mes . '-01';
        $fin    = date('Y-m-t', (int) strtotime($inicio));
        $tramos = array_values(array_filter($periodos, static fn (array $p): bool => substr((string) $p['i'], 0, 10) <= $fin
            && (empty($p['s']) || substr((string) $p['s'], 0, 10) >= $inicio)));
        $dias = $tramos ? RolPagoService::diasTrabajadosMes($anio, $n, $tramos) : 0;
        if ($dias <= 0) {
            return null;
        }
        $e['fondos_reserva_aplica'] = RolPagoService::cumplioAnioServicio($anio, $n, $tramos);
        $novedades = [];
        foreach ([[$variable[0], true], [$variable[1], false]] as [$valor, $gravado]) {
            if (abs($valor) >= 0.005) {
                $novedades[] = ['id' => 0, 'tipo_codigo' => '1', 'tipo_nombre' => 'Variable', 'valor' => $valor * $dias / 30, 'aporta_iess' => $gravado];
            }
        }
        $c = $this->motor->calcular($e, 'MENSUAL', $this->salario($anio), $fijos, $novedades, 0.0, 0.0, $dias);
        if ($c['total_ingresos'] <= 0) {
            return null;
        }
        $gravada = 0.0;
        foreach ($c['rubros'] as $r) {
            $gravada += $r['tipo'] === 'ingreso' && $r['aporta_iess'] ? $r['valor'] : 0.0;
        }
        return [
            'dias' => $dias, 'ingresos' => $c['total_ingresos'], 'patronal' => $c['aporte_patronal'], 'gravada' => $gravada,
            'decimo_tercero' => $e['decimo_tercero'], 'decimo_cuarto' => $e['decimo_cuarto'], 'fondos_reserva' => $e['fondos_reserva'],
        ];
    }

    /**
     * Promedio mensual de lo que no sale de la ficha, por empleado, en sus roles del último año.
     * De un rol migrado solo se cuenta lo que supera a los rubros fijos: vienen en un solo total.
     *
     * @return array<int, array{0:float,1:float}> [gravado, no gravado]
     */
    private function variableHabitual(array $lineas, array $fijos, string $mesActual): array
    {
        krsort($lineas);
        $suma = $veces = [];
        $primero = PronosticoCalculo::sumarMeses($mesActual, -12);
        foreach ($lineas as $mes => $filas) {
            if ($mes < $primero || $mes > $mesActual) {
                continue;
            }
            foreach ($filas as $id => $l) {
                $fijo = [0.0, 0.0];
                foreach ((float) $l['migrado'] != 0.0 ? ($fijos[$id] ?? []) : [] as $f) {
                    if (($f['tipo'] ?? '') === 'ingreso' && in_array(strtolower(trim((string) $f['frecuencia'])), ['', 'rol', 'mensual'], true)) {
                        $fijo[self::si($f['aporta_iess']) ? 0 : 1] += (float) $f['valor'];
                    }
                }
                $migrado = [(float) $l['migrado_gravado'], (float) $l['migrado'] - (float) $l['migrado_gravado']];
                $propio  = [(float) $l['variable_gravada'], (float) $l['variable'] - (float) $l['variable_gravada']];
                foreach ([0, 1] as $i) {
                    $suma[$id][$i] = ($suma[$id][$i] ?? 0.0) + $propio[$i] + max(0.0, $migrado[$i] - $fijo[$i]);
                }
                $veces[$id] = ($veces[$id] ?? 0) + 1;
            }
        }
        foreach ($suma as $id => $s) {
            $suma[$id] = [round($s[0] / $veces[$id], 2), round($s[1] / $veces[$id], 2)];
        }
        return $suma;
    }

    /** Totales de un mes a partir de sus líneas (reales o estimadas). */
    private function mes(string $mes, array $lineas, float $decimos): array
    {
        $salario = $this->salario((int) substr($mes, 0, 4));
        $pctFondo = (float) ($salario['fondo_reserva'] ?? 0) ?: 8.33;
        $rol = $iess = $apartar = 0.0;
        foreach ($lineas as $l) {
            $rol  += (float) $l['ingresos'];
            $iess += (float) $l['patronal'] + ($l['fondos_reserva'] === 'planilla' ? round((float) $l['gravada'] * $pctFondo / 100, 2) : 0.0);
            $apartar += self::acumula($l['decimo_tercero']) ? (float) $l['gravada'] / 12 : 0.0;
            $apartar += self::acumula($l['decimo_cuarto']) ? (float) ($salario['sbu'] ?? 0) / 12 * min(30.0, (float) $l['dias']) / 30 : 0.0;
        }
        return [
            'personas' => count($lineas), 'rol' => round($rol, 2), 'iess' => round($iess, 2), 'decimos' => round($decimos, 2),
            'total' => round($rol + $iess + $decimos, 2), 'apartar' => round($apartar, 2),
        ];
    }

    /**
     * Décimos acumulados de los meses pedidos. Manda el ya calculado en su módulo; si no, se
     * estima con las mismas reglas: el 13.º, lo gravado de diciembre a noviembre ÷ 12 (con los
     * roles que haya y la ficha en los demás meses); el 14.º, el básico por días trabajados.
     */
    private function decimos(array $empleados, array $periodos, array $regiones, array $lineas, array $estimado, array $calculados, string $desde, string $mesActual, string $ultimo): array
    {
        $out = [];
        $poner = function (string $clave, string $nombre, string $limite, callable $valorDe) use (&$out, $empleados, $calculados, $desde, $mesActual, $ultimo): void {
            $mes = substr($limite, 0, 7);
            if ($mes < $desde || $mes > $ultimo) {
                return;
            }
            $hecho = $calculados[$clave] ?? null;
            if ($hecho === null && $mes < $mesActual) {
                return; // de un mes pasado solo se muestra lo que se calculó de verdad
            }
            $valor = $personas = 0;
            if ($hecho === null) {
                foreach ($empleados as $e) {
                    $v = $valorDe($e);
                    $valor += $v;
                    $personas += $v > 0 ? 1 : 0;
                }
            }
            $d = $hecho ?? ['valor' => round((float) $valor, 2), 'personas' => $personas];
            if ($d['valor'] > 0) {
                $out[$mes . ':' . $clave] = $d + ['clave' => $mes, 'decimo' => $nombre, 'limite' => date('d-m-Y', (int) strtotime($limite)),
                    'origen' => $hecho !== null ? 'Ya calculado' : 'Estimado'];
            }
        };
        for ($anio = (int) substr($desde, 0, 4); $anio <= (int) substr($ultimo, 0, 4); $anio++) {
            $p = $this->tercero->periodoNacional($anio);
            $poner('13:' . $anio, 'Décimo tercero ' . $anio, $p['fecha_limite'], function (array $e) use ($p, $lineas, $estimado): float {
                $id = (int) $e['id'];
                $ganado = 0.0;
                for ($m = substr($p['fecha_desde'], 0, 7); $m <= substr($p['fecha_hasta'], 0, 7); $m = PronosticoCalculo::sumarMeses($m, 1)) {
                    $ganado += (float) ($lineas[$m][$id]['gravada'] ?? $estimado[$m][$id]['gravada'] ?? 0);
                }
                return self::acumula($e['decimo_tercero']) ? $this->tercero->valor($ganado, false) : 0.0;
            });
            foreach (['costa_insular' => 'Costa y Galápagos', 'sierra_amazonia' => 'Sierra y Oriente'] as $grupo => $region) {
                $p = $this->cuarto->periodoPorRegion($grupo, $anio);
                $sbu = (float) ($this->salario($anio)['sbu'] ?? 0);
                $poner("14:{$anio}:{$grupo}", "Décimo cuarto {$anio}, {$region}", $p['fecha_limite'], function (array $e) use ($p, $grupo, $sbu, $periodos, $regiones): float {
                    $id = (int) $e['id'];
                    if (!self::acumula($e['decimo_cuarto']) || $this->cuarto->grupoRegion($regiones[$id] ?? '') !== $grupo) {
                        return 0.0;
                    }
                    $tramos = array_map(static fn (array $t): array => ['fecha_ingreso' => (string) $t['i'], 'fecha_salida' => $t['s'] ?? null], $periodos[$id]);
                    return $this->cuarto->valor($sbu, $this->cuarto->diasLaborados($tramos, $p['fecha_desde'], $p['fecha_hasta']), false);
                });
            }
        }
        return $out;
    }

    private static function mesesEntre(string $a, string $b): int
    {
        return ((int) substr($b, 0, 4) - (int) substr($a, 0, 4)) * 12 + (int) substr($b, 5, 2) - (int) substr($a, 5, 2);
    }

    /** Vacío = ficha sin la opción puesta: se acumula, igual que en las provisiones del rol. */
    private static function acumula(?string $modo): bool
    {
        return !in_array((string) $modo, ['mensualiza', 'no_recibe'], true);
    }

    private static function si(mixed $v): bool
    {
        return is_bool($v) ? $v : in_array(strtolower((string) $v), ['1', 't', 'true', 'si', 'sí'], true);
    }

    private function salario(int $anio): array
    {
        return $this->salarios[$anio] ??= $this->roles->getSalario($anio);
    }

    /** Si aún no está cargado el básico del último año mostrado: con cuál se calculó. */
    private function basicoDesactualizado(string $ultimoMes): ?array
    {
        $anio = (int) substr($ultimoMes, 0, 4);
        $s = $this->salario($anio);
        return (int) ($s['ano'] ?? $anio) < $anio ? ['anio' => (int) $s['ano'], 'valor' => (float) $s['sbu']] : null;
    }

    /** Suma, mes a mes, los totales de varios establecimientos. */
    private static function sumar(array $a, array $b): array
    {
        foreach ($b as $mes => $x) {
            if (!isset($a[$mes])) {
                $a[$mes] = $x;
                continue;
            }
            foreach (self::SUMAN as $k) {
                $a[$mes][$k] = round($a[$mes][$k] + $x[$k], 2);
            }
            $a[$mes]['personas'] = (int) $a[$mes]['personas'];
            if (isset($x['tipo']) && $x['tipo'] !== $a[$mes]['tipo']) {
                $a[$mes]['tipo'] = 'Estimado';
            }
        }
        return $a;
    }

    /** Pone nombre, venta y qué parte de ella es la nómina (con los décimos repartidos por mes). */
    private function conVenta(array $meses, array $ventas): array
    {
        $out = [];
        foreach ($meses as $mes => $x) {
            $venta = isset($ventas[$mes]) ? round((float) $ventas[$mes], 2) : null;
            $out[] = ['clave' => (string) $mes, 'mes' => PronosticosService::nombreMes((string) $mes)] + $x + [
                'venta' => $venta,
                'peso'  => $venta !== null && $venta > 0 ? round(($x['rol'] + $x['iess'] + $x['apartar']) / $venta * 100, 1) : null,
            ];
        }
        return $out;
    }

    /** El último rol contra el primer mes estimado, si se apartan bastante. */
    private static function diferencia(array $historia, array $filas): ?array
    {
        $real = $historia ? $historia[count($historia) - 1] : null;
        foreach ($filas as $f) {
            if ($f['tipo'] !== 'Estimado') {
                $real = $f;
                continue;
            }
            if ($real === null || $real['rol'] + $real['iess'] <= 0) {
                return null;
            }
            $antes = $real['rol'] + $real['iess'];
            $ahora = $f['rol'] + $f['iess'];
            $pct   = round(($ahora / $antes - 1) * 100, 1);
            return abs($pct) >= self::DIFERENCIA_AVISO
                ? ['mes' => $real['mes'], 'real' => round($antes, 2), 'estimado' => round($ahora, 2), 'pct' => $pct] : null;
        }
        return null;
    }
}
