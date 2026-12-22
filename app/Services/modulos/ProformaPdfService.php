<?php

declare(strict_types=1);

namespace App\Services\modulos;

use TCPDF;

/**
 * Genera el PDF de una Proforma con un diseño limpio y el logo de la empresa.
 * Reutilizable para descarga, correo y WhatsApp (outputDest 'D' | 'I' | 'S' | 'F').
 */
class ProformaPdfService
{
    use \App\Traits\DisenoDocumentoPdfTrait;

    private TCPDF $pdf;
    private float $marginL  = 14;
    private float $contentW = 182;

    /** Color de acento (azul corporativo, o el que eligió la empresa: ver aplicarColores()). */
    private array $accent = [31, 78, 121];
    private array $accentSoft = [223, 232, 244];
    /** Títulos escritos con el color de acento; gris oscuro si el acento es muy claro para leerse. */
    private array $colorTexto = [31, 78, 121];
    /** Letra sobre el fondo de acento. */
    private array $sobreAcento = [255, 255, 255];
    private array $grisLinea = [210, 214, 220];
    private array $grisTexto = [110, 116, 124];

    /** Ancho de la caja de totales; el bloque de observaciones ocupa lo que queda a su izquierda. */
    private const TOTALES_W = 76;

    /** Decimales configurados por la empresa/establecimiento (igual que el RIDE de factura). */
    private int $decCantidad = 2;
    private int $decPrecio   = 2;

    private function tipoDiseno(): string
    {
        return 'proforma';
    }

    private function moderno(): bool
    {
        return $this->config['modelo'] === 'moderno';
    }

    /** Colores de la proforma a partir del acento de la empresa (sin él, el azul de siempre). */
    private function aplicarColores(): void
    {
        if ($this->config['color'] !== '') {
            $this->accent     = $this->acento;
            // Mismo color muy aclarado, para los fondos.
            $this->accentSoft = array_map(static fn (int $c): int => (int) round(255 - (255 - $c) * 0.14), $this->acento);
            if ($this->acentoClaro()) {
                $this->colorTexto  = [60, 64, 72];
                $this->sobreAcento = [0, 0, 0];
            } else {
                $this->colorTexto = $this->acento;
            }
        }
    }

    /** Títulos de las tablas y textos propios: en el modelo moderno, fondo suave y letra de color. */
    private function rellenoTitulo(): void
    {
        if ($this->moderno()) {
            $this->pdf->SetFillColor(...$this->accentSoft);
            $this->pdf->SetTextColor(...$this->colorTexto);
            return;
        }
        $this->pdf->SetFillColor(...$this->accent);
        $this->pdf->SetTextColor(...$this->sobreAcento);
    }

    public function generar(array $cabecera, array $detalles, array $adicional, array $empresa, string $outputDest = 'D'): string
    {
        $numero = ($cabecera['establecimiento'] ?? '') . '-' . ($cabecera['punto_emision'] ?? '') . '-'
                . str_pad((string) ($cabecera['secuencial'] ?? ''), 9, '0', STR_PAD_LEFT);

        // Decimales configurados por la empresa (los mismos que usa la pantalla y el RIDE
        // de Facturas de Venta), acotados a 0..6 igual que el XML.
        $this->decCantidad = max(0, min(6, (int) ($empresa['decimales_cantidad'] ?? 2)));
        $this->decPrecio   = max(0, min(6, (int) ($empresa['decimales_precio']   ?? 2)));

        // El IVA es el GUARDADO (calculado al guardar con la configuración de facturación
        // del establecimiento de la serie): el PDF muestra lo que se vio y se guardó.

        // Diseño elegido por la empresa (Plantillas PDF → Personalizar proforma).
        $this->cargarDiseno((int) ($cabecera['id_empresa'] ?? 0));
        $this->aplicarColores();
        if (!$this->ver('observaciones')) {
            $cabecera['observaciones'] = '';
        }

        $adicional = $this->infoVisible($adicional);

        $hoja = $this->prepararHoja();
        $pdf = $this->pdf = new TCPDF($hoja['orientacion'], 'mm', $hoja['formato'], true, 'UTF-8', false);
        $pdf->SetCreator('CaMaGaRe');
        $pdf->SetAuthor((string) ($empresa['nombre_comercial'] ?? $empresa['nombre'] ?? 'CaMaGaRe'));
        $pdf->SetTitle('Proforma ' . $numero);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(14, 14, 14);
        $pdf->SetAutoPageBreak(true, 16);
        $pdf->AddPage();

        $this->encabezado($pdf, $cabecera, $empresa, $numero);
        $this->cajaCliente($pdf, $cabecera);
        $this->tablaDetalle($pdf, $detalles, $empresa);
        $posTotales = $this->totales($pdf, $cabecera, $detalles);
        $this->pieAdicional($pdf, $cabecera, $adicional, $posTotales);
        // El recuadro de los textos propios usa la línea tenue del resto del documento.
        if ($this->config['textos'] || $this->config['firmas'] !== 'ninguna') {
            $pdf->SetDrawColor(...$this->grisLinea);
            $pdf->SetLineWidth(0.2);
        }
        $this->dibujarExtras($pdf->GetY());
        $this->pieDocumento($pdf, $empresa);
        $this->decorarPaginas();

        return (string) $pdf->Output('Proforma_' . $numero . '.pdf', $outputDest);
    }

    // ── Encabezado: logo + datos empresa (izq) y bloque PROFORMA (der) ──────────
    private function encabezado(TCPDF $pdf, array $cabecera, array $empresa, string $numero): void
    {
        $mL = $this->marginL; $w = $this->contentW;
        $y0 = 14;
        [$xEmp, $izqW, $xDer, $derW] = $this->cajasEncabezado($w, 182 * 0.58, 182.0, 0.0);
        if ($xEmp > $mL) {
            $xEmp += 4; // la tarjeta PROFORMA quedó a la izquierda: que no se peguen
            $izqW -= 4;
        }

        // Alto de la tarjeta PROFORMA (se usa también como alto del logo).
        $boxH = 30;

        // ── Logo: ocupa todo el espacio de la izquierda — a lo ancho hasta donde arranca
        //    la tarjeta PROFORMA, y a lo alto desde el borde superior hasta el nombre de la
        //    empresa. Fitbox 'LM' = contain (no deforma), pegado a la izquierda y centrado
        //    verticalmente dentro de esa caja.
        $logoPath = $this->resolverLogo($empresa);
        $logoW = $izqW - 4; $logoH = $boxH * $this->parteLogo() / 0.40;
        if ($logoPath) {
            $pdf->Image($logoPath, $xEmp, $y0, $logoW, $logoH, '', '', '', false, 300, '', false, false, 0, $this->ajusteLogo());
        }

        // ── Datos de la empresa (debajo del logo) ──
        $xTexto = $xEmp;
        $yTexto = $y0 + ($logoPath ? $logoH + 1.5 : 0);
        $pdf->SetXY($xTexto, $yTexto);
        $pdf->SetTextColor(...$this->colorTexto);
        $pdf->SetFont($this->fuente, 'B', 12);
        $nombre = (string) ($empresa['nombre_comercial'] ?? $empresa['nombre'] ?? 'Empresa');
        if (!empty($empresa['nombre']) && !$this->ver('nombre_comercial')) {
            $nombre = (string) $empresa['nombre'];
        }
        $pdf->MultiCell($izqW, 5, $nombre, 0, 'L', false, 1);

        $pdf->SetTextColor(...$this->grisTexto);
        $pdf->SetFont($this->fuente, '', 8);
        if (!empty($empresa['nombre']) && ($empresa['nombre'] !== $nombre)) {
            $pdf->SetX($xTexto);
            $pdf->MultiCell($izqW, 4, (string) $empresa['nombre'], 0, 'L', false, 1);
        }
        if (!empty($empresa['ruc'])) {
            $pdf->SetX($xTexto);
            $pdf->MultiCell($izqW, 4, 'RUC: ' . $empresa['ruc'], 0, 'L', false, 1);
        }
        $dir = (string) ($empresa['direccion_matriz'] ?? $empresa['direccion'] ?? '');
        if ($dir !== '') {
            $pdf->SetX($xTexto);
            $pdf->MultiCell($izqW, 4, $dir, 0, 'L', false, 1);
        }
        $contacto = [];
        if (!empty($empresa['telefono']) && $this->ver('empresa_telefono')) $contacto[] = 'Tel: ' . $empresa['telefono'];
        $correoEmp = $empresa['correo'] ?? ($empresa['mail'] ?? ($empresa['email'] ?? ''));
        if (!empty($correoEmp) && $this->ver('empresa_correo')) $contacto[] = $correoEmp;
        if ($contacto) {
            $pdf->SetX($xTexto);
            $pdf->MultiCell($izqW, 4, implode('  ·  ', $contacto), 0, 'L', false, 1);
        }

        // Fondo real donde termina el bloque de la empresa (se captura ANTES de dibujar
        // el bloque PROFORMA, porque sus Cell con ln=1 reposicionan el cursor Y hacia arriba).
        $yEmpresaBottom = $pdf->GetY();

        // ── Bloque PROFORMA (derecha) ──
        if ($this->moderno()) {
            $pdf->SetDrawColor(...$this->accent);
            $pdf->SetLineWidth(0.4);
            $pdf->RoundedRect($xDer, $y0, $derW, $boxH, 2.2, '1111', 'D');
            $pdf->SetTextColor(...$this->colorTexto);
        } else {
            $pdf->SetFillColor(...$this->accent);
            $pdf->RoundedRect($xDer, $y0, $derW, $boxH, 2.2, '1111', 'F');
            $pdf->SetTextColor(...$this->sobreAcento);
        }
        $pdf->SetFont($this->fuente, 'B', 15);
        $pdf->SetXY($xDer, $y0 + 3);
        $pdf->Cell($derW, 8, 'PROFORMA', 0, 1, 'C');

        $pdf->SetFont($this->fuente, '', 8.5);
        $pdf->SetXY($xDer, $y0 + 12.5);
        $pdf->Cell($derW, 5, 'N.º  ' . $numero, 0, 1, 'C');

        $fecha = date('d-m-Y', strtotime((string) ($cabecera['fecha_emision'] ?? 'now')));
        $pdf->SetXY($xDer, $y0 + 17.5);
        $pdf->Cell($derW, 5, 'Fecha: ' . $fecha, 0, 1, 'C');

        $dias = (int) ($cabecera['dias_vigencia'] ?? 15);
        $vence = date('d-m-Y', strtotime((string) ($cabecera['fecha_emision'] ?? 'now') . " +{$dias} days"));
        if ($this->ver('validez')) {
            $pdf->SetXY($xDer, $y0 + 22.5);
            $pdf->Cell($derW, 5, 'Válida hasta: ' . $vence, 0, 1, 'C');
        }

        // Línea de acento bajo el encabezado: debajo de lo más bajo entre el texto de la
        // empresa y el bloque PROFORMA (así la caja del cliente nunca se solapa).
        $yLinea = max($yEmpresaBottom, $y0 + $boxH) + 2;
        $pdf->SetLineWidth(0.6);
        $pdf->SetDrawColor(...$this->accent);
        $pdf->Line($mL, $yLinea, $mL + $w, $yLinea);
        $pdf->SetY($yLinea + 3);
    }

    // ── Caja del cliente ────────────────────────────────────────────────────────
    private function cajaCliente(TCPDF $pdf, array $cabecera): void
    {
        $mL = $this->marginL; $w = $this->contentW;
        $y = $pdf->GetY();
        $h = $this->esc(20);

        $pdf->SetFillColor(...$this->accentSoft);
        $pdf->SetDrawColor(...$this->grisLinea);
        $pdf->SetLineWidth(0.2);
        $pdf->RoundedRect($mL, $y, $w, $h, 1.5, '1111', $this->moderno() ? 'D' : 'DF');

        $pdf->SetTextColor(...$this->colorTexto);
        $pdf->SetFont($this->fuente, 'B', $this->esc(8));
        $pdf->SetXY($mL + 3, $y + $this->esc(2));
        $pdf->Cell(30, $this->esc(4), 'CLIENTE', 0, 0, 'L');

        $pdf->SetTextColor(40, 44, 52);
        $pdf->SetFont($this->fuente, 'B', $this->esc(9.5));
        $pdf->SetXY($mL + 3, $y + $this->esc(6.5));
        $pdf->Cell($w - 6, $this->esc(5), (string) ($cabecera['cliente_nombre'] ?? '—'), 0, 1, 'L');

        $pdf->SetTextColor(...$this->grisTexto);
        $pdf->SetFont($this->fuente, '', $this->esc(8));
        $linea2 = [];
        if (!empty($cabecera['cliente_ruc']))   $linea2[] = 'RUC/CI: ' . $cabecera['cliente_ruc'];
        if (!empty($cabecera['cliente_email']) && $this->ver('cliente_correo')) $linea2[] = $cabecera['cliente_email'];
        $pdf->SetXY($mL + 3, $y + $this->esc(12));
        $pdf->Cell($w - 6, $this->esc(4), implode('   ·   ', $linea2), 0, 1, 'L');

        $pdf->SetY($y + $h + 4);
    }

    // ── Tabla de detalle ────────────────────────────────────────────────────────
    private function tablaDetalle(TCPDF $pdf, array $detalles, array $empresa): void
    {
        $mL = $this->marginL; $w = $this->contentW;
        // El modelo compacto reduce la letra y el alto de las filas.
        $compacto = $this->config['modelo'] === 'compacto';
        $letra    = $this->esc($compacto ? 7 : 8);
        $altoCab  = $this->esc($compacto ? 5.5 : 7);
        $altoLin  = $this->esc($compacto ? 3.7 : 4.6);
        $altoMin  = $this->esc($compacto ? 4.4 : 6);

        // Columnas elegidas por la empresa; el ancho de las que oculta pasa a la descripción.
        $columnas = $this->repartirDescripcion($this->columnasElegidas([
            ['key' => 'codp', 'titulo' => 'CÓDIGO',      'w' => 26, 'align' => 'L'],
            ['key' => 'desc', 'titulo' => 'DESCRIPCIÓN', 'w' => 64, 'align' => 'L'],
            ['key' => 'cant', 'titulo' => 'CANT.',       'w' => 15, 'align' => 'C'],
            ['key' => 'pu',   'titulo' => 'P. UNIT.',    'w' => 22, 'align' => 'R'],
            ['key' => 'dcto', 'titulo' => 'DESC.',       'w' => 17, 'align' => 'R'],
            ['key' => 'iva',  'titulo' => 'IVA',         'w' => 14, 'align' => 'C'],
            ['key' => 'ptot', 'titulo' => 'SUBTOTAL',    'w' => 24, 'align' => 'R'],
        ], $detalles), $w);
        $claves  = array_column($columnas, 'key');
        $cols    = array_column($columnas, 'w');
        $headers = array_column($columnas, 'titulo');
        $aligns  = array_column($columnas, 'align');
        // Cifras de una columna con ancho elegido: en una sola línea, condensadas si no caben.
        $unaLinea = array_map(fn (array $c): bool => !in_array($c['key'], ['codp', 'desc'], true) && $this->condensa($c) === 1, $columnas);

        // Encabezado: se repite al inicio de cada página.
        $dibujarCabecera = function () use ($pdf, $mL, $cols, $headers, $aligns, $columnas, $letra, $altoCab): void {
            $pdf->SetX($mL);
            $this->rellenoTitulo();
            $pdf->SetFont($this->fuente, 'B', $letra);
            foreach ($headers as $i => $htxt) {
                // Un título propio que no cabe se condensa dentro de su celda.
                $pdf->Cell($cols[$i], $altoCab, $htxt, 0, ($i === count($headers) - 1 ? 1 : 0), $aligns[$i], true, '', empty($columnas[$i]['propio']) ? $this->condensa($columnas[$i]) : 1);
            }
        };
        // Sitio que se deja al pie; en media hoja, solo el de la línea final.
        $limiteY = $pdf->getPageHeight() - ($pdf->getPageHeight() < 200 ? 18 : 40);
        if ($pdf->GetY() + $altoCab + 2 * $altoLin > $limiteY) {
            $pdf->AddPage(); // el título nunca queda solo al pie
        }
        $dibujarCabecera();
        // Filas
        $pdf->SetFont($this->fuente, '', $letra);
        $fill = false;
        foreach ($detalles as $i => $d) {
            // Cantidad y precio con los decimales configurados por la empresa (los mismos
            // que muestra el modal); el subtotal es el valor guardado de la línea, no se
            // recalcula, igual que hace el RIDE de Facturas de Venta.
            $ivaPct = $this->tarifaIva($d);
            $valores = [
                'codp' => $this->codigoLinea($d),
                'desc' => (string) ($d['descripcion'] ?? ''),
                'cant' => number_format((float) ($d['cantidad'] ?? 0), $this->decCantidad, '.', ','),
                'pu'   => '$' . number_format((float) ($d['precio_unitario'] ?? 0), $this->decPrecio, '.', ','),
                'dcto' => '$' . $this->num((float) ($d['descuento'] ?? 0)),
                'iva'  => $this->pct($ivaPct) . '%',
                'ptot' => '$' . $this->num($this->baseLinea($d)),
            ];
            $rowData = array_map(static fn (string $k): string => $valores[$k], $claves);

            // Alto dinámico: la fila crece con la columna que más líneas necesite.
            // Se mide cada celda (no solo la descripción) para que ninguna quede
            // recortada cuando su texto no cabe en el ancho de su columna.
            $lineas = 1;
            foreach ($rowData as $ci => $txt) {
                $lineas = max($lineas, $unaLinea[$ci] ? 1 : (int) $pdf->getNumLines($txt, $cols[$ci]));
            }
            $rowH = max($altoMin, $altoLin * $lineas);

            // Salto de página si no cabe
            if ($pdf->GetY() + $rowH > $limiteY) {
                $pdf->AddPage();
                $dibujarCabecera();
                $pdf->SetFont($this->fuente, '', $letra);
            }

            $x0 = $mL; $y0 = $pdf->GetY();
            if ($fill) {
                $pdf->SetFillColor(245, 247, 250);
                $pdf->Rect($mL, $y0, $w, $rowH, 'F');
            }
            $pdf->SetTextColor(45, 49, 57);

            // Todas las celdas con MultiCell: el texto que no cabe en el ancho de su
            // columna se parte en varias líneas (código, descripción) en vez de
            // desbordarse sobre la columna vecina, y queda centrado en vertical.
            foreach ($rowData as $ci => $txt) {
                $pdf->SetXY($x0, $y0);
                if ($unaLinea[$ci]) {
                    $pdf->Cell($cols[$ci], $rowH, $txt, 0, 0, $aligns[$ci], false, '', 1);
                } else {
                    $pdf->MultiCell($cols[$ci], $rowH, $txt, 0, $aligns[$ci], false, 0, '', '', true, 0, false, true, $rowH, 'M');
                }
                $x0 += $cols[$ci];
            }
            $pdf->SetY($y0 + $rowH);

            // Línea separadora tenue
            $pdf->SetDrawColor(...$this->grisLinea);
            $pdf->SetLineWidth(0.1);
            $pdf->Line($mL, $pdf->GetY(), $mL + $w, $pdf->GetY());

            $fill = !$fill;
        }
        $pdf->SetY($pdf->GetY() + 3);
    }

    // ── Totales (caja a la derecha) ─────────────────────────────────────────────
    /**
     * Mismo bloque de totales que muestra el modal (proformas_modal.js → _calcularTotales):
     * Subtotal (bruto), un "Subtotal {tarifa}%" por cada tarifa de IVA presente, el
     * descuento y un "(+) IVA {tarifa}%" por cada tarifa mayor a cero.
     *
     * El IVA ya viene recalculado en generar() con el modo configurado por la empresa
     * (línea por línea o al subtotal); aquí solo se desglosa por tarifa.
     */
    private function totales(TCPDF $pdf, array $cabecera, array $detalles = []): array
    {
        [$xIzq, $wIzq, $x, $boxW] = $this->columnasPie($this->contentW, self::TOTALES_W, 6.0);

        $des   = \App\Helpers\ProformaTotales::desglosar($cabecera, $detalles);
        $filas = \App\Helpers\ProformaTotales::filas($des);
        if (!$this->ver('descuento_cero') && abs($des['descuento']) < 0.005) {
            $filas = array_filter($filas, static fn (array $f): bool => $f[0] !== '(-) Descuento');
        }
        $total = $des['total'];
        // La caja creció con el desglose: si ya no cabe en la página, se pasa a la siguiente.
        $compacto = $this->config['modelo'] === 'compacto';
        $altoFila = $this->esc($compacto ? 4.8 : 6);
        $altoCaja = count($filas) * $altoFila + 14;
        if ($pdf->GetY() + $altoCaja > $pdf->getPageHeight() - 20) {
            $pdf->AddPage();
        }
        $y = $yIni = $pdf->GetY();

        $pdf->SetFont($this->fuente, '', $this->esc($compacto ? 8 : 9));
        foreach ($filas as $f) {
            $pdf->SetTextColor(...$this->grisTexto);
            $pdf->SetXY($x, $y);
            $pdf->Cell($boxW * 0.5, $altoFila, $f[0], 0, 0, 'L');
            $pdf->SetTextColor(45, 49, 57);
            $pdf->Cell($boxW * 0.5, $altoFila, '$' . $this->num($f[1]), 0, 1, 'R');
            $y += $altoFila;
        }

        // TOTAL destacado
        $pdf->SetFillColor(...$this->accent);
        $pdf->RoundedRect($x, $y + 1, $boxW, 9, 1.5, '1111', 'F');
        $pdf->SetTextColor(...$this->sobreAcento);
        $pdf->SetFont($this->fuente, 'B', 11);
        $pdf->SetXY($x, $y + 1);
        $pdf->Cell($boxW * 0.5, 9, '  TOTAL', 0, 0, 'L');
        $pdf->Cell($boxW * 0.5 - 2, 9, '$' . $this->num($total), 0, 1, 'R');

        $pdf->SetY($y + 14);

        // Dónde quedó la caja: lo necesita pieAdicional() para escribir las
        // observaciones a su izquierda, a la misma altura.
        return ['pagina' => $pdf->getPage(), 'y' => $yIni, 'yFin' => $pdf->GetY(), 'xIzq' => $xIzq, 'wIzq' => $wIzq];
    }

    // ── Observaciones + info adicional ──────────────────────────────────────────
    private function pieAdicional(TCPDF $pdf, array $cabecera, array $adicional, array $posTotales): void
    {
        $obs = trim((string) ($cabecera['observaciones'] ?? ''));

        $extra = [];
        foreach ($adicional as $a) {
            $n = trim((string) ($a['nombre'] ?? ''));
            $v = trim((string) ($a['valor'] ?? ''));
            if ($n !== '' && $v !== '') $extra[] = $n . ': ' . $v;
        }

        if ($obs === '' && empty($extra)) return;

        // Va a la IZQUIERDA de la caja de totales y a su misma altura: se vuelve a la
        // página y a la Y donde arrancó esa caja, y se escribe en la franja libre que
        // queda a su izquierda (así no se desperdicia el espacio bajo la tabla).
        [$mL, $anchoIzq] = [$posTotales['xIzq'], $posTotales['wIzq']];
        $pdf->setPage((int) $posTotales['pagina']);
        $pdf->SetXY($mL, (float) $posTotales['y']);

        $pdf->SetTextColor(...$this->colorTexto);
        $pdf->SetFont($this->fuente, 'B', $this->esc(8));
        $pdf->MultiCell($anchoIzq, $this->esc(5), 'OBSERVACIONES', 0, 'L', false, 1);

        $pdf->SetTextColor(...$this->grisTexto);
        $pdf->SetFont($this->fuente, '', $this->esc(8));
        if ($obs !== '') {
            $pdf->SetX($mL);
            $pdf->MultiCell($anchoIzq, $this->esc(4.4), $obs, 0, 'L', false, 1);
        }
        foreach ($extra as $line) {
            $pdf->SetX($mL);
            $pdf->MultiCell($anchoIzq, $this->esc(4.4), '· ' . $line, 0, 'L', false, 1);
        }

        // El cursor queda debajo del más bajo de los dos bloques (totales a la derecha,
        // observaciones a la izquierda). Si las observaciones saltaron de página, ya
        // están por debajo de todo y no hay nada que comparar.
        if ($pdf->getPage() === (int) $posTotales['pagina']) {
            $pdf->SetY(max((float) $posTotales['yFin'], $pdf->GetY()));
        }
    }

    // ── Pie de documento ────────────────────────────────────────────────────────
    private function pieDocumento(TCPDF $pdf, array $empresa): void
    {
        $mL = $this->marginL; $w = $this->contentW;
        // Desactivar el salto automático: escribir en el margen inferior con auto-break
        // activo generaría una página en blanco extra.
        $pdf->SetAutoPageBreak(false);

        $pdf->SetY(-15);
        $pdf->SetDrawColor(...$this->grisLinea);
        $pdf->SetLineWidth(0.2);
        $pdf->Line($mL, $pdf->GetY(), $mL + $w, $pdf->GetY());

        $pdf->SetY($pdf->GetY() + 1);
        $pdf->SetTextColor(...$this->grisTexto);
        $pdf->SetFont($this->fuente, 'I', 7);
        $pdf->Cell($w * 0.6, 4, 'Documento no tributario · Proforma sin validez de factura.', 0, 0, 'L');
        $pdf->Cell($w * 0.4, 4, 'Generado el ' . date('d-m-Y H:i'), 0, 1, 'R');
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────
    private function num(float $v): string
    {
        return number_format($v, 2, '.', ',');
    }


    /** Porcentaje sin ceros sobrantes: 15 → "15", 12.50 → "12.5". */
    private function pct(float $v): string
    {
        return \App\Helpers\ProformaTotales::pct($v);
    }

    /** Código del ítem: el guardado en la línea y, si viene vacío, el del producto. */
    private function codigoLinea(array $d): string
    {
        foreach (['codigo_principal', 'producto_codigo', 'codigo_auxiliar'] as $k) {
            $v = trim((string) ($d[$k] ?? ''));
            if ($v !== '') return $v;
        }
        return '';
    }

    /** Tarifa de IVA de una línea (código de impuesto 2); 0 si la línea no la tiene. */
    private function tarifaIva(array $d): float
    {
        return \App\Helpers\ProformaTotales::tarifaIva($d);
    }

    /** Base imponible de la línea, tal como se guardó. */
    private function baseLinea(array $d): float
    {
        return \App\Helpers\ProformaTotales::baseLinea($d);
    }

    private function resolverLogo(array $empresa): string
    {
        $rutasPosibles = [];
        if (!empty($empresa['logo_ruta'])) $rutasPosibles[] = (string) $empresa['logo_ruta'];
        if (!empty($empresa['logo']))      $rutasPosibles[] = (string) $empresa['logo'];

        foreach ($rutasPosibles as $ruta) {
            $cleanRuta = ltrim($ruta, '/');
            if (strpos($cleanRuta, 'sistema/public/') === 0)      $cleanRuta = substr($cleanRuta, strlen('sistema/public/'));
            elseif (strpos($cleanRuta, 'sistema/') === 0)          $cleanRuta = substr($cleanRuta, strlen('sistema/'));
            if (strpos($cleanRuta, 'public/') === 0)               $cleanRuta = substr($cleanRuta, strlen('public/'));

            foreach ([\MVC_ROOT . '/public/' . $cleanRuta, \MVC_ROOT . '/' . $cleanRuta] as $testPath) {
                if (is_file($testPath)) return $testPath;
            }
        }
        return '';
    }
}
