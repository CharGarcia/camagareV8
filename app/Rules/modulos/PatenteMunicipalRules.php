<?php
declare(strict_types=1);

namespace App\Rules\modulos;

/**
 * Reglas de la patente municipal y del 1,5 por mil (COOTAD arts. 546-555).
 * Estados Financieros → «Patente municipal y 1,5 por mil».
 */
class PatenteMunicipalRules
{
    /** COOTAD art. 548: la patente anual va de USD 10 a USD 25.000. */
    public const PATENTE_MINIMA = 10.0;
    public const PATENTE_MAXIMA = 25000.0;

    /** COOTAD art. 553: 1,5 por mil sobre los activos totales. */
    public const TARIFA_MIL = 0.0015;

    public const MAX_TRAMOS = 40;

    /**
     * Valida y normaliza la tabla de tramos que envía la pantalla.
     * Cada tramo: desde, hasta (vacío = en adelante), fraccion_basica, porcentaje_excedente.
     *
     * @param mixed $tramos
     * @return list<array{desde:float,hasta:?float,fraccion_basica:float,porcentaje_excedente:float}>
     */
    public static function normalizarTramos($tramos): array
    {
        if (!is_array($tramos)) {
            throw new \InvalidArgumentException('La tabla de tramos no es válida.');
        }
        if (count($tramos) > self::MAX_TRAMOS) {
            throw new \InvalidArgumentException('La tabla admite hasta ' . self::MAX_TRAMOS . ' tramos.');
        }
        $num = static function ($v, string $campo, int $fila, bool $vacioNull = false): ?float {
            $v = trim(str_replace(',', '.', (string) ($v ?? '')));
            if ($v === '') {
                return $vacioNull ? null : 0.0;
            }
            if (!is_numeric($v) || (float) $v < 0) {
                throw new \InvalidArgumentException("Tramo {$fila}: «{$campo}» debe ser un número mayor o igual a cero.");
            }
            return round((float) $v, 4);
        };

        $out = [];
        foreach (array_values($tramos) as $i => $t) {
            $fila = $i + 1;
            if (!is_array($t)) {
                throw new \InvalidArgumentException("Tramo {$fila} no es válido.");
            }
            $n = [
                'desde'                => round((float) $num($t['desde'] ?? '', 'Desde', $fila), 2),
                'hasta'                => $num($t['hasta'] ?? '', 'Hasta', $fila, true),
                'fraccion_basica'      => round((float) $num($t['fraccion_basica'] ?? '', 'Fracción básica', $fila), 2),
                'porcentaje_excedente' => (float) $num($t['porcentaje_excedente'] ?? '', '% sobre el excedente', $fila),
            ];
            if ($n['hasta'] !== null) {
                $n['hasta'] = round($n['hasta'], 2);
                if ($n['hasta'] <= $n['desde']) {
                    throw new \InvalidArgumentException("Tramo {$fila}: «Hasta» debe ser mayor que «Desde».");
                }
            }
            if ($n['porcentaje_excedente'] > 100) {
                throw new \InvalidArgumentException("Tramo {$fila}: el porcentaje no puede pasar de 100.");
            }
            $out[] = $n;
        }

        usort($out, static fn (array $a, array $b): int => $a['desde'] <=> $b['desde']);
        foreach ($out as $i => $t) {
            $sig = $out[$i + 1] ?? null;
            if ($sig === null) {
                break;
            }
            if ($t['hasta'] === null) {
                throw new \InvalidArgumentException('Solo el último tramo puede quedar sin «Hasta» (en adelante).');
            }
            if ($sig['desde'] < $t['hasta']) {
                throw new \InvalidArgumentException('Los tramos se superponen: el que empieza en '
                    . number_format($sig['desde'], 2) . ' arranca antes de que termine el anterior.');
            }
        }
        return $out;
    }

    /** Tarifa única para no obligados (opcional al compartir la tabla del cantón): null si vacía. */
    public static function normalizarTarifaNoObligados($v): ?float
    {
        $v = trim(str_replace(',', '.', (string) ($v ?? '')));
        if ($v === '') {
            return null;
        }
        if (!is_numeric($v) || (float) $v < 0 || (float) $v > self::PATENTE_MAXIMA) {
            throw new \InvalidArgumentException('La tarifa para no obligados debe ser un valor entre 0 y ' . number_format(self::PATENTE_MAXIMA, 2) . '.');
        }
        return round((float) $v, 2);
    }

    /**
     * Tramo que corresponde al patrimonio: el que lo contiene; por debajo del primero, el primero;
     * entre dos tramos (hueco), el anterior. Null si no hay tabla.
     */
    public static function tramoPara(array $tramos, float $patrimonio): ?array
    {
        // Tramos ordenados por «desde»: el último que empieza en o antes del patrimonio.
        $elegido = $tramos[0] ?? null;
        foreach ($tramos as $t) {
            if ($patrimonio >= $t['desde']) {
                $elegido = $t;
            }
        }
        return $elegido;
    }

    /**
     * Patente según el tramo: fracción básica + excedente × %, dentro del mínimo y máximo legal.
     * @return array{calculado:float,valor:float,excedente:float,ajuste:?string}
     */
    public static function calcularPatente(array $tramo, float $patrimonio): array
    {
        $excedente = max(0.0, $patrimonio - $tramo['desde']);
        $calc = round($tramo['fraccion_basica'] + $excedente * $tramo['porcentaje_excedente'] / 100, 2);
        $valor = min(self::PATENTE_MAXIMA, max(self::PATENTE_MINIMA, $calc));
        $ajuste = $valor > $calc ? 'minimo' : ($valor < $calc ? 'maximo' : null);
        return ['calculado' => $calc, 'valor' => $valor, 'excedente' => round($excedente, 2), 'ajuste' => $ajuste];
    }

    /**
     * Clasifica una cuenta de pasivo: 'corriente' (hasta un año, se deduce del 1,5 por mil),
     * 'no_corriente' o null (sin clasificar). Primero por la casilla Supercías (201 / 202),
     * luego por el código de la cuenta (2.1 / 2.2).
     */
    public static function clasePasivo(?string $supercias, string $codigo): ?string
    {
        $s = preg_replace('/\D/', '', (string) $supercias);
        if (str_starts_with($s, '201')) {
            return 'corriente';
        }
        if (str_starts_with($s, '202')) {
            return 'no_corriente';
        }
        $partes = preg_split('/[.\-]/', $codigo);
        $seg = $partes[1] ?? null;
        if ($seg === null || $seg === '') {
            // Códigos sin separador (p. ej. 21, 2101): el segundo dígito.
            $seg = strlen($codigo) > 1 ? $codigo[1] : null;
        }
        $seg = $seg !== null ? ltrim($seg, '0') : null;
        return match ($seg) {
            '1' => 'corriente',
            '2' => 'no_corriente',
            default => null,
        };
    }
}
