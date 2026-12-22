<?php
declare(strict_types=1);

namespace App\Services\modulos;

/**
 * Genera el PDF del Comprobante de Retención en Compras.
 * Usa TCPDF — mismo patrón que FacturaVentaPdfService.
 */
class RetencionCompraPdfService
{
    use \App\Traits\DisenoDocumentoPdfTrait;

    private const MARGEN_H = 10;

    private \TCPDF $pdf;
    private float $marginL  = self::MARGEN_H;
    private float $contentW = 190;

    private function tipoDiseno(): string
    {
        return 'retencion_compra';
    }

    // ── Descarga directa ─────────────────────────────────────────

    public function generar(array $cabecera, array $lineas, array $empresa): void
    {
        $pdf = $this->construir($cabecera, $lineas, $empresa);
        $num = ($cabecera['establecimiento'] ?? '001') . '-'
             . ($cabecera['punto_emision']   ?? '001') . '-'
             . ($cabecera['secuencial']       ?? '000000001');
        $pdf->Output('Retencion_' . $num . '.pdf', 'D');
    }

    // ── Retornar bytes (para guardar en disco) ───────────────────

    public function generarBytes(array $cabecera, array $lineas, array $empresa): string
    {
        $pdf = $this->construir($cabecera, $lineas, $empresa);
        return $pdf->Output('retencion.pdf', 'S');
    }

    // ── Constructor interno ──────────────────────────────────────

    private function construir(array $cabecera, array $lineas, array $empresa): \TCPDF
    {
        require_once MVC_ROOT . '/vendor/autoload.php';

        // Diseño elegido por la empresa (Plantillas PDF → Personalizar).
        $this->cargarDiseno((int)($cabecera['id_empresa'] ?? 0));
        $this->letraPequena();
        if (!$this->ver('observaciones')) {
            $cabecera['observaciones'] = '';
        }
        if (!$this->ver('empresa_correo')) {
            $empresa['mail'] = $empresa['email'] = $empresa['correo'] = '';
        }
        if (!$this->ver('empresa_telefono')) {
            $empresa['telefono'] = '';
        }

        $hoja = $this->prepararHoja();
        $pdf = $this->pdf = new \TCPDF($hoja['orientacion'], 'mm', $hoja['formato'], true, 'UTF-8', false);
        $pdf->SetCreator('Sistema');
        $pdf->SetAuthor($empresa['nombre'] ?? '');
        $pdf->SetTitle('Comprobante de Retención');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(self::MARGEN_H, self::MARGEN_H, self::MARGEN_H);
        $pdf->SetAutoPageBreak(true, self::MARGEN_H);
        $pdf->AddPage();

        $this->dibujarEncabezado($pdf, $cabecera, $empresa);
        $this->dibujarProveedorSustento($pdf, $cabecera);
        $pdf->SetY($this->filaPie($pdf->GetY(), 20)); // el título nunca queda solo al pie
        $this->dibujarLineas($pdf, $lineas);

        $paginaTotales = $pdf->getPage();
        $yTotales      = $pdf->GetY();
        $this->dibujarTotales($pdf, $cabecera, $lineas);

        // Información adicional a la izquierda de los totales, como en la factura y la
        // liquidación. Si los totales saltaron de página, va debajo de ellos.
        $infoAdicional = $this->infoAdicional($cabecera);
        if (!empty($infoAdicional)) {
            $yFinTotales = $pdf->GetY();
            $alLado      = $pdf->getPage() === $paginaTotales;
            $pdf->SetY($alLado ? $yTotales : $yFinTotales);
            $this->dibujarInfoAdicional($pdf, $infoAdicional);
            $yFinInfo = $pdf->GetY() + 3;
            // Seguir debajo del más bajo de los dos bloques (salvo que la propia info
            // haya pasado a otra página: ahí manda su final).
            $pdf->SetY($alLado && $pdf->getPage() === $paginaTotales ? max($yFinInfo, $yFinTotales) : $yFinInfo);
        }

        if (!empty($cabecera['observaciones'])) {
            $this->dibujarObservaciones($pdf, $cabecera['observaciones']);
        }

        // Textos, QR y firmas de la empresa: pasan solos a otra hoja si no caben.
        $this->dibujarExtras($pdf->GetY());
        $this->decorarPaginas();

        return $pdf;
    }

    // ── Encabezado: empresa + datos comprobante (mismo diseño que factura) ──

    private function dibujarEncabezado(\TCPDF $pdf, array $cab, array $emp): void
    {
        [$mL, $izqW, $derX, $derW] = $this->cajasEncabezado($pdf->getPageWidth() - 2 * self::MARGEN_H);

        $yTop           = 8;
        $yLogo          = $yTop;
        $boxHeight      = 73.5;
        $logoAreaHeight = $boxHeight * $this->parteLogo();

        // Resolver ruta del logo (mismo criterio que factura)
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
        // El modelo moderno usa líneas gris claro; el resto, negras.
        $linea = $this->config['modelo'] === 'moderno' ? 185 : 0;
        $pdf->SetDrawColor($linea, $linea, $linea);

        if ($logoPath) {
            $pdf->Image($logoPath, $mL + 2, $yLogo + 2, $izqW - 4, $logoAreaHeight - 4, '', '', '', false, 300, '', false, false, 0, $this->ajusteLogo());
        } elseif (!$this->ver('sin_logo')) {
            $logoAreaHeight = 0; // la caja de la empresa ocupa todo el alto
        } else {
            $pdf->SetFont($this->fuente, 'B', 18);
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
        $dirMat = trim($emp['direccion_matriz'] ?? $emp['direccion'] ?? '');
        if ($dirMat) {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont($this->fuente, 'B', 7);
            $pdf->Cell(22, 4, 'Dirección Matriz:', 0, 0, 'L');
            $pdf->SetFont($this->fuente, '', 7);
            $pdf->MultiCell($izqW - 26, 4, $dirMat, 0, 'L', false, 1);
            $yIzq = $pdf->GetY();
        }

        // Dirección Sucursal
        $dirSuc = trim($emp['direccion_establecimiento'] ?? $emp['direccion_sucursal'] ?? '');
        if (empty($dirSuc)) $dirSuc = trim($cab['estab_direccion'] ?? $cab['punto_direccion'] ?? '');
        if (empty($dirSuc)) $dirSuc = trim($emp['direccion'] ?? '');
        if ($dirSuc) {
            $yBefore = $pdf->GetY();
            $pdf->SetXY($mL + 2, $yBefore);
            $pdf->SetFont($this->fuente, 'B', 7);
            $pdf->MultiCell(20, 3.5, "Dirección\nSucursal:", 0, 'L', false, 1);
            $yAfterLabel = $pdf->GetY();
            $pdf->SetXY($mL + 22, $yBefore);
            $pdf->SetFont($this->fuente, '', 7);
            $pdf->MultiCell($izqW - 24, 3.5, $dirSuc, 0, 'L', false, 1);
            $yIzq = max($yAfterLabel, $pdf->GetY());
        }

        // Correo de la empresa (solo si existe), debajo de Dirección Sucursal
        $correoEmp = trim((string)($emp['mail'] ?? $emp['email'] ?? $emp['correo'] ?? ''));
        if ($correoEmp !== '') {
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
        $telEmp = trim((string)($emp['telefono'] ?? ''));
        if ($telEmp !== '') {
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
        $resCont = trim($emp['resolucion_contribuyente'] ?? '');
        if ($resCont) {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont($this->fuente, '', 7.5);
            $pdf->Cell(30, 4.5, 'Contribuyente Especial', 0, 0, 'L');
            $pdf->SetFont($this->fuente, 'B', 7.5);
            $pdf->Cell($izqW - 32, 4.5, $resCont, 0, 1, 'L', false, '', $izqW < 85 ? 1 : 0);
            $yIzq = $pdf->GetY();
        }

        // Obligado a llevar contabilidad
        $oblStr  = strtoupper(trim((string)($emp['obligado_contabilidad'] ?? 'NO')));
        $oblabel = ($oblStr === 'SI' || $oblStr === '1' || $oblStr === 'TRUE') ? 'SI' : 'NO';
        $pdf->SetXY($mL + 2, $yIzq);
        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->Cell(55, 4.5, 'OBLIGADO A LLEVAR CONTABILIDAD', 0, 0, 'L');
        $pdf->SetFont($this->fuente, 'B', 7.5);
        $pdf->Cell($izqW - 57, 4.5, $oblabel, 0, 1, 'L');
        $yIzq = $pdf->GetY() + 1;

        // Agente de Retención
        $agenteRet = trim((string)($emp['agente_retencion'] ?? ''));
        if ($agenteRet !== '' && $agenteRet !== '0' && strtoupper($agenteRet) !== 'NO' && strtoupper($agenteRet) !== 'N/A') {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont($this->fuente, '', 7.5);
            $pdf->Cell(55, 4.5, 'Agente de Retención Resolución No.', 0, 0, 'L');
            $pdf->SetFont($this->fuente, 'B', 7.5);
            $pdf->Cell($izqW - 57, 4.5, $agenteRet, 0, 1, 'L', false, '', $izqW < 85 ? 1 : 0);
            $yIzq = $pdf->GetY() + 1;
        }

        // Régimen RIMPE (solo emprendedor / negocio popular; el general no se muestra)
        $rimpe = \App\Helpers\SriEmisorHelper::regimenRimpeLeyenda($emp);
        if ($rimpe) {
            $pdf->SetXY($mL + 2, $yIzq);
            $pdf->SetFont($this->fuente, 'B', 7.5);
            $pdf->MultiCell($izqW - 4, 4.5, $rimpe, 0, 'L', false, 1);
            $yIzq = $pdf->GetY() + 1;
        }

        $yIzq += 2;

        // ── Caja derecha ──────────────────────────────────────────────────────
        $yDer = $yTop;

        // R.U.C.
        $pdf->SetFont($this->fuente, '', 8);
        $pdf->SetXY($derX + 2, $yDer + 2);
        $pdf->Cell(14, 5, 'R.U.C.:', 0, 0, 'L');
        $pdf->SetFont($this->fuente, 'B', 8);
        $pdf->Cell($derW - 16, 5, $emp['ruc'] ?? '', 0, 1, 'L');
        $yDer += 8;

        // Título del comprobante
        $pdf->SetFont($this->fuente, 'B', 11);
        $pdf->SetXY($derX + 2, $yDer);
        if ($this->acento !== null && !$this->acentoClaro()) {
            $pdf->SetTextColor(...$this->acento);
        }
        $pdf->Cell($derW - 4, 7, 'COMPROBANTE DE RETENCIÓN', 0, 1, 'L');
        $this->textoNormal();
        $yDer += 7;

        // Número
        $num = str_pad((string)($cab['establecimiento'] ?? '001'), 3, '0', STR_PAD_LEFT) . '-'
             . str_pad((string)($cab['punto_emision']   ?? '001'), 3, '0', STR_PAD_LEFT) . '-'
             . str_pad((string)($cab['secuencial'] ?? ''), 9, '0', STR_PAD_LEFT);
        $pdf->SetFont($this->fuente, '', 8);
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->Cell(7, 5, 'No.', 0, 0, 'L');
        $pdf->Cell($derW - 9, 5, $num, 0, 1, 'L');
        $yDer += 6;

        // NÚMERO DE AUTORIZACIÓN
        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->Cell($derW - 4, 4.5, 'NÚMERO DE AUTORIZACIÓN', 0, 1, 'L');
        $yDer += 5;

        // Clave de acceso como texto
        $claveAcceso = trim($cab['clave_acceso'] ?? '');
        if ($claveAcceso) {
            $pdf->SetFont($this->fuente, '', 7);
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->MultiCell($derW - 4, 4, $claveAcceso, 0, 'L', false, 1);
            $yDer = $pdf->GetY() + 1;
        }

        // Fecha y hora de autorización
        if (!empty($cab['fecha_autorizacion'])) {
            $fa = date('d/m/Y H:i:s', strtotime($cab['fecha_autorizacion']));
            $pdf->SetXY($derX + 2, $yDer);
            $pdf->SetFont($this->fuente, '', 7.5);
            $pdf->Cell(32, 4.5, 'FECHA Y HORA DE', 0, 0, 'L');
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
        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->Cell(22, 4.5, 'AMBIENTE:', 0, 0, 'L');
        $pdf->SetFont($this->fuente, 'B', 7.5);
        $pdf->Cell($derW - 24, 4.5, $ambiente, 0, 1, 'L');
        $yDer += 4.5;

        // Emisión
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->Cell(22, 4.5, 'EMISIÓN:', 0, 0, 'L');
        $pdf->SetFont($this->fuente, 'B', 7.5);
        $pdf->Cell($derW - 24, 4.5, 'NORMAL', 0, 1, 'L');
        $yDer += 5;

        // CLAVE DE ACCESO (etiqueta)
        $pdf->SetFont($this->fuente, '', 7.5);
        $pdf->SetXY($derX + 2, $yDer);
        $pdf->Cell($derW - 4, 4.5, 'CLAVE DE ACCESO', 0, 1, 'L');
        $yDer += 5;

        // Código de barras
        if ($claveAcceso) {
            $barcodeH = 12;
            // Centrado en el recuadro, con 4 mm libres a cada lado para que el lector lo reconozca.
            $pdf->write1DBarcode(
                $claveAcceso, 'C128', $derX + 4, $yDer, $derW - 8, $barcodeH, 0.4,
                ['position' => '', 'text' => false, 'stretcharray' => '', 'stretch' => true], 'N'
            );
            $yDer += $barcodeH + 1;
            if ($this->ver('clave_barras')) {
                $pdf->SetFont($this->fuente, '', 5.5);
                $pdf->SetXY($derX + 2, $yDer);
                $pdf->Cell($derW - 4, 3.5, $claveAcceso, 0, 1, 'C');
                $yDer += 4;
            }
        }

        $yDer += 2;

        // ── Bordes (alineados al fondo) ───────────────────────────────────────
        $yBottom = max($yIzq, $yDer);
        $pdf->RoundedRect($mL, $yTopIzqBox, $izqW, $yBottom - $yTopIzqBox, 3, '1111', 'D');
        $pdf->RoundedRect($derX, $yTop, $derW, $yBottom - $yTop, 3, '1111', 'D');

        // Dejar el cursor debajo del encabezado para el siguiente bloque
        $pdf->SetXY($mL, $yBottom + 3);
    }

    // ── Proveedor y documento sustento ───────────────────────────

    private function dibujarProveedorSustento(\TCPDF $pdf, array $cab): void
    {
        $st  = $this->escala > 1 ? 1 : 0; // con letra grande, el texto que no cabe se condensa
        $pageW = $pdf->getPageWidth() - 2 * self::MARGEN_H;
        $x     = self::MARGEN_H;
        $y     = $pdf->GetY();

        $pdf->SetXY($x, $y);
        $pdf->SetFont($this->fuente, 'B', $this->esc(8));
        $this->rellenoTitulo(240);
        $pdf->Cell($pageW, $this->esc(5), 'DATOS DEL SUJETO RETENIDO', $this->borde, 1, 'C', true);
        $this->textoNormal();

        $pdf->SetFont($this->fuente, '', $this->esc(7.5));
        $halfW = $pageW / 2;

        $pdf->SetX($x);
        $pdf->Cell($halfW * 0.35, $this->esc(4.5), 'Razón Social:', $this->lados('LB'), 0, 'L', false, '', $st);
        $pdf->Cell($halfW * 0.65, $this->esc(4.5), $cab['proveedor_razon_social'] ?? '', $this->lados('RB'), 0, 'L', false, '', $st);
        $pdf->Cell($halfW * 0.35, $this->esc(4.5), 'RUC / Identificación:', $this->lados('LB'), 0, 'L', false, '', $st);
        $pdf->Cell($halfW * 0.65, $this->esc(4.5), $cab['proveedor_identificacion'] ?? '', $this->lados('RB'), 1, 'L', false, '', $st);

        $pdf->SetX($x);
        $pdf->Cell($pageW * 0.15, $this->esc(4.5), 'Fecha Emisión:', $this->lados('LB'), 0, 'L', false, '', $st);
        $fe = $cab['fecha_emision']
            ? date('d/m/Y', strtotime($cab['fecha_emision'])) : '';
        $pdf->Cell($pageW * 0.20, $this->esc(4.5), $fe, $this->lados('B'), 0, 'L', false, '', $st);
        $pdf->Cell($pageW * 0.15, $this->esc(4.5), 'Período Fiscal:', $this->lados('LB'), 0, 'L', false, '', $st);
        $pdf->Cell($pageW * 0.25, $this->esc(4.5), $cab['periodo_fiscal'] ?? '', $this->lados('B'), 0, 'L', false, '', $st);
        $pdf->Cell($pageW * 0.15, $this->esc(4.5), 'Tipo Sustento:', $this->lados('LB'), 0, 'L', false, '', $st);
        $tipoDoc = match($cab['tipo_doc_sustento'] ?? '01') {
            '01' => 'Factura',
            '03' => 'Liquidación de Compra',
            '05' => 'Nota de Débito',
            default => $cab['tipo_doc_sustento'] ?? '',
        };
        $pdf->Cell($pageW * 0.10, $this->esc(4.5), $tipoDoc, $this->lados('RB'), 1, 'L', false, '', $st);

        $pdf->SetX($x);
        $pdf->Cell($pageW * 0.20, $this->esc(4.5), 'N° Doc. Sustento:', $this->lados('LB'), 0, 'L', false, '', $st);
        $pdf->Cell($pageW * 0.30, $this->esc(4.5), $cab['num_doc_sustento'] ?? '', $this->lados('B'), 0, 'L', false, '', $st);
        $pdf->Cell($pageW * 0.20, $this->esc(4.5), 'Fecha Doc. Sustento:', $this->lados('LB'), 0, 'L', false, '', $st);
        $fds = !empty($cab['fecha_emision_doc_sustento'])
            ? date('d/m/Y', strtotime($cab['fecha_emision_doc_sustento'])) : '';
        $pdf->Cell($pageW * 0.30, $this->esc(4.5), $fds, $this->lados('RB'), 1, 'L', false, '', $st);

        $pdf->Ln(2);
    }

    // ── Tabla de líneas de retención ─────────────────────────────

    private function dibujarLineas(\TCPDF $pdf, array $lineas): void
    {
        $pageW = $pdf->getPageWidth() - 2 * self::MARGEN_H;
        $x     = self::MARGEN_H;

        $pdf->SetX($x);
        $pdf->SetFont($this->fuente, 'B', $this->esc(8));
        $this->rellenoTitulo(240);
        $pdf->Cell($pageW, $this->esc(5), 'DETALLE DE RETENCIONES', $this->borde, 1, 'C', true);

        // Columnas en el orden y con los títulos elegidos por la empresa (todas obligatorias).
        $cols = $this->columnasElegidas([
            ['key' => 'imp',   'titulo' => 'IMPUESTO',    'w' => $pageW * 0.12, 'th' => 'C', 'align' => 'C'],
            ['key' => 'cod',   'titulo' => 'CÓDIGO',      'w' => $pageW * 0.10, 'th' => 'C', 'align' => 'C'],
            ['key' => 'desc',  'titulo' => 'CONCEPTO',    'w' => $pageW * 0.30, 'th' => 'C', 'align' => 'L'],
            ['key' => 'base',  'titulo' => 'BASE IMPON.', 'w' => $pageW * 0.16, 'th' => 'R', 'align' => 'R'],
            ['key' => 'porc',  'titulo' => '%',           'w' => $pageW * 0.14, 'th' => 'C', 'align' => 'C'],
            ['key' => 'valor', 'titulo' => 'VALOR RET.',  'w' => $pageW * 0.18, 'th' => 'R', 'align' => 'R'],
        ], $lineas);
        $ultima    = count($cols) - 1;
        // El Concepto toma lo que dejan los anchos elegidos por la empresa.
        $cols      = $this->repartirDescripcion($cols, $pageW);
        $wConcepto = array_column($cols, 'w', 'key')['desc'];
        $aMedida   = array_column($cols, 'fijo') !== []; // anchos elegidos: manda el alto real del texto

        // Cabeceras de tabla. Se encapsulan porque hay que repetirlas al inicio de cada
        // página cuando el detalle no cabe en una sola.
        $dibujarCabeceraTabla = function () use ($pdf, $x, $cols, $ultima): void {
            $pdf->SetFont($this->fuente, 'B', $this->fTitulo);
            $pdf->SetX($x);
            $this->rellenoColumnas();
            foreach ($cols as $i => $c) {
                // Un título propio se achica si no cabe.
                $pdf->Cell($c['w'], $this->altoLinea, $c['titulo'], $this->borde, $i === $ultima ? 1 : 0, $c['th'], true, '', empty($c['propio']) ? $this->condensa($c) : 1);
            }
            $pdf->SetFont($this->fuente, '', $this->fCuerpo);
            $this->rellenoBlanco();
        };

        $dibujarCabeceraTabla();
        $limiteY = $pdf->getPageHeight() - $pdf->getBreakMargin();

        foreach ($lineas as $l) {
            $codImp = $l['codigo_impuesto'] ?? '1';
            $impuesto = match($codImp) {
                '1', 'RENTA' => 'Renta (IR)',
                '2', 'IVA'   => 'IVA',
                '6', 'ISD'   => 'ISD',
                default       => $codImp,
            };

            $concepto = $l['concepto'] ?? ($l['sri_concepto'] ?? '');
            $vals = [
                'imp'   => $impuesto,
                'cod'   => $l['codigo_sri'] ?? $l['codigo_retencion'] ?? '',   // mismo código que el XML
                'desc'  => $concepto,
                'base'  => number_format((float)($l['base_imponible']     ?? 0), 2),
                'porc'  => number_format((float)($l['porcentaje_retener'] ?? 0), 2) . '%',
                'valor' => number_format((float)($l['valor_retenido']     ?? 0), 2),
            ];

            $nLineas = $this->config['modelo'] === 'compacto' || $aMedida ? 1 : max(
                ceil(strlen($concepto) / 40),
                1
            );
            // Si el concepto necesita más alto que la estimación por caracteres (pasa con
            // mayúsculas: 40 ya ocupan dos renglones), manda su alto real; si no, el texto
            // pisaría la fila siguiente y el control de salto de abajo fallaría.
            $h = max($this->altoMin, $nLineas * $this->altoMin, $pdf->getStringHeight($wConcepto, $concepto, false, true, null, 1));

            // Salto de página CONTROLADO. Sin esto, la fila que no cabía se partía entre
            // dos páginas y el SetY() del final —calculado con la Y de la página anterior—
            // dejaba el cursor al fondo de la nueva, así que cada línea siguiente abría
            // otra página casi vacía (41 líneas daban 3 páginas; 46, 8).
            if ($pdf->GetY() + $h > $limiteY) {
                $pdf->AddPage();
                $dibujarCabeceraTabla();
            }

            $pdf->SetX($x);
            $yBefore = $pdf->GetY();

            foreach ($cols as $i => $c) {
                if ($c['key'] !== 'desc' && $this->condensa($c)) {
                    $pdf->Cell($c['w'], $h, $vals[$c['key']], $this->borde, $i === $ultima ? 1 : 0, $c['align'], false, '', 1, false, 'T', 'T');
                    continue;
                }
                $pdf->MultiCell($c['w'], $h, $vals[$c['key']], $this->borde, $c['align'], false, $i === $ultima ? 1 : 0);
            }

            $pdf->SetY(max($pdf->GetY(), $yBefore + $h));
        }

        $pdf->Ln(2);
    }

    // ── Totales ──────────────────────────────────────────────────

    /** Información adicional (60 % del ancho) y totales (35 %), según el lado y el ancho elegidos. */
    private function pieRetencion(): array
    {
        $cW = $this->pdf->getPageWidth() - 2 * self::MARGEN_H;
        return $this->columnasPie($cW, $cW * 0.35, $cW * 0.05);
    }

    private function dibujarTotales(\TCPDF $pdf, array $cab, array $lineas = []): void
    {
        // Calcular totales por tipo de impuesto desde las líneas (fuente confiable).
        $totRenta = 0.0; $totIva = 0.0; $totIsd = 0.0;
        foreach ($lineas as $l) {
            $codImp = strtoupper((string)($l['codigo_impuesto'] ?? ''));
            $val    = (float)($l['valor_retenido'] ?? 0);
            if ($codImp === '1' || $codImp === 'RENTA')     $totRenta += $val;
            elseif ($codImp === '2' || $codImp === 'IVA')   $totIva   += $val;
            elseif ($codImp === '6' || $codImp === 'ISD')   $totIsd   += $val;
        }
        $totalGeneral = $totRenta + $totIva + $totIsd;
        if ($totalGeneral <= 0) {
            // Respaldo: usar el total guardado en cabecera si no hay líneas cargadas.
            $totalGeneral = (float)($cab['total_retenido'] ?? 0);
        }

        // Cuadro angosto, en el lado elegido por la empresa (de fábrica, a la derecha).
        [, , $boxX, $boxW] = $this->pieRetencion();
        $labelW = $boxW * 22 / 35;
        $valorW = $boxW - $labelW;

        $ceros = $this->ver('totales_cero');
        $items = [];
        if ($ceros || $totRenta > 0) $items[] = ['Total Retenido Renta (IR):', $totRenta];
        if ($ceros || $totIva > 0)   $items[] = ['Total Retenido IVA:', $totIva];
        if ($totIsd > 0) $items[] = ['Total Retenido ISD:', $totIsd];
        $items[] = ['TOTAL RETENIDO:', $totalGeneral];

        // El recuadro no se parte entre dos páginas: cada Cell salta por su cuenta, así
        // que 'TOTAL RETENIDO' podía quedar solo en la siguiente. Si no cabe entero,
        // empieza en la página siguiente.
        $lh = $this->altoMin;
        if ($pdf->GetY() + count($items) * $lh > $pdf->getPageHeight() - $pdf->getBreakMargin()) {
            $pdf->AddPage();
        }

        foreach ($items as $idx => [$label, $valor]) {
            $esTotal = $idx === count($items) - 1;
            $pdf->SetX($boxX);
            $pdf->SetFont($this->fuente, $esTotal ? 'B' : '', $this->esc($esTotal ? 8 : 7));
            // Con color, la fila del total lleva el fondo de los títulos.
            $fondo = $esTotal && $this->acento !== null;
            if ($fondo) {
                $this->rellenoTotal();
            }
            $pdf->Cell($labelW, $lh, $label, $this->lados('LTB'), 0, 'R', $fondo);
            $pdf->Cell($valorW, $lh, '$' . number_format($valor, 2), $this->lados('TBR'), 1, 'R', $fondo);
            $this->textoNormal();
        }

        $pdf->Ln(3);
    }

    // ── Información adicional ────────────────────────────────────

    /**
     * Filas de información adicional del RIDE: las mismas que XmlRetencionCompraService
     * pone en el <infoAdicional> del XML, para que el impreso refleje lo enviado al SRI.
     * Las observaciones, que el XML también lleva ahí, se imprimen en su propio bloque
     * (dibujarObservaciones), igual que en la factura.
     */
    private function infoAdicional(array $cab): array
    {
        $filas = [];

        // RUC del proveedor del sistema (Res. NAC-DGERCGC26-00000027): el valor congelado
        // en la cabecera al crear la retención. Las anteriores a ese cambio lo tienen en
        // NULL y no lo llevan (su XML tampoco).
        $ruc = trim((string) ($cab['ruc_proveedor_sistema'] ?? ''));
        if ($ruc !== '') {
            $filas[] = ['nombre' => \App\Helpers\SriProveedorHelper::CAMPO_NOMBRE, 'valor' => $ruc];
        }

        return $filas;
    }

    private function dibujarInfoAdicional(\TCPDF $pdf, array $filas): void
    {
        [$x, $ancho] = $this->pieRetencion();
        $etiqW = $this->esc(40);
        $lh    = $this->esc(4.5);

        $pdf->SetX($x);
        $pdf->SetFont($this->fuente, 'B', $this->esc(8));
        $this->rellenoTitulo(240);
        $pdf->Cell($ancho, $this->esc(5), 'INFORMACIÓN ADICIONAL', $this->borde, 1, 'C', true);
        $this->textoNormal();

        foreach ($filas as $fila) {
            $pdf->SetX($x);
            $pdf->SetFont($this->fuente, 'B', $this->esc(7));
            $pdf->Cell($etiqW, $lh, $fila['nombre'], $this->borde, 0, 'L');
            $pdf->SetFont($this->fuente, '', $this->esc(7));
            $pdf->MultiCell($ancho - $etiqW, $lh, $fila['valor'], $this->borde, 'L', false, 1);
        }
    }

    // ── Observaciones ────────────────────────────────────────────

    private function dibujarObservaciones(\TCPDF $pdf, string $texto): void
    {
        $pageW = $pdf->getPageWidth() - 2 * self::MARGEN_H;
        $x     = self::MARGEN_H;
        $lh    = $this->esc(4.5);

        // Etiqueta y texto van juntos: si el recuadro no cabe en lo que queda de página,
        // empieza en la siguiente (la etiqueta podía quedar sola al pie, con el texto en
        // otra página). Un texto más largo que una página sigue de corrido: basta con que
        // quepa la etiqueta con su primer renglón.
        $pdf->SetFont($this->fuente, '', $this->esc(7.5));
        $limiteY = $pdf->getPageHeight() - $pdf->getBreakMargin();
        $alto    = $lh + max($lh, $pdf->getStringHeight($pageW, $texto, false, true, null, 'LBR'));
        if ($alto > $limiteY - $pdf->getMargins()['top']) {
            $alto = 2 * $lh;
        }
        if ($pdf->GetY() + $alto > $limiteY) {
            $pdf->AddPage();
        }

        $pdf->SetX($x);
        $pdf->SetFont($this->fuente, 'B', $this->esc(7.5));
        $pdf->Cell($pageW, $lh, 'OBSERVACIONES:', $this->lados('LTR'), 1, 'L');
        $pdf->SetX($x);
        $pdf->SetFont($this->fuente, '', $this->esc(7.5));
        $pdf->MultiCell($pageW, $lh, $texto, $this->lados('LBR'), 'L');
    }
}
