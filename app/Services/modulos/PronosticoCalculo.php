<?php

declare(strict_types=1);

namespace App\Services\modulos;

/**
 * Motor de cálculo del módulo Pronósticos: solo matemática, sin base de datos ni sesión
 * (por eso se prueba con series de resultado conocido: tools/test_pronosticos.php).
 *
 * Trabaja con una serie de MESES CERRADOS seguidos (un mes sin ventas vale 0). El mes en
 * curso nunca entra a la serie: está incompleto y haría parecer que las ventas caen.
 *
 * Cómo elige el método: cada candidato pronostica meses que ya pasaron usando solo lo que se
 * sabía hasta entonces, y gana el que menos se equivocó con ESTA serie. Un método más
 * complejo solo reemplaza a uno más simple si mejora de forma clara (MEJORA_MINIMA). El rango
 * sale del tamaño de esos mismos errores, no de una fórmula teórica.
 */
final class PronosticoCalculo
{
    /** Meses de historial para pronosticar, para usar tendencia y para usar temporadas. */
    public const MIN_MESES      = 6;
    public const MIN_TENDENCIA  = 12;
    public const MIN_TEMPORADAS = 24;

    /** Meses en cero seguidos que se toman como «dejó de vender»: el historial arranca después. */
    private const MESES_PAUSA = 6;

    /** Cuánto debe bajar el error un método más complejo para reemplazar al anterior. */
    private const MEJORA_MINIMA = 0.05;

    /** Amortiguación de la tendencia: una subida o caída no sigue igual para siempre. */
    private const AMORTIGUACION = 0.88;

    /** Un mes es fuerte o débil si se aleja al menos esto de un mes normal. */
    private const UMBRAL_TEMPORADA = 0.10;

    public const METODOS = [
        'promedio3'    => 'Promedio de los últimos 3 meses',
        'promedio6'    => 'Promedio de los últimos 6 meses',
        'tendencia'    => 'Tendencia de los últimos meses',
        'temporadas'   => 'Tendencia y temporadas del año',
    ];

    /** t de Student (80 % central) según los grados de libertad: con pocas pruebas el rango se abre. */
    private const T80 = [1 => 3.08, 2 => 1.89, 3 => 1.64, 4 => 1.53, 5 => 1.48, 6 => 1.44, 7 => 1.41, 8 => 1.40, 9 => 1.38, 10 => 1.37, 11 => 1.36];

    // ─── Preparación de la serie ───────────────────────────────────────────

    /** Suma meses a un «YYYY-MM». */
    public static function sumarMeses(string $mes, int $n): string
    {
        [$a, $m] = array_map('intval', explode('-', $mes));
        $t = $a * 12 + ($m - 1) + $n;
        return sprintf('%04d-%02d', intdiv($t, 12), $t % 12 + 1);
    }

    /**
     * De ventas por día a la serie de meses cerrados: seguidos, sin el mes en curso.
     *
     *  - Arranca en el primer mes con ventas o, si hubo una pausa de 6 meses o más, después
     *    de ella (lo anterior ya no describe al negocio de hoy).
     *  - Si la primera venta fue pasada la primera semana, ese mes está a medias y no cuenta.
     *
     * @param  array<string,float> $dias 'YYYY-MM-DD' => venta
     * @return array{serie: array<string,float>, pausa: bool}
     */
    public static function serieMensual(array $dias, string $mesActual, string $primerMesConsultado = ''): array
    {
        ksort($dias);
        $meses = $primerDia = [];
        foreach ($dias as $dia => $venta) {
            $mes = substr((string) $dia, 0, 7);
            if ($mes >= $mesActual) {
                continue;
            }
            $meses[$mes] = ($meses[$mes] ?? 0.0) + (float) $venta;
            $primerDia[$mes] ??= (int) substr((string) $dia, 8, 2);
        }
        $meses = array_filter($meses, static fn (float $v): bool => abs($v) > 0.004);
        if (!$meses) {
            return ['serie' => [], 'pausa' => false];
        }

        $inicio = (string) array_key_first($meses);
        $pausa  = false;
        $previo = $inicio;
        foreach (array_keys($meses) as $mes) {
            if ($mes > self::sumarMeses($previo, self::MESES_PAUSA)) {
                $inicio = $mes;
                $pausa  = true;
            }
            $previo = $mes;
        }
        // Mes de arranque a medias. Si es el borde de lo consultado, había ventas antes.
        if ($inicio !== $primerMesConsultado && $primerDia[$inicio] > 7) {
            $inicio = self::sumarMeses($inicio, 1);
        }

        $serie = [];
        for ($m = $inicio; $m < $mesActual; $m = self::sumarMeses($m, 1)) {
            $serie[$m] = round($meses[$m] ?? 0.0, 2);
        }
        return ['serie' => $serie, 'pausa' => $pausa];
    }

    /**
     * ¿Hay con qué pronosticar? '' si sí; si no, el motivo:
     * 'poco_historial', 'sin_ventas_recientes' o 'pocos_meses_con_ventas'.
     */
    public static function motivoSinPronostico(array $serie): string
    {
        $y = array_values($serie);
        if (count($y) < self::MIN_MESES) {
            return 'poco_historial';
        }
        if (array_sum(array_map('abs', array_slice($y, -3))) < 0.01) {
            return 'sin_ventas_recientes';
        }
        $ultimos = array_slice($y, -12);
        if (count(array_filter($ultimos, static fn (float $v): bool => $v > 0)) < max(4, count($ultimos) / 2)) {
            return 'pocos_meses_con_ventas';
        }
        return '';
    }

    /** Meses hacia adelante que el historial permite (sin contar el mes en curso). */
    public static function horizonteMaximo(int $nMeses): int
    {
        return match (true) {
            $nMeses < self::MIN_MESES      => 0,
            $nMeses < self::MIN_TENDENCIA  => 3,
            $nMeses < self::MIN_TEMPORADAS => 6,
            default                        => 12,
        };
    }

    // ─── Pronóstico ────────────────────────────────────────────────────────

    /**
     * Pronóstico de los próximos $pasos meses (el primero es el mes en curso).
     *
     * @param  array<string,float> $serie meses cerrados seguidos
     * @return array{metodo:string, meses: array<string, array{valor:float,min:float,max:float}>,
     *               error: ?float, pruebas: array<string, array{real:float, pronostico:float}>}
     */
    public static function pronosticar(array $serie, int $pasos): array
    {
        $claves = array_keys($serie);
        $y      = array_values($serie);
        $n      = count($y);
        $mes0   = (int) substr((string) $claves[0], 5, 2) - 1;

        $candidatos = ['promedio3', 'promedio6'];
        $desde      = 3;
        if ($n >= self::MIN_TENDENCIA) {
            $candidatos[] = 'tendencia';
            $desde        = max(6, $n - 8);
        }
        if ($n >= self::MIN_TEMPORADAS) {
            $candidatos[] = 'temporadas';
            $desde        = max(18, $n - 12);
        }

        $mejor = null;
        foreach ($candidatos as $metodo) {
            $prueba = self::probar($metodo, $y, $mes0, $desde, $pasos);
            if ($mejor === null || $prueba['error'] < $mejor['error'] * (1 - self::MEJORA_MINIMA)) {
                $mejor = $prueba + ['metodo' => $metodo];
            }
        }

        $valores = self::proyectar($mejor['metodo'], $y, $mes0, $pasos);
        $anchos  = self::anchos($mejor['errores'], $pasos);
        $base    = max(0.01, $mejor['media']);
        $meses   = [];
        $ultimo  = (string) end($claves);
        foreach ($valores as $h => $v) {
            // El error crece con el tamaño del mes: diciembre se equivoca en más dólares que febrero.
            $w = $anchos[$h] * min(2.5, max(0.4, $v / $base));
            $meses[self::sumarMeses($ultimo, $h + 1)] = [
                'valor' => round($v, 2),
                'min'   => round(max(0.0, $v - $w), 2),
                'max'   => round($v + $w, 2),
            ];
        }

        $pruebas = [];
        foreach ($mejor['unPaso'] as $i => $p) {
            $pruebas[(string) $claves[$i]] = ['real' => $y[$i], 'pronostico' => round($p, 2)];
        }
        $real = array_sum(array_map('abs', array_column($pruebas, 'real')));
        $dif  = array_sum(array_map(static fn (array $p): float => abs($p['real'] - $p['pronostico']), $pruebas));

        return [
            'metodo'  => $mejor['metodo'],
            'meses'   => $meses,
            'error'   => $real > 0 ? round($dif / $real * 100, 1) : null,
            'pruebas' => $pruebas,
        ];
    }

    /** Pronostica meses ya pasados con un método y mide cuánto se equivocó. */
    private static function probar(string $metodo, array $y, int $mes0, int $desde, int $pasos): array
    {
        $n = count($y);
        $errores = $unPaso = [];
        $absoluto = $real = $suma = 0.0;
        $cuantos  = 0;
        for ($o = $desde; $o < $n; $o++) {
            $p = self::proyectar($metodo, array_slice($y, 0, $o), $mes0, min($pasos, $n - $o));
            $unPaso[$o] = $p[0];
            foreach ($p as $h => $v) {
                $errores[$h][] = $y[$o + $h] - $v;
                if ($h < 3) {
                    $absoluto += abs($y[$o + $h] - $v);
                    $real     += abs($y[$o + $h]);
                    $suma     += $v;
                    $cuantos++;
                }
            }
        }
        return [
            'error'   => $real > 0 ? $absoluto / $real : 1.0,
            'errores' => $errores,
            'unPaso'  => $unPaso,
            'media'   => $cuantos ? $suma / $cuantos : 0.0,
        ];
    }

    /**
     * Medio ancho del rango (8 de cada 10 casos) por cada mes hacia adelante. Nunca se angosta
     * al alejarse; donde ya no hay suficientes pruebas, crece con la raíz de la distancia.
     */
    private static function anchos(array $errores, int $pasos): array
    {
        $out = [];
        $ultimoMedido = 0;
        $anchoMedido  = 0.0;
        for ($h = 0; $h < $pasos; $h++) {
            $e = $errores[$h] ?? [];
            if ($h === 0 || count($e) >= 4) {
                $rmse  = $e ? sqrt(array_sum(array_map(static fn (float $x): float => $x * $x, $e)) / count($e)) : 0.0;
                $ancho = $rmse * (self::T80[max(1, count($e) - 1)] ?? 1.33);
                $anchoMedido  = max($anchoMedido, $ancho);
                $ultimoMedido = $h;
                $out[$h] = $anchoMedido;
            } else {
                $out[$h] = $anchoMedido * sqrt(($h + 1) / ($ultimoMedido + 1));
            }
        }
        return $out;
    }

    /** @return list<float> Próximos $pasos valores según el método (nunca negativos). */
    private static function proyectar(string $metodo, array $y, int $mes0, int $pasos): array
    {
        $n = count($y);
        if ($metodo === 'temporadas') {
            $indices = self::indices($y, $mes0);
            $limpia  = [];
            foreach ($y as $i => $v) {
                $limpia[] = $v / $indices[($mes0 + $i) % 12];
            }
            $out = [];
            foreach (self::tendencia($limpia, $pasos) as $h => $v) {
                $out[] = max(0.0, $v * $indices[($mes0 + $n + $h) % 12]);
            }
            return $out;
        }
        if ($metodo === 'tendencia') {
            return array_map(static fn (float $v): float => max(0.0, $v), self::tendencia($y, $pasos));
        }
        $ultimos = array_slice($y, $metodo === 'promedio3' ? -3 : -6);
        return array_fill(0, $pasos, max(0.0, array_sum($ultimos) / count($ultimos)));
    }

    /**
     * Suavizado con tendencia amortiguada (Holt): da más peso a lo reciente. Las dos perillas
     * se eligen con la propia serie, por el menor error al mes siguiente.
     */
    private static function tendencia(array $y, int $pasos): array
    {
        $n   = count($y);
        $k   = min(6, $n);
        $phi = self::AMORTIGUACION;
        // Arranque: recta por los primeros meses.
        $mx = ($k - 1) / 2;
        $my = array_sum(array_slice($y, 0, $k)) / $k;
        $sxy = $sxx = 0.0;
        for ($i = 0; $i < $k; $i++) {
            $sxy += ($i - $mx) * ($y[$i] - $my);
            $sxx += ($i - $mx) ** 2;
        }
        $b0 = $sxx > 0 ? $sxy / $sxx : 0.0;
        $l0 = $my - $b0 * ($mx + 1);

        $mejor = null;
        foreach ([0.1, 0.2, 0.3, 0.5, 0.7] as $alfa) {
            foreach ([0.05, 0.15, 0.3] as $beta) {
                $l = $l0;
                $b = $b0;
                $sse = 0.0;
                foreach ($y as $v) {
                    $previsto = $l + $phi * $b;
                    $sse += ($v - $previsto) ** 2;
                    $nuevo = $alfa * $v + (1 - $alfa) * $previsto;
                    $b = $beta * ($nuevo - $l) + (1 - $beta) * $phi * $b;
                    $l = $nuevo;
                }
                if ($mejor === null || $sse < $mejor[0]) {
                    $mejor = [$sse, $l, $b];
                }
            }
        }
        [, $l, $b] = $mejor;
        $out  = [];
        $acum = 0.0;
        for ($h = 1; $h <= $pasos; $h++) {
            $acum += $phi ** $h;
            $out[] = $l + $b * $acum;
        }
        return $out;
    }

    // ─── Temporadas ────────────────────────────────────────────────────────

    /**
     * Nivel «normal» de cada mes: promedio de los 12 meses que lo rodean. En las puntas no hay
     * 12 alrededor: se usa la ventana más cercana, corregida por el crecimiento de la serie.
     */
    private static function niveles(array $y): array
    {
        $n = count($y);
        $w = min(12, $n);
        $media = static fn (int $desde): float => array_sum(array_slice($y, $desde, $w)) / $w;
        $pendiente = $n > $w ? ($media($n - $w) - $media(0)) / ($n - $w) : 0.0;
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $desde = max(0, min($n - $w, $i - intdiv($w, 2)));
            $nivel = $media($desde) + $pendiente * ($i - ($desde + ($w - 1) / 2));
            $out[] = max(0.01, $nivel, $media($desde) * 0.25);
        }
        return $out;
    }

    /**
     * Índice de cada mes del año (0 = enero): 1.20 = suele vender 20 % más que un mes normal.
     * Con pocos años observados se acerca a 1, para no llamar temporada a una casualidad.
     */
    private static function indices(array $y, int $mes0): array
    {
        $niveles = self::niveles($y);
        $suma = array_fill(0, 12, 0.0);
        $n    = array_fill(0, 12, 0);
        foreach ($y as $i => $v) {
            $m = ($mes0 + $i) % 12;
            $suma[$m] += max(0.0, $v) / $niveles[$i];
            $n[$m]++;
        }
        $out = [];
        for ($m = 0; $m < 12; $m++) {
            $out[$m] = max(0.1, ($suma[$m] + 0.5) / ($n[$m] + 0.5));
        }
        $media = array_sum($out) / 12;
        return array_map(static fn (float $v): float => $v / $media, $out);
    }

    /**
     * Mapa de temporadas: por cada mes del año, su venta en cada año, cuánto se aparta de un
     * mes normal y si eso se repite.
     *
     * `lectura`: 'fuerte' | 'debil' | 'normal' | 'sin_confirmar'. Fuerte o débil exige 24 meses
     * de historial, al menos 2 años de ese mes y que 2 de cada 3 apunten al mismo lado.
     *
     * @param array<string,float> $serie
     */
    public static function temporadas(array $serie): array
    {
        $claves = array_keys($serie);
        $y      = array_values($serie);
        $n      = count($y);
        $filas  = [];
        for ($m = 1; $m <= 12; $m++) {
            $filas[$m] = ['mes' => $m, 'anios' => [], 'promedio' => null, 'indice' => null, 'veces' => 0, 'de' => 0, 'lectura' => 'sin_confirmar'];
        }
        if (!$n) {
            return $filas;
        }
        $niveles = self::niveles($y);
        // Con menos de 12 meses no hay un «mes normal» del año con qué comparar.
        $comparable = $n >= 12;
        $indices = $comparable ? self::indices($y, (int) substr((string) $claves[0], 5, 2) - 1) : [];
        $razones = [];
        foreach ($claves as $i => $clave) {
            $m = (int) substr((string) $clave, 5, 2);
            $r = $y[$i] / $niveles[$i];
            $razones[$m][] = $r;
            $filas[$m]['anios'][(int) substr((string) $clave, 0, 4)] = [
                'venta' => $y[$i],
                'pct'   => $comparable ? round(($r - 1) * 100, 1) : null,
            ];
        }
        foreach ($filas as $m => &$f) {
            if (!$f['anios']) {
                continue;
            }
            $ventas = array_column($f['anios'], 'venta');
            $f['promedio'] = round(array_sum($ventas) / count($ventas), 2);
            $f['de']       = count($ventas);
            if (!$comparable) {
                continue;
            }
            $dif = $indices[$m - 1] - 1;
            $f['indice'] = round($dif * 100, 1);
            $f['veces']  = count(array_filter($razones[$m], static fn (float $r): bool => $dif >= 0 ? $r > 1 : $r < 1));
            if ($n < self::MIN_TEMPORADAS || $f['de'] < 2) {
                continue;
            }
            $repite = $f['veces'] / $f['de'] >= 0.66;
            $f['lectura'] = match (true) {
                $repite && $dif >= self::UMBRAL_TEMPORADA  => 'fuerte',
                $repite && $dif <= -self::UMBRAL_TEMPORADA => 'debil',
                default                                    => 'normal',
            };
        }
        unset($f);
        return $filas;
    }

    // ─── Productos que suben y que caen ────────────────────────────────────

    /** Un producto sube o cae si cambia al menos esto… */
    private const CAMBIO_MINIMO = 0.15;

    /** …y si el cambio supera su vaivén normal (95 % de confianza). */
    private const Z_CAMBIO = 1.96;

    /** ¿Contra qué se puede comparar? 'anio', 'anterior' o '' si no hay historial. */
    public static function baseComparacion(string $pedida, int $ventana, int $nMeses): string
    {
        if ($pedida !== 'anterior' && $nMeses >= 12 + $ventana) {
            return 'anio';
        }
        return $nMeses >= 2 * $ventana ? 'anterior' : '';
    }

    /**
     * Cambio de un producto: promedio mensual de los últimos $ventana meses cerrados contra el
     * de los mismos meses del año anterior ('anio') o los inmediatamente previos ('anterior').
     *
     * `lectura`: 'sube' | 'cae' | 'dejo' (se vendía seguido y ya no) | 'nuevo' (no se vendía al
     * empezar el período con que se compara) | 'estable' | 'esporadico' (pocas ventas para juzgar).
     *
     * @param  list<float> $y venta de los meses cerrados de la EMPRESA, del más antiguo al último
     * @return array{antes:float, ahora:float, cambio:float, variacion:?float, lectura:string}
     */
    public static function cambioProducto(array $y, int $ventana, string $base): array
    {
        $n       = count($y);
        $inicio  = $n - $ventana - ($base === 'anio' ? 12 : $ventana);
        $previos = array_slice($y, $inicio, $ventana);
        $ultimos = array_slice($y, -$ventana);
        $antes   = array_sum($previos) / $ventana;
        $ahora   = array_sum($ultimos) / $ventana;
        $cambio  = $ahora - $antes;

        $vendio  = static fn (array $m): int => count(array_filter($m, static fn (float $v): bool => $v > 0.004));
        $primero = $n;
        foreach ($y as $i => $v) {
            if ($v > 0.004) {
                $primero = $i;
                break;
            }
        }
        $minimo = max(3, (int) ceil($ventana * 2 / 3));

        // Vaivén normal del producto: salto típico de un mes al siguiente en el último año.
        $anio = array_slice($y, -12);
        $sse  = 0.0;
        for ($i = 1, $k = count($anio); $i < $k; $i++) {
            $sse += ($anio[$i] - $anio[$i - 1]) ** 2;
        }
        $ruido = sqrt($sse / (2 * max(1, $k - 1)) * 2 / $ventana);
        $claro = abs($cambio) >= self::CAMBIO_MINIMO * abs($antes) && abs($cambio) > self::Z_CAMBIO * $ruido;

        $lectura = match (true) {
            $vendio($previos) + $vendio($ultimos) === 0             => 'esporadico',
            $primero > $inicio && $ahora > 0                       => 'nuevo',
            $vendio($ultimos) === 0 && $vendio($previos) >= $minimo => 'dejo',
            $vendio($previos) + $vendio($ultimos) < $minimo         => 'esporadico',
            $claro                                                 => $cambio > 0 ? 'sube' : 'cae',
            default                                                => 'estable',
        };
        return [
            'antes'     => round($antes, 2),
            'ahora'     => round($ahora, 2),
            'cambio'    => round($cambio, 2),
            'variacion' => $antes > 0.004 ? round($cambio / $antes * 100, 1) : null,
            'lectura'   => $lectura,
        ];
    }

    // ─── Clientes que están dejando de comprar ─────────────────────────────

    /** Días de compra distintos para conocer el ritmo de un cliente (3 intervalos). */
    private const MIN_COMPRAS = 4;

    /** Ningún cliente se marca antes de estos días, por seguido que compre. */
    private const ESPERA_MINIMA = 15;

    /**
     * ¿El cliente sigue comprando a su ritmo?
     *
     * `cada` es la mediana de días entre compras. Se espera hasta el doble de eso o hasta sus
     * pausas largas de siempre (9 de cada 10 fueron más cortas), lo que sea mayor.
     *
     * `lectura`: 'dejando' (pasó esa espera) | 'dejo' (pasó más del doble de la espera) |
     * 'al_dia' | 'ocasional' (menos de 4 compras: no se conoce su ritmo).
     *
     * @param  list<int> $dias números de día con compra, distintos y en orden
     * @return array{lectura:string, cada:?int, sin_comprar:int}
     */
    public static function ritmoCliente(array $dias, int $hoy): array
    {
        $sin = max(0, $hoy - (int) end($dias));
        if (count($dias) < self::MIN_COMPRAS) {
            return ['lectura' => 'ocasional', 'cada' => null, 'sin_comprar' => $sin];
        }
        $pausas = [];
        for ($i = 1, $n = count($dias); $i < $n; $i++) {
            $pausas[] = $dias[$i] - $dias[$i - 1];
        }
        sort($pausas);
        $k      = count($pausas);
        $cada   = ($pausas[intdiv($k - 1, 2)] + $pausas[intdiv($k, 2)]) / 2;
        $larga  = $pausas[(int) ceil($k * 0.9) - 1];
        $espera = max(self::ESPERA_MINIMA, 2 * $cada, $larga);
        return [
            'lectura'     => $sin > 2 * $espera ? 'dejo' : ($sin > $espera ? 'dejando' : 'al_dia'),
            'cada'        => max(1, (int) round($cada)),
            'sin_comprar' => $sin,
        ];
    }

    // ─── Qué pasó al cambiar un precio ─────────────────────────────────────

    /** Meses con venta que hacen falta a cada lado del cambio de precio. */
    private const MESES_LADO = 3;

    /** Un precio cambió si varía al menos esto y se distingue de su vaivén por descuentos. */
    private const PRECIO_MINIMO = 0.03;
    private const T_PRECIO = 5.0;

    /** Las unidades cambiaron si varían al menos esto; se dice «igual» solo con este margen. */
    private const EFECTO_MINIMO = 0.10;
    private const DUDA_MAXIMA = 0.25;

    /**
     * El cambio de precio más claro del último año y qué hicieron las unidades después.
     *
     * Las unidades se comparan con lo que se esperaba según el resto del negocio en esos mismos
     * meses ($resto): si todo bajó 20 %, que el producto baje 20 % no es culpa de su precio.
     *
     * `lectura`: 'subio_menos' | 'subio_igual' | 'bajo_mas' | 'bajo_igual' | 'dudoso' (cambió el
     * precio, pero el efecto no se distingue) | 'sin_cambio' | 'pocos' (faltan meses con venta).
     *
     * @param  list<float> $u     unidades por mes cerrado, del más antiguo al último
     * @param  list<float> $v     venta de esos meses
     * @param  list<float> $resto volumen del resto del negocio en esos meses, a precio constante
     * @return array{lectura:string, inicio:?int, precio_antes:?float, precio:?float, uds_antes:?float, uds:?float, esperadas:?float, efecto:?float}
     */
    public static function cambioPrecio(array $u, array $v, array $resto): array
    {
        $n   = count($u);
        $log = []; // logaritmo del precio promedio de cada mes con venta
        for ($i = 0; $i < $n; $i++) {
            if ($u[$i] > 0.000001 && $v[$i] > 0.004) {
                $log[$i] = log($v[$i] / $u[$i]);
            }
        }
        $vacio = ['inicio' => null, 'precio_antes' => null, 'precio' => null, 'uds_antes' => null, 'uds' => null, 'esperadas' => null, 'efecto' => null];
        if (count($log) < 2 * self::MESES_LADO) {
            return ['lectura' => 'pocos'] + $vacio;
        }

        $primero = array_key_first($log);
        $mejor   = null;
        for ($s = max($primero + self::MESES_LADO, $n - 12); $s <= $n - self::MESES_LADO; $s++) {
            $desde = max($primero, $s - 6);
            $a = $b = [];
            foreach ($log as $i => $p) {
                if ($i >= $s) {
                    $b[] = $p;
                } elseif ($i >= $desde) {
                    $a[] = $p;
                }
            }
            if (count($a) < self::MESES_LADO || count($b) < self::MESES_LADO) {
                continue;
            }
            [$dif, $error] = self::diferencia($a, $b);
            $t = abs($dif) / max($error, 0.002);
            if (abs($dif) >= log(1 + self::PRECIO_MINIMO) && $t >= self::T_PRECIO && ($mejor === null || $t > $mejor[0])) {
                $mejor = [$t, $s, $desde];
            }
        }
        if ($mejor === null) {
            return ['lectura' => 'sin_cambio'] + $vacio;
        }

        [, $s, $desde] = $mejor;
        $na = $s - $desde;
        $nb = $n - $s;
        // Sin otros productos con que comparar en algún mes, no se descuenta nada.
        $indice = min(array_slice($resto, $desde)) > 0.004 ? $resto : array_fill(0, $n, 1.0);
        $rel = [];
        for ($i = $desde; $i < $n; $i++) {
            $rel[$i] = $u[$i] / $indice[$i];
        }
        $a = array_slice($rel, 0, $na);
        $b = array_slice($rel, $na);
        [$dif, $error] = self::diferencia($a, $b);
        $base = array_sum($a) / $na;
        if ($base <= 0) {
            return ['lectura' => 'pocos'] + $vacio;
        }
        $efecto = $dif / $base;
        $duda   = (2 + 3 / max(1, $na + $nb - 2)) * $error / $base; // 95 % de confianza (t de Student)
        $claro  = abs($efecto) >= self::EFECTO_MINIMO && abs($efecto) > $duda;

        $ua = array_sum(array_slice($u, $desde, $na));
        $ub = array_sum(array_slice($u, $s));
        $pa = array_sum(array_slice($v, $desde, $na)) / $ua;
        $pb = array_sum(array_slice($v, $s)) / $ub;
        return [
            'lectura' => match (true) {
                !$claro && $duda > self::DUDA_MAXIMA => 'dudoso',
                $pb > $pa                            => $claro && $efecto < 0 ? 'subio_menos' : 'subio_igual',
                default                              => $claro && $efecto > 0 ? 'bajo_mas' : 'bajo_igual',
            },
            'inicio'       => $s,
            'precio_antes' => $pa,
            'precio'       => $pb,
            'uds_antes'    => $ua / $na,
            'uds'          => $ub / $nb,
            'esperadas'    => $ub / $nb / max(0.01, 1 + $efecto),
            'efecto'       => $efecto,
        ];
    }

    /** Diferencia de promedios (b - a) y su error típico. */
    private static function diferencia(array $a, array $b): array
    {
        $ma  = array_sum($a) / count($a);
        $mb  = array_sum($b) / count($b);
        $sse = 0.0;
        foreach ($a as $x) {
            $sse += ($x - $ma) ** 2;
        }
        foreach ($b as $x) {
            $sse += ($x - $mb) ** 2;
        }
        return [$mb - $ma, sqrt($sse / max(1, count($a) + count($b) - 2) * (1 / count($a) + 1 / count($b)))];
    }

    /**
     * % que pueden variar las unidades para ganar lo mismo si el precio cambia $cambio %.
     * Al subir es lo que se puede perder (negativo); al bajar, lo que hay que vender de más.
     * Null si con ese precio no se ganaría nada por unidad.
     */
    public static function equilibrio(float $margen, float $cambio): ?float
    {
        return $margen > 0 && $margen + $cambio > 0.1 ? round(-$cambio / ($margen + $cambio) * 100, 1) : null;
    }

    // ─── Precios de compra ─────────────────────────────────────────────────

    /** Desde cuántas veces más (o menos) el cambio parece otra presentación y no otro precio. */
    private const CAMBIO_DUDOSO = 3.0;

    /**
     * Último precio pagado contra el de la última compra anterior a $corte. Compara dos
     * compras reales, no promedios, para que se pueda verificar contra las facturas.
     *
     * Hay ítems que nunca cuestan lo mismo (energía, honorarios, fletes): si con al menos 4
     * compras el precio cambió en más de la mitad y tanto subió como bajó, no es una subida.
     *
     * @param array<string,array{0: float, 1: float}> $dias fecha => [cantidad, total sin IVA], en orden
     * @return array{lectura: string, precio: float, precio_antes: ?float, fecha: string, fecha_antes: ?string, uds: float, gasto: float}|null
     *         null si no se compró desde $corte. uds y gasto son la suma desde $corte
     */
    public static function cambioCosto(array $dias, string $corte): ?array
    {
        $precios = [];
        $fechaAntes = null;
        $uds = $gasto = 0.0;
        foreach ($dias as $dia => [$cantidad, $total]) {
            $precios[$dia] = $total / $cantidad;
            if ($dia < $corte) {
                $fechaAntes = (string) $dia;
            } else {
                $uds += $cantidad;
                $gasto += $total;
            }
        }
        if ($uds <= 0) {
            return null;
        }
        $fecha = (string) array_key_last($precios);
        $out = [
            'lectura' => 'nuevo', 'precio' => $precios[$fecha], 'precio_antes' => $fechaAntes !== null ? $precios[$fechaAntes] : null,
            'fecha' => $fecha, 'fecha_antes' => $fechaAntes, 'uds' => $uds, 'gasto' => $gasto,
        ];
        if ($fechaAntes === null) {
            return $out;
        }

        $suben = $bajan = 0;
        $lista = array_values($precios);
        for ($i = 1, $n = count($lista); $i < $n; $i++) {
            $cambio = $lista[$i] / $lista[$i - 1] - 1;
            $suben += $cambio >= self::PRECIO_MINIMO ? 1 : 0;
            $bajan += $cambio <= -self::PRECIO_MINIMO ? 1 : 0;
        }
        $razon = $out['precio'] / $out['precio_antes'];
        $out['lectura'] = match (true) {
            $n >= 4 && $suben > 0 && $bajan > 0 && $suben + $bajan > ($n - 1) / 2 => 'variable',
            $razon >= self::CAMBIO_DUDOSO || $razon <= 1 / self::CAMBIO_DUDOSO => 'revisar',
            round($razon - 1, 6) >= self::PRECIO_MINIMO  => 'subio',
            round($razon - 1, 6) <= -self::PRECIO_MINIMO => 'bajo',
            default => 'igual',
        };
        return $out;
    }

    // ─── Cierre del mes en curso ───────────────────────────────────────────

    /**
     * Qué parte de un mes suele estar vendida a esta altura (0 a 1), según los últimos 12
     * meses cerrados. Recoge la costumbre del negocio: quien factura todo a fin de mes lleva
     * muy poco el día 20 y eso no es una caída. El día de hoy cuenta a medias.
     */
    public static function avanceHabitual(array $dias, array $serie, string $hoy): float
    {
        $mesActual = substr($hoy, 0, 7);
        $diasMes   = (int) date('t', (int) strtotime($mesActual . '-01'));
        $corte     = ((int) substr($hoy, 8, 2) - 0.5) / $diasMes;
        $usar      = array_slice($serie, -12, null, true);
        $total = $hasta = 0.0;
        foreach ($dias as $dia => $venta) {
            $mes = substr((string) $dia, 0, 7);
            if (!isset($usar[$mes])) {
                continue;
            }
            $total += (float) $venta;
            $enMes = (int) date('t', (int) strtotime($mes . '-01'));
            if (((int) substr((string) $dia, 8, 2) - 0.5) / $enMes <= $corte) {
                $hasta += (float) $venta;
            }
        }
        return $total > 0 ? min(1.0, max(0.0, $hasta / $total)) : $corte;
    }

    /**
     * Cierre estimado: lo vendido más lo que falta. Al empezar el mes manda el pronóstico; a
     * medida que avanza, manda el ritmo real. El rango se cierra igual, y nunca baja de lo ya
     * vendido.
     *
     * @param array{valor:float,min:float,max:float} $pronostico del mes en curso
     */
    public static function cierreMes(float $vendido, float $avance, array $pronostico): array
    {
        $falta  = 1 - $avance;
        $ritmo  = $avance > 0.02 ? $vendido / $avance : $pronostico['valor'];
        $total  = $avance * $ritmo + $falta * $pronostico['valor'];
        $resto  = max(0.0, $falta * $total);
        $cierre = $vendido + $resto;
        $piso   = max(0.0, $vendido);
        $abre   = sqrt($falta);
        return [
            'valor' => round($cierre, 2),
            'min'   => round(max($piso, $cierre - ($pronostico['valor'] - $pronostico['min']) * $abre), 2),
            'max'   => round(max($piso, $cierre + ($pronostico['max'] - $pronostico['valor']) * $abre), 2),
        ];
    }
}
