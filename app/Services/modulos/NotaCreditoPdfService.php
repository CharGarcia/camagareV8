<?php
declare(strict_types=1);

namespace App\Services\modulos;

use TCPDF;

/**
 * RIDE de Nota de Crédito.
 *
 * Replica el mismo modelo visual del RIDE de Factura de Venta
 * (App\Services\modulos\FacturaVentaPdfService) adaptado a la información propia
 * de una nota de crédito: documento que se modifica, motivo y totales del SRI.
 */
class NotaCreditoPdfService
{
    use \App\Traits\DisenoDocumentoPdfTrait;

    private TCPDF $pdf;

    private float $marginL  = 10;
    private float $marginR  = 10;
    private float $contentW = 190;

    /** Decimales configurados por la empresa (cantidad y precio unitario). */
    private int $decCantidad = 2;
    private int $decPrecio   = 2;

    private function tipoDiseno(): string
    {
        return 'nota_credito';
    }

    /**
     * @param string $outputDest Destino TCPDF: 'D' descarga, 'I' inline, 'S' string.
     */
    public function generar(array $nc, array $detalles, array $empresa, array $infoAdicional = [], string $outputDest = 'D')
    {
        $this->renderizar($nc, $detalles, $infoAdicional, $empresa);
        $num = $this->numeroNC($nc);
        if ($outputDest === 'S') {
            return $this->pdf->Output('NC_' . $num . '.pdf', 'S');
        }
        $this->pdf->Output('NC_' . $num . '.pdf', $outputDest);
    }

    /** Genera el PDF y lo devuelve como string (para guardado en disco). */
    public function generarBytes(array $nc, array $detalles, array $empresa, array $infoAdicional = []): string
    {
        $this->renderizar($nc, $detalles, $infoAdicional, $empresa);
        return $this->pdf->Output('', 'S');
    }

    private function renderizar(array $nc, array $detalles, array $infoAdicional, array $empresa): void
    {
        // Normalizar a Unicode NFC: texto pegado desde macOS suele llegar en
        // forma descompuesta (letra + marca diacrítica suelta) y la fuente
        // core de TCPDF no tiene glifo para la marca suelta (sale como "?"
        // pegado a la letra, p. ej. "MONSEN?OR"). Ver TextoUnicodeHelper.
        $nc            = \App\Helpers\TextoUnicodeHelper::nfcArray($nc);
        $detalles      = \App\Helpers\TextoUnicodeHelper::nfcArray($detalles);
        $infoAdicional = \App\Helpers\TextoUnicodeHelper::nfcArray($infoAdicional);
        $empresa       = \App\Helpers\TextoUnicodeHelper::nfcArray($empresa);

        // RUC del proveedor del sistema (Res. NAC-DGERCGC26-00000027): ya viene
        // guardado en $infoAdicional desde NotaCreditoService::crear() para los
        // documentos nuevos; no se inyecta aquí para no aplicarlo a los ya emitidos.

        // Diseño elegido por la empresa (Plantillas PDF → Personalizar nota de crédito).
        $this->cargarDiseno((int)($nc['id_empresa'] ?? 0));
        if (!$this->ver('observaciones')) {
            $nc['observaciones'] = '';
        }

        // Decimales configurados por la empresa (igual que en el sistema/UI).
        $this->decCantidad = max(0, (int)($empresa['decimales_cantidad'] ?? 2));
        $this->decPrecio   = max(0, (int)($empresa['decimales_precio']   ?? 2));

        $this->pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $this->pdf->SetCreator('Sistema');
        $this->pdf->SetAuthor($empresa['nombre'] ?? '');
        $this->pdf->SetTitle('Nota de Crédito ' . $this->numeroNC($nc));
        $this->pdf->SetMargins($this->marginL, 5, $this->marginR);
        $this->pdf->SetAutoPageBreak(true, 15);
        $this->pdf->setPrintHeader(false);
        $this->pdf->setPrintFooter(false);
        $this->pdf->AddPage();
        $this->pdf->SetFont($this->fuente, '', 8);

        $y = $this->dibujarEncabezado($empresa, $nc);
        $y = $this->dibujarDatosCliente($nc, $y + 2);
        $y = $this->dibujarDocModificado($nc, $y + 2);
        $y = $this->dibujarDetalle($detalles, $y + 2);
        // Pie: si no cabe entero en esta hoja, pasa completo a la siguiente. Se mide
        // dibujándolo de prueba (PdfBloque::cabe) en vez de con un umbral fijo de Y.
        $yPie = $y + 2;
        if (!\App\Helpers\PdfBloque::cabe($this->pdf, fn() => $this->dibujarPie($nc, $detalles, $infoAdicional, $empresa, $yPie))) {
            $this->pdf->AddPage();
            $yPie = 12;
        }
        // Textos, QR y firmas de la empresa: pasan solos a otra hoja si no caben.
        $this->dibujarExtras($this->dibujarPie($nc, $detalles, $infoAdicional, $empresa, $yPie));
        $this->decorarPaginas();
    }

    // ─── ENCABEZADO ──────────────────────────────────────────────────────────
    private function dibujarEncabezado(array $empresa, array $cabecera): float
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL;

        $izqW = 85;
        $derW = $this->contentW - $izqW - 2; // 103mm
        $derX = $mL + $izqW + 2;

        $yTop = 8;
        $yLogo = $yTop;

        $boxHeight = 73.5;
        $logoAreaHeight = $boxHeight * $this->parteLogo();

        // Logo (misma resolución de rutas que la factura)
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
        // El modelo moderno usa líneas gris claro; el resto, negras.
        $linea = $this->config['modelo'] === 'moderno' ? 185 : 0;
        $pdf->SetDrawColor($linea, $linea, $linea);

        if ($logoPath) {
            $pdf->Image($logoPath, $mL + 2, $yLogo + 2, $izqW - 4, $logoAreaHeight - 4, '', '', '', false, 300, '', false, false, 0, $this->ajusteLogo());
        } else {
            $pdf->SetFont($this->fuente, 'B', 18);
            $pdf->SetTextColor(160, 160, 160);
            $pdf->SetXY($mL + 2, $yLogo + ($logoAreaHeight / 2) - 5);
            $pdf->Cell($izqW - 4, 15, 'SIN LOGO', 0, 1, 'C');
            $pdf->SetTextColor(0, 0, 0);
        }

        $yTopIzqBox = $yLogo + $logoAreaHeight;

        // ── Caja izquierda (datos del emisor) ────────────────────────────────
        $yIzq = $yTopIzqBox + 3;

        $nomComercial = trim($empresa['nombre_comercial'] ?? '');
        $nomRazon     = trim($empresa['nombre'] ?? '');
        if ($nomComercial) {
            $pdf->SetFont($this->fuente, 'B', 9);
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->MultiCell($izqW - 4, 5, $nomComercial, 0, 'L', false, 1);
            $yIzq = $pdf->GetY();
        }
        if ($nomRazon && $nomRazon !== $nomComercial) {
            $pdf->SetFont($this->fuente, '', 8);
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->MultiCell($izqW - 4, 4.5, $nomRazon, 0, 'L', false, 1);
            $yIzq = $pdf->GetY();
        }

        $dirMat = trim($empresa['direccion_matriz'] ?? $empresa['direccion'] ?? '');
        if ($dirMat) {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont($this->fuente, 'B', 7);
            $pdf->Cell(22, 4, 'Dirección Matriz:', 0, 0, 'L');
            $pdf->SetFont($this->fuente, '', 7);
            $pdf->MultiCell($izqW - 26, 4, $dirMat, 0, 'L', false, 1);
            $yIzq = $pdf->GetY();
        }

        $dirSuc = trim($empresa['direccion_establecimiento'] ?? $empresa['direccion_sucursal'] ?? '');
        if (empty($dirSuc)) $dirSuc = trim($cabecera['direccion_establecimiento'] ?? '');
        if (empty($dirSuc)) $dirSuc = trim($empresa['direccion'] ?? '');
        if ($dirSuc) {
            $yBefore = $pdf->GetY();
            $pdf->SetXY($mL + 2, $yBefore);
            $pdf->SetFont($this->fuente, 'B', 7);
            $pdf->MultiCell(20, 3.5, "Dirección\nSucursal:", 0, 'L', false, 1);
            $yAfterLabel = $pdf->GetY();

            $pdf->SetXY($mL + 22, $yBefore);
            $pdf->SetFont($this->fuente, '', 7);
            $pdf->MultiCell($izqW - 24, 3.5, $dirSuc, 0, 'L', false, 1);
            $yAfterValue = $pdf->GetY();
            $yIzq = max($yAfterLabel, $yAfterValue);
        }

        // Correo de la empresa (solo si existe), debajo de Dirección Sucursal
        $correoEmp = trim((string)($empresa['mail'] ?? $empresa['email'] ?? $empresa['correo'] ?? ''));
        if ($correoEmp !== '' && $this->ver('empresa_correo')) {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont($this->fuente, 'B', 7);
            $pdf->MultiCell(20, 3.5, "Correo:", 0, 'L', false, 1);
            $yLbl = $pdf->GetY();
            $pdf->SetXY($mL + 22, $yIzq);
            $pdf->SetFont($this->fuente, '', 7);
            $pdf->MultiCell($izqW - 24, 3.5, $correoEmp, 0, 'L', false, 1);
            $yIzq = max($yLbl, $pdf->GetY());
        }

        // Teléfono de la empresa (solo si existe)
        $telEmp = trim((string)($empresa['telefono'] ?? ''));
        if ($telEmp !== '' && $this->ver('empresa_telefono')) {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont($this->fuente, 'B', 7);
            $pdf->MultiCell(20, 3.5, "Teléfono:", 0, 'L', false, 1);
            $yLbl = $pdf->GetY();
            $pdf->SetXY($mL + 22, $yIzq);
            $pdf->SetFont($this->fuente, '', 7);
            $pdf->MultiCell($izqW - 24, 3.5, $telEmp, 0, 'L', false, 1);
            $yIzq = max($yLbl, $pdf->GetY());
        }

        $resCont = trim($empresa['resolucion_contribuyente'] ?? '');
        if ($resCont) {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont($this->fuente, '', 7.5);
            $pdf->Cell(30, 4.5, 'Contribuyente Especial', 0, 0, 'L');
            $pdf->SetFont($this->fuente, 'B', 7.5);
            $pdf->Cell($izqW - 32, 4.5, $resCont, 0, 1, 'L');
            $yIzq = $pdf->GetY();
        }

        $oblStr  = strtoupper(trim((string)($empresa['obligado_contabilidad'] ?? 'NO')));
        $oblabel = ($oblStr === 'SI' || $oblStr === '1' || $oblStr === 'TRUE') ? 'SI' : 'NO';
        $pdf->SetXY($mL + 2, $yIzq);
        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->Cell(55, 4.5, 'OBLIGADO A LLEVAR CONTABILIDAD', 0, 0, 'L');
        $pdf->SetFont($this->fuente, 'B', 7.5);
        $pdf->Cell($izqW - 57, 4.5, $oblabel, 0, 1, 'L');
        $yIzq = $pdf->GetY() + 1;

        $agenteRet = trim((string)($empresa['agente_retencion'] ?? ''));
        if ($agenteRet !== '' && $agenteRet !== '0' && strtoupper($agenteRet) !== 'NO' && strtoupper($agenteRet) !== 'N/A') {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont($this->fuente, '', 7.5);
            $pdf->Cell(55, 4.5, 'Agente de Retención Resolución No.', 0, 0, 'L');
            $pdf->SetFont($this->fuente, 'B', 7.5);
            $pdf->Cell($izqW - 57, 4.5, $agenteRet, 0, 1, 'L');
            $yIzq = $pdf->GetY() + 1;
        }

        // Régimen RIMPE (solo emprendedor / negocio popular; el general no se muestra)
        $rimpe = \App\Helpers\SriEmisorHelper::regimenRimpeLeyenda($empresa);
        if ($rimpe) {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont($this->fuente, 'B', 7.5);
            $pdf->MultiCell($izqW - 4, 4.5, $rimpe, 0, 'L', false, 1);
            $yIzq = $pdf->GetY() + 1;
        }

        $yIzq += 2;

        // ── Caja derecha (datos del comprobante) ─────────────────────────────
        $yDer = $yTop;

        $pdf->SetFont($this->fuente, '', 8);
        $pdf->SetXY($derX + 2, $yDer + 2);
        $pdf->Cell(14, 5, 'R.U.C.:', 0, 0, 'L');
        $pdf->SetFont($this->fuente, 'B', 8);
        $pdf->Cell($derW - 16, 5, $empresa['ruc'] ?? '', 0, 1, 'L');
        $yDer += 8;

        // NOTA DE CRÉDITO (título)
        $pdf->SetFont($this->fuente, 'B', 13);
        $pdf->SetXY($derX + 2, $yDer);
        if ($this->acento !== null && !$this->acentoClaro()) {
            $pdf->SetTextColor(...$this->acento);
        }
        $pdf->Cell($derW - 4, 7, 'NOTA DE CRÉDITO', 0, 1, 'L');
        $this->textoNormal();
        $yDer += 7;

        $pdf->SetFont($this->fuente, '', 8);
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->Cell(7, 5, 'No.', 0, 0, 'L');
        $pdf->Cell($derW - 9, 5, $this->numeroNC($cabecera), 0, 1, 'L');
        $yDer += 6;

        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->Cell($derW - 4, 4.5, 'NÚMERO DE AUTORIZACIÓN', 0, 1, 'L');
        $yDer += 5;

        $claveAcceso = trim($cabecera['clave_acceso'] ?? '');
        if ($claveAcceso) {
            $pdf->SetFont($this->fuente, '', 7);
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->MultiCell($derW - 4, 4, $claveAcceso, 0, 'L', false, 1);
            $yDer = $pdf->GetY() + 1;
        }

        if (!empty($cabecera['fecha_autorizacion'])) {
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->SetFont($this->fuente, '', 7.5);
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
        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->Cell(22, 4.5, 'AMBIENTE:', 0, 0, 'L');
        $pdf->SetFont($this->fuente, 'B', 7.5);
        $pdf->Cell($derW - 24, 4.5, $ambiente, 0, 1, 'L');
        $yDer += 4.5;

        $emisionCode = (string)($cabecera['tipo_emision'] ?? $empresa['tipo_emision'] ?? '1');
        $tipoEmision = ($emisionCode === '2') ? 'INDISPONIBILIDAD' : 'NORMAL';
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->Cell(22, 4.5, 'EMISIÓN:', 0, 0, 'L');
        $pdf->SetFont($this->fuente, 'B', 7.5);
        $pdf->Cell($derW - 24, 4.5, $tipoEmision, 0, 1, 'L');
        $yDer += 5;

        $pdf->SetFont($this->fuente, '', 7.5);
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
            $pdf->SetFont($this->fuente, '', 5.5);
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

        // Fila 1: Razón Social / Nombres y Apellidos
        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->SetXY($mL + 2, $yBox + 1.5);
        $pdf->Cell(48, $lh, 'Razón Social / Nombres y Apellidos:', 0, 0, 'L');
        $pdf->SetFont($this->fuente, 'B', 7.5);
        $pdf->Cell($cW - 50, $lh, $cab['cliente_nombre'] ?? '', 0, 1, 'L');
        $yBox += $lh + 1;

        // Fila 2: Identificación | Fecha emisión
        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->SetXY($mL + 2, $yBox + 1);
        $pdf->Cell(20, $lh, 'Identificación:', 0, 0, 'L');
        $pdf->SetFont($this->fuente, 'B', 7.5);
        $pdf->Cell(60, $lh, $cab['cliente_ruc'] ?? '', 0, 0, 'L');

        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->Cell(22, $lh, 'Fecha emisión:', 0, 0, 'L');
        $pdf->SetFont($this->fuente, 'B', 7.5);
        $pdf->Cell($cW - 104, $lh, $fecha, 0, 1, 'L');
        $yBox += $lh + 1;

        // Fila 3: Dirección
        // Se envuelve con MultiCell (una dirección larga no debe salirse de la
        // caja) y el recuadro crece según lo que ocupe.
        $pdf->SetFont($this->fuente, '', 7.5);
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
    // Bloque obligatorio del RIDE de NC: comprobante modificado y motivo.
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

        // Fila 1: Comprobante que se modifica | Número | Fecha emisión
        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->SetXY($mL + 2, $yBox + 1.5);
        $pdf->Cell(45, $lh, 'Comprobante que se modifica:', 0, 0, 'L');
        $pdf->SetFont($this->fuente, 'B', 7.5);
        $pdf->Cell(20, $lh, 'FACTURA', 0, 0, 'L');

        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->Cell(14, $lh, 'No.:', 0, 0, 'L');
        $pdf->SetFont($this->fuente, 'B', 7.5);
        $pdf->Cell(45, $lh, $cab['num_doc_modificado'] ?? '', 0, 0, 'L');

        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->Cell(22, $lh, 'Fecha emisión:', 0, 0, 'L');
        $pdf->SetFont($this->fuente, 'B', 7.5);
        $pdf->Cell($cW - 148, $lh, $fechaSust, 0, 1, 'L');
        $yBox += $lh + 1;

        // Fila 2: Razón de la modificación (motivo)
        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->SetXY($mL + 2, $yBox + 1);
        $pdf->Cell(45, $lh, 'Razón de la modificación:', 0, 0, 'L');
        $pdf->SetFont($this->fuente, 'B', 7.5);
        $pdf->MultiCell($cW - 49, $lh, $cab['motivo'] ?? '', 0, 'L', false, 1);
        $yBox = max($pdf->GetY(), $yBox + $lh) + 1;

        $pdf->Rect($mL, $y, $cW, $yBox - $y, 'D');
        return $yBox;
    }

    // ─── DETALLE ─────────────────────────────────────────────────────────────
    // Columnas RIDE de NC: Cod.Principal | Cod.Auxiliar | Cantidad | Descripción |
    // Detalle Adicional | Precio Unitario | Descuento | Precio Total
    private function dibujarDetalle(array $detalles, float $y): float
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL;
        $cW  = $this->contentW;

        // Mismo diseño que la tabla de ítems de la factura de venta
        // (FacturaVentaPdfService::dibujarDetalle). Descripción absorbe el sobrante.
        $cols = [
            ['key' => 'codp', 'titulo' => "Cod.\nPrincipal",    'w' => 20.0, 'align' => 'L'],
            ['key' => 'coda', 'titulo' => "Cod.\nAuxiliar",     'w' => 18.0, 'align' => 'L'],
            ['key' => 'cant', 'titulo' => "Cantidad",           'w' => 16.0, 'align' => 'R'],
            ['key' => 'desc', 'titulo' => "Descripción",        'w' => 50.0, 'align' => 'L'],
            ['key' => 'deta', 'titulo' => "Detalle\nAdicional", 'w' => 28.0, 'align' => 'L'],
            ['key' => 'pu',   'titulo' => "Precio\nUnitario",   'w' => 22.0, 'align' => 'R'],
            ['key' => 'dcto', 'titulo' => "Descuento",          'w' => 18.0, 'align' => 'R'],
            ['key' => 'ptot', 'titulo' => "Precio\nTotal",      'w' => 18.0, 'align' => 'R'],
        ];

        // Ocultar "Cód. Auxiliar" y "Detalle Adicional" si ningún ítem los trae.
        // Su ancho lo reabsorbe la Descripción en el ajuste de abajo.
        $hayCodAux  = false;
        $hayDetalle = false;
        foreach ($detalles as $d) {
            if (trim((string)($d['codigo_auxiliar'] ?? '')) !== '') { $hayCodAux = true; }
            if (trim((string)($d['info_adicional'] ?? ($d['detalle_adicional'] ?? ''))) !== '') { $hayDetalle = true; }
        }
        if (!$hayCodAux) {
            $cols = array_values(array_filter($cols, fn($c) => $c['key'] !== 'coda'));
        }
        if (!$hayDetalle) {
            $cols = array_values(array_filter($cols, fn($c) => $c['key'] !== 'deta'));
        }

        // Columnas elegidas por la empresa: visibles, orden y títulos.
        $cols = $this->columnasElegidas($cols, $detalles);

        // Ancho de las columnas de código según su contenido real (TCPDF no recorta
        // el texto de Cell()), acotado entre el ancho base y un máximo.
        $pdf->SetFont($this->fuente, '', $this->fCuerpo);
        $campoCod = ['codp' => 'codigo_principal', 'coda' => 'codigo_auxiliar'];
        $maxCod   = ['codp' => 42.0,               'coda' => 26.0];
        $minCod   = [];
        foreach ($cols as &$c) {
            if (!isset($campoCod[$c['key']])) { continue; }
            $minCod[$c['key']] = (float)$c['w'];
            $wTexto = 0.0;
            foreach ($detalles as $d) {
                $txt = trim((string)($d[$campoCod[$c['key']]] ?? ''));
                if ($txt !== '') { $wTexto = max($wTexto, $pdf->GetStringWidth($txt)); }
            }
            // +2mm = padding izquierdo/derecho de la celda.
            $c['w'] = round(max((float)$c['w'], min($maxCod[$c['key']], $wTexto + 2.0)), 1);
        }
        unset($c);

        // Mismo criterio para las columnas NUMÉRICAS (igual que la factura): una
        // cantidad o un valor grande no cabía en el ancho fijo. Se mide el texto ya
        // formateado, tal como se imprime.
        $fmtNum = [
            'cant' => fn($d) => number_format((float)($d['cantidad'] ?? 0), $this->decCantidad),
            'pu'   => fn($d) => number_format((float)($d['precio_unitario'] ?? 0), $this->decPrecio),
            'dcto' => fn($d) => number_format((float)($d['descuento'] ?? 0), 2),
            'ptot' => fn($d) => number_format((float)($d['precio_total_sin_impuesto'] ?? 0), 2),
        ];
        $maxNum = ['cant' => 30.0, 'pu' => 32.0, 'dcto' => 26.0, 'ptot' => 30.0];
        foreach ($cols as &$c) {
            if (!isset($fmtNum[$c['key']])) { continue; }
            $minCod[$c['key']] = (float)$c['w'];
            $wTexto = 0.0;
            foreach ($detalles as $d) {
                $wTexto = max($wTexto, $pdf->GetStringWidth($fmtNum[$c['key']]($d)));
            }
            $c['w'] = round(max((float)$c['w'], min($maxNum[$c['key']], $wTexto + 2.0)), 1);
        }
        unset($c);

        // Piso de la Descripción: si los códigos o las cifras se llevaron demasiado
        // ancho, se les devuelve el exceso (primero al auxiliar, que es el
        // prescindible; las cifras al final).
        $minDesc  = 28.0;
        $wDescRes = $cW - array_sum(array_map(
            fn($c) => $c['key'] === 'desc' ? 0.0 : (float)$c['w'],
            $cols
        ));
        if ($wDescRes < $minDesc) {
            $porRecortar = $minDesc - $wDescRes;
            foreach (['coda', 'codp', 'dcto', 'pu', 'ptot', 'cant'] as $k) {
                if ($porRecortar <= 0.01) { break; }
                foreach ($cols as &$c) {
                    if ($c['key'] !== $k) { continue; }
                    $quita = min($porRecortar, max(0.0, (float)$c['w'] - ($minCod[$k] ?? 0.0)));
                    $c['w'] -= $quita;
                    $porRecortar -= $quita;
                }
                unset($c);
            }
        }

        // Ajustar Descripción para que la suma sea exactamente contentW
        $sumaW = array_sum(array_column($cols, 'w'));
        if (abs($sumaW - $cW) > 0.01) {
            foreach ($cols as &$c) {
                if ($c['key'] === 'desc') { $c['w'] += ($cW - $sumaW); break; }
            }
            unset($c);
        }

        // Encabezado (2 líneas). Se encapsula porque hay que repetirlo al inicio
        // de cada página cuando el detalle no cabe en una sola.
        $hdrH = $this->altoCabTabla;
        $dibujarCabeceraTabla = function (float $yEnc) use ($pdf, $cols, $mL, $hdrH): float {
            $pdf->SetFont($this->fuente, 'B', $this->fTitulo);
            $this->rellenoTitulo();
            $pdf->SetXY($mL, $yEnc);
            foreach ($cols as $col) {
                $pdf->MultiCell($col['w'], $hdrH, $col['titulo'], $this->borde, 'C', true, 0, '', '', true, 0, false, true, $hdrH, 'M', $col['propio'] ?? false);
            }
            $pdf->Ln();
            return $yEnc + $hdrH;
        };

        $y = $dibujarCabeceraTabla($y);
        $limiteY = $pdf->getPageHeight() - $pdf->getBreakMargin();

        // Anchos reales de las columnas multilínea, por key y no por índice: la
        // posición de 'desc'/'deta' cambia al ocultar columnas. (Antes se leían
        // $cols[3]/$cols[4]; sin "Cód. Auxiliar" esos índices apuntaban a columnas
        // angostas y la fila se calculaba mucho más alta de lo necesario.)
        $wDesc = 0.0;
        $wDeta = 0.0;
        foreach ($cols as $c) {
            if ($c['key'] === 'desc') $wDesc = (float)$c['w'];
            if ($c['key'] === 'deta') $wDeta = (float)$c['w'];
        }

        // Filas
        $pdf->SetFont($this->fuente, '', $this->fCuerpo);
        $altColor = false;
        foreach ($detalles as $d) {
            $bg = $altColor ? [250, 250, 250] : [255, 255, 255];
            $altColor = !$altColor;
            $this->textoNormal();
            $pdf->SetFillColor($bg[0], $bg[1], $bg[2]);

            $pu   = (float)($d['precio_unitario'] ?? 0);
            $dcto = (float)($d['descuento'] ?? 0);
            $ptot = (float)($d['precio_total_sin_impuesto'] ?? 0);

            $vals = [
                'codp' => $d['codigo_principal'] ?? '',
                'coda' => $d['codigo_auxiliar']  ?? '',
                'cant' => number_format((float)($d['cantidad'] ?? 0), $this->decCantidad),
                'desc' => $d['descripcion'] ?? '',
                'deta' => $d['info_adicional'] ?? ($d['detalle_adicional'] ?? ''),
                'pu'   => number_format($pu, $this->decPrecio),
                'dcto' => number_format($dcto, 2),
                'ptot' => number_format($ptot, 2),
            ];

            $nDesc = $wDesc > 0 ? max(1, $pdf->getNumLines($vals['desc'], $wDesc)) : 1;
            $nDeta = $wDeta > 0 ? max(1, $pdf->getNumLines($vals['deta'], $wDeta)) : 1;
            $ch    = max($this->altoMin, max($nDesc, $nDeta) * $this->lCuerpo);

            $xCur = $mL;
            $yRow = $pdf->GetY();

            // Salto de página CONTROLADO. Sin esto, al pasarse del alto útil cada
            // SetXY() con una Y fuera de página dispara el salto automático de
            // TCPDF, y como aquí se hace un SetXY por COLUMNA, un documento largo
            // genera una página casi vacía por celda.
            if ($yRow + $ch > $limiteY) {
                $pdf->AddPage();
                $yRow = $dibujarCabeceraTabla($pdf->GetY());
                $pdf->SetFont($this->fuente, '', $this->fCuerpo);
                $this->textoNormal();
            $pdf->SetFillColor($bg[0], $bg[1], $bg[2]);
            }

            foreach ($cols as $col) {
                $val = $vals[$col['key']];
                $pdf->SetXY($xCur, $yRow);
                if ($col['key'] === 'desc' || $col['key'] === 'deta') {
                    $pdf->MultiCell($col['w'], $ch, $val, $this->borde, $col['align'], true, 0, '', '', true, 0, false, true, 0, 'M');
                } elseif ($col['key'] === 'codp' || $col['key'] === 'coda') {
                    // stretch = 1: un código que no quepa ni con el ancho máximo se
                    // condensa dentro de su celda en vez de desbordarse.
                    $pdf->Cell($col['w'], $ch, $val, $this->borde, 0, $col['align'], true, '', 1);
                } else {
                    // stretch = 1 también en las cifras: si no caben ni con el ancho
                    // ampliado, se condensan dentro de su celda.
                    $pdf->Cell($col['w'], $ch, $val, $this->borde, 0, $col['align'], true, '', 1);
                }
                $xCur += $col['w'];
            }
            $pdf->SetXY($mL, $yRow + $ch);
        }

        return $pdf->GetY();
    }

    // ─── PIE ─────────────────────────────────────────────────────────────────
    // Izquierda: Información Adicional + Observaciones
    // Derecha:   tabla de totales SRI (misma lógica que la factura)
    private function dibujarPie(array $cab, array $detalles, array $infoAdicional, array $empresa, float $y): float
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL;
        $cW  = $this->contentW;

        // Agrupación de bases e IVA por codigo_porcentaje (igual que el RIDE de factura)
        $subtotMap = []; $ivaMap = []; $tarifaMap = [];
        $totalIce  = 0.0; $totalDcto = 0.0; $noObjIva = 0.0; $exentoIva = 0.0;

        foreach ($detalles as $d) {
            $totalDcto += (float)($d['descuento'] ?? 0);
            $tieneImp = false;
            foreach ($d['impuestos'] ?? [] as $imp) {
                $cod  = (string)($imp['codigo_impuesto'] ?? '');
                $tar  = (float)($imp['tarifa'] ?? 0);
                $val  = (float)($imp['valor'] ?? 0);
                $base = (float)($imp['base_imponible'] ?? $d['precio_total_sin_impuesto'] ?? 0);

                if ($cod === '2') { // IVA
                    $codPct = $tar > 0
                        ? \App\Helpers\SriIvaHelper::codigoPorcentaje($tar)
                        : (string)($imp['codigo_porcentaje'] ?? '0');

                    if ($codPct === '6') {
                        $noObjIva += $base;
                    } elseif ($codPct === '7') {
                        $exentoIva += $base;
                    } else {
                        $subtotMap[$codPct] = ($subtotMap[$codPct] ?? 0.0) + $base;
                        $ivaMap[$codPct]    = ($ivaMap[$codPct]    ?? 0.0) + $val;
                        $tarifaMap[$codPct] = $tar;
                    }
                    $tieneImp = true;
                } elseif ($cod === '3') { // ICE
                    $totalIce += $val;
                }
            }
            if (!$tieneImp) {
                $subtotMap['0'] = ($subtotMap['0'] ?? 0.0) + (float)($d['precio_total_sin_impuesto'] ?? 0);
                $ivaMap['0']    = ($ivaMap['0'] ?? 0.0);
                $tarifaMap['0'] = 0.0;
            }
        }
        ksort($subtotMap);
        ksort($ivaMap);

        $totalIva = array_sum($ivaMap);

        // Totales de cabecera (los que van al XML autorizado); respaldo desde detalles.
        $subtotalSinImp = isset($cab['total_sin_impuestos'])
            ? (float)$cab['total_sin_impuestos']
            : array_sum($subtotMap) + $noObjIva + $exentoIva;
        if (isset($cab['total_descuento'])) {
            $totalDcto = (float)$cab['total_descuento'];
        }
        $total = isset($cab['importe_total'])
            ? (float)$cab['importe_total']
            : $subtotalSinImp + $totalIva + $totalIce;

        // Reconciliar el IVA mostrado con el total del comprobante (misma lógica que el XML de la
        // NC y que el PDF de factura): el importe_total es la fuente de verdad; si el IVA se calculó
        // sobre el subtotal por tarifa puede diferir ±1 centavo del sumado por línea. Se absorbe el
        // desfase en el grupo de mayor IVA para que SUBTOTAL + IVA (+ ICE) cuadre con VALOR TOTAL.
        // La NC no lleva propina.
        if (isset($cab['importe_total']) && !empty($ivaMap)) {
            $ivaObjetivo = round($total - $subtotalSinImp - $totalIce, 2);
            $desfase     = round($ivaObjetivo - array_sum($ivaMap), 2);
            if (abs($desfase) >= 0.01 && abs($desfase) <= 0.05) {
                $kMax = null; $vMax = -INF;
                foreach ($ivaMap as $k => $v) {
                    if ($v > $vMax) { $vMax = $v; $kMax = $k; }
                }
                if ($kMax !== null) {
                    $ivaMap[$kMax] = round($ivaMap[$kMax] + $desfase, 2);
                }
            }
        }
        $totalIva = array_sum($ivaMap);

        // El salto de página del pie lo decide renderizar() midiendo su alto real
        // (PdfBloque::cabe). Antes había aquí un umbral fijo que mandaba el pie
        // a una hoja nueva aunque cupiera en la actual.

        $totW = 72;
        $izqW = $cW - $totW - 2;
        $totX = $mL + $izqW + 2;
        $lh   = $this->altoLinea;
        $lblW = 54;
        $valW = $totW - $lblW;

        // ── Columna derecha: totales ─────────────────────────────────────────
        $yTot   = $y;
        $pagina = $pdf->getPage();
        $ceros  = $this->ver('totales_cero');
        $pdf->SetLineWidth(0.3);

        foreach ($subtotMap as $codPct => $base) {
            $tarPct   = $tarifaMap[$codPct] ?? 0.0;
            $tarLabel = $tarPct == (int)$tarPct ? (string)(int)$tarPct : number_format($tarPct, 2);
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, "SUBTOTAL {$tarLabel}%", $base);
            $yTot += $lh;
        }
        if ($ceros || abs($noObjIva) >= 0.005) {
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'SUBTOTAL NO OBJETO DE IVA', $noObjIva);
            $yTot += $lh;
        }
        if ($ceros || abs($exentoIva) >= 0.005) {
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'SUBTOTAL EXENTO DE IVA', $exentoIva);
            $yTot += $lh;
        }
        $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'SUBTOTAL SIN IMPUESTOS', $subtotalSinImp);
        $yTot += $lh;
        $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'TOTAL DESCUENTO', $totalDcto);
        $yTot += $lh;
        if ($ceros || abs($totalIce) >= 0.005) {
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'ICE', $totalIce);
            $yTot += $lh;
        }

        foreach ($ivaMap as $codPct => $ivaVal) {
            $tarPct   = $tarifaMap[$codPct] ?? 0.0;
            $tarLabel = $tarPct == (int)$tarPct ? (string)(int)$tarPct : number_format($tarPct, 2);
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, "IVA {$tarLabel}%", $ivaVal);
            $yTot += $lh;
        }

        // VALOR TOTAL (negrita, fondo)
        $pdf->SetFont($this->fuente, 'B', 8);
        $this->rellenoTotal();
        $pdf->SetXY($totX, $yTot);
        $pdf->Cell($lblW, $lh, 'VALOR TOTAL', $this->borde, 0, 'L', true);
        $pdf->Cell($valW, $lh, number_format($total, 2), $this->borde, 1, 'R', true);
        $this->textoNormal();
        $yTot += $lh;

        // ── Columna izquierda: Información Adicional + Observaciones ──────────
        $yIzq = $y;

        if (!empty($infoAdicional)) {
            $pdf->SetFont($this->fuente, 'B', 7.5);
            $this->rellenoTitulo();
            $pdf->SetXY($mL, $yIzq);
            $pdf->Cell($izqW, $lh, 'Información Adicional', $this->borde, 1, 'C', true);
            $yIzq += $lh;

            $etiqW = 40;
            $valIW = $izqW - $etiqW;
            $this->rellenoBlanco();
            foreach ($infoAdicional as $info) {
                $pdf->SetXY($mL, $yIzq);
                $pdf->SetFont($this->fuente, 'B', 7);
                $pdf->Cell($etiqW, $lh, $info['nombre'] ?? '', $this->borde, 0, 'L');
                $pdf->SetFont($this->fuente, '', 7);
                $pdf->MultiCell($valIW, $lh, $info['valor'] ?? '', $this->borde, 'L', false, 1);
                $yIzq = $pdf->GetY();
            }
        }

        if (!empty($cab['observaciones'])) {
            $yIzq += 1;
            $pdf->SetFont($this->fuente, 'B', 7.5);
            $this->rellenoTitulo();
            $pdf->SetXY($mL, $yIzq);
            $pdf->Cell($izqW, $lh, 'Observaciones', $this->borde, 1, 'C', true);
            $yIzq += $lh;
            $pdf->SetFont($this->fuente, '', 7);
            $this->rellenoBlanco();
            $pdf->SetXY($mL, $yIzq);
            $pdf->MultiCell($izqW, 4.5, $cab['observaciones'], $this->borde, 'L', false, 1);
            $yIzq = $pdf->GetY();
        }

        // Hasta dónde llegó el pie; si lo de la izquierda pasó de hoja, manda ese lado.
        return $pdf->getPage() > $pagina ? $yIzq : max($yIzq, $yTot);
    }

    // ─── HELPERS ─────────────────────────────────────────────────────────────
    private function filaTotales(
        TCPDF $pdf, float $x, float $y,
        float $lblW, float $valW, float $h,
        string $lbl, float $val
    ): void {
        $pdf->SetFont($this->fuente, '', 7);
        $this->rellenoBlanco();
        $pdf->SetXY($x, $y);
        $pdf->Cell($lblW, $h, $lbl, $this->borde, 0, 'L');
        $pdf->Cell($valW, $h, number_format($val, 2), $this->borde, 0, 'R');
    }

    private function numeroNC(array $nc): string
    {
        $est = str_pad((string)($nc['establecimiento'] ?? '001'), 3, '0', STR_PAD_LEFT);
        $pto = str_pad((string)($nc['punto_emision']   ?? '001'), 3, '0', STR_PAD_LEFT);
        $sec = str_pad((string)($nc['secuencial']      ?? '1'), 9, '0', STR_PAD_LEFT);
        return "{$est}-{$pto}-{$sec}";
    }
}
