<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\Helpers\OrdenListado;
use App\Helpers\PreferenciasHelper;
use App\repositories\modulos\DecimoTerceroRepository;
use App\Rules\modulos\DecimoTerceroRules;
use App\Services\LogSistemaService;
use App\Services\modulos\DecimoTerceroService;
use App\Services\modulos\DecimoTerceroExportService;
use App\Services\modulos\DecimoTerceroBorradorPdfService;

class DecimoTerceroController extends BaseModuloController
{
    private DecimoTerceroService $service;
    private const RUTA_MODULO = 'modulos/decimo-tercero';

    /** Columna y dirección por defecto del listado: lo más reciente primero. */
    private const ORDEN_COL = 'anio';
    private const ORDEN_DIR = 'DESC';

    /** Columnas de datos del listado (sin la de acciones). */
    private const COLSPAN = 8;

    public function __construct()
    {
        parent::__construct();
        $this->service = new DecimoTerceroService(new DecimoTerceroRepository(), new DecimoTerceroRules(), new LogSistemaService());
    }

    protected function getRutaModulo(): string
    {
        return self::RUTA_MODULO;
    }

    /**
     * Lo que comparten el listado, su búsqueda por AJAX y las exportaciones: texto
     * buscado, orden (una o varias columnas) y el filtro de registros propios (§6).
     * @return array{buscar:string, orden:array, ordenCol:string, ordenDir:string, idUsuarioFiltro:?int, prefs:array}
     */
    private function parametrosListado(): array
    {
        $prefs = PreferenciasHelper::getPreferenciasVista(self::RUTA_MODULO);
        $orden = OrdenListado::leer($prefs, self::ORDEN_COL, self::ORDEN_DIR);
        $perm  = $this->getPermisos();
        return [
            'buscar'          => trim((string) ($_GET['b'] ?? $_POST['b'] ?? '')),
            'orden'           => $orden,
            'ordenCol'        => OrdenListado::primeraCol($orden, self::ORDEN_COL),
            'ordenDir'        => OrdenListado::primeraDir($orden, self::ORDEN_DIR),
            'idUsuarioFiltro' => empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null,
            'prefs'           => $prefs,
        ];
    }

    private function urlExport(string $accion, string $buscar, array $orden): string
    {
        return BASE_URL . '/' . self::RUTA_MODULO . '/' . $accion . '?b=' . urlencode($buscar) . '&orden=' . urlencode(OrdenListado::aCadena($orden));
    }

    public function index(): void
    {
        $this->requireLeer();
        $perm      = $this->getPermisos();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $p         = $this->parametrosListado();
        $page      = max(1, (int) ($_GET['page'] ?? 1));
        $perPage   = $this->porPagina();

        $result     = $this->service->getListado($idEmpresa, $p['buscar'], $page, $perPage, $p['ordenCol'], $p['ordenDir'], $p['idUsuarioFiltro'], $p['orden']);
        $totalPages = $perPage > 0 ? (int) ceil($result['total'] / $perPage) : 1;

        $this->viewWithLayout('layouts.main', 'modulos.decimo_tercero.index', [
            'titulo'     => 'Décimo Tercero',
            'perm'       => $perm,
            'rutaModulo' => self::RUTA_MODULO,
            'rows'       => $result['rows'],
            'total'      => $result['total'],
            'page'       => $page,
            'totalPages' => $totalPages,
            'perPage'    => $perPage,
            'buscar'     => $p['buscar'],
            'ordenCol'   => $p['ordenCol'],
            'ordenDir'   => $p['ordenDir'],
            'ordenJson'  => OrdenListado::aJson($p['orden']),
            'ordenParam' => OrdenListado::aCadena($p['orden']),
            'vistaConfig' => $p['prefs'],
            'idEmpresa'  => $idEmpresa,
            'fullWidth'  => true,
            'aniosFiltro' => $this->service->getAniosListado($idEmpresa),
        ]);
    }

    public function searchAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $p         = $this->parametrosListado();
        $page      = max(1, (int) ($_GET['page'] ?? 1));
        $perPage   = $this->porPagina();

        $result     = $this->service->getListado($idEmpresa, $p['buscar'], $page, $perPage, $p['ordenCol'], $p['ordenDir'], $p['idUsuarioFiltro'], $p['orden']);
        $totalPages = $perPage > 0 ? (int) ceil($result['total'] / $perPage) : 1;
        $from = $result['total'] > 0 ? (($page - 1) * $perPage) + 1 : 0;
        $to   = $result['total'] > 0 ? min($page * $perPage, $result['total']) : 0;

        ob_start();
        if (empty($result['rows'])) {
            echo '<tr><td colspan="' . (self::COLSPAN + 1) . '" class="text-center py-5 text-muted"><i class="bi bi-cash-coin fs-3 d-block mb-2"></i>No se encontraron declaraciones.</td></tr>';
        } else {
            foreach ($result['rows'] as $r) echo self::renderFila($r);
        }
        $rowsHtml = ob_get_clean();

        $prev = $page <= 1 ? 'disabled' : '';
        $next = $page >= $totalPages ? 'disabled' : '';
        $pag = '<div class="btn-group btn-group-sm">'
            . '<button type="button" class="btn btn-outline-secondary border-end-0 rounded-end-0" ' . $prev . ' onclick="cambiarPaginaAjax(' . ($page - 1) . ')"><i class="bi bi-chevron-left"></i></button>'
            . '<button type="button" class="btn btn-outline-secondary rounded-start-0" ' . $next . ' onclick="cambiarPaginaAjax(' . ($page + 1) . ')"><i class="bi bi-chevron-right"></i></button></div>';

        echo json_encode([
            'ok'         => true,
            'rows'       => $rowsHtml,
            'pagination' => $pag,
            'info'       => "$from-$to/" . $result['total'],
            'total'      => $result['total'],
            'pdf_url'    => $this->urlExport('export-pdf', $p['buscar'], $p['orden']),
            'excel_url'  => $this->urlExport('export-excel', $p['buscar'], $p['orden']),
        ]);
        exit;
    }

    /** Textos de una fila tal como se muestran (pantalla, PDF y Excel salen de aquí). */
    private static function textosFila(array $r): array
    {
        $f = fn($v, string $fmt = 'd-m-Y') => !empty($v) ? date($fmt, strtotime((string) $v)) : '—';
        return [
            'anio'      => (string) (int) $r['anio'],
            'base'      => ($r['base_calculo'] ?? '') === 'todos' ? 'Todos los ingresos' : 'Solo IESS',
            'periodo'   => $f($r['fecha_desde'] ?? null) . ' — ' . $f($r['fecha_hasta'] ?? null),
            'limite'    => $f($r['fecha_limite_pago'] ?? null),
            'empleados' => (string) (int) $r['total_empleados'],
            'total'     => number_format((float) $r['total_valor'], 2),
            'estado'    => ucfirst((string) $r['estado']),
            'registro'  => $f($r['created_at'] ?? null, 'd-m-Y H:i:s'),
        ];
    }

    /** Fila del listado. La usan la vista (carga inicial) y searchAjax, para que no diverjan. */
    public static function renderFila(array $r): string
    {
        $h = fn($v) => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
        $t = self::textosFila($r);
        $colores = ['borrador' => 'secondary', 'calculado' => 'info'];
        $c = $colores[$r['estado']] ?? 'secondary';
        $estado = '<span class="badge bg-' . $c . ' bg-opacity-10 text-' . $c . ' border border-' . $c . ' border-opacity-25">' . $h($t['estado']) . '</span>';

        return '<tr class="dt-row" role="button" tabindex="0" data-row=\'' . htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8') . '\' onclick="abrirModalVer(this)">'
            . '<td class="ps-3 fw-medium" data-col="anio">' . $h($t['anio']) . '</td>'
            . '<td data-col="base">' . $h($t['base']) . '</td>'
            . '<td data-col="periodo">' . $h($t['periodo']) . '</td>'
            . '<td data-col="limite">' . $h($t['limite']) . '</td>'
            . '<td class="text-center" data-col="empleados">' . $h($t['empleados']) . '</td>'
            . '<td class="text-end fw-bold" data-col="total">$' . $h($t['total']) . '</td>'
            . '<td class="text-center" data-col="estado">' . $estado . '</td>'
            . '<td data-col="registro">' . $h($t['registro']) . '</td>'
            . '<td class="text-center pe-3" data-col="acciones" onclick="event.stopPropagation()">'
            . '<button class="btn btn-outline-danger btn-xs border-0 px-2" onclick="exportarBorradorPdf(' . (int) $r['id'] . ')" title="PDF borrador para revisión"><i class="bi bi-file-earmark-pdf"></i></button>'
            . '<button class="btn btn-outline-secondary btn-xs border-0 px-2" onclick="exportarCsv(' . (int) $r['id'] . ')" title="Archivo CSV para el Ministerio"><i class="bi bi-file-earmark-spreadsheet"></i></button>'
            . '</td></tr>';
    }

    /** Filas del listado completo (sin paginar), con la misma búsqueda y orden de pantalla. */
    private function filasExport(): array
    {
        $p = $this->parametrosListado();
        $data = $this->service->getListado((int) $_SESSION['id_empresa'], $p['buscar'], 1, 0, $p['ordenCol'], $p['ordenDir'], $p['idUsuarioFiltro'], $p['orden']);
        return $data['rows'];
    }

    public function exportPdf(): void
    {
        $this->requireLeer();
        try {
            $rows = $this->filasExport();
            $empresa = (new \App\models\Empresa())->getPorId((int) $_SESSION['id_empresa']);
            $nombreEmpresa = $empresa['nombre'] ?? '';
            $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

            // Html2Pdf: el ancho va en CADA celda de CADA fila (si no, reparte distinto por fila).
            $cols = [
                ['Año', 'anio', 8, 'left'], ['Base de cálculo', 'base', 17, 'left'], ['Período', 'periodo', 21, 'left'],
                ['Fecha límite', 'limite', 11, 'left'], ['Empleados', 'empleados', 9, 'center'], ['Total', 'total', 12, 'right'],
                ['Estado', 'estado', 9, 'center'], ['Registrado', 'registro', 13, 'left'],
            ];
            $suma = 0.0;
            $html = '<style>
                table { width: 100%; border-collapse: collapse; font-family: Arial, sans-serif; font-size: 8pt; }
                th { background: #f2f2f2; border: 1px solid #ccc; padding: 4px; }
                td { border: 1px solid #ccc; padding: 4px; }
                h1 { margin: 0; font-size: 14pt; color: #333; text-align: center; }
                h2 { margin: 3px 0 12px 0; color: #666; font-size: 10pt; text-align: center; }
            </style>
            <page backtop="10mm" backbottom="10mm" backleft="10mm" backright="10mm">
                <h1>' . $h($nombreEmpresa) . '</h1>
                <h2>DECLARACIONES DE DÉCIMO TERCERO</h2>
                <table><thead><tr>';
            foreach ($cols as [$titulo, , $w, $al]) {
                $html .= '<th style="width:' . $w . '%; text-align:' . $al . ';">' . $h($titulo) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($rows as $r) {
                $t = self::textosFila($r);
                $suma += (float) $r['total_valor'];
                $html .= '<tr>';
                foreach ($cols as [, $clave, $w, $al]) {
                    $html .= '<td style="width:' . $w . '%; text-align:' . $al . ';">' . $h($t[$clave]) . '</td>';
                }
                $html .= '</tr>';
            }
            if (empty($rows)) {
                $html .= '<tr><td colspan="8" style="width:100%; text-align:center;">Sin declaraciones.</td></tr>';
            } else {
                $html .= '<tr><td colspan="5" style="width:66%; text-align:right;"><b>Total</b></td>'
                    . '<td style="width:12%; text-align:right;"><b>' . number_format($suma, 2) . '</b></td>'
                    . '<td colspan="2" style="width:22%;"></td></tr>';
            }
            $html .= '</tbody></table></page>';

            $html2pdf = new \Spipu\Html2Pdf\Html2Pdf('P', 'A4', 'es');
            $html2pdf->writeHTML($html);
            $html2pdf->output('DecimoTercero_' . date('Ymd_His') . '.pdf', 'D');
            exit;
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            header('Content-Type: text/html; charset=utf-8');
            echo 'Error al generar PDF: ' . htmlspecialchars($e->getMessage());
            exit;
        }
    }

    public function exportExcel(): void
    {
        $this->requireLeer();
        try {
            $rows = $this->filasExport();
            $empresa = (new \App\models\Empresa())->getPorId((int) $_SESSION['id_empresa']);

            $headers = ['Año', 'Base de cálculo', 'Período', 'Fecha límite', 'Empleados', 'Total', 'Estado', 'Registrado'];
            $data = [];
            foreach ($rows as $r) {
                $t = self::textosFila($r);
                $data[] = [(int) $r['anio'], $t['base'], $t['periodo'], $t['limite'], (int) $r['total_empleados'], round((float) $r['total_valor'], 2), $t['estado'], $t['registro']];
            }
            (new \App\Services\ReportService())->exportToExcel('DecimoTercero', $headers, $data, 'Décimo Tercero', $empresa['nombre'] ?? '', [], [6 => '#,##0.00']);
            exit;
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            header('Content-Type: text/html; charset=utf-8');
            echo 'Error al generar Excel: ' . htmlspecialchars($e->getMessage());
            exit;
        }
    }

    public function calcularAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');
        try {
            $anio = (int) ($_POST['anio'] ?? 0);
            $baseCalculo = trim($_POST['base_calculo'] ?? '');
            $id = $this->service->calcular((int) $_SESSION['id_empresa'], $anio, $baseCalculo, (int) $_SESSION['id_usuario']);
            echo json_encode(['ok' => true, 'msg' => 'Décimo tercero calculado.', 'id' => $id]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function getDetalleAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $id = (int) ($_GET['id'] ?? 0);
        $cab = $this->service->getCabecera($id, $idEmpresa);
        if (!$cab) { echo json_encode(['ok' => false, 'error' => 'No encontrado']); exit; }
        $detalle = $this->service->getDetalle($id, $idEmpresa);
        echo json_encode(['ok' => true, 'cabecera' => $cab, 'detalle' => $detalle]);
        exit;
    }

    public function actualizarDetalleAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');
        try {
            $idDetalle = (int) ($_POST['id'] ?? 0);
            $campos = [];
            foreach (['tipo_pago', 'discapacidad', 'valor_retencion', 'nombres', 'apellidos', 'ingresos_fuera_sistema'] as $c) {
                if (array_key_exists($c, $_POST)) {
                    $campos[$c] = $c === 'discapacidad' ? !empty($_POST[$c]) : trim((string) $_POST[$c]);
                }
            }
            $this->service->actualizarDetalleEmpleado($idDetalle, (int) $_SESSION['id_empresa'], $campos, (int) $_SESSION['id_usuario']);
            echo json_encode(['ok' => true, 'msg' => 'Registro actualizado.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function exportarCsv(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $id = (int) ($_GET['id'] ?? 0);
        try {
            $export = new DecimoTerceroExportService(new DecimoTerceroRepository(), new DecimoTerceroRules());
            $cab = $this->service->getCabecera($id, $idEmpresa);
            if (!$cab) throw new \Exception('Declaración no encontrada.');
            $contenido = $export->generar($id, $idEmpresa);
            $nombre = $export->nombreArchivo($cab);

            header('Content-Type: text/csv; charset=windows-1252');
            header('Content-Disposition: attachment; filename="' . $nombre . '"');
            header('Content-Length: ' . strlen($contenido));
            echo $contenido;
        } catch (\Throwable $e) {
            http_response_code(400);
            echo 'No se pudo generar el archivo: ' . $e->getMessage();
        }
        exit;
    }

    /**
     * PDF borrador de la declaración, para revisar los valores antes de subir el
     * archivo al Ministerio del Trabajo. Sale en cualquier estado (es de revisión).
     */
    public function exportarBorradorPdf(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $id = (int) ($_GET['id'] ?? 0);
        try {
            $empresa = (new \App\models\Empresa())->getPorId($idEmpresa) ?? [];
            $usuario = (string) ($_SESSION['nombre'] ?? '');
            [$pdf, $nombre] = (new DecimoTerceroBorradorPdfService(new DecimoTerceroRepository()))->generar($id, $idEmpresa, $empresa, $usuario);

            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $nombre . '"');
            header('Content-Length: ' . strlen($pdf));
            echo $pdf;
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            http_response_code(400);
            if (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest') {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'No se pudo generar el PDF: ' . $e->getMessage()]);
            } else {
                echo 'No se pudo generar el PDF: ' . $e->getMessage();
            }
        }
        exit;
    }

    public function anularAjax(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');
        try {
            $id = (int) ($_POST['id'] ?? 0);
            $this->service->anular($id, (int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario']);
            echo json_encode(['ok' => true, 'msg' => 'Declaración anulada.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }
}
