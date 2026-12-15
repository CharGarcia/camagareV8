<?php

declare(strict_types=1);

namespace App\Services\modulos;

/**
 * PDF del paquete anual de estados financieros (Estados Financieros › Presentación anual):
 * portada, los cuatro estados comparativos (año y año anterior; solo el año si es el primer ejercicio) con las firmas del
 * representante legal y del contador, y las notas explicativas numeradas.
 *
 * Todo sale de la copia fija de las cifras (ef_presentaciones.cifras), no de la contabilidad
 * vigente: lo que se imprime es lo que se presentó. El nivel de cuentas es el de la presentación.
 */
class PresentacionAnualPdfService extends PresentacionPdfBase
{
    private array $cifras = [];
    private int $nivel = 4;

    /** codigo de cuenta => número de nota que la detalla. */
    private array $notaPorCuenta = [];

    public function exportar(array $d): void
    {
        $this->generar($d);
        $nombre = 'Estados_financieros_' . $this->anio . '_' . preg_replace('/\D/', '', (string) ($this->empresa['ruc'] ?? '')) . '.pdf';
        $this->pdf->Output($nombre, 'I');
    }

    /** Contenido del PDF como texto (para pruebas y, en la Fase 5, para el ZIP de entrega). */
    public function contenido(array $d): string
    {
        $this->generar($d);
        return $this->pdf->Output('', 'S');
    }

    /** Primer ejercicio: un solo año, sin la columna del año anterior. */
    private bool $primerEjercicio = false;

    /** «Al 31 de diciembre de 2026 y 2025» (o solo 2026 en el primer ejercicio). */
    private function al(): string
    {
        return 'Al 31 de diciembre de ' . $this->anio . ($this->primerEjercicio ? '' : ' y ' . ($this->anio - 1));
    }

    /** Período de los estados de flujos y resultados. */
    private function por(): string
    {
        return $this->primerEjercicio
            ? 'Por el ejercicio terminado el 31 de diciembre de ' . $this->anio
            : 'Por los años terminados el 31 de diciembre de ' . $this->anio . ' y ' . ($this->anio - 1);
    }

    /** La fila no tiene valores en ninguno de los años que se muestran. */
    private function vacia(array $f): bool
    {
        return abs((float) $f['actual']) < 0.005 && ($this->primerEjercicio || abs((float) $f['anterior']) < 0.005);
    }

    private function generar(array $d): void
    {
        $this->empresa = $d['empresa'];
        $this->cifras = $d['cifras'];
        $this->nivel = (int) $d['presentacion']['nivel'];
        $this->anio = (int) $d['presentacion']['anio'];
        $this->primerEjercicio = PresentacionAnualService::esPrimerEjercicio($d['presentacion']);

        // Número de cada nota (por orden) y cuentas que detallan.
        foreach (array_values($d['notas']) as $i => $n) {
            if ($n['anexo'] === 'cuenta' && $n['cuenta_codigo']) {
                $this->notaPorCuenta[(string) $n['cuenta_codigo']] = $i + 1;
            }
        }

        $this->crearDocumento('Estados financieros ' . $this->anio);
        $this->portada($d);

        $firmantes = $this->firmantes($d);
        $this->situacionFinanciera();
        $this->firmas($firmantes);
        $this->resultados();
        $this->firmas($firmantes);
        $this->cambiosPatrimonio();
        $this->firmas($firmantes);
        $this->flujosEfectivo();
        $this->firmas($firmantes);
        $this->notas($d);
        $this->firmas($firmantes);
    }

    // ───────────────────────────── Documento ─────────────────────────────

    // ───────────────────────────── Portada ─────────────────────────────

    private function portada(array $d): void
    {
        $pdf = $this->pdf;
        $this->tituloPagina = '';
        $pdf->AddPage('P');
        $w = $this->ancho();

        $logo = $this->resolverLogo($this->empresa);
        $y = 60.0;
        if ($logo !== '') {
            try {
                if (strtolower(pathinfo($logo, PATHINFO_EXTENSION)) === 'svg') {
                    $pdf->ImageSVG($logo, $this->mL + $w / 2 - 25, 35, 50, 30, '', 'T', '', 0, false);
                } else {
                    $pdf->Image($logo, $this->mL + $w / 2 - 25, 35, 50, 30, '', '', 'T', false, 300, '', false, false, 0, 'CM');
                }
                $y = 80.0;
            } catch (\Throwable $e) {
                $y = 60.0;
            }
        }

        $pdf->SetY($y);
        $pdf->SetTextColor(...self::AZUL);
        $pdf->SetFont('helvetica', 'B', 18);
        $pdf->MultiCell($w, 9, mb_strtoupper((string) ($this->empresa['nombre'] ?? '')), 0, 'C');
        $pdf->SetFont('helvetica', '', 10);
        $pdf->SetTextColor(60, 60, 60);
        $lineas = ['RUC ' . ($this->empresa['ruc'] ?? '')];
        if (!empty($d['ficha']['expediente_supercias'])) {
            $lineas[] = 'Expediente Superintendencia de Compañías N.º ' . $d['ficha']['expediente_supercias'];
        }
        foreach ($lineas as $l) {
            $pdf->Cell($w, 6, $l, 0, 1, 'C');
        }

        $pdf->Ln(25);
        $pdf->SetDrawColor(...self::AZUL);
        $pdf->SetLineWidth(0.6);
        $pdf->Line($this->mL + 30, $pdf->GetY(), $this->mL + $w - 30, $pdf->GetY());
        $pdf->Ln(8);
        $pdf->SetTextColor(...self::AZUL);
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell($w, 9, 'ESTADOS FINANCIEROS', 0, 1, 'C');
        $pdf->SetFont('helvetica', '', 11);
        $pdf->SetTextColor(40, 40, 40);
        $pdf->Cell($w, 7, $this->al(), 0, 1, 'C');
        $pdf->Cell($w, 7, 'con sus notas explicativas', 0, 1, 'C');
        $pdf->Ln(8);
        $pdf->Line($this->mL + 30, $pdf->GetY(), $this->mL + $w - 30, $pdf->GetY());
        $pdf->SetLineWidth(0.2);

        $pdf->Ln(14);
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->SetTextColor(...self::AZUL);
        $pdf->Cell($w, 6, 'CONTENIDO', 0, 1, 'C');
        $pdf->SetFont('helvetica', '', 9);
        $pdf->SetTextColor(40, 40, 40);
        foreach (['Estado de situación financiera', 'Estado de resultados integrales', 'Estado de cambios en el patrimonio',
                  'Estado de flujos de efectivo', 'Notas a los estados financieros'] as $c) {
            $pdf->Cell($w, 5.5, $c, 0, 1, 'C');
        }
        $pdf->SetTextColor(0, 0, 0);
    }

    // ───────────────────────────── Estados ─────────────────────────────

    private function situacionFinanciera(): void
    {
        $this->nuevaPagina('ESTADO DE SITUACIÓN FINANCIERA', $this->al());
        $this->tablaComparativa();
        $esf = $this->cifras['esf'];
        $t = $esf['totales'];
        $this->seccion($esf['filas']['activos'], 'TOTAL ACTIVO', $t['activos']);
        $this->seccion($esf['filas']['pasivos'], 'TOTAL PASIVO', $t['pasivos']);
        $this->seccion($esf['filas']['patrimonio'], 'TOTAL PATRIMONIO', $t['patrimonio']);
        $this->filaTotal('TOTAL PASIVO Y PATRIMONIO', $t['pasivo_patrimonio'], true);
    }

    private function resultados(): void
    {
        $this->nuevaPagina('ESTADO DE RESULTADOS INTEGRALES', $this->por());
        $this->tablaComparativa();
        $eri = $this->cifras['eri'];
        $t = $eri['totales'];
        $this->seccion($eri['filas']['ingresos'], 'TOTAL INGRESOS', $t['ingresos']);
        $this->seccion($eri['filas']['costos'], 'TOTAL COSTOS', $t['costos']);
        $this->filaTotal('UTILIDAD (PÉRDIDA) BRUTA', $t['utilidad_bruta'], false);
        $this->seccion($eri['filas']['gastos'], 'TOTAL GASTOS', $t['gastos']);
        $this->filaTotal('RESULTADO DEL EJERCICIO', $t['utilidad_neta'], true);
    }

    private function cambiosPatrimonio(): void
    {
        $ecp = $this->cifras['ecp'] ?? null;
        $cols = $ecp['columnas'] ?? [];
        $horizontal = count($cols) > 3;
        $this->nuevaPagina('ESTADO DE CAMBIOS EN EL PATRIMONIO', 'Por el año terminado el 31 de diciembre de ' . $this->anio, $horizontal ? 'L' : 'P');
        if (!$ecp || !$cols) {
            $this->noDisponible($this->cifras['ecp_error'] ?? 'No hay movimientos de patrimonio mapeados a la Superintendencia.');
            return;
        }
        $w = $this->ancho();
        $anchoConcepto = $horizontal ? 70.0 : 80.0;
        $anchoValor = ($w - $anchoConcepto) / (count($cols) + 1);
        $this->anchos = array_merge([$anchoConcepto], array_fill(0, count($cols) + 1, $anchoValor));
        $this->cabecera = array_merge(['Concepto'], array_values($cols), ['Total']);
        $this->dibujarCabeceraTabla(true);

        foreach ($ecp['filas'] as $fila => $nombre) {
            $vals = $ecp['valores'][$fila] ?? [];
            $total = array_sum($vals);
            $resaltada = strlen((string) $fila) <= 4; // 99, 9901, 9902: saldos y subtotales
            $celdas = [$nombre];
            foreach (array_keys($cols) as $c) {
                $celdas[] = $this->dinero((float) ($vals[$c] ?? 0));
            }
            $celdas[] = $this->dinero($total);
            $this->filaTabla($celdas, $resaltada, $resaltada ? self::AZUL_SUAVE : null, 6.5);
        }
    }

    private function flujosEfectivo(): void
    {
        $this->nuevaPagina('ESTADO DE FLUJOS DE EFECTIVO', $this->por());
        $efe = $this->cifras['efe'] ?? null;
        if (!$efe || empty($efe['filas'])) {
            $this->noDisponible($this->cifras['efe_error'] ?? 'No hay movimientos de efectivo mapeados a la Superintendencia.');
            return;
        }
        $this->tablaComparativa(false);
        foreach ($efe['filas'] as $f) {
            $nivel = (int) $f['nivel'];
            $this->filaCuenta($f['nombre'], null, $nivel, (float) $f['actual'], (float) $f['anterior'], $nivel <= 1);
        }
    }

    /** Encabezados de los estados comparativos: Cuenta | Nota | año | año anterior. */
    private function tablaComparativa(bool $conNota = true): void
    {
        $w = $this->ancho();
        $anchoValor = 32.0;
        $anchoNota = $conNota ? 12.0 : 0.0;
        // En el primer ejercicio la columna del año anterior queda con ancho 0 (no se dibuja).
        $anterior = $this->primerEjercicio ? 0.0 : $anchoValor;
        $this->anchos = [$w - $anchoNota - $anchoValor - $anterior, $anchoNota, $anchoValor, $anterior];
        $this->cabecera = ['', $conNota ? 'Nota' : '', (string) $this->anio, $this->primerEjercicio ? '' : (string) ($this->anio - 1)];
        $this->dibujarCabeceraTabla();
    }

    /** Filas de una sección (hasta el nivel de la presentación, sin las que quedan en cero) y su total. */
    private function seccion(array $filas, string $etiquetaTotal, array $total): void
    {
        foreach ($filas as $f) {
            $nivel = (int) $f['nivel'];
            if ($nivel > $this->nivel || $this->vacia($f)) {
                continue;
            }
            $nota = $this->notaPorCuenta[(string) $f['codigo']] ?? null;
            $this->filaCuenta((string) $f['nombre'], $nota, $nivel, (float) $f['actual'], (float) $f['anterior'], $nivel <= 1 || !empty($f['resultado']));
        }
        $this->filaTotal($etiquetaTotal, $total, false);
        $this->pdf->Ln(2);
    }

    private function filaCuenta(string $nombre, ?int $nota, int $nivel, float $actual, float $anterior, bool $negrita): void
    {
        $sangria = str_repeat('    ', max(0, $nivel - 1));
        $this->filaTabla(
            [$sangria . ($nivel <= 1 ? mb_strtoupper($nombre) : $nombre), $nota ? (string) $nota : '', $this->dinero($actual), $this->dinero($anterior)],
            $negrita
        );
    }

    /** @param array{0:float,1:float} $valores */
    private function filaTotal(string $etiqueta, array $valores, bool $final): void
    {
        $this->filaTabla([$etiqueta, '', $this->dinero((float) $valores[0]), $this->dinero((float) $valores[1])], true, $final ? self::AZUL_SUAVE : self::GRIS_FILA);
    }

    private function noDisponible(string $motivo): void
    {
        $pdf = $this->pdf;
        $pdf->Ln(6);
        $pdf->SetFont('helvetica', 'I', 9);
        $pdf->SetTextColor(...self::GRIS_TEXTO);
        $pdf->MultiCell($this->ancho(), 5, 'Este estado no se pudo generar con las cifras de la presentación: ' . $motivo
            . ' Corrija el mapeo con «Revisar Supercias» y use «Actualizar cifras».', 0, 'L');
        $pdf->SetTextColor(0, 0, 0);
    }

    // ───────────────────────────── Tablas ─────────────────────────────

    // ───────────────────────────── Notas ─────────────────────────────

    private function notas(array $d): void
    {
        $this->nuevaPagina('NOTAS A LOS ESTADOS FINANCIEROS', $this->al());
        $pdf = $this->pdf;
        $w = $this->ancho();
        if (!$d['notas']) {
            $this->noDisponible('la presentación no tiene notas.');
            return;
        }
        foreach (array_values($d['notas']) as $i => $n) {
            if ($pdf->GetY() > $pdf->getPageHeight() - 45) {
                $pdf->AddPage('P');
            }
            $pdf->Ln(2);
            $pdf->SetFont('helvetica', 'B', 10);
            $pdf->SetTextColor(...self::AZUL);
            $pdf->MultiCell($w, 5.5, ($i + 1) . '. ' . mb_strtoupper((string) $n['titulo']), 0, 'L');
            $pdf->SetTextColor(0, 0, 0);
            $pdf->Ln(1);
            if (!empty($n['contenido'])) {
                $pdf->SetFont('helvetica', '', 9);
                $pdf->writeHTML($this->htmlParaPdf((string) $n['contenido']), true, false, true, false, '');
            }
            if ($n['anexo'] === 'cuenta' && $n['cuenta_codigo']) {
                $this->anexoCuenta((string) $n['cuenta_codigo']);
            } elseif ($n['anexo'] === 'socios') {
                $this->anexoSocios($d['socios'], $d['ficha'] ?? null);
            }
            $this->anchos = [];
            $pdf->Ln(2);
        }
    }

    /** Subcuentas directas de la cuenta, con sus dos años, y la cuenta como total. */
    private function anexoCuenta(string $codigo): void
    {
        [$cuenta, $hijas] = $this->buscarCuenta($codigo);
        if ($cuenta === null) {
            return;
        }
        $w = $this->ancho();
        $this->anchos = $this->primerEjercicio ? [$w - 32, 0, 32, 0] : [$w - 64, 0, 32, 32];
        $this->cabecera = ['', '', (string) $this->anio, $this->primerEjercicio ? '' : (string) ($this->anio - 1)];
        $this->pdf->Ln(1);
        $this->dibujarCabeceraTabla();
        foreach ($hijas as $h) {
            if ($this->vacia($h)) {
                continue;
            }
            $this->filaTabla([(string) $h['nombre'], '', $this->dinero((float) $h['actual']), $this->dinero((float) $h['anterior'])]);
        }
        $this->filaTotal('TOTAL', [(float) $cuenta['actual'], (float) $cuenta['anterior']], false);
    }

    /** @return array{0:?array, 1:list<array>} la cuenta y sus subcuentas directas */
    private function buscarCuenta(string $codigo): array
    {
        foreach (['esf', 'eri'] as $estado) {
            foreach ($this->cifras[$estado]['filas'] ?? [] as $filas) {
                foreach ($filas as $i => $r) {
                    if (!empty($r['resultado']) || (string) $r['codigo'] !== $codigo) {
                        continue;
                    }
                    $hijas = [];
                    $nivelHija = null;
                    for ($j = $i + 1; isset($filas[$j]); $j++) {
                        $h = $filas[$j];
                        if (!empty($h['resultado']) || !str_starts_with((string) $h['codigo'], $codigo . '.')) {
                            break;
                        }
                        $nivelHija ??= (int) $h['nivel'];
                        if ((int) $h['nivel'] === $nivelHija) {
                            $hijas[] = $h;
                        }
                    }
                    return [$r, $hijas];
                }
            }
        }
        return [null, []];
    }

    private function anexoSocios(array $socios, ?array $ficha): void
    {
        if (!$socios) {
            return;
        }
        $pdf = $this->pdf;
        $w = $this->ancho();
        $unidad = ($ficha['tipo_compania'] ?? '') === 'CIA_LTDA' ? 'Participaciones' : 'Acciones';
        $this->anchos = [28, $w - 28 - 22 - 26 - 26 - 16, 22, 26, 26, 16];
        $this->cabecera = ['Identificación', 'Socio / accionista', 'Nacionalidad', $unidad, 'Capital', '%'];
        $pdf->Ln(1);
        $this->dibujarCabeceraTabla(true);
        $totalCap = 0.0;
        $totalAcc = 0.0;
        foreach ($socios as $s) {
            $totalCap += (float) $s['capital'];
            $totalAcc += (float) ($s['numero_acciones'] ?? 0);
            $this->filaSocio([
                (string) $s['identificacion'], (string) $s['nombre'], (string) ($s['nacionalidad'] ?? ''),
                $s['numero_acciones'] !== null ? number_format((float) $s['numero_acciones'], 0, '.', ',') : '',
                $this->dinero((float) $s['capital']),
                $s['porcentaje'] !== null ? number_format((float) $s['porcentaje'], 2, '.', ',') . '%' : '',
            ], false);
        }
        $this->filaSocio(['', 'TOTAL', '', $totalAcc > 0 ? number_format($totalAcc, 0, '.', ',') : '', $this->dinero($totalCap), '100.00%'], true);
    }

    private function filaSocio(array $celdas, bool $total): void
    {
        $pdf = $this->pdf;
        if ($pdf->GetY() + 5 > $pdf->getPageHeight() - 20) {
            $pdf->AddPage('P');
            $this->dibujarCabeceraTabla(true);
        }
        $pdf->SetFont('helvetica', $total ? 'B' : '', 7.5);
        $pdf->SetFillColor(...self::GRIS_FILA);
        $pdf->SetDrawColor(...self::GRIS_LINEA);
        foreach ($celdas as $i => $t) {
            $pdf->Cell($this->anchos[$i], 5, $this->ajustar($pdf, $t, $this->anchos[$i] - 1), 'B', 0, $i >= 3 ? 'R' : 'L', $total);
        }
        $pdf->Ln(5);
    }

    // ───────────────────────────── Firmas ─────────────────────────────

    /**
     * Representante legal: el administrador activo marcado como tal en Datos societarios; si
     * no hay, el de Configuración › Empresas. Contador: el de Configuración › Empresas.
     */
    private function firmantes(array $d): array
    {
        return self::firmantesPaquete($d);
    }

    /** Firmantes del paquete (también los usa la firma electrónica, Fase 4). */
    public static function firmantesPaquete(array $d): array
    {
        $rep = $d['representante'] ?? null;
        $emp = $d['empresa'] ?? [];
        return [
            ['cargo' => 'REPRESENTANTE LEGAL',
             'nombre' => $rep['nombre'] ?? (string) ($emp['nom_rep_legal'] ?? ''),
             'id' => $rep['identificacion'] ?? (string) ($emp['ced_rep_legal'] ?? ''),
             'etiqueta' => 'C.I.'],
            ['cargo' => 'CONTADOR',
             'nombre' => (string) ($emp['nombre_contador'] ?? ''),
             'id' => (string) ($emp['ruc_contador'] ?? ''),
             'etiqueta' => 'RUC'],
        ];
    }

    // ───────────────────────────── Utilitarios ─────────────────────────────

}
