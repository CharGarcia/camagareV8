<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\repositories\modulos\ConsignacionFacturaRepository;
use App\Rules\modulos\ConsignacionFacturaRules;
use App\Services\LogSistemaService;
use App\Services\modulos\ConsignacionFacturaService;
use Exception;

/**
 * Facturación de Consignaciones en Ventas (documento independiente).
 *
 * Documento tipo factura (serie/secuencial propios, cliente a facturar, vendedor)
 * que agrupa líneas de una o varias consignaciones ENTREGADAS y, en un segundo
 * paso, genera la Factura de Venta relacionada.
 */
class FacturacionCvController extends BaseModuloController
{
    private ConsignacionFacturaService $service;
    private const RUTA_MODULO = 'modulos/facturacion-cv';
    private const TIPO_SECUENCIAL = 'Facturacion consignaciones ventas';

    public function __construct()
    {
        parent::__construct();

        $this->service = new ConsignacionFacturaService(
            new ConsignacionFacturaRepository(),
            new ConsignacionFacturaRules(),
            new LogSistemaService()
        );
    }

    protected function getRutaModulo(): string
    {
        return self::RUTA_MODULO;
    }

    /**
     * Cabecera del documento de la empresa activa, cortando con 403 si el usuario
     * no tiene acceso total y el documento lo creó otro (mismo criterio que el
     * listado). Para las acciones que reciben un id suelto.
     */
    private function docPropioOCortar(int $id): ?array
    {
        $doc = $this->service->getPorId($id, (int) $_SESSION['id_empresa']);
        $this->requireRegistroPropio($doc);
        return $doc;
    }

    public function index(): void
    {
        $this->requireLeer();
        $perm = $this->getPermisos();
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista(self::RUTA_MODULO);

        $buscar   = trim($_GET['b'] ?? $_POST['b'] ?? '');
        $page     = max(1, (int) ($_GET['page'] ?? 1));
        $ordenCol = trim($_GET['sort'] ?? $prefsVista['__ordenCol__'] ?? 'fecha');
        $ordenDir = strtoupper(trim($_GET['dir'] ?? $prefsVista['__ordenDir__'] ?? 'desc'));
        $perPage = $this->porPagina();

        $idUsuarioFiltro = empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null;

        $result = $this->service->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro);
        $rows = $result['rows'];
        $total = $result['total'];
        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;

        foreach ($rows as &$r) {
            if (!empty($r['fecha_emision'])) $r['fecha_emision'] = date('d-m-Y', strtotime($r['fecha_emision']));
        }
        unset($r);

        $empresaData = $this->getEmpresaConfig($idEmpresa);

        // Vendedores activos.
        $vendedorRepo = new \App\repositories\modulos\VendedorRepository();
        $vendedores = $vendedorRepo->getVendedoresActivos($idEmpresa, $idUsuarioFiltro);

        // Puntos de emisión con secuencial de "Facturacion consignaciones ventas" configurado.
        $empresaRepo    = new \App\repositories\modulos\EmpresaRepository();
        $repoSecuencial = new \App\repositories\SecuencialRepository();
        $puntos = [];
        // Configuración de facturación (Empresa → Facturación) por punto de emisión: los ítems
        // adicionales la cumplen según la serie del documento, igual que Factura de Venta.
        $cfgFactPunto = [];
        $cfgEstCache  = [];
        foreach ($empresaRepo->getPuntosEmision($idEmpresa) as $p) {
            $idEstP = (int) ($p['id_establecimiento'] ?? 0);
            if ($idEstP > 0 && !array_key_exists($idEstP, $cfgEstCache)) {
                $cfgEstCache[$idEstP] = $empresaRepo->getEstablecimientoConfig($idEstP) ?? [];
            }
            $cfgFactPunto[(int) $p['id']] = self::configFacturacionJs($cfgEstCache[$idEstP] ?? []);
        }
        foreach ($empresaRepo->getPuntosEmision($idEmpresa) as $p) {
            $cfg = $repoSecuencial->getConfigSecuencial((int) $p['id'], self::TIPO_SECUENCIAL);
            if (!empty($cfg['id'])) {
                $puntos[] = $p;
            }
        }

        // Series REALMENTE usadas en documentos guardados, para el filtro "Serie"
        // del buscador — a diferencia de $puntos (solo sirve para elegir la serie
        // de un documento NUEVO), esto incluye series de cualquier establecimiento
        // y aunque el punto ya no tenga secuencial configurado.
        $seriesFiltro = (new ConsignacionFacturaRepository())->getSeriesDistintas($idEmpresa);

        // Formas de pago SRI (para la pestaña Forma de pago).
        $formasPago = [];
        try {
            $formasPago = (new \App\repositories\modulos\FacturaVentaRepository())->getFormasPago();
        } catch (\Throwable $e) {}

        // Bodegas que el usuario puede usar: los ítems adicionales (no vienen de una
        // consignación) salen de la bodega que se elija en su fila.
        $bodegas = (new \App\repositories\modulos\BodegaRepository())
            ->getBodegasPermitidas((int) $_SESSION['id_usuario'], $idEmpresa, (int) ($_SESSION['nivel'] ?? 1));

        $this->viewWithLayout('layouts.main', 'modulos.facturacion_cv.index', [
            'titulo'      => 'Facturación de Consignaciones',
            'bodegas'     => $bodegas,
            'cfgFactPunto'    => $cfgFactPunto,
            'cfgFactDefecto'  => self::configFacturacionJs($empresaData ?? []),
            'tarifasIva'      => (new \App\repositories\modulos\FacturaVentaRepository())->getTarifasIva(),
            'perm'        => $perm,
            'rutaModulo'  => self::RUTA_MODULO,
            'empresa'     => $empresaData,
            'vendedores'  => $vendedores,
            'puntos'      => $puntos,
            'seriesFiltro' => $seriesFiltro,
            // Selects del modal de filtros del listado (solo valores usados por la empresa).
            'opcionesFiltros' => $this->service->getOpcionesFiltros($idEmpresa),
            'formasPago'  => $formasPago,
            'rows'        => $rows,
            'total'       => $total,
            'page'        => $page,
            'totalPages'  => $totalPages,
            'perPage'     => $perPage,
            'buscar'      => $buscar,
            'ordenCol'    => $ordenCol,
            'ordenDir'    => $ordenDir,
            'vistaConfig' => $prefsVista,
            'fullWidth'   => true,
        ]);
    }

    public function searchAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        // Suelta el candado de la sesión: nada de aquí en adelante escribe $_SESSION, y
        // mientras está tomado las demás peticiones del mismo usuario esperan en fila.
        $this->liberarSesion();

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista(self::RUTA_MODULO);
        $buscar   = trim($_GET['b'] ?? $_GET['q'] ?? '');
        $page     = max(1, (int) ($_GET['page'] ?? 1));
        $ordenCol = trim($_GET['sort'] ?? $prefsVista['__ordenCol__'] ?? 'fecha');
        $ordenDir = strtoupper(trim($_GET['dir'] ?? $prefsVista['__ordenDir__'] ?? 'desc'));
        $perPage = $this->porPagina();

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null;

        $result = $this->service->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro);
        $rows = $result['rows'];
        $total = $result['total'];
        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;

        $from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
        $to   = $total > 0 ? min($page * $perPage, $total) : 0;

        ob_start();
        if (empty($rows)) {
            echo '<tr><td colspan="6" class="text-center py-5 text-muted"><i class="bi bi-receipt fs-3 d-block mb-2"></i>No hay facturaciones registradas.</td></tr>';
        } else {
            foreach ($rows as $r) {
                $fecha = !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '';
                $dataJson = htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8');
                $badge = self::badgeEstado($r['estado'] ?? 'borrador', !empty($r['id_cambio_producto']));

                echo '<tr class="factcv-row" role="button" tabindex="0" data-row=\'' . $dataJson . '\' onclick="abrirModalFacturacionVer(this)">
                        <td class="ps-3" data-col="fecha">' . htmlspecialchars($fecha) . '</td>
                        <td data-col="secuencial">' . htmlspecialchars(($r['serie'] ?? '') . '-' . ($r['secuencial'] ?? '')) . '</td>
                        <td data-col="cliente" class="text-truncate" style="max-width:230px" title="' . htmlspecialchars($r['cliente_nombre'] ?? '') . '">' . htmlspecialchars($r['cliente_nombre'] ?? '') . '</td>
                        <td data-col="factura">' . htmlspecialchars($r['numero_factura'] ?? '—') . '</td>
                        <td data-col="observaciones" class="text-truncate" style="max-width:280px" title="' . htmlspecialchars($r['observaciones'] ?? '') . '">' . htmlspecialchars($r['observaciones'] ?? '') . '</td>
                        <td class="text-center pe-3" data-col="estado">' . $badge . '</td>
                      </tr>';
            }
        }
        $rowsHtml = ob_get_clean();

        ob_start();
        $prevDisabled = ($page <= 1) ? 'disabled' : '';
        $nextDisabled = ($page >= $totalPages) ? 'disabled' : '';
        echo '<div class="btn-group btn-group-sm">
                <button type="button" class="btn btn-outline-secondary border-end-0 rounded-end-0" ' . $prevDisabled . ' onclick="cambiarPaginaAjax(' . ($page - 1) . ')"><i class="bi bi-chevron-left"></i></button>
                <button type="button" class="btn btn-outline-secondary rounded-start-0" ' . $nextDisabled . ' onclick="cambiarPaginaAjax(' . ($page + 1) . ')"><i class="bi bi-chevron-right"></i></button>
              </div>';
        $paginationHtml = ob_get_clean();

        echo json_encode([
            'ok'         => true,
            'rows'       => $rowsHtml,
            'pagination' => $paginationHtml,
            'info'       => "$from-$to/$total",
            'total'      => $total,
            'pdf_url'    => BASE_URL . '/' . self::RUTA_MODULO . '/export-pdf?b=' . urlencode($buscar) . "&sort=$ordenCol&dir=$ordenDir",
            'excel_url'  => BASE_URL . '/' . self::RUTA_MODULO . '/export-excel?b=' . urlencode($buscar) . "&sort=$ordenCol&dir=$ordenDir",
        ]);
        exit;
    }

    /**
     * Pestaña "Detalles" del modal de filtros: búsqueda libre dentro de los documentos
     * (productos facturados con lote/NUP y consignación de origen, e información adicional).
     * Devuelve id/estado/id_factura/serie/secuencial para abrir el modal del documento.
     */
    public function buscarDetallesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        // Suelta el candado de la sesión: nada de aquí en adelante escribe $_SESSION, y
        // mientras está tomado las demás peticiones del mismo usuario esperan en fila.
        $this->liberarSesion();

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $q         = trim((string) ($_GET['q'] ?? ''));
        if (mb_strlen($q) < 2) {
            echo json_encode(['rows' => []]);
            return;
        }

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null;

        $rows = [];
        foreach ($this->service->buscarEnDetalles($idEmpresa, $q, $idUsuarioFiltro, 50) as $r) {
            $esProducto = ($r['origen'] === 'PRODUCTO');
            $descripcion = (string) ($r['descripcion'] ?? '');
            if (!$esProducto) {
                // Información adicional: pares "nombre: valor" legibles.
                $pares = json_decode((string) ($r['info_adicional'] ?? ''), true);
                $descripcion = is_array($pares)
                    ? implode(' · ', array_map(
                        fn($p) => is_array($p) ? trim(($p['nombre'] ?? '') . ': ' . ($p['valor'] ?? ''), ': ') : (string) $p,
                        $pares
                    ))
                    : (string) ($r['info_adicional'] ?? '');
            }
            $estado = (string) ($r['estado'] ?? '');
            $rows[] = [
                'origen'       => $esProducto ? 'Producto' : 'Información adicional',
                'tipo'         => $r['tipo'] ?? '',
                'descripcion'  => $descripcion,
                'extra'        => $r['extra'] ?? '',
                'consignacion' => $r['consignacion'] ?? '',
                'cantidad'     => $r['cantidad'] !== null ? number_format((float) $r['cantidad'], 2) : '',
                'monto'        => $r['monto'] !== null ? number_format((float) $r['monto'], 2) : '',
                'id'           => (int) $r['id'],
                'id_factura'   => $r['id_factura'] !== null ? (int) $r['id_factura'] : null,
                'serie'        => $r['serie'] ?? '',
                'secuencial'   => $r['secuencial'] ?? '',
                'numero'       => ($r['serie'] ?? '') . '-' . ($r['secuencial'] ?? ''),
                'factura'      => $r['numero_factura'] ?? '',
                'fecha'        => !empty($r['fecha_emision']) ? date('d-m-Y', strtotime((string) $r['fecha_emision'])) : '',
                'cliente'      => $r['cliente_nombre'] ?? '',
                'estado'       => $estado,
                'estado_label' => ucfirst($estado),
            ];
        }
        echo json_encode(['rows' => $rows], JSON_UNESCAPED_UNICODE);
    }

    /** Filas del listado con el filtro/orden actual, sin paginar (para exportar). */
    private function filasParaExport(): array
    {
        $idEmpresa  = (int) $_SESSION['id_empresa'];
        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista(self::RUTA_MODULO);
        $buscar     = trim($_GET['b'] ?? '');
        $ordenCol   = trim($_GET['sort'] ?? $prefsVista['__ordenCol__'] ?? 'fecha');
        $ordenDir   = strtoupper(trim($_GET['dir'] ?? $prefsVista['__ordenDir__'] ?? 'DESC'));

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null;

        // perPage = 0 => sin LIMIT (todas las filas que calcen con el filtro actual).
        $data = $this->service->getListado($idEmpresa, $buscar, 1, 0, $ordenCol, $ordenDir, $idUsuarioFiltro);
        return $data['rows'] ?? [];
    }

    /** Exporta el listado (con el filtro/orden actual del buscador) a PDF. */
    public function exportPdf(): void
    {
        $this->requireLeer();
        $rows = $this->filasParaExport();

        try {
            $empresaModel  = new \App\models\Empresa();
            $empresa       = $empresaModel->getPorId((int) $_SESSION['id_empresa']);
            $nombreEmpresa = $empresa['nombre'] ?? '';

            $autoload = MVC_ROOT . '/vendor/autoload.php';
            if (file_exists($autoload)) {
                require_once $autoload;
            }

            ob_start();
            ?>
            <style>
                table { width:100%; border-collapse:collapse; font-family:Arial,sans-serif; font-size:7pt; }
                th { background:#f2f2f2; border:1px solid #ccc; padding:3px; text-align:left; }
                td { border:1px solid #ccc; padding:3px; }
                .r { text-align:right; }
                h2 { font-family:Arial,sans-serif; font-size:12pt; margin:0 0 2px 0; }
                .sub { font-family:Arial,sans-serif; font-size:8pt; color:#555; margin-bottom:6px; }
            </style>
            <page backtop="8mm" backbottom="8mm" backleft="6mm" backright="6mm">
                <h2><?= htmlspecialchars($nombreEmpresa) ?></h2>
                <div class="sub">Facturación de Consignaciones &mdash; <?= date('d-m-Y H:i:s') ?></div>
                <table>
                    <thead>
                        <tr>
                            <th style="width:10%">Fecha</th>
                            <th style="width:14%">Secuencial</th>
                            <th style="width:27%">Cliente</th>
                            <th style="width:13%">Identificación</th>
                            <th style="width:16%">Factura</th>
                            <th style="width:10%" class="r">Total</th>
                            <th style="width:10%">Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $r):
                        $numero = ($r['serie'] ?? '') . '-' . ($r['secuencial'] ?? '');
                    ?>
                        <tr>
                            <td><?= !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '-' ?></td>
                            <td><?= htmlspecialchars($numero) ?></td>
                            <td><?= htmlspecialchars((string) ($r['cliente_nombre'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string) ($r['cliente_identificacion'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string) ($r['numero_factura'] ?? '-')) ?></td>
                            <td class="r"><?= number_format((float) ($r['total'] ?? 0), 2) ?></td>
                            <td><?= ucfirst((string) ($r['estado'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </page>
            <?php
            $content = ob_get_clean();

            $html2pdf = new \Spipu\Html2Pdf\Html2Pdf('L', 'A4', 'es');
            $html2pdf->writeHTML($content);
            $html2pdf->output('Facturacion_consignaciones_' . date('Ymd_His') . '.pdf', 'D');
            exit;
        } catch (\Throwable $e) {
            header('Content-Type: text/html');
            echo 'Error al generar PDF: ' . $e->getMessage();
            exit;
        }
    }

    /** Exporta el listado (con el filtro/orden actual del buscador) a Excel. */
    public function exportExcel(): void
    {
        $this->requireLeer();
        $rows = $this->filasParaExport();

        try {
            $empresaModel  = new \App\models\Empresa();
            $empresa       = $empresaModel->getPorId((int) $_SESSION['id_empresa']);
            $nombreEmpresa = $empresa['nombre'] ?? '';

            $autoload = MVC_ROOT . '/vendor/autoload.php';
            if (file_exists($autoload)) {
                require_once $autoload;
            }

            $headers = ['Fecha', 'Secuencial', 'Cliente', 'Identificación', 'Factura', 'Total', 'Estado'];

            $exportData = [];
            foreach ($rows as $r) {
                $numero = ($r['serie'] ?? '') . '-' . ($r['secuencial'] ?? '');
                $exportData[] = [
                    !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '-',
                    $numero,
                    (string) ($r['cliente_nombre'] ?? ''),
                    (string) ($r['cliente_identificacion'] ?? ''),
                    (string) ($r['numero_factura'] ?? '-'),
                    number_format((float) ($r['total'] ?? 0), 2, '.', ''),
                    ucfirst((string) ($r['estado'] ?? '')),
                ];
            }

            $reportService = new \App\Services\ReportService();
            $reportService->exportToExcel('Facturacion_consignaciones', $headers, $exportData, 'Facturación de Consignaciones', $nombreEmpresa);
            exit;
        } catch (\Throwable $e) {
            header('Content-Type: text/html');
            echo 'Error al generar Excel: ' . $e->getMessage();
            exit;
        }
    }
    public function store(): void
    {
        // El body se lee ANTES del guard porque el permiso depende de la operación:
        // crear un documento nuevo exige 'w', pero editar uno existente exige solo 'u'
        // (mismo criterio que Ingresos y Facturas de Venta). Cuando esto empezaba con
        // requireCrear() incondicional, el permiso "Actualizar" no servía por sí solo:
        // quien tenía 'u' sin 'w' recibía 403 al guardar cualquier cambio.
        $input = json_decode(file_get_contents('php://input'), true);
        if (!empty($input['id'])) {
            $this->requireActualizar();
        } else {
            $this->requireCrear();
        }
        header('Content-Type: application/json');

        try {
            if (!$input) throw new Exception('Datos no recibidos.');

            $input['id_empresa'] = (int) $_SESSION['id_empresa'];
            $input['id_usuario'] = (int) $_SESSION['id_usuario'];
            $input['empresa_config'] = $this->getEmpresaConfig($input['id_empresa']);
            // Para validar el acceso a la bodega de los ítems adicionales.
            $input['nivel_usuario'] = (int) ($_SESSION['nivel'] ?? 1);

            if (!empty($input['id'])) {
                $this->docPropioOCortar((int) $input['id']);
                $this->service->actualizar((int) $input['id'], (int) $input['id_empresa'], $input);
                echo json_encode(['ok' => true, 'msg' => 'Documento actualizado correctamente.']);
            } else {
                // El número lo asigna el servidor al guardar (no el que se vio al abrir el
                // modal), así que se informa cuál quedó.
                $id     = $this->service->crear($input);
                $numero = $this->service->getUltimoNumeroGenerado();
                echo json_encode([
                    'ok'     => true,
                    'msg'    => 'Documento ' . ($numero ?? '') . ' guardado como borrador.',
                    'id'     => $id,
                    'numero' => $numero,
                ]);
            }
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function eliminar(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');

        try {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0) throw new Exception('ID no válido.');
            $this->docPropioOCortar($id);
            $this->service->eliminar($id, (int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario']);
            echo json_encode(['ok' => true, 'msg' => 'Documento eliminado.']);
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

        try {
            $id = (int) ($_GET['id'] ?? 0);
            $this->docPropioOCortar($id);
            $data = $this->service->getDetalleCompleto($id, (int) $_SESSION['id_empresa']);
            if (!$data) throw new Exception('Documento no encontrado.');
            echo json_encode(['ok' => true, 'data' => $data]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Paso 2: genera la factura de venta desde un documento borrador. */
    public function generarFacturaAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        try {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0) throw new Exception('Documento no válido.');
            $this->docPropioOCortar($id);
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];
            $res = $this->service->generarFactura($id, $idEmpresa, $idUsuario, $this->getEmpresaConfig($idEmpresa));
            echo json_encode(['ok' => true, 'msg' => 'Factura ' . $res['numero_factura'] . ' generada.', 'data' => $res]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Crea un nuevo borrador copiando un documento existente (p. ej. uno anulado). */
    public function duplicarAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        try {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0) throw new Exception('Documento no válido.');
            $this->docPropioOCortar($id);
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];
            $newId = $this->service->duplicar($id, $idEmpresa, $idUsuario, $this->getEmpresaConfig($idEmpresa));
            echo json_encode(['ok' => true, 'msg' => 'Nueva facturación creada en borrador.', 'id' => $newId]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Anula la factura generada (dispara la reversión automática del reingreso). */
    public function anularFacturaAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        try {
            $idFactura = (int) ($_POST['id_factura'] ?? 0);
            if ($idFactura <= 0) throw new Exception('Factura no válida.');
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];

            // Este módulo solo anula la factura que ÉL generó. Sin este cruce, el
            // permiso 'u' de Facturación CV bastaría para anular cualquier factura
            // de venta de la empresa — con su reverso de inventario, asiento y
            // cobros — sin tener ningún permiso en Facturas de Venta.
            $doc = (new ConsignacionFacturaRepository())->getDocPorFactura($idFactura, $idEmpresa);
            if (!$doc) {
                throw new Exception('Esa factura no corresponde a una facturación de consignaciones de esta empresa.');
            }
            $this->requireRegistroPropio($doc);

            $facturaService = new \App\Services\modulos\FacturaVentaService(
                new \App\repositories\modulos\FacturaVentaRepository(),
                new \App\Rules\modulos\FacturaVentaRules(),
                new LogSistemaService()
            );
            $facturaService->anular($idFactura, $idEmpresa, $idUsuario);
            echo json_encode(['ok' => true, 'msg' => 'Factura anulada. El saldo de las consignaciones fue liberado.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function buscarConsignacionesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $q = trim($_GET['q'] ?? '');
        if (mb_strlen($q) < 2) { echo json_encode(['ok' => true, 'data' => []]); exit; }
        $data = $this->service->buscarConsignacionesFacturables((int) $_SESSION['id_empresa'], $q);
        echo json_encode(['ok' => true, 'data' => $data]);
        exit;
    }

    public function getLineasFacturablesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        try {
            $idCons = (int) ($_GET['id'] ?? 0);
            if ($idCons <= 0) { echo json_encode(['ok' => true, 'data' => []]); exit; }
            $data = $this->service->getLineasFacturables((int) $_SESSION['id_empresa'], $idCons);
            echo json_encode(['ok' => true, 'data' => $data]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Buscador de productos del catálogo (bienes y servicios) para los ítems adicionales
     * del documento. Con id_bodega devuelve también el stock de esa bodega.
     */
    public function getProductosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        try {
            $q = trim((string) ($_GET['q'] ?? ''));
            if (mb_strlen($q) < 2) { echo json_encode(['ok' => true, 'data' => []]); exit; }
            $data = $this->service->buscarProductosItemExtra((int) $_SESSION['id_empresa'], $q, (int) ($_GET['id_bodega'] ?? 0));
            echo json_encode(['ok' => true, 'data' => $data]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Lotes con saldo de un producto en una bodega (para el lote / caducidad de los ítems
     * adicionales cuando el establecimiento los exige). Mismo formato que Factura de Venta.
     */
    public function getLotesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        try {
            $idProducto = (int) ($_GET['id_producto'] ?? 0);
            $idBodega   = (int) ($_GET['id_bodega'] ?? 0);
            if ($idProducto <= 0 || $idBodega <= 0) {
                echo json_encode(['ok' => false, 'error' => 'Faltan parámetros']);
                exit;
            }
            echo json_encode(['ok' => true] + $this->service->lotesItemExtra((int) $_SESSION['id_empresa'], $idProducto, $idBodega));
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Banderas de la configuración de facturación que la pantalla aplica a los ítems adicionales
     * (el servidor las vuelve a revisar al guardar). Por defecto, las de Factura de Venta.
     */
    private static function configFacturacionJs(array $c): array
    {
        $b = static function (string $k, bool $def) use ($c): bool {
            return (!isset($c[$k]) || $c[$k] === '') ? $def : \App\Helpers\Booleano::es($c[$k]);
        };
        return [
            'editar_precio'     => $b('editar_precio_factura', true),
            'editar_descuento'  => $b('editar_descuento_factura', true),
            'editar_iva'        => $b('editar_iva_factura', true),
            'obligatorio_lotes' => $b('obligatorio_lotes', false),
            'obligatorio_cad'   => $b('obligatorio_caducidad', false),
            'obligatorio_nup'   => $b('obligatorio_nup', false),
            'afecta_inventario' => $b('facturacion_inventario', false),
            'solo_stock_pos'    => $b('factura_solo_stock_positivo', false),
        ];
    }

    /** Asiento contable de reingreso: el guardado (si existe) o la sugerencia (a costo). */
    public function getAsientoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idDoc     = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

        try {
            if ($idDoc <= 0) { echo json_encode(['ok' => true, 'detalles' => [], 'es_guardado' => false]); exit; }

            $doc = $this->service->getPorId($idDoc, $idEmpresa) ?? [];
            $this->requireRegistroPropio($doc ?: null);

            // Documento anulado: el asiento de reingreso fue reversado, no se muestra.
            if (($doc['estado'] ?? '') === 'anulada') {
                echo json_encode(['ok' => true, 'detalles' => [], 'es_guardado' => false, 'anulado' => true,
                                  'aviso' => 'Documento anulado: el asiento de reingreso fue reversado.']);
                exit;
            }

            $idAsiento = (int) ($doc['id_asiento_reingreso'] ?? 0);

            if ($idAsiento > 0) {
                $asientoService = new \App\Services\modulos\AsientoContableService(
                    new \App\repositories\modulos\AsientoContableRepository(),
                    new \App\Rules\modulos\AsientoContableRules(),
                    new LogSistemaService()
                );
                $cab = $asientoService->getDetalleAsiento($idAsiento, $idEmpresa);
                $detalles = [];
                foreach (($cab['detalles'] ?? []) as $det) {
                    $detalles[] = [
                        'id_cuenta_contable' => (int) $det['id_cuenta_contable'],
                        'cuenta_codigo'      => $det['codigo_cuenta'] ?? $det['cuenta_codigo'] ?? '',
                        'cuenta_nombre'      => $det['nombre_cuenta'] ?? $det['cuenta_nombre'] ?? '',
                        'debe'               => (float) $det['debe'],
                        'haber'              => (float) $det['haber'],
                        'referencia_detalle' => $det['referencia_detalle'] ?? '',
                    ];
                }
                echo json_encode(['ok' => true, 'detalles' => $detalles, 'es_guardado' => true]);
                exit;
            }

            $detalles = $this->service->obtenerAsientoReingresoSugerido($idEmpresa, $idDoc);
            $respuesta = ['ok' => true, 'detalles' => $detalles, 'es_guardado' => false];
            if (empty($detalles) && ($doc['estado'] ?? '') === 'facturada') {
                // El reingreso es el inverso del asiento de la consignación: sin asiento en la madre
                // la mercadería nunca salió de Inventario y la factura de venta la descarga directo.
                $respuesta['aviso'] = 'Sin asiento de reingreso: las consignaciones de origen no tienen asiento (o no tienen '
                    . 'costo de inventario). La factura de venta registra el costo directamente contra Inventario.';
            }
            echo json_encode($respuesta);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Búsqueda de clientes para el cliente a facturar (nombre / identificación). */
    public function getClientesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $q = trim($_GET['q'] ?? '');
        try {
            // Búsqueda estándar del sistema: todas las palabras en cualquier orden y
            // sin distinguir tildes (ClienteRepository::buscarAutocomplete, que ya trae
            // vendedor, plazo y forma de pago para autocompletar la cabecera).
            $rows = (new \App\repositories\modulos\ClienteRepository())
                ->buscarAutocomplete($idEmpresa, $q, 15, false);
            echo json_encode(['ok' => true, 'data' => $rows]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Un cliente por id con datos para autocompletar (vendedor, crédito, forma de pago, correo). */
    public function getClienteAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $id = (int) ($_GET['id'] ?? 0);
        try {
            if ($id <= 0) { echo json_encode(['ok' => false, 'error' => 'ID no válido.']); exit; }
            $db = \App\Core\Database::getConnection();
            $st = $db->prepare("SELECT id, nombre, identificacion, direccion, email, id_vendedor,
                                       COALESCE(plazo, 0) AS plazo, id_forma_pago_sri
                                FROM clientes WHERE id = :id AND id_empresa = :e AND eliminado = false LIMIT 1");
            $st->execute([':id' => $id, ':e' => $idEmpresa]);
            $row = $st->fetch(\PDO::FETCH_ASSOC);
            echo json_encode($row ? ['ok' => true, 'data' => $row] : ['ok' => false, 'error' => 'Cliente no encontrado.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // ─── Secuencial propio ────────────────────────────────────────────────────

    public function getPuntosEmisionAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEst = (int) ($_GET['id_establecimiento'] ?? 0);
        $empresaModel = new \App\models\Empresa();
        $puntos = $empresaModel->getPuntosEmision($idEst);
        $repoSecuencial = new \App\repositories\SecuencialRepository();
        $out = [];
        foreach ($puntos as $p) {
            $cfg = $repoSecuencial->getConfigSecuencial((int) $p['id'], self::TIPO_SECUENCIAL);
            if (!empty($cfg['id'])) $out[] = $p;
        }
        echo json_encode(['ok' => true, 'data' => array_values($out)]);
        exit;
    }

    public function getSecuencialAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idPunto = (int) ($_GET['id_punto_emision'] ?? 0);
        $repo = new \App\repositories\SecuencialRepository();
        $config = $repo->getConfigSecuencial($idPunto, self::TIPO_SECUENCIAL);
        if (empty($config['id'])) {
            echo json_encode(['ok' => false, 'msg' => 'No hay secuencial configurado para "' . self::TIPO_SECUENCIAL . '" en este punto de emisión. Configúrelo en Empresa / Secuenciales.']);
            exit;
        }
        // Fecha del documento: solo pesa si este tipo numera por fecha de emisión
        // (Empresa → Secuenciales); en modo consecutivo el servidor la ignora.
        $fecha = trim($_GET['fecha'] ?? '') ?: null;
        $res = (new \App\Services\SecuencialService())->obtenerSiguienteSecuencial($idPunto, self::TIPO_SECUENCIAL, $fecha);
        echo json_encode(array_merge(['ok' => true], $res));
        exit;
    }

    // ─── PDF / Correo ─────────────────────────────────────────────────────────

    public function pdf(): void
    {
        $this->requireLeer();
        $id = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        if (!$id) { http_response_code(400); echo 'ID requerido'; exit; }

        try {
            $this->docPropioOCortar($id);
            $doc = $this->service->getDetalleCompleto($id, $idEmpresa);
            if (!$doc) { http_response_code(404); echo 'Documento no encontrado'; exit; }
            $empresa = $this->cargarEmpresaParaPdf($idEmpresa, $doc['id_punto_emision'] ?? null);
            $this->generarPdfConsignacionFactura($idEmpresa, $doc, $empresa, 'D');
        } catch (\Throwable $e) {
            http_response_code(500);
            echo 'Error al generar PDF: ' . $e->getMessage();
        }
        exit;
    }

    /**
     * Genera el PDF de una facturación de consignación usando la plantilla
     * activa (tipo 'consignacion_factura'); si no hay una configurada, usa el
     * diseño original hardcodeado.
     */
    /**
     * Líneas a imprimir (PDF / Excel): las de consignación y, a continuación, los ítems
     * adicionales. Estos traen las mismas columnas (producto, cantidad, precio, descuento,
     * subtotal, IVA, total) y sin consignación, lote ni NUP.
     */
    private function lineasParaImprimir(array $doc): array
    {
        return array_merge($doc['detalles'] ?? [], $doc['items_extra'] ?? []);
    }

    private function generarPdfConsignacionFactura(int $idEmpresa, array $doc, array $empresa, string $outputDest)
    {
        $detalles = $this->lineasParaImprimir($doc);
        $renderer  = new \App\Services\PlantillasPdfRendererService();
        $plantilla = $renderer->getPlantillaActiva($idEmpresa, 'consignacion_factura');
        if ($plantilla) {
            return $renderer->generar($plantilla, $doc, $detalles, [], $doc['info_adicional'] ?? [], $empresa, $outputDest);
        }
        return (new \App\Services\modulos\ConsignacionFacturaPdfService())->generar($doc, $detalles, $empresa, $outputDest);
    }

    /** Genera el Excel del documento (mismas columnas que el PDF). */
    public function excel(): void
    {
        $this->requireLeer();
        $id = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        if (!$id) { http_response_code(400); echo 'ID requerido'; exit; }

        try {
            $this->docPropioOCortar($id);
            $doc = $this->service->getDetalleCompleto($id, $idEmpresa);
            if (!$doc) { http_response_code(404); echo 'Documento no encontrado'; exit; }

            $detalles = $this->lineasParaImprimir($doc);
            $empresa  = $this->cargarEmpresaParaPdf($idEmpresa, $doc['id_punto_emision'] ?? null);
            $numero   = trim((string)($doc['serie'] ?? '') . '-' . (string)($doc['secuencial'] ?? ''), '-');

            require_once MVC_ROOT . '/vendor/autoload.php';

            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Facturacion');

            $sheet->setCellValue('A1', strtoupper((string)($empresa['nombre'] ?? '')));
            $sheet->mergeCells('A1:H1');
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);

            $sheet->setCellValue('A2', 'FACTURACIÓN DE CONSIGNACIÓN N.° ' . ($numero !== '' ? $numero : '—'));
            $sheet->mergeCells('A2:H2');
            $sheet->getStyle('A2')->getFont()->setBold(true);

            $fecha = !empty($doc['fecha_emision']) ? date('d-m-Y', strtotime((string)$doc['fecha_emision'])) : '';
            $sheet->setCellValue('A3', 'Fecha: ' . $fecha);
            $sheet->setCellValue('D3', 'Cliente: ' . (string)($doc['cliente_nombre'] ?? ''));
            $sheet->setCellValue('A4', 'Identificación: ' . (string)($doc['cliente_identificacion'] ?? ''));
            $sheet->setCellValue('D4', 'Vendedor: ' . (string)($doc['vendedor_nombre'] ?? ''));
            $sheet->setCellValue('A5', 'Factura relacionada: ' . (string)($doc['numero_factura'] ?? '—'));
            $sheet->setCellValue('D5', 'Estado: ' . ucfirst((string)($doc['estado'] ?? '')));

            $headerRow = 7;
            $headers = ['Código', 'Descripción', 'Lote', 'Cantidad', 'Precio', 'Descuento', 'Subtotal', 'IVA', 'Total'];
            $col = 'A';
            foreach ($headers as $h) { $sheet->setCellValue($col . $headerRow, $h); $col++; }
            $headerStyle = [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '3C465A']],
            ];
            $sheet->getStyle('A' . $headerRow . ':I' . $headerRow)->applyFromArray($headerStyle);

            $row = $headerRow + 1;
            $bruto = 0.0; $descTotal = 0.0;
            foreach ($detalles as $d) {
                $sheet->setCellValueExplicit('A' . $row, (string)($d['producto_codigo'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValueExplicit('B' . $row, (string)($d['producto_nombre'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValueExplicit('C' . $row, (string)($d['lote'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValue('D' . $row, (float)($d['cantidad'] ?? 0));
                $sheet->setCellValue('E' . $row, (float)($d['precio_unitario'] ?? 0));
                $sheet->setCellValue('F' . $row, (float)($d['descuento'] ?? 0));
                $sheet->setCellValue('G' . $row, (float)($d['subtotal'] ?? 0));
                $sheet->setCellValue('H' . $row, (float)($d['valor_impuesto'] ?? 0));
                $sheet->setCellValue('I' . $row, (float)($d['total'] ?? 0));
                $bruto     += (float)($d['precio_unitario'] ?? 0) * (float)($d['cantidad'] ?? 0);
                $descTotal += (float)($d['descuento'] ?? 0);
                $row++;
            }
            if ($row > $headerRow + 1) {
                $sheet->getStyle('D' . ($headerRow + 1) . ':I' . ($row - 1))->getNumberFormat()->setFormatCode('#,##0.00');
            }

            $row += 1;
            $totales = [
                'Subtotal'  => round($bruto, 2),
                'Descuento' => round($descTotal, 2),
                'IVA'       => (float)($doc['impuesto'] ?? 0),
                'TOTAL'     => (float)($doc['total'] ?? 0),
            ];
            foreach ($totales as $label => $valor) {
                $sheet->setCellValue('H' . $row, $label);
                $sheet->getStyle('H' . $row)->getFont()->setBold(true);
                $sheet->setCellValue('I' . $row, $valor);
                $sheet->getStyle('I' . $row)->getNumberFormat()->setFormatCode('#,##0.00');
                $row++;
            }

            $obs = trim((string)($doc['observaciones'] ?? ''));
            if ($obs !== '') {
                $row++;
                $sheet->setCellValue('A' . $row, 'Observaciones: ' . $obs);
                $sheet->mergeCells('A' . $row . ':I' . $row);
            }

            foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I'] as $c) {
                $sheet->getColumnDimension($c)->setAutoSize(true);
            }

            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $nombre = 'FacturacionConsignacion_' . ($numero !== '' ? $numero : 'comprobante') . '.xlsx';

            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="' . $nombre . '"');
            header('Cache-Control: max-age=0');
            $writer->save('php://output');
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            http_response_code(500); echo 'Error al generar Excel: ' . $e->getMessage();
        }
        exit;
    }

    public function enviarCorreoAjax(): void
    {
        ob_start();
        $this->requireLeer();
        // Soltar el candado de la sesión antes de armar y enviar el correo: si no, las demás
        // peticiones del usuario hacen fila hasta que termine.
        $this->liberarSesion();
        header('Content-Type: application/json');

        $id = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        if (!$id) { if (ob_get_level() > 0) ob_end_clean(); echo json_encode(['ok' => false, 'mensaje' => 'ID requerido.']); exit; }

        try {
            $this->docPropioOCortar($id);
            $doc = $this->service->getDetalleCompleto($id, $idEmpresa);
            if (!$doc) { if (ob_get_level() > 0) ob_end_clean(); echo json_encode(['ok' => false, 'mensaje' => 'Documento no encontrado.']); exit; }

            $empresa = $this->cargarEmpresaParaPdf($idEmpresa, $doc['id_punto_emision'] ?? null);
            $pdfString = $this->generarPdfConsignacionFactura($idEmpresa, $doc, $empresa, 'S');

            $numero = trim((string)($doc['serie'] ?? '') . '-' . (string)($doc['secuencial'] ?? ''), '-');
            $correosDestino = trim($_POST['correos'] ?? '');
            if ($correosDestino === '') $correosDestino = (string)($doc['cliente_email'] ?? '');
            if ($correosDestino === '') {
                if (ob_get_level() > 0) ob_end_clean();
                echo json_encode(['ok' => false, 'mensaje' => 'El cliente no tiene correo registrado. Ingrese uno para enviar.']);
                exit;
            }

            $clienteNombre = (string)($doc['cliente_nombre'] ?? 'Cliente');
            $empresaNombre = (string)($empresa['nombre'] ?? '');
            $asunto = 'Facturación de Consignación ' . ($numero !== '' ? $numero : '') . ($empresaNombre !== '' ? ' — ' . $empresaNombre : '');
            $cuerpo = "<div style='font-family:Arial,sans-serif;line-height:1.5;'>"
                . "<p>Estimad@ " . htmlspecialchars($clienteNombre) . ",</p>"
                . "<p>Adjunto el documento de facturación de consignación <strong>" . htmlspecialchars($numero) . "</strong>.</p>"
                . "<p>Saludos cordiales,<br>" . htmlspecialchars($empresaNombre) . "</p></div>";

            $emailSvc = new \App\Services\EnvioDocumentosSRIService();
            $enviado  = $emailSvc->enviarPdfSimple(
                $idEmpresa, $correosDestino, $clienteNombre, $asunto, $cuerpo, $pdfString,
                'FacturacionConsignacion_' . ($numero !== '' ? $numero : 'comprobante'), $empresaNombre
            );

            if (ob_get_level() > 0) ob_end_clean();
            echo json_encode($enviado
                ? ['ok' => true, 'mensaje' => 'Correo enviado correctamente.']
                : ['ok' => false, 'mensaje' => 'No se pudo enviar el correo. Verifica la configuración o el destinatario.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            if (ob_get_level() > 0) ob_end_clean();
            echo json_encode(['ok' => false, 'mensaje' => 'Error al enviar correo: ' . $e->getMessage()]);
        }
        exit;
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Badge del estado. $deCambio: registro generado por un Cambio de productos (sin factura
     * propia): se marca con un segundo badge "Cambio".
     */
    public static function badgeEstado(string $estado, bool $deCambio = false): string
    {
        switch ($estado) {
            case 'facturada':
                $html = '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Facturada</span>';
                break;
            case 'anulada':
                $html = '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Anulada</span>';
                break;
            case 'borrador':
            default:
                $html = '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">Borrador</span>';
        }
        if ($deCambio) {
            $html .= ' <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25" title="Registrado por un cambio de productos: sin factura nueva, inventario ni asiento propios">Cambio</span>';
        }
        return $html;
    }

    private function cargarEmpresaParaPdf(int $idEmpresa, $idPuntoEmision = null): array
    {
        $empresaModel = new \App\models\Empresa();
        $empresa      = $empresaModel->getPorId($idEmpresa) ?? [];
        $establecimientos = $empresaModel->getEstablecimientos($idEmpresa);
        if (!empty($establecimientos[0]['logo_ruta'])) {
            $empresa['logo_ruta'] = $establecimientos[0]['logo_ruta'];
        }
        // Logo del punto de emisión del documento (si no tiene, queda el del establecimiento).
        \App\Helpers\LogoPuntoEmision::aplicar($empresa, $idEmpresa, $idPuntoEmision);
        return $empresa;
    }

    private function getEmpresaConfig(int $idEmpresa): array
    {
        $empresaModel = new \App\models\Empresa();
        $empresaData  = $empresaModel->getPorId($idEmpresa) ?? [];
        $establecimientos = $empresaModel->getEstablecimientos($idEmpresa);
        if (!empty($establecimientos)) {
            try {
                $estRepo   = new \App\repositories\modulos\EmpresaRepository();
                $estConfig = $estRepo->getEstablecimientoConfig((int) $establecimientos[0]['id']);
                if ($estConfig) {
                    $empresaData = array_merge($empresaData, $estConfig);
                }
            } catch (\Throwable $e) {}
        }
        return $empresaData;
    }

    /** Libera el candado de la sesión PHP (lectura de $_SESSION sigue disponible). */
    private function liberarSesion(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }
}
