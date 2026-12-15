<?php

namespace App\Helpers;

/**
 * Columna «Cheque» de los listados de Egresos e Ingresos: una única forma de pintar los
 * cheques de un documento en pantalla y en Excel/PDF.
 *
 * Recibe el JSON que arma el repositorio de cada módulo (EgresoRepository /
 * IngresoRepository::sqlChequesListado()), una entrada por cheque, en el orden en que se
 * registraron:
 *   n: número · b: banco · e: estado (vigente | anulado | protestado) · m: motivo del
 *   anulado/protesto · c: fecha en que el banco lo cobró (Fecha Banco de Control Bancario).
 */
final class ChequesListado
{
    /** Hasta cuántos cheques se ven uno debajo del otro; con más, el primero y «+N». */
    private const MAX_VISIBLES = 2;

    /** @return array<int, array<string, mixed>> */
    private static function decodificar(?string $json): array
    {
        $cheques = json_decode((string) $json, true);
        return is_array($cheques) ? $cheques : [];
    }

    private static function vigente(array $c): bool
    {
        return ($c['e'] ?? 'vigente') === 'vigente';
    }

    /** «N° 001234 · PICHINCHA (cobrado el 10-12-2026)» — para el title del «+N» y del tachado. */
    private static function descripcion(array $c): string
    {
        $t = 'N° ' . ($c['n'] ?? '') . (!empty($c['b']) ? ' · ' . $c['b'] : '');
        if (!self::vigente($c)) {
            $t .= ' (' . ($c['e'] ?? '') . (!empty($c['m']) ? ': ' . $c['m'] : '') . ')';
        } elseif (!empty($c['c'])) {
            $t .= ' (cobrado el ' . date('d-m-Y', strtotime((string) $c['c'])) . ')';
        }
        return $t;
    }

    /** Contenido HTML de la celda (ya escapado). «—» si el documento no tiene cheques. */
    public static function celda(?string $json): string
    {
        $cheques = self::decodificar($json);
        if ($cheques === []) {
            return '<span class="text-muted">—</span>';
        }

        $hayMas   = count($cheques) > self::MAX_VISIBLES;
        $visibles = $hayMas ? [$cheques[0]] : $cheques;
        $html = '';
        foreach ($visibles as $i => $c) {
            $vigente = self::vigente($c);
            $linea = 'N° ' . htmlspecialchars((string) ($c['n'] ?? ''))
                . (!empty($c['b']) ? ' <span class="text-muted">· ' . htmlspecialchars((string) $c['b']) . '</span>' : '');
            if (!$vigente) {
                // Anulado (egreso) o protestado (ingreso): gris y tachado, motivo en el title.
                $linea = '<del class="text-muted">' . $linea . '</del>';
            } elseif (!empty($c['c'])) {
                $linea .= ' <i class="bi bi-check-circle-fill text-success" title="Cobrado el '
                    . date('d-m-Y', strtotime((string) $c['c'])) . '"></i>';
            }
            if ($i === 0 && $hayMas) {
                $lista = implode("\n", array_map([self::class, 'descripcion'], $cheques));
                $linea .= ' <span class="badge bg-secondary bg-opacity-10 text-secondary border" title="'
                    . htmlspecialchars($lista) . '">+' . (count($cheques) - 1) . '</span>';
            }
            $title = $vigente ? '' : ' title="' . htmlspecialchars(self::descripcion($c)) . '"';
            $html .= '<div class="text-nowrap"' . $title . '>' . $linea . '</div>';
        }
        return $html;
    }

    /**
     * Texto para Excel/PDF: «001234 (PICHINCHA); 000871 (PRODUBANCO, anulado)».
     * Vacío si el documento no tiene cheques.
     */
    public static function texto(?string $json): string
    {
        return implode('; ', array_map(static function (array $c): string {
            $extra = array_filter([
                (string) ($c['b'] ?? ''),
                self::vigente($c) ? '' : (string) ($c['e'] ?? ''),
            ]);
            return (string) ($c['n'] ?? '') . ($extra ? ' (' . implode(', ', $extra) . ')' : '');
        }, self::decodificar($json)));
    }
}
