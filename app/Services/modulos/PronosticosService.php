<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\ReporteVentasRepository;
use App\Rules\modulos\PronosticosRules;

/**
 * Pronósticos: arma lo que muestran las pestañas Ventas y Temporadas.
 *
 * No tiene consultas propias: las ventas y el costo salen de ReporteVentasRepository, el
 * mismo origen del Reporte de Ventas, para que las cifras coincidan (solo producción, notas
 * de crédito restando, sin IVA, con el alcance del usuario). La matemática está en
 * PronosticoCalculo. Es de solo lectura: no guarda nada.
 */
class PronosticosService
{
    /** Meses cerrados que se consultan. */
    private const MESES_HISTORIAL = 48;

    public const LECTURAS = [
        'fuerte'        => 'Mes fuerte',
        'debil'         => 'Mes débil',
        'normal'        => 'Mes normal',
        'sin_confirmar' => 'Falta historial',
    ];

    private const NOMBRES_MES = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

    public function __construct(
        private ReporteVentasRepository $ventas,
        private PronosticosRules $rules
    ) {
    }

    public static function crear(): self
    {
        return new self(new ReporteVentasRepository(), new PronosticosRules());
    }

    /** «2026-03» → «Marzo 2026». */
    public static function nombreMes(string $mes): string
    {
        return self::NOMBRES_MES[(int) substr($mes, 5, 2)] . ' ' . substr($mes, 0, 4);
    }

    /**
     * Ventas sin IVA por día y su serie de meses cerrados.
     *
     * @param int[] $idsEmpresa
     * @return array{dias: array<string,float>, serie: array<string,float>, pausa: bool}
     */
    public function historial(array $idsEmpresa, array $filtros, string $hoy): array
    {
        $mesActual = substr($hoy, 0, 7);
        $primero   = PronosticoCalculo::sumarMeses($mesActual, -self::MESES_HISTORIAL);
        $filas     = $this->ventas->getReporteAgrupadoFecha($idsEmpresa, array_merge($filtros, [
            'fecha_desde' => $primero . '-01',
            'fecha_hasta' => $hoy,
        ]));
        $dias = [];
        foreach ($filas as $r) {
            $dia = substr((string) $r['fecha'], 0, 10);
            $dias[$dia] = ($dias[$dia] ?? 0.0) + (float) $r['base_0'] + (float) $r['base_iva'];
        }
        ksort($dias);
        return ['dias' => $dias] + PronosticoCalculo::serieMensual($dias, $mesActual, $primero);
    }

    // ─── Pestaña Ventas ────────────────────────────────────────────────────

    /**
     * Pronóstico de ventas. `estado` = 'ok' o el motivo por el que no se puede pronosticar
     * (PronosticoCalculo::motivoSinPronostico); la historia se devuelve igual.
     */
    public function pronostico(array $historial, int $horizonte, string $hoy): array
    {
        ['dias' => $dias, 'serie' => $serie, 'pausa' => $pausa] = $historial;
        $mesActual = substr($hoy, 0, 7);
        $n         = count($serie);
        $vendido   = 0.0;
        foreach ($dias as $dia => $v) {
            if (str_starts_with((string) $dia, $mesActual)) {
                $vendido += $v;
            }
        }
        $motivo = PronosticoCalculo::motivoSinPronostico($serie);
        $out = [
            'estado'          => $motivo === '' ? 'ok' : $motivo,
            'meses_historial' => $n,
            'meses_faltan'    => max(0, PronosticoCalculo::MIN_MESES - $n),
            'pausa'           => $pausa,
            'mes_actual'      => self::nombreMes($mesActual),
            'vendido'         => round($vendido, 2),
            'historia'        => array_map(
                static fn (string $m): array => ['mes' => $m, 'nombre' => self::nombreMes($m), 'venta' => $serie[$m]],
                array_keys(array_slice($serie, -24, null, true))
            ),
            'filas'           => [],
            'precision'       => [],
        ];
        if ($motivo !== '') {
            return $out;
        }

        $maximo = PronosticoCalculo::horizonteMaximo($n);
        $meses  = min($horizonte, $maximo);
        $p      = PronosticoCalculo::pronosticar($serie, $meses + 1);
        $avance = PronosticoCalculo::avanceHabitual($dias, $serie, $hoy);

        $total = $totalAnt = 0.0;
        $comparable = true;
        foreach ($p['meses'] as $mes => $x) {
            $curso = $mes === $mesActual;
            if ($curso) {
                $x = PronosticoCalculo::cierreMes($vendido, $avance, $x);
                $out['cierre'] = $x;
            }
            $ant = $serie[PronosticoCalculo::sumarMeses($mes, -12)] ?? null;
            if (!$curso) {
                $total += $x['valor'];
                $totalAnt += (float) $ant;
                $comparable = $comparable && $ant !== null;
            }
            $out['filas'][] = [
                'clave'      => $mes,
                'mes'        => self::nombreMes($mes),
                'tipo'       => $curso ? 'En curso' : 'Pronóstico',
                'vendido'    => $curso ? round($vendido, 2) : null,
                'pronostico' => $x['valor'],
                'minimo'     => $x['min'],
                'maximo'     => $x['max'],
                'anterior'   => $ant,
                'variacion'  => $ant !== null && $ant > 0 ? round(($x['valor'] / $ant - 1) * 100, 1) : null,
                'ganancia'   => null,
            ];
        }
        foreach (array_reverse($p['pruebas'], true) as $mes => $x) {
            $dif = round($x['real'] - $x['pronostico'], 2);
            $out['precision'][] = [
                'mes'        => self::nombreMes((string) $mes),
                'real'       => $x['real'],
                'pronostico' => $x['pronostico'],
                'diferencia' => $dif,
                'desvio'     => $x['real'] > 0 ? round(abs($dif) / $x['real'] * 100, 1) : null,
            ];
        }
        return $out + [
            'horizonte'        => $meses,
            'horizonte_maximo' => $maximo,
            'avance'           => round($avance * 100, 1),
            'metodo'           => PronosticoCalculo::METODOS[$p['metodo']],
            'error'            => $p['error'],
            'total'            => round($total, 2),
            'crecimiento'      => $comparable && $totalAnt > 0 ? round(($total / $totalAnt - 1) * 100, 1) : null,
        ];
    }

    /**
     * Margen de los últimos 12 meses cerrados y qué parte de lo vendido tiene costo. Si no
     * alcanza el mínimo, no hay margen y se devuelven los productos sin costo que más pesan.
     */
    public function ganancia(array $idsEmpresa, array $filtros, string $hoy): array
    {
        $mesActual = substr($hoy, 0, 7);
        $filas = $this->ventas->getRentabilidad($idsEmpresa, array_merge($filtros, [
            'fecha_desde' => PronosticoCalculo::sumarMeses($mesActual, -12) . '-01',
            'fecha_hasta' => date('Y-m-d', (int) strtotime($mesActual . '-01 -1 day')),
        ]), 'RENT_PRODUCTO');

        $venta = $costo = $sinCosto = 0.0;
        foreach ($filas as $r) {
            $venta    += (float) $r['total_venta'];
            $costo    += (float) $r['costo'];
            $sinCosto += (float) $r['venta_sin_costo'];
        }
        // `venta_sin_costo` no descuenta devoluciones: no puede pasar del total.
        $sinCosto  = min($sinCosto, max(0.0, $venta));
        $conCosto  = $venta - $sinCosto;
        $cobertura = $venta > 0 ? round($conCosto / $venta * 100, 1) : 0.0;
        $confiable = $conCosto > 0 && $this->rules->gananciaConfiable($cobertura);

        $faltan = [];
        if (!$confiable) {
            $faltan = array_values(array_filter($filas, static fn (array $r): bool => (float) $r['venta_sin_costo'] > 0));
            usort($faltan, static fn (array $a, array $b): int => $b['venta_sin_costo'] <=> $a['venta_sin_costo']);
        }
        return [
            'confiable'        => $confiable,
            'cobertura'        => $cobertura,
            'cobertura_minima' => PronosticosRules::COBERTURA_COSTO_MINIMA,
            'margen'           => $confiable ? round(($conCosto - $costo) / $conCosto * 100, 2) : null,
            'sin_costo_total'  => count($faltan),
            'sin_costo'        => array_map(static fn (array $r): array => [
                'codigo' => (string) $r['producto_codigo'],
                'nombre' => (string) $r['producto_nombre'],
                'venta'  => round((float) $r['venta_sin_costo'], 2),
            ], array_slice($faltan, 0, 10)),
        ];
    }

    /** Pone la ganancia estimada en cada fila del pronóstico. */
    public static function conGanancia(array $pronostico, array $ganancia): array
    {
        if ($ganancia['margen'] !== null) {
            foreach ($pronostico['filas'] as &$f) {
                $f['ganancia'] = round($f['pronostico'] * $ganancia['margen'] / 100, 2);
            }
            unset($f);
        }
        return $pronostico;
    }

    // ─── Pestaña Temporadas ────────────────────────────────────────────────

    /** Mapa mes × año con la lectura de cada mes. Los años van del más reciente al más antiguo. */
    public function temporadas(array $historial): array
    {
        $serie = $historial['serie'];
        $n     = count($serie);
        $anios = array_values(array_unique(array_map(static fn (string $m): int => (int) substr($m, 0, 4), array_keys($serie))));
        rsort($anios);
        $filas = [];
        foreach (PronosticoCalculo::temporadas($serie) as $m => $f) {
            $filas[] = [
                'mes'      => self::NOMBRES_MES[$m],
                'anios'    => $f['anios'],
                'promedio' => $f['promedio'],
                'indice'   => $f['indice'],
                'repite'   => $f['de'] && $f['indice'] !== null ? $f['veces'] . ' de ' . $f['de'] : null,
                'lectura'  => $f['lectura'],
            ];
        }
        return [
            'meses_historial' => $n,
            'meses_faltan'    => max(0, PronosticoCalculo::MIN_TEMPORADAS - $n),
            'anios'           => $anios,
            'filas'           => $filas,
        ];
    }
}
