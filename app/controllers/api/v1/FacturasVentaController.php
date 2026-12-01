<?php
/**
 * Controlador API v1: Facturas de Venta.
 * Adaptador HTTP→JSON: reutiliza FacturaVentaService/FacturaVentaRules/
 * FacturaVentaRepository tal cual los usa la web, sin duplicar lógica.
 *
 * Alcance deliberado (decidido con el usuario, no un descuido):
 * - Cada línea viene SIEMPRE de un producto del catálogo (nunca "ítem libre"),
 *   sin lotes/caducidad/NUP/ICE — mismo alcance "básico" ya decidido para el
 *   módulo Productos en la app. Si el establecimiento exige esos datos
 *   (obligatorio_lotes/caducidad/nup), la creación/edición falla con el mismo
 *   mensaje de validación que usa la web (FacturaVentaRules no se relaja).
 * - Un solo pago por factura, con la forma de pago SRI que el usuario elige
 *   (la app precarga el default de "Configuración de Facturación" del
 *   establecimiento — id_forma_pago_sri_def —, igual que hace el JS de la web,
 *   ya que ese default tampoco lo aplica el backend allá).
 * - Solo se puede EDITAR una factura mientras está en 'borrador' (mismo candado
 *   que impone FacturaVentaService::actualizar() para la web) y la edición NO
 *   permite cambiar establecimiento/punto de emisión/secuencial — eso se fija
 *   al crear y viaja tal cual desde la cabecera ya guardada.
 * - El envío al SRI reutiliza SriEnvioService::enviarFacturaVenta() tal cual
 *   (firma XAdES-BES + polling de autorización, que puede bloquear la petición
 *   HTTP hasta ~18s con sleep() en el peor caso). El cliente móvil debe usar un
 *   timeout generoso para esta llamada específica y avisar al usuario que no
 *   cierre la app ni pierda señal durante la espera.
 * - "Cobrar" (registrar un ingreso contra la factura) reutiliza el mismo
 *   IngresoService::crear() que usa el "cobro rápido" de la web (mismo payload,
 *   ver FacturaVentaController::registrarCobroRapidoAjax en el módulo web) —
 *   pero a propósito es MÁS estricto que la web: solo se habilita si la factura
 *   ya está 'autorizado' por el SRI (la web permite cobrar en efectivo/
 *   transferencia incluso en borrador; para móvil eso es un riesgo — no cobrar
 *   contra un documento que el SRI podría todavía rechazar). El punto de
 *   emisión de Ingresos se resuelve automáticamente (el primero activo del
 *   mismo establecimiento de la factura) — no se le pide al usuario elegirlo,
 *   es un detalle técnico irrelevante para un cobro rápido desde el celular.
 */

declare(strict_types=1);

namespace App\controllers\api\v1;

use App\controllers\api\ApiBaseController;
use App\core\Database;
use App\Helpers\Booleano;
use App\models\Empresa;
use App\models\FormaPagoSri;
use App\models\SriEnvioLog;
use App\models\Vendedor;
use App\repositories\modulos\BodegaRepository;
use App\repositories\modulos\EmpresaRepository;
use App\repositories\modulos\FacturaVentaRepository;
use App\repositories\modulos\IngresoRepository;
use App\Rules\modulos\FacturaVentaRules;
use App\Rules\modulos\IngresoRules;
use App\Services\LogSistemaService;
use App\Services\modulos\FacturaVentaService;
use App\Services\modulos\IngresoService;
use App\Services\SecuencialService;
use App\Services\Sri\SriEnvioService;
use PDO;
use Throwable;

class FacturasVentaController extends ApiBaseController
{
    private const TIPO_DOCUMENTO = 'Facturas de venta';
    private const CODIGO_IMPUESTO_IVA = '2';

    private FacturaVentaService $service;
    private FacturaVentaRepository $repository;

    public function __construct()
    {
        parent::__construct();
        $this->repository = new FacturaVentaRepository();
        $this->service = new FacturaVentaService($this->repository, new FacturaVentaRules(), new LogSistemaService());
    }

    protected function getRutaModulo(): string
    {
        return 'modulos/factura-venta';
    }

    /**
     * GET /api/v1/facturas-venta/listar?buscar=&page=
     */
    public function listar(): void
    {
        $this->requireLeer();

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar = trim($_GET['buscar'] ?? '');
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = min(50, max(1, (int) ($_GET['per_page'] ?? 20)));

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null;

        $result = $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, 'fecha_emision', 'DESC', $idUsuarioFiltro);
        $total = $result['total'];
        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;

        // getListado() ya trae total_cobrado/total_nc/total_retencion por fila
        // (las usa para el badge de estado de pago) — solo falta el saldo en sí.
        $rows = $result['rows'];
        foreach ($rows as &$r) {
            $saldo = (float) $r['importe_total']
                - (float) ($r['total_cobrado'] ?? 0)
                - (float) ($r['total_nc'] ?? 0)
                - (float) ($r['total_retencion'] ?? 0);
            $r['saldo_pendiente'] = max(0.0, round($saldo, 2));
        }
        unset($r);

        $this->jsonOk($rows, [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => $totalPages,
        ]);
    }

    /**
     * GET /api/v1/facturas-venta/obtener?id=123
     */
    public function obtener(): void
    {
        $this->requireLeer();

        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            $this->jsonError('ID_REQUERIDO', 'Falta id.', 422);
        }

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $factura = $this->repository->getPorId($id);
        if (!$factura || (int) ($factura['id_empresa'] ?? 0) !== $idEmpresa) {
            $this->jsonError('NO_ENCONTRADO', 'Factura no encontrada.', 404);
        }

        $detalles = $this->repository->getDetalles($id);
        foreach ($detalles as &$d) {
            $d['impuestos'] = $this->repository->getImpuestosDetalle((int) $d['id']);
        }
        unset($d);

        $this->jsonOk([
            'cabecera' => $factura,
            'detalles' => $detalles,
            'pagos' => $this->repository->getPagos($id),
            // Desglose de subtotales/IVA por tarifa (mismo agrupado que la web muestra
            // en "Subtotal {tarifa}" / "(+) IVA {tarifa}%"), listo para pintar tal cual.
            'totales_iva' => $this->agruparTotalesPorTarifa($detalles),
            // Para decidir si mostrar "Cobrar" y precargar el monto. Igual que el
            // saldo que ya muestra la pestaña "Pagos" de la web (importe - cobros -
            // retenciones - notas de crédito), no solo importe - cobros.
            'saldo_pendiente' => $this->calcularSaldoPendiente($id, $idEmpresa, $factura)['saldo_pendiente'],
        ]);
    }

    /**
     * Agrupa por codigo_porcentaje (el código SRI de la tarifa: '0'=0%, '2'=12%,
     * '3'=14%, '4'=15%, '5'=Exento, '6'=No objeto...) en vez de por id_tarifa_iva:
     * ventas_detalle no tiene esa columna en este esquema, así que codigo_porcentaje
     * (persistido siempre en ventas_detalle_impuestos) es la única referencia
     * confiable para reconstruir el desglose de una factura ya guardada.
     *
     * @return array<int,array{codigo_porcentaje:string,nombre_tarifa_iva:string,porcentaje:float,base:float,iva:float}>
     */
    private function agruparTotalesPorTarifa(array $detalles): array
    {
        $codigos = [];
        foreach ($detalles as $d) {
            foreach (($d['impuestos'] ?? []) as $imp) {
                $codigos[(string) $imp['codigo_porcentaje']] = true;
            }
        }

        $nombres = [];
        if (!empty($codigos)) {
            $db = Database::getConnection();
            $placeholders = implode(',', array_fill(0, count($codigos), '?'));
            $st = $db->prepare("SELECT codigo, tarifa, status FROM tarifa_iva WHERE codigo IN ({$placeholders})");
            $st->execute(array_keys($codigos));
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                // Si hay varias tarifas con el mismo código (histórico), preferir la activa.
                if (!isset($nombres[$row['codigo']]) || (int) $row['status'] === 1) {
                    $nombres[$row['codigo']] = $row['tarifa'];
                }
            }
        }

        $grupos = [];
        foreach ($detalles as $d) {
            foreach (($d['impuestos'] ?? []) as $imp) {
                $codigo = (string) $imp['codigo_porcentaje'];
                $pct = (float) $imp['tarifa'];

                if (!isset($grupos[$codigo])) {
                    $grupos[$codigo] = [
                        'codigo_porcentaje' => $codigo,
                        'nombre_tarifa_iva' => $nombres[$codigo] ?? "{$pct}%",
                        'porcentaje' => $pct,
                        'base' => 0.0,
                        'iva' => 0.0,
                    ];
                }

                $grupos[$codigo]['base'] += (float) ($imp['base_imponible'] ?? 0);
                $grupos[$codigo]['iva'] += (float) ($imp['valor'] ?? 0);
            }
        }

        foreach ($grupos as &$g) {
            $g['base'] = round($g['base'], 2);
            $g['iva'] = round($g['iva'], 2);
        }
        unset($g);

        return array_values($grupos);
    }

    /**
     * GET /api/v1/facturas-venta/series
     * Igual que Pedidos: establecimientos con sus puntos de emisión, más los datos
     * de "Configuración de Facturación" que necesita el formulario móvil (forma de
     * pago por defecto, límite de consumidor final), más la serie favorita del
     * usuario (la misma estrellita de la web — PreferenciasHelper::renderEstrellaFavorito
     * guarda el 'id_punto_emision' favorito bajo el módulo 'modulos/factura-venta';
     * no existe un favorito de establecimiento separado, se deriva del punto).
     */
    public function series(): void
    {
        $this->requireLeer();

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $empresaModel = new Empresa();
        $estRepo = new EmpresaRepository();
        $establecimientos = $empresaModel->getEstablecimientos($idEmpresa);

        $secRepo = new \App\repositories\SecuencialRepository();
        $resultado = [];
        foreach ($establecimientos as $est) {
            $idEst = (int) $est['id'];
            $puntos = [];
            foreach ($empresaModel->getPuntosEmision($idEst) as $p) {
                $secConfig = $secRepo->getConfigSecuencial((int) $p['id'], 'Facturas de venta');
                if (empty($secConfig['id'])) {
                    continue;
                }
                $puntos[] = $p;
            }
            $config = $estRepo->getEstablecimientoConfig($idEst) ?? [];

            $resultado[] = [
                'id_establecimiento' => $idEst,
                'establecimiento' => $est['codigo'],
                'direccion' => $est['direccion'] ?? '',
                'id_forma_pago_sri_def' => isset($config['id_forma_pago_sri_def']) ? (int) $config['id_forma_pago_sri_def'] : null,
                'valor_limite_consumidor_final' => isset($config['valor_limite_consumidor_final']) ? (float) $config['valor_limite_consumidor_final'] : 50.0,
                'editar_precio_factura' => Booleano::es($config['editar_precio_factura'] ?? true),
                'editar_descuento_factura' => Booleano::es($config['editar_descuento_factura'] ?? true),
                'decimales_precio' => (int) ($config['decimales_precio'] ?? 2),
                'decimales_cantidad' => (int) ($config['decimales_cantidad'] ?? 2),
                // Modo del IVA por punto de emisión (§9): la app calcula su vista previa igual
                // que el servidor (al subtotal o línea por línea).
                'puntos_emision' => array_map(static function (array $p) use ($idEmpresa, $config): array {
                    return [
                        'id_punto_emision' => (int) $p['id'],
                        'punto_emision' => $p['codigo_punto'],
                        'calculo_iva' => \App\Helpers\IvaSubtotal::modoPunto((int) $p['id'], $idEmpresa, $config),
                    ];
                }, $puntos),
            ];
        }

        $idPuntoFavorito = null;
        try {
            $prefService = new \App\Services\UsuarioPreferenciaService(new \App\repositories\UsuarioPreferenciaRepository());
            $prefs = $prefService->obtenerPreferencias($idUsuario, $idEmpresa, $this->getRutaModulo());
            $idPuntoFavorito = isset($prefs['id_punto_emision']) ? (int) $prefs['id_punto_emision'] : null;
        } catch (Throwable $e) {
            // Sin favorito configurado o error leyéndolo: el cliente cae al primero disponible.
        }

        $this->jsonOk([
            'establecimientos' => $resultado,
            'id_punto_emision_favorito' => $idPuntoFavorito,
        ]);
    }

    /**
     * GET /api/v1/facturas-venta/secuencial?id_punto_emision=123
     */
    public function secuencial(): void
    {
        $this->requireLeer();

        $idPuntoEmision = (int) ($_GET['id_punto_emision'] ?? 0);
        if ($idPuntoEmision <= 0) {
            $this->jsonError('ID_PUNTO_EMISION_REQUERIDO', 'Falta id_punto_emision.', 422);
        }

        $res = (new SecuencialService())->obtenerSiguienteSecuencial($idPuntoEmision, self::TIPO_DOCUMENTO);
        $this->jsonOk($res);
    }

    /**
     * GET /api/v1/facturas-venta/catalogos
     */
    public function catalogos(): void
    {
        $this->requireLeer();

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $bodegaRepo = new BodegaRepository();
        $bodegas = $bodegaRepo->getBodegasPermitidas((int) $_SESSION['id_usuario'], $idEmpresa, (int) $_SESSION['nivel']);

        $formas = (new FormaPagoSri())->getAll();
        $formas = array_values(array_filter($formas, fn($f) => (int) ($f['status'] ?? 1) === 1));

        $this->jsonOk([
            'bodegas' => $bodegas,
            'vendedores' => (new Vendedor())->getActivosPorEmpresa($idEmpresa),
            'formas_pago_sri' => $formas,
        ]);
    }

    /**
     * POST /api/v1/facturas-venta/crear
     * body: {
     *   fecha_emision?, id_cliente, id_establecimiento, id_punto_emision,
     *   establecimiento, punto_emision, secuencial, dias_credito?, observaciones?,
     *   id_vendedor?, id_bodega?, forma_pago (código SRI),
     *   detalles: [{ id_producto, cantidad, precio_unitario?, descuento? }]
     *   (precio_unitario y descuento solo se aplican si el establecimiento lo permite)
     * }
     */
    public function crear(): void
    {
        $this->requireCrear();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->jsonError('METODO_NO_PERMITIDO', 'Use POST.', 405);
        }

        $body = $this->getJsonBody();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        $idEstablecimiento = (int) ($body['id_establecimiento'] ?? 0);
        $idPuntoEmision = (int) ($body['id_punto_emision'] ?? 0);
        $establecimiento = trim((string) ($body['establecimiento'] ?? ''));
        $puntoEmision = trim((string) ($body['punto_emision'] ?? ''));
        $secuencial = trim((string) ($body['secuencial'] ?? ''));

        if ($idEstablecimiento <= 0 || $idPuntoEmision <= 0 || $establecimiento === '' || $puntoEmision === '' || $secuencial === '') {
            $this->jsonError('DATOS_INCOMPLETOS', 'Faltan datos de la serie (establecimiento/punto/secuencial).', 422);
        }

        // Revalidar que el secuencial siga disponible justo antes de insertar
        // (igual que en Pedidos): reduce, sin eliminar del todo, la ventana de
        // colisión entre dos celulares facturando casi al mismo tiempo.
        // Con clave de guardado (§8) no se corta aquí: si es un reintento de una factura que sí
        // se guardó, el Service la devuelve; si no, el propio Service valida el secuencial.
        $tokenGuardado = trim((string) ($body['token_guardado'] ?? ''));
        $secuencialInt = (int) ltrim($secuencial, '0');
        $validacion = (new SecuencialService())->validarSecuencial($idPuntoEmision, self::TIPO_DOCUMENTO, $secuencialInt);
        if (empty($validacion['disponible']) && $tokenGuardado === '') {
            $this->jsonError('SECUENCIAL_NO_DISPONIBLE', $validacion['mensaje'] ?? 'El secuencial ya no está disponible, vuelve a intentar.', 409);
        }

        $data = $this->construirDatosFactura($body, $idEmpresa, $idUsuario, [
            'id_establecimiento' => $idEstablecimiento,
            'id_punto_emision' => $idPuntoEmision,
            'establecimiento' => $establecimiento,
            'punto_emision' => $puntoEmision,
            'secuencial' => $secuencial,
        ]);

        $data['token_guardado'] = $tokenGuardado;

        $this->exigirUbicacion($body);

        try {
            $id = $this->service->crear($data);
        } catch (Throwable $e) {
            $this->jsonError('ERROR_GUARDAR', $e->getMessage(), 422);
        }

        $this->registrarUbicacion($body, 'crear', 'ventas_cabecera', (int) $id);

        // ya_existia: era un reintento y la factura ya estaba guardada; no se creó otra.
        $this->jsonOk(['id' => $id, 'ya_existia' => $this->service->ultimoGuardadoPrevio], [], 201);
    }

    /**
     * POST /api/v1/facturas-venta/actualizar
     * body: igual que crear, más { id }. NO acepta cambiar la serie/secuencial
     * (se conserva la de la factura ya guardada) y solo funciona si sigue en
     * estado 'borrador' — mismo candado que la web.
     */
    public function actualizar(): void
    {
        $this->requireActualizar();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->jsonError('METODO_NO_PERMITIDO', 'Use POST.', 405);
        }

        $body = $this->getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            $this->jsonError('ID_REQUERIDO', 'Falta id.', 422);
        }

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        $existente = $this->repository->getPorId($id);
        if (!$existente || (int) ($existente['id_empresa'] ?? 0) !== $idEmpresa) {
            $this->jsonError('NO_ENCONTRADO', 'Factura no encontrada.', 404);
        }
        if (($existente['estado'] ?? '') !== 'borrador') {
            $this->jsonError('NO_EDITABLE', 'Solo se pueden editar facturas en estado borrador.', 409);
        }

        $data = $this->construirDatosFactura($body, $idEmpresa, $idUsuario, [
            'id_establecimiento' => (int) $existente['id_establecimiento'],
            'id_punto_emision' => (int) $existente['id_punto_emision'],
            'establecimiento' => (string) $existente['establecimiento'],
            'punto_emision' => (string) $existente['punto_emision'],
            'secuencial' => (string) $existente['secuencial'],
        ]);

        try {
            $this->service->actualizar($id, $data);
        } catch (Throwable $e) {
            $this->jsonError('ERROR_GUARDAR', $e->getMessage(), 422);
        }

        $this->jsonOk(['id' => $id]);
    }

    /**
     * POST /api/v1/facturas-venta/enviar-sri
     * body: { id }
     * Solo funciona sobre una factura YA GUARDADA (borrador u otro estado no
     * terminal). Reutiliza SriEnvioService::enviarFacturaVenta() tal cual —
     * puede tardar varios segundos (firma + envío + polling de autorización).
     */
    public function enviarSri(): void
    {
        $this->requireActualizar();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->jsonError('METODO_NO_PERMITIDO', 'Use POST.', 405);
        }

        $body = $this->getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            $this->jsonError('ID_REQUERIDO', 'Falta id.', 422);
        }

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        $existente = $this->repository->getPorId($id);
        if (!$existente || (int) ($existente['id_empresa'] ?? 0) !== $idEmpresa) {
            $this->jsonError('NO_ENCONTRADO', 'Factura no encontrada.', 404);
        }

        try {
            $resultado = (new SriEnvioService())->enviarFacturaVenta($id, $idEmpresa, $idUsuario);
        } catch (Throwable $e) {
            try {
                (new SriEnvioLog())->registrar([
                    'id_empresa' => $idEmpresa,
                    'tipo_comprobante' => 'factura_venta',
                    'id_comprobante' => $id,
                    'clave_acceso' => $existente['clave_acceso'] ?? null,
                    'tipo_ambiente' => $existente['tipo_ambiente'] ?? '1',
                    'accion' => 'error',
                    'estado_sri' => 'ERROR',
                    'mensaje' => $e->getMessage(),
                    'created_by' => $idUsuario,
                ]);
            } catch (Throwable $e2) {
                // No bloquear la respuesta al usuario por un fallo al auditar el error.
            }
            $this->jsonError('ERROR_SRI', $e->getMessage(), 500);
        }

        $this->jsonOk([
            'enviado_ok' => (bool) ($resultado['ok'] ?? false),
            'estado' => $resultado['estado'] ?? null,
            'mensaje' => $resultado['mensaje'] ?? '',
            'numero_autorizacion' => $resultado['numero_autorizacion'] ?? '',
            'fecha_autorizacion' => $resultado['fecha_autorizacion'] ?? '',
            'errores' => $resultado['errores'] ?? [],
        ]);
    }

    /**
     * GET /api/v1/facturas-venta/pdf?id=123
     * Responde el PDF binario tal cual (misma plantilla/servicio que usa la web),
     * no el sobre {ok,data} habitual. Funciona igual para facturas en borrador
     * (exportarPdfAjax de la web solo valida id_empresa, no el estado).
     */
    public function pdf(): void
    {
        $this->requireLeer();

        $id = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        if ($id <= 0) {
            $this->jsonError('ID_REQUERIDO', 'Falta id.', 422);
        }

        $factura = $this->repository->getPorId($id);
        if (!$factura || (int) ($factura['id_empresa'] ?? 0) !== $idEmpresa) {
            $this->jsonError('NO_ENCONTRADO', 'Factura no encontrada.', 404);
        }

        $detalles = $this->repository->getDetalles($id);
        foreach ($detalles as &$d) {
            $d['impuestos'] = $this->repository->getImpuestosDetalle((int) $d['id']);
        }
        unset($d);
        $pagos = $this->repository->getPagos($id);
        $infoAdicional = $this->repository->getInfoAdicional($id);

        $empresaModel = new Empresa();
        $empresa = $empresaModel->getPorId($idEmpresa) ?? [];
        $establecimientos = $empresaModel->getEstablecimientos($idEmpresa);
        if (!empty($establecimientos)) {
            $idEst = (int) ($factura['id_establecimiento'] ?? $establecimientos[0]['id']);
            $est = null;
            foreach ($establecimientos as $e) {
                if ((int) $e['id'] === $idEst) {
                    $est = $e;
                    break;
                }
            }
            $est = $est ?? $establecimientos[0];

            if (!empty($est['logo_ruta'])) $empresa['logo_ruta'] = $est['logo_ruta'];
            if (!empty($est['direccion'])) $empresa['direccion_establecimiento'] = $est['direccion'];
            if (!empty($est['leyenda_pdf_titulo'])) $empresa['leyenda_pdf_titulo'] = $est['leyenda_pdf_titulo'];
            if (!empty($est['leyenda_pdf_mensaje'])) $empresa['leyenda_pdf_mensaje'] = $est['leyenda_pdf_mensaje'];

            try {
                $estConfig = (new EmpresaRepository())->getEstablecimientoConfig((int) $est['id']);
                if ($estConfig) {
                    $estConfig['direccion_matriz'] = $empresa['direccion'] ?? '';
                    $estConfig['direccion_establecimiento'] = $est['direccion'] ?? '';
                    if (!empty($est['logo_ruta'])) $estConfig['logo_ruta'] = $est['logo_ruta'];
                    if (!empty($est['leyenda_pdf_titulo'])) $estConfig['leyenda_pdf_titulo'] = $est['leyenda_pdf_titulo'];
                    if (!empty($est['leyenda_pdf_mensaje'])) $estConfig['leyenda_pdf_mensaje'] = $est['leyenda_pdf_mensaje'];
                    $empresa = array_merge($empresa, $estConfig);
                }
            } catch (Throwable $e) {
            }
        }

        \App\Helpers\LogoPuntoEmision::aplicar($empresa, $idEmpresa, $factura['id_punto_emision'] ?? null);
        try {
            $renderer = new \App\Services\PlantillasPdfRendererService();
            $plantilla = $renderer->getPlantillaActiva($idEmpresa, 'factura_venta');
            if ($plantilla) {
                $renderer->generar($plantilla, $factura, $detalles, $pagos, $infoAdicional, $empresa);
            } else {
                (new \App\Services\modulos\FacturaVentaPdfService())->generar($factura, $detalles, $pagos, $infoAdicional, $empresa);
            }
        } catch (Throwable $e) {
            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => ['code' => 'ERROR_PDF', 'message' => $e->getMessage()]]);
        }
        exit;
    }

    /**
     * Arma el $data común a crear()/actualizar(): valida cliente/detalles/forma de
     * pago, calcula totales desde el catálogo de productos (nunca confía en
     * precios/impuestos que mande el cliente) y mezcla la config del
     * establecimiento. $identidad trae establecimiento/punto/secuencial ya
     * resueltos por el caller (nuevos en crear(), fijos desde la cabecera en
     * actualizar()).
     *
     * @param array{id_establecimiento:int,id_punto_emision:int,establecimiento:string,punto_emision:string,secuencial:string} $identidad
     * @return array<string,mixed>
     */
    private function construirDatosFactura(array $body, int $idEmpresa, int $idUsuario, array $identidad): array
    {
        $idCliente = (int) ($body['id_cliente'] ?? 0);
        $lineasBody = is_array($body['detalles'] ?? null) ? $body['detalles'] : [];
        $formaPago = trim((string) ($body['forma_pago'] ?? ''));

        if ($idCliente <= 0) {
            $this->jsonError('DATOS_INCOMPLETOS', 'Selecciona un cliente.', 422);
        }
        if (empty($lineasBody)) {
            $this->jsonError('SIN_DETALLES', 'Agrega al menos un producto.', 422);
        }
        if ($formaPago === '') {
            $this->jsonError('FORMA_PAGO_REQUERIDA', 'Selecciona una forma de pago.', 422);
        }

        $idBodega = !empty($body['id_bodega']) ? (int) $body['id_bodega'] : null;
        $detalles = [];
        $totalSinImpuestos = 0.0;
        $totalDescuento = 0.0;
        $totalIva = 0.0;

        $empresaModel = new Empresa();
        $empresaData = $empresaModel->getPorId($idEmpresa) ?? [];
        try {
            $estConfig = (new EmpresaRepository())->getEstablecimientoConfig($identidad['id_establecimiento']);
            if ($estConfig) {
                $empresaData = array_merge($empresaData, $estConfig);
            }
        } catch (Throwable $e) {
            // Si falla, el Service usa sus propios defaults (tipo_ambiente '1', etc.)
        }

        // Misma configuración del establecimiento que la web (Empresa → Facturación):
        // sin el permiso, el precio sale del catálogo y el descuento queda en 0 aunque
        // el celular los mande. Default true, igual que factura_venta/index.php.
        $puedeEditarPrecio = Booleano::es($empresaData['editar_precio_factura'] ?? true);
        $puedeEditarDescuento = Booleano::es($empresaData['editar_descuento_factura'] ?? true);

        foreach ($lineasBody as $linea) {
            $idProducto = (int) ($linea['id_producto'] ?? 0);
            $cantidad = (float) ($linea['cantidad'] ?? 0);
            if ($idProducto <= 0 || $cantidad <= 0) {
                continue;
            }

            $producto = $this->obtenerProductoParaLinea($idProducto, $idEmpresa);
            if (!$producto) {
                $this->jsonError('PRODUCTO_NO_ENCONTRADO', "El producto #{$idProducto} no existe.", 422);
            }

            $precioUnitario = round((float) $producto['precio_base'], 4);
            if ($puedeEditarPrecio && isset($linea['precio_unitario']) && is_numeric($linea['precio_unitario'])) {
                $precioUnitario = round((float) $linea['precio_unitario'], 4);
                if ($precioUnitario < 0) {
                    $this->jsonError('PRECIO_INVALIDO', "El precio de {$producto['nombre']} no puede ser negativo.", 422);
                }
            }

            $bruto = round($precioUnitario * $cantidad, 2);
            $descuento = 0.0;
            if ($puedeEditarDescuento && isset($linea['descuento']) && is_numeric($linea['descuento'])) {
                $descuento = round((float) $linea['descuento'], 2);
                if ($descuento < 0 || $descuento > $bruto) {
                    $this->jsonError('DESCUENTO_INVALIDO', "El descuento de {$producto['nombre']} debe estar entre 0 y $" . number_format($bruto, 2, '.', '') . '.', 422);
                }
            }
            $subtotalLinea = round($bruto - $descuento, 2);
            $totalDescuento += $descuento;
            $tarifaPct = (float) ($producto['porcentaje_iva'] ?? 0);
            $codigoPorcentaje = (string) ($producto['codigo_iva'] ?? '0');
            $valorIva = round($subtotalLinea * $tarifaPct / 100, 2);

            $totalSinImpuestos += $subtotalLinea;
            $totalIva += $valorIva;

            $detalles[] = [
                'id_producto' => $idProducto,
                'id_bodega' => $idBodega,
                'id_unidad_medida' => $producto['id_medida'] ? (int) $producto['id_medida'] : null,
                'codigo_principal' => $producto['codigo'],
                'codigo_auxiliar' => $producto['codigo_auxiliar'],
                'descripcion' => $producto['nombre'],
                'nombre' => $producto['nombre'],
                'cantidad' => $cantidad,
                'precio_unitario' => $precioUnitario,
                'descuento' => $descuento,
                'precio_total_sin_impuesto' => $subtotalLinea,
                'id_tarifa_iva' => $producto['tarifa_iva'] ? (int) $producto['tarifa_iva'] : null,
                'impuestos' => [[
                    'codigo_impuesto' => self::CODIGO_IMPUESTO_IVA,
                    'codigo_porcentaje' => $codigoPorcentaje,
                    'tarifa' => $tarifaPct,
                    'base_imponible' => $subtotalLinea,
                    'valor' => $valorIva,
                ]],
            ];
        }

        if (empty($detalles)) {
            $this->jsonError('SIN_DETALLES', 'Agrega al menos un producto con cantidad válida.', 422);
        }

        // IVA según la configuración de facturación del establecimiento del punto con que
        // se emite (igual que la web): en 'subtotal' el IVA de cada tarifa es
        // round(Σ bases × %) y sus centavos se reparten entre las líneas.
        $modoIva = \App\Helpers\IvaSubtotal::modoPunto((int) ($identidad['id_punto_emision'] ?? 0), $idEmpresa, $empresaData);
        if ($modoIva === 'subtotal') {
            $lineasIva = [];
            foreach ($detalles as $k => $d) {
                $imp = $d['impuestos'][0];
                $lineasIva[$k] = ['grupo' => $d['id_tarifa_iva'] ?: $imp['codigo_porcentaje'] . ':' . $imp['tarifa'], 'base' => $d['precio_total_sin_impuesto'], 'pct' => $imp['tarifa']];
            }
            $totalIva = 0.0;
            foreach (\App\Helpers\IvaSubtotal::repartir($lineasIva, $modoIva) as $k => $ivaLinea) {
                $detalles[$k]['impuestos'][0]['valor'] = $ivaLinea;
                $totalIva += $ivaLinea;
            }
        }

        $totalSinImpuestos = round($totalSinImpuestos, 2);
        $totalIva = round($totalIva, 2);
        $importeTotal = round($totalSinImpuestos + $totalIva, 2);

        return array_merge($identidad, [
            'id_empresa' => $idEmpresa,
            'id_usuario' => $idUsuario,
            'id_cliente' => $idCliente,
            'fecha_emision' => trim((string) ($body['fecha_emision'] ?? '')) ?: date('Y-m-d'),
            'dias_credito' => (int) ($body['dias_credito'] ?? 0),
            'observaciones' => trim((string) ($body['observaciones'] ?? '')) ?: null,
            'id_vendedor' => !empty($body['id_vendedor']) ? (int) $body['id_vendedor'] : null,
            'id_bodega' => $idBodega,
            'total_sin_impuestos' => $totalSinImpuestos,
            'total_descuento' => round($totalDescuento, 2),
            'total_ice' => 0,
            'propina' => 0,
            'importe_total' => $importeTotal,
            'detalles' => $detalles,
            'pagos' => [[
                'forma_pago' => $formaPago,
                'total' => $importeTotal,
                'plazo' => null,
                'unidad_tiempo' => null,
            ]],
            'empresa_config' => $empresaData,
        ]);
    }

    private function obtenerProductoParaLinea(int $idProducto, int $idEmpresa): ?array
    {
        $db = Database::getConnection();
        $st = $db->prepare(
            "SELECT p.id, p.codigo, p.codigo_auxiliar, p.nombre, p.precio_base, p.id_medida, p.tarifa_iva,
                    ti.codigo AS codigo_iva, ti.porcentaje_iva AS porcentaje_iva
             FROM productos p
             LEFT JOIN tarifa_iva ti ON ti.id = p.tarifa_iva
             WHERE p.id = :id AND p.id_empresa = :e AND p.eliminado = false AND p.status = 1"
        );
        $st->execute([':id' => $idProducto, ':e' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * GET /api/v1/facturas-venta/series-ingreso
     * Series (establecimiento-punto de emisión) disponibles para el Ingreso que
     * se genera al registrar un cobro. A diferencia de la serie de la factura, no
     * se limita al establecimiento de la factura: el Ingreso es un documento propio
     * y en la web su punto de emisión se elige libre desde cualquier establecimiento.
     * Por defecto se preselecciona el favorito del usuario en el módulo Ingresos
     * (misma estrellita que en /modulos/ingresos); si no tiene, el cliente cae a la
     * primera opción disponible.
     */
    public function seriesIngreso(): void
    {
        $this->requireLeer();

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $empresaModel = new Empresa();
        $establecimientos = $empresaModel->getEstablecimientos($idEmpresa);

        $secRepo = new \App\repositories\SecuencialRepository();
        $resultado = [];
        foreach ($establecimientos as $est) {
            $idEst = (int) $est['id'];
            $puntos = [];
            foreach ($empresaModel->getPuntosEmision($idEst) as $p) {
                $secConfig = $secRepo->getConfigSecuencial((int) $p['id'], 'Ingresos');
                if (empty($secConfig['id'])) {
                    continue;
                }
                $puntos[] = $p;
            }
            $resultado[] = [
                'id_establecimiento' => $idEst,
                'establecimiento' => $est['codigo'],
                'puntos_emision' => array_map(static function (array $p): array {
                    return [
                        'id_punto_emision' => (int) $p['id'],
                        'punto_emision' => $p['codigo_punto'],
                    ];
                }, $puntos),
            ];
        }

        $idPuntoFavorito = null;
        try {
            $prefService = new \App\Services\UsuarioPreferenciaService(new \App\repositories\UsuarioPreferenciaRepository());
            $prefs = $prefService->obtenerPreferencias($idUsuario, $idEmpresa, 'ingresos');
            $idPuntoFavorito = isset($prefs['id_punto_emision']) ? (int) $prefs['id_punto_emision'] : null;
        } catch (Throwable $e) {
            // Sin favorito configurado o error leyéndolo: el cliente cae al primero disponible.
        }

        $this->jsonOk([
            'establecimientos' => $resultado,
            'id_punto_emision_favorito' => $idPuntoFavorito,
        ]);
    }

    /**
     * GET /api/v1/facturas-venta/formas-cobro
     * Catálogo para el formulario de "Cobrar" (mismo filtro que usa la web en
     * getIngresosCatalogosAjax: activas y aplicables a Ingresos).
     */
    public function formasCobro(): void
    {
        $this->requireLeer();

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $db = Database::getConnection();
        $st = $db->prepare(
            "SELECT id, nombre, tipo
             FROM empresa_formas_pago
             WHERE id_empresa = ? AND eliminado = false AND activo = true
               AND (aplica_en IN ('AMBAS','INGRESO') OR aplica_en IS NULL)
             ORDER BY nombre ASC"
        );
        $st->execute([$idEmpresa]);
        $this->jsonOk($st->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * POST /api/v1/facturas-venta/cobrar
     * body: {
     *   id_factura, monto, id_forma_cobro, observaciones?,
     *   id_punto_emision? (serie del ingreso; si se omite se resuelve solo:
     *     favorito del módulo 'ingresos' o primer punto activo del establecimiento
     *     de la factura), fecha_emision? (YYYY-MM-DD; por defecto hoy),
     *   // Solo si la forma de cobro es tipo BANCO:
     *   tipo_operacion_bancaria? ('TRANSFERENCIA'|'DEPOSITO'|'DEBITO'|'CHEQUE'),
     *   numero_referencia?, fecha_cobro? (obligatoria si tipo_operacion_bancaria='CHEQUE')
     * }
     * Solo si la factura está 'autorizado' y tiene saldo pendiente > 0. Crea un
     * ingreso real (mismo IngresoService::crear() que el "cobro rápido" web).
     */
    public function cobrar(): void
    {
        $this->requireActualizar();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->jsonError('METODO_NO_PERMITIDO', 'Use POST.', 405);
        }

        $body = $this->getJsonBody();
        $idFactura = (int) ($body['id_factura'] ?? 0);
        $idFormaCobro = (int) ($body['id_forma_cobro'] ?? 0);
        $monto = round((float) ($body['monto'] ?? 0), 2);

        if ($idFactura <= 0 || $idFormaCobro <= 0 || $monto <= 0) {
            $this->jsonError('DATOS_INCOMPLETOS', 'Faltan datos (factura/forma de cobro/monto).', 422);
        }

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        $this->exigirUbicacion($body);

        // Guardado único (CLAUDE.md §8): la transacción se abre aquí, ANTES de validar el
        // saldo, y lo primero es buscar la clave del formulario de cobro. Un reintento tras
        // perderse la respuesta devuelve el ingreso ya creado; sin esto, un cobro parcial
        // repetido pasaba la validación de saldo y se registraba dos veces (y uno total
        // respondía "ya no tiene saldo"). Los jsonError() de abajo terminan el proceso: la
        // conexión (no persistente) se cierra y PostgreSQL descarta la transacción abierta.
        $tokenGuardado = (string) ($body['token_guardado'] ?? '');
        $guardado = new \App\Services\GuardadoUnicoService();
        $db = Database::getConnection();
        $db->beginTransaction();
        if ($previo = $guardado->previo($tokenGuardado, $idEmpresa, 'cobro_factura_app')) {
            $db->rollBack();
            $this->jsonOk(['id_ingreso' => (int) $previo['id_registro'], 'ya_existia' => true], [], 201);
        }
        // El saldo se lee y se cobra bajo candado por factura (§8: saldo compartido).
        $this->repository->lockCobroFactura($idFactura, $idEmpresa);

        $factura = $this->repository->getPorId($idFactura);
        if (!$factura || (int) ($factura['id_empresa'] ?? 0) !== $idEmpresa) {
            $this->jsonError('NO_ENCONTRADO', 'Factura no encontrada.', 404);
        }
        if (($factura['estado'] ?? '') !== 'autorizado') {
            $this->jsonError('NO_AUTORIZADA', 'Solo se pueden cobrar facturas ya autorizadas por el SRI.', 409);
        }

        $saldo = $this->calcularSaldoPendiente($idFactura, $idEmpresa, $factura);
        if (round((float) $saldo['saldo_pendiente'], 2) <= 0) {
            $this->jsonError('YA_PAGADA', 'Esta factura ya no tiene saldo pendiente.', 409);
        }
        if ($monto > $saldo['saldo_pendiente'] + 0.01) {
            $this->jsonError(
                'MONTO_EXCEDE_SALDO',
                sprintf('El monto ($%s) no puede superar el saldo pendiente ($%s).', number_format($monto, 2), number_format($saldo['saldo_pendiente'], 2)),
                422
            );
        }

        $stForma = $db->prepare('SELECT id, tipo FROM empresa_formas_pago WHERE id = ? AND id_empresa = ? AND eliminado = false AND activo = true');
        $stForma->execute([$idFormaCobro, $idEmpresa]);
        $forma = $stForma->fetch(PDO::FETCH_ASSOC);
        if (!$forma) {
            $this->jsonError('FORMA_COBRO_INVALIDA', 'La forma de cobro no es válida.', 422);
        }

        // Datos bancarios: solo tienen sentido si la forma de cobro es tipo BANCO
        // (mismo condicionamiento que el div "fvPagoDivBanco" de la web — Op.
        // Bancaria: Transferencia/Depósito/Débito/Cheque + Nº referencia/cheque).
        $tipoOperacionBancaria = null;
        $numeroReferencia = null;
        $fechaCobro = null;
        if (strtoupper((string) ($forma['tipo'] ?? '')) === 'BANCO') {
            $tipoOperacionBancaria = strtoupper(trim((string) ($body['tipo_operacion_bancaria'] ?? '')));
            if (!in_array($tipoOperacionBancaria, ['TRANSFERENCIA', 'DEPOSITO', 'DEBITO', 'CHEQUE'], true)) {
                $this->jsonError('TIPO_OPERACION_REQUERIDO', 'Selecciona el tipo de operación bancaria (transferencia, depósito, débito o cheque).', 422);
            }
            $numeroReferencia = trim((string) ($body['numero_referencia'] ?? '')) ?: null;
            if ($tipoOperacionBancaria === 'CHEQUE') {
                $fechaCobro = trim((string) ($body['fecha_cobro'] ?? ''));
                if ($fechaCobro === '') {
                    $this->jsonError('FECHA_COBRO_REQUERIDA', 'Indica la fecha en que se podrá cobrar el cheque.', 422);
                }
            }
        }

        // Punto de emisión de Ingresos: el usuario lo elige en la app (selector de
        // "Serie" en el formulario de cobro, igual que el que ya existe para la
        // factura); si no manda nada, se resuelve solo con el mismo criterio que
        // antes: favorito real del módulo Ingresos (estrellita 'id_punto_emision',
        // clave de módulo 'ingresos', ver PreferenciasHelper en
        // app/views/modulos/ingresos/index.php) y, si tampoco hay favorito, el
        // primer punto activo del mismo establecimiento de la factura.
        $punto = null;
        $idPuntoElegido = (int) ($body['id_punto_emision'] ?? 0);
        if ($idPuntoElegido > 0) {
            $stElegido = $db->prepare(
                "SELECT p.id, p.id_establecimiento, e.codigo AS establecimiento, p.codigo_punto AS punto_emision
                 FROM empresa_punto_emision p
                 JOIN empresa_establecimiento e ON e.id = p.id_establecimiento
                 WHERE p.id = ? AND p.id_empresa = ? AND p.eliminado = false AND LOWER(p.estado) = 'activo'"
            );
            $stElegido->execute([$idPuntoElegido, $idEmpresa]);
            $punto = $stElegido->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$punto) {
                $this->jsonError('SERIE_INVALIDA', 'La serie seleccionada para el ingreso ya no está disponible.', 422);
            }
        }

        if (!$punto) {
            try {
                $prefService = new \App\Services\UsuarioPreferenciaService(new \App\repositories\UsuarioPreferenciaRepository());
                $prefs = $prefService->obtenerPreferencias($idUsuario, $idEmpresa, 'ingresos');
                $idPuntoFavorito = isset($prefs['id_punto_emision']) ? (int) $prefs['id_punto_emision'] : 0;
                if ($idPuntoFavorito > 0) {
                    $stFav = $db->prepare(
                        "SELECT p.id, p.id_establecimiento, e.codigo AS establecimiento, p.codigo_punto AS punto_emision
                         FROM empresa_punto_emision p
                         JOIN empresa_establecimiento e ON e.id = p.id_establecimiento
                         WHERE p.id = ? AND p.id_empresa = ? AND p.eliminado = false AND LOWER(p.estado) = 'activo'"
                    );
                    $stFav->execute([$idPuntoFavorito, $idEmpresa]);
                    $punto = $stFav->fetch(PDO::FETCH_ASSOC) ?: null;
                }
            } catch (Throwable $e) {
                // Sin favorito configurado o error leyéndolo: se sigue con el fallback.
            }
        }

        if (!$punto) {
            $stPunto = $db->prepare(
                "SELECT p.id, p.id_establecimiento, e.codigo AS establecimiento, p.codigo_punto AS punto_emision
                 FROM empresa_punto_emision p
                 JOIN empresa_establecimiento e ON e.id = p.id_establecimiento
                 WHERE p.id_establecimiento = ? AND p.id_empresa = ? AND p.eliminado = false AND LOWER(p.estado) = 'activo'
                 ORDER BY p.codigo_punto ASC
                 LIMIT 1"
            );
            $stPunto->execute([(int) $factura['id_establecimiento'], $idEmpresa]);
            $punto = $stPunto->fetch(PDO::FETCH_ASSOC);
        }

        if (!$punto) {
            $this->jsonError('SIN_PUNTO_EMISION', 'No hay un punto de emisión activo para registrar el cobro.', 422);
        }

        // Fecha del ingreso: la web siempre la pide (campo "Fecha", precargado con
        // hoy pero editable) — aquí es opcional y por defecto es hoy. Se resuelve ANTES de
        // pedir el secuencial: con numeración por fecha de emisión, el número que toca
        // depende del periodo al que pertenece esta fecha.
        $fechaEmisionIngreso = trim((string) ($body['fecha_emision'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaEmisionIngreso)) {
            $fechaEmisionIngreso = date('Y-m-d');
        }

        // La transacción (abierta al inicio) sigue abierta al calcular el secuencial y hasta el
        // INSERT final (IngresoService::crear()): el lock de obtenerSiguienteSecuencial() se
        // libera solo al COMMIT/ROLLBACK (CLAUDE.md §8).
        $secRes = (new SecuencialService())->obtenerSiguienteSecuencial((int) $punto['id'], 'Ingresos', $fechaEmisionIngreso);
        $numDoc = $factura['establecimiento'] . '-' . $factura['punto_emision'] . '-' . $factura['secuencial'];

        // saldo_anterior aquí es el que espera IngresoRules (solo resta cobros ya
        // registrados, igual que registrarCobroRapidoAjax en la web) — no el
        // saldo_pendiente "completo" (que además resta retenciones/NC) que se usó
        // arriba para decidir si dejar cobrar. El completo es siempre <= este, así
        // que un monto válido contra el completo también lo es contra este.
        $payload = [
            'id_empresa' => $idEmpresa,
            'id_establecimiento' => (int) $punto['id_establecimiento'],
            'id_punto_emision' => (int) $punto['id'],
            'id_cliente' => (int) $factura['id_cliente'],
            'id_usuario' => $idUsuario,
            'fecha_emision' => $fechaEmisionIngreso,
            'establecimiento' => $punto['establecimiento'],
            'punto_emision' => $punto['punto_emision'],
            'secuencial' => $secRes['formateado'],
            'numero_ingreso' => $punto['establecimiento'] . '-' . $punto['punto_emision'] . '-' . $secRes['formateado'],
            'tipo_ingreso' => 'FACTURA_VENTA',
            'id_ingreso_concepto' => null,
            'monto_total' => $monto,
            'observaciones' => trim((string) ($body['observaciones'] ?? '')) ?: ('Cobro de factura ' . $numDoc),
            'recibo_de' => $factura['cliente_nombre'] ?? '',
            'id_recibo_cliente' => (int) $factura['id_cliente'],
            'detalles' => [[
                'tipo_documento' => 'FACTURA',
                'id_referencia_documento' => $idFactura,
                'numero_documento' => $numDoc,
                'descripcion' => 'Cobro de factura ' . $numDoc,
                'monto_documento' => (float) $factura['importe_total'],
                'saldo_anterior' => $saldo['saldo_anterior_simple'],
                'monto_cobrado' => $monto,
                'saldo_actual' => max(0.0, $saldo['saldo_anterior_simple'] - $monto),
            ]],
            'pagos' => [[
                'id_forma_cobro' => $idFormaCobro,
                'monto' => $monto,
                // La web manda el mismo Nº ingresado tanto en 'referencia' como en
                // 'numero_cheque' (un solo input para ambos) — se replica igual.
                'referencia' => $numeroReferencia,
                'tipo_operacion_bancaria' => $tipoOperacionBancaria,
                'numero_cheque' => $numeroReferencia,
                'fecha_cobro' => $fechaCobro ?: null,
            ]],
        ];

        try {
            $ingresoService = new IngresoService(new IngresoRepository(), new IngresoRules(), new LogSistemaService());
            $idIngreso = $ingresoService->crear($payload);
            $guardado->registrar($tokenGuardado, $idEmpresa, 'cobro_factura_app', (int) $idIngreso, $payload['numero_ingreso'], $idUsuario);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            $this->jsonError('ERROR_GUARDAR', $e->getMessage(), 422);
        }

        // La transacción es nuestra: el asiento se genera después del COMMIT (ver IngresoService::crear).
        $ingresoService->tareasPostCommit($idIngreso, $payload);

        $this->registrarUbicacion($body, 'cobrar', 'ingresos_cabecera', (int) $idIngreso, 'modulos/ingresos');

        $this->jsonOk(['id_ingreso' => $idIngreso, 'ya_existia' => false], [], 201);
    }

    /**
     * Saldo pendiente de una factura: importe - cobros ya registrados -
     * retenciones - notas de crédito (igual al cálculo que hace el JS de la
     * pestaña "Pagos" de la web — ver factura_venta/index.php ~6260).
     * También devuelve 'saldo_anterior_simple' (solo importe - cobros, sin
     * retenciones/NC), que es lo que espera IngresoRules como saldo_anterior.
     *
     * @return array{importe_total:float,total_cobrado:float,total_retenciones:float,total_nc:float,saldo_anterior_simple:float,saldo_pendiente:float}
     */
    private function calcularSaldoPendiente(int $idFactura, int $idEmpresa, array $factura): array
    {
        $db = Database::getConnection();
        $importeTotal = (float) $factura['importe_total'];
        $numeroFactura = $factura['establecimiento'] . '-' . $factura['punto_emision'] . '-' . $factura['secuencial'];

        $stCobrado = $db->prepare(
            "SELECT COALESCE(SUM(id2.monto_cobrado), 0)
             FROM ingresos_detalle id2
             INNER JOIN ingresos_cabecera ic2 ON id2.id_ingreso = ic2.id
             WHERE id2.tipo_documento = 'FACTURA' AND id2.id_referencia_documento = ?
               AND ic2.estado != 'anulado' AND ic2.eliminado = false"
        );
        $stCobrado->execute([$idFactura]);
        $totalCobrado = (float) $stCobrado->fetchColumn();

        $stRet = $db->prepare(
            "SELECT COALESCE(SUM(r.total_renta + r.total_iva + r.total_isd), 0)
             FROM retencion_venta_cabecera r
             WHERE r.id_empresa = ? AND r.eliminado = false
               AND (r.id_venta = ?
                    OR EXISTS (SELECT 1 FROM retencion_venta_detalle rd
                               WHERE rd.id_retencion = r.id AND rd.num_doc_sustento = ?))"
        );
        $stRet->execute([$idEmpresa, $idFactura, $numeroFactura]);
        $totalRetenciones = (float) $stRet->fetchColumn();

        $stNc = $db->prepare(
            "SELECT COALESCE(SUM(nc.importe_total), 0)
             FROM notas_credito_cabecera nc
             WHERE nc.num_doc_modificado = ? AND nc.id_empresa = ? AND nc.eliminado = false AND nc.estado != 'anulado'"
        );
        $stNc->execute([$numeroFactura, $idEmpresa]);
        $totalNc = (float) $stNc->fetchColumn();

        $saldoAnteriorSimple = round($importeTotal - $totalCobrado, 2);
        $saldoPendiente = round($importeTotal - $totalCobrado - $totalRetenciones - $totalNc, 2);

        return [
            'importe_total' => round($importeTotal, 2),
            'total_cobrado' => round($totalCobrado, 2),
            'total_retenciones' => round($totalRetenciones, 2),
            'total_nc' => round($totalNc, 2),
            'saldo_anterior_simple' => max(0.0, $saldoAnteriorSimple),
            'saldo_pendiente' => max(0.0, $saldoPendiente),
        ];
    }
}
