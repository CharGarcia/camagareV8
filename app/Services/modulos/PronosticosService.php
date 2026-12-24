<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\SriFichaTecnica;
use App\repositories\modulos\ReporteComprasRepository;
use App\repositories\modulos\ReporteVentasRepository;
use App\Rules\modulos\PronosticosRules;

/**
 * Pronósticos: arma lo que muestran las pestañas del módulo.
 *
 * No tiene consultas propias: las ventas y el costo salen de ReporteVentasRepository y las
 * compras de ReporteComprasRepository, el mismo origen de esos reportes, para que las cifras coincidan (solo producción, notas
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

    /** Lecturas de un producto, en el orden en que se ofrecen. */
    public const LECTURAS_PRODUCTO = [
        'cae'        => 'Cae',
        'dejo'       => 'Dejó de venderse',
        'sube'       => 'Sube',
        'nuevo'      => 'Producto nuevo',
        'estable'    => 'Estable',
        'esporadico' => 'Venta esporádica',
    ];

    /** Lecturas de un cliente, en el orden en que se ofrecen. */
    public const LECTURAS_CLIENTE = [
        'dejando'   => 'Dejando de comprar',
        'dejo'      => 'Dejó de comprar',
        'al_dia'    => 'Al día',
        'ocasional' => 'Ocasional',
    ];

    /** Lecturas de un cambio de precio, en el orden en que se ofrecen. */
    public const LECTURAS_PRECIO = [
        'subio_menos' => 'Subió y vende menos',
        'subio_igual' => 'Subió y no perdió ventas',
        'bajo_mas'    => 'Bajó y vende más',
        'bajo_igual'  => 'Bajó y no vende más',
        'dudoso'      => 'Efecto no claro',
        'sin_cambio'  => 'Precio sin cambios',
        'pocos'       => 'Pocos datos',
    ];

    /** Lecturas de un precio de compra, en el orden en que se ofrecen. */
    public const LECTURAS_COSTO = [
        'subio'    => 'Subió',
        'bajo'     => 'Bajó',
        'igual'    => 'Sin cambio',
        'variable' => 'Precio variable',
        'revisar'  => 'Cambio muy grande',
        'nuevo'    => 'Sin compra anterior',
    ];

    /** Precios de compra: hasta cuántos meses atrás se busca la compra anterior. */
    private const MESES_COMPRA_ANTERIOR = 12;

    private const NOMBRES_MES = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

    public function __construct(
        private ReporteVentasRepository $ventas,
        private PronosticosRules $rules,
        private ReporteComprasRepository $compras
    ) {
    }

    public static function crear(): self
    {
        return new self(new ReporteVentasRepository(), new PronosticosRules(), new ReporteComprasRepository());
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
        return $this->historialDe($this->ventas, $idsEmpresa, $filtros, $hoy);
    }

    /**
     * Lo mismo con las compras (y liquidaciones de compra), restando notas de crédito.
     *
     * @param ?int $soloUsuario si solo puede ver sus registros (§6)
     */
    public function historialCompras(array $idsEmpresa, ?int $soloUsuario, string $hoy): array
    {
        return $this->historialDe($this->compras, $idsEmpresa, ['solo_usuario' => $soloUsuario], $hoy);
    }

    private function historialDe(ReporteVentasRepository|ReporteComprasRepository $repo, array $idsEmpresa, array $filtros, string $hoy): array
    {
        $mesActual = substr($hoy, 0, 7);
        $primero   = PronosticoCalculo::sumarMeses($mesActual, -self::MESES_HISTORIAL);
        $filas     = $repo->getReporteAgrupadoFecha($idsEmpresa, array_merge($filtros, [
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
     * Pronóstico de ventas o de compras, según el historial. `estado` = 'ok' o el motivo por el que no se puede pronosticar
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

    // ─── Pestaña Productos ─────────────────────────────────────────────────

    /**
     * Productos que suben y que caen, del cambio de dinero más grande al más chico.
     *
     * Un mismo código es un solo producto (también entre establecimientos), igual que en
     * «Unidades por producto y mes» del Reporte de Ventas. La serie de meses es la de la
     * empresa: un producto sin ventas en un mes vale cero.
     */
    public function productos(array $idsEmpresa, array $filtros, int $ventana, string $comparar, string $hoy): array
    {
        [$meses, $datos] = $this->mesesPorProducto($idsEmpresa, $filtros, $hoy);
        $n    = count($meses);
        $base = PronosticoCalculo::baseComparacion($comparar, $ventana, $n);
        $out  = [
            'estado'          => $base === '' ? 'poco_historial' : 'ok',
            'meses_historial' => $n,
            'meses_faltan'    => max(0, 2 * $ventana - $n),
            'ventana'         => $ventana,
            'base'            => $base,
            'pedida'          => $comparar,
            'resumen'         => array_map(static fn (): array => ['cuantos' => 0, 'cambio' => 0.0], self::LECTURAS_PRODUCTO),
            'negocio'         => null,
            'filas'           => [],
        ];
        if ($base === '') {
            return $out;
        }

        $atras = $base === 'anio' ? 12 : $ventana;
        $out['periodo_ahora'] = self::tramo($meses[$n - $ventana], $meses[$n - 1]);
        $out['periodo_antes'] = self::tramo($meses[$n - $ventana - $atras], $meses[$n - 1 - $atras]);
        $antes = $ahora = 0.0;
        foreach ($datos as $d) {
            $serie = static fn (string $campo): array => array_map(static fn (string $m): float => (float) ($d[$campo][$m] ?? 0.0), $meses);
            $venta = $serie('venta');
            $x     = PronosticoCalculo::cambioProducto($venta, $ventana, $base);
            $antes += $x['antes'];
            $ahora += $x['ahora'];
            if (abs($x['antes']) < 0.005 && abs($x['ahora']) < 0.005) {
                continue; // no se vendió en ninguno de los dos períodos
            }
            $u = PronosticoCalculo::cambioProducto($serie('unidades'), $ventana, $base);
            $out['resumen'][$x['lectura']]['cuantos']++;
            $out['resumen'][$x['lectura']]['cambio'] += $x['cambio'];
            $out['filas'][] = [
                'codigo'       => $d['codigo'],
                'producto'     => $d['producto'],
                'var_unidades' => $u['variacion'],
                'tendencia'    => array_map(static fn (float $v): float => round($v, 2), array_slice($venta, -12)),
            ] + $x;
        }
        foreach ($out['resumen'] as &$r) {
            $r['cambio'] = round($r['cambio'], 2);
        }
        unset($r);
        usort($out['filas'], static fn (array $a, array $b): int => [abs($b['cambio']), $a['producto']] <=> [abs($a['cambio']), $b['producto']]);
        $out['negocio'] = $antes > 0 ? round(($ahora / $antes - 1) * 100, 1) : null;
        return $out;
    }

    /**
     * Venta y unidades de cada producto en los últimos 24 meses cerrados (desde el primero con
     * ventas).
     *
     * @return array{0: list<string>, 1: array<string, array{codigo:string, producto:string, venta:array, unidades:array}>}
     */
    private function mesesPorProducto(array $idsEmpresa, array $filtros, string $hoy): array
    {
        $mesActual = substr($hoy, 0, 7);
        $plano     = $this->ventas->getUnidadesProductoMesPlano($idsEmpresa, array_merge($filtros, [
            'fecha_desde' => PronosticoCalculo::sumarMeses($mesActual, -24) . '-01',
            'fecha_hasta' => date('Y-m-d', (int) strtotime($mesActual . '-01 -1 day')),
        ]));
        $datos = [];
        $desde = $mesActual;
        foreach ($plano as $r) {
            $k   = self::claveProducto($r);
            $mes = (string) $r['mes'];
            $datos[$k] ??= ['codigo' => trim((string) $r['producto_codigo']), 'producto' => (string) $r['producto_nombre'], 'venta' => [], 'unidades' => []];
            $datos[$k]['venta'][$mes]    = ($datos[$k]['venta'][$mes] ?? 0.0) + (float) $r['venta'];
            $datos[$k]['unidades'][$mes] = ($datos[$k]['unidades'][$mes] ?? 0.0) + (float) $r['cantidad'];
            if ((float) $r['venta'] > 0) {
                $desde = min($desde, $mes);
            }
        }
        $meses = [];
        for ($m = $desde; $m < $mesActual; $m = PronosticoCalculo::sumarMeses($m, 1)) {
            $meses[] = $m;
        }
        return [$meses, $datos];
    }

    /** Un mismo código es un solo producto; sin código, el producto del catálogo o el texto. */
    private static function claveProducto(array $r): string
    {
        $codigo = trim((string) $r['producto_codigo']);
        return $codigo !== '' ? 'c:' . $codigo : (!empty($r['id_producto']) ? 'p:' . $r['id_producto'] : 't:' . $r['producto_nombre']);
    }

    /** «Septiembre a Noviembre 2026» o «Noviembre 2025 a Enero 2026». */
    private static function tramo(string $desde, string $hasta): string
    {
        $mismoAnio = substr($desde, 0, 4) === substr($hasta, 0, 4);
        return ($mismoAnio ? self::NOMBRES_MES[(int) substr($desde, 5, 2)] : self::nombreMes($desde)) . ' a ' . self::nombreMes($hasta);
    }

    // ─── Pestaña Clientes ──────────────────────────────────────────────────

    /**
     * Clientes de los últimos 24 meses según si siguen comprando a su ritmo, del que más
     * compra al mes al que menos. El consumidor final no cuenta: no es una persona.
     *
     * La cédula y el RUC de una misma persona son un solo cliente (también entre
     * establecimientos): si no, quien pasó a pedir factura con RUC saldría como perdido.
     */
    public function clientes(array $idsEmpresa, array $filtros, string $hoy): array
    {
        $plano = $this->ventas->getClienteFechaPlano($idsEmpresa, array_merge($filtros, [
            'fecha_desde' => date('Y-m-d', (int) strtotime($hoy . ' -24 months')),
            'fecha_hasta' => $hoy,
        ]));

        $datos = [];
        $consumidorFinal = 0.0;
        foreach ($plano as $r) {
            $id = trim((string) $r['cliente_ruc']);
            if ($id === SriFichaTecnica::IDENTIFICACION_CONSUMIDOR_FINAL) {
                $consumidorFinal += (float) $r['venta'];
                continue;
            }
            $k = $id === '' ? 'c:' . $r['id_cliente'] : (preg_match('/^\d{10}001$/', $id) ? substr($id, 0, 10) : $id);
            $fecha = substr((string) $r['fecha'], 0, 10);
            $datos[$k] ??= ['fechas' => [], 'visto' => ''];
            $datos[$k]['fechas'][$fecha] = ($datos[$k]['fechas'][$fecha] ?? 0.0) + (float) $r['venta'];
            if ($fecha >= $datos[$k]['visto']) {
                // Los datos que se muestran son los de su documento más reciente.
                $datos[$k] = ['visto' => $fecha, 'cliente' => (string) $r['cliente_nombre'], 'identificacion' => $id,
                    'telefono' => trim((string) $r['cliente_telefono'])] + $datos[$k];
            }
        }

        $numero = static fn (string $fecha): int => (int) round(strtotime($fecha . ' 12:00:00 UTC') / 86400 - 0.5);
        $out = [
            'estado'           => 'ok',
            'consumidor_final' => round($consumidorFinal, 2),
            'resumen'          => array_map(static fn (): array => ['cuantos' => 0, 'mensual' => 0.0], self::LECTURAS_CLIENTE),
            'filas'            => [],
        ];
        foreach ($datos as $d) {
            $compras = array_filter($d['fechas'], static fn (float $v): bool => $v > 0.004);
            if (!$compras) {
                continue; // solo notas de crédito
            }
            ksort($compras);
            $dias   = array_map($numero, array_keys($compras));
            $ritmo  = PronosticoCalculo::ritmoCliente($dias, $numero($hoy));
            $ultima = (string) array_key_last($compras);

            // Lo que compraba al mes mientras compraba: su último año activo, no el promedio
            // hasta hoy, que se iría a cero justo en los clientes perdidos.
            $fin    = end($dias);
            $inicio = max($dias[0], $fin - 365);
            $suma   = 0.0;
            foreach ($d['fechas'] as $fecha => $v) {
                $suma += $numero((string) $fecha) > $inicio - 1 ? $v : 0.0;
            }
            // De un cliente ocasional no se sabe cada cuánto compra: no hay un «al mes».
            $mensual = $ritmo['cada'] === null ? null : max(0.0, round($suma / max(1.0, ($fin - $inicio + $ritmo['cada']) / 30.4), 2));

            $out['resumen'][$ritmo['lectura']]['cuantos']++;
            $out['resumen'][$ritmo['lectura']]['mensual'] += (float) $mensual;
            $out['filas'][] = [
                'cliente'        => $d['cliente'],
                'identificacion' => $d['identificacion'],
                'telefono'       => $d['telefono'],
                'compras'        => count($compras),
                'ultima'         => date('d-m-Y', (int) strtotime($ultima)),
                'mensual'        => $mensual,
            ] + $ritmo;
        }
        foreach ($out['resumen'] as &$r) {
            $r['mensual'] = round($r['mensual'], 2);
        }
        unset($r);
        usort($out['filas'], static fn (array $a, array $b): int => [$b['mensual'], $a['cliente']] <=> [$a['mensual'], $b['cliente']]);
        return $out;
    }

    // ─── Pestaña Precios ───────────────────────────────────────────────────

    /**
     * Último cambio de precio claro de cada producto y qué pasó con sus ventas. Solo productos
     * vendidos en los últimos 6 meses cerrados; primero los de mayor efecto en dinero.
     *
     * El precio es el cobrado de verdad (venta sin IVA y con descuento ÷ unidades), porque el
     * sistema no guarda el historial del precio de lista. Con $conCosto se agregan margen,
     * efecto en la ganancia y punto de equilibrio, solo en los productos con costo completo.
     */
    public function precios(array $idsEmpresa, array $filtros, int $simular, bool $conCosto, string $hoy): array
    {
        [$meses, $datos] = $this->mesesPorProducto($idsEmpresa, $filtros, $hoy);
        $n   = count($meses);
        $out = [
            'estado'          => $n < 6 ? 'poco_historial' : 'ok',
            'meses_historial' => $n,
            'simular'         => $simular,
            'con_costo'       => 0,
            'resumen'         => array_map(static fn (): array => ['cuantos' => 0, 'impacto' => 0.0], self::LECTURAS_PRECIO),
            'filas'           => [],
        ];
        if ($n < 6) {
            return $out;
        }

        // Volumen de todo lo vendido cada mes a precio constante: mide el movimiento del negocio
        // sin que las propias subidas de precio lo inflen.
        $volumen = array_fill(0, $n, 0.0);
        foreach ($datos as &$d) {
            $u = array_map(static fn (string $m): float => max(0.0, $d['unidades'][$m] ?? 0.0), $meses);
            $v = array_map(static fn (string $m): float => max(0.0, $d['venta'][$m] ?? 0.0), $meses);
            $p = array_sum($u) > 0 ? array_sum($v) / array_sum($u) : 0.0;
            $d['propio'] = array_map(static fn (float $x): float => $x * $p, $u);
            foreach ($d['propio'] as $i => $x) {
                $volumen[$i] += $x;
            }
            $d['unidades'] = $u;
            $d['venta']    = $v;
        }
        unset($d);

        $costos = $conCosto ? $this->costosUnitarios($idsEmpresa, $filtros, $hoy) : [];
        foreach ($datos as $k => $d) {
            $uds6 = array_sum(array_slice($d['unidades'], -6));
            $vta6 = array_sum(array_slice($d['venta'], -6));
            if ($uds6 <= 0 || $vta6 <= 0) {
                continue;
            }
            $resto = array_map(static fn (float $t, float $x): float => $t - $x, $volumen, $d['propio']);
            $x     = PronosticoCalculo::cambioPrecio($d['unidades'], $d['venta'], $resto);
            $precio = $x['precio'] ?? $vta6 / $uds6;
            $hayEfecto = $x['inicio'] !== null && $x['lectura'] !== 'dudoso';
            $fila = [
                'codigo'       => $d['codigo'],
                'producto'     => $d['producto'],
                'lectura'      => $x['lectura'],
                'desde'        => $x['inicio'] !== null ? substr($meses[$x['inicio']], 5) . '-' . substr($meses[$x['inicio']], 0, 4) : null,
                'precio_antes' => $x['inicio'] !== null ? round($x['precio_antes'], 4) : null,
                'precio'       => round($precio, 4),
                'var_precio'   => $x['inicio'] !== null ? round(($precio / $x['precio_antes'] - 1) * 100, 1) : null,
                'uds_antes'    => $x['inicio'] !== null ? round($x['uds_antes'], 2) : null,
                'uds'          => round($x['uds'] ?? $uds6 / 6, 2),
                'efecto'       => $hayEfecto ? round($x['efecto'] * 100, 1) : null,
                'impacto'      => $hayEfecto ? round($x['uds'] * $precio - $x['esperadas'] * $x['precio_antes'], 2) : null,
                'venta'        => round($vta6 / 6, 2),
                'ganancia'     => null,
                'margen'       => null,
                'equilibrio'   => null,
            ];
            $costo = $costos[$k] ?? null;
            if ($costo !== null) {
                $out['con_costo']++;
                $margen = ($precio - $costo) / $precio * 100;
                $fila['margen']     = round($margen, 1);
                $fila['equilibrio'] = PronosticoCalculo::equilibrio($margen, $simular);
                if ($hayEfecto) {
                    // Al costo de hoy en ambos lados: lo que ganaría si no hubiera cambiado el precio.
                    $fila['ganancia'] = round($x['uds'] * ($precio - $costo) - $x['esperadas'] * ($x['precio_antes'] - $costo), 2);
                }
            }
            $out['resumen'][$x['lectura']]['cuantos']++;
            $out['resumen'][$x['lectura']]['impacto'] += (float) $fila['impacto'];
            $out['filas'][] = $fila;
        }
        foreach ($out['resumen'] as &$r) {
            $r['impacto'] = round($r['impacto'], 2);
        }
        unset($r);
        usort($out['filas'], static fn (array $a, array $b): int =>
            [abs((float) $b['impacto']), $b['venta'], $a['producto']] <=> [abs((float) $a['impacto']), $a['venta'], $b['producto']]);
        return $out;
    }

    /** Costo por unidad en los últimos 6 meses cerrados, solo si (casi) todo lo vendido lo tiene. */
    private function costosUnitarios(array $idsEmpresa, array $filtros, string $hoy): array
    {
        $mesActual = substr($hoy, 0, 7);
        $suma = [];
        foreach ($this->ventas->getRentabilidad($idsEmpresa, array_merge($filtros, [
            'fecha_desde' => PronosticoCalculo::sumarMeses($mesActual, -6) . '-01',
            'fecha_hasta' => date('Y-m-d', (int) strtotime($mesActual . '-01 -1 day')),
        ]), 'RENT_PRODUCTO') as $r) {
            $k = self::claveProducto($r);
            $suma[$k] ??= [0.0, 0.0, 0.0, 0.0];
            foreach (['costo', 'cantidad_vendida', 'venta_sin_costo', 'total_venta'] as $i => $campo) {
                $suma[$k][$i] += (float) $r[$campo];
            }
        }
        $out = [];
        foreach ($suma as $k => [$costo, $cantidad, $sinCosto, $venta]) {
            if ($costo > 0 && $cantidad > 0 && $sinCosto <= 0.02 * $venta) {
                $out[$k] = $costo / $cantidad;
            }
        }
        return $out;
    }

    // ─── Buscador de Productos, Clientes y Precios ─────────────────────────

    /** Dónde busca cada pestaña y qué dinero suma su resumen. Lo elegido de la lista se cruza por el código o la identificación. */
    private const BUSCAR_EN = [
        'productos' => [['codigo', 'producto'], 'cambio'],
        'clientes'  => [['cliente', 'identificacion'], 'mensual'],
        'precios'   => [['codigo', 'producto'], 'impacto'],
        'costos'    => [['codigo', 'producto', 'proveedor', 'identificacion'], 'impacto'],
    ];

    /**
     * Deja solo las filas que contienen todas las palabras (en cualquier orden, sin importar
     * tildes ni mayúsculas) y rehace el resumen. Va después del cálculo a propósito: cada fila
     * se sigue comparando con todo el negocio, no solo con lo buscado.
     *
     * @param string $elegido código o identificación de la sugerencia elegida: sale solo ese
     */
    public static function buscar(string $pestana, array $lista, string $texto, string $elegido = ''): array
    {
        $palabras = preg_split('/\s+/', self::sinTildes($texto), -1, PREG_SPLIT_NO_EMPTY);
        if (!$palabras || !isset(self::BUSCAR_EN[$pestana])) {
            return $lista;
        }
        [$campos, $suma] = self::BUSCAR_EN[$pestana];
        $porPersona = in_array($pestana, ['clientes', 'costos'], true); // lo elegido es una identificación
        if ($porPersona) {
            // La cédula y el RUC de una persona son la misma fila: que la encuentre cualquiera.
            $palabras = array_map(static fn (string $p): string => preg_match('/^\d{10}001$/', $p) ? substr($p, 0, 10) : $p, $palabras);
        }
        $persona = static fn (string $id): string => preg_match('/^\d{10}001$/', $id) ? substr($id, 0, 10) : $id;
        $lista['filas'] = array_values(array_filter($lista['filas'], static function (array $r) use ($palabras, $campos, $porPersona, $elegido, $persona): bool {
            if ($elegido !== '') {
                return $porPersona ? $persona((string) $r['identificacion']) === $persona($elegido) : $r['codigo'] === $elegido;
            }
            $donde = self::sinTildes(implode(' ', array_map(static fn (string $c): string => (string) $r[$c], $campos)));
            foreach ($palabras as $p) {
                if (!str_contains($donde, $p)) {
                    return false;
                }
            }
            return true;
        }));
        foreach ($lista['resumen'] as $lectura => $_) {
            $de = array_filter($lista['filas'], static fn (array $r): bool => $r['lectura'] === $lectura);
            $lista['resumen'][$lectura] = ['cuantos' => count($de), $suma => round((float) array_sum(array_column($de, $suma)), 2)];
        }
        $lista['buscado'] = $texto;
        return $lista;
    }

    private static function sinTildes(string $t): string
    {
        return strtr(mb_strtolower($t, 'UTF-8'), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    }

    // ─── Pestaña Precios de compra ─────────────────────────────────────────

    /**
     * Cada ítem comprado en los últimos meses: cuánto costó la última vez y cuánto la vez
     * anterior a esos meses. Más importante primero.
     */
    public function costos(array $idsEmpresa, ?int $soloUsuario, int $ventana, string $hoy): array
    {
        $corte = date('Y-m-d', (int) strtotime("$hoy -$ventana months +1 day"));
        $filas = $this->compras->getPreciosPagados($idsEmpresa, [
            'fecha_desde'  => date('Y-m-d', (int) strtotime($corte . ' -' . self::MESES_COMPRA_ANTERIOR . ' months')),
            'fecha_hasta'  => $hoy,
            'solo_usuario' => $soloUsuario,
        ]);
        $items = [];
        foreach ($filas as $r) {
            $k = $r['ruc'] . '|' . preg_replace('/\s+/u', ' ', trim(self::sinTildes((string) $r['descripcion'])));
            $dia = substr((string) $r['fecha'], 0, 10);
            $items[$k]['dias'][$dia][0] = ($items[$k]['dias'][$dia][0] ?? 0.0) + (float) $r['cantidad'];
            $items[$k]['dias'][$dia][1] = ($items[$k]['dias'][$dia][1] ?? 0.0) + (float) $r['total'];
            $items[$k]['ultimo'] = $r; // vienen por fecha: nombre, código y factura de la última compra
        }

        $out = [
            'estado'  => 'ok',
            'ventana' => $ventana,
            'desde'   => date('d-m-Y', (int) strtotime($corte)),
            'resumen' => array_map(static fn (): array => ['cuantos' => 0, 'impacto' => 0.0], self::LECTURAS_COSTO),
            'filas'   => [],
        ];
        foreach ($items as $item) {
            $x = PronosticoCalculo::cambioCosto($item['dias'], $corte);
            if ($x === null) {
                continue;
            }
            $compara = in_array($x['lectura'], ['subio', 'bajo'], true);
            $u = $item['ultimo'];
            $fila = [
                'codigo'         => trim((string) $u['codigo']),
                'producto'       => trim((string) $u['descripcion']),
                'proveedor'      => (string) $u['proveedor'],
                'identificacion' => (string) $u['ruc'],
                'lectura'        => $x['lectura'],
                'fecha_antes'    => $x['fecha_antes'] !== null ? date('d-m-Y', (int) strtotime($x['fecha_antes'])) : null,
                'precio_antes'   => $x['precio_antes'] !== null ? round($x['precio_antes'], 4) : null,
                'fecha'          => date('d-m-Y', (int) strtotime($x['fecha'])),
                'documento'      => (string) $u['documento'],
                'precio'         => round($x['precio'], 4),
                'var_precio'     => $x['precio_antes'] !== null ? round(($x['precio'] / $x['precio_antes'] - 1) * 100, 1) : null,
                'uds'            => round($x['uds'] / $ventana, 2),
                'gasto'          => round($x['gasto'] / $ventana, 2),
                'impacto'        => $compara ? round(($x['precio'] - $x['precio_antes']) * $x['uds'] / $ventana, 2) : null,
            ];
            $out['resumen'][$x['lectura']]['cuantos']++;
            $out['resumen'][$x['lectura']]['impacto'] += (float) $fila['impacto'];
            $out['filas'][] = $fila;
        }
        foreach ($out['resumen'] as &$r) {
            $r['impacto'] = round($r['impacto'], 2);
        }
        unset($r);
        usort($out['filas'], static fn (array $a, array $b): int =>
            [abs((float) $b['impacto']), $b['gasto'], $a['producto']] <=> [abs((float) $a['impacto']), $a['gasto'], $b['producto']]);
        return $out;
    }
}
