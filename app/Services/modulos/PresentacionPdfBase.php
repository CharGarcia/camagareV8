<?php

declare(strict_types=1);

namespace App\Services\modulos;

use TCPDF;

/**
 * Base de los PDF de la presentación anual (paquete de estados y documentos redactados):
 * documento A4 con cabecera (empresa, título y subtítulo de la página), pie con el RUC y
 * "Página N de M", tablas que repiten su encabezado al pasar de página y bloques de firma.
 */
abstract class PresentacionPdfBase
{
    protected const AZUL       = [31, 56, 100];
    protected const AZUL_SUAVE = [226, 232, 242];
    protected const GRIS_FILA  = [244, 246, 249];
    protected const GRIS_LINEA = [205, 210, 218];
    protected const GRIS_TEXTO = [105, 110, 120];

    protected TCPDF $pdf;
    protected array $empresa = [];
    protected int $anio = 0;
    protected float $mL = 15;
    protected float $mR = 15;

    /** Título y subtítulo de la página en curso (los dibuja la cabecera). */
    protected string $tituloPagina = '';
    protected string $subtituloPagina = '';

    /** Tabla en curso: anchos y encabezados, para repetirlos al pasar de página. */
    protected array $anchos = [];
    protected array $cabecera = [];

    /** ¿La cabecera dice la moneda? Sí en los estados; no en los documentos redactados. */
    protected bool $leyendaMoneda = true;

    /** Texto del pie, a la izquierda. */
    protected function textoPie(): string
    {
        return 'RUC ' . ($this->empresa['ruc'] ?? '') . '  ·  Estados financieros ' . $this->anio;
    }

    protected function crearDocumento(string $titulo): void
    {
        $svc = $this;
        $this->pdf = new class('P') extends TCPDF {
            public $onHeader = null;
            public $onFooter = null;
            public function __construct(string $o) { parent::__construct($o, 'mm', 'A4', true, 'UTF-8', false); }
            public function Header(): void { if ($this->onHeader) { ($this->onHeader)($this); } }
            public function Footer(): void { if ($this->onFooter) { ($this->onFooter)($this); } }
        };
        $this->pdf->SetCreator('Sistema Contable');
        $this->pdf->SetAuthor((string) ($this->empresa['nombre'] ?? ''));
        $this->pdf->SetTitle($titulo);
        $this->pdf->SetMargins($this->mL, 30, $this->mR);
        $this->pdf->SetAutoPageBreak(true, 20);
        $this->pdf->onHeader = function (TCPDF $pdf) use ($svc): void { $svc->cabeceraPagina($pdf); };
        $this->pdf->onFooter = function (TCPDF $pdf) use ($svc): void { $svc->piePagina($pdf); };
    }

    protected function ancho(): float
    {
        return $this->pdf->getPageWidth() - $this->mL - $this->mR;
    }

    protected function nuevaPagina(string $titulo, string $subtitulo, string $orientacion = 'P'): void
    {
        $this->tituloPagina = $titulo;
        $this->subtituloPagina = $subtitulo;
        $this->anchos = [];
        $this->pdf->AddPage($orientacion);
    }

    protected function cabeceraPagina(TCPDF $pdf): void
    {
        if ($this->tituloPagina === '') {
            return; // portada
        }
        $w = $pdf->getPageWidth() - $this->mL - $this->mR;
        $pdf->SetXY($this->mL, 9);
        $pdf->SetTextColor(...self::AZUL);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell($w, 5, $this->ajustar($pdf, mb_strtoupper((string) ($this->empresa['nombre'] ?? '')), $w), 0, 1, 'C');
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->SetX($this->mL);
        $pdf->Cell($w, 5.5, $this->tituloPagina, 0, 1, 'C');
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetTextColor(60, 60, 60);
        $pdf->SetX($this->mL);
        $pdf->Cell($w, 4, $this->subtituloPagina . ($this->leyendaMoneda ? '  ·  Expresado en dólares de los Estados Unidos de América' : ''), 0, 1, 'C');
        $pdf->SetDrawColor(...self::AZUL);
        $pdf->SetLineWidth(0.4);
        $pdf->Line($this->mL, 26, $this->mL + $w, 26);
        $pdf->SetLineWidth(0.2);
        $pdf->SetTextColor(0, 0, 0);
    }

    protected function piePagina(TCPDF $pdf): void
    {
        $w = $pdf->getPageWidth() - $this->mL - $this->mR;
        $pdf->SetY(-13);
        $pdf->SetDrawColor(...self::GRIS_LINEA);
        $pdf->Line($this->mL, $pdf->GetY(), $this->mL + $w, $pdf->GetY());
        $pdf->Ln(1);
        $pdf->SetFont('helvetica', '', 7);
        $pdf->SetTextColor(...self::GRIS_TEXTO);
        $izq = $this->textoPie();
        $pdf->Cell($w / 2, 4, $izq, 0, 0, 'L');
        $pdf->Cell($w / 2, 4, 'Página ' . $pdf->getAliasNumPage() . ' de ' . $pdf->getAliasNbPages(), 0, 0, 'R');
        $pdf->SetTextColor(0, 0, 0);
    }

    protected function dibujarCabeceraTabla(bool $multilinea = false): void
    {
        $pdf = $this->pdf;
        $pdf->SetFont('helvetica', 'B', $multilinea ? 6.5 : 8);
        $pdf->SetFillColor(...self::AZUL);
        $pdf->SetTextColor(255, 255, 255);
        $alto = 6.0;
        if ($multilinea) {
            foreach ($this->cabecera as $i => $t) {
                $alto = max($alto, $pdf->getNumLines($t, $this->anchos[$i]) * 3.2 + 1);
            }
        }
        $x = $this->mL;
        $y = $pdf->GetY();
        foreach ($this->cabecera as $i => $t) {
            if ($this->anchos[$i] <= 0) {
                continue;
            }
            $pdf->MultiCell($this->anchos[$i], $alto, $t, 0, $i === 0 ? 'L' : 'C', true, 0, $x, $y, true, 0, false, true, $alto, 'M');
            $x += $this->anchos[$i];
        }
        $pdf->SetXY($this->mL, $y + $alto);
        $pdf->SetTextColor(0, 0, 0);
    }

    /** Una fila; la primera celda es texto (recortado), el resto valores a la derecha. */
    /** @param string[]|null $alin alineación por columna (L, C, R); sin ella: primera a la izquierda, valores a la derecha */
    protected function filaTabla(array $celdas, bool $negrita = false, ?array $fondo = null, float $tamano = 8, ?array $alin = null): void
    {
        $pdf = $this->pdf;
        $alto = 5.0;
        if ($pdf->GetY() + $alto > $pdf->getPageHeight() - 20) {
            $pdf->AddPage($pdf->getPageWidth() > $pdf->getPageHeight() ? 'L' : 'P');
            if ($this->anchos) {
                $this->dibujarCabeceraTabla(count($this->anchos) > 4);
            }
        }
        $pdf->SetFont('helvetica', $negrita ? 'B' : '', $tamano);
        if ($fondo) {
            $pdf->SetFillColor(...$fondo);
        }
        $pdf->SetDrawColor(...self::GRIS_LINEA);
        foreach ($celdas as $i => $txt) {
            $w = $this->anchos[$i] ?? 0;
            if ($w <= 0) {
                continue;
            }
            $txt = $i === 0 ? $this->ajustar($pdf, (string) $txt, $w - 1) : (string) $txt;
            $al = $alin[$i] ?? ($i === 0 ? 'L' : ($i === 1 && count($this->anchos) === 4 ? 'C' : 'R'));
            $txt = $i > 0 && $al !== 'R' ? $this->ajustar($pdf, $txt, $w - 1) : $txt;
            $pdf->Cell($w, $alto, $txt, 'B', 0, $al, (bool) $fondo);
        }
        $pdf->Ln($alto);
    }

    /**
     * Bloques de firma, dos por fila (uno solo va centrado). Cada fila que no cabe en la
     * página pasa a la siguiente.
     *
     * @param list<array{cargo:string, nombre:string, id:string, etiqueta:string}> $firmantes
     */
    /** @var list<array{id:string, pagina:int, rect:array{0:float,1:float,2:float,3:float}}> espacio de firma de cada firmante */
    private array $posicionesFirma = [];

    /**
     * Dónde quedó el espacio de firma de cada firmante (página y recuadro sobre la línea, en
     * puntos PDF con origen abajo a la izquierda): ahí se dibuja el sello de la firma electrónica.
     *
     * @return list<array{id:string, pagina:int, rect:array{0:float,1:float,2:float,3:float}}>
     */
    public function posicionesFirma(): array
    {
        return $this->posicionesFirma;
    }

    protected function firmas(array $firmantes): void
    {
        $pdf = $this->pdf;
        $alto = 26.0;
        $w = $this->ancho();
        $anchoFirma = 70.0;
        foreach (array_chunk($firmantes, 2) as $fila) {
            if ($pdf->GetY() + 16 + $alto > $pdf->getPageHeight() - 20) {
                $pdf->AddPage($pdf->getPageWidth() > $pdf->getPageHeight() ? 'L' : 'P');
            }
            $y = $pdf->GetY() + 16;
            $espacio = ($w - count($fila) * $anchoFirma) / (count($fila) + 1);
            foreach ($fila as $i => $f) {
                $x = $this->mL + $espacio + $i * ($anchoFirma + $espacio);
                $pdf->SetDrawColor(60, 60, 60);
                $pdf->SetLineWidth(0.3);
                $pdf->Line($x, $y + 10, $x + $anchoFirma, $y + 10);
                // Recuadro sobre la línea (donde iría la firma a mano), en puntos PDF.
                $k = $pdf->getScaleFactor();
                $altoPag = $pdf->getPageHeight();
                $this->posicionesFirma[] = ['id' => trim((string) ($f['id'] ?? '')), 'pagina' => (int) $pdf->getPage(), 'rect' => [
                    round($x * $k, 2), round(($altoPag - ($y + 9.5)) * $k, 2),
                    round(($x + $anchoFirma) * $k, 2), round(($altoPag - ($y - 3.5)) * $k, 2),
                ]];
                $pdf->SetLineWidth(0.2);
                $pdf->SetXY($x, $y + 11);
                $pdf->SetFont('helvetica', 'B', 8.5);
                $pdf->Cell($anchoFirma, 4.5, $this->ajustar($pdf, mb_strtoupper(trim($f['nombre'])), $anchoFirma), 0, 1, 'C');
                $pdf->SetX($x);
                $pdf->SetFont('helvetica', '', 8);
                $pdf->Cell($anchoFirma, 4.2, trim($f['id']) !== '' ? $f['etiqueta'] . ': ' . trim($f['id']) : '', 0, 1, 'C');
                $pdf->SetX($x);
                $pdf->SetFont('helvetica', 'B', 7.5);
                $pdf->SetTextColor(...self::AZUL);
                $pdf->Cell($anchoFirma, 4.2, $this->ajustar($pdf, $f['cargo'], $anchoFirma), 0, 1, 'C');
                $pdf->SetTextColor(0, 0, 0);
            }
            $pdf->SetY($y + $alto);
        }
    }

    /** Cero como guion; negativos entre paréntesis, como se acostumbra en los estados. */
/** Párrafos con un poco de aire y justificados salvo que la nota diga otra alineación. */
    protected function htmlParaPdf(string $html): string
    {
        $html = preg_replace('#<p>#', '<p style="text-align:justify;">', $html) ?? $html;
        return '<style>p{line-height:1.35;} li{line-height:1.35;}</style>' . $html;
    }

    protected function dinero(float $v): string
    {
        if (abs($v) < 0.005) {
            return '-';
        }
        $txt = number_format(abs($v), 2, '.', ',');
        return $v < 0 ? '(' . $txt . ')' : $txt;
    }

    protected function ajustar(TCPDF $pdf, string $texto, float $ancho): string
    {
        if ($texto === '' || $pdf->GetStringWidth($texto) <= $ancho) {
            return $texto;
        }
        $len = mb_strlen($texto);
        while ($len > 1) {
            $len--;
            $corto = rtrim(mb_substr($texto, 0, $len)) . '…';
            if ($pdf->GetStringWidth($corto) <= $ancho) {
                return $corto;
            }
        }
        return '…';
    }

    /** Ruta física del logo de la empresa (mismo criterio que el PDF de los estados). */
    protected function resolverLogo(array $empresa): string
    {
        foreach (array_filter([$empresa['logo_ruta'] ?? '', $empresa['logo'] ?? '']) as $ruta) {
            $clean = ltrim((string) $ruta, '/');
            if (preg_match('#^https?://[^/]+/(.*)$#i', $clean, $m)) {
                $clean = $m[1];
            }
            foreach (['sistema/public/', 'sistema/', 'public/'] as $pref) {
                if (str_starts_with($clean, $pref)) {
                    $clean = substr($clean, strlen($pref));
                }
            }
            foreach ([\MVC_ROOT . '/public/' . $clean, \MVC_ROOT . '/' . $clean] as $cand) {
                if (is_file($cand)) {
                    return $cand;
                }
            }
        }
        return '';
    }
}
