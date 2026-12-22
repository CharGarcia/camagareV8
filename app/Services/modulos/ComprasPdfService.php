<?php
declare(strict_types=1);

namespace App\Services\modulos;

use TCPDF;

/**
 * Genera un PDF de una Compra con el mismo formato/estilo del RIDE de Facturas
 * de Venta (FacturaVentaPdfService), pero con la información de la compra:
 *  - El EMISOR del documento es el PROVEEDOR (caja izquierda).
 *  - El ADQUIRENTE es la empresa activa (caja de datos).
 *  - En el área del logo NO se dibuja el logo: se muestra "NO TIENE LOGO" en rojo.
 */
class ComprasPdfService
{
    private TCPDF $pdf;

    private float $marginL  = 10;
    private float $marginR  = 10;
    private float $pageW    = 210;
    private float $contentW = 190;

    /** Mapa de tipos de comprobante (código SRI => nombre para el título). */
    private array $tiposComprobante = [
        '01' => 'FACTURA',
        '02' => 'NOTA DE VENTA',
        '03' => 'LIQUIDACIÓN DE COMPRA',
        '04' => 'NOTA DE CRÉDITO',
        '05' => 'NOTA DE DÉBITO',
        '06' => 'GUÍA DE REMISIÓN',
        '07' => 'COMPROBANTE DE RETENCIÓN',
        '09' => 'TIQUE MÁQ. REGISTRADORA',
        '11' => 'PASAJE',
        '12' => 'INST. FINANCIERA',
        '15' => 'COMP. REEMBOLSO',
        '16' => 'COMP. SOCIO PASAJERO',
        '18' => 'DOCUMENTO IMPORTACIÓN',
        '19' => 'COMP. COMBUSTIBLE',
        '20' => 'LIQUIDACIÓN GAS',
        '21' => 'NOTA DE CRÉDITO RISE',
        '41' => 'COMP. REEMB. EXTERIOR',
        '42' => 'COMP. SERVICIO',
        '43' => 'LIQUIDACIÓN IMP.',
        '47' => 'NOTA DE CRÉDITO PRESTAMISTA',
        '48' => 'NOTA DE DÉBITO PRESTAMISTA',
    ];

    public function generar(array $cabecera, array $detalles, array $pagos, array $infoAdicional, array $empresa, string $outputDest = 'D')
    {
        $this->renderizar($cabecera, $detalles, $pagos, $infoAdicional, $empresa);
        $num = $this->numeroDocumento($cabecera);
        if ($outputDest === 'S') {
            return $this->pdf->Output('Compra_' . $num . '.pdf', 'S');
        }
        $this->pdf->Output('Compra_' . $num . '.pdf', $outputDest);
    }

    /** Genera el PDF y lo devuelve como string (para guardado en disco / correo). */
    public function generarBytes(array $cabecera, array $detalles, array $pagos, array $infoAdicional, array $empresa): string
    {
        $this->renderizar($cabecera, $detalles, $pagos, $infoAdicional, $empresa);
        return $this->pdf->Output('', 'S');
    }

    private function renderizar(array $cabecera, array $detalles, array $pagos, array $infoAdicional, array $empresa): void
    {
        $this->pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $this->pdf->SetCreator('Sistema');
        $this->pdf->SetAuthor($empresa['nombre'] ?? '');
        $this->pdf->SetTitle('Compra ' . $this->numeroDocumento($cabecera));
        $this->pdf->SetMargins($this->marginL, 5, $this->marginR);
        $this->pdf->SetAutoPageBreak(true, 15);
        $this->pdf->setPrintHeader(false);
        $this->pdf->setPrintFooter(false);
        $this->pdf->AddPage();
        $this->pdf->SetFont('helvetica', '', 8);

        $y = $this->dibujarEncabezado($empresa, $cabecera);
        $y = $this->dibujarDatosAdquirente($empresa, $cabecera, $y + 2);
        $y = $this->dibujarDetalle($detalles, $y + 2);
        // Pie: si no cabe entero en esta hoja, pasa completo a la siguiente. Se mide
        // dibujándolo de prueba (PdfBloque::cabe) en vez de con un umbral fijo de Y.
        $yPie = $y + 2;
        if (!\App\Helpers\PdfBloque::cabe($this->pdf, fn() => $this->dibujarPie($cabecera, $detalles, $pagos, $infoAdicional, $empresa, $yPie))) {
            $this->pdf->AddPage();
            $yPie = 12;
        }
        $this->dibujarPie($cabecera, $detalles, $pagos, $infoAdicional, $empresa, $yPie);
    }

    // ─── ENCABEZADO ──────────────────────────────────────────────────────────
    // Caja izquierda: EMISOR = PROVEEDOR (con "NO TIENE LOGO" en rojo).
    // Caja derecha:   tipo de comprobante + número + autorización.
    private function dibujarEncabezado(array $empresa, array $cabecera): float
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL;

        $izqW = 85;
        $derW = $this->contentW - $izqW - 2; // 103mm
        $derX = $mL + $izqW + 2;

        $yTop  = 8;
        $yLogo = $yTop;

        $boxHeight      = 73.5;
        $logoAreaHeight = $boxHeight * 0.40;

        $pdf->SetLineWidth(0.3);
        $pdf->SetDrawColor(0, 0, 0);

        // ── Área del logo: SIEMPRE "NO TIENE LOGO" en rojo (por pedido) ────────
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->SetTextColor(220, 53, 69); // rojo Bootstrap (danger)
        $pdf->SetXY($mL + 2, $yLogo + ($logoAreaHeight / 2) - 5);
        $pdf->Cell($izqW - 4, 15, 'NO TIENE LOGO', 0, 1, 'C');
        $pdf->SetTextColor(0, 0, 0);

        $yTopIzqBox = $yLogo + $logoAreaHeight;

        // ── Caja izquierda (datos del PROVEEDOR / emisor) ─────────────────────
        $yIzq = $yTopIzqBox + 3;

        $provNombre = trim($cabecera['proveedor_nombre'] ?? '');
        if ($provNombre) {
            $pdf->SetFont('helvetica', 'B', 9);
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->MultiCell($izqW - 4, 5, $provNombre, 0, 'L', false, 1);
            $yIzq = $pdf->GetY();
        }

        // Identificación del proveedor
        $provRuc  = trim($cabecera['proveedor_ruc'] ?? '');
        $provTipo = trim($cabecera['proveedor_nombre_tipo_id'] ?? 'Identificación');
        if ($provRuc) {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont('helvetica', 'B', 7.5);
            $pdf->Cell(28, 4.5, $provTipo . ':', 0, 0, 'L');
            $pdf->SetFont('helvetica', '', 7.5);
            $pdf->Cell($izqW - 30, 4.5, $provRuc, 0, 1, 'L');
            $yIzq = $pdf->GetY();
        }

        // Dirección del proveedor
        $provDir = trim($cabecera['proveedor_direccion'] ?? '');
        if ($provDir) {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->Cell(18, 4, 'Dirección:', 0, 0, 'L');
            $pdf->SetFont('helvetica', '', 7);
            $pdf->MultiCell($izqW - 22, 4, $provDir, 0, 'L', false, 1);
            $yIzq = $pdf->GetY();
        }

        // Correo del proveedor
        $provMail = trim($cabecera['proveedor_email'] ?? '');
        if ($provMail) {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->Cell(14, 4, 'Correo:', 0, 0, 'L');
            $pdf->SetFont('helvetica', '', 7);
            $pdf->MultiCell($izqW - 18, 4, $provMail, 0, 'L', false, 1);
            $yIzq = $pdf->GetY();
        }

        $yIzq += 2;

        // ── Caja derecha (datos del comprobante) ──────────────────────────────
        $yDer = $yTop;

        // Fila: R.U.C. del proveedor
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetXY($derX + 2, $yDer + 2);
        $pdf->Cell(14, 5, 'R.U.C.:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->Cell($derW - 16, 5, $provRuc, 0, 1, 'L');
        $yDer += 8;

        // Tipo de comprobante (grande)
        $tipoCod    = (string)($cabecera['tipo_comprobante'] ?? '01');
        $tituloComp = $this->tiposComprobante[$tipoCod] ?? 'DOCUMENTO DE COMPRA';
        $pdf->SetFont('helvetica', 'B', 13);
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->MultiCell($derW - 4, 7, $tituloComp, 0, 'L', false, 1);
        $yDer = $pdf->GetY() + 1;

        // Número del documento
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->Cell(7, 5, 'No.', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->Cell($derW - 9, 5, $this->numeroDocumento($cabecera), 0, 1, 'L');
        $yDer += 6;

        // NÚMERO DE AUTORIZACIÓN
        $autoriz = trim((string)($cabecera['numero_autorizacion'] ?? ''));
        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->Cell($derW - 4, 4.5, 'NÚMERO DE AUTORIZACIÓN', 0, 1, 'L');
        $yDer += 5;
        if ($autoriz) {
            $pdf->SetFont('helvetica', '', 7);
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->MultiCell($derW - 4, 4, $autoriz, 0, 'L', false, 1);
            $yDer = $pdf->GetY() + 1;
        }

        // Fecha de emisión
        $fechaEmi = $this->formatearFecha($cabecera['fecha_emision'] ?? '');
        if ($fechaEmi) {
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->SetFont('helvetica', '', 7.5);
            $pdf->Cell(28, 4.5, 'FECHA EMISIÓN:', 0, 0, 'L');
            $pdf->SetFont('helvetica', 'B', 7.5);
            $pdf->Cell($derW - 30, 4.5, $fechaEmi, 0, 1, 'L');
            $yDer += 5;
        }

        // Fecha de autorización (solo si el XML trae el sobre <autorizacion>)
        $fechaAut = trim((string)($cabecera['fecha_autorizacion'] ?? ''));
        if ($fechaAut !== '') {
            // Se usa DateTime para respetar el offset del XML (hora local Ecuador),
            // evitando que date()/strtotime la conviertan a la zona del servidor.
            try {
                $fechaAutTxt = (new \DateTime($fechaAut))->format('d/m/Y H:i:s');
            } catch (\Throwable $e) {
                $fechaAutTxt = $fechaAut;
            }
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->SetFont('helvetica', '', 7.5);
            $pdf->Cell(32, 4.5, 'FECHA AUTORIZACIÓN:', 0, 0, 'L');
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->Cell($derW - 34, 4.5, $fechaAutTxt, 0, 1, 'L');
            $yDer += 5;
        }

        // AMBIENTE
        $tipoAmb  = (string)($cabecera['tipo_ambiente'] ?? $empresa['tipo_ambiente'] ?? '1');
        $ambiente = ($tipoAmb === '2') ? 'PRODUCCIÓN' : 'PRUEBAS';
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->Cell(22, 4.5, 'AMBIENTE:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->Cell($derW - 24, 4.5, $ambiente, 0, 1, 'L');
        $yDer += 5;

        // Código de barras si la autorización es una clave de acceso (49 dígitos)
        if ($autoriz !== '' && strlen($autoriz) === 49 && ctype_digit($autoriz)) {
            $pdf->SetFont('helvetica', '', 7.5);
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->Cell($derW - 4, 4.5, 'CLAVE DE ACCESO', 0, 1, 'L');
            $yDer += 5;
            $barcodeH = 12;
            // Centrado en el recuadro, con 4 mm libres a cada lado para que el lector lo reconozca.
            $pdf->write1DBarcode(
                $autoriz, 'C128', $derX + 4, $yDer, $derW - 8, $barcodeH, 0.4,
                ['position' => '', 'text' => false, 'stretcharray' => '', 'stretch' => true], 'N'
            );
            $yDer += $barcodeH + 1;
            $pdf->SetFont('helvetica', '', 5.5);
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->Cell($derW - 4, 3.5, $autoriz, 0, 1, 'C');
            $yDer += 4;
        }

        $yDer += 2;

        // ── Bordes ────────────────────────────────────────────────────────────
        $yBottom = max($yIzq, $yDer);
        $pdf->RoundedRect($mL, $yTopIzqBox, $izqW, $yBottom - $yTopIzqBox, 3, '1111', 'D');
        $pdf->RoundedRect($derX, $yTop, $derW, $yBottom - $yTop, 3, '1111', 'D');

        return $yBottom;
    }

    // ─── DATOS DEL ADQUIRENTE (empresa activa = comprador) ─────────────────────
    private function dibujarDatosAdquirente(array $empresa, array $cab, float $y): float
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL;
        $cW  = $this->contentW;

        $pdf->SetLineWidth(0.3);
        $lh = 5;

        $fecha = $this->formatearFecha($cab['fecha_emision'] ?? '');
        $yBox  = $y;

        // Fila 1: Razón Social del adquirente
        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->SetXY($mL + 2, $yBox + 1.5);
        $pdf->Cell(48, $lh, 'Adquirente (Razón Social):', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->Cell($cW - 50, $lh, $empresa['nombre'] ?? '', 0, 1, 'L');
        $yBox += $lh + 1;

        // Fila 2: Identificación (RUC empresa) | Fecha registro
        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->SetXY($mL + 2, $yBox + 1);
        $pdf->Cell(20, $lh, 'Identificación:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->Cell(40, $lh, $empresa['ruc'] ?? '', 0, 0, 'L');

        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->Cell(24, $lh, 'Fecha registro:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->Cell($cW - 86, $lh, $this->formatearFecha($cab['fecha_registro'] ?? '') ?: $fecha, 0, 1, 'L');
        $yBox += $lh + 1;

        // Fila 3: Dirección de la empresa
        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->SetXY($mL + 2, $yBox + 1);
        $pdf->Cell(15, $lh, 'Dirección:', 0, 0, 'L');
        $dir = trim($empresa['direccion_matriz'] ?? $empresa['direccion'] ?? '');
        $pdf->Cell($cW - 17, $lh, $dir, 0, 1, 'L');
        $yBox += $lh + 2;

        $pdf->Rect($mL, $y, $cW, $yBox - $y, 'D');

        return $yBox;
    }

    // ─── DETALLE ─────────────────────────────────────────────────────────────
    private function dibujarDetalle(array $detalles, float $y): float
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL;
        $cW  = $this->contentW;

        // Anchos como en el PDF de Factura de Venta: el código y las cifras se miden con
        // su CONTENIDO real (entre un ancho base y un tope) y la Descripción se queda con
        // todo lo que sobra. Antes eran anchos fijos: la descripción quedaba angosta
        // mientras las columnas de números tenían espacio de más.
        // 'w' = ancho base (deja caber el título); 'max' = tope.
        $cols = [
            ['key' => 'codp', 'titulo' => "Cod.\nPrincipal",  'w' => 16.0, 'max' => 42.0, 'align' => 'L'],
            ['key' => 'cant', 'titulo' => "Cantidad",         'w' => 14.0, 'max' => 28.0, 'align' => 'R'],
            ['key' => 'desc', 'titulo' => "Descripción",      'w' => 0.0,  'max' => 0.0,  'align' => 'L'],
            ['key' => 'pu',   'titulo' => "Precio\nUnitario", 'w' => 16.0, 'max' => 30.0, 'align' => 'R'],
            ['key' => 'dcto', 'titulo' => "Descuento",        'w' => 14.0, 'max' => 26.0, 'align' => 'R'],
            ['key' => 'ptot', 'titulo' => "Precio\nTotal",    'w' => 16.0, 'max' => 30.0, 'align' => 'R'],
        ];

        // "Det. Adicional" solo se dibuja si algún ítem trae información (mismo criterio
        // que la factura y la liquidación).
        $hayDetalle = false;
        foreach ($detalles as $d) {
            if (trim((string)($d['info_adicional'] ?? '')) !== '') { $hayDetalle = true; break; }
        }
        if ($hayDetalle) {
            array_splice($cols, 3, 0, [['key' => 'deta', 'titulo' => "Det.\nAdicional", 'w' => 32.0, 'max' => 0.0, 'align' => 'L']]);
        }

        // Medir el código y las cifras tal como se imprimen (misma fuente de las filas).
        $pdf->SetFont('helvetica', '', 7);
        $medir = [
            'codp' => fn($d) => (string)($d['codigo_principal'] ?? ($d['producto_codigo'] ?? '')),
            'cant' => fn($d) => $this->valorXml($d, 'cantidad'),
            'pu'   => fn($d) => $this->valorXml($d, 'precio_unitario'),
            'dcto' => fn($d) => $this->valorXml($d, 'descuento'),
            'ptot' => fn($d) => $this->valorXml($d, 'precio_total_sin_impuesto'),
        ];
        foreach ($cols as &$c) {
            if (!isset($medir[$c['key']])) { continue; }
            $wTexto = 0.0;
            foreach ($detalles as $d) {
                $wTexto = max($wTexto, $pdf->GetStringWidth($medir[$c['key']]($d)));
            }
            // +2 mm: relleno izquierdo/derecho de la celda.
            $c['w'] = round(max($c['w'], min($c['max'], $wTexto + 2.0)), 1);
        }
        unset($c);

        // La Descripción se queda con el resto. Piso: si el código se llevó demasiado,
        // se le devuelve (lo que no quepa lo condensa TCPDF al dibujarlo).
        $minDesc = 45.0;
        $resto   = (float)$cW - array_sum(array_column($cols, 'w'));
        if ($resto < $minDesc) {
            foreach ($cols as &$c) {
                if ($c['key'] === 'codp') { $c['w'] = max(16.0, $c['w'] - ($minDesc - $resto)); }
            }
            unset($c);
            $resto = (float)$cW - array_sum(array_column($cols, 'w'));
        }
        foreach ($cols as &$c) {
            if ($c['key'] === 'desc') { $c['w'] = $resto; }
        }
        unset($c);

        // Encabezado. Se encapsula porque hay que repetirlo al inicio de cada
        // página cuando el detalle no cabe en una sola.
        $hdrH = 7.6;
        $dibujarCabeceraTabla = function (float $yEnc) use ($pdf, $cols, $mL, $hdrH): float {
            $pdf->SetFont('helvetica', 'B', 6.5);
            $pdf->SetFillColor(230, 230, 230);
            $pdf->SetXY($mL, $yEnc);
            foreach ($cols as $col) {
                $pdf->MultiCell($col['w'], $hdrH, $col['titulo'], 1, 'C', true, 0, '', '', true, 0, false, true, $hdrH, 'M');
            }
            $pdf->Ln();
            return $yEnc + $hdrH;
        };

        $y = $dibujarCabeceraTabla($y);
        $limiteY = $pdf->getPageHeight() - $pdf->getBreakMargin();

        // Filas
        $pdf->SetFont('helvetica', '', 7);
        $altColor = false;

        foreach ($detalles as $d) {
            $bg = $altColor ? [250, 250, 250] : [255, 255, 255];
            $altColor = !$altColor;
            $pdf->SetFillColor($bg[0], $bg[1], $bg[2]);

            $vals = [
                'codp' => $d['codigo_principal'] ?? ($d['producto_codigo'] ?? ''),
                'cant' => $this->valorXml($d, 'cantidad'),
                'desc' => $d['descripcion'] ?? ($d['producto_nombre'] ?? ''),
                'deta' => trim((string)($d['info_adicional'] ?? '')),
                'pu'   => $this->valorXml($d, 'precio_unitario'),
                'dcto' => $this->valorXml($d, 'descuento'),
                'ptot' => $this->valorXml($d, 'precio_total_sin_impuesto'),
            ];

            // Alto de la fila = alto REAL del texto más largo (Descripción / Det. Adicional),
            // como en la factura. La estimación por ancho de texto × 4,5 mm que había antes
            // dejaba filas con espacio en blanco de sobra.
            $ch = 5;
            foreach ($cols as $col) {
                if ($col['key'] === 'desc' || $col['key'] === 'deta') {
                    $ch = max($ch, $pdf->getStringHeight($col['w'], $vals[$col['key']], false, true, null, 1));
                }
            }

            $xCur = $mL;
            $yRow = $pdf->GetY();

            // Salto de página CONTROLADO. Sin esto, al pasarse del alto útil cada
            // SetXY() con una Y fuera de página dispara el salto automático de
            // TCPDF, y como aquí se hace un SetXY por COLUMNA, un documento largo
            // genera una página casi vacía por celda.
            if ($yRow + $ch > $limiteY) {
                $pdf->AddPage();
                $yRow = $dibujarCabeceraTabla($pdf->GetY());
                $pdf->SetFont('helvetica', '', 7);
            }

            foreach ($cols as $col) {
                $val = $vals[$col['key']];
                $pdf->SetXY($xCur, $yRow);
                if ($col['key'] === 'desc' || $col['key'] === 'deta') {
                    // maxh = alto de la fila: sin él, TCPDF ignora el centrado vertical ('M').
                    $pdf->MultiCell($col['w'], $ch, $val, 1, $col['align'], true, 0, '', '', true, 0, false, true, $ch, 'M');
                } else {
                    // stretch = 1: un valor largo del XML (p. ej. "1250000.000000") se
                    // condensa dentro de su celda en vez de montarse sobre la vecina.
                    $pdf->Cell($col['w'], $ch, $val, 1, 0, $col['align'], true, '', 1);
                }
                $xCur += $col['w'];
            }
            $pdf->SetXY($mL, $yRow + $ch);
        }

        return $pdf->GetY();
    }

    /**
     * Valor de una línea TAL CUAL viene en el XML del proveedor (cantidad, precio
     * unitario, descuento, precio total). Una compra es un documento de un tercero: no
     * sigue la configuración de decimales de facturación de la empresa, que es para los
     * documentos que ella emite. Si la línea no trae el texto del XML (nota de débito por
     * motivos), se muestra el número exacto, solo sin ceros de cola sobrantes.
     */
    private function valorXml(array $d, string $campo): string
    {
        $txt = trim((string)($d['texto_xml'][$campo] ?? ''));
        if ($txt !== '' && is_numeric($txt)) {
            return $txt;
        }
        $s = number_format((float)($d[$campo] ?? 0), 6, '.', '');
        $s = rtrim(rtrim($s, '0'), '.');
        return $s === '' || $s === '-0' ? '0' : $s;
    }

    // ─── PIE ─────────────────────────────────────────────────────────────────
    private function dibujarPie(array $cab, array $detalles, array $pagos, array $infoAdicional, array $empresa, float $y): void
    {
        $pdf = $this->pdf;
        $mL  = $this->marginL;
        $cW  = $this->contentW;

        // Totales por concepto de IVA (misma lógica que factura/XML).
        $subtotMap = []; $ivaMap = []; $tarifaMap = [];
        $totalIce = 0.0; $totalDcto = 0.0; $noObjIva = 0.0; $exentoIva = 0.0;

        foreach ($detalles as $d) {
            $totalDcto += (float)($d['descuento'] ?? 0);
            $tieneImp   = false;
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
                } elseif ($cod === '3') {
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
        $propina  = (float)($cab['propina'] ?? 0);
        // <otrosRubrosTerceros> del XML (tasa de pernoctación, etc.): dentro del importe total.
        $otrosRubros      = (float)($cab['otros_rubros_terceros'] ?? 0);
        $otrosRubrosItems = is_array($cab['otros_rubros'] ?? null) ? $cab['otros_rubros'] : [];

        $subtotalSinImp = isset($cab['total_sin_impuestos'])
            ? (float)$cab['total_sin_impuestos']
            : array_sum($subtotMap) + $noObjIva + $exentoIva;
        $total = isset($cab['importe_total'])
            ? (float)$cab['importe_total']
            : $subtotalSinImp + $totalIva + $totalIce + $propina + $otrosRubros;

        // El salto de página del pie lo decide renderizar() midiendo su alto real
        // (PdfBloque::cabe). Antes había aquí un umbral fijo que mandaba el pie
        // a una hoja nueva aunque cupiera en la actual.

        $totW = 72;
        $izqW = $cW - $totW - 2;
        $totX = $mL + $izqW + 2;
        $lh   = 5;

        // ── Columna derecha: tabla de totales ─────────────────────────────────
        $yTot = $y;
        $pdf->SetLineWidth(0.3);
        $lblW = 54;
        $valW = $totW - $lblW;

        foreach ($subtotMap as $codPct => $base) {
            $tarPct   = $tarifaMap[$codPct] ?? 0.0;
            $tarLabel = $tarPct == (int)$tarPct ? (string)(int)$tarPct : number_format($tarPct, 2);
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, "SUBTOTAL {$tarLabel}%", $base);
            $yTot += $lh;
        }
        $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'SUBTOTAL NO OBJETO DE IVA', $noObjIva);
        $yTot += $lh;
        $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'SUBTOTAL EXENTO DE IVA', $exentoIva);
        $yTot += $lh;
        $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'SUBTOTAL SIN IMPUESTOS', $subtotalSinImp);
        $yTot += $lh;
        $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'TOTAL DESCUENTO', $totalDcto);
        $yTot += $lh;
        $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'ICE', $totalIce);
        $yTot += $lh;

        foreach ($ivaMap as $codPct => $ivaVal) {
            $tarPct   = $tarifaMap[$codPct] ?? 0.0;
            $tarLabel = $tarPct == (int)$tarPct ? (string)(int)$tarPct : number_format($tarPct, 2);
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, "IVA {$tarLabel}%", $ivaVal);
            $yTot += $lh;
        }

        $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'PROPINA', $propina);
        $yTot += $lh;

        // Otros rubros de terceros (<otrosRubrosTerceros>): una fila por rubro con su
        // concepto, como en el RIDE del emisor. Solo cuando la factura los trae.
        if ($otrosRubros > 0) {
            $filas = $otrosRubrosItems !== []
                ? $otrosRubrosItems
                : [['concepto' => 'OTROS RUBROS DE TERCEROS', 'total' => $otrosRubros]];
            foreach ($filas as $rubro) {
                $concepto = strtoupper(trim((string) ($rubro['concepto'] ?? '')));
                if ($concepto === '') $concepto = 'OTROS RUBROS DE TERCEROS';
                if (mb_strlen($concepto) > 30) $concepto = mb_substr($concepto, 0, 29) . '…';
                $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, $concepto, (float) ($rubro['total'] ?? 0));
                $yTot += $lh;
            }
        }

        // VALOR TOTAL
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->SetFillColor(210, 210, 210);
        $pdf->SetXY($totX, $yTot);
        $pdf->Cell($lblW, $lh, 'VALOR TOTAL', 1, 0, 'L', true);
        $pdf->Cell($valW, $lh, number_format($total, 2), 1, 1, 'R', true);
        $yTot += $lh;

        // Valores recaudados por cuenta de terceros (planillas de luz/agua: contribucion
        // bomberos, tasa de basura). Van DESPUES del VALOR TOTAL a proposito: no forman
        // parte del importe declarado al SRI, pero si de lo que se paga en ventanilla.
        // Solo se imprimen cuando la factura los trae.
        $terceros = (float) ($cab['total_terceros'] ?? 0);
        if ($terceros > 0) {
            $pdf->SetFont('helvetica', '', 7.5);
            $pdf->SetFillColor(255, 255, 255);
            $pdf->SetXY($totX, $yTot);
            $pdf->Cell($lblW, $lh, 'VALORES DE TERCEROS', 1, 0, 'L', true);
            $pdf->Cell($valW, $lh, number_format($terceros, 2), 1, 1, 'R', true);
            $yTot += $lh;

            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetFillColor(210, 210, 210);
            $pdf->SetXY($totX, $yTot);
            $pdf->Cell($lblW, $lh, 'TOTAL A PAGAR', 1, 0, 'L', true);
            $pdf->Cell($valW, $lh, number_format($total + $terceros, 2), 1, 1, 'R', true);
            $yTot += $lh;
        }

        // ── Columna izquierda: Información Adicional + Observaciones + Pagos ───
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

        if (!empty($pagos)) {
            $yIzq += 1;
            $wNombre = $izqW - 28 - 22 - 22;
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->SetFillColor(230, 230, 230);
            $pdf->SetXY($mL, $yIzq);
            $pdf->Cell($wNombre, $lh, 'Forma de pago', 1, 0, 'C', true);
            $pdf->Cell(28, $lh, 'Valor',        1, 0, 'C', true);
            $pdf->Cell(22, $lh, 'Días Crédito', 1, 0, 'C', true);
            $pdf->Cell(22, $lh, 'Plazo',        1, 1, 'C', true);
            $yIzq += $lh;

            $pdf->SetFont('helvetica', '', 7);
            $pdf->SetFillColor(255, 255, 255);
            foreach ($pagos as $p) {
                $nombreP = $p['forma_pago_nombre'] ?? ($p['nombre_forma_pago'] ?? ($p['forma_pago'] ?? ''));
                $valorP  = number_format((float)($p['total'] ?? 0), 2);
                $dias    = (int)($p['plazo'] ?? 0);
                $unidad  = trim($p['unidad_tiempo'] ?? 'dias');
                $plazoLbl = $dias > 0 ? $dias . ' ' . $unidad : '—';
                $diasLbl  = $dias > 0 ? (string)$dias : '0';

                $numLines = $pdf->getNumLines($nombreP, $wNombre);
                if ($numLines < 1) $numLines = 1;
                $rowH = $numLines * $lh;

                $pdf->SetXY($mL, $yIzq);
                $pdf->MultiCell($wNombre, $rowH, $nombreP, 1, 'L', false, 0);
                $pdf->Cell(28, $rowH, $valorP,  1, 0, 'R');
                $pdf->Cell(22, $rowH, $diasLbl, 1, 0, 'C');
                $pdf->Cell(22, $rowH, $plazoLbl, 1, 1, 'C');
                $yIzq += $rowH;
            }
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

    private function numeroDocumento(array $cab): string
    {
        $est = str_pad((string)($cab['establecimiento_prov'] ?? '001'), 3, '0', STR_PAD_LEFT);
        $pto = str_pad((string)($cab['punto_emision_prov']   ?? '001'), 3, '0', STR_PAD_LEFT);
        $sec = str_pad((string)($cab['secuencial_prov']      ?? '000000001'), 9, '0', STR_PAD_LEFT);
        return "{$est}-{$pto}-{$sec}";
    }

    private function formatearFecha($fecha): string
    {
        $fecha = trim((string)$fecha);
        if ($fecha === '') return '';
        $ts = strtotime($fecha);
        return $ts ? date('d/m/Y', $ts) : $fecha;
    }
}
