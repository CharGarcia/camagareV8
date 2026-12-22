<?php
declare(strict_types=1);

namespace App\controllers\modulos;

use App\Helpers\PersonalizacionDocumento;
use App\Services\modulos\DocumentoPersonalizacionService;
use App\Services\PlantillasPdfService;

class PlantillasPdfController extends BaseModuloController
{
    private PlantillasPdfService $service;
    private const RUTA_MODULO = 'modulos/plantillas-pdf';

    public function __construct()
    {
        parent::__construct();
        $this->service = new PlantillasPdfService();
    }

    protected function getRutaModulo(): string
    {
        return self::RUTA_MODULO;
    }

    // Dispatcher principal — URL siempre /modulos/plantillas-pdf
    public function index(): void
    {
        $sub = trim($_GET['action'] ?? $_POST['action'] ?? '');

        match ($sub) {
            'disenador'           => $this->accionDisenador(),
            'store'               => $this->accionStore(),
            'update'              => $this->accionUpdate(),
            'delete'              => $this->accionDelete(),
            'activar'             => $this->accionActivar(),
            'desactivar'          => $this->accionDesactivar(),
            'guardar-diseno'      => $this->accionGuardarDiseno(),
            'campos-disponibles'  => $this->accionCamposDisponibles(),
            default               => $this->accionLista(),
        };
    }

    // ── Personalizar documentos (/modulos/plantillas-pdf/personalizar-factura, …) ─

    public function personalizarFactura(): void
    {
        $this->pantallaPersonalizar('factura_venta');
    }

    public function personalizarProforma(): void
    {
        $this->pantallaPersonalizar('proforma');
    }

    public function personalizarNotaCredito(): void
    {
        $this->pantallaPersonalizar('nota_credito');
    }

    public function personalizarRecibo(): void
    {
        $this->pantallaPersonalizar('recibo_venta');
    }

    public function personalizarLiquidacion(): void
    {
        $this->pantallaPersonalizar('liquidacion_compra');
    }

    public function personalizarRetencion(): void
    {
        $this->pantallaPersonalizar('retencion_compra');
    }

    public function personalizarGuia(): void
    {
        $this->pantallaPersonalizar('guia_remision');
    }

    private function pantallaPersonalizar(string $tipo): void
    {
        $this->requireLeer();
        $this->viewWithLayout('layouts.main', 'modulos.plantillas_pdf.personalizar_documento', [
            'titulo'     => 'Personalizar ' . mb_strtolower(PersonalizacionDocumento::TIPOS[$tipo]['titulo']),
            'tipo'       => $tipo,
            'config'     => DocumentoPersonalizacionService::vigente($tipo, (int) ($_SESSION['id_empresa'] ?? 0)),
            'disponible' => DocumentoPersonalizacionService::crear()->disponible(),
            'permisos'   => $this->getPermisos(),
        ]);
    }

    /** PDF de ejemplo con el diseño que está en pantalla, sin guardarlo. */
    public function vistaPreviaDocumentoAjax(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        session_write_close();
        try {
            $pdf = DocumentoPersonalizacionService::crear()
                ->vistaPrevia((string) ($_POST['tipo'] ?? ''), $idEmpresa, $this->configuracionRecibida(), !empty($_POST['larga']), !empty($_POST['contado']));
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="Vista_previa.pdf"');
            header('Cache-Control: no-store');
            echo $pdf;
        } catch (\Throwable $e) {
            $this->responderError($e, __FUNCTION__);
        }
        exit;
    }

    public function guardarPersonalizacionAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');
        try {
            $config = DocumentoPersonalizacionService::crear()->guardar(
                (string) ($_POST['tipo'] ?? ''),
                (int) ($_SESSION['id_empresa'] ?? 0),
                (int) ($_SESSION['id_usuario'] ?? 0),
                $this->configuracionRecibida()
            );
            echo json_encode(['ok' => true, 'mensaje' => 'Diseño guardado. Ya se usa en los documentos.', 'config' => $config], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            $this->responderError($e, __FUNCTION__);
        }
        exit;
    }

    public function restablecerPersonalizacionAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');
        try {
            $tipo = (string) ($_POST['tipo'] ?? '');
            DocumentoPersonalizacionService::crear()->restablecer(
                $tipo,
                (int) ($_SESSION['id_empresa'] ?? 0),
                (int) ($_SESSION['id_usuario'] ?? 0)
            );
            echo json_encode(['ok' => true, 'mensaje' => 'El documento volvió al diseño estándar.', 'config' => PersonalizacionDocumento::defecto($tipo)], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            $this->responderError($e, __FUNCTION__);
        }
        exit;
    }

    private function configuracionRecibida(): array
    {
        $config = json_decode((string) ($_POST['configuracion'] ?? ''), true);
        if (!is_array($config)) {
            throw new \InvalidArgumentException('No se recibió el diseño del documento.');
        }
        return $config;
    }

    private function responderError(\Throwable $e, string $accion): void
    {
        \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => $accion]);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }

    private function accionLista(): void
    {
        $this->requireLeer();

        $idEmpresa = (int)($_SESSION['id_empresa'] ?? 0);
        $buscar    = trim($_GET['b'] ?? '');
        $tipo      = trim($_GET['tipo'] ?? '');
        $page      = max(1, (int)($_GET['page'] ?? 1));
        $perPage = $this->porPagina();

        $result     = $this->service->listar($idEmpresa, $buscar, $tipo, $page, $perPage);
        $total      = $result['total'];
        $totalPages = (int)ceil($total / $perPage);

        $this->viewWithLayout('layouts.main', 'modulos.plantillas_pdf.index', [
            'titulo'     => 'Plantillas de Documentos',
            'rows'       => $result['rows'],
            // Con qué diseño sale cada documento personalizable: solo en la primera página.
            'documentos' => $page === 1 ? DocumentoPersonalizacionService::crear()->resumen($idEmpresa, $buscar, $tipo) : [],
            'total'      => $total,
            'page'       => $page,
            'totalPages' => $totalPages,
            'perPage'    => $perPage,
            'from'       => $total > 0 ? (($page - 1) * $perPage) + 1 : 0,
            'to'         => $total > 0 ? min($page * $perPage, $total) : 0,
            'buscar'     => $buscar,
            'tipoFiltro' => $tipo,
            'tiposDoc'      => PlantillasPdfService::getTiposDocumento(),
            'tiposConSeed'  => \App\Services\PlantillasPdfSeedService::tiposConSeed(),
            'bancos'        => (new \App\models\BancoEcuador())->getAll(),
            'permisos'      => $this->getPermisos(),
        ]);
    }

    private function accionDisenador(): void
    {
        $this->requireLeer();

        $id        = (int)($_GET['id'] ?? 0);
        $idEmpresa = (int)($_SESSION['id_empresa'] ?? 0);

        try {
            $plantilla = $this->service->getPorId($id, $idEmpresa);
            $campos    = $this->service->getCamposDisponibles($plantilla['tipo_documento']);

            $this->viewWithLayout('layouts.main', 'modulos.plantillas_pdf.disenador', [
                'titulo'    => 'Diseñador: ' . htmlspecialchars($plantilla['nombre']),
                'plantilla' => $plantilla,
                'campos'    => $campos,
                'tiposDoc'  => PlantillasPdfService::getTiposDocumento(),
                'fullWidth' => true,
            ]);
        } catch (\Throwable $e) {
            $_SESSION['error_msg'] = $e->getMessage();
            $this->redirect(BASE_URL . '/' . self::RUTA_MODULO);
        }
    }

    private function accionStore(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        try {
            $idEmpresa = (int)($_SESSION['id_empresa'] ?? 0);
            $idUsuario = (int)($_SESSION['id_usuario'] ?? 0);
            $tipo      = trim($_POST['tipo_documento'] ?? 'factura_venta');
            $origen    = trim($_POST['origen'] ?? 'original'); // 'original' | 'blanco'

            $data = [
                'id_empresa'     => $idEmpresa,
                'tipo_documento' => $tipo,
                'nombre'         => trim($_POST['nombre'] ?? ''),
                'descripcion'    => trim($_POST['descripcion'] ?? ''),
                'id_banco'       => (int)($_POST['id_banco'] ?? 0) ?: null,
                'origen'         => $origen,
                'created_by'     => $idUsuario,
            ];

            $id = $this->service->crear($data);

            $mensaje = 'Plantilla creada en blanco.';
            if ($origen === 'original') {
                $mensaje = PlantillasPdfService::tieneSeedOriginal($tipo)
                    ? 'Plantilla creada a partir del diseño original del sistema.'
                    : 'Aún no hay un diseño original para este tipo de documento; se creó en blanco.';
            }
            echo json_encode(['ok' => true, 'mensaje' => $mensaje, 'id' => $id]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    private function accionUpdate(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        try {
            $id        = (int)($_POST['id'] ?? 0);
            $idEmpresa = (int)($_SESSION['id_empresa'] ?? 0);
            $idUsuario = (int)($_SESSION['id_usuario'] ?? 0);

            $data = [
                'tipo_documento' => trim($_POST['tipo_documento'] ?? ''),
                'nombre'         => trim($_POST['nombre'] ?? ''),
                'descripcion'    => trim($_POST['descripcion'] ?? ''),
                'id_banco'       => (int)($_POST['id_banco'] ?? 0) ?: null,
                'updated_by'     => $idUsuario,
            ];

            $this->service->actualizar($id, $idEmpresa, $data);
            echo json_encode(['ok' => true, 'mensaje' => 'Plantilla actualizada.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    private function accionDelete(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');

        try {
            $id        = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
            $idEmpresa = (int)($_SESSION['id_empresa'] ?? 0);
            $idUsuario = (int)($_SESSION['id_usuario'] ?? 0);

            $this->service->eliminar($id, $idEmpresa, $idUsuario);
            echo json_encode(['ok' => true, 'mensaje' => 'Plantilla eliminada.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    private function accionActivar(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        try {
            $id        = (int)($_POST['id'] ?? 0);
            $idEmpresa = (int)($_SESSION['id_empresa'] ?? 0);

            $this->service->activar($id, $idEmpresa);
            echo json_encode(['ok' => true, 'mensaje' => 'Plantilla activada correctamente.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    private function accionDesactivar(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        try {
            $id        = (int)($_POST['id'] ?? 0);
            $idEmpresa = (int)($_SESSION['id_empresa'] ?? 0);

            $this->service->desactivar($id, $idEmpresa);
            echo json_encode(['ok' => true, 'mensaje' => 'Plantilla desactivada.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    private function accionGuardarDiseno(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        try {
            $id                = (int)($_POST['id'] ?? 0);
            $idEmpresa         = (int)($_SESSION['id_empresa'] ?? 0);
            $idUsuario         = (int)($_SESSION['id_usuario'] ?? 0);
            $configuracionJson = $_POST['configuracion'] ?? '';

            $this->service->guardarDiseno($id, $idEmpresa, $configuracionJson, $idUsuario);
            echo json_encode(['ok' => true, 'mensaje' => 'Diseño guardado correctamente.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    private function accionCamposDisponibles(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $tipo   = trim($_GET['tipo'] ?? 'factura_venta');
        $campos = $this->service->getCamposDisponibles($tipo);
        echo json_encode(['ok' => true, 'campos' => $campos]);
        exit;
    }
}
