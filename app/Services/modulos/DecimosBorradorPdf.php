<?php

declare(strict_types=1);

namespace App\Services\modulos;

/**
 * Piezas que comparten los PDF borrador de Décimo Tercero y Décimo Cuarto, sobre el
 * formato común de reportes (App\Helpers\ReportePdf): banda roja de BORRADOR, nota
 * al pie, firmas y columnas de montos con total.
 *
 * Html2Pdf: nada de caracteres fuera de Latin-1 (—, ≥), que la fuente base no dibuja.
 */
final class DecimosBorradorPdf
{
    /** Estilos propios, que se agregan a los de ReportePdf::css(). */
    public static function css(): string
    {
        return '
            table.borrador { margin-bottom: 6px; }
            table.borrador td { border: 1px solid #b02a37; background: #fbeaec; color: #b02a37;
                                text-align: center; font-size: 8pt; font-weight: bold; padding: 3px; }
            .nota { font-size: 6.5pt; color: #55606b; margin: 4px 0 0 0; }
            table.firmas td { border: none; text-align: center; font-size: 7.5pt; padding-top: 28px; color: #1b2a3a; }
            .generado { font-size: 6.5pt; color: #6a747e; margin: 10px 0 0 0; }
        ';
    }

    public static function bandaBorrador(): string
    {
        return "<table class='borrador'><tr><td style='width:100%;'>BORRADOR PARA REVISIÓN - "
            . 'No reemplaza el formulario del Ministerio del Trabajo</td></tr></table>';
    }

    public static function nota(string $calculo): string
    {
        return '<p class="nota">' . htmlspecialchars($calculo)
            . ' Neto a pagar = Valor décimo - Retención. Tipo de pago: P pago directo, A acreditación en cuenta, RP / RA con retención.</p>';
    }

    public static function firmas(string $usuario): string
    {
        $linea = '______________________________<br>';
        return "<table class='firmas'><tr>"
            . "<td style='width:33%;'>{$linea}Elaborado por</td>"
            . "<td style='width:34%;'>{$linea}Revisado por</td>"
            . "<td style='width:33%;'>{$linea}Aprobado por</td>"
            . '</tr></table>'
            . ($usuario !== '' ? '<p class="generado">Generado por: ' . htmlspecialchars($usuario) . '</p>' : '');
    }

    /** Columna de monto para ReportePdf (alineada a la derecha y con total). */
    public static function columnaMonto(callable $valor, float $w, bool $negrita = false): array
    {
        return [
            'w'   => $w,
            'cls' => 'text-end',
            'val' => static function (array $d) use ($valor, $negrita): string {
                $txt = number_format((float) $valor($d), 2);
                return $negrita ? '<b>' . $txt . '</b>' : $txt;
            },
            'tot' => static fn(array $filas): float => array_sum(array_map($valor, $filas)),
        ];
    }

    /** Valor del décimo menos la retención judicial (nunca negativo). */
    public static function neto(array $d): float
    {
        return max(0.0, (float) $d['valor'] - (float) $d['valor_retencion']);
    }

    public static function si($v): bool
    {
        return $v === true || in_array(strtolower((string) $v), ['1', 't', 'true'], true);
    }
}
