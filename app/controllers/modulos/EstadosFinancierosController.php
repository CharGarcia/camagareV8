<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\Services\modulos\EstadosFinancierosService;
use App\Services\modulos\EmpresaService;
use App\repositories\modulos\EstadosFinancierosRepository;
use App\Services\ReportService;
use App\core\Database;
use Exception;

class EstadosFinancierosController extends BaseModuloController
{
    use \App\Traits\AvisoAsientosPdfTrait; // {ruta}/avisoAsientosPdf: PDF del aviso de asientos pendientes

    private EstadosFinancierosService $service;

    /** Asientos del último aviso que el usuario puede abrir para corregir (avisoPeriodosCerrados()). */
    private array $asientosPorCorregir = [];

    /** Datos del botón «Resolver ahora» de los saldos iniciales, o null si no faltan (avisoPeriodosCerrados()). */
    private ?array $saldosIniciales = null;
    private EmpresaService $empresaService;

    public function __construct()
    {
        parent::__construct();
        
        $this->service = new EstadosFinancierosService(
            new EstadosFinancierosRepository(),
            new ReportService()
        );
        $this->empresaService = new EmpresaService(
            new \App\repositories\modulos\EmpresaRepository(Database::getConnection())
        );
    }

    public function index(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        $aniosDisponibles = $this->service->getAniosDisponibles($idEmpresa);
        if (empty($aniosDisponibles)) {
            $aniosDisponibles = [(int)date('Y')];
        }

        $centrosCosto = $this->service->getCentrosCostoActivos($idEmpresa);
        $proyectos = $this->service->getProyectosActivos($idEmpresa);

        // Variables para la vista
        $fechaInicio = date('Y-01-01');
        $fechaFin = date('Y-12-31');

        $perm = $this->getPermisos();

        $empresaRepo = new \App\repositories\modulos\EmpresaRepository();
        $idsGrupoRuc = $empresaRepo->getIdsGrupoRucAccesible($idEmpresa, $idUsuario);
        // Los archivos de la Superintendencia de Compañías solo aplican a sociedades (tercer
        // dígito del RUC 9 o 6); una persona natural no los presenta y no ve esos botones.
        $esSociedad = \App\Services\FirmaCaducidadAvisoService::esSociedad((string) $empresaRepo->getRucPorId($idEmpresa), null);

        // La generación de asientos pendientes NO se hace aquí (bloquearía la carga cuando hay
        // muchos por generar). La dispara la vista en segundo plano vía sincronizarAjax().
        $this->viewWithLayout('layouts.main', 'modulos.estados_financieros.index', [
            'titulo' => 'Estados Financieros',
            'fechaInicio' => $fechaInicio,
            'fechaFin' => $fechaFin,
            'aniosDisponibles' => $aniosDisponibles,
            'centrosCosto' => $centrosCosto,
            'proyectos' => $proyectos,
            // Modal reutilizable de Plan de Cuentas (abrir/editar una cuenta desde el reporte)
            'centros' => $centrosCosto,
            'permPlanCuentas' => \App\Helpers\Permisos::porRuta('modulos/plan-cuentas'),
            'rutaModulo' => $this->getRutaModulo(),
            'perm' => $perm,
            'hayGrupoRuc' => count($idsGrupoRuc) > 1,
            // Selector "Establecimiento": los del mismo RUC a los que el usuario tiene acceso.
            'establecimientosRuc' => count($idsGrupoRuc) > 1 ? $this->establecimientosAccesibles() : [],
            'idEmpresaActual' => $idEmpresa,
            'esSociedad' => $esSociedad,
            // Columnas de etiqueta visibles en pantalla por vista (botón «Personalizar»):
            // ['UN_PERIODO' => ['codigo' => true, 'ent_control' => true, 'cuenta' => true], 'PERIODOS' => …]
            'columnasEf' => $this->columnasPantalla($idEmpresa),
            // "Generar asiento de ajuste" del cuadre con módulos: solo con permiso de crear asientos.
            'permAsientos' => \App\Helpers\Permisos::porRuta('modulos/asientos_contables'),
            // Botón «Asistente IA» (diagnóstico de ajustes): niveles 2-3 y quien puede crear asientos.
            'puedeAsistenteIa' => \App\Rules\modulos\AjustesEeffRules::puedeUsar((int) ($_SESSION['nivel'] ?? 1), \App\Helpers\Permisos::porRuta('modulos/asientos_contables')),
            'fullWidth' => true
        ]);
    }

    /**
     * Genera en segundo plano los asientos contables pendientes (documentos sin asiento).
     * Se invoca por AJAX desde la vista al cargar, para que la página no quede bloqueada
     * mientras se generan (puede tardar cuando hay muchos documentos pendientes).
     * Devuelve los avisos de configuración recolectados por el sincronizador.
     */
    public function sincronizarAjax(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $this->requireLeer();
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];

            // Liberar el lock de sesión para no bloquear otras peticiones del usuario
            // mientras dura la generación, y ampliar el tiempo máximo de ejecución.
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

            // Desde la matriz también se avisa lo que falta generar en los demás establecimientos
            // del RUC (solo el aviso: cada uno los genera entrando a su propio establecimiento).
            $empresaRepo = new \App\repositories\modulos\EmpresaRepository();
            $idsOtros = array_values(array_diff(
                $empresaRepo->getIdsConsolidadoDesdeMatriz($idEmpresa, (int) ($_SESSION['id_usuario'] ?? 0)),
                [$idEmpresa]
            ));

            $conteos = $sincronizador->contarPendientesEmpresas(array_merge([$idEmpresa], $idsOtros));
            $etiquetas = $idsOtros ? $empresaRepo->getEtiquetasEstablecimiento($idsOtros) : [];
            $otros = [];
            foreach ($idsOtros as $idOtro) {
                if (($conteos[$idOtro] ?? 0) > 0) {
                    $otros[] = [
                        'etiqueta'   => $etiquetas[$idOtro] ?? ('Empresa ' . $idOtro),
                        'pendientes' => $conteos[$idOtro],
                    ];
                }
            }
            usort($otros, fn ($a, $b) => strcmp($a['etiqueta'], $b['etiqueta']));

            echo json_encode([
                'ok'         => true,
                'pendientes' => $conteos[$idEmpresa] ?? 0,
                'otros'      => $otros,
            ]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $th->getMessage()]);
        }
    }

    /**
     * Controles de las fechas del reporte (documentos sin asiento, asientos descuadrados, etc.). La
     * vista los pide después de mostrar el reporte, para no demorarlo.
     */
    public function avisoPeriodosAjax(): void
    {
        try {
            $this->requireLeer();
            session_write_close();
            @set_time_limit(120);

            $aviso = $this->avisoPeriodosCerrados();
            $this->json(['success' => true, 'avisoPeriodosCerrados' => $aviso, 'asientosPorCorregir' => $this->asientosPorCorregir, 'saldosIniciales' => $this->saldosIniciales]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => 'No se pudieron revisar los controles.']);
        }
    }

    public function generarEstadoResultados(): void
    {
        try {
            $this->requireLeer();
            session_write_close(); // no hacer esperar a las demás peticiones del usuario
            $datos = $this->reporteSegunEstablecimiento('resultados');

            $this->json(['success' => true, 'data' => $datos]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => $th->getMessage() . ' en ' . $th->getFile() . ':' . $th->getLine()]);
        }
    }

    public function generarEstadoSituacionFinanciera(): void
    {
        try {
            $this->requireLeer();
            session_write_close(); // no hacer esperar a las demás peticiones del usuario
            $datos = $this->reporteSegunEstablecimiento('situacion');

            $this->json(['success' => true, 'data' => $datos]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => $th->getMessage() . ' en ' . $th->getFile() . ':' . $th->getLine()]);
        }
    }

    /**
     * "Consolidado por RUC": resumen de los conceptos mapeados en Balances Consolidados
     * (sumados entre establecimientos) + el reporte completo de cada establecimiento del RUC
     * por separado. Ver EstadosFinancierosService::getConsolidadoRuc().
     */
    public function generarConsolidadoRucAjax(): void
    {
        try {
            $this->requireLeer();
            session_write_close(); // no hacer esperar a las demás peticiones del usuario
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];
            $fechaInicio = $_GET['fecha_inicio'] ?? date('Y-01-01');
            $fechaFin = $_GET['fecha_fin'] ?? date('Y-12-31');
            $fo = $this->aplicarFiltrosOcultos([
                'centro_costo' => !empty($_GET['centro_costo']) ? (int) $_GET['centro_costo'] : null,
                'proyecto'     => !empty($_GET['proyecto']) ? (int) $_GET['proyecto'] : null,
                'nivel'        => !empty($_GET['nivel']) ? (int) $_GET['nivel'] : 5,
            ]);
            [$idCentroCosto, $idProyecto, $nivel] = [$fo['centro_costo'], $fo['proyecto'], (int) $fo['nivel']];

            $datos = $this->service->getConsolidadoRuc($idEmpresa, $idUsuario, $fechaInicio, $fechaFin, $idCentroCosto, $idProyecto, $nivel);

            $this->json(['success' => true, 'data' => $datos, 'avisoPeriodosCerrados' => $this->avisoPeriodosCerrados(true)]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => $th->getMessage()]);
        }
    }

    public function generarEstadoResultadosPorPeriodos(): void
    {
        try {
            $this->requireLeer();
            session_write_close(); // no hacer esperar a las demás peticiones del usuario
            $datos = $this->reporteSegunEstablecimiento('resultados_periodos');

            $this->json(['success' => true, 'data' => $datos]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => $th->getMessage()]);
        }
    }

    public function generarEstadoSituacionFinancieraPorPeriodos(): void
    {
        try {
            $this->requireLeer();
            session_write_close(); // no hacer esperar a las demás peticiones del usuario
            $datos = $this->reporteSegunEstablecimiento('situacion_periodos');

            $this->json(['success' => true, 'data' => $datos]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => $th->getMessage()]);
        }
    }

    public function exportar(): void
    {
        $this->requireLeer();
        $this->generarArchivo((string) ($_GET['tipo'] ?? 'resultados'), (string) ($_GET['formato'] ?? 'excel'));
    }

    /** Ventana «PDF firmado»: quién firma el reporte de esa empresa y qué le falta a cada uno. */
    public function estadoFirmaPdfAjax(): void
    {
        $this->requireActualizar();
        $this->responderAccion(false, function (int $idEmpresa): array {
            $empresa = (new \App\models\Empresa())->getPorId($this->empresaReporteFirma()) ?? [];
            return ['success' => true, 'data' => (new \App\Services\modulos\EstadosFinancierosFirmaService())->estado($idEmpresa, $empresa)];
        }, true);
    }

    /**
     * El mismo PDF de exportar() (filtros por GET), firmado electrónicamente. Por POST llegan
     * quién firma y el .p12 del contador con su clave: se usan solo aquí y no se guardan (PHP
     * borra el archivo temporal al terminar la petición).
     */
    public function exportarPdfFirmado(): void
    {
        $this->requireActualizar();
        $archivo = $_FILES['firma_contador'] ?? null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->json(['error' => 'Método no permitido.'], 405);
        }
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        session_write_close();
        try {
            $svc = new \App\Services\modulos\EstadosFinancierosFirmaService();
            $idReporte = $this->empresaReporteFirma();
            $firmas = $svc->preparar($idEmpresa, (new \App\models\Empresa())->getPorId($idReporte) ?? [], [
                'representante' => !empty($_POST['firma_representante']),
                'contador'      => !empty($_POST['firma_contador_si']),
            ], is_array($archivo) ? $archivo : null, (string) ($_POST['clave_contador'] ?? ''));
            $tipo = (string) ($_GET['tipo'] ?? 'resultados');
            $detalle = ['tipo' => $tipo, 'fecha_inicio' => $_GET['fecha_inicio'] ?? null, 'fecha_fin' => $_GET['fecha_fin'] ?? null, 'id_empresa_reporte' => $idReporte];
            $this->generarArchivo($tipo, 'pdf', static fn (string $pdf, array $posiciones, string $documento): string =>
                $svc->firmar($pdf, $firmas, $posiciones, $documento, $idEmpresa, $idUsuario, $detalle));
        } catch (\Throwable $th) {
            $this->responderErrorPdf($th);
        }
    }

    /** Empresa del reporte que se firma; los errores del selector se muestran tal cual. */
    private function empresaReporteFirma(): int
    {
        try {
            return $this->empresaReporte();
        } catch (\PDOException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new \InvalidArgumentException($e->getMessage());
        }
    }

    /**
     * Arma y descarga el archivo del reporte con los filtros de la petición.
     * $firmar: firma electrónica del PDF (ver EstadosFinancierosPdfService).
     */
    private function generarArchivo(string $tipo, string $formato, ?\Closure $firmar = null): void
    {
        session_write_close(); // no hacer esperar a las demás peticiones del usuario
        // Los archivos son de UN establecimiento (el elegido en pantalla, ya validado).
        try {
            $f = $this->filtrosReporte();
            if ($f['todos']) {
                $this->empresaReporte(); // lanza el mensaje de "elija un establecimiento"
            }
        } catch (\Throwable $th) {
            http_response_code(400);
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => $th->getMessage()]);
            } else {
                echo htmlspecialchars($th->getMessage());
            }
            return;
        }
        $idEmpresa = $f['id_empresa'];
        $fechaInicio = $f['fecha_inicio'];
        $fechaFin = $f['fecha_fin'];
        $idCentroCosto = $f['centro_costo'];
        $idProyecto = $f['proyecto'];
        $nivel = $f['nivel'];

        $empresaModel = new \App\models\Empresa();
        $empresa = $empresaModel->getPorId($idEmpresa);
        $empresaNombre = $empresa['nombre_comercial'] ?: $empresa['nombre'];
        $rangoFechas = $fechaInicio . ' al ' . $fechaFin;

        // Columnas y orientación del PDF según «Personalizar» (empresa + usuario). Sin
        // personalizar: con Código, vertical en un periodo y apaisado por periodos.
        $pers = \App\Services\modulos\ReportePersonalizacionService::crear()
            ->resolver((int) $_SESSION['id_empresa'], $this->getRutaModulo(), self::vistaPersonalizacion($tipo));
        $presentacionPdf = ['con_codigo' => isset($pers['pdf']['codigo']), 'horizontal' => $pers['horizontal']];

        if ($tipo === 'patente') {
            $calc = (new \App\Services\modulos\PatenteMunicipalService())
                ->calcular($idEmpresa, (string) $fechaInicio, (string) $fechaFin, $this->contingentes());
            if ($formato === 'pdf') {
                (new \App\Services\modulos\EstadosFinancierosPdfService($firmar))->exportarPatente($calc, $empresa);
            } else {
                (new \App\Services\modulos\EstadosFinancierosExcelService())->exportarPatente($calc, $empresa);
            }
            return;
        }

        if ($tipo === 'resultados_periodos' || $tipo === 'situacion_periodos') {
            $datos = $tipo === 'resultados_periodos'
                ? $this->service->getEstadoResultadosPorPeriodos($idEmpresa, $fechaInicio, $fechaFin, $idCentroCosto, $idProyecto, $nivel)
                : $this->service->getEstadoSituacionFinancieraPorPeriodos($idEmpresa, $fechaInicio, $fechaFin, $idCentroCosto, $idProyecto, $nivel);

            if ($formato === 'pdf') {
                $this->service->exportarPdfPorPeriodos($tipo, $datos, $empresa, $fechaInicio, $fechaFin, $idCentroCosto, $idProyecto, $nivel, $presentacionPdf, $firmar);
            } else {
                $this->service->exportarExcelPorPeriodos($tipo, $datos, $empresa, $fechaInicio, $fechaFin, $idCentroCosto, $idProyecto, $nivel);
            }
            return;
        }

        // TXT Supercías (ESF/ERI/ECP/EFE): mismos valores que el reporte en pantalla (fechas,
        // centro de costo y proyecto; solo asientos contabilizados del ambiente activo).
        if (str_starts_with($formato, 'supercias_')) {
            try {
                $this->service->exportarSupercias(substr($formato, 10), $idEmpresa, $fechaInicio, $fechaFin, $idCentroCosto, $idProyecto);
            } catch (\Throwable $th) {
                \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
                http_response_code(400);
                echo htmlspecialchars($th->getMessage());
            }
            return;
        }

        if ($tipo === 'resultados') {
            $datos = $this->service->getEstadoResultados($idEmpresa, $fechaInicio, $fechaFin, $idCentroCosto, $idProyecto, $nivel);
        } else {
            $datos = $this->service->getEstadoSituacionFinanciera($idEmpresa, $fechaInicio, $fechaFin, $idCentroCosto, $idProyecto, $nivel);
        }

        if ($formato === 'pdf') {
            $this->service->exportarPdf($tipo, $datos, $empresa, $fechaInicio, $fechaFin, $idCentroCosto, $idProyecto, $nivel, $presentacionPdf, $firmar);
        } else if ($formato === 'sri') {
            $ruc = $empresa['ruc'] ?? '';
            $this->service->exportarSri($tipo, $datos, $empresaNombre, $rangoFechas, $ruc);
        } else {
            $this->service->exportarExcel($tipo, $datos, $empresa, $fechaInicio, $fechaFin, $idCentroCosto, $idProyecto, $nivel);
        }
    }

    /**
     * Vista previa del Estado de Cambios en el Patrimonio (Supercías): matriz fila × columna ya
     * evaluada con los mismos filtros de pantalla, para revisar antes de descargar el TXT.
     */
    public function generarEcpAjax(): void
    {
        try {
            $this->requireLeer();
            $f = $this->filtrosReporte();
            if ($f['todos']) {
                $this->empresaReporte(); // lanza el mensaje de "elija un establecimiento"
            }
            [$idEmpresa, $fechaInicio, $fechaFin, $idCentroCosto, $idProyecto] =
                [$f['id_empresa'], $f['fecha_inicio'], $f['fecha_fin'], $f['centro_costo'], $f['proyecto']];

            $datos = $this->service->getEcpMatriz($idEmpresa, $fechaInicio, $fechaFin, $idCentroCosto, $idProyecto);
            $this->json(['success' => true, 'data' => $datos]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => $th->getMessage()]);
        }
    }

    /**
     * Vista previa del Estado de Flujos de Efectivo (Supercías): casilleros evaluados, cuadres y
     * detalle de cada asiento de efectivo con su clasificación.
     */
    public function generarEfeAjax(): void
    {
        try {
            $this->requireLeer();
            $f = $this->filtrosReporte();
            if ($f['todos']) {
                $this->empresaReporte(); // lanza el mensaje de "elija un establecimiento"
            }
            [$idEmpresa, $fechaInicio, $fechaFin, $idCentroCosto, $idProyecto] =
                [$f['id_empresa'], $f['fecha_inicio'], $f['fecha_fin'], $f['centro_costo'], $f['proyecto']];

            $datos = $this->service->getEfeDetalle($idEmpresa, $fechaInicio, $fechaFin, $idCentroCosto, $idProyecto);
            $this->json(['success' => true, 'data' => $datos]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => $th->getMessage()]);
        }
    }

    /**
     * Diagnóstico Supercías: qué falta mapear o corregir para que los TXT (ESF/ERI/ECP/EFE)
     * salgan completos y cuadrados, con sugerencias de casillero por cuenta.
     */
    // ─── Datos societarios (Presentación Supercias) ───────────────────────
    // Ficha de la compañía, socios y administradores de la empresa ACTIVA. Ver es parte de
    // leer el módulo; guardar/crear/eliminar piden su permiso. Son datos de toda la empresa:
    // no se filtran por registros propios.

    public function getDatosSocietariosAjax(): void
    {
        $this->requireLeer();
        $this->responderSocietario(false, function (\App\Services\modulos\DatosSocietariosService $svc, int $idEmpresa): array {
            if (!$svc->tablasListas()) {
                return ['success' => true, 'sin_tablas' => true];
            }
            return ['success' => true, 'data' => $svc->getDatos($idEmpresa)];
        });
    }

    public function guardarDatosSocietariosAjax(): void
    {
        $this->requireActualizar();
        $this->responderSocietario(true, function ($svc, int $idEmpresa, int $idUsuario): array {
            $svc->guardarFicha($idEmpresa, $idUsuario, $_POST);
            return ['success' => true, 'mensaje' => 'Datos de la compañía guardados.', 'data' => $svc->getDatos($idEmpresa)];
        });
    }

    public function guardarSocioAjax(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $id > 0 ? $this->requireActualizar() : $this->requireCrear();
        $this->responderSocietario(true, function ($svc, int $idEmpresa, int $idUsuario) use ($id): array {
            $svc->guardarSocio($idEmpresa, $idUsuario, $id, $_POST);
            return ['success' => true, 'mensaje' => $id > 0 ? 'Socio actualizado.' : 'Socio registrado.', 'data' => $svc->getDatos($idEmpresa)];
        });
    }

    public function eliminarSocioAjax(): void
    {
        $this->requireEliminar();
        $this->responderSocietario(true, function ($svc, int $idEmpresa, int $idUsuario): array {
            $svc->eliminarSocio($idEmpresa, $idUsuario, (int) ($_POST['id'] ?? 0));
            return ['success' => true, 'mensaje' => 'Socio eliminado.', 'data' => $svc->getDatos($idEmpresa)];
        });
    }

    public function guardarAdministradorAjax(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $id > 0 ? $this->requireActualizar() : $this->requireCrear();
        $this->responderSocietario(true, function ($svc, int $idEmpresa, int $idUsuario) use ($id): array {
            $svc->guardarAdministrador($idEmpresa, $idUsuario, $id, $_POST);
            return ['success' => true, 'mensaje' => $id > 0 ? 'Administrador actualizado.' : 'Administrador registrado.', 'data' => $svc->getDatos($idEmpresa)];
        });
    }

    public function eliminarAdministradorAjax(): void
    {
        $this->requireEliminar();
        $this->responderSocietario(true, function ($svc, int $idEmpresa, int $idUsuario): array {
            $svc->eliminarAdministrador($idEmpresa, $idUsuario, (int) ($_POST['id'] ?? 0));
            return ['success' => true, 'mensaje' => 'Administrador eliminado.', 'data' => $svc->getDatos($idEmpresa)];
        });
    }

    /** Ejecuta una acción de datos societarios y responde JSON (errores de validación, tal cual). */
    private function responderSocietario(bool $escribe, callable $accion): void
    {
        $this->responderAccion($escribe, static fn (int $idEmpresa, int $idUsuario): array =>
            $accion(new \App\Services\modulos\DatosSocietariosService(), $idEmpresa, $idUsuario));
    }

    // ─── Presentación anual (Presentación Supercias, Fase 2) ──────────────
    // Paquete del año de la empresa ACTIVA: copia fija de los 4 estados y notas explicativas.
    // Ver es parte de leer el módulo; crear, actualizar y eliminar piden su permiso. Son
    // documentos de toda la empresa: no se filtran por registros propios.

    public function getPresentacionesAjax(): void
    {
        $this->requireLeer();
        $this->responderPresentacion(false, function ($svc, int $idEmpresa): array {
            if (!$svc->tablasListas()) {
                return ['success' => true, 'sin_tablas' => true];
            }
            return ['success' => true, 'data' => $svc->listar($idEmpresa)];
        });
    }

    public function getPresentacionAjax(): void
    {
        $this->requireLeer();
        $this->responderPresentacion(false, fn ($svc, int $idEmpresa): array =>
            ['success' => true, 'data' => $svc->getDetalle((int) ($_GET['id'] ?? 0), $idEmpresa)]);
    }

    public function crearPresentacionAjax(): void
    {
        $this->requireCrear();
        // Calcular los 4 estados de dos años puede tardar: no bloquear la sesión mientras tanto.
        @set_time_limit(300);
        $this->responderPresentacion(true, function ($svc, int $idEmpresa, int $idUsuario): array {
            $r = $svc->crear($idEmpresa, $idUsuario, $_POST, $_POST['token_guardado'] ?? null);
            return [
                'success' => true, 'id' => $r['id'],
                'mensaje' => $r['existente'] ? 'La presentación ya estaba creada; no se creó otra.' : 'Presentación creada con sus cifras y notas base.',
                'lista' => $svc->listar($idEmpresa), 'data' => $svc->getDetalle($r['id'], $idEmpresa),
            ];
        }, true);
    }

    public function actualizarCifrasPresentacionAjax(): void
    {
        $this->requireActualizar();
        @set_time_limit(300);
        $this->responderPresentacion(true, function ($svc, int $idEmpresa, int $idUsuario): array {
            $id = (int) ($_POST['id'] ?? 0);
            $svc->actualizarCifras($id, $idEmpresa, $idUsuario);
            return ['success' => true, 'mensaje' => 'Cifras actualizadas con la contabilidad de hoy.', 'lista' => $svc->listar($idEmpresa), 'data' => $svc->getDetalle($id, $idEmpresa)];
        }, true);
    }

    public function guardarPresentacionAjax(): void
    {
        $this->requireActualizar();
        $this->responderPresentacion(true, function ($svc, int $idEmpresa, int $idUsuario): array {
            $id = (int) ($_POST['id'] ?? 0);
            $r = $svc->guardarDatos($id, $idEmpresa, $idUsuario, $_POST);
            return ['success' => true, 'mensaje' => $r['cambio']
                    ? 'Datos guardados. Se ajustó el período en ' . $r['notas'] . ' nota(s); revise las notas que usted redactó por si mencionan el año anterior.'
                    : 'Datos guardados.', 'lista' => $svc->listar($idEmpresa), 'data' => $svc->getDetalle($id, $idEmpresa)];
        });
    }

    public function estadoPresentacionAjax(): void
    {
        $this->requireActualizar();
        $this->responderPresentacion(true, function ($svc, int $idEmpresa, int $idUsuario): array {
            $id = (int) ($_POST['id'] ?? 0);
            $estado = (string) ($_POST['estado'] ?? '');
            $svc->cambiarEstado($id, $idEmpresa, $idUsuario, $estado);
            return ['success' => true, 'mensaje' => $estado === 'cerrada' ? 'Presentación cerrada.' : 'Presentación reabierta.',
                'lista' => $svc->listar($idEmpresa), 'data' => $svc->getDetalle($id, $idEmpresa)];
        });
    }

    public function eliminarPresentacionAjax(): void
    {
        $this->requireEliminar();
        $this->responderPresentacion(true, function ($svc, int $idEmpresa, int $idUsuario): array {
            $svc->eliminar((int) ($_POST['id'] ?? 0), $idEmpresa, $idUsuario);
            return ['success' => true, 'mensaje' => 'Presentación eliminada.', 'lista' => $svc->listar($idEmpresa)];
        });
    }

    public function guardarNotaPresentacionAjax(): void
    {
        $idNota = (int) ($_POST['id'] ?? 0);
        $idNota > 0 ? $this->requireActualizar() : $this->requireCrear();
        $this->responderPresentacion(true, function ($svc, int $idEmpresa, int $idUsuario) use ($idNota): array {
            $idP = (int) ($_POST['id_presentacion'] ?? 0);
            $r = $svc->guardarNota($idEmpresa, $idUsuario, $idP, $idNota, $_POST, $_POST['token_guardado'] ?? null);
            return ['success' => true, 'id' => $r['id'],
                'mensaje' => $r['existente'] ? 'La nota ya estaba registrada; no se creó otra.' : ($idNota > 0 ? 'Nota actualizada.' : 'Nota agregada.'),
                'data' => $svc->getDetalle($idP, $idEmpresa)];
        });
    }

    public function eliminarNotaPresentacionAjax(): void
    {
        $this->requireEliminar();
        $this->responderPresentacion(true, function ($svc, int $idEmpresa, int $idUsuario): array {
            $idP = (int) ($_POST['id_presentacion'] ?? 0);
            $svc->eliminarNota($idEmpresa, $idUsuario, $idP, (int) ($_POST['id'] ?? 0));
            return ['success' => true, 'mensaje' => 'Nota eliminada.', 'data' => $svc->getDetalle($idP, $idEmpresa)];
        });
    }

    public function moverNotaPresentacionAjax(): void
    {
        $this->requireActualizar();
        $this->responderPresentacion(true, function ($svc, int $idEmpresa, int $idUsuario): array {
            $idP = (int) ($_POST['id_presentacion'] ?? 0);
            $svc->moverNota($idEmpresa, $idUsuario, $idP, (int) ($_POST['id'] ?? 0), (int) ($_POST['direccion'] ?? 0));
            return ['success' => true, 'data' => $svc->getDetalle($idP, $idEmpresa)];
        });
    }

    /** PDF del paquete (portada, 4 estados, notas y firmas), con la copia fija de las cifras. */
    public function pdfPresentacion(): void
    {
        $this->requireLeer();
        try {
            (new \App\Services\modulos\PresentacionAnualService())->exportarPdf((int) ($_GET['id'] ?? 0), (int) $_SESSION['id_empresa']);
        } catch (\Throwable $th) {
            $this->responderErrorPdf($th);
        }
    }

    // ─── Entrega de la presentación (Presentación Supercias, Fase 5) ───────
    // Lista de entrega, adjuntos externos (auditoría externa, anexos) y ZIP con todo.

    public function getEntregaPresentacionAjax(): void
    {
        $this->requireLeer();
        $this->responderAccion(false, function (int $idEmpresa): array {
            $svc = new \App\Services\modulos\PresentacionEntregaService();
            if (!$svc->tablasListas()) {
                return ['success' => true, 'sin_tablas' => true];
            }
            return ['success' => true, 'data' => $svc->estado((int) ($_GET['id_presentacion'] ?? 0), $idEmpresa)];
        });
    }

    public function subirAdjuntoPresentacionAjax(): void
    {
        $this->requireActualizar();
        $this->responderAccion(true, function (int $idEmpresa, int $idUsuario): array {
            $svc = new \App\Services\modulos\PresentacionEntregaService();
            $idP = (int) ($_POST['id_presentacion'] ?? 0);
            $r = $svc->subir($idEmpresa, $idUsuario, $idP, $_POST, $_FILES['archivo'] ?? null);
            return ['success' => true, 'mensaje' => $r['reemplazados'] ? 'Archivo subido; reemplazó al informe anterior.' : 'Archivo subido.',
                'data' => $svc->estado($idP, $idEmpresa)];
        });
    }

    public function eliminarAdjuntoPresentacionAjax(): void
    {
        $this->requireEliminar();
        $this->responderAccion(true, function (int $idEmpresa, int $idUsuario): array {
            $svc = new \App\Services\modulos\PresentacionEntregaService();
            $idP = $svc->eliminarAdjunto($idEmpresa, $idUsuario, (int) ($_POST['id'] ?? 0));
            return ['success' => true, 'mensaje' => 'Adjunto eliminado.', 'data' => $svc->estado($idP, $idEmpresa)];
        });
    }

    /** PDF de un adjunto (auditoría externa u otro anexo). */
    public function adjuntoPresentacion(): void
    {
        $this->requireLeer();
        try {
            $a = (new \App\Services\modulos\PresentacionEntregaService())->adjunto((int) ($_GET['id'] ?? 0), (int) $_SESSION['id_empresa']);
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . str_replace(['"', "\r", "\n"], '', $a['nombre']) . '"');
            header('Content-Length: ' . strlen($a['contenido']));
            header('Cache-Control: private, no-store');
            echo $a['contenido'];
        } catch (\Throwable $th) {
            $this->responderErrorPdf($th);
        }
    }

    /** ZIP de entrega: documentos (firmados si se firmaron), adjuntos e índice. */
    public function zipPresentacion(): void
    {
        $this->requireLeer();
        @set_time_limit(300);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        session_write_close();
        try {
            $z = (new \App\Services\modulos\PresentacionEntregaService())->zip((int) ($_GET['id'] ?? 0), $idEmpresa, $idUsuario);
            try {
                header('Content-Type: application/zip');
                header('Content-Disposition: attachment; filename="' . $z['nombre'] . '"');
                header('Content-Length: ' . filesize($z['ruta']));
                header('Cache-Control: private, no-store');
                readfile($z['ruta']);
            } finally {
                @unlink($z['ruta']);
            }
        } catch (\Throwable $th) {
            $this->responderErrorPdf($th);
        }
    }

    // ─── Firmas electrónicas de la presentación (Presentación Supercias, Fase 4) ───
    // Iniciar, firmar con la firma de la empresa y enviar enlaces piden permiso de actualizar.
    // La firma por enlace es pública: FirmaPresentacionController (/firmar-presentacion/{token}).

    public function getFirmasPresentacionAjax(): void
    {
        $this->requireLeer();
        $this->responderAccion(false, function (int $idEmpresa): array {
            $svc = new \App\Services\modulos\PresentacionFirmasService();
            if (!$svc->tablasListas()) {
                return ['success' => true, 'sin_tablas' => true];
            }
            $conEnlaces = !empty($this->getPermisos()['actualizar']);
            return ['success' => true, 'data' => $svc->estado((int) ($_GET['id_presentacion'] ?? 0), $idEmpresa, $conEnlaces)];
        });
    }

    public function iniciarFirmasPresentacionAjax(): void
    {
        $this->requireActualizar();
        @set_time_limit(300);
        $this->responderAccion(true, function (int $idEmpresa, int $idUsuario): array {
            $svc = new \App\Services\modulos\PresentacionFirmasService();
            $idP = (int) ($_POST['id_presentacion'] ?? 0);
            $svc->iniciar($idEmpresa, $idUsuario, $idP);
            return ['success' => true, 'mensaje' => 'Firmas iniciadas: se generaron los PDF y la lista de firmantes.', 'data' => $svc->estado($idP, $idEmpresa, true)];
        }, true);
    }

    public function correoFirmantePresentacionAjax(): void
    {
        $this->requireActualizar();
        $this->responderAccion(true, function (int $idEmpresa, int $idUsuario): array {
            $svc = new \App\Services\modulos\PresentacionFirmasService();
            $svc->guardarCorreo($idEmpresa, $idUsuario, (int) ($_POST['id_firmante'] ?? 0), (string) ($_POST['correo'] ?? ''));
            return ['success' => true, 'mensaje' => 'Correo guardado.',
                'data' => $svc->estado((int) ($_POST['id_presentacion'] ?? 0), $idEmpresa, true)];
        });
    }

    public function enviarFirmaPresentacionAjax(): void
    {
        $this->requireActualizar();
        $this->responderAccion(true, function (int $idEmpresa, int $idUsuario): array {
            $svc = new \App\Services\modulos\PresentacionFirmasService();
            $correo = $svc->enviarEnlace($idEmpresa, $idUsuario, (int) ($_POST['id_firmante'] ?? 0));
            return ['success' => true, 'mensaje' => 'Enlace de firma enviado a ' . $correo . '.',
                'data' => $svc->estado((int) ($_POST['id_presentacion'] ?? 0), $idEmpresa, true)];
        }, true);
    }

    public function firmarEmpresaPresentacionAjax(): void
    {
        $this->requireActualizar();
        @set_time_limit(300);
        $this->responderAccion(true, function (int $idEmpresa, int $idUsuario): array {
            $svc = new \App\Services\modulos\PresentacionFirmasService();
            $svc->firmarConEmpresa($idEmpresa, $idUsuario, (int) ($_POST['id_firmante'] ?? 0), (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
            return ['success' => true, 'mensaje' => 'Documentos firmados con la firma electrónica de la empresa.',
                'data' => $svc->estado((int) ($_POST['id_presentacion'] ?? 0), $idEmpresa, true)];
        }, true);
    }

    /** PDF vigente de un documento en firma (con las firmas que ya lleve). */
    public function pdfFirmadoPresentacion(): void
    {
        $this->requireLeer();
        try {
            $a = (new \App\Services\modulos\PresentacionFirmasService())->archivo(
                (int) ($_GET['id_presentacion'] ?? 0), (string) ($_GET['documento'] ?? ''), (int) $_SESSION['id_empresa']);
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . $a['nombre'] . '"');
            header('Content-Length: ' . strlen($a['contenido']));
            header('Cache-Control: private, no-store');
            echo $a['contenido'];
        } catch (\Throwable $th) {
            $this->responderErrorPdf($th);
        }
    }

    // ─── Documentos de la presentación (Presentación Supercias, Fase 3) ────
    // Informe de gerencia, informe del comisario, acta de la junta y nómina. Generarlos o
    // editarlos modifica la presentación: piden permiso de actualizar.

    public function getDocumentosPresentacionAjax(): void
    {
        $this->requireLeer();
        $this->responderAccion(false, function (int $idEmpresa): array {
            $svc = new \App\Services\modulos\PresentacionDocumentosService();
            if (!$svc->tablasListas()) {
                return ['success' => true, 'sin_tablas' => true];
            }
            return ['success' => true, 'data' => $svc->listar((int) ($_GET['id_presentacion'] ?? 0), $idEmpresa)];
        });
    }

    public function guardarDocumentoPresentacionAjax(): void
    {
        $this->requireActualizar();
        $this->responderAccion(true, function (int $idEmpresa, int $idUsuario): array {
            $svc = new \App\Services\modulos\PresentacionDocumentosService();
            $idP = (int) ($_POST['id_presentacion'] ?? 0);
            $regenerar = ($_POST['regenerar'] ?? '0') === '1';
            $svc->guardar($idEmpresa, $idUsuario, $idP, (string) ($_POST['tipo'] ?? ''), $_POST, $regenerar);
            return ['success' => true, 'mensaje' => $regenerar ? 'Texto base generado. Revíselo y complete lo que está entre corchetes.' : 'Documento guardado.',
                'data' => $svc->listar($idP, $idEmpresa)];
        });
    }

    /** PDF de un documento de la presentación (texto guardado, tablas y firmas). */
    public function pdfDocumentoPresentacion(): void
    {
        $this->requireLeer();
        try {
            (new \App\Services\modulos\PresentacionDocumentosService())->exportarPdf(
                (int) ($_GET['id_presentacion'] ?? 0), (string) ($_GET['tipo'] ?? ''), (int) $_SESSION['id_empresa']);
        } catch (\Throwable $th) {
            $this->responderErrorPdf($th);
        }
    }

    /** Error de un PDF: el mensaje de validación tal cual; cualquier otro, genérico y registrado. */
    private function responderErrorPdf(\Throwable $th): void
    {
        $esValidacion = ($th instanceof \InvalidArgumentException || $th instanceof \RuntimeException) && !($th instanceof \PDOException);
        if (!$esValidacion) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => 'pdf']);
        }
        $msg = $esValidacion ? $th->getMessage() : 'No se pudo generar el archivo. Intente de nuevo.';
        http_response_code(400);
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => $msg]);
        } else {
            echo htmlspecialchars($msg);
        }
    }
    private function responderPresentacion(bool $escribe, callable $accion, bool $liberarSesion = false): void
    {
        $this->responderAccion($escribe, static fn (int $idEmpresa, int $idUsuario): array =>
            $accion(new \App\Services\modulos\PresentacionAnualService(), $idEmpresa, $idUsuario), $liberarSesion);
    }

    /**
     * Ejecuta una acción del módulo y responde JSON: los errores de validación (InvalidArgument /
     * Runtime) se muestran tal cual; los de base de datos y cualquier otro, con un mensaje genérico
     * y quedan en el registro de errores. $liberarSesion: suelta la sesión antes de un cálculo largo.
     */
    private function responderAccion(bool $escribe, callable $accion, bool $liberarSesion = false): void
    {
        if ($escribe && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->json(['success' => false, 'error' => 'Método no permitido.'], 405);
        }
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        if ($liberarSesion) {
            session_write_close();
        }
        try {
            $this->json($accion($idEmpresa, $idUsuario));
        } catch (\PDOException $th) {
            // PDOException es un RuntimeException: no mostrar el detalle de la base al usuario.
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => 'No se pudo completar la operación. Intente de nuevo.']);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => 'No se pudo completar la operación. Intente de nuevo.']);
        }
    }

    public function diagnosticoSuperciasAjax(): void
    {
        try {
            $this->requireLeer();
            $f = $this->filtrosReporte();
            if ($f['todos']) {
                $this->empresaReporte(); // lanza el mensaje de "elija un establecimiento"
            }
            [$idEmpresa, $fechaInicio, $fechaFin, $idCentroCosto, $idProyecto] =
                [$f['id_empresa'], $f['fecha_inicio'], $f['fecha_fin'], $f['centro_costo'], $f['proyecto']];

            $diag = new \App\Services\modulos\SuperciasDiagnosticoService(new EstadosFinancierosRepository(), $this->service);
            $datos = $diag->diagnosticar($idEmpresa, $fechaInicio, $fechaFin, $idCentroCosto, $idProyecto);
            // Corregir edita el plan de cuentas de la empresa ACTIVA: no aplica a otro establecimiento.
            $datos['puede_corregir'] = $idEmpresa === (int) $_SESSION['id_empresa']
                && \App\Helpers\Permisos::puedeActualizar('modulos/plan-cuentas');
            $this->json(['success' => true, 'data' => $datos]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => $th->getMessage()]);
        }
    }

    /**
     * Asientos que causan el descuadre del Estado de Situación Financiera (aviso "El balance no
     * cuadra…"), con los mismos filtros de pantalla. En "Todos", la vista manda el establecimiento
     * de la sección.
     */
    public function diagnosticoDescuadreAjax(): void
    {
        try {
            $this->requireLeer();
            $f = $this->filtrosReporte();
            if ($f['todos']) {
                $this->empresaReporte(); // lanza el mensaje de "elija un establecimiento"
            }
            $datos = $this->service->diagnosticarDescuadreBalance($f['id_empresa'], $f['fecha_inicio'], $f['fecha_fin'], $f['centro_costo'], $f['proyecto']);
            $datos['propia'] = $f['id_empresa'] === (int) $_SESSION['id_empresa'];
            $this->json(['success' => true, 'data' => $datos]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => $th->getMessage()]);
        }
    }

    // ─── Asistente de ajustes con IA (docs/diseno/asistente-ajustes-eeff.md) ───
    // Fase 1: diagnóstico de solo lectura. Lo usan niveles 2 y 3 y los de nivel 1 con permiso
    // Crear en Asientos Contables (AjustesEeffRules::puedeUsar). Cada usuario ve sus conversaciones.

    /** Exige Ver en el módulo y acceso al asistente; devuelve [idEmpresa activa, idUsuario]. */
    private function requireAsistenteIa(): array
    {
        $this->requireLeer();
        if (!\App\Rules\modulos\AjustesEeffRules::puedeUsar((int) ($_SESSION['nivel'] ?? 1), \App\Helpers\Permisos::porRuta('modulos/asientos_contables'))) {
            $this->json(['success' => false, 'error' => 'No tiene acceso al Asistente IA de Estados Financieros: lo usan los administradores y quienes pueden crear asientos contables.'], 403);
        }
        return [(int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario']];
    }

    public function asistenteIaEstadoAjax(): void
    {
        try {
            [$idEmpresa, $idUsuario] = $this->requireAsistenteIa();
            $perm = \App\Helpers\Permisos::porRuta('modulos/asientos_contables');
            $this->json(['success' => true, 'data' => \App\Services\modulos\AjustesEeffService::crear()->estado($idEmpresa, $idUsuario) + [
                // La tarjeta de la propuesta: crear el borrador (Crear) y abrirlo para contabilizarlo (Actualizar).
                'puede_crear_asiento' => !empty($perm['crear']),
                'puede_contabilizar' => !empty($perm['actualizar']),
                // Cuentas protegidas y topes de la empresa: niveles 2 y 3 (fase 3).
                'puede_configurar' => (int) ($_SESSION['nivel'] ?? 1) >= 2 && \App\Services\modulos\AjustesEeffConfigService::crear()->disponible(),
            ]]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => 'No se pudo abrir el asistente.']);
        }
    }

    public function asistenteIaConversacionAjax(): void
    {
        try {
            [$idEmpresa, $idUsuario] = $this->requireAsistenteIa();
            $d = \App\Services\modulos\AjustesEeffService::crear()->conversacion((int) ($_GET['id'] ?? 0), $idEmpresa, $idUsuario);
            $d ? $this->json(['success' => true, 'data' => $d]) : $this->json(['success' => false, 'error' => 'La conversación no existe.']);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => 'No se pudo cargar la conversación.']);
        }
    }

    /**
     * POST mensaje, id_conversacion. Los filtros del reporte van en la URL (?fecha_inicio=…), igual
     * que en los demás endpoints: filtrosReporte() valida el establecimiento y los filtros ocultos.
     */
    public function asistenteIaEnviarAjax(): void
    {
        try {
            [$idEmpresa, $idUsuario] = $this->requireAsistenteIa();
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $this->json(['success' => false, 'error' => 'Método no permitido.'], 405);
            }
            $f = $this->filtrosReporte();
            if ($f['todos']) {
                $this->empresaReporte(); // lanza "elija un establecimiento"
            }
            $etiquetas = $this->establecimientosAccesibles();
            $ctx = [
                'id_empresa'   => $f['id_empresa'],
                'etiqueta'     => $etiquetas[$f['id_empresa']] ?? (string) ($_SESSION['empresa_nombre'] ?? 'Empresa activa'),
                'tipo_reporte' => (string) ($_GET['tipo_reporte'] ?? 'situacion'),
                'fecha_inicio' => (string) $f['fecha_inicio'],
                'fecha_fin'    => (string) $f['fecha_fin'],
                'centro_costo' => $f['centro_costo'],
                'proyecto'     => $f['proyecto'],
            ];
            $usuario = ['id' => $idUsuario, 'nivel' => (int) ($_SESSION['nivel'] ?? 1), 'nombre' => (string) ($_SESSION['nombre'] ?? '')];
            $idConv = (int) ($_POST['id_conversacion'] ?? 0) ?: null;
            $r = \App\Services\modulos\AjustesEeffService::crear()->enviar($usuario, $idEmpresa, $ctx, $idConv, (string) ($_POST['mensaje'] ?? ''));
            $this->json(['success' => true, 'data' => $r]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => get_class($th) === Exception::class ? $th->getMessage() : 'No se pudo procesar la consulta.']);
        }
    }

    public function asistenteIaEliminarAjax(): void
    {
        try {
            [$idEmpresa, $idUsuario] = $this->requireAsistenteIa();
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $this->json(['success' => false, 'error' => 'Método no permitido.'], 405);
            }
            \App\Services\modulos\AjustesEeffService::crear()->eliminarConversacion((int) ($_POST['id'] ?? 0), $idEmpresa, $idUsuario);
            $this->json(['success' => true]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => 'No se pudo eliminar la conversación.']);
        }
    }

    /**
     * Fase 2: «Crear en borrador» de una propuesta de la IA (POST id, soporte, acepta_efecto).
     * Registra un asiento BORRADOR: exige permiso Crear en Asientos Contables; contabilizarlo es
     * otro paso, en Asientos Contables (permiso Actualizar, decisión 3).
     */
    public function asistenteIaCrearAsientoAjax(): void
    {
        try {
            [$idEmpresa, $idUsuario] = $this->requireAsistenteIa();
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $this->json(['success' => false, 'error' => 'Método no permitido.'], 405);
            }
            if (empty(\App\Helpers\Permisos::porRuta('modulos/asientos_contables')['crear'])) {
                $this->json(['success' => false, 'error' => 'No tiene permiso para crear asientos contables.'], 403);
            }
            $r = \App\Services\modulos\AjustesEeffPropuestaService::crear()->crearBorrador(
                (int) ($_POST['id'] ?? 0), $idEmpresa, $idUsuario,
                isset($_POST['soporte']) ? (string) $_POST['soporte'] : null,
                ($_POST['acepta_efecto'] ?? '') === '1'
            );
            $this->json(['success' => true, 'data' => $r]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            // AsientoContableService avisa con \Exception (período cerrado, cuenta eliminada…): se muestra.
            $this->json(['success' => false, 'error' => get_class($th) === Exception::class ? $th->getMessage() : 'No se pudo crear el asiento.']);
        }
    }

    public function asistenteIaDescartarAjax(): void
    {
        try {
            [$idEmpresa, $idUsuario] = $this->requireAsistenteIa();
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $this->json(['success' => false, 'error' => 'Método no permitido.'], 405);
            }
            \App\Services\modulos\AjustesEeffPropuestaService::crear()->descartar((int) ($_POST['id'] ?? 0), $idEmpresa, $idUsuario);
            $this->json(['success' => true]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => 'No se pudo descartar la propuesta.']);
        }
    }

    // ── Configuración del asistente en la empresa (fase 3): niveles 2 y 3 ─────

    /** Ejecuta una acción de configuración del asistente (solo niveles 2 y 3). */
    private function configAsistenteIa(callable $fn, bool $soloPost = true): void
    {
        try {
            [$idEmpresa, $idUsuario] = $this->requireAsistenteIa();
            if ((int) ($_SESSION['nivel'] ?? 1) < 2) {
                $this->json(['success' => false, 'error' => 'La configuración del asistente la administran los niveles 2 y 3.'], 403);
            }
            if ($soloPost && $_SERVER['REQUEST_METHOD'] !== 'POST') {
                $this->json(['success' => false, 'error' => 'Método no permitido.'], 405);
            }
            $svc = \App\Services\modulos\AjustesEeffConfigService::crear();
            if (!$svc->disponible()) {
                $this->json(['success' => false, 'error' => 'Falta aplicar el SQL database/2026-12-19_asistente_ajustes_eeff_fase3.sql.']);
            }
            $this->json(['success' => true, 'data' => $fn($svc, $idEmpresa, $idUsuario)]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => 'config_asistente_ia']);
            $this->json(['success' => false, 'error' => 'No se pudo completar la acción.']);
        }
    }

    /**
     * Asiento manual desde Estados Financieros (origen «Ajuste desde Estados Financieros»): antes
     * de guardarlo, el modal de Asientos Contables pide aquí los avisos de las protecciones del
     * asistente (cuentas protegidas, no deducibles, meses y renta declarados). No bloquea ni
     * escribe; el asiento lo guarda Asientos Contables con sus propios permisos y validaciones.
     * POST: fecha, lineas (JSON [{id_cuenta_contable, debe, haber}]).
     */
    public function avisosAsientoManualAjax(): void
    {
        $this->requireLeer();
        $perm = \App\Helpers\Permisos::porRuta('modulos/asientos_contables');
        if (empty($perm['crear']) && empty($perm['actualizar'])) {
            $this->json(['success' => false, 'error' => 'No tiene permiso para registrar asientos contables.'], 403);
        }
        try {
            $lineas = json_decode((string) ($_POST['lineas'] ?? '[]'), true);
            $avisos = \App\Services\modulos\AjustesEeffPropuestaService::crear()->avisosAsientoManual(
                ['fecha' => (string) ($_POST['fecha'] ?? ''), 'lineas' => is_array($lineas) ? $lineas : []],
                (int) $_SESSION['id_empresa']
            );
            $this->json(['success' => true, 'avisos' => $avisos]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            error_log('[EEFF avisosAsientoManual] ' . $e->getMessage());
            // Sin avisos no se impide guardar: el asiento sigue sus validaciones normales.
            $this->json(['success' => true, 'avisos' => [], 'sin_revision' => true]);
        }
    }

    // ─── Reemplazar una cuenta por otra desde el Mayor (ReemplazoCuentaService) ───
    // Lo usa quien puede ver Estados Financieros y modificar en Asientos Contables, siempre en la
    // empresa activa (el Mayor de otro establecimiento no lo ofrece).

    /** Exige Ver aquí y Modificar en Asientos Contables; devuelve [idEmpresa, idUsuario]. */
    private function requireReemplazoCuenta(): array
    {
        $this->requireLeer();
        if (empty(\App\Helpers\Permisos::porRuta('modulos/asientos_contables')['actualizar'])) {
            $this->json(['success' => false, 'error' => 'Para reemplazar cuentas en los asientos necesita permiso de modificar en Asientos Contables.'], 403);
        }
        return [(int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario']];
    }

    /** Ejecuta una acción del reemplazo y responde JSON (errores de validación → 422). */
    private function responderReemplazo(callable $fn): never
    {
        try {
            $this->json(['success' => true] + $fn(\App\Services\modulos\ReemplazoCuentaService::crear()));
        } catch (\InvalidArgumentException $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'reemplazoCuenta']);
            $this->json(['success' => false, 'error' => 'No se pudo completar el reemplazo: ' . $e->getMessage()], 500);
        }
    }

    /** GET codigo: cuenta del Mayor (id) e historial de reemplazos. */
    public function reemplazoCuentaInfoAjax(): void
    {
        [$e] = $this->requireReemplazoCuenta();
        $this->responderReemplazo(function ($svc) use ($e) {
            $c = $svc->cuentaPorCodigo($e, (string) ($_GET['codigo'] ?? ''));
            return ['disponible' => $svc->disponible(), 'cuenta' => $c,
                'historial' => $c ? $svc->historial($e, (int) $c['id']) : []];
        });
    }

    /** GET q, excluir: cuentas de movimiento activas para elegir la nueva. */
    public function reemplazoCuentaBuscarAjax(): void
    {
        [$e] = $this->requireReemplazoCuenta();
        $this->responderReemplazo(fn ($svc) => ['cuentas' => $svc->buscarCuentas($e, (string) ($_GET['q'] ?? ''), (int) ($_GET['excluir'] ?? 0))]);
    }

    /** POST id_cuenta_origen, id_cuenta_destino, fecha_desde, fecha_hasta, id_centro_costo, id_proyecto. */
    public function reemplazoCuentaVistaPreviaAjax(): void
    {
        [$e] = $this->requireReemplazoCuenta();
        $this->responderReemplazo(fn ($svc) => ['previa' => $svc->vistaPrevia($_POST, $e)]);
    }

    /** POST lo mismo que la vista previa + motivo, lineas_previa y confirmar_clase. */
    public function reemplazoCuentaAplicarAjax(): void
    {
        [$e, $u] = $this->requireReemplazoCuenta();
        $this->responderReemplazo(fn ($svc) => ['resultado' => $svc->reemplazar($_POST, $e, $u)]);
    }

    /** POST id: deshace un reemplazo. */
    public function reemplazoCuentaDeshacerAjax(): void
    {
        [$e, $u] = $this->requireReemplazoCuenta();
        $this->responderReemplazo(fn ($svc) => ['resultado' => $svc->deshacer((int) ($_POST['id'] ?? 0), $e, $u)]);
    }

    public function asistenteIaConfigAjax(): void
    {
        $this->configAsistenteIa(fn ($svc, int $e) => $svc->vista($e), false);
    }

    public function asistenteIaGuardarTopesAjax(): void
    {
        $this->configAsistenteIa(function ($svc, int $e, int $u) {
            $svc->guardarTopes($_POST, $e, $u);
            return $svc->vista($e);
        });
    }

    public function asistenteIaProtegerCuentaAjax(): void
    {
        $this->configAsistenteIa(function ($svc, int $e, int $u) {
            $svc->protegerCuenta($_POST, $e, $u);
            return $svc->vista($e);
        });
    }

    public function asistenteIaQuitarProtegidaAjax(): void
    {
        $this->configAsistenteIa(function ($svc, int $e, int $u) {
            $svc->quitarProtegida((int) ($_POST['id'] ?? 0), $e, $u);
            return $svc->vista($e);
        });
    }

    /** Fase 5: ejercicio con declaración de impuesto a la renta presentada (alta o actualización). */
    public function asistenteIaRegistrarRentaAjax(): void
    {
        $this->configAsistenteIa(function ($svc, int $e, int $u) {
            $svc->registrarRenta($_POST, $e, $u);
            return $svc->vista($e);
        });
    }

    public function asistenteIaQuitarRentaAjax(): void
    {
        $this->configAsistenteIa(function ($svc, int $e, int $u) {
            $svc->quitarRenta((int) ($_POST['id'] ?? 0), $e, $u);
            return $svc->vista($e);
        });
    }

    public function asistenteIaMarcarNoDeducibleAjax(): void
    {
        $this->configAsistenteIa(function ($svc, int $e, int $u) {
            $svc->marcarNoDeducible($_POST, $e, $u);
            return $svc->vista($e);
        });
    }

    public function asistenteIaQuitarNoDeducibleAjax(): void
    {
        $this->configAsistenteIa(function ($svc, int $e, int $u) {
            $svc->quitarNoDeducible((int) ($_POST['id'] ?? 0), $e, $u);
            return $svc->vista($e);
        });
    }
    protected function getRutaModulo(): string
    {
        return 'modulos/estados-financieros';
    }

    /**
     * Establecimientos del mismo RUC que el usuario puede consultar aquí (id_empresa =>
     * "001 - Nombre"), ordenados por código de establecimiento. Misma regla de acceso que el
     * Consolidado por RUC (EmpresaRepository::getIdsGrupoRucAccesible): todos para nivel 3, las
     * empresas asignadas para el resto. Con un solo establecimiento devuelve solo la activa.
     *
     * @return array<int,string>
     */
    private function establecimientosAccesibles(): array
    {
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $repo = new \App\repositories\modulos\EmpresaRepository();
        $ids = $repo->getIdsGrupoRucAccesible($idEmpresa, (int) $_SESSION['id_usuario']);
        $etiquetas = $repo->getEtiquetasEstablecimiento($ids);
        $out = [];
        foreach ($ids as $id) {
            $out[(int) $id] = $etiquetas[$id] ?? ('Empresa ' . $id);
        }
        asort($out, SORT_NATURAL);
        return $out;
    }

    /** ¿Se pidió "Todos los establecimientos" (?id_establecimiento=todos)? */
    private function pideTodos(): bool
    {
        return ($_GET['id_establecimiento'] ?? '') === 'todos';
    }

    /**
     * Empresa (establecimiento) cuyo reporte se pide en ?id_establecimiento=. Vacío = la empresa
     * activa. Cualquier otro id debe ser del mismo RUC y estar asignado al usuario; si no, se
     * rechaza (nunca se cae en silencio a otra empresa).
     */
    private function empresaReporte(): int
    {
        $idActiva = (int) $_SESSION['id_empresa'];
        if ($this->pideTodos()) {
            throw new Exception('Esta opción no está disponible para «Todos los establecimientos». Elija un establecimiento.');
        }
        $pedido = (int) ($_GET['id_establecimiento'] ?? 0);
        if ($pedido <= 0 || $pedido === $idActiva) {
            return $idActiva;
        }
        if (!array_key_exists($pedido, $this->establecimientosAccesibles())) {
            throw new Exception('No tiene acceso a ese establecimiento.');
        }
        return $pedido;
    }

    /**
     * Filtros comunes del reporte. Centro de costo y proyecto son catálogos propios de cada
     * empresa: los del selector son de la empresa activa, así que no se aplican al consultar otro
     * establecimiento.
     *
     * @return array{todos:bool, id_empresa:int, fecha_inicio:string, fecha_fin:string, centro_costo:?int, proyecto:?int, nivel:int}
     */
    private function filtrosReporte(): array
    {
        $todos = $this->pideTodos();
        $idEmpresa = $todos ? (int) $_SESSION['id_empresa'] : $this->empresaReporte();
        $propia = !$todos && $idEmpresa === (int) $_SESSION['id_empresa'];

        return $this->aplicarFiltrosOcultos([
            'todos'        => $todos,
            'id_empresa'   => $idEmpresa,
            'fecha_inicio' => $_GET['fecha_inicio'] ?? date('Y-01-01'),
            'fecha_fin'    => $_GET['fecha_fin'] ?? date('Y-12-31'),
            'centro_costo' => $propia && !empty($_GET['centro_costo']) ? (int) $_GET['centro_costo'] : null,
            'proyecto'     => $propia && !empty($_GET['proyecto']) ? (int) $_GET['proyecto'] : null,
            'nivel'        => !empty($_GET['nivel']) ? (int) $_GET['nivel'] : 5,
        ]);
    }

    /**
     * Un filtro oculto con «Personalizar» (Nivel, C. Costo, Proyecto) no filtra: vuelve a su
     * valor por defecto aunque el navegador mande otro (p. ej. un favorito guardado antes).
     */
    private function aplicarFiltrosOcultos(array $f): array
    {
        return \App\Services\modulos\ReportePersonalizacionService::crear()
            ->aplicarFiltrosOcultos((int) $_SESSION['id_empresa'], $this->getRutaModulo(), $f);
    }

    /** Visibilidad en pantalla de las columnas de etiqueta, por vista del catálogo. */
    private function columnasPantalla(int $idEmpresa): array
    {
        $svc = \App\Services\modulos\ReportePersonalizacionService::crear();
        $out = [];
        foreach (['UN_PERIODO', 'PERIODOS'] as $vista) {
            foreach ($svc->pantallaJs($idEmpresa, $this->getRutaModulo(), $vista) as $col) {
                $out[$vista][$col['clave']] = (bool) $col['visible'];
            }
        }
        return $out;
    }

    /** Vista del catálogo de Personalizar (ColumnasReporte) según el tipo de reporte. */
    private static function vistaPersonalizacion(string $tipo): string
    {
        return str_ends_with($tipo, '_periodos') ? 'PERIODOS' : 'UN_PERIODO';
    }

    /** Datos del reporte $tipo para el establecimiento elegido, o de cada uno si se pidió "Todos". */
    private function reporteSegunEstablecimiento(string $tipo): array
    {
        $f = $this->filtrosReporte();
        if ($f['todos']) {
            return $this->service->getReportePorEstablecimientos($tipo, $this->establecimientosAccesibles(), $f['fecha_inicio'], $f['fecha_fin'], $f['nivel']);
        }
        return $this->service->getReporte($tipo, $f['id_empresa'], $f['fecha_inicio'], $f['fecha_fin'], $f['centro_costo'], $f['proyecto'], $f['nivel']);
    }

    /**
     * Aviso de documentos sin asiento de períodos cerrados dentro de las fechas del reporte (null
     * si no hay). Mismos establecimientos que el reporte: el elegido, o todos los accesibles con
     * «Todos» y en el Consolidado por RUC ($consolidado). Deja en $asientosPorCorregir los que se
     * pueden abrir desde el aviso: solo los de la empresa activa (el modal trabaja con ella) y solo si
     * el usuario puede actualizar asientos; el servidor lo vuelve a validar al guardar.
     */
    private function avisoPeriodosCerrados(bool $consolidado = false): ?string
    {
        $desde = (string) ($_GET['fecha_inicio'] ?? date('Y-01-01'));
        $hasta = (string) ($_GET['fecha_fin'] ?? date('Y-12-31'));
        $empresas = ($consolidado || $this->pideTodos())
            ? $this->establecimientosAccesibles()
            : [$this->empresaReporte() => null];
        if (count($empresas) === 1) {
            $empresas = [array_key_first($empresas) => null]; // un solo establecimiento: sin etiqueta
        }
        $svc = new \App\Services\modulos\SincronizadorAsientosService();
        $aviso = $svc->avisoPeriodosCerrados($empresas, $desde, $hasta);
        if ($svc->empresasSinApertura()) {
            // El cierre trabaja con la empresa activa; el servidor vuelve a validar el permiso al generar.
            $this->saldosIniciales = [
                'desde'        => $desde,
                'es_activa'    => in_array((int) $_SESSION['id_empresa'], $svc->empresasSinApertura(), true),
                'puede_cerrar' => !empty(\App\Helpers\Permisos::porRuta('modulos/cierre_ejercicio')['crear']),
            ];
        }
        if (!empty(\App\Helpers\Permisos::porRuta('modulos/asientos_contables')['actualizar'])) {
            $idActiva = (int) $_SESSION['id_empresa'];
            $this->asientosPorCorregir = array_values(array_filter($svc->asientosPorCorregir(), fn (array $a) => $a['id_empresa'] === $idActiva));
        }
        return $aviso;
    }

    /**
     * "Cuadre con módulos": saldo de cada cuenta bancaria, Cuentas por Cobrar, Cuentas por
     * Pagar e Inventarios según el módulo y según la contabilidad (solo lectura).
     * Con ?estado=resultados: ventas y costo de ventas del período (Estado de Resultados).
     */
    public function cuadreModulosAjax(): void
    {
        $this->requireLeer();
        $resultados = ($_GET['estado'] ?? '') === 'resultados';
        $this->responderJsonComprobacion(fn (int $idEmpresa, string $desde, string $hasta) => $resultados
            ? (new \App\Services\modulos\CuadreModulosService())->resumenResultados($idEmpresa, $desde, $hasta)
            : (new \App\Services\modulos\CuadreModulosService())->resumen($idEmpresa, $desde, $hasta));
    }

    // ── Tipo de reporte «Patente municipal y 1,5 por mil» (PatenteMunicipalService) ──

    /** Cálculo aproximado con el Estado de Situación del rango elegido (?contingentes=). */
    public function patenteAjax(): void
    {
        $this->requireLeer();
        try {
            $f = $this->filtrosReporte();
            $idEmpresa = $this->empresaReporte(); // un solo establecimiento (no «Todos»)
            $datos = (new \App\Services\modulos\PatenteMunicipalService())
                ->calcular($idEmpresa, (string) $f['fecha_inicio'], (string) $f['fecha_fin'], $this->contingentes());
            $aviso = $this->avisoPeriodosCerrados();
            $this->json(['success' => true, 'data' => $datos, 'avisoPeriodosCerrados' => $aviso, 'asientosPorCorregir' => $this->asientosPorCorregir, 'saldosIniciales' => $this->saldosIniciales]);
        } catch (\PDOException $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => 'No se pudo calcular. Intente de nuevo.']);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()]);
        } catch (Exception $e) {
            // empresaReporte(): «elija un establecimiento» / «no tiene acceso».
            $this->json(['success' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['success' => false, 'error' => 'No se pudo calcular. Intente de nuevo.']);
        }
    }

    /** Tabla de la patente de la empresa activa y la de referencia de su cantón. */
    public function getPatenteTramosAjax(): void
    {
        $this->requireLeer();
        $this->responderAccion(false, fn (int $idEmpresa) => [
            'success' => true,
            // Solo el superadministrador reemplaza la tabla de referencia que ya tiene un cantón.
            'puede_reemplazar_referencia' => (int) ($_SESSION['nivel'] ?? 1) >= 3,
        ] + (new \App\Services\modulos\PatenteMunicipalService())->getTabla($idEmpresa));
    }

    /**
     * Guarda la tabla de la patente de la empresa activa (POST tramos = JSON) y, con
     * compartir=1, la publica como referencia de su cantón (fuente obligatoria).
     */
    public function guardarPatenteTramosAjax(): void
    {
        $this->requireActualizar();
        $this->responderAccion(true, function (int $idEmpresa, int $idUsuario): array {
            $tramos = json_decode((string) ($_POST['tramos'] ?? '[]'), true);
            return [
                'success' => true,
                'tramos'  => (new \App\Services\modulos\PatenteMunicipalService())->guardarTramos(
                    $idEmpresa, $idUsuario, $tramos,
                    ($_POST['compartir'] ?? '0') === '1',
                    (string) ($_POST['fuente'] ?? ''),
                    $_POST['tarifa_no_obligados'] ?? null,
                    (int) ($_SESSION['nivel'] ?? 1) >= 3
                ),
            ];
        });
    }

    private function contingentes(): float
    {
        $v = str_replace(',', '.', trim((string) ($_GET['contingentes'] ?? '0')));
        return is_numeric($v) ? max(0.0, (float) $v) : 0.0;
    }

    /**
     * Botones «Comparar con ventas / compras» del Estado de Resultados: documentos del
     * período contra la contabilidad, mes a mes (?modulo=ventas|gastos_compras). Solo lectura.
     */
    public function comparacionMensualAjax(): void
    {
        $this->requireLeer();
        $modulo = (string) ($_GET['modulo'] ?? '');
        $this->responderJsonComprobacion(fn (int $idEmpresa, string $desde, string $hasta) =>
            (new \App\Services\modulos\CuadreModulosService())->comparacionMensual($idEmpresa, $modulo, $desde, $hasta));
    }

    /**
     * Botones «Comparar con cuentas por cobrar / bancos / cuentas por pagar» del Estado de
     * Situación Financiera: saldo del módulo contra la contabilidad al cierre de cada mes
     * (?grupo=cxc|cxp|bancos). Solo lectura.
     */
    public function comparacionSaldosAjax(): void
    {
        $this->requireLeer();
        $grupo = (string) ($_GET['grupo'] ?? '');
        $this->responderJsonComprobacion(fn (int $idEmpresa, string $desde, string $hasta) =>
            (new \App\Services\modulos\CuadreModulosService())->comparacionSaldos($idEmpresa, $grupo, $desde, $hasta));
    }

    /** Detalle documento por documento de una fila del cuadre (?modulo=&forma=). */
    public function cuadreModuloDetalleAjax(): void
    {
        $this->requireLeer();
        $modulo = (string) ($_GET['modulo'] ?? '');
        $idForma = (int) ($_GET['forma'] ?? 0);
        $this->responderJsonComprobacion(fn (int $idEmpresa, string $desde, string $hasta) =>
            (new \App\Services\modulos\CuadreModulosService())->detalle($idEmpresa, $modulo, $idForma, $desde, $hasta));
    }

    public function generarMayorAuxiliar(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $this->requireLeer();
            // El mayor es de una cuenta de UN establecimiento: en "Todos", la vista manda el de la sección.
            $f = $this->filtrosReporte();
            $idEmpresa = $f['id_empresa'];
            $codigoCuenta = $_GET['codigo_cuenta'] ?? '';
            $fechaInicio = $f['fecha_inicio'];
            $fechaFin = $f['fecha_fin'];
            $idCentroCosto = $f['centro_costo'];
            $idProyecto = $f['proyecto'];

            if (empty($codigoCuenta)) {
                echo json_encode(['success' => false, 'error' => 'Código de cuenta requerido']);
                return;
            }

            $datos = $this->service->generarMayorAuxiliar(
                $idEmpresa,
                $codigoCuenta,
                $fechaInicio,
                $fechaFin,
                $idCentroCosto,
                $idProyecto
            );

            echo json_encode(['success' => true, 'data' => $datos['movimientos'], 'saldo_inicial' => $datos['saldo_inicial']]);
        } catch (Exception $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Detalle del documento que originó el asiento (factura, compra, egreso…), para el modal de
     * solo lectura que se abre desde la columna "Documento Ref." del mayor auxiliar. Valida el
     * permiso de lectura de Estados Financieros: no expone nada que el usuario no vea ya.
     */
    public function getDocumentoOrigenAjax(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $this->requireLeer();
            $servicio = new \App\Services\modulos\DocumentoOrigenService();
            $datos = $servicio->getDetalle(
                trim($_GET['modulo'] ?? ''),
                (int) ($_GET['id'] ?? 0),
                $this->empresaReporte() // el del mayor abierto (validado como del mismo RUC)
            );
            echo json_encode(['success' => true, 'data' => $datos]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }
}
