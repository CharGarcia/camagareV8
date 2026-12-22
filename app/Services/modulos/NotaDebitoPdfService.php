<?php
declare(strict_types=1);

namespace App\Services\modulos;

use TCPDF;

/**
 * RIDE de Nota de Débito.
 *
 * Replica el modelo visual del RIDE de Nota de Crédito
 * (App\Services\modulos\NotaCreditoPdfService), adaptado a que la ND no tiene
 * detalle de productos sino una lista de "motivos" (razón + valor) y, a
 * diferencia de NC, puede llevar varias formas de pago.
 */
class NotaDebitoPdfService
{
    private TCPDF $pdf;

    private float $marginL  = 10;
    private float $marginR  = 10;
    private float $contentW = 190;

    /**
     * @param string $outputDest Destino TCPDF: 'D' descarga, 'I' inline, 'S' string.
     */
    public function generar(array $nd, array $motivos, array $impuestos, array $pagos, array $empresa, array $infoAdicional = [], string $outputDest = 'D')
    {
        $this->renderizar($nd, $motivos, $impuestos, $pagos, $infoAdicional, $empresa);
        $num = $this->numeroND($nd);
        if ($outputDest === 'S') {
            return $this->pdf->Output('ND_' . $num . '.pdf', 'S');
        }
        $this->pdf->Output('ND_' . $num . '.pdf', $outputDest);
    }

    /** Genera el PDF y lo devuelve como string (para guardado/correo). */
    public function generarBytes(array $nd, array $motivos, array $impuestos, array $pagos, array $empresa, array $infoAdicional = []): string
    {
        $this->renderizar($nd, $motivos, $impuestos, $pagos, $infoAdicional, $empresa);
        return $this->pdf->Output('', 'S');
    }

    private function renderizar(array $nd, array $motivos, array $impuestos, array $pagos, array $infoAdicional, array $empresa): void
    {
        // Normalizar a Unicode NFC: texto pegado desde macOS suele llegar en
        // forma descompuesta (letra + marca diacrítica suelta) y la fuente
        // core de TCPDF no tiene glifo para la marca suelta (sale como "?"
        // pegado a la letra, p. ej. "MONSEN?OR"). Ver TextoUnicodeHelper.
        $nd            = \App\Helpers\TextoUnicodeHelper::nfcArray($nd);
        $motivos       = \App\Helpers\TextoUnicodeHelper::nfcArray($motivos);
        $impuestos     = \App\Helpers\TextoUnicodeHelper::nfcArray($impuestos);
        $pagos         = \App\Helpers\TextoUnicodeHelper::nfcArray($pagos);
        $infoAdicional = \App\Helpers\TextoUnicodeHelper::nfcArray($infoAdicional);
        $empresa       = \App\Helpers\TextoUnicodeHelper::nfcArray($empresa);

        $this->pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $this->pdf->SetCreator('Sistema');
        $this->pdf->SetAuthor($empresa['nombre'] ?? '');
        $this->pdf->SetTitle('Nota de Débito ' . $this->numeroND($nd));
        $this->pdf->SetMargins($this->marginL, 5, $this->marginR);
        $this->pdf->SetAutoPageBreak(true, 15);
        $this->pdf->setPrintHeader(false);
        $this->pdf->setPrintFooter(false);
        $this->pdf->AddPage();
        $this->pdf->SetFont('helvetica', '', 8);

        $y = $this->dibujarEncabezado($empresa, $nd);
        $y = $this->dibujarDatosCliente($nd, $y + 2);
        $y = $this->dibujarDocModificado($nd, $y + 2);
        $y = $this->dibujarMotivos($motivos, $y + 2);
        if (!empty($pagos)) {
            $y = $this->dibujarPagos($pagos, $y + 2);
        }
        // Pie: si no cabe entero en esta hoja, pasa completo a la siguiente. Se mide
        // dibujándolo de prueba (PdfBloque::cabe) en vez de con un umbral fijo de Y.
        $yPie = $y + 2;
        if (!\App\Helpers\PdfBloque::cabe($this->pdf, fn() => $this->dibujarPie($nd, $impuestos, $infoAdicional, $yPie))) {
            $this->pdf->AddPage();
            $yPie = 12;
        }
        $this->dibujarPie($nd, $impuestos, $infoAdicional, $yPie);
    }

    // ─── ENCABEZADO ──────────────────────────────────────────────────────────
    private function dibujarEncabezado(array $empresa, array $cabecera): float
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL;

        $izqW = 85;
        $derW = $this->contentW - $izqW - 2;
        $derX = $mL + $izqW + 2;

        $yTop = 8;
        $yLogo = $yTop;

        $boxHeight = 73.5;
        $logoAreaHeight = $boxHeight * 0.40;

        $logoPath = '';
        $rutasPosibles = [];
        if (!empty($empresa['logo_ruta'])) $rutasPosibles[] = $empresa['logo_ruta'];
        if (!empty($empresa['logo']))      $rutasPosibles[] = $empresa['logo'];

        foreach ($rutasPosibles as $ruta) {
            $cleanRuta = ltrim($ruta, '/');
            if (strpos($cleanRuta, 'sistema/public/') === 0) {
                $cleanRuta = substr($cleanRuta, strlen('sistema/public/'));
            } elseif (strpos($cleanRuta, 'sistema/') === 0) {
                $cleanRuta = substr($cleanRuta, strlen('sistema/'));
            }
            if (strpos($cleanRuta, 'public/') === 0) {
                $cleanRuta = substr($cleanRuta, strlen('public/'));
            }
            $candidatos = [
                \MVC_ROOT . '/public/' . $cleanRuta,
                \MVC_ROOT . '/' . $cleanRuta,
            ];
            foreach ($candidatos as $testPath) {
                if (file_exists($testPath)) { $logoPath = $testPath; break 2; }
            }
        }

        $pdf->SetLineWidth(0.3);
        $pdf->SetDrawColor(0, 0, 0);

        if ($logoPath) {
            $pdf->Image($logoPath, $mL + 2, $yLogo + 2, $izqW - 4, $logoAreaHeight - 4, '', '', '', false, 300, '', false, false, 0, 'CM');
        } else {
            $pdf->SetFont('helvetica', 'B', 18);
            $pdf->SetTextColor(160, 160, 160);
            $pdf->SetXY($mL + 2, $yLogo + ($logoAreaHeight / 2) - 5);
            $pdf->Cell($izqW - 4, 15, 'SIN LOGO', 0, 1, 'C');
            $pdf->SetTextColor(0, 0, 0);
        }

        $yTopIzqBox = $yLogo + $logoAreaHeight;
        $yIzq = $yTopIzqBox + 3;

        $nomComercial = trim($empresa['nombre_comercial'] ?? '');
        $nomRazon     = trim($empresa['nombre'] ?? '');
        if ($nomComercial) {
            $pdf->SetFont('helvetica', 'B', 9);
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->MultiCell($izqW - 4, 5, $nomComercial, 0, 'L', false, 1);
            $yIzq = $pdf->GetY();
        }
        if ($nomRazon && $nomRazon !== $nomComercial) {
            $pdf->SetFont('helvetica', '', 8);
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->MultiCell($izqW - 4, 4.5, $nomRazon, 0, 'L', false, 1);
            $yIzq = $pdf->GetY();
        }

        $dirMat = trim($empresa['direccion_matriz'] ?? $empresa['direccion'] ?? '');
        if ($dirMat) {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->Cell(22, 4, 'Dirección Matriz:', 0, 0, 'L');
            $pdf->SetFont('helvetica', '', 7);
            $pdf->MultiCell($izqW - 26, 4, $dirMat, 0, 'L', false, 1);
            $yIzq = $pdf->GetY();
        }

        $dirSuc = trim($empresa['direccion_establecimiento'] ?? $empresa['direccion_sucursal'] ?? '');
        if (empty($dirSuc)) $dirSuc = trim($cabecera['direccion_establecimiento'] ?? '');
        if (empty($dirSuc)) $dirSuc = trim($empresa['direccion'] ?? '');
        if ($dirSuc) {
            $yBefore = $pdf->GetY();
            $pdf->SetXY($mL + 2, $yBefore);
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->MultiCell(20, 3.5, "Dirección\nSucursal:", 0, 'L', false, 1);
            $yAfterLabel = $pdf->GetY();

            $pdf->SetXY($mL + 22, $yBefore);
            $pdf->SetFont('helvetica', '', 7);
            $pdf->MultiCell($izqW - 24, 3.5, $dirSuc, 0, 'L', false, 1);
            $yAfterValue = $pdf->GetY();
            $yIzq = max($yAfterLabel, $yAfterValue);
        }

        $correoEmp = trim((string)($empresa['mail'] ?? $empresa['email'] ?? $empresa['correo'] ?? ''));
        if ($correoEmp !== '') {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->MultiCell(20, 3.5, "Correo:", 0, 'L', false, 1);
            $yLbl = $pdf->GetY();
            $pdf->SetXY($mL + 22, $yIzq);
            $pdf->SetFont('helvetica', '', 7);
            $pdf->MultiCell($izqW - 24, 3.5, $correoEmp, 0, 'L', false, 1);
            $yIzq = max($yLbl, $pdf->GetY());
        }

        $telEmp = trim((string)($empresa['telefono'] ?? ''));
        if ($telEmp !== '') {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->MultiCell(20, 3.5, "Teléfono:", 0, 'L', false, 1);
            $yLbl = $pdf->GetY();
            $pdf->SetXY($mL + 22, $yIzq);
            $pdf->SetFont('helvetica', '', 7);
            $pdf->MultiCell($izqW - 24, 3.5, $telEmp, 0, 'L', false, 1);
            $yIzq = max($yLbl, $pdf->GetY());
        }

        $resCont = trim($empresa['resolucion_contribuyente'] ?? '');
        if ($resCont) {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont('helvetica', '', 7.5);
            $pdf->Cell(30, 4.5, 'Contribuyente Especial', 0, 0, 'L');
            $pdf->SetFont('helvetica', 'B', 7.5);
            $pdf->Cell($izqW - 32, 4.5, $resCont, 0, 1, 'L');
            $yIzq = $pdf->GetY();
        }

        $oblStr  = strtoupper(trim((string)($empresa['obligado_contabilidad'] ?? 'NO')));
        $oblabel = ($oblStr === 'SI' || $oblStr === '1' || $oblStr === 'TRUE') ? 'SI' : 'NO';
        $pdf->SetXY($mL + 2, $yIzq);
        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->Cell(55, 4.5, 'OBLIGADO A LLEVAR CONTABILIDAD', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->Cell($izqW - 57, 4.5, $oblabel, 0, 1, 'L');
        $yIzq = $pdf->GetY() + 1;

        $agenteRet = trim((string)($empresa['agente_retencion'] ?? ''));
        if ($agenteRet !== '' && $agenteRet !== '0' && strtoupper($agenteRet) !== 'NO' && strtoupper($agenteRet) !== 'N/A') {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont('helvetica', '', 7.5);
            $pdf->Cell(55, 4.5, 'Agente de Retención Resolución No.', 0, 0, 'L');
            $pdf->SetFont('helvetica', 'B', 7.5);
            $pdf->Cell($izqW - 57, 4.5, $agenteRet, 0, 1, 'L');
            $yIzq = $pdf->GetY() + 1;
        }

        $rimpe = \App\Helpers\SriEmisorHelper::regimenRimpeLeyenda($empresa);
        if ($rimpe) {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont('helvetica', 'B', 7.5);
            $pdf->MultiCell($izqW - 4, 4.5, $rimpe, 0, 'L', false, 1);
            $yIzq = $pdf->GetY() + 1;
        }

        $yIzq += 2;

        $yDer = $yTop;

        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetXY($derX + 2, $yDer + 2);
        $pdf->Cell(14, 5, 'R.U.C.:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->Cell($derW - 16, 5, $empresa['ruc'] ?? '', 0, 1, 'L');
        $yDer += 8;

        $pdf->SetFont('helvetica', 'B', 13);
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->Cell($derW - 4, 7, 'NOTA DE DÉBITO', 0, 1, 'L');
        $yDer += 7;

        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->Cell(7, 5, 'No.', 0, 0, 'L');
        $pdf->Cell($derW - 9, 5, $this->numeroND($cabecera), 0, 1, 'L');
        $yDer += 6;

        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->Cell($derW - 4, 4.5, 'NÚMERO DE AUTORIZACIÓN', 0, 1, 'L');
        $yDer += 5;

        $claveAcceso = trim($cabecera['clave_acceso'] ?? '');
        if ($claveAcceso) {
            $pdf->SetFont('helvetica', '', 7);
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->MultiCell($derW - 4, 4, $claveAcceso, 0, 'L', false, 1);
            $yDer = $pdf->GetY() + 1;
        }

        if (!empty($cabecera['fecha_autorizacion'])) {
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->SetFont('helvetica', '', 7.5);
            $pdf->Cell(32, 4.5, 'FECHA Y HORA DE', 0, 0, 'L');
            $pdf->Cell($derW - 34, 4.5, $cabecera['fecha_autorizacion'], 0, 1, 'L');
            $yDer += 4.5;
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->Cell(32, 4.5, 'AUTORIZACIÓN:', 0, 1, 'L');
            $yDer += 4.5;
        }

        $tipoAmb  = (string)($cabecera['tipo_ambiente'] ?? $empresa['tipo_ambiente'] ?? '1');
        $ambiente = ($tipoAmb === '2') ? 'PRODUCCIÓN' : 'PRUEBAS';
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->Cell(22, 4.5, 'AMBIENTE:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->Cell($derW - 24, 4.5, $ambiente, 0, 1, 'L');
        $yDer += 4.5;

        $emisionCode = (string)($cabecera['tipo_emision'] ?? $empresa['tipo_emision'] ?? '1');
        $tipoEmision = ($emisionCode === '2') ? 'INDISPONIBILIDAD' : 'NORMAL';
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->Cell(22, 4.5, 'EMISIÓN:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->Cell($derW - 24, 4.5, $tipoEmision, 0, 1, 'L');
        $yDer += 5;

        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->Cell($derW - 4, 4.5, 'CLAVE DE ACCESO', 0, 1, 'L');
        $yDer += 5;

        if ($claveAcceso) {
            $barcodeH = 12;
            // Centrado en el recuadro, con 4 mm libres a cada lado para que el lector lo reconozca.
            $pdf->write1DBarcode(
                $claveAcceso, 'C128', $derX + 4, $yDer, $derW - 8, $barcodeH, 0.4,
                ['position' => '', 'text' => false, 'stretcharray' => '', 'stretch' => true], 'N'
            );
            $yDer += $barcodeH + 1;
            $pdf->SetFont('helvetica', '', 5.5);
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->Cell($derW - 4, 3.5, $claveAcceso, 0, 1, 'C');
            $yDer += 4;
        }

        $yDer += 2;

        $yBottom = max($yIzq, $yDer);
        $pdf->RoundedRect($mL, $yTopIzqBox, $izqW, $yBottom - $yTopIzqBox, 3, '1111', 'D');
        $pdf->RoundedRect($derX, $yTop, $derW, $yBottom - $yTop, 3, '1111', 'D');

        return $yBottom;
    }

    // ─── DATOS DEL CLIENTE ────────────────────────────────────────────────────
    private function dibujarDatosCliente(array $cab, float $y): float
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL;
        $cW  = $this->contentW;

        $pdf->SetLineWidth(0.3);
        $lh = 5;

        $fecha = '';
        if (!empty($cab['fecha_emision'])) {
            $ts = strtotime($cab['fecha_emision']);
            $fecha = $ts ? date('d/m/Y', $ts) : $cab['fecha_emision'];
        }

        $yBox = $y;

        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->SetXY($mL + 2, $yBox + 1.5);
        $pdf->Cell(48, $lh, 'Razón Social / Nombres y Apellidos:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->Cell($cW - 50, $lh, $cab['cliente_nombre'] ?? '', 0, 1, 'L');
        $yBox += $lh + 1;

        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->SetXY($mL + 2, $yBox + 1);
        $pdf->Cell(20, $lh, 'Identificación:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->Cell(60, $lh, $cab['cliente_ruc'] ?? '', 0, 0, 'L');

        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->Cell(22, $lh, 'Fecha emisión:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->Cell($cW - 104, $lh, $fecha, 0, 1, 'L');
        $yBox += $lh + 1;

        // Se envuelve con MultiCell (una dirección larga no debe salirse de la
        // caja) y el recuadro crece según lo que ocupe.
        $pdf->SetFont('helvetica', '', 7.5);
        $lineH3 = 3.6;
        $dirLabelW = 15;
        $dirValW = $cW - 2 - $dirLabelW;
        $rowY = $yBox + 1;
        $pdf->SetXY($mL + 2, $rowY);
        $pdf->Cell($dirLabelW, $lh, 'Dirección:', 0, 0, 'L');
        $dirVal = $cab['cliente_direccion'] ?? '';
        $nDir = max(1, $pdf->getNumLines($dirVal, $dirValW));
        $pdf->SetXY($mL + 2 + $dirLabelW, $rowY);
        $pdf->MultiCell($dirValW, $lineH3, $dirVal, 0, 'L', false, 1);
        $yBox = $rowY + max($lh, $nDir * $lineH3) + 2;

        $pdf->Rect($mL, $y, $cW, $yBox - $y, 'D');
        return $yBox;
    }

    // ─── DOCUMENTO QUE SE MODIFICA ────────────────────────────────────────────
    private function dibujarDocModificado(array $cab, float $y): float
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL;
        $cW  = $this->contentW;
        $lh  = 5;

        $fechaSust = '';
        if (!empty($cab['fecha_emision_docs_sustento'])) {
            $ts = strtotime($cab['fecha_emision_docs_sustento']);
            $fechaSust = $ts ? date('d/m/Y', $ts) : $cab['fecha_emision_docs_sustento'];
        }

        $yBox = $y;

        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->SetXY($mL + 2, $yBox + 1.5);
        $pdf->Cell(45, $lh, 'Comprobante que se modifica:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->Cell(20, $lh, 'FACTURA', 0, 0, 'L');

        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->Cell(14, $lh, 'No.:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->Cell(45, $lh, $cab['num_doc_modificado'] ?? '', 0, 0, 'L');

        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->Cell(22, $lh, 'Fecha emisión:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->Cell($cW - 148, $lh, $fechaSust, 0, 1, 'L');
        $yBox += $lh + 2;

        $pdf->Rect($mL, $y, $cW, $yBox - $y, 'D');
        return $yBox;
    }

    // ─── MOTIVOS (razón + valor, en lugar del detalle de productos) ───────────
    private function dibujarMotivos(array $motivos, float $y): float
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL;
        $cW  = $this->contentW;

        $wRazon = $cW - 30;
        $wValor = 30;
        $limiteY = $pdf->getPageHeight() - $pdf->getBreakMargin();

        // Encabezado: se repite en cada hoja si la tabla sigue.
        $dibujarEncabezado = function (float $yE) use ($pdf, $mL, $wRazon, $wValor): float {
            $pdf->SetFont('helvetica', 'B', 6.5);
            $pdf->SetFillColor(230, 230, 230);
            $pdf->SetXY($mL, $yE);
            $pdf->Cell($wRazon, 6, 'Razón de la modificación', 1, 0, 'C', true);
            $pdf->Cell($wValor, 6, 'Valor', 1, 1, 'C', true);
            $pdf->SetFont('helvetica', '', 7);
            return $yE + 6;
        };

        // Encabezado y primera fila juntos: que el encabezado no quede solo al pie.
        if ($y + 6 + 5 > $limiteY) {
            $pdf->AddPage();
            $y = $pdf->GetY();
        }
        $y = $dibujarEncabezado($y);
        $pdf->SetY($y);

        $altColor = false;
        foreach ($motivos as $m) {
            $bg = $altColor ? [250, 250, 250] : [255, 255, 255];
            $altColor = !$altColor;
            $pdf->SetFillColor($bg[0], $bg[1], $bg[2]);

            $razon = (string)($m['razon'] ?? '');
            $valor = (float)($m['valor'] ?? 0);

            // getNumLines: el ancho/columna se quedaba corto con textos en MAYÚSCULAS.
            $nLineas = max(1, $pdf->getNumLines($razon, $wRazon));
            $ch = max(5, $nLineas * 4.5);

            $yRow = $pdf->GetY();
            // Salto controlado: con el automático, la fila se partía y $yRow quedaba
            // en la hoja anterior, así que cada fila siguiente abría una hoja nueva
            // (40 motivos llegaban a dar 5 hojas, casi vacías).
            if ($yRow + $ch > $limiteY) {
                $pdf->AddPage();
                $yRow = $dibujarEncabezado($pdf->GetY());
                $pdf->SetFillColor($bg[0], $bg[1], $bg[2]);
            }
            $pdf->SetXY($mL, $yRow);
            $pdf->MultiCell($wRazon, $ch, $razon, 1, 'L', true, 0, '', '', true, 0, false, true, 0, 'M');
            $pdf->SetXY($mL + $wRazon, $yRow);
            $pdf->Cell($wValor, $ch, number_format($valor, 2), 1, 0, 'R', true);
            $pdf->SetXY($mL, $yRow + $ch);
        }

        return $pdf->GetY();
    }

    // ─── PAGOS (opcional) ──────────────────────────────────────────────────────
    private function dibujarPagos(array $pagos, float $y): float
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL;
        $cW  = $this->contentW;

        $cols = [
            ['titulo' => 'Forma de Pago', 'w' => $cW - 90],
            ['titulo' => 'Total',         'w' => 30],
            ['titulo' => 'Plazo',         'w' => 30],
            ['titulo' => 'Unidad Tiempo', 'w' => 30],
        ];

        $limiteY = $pdf->getPageHeight() - $pdf->getBreakMargin();
        $dibujarEncabezado = function (float $yE) use ($pdf, $mL, $cols): float {
            $pdf->SetFont('helvetica', 'B', 6.5);
            $pdf->SetFillColor(230, 230, 230);
            $pdf->SetXY($mL, $yE);
            foreach ($cols as $c) {
                $pdf->Cell($c['w'], 6, $c['titulo'], 1, 0, 'C', true);
            }
            $pdf->Ln();
            $pdf->SetFont('helvetica', '', 7);
            return $yE + 6;
        };

        // Encabezado y primera fila juntos.
        if ($y + 6 + 5 > $limiteY) {
            $pdf->AddPage();
            $y = $pdf->GetY();
        }
        $y = $dibujarEncabezado($y);

        $altColor = false;
        foreach ($pagos as $p) {
            $bg = $altColor ? [250, 250, 250] : [255, 255, 255];
            $altColor = !$altColor;
            $pdf->SetFillColor($bg[0], $bg[1], $bg[2]);

            // Salto controlado (con SetXY por fila, el automático dejaba la Y en la
            // hoja anterior y cada fila abría otra hoja).
            if ($y + 5 > $limiteY) {
                $pdf->AddPage();
                $y = $dibujarEncabezado($pdf->GetY());
                $pdf->SetFillColor($bg[0], $bg[1], $bg[2]);
            }
            $pdf->SetXY($mL, $y);
            $pdf->Cell($cols[0]['w'], 5, (string)($p['forma_pago'] ?? ''), 1, 0, 'L', true);
            $pdf->Cell($cols[1]['w'], 5, number_format((float)($p['total'] ?? 0), 2), 1, 0, 'R', true);
            $pdf->Cell($cols[2]['w'], 5, (string)($p['plazo'] ?? ''), 1, 0, 'C', true);
            $pdf->Cell($cols[3]['w'], 5, (string)($p['unidad_tiempo'] ?? ''), 1, 1, 'C', true);
            $y += 5;
        }

        return $pdf->GetY();
    }

    // ─── PIE ─────────────────────────────────────────────────────────────────
    private function dibujarPie(array $cab, array $impuestos, array $infoAdicional, float $y): void
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL;
        $cW  = $this->contentW;

        $subtotMap = []; $ivaMap = []; $tarifaMap = [];

        foreach ($impuestos as $imp) {
            $cod = (string)($imp['codigo_impuesto'] ?? '');
            if ($cod !== '2') continue; // solo IVA
            $codPct = (string)($imp['codigo_porcentaje'] ?? '0');
            $subtotMap[$codPct] = ($subtotMap[$codPct] ?? 0.0) + (float)($imp['base_imponible'] ?? 0);
            $ivaMap[$codPct]    = ($ivaMap[$codPct]    ?? 0.0) + (float)($imp['valor'] ?? 0);
            $tarifaMap[$codPct] = (float)($imp['tarifa'] ?? 0);
        }
        ksort($subtotMap);
        ksort($ivaMap);

        $totalIva = array_sum($ivaMap);
        $subtotalSinImp = isset($cab['total_sin_impuestos']) ? (float)$cab['total_sin_impuestos'] : array_sum($subtotMap);
        $total = isset($cab['importe_total']) ? (float)$cab['importe_total'] : $subtotalSinImp + $totalIva;

        // El salto de página del pie lo decide renderizar() midiendo su alto real
        // (PdfBloque::cabe). Antes había aquí un umbral fijo que mandaba el pie
        // a una hoja nueva aunque cupiera en la actual.

        $totW = 72;
        $izqW = $cW - $totW - 2;
        $totX = $mL + $izqW + 2;
        $lh   = 5;
        $lblW = 54;
        $valW = $totW - $lblW;

        $yTot = $y;
        $pdf->SetLineWidth(0.3);

        foreach ($subtotMap as $codPct => $base) {
            $tarPct   = $tarifaMap[$codPct] ?? 0.0;
            $tarLabel = $tarPct == (int)$tarPct ? (string)(int)$tarPct : number_format($tarPct, 2);
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, "SUBTOTAL {$tarLabel}%", $base);
            $yTot += $lh;
        }
        $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'SUBTOTAL SIN IMPUESTOS', $subtotalSinImp);
        $yTot += $lh;

        foreach ($ivaMap as $codPct => $ivaVal) {
            $tarPct   = $tarifaMap[$codPct] ?? 0.0;
            $tarLabel = $tarPct == (int)$tarPct ? (string)(int)$tarPct : number_format($tarPct, 2);
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, "IVA {$tarLabel}%", $ivaVal);
            $yTot += $lh;
        }

        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->SetFillColor(210, 210, 210);
        $pdf->SetXY($totX, $yTot);
        $pdf->Cell($lblW, $lh, 'VALOR TOTAL', 1, 0, 'L', true);
        $pdf->Cell($valW, $lh, number_format($total, 2), 1, 1, 'R', true);

        $yIzq = $y;

        if (!empty($infoAdicional)) {
            $pdf->SetFont('helvetica', 'B', 7.5);
            $pdf->SetFillColor(230, 230, 230);
            $pdf->SetXY($mL, $yIzq);
            $pdf->Cell($izqW, $lh, 'Información Adicional', 1, 1, 'C', true);
            $yIzq += $lh;

            $etiqW = 40;
            $valIW = $izqW - $etiqW;
            $pdf->SetFillColor(255, 255, 255);
            foreach ($infoAdicional as $info) {
                $pdf->SetXY($mL, $yIzq);
                $pdf->SetFont('helvetica', 'B', 7);
                $pdf->Cell($etiqW, $lh, $info['nombre'] ?? '', 1, 0, 'L');
                $pdf->SetFont('helvetica', '', 7);
                $pdf->MultiCell($valIW, $lh, $info['valor'] ?? '', 1, 'L', false, 1);
                $yIzq = $pdf->GetY();
            }
        }

        if (!empty($cab['observaciones'])) {
            $yIzq += 1;
            $pdf->SetFont('helvetica', 'B', 7.5);
            $pdf->SetFillColor(230, 230, 230);
            $pdf->SetXY($mL, $yIzq);
            $pdf->Cell($izqW, $lh, 'Observaciones', 1, 1, 'C', true);
            $yIzq += $lh;
            $pdf->SetFont('helvetica', '', 7);
            $pdf->SetFillColor(255, 255, 255);
            $pdf->SetXY($mL, $yIzq);
            $pdf->MultiCell($izqW, 4.5, $cab['observaciones'], 1, 'L', false, 1);
            $yIzq = $pdf->GetY();
        }
    }

    // ─── HELPERS ─────────────────────────────────────────────────────────────
    private function filaTotales(
        TCPDF $pdf, float $x, float $y,
        float $lblW, float $valW, float $h,
        string $lbl, float $val
    ): void {
        $pdf->SetFont('helvetica', '', 7);
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetXY($x, $y);
        $pdf->Cell($lblW, $h, $lbl, 1, 0, 'L');
        $pdf->Cell($valW, $h, number_format($val, 2), 1, 0, 'R');
    }

    private function numeroND(array $nd): string
    {
        $est = str_pad((string)($nd['establecimiento'] ?? '001'), 3, '0', STR_PAD_LEFT);
        $pto = str_pad((string)($nd['punto_emision']   ?? '001'), 3, '0', STR_PAD_LEFT);
        $sec = str_pad((string)($nd['secuencial']      ?? '1'), 9, '0', STR_PAD_LEFT);
        return "{$est}-{$pto}-{$sec}";
    }
}
