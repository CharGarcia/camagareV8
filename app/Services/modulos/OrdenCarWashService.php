<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\IvaSubtotal;
use App\repositories\modulos\OrdenCarWashRepository;
use App\Rules\modulos\OrdenCarWashRules;
use App\Services\LogSistemaService;
use App\core\Database;
use Exception;

/**
 * Lógica de negocio del módulo Servicio Car-Wash.
 *
 * Una orden registra el ingreso de un vehículo, sus servicios/productos, las
 * novedades encontradas y la próxima cita. La orden descarga inventario al guardarse
 * (bodega de la cabecera); al emitir el documento de venta (Factura o Recibo) desde
 * generarDocumento() esa salida se devuelve y la hace el documento. El asiento contable
 * lo genera el documento, nunca la orden.
 */
class OrdenCarWashService
{
    private OrdenCarWashRepository $repository;
    private OrdenCarWashRules $rules;
    private LogSistemaService $logService;
    private ?InventarioService $inventarioService = null;

    /** Tipo de referencia en el kardex para los movimientos de la orden. */
    private const REF_TIPO = 'carwash_orden';

    public function __construct(
        OrdenCarWashRepository $repository,
        OrdenCarWashRules $rules,
        LogSistemaService $logService
    ) {
        $this->repository = $repository;
        $this->rules      = $rules;
        $this->logService = $logService;
    }

    private function getInventarioService(): InventarioService
    {
        if ($this->inventarioService === null) {
            $this->inventarioService = new InventarioService(
                new \App\repositories\modulos\InventarioRepository(),
                $this->logService
            );
        }
        return $this->inventarioService;
    }

    private ?VehiculoMantenimientoService $mantenimientoService = null;

    private function mantenimientoService(): VehiculoMantenimientoService
    {
        return $this->mantenimientoService ??= new VehiculoMantenimientoService(null, $this->logService);
    }

    /**
     * Líneas de la orden en el formato que espera el motor de inventario.
     * Solo productos del catálogo (los servicios libres no mueven stock);
     * el propio motor ignora los no inventariables y los de tipo servicio.
     */
    private function detallesParaInventario(array $detalles, int $idBodega): array
    {
        $out = [];
        foreach ($detalles as $d) {
            $cant = (float) ($d['cantidad'] ?? 0);
            $idProd = (int) ($d['id_producto'] ?? 0);
            if ($cant <= 0 || $idProd <= 0) continue;
            $out[] = [
                'id_producto' => $idProd,
                'id_bodega'   => $idBodega ?: (int) ($d['id_bodega'] ?? 0), // la bodega de la cabecera aplica a toda la orden
                'cantidad'    => $cant,
                'nombre'      => $d['descripcion'] ?? '',
                // Mismas claves que la factura: el motor descuenta del lote elegido y convierte
                // la cantidad según la unidad de la línea (venta por caja, etc.).
                'lote'             => $d['lote'] ?? null,
                'caducidad'        => $d['caducidad'] ?? ($d['fecha_caducidad'] ?? null),
                'nup'              => $d['nup'] ?? null,
                'id_unidad_medida' => !empty($d['id_unidad_medida']) ? (int) $d['id_unidad_medida'] : null,
            ];
        }
        return $out;
    }

    /**
     * Registra la SALIDA de inventario de la orden (los productos se consumen al
     * realizar el servicio). Respeta la config de la empresa: si el establecimiento
     * no trabaja con inventario, el motor no hace nada; si exige stock positivo,
     * lanza excepción cuando no alcanza.
     */
    private function aplicarSalidaInventario(int $idOrden, int $idEmpresa, int $idUsuario, array $detalles, int $idEstablecimiento, int $idBodega, string $numeroOrden, bool $esEdicion, bool $permitirNegativo = false): void
    {
        if ($idEstablecimiento <= 0) return;
        $lineas = $this->detallesParaInventario($detalles, $idBodega);
        if (empty($lineas)) return;

        $this->getInventarioService()->procesarSalidaPorVenta(
            $idOrden, $lineas, $idEstablecimiento, $idEmpresa, $idUsuario,
            'Orden Car-Wash # ' . $numeroOrden, $esEdicion, self::REF_TIPO, $permitirNegativo
        );
    }

    /**
     * Revierte (devuelve al stock) los movimientos de inventario de la orden.
     *
     * $permitirNegativo: igual que Factura y Recibo de venta. Devolver una salida nunca
     * empeora el stock, pero InventarioService rechaza el reverso si el saldo resultante
     * sigue en negativo; con la empresa trabajando con stock negativo eso impedía facturar
     * o eliminar la orden. Se pasa true al emitir el documento y al eliminar (como la
     * conversión recibo → factura y el eliminar de factura/recibo) y, al editar,
     * !factura_solo_stock_positivo (como la edición de factura/recibo).
     */
    private function revertirInventario(int $idOrden, int $idEmpresa, int $idUsuario, bool $permitirNegativo = true): void
    {
        $this->getInventarioService()->revertirMovimientosPorReferencia(self::REF_TIPO, $idOrden, $idEmpresa, $idUsuario, $permitirNegativo);
    }

    /**
     * Se llama desde FacturaVentaService / ReciboVentaService al ANULAR o ELIMINAR un
     * documento, DENTRO de su transacción y después de que ese documento devolvió su
     * inventario. Si el documento se emitió desde una orden Car-Wash, la orden vuelve a
     * descontar lo suyo (el inventario vuelve a quedar comprometido por la orden, como
     * antes de facturar) y vuelve a Borrador para corregirla o volver a facturarla. El
     * documento anulado queda en su pestaña Facturación.
     *
     * Nunca bloquea la anulación del documento (dato fiscal): la salida se registra aunque
     * el stock quede en negativo y, si algo falla, se revierte solo este paso (SAVEPOINT) y
     * se deja constancia en el log de errores.
     */
    public static function reponerPorDocumentoAnulado(string $tipoDocumento, int $idDocumento, int $idEmpresa, int $idUsuario): void
    {
        $repo = new OrdenCarWashRepository();
        $ordenes = $repo->ordenesPorDocumento(strtoupper($tipoDocumento), $idDocumento, $idEmpresa);
        if (!$ordenes) return;

        $svc = new self($repo, new OrdenCarWashRules(), new LogSistemaService());
        $db  = Database::getConnection();
        foreach ($ordenes as $idOrden) {
            $sp = $db->inTransaction();
            if ($sp) $db->exec('SAVEPOINT sp_cw_repone');
            try {
                $cab = $repo->find($idOrden, $idEmpresa);
                if (!$cab) {
                    if ($sp) $db->exec('RELEASE SAVEPOINT sp_cw_repone');
                    continue;
                }
                // Idempotente: si la orden ya tiene su salida, no se duplica.
                if (!$repo->tieneMovimientosInventario($idOrden, $idEmpresa)) {
                    $svc->aplicarSalidaInventario(
                        $idOrden, $idEmpresa, $idUsuario, $repo->getDetalles($idOrden, $idEmpresa),
                        (int) ($cab['id_establecimiento'] ?? 0), (int) ($cab['id_bodega'] ?? 0),
                        (string) ($cab['numero_orden'] ?? ''), false, true
                    );
                }
                // De vuelta a borrador (el historial de Facturación conserva el documento anulado).
                if ($repo->existeTablaDocumentos()) {
                    $repo->liberarDocumento($idOrden, $idEmpresa, $idUsuario);
                }
                $svc->logService->registrar($idUsuario, $idEmpresa, 'REPONER_ORDEN_CARWASH_DOC_ANULADO', 'carwash_ordenes', $idOrden,
                    ['tipo_documento' => $cab['tipo_documento'] ?? null, 'id_documento' => $cab['id_documento'] ?? null, 'estado' => $cab['estado'] ?? null],
                    ['estado' => 'borrador', 'inventario' => 'salida de la orden repuesta']);
                if ($sp) $db->exec('RELEASE SAVEPOINT sp_cw_repone');
            } catch (\Throwable $e) {
                if ($sp) $db->exec('ROLLBACK TO SAVEPOINT sp_cw_repone');
                error_log("[CarWash] No se pudo reponer el inventario de la orden {$idOrden} al anular {$tipoDocumento} {$idDocumento}: " . $e->getMessage());
            }
        }
    }

    /** ¿El establecimiento exige stock positivo? (misma lectura que factura/recibo). */
    private function soloStockPositivo(int $idEstablecimiento): bool
    {
        return \App\Helpers\Booleano::es($this->configEstablecimiento($idEstablecimiento)['factura_solo_stock_positivo'] ?? false);
    }

    /**
     * La bodega es OBLIGATORIA en las líneas de productos que descuentan inventario
     * (inventariables y no-servicio). Los servicios e ítems libres no la requieren.
     * Si el establecimiento no trabaja con inventario, no se exige nada.
     */
    private function validarBodegasLineas(array $detalles, int $idBodegaDefault, int $idEmpresa, int $idEstablecimiento): void
    {
        if ($idEstablecimiento <= 0) return;
        try {
            $estConfig = (new \App\repositories\modulos\EmpresaRepository())->getEstablecimientoConfig($idEstablecimiento);
        } catch (\Throwable $e) {
            return;
        }
        // Se guarda como texto 'true'/'false': sin Booleano::es(), 'false' contaba como activo.
        if (!\App\Helpers\Booleano::es($estConfig['facturacion_inventario'] ?? false)) return;

        $prodRepo = new \App\repositories\modulos\ProductoRepository();
        foreach ($detalles as $d) {
            $idProd = (int) ($d['id_producto'] ?? 0);
            $cant   = (float) ($d['cantidad'] ?? 0);
            if ($idProd <= 0 || $cant <= 0) continue;

            $bodega = $idBodegaDefault ?: (int) ($d['id_bodega'] ?? 0);
            if ($bodega > 0) continue;

            $info  = $prodRepo->getInfoControlInventario($idProd, $idEmpresa);
            $esInv = !empty($info['inventariable']) && (($info['tipo_produccion'] ?? '01') !== '02');
            if ($esInv) {
                throw new Exception('Seleccione la bodega para el producto "' . trim((string) ($d['descripcion'] ?? '')) . '".');
            }
        }
    }

    /**
     * Aplica la configuración de facturación del establecimiento de la orden (ítems libres,
     * lote, caducidad y NUP obligatorios), con las mismas reglas que Factura de Venta.
     */
    private function validarConfiguracionFacturacion(array $detalles, int $idEmpresa, int $idEstablecimiento): void
    {
        $estConfig = $this->configEstablecimiento($idEstablecimiento);
        if (!$estConfig) return;
        $prodRepo = new \App\repositories\modulos\ProductoRepository();
        foreach ($detalles as &$d) {
            if (!empty($d['id_producto'])) {
                $info = $prodRepo->getInfoControlInventario((int) $d['id_producto'], $idEmpresa);
                $d['inventariable']   = $info['inventariable'] ?? false;
                $d['tipo_produccion'] = $info['tipo_produccion'] ?? '';
            }
        }
        unset($d);
        $this->rules->validarConfiguracionFacturacion($detalles, $estConfig);
    }

    // ─── Lecturas ─────────────────────────────────────────────────────────────

    public function getListado(int $idEmpresa, string $buscar, int $page, int $perPage, string $ordenCol, string $ordenDir, ?int $idUsuarioFiltro): array
    {
        return $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro);
    }

    /** Búsqueda libre dentro de las órdenes (servicios/productos y novedades) — pestaña Detalles del buscador. */
    public function buscarEnDetalles(int $idEmpresa, string $q, ?int $idUsuario = null, int $limit = 50): array
    {
        return $this->repository->buscarEnDetalles($idEmpresa, $q, $idUsuario, $limit);
    }

    public function getTablero(int $idEmpresa, ?int $idUsuarioFiltro): array
    {
        return $this->repository->getTablero($idEmpresa, $idUsuarioFiltro);
    }

    public function buscarVehiculos(int $idEmpresa, string $q): array
    {
        return $this->repository->buscarVehiculos($idEmpresa, $q);
    }

    public function getDetalleCompleto(int $id, int $idEmpresa): ?array
    {
        $cab = $this->repository->find($id, $idEmpresa);
        if (!$cab) return null;
        $cab['detalles']  = $this->repository->getDetalles($id, $idEmpresa);
        $cab['novedades'] = $this->repository->getNovedades($id, $idEmpresa);
        $cab['info_adicional'] = $this->decodeInfoAdicional($cab['info_adicional'] ?? null);
        $cab['documentos'] = $this->repository->getDocumentos($id, $idEmpresa);
        $cab['documento_vigente'] = self::aBool($cab['documento_vigente'] ?? null);
        $cab['cliente_activo'] = self::aBool($cab['cliente_activo'] ?? null) === true;
        $cab['puede_facturar'] = $this->puedeFacturar($cab);
        $cab['forma_pago_sri'] = $this->resolverFormaPagoSri($cab);
        $cab['editable'] = $this->esEditable($cab);
        $cab['mantenimientos'] = $this->mantenimientosOrden($cab); // PDF y correo
        return $cab;
    }

    /**
     * Productos similares con saldo en la bodega de la orden, para ofrecerlos cuando el
     * producto elegido no tiene stock. La lógica vive en ProductosSimilaresService (la
     * comparten Facturas de Venta y Car-Wash); aquí solo se indica que el consumo de la
     * propia orden (si se está editando) no cuenta para el saldo.
     */
    public function productosSimilares(int $idProducto, int $idEmpresa, int $idBodega, ?int $idOrden, int $limite = 8, bool $conEquivalentes = true, bool $conSimilares = true): array
    {
        return (new ProductosSimilaresService())->buscar($idProducto, $idEmpresa, $idBodega, $idOrden ?: null, self::REF_TIPO, $limite, $conEquivalentes, $conSimilares);
    }

    /**
     * Saldo de varios productos en la bodega de la orden (id_producto => saldo), con la
     * misma regla que el buscador del detalle: lo que ya consumió esta orden no resta.
     * Se usa al reabrir una orden guardada y al cambiar su bodega. Productos sin
     * movimientos en la bodega salen con 0.
     */
    public function saldosProductos(array $idProductos, int $idEmpresa, int $idBodega, ?int $idOrden): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $idProductos), fn ($i) => $i > 0)));
        if ($idBodega <= 0 || !$ids) return [];
        $ids = array_slice($ids, 0, 500);
        $stock = (new \App\repositories\modulos\InventarioRepository())->getStockActualPorProductos(
            $ids, $idBodega, $idEmpresa,
            $idOrden ?: null, $idOrden ? self::REF_TIPO : null
        );
        $res = [];
        foreach ($ids as $id) $res[$id] = round((float) ($stock[$id] ?? 0), 2);
        return $res;
    }

    /**
     * Forma de pago SRI del documento que se emite desde la orden. Misma cascada que
     * Factura de Venta, el POS y la carga de facturas (ver PosVentaService::resolverCodigoSriPago):
     *   1. la forma de pago SRI de la ficha del CLIENTE (clientes.id_forma_pago_sri);
     *   2. la de la CONFIGURACIÓN DE FACTURACIÓN del establecimiento de la orden
     *      (empresa_establecimiento.id_forma_pago_sri_def);
     *   3. '01' (sin utilización del sistema financiero).
     * Es un dato fiscal: lo resuelve el servidor, no se toma de la pantalla.
     *
     * @return array{codigo:string, nombre:string, origen:string}
     */
    private function resolverFormaPagoSri(array $orden): array
    {
        $fp = new \App\models\FormaPagoSri();
        $codigo = null; $origen = '';
        if (!empty($orden['id_cliente'])) {
            $codigo = $fp->getCodigoPorId((int) ($orden['cliente_id_forma_pago_sri'] ?? 0));
            if ($codigo !== null) $origen = 'cliente';
        }
        if ($codigo === null) {
            $cfg = $this->configEstablecimiento((int) ($orden['id_establecimiento'] ?? 0));
            $codigo = $fp->getCodigoPorId((int) ($cfg['id_forma_pago_sri_def'] ?? 0));
            if ($codigo !== null) $origen = 'configuración de facturación';
        }
        if ($codigo === null) { $codigo = '01'; $origen = 'por defecto'; }

        static $nombres = null;
        if ($nombres === null) {
            $nombres = [];
            foreach ($this->repository->getFormasPago() as $f) { $nombres[(string) $f['codigo']] = (string) $f['nombre']; }
        }
        return ['codigo' => $codigo, 'nombre' => $nombres[$codigo] ?? '', 'origen' => $origen];
    }

    /**
     * Historial de órdenes por vehículo o por cliente (pestaña Historial del modal), con el
     * mismo desglose que Vehículos → Transacciones: las líneas (servicios/productos) de cada
     * orden y, para un vehículo concreto, su próxima cita pendiente.
     *
     * @return array{ordenes: array, proxima_cita: ?string}
     */
    public function getHistorial(int $idEmpresa, string $modo, string $q, ?int $idVehiculo, ?int $idCliente, ?int $idUsuarioFiltro): array
    {
        $modo    = $modo === 'cliente' ? 'cliente' : 'vehiculo';
        $ordenes = $this->repository->getHistorial($idEmpresa, $modo, $q, $idVehiculo, $idCliente, $idUsuarioFiltro, 500);
        $lineas  = $this->repository->getLineasPorOrdenes(array_column($ordenes, 'id'), $idEmpresa);
        foreach ($ordenes as &$o) {
            $o['lineas'] = $lineas[(int) $o['id']] ?? [];
        }
        unset($o);

        // Próxima cita: la más cercana de hoy en adelante (mismo cálculo que Vehículos).
        $proxima = null;
        if ($modo === 'vehiculo' && $idVehiculo) {
            $hoy = date('Y-m-d');
            foreach ((new CarWashRecordatorioService())->citasVehiculo($idVehiculo, $idEmpresa, $idUsuarioFiltro) as $c) {
                $f = substr((string) $c['proxima_cita'], 0, 10);
                if ($f >= $hoy && ($proxima === null || $f < $proxima)) $proxima = $f;
            }
        }
        return ['ordenes' => $ordenes, 'proxima_cita' => $proxima];
    }

    /** Solo se puede asignar (y facturar a) un cliente activo y no eliminado de la empresa. */
    private function validarClienteActivo(int $idCliente, int $idEmpresa): void
    {
        if (!$this->repository->clienteActivo($idCliente, $idEmpresa)) {
            throw new Exception('El cliente seleccionado está inactivo o eliminado. Solo se puede facturar a clientes activos: actívelo en Clientes o elija otro.');
        }
    }

    private static function aBool($v): ?bool
    {
        if ($v === null) return null;
        return $v === true || $v === 't' || $v === 'true' || $v === 1 || $v === '1';
    }

    /**
     * Una orden facturada queda bloqueada mientras su documento siga vigente. Si la factura o el
     * recibo se ANULÓ o ELIMINÓ en su módulo, la orden se libera: se puede corregir y volver a
     * facturar (el documento anterior queda en el historial de Facturación).
     * Las órdenes migradas del sistema anterior pueden estar facturadas sin documento enlazado
     * (el documento no existe en el sistema nuevo): siguen bloqueadas.
     */
    private function documentoLiberado(array $cab): bool
    {
        return !empty($cab['id_documento']) && self::aBool($cab['documento_vigente'] ?? null) === false;
    }

    private function esEditable(array $cab): bool
    {
        if (($cab['estado'] ?? '') === 'anulado') return false;
        if ($this->documentoLiberado($cab)) return true;
        return empty($cab['id_documento']) && ($cab['estado'] ?? 'borrador') !== 'facturado';
    }

    private function puedeFacturar(array $cab): bool
    {
        return $this->esEditable($cab);
    }

    /**
     * Placa, marca y modelo que guarda la cabecera: copia del vehículo elegido (id_vehiculo),
     * leída de la base. Antes se tomaban tal cual de la pantalla, y un dato viejo que el
     * navegador arrastraba (el último vehículo creado) pisó la placa de varias órdenes en
     * borrador al editarlas. Si el vehículo ya no existe (orden migrada cuyo vehículo se
     * eliminó) se conserva lo enviado.
     */
    private function datosVehiculo(int $idVehiculo, int $idEmpresa, array $data): array
    {
        $v = $this->repository->getVehiculo($idVehiculo, $idEmpresa);
        return [
            'placa'  => $v ? ($v['placa'] ?? null)  : ($data['placa'] ?? null),
            'marca'  => $v ? ($v['marca'] ?? null)  : ($data['marca'] ?? null),
            'modelo' => $v ? ($v['modelo'] ?? null) : ($data['modelo'] ?? null),
        ];
    }

    // ─── Crear ────────────────────────────────────────────────────────────────

    /**
     * Quita las filas sin descripción: no se guardan, aunque traigan cantidad o precio. Así
     * tampoco cuentan para bodegas, stock ni salida de inventario.
     */
    private function sinFilasVacias(array $data): array
    {
        $data['detalles'] = array_values(array_filter(
            is_array($data['detalles'] ?? null) ? $data['detalles'] : [],
            fn($d) => is_array($d) && trim((string) ($d['descripcion'] ?? '')) !== ''
        ));
        return $data;
    }

    public function crear(array $data): int
    {
        $data = $this->sinFilasVacias($data);
        $this->rules->validarCreacion($data);

        $idEmpresa = (int) $data['id_empresa'];
        $idUsuario = (int) $data['id_usuario'];
        if (!empty($data['id_cliente'])) {
            $this->validarClienteActivo((int) $data['id_cliente'], $idEmpresa);
        }

        // Ambiente vigente de la EMPRESA, leído de la base. Antes salía de empresa_config, que
        // store() nunca envía: toda orden quedaba en pruebas ('1') aunque la empresa estuviera
        // en producción.
        $tipoAmbiente  = $this->repository->ambienteEmpresa($idEmpresa);
        $idEstab       = (int) ($data['id_establecimiento'] ?? 0);
        $idPunto       = (int) ($data['id_punto_emision'] ?? 0);
        $secuencial    = str_pad((string) $data['secuencial'], 9, '0', STR_PAD_LEFT);

        if ($this->repository->existeSecuencial($idEmpresa, $idEstab, $idPunto, $secuencial, $tipoAmbiente)) {
            throw new \Exception(\App\Services\SecuencialService::mensajeRepetido($idPunto, $idEmpresa, 'Ordenes car-wash', $secuencial, $data['fecha_ingreso'] ?? null));
        }

        $numeroOrden = ($data['establecimiento'] ?? '') . '-' . ($data['punto_emision'] ?? '') . '-' . $secuencial;

        $db = Database::getConnection();
        try {
            $db->beginTransaction();

            $cabecera = [
                'id_empresa'        => $idEmpresa,
                'id_establecimiento'=> $idEstab ?: null,
                'id_punto_emision'  => $idPunto ?: null,
                'establecimiento'   => $data['establecimiento'] ?? null,
                'punto_emision'     => $data['punto_emision'] ?? null,
                'secuencial'        => $secuencial,
                'tipo_ambiente'     => $tipoAmbiente,
                'numero_orden'      => $numeroOrden,
                'id_vehiculo'       => (int) $data['id_vehiculo'],
                'id_cliente'        => empty($data['id_cliente']) ? null : (int) $data['id_cliente'],
                'id_bodega'         => empty($data['id_bodega']) ? null : (int) $data['id_bodega'],
            ] + $this->datosVehiculo((int) $data['id_vehiculo'], $idEmpresa, $data) + [
                'kilometraje'       => ($data['kilometraje'] ?? '') === '' ? null : (int) $data['kilometraje'],
                'nivel_combustible' => $data['nivel_combustible'] ?? null,
                'fecha_ingreso'     => $data['fecha_ingreso'],
                'novedades_texto'   => $data['novedades_texto'] ?? null,
                'observaciones'     => $data['observaciones'] ?? null,
                'info_adicional'    => $this->encodeInfoAdicional($data['info_adicional'] ?? []),
                'proxima_cita'      => empty($data['proxima_cita']) ? null : $data['proxima_cita'],
                'estado'            => 'borrador',
                'subtotal'          => 0,
                'descuento'         => 0,
                'iva'               => 0,
                'total'             => 0,
                'created_by'        => $idUsuario,
                'updated_by'        => $idUsuario,
            ];
            if ($this->repository->tieneColumnaCondiciones()) {
                // Mismo saneamiento que las Condiciones de la Proforma (solo etiquetas de formato).
                $cabecera['condiciones_html'] = \App\Rules\modulos\ProformaRules::sanitizarCondiciones($data['condiciones_html'] ?? null);
            }
            if ($this->repository->tieneColumnaReporteSalida()) {
                $cabecera['reporte_salida_html'] = \App\Rules\modulos\ProformaRules::sanitizarCondiciones($data['reporte_salida_html'] ?? null);
            }
            $idOrden = $this->repository->create($cabecera);

            $tot = $this->guardarLineas($idOrden, $idEmpresa, $data, $this->modoIvaEstablecimiento($idEstab));

            $this->repository->updateTotales($idOrden, $idEmpresa, $tot['subtotal'], $tot['descuento'], $tot['iva'], $tot['total']);
            $cabecera = array_merge($cabecera, $tot);

            // Salida de inventario: los productos se consumen al realizar el servicio.
            // Valida bodega por línea y stock según la config (rollback si algo falla).
            $this->validarBodegasLineas($data['detalles'], (int) ($data['id_bodega'] ?? 0), $idEmpresa, $idEstab);
            $this->validarConfiguracionFacturacion($data['detalles'], $idEmpresa, $idEstab);
            $this->aplicarSalidaInventario(
                $idOrden, $idEmpresa, $idUsuario, $data['detalles'],
                $idEstab, (int) ($data['id_bodega'] ?? 0), $numeroOrden, false
            );

            // Mantenimientos (aceite de motor, de caja…) marcados en la pestaña Mantenimiento.
            if (isset($data['mantenimientos']) && is_array($data['mantenimientos'])) {
                $this->mantenimientoService()->aplicarDesdeOrden(
                    $idOrden, $idEmpresa, $idUsuario, (int) $data['id_vehiculo'], $cabecera['kilometraje'],
                    (string) $data['fecha_ingreso'], $data['mantenimientos'], !empty($data['puede_configurar_mant'])
                );
            }

            $this->logService->registrar($idUsuario, $idEmpresa, 'CREAR_ORDEN_CARWASH', 'carwash_ordenes', $idOrden, null, $cabecera);

            $db->commit();
            return $idOrden;
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    // ─── Actualizar ───────────────────────────────────────────────────────────

    public function actualizar(int $id, int $idEmpresa, array $data): void
    {
        $data = $this->sinFilasVacias($data);
        $this->rules->validarCreacion($data);

        $cab = $this->repository->find($id, $idEmpresa);
        if (!$cab) {
            throw new Exception("Orden no encontrada.");
        }
        if (($cab['estado'] ?? '') === 'anulado') {
            throw new Exception("No se puede editar una orden anulada.");
        }
        if (!$this->esEditable($cab)) {
            throw new Exception("No se puede editar una orden que ya generó un documento vigente ("
                . ($cab['numero_documento'] ?? '') . "). Anule primero el documento.");
        }
        // Solo se exige al CAMBIAR de cliente: una orden cuyo cliente se desactivó después
        // puede seguir editándose (lo que no puede es facturarse, ver generarDocumento).
        if (!empty($data['id_cliente']) && (int) $data['id_cliente'] !== (int) ($cab['id_cliente'] ?? 0)) {
            $this->validarClienteActivo((int) $data['id_cliente'], $idEmpresa);
        }

        $idUsuario = (int) $data['id_usuario'];
        $db = Database::getConnection();
        try {
            $db->beginTransaction();

            $this->repository->limpiarLineas($id, $idEmpresa);
            $tot = $this->guardarLineas($id, $idEmpresa, $data, $this->modoIvaEstablecimiento((int) ($data['id_establecimiento'] ?? $cab['id_establecimiento'] ?? 0)));

            $this->repository->updateCabecera($id, $idEmpresa, [
                'id_vehiculo'       => (int) $data['id_vehiculo'],
                'id_cliente'        => empty($data['id_cliente']) ? null : (int) $data['id_cliente'],
                'id_bodega'         => empty($data['id_bodega']) ? null : (int) $data['id_bodega'],
            ] + $this->datosVehiculo((int) $data['id_vehiculo'], $idEmpresa, $data) + [
                'kilometraje'       => ($data['kilometraje'] ?? '') === '' ? null : (int) $data['kilometraje'],
                'nivel_combustible' => $data['nivel_combustible'] ?? null,
                'fecha_ingreso'     => $data['fecha_ingreso'],
                // La pantalla no edita estos dos campos: se conservan (p. ej. la nota de las
                // órdenes migradas). Antes se enviaban vacíos y se borraban al editar.
                'novedades_texto'   => $data['novedades_texto'] ?? ($cab['novedades_texto'] ?? null),
                'observaciones'     => $data['observaciones'] ?? ($cab['observaciones'] ?? null),
                'info_adicional'    => $this->encodeInfoAdicional($data['info_adicional'] ?? []),
                'proxima_cita'      => empty($data['proxima_cita']) ? null : $data['proxima_cita'],
                'subtotal'          => $tot['subtotal'],
                'descuento'         => $tot['descuento'],
                'iva'               => $tot['iva'],
                'total'             => $tot['total'],
                'updated_by'        => $idUsuario,
                'updated_at'        => date('Y-m-d H:i:s'),
            ] + ($this->repository->tieneColumnaCondiciones()
                ? ['condiciones_html' => \App\Rules\modulos\ProformaRules::sanitizarCondiciones($data['condiciones_html'] ?? null)]
                : []
            ) + ($this->repository->tieneColumnaReporteSalida()
                ? ['reporte_salida_html' => \App\Rules\modulos\ProformaRules::sanitizarCondiciones($data['reporte_salida_html'] ?? null)]
                : []
            ) + ($this->documentoLiberado($cab) && $this->repository->existeTablaDocumentos() ? [
                // Su factura/recibo se anuló: la orden vuelve a borrador para re-facturarla.
                // El documento anterior queda en el historial de Facturación.
                'estado'           => 'borrador',
                'tipo_documento'   => null,
                'id_documento'     => null,
                'numero_documento' => null,
            ] : []));

            // Inventario: se revierte la salida anterior y se vuelve a aplicar con las líneas nuevas.
            $this->validarBodegasLineas($data['detalles'], (int) ($data['id_bodega'] ?? 0), $idEmpresa, (int) ($data['id_establecimiento'] ?? $cab['id_establecimiento'] ?? 0));
            $this->validarConfiguracionFacturacion($data['detalles'], $idEmpresa, (int) ($data['id_establecimiento'] ?? $cab['id_establecimiento'] ?? 0));
            $this->revertirInventario($id, $idEmpresa, $idUsuario,
                !$this->soloStockPositivo((int) ($data['id_establecimiento'] ?? $cab['id_establecimiento'] ?? 0)));
            $this->aplicarSalidaInventario(
                $id, $idEmpresa, $idUsuario, $data['detalles'],
                (int) ($data['id_establecimiento'] ?? $cab['id_establecimiento'] ?? 0),
                (int) ($data['id_bodega'] ?? 0),
                (string) ($cab['numero_orden'] ?? ''), true
            );

            // Mantenimientos: los de la pestaña; si no llegaron pero cambió el vehículo, los
            // cambios que la orden había registrado en el vehículo anterior se dan de baja.
            $km = ($data['kilometraje'] ?? '') === '' ? null : (int) $data['kilometraje'];
            $mant = isset($data['mantenimientos']) && is_array($data['mantenimientos']) ? $data['mantenimientos'] : null;
            if ($mant !== null || (int) $data['id_vehiculo'] !== (int) ($cab['id_vehiculo'] ?? 0)) {
                $this->mantenimientoService()->aplicarDesdeOrden(
                    $id, $idEmpresa, $idUsuario, (int) $data['id_vehiculo'], $km,
                    (string) $data['fecha_ingreso'], $mant ?? [], !empty($data['puede_configurar_mant'])
                );
            }

            $this->logService->registrar($idUsuario, $idEmpresa, 'ACTUALIZAR_ORDEN_CARWASH', 'carwash_ordenes', $id, $cab, $data);

            $db->commit();
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    // ─── Reporte de salida ────────────────────────────────────────────────────

    /** ¿Ya se ejecutó el SQL del Reporte de salida? Sin él la pestaña avisa y no deja escribir. */
    public function reporteSalidaDisponible(): bool
    {
        return $this->repository->tieneColumnaReporteSalida();
    }

    /**
     * Guarda solo el Reporte de salida (trabajos realizados, recomendaciones y lo que se debe
     * hacer en la próxima cita). A diferencia del resto de la orden, se puede completar aunque
     * ya esté facturada: es información para el cliente, no cambia el documento emitido. Una
     * orden anulada no se toca.
     */
    public function guardarReporteSalida(int $id, int $idEmpresa, int $idUsuario, ?string $html): void
    {
        if (!$this->repository->tieneColumnaReporteSalida()) {
            throw new Exception('Falta ejecutar el SQL del Reporte de salida (database/migrations/20261029_carwash_reporte_salida.sql).');
        }
        $db = Database::getConnection();
        try {
            $db->beginTransaction();
            // Candado de la fila: dos guardados a la vez quedan en fila y se audita el valor real.
            $estado = $this->repository->bloquearEstado($id, $idEmpresa);
            if ($estado === null) throw new Exception('Orden no encontrada.');
            if ($estado === 'anulado') throw new Exception('No se puede modificar una orden anulada.');

            $cab   = $this->repository->find($id, $idEmpresa);
            $nuevo = \App\Rules\modulos\ProformaRules::sanitizarCondiciones($html);
            $this->repository->updateReporteSalida($id, $idEmpresa, $nuevo, $idUsuario);
            $this->logService->registrar($idUsuario, $idEmpresa, 'ACTUALIZAR_REPORTE_SALIDA_CARWASH', 'carwash_ordenes', $id,
                ['reporte_salida_html' => $cab['reporte_salida_html'] ?? null], ['reporte_salida_html' => $nuevo]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    // ─── Mantenimientos de una orden ya facturada ─────────────────────────────

    /**
     * Guarda solo la pestaña Mantenimiento. Como el Reporte de salida, se puede completar
     * aunque la orden ya esté facturada (no cambia el documento emitido); no en una anulada.
     * Usa el vehículo, el km y la fecha guardados en la orden.
     */
    public function guardarMantenimientos(int $id, int $idEmpresa, int $idUsuario, array $items, bool $puedeConfigurar): void
    {
        if (!$this->mantenimientoService()->disponible()) {
            throw new Exception('Falta aplicar el SQL de mantenimientos (database/migrations/20261030_vehiculos_mantenimientos.sql).');
        }
        $db = Database::getConnection();
        try {
            $db->beginTransaction();
            $estado = $this->repository->bloquearEstado($id, $idEmpresa);
            if ($estado === null) throw new Exception('Orden no encontrada.');
            if ($estado === 'anulado') throw new Exception('No se puede modificar una orden anulada.');
            $cab = $this->repository->find($id, $idEmpresa);
            $km  = ($cab['kilometraje'] ?? null) === null ? null : (int) $cab['kilometraje'];
            $this->mantenimientoService()->aplicarDesdeOrden(
                $id, $idEmpresa, $idUsuario, (int) $cab['id_vehiculo'], $km, (string) $cab['fecha_ingreso'], $items, $puedeConfigurar
            );
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /** Mantenimientos de la orden para el PDF y el correo (lo hecho en ella y los próximos cambios). */
    public function mantenimientosOrden(array $orden): array
    {
        return $this->mantenimientoService()->resumenOrden((int) ($orden['id'] ?? 0), (int) ($orden['id_vehiculo'] ?? 0), (int) ($orden['id_empresa'] ?? 0));
    }

    // ─── Cambio de estado ─────────────────────────────────────────────────────

    public function cambiarEstado(int $id, int $idEmpresa, int $idUsuario, string $nuevoEstado): void
    {
        $this->rules->validarEstado($nuevoEstado);

        $cab = $this->repository->find($id, $idEmpresa);
        if (!$cab) {
            throw new Exception("Orden no encontrada.");
        }
        $actual = (string) ($cab['estado'] ?? '');
        if ($actual === $nuevoEstado) {
            return;
        }
        if ($actual === 'facturado' || !empty($cab['id_documento'])) {
            throw new Exception("La orden ya fue facturada; su estado no puede cambiarse manualmente.");
        }
        if ($nuevoEstado === 'facturado') {
            throw new Exception("El estado 'facturado' se asigna automáticamente al generar el documento.");
        }

        $setEntrega = ($nuevoEstado === 'terminado' && empty($cab['fecha_entrega']));

        $db = Database::getConnection();
        try {
            $db->beginTransaction();
            if ($this->repository->bloquearEstado($id, $idEmpresa) !== $actual) {
                throw new Exception("La orden cambió de estado mientras se procesaba. Vuelva a abrirla.");
            }
            $this->repository->updateEstado($id, $idEmpresa, $nuevoEstado, $idUsuario, $setEntrega);

            // Anular devuelve al stock lo que consumió la orden; reactivarla lo vuelve a
            // descontar. Antes solo cambiaba el estado y la orden anulada seguía consumiendo
            // stock hasta que alguien la eliminara. Reactivar es idempotente: una orden anulada
            // antes de este cambio todavía tiene su salida viva y no se descuenta otra vez.
            // Los mantenimientos que registró la orden salen al anularla y vuelven si se reactiva.
            if ($nuevoEstado === 'anulado') {
                $this->mantenimientoService()->darDeBajaPorOrden($id, $idEmpresa, $idUsuario, true);
            } elseif ($actual === 'anulado') {
                $this->mantenimientoService()->restaurarPorOrden($id, $idEmpresa, $idUsuario);
            }

            if ($nuevoEstado === 'anulado') {
                $this->revertirInventario($id, $idEmpresa, $idUsuario);
            } elseif ($actual === 'anulado' && !$this->repository->tieneMovimientosInventario($id, $idEmpresa)) {
                $idEstab = (int) ($cab['id_establecimiento'] ?? 0);
                $this->aplicarSalidaInventario(
                    $id, $idEmpresa, $idUsuario, $this->repository->getDetalles($id, $idEmpresa),
                    $idEstab, (int) ($cab['id_bodega'] ?? 0), (string) ($cab['numero_orden'] ?? ''),
                    false, !$this->soloStockPositivo($idEstab)
                );
            }
            $this->logService->registrar($idUsuario, $idEmpresa, 'CAMBIAR_ESTADO_ORDEN_CARWASH', 'carwash_ordenes', $id,
                ['estado' => $actual], ['estado' => $nuevoEstado]);
            $db->commit();
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    // ─── Eliminar ─────────────────────────────────────────────────────────────

    public function eliminar(int $id, int $idEmpresa, int $idUsuario): void
    {
        $cab = $this->repository->find($id, $idEmpresa);
        if (!$cab) {
            throw new Exception("Orden no encontrada.");
        }
        if ((!empty($cab['id_documento']) || ($cab['estado'] ?? '') === 'facturado') && !$this->documentoLiberado($cab)) {
            throw new Exception("No se puede eliminar una orden que ya generó un documento. Anule primero el documento.");
        }

        $db = Database::getConnection();
        try {
            $db->beginTransaction();
            // Devolver al stock lo que la orden había consumido.
            $this->revertirInventario($id, $idEmpresa, $idUsuario);
            // Los mantenimientos que registró la orden se quitan (vuelve el próximo cambio anterior).
            $this->mantenimientoService()->darDeBajaPorOrden($id, $idEmpresa, $idUsuario, false);
            $this->repository->eliminar($id, $idEmpresa, $idUsuario);
            $this->logService->registrar($idUsuario, $idEmpresa, 'ELIMINAR_ORDEN_CARWASH', 'carwash_ordenes', $id, $cab, null);
            $db->commit();
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    // ─── Generar documento de venta (Factura / Recibo) ───────────────────────

    /**
     * Genera un documento de venta (FACTURA o RECIBO) a partir de la orden,
     * reutilizando FacturaVentaService / ReciboVentaService. La orden solo arma el
     * payload; inventario, XML/SRI y asiento contable los maneja cada service.
     *
     * @return array{tipo:string,id_documento:int,numero_documento:string}
     */
    public function generarDocumento(int $idOrden, int $idEmpresa, int $idUsuario, string $tipo, array $extra, array $empresaConfig): array
    {
        $tipo  = strtoupper($tipo);
        $orden = $this->getDetalleCompleto($idOrden, $idEmpresa);
        if (!$orden) {
            throw new Exception('Orden no encontrada.');
        }
        $this->rules->validarGeneracionDocumento($orden, $tipo, $extra);
        // Estado del cliente leído en este momento (pudo desactivarse después de guardar la orden).
        $this->validarClienteActivo((int) $orden['id_cliente'], $idEmpresa);
        // Configuración de facturación vigente (pudo cambiar desde que se guardó la orden).
        $this->validarConfiguracionFacturacion(array_map(
            fn($d) => $d + ['caducidad' => $d['fecha_caducidad'] ?? null],
            $orden['detalles'] ?? []
        ), $idEmpresa, (int) ($orden['id_establecimiento'] ?? 0));

        $detalles = $orden['detalles'] ?? [];
        if (empty($detalles)) {
            throw new Exception('La orden no tiene servicios ni productos.');
        }

        $idPunto = (int) ($orden['id_punto_emision'] ?? 0);
        $idEstab = (int) ($orden['id_establecimiento'] ?? 0);
        if ($idPunto <= 0) {
            throw new Exception('La orden no tiene punto de emisión para numerar el documento.');
        }
        $estCod   = (string) ($orden['establecimiento'] ?? '');
        $puntoCod = (string) ($orden['punto_emision'] ?? '');
        // Forma de pago SRI: cliente → configuración de facturación → '01' (no se pide en pantalla).
        $formaPago = (string) ($orden['forma_pago_sri']['codigo'] ?? '01');
        // La bodega de la orden (cabecera) manda; si no, la que venga en la emisión.
        $idBodegaExtra = (int) ($orden['id_bodega'] ?? 0) ?: (int) ($extra['id_bodega'] ?? 0);

        // Tarifa de IVA de cada línea: la que se guardó en la orden (id y % de la línea). Solo
        // si la línea no la tiene se cae al producto y, al final, al porcentaje. Antes mandaba
        // la del producto y el documento podía salir con un total distinto al de la orden.
        $validas = []; $tarifas = [];
        foreach ($detalles as $k => $d) {
            if ((float) $d['cantidad'] <= 0) continue;
            $pctLinea = (float) ($d['porcentaje_iva'] ?? 0);
            $tar = null;
            if (!empty($d['id_tarifa_iva'])) $tar = $this->repository->getTarifaIvaById((int) $d['id_tarifa_iva']);
            // La tarifa guardada no coincide con el % de la línea (dato viejo o tarifa editada):
            // manda el % con el que se cotizó la orden.
            if ($tar && abs((float) $tar['porcentaje_iva'] - $pctLinea) > 0.001) $tar = null;
            if (!$tar) $tar = $this->repository->getTarifaIvaByPorcentaje($pctLinea);
            if (!$tar && !empty($d['id_producto'])) $tar = $this->repository->getTarifaIvaProducto((int) $d['id_producto']);
            $tarifas[$k] = $tar;
            $validas[$k] = $d + [
                'porcentaje_iva' => $pctLinea,
                'grupo' => !empty($d['id_tarifa_iva']) ? (string) (int) $d['id_tarifa_iva'] : '',
            ];
        }
        if (empty($validas)) {
            throw new Exception('No hay líneas válidas para facturar.');
        }

        // MISMO cálculo que la orden (calcularLineas) y con el modo de IVA del establecimiento
        // DE LA ORDEN: antes se tomaba el del primer establecimiento de la empresa y, con modos
        // distintos entre establecimientos, el documento podía diferir de la orden en centavos.
        $empresaConfig = array_merge($empresaConfig, $this->configEstablecimiento($idEstab));
        $modoIva = IvaSubtotal::modo($empresaConfig);
        $calc = self::calcularLineas($validas, $modoIva);

        $det = []; $idBodega = 0;
        foreach ($validas as $k => $d) {
            $c   = $calc['lineas'][$k];
            $tar = $tarifas[$k];
            $pct    = $c['pct'];
            $codPct = $tar ? (string) $tar['codigo'] : '0';
            $idTar  = $tar ? (int) $tar['id'] : (!empty($d['id_tarifa_iva']) ? (int) $d['id_tarifa_iva'] : 0);

            // La bodega de la cabecera aplica a toda la orden (las líneas ya no eligen bodega).
            $bodegaLinea = $idBodegaExtra ?: (int) ($d['id_bodega'] ?? 0);
            if ($idBodega === 0 && $bodegaLinea > 0) $idBodega = $bodegaLinea;

            $esLibre = empty($d['id_producto']);
            $det[] = [
                'id_producto'               => $esLibre ? null : (int) $d['id_producto'],
                'id_bodega'                 => $bodegaLinea ?: null,
                // El XML SRI exige codigoPrincipal: sin él la factura sale con <codigoPrincipal/>
                // vacío y el SRI la devuelve. Los ítems libres toman el código del servicio que
                // se crea en el catálogo al emitir (crearServicioLibre).
                'codigo_principal'          => $esLibre ? null : ((string) ($d['producto_codigo'] ?? '') ?: null),
                // Lote / caducidad / NUP / unidad elegidos en la orden (configuración de facturación).
                'lote'                      => ($d['lote'] ?? '') !== '' ? $d['lote'] : null,
                'caducidad'                 => !empty($d['fecha_caducidad']) ? substr((string) $d['fecha_caducidad'], 0, 10) : null,
                'nup'                       => ($d['nup'] ?? '') !== '' ? $d['nup'] : null,
                'id_unidad_medida'          => !empty($d['id_unidad_medida']) ? (int) $d['id_unidad_medida'] : null,
                'descripcion'               => $d['descripcion'],
                'nombre'                    => $d['descripcion'],
                'cantidad'                  => $c['cantidad'],
                'precio_unitario'           => $c['precio'],
                'descuento'                 => $c['descuento'],
                'precio_total_sin_impuesto' => $c['base'],
                'id_tarifa_iva'             => $idTar,
                'codigo_porcentaje'         => $codPct,
                'es_libre'                  => $esLibre ? '1' : 0,
                'porcentaje_iva'            => $pct,
                'impuestos'                 => [[
                    'codigo_impuesto'   => '2',
                    'codigo_porcentaje' => $codPct,
                    'tarifa'            => $pct,
                    'base_imponible'    => $c['base'],
                    'valor'             => $c['iva'],
                ]],
            ];
        }

        $totalSinImp  = $calc['subtotal'];
        $totalDesc    = $calc['descuento'];
        $ivaTotal     = $calc['iva'];
        $importeTotal = $calc['total'];
        if ($idBodegaExtra > 0) $idBodega = $idBodegaExtra;

        // Garantía de exactitud: el documento debe salir con el MISMO total que la orden. Si
        // la orden guardada tiene otro total (se guardó con una versión anterior del cálculo),
        // se recalcula y se actualiza la orden con los importes exactos de sus líneas.
        $ordenDesactualizada = abs((float) ($orden['total'] ?? 0) - $importeTotal) > 0.001
            || abs((float) ($orden['subtotal'] ?? 0) - $totalSinImp) > 0.001
            || abs((float) ($orden['iva'] ?? 0) - $ivaTotal) > 0.001;

        // Info adicional del documento: la de la orden + placa y número de orden (como hacía el
        // sistema anterior), sin duplicar si el usuario ya los escribió.
        // Normalizada igual que al guardar (filas incompletas y tope de 300 del SRI): una orden
        // guardada antes puede traer textos largos que harían fallar el recibo (varchar 300).
        $infoAdicional = json_decode((string) $this->encodeInfoAdicional($orden['info_adicional'] ?? []), true) ?: [];
        $yaTiene = array_map(fn($ia) => mb_strtolower(trim((string) ($ia['nombre'] ?? ''))), $infoAdicional);
        if (!empty($orden['placa']) && !in_array('placa', $yaTiene, true)) {
            $infoAdicional[] = ['nombre' => 'Placa', 'valor' => (string) $orden['placa']];
        }
        if (!empty($orden['numero_orden']) && !in_array('orden n.', $yaTiene, true)) {
            $infoAdicional[] = ['nombre' => 'Orden N.', 'valor' => (string) $orden['numero_orden']];
        }
        // Próximo cambio de cada mantenimiento hecho en esta orden (p. ej. "Próximo cambio
        // Aceite de motor: 85.000 km"), para que el cliente lo vea en su factura/recibo.
        // Se deja sitio para el correo del cliente: el SRI acepta hasta 15 campos adicionales.
        foreach ($this->mantenimientosOrden($orden) as $m) {
            if (!$m['realizado'] || $m['proximo_km'] === null || count($infoAdicional) >= 14) continue;
            $nom = mb_substr('Próximo cambio ' . $m['servicio'], 0, 300);
            if (in_array(mb_strtolower($nom), $yaTiene, true)) continue;
            $infoAdicional[] = ['nombre' => $nom, 'valor' => VehiculoMantenimientoService::km($m['proximo_km'])];
        }
        // "Correo del cliente": UNA sola fila y con el correo VIGENTE del cliente, igual en
        // factura y recibo. La factura ya lo hacía (FacturaVentaService actualiza la fila),
        // pero el recibo guardaba lo que trajera la orden: un correo viejo si el cliente lo
        // cambió, o ninguno si la orden no tenía la fila (p. ej. órdenes migradas).
        $infoAdicional = array_values(array_filter($infoAdicional,
            fn($ia) => strcasecmp(trim((string) ($ia['nombre'] ?? '')), 'Correo del cliente') !== 0));
        $correoCliente = trim((string) ($orden['cliente_email'] ?? ''));
        if ($correoCliente !== '') {
            $infoAdicional[] = ['nombre' => 'Correo del cliente', 'valor' => $correoCliente];
        }

        // TODO el proceso va en UNA transacción: secuencial (su candado se libera solo al
        // COMMIT/ROLLBACK, CLAUDE.md §8) → devolver el inventario de la orden → crear el
        // documento → marcar la orden + historial. Si algo falla, el rollback deja la orden
        // exactamente como estaba (incluida su salida de inventario). Antes la emisión y el
        // marcado iban en transacciones separadas y, al fallar, se "restauraba" la salida de
        // la orden a mano sobre un rollback que ya la había conservado → descontaba dos veces.
        $db = Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) {
            $db->beginTransaction();
        }

        try {
            $tipoDocSec = ($tipo === 'FACTURA') ? 'Facturas de venta' : 'Recibos de venta';
            $sec = (new \App\Services\SecuencialService())->obtenerSiguienteSecuencial($idPunto, $tipoDocSec, date('Y-m-d'));
            $secuencial = $sec['formateado'];
            $numeroDoc  = $estCod . '-' . $puntoCod . '-' . $secuencial;

            $payload = [
                'id_empresa'          => $idEmpresa,
                'id_usuario'          => $idUsuario,
                'empresa_config'      => $empresaConfig,
                'id_establecimiento'  => $idEstab,
                'id_punto_emision'    => $idPunto,
                'establecimiento'     => $estCod,
                'punto_emision'       => $puntoCod,
                'secuencial'          => $secuencial,
                'fecha_emision'       => date('Y-m-d'),
                'id_cliente'          => (int) $orden['id_cliente'],
                'id_vendedor'         => null,
                'dias_credito'        => 0,
                'moneda'              => 'DOLAR',
                'observaciones'       => 'Generado desde orden car-wash ' . ($orden['numero_orden'] ?? ''),
                'id_bodega'           => $idBodega ?: null,
                'total_sin_impuestos' => $totalSinImp,
                'total_descuento'     => $totalDesc,
                'total_ice'           => 0,
                'propina'             => 0,
                'importe_total'       => $importeTotal,
                'detalles'            => $det,
                'pagos'               => [[
                    'forma_pago'    => $formaPago,
                    'total'         => $importeTotal,
                    'plazo'         => 0,
                    'unidad_tiempo' => 'dias',
                ]],
                'info_adicional'      => $infoAdicional,
            ];

            if ($ordenDesactualizada) {
                foreach ($validas as $k => $d) {
                    $this->repository->updateLineaImportes((int) $d['id'], $idEmpresa, $calc['lineas'][$k]['iva'], $calc['lineas'][$k]['total']);
                }
                $this->repository->updateTotales($idOrden, $idEmpresa, $totalSinImp, $totalDesc, $ivaTotal, $importeTotal);
            }

            // El documento hace su propia salida de inventario: primero devolvemos al stock
            // lo que consumió la orden, para no descontar dos veces.
            $this->revertirInventario($idOrden, $idEmpresa, $idUsuario);

            $svcFactura = null;
            if ($tipo === 'FACTURA') {
                $svcFactura = new FacturaVentaService(
                    new \App\repositories\modulos\FacturaVentaRepository(),
                    new \App\Rules\modulos\FacturaVentaRules(),
                    $this->logService
                );
                $idDoc = $svcFactura->crear($payload);
            } else {
                $payload['con_impuestos'] = true;
                $payload['estado']        = 'borrador';
                $payload['plazo']         = 0;
                $svc = new ReciboVentaService(
                    new \App\repositories\modulos\ReciboVentaRepository(),
                    new \App\Rules\modulos\ReciboVentaRules(),
                    $this->logService
                );
                $idDoc = $svc->crear($payload);
            }

            // Marcar la orden como facturada + historial de Facturación.
            $this->repository->marcarDocumentoGenerado($idOrden, $idEmpresa, $tipo, (int) $idDoc, $numeroDoc, $idUsuario);
            $this->repository->insertDocumento([
                'id_empresa'       => $idEmpresa,
                'id_orden'         => $idOrden,
                'tipo_documento'   => $tipo,
                'id_documento'     => (int) $idDoc,
                'numero_documento' => $numeroDoc,
                'fecha_emision'    => date('Y-m-d H:i:s'),
                'total'            => $importeTotal,
                'origen'           => 'sistema',
                'id_usuario'       => $idUsuario,
            ]);
            $this->logService->registrar($idUsuario, $idEmpresa, 'GENERAR_DOCUMENTO_CARWASH', 'carwash_ordenes', $idOrden,
                ['estado' => $orden['estado'] ?? '', 'id_documento' => $orden['id_documento'] ?? null],
                ['tipo_documento' => $tipo, 'id_documento' => $idDoc, 'numero_documento' => $numeroDoc]);

            if ($managedTransaction) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        // XML de la factura FUERA de la transacción: FacturaVentaService::crear() solo lo genera
        // cuando controla él la transacción; anidado aquí no lo hacía y la factura quedaba sin
        // XML (no se podía enviar al SRI). Si falla, la factura queda creada y el XML puede
        // regenerarse desde Facturas de Venta.
        if ($svcFactura !== null && $managedTransaction) {
            $svcFactura->generarYGuardarXml((int) $idDoc, $empresaConfig);
        }

        return ['tipo' => $tipo, 'id_documento' => (int) $idDoc, 'numero_documento' => $numeroDoc];
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /** Normaliza y serializa la info adicional [{nombre,valor}] a JSON para guardar. */
    private function encodeInfoAdicional($info): ?string
    {
        if (!is_array($info)) return null;
        $limpio = [];
        foreach ($info as $ia) {
            if (!is_array($ia)) continue;
            $nom = trim((string) ($ia['nombre'] ?? ''));
            $val = trim((string) ($ia['valor'] ?? ''));
            if ($nom === '' && $val === '') continue;
            // Solo Concepto o solo Detalle: antes la fila se perdía sin aviso. El texto escrito
            // pasa a Detalle bajo "Observación" (el SRI exige nombre y valor en cada campo).
            if ($nom === '' || $val === '') {
                $val = $val !== '' ? $val : $nom;
                $nom = 'Observación';
            }
            // 300 = tope del SRI y de ventas_adicional / recibos_venta_adicional.
            $limpio[] = ['nombre' => mb_substr($nom, 0, 300), 'valor' => mb_substr($val, 0, 300)];
        }
        return empty($limpio) ? null : json_encode($limpio, JSON_UNESCAPED_UNICODE);
    }

    /** Configuración del establecimiento (vacía si no hay o falla la lectura). */
    private function configEstablecimiento(int $idEstablecimiento): array
    {
        if ($idEstablecimiento <= 0) return [];
        try {
            return (new \App\repositories\modulos\EmpresaRepository())->getEstablecimientoConfig($idEstablecimiento) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Modo de cálculo del IVA del establecimiento ('subtotal' | 'linea_linea'). */
    private function modoIvaEstablecimiento(int $idEstablecimiento): string
    {
        if ($idEstablecimiento <= 0) return 'linea_linea';
        try {
            return IvaSubtotal::modo((new \App\repositories\modulos\EmpresaRepository())->getEstablecimientoConfig($idEstablecimiento));
        } catch (\Throwable $e) {
            return 'linea_linea';
        }
    }

    /** Decodifica la info adicional almacenada (JSON) a array [{nombre,valor}]. */
    private function decodeInfoAdicional($raw): array
    {
        if (is_array($raw)) return $raw;
        if (!is_string($raw) || $raw === '') return [];
        $arr = json_decode($raw, true);
        return is_array($arr) ? $arr : [];
    }

    /**
     * Inserta las líneas de detalle y novedades de una orden y devuelve los totales.
     * Los importes se calculan en el backend a partir de cantidad/precio/descuento/%IVA.
     */
    /**
     * ÚNICO cálculo de importes de la orden, usado al GUARDAR la orden y al EMITIR la factura
     * o el recibo: así el documento sale con exactamente los mismos subtotales, IVA y total
     * que la orden. Los valores se llevan primero a la precisión con la que se guardan
     * (cantidad y precio a 6 decimales, descuento a 2), para que recalcular desde lo
     * guardado dé lo mismo que se calculó al guardar.
     *
     * @param array $lineas [k => ['cantidad','precio_unitario','descuento','porcentaje_iva','grupo']]
     *        `grupo` = tarifa de IVA (id, o el % si no hay id) para el modo 'subtotal'.
     * @return array{lineas: array, subtotal: float, descuento: float, iva: float, total: float}
     *         lineas[k] = cantidad, precio, descuento, base, iva, total (normalizados).
     */
    public static function calcularLineas(array $lineas, string $modoIva): array
    {
        $norm = [];
        foreach ($lineas as $k => $l) {
            $cant   = round((float) ($l['cantidad'] ?? 0), 6);
            $precio = round((float) ($l['precio_unitario'] ?? 0), 6);
            $dscto  = round((float) ($l['descuento'] ?? 0), 2);
            $norm[$k] = [
                'cantidad'  => $cant,
                'precio'    => $precio,
                'descuento' => $dscto,
                'pct'       => (float) ($l['porcentaje_iva'] ?? 0),
                'grupo'     => (string) ($l['grupo'] ?? ''),
                'base'      => max(0.0, round($precio * $cant - $dscto, 2)),
            ];
        }

        // IVA por línea según el modo del establecimiento: en 'subtotal' se calcula sobre la
        // suma de bases de cada tarifa y se reparte entre las líneas (cuadra al centavo).
        $ivas = IvaSubtotal::repartir(array_map(fn($n) => [
            'grupo' => $n['grupo'] !== '' ? $n['grupo'] : (string) $n['pct'],
            'base'  => $n['base'],
            'pct'   => $n['pct'],
        ], $norm), $modoIva);

        $sub = 0.0; $desc = 0.0; $iva = 0.0;
        foreach ($norm as $k => &$n) {
            $n['iva']   = (float) $ivas[$k];
            $n['total'] = round($n['base'] + $n['iva'], 2);
            $sub  += $n['base'];
            $desc += $n['descuento'];
            $iva  += $n['iva'];
        }
        unset($n);

        $sub = round($sub, 2); $iva = round($iva, 2);
        return [
            'lineas'    => $norm,
            'subtotal'  => $sub,
            'descuento' => round($desc, 2),
            'iva'       => $iva,
            'total'     => round($sub + $iva, 2),
        ];
    }

    private function guardarLineas(int $idOrden, int $idEmpresa, array $data, string $modoIva = 'linea_linea'): array
    {
        $validas = [];
        foreach ($data['detalles'] as $k => $det) {
            if ((float) ($det['cantidad'] ?? 0) <= 0 || trim((string) ($det['descripcion'] ?? '')) === '') continue;
            $validas[$k] = $det + ['grupo' => !empty($det['id_tarifa_iva']) ? (string) (int) $det['id_tarifa_iva'] : ''];
        }
        $calc = self::calcularLineas($validas, $modoIva);

        foreach ($validas as $k => $det) {
            $c = $calc['lineas'][$k];
            $this->repository->insertDetalle([
                'id_orden'        => $idOrden,
                'id_empresa'      => $idEmpresa,
                'id_producto'     => empty($det['id_producto']) ? null : (int) $det['id_producto'],
                'tipo_linea'      => ($det['tipo_linea'] ?? 'servicio') === 'producto' ? 'producto' : 'servicio',
                'es_libre'        => !empty($det['es_libre']),
                'descripcion'     => trim((string) $det['descripcion']),
                'id_bodega'       => empty($det['id_bodega']) ? null : (int) $det['id_bodega'],
                'cantidad'        => $c['cantidad'],
                'precio_unitario' => $c['precio'],
                'descuento'       => $c['descuento'],
                'porcentaje_iva'  => $c['pct'],
                'valor_iva'       => $c['iva'],
                'total_linea'     => $c['total'],
                'id_tarifa_iva'   => empty($det['id_tarifa_iva']) ? null : (int) $det['id_tarifa_iva'],
                'lote'             => $det['lote'] ?? null,
                'caducidad'        => $det['caducidad'] ?? null,
                'nup'              => $det['nup'] ?? null,
                'id_unidad_medida' => $det['id_unidad_medida'] ?? null,
            ]);
        }

        foreach (($data['novedades'] ?? []) as $nov) {
            $descNov = trim((string) ($nov['descripcion'] ?? ''));
            if ($descNov === '') continue;
            $this->repository->insertNovedad([
                'id_orden'    => $idOrden,
                'id_empresa'  => $idEmpresa,
                'descripcion' => $descNov,
                'severidad'   => in_array(($nov['severidad'] ?? 'leve'), ['leve', 'media', 'grave'], true) ? $nov['severidad'] : 'leve',
            ]);
        }

        return [
            'subtotal'  => $calc['subtotal'],
            'descuento' => $calc['descuento'],
            'iva'       => $calc['iva'],
            'total'     => $calc['total'],
        ];
    }
}
