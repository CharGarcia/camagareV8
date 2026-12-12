<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\Helpers\ColumnasReporte;
use App\Services\modulos\FlujoCajaService;
use App\Services\modulos\ReportePersonalizacionService;
use App\repositories\modulos\FlujoCajaRepository;
use App\repositories\modulos\CuentasPorCobrarRepository;
use App\repositories\modulos\CuentasPorPagarRepository;
use App\repositories\modulos\RolPagoRepository;

class FlujoCajaController extends BaseModuloController
{
    /** Única vista del reporte en App\Helpers\ColumnasReporte::CATALOGO. */
    private const VISTA = 'PERIODOS';

    private FlujoCajaService $service;

    protected function getRutaModulo(): string
    {
        return 'modulos/flujo-caja';
    }

    public function __construct()
    {
        parent::__construct();
        $this->service = new FlujoCajaService(
            new FlujoCajaRepository(),
            new CuentasPorCobrarRepository(),
            new CuentasPorPagarRepository(),
            new RolPagoRepository()
        );
    }

    public function index(): void
    {
        $this->requireLeer();

        $this->viewWithLayout('layouts.main', 'modulos/flujo_caja/index', [
            'titulo' => 'Flujo de Caja',
            'perm' => $this->getPermisos(),
            'rutaModulo' => $this->getRutaModulo(),
            'fullWidth' => true,
            'base' => BASE_URL,
            // Columnas de la tabla según la personalización de la empresa (botón «Personalizar»):
            // todas las del catálogo, con `visible` y `defecto`.
            'columnasFlujo' => ReportePersonalizacionService::crear()
                ->pantallaJs((int) $_SESSION['id_empresa'], $this->getRutaModulo(), self::VISTA),
        ]);
    }

    private function getFiltros(): array
    {
        $hoy = date('Y-m-d');
        $filtros = [
            'desde' => trim($_REQUEST['desde'] ?? date('Y-m-d', strtotime($hoy . ' -30 days'))),
            'hasta' => trim($_REQUEST['hasta'] ?? date('Y-m-d', strtotime($hoy . ' +30 days'))),
            'agrupacion' => trim($_REQUEST['agrupacion'] ?? 'dia'),
            'movimiento' => trim($_REQUEST['movimiento'] ?? FlujoCajaService::MOV_TODO),
            // Solo descriptivo (para el PDF): el rango ya llega resuelto en desde/hasta.
            'periodo_txt' => mb_substr(trim((string) ($_REQUEST['periodo_txt'] ?? '')), 0, 60),
        ];
        // Un filtro oculto con «Personalizar» (empresa o usuario) no filtra: vuelve a su valor
        // por defecto aunque el navegador mande otro (p. ej. un favorito guardado antes).
        return ReportePersonalizacionService::crear()
            ->aplicarFiltrosOcultos((int) $_SESSION['id_empresa'], $this->getRutaModulo(), $filtros);
    }

    private function lineaTiempo(int $idEmpresa, array $f): array
    {
        return $this->service->getLineaTiempo($idEmpresa, $f['desde'], $f['hasta'], $f['agrupacion'], $f['movimiento']);
    }

    /**
     * Columnas visibles en pantalla, Excel y PDF y orientación del PDF según la
     * personalización de la empresa (App\Helpers\ColumnasReporte). Sin personalizar:
     * pantalla y PDF con Período, Tipo, Entradas, Salidas y Saldo; Excel además con Neto.
     */
    private function columnasFlujo(): array
    {
        return ReportePersonalizacionService::crear()
            ->resolver((int) $_SESSION['id_empresa'], $this->getRutaModulo(), self::VISTA);
    }

    /** Etiqueta del período tal como se ve en pantalla: d-m-Y, o «Mes Año» al agrupar por mes. */
    private function etiquetaPeriodo(string $periodo, string $agrupacion): string
    {
        if ($agrupacion === 'mes') {
            $meses = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
            [$a, $m] = array_pad(explode('-', $periodo), 2, '01');
            return ($meses[(int) $m - 1] ?? $m) . ' ' . $a;
        }
        $ts = strtotime($periodo);
        return $ts ? date('d-m-Y', $ts) : $periodo;
    }

    /** Valores de una fila del flujo por clave de columna del catálogo. */
    private function valoresFila(array $p, string $agrupacion): array
    {
        return [
            'periodo'  => $this->etiquetaPeriodo((string) $p['periodo'], $agrupacion),
            'tipo'     => $p['real'] ? 'Real' : 'Proyectado',
            'entradas' => (float) $p['entradas'],
            'salidas'  => (float) $p['salidas'],
            'neto'     => round((float) $p['entradas'] - (float) $p['salidas'], 2),
            'saldo'    => (float) $p['saldo'],
        ];
    }

    public function getLineaTiempoAjax(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $f = $this->getFiltros();

        try {
            $data = $this->lineaTiempo($idEmpresa, $f);
            $this->json(['ok' => true] + $data);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
    }

    /**
     * Excel (.xlsx) con el formato común (App\Services\ReportService): nombre de la empresa,
     * filtros aplicados, una columna por cada columna de la personalización de la empresa
     * (importes como número con dos decimales) y la fila de TOTALES.
     */
    public function exportExcel(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $f = $this->getFiltros();

        try {
            $data = $this->lineaTiempo($idEmpresa, $f);
            $columnas = $this->columnasFlujo()['excel'];
            $empresa = (new \App\models\Empresa())->getPorId($idEmpresa) ?? [];

            $headers = [];
            $formatos = [];
            foreach ($columnas as $clave => $col) {
                foreach ($col['excel'] as $t) {
                    $headers[] = $t;
                }
                if (in_array($clave, ['entradas', 'salidas', 'neto', 'saldo'], true)) {
                    $formatos[count($headers)] = '#,##0.00';
                }
            }

            $filas = [];
            $tot = ['entradas' => 0.0, 'salidas' => 0.0, 'neto' => 0.0];
            foreach ($data['periodos'] as $p) {
                $v = $this->valoresFila($p, $f['agrupacion']);
                $fila = [];
                foreach (array_keys($columnas) as $clave) {
                    $fila[] = is_float($v[$clave]) ? round($v[$clave], 2) : $v[$clave];
                    if (isset($tot[$clave])) {
                        $tot[$clave] += $v[$clave];
                    }
                }
                $filas[] = $fila;
            }
            // Fila de totales del rango: entradas, salidas y neto (el saldo es acumulado, no se suma).
            if ($filas) {
                $fila = [];
                foreach (array_keys($columnas) as $i => $clave) {
                    $fila[] = $i === 0 ? 'TOTALES' : (isset($tot[$clave]) ? round($tot[$clave], 2) : '');
                }
                $filas[] = $fila;
            }

            $info = $this->describirFiltros($f);
            if (isset($columnas['saldo'])) {
                $info['Saldo inicial del período'] = '$' . number_format((float) $data['saldo_inicial'], 2);
            }
            (new \App\Services\ReportService())->exportToExcel(
                'flujo_caja_' . date('Ymd_His'), $headers, $filas, 'Flujo de Caja',
                (string) ($empresa['nombre'] ?? 'Flujo de Caja'), $info, $formatos
            );
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode(['ok' => false, 'error' => 'No se pudo generar el Excel: ' . $e->getMessage()]);
        }
        exit;
    }

    /** Filtros aplicados, para el encabezado del Excel y la caja «Filtros aplicados» del PDF. */
    private function describirFiltros(array $f): array
    {
        $agrupaciones = ['dia' => 'Día', 'semana' => 'Semana', 'mes' => 'Mes'];
        $fecha = static fn (string $d): string => date('d-m-Y', strtotime($d) ?: time());
        $txt = [];
        if ($f['periodo_txt'] !== '') {
            $txt['Período'] = $f['periodo_txt'];
        }
        $txt['Desde'] = $fecha($f['desde']);
        $txt['Hasta'] = $fecha($f['hasta']);
        $txt['Agrupado por'] = $agrupaciones[$f['agrupacion']] ?? 'Día';
        $txt['Movimiento'] = FlujoCajaService::MOVIMIENTOS[$f['movimiento']] ?? FlujoCajaService::MOVIMIENTOS[FlujoCajaService::MOV_TODO];
        return $txt;
    }

    /**
     * PDF con el formato común de los reportes (App\Helpers\ReportePdf): encabezado con el
     * logo de la empresa, caja «Filtros aplicados», banda de indicadores, listado con las
     * columnas y la orientación que eligió la empresa en «Personalizar» y fila de totales.
     */
    public function exportPdf(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $f = $this->getFiltros();

        try {
            $data = $this->lineaTiempo($idEmpresa, $f);
            $empresa = (new \App\models\Empresa())->getPorId($idEmpresa) ?? [];
            $nombreEmpresa = (string) ($empresa['nombre'] ?? 'Flujo de Caja');

            $cfg        = $this->columnasFlujo();
            $columnas   = $cfg['pdf'];
            $horizontal = (bool) $cfg['horizontal'];
            $pesos = [];
            foreach ($columnas as $clave => $col) {
                $pesos[$clave] = (float) $col['ancho'];
            }
            $w  = ColumnasReporte::anchosPdf($pesos);
            $pt = ColumnasReporte::fuentePdf(count($columnas), $horizontal);

            // Filas ya con los valores de cada columna (mismo texto que la pantalla).
            $filas = array_map(fn (array $p): array => $this->valoresFila($p, $f['agrupacion']), $data['periodos']);

            $money = static fn (float $v): string => '$' . number_format($v, 2);
            $rojo  = static fn (string $t): string => "<span style='color:#dc3545;'>{$t}</span>";
            $cols = [];
            foreach ($columnas as $clave => $col) {
                $c = [
                    'lbl' => $col['corto'],
                    'w'   => $w[$clave],
                    'cls' => ColumnasReporte::claseAlinear($col['alinear']),
                ];
                $c['val'] = match ($clave) {
                    'entradas' => static fn (array $r): string => "<span style='color:#198754;'>" . $money($r['entradas']) . '</span>',
                    'salidas'  => static fn (array $r): string => $rojo($money($r['salidas'])),
                    'neto'     => static fn (array $r): string => $r['neto'] < 0 ? $rojo($money($r['neto'])) : $money($r['neto']),
                    'saldo'    => static fn (array $r): string => '<b>' . ($r['saldo'] < 0 ? $rojo($money($r['saldo'])) : $money($r['saldo'])) . '</b>',
                    default    => static fn (array $r): string => htmlspecialchars((string) $r[$clave]),
                };
                // Totales del rango: entradas, salidas y neto. El saldo no se suma (es acumulado).
                if (in_array($clave, ['entradas', 'salidas', 'neto'], true)) {
                    $c['tot'] = static fn (array $rs): float => round(array_sum(array_column($rs, $clave)), 2);
                }
                $cols[] = $c;
            }

            $totEntradas = round(array_sum(array_column($filas, 'entradas')), 2);
            $totSalidas  = round(array_sum(array_column($filas, 'salidas')), 2);
            $conSaldo    = isset($columnas['saldo']);

            $fecha = static fn (string $d): string => date('d-m-Y', strtotime($d) ?: time());
            $filtrosTxt = $this->describirFiltros($f);

            $kpis = [];
            if ($conSaldo) {
                $kpis[] = ['Saldo inicial del período', $money((float) $data['saldo_inicial'])];
                $kpis[] = ['Saldo actual (hoy)', $money((float) $data['saldo_actual']), true];
            }
            $kpis[] = ['Entradas del rango', $money($totEntradas), false, '#198754'];
            $kpis[] = ['Salidas del rango', $money($totSalidas), false, '#dc3545'];
            $kpis[] = ['Neto del rango', $money(round($totEntradas - $totSalidas, 2)), true];

            $cabecera = \App\Helpers\ReportePdf::encabezado($idEmpresa, $nombreEmpresa, 'Flujo de Caja',
                    'Del ' . $fecha($f['desde']) . ' al ' . $fecha($f['hasta']))
                . \App\Helpers\ReportePdf::filtros($filtrosTxt)
                . \App\Helpers\ReportePdf::indicadores($kpis);

            $pdf = new \Spipu\Html2Pdf\Html2Pdf($horizontal ? 'L' : 'P', 'A4', 'es');
            \App\Helpers\ReportePdf::escribir($pdf, $pt, $cabecera, $cols, $filas, 'TOTALES',
                'Sin movimientos en el rango seleccionado.');
            $pdf->output('FlujoCaja_' . date('Ymd_His') . '.pdf', 'D');
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $esAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
                || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
            if ($esAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'No se pudo generar el PDF: ' . $e->getMessage()]);
            } else {
                echo 'Error al generar PDF: ' . htmlspecialchars($e->getMessage());
            }
        }
        exit;
    }
}
