<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\Services\modulos\MayoresService;
use App\repositories\modulos\MayoresRepository;
use App\repositories\modulos\PlanCuentaRepository;
use App\repositories\modulos\ClienteRepository;
use App\repositories\modulos\ProveedorRepository;
use App\repositories\modulos\EmpleadoRepository;
use App\Services\ReportService;

class MayoresController extends BaseModuloController
{
    use \App\Traits\AvisoAsientosPdfTrait; // {ruta}/avisoAsientosPdf: PDF del aviso de asientos pendientes

    private MayoresService $service;

    protected function getRutaModulo(): string
    {
        return 'modulos/mayores';
    }

    public function __construct()
    {
        parent::__construct();
        $this->service = new MayoresService(new MayoresRepository(), new ReportService());
    }

    public function index(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $aniosDisponibles = $this->service->getAniosDisponibles($idEmpresa);
        if (empty($aniosDisponibles)) {
            $aniosDisponibles = [(int) date('Y')];
        }

        $this->viewWithLayout('layouts.main', 'modulos.mayores.index', [
            'titulo' => 'Mayores',
            'fechaInicio' => date('Y-01-01'),
            'fechaFin' => date('Y-12-31'),
            'aniosDisponibles' => $aniosDisponibles,
            'centrosCosto' => $this->service->getCentrosCostoActivos($idEmpresa),
            'proyectos' => $this->service->getProyectosActivos($idEmpresa),
            'rutaModulo' => $this->getRutaModulo(),
            // Columnas de la tabla en pantalla según «Personalizar» (visible por columna).
            'columnasMayor' => \App\Services\modulos\ReportePersonalizacionService::crear()
                ->pantallaJs($idEmpresa, $this->getRutaModulo(), 'MOVIMIENTOS'),
            'perm' => $this->getPermisos(),
            'fullWidth' => true,
        ]);
    }

    private function getFiltrosDesdeRequest(): array
    {
        $filtros = [
            'fecha_inicio' => $_GET['fecha_inicio'] ?? date('Y-01-01'),
            'fecha_fin' => $_GET['fecha_fin'] ?? date('Y-12-31'),
            'id_cuenta' => !empty($_GET['id_cuenta']) ? (int) $_GET['id_cuenta'] : null,
            'tipo_entidad' => trim($_GET['tipo_entidad'] ?? ''),
            'id_entidad' => !empty($_GET['id_entidad']) ? (int) $_GET['id_entidad'] : null,
            'id_centro_costo' => !empty($_GET['centro_costo']) ? (int) $_GET['centro_costo'] : null,
            'id_proyecto' => !empty($_GET['proyecto']) ? (int) $_GET['proyecto'] : null,
        ];
        // Un filtro oculto con «Personalizar» (empresa o usuario) no filtra: vuelve a su valor
        // por defecto aunque el navegador mande otro (p. ej. el id oculto de una cuenta o un
        // tercero elegidos antes de ocultarlo). Lo usan la pantalla, el Excel y el PDF.
        return \App\Services\modulos\ReportePersonalizacionService::crear()
            ->aplicarFiltrosOcultos((int) $_SESSION['id_empresa'], $this->getRutaModulo(), $filtros);
    }

    public function generarAjax(): void
    {
        $this->requireLeer();
        try {
            session_write_close(); // no hacer esperar a las demás peticiones del usuario
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $datos = $this->service->generarMayor($idEmpresa, $this->getFiltrosDesdeRequest());
            $this->json(['success' => true, 'data' => $datos]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => $th->getMessage()]);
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

    /**
     * Detalle del documento que originó el asiento (factura, compra, egreso…), para el modal de
     * solo lectura que se abre desde la columna "Documento Ref.". Valida el permiso de lectura
     * de Mayores: no expone nada que el usuario no vea ya en el reporte.
     */
    public function getDocumentoOrigenAjax(): void
    {
        $this->requireLeer();
        try {
            $servicio = new \App\Services\modulos\DocumentoOrigenService();
            $datos = $servicio->getDetalle(
                trim($_GET['modulo'] ?? ''),
                (int) ($_GET['id'] ?? 0),
                (int) $_SESSION['id_empresa']
            );
            $this->json(['success' => true, 'data' => $datos]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => $th->getMessage()]);
        }
    }

    /**
     * Desglose por líneas del documento de una o varias filas del mayor (la flecha ▸ y el botón
     * «Expandir todo»). Recibe `lineas` = ids de asientos_contables_detalle separados por coma;
     * el servicio resuelve todo desde la empresa activa, no confía en el documento que diga el
     * navegador. Solo lectura, con el mismo permiso que el reporte.
     */
    public function getDesgloseAjax(): void
    {
        $this->requireLeer();
        try {
            $ids = array_map('intval', explode(',', (string) ($_POST['lineas'] ?? $_GET['lineas'] ?? '')));
            $datos = $this->service->getDesglose((int) $_SESSION['id_empresa'], $ids);
            $this->json(['success' => true, 'data' => (object) $datos]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => $th->getMessage()]);
        }
    }

    public function getCuentasAjax(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $q = trim($_GET['q'] ?? '');

        $repo = new PlanCuentaRepository();
        $data = $repo->searchCuentas($idEmpresa, $q);

        $this->json(['success' => true, 'data' => $data]);
    }

    public function getClientesAjax(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar = trim($_GET['q'] ?? '');

        $repo = new ClienteRepository();
        $result = $repo->getListado($idEmpresa, $buscar, 1, 15, 'nombre', 'ASC', null, true);

        $data = array_map(function ($row) {
            return [
                'id' => $row['id'],
                'nombre' => $row['nombre'] ?? '',
                'identificacion' => $row['identificacion'] ?? '',
            ];
        }, $result['rows'] ?? []);

        $this->json(['success' => true, 'data' => $data]);
    }

    public function getProveedoresAjax(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar = trim($_GET['q'] ?? '');

        $repo = new ProveedorRepository();
        $result = $repo->getListado($idEmpresa, $buscar, 1, 15, 'razon_social', 'ASC');

        $data = array_map(function ($row) {
            return [
                'id' => $row['id'],
                'nombre' => $row['razon_social'] ?? $row['nombre'] ?? '',
                'identificacion' => $row['identificacion'] ?? '',
            ];
        }, $result['rows'] ?? []);

        $this->json(['success' => true, 'data' => $data]);
    }

    public function getEmpleadosAjax(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar = mb_strtolower(trim($_GET['q'] ?? ''));

        $repo = new EmpleadoRepository();
        $empleados = $repo->getActivosParaSelect($idEmpresa);

        if ($buscar !== '') {
            $empleados = array_values(array_filter($empleados, function ($e) use ($buscar) {
                return str_contains(mb_strtolower($e['nombres_apellidos'] ?? ''), $buscar)
                    || str_contains(mb_strtolower($e['identificacion'] ?? ''), $buscar);
            }));
        }
        $empleados = array_slice($empleados, 0, 15);

        $data = array_map(function ($row) {
            return [
                'id' => $row['id'],
                'nombre' => $row['nombres_apellidos'] ?? '',
                'identificacion' => $row['identificacion'] ?? '',
            ];
        }, $empleados);

        $this->json(['success' => true, 'data' => $data]);
    }

    /**
     * Personalización de la empresa («Personalizar», App\Helpers\ColumnasReporte): columnas
     * visibles de cada medio (clave => definición, en su orden) y orientación del PDF.
     */
    private function personalizacion(): array
    {
        return \App\Services\modulos\ReportePersonalizacionService::crear()
            ->resolver((int) $_SESSION['id_empresa'], $this->getRutaModulo(), 'MOVIMIENTOS');
    }

    public function exportExcel(): void
    {
        $this->requireLeer();
        session_write_close(); // puede tardar: el usuario sigue trabajando mientras se arma
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $filtros = $this->getFiltrosDesdeRequest();

        $empresaModel = new \App\models\Empresa();
        $empresa = $empresaModel->getPorId($idEmpresa);
        $empresaNombre = $empresa['nombre_comercial'] ?: $empresa['nombre'];

        try {
            $datos = $this->service->generarMayor($idEmpresa, $filtros);
            $this->service->exportarExcel($idEmpresa, $datos, $filtros, (string) $empresaNombre, $this->personalizacion()['excel']);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => 'Error al generar Excel: ' . $th->getMessage()]);
        }
    }

    public function exportPdf(): void
    {
        $this->requireLeer();
        session_write_close(); // puede tardar: el usuario sigue trabajando mientras se arma
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $filtros = $this->getFiltrosDesdeRequest();

        $empresaModel = new \App\models\Empresa();
        $empresa = $empresaModel->getPorId($idEmpresa);
        $empresaNombre = $empresa['nombre_comercial'] ?: $empresa['nombre'];

        try {
            $datos = $this->service->generarMayor($idEmpresa, $filtros);
            $pers = $this->personalizacion();
            $this->service->exportarPdf($idEmpresa, $datos, $filtros, (string) $empresaNombre, $pers['pdf'], (bool) $pers['horizontal']);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => 'Error al generar PDF: ' . $th->getMessage()]);
        }
    }
}
