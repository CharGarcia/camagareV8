<?php
declare(strict_types=1);

namespace App\Services\modulos;

/**
 * Genera el PDF de la Liquidación de Compra de Bienes y Prestación de Servicios
 * (SRI codDoc = 03). Usa TCPDF — mismo patrón/diseño que RetencionCompraPdfService
 * y FacturaVentaPdfService (encabezado con logo, RUC, autorización, clave y barcode).
 *
 * @param array $cabecera       Fila de getPorId() (con joins de proveedor y sustento)
 * @param array $detalles       Filas de liquidaciones_detalle, cada una con clave 'impuestos'
 * @param array $pagos          Filas de liquidaciones_pagos
 * @param array $infoAdicional  Filas de liquidaciones_adicional
 * @param array $empresa        Fila de empresas (enriquecida con logo/direcciones del establecimiento)
 */
class LiquidacionCompraPdfService
{
    private const MARGEN_H = 10;
    private const FUENTE   = 'helvetica';

    // ── Descarga directa ─────────────────────────────────────────

    public function generar(array $cabecera, array $detalles, array $pagos, array $infoAdicional, array $empresa): void
    {
        $pdf = $this->construir($cabecera, $detalles, $pagos, $infoAdicional, $empresa);
        $num = str_pad((string)($cabecera['establecimiento'] ?? '001'), 3, '0', STR_PAD_LEFT) . '-'
             . str_pad((string)($cabecera['punto_emision']   ?? '001'), 3, '0', STR_PAD_LEFT) . '-'
             . str_pad((string)($cabecera['secuencial']       ?? ''),   9, '0', STR_PAD_LEFT);
        $pdf->Output('Liquidacion_' . $num . '.pdf', 'D');
    }

    // ── Retornar bytes (para adjuntar en correo) ─────────────────

    public function generarBytes(array $cabecera, array $detalles, array $pagos, array $infoAdicional, array $empresa): string
    {
        $pdf = $this->construir($cabecera, $detalles, $pagos, $infoAdicional, $empresa);
        return $pdf->Output('liquidacion.pdf', 'S');
    }

    // ── Constructor interno ──────────────────────────────────────

    private function construir(array $cabecera, array $detalles, array $pagos, array $infoAdicional, array $empresa): \TCPDF
    {
        // RUC del proveedor del sistema (Res. NAC-DGERCGC26-00000027): ya viene
        // guardado en $infoAdicional desde LiquidacionCompraService::crear() para
        // los documentos nuevos; no se inyecta aquí para no aplicarlo a los ya emitidos.

        require_once MVC_ROOT . '/vendor/autoload.php';

        $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Sistema');
        $pdf->SetAuthor($empresa['nombre'] ?? '');
        $pdf->SetTitle('Liquidación de Compra');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(self::MARGEN_H, self::MARGEN_H, self::MARGEN_H);
        $pdf->SetAutoPageBreak(true, self::MARGEN_H);
        $pdf->AddPage();

        $this->dibujarEncabezado($pdf, $cabecera, $empresa);
        $this->dibujarProveedor($pdf, $cabecera);
        $this->dibujarDetalles($pdf, $detalles, $empresa);
        $this->dibujarPie($pdf, $cabecera, $detalles, $pagos, $infoAdicional);

        return $pdf;
    }

    // ── Encabezado: empresa + datos comprobante (mismo diseño que retención/factura) ──

    private function dibujarEncabezado(\TCPDF $pdf, array $cab, array $emp): void
    {
        $mL       = self::MARGEN_H;
        $contentW = $pdf->getPageWidth() - 2 * self::MARGEN_H; // 190mm
        $izqW     = 85;
        $derW     = $contentW - $izqW - 2;   // 103mm
        $derX     = $mL + $izqW + 2;

        $yTop           = 8;
        $yLogo          = $yTop;
        $boxHeight      = 73.5;
        $logoAreaHeight = $boxHeight * 0.40;

        // Resolver ruta del logo (mismo criterio que factura/retención)
        $logoPath = '';
        $rutasPosibles = [];
        if (!empty($emp['logo_ruta'])) $rutasPosibles[] = $emp['logo_ruta'];
        if (!empty($emp['logo']))      $rutasPosibles[] = $emp['logo'];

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
            $pdf->SetFont(self::FUENTE, 'B', 18);
            $pdf->SetTextColor(160, 160, 160);
            $pdf->SetXY($mL + 2, $yLogo + ($logoAreaHeight / 2) - 5);
            $pdf->Cell($izqW - 4, 15, 'SIN LOGO', 0, 1, 'C');
            $pdf->SetTextColor(0, 0, 0);
        }

        $yTopIzqBox = $yLogo + $logoAreaHeight;

        // ── Caja izquierda (contenido) ───────────────────────────────────────
        $yIzq = $yTopIzqBox + 3;

        $nomComercial = trim($emp['nombre_comercial'] ?? '');
        $nomRazon     = trim($emp['nombre'] ?? '');
        if ($nomComercial) {
            $pdf->SetFont(self::FUENTE, 'B', 9);
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->MultiCell($izqW - 4, 5, $nomComercial, 0, 'L', false, 1);
            $yIzq = $pdf->GetY();
        }
        if ($nomRazon && $nomRazon !== $nomComercial) {
            $pdf->SetFont(self::FUENTE, '', 8);
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->MultiCell($izqW - 4, 4.5, $nomRazon, 0, 'L', false, 1);
            $yIzq = $pdf->GetY();
        }

        // Dirección Matriz
        $dirMat = trim($emp['direccion_matriz'] ?? $emp['direccion'] ?? '');
        if ($dirMat) {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont(self::FUENTE, 'B', 7);
            $pdf->Cell(22, 4, 'Dirección Matriz:', 0, 0, 'L');
            $pdf->SetFont(self::FUENTE, '', 7);
            $pdf->MultiCell($izqW - 26, 4, $dirMat, 0, 'L', false, 1);
            $yIzq = $pdf->GetY();
        }

        // Dirección Sucursal
        $dirSuc = trim($emp['direccion_establecimiento'] ?? $emp['direccion_sucursal'] ?? '');
        if (empty($dirSuc)) $dirSuc = trim($emp['direccion'] ?? '');
        if ($dirSuc && $dirSuc !== $dirMat) {
            $yBefore = $pdf->GetY();
            $pdf->SetXY($mL + 2, $yBefore);
            $pdf->SetFont(self::FUENTE, 'B', 7);
            $pdf->MultiCell(20, 3.5, "Dirección\nSucursal:", 0, 'L', false, 1);
            $yAfterLabel = $pdf->GetY();
            $pdf->SetXY($mL + 22, $yBefore);
            $pdf->SetFont(self::FUENTE, '', 7);
            $pdf->MultiCell($izqW - 24, 3.5, $dirSuc, 0, 'L', false, 1);
            $yIzq = max($yAfterLabel, $pdf->GetY());
        }

        // Correo de la empresa (solo si existe), debajo de Dirección Sucursal
        $correoEmp = trim((string)($emp['mail'] ?? $emp['email'] ?? $emp['correo'] ?? ''));
        if ($correoEmp !== '') {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont(self::FUENTE, 'B', 7);
            $pdf->MultiCell(20, 3.5, "Correo:", 0, 'L', false, 1);
            $yLbl = $pdf->GetY();
            $pdf->SetXY($mL + 22, $yIzq);
            $pdf->SetFont(self::FUENTE, '', 7);
            $pdf->MultiCell($izqW - 24, 3.5, $correoEmp, 0, 'L', false, 1);
            $yIzq = max($yLbl, $pdf->GetY());
        }

        // Teléfono de la empresa (solo si existe)
        $telEmp = trim((string)($emp['telefono'] ?? ''));
        if ($telEmp !== '') {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont(self::FUENTE, 'B', 7);
            $pdf->MultiCell(20, 3.5, "Teléfono:", 0, 'L', false, 1);
            $yLbl = $pdf->GetY();
            $pdf->SetXY($mL + 22, $yIzq);
            $pdf->SetFont(self::FUENTE, '', 7);
            $pdf->MultiCell($izqW - 24, 3.5, $telEmp, 0, 'L', false, 1);
            $yIzq = max($yLbl, $pdf->GetY());
        }

        // Contribuyente Especial
        $resCont = trim((string)($emp['resolucion_contribuyente'] ?? $emp['contribuyente_especial'] ?? ''));
        if ($resCont) {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont(self::FUENTE, '', 7.5);
            $pdf->Cell(30, 4.5, 'Contribuyente Especial', 0, 0, 'L');
            $pdf->SetFont(self::FUENTE, 'B', 7.5);
            $pdf->Cell($izqW - 32, 4.5, $resCont, 0, 1, 'L');
            $yIzq = $pdf->GetY();
        }

        // Obligado a llevar contabilidad
        $oblStr  = strtoupper(trim((string)($emp['obligado_contabilidad'] ?? 'NO')));
        $oblabel = ($oblStr === 'SI' || $oblStr === '1' || $oblStr === 'TRUE') ? 'SI' : 'NO';
        $pdf->SetXY($mL + 2, $yIzq);
        $pdf->SetFont(self::FUENTE, '', 7.5);
        $pdf->Cell(55, 4.5, 'OBLIGADO A LLEVAR CONTABILIDAD', 0, 0, 'L');
        $pdf->SetFont(self::FUENTE, 'B', 7.5);
        $pdf->Cell($izqW - 57, 4.5, $oblabel, 0, 1, 'L');
        $yIzq = $pdf->GetY() + 1;

        // Agente de Retención
        $agenteRet = \App\Helpers\SriEmisorHelper::agenteRetencionNumero($emp);
        if ($agenteRet !== '') {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont(self::FUENTE, '', 7.5);
            $pdf->Cell(55, 4.5, 'Agente de Retención Resolución No.', 0, 0, 'L');
            $pdf->SetFont(self::FUENTE, 'B', 7.5);
            $pdf->Cell($izqW - 57, 4.5, $agenteRet, 0, 1, 'L');
            $yIzq = $pdf->GetY() + 1;
        }

        // Régimen RIMPE
        $rimpe = \App\Helpers\SriEmisorHelper::regimenRimpeLeyenda($emp);
        if ($rimpe) {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont(self::FUENTE, 'B', 7.5);
            $pdf->MultiCell($izqW - 4, 4.5, $rimpe, 0, 'L', false, 1);
            $yIzq = $pdf->GetY() + 1;
        }

        $yIzq += 2;

        // ── Caja derecha ──────────────────────────────────────────────────────
        $yDer = $yTop;

        // R.U.C.
        $pdf->SetFont(self::FUENTE, '', 8);
        $pdf->SetXY($derX + 2, $yDer + 2);
        $pdf->Cell(14, 5, 'R.U.C.:', 0, 0, 'L');
        $pdf->SetFont(self::FUENTE, 'B', 8);
        $pdf->Cell($derW - 16, 5, $emp['ruc'] ?? '', 0, 1, 'L');
        $yDer += 8;

        // Título del comprobante (nombre oficial SRI para codDoc 03)
        $pdf->SetFont(self::FUENTE, 'B', 9.5);
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->MultiCell($derW - 4, 4.8, 'LIQUIDACIÓN DE COMPRA DE BIENES Y PRESTACIÓN DE SERVICIOS', 0, 'L', false, 1);
        $yDer = $pdf->GetY() + 1;

        // Número
        $num = str_pad((string)($cab['establecimiento'] ?? '001'), 3, '0', STR_PAD_LEFT) . '-'
             . str_pad((string)($cab['punto_emision']   ?? '001'), 3, '0', STR_PAD_LEFT) . '-'
             . str_pad((string)($cab['secuencial'] ?? ''), 9, '0', STR_PAD_LEFT);
        $pdf->SetFont(self::FUENTE, '', 8);
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->Cell(7, 5, 'No.', 0, 0, 'L');
        $pdf->Cell($derW - 9, 5, $num, 0, 1, 'L');
        $yDer += 6;

        // NÚMERO DE AUTORIZACIÓN
        $pdf->SetFont(self::FUENTE, '', 7.5);
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->Cell($derW - 4, 4.5, 'NÚMERO DE AUTORIZACIÓN', 0, 1, 'L');
        $yDer += 5;

        // Clave de acceso / autorización como texto
        $claveAcceso = trim((string)($cab['numero_autorizacion'] ?? '')) ?: trim((string)($cab['clave_acceso'] ?? ''));
        if ($claveAcceso) {
            $pdf->SetFont(self::FUENTE, '', 7);
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->MultiCell($derW - 4, 4, $claveAcceso, 0, 'L', false, 1);
            $yDer = $pdf->GetY() + 1;
        }

        // Fecha y hora de autorización
        if (!empty($cab['fecha_autorizacion'])) {
            $fa = date('d/m/Y H:i:s', strtotime($cab['fecha_autorizacion']));
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->SetFont(self::FUENTE, '', 7.5);
            $pdf->Cell(32, 4.5, 'FECHA Y HORA', 0, 0, 'L');
            $pdf->Cell($derW - 34, 4.5, $fa, 0, 1, 'L');
            $yDer += 4.5;
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->Cell(32, 4.5, 'AUTORIZACIÓN:', 0, 1, 'L');
            $yDer += 4.5;
        }

        // Ambiente
        $tipoAmb  = (string)($cab['tipo_ambiente'] ?? $emp['tipo_ambiente'] ?? '1');
        $ambiente = ($tipoAmb === '2') ? 'PRODUCCIÓN' : 'PRUEBAS';
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->SetFont(self::FUENTE, '', 7.5);
        $pdf->Cell(22, 4.5, 'AMBIENTE:', 0, 0, 'L');
        $pdf->SetFont(self::FUENTE, 'B', 7.5);
        $pdf->Cell($derW - 24, 4.5, $ambiente, 0, 1, 'L');
        $yDer += 4.5;

        // Emisión
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->SetFont(self::FUENTE, '', 7.5);
        $pdf->Cell(22, 4.5, 'EMISIÓN:', 0, 0, 'L');
        $pdf->SetFont(self::FUENTE, 'B', 7.5);
        $pdf->Cell($derW - 24, 4.5, 'NORMAL', 0, 1, 'L');
        $yDer += 5;

        // CLAVE DE ACCESO (etiqueta + barcode)
        $claveBarcode = trim((string)($cab['clave_acceso'] ?? ''));
        if ($claveBarcode) {
            $pdf->SetFont(self::FUENTE, '', 7.5);
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->Cell($derW - 4, 4.5, 'CLAVE DE ACCESO', 0, 1, 'L');
            $yDer += 5;

            $barcodeH = 12;
            $pdf->write1DBarcode(
                $claveBarcode, 'C128', $derX + 2, $yDer, $derW - 1, $barcodeH, 0.4,
                ['position' => 'R', 'text' => false, 'stretcharray' => '', 'stretch' => true], 'N'
            );
            $yDer += $barcodeH + 1;
            $pdf->SetFont(self::FUENTE, '', 5.5);
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->Cell($derW - 4, 3.5, $claveBarcode, 0, 1, 'C');
            $yDer += 4;
        }

        $yDer += 2;

        // ── Bordes (alineados al fondo) ───────────────────────────────────────
        $yBottom = max($yIzq, $yDer);
        $pdf->RoundedRect($mL, $yTopIzqBox, $izqW, $yBottom - $yTopIzqBox, 3, '1111', 'D');
        $pdf->RoundedRect($derX, $yTop, $derW, $yBottom - $yTop, 3, '1111', 'D');

        $pdf->SetXY($mL, $yBottom + 3);
    }

    // ── Datos del proveedor ──────────────────────────────────────

    private function dibujarProveedor(\TCPDF $pdf, array $cab): void
    {
        $pageW = $pdf->getPageWidth() - 2 * self::MARGEN_H;
        $x     = self::MARGEN_H;
        $y     = $pdf->GetY();

        $pdf->SetXY($x, $y);
        $pdf->SetFont(self::FUENTE, 'B', 8);
        $pdf->SetFillColor(240, 240, 240);
        $pdf->Cell($pageW, 5, 'DATOS DEL PROVEEDOR', 1, 1, 'C', true);

        $pdf->SetFont(self::FUENTE, '', 7.5);
        $halfW = $pageW / 2;

        $pdf->SetX($x);
        $pdf->Cell($halfW * 0.35, 4.5, 'Razón Social:', 'LB', 0, 'L');
        $pdf->Cell($halfW * 0.65, 4.5, $cab['proveedor_nombre'] ?? '', 'RB', 0, 'L');
        $pdf->Cell($halfW * 0.35, 4.5, 'Identificación:', 'LB', 0, 'L');
        $pdf->Cell($halfW * 0.65, 4.5, $cab['proveedor_ruc'] ?? '', 'RB', 1, 'L');

        $pdf->SetX($x);
        $pdf->Cell($pageW * 0.175, 4.5, 'Fecha Emisión:', 'LB', 0, 'L');
        $fe = !empty($cab['fecha_emision']) ? date('d/m/Y', strtotime($cab['fecha_emision'])) : '';
        $pdf->Cell($pageW * 0.325, 4.5, $fe, 'B', 0, 'L');
        $pdf->Cell($pageW * 0.175, 4.5, 'Dirección:', 'LB', 0, 'L');
        $pdf->Cell($pageW * 0.325, 4.5, $cab['proveedor_direccion'] ?? '', 'RB', 1, 'L');

        $pdf->Ln(2);
    }

    // ── Tabla de detalles ────────────────────────────────────────

    private function dibujarDetalles(\TCPDF $pdf, array $detalles, array $emp): void
    {
        $decCant   = max(0, min(6, (int)($emp['decimales_cantidad'] ?? 2)));
        $decPrecio = max(0, min(6, (int)($emp['decimales_precio']   ?? 2)));

        $pageW = $pdf->getPageWidth() - 2 * self::MARGEN_H;
        $x     = self::MARGEN_H;

        $pdf->SetX($x);
        $pdf->SetFont(self::FUENTE, 'B', 8);
        $pdf->SetFillColor(240, 240, 240);
        $pdf->Cell($pageW, 5, 'DETALLE', 1, 1, 'C', true);

        // "Det. Adicional" solo se dibuja si algún ítem trae información (mismo
        // criterio que la factura). En el XML del SRI el dato sí viaja siempre que exista.
        $hayDetalle = false;
        foreach ($detalles as $d) {
            if (trim((string)($d['info_adicional'] ?? '')) !== '') { $hayDetalle = true; break; }
        }

        // Anchos como en el PDF de Factura de Venta: el código y las cifras se miden
        // con su CONTENIDO real (entre un ancho base y un tope) y la Descripción se
        // queda con todo lo que sobra. Antes eran porcentajes fijos: el código se
        // partía a mitad de palabra y la descripción quedaba angosta mientras las
        // columnas de números tenían espacio de más.
        $pdf->SetFont(self::FUENTE, '', 7);
        $fmt = [
            'codigo' => fn($d) => trim((string)($d['codigo_principal'] ?? '')),
            'cant'   => fn($d) => number_format((float)($d['cantidad'] ?? 0), $decCant),
            'precio' => fn($d) => number_format((float)($d['precio_unitario'] ?? 0), $decPrecio),
            'descto' => fn($d) => number_format((float)($d['descuento'] ?? 0), 2),
            'total'  => fn($d) => number_format((float)($d['precio_total_sin_impuesto'] ?? 0), 2),
        ];
        // [base, tope] en mm. El base deja caber el título de la columna.
        $limites = ['codigo' => [16.0, 42.0], 'cant' => [13.0, 26.0], 'precio' => [17.0, 30.0], 'descto' => [14.0, 24.0], 'total' => [19.0, 30.0]];
        $anchos = [];
        foreach ($limites as $k => [$base, $tope]) {
            $wTexto = 0.0;
            foreach ($detalles as $d) {
                $wTexto = max($wTexto, $pdf->GetStringWidth($fmt[$k]($d)));
            }
            // +2 mm: relleno izquierdo/derecho de la celda.
            $anchos[$k] = round(max($base, min($tope, $wTexto + 2.0)), 1);
        }
        if ($hayDetalle) {
            $anchos['deta'] = round($pageW * 0.18, 1);
        }
        // Piso de la descripción: si el código se llevó demasiado, se le devuelve.
        $minDesc = 45.0;
        $resto   = $pageW - array_sum($anchos);
        if ($resto < $minDesc) {
            $anchos['codigo'] = max($limites['codigo'][0], $anchos['codigo'] - ($minDesc - $resto));
            $resto = $pageW - array_sum($anchos);
        }
        $anchos['desc'] = $resto;

        // Encabezado de la tabla. Se encapsula porque hay que repetirlo al inicio de cada
        // página cuando el detalle no cabe en una sola.
        $dibujarCabeceraTabla = function () use ($pdf, $x, $anchos, $hayDetalle): void {
            $pdf->SetFont(self::FUENTE, 'B', 7);
            $pdf->SetFillColor(220, 220, 220);
            $pdf->SetX($x);
            $pdf->Cell($anchos['codigo'], 5, 'CÓDIGO',        1, 0, 'C', true);
            $pdf->Cell($anchos['desc'],   5, 'DESCRIPCIÓN',   1, 0, 'C', true);
            if ($hayDetalle) {
                $pdf->Cell($anchos['deta'], 5, 'DET. ADICIONAL', 1, 0, 'C', true);
            }
            $pdf->Cell($anchos['cant'],   5, 'CANT.',         1, 0, 'C', true);
            $pdf->Cell($anchos['precio'], 5, 'P. UNIT.',      1, 0, 'R', true);
            $pdf->Cell($anchos['descto'], 5, 'DESC.',         1, 0, 'R', true);
            $pdf->Cell($anchos['total'],  5, 'SUBTOTAL',      1, 1, 'R', true);

            $pdf->SetFont(self::FUENTE, '', 7);
            $pdf->SetFillColor(255, 255, 255);
        };

        $dibujarCabeceraTabla();
        $limiteY = $pdf->getPageHeight() - $pdf->getBreakMargin();

        foreach ($detalles as $d) {
            $codigo = trim((string)($d['codigo_principal'] ?? ''));
            $desc   = (string)($d['descripcion'] ?? '');
            $deta   = $hayDetalle ? trim((string)($d['info_adicional'] ?? '')) : '';

            // Alto de la fila = alto REAL del texto más largo (descripción o detalle
            // adicional), como en la factura. La estimación por número de caracteres
            // que había antes dejaba filas con espacio en blanco de sobra.
            $h = max(
                4.5,
                $pdf->getStringHeight($anchos['desc'], $desc, false, true, null, 1),
                $hayDetalle ? $pdf->getStringHeight($anchos['deta'], $deta, false, true, null, 1) : 0
            );

            // Salto de página CONTROLADO. Sin esto, la fila que no cabía se partía entre
            // dos páginas y el SetY() del final —calculado con la Y de la página anterior—
            // dejaba el cursor al fondo de la nueva, así que cada línea siguiente abría
            // otra página casi vacía (41 líneas daban 5 páginas; 80, 44).
            if ($pdf->GetY() + $h > $limiteY) {
                $pdf->AddPage();
                $dibujarCabeceraTabla();
            }

            $pdf->SetX($x);
            $yBefore = $pdf->GetY();

            // Código y cifras en una sola línea, centrados en alto; stretch = 1: si aun
            // con el tope no caben, TCPDF los condensa dentro de su celda (se ven
            // completos y no se parten ni pisan la columna vecina). Descripción y
            // detalle adicional, en varias líneas centradas en alto.
            $pdf->Cell($anchos['codigo'], $h, $codigo, 1, 0, 'C', false, '', 1);
            $pdf->MultiCell($anchos['desc'], $h, $desc, 1, 'L', false, 0, '', '', true, 0, false, true, $h, 'M');
            if ($hayDetalle) {
                $pdf->MultiCell($anchos['deta'], $h, $deta, 1, 'L', false, 0, '', '', true, 0, false, true, $h, 'M');
            }
            $pdf->Cell($anchos['cant'],   $h, $fmt['cant']($d),   1, 0, 'C', false, '', 1);
            $pdf->Cell($anchos['precio'], $h, $fmt['precio']($d), 1, 0, 'R', false, '', 1);
            $pdf->Cell($anchos['descto'], $h, $fmt['descto']($d), 1, 0, 'R', false, '', 1);
            $pdf->Cell($anchos['total'],  $h, $fmt['total']($d),  1, 1, 'R', false, '', 1);

            $pdf->SetY(max($pdf->GetY(), $yBefore + $h));
        }

        $pdf->Ln(2);
    }

    // ── Pie: dos columnas — izquierda (Info Adicional + Observaciones +
    //    Forma de pago) / derecha (totales), mismo diseño que factura de venta ──

    private function dibujarPie(\TCPDF $pdf, array $cab, array $detalles, array $pagos, array $infoAdicional): void
    {
        $mL = self::MARGEN_H;
        $cW = $pdf->getPageWidth() - 2 * self::MARGEN_H;

        // Agrupar por concepto de IVA (codigo_porcentaje del SRI), con la MISMA
        // lógica que el XML/RIDE de factura: la tarifa 0 puede ser 0% (0),
        // No Objeto (6) o Exento (7) — son tipos distintos, no el mismo subtotal.
        $subtotMap = []; // codigo_porcentaje => base imponible (SUBTOTAL X%)
        $ivaMap    = []; // codigo_porcentaje => valor IVA
        $tarifaMap = []; // codigo_porcentaje => tarifa numérica (para la etiqueta)
        $noObjIva  = 0.0;
        $exentoIva = 0.0;
        foreach ($detalles as $d) {
            foreach ($d['impuestos'] ?? [] as $imp) {
                if ((int)($imp['codigo_impuesto'] ?? 0) !== 2) continue; // solo IVA
                $tar  = (float)($imp['tarifa'] ?? 0);
                $base = (float)($imp['base_imponible'] ?? 0);
                $val  = (float)($imp['valor'] ?? 0);

                // Para tarifa > 0 el código se deriva de la tarifa real (evita códigos
                // desactualizados); para tarifa 0 se respeta el guardado (0/6/7).
                $codPct = $tar > 0
                    ? \App\Helpers\SriIvaHelper::codigoPorcentaje($tar)
                    : (string)($imp['codigo_porcentaje'] ?? '0');

                if ($codPct === '6') {            // No objeto de IVA
                    $noObjIva += $base;
                } elseif ($codPct === '7') {      // Exento de IVA
                    $exentoIva += $base;
                } else {                          // 0%, 5%, 15%, ...
                    $subtotMap[$codPct] = ($subtotMap[$codPct] ?? 0.0) + $base;
                    $ivaMap[$codPct]    = ($ivaMap[$codPct]    ?? 0.0) + $val;
                    $tarifaMap[$codPct] = $tar;
                }
            }
        }
        ksort($subtotMap);
        ksort($ivaMap);

        $subtotalSinImp = (float)($cab['total_sin_impuestos'] ?? (array_sum($subtotMap) + $noObjIva + $exentoIva));
        $totalDcto      = (float)($cab['total_descuento'] ?? 0);

        // Los IVA por concepto se muestran a centavos y se concilian con el VALOR TOTAL
        // del documento, para que SUBTOTAL + IVA sea exactamente el TOTAL impreso. Hace
        // falta para las liquidaciones emitidas antes de que el cálculo se centralizara
        // en el service, cuyo IVA quedó guardado sin redondear. El desfase solo se
        // absorbe si es de centavos: una diferencia mayor es otro problema y debe verse.
        $ivaMap = array_map(fn($v) => round((float)$v, 2), $ivaMap);
        if (isset($cab['importe_total'], $cab['total_sin_impuestos']) && $ivaMap) {
            $desfase = round((float)$cab['importe_total'] - $subtotalSinImp - array_sum($ivaMap), 2);
            if (abs($desfase) >= 0.01 && abs($desfase) <= 0.05) {
                $kMax = array_keys($ivaMap, max($ivaMap))[0];
                $ivaMap[$kMax] = round($ivaMap[$kMax] + $desfase, 2);
            }
        }
        $totalIva = round(array_sum($ivaMap), 2);
        $total    = (float)($cab['importe_total'] ?? ($subtotalSinImp + $totalIva));

        // Layout de dos columnas (igual que factura).
        $totW    = 72;
        $izqW    = $cW - $totW - 2;
        $totX    = $mL + $izqW + 2;
        $lh      = 5;
        $lblW    = 54;
        $valW    = $totW - $lblW;
        $etiqW   = 40;                     // Información Adicional: etiqueta | valor
        $valIW   = $izqW - $etiqW;
        $wNombre = $izqW - 28 - 22 - 22;   // Forma de pago: nombre | valor | días | plazo

        // El pie no se parte entre dos páginas: si no cabe entero —la más alta de sus dos
        // columnas— en lo que queda de página, empieza en la siguiente. Antes solo se miraba
        // si arrancaba por debajo de 230 mm: un pie más alto que el hueco se salía de la
        // página y, como sus celdas se colocan con SetXY y una Y fija, las que no cabían
        // abrían páginas nuevas de a una.
        $filasTot = count($subtotMap) + count($ivaMap) + ($noObjIva > 0 ? 1 : 0) + ($exentoIva > 0 ? 1 : 0)
                  + 3; // SUBTOTAL SIN IMPUESTOS, TOTAL DESCUENTO y VALOR TOTAL
        $altoPie  = max($filasTot * $lh, $this->altoColumnaIzquierda($pdf, $cab, $pagos, $infoAdicional, $izqW, $valIW, $wNombre, $lh));
        $y = $pdf->GetY() + 1;
        if ($y + $altoPie > $pdf->getPageHeight() - $pdf->getBreakMargin()) {
            $pdf->AddPage();
            $y = 12;
        }

        // ── Columna derecha: totales ──────────────────────────────────────────
        $yTot = $y;
        $pdf->SetLineWidth(0.3);

        // Subtotales por concepto de IVA (etiqueta con la tarifa real).
        foreach ($subtotMap as $codPct => $base) {
            $lbl = 'SUBTOTAL ' . self::tarLabel($tarifaMap[$codPct] ?? 0.0) . '%';
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, $lbl, $base);
            $yTot += $lh;
        }
        if ($noObjIva > 0) {
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'SUBTOTAL NO OBJETO DE IVA', $noObjIva);
            $yTot += $lh;
        }
        if ($exentoIva > 0) {
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'SUBTOTAL EXENTO DE IVA', $exentoIva);
            $yTot += $lh;
        }
        $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'SUBTOTAL SIN IMPUESTOS', $subtotalSinImp);
        $yTot += $lh;
        $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, 'TOTAL DESCUENTO', $totalDcto);
        $yTot += $lh;
        // IVA por concepto (etiqueta con la tarifa real).
        foreach ($ivaMap as $codPct => $val) {
            $lbl = 'IVA ' . self::tarLabel($tarifaMap[$codPct] ?? 0.0) . '%';
            $this->filaTotales($pdf, $totX, $yTot, $lblW, $valW, $lh, $lbl, $val);
            $yTot += $lh;
        }
        // VALOR TOTAL (negrita, con fondo)
        $pdf->SetFont(self::FUENTE, 'B', 8);
        $pdf->SetFillColor(210, 210, 210);
        $pdf->SetXY($totX, $yTot);
        $pdf->Cell($lblW, $lh, 'VALOR TOTAL', 1, 0, 'L', true);
        $pdf->Cell($valW, $lh, number_format($total, 2), 1, 1, 'R', true);
        $yTot += $lh;

        // ── Columna izquierda: Info Adicional + Observaciones + Forma de pago ──
        $yIzq = $y;

        // Información Adicional
        if (!empty($infoAdicional)) {
            $pdf->SetFont(self::FUENTE, 'B', 7.5);
            $pdf->SetFillColor(230, 230, 230);
            $pdf->SetXY($mL, $yIzq);
            $pdf->Cell($izqW, $lh, 'Información Adicional', 1, 1, 'C', true);
            $yIzq += $lh;

            $pdf->SetFillColor(255, 255, 255);
            foreach ($infoAdicional as $info) {
                if (empty($info['nombre']) && ($info['valor'] ?? '') === '') continue;
                $pdf->SetXY($mL, $yIzq);
                $pdf->SetFont(self::FUENTE, 'B', 7);
                $pdf->Cell($etiqW, $lh, (string)($info['nombre'] ?? ''), 1, 0, 'L');
                $pdf->SetFont(self::FUENTE, '', 7);
                $pdf->MultiCell($valIW, $lh, (string)($info['valor'] ?? ''), 1, 'L', false, 1);
                $yIzq = $pdf->GetY();
            }
        }

        // Observaciones
        if (!empty($cab['observaciones'])) {
            $yIzq += 1;
            $pdf->SetFont(self::FUENTE, 'B', 7.5);
            $pdf->SetFillColor(230, 230, 230);
            $pdf->SetXY($mL, $yIzq);
            $pdf->Cell($izqW, $lh, 'Observaciones', 1, 1, 'C', true);
            $yIzq += $lh;
            $pdf->SetFont(self::FUENTE, '', 7);
            $pdf->SetFillColor(255, 255, 255);
            $pdf->SetXY($mL, $yIzq);
            $pdf->MultiCell($izqW, 4.5, (string)$cab['observaciones'], 1, 'L', false, 1);
            $yIzq = $pdf->GetY();
        }

        // Forma de pago
        if (!empty($pagos)) {
            $yIzq += 1;
            $pdf->SetFont(self::FUENTE, 'B', 7);
            $pdf->SetFillColor(230, 230, 230);
            $pdf->SetXY($mL, $yIzq);
            $pdf->Cell($wNombre, $lh, 'Forma de pago', 1, 0, 'C', true);
            $pdf->Cell(28,       $lh, 'Valor',        1, 0, 'C', true);
            $pdf->Cell(22,       $lh, 'Días Crédito', 1, 0, 'C', true);
            $pdf->Cell(22,       $lh, 'Plazo',        1, 1, 'C', true);
            $yIzq += $lh;

            $pdf->SetFont(self::FUENTE, '', 7);
            $pdf->SetFillColor(255, 255, 255);
            foreach ($pagos as $p) {
                $nombreP  = self::formaPagoLabel((string)($p['forma_pago'] ?? ''));
                $valorP   = number_format((float)($p['total'] ?? 0), 2);
                $dias     = (int)($p['plazo'] ?? 0);
                $unidad   = trim((string)($p['unidad_tiempo'] ?? 'dias'));
                $plazoLbl = $dias > 0 ? $dias . ' ' . $unidad : '—';
                $diasLbl  = $dias > 0 ? (string)$dias : '0';

                $numLines = max(1, $pdf->getNumLines($nombreP, $wNombre));
                $rowH     = $numLines * $lh;

                $pdf->SetXY($mL, $yIzq);
                $pdf->MultiCell($wNombre, $rowH, $nombreP, 1, 'L', false, 0);
                $pdf->Cell(28, $rowH, $valorP,   1, 0, 'R');
                $pdf->Cell(22, $rowH, $diasLbl,  1, 0, 'C');
                $pdf->Cell(22, $rowH, $plazoLbl, 1, 1, 'C');
                $yIzq += $rowH;
            }
        }

        $pdf->SetY(max($yTot, $yIzq) + 2);
    }

    // ── Helpers ──────────────────────────────────────────────────

    private function filaTotales(\TCPDF $pdf, float $x, float $y, float $lblW, float $valW, float $h, string $lbl, float $val): void
    {
        $pdf->SetFont(self::FUENTE, '', 7);
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetXY($x, $y);
        $pdf->Cell($lblW, $h, $lbl, 1, 0, 'L');
        $pdf->Cell($valW, $h, number_format($val, 2), 1, 0, 'R');
    }

    /**
     * Alto de la columna izquierda del pie (información adicional, observaciones y forma
     * de pago), con las mismas medidas con que la dibuja dibujarPie().
     */
    private function altoColumnaIzquierda(\TCPDF $pdf, array $cab, array $pagos, array $infoAdicional, float $izqW, float $valIW, float $wNombre, float $lh): float
    {
        $pdf->SetFont(self::FUENTE, '', 7);
        $alto = 0.0;

        if (!empty($infoAdicional)) {
            $alto += $lh;
            foreach ($infoAdicional as $info) {
                if (empty($info['nombre']) && ($info['valor'] ?? '') === '') continue;
                $alto += max($lh, $pdf->getStringHeight($valIW, (string)($info['valor'] ?? ''), false, true, null, 1));
            }
        }
        if (!empty($cab['observaciones'])) {
            $alto += 1 + $lh + max(4.5, $pdf->getStringHeight($izqW, (string)$cab['observaciones'], false, true, null, 1));
        }
        if (!empty($pagos)) {
            $alto += 1 + $lh;
            foreach ($pagos as $p) {
                $alto += max(1, $pdf->getNumLines(self::formaPagoLabel((string)($p['forma_pago'] ?? '')), $wNombre)) * $lh;
            }
        }

        return $alto;
    }

    /** Etiqueta de tarifa sin decimales si es entera (15, 12, 5), con decimales si no. */
    private static function tarLabel(float $tar): string
    {
        return $tar == (int)$tar ? (string)(int)$tar : number_format($tar, 2);
    }

    private static function formaPagoLabel(string $cod): string
    {
        return match ($cod) {
            '01' => '01 - Sin utilización del sistema financiero',
            '15' => '15 - Compensación de deudas',
            '16' => '16 - Tarjeta de débito',
            '17' => '17 - Dinero electrónico',
            '18' => '18 - Tarjeta prepago',
            '19' => '19 - Tarjeta de crédito',
            '20' => '20 - Otros con utilización del sistema financiero',
            '21' => '21 - Endoso de títulos',
            default => $cod !== '' ? $cod : 'Sin especificar',
        };
    }
}
