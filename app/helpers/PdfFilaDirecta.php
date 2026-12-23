<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Dibuja filas de un listado directamente en el PDF, sin pasar por el HTML de Html2Pdf, con las
 * mismas medidas que tendría el <tr> equivalente con ReportePdf::css(): relleno, bordes, alto de
 * línea y centrado vertical. Html2Pdf procesa cada celda varias veces (unos 5 ms por fila); así
 * una fila tarda décimas de milisegundo.
 *
 * Una fila es una lista de celdas de izquierda a derecha. Claves de cada celda:
 *   w      ancho en % del ancho útil (obligatorio).
 *   txt    texto plano, sin escapar; "\n" fuerza un salto de línea (ver ReportePdf::partir()).
 *   al     'L' (por defecto) | 'C' | 'R'.
 *   pt     tamaño de letra; estilo: '' | 'B' | 'I' | 'BI'.
 *   fondo, color, borde   '#rrggbb' o '#rgb'; sin fondo o sin borde: null.
 *   padX, padY            relleno en px, como en el CSS.
 *
 * Lo usa PdfPorBloques con las filas que traen 'celdas'. Solo para listados simples (texto, sin
 * imágenes, enlaces ni <span>). Ref.: MayoresService::exportarPdf().
 */
final class PdfFilaDirecta
{
    private const PX = 25.4 / 96; // px de CSS → mm
    private const CELDA = ['txt' => '', 'al' => 'L', 'pt' => 7.0, 'estilo' => '', 'fondo' => null,
        'color' => '#000000', 'borde' => '#c3ccd6', 'padX' => 3.0, 'padY' => 2.0];

    /**
     * Reparte el texto de cada celda en líneas y calcula el alto de la fila (el de la celda más
     * alta), para saber si cabe en la hoja antes de dibujarla.
     *
     * @return array{celdas: array, alto: float} para dibujar(); el alto va en mm.
     */
    public static function medir(\TCPDF $pdf, array $celdas): array
    {
        $margenes = $pdf->getMargins();
        $util = $pdf->getPageWidth() - (float) $margenes['left'] - (float) $margenes['right'];
        $alto = 0.0;
        foreach ($celdas as $i => $c) {
            $c += self::CELDA;
            $borde = $c['borde'] !== null ? self::PX : 0.0;
            $c['ancho'] = $c['w'] / 100 * $util;
            // Bordes unidos: el borde izquierdo de una celda es el derecho de la anterior.
            $c['izq']   = $c['padX'] * self::PX + ($i === 0 ? $borde : 0.0);
            $c['libre'] = $c['ancho'] - $c['izq'] - $c['padX'] * self::PX - $borde;
            $c['hLinea'] = 1.08 * $c['pt'] * 25.4 / 72;
            $pdf->SetFont('helvetica', $c['estilo'], $c['pt']);
            $c['lineas'] = self::lineas($pdf, (string) $c['txt'], $c['libre']);
            $alto = max($alto, count($c['lineas']) * $c['hLinea'] + 2 * ($c['padY'] * self::PX + $borde));
            $celdas[$i] = $c;
        }
        return ['celdas' => $celdas, 'alto' => $alto];
    }

    /** Dibuja una fila ya medida en la posición vertical actual y deja el cursor justo debajo. */
    public static function dibujar(\TCPDF $pdf, array $medida): void
    {
        ['celdas' => $celdas, 'alto' => $alto] = $medida;
        $x0 = (float) $pdf->getMargins()['left'];
        $y0 = $pdf->GetY();

        // Fondos primero y luego bordes: un fondo no tapa el borde de la celda vecina.
        $x = $x0;
        foreach ($celdas as $c) {
            if ($c['fondo'] !== null) {
                $pdf->SetFillColorArray(self::rgb($c['fondo']));
                $pdf->Rect($x, $y0, $c['ancho'], $alto, 'F');
            }
            $x += $c['ancho'];
        }
        $x = $x0;
        foreach ($celdas as $i => $c) {
            if ($c['borde'] !== null) {
                $g = self::PX;
                $pdf->SetFillColorArray(self::rgb($c['borde']));
                $pdf->Rect($x, $y0, $c['ancho'], $g, 'F');
                $pdf->Rect($x, $y0 + $alto - $g, $c['ancho'], $g, 'F');
                $pdf->Rect($x + $c['ancho'] - $g, $y0, $g, $alto, 'F');
                if ($i === 0) {
                    $pdf->Rect($x, $y0, $g, $alto, 'F');
                }
            }
            $x += $c['ancho'];
        }

        $x = $x0;
        foreach ($celdas as $c) {
            $y = $y0 + ($alto - count($c['lineas']) * $c['hLinea']) / 2; // centrado vertical
            $pdf->SetFont('helvetica', $c['estilo'], $c['pt']);
            $pdf->SetTextColorArray(self::rgb($c['color']));
            foreach ($c['lineas'] as [$texto, $ancho]) {
                if ($texto !== '') {
                    $sobra = $c['libre'] - $ancho;
                    $pdf->SetXY($x + $c['izq'] + ($c['al'] === 'R' ? $sobra : ($c['al'] === 'C' ? $sobra / 2 : 0.0)), $y);
                    $pdf->Cell($ancho, $c['hLinea'], $texto);
                }
                $y += $c['hLinea'];
            }
            $x += $c['ancho'];
        }
        $pdf->SetXY($x0, $y0 + $alto);
    }

    /**
     * Reparte el texto en líneas por los espacios, igual que Html2Pdf.
     *
     * @return array<int, array{0: string, 1: float}> [texto, ancho en mm]
     */
    private static function lineas(\TCPDF $pdf, string $txt, float $libre): array
    {
        $espacio = $pdf->GetStringWidth(' ');
        $out = [];
        foreach (explode("\n", $txt) as $tramo) {
            $total = $pdf->GetStringWidth($tramo);
            if ($total <= $libre) {
                $out[] = [$tramo, $total];
                continue;
            }
            $linea = '';
            $ancho = 0.0;
            foreach (explode(' ', $tramo) as $palabra) {
                $w = $pdf->GetStringWidth($palabra);
                if ($linea === '') {
                    [$linea, $ancho] = [$palabra, $w];
                } elseif ($ancho + $espacio + $w < $libre) {
                    $linea .= ' ' . $palabra;
                    $ancho += $espacio + $w;
                } else {
                    $out[] = [$linea, $ancho];
                    [$linea, $ancho] = [$palabra, $w];
                }
            }
            $out[] = [$linea, $ancho];
        }
        return $out;
    }

    /** @return int[] */
    private static function rgb(string $hex): array
    {
        $h = ltrim($hex, '#');
        if (strlen($h) === 3) {
            $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
        }
        return [(int) hexdec(substr($h, 0, 2)), (int) hexdec(substr($h, 2, 2)), (int) hexdec(substr($h, 4, 2))];
    }
}
