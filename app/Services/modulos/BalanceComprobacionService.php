<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\ColumnasReporte;
use App\repositories\modulos\BalanceComprobacionRepository;
use App\Services\ReportService;
use TCPDF;

class BalanceComprobacionService
{
    private BalanceComprobacionRepository $repository;
    private ReportService $reportService;

    public function __construct(BalanceComprobacionRepository $repository, ReportService $reportService)
    {
        $this->repository = $repository;
        $this->reportService = $reportService;
    }

    public function getAniosDisponibles(int $idEmpresa): array
    {
        return $this->repository->getAniosDisponibles($idEmpresa);
    }

    public function getCentrosCostoActivos(int $idEmpresa): array
    {
        return $this->repository->getCentrosCostoActivos($idEmpresa);
    }

    public function getProyectosActivos(int $idEmpresa): array
    {
        return $this->repository->getProyectosActivos($idEmpresa);
    }

    /**
     * Balance de comprobación del rango de fechas: debe/haber por cuenta (con rollup opcional
     * a cuentas agrupadoras hasta $nivelReporte) y su saldo neto (deudor o acreedor). Sin saldo
     * inicial: solo se calculan los movimientos dentro del rango filtrado.
     */
    public function generar(int $idEmpresa, string $fechaInicio, string $fechaFin, ?int $idCentroCosto = null, ?int $idProyecto = null, int $nivelReporte = 5): array
    {
        $saldos = $this->repository->getSaldos($idEmpresa, $fechaInicio, $fechaFin, $idCentroCosto, $idProyecto);

        // Cuadre general: suma de los movimientos reales (nivel de detalle), independiente del
        // nivel de agrupación elegido para la tabla.
        $totalDebeGeneral = 0.0;
        $totalHaberGeneral = 0.0;
        foreach ($saldos as $s) {
            $totalDebeGeneral += (float) $s['total_debe'];
            $totalHaberGeneral += (float) $s['total_haber'];
        }

        // Rollup: cada cuenta acumula el movimiento de sus hijas por prefijo de código.
        foreach ($saldos as &$cuenta) {
            $cuenta['debe_rollup'] = (float) $cuenta['total_debe'];
            $cuenta['haber_rollup'] = (float) $cuenta['total_haber'];
        }
        unset($cuenta);

        $debeHijos = [];
        $haberHijos = [];
        foreach ($saldos as $hijo) {
            foreach (EstadosFinancierosService::codigosPadre((string) $hijo['codigo']) as $codigoPadre) {
                $debeHijos[$codigoPadre] = ($debeHijos[$codigoPadre] ?? 0.0) + (float) $hijo['total_debe'];
                $haberHijos[$codigoPadre] = ($haberHijos[$codigoPadre] ?? 0.0) + (float) $hijo['total_haber'];
            }
        }
        foreach ($saldos as &$padre) {
            $padre['debe_rollup'] += $debeHijos[$padre['codigo']] ?? 0.0;
            $padre['haber_rollup'] += $haberHijos[$padre['codigo']] ?? 0.0;
        }
        unset($padre);

        $cuentas = [];
        foreach ($saldos as $cuenta) {
            if ((int) $cuenta['nivel'] > $nivelReporte) {
                continue;
            }

            $debe = round($cuenta['debe_rollup'], 2);
            $haber = round($cuenta['haber_rollup'], 2);
            if ($debe === 0.0 && $haber === 0.0) {
                continue;
            }

            $neto = $debe - $haber;
            $cuentas[] = [
                'id_cuenta' => (int) $cuenta['id_cuenta'],
                'codigo' => $cuenta['codigo'],
                'nombre' => $cuenta['nombre'],
                'nivel' => (int) $cuenta['nivel'],
                'debe' => $debe,
                'haber' => $haber,
                'saldo_deudor' => $neto > 0 ? $neto : 0.0,
                'saldo_acreedor' => $neto < 0 ? abs($neto) : 0.0,
            ];
        }

        $totalDebe = round($totalDebeGeneral, 2);
        $totalHaber = round($totalHaberGeneral, 2);

        return [
            'cuentas' => $cuentas,
            'totales' => [
                'debe' => $totalDebe,
                'haber' => $totalHaber,
                'saldo_deudor' => round(array_sum(array_column($cuentas, 'saldo_deudor')), 2),
                'saldo_acreedor' => round(array_sum(array_column($cuentas, 'saldo_acreedor')), 2),
            ],
            'cuadrado' => abs($totalDebe - $totalHaber) < 0.01,
        ];
    }

    /** @param array $columnas columnas visibles en el Excel (ReportePersonalizacionService::resolver()) */
    public function exportarExcel(array $datos, string $empresaNombre, string $rangoFechas, array $columnas): void
    {
        $headers = [];
        $filaTotal = [];
        foreach ($columnas as $clave => $col) {
            $headers[] = $col['excel'][0];
            $filaTotal[] = $col['suma'] !== null ? $datos['totales'][$col['suma']] : ($clave === 'nombre' ? 'TOTALES' : '');
        }

        $filas = [];
        foreach ($datos['cuentas'] as $cuenta) {
            $filas[] = array_map(static fn (string $clave) => $cuenta[$clave], array_keys($columnas));
        }
        $filas[] = $filaTotal;

        $this->reportService->exportToExcel('Balance_Comprobacion', $headers, $filas, 'Balance Comprobación', "{$empresaNombre} - Balance de Comprobación ({$rangoFechas})");
    }

    /** @param array $columnas columnas visibles en el PDF (ReportePersonalizacionService::resolver()) */
    public function exportarPdf(array $datos, string $empresaNombre, string $rangoFechas, array $columnas, bool $horizontal = false): void
    {
        $pdf = new TCPDF($horizontal ? 'L' : 'P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Sistema Contable');
        $pdf->SetAuthor($empresaNombre);
        $pdf->SetTitle('Balance de Comprobación');

        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->AddPage();

        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->Cell(0, 10, strtoupper($empresaNombre), 0, 1, 'C');
        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->Cell(0, 8, 'BALANCE DE COMPROBACIÓN', 0, 1, 'C');
        $pdf->SetFont('helvetica', '', 10);
        $pdf->Cell(0, 8, 'Período: ' . $rangoFechas, 0, 1, 'C');
        $pdf->Ln(5);

        $formatoDinero = function ($val) {
            return number_format((float) $val, 2, '.', ',');
        };

        // Ancho (%) de cada columna visible, según su peso en el catálogo.
        $anchos = ColumnasReporte::anchosPdf(array_column(array_map(
            static fn (string $clave, array $col): array => [$clave, $col['ancho']], array_keys($columnas), $columnas
        ), 1, 0));
        $textos = array_filter($columnas, static fn (array $col): bool => $col['suma'] === null);

        // Las filas se dibujan directamente (sin writeHTML, que procesa la tabla entera varias
        // veces). Medidas: relleno de 3 pt, borde de 1 pt y letra de 8 pt (títulos y totales, 9 pt).
        $pt = 25.4 / 72;
        $pdf->setCellPadding(3 * $pt);
        $pdf->SetLineStyle(['width' => $pt, 'color' => [0, 0, 0]]);
        $margenes = $pdf->getMargins();
        $util     = $pdf->getPageWidth() - $margenes['left'] - $margenes['right'];
        $limite   = $pdf->getPageHeight() - $pdf->getBreakMargin();

        // Dibuja una fila de celdas [ancho %, texto, alineación]; si no cabe en la hoja, abre otra
        // y llama a $alSaltar, que repite los títulos de las columnas.
        $fila = static function (array $celdas, string $estilo, float $letra, ?array $fondo, array $color, ?callable $alSaltar = null) use ($pdf, $pt, $util, $limite): void {
            $pdf->SetFont('helvetica', $estilo, $letra);
            $lineas = 1;
            foreach ($celdas as [$w, $txt]) {
                $lineas = max($lineas, $pdf->getNumLines($txt, $w / 100 * $util));
            }
            $alto = ($lineas * $letra * $pdf->getCellHeightRatio() + 6) * $pt;
            if ($alSaltar !== null && $pdf->GetY() + $alto > $limite) {
                $pdf->AddPage();
                $alSaltar();
                $pdf->SetFont('helvetica', $estilo, $letra);
            }
            $pdf->SetTextColorArray($color);
            if ($fondo !== null) {
                $pdf->SetFillColorArray($fondo);
            }
            $x = $pdf->GetX();
            $y = $pdf->GetY();
            foreach ($celdas as [$w, $txt, $al]) {
                $pdf->MultiCell($w / 100 * $util, $alto, $txt, 1, $al, $fondo !== null, 0, $x, $y);
                $x += $w / 100 * $util;
            }
            $pdf->Ln($alto);
        };

        $titulos = [];
        foreach ($columnas as $clave => $col) {
            $titulos[] = [$anchos[$clave], $col['corto'], $col['suma'] !== null ? 'R' : 'L'];
        }
        $cabecera = static fn () => $fila($titulos, 'B', 9, [240, 240, 240], [0, 0, 0]);

        $cabecera();
        foreach ($datos['cuentas'] as $cuenta) {
            $celdas = [];
            foreach ($columnas as $clave => $col) {
                $celdas[] = $col['suma'] !== null
                    ? [$anchos[$clave], $formatoDinero($cuenta[$clave]), 'R']
                    : [$anchos[$clave], trim((string) preg_replace('/\s+/u', ' ', (string) $cuenta[$clave])), 'L'];
            }
            $fila($celdas, '', 8, null, [0, 0, 0], $cabecera);
        }

        // TOTALES ocupa las columnas de texto (Código y Cuenta); luego, el total de cada valor.
        $celdas = [[array_sum(array_intersect_key($anchos, $textos)), 'TOTALES', 'R']];
        foreach (array_diff_key($columnas, $textos) as $clave => $col) {
            $celdas[] = [$anchos[$clave], $formatoDinero($datos['totales'][$col['suma']]), 'R'];
        }
        $fila($celdas, 'B', 9, [52, 58, 64], [255, 255, 255], $cabecera);

        $filename = 'Balance_Comprobacion_' . date('YmdHis') . '.pdf';
        if (ob_get_length()) ob_end_clean();
        $pdf->Output($filename, 'D');
        exit;
    }
}
