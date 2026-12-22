<?php

declare(strict_types=1);

namespace App\Traits;

use App\Helpers\PersonalizacionDocumento;
use App\Services\modulos\DocumentoPersonalizacionService;

/**
 * Diseño por empresa del PDF de un documento (Plantillas PDF → Personalizar…): lo común a
 * factura, proforma, nota de crédito, recibo de venta,
 * liquidación y retención de compra y guía de remisión. Cada servicio declara tipoDiseno(), llama a
 * cargarDiseno() antes de dibujar, a dibujarExtras() debajo de todo su contenido y a
 * decorarPaginas() al final. Las opciones y sus valores están en PersonalizacionDocumento.
 *
 * El servicio aporta $pdf, $marginL y $contentW. Sin nada personalizado estas funciones
 * no agregan ni un trazo: el documento sale idéntico al diseño estándar.
 */
trait DisenoDocumentoPdfTrait
{
    private array $config       = [];
    /** Solo para la vista previa: diseño sin guardar que reemplaza al de la empresa. */
    private ?array $configFija  = null;
    private string $fuente      = 'helvetica';
    /** Tipografía del RIDE: la comparten la tabla de ítems, los datos del cliente y el pie. */
    private float $fCuerpo      = 9.0;
    private float $fTitulo      = 8.5;
    private float $lCuerpo      = 4.2;    // mm por línea de texto
    private float $altoMin      = 4.8;    // mm, fila de una sola línea
    private float $altoLinea    = 5.0;    // filas de totales y títulos del pie
    private float $altoCabTabla = 9.8;    // encabezado de la tabla de ítems, 2 líneas
    /** Borde de las celdas: 1 = recuadro completo, 'B' = solo la línea de abajo. */
    private int|string $borde   = 1;
    /** Color de acento [r, g, b]; null = grises del diseño estándar. */
    private ?array $acento      = null;

    /** Clave del documento en PersonalizacionDocumento::TIPOS. */
    abstract private function tipoDiseno(): string;

    /** Usa un diseño todavía sin guardar y marca el PDF como «VISTA PREVIA». */
    public function paraVistaPrevia(array $config): static
    {
        $this->configFija = $config;
        return $this;
    }

    private function cargarDiseno(int $idEmpresa): void
    {
        $this->aplicarDiseno($this->configFija ?? DocumentoPersonalizacionService::vigente($this->tipoDiseno(), $idEmpresa));
    }

    private function aplicarDiseno(array $config): void
    {
        $this->config = \App\Helpers\TextoUnicodeHelper::nfcArray($config);
        $compacto     = $config['modelo'] === 'compacto';
        $color        = PersonalizacionDocumento::colorVigente($this->tipoDiseno(), $config);

        $this->fuente       = $config['fuente'];
        $this->fCuerpo      = $compacto ? 7.5 : 9.0;
        $this->fTitulo      = $compacto ? 7.5 : 8.5;
        $this->lCuerpo      = $compacto ? 3.4 : 4.2;
        $this->altoMin      = $compacto ? 3.8 : 4.8;
        $this->altoLinea    = $compacto ? 4.0 : 5.0;
        $this->altoCabTabla = $compacto ? 8.0 : 9.8;
        $this->borde        = $config['modelo'] === 'moderno' ? 'B' : 1;
        $this->acento       = $color === '' ? null : array_map('hexdec', str_split(ltrim($color, '#'), 2));
    }

    private function ver(string $dato): bool
    {
        return (bool)($this->config['datos'][$dato] ?? true);
    }

    /** ¿El acento es un color claro? (texto negro encima; ilegible como texto sobre blanco). */
    private function acentoClaro(): bool
    {
        [$r, $g, $b] = $this->acento;
        return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 150;
    }

    /** Fondo (y color de letra) de los títulos de las tablas. */
    private function rellenoTitulo(int $gris = 230): void
    {
        if ($this->acento === null) {
            $this->pdf->SetFillColor($gris, $gris, $gris);
            return;
        }
        $this->pdf->SetFillColor(...$this->acento);
        $t = $this->acentoClaro() ? 0 : 255;
        $this->pdf->SetTextColor($t, $t, $t);
    }

    /** Fondo de los títulos de columna que van debajo de una barra de título: el acento, muy claro. */
    private function rellenoColumnas(int $gris = 220): void
    {
        if ($this->acento === null) {
            $this->pdf->SetFillColor($gris, $gris, $gris);
            return;
        }
        $this->pdf->SetFillColor(...array_map(static fn (int $c): int => (int)round(255 - (255 - $c) * 0.16), $this->acento));
        $this->textoNormal();
    }

    /** Borde parcial (p. ej. 'LB') según el modelo: el moderno solo conserva la línea de abajo. */
    private function lados(string $borde): int|string
    {
        if ($this->borde === 1) {
            return $borde;
        }
        return str_contains($borde, 'B') ? 'B' : 0;
    }

    /** Letra y altos de los documentos cuyo diseño estándar usa cuerpo de 7 puntos. */
    private function letraPequena(): void
    {
        $compacto      = $this->config['modelo'] === 'compacto';
        $this->fCuerpo = $this->fTitulo = $compacto ? 6.2 : 7.0;
        $this->lCuerpo = $compacto ? 2.9 : 3.2;
        $this->altoMin = $compacto ? 3.6 : 4.5;
    }

    /** Fondo de la fila VALOR TOTAL. */
    private function rellenoTotal(): void
    {
        if ($this->acento === null) {
            $this->pdf->SetFillColor(210, 210, 210);
            return;
        }
        $this->rellenoTitulo();
    }

    private function rellenoBlanco(): void
    {
        $this->pdf->SetFillColor(255, 255, 255);
        $this->textoNormal();
    }

    /** Letra negra otra vez tras un título de color (sin acento no hay nada que reponer). */
    private function textoNormal(): void
    {
        if ($this->acento !== null) {
            $this->pdf->SetTextColor(0, 0, 0);
        }
    }

    /** Franja de color, número de página y marca de vista previa, en todas las páginas. */
    private function decorarPaginas(): void
    {
        $pdf       = $this->pdf;
        $franja    = $this->config['modelo'] === 'franja' && $this->acento !== null;
        $numerar   = $this->ver('numero_pagina');
        if (!$franja && !$numerar && $this->configFija === null) {
            return;
        }
        $n = $pdf->getNumPages();
        for ($i = 1; $i <= $n; $i++) {
            $pdf->setPage($i);
            // Después de setPage(), que repone el salto automático de esa hoja: con él activo,
            // escribir en el margen inferior agregaría hojas en blanco.
            $pdf->SetAutoPageBreak(false);
            if ($franja) {
                $pdf->Rect(0, 0, $pdf->getPageWidth(), 3.5, 'F', [], $this->acento);
            }
            if ($numerar) {
                $pdf->SetFont($this->fuente, '', 7);
                $pdf->SetTextColor(90, 90, 90);
                $pdf->SetXY($this->marginL, 290.5);
                $pdf->Cell($this->contentW, 3.5, "Página {$i} de {$n}", 0, 0, 'R');
            }
            if ($this->configFija !== null) {
                $pdf->SetAlpha(0.13);
                $pdf->SetFont('helvetica', 'B', 60);
                $pdf->SetTextColor(200, 0, 0);
                $pdf->StartTransform();
                $pdf->Rotate(45, 105, 148);
                $pdf->SetXY(5, 134);
                $pdf->Cell(200, 28, 'VISTA PREVIA', 0, 0, 'C');
                $pdf->StopTransform();
                $pdf->SetAlpha(1);
            }
        }
        $pdf->SetTextColor(0, 0, 0);
    }

    /** Textos propios, código QR y firmas, debajo de todo lo demás. */
    private function dibujarExtras(float $y): void
    {
        $pdf     = $this->pdf;
        $mL      = $this->marginL;
        $cW      = $this->contentW;
        $lh      = $this->altoLinea;
        $limiteY = $pdf->getPageHeight() - $pdf->getBreakMargin();
        // Cada bloque pasa entero a la hoja siguiente si no cabe.
        $ubicar = static function (float $y, float $alto) use ($pdf, $limiteY): float {
            if ($y + $alto <= $limiteY) {
                return $y;
            }
            $pdf->AddPage();
            return $pdf->GetY() + 4;
        };

        foreach ($this->config['textos'] as $t) {
            $pdf->SetFont($this->fuente, '', $this->fCuerpo);
            $nLineas = $t['mensaje'] !== '' ? max(1, $pdf->getNumLines($t['mensaje'], $cW)) : 0;
            $y = $ubicar($y + 3, ($t['titulo'] !== '' ? $lh : 0) + $nLineas * $this->lCuerpo);
            if ($t['titulo'] !== '') {
                $pdf->SetFont($this->fuente, 'B', $this->fTitulo);
                $this->rellenoTitulo();
                $pdf->SetXY($mL, $y);
                $pdf->Cell($cW, $lh, $t['titulo'], $this->borde, 1, 'C', true, '', 1);
                $y += $lh;
            }
            if ($t['mensaje'] !== '') {
                $pdf->SetFont($this->fuente, '', $this->fCuerpo);
                $this->rellenoBlanco();
                $pdf->SetXY($mL, $y);
                $pdf->MultiCell($cW, $this->lCuerpo, $t['mensaje'], $this->borde, 'L', false, 1);
                $y = $pdf->GetY();
            }
            $this->textoNormal();
        }

        $qr = $this->config['qr'];
        if ($qr['contenido'] !== '') {
            $lado = 24.0;
            $y    = $ubicar($y + 3, $lado);
            $pdf->write2DBarcode($qr['contenido'], 'QRCODE,M', $mL, $y, $lado, $lado, [
                'border' => false, 'padding' => 0, 'fgcolor' => [0, 0, 0], 'bgcolor' => false,
            ], 'N');
            if ($qr['texto'] !== '') {
                $pdf->SetFont($this->fuente, '', $this->fCuerpo);
                $pdf->SetXY($mL + $lado + 3, $y);
                $pdf->MultiCell(90, $lado, $qr['texto'], 0, 'L', false, 1, '', '', true, 0, false, true, $lado, 'M');
            }
            $y += $lado;
        }

        $firmas = PersonalizacionDocumento::TIPOS[$this->tipoDiseno()]['firmas'][$this->config['firmas']][1];
        if ($firmas) {
            $y     = $ubicar($y + 3, 22);
            $ancho = 65.0;
            $xs    = count($firmas) === 2 ? [$mL + 15, $mL + $cW - 15 - $ancho] : [$mL + $cW - 15 - $ancho];
            $pdf->SetFont($this->fuente, '', $this->fCuerpo);
            foreach ($firmas as $i => $rotulo) {
                $pdf->Line($xs[$i], $y + 16, $xs[$i] + $ancho, $y + 16);
                $pdf->SetXY($xs[$i], $y + 16.5);
                $pdf->Cell($ancho, 4.5, $rotulo, 0, 0, 'C');
            }
        }
    }

    /**
     * Columnas de la tabla según lo elegido: visibles, orden y títulos. Una columna
     * con `si_hay` (descuento) solo se oculta si ninguna línea trae ese valor. Las que llevan un
     * título propio salen con `propio` = true (el título se achica si no cabe).
     */
    private function columnasElegidas(array $cols, array $detalles): array
    {
        $hayValor = static function (string $campo) use ($detalles): bool {
            foreach ($detalles as $d) {
                if (abs((float)($d[$campo] ?? 0)) > 0.000001) { return true; }
            }
            return false;
        };
        $catalogo = PersonalizacionDocumento::TIPOS[$this->tipoDiseno()]['columnas'];
        $porClave = array_column($cols, null, 'key');
        $elegidas = [];
        foreach ($this->config['columnas'] as $cfg) {
            $clave = $cfg['clave'];
            $siHay = $catalogo[$clave]['si_hay'] ?? '';
            if (!isset($porClave[$clave]) || (!$cfg['visible'] && !($siHay !== '' && $hayValor($siHay)))) {
                continue;
            }
            $col = $porClave[$clave];
            if ($cfg['titulo'] !== $catalogo[$clave]['titulo']) {
                $col['titulo'] = $cfg['titulo'];
                $col['propio'] = true;
            }
            $elegidas[] = $col;
        }
        return $elegidas;
    }

    /** Parte del alto del encabezado que ocupa el logo (0.40 en el diseño estándar). */
    private function parteLogo(): float
    {
        return PersonalizacionDocumento::LOGO_TAMANOS[$this->config['logo_tamano']]['parte'];
    }

    /** Alineación del logo dentro de su caja, para TCPDF::Image(). */
    private function ajusteLogo(): string
    {
        return $this->config['logo_posicion'] . 'M';
    }
}
