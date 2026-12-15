<?php

declare(strict_types=1);

namespace App\Services\modulos;

/**
 * PDF de un documento de la presentación anual (informe de gerencia, informe del comisario,
 * acta de la junta, nómina de administradores y socios): el texto guardado, con cada marca
 * [[…]] cambiada por su tabla (ver PresentacionDocumentosPlantillas), y las firmas del documento.
 */
class PresentacionDocumentoPdfService extends PresentacionPdfBase
{
    private array $d = [];

    protected bool $leyendaMoneda = false;

    public function exportar(array $d): void
    {
        $this->generar($d);
        $nombre = preg_replace('/[^A-Za-z0-9]+/', '_', $this->sinTildes($d['titulo'])) . '_' . $this->anio . '.pdf';
        $this->pdf->Output($nombre, 'I');
    }

    /** Contenido del PDF como texto (pruebas y, en la Fase 5, el ZIP de entrega). */
    public function contenido(array $d): string
    {
        $this->generar($d);
        return $this->pdf->Output('', 'S');
    }

    protected function textoPie(): string
    {
        return 'RUC ' . ($this->empresa['ruc'] ?? '') . '  ·  ' . ($this->d['titulo'] ?? '') . ' ' . $this->anio;
    }

    /** Primer ejercicio: las tablas muestran solo el año, sin el anterior ni la variación. */
    private bool $primerEjercicio = false;

    private function generar(array $d): void
    {
        $this->d = $d;
        $this->empresa = $d['empresa'];
        $this->anio = (int) $d['presentacion']['anio'];
        $this->primerEjercicio = PresentacionAnualService::esPrimerEjercicio($d['presentacion']);
        $this->crearDocumento($d['titulo'] . ' ' . $this->anio);
        $this->nuevaPagina(mb_strtoupper($d['titulo']), 'Ejercicio económico ' . $this->anio);

        // El texto se corta en cada marca [[…]] que ocupa su propio párrafo.
        $partes = preg_split('#<p[^>]*>\s*\[\[([A-Z_]+)\]\]\s*</p>#', $d['contenido'], -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$d['contenido']];
        foreach ($partes as $i => $parte) {
            if ($i % 2 === 1) {
                $this->tabla($parte);
                continue;
            }
            if (trim($parte) !== '') {
                $this->pdf->SetFont('helvetica', '', 9.5);
                $this->pdf->writeHTML($this->htmlParaPdf($parte), true, false, true, false, '');
            }
        }
        $this->firmas($d['firmantes']);
    }

    private function tabla(string $marca): void
    {
        $this->pdf->Ln(1);
        match ($marca) {
            'CIFRAS'             => $this->tablaCifras(),
            'INDICADORES'        => $this->tablaIndicadores(),
            'DESTINO_UTILIDADES' => $this->tablaDestino(),
            'ASISTENTES'         => $this->tablaAsistentes(),
            'ADMINISTRADORES'    => $this->tablaAdministradores(),
            'SOCIOS'             => $this->tablaSocios(),
            default              => null,
        };
        $this->anchos = [];
        $this->pdf->Ln(2);
    }

    private function tablaCifras(): void
    {
        $c = $this->d['cifras'];
        if (!$c) {
            return;
        }
        $esf = $c['esf']['totales'];
        $eri = $c['eri']['totales'];
        $costosGastos = [$eri['costos'][0] + $eri['gastos'][0], $eri['costos'][1] + $eri['gastos'][1]];
        $w = $this->ancho();
        $this->anchos = $this->primerEjercicio ? [$w - 32, 32, 0, 0] : [$w - 96, 32, 32, 32];
        $this->cabecera = ['Concepto', (string) $this->anio, $this->primerEjercicio ? '' : (string) ($this->anio - 1), $this->primerEjercicio ? '' : 'Variación'];
        $this->dibujarCabeceraTabla();
        foreach ([
            ['Activo', $esf['activos']], ['Pasivo', $esf['pasivos']], ['Patrimonio', $esf['patrimonio']],
            ['Ingresos', $eri['ingresos']], ['Costos y gastos', $costosGastos], ['Resultado del ejercicio', $eri['utilidad_neta']],
        ] as [$txt, $v]) {
            $var = abs((float) $v[1]) >= 0.005 ? number_format(((float) $v[0] - (float) $v[1]) * 100 / abs((float) $v[1]), 1, '.', ',') . ' %' : '-';
            $this->filaTabla([$txt, $this->dinero((float) $v[0]), $this->dinero((float) $v[1]), $var], $txt === 'Resultado del ejercicio', null, 8.5, ['L', 'R', 'R', 'R']);
        }
    }

    private function tablaIndicadores(): void
    {
        $c = $this->d['cifras'];
        if (!$c) {
            return;
        }
        $esf = $c['esf']['totales'];
        $eri = $c['eri']['totales'];
        $pct = static fn (float $a, float $b): string => abs($b) >= 0.005 ? number_format($a * 100 / $b, 2, '.', ',') . ' %' : '-';
        $w = $this->ancho();
        $this->anchos = $this->primerEjercicio ? [$w - 32, 32, 0] : [$w - 64, 32, 32];
        $this->cabecera = ['Indicador', (string) $this->anio, $this->primerEjercicio ? '' : (string) ($this->anio - 1)];
        $this->dibujarCabeceraTabla();
        $filas = [
            ['Endeudamiento (pasivo / activo)', 'pasivos', 'activos', $esf, $esf],
            ['Margen neto (resultado / ingresos)', 'utilidad_neta', 'ingresos', $eri, $eri],
            ['Rentabilidad del patrimonio (resultado / patrimonio)', 'utilidad_neta', 'patrimonio', $eri, $esf],
        ];
        foreach ($filas as [$txt, $num, $den, $tn, $td]) {
            $this->filaTabla([$txt, $pct((float) $tn[$num][0], (float) $td[$den][0]), $pct((float) $tn[$num][1], (float) $td[$den][1])], false, null, 8.5, ['L', 'R', 'R']);
        }
    }

    private function tablaDestino(): void
    {
        $x = $this->d['destino'];
        $w = $this->ancho();
        $this->anchos = [$w - 40, 40];
        $this->cabecera = ['Concepto', 'USD'];
        $this->dibujarCabeceraTabla();
        $f = fn (string $t, float $v, bool $n = false) => $this->filaTabla([$t, $this->dinero($v)], $n, $n ? self::GRIS_FILA : null, 8.5, ['L', 'R']);
        $f('Utilidad del ejercicio', $x['utilidad'], true);
        if ($x['participacion'] > 0) $f('(-) 15 % participación de trabajadores', -$x['participacion']);
        if ($x['impuesto'] > 0) $f('(-) Impuesto a la renta', -$x['impuesto']);
        if ($x['participacion'] > 0 || $x['impuesto'] > 0) $f('Utilidad a distribuir', $x['distribuible'], true);
        $f('Reserva legal (' . rtrim(rtrim(number_format($x['reserva_pct'], 2, '.', ''), '0'), '.') . ' %)', $x['reserva']);
        $f('Dividendos', $x['dividendos']);
        $f('Utilidades acumuladas', $x['acumuladas'], true);
    }

    private function tablaAsistentes(): void
    {
        $socios = [];
        foreach ($this->d['socios'] as $s) {
            $socios[(int) $s['id']] = $s;
        }
        $total = array_sum(array_map(static fn (array $s): float => (float) $s['capital'], $socios));
        $w = $this->ancho();
        $this->anchos = [28, $w - 28 - 50 - 28 - 18, 50, 28, 18];
        $this->cabecera = ['Identificación', ($this->esLimitada() ? 'Socio' : 'Accionista'), 'Representado por', 'Capital', '%'];
        $this->dibujarCabeceraTabla(true);
        $presente = 0.0;
        foreach ($this->d['datos']['asistentes'] ?? [] as $a) {
            $s = $socios[(int) $a['id_socio']] ?? null;
            if ($s === null) continue;
            $presente += (float) $s['capital'];
            $this->filaTabla([(string) $s['identificacion'], (string) $s['nombre'], (string) ($a['representado_por'] ?? ''),
                $this->dinero((float) $s['capital']), $total > 0 ? number_format((float) $s['capital'] * 100 / $total, 2, '.', ',') . '%' : ''],
                false, null, 7.5, ['L', 'L', 'L', 'R', 'R']);
        }
        $this->filaTabla(['', 'CAPITAL PRESENTE', '', $this->dinero($presente), $total > 0 ? number_format($presente * 100 / $total, 2, '.', ',') . '%' : ''],
            true, self::GRIS_FILA, 7.5, ['L', 'L', 'L', 'R', 'R']);
    }

    private function tablaAdministradores(): void
    {
        $w = $this->ancho();
        $this->anchos = [32, 24, $w - 32 - 24 - 24 - 22 - 14 - 22, 24, 22, 14, 22];
        $this->cabecera = ['Cargo', 'Identificación', 'Nombre', 'Nacionalidad', 'Nombramiento', 'Años', 'Inscripción R.M.'];
        $this->dibujarCabeceraTabla(true);
        if (!$this->d['administradores']) {
            $this->filaTabla(['Sin administradores activos en Datos societarios.', '', '', '', '', '', ''], false, null, 7.5);
            return;
        }
        foreach ($this->d['administradores'] as $a) {
            $cargo = \App\Rules\modulos\DatosSocietariosRules::CARGOS[$a['cargo']] ?? $a['cargo'];
            if ($a['cargo'] === 'OTRO' && !empty($a['cargo_detalle'])) $cargo = $a['cargo_detalle'];
            $this->filaTabla([$cargo . (!empty($a['es_representante_legal']) ? ' (R.L.)' : ''), (string) $a['identificacion'], (string) $a['nombre'],
                (string) ($a['nacionalidad'] ?? ''), $this->fecha($a['fecha_nombramiento'] ?? null), (string) ($a['periodo_anios'] ?? ''),
                $this->fecha($a['fecha_inscripcion_rm'] ?? null)], false, null, 7.5, ['L', 'L', 'L', 'L', 'C', 'C', 'C']);
        }
    }

    private function tablaSocios(): void
    {
        $w = $this->ancho();
        $this->anchos = [26, $w - 26 - 26 - 24 - 26 - 16, 26, 24, 26, 16];
        $this->cabecera = ['Identificación', $this->esLimitada() ? 'Socio' : 'Accionista', 'Nacionalidad', $this->esLimitada() ? 'Participaciones' : 'Acciones', 'Capital', '%'];
        $this->dibujarCabeceraTabla(true);
        $cap = 0.0;
        foreach ($this->d['socios'] as $s) {
            $cap += (float) $s['capital'];
            $this->filaTabla([(string) $s['identificacion'], (string) $s['nombre'], (string) ($s['nacionalidad'] ?? ''),
                $s['numero_acciones'] !== null ? number_format((float) $s['numero_acciones'], 0, '.', ',') : '',
                $this->dinero((float) $s['capital']), $s['porcentaje'] !== null ? number_format((float) $s['porcentaje'], 2, '.', ',') . '%' : ''],
                false, null, 7.5, ['L', 'L', 'L', 'R', 'R', 'R']);
        }
        $this->filaTabla(['', 'TOTAL', '', '', $this->dinero($cap), $cap > 0 ? '100.00%' : ''], true, self::GRIS_FILA, 7.5, ['L', 'L', 'L', 'R', 'R', 'R']);
    }

    private function esLimitada(): bool
    {
        return ($this->d['ficha']['tipo_compania'] ?? '') === 'CIA_LTDA';
    }

    private function fecha(?string $ymd): string
    {
        $t = $ymd ? strtotime($ymd) : false;
        return $t ? date('d-m-Y', $t) : '';
    }

    private function sinTildes(string $t): string
    {
        return strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'ñ' => 'n', 'Ñ' => 'N']);
    }
}
