<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\repositories\modulos\ProveedorRepository;
use App\Rules\modulos\ProveedorRules;
use App\Services\LogSistemaService;
use App\Services\modulos\ProveedorService;
use App\models\IdentificadorCompradorVendedor;
use App\models\TipoEmpresa;
use App\models\BancoEcuador;
use App\models\Provincia;
use App\models\Ciudad;
use App\Services\SriIdentificationService;
use App\Services\GeocodingService;

class ProveedoresController extends BaseModuloController
{
    private ProveedorService $service;
    private const RUTA_MODULO = 'modulos/proveedores';

    /**
     * Módulos cuyo permiso de lectura habilita las pestañas de consulta del
     * modal. Única fuente: modal_proveedor.php la usa también para decidir si
     * pinta cada pestaña.
     *  - Transacciones: cada origen se incluye solo con permiso en su módulo.
     *  - Estado de cuenta: es el kardex del Reporte de Cartera, así que exige ese permiso.
     * Además de tener permiso, la ficha solo pinta cada pestaña si el proveedor TIENE datos
     * (ver consultasDisponiblesAjax).
     */
    public const RUTAS_TRANSACCIONES = [
        'COMPRA'      => 'modulos/compras',
        'LIQUIDACION' => 'modulos/liquidacion-compra',
    ];
    public const RUTAS_ESTADO_CUENTA = ['modulos/reporte_cartera'];
    /** Anticipos: el anticipo a un proveedor se registra como un egreso, así que ese es su permiso. */
    public const RUTAS_ANTICIPOS = ['modulos/egresos'];

    public function __construct()
    {
        parent::__construct();
        $repository = new ProveedorRepository();
        $rules = new ProveedorRules();
        $logService = new LogSistemaService();
        $this->service = new ProveedorService($repository, $rules, $logService);
    }

    protected function getRutaModulo(): string
    {
        return self::RUTA_MODULO;
    }

    public function index(): void
    {
        $this->requireLeer();

        $perm = $this->getPermisos();
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista(self::RUTA_MODULO);

        $buscar   = trim($_GET['b'] ?? $_POST['b'] ?? $_GET['buscar'] ?? $_POST['buscar'] ?? '');
        $page     = max(1, (int) ($_GET['page'] ?? $_POST['page'] ?? 1));
        // Orden múltiple (Shift+clic): la vista lo manda como `orden=col:DIR,col:DIR`.
        $orden    = \App\Helpers\OrdenListado::leer($prefsVista, 'razon_social');
        $ordenCol = \App\Helpers\OrdenListado::primeraCol($orden, 'razon_social');
        $ordenDir = \App\Helpers\OrdenListado::primeraDir($orden);
        $perPage = $this->porPagina();

        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        $result = $this->service->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden);
        $rows = $result['rows'];
        $total = $result['total'];

        foreach ($rows as &$r) {
            if (!empty($r['created_at'])) $r['created_at'] = date('d-m-Y H:i:s', strtotime($r['created_at']));
            if (!empty($r['updated_at'])) $r['updated_at'] = date('d-m-Y H:i:s', strtotime($r['updated_at']));
            if (!empty($r['creado_at']))  $r['creado_at']  = date('d-m-Y H:i:s', strtotime($r['creado_at']));
            if (!empty($r['actualizado_at'])) $r['actualizado_at'] = date('d-m-Y H:i:s', strtotime($r['actualizado_at']));
        }
        unset($r);

        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;

        $this->viewWithLayout('layouts.main', 'modulos.proveedores.index', [
            'titulo'     => 'Proveedores',
            'perm'       => $perm,
            'rutaModulo' => self::RUTA_MODULO,
            'rows'       => $rows,
            'total'      => $total,
            'page'       => $page,
            'totalPages' => $totalPages,
            'perPage'    => $perPage,
            'buscar'     => $buscar,
            'ordenCol'   => $ordenCol,
            'ordenDir'   => $ordenDir,
            'ordenJson'  => \App\Helpers\OrdenListado::aJson($orden),
            'ordenParam' => \App\Helpers\OrdenListado::aCadena($orden),
            'vistaConfig'=> $prefsVista,
            'fullWidth'  => true,
            // Selects del modal de filtros: solo valores que la empresa usa en sus proveedores.
            'opcionesFiltro' => $this->service->getOpcionesFiltroListado($idEmpresa),
        ]);
    }

    public function getProveedoresAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar    = trim($_GET['q'] ?? $_GET['b'] ?? '');
        
        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        $result = $this->service->getListado($idEmpresa, $buscar, 1, 20, 'razon_social', 'ASC', $idUsuarioFiltro);
        echo json_encode(['ok' => true, 'data' => $result['rows']]);
        exit;
    }

    public function searchAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista(self::RUTA_MODULO);
        $buscar    = trim($_GET['b'] ?? $_GET['q'] ?? $_POST['b'] ?? $_POST['q'] ?? '');
        $page      = max(1, (int) ($_GET['page'] ?? $_POST['page'] ?? 1));
        $orden     = \App\Helpers\OrdenListado::leer($prefsVista, 'razon_social');
        $ordenCol  = \App\Helpers\OrdenListado::primeraCol($orden, 'razon_social');
        $ordenDir  = \App\Helpers\OrdenListado::primeraDir($orden);
        $perPage = $this->porPagina();

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        $result = $this->service->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden);
        $rows = $result['rows'];
        $total = $result['total'];
        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;

        $from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
        $to   = $total > 0 ? min($page * $perPage, $total) : 0;

        ob_start();
        if (empty($rows)) {
            echo '<tr><td colspan="14" class="text-center py-5 text-muted"><i class="bi bi-truck fs-3 d-block mb-2"></i>No se encontraron proveedores.</td></tr>';
        } else {
            foreach ($rows as $r) {
                if (!empty($r['created_at'])) $r['created_at'] = date('d-m-Y H:i:s', strtotime($r['created_at']));
                if (!empty($r['updated_at'])) $r['updated_at'] = date('d-m-Y H:i:s', strtotime($r['updated_at']));

                $provData = htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8');
                $statusBadge = ($r['status'] ?? true)
                    ? '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Activo</span>'
                    : '<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25">Inactivo</span>';

                echo '<tr class="proveedor-row" role="button" tabindex="0" data-row=\'' . $provData . '\' onclick="abrirModalProveedorEditar(this)">
                        <td class="ps-3" data-col="identificacion"><code class="text-secondary">' . htmlspecialchars($r['identificacion'] ?? '') . '</code></td>
                        <td data-col="nombre_tipo_id">' . htmlspecialchars($r['nombre_tipo_id'] ?? '—') . '</td>
                        <td class="fw-medium text-truncate" data-col="razon_social" style="max-width:300px">' . htmlspecialchars($r['razon_social'] ?? '') . '</td>
                        <td data-col="nombre_comercial" class="text-truncate" style="max-width:200px">' . htmlspecialchars($r['nombre_comercial'] ?? '—') . '</td>
                        <td data-col="email">' . htmlspecialchars($r['email'] ?? '—') . '</td>
                        <td data-col="telefono">' . htmlspecialchars($r['telefono'] ?? '—') . '</td>
                        <td data-col="direccion" class="text-truncate" style="max-width:200px">' . htmlspecialchars($r['direccion'] ?? '—') . '</td>
                        <td data-col="plazo" class="text-center">' . (int)($r['plazo'] ?? 0) . '</td>
                        <td data-col="relacionado" class="text-center">' . (isset($r['relacionado']) && ($r['relacionado'] === '1' || $r['relacionado'] === 't' || $r['relacionado'] === 1 || $r['relacionado'] === true) ? 'Sí' : 'No') . '</td>
                        <td data-col="nombre_banco">' . htmlspecialchars($r['nombre_banco'] ?? '—') . '</td>
                        <td data-col="nombre_tipo_empresa">' . htmlspecialchars($r['nombre_tipo_empresa'] ?? '—') . '</td>
                        <td data-col="nombre_provincia">' . htmlspecialchars($r['nombre_provincia'] ?? '—') . '</td>
                        <td data-col="nombre_ciudad">' . htmlspecialchars($r['nombre_ciudad'] ?? '—') . '</td>
                        <td class="text-center pe-3" data-col="status">' . $statusBadge . '</td>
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
            'ok'        => true,
            'rows'      => $rowsHtml,
            'pagination' => $paginationHtml,
            'info'      => "$from-$to/$total",
            'total'     => $total,
            'pdf_url'   => BASE_URL . '/' . self::RUTA_MODULO . '/export-pdf?b=' . urlencode($buscar) . '&orden=' . urlencode(\App\Helpers\OrdenListado::aCadena($orden)),
            'excel_url' => BASE_URL . '/' . self::RUTA_MODULO . '/export-excel?b=' . urlencode($buscar) . '&orden=' . urlencode(\App\Helpers\OrdenListado::aCadena($orden))
        ]);
        exit;
    }

    public function catalogos(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        if (empty($_SESSION['id_empresa'])) {
            echo json_encode(['ok' => false, 'error' => 'No hay una sesión de empresa activa.']);
            exit;
        }

        $idEmpresa = (int) $_SESSION['id_empresa'];
        
        try {
            $data = [
                'tipos_id'      => [],
                'tipos_empresa' => [],
                'bancos'        => [],
                'provincias'    => []
            ];

            // 1. Tipos ID (Proveedor = 2)
            $db = \App\core\Database::getConnection();
            $sqlTipos = "SELECT codigo, nombre FROM identificador_comprador_vendedor WHERE tipo = 1 AND status = 1 ORDER BY codigo ASC";
            $data['tipos_id'] = $db->query($sqlTipos)->fetchAll(\PDO::FETCH_ASSOC);

            // 2. Tipos Empresa
            $sqlEmp = "SELECT id, nombre FROM tipo_empresa WHERE status = 1 ORDER BY nombre ASC";
            $data['tipos_empresa'] = $db->query($sqlEmp)->fetchAll(\PDO::FETCH_ASSOC);

            // 3. Bancos
            $sqlBancos = "SELECT id, nombre_banco AS nombre FROM bancos_ecuador WHERE status = 1 ORDER BY nombre_banco ASC";
            $data['bancos'] = $db->query($sqlBancos)->fetchAll(\PDO::FETCH_ASSOC);

            // 4. Provincias
            $modelProv = new Provincia();
            $data['provincias'] = $modelProv->getTodas();

            // 5. Retenciones SRI
            $sqlRetRenta = "SELECT id, codigo_ret || ' - ' || concepto_ret AS nombre, porcentaje_ret FROM retenciones_sri WHERE impuesto_ret = 'RENTA' AND status = 1 ORDER BY codigo_ret ASC";
            $data['retenciones_renta'] = $db->query($sqlRetRenta)->fetchAll(\PDO::FETCH_ASSOC);

            $sqlRetIva = "SELECT id, codigo_ret || ' - ' || concepto_ret AS nombre, porcentaje_ret FROM retenciones_sri WHERE impuesto_ret = 'IVA' AND status = 1 ORDER BY codigo_ret ASC";
            $data['retenciones_iva'] = $db->query($sqlRetIva)->fetchAll(\PDO::FETCH_ASSOC);

            // 6. Sustento Tributario
            $sqlSustento = "SELECT id, codigo || ' - ' || nombre AS nombre FROM sustento_tributario WHERE status = 1 ORDER BY codigo ASC";
            $data['sustento_tributario'] = $db->query($sqlSustento)->fetchAll(\PDO::FETCH_ASSOC);

            // 7. Formas de Pago (Egresos)
            $repoFP = new \App\repositories\modulos\FormaPagoRepository();
            $data['formas_pago'] = $repoFP->getFormasFiltradas($idEmpresa, 'EGRESO');

            // 8. Conceptos de Egreso
            $sqlConceptos = "SELECT id, nombre, comportamiento FROM empresa_opciones_ingreso_egreso WHERE id_empresa = ? AND aplica_egresos = TRUE AND eliminado = FALSE ORDER BY nombre ASC";
            $stConceptos = $db->prepare($sqlConceptos);
            $stConceptos->execute([$idEmpresa]);
            $data['conceptos_egreso'] = $stConceptos->fetchAll(\PDO::FETCH_ASSOC);

            // 9. Series para la retención automática (pestaña Retenciones): solo las que
            //    tienen secuencial de "Retenciones de compras". Vacío hasta aplicar su SQL.
            $repoProv = new ProveedorRepository();
            $data['series_retencion'] = $repoProv->soportaSerieRetencion()
                ? $repoProv->getSeriesRetencionCompras($idEmpresa)
                : [];
            $data['soporta_serie_retencion'] = $repoProv->soportaSerieRetencion();

            echo json_encode(['ok' => true, 'data' => $data]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function tiposId(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json; charset=utf-8');
        try {
            $db = \App\core\Database::getConnection();
            $sql = "SELECT codigo, nombre FROM identificador_comprador_vendedor WHERE tipo = 1 AND status = 1 ORDER BY codigo ASC";
            $st = $db->query($sql);
            $filtrados = $st->fetchAll(\PDO::FETCH_ASSOC);
            echo json_encode(['ok' => true, 'data' => $filtrados ?: []]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function bancos(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json; charset=utf-8');
        try {
            $db = \App\core\Database::getConnection();
            $sql = "SELECT id, nombre_banco FROM bancos_ecuador WHERE status = 1 ORDER BY nombre_banco ASC";
            $st = $db->query($sql);
            $bancos = $st->fetchAll(\PDO::FETCH_ASSOC);
            echo json_encode(['ok' => true, 'data' => $bancos ?: []]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function tiposEmpresa(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json; charset=utf-8');
        try {
            $db = \App\core\Database::getConnection();
            $sql = "SELECT id, nombre FROM tipo_empresa WHERE status = 1 ORDER BY nombre ASC";
            $st = $db->query($sql);
            $tipos = $st->fetchAll(\PDO::FETCH_ASSOC);
            echo json_encode(['ok' => true, 'data' => $tipos ?: []]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function provincias(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json; charset=utf-8');
        try {
            $model = new Provincia();
            $data  = $model->getTodas();
            echo json_encode(['ok' => true, 'data' => $data]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function ciudades(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json; charset=utf-8');
        $codProv = trim($_GET['cod_prov'] ?? $_POST['cod_prov'] ?? '');
        if ($codProv === '') {
            echo json_encode(['ok' => true, 'data' => []]);
            exit;
        }
        try {
            $model = new Ciudad();
            $data  = $model->getPorProvincia($codProv);
            echo json_encode(['ok' => true, 'data' => $data]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function consultarSri(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json; charset=utf-8');
        $identificacion = trim($_POST['identificacion'] ?? $_GET['identificacion'] ?? '');
        if ($identificacion === '') {
            echo json_encode(['ok' => false, 'error' => 'Identificación vacía.']);
            exit;
        }
        // Soltar el candado de la sesión antes de esperar al SRI: si no, las demás peticiones
        // del usuario hacen fila hasta que responda.
        session_write_close();

        try {
            $svc    = new SriIdentificationService();
            $result = $svc->consultar($identificacion, (int) $_SESSION['id_empresa']);
            echo json_encode($result);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function getRetencionesSriAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $db = \App\core\Database::getConnection();
        $q = trim($_GET['q'] ?? '');
        $tipo = trim($_GET['tipo'] ?? 'RENTA'); // RENTA o IVA

        $params = [':tipo' => $tipo];
        $where = "WHERE impuesto_ret = :tipo AND status = 1";
        
        if ($q !== '') {
            // Todas las palabras escritas, en cualquier orden y sin distinguir tildes.
            $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(
                ['codigo_ret', 'concepto_ret'], $q, $params, 'ac'
            );
            if ($condicion !== '') {
                $where .= " AND {$condicion}";
            }
        }

        $sql = "SELECT id, codigo_ret, concepto_ret, porcentaje_ret, 
                       codigo_ret || ' - ' || concepto_ret AS label
                FROM retenciones_sri 
                $where 
                ORDER BY codigo_ret ASC 
                LIMIT 50";
        
        $st = $db->prepare($sql);
        $st->execute($params);
        $data = $st->fetchAll(\PDO::FETCH_ASSOC);

        echo json_encode(['ok' => true, 'data' => $data]);
        exit;
    }

    public function getDetalleAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $id = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        try {
            if ($id <= 0) throw new \Exception('ID no válido');

            $repo = new ProveedorRepository();
            $prov = $repo->getDetalleCompleto($id, $idEmpresa);

            if (!$prov) throw new \Exception('Proveedor no encontrado');

            // Por el service: es quien suma las fichas del mismo proveedor (cédula y RUC).
            $stats = $this->service->getEstadisticas($id, $idEmpresa);

            $fmt = fn($d) => !empty($d) ? date('d-m-Y H:i:s', strtotime($d)) : '—';

            echo json_encode([
                'ok' => true,
                'data' => [
                    'creado_at' => $fmt($prov['created_at'] ?? $prov['creado_at'] ?? null),
                    'creado_por' => $prov['creado_por_nombre'] ?? 'Sistema',
                    'actualizado_at' => $fmt($prov['updated_at'] ?? $prov['actualizado_at'] ?? null),
                    'actualizado_por' => $prov['actualizado_por_nombre'] ?? '—',
                    'compras_realizadas' => $stats['documentos_recibidos'],
                    // Mismo criterio que ProveedorService::actualizar para bloquear
                    // el cambio de tipo de ID / identificación.
                    'en_uso' => $repo->estaEnUso($id, $idEmpresa),
                    'stats' => $stats
                ]
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Pestaña "Transacciones" del modal: productos y servicios comprados al
     * proveedor (compras y liquidaciones), con buscador y paginación. Cada
     * origen se incluye solo si el usuario puede ver ese módulo, y sin "acceso
     * total" en él solo ve los documentos que creó (registros propios).
     */
    public function transaccionesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];

        $fuentes = $this->fuentesTransacciones();
        if (empty($fuentes)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'No tiene permiso para ver compras ni liquidaciones de compra.']);
            exit;
        }

        try {
            $vista   = in_array($_GET['vista'] ?? '', ['producto', 'documento'], true) ? $_GET['vista'] : 'detalle';
            $page    = max(1, (int) ($_GET['page'] ?? 1));
            $perPage = 20;

            $res = $this->service->getTransacciones(
                (int) ($_GET['id'] ?? 0),
                $idEmpresa,
                mb_substr(trim((string) ($_GET['b'] ?? '')), 0, 200),
                $vista,
                $page,
                $perPage,
                trim((string) ($_GET['sort'] ?? '')),
                trim((string) ($_GET['dir'] ?? '')),
                $fuentes
            );

            echo json_encode([
                'ok'          => true,
                'vista'       => $vista,
                'rows'        => $res['rows'],
                'total'       => $res['total'],
                'total_neto'  => $res['total_neto'],
                'total_iva'   => $res['total_iva'],
                'page'        => $page,
                'per_page'    => $perPage,
                'total_pages' => max(1, (int) ceil($res['total'] / $perPage)),
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Pestaña "Transacciones", clic en un documento: cabecera, líneas con su detalle
     * adicional e información adicional de la compra o liquidación. Mismas reglas que la
     * pestaña: el origen exige permiso en su módulo y, sin acceso total, que el documento
     * sea propio; si no es del proveedor o no se puede ver, responde "no encontrado".
     */
    public function documentoTransaccionAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $origen  = (string) ($_GET['origen'] ?? '');
        $fuentes = $this->fuentesTransacciones();
        if (!isset(self::RUTAS_TRANSACCIONES[$origen]) || !array_key_exists($origen, $fuentes)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'No tiene permiso para ver este documento.']);
            exit;
        }

        try {
            $doc = $this->service->getDocumentoTransaccion(
                (int) ($_GET['id'] ?? 0),
                (int) $_SESSION['id_empresa'],
                $fuentes,
                $origen,
                (int) ($_GET['doc'] ?? 0)
            );
            if ($doc === null) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'El documento no existe o no tiene acceso a él.']);
                exit;
            }
            echo json_encode(['ok' => true] + $doc);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Pestaña "Estado de cuenta" del modal: kardex del proveedor (mismo criterio
     * que Cuentas por Pagar y el Reporte de Cartera) con su historial de pagos.
     * Informa además si el usuario puede abrir los egresos desde la pestaña.
     */
    public function estadoCuentaAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        if (!\App\Helpers\Permisos::puedeVerAlguna(self::RUTAS_ESTADO_CUENTA)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'No tiene permiso para ver el estado de cuenta (Reporte de Cartera).']);
            exit;
        }

        $desde = trim((string) ($_GET['desde'] ?? ''));
        $hasta = trim((string) ($_GET['hasta'] ?? ''));

        try {
            $res = $this->service->getEstadoCuenta(
                (int) ($_GET['id'] ?? 0),
                (int) $_SESSION['id_empresa'],
                $desde !== '' ? $desde : null,
                $hasta !== '' ? $hasta : null
            );

            // puede_ver_pago: si la pestaña deja desplegar los egresos (lo valida también Egresos)
            echo json_encode([
                'ok'             => true,
                'puede_ver_pago' => \App\Helpers\Permisos::puedeVer('modulos/egresos'),
            ] + $res);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Qué pestañas de consulta tiene sentido mostrar en la ficha de ESTE proveedor: la
     * ficha las pinta solo si el usuario tiene permiso y además el proveedor tiene datos,
     * para no ofrecer pestañas vacías. Son consultas de existencia (EXISTS sobre las mismas
     * fuentes que alimentan cada pestaña), así que salen baratas al abrir la ficha.
     */
    public function consultasDisponiblesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        try {
            echo json_encode([
                'ok'            => true,
                'transacciones' => $this->service->tieneTransacciones($id, $idEmpresa, $this->fuentesTransacciones()),
                'estado_cuenta' => \App\Helpers\Permisos::puedeVerAlguna(self::RUTAS_ESTADO_CUENTA)
                                   && $this->service->tieneEstadoCuenta($id, $idEmpresa),
                'anticipos'     => \App\Helpers\Permisos::puedeVerAlguna(self::RUTAS_ANTICIPOS)
                                   && $this->service->tieneAnticipos($id, $idEmpresa),
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Orígenes de la pestaña Transacciones que este usuario puede ver, cada uno con su
     * filtro de "registros propios" (null = ve todos los del módulo).
     */
    private function fuentesTransacciones(): array
    {
        $idUsuario = (int) $_SESSION['id_usuario'];
        $fuentes   = [];
        foreach (self::RUTAS_TRANSACCIONES as $origen => $ruta) {
            $p = $this->permisosModuloPorRuta($ruta);
            if (!empty($p['ver'])) {
                $fuentes[$origen] = empty($p['todo']) ? $idUsuario : null;
            }
        }
        return $fuentes;
    }

    /**
     * Pestaña "Anticipos" de la ficha: saldo a favor del proveedor y los movimientos que lo
     * forman, con la misma fórmula del saldo de una forma de pago tipo ANTICIPO.
     */
    public function anticiposAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        if (!\App\Helpers\Permisos::puedeVerAlguna(self::RUTAS_ANTICIPOS)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'No tiene permiso para ver los anticipos (Egresos).']);
            exit;
        }

        try {
            $res = $this->service->getAnticipos((int) ($_GET['id'] ?? 0), (int) $_SESSION['id_empresa']);
            echo json_encode(['ok' => true] + $res);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Descarga en Excel el estado de cuenta de la ficha: los mismos movimientos y el mismo
     * período que muestra la pestaña (misma fuente), con el proveedor, el período y el
     * resumen en el encabezado. Exige el mismo permiso que la pestaña.
     */
    public function estadoCuentaExcel(): void
    {
        $this->requireLeer();
        if (!\App\Helpers\Permisos::puedeVerAlguna(self::RUTAS_ESTADO_CUENTA)) {
            http_response_code(403);
            echo 'No tiene permiso para ver el estado de cuenta (Reporte de Cartera).';
            exit;
        }

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $id        = (int) ($_GET['id'] ?? 0);
        $desde     = trim((string) ($_GET['desde'] ?? ''));
        $hasta     = trim((string) ($_GET['hasta'] ?? ''));
        // Mismo filtro que la pantalla: "solo pagos" deja únicamente los egresos
        $soloPagos = ($_GET['solo'] ?? '') === 'pagos';

        try {
            $ec        = $this->service->getEstadoCuenta($id, $idEmpresa, $desde !== '' ? $desde : null, $hasta !== '' ? $hasta : null);
            if ($soloPagos) {
                $ec['movimientos'] = array_values(array_filter($ec['movimientos'], static fn (array $m): bool => ($m['origen'] ?? '') === 'PAGO'));
            }
            $proveedor = $this->service->getFicha($id, $idEmpresa) ?? [];
            $empresa   = (new \App\models\Empresa())->getPorId($idEmpresa)['nombre'] ?? '';

            $origenes = [
                'COMPRA'       => 'Compra',        'LIQUIDACION'   => 'Liquidación',
                'IMPORTACION'  => 'Importación',   'NOTA_DEBITO'   => 'Nota de débito',
                'SALDO_INICIAL'=> 'Saldo inicial', 'PAGO'          => 'Pago',
                'RETENCION'    => 'Retención',     'NOTA_CREDITO'  => 'Nota de crédito',
            ];
            $filas = [];
            foreach ($ec['movimientos'] as $m) {
                $esCargo = ($m['tipo_movimiento'] ?? '') === 'CARGO';
                $filas[] = [
                    !empty($m['fecha']) ? date('d-m-Y', strtotime((string) $m['fecha'])) : '',
                    $origenes[$m['origen'] ?? ''] ?? (string) ($m['origen'] ?? ''),
                    (string) ($m['numero_documento'] ?? ''),
                    (string) ($m['detalle'] ?? ''),
                    $esCargo ? (float) $m['monto'] : null,
                    $esCargo ? null : (float) $m['monto'],
                    (float) $m['saldo'],
                ];
            }

            $fecha  = fn(string $f) => $f !== '' ? date('d-m-Y', strtotime($f)) : '';
            $dinero = fn($v) => '$' . number_format((float) $v, 2);
            $info   = [
                'Proveedor' => trim(($proveedor['razon_social'] ?? '') . '  ' . ($proveedor['identificacion'] ?? '')),
                'Periodo'   => match (true) {
                    $desde !== '' && $hasta !== '' => 'Del ' . $fecha($desde) . ' al ' . $fecha($hasta),
                    $desde !== ''                  => 'Desde el ' . $fecha($desde),
                    $hasta !== ''                  => 'Hasta el ' . $fecha($hasta),
                    default                        => 'Todos los movimientos',
                },
                'Movimientos' => $soloPagos ? 'Solo pagos' : 'Todos',
                'Resumen'   => $soloPagos
                    ? 'Pagos ' . $dinero($ec['total_pagos'])
                    : sprintf(
                        'Saldo anterior %s  |  Cargos %s  |  Pagos %s  |  Retenciones y NC %s  |  Saldo %s',
                        $dinero($ec['saldo_anterior']), $dinero($ec['total_cargos']), $dinero($ec['total_pagos']),
                        $dinero($ec['total_otros_abonos']), $dinero($ec['saldo_final'])
                    ),
                'Generado'  => date('d-m-Y H:i:s'),
            ];

            (new \App\Services\ReportService())->exportToExcel(
                'Estado_de_cuenta',
                ['Fecha', 'Movimiento', 'Documento', 'Detalle', 'Cargo', 'Abono', 'Saldo'],
                $filas,
                'Estado de cuenta',
                $empresa,
                $info,
                [5 => '#,##0.00', 6 => '#,##0.00', 7 => '#,##0.00']
            );
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo 'Error al generar el Excel: ' . $e->getMessage();
        }
        exit;
    }

    /**
     * Previsualiza cuántos pagos (egresos) se generarían para las compras del
     * proveedor emitidas hasta hoy que aún no tienen pago. No genera nada.
     */
    public function previsualizarPagosPendientesAjax(): void
    {
        $this->requireLeer();
        $this->requirePermisoModulo('modulos/egresos', 'w');
        header('Content-Type: application/json');

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        try {
            if ($id <= 0) throw new \Exception('Proveedor no válido.');

            $svc  = new \App\Services\modulos\PagoAutomaticoProveedorService();
            $prev = $svc->previsualizarPendientes($id, $idEmpresa, date('Y-m-d'));

            if (!$prev['ok']) {
                echo json_encode(['ok' => false, 'error' => $prev['motivo']]);
                exit;
            }

            $detalle = array_map(fn($c) => [
                'numero_documento' => $c['numero_documento'],
                'fecha_emision'    => date('d-m-Y', strtotime((string) $c['fecha_emision'])),
                'monto'            => (float) $c['monto_a_pagar'],
            ], array_slice($prev['elegibles'], 0, 10));

            $excluidas = array_map(fn($c) => [
                'numero_documento' => $c['numero_documento'],
                'motivo'           => $c['motivo'],
            ], array_slice($prev['excluidas'], 0, 10));

            echo json_encode([
                'ok'              => true,
                'cantidad'        => count($prev['elegibles']),
                'total'           => $prev['total'],
                'detalle'         => $detalle,
                'cantidad_omitidas' => count($prev['excluidas']),
                'omitidas'        => $excluidas,
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Genera los egresos pendientes del proveedor (compras emitidas hasta hoy
     * sin pago registrado) usando su configuración de la pestaña Pagos.
     */
    public function generarPagosPendientesAjax(): void
    {
        $this->requireLeer();
        $this->requirePermisoModulo('modulos/egresos', 'w');
        header('Content-Type: application/json');

        $id        = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        try {
            if ($id <= 0) throw new \Exception('Proveedor no válido.');

            $svc = new \App\Services\modulos\PagoAutomaticoProveedorService();
            $res = $svc->generarPendientes($id, $idEmpresa, $idUsuario, date('Y-m-d'));

            if (!$res['ok']) {
                echo json_encode(['ok' => false, 'error' => $res['motivo']]);
                exit;
            }

            echo json_encode([
                'ok'        => true,
                'generados' => $res['generados'],
                'total'     => $res['total'],
                'omitidas'  => $res['omitidas'],
                'fallidos'  => $res['fallidos'],
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function store(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        $data = $this->recogerDatosFormulario();
        $data['id_empresa'] = (int) $_SESSION['id_empresa'];
        $data['id_usuario'] = (int) $_SESSION['id_usuario'];

        try {
            $id = $this->service->crear($data);
            $data['id'] = $id;

            // Devolver la ficha ya persistida (normalizada) para repoblar el modal
            // sin cerrarlo. Si por algo no se pudiera leer, se responde con los
            // datos del formulario para no romper a quien consuma la respuesta.
            $guardado = (new ProveedorRepository())->getDetalleCompleto($id, $data['id_empresa']);
            $datosGuardados = $guardado ?: $data;
            $replicado = $this->replicarSiCorresponde($datosGuardados);

            echo json_encode([
                'ok'   => true,
                'msg'  => 'Proveedor creado correctamente.',
                'id'   => $id,
                'data' => $datosGuardados,
                'replicado' => $replicado,
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function update(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $id = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $data = $this->recogerDatosFormulario();
        $data['id_empresa'] = $idEmpresa;
        $data['id_usuario'] = (int) $_SESSION['id_usuario'];

        try {
            if ($id <= 0) throw new \Exception('ID del proveedor no es válido.');
            $this->service->actualizar($id, $idEmpresa, $data);

            $data['id'] = $id;
            $guardado = (new ProveedorRepository())->getDetalleCompleto($id, $idEmpresa);
            $datosGuardados = $guardado ?: $data;
            $replicado = $this->replicarSiCorresponde($datosGuardados);

            echo json_encode([
                'ok'   => true,
                'msg'  => 'Proveedor actualizado correctamente.',
                'id'   => $id,
                'data' => $datosGuardados,
                'replicado' => $replicado,
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // ─── REPLICACIÓN ENTRE EMPRESAS ────────────────────────────────────────────
    // empresasCandidatasReplicacion() / filtrarEmpresasDestinoPermitidas() viven
    // en BaseModuloController (compartidas con Clientes y Productos).

    public function empresasDestinoAjax(): void
    {
        $this->requireCrear();
        $this->empresasDestinoAjaxResponse();
    }

    /** Replica el proveedor recién guardado hacia las empresas destino marcadas en el formulario (si las hay). */
    private function replicarSiCorresponde(array $datosOrigen): ?array
    {
        $idsSolicitadas = $_POST['ids_empresa_destino'] ?? [];
        if (!is_array($idsSolicitadas) || empty($idsSolicitadas)) {
            return null;
        }

        $filtro = $this->filtrarEmpresasDestinoPermitidas($idsSolicitadas);
        $idUsuario = (int) $_SESSION['id_usuario'];

        $resultado = $filtro['resultado'];
        if (!empty($filtro['permitidas'])) {
            $resultado += $this->service->replicarEnEmpresas($datosOrigen, $filtro['permitidas'], $idUsuario);
        }
        return $resultado;
    }

    /**
     * Botón masivo: copia TODOS los proveedores de la empresa activa hacia una
     * empresa destino elegida por el usuario. No duplica (mismo criterio que la
     * replicación individual): solo crea los que faltan o reactiva los eliminados.
     */
    public function replicarTodosAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
            exit;
        }

        $idEmpresaDestino = (int) ($_POST['id_empresa_destino'] ?? 0);
        $idEmpresaOrigen  = (int) $_SESSION['id_empresa'];
        $idUsuario        = (int) $_SESSION['id_usuario'];

        try {
            if ($idEmpresaDestino <= 0) {
                throw new \Exception('Seleccione la empresa destino.');
            }
            $filtro = $this->filtrarEmpresasDestinoPermitidas([$idEmpresaDestino]);
            if (empty($filtro['permitidas'])) {
                throw new \Exception('No tiene permiso para crear proveedores en la empresa destino, o no la tiene asignada.');
            }

            $perm = $this->getPermisos();
            $idUsuarioFiltro = empty($perm['todo']) ? $idUsuario : null;

            $contadores = $this->service->replicarTodosAEmpresa($idEmpresaOrigen, $idEmpresaDestino, $idUsuario, $idUsuarioFiltro);
            echo json_encode(['ok' => true] + $contadores);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function delete(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $id = (int) ($_POST['id_eliminar'] ?? 0);

        try {
            if ($id <= 0) throw new \Exception('ID del proveedor no es válido.');
            $this->service->eliminar($id, $idEmpresa, $idUsuario);
            echo json_encode(['ok' => true, 'msg' => 'Proveedor eliminado correctamente.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function geocodificar(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $direccion = trim($_POST['direccion'] ?? '');
        if ($direccion === '') {
            echo json_encode(['ok' => false, 'error' => 'Dirección vacía.']);
            exit;
        }

        try {
            $svc    = new GeocodingService();
            $result = $svc->geocodificar($direccion);

            if ($result === null) {
                echo json_encode(['ok' => false, 'error' => 'No se encontraron coordenadas para: "' . $direccion . '". Intente con una dirección más específica.']);
                exit;
            }

            $msg = null;
            if (!empty($result['aproximada'])) {
                $msg = 'Ubicación aproximada basada en: "' . $result['query_usada'] . '". Ajuste el marcador en el mapa si es necesario.';
            }

            echo json_encode([
                'ok'   => true,
                'data' => ['latitud' => $result['latitud'], 'longitud' => $result['longitud'], 'display_name' => $result['display_name']],
                'msg'  => $msg,
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => 'Error al geocodificar: ' . $e->getMessage()]);
        }
        exit;
    }

    public function mapa(): void
    {
        $this->requireLeer();

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $repo      = new ProveedorRepository();

        $proveedores    = $repo->getConCoordenadas($idEmpresa);
        $sinCoordenadas = $repo->countSinCoordenadas($idEmpresa);

        $this->viewWithLayout('layouts.main', 'modulos.proveedores.mapa', [
            'titulo'         => 'Mapa de Proveedores',
            'perm'           => $this->getPermisos(),
            'rutaModulo'     => self::RUTA_MODULO,
            'proveedores'    => $proveedores,
            'sinCoordenadas' => $sinCoordenadas,
            'fullWidth'      => true,
        ]);
    }

    public function exportPdf(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar    = trim($_GET['b'] ?? $_POST['b'] ?? '');
        // El enlace de exportar lleva el orden de pantalla en `orden=`; si se abre sin
        // parámetros, se respeta la preferencia guardada del usuario.
        $orden     = \App\Helpers\OrdenListado::leer(
            \App\Helpers\PreferenciasHelper::getPreferenciasVista(self::RUTA_MODULO),
            'razon_social'
        );
        $ordenCol  = \App\Helpers\OrdenListado::primeraCol($orden, 'razon_social');
        $ordenDir  = \App\Helpers\OrdenListado::primeraDir($orden);

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        $data = $this->service->getListado($idEmpresa, $buscar, 1, 0, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden);
        $rows = $data['rows'];

        try {
            $empresaModel = new \App\models\Empresa();
            $empresa = $empresaModel->getPorId($idEmpresa);
            $nombreEmpresa = $empresa['nombre'] ?? 'REPORTE DE PROVEEDORES';

            $autoload = MVC_ROOT . '/vendor/autoload.php';
            if (file_exists($autoload)) {
                require_once $autoload;
            }

            ob_start();
?>
            <style>
                table {
                    width: 100%;
                    border-collapse: collapse;
                    font-family: Arial, sans-serif;
                    font-size: 8pt;
                    table-layout: fixed;
                }

                th {
                    background: #f2f2f2;
                    border: 1px solid #ccc;
                    padding: 4px;
                    text-align: left;
                }

                td {
                    border: 1px solid #ccc;
                    padding: 4px;
                    overflow: hidden;
                    word-wrap: break-word;
                }

                .header {
                    text-align: center;
                    margin-bottom: 15px;
                    width: 100%;
                }

                h1 {
                    margin: 0;
                    font-size: 14pt;
                    color: #333;
                }

                h2 {
                    margin: 3px 0 0 0;
                    color: #666;
                    font-size: 10pt;
                    text-transform: uppercase;
                }
            </style>
            <page backtop="10mm" backbottom="10mm" backleft="10mm" backright="10mm">
                <div class="header">
                    <h1><?= htmlspecialchars($nombreEmpresa) ?></h1>
                    <h2>Listado de Proveedores</h2>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th style="width: 15%">Identificación</th>
                            <th style="width: 35%">Razón Social</th>
                            <th style="width: 20%">Email</th>
                            <th style="width: 15%">Teléfono</th>
                            <th style="width: 15%">Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><?= htmlspecialchars((string)($r['identificacion'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($r['razon_social'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($r['email'] ?? '-')) ?></td>
                                <td><?= htmlspecialchars((string)($r['telefono'] ?? '-')) ?></td>
                                <td><?= (($r['status'] ?? true) ? 'Activo' : 'Inactivo') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </page>
<?php
            $content = ob_get_clean();

            $html2pdf = new \Spipu\Html2Pdf\Html2Pdf('P', 'A4', 'es');
            $html2pdf->writeHTML($content);
            $html2pdf->output('Proveedores_' . date('Ymd_His') . '.pdf', 'D');
            exit;
        } catch (\Throwable $e) {
            header('Content-Type: text/html');
            echo "Error al generar PDF: " . $e->getMessage();
            exit;
        }
    }

    public function exportExcel(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar    = trim($_GET['b'] ?? $_POST['b'] ?? '');
        // El enlace de exportar lleva el orden de pantalla en `orden=`; si se abre sin
        // parámetros, se respeta la preferencia guardada del usuario.
        $orden     = \App\Helpers\OrdenListado::leer(
            \App\Helpers\PreferenciasHelper::getPreferenciasVista(self::RUTA_MODULO),
            'razon_social'
        );
        $ordenCol  = \App\Helpers\OrdenListado::primeraCol($orden, 'razon_social');
        $ordenDir  = \App\Helpers\OrdenListado::primeraDir($orden);

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        $data = $this->service->getListado($idEmpresa, $buscar, 1, 0, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden);
        $rows = $data['rows'];

        try {
            $empresaModel = new \App\models\Empresa();
            $empresa = $empresaModel->getPorId($idEmpresa);
            $nombreEmpresa = $empresa['nombre'] ?? '';

            $autoload = MVC_ROOT . '/vendor/autoload.php';
            if (file_exists($autoload)) {
                require_once $autoload;
            }

            $headers = ['Identificación', 'Tipo ID', 'Razón Social', 'Email', 'Teléfono', 'Plazo (Días)', 'Relacionado', 'Estado'];
            $exportData = [];
            foreach ($rows as $r) {
                $exportData[] = [
                    (string)($r['identificacion'] ?? ''),
                    (string)($r['nombre_tipo_id'] ?? $r['tipo_id_proveedor'] ?? ''),
                    (string)($r['razon_social'] ?? ''),
                    (string)($r['email'] ?? ''),
                    (string)($r['telefono'] ?? ''),
                    (string)($r['plazo'] ?? '0'),
                    (!empty($r['relacionado']) ? 'Sí' : 'No'),
                    (($r['status'] ?? true) ? 'Activo' : 'Inactivo')
                ];
            }

            $reportService = new \App\Services\ReportService();
            $reportService->exportToExcel('Proveedores', $headers, $exportData, 'Listado Proveedores', $nombreEmpresa);
            exit;
        } catch (\Throwable $e) {
            header('Content-Type: text/html');
            echo "Error al generar Excel: " . $e->getMessage();
            exit;
        }
    }

    private function recogerDatosFormulario(): array
    {
        return [
            'razon_social'      => trim($_POST['razon_social'] ?? ''),
            'nombre_comercial'  => trim($_POST['nombre_comercial'] ?? ''),
            'tipo_id_proveedor' => trim($_POST['tipo_id_proveedor'] ?? ''),
            'identificacion'    => trim($_POST['identificacion'] ?? ''),
            'email'             => trim($_POST['email'] ?? ''),
            'direccion'         => trim($_POST['direccion'] ?? ''),
            'telefono'          => trim($_POST['telefono'] ?? ''),
            'tipo_empresa'      => trim($_POST['tipo_empresa'] ?? ''),
            'provincia'         => trim($_POST['provincia'] ?? ''),
            'ciudad'            => trim($_POST['ciudad'] ?? ''),
            'plazo'             => empty($_POST['plazo']) ? 0 : (int)$_POST['plazo'],
            'unidad_tiempo'     => empty($_POST['unidad_tiempo']) ? 'DIAS' : trim($_POST['unidad_tiempo']),
            'relacionado'       => isset($_POST['relacionado']) && $_POST['relacionado'] == '1',
            'id_banco'          => empty($_POST['id_banco']) ? null : (int)$_POST['id_banco'],
            'tipo_cta'          => empty($_POST['tipo_cta']) ? null : (int)$_POST['tipo_cta'],
            'numero_cta'        => empty($_POST['numero_cta']) ? null : trim($_POST['numero_cta']),
            'status'            => isset($_POST['status']) && $_POST['status'] == '1',
            'id_forma_pago_predeterminada' => empty($_POST['id_forma_pago_predeterminada']) ? null : (int)$_POST['id_forma_pago_predeterminada'],
            'tipo_operacion_bancaria_predeterminada' => empty($_POST['tipo_operacion_bancaria_predeterminada']) ? null : trim($_POST['tipo_operacion_bancaria_predeterminada']),
            'monto_minimo_auto_pago'       => empty($_POST['monto_minimo_auto_pago']) ? null : (float)$_POST['monto_minimo_auto_pago'],
            'monto_maximo_auto_pago'       => empty($_POST['monto_maximo_auto_pago']) ? null : (float)$_POST['monto_maximo_auto_pago'],
            'id_retencion_renta'           => empty($_POST['id_retencion_renta']) ? null : (int)$_POST['id_retencion_renta'],
            'id_retencion_iva'             => empty($_POST['id_retencion_iva']) ? null : (int)$_POST['id_retencion_iva'],
            'id_punto_emision_retencion'   => empty($_POST['id_punto_emision_retencion']) ? null : (int)$_POST['id_punto_emision_retencion'],
            'id_sustento_tributario'       => empty($_POST['id_sustento_tributario']) ? null : (int)$_POST['id_sustento_tributario'],
            'id_egreso_concepto_predeterminado' => empty($_POST['id_egreso_concepto_predeterminado']) ? null : (int)$_POST['id_egreso_concepto_predeterminado'],
            'latitud'  => isset($_POST['latitud'])  && $_POST['latitud']  !== '' ? (float)$_POST['latitud']  : null,
            'longitud' => isset($_POST['longitud']) && $_POST['longitud'] !== '' ? (float)$_POST['longitud'] : null,
        ];
    }
}
