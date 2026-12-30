<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\CambioProductoCvRepository;
use App\repositories\modulos\ConsignacionFacturaRepository;
use App\repositories\modulos\ConsignacionVentaRepository;
use App\repositories\modulos\InventarioRepository;
use App\repositories\modulos\FacturaVentaRepository;
use App\Rules\modulos\ConsignacionFacturaRules;
use App\Rules\modulos\FacturaVentaRules;
use App\Services\LogSistemaService;
use App\Services\SecuencialService;
use App\Helpers\IvaSubtotal;
use App\core\Database;
use Exception;

/**
 * Documento "Facturación de Consignaciones en Ventas".
 *
 * Documento con estructura de factura (fecha, serie, secuencial propios, cliente
 * a facturar, vendedor) cuyas líneas provienen de una o varias consignaciones
 * ENTREGADAS. Flujo de DOS PASOS:
 *   1. crear()/actualizar(): guarda el documento como 'borrador' (editable). No
 *      toca inventario ni crea factura.
 *   2. generarFactura(): desde un borrador, REINGRESA la mercadería al inventario
 *      (entrada espejo + asiento inverso Inventario/Mercadería en Consignación) y
 *      crea la Factura de Venta NORMAL, facturada al cliente del documento.
 *      El documento queda 'facturada' y ligado a la factura.
 *
 * Al anular/eliminar la factura, reversarPorFactura() deshace el reingreso, libera
 * el saldo y deja el documento 'anulada'.
 */
class ConsignacionFacturaService
{
    use \App\Traits\PeriodoContableTrait;

    private ConsignacionFacturaRepository $repository;
    private ConsignacionVentaRepository $consignacionRepo;
    private ConsignacionFacturaRules $rules;
    private LogSistemaService $logService;
    private InventarioRepository $inventarioRepo;
    private ?InventarioService $inventarioService = null;

    private const REF_TIPO = 'FACTURACION_CV';

    /** Tipo de documento en `empresa_secuencial` (SecuencialRepository::DOCUMENT_MAP). */
    private const TIPO_SECUENCIAL = 'Facturacion consignaciones ventas';

    /** Número (serie-secuencial) que el servidor asignó en el último crear(); lo muestra el controlador. */
    private ?string $ultimoNumeroGenerado = null;

    public function __construct(
        ConsignacionFacturaRepository $repository,
        ConsignacionFacturaRules $rules,
        LogSistemaService $logService
    ) {
        $this->repository       = $repository;
        $this->rules            = $rules;
        $this->logService       = $logService;
        $this->consignacionRepo = new ConsignacionVentaRepository();
        $this->inventarioRepo   = new InventarioRepository();
    }

    private function getInventarioService(): InventarioService
    {
        if ($this->inventarioService === null) {
            $this->inventarioService = new InventarioService($this->inventarioRepo, $this->logService);
        }
        return $this->inventarioService;
    }

    // ─── Lecturas ─────────────────────────────────────────────────────────────

    public function getListado(int $idEmpresa, string $buscar, int $page, int $perPage, string $ordenCol, string $ordenDir, ?int $idUsuarioFiltro): array
    {
        return $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro);
    }

    /** Búsqueda libre dentro de los documentos (líneas e información adicional): pestaña Detalles del buscador. */
    public function buscarEnDetalles(int $idEmpresa, string $q, ?int $idUsuarioFiltro = null, int $limit = 50): array
    {
        return $this->repository->buscarEnDetalles($idEmpresa, $q, $idUsuarioFiltro, $limit);
    }

    /** Listas de los selects del modal de filtros: solo los valores que la empresa ya usó. */
    public function getOpcionesFiltros(int $idEmpresa): array
    {
        return [
            'vendedores' => $this->repository->getVendedoresUsados($idEmpresa),
            'usuarios'   => $this->repository->getUsuariosUsados($idEmpresa),
        ];
    }

    public function buscarConsignacionesFacturables(int $idEmpresa, string $q): array
    {
        return $this->repository->buscarConsignacionesFacturables($idEmpresa, $q);
    }

    public function getLineasFacturables(int $idEmpresa, int $idConsignacion): array
    {
        $lineas = $this->repository->getLineasFacturables($idEmpresa, $idConsignacion);
        $repoProd = new \App\repositories\modulos\ProductoRepository();
        foreach ($lineas as &$l) {
            $l['precios_lista'] = $repoProd->getPrecios((int) $l['id_producto'], $idEmpresa);
            // IVA actual del producto (misma fuente que al facturar) para que el ítem muestre
            // el porcentaje que realmente se aplicará.
            $tar = $this->repository->getTarifaIvaProducto((int) $l['id_producto']);
            if ($tar) {
                $l['porcentaje_impuesto'] = (float) $tar['porcentaje_iva'];
            }
        }
        unset($l);
        return $lineas;
    }

    /**
     * Productos del catálogo (bienes y servicios, solo activos) para un ítem adicional:
     * nombre, código, precio base, precios de lista, IVA y —con bodega— su stock.
     */
    /**
     * Lotes con saldo (lote, caducidad, stock) de un producto en una bodega y su stock total,
     * para elegir el lote / caducidad de un ítem adicional cuando el establecimiento los exige.
     */
    public function lotesItemExtra(int $idEmpresa, int $idProducto, int $idBodega): array
    {
        if (!$this->repository->getProductoParaItem($idProducto, $idEmpresa) || !$this->repository->bodegaDeEmpresa($idBodega, $idEmpresa)) {
            return ['data' => [], 'stock_total' => 0];
        }
        return [
            'data'        => $this->inventarioRepo->getLotesDisponibles($idProducto, $idBodega, $idEmpresa),
            'stock_total' => $this->inventarioRepo->getStockActual($idProducto, $idBodega, $idEmpresa),
        ];
    }

    public function buscarProductosItemExtra(int $idEmpresa, string $q, int $idBodega): array
    {
        $repoProd = new \App\repositories\modulos\ProductoRepository();
        $rows     = $repoProd->getListado($idEmpresa, $q, 1, 15, 'nombre', 'ASC', null, null, true)['rows'] ?? [];
        $ids      = array_column($rows, 'id');
        $precios  = $repoProd->getPreciosPorProductos($ids, $idEmpresa);

        $out = [];
        foreach ($rows as $p) {
            $esBien = \App\Helpers\Booleano::es($p['inventariable'] ?? false) && (($p['tipo_produccion'] ?? '01') !== '02');
            $stock  = null;
            if ($esBien && $idBodega > 0) {
                $stock = $this->inventarioRepo->getStockActual((int) $p['id'], $idBodega, $idEmpresa);
            }
            $out[] = [
                'id'                  => (int) $p['id'],
                'codigo'              => $p['codigo'] ?? '',
                'codigo_barras'       => $p['codigo_barras'] ?? '',
                'nombre'              => $p['nombre'] ?? '',
                'precio_base'         => (float) ($p['precio_base'] ?? 0),
                'precios_lista'       => $precios[(int) $p['id']] ?? [],
                'porcentaje_impuesto' => (float) ($p['porcentaje_iva_final'] ?? 0),
                'id_impuesto'         => (int) ($p['tarifa_iva'] ?? 0),
                'es_bien'             => $esBien,
                'stock'               => $stock,
            ];
        }
        return $out;
    }

    public function getDetalleCompleto(int $id, int $idEmpresa): ?array
    {
        $cab = $this->repository->find($id, $idEmpresa);
        if (!$cab) return null;
        $cab['detalles'] = $this->repository->getDetalles($id, $idEmpresa);
        $cab['items_extra'] = $this->repository->getItemsExtra($id, $idEmpresa);
        $cab['info_adicional'] = $this->decodeInfoAdicional($cab['info_adicional'] ?? null);
        $cab['pagos_sri'] = $this->decodePagos($cab['pagos_sri'] ?? null);
        return $cab;
    }

    /** Normaliza los pagos SRI [{forma_pago, valor}] (solo filas con forma). */
    private function limpiarPagos($pagos): array
    {
        if (is_string($pagos)) { $pagos = json_decode($pagos, true); }
        if (!is_array($pagos)) return [];
        $out = [];
        foreach ($pagos as $p) {
            $forma = trim((string) ($p['forma_pago'] ?? ''));
            if ($forma === '') continue;
            $out[] = ['forma_pago' => $forma, 'valor' => round((float) ($p['valor'] ?? 0), 2)];
        }
        return $out;
    }

    private function decodePagos($raw): array
    {
        if (is_array($raw)) return $raw;
        if (!is_string($raw) || $raw === '') return [];
        $dec = json_decode($raw, true);
        return is_array($dec) ? $dec : [];
    }

    private function normalizarPlazoUnidad($u): string
    {
        $u = (string) $u;
        return in_array($u, ['dias', 'meses', 'anios'], true) ? $u : 'dias';
    }

    /** Normaliza info adicional [{nombre, valor}] a JSON para persistir. */
    private function encodeInfoAdicional($info): ?string
    {
        if (!is_array($info)) return null;
        $limpio = [];
        foreach ($info as $ia) {
            $nombre = trim((string) ($ia['nombre'] ?? $ia['concepto'] ?? ''));
            $valor  = trim((string) ($ia['valor'] ?? $ia['detalle'] ?? ''));
            if ($nombre !== '' && $valor !== '') {
                $limpio[] = ['nombre' => $nombre, 'valor' => $valor];
            }
        }
        return $limpio ? json_encode($limpio) : null;
    }

    /** Decodifica el JSON de info adicional a array [{nombre, valor}]. */
    private function decodeInfoAdicional($raw): array
    {
        if (is_array($raw)) return $raw;
        if (!is_string($raw) || $raw === '') return [];
        $dec = json_decode($raw, true);
        return is_array($dec) ? $dec : [];
    }

    /**
     * Completa la información adicional de la factura con los datos que el
     * documento ya tiene en su cabecera: —cuando el establecimiento los
     * muestra— el Vendedor y el Cajero.
     *
     * Por qué aquí: las filas fijas de Vendedor/Cajero las escribe el JavaScript
     * del modal de Factura de Venta, pantalla que este flujo no abre: la factura
     * se crea entera en el servidor, así que se arman aquí.
     *
     * Las Observaciones de la cabecera NO se copian: la fila "Observaciones" de
     * la información adicional es una fila libre que el usuario escribe en la
     * pestaña Info. Adicional del documento (concepto prellenado, detalle a
     * mano) y llega aquí ya dentro de `$info`. El campo Observaciones del
     * documento pasa a `ventas_cabecera.observaciones` por su propio camino.
     *
     * Reglas:
     * - No duplica: si el documento ya trae una fila con ese concepto (la
     *   escribió el usuario o viene de un documento anterior), manda la suya.
     * - Respeta los interruptores del establecimiento (`mostrar_vendedor_factura`
     *   / `mostrar_cajero_factura`). Clave ausente = se agrega, porque no hay
     *   configuración que lo prohíba (mismo criterio que
     *   FacturaVentaPdfService::conCamposDeCabecera()).
     * - El Cajero es quien GENERA la factura ($idUsuario), no quien creó el
     *   borrador: es el mismo usuario que queda en `ventas_cabecera.id_usuario`.
     */
    private function conCamposDeCabecera(array $info, array $doc, int $idUsuario, array $empresaConfig): array
    {
        // Por referencia: cada campo que se agrega abajo queda visible para el
        // siguiente chequeo (sin esto el closure evaluaría siempre la copia inicial).
        $yaEsta = static function (string $nombre) use (&$info): bool {
            foreach ($info as $ia) {
                if (strcasecmp(trim((string) ($ia['nombre'] ?? $ia['concepto'] ?? '')), $nombre) === 0) {
                    return true;
                }
            }
            return false;
        };
        $activo = static function (string $flag) use ($empresaConfig): bool {
            if (!array_key_exists($flag, $empresaConfig)) return true;
            $v = $empresaConfig[$flag];
            return $v === true || in_array((string) $v, ['t', 'true', '1'], true);
        };

        $vendedor = trim((string) ($doc['vendedor_nombre'] ?? ''));
        if ($vendedor !== '' && $activo('mostrar_vendedor_factura') && !$yaEsta('Vendedor')) {
            $info[] = ['nombre' => 'Vendedor', 'valor' => $vendedor];
        }

        if ($activo('mostrar_cajero_factura') && !$yaEsta('Cajero')) {
            $usuario = (new \App\models\Usuario())->getBasicoPorId($idUsuario);
            $cajero  = trim((string) ($usuario['nombre'] ?? ''));
            if ($cajero !== '') {
                $info[] = ['nombre' => 'Cajero', 'valor' => $cajero];
            }
        }

        return $info;
    }

    public function getPorId(int $id, int $idEmpresa): ?array
    {
        return $this->repository->find($id, $idEmpresa);
    }

    /** Asiento de reingreso sugerido (Debe Inventario / Haber Mercadería en Consignación, a costo). */
    public function obtenerAsientoReingresoSugerido(int $idEmpresa, int $idDoc): array
    {
        return (new AsientoBuilderService())->generarAsientoReingresoFacturacion($idEmpresa, $idDoc);
    }

    /** Cantidad facturada por línea de consignación (para el modal de consignación). */
    public function getFacturadoPorLinea(int $idConsignacion, int $idEmpresa): array
    {
        return $this->repository->getFacturadoPorConsignacion($idConsignacion, $idEmpresa);
    }

    public function getFacturasDeConsignacion(int $idEmpresa, int $idConsignacion): array
    {
        return $this->repository->getFacturasDeConsignacion($idConsignacion, $idEmpresa);
    }

    // ─── Paso 1: guardar el documento (borrador) ──────────────────────────────

    /** Número (serie-secuencial) que el servidor asignó en el último crear(). */
    public function getUltimoNumeroGenerado(): ?string
    {
        return $this->ultimoNumeroGenerado;
    }

    /**
     * Reserva el número del documento: serie y secuencial los decide el SERVIDOR.
     *
     * DEBE llamarse con la transacción del llamador YA ABIERTA y mantenerla hasta el INSERT de
     * la cabecera (CLAUDE.md §8): `obtenerSiguienteSecuencial()` toma por dentro un
     * `pg_advisory_xact_lock` por (punto, tipo de documento) que solo se libera en el
     * COMMIT/ROLLBACK — es ese candado el que pone en fila a dos usuarios guardando a la vez.
     *
     * Antes se insertaba el secuencial TAL CUAL llegaba del POST: ese número lo calcula el
     * modal al abrirse, sin transacción ni candado, así que dos modales abiertos a la vez
     * guardaban el mismo. La serie se deriva del punto validado contra la empresa.
     */
    private function reservarNumero(int $idEmpresa, array $data): array
    {
        $idPunto = (int) ($data['id_punto_emision'] ?? 0);
        if ($idPunto <= 0) {
            throw new Exception('Debe seleccionar la serie (punto de emisión) del documento.');
        }

        $secRepo = new \App\repositories\SecuencialRepository();
        $punto   = $secRepo->getPuntoEmisionSerie($idPunto, $idEmpresa);
        if (!$punto) {
            throw new Exception('La serie seleccionada no pertenece a esta empresa.');
        }
        if (empty($secRepo->getConfigSecuencial($idPunto, self::TIPO_SECUENCIAL)['id'])) {
            throw new Exception('No hay secuencial configurado para "' . self::TIPO_SECUENCIAL . '" en el punto de emisión del documento.');
        }

        $res        = (new \App\Services\SecuencialService())->obtenerSiguienteSecuencial($idPunto, self::TIPO_SECUENCIAL, $data['fecha_emision'] ?? null);
        $secuencial = (string) ($res['formateado'] ?? str_pad((string) ($res['secuencial'] ?? 1), 9, '0', STR_PAD_LEFT));

        $tipoAmbiente = (string) ($data['empresa_config']['tipo_ambiente'] ?? '1');

        // Pre-check para dar un mensaje entendible en vez del error crudo del índice único.
        if ($this->repository->existeSecuencial($idEmpresa, $idPunto, $secuencial, $tipoAmbiente)) {
            throw new Exception(\App\Services\SecuencialService::mensajeRepetido($idPunto, $idEmpresa, self::TIPO_SECUENCIAL, $secuencial, $data['fecha_emision'] ?? null));
        }

        return [
            'id_punto_emision' => $idPunto,
            'establecimiento'  => (string) $punto['establecimiento'],
            'punto_emision'    => (string) $punto['punto'],
            'serie'            => $punto['establecimiento'] . '-' . $punto['punto'],
            'secuencial'       => $secuencial,
            'tipo_ambiente'    => $tipoAmbiente,
        ];
    }

    /**
     * Inserta la cabecera traduciendo el choque del índice único
     * (uq_consignaciones_facturas_secuencial_activo) a un mensaje entendible. Es la última
     * línea de defensa si dos peticiones llegaran a sortear el candado del secuencial.
     */
    private function crearCabecera(array $cabecera, array $numero): int
    {
        try {
            return $this->repository->create($cabecera);
        } catch (\PDOException $e) {
            if (($e->errorInfo[0] ?? '') === '23505') {
                throw new Exception(\App\Services\SecuencialService::mensajeRepetido((int) $numero['id_punto_emision'], (int) ($cabecera['id_empresa'] ?? 0), self::TIPO_SECUENCIAL, $numero['serie'] . '-' . $numero['secuencial'], $cabecera['fecha_emision'] ?? null));
            }
            throw $e;
        }
    }

    public function crear(array $data): int
    {
        $this->rules->validarDocumento($data);

        $this->validarPeriodoContable(
            $data['fecha_emision'] ?? null,
            (int) ($data['id_empresa'] ?? 0),
            'No se puede registrar el documento porque el período contable de esa fecha está cerrado.'
        );

        $idEmpresa = (int) $data['id_empresa'];
        $idUsuario = (int) $data['id_usuario'];

        $db = Database::getConnection();
        // managed=false cuando ya hay una transacción abierta por el llamador (p. ej.
        // duplicar(), que necesita mantener el lock del secuencial hasta este INSERT):
        // evita el error de PDO al anidar beginTransaction() (CLAUDE.md §8).
        $managed = !$db->inTransaction();
        try {
            if ($managed) $db->beginTransaction();

            // Número del documento: lo decide el SERVIDOR, dentro de esta transacción (la propia
            // o la que abrió el llamador, p. ej. duplicar()). Lo que manda el navegador es solo
            // la vista previa que se cargó al abrir el modal.
            $numero = $this->reservarNumero($idEmpresa, $data);

            [$detalles, $extras, $tot] = $this->calcularDocumento($data, $idEmpresa, IvaSubtotal::modoPunto((int) ($data['id_punto_emision'] ?? 0), $idEmpresa, $data['empresa_config'] ?? null));

            $idDoc = $this->crearCabecera([
                'id_empresa'       => $idEmpresa,
                'fecha_emision'    => $data['fecha_emision'],
                'serie'            => $numero['serie'],
                'secuencial'       => $numero['secuencial'],
                'id_punto_emision' => $numero['id_punto_emision'],
                'establecimiento'  => $numero['establecimiento'],
                'punto_emision'    => $numero['punto_emision'],
                'tipo_ambiente'    => $numero['tipo_ambiente'],
                'id_cliente'       => (int) $data['id_cliente'],
                'id_vendedor'      => empty($data['id_vendedor']) ? null : (int) $data['id_vendedor'],
                'dias_credito'     => (int) ($data['dias_credito'] ?? 0),
                'plazo_unidad'     => $this->normalizarPlazoUnidad($data['plazo_unidad'] ?? 'dias'),
                'forma_pago_sri'   => ($p = $this->limpiarPagos($data['pagos_sri'] ?? [])) ? ($p[0]['forma_pago'] ?? null) : (!empty($data['forma_pago_sri']) ? (string) $data['forma_pago_sri'] : null),
                'pagos_sri'        => $p ? json_encode($p) : null,
                'observaciones'    => $data['observaciones'] ?? null,
                'info_adicional'   => $this->encodeInfoAdicional($data['info_adicional'] ?? []),
                'estado'           => 'borrador',
                'subtotal'         => $tot['subtotal'],
                'impuesto'         => $tot['impuesto'],
                'total'            => $tot['total'],
                'created_by'       => $idUsuario,
                'updated_by'       => $idUsuario,
            ], $numero);

            $this->ultimoNumeroGenerado = $numero['serie'] . '-' . $numero['secuencial'];

            foreach ($detalles as $d) {
                $d['id_consignacion_factura'] = $idDoc;
                $d['id_empresa'] = $idEmpresa;
                $this->repository->insertDetalle($d);
            }
            $this->insertarItemsExtra($extras, $idDoc, $idEmpresa, $idUsuario);

            $this->logService->registrar($idUsuario, $idEmpresa, 'CREAR_FACTURACION_CV', 'consignaciones_facturas', $idDoc, null, ['total' => $tot['total'], 'items_adicionales' => count($extras)]);
            if ($managed) $db->commit();
            return $idDoc;
        } catch (\Throwable $e) {
            if ($managed && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    public function actualizar(int $id, int $idEmpresa, array $data): void
    {
        $this->rules->validarDocumento($data);
        $idUsuario = (int) $data['id_usuario'];

        $doc = $this->repository->find($id, $idEmpresa);
        if (!$doc) throw new Exception('Documento no encontrado.');
        if (($doc['estado'] ?? '') !== 'borrador') {
            throw new Exception('Solo se pueden editar documentos en estado Borrador.');
        }

        $this->validarPeriodoContableAlModificar(
            $doc['fecha_emision'] ?? null,
            $data['fecha_emision'] ?? null,
            $idEmpresa,
            'el documento'
        );

        $db = Database::getConnection();
        try {
            $db->beginTransaction();

            $idPuntoDoc = (int) ($data['id_punto_emision'] ?? $doc['id_punto_emision'] ?? 0);
            [$detalles, $extras, $tot] = $this->calcularDocumento($data, $idEmpresa, IvaSubtotal::modoPunto($idPuntoDoc, $idEmpresa, $data['empresa_config'] ?? null), $idPuntoDoc);

            $this->repository->deleteDetalles($id, $idEmpresa);
            foreach ($detalles as $d) {
                $d['id_consignacion_factura'] = $id;
                $d['id_empresa'] = $idEmpresa;
                $this->repository->insertDetalle($d);
            }
            $this->repository->deleteItemsExtra($id, $idEmpresa, $idUsuario);
            $this->insertarItemsExtra($extras, $id, $idEmpresa, $idUsuario);

            $this->repository->update($id, $idEmpresa, [
                'fecha_emision' => $data['fecha_emision'],
                'id_cliente'    => (int) $data['id_cliente'],
                'id_vendedor'   => empty($data['id_vendedor']) ? null : (int) $data['id_vendedor'],
                'dias_credito'  => (int) ($data['dias_credito'] ?? 0),
                'plazo_unidad'  => $this->normalizarPlazoUnidad($data['plazo_unidad'] ?? 'dias'),
                'forma_pago_sri'=> ($p = $this->limpiarPagos($data['pagos_sri'] ?? [])) ? ($p[0]['forma_pago'] ?? null) : (!empty($data['forma_pago_sri']) ? (string) $data['forma_pago_sri'] : null),
                'pagos_sri'     => $p ? json_encode($p) : null,
                'observaciones' => $data['observaciones'] ?? null,
                'info_adicional'=> $this->encodeInfoAdicional($data['info_adicional'] ?? []),
                'subtotal'      => $tot['subtotal'],
                'impuesto'      => $tot['impuesto'],
                'total'         => $tot['total'],
                'updated_by'    => $idUsuario,
                'updated_at'    => date('Y-m-d H:i:s'),
            ]);

            $this->logService->registrar($idUsuario, $idEmpresa, 'ACTUALIZAR_FACTURACION_CV', 'consignaciones_facturas', $id, $doc, ['total' => $tot['total'], 'items_adicionales' => count($extras)]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    public function eliminar(int $id, int $idEmpresa, int $idUsuario): void
    {
        $doc = $this->repository->find($id, $idEmpresa);
        if (!$doc) throw new Exception('Documento no encontrado.');
        if (!empty($doc['id_cambio_producto'])) {
            throw new Exception('Este registro lo generó un cambio de productos: se anula desde ese cambio.');
        }
        if (($doc['estado'] ?? '') === 'facturada') {
            throw new Exception('No se puede eliminar: el documento ya tiene una factura. Anule primero la factura.');
        }

        $this->validarPeriodoContable(
            $doc['fecha_emision'] ?? null,
            $idEmpresa,
            'No se puede eliminar el documento porque su período contable está cerrado.'
        );

        $db = Database::getConnection();
        try {
            $db->beginTransaction();
            $this->repository->eliminar($id, $idEmpresa, $idUsuario);
            $this->logService->registrar($idUsuario, $idEmpresa, 'ELIMINAR_FACTURACION_CV', 'consignaciones_facturas', $id, $doc, null);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Crea un nuevo documento en 'borrador' copiando la cabecera y las líneas de un
     * documento existente (típicamente uno 'anulada'), re-validando el saldo actual de
     * cada línea: la cantidad se capea al saldo facturable vigente (y el descuento se
     * escala proporcionalmente); las líneas sin saldo se omiten. Devuelve el id del
     * nuevo borrador para abrirlo y, si se desea, generar una nueva factura.
     */
    public function duplicar(int $idDoc, int $idEmpresa, int $idUsuario, array $empresaConfig): int
    {
        $src = $this->repository->find($idDoc, $idEmpresa);
        if (!$src) throw new Exception('Documento no encontrado.');
        if (!empty($src['id_cambio_producto'])) {
            throw new Exception('Este registro lo generó un cambio de productos: no se puede duplicar.');
        }

        $idPunto = (int) ($src['id_punto_emision'] ?? 0);
        if ($idPunto <= 0) {
            throw new Exception('El documento de origen no tiene punto de emisión; no se puede duplicar.');
        }

        // La transacción se abre ANTES de llamar a crear(), que es quien reserva el número
        // nuevo, y se mantiene hasta su INSERT: el lock de obtenerSiguienteSecuencial() se
        // libera solo al COMMIT/ROLLBACK (CLAUDE.md §8).
        $db = Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) {
            $db->beginTransaction();
        }

        try {
        // Copiar líneas capando cada cantidad al saldo facturable actual.
        $detsSrc  = $this->repository->getDetalles($idDoc, $idEmpresa);
        $detalles = [];
        foreach ($detsSrc as $d) {
            $idConsDet = (int) ($d['id_consignacion_detalle'] ?? 0);
            $srcCant   = (float) ($d['cantidad'] ?? 0);
            if ($idConsDet <= 0 || $srcCant <= 0) continue;

            $saldo = (float) $this->repository->getSaldoFacturableLinea($idConsDet, $idEmpresa, null);
            if ($saldo <= 1e-9) continue;

            $cant = min($srcCant, $saldo);
            $desc = max(0.0, (float) ($d['descuento'] ?? 0));
            if ($cant < $srcCant) $desc = round($desc * ($cant / $srcCant), 2); // escala el descuento al capear

            $detalles[] = [
                'id_consignacion_detalle' => $idConsDet,
                'cantidad'                => $cant,
                'precio_unitario'         => (float) ($d['precio_unitario'] ?? 0),
                'descuento'               => $desc,
            ];
        }
        if (empty($detalles)) {
            throw new Exception('Las consignaciones del documento ya no tienen saldo facturable; no hay nada que duplicar.');
        }

        $data = [
            'id_empresa'       => $idEmpresa,
            'id_usuario'       => $idUsuario,
            'empresa_config'   => $empresaConfig,
            'fecha_emision'    => date('Y-m-d'),
            // serie/secuencial/establecimiento/punto los resuelve crear() a partir del punto
            // de emisión; aquí solo se indica en qué serie debe nacer la copia.
            'id_punto_emision' => $idPunto,
            'id_cliente'       => (int) ($src['id_cliente'] ?? 0),
            'id_vendedor'      => $src['id_vendedor'] ?? null,
            'dias_credito'     => (int) ($src['dias_credito'] ?? 0),
            'plazo_unidad'     => $src['plazo_unidad'] ?? 'dias',
            'pagos_sri'        => $this->decodePagos($src['pagos_sri'] ?? null),
            'observaciones'    => $src['observaciones'] ?? null,
            'info_adicional'   => $this->decodeInfoAdicional($src['info_adicional'] ?? null),
            'detalles'         => $detalles,
            // Ítems adicionales: se copian tal cual (no tienen saldo que capear).
            'items_extra'      => array_map(static fn(array $x) => [
                'id_producto'     => (int) $x['id_producto'],
                'id_bodega'       => $x['id_bodega'] ?? null,
                'cantidad'        => (float) $x['cantidad'],
                'precio_unitario' => (float) $x['precio_unitario'],
                'descuento'       => (float) ($x['descuento'] ?? 0),
                'id_impuesto'     => $x['id_impuesto'] ?? null,
                'lote'            => $x['lote'] ?? null,
                'fecha_caducidad' => $x['fecha_caducidad'] ?? null,
                'nup'             => $x['nup'] ?? null,
            ], $this->repository->getItemsExtra($idDoc, $idEmpresa)),
        ];

        $newId = $this->crear($data);
        $this->logService->registrar($idUsuario, $idEmpresa, 'DUPLICAR_FACTURACION_CV', 'consignaciones_facturas', $newId, ['origen' => $idDoc], null);

        if ($managedTransaction) {
            $db->commit();
        }

        return $newId;
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Arma el documento completo: líneas de consignación + ítems adicionales, con el IVA
     * calculado sobre TODAS juntas (en modo "al subtotal" una tarifa suma las bases de las dos
     * clases de línea, igual que en la factura de venta que se generará).
     *
     * @return array{0: array, 1: array, 2: array} [detalles, itemsExtra, totales]
     */
    private function calcularDocumento(array $data, int $idEmpresa, string $modoIva, ?int $idPunto = null): array
    {
        // Configuración de facturación del establecimiento de la SERIE del documento (no la del
        // primer establecimiento): la misma que aplicará la factura de venta que se genere.
        $cfg = $this->configFacturacion((int) ($idPunto ?? $data['id_punto_emision'] ?? 0), $data['empresa_config'] ?? []);

        $detalles = $this->normalizarDetalles($data['detalles'] ?? [], $idEmpresa, null);
        $extras   = $this->normalizarItemsExtra(
            $data['items_extra'] ?? [],
            $idEmpresa,
            (int) ($data['id_usuario'] ?? 0),
            isset($data['nivel_usuario']) ? (int) $data['nivel_usuario'] : null,
            $cfg
        );
        [$detalles, $extras, $tot] = $this->aplicarModoIvaConExtras($detalles, $extras, $modoIva);

        // Mismas reglas que revisa la factura al emitirse, adelantadas al guardar para no
        // descubrirlas recién en «Generar factura».
        $this->validarConsumidorFinal((int) ($data['id_cliente'] ?? 0), $idEmpresa, (float) $tot['total'], $cfg);
        $this->validarStockItemsExtra($extras, $cfg, $idEmpresa);

        return [$detalles, $extras, $tot];
    }

    /**
     * Configuración de facturación (empresa_establecimiento) del establecimiento del punto de
     * emisión. Si el punto no se resuelve, la de respaldo (la de la empresa que arma el controlador).
     */
    private function configFacturacion(int $idPunto, array $respaldo = []): array
    {
        $idEst = $idPunto > 0 ? (int) ($this->repository->getEstablecimientoPorPunto($idPunto) ?? 0) : 0;
        if ($idEst > 0) {
            $cfg = (new \App\repositories\modulos\EmpresaRepository())->getEstablecimientoConfig($idEst);
            if ($cfg) return $cfg;
        }
        return $respaldo;
    }

    /** Interruptor de la configuración de facturación ('true'/'false' en texto); ausente o vacío = $porDefecto. */
    private static function cfgActivo(array $cfg, string $clave, bool $porDefecto): bool
    {
        if (!isset($cfg[$clave]) || $cfg[$clave] === '') return $porDefecto;
        return \App\Helpers\Booleano::es($cfg[$clave]);
    }

    /**
     * «Valor límite para consumidor final» del establecimiento (Reglas de Facturación): la
     * factura de venta rechaza a Consumidor Final desde ese total. Misma regla que
     * FacturaVentaRules::validarReglasEstablecimiento().
     */
    private function validarConsumidorFinal(int $idCliente, int $idEmpresa, float $total, array $cfg): void
    {
        if ($idCliente <= 0) return;
        $cli = $this->repository->getTipoIdentificacionCliente($idCliente, $idEmpresa);
        $esCf = !empty($cli['es_consumidor_final']) || (string) ($cli['tipo_id'] ?? '') === '07';
        if (!$esCf) return;
        $limite = (float) ($cfg['valor_limite_consumidor_final'] ?? 50);
        if ($total >= $limite) {
            throw new Exception('Para ventas mayores o iguales a $' . number_format($limite, 2) . ' no se permite el uso de Consumidor Final.');
        }
    }

    /**
     * aplicarModoIva() sobre líneas de consignación + ítems adicionales a la vez, devolviendo
     * cada grupo por separado (mismo orden). @return array{0: array, 1: array, 2: array}
     */
    private function aplicarModoIvaConExtras(array $detalles, array $extras, string $modoIva): array
    {
        $todas = [];
        foreach (array_values($detalles) as $k => $d) $todas['c' . $k] = $d;
        foreach (array_values($extras) as $k => $d)   $todas['x' . $k] = $d;
        [$todas, $tot] = $this->aplicarModoIva($todas, $modoIva);
        $outD = []; $outX = [];
        foreach ($todas as $k => $d) {
            if ($k[0] === 'c') $outD[] = $d; else $outX[] = $d;
        }
        return [$outD, $outX, $tot];
    }

    private function insertarItemsExtra(array $extras, int $idDoc, int $idEmpresa, int $idUsuario): void
    {
        foreach ($extras as $x) {
            $x['id_consignacion_factura'] = $idDoc;
            $x['id_empresa'] = $idEmpresa;
            $x['id_usuario'] = $idUsuario;
            $this->repository->insertItemExtra($x);
        }
    }

    /**
     * Ítems adicionales: productos del catálogo (bienes o servicios) que NO vienen de una
     * consignación. Se leen del catálogo (nombre, IVA) — lo que manda el navegador es solo
     * producto, bodega, cantidad, precio, descuento, IVA elegido, lote, caducidad y NUP, y
     * cada uno se acepta según la configuración de facturación del establecimiento ($cfg). Un bien inventariable exige bodega:
     * la factura generada saca de ahí su stock. Devuelve líneas sin IVA (lo pone aplicarModoIva).
     *
     * $nivel null = no revisar el acceso del usuario a la bodega (p. ej. duplicar, que copia
     * la bodega de un documento ya guardado).
     */
    private function normalizarItemsExtra($items, int $idEmpresa, int $idUsuario, ?int $nivel, array $cfg = []): array
    {
        if (!is_array($items) || !$items) {
            return [];
        }
        // Configuración de facturación del establecimiento de la serie (Empresa → Facturación),
        // la misma que aplica Factura de Venta. Sin valor configurado, el de Factura de Venta.
        $editarPrecio    = self::cfgActivo($cfg, 'editar_precio_factura', true);
        $editarDescuento = self::cfgActivo($cfg, 'editar_descuento_factura', true);
        $editarIva       = self::cfgActivo($cfg, 'editar_iva_factura', true);
        $obliLote        = self::cfgActivo($cfg, 'obligatorio_lotes', false);
        $obliCad         = self::cfgActivo($cfg, 'obligatorio_caducidad', false);
        $obliNup         = self::cfgActivo($cfg, 'obligatorio_nup', false);
        $decCant         = max(0, min(6, (int) ($cfg['decimales_cantidad'] ?? 6)));
        $decPrecio       = max(0, min(6, (int) ($cfg['decimales_precio'] ?? 6)));
        $out = [];
        foreach ($items as $it) {
            $idProducto = (int) ($it['id_producto'] ?? 0);
            if ($idProducto <= 0) continue; // fila agregada sin elegir producto

            if (!$this->repository->itemsExtraDisponible()) {
                throw new Exception('Para agregar ítems adicionales falta aplicar en la base de datos database/2026-12-11_facturacion_cv_items_adicionales.sql.');
            }
            $prod = $this->repository->getProductoParaItem($idProducto, $idEmpresa);
            if (!$prod) {
                throw new Exception("El producto #{$idProducto} del ítem adicional no existe o no pertenece a la empresa.");
            }
            $nombre = (string) $prod['nombre'];

            $cant = round((float) ($it['cantidad'] ?? 0), $decCant);
            if ($cant <= 0) {
                throw new Exception("Indique la cantidad del ítem adicional \"{$nombre}\".");
            }
            $precio = round((float) ($it['precio_unitario'] ?? 0), $decPrecio);
            if ($precio < 0) {
                throw new Exception("El precio del ítem adicional \"{$nombre}\" no puede ser negativo.");
            }
            // «¿Se puede editar el precio en la factura?» = No: solo el precio base del producto
            // o uno de su lista de precios (lo que el buscador ofrece).
            if (!$editarPrecio) {
                $permitidos = $this->repository->getPreciosPermitidos($idProducto, $idEmpresa);
                $ok = false;
                foreach ($permitidos as $pp) {
                    if (abs(round($pp, $decPrecio) - $precio) < 0.00001) { $ok = true; break; }
                }
                if (!$ok) {
                    throw new Exception("El precio del ítem adicional \"{$nombre}\" no se puede modificar (configuración de facturación del establecimiento): use el precio del producto o uno de su lista de precios.");
                }
            }
            $descuento = max(0.0, (float) ($it['descuento'] ?? 0));
            // «¿Se puede editar el descuento?» = No: sin descuento en los ítems adicionales.
            if (!$editarDescuento && $descuento > 0.000001) {
                throw new Exception("El establecimiento no permite aplicar descuentos en la factura (ítem adicional \"{$nombre}\").");
            }
            $bruto = round($precio * $cant, 2);
            if ($descuento > $bruto + 1e-9) {
                throw new Exception("El descuento de \"{$nombre}\" no puede superar el subtotal ({$bruto}).");
            }

            $esBien  = \App\Helpers\Booleano::es($prod['inventariable'] ?? false) && (($prod['tipo_produccion'] ?? '01') !== '02');
            $idBodega = (int) ($it['id_bodega'] ?? 0);
            if ($idBodega > 0) {
                if (!$this->repository->bodegaDeEmpresa($idBodega, $idEmpresa)) {
                    throw new Exception("La bodega del ítem adicional \"{$nombre}\" no pertenece a la empresa.");
                }
                if ($nivel !== null && !$this->getBodegaService()->validarAccesoUsuario($idUsuario, $idBodega, $idEmpresa, $nivel)) {
                    throw new Exception("No tiene acceso a la bodega elegida para el ítem adicional \"{$nombre}\".");
                }
            } elseif ($esBien) {
                throw new Exception("Elija la bodega del ítem adicional \"{$nombre}\": es un producto inventariable y la factura saca de ahí su stock.");
            }

            // Lote / caducidad / NUP obligatorios (solo para bienes inventariables, como en
            // FacturaVentaRules::validarItemInventario()).
            $lote = trim((string) ($it['lote'] ?? ''));
            $cad  = trim((string) ($it['fecha_caducidad'] ?? ''));
            $nup  = trim((string) ($it['nup'] ?? ''));
            // «Sin lote» es una opción válida del selector de lotes, como en Factura de Venta.
            if ($esBien) {
                if ($obliLote && $lote === '') {
                    throw new Exception("{$nombre}: el número de lote es obligatorio para productos inventariables (configuración de facturación del establecimiento).");
                }
                if ($obliCad && $cad === '') {
                    throw new Exception("{$nombre}: la fecha de caducidad es obligatoria para productos inventariables (configuración de facturación del establecimiento).");
                }
                if ($obliNup && $nup === '') {
                    throw new Exception("{$nombre}: el número de serie (NUP) es obligatorio para productos inventariables (configuración de facturación del establecimiento).");
                }
            } else {
                $lote = $cad = $nup = '';
            }
            if ($cad !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $cad)) {
                throw new Exception("La fecha de caducidad del ítem adicional \"{$nombre}\" no es válida.");
            }

            // IVA: el del producto. Si el establecimiento permite editar el IVA en la factura,
            // vale la tarifa elegida en la fila (debe existir en el catálogo de tarifas).
            $tar = $this->repository->getTarifaIvaProducto($idProducto);
            $idTarElegida = (int) ($it['id_impuesto'] ?? 0);
            if ($idTarElegida > 0 && (!$tar || (int) $tar['id'] !== $idTarElegida)) {
                if (!$editarIva) {
                    throw new Exception("El IVA del ítem adicional \"{$nombre}\" no se puede modificar (configuración de facturación del establecimiento).");
                }
                $tarEleg = $this->repository->getTarifaIvaById($idTarElegida);
                if (!$tarEleg) {
                    throw new Exception("La tarifa de IVA elegida para \"{$nombre}\" no existe.");
                }
                $tar = $tarEleg;
            }
            $out[] = [
                'id_producto'         => $idProducto,
                'id_bodega'           => $idBodega ?: null,
                'producto_nombre'     => $nombre,
                'producto_codigo'     => $prod['codigo'] ?? null,
                'inventariable'       => $prod['inventariable'] ?? false,
                'tipo_produccion'     => $prod['tipo_produccion'] ?? '01',
                'cantidad'            => $cant,
                'precio_unitario'     => $precio,
                'descuento'           => $descuento,
                'id_impuesto'         => $tar ? (int) $tar['id'] : null,
                'porcentaje_impuesto' => $tar ? (float) $tar['porcentaje_iva'] : 0.0,
                'tarifa_codigo_sri'   => $tar['codigo'] ?? null,
                'tarifa_porcentaje'   => $tar ? (float) $tar['porcentaje_iva'] : null,
                'valor_impuesto'      => 0.0, // lo fija aplicarModoIva()
                'subtotal'            => round($bruto - $descuento, 2),
                'total'               => round($bruto - $descuento, 2),
                'lote'                => $lote !== '' ? mb_substr($lote, 0, 100) : null,
                'fecha_caducidad'     => $cad !== '' ? $cad : null,
                'nup'                 => $nup !== '' ? mb_substr($nup, 0, 100) : null,
            ];
        }
        return $out;
    }

    private ?BodegaService $bodegaService = null;

    private function getBodegaService(): BodegaService
    {
        if ($this->bodegaService === null) {
            $this->bodegaService = new BodegaService(
                new \App\repositories\modulos\BodegaRepository(),
                new \App\Rules\modulos\BodegaRules(),
                $this->logService
            );
        }
        return $this->bodegaService;
    }

    /**
     * Normaliza las líneas de consignación del documento leyendo la consignación de origen
     * (autoritativo) y valida saldo. Devuelve las líneas SIN IVA: lo calcula aplicarModoIva()
     * —vía calcularDocumento(), junto con los ítems adicionales— con la configuración de
     * facturación del establecimiento (`calculo_iva_facturacion`), igual que Facturas de Venta.
     */
    private function normalizarDetalles(array $lineas, int $idEmpresa, ?int $excluirDoc): array
    {
        $detalles = [];

        foreach ($lineas as $ln) {
            $cant = (float) ($ln['cantidad'] ?? 0);
            $idConsDet = (int) ($ln['id_consignacion_detalle'] ?? 0);
            if ($cant <= 0 || $idConsDet <= 0) continue;

            $cd = $this->repository->getConsignacionDetalle($idConsDet, $idEmpresa);
            if (!$cd) {
                throw new Exception("La línea de consignación #{$idConsDet} no existe o no pertenece a la empresa.");
            }
            if (($cd['consignacion_estado'] ?? '') !== 'Entregada') {
                throw new Exception("La consignación de la línea #{$idConsDet} no está Entregada.");
            }

            $saldo = $this->repository->getSaldoFacturableLinea($idConsDet, $idEmpresa, $excluirDoc);
            if ($cant > $saldo + 1e-9) {
                $nombre = $cd['producto_nombre'] ?? 'Producto';
                throw new Exception("No puede facturar {$cant} de \"{$nombre}\": el saldo facturable es {$saldo}.");
            }

            $idProducto = (int) $cd['id_producto'];
            // Precio y descuento elegidos en el modal (con fallback al precio de la consignación).
            $precio   = isset($ln['precio_unitario']) ? (float) $ln['precio_unitario'] : (float) $cd['precio_unitario'];
            $descuento = max(0.0, (float) ($ln['descuento'] ?? 0));
            if ($precio < 0) {
                throw new Exception('El precio no puede ser negativo.');
            }
            $bruto = round($precio * $cant, 2);
            if ($descuento > $bruto + 1e-9) {
                $nombre = $cd['producto_nombre'] ?? 'Producto';
                throw new Exception("El descuento de \"{$nombre}\" no puede superar el subtotal ({$bruto}).");
            }
            $base = round($bruto - $descuento, 2);

            $tar = $idProducto > 0 ? $this->repository->getTarifaIvaProducto($idProducto) : null;
            if (!$tar && !empty($cd['id_impuesto'])) {
                $tar = $this->repository->getTarifaIvaById((int) $cd['id_impuesto']);
            }
            $pct   = $tar ? (float) $tar['porcentaje_iva'] : (float) ($cd['porcentaje_impuesto'] ?? 0);
            $idTar = $tar ? (int) $tar['id'] : (int) ($cd['id_impuesto'] ?? 0);

            $lote = (isset($cd['lote']) && $cd['lote'] !== '') ? (string) $cd['lote'] : 'sin_lote';

            $detalles[] = [
                'id_consignacion'         => (int) $cd['id_consignacion'],
                'id_consignacion_detalle' => $idConsDet,
                'id_producto'             => $idProducto,
                'cantidad'                => $cant,
                'precio_unitario'         => $precio,
                'descuento'               => $descuento,
                'id_impuesto'             => $idTar ?: null,
                'porcentaje_impuesto'     => $pct,
                'valor_impuesto'          => 0.0, // lo fija aplicarModoIva()
                'subtotal'                => $base,
                'total'                   => $base,
                'id_bodega'               => (int) ($cd['id_bodega'] ?? 0),
                'lote'                    => $lote,
                'nup'                     => (isset($cd['nup']) && $cd['nup'] !== '') ? $cd['nup'] : null,
                'fecha_caducidad'         => (isset($cd['fecha_caducidad']) && $cd['fecha_caducidad'] !== '') ? $cd['fecha_caducidad'] : null,
            ];
        }

        if (empty($detalles)) {
            throw new Exception('No hay cantidades válidas para facturar.');
        }

        return $detalles;
    }

    /**
     * Calcula el IVA de cada línea según `calculo_iva_facturacion` y devuelve [detalles, totales]:
     *   - 'linea_linea': cada línea round(base × %) y el total es su suma.
     *   - 'subtotal'   : el IVA de cada tarifa es round(Σ bases × %), y los centavos de
     *                    diferencia se reparten entre sus líneas (IvaSubtotal::repartir),
     *                    para que la suma de líneas cuadre exacto con el IVA de la tarifa.
     * Antes siempre se calculaba línea a línea: en empresas configuradas "al subtotal" la
     * factura salía con centavos de más frente a la misma venta hecha en Facturas de Venta
     * (p. ej. 3 × 59,98 + 4 × 14,50 al 15%: 35,72 por línea vs. 35,69 al subtotal).
     */
    /**
     * codigoPorcentaje del SRI de una línea: el de su tarifa (`tarifa_iva.codigo`, vía
     * id_impuesto), que es lo que distingue 0% (0), No objeto (6), Exento (7) y 5% (5).
     * Antes se deducía del porcentaje (12→2, 15→4, cualquier otro >0→3, 0→0): el 5% quedaba
     * como 14% y los exentos / no objeto como 0% gravado en ventas_detalle_impuestos, que es
     * lo que leen la Declaración de IVA y el ATS. Solo si la línea no tiene tarifa (o su % no
     * coincide con el de la línea) se usa el mapa por porcentaje de SriIvaHelper.
     */
    private function codigoPorcentajeSri(array $d, float $pct): string
    {
        $codigo = trim((string) ($d['tarifa_codigo_sri'] ?? ''));
        if ($codigo !== '' && abs((float) ($d['tarifa_porcentaje'] ?? -1) - $pct) < 0.01) {
            return $codigo;
        }
        return \App\Helpers\SriIvaHelper::codigoPorcentaje($pct);
    }

    private function aplicarModoIva(array $detalles, string $modoIva): array
    {
        $lineasIva = [];
        foreach ($detalles as $k => $d) {
            $pct = (float) ($d['porcentaje_impuesto'] ?? 0);
            $lineasIva[$k] = [
                'grupo' => !empty($d['id_impuesto']) ? 'id:' . (int) $d['id_impuesto'] : 'pct:' . $pct,
                'base'  => round((float) $d['subtotal'], 2),
                'pct'   => $pct,
            ];
        }
        $ivaLineas = IvaSubtotal::repartir($lineasIva, $modoIva);

        $subtotalTot = 0.0; $ivaTot = 0.0;
        foreach ($detalles as $k => &$d) {
            $base = round((float) $d['subtotal'], 2);
            $iva  = (float) ($ivaLineas[$k] ?? 0);
            $d['valor_impuesto'] = $iva;
            $d['total']          = round($base + $iva, 2);
            $subtotalTot += $base;
            $ivaTot      += $iva;
        }
        unset($d);

        $subtotalTot = round($subtotalTot, 2);
        $ivaTot      = round($ivaTot, 2);
        return [$detalles, [
            'subtotal' => $subtotalTot,
            'impuesto' => $ivaTot,
            'total'    => round($subtotalTot + $ivaTot, 2),
        ]];
    }

    // ─── Paso 2: generar la factura de venta ──────────────────────────────────

    /**
     * Valida el saldo de las líneas (paso 1) y lo consume al marcar el documento 'facturada'
     * (paso 4), con varias transacciones de por medio. Mientras tanto se retiene el candado de
     * SESIÓN del saldo de esas líneas de consignación (CLAUDE.md §8): sin él, un retorno, un cambio
     * u otra facturación guardados en ese intervalo leían el mismo saldo y la línea quedaba en
     * negativo. Se libera siempre, falle o no la factura.
     *
     * @return array{id_factura:int, numero_factura:string}
     */
    public function generarFactura(int $idDoc, int $idEmpresa, int $idUsuario, array $empresaConfig): array
    {
        $lineas = array_column($this->repository->getDetalles($idDoc, $idEmpresa), 'id_consignacion_detalle');
        $bloqueadas = $this->consignacionRepo->lockSaldoLineasSesion($lineas, $idEmpresa);
        try {
            return $this->generarFacturaConSaldoBloqueado($idDoc, $idEmpresa, $idUsuario, $empresaConfig);
        } finally {
            try {
                $this->consignacionRepo->unlockSaldoLineasSesion($bloqueadas, $idEmpresa);
            } catch (\Throwable $e) {
                // Con una transacción abortada no se puede liberar aquí; el candado de sesión se
                // suelta igual al cerrarse la conexión (fin de la petición). No tapar el error real.
                error_log('[FacturacionCV] No se pudo liberar el candado de saldo: ' . $e->getMessage());
            }
        }
    }

    /** @return array{id_factura:int, numero_factura:string} */
    private function generarFacturaConSaldoBloqueado(int $idDoc, int $idEmpresa, int $idUsuario, array $empresaConfig): array
    {
        $doc = $this->repository->find($idDoc, $idEmpresa);
        if (!$doc) throw new Exception('Documento no encontrado.');
        if (($doc['estado'] ?? '') === 'facturada') throw new Exception('El documento ya fue facturado.');
        if (($doc['estado'] ?? '') === 'anulada')   throw new Exception('El documento está anulado.');
        $this->rules->validarVendedor($doc['id_vendedor'] ?? null, $empresaConfig);

        $detalles = $this->repository->getDetalles($idDoc, $idEmpresa);
        if (empty($detalles)) throw new Exception('El documento no tiene líneas.');

        // IVA recalculado con la configuración VIGENTE (`calculo_iva_facturacion`): un borrador
        // guardado antes (o con otra configuración) no debe arrastrar su IVA a la factura. Si
        // cambia, el documento se actualiza junto con la factura (paso 3).
        // Los ítems adicionales (no vienen de una consignación) entran en el mismo cálculo.
        $extras = $this->repository->getItemsExtra($idDoc, $idEmpresa);
        [$detalles, $extras, $totDoc] = $this->aplicarModoIvaConExtras($detalles, $extras, IvaSubtotal::modoPunto((int) ($doc['id_punto_emision'] ?? 0), $idEmpresa, $empresaConfig));
        $ivaCambio = abs($totDoc['impuesto'] - round((float) ($doc['impuesto'] ?? 0), 2)) > 0.001
                  || abs($totDoc['total'] - round((float) ($doc['total'] ?? 0), 2)) > 0.001;

        $idPunto = (int) ($doc['id_punto_emision'] ?? 0);
        if ($idPunto <= 0) throw new Exception('El documento no tiene punto de emisión.');

        // 1. Revalidar saldo y armar factura + reingreso.
        $detFactura = [];
        $idBodegaTop = 0;
        $totalSinImp = 0.0; $ivaTotal = 0.0; $descTotal = 0.0;
        foreach ($detalles as $d) {
            $cant = (float) $d['cantidad'];
            $idConsDet = (int) $d['id_consignacion_detalle'];
            $saldo = $this->repository->getSaldoFacturableLinea($idConsDet, $idEmpresa, $idDoc);
            if ($cant > $saldo + 1e-9) {
                throw new Exception("Saldo insuficiente en \"" . ($d['producto_nombre'] ?? 'Producto') . "\": disponible {$saldo}, requerido {$cant}. Edite el documento.");
            }
            $idBodega = (int) ($d['id_bodega'] ?? 0);
            if ($idBodegaTop === 0 && $idBodega > 0) $idBodegaTop = $idBodega;

            $base = round((float) $d['subtotal'], 2);
            $pct  = (float) ($d['porcentaje_impuesto'] ?? 0);
            $iva  = round((float) $d['valor_impuesto'], 2);
            $totalSinImp += $base;
            $ivaTotal    += $iva;
            $descTotal   += (float) ($d['descuento'] ?? 0);

            $codPct = $this->codigoPorcentajeSri($d, $pct);

            $detFactura[] = [
                'id_producto'               => (int) $d['id_producto'],
                'id_bodega'                 => $idBodega ?: null,
                'descripcion'               => $d['producto_nombre'] ?? '',
                'nombre'                    => $d['producto_nombre'] ?? '',
                'codigo_principal'          => $d['producto_codigo'] ?? null,
                'cantidad'                  => $cant,
                // Unidad de la línea de consignación (CAJA X100…): el RIDE la muestra y la salida
                // de la factura la convierte a la unidad del producto, igual que el reingreso.
                'id_unidad_medida'          => !empty($d['id_unidad_medida']) ? (int) $d['id_unidad_medida'] : null,
                'precio_unitario'           => (float) $d['precio_unitario'],
                'descuento'                 => (float) ($d['descuento'] ?? 0),
                'precio_total_sin_impuesto' => $base,
                'id_tarifa_iva'             => (int) ($d['id_impuesto'] ?? 0),
                'lote'                      => (isset($d['lote']) && $d['lote'] !== '') ? $d['lote'] : 'sin_lote',
                'caducidad'                 => $d['fecha_caducidad'] ?? null,
                'nup'                       => $d['nup'] ?? null,
                'impuestos'                 => [[
                    'codigo_impuesto'   => '2',
                    'codigo_porcentaje' => $codPct,
                    'tarifa'            => $pct,
                    'base_imponible'    => $base,
                    'valor'             => $iva,
                ]],
            ];
        }

        // Ítems adicionales: líneas normales de la factura. Su stock lo saca la propia factura
        // de la bodega elegida (no tienen reingreso: no salieron en consignación).
        foreach ($extras as $x) {
            $base = round((float) $x['subtotal'], 2);
            $pct  = (float) ($x['porcentaje_impuesto'] ?? 0);
            $iva  = round((float) $x['valor_impuesto'], 2);
            $totalSinImp += $base;
            $ivaTotal    += $iva;
            $descTotal   += (float) ($x['descuento'] ?? 0);
            $idBodegaX = (int) ($x['id_bodega'] ?? 0);
            if ($idBodegaTop === 0 && $idBodegaX > 0) $idBodegaTop = $idBodegaX;

            $detFactura[] = [
                'id_producto'               => (int) $x['id_producto'],
                'id_bodega'                 => $idBodegaX ?: null,
                'descripcion'               => $x['producto_nombre'] ?? '',
                'nombre'                    => $x['producto_nombre'] ?? '',
                'codigo_principal'          => $x['producto_codigo'] ?? null,
                'cantidad'                  => (float) $x['cantidad'],
                'precio_unitario'           => (float) $x['precio_unitario'],
                'descuento'                 => (float) ($x['descuento'] ?? 0),
                'precio_total_sin_impuesto' => $base,
                'id_tarifa_iva'             => (int) ($x['id_impuesto'] ?? 0),
                'lote'                      => (isset($x['lote']) && $x['lote'] !== '') ? $x['lote'] : null,
                'caducidad'                 => $x['fecha_caducidad'] ?? null,
                'nup'                       => $x['nup'] ?? null,
                'impuestos'                 => [[
                    'codigo_impuesto'   => '2',
                    'codigo_porcentaje' => $this->codigoPorcentajeSri($x, $pct),
                    'tarifa'            => $pct,
                    'base_imponible'    => $base,
                    'valor'             => $iva,
                ]],
            ];
        }
        $totalSinImp  = round($totalSinImp, 2);
        $ivaTotal     = round($ivaTotal, 2);
        $importeTotal = round($totalSinImp + $ivaTotal, 2);
        $idEstablecimiento = $this->repository->getEstablecimientoPorPunto($idPunto) ?? 0;
        $numDoc = ($doc['serie'] ?? '') . '-' . ($doc['secuencial'] ?? '');

        // 2-4 en UNA transacción: reingreso → factura → enlace y marca 'facturada'. Antes iban en
        // tres transacciones: si el proceso se cortaba entre el reingreso y la factura, el
        // reingreso quedaba vivo con el documento en borrador (al reintentar se reingresaba otra
        // vez: stock fantasma); si fallaba la factura y también deshacer el reingreso, el error se
        // tragaba; y si fallaba el enlace, la factura quedaba creada sin consumir el saldo (esas
        // unidades se podían volver a retornar o facturar). Ahora un fallo deja todo como estaba.
        // La transacción se abre ANTES del secuencial (su candado vive hasta el COMMIT, §8).
        $db = Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) {
            $db->beginTransaction();
        }

        try {
        // 1b. Stock de los ítems adicionales. La factura se crea con sinValidarStock() (el stock
        //     de las líneas de consignación lo pone el reingreso), así que la regla «solo stock
        //     positivo» del establecimiento se revisa aquí para los adicionales, con candado
        //     (CLAUDE.md §8) y ANTES del reingreso, que sumaría unidades que no son suyas.
        $this->validarStockItemsExtra($extras, (new \App\repositories\modulos\EmpresaRepository())->getEstablecimientoConfig((int) $idEstablecimiento) ?? [], $idEmpresa, true);

        // 2. Reingreso de inventario a la bodega de origen. Existe para que la salida de la
        //    factura encuentre el stock, así que solo se hace si la factura la va a registrar
        //    («La facturación afecta al inventario» en su establecimiento). Sin salida, reingresar
        //    devolvería a bodega unidades ya vendidas; sin ninguno de los dos movimientos, el
        //    stock queda como lo dejó la consignación.
        if ($this->getInventarioService()->facturacionAfectaInventario((int) $idEstablecimiento)) {
            foreach ($detalles as $d) {
                $this->reingresarLinea($d, $idEmpresa, $idUsuario, $empresaConfig, $idDoc, $numDoc);
            }
        }

        // 3. Crear la factura de venta NORMAL, facturada al cliente del documento.
        $sec = (new SecuencialService())->obtenerSiguienteSecuencial($idPunto, 'Facturas de venta');
        $secuencial = $sec['formateado'];
        $numFactura = ($doc['establecimiento'] ?? '') . '-' . ($doc['punto_emision'] ?? '') . '-' . $secuencial;

        // Pagos SRI del documento (una o varias formas). Si hay una sola forma, le toca el total;
        // si hay varias, se respetan los valores; si no hay ninguna, un pago único con la forma o '01'.
        $dias   = (int) ($doc['dias_credito'] ?? 0);
        $unidad = $this->normalizarPlazoUnidad($doc['plazo_unidad'] ?? 'dias');
        $pagosDoc = $this->limpiarPagos($doc['pagos_sri'] ?? []);
        $pagosFactura = [];
        if (count($pagosDoc) === 1) {
            $pagosFactura[] = ['forma_pago' => $pagosDoc[0]['forma_pago'], 'total' => $importeTotal, 'plazo' => $dias, 'unidad_tiempo' => $unidad];
        } elseif (count($pagosDoc) > 1) {
            foreach ($pagosDoc as $pp) {
                $pagosFactura[] = ['forma_pago' => $pp['forma_pago'], 'total' => round((float) $pp['valor'], 2), 'plazo' => $dias, 'unidad_tiempo' => $unidad];
            }
        } else {
            $pagosFactura[] = ['forma_pago' => !empty($doc['forma_pago_sri']) ? (string) $doc['forma_pago_sri'] : '01', 'total' => $importeTotal, 'plazo' => $dias, 'unidad_tiempo' => $unidad];
        }

        // Info adicional de la factura = la del documento + una línea con el/los número(s)
        // de consignación usados (concepto "Consignación"). Va SOLO el secuencial, sin la
        // serie y sin los ceros de relleno (000000012 → 12): es como el usuario identifica
        // la consignación en el día a día.
        $infoFactura = $this->decodeInfoAdicional($doc['info_adicional'] ?? null);
        $consigNums = [];
        foreach ($detalles as $d) {
            $sec  = trim((string) ($d['consignacion_secuencial'] ?? ''));
            $numC = ltrim($sec, '0');
            if ($numC === '' && $sec !== '') $numC = '0'; // secuencial "000000000"
            if ($numC !== '' && !in_array($numC, $consigNums, true)) $consigNums[] = $numC;
        }
        if ($consigNums) {
            $infoFactura[] = ['nombre' => 'Consignación', 'valor' => implode(', ', $consigNums)];
        }
        // …y los campos que el documento ya tiene en su cabecera (según la
        // configuración, Vendedor y Cajero). La fila "Observaciones" viene ya en
        // $infoFactura si el usuario la escribió en la pestaña Info. Adicional.
        $infoFactura = $this->conCamposDeCabecera($infoFactura, $doc, $idUsuario, $empresaConfig);

        $payload = [
            'id_empresa'          => $idEmpresa,
            'id_usuario'          => $idUsuario,
            'empresa_config'      => $empresaConfig,
            'id_establecimiento'  => $idEstablecimiento,
            'id_punto_emision'    => $idPunto,
            'establecimiento'     => $doc['establecimiento'] ?? '',
            'punto_emision'       => $doc['punto_emision'] ?? '',
            'secuencial'          => $secuencial,
            'fecha_emision'       => $doc['fecha_emision'] ?? date('Y-m-d'),
            'id_cliente'          => (int) $doc['id_cliente'],
            'id_vendedor'         => !empty($doc['id_vendedor']) ? (int) $doc['id_vendedor'] : null,
            'dias_credito'        => $dias,
            'plazo'               => $dias,
            'moneda'              => 'DOLAR',
            'observaciones'       => trim((string) ($doc['observaciones'] ?? '')),
            'id_bodega'           => $idBodegaTop,
            'total_sin_impuestos' => $totalSinImp,
            'total_descuento'     => round($descTotal, 2),
            'total_ice'           => 0,
            'propina'             => 0,
            'importe_total'       => $importeTotal,
            'detalles'            => $detFactura,
            'pagos'               => $pagosFactura,
            'info_adicional'      => $infoFactura,
        ];

        $facturaService = new FacturaVentaService(
            new FacturaVentaRepository(),
            new FacturaVentaRules(),
            $this->logService
        );
        // La bodega no la elige quien factura: es la de la consignación de origen (y el reingreso
        // + la salida de la factura se compensan en esa misma bodega). Exigir acceso a ella
        // impedía a un usuario sin esa bodega asignada facturar consignaciones de otra bodega.
        $facturaService->sinValidarAccesoBodega();
        // El stock ya fue reingresado a la bodega en el paso anterior; la validación
        // "solo stock positivo" de la factura es redundante (y bloquearía si el saldo
        // global quedó negativo por la consignación).
        $facturaService->sinValidarStock();

        $idFactura = $facturaService->crear($payload);
        if ($ivaCambio) {
            // Mismo IVA en el documento que en la factura generada (misma transacción).
            foreach ($detalles as $d) {
                $this->repository->updateImpuestoDetalle((int) $d['id'], $idEmpresa, (float) $d['valor_impuesto'], (float) $d['total']);
            }
            foreach ($extras as $x) {
                $this->repository->updateImpuestoItemExtra((int) $x['id'], $idEmpresa, (float) $x['valor_impuesto'], (float) $x['total'], $idUsuario);
            }
            $this->repository->update($idDoc, $idEmpresa, [
                'subtotal'   => $totDoc['subtotal'],
                'impuesto'   => $totDoc['impuesto'],
                'total'      => $totDoc['total'],
                'updated_by' => $idUsuario,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }

        // 4. Enlazar y marcar facturada (consume el saldo de las líneas).
        $this->repository->linkFactura($idDoc, $idEmpresa, $idFactura, $numFactura, $idUsuario);
        $this->logService->registrar(
            $idUsuario, $idEmpresa, 'GENERAR_FACTURA_CV', 'consignaciones_facturas', $idDoc,
            null, ['id_factura' => $idFactura, 'numero_factura' => $numFactura]
        );

        if ($managedTransaction) {
            $db->commit();
        }
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw new Exception('No se pudo generar la factura: ' . $e->getMessage(), 0, $e);
        }

        // Fuera de la transacción (no fatales): asiento inverso del reingreso y XML de la factura
        // (crear() anidado no lo genera; si falla, se regenera desde Facturas de Venta).
        $this->procesarAsientoReingresoSeguro($idDoc, $idEmpresa, $idUsuario, $numDoc, $doc['cliente_nombre'] ?? 'Cliente');
        if ($managedTransaction) {
            try {
                $facturaService->generarYGuardarXml($idFactura, $empresaConfig);
            } catch (\Throwable $e) {
                error_log("[FacturacionCV] XML de la factura #$numFactura no generado: " . $e->getMessage());
            }
        }

        return ['id_factura' => $idFactura, 'numero_factura' => $numFactura];
    }

    // ─── Reversión automática (al anular/eliminar la factura de origen) ────────

    public function reversarPorFactura(int $idFactura, int $idEmpresa, int $idUsuario): void
    {
        try {
            $doc = $this->repository->getDocPorFactura($idFactura, $idEmpresa);
        } catch (\Throwable $e) {
            error_log('[FacturacionCV] No se pudo verificar documento de la factura #' . $idFactura . ': ' . $e->getMessage());
            return;
        }
        if (!$doc) return;

        $idDoc = (int) $doc['id'];
        $this->revertirReingreso($idDoc, $idEmpresa, $idUsuario, true); // deshacer + estado 'anulada'

        $this->logService->registrar(
            $idUsuario, $idEmpresa, 'REVERSAR_FACTURACION_CV', 'consignaciones_facturas', $idDoc,
            $doc, ['id_factura' => $idFactura, 'estado' => 'anulada']
        );
    }

    // ─── Registros generados por Cambios de productos ─────────────────────────

    /**
     * Registra en Facturación de consignaciones las unidades que un CAMBIO DE PRODUCTOS entregó
     * desde una consignación: quedan 'facturada' dentro de la factura de venta de la unidad
     * devuelta (id_factura / numero_factura de esa factura, que no se modifica).
     *
     * Toma su propio número de la serie de Facturación de consignaciones del punto de emisión del
     * cambio, pero NO crea factura de venta, NO reingresa inventario y NO genera asiento: todo eso
     * lo hace el cambio. id_cambio_producto lo deja fuera de la sincronización de asientos, de
     * Auditoría contable, de la reversión al anular la factura y de duplicar/eliminar en este
     * módulo. Participa en la transacción del llamador, que debe seguir abierta hasta el INSERT
     * (candado del secuencial, CLAUDE.md §8).
     *
     * $data: id_empresa, id_usuario, tipo_ambiente, id_punto_emision, fecha_emision, id_cliente,
     *        id_vendedor, id_factura, numero_factura, id_cambio_producto, numero_cambio y lineas
     *        (líneas de ENTREGA desde consignación, como las devuelve CambioProductoCvRepository::getDetalles).
     */
    public function crearRegistroDeCambio(array $data): int
    {
        if (!CambioProductoCvRepository::registroFacturacionDisponible()) {
            throw new Exception('Falta aplicar database/migrations/20260916_facturacion_cv_registro_cambio.sql.');
        }
        $lineas = $data['lineas'] ?? [];
        if (empty($lineas)) {
            throw new Exception('El registro del cambio no tiene líneas.');
        }
        $idEmpresa = (int) $data['id_empresa'];
        $idUsuario = (int) $data['id_usuario'];

        $db = Database::getConnection();
        $managed = !$db->inTransaction();
        try {
            if ($managed) $db->beginTransaction();

            $numero = $this->reservarNumero($idEmpresa, [
                'id_punto_emision' => $data['id_punto_emision'] ?? 0,
                'fecha_emision'    => $data['fecha_emision'] ?? null,
                'empresa_config'   => ['tipo_ambiente' => (string) ($data['tipo_ambiente'] ?? '1')],
            ]);

            // IVA con la configuración de facturación del establecimiento de la serie del
            // registro (al subtotal / línea por línea), igual que un documento normal: las
            // líneas del cambio traen el IVA línea a línea con 6 decimales.
            foreach ($lineas as &$l) {
                $l['subtotal'] = round((float) ($l['subtotal'] ?? 0), 2);
            }
            unset($l);
            [$lineas, $tot] = $this->aplicarModoIva(
                $lineas,
                IvaSubtotal::modoPunto((int) $numero['id_punto_emision'], $idEmpresa)
            );
            $subtotal = $tot['subtotal']; $impuesto = $tot['impuesto']; $total = $tot['total'];

            $numeroFactura = trim((string) ($data['numero_factura'] ?? ''));
            $idDoc = $this->crearCabecera([
                'id_empresa'         => $idEmpresa,
                'fecha_emision'      => $data['fecha_emision'],
                'serie'              => $numero['serie'],
                'secuencial'         => $numero['secuencial'],
                'id_punto_emision'   => $numero['id_punto_emision'],
                'establecimiento'    => $numero['establecimiento'],
                'punto_emision'      => $numero['punto_emision'],
                'tipo_ambiente'      => $numero['tipo_ambiente'],
                'id_cliente'         => (int) $data['id_cliente'],
                'id_vendedor'        => empty($data['id_vendedor']) ? null : (int) $data['id_vendedor'],
                'id_factura'         => empty($data['id_factura']) ? null : (int) $data['id_factura'],
                'numero_factura'     => $numeroFactura !== '' ? $numeroFactura : null,
                'id_cambio_producto' => (int) $data['id_cambio_producto'],
                'observaciones'      => 'Registro del cambio de productos ' . ($data['numero_cambio'] ?? '')
                                      . ': unidades entregadas a cambio' . ($numeroFactura !== '' ? ' en la factura de venta ' . $numeroFactura : '')
                                      . '. Sin factura nueva, inventario ni asiento propios.',
                'estado'             => 'facturada',
                'subtotal'           => round($subtotal, 2),
                'impuesto'           => round($impuesto, 2),
                'total'              => round($total, 2),
                'created_by'         => $idUsuario,
                'updated_by'         => $idUsuario,
            ], $numero);

            foreach ($lineas as $l) {
                $this->repository->insertDetalleRegistroCambio([
                    'id_consignacion_factura' => $idDoc,
                    'id_empresa'              => $idEmpresa,
                    'id_consignacion'         => (int) $l['id_origen'],
                    'id_consignacion_detalle' => (int) $l['id_origen_detalle'],
                    'id_producto'             => (int) $l['id_producto'],
                    'cantidad'                => (float) $l['cantidad'],
                    'precio_unitario'         => (float) ($l['precio_unitario'] ?? 0),
                    'id_impuesto'             => empty($l['id_impuesto']) ? null : (int) $l['id_impuesto'],
                    'porcentaje_impuesto'     => (float) ($l['porcentaje_impuesto'] ?? 0),
                    'valor_impuesto'          => (float) ($l['valor_impuesto'] ?? 0),
                    'subtotal'                => (float) ($l['subtotal'] ?? 0),
                    'total'                   => (float) ($l['total'] ?? 0),
                    'id_bodega'               => empty($l['id_bodega']) ? null : (int) $l['id_bodega'],
                    'lote'                    => $l['lote'] ?? null,
                    'nup'                     => $l['nup'] ?? null,
                    'fecha_caducidad'         => $l['fecha_caducidad'] ?? null,
                    'id_cambio_detalle'       => (int) $l['id'],
                ]);
            }

            $this->logService->registrar($idUsuario, $idEmpresa, 'REGISTRO_CAMBIO_FACTURACION_CV', 'consignaciones_facturas', $idDoc, null, [
                'id_cambio_producto' => (int) $data['id_cambio_producto'],
                'id_factura'         => $data['id_factura'] ?? null,
                'numero_factura'     => $numeroFactura,
                'numero'             => $numero['serie'] . '-' . $numero['secuencial'],
                'total'              => round($total, 2),
            ]);

            if ($managed) $db->commit();
            return $idDoc;
        } catch (\Throwable $e) {
            if ($managed && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Anula los registros vigentes que generó un cambio de productos (el cambio dejó de estar
     * Emitida o se eliminó): la unidad deja de contar como facturada y se libera el saldo de la
     * consignación. Participa en la transacción del llamador. Devuelve cuántos anuló.
     */
    public function anularRegistrosDeCambio(int $idCambio, int $idEmpresa, int $idUsuario): int
    {
        $registros = $this->repository->getRegistrosVigentesDeCambio($idCambio, $idEmpresa);
        foreach ($registros as $reg) {
            $this->repository->updateEstado((int) $reg['id'], $idEmpresa, 'anulada', $idUsuario);
            $this->logService->registrar($idUsuario, $idEmpresa, 'ANULAR_REGISTRO_CAMBIO_FACTURACION_CV', 'consignaciones_facturas', (int) $reg['id'],
                ['estado' => 'facturada'], ['estado' => 'anulada', 'id_cambio_producto' => $idCambio]);
        }
        return count($registros);
    }

    // ─── Helpers internos ─────────────────────────────────────────────────────

    /**
     * Regla «Facturar solo con stock positivo» del establecimiento de la serie aplicada a los
     * ítems adicionales (bienes inventariables con bodega), sumando por producto, bodega y lote
     * (si la línea lleva lote, el saldo es el de ese lote, como en Factura de Venta).
     * Solo aplica si además «La facturación afecta al inventario».
     *
     * $bloquear: al generar la factura va dentro de su transacción y toma el candado de stock
     * (CLAUDE.md §8); al guardar el borrador es solo un aviso anticipado, sin candado.
     */
    private function validarStockItemsExtra(array $extras, array $cfg, int $idEmpresa, bool $bloquear = false): void
    {
        if (!$extras) return;
        if (!self::cfgActivo($cfg, 'facturacion_inventario', false) || !self::cfgActivo($cfg, 'factura_solo_stock_positivo', false)) {
            return;
        }
        $requerido = [];
        $nombres   = [];
        foreach ($extras as $x) {
            $idBodega = (int) ($x['id_bodega'] ?? 0);
            $esBien   = \App\Helpers\Booleano::es($x['inventariable'] ?? false) && (($x['tipo_produccion'] ?? '01') !== '02');
            if (!$esBien || $idBodega <= 0) continue;
            $lote  = (isset($x['lote']) && $x['lote'] !== '' && $x['lote'] !== 'sin_lote') ? (string) $x['lote'] : '';
            $clave = (int) $x['id_producto'] . ':' . $idBodega . ':' . $lote;
            $requerido[$clave] = ($requerido[$clave] ?? 0) + (float) $x['cantidad'];
            $nombres[$clave]   = (string) ($x['producto_nombre'] ?? 'Producto') . ($lote !== '' ? " (lote {$lote})" : '');
        }
        foreach ($requerido as $clave => $cant) {
            [$idProducto, $idBodega, $lote] = explode(':', $clave, 3);
            $idProducto = (int) $idProducto;
            $idBodega   = (int) $idBodega;
            if ($bloquear) {
                $this->inventarioRepo->lockStock($idProducto, $idBodega, $idEmpresa);
            }
            $stock = $this->inventarioRepo->getStockActual($idProducto, $idBodega, $idEmpresa, null, null, $lote !== '' ? $lote : null);
            if ($stock + 1e-9 < $cant) {
                throw new Exception("Stock insuficiente para el ítem adicional \"{$nombres[$clave]}\": disponible {$stock}, requerido {$cant}. El establecimiento solo permite facturar con stock positivo.");
            }
        }
    }

    private function reingresarLinea(array $d, int $idEmpresa, int $idUsuario, array $empresaConfig, int $idDoc, string $numDoc): void
    {
        // Se reingresa solo lo que la consignación de origen sacó de esa bodega (su kardex). La
        // consignación ya no descuenta toda línea: con la regla de la factura, un producto no
        // inventariable o una serie sin inventario no salen, y reingresarlos inventaba stock.
        // Que la factura vaya a sacarlo lo decide generarFactura() (facturacionAfectaInventario).
        $cant = (float) $d['cantidad'];
        $idBodega = (int) ($d['id_bodega'] ?? 0);
        if ($cant <= 0 || $idBodega <= 0) return;

        $idProducto  = (int) $d['id_producto'];
        if (!$this->getInventarioService()->consignacionSacoStock((int) ($d['id_consignacion'] ?? 0), $idProducto, $idBodega, $idEmpresa)) {
            return;
        }
        $this->inventarioRepo->lockStock($idProducto, $idBodega, $idEmpresa);
        // En la unidad del producto, como salió con la consignación (4 CAJA X100 = 400).
        $kx = $this->getInventarioService()->cantidadKardexLinea(
            $cant,
            !empty($d['id_unidad_medida']) ? (int) $d['id_unidad_medida'] : null,
            !empty($d['id_medida']) ? (int) $d['id_medida'] : null,
            $idEmpresa
        );
        $cant = $kx['cantidad'];
        $stockActual = $this->inventarioRepo->getStockActual($idProducto, $idBodega, $idEmpresa);
        $nuevoStock  = $stockActual + $cant;
        $costoUnit   = $this->repository->getCostoUnitarioConsignacion((int) $d['id_consignacion'], $idProducto);
        $costoTotal  = round($costoUnit * $cant, 2);

        $this->inventarioRepo->registrarMovimiento([
            'id_empresa'      => $idEmpresa,
            'id_producto'     => $idProducto,
            'id_bodega'       => $idBodega,
            'tipo_movimiento' => 'entrada',
            'referencia_tipo' => self::REF_TIPO,
            'referencia_id'   => $idDoc,
            'cantidad'        => $cant,
            'costo_unitario'  => $costoUnit,
            'costo_total'     => $costoTotal,
            'stock_anterior'  => $stockActual,
            'stock_posterior' => $nuevoStock,
            'numero_lote'     => (isset($d['lote']) && $d['lote'] !== '') ? $d['lote'] : null,
            'fecha_caducidad' => (isset($d['fecha_caducidad']) && $d['fecha_caducidad'] !== '') ? $d['fecha_caducidad'] : null,
            'nup'             => (isset($d['nup']) && $d['nup'] !== '') ? $d['nup'] : null,
            'observaciones'   => 'Reingreso por facturación de consignación ' . $numDoc . $kx['nota'],
            'id_usuario'      => $idUsuario,
        ]);
        $this->inventarioRepo->actualizarStock($idProducto, $idBodega, $idEmpresa, $nuevoStock, $idUsuario);
    }

    /**
     * Deshace el reingreso (revierte el kardex), anula el asiento inverso y, si
     * $marcarAnulada, deja el documento 'anulada'. Participa en la transacción activa.
     */
    private function revertirReingreso(int $idDoc, int $idEmpresa, int $idUsuario, bool $marcarAnulada): void
    {
        $this->getInventarioService()->revertirMovimientosPorReferencia(self::REF_TIPO, $idDoc, $idEmpresa, $idUsuario, true);

        // Anular el asiento de reingreso. Se busca por la columna del documento y, como
        // respaldo, por origen ('FACTURACION_CV' + id del documento) por si la columna no
        // quedó registrada; así el asiento SIEMPRE se anula al revertir.
        $asientoSvc = $this->getAsientoService();
        $doc = $this->repository->find($idDoc, $idEmpresa);
        $idAsiento = (int) ($doc['id_asiento_reingreso'] ?? 0);
        if ($idAsiento <= 0) {
            try {
                $prev = $asientoSvc->getAsientoPorOrigen(self::REF_TIPO, $idDoc, $idEmpresa);
                $idAsiento = $prev ? (int) $prev['id'] : 0;
            } catch (\Throwable $e) { $idAsiento = 0; }
        }
        if ($idAsiento > 0) {
            // Propaga el error: dentro de la transacción del llamador (anular/eliminar la factura
            // de origen), un asiento que no se puede anular revierte todo en vez de dejarlo vivo.
            $asientoSvc->anularDeDocumento($idAsiento, $idEmpresa, $idUsuario, 'de reingreso de la consignación');
            $this->repository->updateAsientoReingreso($idDoc, $idEmpresa, null);
        }

        if ($marcarAnulada) {
            $this->repository->updateEstado($idDoc, $idEmpresa, 'anulada', $idUsuario);
        }
    }

    /**
     * Genera el asiento de reingreso de un documento ya facturado, por sincronización masiva
     * (control de asientos de Estados Financieros / Auditoría Contable). Toma empresa, usuario
     * y datos del documento de la propia cabecera y PROPAGA la excepción si no se puede generar
     * —al revés que procesarAsientoReingresoSeguro()—, para que la corrida lo reporte con su motivo.
     * Solo los documentos 'facturada' tienen asiento de reingreso.
     */
    public function procesarAsientoContablePorSincronizacion(int $idDoc): void
    {
        $db = Database::getConnection();
        $st = $db->prepare(
            "SELECT cf.*, COALESCE(c.nombre, 'Cliente') AS cliente_nombre
             FROM consignaciones_facturas cf
             LEFT JOIN clientes c ON c.id = cf.id_cliente
             WHERE cf.id = ? AND cf.eliminado = false"
        );
        $st->execute([$idDoc]);
        $doc = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$doc || ($doc['estado'] ?? '') !== 'facturada') {
            return;
        }
        // Un registro generado por un cambio de productos no tiene reingreso: su asiento es el del cambio.
        if (!empty($doc['id_cambio_producto'])) {
            return;
        }

        $numDoc = ($doc['serie'] ?? '') . '-' . ($doc['secuencial'] ?? '');
        $this->procesarAsientoReingreso(
            $idDoc,
            (int) $doc['id_empresa'],
            (int) ($doc['created_by'] ?? 0),
            $numDoc,
            (string) $doc['cliente_nombre']
        );
    }

    /** Genera el asiento de reingreso sin propagar errores (no debe tumbar la facturación). */
    private function procesarAsientoReingresoSeguro(int $idDoc, int $idEmpresa, int $idUsuario, string $numDoc, string $clienteNombre): void
    {
        try {
            $this->procesarAsientoReingreso($idDoc, $idEmpresa, $idUsuario, $numDoc, $clienteNombre);
        } catch (\Throwable $e) {
            error_log("[FacturacionCV] Asiento de reingreso no generado para documento $idDoc: " . $e->getMessage());
        }
    }

    /**
     * Persiste el asiento inverso del reingreso de inventario. PROPAGA los errores: los llamadores
     * que no deben fallar por esto usan procesarAsientoReingresoSeguro().
     */
    public function procesarAsientoReingreso(int $idDoc, int $idEmpresa, int $idUsuario, string $numDoc, string $clienteNombre): void
    {
            $builder = new AsientoBuilderService();
            $fuente  = $builder->generarAsientoReingresoFacturacion($idEmpresa, $idDoc);

            $detalles = [];
            $totDebe = 0.0; $totHaber = 0.0;
            foreach ($fuente as $d) {
                $idCuenta = (int) ($d['id_cuenta_contable'] ?? 0);
                if ($idCuenta <= 0) return;
                $debe  = round((float) ($d['debe'] ?? 0), 2);
                $haber = round((float) ($d['haber'] ?? 0), 2);
                $totDebe += $debe; $totHaber += $haber;
                $detalles[] = [
                    'id_cuenta_contable'   => $idCuenta,
                    'debe'                 => $debe,
                    'haber'                => $haber,
                    'referencia_detalle'   => ($d['referencia_detalle'] ?? '') ?: ('Reingreso ' . $numDoc),
                    'documento_referencia' => 'Facturación consignación ' . $numDoc,
                ];
            }
            if (empty($detalles) || abs($totDebe - $totHaber) >= 0.005 || ($totDebe <= 0 && $totHaber <= 0)) return;

            $idAsiento = $this->getAsientoService()->guardarAsiento([
                'id'                   => null,
                'fecha_asiento'        => date('Y-m-d'),
                'tipo_comprobante'     => 'consignacion',
                'numero_comprobante'   => '',
                'concepto'             => 'Reingreso por facturación de consignación ' . $numDoc . ' - Cliente: ' . $clienteNombre,
                'estado'               => 'contabilizado',
                'modulo_origen'        => self::REF_TIPO,
                'id_referencia_origen' => $idDoc,
                'observaciones'        => null,
            ], $detalles, $idEmpresa, $idUsuario);
            $this->repository->updateAsientoReingreso($idDoc, $idEmpresa, $idAsiento);
    }

    private function getAsientoService(): AsientoContableService
    {
        return new AsientoContableService(
            new \App\repositories\modulos\AsientoContableRepository(),
            new \App\Rules\modulos\AsientoContableRules(),
            $this->logService
        );
    }

    private function afectaInventario(array $linea, array $empresaConfig): bool
    {
        $esInv = ($linea['inventariable'] == true || $linea['inventariable'] === 'true' || $linea['inventariable'] == 1 || $linea['inventariable'] === 't')
                 && (($linea['tipo_produccion'] ?? '01') !== '02');
        $soloStockPos = (($empresaConfig['facturacion_inventario'] ?? true) === 'true' || ($empresaConfig['facturacion_inventario'] ?? true) === true);
        return $esInv && $soloStockPos;
    }
}
