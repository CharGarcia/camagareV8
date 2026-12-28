<?php

namespace App\controllers\modulos;

use App\controllers\modulos\BaseModuloController;
use App\services\modulos\EmpresaService;
use App\models\TipoRegimen;
use App\models\TipoEmpresa;
use App\models\Provincia;
use App\models\Ciudad;
use App\models\TarifaIva;
use App\models\FormaPagoSri;
use App\models\EmpresaDocumento;
use App\Services\DocumentosLegalesService;

class EmpresaController extends BaseModuloController
{
    private $service;
    private const RUTA_MODULO = 'modulos/empresa';

    public function __construct()
    {
        parent::__construct();
        $this->service = new EmpresaService();
    }

    protected function getRutaModulo(): string
    {
        return self::RUTA_MODULO;
    }

    /**
     * Submódulos del menú Inventarios que habilitan la pestaña «Inventario».
     * Bodegas y Unidades de medida no cuentan: son catálogos que también usan
     * Ventas/Compras sin que el usuario trabaje con el inventario.
     */
    private const RUTAS_INVENTARIO = ['modulos/inventario', 'modulos/transferencias-inventario'];

    /** ¿Ve la pestaña «Inventario»? Solo si tiene acceso al módulo de inventarios. */
    private function puedeVerPestanaInventario(): bool
    {
        return \App\Helpers\Permisos::puedeVerAlguna(self::RUTAS_INVENTARIO);
    }

    /**
     * Pestañas de personalización (catálogo App\Helpers\ConfigModulo) que el usuario
     * puede ver: cada una solo si tiene acceso al módulo que personaliza
     * (p. ej. «Consignaciones» → modulos/consignaciones-ventas). Las marcadas con
     * 'requiere_app_movil' (p. ej. «Recorrido de usuarios»), además, solo si algún usuario
     * de la empresa tiene habilitada la app móvil: sin eso la opción no tendría efecto.
     *
     * @return string[] rutas de módulo permitidas
     */
    private ?array $modulosConfigCache = null;

    private function modulosConfigPermitidos(): array
    {
        if ($this->modulosConfigCache !== null) {
            return $this->modulosConfigCache;
        }
        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $hayAppMovil = null;
        $out = [];
        foreach (\App\Helpers\ConfigModulo::CATALOGO as $modulo => $def) {
            if (!\App\Helpers\Permisos::puedeVer($modulo)) {
                continue;
            }
            if (!empty($def['requiere_app_movil'])) {
                $hayAppMovil ??= (new \App\repositories\modulos\EmpresaRepository())->tieneUsuariosAppMovil($idEmpresa);
                if (!$hayAppMovil) {
                    continue;
                }
            }
            $out[] = $modulo;
        }
        return $this->modulosConfigCache = $out;
    }

    public function index(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        
        $regimenes = (new TipoRegimen())->getAll();
        $tiposEmpresa = (new TipoEmpresa())->getAll();
        $provincias = (new Provincia())->getAll();
        $ciudades = (new Ciudad())->getAll();
        $tarifasIva = (new TarifaIva())->getAll();
        $formasPagoSri = (new FormaPagoSri())->getAll('nombre', 'ASC');
        
        $data = $this->service->getData($idEmpresa);

        $secRepo = new \App\repositories\SecuencialRepository();
        $tiposSecuencialAgrupados = $secRepo->getTiposDocumentoAgrupados();
        $tiposSecuencialSoportados = $secRepo->getTiposDocumentoSoportados();
        $tiposSecuencialConflictos = $secRepo->getMapaConflictosCodDoc();
        // Tipos que pueden numerar por fecha de emisión (los internos: los electrónicos
        // quedan fuera). Si la migración del modo todavía no se ejecutó en esta base, la
        // lista viaja vacía y la vista no ofrece la opción.
        $tiposSecuencialModoFecha = $secRepo->soportaModoPeriodo() ? $secRepo->getTiposConModoPeriodo() : [];

        // Documentos legales (acuerdo de datos + contrato de uso) enviados/aceptados
        // y demás documentos cargados manualmente (RUC, licencia, poder, etc.) para
        // que el usuario de la empresa pueda verlos, sin tener que ir a Empresas del Sistema.
        $documentosLegales = (new DocumentosLegalesService())->getEnviosDeEmpresa($idEmpresa);
        $documentosEmpresa = (new EmpresaDocumento())->getPorEmpresa($idEmpresa);

        // Producto con el que se emite la propina voluntaria de las comandas
        // (Facturación). Se elige con un buscador —el catálogo puede tener miles
        // de ítems—, así que aquí solo viaja el ya configurado, para mostrar su
        // nombre; el resto los sirve getServiciosAjax() a medida que se escribe.
        $idProdPropina = (int) ($data['empresa']['id_producto_propina'] ?? 0);
        $productoPropina = $idProdPropina > 0
            ? (new \App\repositories\modulos\ProductoRepository())->getServicioPorId($idProdPropina, $idEmpresa)
            : null;

        $this->viewWithLayout('layouts.main', 'modulos.empresa.index', [
            'tiposSecuencialAgrupados' => $tiposSecuencialAgrupados,
            'tiposSecuencialSoportados' => $tiposSecuencialSoportados,
            'tiposSecuencialConflictos' => $tiposSecuencialConflictos,
            'tiposSecuencialModoFecha' => $tiposSecuencialModoFecha,
            'titulo' => 'Configuración de Empresa',
            'id_empresa' => $idEmpresa,
            'empresa' => $data['empresa'],
            'suscripcion_info' => $data['suscripcion_info'] ?? [],
            'suscripcion_controladora' => $data['suscripcion_controladora'] ?? 0,
            'suscripcion_sin_valores' => $data['suscripcion_sin_valores'] ?? false,
            'suscripcion_varias' => $data['suscripcion_varias'] ?? 0,
            'suscripcion_vigencia' => $data['suscripcion_vigencia'] ?? null,
            'suscripcion_regalia' => $data['suscripcion_regalia'] ?? null,
            'correo' => $data['correo'],
            'portal_comprobantes' => [
                'disponible' => ($portalSvc = new \App\Services\PortalComprobantesService())->disponible(),
                'publicar'   => $portalSvc->publicaEmpresa($idEmpresa),
                'url'        => \App\Services\PortalComprobantesService::urlPortal(),
            ],
            'firmas' => $data['firmas'],
            'puntos' => $data['puntos'],
            'establecimientos' => $data['establecimientos'],
            'tarifasIva' => $tarifasIva,
            'iva_casilleros' => $data['iva_casilleros'],
            'ices' => $data['ices'] ?? [],
            'retenciones_sri_iva' => $data['retenciones_sri_iva'] ?? [],
            'retenciones_casilleros' => $data['retenciones_casilleros'] ?? [],
            'regimenes' => $regimenes,
            'tiposEmpresa' => $tiposEmpresa,
            'provincias' => $provincias,
            'ciudades' => $ciudades,
            'formasPagoSri' => $formasPagoSri,
            'usuarios_empresa' => $data['usuarios_empresa'] ?? [],
            'cupo_empleados' => $data['cupo_empleados'] ?? null,
            'documentosLegales' => $documentosLegales,
            'documentosEmpresa' => $documentosEmpresa,
            'productoPropina' => $productoPropina,
            // Personalización por módulo (una pestaña por módulo del catálogo
            // App\Helpers\ConfigModulo, p. ej. «Consignaciones»).
            // Cada pestaña solo si el usuario tiene acceso al módulo que personaliza.
            'configModulos' => array_intersect_key(
                \App\Services\modulos\ConfigModuloService::crear()->datosPantalla($idEmpresa),
                array_flip($this->modulosConfigPermitidos())
            ),
            // Pestaña «Inventario»: solo con acceso al módulo de inventarios.
            'verPestanaInventario' => $this->puedeVerPestanaInventario(),
            'rutaModulo' => self::RUTA_MODULO,
            'fullWidth' => true
        ]);
    }

    public function save(): void
    {
        ob_start();
        header('Content-Type: application/json');
        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $section = $_POST['section'] ?? '';

        if ($idEmpresa <= 0) {
            echo json_encode(['ok' => false, 'error' => 'No hay una empresa seleccionada en la sesión.']);
            exit;
        }

        try {
            switch ($section) {
                case 'general':
                    $this->requireActualizar();
                    $res = $this->service->saveGeneral($idEmpresa, $_POST);
                    echo json_encode(['ok' => $res]);
                    break;
                case 'emisor':
                    $this->requireActualizar();
                    $res = $this->service->saveEmisor($idEmpresa, $_POST);
                    echo json_encode(['ok' => $res]);
                    break;
                case 'correo':
                    $this->requireActualizar();
                    $res = $this->service->saveCorreo($idEmpresa, $_POST);
                    if ($res && isset($_POST['publicar_portal_comprobantes'])) {
                        (new \App\Services\PortalComprobantesService())->guardarPublicacionEmpresa(
                            $idEmpresa, $_POST['publicar_portal_comprobantes'] === '1', (int) $_SESSION['id_usuario']
                        );
                    }
                    echo json_encode(['ok' => $res]);
                    break;
                case 'firma':
                    $this->requireActualizar();
                    $file = $_FILES['archivo_p12'] ?? null;
                    $pass = $_POST['password_firma'] ?? '';
                    $forzar = !empty($_POST['forzar']);
                    echo json_encode($this->service->uploadFirma($idEmpresa, $file, $pass, $forzar));
                    break;
                case 'punto':
                    $this->requireActualizar();
                    echo json_encode($this->service->savePunto($idEmpresa, $_POST, $_FILES));
                    break;
                case 'establecimiento':
                    $this->requireActualizar();
                    echo json_encode($this->service->saveEstablecimiento($idEmpresa, $_POST, $_FILES));
                    break;
                case 'matriz':
                    $this->requireActualizar();
                    $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
                    $forzar = !empty($_POST['forzar']);
                    echo json_encode($this->service->marcarEstablecimientoMatriz($idEmpresa, $idUsuario, $forzar));
                    break;
                case 'secuenciales':
                    $this->requireActualizar();
                    $idPunto = (int) ($_POST['id_punto_emision'] ?? 0);
                    $secuenciales = $_POST['secuenciales'] ?? [];
                    $res = $this->service->saveSecuenciales($idPunto, $secuenciales, $idEmpresa);
                    echo json_encode(['ok' => $res]);
                    break;
                case 'decimales':
                    $this->requireActualizar();
                    $res = $this->service->saveDecimales($idEmpresa, $_POST);
                    echo json_encode(['ok' => $res]);
                    break;
                case 'iva':
                    $this->requireActualizar();
                    $res = $this->service->saveIva($idEmpresa, $_POST);
                    echo json_encode(['ok' => $res]);
                    break;
                case 'facturacion_config':
                    $this->requireActualizar();
                    $res = $this->service->saveFacturacionConfig($idEmpresa, $_POST);
                    echo json_encode(['ok' => $res]);
                    break;
                case 'inventario_config':
                    $this->requireActualizar();
                    if (!$this->puedeVerPestanaInventario()) {
                        throw new \Exception('No tiene acceso al módulo de inventarios.');
                    }
                    $res = $this->service->saveInventarioConfig($idEmpresa, $_POST);
                    echo json_encode(['ok' => $res]);
                    break;
                case 'config_modulo':
                    // Personalización de un módulo (catálogo App\Helpers\ConfigModulo).
                    // Llega como JSON en `config`: {modulo, valores: {clave: valor},
                    // clientes: {clave: {id_cliente: valor}}}.
                    $this->requireActualizar();
                    $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
                    $cfg = json_decode((string) ($_POST['config'] ?? ''), true);
                    if (!is_array($cfg)) {
                        throw new \Exception('Datos de configuración no válidos.');
                    }
                    if (!in_array((string) ($cfg['modulo'] ?? ''), $this->modulosConfigPermitidos(), true)) {
                        throw new \Exception('No tiene acceso al módulo que intenta personalizar.');
                    }
                    \App\Services\modulos\ConfigModuloService::crear()->guardar(
                        $idEmpresa,
                        $idUsuario,
                        (string) ($cfg['modulo'] ?? ''),
                        is_array($cfg['valores'] ?? null) ? $cfg['valores'] : [],
                        is_array($cfg['clientes'] ?? null) ? $cfg['clientes'] : []
                    );
                    echo json_encode(['ok' => true]);
                    break;
                case 'enviar_documentos_legales':
                    // Se puede (re)enviar mientras no estén ACEPTADOS: sin enviar aún, o
                    // enviados pero pendientes de aceptación (para insistir/reenviar el
                    // enlace). Una vez aceptados, reenviar sigue siendo exclusivo del
                    // superadministrador desde Empresas del sistema.
                    $this->requireActualizar();
                    $ultimoEnvio = (new DocumentosLegalesService())->getEnviosDeEmpresa($idEmpresa)[0] ?? null;
                    if ($ultimoEnvio && ($ultimoEnvio['estado'] ?? '') === 'aceptado') {
                        echo json_encode(['ok' => false, 'error' => 'Los documentos legales ya fueron aceptados por esta empresa.']);
                        break;
                    }
                    $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
                    $res = (new DocumentosLegalesService())->enviarAEmpresa($idEmpresa, $idUsuario);
                    echo json_encode(['ok' => true, 'msg' => 'Documentos legales enviados a ' . $res['correo'] . '.']);
                    break;
                default:
                    throw new \Exception('Sección no válida');
            }
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }

        $output = ob_get_clean();
        echo $output;
        exit;
    }

    public function testCorreo(): void
    {
        header('Content-Type: application/json');
        try {
            $this->requireActualizar();
            $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
            if ($idEmpresa <= 0) {
                echo json_encode(['ok' => false, 'error' => 'No hay una empresa seleccionada en la sesión.']);
                exit;
            }

            $destino = trim($_POST['destino'] ?? '');
            if ($destino === '' || !filter_var($destino, FILTER_VALIDATE_EMAIL)) {
                echo json_encode(['ok' => false, 'error' => 'Ingrese un correo de destino válido.']);
                exit;
            }

            // Soltar el candado de la sesión antes de esperar al servidor SMTP: si el host,
            // puerto o clave están mal, la conexión puede tardar en fallar y, con la sesión
            // bloqueada, todas las demás peticiones del usuario quedan en fila (el sistema
            // parece "colgado").
            session_write_close();

            $res = $this->service->testCorreo($idEmpresa, $_POST, $destino);
            echo json_encode($res);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function deletePunto(): void
    {
        header('Content-Type: application/json');
        $this->requireEliminar();
        $id = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);

        try {
            $res = $this->service->deletePunto($id, $idEmpresa);
            echo json_encode(['ok' => $res]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Servicios que coinciden con lo escrito, para el buscador del producto de
     * propina (Facturación). Solo no inventariables: una propina no mueve stock.
     */
    public function getServiciosAjax(): void
    {
        header('Content-Type: application/json');
        try {
            $this->requireLeer();
            $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
            $buscar = trim((string) ($_GET['q'] ?? ''));
            $rows = (new \App\repositories\modulos\ProductoRepository())->getServicios($idEmpresa, $buscar);
            echo json_encode(['ok' => true, 'data' => $rows]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'data' => [], 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Clientes que coinciden con lo escrito, para elegir a qué clientes se aplica
     * una opción personalizada «solo los clientes seleccionados».
     */
    public function getClientesConfigAjax(): void
    {
        header('Content-Type: application/json');
        try {
            $this->requireLeer();
            if (empty($this->modulosConfigPermitidos())) {
                throw new \Exception('No tiene acceso a los módulos personalizables.');
            }
            $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
            $buscar = trim((string) ($_GET['q'] ?? ''));
            // Una petición por tecla: suelta el candado de la sesión.
            session_write_close();
            $rows = \App\Services\modulos\ConfigModuloService::crear()->buscarClientes($idEmpresa, $buscar);
            echo json_encode(['ok' => true, 'data' => $rows]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'data' => [], 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function deleteEstablecimiento(): void
    {
        header('Content-Type: application/json');
        $this->requireEliminar();
        $id = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);

        try {
            $res = $this->service->deleteEstablecimiento($id, $idEmpresa);
            echo json_encode(['ok' => $res]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    public function saveIce(): void
    {
        header('Content-Type: application/json');
        try {
            $this->requireActualizar();
            $idEmpresa = (int)($_SESSION['id_empresa'] ?? 0);
            $res = $this->service->saveIce($idEmpresa, $_POST);
            echo json_encode(['ok' => $res]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function deleteIce(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');
        
        $id = (int)($_POST['id'] ?? 0);
        $idEmpresa = (int)($_SESSION['id_empresa'] ?? 0);
        $res = $this->service->deleteIce($id, $idEmpresa);
        echo json_encode(['ok' => $res]);
        exit;
    }

    public function deleteSecuencial(): void
    {
        header('Content-Type: application/json');
        $this->requireEliminar();
        $id = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);

        try {
            $res = $this->service->deleteSecuencial($id, $idEmpresa);
            echo json_encode(['ok' => $res]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function getSecuenciales(): void
    {
        header('Content-Type: application/json');
        try {
            $this->requireLeer();
            $idPunto = (int)($_GET['id_punto'] ?? 0);
            $idEmpresa = (int)($_SESSION['id_empresa'] ?? 0);
            $data = $this->service->getSecuencialesByPunto($idPunto, $idEmpresa);

            // Tipos de "un único punto por empresa" (ej. Facturas de reembolso) que ya
            // están configurados en OTRO punto: el selector "Agregar Tipo Documento" de
            // este punto no debe ofrecerlos.
            $secRepo = new \App\repositories\SecuencialRepository();
            $tiposBloqueados = [];
            foreach ($secRepo->getTiposPuntoUnico() as $tipo) {
                if ($secRepo->getPuntoConTipoUnico($tipo, $idEmpresa, $idPunto) !== null) {
                    $tiposBloqueados[] = $tipo;
                }
            }

            echo json_encode(['ok' => true, 'data' => $data, 'tipos_bloqueados' => $tiposBloqueados]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * PDF de secuenciales faltantes (pestaña Puntos de Emisión y Secuenciales).
     * GET id_punto: el punto elegido; 0 = todos los puntos de la empresa.
     * Solo documentos de producción (regla de reportes). La lógica vive en
     * SecuencialService::reporteFaltantes().
     */
    public function pdfSecuencialesFaltantes(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $idPunto   = (int) ($_GET['id_punto'] ?? 0);

        try {
            $data = (new \App\Services\SecuencialService())->reporteFaltantes($idEmpresa, $idPunto > 0 ? $idPunto : null);
            $empresa = (new \App\models\Empresa())->getPorId($idEmpresa) ?: [];
            $nombreEmpresa = (string) ($empresa['nombre'] ?? $empresa['nombre_comercial'] ?? '');
            $ruc = (string) ($empresa['ruc'] ?? '');
            $h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
            $num = static fn($v) => number_format((int) $v, 0, ',', '.');

            // Columnas del detalle (los % se repiten en cada td: Html2Pdf los exige).
            $w = ['desde' => '10%', 'hasta' => '10%', 'cant' => '6%', 'motivo' => '23%', 'doc' => '25%', 'por' => '13%', 'fecha' => '13%'];
            // Resumen
            $ws = ['serie' => '9%', 'tipo' => '22%', 'inicial' => '8%', 'ultimo' => '11%', 'falt' => '10%', 'pend' => '10%', 'elim' => '9%', 'ret' => '9%', 'prox' => '12%'];
            $colores = ['eliminado' => '#b45309', 'no_autorizado' => '#b45309', 'retenido_sri' => '#b91c1c', 'sin_rastro' => '#475569'];

            $nivelOb = ob_get_level();
            ob_start();
?>
            <style>
                table { width: 100%; border-collapse: collapse; font-family: Arial, sans-serif; font-size: 7.5pt; }
                th { background: #f2f2f2; border: 1px solid #ccc; padding: 3px; text-align: left; }
                td { border: 1px solid #ccc; padding: 3px; vertical-align: top; }
                .r { text-align: right; }
                .c { text-align: center; }
                tr.grp td { background: #e8eef7; font-weight: bold; font-size: 8pt; }
                tr.sep td { border: none; font-size: 5pt; }
                h1 { margin: 0; font-size: 13pt; color: #333; }
                h2 { margin: 2px 0 0 0; color: #555; font-size: 10pt; }
                .nota { font-size: 7.5pt; color: #555; }
            </style>
            <page backtop="8mm" backbottom="12mm" backleft="3mm" backright="3mm" footer="page">
                <table style="border: none;">
                    <tr>
                        <td style="width: 100%; border: none; text-align: center;">
                            <h1><?= $h($nombreEmpresa) ?></h1>
                            <span class="nota">RUC <?= $h($ruc) ?></span>
                            <h2>Secuenciales faltantes</h2>
                            <span class="nota">Generado el <?= date('d-m-Y H:i:s') ?> · Solo documentos de producción · <?= $data['un_punto'] ? 'Punto de emisión seleccionado' : 'Todos los puntos de emisión' ?></span>
                        </td>
                    </tr>
                </table>
                <br>
                <span class="nota">
                    Se listan los números que faltan entre el secuencial inicial configurado y el último usado.
                    «Se vuelve a usar»: el sistema asignará ese número al próximo documento (primero el menor).
                    «El SRI ya lo tiene»: el documento eliminado ya fue recibido o autorizado por el SRI y ese número no se reutiliza.
                    «Sin documento registrado»: no hay ningún documento con ese número (datos migrados, número escrito a mano o cambio del secuencial inicial).
                    <?php if ($data['ambiente_empresa'] !== \App\Helpers\AmbienteReporte::PRODUCCION): ?>
                        <br><b>La empresa está en ambiente de PRUEBAS:</b> la columna «Próximo» corresponde a producción, no al número que asignará ahora.
                    <?php endif; ?>
                </span>
                <br><br>

                <?php if (empty($data['series'])): ?>
                    <p>No hay documentos de producción en <?= $data['un_punto'] ? 'este punto de emisión' : 'los puntos de emisión de la empresa' ?>.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th style="width: <?= $ws['serie'] ?>">Serie</th>
                                <th style="width: <?= $ws['tipo'] ?>">Tipo de documento</th>
                                <th style="width: <?= $ws['inicial'] ?>" class="r">Inicial</th>
                                <th style="width: <?= $ws['ultimo'] ?>" class="r">Último usado</th>
                                <th style="width: <?= $ws['falt'] ?>" class="r">Faltantes</th>
                                <th style="width: <?= $ws['pend'] ?>" class="r">Por usar</th>
                                <th style="width: <?= $ws['elim'] ?>" class="r">Eliminados</th>
                                <th style="width: <?= $ws['ret'] ?>" class="r">Ret. SRI</th>
                                <th style="width: <?= $ws['prox'] ?>" class="r">Próximo</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data['series'] as $s): ?>
                                <tr>
                                    <td style="width: <?= $ws['serie'] ?>"><?= $h($s['serie']) ?></td>
                                    <td style="width: <?= $ws['tipo'] ?>"><?= $h($s['tipo']) ?><?= $s['modo'] !== 'Consecutivo' ? ' (' . $h($s['modo']) . ')' : '' ?></td>
                                    <td style="width: <?= $ws['inicial'] ?>" class="r"><?= $num($s['inicial']) ?></td>
                                    <td style="width: <?= $ws['ultimo'] ?>" class="r"><?= $h($s['ultimo']) ?></td>
                                    <td style="width: <?= $ws['falt'] ?>" class="r"><?= $num($s['faltantes']) ?></td>
                                    <td style="width: <?= $ws['pend'] ?>" class="r"><?= $num($s['pendientes']) ?></td>
                                    <td style="width: <?= $ws['elim'] ?>" class="r"><?= $num($s['eliminados']) ?></td>
                                    <td style="width: <?= $ws['ret'] ?>" class="r"><?= $num($s['retenidos']) ?></td>
                                    <td style="width: <?= $ws['prox'] ?>" class="r"><?= $h($s['proximo']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <br>

                    <table>
                        <thead>
                            <tr>
                                <th style="width: <?= $w['desde'] ?>">Desde</th>
                                <th style="width: <?= $w['hasta'] ?>">Hasta</th>
                                <th style="width: <?= $w['cant'] ?>" class="r">Cant.</th>
                                <th style="width: <?= $w['motivo'] ?>">Motivo</th>
                                <th style="width: <?= $w['doc'] ?>">Documento eliminado</th>
                                <th style="width: <?= $w['por'] ?>">Eliminado por</th>
                                <th style="width: <?= $w['fecha'] ?>">Fecha eliminación</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data['series'] as $s): ?>
                                <tr class="grp">
                                    <td colspan="7"><?= $h($s['serie']) ?> · <?= $h($s['tipo']) ?> · <?= $h($s['punto']) ?> · Faltantes: <?= $num($s['faltantes']) ?> · Próximo: <?= $h($s['proximo']) ?></td>
                                </tr>
                                <?php if (empty($s['filas'])): ?>
                                    <tr><td colspan="7">Sin números faltantes.</td></tr>
                                <?php endif; ?>
                                <?php foreach ($s['filas'] as $f): ?>
                                    <tr>
                                        <td style="width: <?= $w['desde'] ?>"><?= $h($f['desde']) ?></td>
                                        <td style="width: <?= $w['hasta'] ?>"><?= $h($f['hasta']) ?></td>
                                        <td style="width: <?= $w['cant'] ?>" class="r"><?= $f['cantidad'] > 0 ? $num($f['cantidad']) : '' ?></td>
                                        <td style="width: <?= $w['motivo'] ?>; color: <?= $colores[$f['clase']] ?? '#333' ?>"><?= $h($f['motivo']) ?></td>
                                        <td style="width: <?= $w['doc'] ?>"><?= $h($f['documento']) ?><?= $f['creado_por'] !== '' ? '<br><span class="nota">Creado por ' . $h($f['creado_por']) . '</span>' : '' ?></td>
                                        <td style="width: <?= $w['por'] ?>"><?= $h($f['eliminado_por']) ?></td>
                                        <td style="width: <?= $w['fecha'] ?>"><?= $h($f['fecha_eliminacion']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if ($s['truncado']): ?>
                                    <tr><td colspan="7"><b>Listado cortado:</b> esta serie tiene más faltantes de los que caben en el PDF.</td></tr>
                                <?php endif; ?>
                                <tr class="sep"><td colspan="7">&nbsp;</td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </page>
<?php
            $content = ob_get_clean();

            $pdf = new \Spipu\Html2Pdf\Html2Pdf('L', 'A4', 'es');
            $pdf->writeHTML($content);
            $pdf->output('Secuenciales_faltantes_' . date('Ymd_His') . '.pdf', 'D');
            exit;
        } catch (\Throwable $e) {
            while (isset($nivelOb) && ob_get_level() > $nivelOb) {
                ob_end_clean();
            }
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => $e instanceof \InvalidArgumentException ? $e->getMessage() : 'No se pudo generar el PDF de secuenciales faltantes.']);
            exit;
        }
    }

    public function descargarFirma(): void
    {
        $this->requireLeer();
        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);

        if ($id <= 0) {
            http_response_code(400);
            echo 'ID de firma inválido.';
            exit;
        }

        $repo  = new \App\repositories\modulos\EmpresaRepository();
        $firma = $repo->getFirmaById($id);

        if (!$firma || (int)$firma['id_empresa'] !== $idEmpresa) {
            http_response_code(404);
            echo 'Firma no encontrada o sin acceso.';
            exit;
        }

        $ruta = $firma['archivo_ruta'] ?? '';
        if (!$ruta || !file_exists($ruta)) {
            http_response_code(404);
            echo 'Archivo de firma no encontrado en el servidor.';
            exit;
        }

        $nombre = $firma['archivo_nombre'] ?? 'firma.p12';
        header('Content-Type: application/x-pkcs12');
        header('Content-Disposition: attachment; filename="' . basename($nombre) . '"');
        header('Content-Length: ' . filesize($ruta));
        header('Cache-Control: no-cache, must-revalidate');
        readfile($ruta);
        exit;
    }

    public function cargarPredefinidos104(): void
    {
        header('Content-Type: application/json');
        try {
            $this->requireActualizar();
            $idEmpresa = (int)($_SESSION['id_empresa'] ?? 0);
            if ($idEmpresa <= 0) {
                echo json_encode(['ok' => false, 'error' => 'No hay empresa seleccionada.']);
                exit;
            }
            $res = $this->service->cargarCasilleros104Default($idEmpresa);
            echo json_encode(['ok' => $res]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }
}
