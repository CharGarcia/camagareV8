<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\repositories\modulos\OrdenCarWashRepository;
use App\Rules\modulos\OrdenCarWashRules;
use App\Services\LogSistemaService;
use App\Services\modulos\OrdenCarWashService;
use Exception;

/**
 * Servicio Car-Wash.
 *
 * Registra el ingreso de vehículos al lavadero, los servicios/productos que se
 * realizan, las novedades encontradas y la próxima cita. Desde la orden se puede
 * generar un documento de venta (Factura SRI o Recibo de Venta) — ver Fase 2.
 */
class CarWashController extends BaseModuloController
{
    // Pestaña Mantenimiento de la orden (aceite de motor, de caja…) con el permiso de Car-Wash.
    use \App\Traits\MantenimientoVehiculoTrait;

    private OrdenCarWashService $service;
    private OrdenCarWashRepository $repository;
    private const RUTA_MODULO = 'modulos/car-wash';
    private const TIPO_SECUENCIAL = 'Ordenes car-wash';

    public function __construct()
    {
        parent::__construct();
        $this->repository = new OrdenCarWashRepository();
        $rules      = new OrdenCarWashRules();
        $logService = new LogSistemaService();
        $this->service = new OrdenCarWashService($this->repository, $rules, $logService);
    }

    protected function getRutaModulo(): string
    {
        return self::RUTA_MODULO;
    }

    // ─── Vista principal (tablero + historial) ────────────────────────────────

    public function index(): void
    {
        $this->requireLeer();
        $perm = $this->getPermisos();
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista(self::RUTA_MODULO);

        $buscar   = trim($_GET['b'] ?? '');
        $buscar   = $this->filtroDesdeAviso($buscar); // clic en el aviso del navbar (órdenes en borrador)
        $page     = max(1, (int) ($_GET['page'] ?? 1));
        $ordenCol = trim($_GET['sort'] ?? $prefsVista['__ordenCol__'] ?? 'fecha_ingreso');
        $ordenDir = strtoupper(trim($_GET['dir'] ?? $prefsVista['__ordenDir__'] ?? 'desc'));
        $perPage = $this->porPagina();

        $idUsuarioFiltro = empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null;

        // Listado estándar
        $result = $this->service->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro);
        $rows  = $result['rows'];
        $total = $result['total'];
        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;

        $empresaData = $this->getEmpresaConfig($idEmpresa);

        // Series (puntos de emisión) para la numeración y bodegas (emisión de documento).
        $empresaRepo = new \App\repositories\modulos\EmpresaRepository();
        $secRepo = new \App\repositories\SecuencialRepository();
        $puntos = [];
        $modoIvaEst = [];
        foreach ($empresaRepo->getPuntosEmision($idEmpresa) as $p) {
            $config = $secRepo->getConfigSecuencial((int) $p['id'], 'Ordenes car-wash');
            if (empty($config['id'])) {
                continue;
            }
            // Modo de IVA del establecimiento de la serie: la pantalla calcula igual que el
            // servidor al guardar y al facturar (no con el del primer establecimiento).
            $idEst = (int) ($p['id_establecimiento'] ?? 0);
            if (!isset($modoIvaEst[$idEst])) {
                try {
                    $modoIvaEst[$idEst] = \App\Helpers\IvaSubtotal::modo($empresaRepo->getEstablecimientoConfig($idEst) ?: []);
                } catch (\Throwable $e) {
                    $modoIvaEst[$idEst] = 'linea_linea';
                }
            }
            $p['calculo_iva'] = $modoIvaEst[$idEst];
            $puntos[] = $p;
        }
        // Series usadas realmente en órdenes existentes (para el filtro del listado, distinto
        // de $puntos que es "en qué serie se puede emitir un documento nuevo").
        $seriesFiltro = $this->repository->getSeriesDistintas($idEmpresa);
        // Usuarios que registraron órdenes (select "Usuario" del modal de filtros).
        $usuariosFiltro = $this->repository->getUsuariosConOrdenes($idEmpresa);
        $bodegaRepo = new \App\repositories\modulos\BodegaRepository();
        $bodegas = $bodegaRepo->getBodegasPermitidas((int) $_SESSION['id_usuario'], $idEmpresa, (int) ($_SESSION['nivel'] ?? 1));
        $tarifasIva = $this->repository->getTarifasIva();
        $unidades   = $this->repository->getUnidadesMedida($idEmpresa);

        // Enlaces «Editar» de cliente/vehículo en la orden: abren el modal de esos módulos,
        // así que solo se muestran a quien puede leer y modificar en ellos.
        $puedeEditar = function (string $ruta): bool {
            $p = $this->permisosModuloPorRuta($ruta);
            return !empty($p['ver']) && (!empty($p['actualizar']) || !empty($p['todo']));
        };

        $this->viewWithLayout('layouts.main', 'modulos.car_wash.index', [
            'titulo'      => 'Servicio Car-Wash',
            'perm'        => $perm,
            'puedeEditarCliente'  => $puedeEditar('modulos/clientes'),
            'puedeEditarVehiculo' => $puedeEditar('modulos/vehiculos'),
            'reporteSalidaDisponible' => $this->service->reporteSalidaDisponible(),
            'rutaModulo'  => self::RUTA_MODULO,
            'empresa'     => $empresaData,
            'puntos'      => $puntos,
            'seriesFiltro' => $seriesFiltro,
            'usuariosFiltro' => $usuariosFiltro,
            'bodegas'     => $bodegas,
            'tarifasIva'  => $tarifasIva,
            'unidades'    => $unidades,
            'rows'        => $rows,
            'total'       => $total,
            'page'        => $page,
            'totalPages'  => $totalPages,
            'perPage'     => $perPage,
            'buscar'      => $buscar,
            'ordenCol'    => $ordenCol,
            'ordenDir'    => $ordenDir,
            'vistaConfig' => $prefsVista,
        ]);
    }

    public function searchAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista(self::RUTA_MODULO);
        $buscar   = trim($_GET['b'] ?? $_GET['q'] ?? '');
        $page     = max(1, (int) ($_GET['page'] ?? 1));
        $ordenCol = trim($_GET['sort'] ?? $prefsVista['__ordenCol__'] ?? 'fecha_ingreso');
        $ordenDir = strtoupper(trim($_GET['dir'] ?? $prefsVista['__ordenDir__'] ?? 'desc'));
        $perPage = $this->porPagina();

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null;

        $result = $this->service->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro);
        $rows  = $result['rows'];
        $total = $result['total'];
        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;

        $from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
        $to   = $total > 0 ? min($page * $perPage, $total) : 0;

        ob_start();
        if (empty($rows)) {
            echo '<tr><td colspan="7" class="text-center py-5 text-muted"><i class="bi bi-droplet-half fs-3 d-block mb-2"></i>No se encontraron órdenes.</td></tr>';
        } else {
            foreach ($rows as $r) {
                echo self::filaHistorial($r);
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
     * Pestaña "Detalles" del buscador (FiltrosModal): búsqueda libre dentro de las
     * órdenes (servicios/productos y novedades). Aplica registros propios (§6).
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

        $rows = [];
        foreach ($this->service->buscarEnDetalles($idEmpresa, $q, $idUsuarioFiltro, 50) as $r) {
            $esLinea = ($r['origen'] === 'LINEA');
            $rows[] = [
                'origen'       => $esLinea ? ($r['tipo'] === 'producto' ? 'Producto' : 'Servicio') : 'Novedad',
                'referencia'   => $esLinea ? ($r['referencia'] ?? '') : ucfirst((string) ($r['tipo'] ?? '')),
                'descripcion'  => $r['descripcion'] ?? '',
                'cantidad'     => $r['cantidad'] !== null ? rtrim(rtrim(number_format((float) $r['cantidad'], 2, '.', ''), '0'), '.') : '',
                'monto'        => $r['monto'] !== null ? number_format((float) $r['monto'], 2) : '',
                'id_orden'     => (int) $r['id_orden'],
                'numero_orden' => $r['numero_orden'] ?? '',
                'fecha'        => !empty($r['fecha_ingreso']) ? date('d-m-Y', strtotime($r['fecha_ingreso'])) : '',
                'placa'        => $r['placa'] ?? '',
                'cliente'      => $r['cliente'] ?? '',
                'estado'       => ucfirst((string) ($r['estado'] ?? 'borrador')),
            ];
        }
        echo json_encode(['rows' => $rows], JSON_UNESCAPED_UNICODE);
    }

    /** Refresca las tarjetas del tablero operativo. */
    public function tableroAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null;

        $tablero = $this->service->getTablero($idEmpresa, $idUsuarioFiltro);
        echo json_encode(['ok' => true, 'data' => $tablero]);
        exit;
    }

    // ─── Crear / actualizar ───────────────────────────────────────────────────

    public function store(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        try {
            $input = json_decode(file_get_contents('php://input'), true);
            if (!$input) {
                throw new Exception("Datos no recibidos.");
            }
            $input['id_empresa'] = (int) $_SESSION['id_empresa'];
            $input['id_usuario'] = (int) $_SESSION['id_usuario'];
            // Cambiar el intervalo de un mantenimiento requiere permiso de modificar (no viene del navegador).
            $input['puede_configurar_mant'] = $this->mantPuedeConfigurar();

            if (!empty($input['id'])) {
                $this->requireActualizar();
                $this->service->actualizar((int) $input['id'], $input['id_empresa'], $input);
                echo json_encode(['ok' => true, 'msg' => 'Orden actualizada correctamente.']);
            } else {
                $id = $this->service->crear($input);
                echo json_encode(['ok' => true, 'msg' => 'Orden registrada correctamente.', 'id' => $id]);
            }
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function cambiarEstadoAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        try {
            $id     = (int) ($_POST['id'] ?? 0);
            $estado = trim($_POST['estado'] ?? '');
            if ($id <= 0) throw new Exception("ID no válido.");

            $this->service->cambiarEstado($id, (int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario'], $estado);
            echo json_encode(['ok' => true, 'msg' => 'Estado actualizado.']);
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
            if ($id <= 0) throw new Exception("ID no válido.");

            $this->service->eliminar($id, (int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario']);
            echo json_encode(['ok' => true, 'msg' => 'Orden eliminada.']);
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
            $data = $this->service->getDetalleCompleto($id, (int) $_SESSION['id_empresa']);
            if (!$data) throw new Exception("Orden no encontrada.");
            echo json_encode(['ok' => true, 'data' => $data]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Pestaña Historial del modal: órdenes de la empresa por vehículo o por cliente.
     * GET modo=vehiculo|cliente, q (texto) o id_vehiculo / id_cliente (exacto).
     */
    public function historialAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        try {
            $modo       = ($_GET['modo'] ?? 'vehiculo') === 'cliente' ? 'cliente' : 'vehiculo';
            $q          = trim($_GET['q'] ?? '');
            $idVehiculo = (int) ($_GET['id_vehiculo'] ?? 0) ?: null;
            $idCliente  = (int) ($_GET['id_cliente'] ?? 0) ?: null;
            if ($q === '' && !$idVehiculo && !$idCliente) {
                echo json_encode(['ok' => true, 'data' => [], 'proxima_cita' => null]);
                exit;
            }
            $perm = $this->getPermisos();
            $idUsuarioFiltro = empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null;
            $idEmpresa = (int) $_SESSION['id_empresa'];
            // Solo lectura: se suelta el candado de la sesión para que esta consulta no haga
            // fila detrás de las demás peticiones que dispara el modal al abrir (ni las frene).
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

            $hist = $this->service->getHistorial($idEmpresa, $modo, $q, $idVehiculo, $idCliente, $idUsuarioFiltro);
            $rows = $hist['ordenes'];
            foreach ($rows as &$r) {
                $r['fecha'] = !empty($r['fecha_ingreso']) ? date('d-m-Y H:i:s', strtotime($r['fecha_ingreso'])) : '';
            }
            unset($r);
            echo json_encode(['ok' => true, 'data' => $rows, 'proxima_cita' => $hist['proxima_cita']], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'data' => [], 'error' => $e->getMessage()]);
        }
        exit;
    }

    // ─── PDF de la orden (encabezado estilo comprobante de ingresos) ──────────

    public function exportarPdfAjax(): void
    {
        $this->requireLeer();

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        if (!$id) { http_response_code(400); echo 'ID requerido'; exit; }

        try {
            $orden = $this->service->getDetalleCompleto($id, $idEmpresa);
            if (!$orden) { http_response_code(404); echo 'Orden no encontrada'; exit; }

            $empresa = $this->cargarEmpresaPdf($idEmpresa, $orden['id_punto_emision'] ?? null);
            (new \App\Services\modulos\OrdenCarWashPdfService())->generar($orden, $empresa, 'D');
        } catch (\Throwable $e) {
            http_response_code(500);
            echo 'Error al generar PDF: ' . $e->getMessage();
        }
        exit;
    }

    /**
     * Acta de ingreso del vehículo (PDF aparte): datos del vehículo y cliente, condiciones de
     * ingreso, novedades y servicios solicitados, con firmas. Constancia de cómo ingresa.
     */
    public function exportarIngresoPdfAjax(): void
    {
        $this->requireLeer();

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        if (!$id) { http_response_code(400); echo 'ID requerido'; exit; }

        try {
            $orden = $this->service->getDetalleCompleto($id, $idEmpresa);
            if (!$orden) { http_response_code(404); echo 'Orden no encontrada'; exit; }

            $empresa = $this->cargarEmpresaPdf($idEmpresa, $orden['id_punto_emision'] ?? null);
            (new \App\Services\modulos\OrdenCarWashPdfService())->generarIngreso($orden, $empresa, 'D');
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            http_response_code(500);
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                header('Content-Type: application/json');
                echo json_encode(['error' => 'Error al generar el acta de ingreso: ' . $e->getMessage()]);
            } else {
                echo 'Error al generar el acta de ingreso: ' . $e->getMessage();
            }
        }
        exit;
    }

    /**
     * Reporte de salida del vehículo (PDF aparte): servicios realizados y el texto de la
     * pestaña "Reporte de salida" (trabajo hecho, recomendaciones, qué hacer en la próxima cita).
     */
    public function exportarSalidaPdfAjax(): void
    {
        $this->requireLeer();

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        if (!$id) { http_response_code(400); echo 'ID requerido'; exit; }

        try {
            $orden = $this->service->getDetalleCompleto($id, $idEmpresa);
            if (!$orden) { http_response_code(404); echo 'Orden no encontrada'; exit; }

            $empresa = $this->cargarEmpresaPdf($idEmpresa, $orden['id_punto_emision'] ?? null);
            (new \App\Services\modulos\OrdenCarWashPdfService())->generarSalida($orden, $empresa, 'D');
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            http_response_code(500);
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                header('Content-Type: application/json');
                echo json_encode(['error' => 'Error al generar el reporte de salida: ' . $e->getMessage()]);
            } else {
                echo 'Error al generar el reporte de salida: ' . $e->getMessage();
            }
        }
        exit;
    }

    /** Guarda solo el Reporte de salida (también en una orden ya facturada; no en una anulada). */
    public function guardarReporteSalidaAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        try {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0) throw new Exception("ID no válido.");
            $this->service->guardarReporteSalida($id, (int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario'], $_POST['reporte_salida_html'] ?? null);
            echo json_encode(['ok' => true, 'msg' => 'Reporte de salida guardado.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Guarda solo la pestaña Mantenimiento (también en una orden ya facturada; no en una anulada). */
    public function guardarMantenimientosAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        try {
            $input = json_decode(file_get_contents('php://input'), true) ?: [];
            $id = (int) ($input['id'] ?? 0);
            if ($id <= 0) throw new Exception("ID no válido.");
            $this->service->guardarMantenimientos($id, (int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario'],
                is_array($input['mantenimientos'] ?? null) ? $input['mantenimientos'] : [], $this->mantPuedeConfigurar());
            echo json_encode(['ok' => true, 'msg' => 'Mantenimientos guardados.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Envía por correo el PDF de la orden o, con tipo=ingreso / tipo=salida, el Acta de
     * ingreso o el Reporte de salida del vehículo (mismo patrón que consignaciones de venta).
     */
    public function enviarCorreoAjax(): void
    {
        ob_start();
        $this->requireLeer();
        // Soltar el candado de la sesión antes de armar y enviar el correo: si no, las demás
        // peticiones del usuario hacen fila hasta que termine.
        session_write_close();
        header('Content-Type: application/json');

        $id        = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        if (!$id) { if (ob_get_level() > 0) ob_end_clean(); echo json_encode(['ok' => false, 'mensaje' => 'ID requerido.']); exit; }

        try {
            $orden = $this->service->getDetalleCompleto($id, $idEmpresa);
            if (!$orden) { if (ob_get_level() > 0) ob_end_clean(); echo json_encode(['ok' => false, 'mensaje' => 'Orden no encontrada.']); exit; }

            $empresa  = $this->cargarEmpresaPdf($idEmpresa, $orden['id_punto_emision'] ?? null);
            $tipoPdf   = (string) ($_POST['tipo'] ?? '');
            $esIngreso = $tipoPdf === 'ingreso';
            $esSalida  = $tipoPdf === 'salida';
            $pdfSvc   = new \App\Services\modulos\OrdenCarWashPdfService();
            $pdfString = $esIngreso ? $pdfSvc->generarIngreso($orden, $empresa, 'S')
                : ($esSalida ? $pdfSvc->generarSalida($orden, $empresa, 'S') : $pdfSvc->generar($orden, $empresa, 'S'));

            $numero = trim((string)($orden['numero_orden'] ?? ''));

            // Destinatarios: los del formulario o, en su defecto, el correo del cliente.
            $correosDestino = trim($_POST['correos'] ?? '');
            if ($correosDestino === '') {
                $correosDestino = (string)($orden['cliente_email'] ?? '');
            }
            if ($correosDestino === '') {
                if (ob_get_level() > 0) ob_end_clean();
                echo json_encode(['ok' => false, 'mensaje' => 'El cliente no tiene correo registrado. Ingrese uno para enviar.']);
                exit;
            }

            $clienteNombre = (string)($orden['cliente_nombre'] ?? 'Cliente');
            $empresaNombre = (string)($empresa['nombre'] ?? '');
            $placa  = trim((string)($orden['placa'] ?? ''));
            $asunto = ($esIngreso ? 'Acta de ingreso del vehículo ' . $placa . ' — Orden '
                    : ($esSalida ? 'Reporte de salida del vehículo ' . $placa . ' — Orden ' : 'Orden Car-Wash '))
                . ($numero !== '' ? $numero : '') . ($empresaNombre !== '' ? ' — ' . $empresaNombre : '');
            if ($esIngreso) {
                $parrafo = 'Adjunto encontrará el acta de ingreso de su vehículo <strong>' . htmlspecialchars($placa) . '</strong> (orden <strong>' . htmlspecialchars($numero) . '</strong>): deja constancia de las condiciones en que ingresa y de los servicios solicitados.';
            } elseif ($esSalida) {
                $parrafo = 'Adjunto encontrará el reporte de salida de su vehículo <strong>' . htmlspecialchars($placa) . '</strong> (orden <strong>' . htmlspecialchars($numero) . '</strong>): los trabajos realizados, nuestras recomendaciones y lo que conviene revisar en su próxima cita.';
            } else {
                $parrafo = 'Adjunto encontrará el comprobante de la orden de servicio <strong>' . htmlspecialchars($numero) . '</strong>.';
            }
            // Próximos mantenimientos (aceite de motor, de caja…): en el correo de la orden y del
            // reporte de salida, para que el cliente los vea sin abrir el adjunto.
            $mantHtml = '';
            if (!$esIngreso && !empty($orden['mantenimientos'])) {
                $filas = '';
                foreach ($orden['mantenimientos'] as $m) {
                    if ($m['proximo_km'] === null) continue;
                    $filas .= '<tr><td style="padding:4px 10px;border-bottom:1px solid #eee;">' . htmlspecialchars($m['servicio'])
                        . ($m['realizado'] ? ' <span style="color:#198754;">(cambiado hoy)</span>' : '') . '</td>'
                        . '<td style="padding:4px 10px;border-bottom:1px solid #eee;text-align:right;"><strong>'
                        . htmlspecialchars(\App\Services\modulos\VehiculoMantenimientoService::km($m['proximo_km'])) . '</strong></td></tr>';
                }
                if ($filas !== '') {
                    $mantHtml = "<p style='margin-bottom:4px;'><strong>Próximos mantenimientos de su vehículo:</strong></p>"
                        . "<table style='border-collapse:collapse;font-size:14px;'>"
                        . "<tr><th style='padding:4px 10px;text-align:left;border-bottom:2px solid #ddd;'>Servicio</th>"
                        . "<th style='padding:4px 10px;text-align:right;border-bottom:2px solid #ddd;'>Próximo cambio</th></tr>"
                        . $filas . '</table>';
                }
            }
            $cuerpo = "<div style='font-family:Arial,sans-serif;line-height:1.5;'>"
                . "<p>Estimad@ " . htmlspecialchars($clienteNombre) . ",</p>"
                . "<p>" . $parrafo . "</p>"
                . $mantHtml
                . "<p>Saludos cordiales,<br>" . htmlspecialchars($empresaNombre) . "</p>"
                . "</div>";

            $emailSvc = new \App\Services\EnvioDocumentosSRIService();
            $enviado  = $emailSvc->enviarPdfSimple(
                $idEmpresa, $correosDestino, $clienteNombre, $asunto, $cuerpo, $pdfString,
                ($esIngreso ? 'Acta_Ingreso_' : ($esSalida ? 'Reporte_Salida_' : 'Orden_CarWash_')) . ($numero !== '' ? $numero : 'orden'), $empresaNombre
            );

            if (ob_get_level() > 0) ob_end_clean();
            echo json_encode($enviado
                ? ['ok' => true, 'mensaje' => 'Correo enviado correctamente.']
                : ['ok' => false, 'mensaje' => 'No se pudo enviar el correo. Verifica la configuración de correo o el destinatario.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            if (ob_get_level() > 0) ob_end_clean();
            echo json_encode(['ok' => false, 'mensaje' => 'Error al enviar correo: ' . $e->getMessage()]);
        }
        exit;
    }

    /** Datos de la empresa (con logo del establecimiento y config) para el PDF. */
    private function cargarEmpresaPdf(int $idEmpresa, $idPuntoEmision = null): array
    {
        $empresaModel = new \App\models\Empresa();
        $empresa = $empresaModel->getPorId($idEmpresa) ?? [];
        $establecimientos = $empresaModel->getEstablecimientos($idEmpresa);
        if (!empty($establecimientos[0]['logo_ruta'])) {
            $empresa['logo_ruta'] = $establecimientos[0]['logo_ruta'];
        }
        try {
            $estRepo   = new \App\repositories\modulos\EmpresaRepository();
            $estConfig = $estRepo->getEstablecimientoConfig((int) ($establecimientos[0]['id'] ?? 0));
            if ($estConfig) { $empresa = array_merge($empresa, $estConfig); }
        } catch (\Throwable $e) {}
        \App\Helpers\LogoPuntoEmision::aplicar($empresa, $idEmpresa, $idPuntoEmision);
        return $empresa;
    }

    // ─── Secuencial (mismas reglas que recibo de venta) ───────────────────────

    public function getSecuencialAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idPunto = (int) ($_GET['id_punto_emision'] ?? 0);
        if ($idPunto <= 0) {
            echo json_encode(['ok' => false, 'msg' => 'Punto de emisión no válido.']);
            exit;
        }
        $secuencialService = new \App\Services\SecuencialService();
        // Fecha del documento: solo pesa si este tipo numera por fecha de emisión
        // (Empresa → Secuenciales); en modo consecutivo el servidor la ignora.
        $fecha = trim($_GET['fecha'] ?? '') ?: null;
        $res = $secuencialService->obtenerSiguienteSecuencial($idPunto, self::TIPO_SECUENCIAL, $fecha);
        echo json_encode(array_merge(['ok' => true], $res));
        exit;
    }

    // ─── Generar documento de venta (Factura / Recibo) ────────────────────────

    public function generarDocumentoAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        try {
            $idOrden = (int) ($_POST['id_orden'] ?? 0);
            $tipo    = strtoupper(trim($_POST['tipo'] ?? ''));
            if ($idOrden <= 0) throw new \Exception('Orden no válida.');
            if (!in_array($tipo, ['FACTURA', 'RECIBO'], true)) throw new \Exception('Tipo de documento no válido.');

            $extra = [
                'id_bodega'  => (int) ($_POST['id_bodega'] ?? 0),
            ];

            $idEmpresa = (int) $_SESSION['id_empresa'];
            $res = $this->service->generarDocumento($idOrden, $idEmpresa, (int) $_SESSION['id_usuario'], $tipo, $extra, $this->getEmpresaConfig($idEmpresa));

            $etq = $tipo === 'FACTURA' ? 'Factura' : 'Recibo';
            echo json_encode([
                'ok'               => true,
                'msg'              => $etq . ' ' . $res['numero_documento'] . ' generado correctamente.',
                'tipo_documento'   => $res['tipo'],
                'id_documento'     => $res['id_documento'],
                'numero_documento' => $res['numero_documento'],
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // ─── Autocompletes del modal ──────────────────────────────────────────────

    public function buscarVehiculosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $q = trim($_GET['q'] ?? $_GET['term'] ?? '');
        if (mb_strlen($q) < 2) {
            echo json_encode(['ok' => true, 'data' => []]);
            exit;
        }
        echo json_encode(['ok' => true, 'data' => $this->service->buscarVehiculos($idEmpresa, $q)]);
        exit;
    }

    public function buscarClientesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        try {
            // Búsqueda estándar del sistema: todas las palabras en cualquier orden y
            // sin distinguir tildes (ClienteRepository::buscarAutocomplete).
            $rows = (new \App\repositories\modulos\ClienteRepository())->buscarAutocomplete(
                (int) $_SESSION['id_empresa'],
                trim($_GET['q'] ?? $_GET['term'] ?? '')
            );
            foreach ($rows as &$fila) {
                $fila['correo'] = $fila['email']; // el modal lo consume como "correo"
            }
            unset($fila);
            echo json_encode(['ok' => true, 'data' => $rows]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'data' => [], 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Busca servicios/productos del catálogo con datos completos (precios de lista,
     * variantes, tarifa de IVA), igual que factura de venta.
     */
    public function getProductosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $buscar   = trim($_GET['q'] ?? $_GET['term'] ?? '');
            $idBodega = (int) ($_GET['id_bodega'] ?? 0);
            $idOrden  = (int) ($_GET['id_orden'] ?? 0); // excluye lo ya consumido por esta misma orden

            $repo    = new \App\repositories\modulos\ProductoRepository();
            $repoInv = new \App\repositories\modulos\InventarioRepository();
            $result  = $repo->getListado($idEmpresa, $buscar, 1, 15, 'nombre', 'ASC', null, 'venta', true);

            // Precios y variantes EN LOTE: dos consultas para los 15 resultados en
            // vez de dos por producto. El buscador dispara con cada tecla, así que
            // era donde más se acumulaban los viajes a la base.
            $idsProd    = array_column($result['rows'], 'id');
            $preciosMap = $repo->getPreciosPorProductos($idsProd, $idEmpresa);
            $variantMap = $repo->getVariantesPorProductos($idsProd, $idEmpresa);

            $rows = array_map(function ($p) use ($repo, $repoInv, $idEmpresa, $idBodega, $idOrden, $preciosMap, $variantMap) {
                $p['precios_lista'] = $preciosMap[(int) $p['id']] ?? [];
                $p['variantes']     = $variantMap[(int) $p['id']] ?? [];

                $esInv = ($p['inventariable'] == true || $p['inventariable'] === 'true' || $p['inventariable'] == 1)
                         && (($p['tipo_produccion'] ?? '01') !== '02');
                $stock = 0.0;
                if ($idBodega > 0 && $esInv) {
                    $stock = $repoInv->getStockActual(
                        (int) $p['id'],
                        $idBodega,
                        $idEmpresa,
                        $idOrden > 0 ? $idOrden : null,
                        $idOrden > 0 ? 'carwash_orden' : null
                    );
                }
                $p['stock_actual']  = $stock;
                $p['controla_stock'] = $esInv;
                return $p;
            }, $result['rows']);

            echo json_encode(['ok' => true, 'data' => $rows]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'data' => [], 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Saldo de los productos de una orden en su bodega, para mostrarlo en cada línea al
     * reabrir la orden o cambiar la bodega. GET ids (separados por coma), id_bodega, id_orden.
     */
    public function getSaldosProductosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $ids       = array_map('intval', explode(',', (string) ($_GET['ids'] ?? '')));
            $idBodega  = (int) ($_GET['id_bodega'] ?? 0);
            $idOrden   = (int) ($_GET['id_orden'] ?? 0);
            $saldos    = $this->service->saldosProductos($ids, $idEmpresa, $idBodega, $idOrden ?: null);
            echo json_encode(['ok' => true, 'data' => (object) $saldos]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'data' => (object) [], 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Productos similares con saldo en la bodega de la orden (cuando el elegido no tiene stock).
     * GET id_producto, id_bodega, id_orden (opcional: excluye lo ya consumido por la orden).
     */
    public function productosSimilaresAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        try {
            $idEmpresa  = (int) $_SESSION['id_empresa'];
            $idProducto = (int) ($_GET['id_producto'] ?? 0);
            $idBodega   = (int) ($_GET['id_bodega'] ?? 0);
            $idOrden    = (int) ($_GET['id_orden'] ?? 0);
            if (!$idProducto || !$idBodega) {
                echo json_encode(['ok' => true, 'data' => []]);
                exit;
            }
            // Trae precios de lista y variantes en lote, para que "Usar este" deje la
            // línea exactamente como si se hubiera buscado el producto.
            // equivalentes / similares: Empresa → Facturación → "Mostrar equivalencias" y
            // "Mostrar sugerencias de productos similares" (la vista manda lo configurado).
            $rows = $this->service->productosSimilares(
                $idProducto, $idEmpresa, $idBodega, $idOrden ?: null, 8,
                ($_GET['equivalentes'] ?? '0') === '1',
                ($_GET['similares'] ?? '0') === '1'
            );
            echo json_encode(['ok' => true, 'data' => $rows]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'data' => [], 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Alias por compatibilidad (misma respuesta que getProductosAjax). */
    public function buscarProductosAjax(): void
    {
        $this->getProductosAjax();
    }

    /** Saldo disponible de un producto en una bodega (para el saldo por línea de la grilla). */
    public function getStockAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        try {
            $idEmpresa  = (int) $_SESSION['id_empresa'];
            $idProducto = (int) ($_GET['id_producto'] ?? 0);
            $idBodega   = (int) ($_GET['id_bodega'] ?? 0);
            $idOrden    = (int) ($_GET['id_orden'] ?? 0);
            if (!$idProducto || !$idBodega) {
                echo json_encode(['ok' => false, 'stock' => 0]);
                exit;
            }
            $repoInv = new \App\repositories\modulos\InventarioRepository();
            $stock = $repoInv->getStockActual(
                $idProducto, $idBodega, $idEmpresa,
                $idOrden > 0 ? $idOrden : null,
                $idOrden > 0 ? 'carwash_orden' : null
            );
            echo json_encode(['ok' => true, 'stock' => $stock]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'stock' => 0, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Lotes disponibles de un producto/bodega (para columnas de lote, igual que factura/recibo). */
    public function getLotesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa  = (int) $_SESSION['id_empresa'];
        $idProducto = (int) ($_GET['id_producto'] ?? 0);
        $idBodega   = (int) ($_GET['id_bodega'] ?? 0);
        if (!$idProducto || !$idBodega) {
            echo json_encode(['ok' => false, 'mensaje' => 'Faltan parámetros']);
            exit;
        }
        // Como en factura: lo que ya consumió ESTA orden no resta (al editarla, su propio lote
        // debe seguir apareciendo disponible).
        $idOrden = (int) ($_GET['id_orden'] ?? 0);
        $exId    = $idOrden > 0 ? $idOrden : null;
        $exTipo  = $idOrden > 0 ? 'carwash_orden' : null;
        $repoInv = new \App\repositories\modulos\InventarioRepository();
        $lotes = $repoInv->getLotesDisponibles($idProducto, $idBodega, $idEmpresa, $exId, $exTipo);
        $stockTotal = $repoInv->getStockActual($idProducto, $idBodega, $idEmpresa, $exId, $exTipo);
        echo json_encode(['ok' => true, 'data' => $lotes, 'stock_total' => $stockTotal]);
        exit;
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /** Badge HTML según el estado operativo de la orden. */
    public static function badgeEstado(string $estado, $documentoVigente = null): string
    {
        // Facturada, pero su factura/recibo se anuló o eliminó: se puede corregir y volver a facturar.
        if ($estado === 'facturado' && in_array($documentoVigente, [false, 'f', 'false', 0], true)) {
            return '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25" title="El documento emitido fue anulado o eliminado; la orden puede volver a facturarse">Doc. anulado</span>';
        }
        switch ($estado) {
            case 'borrador':
                return '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">Borrador</span>';
            case 'facturado':
                return '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Facturado</span>';
            case 'anulado':
                return '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Anulado</span>';
            default:
                return '<span class="badge bg-secondary bg-opacity-10 text-secondary">' . htmlspecialchars($estado ?: 'Borrador') . '</span>';
        }
    }

    private static function filaHistorial(array $r): string
    {
        $fecha = !empty($r['fecha_ingreso']) ? date('d-m-Y H:i', strtotime($r['fecha_ingreso'])) : '';
        $dataJson = htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8');
        $badge = self::badgeEstado($r['estado'] ?? '', $r['documento_vigente'] ?? null);
        return '<tr class="cw-row" role="button" tabindex="0" data-row=\'' . $dataJson . '\' onclick="cwAbrirVer(this)">
                    <td class="ps-3" data-col="fecha_ingreso">' . htmlspecialchars($fecha) . '</td>
                    <td data-col="numero_orden" class="fw-bold text-primary">' . htmlspecialchars($r['numero_orden'] ?? '') . '</td>
                    <td data-col="placa" class="fw-semibold">' . htmlspecialchars($r['placa'] ?? '') . '</td>
                    <td data-col="marca" class="text-truncate" style="max-width:160px" title="' . htmlspecialchars($r['marca'] ?? '') . '">' . htmlspecialchars($r['marca'] ?? '') . '</td>
                    <td data-col="cliente" class="text-truncate" style="max-width:240px">' . htmlspecialchars($r['cliente_nombre'] ?? '') . '</td>
                    <td data-col="total" class="text-end pe-3">' . number_format((float) ($r['total'] ?? 0), 2) . '</td>
                    <td class="text-center pe-3" data-col="estado">' . $badge . '</td>
                  </tr>';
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
}
