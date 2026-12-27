<?php

declare(strict_types=1);

namespace App\Services\modulos;

/**
 * Mis Finanzas — matemática pura: sin base de datos, sin sesión y sin fecha del sistema.
 * Todo lo que el módulo afirma con números sale de aquí. Prueba: tools/test_mis_finanzas.php
 *
 * Los períodos son 'YYYY-MM' y las tasas, % nominal anual (interés mensual = tasa / 12).
 */
final class MisFinanzasCalculo
{
    /** Semáforo (aprobado el 27-12-2026): límites de verde y de amarillo. */
    public const AHORRO_VERDE   = 10.0;
    public const CUOTAS_VERDE   = 30.0;
    public const CUOTAS_ROJO    = 40.0;
    public const RESERVA_VERDE  = 3.0;
    public const RESERVA_ROJO   = 1.0;

    /** Hasta dónde se sugiere bajar un gasto: parte que se conserva. */
    private const PISO = ['prescindible' => 0.20, 'ajustable' => 0.80];

    /** 50 años: con más, la deuda no se termina con ese pago. */
    private const TOPE_MESES = 600;

    // ─── Meses ─────────────────────────────────────────────────────────────

    public static function sumarMeses(string $periodo, int $n): string
    {
        [$a, $m] = array_map('intval', explode('-', $periodo));
        $t = $a * 12 + $m - 1 + $n;
        return sprintf('%04d-%02d', intdiv($t, 12), $t % 12 + 1);
    }

    /** Fecha de un día dentro del mes; el 31 cae en el último día de los meses cortos. */
    public static function fechaEn(string $periodo, int $dia): string
    {
        $ultimo = (int) date('t', strtotime($periodo . '-01'));
        return $periodo . '-' . sprintf('%02d', max(1, min($dia, $ultimo)));
    }

    /** Interés y seguros que incluía una cuota ya pagada, a partir de lo que se debe DESPUÉS de pagarla. */
    public static function interesPagado(float $saldoDespues, ?float $tasa, float $pago, float $seguros = 0.0): float
    {
        $i = (float) $tasa / 1200;
        $seguros = min($seguros, $pago);
        return round(max(0.0, $saldoDespues + $pago - $seguros) * $i / (1 + $i) + $seguros, 2);
    }

    /**
     * Los dos días del mes de algo quincenal, según la fecha del primero. El 15 va con el fin de mes (31 = último día).
     *
     * @return array{0:int, 1:int, 2:string} día de esa fecha, el otro día y el mes en que empieza el otro
     */
    public static function quincena(string $fecha): array
    {
        $dia = (int) substr($fecha, 8, 2);
        $p = substr($fecha, 0, 7);
        if ($dia <= 15) {
            return [$dia, $dia === 15 ? 31 : $dia + 15, $p];
        }
        $fin = $dia === (int) date('t', strtotime($fecha));
        return [$fin ? 31 : $dia, $fin ? 15 : min(15, $dia - 15), self::sumarMeses($p, 1)];
    }

    // ─── Deudas ────────────────────────────────────────────────────────────

    public static function interesMes(float $saldo, ?float $tasa): float
    {
        return $saldo > 0 ? round($saldo * (float) $tasa / 1200, 2) : 0.0;
    }

    /** Lo que se paga este mes. Si al final sobra hasta el 1 % de una cuota (redondeos), va en la última, como hace el banco. */
    public static function pagoMes(float $cuota, float $debe): float
    {
        return $debe <= $cuota * 1.01 ? $debe : $cuota;
    }

    /** Cuota mensual fija para terminar en $n meses, hacia arriba al centavo para no dejar saldo. */
    public static function cuotaFija(float $monto, ?float $tasa, int $n): float
    {
        $i = (float) $tasa / 1200;
        $c = $i > 0 ? $monto * $i / (1 - (1 + $i) ** -$n) : $monto / $n;
        return ceil(round($c * 100, 6)) / 100;
    }

    /**
     * Meses e interés que faltan pagando siempre la misma cuota.
     *
     * @return array{meses:?int, interes:?float} null si con esa cuota no se termina nunca
     */
    public static function amortizar(float $saldo, ?float $tasa, float $cuota, float $seguros = 0.0): array
    {
        $r = self::planDeudas([['id' => 0, 'saldo' => $saldo, 'tasa' => (float) $tasa, 'cuota' => $cuota, 'seguros' => $seguros]], 0.0, null);
        return ['meses' => $r['meses'], 'interes' => $r['interes']];
    }

    /**
     * Simula el pago de todas las deudas. Cada mes se paga la cuota de cada una y, si hay
     * método, el extra (más las cuotas de las ya terminadas) va a la primera de la fila.
     *
     * @param list<array{id:int, saldo:float, tasa:float, cuota:float, seguros?:float}> $deudas
     *        seguros = parte de la cuota que no baja la deuda (seguros y otros cargos); no se suma al interés
     * @param string|null $metodo 'interes' (mayor tasa primero) | 'saldo' (menor saldo primero) | null (solo las cuotas)
     * @return array{meses:?int, interes:?float, fin:array<int,int>, orden:list<int>}
     */
    public static function planDeudas(array $deudas, float $extra, ?string $metodo): array
    {
        $deudas = array_values(array_filter($deudas, static fn (array $d): bool => $d['saldo'] > 0));
        usort($deudas, match ($metodo) {
            'interes' => static fn (array $a, array $b): int => [$b['tasa'], $a['saldo']] <=> [$a['tasa'], $b['saldo']],
            'saldo'   => static fn (array $a, array $b): int => [$a['saldo'], $b['tasa']] <=> [$b['saldo'], $a['tasa']],
            default   => static fn (array $a, array $b): int => $a['id'] <=> $b['id'],
        });
        $orden = array_column($deudas, 'id');
        $total = array_sum(array_column($deudas, 'cuota')) + max(0.0, $extra);
        $interes = 0.0;
        $fin = [];
        $mes = 0;
        while (count($fin) < count($deudas)) {
            if (++$mes > self::TOPE_MESES) {
                return ['meses' => null, 'interes' => null, 'fin' => $fin, 'orden' => $orden];
            }
            $disponible = $total;
            foreach ($deudas as &$d) {
                if ($d['saldo'] <= 0) {
                    continue;
                }
                $i = self::interesMes($d['saldo'], $d['tasa']);
                $interes += $i;
                $debe = round($d['saldo'] + $i + ($d['seguros'] ?? 0), 2);
                $pago = self::pagoMes($d['cuota'], $debe);
                $d['saldo'] = round($debe - $pago, 2);
                $disponible -= $pago;
            }
            unset($d);
            foreach ($deudas as &$d) {
                if ($metodo !== null && $d['saldo'] > 0 && $disponible > 0) {
                    $pago = min($disponible, $d['saldo']);
                    $d['saldo'] = round($d['saldo'] - $pago, 2);
                    $disponible -= $pago;
                }
                if ($d['saldo'] <= 0 && !isset($fin[$d['id']])) {
                    $fin[$d['id']] = $mes;
                }
            }
            unset($d);
        }
        return ['meses' => $mes, 'interes' => round($interes, 2), 'fin' => $fin, 'orden' => $orden];
    }

    /**
     * Cuánto del pago de una tarjeta cuenta en cada mes. Lo comprado con ella ya se contó como
     * gasto al comprar, así que el pago solo suma la parte que cubre deuda anterior.
     *
     * @param array<string,float> $compras período => comprado con la tarjeta
     * @param array<string,float> $pagos   período => pagado a la tarjeta
     * @return array<string,float> período => lo que cuenta como salida
     */
    public static function pagosTarjeta(array $compras, array $pagos): array
    {
        $meses = array_unique(array_merge(array_keys($compras), array_keys($pagos)));
        sort($meses);
        $neto = $contado = 0.0;
        $out = [];
        foreach ($meses as $m) {
            $neto += ($pagos[$m] ?? 0) - ($compras[$m] ?? 0);
            $out[$m] = round(max(0.0, $neto - $contado), 2);
            $contado = max($contado, $neto);
        }
        return $out;
    }

    // ─── Situación ─────────────────────────────────────────────────────────

    public static function mediana(array $v): float
    {
        if (!$v) {
            return 0.0;
        }
        sort($v);
        $n = count($v);
        $m = intdiv($n, 2);
        return round($n % 2 ? $v[$m] : ($v[$m - 1] + $v[$m]) / 2, 2);
    }

    /**
     * Semáforo: manda el peor indicador y se dice cuál fue.
     *
     * @param float      $salidas gastos + cuotas del mes
     * @param float      $cuotas  cuotas de préstamos, tarjetas y compras a plazos
     * @param float|null $reserva ahorros disponibles; null = no se sabe (el indicador no se usa)
     * @return array{estado:?string, falta:?string, resultado:float, indicadores:array<string,array{valor:float,estado:string}>, motivo:?string}
     */
    public static function semaforo(float $ingreso, float $salidas, float $cuotas, ?float $reserva): array
    {
        $resultado = round($ingreso - $salidas, 2);
        if ($ingreso <= 0 || $salidas <= 0) {
            return ['estado' => null, 'falta' => $ingreso <= 0 ? 'ingreso' : 'gasto', 'resultado' => $resultado, 'indicadores' => [], 'motivo' => null];
        }
        $ahorro = $resultado / $ingreso * 100;
        $peso   = $cuotas / $ingreso * 100;
        // Se compara sin redondear: 40,04 % es más de 40 %.
        $ind = [
            'resultado' => ['valor' => round($ahorro, 1), 'estado' => $resultado < 0 ? 'rojo' : ($ahorro >= self::AHORRO_VERDE - 1e-9 ? 'verde' : 'amarillo')],
            'cuotas'    => ['valor' => round($peso, 1), 'estado' => $peso <= self::CUOTAS_VERDE + 1e-9 ? 'verde' : ($peso <= self::CUOTAS_ROJO + 1e-9 ? 'amarillo' : 'rojo')],
        ];
        if ($reserva !== null) {
            $meses = $reserva / $salidas;
            $ind['reserva'] = ['valor' => round($meses, 1), 'estado' => $meses >= self::RESERVA_VERDE ? 'verde' : ($meses >= self::RESERVA_ROJO ? 'amarillo' : 'rojo')];
        }
        $estado = 'verde';
        $motivo = null;
        foreach (['rojo', 'amarillo'] as $e) {
            foreach ($ind as $clave => $i) {
                if ($i['estado'] === $e) {
                    $estado = $e;
                    $motivo = $clave;
                    break 2;
                }
            }
        }
        return ['estado' => $estado, 'falta' => null, 'resultado' => $resultado, 'indicadores' => $ind, 'motivo' => $motivo];
    }

    /**
     * Valores sugeridos: primero para no gastar más de lo que gana; si ya está en equilibrio,
     * para ahorrar el 10 %. Baja antes lo prescindible, después lo ajustable, y nunca lo fijo.
     *
     * @param list<array{clave:string, clase:string, monto:float}> $lineas
     * @return array{meta:?string, sugerido:array<string,float>, total:float, falta:float} falta > 0: ni así alcanza
     */
    public static function sugerir(float $ingreso, array $lineas): array
    {
        $sug = [];
        $porClase = [];
        foreach ($lineas as $l) {
            $sug[$l['clave']] = round($l['monto'], 2);
            $porClase[$l['clase']][$l['clave']] = (int) round($l['monto'] * 100);
        }
        $total = array_sum($sug);
        $ahorro = round($ingreso * self::AHORRO_VERDE / 100, 2);
        if ($ingreso <= 0 || $total <= 0 || $ingreso - $total >= $ahorro - 0.004) {
            return ['meta' => null, 'sugerido' => $sug, 'total' => round($total, 2), 'falta' => 0.0];
        }
        $meta = $total > $ingreso + 0.004 ? 'equilibrio' : 'ahorro';
        $bajar = (int) round(($total - $ingreso + ($meta === 'ahorro' ? $ahorro : 0)) * 100);
        foreach (self::PISO as $clase => $piso) {
            $margen = array_map(static fn (int $c): int => (int) floor($c * (1 - $piso) + 1e-6), $porClase[$clase] ?? []);
            $posible = array_sum($margen);
            if ($bajar <= 0 || $posible <= 0) {
                continue;
            }
            $quitar = min($bajar, $posible);
            $resto = $quitar;
            foreach ($margen as $clave => $m) {
                $q = min($resto, (int) floor($quitar * $m / $posible));
                $margen[$clave] = $m - $q;
                $sug[$clave] = round($sug[$clave] - $q / 100, 2);
                $resto -= $q;
            }
            foreach ($margen as $clave => $m) {   // centavos del reparto
                $q = min($resto, $m);
                $sug[$clave] = round($sug[$clave] - $q / 100, 2);
                $resto -= $q;
            }
            $bajar -= $quitar;
        }
        return ['meta' => $meta, 'sugerido' => $sug, 'total' => round(array_sum($sug), 2), 'falta' => $bajar / 100];
    }

    /** En qué etapa está frente a sus deudas: una sola recomendación a la vez. */
    public static function etapaDeudas(float $resultado, float $faltaTrasAjustar, ?float $reserva, float $salidas): string
    {
        if ($resultado < 0) {
            return $faltaTrasAjustar > 0 ? 'cumplir' : 'frenar';
        }
        return ($reserva === null || $reserva < $salidas * self::RESERVA_ROJO) ? 'proteger' : 'atacar';
    }

    /**
     * Qué hacer ahora: hasta tres pasos con valores, del más importante al menos. Solo ordena lo ya calculado
     * en la situación; con los mismos datos siempre dice lo mismo. Sin ingreso o sin gastos no recomienda nada.
     *
     * @param array $s la situación completa de MisFinanzasService::situacion()
     * @return list<array<string,mixed>> cada paso con su clave «que»
     */
    public static function recomendar(array $s): array
    {
        if ($s['semaforo']['estado'] === null) {
            return [];
        }
        $t = $s['tipico'];
        $bajar = [];
        foreach ($s['sugerencia']['lineas'] as $l) {
            if ($l['hoy'] - $l['sugerido'] >= 1) {
                $bajar[] = $l + ['menos' => round($l['hoy'] - $l['sugerido'], 2)];
            }
        }
        usort($bajar, static fn (array $a, array $b): int => $b['menos'] <=> $a['menos']);
        $paso = $bajar ? ['que' => 'bajar', 'meta' => $s['sugerencia']['meta'], 'lineas' => array_slice($bajar, 0, 3), 'mas' => max(0, count($bajar) - 3),
            'total' => round(array_sum(array_column($bajar, 'menos')), 2)] : null;
        $p = [];

        $seguro = !empty($t['seguro']);
        if ($t['resultado'] < 0) {
            if ($seguro) {
                $p[] = ['que' => 'otros', 'monto' => -$t['resultado'], 'suele' => $t['otros']];
            }
            $paso && $p[] = $paso;
            if ($s['sugerencia']['falta'] > 0 && !$seguro) {
                $p[] = ['que' => 'falta', 'monto' => (float) $s['sugerencia']['falta'], 'cuotas' => $t['cuotas'] > 0, 'solo' => $paso === null];
            }
            if ($s['por_cobrar']['vencido'] > 0) {
                $p[] = ['que' => 'cobrar', 'monto' => $s['por_cobrar']['vencido']];
            }
            $p[] = ['que' => 'no_deuda'];
            return array_slice($p, 0, 3);
        }

        // Un mes normal le alcanza, pero este no.
        $m = $s['mes'];
        $cierre = round($m['resultado'] + $m['ingresos_estimado'] - $m['salidas_estimado'], 2);
        if ($cierre < 0) {
            $p[] = ['que' => 'este_mes', 'monto' => -$cierre];
        }
        $sobra = floor($t['resultado']);
        // Lo fijo ya cubre el mes: lo que entró de otros ingresos se puede destinar completo.
        $extra = $seguro ? floor(min($m['otros_hecho'], $cierre)) : 0.0;
        if ($extra >= 1) {
            $d = self::destinoSobrante($s, max(1.0, $sobra));
            $p[] = ['que' => 'extra', 'monto' => $extra, 'deuda' => $d['que'] === 'deuda' ? $d['nombre'] : null];
        }
        if ($sobra >= 1) {
            $p[] = self::destinoSobrante($s, $sobra);
        }
        $paso && $p[] = $paso;
        if ($s['semaforo']['indicadores']['cuotas']['estado'] !== 'verde') {
            $p[] = ['que' => 'cuotas', 'pct' => $s['semaforo']['indicadores']['cuotas']['valor']];
        }
        return array_slice($p, 0, 3);
    }

    /** Lo que sobra va a un solo lugar a la vez: un mes de ahorros, la deuda, y luego tres meses de ahorros. */
    private static function destinoSobrante(array $s, float $sobra): array
    {
        $salidas = $s['tipico']['salidas'];
        $reserva = (float) $s['reserva'];
        $plan = $s['plan'];
        $op = $plan['opciones'];
        $primera = $op['interes']['orden'][0] ?? null;
        $guardar = static fn (float $meses, ?string $luego): array => ['que' => 'guardar', 'monto' => $sobra, 'objetivo' => round($salidas * $meses, 2), 'gastos' => $meses,
            'meses' => (int) ceil(($salidas * $meses - $reserva) / $sobra - 1e-9), 'luego' => $luego, 'sin_anotar' => $s['reserva'] === null];
        if ($plan['total'] > 0) {
            if ($reserva < $salidas * self::RESERVA_ROJO) {
                return $guardar(self::RESERVA_ROJO, $primera);
            }
            $antes = $op['actual'];
            $con = $op['interes'];
            $ahorra = $antes['interes'] !== null && $con['interes'] !== null ? round($antes['interes'] - $con['interes'], 2) : null;
            // Sin interés que ahorrar no hay apuro en adelantar pagos.
            if ($ahorra === null || $ahorra >= 1 || $reserva >= $salidas * self::RESERVA_VERDE) {
                return ['que' => 'deuda', 'monto' => $sobra, 'nombre' => $primera, 'ahorra' => $ahorra,
                    'antes' => $antes['meses'] !== null && $con['meses'] !== null ? $antes['meses'] - $con['meses'] : null];
            }
        }
        return $reserva < $salidas * self::RESERVA_VERDE ? $guardar(self::RESERVA_VERDE, null) : ['que' => 'meta', 'monto' => $sobra];
    }

    // ─── Próximos meses ────────────────────────────────────────────────────

    /**
     * Repite el mes típico $n veces y paga las deudas mes a mes: al terminar una, su cuota queda libre.
     *
     * @param float $gastos lo que gasta al mes SIN las cuotas (incluye lo que compra con tarjeta)
     * @param list<array{id:int, nombre:string, saldo:float, tasa:?float, cuota:float, seguros?:float, compras:float, desde:string}> $deudas
     *        compras = lo que sigue comprando cada mes con esa tarjeta; desde = período del próximo pago
     * @param array<string, array{ingreso:float, gastos:float, compras:array<int,float>}> $etapas nuevo mes típico desde ese período
     * @param array<string,float> $extra gastos de un solo mes, por período
     * @return array{meses:list<array{periodo:string, ingreso:float, gastos:float, cuotas:float, cuotas_de:array<int,float>, resultado:float, acumulado:float, deuda:float, terminan:list<string>}>, sin_dinero:?string}
     *         sin_dinero = primer mes en que los ahorros ya no alcanzan
     */
    public static function proyectar(float $ingreso, float $gastos, array $deudas, float $ahorros, string $primero, int $n, array $etapas = [], array $extra = []): array
    {
        $out = [];
        $sin = null;
        $acum = $ahorros;
        for ($i = 0; $i < $n; $i++) {
            $p = self::sumarMeses($primero, $i);
            if (isset($etapas[$p])) {
                ['ingreso' => $ingreso, 'gastos' => $gastos] = $etapas[$p];
                foreach ($deudas as &$d) {
                    $d['compras'] = round((float) ($etapas[$p]['compras'][$d['id']] ?? 0), 2);
                }
                unset($d);
            }
            $cuotas = 0.0;
            $terminan = $de = [];
            foreach ($deudas as &$d) {
                if ($d['saldo'] <= 0 && $d['compras'] <= 0) {
                    continue;
                }
                $habia = $d['saldo'] > 0;
                $pago = 0.0;
                $debe = round($d['saldo'] + self::interesMes($d['saldo'], $d['tasa']), 2);
                if ($p >= $d['desde']) {
                    $debe = round($debe + ($habia ? $d['seguros'] ?? 0 : 0), 2);
                    $pago = self::pagoMes($d['cuota'], round($debe + $d['compras'], 2));
                }
                $d['saldo'] = round($debe + $d['compras'] - $pago, 2);
                $de[$d['id']] = round(max(0.0, $pago - $d['compras']), 2);   // lo comprado ya está en los gastos
                $cuotas += $de[$d['id']];
                if ($habia && $d['saldo'] <= 0) {
                    $terminan[] = $d['nombre'];
                }
            }
            unset($d);
            $gasta = $gastos + ($extra[$p] ?? 0.0);
            $res = round($ingreso - $gasta - $cuotas, 2);
            $acum = round($acum + $res, 2);
            if ($acum < 0 && $sin === null) {
                $sin = $p;
            }
            $out[] = ['periodo' => $p, 'ingreso' => round($ingreso, 2), 'gastos' => round($gasta, 2), 'cuotas' => round($cuotas, 2), 'cuotas_de' => $de, 'resultado' => $res,
                'acumulado' => $acum, 'deuda' => round(array_sum(array_column($deudas, 'saldo')), 2), 'terminan' => $terminan];
        }
        return ['meses' => $out, 'sin_dinero' => $sin];
    }

    // ─── Dinero disponible ─────────────────────────────────────────────────

    /**
     * Recorre día a día el dinero que tiene: lo que recibe y paga en su fecha, y lo variable repartido entre los días.
     *
     * @param list<array{fecha:string, monto:float}> $eventos positivo = recibe; negativo = paga
     * @param array<string, array{desde:string, ingreso:float, gasto:float}> $diario período => lo variable de cada día, desde ese día
     * @return array{corto:?array{fecha:string, falta:float}, libre:float}
     *         corto = primer día sin dinero y lo máximo que faltaría; libre = lo que puede gastar sin llegar a eso, sin confiar en ingresos aproximados
     */
    public static function caja(float $saldo, string $hoy, string $hasta, array $eventos, array $diario): array
    {
        $dia = [];
        foreach ($eventos as $e) {
            $dia[$e['fecha']] = ($dia[$e['fecha']] ?? 0) + $e['monto'];
        }
        $seguro = $saldo;
        $min = $minSeguro = null;
        $corto = null;
        for ($f = $hoy; $f <= $hasta; $f = date('Y-m-d', strtotime($f . ' +1 day'))) {
            $v = $diario[substr($f, 0, 7)] ?? null;
            $v = $v && $f >= $v['desde'] ? $v : ['ingreso' => 0.0, 'gasto' => 0.0];
            $saldo += ($dia[$f] ?? 0) + $v['ingreso'] - $v['gasto'];
            $seguro += ($dia[$f] ?? 0) - $v['gasto'];
            if ($saldo < -0.005 && $corto === null) {
                $corto = $f;
            }
            $min = min($min ?? $saldo, $saldo);
            $minSeguro = min($minSeguro ?? $seguro, $seguro);
        }
        return ['corto' => $corto !== null ? ['fecha' => $corto, 'falta' => round(-$min, 2)] : null, 'libre' => round(max(0.0, (float) $minSeguro), 2)];
    }

    /** Interés anual con el que ese saldo se termina en $n cuotas. 0 si las cuotas solo suman el saldo; null si pasaría del 100 %. */
    public static function tasaDe(float $saldo, float $cuota, int $n): ?float
    {
        if ($cuota * $n <= $saldo * 1.005) {
            return 0.0;
        }
        if (self::cuotaFija($saldo, 100.0, $n) < $cuota) {
            return null;
        }
        [$a, $b] = [0.0, 100.0];
        for ($i = 0; $i < 40; $i++) {
            $m = ($a + $b) / 2;
            self::cuotaFija($saldo, $m, $n) < $cuota ? $a = $m : $b = $m;
        }
        return round($b, 2);
    }

    // ─── Cobrar lo pendiente ───────────────────────────────────────────────

    /** Un pago único a las deudas, primero la de más interés; las que no cobran interés no se adelantan. */
    private static function adelantar(array $deudas, float $monto): array
    {
        $deudas = array_filter($deudas, static fn (array $d): bool => $d['saldo'] > 0 && (float) $d['tasa'] > 0);
        usort($deudas, static fn (array $a, array $b): int => [$b['tasa'], $a['saldo']] <=> [$a['tasa'], $b['saldo']]);
        $r = [];
        foreach ($deudas as $d) {
            $pago = round(min($monto, $d['saldo']), 2);
            if ($pago < 0.01) {
                break;
            }
            $a = self::amortizar($d['saldo'], $d['tasa'], $d['cuota'], (float) ($d['seguros'] ?? 0));
            $b = $pago >= $d['saldo'] ? ['meses' => 0, 'interes' => 0.0] : self::amortizar(round($d['saldo'] - $pago, 2), $d['tasa'], $d['cuota'], (float) ($d['seguros'] ?? 0));
            $sabe = $a['meses'] !== null && $b['meses'] !== null;
            $r[] = ['que' => 'deuda', 'nombre' => $d['nombre'], 'monto' => $pago, 'termina' => $pago >= $d['saldo'],
                'ahorra' => $sabe ? round($a['interes'] - $b['interes'], 2) : null, 'antes' => $sabe ? $a['meses'] - $b['meses'] : null];
            $monto = round($monto - $pago, 2);
        }
        return $r;
    }

    /**
     * Qué cambia si cobra lo que le deben. Es dinero de una sola vez: mejora este mes, no los meses normales.
     * El orden para usarlo es el de destinoSobrante(): el mes, un mes de ahorros, la deuda y tres meses de ahorros.
     *
     * @param array $s la situación completa de MisFinanzasService::situacion()
     */
    public static function cobro(array $s, float $monto): array
    {
        $m = $s['mes'];
        // Lo que ya está en el mes como aproximado no se suma otra vez.
        $repetido = round(min($monto, $s['tipico']['seguro'] ? $m['cobrar_ya_contado'] : $m['ingresos_estimado']), 2);
        $nuevo = round($monto - $repetido, 2);
        $antes = round($m['ingresos'] + $m['ingresos_estimado'] - $m['salidas'] - $m['salidas_estimado'], 2);
        $caja = $s['cuentas']['cierre'] ?? null;

        $pasos = [];
        $resto = $nuevo;
        $usar = static function (string $que, float $hasta, array $x = []) use (&$pasos, &$resto): void {
            $v = round(min($resto, max(0.0, $hasta)), 2);
            if ($v >= 0.01) {
                $pasos[] = ['que' => $que, 'monto' => $v] + $x;
                $resto = round($resto - $v, 2);
            }
        };
        $usar('mes', -($caja ?? $antes));
        $salidas = $s['tipico']['salidas'];
        $reserva = (float) $s['reserva'];
        $vivas = array_filter($s['deudas'], static fn (array $d): bool => $d['saldo'] > 0);
        if ($vivas) {
            $usar('guardar', $salidas * self::RESERVA_ROJO - $reserva, ['gastos' => self::RESERVA_ROJO]);
            $reserva = max($reserva, $salidas * self::RESERVA_ROJO);
            foreach (self::adelantar($s['deudas'], $resto) as $x) {
                if ($x['ahorra'] === null || $x['ahorra'] >= 1) {
                    $usar('deuda', $x['monto'], $x);
                }
            }
        }
        $usar('guardar', $salidas * self::RESERVA_VERDE - $reserva, ['gastos' => self::RESERVA_VERDE]);
        $usar('libre', $resto);

        $sin = null;
        foreach ($s['proximos']['meses'] ?? [] as $x) {
            if ($x['acumulado'] + $nuevo < 0) {
                $sin = $x['periodo'];
                break;
            }
        }
        // Terminar una deuda deja libre su cuota: la que más cuota libera por cada dólar.
        $caben = array_filter($vivas, static fn (array $d): bool => $d['saldo'] <= $nuevo && $d['cuota'] > 0);
        usort($caben, static fn (array $a, array $b): int => $b['cuota'] / $b['saldo'] <=> $a['cuota'] / $a['saldo']);
        $libera = $caben ? ['nombre' => $caben[0]['nombre'], 'saldo' => $caben[0]['saldo'], 'cuota' => $caben[0]['cuota']] : null;
        return ['libera' => $libera, 'monto' => $monto, 'repetido' => $repetido, 'nuevo' => $nuevo, 'antes' => $antes, 'despues' => round($antes + $nuevo, 2),
            'caja' => $caja === null ? null : [$caja, round($caja + $nuevo, 2)], 'normal' => $s['tipico']['resultado'], 'pasos' => $pasos,
            'todo_deuda' => self::adelantar($s['deudas'], $nuevo), 'sin_tasa' => array_values(array_column(array_filter($vivas, static fn (array $d): bool => $d['tasa'] === null), 'nombre')),
            // Solo si dijo cuánto tiene; sin ese dato la fecha no dice nada.
            'sin_dinero' => $s['proximos'] !== null && ($caja !== null || $s['reserva'] !== null) ? [$s['proximos']['sin_dinero'], $sin] : null];
    }

    // ─── Unir deudas en un préstamo ────────────────────────────────────────

    /** Interés más seguros y otros cargos hasta terminar; null si con esas cuotas no se termina. */
    private static function costoPlan(array $deudas, array $plan): ?float
    {
        if ($plan['interes'] === null) {
            return null;
        }
        return round($plan['interes'] + array_sum(array_map(static fn (array $d): float => (float) ($d['seguros'] ?? 0) * ($plan['fin'][$d['id']] ?? 0), $deudas)), 2);
    }

    /**
     * Compara seguir pagando esas deudas como hoy con cancelarlas con un solo préstamo.
     *
     * @param list<array{id:int, saldo:float, tasa:float, cuota:float, seguros?:float}> $deudas las que se cancelan
     * @param array{monto:?float, tasa:float, plazo:int, cuota:?float, gastos:float, cancelar:float} $n
     *        monto null = lo justo; cuota = la que ofrece el banco, con seguros; gastos y cancelar se pagan una vez
     * @return array veredicto: conviene (cuesta menos y la cuota no sube) | rapido (cuesta menos, pero la cuota sube)
     *         | alivia (la cuota baja, pero cuesta más) | mejor_sin (pagar eso mismo sin préstamo cuesta menos) | no
     */
    public static function unir(array $deudas, array $n): array
    {
        $saldo = round(array_sum(array_column($deudas, 'saldo')), 2);
        $unaVez = round($n['gastos'] + $n['cancelar'], 2);
        $necesita = round($saldo + $unaVez, 2);
        $monto = $n['monto'] ?? $necesita;
        $plazo = $n['plazo'];
        $fija = self::cuotaFija($monto, $n['tasa'], $plazo);
        if ($n['cuota'] !== null && $n['cuota'] < $fija * 0.99) {
            throw new \InvalidArgumentException('Con ese interés y esos meses la cuota no puede ser menor que ' . number_format($fija, 2) . '. Revise los datos que le dio el banco.');
        }
        $seguros = round(max(0.0, (float) $n['cuota'] - $fija), 2);
        $cuota = round($fija + $seguros, 2);
        $costoCon = static fn (float $tasa, int $meses): float => round((float) self::amortizar($monto, $tasa, self::cuotaFija($monto, $tasa, $meses))['interes'] + $seguros * $meses + $unaVez, 2);
        $costo = $costoCon($n['tasa'], $plazo);

        $hoy = self::planDeudas($deudas, 0.0, null);
        $costoHoy = self::costoPlan($deudas, $hoy);
        $cuotaHoy = round(array_sum(array_map(static fn (array $d): float => self::pagoMes($d['cuota'], round($d['saldo'] + self::interesMes($d['saldo'], $d['tasa']) + ($d['seguros'] ?? 0), 2)), $deudas)), 2);
        // Sin préstamo, poniendo cada mes lo mismo (o lo que ya paga, si es más) y empezando por la de más interés.
        $sin = self::planDeudas($deudas, max(0.0, $cuota - array_sum(array_column($deudas, 'cuota'))), 'interes');
        $costoSin = self::costoPlan($deudas, $sin);

        $barato = $costoHoy === null || $costoHoy - $costo >= 1;
        $sube = $cuota > $cuotaHoy + 0.005;
        $veredicto = match (true) {
            $barato && !$sube => 'conviene',
            $sube && $costoSin !== null && $costoSin <= $costo => 'mejor_sin',
            $barato => 'rapido',
            $cuota < $cuotaHoy - 0.005 => 'alivia',
            default => 'no',
        };

        // Hasta dónde sigue costando menos que hoy, y desde cuántos meses la cuota no sube.
        $tasaMax = $plazoMax = $plazoMin = null;
        if ($costoHoy !== null) {
            $tope = $costoHoy - 1;
            if ($costoCon(0.0, $plazo) <= $tope) {
                [$a, $b] = [0, 10000];
                while ($a < $b) {
                    $m = intdiv($a + $b + 1, 2);
                    $costoCon($m / 100, $plazo) <= $tope ? $a = $m : $b = $m - 1;
                }
                $tasaMax = floor($a / 10) / 10;   // se muestra con un decimal: hacia abajo, para que siga siendo cierto
            }
            if ($costoCon($n['tasa'], 1) <= $tope) {
                [$a, $b] = [1, 360];
                while ($a < $b) {
                    $m = intdiv($a + $b + 1, 2);
                    $costoCon($n['tasa'], $m) <= $tope ? $a = $m : $b = $m - 1;
                }
                $plazoMax = $a;
            }
        }
        for ($m = 1; $m <= 360 && $plazoMin === null; $m++) {
            $plazoMin = self::cuotaFija($monto, $n['tasa'], $m) + $seguros <= $cuotaHoy + 0.005 ? $m : null;
        }
        return [
            'veredicto' => $veredicto, 'saldo' => $saldo, 'monto' => $monto, 'necesita' => $necesita, 'una_vez' => $unaVez, 'plazo' => $plazo, 'tasa' => $n['tasa'],
            'poner' => round(max(0.0, $necesita - $monto), 2), 'sobra' => round(max(0.0, $monto - $necesita), 2),
            'cuota' => $cuota, 'seguros' => $seguros, 'costo' => $costo,
            'hoy' => ['cuota' => $cuotaHoy, 'costo' => $costoHoy, 'meses' => $hoy['meses']],
            'sin' => ['costo' => $costoSin, 'meses' => $sin['meses'], 'paga' => round(max($cuota, array_sum(array_column($deudas, 'cuota'))), 2)],
            'ahorra' => $costoHoy !== null ? round($costoHoy - $costo, 2) : null,
            'tasa_max' => $tasaMax, 'plazo_max' => $plazoMax, 'plazo_min' => $plazoMin,
        ];
    }

    /**
     * Cuánto hay que pedir para cancelar esas deudas y qué cuota quedaría en varios plazos.
     * Sin el interés del préstamo, la cuota es solo el capital y se dice hasta qué interés cuesta menos que hoy.
     *
     * @return array{opciones: list<array{plazo:int, cuota:float, ahorra:?float, veredicto:?string, tasa_total:?float}>}
     */
    public static function cuanto(array $deudas, ?float $tasa, float $gastos, float $cancelar): array
    {
        $opciones = [];
        $meses = self::planDeudas($deudas, 0.0, null)['meses'];
        foreach ($meses !== null && $meses > 60 ? [36, 60, 84, 120, 180, 240] : [12, 24, 36, 48, 60] as $plazo) {
            $r = self::unir($deudas, ['monto' => null, 'tasa' => $tasa ?? 0.0, 'plazo' => $plazo, 'cuota' => null, 'gastos' => $gastos, 'cancelar' => $cancelar]);
            $opciones[] = ['plazo' => $plazo, 'cuota' => $r['cuota'], 'ahorra' => $tasa === null ? null : $r['ahorra'], 'veredicto' => $tasa === null ? null : $r['veredicto'], 'tasa_total' => $r['hoy']['costo'] === null ? null : $r['tasa_max']];
        }
        return ['saldo' => $r['saldo'], 'necesita' => $r['necesita'], 'gastos' => $gastos, 'cancelar' => $cancelar, 'tasa' => $tasa, 'hoy' => $r['hoy'], 'opciones' => $opciones];
    }

    // ─── ¿Qué pasa si…? ────────────────────────────────────────────────────

    /**
     * @param array{ingreso:float, salidas:float, cuotas:float, reserva:?float} $base
     * @param array{tipo:string, monto:float, cuotas?:int, tasa?:?float} $cambio
     *        tipo: compra | prestamo | mas_gasto | menos_gasto | mas_ingreso | menos_ingreso
     * @return array antes, despues, veredicto ('si'|'cuidado'|'no'), cuota, plazo, costo, cuota_max, meses_ahorro
     */
    public static function simular(array $base, array $cambio): array
    {
        $antes = self::semaforo($base['ingreso'], $base['salidas'], $base['cuotas'], $base['reserva']);
        $n = $base;
        $monto = $cambio['monto'];
        $cuota = null;
        $plazo = null;
        $costo = null;
        $ahorroMeses = null;
        switch ($cambio['tipo']) {
            case 'compra':
            case 'prestamo':
                $plazo = max(1, (int) ($cambio['cuotas'] ?? 1));
                $cuota = self::cuotaFija($monto, $cambio['tasa'] ?? 0, $plazo);
                $costo = self::amortizar($monto, $cambio['tasa'] ?? 0, $cuota)['interes'];
                $n['salidas'] += $cuota;
                $n['cuotas']  += $cuota;
                if ($cambio['tipo'] === 'compra' && $antes['resultado'] > 0) {
                    $ahorroMeses = (int) ceil(round($monto / $antes['resultado'], 6));
                }
                break;
            case 'mas_gasto':     $n['salidas'] += $monto; break;
            case 'menos_gasto':   $n['salidas'] = max(0.0, $n['salidas'] - $monto); break;
            case 'mas_ingreso':   $n['ingreso'] += $monto; break;
            case 'menos_ingreso': $n['ingreso'] = max(0.0, $n['ingreso'] - $monto); break;
            default: throw new \InvalidArgumentException('Elija qué quiere consultar.');
        }
        $despues = self::semaforo($n['ingreso'], $n['salidas'], $n['cuotas'], $n['reserva']);
        $ind = $despues['indicadores'];
        // La reserva no decide si conviene la compra: solo el resultado del mes y el peso de las cuotas.
        $estados = [$ind['resultado']['estado'] ?? ($despues['resultado'] < 0 || $n['ingreso'] <= 0 ? 'rojo' : 'verde'), $ind['cuotas']['estado'] ?? 'verde'];
        $veredicto = in_array('rojo', $estados, true) ? 'no' : (in_array('amarillo', $estados, true) ? 'cuidado' : 'si');
        $max = min($antes['resultado'], $base['ingreso'] * self::CUOTAS_VERDE / 100 - $base['cuotas']);
        $meses = $plazo ?? 12;
        return [
            'antes'        => $antes + ['acumulado' => round($antes['resultado'] * $meses, 2)],
            'despues'      => $despues + ['acumulado' => round($despues['resultado'] * $meses, 2)],
            'veredicto'    => $veredicto,
            'cuota'        => $cuota,
            'plazo'        => $plazo,
            'meses'        => $meses,
            'interes'      => $costo,
            'cuota_max'    => round(max(0.0, $max), 2),
            'meses_ahorro' => $ahorroMeses,
        ];
    }
}
