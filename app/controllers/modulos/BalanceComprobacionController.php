<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\Services\modulos\BalanceComprobacionService;
use App\repositories\modulos\BalanceComprobacionRepository;
use App\Services\ReportService;
use App\Services\modulos\ReportePersonalizacionService;

class BalanceComprobacionController extends BaseModuloController
{
    use \App\Traits\AvisoAsientosPdfTrait; // {ruta}/avisoAsientosPdf: PDF del aviso de asientos pendientes

    private BalanceComprobacionService $service;

    protected function getRutaModulo(): string
    {
        return 'modulos/balance-comprobacion';
    }

    public function __construct()
    {
        parent::__construct();
        $this->service = new BalanceComprobacionService(new BalanceComprobacionRepository(), new ReportService());
    }

    public function index(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $aniosDisponibles = $this->service->getAniosDisponibles($idEmpresa);
        if (empty($aniosDisponibles)) {
            $aniosDisponibles = [(int) date('Y')];
        }

        $this->viewWithLayout('layouts.main', 'modulos.balance_comprobacion.index', [
            'titulo' => 'Balance de Comprobación',
            'fechaInicio' => date('Y-01-01'),
            'fechaFin' => date('Y-12-31'),
            'aniosDisponibles' => $aniosDisponibles,
            'centrosCosto' => $this->service->getCentrosCostoActivos($idEmpresa),
            'proyectos' => $this->service->getProyectosActivos($idEmpresa),
            'columnasBalance' => $this->columnasPantalla($idEmpresa),
            'rutaModulo' => $this->getRutaModulo(),
            'perm' => $this->getPermisos(),
            'fullWidth' => true,
        ]);
    }

    /** Vista del reporte en el catálogo de «Personalizar» (App\Helpers\ColumnasReporte). */
    private const VISTA = 'BALANCE';

    /** Columnas del balance para la tabla en pantalla, con `visible` según empresa y usuario. */
    private function columnasPantalla(int $idEmpresa): array
    {
        $visibles = ReportePersonalizacionService::crear()->resolver($idEmpresa, $this->getRutaModulo(), self::VISTA)['pantalla'];
        $out = [];
        foreach (\App\Helpers\ColumnasReporte::columnas($this->getRutaModulo(), self::VISTA) as $clave => $col) {
            $out[] = [
                'clave'   => $clave,
                'titulo'  => $col['titulo'],
                'ancho'   => $col['ancho'],
                'valor'   => $col['suma'] !== null,
                'visible' => isset($visibles[$clave]),
            ];
        }
        return $out;
    }

    private function getFiltrosDesdeRequest(): array
    {
        // Un filtro oculto con «Personalizar» no filtra, aunque la petición lo traiga.
        return ReportePersonalizacionService::crear()->aplicarFiltrosOcultos((int) $_SESSION['id_empresa'], $this->getRutaModulo(), [
            'fecha_inicio' => $_GET['fecha_inicio'] ?? date('Y-01-01'),
            'fecha_fin' => $_GET['fecha_fin'] ?? date('Y-12-31'),
            'id_centro_costo' => !empty($_GET['centro_costo']) ? (int) $_GET['centro_costo'] : null,
            'id_proyecto' => !empty($_GET['proyecto']) ? (int) $_GET['proyecto'] : null,
            'nivel' => !empty($_GET['nivel']) ? (int) $_GET['nivel'] : 5,
        ]);
    }

    public function generarAjax(): void
    {
        $this->requireLeer();
        try {
            session_write_close(); // no hacer esperar a las demás peticiones del usuario
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $f = $this->getFiltrosDesdeRequest();
            $datos = $this->service->generar($idEmpresa, $f['fecha_inicio'], $f['fecha_fin'], $f['id_centro_costo'], $f['id_proyecto'], $f['nivel']);
            $this->json(['success' => true, 'data' => $datos]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => $th->getMessage()]);
        }
    }

    /**
     * Controles de las fechas del balance (documentos sin asiento, asientos descuadrados, etc.). La
     * vista los pide después de mostrar el balance, para no demorarlo.
     */
    public function avisoPeriodosAjax(): void
    {
        $this->requireLeer();
        try {
            session_write_close();
            @set_time_limit(120);
            $f = $this->getFiltrosDesdeRequest();
            $svc = new \App\Services\modulos\SincronizadorAsientosService();
            $aviso = $svc->avisoPeriodosCerrados([(int) $_SESSION['id_empresa'] => null], (string) $f['fecha_inicio'], (string) $f['fecha_fin']);
            // Botón «Resolver ahora» de los saldos iniciales (public/js/modulos/saldos_iniciales_aviso.js).
            $saldos = $svc->empresasSinApertura() ? [
                'desde'        => (string) $f['fecha_inicio'],
                'es_activa'    => true,
                'puede_cerrar' => !empty(\App\Helpers\Permisos::porRuta('modulos/cierre_ejercicio')['crear']),
            ] : null;
            $this->json(['success' => true, 'avisoPeriodosCerrados' => $aviso, 'saldosIniciales' => $saldos]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => 'No se pudieron revisar los controles.']);
        }
    }

    /**
     * Ejecuta UN paso de la sincronización (un módulo, o una de las verificaciones fijas del
     * final) y devuelve de inmediato — permite a la UI mostrar una barra de progreso real
     * (paso/totalPasos) e interrumpir el proceso entre pasos. Ver
     * SincronizadorAsientosService::ejecutarPaso().
     */
    public function sincronizarPasoAjax(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $this->requireLeer();
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];
            $paso = (int) ($_GET['paso'] ?? $_POST['paso'] ?? 0);

            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            @set_time_limit(120);

            $sincronizador = new \App\Services\modulos\SincronizadorAsientosService();
            $resultado = $sincronizador->ejecutarPaso($idEmpresa, $idUsuario, $paso, (int) ($_GET['desde'] ?? $_POST['desde'] ?? 0));

            echo json_encode(['ok' => true] + $resultado);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $th->getMessage()]);
        }
    }

    /**
     * Cuenta cuántos documentos operativos están pendientes de generar su asiento contable,
     * sin generar nada. La vista lo consulta al cargar para preguntar al usuario si desea
     * generarlos ahora o continuar sin generar.
     */
    public function contarPendientesAjax(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $this->requireLeer();
            $idEmpresa = (int) $_SESSION['id_empresa'];

            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            $sincronizador = new \App\Services\modulos\SincronizadorAsientosService();
            echo json_encode([
                'ok'         => true,
                'pendientes' => $sincronizador->contarPendientes($idEmpresa),
            ]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $th->getMessage()]);
        }
    }

    /**
     * Genera los asientos contables pendientes (documentos sin asiento). Se invoca por AJAX
     * desde la vista solo si el usuario acepta el aviso de pendientes. Libera el lock de sesión
     * y amplía el tiempo de ejecución porque puede tardar cuando hay muchos documentos.
     */
    public function sincronizarAjax(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $this->requireLeer();
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];

            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            @set_time_limit(300);

            $sincronizador = new \App\Services\modulos\SincronizadorAsientosService();
            $sincronizador->sincronizar($idEmpresa, $idUsuario);

            echo json_encode([
                'success'   => true,
                'resumen'   => $sincronizador->getResumenMensaje(),
                'detalle'   => $sincronizador->getDetalle(),
                'warnings'  => $sincronizador->getWarnings(),
                'info'      => $sincronizador->getInfo(),
                'generados' => $sincronizador->getGenerados(),
            ]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['success' => false, 'error' => $th->getMessage()]);
        }
    }

    public function exportExcel(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        session_write_close(); // no hacer esperar a las demás peticiones del usuario
        $f = $this->getFiltrosDesdeRequest();

        $empresaModel = new \App\models\Empresa();
        $empresa = $empresaModel->getPorId($idEmpresa);
        $empresaNombre = $empresa['nombre_comercial'] ?: $empresa['nombre'];
        $rangoFechas = $f['fecha_inicio'] . ' al ' . $f['fecha_fin'];

        $datos = $this->service->generar($idEmpresa, $f['fecha_inicio'], $f['fecha_fin'], $f['id_centro_costo'], $f['id_proyecto'], $f['nivel']);
        $pers = ReportePersonalizacionService::crear()->resolver($idEmpresa, $this->getRutaModulo(), self::VISTA);
        $this->service->exportarExcel($datos, $empresaNombre, $rangoFechas, $pers['excel']);
    }

    public function exportPdf(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        session_write_close(); // no hacer esperar a las demás peticiones del usuario
        $f = $this->getFiltrosDesdeRequest();

        $empresaModel = new \App\models\Empresa();
        $empresa = $empresaModel->getPorId($idEmpresa);
        $empresaNombre = $empresa['nombre_comercial'] ?: $empresa['nombre'];
        $rangoFechas = $f['fecha_inicio'] . ' al ' . $f['fecha_fin'];

        $datos = $this->service->generar($idEmpresa, $f['fecha_inicio'], $f['fecha_fin'], $f['id_centro_costo'], $f['id_proyecto'], $f['nivel']);
        $pers = ReportePersonalizacionService::crear()->resolver($idEmpresa, $this->getRutaModulo(), self::VISTA);
        $this->service->exportarPdf($datos, $empresaNombre, $rangoFechas, $pers['pdf'], $pers['horizontal']);
    }
}
