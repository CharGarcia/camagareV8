<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\core\Controller;
use App\models\modulos\FacturaVenta;
use App\Services\modulos\FacturaVentaService;
use App\repositories\modulos\FacturaVentaRepository;
use App\repositories\modulos\InventarioRepository;
use App\models\Empresa;
use App\Traits\BloqueoEdicionTrait;

class FacturaVentaController extends BaseModuloController
{
    use BloqueoEdicionTrait;

    /** Tabla protegida por el bloqueo de edición (solo aplica mientras la factura es borrador). */
    private const TABLA_BLOQUEO = 'ventas_cabecera';

    /** Junto al estado de pago: cobrada con un cheque posfechado que el banco aún no cobró. */
    public const ICONO_CHEQUE_POSFECHADO = ' <i class="bi bi-calendar2-week text-warning ms-1" '
        . 'title="Cobrada con un cheque posfechado que el banco aún no ha cobrado"></i>';

    private $service;
    private $repository;

    /** Toma/renueva/libera el uso exclusivo de una factura en borrador. */
    public function bloquearAjax(): void {
        $this->requireLeer();
        $this->tomarBloqueoAjax(self::TABLA_BLOQUEO);
    }

    public function renovarBloqueoAjax(): void {
        $this->requireLeer();
        $this->renovarBloqueoAjaxTrait(self::TABLA_BLOQUEO);
    }

    public function liberarBloqueoAjax(): void {
        $this->requireLeer();
        $this->liberarBloqueoAjaxTrait(self::TABLA_BLOQUEO);
    }

    protected function getRutaModulo(): string
    {
        return 'modulos/factura-venta';
    }

    public function __construct()
    {
        parent::__construct();
        $this->repository = new FacturaVentaRepository();
        $rules            = new \App\Rules\modulos\FacturaVentaRules();
        $logService       = new \App\Services\LogSistemaService();
        $this->service    = new FacturaVentaService($this->repository, $rules, $logService);
    }

    public function index(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista($this->getRutaModulo());
        $buscar   = trim($_GET['b'] ?? $_POST['b'] ?? $_GET['buscar'] ?? $_POST['buscar'] ?? '');
        $buscar   = $this->filtroDesdeAviso($buscar); // clic en un aviso del navbar (borrador / novedad SRI)
        $page     = max(1, (int) ($_GET['page'] ?? $_POST['page'] ?? 1));
        // Orden múltiple (Shift+clic): la vista lo manda como `orden=col:DIR,col:DIR`.
        $orden    = \App\Helpers\OrdenListado::leer($prefsVista, 'fecha_emision', 'DESC');
        $ordenCol = \App\Helpers\OrdenListado::primeraCol($orden, 'fecha_emision');
        $ordenDir = \App\Helpers\OrdenListado::primeraDir($orden, 'DESC');
        $perPage  = \App\Helpers\PreferenciasHelper::porPagina($prefsVista); // selector junto al paginador

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        $result = $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden, (int) ($_SESSION['nivel'] ?? 1) === 3);
        $totalPages = (int) ceil($result['total'] / $perPage);

        // Cargar datos maestros para el modal de nueva factura
        $empresaModel = new \App\models\Empresa();
        $empresaData  = $empresaModel->getPorId($idEmpresa);

        $establecimientos = $empresaModel->getEstablecimientos($idEmpresa);
        $puntos = [];
        if (!empty($establecimientos)) {
            // Solo se ofrecen como Serie los puntos de emisión que ya tienen configurado
            // el secuencial para "Facturas de venta" (Empresa → Secuenciales); un punto
            // dedicado a "Facturas de reembolso" comparte el mismo codDoc SRI y no puede
            // usarse aquí (ver FacturaReembolsoController::index(), mismo patrón).
            $secRepo = new \App\repositories\SecuencialRepository();
            foreach ($empresaModel->getPuntosEmision((int) $establecimientos[0]['id']) as $p) {
                $config = $secRepo->getConfigSecuencial((int) $p['id'], 'Facturas de venta');
                if (empty($config['id'])) {
                    continue;
                }
                $puntos[] = $p;
            }
            // Fusionar config del establecimiento principal en $empresaData
            try {
                $estRepo   = new \App\repositories\modulos\EmpresaRepository();
                $estConfig = $estRepo->getEstablecimientoConfig((int) $establecimientos[0]['id']);
                if ($estConfig) {
                    $empresaData = array_merge($empresaData ?? [], $estConfig);
                }
            } catch (\Throwable $e) {
                // Migración pendiente �€” se usan valores por defecto
            }
        }

        $vendedorRepo = new \App\repositories\modulos\VendedorRepository();
        $vendedores = $vendedorRepo->getListado($idEmpresa, '', 1, 1000, 'nombre', 'ASC')['rows'];

        $bodegaRepo = new \App\repositories\modulos\BodegaRepository();
        $bodegas = $bodegaRepo->getBodegasPermitidas((int)$_SESSION['id_usuario'], $idEmpresa, (int)$_SESSION['nivel']);

        $total = $result['total'];
        // Series REALMENTE usadas en facturas guardadas, para el filtro "Serie"
        // del buscador — a diferencia de $puntos (solo sirve para elegir la
        // serie de una factura NUEVA), esto incluye series de cualquier
        // establecimiento y aunque el punto ya no tenga secuencial configurado.
        $seriesFiltro     = $this->repository->getSeriesDistintas($idEmpresa);
        $vendedoresFiltro = $this->repository->getVendedoresConVentas($idEmpresa);
        $usuariosFiltro   = $this->repository->getUsuariosConVentas($idEmpresa);
        $permNC = $this->permisosModuloPorRuta('modulos/notas_credito');
        $permND = $this->permisosModuloPorRuta('modulos/nota_debito');
        $permGR = $this->permisosModuloPorRuta('modulos/guias_remision');
        $permClientes  = $this->permisosModuloPorRuta('modulos/clientes');
        $permProductos = $this->permisosModuloPorRuta('modulos/productos');
        $permRecibo    = $this->permisosModuloPorRuta('modulos/recibo-venta');

        // Igual que en NotaDebitoController::index(): solo se ofrecen como Serie
        // de la ND los puntos de emisión con el secuencial de "Nota de débito"
        // ya configurado (Empresa → Secuenciales).
        $secRepo = new \App\repositories\SecuencialRepository();
        $puntosND = [];
        foreach ($puntos as $p) {
            $config = $secRepo->getConfigSecuencial((int) $p['id'], 'Nota de débito');
            if (!empty($config['id'])) {
                $puntosND[] = $p;
            }
        }

        $this->viewWithLayout('layouts.main', 'modulos/factura_venta/index', [
            // Ancho del papel de la tirilla (Configuración Restaurante): lo lee
            // el partial de estilos para ajustar el tamaño de letra.
            'anchoTirilla' => (new \App\Services\modulos\ConfiguracionRestauranteService())
                ->getAnchoTirilla((int) $_SESSION['id_empresa']),
            'titulo'      => 'Facturas de Venta',
            'perm'        => $perm,
            'permNC'      => $permNC,
            'permND'      => $permND,
            'puntosND'    => $puntosND,
            'permGR'      => $permGR,
            'seriesFiltro' => $seriesFiltro,
            'vendedoresFiltro' => $vendedoresFiltro,
            'usuariosFiltro'   => $usuariosFiltro,
            'permClientes'  => $permClientes,
            'permProductos' => $permProductos,
            'permRecibo'    => $permRecibo,
            'rows'        => $result['rows'],
            'total'       => $total,
            'page'        => $page,
            'totalPages'  => $totalPages,
            'perPage'     => $perPage,
            'from'        => $total > 0 ? (($page - 1) * $perPage) + 1 : 0,
            'to'          => $total > 0 ? min($page * $perPage, $total) : 0,
            'buscar'      => $buscar,
            'ordenCol'    => $ordenCol,
            'ordenDir'    => $ordenDir,
            'ordenJson'   => \App\Helpers\OrdenListado::aJson($orden),
            'ordenParam'  => \App\Helpers\OrdenListado::aCadena($orden),
            'vistaConfig' => $prefsVista,
            'base'        => BASE_URL,
            'rutaModulo'  => $this->getRutaModulo(),
            'empresa'     => $empresaData,
            'formasPago'  => $this->repository->getFormasPago(),
            'tarifasIva'  => $this->repository->getTarifasIva(),
            'unidades'    => $this->repository->getUnidadesMedida($idEmpresa),
            'bodegas'     => $bodegas,
            'vendedores'  => $vendedores,
            'puntos'      => $puntos,
            'fullWidth'   => true,
        ]);
    }

    /**
     * Pestaña "Detalles" del modal de filtros: búsqueda libre dentro de las facturas
     * (productos vendidos, formas de pago e información adicional). Devuelve cada
     * coincidencia y la factura a la que pertenece.
     */
    public function buscarDetallesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        // Suelta el candado de la sesión: nada de aquí en adelante escribe $_SESSION.
        $this->liberarSesion();

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $q         = trim($_GET['q'] ?? '');
        if (mb_strlen($q) < 2) {
            echo json_encode(['rows' => []]);
            return;
        }

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        $origenes = ['PRODUCTO' => 'Producto', 'PAGO' => 'Forma de pago', 'ADICIONAL' => 'Info. adicional'];
        $rows = [];
        foreach ($this->repository->buscarEnDetalles($idEmpresa, $q, $idUsuarioFiltro, 50) as $r) {
            $rows[] = [
                'origen'      => $origenes[$r['origen']] ?? $r['origen'],
                'tipo'        => $r['tipo'] ?? '',
                'descripcion' => $r['descripcion'] ?? '',
                'extra'       => $r['extra'] ?? '',
                'cantidad'    => $r['cantidad'] !== null ? rtrim(rtrim(number_format((float) $r['cantidad'], 4, '.', ''), '0'), '.') : '',
                'monto'       => $r['monto'] !== null ? number_format((float) $r['monto'], 2) : '',
                'id_venta'    => (int) $r['id_venta'],
                'numero'      => $r['numero'] ?? '',
                'fecha'       => !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '',
                'cliente'     => $r['cliente'] ?? '',
                'estado'      => ucfirst((string) ($r['estado'] ?? '')),
            ];
        }
        echo json_encode(['rows' => $rows], JSON_UNESCAPED_UNICODE);
    }

    public function searchAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        // Suelta el candado de la sesión: nada de aquí en adelante escribe $_SESSION, y
        // mientras está tomado las demás peticiones del mismo usuario (la búsqueda
        // siguiente al seguir tecleando, el sondeo del navbar) esperan en fila.
        $this->liberarSesion();

        $idEmpresa  = (int) $_SESSION['id_empresa'];
        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista($this->getRutaModulo());
        $buscar     = trim($_GET['b'] ?? $_POST['b'] ?? '');
        $page       = max(1, (int) ($_GET['page'] ?? $_POST['page'] ?? 1));
        $orden      = \App\Helpers\OrdenListado::leer($prefsVista, 'fecha_emision', 'DESC');
        $ordenCol   = \App\Helpers\OrdenListado::primeraCol($orden, 'fecha_emision');
        $ordenDir   = \App\Helpers\OrdenListado::primeraDir($orden, 'DESC');
        $perPage    = \App\Helpers\PreferenciasHelper::porPagina($prefsVista);

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        $result     = $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden, (int) ($_SESSION['nivel'] ?? 1) === 3);
        $rows       = $result['rows'];
        $total      = $result['total'];
        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;
        $from       = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
        $to         = $total > 0 ? min($page * $perPage, $total) : 0;

        ob_start();
        if (empty($rows)) {
            echo '<tr><td colspan="16" class="text-center py-5 text-muted"><i class="bi bi-receipt fs-3 d-block mb-2"></i>No se encontraron facturas.</td></tr>';
        } else {
            foreach ($rows as $r) {
                echo $this->renderFilaHtml($r);
            }
        }
        $rowsHtml = ob_get_clean();

        ob_start();
        $prevDisabled = ($page <= 1)           ? 'disabled' : '';
        $nextDisabled = ($page >= $totalPages) ? 'disabled' : '';
        echo '<button type="button" class="btn btn-outline-secondary" ' . $prevDisabled . ' onclick="window.FV_cambiarPaginaAjax(' . ($page - 1) . ')"><i class="bi bi-chevron-left"></i></button>
              <button type="button" class="btn btn-outline-secondary" ' . $nextDisabled . ' onclick="window.FV_cambiarPaginaAjax(' . ($page + 1) . ')"><i class="bi bi-chevron-right"></i></button>';
        $paginationHtml = ob_get_clean();

        $urlBase = BASE_URL . '/' . $this->getRutaModulo();
        echo json_encode([
            'ok'         => true,
            'rows'       => $rowsHtml,
            'pagination' => $paginationHtml,
            'info'       => "$from-$to/$total",
            'total'      => $total,
            'pdf_url'    => $urlBase . '/export-pdf?b='    . urlencode($buscar) . '&orden=' . urlencode(\App\Helpers\OrdenListado::aCadena($orden)),
            'excel_url'  => $urlBase . '/export-excel?b='  . urlencode($buscar) . '&orden=' . urlencode(\App\Helpers\OrdenListado::aCadena($orden)),
        ]);
        exit;
    }

    public function getFacturaAjax(): void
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
        if (!$cabecera || (int)($cabecera['id_empresa'] ?? 0) !== $idEmpresa) {
            echo json_encode(['ok' => false, 'mensaje' => 'Factura no encontrada']);
            exit;
        }

        $detalles = $this->repository->getDetalles($id);

        // Impuestos, precios y variantes se traen EN LOTE, no línea por línea:
        // antes eran 3 consultas por cada detalle, así que una factura de 30
        // ítems hacía 90 viajes a la base y el modal tardaba en abrir.
        $prodRepo    = new \App\repositories\modulos\ProductoRepository();
        $idProductos = array_filter(array_column($detalles, 'id_producto'));

        $impuestos = $this->repository->getImpuestosPorDetalles(array_column($detalles, 'id'));
        $precios   = $prodRepo->getPreciosPorProductos($idProductos, $idEmpresa);
        $variantes = $prodRepo->getVariantesPorProductos($idProductos, $idEmpresa);

        foreach ($detalles as &$d) {
            $d['impuestos'] = $impuestos[(int) $d['id']] ?? [];
            if (!empty($d['id_producto'])) {
                $d['precios_lista'] = $precios[(int) $d['id_producto']]   ?? [];
                $d['variantes']     = $variantes[(int) $d['id_producto']] ?? [];
            }
        }
        unset($d);

        // Presentación de ítems (pestaña Facturación de la empresa: agrupar por
        // nombre/lote/NUP y etiquetas en la descripción). Solo cuando el llamador
        // lo pide: este mismo endpoint alimenta el modal de edición, Ingresos,
        // Egresos y las vistas previas, que necesitan las líneas REALES del
        // documento, no la versión agrupada para imprimir. Lo piden las tirillas,
        // para que el ticket diga lo mismo que el PDF y el XML.
        if (!empty($_GET['presentacion'])) {
            $detalles = (new \App\Services\modulos\FacturaItemsPresentacionService())
                ->prepararParaEmpresa($detalles, $idEmpresa);
        }

        echo json_encode([
            'ok'             => true,
            'cabecera'       => $cabecera,
            'detalles'       => $detalles,
            'pagos'          => $this->repository->getPagos($id),
            'info_adicional' => $this->repository->getInfoAdicional($id),
        ]);
        exit;
    }

    public function nuevo(): void
    {
        $this->requireCrear();
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $empresaModel = new \App\models\Empresa();
        $empresaData  = $empresaModel->getPorId($idEmpresa);

        // Cargar datos maestros para la vista de nueva factura
        $vendedorRepo = new \App\repositories\modulos\VendedorRepository();
        $vendedores = $vendedorRepo->getListado($idEmpresa, '', 1, 1000, 'nombre', 'ASC')['rows'];

        $bodegaRepo = new \App\repositories\modulos\BodegaRepository();
        $bodegas = $bodegaRepo->getBodegasPermitidas((int)$_SESSION['id_usuario'], $idEmpresa, (int)$_SESSION['nivel']);

        $establecimientos = $empresaModel->getEstablecimientos($idEmpresa);
        $puntos = [];
        if (!empty($establecimientos)) {
            $secRepo = new \App\repositories\SecuencialRepository();
            foreach ($empresaModel->getPuntosEmision((int) $establecimientos[0]['id']) as $p) {
                $config = $secRepo->getConfigSecuencial((int) $p['id'], 'Facturas de venta');
                if (empty($config['id'])) {
                    continue;
                }
                $puntos[] = $p;
            }
        }

        $this->viewWithLayout('layouts.main', 'modulos/factura_venta/nuevo', [
            'titulo' => 'Nueva Factura',
            'perm' => $this->getPermisos(),
            'empresa' => $empresaData,
            'formasPago' => $this->repository->getFormasPago(),
            'impuestos' => $this->repository->getImpuestosConfig(),
            'tarifasIva' => $this->repository->getTarifasIva(),
            'unidades' => $this->repository->getUnidadesMedida($idEmpresa),
            'bodegas' => $bodegas,
            'vendedores' => $vendedores,
            'puntos' => $puntos,
            'base' => BASE_URL,
            'rutaModulo' => $this->getRutaModulo(),
            'fullWidth' => true
        ]);
    }

    public function getEstablecimientosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $empresaModel = new Empresa();
        $establecimientos = $empresaModel->getEstablecimientos((int)$_SESSION['id_empresa']);

        echo json_encode(['ok' => true, 'data' => $establecimientos]);
        exit;
    }

    public function getPuntosEmisionAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEst = (int) ($_GET['id_establecimiento'] ?? 0);
        $empresaModel = new Empresa();
        $secRepo = new \App\repositories\SecuencialRepository();
        $puntos = [];
        foreach ($empresaModel->getPuntosEmision($idEst) as $p) {
            $config = $secRepo->getConfigSecuencial((int) $p['id'], 'Facturas de venta');
            if (empty($config['id'])) {
                continue;
            }
            $puntos[] = $p;
        }

        echo json_encode(['ok' => true, 'data' => $puntos]);
        exit;
    }

    public function getSecuencialAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idPunto = (int) ($_GET['id_punto_emision'] ?? 0);
        $tipo    = $_GET['tipo'] ?? 'factura'; // 'factura', 'retencion', etc.

        // Mapeo simple de tipo corto a nombre oficial en el servicio
        $mapTipos = [
            'factura'   => 'Facturas de venta',
            'retencion' => 'Retenciones de compras',
            'nc'        => 'Nota de crédito',
            'nd'        => 'Nota de débito',
            'guia'      => 'Guía de remisión',
            'ingresos'  => 'Ingresos',
        ];

        $tipoDoc = $mapTipos[$tipo] ?? 'Facturas de venta';

        // Fecha del documento: solo pesa si ese tipo numera por fecha de emisión (Empresa →
        // Secuenciales). Aquí importa sobre todo con tipo=ingresos, que es el cobro rápido:
        // los electrónicos de este mapa numeran siempre de forma consecutiva.
        $fecha = trim($_GET['fecha'] ?? '') ?: null;

        $secuencialService = new \App\Services\SecuencialService();
        $res = $secuencialService->obtenerSiguienteSecuencial($idPunto, $tipoDoc, $fecha);

        echo json_encode(array_merge(['ok' => true], $res));
        exit;
    }

    public function guardarAjax(): void
    {
        header('Content-Type: application/json');

        try {
            $data = $_POST;

            // Si los datos vienen como un JSON en la clave 'data' (común en envíos complejos)
            if (isset($_POST['data'])) {
                $data = json_decode($_POST['data'], true);
            }

            $data['id_empresa'] = (int) $_SESSION['id_empresa'];
            $data['id_usuario'] = (int) $_SESSION['id_usuario'];

            // Cargar configuración de la empresa para que el service pueda usarla,
            // con la config del establecimiento DE LA SERIE elegida (decimales, etc.):
            // así el XML que se genera al guardar usa los mismos decimales que el que
            // se envía al SRI (SriEnvioService) y que el PDF.
            $data['empresa_config'] = $this->empresaConEstablecimiento(
                (int) $data['id_empresa'],
                !empty($data['id_establecimiento']) ? (int) $data['id_establecimiento'] : null,
                !empty($data['id_punto_emision'])   ? (int) $data['id_punto_emision']   : null
            );

            $idExistente = !empty($data['id']) ? (int) $data['id'] : 0;

            if ($idExistente > 0) {
                $this->requireActualizar();
                
                // Verificar si la factura está en estado borrador
                $cabeceraDb = $this->repository->getPorId($idExistente);
                if ($cabeceraDb && ($cabeceraDb['estado'] ?? '') !== 'borrador') {
                    // Factura autorizada: solo actualizar el vendedor.
                    $idVendedor = !empty($data['id_vendedor']) ? (int) $data['id_vendedor'] : null;
                    $this->service->actualizarVendedor($idExistente, $idVendedor, $data['id_empresa'], $data['id_usuario']);

                    // El asiento contable ya no se genera aquí: lo genera la sincronización de
                    // contabilidad (SincronizadorAsientosService) para las facturas autorizadas
                    // sin asiento. Guardar/actualizar nunca falla por cuentas sin configurar.
                    $asientoWarning = null;

                    $id = $idExistente;
                    $mensaje = 'Factura actualizada exitosamente.';
                } else {
                    // Actualización completa de factura existente (borrador)
                    $id = $this->service->actualizar($idExistente, $data);
                    $asientoWarning = $this->service->getLastAsientoWarning();
                    $mensaje = 'Factura actualizada exitosamente.';
                }
            } else {
                // Creación de nueva factura. El secuencial del modal es de solo lectura: lo
                // reserva el servidor bajo candado al guardar, y si otra persona ya usó el que
                // mostraba la pantalla, toma el siguiente libre en vez de rechazar (§8).
                $this->requireCrear();
                $data['secuencial_automatico'] = true;
                $id = $this->service->crear($data);
                $asientoWarning = $this->service->getLastAsientoWarning();
                $mensaje = 'Factura guardada exitosamente.';
                $reasignado = $this->service->getSecuencialReasignado();
                if ($reasignado !== null) {
                    $mensaje = 'Factura guardada con el número ' . $reasignado['nuevo']
                        . ': el ' . $reasignado['anterior'] . ' ya lo había usado otra factura de esta serie.';
                }
            }

            $ventaDB = $this->repository->getPorId($id);
            $rowHtml = $ventaDB ? $this->renderFilaHtml($ventaDB) : '';

            echo json_encode(['ok' => true, 'mensaje' => $mensaje, 'id' => $id, 'asiento_warning' => $asientoWarning ?? null, 'rowHtml' => $rowHtml,
                'secuencial' => $ventaDB['secuencial'] ?? null,
                'secuencial_reasignado' => isset($reasignado) && $reasignado !== null]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, [
                'ruta'   => 'modulos/factura-venta',
                'accion' => 'guardarAjax',
            ]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function getAsientoSugeridoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idVenta   = (int) ($_GET['id'] ?? $_POST['id'] ?? $_GET['id_venta'] ?? $_POST['id_venta'] ?? 0);

        try {
            $data = $_POST;
            if (isset($_POST['data'])) {
                $data = json_decode($_POST['data'], true);
            }
            if (empty($data)) {
                $data = $_GET;
            }

            if ($idVenta > 0 && empty($data['detalles'])) {
                // Obtener datos reales de base de datos
                $ventaDB = $this->service->getPorId($idVenta, $idEmpresa);
                $idAsiento = (int)($ventaDB['id_asiento_contable'] ?? 0);

                if ($idAsiento > 0) {
                    $asientoRepo = new \App\repositories\modulos\AsientoContableRepository();
                    $asientoRules = new \App\Rules\modulos\AsientoContableRules();
                    $logService = new \App\Services\LogSistemaService();
                    $asientoService = new \App\Services\modulos\AsientoContableService($asientoRepo, $asientoRules, $logService);
                    
                    $cabeceraDb = $asientoService->getDetalleAsiento($idAsiento, $idEmpresa);
                    $detallesDb = $cabeceraDb['detalles'] ?? [];
                    // Ancla del cuadre: el asiento guardado viene de la BD sin la marca que
                    // pone el builder, así que se reconoce la línea de cuenta por cobrar por
                    // su importe (el builder la fija siempre en el total del documento).
                    $totalDoc = round((float)($ventaDB['importe_total'] ?? 0), 2);
                    $detalles = [];
                    foreach ($detallesDb as $det) {
                        $debe = (float)$det['debe'];
                        $detalles[] = [
                            'id_cuenta_contable'  => (int)$det['id_cuenta_contable'],
                            'cuenta_codigo'        => $det['codigo_cuenta'] ?? $det['cuenta_codigo'] ?? '',
                            'cuenta_nombre'        => $det['nombre_cuenta'] ?? $det['cuenta_nombre'] ?? '',
                            'debe'                 => $debe,
                            'haber'                => (float)$det['haber'],
                            'referencia_detalle'   => $det['referencia_detalle'] ?? '',
                            'documento_referencia' => $det['documento_referencia'] ?? '',
                            'es_total_documento'   => $totalDoc > 0 && abs(round($debe, 2) - $totalDoc) < 0.005,
                        ];
                    }
                    echo json_encode(['ok' => true, 'data' => $detalles, 'detalles' => $detalles,
                                      'es_guardado' => true, 'total_documento' => $totalDoc]);
                    exit;
                }

                // Factura guardada que aún no tiene asiento: la vista previa se arma con sus datos
                // reales (costo del Kardex, IVA por tarifa, reparto por línea), es decir, lo mismo
                // que generará la sincronización. Con los importes del formulario el costo salía
                // siempre en 0. Solo se usan esos importes cuando se pide la vista previa de lo que
                // se está editando (id_venta=0, ver previewParams en la vista).
                // Factura AUTORIZADA sin asiento y usuario que puede editar asientos: si el sistema
                // no lo puede armar (cuenta sin configurar, comprobante que no cuadra consigo
                // mismo) se deja registrarlo a mano partiendo de las líneas que sí armó
                // (registrarAsientoManualAjax). Sin ese permiso sigue la vista previa de siempre.
                $puedeManual = $ventaDB && (int) ($data['id_venta'] ?? $idVenta) > 0
                    && $this->service->admiteAsientoManual($ventaDB)
                    && !empty($this->getPermisos()['actualizar']) && \App\Helpers\AsientoPestana::puedeEditar();
                if ($puedeManual) {
                    $res = $this->service->getAsientoSugeridoManual($idVenta, $idEmpresa, true) ?? ['ok' => true, 'detalles' => []];
                    $res['data'] = $res['detalles'] ?? [];
                    $res['es_guardado'] = false;
                    echo json_encode($res);
                    exit;
                }
                if ($ventaDB && (int) ($data['id_venta'] ?? $idVenta) > 0) {
                    $detallesSugeridos = $this->service->obtenerAsientoSugerido($idEmpresa, [
                        'id_venta'         => $idVenta,
                        'id_empresa'       => $idEmpresa,
                        'id_cliente'       => (int) ($ventaDB['id_cliente'] ?? 0),
                        '__vista_previa__' => true,
                    ]);
                    echo json_encode(['ok' => true, 'data' => $detallesSugeridos, 'detalles' => $detallesSugeridos, 'es_guardado' => false]);
                    exit;
                }
            }
            $normalizedData = [
                'importe_total' => $data['importe_total'] ?? $data['total'] ?? 0,
                'total_sin_impuestos' => $data['total_sin_impuestos'] ?? $data['subtotal'] ?? 0,
                'total_descuento' => $data['total_descuento'] ?? $data['descuento'] ?? 0,
                'propina' => $data['propina'] ?? 0,
                'id_cliente' => $data['id_cliente'] ?? 0,
            ];

            if (isset($data['ivas'])) {
                $ivasArr = json_decode($data['ivas'], true);
                if (is_array($ivasArr)) {
                    $ivaSum = 0;
                    foreach ($ivasArr as $iv) {
                        $ivaSum += (float)($iv['valor'] ?? 0);
                    }
                    $normalizedData['iva'] = $ivaSum;
                }
            }

            $detallesSugeridos = $this->service->obtenerAsientoSugerido($idEmpresa, $normalizedData);
            echo json_encode(['ok' => true, 'data' => $detallesSugeridos, 'detalles' => $detallesSugeridos, 'es_guardado' => false]);
        } catch (\Throwable $e) {
            // Falta de configuración contable: texto neutro y sin registrar como error (ver AsientoVistaPrevia).
            echo json_encode(\App\Helpers\AsientoVistaPrevia::respuestaError($e, static::class, __FUNCTION__));
        }
        exit;
    }

    /**
     * Registra a mano el asiento de una factura AUTORIZADA que no tiene asiento (pestaña «Asiento
     * contable»). Permisos: actualizar Facturas de Venta y editar el asiento desde la pestaña
     * (ver + actualizar Asientos Contables). Mismo flujo que Ingresos/Egresos.
     */
    public function registrarAsientoManualAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');
        try {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new \Exception('Método no permitido.');
            }
            if (!\App\Helpers\AsientoPestana::puedeEditar()) {
                throw new \Exception('No tiene permiso para registrar asientos contables.');
            }
            $id = (int) ($_POST['id'] ?? 0);
            $detalles = json_decode((string) ($_POST['detalles_json'] ?? '[]'), true);
            if ($id <= 0 || !is_array($detalles)) {
                throw new \Exception('Datos del asiento inválidos.');
            }
            $res = $this->service->registrarAsientoManual(
                $id,
                (int) $_SESSION['id_empresa'],
                (int) $_SESSION['id_usuario'],
                $detalles,
                !empty($_POST['confirmar_descuadre'])
            );
            if (!empty($res['ya_existia'])) {
                $res['msg'] = 'El asiento de esta factura ya estaba registrado; no se creó otro.';
            } elseif (!empty($res['ok'])) {
                $res['msg'] = 'Asiento registrado a mano y enlazado a la factura.';
            }
            echo json_encode($res);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Pestaña Asiento contable → ícono ⓘ de cada línea: qué líneas de la factura forman cada
     * valor del asiento. Solo lectura; mismo permiso que la pestaña (acceso a Asientos Contables).
     */
    public function getDesgloseAsientoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        if (!\App\Helpers\AsientoPestana::puedeVer()) {
            echo json_encode(['ok' => false, 'error' => 'No tiene acceso a Asientos Contables.']);
            exit;
        }
        $idVenta = (int) ($_GET['id'] ?? 0);
        if ($idVenta <= 0) {
            echo json_encode(['ok' => false, 'error' => 'Factura no indicada.']);
            exit;
        }
        $idEmpresa       = (int) $_SESSION['id_empresa'];
        $perm            = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null;

        try {
            $lineas = $this->service->desgloseAsiento($idVenta, $idEmpresa, $idUsuarioFiltro);
            if ($lineas === null) {
                echo json_encode(['ok' => false, 'error' => 'Factura no encontrada.']);
                exit;
            }
            echo json_encode(['ok' => true, 'data' => $lineas]);
        } catch (\Throwable $e) {
            // Mismo criterio que la vista previa: falta de configuración contable = aviso neutro.
            echo json_encode(\App\Helpers\AsientoVistaPrevia::respuestaError($e, static::class, __FUNCTION__));
        }
        exit;
    }

    public function exportarPdfAjax(): void
    {
        $this->requireLeer();

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        if (!$id) { http_response_code(400); echo 'ID requerido'; exit; }

        try {
            $factura       = $this->repository->getPorId($id);
            if (!$factura || (int)($factura['id_empresa'] ?? 0) !== $idEmpresa) {
                http_response_code(404); echo 'Factura no encontrada'; exit;
            }

            $detalles      = $this->repository->getDetalles($id);
            // Impuestos EN LOTE: una sola consulta para todas las líneas, en vez
            // de una por línea. Con la base en un servidor remoto, un documento
            // largo pagaba un viaje de red por cada ítem.
            $impuestosPorDetalle = $this->repository->getImpuestosPorDetalles(array_column($detalles, 'id'));
            foreach ($detalles as &$d) {
                $d['impuestos'] = $impuestosPorDetalle[(int) $d['id']] ?? [];
            }
            unset($d);

            $pagos         = $this->repository->getPagos($id);
            $infoAdicional = $this->repository->getInfoAdicional($id);

            // Config del establecimiento de la factura (decimales, logo, dirección…).
            $empresa = $this->empresaParaFactura($idEmpresa, $factura);

            // Logo del punto de emisión de la factura (si no tiene, queda el del establecimiento).
            \App\Helpers\LogoPuntoEmision::aplicar($empresa, $idEmpresa, $factura['id_punto_emision'] ?? null);
            $renderer  = new \App\Services\PlantillasPdfRendererService();
            $plantilla = $renderer->getPlantillaActiva($idEmpresa, 'factura_venta');

            if ($plantilla) {
                $renderer->generar($plantilla, $factura, $detalles, $pagos, $infoAdicional, $empresa);
            } else {
                $pdfService = new \App\Services\modulos\FacturaVentaPdfService();
                $pdfService->generar($factura, $detalles, $pagos, $infoAdicional, $empresa);
            }
        } catch (\Throwable $e) {
            http_response_code(500); echo 'Error al generar PDF: ' . $e->getMessage();
        }
        exit;
    }

    public function getPlantillasWhatsappAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idFactura = (int) ($_GET['id_factura'] ?? 0);
        
        try {
            // Verificar si tiene configuración de WhatsApp
            $configModel = new \App\models\WhatsappConfig();
            $config = $configModel->obtenerConfiguracion($idEmpresa);

            if (!$config || empty($config['access_token']) || empty($config['phone_number_id'])) {
                echo json_encode([
                    'ok' => true,
                    'configurado' => false
                ]);
                return;
            }

            $modeloPlantilla = new \App\models\WhatsappPlantilla();
            $todasPlantillas = $modeloPlantilla->getPlantillasAprobadas($idEmpresa);

            $todasLasRapidas = [
                'aviso_mensajes_pendientes', 'factura_por_cobrar', 'factura_venta',
                'proforma', 'cuenta_por_cobrar', 'renovacion_suscripcion', 'renovacion_firma_electronica', 'solicitud_firma',
                'retencion_compra', 'nota_credito', 'nota_debito', 'guia_remision',
                'rol_pagos', 'descuento_empleado', 'estado_cuenta_cliente', 'iniciar_conversacion'
            ];
            $rapidasPermitidas = ['factura_por_cobrar', 'factura_venta'];

            $plantillas = [];
            foreach ($todasPlantillas as $p) {
                if (in_array($p['nombre'], $todasLasRapidas)) {
                    if (in_array($p['nombre'], $rapidasPermitidas)) {
                        $plantillas[] = $p;
                    }
                } else {
                    // Si no está en el listado de todas las rápidas, es una plantilla libre
                    $plantillas[] = $p;
                }
            }

            $telefonoCliente = '593';
            $saldoPendiente  = 0.0;
            if ($idFactura > 0) {
                $factura = $this->repository->getPorId($idFactura);
                if ($factura && (int) ($factura['id_empresa'] ?? 0) === $idEmpresa) {
                    $saldoPendiente = $this->calcularSaldoPendienteTarjeta($factura, $idFactura);

                    if (!empty($factura['id_cliente'])) {
                        $stmtCl = $this->db->prepare("SELECT telefono FROM clientes WHERE id = ? AND id_empresa = ? AND eliminado = FALSE");
                        $stmtCl->execute([(int)$factura['id_cliente'], $idEmpresa]);
                        $cliente = $stmtCl->fetch(\PDO::FETCH_ASSOC);
                        if ($cliente && !empty($cliente['telefono'])) {
                            $tel = trim($cliente['telefono']);
                            // Si empieza con 0, lo quitamos y agregamos 593
                            if (str_starts_with($tel, '0')) {
                                $telefonoCliente = '593' . substr($tel, 1);
                            } elseif (!str_starts_with($tel, '593')) {
                                // Si no empieza con 593 ni con 0, le agregamos el 593
                                $telefonoCliente = '593' . $tel;
                            } else {
                                $telefonoCliente = $tel;
                            }
                        }
                    }
                }
            }

            // Buscar plantilla por defecto (que contenga "venta" o "factura" en el nombre)
            $idPlantillaDefault = 0;
            foreach ($plantillas as $p) {
                if (stripos($p['nombre'], 'venta') !== false || stripos($p['nombre'], 'factura') !== false) {
                    $idPlantillaDefault = $p['id'];
                    break;
                }
            }

            echo json_encode([
                'ok' => true,
                'plantillas' => $plantillas,
                'telefono_cliente' => $telefonoCliente,
                'id_plantilla_default' => $idPlantillaDefault,
                'saldo_pendiente' => round($saldoPendiente, 2)
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function enviarWhatsappAjax(): void
    {
        $this->requireLeer();
        // Soltar el candado de la sesión antes de armar y enviar el WhatsApp: si no, las demás
        // peticiones del usuario hacen fila hasta que termine.
        $this->liberarSesion();
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
            return;
        }

        $idEmpresa   = (int) $_SESSION['id_empresa'];
        $idUsuario   = (int) $_SESSION['id_usuario'];
        $idFactura   = (int) ($_POST['id_factura'] ?? 0);
        $idPlantilla = (int) ($_POST['id_plantilla'] ?? 0);
        $telefono    = preg_replace('/[^0-9]/', '', trim($_POST['telefono'] ?? ''));

        if ($idFactura <= 0 || $idPlantilla <= 0 || empty($telefono)) {
            echo json_encode(['ok' => false, 'error' => 'Datos incompletos.']);
            return;
        }

        if (str_starts_with($telefono, '593') && strlen($telefono) !== 12) {
            echo json_encode(['ok' => false, 'error' => 'El número de teléfono para Ecuador (593) debe tener exactamente 12 dígitos.']);
            return;
        }

        try {
            // Obtener Factura
            $factura = $this->repository->getPorId($idFactura);
            if (!$factura || (int)($factura['id_empresa'] ?? 0) !== $idEmpresa) {
                echo json_encode(['ok' => false, 'error' => 'Factura no encontrada.']);
                return;
            }

            // Obtener Plantilla
            $modeloPlantilla = new \App\models\WhatsappPlantilla();
            $stmt = $this->db->prepare("SELECT * FROM whatsapp_plantillas WHERE id = ? AND id_empresa = ?");
            $stmt->execute([$idPlantilla, $idEmpresa]);
            $plantillaMeta = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$plantillaMeta || $plantillaMeta['estado_meta'] !== 'APPROVED') {
                echo json_encode(['ok' => false, 'error' => 'Plantilla no válida o no aprobada.']);
                return;
            }

            $whatsappService = new \App\services\WhatsappService();

            // --- Plantilla especial: enviar el ENLACE DE PAGO CON TARJETA (Payphone) ---
            // Mismo flujo que prepararPagoTarjetaAjax() (correo), pero el mensaje sale por WhatsApp.
            if ($plantillaMeta['nombre'] === 'link_pago_payphone') {
                $this->enviarLinkPagoPorWhatsapp($idEmpresa, $idUsuario, $idFactura, $factura, $plantillaMeta, $telefono, $whatsappService);
                return;
            }

            // --- Plantilla especial: enviar el ENLACE DE PAGO CON NUVEI ---
            // Mismo flujo que prepararPagoNuveiAjax() (correo), pero el mensaje sale por WhatsApp.
            // Requiere una plantilla aprobada en Meta con el nombre exacto 'link_pago_nuvei'.
            if ($plantillaMeta['nombre'] === 'link_pago_nuvei') {
                $this->enviarLinkPagoNuveiPorWhatsapp($idEmpresa, $idUsuario, $idFactura, $factura, $plantillaMeta, $telefono, $whatsappService);
                return;
            }

            // --- Generar el PDF como String ---
            $detalles = $this->repository->getDetalles($idFactura);
            // Impuestos EN LOTE: una sola consulta para todas las líneas, en vez
            // de una por línea. Con la base en un servidor remoto, un documento
            // largo pagaba un viaje de red por cada ítem.
            $impuestosPorDetalle = $this->repository->getImpuestosPorDetalles(array_column($detalles, 'id'));
            foreach ($detalles as &$d) {
                $d['impuestos'] = $impuestosPorDetalle[(int) $d['id']] ?? [];
            }
            unset($d);

            $pagos         = $this->repository->getPagos($idFactura);
            $infoAdicional = $this->repository->getInfoAdicional($idFactura);

            // Config del establecimiento de la factura (decimales, logo, dirección…).
            $empresa = $this->empresaParaFactura($idEmpresa, $factura);

            \App\Helpers\LogoPuntoEmision::aplicar($empresa, $idEmpresa, $factura['id_punto_emision'] ?? null);
            $renderer  = new \App\Services\PlantillasPdfRendererService();
            $plantillaPdf = $renderer->getPlantillaActiva($idEmpresa, 'factura_venta');

            if ($plantillaPdf) {
                $pdfString = $renderer->generar($plantillaPdf, $factura, $detalles, $pagos, $infoAdicional, $empresa, 'S');
            } else {
                $pdfService = new \App\Services\modulos\FacturaVentaPdfService();
                $pdfString = $pdfService->generar($factura, $detalles, $pagos, $infoAdicional, $empresa, 'S');
            }

            if (empty($pdfString)) {
                echo json_encode(['ok' => false, 'error' => 'No se pudo generar el PDF de la factura.']);
                return;
            }

            // Guardar el PDF en un archivo temporal para enviarlo
            $tmpPdfPath = sys_get_temp_dir() . '/factura_' . $idFactura . '_' . time() . '.pdf';
            file_put_contents($tmpPdfPath, $pdfString);

            // Subir Media
            $uploadResult = $whatsappService->uploadMessageMedia($idEmpresa, $tmpPdfPath, 'application/pdf');
            unlink($tmpPdfPath); // Borrar temporal inmediatamente

            if (!$uploadResult['success']) {
                echo json_encode(['ok' => false, 'error' => 'Error subiendo PDF a Meta: ' . $uploadResult['message']]);
                return;
            }

            // Mapear Componentes
            $componentes = json_decode($plantillaMeta['componentes'], true) ?? [];
            $apiComponents = [];

            // Datos para las variables (1: Nombre, 2: Numero Factura, 3: Total)
            $numeroFactura = ($factura['establecimiento'] ?? '') . '-' . ($factura['punto_emision'] ?? '') . '-' . ($factura['secuencial'] ?? '');
            $total = number_format((float)($factura['importe_total'] ?? 0), 2);
            $nombreCliente = $factura['cliente_nombre'] ?? 'Cliente';

            foreach ($componentes as $comp) {
                $type = $comp['type'] ?? '';

                if ($type === 'HEADER') {
                    $format = $comp['format'] ?? '';
                    if ($format === 'DOCUMENT') {
                        $apiComponents[] = [
                            'type' => 'header',
                            'parameters' => [
                                [
                                    'type' => 'document',
                                    'document' => [
                                        'id' => $uploadResult['media_id'],
                                        'filename' => 'Factura_' . $numeroFactura . '.pdf'
                                    ]
                                ]
                            ]
                        ];
                    }
                } elseif ($type === 'BODY') {
                    $texto = $comp['text'] ?? '';
                    if (preg_match_all('/{{(\d+)}}/', $texto, $matches)) {
                        $numVars = max($matches[1]);
                        $parameters = [];
                        for ($i = 1; $i <= $numVars; $i++) {
                            $val = '';
                            
                            // Mapeo dependiendo de la plantilla rápida elegida
                            if ($plantillaMeta['nombre'] === 'factura_por_cobrar') {
                                // 1: Cliente, 2: Valor, 3: Número Factura, 4: Concepto (versión con
                                // detalle: los ítems de la factura sin repetir, como en Cuentas por Cobrar)
                                if ($i == 1) $val = $nombreCliente;
                                elseif ($i == 2) $val = '$' . $total;
                                elseif ($i == 3) $val = $numeroFactura;
                                elseif ($i == 4) $val = \App\Helpers\ConceptosCobro::armar(array_column($detalles, 'descripcion'));
                            } elseif ($plantillaMeta['nombre'] === 'factura_venta') {
                                // 1: Cliente, 2: Número Factura, 3: Valor
                                if ($i == 1) $val = $nombreCliente;
                                elseif ($i == 2) $val = $numeroFactura;
                                elseif ($i == 3) $val = '$' . $total;
                            } else {
                                // Si llegara a haber variables en alguna plantilla (no debería por la validación libre), se dejan vacías para evitar errores de tipo en Meta
                                $val = ' ';
                            }

                            $parameters[] = [
                                'type' => 'text',
                                'text' => (string) $val
                            ];
                        }

                        $apiComponents[] = [
                            'type' => 'body',
                            'parameters' => $parameters
                        ];
                    }
                }
            }

            // Enviar Mensaje
            $result = $whatsappService->sendTemplateMessage(
                $idEmpresa,
                $telefono,
                $plantillaMeta['nombre'],
                $plantillaMeta['idioma'],
                $apiComponents
            );

            if (!$result['success']) {
                echo json_encode(['ok' => false, 'error' => 'Error enviando mensaje: ' . $result['message']]);
                return;
            }

            // --- Guardar en la Base de Datos para el Webhook ---
            try {
                $metaMessageId = $result['data']['messages'][0]['id'] ?? null;
                $repoMsj = new \App\repositories\modulos\WhatsappMensajeRepository();
                $idChat = $repoMsj->getOrCreateChat($idEmpresa, $telefono, $nombreCliente, 'Factura enviada', false);

                // Extraer valores de variables desde $apiComponents ya construido
                $variablesGuardar = [];
                foreach ($apiComponents as $comp) {
                    if (strtolower($comp['type'] ?? '') === 'body') {
                        foreach ($comp['parameters'] ?? [] as $p) {
                            $variablesGuardar[] = $p['text'] ?? '';
                        }
                        break;
                    }
                }

                // Construir template_text con variables sustituidas
                $templateTextGuardar = '';
                foreach ($componentes as $comp) {
                    if (($comp['type'] ?? '') === 'BODY') {
                        $templateTextGuardar = $comp['text'] ?? '';
                        foreach ($variablesGuardar as $idx => $val) {
                            $templateTextGuardar = str_replace('{{' . ($idx + 1) . '}}', $val, $templateTextGuardar);
                        }
                        break;
                    }
                }

                $repoMsj->saveMessage(
                    $idEmpresa,
                    $idChat,
                    'OUT',
                    $telefono,
                    'template',
                    [
                        'template'      => $plantillaMeta['nombre'],
                        'variables'     => $variablesGuardar,
                        'template_text' => $templateTextGuardar,
                    ],
                    $metaMessageId,
                    'sent'
                );
            } catch (\Throwable $ex) {
                // Si falla al guardar en BD, no detenemos el proceso porque el mensaje ya se envió
                error_log("Error guardando mensaje en BD: " . $ex->getMessage());
            }

            echo json_encode(['ok' => true, 'mensaje' => 'Factura enviada por WhatsApp exitosamente.']);

        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => 'Error inesperado: ' . $e->getMessage()]);
        }
        exit;
    }

    /**
     * Datos de la empresa con la configuración del establecimiento DE LA FACTURA
     * (decimales de cantidad/precio, facturación, logo, dirección, leyendas del PDF).
     * La resolución vive en App\Helpers\ConfigEstablecimiento (compartida con NC, ND,
     * recibos, proformas, guías y liquidaciones).
     */
    private function empresaConEstablecimiento(int $idEmpresa, ?int $idEstablecimiento, ?int $idPunto = null, ?array $base = null): array
    {
        return \App\Helpers\ConfigEstablecimiento::empresa($idEmpresa, $idEstablecimiento, $idPunto, $base);
    }

    /** empresaConEstablecimiento() a partir de la cabecera de una factura. */
    private function empresaParaFactura(int $idEmpresa, array $factura, ?array $base = null): array
    {
        return \App\Helpers\ConfigEstablecimiento::paraDocumento($idEmpresa, $factura, $base);
    }

    /**
     * Calcula el saldo pendiente de cobro de una factura (total + notas de débito
     * - retenciones - notas de crédito - cobrado vía ingresos
     * - pagos con tarjeta/Payphone/Nuvei aprobados que aún no generaron ingreso). Usado
     * tanto por el envío del enlace de pago por correo como por WhatsApp.
     */
    private function calcularSaldoPendienteTarjeta(array $factura, int $idFactura): float
    {
        $total = (float) ($factura['importe_total'] ?? 0);

        // Retenciones y notas de crédito bajan lo que el cliente debe; las notas de débito lo
        // suben. Antes no se consideraban y el enlace de pago podía salir por más de lo
        // adeudado (factura con retención o NC parcial), provocando un cobro en exceso.
        $real = $this->repository->getSaldoReal($idFactura, (int) $factura['id_empresa']);
        if ($real) {
            $total += $real['total_nd'] - $real['total_retencion'] - $real['total_nc'] + $real['total_trasladado'];
        }

        $stCob = $this->db->prepare(
            "SELECT COALESCE(SUM(id2.monto_cobrado), 0)
             FROM ingresos_detalle id2
             INNER JOIN ingresos_cabecera ic2 ON id2.id_ingreso = ic2.id
             WHERE id2.tipo_documento = 'FACTURA'
               AND id2.id_referencia_documento = ?
               AND ic2.estado != 'anulado'
               AND ic2.eliminado = false"
        );
        $stCob->execute([$idFactura]);
        $cobrado = (float) $stCob->fetchColumn();

        $stPP = $this->db->prepare(
            "SELECT COALESCE(SUM(monto), 0)
             FROM payphone_transacciones
             WHERE id_empresa    = ?
               AND modulo        = 'factura_venta'
               AND id_referencia = ?
               AND estado        = 'aprobado'
               AND id_ingreso    IS NULL
               AND eliminado     = false"
        );
        $stPP->execute([(int) $factura['id_empresa'], $idFactura]);
        $pagadoTarjeta = ((float) $stPP->fetchColumn()) / 100;

        $stNV = $this->db->prepare(
            "SELECT COALESCE(SUM(monto), 0)
             FROM nuvei_transacciones
             WHERE id_empresa    = ?
               AND modulo        = 'factura_venta'
               AND id_referencia = ?
               AND estado        = 'aprobado'
               AND id_ingreso    IS NULL
               AND eliminado     = false"
        );
        $stNV->execute([(int) $factura['id_empresa'], $idFactura]);
        $pagadoNuvei = (float) $stNV->fetchColumn();

        return round($total - $cobrado - $pagadoTarjeta - $pagadoNuvei, 2);
    }

    /**
     * Genera el enlace de pago con tarjeta (Payphone) y lo envía por WhatsApp usando
     * la plantilla rápida 'link_pago_payphone'. Replica el flujo de prepararPagoTarjetaAjax()
     * (correo): misma validación de saldo, mismo anti-duplicado de 15 min y misma
     * transacción en payphone_transacciones, por lo que el resultado aparece igual en
     * la pestaña "Pagos" de la factura. La plantilla no lleva botón: el enlace va como
     * texto plano en el cuerpo (WhatsApp lo vuelve clicable automáticamente).
     */
    private function enviarLinkPagoPorWhatsapp(
        int $idEmpresa,
        int $idUsuario,
        int $idFactura,
        array $factura,
        array $plantillaMeta,
        string $telefono,
        \App\services\WhatsappService $whatsappService
    ): void {
        if (($factura['estado'] ?? '') !== 'autorizado') {
            echo json_encode(['ok' => false, 'error' => 'Solo se pueden pagar facturas autorizadas.']);
            return;
        }

        $ppRepo     = new \App\repositories\PayphoneRepository();
        $formaCobro = $ppRepo->getFormaCobroPayphone($idEmpresa);
        if (!$formaCobro) {
            echo json_encode(['ok' => false, 'error' => 'No hay una forma de cobro de tipo "Payphone" activa y configurada para la empresa.']);
            return;
        }

        // El enlace de pago por WhatsApp solo aplica si la factura tiene saldo pendiente,
        // y siempre es por el valor total pendiente de pago (no admite cobro parcial).
        $saldo = $this->calcularSaldoPendienteTarjeta($factura, $idFactura);
        if ($saldo <= 0) {
            echo json_encode(['ok' => false, 'error' => 'Esta factura no tiene saldo pendiente de pago; no se puede enviar el enlace.']);
            return;
        }

        $montoCobrar = $saldo;

        // Evitar enviar un segundo enlace mientras hay uno pendiente reciente (15 min)
        $stPend = $this->db->prepare(
            "SELECT COUNT(*)
             FROM payphone_transacciones
             WHERE id_empresa    = ?
               AND modulo        = 'factura_venta'
               AND id_referencia = ?
               AND estado        = 'pendiente'
               AND eliminado     = false
               AND created_at >= (CURRENT_TIMESTAMP - INTERVAL '15 minutes')"
        );
        $stPend->execute([$idEmpresa, $idFactura]);
        if ((int) $stPend->fetchColumn() > 0) {
            echo json_encode(['ok' => false, 'error' => 'Ya existe un enlace de pago pendiente enviado en los últimos 15 minutos. Espera a que el cliente lo complete o a que expire.']);
            return;
        }

        $pp     = new \App\Services\PayphoneService($ppRepo);
        $numero = ($factura['establecimiento'] ?? '001') . '-' . ($factura['punto_emision'] ?? '001') . '-' . str_pad((string) ($factura['secuencial'] ?? ''), 9, '0', STR_PAD_LEFT);
        $descripcion = 'Factura ' . $numero;

        $host       = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $urlBaseAbs = $scheme . '://' . $host . rtrim(BASE_URL, '/');

        try {
            $cajita = $pp->prepararCajita($idEmpresa, [
                'monto'           => \App\Services\PayphoneService::dolaresACentavos($montoCobrar),
                'descripcion'     => $descripcion,
                'modulo'          => 'factura_venta',
                'id_referencia'   => $idFactura,
                'url_retorno'     => $urlBaseAbs . '/payphone/retorno',
                'url_cancelacion' => $urlBaseAbs . '/payphone/cancelacion',
                'url_exito'       => null,
                'id_usuario'      => $idUsuario,
                'id_forma_cobro'  => (int) $formaCobro['id'],
            ]);
        } catch (\InvalidArgumentException $ex) {
            \App\Services\ErrorLogService::registrar($ex, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $ex->getMessage()]);
            return;
        }

        if (empty($cajita['ok'])) {
            echo json_encode(['ok' => false, 'error' => $cajita['mensaje'] ?? 'No se pudo generar el enlace de pago.']);
            return;
        }

        $urlPago       = $urlBaseAbs . '/pago/' . $cajita['client_transaction_id'];
        $nombreCliente = $factura['cliente_nombre'] ?? 'Cliente';
        $valoresVariables = [$nombreCliente, '$' . number_format($montoCobrar, 2), $descripcion, $urlPago];

        // Armar componentes de Meta: solo BODY (sin cabecera ni botones)
        $componentes   = json_decode($plantillaMeta['componentes'], true) ?? [];
        $apiComponents = [];
        $bodyTexto     = '';
        foreach ($componentes as $comp) {
            if (($comp['type'] ?? '') === 'BODY') {
                $bodyTexto = $comp['text'] ?? '';
                $parameters = array_map(fn($v) => ['type' => 'text', 'text' => (string) $v], $valoresVariables);
                $apiComponents[] = ['type' => 'body', 'parameters' => $parameters];
                break;
            }
        }

        $result = $whatsappService->sendTemplateMessage($idEmpresa, $telefono, $plantillaMeta['nombre'], $plantillaMeta['idioma'], $apiComponents);

        if (!$result['success']) {
            echo json_encode(['ok' => false, 'error' => 'Error enviando el enlace de pago: ' . $result['message']]);
            return;
        }

        // Guardar mensaje en BD para historial de chat/webhook (no detiene el flujo si falla)
        try {
            $metaMessageId = $result['data']['messages'][0]['id'] ?? null;
            $repoMsj = new \App\repositories\modulos\WhatsappMensajeRepository();
            $idChat  = $repoMsj->getOrCreateChat($idEmpresa, $telefono, $nombreCliente, 'Enlace de pago enviado', false);

            $templateTextGuardar = $bodyTexto;
            foreach ($valoresVariables as $idx => $val) {
                $templateTextGuardar = str_replace('{{' . ($idx + 1) . '}}', $val, $templateTextGuardar);
            }

            $repoMsj->saveMessage(
                $idEmpresa,
                $idChat,
                'OUT',
                $telefono,
                'template',
                [
                    'template'      => $plantillaMeta['nombre'],
                    'variables'     => $valoresVariables,
                    'template_text' => $templateTextGuardar,
                ],
                $metaMessageId,
                'sent'
            );
        } catch (\Throwable $ex) {
            error_log('Error guardando mensaje en BD: ' . $ex->getMessage());
        }

        echo json_encode([
            'ok'      => true,
            'mensaje' => 'Enlace de pago por $' . number_format($montoCobrar, 2) . ' enviado por WhatsApp al ' . $telefono,
        ]);
    }

    /**
     * Genera el enlace de pago con Nuvei (Checkout) y lo envía por WhatsApp usando
     * la plantilla rápida 'link_pago_nuvei'. Clon de enviarLinkPagoPorWhatsapp()
     * (Payphone) adaptado a Nuvei: misma validación de saldo, mismo anti-duplicado
     * de 15 min y misma transacción en nuvei_transacciones, por lo que el resultado
     * aparece igual en la pestaña "Pagos" de la factura. La plantilla no lleva botón:
     * el enlace va como texto plano en el cuerpo (WhatsApp lo vuelve clicable).
     */
    private function enviarLinkPagoNuveiPorWhatsapp(
        int $idEmpresa,
        int $idUsuario,
        int $idFactura,
        array $factura,
        array $plantillaMeta,
        string $telefono,
        \App\services\WhatsappService $whatsappService
    ): void {
        if (($factura['estado'] ?? '') !== 'autorizado') {
            echo json_encode(['ok' => false, 'error' => 'Solo se pueden pagar facturas autorizadas.']);
            return;
        }

        $nvRepo     = new \App\repositories\NuveiRepository();
        $formaCobro = $nvRepo->getFormaCobroNuvei($idEmpresa);
        if (!$formaCobro) {
            echo json_encode(['ok' => false, 'error' => 'No hay una forma de cobro de tipo "Nuvei" activa y configurada para la empresa.']);
            return;
        }

        // El enlace de pago por WhatsApp solo aplica si la factura tiene saldo pendiente,
        // y siempre es por el valor total pendiente de pago (no admite cobro parcial).
        $saldo = $this->calcularSaldoPendienteTarjeta($factura, $idFactura);
        if ($saldo <= 0) {
            echo json_encode(['ok' => false, 'error' => 'Esta factura no tiene saldo pendiente de pago; no se puede enviar el enlace.']);
            return;
        }

        $montoCobrar = $saldo;

        // Evitar enviar un segundo enlace mientras hay uno pendiente reciente (15 min)
        $stPend = $this->db->prepare(
            "SELECT COUNT(*)
             FROM nuvei_transacciones
             WHERE id_empresa    = ?
               AND modulo        = 'factura_venta'
               AND id_referencia = ?
               AND estado        = 'pendiente'
               AND eliminado     = false
               AND created_at >= (CURRENT_TIMESTAMP - INTERVAL '15 minutes')"
        );
        $stPend->execute([$idEmpresa, $idFactura]);
        if ((int) $stPend->fetchColumn() > 0) {
            echo json_encode(['ok' => false, 'error' => 'Ya existe un enlace de pago pendiente enviado en los últimos 15 minutos. Espera a que el cliente lo complete o a que expire.']);
            return;
        }

        $nuvei  = new \App\Services\NuveiService($nvRepo);
        $numero = ($factura['establecimiento'] ?? '001') . '-' . ($factura['punto_emision'] ?? '001') . '-' . str_pad((string) ($factura['secuencial'] ?? ''), 9, '0', STR_PAD_LEFT);
        $descripcion = 'Factura ' . $numero;

        $host       = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $urlBaseAbs = $scheme . '://' . $host . rtrim(BASE_URL, '/');

        // Nuvei exige el correo del cliente en init_reference (user.email), aunque el
        // enlace se entregue por WhatsApp. Sin un correo válido la pasarela rechaza la
        // referencia, así que se valida antes de crear la transacción — mismo criterio
        // que prepararPagoNuveiAjax() (correo), pero aquí no hay dónde escribirlo a mano:
        // se toma el de la ficha del cliente.
        $correoCliente = trim($factura['cliente_email'] ?? '');
        if (!filter_var($correoCliente, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['ok' => false, 'error' => 'Nuvei necesita el correo del cliente para generar el enlace de pago, y este cliente no tiene uno válido registrado. Agrégalo en su ficha e inténtalo de nuevo.']);
            return;
        }

        try {
            $checkout = $nuvei->prepararCheckout($idEmpresa, [
                'monto'          => $montoCobrar,
                'descripcion'    => $descripcion,
                'modulo'         => 'factura_venta',
                'id_referencia'  => $idFactura,
                'id_cliente'     => (int) $factura['id_cliente'],
                'id_forma_cobro' => (int) $formaCobro['id'],
                'email'          => $correoCliente,
                'url_exito'      => null,
                'id_usuario'     => $idUsuario,
            ]);
        } catch (\InvalidArgumentException $ex) {
            \App\Services\ErrorLogService::registrar($ex, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $ex->getMessage()]);
            return;
        }

        if (empty($checkout['ok'])) {
            echo json_encode(['ok' => false, 'error' => $checkout['mensaje'] ?? 'No se pudo generar el enlace de pago.']);
            return;
        }

        $urlPago       = $urlBaseAbs . '/nuvei/pago/' . $checkout['dev_reference'];
        $nombreCliente = $factura['cliente_nombre'] ?? 'Cliente';
        $valoresVariables = [$nombreCliente, '$' . number_format($montoCobrar, 2), $descripcion, $urlPago];

        // Armar componentes de Meta: solo BODY (sin cabecera ni botones)
        $componentes   = json_decode($plantillaMeta['componentes'], true) ?? [];
        $apiComponents = [];
        $bodyTexto     = '';
        foreach ($componentes as $comp) {
            if (($comp['type'] ?? '') === 'BODY') {
                $bodyTexto = $comp['text'] ?? '';
                $parameters = array_map(fn($v) => ['type' => 'text', 'text' => (string) $v], $valoresVariables);
                $apiComponents[] = ['type' => 'body', 'parameters' => $parameters];
                break;
            }
        }

        $result = $whatsappService->sendTemplateMessage($idEmpresa, $telefono, $plantillaMeta['nombre'], $plantillaMeta['idioma'], $apiComponents);

        if (!$result['success']) {
            echo json_encode(['ok' => false, 'error' => 'Error enviando el enlace de pago: ' . $result['message']]);
            return;
        }

        // Guardar mensaje en BD para historial de chat/webhook (no detiene el flujo si falla)
        try {
            $metaMessageId = $result['data']['messages'][0]['id'] ?? null;
            $repoMsj = new \App\repositories\modulos\WhatsappMensajeRepository();
            $idChat  = $repoMsj->getOrCreateChat($idEmpresa, $telefono, $nombreCliente, 'Enlace de pago enviado', false);

            $templateTextGuardar = $bodyTexto;
            foreach ($valoresVariables as $idx => $val) {
                $templateTextGuardar = str_replace('{{' . ($idx + 1) . '}}', $val, $templateTextGuardar);
            }

            $repoMsj->saveMessage(
                $idEmpresa,
                $idChat,
                'OUT',
                $telefono,
                'template',
                [
                    'template'      => $plantillaMeta['nombre'],
                    'variables'     => $valoresVariables,
                    'template_text' => $templateTextGuardar,
                ],
                $metaMessageId,
                'sent'
            );
        } catch (\Throwable $ex) {
            error_log('Error guardando mensaje en BD: ' . $ex->getMessage());
        }

        echo json_encode([
            'ok'      => true,
            'mensaje' => 'Enlace de pago por $' . number_format($montoCobrar, 2) . ' enviado por WhatsApp al ' . $telefono,
        ]);
    }

    /**
     * Genera un RECIBO DE VENTA a partir de una factura.
     *  - Factura autorizada: no se toca; solo se emite el recibo.
     *  - Factura borrador: $accion = 'eliminar' (borra la factura) | 'dejar'.
     */
    public function generarReciboAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $id        = (int) ($_POST['id'] ?? 0);
        $accion    = trim((string) ($_POST['accion'] ?? 'dejar')); // 'dejar' | 'eliminar'
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        if (!$id) {
            echo json_encode(['ok' => false, 'mensaje' => 'ID requerido.']);
            exit;
        }
        if ($accion === 'eliminar') {
            $this->requireEliminar();
        }

        try {
            // empresa_config con el establecimiento DE LA FACTURA (el recibo sale por
            // el mismo punto de emisión), no con el primero de la empresa.
            $facturaOrigen = $this->repository->getPorId($id) ?? [];
            $empresaData   = $this->empresaParaFactura($idEmpresa, $facturaOrigen);

            $reciboService = new \App\Services\modulos\ReciboVentaService(
                new \App\repositories\modulos\ReciboVentaRepository(),
                new \App\Rules\modulos\ReciboVentaRules(),
                new \App\Services\LogSistemaService()
            );
            $res = $reciboService->generarReciboDesdeFactura($id, $idEmpresa, $idUsuario, $empresaData, $accion);

            $msg = !empty($res['factura_eliminada'])
                ? "Se emitió el recibo de venta {$res['numero_recibo']} y la factura en borrador fue eliminada."
                : "Se ha emitido el recibo de venta {$res['numero_recibo']}.";

            echo json_encode([
                'ok'                => true,
                'mensaje'           => $msg,
                'numero_recibo'     => $res['numero_recibo'],
                'id_recibo'         => $res['id_recibo'],
                'factura_eliminada' => (bool) $res['factura_eliminada'],
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => 'No se pudo generar el recibo: ' . $e->getMessage()]);
        }
        exit;
    }

    /**
     * Saldo a favor del cliente de una fila del listado (0 si no hay): cobros + notas de
     * crédito + retenciones por encima del total más notas de débito. Lo usan el badge del
     * listado (vista y filas AJAX) y las exportaciones, para que no se desalineen.
     */
    public static function saldoAFavorFila(array $r): float
    {
        if (($r['estado'] ?? '') === 'anulado') {
            return 0.0;
        }
        // total_trasladado: saldo a favor que ya se pasó al anticipo del cliente (deja de serlo aquí).
        return \App\Services\modulos\SaldoFavorVentaService::aFavor(
            (float) ($r['importe_total'] ?? 0) + (float) ($r['total_nd'] ?? 0)
            - (float) ($r['total_cobrado'] ?? 0) - (float) ($r['total_nc'] ?? 0) - (float) ($r['total_retencion'] ?? 0)
            + (float) ($r['total_trasladado'] ?? 0)
        );
    }

    /** Badge «Saldo a favor» del listado (reemplaza a «Pagada» cuando la factura está cobrada de más). */
    public static function badgeSaldoAFavor(float $aFavor): string
    {
        return '<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25" title="Cobros, retenciones y notas de crédito superan el total: saldo a favor del cliente de $'
            . number_format($aFavor, 2) . '">Saldo a favor</span>';
    }

    /**
     * Ícono «i» junto al estado de pago cuando la factura tiene notas de crédito cruzadas
     * (vacío si no tiene o si está anulada). El tooltip desglosa cómo se llega al saldo con
     * los mismos valores que ya trae la fila del listado: no agrega consultas. Lo usan la
     * vista y las filas AJAX, para que no se desalineen.
     */
    public static function iconoNotasCredito(array $r): string
    {
        $nc = (float) ($r['total_nc'] ?? 0);
        if (($r['estado'] ?? '') === 'anulado' || round($nc, 2) <= 0) {
            return '';
        }
        $total     = (float) ($r['importe_total'] ?? 0);
        $nd        = (float) ($r['total_nd'] ?? 0);
        $cobrado   = (float) ($r['total_cobrado'] ?? 0);
        $retencion = (float) ($r['total_retencion'] ?? 0);
        $aFavor    = self::saldoAFavorFila($r);
        $saldo     = max(0, $total - $cobrado - $nc - $retencion);

        $lineas = ['Cruzada con notas de crédito', 'Total factura: $' . number_format($total, 2)];
        if (round($nd, 2) > 0)        $lineas[] = 'Notas de débito: $' . number_format($nd, 2);
        $lineas[] = 'Notas de crédito: $' . number_format($nc, 2);
        if (round($retencion, 2) > 0) $lineas[] = 'Retenciones: $' . number_format($retencion, 2);
        $lineas[] = 'Cobros: $' . number_format($cobrado, 2);
        $lineas[] = $aFavor > 0
            ? 'Saldo a favor del cliente: $' . number_format($aFavor, 2)
            : 'Saldo: $' . number_format($saldo, 2);

        return ' <i class="bi bi-info-circle-fill text-info ms-1" style="cursor:help" title="'
            . htmlspecialchars(implode("\n", $lineas), ENT_QUOTES, 'UTF-8') . '"></i>';
    }

    /** Texto del estado de pago calculado (mismo criterio que el badge del listado). */
    private function estadoPagoTexto(array $r): string
    {
        if (($r['estado'] ?? '') === 'anulado') {
            return 'Anulado';
        }
        if (self::saldoAFavorFila($r) > 0) {
            return 'Saldo a favor';
        }
        $abonos = (float) ($r['total_cobrado'] ?? 0) + (float) ($r['total_nc'] ?? 0) + (float) ($r['total_retencion'] ?? 0);
        $saldo  = max(0, (float) ($r['importe_total'] ?? 0) - $abonos);
        if (round($saldo, 2) <= 0) return 'Pagada';
        if ($abonos > 0)    return 'Abonada';
        return 'Pendiente';
    }

    /** Filas del listado con los mismos filtros/orden de la vista, sin paginar. */
    private function filasParaExport(): array
    {
        $idEmpresa  = (int) $_SESSION['id_empresa'];
        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista($this->getRutaModulo());
        $buscar     = trim($_GET['b'] ?? '');
        // El enlace de exportar lleva el orden de pantalla en `orden=`; si se abre sin
        // parámetros, se respeta la preferencia guardada del usuario.
        $orden      = \App\Helpers\OrdenListado::leer($prefsVista, 'fecha_emision', 'DESC');
        $ordenCol   = \App\Helpers\OrdenListado::primeraCol($orden, 'fecha_emision');
        $ordenDir   = \App\Helpers\OrdenListado::primeraDir($orden, 'DESC');

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null;

        // perPage = 0 => sin LIMIT (todas las filas del filtro actual).
        $data = $this->repository->getListado($idEmpresa, $buscar, 1, 0, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden);
        return $data['rows'] ?? [];
    }

    /** Exporta el listado (con el filtro/orden actual) a PDF. */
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
                <div class="sub">Listado de Facturas de Venta &mdash; <?= date('d-m-Y H:i:s') ?></div>
                <table>
                    <thead>
                        <tr>
                            <th style="width:9%">Nº Factura</th>
                            <th style="width:7%">Fecha</th>
                            <th style="width:20%">Cliente</th>
                            <th style="width:9%">Identificación</th>
                            <th style="width:7%" class="r">Subtotal</th>
                            <th style="width:6%" class="r">Desc.</th>
                            <th style="width:6%" class="r">IVA</th>
                            <th style="width:7%" class="r">Total</th>
                            <th style="width:11%">Vendedor</th>
                            <th style="width:6%">Correo</th>
                            <th style="width:6%">Pago</th>
                            <th style="width:6%">Estado SRI</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $r):
                        $numero = ($r['establecimiento'] ?? '') . '-' . ($r['punto_emision'] ?? '') . '-' . ($r['secuencial'] ?? '');
                        $iva = max(0, (float) ($r['importe_total'] ?? 0) - (float) ($r['total_sin_impuestos'] ?? 0) - (float) ($r['total_ice'] ?? 0) - (float) ($r['propina'] ?? 0));
                    ?>
                        <tr>
                            <td><?= htmlspecialchars($numero) ?></td>
                            <td><?= !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '-' ?></td>
                            <td><?= htmlspecialchars((string) ($r['cliente_nombre'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string) ($r['cliente_ruc'] ?? '')) ?></td>
                            <td class="r"><?= number_format((float) ($r['total_sin_impuestos'] ?? 0), 2) ?></td>
                            <td class="r"><?= number_format((float) ($r['total_descuento'] ?? 0), 2) ?></td>
                            <td class="r"><?= number_format($iva, 2) ?></td>
                            <td class="r"><?= number_format((float) ($r['importe_total'] ?? 0), 2) ?></td>
                            <td><?= htmlspecialchars((string) ($r['vendedor_nombre'] ?? '-')) ?></td>
                            <td><?= ucfirst((string) ($r['estado_correo'] ?? 'pendiente')) ?></td>
                            <td><?= $this->estadoPagoTexto($r) ?></td>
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
            $html2pdf->output('Facturas_venta_' . date('Ymd_His') . '.pdf', 'D');
            exit;
        } catch (\Throwable $e) {
            header('Content-Type: text/html');
            echo 'Error al generar PDF: ' . $e->getMessage();
            exit;
        }
    }

    /** Exporta el listado (con el filtro/orden actual) a Excel. */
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

            $headers = ['Nº Factura', 'Fecha', 'Cliente', 'Identificación', 'Subtotal', 'Descuento',
                        'IVA', 'ICE', 'Propina', 'Total', 'Saldo', 'Vendedor', 'Usuario', 'Observaciones',
                        'Correo', 'Pago', 'Estado SRI'];

            $exportData = [];
            foreach ($rows as $r) {
                $numero = ($r['establecimiento'] ?? '') . '-' . ($r['punto_emision'] ?? '') . '-' . ($r['secuencial'] ?? '');
                $iva = max(0, (float) ($r['importe_total'] ?? 0) - (float) ($r['total_sin_impuestos'] ?? 0) - (float) ($r['total_ice'] ?? 0) - (float) ($r['propina'] ?? 0));

                // Mismo cálculo que la columna "Saldo" del listado principal: anulada
                // siempre muestra 0 (no tiene saldo pendiente que cobrar).
                $importeTotal = (float) ($r['importe_total'] ?? 0);
                $cobrado      = (float) ($r['total_cobrado'] ?? 0);
                $nc           = (float) ($r['total_nc'] ?? 0);
                $retencion    = (float) ($r['total_retencion'] ?? 0);
                $saldo        = ((string) ($r['estado'] ?? '')) === 'anulado'
                    ? 0.0
                    : max(0, $importeTotal - $cobrado - $nc - $retencion);

                $exportData[] = [
                    $numero,
                    !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '-',
                    (string) ($r['cliente_nombre'] ?? ''),
                    (string) ($r['cliente_ruc'] ?? ''),
                    number_format((float) ($r['total_sin_impuestos'] ?? 0), 2, '.', ''),
                    number_format((float) ($r['total_descuento'] ?? 0), 2, '.', ''),
                    number_format($iva, 2, '.', ''),
                    number_format((float) ($r['total_ice'] ?? 0), 2, '.', ''),
                    number_format((float) ($r['propina'] ?? 0), 2, '.', ''),
                    number_format($importeTotal, 2, '.', ''),
                    number_format($saldo, 2, '.', ''),
                    (string) ($r['vendedor_nombre'] ?? '-'),
                    (string) ($r['usuario_nombre'] ?? '-'),
                    (string) ($r['observaciones'] ?? ''),
                    ucfirst((string) ($r['estado_correo'] ?? 'pendiente')),
                    $this->estadoPagoTexto($r),
                    ucfirst((string) ($r['estado'] ?? '')),
                ];
            }

            $reportService = new \App\Services\ReportService();
            $reportService->exportToExcel('Facturas_de_Venta', $headers, $exportData, 'Facturas de Venta', $nombreEmpresa);
            exit;
        } catch (\Throwable $e) {
            header('Content-Type: text/html');
            echo 'Error al generar Excel: ' . $e->getMessage();
            exit;
        }
    }

    /**
     * Relaciones de la factura con otros módulos (proforma, etc.) que tengan datos.
     * Devuelve solo las relaciones aplicables, para armar pestañas dinámicas.
     */
    public function getRelacionesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        if (!$id) {
            echo json_encode(['ok' => true, 'relaciones' => []]);
            exit;
        }

        $factura = $this->repository->getPorId($id);
        if (!$factura || (int) ($factura['id_empresa'] ?? 0) !== $idEmpresa) {
            echo json_encode(['ok' => false, 'relaciones' => []]);
            exit;
        }

        $svc = new \App\Services\modulos\FacturaRelacionesService();
        echo json_encode(['ok' => true, 'relaciones' => $svc->getRelaciones($factura, $idEmpresa)]);
        exit;
    }

    public function getClientesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        // Buscador del modal: dispara con cada tecla. Suelta el candado de la sesión para
        // que las demás peticiones del usuario no hagan fila detrás de la búsqueda.
        $this->liberarSesion();

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar = trim($_GET['q'] ?? '');

        $repo = new \App\repositories\modulos\ClienteRepository();
        // soloActivos = true: no ofrecer clientes inactivos al facturar.
        $result = $repo->getListado($idEmpresa, $buscar, 1, 10, 'nombre', 'ASC', null, true);

        echo json_encode(['ok' => true, 'data' => $result['rows']]);
        exit;
    }

    public function getProductosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        // Igual que el buscador de clientes: una petición por tecla, sin candado de sesión.
        $this->liberarSesion();

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar = trim($_GET['q'] ?? '');

        $repo = new \App\repositories\modulos\ProductoRepository();
        $result = $repo->getListado($idEmpresa, $buscar, 1, 15, 'nombre', 'ASC', null, 'venta', true);

        // Precios adicionales y variantes EN LOTE: dos consultas para los 15
        // resultados en vez de dos por producto. El buscador dispara con cada
        // tecla, así que es donde más se acumulan los viajes a la base.
        $idsProd    = array_column($result['rows'], 'id');
        $preciosMap = $repo->getPreciosPorProductos($idsProd, $idEmpresa);
        $variantMap = $repo->getVariantesPorProductos($idsProd, $idEmpresa);

        // Saldo (stock) del producto en la bodega de la cabecera, para mostrarlo en el
        // buscador. Solo aplica a bienes inventariables y solo si la vista mandó bodega
        // (la vista es la que conoce la config final de la empresa/establecimiento:
        // si "La facturación afecta al inventario" está apagada no hay bodega ni saldo).
        // Una sola consulta para los 15 resultados: no se puede pedir producto a producto.
        $idBodega = (int) ($_GET['id_bodega'] ?? 0);
        $idVenta  = (int) ($_GET['id_venta'] ?? 0);
        $stockMap = [];
        if ($idBodega > 0) {
            $idsInventariables = [];
            foreach ($result['rows'] as $p) {
                if ($this->esProductoInventariable($p)) {
                    $idsInventariables[] = (int) $p['id'];
                }
            }
            if (!empty($idsInventariables)) {
                $repoInv  = new \App\repositories\modulos\InventarioRepository();
                $stockMap = $repoInv->getStockActualPorProductos(
                    $idsInventariables,
                    $idBodega,
                    $idEmpresa,
                    $idVenta > 0 ? $idVenta : null,
                    $idVenta > 0 ? 'factura_venta' : null
                );
            }
        }

        $rows = array_map(function ($p) use ($preciosMap, $variantMap, $idBodega, $stockMap) {
            $p['precios_lista'] = $preciosMap[(int)$p['id']] ?? [];
            $p['variantes']     = $variantMap[(int)$p['id']] ?? [];
            $p['stock_bodega']  = ($idBodega > 0 && $this->esProductoInventariable($p))
                ? (float) ($stockMap[(int)$p['id']] ?? 0)
                : null;
            return $p;
        }, $result['rows']);

        echo json_encode(['ok' => true, 'data' => $rows]);
        exit;
    }

    /**
     * Productos similares con saldo en la bodega de la factura, para cuando el producto
     * elegido no tiene stock (misma categoría primero, luego marca y nombre parecido).
     * GET id_producto, id_bodega, id_venta (opcional: excluye lo ya consumido por esta factura).
     */
    public function productosSimilaresAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        $this->liberarSesion();
        try {
            $idEmpresa  = (int) $_SESSION['id_empresa'];
            $idProducto = (int) ($_GET['id_producto'] ?? 0);
            $idBodega   = (int) ($_GET['id_bodega'] ?? 0);
            $idVenta    = (int) ($_GET['id_venta'] ?? 0);
            if (!$idProducto || !$idBodega) {
                echo json_encode(['ok' => true, 'data' => []]);
                exit;
            }
            // equivalentes / similares: Empresa → Facturación → "Mostrar equivalencias" y
            // "Mostrar sugerencias de productos similares" (la vista manda lo configurado).
            $rows = (new \App\Services\modulos\ProductosSimilaresService())
                ->buscar($idProducto, $idEmpresa, $idBodega, $idVenta ?: null, 'factura_venta', 8,
                    ($_GET['equivalentes'] ?? '0') === '1',
                    ($_GET['similares'] ?? '0') === '1');
            echo json_encode(['ok' => true, 'data' => $rows]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'data' => [], 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Bien que afecta al inventario: mismo criterio que usa la vista para decidir si la
     * fila maneja lote/caducidad/stock (inventariable y tipo_produccion != '02' = servicio).
     */
    private function esProductoInventariable(array $p): bool
    {
        $inv = $p['inventariable'] ?? false;
        $esInventariable = ($inv === true || $inv === 'true' || $inv === 't' || $inv == 1);
        return $esInventariable && (string) ($p['tipo_produccion'] ?? '') !== '02';
    }

    public function eliminarAjax(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');

        $id        = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        // Nivel 3 (superadmin) puede eliminar una factura fuera de borrador — excepción
        // explícita a la regla general; FacturaVentaService::eliminar() hace la verificación
        // real (esto es solo para no bloquear la petición acá con el mensaje genérico).
        $esSuperAdmin = (int) ($_SESSION['nivel'] ?? 1) === 3;

        if (!$id) {
            echo json_encode(['ok' => false, 'mensaje' => 'ID requerido.']);
            exit;
        }

        $factura = $this->repository->getPorId($id);
        if (!$factura || (int)($factura['id_empresa'] ?? 0) !== $idEmpresa) {
            echo json_encode(['ok' => false, 'mensaje' => 'Factura no encontrada.']);
            exit;
        }
        if (($factura['estado'] ?? '') !== 'borrador' && !$esSuperAdmin) {
            echo json_encode(['ok' => false, 'mensaje' => 'Solo se pueden eliminar facturas en estado borrador.']);
            exit;
        }

        $db = \App\core\Database::getConnection();
        $db->beginTransaction();
        try {
            $this->service->eliminar($id, $idEmpresa, $idUsuario, $esSuperAdmin);
            $db->commit();
            echo json_encode(['ok' => true, 'mensaje' => 'Factura eliminada correctamente.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            if ($db->inTransaction()) $db->rollBack();
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Restaura una factura eliminada en borrador con su mismo número (p. ej. una NO AUTORIZADA
     * por el SRI que se eliminó: su número quedó quemado y solo esa factura puede usarlo).
     * Solo el superadministrador (nivel 3): revivir un documento eliminado que ya pasó por el
     * SRI es una excepción que se decide caso por caso, no una acción del día a día.
     */
    public function restaurarAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        if ((int) ($_SESSION['nivel'] ?? 1) !== 3) {
            echo json_encode(['ok' => false, 'mensaje' => 'Solo el superadministrador puede restaurar una factura eliminada.']);
            exit;
        }

        $id = (int) ($_POST['id'] ?? 0);
        if (!$id) {
            echo json_encode(['ok' => false, 'mensaje' => 'ID requerido.']);
            exit;
        }
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        try {
            // Nivel 3 ve todo (CLAUDE.md §6): sin filtro de registros propios.
            $res = $this->service->restaurar($id, $idEmpresa, $idUsuario, null);
            echo json_encode(['ok' => true, 'id' => $res['id'], 'mensaje' => "Factura {$res['numero']} restaurada como borrador."]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function getLotesAjax(): void
    {
        $this->requireLeer();
        // Solo lee: al abrir un borrador se pide una vez por línea, y con la sesión
        // tomada esas peticiones iban de una en una (y congelaban el resto de la app).
        $this->liberarSesion();
        header('Content-Type: application/json');

        $idEmpresa  = (int) $_SESSION['id_empresa'];
        $idProducto = (int) ($_GET['id_producto'] ?? 0);
        $idBodega   = (int) ($_GET['id_bodega'] ?? 0);
        $idVenta    = (int) ($_GET['id_venta'] ?? 0);

        if (!$idProducto || !$idBodega) {
            echo json_encode(['ok' => false, 'mensaje' => 'Faltan parámetros']);
            exit;
        }

        $repoInv = new \App\repositories\modulos\InventarioRepository();
        $excludeId   = ($idVenta > 0 ? $idVenta : null);
        $excludeTipo = ($idVenta > 0 ? 'factura_venta' : null);
        
        $lotes = $repoInv->getLotesDisponibles($idProducto, $idBodega, $idEmpresa, $excludeId, $excludeTipo);
        $stockTotal = $repoInv->getStockActual($idProducto, $idBodega, $idEmpresa, $excludeId, $excludeTipo);

        echo json_encode([
            'ok' => true,
            'data' => $lotes,
            'stock_total' => $stockTotal
        ]);
        exit;
    }

    /**
     * getLotesAjax() para todas las líneas de una factura en UNA petición: al abrir
     * un borrador de cientos de ítems se hacía una petición por línea. Recibe
     * `pares` = JSON [[id_producto, id_bodega], …] y devuelve
     * data["idProducto_idBodega"] = {data, stock_total}, con el mismo formato de
     * getLotesAjax(). Solo lee.
     */
    public function getLotesVariosAjax(): void
    {
        $this->requireLeer();
        $this->liberarSesion();
        header('Content-Type: application/json');

        $pares = json_decode((string) ($_POST['pares'] ?? '[]'), true);
        if (!is_array($pares) || count($pares) > 2000) {
            echo json_encode(['ok' => false, 'mensaje' => 'Parámetros inválidos']);
            exit;
        }
        $pares = array_values(array_filter(array_map(
            fn($x) => is_array($x) && count($x) === 2 ? [(int) $x[0], (int) $x[1]] : null,
            $pares
        )));

        $idVenta = (int) ($_POST['id_venta'] ?? 0);
        $data = (new \App\repositories\modulos\InventarioRepository())->getLotesDisponiblesVarios(
            $pares,
            (int) $_SESSION['id_empresa'],
            $idVenta > 0 ? $idVenta : null,
            $idVenta > 0 ? 'factura_venta' : null
        );

        echo json_encode(['ok' => true, 'data' => (object) $data]);
        exit;
    }





    public function enviarSriAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $id        = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        if (!$id) {
            echo json_encode(['ok' => false, 'mensaje' => 'ID requerido.']);
            exit;
        }

        // Soltar el candado de la sesión antes de esperar al SRI (y al correo): si no, las
        // demás peticiones del usuario hacen fila hasta que responda.
        $this->liberarSesion();

        try {
            $envioService = new \App\Services\Sri\SriEnvioService();
            $resultado    = $envioService->enviarFacturaVenta($id, $idEmpresa, $idUsuario);

            echo json_encode([
                'ok'                  => $resultado['ok'],
                'estado'              => $resultado['estado'],
                'estado_correo'       => $resultado['estado_correo'] ?? null,
                'mensaje'             => $resultado['mensaje'],
                'numero_autorizacion' => $resultado['numero_autorizacion'] ?? '',
                'fecha_autorizacion'  => $resultado['fecha_autorizacion']  ?? '',
                'errores'             => $resultado['errores'] ?? [],
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            // Registrar error en el log SRI antes de responder
            try {
                $repo = new \App\repositories\modulos\FacturaVentaRepository();
                $cab  = $repo->getPorId($id);
                if ($cab && (int)$cab['id_empresa'] === $idEmpresa) {
                    (new \App\models\SriEnvioLog())->registrar([
                        'id_empresa'      => $idEmpresa,
                        'tipo_comprobante'=> 'factura_venta',
                        'id_comprobante'  => $id,
                        'clave_acceso'    => $cab['clave_acceso'] ?? null,
                        'tipo_ambiente'   => $cab['tipo_ambiente'] ?? '1',
                        'accion'          => 'error',
                        'estado_sri'      => 'ERROR',
                        'mensaje'         => $e->getMessage(),
                        'created_by'      => $idUsuario,
                    ]);
                }
            } catch (\Throwable) {}
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function getHistorialSriAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $tipo      = $_GET['tipo'] ?? 'factura_venta';

        if (!$id) { echo json_encode(['ok' => false, 'data' => []]); exit; }

        $logs = (new \App\models\SriEnvioLog())->getPorComprobante($tipo, $id, $idEmpresa);
        echo json_encode(['ok' => true, 'data' => $logs]);
        exit;
    }

    public function eliminarLogSriAjax(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');

        $idLog     = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        if (!$idLog) { echo json_encode(['ok' => false, 'mensaje' => 'ID requerido.']); exit; }

        $model = new \App\models\SriEnvioLog();
        $log   = $model->getPorId($idLog, $idEmpresa);

        if (!$log) {
            echo json_encode(['ok' => false, 'mensaje' => 'Registro no encontrado.']);
            exit;
        }
        if ($log['tipo_ambiente'] !== '1') {
            echo json_encode(['ok' => false, 'mensaje' => 'Los registros de ambiente de producción no se pueden eliminar.']);
            exit;
        }

        echo json_encode(['ok' => $model->eliminar($idLog, $idEmpresa)]);
        exit;
    }

    public function exportarXmlAjax(): void
    {
        $this->requireLeer();

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        if (!$id) { http_response_code(400); echo 'ID requerido'; exit; }

        try {
            $factura = $this->repository->getPorId($id);
            if (!$factura || (int)($factura['id_empresa'] ?? 0) !== $idEmpresa) {
                http_response_code(404); echo 'Factura no encontrada'; exit;
            }

            $numero   = ($factura['establecimiento'] ?? '001') . '-'
                      . ($factura['punto_emision']   ?? '001') . '-'
                      . str_pad((string)($factura['secuencial'] ?? ''), 9, '0', STR_PAD_LEFT);
            $filename = 'factura_' . $numero . '.xml';

            // Servir desde detalle_xml si ya está persistido
            if (!empty($factura['detalle_xml'])) {
                \App\Helpers\XmlAutorizadoSri::descargar($factura['detalle_xml'], $filename);
                exit;
            }

            // Fallback: regenerar, persistir y servir
            $detalles = $this->repository->getDetalles($id);
            // Impuestos EN LOTE: una sola consulta para todas las líneas, en vez
            // de una por línea. Con la base en un servidor remoto, un documento
            // largo pagaba un viaje de red por cada ítem.
            $impuestosPorDetalle = $this->repository->getImpuestosPorDetalles(array_column($detalles, 'id'));
            foreach ($detalles as &$d) {
                $d['impuestos'] = $impuestosPorDetalle[(int) $d['id']] ?? [];
            }
            unset($d);

            $pagos         = $this->repository->getPagos($id);
            $infoAdicional = $this->repository->getInfoAdicional($id);

            // Config del establecimiento de la factura: sin ella el XML regenerado
            // salía siempre con 2 decimales (la config ya no vive en `empresas`).
            $empresa = $this->empresaParaFactura($idEmpresa, $factura);

            // Dirección del establecimiento (fallback: empresa.direccion)
            $dirEstablecimiento = null;
            if (!empty($factura['id_establecimiento'])) {
                try {
                    $estRepo = new \App\repositories\modulos\EmpresaRepository();
                    foreach ($estRepo->getEstablecimientos($idEmpresa) as $est) {
                        if ((int)$est['id'] === (int)$factura['id_establecimiento']) {
                            $dirEstablecimiento = $est['direccion'] ?? null;
                            break;
                        }
                    }
                } catch (\Throwable $e) {
                    // Usa empresa.direccion como fallback
                }
            }

            $xmlService = new \App\Services\Xml\XmlFacturaVentaService();
            $xmlString  = $xmlService->generar($factura, $detalles, $pagos, $infoAdicional, $empresa, $dirEstablecimiento);

            // Persistir para futuras descargas
            try {
                $this->repository->updateDetalleXml($id, $xmlString);
            } catch (\Throwable $e) {
                error_log('[FacturaVenta] No se pudo persistir detalle_xml en fallback: ' . $e->getMessage());
            }

            \App\Helpers\XmlAutorizadoSri::descargar($xmlString, $filename);
        } catch (\Throwable $e) {
            http_response_code(500); echo 'Error al generar XML: ' . $e->getMessage();
        }
        exit;
    }

    public function exportarExcelAjax(): void
    {
        $this->requireLeer();

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        if (!$id) { http_response_code(400); echo 'ID requerido'; exit; }

        try {
            $factura = $this->repository->getPorId($id);
            if (!$factura || (int)($factura['id_empresa'] ?? 0) !== $idEmpresa) {
                http_response_code(404); echo 'Factura no encontrada'; exit;
            }

            $detalles = $this->repository->getDetalles($id);
            $pagos    = $this->repository->getPagos($id);

            $empresaModel = new \App\models\Empresa();
            $empresa      = $empresaModel->getPorId($idEmpresa) ?? [];

            $numero = ($factura['establecimiento'] ?? '001') . '-'
                    . ($factura['punto_emision']   ?? '001') . '-'
                    . str_pad((string)($factura['secuencial'] ?? ''), 9, '0', STR_PAD_LEFT);

            require_once MVC_ROOT . '/vendor/autoload.php';

            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Factura');

            $sheet->setCellValue('A1', strtoupper((string)($empresa['nombre'] ?? '')));
            $sheet->mergeCells('A1:F1');
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);

            $sheet->setCellValue('A2', 'FACTURA DE VENTA N.° ' . $numero);
            $sheet->mergeCells('A2:F2');
            $sheet->getStyle('A2')->getFont()->setBold(true);

            $fecha = !empty($factura['fecha_emision']) ? date('d-m-Y', strtotime((string)$factura['fecha_emision'])) : '';
            $sheet->setCellValue('A3', 'Fecha: ' . $fecha);
            $sheet->setCellValue('C3', 'Cliente: ' . (string)($factura['cliente_nombre'] ?? ''));
            $sheet->setCellValue('A4', 'Identificación: ' . (string)($factura['cliente_ruc'] ?? ''));
            $sheet->setCellValue('C4', 'Estado: ' . ucfirst((string)($factura['estado'] ?? '')));

            $headerRow = 6;
            $headers = ['Código', 'Descripción', 'Cantidad', 'P. Unitario', 'Descuento', 'Subtotal'];
            $col = 'A';
            foreach ($headers as $h) {
                $sheet->setCellValue($col . $headerRow, $h);
                $col++;
            }
            $headerStyle = [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '3C465A']],
            ];
            $sheet->getStyle('A' . $headerRow . ':F' . $headerRow)->applyFromArray($headerStyle);

            $row = $headerRow + 1;
            foreach ($detalles as $d) {
                $sheet->setCellValueExplicit('A' . $row, (string)($d['codigo_principal'] ?? $d['producto_codigo'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValueExplicit('B' . $row, (string)($d['descripcion'] ?? $d['producto_nombre'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValue('C' . $row, (float)($d['cantidad'] ?? 0));
                $sheet->setCellValue('D' . $row, (float)($d['precio_unitario'] ?? 0));
                $sheet->setCellValue('E' . $row, (float)($d['descuento'] ?? 0));
                $sheet->setCellValue('F' . $row, (float)($d['precio_total_sin_impuesto'] ?? 0));
                $row++;
            }

            $sheet->getStyle('C' . ($headerRow + 1) . ':F' . ($row - 1))->getNumberFormat()->setFormatCode('#,##0.00');

            $subtotal = (float)($factura['total_sin_impuestos'] ?? 0);
            $descuentoTotal = (float)($factura['total_descuento'] ?? 0);
            $ice = (float)($factura['total_ice'] ?? 0);
            $propina = (float)($factura['propina'] ?? 0);
            $total = (float)($factura['importe_total'] ?? 0);
            $iva = $total - $subtotal + $descuentoTotal - $ice - $propina;

            $row += 1;
            $totales = [
                'Subtotal sin impuestos' => $subtotal,
                'Descuento' => $descuentoTotal,
                'IVA' => $iva,
            ];
            if ($ice > 0) $totales['ICE'] = $ice;
            if ($propina > 0) $totales['Propina'] = $propina;
            $totales['TOTAL'] = $total;

            foreach ($totales as $label => $valor) {
                $sheet->setCellValue('E' . $row, $label);
                $sheet->getStyle('E' . $row)->getFont()->setBold(true);
                $sheet->setCellValue('F' . $row, $valor);
                $sheet->getStyle('F' . $row)->getNumberFormat()->setFormatCode('#,##0.00');
                $row++;
            }

            if (!empty($pagos)) {
                $row += 1;
                $sheet->setCellValue('A' . $row, 'Forma de pago');
                $sheet->getStyle('A' . $row)->getFont()->setBold(true);
                $row++;
                foreach ($pagos as $p) {
                    $sheet->setCellValue('A' . $row, (string)($p['nombre_forma_pago'] ?? ''));
                    $sheet->setCellValue('C' . $row, (float)($p['total'] ?? $p['valor'] ?? 0));
                    $sheet->getStyle('C' . $row)->getNumberFormat()->setFormatCode('#,##0.00');
                    $row++;
                }
            }

            foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $c) {
                $sheet->getColumnDimension($c)->setAutoSize(true);
            }

            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $nombre = 'Factura_' . $numero . '.xlsx';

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

    // ── Anulación en el SRI desde el botón Anular (docs/diseno/anulacion-sri-fase1.md) ──

    /**
     * Qué hace el botón Anular con esta factura: solo_sistema (como antes) | sri_y_sistema |
     * completar_sistema | sin_permiso_sri | sin_credenciales | en_curso | bloqueado.
     * Rápido: no abre el portal (solo consulta el webservice de autorización).
     */
    public function prepararAnulacionAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');
        $id = (int) ($_POST['id'] ?? 0);
        if (!$id) {
            echo json_encode(['ok' => false, 'mensaje' => 'ID requerido.']);
            exit;
        }
        session_write_close();
        try {
            $svc = \App\Services\Sri\SriAnulacionService::crear();
            $res = $svc->modo(
                \App\Services\Sri\SriAnulacionService::documento('factura_venta'),
                $id,
                (int) $_SESSION['id_empresa'],
                (int) $_SESSION['id_usuario'],
                (int) ($_SESSION['nivel'] ?? 1),
                $this->idUsuarioFiltroAnulacion()
            );
            echo json_encode(['ok' => true] + $res);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Anula la factura en el SRI y luego en el sistema. Responde en líneas JSON:
     * {type:'progress', pct, message} mientras trabaja y al final {type:'finish', ...}.
     * Sigue aunque el usuario cierre la pestaña: la solicitud tiene que terminar.
     */
    public function anularEnSriAjax(): void
    {
        $this->requireActualizar();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Content-Type: application/json');
            echo json_encode(['type' => 'finish', 'ok' => false, 'mensaje' => 'Método no permitido.']);
            exit;
        }
        $id        = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $nivel     = (int) ($_SESSION['nivel'] ?? 1);
        $filtro    = $this->idUsuarioFiltroAnulacion();
        $token     = (string) ($_POST['token_guardado'] ?? '');
        $correo    = trim((string) ($_POST['correo_receptor'] ?? '')) ?: null;
        session_write_close();

        ignore_user_abort(true);
        @set_time_limit(300);
        @ini_set('zlib.output_compression', '0');
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: application/x-ndjson; charset=utf-8');
        header('Cache-Control: no-cache');
        header('X-Accel-Buffering: no');

        $enviar = function (array $obj): void {
            echo json_encode($obj, JSON_UNESCAPED_UNICODE) . "\n";
            @flush();
        };

        if (!$id) {
            $enviar(['type' => 'finish', 'ok' => false, 'mensaje' => 'ID requerido.']);
            exit;
        }
        try {
            $res = \App\Services\Sri\SriAnulacionService::crear()->solicitar(
                \App\Services\Sri\SriAnulacionService::documento('factura_venta'),
                $id, $idEmpresa, $idUsuario, $nivel, $filtro, $token, $correo,
                fn(int $pct, string $msg) => $enviar(['type' => 'progress', 'pct' => $pct, 'message' => $msg])
            );
            $enviar(['type' => 'finish'] + $res);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $enviar(['type' => 'finish', 'ok' => false, 'estado' => 'error', 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /** Historial de solicitudes de anulación en el SRI de la factura (pestaña SRI). */
    public function historialAnulacionSriAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        $id = (int) ($_GET['id'] ?? 0);
        try {
            $rows = \App\Services\Sri\SriAnulacionService::crear()->historial('factura_venta', $id, (int) $_SESSION['id_empresa']);
            foreach ($rows as &$r) {
                foreach (['created_at', 'enviado_at', 'confirmado_at'] as $c) {
                    $r[$c] = !empty($r[$c]) ? date('d-m-Y H:i:s', strtotime((string) $r[$c])) : '';
                }
            }
            unset($r);
            echo json_encode([
                'ok'          => true,
                'historial'   => $rows,
                'habilitada'  => \App\Services\Sri\SriAnulacionService::habilitacion() !== 'off',
                'credenciales'=> (new \App\Rules\SriAnulacionRules())->credencialesUsables(
                    (new \App\models\SriConfigDescarga())->getPorEmpresa((int) $_SESSION['id_empresa'])
                ),
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'historial' => []]);
        }
        exit;
    }

    /** Registros propios (§6): sin acceso total, el id del usuario; con acceso total, null. */
    private function idUsuarioFiltroAnulacion(): ?int
    {
        return empty($this->getPermisos()['todo']) ? (int) $_SESSION['id_usuario'] : null;
    }

    public function anularAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $id        = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        // Motivo de la excepción cuando un superadmin anula saltándose una regla
        // de normativa SRI (Consumidor Final / plazo del día 7) — el frontend
        // solo lo envía en ese caso; se guarda en Observaciones para que quede
        // constancia de por qué se hizo. Sin verificación de permiso extra aquí
        // a propósito: si alguien más lo manda, es solo una nota de texto.
        $observacionExcepcion = trim((string) ($_POST['observacion_excepcion'] ?? ''));

        if (!$id) {
            echo json_encode(['ok' => false, 'mensaje' => 'ID requerido.']);
            exit;
        }

        // Las reglas (Consumidor Final / plazo del día 7) las impone el Service: fuera de ellas
        // solo el superadmin y con motivo.
        $esSuperAdmin = (int) ($_SESSION['nivel'] ?? 1) === 3;

        try {
            $omitidas = $this->service->anular($id, $idEmpresa, $idUsuario, true, $observacionExcepcion !== '' ? $observacionExcepcion : null, $esSuperAdmin);
            echo json_encode([
                'ok' => true,
                'fuera_de_reglas' => $omitidas !== [],
                'mensaje' => $omitidas !== []
                    ? 'Factura anulada FUERA de las reglas de anulación del SRI (' . implode(' ', $omitidas) . ') '
                        . 'El motivo quedó en Observaciones y en la auditoría. Inventario reintegrado.'
                    : 'Factura anulada correctamente e inventario reintegrado.',
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function getNotasCreditoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $numero    = $_GET['numero'] ?? '';
        $idEmpresa = (int) $_SESSION['id_empresa'];

        if (empty($numero)) {
            echo json_encode(['ok' => false, 'mensaje' => 'Número de factura requerido']);
            exit;
        }

        $repoNC = new \App\Repositories\modulos\NotaCreditoRepository();
        $notas  = $repoNC->getPorDocumentoModificado($numero, $idEmpresa);

        echo json_encode(['ok' => true, 'data' => $notas]);
        exit;
    }

    public function getNotasDebitoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $numero    = $_GET['numero'] ?? '';
        $idEmpresa = (int) $_SESSION['id_empresa'];

        if (empty($numero)) {
            echo json_encode(['ok' => false, 'mensaje' => 'Número de factura requerido']);
            exit;
        }

        $repoND = new \App\repositories\modulos\NotaDebitoRepository();
        $notas  = $repoND->getPorDocumentoModificado($numero, $idEmpresa);

        echo json_encode(['ok' => true, 'data' => $notas]);
        exit;
    }

    public function getGuiasAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $numero    = $_GET['numero'] ?? '';
        $idEmpresa = (int) $_SESSION['id_empresa'];

        if (empty($numero)) {
            echo json_encode(['ok' => false, 'mensaje' => 'Número de factura requerido']);
            exit;
        }

        $repoGR = new \App\Repositories\modulos\GuiaRemisionRepository();
        $guias  = $repoGR->getPorDocumentoSustento($numero, $idEmpresa);

        echo json_encode(['ok' => true, 'data' => $guias]);
        exit;
    }

    public function descargarXmlOriginalAjax(): void
    {
        $this->requireLeer();

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        if (!$id) { http_response_code(400); echo 'ID requerido'; exit; }

        $factura = $this->repository->getPorId($id);
        if (!$factura || (int)($factura['id_empresa'] ?? 0) !== $idEmpresa) {
            http_response_code(404); echo 'Factura no encontrada'; exit;
        }

        $xmlContent = $factura['detalle_xml'] ?? '';
        if (empty($xmlContent)) {
            http_response_code(404); echo 'Sin XML almacenado para esta factura'; exit;
        }

        $numero   = ($factura['establecimiento'] ?? '001') . '-'
                  . ($factura['punto_emision']   ?? '001') . '-'
                  . str_pad((string)($factura['secuencial'] ?? ''), 9, '0', STR_PAD_LEFT);
        $filename = 'factura_' . $numero . '.xml';

        \App\Helpers\XmlAutorizadoSri::descargar($xmlContent, $filename);
        exit;
    }

    public function countBorradoresAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $db  = \App\core\Database::getConnection();
            $sql = "SELECT COUNT(*) FROM ventas_cabecera
                    WHERE id_empresa = :id_empresa AND estado = 'borrador' AND eliminado = false AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)";
            $st  = $db->prepare($sql);
            $st->execute([':id_empresa' => $idEmpresa]);
            $count = (int) $st->fetchColumn();
            echo json_encode(['ok' => true, 'count' => $count]);
        } catch (\Throwable $e) {
            echo json_encode(['ok' => false, 'count' => 0]);
        }
        exit;
    }

    public function getCobrosVinculadosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        if (!$id) {
            echo json_encode(['ok' => false, 'mensaje' => 'ID de factura requerido.']);
            exit;
        }

        try {
            $db = \App\core\Database::getConnection();

            // Verificar que la factura pertenece a la empresa
            $stFact = $db->prepare(
                "SELECT id, importe_total, establecimiento, punto_emision, secuencial
                 FROM ventas_cabecera
                 WHERE id = ? AND id_empresa = ? AND eliminado = false"
            );
            $stFact->execute([$id, $idEmpresa]);
            $factura = $stFact->fetch(\PDO::FETCH_ASSOC);

            if (!$factura) {
                echo json_encode(['ok' => false, 'mensaje' => 'Factura no encontrada.']);
                exit;
            }

            // Número de factura formateado (el mismo formato usado en num_doc_modificado y num_doc_sustento)
            $numeroFactura = $factura['establecimiento'] . '-'
                           . $factura['punto_emision']   . '-'
                           . $factura['secuencial'];

            // ── Cobros vinculados ──────────────────────────────────────────────────
            $sqlCobros = "SELECT ic.id, ic.numero_ingreso, ic.fecha_emision, ic.monto_total,
                                 ic.estado, ic.observaciones,
                                 id2.monto_cobrado,
                                 u.nombre AS usuario_nombre,
                                 STRING_AGG(DISTINCT efp.nombre, ', ') AS formas_cobro
                          FROM ingresos_detalle id2
                          INNER JOIN ingresos_cabecera  ic  ON id2.id_ingreso    = ic.id
                          LEFT  JOIN usuarios           u   ON ic.id_usuario     = u.id
                          LEFT  JOIN ingresos_pagos     ip  ON ip.id_ingreso     = ic.id
                          LEFT  JOIN empresa_formas_pago efp ON efp.id           = ip.id_forma_cobro
                          WHERE id2.tipo_documento           = 'FACTURA'
                            AND id2.id_referencia_documento  = ?
                            AND ic.id_empresa                = ?
                            AND ic.eliminado                 = false
                          GROUP BY ic.id, ic.numero_ingreso, ic.fecha_emision, ic.monto_total,
                                   ic.estado, ic.observaciones, id2.monto_cobrado, u.nombre
                          ORDER BY ic.fecha_emision DESC, ic.id DESC";

            $stCobros = $db->prepare($sqlCobros);
            $stCobros->execute([$id, $idEmpresa]);
            $cobros = $stCobros->fetchAll(\PDO::FETCH_ASSOC);

            // ── Retenciones en Ventas ──────────────────────────────────────────────
            $sqlRet = "SELECT COALESCE(SUM(r.total_renta + r.total_iva + r.total_isd), 0)
                       FROM retencion_venta_cabecera r
                       WHERE r.id_empresa = ? AND r.eliminado = false
                         AND (r.id_venta = ? 
                              OR EXISTS (
                                  SELECT 1 FROM retencion_venta_detalle rd 
                                  WHERE rd.id_retencion = r.id 
                                    AND rd.num_doc_sustento = ?
                              )
                             )";
            $stRet = $db->prepare($sqlRet);
            $stRet->execute([$idEmpresa, $id, $numeroFactura]);
            $totalRetenciones = (float) $stRet->fetchColumn();

            // Retenciones con su detalle línea por línea (impuesto, código SRI, base, % y valor).
            $retencionesArray = (new \App\repositories\modulos\RetencionVentaRepository())
                ->getPorVentaConDetalle($id, $idEmpresa, $numeroFactura);

            // ── Total Notas de Crédito ─────────────────────────────────────────────
            $sqlNC = "SELECT COALESCE(SUM(nc.importe_total), 0)
                      FROM notas_credito_cabecera nc
                      WHERE nc.num_doc_modificado = ?
                        AND nc.id_empresa         = ?
                        AND nc.eliminado          = false
                        AND nc.estado            != 'anulado'";
            $stNC = $db->prepare($sqlNC);
            $stNC->execute([$numeroFactura, $idEmpresa]);
            $totalNC = (float) $stNC->fetchColumn();

            // ── Total Notas de Débito (suman al saldo, al contrario de la NC) ──────
            $sqlND = "SELECT COALESCE(SUM(nd.importe_total), 0)
                      FROM nota_debito_cabecera nd
                      WHERE nd.num_doc_modificado = ?
                        AND nd.id_empresa         = ?
                        AND nd.eliminado          = false
                        AND nd.estado            != 'anulado'";
            $stND = $db->prepare($sqlND);
            $stND->execute([$numeroFactura, $idEmpresa]);
            $totalND = (float) $stND->fetchColumn();

            // ── Transacciones Payphone vinculadas ─────────────────────────────────
            $stPP = $db->prepare(
                "SELECT client_transaction_id, payment_id, monto, estado,
                        transaction_status, authorization_code, created_at, updated_at, tipo_flujo, id_ingreso
                 FROM payphone_transacciones
                 WHERE id_empresa    = ?
                   AND modulo        = 'factura_venta'
                   AND id_referencia = ?
                   AND eliminado     = false
                 ORDER BY created_at DESC"
            );
            $stPP->execute([$idEmpresa, $id]);
            $pagosTarjeta = $stPP->fetchAll(\PDO::FETCH_ASSOC);

            // ── Transacciones Nuvei vinculadas ─────────────────────────────────────
            $stNV = $db->prepare(
                "SELECT dev_reference, reference, nuvei_transaction_id, monto, estado,
                        status_detail, authorization_code, created_at, updated_at, id_ingreso
                 FROM nuvei_transacciones
                 WHERE id_empresa    = ?
                   AND modulo        = 'factura_venta'
                   AND id_referencia = ?
                   AND eliminado     = false
                 ORDER BY created_at DESC"
            );
            $stNV->execute([$idEmpresa, $id]);
            $pagosNuvei = $stNV->fetchAll(\PDO::FETCH_ASSOC);

            // ── Saldo a favor ya pasado al anticipo del cliente (ingresos de traslado) ──
            $traslados = $this->repository->getTrasladosSaldoFavor($id, $idEmpresa);
            $totalTrasladado = 0.0;
            foreach ($traslados as $t) {
                if (strtolower((string) ($t['estado'] ?? '')) !== 'anulado') {
                    $totalTrasladado += (float) $t['monto'];
                }
            }

            echo json_encode([
                'ok'                => true,
                'traslados'         => $traslados,
                'total_trasladado'  => round($totalTrasladado, 2),
                'factura'           => $factura,
                'cobros'            => $cobros,
                'total_retenciones' => round($totalRetenciones, 2),
                'retenciones'       => $retencionesArray,
                'total_nc'          => round($totalNC, 2),
                'total_nd'          => round($totalND, 2),
                'pagos_tarjeta'     => $pagosTarjeta,
                'pagos_nuvei'       => $pagosNuvei,
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Devuelve los catálogos necesarios para el formulario de cobro rápido:
     * puntos de emisión, conceptos de ingreso, formas de cobro y bancos.
     */
    public function getIngresosCatalogosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $db        = \App\core\Database::getConnection();
        $puntos    = [];
        $conceptos = [];
        $formas    = [];
        $bancos    = [];

        // ── 1. Puntos de Emisión ──────────────────────────────────────────────────
        $puntos = (new \App\repositories\SecuencialRepository())->getPuntosEmisionSerie($idEmpresa, true);

        // ── 2. Conceptos de Ingreso ───────────────────────────────────────────────
        $error_conceptos = null;
        try {
            $stC = $db->prepare(
                "SELECT id, nombre, comportamiento
                 FROM empresa_opciones_ingreso_egreso
                 WHERE id_empresa = ? AND aplica_ingresos = TRUE
                   AND UPPER(estado) = 'ACTIVO' AND eliminado = FALSE
                 ORDER BY nombre ASC"
            );
            $stC->execute([$idEmpresa]);
            $conceptos = $stC->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $ignored) {
            $error_conceptos = $ignored->getMessage();
        }

        // ── 3. Formas de Cobro ────────────────────────────────────────────────────
        $error_formas = null;
        try {
            $stF = $db->prepare(
                "SELECT id, nombre, tipo
                 FROM empresa_formas_pago
                 WHERE id_empresa = ? AND eliminado = false AND activo = true
                   AND (aplica_en IN ('AMBAS','INGRESO') OR aplica_en IS NULL)
                 ORDER BY nombre ASC"
            );
            $stF->execute([$idEmpresa]);
            $formas = $stF->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $ignored) {
            $error_formas = $ignored->getMessage();
        }

        // ── 4. Bancos (opcional — tabla puede no existir) ─────────────────────────
        $error_bancos = null;
        try {
            $stB = $db->prepare(
                "SELECT id, nombre_banco
                 FROM empresa_bancos
                 WHERE id_empresa = ? AND eliminado = false AND estado = true
                 ORDER BY nombre_banco ASC"
            );
            $stB->execute([$idEmpresa]);
            $bancos = $stB->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $ignored) {
            $error_bancos = $ignored->getMessage();
        }

        echo json_encode([
            'ok'   => true,
            'data' => [
                'puntos'       => $puntos,
                'conceptos'    => $conceptos,
                'formas_cobro' => $formas,
                'bancos'       => $bancos,
                'debug_errors' => [
                    'conceptos' => $error_conceptos ?? null,
                    'formas' => $error_formas ?? null,
                    'bancos' => $error_bancos ?? null
                ]
            ]
        ]);
        exit;
    }

    /**
     * Registra un cobro (ingreso) vinculado a una factura de venta.
     * Patrón equivalente a LiquidacionCompraController::registrarEgresoAjax().
     */
    public function registrarCobroRapidoAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);

        if (!$data || empty($data['id_factura'])) {
            echo json_encode(['ok' => false, 'mensaje' => 'Datos inválidos o ID de factura faltante.']);
            exit;
        }

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        try {
            $db = \App\core\Database::getConnection();

            // Obtener factura con nombre del cliente
            $stFact = $db->prepare(
                "SELECT v.*, c.nombre AS cliente_nombre
                 FROM ventas_cabecera v
                 INNER JOIN clientes c ON c.id = v.id_cliente
                 WHERE v.id = ? AND v.id_empresa = ? AND v.eliminado = false"
            );
            $stFact->execute([(int)$data['id_factura'], $idEmpresa]);
            $factura = $stFact->fetch(\PDO::FETCH_ASSOC);

            if (!$factura) {
                throw new \Exception('Factura no encontrada.');
            }

            // Obtener punto de emisión (con fallback para tabla renombrada)
            $punto = (new \App\repositories\SecuencialRepository())
                ->getPuntoEmisionSerie((int) $data['id_punto_emision'], $idEmpresa);

            if (!$punto) {
                throw new \Exception('Punto de emisión no válido.');
            }

            // Obtener siguiente secuencial. Se abre la transacción ANTES de calcularlo y se
            // mantiene hasta el INSERT final (IngresoService::crear()): el lock de
            // obtenerSiguienteSecuencial() se libera solo al COMMIT/ROLLBACK (CLAUDE.md §8).
            $db->beginTransaction();
            $secuencialService = new \App\Services\SecuencialService();
            $secRes = $secuencialService->obtenerSiguienteSecuencial((int)$data['id_punto_emision'], 'Ingresos', $data['fecha_emision'] ?? null);

            // Calcular saldo anterior
            $stSaldo = $db->prepare(
                "SELECT COALESCE(SUM(id2.monto_cobrado), 0)
                 FROM ingresos_detalle id2
                 INNER JOIN ingresos_cabecera ic2 ON id2.id_ingreso = ic2.id
                 WHERE id2.tipo_documento = 'FACTURA'
                   AND id2.id_referencia_documento = ?
                   AND ic2.estado != 'anulado'
                   AND ic2.eliminado = false"
            );
            $stSaldo->execute([(int)$data['id_factura']]);
            $totalCobrado  = (float) $stSaldo->fetchColumn();
            $saldoAnterior = round((float)$factura['importe_total'] - $totalCobrado, 2);
            $montoCobrar   = round((float)$data['monto_cobrar'], 2);

            $numDoc = $factura['establecimiento'] . '-'
                    . $factura['punto_emision']   . '-'
                    . $factura['secuencial'];

            $payload = [
                'id_empresa'          => $idEmpresa,
                'id_establecimiento'  => (int)($punto['id_establecimiento'] ?? 0),
                'id_punto_emision'    => (int)$punto['id'],
                'id_cliente'          => (int)$factura['id_cliente'],
                'id_usuario'          => $idUsuario,
                'fecha_emision'       => $data['fecha_emision'],
                'establecimiento'     => $punto['establecimiento'],
                'punto_emision'       => $punto['punto'],
                'secuencial'          => $secRes['formateado'],
                'numero_ingreso'      => str_pad((string)($punto['establecimiento'] ?? '001'), 3, '0', STR_PAD_LEFT)
                                         . '-' . str_pad((string)($punto['punto'] ?? '001'), 3, '0', STR_PAD_LEFT)
                                         . '-' . $secRes['formateado'],
                'tipo_ingreso'        => 'FACTURA_VENTA',
                'id_ingreso_concepto' => !empty($data['id_ingreso_concepto']) ? (int)$data['id_ingreso_concepto'] : null,
                'monto_total'         => $montoCobrar,
                'observaciones'       => !empty($data['observaciones'])
                                            ? $data['observaciones']
                                            // Mismo formato que el modal de Ingresos (solo el secuencial).
                                            : 'Cobro factura de venta ' . (ltrim((string)$factura['secuencial'], '0') ?: '0'),
                'recibo_de'           => $factura['cliente_nombre'],
                'id_recibo_cliente'   => (int)$factura['id_cliente'],
                'detalles'            => [[
                    'tipo_documento'          => 'FACTURA',
                    'id_referencia_documento' => (int)$data['id_factura'],
                    'numero_documento'        => $numDoc,
                    'fecha_documento'         => $factura['fecha_emision'] ?? null,
                    'descripcion'             => 'Cobro de factura ' . $numDoc,
                    'monto_documento'         => (float)$factura['importe_total'],
                    'saldo_anterior'          => $saldoAnterior,
                    'monto_cobrado'           => $montoCobrar,
                    'saldo_actual'            => max(0.0, $saldoAnterior - $montoCobrar),
                ]],
                'pagos' => [[
                    'id_forma_cobro'          => (int)$data['id_forma_cobro'],
                    'monto'                   => $montoCobrar,
                    'referencia'              => $data['referencia'] ?? null,
                    'tipo_operacion_bancaria' => $data['tipo_operacion_bancaria'] ?? null,
                    'numero_cheque'           => $data['numero_operacion'] ?? null,
                ]],
            ];

            $ingresoService = new \App\Services\modulos\IngresoService(
                new \App\repositories\modulos\IngresoRepository(),
                new \App\Rules\modulos\IngresoRules(),
                new \App\Services\LogSistemaService()
            );

            $idIngreso = $ingresoService->crear($payload);
            $db->commit();
            // La transacción es nuestra: el asiento se genera después del COMMIT (ver IngresoService::crear).
            $ingresoService->tareasPostCommit($idIngreso, $payload);
            echo json_encode(['ok' => true, 'msg' => 'Cobro registrado con éxito.', 'id_ingreso' => $idIngreso]);
        } catch (\Throwable $e) {
            if (isset($db) && $db->inTransaction()) $db->rollBack();
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Pasa el saldo a favor de la factura (cobrada de más) al anticipo del cliente. El monto
     * lo calcula el servidor; ver SaldoFavorVentaService::pasarAAnticipo(). Mismo permiso que
     * registrar un cobro desde la factura.
     */
    public function pasarSaldoFavorAnticipoAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $data      = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
        $idFactura = (int) ($data['id_factura'] ?? 0);
        $idPunto   = (int) ($data['id_punto_emision'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        try {
            if ($idFactura <= 0) {
                throw new \Exception('Factura no indicada.');
            }
            // Registros propios (§6): sin acceso total solo sobre las facturas que el usuario creó.
            $perm = $this->getPermisos();
            if (empty($perm['todo']) && (int) ($_SESSION['nivel'] ?? 1) !== 3) {
                $fac = $this->repository->getPorId($idFactura);
                if (!$fac || (int) ($fac['id_empresa'] ?? 0) !== $idEmpresa || (int) ($fac['created_by'] ?? 0) !== $idUsuario) {
                    throw new \Exception('Factura no encontrada.');
                }
            }

            $r = (new \App\Services\modulos\SaldoFavorVentaService($this->repository))
                ->pasarAAnticipo($idFactura, $idEmpresa, $idUsuario, $idPunto);

            echo json_encode([
                'ok'         => true,
                'id_ingreso' => $r['id_ingreso'],
                'mensaje'    => 'Se pasaron $' . number_format($r['monto'], 2) . ' al anticipo del cliente con el ingreso ' . $r['numero'] . '.',
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function prepararPagoTarjetaAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        try {
            $idEmpresa  = (int) $_SESSION['id_empresa'];
            $idFactura  = (int) ($_POST['id_factura'] ?? 0);
            $idUsuario  = (int) $_SESSION['id_usuario'];

            if ($idFactura <= 0) {
                echo json_encode(['ok' => false, 'mensaje' => 'ID de factura inválido.']);
                exit;
            }

            $factura = $this->repository->getPorId($idFactura);
            if (!$factura || (int)$factura['id_empresa'] !== $idEmpresa) {
                echo json_encode(['ok' => false, 'mensaje' => 'Factura no encontrada.']);
                exit;
            }
            if (($factura['estado'] ?? '') !== 'autorizado') {
                echo json_encode(['ok' => false, 'mensaje' => 'Solo se pueden pagar facturas autorizadas.']);
                exit;
            }

            // Forma de cobro seleccionada (debe ser tipo PAYPHONE)
            $ppRepo        = new \App\repositories\PayphoneRepository();
            $idFormaCobro  = (int) ($_POST['id_forma_cobro'] ?? 0);

            $formaCobro = null;
            if ($idFormaCobro > 0) {
                $stFc = $this->db->prepare(
                    "SELECT id, nombre, tipo FROM empresa_formas_pago
                     WHERE id = ? AND id_empresa = ? AND eliminado = false AND activo = true"
                );
                $stFc->execute([$idFormaCobro, $idEmpresa]);
                $formaCobro = $stFc->fetch(\PDO::FETCH_ASSOC);
            }

            if (!$formaCobro || strtoupper((string) $formaCobro['tipo']) !== 'PAYPHONE') {
                echo json_encode([
                    'ok'      => false,
                    'mensaje' => 'Debes seleccionar una forma de cobro de tipo "Payphone" para enviar el cobro con Payphone.',
                ]);
                exit;
            }

            $saldo = $this->calcularSaldoPendienteTarjeta($factura, $idFactura);

            if ($saldo <= 0) {
                echo json_encode(['ok' => false, 'mensaje' => 'Esta factura ya se encuentra pagada en su totalidad.']);
                exit;
            }

            // Monto a cobrar (parcial permitido). Si no llega, usar el saldo completo.
            $montoCobrar = round((float) ($_POST['monto'] ?? 0), 2);
            if ($montoCobrar <= 0) {
                $montoCobrar = $saldo;
            }
            if ($montoCobrar > $saldo + 0.001) {
                echo json_encode(['ok' => false, 'mensaje' => 'El monto a cobrar ($' . number_format($montoCobrar, 2) . ') no puede superar el saldo pendiente ($' . number_format($saldo, 2) . ').']);
                exit;
            }

            // Evitar enviar un segundo enlace mientras hay uno pendiente reciente (15 min)
            $stPend = $this->db->prepare(
                "SELECT COUNT(*)
                 FROM payphone_transacciones
                 WHERE id_empresa    = ?
                   AND modulo        = 'factura_venta'
                   AND id_referencia = ?
                   AND estado        = 'pendiente'
                   AND eliminado     = false
                   AND created_at >= (CURRENT_TIMESTAMP - INTERVAL '15 minutes')"
            );
            $stPend->execute([$idEmpresa, $idFactura]);
            if ((int) $stPend->fetchColumn() > 0) {
                echo json_encode(['ok' => false, 'mensaje' => 'Ya existe un enlace de pago pendiente enviado en los �ultimos 15 minutos. Espera a que el cliente lo complete o a que expire.']);
                exit;
            }

            $pp     = new \App\Services\PayphoneService(new \App\repositories\PayphoneRepository());
            $numero = ($factura['establecimiento'] ?? '001') . '-' . ($factura['punto_emision'] ?? '001') . '-' . str_pad((string)($factura['secuencial'] ?? ''), 9, '0', STR_PAD_LEFT);

            // Usar correo del POST si viene, sino el de la factura
            $correoPost    = trim($_POST['correo_destino'] ?? '');
            $correoCliente = filter_var($correoPost, FILTER_VALIDATE_EMAIL)
                ? $correoPost
                : trim($factura['cliente_email'] ?? '');

            if (!filter_var($correoCliente, FILTER_VALIDATE_EMAIL)) {
                echo json_encode(['ok' => false, 'mensaje' => 'El correo ingresado no es válido.']);
                exit;
            }

            // URL pública absoluta (BASE_URL puede estar vacío en producción)
            $host    = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $urlBaseAbs = $scheme . '://' . $host . rtrim(BASE_URL, '/');

            // Payphone usa la Response URL registrada en su panel (/payphone/retorno).
            // No se define url_exito: el cliente externo ve la página de resultado "aprobado".
            $cajita = $pp->prepararCajita($idEmpresa, [
                'monto'          => \App\Services\PayphoneService::dolaresACentavos($montoCobrar),
                'descripcion'    => 'Factura ' . $numero,
                'modulo'         => 'factura_venta',
                'id_referencia'  => $idFactura,
                'url_retorno'    => $urlBaseAbs . '/payphone/retorno',
                'url_cancelacion'=> $urlBaseAbs . '/payphone/cancelacion',
                'url_exito'      => null,
                'id_usuario'     => $idUsuario,
                'email'          => $correoCliente,
                'id_forma_cobro' => $idFormaCobro,
            ]);

            if (!$cajita['ok']) {
                echo json_encode($cajita);
                exit;
            }

            // Generar enlace público absoluto para el cliente
            $urlPago       = $urlBaseAbs . '/pago/' . $cajita['client_transaction_id'];
            $descripcion   = 'Factura ' . $numero;

            // Obtener nombre de la empresa
            $empresaModel  = new \App\models\Empresa();
            $empresaData   = $empresaModel->getPorId($idEmpresa) ?? [];
            $empresaNombre = $empresaData['nombre_comercial'] ?? $empresaData['razon_social'] ?? '';

            // Generar PDF de la factura (igual que reenviarCorreoAjax)
            $pdfString = '';
            try {
                $detalles = $this->repository->getDetalles($idFactura);
                // Impuestos EN LOTE: una sola consulta para todas las líneas, en vez
                // de una por línea. Con la base en un servidor remoto, un documento
                // largo pagaba un viaje de red por cada ítem.
                $impuestosPorDetalle = $this->repository->getImpuestosPorDetalles(array_column($detalles, 'id'));
                foreach ($detalles as &$d) {
                    $d['impuestos'] = $impuestosPorDetalle[(int) $d['id']] ?? [];
                }
                unset($d);
                $pagos         = $this->repository->getPagos($idFactura);
                $infoAdicional = $this->repository->getInfoAdicional($idFactura);

                // Config del establecimiento de la factura (decimales, logo, dirección…).
                $empresaData = $this->empresaParaFactura($idEmpresa, $factura, $empresaData ?? []);

                \App\Helpers\LogoPuntoEmision::aplicar($empresaData, $idEmpresa, $factura['id_punto_emision'] ?? null);
                $renderer     = new \App\Services\PlantillasPdfRendererService();
                $plantillaPdf = $renderer->getPlantillaActiva($idEmpresa, 'factura_venta');
                if ($plantillaPdf) {
                    $pdfString = $renderer->generar($plantillaPdf, $factura, $detalles, $pagos, $infoAdicional, $empresaData, 'S');
                } else {
                    $pdfService = new \App\Services\modulos\FacturaVentaPdfService();
                    $pdfString  = $pdfService->generar($factura, $detalles, $pagos, $infoAdicional, $empresaData, 'S');
                }
            } catch (\Throwable $e) {
                // Si falla el PDF seguimos, solo enviamos sin adjunto
                error_log('[PagoTarjeta] Error generando PDF: ' . $e->getMessage());
            }

            // Enviar correo usando la misma config que el envío de comprobantes
            $emailSvc = new \App\Services\EnvioDocumentosSRIService();
            $enviado  = $emailSvc->enviarEnlacePagoTarjeta(
                $idEmpresa,
                $correoCliente,
                $factura['cliente_nombre'] ?? '',
                $empresaNombre,
                $montoCobrar,
                $descripcion,
                $urlPago,
                $pdfString
            );

            if (!$enviado) {
                echo json_encode(['ok' => false, 'mensaje' => 'No se pudo enviar el correo. Verifica la configuración de correo de la empresa.']);
                exit;
            }

            echo json_encode([
                'ok'      => true,
                'mensaje' => 'Enlace de pago enviado al correo ' . $correoCliente,
                'correo'  => $correoCliente,
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Reversa un pago con tarjeta (Payphone) y anula automáticamente el ingreso vinculado.
     * Solo aplica a transacciones de tipo tarjeta en estado 'aprobado'.
     */
    public function anularPagoTarjetaAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];
            $ctid      = trim($_POST['client_transaction_id'] ?? '');

            if ($ctid === '') {
                echo json_encode(['ok' => false, 'mensaje' => 'Transacción no especificada.']);
                exit;
            }

            $ppRepo = new \App\repositories\PayphoneRepository();
            $trans  = $ppRepo->getTransaccionByClientId($ctid);

            if (!$trans || (int) $trans['id_empresa'] !== $idEmpresa || ($trans['modulo'] ?? '') !== 'factura_venta') {
                echo json_encode(['ok' => false, 'mensaje' => 'Pago con tarjeta no encontrado.']);
                exit;
            }
            if (($trans['estado'] ?? '') !== 'aprobado') {
                echo json_encode(['ok' => false, 'mensaje' => 'Solo se puede reversar un pago en estado Aprobado.']);
                exit;
            }

            // 1) Solicitar el reverso a Payphone
            $pp  = new \App\Services\PayphoneService($ppRepo);
            $rev = $pp->reversarPago($ctid, $idUsuario);

            if (!$rev['ok']) {
                echo json_encode(['ok' => false, 'mensaje' => 'No se pudo reversar en Payphone: ' . ($rev['mensaje'] ?? 'error desconocido.')]);
                exit;
            }

            // 2) Reverso aprobado → anular automáticamente el ingreso vinculado
            $idIngreso = (int) ($trans['id_ingreso'] ?? 0);
            if ($idIngreso > 0) {
                try {
                    $ingresoService = new \App\Services\modulos\IngresoService(
                        new \App\repositories\modulos\IngresoRepository(),
                        new \App\Rules\modulos\IngresoRules(),
                        new \App\Services\LogSistemaService()
                    );
                    $ingresoService->anular($idIngreso, $idEmpresa, $idUsuario);
                } catch (\Throwable $e) {
                    \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
                    // El reverso ya se hizo; informar pero no revertir el estado Payphone
                    echo json_encode([
                        'ok'      => true,
                        'aviso'   => 'El pago fue reversado, pero no se pudo anular el ingreso automáticamente: ' . $e->getMessage(),
                        'mensaje' => 'Pago reversado. Revisa la anulación del ingreso manualmente.',
                    ]);
                    exit;
                }
            }

            echo json_encode([
                'ok'      => true,
                'mensaje' => 'Pago con tarjeta reversado y cobro anulado. La factura queda pendiente de pago.',
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Cancela una solicitud de pago con tarjeta (Payphone) que está PENDIENTE.
     * Se usa cuando se envió el enlace al cliente y se desea anular esa solicitud.
     */
    public function cancelarPagoTarjetaAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];
            $ctid      = trim($_POST['client_transaction_id'] ?? '');

            if ($ctid === '') {
                echo json_encode(['ok' => false, 'mensaje' => 'Transacción no especificada.']);
                exit;
            }

            $ppRepo = new \App\repositories\PayphoneRepository();
            $trans  = $ppRepo->getTransaccionByClientId($ctid);

            if (!$trans || (int) $trans['id_empresa'] !== $idEmpresa || ($trans['modulo'] ?? '') !== 'factura_venta') {
                echo json_encode(['ok' => false, 'mensaje' => 'Solicitud de pago no encontrada.']);
                exit;
            }

            $pp  = new \App\Services\PayphoneService($ppRepo);
            $res = $pp->cancelarPagoPendiente($ctid, $idUsuario);

            if (!$res['ok']) {
                echo json_encode(['ok' => false, 'mensaje' => $res['mensaje'] ?? 'No se pudo cancelar la solicitud.']);
                exit;
            }

            echo json_encode(['ok' => true, 'mensaje' => 'Solicitud de pago cancelada.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Envía al cliente un enlace de pago con Nuvei (Checkout) por correo.
     * Clon de prepararPagoTarjetaAjax() (Payphone) adaptado a Nuvei.
     */
    public function prepararPagoNuveiAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        try {
            $idEmpresa  = (int) $_SESSION['id_empresa'];
            $idFactura  = (int) ($_POST['id_factura'] ?? 0);
            $idUsuario  = (int) $_SESSION['id_usuario'];

            if ($idFactura <= 0) {
                echo json_encode(['ok' => false, 'mensaje' => 'ID de factura inválido.']);
                exit;
            }

            $factura = $this->repository->getPorId($idFactura);
            if (!$factura || (int)$factura['id_empresa'] !== $idEmpresa) {
                echo json_encode(['ok' => false, 'mensaje' => 'Factura no encontrada.']);
                exit;
            }
            if (($factura['estado'] ?? '') !== 'autorizado') {
                echo json_encode(['ok' => false, 'mensaje' => 'Solo se pueden pagar facturas autorizadas.']);
                exit;
            }

            // Forma de cobro seleccionada (debe ser tipo NUVEI)
            $idFormaCobro = (int) ($_POST['id_forma_cobro'] ?? 0);

            $formaCobro = null;
            if ($idFormaCobro > 0) {
                $stFc = $this->db->prepare(
                    "SELECT id, nombre, tipo FROM empresa_formas_pago
                     WHERE id = ? AND id_empresa = ? AND eliminado = false AND activo = true"
                );
                $stFc->execute([$idFormaCobro, $idEmpresa]);
                $formaCobro = $stFc->fetch(\PDO::FETCH_ASSOC);
            }

            if (!$formaCobro || strtoupper((string) $formaCobro['tipo']) !== 'NUVEI') {
                echo json_encode([
                    'ok'      => false,
                    'mensaje' => 'Debes seleccionar una forma de cobro de tipo "Nuvei" para enviar el cobro con Nuvei.',
                ]);
                exit;
            }

            $saldo = $this->calcularSaldoPendienteTarjeta($factura, $idFactura);

            if ($saldo <= 0) {
                echo json_encode(['ok' => false, 'mensaje' => 'Esta factura ya se encuentra pagada en su totalidad.']);
                exit;
            }

            // Monto a cobrar (parcial permitido). Si no llega, usar el saldo completo.
            $montoCobrar = round((float) ($_POST['monto'] ?? 0), 2);
            if ($montoCobrar <= 0) {
                $montoCobrar = $saldo;
            }
            if ($montoCobrar > $saldo + 0.001) {
                echo json_encode(['ok' => false, 'mensaje' => 'El monto a cobrar ($' . number_format($montoCobrar, 2) . ') no puede superar el saldo pendiente ($' . number_format($saldo, 2) . ').']);
                exit;
            }

            // Evitar enviar un segundo enlace mientras hay uno pendiente reciente (15 min)
            $stPend = $this->db->prepare(
                "SELECT COUNT(*)
                 FROM nuvei_transacciones
                 WHERE id_empresa    = ?
                   AND modulo        = 'factura_venta'
                   AND id_referencia = ?
                   AND estado        = 'pendiente'
                   AND eliminado     = false
                   AND created_at >= (CURRENT_TIMESTAMP - INTERVAL '15 minutes')"
            );
            $stPend->execute([$idEmpresa, $idFactura]);
            if ((int) $stPend->fetchColumn() > 0) {
                echo json_encode(['ok' => false, 'mensaje' => 'Ya existe un enlace de pago pendiente enviado en los últimos 15 minutos. Espera a que el cliente lo complete o a que expire.']);
                exit;
            }

            $nuvei  = new \App\Services\NuveiService(new \App\repositories\NuveiRepository());
            $numero = ($factura['establecimiento'] ?? '001') . '-' . ($factura['punto_emision'] ?? '001') . '-' . str_pad((string)($factura['secuencial'] ?? ''), 9, '0', STR_PAD_LEFT);

            // Usar correo del POST si viene, sino el de la factura
            $correoPost    = trim($_POST['correo_destino'] ?? '');
            $correoCliente = filter_var($correoPost, FILTER_VALIDATE_EMAIL)
                ? $correoPost
                : trim($factura['cliente_email'] ?? '');

            if (!filter_var($correoCliente, FILTER_VALIDATE_EMAIL)) {
                echo json_encode(['ok' => false, 'mensaje' => 'El correo ingresado no es válido.']);
                exit;
            }

            // URL pública absoluta (BASE_URL puede estar vacío en producción)
            $host       = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $urlBaseAbs = $scheme . '://' . $host . rtrim(BASE_URL, '/');

            $checkout = $nuvei->prepararCheckout($idEmpresa, [
                'monto'          => $montoCobrar,
                'descripcion'    => 'Factura ' . $numero,
                'modulo'         => 'factura_venta',
                'id_referencia'  => $idFactura,
                'id_cliente'     => (int) $factura['id_cliente'],
                'id_forma_cobro' => $idFormaCobro,
                'email'          => $correoCliente,
                'url_exito'      => null,
                'id_usuario'     => $idUsuario,
            ]);

            if (!$checkout['ok']) {
                echo json_encode($checkout);
                exit;
            }

            // Generar enlace público absoluto para el cliente
            $urlPago     = $urlBaseAbs . '/nuvei/pago/' . $checkout['dev_reference'];
            $descripcion = 'Factura ' . $numero;

            // Obtener nombre de la empresa
            $empresaModel  = new \App\models\Empresa();
            $empresaData   = $empresaModel->getPorId($idEmpresa) ?? [];
            $empresaNombre = $empresaData['nombre_comercial'] ?? $empresaData['razon_social'] ?? '';

            // Generar PDF de la factura (igual que reenviarCorreoAjax)
            $pdfString = '';
            try {
                $detalles = $this->repository->getDetalles($idFactura);
                // Impuestos EN LOTE: una sola consulta para todas las líneas, en vez
                // de una por línea. Con la base en un servidor remoto, un documento
                // largo pagaba un viaje de red por cada ítem.
                $impuestosPorDetalle = $this->repository->getImpuestosPorDetalles(array_column($detalles, 'id'));
                foreach ($detalles as &$d) {
                    $d['impuestos'] = $impuestosPorDetalle[(int) $d['id']] ?? [];
                }
                unset($d);
                $pagos         = $this->repository->getPagos($idFactura);
                $infoAdicional = $this->repository->getInfoAdicional($idFactura);

                // Config del establecimiento de la factura (decimales, logo, dirección…).
                $empresaData = $this->empresaParaFactura($idEmpresa, $factura, $empresaData ?? []);

                \App\Helpers\LogoPuntoEmision::aplicar($empresaData, $idEmpresa, $factura['id_punto_emision'] ?? null);
                $renderer     = new \App\Services\PlantillasPdfRendererService();
                $plantillaPdf = $renderer->getPlantillaActiva($idEmpresa, 'factura_venta');
                if ($plantillaPdf) {
                    $pdfString = $renderer->generar($plantillaPdf, $factura, $detalles, $pagos, $infoAdicional, $empresaData, 'S');
                } else {
                    $pdfService = new \App\Services\modulos\FacturaVentaPdfService();
                    $pdfString  = $pdfService->generar($factura, $detalles, $pagos, $infoAdicional, $empresaData, 'S');
                }
            } catch (\Throwable $e) {
                // Si falla el PDF seguimos, solo enviamos sin adjunto
                error_log('[PagoNuvei] Error generando PDF: ' . $e->getMessage());
            }

            // Enviar correo usando la misma config que el envío de comprobantes
            $emailSvc = new \App\Services\EnvioDocumentosSRIService();
            $enviado  = $emailSvc->enviarEnlacePagoTarjeta(
                $idEmpresa,
                $correoCliente,
                $factura['cliente_nombre'] ?? '',
                $empresaNombre,
                $montoCobrar,
                $descripcion,
                $urlPago,
                $pdfString,
                'Nuvei'
            );

            if (!$enviado) {
                echo json_encode(['ok' => false, 'mensaje' => 'No se pudo enviar el correo. Verifica la configuración de correo de la empresa.']);
                exit;
            }

            echo json_encode([
                'ok'      => true,
                'mensaje' => 'Enlace de pago enviado al correo ' . $correoCliente,
                'correo'  => $correoCliente,
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Reembolsa un pago con tarjeta (Nuvei) y anula automáticamente el ingreso vinculado.
     * Clon de anularPagoTarjetaAjax() (Payphone) adaptado a Nuvei.
     */
    public function anularPagoNuveiAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];
            $devRef    = trim($_POST['dev_reference'] ?? '');

            if ($devRef === '') {
                echo json_encode(['ok' => false, 'mensaje' => 'Transacción no especificada.']);
                exit;
            }

            $nvRepo = new \App\repositories\NuveiRepository();
            $trans  = $nvRepo->getTransaccionByDevReference($devRef);

            if (!$trans || (int) $trans['id_empresa'] !== $idEmpresa || ($trans['modulo'] ?? '') !== 'factura_venta') {
                echo json_encode(['ok' => false, 'mensaje' => 'Pago con tarjeta no encontrado.']);
                exit;
            }
            if (($trans['estado'] ?? '') !== 'aprobado') {
                echo json_encode(['ok' => false, 'mensaje' => 'Solo se puede reembolsar un pago en estado Aprobado.']);
                exit;
            }

            // 1) Solicitar el reembolso a Nuvei
            $nuvei = new \App\Services\NuveiService($nvRepo);
            $rev   = $nuvei->refund($devRef, null, $idUsuario);

            if (!$rev['ok']) {
                echo json_encode(['ok' => false, 'mensaje' => 'No se pudo reembolsar en Nuvei: ' . ($rev['mensaje'] ?? 'error desconocido.')]);
                exit;
            }

            // 2) Reembolso aprobado → anular automáticamente el ingreso vinculado
            $idIngreso = (int) ($trans['id_ingreso'] ?? 0);
            if ($idIngreso > 0) {
                try {
                    $ingresoService = new \App\Services\modulos\IngresoService(
                        new \App\repositories\modulos\IngresoRepository(),
                        new \App\Rules\modulos\IngresoRules(),
                        new \App\Services\LogSistemaService()
                    );
                    $ingresoService->anular($idIngreso, $idEmpresa, $idUsuario);
                } catch (\Throwable $e) {
                    \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
                    // El reembolso ya se hizo; informar pero no revertir el estado Nuvei
                    echo json_encode([
                        'ok'      => true,
                        'aviso'   => 'El pago fue reembolsado, pero no se pudo anular el ingreso automáticamente: ' . $e->getMessage(),
                        'mensaje' => 'Pago reembolsado. Revisa la anulación del ingreso manualmente.',
                    ]);
                    exit;
                }
            }

            echo json_encode([
                'ok'      => true,
                'mensaje' => 'Pago con tarjeta reembolsado y cobro anulado. La factura queda pendiente de pago.',
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Cancela una solicitud de pago con tarjeta (Nuvei) que está PENDIENTE.
     * Clon de cancelarPagoTarjetaAjax() (Payphone) adaptado a Nuvei.
     */
    public function cancelarPagoNuveiAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];
            $devRef    = trim($_POST['dev_reference'] ?? '');

            if ($devRef === '') {
                echo json_encode(['ok' => false, 'mensaje' => 'Transacción no especificada.']);
                exit;
            }

            $nvRepo = new \App\repositories\NuveiRepository();
            $trans  = $nvRepo->getTransaccionByDevReference($devRef);

            if (!$trans || (int) $trans['id_empresa'] !== $idEmpresa || ($trans['modulo'] ?? '') !== 'factura_venta') {
                echo json_encode(['ok' => false, 'mensaje' => 'Solicitud de pago no encontrada.']);
                exit;
            }

            $nuvei = new \App\Services\NuveiService($nvRepo);
            $res   = $nuvei->cancelarPendiente($devRef, $idUsuario);

            if (!$res['ok']) {
                echo json_encode(['ok' => false, 'mensaje' => $res['mensaje'] ?? 'No se pudo cancelar la solicitud.']);
                exit;
            }

            echo json_encode(['ok' => true, 'mensaje' => 'Solicitud de pago cancelada.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function reenviarCorreoAjax(): void
    {
        ob_start();
        $this->requireLeer();
        // Soltar el candado de la sesión antes de armar y enviar el correo: si no, las demás
        // peticiones del usuario hacen fila hasta que termine.
        $this->liberarSesion();
        header('Content-Type: application/json');

        $id        = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        if (!$id) {
            echo json_encode(['ok' => false, 'mensaje' => 'ID requerido.']);
            exit;
        }

        try {
            $factura = $this->repository->getPorId($id);
            if (!$factura || (int)($factura['id_empresa'] ?? 0) !== $idEmpresa) {
                echo json_encode(['ok' => false, 'mensaje' => 'Factura no encontrada.']);
                exit;
            }

            if (($factura['estado'] ?? '') !== 'autorizado') {
                echo json_encode(['ok' => false, 'mensaje' => 'La factura debe estar autorizada para enviar el correo.']);
                exit;
            }

            $detalles = $this->repository->getDetalles($id);
            // Impuestos EN LOTE: una sola consulta para todas las líneas, en vez
            // de una por línea. Con la base en un servidor remoto, un documento
            // largo pagaba un viaje de red por cada ítem.
            $impuestosPorDetalle = $this->repository->getImpuestosPorDetalles(array_column($detalles, 'id'));
            foreach ($detalles as &$d) {
                $d['impuestos'] = $impuestosPorDetalle[(int) $d['id']] ?? [];
            }
            unset($d);

            $pagos    = $this->repository->getPagos($id);
            $infoAdicional = $this->repository->getInfoAdicional($id);

            // Config del establecimiento de la factura (decimales, logo, dirección…).
            $empresa = $this->empresaParaFactura($idEmpresa, $factura);

            \App\Helpers\LogoPuntoEmision::aplicar($empresa, $idEmpresa, $factura['id_punto_emision'] ?? null);
            $renderer  = new \App\Services\PlantillasPdfRendererService();
            $plantillaPdf = $renderer->getPlantillaActiva($idEmpresa, 'factura_venta');

            if ($plantillaPdf) {
                $pdfString = $renderer->generar($plantillaPdf, $factura, $detalles, $pagos, $infoAdicional, $empresa, 'S');
            } else {
                $pdfService = new \App\Services\modulos\FacturaVentaPdfService();
                $pdfString = $pdfService->generar($factura, $detalles, $pagos, $infoAdicional, $empresa, 'S');
            }

            $xmlString = $factura['detalle_xml'] ?? '';
            $numAut = $factura['numero_autorizacion'] ?? '';

            if (empty($xmlString)) {
                // Generar XML dinámicamente como fallback para facturas antiguas
                $dirEstablecimiento = null;
                if (!empty($factura['id_establecimiento'])) {
                    try {
                        $estRepo = new \App\repositories\modulos\EmpresaRepository();
                        foreach ($estRepo->getEstablecimientos($idEmpresa) as $est) {
                            if ((int)$est['id'] === (int)$factura['id_establecimiento']) {
                                $dirEstablecimiento = $est['direccion'] ?? null;
                                break;
                            }
                        }
                    } catch (\Throwable $e) {}
                }
                $xmlService = new \App\Services\Xml\XmlFacturaVentaService();
                $xmlString  = $xmlService->generar($factura, $detalles, $pagos, $infoAdicional, $empresa, $dirEstablecimiento);

                // Guardar para futuros usos si es posible
                try {
                    $this->repository->updateDetalleXml($id, $xmlString);
                } catch (\Throwable $e) {}
            }

            $correosDestino = trim($_POST['correos'] ?? '');
            
            $emailSvc = new \App\Services\EnvioDocumentosSRIService();
            $enviado = $emailSvc->enviarSiAplica($idEmpresa, 'factura_venta', $factura, $xmlString, $pdfString, $numAut, true, $correosDestino);

            // Limpiar cualquier output perdido antes de mandar JSON
            ob_end_clean();

            if ($enviado) {
                $db = \App\core\Database::getConnection();
                $db->prepare("UPDATE ventas_cabecera SET estado_correo = 'enviado' WHERE id = ?")->execute([$id]);
                echo json_encode(['ok' => true, 'mensaje' => 'Correo enviado correctamente.']);
            } else {
                echo json_encode(['ok' => false, 'mensaje' => 'No se pudo enviar el correo. Verifica la configuración o el correo del destinatario.']);
            }

        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => 'Error al enviar correo: ' . $e->getMessage()]);
        }
        exit;
    }

    /**
     * Fila de una factura ELIMINADA (filtro estado:eliminada, solo superadministrador): se ve
     * atenuada, dice qué pasó con ella en el SRI y al hacer clic ofrece restaurarla en vez de
     * abrir el modal (getFacturaAjax no abre facturas eliminadas). La usan el listado inicial
     * (vista) y el de búsqueda (renderFilaHtml).
     */
    public static function filaEliminadaHtml(array $r): string
    {
        $esc    = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $numero = $esc(($r['establecimiento'] ?? '') . '-' . ($r['punto_emision'] ?? '') . '-' . ($r['secuencial'] ?? ''));
        $fecha  = !empty($r['fecha_emision']) ? date('d-m-Y', strtotime((string) $r['fecha_emision'])) : '-';
        $elimEl = !empty($r['deleted_at']) ? date('d-m-Y H:i:s', strtotime((string) $r['deleted_at'])) : '';
        $ivaCalc = max(0, (float)($r['importe_total'] ?? 0) - (float)($r['total_sin_impuestos'] ?? 0) - (float)($r['total_ice'] ?? 0) - (float)($r['propina'] ?? 0));

        $accion = (string) ($r['sri_ultima_accion'] ?? '');
        $sri = match ($accion) {
            ''                                 => ['No enviada al SRI', 'secondary'],
            'autorizado', 'autorizada'         => ['SRI: AUTORIZADA', 'success'],
            'no_autorizado', 'no_autorizada'   => ['SRI: NO AUTORIZADA', 'danger'],
            'recibida'                         => ['SRI: RECIBIDA', 'warning'],
            'en_procesamiento'                 => ['SRI: EN PROCESAMIENTO', 'warning'],
            'devuelta'                         => ['SRI: DEVUELTA', 'secondary'],
            default                            => ['SRI: ' . strtoupper(str_replace('_', ' ', $accion)), 'secondary'],
        };
        $estadoBadge = '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25" title="'
            . $esc('Eliminada' . ($elimEl ? ' el ' . $elimEl : '') . ' · estado al eliminar: ' . ($r['estado'] ?? '')) . '">Eliminada</span>'
            . ' <span class="badge bg-' . $sri[1] . ' bg-opacity-10 text-' . $sri[1] . ' border border-' . $sri[1] . ' border-opacity-25">' . $esc($sri[0]) . '</span>';

        // Solo el dato que necesita el JS para restaurar (id, número, estado), no la fila entera.
        $rowData = $esc(json_encode([
            'id'              => (int) ($r['id'] ?? 0),
            'establecimiento' => $r['establecimiento'] ?? '',
            'punto_emision'   => $r['punto_emision'] ?? '',
            'secuencial'      => $r['secuencial'] ?? '',
            'estado'          => $r['estado'] ?? '',
        ]));

        return '<tr class="factura-row factura-eliminada" role="button" tabindex="0" style="opacity:.6" data-row=\'' . $rowData . '\' onclick="fvRestaurarDesdeListado(this)" title="Factura eliminada: clic para restaurarla">
                <td class="ps-3" data-col="numero"><code class="text-secondary text-decoration-line-through">' . $numero . '</code></td>
                <td data-col="fecha_emision">' . $fecha . '</td>
                <td class="fw-medium text-truncate" data-col="cliente_nombre" style="max-width:200px">' . $esc($r['cliente_nombre'] ?? '') . '</td>
                <td data-col="cliente_ruc"><small class="text-muted">' . $esc($r['cliente_ruc'] ?? '') . '</small></td>
                <td class="text-end" data-col="total_sin_impuestos">$' . number_format((float)($r['total_sin_impuestos'] ?? 0), 2) . '</td>
                <td class="text-end" data-col="total_descuento">$' . number_format((float)($r['total_descuento'] ?? 0), 2) . '</td>
                <td class="text-end" data-col="iva">$' . number_format($ivaCalc, 2) . '</td>
                <td class="text-end" data-col="total_ice">$' . number_format((float)($r['total_ice'] ?? 0), 2) . '</td>
                <td class="text-end" data-col="propina">$' . number_format((float)($r['propina'] ?? 0), 2) . '</td>
                <td class="text-end fw-bold" data-col="importe_total">$' . number_format((float)($r['importe_total'] ?? 0), 2) . '</td>
                <td class="text-end" data-col="saldo_pendiente">-</td>
                <td data-col="vendedor_nombre">' . $esc($r['vendedor_nombre'] ?? '') . '</td>
                <td data-col="observaciones" class="text-truncate" style="max-width:180px">' . $esc($r['observaciones'] ?? '') . '</td>
                <td data-col="usuario_nombre">' . $esc($r['usuario_nombre'] ?? '') . '</td>
                <td class="text-center" data-col="estado_correo">-</td>
                <td class="text-center" data-col="estado_pago">-</td>
                <td class="text-center pe-3 text-nowrap" data-col="estado">' . $estadoBadge . '</td>
              </tr>';
    }

    /** ¿La fila del listado es una factura eliminada? (PDO puede devolver el booleano como bool o 't'). */
    public static function esFilaEliminada(array $r): bool
    {
        return in_array($r['eliminado'] ?? false, [true, 't', 'true', 1, '1'], true);
    }

    private function renderFilaHtml(array $r): string
    {
        if (self::esFilaEliminada($r)) {
            return self::filaEliminadaHtml($r);
        }
        $rowData      = htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8');
        $numero       = htmlspecialchars(($r['establecimiento'] ?? '') . '-' . ($r['punto_emision'] ?? '') . '-' . ($r['secuencial'] ?? ''));
        $fecha        = !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '-';
        $estado       = $r['estado'] ?? 'borrador';
        $estadoClass  = match ($estado) {
            'aprobado', 'autorizado' => 'bg-success bg-opacity-10 text-success border-success',
            'anulado'                => 'bg-danger bg-opacity-10 text-danger border-danger',
            'borrador'               => 'bg-secondary bg-opacity-10 text-secondary border-secondary',
            default                  => 'bg-primary bg-opacity-10 text-primary border-primary',
        };
        $estadoBadge  = '<span class="badge ' . $estadoClass . ' border border-opacity-25">' . ucfirst($estado) . '</span>';
        $estadoCorreo = $r['estado_correo'] ?? 'pendiente';
        $correoClass  = $estadoCorreo === 'enviado'
            ? 'bg-success bg-opacity-10 text-success border-success'
            : 'bg-warning bg-opacity-10 text-warning border-warning';
        $correoBadge  = '<span class="badge ' . $correoClass . ' border border-opacity-25">' . ucfirst($estadoCorreo) . '</span>';
        $ivaCalc      = max(0, (float)($r['importe_total'] ?? 0) - (float)($r['total_sin_impuestos'] ?? 0) - (float)($r['total_ice'] ?? 0) - (float)($r['propina'] ?? 0));

        // Calcular estado de pago
        $importeTotal = (float)($r['importe_total'] ?? 0);
        $cobrado      = (float)($r['total_cobrado'] ?? 0);
        $nc           = (float)($r['total_nc'] ?? 0);
        $retencion    = (float)($r['total_retencion'] ?? 0);
        $saldo        = max(0, $importeTotal - $cobrado - $nc - $retencion);
        $aFavor       = self::saldoAFavorFila($r);

        if ($estado === 'anulado') {
            $estadoPagoBadge = '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Anulado</span>';
        } elseif ($aFavor > 0) {
            $estadoPagoBadge = self::badgeSaldoAFavor($aFavor);
        } elseif (round($saldo, 2) <= 0) {
            $estadoPagoBadge = '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Pagada</span>';
        } elseif (($cobrado + $nc + $retencion) > 0) {
            $estadoPagoBadge = '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">Abonada</span>';
        } else {
            $estadoPagoBadge = '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Pendiente</span>';
        }
        if ($estado !== 'anulado' && in_array($r['cheque_posfechado_pendiente'] ?? false, [true, 't', 'true', 1, '1'], true)) {
            $estadoPagoBadge .= self::ICONO_CHEQUE_POSFECHADO;
        }
        $estadoPagoBadge .= self::iconoNotasCredito($r);

        return '<tr class="factura-row" role="button" tabindex="0" data-row=\'' . $rowData . '\' onclick="abrirModalFacturaVer(this)">
                <td class="ps-3" data-col="numero"><code class="text-secondary">' . $numero . '</code></td>
                <td data-col="fecha_emision">' . $fecha . '</td>
                <td class="fw-medium text-truncate" data-col="cliente_nombre" style="max-width:200px">' . htmlspecialchars($r['cliente_nombre'] ?? '') . '</td>
                <td data-col="cliente_ruc"><small class="text-muted">' . htmlspecialchars($r['cliente_ruc'] ?? '') . '</small></td>
                <td class="text-end" data-col="total_sin_impuestos">$' . number_format((float)($r['total_sin_impuestos'] ?? 0), 2) . '</td>
                <td class="text-end text-danger" data-col="total_descuento">$' . number_format((float)($r['total_descuento'] ?? 0), 2) . '</td>
                <td class="text-end" data-col="iva">$' . number_format($ivaCalc, 2) . '</td>
                <td class="text-end" data-col="total_ice">$' . number_format((float)($r['total_ice'] ?? 0), 2) . '</td>
                <td class="text-end" data-col="propina">$' . number_format((float)($r['propina'] ?? 0), 2) . '</td>
                <td class="text-end fw-bold" data-col="importe_total">$' . number_format((float)($r['importe_total'] ?? 0), 2) . '</td>
                ' . ($aFavor > 0
                    ? '<td class="text-end fw-bold text-primary" data-col="saldo_pendiente" title="Saldo a favor del cliente">-$' . number_format($aFavor, 2) . '</td>'
                    : '<td class="text-end fw-bold ' . (round($estado === 'anulado' ? 0.0 : $saldo, 2) > 0 ? 'text-danger' : 'text-success') . '" data-col="saldo_pendiente">$' . number_format($estado === 'anulado' ? 0.0 : $saldo, 2) . '</td>') . '
                <td data-col="vendedor_nombre"><span class="text-muted">' . htmlspecialchars($r['vendedor_nombre'] ?? '') . '</span></td>
                <td data-col="observaciones" class="text-truncate" style="max-width:180px">' . htmlspecialchars($r['observaciones'] ?? '') . '</td>
                <td data-col="usuario_nombre">' . htmlspecialchars($r['usuario_nombre'] ?? '') . '</td>
                <td class="text-center" data-col="estado_correo">' . $correoBadge . '</td>
                <td class="text-center" data-col="estado_pago">' . $estadoPagoBadge . '</td>
                <td class="text-center pe-3" data-col="estado">' . $estadoBadge . '</td>
              </tr>';
    }

    /** Libera el candado de la sesión PHP (lectura de $_SESSION sigue disponible). */
    private function liberarSesion(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }
}
