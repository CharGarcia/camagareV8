<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\repositories\modulos\ReporteInventarioRepository;
use App\repositories\modulos\InventarioRepository;
use App\repositories\modulos\BodegaRepository;
use App\repositories\modulos\CategoriaRepository;
use App\repositories\modulos\MarcaRepository;
use App\repositories\modulos\VendedorRepository;
use App\repositories\modulos\ProductoRepository;
use App\repositories\modulos\ClienteRepository;
use App\Services\modulos\InventarioService;
use App\Services\modulos\PestanasModuloService;
use App\Services\LogSistemaService;
use App\Helpers\PestanasModulo;
use App\models\Empresa;

class ReporteInventariosController extends BaseModuloController
{
    private ReporteInventarioRepository $repository;
    /** Ids de bodegas sin acceso para el usuario de la sesión; null = todavía sin consultar. */
    private ?array $bodegasDenegadas = null;
    private const RUTA_MODULO = 'modulos/reporte_inventarios';

    /** Desgloses de Existencias por debajo de producto×bodega, calculados desde el kardex
     *  (ver resolverDesglose()). No incluye LOTE_CONSIGNACION, que sale de otra fuente. */
    private const DESGLOSES_EXISTENCIAS = ['LOTE', 'CADUCIDAD', 'LOTE_CADUCIDAD'];

    /** Desglose de Existencias que no sale del kardex sino de las líneas de consignación:
     *  una fila por lote/NUP entregado, con el documento, el cliente y su saldo. */
    private const DESGLOSE_CONSIGNACION = 'LOTE_CONSIGNACION';

    protected function getRutaModulo(): string
    {
        return self::RUTA_MODULO;
    }

    /**
     * Pestañas que ve el usuario de la sesión (clave => bool, en el orden de la
     * barra), resueltas una vez por petición. El permiso de VER el reporte abre la
     * página; qué pestañas aparecen lo decide la tarjeta "Pestañas que puede ver"
     * de /config/permisos-modulos (PestanasModuloService): sin configuración se
     * ven todas, y los niveles 2 y 3 las ven todas siempre. El catálogo de
     * pestañas es App\Helpers\PestanasModulo.
     */
    private ?array $pestanasVisibles = null;

    /** Pestaña pedida por la URL; cualquier valor desconocido cae en Existencias (como el dispatcher). */
    private function normalizarPestana(?string $tab): string
    {
        $tab = (string) $tab;
        return PestanasModulo::existe(self::RUTA_MODULO, $tab) ? $tab : 'existencias';
    }

    /** @return array<string,bool> pestaña => si el usuario puede verla (en el orden de la barra). */
    private function pestanasPermitidas(): array
    {
        if ($this->pestanasVisibles === null) {
            $this->pestanasVisibles = PestanasModuloService::crear()->visibles(
                (int) ($_SESSION['id_empresa'] ?? 0),
                (int) ($_SESSION['id_usuario'] ?? 0),
                (int) ($_SESSION['nivel'] ?? 1),
                self::RUTA_MODULO
            );
        }
        return $this->pestanasVisibles;
    }

    /**
     * Guard de cada pestaña: la misma regla que decide si se dibuja en la barra se
     * aplica a sus datos, exportaciones y acciones, para que una URL armada a mano
     * no sirva lo que la pantalla oculta. Responde 403 JSON en AJAX o redirige.
     */
    private function requirePestana(string $tab): void
    {
        if (!empty($this->pestanasPermitidas()[$this->normalizarPestana($tab)])) {
            return;
        }
        if ($this->esAjaxRequest()) {
            $this->json(['ok' => false, 'error' => 'No tiene permiso para esta acción.'], 403);
        }
        $this->redirect(rtrim(BASE_URL, '/') . '/home/index');
    }

    public function __construct()
    {
        parent::__construct();
        $this->repository = new ReporteInventarioRepository();
    }

    /**
     * Bodegas que este usuario NO puede ver, según Bodegas → pestaña "Accesos"
     * (usuarios_bodegas.denegado = true; niveles 2 y 3 ven todas). Viajan dentro de los
     * filtros de cada pestaña para que el repositorio las descarte en TODAS sus consultas
     * —pantalla, KPIs y exportaciones— y no solo en el selector de bodega de la vista:
     * el selector ya venía filtrado, pero bastaba con dejarlo en "Todas", o escribir el
     * id de la bodega ajena en la URL de una exportación, para ver su stock igual.
     * Se resuelve una sola vez por petición; lista vacía (lo normal) = ve todas.
     */
    private function bodegasDenegadas(): array
    {
        if ($this->bodegasDenegadas === null) {
            $this->bodegasDenegadas = (new BodegaRepository())->getIdsBodegasDenegadas(
                (int) $_SESSION['id_usuario'],
                (int) $_SESSION['id_empresa'],
                (int) ($_SESSION['nivel'] ?? 1)
            );
        }
        return $this->bodegasDenegadas;
    }

    /**
     * Corta una acción que apunta a una bodega concreta (ajuste, mínimo/máximo, corrección
     * de stock). Los listados ya no la muestran, pero la petición llega con el id_bodega
     * puesto a mano y escribe en el inventario: se valida antes de tocar nada.
     */
    private function requireBodegaPermitida(int $idBodega): void
    {
        if (in_array($idBodega, $this->bodegasDenegadas(), true)) {
            throw new \RuntimeException('No tiene acceso a esa bodega.');
        }
    }

    /**
     * Etiqueta de la conexión para el botón "Cancelar": une el usuario con el id que generó
     * el navegador para esa consulta. Al llevar el id del usuario, cancelarConsultaAjax solo
     * puede alcanzar consultas propias. null si el id no llegó o no tiene el formato esperado
     * (entonces la consulta corre igual, solo que sin poder cancelarse en el servidor).
     */
    private static function etiquetaConsulta(): ?string
    {
        $id = (string) ($_REQUEST['id_consulta'] ?? '');
        if (!preg_match('/^[A-Za-z0-9-]{8,40}$/', $id)) {
            return null;
        }
        return 'cmg_ri:' . (int) ($_SESSION['id_usuario'] ?? 0) . ':' . $id;
    }

    /**
     * Rechaza un rango invertido ("Hasta" anterior a "Desde") en fecha y en caducidad. No da
     * error en SQL, pero el resultado sale mal: en Movimientos el saldo inicial sumaba todo
     * lo anterior a "Desde" (incluido lo posterior a "Hasta") y el resumen de cuadre
     * anunciaba una diferencia que no existe. La pantalla ya lo impide; esto cubre la URL.
     */
    private static function validarRangosFechas(): void
    {
        $pares = [
            ['fecha_desde', 'fecha_hasta', 'la fecha'],
            ['fecha_caducidad_desde', 'fecha_caducidad_hasta', 'la caducidad'],
        ];
        foreach ($pares as [$d, $h, $nombre]) {
            $desde = trim((string) ($_REQUEST[$d] ?? ''));
            $hasta = trim((string) ($_REQUEST[$h] ?? ''));
            if ($desde !== '' && $hasta !== '' && strtotime($hasta) !== false && strtotime($desde) !== false
                && strtotime($hasta) < strtotime($desde)) {
                throw new \InvalidArgumentException(sprintf(
                    'En %s, "Hasta" (%s) no puede ser anterior a "Desde" (%s).',
                    $nombre, date('d-m-Y', strtotime($hasta)), date('d-m-Y', strtotime($desde))
                ));
            }
        }
    }

    /** Marca la conexión de esta petición para que el botón "Cancelar" pueda cortarla. */
    private function marcarConsultaCancelable(): void
    {
        $etiqueta = self::etiquetaConsulta();
        if ($etiqueta !== null) {
            try {
                $this->repository->etiquetarConexion($etiqueta);
            } catch (\Throwable $e) {
                // Sin etiqueta la consulta sigue funcionando; solo no se podrá cancelar.
                error_log('ReporteInventario etiquetarConexion: ' . $e->getMessage());
            }
        }
    }

    /** ¿La excepción es la cancelación pedida con el botón "Cancelar"? (SQLSTATE 57014) */
    private static function esConsultaCancelada(\Throwable $e): bool
    {
        for (; $e !== null; $e = $e->getPrevious()) {
            if ($e instanceof \PDOException && (string) $e->getCode() === '57014') {
                return true;
            }
        }
        return false;
    }

    /**
     * Botón "Cancelar" de la barra de progreso (y del aviso "Generando…" de Excel/PDF): corta
     * en PostgreSQL la consulta que lanzó ESTE usuario con ese id_consulta. El navegador ya
     * abortó su petición; sin esto, la base seguiría trabajando hasta terminar la consulta.
     */
    public function cancelarConsultaAjax(): void
    {
        $this->requireLeer();
        $this->liberarSesion();
        header('Content-Type: application/json');

        $etiqueta = self::etiquetaConsulta();
        if ($etiqueta === null) {
            echo json_encode(['ok' => false, 'error' => 'Consulta no válida.']);
            exit;
        }
        try {
            $canceladas = $this->repository->cancelarConsultaEtiquetada($etiqueta);
            echo json_encode(['ok' => true, 'canceladas' => $canceladas]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => 'No se pudo cancelar la consulta.']);
        }
        exit;
    }

    /**
     * Suelta el candado del archivo de sesión. PHP lo mantiene tomado durante toda la
     * petición, así que mientras corre un "Mostrar" o una exportación de varios segundos,
     * cualquier otra petición del mismo usuario (abrir otro módulo, el buscador de
     * productos, los contadores del navbar) queda esperando en fila. Llamarlo solo en
     * acciones de lectura y DESPUÉS de los guards: $_SESSION se sigue pudiendo leer, pero
     * lo que se escriba después ya no se guarda.
     */
    private function liberarSesion(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    /**
     * Comprime con gzip la respuesta JSON si el navegador lo acepta. Un "Mostrar" con 5.000
     * filas son ~5 MB de HTML y la configuración por defecto de Apache no comprime
     * application/json: comprimido baja a unos cientos de KB. Si ya hay compresión de PHP
     * activa, no se apila otra.
     */
    private function comprimirRespuesta(): void
    {
        if (!headers_sent() && extension_loaded('zlib') && !ini_get('zlib.output_compression')) {
            ob_start('ob_gzhandler');
        }
    }

    // ────────────────────────────────────────────────────────────────
    // INDEX
    // ────────────────────────────────────────────────────────────────
    public function index(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $nivel     = (int) ($_SESSION['nivel'] ?? 1);

        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista(self::RUTA_MODULO);

        $bodegaRepo = new BodegaRepository();
        $bodegas    = $bodegaRepo->getBodegasPermitidas($idUsuario, $idEmpresa, $nivel);
        // Consignaciones no se limita por bodega (ver getFiltrosConsignaciones()): su filtro
        // ofrece todas. Sin bodegas denegadas (lo normal) es la misma lista.
        $bodegasConsignaciones = $this->bodegasDenegadas() ? $bodegaRepo->getBodegasEmpresa($idEmpresa) : $bodegas;
        $categorias = (new CategoriaRepository())->getCombo($idEmpresa);
        $marcas     = (new MarcaRepository())->getCombo($idEmpresa);
        $vendedores    = (new VendedorRepository())->getVendedoresActivos($idEmpresa);
        // Año, Origen y Usuario de Movimientos NO se consultan aquí: los tres recorren el
        // kardex de la empresa y retrasaban la aparición de la página aunque el usuario aún
        // no hubiera pedido nada. La vista los pide después con opcionesMovimientosAjax().
        $responsables  = (new \App\repositories\modulos\ResponsableTrasladoRepository())->listarPorEmpresa($idEmpresa);

        // Pestañas visibles (configuradas por usuario en /config/permisos-modulos) y cuál
        // arranca activa: la primera visible, en el orden de la barra.
        $pestanas       = $this->pestanasPermitidas();
        $pestanaInicial = (string) (array_key_first(array_filter($pestanas)) ?? '');

        $this->viewWithLayout('layouts.main', 'modulos/reporte_inventarios/index', [
            'titulo'     => 'Reporte de Inventarios',
            'perm'       => $this->getPermisos(),
            'pestanas'       => $pestanas,
            'pestanaInicial' => $pestanaInicial,
            'vistaConfig'=> $prefsVista,
            'rutaModulo' => self::RUTA_MODULO,
            'bodegas'    => $bodegas,
            'bodegasConsignaciones' => $bodegasConsignaciones,
            'categorias' => $categorias,
            'marcas'     => $marcas,
            'vendedores' => $vendedores,
            'responsables' => $responsables,
            // Comprobación con Contabilidad (botón de la pestaña Auditoría): con acceso a Estados Financieros.
            'puedeComprobarContabilidad' => !empty($pestanas['auditoria']) && $this->puedeComprobarContabilidad(),
            'fullWidth'  => true,
            'base'       => BASE_URL,
        ]);
    }

    /**
     * Opciones de los selectores Año, Origen y Usuario de la pestaña Movimientos. Se piden
     * por AJAX cuando la página ya está a la vista (RI_Movimientos.cargarOpciones): salen del
     * kardex de la empresa y, en una base grande sin los índices de
     * database/20260916_reporte_inventarios_indices_ajuste.sql, cuestan varios recorridos
     * completos que antes demoraban la apertura del módulo.
     */
    public function opcionesMovimientosAjax(): void
    {
        $this->requireLeer();
        $this->requirePestana('movimientos');
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $this->liberarSesion();

        try {
            $inventarioRepo = new InventarioRepository();
            $origenes = array_values(array_filter(
                array_map('strval', $inventarioRepo->getTiposReferencia($idEmpresa)),
                static fn(string $o) => $o !== 'ajuste_manual'   // ya va fijo en la vista
            ));
            $this->json([
                'ok'       => true,
                'anios'    => array_map('intval', $this->repository->getAniosMovimientos($idEmpresa)),
                'origenes' => array_map(static fn(string $o) => [
                    'valor' => $o,
                    'label' => ReporteInventarioRepository::labelOrigen($o),
                ], $origenes),
                'usuarios' => array_map(static fn(array $u) => [
                    'id' => (int) $u['id'], 'nombre' => (string) $u['nombre'],
                ], $inventarioRepo->getUsuariosConMovimientos($idEmpresa)),
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'error' => 'No se pudieron cargar las opciones de Movimientos.'], 500);
        }
    }

    // ────────────────────────────────────────────────────────────────
    // FILTROS POR PESTAÑA
    // ────────────────────────────────────────────────────────────────
    /**
     * Nivel de desglose de la pestaña Existencias: GENERAL (una fila por
     * producto×bodega, manda el selector "Agrupar por") o uno de los tres
     * desgloses por debajo de ese nivel (LOTE, CADUCIDAD, LOTE_CADUCIDAD),
     * que definen las filas por sí solos.
     *
     * Acepta además los valores antiguos LOTE/NUP/CADUCIDAD que llegaban por
     * `agrupar_por` (enlaces de exportación o pestañas abiertas antes del
     * cambio): los tres hacían el desglose máximo, así que se mapean a
     * LOTE_CADUCIDAD y siguen mostrando exactamente lo mismo.
     */
    private function resolverDesglose(): string
    {
        $desglose = strtoupper(trim((string) ($_REQUEST['desglose'] ?? '')));
        if (in_array($desglose, self::DESGLOSES_EXISTENCIAS, true) || $desglose === self::DESGLOSE_CONSIGNACION) {
            return $desglose;
        }
        $agrupar = strtoupper(trim((string) ($_REQUEST['agrupar_por'] ?? '')));
        if (in_array($agrupar, ['LOTE', 'NUP', 'CADUCIDAD'], true)) {
            return 'LOTE_CADUCIDAD';
        }
        return 'GENERAL';
    }

    /**
     * En "En general" la fila es el producto en la bodega y suma TODO su kardex: un filtro de
     * lote, NUP o caducidad solo decidía qué productos aparecían, y el Stock seguía siendo el
     * de todos los lotes. Movimientos, con el mismo filtro, muestra el saldo de ese lote, así
     * que las dos pestañas daban números distintos. Con uno de esos filtros se baja al
     * desglose que sí los aplica sobre la suma (la vista hace lo mismo al pulsar Mostrar;
     * esto cubre exportaciones y enlaces armados antes).
     */
    private static function desgloseSegunFiltrosDeLote(string $desglose, string $lote, string $nup, string $cadDesde, string $cadHasta): string
    {
        if ($desglose !== 'GENERAL') {
            return $desglose;
        }
        // Los desgloses aplican los cuatro filtros sobre la suma; solo cambia cómo se parten
        // las filas. El NUP solo tiene columna en "Lote + caducidad".
        if ($nup !== '') {
            return 'LOTE_CADUCIDAD';
        }
        if ($lote !== '') {
            return 'LOTE';
        }
        if ($cadDesde !== '' || $cadHasta !== '') {
            return 'CADUCIDAD';
        }
        return $desglose;
    }

    /** Opciones del selector Vencimiento de Existencias (clave => etiqueta). */
    private const VENCIMIENTOS = [
        'CADUCADOS'     => 'Caducados',
        'POR_VENCER_30' => 'Vencen en 30 días',
        'POR_VENCER_90' => 'Vencen en 90 días',
        'VIGENTES'      => 'Vigentes (no caducados)',
    ];

    /**
     * Convierte el selector Vencimiento en un rango de caducidad y lo cruza con el que el
     * usuario haya escrito a mano (se queda la intersección). Así todo lo demás —el cambio
     * automático a "Por caducidad", el seguimiento de negativos, Excel y PDF— funciona igual
     * que con las fechas escritas. La referencia es la fecha de corte ("Saldo al") o hoy:
     *  - Caducados: caducidad ANTERIOR a la referencia (el día de la caducidad aún es válido).
     *  - Vencen en N días: desde la referencia hasta referencia + N.
     *  - Vigentes: desde la referencia en adelante.
     * Los lotes sin fecha de caducidad no entran en ninguna opción.
     *
     * @return array{0: string, 1: string} [desde, hasta] en Y-m-d ('' = sin límite)
     */
    private static function rangoCaducidadConVencimiento(string $desde, string $hasta, string $vencimiento, string $corte): array
    {
        if (!isset(self::VENCIMIENTOS[$vencimiento])) {
            return [$desde, $hasta];
        }
        $ref = ($corte !== '' && strtotime($corte) !== false) ? strtotime($corte) : strtotime('today');
        [$vDesde, $vHasta] = match ($vencimiento) {
            'CADUCADOS'     => ['', date('Y-m-d', strtotime('-1 day', $ref))],
            'POR_VENCER_30' => [date('Y-m-d', $ref), date('Y-m-d', strtotime('+30 days', $ref))],
            'POR_VENCER_90' => [date('Y-m-d', $ref), date('Y-m-d', strtotime('+90 days', $ref))],
            default         => [date('Y-m-d', $ref), ''],
        };
        // Intersección: el desde más tardío y el hasta más temprano (Y-m-d compara como texto).
        $desdeFinal = max($desde, $vDesde);
        $hastaFinal = ($hasta === '') ? $vHasta : (($vHasta === '') ? $hasta : min($hasta, $vHasta));
        return [$desdeFinal, $hastaFinal];
    }

    private function getFiltrosExistencias(): array
    {
        $vencimiento = (string) ($_REQUEST['vencimiento'] ?? '');
        if (!isset(self::VENCIMIENTOS[$vencimiento])) {
            $vencimiento = '';
        }
        [$cadDesde, $cadHasta] = self::rangoCaducidadConVencimiento(
            (string) ($_REQUEST['fecha_caducidad_desde'] ?? ''),
            (string) ($_REQUEST['fecha_caducidad_hasta'] ?? ''),
            $vencimiento,
            (string) ($_REQUEST['fecha_corte'] ?? '')
        );
        return [
            'desglose'     => self::desgloseSegunFiltrosDeLote(
                $this->resolverDesglose(),
                trim((string) ($_REQUEST['numero_lote'] ?? '')),
                trim((string) ($_REQUEST['nup'] ?? '')),
                $cadDesde,
                $cadHasta
            ),
            'vencimiento'  => $vencimiento,
            'agrupar_por'  => $_REQUEST['agrupar_por'] ?? 'NINGUNO',
            'id_bodega'    => $_REQUEST['id_bodega']    ?? '',
            'id_categoria' => $_REQUEST['id_categoria'] ?? '',
            'id_marca'     => $_REQUEST['id_marca']     ?? '',
            'id_producto'  => $_REQUEST['id_producto']  ?? '',
            'estado_stock' => $_REQUEST['estado_stock'] ?? '',
            'consignado'   => $_REQUEST['consignado'] ?? '',
            'fecha_corte'  => $_REQUEST['fecha_corte'] ?? '',
            'numero_lote'  => trim($_REQUEST['numero_lote'] ?? ''),
            'nup'          => trim($_REQUEST['nup'] ?? ''),
            'fecha_caducidad_desde' => $cadDesde,
            'fecha_caducidad_hasta' => $cadHasta,
            'orden'        => $_REQUEST['orden'] ?? '',
            'dir'          => $_REQUEST['dir'] ?? 'ASC',
            'buscar'       => trim($_REQUEST['buscar']  ?? ''),
            'bodegas_denegadas' => $this->bodegasDenegadas(),
        ];
    }

    /**
     * Traduce los filtros de Existencias a los que entiende la consulta de consignaciones,
     * para el desglose "Lote + consignación". Los de esa pestaña que no tienen equivalente
     * (estado de stock, agrupación, orden) no se trasladan: ahí la fila es una línea de
     * consignación, no un par producto×bodega. La fecha de corte se traduce a "emitidas
     * hasta esa fecha", que es lo que significa un corte en este reporte.
     */
    private static function filtrosConsignacionDesdeExistencias(array $filtros): array
    {
        return [
            'estado'       => 'TODOS',
            'id_bodega'    => $filtros['id_bodega']    ?? '',
            'id_categoria' => $filtros['id_categoria'] ?? '',
            'id_marca'     => $filtros['id_marca']     ?? '',
            'id_producto'  => $filtros['id_producto']  ?? '',
            'buscar'       => $filtros['buscar']       ?? '',
            'numero_lote'  => $filtros['numero_lote']  ?? '',
            'nup'          => $filtros['nup']          ?? '',
            'fecha_caducidad_desde' => $filtros['fecha_caducidad_desde'] ?? '',
            'fecha_caducidad_hasta' => $filtros['fecha_caducidad_hasta'] ?? '',
            'fecha_hasta'  => $filtros['fecha_corte'] ?? '',
            'bodegas_denegadas' => $filtros['bodegas_denegadas'] ?? [],
        ];
    }

    private function getFiltrosMovimientos(): array
    {
        return [
            'agrupar_por'     => $_REQUEST['agrupar_por'] ?? 'NINGUNO',
            'fecha_desde'     => $_REQUEST['fecha_desde'] ?? '',
            'fecha_hasta'     => $_REQUEST['fecha_hasta'] ?? '',
            'id_bodega'       => $_REQUEST['id_bodega']    ?? '',
            'id_producto'     => $_REQUEST['id_producto']  ?? '',
            'id_categoria'    => $_REQUEST['id_categoria'] ?? '',
            'id_marca'        => $_REQUEST['id_marca']     ?? '',
            'tipo_movimiento' => $_REQUEST['tipo_movimiento'] ?? '',
            'referencia_tipo' => $_REQUEST['referencia_tipo'] ?? '',
            'id_usuario'      => $_REQUEST['id_usuario']   ?? '',
            'numero_lote'     => trim($_REQUEST['numero_lote'] ?? ''),
            'nup'             => trim($_REQUEST['nup'] ?? ''),
            'fecha_caducidad_desde' => $_REQUEST['fecha_caducidad_desde'] ?? '',
            'fecha_caducidad_hasta' => $_REQUEST['fecha_caducidad_hasta'] ?? '',
            'observaciones'   => trim($_REQUEST['observaciones'] ?? ''),
            'buscar'          => trim($_REQUEST['buscar'] ?? ''),
            // "1" = ocultar los reversos/reactivaciones que se compensan (ver
            // ReporteInventarioRepository::cteCorreccionesAnuladas()). Sin el parámetro
            // (enlaces viejos) se muestran todos, como antes.
            'ocultar_correcciones' => ($_REQUEST['ocultar_correcciones'] ?? '') === '1',
            'bodegas_denegadas' => $this->bodegasDenegadas(),
        ];
    }

    private function getFiltrosValorizacion(): array
    {
        return [
            'agrupar_por'  => $_REQUEST['agrupar_por'] ?? 'PRODUCTO',
            'id_bodega'    => $_REQUEST['id_bodega']    ?? '',
            'id_categoria' => $_REQUEST['id_categoria'] ?? '',
            'id_marca'     => $_REQUEST['id_marca']     ?? '',
            'id_producto'  => $_REQUEST['id_producto']  ?? '',
            'bodegas_denegadas' => $this->bodegasDenegadas(),
        ];
    }

    /** Vista del catálogo «Personalizar» (ColumnasReporte) de cada «Agrupar por» de Consignaciones. */
    private const VISTAS_CONSIGNACIONES = [
        'NINGUNO'  => 'CONS_DETALLE',
        'CLIENTE'  => 'CONS_CLIENTE',
        'PRODUCTO' => 'CONS_PRODUCTO',
    ];

    /**
     * Columnas de Consignaciones según «Personalizar» (empresa + usuario de la sesión) para un
     * modo de agrupación: ['pantalla', 'excel', 'pdf' => clave => definición, 'horizontal'].
     */
    private function columnasConsignaciones(string $modo): array
    {
        return $this->columnasVista(self::VISTAS_CONSIGNACIONES[$modo] ?? self::VISTAS_CONSIGNACIONES['NINGUNO']);
    }

    // ─── «Personalizar» en todas las pestañas (ColumnasReporte, ruta de este módulo) ─────
    // Cada pestaña elige su vista según su «Detalle» / «Agrupar por»; pantalla, Excel y PDF
    // se pintan recorriendo las columnas que resuelve el servicio (empresa + usuario).

    /** Columnas resueltas de una vista: ['pantalla', 'excel', 'pdf' => clave => definición, 'horizontal']. */
    private function columnasVista(string $vista): array
    {
        return \App\Services\modulos\ReportePersonalizacionService::crear()
            ->resolver((int) $_SESSION['id_empresa'], self::RUTA_MODULO, $vista);
    }

    /** Vista de Existencias para un modo (desglose o agrupación). */
    private static function vistaExistencias(string $modo): string
    {
        return match ($modo) {
            'NINGUNO'                   => 'EX_DETALLE',
            'LOTE'                      => 'EX_LOTE',
            'CADUCIDAD'                 => 'EX_CADUCIDAD',
            'LOTE_CADUCIDAD'            => 'EX_LOTE_CADUCIDAD',
            self::DESGLOSE_CONSIGNACION => 'EX_LOTE_CONSIGNACION',
            'PRODUCTO'                  => 'EX_PRODUCTO',
            'CATEGORIA', 'BODEGA'       => 'EX_GRUPO',
            // Igual que las consultas: un valor desconocido es el detallado.
            default                     => 'EX_DETALLE',
        };
    }

    private static function vistaMovimientos(string $modo): string
    {
        return match ($modo) {
            'PRODUCTO' => 'MV_PRODUCTO',
            'BODEGA', 'TIPO', 'ORIGEN', 'FECHA', 'MES' => 'MV_GRUPO',
            default    => 'MV_DETALLE',
        };
    }

    private static function vistaValorizacion(string $modo): string
    {
        return $modo === 'PRODUCTO' ? 'VA_PRODUCTO' : 'VA_GRUPO';
    }

    /** Lo que el JS necesita para dibujar la cabecera: una entrada por columna visible, en orden. */
    private static function columnasJs(array $pantalla): array
    {
        $out = [];
        foreach ($pantalla as $k => $c) {
            $out[] = [
                'clave'  => $k,
                'titulo' => $c['titulo'],
                'clase'  => \App\Helpers\ColumnasReporte::claseAlinear($c['alinear']),
                'sort'   => $c['sort'] ?? null,
                'tip'    => $c['tip'] ?? null,
            ];
        }
        return $out;
    }

    /**
     * Columnas de un archivo (Excel o PDF) de una vista, sin las claves de $quitar (columnas que
     * dependen de los datos, p. ej. Saldo de Movimientos). Si todo quedó oculto, las del otro medio.
     *
     * @return array{0: array<string,array>, 1: bool} [columnas, horizontal]
     */
    private function columnasArchivo(string $vista, string $medio, array $quitar = []): array
    {
        $cols = $this->columnasVista($vista);
        $sin  = static fn(array $c): array => array_diff_key($c, array_flip($quitar));
        $columnas = $sin($medio === 'pdf' ? $cols['pdf'] : $cols['excel']);
        if (!$columnas) {
            $columnas = $sin($medio === 'pdf' ? $cols['excel'] : $cols['pdf']);
        }
        return [$columnas, $cols['horizontal']];
    }

    /**
     * Encabezados y filas de un archivo recorriendo las columnas: $valor($fila, $clave) da cada
     * celda. Encabezado: el `corto` en el PDF y el del Excel en el Excel.
     *
     * @return array{0: array, 1: array}
     */
    private static function exportPorColumnas(array $rows, array $columnas, string $medio, callable $valor): array
    {
        $headers = [];
        foreach ($columnas as $c) {
            $headers[] = $medio === 'pdf' ? $c['corto'] : (string) ($c['excel'][0] ?? $c['titulo']);
        }
        $claves = array_keys($columnas);
        $data = array_map(static fn($r) => array_map(static fn($k) => $valor($r, $k), $claves), $rows);
        return [$headers, $data];
    }

    /** Anchos (%) del PDF repartidos entre las columnas dadas, en su orden. */
    private static function anchosPdf(array $columnas): array
    {
        return array_values(\App\Helpers\ColumnasReporte::anchosPdf(array_map(static fn(array $c): float => $c['ancho'], $columnas)));
    }

    private function getFiltrosConsignaciones(): array
    {
        $agrupar = (string) ($_REQUEST['agrupar_por'] ?? 'NINGUNO');
        $saldo   = strtoupper((string) ($_REQUEST['saldo_documento'] ?? ''));
        $filtros = [
            'agrupar_por'        => isset(self::VISTAS_CONSIGNACIONES[$agrupar]) ? $agrupar : 'NINGUNO',
            // Filtro «Saldo»: '' todas, 'CON' solo las que el cliente aún tiene en su poder,
            // 'SIN' solo las liquidadas (ReporteInventarioRepository::filtrarSaldoDocumento()).
            'saldo_documento'    => in_array($saldo, ['CON', 'SIN'], true) ? $saldo : '',
            'estado'             => $_REQUEST['estado'] ?? 'TODOS',
            'id_cliente'         => $_REQUEST['id_cliente']  ?? '',
            'id_producto'        => $_REQUEST['id_producto'] ?? '',
            'id_bodega'          => $_REQUEST['id_bodega']   ?? '',
            'id_marca'           => $_REQUEST['id_marca']    ?? '',
            'id_vendedor'        => $_REQUEST['id_vendedor'] ?? '',
            'id_responsable_traslado' => $_REQUEST['id_responsable_traslado'] ?? '',
            'fecha_desde'        => $_REQUEST['fecha_desde'] ?? '',
            'fecha_hasta'        => $_REQUEST['fecha_hasta'] ?? '',
            'numero_lote'        => trim($_REQUEST['numero_lote'] ?? ''),
            'nup'                => trim($_REQUEST['nup'] ?? ''),
            'fecha_caducidad_desde' => $_REQUEST['fecha_caducidad_desde'] ?? '',
            'fecha_caducidad_hasta' => $_REQUEST['fecha_caducidad_hasta'] ?? '',
            'secuencial'         => trim($_REQUEST['secuencial'] ?? ''),
            // Sin 'bodegas_denegadas' a propósito: la consignación es un documento de venta y
            // quien tiene esta pestaña la consulta entera (listado, detalle, PDF y Excel),
            // aunque la emitiera otro usuario desde una bodega a la que él no tiene acceso.
        ];

        // Un filtro oculto con «Personalizar» (empresa o usuario) no filtra: vuelve a su valor
        // por defecto aunque el navegador mande otro.
        return \App\Services\modulos\ReportePersonalizacionService::crear()
            ->aplicarFiltrosOcultos((int) $_SESSION['id_empresa'], self::RUTA_MODULO, $filtros);
    }

    private function getFiltrosAuditoria(): array
    {
        return [
            'id_bodega'      => $_REQUEST['id_bodega']   ?? '',
            'id_producto'    => $_REQUEST['id_producto'] ?? '',
            'buscar'         => trim($_REQUEST['buscar'] ?? ''),
            'bodegas_denegadas' => $this->bodegasDenegadas(),
        ];
    }

    // ────────────────────────────────────────────────────────────────
    // GENERAR (AJAX) — dispatcher por pestaña
    // ────────────────────────────────────────────────────────────────
    public function generarAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $tab = $this->normalizarPestana($_REQUEST['tab'] ?? 'existencias');
            $this->requirePestana($tab);
            $this->liberarSesion();
            self::validarRangosFechas();
            $this->comprimirRespuesta();
            $this->marcarConsultaCancelable();

            $resultado = match ($tab) {
                'movimientos'    => $this->generarMovimientos($idEmpresa),
                'valorizacion'   => $this->generarValorizacion($idEmpresa),
                'consignaciones' => $this->generarConsignaciones($idEmpresa),
                'auditoria'      => $this->generarAuditoria($idEmpresa),
                default          => $this->generarExistencias($idEmpresa),
            };

            // El tamaño del JSON SIN comprimir viaja en una cabecera propia para que la
            // barra de progreso del navegador pueda mostrar un % de descarga real:
            // Content-Length lo pone ob_gzhandler y mide el gzip (unos cientos de KB),
            // no los megas que el navegador va recibiendo ya descomprimidos.
            $json = (string) json_encode(array_merge(['ok' => true], $resultado));
            header('X-Json-Bytes: ' . strlen($json));
            echo $json;
        } catch (\Throwable $e) {
            if (self::esConsultaCancelada($e)) {
                // El usuario pulsó "Cancelar": no es un error del sistema, no se registra.
                echo json_encode(['ok' => false, 'cancelada' => true, 'error' => 'Consulta cancelada.']);
                exit;
            }
            if ($e instanceof \InvalidArgumentException) {
                // Filtro mal puesto (p. ej. rango de fechas invertido): se explica, no es un error del sistema.
                echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
                exit;
            }
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            error_log('ReporteInventario Exception: ' . $e->getMessage() . ' on line ' . $e->getLine());
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    private function generarExistencias(int $idEmpresa): array
    {
        $filtros  = $this->getFiltrosExistencias();
        $desglose = $filtros['desglose'];

        // El desglose (por lote / por caducidad) define las filas por sí solo: cuando
        // está activo, "Agrupar por" no pinta nada — la vista lo deshabilita.
        $limite = ReporteInventarioRepository::LIMITE_FILAS_PANTALLA;
        if ($desglose === self::DESGLOSE_CONSIGNACION) {
            // Este desglose sirve datos de consignaciones desde Existencias: se exige
            // además ver la pestaña Consignaciones (la vista solo ofrece la opción si la ve).
            $this->requirePestana('consignaciones');
            $modo = $desglose;
            $rows = $this->repository->getConsignacionesDetalle(
                $idEmpresa,
                self::filtrosConsignacionDesdeExistencias($filtros),
                (string) ($filtros['consignado'] ?? ''),
                $limite
            );
        } elseif ($desglose !== 'GENERAL') {
            $modo = $desglose;
            $rows = $this->repository->getExistenciasPorDesglose($idEmpresa, $filtros, $desglose, $limite);
        } else {
            $modo = $filtros['agrupar_por'];
            $rows = match ($modo) {
                'PRODUCTO'   => $this->repository->getExistenciasAgrupadoProducto($idEmpresa, $filtros),
                'CATEGORIA'  => $this->repository->getExistenciasAgrupadoCategoria($idEmpresa, $filtros),
                'BODEGA'     => $this->repository->getExistenciasAgrupadoBodega($idEmpresa, $filtros),
                default      => $this->repository->getExistenciasDetalle($idEmpresa, $filtros, $limite),
            };
        }
        // El repositorio pide una fila de más para poder distinguir "justo el tope" de
        // "hay más": si llegó, se recorta y la tabla lo dice en su última fila.
        $hayMas = count($rows) > $limite;
        if ($hayMas) {
            $rows = array_slice($rows, 0, $limite);
        }
        // Sin KPIs: la pantalla no muestra ninguno en esta pestaña y calcularlos obligaba
        // a repetir la consulta completa en cada Mostrar (medido: 14,5 s con 10.000 pares producto×bodega). El único
        // indicador que sí se usa, el de Auditoría, se cuenta en PHP sobre las filas ya traídas.
        // Sin rawData por lo mismo: el front-end nunca lo lee y duplicaba la respuesta
        // (5.000 filas: 7 MB con él, 4,7 MB sin él, antes de comprimir).

        // Filtros que RECORTAN el kardex que suma cada fila. El seguimiento de un
        // negativo tiene que aplicarlos igual o su saldo no cuadrará con la fila.
        //
        // Cuáles son depende del nivel, y no es lo mismo en los dos:
        //  - En los desgloses (getExistenciasPorDesglose → buildWhereExistenciasKardex)
        //    lote/NUP/caducidad se aplican SOBRE el kardex, así que sí recortan la suma.
        //  - En "En general" (baseExistencias) esos tres son un EXISTS que solo decide
        //    qué producto×bodega aparece; la suma es de todo el kardex del par. Mandarlos
        //    haría que el seguimiento sumara menos que la fila.
        // La fecha de corte recorta en los dos.
        $filtrosSaldo = ['fecha_corte' => (string) ($filtros['fecha_corte'] ?? '')];
        if (in_array($desglose, self::DESGLOSES_EXISTENCIAS, true)) {
            $filtrosSaldo += [
                'numero_lote'           => (string) ($filtros['numero_lote'] ?? ''),
                'nup'                   => (string) ($filtros['nup'] ?? ''),
                'fecha_caducidad_desde' => (string) ($filtros['fecha_caducidad_desde'] ?? ''),
                'fecha_caducidad_hasta' => (string) ($filtros['fecha_caducidad_hasta'] ?? ''),
            ];
        }
        // Columnas visibles según «Personalizar»: la cabecera (JS) y cada fila recorren las mismas claves.
        $pantalla = $this->columnasVista(self::vistaExistencias($modo))['pantalla'];
        $claves   = array_keys($pantalla);
        $colSpan  = max(1, count($claves));

        return [
            'rows'       => $this->renderRows($rows, fn($r) => $this->filaExistencias($r, $modo, $claves), $colSpan)
                            . ($hayMas ? self::filaTopeAlcanzado($limite, $colSpan) : ''),
            'agrupacion' => $modo,
            'columnas'   => self::columnasJs($pantalla),
            // Con qué filtros se pintó ESTA tabla, para que el seguimiento de un negativo
            // reproduzca la misma suma (el formulario puede haber cambiado sin pulsar Mostrar).
            'filtros_saldo' => $filtrosSaldo,
            'tope'       => $hayMas ? $limite : null,
        ];
    }

    private function generarMovimientos(int $idEmpresa): array
    {
        $filtros = $this->getFiltrosMovimientos();
        $modo = $filtros['agrupar_por'];
        $limite = ReporteInventarioRepository::LIMITE_FILAS_PANTALLA;

        $rows = match ($modo) {
            'PRODUCTO' => $this->repository->getMovimientosAgrupadoProducto($idEmpresa, $filtros),
            'BODEGA'   => $this->repository->getMovimientosAgrupadoBodega($idEmpresa, $filtros),
            'TIPO'     => $this->repository->getMovimientosAgrupadoTipo($idEmpresa, $filtros),
            'ORIGEN'   => $this->repository->getMovimientosAgrupadoOrigen($idEmpresa, $filtros),
            'FECHA'    => $this->repository->getMovimientosAgrupadoFecha($idEmpresa, $filtros),
            'MES'      => $this->repository->getMovimientosAgrupadoMes($idEmpresa, $filtros),
            default    => $this->repository->getMovimientosDetalle($idEmpresa, $filtros, $limite),
        };
        $hayMas = count($rows) > $limite;
        if ($hayMas) {
            $rows = array_slice($rows, 0, $limite);
        }
        // Sin KPIs: la pantalla no muestra ninguno en esta pestaña y calcularlos obligaba
        // a repetir la consulta completa en cada Mostrar (medido: una segunda pasada completa sobre el kardex). El único
        // indicador que sí se usa, el de Auditoría, se cuenta en PHP sobre las filas ya traídas.

        // Con filtros de Tipo/Origen/Usuario/Observaciones el saldo corrido no es stock: el
        // detalle va sin la columna Saldo.
        $conSaldo = ReporteInventarioRepository::saldoCorridoEsStock($filtros);
        // Columnas visibles según «Personalizar»; sin Saldo cuando el saldo corrido no es stock.
        $pantalla = $this->columnasVista(self::vistaMovimientos($modo))['pantalla'];
        if (!$conSaldo) {
            unset($pantalla['saldo']);
        }
        $claves  = array_keys($pantalla);
        $colSpan = max(1, count($claves));

        return [
            'rows'       => $this->renderRows($rows, fn($r) => $this->filaMovimientos($r, $modo, $claves), $colSpan)
                            . ($hayMas ? self::filaTopeAlcanzado($limite, $colSpan) : ''),
            'agrupacion' => $modo,
            'columnas'   => self::columnasJs($pantalla),
            'con_saldo'  => $conSaldo,
            'tope'       => $hayMas ? $limite : null,
            'resumen'    => $this->htmlResumenCuadre($idEmpresa, $filtros),
        ];
    }

    /**
     * Bloque sobre la tabla de Movimientos:
     *  - con un producto elegido, el resumen de cuadre por bodega (saldo inicial + entradas
     *    − salidas ± correcciones = saldo final, contra lo que dice Existencias);
     *  - con filtros de tipo/origen/usuario/observaciones, el aviso de que la columna Saldo
     *    se ocultó (sería el acumulado de lo filtrado, no el stock);
     *  - sin producto, una línea que dice cómo obtener el resumen.
     */
    private function htmlResumenCuadre(int $idEmpresa, array $filtros): string
    {
        if (!ReporteInventarioRepository::saldoCorridoEsStock($filtros)) {
            return '<div class="small text-muted mb-2 px-1"><i class="bi bi-info-circle me-1"></i>'
                . 'Con un filtro de Tipo, Origen, Usuario u Observaciones no se muestra la columna Saldo ni el resumen de cuadre. '
                . 'Para verlos, quite esos filtros y elija un producto.</div>';
        }
        if (!ReporteInventarioRepository::resumenCuadreAplica($filtros)) {
            return '<div class="small text-muted mb-2 px-1"><i class="bi bi-info-circle me-1"></i>'
                . 'Elija un producto para ver el resumen de cuadre (saldo inicial, entradas, salidas y correcciones) '
                . 'y compararlo con Existencias.</div>';
        }

        $filas = $this->repository->getResumenCuadre($idEmpresa, $filtros);
        if (empty($filtros['fecha_hasta'])) {
            $alCorte = 'hoy';
        } else {
            $alCorte = 'al ' . date('d-m-Y', strtotime((string) $filtros['fecha_hasta']));
        }
        $desde = !empty($filtros['fecha_desde']) ? date('d-m-Y', strtotime((string) $filtros['fecha_desde'])) : '';
        $num = static fn(float $v) => number_format($v, 2);
        $signo = static fn(float $v) => ($v > 0 ? '+' : ($v < 0 ? '−' : '')) . number_format(abs($v), 2);

        $alcance = [];
        if (($filtros['numero_lote'] ?? '') !== '') $alcance[] = 'lote <strong>' . htmlspecialchars($filtros['numero_lote']) . '</strong>';
        if (($filtros['nup'] ?? '') !== '')         $alcance[] = 'NUP <strong>' . htmlspecialchars($filtros['nup']) . '</strong>';
        if (($filtros['fecha_caducidad_desde'] ?? '') !== '' || ($filtros['fecha_caducidad_hasta'] ?? '') !== '') $alcance[] = 'caducidad filtrada';

        $html = '<div class="card border-0 shadow-sm rounded-3 mb-3">'
            . '<div class="card-header bg-white border-bottom py-2 px-3 d-flex flex-wrap align-items-center gap-2">'
            . '<h6 class="mb-0 fw-bold"><i class="bi bi-clipboard-check me-2 text-primary"></i>Resumen de cuadre</h6>'
            . '<span class="small text-muted">' . ($desde !== '' ? 'del ' . $desde . ' ' : '') . ($alCorte === 'hoy' ? 'hasta hoy' : $alCorte)
            . ($alcance ? ' · ' . implode(' · ', $alcance) : '') . '</span>'
            . '</div>';

        if (empty($filas)) {
            return $html . '<div class="card-body small text-muted py-3 px-3">Este producto no tiene movimientos ni saldo con los filtros elegidos.</div></div>';
        }

        $html .= '<div class="card-body p-0"><div class="ri-mv-resumen-scroll w-100"><table class="table table-sm mb-0 align-middle small">'
            . '<thead class="table-light"><tr class="text-secondary">'
            . '<th class="ps-3">Bodega</th>'
            . '<th class="text-end">Saldo inicial</th>'
            . '<th class="text-end" title="Compras, retornos, reingresos, ajustes de entrada…">+ Entradas</th>'
            . '<th class="text-end" title="Consignaciones, facturas, ajustes de salida…">− Salidas</th>'
            . '<th class="text-end" title="Reversos al pasar un documento a Borrador/Anulado, reactivaciones, eliminaciones y ediciones">± Correcciones</th>'
            . '<th class="text-end">= Saldo final</th>'
            . '<th class="text-end" title="Lo que muestra la pestaña Existencias ' . $alCorte . ' con los mismos filtros">Existencias ' . $alCorte . '</th>'
            . '<th class="pe-3">Cuadre</th>'
            . '</tr></thead><tbody>';

        $ocultosTotal = 0;
        foreach ($filas as $f) {
            $ocultosTotal += $f['ocultos_mov'];
            $corr = $f['correcciones_mov'] > 0
                ? $signo($f['correcciones']) . ' <span class="text-muted">(' . $f['correcciones_mov'] . ' mov.)</span>'
                : '<span class="text-muted">—</span>';
            if ($f['cuadra']) {
                $estado = '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25"><i class="bi bi-check-lg me-1"></i>Cuadra</span>';
            } else {
                $dif = $f['existencias'] - $f['saldo_final'];
                $explicacion = ($f['otro_amb_mov'] > 0 && abs($dif - $f['otro_amb_cant']) < 0.000001)
                    ? 'Diferencia de ' . $signo($dif) . ': ' . $f['otro_amb_mov'] . ' movimiento(s) de otro ambiente (pruebas/producción). Existencias los suma y Movimientos no los muestra.'
                    : 'Diferencia de ' . $signo($dif) . '. Revise la pestaña Auditoría.';
                $estado = '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25" title="' . htmlspecialchars($explicacion, ENT_QUOTES) . '">'
                    . '<i class="bi bi-exclamation-triangle me-1"></i>No cuadra</span>'
                    . '<div class="text-danger" style="font-size:.7rem;white-space:normal;min-width:240px;">' . htmlspecialchars($explicacion) . '</div>';
            }
            $html .= '<tr>'
                . '<td class="ps-3 fw-semibold">' . htmlspecialchars($f['bodega_nombre']) . '</td>'
                . '<td class="text-end">' . $num($f['saldo_inicial']) . '</td>'
                . '<td class="text-end text-success">' . ($f['entradas'] > 0 ? '+' . $num($f['entradas']) : '—') . '</td>'
                . '<td class="text-end text-danger">' . ($f['salidas'] > 0 ? '−' . $num($f['salidas']) : '—') . '</td>'
                . '<td class="text-end">' . $corr . '</td>'
                . '<td class="text-end fw-bold text-primary">' . $num($f['saldo_final']) . '</td>'
                . '<td class="text-end fw-bold">' . $num($f['existencias']) . '</td>'
                . '<td class="pe-3">' . $estado . '</td>'
                . '</tr>';
        }
        $html .= '</tbody></table></div></div>';

        $notas = [];
        if ($ocultosTotal > 0) {
            $notas[] = '<i class="bi bi-eye-slash me-1"></i>' . $ocultosTotal . ' movimiento(s) de corrección se anulan entre sí '
                . '(p. ej. un retorno pasado a Borrador y vuelto a Emitir) y están ocultos en el listado; no cambian el saldo. '
                . 'Para verlos, elija "Mostrar todas" en Correcciones.';
        }
        if ($notas) {
            $html .= '<div class="card-footer bg-white border-top py-2 px-3 small text-muted">' . implode('<br>', $notas) . '</div>';
        }
        return $html . '</div>';
    }

    private function generarValorizacion(int $idEmpresa): array
    {
        $filtros = $this->getFiltrosValorizacion();
        // Se normaliza a PRODUCTO igual que el match: así la fila sabe que debe pintar la
        // columna Código aunque llegue un "agrupar_por" desconocido.
        $modo = self::modoValorizacion($filtros['agrupar_por']);

        $rows = match ($modo) {
            'CATEGORIA' => $this->repository->getValorizacionAgrupadoCategoria($idEmpresa, $filtros),
            'BODEGA'    => $this->repository->getValorizacionAgrupadoBodega($idEmpresa, $filtros),
            'MARCA'     => $this->repository->getValorizacionAgrupadoMarca($idEmpresa, $filtros),
            default     => $this->repository->getValorizacionAgrupadoProducto($idEmpresa, $filtros),
        };
        // Sin KPIs: la pantalla no muestra ninguno en esta pestaña y calcularlos obligaba
        // a repetir la consulta completa en cada Mostrar (medido: otros 15 s, sobre la misma base que ya se acaba de consultar). El único
        // indicador que sí se usa, el de Auditoría, se cuenta en PHP sobre las filas ya traídas.

        $pantalla = $this->columnasVista(self::vistaValorizacion($modo))['pantalla'];
        $claves   = array_keys($pantalla);
        return [
            'rows'       => $this->renderRows($rows, fn($r) => $this->filaValorizacion($r, $claves), max(1, count($claves))),
            'agrupacion' => $modo,
            'columnas'   => self::columnasJs($pantalla),
        ];
    }

    private function generarConsignaciones(int $idEmpresa): array
    {
        $filtros = $this->getFiltrosConsignaciones();
        $modo = $filtros['agrupar_por'];

        $rows = match ($modo) {
            'CLIENTE'  => $this->repository->getConsignacionesAgrupadoCliente($idEmpresa, $filtros),
            'PRODUCTO' => $this->repository->getConsignacionesAgrupadoProducto($idEmpresa, $filtros),
            default    => $this->repository->getConsignacionesCabeceras($idEmpresa, $filtros),
        };

        // Sin KPIs ni rawData a propósito: la pestaña no muestra tarjetas de indicadores y el
        // front-end nunca lee `rawData`. Calcularlos obligaba a repetir entera la consulta de
        // saldos (la más cara del módulo) y a serializar dos veces el mismo resultado.
        // Columnas visibles en pantalla según «Personalizar»: la cabecera (JS) y cada fila
        // recorren la misma lista de claves.
        $columnas = $this->columnasConsignaciones($modo)['pantalla'];
        $claves   = array_keys($columnas);
        return [
            'rows'       => $this->renderRows($rows, fn($r) => $this->filaConsignaciones($r, $modo, $claves), max(1, count($claves))),
            'agrupacion' => $modo,
            'columnas'   => self::columnasJs($columnas),
        ];
    }

    private function generarAuditoria(int $idEmpresaSesion): array
    {
        $filtros = $this->getFiltrosAuditoria();
        $limite  = ReporteInventarioRepository::LIMITE_FILAS_PANTALLA;
        $rows    = $this->repository->getAuditoriaStock($idEmpresaSesion, $filtros, $limite);
        $hayMas  = count($rows) > $limite;
        if ($hayMas) {
            $rows = array_slice($rows, 0, $limite);
        }

        $pantalla = $this->columnasVista('AU_DETALLE')['pantalla'];
        $claves   = array_keys($pantalla);
        $colSpan  = max(1, count($claves));

        return [
            'rows'       => $this->renderRows($rows, fn($r) => $this->filaAuditoria($r, $claves), $colSpan)
                            . ($hayMas ? self::filaTopeAlcanzado($limite, $colSpan) : ''),
            'columnas'   => self::columnasJs($pantalla),
            // Este sí lo lee la pantalla (el contador de discrepancias), y no cuesta una
            // consulta aparte: sale de las filas ya traídas. Con tope, es "al menos N".
            'kpis'       => ['total_discrepancias' => count($rows)],
            'agrupacion' => 'NINGUNO',
            'tope'       => $hayMas ? $limite : null,
        ];
    }

    /**
     * Última fila de la tabla cuando el resultado llegó al tope de pantalla. No es un
     * error: el dato completo sigue disponible en el Excel y el PDF, que no llevan tope.
     */
    private static function filaTopeAlcanzado(int $limite, int $colSpan): string
    {
        return '<tr class="table-warning"><td colspan="' . $colSpan . '" class="text-center small py-2">'
            . '<i class="bi bi-exclamation-triangle me-1"></i>Se muestran las primeras '
            . number_format($limite) . ' filas. Afina los filtros para ver menos, o descarga el '
            . 'Excel/PDF, que sí traen el listado completo.'
            . '</td></tr>';
    }

    private function renderRows(array $rows, callable $render, int $colSpanVacio): string
    {
        ob_start();
        if (empty($rows)) {
            echo '<tr><td colspan="' . $colSpanVacio . '" class="text-center py-5 text-muted"><i class="bi bi-inbox fs-3 d-block mb-2"></i>No se encontraron resultados.</td></tr>';
        } else {
            foreach ($rows as $r) {
                echo $render($r);
            }
        }
        return (string) ob_get_clean();
    }

    // ────────────────────────────────────────────────────────────────
    // RENDER DE FILAS POR PESTAÑA
    // ────────────────────────────────────────────────────────────────
    /** Valorización siempre agrupa; cualquier valor fuera de la lista cae en "por Producto". */
    private static function modoValorizacion(?string $agruparPor): string
    {
        return in_array($agruparPor, ['CATEGORIA', 'BODEGA', 'MARCA'], true) ? $agruparPor : 'PRODUCTO';
    }

    /** Primera celda de una fila de reporte: el código del producto. */
    private static function tdCodigo(?string $codigo): string
    {
        $codigo = trim((string) $codigo);
        return '<td class="small text-nowrap fw-semibold">' . htmlspecialchars($codigo !== '' ? $codigo : '-') . '</td>';
    }

    /**
     * Texto de una celda que puede venir vacía: escapado, y con guion si no hay nada.
     * Compara contra '' en vez de usar `?:` porque en PHP la cadena "0" es falsy, y un lote
     * o un NUP llamados literalmente "0" existen y se estaban pintando como "—".
     */
    private static function texto($valor): string
    {
        $valor = (string) ($valor ?? '');
        return htmlspecialchars($valor !== '' ? $valor : '—');
    }

    /**
     * Celda de "Stock" que, cuando el saldo es NEGATIVO, se vuelve un botón para abrir el
     * seguimiento de ese negativo (qué movimientos lo produjeron).
     *
     * El botón va en la celda y no en la fila entera por dos razones: en el nivel "En
     * general" la fila ya tiene su propio clic (editar mínimo/máximo/categoría), y un
     * negativo es la excepción — el resto de filas se quedan exactamente como estaban.
     *
     * `data-seg-cols` dice qué columnas agrupan esa fila y viaja junto al valor de cada una,
     * porque el seguimiento tiene que rehacer EXACTAMENTE el mismo grupo; la cadena vacía
     * significa NULL ("sin lote" es un grupo más del desglose, no una fila sin clave). Los
     * agrupados (por producto / categoría / bodega) no llevan botón: su fila resume varios
     * productos o bodegas, así que no hay una clave de kardex que seguir.
     */
    private static function tdStockConSeguimiento(array $r, string $modo): string
    {
        $stock = (float) ($r['stock_actual'] ?? 0);
        $texto = number_format($stock, 2);

        $cols = match ($modo) {
            'NINGUNO'        => '',
            'LOTE'           => 'lote',
            'CADUCIDAD'      => 'caducidad',
            'LOTE_CADUCIDAD' => 'lote,nup,caducidad',
            default          => null,
        };

        if ($stock >= 0 || $cols === null) {
            return '<td class="text-end fw-bold' . ($stock < 0 ? ' text-danger' : '') . '">' . $texto . '</td>';
        }

        return '<td class="text-end p-0 pe-2">'
            . '<button type="button" class="btn btn-sm btn-link p-0 fw-bold text-danger text-decoration-none"'
            . ' title="Ver por qué está en negativo"'
            . ' onclick="event.stopPropagation(); window.RI_Seguimiento.abrir(this);"'
            . ' data-seg-cols="' . $cols . '"'
            . ' data-seg-producto="' . (int) ($r['id_producto'] ?? 0) . '"'
            . ' data-seg-bodega="' . (int) ($r['id_bodega'] ?? 0) . '"'
            . ' data-seg-lote="' . htmlspecialchars((string) ($r['lote'] ?? ''), ENT_QUOTES) . '"'
            . ' data-seg-nup="' . htmlspecialchars((string) ($r['nup'] ?? ''), ENT_QUOTES) . '"'
            . ' data-seg-caducidad="' . htmlspecialchars((string) ($r['fecha_caducidad'] ?? ''), ENT_QUOTES) . '"'
            . ' data-seg-producto-nombre="' . htmlspecialchars((string) ($r['producto_nombre'] ?? ''), ENT_QUOTES) . '"'
            . ' data-seg-bodega-nombre="' . htmlspecialchars((string) ($r['bodega_nombre'] ?? ''), ENT_QUOTES) . '"'
            . '>' . $texto . ' <i class="bi bi-search"></i></button>'
            . '</td>';
    }


    /** @param string[] $claves columnas visibles en pantalla, en orden (ColumnasReporte, vistas EX_*). */
    private function filaExistencias(array $r, string $modo, array $claves): string
    {
        // "Lote + consignación": la fila es una línea de consignación, no un par
        // producto×bodega, así que sus columnas son las del documento que la entregó.
        if ($modo === self::DESGLOSE_CONSIGNACION) {
            return $this->filaExistenciaConsignacion($r, $claves);
        }

        $costo = number_format((float) ($r['costo_unitario'] ?? 0), 4);
        $valor = number_format((float) ($r['valor_total'] ?? 0), 2);

        if ($modo === 'NINGUNO') {
            $idProducto = (int) ($r['id_producto'] ?? 0);
            $idBodega   = (int) ($r['id_bodega'] ?? 0);
            $idCategoriaActual = $r['id_categoria'] ?? '';
            $stockMinimo = (float) ($r['stock_minimo'] ?? 0);
            $stockMaximo = (float) ($r['stock_maximo'] ?? 0);

            $celdas = [
                'codigo'      => self::tdCodigo($r['producto_codigo'] ?? ''),
                'producto'    => '<td><span class="fw-bold">' . htmlspecialchars($r['producto_nombre'] ?? '') . '</span></td>',
                'categoria'   => '<td class="small">' . htmlspecialchars($r['categoria_nombre'] ?? '') . '</td>',
                'bodega'      => '<td class="small">' . htmlspecialchars($r['bodega_nombre'] ?? '') . '</td>',
                'consignado'  => '<td class="text-end small text-info">' . number_format((float) ($r['consignado'] ?? 0), 2) . '</td>',
                'stock'       => self::tdStockConSeguimiento($r, $modo),
                'stock_total' => '<td class="text-end fw-bold text-primary">' . number_format((float) ($r['stock_total'] ?? 0), 2) . '</td>',
                'minimo'      => '<td class="text-end small text-muted">' . number_format($stockMinimo, 2) . '</td>',
                'maximo'      => '<td class="text-end small text-muted">' . number_format($stockMaximo, 2) . '</td>',
                'costo'       => '<td class="text-end">' . $costo . '</td>',
                'valor'       => '<td class="text-end fw-bold text-primary">' . $valor . '</td>',
            ];

            return '<tr class="ri-ex-row" style="cursor:pointer;" title="Editar mínimo, máximo y categoría"'
                . ' onclick="window.RI_Existencias.abrirModalEditar(this)"'
                . ' data-id-producto="' . $idProducto . '"'
                . ' data-id-bodega="' . $idBodega . '"'
                . ' data-producto-nombre="' . htmlspecialchars($r['producto_nombre'] ?? '', ENT_QUOTES) . '"'
                . ' data-bodega-nombre="' . htmlspecialchars($r['bodega_nombre'] ?? '', ENT_QUOTES) . '"'
                . ' data-stock-minimo="' . $stockMinimo . '"'
                . ' data-stock-maximo="' . $stockMaximo . '"'
                . ' data-id-categoria="' . $idCategoriaActual . '"'
                . ' data-costo-unitario="' . (float) ($r['costo_unitario'] ?? 0) . '"'
                . '>'
                . self::celdasEnOrden($celdas, $claves)
                . '</tr>';
        }

        // Desgloses por debajo de producto×bodega: cada uno tiene solo las columnas que su
        // agrupación puede afirmar ("Por lotes" no tiene una caducidad única, etc.): las
        // define su vista del catálogo.
        if (in_array($modo, self::DESGLOSES_EXISTENCIAS, true)) {
            $cad = !empty($r['fecha_caducidad']) ? date('d-m-Y', strtotime($r['fecha_caducidad'])) : '—';
            $celdas = [
                'codigo'      => self::tdCodigo($r['producto_codigo'] ?? ''),
                'producto'    => '<td><span class="fw-bold">' . htmlspecialchars($r['producto_nombre'] ?? '') . '</span></td>',
                'bodega'      => '<td class="small">' . htmlspecialchars($r['bodega_nombre'] ?? '') . '</td>',
                'lote'        => '<td class="small">' . self::texto($r['lote'] ?? null) . '</td>',
                'nup'         => '<td class="small">' . self::texto($r['nup'] ?? null) . '</td>',
                'caducidad'   => '<td class="small">' . $cad . '</td>',
                'stock'       => self::tdStockConSeguimiento($r, $modo),
                'consignado'  => '<td class="text-end small text-info">' . number_format((float) ($r['consignado'] ?? 0), 2) . '</td>',
                'stock_total' => '<td class="text-end fw-bold text-primary">' . number_format((float) ($r['stock_total'] ?? 0), 2) . '</td>',
                'costo'       => '<td class="text-end">' . $costo . '</td>',
                'valor'       => '<td class="text-end fw-bold text-primary">' . $valor . '</td>',
            ];
            return '<tr>' . self::celdasEnOrden($celdas, $claves) . '</tr>';
        }

        // Agrupados (por producto, categoría o bodega).
        $nombre = '<td class="fw-bold">' . htmlspecialchars((string) ($r['nombre_grupo'] ?? '')) . '</td>';
        $celdas = [
            'codigo'      => self::tdCodigo($r['codigo_grupo'] ?? ''),
            'producto'    => $nombre,
            'grupo'       => $nombre,
            'productos'   => '<td class="text-center">' . (int) ($r['cantidad_productos'] ?? 0) . '</td>',
            'consignado'  => '<td class="text-end small text-info">' . number_format((float) ($r['consignado'] ?? 0), 2) . '</td>',
            'stock'       => '<td class="text-end fw-bold">' . number_format((float) ($r['stock_actual'] ?? 0), 2) . '</td>',
            'stock_total' => '<td class="text-end fw-bold text-primary">' . number_format((float) ($r['stock_total'] ?? 0), 2) . '</td>',
            'minimo'      => '<td class="text-end small text-muted">' . number_format((float) ($r['stock_minimo'] ?? 0), 2) . '</td>',
            'costo'       => '<td class="text-end">' . $costo . '</td>',
            'valor'       => '<td class="text-end fw-bold text-primary">' . $valor . '</td>',
        ];
        return '<tr>' . self::celdasEnOrden($celdas, $claves) . '</tr>';
    }

    /** Fila del desglose "Lote + consignación" de Existencias: una línea de consignación
     *  con su documento, su lote/NUP y el desglose de lo que ya salió del saldo. */
    private function filaExistenciaConsignacion(array $r, array $claves): string
    {
        $saldo = (float) ($r['saldo'] ?? 0);
        $num   = static fn($v) => number_format((float) $v, 2);

        $celdas = [
            'fecha'       => '<td class="small text-nowrap">' . date('d-m-Y', strtotime($r['fecha_emision'] ?? '')) . '</td>',
            'secuencial'  => '<td class="small text-nowrap">' . htmlspecialchars($r['secuencial'] ?? '') . '</td>',
            'cliente'     => '<td class="small">' . htmlspecialchars($r['cliente_nombre'] ?? '-') . '</td>',
            'asesor'      => '<td class="small">' . htmlspecialchars($r['vendedor_nombre'] ?? '-') . '</td>',
            'codigo'      => self::tdCodigo($r['producto_codigo'] ?? ''),
            'producto'    => '<td><span class="fw-bold">' . htmlspecialchars($r['producto_nombre'] ?? '') . '</span></td>',
            'lote'        => '<td class="small">' . htmlspecialchars($r['numero_lote'] ?? '-') . '</td>',
            'nup'         => '<td class="small">' . htmlspecialchars($r['nup'] ?? '-') . '</td>',
            'responsable' => '<td class="small">' . htmlspecialchars($r['responsable_traslado_nombre'] ?? '-') . '</td>',
            'bodega'      => '<td class="small">' . htmlspecialchars($r['bodega_nombre'] ?? '-') . '</td>',
            'consignado'  => '<td class="text-end small">' . $num($r['cantidad_consignada'] ?? 0) . '</td>',
            'retornado'   => '<td class="text-end small">' . $num($r['cantidad_retornada'] ?? 0) . '</td>',
            'facturado'   => '<td class="text-end small">' . $num($r['cantidad_facturada'] ?? 0) . '</td>',
            'cambiado'    => '<td class="text-end small" title="Entregado al cliente a cambio de otro producto (módulo Cambios de productos)">'
                             . $num($r['cantidad_cambiada'] ?? 0) . '</td>',
            'saldo'       => '<td class="text-end fw-bold ' . ($saldo > 0 ? 'text-primary' : 'text-muted') . '">' . $num($saldo) . '</td>',
        ];

        // sinFiltros = true: el modal es el de la pestaña Consignaciones y por defecto reaplica
        // los filtros de ESA pestaña, que aquí no son los que produjeron la fila.
        return '<tr class="ri-cv-row" style="cursor:pointer;" title="Ver detalle de la consignación"'
            . ' onclick="window.RI_Consignaciones.verDetalle(' . (int) ($r['id_consignacion'] ?? 0) . ', true)">'
            . self::celdasEnOrden($celdas, $claves)
            . '</tr>';
    }

    /** @param string[] $claves columnas visibles en pantalla, en orden (vistas MV_*; sin Saldo si no es stock). */
    private function filaMovimientos(array $r, string $modo, array $claves): string
    {
        if ($modo === 'NINGUNO' && !empty($r['es_saldo_inicial'])) {
            // Saldo con el que arranca el periodo (kardex anterior a la fecha "Desde").
            $celdas = [
                'codigo'        => self::tdCodigo($r['producto_codigo'] ?? ''),
                'fecha'         => '<td class="small text-nowrap">' . date('d-m-Y', strtotime($r['fecha_movimiento'] ?? '')) . '</td>',
                'producto'      => '<td><span class="fw-bold">' . htmlspecialchars($r['producto_nombre'] ?? '') . '</span></td>',
                'bodega'        => '<td class="small">' . htmlspecialchars($r['bodega_nombre'] ?? '') . '</td>',
                'tipo'          => '<td class="text-center small text-uppercase fw-bold text-primary">Saldo inicial</td>',
                'origen'        => '<td class="small fst-italic text-muted">Antes del periodo</td>',
                'entradas'      => '<td class="text-end">-</td>',
                'salidas'       => '<td class="text-end">-</td>',
                'saldo'         => '<td class="text-end fw-bold text-primary">' . number_format((float) ($r['saldo'] ?? 0), 2) . '</td>',
                'costo'         => '<td class="text-end small">' . number_format((float) ($r['costo_unitario'] ?? 0), 4) . '</td>',
                'lote'          => '<td class="small">-</td>',
                'caducidad'     => '<td class="small">-</td>',
                'observaciones' => '<td class="small">-</td>',
            ];
            return '<tr class="table-light">' . self::celdasEnOrden($celdas, $claves) . '</tr>';
        }
        if ($modo === 'NINGUNO') {
            $cant = (float) ($r['cantidad'] ?? 0);
            $entrada = $cant > 0 ? number_format($cant, 2) : '-';
            $salida = $cant < 0 ? number_format(abs($cant), 2) : '-';
            $saldo = (float) ($r['saldo'] ?? 0);
            $cad = !empty($r['fecha_caducidad']) ? date('d-m-Y', strtotime($r['fecha_caducidad'])) : '-';
            // Pulsar la fila abre el detalle del movimiento (RI_MovDetalle, por delegación).
            $idMov = (int) ($r['id'] ?? 0);
            $celdas = [
                'codigo'        => self::tdCodigo($r['producto_codigo'] ?? ''),
                'fecha'         => '<td class="small text-nowrap">' . date('d-m-Y H:i', strtotime($r['fecha_movimiento'] ?? '')) . '</td>',
                'producto'      => '<td><span class="fw-bold">' . htmlspecialchars($r['producto_nombre'] ?? '') . '</span></td>',
                'bodega'        => '<td class="small">' . htmlspecialchars($r['bodega_nombre'] ?? '') . '</td>',
                'tipo'          => '<td class="text-center small text-uppercase">' . htmlspecialchars($r['tipo_movimiento'] ?? '') . '</td>',
                'origen'        => '<td class="small">' . htmlspecialchars($r['origen_label'] ?? '')
                    . (!empty($r['es_correccion'])
                        ? ' <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25" title="Corrige un movimiento anterior del mismo documento (reverso, reactivación, eliminación o edición); no es mercadería nueva">Corrección</span>'
                        : '')
                    . '</td>',
                'entradas'      => '<td class="text-end text-success">' . $entrada . '</td>',
                'salidas'       => '<td class="text-end text-danger">' . $salida . '</td>',
                'saldo'         => '<td class="text-end fw-bold">' . number_format($saldo, 2) . '</td>',
                'costo'         => '<td class="text-end small">' . number_format((float) ($r['costo_unitario'] ?? 0), 4) . '</td>',
                'lote'          => '<td class="small">' . htmlspecialchars($r['numero_lote'] ?? '-') . '</td>',
                'caducidad'     => '<td class="small">' . $cad . '</td>',
                'observaciones' => '<td class="small" style="max-width:280px;white-space:normal;word-break:break-word;">' . htmlspecialchars($r['observaciones'] ?? '-') . '</td>',
            ];
            return '<tr' . ($idMov > 0 ? ' data-ri-mov="' . $idMov . '" style="cursor:pointer;" title="Ver el detalle de este movimiento"' : '') . '>'
                . self::celdasEnOrden($celdas, $claves)
                . '</tr>';
        }

        $label = $r['nombre_grupo'] ?? '';
        if ($modo === 'FECHA' && !empty($label)) {
            $label = date('d/m/Y', strtotime((string) $label));
        }
        $nombre = '<td class="fw-bold">' . htmlspecialchars((string) $label) . '</td>';
        $celdas = [
            'codigo'      => self::tdCodigo($r['codigo_grupo'] ?? ''),
            'producto'    => $nombre,
            'grupo'       => $nombre,
            'movimientos' => '<td class="text-center">' . (int) ($r['cantidad_movimientos'] ?? 0) . '</td>',
            'entradas'    => '<td class="text-end text-success">' . number_format((float) ($r['total_entradas'] ?? 0), 2) . '</td>',
            'salidas'     => '<td class="text-end text-danger">' . number_format((float) ($r['total_salidas'] ?? 0), 2) . '</td>',
            'saldo_neto'  => '<td class="text-end fw-bold">' . number_format((float) ($r['saldo_neto'] ?? 0), 2) . '</td>',
            'costo_total' => '<td class="text-end small text-muted">' . number_format((float) ($r['costo_total'] ?? 0), 2) . '</td>',
        ];
        return '<tr>' . self::celdasEnOrden($celdas, $claves) . '</tr>';
    }

    /** @param string[] $claves columnas visibles en pantalla, en orden (vistas VA_*). */
    private function filaValorizacion(array $r, array $claves): string
    {
        $nombre = '<td class="fw-bold">' . htmlspecialchars((string) ($r['nombre_grupo'] ?? '')) . '</td>';
        $celdas = [
            'codigo'         => self::tdCodigo($r['codigo_grupo'] ?? ''),
            'producto'       => $nombre,
            'grupo'          => $nombre,
            'productos'      => '<td class="text-center">' . (int) ($r['cantidad_productos'] ?? 0) . '</td>',
            'stock'          => '<td class="text-end">' . number_format((float) ($r['stock_actual'] ?? 0), 2) . '</td>',
            'costo_promedio' => '<td class="text-end">' . number_format((float) ($r['costo_promedio'] ?? 0), 4) . '</td>',
            'valor'          => '<td class="text-end fw-bold text-primary">' . number_format((float) ($r['valor_total'] ?? 0), 2) . '</td>',
        ];
        return '<tr>' . self::celdasEnOrden($celdas, $claves) . '</tr>';
    }

    /** @param string[] $claves columnas visibles en pantalla, en orden (ColumnasReporte, vistas CONS_*). */
    private function filaConsignaciones(array $r, string $modo, array $claves): string
    {
        if ($modo === 'NINGUNO') {
            $saldo = (float) ($r['saldo'] ?? 0);
            $badgesEstado = [
                'Entregada' => 'bg-success',
                'Emitida'   => 'bg-warning text-dark',
                'Anulada'   => 'bg-danger',
            ];
            $estado = $r['estado'] ?? '';
            $badgeClass = $badgesEstado[$estado] ?? 'bg-secondary';
            // Lote y NUP llegan agregados (string_agg) porque la fila es el documento completo:
            // si la consignación mezcla varios, se listan separados por coma y la celda recorta
            // con ellipsis dejando el valor entero en el title.
            $lotes = trim((string) ($r['lotes'] ?? '')) !== '' ? (string) $r['lotes'] : '-';
            $nups  = trim((string) ($r['nups']  ?? '')) !== '' ? (string) $r['nups']  : '-';
            // Los códigos llegan agregados por el mismo motivo: la fila es el documento completo,
            // que puede llevar varios productos. El detalle producto a producto está en el modal.
            $codigos = trim((string) ($r['codigos'] ?? '')) !== '' ? (string) $r['codigos'] : '-';

            $totalProductos = (float) ($r['total_productos'] ?? 0);
            $tituloTotal = 'Consignado ' . number_format($totalProductos, 2)
                . ' · Retornado ' . number_format((float) ($r['total_retornado'] ?? 0), 2)
                . ' · Facturado ' . number_format((float) ($r['total_facturado'] ?? 0), 2)
                . ' · A cambio ' . number_format((float) ($r['total_cambiado'] ?? 0), 2);

            // Celda de cada columna del catálogo (CONS_DETALLE); se pintan las visibles, en su orden.
            $celdas = [
                'codigo'      => '<td class="small text-truncate fw-semibold" style="max-width:150px;" title="' . htmlspecialchars($codigos, ENT_QUOTES) . '">' . htmlspecialchars($codigos) . '</td>',
                'fecha'       => '<td class="small">' . date('d-m-Y', strtotime($r['fecha_emision'] ?? '')) . '<br><small class="text-muted">' . htmlspecialchars($r['secuencial'] ?? '') . '</small></td>',
                'cliente'     => '<td><span class="fw-bold">' . htmlspecialchars($r['cliente_nombre'] ?? '') . '</span><br><small class="text-muted">' . htmlspecialchars($r['cliente_identificacion'] ?? '') . '</small></td>',
                'asesor'      => '<td class="small">' . htmlspecialchars($r['vendedor_nombre'] ?? '-') . '</td>',
                'responsable' => '<td class="small">' . htmlspecialchars($r['responsable_traslado_nombre'] ?? '-') . '</td>',
                'lote'        => '<td class="small text-truncate" style="max-width:150px;" title="' . htmlspecialchars($lotes, ENT_QUOTES) . '">' . htmlspecialchars($lotes) . '</td>',
                'nup'         => '<td class="small text-truncate" style="max-width:150px;" title="' . htmlspecialchars($nups, ENT_QUOTES) . '">' . htmlspecialchars($nups) . '</td>',
                'consignado'  => '<td class="text-end" title="' . htmlspecialchars($tituloTotal, ENT_QUOTES) . '">' . number_format($totalProductos, 2)
                                . '<br><small class="text-muted">' . (int) ($r['cantidad_productos'] ?? 0) . ' ítem(s)</small></td>',
                'saldo'       => '<td class="text-end fw-bold">' . number_format($saldo, 2) . '</td>',
                'valor_saldo' => '<td class="text-end">' . number_format((float) ($r['valor_saldo'] ?? 0), 2) . '</td>',
                'estado'      => '<td class="text-center"><span class="badge ' . $badgeClass . '">' . htmlspecialchars($estado) . '</span></td>',
            ];

            return '<tr class="ri-cv-row" style="cursor:pointer;" onclick="window.RI_Consignaciones.verDetalle(' . (int) ($r['id_consignacion'] ?? 0) . ')" title="Ver detalle de productos">'
                . self::celdasEnOrden($celdas, $claves)
                . '</tr>';
        }

        $celdas = [
            'codigo'         => self::tdCodigo($r['codigo_grupo'] ?? ''),
            'cliente'        => '<td class="fw-bold">' . htmlspecialchars((string) ($r['nombre_grupo'] ?? '')) . '</td>',
            'producto'       => '<td class="fw-bold">' . htmlspecialchars((string) ($r['nombre_grupo'] ?? '')) . '</td>',
            'consignaciones' => '<td class="text-center">' . (int) ($r['cantidad_consignaciones'] ?? 0) . '</td>',
            'saldo'          => '<td class="text-end fw-bold">' . number_format((float) ($r['saldo'] ?? 0), 2) . '</td>',
            'valor_saldo'    => '<td class="text-end">' . number_format((float) ($r['valor_saldo'] ?? 0), 2) . '</td>',
        ];
        return '<tr>' . self::celdasEnOrden($celdas, $claves) . '</tr>';
    }

    /** Las celdas de las claves dadas, en ese orden (una clave sin celda deja una vacía). */
    private static function celdasEnOrden(array $celdas, array $claves): string
    {
        $html = '';
        foreach ($claves as $k) {
            $html .= $celdas[$k] ?? '<td></td>';
        }
        return $html;
    }

    /** @param string[] $claves columnas visibles en pantalla, en orden (vista AU_DETALLE). */
    private function filaAuditoria(array $r, array $claves): string
    {
        $cacheado = (float) ($r['cacheado'] ?? 0);
        $real = (float) ($r['real_kardex'] ?? 0);
        $diferencia = $cacheado - $real;
        $colorDif = $diferencia > 0 ? 'text-danger' : 'text-warning';
        $celdas = [
            'codigo'     => self::tdCodigo($r['producto_codigo'] ?? ''),
            'producto'   => '<td><span class="fw-bold">' . htmlspecialchars($r['producto_nombre'] ?? '') . '</span></td>',
            'bodega'     => '<td class="small">' . htmlspecialchars($r['bodega_nombre'] ?? '') . '</td>',
            'guardado'   => '<td class="text-end">' . number_format($cacheado, 2) . '</td>',
            'real'       => '<td class="text-end fw-bold">' . number_format($real, 2) . '</td>',
            'diferencia' => '<td class="text-end fw-bold ' . $colorDif . '">' . ($diferencia > 0 ? '+' : '') . number_format($diferencia, 2) . '</td>',
            'accion'     => '<td class="text-center">'
                . '<button type="button" class="btn btn-sm btn-outline-primary" title="Corregir: dejar el stock guardado igual al del kardex"'
                . ' onclick="window.RI_Auditoria.corregir(this)"'
                . ' data-id-producto="' . (int) ($r['id_producto'] ?? 0) . '"'
                . ' data-id-bodega="' . (int) ($r['id_bodega'] ?? 0) . '"'
                . ' data-producto-nombre="' . htmlspecialchars($r['producto_nombre'] ?? '', ENT_QUOTES) . '"'
                . ' data-bodega-nombre="' . htmlspecialchars($r['bodega_nombre'] ?? '', ENT_QUOTES) . '"'
                . ' data-cacheado="' . $cacheado . '" data-real="' . $real . '"'
                . '><i class="bi bi-check2-circle me-1"></i>Corregir</button>'
                . '</td>',
        ];
        return '<tr>' . self::celdasEnOrden($celdas, $claves) . '</tr>';
    }

    /** Fila de línea de producto dentro del modal de detalle de una consignación. */
    private function filaConsignacionDetalleLinea(array $r): string
    {
        $idDetalle = (int) ($r['id_detalle'] ?? 0);
        $retornado = (float) ($r['cantidad_retornada'] ?? 0);
        $facturado = (float) ($r['cantidad_facturada'] ?? 0);

        $tdRetornado = $retornado > 0
            ? '<td class="text-end small"><a href="#" class="link-primary text-decoration-underline"'
                . ' onclick="window.RI_Consignaciones.verDocumentosLinea(' . $idDetalle . ', \'retorno\'); return false;"'
                . ' title="Ver retornos que explican esta cantidad">' . number_format($retornado, 2) . '</a></td>'
            : '<td class="text-end small">' . number_format($retornado, 2) . '</td>';

        $tdFacturado = $facturado > 0
            ? '<td class="text-end small"><a href="#" class="link-primary text-decoration-underline"'
                . ' onclick="window.RI_Consignaciones.verDocumentosLinea(' . $idDetalle . ', \'factura\'); return false;"'
                . ' title="Ver facturas que explican esta cantidad">' . number_format($facturado, 2) . '</a></td>'
            : '<td class="text-end small">' . number_format($facturado, 2) . '</td>';

        // Entregado a cambio (Cambios de productos Emitida): sale del saldo igual que lo facturado.
        $cambiado   = (float) ($r['cantidad_cambiada'] ?? 0);
        $tdCambiado = '<td class="text-end small"' . ($cambiado > 0 ? ' title="Entregado al cliente a cambio de otro producto (módulo Cambios de productos)"' : '') . '>'
            . number_format($cambiado, 2) . '</td>';

        $codigo = trim((string) ($r['producto_codigo'] ?? ''));

        return '<tr>'
            . '<td class="small text-nowrap">' . htmlspecialchars($codigo !== '' ? $codigo : '-') . '</td>'
            . '<td class="small">' . htmlspecialchars($r['producto_nombre'] ?? '') . '</td>'
            . '<td class="small">' . htmlspecialchars($r['bodega_nombre'] ?? '') . '</td>'
            . '<td class="small">' . htmlspecialchars($r['numero_lote'] ?? '-') . '</td>'
            . '<td class="small">' . htmlspecialchars($r['nup'] ?? '-') . '</td>'
            . '<td class="text-end small">' . number_format((float) ($r['cantidad_consignada'] ?? 0), 2) . '</td>'
            . $tdRetornado
            . $tdFacturado
            . $tdCambiado
            . '<td class="text-end small fw-bold">' . number_format((float) ($r['saldo'] ?? 0), 2) . '</td>'
            . '</tr>';
    }

    // ────────────────────────────────────────────────────────────────
    // EDICIÓN EN LÍNEA (Existencias): mínimo/máximo por bodega y categoría
    // ────────────────────────────────────────────────────────────────
    public function actualizarMinMaxAjax(): void
    {
        $this->requireActualizar();
        $this->requirePestana('existencias');
        header('Content-Type: application/json');

        try {
            $idEmpresa   = (int) $_SESSION['id_empresa'];
            $idUsuario   = (int) $_SESSION['id_usuario'];
            $idProducto  = (int) ($_REQUEST['id_producto'] ?? 0);
            $idBodega    = (int) ($_REQUEST['id_bodega'] ?? 0);
            $stockMinimo = (float) ($_REQUEST['stock_minimo'] ?? 0);
            $stockMaximo = (float) ($_REQUEST['stock_maximo'] ?? 0);

            if ($idProducto <= 0 || $idBodega <= 0) {
                throw new \InvalidArgumentException('Producto o bodega no válidos.');
            }
            $this->requireBodegaPermitida($idBodega);
            if ($stockMinimo < 0 || $stockMaximo < 0) {
                throw new \InvalidArgumentException('El mínimo y el máximo no pueden ser negativos.');
            }
            if ($stockMaximo > 0 && $stockMaximo < $stockMinimo) {
                throw new \InvalidArgumentException('El máximo no puede ser menor que el mínimo.');
            }

            $inventarioRepo = new InventarioRepository();
            $antes = $inventarioRepo->getProductoBodega($idProducto, $idBodega, $idEmpresa);
            if (!$antes) {
                throw new \InvalidArgumentException('El producto no tiene existencias registradas en esa bodega.');
            }

            $inventarioRepo->actualizarMinMax($idProducto, $idBodega, $idEmpresa, $stockMinimo, $stockMaximo, $idUsuario);

            (new \App\Services\LogSistemaService())->registrar(
                $idUsuario, $idEmpresa, 'actualizar_min_max', 'productos_bodegas', $idProducto,
                ['stock_minimo' => $antes['stock_minimo'], 'stock_maximo' => $antes['stock_maximo']],
                ['stock_minimo' => $stockMinimo, 'stock_maximo' => $stockMaximo]
            );

            echo json_encode(['ok' => true]);
        } catch (\Throwable $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function actualizarCategoriaAjax(): void
    {
        $this->requireActualizar();
        $this->requirePestana('existencias');
        header('Content-Type: application/json');

        try {
            $idEmpresa    = (int) $_SESSION['id_empresa'];
            $idUsuario    = (int) $_SESSION['id_usuario'];
            $idProducto   = (int) ($_REQUEST['id_producto'] ?? 0);
            $idCategoria  = !empty($_REQUEST['id_categoria']) ? (int) $_REQUEST['id_categoria'] : null;

            if ($idProducto <= 0) {
                throw new \InvalidArgumentException('Producto no válido.');
            }

            $productoRepo = new ProductoRepository();
            $antes = $productoRepo->getDetalleCompleto($idProducto, $idEmpresa);
            if (!$antes) {
                throw new \InvalidArgumentException('El producto no existe.');
            }

            // La categoría llega por id: debe ser de esta empresa y no estar eliminada.
            $categoria = null;
            if ($idCategoria !== null) {
                $categoria = (new CategoriaRepository())->getDetalleCompleto($idCategoria, $idEmpresa);
                if (!$categoria) {
                    throw new \InvalidArgumentException('La categoría no existe.');
                }
            }

            $productoRepo->actualizarCategoria($idProducto, $idEmpresa, $idCategoria, $idUsuario);

            (new \App\Services\LogSistemaService())->registrar(
                $idUsuario, $idEmpresa, 'actualizar_categoria', 'productos', $idProducto,
                ['id_categoria' => $antes['id_categoria']],
                ['id_categoria' => $idCategoria]
            );

            $categoriaNombre = $categoria['nombre'] ?? 'Sin categoría';

            echo json_encode(['ok' => true, 'categoria_nombre' => $categoriaNombre]);
        } catch (\Throwable $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Ajuste manual de inventario (entrada/salida) desde el modal de edición de Existencias.
     *  Reutiliza InventarioService::ajusteManual() — la misma lógica de negocio (kardex,
     *  costeo, validación de stock, auditoría) que usa el módulo de Inventario. */
    public function ajustarInventarioAjax(): void
    {
        $this->requireActualizar();
        $this->requirePestana('existencias');
        header('Content-Type: application/json');

        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];

            $data = [
                'id_producto'     => (int) ($_REQUEST['id_producto'] ?? 0),
                'id_bodega'       => (int) ($_REQUEST['id_bodega'] ?? 0),
                'tipo_movimiento' => $_REQUEST['tipo_movimiento'] ?? '',
                'cantidad'        => (float) ($_REQUEST['cantidad'] ?? 0),
                'costo_unitario'  => (float) ($_REQUEST['costo_unitario'] ?? 0),
                'observaciones'   => trim($_REQUEST['observaciones'] ?? '') ?: 'Ajuste manual',
                'numero_lote'     => trim($_REQUEST['numero_lote'] ?? '') ?: null,
                // Ajuste desde la pestaña Existencias: como el del módulo Inventario, genera su asiento.
                'contabilizar'    => true,
            ];

            if ($data['id_producto'] <= 0 || $data['id_bodega'] <= 0) {
                throw new \InvalidArgumentException('Producto o bodega no válidos.');
            }
            $this->requireBodegaPermitida($data['id_bodega']);
            if (!in_array($data['tipo_movimiento'], ['entrada', 'salida'], true)) {
                throw new \InvalidArgumentException('Tipo de ajuste no válido.');
            }
            if ($data['cantidad'] <= 0) {
                throw new \InvalidArgumentException('La cantidad debe ser mayor a cero.');
            }

            $service = new InventarioService(new InventarioRepository(), new LogSistemaService());
            $service->ajusteManual($data, $idEmpresa, $idUsuario);

            echo json_encode(['ok' => true]);
        } catch (\Throwable $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Auditoría: deja productos_bodegas.stock_actual igual a la suma real del kardex. */
    public function corregirStockAuditoriaAjax(): void
    {
        $this->requireActualizar();
        $this->requirePestana('auditoria');
        header('Content-Type: application/json');

        try {
            $idUsuario = (int) $_SESSION['id_usuario'];
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idProducto = (int) ($_REQUEST['id_producto'] ?? 0);
            $idBodega = (int) ($_REQUEST['id_bodega'] ?? 0);

            if ($idProducto <= 0 || $idBodega <= 0) {
                throw new \InvalidArgumentException('Producto o bodega no válidos.');
            }
            $this->requireBodegaPermitida($idBodega);

            $resultado = $this->repository->corregirStockAuditoria($idProducto, $idBodega, $idEmpresa, $idUsuario);

            (new LogSistemaService())->registrar(
                $idUsuario, $idEmpresa, 'corregir_stock_auditoria', 'productos_bodegas', $idProducto,
                ['stock_actual' => $resultado['antes']],
                ['stock_actual' => $resultado['despues']]
            );

            echo json_encode(['ok' => true, 'stock_actual' => $resultado['despues']]);
        } catch (\Throwable $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Corrige TODAS las discrepancias visibles con los filtros actuales, para la empresa activa en sesión. */
    public function corregirTodoAuditoriaAjax(): void
    {
        $this->requireActualizar();
        $this->requirePestana('auditoria');
        header('Content-Type: application/json');

        try {
            $idUsuario = (int) $_SESSION['id_usuario'];
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $filtros = $this->getFiltrosAuditoria();

            $filas = $this->repository->getAuditoriaStock($idEmpresa, $filtros);

            $corregidas = 0;
            foreach ($filas as $f) {
                $resultado = $this->repository->corregirStockAuditoria(
                    (int) $f['id_producto'],
                    (int) $f['id_bodega'],
                    $idEmpresa,
                    $idUsuario
                );

                (new LogSistemaService())->registrar(
                    $idUsuario, $idEmpresa, 'corregir_stock_auditoria', 'productos_bodegas', (int) $f['id_producto'],
                    ['stock_actual' => $resultado['antes']],
                    ['stock_actual' => $resultado['despues']]
                );

                $corregidas++;
            }

            echo json_encode(['ok' => true, 'corregidas' => $corregidas]);
        } catch (\Throwable $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // ────────────────────────────────────────────────────────────────
    // DETALLE DE UNA CONSIGNACIÓN (modal, click en la fila del listado)
    // ────────────────────────────────────────────────────────────────
    public function verConsignacionDetalleAjax(): void
    {
        $this->requireLeer();
        $this->requirePestana('consignaciones');
        $this->liberarSesion();
        header('Content-Type: application/json');

        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idConsignacion = (int) ($_REQUEST['id'] ?? 0);
            if ($idConsignacion <= 0) {
                throw new \InvalidArgumentException('Consignación no válida.');
            }

            // El modal reaplica los mismos filtros de línea del listado para que sus totales
            // cuadren con el "Total productos" y el "Saldo" de la fila. Con `sin_filtros=1`
            // (enlace "Ver todas las líneas" del modal) se muestra el documento completo.
            $filtrosLinea = empty($_REQUEST['sin_filtros'])
                ? array_intersect_key(
                    $this->getFiltrosConsignaciones(),
                    array_flip(ReporteInventarioRepository::FILTROS_LINEA_CONSIGNACION)
                )
                : [];
            $hayFiltros = !empty(array_filter($filtrosLinea, fn($v) => $v !== '' && $v !== null));

            $lineas = $this->repository->getConsignacionDetalleLineas($idEmpresa, $idConsignacion, $filtrosLinea);
            if (empty($lineas)) {
                echo json_encode(['ok' => false, 'error' => 'No se encontró la consignación o no pertenece a esta empresa.']);
                exit;
            }
            $cab = $lineas[0];

            $suma = fn(string $campo) => array_sum(array_map(fn($l) => (float) ($l[$campo] ?? 0), $lineas));

            echo json_encode([
                'ok' => true,
                'cabecera' => [
                    'secuencial'    => $cab['secuencial'] ?? '',
                    'fecha_emision' => !empty($cab['fecha_emision']) ? date('d-m-Y', strtotime($cab['fecha_emision'])) : '',
                    'cliente'       => $cab['cliente_nombre'] ?? '',
                    'identificacion'=> $cab['cliente_identificacion'] ?? '',
                    'vendedor'      => $cab['vendedor_nombre'] ?? '-',
                    'responsable'   => $cab['responsable_traslado_nombre'] ?? '-',
                    'estado'        => $cab['estado'] ?? '',
                ],
                'filtrado' => $hayFiltros,
                'totales'  => [
                    'consignado' => number_format($suma('cantidad_consignada'), 2),
                    'retornado'  => number_format($suma('cantidad_retornada'), 2),
                    'facturado'  => number_format($suma('cantidad_facturada'), 2),
                    'cambiado'   => number_format($suma('cantidad_cambiada'), 2),
                    'saldo'      => number_format($suma('saldo'), 2),
                ],
                'rows' => $this->renderRows($lineas, fn($r) => $this->filaConsignacionDetalleLinea($r), 10),
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Fila de documento (retorno o factura) dentro del sub-modal de una línea de consignación.
     *  En "factura" el documento es la FACTURA DE VENTA (establecimiento-punto-secuencial), no el
     *  documento interno de facturación de consignación, y el PDF apunta al de Facturas de Venta. */
    private function filaDocumentoLinea(array $r, string $tipo, bool $puedeVerPdf): string
    {
        $base = rtrim(BASE_URL, '/');

        if ($tipo === 'retorno') {
            $fecha  = $r['fecha_retorno'] ?? '';
            $doc    = trim(($r['serie'] ?? '') . '-' . ($r['secuencial'] ?? ''), '-');
            $sub    = '';
            $urlPdf = $base . '/modulos/retornos-cv/pdf?id=' . (int) ($r['id'] ?? 0);
        } else {
            $fecha = $r['fecha_emision'] ?? '';
            // La factura de venta se numera establecimiento-punto_emision-secuencial. Si ya no
            // existe en ventas_cabecera, se cae al número que guardó la facturación.
            $partes = array_filter([
                trim((string) ($r['establecimiento'] ?? '')),
                trim((string) ($r['punto_emision'] ?? '')),
                trim((string) ($r['secuencial'] ?? '')),
            ], fn($p) => $p !== '');
            $doc = count($partes) === 3 ? implode('-', $partes) : trim((string) ($r['numero_factura'] ?? ''));
            if ($doc === '') $doc = '-';

            // El PDF solo se ofrece si la factura sigue existiendo (id_venta viene del LEFT JOIN
            // contra ventas_cabecera): con solo `id_factura` se enlazaba a un documento borrado y
            // el botón terminaba en un 404.
            $idFactura = (int) ($r['id_venta'] ?? 0);
            $urlPdf = ($idFactura > 0 && empty($r['factura_eliminada']))
                ? $base . '/modulos/factura-venta/exportar-pdf-ajax?id=' . $idFactura
                : '';

            $estadoFac = trim((string) ($r['estado'] ?? ''));
            $sub = ($estadoFac !== '' && strcasecmp($estadoFac, 'facturada') !== 0)
                ? '<br><small class="text-muted">' . htmlspecialchars($estadoFac) . '</small>'
                : '';
        }

        // Sin permiso de lectura sobre el módulo dueño del documento no se emite la celda: el JS
        // oculta también su <th>, así no queda una columna llena de guiones para quien no puede
        // abrir ninguno. El guard real sigue viviendo en el módulo destino (requireLeer), esto
        // es solo no ofrecer un botón que iba a terminar en "no tiene permiso".
        if (!$puedeVerPdf) {
            $tdPdf = '';
        } elseif ($urlPdf !== '') {
            $tdPdf = '<td class="text-center"><a href="' . htmlspecialchars($urlPdf, ENT_QUOTES) . '" data-pdf-documento'
                . ' class="btn btn-sm btn-outline-danger py-0 px-1" title="Imprimir PDF del documento">'
                . '<i class="bi bi-file-earmark-pdf"></i></a></td>';
        } else {
            $tdPdf = '<td class="text-center"><span class="text-muted small" title="El documento ya no está disponible">-</span></td>';
        }

        return '<tr>'
            . '<td class="small">' . (!empty($fecha) ? date('d-m-Y', strtotime($fecha)) : '-') . '</td>'
            . '<td class="small fw-bold">' . htmlspecialchars($doc) . $sub . '</td>'
            . '<td class="text-end small">' . number_format((float) ($r['cantidad'] ?? 0), 2) . '</td>'
            . '<td class="text-end small">' . number_format((float) ($r['total'] ?? 0), 2) . '</td>'
            . $tdPdf
            . '</tr>';
    }

    /** Documentos (retornos o facturas) que explican la cantidad Retornado/Facturado de una línea de consignación. */
    public function verDocumentosLineaConsignacionAjax(): void
    {
        $this->requireLeer();
        $this->requirePestana('consignaciones');
        $this->liberarSesion();
        header('Content-Type: application/json');

        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idDetalle = (int) ($_REQUEST['id_detalle'] ?? 0);
            $tipo = $_REQUEST['tipo'] ?? '';
            if ($idDetalle <= 0 || !in_array($tipo, ['retorno', 'factura'], true)) {
                throw new \InvalidArgumentException('Parámetros no válidos.');
            }
            $rows = $tipo === 'retorno'
                ? $this->repository->getRetornosDeLineaConsignacion($idEmpresa, $idDetalle)
                : $this->repository->getFacturasDeLineaConsignacion($idEmpresa, $idDetalle);

            // El PDF se sirve desde el módulo dueño del documento, que exige su propio permiso de
            // lectura: si el usuario no lo tiene, el botón no se muestra en lugar de ofrecerle un
            // enlace que iba a rebotar. Se resuelve una vez por petición (Permisos cachea).
            $rutaDocumento = $tipo === 'retorno' ? 'modulos/retornos-cv' : 'modulos/factura-venta';
            $puedeVerPdf   = !empty($this->permisosModuloPorRuta($rutaDocumento)['ver']);

            echo json_encode([
                'ok'        => true,
                'tipo'      => $tipo,
                'puede_pdf' => $puedeVerPdf,
                'rows'      => $this->renderRows($rows, fn($r) => $this->filaDocumentoLinea($r, $tipo, $puedeVerPdf), $puedeVerPdf ? 5 : 4),
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Encabezados y filas de exportación de líneas de consignación (Excel/PDF de la pestaña en
     * Detallado y Excel de un documento). Junto a Retornado y Facturado van los números de los
     * retornos y de las facturas de venta que explican esas cantidades, resueltos en lote.
     *
     * @return array{0: array, 1: array}
     */
    private function filasExportLineasConsignacion(int $idEmpresa, array $rows): array
    {
        $numeros = $this->repository->getNumerosDocumentosPorLineas(
            $idEmpresa,
            array_column($rows, 'id_detalle')
        );

        $headers = ['Fecha', 'Secuencial', 'Cliente', 'Identificación', 'Asesor', 'Responsable de traslado',
                    'Código', 'Producto', 'Bodega', 'Lote', 'NUP', 'Consignado',
                    'Retornado', 'N.º retornos', 'Facturado', 'N.º facturas', 'A cambio', 'Saldo'];
        $data = array_map(function ($r) use ($numeros) {
            $docs = $numeros[(int) ($r['id_detalle'] ?? 0)] ?? ['facturas' => '', 'retornos' => ''];
            return [
                date('d-m-Y', strtotime($r['fecha_emision'])), $r['secuencial'] ?? '',
                $r['cliente_nombre'] ?? '', $r['cliente_identificacion'] ?? '',
                $r['vendedor_nombre'] ?? '', $r['responsable_traslado_nombre'] ?? '',
                $r['producto_codigo'] ?? '',
                $r['producto_nombre'] ?? '', $r['bodega_nombre'] ?? '',
                $r['numero_lote'] ?? '-', $r['nup'] ?? '-',
                (float) $r['cantidad_consignada'],
                (float) $r['cantidad_retornada'], $docs['retornos'],
                (float) $r['cantidad_facturada'], $docs['facturas'],
                (float) ($r['cantidad_cambiada'] ?? 0),
                (float) $r['saldo'],
            ];
        }, $rows);

        // Fila de totales de las columnas de cantidad (las de números de documento quedan vacías).
        if ($data) {
            $total = array_fill(0, count($headers), '');
            $total[0] = 'TOTALES';
            foreach ([11, 12, 14, 16, 17] as $col) {
                $total[$col] = round(array_sum(array_column($data, $col)), 2);
            }
            $data[] = $total;
        }

        return [$headers, $data];
    }

    /**
     * Encabezados y filas del Excel/PDF de la pestaña Consignaciones con las columnas que
     * dejó «Personalizar» (ColumnasReporte, vistas CONS_*). En Detallado una fila por LÍNEA
     * de consignación, con fila de TOTALES en las cantidades; agrupado, una por grupo.
     *
     * @param array<string,array> $columnas clave => definición, en orden (resolver()['excel'|'pdf'])
     * @return array{0: array, 1: array}
     */
    private function filasExportConsignaciones(int $idEmpresa, array $rows, string $modo, array $columnas, string $medio): array
    {
        $headers = [];
        foreach ($columnas as $c) {
            $headers[] = $medio === 'pdf' ? $c['corto'] : (string) ($c['excel'][0] ?? $c['titulo']);
        }

        if ($modo !== 'NINGUNO') {
            $valor = static fn(array $r, string $k) => match ($k) {
                'codigo'         => (string) ($r['codigo_grupo'] ?? ''),
                'cliente', 'producto' => (string) ($r['nombre_grupo'] ?? ''),
                'consignaciones' => (int) ($r['cantidad_consignaciones'] ?? 0),
                'saldo'          => (float) ($r['saldo'] ?? 0),
                'valor_saldo'    => round((float) ($r['valor_saldo'] ?? 0), 2),
                default          => '',
            };
            $data = array_map(fn($r) => array_map(fn($k) => $valor($r, $k), array_keys($columnas)), $rows);
            return [$headers, $data];
        }

        // Los números de retornos/facturas cuestan dos consultas: solo si alguna columna los pide.
        $numeros = (isset($columnas['n_retornos']) || isset($columnas['n_facturas']))
            ? $this->repository->getNumerosDocumentosPorLineas($idEmpresa, array_column($rows, 'id_detalle'))
            : [];
        $valor = static function (array $r, string $k) use ($numeros) {
            $docs = $numeros[(int) ($r['id_detalle'] ?? 0)] ?? ['facturas' => '', 'retornos' => ''];
            return match ($k) {
                'codigo'         => (string) ($r['producto_codigo'] ?? ''),
                'fecha'          => date('d-m-Y', strtotime((string) ($r['fecha_emision'] ?? ''))),
                'secuencial'     => (string) ($r['secuencial'] ?? ''),
                'cliente'        => (string) ($r['cliente_nombre'] ?? ''),
                'identificacion' => (string) ($r['cliente_identificacion'] ?? ''),
                'asesor'         => (string) ($r['vendedor_nombre'] ?? ''),
                'responsable'    => (string) ($r['responsable_traslado_nombre'] ?? ''),
                'producto'       => (string) ($r['producto_nombre'] ?? ''),
                'bodega'         => (string) ($r['bodega_nombre'] ?? ''),
                'lote'           => (string) ($r['numero_lote'] ?? '-'),
                'nup'            => (string) ($r['nup'] ?? '-'),
                'consignado'     => (float) ($r['cantidad_consignada'] ?? 0),
                'retornado'      => (float) ($r['cantidad_retornada'] ?? 0),
                'n_retornos'     => $docs['retornos'],
                'facturado'      => (float) ($r['cantidad_facturada'] ?? 0),
                'n_facturas'     => $docs['facturas'],
                'cambiado'       => (float) ($r['cantidad_cambiada'] ?? 0),
                'saldo'          => (float) ($r['saldo'] ?? 0),
                'valor_saldo'    => round((float) ($r['valor_saldo'] ?? 0), 2),
                'estado'         => (string) ($r['estado'] ?? ''),
                default          => '',
            };
        };
        $claves = array_keys($columnas);
        $data = array_map(fn($r) => array_map(fn($k) => $valor($r, $k), $claves), $rows);

        // Fila de totales de las columnas de cantidad visibles (la primera celda lleva la etiqueta).
        if ($data) {
            $sumables = ['consignado', 'retornado', 'facturado', 'cambiado', 'saldo', 'valor_saldo'];
            $total = array_fill(0, count($claves), '');
            foreach ($claves as $i => $k) {
                if (in_array($k, $sumables, true)) {
                    $total[$i] = round(array_sum(array_column($data, $i)), 2);
                }
            }
            if ($total[0] === '') {
                $total[0] = 'TOTALES';
            }
            $data[] = $total;
        }

        return [$headers, $data];
    }

    /**
     * Excel del estado de UNA consignación (botón del modal de detalle): el documento entero,
     * como el PDF (no reaplica los filtros del listado).
     */
    public function consignacionExcel(): void
    {
        $this->requireLeer();
        $this->requirePestana('consignaciones');
        $this->liberarSesion();

        $idEmpresa      = (int) $_SESSION['id_empresa'];
        $idConsignacion = (int) ($_REQUEST['id'] ?? 0);
        $lineas = $idConsignacion > 0
            ? $this->repository->getConsignacionDetalleLineas($idEmpresa, $idConsignacion)
            : [];
        if (empty($lineas)) {
            $this->json(['ok' => false, 'error' => 'No se encontró la consignación o no pertenece a esta empresa.'], 404);
        }

        [$headers, $data] = $this->filasExportLineasConsignacion($idEmpresa, $lineas);
        $data = self::ordenarExport($headers, $data);

        try {
            $empresa  = (new Empresa())->getPorId($idEmpresa) ?? [];
            $cab      = $lineas[0];
            $archivo  = 'Consignacion_' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($cab['secuencial'] ?? $idConsignacion));
            (new \App\Services\ReportService())->exportToExcel(
                $archivo,
                $headers,
                $data,
                'Consignación',
                $empresa['nombre'] ?? '',
                [
                    'Consignación' => (string) ($cab['secuencial'] ?? ''),
                    'Cliente'      => trim(($cab['cliente_nombre'] ?? '') . ' ' . ($cab['cliente_identificacion'] ?? '')),
                    'Estado'       => (string) ($cab['estado'] ?? ''),
                ]
            );
            exit;
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'error' => 'Error al generar el Excel: ' . $e->getMessage()], 500);
        }
    }

    /** Error de una descarga: JSON si la pidió la pantalla con fetch (el aviso lo muestra),
     *  texto plano si se abrió la URL directa. Termina la ejecución. */
    private function errorDescarga(string $mensaje, int $status): never
    {
        if ($this->esAjaxRequest()) {
            $this->json(['ok' => false, 'error' => $mensaje], $status);
        }
        http_response_code($status);
        echo $mensaje;
        exit;
    }

    /**
     * PDF del ESTADO completo de una consignación (botón del modal de detalle): el mismo
     * diseño del comprobante de Consignaciones de Ventas, pero con las cantidades
     * retornadas/facturadas/a cambio, el saldo por línea y el resumen del saldo en poder
     * del cliente.
     * Siempre es el documento COMPLETO (no reaplica los filtros de línea del listado):
     * es un estado del documento, no de la búsqueda. Usa el modelo general aunque la
     * empresa tenga una plantilla de diseño activa: la plantilla no conoce la columna de
     * saldo ni el resumen final.
     */
    public function consignacionPdf(): void
    {
        $this->requireLeer();
        $this->requirePestana('consignaciones');
        $this->liberarSesion();

        $idEmpresa      = (int) $_SESSION['id_empresa'];
        $idConsignacion = (int) ($_REQUEST['id'] ?? 0);
        if ($idConsignacion <= 0) {
            $this->errorDescarga('Consignación no válida.', 400);
        }

        try {
            $service = new \App\Services\modulos\ConsignacionVentaService(
                new \App\repositories\modulos\ConsignacionVentaRepository(),
                new \App\Rules\modulos\ConsignacionVentaRules(),
                new LogSistemaService()
            );
            $cons = $service->getDetalleCompleto($idConsignacion, $idEmpresa);
            if (!$cons) {
                $this->errorDescarga('No se encontró la consignación o no pertenece a esta empresa.', 404);
            }

            // Mismas fuentes que el PDF de Consignaciones de Ventas; el saldo se calcula
            // por línea igual que en la pestaña (consignado − retornado − facturado − a cambio).
            $retornado = $service->getRetornadoPorLinea($idConsignacion, $idEmpresa);
            $facturado = $service->getFacturadoPorLinea($idConsignacion, $idEmpresa);
            $cambiado  = $service->getCambiadoPorLinea($idConsignacion, $idEmpresa);
            $detalles  = $cons['detalles'] ?? [];
            foreach ($detalles as &$d) {
                $idDet = (int) ($d['id'] ?? 0);
                $d['retornado'] = (float) ($retornado[$idDet] ?? 0);
                $d['facturado'] = (float) ($facturado[$idDet] ?? 0);
                $d['cambiado']  = (float) ($cambiado[$idDet] ?? 0);
                $d['saldo']     = (float) ($d['cantidad'] ?? 0) - $d['retornado'] - $d['facturado'] - $d['cambiado'];
            }
            unset($d);

            $empresaModel = new Empresa();
            $empresa      = $empresaModel->getPorId($idEmpresa) ?? [];
            $establecimientos = $empresaModel->getEstablecimientos($idEmpresa);
            if (!empty($establecimientos[0]['logo_ruta'])) {
                $empresa['logo_ruta'] = $establecimientos[0]['logo_ruta'];
            }

            // Mismas columnas que el comprobante para el cliente de la consignación
            // (Configuración de Empresa → Consignaciones); el saldo sale siempre.
            $columnas = (array) \App\Services\modulos\ConfigModuloService::crear()->valor(
                $idEmpresa,
                'modulos/consignaciones-ventas',
                'columnas_pdf',
                (int) ($cons['id_cliente'] ?? 0) ?: null
            );
            (new \App\Services\modulos\ConsignacionVentaPdfService())->generar($cons, $detalles, $empresa, 'D', ['completo' => true, 'columnas' => $columnas]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->errorDescarga('Error al generar el PDF: ' . $e->getMessage(), 500);
        }
        exit;
    }

    // ────────────────────────────────────────────────────────────────
    // COMPROBACIÓN CON CONTABILIDAD (Auditoría)
    // ────────────────────────────────────────────────────────────────

    /**
     * Valor del inventario según el kardex contra las cuentas de inventario, al inicio y al
     * fin del período, documento por documento (solo lectura). Abarca todas las bodegas (la
     * contabilidad no las distingue); el acceso lo da Estados Financieros.
     */
    public function comprobacionContableAjax(): void
    {
        $this->requireLeer();
        $this->requirePestana('auditoria');
        $this->liberarSesion();
        $this->responderComprobacionContable($this->repository->definicionComprobacionContable());
    }

    // ────────────────────────────────────────────────────────────────
    // SEGUIMIENTO DE UN STOCK NEGATIVO (Existencias)
    // ────────────────────────────────────────────────────────────────
    /** Tope de movimientos del seguimiento. Un negativo se explica con el historial de UNA
     *  clave (producto+bodega+lote), que casi nunca pasa de unas decenas de movimientos; el
     *  tope está para el caso patológico de un producto con años de rotación y sin lote. */
    private const LIMITE_SEGUIMIENTO = 1000;

    /**
     * Explica el stock negativo de una fila de Existencias: los movimientos de kardex que la
     * componen, en orden cronológico y con saldo corrido, más un diagnóstico (en qué
     * movimiento cruzó a negativo) y los demás lotes del mismo producto y bodega.
     *
     * La clave llega en `cols` (qué columnas agrupan esa fila) con su valor al lado, y NO se
     * deduce del desglose que haya en pantalla: la fila ya sabe cuál es su clave, y el
     * selector Detalle puede haber cambiado entre que se pintó la tabla y se pulsó el número.
     */
    /**
     * Detalle de UN movimiento de la pestaña Movimientos (modal al pulsar la fila): cómo se
     * registró —documento, quién y cuándo, stock antes/después, costo—, los demás
     * movimientos que generó el mismo documento y, si el usuario puede ver el módulo del
     * documento, su cabecera y sus líneas (DocumentoOrigenService, el mismo que usa Mayores).
     */
    public function detalleMovimientoAjax(): void
    {
        $this->requireLeer();
        $this->requirePestana('movimientos');
        $this->liberarSesion();
        header('Content-Type: application/json');

        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idKardex  = (int) ($_REQUEST['id'] ?? 0);
            $denegadas = $this->bodegasDenegadas();
            $mov = $idKardex > 0 ? $this->repository->getMovimientoPorId($idEmpresa, $idKardex, $denegadas) : null;
            if ($mov === null) {
                throw new \InvalidArgumentException('El movimiento no existe o no tienes acceso a su bodega.');
            }

            // El documento completo solo si el usuario puede ver su módulo: las líneas traen
            // precios y cliente/proveedor, que este reporte no muestra.
            $documento = null;
            $docAviso  = null;
            $origen    = ReporteInventarioRepository::origenDocumento($mov['referencia_tipo']);
            $rutaDoc   = ReporteInventarioRepository::rutaModuloDocumento($mov['referencia_tipo']);
            if ($origen !== null && !empty($mov['documento_id'])) {
                if (!$this->permisosModuloPorRuta((string) $rutaDoc)['ver']) {
                    $docAviso = 'No tienes permiso para ver el módulo de este documento; solo se muestra su número.';
                } else {
                    try {
                        $documento = (new \App\Services\modulos\DocumentoOrigenService())
                            ->getDetalle($origen, (int) $mov['documento_id'], $idEmpresa);
                    } catch (\InvalidArgumentException $e) {
                        $docAviso = $e->getMessage();
                    }
                }
            }

            $pdf = null;
            if (!empty($mov['documento_numero']) && $rutaDoc !== null && $this->permisosModuloPorRuta($rutaDoc)['ver']) {
                $ruta = ReporteInventarioRepository::rutaPdfDocumento($mov['referencia_tipo'], $mov['documento_id']);
                $pdf  = $ruta !== null ? url($ruta) : null;
            }

            $relacionados = $this->repository->getMovimientosDelDocumento($idEmpresa, $mov, $denegadas);

            // Corregir la cantidad: movimientos vigentes de los orígenes permitidos y con
            // permiso de MODIFICAR el módulo del documento (compra, consignación, facturación
            // de consignación, factura de venta).
            $corregir = null;
            $rutaPermiso = \App\Services\modulos\InventarioService::CORREGIBLES_CANTIDAD[$mov['referencia_tipo']] ?? null;
            if ($rutaPermiso !== null
                && !\App\Helpers\Booleano::es($mov['eliminado'] ?? false)
                && $this->permisosModuloPorRuta($rutaPermiso)['actualizar']) {
                $corregir = [
                    'unidades'  => $this->unidadesCompatibles($idEmpresa, (int) $mov['id_producto']),
                    'es_compra' => in_array($mov['referencia_tipo'], ['compra', 'nota_credito_compra'], true),
                ];
            }

            echo json_encode([
                'ok'           => true,
                'corregir'     => $corregir,
                'movimiento'   => self::datosMovimiento($mov),
                'pdf'          => $pdf,
                'documento'    => $documento,
                'doc_aviso'    => $docAviso,
                'relacionados' => array_map(static fn($r) => [
                    'id'        => (int) $r['id'],
                    'actual'    => (int) $r['id'] === (int) $mov['id'],
                    'fecha'     => self::fechaHora($r['fecha_movimiento'] ?? null),
                    'tipo'      => (string) $r['tipo_movimiento'],
                    'origen'    => (string) $r['origen_label'],
                    'producto'  => trim(($r['producto_codigo'] ?? '') . ' - ' . ($r['producto_nombre'] ?? ''), ' -'),
                    'bodega'    => (string) ($r['bodega_nombre'] ?? ''),
                    'lote'      => (string) ($r['numero_lote'] ?? ''),
                    'nup'       => (string) ($r['nup'] ?? ''),
                    'caducidad' => !empty($r['fecha_caducidad']) ? date('d-m-Y', strtotime((string) $r['fecha_caducidad'])) : '',
                    'cantidad'  => (float) $r['cantidad'],
                    'costo'     => (float) $r['costo_unitario'],
                    'anulado'   => \App\Helpers\Booleano::es($r['eliminado'] ?? false),
                ], $relacionados),
            ]);
        } catch (\Throwable $e) {
            if (!$e instanceof \InvalidArgumentException) {
                \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            }
            echo json_encode(['ok' => false, 'error' => $e instanceof \InvalidArgumentException ? $e->getMessage() : 'No se pudo cargar el movimiento.']);
        }
        exit;
    }

    /**
     * Unidades en que se puede escribir la cantidad corregida: las activas del mismo tipo que
     * la unidad del producto (la del producto primero). Sin unidad en el producto, ninguna:
     * la cantidad se toma tal cual.
     */
    private function unidadesCompatibles(int $idEmpresa, int $idProducto): array
    {
        $idMedProd = (new \App\repositories\modulos\InventarioRepository())->getIdMedidaProducto($idProducto, $idEmpresa);
        if (!$idMedProd) {
            return [];
        }
        $todas = (new \App\repositories\modulos\UnidadesMedidaRepository())->getActive($idEmpresa);
        $tipo = null;
        foreach ($todas as $u) {
            if ((int) $u['id'] === $idMedProd) { $tipo = (int) $u['id_tipo']; }
        }
        $lista = [];
        foreach ($todas as $u) {
            if ($tipo !== null && (int) $u['id_tipo'] === $tipo && (float) $u['factor_base'] > 0) {
                $lista[] = ['id' => (int) $u['id'], 'nombre' => (string) $u['nombre'],
                            'factor' => (float) $u['factor_base'], 'producto' => (int) $u['id'] === $idMedProd];
            }
        }
        usort($lista, static fn($a, $b) => $b['producto'] <=> $a['producto'] ?: strcmp($a['nombre'], $b['nombre']));
        return $lista;
    }

    /**
     * Corrige la cantidad de un movimiento desde su detalle
     * (InventarioService::corregirCantidadMovimiento). Exige el permiso de MODIFICAR el
     * módulo del documento que lo generó (InventarioService::CORREGIBLES_CANTIDAD).
     */
    public function corregirCantidadMovimientoAjax(): void
    {
        $this->requireLeer();
        $this->requirePestana('movimientos');
        header('Content-Type: application/json');
        try {
            $idKardex = (int) ($_POST['id'] ?? 0);
            $cantidad = (float) str_replace(',', '.', (string) ($_POST['cantidad'] ?? '0'));
            $idMedida = (int) ($_POST['id_medida'] ?? 0) ?: null;
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $mov = $this->repository->getMovimientoPorId($idEmpresa, $idKardex, $this->bodegasDenegadas());
            if ($mov === null) {
                throw new \InvalidArgumentException('El movimiento no existe o no tienes acceso a su bodega.');
            }
            $rutaPermiso = \App\Services\modulos\InventarioService::CORREGIBLES_CANTIDAD[$mov['referencia_tipo']] ?? null;
            if ($rutaPermiso === null) {
                throw new \InvalidArgumentException('La cantidad de este tipo de movimiento no se corrige aquí: se corrige desde su documento.');
            }
            if (!$this->permisosModuloPorRuta($rutaPermiso)['actualizar']) {
                throw new \InvalidArgumentException('No tiene permiso para modificar el módulo de este documento.');
            }

            $srv = new \App\Services\modulos\InventarioService(
                new \App\repositories\modulos\InventarioRepository(), new \App\Services\LogSistemaService()
            );
            // Costo vacío = se conserva el costo total del movimiento.
            $costoTxt = trim(str_replace(',', '.', (string) ($_POST['costo'] ?? '')));
            $costo    = $costoTxt === '' ? null : (float) $costoTxt;
            $res = $srv->corregirCantidadMovimiento($idKardex, $cantidad, $idMedida, $idEmpresa, (int) $_SESSION['id_usuario'], $costo);
            $fmt = static fn(float $n): string => rtrim(rtrim(number_format($n, 4, ',', '.'), '0'), ',');
            $esCompra = in_array($mov['referencia_tipo'], ['compra', 'nota_credito_compra'], true);
            $msg = "Cantidad: {$fmt($res['antes'])} → {$fmt($res['despues'])}{$res['nota']}.";
            if (abs($res['costo_despues'] - $res['costo_antes']) >= 0.005) {
                $msg .= ' Costo total: ' . number_format($res['costo_antes'], 2, ',', '.') . ' → ' . number_format($res['costo_despues'], 2, ',', '.') . '.';
            }
            echo json_encode(['ok' => true, 'mensaje' => $msg . ($esCompra ? ' La compra ya muestra lo nuevo como enviado.' : ''),
                              'aviso' => $res['aviso_asiento']]);
        } catch (\Throwable $e) {
            $esUsuario = $e instanceof \InvalidArgumentException || ($e instanceof \RuntimeException && !$e instanceof \PDOException)
                || str_contains($e->getMessage(), 'período contable');
            if (!$esUsuario) {
                \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            }
            echo json_encode(['ok' => false, 'error' => $esUsuario ? $e->getMessage() : 'No se pudo corregir el movimiento.']);
        }
        exit;
    }

    /** Campos del movimiento ya formateados para el modal (fechas d-m-Y H:i:s). */
    private static function datosMovimiento(array $m): array
    {
        $fecha = static fn($v) => !empty($v) ? date('d-m-Y', strtotime((string) $v)) : '';
        return [
            'id'              => (int) $m['id'],
            'fecha'           => self::fechaHora($m['fecha_movimiento'] ?? null),
            'tipo'            => (string) $m['tipo_movimiento'],
            'origen'          => (string) $m['origen_label'],
            'es_correccion'   => (bool) $m['es_correccion'],
            'documento'       => $m['documento_numero'] ?: null,
            'referencia_id'   => $m['referencia_id'] !== null ? (int) $m['referencia_id'] : null,
            'producto'        => trim(($m['producto_codigo'] ?? '') . ' - ' . ($m['producto_nombre'] ?? ''), ' -'),
            'bodega'          => (string) ($m['bodega_nombre'] ?? ''),
            'medida'          => (string) ($m['medida_nombre'] ?? ''),
            'cantidad'        => (float) $m['cantidad'],
            'costo_unitario'  => (float) $m['costo_unitario'],
            'costo_total'     => (float) $m['costo_total'],
            'stock_anterior'  => $m['stock_anterior'] !== null ? (float) $m['stock_anterior'] : null,
            'stock_posterior' => $m['stock_posterior'] !== null ? (float) $m['stock_posterior'] : null,
            'lote'            => (string) ($m['numero_lote'] ?? ''),
            'nup'             => (string) ($m['nup'] ?? ''),
            'fabricacion'     => $fecha($m['fecha_fabricacion'] ?? null),
            'caducidad'       => $fecha($m['fecha_caducidad'] ?? null),
            'observaciones'   => (string) ($m['observaciones'] ?? ''),
            'creado_por'      => (string) ($m['creado_por'] ?? ''),
            'creado_el'       => self::fechaHora($m['created_at'] ?? null),
            'modificado_por'  => (string) ($m['modificado_por'] ?? ''),
            'modificado_el'   => self::fechaHora($m['updated_at'] ?? null),
            'anulado'         => \App\Helpers\Booleano::es($m['eliminado'] ?? false),
            'anulado_por'     => (string) ($m['eliminado_por'] ?? ''),
            'anulado_el'      => self::fechaHora($m['deleted_at'] ?? null),
            'otro_ambiente'   => \App\Helpers\Booleano::es($m['otro_ambiente'] ?? false),
            'con_asiento'     => !empty($m['id_asiento_contable']),
        ];
    }

    public function seguimientoNegativoAjax(): void
    {
        $this->requireLeer();
        $this->requirePestana('existencias');
        $this->liberarSesion();
        header('Content-Type: application/json');

        try {
            $idEmpresa  = (int) $_SESSION['id_empresa'];
            $idProducto = (int) ($_REQUEST['id_producto'] ?? 0);
            $idBodega   = (int) ($_REQUEST['id_bodega'] ?? 0);
            if ($idProducto <= 0 || $idBodega <= 0) {
                throw new \InvalidArgumentException('Parámetros no válidos.');
            }
            // Misma regla que el resto del reporte: una bodega sin acceso responde igual que
            // un id inexistente, sin decir que el motivo es el permiso.
            if (in_array($idBodega, $this->bodegasDenegadas(), true)) {
                throw new \InvalidArgumentException('Parámetros no válidos.');
            }

            // Las columnas que no vengan en `cols` NO forman parte del grupo: el seguimiento
            // suma entonces todos sus valores, igual que hace la fila que se está explicando.
            $clave = [];
            foreach (explode(',', (string) ($_REQUEST['cols'] ?? '')) as $col) {
                $col = trim($col);
                if ($col !== '') {
                    $clave[$col] = (string) ($_REQUEST[$col] ?? '');
                }
            }

            // Los filtros con los que se pintó la tabla, tal como los devolvió el Mostrar que
            // la generó (`filtros_saldo`). Se aceptan solo los que recortan el kardex: el
            // resto no cambia la suma de una fila y no tiene por qué llegar hasta aquí.
            $filtros = ['bodegas_denegadas' => $this->bodegasDenegadas()];
            foreach (['fecha_corte', 'numero_lote', 'nup', 'fecha_caducidad_desde', 'fecha_caducidad_hasta'] as $f) {
                $valor = trim((string) ($_REQUEST[$f] ?? ''));
                if ($valor !== '') {
                    $filtros[$f] = $valor;
                }
            }

            $rows = $this->repository->getSeguimientoClave(
                $idEmpresa, $idProducto, $idBodega, $clave, $filtros, self::LIMITE_SEGUIMIENTO
            );
            $hayMas = count($rows) > self::LIMITE_SEGUIMIENTO;
            if ($hayMas) {
                $rows = array_slice($rows, 0, self::LIMITE_SEGUIMIENTO);
            }

            $resumen = self::resumenSeguimiento($rows, $hayMas);
            // Los otros lotes se listan SIN el filtro de lote/NUP/caducidad, y solo con el
            // corte: esta tabla existe justamente para encontrar el lote gemelo que el filtro
            // de la pantalla estaría escondiendo.
            $grupos  = $this->repository->getGruposDeProductoBodega(
                $idEmpresa, $idProducto, $idBodega, (string) ($filtros['fecha_corte'] ?? '')
            );

            echo json_encode([
                'ok'      => true,
                'resumen' => $resumen,
                'rows'    => $this->renderRows($rows, fn($r) => self::filaSeguimiento($r, $resumen['id_cruce']), 12),
                'grupos'  => $this->renderRows($grupos, fn($r) => self::filaGrupoProductoBodega($r, $clave), 6),
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Diagnóstico del seguimiento, calculado en PHP sobre las filas ya traídas (son pocas y
     * ya están en memoria: repetir la consulta en SQL solo para contarlas no aporta).
     *
     * Lo que de verdad responde "¿por qué está en negativo?" es el primer movimiento en que
     * el saldo corrido cruza por debajo de 0, así que se identifica esa fila (`id_cruce`)
     * para resaltarla. Los dos casos que más se repiten se nombran aparte, porque el usuario
     * no tiene por qué deducirlos de la tabla:
     *  - `sin_entradas`: la clave no tiene NI UNA entrada, solo salidas. Típico de un lote
     *    que se facturó sin haberse ingresado nunca con ese lote.
     *  - `otro_ambiente`: hay movimientos de un tipo_ambiente distinto al de la empresa.
     *    Suman en Existencias pero NO se ven en la pestaña Movimientos, así que el negativo
     *    parece salir de la nada mientras no se sepa que están ahí.
     */
    private static function resumenSeguimiento(array $rows, bool $hayMas): array
    {
        $entradas = 0.0;
        $salidas  = 0.0;
        $otroAmbiente = 0;
        $idCruce = null;
        $cruce = null;

        foreach ($rows as $r) {
            $cantidad = (float) $r['cantidad'];
            if ($cantidad >= 0) {
                $entradas += $cantidad;
            } else {
                $salidas += abs($cantidad);
            }
            if (\App\Helpers\Booleano::es($r['otro_ambiente'] ?? false)) {
                $otroAmbiente++;
            }
            if ($idCruce === null && (float) $r['saldo'] < 0) {
                $idCruce = (int) $r['id'];
                $cruce = [
                    'fecha'         => self::fechaHora($r['fecha_movimiento'] ?? null),
                    'origen'        => (string) ($r['origen_label'] ?? ''),
                    'tipo'          => (string) ($r['tipo_movimiento'] ?? ''),
                    'referencia_id' => $r['referencia_id'] !== null ? (int) $r['referencia_id'] : null,
                    // Número visible del documento (001-001-000000123): con él se busca en su
                    // módulo; el referencia_id es interno. NULL si el origen no tiene serie.
                    'documento'     => ($r['documento_numero'] ?? null) ?: null,
                    'pdf'           => ($ruta = ReporteInventarioRepository::rutaPdfDocumento($r['referencia_tipo'] ?? null, $r['documento_id'] ?? null))
                                        && !empty($r['documento_numero']) ? url($ruta) : null,
                    'cantidad'      => $cantidad,
                    'saldo'         => (float) $r['saldo'],
                ];
            }
        }

        $ultima = $rows ? end($rows) : null;

        return [
            'total_movimientos' => count($rows),
            'entradas'      => $entradas,
            'salidas'       => $salidas,
            'saldo_final'   => $ultima ? (float) $ultima['saldo'] : 0.0,
            'id_cruce'      => $idCruce,
            'cruce'         => $cruce,
            'sin_entradas'  => !empty($rows) && $entradas == 0.0,
            'otro_ambiente' => $otroAmbiente,
            'primero'       => $rows ? self::fechaHora($rows[0]['fecha_movimiento'] ?? null) : '',
            'ultimo'        => $ultima ? self::fechaHora($ultima['fecha_movimiento'] ?? null) : '',
            // Con el listado recortado, el saldo final mostrado NO es el de la fila: hay que
            // decirlo, o el usuario creerá que el número del reporte está mal.
            'truncado'      => $hayMas,
        ];
    }

    /** Fecha del sistema: d-m-Y H:i:s (regla de UI). Cadena vacía si no hay fecha. */
    private static function fechaHora(?string $fecha): string
    {
        return !empty($fecha) ? date('d-m-Y H:i:s', strtotime($fecha)) : '';
    }

    /** Celda Documento del seguimiento: número del documento de origen. Sin serie (cargas,
     *  ajustes, transferencias…) queda el id interno, rotulado como tal. */
    private static function celdaDocumento(array $r): string
    {
        if (empty($r['documento_numero'])) {
            return '<span class="text-muted">' . ($r['referencia_id'] !== null ? 'id interno ' . (int) $r['referencia_id'] : '—') . '</span>';
        }
        return htmlspecialchars((string) $r['documento_numero']);
    }

    /** Celda PDF (última columna): el enlace lleva data-pdf-documento, así que lo abre
     *  CMG_pdfDocumento (Imprimir / Descargar / Ver); el endpoint de cada módulo valida su
     *  propio permiso. Vacía si el movimiento no tiene documento con serie. */
    private static function celdaPdf(array $r): string
    {
        $ruta = !empty($r['documento_numero'])
            ? ReporteInventarioRepository::rutaPdfDocumento($r['referencia_tipo'] ?? null, $r['documento_id'] ?? null)
            : null;
        if ($ruta === null) {
            return '';
        }
        return '<a href="' . htmlspecialchars(url($ruta), ENT_QUOTES) . '" data-pdf-documento'
            . ' class="text-danger" style="font-size:1.15rem;line-height:1;" title="PDF del documento '
            . htmlspecialchars((string) $r['documento_numero'], ENT_QUOTES) . '"><i class="bi bi-file-earmark-pdf"></i></a>';
    }

    /** Fila del seguimiento. Se resalta la del cruce a negativo y se marcan las que están en
     *  otro tipo_ambiente, que son justo las que no se ven en la pestaña Movimientos. */
    private static function filaSeguimiento(array $r, ?int $idCruce): string
    {
        $cantidad = (float) $r['cantidad'];
        $saldo    = (float) $r['saldo'];
        $esCruce  = $idCruce !== null && (int) $r['id'] === $idCruce;
        $otroAmb  = \App\Helpers\Booleano::es($r['otro_ambiente'] ?? false);
        $cad      = !empty($r['fecha_caducidad']) ? date('d-m-Y', strtotime((string) $r['fecha_caducidad'])) : '—';
        $obs      = trim((string) ($r['observaciones'] ?? ''));

        return '<tr' . ($esCruce ? ' class="table-danger"' : '') . '>'
            . '<td class="small text-nowrap">' . self::fechaHora($r['fecha_movimiento'] ?? null)
                . ($esCruce ? ' <i class="bi bi-arrow-down-circle-fill text-danger ms-1" title="Aquí el saldo cruza a negativo"></i>' : '')
                . '</td>'
            . '<td class="small">' . htmlspecialchars((string) ($r['tipo_movimiento'] ?? '')) . '</td>'
            . '<td class="small">' . htmlspecialchars((string) ($r['origen_label'] ?? ''))
                . ($otroAmb ? ' <span class="badge bg-warning text-dark" title="Movimiento de otro ambiente: no aparece en la pestaña Movimientos">otro ambiente</span>' : '')
                . '</td>'
            . '<td class="small text-nowrap">' . self::celdaDocumento($r) . '</td>'
            . '<td class="small">' . self::texto($r['numero_lote'] ?? null) . '</td>'
            . '<td class="small">' . self::texto($r['nup'] ?? null) . '</td>'
            . '<td class="small">' . $cad . '</td>'
            . '<td class="text-end fw-bold ' . ($cantidad < 0 ? 'text-danger' : 'text-success') . '">' . number_format($cantidad, 2) . '</td>'
            . '<td class="text-end fw-bold ' . ($saldo < 0 ? 'text-danger' : '') . '">' . number_format($saldo, 2) . '</td>'
            . '<td class="small">' . self::texto($r['usuario_nombre'] ?? null) . '</td>'
            // Observaciones completas: la celda crece hacia abajo (sin recorte con «…»), con un
            // ancho mínimo para que un texto largo no quede en una columna de una palabra.
            . '<td class="small text-muted ri-seg-obs">' . htmlspecialchars($obs !== '' ? $obs : '—') . '</td>'
            . '<td class="text-center">' . self::celdaPdf($r) . '</td>'
            . '</tr>';
    }

    /** Fila de "otros grupos del mismo producto y bodega". Marca el grupo que se está
     *  siguiendo y resalta los negativos: son los candidatos a ser el mismo lote escrito
     *  de otra forma. */
    private static function filaGrupoProductoBodega(array $r, array $clave): string
    {
        $saldo  = (float) $r['saldo'];
        $lote   = (string) ($r['numero_lote'] ?? '');
        $nup    = (string) ($r['nup'] ?? '');
        $cadRaw = (string) ($r['fecha_caducidad'] ?? '');

        // "El que se está siguiendo" se decide SOLO con las columnas que forman la clave: en
        // "Por lotes", dos grupos con el mismo lote y distinta caducidad son la misma fila.
        // Con la clave vacía ("En general") no se marca ninguno: la fila los agrega TODOS, así
        // que marcarlos sería teñir la tabla entera y perder justo lo que distingue unos de
        // otros. Ahí esta tabla no muestra "los otros", sino de qué se compone la fila.
        $esActual = $clave !== [];
        foreach (['lote' => $lote, 'nup' => $nup, 'caducidad' => $cadRaw] as $col => $valor) {
            if (array_key_exists($col, $clave) && (string) $clave[$col] !== $valor) {
                $esActual = false;
                break;
            }
        }

        return '<tr' . ($esActual ? ' class="table-primary"' : '') . '>'
            . '<td class="small">' . self::texto($lote)
                . ($esActual ? ' <span class="badge bg-primary">esta fila</span>' : '') . '</td>'
            . '<td class="small">' . self::texto($nup) . '</td>'
            . '<td class="small">' . ($cadRaw !== '' ? date('d-m-Y', strtotime($cadRaw)) : '—') . '</td>'
            . '<td class="text-end fw-bold ' . ($saldo < 0 ? 'text-danger' : '') . '">' . number_format($saldo, 2) . '</td>'
            . '<td class="text-end small text-muted">' . (int) $r['movimientos'] . '</td>'
            . '<td class="small text-nowrap text-muted">' . self::fechaHora($r['ultimo_movimiento'] ?? null) . '</td>'
            . '</tr>';
    }

    // ────────────────────────────────────────────────────────────────
    // AUTOCOMPLETAR
    // ────────────────────────────────────────────────────────────────
    public function getProductosAjax(): void
    {
        $this->requireLeer();
        $this->liberarSesion();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar    = trim($_GET['q'] ?? '');

        $repo   = new ProductoRepository();
        $result = $repo->getListado($idEmpresa, $buscar, 1, 15, 'nombre', 'ASC');

        echo json_encode(['ok' => true, 'data' => $result['rows']]);
        exit;
    }

    public function getClientesAjax(): void
    {
        $this->requireLeer();
        $this->liberarSesion();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar    = trim($_GET['q'] ?? '');

        $repo   = new ClienteRepository();
        $result = $repo->getListado($idEmpresa, $buscar, 1, 15, 'nombre', 'ASC');

        $data = array_map(fn($row) => [
            'id'              => $row['id'],
            'nombre'          => $row['nombre'] ?? '',
            'identificacion'  => $row['identificacion'] ?? '',
        ], $result['rows'] ?? []);

        echo json_encode(['ok' => true, 'data' => $data]);
        exit;
    }

    // ────────────────────────────────────────────────────────────────
    // EXPORTACIÓN
    // ────────────────────────────────────────────────────────────────
    public function exportExcel(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $tab = $this->normalizarPestana($_REQUEST['tab'] ?? 'existencias');
        $this->requirePestana($tab);
        $this->liberarSesion();

        [$headers, $exportData, $titulo] = $this->datosExportCancelable($idEmpresa, $tab, 'excel');
        $exportData = self::ordenarExport($headers, $exportData);

        $maxFilas = self::maxFilasExcel(count($headers));
        if (count($exportData) > $maxFilas) {
            $this->bloquearExportPorVolumen('Excel', $tab, count($exportData), $maxFilas);
        }

        try {
            $empresa       = (new Empresa())->getPorId($idEmpresa);
            $nombreEmpresa = $empresa['nombre'] ?? '';

            // Existencias: encabezado con la fecha del saldo y TODOS los filtros aplicados,
            // para que el archivo se entienda solo (qué stock es, a qué fecha y de qué).
            $infoLineas = match ($tab) {
                'existencias' => $this->lineasFiltrosExistencias($idEmpresa, $headers),
                'movimientos' => $this->lineasFiltrosMovimientos($idEmpresa, $headers),
                default       => [],
            };

            $reportService = new \App\Services\ReportService();
            $reportService->exportToExcel($titulo, $headers, $exportData, $titulo, $nombreEmpresa, $infoLineas);
            exit;
        } catch (\Throwable $e) {
            echo 'Error al generar Excel: ' . $e->getMessage();
        }
    }

    /**
     * Líneas de encabezado del Excel de Existencias (etiqueta => valor): la fecha a la que
     * corresponde el saldo y cada filtro de la pantalla con su valor ("Todos" cuando no se
     * filtró), con los nombres que ve el usuario en vez de los ids.
     *
     * Un filtro cuyo dato ya sale como columna del Excel (Bodega, Producto, Lote…) no se
     * repite en el encabezado: el valor se lee en cada fila. La excepción es un rango de
     * caducidad aplicado, que no se deduce de las fechas que aparecen en la columna.
     *
     * @param string[] $headers columnas del Excel que se va a generar.
     * @return array<string,string>
     */
    private function lineasFiltrosExistencias(int $idEmpresa, array $headers = []): array
    {
        $f = $this->getFiltrosExistencias();
        $fmt = fn($v) => ($v !== '' && strtotime((string) $v)) ? date('d-m-Y', strtotime((string) $v)) : '';

        // Nombre de un id dentro de una lista [id, nombre].
        $nombreEn = function (array $lista, $id, string $todos): string {
            if (empty($id)) return $todos;
            foreach ($lista as $r) {
                if ((int) $r['id'] === (int) $id) return (string) $r['nombre'];
            }
            return $todos;
        };

        $corte = $fmt($f['fecha_corte'] ?? '');
        $lineas = [
            'Saldo al'   => $corte !== '' ? $corte : date('d-m-Y H:i:s') . ' (saldo actual)',
            'Generado el' => date('d-m-Y H:i:s'),
        ];

        $desgloses = [
            'GENERAL'                   => 'En general',
            'LOTE'                      => 'Por lotes',
            'CADUCIDAD'                 => 'Por caducidad',
            'LOTE_CADUCIDAD'            => 'Lote + caducidad',
            self::DESGLOSE_CONSIGNACION => 'Lote + consignación',
        ];
        $lineas['Detalle'] = $desgloses[$f['desglose']] ?? (string) $f['desglose'];
        if ($f['desglose'] === 'GENERAL') {
            $agrupar = ['NINGUNO' => 'Detallado', 'PRODUCTO' => 'Por Producto', 'CATEGORIA' => 'Por Categoría', 'BODEGA' => 'Por Bodega'];
            $lineas['Agrupar por'] = $agrupar[$f['agrupar_por']] ?? 'Detallado';
        }

        $lineas['Bodega']    = $nombreEn((new BodegaRepository())->getBodegasEmpresa($idEmpresa), $f['id_bodega'], 'Todas');
        $lineas['Categoría'] = $nombreEn((new CategoriaRepository())->getCombo($idEmpresa), $f['id_categoria'], 'Todas');
        $lineas['Marca']     = $nombreEn((new MarcaRepository())->getCombo($idEmpresa), $f['id_marca'], 'Todas');

        $producto = 'Todos';
        if (!empty($f['id_producto'])) {
            $p = (new ProductoRepository())->getPorId((int) $f['id_producto'], $idEmpresa);
            if ($p) $producto = trim(($p['codigo'] ?? '') . ' - ' . ($p['nombre'] ?? ''), ' -');
        }
        $lineas['Producto'] = $producto;

        $estados = ['QUIEBRE' => 'En quiebre', 'ALERTA' => 'Bajo mínimo', 'NORMAL' => 'Normal', 'EXCESO' => 'Sobre máximo'];
        $lineas['Estado']     = $estados[$f['estado_stock']] ?? 'Todos';
        $consig = ['CON' => 'Con consignado', 'SIN' => 'Sin consignado'];
        $lineas['Consignado'] = $consig[$f['consignado']] ?? 'Todos';
        $lineas['Lote']       = $f['numero_lote'] !== '' ? $f['numero_lote'] : 'Todos';
        $lineas['NUP']        = $f['nup'] !== '' ? $f['nup'] : 'Todos';

        $cadDesde = $fmt($f['fecha_caducidad_desde'] ?? '');
        $cadHasta = $fmt($f['fecha_caducidad_hasta'] ?? '');
        $lineas['Caducidad'] = match (true) {
            $cadDesde !== '' && $cadHasta !== '' => "Del {$cadDesde} al {$cadHasta}",
            $cadDesde !== ''                     => "Desde {$cadDesde}",
            $cadHasta !== ''                     => "Hasta {$cadHasta}",
            default                              => 'Todas',
        };
        if (($f['vencimiento'] ?? '') !== '') {
            $lineas['Vencimiento'] = self::VENCIMIENTOS[$f['vencimiento']] ?? $f['vencimiento'];
        }
        if ($f['buscar'] !== '') {
            $lineas['Búsqueda'] = $f['buscar'];
        }

        // Un rango de caducidad aplicado no se deduce de las fechas de la columna: se conserva.
        $conservar = ($cadDesde !== '' || $cadHasta !== '') ? ['Caducidad'] : [];
        return self::sinFiltrosQueSonColumna($lineas, $headers, [
            'Bodega'     => 'Bodega',
            'Categoría'  => 'Categoría',
            'Marca'      => 'Marca',
            'Producto'   => 'Producto',
            'Estado'     => 'Estado',
            'Consignado' => 'Consignación',
            'Lote'       => 'Lote',
            'NUP'        => 'NUP',
            'Caducidad'  => 'Caducidad',
        ], $conservar);
    }

    /**
     * Quita del encabezado del Excel los filtros cuyo dato ya sale como columna: el valor se
     * lee en cada fila y repetirlo arriba solo estorba.
     *
     * @param array<string,string> $lineas           etiqueta del filtro => valor.
     * @param string[]             $headers          columnas del Excel que se va a generar.
     * @param array<string,string> $columnaDelFiltro etiqueta del filtro => columna que lo muestra.
     * @param string[]             $conservar        filtros que se dejan aunque exista la columna
     *                                               (p. ej. un rango, que la columna no revela).
     */
    private static function sinFiltrosQueSonColumna(array $lineas, array $headers, array $columnaDelFiltro, array $conservar = []): array
    {
        foreach ($columnaDelFiltro as $filtro => $columna) {
            if (in_array($columna, $headers, true) && !in_array($filtro, $conservar, true)) {
                unset($lineas[$filtro]);
            }
        }
        return $lineas;
    }

    /**
     * Líneas de encabezado del Excel de Movimientos, con la misma regla que Existencias:
     * periodo y cada filtro con su valor ("Todos" si no se usó), sin repetir los que ya
     * salen como columna (Bodega, Producto, Tipo, Origen, Lote, Observaciones).
     *
     * @param string[] $headers columnas del Excel que se va a generar.
     * @return array<string,string>
     */
    private function lineasFiltrosMovimientos(int $idEmpresa, array $headers = []): array
    {
        $f = $this->getFiltrosMovimientos();
        $fmt = fn($v) => ($v !== '' && strtotime((string) $v)) ? date('d-m-Y', strtotime((string) $v)) : '';
        $rango = function (string $desde, string $hasta, string $todos): string {
            return match (true) {
                $desde !== '' && $hasta !== '' => "Del {$desde} al {$hasta}",
                $desde !== ''                  => "Desde {$desde}",
                $hasta !== ''                  => "Hasta {$hasta}",
                default                        => $todos,
            };
        };
        $nombreEn = function (array $lista, $id, string $todos): string {
            if (empty($id)) return $todos;
            foreach ($lista as $r) {
                if ((int) $r['id'] === (int) $id) return (string) $r['nombre'];
            }
            return $todos;
        };

        $lineas = [
            'Periodo'     => $rango($fmt($f['fecha_desde']), $fmt($f['fecha_hasta']), 'Todo el histórico'),
            'Generado el' => date('d-m-Y H:i:s'),
        ];
        $agrupar = [
            'NINGUNO' => 'Detallado', 'PRODUCTO' => 'Por Producto', 'BODEGA' => 'Por Bodega',
            'TIPO' => 'Por Tipo', 'ORIGEN' => 'Por Origen', 'FECHA' => 'Por Fecha', 'MES' => 'Por Mes',
        ];
        $lineas['Agrupar por']  = $agrupar[$f['agrupar_por']] ?? 'Detallado';
        $lineas['Correcciones'] = $f['ocultar_correcciones'] ? 'Ocultar las que se anulan' : 'Mostrar todas';

        $tipos = ['entrada' => 'Entrada', 'salida' => 'Salida', 'ajuste' => 'Ajuste', 'transferencia' => 'Transferencia'];
        $lineas['Tipo']      = $tipos[$f['tipo_movimiento']] ?? 'Todos';
        $lineas['Bodega']    = $nombreEn((new BodegaRepository())->getBodegasEmpresa($idEmpresa), $f['id_bodega'], 'Todas');
        $lineas['Categoría'] = $nombreEn((new CategoriaRepository())->getCombo($idEmpresa), $f['id_categoria'], 'Todas');
        $lineas['Marca']     = $nombreEn((new MarcaRepository())->getCombo($idEmpresa), $f['id_marca'], 'Todas');
        $lineas['Origen']    = $f['referencia_tipo'] !== ''
            ? ReporteInventarioRepository::labelOrigen((string) $f['referencia_tipo'])
            : 'Todos';
        // La lista de usuarios recorre el kardex: solo se pide si se filtró por uno.
        $lineas['Usuario'] = !empty($f['id_usuario'])
            ? $nombreEn((new InventarioRepository())->getUsuariosConMovimientos($idEmpresa), $f['id_usuario'], 'Todos')
            : 'Todos';

        $producto = 'Todos';
        if (!empty($f['id_producto'])) {
            $p = (new ProductoRepository())->getPorId((int) $f['id_producto'], $idEmpresa);
            if ($p) $producto = trim(($p['codigo'] ?? '') . ' - ' . ($p['nombre'] ?? ''), ' -');
        }
        $lineas['Producto'] = $producto;

        $lineas['Lote'] = $f['numero_lote'] !== '' ? $f['numero_lote'] : 'Todos';
        $lineas['NUP']  = $f['nup'] !== '' ? $f['nup'] : 'Todos';
        $cadDesde = $fmt($f['fecha_caducidad_desde']);
        $cadHasta = $fmt($f['fecha_caducidad_hasta']);
        $lineas['Caducidad']     = $rango($cadDesde, $cadHasta, 'Todas');
        $lineas['Observaciones'] = $f['observaciones'] !== '' ? $f['observaciones'] : 'Todas';
        if ($f['buscar'] !== '') {
            $lineas['Búsqueda'] = $f['buscar'];
        }

        // El Periodo se conserva aunque exista la columna Fecha: un rango no se lee en las filas.
        return self::sinFiltrosQueSonColumna($lineas, $headers, [
            'Bodega'        => 'Bodega',
            'Categoría'     => 'Categoría',
            'Marca'         => 'Marca',
            'Producto'      => 'Producto',
            'Tipo'          => 'Tipo',
            'Origen'        => 'Origen',
            'Lote'          => 'Lote',
            'NUP'           => 'NUP',
            'Caducidad'     => 'Caducidad',
            'Observaciones' => 'Observaciones',
        ], ($cadDesde !== '' || $cadHasta !== '') ? ['Caducidad'] : []);
    }

    /**
     * Celdas máximas que se arman en un Excel. PhpSpreadsheet guarda cada celda como objeto
     * (~1 KB con su estilo): las 50.000 filas × 12 columnas del tope de exportación son
     * ~600.000 celdas y agotan los 512 MB de PHP, que muere con un error fatal y el usuario
     * solo ve una pestaña en blanco. Por encima de esto se pide acotar los filtros.
     */
    private const EXCEL_MAX_CELDAS = 250000;

    private static function maxFilasExcel(int $nColumnas): int
    {
        return intdiv(self::EXCEL_MAX_CELDAS, max(1, $nColumnas));
    }

    /**
     * Filas máximas de un PDF. Html2Pdf tarda de forma cuadrática con el largo de la tabla
     * (medido con la tabla de 12 columnas de este reporte, 25-09-2026: 500 filas 11 s,
     * 1.000 filas 61 s, 2.000 filas 227 s): pasadas unas 2.000 filas choca con el
     * max_execution_time de 300 s y el usuario solo ve una pestaña en blanco. La memoria
     * no es el problema (124 MB con 2.000 filas).
     */
    private const PDF_MAX_FILAS = 1000;

    /**
     * Corta la exportación (Excel o PDF) por volumen y explica cómo acotarla. La pantalla descarga
     * con fetch (X-Requested-With) y muestra el mensaje en un aviso; si se abre la URL directa,
     * se ve la misma explicación como página. Termina la ejecución.
     */
    private function bloquearExportPorVolumen(string $formato, string $tab, int $total, int $maxFilas): void
    {
        $tope    = ReporteInventarioRepository::LIMITE_FILAS_EXPORT;
        $totalTx = $total > $tope
            ? 'más de ' . number_format($tope, 0, ',', '.')
            : number_format($total, 0, ',', '.');
        $maxTx   = number_format($maxFilas, 0, ',', '.');

        $sugerencia = match ($tab) {
            'movimientos', 'consignaciones' =>
                'Filtra por año (Fecha desde / Fecha hasta dentro de un mismo año; si aún es mucho, por meses), '
                . 'o acota por bodega, producto o categoría, y exporta cada parte por separado.',
            default =>
                'Acota el reporte por bodega, categoría o producto (o agrúpalo en lugar del detalle) '
                . 'y exporta cada parte por separado.',
        };
        $mensaje = "El reporte tiene {$totalTx} filas y el máximo que se puede descargar a {$formato}"
            . ($formato === 'Excel' ? ' con estas columnas' : '')
            . " es de {$maxTx}. {$sugerencia}"
            . ($formato === 'PDF' ? ' El Excel admite muchas más filas que el PDF.' : '');

        if ($this->esAjaxRequest()) {
            $this->json(['ok' => false, 'demasiadas_filas' => true, 'error' => $mensaje], 422);
        }

        http_response_code(422);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8">'
            . '<title>Reporte demasiado grande</title>'
            . '<style>body{font-family:Arial,Helvetica,sans-serif;background:#f6f7f9;color:#333;margin:0;padding:48px 16px}'
            . '.caja{max-width:560px;margin:0 auto;background:#fff;border:1px solid #e3e6ea;border-radius:8px;padding:24px 28px}'
            . 'h1{font-size:18px;margin:0 0 12px}p{line-height:1.5;margin:0}</style>'
            . '</head><body><div class="caja">'
            . '<h1>El reporte es demasiado grande para descargar a ' . $formato . '</h1>'
            . '<p>' . htmlspecialchars($mensaje) . '</p>'
            . '</div></body></html>';
        exit;
    }

    public function exportPdf(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $tab = $this->normalizarPestana($_REQUEST['tab'] ?? 'existencias');
        $this->requirePestana($tab);
        $this->liberarSesion();

        [$headers, $exportData, $titulo, $pdfHorizontal, $pdfAnchos] = $this->datosExportCancelable($idEmpresa, $tab, 'pdf') + [3 => true, 4 => []];
        // Ancho (%) de cada columna, solo si el reporte lo da (Consignaciones, según «Personalizar»).
        $anchoCol = static fn(int $i): string => isset($pdfAnchos[$i]) ? ' style="width:' . $pdfAnchos[$i] . '%"' : '';
        $exportData = self::ordenarExport($headers, $exportData);

        if (count($exportData) > self::PDF_MAX_FILAS) {
            $this->bloquearExportPorVolumen('PDF', $tab, count($exportData), self::PDF_MAX_FILAS);
        }

        try {
            $empresa       = (new Empresa())->getPorId($idEmpresa) ?? [];
            $nombreEmpresa = $empresa['nombre'] ?? 'REPORTE DE INVENTARIOS';

            $autoload = MVC_ROOT . '/vendor/autoload.php';
            if (file_exists($autoload)) require_once $autoload;

            ob_start();
            ?>
            <style>
                table { width: 100%; border-collapse: collapse; font-family: Arial, sans-serif; font-size: 8.5pt; margin: 0 auto 20px auto; }
                th { background: #f2f2f2; border: 1px solid #ccc; padding: 5px; text-align: center; }
                td { border: 1px solid #ccc; padding: 5px; }
                .text-end { text-align: right; }
                .header { text-align: center; margin-bottom: 20px; }
            </style>
            <div class="header">
                <h2><?= htmlspecialchars($nombreEmpresa) ?></h2>
                <h3><?= htmlspecialchars($titulo) ?></h3>
                <p>Fecha de reporte: <?= date('d-m-Y H:i:s') ?></p>
            </div>
            <table>
                <thead>
                    <tr><?php foreach ($headers as $i => $h): ?><th<?= $anchoCol($i) ?>><?= htmlspecialchars($h) ?></th><?php endforeach; ?></tr>
                </thead>
                <tbody>
                    <?php foreach ($exportData as $row): ?>
                        <tr>
                            <?php foreach ($row as $i => $val): ?>
                                <td class="<?= is_numeric($val) ? 'text-end' : '' ?>"<?= $anchoCol((int) $i) ?>><?= htmlspecialchars((string) $val) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php
            $html = ob_get_clean();
            $html2pdf = new \Spipu\Html2Pdf\Html2Pdf($pdfHorizontal ? 'L' : 'P', 'A4', 'es');
            $html2pdf->writeHTML($html);
            $html2pdf->output('ReporteInventarios_' . date('Ymd_His') . '.pdf', 'D');
            exit;
        } catch (\Throwable $e) {
            echo 'Error al generar PDF: ' . $e->getMessage();
        }
    }

    /**
     * Títulos de la pantalla que en el archivo se llaman distinto (clave y valor normalizados
     * con normalizarTitulo). Consignaciones "En general" muestra una fila por documento y
     * exporta una por línea: "Total productos" de la pantalla es "Consignado" en el archivo.
     */
    private const ALIAS_COLUMNA_EXPORT = [
        'totalproductos'      => 'consignado',
        'responsabletraslado' => 'responsabledetraslado',
        'descripcion'         => 'producto',
    ];

    private static function normalizarTitulo(string $t): string
    {
        $t = mb_strtolower(trim($t), 'UTF-8');
        $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        return preg_replace('/[^a-z0-9]/', '', $t);
    }

    /**
     * Ordena las filas del PDF/Excel igual que la tabla en pantalla (RI_Orden en
     * reporte_inventarios.js manda orden_columna = título del encabezado y orden_sentido).
     * Mismas reglas que la pantalla: números como números, fechas d-m-Y [H:i] por fecha,
     * texto sin distinguir mayúsculas ni tildes ("A2" antes que "A10"), vacíos y "-" al final.
     * Las filas de cierre (TOTALES, aviso de listado recortado) se quedan al final.
     * Si la columna no existe en el archivo, se deja el orden del reporte.
     */
    private static function ordenarExport(array $headers, array $data): array
    {
        $col = self::normalizarTitulo((string) ($_REQUEST['orden_columna'] ?? ''));
        if ($col === '' || count($data) < 2) {
            return $data;
        }
        $titulos = array_map(fn($h) => self::normalizarTitulo((string) $h), array_values($headers));
        $idx = array_search($col, $titulos, true);
        if ($idx === false && isset(self::ALIAS_COLUMNA_EXPORT[$col])) {
            $idx = array_search(self::ALIAS_COLUMNA_EXPORT[$col], $titulos, true);
        }
        if ($idx === false) {
            return $data;
        }
        $dir = strtoupper((string) ($_REQUEST['orden_sentido'] ?? 'ASC')) === 'DESC' ? -1 : 1;

        $fijas = [];
        $filas = [];
        foreach (array_values($data) as $i => $fila) {
            $fila  = array_values($fila);
            $first = (string) ($fila[0] ?? '');
            if ($first === 'TOTALES' || str_starts_with($first, '***')) {
                $fijas[] = $fila;
                continue;
            }
            $filas[] = ['f' => $fila, 'i' => $i, 'k' => self::claveOrdenExport($fila[$idx] ?? null)];
        }

        usort($filas, function ($a, $b) use ($dir) {
            [$ta, $va] = $a['k'];
            [$tb, $vb] = $b['k'];
            if ($ta === 0 || $tb === 0) {
                return $ta === $tb ? $a['i'] <=> $b['i'] : ($ta === 0 ? 1 : -1);
            }
            if ($ta !== $tb) {
                $r = $ta <=> $tb;            // números antes que texto
            } elseif ($ta === 1) {
                $r = $va <=> $vb;
            } else {
                $r = strnatcmp($va, $vb);
            }
            return $r !== 0 ? $r * $dir : $a['i'] <=> $b['i'];
        });

        return array_merge(array_column($filas, 'f'), $fijas);
    }

    /** @return array{0:int,1:mixed} [0 vacío | 1 número/fecha | 2 texto, valor] */
    private static function claveOrdenExport($v): array
    {
        if (is_int($v) || is_float($v)) {
            return [1, (float) $v];
        }
        $t = trim((string) $v);
        if ($t === '' || $t === '-' || $t === '—') {
            return [0, 0];
        }
        if (preg_match('/^(\d{2})[-\/](\d{2})[-\/](\d{4})(?:\s+(\d{2}):(\d{2})(?::(\d{2}))?)?$/', $t, $m)) {
            return [1, (float) ($m[3] . $m[2] . $m[1] . str_pad($m[4] ?? '', 2, '0') . str_pad($m[5] ?? '', 2, '0') . str_pad($m[6] ?? '', 2, '0'))];
        }
        $n = str_replace(['$', '%', ' '], '', $t);
        if (preg_match('/^-?\d{1,3}(,\d{3})*(\.\d+)?$/', $n) || preg_match('/^-?\d+(\.\d+)?$/', $n)) {
            return [1, (float) str_replace(',', '', $n)];
        }
        $t = mb_strtolower($t, 'UTF-8');
        $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n~']);
        return [2, $t];
    }

    /**
     * Si la exportación llegó al tope, lo dice en una última fila del propio archivo:
     * un Excel recortado en silencio es peor que uno que avisa de que falta algo.
     */
    private static function recortarExport(array $rows, int $nColumnas): array
    {
        $tope = ReporteInventarioRepository::LIMITE_FILAS_EXPORT;
        if (count($rows) <= $tope) {
            return $rows;
        }
        $rows = array_slice($rows, 0, $tope);
        $rows[] = array_pad(
            ['*** Listado recortado en ' . number_format($tope) . ' filas. Afina los filtros para exportarlo completo. ***'],
            $nColumnas,
            ''
        );
        return $rows;
    }

    /**
     * datosExport() con la conexión marcada para el botón "Cancelar" del aviso "Generando…".
     * Si el usuario canceló, responde sin registrar un error (el navegador ya no espera nada).
     * @return array{0: array, 1: array, 2: string}
     */
    private function datosExportCancelable(int $idEmpresa, string $tab, string $medio = 'excel'): array
    {
        try {
            self::validarRangosFechas();
        } catch (\InvalidArgumentException $e) {
            $this->errorDescarga($e->getMessage(), 422);
        }
        $this->marcarConsultaCancelable();
        try {
            return $this->datosExport($idEmpresa, $tab, $medio);
        } catch (\Throwable $e) {
            if (self::esConsultaCancelada($e)) {
                $this->errorDescarga('Consulta cancelada.', 409);
            }
            throw $e;
        }
    }

    /** @return array{0: array, 1: array, 2: string} [headers, filas, título] */
    private function datosExport(int $idEmpresa, string $tab, string $medio = 'excel'): array
    {
        switch ($tab) {
            case 'movimientos':
                $filtros = $this->getFiltrosMovimientos();
                $modo = $filtros['agrupar_por'];
                $rows = match ($modo) {
                    'PRODUCTO' => $this->repository->getMovimientosAgrupadoProducto($idEmpresa, $filtros),
                    'BODEGA'   => $this->repository->getMovimientosAgrupadoBodega($idEmpresa, $filtros),
                    'TIPO'     => $this->repository->getMovimientosAgrupadoTipo($idEmpresa, $filtros),
                    'ORIGEN'   => $this->repository->getMovimientosAgrupadoOrigen($idEmpresa, $filtros),
                    'FECHA'    => $this->repository->getMovimientosAgrupadoFecha($idEmpresa, $filtros),
                    'MES'      => $this->repository->getMovimientosAgrupadoMes($idEmpresa, $filtros),
                    default    => $this->repository->getMovimientosDetalle($idEmpresa, $filtros, ReporteInventarioRepository::LIMITE_FILAS_EXPORT),
                };
                // Columnas según «Personalizar». Con filtros de Tipo/Origen/Usuario/Observaciones
                // el saldo corrido no es stock: el archivo sale sin Saldo, igual que la pantalla.
                $quitar = ($modo === 'NINGUNO' && !ReporteInventarioRepository::saldoCorridoEsStock($filtros)) ? ['saldo'] : [];
                [$columnas, $horizontal] = $this->columnasArchivo(self::vistaMovimientos($modo), $medio, $quitar);
                if ($modo === 'NINGUNO') {
                    $valor = static function (array $r, string $k) {
                        $inicial = !empty($r['es_saldo_inicial']);
                        $cant = (float) ($r['cantidad'] ?? 0);
                        return match ($k) {
                            'codigo'        => $r['producto_codigo'] ?? '',
                            'fecha'         => date($inicial ? 'd-m-Y' : 'd-m-Y H:i', strtotime((string) $r['fecha_movimiento'])),
                            'producto'      => $r['producto_nombre'] ?? '',
                            'bodega'        => $r['bodega_nombre'] ?? '',
                            'tipo'          => $inicial ? 'SALDO INICIAL' : strtoupper($r['tipo_movimiento'] ?? ''),
                            'origen'        => $inicial ? 'Antes del periodo'
                                : ($r['origen_label'] ?? '') . (!empty($r['es_correccion']) ? ' [Corrección]' : ''),
                            'entradas'      => $inicial ? 0 : ($cant > 0 ? $cant : 0),
                            'salidas'       => $inicial ? 0 : ($cant < 0 ? abs($cant) : 0),
                            'saldo'         => (float) $r['saldo'],
                            'costo'         => (float) $r['costo_unitario'],
                            'lote'          => $inicial ? '' : ($r['numero_lote'] ?? ''),
                            'caducidad'     => (!$inicial && !empty($r['fecha_caducidad'])) ? date('d-m-Y', strtotime((string) $r['fecha_caducidad'])) : '',
                            'observaciones' => $inicial ? '' : ($r['observaciones'] ?? ''),
                            default         => '',
                        };
                    };
                } else {
                    $valor = static fn(array $r, string $k) => match ($k) {
                        'codigo'              => (string) ($r['codigo_grupo'] ?? ''),
                        'producto', 'grupo'   => (string) $r['nombre_grupo'],
                        'movimientos'         => (int) $r['cantidad_movimientos'],
                        'entradas'            => (float) $r['total_entradas'],
                        'salidas'             => (float) $r['total_salidas'],
                        'saldo_neto'          => (float) $r['saldo_neto'],
                        'costo_total'         => (float) $r['costo_total'],
                        default               => '',
                    };
                }
                [$headers, $data] = self::exportPorColumnas($rows, $columnas, $medio, $valor);
                return [$headers, self::recortarExport($data, count($headers)), 'Movimientos de Inventario', $horizontal, self::anchosPdf($columnas)];

            case 'valorizacion':
                $filtros = $this->getFiltrosValorizacion();
                $modo = self::modoValorizacion($filtros['agrupar_por']);
                $rows = match ($modo) {
                    'CATEGORIA' => $this->repository->getValorizacionAgrupadoCategoria($idEmpresa, $filtros),
                    'BODEGA'    => $this->repository->getValorizacionAgrupadoBodega($idEmpresa, $filtros),
                    'MARCA'     => $this->repository->getValorizacionAgrupadoMarca($idEmpresa, $filtros),
                    default     => $this->repository->getValorizacionAgrupadoProducto($idEmpresa, $filtros),
                };
                [$columnas, $horizontal] = $this->columnasArchivo(self::vistaValorizacion($modo), $medio);
                [$headers, $data] = self::exportPorColumnas($rows, $columnas, $medio, static fn(array $r, string $k) => match ($k) {
                    'codigo'            => (string) ($r['codigo_grupo'] ?? ''),
                    'producto', 'grupo' => (string) $r['nombre_grupo'],
                    'productos'         => (int) $r['cantidad_productos'],
                    'stock'             => (float) $r['stock_actual'],
                    'costo_promedio'    => (float) $r['costo_promedio'],
                    'valor'             => (float) $r['valor_total'],
                    default             => '',
                });
                return [$headers, $data, 'Valorización de Inventario', $horizontal, self::anchosPdf($columnas)];

            case 'consignaciones':
                $filtros = $this->getFiltrosConsignaciones();
                $modo = $filtros['agrupar_por'];
                $rows = match ($modo) {
                    'CLIENTE'  => $this->repository->getConsignacionesAgrupadoCliente($idEmpresa, $filtros),
                    'PRODUCTO' => $this->repository->getConsignacionesAgrupadoProducto($idEmpresa, $filtros),
                    default    => $this->repository->getConsignacionesDetalle($idEmpresa, $filtros),
                };
                // Columnas del archivo según «Personalizar» (el Excel y el PDF se eligen aparte).
                $cols = $this->columnasConsignaciones($modo);
                $columnas = $medio === 'pdf' ? $cols['pdf'] : $cols['excel'];
                if (!$columnas) {
                    // Todo oculto (no debería pasar: cliente/producto son fijas): no dejar un archivo vacío.
                    $columnas = $medio === 'pdf' ? $cols['excel'] : $cols['pdf'];
                }
                [$headers, $data] = $this->filasExportConsignaciones($idEmpresa, $rows, $modo, $columnas, $medio);
                // 5.º: anchos (%) del PDF repartidos entre las columnas visibles, en su orden.
                $anchos = array_values(\App\Helpers\ColumnasReporte::anchosPdf(array_map(static fn(array $c): float => $c['ancho'], $columnas)));
                return [$headers, $data, 'Consignaciones en Poder de Clientes', $cols['horizontal'], $anchos];

            default: // existencias
                $filtros  = $this->getFiltrosExistencias();
                $desglose = $filtros['desglose'];
                $topeExport = ReporteInventarioRepository::LIMITE_FILAS_EXPORT;
                if ($desglose === self::DESGLOSE_CONSIGNACION) {
                    // Mismo guard que en pantalla: la exportación no puede servir lo que
                    // la pestaña no dejaría ver (ver generarExistencias()).
                    $this->requirePestana('consignaciones');
                    $modo = $desglose;
                    $rows = $this->repository->getConsignacionesDetalle(
                        $idEmpresa,
                        self::filtrosConsignacionDesdeExistencias($filtros),
                        (string) ($filtros['consignado'] ?? ''),
                        $topeExport
                    );
                } elseif ($desglose !== 'GENERAL') {
                    $modo = $desglose;
                    $rows = $this->repository->getExistenciasPorDesglose($idEmpresa, $filtros, $desglose, $topeExport);
                } else {
                    $modo = $filtros['agrupar_por'];
                    $rows = match ($modo) {
                        'PRODUCTO'  => $this->repository->getExistenciasAgrupadoProducto($idEmpresa, $filtros),
                        'CATEGORIA' => $this->repository->getExistenciasAgrupadoCategoria($idEmpresa, $filtros),
                        'BODEGA'    => $this->repository->getExistenciasAgrupadoBodega($idEmpresa, $filtros),
                        default     => $this->repository->getExistenciasDetalle($idEmpresa, $filtros, $topeExport),
                    };
                }
                // Columnas según «Personalizar» (vista del desglose / agrupación).
                [$columnas, $horizontal] = $this->columnasArchivo(self::vistaExistencias($modo), $medio);
                if ($modo === self::DESGLOSE_CONSIGNACION) {
                    $valor = static fn(array $r, string $k) => match ($k) {
                        'fecha'       => date('d-m-Y', strtotime((string) $r['fecha_emision'])),
                        'secuencial'  => $r['secuencial'] ?? '',
                        'cliente'     => $r['cliente_nombre'] ?? '',
                        'asesor'      => $r['vendedor_nombre'] ?? '',
                        'codigo'      => $r['producto_codigo'] ?? '',
                        'producto'    => $r['producto_nombre'] ?? '',
                        'lote'        => $r['numero_lote'] ?? '-',
                        'nup'         => $r['nup'] ?? '-',
                        'responsable' => $r['responsable_traslado_nombre'] ?? '',
                        'bodega'      => $r['bodega_nombre'] ?? '',
                        'consignado'  => (float) $r['cantidad_consignada'],
                        'retornado'   => (float) $r['cantidad_retornada'],
                        'facturado'   => (float) $r['cantidad_facturada'],
                        'cambiado'    => (float) ($r['cantidad_cambiada'] ?? 0),
                        'saldo'       => (float) $r['saldo'],
                        default       => '',
                    };
                } elseif ($modo === 'NINGUNO' || in_array($modo, self::DESGLOSES_EXISTENCIAS, true)) {
                    // Detallado y desgloses: la fila es un producto×bodega (×lote/caducidad).
                    $valor = static fn(array $r, string $k) => match ($k) {
                        'codigo'      => $r['producto_codigo'] ?? '',
                        'producto'    => $r['producto_nombre'] ?? '',
                        'categoria'   => $r['categoria_nombre'] ?? '',
                        'bodega'      => $r['bodega_nombre'] ?? '',
                        'lote'        => $r['lote'] ?? '',
                        'nup'         => $r['nup'] ?? '',
                        'caducidad'   => !empty($r['fecha_caducidad']) ? date('d-m-Y', strtotime((string) $r['fecha_caducidad'])) : '',
                        'consignado'  => (float) $r['consignado'],
                        'stock'       => (float) $r['stock_actual'],
                        'stock_total' => (float) $r['stock_total'],
                        'minimo'      => (float) ($r['stock_minimo'] ?? 0),
                        'maximo'      => (float) ($r['stock_maximo'] ?? 0),
                        'costo'       => (float) $r['costo_unitario'],
                        'valor'       => (float) $r['valor_total'],
                        'estado'      => $r['estado_stock'] ?? '',
                        default       => '',
                    };
                } else {
                    $valor = static fn(array $r, string $k) => match ($k) {
                        'codigo'            => (string) ($r['codigo_grupo'] ?? ''),
                        'producto', 'grupo' => (string) $r['nombre_grupo'],
                        'productos'         => (int) $r['cantidad_productos'],
                        'consignado'        => (float) $r['consignado'],
                        'stock'             => (float) $r['stock_actual'],
                        'stock_total'       => (float) $r['stock_total'],
                        'minimo'            => (float) ($r['stock_minimo'] ?? 0),
                        'costo'             => (float) $r['costo_unitario'],
                        'valor'             => (float) $r['valor_total'],
                        default             => '',
                    };
                }
                [$headers, $data] = self::exportPorColumnas($rows, $columnas, $medio, $valor);
                return [$headers, self::recortarExport($data, count($headers)), 'Existencias de Inventario', $horizontal, self::anchosPdf($columnas)];
        }
    }
}
