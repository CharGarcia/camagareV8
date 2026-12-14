<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\Booleano;
use App\repositories\modulos\InventarioRepository;
use App\Services\LogSistemaService;
use App\core\Database;

class InventarioService
{
    /**
     * Período contable: los ajustes y las ediciones/anulaciones que hace el usuario desde el
     * módulo Inventario no pueden tocar una fecha de un período cerrado. El asiento del ajuste
     * se genera DESPUÉS del commit y en silencio (procesarSeguro), así que sin esta validación el
     * kardex cambiaba en el mes cerrado y el asiento simplemente no se generaba. Los documentos
     * que mueven inventario (facturas, compras, notas de crédito…) validan su propio período.
     */
    use \App\Traits\PeriodoContableTrait;

    /**
     * Documento de origen → su tabla. Un movimiento generado por un documento no se edita
     * desde Inventario, salvo que ese documento ya esté eliminado (limpieza manual). Solo
     * estos orígenes tienen esa excepción; los demás (cargas, transferencias, consignaciones…)
     * se gestionan siempre desde su módulo. Lo usan validarRestriccionMovimiento() y
     * marcarEdicion(), para que el candado del listado diga lo mismo que el guardado.
     */
    public const TABLA_ORIGEN = [
        'factura_venta'       => 'ventas_cabecera',
        'nota_debito'         => 'ventas_cabecera',
        'recibo_venta'        => 'recibos_venta_cabecera',
        // referencia_id de compras es el id de la LÍNEA (compras_detalle), no de la cabecera:
        // getIdsOrigenEliminados() resuelve la cabecera a través del detalle.
        'compra'              => 'compras_detalle',
        'nota_credito_compra' => 'compras_detalle',
        'nota_credito'        => 'notas_credito_cabecera',
        'ajuste_inventario'   => 'inventario_ajustes',
    ];

    /** Orígenes cuyos movimientos sí se pueden ANULAR (no editar) desde Inventario. */
    private const ORIGEN_ANULABLE_AQUI = ['compra', 'nota_credito_compra'];

    /** Nombre del documento de origen en el aviso de "no se puede editar". */
    private const ETIQUETA_ORIGEN = [
        'factura_venta'       => 'una factura de venta',
        'nota_debito'         => 'una nota de débito',
        'nota_credito'        => 'una nota de crédito',
        'recibo_venta'        => 'un recibo de venta',
        'compra'              => 'una compra',
        'nota_credito_compra' => 'una nota de crédito de compra',
        'carga_inventario'    => 'una carga de inventario',
        'ajuste_inventario'   => 'un ajuste de inventario',
        'importacion'         => 'una importación',
        'transferencia_inventario'   => 'una transferencia de inventario',
        'consignacion_venta'         => 'una consignación de venta',
        'edicion_consignacion_venta' => 'la edición de una consignación de venta',
        'facturacion_cv'             => 'una facturación de consignaciones',
        'retorno_cv'                 => 'un retorno de consignación',
        'cambio_estado_retorno_cv'   => 'un retorno de consignación',
        'cambio_producto_cv'         => 'un cambio de producto de consignación',
        'taller_orden'               => 'una orden de taller',
        'carwash_orden'              => 'una orden de car-wash',
        'saldo_inicial'              => 'un saldo inicial',
        'migracion'                  => 'la migración del sistema anterior',
        'encerado_inventario'        => 'un encerado de existencias',
    ];

    private InventarioRepository $repo;
    private LogSistemaService $log;
    private ?BodegaService $bodegaService = null;
    private ?\App\repositories\modulos\ProductoRepository $prodRepo = null;
    private ?\App\repositories\modulos\EmpresaRepository $empRepo = null;
    private ?\App\repositories\modulos\UnidadesMedidaRepository $umRepo = null;
    /** Ajustes contabilizables creados dentro de una transacción ajena (ver importarAjustes). */
    private array $ajustesSinAsiento = [];
    /** Facturas ya resueltas por número: una nota de crédito la busca en cada una de sus líneas. */
    private array $ventaPorNumero = [];
    /** Factor y tipo por id de unidad (ver cantidadEnUnidadProducto()). */
    private array $factoresUnidad = [];

    public function __construct(InventarioRepository $repo, LogSistemaService $log)
    {
        $this->repo = $repo;
        $this->log  = $log;
    }

    public function getRepository(): InventarioRepository
    {
        return $this->repo;
    }

    private function asientoAjuste(): AjusteInventarioAsientoService
    {
        return new AjusteInventarioAsientoService($this->repo, $this->log);
    }

    private function getBodegaService(): BodegaService
    {
        if ($this->bodegaService === null) {
            $this->bodegaService = new BodegaService(
                new \App\repositories\modulos\BodegaRepository(),
                new \App\Rules\modulos\BodegaRules(),
                $this->log
            );
        }
        return $this->bodegaService;
    }

    public function getProductoRepository(): \App\repositories\modulos\ProductoRepository
    {
        if ($this->prodRepo === null) {
            $this->prodRepo = new \App\repositories\modulos\ProductoRepository();
        }
        return $this->prodRepo;
    }

    private function getEmpresaRepository(): \App\repositories\modulos\EmpresaRepository
    {
        if ($this->empRepo === null) {
            $this->empRepo = new \App\repositories\modulos\EmpresaRepository();
        }
        return $this->empRepo;
    }

    /**
     * Pasa la cantidad de una línea de venta a la unidad en que se lleva el stock del producto.
     *
     * El stock y el kardex siempre están en la unidad del producto (p. ej. UNIDAD), pero la línea
     * puede venderse en otra del mismo tipo de medida (p. ej. CAJA X100, factor 100): 1 caja debe
     * descontar 100. Fórmula: cantidad × factor_línea / factor_producto.
     *
     * Si falta alguna unidad, son de distinto tipo o un factor no es válido, devuelve la cantidad
     * tal cual (el comportamiento de siempre): la pantalla solo ofrece unidades compatibles, así
     * que esos casos son datos antiguos y no deben bloquear la venta.
     *
     * @return array{cantidad:float,convertida:bool,unidad_linea:string}
     */
    public function cantidadEnUnidadProducto(float $cantidad, ?int $idUnidadLinea, ?int $idUnidadProducto, int $idEmpresa): array
    {
        $sinCambio = ['cantidad' => $cantidad, 'convertida' => false, 'unidad_linea' => ''];
        if (!$idUnidadLinea || !$idUnidadProducto || $idUnidadLinea === $idUnidadProducto) {
            return $sinCambio;
        }

        $faltan = array_diff([$idUnidadLinea, $idUnidadProducto], array_keys($this->factoresUnidad));
        if ($faltan) {
            if ($this->umRepo === null) {
                $this->umRepo = new \App\repositories\modulos\UnidadesMedidaRepository();
            }
            $this->factoresUnidad += $this->umRepo->getFactoresCantidad($faltan, $idEmpresa);
        }

        $linea    = $this->factoresUnidad[$idUnidadLinea]    ?? null;
        $producto = $this->factoresUnidad[$idUnidadProducto] ?? null;
        if (!$linea || !$producto || $linea['id_tipo'] !== $producto['id_tipo']
            || $linea['factor_base'] <= 0 || $producto['factor_base'] <= 0) {
            return $sinCambio;
        }
        if ($linea['factor_base'] == $producto['factor_base']) {
            return $sinCambio;
        }

        return [
            'cantidad'     => round($cantidad * $linea['factor_base'] / $producto['factor_base'], 6),
            'convertida'   => true,
            'unidad_linea' => $linea['nombre'],
        ];
    }

    /**
     * Unidad que se guarda en una línea (Pedidos, Consignaciones): la elegida si es del mismo tipo
     * de medida que la del producto y con factor válido. NULL = la unidad del producto (también
     * cuando la elegida ES la del producto, o no es compatible): así una línea sin conversión
     * queda igual que las anteriores a esta columna.
     */
    /**
     * Cantidad de una línea escrita en $idUnidadLinea, llevada a la unidad del producto para el
     * kardex, con la nota de conversión para su observación (" (4 CAJA X100 = 400)", vacía si no
     * hubo conversión). Para documentos que guardan la unidad de la línea (consignaciones y lo que
     * sale de ellas: retornos, cambios, facturación).
     *
     * @return array{cantidad:float,nota:string}
     */
    public function cantidadKardexLinea(float $cantidad, ?int $idUnidadLinea, ?int $idUnidadProducto, int $idEmpresa): array
    {
        $conv = $this->cantidadEnUnidadProducto($cantidad, $idUnidadLinea, $idUnidadProducto, $idEmpresa);
        return [
            'cantidad' => $conv['cantidad'],
            'nota'     => $conv['convertida']
                ? " ({$this->fmtCantidad($cantidad)} {$conv['unidad_linea']} = {$this->fmtCantidad($conv['cantidad'])})"
                : '',
        ];
    }

    public function unidadLineaGuardable(?int $idUnidadLinea, ?int $idUnidadProducto, int $idEmpresa): ?int
    {
        if (!$idUnidadLinea || !$idUnidadProducto || $idUnidadLinea === $idUnidadProducto) {
            return null;
        }
        return $this->cantidadEnUnidadProducto(1.0, $idUnidadLinea, $idUnidadProducto, $idEmpresa)['convertida']
            ? $idUnidadLinea
            : null;
    }

    // ────────────────────────────────────────────────────────────────
    // SALIDA POR FACTURA DE VENTA
    // ────────────────────────────────────────────────────────────────

    /**
     * ¿La facturación del establecimiento mueve inventario? («La facturación afecta al inventario»,
     * Empresa → Facturación). Es la regla única para lo que una venta saca o devuelve: la salida de
     * la factura o recibo, la entrada de la nota de crédito y el reingreso de Facturación de
     * consignaciones que precede a su factura.
     */
    public function facturacionAfectaInventario(int $idEstablecimiento): bool
    {
        return self::configAfectaInventario($this->getEmpresaRepository()->getEstablecimientoConfig($idEstablecimiento));
    }

    /**
     * ¿La consignación sacó de esta bodega el producto? (salida vigente en su kardex). Es la regla
     * única de lo que vuelve a entrar desde una consignación: el retorno, la devolución de un
     * cambio de productos y el reingreso de Facturación de consignaciones devuelven solo lo que
     * de verdad salió, sea cual sea la regla con que se registró la consignación.
     *
     * Consignación migrada cuyo kardex quedó como 'migracion' (sin enlazar a ella): no hay salida
     * propia que mirar, así que se usa la regla de la factura (establecimiento de su serie con
     * inventario + producto inventariable que no sea servicio), como se hacía antes.
     */
    public function consignacionSacoStock(int $idConsignacion, int $idProducto, int $idBodega, int $idEmpresa): bool
    {
        if ($idConsignacion <= 0) return false;
        $tipos = ['CONSIGNACION_VENTA', 'EDICION_CONSIGNACION_VENTA'];
        if ($this->repo->getNetoMovimientos($tipos, $idConsignacion, $idProducto, $idBodega, $idEmpresa) < -0.000001) {
            return true;
        }
        if ($this->repo->tieneMovimientosReferencia($tipos, $idConsignacion, $idEmpresa)) {
            return false; // tiene kardex propio, pero no de este producto/bodega
        }
        $cvRepo = new \App\repositories\modulos\ConsignacionVentaRepository();
        if (!$cvRepo->esMigrado($idConsignacion, $idEmpresa)) {
            return false;
        }
        $prod  = $this->getProductoRepository()->getDatosMovimientoInventario($idProducto, $idEmpresa);
        $esInv = $prod && ($prod['inventariable'] === true || $prod['inventariable'] === 'true' || $prod['inventariable'] == 1)
                 && ($prod['tipo_produccion'] ?? '01') !== '02';
        $cab     = $cvRepo->find($idConsignacion, $idEmpresa);
        $idPunto = (int) ($cab['id_punto_emision'] ?? 0);
        // Las migradas suelen no tener punto de emisión: su salida ya está en el kardex 'migracion'.
        return $esInv && ($idPunto <= 0 || $this->facturacionAfectaInventarioPunto($idPunto, $idEmpresa));
    }

    /**
     * Igual que facturacionAfectaInventario(), resolviendo el establecimiento desde el punto de
     * emisión (serie) del documento. Sin punto (documentos migrados) usa $respaldo: la config
     * que ya traía el llamador.
     */
    public function facturacionAfectaInventarioPunto(int $idPunto, int $idEmpresa, array $respaldo = []): bool
    {
        $punto = $idPunto > 0 ? $this->getEmpresaRepository()->getPuntoEmision($idPunto, $idEmpresa) : null;
        if ($punto && (int) ($punto['id_establecimiento'] ?? 0) > 0) {
            return $this->facturacionAfectaInventario((int) $punto['id_establecimiento']);
        }
        return self::configAfectaInventario($respaldo);
    }

    /**
     * Las opciones del establecimiento se guardan como texto 'true'/'false'
     * (EmpresaService::saveFacturacionConfig) y en PHP la cadena 'false' es verdadera: evaluadas
     * sin Booleano::es(), las ventas descontaban stock con la opción apagada y los lotes se trataban
     * como obligatorios.
     */
    private static function configAfectaInventario(?array $estConfig): bool
    {
        return Booleano::es($estConfig['facturacion_inventario'] ?? false);
    }

    /**
     * Procesa salidas de inventario para todos los ítems de una factura.
     * Solo aplica a productos inventariables.
     * Devuelve array con id_inventario_kardex por posición de ítem.
     */
    public function procesarSalidaPorVenta(int $idVenta, array $detalles, int $idEstablecimiento, int $idEmpresa, int $idUsuario, string $obsPrefix = '', bool $esEdicion = false, string $refTipo = 'factura_venta', bool $permitirNegativo = false): array
    {
        $estConfig = $this->getEmpresaRepository()->getEstablecimientoConfig($idEstablecimiento);

        // Si no está activa la facturación con inventario, no hacemos nada
        if (!self::configAfectaInventario($estConfig)) {
            return [];
        }

        $metodo          = $estConfig['metodo_costeo'] ?? 'promedio';
        $soloStockPos    = Booleano::es($estConfig['factura_solo_stock_positivo'] ?? false);
        // $permitirNegativo fuerza salidas aunque el saldo quede negativo (p. ej. facturas
        // generadas desde una consignación: el stock ya se reingresó y la restricción es redundante).
        $permitirNeg     = $permitirNegativo || !$soloStockPos;
        $obliLotes       = Booleano::es($estConfig['obligatorio_lotes'] ?? false);
        $kardexIds        = [];
        
        $obsText = !empty($obsPrefix) ? $obsPrefix : "Factura #$idVenta";

        foreach ($detalles as $i => $d) {
            $idProducto = (int) ($d['id_producto'] ?? 0);
            $idBodega   = (int) ($d['id_bodega']   ?? 0);
            $cantidad   = abs((float) ($d['cantidad'] ?? 0));

            if (!$idProducto || !$idBodega || $cantidad <= 0) {
                $kardexIds[$i] = null;
                continue;
            }

            $kardexIds[$i] = [
                'principal'   => null,
                'componentes' => []
            ];

            // 1. Registrar salida del producto principal si es inventariable
            $prodData = $this->getProductoRepository()->getDatosMovimientoInventario($idProducto, $idEmpresa);

            // Línea vendida en otra unidad (p. ej. CAJA X100 de un producto que se lleva por
            // UNIDAD): el stock sale en la unidad del producto. También multiplica los
            // componentes de abajo, que salen por cada unidad del producto padre.
            $idUnidadProducto = !empty($prodData['id_medida']) ? (int) $prodData['id_medida'] : null;
            $idUnidadLinea    = (int) ($d['id_unidad_medida'] ?? 0) ?: ((int) ($d['id_medida'] ?? 0) ?: null);
            $conv = $this->cantidadEnUnidadProducto($cantidad, $idUnidadLinea, $idUnidadProducto, $idEmpresa);
            $obsLinea = "Salida por $obsText";
            $idMedidaKardex = !empty($d['id_medida']) ? (int) $d['id_medida'] : $idUnidadProducto;
            if ($conv['convertida']) {
                $obsLinea .= " ({$this->fmtCantidad($cantidad)} {$conv['unidad_linea']} = {$this->fmtCantidad($conv['cantidad'])})";
                $cantidad = $conv['cantidad'];
                $idMedidaKardex = $idUnidadProducto;
            }

            $isInventariable = $prodData &&
                               ($prodData['inventariable'] === true || $prodData['inventariable'] === 'true' || $prodData['inventariable'] == 1) &&
                               ($prodData['tipo_produccion'] !== '02');

            if ($isInventariable) {
                // Lógica de selección automática de lote si no es obligatorio y viene vacío.
                // 'sin_lote' es el centinela que arma FacturaVentaService/ReciboVentaService
                // cuando el lote no es obligatorio y no vino uno — se trata igual que vacío,
                // así dispara la selección automática de abajo en vez de quedar como si fuera
                // un lote real elegido a mano.
                $loteParaKardex = (!empty($d['lote']) && $d['lote'] !== 'sin_lote') ? (string)$d['lote'] : null;
                $cadParaKardex  = !empty($d['caducidad']) ? (string)$d['caducidad'] : null;

                if (!$obliLotes && empty($loteParaKardex)) {
                    // Si soloStockPos es TRUE, buscamos solo con stock. Si es FALSE, buscamos el más antiguo histórico.
                    $loteAuto = $this->repo->getLoteMasAntiguo($idProducto, $idBodega, $idEmpresa, null, $soloStockPos);
                    if ($loteAuto) {
                        $loteParaKardex = (string)$loteAuto['numero_lote'];
                        $cadParaKardex  = (string)($loteAuto['fecha_caducidad'] ?? '');
                    } else {
                        // Fallback si no hay historial ni saldo
                        $loteParaKardex = 'SIN LOTE';
                    }
                }

                // Sin caducidad real se graba NULL, nunca la fecha de hoy. Esa fecha
                // "centinela" se leía después como un vencimiento verdadero (selector de
                // lotes, reporte por caducidad, trazabilidad) y, como queda en el pasado,
                // hacía que el grupo sin lote pareciera el próximo a vencer y getLoteMasAntiguo()
                // lo eligiera antes que a un lote real.
                $cadParaKardex = trim((string) $cadParaKardex);
                if ($cadParaKardex === '') $cadParaKardex = null;

                $kardexIds[$i]['principal'] = $this->registrarSalidaIndividual(
                    $idProducto,
                    $idBodega,
                    $cantidad,
                    $metodo,
                    $permitirNeg,
                    $idVenta,
                    $idEmpresa,
                    $idUsuario,
                    [
                        'lote'      => !empty($loteParaKardex) ? $loteParaKardex : null,
                        // El stock solo se valida contra un lote específico cuando la empresa
                        // exige elegirlo a mano. Si no es obligatorio, el lote de arriba es
                        // auto-elegido (o un simple valor a registrar) y NO debe filtrar el
                        // saldo — se valida contra el total del producto+bodega.
                        'validar_por_lote' => $obliLotes,
                        'caducidad' => $cadParaKardex,
                        'nup'       => !empty($d['nup']) ? $d['nup'] : null,
                        'id_medida' => $idMedidaKardex,
                        'obs'       => $obsLinea,
                        'referencia_tipo' => $refTipo,
                        'exclude_id'   => $esEdicion ? $idVenta : null,
                        'exclude_tipo' => $esEdicion ? $refTipo : null
                    ]
                );
            }

            // 2. Registrar salida de componentes si existen
            $componentes = $this->getProductoRepository()->getComponentes($idProducto, $idEmpresa);
            if (!empty($componentes)) {
                $nombrePadre = $this->getProductoRepository()->getNombre($idProducto);
                foreach ($componentes as $comp) {
                    $cantComp = $cantidad * (float)$comp['cantidad'];
                    // Para componentes, usualmente no se hereda el lote/nup del padre
                    $kardexIds[$i]['componentes'][] = $this->registrarSalidaIndividual(
                        (int)$comp['id_producto_hijo'],
                        $idBodega,
                        $cantComp,
                        $metodo,
                        $permitirNeg,
                        $idVenta,
                        $idEmpresa,
                        $idUsuario,
                        [
                            'lote'      => null,
                            'caducidad' => null,
                            'nup'       => null,
                            'id_medida' => !empty($comp['id_medida']) ? (int)$comp['id_medida'] : null,
                            'componente_de' => $nombrePadre,
                            'obs'       => "Salida componente de '$nombrePadre' (#$idProducto) vía $obsText",
                            'referencia_tipo' => $refTipo,
                            'exclude_id'   => $esEdicion ? $idVenta : null,
                            'exclude_tipo' => $esEdicion ? $refTipo : null
                        ]
                    );
                }
            }
        }

        return $kardexIds;
    }

    /**
     * Helper para registrar una única salida en el kardex y actualizar stock.
     */
    private function registrarSalidaIndividual(int $idProducto, int $idBodega, float $cantidad, string $metodo, bool $facturacionLibre, int $idVenta, int $idEmpresa, int $idUsuario, array $extra): int
    {
        $excludeId   = $extra['exclude_id']   ?? null;
        $excludeTipo = $extra['exclude_tipo'] ?? null;
        $lote        = $extra['lote']         ?? null;
        // Por defecto (llamadores que no pasan esta clave) se valida por lote, igual que
        // antes. Solo se desactiva explícitamente cuando el lote no es obligatorio.
        $validarPorLote = $extra['validar_por_lote'] ?? true;
        $loteParaValidar = $validarPorLote ? $lote : null;

        $this->repo->lockStock($idProducto, $idBodega, $idEmpresa);
        $stockActual = $this->repo->getStockActual($idProducto, $idBodega, $idEmpresa, $excludeId, $excludeTipo, $loteParaValidar);
        $stockPosterior = $stockActual - $cantidad;

        // Validación de stock negativo si la facturación no es libre
        if (!$facturacionLibre && $stockPosterior < 0) {
            $nombreProd = $this->getProductoRepository()->getNombre($idProducto);
            // Este chequeo corre YA con el candado de stock tomado (lockStock arriba), así
            // que si falla es con el saldo real y actualizado al segundo — la causa más común
            // es que otro usuario acaba de facturar/consumir ese mismo saldo justo antes.
            $sugerencia = ' Es posible que otro usuario haya facturado este producto justo ahora. Actualiza la pantalla y vuelve a intentar.';
            $msg = "Stock insuficiente para el producto '{$nombreProd}'. Disponible ahora: {$stockActual}, Requerido: {$cantidad}.{$sugerencia}";

            if (!empty($extra['componente_de'])) {
                $msg = "Stock insuficiente para el componente '{$nombreProd}' (Combo: '{$extra['componente_de']}'). Disponible ahora: {$stockActual}, Requerido: {$cantidad}.{$sugerencia}";
            }

            throw new \Exception($msg);
        }

        // Calcular costo de salida según método
        $costoUnitario = match ($metodo) {
            'fifo'    => $this->costoFIFO($idProducto, $idBodega, $idEmpresa),
            'lifo'    => $this->costoLIFO($idProducto, $idBodega, $idEmpresa),
            default   => $this->repo->getCostoPromedio($idProducto, $idBodega, $idEmpresa),
        };

        $kardexData = [
            'id_empresa'      => $idEmpresa,
            'id_producto'     => $idProducto,
            'id_bodega'       => $idBodega,
            'tipo_movimiento' => 'salida',
            'referencia_tipo' => $extra['referencia_tipo'] ?? 'factura_venta',
            'referencia_id'   => $idVenta,
            'cantidad'        => -$cantidad,
            'costo_unitario'  => $costoUnitario,
            'costo_total'     => round($costoUnitario * $cantidad, 2),
            'stock_anterior'  => $stockActual,
            'stock_posterior' => $stockPosterior,
            'numero_lote'     => !empty($extra['lote'])      ? $extra['lote']      : null,
            'fecha_caducidad' => !empty($extra['caducidad'])  ? $extra['caducidad'] : null,
            'nup'             => !empty($extra['nup'])       ? $extra['nup']       : null,
            'id_medida'       => !empty($extra['id_medida'])  ? (int)$extra['id_medida'] : null,
            'observaciones'   => $extra['obs']       ?? 'Salida por Factura',
            'id_usuario'      => $idUsuario,
        ];

        // Saldo del movimiento = total de la bodega, sin el filtro de lote ni la exclusión del propio
        // documento que se usaron arriba SOLO para validar. Antes se grababan esos valores parciales
        // (con "lotes obligatorios", el saldo de un lote; al editar, sin la salida de una línea
        // anterior del mismo producto) y además se copiaban al saldo de la bodega.
        $stockTotal = $this->repo->getStockActual($idProducto, $idBodega, $idEmpresa);
        $kardexData['stock_anterior']  = $stockTotal;
        $kardexData['stock_posterior'] = $stockTotal - $cantidad;

        $idKardex = $this->repo->registrarMovimiento($kardexData);
        $this->repo->actualizarStock($idProducto, $idBodega, $idEmpresa, $stockTotal - $cantidad, $idUsuario);

        return $idKardex;
    }

    // ────────────────────────────────────────────────────────────────
    // CÁLCULO DE COSTO SEGÚN MÉTODO
    // ────────────────────────────────────────────────────────────────

    private function costoFIFO(int $idProducto, int $idBodega, int $idEmpresa): float
    {
        $entradas = $this->repo->getEntradasFIFO($idProducto, $idBodega, $idEmpresa);
        return !empty($entradas) ? (float) $entradas[0]['costo_unitario'] : 0.0;
    }

    private function costoLIFO(int $idProducto, int $idBodega, int $idEmpresa): float
    {
        $entradas = $this->repo->getEntradasLIFO($idProducto, $idBodega, $idEmpresa);
        return !empty($entradas) ? (float) $entradas[0]['costo_unitario'] : 0.0;
    }

    // ────────────────────────────────────────────────────────────────
    // AJUSTE MANUAL
    // ────────────────────────────────────────────────────────────────

    /**
     * Datos de un ajuste que llegan del usuario (formulario o CSV), sin los campos que solo fijan
     * los módulos internos: el vínculo con un documento (referencia_tipo / referencia_id), la
     * fecha del movimiento y la marca contable.
     */
    public static function soloCamposAjuste(array $data): array
    {
        unset($data['referencia_tipo'], $data['referencia_id'], $data['fecha_movimiento'], $data['contabiliza_ajuste']);
        return $data;
    }

    /**
     * Importa ajustes desde las filas de un CSV, todo o nada: primero se validan todas las filas
     * y, si alguna falla, no se graba ninguna; si están bien, se graban en una sola transacción.
     * Antes cada fila se confirmaba por su cuenta: un error a mitad dejaba aplicadas las
     * anteriores y, al reintentar el archivo, se duplicaban.
     *
     * @return array{procesados:int, errores:string[]}
     */
    public function importarAjustes(array $filas, string $tipoDefault, int $idEmpresa, int $idUsuario): array
    {
        $errores = [];
        $validas = [];
        foreach ($filas as $i => $fila) {
            $nFila = $i + 2; // la 1 es la cabecera
            $data  = self::soloCamposAjuste($fila);
            if (empty($data['id_producto']) || empty($data['id_bodega']) || empty($data['cantidad']) || (float) $data['cantidad'] <= 0) {
                $errores[] = "Fila {$nFila}: faltan producto, bodega o cantidad.";
                continue;
            }
            $data['tipo_movimiento'] = ($data['tipo_movimiento'] ?? '') !== '' ? $data['tipo_movimiento'] : $tipoDefault;
            if (!in_array($data['tipo_movimiento'], ['entrada', 'salida', 'ajuste'], true)) {
                $errores[] = "Fila {$nFila}: tipo de movimiento no válido.";
                continue;
            }
            $data['contabilizar'] = true; // igual que el ajuste del modal
            $validas[$nFila] = $data;
        }
        if (!empty($errores)) {
            return ['procesados' => 0, 'errores' => $errores];
        }

        $db = \App\core\Database::getConnection();
        $managed = !$db->inTransaction();
        if ($managed) $db->beginTransaction();
        $this->ajustesSinAsiento = [];
        try {
            foreach ($validas as $nFila => $data) {
                try {
                    $this->ajusteManual($data, $idEmpresa, $idUsuario);
                } catch (\Throwable $e) {
                    throw new \Exception("Fila {$nFila}: " . $e->getMessage(), 0, $e);
                }
            }
            if ($managed) $db->commit();
        } catch (\Throwable $e) {
            if ($managed && $db->inTransaction()) $db->rollBack();
            $this->ajustesSinAsiento = [];
            return ['procesados' => 0, 'errores' => [$e->getMessage()]];
        }

        // Asientos de los ajustes, fuera de la transacción (como en ajusteManual()).
        if ($managed) {
            foreach ($this->ajustesSinAsiento as $idK) {
                $this->asientoAjuste()->procesarSeguro((int) $idK, $idEmpresa, $idUsuario);
            }
        }
        $this->ajustesSinAsiento = [];
        return ['procesados' => count($validas), 'errores' => []];
    }

    public function ajusteManual(array $data, int $idEmpresa, int $idUsuario): int
    {
        $idProducto   = (int) $data['id_producto'];
        $idBodega     = (int) $data['id_bodega'];
        $tipo         = $data['tipo_movimiento']; // 'entrada' | 'salida' | 'ajuste'
        $isIndividual = (isset($data['is_individual']) && $data['is_individual'] == '1');
        $costoUnit    = (float) ($data['costo_unitario'] ?? 0);
        $totalQty     = abs((float) $data['cantidad']);
        // Solo los ajustes del módulo Inventario generan asiento contable: lo pide el llamador
        // con 'contabilizar' (la ficha de Producto, cargas, importaciones y saldos iniciales
        // también pasan por aquí y no lo piden).
        $contabiliza  = !empty($data['contabilizar'])
                     && ($data['referencia_tipo'] ?? 'ajuste_manual') === 'ajuste_manual';
        $idsKardex    = [];

        if ($contabiliza) {
            $this->validarPeriodoContable(
                (string) ($data['fecha_movimiento'] ?? date('Y-m-d')),
                $idEmpresa,
                'No se puede registrar el ajuste de inventario: su fecha corresponde a un período contable cerrado.'
            );
        }

        $db = \App\core\Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) $db->beginTransaction();

        try {
            $nups = [$data['nup'] ?? null];
            $qtyPerMovement = $totalQty;

            // Si es individual, dividimos el proceso por cada serial
            if ($isIndividual && !empty($data['nup'])) {
                $nups = array_filter(array_map('trim', explode("\n", $data['nup'])));
                if (count($nups) > 0) {
                    $qtyPerMovement = 1.0;
                } else {
                    $nups = [$data['nup']]; // fallback
                }
            }

            // Validación de permisos de bodega (Nivel 1)
            $nivel = (int)($_SESSION['nivel'] ?? 1);
            if (!$this->getBodegaService()->validarAccesoUsuario($idUsuario, $idBodega, $idEmpresa, $nivel)) {
                throw new \Exception("Acceso denegado. No tiene permisos para operar en esta bodega.");
            }

            // Validación de stock para salidas
            $this->repo->lockStock($idProducto, $idBodega, $idEmpresa);
            $stockActualTotal = $this->repo->getStockActual($idProducto, $idBodega, $idEmpresa);

            // Salida de ajuste sin costo: se valora al costo promedio, para que el kardex y el
            // asiento (Faltante / Inventario) queden con valor.
            if ($contabiliza && $tipo === 'salida' && $costoUnit <= 0) {
                $costoUnit = $this->repo->getCostoPromedio($idProducto, $idBodega, $idEmpresa);
            }

            // 'permitir_negativo': el llamador ya resolvió que el establecimiento no trabaja con
            // stock positivo (p. ej. Cargas de Inventario); la salida puede dejar saldo negativo.
            if ($tipo === 'salida' && empty($data['permitir_negativo'])) {
                if ($totalQty > $stockActualTotal) {
                    throw new \Exception("Stock insuficiente en bodega. No se puede registrar una salida de {$totalQty} si solo hay {$stockActualTotal} unidades disponibles.");
                }
                
                // Validación opcional por lote si se especifica uno
                if (!empty($data['numero_lote'])) {
                    $stockLote = $this->repo->getStockLote($idProducto, $idBodega, $idEmpresa, $data['numero_lote']);
                    if ($totalQty > $stockLote) {
                        throw new \Exception("Stock insuficiente en el lote '{$data['numero_lote']}'. Disponible: {$stockLote}.");
                    }
                }
            }

            $lastKardexId = 0;
            foreach ($nups as $nup) {
                // El ajuste manual sin signo explícito se trata como entrada, excepto 'salida'
                $finalQty = ($tipo === 'salida') ? -$qtyPerMovement : $qtyPerMovement;
                
                $stockActual  = $this->repo->getStockActual($idProducto, $idBodega, $idEmpresa);
                // Sin tope en 0: una entrada sobre saldo negativo deja el saldo real (p. ej. −5 + 2 = −3).
                $stockPost    = $stockActual + $finalQty;

                $kardexData = [
                    'id_empresa'      => $idEmpresa,
                    'id_producto'     => $idProducto,
                    'id_bodega'       => $idBodega,
                    'tipo_movimiento' => $tipo,
                    'referencia_tipo' => $data['referencia_tipo'] ?? 'ajuste_manual',
                    'referencia_id'   => $data['referencia_id']   ?? null,
                    'cantidad'        => $finalQty,
                    'costo_unitario'  => $costoUnit,
                    'costo_total'     => round($qtyPerMovement * $costoUnit, 2),
                    'stock_anterior'  => $stockActual,
                    'stock_posterior' => $stockPost,
                    'numero_lote'     => !empty($data['numero_lote'])     ? $data['numero_lote']     : null,
                    'fecha_caducidad' => !empty($data['fecha_caducidad']) ? $data['fecha_caducidad'] : null,
                    'nup'             => !empty($nup)                     ? $nup                     : null,
                    'id_medida'       => !empty($data['id_medida'])        ? (int)$data['id_medida']  : null,
                    'observaciones'   => $data['observaciones']   ?? 'Ajuste manual',
                    'id_usuario'      => $idUsuario,
                    // Solo para correcciones retroactivas (backfill de kardex faltante con la
                    // fecha real del documento original); si no se pasa, registrarMovimiento()
                    // sigue usando CURRENT_TIMESTAMP como siempre.
                    'fecha_movimiento' => $data['fecha_movimiento'] ?? null,
                    'contabiliza_ajuste' => $contabiliza,
                ];

                $lastKardexId = $this->repo->registrarMovimiento($kardexData);
                $idsKardex[]  = $lastKardexId;
                $this->repo->actualizarStock($idProducto, $idBodega, $idEmpresa, $stockPost, $idUsuario);

                $this->log->registrar(
                    $idUsuario,
                    $idEmpresa,
                    strtoupper($tipo),
                    'inventario_kardex',
                    $lastKardexId,
                    null,
                    $kardexData
                );
            }

            if ($managedTransaction) $db->commit();

            // Asiento FUERA de la transacción: un fallo contable (p. ej. falta una cuenta) no
            // revierte el ajuste; queda pendiente y lo genera la sincronización automática.
            // Dentro de una transacción ajena tampoco se genera aquí: lo hará esa misma vía.
            if ($contabiliza && $managedTransaction) {
                foreach ($idsKardex as $idK) {
                    $this->asientoAjuste()->procesarSeguro($idK, $idEmpresa, $idUsuario);
                }
            } elseif ($contabiliza) {
                // Anidado (p. ej. importarAjustes): el llamador genera los asientos tras su commit.
                array_push($this->ajustesSinAsiento, ...$idsKardex);
            }
            return $lastKardexId;

        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /** Incluye anulados: la ficha de un movimiento debe poder verse (y habilitarse) aunque esté anulado. */
    public function getById(int $id, int $idEmpresa): ?array
    {
        return $this->repo->findIncluyendoEliminados($id, $idEmpresa);
    }

    /**
     * Marca en cada movimiento si se puede editar o anular desde Inventario y por qué no,
     * con las mismas reglas que actualizarMovimiento() / eliminarMovimiento():
     *   - documento de origen (salvo que ese documento ya esté eliminado; las compras sí se
     *     anulan desde aquí, pero no se editan),
     *   - período contable cerrado en la fecha del movimiento,
     *   - acceso del usuario a la bodega del movimiento (solo editar; nivel 1 y 2).
     * No mira permisos del módulo (eso lo resuelven el controlador y la vista) ni el stock
     * resultante (depende de lo que se escriba al editar).
     *
     * Agrega: `editable`, `motivo_bloqueo` (?string), `anulable`, `motivo_no_anulable` (?string).
     * Por lote: una consulta de períodos y una por tabla de origen, no una por fila.
     */
    public function marcarEdicion(array $rows, int $idEmpresa, int $idUsuario, int $nivel): array
    {
        if ($rows === []) return $rows;

        // Documentos de origen ya eliminados, por tabla.
        $idsPorTabla = [];
        foreach ($rows as $r) {
            $tabla = self::TABLA_ORIGEN[$r['referencia_tipo'] ?? ''] ?? null;
            if ($tabla !== null && (int) ($r['referencia_id'] ?? 0) > 0) {
                $idsPorTabla[$tabla][] = (int) $r['referencia_id'];
            }
        }
        $eliminados = [];
        foreach ($idsPorTabla as $tabla => $ids) {
            try {
                $eliminados[$tabla] = array_flip($this->repo->getIdsOrigenEliminados($tabla, $idEmpresa, $ids));
            } catch (\Throwable $e) {
                $eliminados[$tabla] = []; // igual que al guardar: ante la duda, bloqueado
            }
        }

        $rangosCerrados = $this->omitirValidacionPeriodo
            ? [] : (new \App\repositories\modulos\PeriodosContablesRepository())->getRangosCerrados($idEmpresa);
        $accesoBodega = [];

        foreach ($rows as &$r) {
            $anulado = Booleano::es($r['eliminado'] ?? false);
            $tipo    = (string) ($r['referencia_tipo'] ?? '');
            $tabla   = self::TABLA_ORIGEN[$tipo] ?? null;
            $deDocumento = $tipo !== '' && $tipo !== 'ajuste_manual'
                && !($tabla !== null && isset($eliminados[$tabla][(int) ($r['referencia_id'] ?? 0)]));

            $fecha = substr((string) ($r['fecha_movimiento'] ?? ''), 0, 10);
            $periodoCerrado = false;
            foreach ($rangosCerrados as $p) {
                if ($fecha !== '' && $fecha >= $p['desde'] && $fecha <= $p['hasta']) { $periodoCerrado = true; break; }
            }

            $idBodega = (int) ($r['id_bodega'] ?? 0);
            if ($nivel < 3 && !isset($accesoBodega[$idBodega])) {
                $accesoBodega[$idBodega] = $this->getBodegaService()->validarAccesoUsuario($idUsuario, $idBodega, $idEmpresa, $nivel);
            }
            $sinBodega = $nivel < 3 && !$accesoBodega[$idBodega];

            // Algunos módulos guardan el origen en MAYÚSCULAS (CONSIGNACION_VENTA, RETORNO_CV…).
            $etiqueta    = self::ETIQUETA_ORIGEN[strtolower($tipo)]
                ?? ('un documento (' . ucfirst(str_replace('_', ' ', strtolower($tipo))) . ')');
            $anulableAqui = in_array($tipo, self::ORIGEN_ANULABLE_AQUI, true);
            $msgPeriodo  = 'Su fecha está en un período contable cerrado: no se puede modificar ni anular. Para corregirlo hay que reabrir el período.';

            // Migración y saldos iniciales no tienen un módulo donde corregirlos.
            $sinModulo   = in_array(strtolower($tipo), ['migracion', 'saldo_inicial'], true);

            $msgEncerado = 'Lo generó un encerado de existencias (ver la observación): se revierte completo desde «Encerar existencias» → Historial.';
            $esEncerado  = $tipo === 'encerado_inventario';

            $motivo = match (true) {
                $anulado        => 'Movimiento anulado: no afecta el stock. Solo se puede habilitar de nuevo.',
                $esEncerado     => $msgEncerado,
                $deDocumento && $sinModulo => "Viene de {$etiqueta}: no se edita. Si la cantidad está mal, corríjala con un ajuste nuevo.",
                $deDocumento    => "Lo generó {$etiqueta} (ver la observación). Se corrige desde ese módulo"
                                   . ($anulableAqui ? '; desde aquí solo se puede anular' : ', no desde Inventario')
                                   . (isset(self::CORREGIBLES_CANTIDAD[$tipo])
                                       ? ' y corregir la cantidad (con permiso de modificar ese módulo).' : '.'),
                $periodoCerrado => $msgPeriodo,
                $sinBodega      => 'No tiene acceso a la bodega ' . ($r['bodega_nombre'] ?? '') . ' de este movimiento.',
                default         => null,
            };
            $motivoAnular = match (true) {
                $anulado                       => 'El movimiento ya está anulado.',
                $esEncerado                    => $msgEncerado,
                $deDocumento && $sinModulo     => "Viene de {$etiqueta}: no se anula desde aquí.",
                $deDocumento && !$anulableAqui => "Lo generó {$etiqueta}: se anula desde ese módulo.",
                $periodoCerrado                => $msgPeriodo,
                default                        => null,
            };

            $r['editable']           = $motivo === null;
            $r['motivo_bloqueo']     = $motivo;
            $r['anulable']           = $motivoAnular === null;
            $r['motivo_no_anulable'] = $motivoAnular;
        }
        unset($r);
        return $rows;
    }

    public function eliminarMovimiento(int $id, int $idEmpresa, int $idUsuario, bool $ignorarRestriccion = false, ?int $idUsuarioNivel = null, bool $permitirNegativo = false, bool $permitirAnularCompra = false): void
    {
        $mov = $this->repo->find($id, $idEmpresa);
        if (!$mov) throw new \Exception("Movimiento no encontrado.");

        // Restricción: No eliminar movimientos vinculados a documentos (Facturas, etc.)
        $this->validarRestriccionMovimiento($mov, $ignorarRestriccion, $idUsuarioNivel, $permitirAnularCompra);

        // Anulación pedida por el usuario en Inventario. Los documentos que revierten su propio
        // kardex ($ignorarRestriccion) ya validaron el período del documento.
        if (!$ignorarRestriccion) {
            $this->validarPeriodoContable(
                (string) ($mov['fecha_movimiento'] ?? ''),
                $idEmpresa,
                'No se puede anular el movimiento: su fecha corresponde a un período contable cerrado.'
            );
        }

        $db = \App\core\Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) $db->beginTransaction();

        try {
            $this->repo->lockStock((int)$mov['id_producto'], (int)$mov['id_bodega'], $idEmpresa);

            // Releer BAJO el candado: si dos procesos revierten el mismo movimiento a la vez,
            // ambos lo leyeron vigente arriba; el segundo espera el candado y aquí ve que el
            // primero ya lo anuló. Antes volvía a sumar y el stock se devolvía dos veces.
            if (!$this->repo->find($id, $idEmpresa)) {
                if ($managedTransaction) $db->commit();
                return;
            }

            // Eliminación lógica. Se deja constancia en la observación (además de
            // deleted_at/deleted_by) porque este movimiento no genera una entrada de
            // reverso propia: la vista "Ver anulados" del Kardex debe poder distinguirlo
            // de un movimiento activo con solo leer la observación.
            $obsOriginal = trim((string) ($mov['observaciones'] ?? ''));
            $obsAnulado  = $obsOriginal !== '' ? "{$obsOriginal} — ANULADO" : 'Movimiento anulado';

            $sql = "UPDATE inventario_kardex
                    SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :uid, observaciones = :obs
                    WHERE id = :id AND eliminado = false";
            $st = $db->prepare($sql);
            $st->execute([':id' => $id, ':uid' => $idUsuario, ':obs' => $obsAnulado]);

            // El stock de la bodega se recalcula desde el kardex ya sin este movimiento (no
            // "stock − cantidad"): así el caché queda igual a la suma del kardex aunque el
            // movimiento sea de otro ambiente (pruebas/producción). Antes, en modo tolerante,
            // un resultado negativo se forzaba a 0 y el caché quedaba distinto del kardex.
            $nuevoStock = $this->repo->getStockActual((int)$mov['id_producto'], (int)$mov['id_bodega'], $idEmpresa);
            if ($nuevoStock < 0) {
                if (!$permitirNegativo) {
                    throw new \Exception("No se puede eliminar el movimiento porque el stock resultante sería negativo ({$nuevoStock}).");
                }
                // Modo tolerante (p. ej. al eliminar/anular una NC): no se bloquea la operación;
                // el saldo queda negativo, igual que el kardex, para que se vea y se corrija.
                error_log("[Inventario] Revert con stock insuficiente (mov #{$id}, prod {$mov['id_producto']}, bodega {$mov['id_bodega']}): saldo {$nuevoStock}.");
            }

            // Actualizar stock en bodega
            $this->repo->actualizarStock((int)$mov['id_producto'], (int)$mov['id_bodega'], $idEmpresa, $nuevoStock, $idUsuario);

            // Ajuste contabilizado: su asiento se anula en la misma transacción (si el período
            // contable está cerrado, no se anula ninguno de los dos).
            if (!empty($mov['contabiliza_ajuste'])) {
                $this->asientoAjuste()->anularAsiento($mov, $idEmpresa, $idUsuario);
            }

            $this->log->registrar($idUsuario, $idEmpresa, 'ELIMINAR_MOV', 'inventario_kardex', $id, $mov, null);

            if ($managedTransaction) $db->commit();
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Inverso de eliminarMovimiento(): reactiva un movimiento anulado por error y
     * reaplica su impacto en el stock. Solo tiene sentido para movimientos que SÍ
     * están anulados (eliminado=true); la misma excepción de "vinculado a compra"
     * aplica, para que solo se pueda habilitar lo que se pudo anular.
     */
    public function restaurarMovimiento(int $id, int $idEmpresa, int $idUsuario, bool $permitirAnularCompra = false): void
    {
        $mov = $this->repo->findIncluyendoEliminados($id, $idEmpresa);
        if (!$mov) throw new \Exception("Movimiento no encontrado.");
        if (empty($mov['eliminado'])) throw new \Exception("Este movimiento no está anulado.");

        $this->validarRestriccionMovimiento($mov, false, null, $permitirAnularCompra);
        // La excepción "origen eliminado" sirve para LIMPIAR el kardex de un documento borrado,
        // nunca para devolverle vigencia: habilitar el movimiento de una factura o compra
        // eliminada volvería a mover el stock por un documento que ya no existe.
        if ($this->origenEliminado($mov)) {
            throw new \Exception("No se puede habilitar el movimiento: su documento de origen está eliminado.");
        }
        $this->validarPeriodoContable(
            (string) ($mov['fecha_movimiento'] ?? ''),
            $idEmpresa,
            'No se puede habilitar el movimiento: su fecha corresponde a un período contable cerrado.'
        );

        $db = \App\core\Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) $db->beginTransaction();

        try {
            $this->repo->lockStock((int)$mov['id_producto'], (int)$mov['id_bodega'], $idEmpresa);

            // Quitar el sufijo " — ANULADO" que dejó eliminarMovimiento(), si está: un
            // movimiento vuelto a habilitar ya no debe leerse como anulado.
            $obsActual = trim((string) ($mov['observaciones'] ?? ''));
            $obsRestaurada = preg_replace('/\s*—\s*ANULADO$/u', '', $obsActual);
            if ($obsRestaurada === 'Movimiento anulado') $obsRestaurada = '';

            // "AND eliminado = true" bajo el candado: si otro proceso ya lo habilitó, no se
            // vuelve a sumar (antes dos clics simultáneos reaplicaban el movimiento dos veces).
            $sql = "UPDATE inventario_kardex
                    SET eliminado = false, deleted_at = NULL, deleted_by = NULL,
                        observaciones = :obs, updated_at = CURRENT_TIMESTAMP, updated_by = :uid
                    WHERE id = :id AND eliminado = true";
            $st = $db->prepare($sql);
            $st->execute([':id' => $id, ':uid' => $idUsuario, ':obs' => $obsRestaurada]);
            if ($st->rowCount() === 0) {
                if ($managedTransaction) $db->commit();
                return;
            }

            // Stock recalculado desde el kardex (mismo criterio que eliminarMovimiento()).
            $nuevoStock = $this->repo->getStockActual((int)$mov['id_producto'], (int)$mov['id_bodega'], $idEmpresa);
            if ($nuevoStock < 0) {
                throw new \Exception("No se puede habilitar el movimiento porque el stock resultante sería negativo ({$nuevoStock}).");
            }

            $this->repo->actualizarStock((int)$mov['id_producto'], (int)$mov['id_bodega'], $idEmpresa, $nuevoStock, $idUsuario);

            $this->log->registrar($idUsuario, $idEmpresa, 'HABILITAR_MOV', 'inventario_kardex', $id, $mov, null);

            if ($managedTransaction) $db->commit();

            // Ajuste contabilizado que vuelve a estar vigente: se le genera de nuevo su asiento.
            if (!empty($mov['contabiliza_ajuste']) && $managedTransaction) {
                $this->asientoAjuste()->procesarSeguro($id, $idEmpresa, $idUsuario);
            }
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Registra un ingreso de inventario por devolución via Nota de Crédito.
     * Si el producto no es inventariable, no hace nada (sin error).
     */
    public function registrarEntradaPorNC(array $data): void
    {
        $idProducto = (int) ($data['id_producto'] ?? 0);
        $idBodega   = (int) ($data['id_bodega']   ?? 0);
        $idEmpresa  = (int) ($data['id_empresa']  ?? 0);
        $cantidad   = abs((float) ($data['cantidad'] ?? 0));
        $idRef      = (int) ($data['id_referencia'] ?? 0);
        $idUsuario  = (int) ($data['id_usuario']  ?? 0);
        $descripcion = $data['descripcion'] ?? "Devolución por NC #{$idRef}";

        if (!$idProducto || !$idBodega || !$idEmpresa || $cantidad <= 0) return;

        // Mismo criterio que procesarSalidaPorVenta(): el producto vuelve si es inventariable y
        // NO es servicio (antes un servicio marcado inventariable no salía con la venta pero sí
        // entraba con la NC), y sus COMPONENTES vuelven siempre que los tenga (la venta los saca
        // aunque el padre no sea inventariable; antes la NC no los devolvía).
        $prodData = $this->getProductoRepository()->getDatosMovimientoInventario($idProducto, $idEmpresa);
        if (!$prodData) return;
        $isInventariable = ($prodData['inventariable'] === true || $prodData['inventariable'] === 'true' || $prodData['inventariable'] == 1)
                           && ($prodData['tipo_produccion'] ?? '01') !== '02';

        $numDoc = trim((string) ($data['num_doc_modificado'] ?? ''));

        // Ítem enlazado a una línea de factura vendida en otra unidad (p. ej. CAJA X100): la
        // devolución entra en la unidad del producto, igual que salió (ver procesarSalidaPorVenta).
        // Sin enlace no se sabe en qué unidad se escribió la cantidad de la nota y entra tal cual
        // (deducirla de la factura podía multiplicar una cantidad ya escrita en unidades).
        $idUnidadLinea = (int) ($data['linea_origen']['id_unidad_medida'] ?? 0) ?: null;
        $conv = $this->cantidadEnUnidadProducto(
            $cantidad,
            $idUnidadLinea,
            !empty($prodData['id_medida']) ? (int) $prodData['id_medida'] : null,
            $idEmpresa
        );
        if ($conv['convertida']) {
            $descripcion .= " ({$this->fmtCantidad($cantidad)} {$conv['unidad_linea']} = {$this->fmtCantidad($conv['cantidad'])})";
            $cantidad = $conv['cantidad'];
        }

        // Componentes (combos/kits): vuelven en la misma proporción en que salieron con la venta
        // (cantidad del padre × cantidad del componente), con la misma referencia de la NC, así
        // que anular o eliminar la NC también los revierte.
        // Candados en el MISMO orden que la venta (documento → producto padre → componentes): con
        // otro orden, una NC y una factura simultáneas del mismo kit podían interbloquearse.
        if ($numDoc !== '') {
            $this->repo->lockDevolucionDocumento($idEmpresa, $numDoc, $idProducto);
        }
        $this->repo->lockStock($idProducto, $idBodega, $idEmpresa);

        $componentes = $this->getProductoRepository()->getComponentes($idProducto, $idEmpresa);
        if (!empty($componentes)) {
            $nombrePadre = $this->getProductoRepository()->getNombre($idProducto);
            foreach ($componentes as $comp) {
                $idHijo   = (int) $comp['id_producto_hijo'];
                $cantComp = $cantidad * (float) $comp['cantidad'];
                if ($idHijo <= 0 || $cantComp <= 0) continue;

                $this->repo->lockStock($idHijo, $idBodega, $idEmpresa);
                $stockHijo = $this->repo->getStockActual($idHijo, $idBodega, $idEmpresa);
                $costoHijo = $this->repo->getCostoPromedio($idHijo, $idBodega, $idEmpresa);
                $this->repo->registrarMovimiento([
                    'id_empresa'      => $idEmpresa,
                    'id_producto'     => $idHijo,
                    'id_bodega'       => $idBodega,
                    'tipo_movimiento' => 'entrada',
                    'referencia_tipo' => 'nota_credito',
                    'referencia_id'   => $idRef,
                    'cantidad'        => $cantComp,
                    'costo_unitario'  => $costoHijo,
                    'costo_total'     => round($costoHijo * $cantComp, 2),
                    'stock_anterior'  => $stockHijo,
                    'stock_posterior' => $stockHijo + $cantComp,
                    'numero_lote'     => null,
                    'fecha_caducidad' => null,
                    'nup'             => null,
                    'id_medida'       => !empty($comp['id_medida']) ? (int) $comp['id_medida'] : null,
                    'observaciones'   => "Entrada componente de '{$nombrePadre}' (#{$idProducto}) vía {$descripcion}",
                    'id_usuario'      => $idUsuario,
                ]);
                $this->repo->actualizarStock($idHijo, $idBodega, $idEmpresa, $stockHijo + $cantComp, $idUsuario);
            }
        }

        if (!$isInventariable) return;

        $codDoc = (string) ($data['cod_doc_modificado'] ?? '01');
        // Lo disponible por lote de la factura se lee y se consume bajo candado (§8): dos notas
        // simultáneas sobre la misma factura no deben devolver dos veces el mismo lote.
        if ($numDoc !== '') {
            $this->repo->lockDevolucionDocumento($idEmpresa, $numDoc, $idProducto);
        }
        $this->repo->lockStock($idProducto, $idBodega, $idEmpresa);
        $stockActual  = $this->repo->getStockActual($idProducto, $idBodega, $idEmpresa);
        $costoUnit    = $this->repo->getCostoPromedio($idProducto, $idBodega, $idEmpresa);

        $loteElegido = trim((string) ($data['lote_elegido'] ?? ''));
        $nupElegido  = trim((string) ($data['nup_elegido'] ?? ''));
        if ($loteElegido !== '' || $nupElegido !== '') {
            // El usuario eligió en la nota a qué lote / NUP regresa la mercadería.
            $tramos = $this->tramosLoteElegido(
                $idEmpresa, $idProducto, $numDoc, $codDoc, $cantidad, $loteElegido, $nupElegido,
                (string) ($data['nombre_producto'] ?? "producto #{$idProducto}")
            );
        } else {
            // Sin elección: regresa al mismo lote / NUP / caducidad que salió en la factura.
            $tramos = $this->repartirDevolucionPorOrigen(
                $idEmpresa,
                $idProducto,
                $numDoc,
                $codDoc,
                $cantidad,
                $data['linea_origen'] ?? null
            );
        }

        foreach ($tramos as $t) {
            $stockPost = $stockActual + $t['cantidad'];

            $this->repo->registrarMovimiento([
                'id_empresa'      => $idEmpresa,
                'id_producto'     => $idProducto,
                'id_bodega'       => $idBodega,
                'tipo_movimiento' => 'entrada',
                'referencia_tipo' => 'nota_credito',
                'referencia_id'   => $idRef,
                'cantidad'        => $t['cantidad'],
                'costo_unitario'  => $costoUnit,
                'costo_total'     => round($costoUnit * $t['cantidad'], 2),
                'stock_anterior'  => $stockActual,
                'stock_posterior' => $stockPost,
                'numero_lote'     => $t['lote'],
                'fecha_caducidad' => $t['caducidad'],
                'nup'             => $t['nup'],
                'id_medida'       => !empty($prodData['id_medida']) ? (int)$prodData['id_medida'] : null,
                'observaciones'   => $descripcion,
                'id_usuario'      => $idUsuario,
            ]);
            $this->repo->actualizarStock($idProducto, $idBodega, $idEmpresa, $stockPost, $idUsuario);
            $stockActual = $stockPost;
        }
    }

    /**
     * Líneas de la factura que modifica una NC, por id: el enlace oculto que lleva cada ítem de la
     * nota cargado desde la factura. Solo devuelve líneas de ESA factura (un id de otro documento
     * no aparece), con el lote / NUP que el usuario eligió en ella.
     *
     * @return array<int,array{id_producto:int,lote:?string,nup:?string}>
     */
    public function lineasFacturaParaNC(int $idEmpresa, string $numDoc, string $codDoc, array $idsVentaDetalle): array
    {
        $numDoc = trim($numDoc);
        if ($numDoc === '' || $codDoc !== '01' || !$idsVentaDetalle) return [];

        $idVenta = $this->idVentaPorNumero($idEmpresa, $numDoc);
        if (!$idVenta) return [];

        $lineas = [];
        foreach ($this->repo->getLineasVenta($idVenta, $idsVentaDetalle) as $id => $l) {
            $lote = trim((string) ($l['numero_lote'] ?? ''));
            $nup  = trim((string) ($l['nup'] ?? ''));
            $lineas[$id] = [
                'id_producto' => (int) $l['id_producto'],
                // 'sin_lote' es el centinela que graba la factura cuando el lote no era obligatorio:
                // el lote lo eligió el sistema al descontar y no quedó en la línea.
                'lote'        => ($lote !== '' && $lote !== 'sin_lote') ? $lote : null,
                'nup'         => $nup !== '' ? $nup : null,
                // Unidad en que se vendió la línea: registrarEntradaPorNC() convierte con ella.
                'id_unidad_medida' => !empty($l['id_unidad_medida']) ? (int) $l['id_unidad_medida'] : null,
            ];
        }
        return $lineas;
    }

    /** Cantidad para las observaciones del kardex: sin ceros sobrantes (1, 2.5, 0.453592). */
    private function fmtCantidad(float $cantidad): string
    {
        return rtrim(rtrim(number_format($cantidad, 6, '.', ''), '0'), '.');
    }

    private function idVentaPorNumero(int $idEmpresa, string $numDoc): ?int
    {
        $clave = $idEmpresa . '|' . $numDoc;
        if (!array_key_exists($clave, $this->ventaPorNumero)) {
            $this->ventaPorNumero[$clave] = $this->repo->getIdVentaPorNumero($idEmpresa, $numDoc);
        }
        return $this->ventaPorNumero[$clave];
    }

    /**
     * Divide lo devuelto por una NC entre los lotes/NUP que la factura original sacó, descontando
     * lo que otras NC vigentes del mismo documento ya devolvieron. Si el ítem viene de una línea
     * de la factura ($lineaOrigen, ver lineasFacturaParaNC()), primero se devuelve al lote / NUP
     * de esa línea; lo demás se reparte en el orden en que salió. Lo que no se pueda atribuir a un
     * lote (documento sin factura, sin salida registrada o exceso) queda sin lote, como antes.
     *
     * @return array<int,array{lote:?string,caducidad:?string,nup:?string,cantidad:float}>
     */
    private function repartirDevolucionPorOrigen(int $idEmpresa, int $idProducto, string $numDoc, string $codDoc, float $cantidad, ?array $lineaOrigen = null): array
    {
        $sinOrigen = [['lote' => null, 'caducidad' => null, 'nup' => null, 'cantidad' => $cantidad]];

        $disponibles = $this->disponiblesDevolucion($idEmpresa, trim($numDoc), $codDoc, $idProducto)[$idProducto] ?? [];
        if (!$disponibles) return $sinOrigen;

        // Ítem enlazado a su línea de factura: su lote / NUP va primero en el reparto.
        $loteLinea = $lineaOrigen['lote'] ?? null;
        $nupLinea  = $lineaOrigen['nup'] ?? null;
        if ($loteLinea !== null || $nupLinea !== null) {
            $deLaLinea = array_filter($disponibles, fn($d) =>
                ($loteLinea === null || $d['lote'] === $loteLinea) && ($nupLinea === null || $d['nup'] === $nupLinea));
            $disponibles = $deLaLinea + $disponibles;
        }

        $tramos = [];
        $restante = round($cantidad, 6);
        foreach ($disponibles as $d) {
            if ($restante <= 0) break;
            $disp = round($d['cantidad'], 6);
            if ($disp <= 0) continue;
            $toma = min($restante, $disp);
            $tramos[] = [
                'lote'      => $d['lote'] !== '' ? $d['lote'] : null,
                'caducidad' => $d['caducidad'] !== '' ? $d['caducidad'] : null,
                'nup'       => $d['nup'] !== '' ? $d['nup'] : null,
                'cantidad'  => $toma,
            ];
            $restante = round($restante - $toma, 6);
        }
        if ($restante > 0) {
            $tramos[] = ['lote' => null, 'caducidad' => null, 'nup' => null, 'cantidad' => $restante];
        }
        return $tramos;
    }

    /**
     * Lo que aún se puede devolver de cada lote / NUP que salió con una factura: lo que la factura
     * sacó (kardex; si no, lo escrito en sus líneas) menos lo que otras NC vigentes del mismo
     * documento ya devolvieron. Cantidades en la unidad del producto (la del kardex).
     * Con $idProducto = null, todos los productos de la factura en tres consultas en total.
     *
     * @return array<int,array<string,array{lote:string,nup:string,caducidad:string,cantidad:float}>>
     *         id_producto => [ 'lote|nup' => disponible ]
     */
    private function disponiblesDevolucion(int $idEmpresa, string $numDoc, string $codDoc, ?int $idProducto = null, ?int $excluirIdNc = null): array
    {
        if ($numDoc === '' || $codDoc !== '01') return [];
        $idVenta = $this->idVentaPorNumero($idEmpresa, $numDoc);
        if (!$idVenta) return [];

        // Por producto: el kardex de la salida manda; las líneas de la factura solo cubren a los
        // productos cuya salida no quedó registrada (mismo respaldo de siempre).
        $porProducto = [];
        foreach ($this->repo->getSalidasVentaProducto($idEmpresa, $idProducto, $idVenta) as $o) {
            $porProducto[(int) $o['id_producto']][] = $o;
        }
        $respaldo = [];
        foreach ($this->repo->getLotesDetalleVenta($idProducto, $idVenta) as $o) {
            $respaldo[(int) $o['id_producto']][] = $o;
        }
        $porProducto += $respaldo;

        $disponibles = [];
        foreach ($porProducto as $idProd => $origen) {
            foreach ($origen as $o) {
                $lote = trim((string) ($o['numero_lote'] ?? ''));
                // 'sin_lote': centinela de la factura cuando el lote no era obligatorio.
                if ($lote === 'sin_lote') $lote = '';
                $nup  = trim((string) ($o['nup'] ?? ''));
                $cad  = trim((string) ($o['fecha_caducidad'] ?? ''));
                if ($lote === '' && $nup === '' && $cad === '') continue;
                $k = $lote . '|' . $nup;
                if (!isset($disponibles[$idProd][$k])) {
                    $disponibles[$idProd][$k] = ['lote' => $lote, 'nup' => $nup, 'caducidad' => $cad, 'cantidad' => 0.0];
                }
                $disponibles[$idProd][$k]['cantidad'] += abs((float) $o['cantidad']);
                if ($disponibles[$idProd][$k]['caducidad'] === '' && $cad !== '') $disponibles[$idProd][$k]['caducidad'] = $cad;
            }
        }
        if (!$disponibles) return [];

        foreach ($this->repo->getDevueltoPorNcDeDocumento($idEmpresa, $idProducto, $numDoc, $excluirIdNc) as $d) {
            $k = $d['lote'] . '|' . $d['nup'];
            $idProd = (int) $d['id_producto'];
            if (isset($disponibles[$idProd][$k])) $disponibles[$idProd][$k]['cantidad'] -= (float) $d['cantidad'];
        }
        return $disponibles;
    }

    /**
     * Selector de Lote / NUP de la nota de crédito: por producto, los lotes y NUP que salieron con
     * la factura y lo que aún se puede devolver de cada uno. Solo lectura.
     * $excluirIdNc: la nota que se está editando (lo que ella devolvió vuelve a estar disponible).
     *
     * @return array<int,array<int,array{lote:string,nup:string,caducidad:string,disponible:float}>>
     */
    public function lotesDevolviblesFactura(int $idEmpresa, string $numDoc, string $codDoc = '01', ?int $excluirIdNc = null): array
    {
        $res = [];
        foreach ($this->disponiblesDevolucion($idEmpresa, trim($numDoc), $codDoc, null, $excluirIdNc) as $idProd => $lista) {
            foreach ($lista as $d) {
                $res[$idProd][] = [
                    'lote'       => $d['lote'],
                    'nup'        => $d['nup'],
                    'caducidad'  => $d['caducidad'],
                    'disponible' => max(0.0, round($d['cantidad'], 6)),
                ];
            }
        }
        return $res;
    }

    /**
     * Devolución al lote / NUP que eligió el usuario en la nota. Solo se acepta uno que haya salido
     * con la factura, y nunca más de lo que aún queda por devolver de él: si no, la nota no se guarda.
     *
     * @return array<int,array{lote:?string,caducidad:?string,nup:?string,cantidad:float}>
     */
    private function tramosLoteElegido(int $idEmpresa, int $idProducto, string $numDoc, string $codDoc, float $cantidad, string $lote, string $nup, string $nombreProducto): array
    {
        $disponibles = $this->disponiblesDevolucion($idEmpresa, trim($numDoc), $codDoc, $idProducto)[$idProducto] ?? [];
        $elegidos = array_filter($disponibles, fn($d) =>
            ($lote === '' || $d['lote'] === $lote) && ($nup === '' || $d['nup'] === $nup));

        $etiqueta = trim(($lote !== '' ? "lote {$lote}" : '') . ($nup !== '' ? ($lote !== '' ? ' / ' : '') . "NUP {$nup}" : ''));
        if (!$elegidos) {
            throw new \Exception("El {$etiqueta} de «{$nombreProducto}» no salió con la factura {$numDoc}. Elija uno de los lotes de esa factura.");
        }

        $disp = round(array_sum(array_column($elegidos, 'cantidad')), 6);
        if (round($cantidad, 6) > $disp + 0.000001) {
            throw new \Exception(
                "Del {$etiqueta} de «{$nombreProducto}» solo quedan {$this->fmtCantidad(max(0, $disp))} por devolver "
                . "en la factura {$numDoc} (la nota devuelve {$this->fmtCantidad($cantidad)}). Ajuste la cantidad o elija otro lote."
            );
        }

        $tramos = [];
        $restante = round($cantidad, 6);
        foreach ($elegidos as $d) {
            if ($restante <= 0) break;
            $toma = min($restante, round($d['cantidad'], 6));
            if ($toma <= 0) continue;
            $tramos[] = [
                'lote'      => $d['lote'] !== '' ? $d['lote'] : null,
                'caducidad' => $d['caducidad'] !== '' ? $d['caducidad'] : null,
                'nup'       => $d['nup'] !== '' ? $d['nup'] : null,
                'cantidad'  => $toma,
            ];
            $restante = round($restante - $toma, 6);
        }
        return $tramos;
    }

    public function revertirMovimientosPorReferencia(string $tipoRef, int $idRef, int $idEmpresa, int $idUsuario, bool $permitirNegativo = false): void
    {
        $sql = "SELECT id FROM inventario_kardex
                WHERE referencia_tipo = :tipo AND referencia_id = :id
                  AND id_empresa = :e AND eliminado = false";
        $db = \App\core\Database::getConnection();
        $st = $db->prepare($sql);
        $st->execute([':tipo' => $tipoRef, ':id' => $idRef, ':e' => $idEmpresa]);
        $movs = $st->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($movs as $m) {
            $this->eliminarMovimiento((int)$m['id'], $idEmpresa, $idUsuario, true, null, $permitirNegativo);
        }
    }

    /**
     * Edita desde /modulos/inventario un movimiento generado por un documento de
     * CORREGIBLES_CANTIDAD: todo menos el PRODUCTO y el TIPO (entrada/salida), que se fijan
     * desde el movimiento guardado aunque el formulario mande otros. El permiso de modificar
     * el módulo del documento lo exige el controlador.
     *
     *  - Cantidad y costo se escriben en la unidad elegida ($data['id_medida']) y se guardan en
     *    la del producto (6 CAJA X25 = 150; 10,00 la caja = 0,40 la unidad).
     *  - Costo vacío: se conserva el costo TOTAL del movimiento (los asientos que lo usan siguen
     *    cuadrando). Con costo: total = cantidad × costo; el asiento del documento NO se rehace
     *    (se devuelve `aviso_asiento`).
     *  - Bodega, lote, caducidad, NUP y observación, como en un ajuste. El documento no cambia.
     *  - El resto (candados de las dos bodegas, lote, stock negativo, período) lo hace
     *    actualizarMovimiento().
     *
     * @return array{aviso_asiento:?string}
     */
    public function editarMovimientoDocumento(int $id, array $data, int $idEmpresa, int $idUsuario): array
    {
        $mov = $this->repo->find($id, $idEmpresa);
        if (!$mov) {
            throw new \InvalidArgumentException('El movimiento no existe o está anulado.');
        }
        if (!isset(self::CORREGIBLES_CANTIDAD[$mov['referencia_tipo'] ?? ''])) {
            throw new \InvalidArgumentException('Este movimiento se corrige desde su documento, no desde Inventario.');
        }
        $cantidad = (float) str_replace(',', '.', (string) ($data['cantidad'] ?? '0'));
        if ($cantidad <= 0) {
            throw new \InvalidArgumentException('La cantidad debe ser mayor a 0.');
        }
        $costoTxt = trim(str_replace(',', '.', (string) ($data['costo_unitario'] ?? '')));
        $costo    = $costoTxt === '' ? null : (float) $costoTxt;
        if ($costo !== null && $costo < 0) {
            throw new \InvalidArgumentException('El costo no puede ser negativo.');
        }

        $idProducto   = (int) $mov['id_producto'];
        $idMedidaProd = $this->repo->getIdMedidaProducto($idProducto, $idEmpresa);
        $idMedida     = (int) ($data['id_medida'] ?? 0) ?: null;
        $conv  = $this->cantidadKardexLinea($cantidad, $idMedida, $idMedidaProd, $idEmpresa);
        $nueva = (float) $conv['cantidad'];

        $totalAnt = abs((float) $mov['costo_total']);
        $costoU = $costo !== null
            ? round($costo * $cantidad / $nueva, 6)
            : ($totalAnt > 0 ? round($totalAnt / $nueva, 6) : (float) $mov['costo_unitario']);
        $totalNuevo = round($nueva * $costoU, 2);

        $obsUsuario = trim((string) ($data['observaciones'] ?? ''));
        $obs = ($obsUsuario !== '' ? $obsUsuario : trim((string) ($mov['observaciones'] ?? '')))
            . ' | Editado el ' . date('d-m-Y H:i:s') . ' desde Inventario: cantidad '
            . $this->fmtCantidad(abs((float) $mov['cantidad'])) . ' → ' . $this->fmtCantidad($nueva) . $conv['nota']
            . (abs($totalNuevo - $totalAnt) >= 0.005
                ? ', costo total ' . number_format($totalAnt, 2, '.', '') . ' → ' . number_format($totalNuevo, 2, '.', '') : '');

        try {
        $this->actualizarMovimiento($id, [
            'id_producto'     => $idProducto,                    // fijo
            'tipo_movimiento' => $mov['tipo_movimiento'],        // fijo
            'id_bodega'       => (int) ($data['id_bodega'] ?? 0) ?: (int) $mov['id_bodega'],
            'cantidad'        => $nueva,
            'costo_unitario'  => $costoU,
            'id_medida'       => $idMedidaProd ?? (!empty($mov['id_medida']) ? (int) $mov['id_medida'] : null),
            'numero_lote'     => $data['numero_lote'] ?? null,
            'fecha_caducidad' => $data['fecha_caducidad'] ?? null,
            'nup'             => $data['nup'] ?? null,
            'observaciones'   => $obs,
            'cantidad_digitada' => $cantidad, 'id_medida_digitada' => $idMedida, 'costo_digitado' => $costo,
        ], $idEmpresa, $idUsuario, null, true);
        } catch (\PDOException $e) {
            throw $e; // error de base de datos: lo registra el controlador
        } catch (\Exception $e) {
            // actualizarMovimiento() lanza sus validaciones (stock negativo, lote sin saldo,
            // bodega sin acceso) como \Exception genérica: son mensajes para el usuario.
            if (get_class($e) === \Exception::class) {
                throw new \InvalidArgumentException($e->getMessage(), 0, $e);
            }
            throw $e;
        }

        $aviso = null;
        if (abs($totalNuevo - $totalAnt) >= 0.005 && in_array($mov['referencia_tipo'], self::COSTO_EN_ASIENTO, true)) {
            $aviso = 'El asiento contable del documento se armó con el costo anterior ('
                . number_format($totalAnt, 2) . ') y no se rehízo: revísalo o rehazlo desde el documento.';
        }
        return ['aviso_asiento' => $aviso];
    }

    public function actualizarMovimiento(int $id, array $data, int $idEmpresa, int $idUsuario, ?int $idUsuarioNivel = null, bool $deDocumento = false): void
    {
        $movOld = $this->repo->find($id, $idEmpresa);
        if (!$movOld) throw new \Exception("Movimiento no encontrado para actualizar.");

        // Restricción: No editar movimientos vinculados a documentos (Facturas, etc.), excepto Superadmin.
        // $deDocumento: lo llama editarMovimientoDocumento(), que ya validó el origen y fija producto y tipo.
        if (!$deDocumento) {
            $this->validarRestriccionMovimiento($movOld, false, $idUsuarioNivel);
        }
        // La edición no cambia la fecha del movimiento: basta con validar la que tiene.
        $this->validarPeriodoContable(
            (string) ($movOld['fecha_movimiento'] ?? ''),
            $idEmpresa,
            'No se puede modificar el movimiento: su fecha corresponde a un período contable cerrado.'
        );

        $db = \App\core\Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) $db->beginTransaction();

        try {
            // Validación de permisos de bodega (Nivel 1)
            $idBodega = (int)$data['id_bodega'];
            $nivel = (int)($_SESSION['nivel'] ?? 1);
            if (!$this->getBodegaService()->validarAccesoUsuario($idUsuario, $idBodega, $idEmpresa, $nivel)) {
                throw new \Exception("Acceso denegado. No tiene permisos para operar en la bodega de destino.");
            }

            // 1. Revertir impacto anterior. Si la edición cambia de producto o de bodega se tocan
            //    DOS saldos: el anterior pierde el movimiento y el nuevo lo recibe. Antes solo se
            //    bloqueaba y leía el anterior y el resultado se escribía en el nuevo: el saldo
            //    anterior conservaba el movimiento y el nuevo quedaba con un saldo ajeno.
            $idProdOld = (int) $movOld['id_producto'];
            $idBodOld  = (int) $movOld['id_bodega'];
            $idProdNew = (int) $data['id_producto'];
            $mismaClave = ($idProdOld === $idProdNew && $idBodOld === $idBodega);
            $claves = [[$idProdOld, $idBodOld], [$idProdNew, $idBodega]];
            sort($claves); // orden fijo: dos ediciones cruzadas no se bloquean entre sí
            foreach (array_unique($claves, SORT_REGULAR) as [$p, $b]) {
                $this->repo->lockStock($p, $b, $idEmpresa);
            }
            $stockActual = $this->repo->getStockActual($idProdNew, $idBodega, $idEmpresa);
            $stockBase   = $mismaClave ? $stockActual - (float)$movOld['cantidad'] : $stockActual;

            // 2. Calcular nuevo impacto
            $tipo      = $data['tipo_movimiento'];
            $newQtyRaw = abs((float)$data['cantidad']);
            $finalQty  = ($tipo === 'salida') ? -$newQtyRaw : $newQtyRaw;
            
            $stockPost = $stockBase + $finalQty;

            // Un movimiento de documento sobre un saldo que YA está en negativo (p. ej. la compra
            // ingresó 6 en vez de 150) se puede corregir si no lo empeora.
            $noEmpeora = $deDocumento && $mismaClave && $stockPost >= $stockActual - 0.0001;
            if ($stockPost < 0 && !$noEmpeora) {
                throw new \Exception("La actualización dejaría el stock de la bodega en negativo ({$stockPost}). Disponible sin este movimiento: {$stockBase}."
                    . ($deDocumento ? ' Si la compra que ingresó este producto también está mal, corrígela primero.' : ''));
            }

            // 2.1 Validación por lote si es salida
            if ($tipo === 'salida' && !empty($data['numero_lote'])) {
                $stockLoteActual = $this->repo->getStockLote((int)$data['id_producto'], (int)$data['id_bodega'], $idEmpresa, $data['numero_lote']);
                
                // Stock base del lote sin el movimiento anterior (si el anterior era del mismo lote)
                $stockLoteBase = $stockLoteActual;
                if (!$mismaClave) {
                    // El movimiento anterior era de otro producto o bodega: no cuenta en este lote.
                } elseif ($movOld['tipo_movimiento'] === 'salida' && $movOld['numero_lote'] === $data['numero_lote']) {
                    $stockLoteBase += abs((float)$movOld['cantidad']);
                } elseif ($movOld['tipo_movimiento'] === 'entrada' && $movOld['numero_lote'] === $data['numero_lote']) {
                    $stockLoteBase -= abs((float)$movOld['cantidad']);
                }

                if ($newQtyRaw > $stockLoteBase) {
                    throw new \Exception("Stock insuficiente en el lote '{$data['numero_lote']}'. Disponible: {$stockLoteBase}.");
                }
            }

            // 2.2 Costo: una salida de ajuste contabilizado sin costo se valora al costo promedio
            //     (igual que al crearla), para que el asiento no quede en cero.
            $contabiliza = !empty($movOld['contabiliza_ajuste']);
            $costoU = (float) ($data['costo_unitario'] ?? 0);
            if ($contabiliza && $tipo === 'salida' && $costoU <= 0) {
                $costoU = $this->repo->getCostoPromedio((int) $data['id_producto'], (int) $data['id_bodega'], $idEmpresa);
            }

            // 3. Actualizar registro
            $sql = "UPDATE inventario_kardex SET
                        id_producto = :prod, id_bodega = :bod, tipo_movimiento = :tipo,
                        cantidad = :cant, costo_unitario = :costo_u, costo_total = :costo_t,
                        stock_anterior = :stock_ant, stock_posterior = :stock_post,
                        numero_lote = :lote, fecha_caducidad = :cad, nup = :nup,
                        id_medida = :id_m,
                        observaciones = :obs, updated_at = CURRENT_TIMESTAMP, updated_by = :uid
                    WHERE id = :id AND id_empresa = :e";
            
            $st = $db->prepare($sql);
            $st->execute([
                ':prod'       => $data['id_producto'],
                ':bod'        => $data['id_bodega'],
                ':tipo'       => $tipo,
                ':cant'       => $finalQty,
                ':costo_u'    => $costoU,
                ':costo_t'    => round($newQtyRaw * $costoU, 2),
                ':stock_ant'  => $stockBase,
                ':stock_post' => $stockPost,
                ':lote'       => !empty($data['numero_lote'])     ? $data['numero_lote']     : null,
                ':cad'        => !empty($data['fecha_caducidad']) ? $data['fecha_caducidad'] : null,
                ':nup'        => !empty($data['nup'])             ? $data['nup']             : null,
                ':id_m'       => !empty($data['id_medida'])        ? (int)$data['id_medida']  : null,
                ':obs'        => $data['observaciones']   ?? 'Actualización manual',
                ':uid'        => $idUsuario,
                ':id'         => $id,
                ':e'          => $idEmpresa
            ]);

            // 4. Actualizar stock global
            $this->repo->actualizarStock((int)$data['id_producto'], (int)$data['id_bodega'], $idEmpresa, $stockPost, $idUsuario);

            // 4.1 Si cambió de producto o bodega, el saldo anterior se recalcula sin el movimiento.
            if (!$mismaClave) {
                $stockOld = $this->repo->getStockActual($idProdOld, $idBodOld, $idEmpresa);
                if ($stockOld < 0) {
                    throw new \Exception("La actualización dejaría en negativo ({$stockOld}) el stock del producto y bodega anteriores del movimiento.");
                }
                $this->repo->actualizarStock($idProdOld, $idBodOld, $idEmpresa, $stockOld, $idUsuario);
            }

            // 5. Ajuste que ya tiene asiento: se actualiza en la misma transacción (si el período
            //    está cerrado o falta una cuenta, la edición no se guarda y el asiento no se desfasa).
            $teniaAsiento = $contabiliza && !empty($movOld['id_asiento_contable']);
            if ($teniaAsiento) {
                $this->asientoAjuste()->procesarAsientoContable($id, $idEmpresa, $idUsuario);
            }

            $this->log->registrar($idUsuario, $idEmpresa, 'EDITAR_MOV', 'inventario_kardex', $id, $movOld, $data);

            if ($managedTransaction) $db->commit();

            // Sin asiento previo (p. ej. faltaba una cuenta): se intenta generarlo ahora.
            if ($contabiliza && !$teniaAsiento && $managedTransaction) {
                $this->asientoAjuste()->procesarSeguro($id, $idEmpresa, $idUsuario);
            }
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Orígenes cuyo movimiento se puede corregir en cantidad desde el detalle del movimiento
     * (Reporte de Inventarios), con la ruta del módulo cuyo permiso de MODIFICAR se exige.
     * Caso que lo motivó: una compra de 6 CAJA X25 ingresó 6 en vez de 150, y la consignación,
     * el reingreso de su facturación y la factura generada sacaron/metieron también 6.
     */
    public const CORREGIBLES_CANTIDAD = [
        'compra'              => 'modulos/compras',
        'nota_credito_compra' => 'modulos/compras',
        'CONSIGNACION_VENTA'  => 'modulos/consignaciones-ventas',
        'FACTURACION_CV'      => 'modulos/facturacion-cv',
        'factura_venta'       => 'modulos/factura-venta',
    ];

    /**
     * Corrige la CANTIDAD de un movimiento de kardex de los orígenes de CORREGIBLES_CANTIDAD,
     * p. ej. ingresaron/salieron 6 cuando eran 6 CAJA X25 = 150.
     *
     *  - Solo el kardex (el stock): el documento —compra, consignación, facturación, factura—
     *    no cambia sus cantidades, saldos, XML ni asiento. La compra lee su «Enviado» del
     *    kardex, así que en ella sí se ve la corrección.
     *  - La cantidad puede venir en otra unidad del mismo tipo ($idMedida): se convierte a la
     *    del producto. Conserva el sentido (entrada/salida) del movimiento.
     *  - Sin $costo: el costo TOTAL del movimiento se conserva y se reparte entre la nueva
     *    cantidad (cambia el costo unitario). Así los asientos que se armaron con ese costo
     *    (costo de la consignación, reingreso, costo de ventas) siguen cuadrando sin
     *    regenerarse: 6 a 10,00 = 60,00 pasan a ser 150 a 0,40 = 60,00.
     *  - Con $costo: es el costo unitario EN LA UNIDAD ELEGIDA ($idMedida; 10,00 la caja) y el
     *    total pasa a ser cantidad × costo. Cambia el valor del movimiento: en los orígenes de
     *    COSTO_EN_ASIENTO el asiento del documento NO se rehace solo (se devuelve
     *    `aviso_asiento`); en la compra su asiento sale de la factura, no del kardex.
     *  - Se puede corregir solo el costo (misma cantidad).
     *  - Bajo candado del producto/bodega (§8), en transacción, con período contable abierto
     *    y auditoría. No deja la bodega en negativo: por eso la compra se corrige primero.
     *
     * @return array{antes:float,despues:float,nota:string,costo_antes:float,costo_despues:float,aviso_asiento:?string}
     */
    public function corregirCantidadMovimiento(int $idKardex, float $cantidad, ?int $idMedida, int $idEmpresa, int $idUsuario, ?float $costo = null): array
    {
        if ($costo !== null && $costo < 0) {
            throw new \InvalidArgumentException('El costo no puede ser negativo.');
        }
        if ($cantidad <= 0) {
            throw new \InvalidArgumentException('La cantidad debe ser mayor a 0.');
        }
        $mov = $this->repo->find($idKardex, $idEmpresa);
        if (!$mov) {
            throw new \InvalidArgumentException('El movimiento no existe o está anulado.');
        }
        if (!isset(self::CORREGIBLES_CANTIDAD[$mov['referencia_tipo'] ?? ''])) {
            throw new \InvalidArgumentException('La cantidad de este tipo de movimiento no se corrige aquí: se corrige desde su documento.');
        }
        $this->validarPeriodoContable(
            (string) ($mov['fecha_movimiento'] ?? ''),
            $idEmpresa,
            'No se puede corregir el movimiento: su fecha corresponde a un período contable cerrado.'
        );

        $idProducto = (int) $mov['id_producto'];
        $idBodega   = (int) $mov['id_bodega'];
        $nivel      = (int) ($_SESSION['nivel'] ?? 1);
        if (!$this->getBodegaService()->validarAccesoUsuario($idUsuario, $idBodega, $idEmpresa, $nivel)) {
            throw new \InvalidArgumentException('No tiene acceso a la bodega de este movimiento.');
        }

        $idMedidaProd = $this->repo->getIdMedidaProducto($idProducto, $idEmpresa);
        $conv = $this->cantidadKardexLinea($cantidad, $idMedida, $idMedidaProd, $idEmpresa);
        $nueva = (float) $conv['cantidad'];
        $esSalida = ((float) $mov['cantidad'] < 0); // conserva el sentido del movimiento
        $nuevaFirmada = $esSalida ? -$nueva : $nueva;
        $anterior = (float) $mov['cantidad'];
        $costoTotalAnt = abs((float) $mov['costo_total']);
        $costoUnitAnt  = (float) $mov['costo_unitario'];
        if ($costo !== null) {
            // Costo escrito en la unidad elegida → por unidad del producto (10,00 la caja de 25 = 0,40).
            $costoTotal = round($costo * $cantidad, 2);
            $costoUnit  = round($costo * $cantidad / $nueva, 6);
        } else {
            $costoTotal = $costoTotalAnt;
            $costoUnit  = $costoTotalAnt > 0 ? round($costoTotalAnt / $nueva, 6) : $costoUnitAnt;
        }
        $cambiaCantidad = abs($nuevaFirmada - $anterior) >= 0.000001;
        $cambiaCosto    = abs($costoTotal - $costoTotalAnt) >= 0.005 || abs($costoUnit - $costoUnitAnt) >= 0.000001;
        if (!$cambiaCantidad && !$cambiaCosto) {
            throw new \InvalidArgumentException('La cantidad y el costo son los mismos que ya tiene el movimiento.');
        }

        $db = \App\core\Database::getConnection();
        $propia = !$db->inTransaction();
        if ($propia) $db->beginTransaction();
        try {
            $this->repo->lockStock($idProducto, $idBodega, $idEmpresa);
            $stockHoy = $this->repo->getStockActual($idProducto, $idBodega, $idEmpresa);
            $stock = $stockHoy - $anterior + $nuevaFirmada;
            // Sobre un saldo que ya está en negativo se permite la corrección que no lo empeora.
            if ($stock < -0.0001 && $stock < $stockHoy - 0.0001) {
                throw new \InvalidArgumentException("La corrección dejaría el stock de la bodega en negativo ({$this->fmtCantidad($stock)}). Si también corriges la compra que ingresó este producto, corrígela primero.");
            }

            $obs = trim((string) ($mov['observaciones'] ?? ''))
                . ' | Corregido el ' . date('d-m-Y H:i:s') . ':'
                . ($cambiaCantidad ? ' cantidad ' . $this->fmtCantidad(abs($anterior)) . ' → ' . $this->fmtCantidad($nueva) . $conv['nota'] : '')
                . ($cambiaCosto ? ' costo total ' . number_format($costoTotalAnt, 2, '.', '') . ' → ' . number_format($costoTotal, 2, '.', '') : '');

            $this->repo->corregirCantidadMovimiento(
                $idKardex, $idEmpresa, $nuevaFirmada, $costoUnit,
                // Conserva el signo con que el movimiento guardaba su costo total.
                ((float) $mov['costo_total'] < 0 ? -$costoTotal : $costoTotal),
                (float) $mov['stock_anterior'] + $nuevaFirmada,
                $idMedidaProd ?? (!empty($mov['id_medida']) ? (int) $mov['id_medida'] : null),
                $obs, $idUsuario
            );
            $this->repo->actualizarStock($idProducto, $idBodega, $idEmpresa, $stock, $idUsuario);

            $this->log->registrar($idUsuario, $idEmpresa, 'CORREGIR_CANTIDAD_MOV', 'inventario_kardex', $idKardex,
                ['cantidad' => $anterior, 'costo_unitario' => $costoUnitAnt, 'costo_total' => (float) $mov['costo_total']],
                ['cantidad' => $nuevaFirmada, 'costo_unitario' => $costoUnit, 'costo_total' => $costoTotal,
                 'cantidad_digitada' => $cantidad, 'costo_digitado' => $costo,
                 'id_medida_digitada' => $idMedida, 'stock_bodega' => $stock]);

            if ($propia) $db->commit();
        } catch (\Throwable $e) {
            if ($propia && $db->inTransaction()) $db->rollBack();
            throw $e;
        }

        $aviso = null;
        if (abs($costoTotal - $costoTotalAnt) >= 0.005 && in_array($mov['referencia_tipo'], self::COSTO_EN_ASIENTO, true)) {
            $aviso = 'El asiento contable de este documento se armó con el costo anterior ('
                . number_format($costoTotalAnt, 2) . ') y no se rehízo: revísalo o rehazlo desde el documento.';
        }

        return ['antes' => abs($anterior), 'despues' => $nueva, 'nota' => $conv['nota'],
                'costo_antes' => $costoTotalAnt, 'costo_despues' => $costoTotal, 'aviso_asiento' => $aviso];
    }

    /** Orígenes cuyo asiento contable se arma con el costo del kardex (no con el documento). */
    private const COSTO_EN_ASIENTO = ['CONSIGNACION_VENTA', 'FACTURACION_CV', 'factura_venta'];

    // ────────────────────────────────────────────────────────────────
    // CONSULTAS PARA VISTAS
    // ────────────────────────────────────────────────────────────────

    public function getKardex(int $idEmpresa, array $filtros, int $page, int $perPage): array
    {
        return $this->repo->getKardex($idEmpresa, $filtros, $page, $perPage);
    }

    public function getStockResumen(int $idEmpresa, array $filtros = [], int $page = 1, int $perPage = 20): array
    {
        return $this->repo->getStockResumen($idEmpresa, $filtros, $page, $perPage);
    }

    /** Categorías con movimientos (select del modal de filtros de Movimientos de Inventario). */
    public function getCategoriasConMovimientos(int $idEmpresa): array
    {
        return $this->repo->getCategoriasConMovimientos($idEmpresa);
    }

    public function getResumenEstadistico(int $idEmpresa): array
    {
        return $this->repo->getResumenEstadistico($idEmpresa);
    }

    /**
     * Valida si un movimiento puede ser gestionado manualmente.
     * Los movimientos vinculados a documentos externos (Facturas, Compras) están bloqueados.
     * Bypass: 
     *  1. Si ignorarRestriccion es true (procesos automáticos del sistema).
     *  2. Si el usuario es nivel 3 (Superadmin).
     *  3. Si el documento de referencia (ej. factura) ya ha sido eliminado.
     */
    private function validarRestriccionMovimiento(array $mov, bool $ignorarRestriccion = false, ?int $nivelUsuario = null, bool $permitirAnularCompra = false): void
    {
        if ($ignorarRestriccion === true) return;

        $tipo = $mov['referencia_tipo'] ?? null;
        $idRef = (int)($mov['referencia_id'] ?? 0);

        // Excepción explícita: anular/habilitar (NO editar sus datos, eso sigue bloqueado)
        // un movimiento generado por una compra, directamente desde /modulos/inventario —
        // sin tener que ir a editar/eliminar la compra para revertirlo.
        if ($permitirAnularCompra && in_array($tipo, ['compra', 'nota_credito_compra'], true)) {
            return;
        }

        if (!empty($tipo) && $tipo !== 'ajuste_manual') {
            // Caso especial: Si el documento de origen ya está eliminado, permitimos la limpieza manual del inventario
            if ($this->origenEliminado($mov)) {
                return; // El origen está eliminado, permitimos procesar el movimiento en Kardex
            }

            $nombreRef = ucwords(str_replace('_', ' ', $tipo));
            throw new \Exception("Este movimiento está vinculado a [{$nombreRef} #{$mov['referencia_id']}]. No puede ser modificado manualmente desde el Kardex. Por favor, gestione el documento original.");
        }
    }

    /**
     * ¿El documento de origen del movimiento está eliminado? Solo para los orígenes de
     * TABLA_ORIGEN; ante la duda (tabla inexistente, error de consulta) responde false.
     */
    private function origenEliminado(array $mov): bool
    {
        $tabla = self::TABLA_ORIGEN[$mov['referencia_tipo'] ?? ''] ?? null;
        $idRef = (int) ($mov['referencia_id'] ?? 0);
        if ($tabla === null || $idRef <= 0) return false;
        try {
            return $this->repo->getIdsOrigenEliminados($tabla, (int) $mov['id_empresa'], [$idRef]) !== [];
        } catch (\Throwable $e) {
            return false;
        }
    }
}
