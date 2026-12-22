<?php
declare(strict_types=1);

namespace App\Services\modulos;

use TCPDF;

class FacturaVentaPdfService
{
    use \App\Traits\DisenoDocumentoPdfTrait;

    private TCPDF $pdf;

    private float $marginL  = 10;
    private float $marginR  = 10;
    private float $pageW    = 210;
    private float $contentW = 190;

    /** Decimales configurados por la empresa (cantidad y precio unitario). */
    private int $decCantidad = 2;
    private int $decPrecio   = 2;

    private function tipoDiseno(): string
    {
        return 'factura_venta';
    }

    public function generar(array $cabecera, array $detalles, array $pagos, array $infoAdicional, array $empresa, string $outputDest = 'D')
    {
        $this->renderizar($cabecera, $detalles, $pagos, $infoAdicional, $empresa);
        $num = ($cabecera['establecimiento'] ?? '') . '-' . ($cabecera['punto_emision'] ?? '') . '-' . ($cabecera['secuencial'] ?? '');
        if ($outputDest === 'S') {
            return $this->pdf->Output('Factura_' . $num . '.pdf', 'S');
        }
        $this->pdf->Output('Factura_' . $num . '.pdf', $outputDest);
    }

    /** Genera el PDF y lo devuelve como string (para guardado en disco). */
    public function generarBytes(array $cabecera, array $detalles, array $pagos, array $infoAdicional, array $empresa): string
    {
        $this->renderizar($cabecera, $detalles, $pagos, $infoAdicional, $empresa);
        return $this->pdf->Output('', 'S');
    }

    private function renderizar(array $cabecera, array $detalles, array $pagos, array $infoAdicional, array $empresa): void
    {
        // Normalizar a Unicode NFC: texto pegado desde macOS suele llegar en
        // forma descompuesta (letra + marca diacrítica suelta) y la fuente
        // core de TCPDF no tiene glifo para la marca suelta (sale como "?"
        // pegado a la letra, p. ej. "MONSEN?OR"). Ver TextoUnicodeHelper.
        $cabecera      = \App\Helpers\TextoUnicodeHelper::nfcArray($cabecera);
        $detalles      = \App\Helpers\TextoUnicodeHelper::nfcArray($detalles);
        $pagos         = \App\Helpers\TextoUnicodeHelper::nfcArray($pagos);
        $infoAdicional = \App\Helpers\TextoUnicodeHelper::nfcArray($infoAdicional);
        $empresa       = \App\Helpers\TextoUnicodeHelper::nfcArray($empresa);

        // RUC del proveedor del sistema (Res. NAC-DGERCGC26-00000027): ya viene
        // guardado en $infoAdicional desde FacturaVentaService::crear() para los
        // documentos nuevos; no se inyecta aquí para no aplicarlo a los ya emitidos.

        // Decimales configurados por la empresa (igual que en el sistema/UI),
        // acotados a 0..6 igual que el XML para que ambos impriman lo mismo.
        $this->decCantidad = max(0, min(6, (int)($empresa['decimales_cantidad'] ?? 2)));
        $this->decPrecio   = max(0, min(6, (int)($empresa['decimales_precio']   ?? 2)));

        // Agrupación y etiquetas de ítems configuradas por la empresa. Mismo
        // servicio que usa XmlFacturaVentaService: PDF y XML no pueden divergir.
        $detalles = (new FacturaItemsPresentacionService())->preparar($detalles, $empresa);

        // Vendedor y Cajero: se derivan de la CABECERA si no vienen guardados
        // como fila de información adicional (ver conCamposDeCabecera).
        $infoAdicional = $this->conCamposDeCabecera($infoAdicional, $cabecera, $empresa);

        // Diseño elegido por la empresa (Plantillas PDF → Personalizar factura). Se toma
        // de la cabecera: $empresa['id'] llega con el id del ESTABLECIMIENTO.
        $this->cargarDiseno((int)($cabecera['id_empresa'] ?? 0));
        if (!$this->ver('observaciones')) {
            $cabecera['observaciones'] = '';
        }
        if (!$this->ver('leyenda')) {
            $empresa['leyenda_pdf_titulo'] = $empresa['leyenda_pdf_mensaje'] = '';
        }
        $infoAdicional = $this->infoVisible($infoAdicional);

        $hoja           = $this->hoja();
        $this->pageW    = $hoja['ancho'];
        $this->contentW = $this->pageW - $this->marginL - $this->marginR;
        $this->pdf = new TCPDF($hoja['orientacion'], 'mm', $hoja['formato'], true, 'UTF-8', false);
        $this->pdf->SetCreator('Sistema');
        $this->pdf->SetAuthor($empresa['nombre'] ?? '');
        $this->pdf->SetTitle('Factura ' . $this->numeroFactura($cabecera));
        $this->pdf->SetMargins($this->marginL, 5, $this->marginR);
        // Margen inferior de 8 mm: el contenido llega hasta y = 289 mm. Todos los
        // saltos de página (detalle, pie, leyenda) se calculan con getBreakMargin().
        $this->pdf->SetAutoPageBreak(true, 8);
        $this->pdf->setPrintHeader(false);
        $this->pdf->setPrintFooter(false);
        $this->pdf->AddPage();
        $this->pdf->SetFont($this->fuente, '', 8);

        $y = $this->dibujarEncabezado($empresa, $cabecera);
        $y = $this->dibujarDatosCliente($cabecera, $y + 2);
        $y = $this->dibujarDetalle($detalles, $y + 2);
        $this->dibujarPie($cabecera, $detalles, $pagos, $infoAdicional, $empresa, $y + 2);
        $this->decorarPaginas();
    }

    // ─── ENCABEZADO ──────────────────────────────────────────────────────────
    private function dibujarEncabezado(array $empresa, array $cabecera): float
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL; // de la caja de la empresa (y el logo)

        // Dimensiones de las dos cajas
        $izqW = \App\Helpers\PersonalizacionDocumento::ANCHOS_ENCABEZADO[$this->config['ancho_encabezado']]['mm']
            + ($this->contentW - 190) * 0.45; // en hojas más anchas crecen las dos
        $derW = $this->contentW - $izqW - 2; // 103mm en A4
        $derX = $mL + $izqW + 2;
        if ($this->config['lado_empresa'] === 'R') {
            $derX = $this->marginL;
            $mL   = $derX + $derW + 2;
        }

        $yTop = 8;
        $yLogo = $yTop;
        
        $boxHeight = 73.5;
        // Asignamos 40% para el logo y 60% para la caja para evitar que el texto quede apretado
        $logoAreaHeight = $boxHeight * $this->parteLogo();

        // Logo
        $logoPath = '';
        $rutasPosibles = [];
        if (!empty($empresa['logo_ruta'])) {
            $rutasPosibles[] = $empresa['logo_ruta'];
        }
        if (!empty($empresa['logo'])) {
            $rutasPosibles[] = $empresa['logo'];
        }

        foreach ($rutasPosibles as $ruta) {
            $cleanRuta = ltrim($ruta, '/');
            // Eliminar prefijos que duplicarían la ruta del servidor
            if (strpos($cleanRuta, 'sistema/public/') === 0) {
                $cleanRuta = substr($cleanRuta, strlen('sistema/public/'));
            } elseif (strpos($cleanRuta, 'sistema/') === 0) {
                $cleanRuta = substr($cleanRuta, strlen('sistema/'));
            }
            if (strpos($cleanRuta, 'public/') === 0) {
                $cleanRuta = substr($cleanRuta, strlen('public/'));
            }

            // Intentar primero en public/ (ubicación real en producción)
            $candidatos = [
                \MVC_ROOT . '/public/' . $cleanRuta,
                \MVC_ROOT . '/' . $cleanRuta,
            ];
            foreach ($candidatos as $testPath) {
                if (file_exists($testPath)) {
                    $logoPath = $testPath;
                    break 2;
                }
            }
        }
        
        $pdf->SetLineWidth(0.3);
        // El modelo moderno usa líneas gris claro; el resto, negras.
        $linea = $this->config['modelo'] === 'moderno' ? 185 : 0;
        $pdf->SetDrawColor($linea, $linea, $linea);

        if ($logoPath) {
            // Se usa el ancho casi total de la zona izquierda y fitbox 'CM' para centrado vertical y horizontal
            $pdf->Image($logoPath, $mL + 2, $yLogo + 2, $izqW - 4, $logoAreaHeight - 4, '', '', '', false, 300, '', false, false, 0, $this->ajusteLogo());
        } elseif (!$this->ver('sin_logo')) {
            $logoAreaHeight = 0; // la caja de la empresa ocupa todo el alto
        } else {
            // Placeholder "SIN LOGO"
            $pdf->SetFont($this->fuente, 'B', 18);
            $pdf->SetTextColor(160, 160, 160);
            $pdf->SetXY($mL + 2, $yLogo + ($logoAreaHeight/2) - 5);
            $pdf->Cell($izqW - 4, 15, 'SIN LOGO', 0, 1, 'C');
            $pdf->SetTextColor(0, 0, 0);
        }
        
        $yTopIzqBox = $yLogo + $logoAreaHeight;

        // ── Caja izquierda (contenido) ───────────────────────────────────────
        $yIzq = $yTopIzqBox + 3;

        // Nombre comercial
        $nomComercial = trim($empresa['nombre_comercial'] ?? '');
        $nomRazon     = trim($empresa['nombre'] ?? '');
        if ($nomRazon !== '' && !$this->ver('nombre_comercial')) {
            $nomComercial = '';
        }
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

        // Dirección Matriz
        $dirMat = trim($empresa['direccion_matriz'] ?? $empresa['direccion'] ?? '');
        if ($dirMat) {
            $pdf->SetFont($this->fuente, '', 7);
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont($this->fuente, 'B', 7);
            $pdf->Cell(22, 4, 'Dirección Matriz:', 0, 0, 'L');
            $pdf->SetFont($this->fuente, '', 7);
            $pdf->MultiCell($izqW - 26, 4, $dirMat, 0, 'L', false, 1);
            $yIzq = $pdf->GetY();
        }

        // Dirección Sucursal
        $dirSuc = trim($empresa['direccion_establecimiento'] ?? $empresa['direccion_sucursal'] ?? '');
        if (empty($dirSuc)) {
            $dirSuc = trim($cabecera['direccion_establecimiento'] ?? '');
        }
        if (empty($dirSuc)) {
            $dirSuc = trim($empresa['direccion'] ?? '');
        }
        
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

        // Contribuyente Especial
        $resCont = trim($empresa['resolucion_contribuyente'] ?? '');
        if ($resCont) {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont($this->fuente, '', 7.5);
            $pdf->Cell(30, 4.5, 'Contribuyente Especial', 0, 0, 'L');
            $pdf->SetFont($this->fuente, 'B', 7.5);
            $pdf->Cell($izqW - 32, 4.5, $resCont, 0, 1, 'L', false, '', $izqW < 85 ? 1 : 0);
            $yIzq = $pdf->GetY();
        }

        // Obligado a llevar contabilidad
        $oblStr  = strtoupper(trim((string)($empresa['obligado_contabilidad'] ?? 'NO')));
        $oblabel = ($oblStr === 'SI' || $oblStr === '1' || $oblStr === 'TRUE') ? 'SI' : 'NO';
        $pdf->SetXY($mL + 2, $yIzq);
        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->Cell(55, 4.5, 'OBLIGADO A LLEVAR CONTABILIDAD', 0, 0, 'L');
        $pdf->SetFont($this->fuente, 'B', 7.5);
        $pdf->Cell($izqW - 57, 4.5, $oblabel, 0, 1, 'L');
        $yIzq = $pdf->GetY() + 1;

        // Agente de Retención
        $agenteRet = trim((string)($empresa['agente_retencion'] ?? ''));
        if ($agenteRet !== '' && $agenteRet !== '0' && strtoupper($agenteRet) !== 'NO' && strtoupper($agenteRet) !== 'N/A') {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont($this->fuente, '', 7.5);
            $pdf->Cell(55, 4.5, 'Agente de Retención Resolución No.', 0, 0, 'L');
            $pdf->SetFont($this->fuente, 'B', 7.5);
            $pdf->Cell($izqW - 57, 4.5, $agenteRet, 0, 1, 'L', false, '', $izqW < 85 ? 1 : 0);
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

        // ── Caja derecha ──────────────────────────────────────────────────────
        $yDer = $yTop;

        // Fila: R.U.C. + valor
        $pdf->SetFont($this->fuente, '', 8);
        $pdf->SetXY($derX + 2, $yDer + 2);
        $pdf->Cell(14, 5, 'R.U.C.:', 0, 0, 'L');
        $pdf->SetFont($this->fuente, 'B', 8);
        $pdf->Cell($derW - 16, 5, $empresa['ruc'] ?? '', 0, 1, 'L');
        $yDer += 8;

        // FACTURA (grande)
        $pdf->SetFont($this->fuente, 'B', 13);
        $pdf->SetXY($derX + 2, $yDer);
        if ($this->acento !== null && !$this->acentoClaro()) {
            $pdf->SetTextColor(...$this->acento);
        }
        $pdf->Cell($derW - 4, 7, 'FACTURA', 0, 1, 'L');
        $this->textoNormal();
        $yDer += 7;

        // Número de factura
        $pdf->SetFont($this->fuente, '', 8);
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->Cell(7, 5, 'No.', 0, 0, 'L');
        $pdf->SetFont($this->fuente, '', 8);
        $pdf->Cell($derW - 9, 5, $this->numeroFactura($cabecera), 0, 1, 'L');
        $yDer += 6;

        // NÚMERO DE AUTORIZACIÓN (etiqueta)
        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->Cell($derW - 4, 4.5, 'NÚMERO DE AUTORIZACIÓN', 0, 1, 'L');
        $yDer += 5;

        // Clave de acceso como texto
        $claveAcceso = trim($cabecera['clave_acceso'] ?? '');
        if ($claveAcceso) {
            $pdf->SetFont($this->fuente, '', 7);
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->MultiCell($derW - 4, 4, $claveAcceso, 0, 'L', false, 1);
            $yDer = $pdf->GetY() + 1;
        }

        // Fecha y hora de autorización
        if (!empty($cabecera['fecha_autorizacion'])) {
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->SetFont($this->fuente, '', 7.5);
            $pdf->Cell(32, 4.5, 'FECHA Y HORA DE', 0, 0, 'L');
            $pdf->SetFont($this->fuente, '', 7.5);
            $pdf->Cell($derW - 34, 4.5, $cabecera['fecha_autorizacion'], 0, 1, 'L');
            $yDer += 4.5;
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->SetFont($this->fuente, '', 7.5);
            $pdf->Cell(32, 4.5, 'AUTORIZACIÓN:', 0, 1, 'L');
            $yDer += 4.5;
        }

        // AMBIENTE
        $tipoAmb = (string)($cabecera['tipo_ambiente'] ?? $empresa['tipo_ambiente'] ?? '1');
        $ambiente = ($tipoAmb === '2') ? 'PRODUCCIÓN' : 'PRUEBAS';
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->Cell(22, 4.5, 'AMBIENTE:', 0, 0, 'L');
        $pdf->SetFont($this->fuente, 'B', 7.5);
        $pdf->Cell($derW - 24, 4.5, $ambiente, 0, 1, 'L');
        $yDer += 4.5;

        // EMISIÓN
        $emisionCode = (string)($cabecera['tipo_emision'] ?? $empresa['tipo_emision'] ?? '1');
        $tipoEmision = ($emisionCode === '1') ? 'NORMAL' : 'NORMAL';
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->Cell(22, 4.5, 'EMISIÓN:', 0, 0, 'L');
        $pdf->SetFont($this->fuente, 'B', 7.5);
        $pdf->Cell($derW - 24, 4.5, $tipoEmision, 0, 1, 'L');
        $yDer += 5;

        // CLAVE DE ACCESO (etiqueta)
        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->Cell($derW - 4, 4.5, 'CLAVE DE ACCESO', 0, 1, 'L');
        $yDer += 5;

        // Código de barras (barcode)
        if ($claveAcceso) {
            $barcodeH = 12;
            // Centrado en el recuadro, con 4 mm libres a cada lado para que el lector lo reconozca.
            $pdf->write1DBarcode(
                $claveAcceso,
                'C128',
                $derX + 4,
                $yDer,
                $derW - 8,
                $barcodeH,
                0.4,
                ['position' => '', 'text' => false, 'stretcharray' => '', 'stretch' => true],
                'N'
            );
            $yDer += $barcodeH + 1;
            // Número debajo del código de barras (el mismo de NÚMERO DE AUTORIZACIÓN)
            if ($this->ver('clave_barras')) {
                $pdf->SetFont($this->fuente, '', 5.5);
                $pdf->SetXY($derX + 2, $yDer);
                $pdf->Cell($derW - 4, 3.5, $claveAcceso, 0, 1, 'C');
                $yDer += 4;
            }
        }

        $yDer += 2;

        // ── Dibujar Bordes (Alineados al fondo) ───────────────────────────────
        $yBottom = max($yIzq, $yDer);

        // Borde izquierdo (empieza en yTopIzqBox, debajo del logo)
        $pdf->RoundedRect($mL, $yTopIzqBox, $izqW, $yBottom - $yTopIzqBox, 3, '1111', 'D');
        // Borde derecho
        $pdf->RoundedRect($derX, $yTop, $derW, $yBottom - $yTop, 3, '1111', 'D');

        return $yBottom;
    }

    // ─── DATOS DEL CLIENTE ────────────────────────────────────────────────────
    // Caja con borde, 3 filas

    private function dibujarDatosCliente(array $cab, float $y): float
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL;
        $cW  = $this->contentW;

        $pdf->SetLineWidth(0.3);

        // Misma tipografía que la tabla de ítems (ver FUENTE_CUERPO): etiqueta
        // normal, valor en negrita. Los anchos se MIDEN con el texto real: las
        // celdas fijas de antes estaban calculadas para 7.5 pt y a este tamaño la
        // etiqueta se montaba sobre su valor (Cell() no recorta el texto).
        $fs    = $this->fCuerpo;
        $lineH = $this->lCuerpo;
        $pads  = $pdf->getCellPaddings();
        $padLR = (float)$pads['L'] + (float)$pads['R'];
        $gap   = 1.5;           // etiqueta → valor
        $sep   = 5.0;           // entre un par y el siguiente
        $x0    = $mL + 2;       // sangría interior de la caja
        $util  = $cW - 4;       // ancho útil dentro de la caja

        $anchoTexto = function (string $txt, string $estilo) use ($pdf, $fs, $padLR): float {
            $pdf->SetFont($this->fuente, $estilo, $fs);
            return $pdf->GetStringWidth($txt) + $padLR;
        };

        $fecha = '';
        if (!empty($cab['fecha_emision'])) {
            $ts = strtotime($cab['fecha_emision']);
            $fecha = $ts ? date('d/m/Y', $ts) : $cab['fecha_emision'];
        }

        $rowY = $y + 1.5;

        // Fila 1: Razón Social / Nombres y Apellidos. Un nombre largo se envuelve
        // en vez de salirse de la caja.
        $lbl  = 'Razón Social / Nombres y Apellidos:';
        $wLbl = $anchoTexto($lbl, '') + $gap;
        $pdf->SetXY($x0, $rowY);
        $pdf->Cell($wLbl, $lineH, $lbl, 0, 0, 'L');
        $nombre = (string)($cab['cliente_nombre'] ?? '');
        $pdf->SetFont($this->fuente, 'B', $fs);
        $wNom = $util - $wLbl;
        $nNom = max(1, $pdf->getNumLines($nombre, $wNom));
        $pdf->SetXY($x0 + $wLbl, $rowY);
        $pdf->MultiCell($wNom, $lineH, $nombre, 0, 'L', false, 1);
        $rowY += $nNom * $lineH + 1;

        // Fila 2: Identificación | Fecha | Placa/Matrícula | Guía, en flujo. Si un
        // par no cabe en lo que queda de la línea pasa entero a la siguiente: la
        // etiqueta nunca se separa de su valor.
        $pares = [
            ['Identificación:', (string)($cab['cliente_ruc'] ?? '')],
            ['Fecha emisión:',  $fecha],
        ];
        if (!empty($cab['placa'])) {
            $pares[] = ['Placa / Matrícula:', (string)$cab['placa']];
        }
        if ($this->ver('guia_vacia') || trim((string)($cab['guia_remision'] ?? '')) !== '') {
            $pares[] = ['Guía remisión:', (string)($cab['guia_remision'] ?? '')];
        }

        $x = $x0;
        foreach ($pares as [$lbl, $val]) {
            $wL = $anchoTexto($lbl, '') + $gap;
            // Mínimo: que una etiqueta sin valor no quede pegada a la siguiente.
            $wV = min(max($anchoTexto($val, 'B'), 12.0), $util - $wL);
            if ($x > $x0 && $x + $wL + $wV > $x0 + $util) {
                $x = $x0;
                $rowY += $lineH + 1;
            }
            $pdf->SetFont($this->fuente, '', $fs);
            $pdf->SetXY($x, $rowY);
            $pdf->Cell($wL, $lineH, $lbl, 0, 0, 'L');
            $pdf->SetFont($this->fuente, 'B', $fs);
            // stretch 1: solo condensa si un valor no cupiera ni en la línea entera.
            $pdf->Cell($wV, $lineH, $val, 0, 0, 'L', false, '', 1);
            $x += $wL + $wV + $sep;
        }
        $rowY += $lineH + 1;

        // Fila 3: Dirección | Teléfono | Correo. Cualquiera puede traer texto largo
        // (dirección extensa, varios correos separados por coma): cada valor se
        // envuelve y la fila crece según el más alto de los tres.
        $wLDir = $anchoTexto('Dirección:', '') + $gap;
        $wLTel = $anchoTexto('Teléfono:', '') + $gap;
        $wLCor = $anchoTexto('Correo:', '') + $gap;
        $wVDir = 60.0;
        $wVTel = 26.0;
        $wVCor = $util - $wLDir - $wVDir - $wLTel - $wVTel - $wLCor;

        $bloques = [
            [$wLDir, 'Dirección:', $wVDir, (string)($cab['cliente_direccion'] ?? '')],
            [$wLTel, 'Teléfono:',  $wVTel, (string)($cab['cliente_telefono']  ?? '')],
            [$wLCor, 'Correo:',    $wVCor, (string)($cab['cliente_email']     ?? '')],
        ];
        // Datos del cliente que la empresa ocultó: su ancho pasa al último que queda.
        $verTel = $this->ver('cliente_telefono');
        $verCor = $this->ver('cliente_correo');
        $verDir = $this->ver('cliente_direccion');
        $bloques = array_values(array_filter([$verDir ? $bloques[0] : null, $verTel ? $bloques[1] : null, $verCor ? $bloques[2] : null]));
        if ($bloques && count($bloques) < 3) {
            $ult     = count($bloques) - 1;
            $bloques[$verCor ? $ult : 0][2] += $util - array_sum(array_column($bloques, 0)) - array_sum(array_column($bloques, 2));
        }
        $pdf->SetFont($this->fuente, '', $fs);
        $x    = $x0;
        $nMax = 1;
        foreach ($bloques as [$wL, $lbl, $wV, $val]) {
            $pdf->SetXY($x, $rowY);
            $pdf->Cell($wL, $lineH, $lbl, 0, 0, 'L');
            $nMax = max($nMax, $pdf->getNumLines($val, $wV));
            $pdf->SetXY($x + $wL, $rowY);
            $pdf->MultiCell($wV, $lineH, $val, 0, 'L', false, 1);
            $x += $wL + $wV;
        }
        $yBox = $rowY + ($bloques ? $nMax * $lineH + 1 : 0);

        // Borde de la caja
        $pdf->Rect($mL, $y, $cW, $yBox - $y, 'D');

        return $yBox;
    }

    // ─── DETALLE ─────────────────────────────────────────────────────────────
    // Columnas RIDE: Cod.Principal | Cod.Auxiliar | Cantidad | Descripción |
    // Detalle Adicional | Precio Unitario | Descuento | Precio Total
    // "Subsidio" y "Precio sin Subsidio" no se imprimen: el sistema no factura
    // bienes subsidiados, así que eran dos columnas fijas en 0.00 robándole
    // ancho al código y a la descripción (si algún día hay subsidio, sigue
    // apareciendo en el bloque de totales del pie).
    // "Cód. Auxiliar" y "Detalle Adicional" se ocultan si ningún ítem los trae.

    /**
     * Cantidad como la escribe el XML: con los decimales de la configuración y SIN
     * separador de miles. Con 0 decimales, number_format() por defecto daba "183,200"
     * para 183200 unidades, y esa coma de miles se leía como si fueran decimales.
     */
    private function fmtCantidad($v): string
    {
        return number_format((float) $v, $this->decCantidad, '.', '');
    }

    private function dibujarDetalle(array $detalles, float $y): float
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL;
        $cW  = $this->contentW;

        // Anchos base (suman contentW). Descripción absorbe cualquier sobrante.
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

        // Ocultar la columna "Cód. Auxiliar" si ningún ítem tiene código auxiliar.
        // Su ancho lo reabsorbe la Descripción en el ajuste de abajo.
        $hayCodAux = false;
        foreach ($detalles as $d) {
            if (trim((string)($d['codigo_auxiliar'] ?? '')) !== '') { $hayCodAux = true; break; }
        }
        if (!$hayCodAux) {
            $cols = array_values(array_filter($cols, fn($c) => $c['key'] !== 'coda'));
        }

        // Ocultar "Detalle Adicional" si ningún ítem trae información (mismo
        // criterio que "Cód. Auxiliar"): su ancho lo reabsorbe la Descripción.
        // Ojo: se mira el valor YA preparado por FacturaItemsPresentacionService,
        // que es quien puede inyectar lote/caducidad/NUP en info_adicional.
        $hayDetalle = false;
        foreach ($detalles as $d) {
            $txt = trim((string)($d['info_adicional'] ?? ($d['detalle_adicional'] ?? '')));
            if ($txt !== '') { $hayDetalle = true; break; }
        }
        if (!$hayDetalle) {
            $cols = array_values(array_filter($cols, fn($c) => $c['key'] !== 'deta'));
        }

        // Columnas elegidas por la empresa: visibles, orden y títulos.
        $cols = $this->columnasElegidas($cols, $detalles);

        // Ancho de las columnas de código según su CONTENIDO real: TCPDF no
        // recorta el texto de Cell(), así que un código largo se desbordaba
        // encima de la columna siguiente en vez de ensanchar la suya. Se mide
        // con la misma fuente de las filas y se acota entre el ancho base y un
        // máximo, para no dejar sin sitio a la Descripción.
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
            if (isset($c['fijo'])) { continue; } // ancho elegido por la empresa
            $c['w'] = round(max((float)$c['w'], min($maxCod[$c['key']], $wTexto + 2.0)), 1);
        }
        unset($c);

        // Mismo criterio para las columnas NUMÉRICAS: una cantidad o un valor
        // grande (p. ej. 1,250,000.00) no cabía en el ancho fijo y se salía del
        // recuadro. Se mide el texto ya formateado, tal como se imprime.
        $fmtNum = [
            'cant' => fn($d) => $this->fmtCantidad($d['cantidad'] ?? 0),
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
            if (isset($c['fijo'])) { continue; }
            $c['w'] = round(max((float)$c['w'], min($maxNum[$c['key']], $wTexto + 2.0)), 1);
        }
        unset($c);

        // Piso de la Descripción: si los códigos o los números se llevaron
        // demasiado ancho, se les devuelve el exceso (primero al auxiliar, que es
        // el prescindible; las cifras al final). Lo que no quepa tras el recorte
        // lo condensa TCPDF al dibujar la celda (stretch), nunca se desborda.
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

        // Con anchos elegidos por la empresa puede no quedar sitio para la Descripción:
        // las demás columnas se encogen en proporción hasta dejarle su mínimo.
        $wOtras = array_sum(array_map(fn($c) => $c['key'] === 'desc' ? 0.0 : (float)$c['w'], $cols));
        if ($cW - $wOtras < $minDesc - 0.01) {
            foreach ($cols as &$c) {
                if ($c['key'] !== 'desc') { $c['w'] *= ($cW - $minDesc) / $wOtras; }
            }
            unset($c);
        }

        // Ajustar Descripción para que la suma sea exactamente contentW
        $sumaW = array_sum(array_column($cols, 'w'));
        if (abs($sumaW - $cW) > 0.01) {
            foreach ($cols as &$c) {
                if ($c['key'] === 'desc') {
                    $c['w'] += ($cW - $sumaW);
                    break;
                }
            }
            unset($c);
        }

        // Encabezado (2 líneas). Se encapsula porque hay que repetirlo al inicio
        // de cada página cuando el detalle no cabe en una sola.
        $hdrH = $this->altoCabTabla;
        $dibujarEncabezado = function (float $yEnc) use ($pdf, $cols, $mL, $hdrH): float {
            $pdf->SetFont($this->fuente, 'B', $this->fTitulo);
            $this->rellenoTitulo();
            $pdf->SetXY($mL, $yEnc);
            foreach ($cols as $col) {
                // En columnas más angostas (o con letra grande) el título se achica hasta
                // que su palabra más larga entre sin partirse.
                if (isset($col['fijo']) || $this->fTitulo > 8.5) {
                    $pdf->SetFontSize($this->fTitulo);
                    $palabra = max(array_map(fn($p) => $pdf->GetStringWidth($p), preg_split('/\s+/u', $col['titulo'])));
                    $pdf->SetFontSize(max(4.5, min($this->fTitulo, $this->fTitulo * ($col['w'] - 2.2) / max(0.1, $palabra))));
                } elseif (abs($pdf->getFontSizePt() - $this->fTitulo) > 0.01) {
                    $pdf->SetFontSize($this->fTitulo); // la columna anterior lo achicó
                }
                // Alto total 7.6 y alineación vertical 'M' (Middle)
                $pdf->MultiCell($col['w'], $hdrH, $col['titulo'], $this->borde, 'C', true, 0, '', '', true, 0, false, true, $hdrH, 'M', $col['propio'] ?? false);
            }
            $pdf->Ln();
            return $yEnc + $hdrH;
        };

        $y = $dibujarEncabezado($y);

        // Anchos reales de las columnas multilinea (por key, no por índice: la
        // posición de 'desc'/'deta' cambia si se oculta la columna "Cód. Auxiliar").
        $wDesc = 0.0;
        $wDeta = 0.0;
        foreach ($cols as $c) {
            if ($c['key'] === 'desc') $wDesc = (float)$c['w'];
            if ($c['key'] === 'deta') $wDeta = (float)$c['w'];
        }

        // Filas de detalle
        $pdf->SetFont($this->fuente, '', $this->fCuerpo);
        $altColor = false;

        // Alto útil de la página para el detalle. Se deja sitio para el bloque de
        // totales/pie, que se dibuja después a partir de la Y que devuelve este
        // método.
        $limiteY = $pdf->getPageHeight() - $pdf->getBreakMargin();

        foreach ($detalles as $d) {
            $bg = $altColor ? [250, 250, 250] : [255, 255, 255];
            $altColor = !$altColor;
            $this->textoNormal();
            $pdf->SetFillColor($bg[0], $bg[1], $bg[2]);

            $pu      = (float)($d['precio_unitario'] ?? 0);
            $dcto    = (float)($d['descuento'] ?? 0);
            $ptot    = (float)($d['precio_total_sin_impuesto'] ?? 0);

            $vals = [
                'codp' => $d['codigo_principal'] ?? '',
                'coda' => $d['codigo_auxiliar']  ?? '',
                'cant' => $this->fmtCantidad($d['cantidad'] ?? 0),
                'desc' => $d['descripcion'] ?? '',
                'deta' => $d['info_adicional'] ?? ($d['detalle_adicional'] ?? ''),
                'pu'   => number_format($pu, $this->decPrecio),
                'dcto' => number_format($dcto, 2),
                'ptot' => number_format($ptot, 2),
            ];

            // Calcular altura de fila según columnas multilinea
            $nDesc = $wDesc > 0 ? max(1, $pdf->getNumLines($vals['desc'], $wDesc)) : 1;
            $nDeta = $wDeta > 0 ? max(1, $pdf->getNumLines($vals['deta'], $wDeta)) : 1;
            $ch    = max($this->altoMin, max($nDesc, $nDeta) * $this->lCuerpo);

            $xCur = $mL;
            $yRow = $pdf->GetY();

            // Salto de página CONTROLADO. Sin esto, al pasarse del alto útil cada
            // SetXY() con una Y fuera de página dispara el salto automático de
            // TCPDF, y como aquí se hace un SetXY por COLUMNA, una sola factura
            // larga acababa generando una página casi vacía por celda (31 líneas
            // llegaron a producir 93 páginas).
            if ($yRow + $ch > $limiteY) {
                $pdf->AddPage();
                // Tras AddPage, GetY() ya está en el margen superior de la página.
                $yRow = $dibujarEncabezado($pdf->GetY());
                $pdf->SetFont($this->fuente, '', $this->fCuerpo);
                $this->textoNormal();
            $pdf->SetFillColor($bg[0], $bg[1], $bg[2]);
            }

            foreach ($cols as $col) {
                $val = $vals[$col['key']];
                $pdf->SetXY($xCur, $yRow);
                if ($col['key'] === 'desc' || $col['key'] === 'deta') {
                    // Alineación horizontal izquierda + vertical centrada (valign 'M')
                    $pdf->MultiCell($col['w'], $ch, $val, $this->borde, $col['align'], true, 0, '', '', true, 0, false, true, 0, 'M');
                } elseif ($col['key'] === 'codp' || $col['key'] === 'coda') {
                    // stretch = 1: si un código excepcionalmente largo no cabe ni
                    // con el ancho calculado arriba (llegó al tope), TCPDF lo
                    // condensa para que se vea COMPLETO dentro de su celda, en vez
                    // de desbordarse encima de la columna siguiente.
                    $pdf->Cell($col['w'], $ch, $val, $this->borde, 0, $col['align'], true, '', 1);
                } else {
                    // stretch = 1 también en las cifras: si una cantidad/valor no
                    // cabe ni con el ancho ampliado, se condensa dentro de su celda.
                    $pdf->Cell($col['w'], $ch, $val, $this->borde, 0, $col['align'], true, '', 1);
                }
                $xCur += $col['w'];
            }
            $pdf->SetXY($mL, $yRow + $ch);
        }

        return $pdf->GetY();
    }

    // ─── PIE ─────────────────────────────────────────────────────────────────
    // Izquierda: Información Adicional + Observaciones + Forma de pago
    // Derecha:   tabla de totales SRI
    private function dibujarPie(array $cab, array $detalles, array $pagos, array $infoAdicional, array $empresa, float $y): void
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL;
        $cW  = $this->contentW;

        // ── Calcular totales por concepto de IVA (codigo_porcentaje) ─────────
        // Se agrupan y suman las bases imponibles y el IVA por codigo_porcentaje
        // del SRI, con la MISMA lógica que el XML autorizado (XmlFacturaVentaService)
        // para que el RIDE muestre exactamente las mismas cifras del comprobante.
        $subtotMap  = []; // codigo_porcentaje => base imponible (SUBTOTAL X%)
        $ivaMap     = []; // codigo_porcentaje => valor IVA
        $tarifaMap  = []; // codigo_porcentaje => tarifa numérica (para etiquetas)
        $totalIce   = 0.0;
        $totalDcto  = 0.0;
        $noObjIva   = 0.0;
        $exentoIva  = 0.0;
        $totalSubsidio = 0.0;

        foreach ($detalles as $d) {
            $totalDcto += (float)($d['descuento'] ?? 0);
            $totalSubsidio += (float)($d['subsidio'] ?? 0) * (float)($d['cantidad'] ?? 0);
            $tieneImp   = false;
            foreach ($d['impuestos'] ?? [] as $imp) {
                $cod     = (string)($imp['codigo_impuesto'] ?? '');
                $tar     = (float)($imp['tarifa'] ?? 0);
                $val     = (float)($imp['valor'] ?? 0);
                $base    = (float)($imp['base_imponible'] ?? $d['precio_total_sin_impuesto'] ?? 0);

                if ($cod === '2') { // IVA
                    // codigo_porcentaje canónico: para tarifa > 0 se deriva de la
                    // tarifa real (igual que el XML, evita códigos desactualizados);
                    // para tarifa 0 se respeta el guardado, que distingue 0% (0),
                    // no objeto (6) y exento (7) —todos con tarifa 0—.
                    $codPct = $tar > 0
                        ? \App\Helpers\SriIvaHelper::codigoPorcentaje($tar)
                        : (string)($imp['codigo_porcentaje'] ?? '0');

                    if ($codPct === '6') {            // No objeto de IVA
                        $noObjIva += $base;
                    } elseif ($codPct === '7') {      // Exento de IVA
                        $exentoIva += $base;
                    } else {                          // 0%, 5%, 12%, 15%, ...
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
                $subtotMap['0']  = ($subtotMap['0'] ?? 0.0) + (float)($d['precio_total_sin_impuesto'] ?? 0);
                $ivaMap['0']     = ($ivaMap['0']    ?? 0.0);
                $tarifaMap['0']  = 0.0;
            }
        }
        ksort($subtotMap);
        ksort($ivaMap);

        $totalIva       = array_sum($ivaMap);
        $propina        = (float)($cab['propina'] ?? 0);

        // Totales de cabecera: son las cifras que van al XML autorizado y al SRI.
        // El RIDE las toma de la cabecera (NO las recalcula) para mostrar EXACTAMENTE
        // los mismos valores del comprobante. Si algún flujo no las trae, se cae al
        // cálculo desde los detalles como respaldo.
        $subtotalSinImp = isset($cab['total_sin_impuestos'])
            ? (float)$cab['total_sin_impuestos']
            : array_sum($subtotMap) + $noObjIva + $exentoIva;
        if (isset($cab['total_descuento'])) {
            $totalDcto = (float)$cab['total_descuento'];
        }
        $total          = isset($cab['importe_total'])
            ? (float)$cab['importe_total']
            : $subtotalSinImp + $totalIva + $totalIce + $propina;

        // Reconciliar el IVA mostrado con el total del comprobante.
        // importe_total es la fuente de verdad (lo firmado y autorizado por el SRI). Si la
        // empresa calcula el IVA sobre el subtotal por tarifa, ese total puede diferir en
        // ±1 centavo del IVA sumado por línea que se acumuló arriba (redondeo por renglón).
        // Se absorbe el desfase en el grupo de mayor IVA para que, en el RIDE,
        // SUBTOTAL SIN IMPUESTOS + IVA (+ ICE + PROPINA) cuadre EXACTO con VALOR TOTAL.
        if (isset($cab['importe_total']) && !empty($ivaMap)) {
            $ivaObjetivo = round($total - $subtotalSinImp - $totalIce - $propina, 2);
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

        // Layout. La columna de totales mide 52 mm de etiqueta + 22 de valor: a
        // FUENTE_CUERPO la etiqueta más larga ("SUBTOTAL NO OBJETO DE IVA") ocupa
        // 49 mm y un importe de 9,999,999.99 unos 20.5 mm (con 18 mm, los importes
        // desde 1,000,000 se salían de la celda).
        $totW = \App\Helpers\PersonalizacionDocumento::ANCHOS_TOTALES[$this->config['ancho_totales']]['mm'];
        $izqW = $cW - $totW - 2;
        $xIzq = $mL;
        $totX = $mL + $izqW + 2;
        if ($this->config['lado_totales'] === 'L') {
            $totX = $mL;
            $xIzq = $mL + $totW + 2;
        }
        $lh   = $this->altoLinea;

        $propinaActiva = in_array((string)($empresa['mostrar_propina_factura'] ?? 'false'), ['t', 'true', '1'], true)
            || ($empresa['mostrar_propina_factura'] ?? false) === true;
        $conPropina = $propinaActiva || abs($propina) >= 0.005;

        // Salto de página del pie según su alto REAL. Antes se saltaba siempre que
        // el detalle terminara después de y = 212 mm, aunque el pie cupiera: una
        // factura cuyo detalle acababa en 214 mm mandaba a la hoja 2 un pie de
        // ~45 mm que entraba de sobra antes del margen inferior (289 mm). Ahora el
        // pie completo (la más alta de sus dos columnas) se queda en esta página si
        // cabe, y si no, pasa entero a la siguiente, como antes.
        $ceros    = $this->ver('totales_cero');
        $verNoObj = $ceros || abs($noObjIva) >= 0.005;
        $verExent = $ceros || abs($exentoIva) >= 0.005;
        $verIce   = $ceros || abs($totalIce) >= 0.005;
        $verDcto  = $this->ver('descuento_cero') || abs($totalDcto) >= 0.005;
        $filasTotales = count($subtotMap) + (int)$verNoObj + (int)$verExent + ($verDcto ? 3 : 1) + (int)$verIce + count($ivaMap) + ($conPropina ? 1 : 0) + 1
            + ($totalSubsidio > 0 ? 3 : 0);
        $altoPie = max(
            $filasTotales * $lh,
            $this->altoColumnaIzquierda($cab, $infoAdicional, $pagos, $izqW, $lh)
        );
        if ($y + $altoPie > $pdf->getPageHeight() - $pdf->getBreakMargin()) {
            $pdf->AddPage();
            $y = 12;
        }

        // ── Columna derecha: tabla de totales SRI ─────────────────────────────
        $yTot = $y;
        $pdf->SetLineWidth(0.3);

        $lblW = $totW - 22; // ancho etiqueta (52 mm en el estándar)
        $valW = $totW - $lblW;

        // Subtotales por concepto de IVA (codigo_porcentaje)
        foreach ($subtotMap as $codPct => $base) {
            $tarPct   = $tarifaMap[$codPct] ?? 0.0;
            $tarLabel = $tarPct == (int)$tarPct ? (string)(int)$tarPct : number_format($tarPct, 2);
            $lbl = "SUBTOTAL {$tarLabel}%";
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, $lbl, $base);
            $yTot += $lh;
        }
        // Subtotal no objeto / exento
        if ($verNoObj) {
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'SUBTOTAL NO OBJETO DE IVA', $noObjIva);
            $yTot += $lh;
        }
        if ($verExent) {
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'SUBTOTAL EXENTO DE IVA', $exentoIva);
            $yTot += $lh;
        }
        // Subtotal antes y después del descuento. El XML no tiene campo para el
        // subtotal sin descuento (totalSinImpuestos ya viene neto); en el RIDE se
        // muestra como información adicional para que la resta se lea en orden:
        // SIN DESCUENTO − TOTAL DESCUENTO = CON DESCUENTO (= totalSinImpuestos).
        if ($verDcto) {
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'SUBTOTAL SIN DESCUENTO', round($subtotalSinImp + $totalDcto, 2));
            $yTot += $lh;
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'TOTAL DESCUENTO', $totalDcto);
            $yTot += $lh;
        }
        $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, $verDcto ? 'SUBTOTAL CON DESCUENTO' : 'SUBTOTAL SIN IMPUESTOS', $subtotalSinImp);
        $yTot += $lh;
        if ($verIce) {
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'ICE', $totalIce);
            $yTot += $lh;
        }

        // IVA por concepto (codigo_porcentaje)
        foreach ($ivaMap as $codPct => $ivaVal) {
            $tarPct   = $tarifaMap[$codPct] ?? 0.0;
            $tarLabel = $tarPct == (int)$tarPct ? (string)(int)$tarPct : number_format($tarPct, 2);
            $lbl = "IVA {$tarLabel}%";
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, $lbl, $ivaVal);
            $yTot += $lh;
        }

        // IRBPNR ya no se imprime: el sistema no emite ese impuesto y la fila
        // iba fija en 0.00, ocupando una línea de totales en todas las facturas.

        // SERVICIO (propina) solo si el establecimiento lo tiene activado en su
        // configuración (Empresa → Facturación → propina). Se imprime igual
        // cuando el documento ya trae propina > 0, para que un comprobante
        // emitido con servicio nunca lo oculte aunque después se apague el
        // interruptor o la config no llegue hasta este PDF.
        if ($conPropina) {
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'SERVICIO', $propina);
            $yTot += $lh;
        }

        // VALOR TOTAL (negrita, fondo). Mismo tamaño que el resto: lo distinguen
        // la negrita y el fondo gris.
        $pdf->SetFont($this->fuente, 'B', $this->fCuerpo);
        $this->rellenoTotal();
        $pdf->SetXY($totX, $yTot);
        $pdf->Cell($lblW, $lh, 'VALOR TOTAL', $this->borde, 0, 'L', true);
        $pdf->Cell($valW, $lh, number_format($total, 2), $this->borde, 1, 'R', true, '', 1);
        $this->textoNormal();
        $yTot += $lh;

        if ($totalSubsidio > 0) {
            $valorTotalSinSubsidio = $total + $totalSubsidio;
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'VALOR TOTAL SIN SUBSIDIO', $valorTotalSinSubsidio);
            $yTot += $lh;

            // AHORRO POR SUBSIDIO (2 líneas; cada una cabe en $lblW a este tamaño)
            $pdf->SetFont($this->fuente, '', $this->fCuerpo);
            $this->rellenoBlanco();
            $pdf->SetXY($totX, $yTot);
            $pdf->MultiCell($lblW, $lh, "AHORRO POR SUBSIDIO:\n(Incluye IVA cuando corresponda)", $this->borde, 'L', false, 0);
            
            $pdf->SetXY($totX + $lblW, $yTot);
            $pdf->Cell($valW, $lh * 2, number_format($totalSubsidio, 2), $this->borde, 1, 'R', false, '', 1);
            $yTot += $lh * 2;
        }

        // ── Al otro lado: Información Adicional, Observaciones y Forma de pago ──
        $yIzq      = $y;
        $paginaPie = $pdf->getPage();   // página donde quedaron los totales

        // Los cuadros, en el orden que eligió la empresa. Observaciones y Forma de pago dejan
        // 1 mm arriba: se descuenta si van primero, para quedar a la altura de los totales.
        foreach ($this->config['orden_pie'] as $i => $cuadro) {
            $yIzq = match ($cuadro) {
                'info'          => $this->cuadroInfoAdicional($infoAdicional, $xIzq, $izqW, $yIzq + ($i > 0 && $infoAdicional ? 1 : 0)),
                'observaciones' => $this->cuadroObservaciones($cab, $infoAdicional, $xIzq, $izqW, $yIzq - ($i === 0 ? 1 : 0)),
                'pago'          => $this->cuadroPagos($pagos, $xIzq, $izqW, $yIzq - ($i === 0 ? 1 : 0)),
            };
        }

        // Hasta dónde llegó el pie (los extras de la empresa van debajo).
        $yExtras = $pdf->getPage() > $paginaPie ? $yIzq : max($yIzq, $yTot);

        $this->dibujarExtras($yExtras, fn(float $yL): float => $this->dibujarLeyenda($empresa, $yL));
    }

    private function dibujarLeyenda(array $empresa, float $y): float
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL;
        $cW  = $this->contentW;
        $lh  = $this->altoLinea;

        // Mensaje Personalizado (Leyenda PDF)
        $leyendaTitulo  = $empresa['leyenda_pdf_titulo'] ?? '';
        $leyendaMensaje = $empresa['leyenda_pdf_mensaje'] ?? '';
        if (!empty($leyendaTitulo) || !empty($leyendaMensaje)) {
            $yFinal = $y + 4;
            
            // Verificar salto de página manual si no cabe (aprox 30 unidades)
            if ($yFinal + 30 > $pdf->getPageHeight() - $pdf->getBreakMargin()) {
                $pdf->AddPage();
                $yFinal = $pdf->GetY() + 4;
            }

            if (!empty($leyendaTitulo)) {
                $pdf->SetFont($this->fuente, 'B', 7.5);
                $this->rellenoTitulo();
                $pdf->SetXY($mL, $yFinal);
                $pdf->Cell($cW, $lh, mb_strtoupper($leyendaTitulo, 'UTF-8'), $this->borde, 1, 'C', true);
                $yFinal += $lh;
            }
            if (!empty($leyendaMensaje)) {
                $pdf->SetFont($this->fuente, '', 7);
                $this->rellenoBlanco();
                $pdf->SetXY($mL, $yFinal);
                $pdf->MultiCell($cW, 4.5, $leyendaMensaje, $this->borde, 'L', false, 1);
                $yFinal = $pdf->GetY();
            }
            $this->textoNormal();
            return $yFinal;
        }
        return $y;
    }

    /** Cuadro «Información Adicional». Devuelve la Y donde termina. */
    private function cuadroInfoAdicional(array $infoAdicional, float $mL, float $izqW, float $yIzq): float
    {
        $pdf     = $this->pdf;
        $lh      = $this->altoLinea;
        $limiteY = $pdf->getPageHeight() - $pdf->getBreakMargin();

        // Información Adicional — misma tipografía que la tabla de ítems: título
        // en negrita FUENTE_ENCABEZADO_TABLA y filas en FUENTE_CUERPO.
        if (!empty($infoAdicional)) {
            $etiqW = 40;
            $valIW = $izqW - $etiqW;

            $dibujarTitulo = function (float $yT) use ($pdf, $mL, $izqW, $lh): float {
                $pdf->SetFont($this->fuente, 'B', $this->fTitulo);
                $this->rellenoTitulo();
                $pdf->SetXY($mL, $yT);
                $pdf->Cell($izqW, $lh, 'Información Adicional', $this->borde, 1, 'C', true);
                $this->rellenoBlanco();
                return $yT + $lh;
            };
            $yIzq = $dibujarTitulo($yIzq);

            foreach ($infoAdicional as $info) {
                $nombre = (string)($info['nombre'] ?? '');
                $valor  = (string)($info['valor']  ?? '');

                // Alto de la fila según el más largo de los dos textos, como en la
                // tabla de ítems: concepto y valor quedan en recuadros del mismo
                // alto. Antes el concepto iba en una celda de alto fijo y, si el
                // valor ocupaba dos líneas, los bordes quedaban desparejos.
                $pdf->SetFont($this->fuente, 'B', $this->fCuerpo);
                $nNom = max(1, $pdf->getNumLines($nombre, $etiqW));
                $pdf->SetFont($this->fuente, '', $this->fCuerpo);
                $nVal = max(1, $pdf->getNumLines($valor, $valIW));
                $h    = max($this->altoMin, max($nNom, $nVal) * $this->lCuerpo);

                // Salto de página controlado (mismo patrón que dibujarDetalle): el
                // automático de TCPDF podía caer entre las dos celdas de una fila y
                // partirla en dos páginas. En la página nueva se repite el título.
                if ($yIzq + $h > $limiteY) {
                    $pdf->AddPage();
                    $yIzq = $dibujarTitulo($pdf->GetY());
                }

                $pdf->SetFont($this->fuente, 'B', $this->fCuerpo);
                $pdf->SetXY($mL, $yIzq);
                $pdf->MultiCell($etiqW, $h, $nombre, $this->borde, 'L', false, 0, '', '', true, 0, false, true, $h, 'M');
                $pdf->SetFont($this->fuente, '', $this->fCuerpo);
                $pdf->MultiCell($valIW, $h, $valor, $this->borde, 'L', false, 1, '', '', true, 0, false, true, $h, 'M');
                $yIzq += $h;
            }
        }
        return $yIzq;
    }

    /** Cuadro «Observaciones». Devuelve la Y donde termina. */
    private function cuadroObservaciones(array $cab, array $infoAdicional, float $mL, float $izqW, float $yIzq): float
    {
        $pdf     = $this->pdf;
        $lh      = $this->altoLinea;
        $limiteY = $pdf->getPageHeight() - $pdf->getBreakMargin();

        // Observaciones. Se omite el recuadro cuando la información adicional ya
        // trae ese mismo texto bajo el concepto "Observaciones" (las facturas de
        // Facturación de Consignaciones lo llevan ahí porque es lo único que viaja
        // en el XML): si no, el RIDE imprimiría dos veces lo mismo.
        if (!empty($cab['observaciones']) && !$this->observacionesYaEnInfoAdicional($infoAdicional, (string) $cab['observaciones'])) {
            $yIzq += 1;
            // Título y primeras líneas juntos, con salto controlado. Con el salto
            // automático, si el bloque llegaba al pie el título quedaba SOLO en una
            // página y el texto en la siguiente (SetXY con la Y de la página
            // anterior): una página casi vacía. El texto largo sí puede seguir en
            // la página siguiente: lo parte el propio MultiCell.
            $pdf->SetFont($this->fuente, '', $this->fCuerpo);
            $nObs = max(1, $pdf->getNumLines((string) $cab['observaciones'], $izqW));
            if ($yIzq + $lh + min($nObs, 2) * $this->lCuerpo > $limiteY) {
                $pdf->AddPage();
                $yIzq = $pdf->GetY();
            }
            // Misma tipografía que la tabla de ítems: título en negrita
            // FUENTE_ENCABEZADO_TABLA y texto a FUENTE_CUERPO.
            $pdf->SetFont($this->fuente, 'B', $this->fTitulo);
            $this->rellenoTitulo();
            $pdf->SetXY($mL, $yIzq);
            $pdf->Cell($izqW, $lh, 'Observaciones', $this->borde, 1, 'C', true);
            $yIzq += $lh;
            $pdf->SetFont($this->fuente, '', $this->fCuerpo);
            $this->rellenoBlanco();
            $pdf->SetXY($mL, $yIzq);
            $pdf->MultiCell($izqW, $this->lCuerpo, $cab['observaciones'], $this->borde, 'L', false, 1);
            $yIzq = $pdf->GetY();
        }
        return $yIzq;
    }

    /** Cuadro «Forma de pago». Devuelve la Y donde termina. */
    private function cuadroPagos(array $pagos, float $mL, float $izqW, float $yIzq): float
    {
        $pdf     = $this->pdf;
        $lh      = $this->altoLinea;
        $limiteY = $pdf->getPageHeight() - $pdf->getBreakMargin();

        // Forma de pago
        if (!empty($pagos)) {
            $yIzq += 1;
            // Encabezado tabla pagos. Anchos medidos a la tipografía del cuerpo:
            // Valor cabe 9,999,999.99 (20.5 mm), "Días Crédito" 19.7 mm y "Meses"
            // 11.4 mm. Lo que sobra va al nombre de la forma de pago, que es lo
            // largo: "OTROS CON UTILIZACION DEL SISTEMA FINANCIERO" queda en dos
            // líneas en vez de tres.
            $wValor  = 24;
            $verPlazo = $this->verPlazo($pagos);
            $wDias   = $verPlazo ? 21 : 0;
            $wPlazo  = $verPlazo ? 16 : 0;
            $wNombre = $izqW - $wValor - $wDias - $wPlazo;
            // Encabezado y primera fila juntos: que el título no quede huérfano al
            // pie de la página.
            if ($yIzq + $lh * 2 > $limiteY) {
                $pdf->AddPage();
                $yIzq = $pdf->GetY();
            }
            $pdf->SetFont($this->fuente, 'B', $this->fTitulo);
            $this->rellenoTitulo();
            $pdf->SetXY($mL, $yIzq);
            $pdf->Cell($wNombre, $lh, 'Forma de pago', $this->borde, 0, 'C', true);
            $pdf->Cell($wValor,  $lh, 'Valor',         $this->borde, $verPlazo ? 0 : 1, 'C', true);
            if ($verPlazo) {
                $pdf->Cell($wDias,   $lh, 'Días Crédito',  $this->borde, 0, 'C', true, '', 1);
                $pdf->Cell($wPlazo,  $lh, 'Plazo',         $this->borde, 1, 'C', true);
            }
            $yIzq += $lh;

            $pdf->SetFont($this->fuente, '', $this->fCuerpo);
            $this->rellenoBlanco();
            foreach ($pagos as $p) {
                $nombreP = $p['nombre_forma_pago'] ?? ($p['forma_pago'] ?? '');
                $valorP  = number_format((float)($p['total'] ?? 0), 2);
                $dias    = (int)($p['plazo'] ?? 0);
                // "Plazo" es la UNIDAD de tiempo (Días / Meses / Años). La
                // cantidad ya va en la columna "Días Crédito", así que aquí no se
                // repite el número (antes salía "15 dias" en las dos columnas).
                $plazoLbl = $dias > 0 ? $this->etiquetaUnidadTiempo($p['unidad_tiempo'] ?? null) : '—';
                $diasLbl  = $dias > 0 ? (string)$dias : '0';

                // Calcular cuántas líneas ocupa el nombre de la forma de pago
                $numLines = $pdf->getNumLines($nombreP, $wNombre);
                // Si getNumLines retorna 0 o algo menor a 1, usar 1
                if ($numLines < 1) $numLines = 1;
                
                // Mismo alto de fila que la tabla de ítems.
                $rowH = max($this->altoMin, $numLines * $this->lCuerpo);

                // Salto controlado: con el salto automático, una fila partida entre
                // páginas dejaba $yIzq en la página anterior y descolocaba el resto.
                if ($yIzq + $rowH > $limiteY) {
                    $pdf->AddPage();
                    $yIzq = $pdf->GetY();
                }

                $pdf->SetXY($mL, $yIzq);
                // MultiCell recibe un height mínimo ($rowH) y dibujará el borde hasta allí
                $pdf->MultiCell($wNombre, $rowH, $nombreP, $this->borde, 'L', false, 0, '', '', true, 0, false, true, $rowH, 'M');

                // Las celdas adyacentes usarán el mismo alto total ($rowH)
                $pdf->Cell($wValor, $rowH, $valorP,   $this->borde, $verPlazo ? 0 : 1, 'R', false, '', 1);
                if ($verPlazo) {
                    $pdf->Cell($wDias,  $rowH, $diasLbl,  $this->borde, 0, 'C');
                    $pdf->Cell($wPlazo, $rowH, $plazoLbl, $this->borde, 1, 'C');
                }
                
                $yIzq += $rowH;
            }
        }
        return $yIzq;
    }

    // ─── HELPERS ─────────────────────────────────────────────────────────────

    /**
     * Alto en mm de la columna izquierda del pie (Información Adicional,
     * Observaciones y Forma de pago), medido con las mismas fuentes, anchos y
     * reglas de alto de fila que usa dibujarPie(). Sirve para decidir si el pie
     * entero cabe en la página antes de empezar a dibujarlo.
     */
    private function altoColumnaIzquierda(array $cab, array $infoAdicional, array $pagos, float $izqW, float $lh): float
    {
        $pdf  = $this->pdf;
        $alto = 0.0;

        if (!empty($infoAdicional)) {
            $etiqW = 40;
            $valIW = $izqW - $etiqW;
            $alto += $lh + ($this->config['orden_pie'][0] === 'info' ? 0 : 1); // título
            foreach ($infoAdicional as $info) {
                $pdf->SetFont($this->fuente, 'B', $this->fCuerpo);
                $nNom = max(1, $pdf->getNumLines((string)($info['nombre'] ?? ''), $etiqW));
                $pdf->SetFont($this->fuente, '', $this->fCuerpo);
                $nVal = max(1, $pdf->getNumLines((string)($info['valor'] ?? ''), $valIW));
                $alto += max($this->altoMin, max($nNom, $nVal) * $this->lCuerpo);
            }
        }

        if (!empty($cab['observaciones']) && !$this->observacionesYaEnInfoAdicional($infoAdicional, (string) $cab['observaciones'])) {
            $pdf->SetFont($this->fuente, '', $this->fCuerpo);
            $nObs  = max(1, $pdf->getNumLines((string) $cab['observaciones'], $izqW));
            $alto += 1 + $lh + $nObs * $this->lCuerpo;
        }

        if (!empty($pagos)) {
            $wNombre = $izqW - 24 - ($this->verPlazo($pagos) ? 21 + 16 : 0); // mismos anchos que la tabla de pagos
            $alto   += 1 + $lh;              // separación + encabezado
            $pdf->SetFont($this->fuente, '', $this->fCuerpo);
            foreach ($pagos as $p) {
                $nombreP = (string)($p['nombre_forma_pago'] ?? ($p['forma_pago'] ?? ''));
                $n       = max(1, $pdf->getNumLines($nombreP, $wNombre));
                $alto   += max($this->altoMin, $n * $this->lCuerpo);
            }
        }

        return $alto;
    }

    /** ¿Salen «Días Crédito» y «Plazo»? La empresa puede quitarlos cuando ningún pago tiene plazo. */
    private function verPlazo(array $pagos): bool
    {
        return $this->ver('plazo_contado') || array_filter($pagos, static fn(array $p): bool => (int)($p['plazo'] ?? 0) > 0) !== [];
    }

    private function filaTotales(
        TCPDF $pdf, float $x, float $y,
        float $lblW, float $valW, float $h,
        string $lbl, float $val
    ): void {
        $pdf->SetFont($this->fuente, '', $this->fCuerpo);
        $this->rellenoBlanco();
        $pdf->SetXY($x, $y);
        // stretch 1 en ambas: solo condensa si un texto no cupiera en su celda.
        $pdf->Cell($lblW, $h, $lbl, $this->borde, 0, 'L', false, '', 1);
        $pdf->Cell($valW, $h, number_format($val, 2), $this->borde, 0, 'R', false, '', 1);
    }

    /**
     * Completa la Información Adicional con los campos que viven en la CABECERA
     * de la factura —Vendedor y Cajero— cuando no están guardados como fila en
     * `ventas_adicional`.
     *
     * Esa fila la crea únicamente el JavaScript del modal de Factura de Venta, y
     * solo mientras el establecimiento tenga activado el interruptor
     * correspondiente. Toda factura emitida por otra vía (consignaciones, POS,
     * API, cargas por Excel, migración) o guardada con el interruptor apagado
     * quedaba con el vendedor en `ventas_cabecera.id_vendedor` pero SIN salir en
     * el RIDE. Aquí se toma del documento, que es la fuente de verdad.
     *
     * - No duplica: si ya existe una fila con ese nombre, manda la guardada.
     * - Respeta la configuración del establecimiento (`mostrar_vendedor_factura`
     *   / `mostrar_cajero_factura`). Si la clave no llega —flujo que no cargó la
     *   config del establecimiento— se imprime, porque el dato está en la factura
     *   y no hay una configuración que diga lo contrario.
     */
    /**
     * ¿La información adicional ya trae las observaciones del documento? Compara
     * el texto sin espacios de más ni mayúsculas, para no repetir el mismo
     * contenido en dos recuadros del RIDE.
     */
    private function observacionesYaEnInfoAdicional(array $infoAdicional, string $observaciones): bool
    {
        $norm = static fn(string $s): string => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s)), 'UTF-8');
        $obs  = $norm($observaciones);
        if ($obs === '') return false;

        foreach ($infoAdicional as $ia) {
            if (strcasecmp(trim((string) ($ia['nombre'] ?? '')), 'Observaciones') === 0
                && $norm((string) ($ia['valor'] ?? '')) === $obs) {
                return true;
            }
        }
        return false;
    }

    private function conCamposDeCabecera(array $infoAdicional, array $cabecera, array $empresa): array
    {
        $yaEsta = static function (string $nombre) use ($infoAdicional): bool {
            foreach ($infoAdicional as $ia) {
                if (mb_strtolower(trim((string)($ia['nombre'] ?? '')), 'UTF-8') === $nombre) {
                    return true;
                }
            }
            return false;
        };
        $activo = static function (string $flag) use ($empresa): bool {
            if (!array_key_exists($flag, $empresa)) { return true; }
            $v = $empresa[$flag];
            return $v === true || in_array((string)$v, ['t', 'true', '1'], true);
        };

        $campos = [
            ['nombre' => 'Vendedor', 'valor' => $cabecera['vendedor_nombre'] ?? '', 'flag' => 'mostrar_vendedor_factura'],
            ['nombre' => 'Cajero',   'valor' => $cabecera['usuario_nombre']  ?? '', 'flag' => 'mostrar_cajero_factura'],
        ];
        foreach ($campos as $c) {
            $valor = trim((string)$c['valor']);
            if ($valor === '' || $yaEsta(mb_strtolower($c['nombre'], 'UTF-8')) || !$activo($c['flag'])) {
                continue;
            }
            $infoAdicional[] = ['nombre' => $c['nombre'], 'valor' => $valor];
        }

        return $infoAdicional;
    }

    /**
     * Etiqueta legible de la unidad de tiempo del plazo de crédito.
     *
     * El valor guardado cambia según de dónde venga el pago: el selector del
     * módulo graba 'dias'|'meses'|'anios', pero los documentos migrados traen
     * 'DIAS', 'Días', 'MESES'… Se compara en minúsculas y sin acentos para que
     * todas esas variantes impriman la misma etiqueta.
     */
    private function etiquetaUnidadTiempo(?string $unidad): string
    {
        $u = mb_strtolower(trim((string)$unidad), 'UTF-8');
        $u = strtr($u, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']);

        if ($u === '' || str_starts_with($u, 'dia') || str_starts_with($u, 'day')) {
            return 'Días';
        }
        if (str_starts_with($u, 'mes') || str_starts_with($u, 'month')) {
            return 'Meses';
        }
        if (str_starts_with($u, 'ani') || str_starts_with($u, 'ano') || str_starts_with($u, 'year')) {
            return 'Años';
        }
        // Valor desconocido: se imprime tal cual llegó, capitalizado.
        return mb_convert_case(trim((string)$unidad), MB_CASE_TITLE, 'UTF-8');
    }

    private function numeroFactura(array $cab): string
    {
        $est = str_pad($cab['establecimiento'] ?? '001', 3, '0', STR_PAD_LEFT);
        $pto = str_pad($cab['punto_emision']   ?? '001', 3, '0', STR_PAD_LEFT);
        $sec = str_pad($cab['secuencial']      ?? '000000001', 9, '0', STR_PAD_LEFT);
        return "{$est}-{$pto}-{$sec}";
    }
}
