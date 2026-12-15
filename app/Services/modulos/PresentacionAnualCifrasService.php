<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\EstadosFinancierosRepository;
use App\Services\ReportService;

/**
 * Calcula la copia fija de las cifras de una presentación anual: los cuatro estados del año
 * y del año anterior, con los MISMOS cálculos del reporte en pantalla (EstadosFinancierosService):
 *
 *  - Situación financiera y Resultados: todas las cuentas (nivel 5) de los dos años, juntas
 *    por código; el nivel que se muestra se elige al imprimir.
 *  - Cambios en el patrimonio: la matriz Supercías del año (ya trae el saldo inicial).
 *  - Flujos de efectivo: los casilleros Supercías del año y del año anterior.
 *
 * Toda la empresa (sin centro de costo ni proyecto). Si el ECP o el EFE no se pueden
 * calcular (mapeo Supercías incompleto), se guarda el motivo y lo demás sigue.
 */
class PresentacionAnualCifrasService
{
    public const VERSION = 1;

    public function __construct(
        private ?EstadosFinancierosService $ef = null
    ) {
        $this->ef ??= new EstadosFinancierosService(new EstadosFinancierosRepository(), new ReportService());
    }

    public function calcular(int $idEmpresa, int $anio): array
    {
        $ant = $anio - 1;
        [$ini, $fin] = ["{$anio}-01-01", "{$anio}-12-31"];
        [$iniAnt, $finAnt] = ["{$ant}-01-01", "{$ant}-12-31"];

        $esf = $this->ef->getEstadoSituacionFinanciera($idEmpresa, $ini, $fin, null, null, 5);
        $esfAnt = $this->ef->getEstadoSituacionFinanciera($idEmpresa, $iniAnt, $finAnt, null, null, 5);
        $eri = $this->ef->getEstadoResultados($idEmpresa, $ini, $fin, null, null, 5);
        $eriAnt = $this->ef->getEstadoResultados($idEmpresa, $iniAnt, $finAnt, null, null, 5);

        $cifras = [
            'version'       => self::VERSION,
            'anio'          => $anio,
            'anio_anterior' => $ant,
            'esf' => [
                'filas' => [
                    'activos'    => $this->fusionar($esf['activos'], $esfAnt['activos']),
                    'pasivos'    => $this->fusionar($esf['pasivos'], $esfAnt['pasivos']),
                    'patrimonio' => $this->fusionar($esf['patrimonio'], $esfAnt['patrimonio']),
                ],
                'totales' => $this->totales($esf['totales'], $esfAnt['totales'], ['activos', 'pasivos', 'patrimonio', 'pasivo_patrimonio']),
            ],
            'eri' => [
                'filas' => [
                    'ingresos' => $this->fusionar($eri['ingresos'], $eriAnt['ingresos']),
                    'costos'   => $this->fusionar($eri['costos'], $eriAnt['costos']),
                    'gastos'   => $this->fusionar($eri['gastos'], $eriAnt['gastos']),
                ],
                'totales' => $this->totales($eri['totales'], $eriAnt['totales'], ['ingresos', 'costos', 'gastos', 'utilidad_bruta', 'utilidad_neta']),
            ],
            'ecp' => null, 'ecp_error' => null,
            'efe' => null, 'efe_error' => null,
        ];

        // ECP y EFE salen de la evaluación Supercías (una por año, reutilizada por los dos).
        $ev = $evAnt = null;
        try {
            $ev = $this->ef->evaluarSupercias($idEmpresa, $ini, $fin, null, null);
        } catch (\Throwable $e) {
            $cifras['ecp_error'] = $cifras['efe_error'] = $this->motivo($e);
        }
        if ($ev !== null) {
            try {
                $cifras['ecp'] = $this->ecp($this->ef->getEcpMatriz($idEmpresa, $ini, $fin, null, null, $ev));
            } catch (\Throwable $e) {
                $cifras['ecp_error'] = $this->motivo($e);
            }
            try {
                $efe = $this->ef->getEfeDetalle($idEmpresa, $ini, $fin, null, null, $ev);
                $efeAnt = ['filas' => [], 'controles' => []];
                try {
                    $evAnt = $this->ef->evaluarSupercias($idEmpresa, $iniAnt, $finAnt, null, null);
                    $efeAnt = $this->ef->getEfeDetalle($idEmpresa, $iniAnt, $finAnt, null, null, $evAnt);
                } catch (\Throwable $e) {
                    // Sin el año anterior el estado sale igual, con esa columna en cero.
                    \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'efe_anterior']);
                }
                $cifras['efe'] = ['filas' => $this->efe($efe['filas'], $efeAnt['filas'])];
            } catch (\Throwable $e) {
                $cifras['efe_error'] = $this->motivo($e);
            }
        }

        return $cifras;
    }

    /** Totales de las dos tarjetas que resume la ventana (para el registro de auditoría). */
    public static function resumen(?array $cifras): array
    {
        if (!$cifras) {
            return [];
        }
        return [
            'activos'       => $cifras['esf']['totales']['activos'] ?? null,
            'pasivos'       => $cifras['esf']['totales']['pasivos'] ?? null,
            'patrimonio'    => $cifras['esf']['totales']['patrimonio'] ?? null,
            'utilidad_neta' => $cifras['eri']['totales']['utilidad_neta'] ?? null,
        ];
    }

    /**
     * Junta las filas del año y del año anterior por código de cuenta, en el orden del plan de
     * cuentas. La fila del resultado del ejercicio (la que agrega el Estado de Situación, sin
     * id de cuenta) va siempre al final.
     *
     * @return list<array{codigo:string, nombre:string, nivel:int, actual:float, anterior:float, resultado:bool}>
     */
    private function fusionar(array $actual, array $anterior): array
    {
        $filas = [];
        $resultado = null;
        foreach (['actual' => $actual, 'anterior' => $anterior] as $col => $lista) {
            foreach ($lista as $r) {
                $valor = round((float) ($r['saldo_final'] ?? 0), 2);
                if (!isset($r['id_cuenta'])) {
                    $resultado ??= ['codigo' => (string) ($r['codigo'] ?? ''), 'nombre' => 'Resultado del ejercicio', 'nivel' => 1, 'actual' => 0.0, 'anterior' => 0.0, 'resultado' => true];
                    $resultado[$col] = $valor;
                    continue;
                }
                $k = (string) $r['codigo'];
                $filas[$k] ??= ['codigo' => $k, 'nombre' => (string) $r['nombre'], 'nivel' => (int) $r['nivel'], 'actual' => 0.0, 'anterior' => 0.0, 'resultado' => false];
                $filas[$k][$col] = $valor;
            }
        }
        uksort($filas, [self::class, 'compararCodigo']);
        $filas = array_values($filas);
        if ($resultado !== null) {
            $filas[] = $resultado;
        }
        return $filas;
    }

    /** Orden del plan de cuentas: 1.1.2 antes que 1.1.10 (segmento por segmento). */
    public static function compararCodigo(string $a, string $b): int
    {
        $pa = explode('.', $a);
        $pb = explode('.', $b);
        $n = max(count($pa), count($pb));
        for ($i = 0; $i < $n; $i++) {
            if (!isset($pa[$i])) return -1;
            if (!isset($pb[$i])) return 1;
            $c = (ctype_digit($pa[$i]) && ctype_digit($pb[$i]))
                ? ((int) $pa[$i] <=> (int) $pb[$i])
                : strnatcmp($pa[$i], $pb[$i]);
            // "01" y "1" valen lo mismo pero son ramas distintas del plan: no mezclarlas.
            if ($c === 0) $c = strcmp($pa[$i], $pb[$i]);
            if ($c !== 0) return $c;
        }
        return 0;
    }

    /** @return array<string, array{0:float,1:float}> clave => [año, año anterior] */
    private function totales(array $actual, array $anterior, array $claves): array
    {
        $out = [];
        foreach ($claves as $k) {
            $out[$k] = [round((float) ($actual[$k] ?? 0), 2), round((float) ($anterior[$k] ?? 0), 2)];
        }
        return $out;
    }

    /** Matriz del ECP sin las filas ni columnas que quedan en cero. */
    private function ecp(array $m): array
    {
        $cols = [];
        foreach ($m['columnas'] as $col => $nombre) {
            foreach ($m['valores'] as $vals) {
                if (abs((float) ($vals[$col] ?? 0)) >= 0.005) {
                    $cols[(string) $col] = (string) $nombre;
                    break;
                }
            }
        }
        $filas = [];
        $valores = [];
        foreach ($m['filas'] as $fila => $nombre) {
            $vals = [];
            $hay = false;
            foreach (array_keys($cols) as $col) {
                $v = round((float) ($m['valores'][$fila][$col] ?? 0), 2);
                $vals[$col] = $v;
                $hay = $hay || abs($v) >= 0.005;
            }
            // El saldo final (99) y el inicial reexpresado (9901) se muestran siempre.
            if ($hay || in_array((string) $fila, ['99', '9901'], true)) {
                $filas[(string) $fila] = (string) $nombre;
                $valores[(string) $fila] = $vals;
            }
        }
        return ['columnas' => $cols, 'filas' => $filas, 'valores' => $valores];
    }

    /** Casilleros del EFE de los dos años, sin los que quedan en cero en ambos. */
    private function efe(array $filas, array $filasAnt): array
    {
        $ant = [];
        foreach ($filasAnt as $f) {
            $ant[(string) $f['codigo']] = round((float) $f['valor'], 2);
        }
        $out = [];
        foreach ($filas as $f) {
            $cod = (string) $f['codigo'];
            $a = round((float) $f['valor'], 2);
            $b = $ant[$cod] ?? 0.0;
            if (abs($a) < 0.005 && abs($b) < 0.005) {
                continue;
            }
            $out[] = ['codigo' => $cod, 'nombre' => (string) $f['nombre'], 'nivel' => (int) $f['nivel'], 'actual' => $a, 'anterior' => $b];
        }
        return $out;
    }

    /** Motivo que se muestra al usuario: el de la regla de negocio; un error de base, genérico. */
    private function motivo(\Throwable $e): string
    {
        if ($e instanceof \PDOException || !($e instanceof \Exception)) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'cifras']);
            return 'No se pudo calcular. Revise el mapeo con «Revisar Supercias».';
        }
        return $e->getMessage();
    }
}
