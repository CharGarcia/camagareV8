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
    /** Factor del tamaño de letra elegido (1 = normal). */
    private float $escala       = 1.0;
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
        $this->escala       = PersonalizacionDocumento::LETRAS[$config['letra']]['factor'];
        foreach (['fCuerpo', 'fTitulo', 'lCuerpo', 'altoMin', 'altoLinea', 'altoCabTabla'] as $medida) {
            $this->$medida = $this->esc($this->$medida);
        }
        $this->borde        = $config['modelo'] === 'moderno' ? 'B' : 1;
        $this->acento       = $color === '' ? null : array_map('hexdec', str_split(ltrim($color, '#'), 2));
    }

    /** Medida (puntos o mm) según el tamaño de letra elegido. */
    private function esc(float $medida): float
    {
        return $this->escala === 1.0 ? $medida : round($medida * $this->escala, 2);
    }

    /** Hoja elegida por la empresa (PersonalizacionDocumento::HOJAS); fija el ancho útil. */
    private function prepararHoja(): array
    {
        $hoja           = PersonalizacionDocumento::HOJAS[$this->config['hoja']];
        $this->contentW = $hoja['ancho'] - 2 * $this->marginL;
        return $hoja;
    }

    /**
     * Las dos cajas del encabezado según el lado y el ancho elegidos:
     * [x empresa, ancho empresa, x documento, ancho documento]. $normal es el ancho estándar de
     * la caja de la empresa en una hoja con $base mm útiles; en hojas más anchas crecen las dos.
     */
    private function cajasEncabezado(float $cW, float $normal = 85.0, float $base = 190.0, float $sep = 2.0): array
    {
        $anchos = PersonalizacionDocumento::ANCHOS_ENCABEZADO;
        $wEmp   = $normal + $anchos[$this->config['ancho_encabezado']]['mm'] - $anchos['normal']['mm'] + (round($cW) - $base) * 0.45;
        $wDoc   = $cW - $wEmp - $sep;
        return $this->config['lado_empresa'] === 'R'
            ? [$this->marginL + $wDoc + $sep, $wEmp, $this->marginL, $wDoc]
            : [$this->marginL, $wEmp, $this->marginL + $wEmp + $sep, $wDoc];
    }

    /**
     * Las dos partes del pie según el lado y el ancho elegidos para los totales:
     * [x cuadros, ancho cuadros, x totales, ancho totales]. $normal es el ancho estándar de los totales.
     */
    private function columnasPie(float $cW, float $normal, float $sep = 2.0): array
    {
        $anchos = PersonalizacionDocumento::ANCHOS_TOTALES;
        $wTot   = $normal + $anchos[$this->config['ancho_totales']]['mm'] - $anchos['normal']['mm'];
        $wIzq   = $cW - $wTot - $sep;
        return $this->config['lado_totales'] === 'L'
            ? [$this->marginL + $wTot + $sep, $wIzq, $this->marginL, $wTot]
            : [$this->marginL, $wIzq, $this->marginL + $wIzq + $sep, $wTot];
    }

    /** Dibuja un recuadro entero: si no cabe en lo que queda de la hoja, pasa a la siguiente. */
    private function recuadro(callable $dibujar, float $y): float
    {
        if (!\App\Helpers\PdfBloque::cabe($this->pdf, static fn () => $dibujar($y))) {
            $this->pdf->AddPage();
            $y = 12;
        }
        return $dibujar($y);
    }

    /**
     * Información adicional sin las filas que la empresa pidió no imprimir. El RUC del proveedor
     * del sistema sale siempre: lo exige el SRI.
     */
    private function infoVisible(array $infoAdicional): array
    {
        $ocultos = PersonalizacionDocumento::conceptosOcultos((string)$this->config['ocultar_info']);
        foreach (['info_vendedor' => 'vendedor', 'info_cajero' => 'cajero'] as $dato => $concepto) {
            if (!$this->ver($dato)) {
                $ocultos[] = $concepto;
            }
        }
        if (!$ocultos) {
            return $infoAdicional;
        }
        $fijo = PersonalizacionDocumento::concepto(\App\Helpers\SriProveedorHelper::CAMPO_NOMBRE);
        return array_values(array_filter($infoAdicional, static function (array $i) use ($ocultos, $fijo): bool {
            $c = PersonalizacionDocumento::concepto((string)($i['nombre'] ?? ''));
            return $c === $fijo || !in_array($c, $ocultos, true);
        }));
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
        $this->fCuerpo = $this->fTitulo = $this->esc($compacto ? 6.2 : 7.0);
        $this->lCuerpo = $this->esc($compacto ? 2.9 : 3.2);
        $this->altoMin = $this->esc($compacto ? 3.6 : 4.5);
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
                $pdf->SetXY($this->marginL, round($pdf->getPageHeight()) - 6.5);
                $pdf->Cell($this->contentW, 3.5, "Página {$i} de {$n}", 0, 0, 'R');
            }
            if ($this->configFija !== null) {
                $pdf->SetAlpha(0.13);
                $pdf->SetFont('helvetica', 'B', 60);
                $pdf->SetTextColor(200, 0, 0);
                $pdf->StartTransform();
                $cx = $pdf->getPageWidth() / 2;
                $cy = $pdf->getPageHeight() / 2;
                $pdf->Rotate($pdf->getPageHeight() < 200 ? 30 : 45, $cx, $cy);
                $pdf->SetXY($cx - 100, $cy - 14);
                $pdf->Cell(200, 28, 'VISTA PREVIA', 0, 0, 'C');
                $pdf->StopTransform();
                $pdf->SetAlpha(1);
            }
        }
        $pdf->SetTextColor(0, 0, 0);
    }

    /**
     * Textos propios, código QR y firmas, debajo de todo lo demás y en el orden elegido.
     * $leyenda dibuja la del establecimiento en los documentos que permiten moverla.
     */
    private function dibujarExtras(float $y, ?callable $leyenda = null): void
    {
        foreach ($this->config['orden_final'] as $bloque) {
            $y = match ($bloque) {
                'leyenda' => $leyenda ? $leyenda($y) : $y,
                'textos'  => $this->dibujarTextos($y),
                'qr'      => $this->dibujarQr($y),
                'firmas'  => $this->dibujarFirmas($y),
            };
        }
    }

    /** Días de crédito y plazo: ocultos solo si la empresa lo pidió y todo es de contado. */
    private function verPlazo(array $pagos): bool
    {
        return $this->ver('plazo_contado') || array_filter($pagos, static fn (array $p): bool => (int)($p['plazo'] ?? 0) > 0) !== [];
    }

    /**
     * Cuadros del pie en el orden elegido. Cada uno es clave => función(float $y): float, o null si
     * está vacío. Entre uno y otro queda 1 mm; el que va primero arranca a la altura de los totales.
     */
    private function dibujarCuadros(array $cuadros, float $y): float
    {
        foreach ($this->config['orden_pie'] as $i => $clave) {
            if (isset($cuadros[$clave])) {
                $y = $cuadros[$clave]($y + ($i > 0 ? 1 : 0));
            }
        }
        return $y;
    }

    /** Y de la siguiente fila del pie; abre otra hoja si no cabe. */
    private function filaPie(float $y, float $alto): float
    {
        $pdf = $this->pdf;
        if ($y + $alto <= $pdf->getPageHeight() - $pdf->getBreakMargin()) {
            return $y;
        }
        $pdf->AddPage();
        return $pdf->GetY();
    }

    /** Fila de los totales: etiqueta | valor. */
    private function filaTotales(\TCPDF $pdf, float $x, float $y, float $lblW, float $valW, float $h, string $lbl, float $val): void
    {
        // Con letra grande o totales angostos, lo que no cabe se condensa en su celda.
        $st = $this->escala > 1 || $this->config['ancho_totales'] === 'info' ? 1 : 0;
        $pdf->SetFont($this->fuente, '', $this->esc(7));
        $this->rellenoBlanco();
        $pdf->SetXY($x, $y);
        $pdf->Cell($lblW, $h, $lbl, $this->borde, 0, 'L', false, '', $st);
        $pdf->Cell($valW, $h, number_format($val, 2), $this->borde, 0, 'R', false, '', $st);
    }

    /** Cuadro «Información Adicional» (nombre | valor). Lo usan los documentos con pie de 7 puntos. */
    private function cuadroInfo(array $filas, float $x, float $w, float $y, float $etiqW = 40.0): float
    {
        $pdf   = $this->pdf;
        $lh    = $this->altoLinea;
        $etiqW = $this->esc($etiqW);
        $y     = $this->tituloCuadro('Información Adicional', $x, $w, $y);
        foreach ($filas as $f) {
            $y = $this->filaPie($y, $lh);
            $pdf->SetXY($x, $y);
            $pdf->SetFont($this->fuente, 'B', $this->esc(7));
            $pdf->Cell($etiqW, $lh, (string)($f['nombre'] ?? ''), $this->borde, 0, 'L');
            $pdf->SetFont($this->fuente, '', $this->esc(7));
            $pdf->MultiCell($w - $etiqW, $lh, (string)($f['valor'] ?? ''), $this->borde, 'L', false, 1);
            $y = $pdf->GetY();
        }
        return $y;
    }

    /** Cuadro «Observaciones». */
    private function cuadroTexto(string $texto, float $x, float $w, float $y): float
    {
        $y = $this->tituloCuadro('Observaciones', $x, $w, $y);
        $this->pdf->SetXY($x, $y);
        $this->pdf->MultiCell($w, $this->esc(4.5), $texto, $this->borde, 'L', false, 1);
        return $this->pdf->GetY();
    }

    private function tituloCuadro(string $titulo, float $x, float $w, float $y): float
    {
        $pdf = $this->pdf;
        $lh  = $this->altoLinea;
        $y   = $this->filaPie($y, 2 * $lh);
        $pdf->SetFont($this->fuente, 'B', $this->esc(7.5));
        $this->rellenoTitulo();
        $pdf->SetXY($x, $y);
        $pdf->Cell($w, $lh, $titulo, $this->borde, 1, 'C', true);
        $pdf->SetFont($this->fuente, '', $this->esc(7));
        $this->rellenoBlanco();
        return $y + $lh;
    }

    /** Cuadro «Forma de pago»; $nombre devuelve el de cada pago. */
    private function cuadroFormaPago(array $pagos, callable $nombre, float $x, float $w, float $y): float
    {
        $pdf      = $this->pdf;
        $lh       = $this->altoLinea;
        $plazo    = $this->verPlazo($pagos);
        $wNombre  = $this->anchoNombrePago($pagos, $w);
        $y        = $this->filaPie($y, 2 * $lh);
        $pdf->SetFont($this->fuente, 'B', $this->esc(7));
        $this->rellenoTitulo();
        $pdf->SetXY($x, $y);
        $pdf->Cell($wNombre, $lh, 'Forma de pago', $this->borde, 0, 'C', true);
        $pdf->Cell(28, $lh, 'Valor', $this->borde, $plazo ? 0 : 1, 'C', true);
        if ($plazo) {
            $pdf->Cell(22, $lh, 'Días Crédito', $this->borde, 0, 'C', true);
            $pdf->Cell(22, $lh, 'Plazo', $this->borde, 1, 'C', true);
        }
        $y += $lh;

        $pdf->SetFont($this->fuente, '', $this->esc(7));
        $this->rellenoBlanco();
        foreach ($pagos as $p) {
            $texto = $nombre($p);
            $dias  = (int)($p['plazo'] ?? 0);
            $rowH  = max(1, $pdf->getNumLines($texto, $wNombre)) * $lh;
            $y     = $this->filaPie($y, $rowH);
            $pdf->SetXY($x, $y);
            $pdf->MultiCell($wNombre, $rowH, $texto, $this->borde, 'L', false, 0);
            $pdf->Cell(28, $rowH, number_format((float)($p['total'] ?? 0), 2), $this->borde, $plazo ? 0 : 1, 'R');
            if ($plazo) {
                $pdf->Cell(22, $rowH, $dias > 0 ? (string)$dias : '0', $this->borde, 0, 'C');
                $pdf->Cell(22, $rowH, $dias > 0 ? $dias . ' ' . trim((string)($p['unidad_tiempo'] ?? 'dias')) : '—', $this->borde, 1, 'C');
            }
            $y += $rowH;
        }
        return $y;
    }

    private function anchoNombrePago(array $pagos, float $w): float
    {
        return $w - 28 - ($this->verPlazo($pagos) ? 44 : 0);
    }

    /** Leyenda del establecimiento, a todo el ancho (documentos con pie de 7 puntos). */
    private function dibujarLeyendaPie(array $empresa, float $y): float
    {
        $titulo  = (string)($empresa['leyenda_pdf_titulo'] ?? '');
        $mensaje = (string)($empresa['leyenda_pdf_mensaje'] ?? '');
        if ($titulo === '' && $mensaje === '') {
            return $y;
        }
        $pdf = $this->pdf;
        $lh  = $this->altoLinea;
        $y   = $this->ubicarBloque($y + 4, 30);
        if ($titulo !== '') {
            $pdf->SetFont($this->fuente, 'B', $this->esc(7.5));
            $this->rellenoTitulo();
            $pdf->SetXY($this->marginL, $y);
            $pdf->Cell($this->contentW, $lh, mb_strtoupper($titulo, 'UTF-8'), $this->borde, 1, 'C', true);
            $y += $lh;
        }
        if ($mensaje !== '') {
            $pdf->SetFont($this->fuente, '', $this->esc(7));
            $this->rellenoBlanco();
            $pdf->SetXY($this->marginL, $y);
            $pdf->MultiCell($this->contentW, $this->esc(4.5), $mensaje, $this->borde, 'L', false, 1);
            $y = $pdf->GetY();
        }
        $this->textoNormal();
        return $y;
    }

    /** Y donde cabe un bloque: si no entra entero en lo que queda de la hoja, pasa a la siguiente. */
    private function ubicarBloque(float $y, float $alto): float
    {
        $pdf = $this->pdf;
        if ($y + $alto <= $pdf->getPageHeight() - $pdf->getBreakMargin()) {
            return $y;
        }
        $pdf->AddPage();
        return $pdf->GetY() + 4;
    }

    private function dibujarTextos(float $y): float
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL;
        $cW  = $this->contentW;
        $lh  = $this->altoLinea;
        foreach ($this->config['textos'] as $t) {
            $pdf->SetFont($this->fuente, '', $this->fCuerpo);
            $nLineas = $t['mensaje'] !== '' ? max(1, $pdf->getNumLines($t['mensaje'], $cW)) : 0;
            $y = $this->ubicarBloque($y + 3, ($t['titulo'] !== '' ? $lh : 0) + $nLineas * $this->lCuerpo);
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
        return $y;
    }

    private function dibujarQr(float $y): float
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL;
        $qr  = $this->config['qr'];
        if ($qr['contenido'] === '') {
            return $y;
        }
        $lado = 24.0;
        $y    = $this->ubicarBloque($y + 3, $lado);
        $pdf->write2DBarcode($qr['contenido'], 'QRCODE,M', $mL, $y, $lado, $lado, [
            'border' => false, 'padding' => 0, 'fgcolor' => [0, 0, 0], 'bgcolor' => false,
        ], 'N');
        if ($qr['texto'] !== '') {
            $pdf->SetFont($this->fuente, '', $this->fCuerpo);
            $pdf->SetXY($mL + $lado + 3, $y);
            $pdf->MultiCell(90, $lado, $qr['texto'], 0, 'L', false, 1, '', '', true, 0, false, true, $lado, 'M');
        }
        return $y + $lado;
    }

    private function dibujarFirmas(float $y): float
    {
        $pdf    = $this->pdf;
        $mL     = $this->marginL;
        $cW     = $this->contentW;
        $firmas = PersonalizacionDocumento::TIPOS[$this->tipoDiseno()]['firmas'][$this->config['firmas']][1];
        if (!$firmas) {
            return $y;
        }
        $y     = $this->ubicarBloque($y + 3, 22);
        $ancho = 65.0;
        $xs    = count($firmas) === 2 ? [$mL + 15, $mL + $cW - 15 - $ancho] : [$mL + $cW - 15 - $ancho];
        $pdf->SetFont($this->fuente, '', $this->fCuerpo);
        foreach ($firmas as $i => $rotulo) {
            $pdf->Line($xs[$i], $y + 16, $xs[$i] + $ancho, $y + 16);
            $pdf->SetXY($xs[$i], $y + 16.5);
            $pdf->Cell($ancho, 4.5, $rotulo, 0, 0, 'C');
        }
        return $y + 21;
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
            if ($cfg['ancho'] > 0) {
                $col['w'] = $col['fijo'] = (float)$cfg['ancho'];
            }
            $elegidas[] = $col;
        }
        return $elegidas;
    }

    /**
     * La Descripción toma lo que dejan las demás columnas. Si los anchos elegidos no le dejan su
     * mínimo, las demás se encogen en proporción.
     */
    private function repartirDescripcion(array $cols, float $cW): array
    {
        $min   = PersonalizacionDocumento::DESCRIPCION_MIN;
        $otras = array_sum(array_map(static fn (array $c): float => $c['key'] === 'desc' ? 0.0 : (float)$c['w'], $cols));
        if ($cW - $otras < $min - 0.01) {
            foreach ($cols as &$c) {
                if ($c['key'] !== 'desc') { $c['w'] *= ($cW - $min) / $otras; }
            }
            unset($c);
        }
        $falta = $cW - array_sum(array_column($cols, 'w'));
        foreach ($cols as &$c) {
            if ($c['key'] === 'desc' && abs($falta) > 0.01) { $c['w'] += $falta; }
        }
        unset($c);
        return $cols;
    }

    /** ¿El contenido de la columna puede no caber? (ancho elegido o letra grande): se condensa en su celda. */
    private function condensa(array $col): int
    {
        return isset($col['fijo']) || $this->escala > 1 ? 1 : 0;
    }

    /** Letra del título de una columna: se achica hasta que su palabra más larga entre sin partirse. */
    private function letraTitulo(array $col, float $pt): void
    {
        $pdf = $this->pdf;
        if ($this->condensa($col)) {
            $pdf->SetFontSize($pt);
            $palabra = max(array_map(static fn (string $p): float => $pdf->GetStringWidth($p), preg_split('/\s+/u', $col['titulo'])));
            $pdf->SetFontSize(max(4.5, min($pt, $pt * ($col['w'] - 2.2) / max(0.1, $palabra))));
        } elseif (abs($pdf->getFontSizePt() - $pt) > 0.01) {
            $pdf->SetFontSize($pt); // la columna anterior lo achicó
        }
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
