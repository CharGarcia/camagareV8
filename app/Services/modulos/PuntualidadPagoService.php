<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\BaseRepository;

/**
 * Comportamiento de pago de clientes y proveedores (pestaña del Reporte de Cartera): para cada
 * documento que generó deuda calcula cuándo quedó cancelado, en cuántos días se pagó desde
 * su emisión y si fue dentro del crédito o con atraso.
 *
 * Reglas:
 *  - Fecha de vencimiento según el modo elegido ("Vencimiento según"), las mismas tres
 *    bases que Cuentas por Cobrar:
 *      DOCUMENTO: los días de crédito guardados en la factura o recibo (saldo inicial: su
 *                 fecha de vencimiento; sin ella, vence el día de emisión);
 *      CLIENTE:   el plazo configurado en la ficha del cliente o proveedor, desde la emisión;
 *      EMISION:   sin crédito, vence el mismo día de emisión.
 *  - Fecha de cancelación: la del abono (cobro, retención o nota de crédito) con el que lo
 *    abonado llega al valor del documento (tolerancia de medio centavo).
 *  - Días en pagar = cancelación − emisión. Días de atraso = cancelación − vencimiento
 *    (negativo o cero = a tiempo). Pendiente: atraso a hoy, solo si ya venció.
 *  - Días promedio por monto: cada abono pesa por su valor (hasta completar el documento),
 *    para ver si la mayor parte se pagó pronto aunque el último centavo llegara tarde.
 *  - Cobrado por tramo: cada abono (hasta completar el documento) se suma al tramo de días
 *    transcurridos DESDE LA EMISIÓN hasta su fecha (con 30·60·90: 0–30, 31–60, 61–90 y más
 *    de 90). No depende de «Vencimiento según».
 *
 * Sin acceso a datos: recibe las filas de ReporteCarteraRepository::getDocumentosPuntualidad().
 */
final class PuntualidadPagoService
{
    public const MODOS = ['DOCUMENTO', 'CLIENTE', 'EMISION'];

    public const ETIQUETA_MODO = [
        'DOCUMENTO' => 'Días de crédito de la factura',
        'CLIENTE'   => 'Plazo del cliente',
        'EMISION'   => 'Fecha de emisión (sin crédito)',
    ];

    public const ESTADOS = [
        'A_TIEMPO'   => 'Pagó a tiempo',
        'CON_ATRASO' => 'Pagó con atraso',
        'AL_DIA'     => 'Pendiente al día',
        'VENCIDA'    => 'Pendiente vencida',
    ];

    private const TOLERANCIA = 0.005;

    /** Tramos de días por defecto y opciones del selector (las mismas de Cuentas por Cobrar). */
    public const TRAMOS_DEF = [30, 60, 90];
    public const TRAMOS_OPCIONES = [
        '30,60,90'         => '30 · 60 · 90 días',
        '15,30,60,90'      => '15 · 30 · 60 · 90 días',
        '30,60,90,120'     => '30 · 60 · 90 · 120 días',
        '15,30,45,60,90'   => '15 · 30 · 45 · 60 · 90 días',
        '30,60,90,180,360' => '30 · 60 · 90 · 180 · 360 días',
    ];

    /**
     * Límites de los tramos a partir de «30,60,90»: enteros positivos, crecientes, sin
     * repetidos, hasta 6. Algo inválido o vacío vuelve a 30·60·90.
     *
     * @return int[]
     */
    public static function tramos(?string $texto): array
    {
        $out = [];
        foreach (explode(',', (string) $texto) as $p) {
            $n = (int) trim($p);
            if ($n > 0 && $n <= 3650) {
                $out[$n] = $n;
            }
        }
        sort($out);
        $out = array_slice(array_values($out), 0, 6);
        return $out ?: self::TRAMOS_DEF;
    }

    /**
     * Rótulos de los tramos: ['0–30 días', '31–60 días', '61–90 días', 'Más de 90 días'].
     *
     * @param  int[] $tramos
     * @return string[]
     */
    public static function rotulosTramos(array $tramos): array
    {
        $out  = [];
        $prev = 0;
        foreach ($tramos as $i => $t) {
            $out[] = ($i === 0 ? '0' : (string) ($prev + 1)) . '–' . $t . ' días';
            $prev  = $t;
        }
        $out[] = 'Más de ' . $prev . ' días';
        return $out;
    }

    /** Índice del tramo al que cae un abono hecho $dias después de la emisión. */
    private static function indiceTramo(int $dias, array $tramos): int
    {
        foreach ($tramos as $i => $t) {
            if ($dias <= $t) {
                return $i;
            }
        }
        return count($tramos);
    }

    /** Rótulo del modo según el tercero: con proveedores, CLIENTE es «Plazo del proveedor». */
    public static function etiquetaModo(string $modo, string $tipo = 'CLIENTE'): string
    {
        $modo = self::modo($modo);
        if (strtoupper($tipo) !== 'PROVEEDOR') {
            return self::ETIQUETA_MODO[$modo];
        }
        return [
            'DOCUMENTO' => 'Días de crédito del documento',
            'CLIENTE'   => 'Plazo del proveedor',
            'EMISION'   => 'Fecha de emisión (sin crédito)',
        ][$modo];
    }

    public static function modo(?string $modo): string
    {
        $m = strtoupper(trim((string) $modo));
        return in_array($m, self::MODOS, true) ? $m : 'DOCUMENTO';
    }

    /**
     * Analiza los documentos de un cliente y arma su resumen.
     *
     * @param  array<int, array<string, mixed>> $docs filas del repositorio
     * @return array{documentos: array<int, array<string, mixed>>, resumen: array<string, mixed>}
     */
    public function analizar(array $docs, string $modo, ?string $hoy = null, array $tramos = self::TRAMOS_DEF): array
    {
        $modo = self::modo($modo);
        $hoy  = $hoy ?? date('Y-m-d');
        $out  = [];
        foreach ($docs as $d) {
            $fila = $this->analizarDocumento($d, $modo, $hoy, $tramos);
            if ($fila !== null) {
                $out[] = $fila;
            }
        }
        return ['documentos' => $out, 'resumen' => $this->resumen($out)];
    }

    /** Un documento; null si su valor no es positivo (no hay nada que cobrar). */
    public function analizarDocumento(array $d, string $modo, string $hoy, array $tramos = self::TRAMOS_DEF): ?array
    {
        $monto = round((float) $d['monto'], 2);
        if ($monto <= self::TOLERANCIA) {
            return null;
        }
        $emision = (string) $d['fecha_emision'];
        $diasDoc = self::acotar((int) $d['dias_documento']);
        $plazo   = self::acotar((int) ($d['plazo_entidad'] ?? $d['plazo_cliente'] ?? 0));

        $vence = match ($modo) {
            'CLIENTE' => self::sumarDias($emision, $plazo),
            'EMISION' => $emision,
            default   => $d['tipo'] === 'SALDO_INICIAL'
                ? ((string) ($d['vence_documento'] ?? '') !== '' ? (string) $d['vence_documento'] : $emision)
                : self::sumarDias($emision, $diasDoc),
        };

        // Abonos en orden de fecha hasta completar el valor del documento.
        $abonos = is_array($d['abonos'] ?? null) ? $d['abonos'] : [];
        usort($abonos, static fn ($a, $b): int => strcmp((string) $a[0], (string) $b[0]));
        $abonado   = 0.0;
        $ponderado = 0.0;
        $aplicado  = 0.0;
        $cancelada = null;
        $porTramo  = array_fill(0, count($tramos) + 1, 0.0);
        foreach ($abonos as [$fecha, $valor]) {
            $valor = (float) $valor;
            $abonado += $valor;
            if ($cancelada !== null || $valor <= 0) {
                continue;
            }
            $cuenta     = min($valor, max(0.0, $monto - $aplicado));
            $aplicado  += $cuenta;
            $diasAbono  = self::dias($emision, (string) $fecha);
            $ponderado += $cuenta * $diasAbono;
            $porTramo[self::indiceTramo($diasAbono, $tramos)] += $cuenta;
            if ($abonado >= $monto - self::TOLERANCIA) {
                $cancelada = (string) $fecha;
            }
        }
        $abonado = round($abonado, 2);
        $saldo   = round(max(0.0, $monto - $abonado), 2);

        if ($cancelada !== null) {
            $diasPago = self::dias($emision, $cancelada);
            $atraso   = self::dias($vence, $cancelada);
            $estado   = $atraso > 0 ? 'CON_ATRASO' : 'A_TIEMPO';
        } else {
            $diasPago = null;
            $atraso   = $hoy > $vence ? self::dias($vence, $hoy) : null;
            $estado   = $atraso !== null ? 'VENCIDA' : 'AL_DIA';
        }

        return [
            'tipo'            => (string) $d['tipo'],
            'id'              => (int) $d['id'],
            'numero'          => (string) $d['numero'],
            'fecha_emision'   => $emision,
            'dias_documento'  => $diasDoc,
            'plazo_entidad'   => $plazo,
            'vence'           => $vence,
            'monto'           => $monto,
            'abonado'         => $abonado,
            'saldo'           => $saldo,
            'fecha_cancelacion' => $cancelada,
            'dias_pago'       => $diasPago,
            'dias_promedio'   => $aplicado > self::TOLERANCIA ? (int) round($ponderado / $aplicado) : null,
            'dias_atraso'     => $atraso,
            'estado'          => $estado,
            'tramos'          => array_map(static fn (float $x): float => round($x, 2), $porTramo),
        ];
    }

    /**
     * Resumen del cliente: promedios sobre los documentos ya cancelados; los pendientes
     * aportan su cuenta y el saldo vencido.
     */
    public function resumen(array $docs): array
    {
        $canceladas = array_values(array_filter($docs, static fn ($d): bool => $d['fecha_cancelacion'] !== null));
        $nCanc      = count($canceladas);
        $aTiempo    = count(array_filter($canceladas, static fn ($d): bool => $d['estado'] === 'A_TIEMPO'));
        $vencidas   = array_values(array_filter($docs, static fn ($d): bool => $d['estado'] === 'VENCIDA'));

        $prom = static fn (array $xs): ?float => $xs ? round(array_sum($xs) / count($xs), 1) : null;
        $atrasos = array_map(static fn ($d): int => (int) $d['dias_atraso'], $canceladas);

        return [
            'documentos'      => count($docs),
            'canceladas'      => $nCanc,
            'a_tiempo'        => $aTiempo,
            'con_atraso'      => $nCanc - $aTiempo,
            'pct_a_tiempo'    => $nCanc > 0 ? round($aTiempo * 100 / $nCanc, 1) : null,
            'prom_dias_pago'  => $prom(array_map(static fn ($d): int => (int) $d['dias_pago'], $canceladas)),
            'prom_atraso'     => $prom($atrasos),
            'max_atraso'      => $atrasos ? max(0, max($atrasos)) : null,
            'vencidas'        => count($vencidas),
            'saldo_vencido'   => round(array_sum(array_map(static fn ($d): float => $d['saldo'], $vencidas)), 2),
            'total_valor'     => round(array_sum(array_map(static fn ($d): float => $d['monto'], $docs)), 2),
            'total_abonado'   => round(array_sum(array_map(static fn ($d): float => min($d['abonado'], $d['monto']), $docs)), 2),
            'total_saldo'     => round(array_sum(array_map(static fn ($d): float => $d['saldo'], $docs)), 2),
        ] + $this->resumenTramos($docs);
    }

    /**
     * Cobrado por tramo del cliente: `tramo_0`, `tramo_1`… (lo que entra a la fila de
     * totales) y `pct_tramos`: porcentaje ACUMULADO del valor de sus documentos cobrado
     * hasta el final de cada tramo («60% en 30 días, 90% en 60 días…»).
     */
    private function resumenTramos(array $docs): array
    {
        $n = $docs ? count($docs[0]['tramos'] ?? []) : 0;
        $sumas = array_fill(0, $n, 0.0);
        $total = 0.0;
        foreach ($docs as $d) {
            $total += $d['monto'];
            foreach ($d['tramos'] ?? [] as $i => $v) {
                $sumas[$i] += $v;
            }
        }
        $out = ['pct_tramos' => []];
        $acum = 0.0;
        foreach ($sumas as $i => $v) {
            $out['tramo_' . $i] = round($v, 2);
            $acum += $v;
            $out['pct_tramos'][] = $total > 0 ? round($acum * 100 / $total, 1) : null;
        }
        return $out;
    }

    /** Suma de resúmenes de varios clientes (tarjetas de la tarjeta de control). */
    public function resumenGeneral(array $resumenes): array
    {
        $docs = 0; $canc = 0; $aTiempo = 0; $vencidas = 0; $saldoVencido = 0.0;
        $sumaDias = 0.0; $sumaAtraso = 0.0;
        foreach ($resumenes as $r) {
            $docs         += $r['documentos'];
            $canc         += $r['canceladas'];
            $aTiempo      += $r['a_tiempo'];
            $vencidas     += $r['vencidas'];
            $saldoVencido += $r['saldo_vencido'];
            $sumaDias     += (float) ($r['prom_dias_pago'] ?? 0) * $r['canceladas'];
            $sumaAtraso   += (float) ($r['prom_atraso'] ?? 0) * $r['canceladas'];
        }
        return [
            'entidades'      => count($resumenes),
            'documentos'     => $docs,
            'canceladas'     => $canc,
            'pct_a_tiempo'   => $canc > 0 ? round($aTiempo * 100 / $canc, 1) : null,
            'prom_dias_pago' => $canc > 0 ? round($sumaDias / $canc, 1) : null,
            'prom_atraso'    => $canc > 0 ? round($sumaAtraso / $canc, 1) : null,
            'vencidas'       => $vencidas,
            'saldo_vencido'  => round($saldoVencido, 2),
        ];
    }

    private static function acotar(int $dias): int
    {
        return max(-BaseRepository::MAX_DIAS_PLAZO, min(BaseRepository::MAX_DIAS_PLAZO, $dias));
    }

    private static function sumarDias(string $fecha, int $dias): string
    {
        return (new \DateTimeImmutable($fecha))->modify(($dias >= 0 ? '+' : '') . $dias . ' days')->format('Y-m-d');
    }

    /** Días de $desde a $hasta (negativo si $hasta es anterior). */
    private static function dias(string $desde, string $hasta): int
    {
        $a = new \DateTimeImmutable(substr($desde, 0, 10));
        $b = new \DateTimeImmutable(substr($hasta, 0, 10));
        return (int) $a->diff($b)->format('%r%a');
    }
}
