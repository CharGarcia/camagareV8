<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\Services\modulos\AtsService;
use App\Services\modulos\AtsExcelService;
use App\Services\Xml\XmlAtsService;
use App\Services\Xml\AtsValidatorService;
use App\repositories\modulos\AtsRepository;
use App\Services\LogSistemaService;
use App\models\Empresa;

/**
 * Anexo Transaccional Simplificado (ATS).
 * Ruta MVC: modulos/anexo-ats (submodulos_menu.ruta = 'modulos/anexo-ats').
 *
 * Genera el ats.xml del período a partir de compras, liquidaciones de compra
 * y sus retenciones (retencion_compra_cabecera/detalle).
 */
class AnexoAtsController extends BaseModuloController
{
    private AtsService $service;
    private AtsExcelService $excel;

    protected function getRutaModulo(): string
    {
        return 'modulos/anexo-ats';
    }

    public function __construct()
    {
        parent::__construct();
        $this->service = new AtsService(
            new AtsRepository(),
            new XmlAtsService(),
            new LogSistemaService(),
            new AtsValidatorService()
        );
        $this->excel = new AtsExcelService($this->service);
    }

    public function index(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $empresaModel = new Empresa();
        $empresaData  = $empresaModel->getPorId($idEmpresa);

        // El ATS se presenta al mes siguiente: se propone el mes pasado. En enero
        // eso es diciembre del año anterior, por eso el año sale del mismo cálculo.
        $mesPasado = new \DateTimeImmutable('first day of last month');

        $this->viewWithLayout('layouts.main', 'modulos/anexo_ats/index', [
            'titulo'       => 'Anexo Transaccional Simplificado (ATS)',
            'perm'         => $this->getPermisos(),
            'empresa'      => $empresaData,
            'anioActual'   => (int) date('Y'),
            'mesSugerido'  => $mesPasado->format('m'),
            'anioSugerido' => (int) $mesPasado->format('Y'),
            'base'       => BASE_URL,
            'rutaModulo' => $this->getRutaModulo(),
            'fullWidth'  => true,
        ]);
    }

    /** POST: genera el anexo y devuelve enlaces de descarga (JSON). */
    public function generarAjax(): void
    {
        $this->requireLeer();

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        $mes       = trim($_POST['mes'] ?? '');
        $anio      = trim($_POST['anio'] ?? '');
        $semestral = !empty($_POST['semestral']) && in_array((string) $_POST['semestral'], ['1', 'true', 'on'], true);
        // Reportar ventas es opcional: hay contribuyentes que presentan el anexo
        // solo con compras y retenciones. Por defecto se incluyen (comportamiento
        // histórico); el formulario manda '0' cuando el usuario las desactiva.
        $incluirVentas = !isset($_POST['ventas'])
            || in_array((string) $_POST['ventas'], ['1', 'true', 'on'], true);

        if ($mes === '' || $anio === '') {
            $this->json(['ok' => false, 'mensaje' => 'Seleccione mes y año.'], 422);
        }

        // revisar=1: valida el periodo y devuelve los errores sin generar archivos,
        // para corregirlos antes de generar el anexo.
        $soloRevisar = in_array((string) ($_POST['revisar'] ?? ''), ['1', 'true'], true);
        // excluir_ret_anterior=1: el usuario pidió sacar del XML las compras cuya
        // retención es anterior al documento (el DIMM las rechaza) para ingresarlas a mano.
        $excluirRetAnterior = in_array((string) ($_POST['excluir_ret_anterior'] ?? ''), ['1', 'true'], true);

        try {
            $res = $this->service->generar($idEmpresa, $idUsuario, $mes, $anio, $semestral, $incluirVentas, $soloRevisar, $excluirRetAnterior);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'Error al generar el anexo: ' . $e->getMessage()], 500);
        }

        if (empty($res['ok'])) {
            $this->json(['ok' => false, 'mensaje' => $res['mensaje'] ?? 'No se pudo generar el anexo.'], 400);
        }

        if ($soloRevisar) {
            $this->json([
                'ok'             => true,
                'revision'       => true,
                'registros'      => $res['registros'],
                'ambiente'       => ($res['ambiente'] ?? '1') === '2' ? 'Producción' : 'Pruebas',
                'incluye_ventas' => (bool) ($res['incluye_ventas'] ?? true),
                'ventas'         => (int) ($res['ventas'] ?? 0),
                'errores'        => $res['errores'] ?? [],
                'advertencias'   => $res['advertencias'] ?? [],
                'ret_anterior'   => (int) ($res['ret_anterior'] ?? 0),
            ]);
        }

        $ruta    = rtrim(BASE_URL, '/') . '/' . $this->getRutaModulo();
        $urlBase = $ruta . '/descargar?archivo=';
        $urlExcel = $ruta . '/excel?mes=' . urlencode($mes) . '&anio=' . urlencode($anio)
                  . '&semestral=' . ($semestral ? '1' : '0')
                  . '&ventas=' . ($incluirVentas ? '1' : '0')
                  . '&excluir_ret_anterior=' . ($excluirRetAnterior ? '1' : '0');
        $this->json([
            'ok'           => true,
            'registros'    => $res['registros'],
            'ambiente'     => ($res['ambiente'] ?? '1') === '2' ? 'Producción' : 'Pruebas',
            'incluye_ventas' => (bool) ($res['incluye_ventas'] ?? true),
            'ventas'         => (int) ($res['ventas'] ?? 0),
            'xml'          => $res['nombre_xml'],
            'url_xml'      => $urlBase . urlencode($res['nombre_xml']),
            'zip'          => $res['nombre_zip'],
            'url_zip'      => $res['nombre_zip'] ? $urlBase . urlencode($res['nombre_zip']) : null,
            'url_excel'    => $urlExcel,
            'errores'      => $res['errores'] ?? [],
            'advertencias' => $res['advertencias'] ?? [],
            'ret_anterior' => (int) ($res['ret_anterior'] ?? 0),
            'excluidos'    => (int) ($res['excluidos'] ?? 0),
        ]);
    }

    /** GET: genera y descarga el Excel de detalle (?mes=&anio=&semestral=). */
    public function excel(): void
    {
        $this->requireLeer();

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $mes       = trim($_GET['mes'] ?? '');
        $anio      = trim($_GET['anio'] ?? '');
        $semestral = !empty($_GET['semestral']) && in_array((string) $_GET['semestral'], ['1', 'true', 'on'], true);
        $incluirVentas = !isset($_GET['ventas'])
            || in_array((string) $_GET['ventas'], ['1', 'true', 'on'], true);
        $excluirRetAnterior = in_array((string) ($_GET['excluir_ret_anterior'] ?? ''), ['1', 'true'], true);

        if ($mes === '' || $anio === '') {
            http_response_code(422);
            echo 'Seleccione mes y año.';
            exit;
        }

        try {
            $res = $this->excel->generar($idEmpresa, $mes, $anio, $semestral, $idUsuario, $incluirVentas, $excluirRetAnterior);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo 'Error al generar el Excel: ' . $e->getMessage();
            exit;
        }

        if (empty($res['ok']) || empty($res['ruta']) || !is_file($res['ruta'])) {
            http_response_code(400);
            echo $res['mensaje'] ?? 'No se pudo generar el Excel.';
            exit;
        }

        if (!headers_sent()) {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $res['nombre'] . '"');
            header('Content-Length: ' . filesize($res['ruta']));
            header('Cache-Control: max-age=0');
        }
        readfile($res['ruta']);
        exit;
    }

    /** GET: qué se hizo ya con el ATS del periodo (?mes=&anio=): generado, descargado, presentado. */
    public function estadoPeriodoAjax(): void
    {
        $this->requireLeer();
        $mes  = trim((string) ($_GET['mes'] ?? ''));
        $anio = trim((string) ($_GET['anio'] ?? ''));
        if (!preg_match('/^\d{1,2}$/', $mes) || !preg_match('/^\d{4}$/', $anio)) {
            $this->json(['ok' => false, 'mensaje' => 'Periodo inválido.'], 422);
        }
        try {
            $this->json($this->service->estadoPeriodo(
                (int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario'], $mes, $anio
            ));
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo consultar el historial del periodo.'], 500);
        }
    }

    /** POST: marca el periodo como presentado en el SRI. */
    public function marcarPresentadoAjax(): void
    {
        $this->requireCrear();
        try {
            $id = $this->service->marcarPresentado((int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario'], [
                'mes'                => $_POST['mes'] ?? '',
                'anio'               => $_POST['anio'] ?? '',
                'semestral'          => in_array((string) ($_POST['semestral'] ?? ''), ['1', 'true'], true),
                'fecha_presentacion' => $_POST['fecha_presentacion'] ?? '',
                'numero_comprobante' => $_POST['numero_comprobante'] ?? '',
                'observacion'        => $_POST['observacion'] ?? '',
            ]);
            $this->json(['ok' => true, 'id' => $id]);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()], 422);
        }
    }

    /** POST: quita la marca de presentado (eliminación lógica). */
    public function quitarPresentadoAjax(): void
    {
        $this->requireEliminar();
        try {
            $this->service->quitarPresentado((int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario'], (int) ($_POST['id'] ?? 0));
            $this->json(['ok' => true]);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()], 422);
        }
    }

    /** GET: descarga el archivo generado (?archivo=ATmmaaaa.xml|zip). */
    public function descargar(): void
    {
        $this->requireLeer();

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $nombre    = (string) ($_GET['archivo'] ?? '');

        $ruta = $this->service->rutaArchivo($idEmpresa, $nombre);
        if ($ruta === null) {
            http_response_code(404);
            echo 'Archivo no encontrado.';
            exit;
        }

        // Queda en la auditoría: el aviso del periodo dice cuándo se descargó.
        try {
            $this->service->registrarDescarga($idEmpresa, (int) $_SESSION['id_usuario'], $nombre);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
        }

        $esZip = str_ends_with($nombre, '.zip');
        if (!headers_sent()) {
            header('Content-Type: ' . ($esZip ? 'application/zip' : 'application/xml'));
            header('Content-Disposition: attachment; filename="' . $nombre . '"');
            header('Content-Length: ' . filesize($ruta));
            header('Cache-Control: no-store');
        }
        readfile($ruta);
        exit;
    }
}
