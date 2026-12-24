<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\repositories\modulos\ProductoRepository;
use App\Rules\modulos\ProductoRules;
use App\Services\LogSistemaService;
use App\Services\modulos\ProductoService;
use App\Services\modulos\ProductoEquivalenciaService;
use App\repositories\modulos\InventarioRepository;
use App\Services\modulos\InventarioService;
use App\repositories\modulos\EmpresaRepository;
use Exception;

class ProductosController extends BaseModuloController
{
    private ProductoService $service;
    private const RUTA_MODULO = 'modulos/productos';

    public function __construct()
    {
        parent::__construct();
        $repository = new ProductoRepository();
        $rules = new ProductoRules();
        $logService = new LogSistemaService();
        
        $invRepo = new InventarioRepository();
        $invService = new InventarioService($invRepo, $logService);
        
        $this->service = new ProductoService($repository, $rules, $logService, $invService);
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

        $moduloKey = basename(self::RUTA_MODULO);
        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista($moduloKey);

        $buscar   = trim($_GET['b'] ?? $_POST['b'] ?? '');
        $page     = max(1, (int) ($_GET['page'] ?? $_POST['page'] ?? 1));
        // Orden múltiple (Shift+clic): la vista lo manda como `orden=col:DIR,col:DIR`.
        $orden    = \App\Helpers\OrdenListado::leer($prefsVista, 'nombre');
        $ordenCol = \App\Helpers\OrdenListado::primeraCol($orden, 'nombre');
        $ordenDir = \App\Helpers\OrdenListado::primeraDir($orden);
        $perPage = $this->porPagina();

        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        $result = $this->service->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden, true);
        $rows = $result['rows'];
        $total = $result['total'];

        foreach ($rows as &$r) {
            if (!empty($r['created_at'])) $r['created_at'] = date('d-m-Y H:i:s', strtotime($r['created_at']));
            if (!empty($r['updated_at'])) $r['updated_at'] = date('d-m-Y H:i:s', strtotime($r['updated_at']));
        }
        unset($r);

        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;

        $empresaModel = new \App\models\Empresa();
        $empresaData = $empresaModel->getPorId($idEmpresa);
        $decPrecio = max(0, min(6, (int) ($empresaData['decimales_precio'] ?? 2)));

        $this->viewWithLayout('layouts.main', 'modulos.productos.index', [
            'titulo'     => 'Productos',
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
            'decPrecio'  => $decPrecio,
            'fullWidth'  => true,
            // Selects del modal de filtros: solo valores que la empresa usa en sus productos.
            'opcionesFiltro' => $this->service->getOpcionesFiltroListado($idEmpresa),
            // Botón "Cambio temporal de IVA": solo prestadores de servicios turísticos y administradores.
            'puedeIvaTemporal' => $this->puedeIvaTemporal($idEmpresa),
        ]);
    }

    // ── Cambio temporal de IVA (prestadores de servicios turísticos — IVA 8% en feriados) ──────

    /**
     * Empresa marcada como prestador de servicios turísticos (lo decide el superadmin) + usuario que puede
     * actualizar productos y administra la empresa: nivel 2/3 o acceso total.
     */
    private function puedeIvaTemporal(int $idEmpresa): bool
    {
        $perm = $this->getPermisos();
        if (empty($perm['actualizar'])) {
            return false;
        }
        if ((int) ($_SESSION['nivel'] ?? 1) < 2 && empty($perm['todo'])) {
            return false;
        }
        try {
            return \App\Services\modulos\IvaCambioTemporalService::crear()->disponible($idEmpresa);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function requireIvaTemporal(): void
    {
        $this->requireActualizar();
        if (!$this->puedeIvaTemporal((int) $_SESSION['id_empresa'])) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'El cambio temporal de IVA solo está disponible para administradores de empresas marcadas como prestador de servicios turísticos.']);
            exit;
        }
    }

    /** Tarifas con su conteo de productos e historial de cambios de la empresa. */
    public function ivaTemporalDatosAjax(): void
    {
        $this->requireIvaTemporal();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $this->liberarSesion();
        header('Content-Type: application/json');
        try {
            $datos = \App\Services\modulos\IvaCambioTemporalService::crear()->datosModal($idEmpresa);
            foreach ($datos['historial'] as &$h) {
                $h['created_at']    = !empty($h['created_at']) ? date('d-m-Y H:i:s', strtotime($h['created_at'])) : '';
                $h['aplicado_at']   = !empty($h['aplicado_at']) ? date('d-m-Y H:i:s', strtotime($h['aplicado_at'])) : '';
                $h['restaurado_at'] = !empty($h['restaurado_at']) ? date('d-m-Y H:i:s', strtotime($h['restaurado_at'])) : '';
            }
            unset($h);
            echo json_encode(['ok' => true] + $datos);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Productos afectados por un cambio (tarifa anterior, aplicada y la de hoy). */
    public function ivaTemporalDetalleAjax(): void
    {
        $this->requireIvaTemporal();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $this->liberarSesion();
        header('Content-Type: application/json');
        try {
            $rows = \App\Services\modulos\IvaCambioTemporalService::crear()
                ->getDetalle((int) ($_GET['id'] ?? 0), $idEmpresa);
            echo json_encode(['ok' => true, 'rows' => $rows]);
        } catch (\Throwable $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function ivaTemporalProgramarAjax(): void
    {
        $this->requireIvaTemporal();
        header('Content-Type: application/json');
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        try {
            $res = \App\Services\modulos\IvaCambioTemporalService::crear()->programar([
                'id_tarifa_actual' => $_POST['id_tarifa_actual'] ?? 0,
                'id_tarifa_nueva'  => $_POST['id_tarifa_nueva'] ?? 0,
                'aplica_a'         => $_POST['aplica_a'] ?? '',
                'fecha_desde'      => $_POST['fecha_desde'] ?? '',
                'fecha_hasta'      => $_POST['fecha_hasta'] ?? '',
                'observaciones'    => $_POST['observaciones'] ?? '',
            ], $idEmpresa, $idUsuario);
            $msg = $res['estado'] === 'aplicado'
                ? "Cambio aplicado: {$res['total_productos']} producto(s) ya tienen la tarifa nueva."
                : 'Cambio programado. Se aplicará automáticamente en la fecha desde.';
            echo json_encode(['ok' => true, 'msg' => $msg] + $res);
        } catch (\Throwable $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function ivaTemporalCancelarAjax(): void
    {
        $this->requireIvaTemporal();
        header('Content-Type: application/json');
        try {
            \App\Services\modulos\IvaCambioTemporalService::crear()
                ->cancelar((int) ($_POST['id'] ?? 0), (int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario']);
            echo json_encode(['ok' => true, 'msg' => 'Cambio cancelado. Los productos no se modificaron.']);
        } catch (\Throwable $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function ivaTemporalRestaurarAjax(): void
    {
        $this->requireIvaTemporal();
        header('Content-Type: application/json');
        try {
            $res = \App\Services\modulos\IvaCambioTemporalService::crear()
                ->restaurarAhora((int) ($_POST['id'] ?? 0), (int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario']);
            $msg = "Tarifa restaurada en {$res['restaurados']} producto(s).";
            if ($res['omitidos'] > 0) {
                $msg .= " {$res['omitidos']} no se tocaron porque su tarifa se cambió a mano durante el período.";
            }
            echo json_encode(['ok' => true, 'msg' => $msg] + $res);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Pestaña "Detalles" del modal de filtros: búsqueda libre dentro de los productos
     * (variantes, componentes de kits, precios adicionales y códigos de proveedor).
     * Cada fila trae además la fila del listado del producto (`fila`) para que el
     * botón "Abrir" muestre la ficha con el mismo modal del listado.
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

        try {
            $detalles = $this->service->buscarEnDetalles($idEmpresa, $q, $idUsuarioFiltro, 50);

            // Filas del listado de los productos encontrados (una sola consulta, mismo
            // alcance de registros propios), para abrir la ficha sin otra petición.
            $filas = [];
            $ids = array_values(array_unique(array_map(fn($d) => (int) $d['id_producto'], $detalles)));
            if ($ids) {
                $res = $this->service->getListado($idEmpresa, 'id:' . implode(',', $ids), 1, 0, 'nombre', 'ASC', $idUsuarioFiltro);
                foreach ($res['rows'] as $f) {
                    $filas[(int) $f['id']] = $f;
                }
            }

            $etiquetas = ['VARIANTE' => 'Variante', 'COMPONENTE' => 'Componente (kit)', 'PRECIO' => 'Precio adicional', 'HOMOLOGACION' => 'Código de proveedor'];
            $rows = [];
            foreach ($detalles as $d) {
                $rows[] = [
                    'origen'      => $etiquetas[$d['origen']] ?? $d['origen'],
                    'detalle'     => $d['detalle'] ?? '',
                    'valor'       => $d['valor'] ?? '',
                    'monto'       => $d['monto'] !== null ? number_format((float) $d['monto'], 2) : '',
                    'id_producto' => (int) $d['id_producto'],
                    'codigo'      => $d['codigo'] ?? '',
                    'nombre'      => $d['nombre'] ?? '',
                    'estado'      => ((int) ($d['status'] ?? 1) === 1) ? 'Activo' : 'Inactivo',
                    'fila'        => $filas[(int) $d['id_producto']] ?? null,
                ];
            }
            echo json_encode(['rows' => $rows], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['rows' => [], 'error' => 'No se pudo buscar en los detalles.']);
        }
    }

    public function searchAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        // Suelta el candado de la sesión: nada de aquí en adelante escribe $_SESSION, y
        // mientras está tomado las demás peticiones del mismo usuario (la búsqueda
        // siguiente al seguir tecleando, el sondeo del navbar) esperan en fila.
        $this->liberarSesion();

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $moduloKey = basename(self::RUTA_MODULO);
        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista($moduloKey);
        $buscar    = trim($_GET['b'] ?? $_POST['b'] ?? '');
        $page      = max(1, (int) ($_GET['page'] ?? $_POST['page'] ?? 1));
        $orden     = \App\Helpers\OrdenListado::leer($prefsVista, 'nombre');
        $ordenCol  = \App\Helpers\OrdenListado::primeraCol($orden, 'nombre');
        $ordenDir  = \App\Helpers\OrdenListado::primeraDir($orden);
        $perPage = $this->porPagina();

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        $result = $this->service->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden, true);
        $rows = $result['rows'];
        $total = $result['total'];
        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;

        $from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
        $to   = $total > 0 ? min($page * $perPage, $total) : 0;

        $empresaModel = new \App\models\Empresa();
        $empresaData = $empresaModel->getPorId($idEmpresa);
        $decPrecio = max(0, min(6, (int) ($empresaData['decimales_precio'] ?? 2)));

        ob_start();
        if (empty($rows)) {
            echo '<tr><td colspan="19" class="text-center py-5 text-muted"><i class="bi bi-box fs-3 d-block mb-2"></i>No se encontraron productos.</td></tr>';
        } else {
                foreach ($rows as $r) {
                $statusBadge = ((int)($r['status'] ?? 1) == 1)
                    ? '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-10">Activo</span>'
                    : '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-10">Inactivo</span>';

                $tipoBadge = (($r['tipo_produccion'] ?? '01') == '01') 
                    ? '<td class="text-center" data-col="tipo_produccion"><span class="badge rounded-pill bg-light text-dark border small"><i class="bi bi-box text-primary me-1"></i> Bien</span></td>'
                    : '<td class="text-center" data-col="tipo_produccion"><span class="badge rounded-pill bg-light text-dark border small"><i class="bi bi-gear-wide-connected text-info me-1"></i> Servicio</span></td>';

                $dataAttr = htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8');
                echo '<tr class="producto-row" role="button" data-row=\'' . $dataAttr . '\' onclick="abrirModalProductoEditar(this)">
                        <td class="ps-3 fw-bold" data-col="codigo">' . htmlspecialchars((string)($r['codigo'] ?? '')) . '</td>
                        <td data-col="codigo_auxiliar">' . htmlspecialchars((string)($r['codigo_auxiliar'] ?? '—')) . '</td>
                        <td data-col="codigo_barras">' . htmlspecialchars((string)($r['codigo_barras'] ?? '—')) . '</td>
                        <td data-col="nombre" class="text-wrap" style="max-width:300px"><span class="fw-medium">' . htmlspecialchars((string)($r['nombre'] ?? '')) . '</span></td>
                        ' . $tipoBadge . '
                        <td data-col="nombre_categoria">' . htmlspecialchars((string)($r['nombre_categoria'] ?? '—')) . '</td>
                        <td data-col="nombre_marca">' . htmlspecialchars((string)($r['nombre_marca'] ?? '—')) . '</td>
                        <td data-col="nombre_medida">' . htmlspecialchars((string)($r['nombre_medida'] ?? '—')) . '</td>
                        <td data-col="ubicacion">' . htmlspecialchars((string)($r['ubicacion'] ?? '—')) . '</td>
                        <td class="text-end fw-medium" data-col="precio_base">$' . number_format((float)($r['precio_base'] ?? 0), $decPrecio) . '</td>
                        <td class="text-center" data-col="nombre_tarifa_iva"><span class="small">' . htmlspecialchars((string)($r['nombre_tarifa_iva'] ?? '—')) . '</span></td>
                        <td class="text-end text-muted" data-col="valor_iva">$' . number_format((float)($r['valor_iva'] ?? 0), $decPrecio) . '</td>
                        <td class="text-end text-muted" data-col="valor_ice">$' . number_format((float)($r['valor_ice'] ?? 0), $decPrecio) . '</td>
                        <td class="text-end fw-bold text-primary" data-col="pvp">$' . number_format((float)($r['pvp'] ?? 0), $decPrecio) . '</td>
                        <td class="text-center" data-col="inventariable">' . (($r['inventariable'] ?? false) ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<i class="bi bi-x-circle text-muted"></i>') . '</td>
                        <td class="text-end" data-col="stock_minimo">' . number_format((float)($r['stock_minimo'] ?? 0), 2) . '</td>
                        <td class="text-end" data-col="stock_maximo">' . number_format((float)($r['stock_maximo'] ?? 0), 2) . '</td>
                        ' . $this->celdaSaldo($r) . '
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

    /**
     * Celda "Saldo" del listado: existencias sumando todas las bodegas.
     * Solo aplica a productos que manejan inventario; en el resto muestra "—".
     */
    private function celdaSaldo(array $r): string
    {
        $esInventariable = in_array((string)($r['inventariable'] ?? ''), ['1', 't', 'true'], true);
        if (!$esInventariable) {
            return '<td class="text-end" data-col="saldo_actual"><span class="text-muted">—</span></td>';
        }

        $saldo  = (float)($r['saldo_actual'] ?? 0);
        $abrev  = trim((string)($r['abreviatura_medida'] ?? ''));
        $clase  = $saldo < 0 ? ' text-danger' : '';
        $unidad = $abrev !== '' ? ' <span class="text-muted small">' . htmlspecialchars($abrev) . '</span>' : '';

        return '<td class="text-end fw-medium' . $clase . '" data-col="saldo_actual">'
             . number_format($saldo, 2) . $unidad . '</td>';
    }

    public function getDetalleAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $id = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        try {
            if ($id <= 0) throw new Exception('ID no válido');

            // Si trabaja con inventario, el costo se recalcula con el método de costeo de la
            // configuración de facturación. Un fallo aquí no debe impedir abrir la ficha.
            $recalculo = ['actualizado' => false, 'metodo' => null];
            try {
                $recalculo = $this->service->recalcularCostoAlAbrir($id, $idEmpresa, (int) $_SESSION['id_usuario']);
            } catch (\Throwable $e) {
                \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'recalcularCostoAlAbrir']);
            }

            $repo = new ProductoRepository();
            $producto = $repo->getDetalleCompleto($id, $idEmpresa);

            if (!$producto) throw new Exception('Producto no encontrado');

            $fmt = fn($d) => !empty($d) ? date('d-m-Y H:i:s', strtotime($d)) : '—';

            $enUso = $repo->estaUsadoEnDocumentos($id, $idEmpresa);
            $equivService = new ProductoEquivalenciaService();

            echo json_encode([
                'ok' => true,
                'data' => [
                    'creado_at' => $fmt($producto['created_at'] ?? null),
                    'creado_por' => $producto['creado_por_nombre'] ?? 'Sistema',
                    'actualizado_at' => $fmt($producto['updated_at'] ?? null),
                    'actualizado_por' => $producto['actualizado_por_nombre'] ?? '—',
                    'inventarios' => $producto['inventarios'] ?? [],
                    'precios' => $producto['precios'] ?? [],
                    'componentes' => $producto['componentes'] ?? [],
                    'variantes' => $producto['variantes'] ?? [],
                    'costo_producto' => $producto['costo_producto'] ?? 0,
                    'costo_recalculado' => !empty($recalculo['actualizado']),
                    'metodo_costeo' => $recalculo['metodo'] ?? null,
                    'stock_actual_general' => $producto['stock_actual_general'] ?? 0,
                    'stock_minimo' => $producto['stock_minimo'] ?? 0,
                    'stock_maximo' => $producto['stock_maximo'] ?? 0,
                    'imagen' => $producto['imagen'] ?? '',

                    'en_uso' => $enUso,
                    'homologaciones' => $producto['homologaciones'] ?? [],
                    'equivalencias_disponibles' => $equivService->disponible(),
                    'equivalentes' => $equivService->getEquivalentes($id, $idEmpresa),
                ]
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Pestaña Referencias: lo que se agrega a la lista de equivalentes al elegir un
     * producto en el buscador (él y, si ya tiene, sus propios equivalentes).
     * Sin id = solo informa si la función está disponible (ficha de un producto nuevo).
     */
    public function equivalenteParaAgregarAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $id = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        try {
            $equivService = new ProductoEquivalenciaService();
            $data = $id > 0 ? $equivService->getParaAgregar($id, $idEmpresa) : [];
            echo json_encode(['ok' => true, 'disponible' => $equivService->disponible(), 'data' => $data]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function searchAjaxSimple(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $q = trim($_GET['q'] ?? '');
        $tipo = trim($_GET['tipo'] ?? '');
        $exclude = (int) ($_GET['exclude'] ?? 0);

        try {
            $repo = new ProductoRepository();
            $data = $repo->searchSimple($idEmpresa, $q, 10, $tipo, $exclude);
            echo json_encode(['ok' => true, 'data' => $data]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function uploadImage(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        try {
            if (empty($_FILES['image'])) throw new Exception('No se envió ninguna imagen.');

            $file = $_FILES['image'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

            if (!in_array($ext, $allowed)) throw new Exception('Formato de imagen no permitido.');
            if ($file['size'] > 2 * 1024 * 1024) throw new Exception('La imagen excede los 2MB.');

            $uploadDir = MVC_ROOT . '/public/uploads/productos/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

            $fileName = uniqid('prod_') . '.' . $ext;
            $fullPath = $uploadDir . $fileName;

            if (move_uploaded_file($file['tmp_name'], $fullPath)) {
                // Ruta RELATIVA al directorio público (BASE_URL ya apunta a /public).
                // No incluir el prefijo 'public/' o la URL final quedaría con /public/public/.
                echo json_encode(['ok' => true, 'path' => 'uploads/productos/' . $fileName]);
            } else {
                throw new Exception('Error al mover el archivo al servidor.');
            }
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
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
        $idUsuario = (int) $_SESSION['id_usuario'];
        $db = \App\core\Database::getConnection();

        $data = [
            'categorias' => [],
            'marcas' => [],
            'tipos_medida' => [],

            'tarifas_iva' => [],
            'bodegas' => []
        ];

        $unidadesRepo = new \App\repositories\modulos\UnidadesMedidaRepository();

        // 1. Asegurar medidas base
        try {
            $medidasService = new \App\Services\modulos\MedidasService();
            $medidasService->asegurarMedidasBase($idEmpresa, $idUsuario);
        } catch (\Throwable $e) {}

        // 2. Categorías
        try {
            $st = $db->prepare("SELECT id, nombre FROM categorias WHERE id_empresa = ? AND eliminado = false ORDER BY nombre ASC");
            $st->execute([$idEmpresa]);
            $data['categorias'] = $st->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {}

        // 3. Marcas
        try {
            $st = $db->prepare("SELECT id, nombre FROM marcas WHERE id_empresa = ? AND eliminado = false ORDER BY nombre ASC");
            $st->execute([$idEmpresa]);
            $data['marcas'] = $st->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {}

        // 4. Tipos de Medida
        try {
            $data['tipos_medida'] = $unidadesRepo->getTiposActivos($idEmpresa);
        } catch (\Throwable $e) {}



        // 6. Tarifas IVA (Globales, no filtran por empresa)
        try {
            $st = $db->query("SELECT id, tarifa AS nombre, porcentaje_iva AS porcentaje FROM tarifa_iva WHERE status = 1 ORDER BY tarifa ASC");
            $data['tarifas_iva'] = $st->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {}

        // 7. Bodegas
        try {
            $bodegaRepo = new \App\repositories\modulos\BodegaRepository();
            $data['bodegas'] = $bodegaRepo->getBodegasPermitidas((int)$_SESSION['id_usuario'], $idEmpresa, (int)$_SESSION['nivel']);
        } catch (\Throwable $e) {}

        // 8. ICE de la empresa
        try {
            $data['ices'] = (new EmpresaRepository())->getIces($idEmpresa);
        } catch (\Throwable $e) {}

        // 9. Todas las unidades para componentes
        try {
            $data['unidades_todas'] = $unidadesRepo->getActivas($idEmpresa);
        } catch (\Throwable $e) {}

        // 10. IDs de medida default para tipo '01' (tipo medida "Unidad", unidad "Unidad")
        try {
            $medidasServiceDefault = new \App\Services\modulos\MedidasService();
            $data['medida_default'] = $medidasServiceDefault->getMedidaDefaultUnidad($idEmpresa);
        } catch (\Throwable $e) {}

        // 11. Ubicaciones ya usadas por otros productos (autocompletado del campo)
        try {
            $data['ubicaciones'] = (new ProductoRepository())->getUbicacionesDistintas($idEmpresa);
        } catch (\Throwable $e) {}

        echo json_encode(['ok' => true, 'data' => $data]);
        exit;
    }

    public function getUnidadesPorTipoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idTipo = (int) ($_GET['id_tipo'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        try {
            if ($idTipo <= 0) throw new \Exception('ID de tipo no válido');

            $medidasService = new \App\services\modulos\MedidasService();
            $unidades = $medidasService->listarUnidadesPorTipo($idEmpresa, $idTipo);

            echo json_encode([
                'ok' => true,
                'data' => $unidades
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function getSiguienteCodigoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $tipo = $_GET['tipo'] ?? '01'; // '01' o '02'
        $prefijo = trim($_GET['prefijo'] ?? '');

        try {
            // Con prefijo: el usuario ya eligió la familia (CM, CB, ...) y solo
            // se calcula su siguiente consecutivo. Sin prefijo: comportamiento
            // automático de siempre (adivina el prefijo más usado para el tipo).
            $nextCodigo = $prefijo !== ''
                ? $this->service->getSiguienteCodigoPorPrefijo($idEmpresa, $tipo, $prefijo)
                : $this->service->getSiguienteCodigo($idEmpresa, $tipo);
            echo json_encode(['ok' => true, 'codigo' => $nextCodigo]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Prefijos de código ya usados para un tipo de producción, para que el usuario elija de cuál familia sugerir el siguiente consecutivo. */
    public function getPrefijosCodigoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $tipo = $_GET['tipo'] ?? '01';

        try {
            $prefijos = $this->service->getPrefijosCodigo($idEmpresa, $tipo);
            echo json_encode(['ok' => true, 'data' => $prefijos]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function actualizarCostoAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $id = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        try {
            if ($id <= 0) throw new Exception('ID no válido');
            $costo = $this->service->actualizarCostoDesdeKardex($id, $idEmpresa, $idUsuario);
            echo json_encode(['ok' => true, 'costo' => $costo]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function actualizarCostoMasivoAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        try {
            $resumen = $this->service->actualizarCostoMasivo($idEmpresa, $idUsuarioFiltro, $idUsuario);
            echo json_encode(['ok' => true] + $resumen);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function exportPdf(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar    = trim($_GET['b'] ?? $_POST['b'] ?? '');
        // El enlace de exportar lleva el orden de pantalla en `orden=`; si se abre sin
        // parámetros, se respeta la preferencia guardada del usuario.
        $orden     = \App\Helpers\OrdenListado::leer(
            \App\Helpers\PreferenciasHelper::getPreferenciasVista(basename(self::RUTA_MODULO)),
            'nombre'
        );
        $ordenCol  = \App\Helpers\OrdenListado::primeraCol($orden, 'nombre');
        $ordenDir  = \App\Helpers\OrdenListado::primeraDir($orden);

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        $data = $this->service->getListado($idEmpresa, $buscar, 1, 0, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden, true);
        $rows = $data['rows'];

        try {
            $empresaModel = new \App\models\Empresa();
            $empresa = $empresaModel->getPorId($idEmpresa);
            $nombreEmpresa = $empresa['nombre'] ?? 'REPORTE';
            $decPrecio = max(0, min(6, (int) ($empresa['decimales_precio'] ?? 2)));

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
                    <h2>Catálogo de Productos</h2>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th style="width: 12%">Código</th>
                            <th style="width: 38%">Nombre / Razón</th>
                            <th style="width: 13%">Categoría</th>
                            <th style="width: 12%">Marca</th>
                            <th style="width: 15%">Ubicación</th>
                            <th style="width: 10%">Precio</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><?= htmlspecialchars((string)($r['codigo'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($r['nombre'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($r['nombre_categoria'] ?? '-')) ?></td>
                                <td><?= htmlspecialchars((string)($r['nombre_marca'] ?? '-')) ?></td>
                                <td><?= htmlspecialchars((string)($r['ubicacion'] ?? '-')) ?></td>
                                <td>$<?= number_format((float)($r['precio_base'] ?? 0), $decPrecio) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </page>
<?php
            $content = ob_get_clean();

            $html2pdf = new \Spipu\Html2Pdf\Html2Pdf('P', 'A4', 'es');
            $html2pdf->writeHTML($content);
            $html2pdf->output('Productos_' . date('Ymd_His') . '.pdf', 'D');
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
            \App\Helpers\PreferenciasHelper::getPreferenciasVista(basename(self::RUTA_MODULO)),
            'nombre'
        );
        $ordenCol  = \App\Helpers\OrdenListado::primeraCol($orden, 'nombre');
        $ordenDir  = \App\Helpers\OrdenListado::primeraDir($orden);

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        $data = $this->service->getListado($idEmpresa, $buscar, 1, 0, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden, true);
        $rows = $data['rows'];

        try {
            $empresaModel = new \App\models\Empresa();
            $empresa = $empresaModel->getPorId($idEmpresa);
            $nombreEmpresa = $empresa['nombre'] ?? '';
            $decPrecio = max(0, min(6, (int) ($empresa['decimales_precio'] ?? 2)));

            $autoload = MVC_ROOT . '/vendor/autoload.php';
            if (file_exists($autoload)) {
                require_once $autoload;
            }

            $headers = ['Código', 'Código Barras', 'Nombre', 'Categoría', 'Marca', 'Ubicación', 'Tipo IVA', 'Precio Base', 'IVA', 'ICE', 'PVP', 'Costo', 'Margen', 'Utilidad %', 'Saldo', 'Unidad', 'Estado'];
            $exportData = [];
            foreach ($rows as $r) {
                // Saldo solo para productos que manejan inventario (suma de todas las bodegas).
                $esInventariable = in_array((string)($r['inventariable'] ?? ''), ['1', 't', 'true'], true);
                $saldo  = $esInventariable ? number_format((float)($r['saldo_actual'] ?? 0), 2) : '';
                $unidad = $esInventariable ? (string)($r['nombre_medida'] ?? '') : '';

                // Margen = Precio Base - Costo (sin impuestos). Utilidad % = margen sobre el costo (markup).
                $precioBase   = (float)($r['precio_base'] ?? 0);
                $costo        = (float)($r['costo_producto'] ?? 0);
                $margen       = $precioBase - $costo;
                $utilidadPorc = $costo > 0 ? ($margen / $costo) * 100 : 0;

                $exportData[] = [
                    (string)($r['codigo'] ?? ''),
                    (string)($r['codigo_barras'] ?? ''),
                    (string)($r['nombre'] ?? ''),
                    (string)($r['nombre_categoria'] ?? ''),
                    (string)($r['nombre_marca'] ?? ''),
                    (string)($r['ubicacion'] ?? ''),
                    (string)($r['nombre_tarifa_iva'] ?? ''),
                    number_format($precioBase, $decPrecio),
                    number_format((float)($r['valor_iva'] ?? 0), $decPrecio),
                    number_format((float)($r['valor_ice'] ?? 0), $decPrecio),
                    number_format((float)($r['pvp'] ?? 0), $decPrecio),
                    number_format($costo, 2),
                    number_format($margen, $decPrecio),
                    number_format($utilidadPorc, 2) . '%',
                    $saldo,
                    $unidad,
                    ((int)($r['status'] ?? 1) === 1 ? 'Activo' : 'Inactivo')
                ];
            }

            $reportService = new \App\Services\ReportService();
            $reportService->exportToExcel('Productos', $headers, $exportData, 'Lista de Productos', $nombreEmpresa);
            exit;
        } catch (\Throwable $e) {
            header('Content-Type: text/html');
            echo "Error al generar Excel: " . $e->getMessage();
            exit;
        }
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

            $guardado = (new ProductoRepository())->findById($id, $data['id_empresa']);
            $replicado = $this->replicarSiCorresponde($guardado ?: array_merge($data, ['id' => $id]));

            // 'producto': la ficha se queda abierta y se recarga con lo guardado (ya con su id).
            echo json_encode(['ok' => true, 'msg' => 'Producto creado correctamente.', 'id' => $id, 'producto' => $guardado, 'replicado' => $replicado]);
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
            if ($id <= 0) throw new Exception('ID inválido.');
            $this->service->actualizar($id, $idEmpresa, $data);

            $guardado = (new ProductoRepository())->findById($id, $idEmpresa);
            $replicado = $this->replicarSiCorresponde($guardado ?: array_merge($data, ['id' => $id]));

            echo json_encode(['ok' => true, 'msg' => 'Producto actualizado correctamente.', 'id' => $id, 'producto' => $guardado, 'replicado' => $replicado]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // ─── REPLICACIÓN ENTRE EMPRESAS ────────────────────────────────────────────
    // empresasCandidatasReplicacion() / filtrarEmpresasDestinoPermitidas() viven
    // en BaseModuloController (compartidas con Clientes y futuros módulos).

    public function empresasDestinoAjax(): void
    {
        $this->requireCrear();
        $this->empresasDestinoAjaxResponse();
    }

    /** Replica el producto recién guardado hacia las empresas destino marcadas en el formulario (si las hay). */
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
     * Botón masivo: copia TODOS los productos de la empresa activa hacia una
     * empresa destino elegida por el usuario. No duplica: solo crea los que
     * faltan o reactiva los que estaban eliminados.
     */
    public function replicarTodosAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        $idEmpresaDestino = (int) ($_POST['id_empresa_destino'] ?? 0);
        $idEmpresaOrigen = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        try {
            if ($idEmpresaDestino <= 0) {
                throw new Exception('Seleccione la empresa destino.');
            }
            $filtro = $this->filtrarEmpresasDestinoPermitidas([$idEmpresaDestino]);
            if (empty($filtro['permitidas'])) {
                throw new Exception('No tiene permiso para crear productos en la empresa destino, o no la tiene asignada.');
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
            if ($id <= 0) throw new Exception('ID no válido.');
            $this->service->eliminar($id, $idEmpresa, $idUsuario);
            echo json_encode(['ok' => true, 'msg' => 'Producto eliminado correctamente.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function deleteHomologacionAjax(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');

        $id = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        try {
            if ($id <= 0) throw new Exception('ID de homologación no válido.');
            $this->service->eliminarHomologacion($id, $idEmpresa, $idUsuario);
            echo json_encode(['ok' => true, 'msg' => 'Homologación eliminada correctamente.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    private function recogerDatosFormulario(): array
    {
        return [
            'codigo'                => trim($_POST['codigo'] ?? ''),
            'nombre'                => trim($_POST['nombre'] ?? ''),
            'codigo_auxiliar'       => trim($_POST['codigo_auxiliar'] ?? ''),
            'codigo_barras'         => trim($_POST['codigo_barras'] ?? ''),
            'precio_base'           => empty($_POST['precio_base']) ? 0 : (float)$_POST['precio_base'],
            'tipo_produccion'       => trim($_POST['tipo_produccion'] ?? '01'),
            'tarifa_iva'            => empty($_POST['tarifa_iva']) ? 2 : (int)$_POST['tarifa_iva'],
            'id_medida'             => empty($_POST['id_medida']) ? null : (int)$_POST['id_medida'],
            'id_tipo_medida'        => empty($_POST['id_tipo_medida']) ? null : (int)$_POST['id_tipo_medida'],
            'status'                => (int) ($_POST['status'] ?? 1),
            'id_ice'                => empty($_POST['id_ice']) ? null : (int)$_POST['id_ice'],
            'valor_ice'             => empty($_POST['valor_ice']) ? null : (float)$_POST['valor_ice'],
            'codigo_ice'            => trim($_POST['codigo_ice'] ?? ''),
            'nombre_ice'            => trim($_POST['nombre_ice'] ?? ''),
            'inventariable'         => isset($_POST['inventariable']) && $_POST['inventariable'] == '1',
            'excluir_recargo_servicio' => isset($_POST['excluir_recargo_servicio']) && $_POST['excluir_recargo_servicio'] == '1',
            'precio_editable_comanda'  => isset($_POST['precio_editable_comanda']) && $_POST['precio_editable_comanda'] == '1',

            'id_categoria'          => empty($_POST['id_categoria']) ? null : (int)$_POST['id_categoria'],
            'id_marca'              => empty($_POST['id_marca']) ? null : (int)$_POST['id_marca'],
            'ubicacion'             => trim($_POST['ubicacion'] ?? ''),
            'imagen'                => trim($_POST['imagen'] ?? ''),
            'costo_producto'        => empty($_POST['costo_producto']) ? 0 : (float)$_POST['costo_producto'],
            'stock_minimo'          => empty($_POST['stock_minimo']) ? 0 : (float)$_POST['stock_minimo'],
            'stock_maximo'          => empty($_POST['stock_maximo']) ? 0 : (float)$_POST['stock_maximo'],
            // OJO: el modal estándar de edición de producto no gestiona bodegas (no manda
            // este campo) — si no viene, la clave debe quedar ausente/null, NUNCA en [],
            // porque ProductoService::crear()/actualizar() usa isset($data['inventarios'])
            // para decidir si llama a syncInventarios() (que borra todas las bodegas del
            // producto y solo reactiva las que vengan en el array). Un [] por defecto
            // disparaba ese borrado en cada guardado normal, dejando el stock invisible en
            // Existencias aunque el kardex siguiera correcto (ver reporte de inventarios).
            // Solo bodega y mínimos/máximos: el stock se mueve únicamente desde Inventario (con su
            // permiso, período contable y asiento). Un 'ajuste' o 'stock_actual' armado en esta
            // petición movía el kardex con solo el permiso de actualizar Productos.
            'inventarios'           => !empty($_POST['inventarios'])
                ? array_map(static fn($inv) => is_array($inv)
                    ? array_diff_key($inv, array_flip(['ajuste', 'stock_actual', 'observaciones_ajuste', 'lote_ajuste']))
                    : $inv, (array) json_decode($_POST['inventarios'], true))
                : null,
            'precios'               => !empty($_POST['precios']) ? json_decode($_POST['precios'], true) : [],
            'componentes'           => !empty($_POST['componentes']) ? json_decode($_POST['componentes'], true) : [],
            'variantes'             => !empty($_POST['variantes']) ? json_decode($_POST['variantes'], true) : [],
            // Pestaña Referencias. Igual que 'inventarios': si no viene (la ficha no cargó la
            // lista, otra pantalla que reutiliza el modal), queda null y no se toca nada;
            // '[]' sí significa "sin equivalentes".
            'equivalentes'          => isset($_POST['equivalentes']) ? (json_decode((string) $_POST['equivalentes'], true) ?: []) : null,
            'equivalentes_vistos'   => isset($_POST['equivalentes_vistos']) ? (json_decode((string) $_POST['equivalentes_vistos'], true) ?: []) : [],
            'opciones'           => json_encode([
                'compra' => isset($_POST['opc_compra']) && $_POST['opc_compra'] === '1',
                'venta'  => isset($_POST['opc_venta'])  && $_POST['opc_venta']  === '1',
            ]),
        ];
    }

    /** Libera el candado de la sesión PHP (leer $_SESSION sigue disponible). */
    private function liberarSesion(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }
}
