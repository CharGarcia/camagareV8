<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\repositories\modulos\CotizacionPublicidadRepository;
use App\Services\modulos\CotizacionPublicidadService;
use App\Rules\modulos\CotizacionPublicidadRules;
use App\Services\LogSistemaService;
use App\models\Empresa;
use TCPDF;

class CotizacionPublicidadController extends BaseModuloController
{
    private CotizacionPublicidadRepository $repository;
    private CotizacionPublicidadService $service;

    protected function getRutaModulo(): string
    {
        return 'modulos/cotizacion-publicidad';
    }

    public function __construct()
    {
        parent::__construct();
        $this->repository = new CotizacionPublicidadRepository();
        $rules            = new CotizacionPublicidadRules();
        $logService       = new LogSistemaService();
        $this->service    = new CotizacionPublicidadService($this->repository, $rules, $logService);
    }

    public function index(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista($this->getRutaModulo());
        $buscar   = trim($_GET['b'] ?? $_POST['b'] ?? '');
        $page     = max(1, (int) ($_GET['page'] ?? 1));
        // Orden (una o varias columnas, Shift+clic): `orden=col:DIR,…` o la preferencia guardada.
        $orden    = \App\Helpers\OrdenListado::leer($prefsVista, 'fecha_emision', 'DESC');
        $ordenCol = \App\Helpers\OrdenListado::primeraCol($orden, 'fecha_emision');
        $ordenDir = \App\Helpers\OrdenListado::primeraDir($orden, 'DESC');
        $perPage = $this->porPagina();

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null;

        $agrupada   = $this->modoAgrupado($prefsVista);
        $listado    = $this->datosListado($agrupada, $idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden);
        $total      = $listado['total'];
        $totalPages = (int) ceil($total / $perPage);

        $vendedorRepo = new \App\repositories\modulos\VendedorRepository();
        $vendedores   = $vendedorRepo->getListado($idEmpresa, '', 1, 1000, 'nombre', 'ASC')['rows'];

        $tarifasIva = (new \App\models\TarifaIva())->getActivos();
        $categorias = $this->repository->getCategorias($idEmpresa);
        // Selects del modal de filtros: solo lo que la empresa usó en sus cotizaciones.
        $vendedoresFiltro = $this->repository->getVendedoresConCotizaciones($idEmpresa);
        $usuariosFiltro   = $this->repository->getUsuariosConCotizaciones($idEmpresa);
        $categoriasFiltro = $this->repository->getCategoriasUsadas($idEmpresa);

        $permClientes  = $this->permisosModuloPorRuta('modulos/clientes');
        $permProductos = $this->permisosModuloPorRuta('modulos/productos');

        $puntos = $this->cargarTodosPuntos($idEmpresa);

        $this->viewWithLayout('layouts.main', 'modulos/cotizacion_publicidad/index', [
            'titulo'        => 'Cotización de Publicidad',
            'perm'          => $perm,
            'permClientes'  => $permClientes,
            'permProductos' => $permProductos,
            // Mismas filas que devuelve searchAjax: una sola forma de pintarlas.
            'filasHtml'    => $listado['html'],
            'agrupada'     => $agrupada,
            'total'        => $total,
            'page'         => $page,
            'totalPages'   => $totalPages,
            'perPage'      => $perPage,
            'from'         => $total > 0 ? (($page - 1) * $perPage) + 1 : 0,
            'to'           => $total > 0 ? min($page * $perPage, $total) : 0,
            'buscar'       => $buscar,
            'ordenCol'     => $ordenCol,
            'ordenDir'     => $ordenDir,
            'ordenJson'    => \App\Helpers\OrdenListado::aJson($orden),
            'ordenParam'   => \App\Helpers\OrdenListado::aCadena($orden),
            'vistaConfig'  => $prefsVista,
            'rutaModulo'   => $this->getRutaModulo(),
            'vendedores'   => $vendedores,
            'tarifasIva'   => $tarifasIva,
            'categorias'   => $categorias,
            'vendedoresFiltro' => $vendedoresFiltro,
            'usuariosFiltro'   => $usuariosFiltro,
            'categoriasFiltro' => $categoriasFiltro,
            'puntos'       => $puntos,
            'fullWidth'    => true,
        ]);
    }

    /**
     * Pestaña "Detalles" del modal de filtros: búsqueda libre dentro de las
     * cotizaciones (líneas cotizadas y costos por proveedor). Mismo alcance que el
     * listado, incluidos los registros propios cuando no hay acceso total.
     */
    public function buscarDetallesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $q         = trim($_GET['q'] ?? '');
        if (mb_strlen($q) < 2) {
            echo json_encode(['rows' => []]);
            return;
        }

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null;

        $origenes = ['LINEA' => 'Línea cotizada', 'COSTO' => 'Costo de proveedor'];
        $estados  = ['borrador' => 'Borrador', 'aprobada' => 'Aprobada', 'rechazada' => 'Rechazada', 'convertida' => 'Convertida', 'anulada' => 'Anulada'];
        $rows = [];
        foreach ($this->repository->buscarEnDetalles($idEmpresa, $q, $idUsuarioFiltro, 50) as $r) {
            $estado = (string) ($r['estado'] ?? '');
            $rows[] = [
                'origen'        => $origenes[$r['origen']] ?? $r['origen'],
                // Línea: categoría; costo: proveedor.
                'tipo'          => $r['tipo'] ?? '',
                'descripcion'   => $r['descripcion'] ?? '',
                'extra'         => $r['extra'] ?? '',
                'cantidad'      => $r['cantidad'] !== null ? rtrim(rtrim(number_format((float) $r['cantidad'], 4, '.', ''), '0'), '.') : '',
                'monto'         => $r['monto'] !== null ? number_format((float) $r['monto'], 2) : '',
                'id_cotizacion' => (int) $r['id_cotizacion'],
                'numero'        => $r['numero'] ?? '',
                'fecha'         => !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '',
                'cliente'       => $r['cliente'] ?? '',
                'proyecto'      => $r['proyecto'] ?? '',
                'estado'        => $estados[$estado] ?? ucfirst($estado),
            ];
        }
        echo json_encode(['rows' => $rows], JSON_UNESCAPED_UNICODE);
    }

    public function searchAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa  = (int) $_SESSION['id_empresa'];
        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista($this->getRutaModulo());
        $buscar     = trim($_GET['b'] ?? $_POST['b'] ?? '');
        $page       = max(1, (int) ($_GET['page'] ?? $_POST['page'] ?? 1));
        // Orden (una o varias columnas, Shift+clic): `orden=col:DIR,…` o la preferencia guardada.
        $orden    = \App\Helpers\OrdenListado::leer($prefsVista, 'fecha_emision', 'DESC');
        $ordenCol = \App\Helpers\OrdenListado::primeraCol($orden, 'fecha_emision');
        $ordenDir = \App\Helpers\OrdenListado::primeraDir($orden, 'DESC');
        $perPage = $this->porPagina();

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null;

        $agrupada   = $this->modoAgrupado($prefsVista);
        $listado    = $this->datosListado($agrupada, $idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden);
        $total      = $listado['total'];
        $totalPages = (int) ceil($total / $perPage);
        $from       = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
        $to         = $total > 0 ? min($page * $perPage, $total) : 0;

        $rowsHtml = $listado['html'];

        ob_start();
        $prevDisabled = ($page <= 1)           ? 'disabled' : '';
        $nextDisabled = ($page >= $totalPages) ? 'disabled' : '';
        echo '<button type="button" class="btn btn-outline-secondary" ' . $prevDisabled . ' onclick="cambiarPaginaAjax(' . ($page - 1) . ')"><i class="bi bi-chevron-left"></i></button>';
        echo '<button type="button" class="btn btn-outline-secondary" ' . $nextDisabled . ' onclick="cambiarPaginaAjax(' . ($page + 1) . ')"><i class="bi bi-chevron-right"></i></button>';
        $paginationHtml = ob_get_clean();

        $urlBase = rtrim(BASE_URL, '/') . '/' . $this->getRutaModulo();
        $bEnc    = urlencode($buscar);
        $oEnc    = urlencode(\App\Helpers\OrdenListado::aCadena($orden));
        $aEnc    = $agrupada ? '1' : '0';

        echo json_encode([
            'ok'         => true,
            'rows'       => $rowsHtml,
            'pagination' => $paginationHtml,
            // En la vista agrupada se pagina por cliente.
            'info'       => "$from-$to/$total" . ($agrupada ? ' clientes' : ''),
            'total'      => $total,
            'agrupada'   => $agrupada,
            'excel_url'  => "{$urlBase}/export-excel?b={$bEnc}&orden={$oEnc}&agrupada={$aEnc}",
            'pdf_url'    => "{$urlBase}/export-pdf?b={$bEnc}&orden={$oEnc}&agrupada={$aEnc}",
        ]);
        exit;
    }

    public function getCotizacionAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        if (!$id) {
            echo json_encode(['ok' => false, 'mensaje' => 'ID requerido']);
            exit;
        }

        $cabecera = $this->repository->getPorId($id);
        if (!$cabecera || (int) $cabecera['id_empresa'] !== $idEmpresa) {
            echo json_encode(['ok' => false, 'mensaje' => 'Cotización no encontrada']);
            exit;
        }

        $detalles = $this->repository->getDetalles($id);
        $costos   = $this->repository->getCostosPorCotizacion($id);

        echo json_encode([
            'ok'       => true,
            'cabecera' => $cabecera,
            'detalles' => $detalles,
            'costos'   => $costos,
        ]);
        exit;
    }

    public function guardarAjax(): void
    {
        header('Content-Type: application/json');
        try {
            $rawBody = file_get_contents('php://input');
            $data    = !empty($rawBody) ? (json_decode($rawBody, true) ?? $_POST) : $_POST;

            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];
            $data['id_empresa'] = $idEmpresa;
            $data['id_usuario'] = $idUsuario;

            $id = (int) ($data['id'] ?? 0);
            if ($id > 0) {
                $this->requireActualizar();
                $id = $this->service->actualizar($id, $data);
                $msg = 'Cotización actualizada correctamente.';
            } else {
                $this->requireCrear();
                $id = $this->service->crear($data);   // usa $data['token_guardado'] (guardado único)
                $msg = $this->service->ultimoGuardadoPrevio
                    ? 'La cotización ya estaba registrada; no se creó otra.'
                    : 'Cotización creada correctamente.';
            }

            $cotizacion = $this->repository->getPorId($id);
            $rowHtml    = $cotizacion ? $this->renderFilaHtml($cotizacion) : '';

            echo json_encode(['ok' => true, 'id' => $id, 'msg' => $msg, 'rowHtml' => $rowHtml]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function nuevaVersionAjax(): void
    {
        header('Content-Type: application/json');
        try {
            $this->requireCrear();
            $id        = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];

            if (!$id) throw new \RuntimeException('ID requerido.');

            $idNueva = $this->service->nuevaVersion($id, $idEmpresa, $idUsuario);

            echo json_encode(['ok' => true, 'id' => $idNueva]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function cambiarEstadoAjax(): void
    {
        header('Content-Type: application/json');
        try {
            $id        = (int) ($_POST['id'] ?? 0);
            $estado    = trim($_POST['estado'] ?? '');
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];

            if (!$id || !$estado) {
                throw new \RuntimeException('Parámetros inválidos.');
            }

            $this->requireActualizar();
            $this->service->cambiarEstado($id, $estado, $idEmpresa, $idUsuario);

            $cotizacion = $this->repository->getPorId($id);
            $rowHtml    = $cotizacion ? $this->renderFilaHtml($cotizacion) : '';

            echo json_encode(['ok' => true, 'rowHtml' => $rowHtml]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function guardarCostosAjax(): void
    {
        header('Content-Type: application/json');
        try {
            $this->requireActualizar();
            $rawBody = file_get_contents('php://input');
            $data    = !empty($rawBody) ? (json_decode($rawBody, true) ?? $_POST) : $_POST;

            $id        = (int) ($data['id'] ?? 0);
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];
            $costos    = $data['costos'] ?? [];

            if (!$id) throw new \RuntimeException('ID requerido.');

            $this->service->guardarCostos($id, $idEmpresa, $idUsuario, $costos);

            echo json_encode(['ok' => true, 'costos' => $this->repository->getCostosPorCotizacion($id)]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function eliminarAjax(): void
    {
        header('Content-Type: application/json');
        try {
            $id        = (int) ($_POST['id'] ?? 0);
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];

            if (!$id) throw new \RuntimeException('ID requerido.');

            $this->requireEliminar();
            $ok = $this->service->eliminar($id, $idEmpresa, $idUsuario);

            echo json_encode(['ok' => $ok]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Datos para prefil del modal "Generar Factura": cliente de la cotización,
     * subtotal (suma de ítems, sin comisión/IVA) y si se puede generar (no debe
     * existir una factura activa —no anulada— asociada).
     */
    public function getDatosFacturaAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $cotizacion = $this->repository->getPorId($id);
        if (!$cotizacion || (int) $cotizacion['id_empresa'] !== $idEmpresa) {
            echo json_encode(['ok' => false, 'error' => 'Cotización no encontrada.']);
            exit;
        }

        $facturaRepo = new \App\repositories\modulos\FacturaVentaRepository();
        $facturas    = $facturaRepo->getPorCotizacionPublicidad($id, $idEmpresa);
        $hayActiva   = false;
        foreach ($facturas as $f) {
            if (($f['estado'] ?? '') !== 'anulada') { $hayActiva = true; break; }
        }

        $perm = $this->getPermisos();
        $puedeGenerar = !empty($perm['crear'])
            && in_array($cotizacion['estado'], ['aprobada', 'convertida'], true)
            && !$hayActiva;

        $mensaje = '';
        if (!$puedeGenerar) {
            if ($hayActiva) {
                $mensaje = 'Ya existe una factura activa para esta cotización.';
            } elseif (!in_array($cotizacion['estado'], ['aprobada', 'convertida'], true)) {
                $mensaje = 'La cotización debe estar aprobada para generar una factura.';
            } else {
                $mensaje = 'No tiene permiso para generar la factura.';
            }
        }

        echo json_encode([
            'ok' => true,
            'cotizacion' => [
                'id_cliente'          => $cotizacion['id_cliente'],
                'cliente_nombre'      => $cotizacion['cliente_nombre'],
                'cliente_ruc'         => $cotizacion['cliente_ruc'],
                'cliente_plazo'       => (int) ($cotizacion['cliente_plazo'] ?? 0),
                'total_sin_impuestos' => (float) $cotizacion['total_sin_impuestos'],
            ],
            // Info. Adicional propuesta para la factura (editable en la ventana).
            'info_adicional' => $this->service->infoAdicionalPropuesta($cotizacion),
            'puede_generar' => $puedeGenerar,
            'mensaje'       => $mensaje,
        ]);
        exit;
    }

    public function convertirAFacturaAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');
        try {
            $rawBody = file_get_contents('php://input');
            $data    = !empty($rawBody) ? (json_decode($rawBody, true) ?? $_POST) : $_POST;

            $id        = (int) ($data['id'] ?? 0);
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];

            if (!$id) throw new \RuntimeException('ID requerido.');

            $res = $this->service->convertirAFactura($id, $idEmpresa, $idUsuario, $data);

            echo json_encode([
                'ok'         => true,
                'id_factura' => (int) ($res['id_factura'] ?? 0),
                'previo'     => $this->service->ultimoGuardadoPrevio,
                'msg'        => $this->service->ultimoGuardadoPrevio
                    ? 'La factura ya estaba generada; no se creó otra.'
                    : 'Se ha generado una factura de venta para que sea revisada y autorizada.',
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function getProductosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        $q         = trim($_GET['q'] ?? '');
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $repo      = new \App\repositories\modulos\ProductoRepository();
        $result    = $repo->getListado($idEmpresa, $q, 1, 15, 'nombre', 'ASC', null, 'venta', true);
        echo json_encode(['ok' => true, 'data' => $result['rows']]);
        exit;
    }

    public function getSecuencialFacturaAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        $idPunto = (int) ($_GET['id_punto_emision'] ?? 0);
        if (!$idPunto) {
            echo json_encode(['ok' => false, 'error' => 'Punto de emisión requerido.']);
            exit;
        }
        try {
            $res = (new \App\Services\SecuencialService())->obtenerSiguienteSecuencial($idPunto, 'Facturas de venta');
            echo json_encode(array_merge(['ok' => true], $res));
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function getFacturasAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        if (!$id) {
            echo json_encode(['ok' => false, 'error' => 'ID requerido.']);
            exit;
        }

        try {
            $cotizacion = $this->repository->getPorId($id);
            if (!$cotizacion || (int) $cotizacion['id_empresa'] !== $idEmpresa) {
                throw new \RuntimeException('Cotización no encontrada.');
            }
            $facturaRepo = new \App\repositories\modulos\FacturaVentaRepository();
            $facturas = $facturaRepo->getPorCotizacionPublicidad($id, $idEmpresa);
            echo json_encode(['ok' => true, 'facturas' => $facturas]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function getClientesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        $q         = trim($_GET['q'] ?? '');
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $repo      = new \App\repositories\modulos\ClienteRepository();
        $result    = $repo->getListado($idEmpresa, $q, 1, 10, 'nombre', 'ASC', null, true);
        echo json_encode(['ok' => true, 'data' => $result['rows']]);
        exit;
    }

    public function getProveedoresAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        $q         = trim($_GET['q'] ?? '');
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $db  = \App\core\Database::getConnection();
        $sql = "SELECT p.id, p.razon_social AS nombre, p.identificacion
                FROM proveedores p
                WHERE p.id_empresa = ? AND p.eliminado = false
                  AND (p.razon_social ILIKE ? OR p.identificacion ILIKE ?)
                ORDER BY p.razon_social ASC
                LIMIT 20";
        $st = $db->prepare($sql);
        $st->execute([$idEmpresa, "%$q%", "%$q%"]);
        echo json_encode(['ok' => true, 'data' => $st->fetchAll(\PDO::FETCH_ASSOC)]);
        exit;
    }

    /**
     * Facturas de compra (compras_cabecera) ya registradas de un proveedor,
     * para tomar el subtotal como costo. Excluye notas de crédito/débito y las
     * facturas que ya fueron vinculadas a otra línea de esta misma cotización.
     */
    public function getFacturasProveedorAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        try {
            $idProveedor  = (int) ($_GET['id_proveedor'] ?? 0);
            $idCotizacion = (int) ($_GET['id_cotizacion'] ?? 0);
            $q            = trim($_GET['q'] ?? '');
            $idEmpresa    = (int) $_SESSION['id_empresa'];

            if (!$idProveedor) {
                echo json_encode(['ok' => false, 'error' => 'Proveedor requerido.']);
                exit;
            }

            $excluir = [];
            if ($idCotizacion) {
                try {
                    $excluir = $this->repository->getIdsCompraUsados($idCotizacion);
                } catch (\Throwable $e) {
                    // Columna id_compra no desplegada aún en esta base: no filtra duplicados, pero no rompe la búsqueda.
                    $excluir = [];
                }
            }

            $params = [$idEmpresa, $idProveedor];
            $where  = "c.id_empresa = ? AND c.id_proveedor = ? AND c.eliminado = false AND c.tipo_comprobante NOT IN ('04','05')";
            if ($q !== '') {
                $where .= " AND (CONCAT(c.establecimiento_prov,'-',c.punto_emision_prov,'-',c.secuencial_prov) ILIKE ? OR c.numero_autorizacion ILIKE ?)";
                $params[] = "%$q%";
                $params[] = "%$q%";
            }
            if (!empty($excluir)) {
                $ph = implode(',', array_fill(0, count($excluir), '?'));
                $where .= " AND c.id NOT IN ($ph)";
                array_push($params, ...$excluir);
            }

            $db  = \App\core\Database::getConnection();
            $sql = "SELECT c.id,
                           CONCAT(c.establecimiento_prov,'-',c.punto_emision_prov,'-',c.secuencial_prov) AS numero,
                           c.fecha_emision, c.total_sin_impuestos, c.importe_total
                    FROM compras_cabecera c
                    WHERE $where
                    ORDER BY c.fecha_emision DESC
                    LIMIT 30";
            $st = $db->prepare($sql);
            $st->execute($params);
            echo json_encode(['ok' => true, 'data' => $st->fetchAll(\PDO::FETCH_ASSOC)]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function getCategoriasAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        $idEmpresa = (int) $_SESSION['id_empresa'];
        echo json_encode(['ok' => true, 'data' => $this->repository->getCategorias($idEmpresa)]);
        exit;
    }

    public function guardarCategoriaAjax(): void
    {
        header('Content-Type: application/json');
        try {
            $this->requireCrear();
            $nombre    = trim($_POST['nombre'] ?? '');
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];

            if ($nombre === '') throw new \RuntimeException('El nombre es obligatorio.');

            $id = $this->repository->insertCategoria($idEmpresa, $nombre, $idUsuario);
            echo json_encode(['ok' => true, 'id' => $id, 'nombre' => $nombre]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function actualizarCategoriaAjax(): void
    {
        header('Content-Type: application/json');
        try {
            $this->requireActualizar();
            $id        = (int) ($_POST['id'] ?? 0);
            $nombre    = trim($_POST['nombre'] ?? '');
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];

            if (!$id) throw new \RuntimeException('ID requerido.');
            if ($nombre === '') throw new \RuntimeException('El nombre es obligatorio.');

            $ok = $this->repository->actualizarCategoria($id, $idEmpresa, $nombre, $idUsuario);
            echo json_encode(['ok' => $ok, 'id' => $id, 'nombre' => $nombre]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function eliminarCategoriaAjax(): void
    {
        header('Content-Type: application/json');
        try {
            $this->requireEliminar();
            $id        = (int) ($_POST['id'] ?? 0);
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];

            if (!$id) throw new \RuntimeException('ID requerido.');
            if ($this->repository->categoriaEnUso($id)) {
                throw new \RuntimeException('No se puede eliminar: la categoría está en uso en una o más cotizaciones.');
            }

            $ok = $this->repository->eliminarCategoria($id, $idEmpresa, $idUsuario);
            echo json_encode(['ok' => $ok]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Filas para exportar (Excel/PDF del listado): mismo filtro (`b=`), mismo orden que la
     * pantalla (`orden=`; si no viene, el guardado del usuario) y mismos registros propios (§6).
     */
    /**
     * Vista del listado: agrupada por cliente (carpetas Cliente → Cotización → Versiones)
     * o lista plana. Manda el parámetro `agrupada` (botones de la vista, PDF/Excel); si no
     * viene, la preferencia del usuario (`__agrupada__` de la vista, CMG_guardarVista).
     * Por defecto, agrupada.
     */
    private function modoAgrupado(array $prefsVista): bool
    {
        if (isset($_GET['agrupada'])) {
            return (string) $_GET['agrupada'] === '1';
        }
        return !array_key_exists('__agrupada__', $prefsVista) || !empty($prefsVista['__agrupada__']);
    }

    /**
     * Filas del listado (carga inicial y searchAjax) en el modo pedido.
     * Agrupada: `total` cuenta clientes (se pagina por cliente). Plana: cuenta versiones.
     *
     * @return array{html:string, total:int}
     */
    private function datosListado(bool $agrupada, int $idEmpresa, string $buscar, int $page, int $perPage, string $ordenCol, string $ordenDir, ?int $idUsuarioFiltro, array $orden): array
    {
        if ($agrupada) {
            $r = $this->repository->getListadoAgrupado($idEmpresa, $buscar, $page, $perPage, $idUsuarioFiltro, $orden);
            // Con búsqueda o filtros, las carpetas salen abiertas: se ve dónde está lo encontrado.
            return ['html' => $this->renderAgrupadoHtml($r['clientes'], $buscar !== ''), 'total' => $r['total']];
        }
        $r = $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden);
        return ['html' => $this->renderFilasHtml($r['rows']), 'total' => $r['total']];
    }

    /** Árbol para exportar (todas las páginas), mismo filtro y orden que la pantalla. */
    private function arbolExportacion(): array
    {
        $idEmpresa  = (int) $_SESSION['id_empresa'];
        $buscar     = trim($_GET['b'] ?? '');
        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista($this->getRutaModulo());
        $orden      = \App\Helpers\OrdenListado::leer($prefsVista, 'fecha_emision', 'DESC');
        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null;
        return $this->repository->getListadoAgrupado($idEmpresa, $buscar, 1, 0, $idUsuarioFiltro, $orden)['clientes'];
    }

    /** Número visible sin versión (001-2026) y con versión (001-2026 V2). */
    private static function numeroCotizacion(array $r, bool $conVersion = true): string
    {
        $n = str_pad((string) $r['numero'], 3, '0', STR_PAD_LEFT) . '-' . date('Y', strtotime((string) $r['fecha_emision']));
        return $conVersion ? $n . ' V' . $r['version'] : $n;
    }

    private function filasExportacion(): array
    {
        $idEmpresa  = (int) $_SESSION['id_empresa'];
        $buscar     = trim($_GET['b'] ?? '');
        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista($this->getRutaModulo());
        $orden      = \App\Helpers\OrdenListado::leer($prefsVista, 'fecha_emision', 'DESC');
        $ordenCol   = \App\Helpers\OrdenListado::primeraCol($orden, 'fecha_emision');
        $ordenDir   = \App\Helpers\OrdenListado::primeraDir($orden, 'DESC');

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null;

        return $this->repository->getListado($idEmpresa, $buscar, 1, 100000, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden)['rows'];
    }

    private function nombreEmpresaActual(): string
    {
        $empresa = (new Empresa())->getPorId((int) $_SESSION['id_empresa']);
        return (string) ($empresa['nombre'] ?? '');
    }

    /** Enlace antiguo: se mantiene por si quedó guardado en favoritos o historial. */
    public function exportExcelAjax(): void
    {
        $this->exportExcel();
    }

    /** `/export-excel`: el listener global de app.js lo descarga con aviso y manejo de errores. */
    public function exportExcel(): void
    {
        $this->requireLeer();
        if ($this->modoAgrupado(\App\Helpers\PreferenciasHelper::getPreferenciasVista($this->getRutaModulo()))) {
            $this->exportExcelAgrupado();
            exit;
        }
        $rows = $this->filasExportacion();
        $result = ['rows' => $rows];

        $headers = ['Número', 'Fecha', 'Cliente', 'RUC/CI', 'Contacto', 'Proyecto', 'Vendedor', 'Presupuesto', 'Comisión %', 'Total', 'Estado', 'Observaciones'];
        $exportData = [];
        foreach ($result['rows'] as $r) {
            $numero = str_pad((string) $r['numero'], 3, '0', STR_PAD_LEFT) . '-' . date('Y', strtotime($r['fecha_emision'])) . ' V' . $r['version'];
            $exportData[] = [
                $numero,
                !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '',
                $r['cliente_nombre'] ?? '',
                $r['cliente_ruc'] ?? '',
                $r['contacto'] ?? '',
                $r['proyecto'] ?? '',
                $r['vendedor_nombre'] ?? '',
                number_format((float) ($r['presupuesto'] ?? 0), 2),
                number_format((float) ($r['comision'] ?? 0), 2),
                number_format((float) ($r['importe_total'] ?? 0), 2),
                ucfirst($r['estado'] ?? ''),
                $r['observaciones'] ?? '',
            ];
        }

        (new \App\Services\ReportService())->exportToExcel(
            'CotizacionesPublicidad',
            $headers,
            $exportData,
            'Cotizaciones de Publicidad',
            trim($this->nombreEmpresaActual() . ' — Cotizaciones de Publicidad', ' —')
        );
        exit;
    }

    /** `/export-pdf`: PDF del listado (Html2Pdf, horizontal), mismo filtro y orden que la pantalla. */
    public function exportPdf(): void
    {
        $this->requireLeer();
        try {
            if ($this->modoAgrupado(\App\Helpers\PreferenciasHelper::getPreferenciasVista($this->getRutaModulo()))) {
                $this->exportPdfAgrupado();
                exit;
            }
            $rows = $this->filasExportacion();
            $e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

            $html = '<style>
                table { width:100%; border-collapse:collapse; font-family:Arial, sans-serif; font-size:7.5pt; }
                th { background:#f2f2f2; border:1px solid #ccc; padding:3px; text-align:left; }
                td { border:1px solid #ccc; padding:3px; }
                .r { text-align:right; }
                .header { text-align:center; margin-bottom:10px; width:100%; }
                h1 { margin:0; font-size:13pt; color:#333; }
                h2 { margin:3px 0 0 0; color:#666; font-size:9pt; text-transform:uppercase; }
            </style>
            <page backtop="8mm" backbottom="8mm" backleft="8mm" backright="8mm">
            <div class="header"><h1>' . $e($this->nombreEmpresaActual()) . '</h1><h2>Cotizaciones de Publicidad</h2></div>
            <table><thead><tr>
                <th style="width:9%">Número</th>
                <th style="width:7%">Fecha</th>
                <th style="width:20%">Cliente</th>
                <th style="width:16%">Proyecto</th>
                <th style="width:13%">Ejecutivo</th>
                <th style="width:9%" class="r">Presupuesto</th>
                <th style="width:7%" class="r">Comisión %</th>
                <th style="width:10%" class="r">Total</th>
                <th style="width:9%">Estado</th>
            </tr></thead><tbody>';

            $suma = 0.0;
            foreach ($rows as $r) {
                $numero = str_pad((string) $r['numero'], 3, '0', STR_PAD_LEFT) . '-' . date('Y', strtotime($r['fecha_emision'])) . ' V' . $r['version'];
                $suma  += (float) ($r['importe_total'] ?? 0);
                $html .= '<tr>'
                    . '<td style="width:9%">' . $e($numero) . '</td>'
                    . '<td style="width:7%">' . (!empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '') . '</td>'
                    . '<td style="width:20%">' . $e($r['cliente_nombre'] ?? '') . '</td>'
                    . '<td style="width:16%">' . $e($r['proyecto'] ?? '') . '</td>'
                    . '<td style="width:13%">' . $e($r['vendedor_nombre'] ?? '') . '</td>'
                    . '<td style="width:9%" class="r">' . number_format((float) ($r['presupuesto'] ?? 0), 2) . '</td>'
                    . '<td style="width:7%" class="r">' . number_format((float) ($r['comision'] ?? 0), 2) . '</td>'
                    . '<td style="width:10%" class="r">' . number_format((float) ($r['importe_total'] ?? 0), 2) . '</td>'
                    . '<td style="width:9%">' . $e(ucfirst((string) ($r['estado'] ?? ''))) . '</td>'
                    . '</tr>';
            }
            $html .= '<tr><td colspan="7" class="r"><b>TOTAL (' . count($rows) . ')</b></td>'
                . '<td class="r"><b>' . number_format($suma, 2) . '</b></td><td></td></tr>';
            $html .= '</tbody></table></page>';

            $html2pdf = new \Spipu\Html2Pdf\Html2Pdf('L', 'A4', 'es');
            $html2pdf->writeHTML($html);
            $html2pdf->output('CotizacionesPublicidad_' . date('Ymd_His') . '.pdf', 'D');
            exit;
        } catch (\Throwable $ex) {
            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Error al generar el PDF: ' . $ex->getMessage()]);
            exit;
        }
    }

    /**
     * Excel de la vista agrupada: una fila por cliente, por cotización (datos de su última
     * versión) y por versión, con la columna «Tipo» para filtrar en Excel. El TOTAL suma
     * solo la última versión de cada cotización, igual que la pantalla.
     */
    private function exportExcelAgrupado(): void
    {
        $clientes = $this->arbolExportacion();
        $headers  = ['Tipo', 'Número', 'Fecha', 'Cliente', 'RUC/CI', 'Contacto', 'Proyecto', 'Vendedor', 'Presupuesto', 'Comisión %', 'Total', 'Estado', 'Observaciones'];
        $formatos = array_fill_keys([9, 10, 11], '#,##0.00');
        $fecha    = fn(array $r) => !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '';
        $fila     = fn(string $tipo, string $numero, array $r) => [
            $tipo, $numero, $fecha($r), $r['cliente_nombre'] ?? '', $r['cliente_ruc'] ?? '',
            $r['contacto'] ?? '', $r['proyecto'] ?? '', $r['vendedor_nombre'] ?? '',
            round((float) ($r['presupuesto'] ?? 0), 2), round((float) ($r['comision'] ?? 0), 2),
            round((float) ($r['importe_total'] ?? 0), 2), ucfirst((string) ($r['estado'] ?? '')), $r['observaciones'] ?? '',
        ];

        $data  = [];
        $suma  = 0.0;
        $nCots = 0;
        foreach ($clientes as $c) {
            $nc = count($c['cotizaciones']);
            $data[] = ['Cliente', $nc . ' ' . ($nc === 1 ? 'cotización' : 'cotizaciones'), '', $c['nombre'], $c['identificacion'], '', '', '', '', '', $c['total'], '', ''];
            $suma  += (float) $c['total'];
            $nCots += $nc;
            foreach ($c['cotizaciones'] as $cot) {
                $nv  = (int) $cot['num_versiones'];
                $row = $fila('Cotización', self::numeroCotizacion($cot['ultima'], false) . ' (' . $nv . ' ' . ($nv === 1 ? 'versión' : 'versiones') . ')', $cot['ultima']);
                $row[11] .= ' (V' . (int) $cot['ultima']['version'] . ')';
                $data[] = $row;
                foreach ($cot['versiones'] as $v) {
                    $data[] = $fila('Versión', '    ' . self::numeroCotizacion($v), $v);
                }
            }
        }
        $filaTotal = null;
        if ($clientes) {
            $filaTotal = array_fill(0, count($headers), '');
            $filaTotal[10] = round($suma, 2);
            \App\Services\ReportService::etiquetaTotal($filaTotal, $formatos, 'TOTAL (' . count($clientes) . ' clientes, ' . $nCots . ' cotizaciones; última versión)');
        }
        (new \App\Services\ReportService())->exportToExcelConTotal(
            'CotizacionesPublicidad_por_cliente',
            $headers,
            $data,
            $filaTotal,
            'Cotizaciones por cliente',
            trim($this->nombreEmpresaActual() . ' — Cotizaciones de Publicidad por cliente', ' —'),
            [],
            $formatos
        );
    }

    /** PDF de la vista agrupada (Html2Pdf, horizontal): cliente → cotización → versiones. */
    private function exportPdfAgrupado(): void
    {
        $clientes = $this->arbolExportacion();
        $e  = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $fe = fn(array $r) => !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '';
        // Anchos en cada <td> (Html2Pdf no los hereda del <th>).
        $w = ['num' => 14, 'fec' => 8, 'pro' => 20, 'eje' => 13, 'pre' => 10, 'com' => 7, 'tot' => 10, 'est' => 18];
        $td = fn(string $k, string $v, string $extra = '') => '<td style="width:' . $w[$k] . '%;' . $extra . '">' . $v . '</td>';

        $html = '<style>
            table { width:100%; border-collapse:collapse; font-family:Arial, sans-serif; font-size:7.5pt; }
            th { background:#f2f2f2; border:1px solid #ccc; padding:3px; text-align:left; }
            td { border:1px solid #ccc; padding:3px; }
            .header { text-align:center; margin-bottom:10px; width:100%; }
            h1 { margin:0; font-size:13pt; color:#333; }
            h2 { margin:3px 0 0 0; color:#666; font-size:9pt; text-transform:uppercase; }
        </style>
        <page backtop="8mm" backbottom="8mm" backleft="8mm" backright="8mm">
        <div class="header"><h1>' . $e($this->nombreEmpresaActual()) . '</h1><h2>Cotizaciones de Publicidad por cliente</h2></div>
        <table><thead><tr>
            <th style="width:14%">Número</th><th style="width:8%">Fecha</th><th style="width:20%">Proyecto</th>
            <th style="width:13%">Ejecutivo</th><th style="width:10%; text-align:right">Presupuesto</th>
            <th style="width:7%; text-align:right">Comisión %</th><th style="width:10%; text-align:right">Total</th><th style="width:18%">Estado</th>
        </tr></thead><tbody>';

        $suma = 0.0;
        $nCots = 0;
        foreach ($clientes as $c) {
            $nc = count($c['cotizaciones']);
            $suma += (float) $c['total'];
            $nCots += $nc;
            $html .= '<tr><td colspan="6" style="width:72%; background:#e9ecef;"><b>' . $e($c['nombre']) . '</b>'
                . ($c['identificacion'] !== '' ? ' &nbsp;' . $e($c['identificacion']) : '')
                . ' &nbsp;(' . $nc . ' ' . ($nc === 1 ? 'cotización' : 'cotizaciones') . ')</td>'
                . $td('tot', '<b>' . number_format((float) $c['total'], 2) . '</b>', 'text-align:right; background:#e9ecef;')
                . $td('est', '', 'background:#e9ecef;') . '</tr>';
            foreach ($c['cotizaciones'] as $cot) {
                $u  = $cot['ultima'];
                $nv = (int) $cot['num_versiones'];
                $bg = 'background:#f5f8ff;';
                $html .= '<tr>'
                    . $td('num', '&nbsp;&nbsp;<b>' . $e(self::numeroCotizacion($u, false)) . '</b> (' . $nv . ' ' . ($nv === 1 ? 'versión' : 'versiones') . ')', $bg)
                    . $td('fec', $fe($u), $bg)
                    . $td('pro', $e($u['proyecto'] ?? ''), $bg)
                    . $td('eje', $e($u['vendedor_nombre'] ?? ''), $bg)
                    . $td('pre', number_format((float) ($u['presupuesto'] ?? 0), 2), 'text-align:right;' . $bg)
                    . $td('com', number_format((float) ($u['comision'] ?? 0), 2), 'text-align:right;' . $bg)
                    . $td('tot', '<b>' . number_format((float) ($u['importe_total'] ?? 0), 2) . '</b>', 'text-align:right;' . $bg)
                    . $td('est', $e(ucfirst((string) ($u['estado'] ?? ''))) . ' (última V' . (int) $u['version'] . ')', $bg)
                    . '</tr>';
                foreach ($cot['versiones'] as $v) {
                    $html .= '<tr style="color:#555;">'
                        . $td('num', '&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;' . $e(self::numeroCotizacion($v)))
                        . $td('fec', $fe($v))
                        . $td('pro', $e($v['proyecto'] ?? ''))
                        . $td('eje', $e($v['vendedor_nombre'] ?? ''))
                        . $td('pre', number_format((float) ($v['presupuesto'] ?? 0), 2), 'text-align:right;')
                        . $td('com', number_format((float) ($v['comision'] ?? 0), 2), 'text-align:right;')
                        . $td('tot', number_format((float) ($v['importe_total'] ?? 0), 2), 'text-align:right;')
                        . $td('est', $e(ucfirst((string) ($v['estado'] ?? ''))))
                        . '</tr>';
                }
            }
        }
        if (!$clientes) {
            $html .= '<tr><td colspan="8" style="width:100%; text-align:center;">No se encontraron cotizaciones.</td></tr>';
        }
        $html .= '<tr><td colspan="6" style="width:72%; text-align:right;"><b>TOTAL (' . count($clientes) . ' clientes, ' . $nCots . ' cotizaciones; última versión de cada una)</b></td>'
            . $td('tot', '<b>' . number_format($suma, 2) . '</b>', 'text-align:right;') . $td('est', '') . '</tr>';
        $html .= '</tbody></table></page>';

        $html2pdf = new \Spipu\Html2Pdf\Html2Pdf('L', 'A4', 'es');
        $html2pdf->writeHTML($html);
        $html2pdf->output('CotizacionesPublicidad_por_cliente_' . date('Ymd_His') . '.pdf', 'D');
    }

    public function exportarPdfAjax(): void
    {
        $this->requireLeer();
        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $cabecera = $this->repository->getPorId($id);
        if (!$cabecera || (int) $cabecera['id_empresa'] !== $idEmpresa) {
            http_response_code(404);
            echo 'Cotización no encontrada.';
            exit;
        }

        $detalles = $this->repository->getDetalles($id);

        $empresaModel = new Empresa();
        $empresa      = $empresaModel->getPorId($idEmpresa) ?? [];
        $estabs       = $empresaModel->getEstablecimientos($idEmpresa);
        if (!empty($estabs[0]['logo_ruta'])) {
            $empresa['logo_ruta'] = $estabs[0]['logo_ruta'];
        }

        try {
            $renderer  = new \App\Services\PlantillasPdfRendererService();
            $plantilla = $renderer->getPlantillaActiva($idEmpresa, 'cotizacion_publicidad');

            if ($plantilla) {
                $renderer->generar($plantilla, $cabecera, $detalles, [], [], $empresa);
            } else {
                $this->renderPdfBasico($cabecera, $detalles, $empresa);
            }
        } catch (\Throwable $e) {
            $this->renderPdfBasico($cabecera, $detalles, $empresa);
        }
        exit;
    }

    public function enviarCorreoAjax(): void
    {
        $this->requireLeer();
        // Soltar el candado de la sesión antes de armar y enviar el correo: si no, las demás
        // peticiones del usuario hacen fila hasta que termine.
        session_write_close();
        header('Content-Type: application/json');
        $id        = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        if (!$id) {
            echo json_encode(['ok' => false, 'mensaje' => 'ID requerido.']);
            exit;
        }

        try {
            $cabecera = $this->repository->getPorId($id);
            if (!$cabecera || (int) $cabecera['id_empresa'] !== $idEmpresa) {
                throw new \RuntimeException('Cotización no encontrada.');
            }
            $detalles = $this->repository->getDetalles($id);

            $empresaModel = new Empresa();
            $empresa      = $empresaModel->getPorId($idEmpresa) ?? [];
            $estabs       = $empresaModel->getEstablecimientos($idEmpresa);
            if (!empty($estabs[0]['logo_ruta'])) {
                $empresa['logo_ruta'] = $estabs[0]['logo_ruta'];
            }

            $numero    = str_pad((string) $cabecera['numero'], 3, '0', STR_PAD_LEFT) . '-' . date('Y', strtotime($cabecera['fecha_emision'])) . ' V' . $cabecera['version'];
            $pdfString = $this->generarPdfString($cabecera, $detalles, $idEmpresa, $empresa);

            $correosDestino = trim($_POST['correos'] ?? '');
            if ($correosDestino === '') {
                $correosDestino = (string) ($cabecera['cliente_email'] ?? '');
            }
            if ($correosDestino === '') {
                echo json_encode(['ok' => false, 'mensaje' => 'El cliente no tiene correo registrado. Ingrese uno manualmente.']);
                exit;
            }

            $clienteNombre = (string) ($cabecera['cliente_nombre'] ?? 'Cliente');
            $empresaNombre = (string) ($empresa['nombre'] ?? '');
            $asunto = 'Cotización de Publicidad ' . $numero . ($empresaNombre !== '' ? ' — ' . $empresaNombre : '');
            $cuerpo = "<div style='font-family:Arial,sans-serif;line-height:1.5;'>"
                . "<p>Estimad@ " . htmlspecialchars($clienteNombre) . ",</p>"
                . "<p>Adjunto encontrará la cotización de publicidad <strong>" . htmlspecialchars($numero) . "</strong>"
                . (!empty($cabecera['proyecto']) ? ' del proyecto <strong>' . htmlspecialchars($cabecera['proyecto']) . '</strong>' : '') . ".</p>"
                . "<p>Saludos cordiales,<br>" . htmlspecialchars($empresaNombre) . "</p></div>";

            $emailSvc = new \App\Services\EnvioDocumentosSRIService();
            $enviado  = $emailSvc->enviarPdfSimple(
                $idEmpresa,
                $correosDestino,
                $clienteNombre,
                $asunto,
                $cuerpo,
                $pdfString,
                'CotizacionPublicidad_' . str_replace([' ', '/'], '_', $numero),
                $empresaNombre
            );

            echo json_encode($enviado
                ? ['ok' => true, 'mensaje' => 'Correo enviado correctamente.']
                : ['ok' => false, 'mensaje' => 'No se pudo enviar el correo. Verifica la configuración de correo o el destinatario.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => 'Error al enviar correo: ' . $e->getMessage()]);
        }
        exit;
    }

    private function cargarTodosPuntos(int $idEmpresa): array
    {
        return (new \App\repositories\SecuencialRepository())->getPuntosEmisionSerie($idEmpresa);
    }

    /** Clase y etiqueta del badge de estado (misma pinta en la lista y en la vista agrupada). */
    private static function badgeEstado(string $estado): string
    {
        $clase = match ($estado) {
            'aprobada'   => 'bg-success bg-opacity-10 text-success border border-success border-opacity-25',
            'anulada'    => 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25',
            'convertida' => 'bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25',
            'rechazada'  => 'bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25',
            default      => 'bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25',
        };
        $etiqueta = match ($estado) {
            'borrador'   => 'Borrador',
            'aprobada'   => 'Aprobada',
            'rechazada'  => 'Rechazada',
            'convertida' => 'Convertida',
            'anulada'    => 'Anulada',
            default      => ucfirst($estado),
        };
        return '<span class="badge ' . $clase . '">' . htmlspecialchars($etiqueta) . '</span>';
    }

    /**
     * Vista agrupada (carpetas): fila de cliente → fila de cada cotización (datos de su
     * última versión y cuántas versiones tiene) → filas de sus versiones (las de siempre,
     * se abren con CP.verDetalle). Cliente y cotización se abren/cierran con
     * CP_toggleGrupo() (index.php). Con $abiertas todas las carpetas salen desplegadas.
     */
    private function renderAgrupadoHtml(array $clientes, bool $abiertas): string
    {
        if ($clientes === []) {
            return $this->renderFilasHtml([]);
        }
        $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $oculta  = $abiertas ? '' : ' d-none';
        $abierta = $abiertas ? ' abierto' : '';
        $out = '';

        foreach ($clientes as $c) {
            $keyCli = 'c' . (int) $c['id'];
            $nCot   = count($c['cotizaciones']);
            $out .= '<tr class="cotpub-grupo cotpub-cli' . $abierta . '" data-key="' . $keyCli . '" data-anulado="0" role="button" tabindex="0" onclick="CP_toggleGrupo(this)">'
                . '<td colspan="11" class="ps-2 py-2">'
                . '<div class="d-flex align-items-center gap-2">'
                . '<i class="bi bi-chevron-right cotpub-chev"></i>'
                . '<i class="bi bi-folder-fill text-warning cotpub-fold-cerrada"></i><i class="bi bi-folder2-open text-warning cotpub-fold-abierta"></i>'
                . '<span class="fw-semibold">' . $h($c['nombre']) . '</span>'
                . ($c['identificacion'] !== '' ? '<small class="text-muted">' . $h($c['identificacion']) . '</small>' : '')
                . '<span class="badge rounded-pill bg-secondary bg-opacity-10 text-secondary border">' . $nCot . ' ' . ($nCot === 1 ? 'cotización' : 'cotizaciones') . '</span>'
                . '<span class="ms-auto pe-3 fw-semibold" title="Suma de la última versión de cada cotización">$' . number_format((float) $c['total'], 2) . '</span>'
                . '</div></td></tr>';

            foreach ($c['cotizaciones'] as $cot) {
                $u      = $cot['ultima'];
                $keyCot = 'k' . preg_replace('/[^0-9-]/', '', (string) $cot['clave']);
                $nVer   = (int) $cot['num_versiones'];
                $out .= '<tr class="cotpub-grupo cotpub-cot' . $oculta . $abierta . '" data-key="' . $keyCot . '" data-padre="' . $keyCli . '" role="button" tabindex="0" onclick="CP_toggleGrupo(this)">'
                    . '<td class="cotpub-pad-cot fw-medium text-nowrap" data-col="numero">'
                    . '<i class="bi bi-chevron-right cotpub-chev me-1"></i>'
                    . '<i class="bi bi-folder-fill text-primary text-opacity-50 cotpub-fold-cerrada me-1"></i><i class="bi bi-folder2-open text-primary cotpub-fold-abierta me-1"></i>'
                    . '<code class="text-dark">' . $h(self::numeroCotizacion($u, false)) . '</code> '
                    . '<span class="badge rounded-pill bg-light text-secondary border" title="Última: V' . (int) $u['version'] . '">' . $nVer . ' ' . ($nVer === 1 ? 'versión' : 'versiones') . '</span>'
                    . '</td>'
                    . '<td data-col="fecha_emision">' . (!empty($u['fecha_emision']) ? date('d-m-Y', strtotime($u['fecha_emision'])) : '-') . '</td>'
                    . '<td data-col="cliente_nombre"></td>'
                    . '<td data-col="contacto">' . $h($u['contacto'] ?? '') . '</td>'
                    . '<td class="text-truncate" style="max-width:180px;" data-col="proyecto">' . $h($u['proyecto'] ?? '') . '</td>'
                    . '<td data-col="vendedor_nombre">' . $h($u['vendedor_nombre'] ?? '') . '</td>'
                    . '<td class="text-end" data-col="presupuesto">$' . number_format((float) ($u['presupuesto'] ?? 0), 2) . '</td>'
                    . '<td class="text-end" data-col="comision">' . number_format((float) ($u['comision'] ?? 0), 2) . '%</td>'
                    . '<td class="text-end fw-semibold" data-col="importe_total">$' . number_format((float) ($u['importe_total'] ?? 0), 2) . '</td>'
                    . '<td class="text-center" data-col="estado">' . self::badgeEstado((string) ($u['estado'] ?? 'borrador')) . '</td>'
                    . '<td class="text-truncate text-muted small pe-3" style="max-width:180px;" data-col="observaciones">' . $h(mb_substr((string) ($u['observaciones'] ?? ''), 0, 60)) . '</td>'
                    . '</tr>';

                foreach ($cot['versiones'] as $v) {
                    $out .= $this->renderFilaHtml($v, 'cotpub-ver' . $oculta, 'data-padre="' . $keyCot . '"', 'cotpub-pad-ver');
                }
            }
        }
        return $out;
    }

    /** Filas del listado (carga inicial y searchAjax), o la fila de «sin resultados». */
    private function renderFilasHtml(array $rows): string
    {
        if ($rows === []) {
            return '<tr><td colspan="11" class="text-center py-5 text-muted"><i class="bi bi-megaphone fs-3 d-block mb-2"></i>No se encontraron cotizaciones.</td></tr>';
        }
        return implode('', array_map(fn(array $r) => $this->renderFilaHtml($r), $rows));
    }

    /**
     * Fila de una versión. En la vista agrupada va bajo su cotización: $extraTr agrega
     * clases/atributos al <tr> (data-padre, d-none) y $padNumero la sangría del Número.
     */
    private function renderFilaHtml(array $r, string $claseTr = '', string $attrsTr = '', string $padNumero = 'ps-3'): string
    {
        $rowData = htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8');
        $numero  = htmlspecialchars(str_pad((string) $r['numero'], 3, '0', STR_PAD_LEFT) . '-' . date('Y', strtotime($r['fecha_emision'])) . ' V' . $r['version']);
        $fecha   = !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '-';
        $estado  = $r['estado'] ?? 'borrador';

        $estadoClass = match ($estado) {
            'aprobada'   => 'bg-success bg-opacity-10 text-success border border-success border-opacity-25',
            'anulada'    => 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25',
            'convertida' => 'bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25',
            'rechazada'  => 'bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25',
            default      => 'bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25',
        };
        $estadoLabel = match ($estado) {
            'borrador'   => 'Borrador',
            'aprobada'   => 'Aprobada',
            'rechazada'  => 'Rechazada',
            'convertida' => 'Convertida',
            'anulada'    => 'Anulada',
            default      => ucfirst($estado),
        };

        $cliente   = htmlspecialchars($r['cliente_nombre'] ?? '-');
        $contacto  = htmlspecialchars($r['contacto'] ?? '-');
        $proyecto  = htmlspecialchars($r['proyecto'] ?? '-');
        $vendedor  = htmlspecialchars($r['vendedor_nombre'] ?? '-');
        $presup    = number_format((float) ($r['presupuesto'] ?? 0), 2);
        $comision  = number_format((float) ($r['comision'] ?? 0), 2);
        $total     = number_format((float) ($r['importe_total'] ?? 0), 2);
        $obs       = htmlspecialchars(mb_substr($r['observaciones'] ?? '', 0, 60));
        $id        = (int) $r['id'];

        return "
        <tr class=\"cotpub-row {$claseTr}\" role=\"button\" tabindex=\"0\" data-id=\"{$id}\" {$attrsTr}
            data-row=\"{$rowData}\" onclick=\"CP.verDetalle({$id})\">
            <td class=\"{$padNumero} fw-medium\" data-col=\"numero\"><code class=\"text-secondary\">{$numero}</code></td>
            <td data-col=\"fecha_emision\">{$fecha}</td>
            <td class=\"text-truncate\" style=\"max-width:200px;\" data-col=\"cliente_nombre\">{$cliente}</td>
            <td data-col=\"contacto\">{$contacto}</td>
            <td class=\"text-truncate\" style=\"max-width:180px;\" data-col=\"proyecto\">{$proyecto}</td>
            <td data-col=\"vendedor_nombre\">{$vendedor}</td>
            <td class=\"text-end\" data-col=\"presupuesto\">\${$presup}</td>
            <td class=\"text-end\" data-col=\"comision\">{$comision}%</td>
            <td class=\"text-end fw-semibold\" data-col=\"importe_total\">\${$total}</td>
            <td class=\"text-center\" data-col=\"estado\">
                <span class=\"badge {$estadoClass}\">{$estadoLabel}</span>
            </td>
            <td class=\"text-truncate text-muted small pe-3\" style=\"max-width:180px;\" data-col=\"observaciones\">{$obs}</td>
        </tr>";
    }

    /**
     * PDF de respaldo (sin plantilla configurada en /config/plantillas-pdf) generado
     * con TCPDF, forzando la descarga del archivo (Output ..., 'D').
     */
    private function renderPdfBasico(array $cabecera, array $detalles, array $empresa = [], string $outputDest = 'D')
    {
        $numero = str_pad((string) $cabecera['numero'], 3, '0', STR_PAD_LEFT) . '-' . date('Y', strtotime($cabecera['fecha_emision'])) . ' V' . $cabecera['version'];

        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Sistema');
        $pdf->SetAuthor($empresa['nombre'] ?? '');
        $pdf->SetTitle('Cotización de Publicidad ' . $numero);
        $pdf->SetMargins(12, 10, 12);
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->AddPage();

        $w = 186; // ancho útil (210 - 12 - 12)

        // ── Encabezado: empresa + título ──
        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->Cell($w, 6, strtoupper((string) ($empresa['nombre'] ?? '')), 0, 1, 'L');
        $pdf->SetFont('helvetica', '', 8);
        $lineas = array_filter([
            !empty($empresa['ruc']) ? 'RUC: ' . $empresa['ruc'] : '',
            (string) ($empresa['direccion_matriz'] ?? $empresa['direccion'] ?? ''),
            !empty($empresa['telefono']) ? 'Tel: ' . $empresa['telefono'] : '',
        ]);
        foreach ($lineas as $ln) {
            $pdf->Cell($w, 4, $ln, 0, 1, 'L');
        }
        $pdf->Ln(2);
        $pdf->SetFont('helvetica', 'B', 13);
        $pdf->Cell($w, 7, 'COTIZACIÓN DE PUBLICIDAD', 0, 1, 'C');
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetTextColor(180, 0, 0);
        $pdf->Cell($w, 6, $numero, 0, 1, 'C');
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Ln(2);

        // ── Datos del cliente ──
        $pdf->SetFont('helvetica', '', 9);
        $pdf->Cell(25, 5, 'Cliente:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->Cell($w - 25, 5, ($cabecera['cliente_nombre'] ?? '') . ' — ' . ($cabecera['cliente_ruc'] ?? ''), 0, 1, 'L');
        $pdf->SetFont('helvetica', '', 9);
        $pdf->Cell(25, 5, 'Proyecto:', 0, 0, 'L');
        $pdf->Cell(($w - 25) / 2, 5, (string) ($cabecera['proyecto'] ?? '-'), 0, 0, 'L');
        $pdf->Cell(25, 5, 'Contacto:', 0, 0, 'L');
        $pdf->Cell(($w - 25) / 2 - 25, 5, (string) ($cabecera['contacto'] ?? '-'), 0, 1, 'L');
        $pdf->Cell(25, 5, 'Fecha:', 0, 0, 'L');
        $pdf->Cell($w - 25, 5, date('d-m-Y', strtotime($cabecera['fecha_emision'] ?? 'now')), 0, 1, 'L');
        $pdf->Ln(2);

        // ── Tabla de detalle ──
        $colCat = 28; $colDesc = 66; $colCiu = 16; $colDia = 14; $colCant = 14; $colPrec = 22; $colSub = $w - $colCat - $colDesc - $colCiu - $colDia - $colCant - $colPrec;

        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->SetFillColor(240, 240, 240);
        $pdf->Cell($colCat, 6, 'Categoría', 1, 0, 'C', true);
        $pdf->Cell($colDesc, 6, 'Descripción', 1, 0, 'C', true);
        $pdf->Cell($colCiu, 6, 'Ciudades', 1, 0, 'C', true);
        $pdf->Cell($colDia, 6, 'Días', 1, 0, 'C', true);
        $pdf->Cell($colCant, 6, 'Cant.', 1, 0, 'C', true);
        $pdf->Cell($colPrec, 6, 'P.Unit.', 1, 0, 'C', true);
        $pdf->Cell($colSub, 6, 'Subtotal', 1, 1, 'C', true);

        $pdf->SetFont('helvetica', '', 8);
        foreach ($detalles as $d) {
            $pdf->Cell($colCat, 6, (string) ($d['categoria_nombre'] ?? '-'), 1, 0, 'L');
            $pdf->Cell($colDesc, 6, (string) $d['descripcion'], 1, 0, 'L');
            $pdf->Cell($colCiu, 6, (string) (int) $d['ciudades'], 1, 0, 'C');
            $pdf->Cell($colDia, 6, (string) (int) $d['dias'], 1, 0, 'C');
            $pdf->Cell($colCant, 6, number_format((float) $d['cantidad'], 2), 1, 0, 'R');
            $pdf->Cell($colPrec, 6, number_format((float) $d['precio_unitario'], 2), 1, 0, 'R');
            $pdf->Cell($colSub, 6, number_format((float) $d['precio_total_sin_impuesto'], 2), 1, 1, 'R');
        }
        $pdf->Ln(3);

        // ── Totales ──
        $labelW = $w - 40;
        $pdf->SetFont('helvetica', '', 9);
        $pdf->Cell($labelW, 5, 'Subtotal', 0, 0, 'R');
        $pdf->Cell(40, 5, '$' . number_format((float) ($cabecera['total_sin_impuestos'] ?? 0), 2), 0, 1, 'R');
        $pdf->Cell($labelW, 5, 'Comisión de agencia (' . number_format((float) ($cabecera['comision'] ?? 0), 2) . '%)', 0, 0, 'R');
        $pdf->Cell(40, 5, '$' . number_format((float) ($cabecera['total_comision'] ?? 0), 2), 0, 1, 'R');
        $pdf->Cell($labelW, 5, 'IVA', 0, 0, 'R');
        $pdf->Cell(40, 5, '$' . number_format((float) ($cabecera['total_iva'] ?? 0), 2), 0, 1, 'R');
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell($labelW, 6, 'TOTAL', 0, 0, 'R');
        $pdf->Cell(40, 6, '$' . number_format((float) ($cabecera['importe_total'] ?? 0), 2), 0, 1, 'R');

        if (!empty($cabecera['observaciones'])) {
            $pdf->Ln(3);
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->Cell($w, 5, 'Observaciones:', 0, 1, 'L');
            $pdf->SetFont('helvetica', '', 8);
            $pdf->MultiCell($w, 4, (string) $cabecera['observaciones'], 0, 'L');
        }

        $nombreArchivo = 'CotizacionPublicidad_' . str_replace([' ', '/'], '_', $numero) . '.pdf';
        return $pdf->Output($nombreArchivo, $outputDest);
    }

    /**
     * Genera el PDF de la cotización como string en memoria (para adjuntar por
     * correo), reutilizando la plantilla activa si existe, o el PDF básico.
     */
    private function generarPdfString(array $cabecera, array $detalles, int $idEmpresa, array $empresa): string
    {
        try {
            $renderer  = new \App\Services\PlantillasPdfRendererService();
            $plantilla = $renderer->getPlantillaActiva($idEmpresa, 'cotizacion_publicidad');
            if ($plantilla) {
                return (string) $renderer->generar($plantilla, $cabecera, $detalles, [], [], $empresa, 'S');
            }
        } catch (\Throwable $e) {
            // Cae al PDF básico
        }
        return (string) $this->renderPdfBasico($cabecera, $detalles, $empresa, 'S');
    }
}
