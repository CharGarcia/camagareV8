<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\ReciboVentaRepository;
use App\repositories\modulos\EmpresaRepository;
use App\Rules\modulos\ReciboVentaRules;
use App\Services\LogSistemaService;
use App\core\Database;

/**
 * Lógica de negocio del módulo Recibos de Venta.
 * Espejo simplificado de FacturaVentaService: mismos ítems, cálculo de
 * impuestos, inventario y asiento contable, pero SIN SRI/XML/clave de acceso,
 * notas de crédito, retenciones ni casilleros de declaración.
 *
 * El toggle "con_impuestos" se calcula en el frontend (igual que factura pero
 * sin sumar IVA/ICE cuando está desactivado); aquí solo se persiste la bandera
 * y los impuestos que llegan (cero cuando es "sin impuestos").
 */
class ReciboVentaService
{
    use \App\Traits\PeriodoContableTrait;

    private ReciboVentaRepository $repository;
    private ReciboVentaRules $rules;
    private LogSistemaService $logService;
    private ?BodegaService $bodegaService = null;
    private ?InventarioService $inventarioService = null;
    private ?EmpresaRepository $empresaRepository = null;
    private ?string $lastAsientoWarning = null;

    /** Tipo de referencia usado en el kardex y en el asiento contable. */
    private const REF_TIPO = 'recibo_venta';

    public function getLastAsientoWarning(): ?string
    {
        return $this->lastAsientoWarning;
    }

    public function __construct(ReciboVentaRepository $repository, ReciboVentaRules $rules, LogSistemaService $logService)
    {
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

    private function getEmpresaRepository(): EmpresaRepository
    {
        if ($this->empresaRepository === null) {
            $this->empresaRepository = new EmpresaRepository();
        }
        return $this->empresaRepository;
    }

    public function getListado(int $idEmpresa, string $buscar = '', int $page = 1, int $perPage = 20, string $ordenCol = 'fecha_emision', string $ordenDir = 'DESC', ?int $idUsuario = null): array
    {
        return $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuario);
    }

    private function validarSecuencial(array $data, ?int $excluirId = null): void
    {
        if ($this->repository->existeSecuencial(
            (int) $data['id_empresa'],
            (int) $data['id_establecimiento'],
            (int) $data['id_punto_emision'],
            (string) $data['secuencial'],
            $excluirId
        )) {
            throw new \Exception(\App\Services\SecuencialService::mensajeRepetido((int) $data['id_punto_emision'], (int) $data['id_empresa'], 'Recibos de venta', (string) $data['secuencial'], $data['fecha_emision'] ?? null, $excluirId !== null));
        }
    }

    /**
     * Enriquece cada detalle con la info de control de inventario del producto y
     * normaliza el nombre. Devuelve el arreglo modificado.
     */
    private function enriquecerDetalles(array &$data, ?array $estConfig = null): void
    {
        if (!empty($data['detalles']) && is_array($data['detalles'])) {
            foreach ($data['detalles'] as &$det) {
                // Normalizar espacios en texto libre (concepto/descripción escrita a mano):
                // colapsa espacios dobles y saltos de línea a un solo espacio, y recorta
                // los extremos.
                $normalizarTexto = fn($s) => trim(preg_replace('/\s+/u', ' ', (string) $s));
                if (!empty($det['descripcion'])) {
                    $det['descripcion'] = $normalizarTexto($det['descripcion']);
                }
                if (!empty($det['nombre'])) {
                    $det['nombre'] = $normalizarTexto($det['nombre']);
                }

                if (empty($det['nombre']) && !empty($det['descripcion'])) {
                    $det['nombre'] = $det['descripcion'];
                }
                // Ítem libre con el código de un producto existente: si la configuración
                // permite editar la descripción, se usa ese producto con la descripción escrita.
                \App\Helpers\DescripcionItemDocumento::enlazarCodigoExistente($det, (int) $data['id_empresa'], $estConfig, $this->getInventarioService()->getProductoRepository());

                if (!empty($det['id_producto'])) {
                    $infoInv = $this->getInventarioService()->getProductoRepository()->getInfoControlInventario((int)$det['id_producto'], (int)$data['id_empresa']);
                    $det['inventariable']   = $infoInv['inventariable'] ?? false;
                    $det['tipo_produccion'] = $infoInv['tipo_produccion'] ?? '';
                }
            }
            unset($det);
        }
    }

    /**
     * Normaliza lotes y valida stock acumulado (si el establecimiento exige
     * solo stock positivo). Idéntico a factura pero excluyendo por REF_TIPO.
     */
    private function normalizarYValidarStock(array &$data, ?array $estConfig, ?int $idActual): void
    {
        if (!$estConfig || empty($data['detalles']) || !is_array($data['detalles'])) {
            return;
        }
        $toBool = fn($v) => ($v === true || $v === 't' || $v === 'true' || $v === 1 || $v === '1');

        $cantidadesAgregadas = [];
        foreach ($data['detalles'] as &$det) {
            if (!empty($det['id_producto'])) {
                $afectaInv = $toBool($estConfig['facturacion_inventario'] ?? false);
                $obliLotes = $toBool($estConfig['obligatorio_lotes'] ?? false);

                if ($det['inventariable'] && $afectaInv && ($det['tipo_produccion'] ?? '') !== '02' && empty($det['es_libre'])) {
                    if (!$obliLotes && empty($det['lote'])) {
                        $det['lote'] = 'sin_lote';
                        // La caducidad ya NO se rellena con la fecha de hoy (misma corrección
                        // que en FacturaVentaService): esa fecha centinela se leía luego como
                        // un vencimiento real y desordenaba la elección automática de lote.
                        // Su obligatoriedad la comprueba rules->validar(), que corre antes.
                        // El NUP NO se toca aquí: es independiente del lote (no forma parte
                        // de la clave de agregación de stock de abajo) y tiene su propia
                        // obligatoriedad (obligatorio_nup) — ver FacturaVentaService, mismo fix.
                    }
                    $key = (int)$det['id_producto'] . '_' . (int)($det['id_bodega'] ?? ($data['id_bodega'] ?? 0)) . '_' . ($det['lote'] ?? 'sin_lote');
                    $cantidadesAgregadas[$key] = ($cantidadesAgregadas[$key] ?? 0) + (float)($det['cantidad'] ?? 0);
                }
            }
        }
        unset($det);

        $soloStockPos = $toBool($estConfig['factura_solo_stock_positivo'] ?? false);
        if (!$soloStockPos) {
            return;
        }

        $validados = [];
        foreach ($data['detalles'] as $det) {
            if (!empty($det['id_producto']) && ($det['inventariable'] ?? false) && empty($det['es_libre']) && ($det['tipo_produccion'] ?? '') !== '02') {
                $key = (int)$det['id_producto'] . '_' . (int)($det['id_bodega'] ?? ($data['id_bodega'] ?? 0)) . '_' . ($det['lote'] ?? 'sin_lote');
                if (!in_array($key, $validados)) {
                    $stockTotal = $this->getInventarioService()->getRepository()->getStockActual(
                        (int)$det['id_producto'],
                        (int)($det['id_bodega'] ?? ($data['id_bodega'] ?? 0)),
                        (int)$data['id_empresa'],
                        $idActual,
                        ($idActual ? self::REF_TIPO : null),
                        (!empty($det['lote']) && $det['lote'] !== 'sin_lote') ? (string)$det['lote'] : null
                    );
                    $cantidadAcumulada = $cantidadesAgregadas[$key];
                    if ($stockTotal < $cantidadAcumulada) {
                        throw new \Exception("Stock insuficiente para el producto: " . ($det['nombre'] ?? 'Producto') . " (Lote: ".($det['lote'] ?? 'sin_lote')."). Saldo actual: {$stockTotal}, Requerido en recibo: {$cantidadAcumulada}. Es posible que otro usuario haya facturado este producto justo ahora. Actualiza la pantalla y vuelve a intentar.");
                    }
                    $validados[] = $key;
                }
            }
        }
    }

    /** Persiste detalles, impuestos, lotes, pagos e info adicional (crear/editar). */
    private function guardarLineas(int $idRecibo, array &$data, int $idEmpresa, int $idUsuario): void
    {
        if (!empty($data['detalles']) && is_array($data['detalles'])) {
            foreach ($data['detalles'] as &$d) {
                if (!empty($d['es_libre']) && $d['es_libre'] == '1' && empty($d['id_producto'])) {
                    $servicioLibre = $this->repository->crearServicioLibre(
                        $idEmpresa,
                        $idUsuario,
                        $d['nombre'] ?? ($d['descripcion'] ?? ''),
                        (float) ($d['precio_unitario'] ?? 0),
                        isset($d['porcentaje_iva']) ? (float) $d['porcentaje_iva'] : null,
                        isset($d['codigo_porcentaje']) ? (string) $d['codigo_porcentaje'] : null,
                        isset($d['codigo_principal']) ? (string) $d['codigo_principal'] : null
                    );
                    $d['id_producto']      = $servicioLibre['id'];
                    // El frontend manda "__LIBRE__" como bandera en codigo_principal;
                    // reemplazarlo por el código real del catálogo recién creado, si no
                    // el PDF/listados muestran el literal en vez del código (p. ej. S001).
                    $d['codigo_principal'] = $servicioLibre['codigo'];
                }
                $d['id_recibo'] = $idRecibo;
                $idDetalle      = $this->repository->insertDetalle($d);
                $d['id']        = $idDetalle;

                if (!empty($d['id_producto_variante'])) {
                    $this->repository->setDetalleVariante($idDetalle, (int) $d['id_producto_variante']);
                }

                if (!empty($d['lote']) || !empty($d['caducidad']) || !empty($d['nup'])) {
                    $this->repository->updateDetalleLoteNup($idDetalle, [
                        'numero_lote'     => !empty($d['lote'])      ? $d['lote']      : null,
                        'fecha_caducidad' => !empty($d['caducidad']) ? $d['caducidad'] : null,
                        'nup'             => !empty($d['nup'])       ? $d['nup']       : null,
                    ]);
                }

                if (!empty($d['impuestos'])) {
                    foreach ($d['impuestos'] as $imp) {
                        foreach (['codigo_impuesto', 'codigo_porcentaje'] as $campoImp) {
                            $valorImp = (string) ($imp[$campoImp] ?? '');
                            if (mb_strlen($valorImp) > 5) {
                                // recibos_venta_detalle_impuestos.codigo_impuesto/codigo_porcentaje
                                // son VARCHAR(5). El código ICE de un producto permite hasta 20 —
                                // sin este chequeo, revienta con un error críptico de truncado.
                                throw new \Exception(
                                    "El código de impuesto '{$valorImp}' no es válido (máximo 5 caracteres). "
                                    . "Si es un código ICE, revisa el código ICE configurado en el producto."
                                );
                            }
                        }
                        $imp['id_recibo_detalle'] = $idDetalle;
                        $this->repository->insertImpuesto($imp);
                    }
                }
            }
            unset($d);
        }

        if (!empty($data['pagos']) && is_array($data['pagos'])) {
            foreach ($data['pagos'] as $p) {
                $codigoFp = (string) ($p['forma_pago'] ?? '');
                if (mb_strlen($codigoFp) > 5) {
                    // recibos_venta_pagos.forma_pago es VARCHAR(5) (código SRI). Un valor
                    // más largo (select mal seleccionado, o el valor "histórico" que el
                    // frontend inyecta para mostrar una forma de pago desactivada al
                    // reabrir) revienta con un error críptico de truncado en Postgres.
                    throw new \Exception(
                        "La forma de pago '{$codigoFp}' no es un código SRI válido (máximo 5 caracteres). "
                        . "Vuelve a seleccionarla desde la lista en la pestaña Formas de pago."
                    );
                }
                $p['id_recibo'] = $idRecibo;
                $this->repository->insertPago($p);
            }
        }

        if (!empty($data['info_adicional']) && is_array($data['info_adicional'])) {
            foreach ($data['info_adicional'] as $ia) {
                $ia['id_recibo'] = $idRecibo;
                $this->repository->insertInfoAdicional($ia);
            }
        }
    }

    public function crear(array $data): int
    {
        $this->validarPeriodoContable(
            $data["fecha_emision"] ?? null,
            (int) ($data["id_empresa"] ?? 0),
            "No se puede emitir el recibo porque el período contable de esa fecha está cerrado."
        );

        $this->validarSecuencial($data);

        $empresaConfig = $data['empresa_config'] ?? [];
        $data['tipo_ambiente'] = (string) ($empresaConfig['tipo_ambiente'] ?? '1');
        // El recibo nace como BORRADOR (editable). Se puede anular (queda visible, sin
        // validez, conservando su número) o eliminar (borrado lógico, libera la numeración).
        $data['estado'] = $data['estado'] ?? 'borrador';

        $estConfig   = $this->getEmpresaRepository()->getEstablecimientoConfig((int)$data['id_establecimiento']);
        $clienteInfo = $this->repository->getTipoIdCliente((int)$data['id_cliente'], (int)$data['id_empresa']);
        $data['tipo_id_cliente'] = $clienteInfo['tipo_id'] ?? '';
        if (($clienteInfo['es_consumidor_final'] ?? false) || $data['tipo_id_cliente'] === '07') {
            $data['tipo_id_cliente'] = '07';
        }

        $this->enriquecerDetalles($data, $estConfig ?: null);
        // IVA recalculado en el servidor con la configuración de facturación de la serie
        // (al subtotal / línea por línea): no se guarda lo que mande quien llama.
        // Un recibo "sin impuestos" no lleva IVA: se deja tal cual.
        if (\App\Helpers\Booleano::es($data['con_impuestos'] ?? true)) {
            $data = \App\Helpers\CalculoIvaDocumento::normalizar($data, 'el recibo');
        }
        $this->rules->validar($data, $estConfig ?? []);
        $this->normalizarYValidarStock($data, $estConfig, null);

        $db = Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) $db->beginTransaction();

        try {
            $idEmpresa = (int) $data['id_empresa'];
            $idUsuario = (int) $data['id_usuario'];
            $nivel     = (int) ($_SESSION['nivel'] ?? 1);

            $idBodega = (int) ($data['id_bodega'] ?? 0);
            if ($idBodega > 0 && !$this->getBodegaService()->validarAccesoUsuario($idUsuario, $idBodega, $idEmpresa, $nivel)) {
                throw new \Exception('Acceso denegado a la bodega seleccionada.');
            }

            $idRecibo = $this->repository->insertCabecera($data);
            $this->repository->setCajaSesion($idRecibo, !empty($data['id_caja_sesion']) ? (int) $data['id_caja_sesion'] : null);
            $this->guardarLineas($idRecibo, $data, $idEmpresa, $idUsuario);

            // Descripción editada por el usuario en el modal: el mismo código queda con la
            // descripción nueva también en el catálogo (si Empresa → Facturación lo permite).
            \App\Services\modulos\DescripcionProductoDocumentoService::actualizarCatalogo(
                $data['detalles'] ?? [], $idEmpresa, $idUsuario, $estConfig ?: null,
                $this->getInventarioService()->getProductoRepository(), $this->logService, 'recibos_venta'
            );

            $this->logService->registrar(
                $idUsuario, $idEmpresa, 'CREAR', 'recibos_venta_cabecera', $idRecibo,
                null, ['id_recibo' => $idRecibo, 'total' => $data['importe_total'] ?? 0]
            );

            $numRecibo = $data['establecimiento'] . '-' . $data['punto_emision'] . '-' . str_pad((string)$data['secuencial'], 9, '0', STR_PAD_LEFT);
            $this->getInventarioService()->procesarSalidaPorVenta(
                $idRecibo, $data['detalles'] ?? [], (int)$data['id_establecimiento'],
                $idEmpresa, $idUsuario, "Recibo # $numRecibo", false, self::REF_TIPO
            );

            if ($managedTransaction) $db->commit();
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) $db->rollBack();
            throw $e;
        }

        // El asiento contable YA NO se genera al crear el recibo. Lo genera la sincronización
        // de contabilidad (SincronizadorAsientosService) para los recibos sin asiento. Así,
        // crear el recibo nunca falla por cuentas contables sin configurar.
        $this->lastAsientoWarning = null;

        return $idRecibo;
    }

    public function actualizar(int $id, array $data): int
    {
        $cabecera = $this->repository->getPorId($id);
        if (!$cabecera || (int)($cabecera['id_empresa'] ?? 0) !== (int)$data['id_empresa']) {
            throw new \Exception('Recibo no encontrado.');
        }
        if (($cabecera['estado'] ?? '') === 'anulado') {
            throw new \Exception('No se puede modificar un recibo anulado.');
        }
        // Emitido = pagado por completo, en firme y con asiento (ver emitirSiPagados). Editarlo
        // dejaría desfasados el asiento y los cobros: para corregirlo hay que anularlo
        // (decisión del usuario, 04-10-2026). Facturado ya lo bloqueaba el modal; aquí también.
        if (($cabecera['estado'] ?? '') === 'emitido') {
            throw new \Exception('Este recibo ya está emitido (pagado por completo) y no se puede modificar. '
                . 'Para corregirlo, anúlelo y emita uno nuevo.');
        }
        if (($cabecera['estado'] ?? '') === 'facturado') {
            throw new \Exception('Este recibo ya fue facturado y no se puede modificar: los cambios se hacen en la factura generada.');
        }

        $this->validarPeriodoContableAlModificar(
            $cabecera['fecha_emision'] ?? null,
            $data['fecha_emision'] ?? null,
            (int) $data['id_empresa'],
            'el recibo'
        );

        $this->validarSecuencial($data, $id);

        $empresaConfig = $data['empresa_config'] ?? [];
        $data['tipo_ambiente'] = (string) ($empresaConfig['tipo_ambiente'] ?? ($cabecera['tipo_ambiente'] ?? '1'));

        $estConfig   = $this->getEmpresaRepository()->getEstablecimientoConfig((int)$data['id_establecimiento']);
        $clienteInfo = $this->repository->getTipoIdCliente((int)$data['id_cliente'], (int)$data['id_empresa']);
        $data['tipo_id_cliente'] = $clienteInfo['tipo_id'] ?? '';
        if (($clienteInfo['es_consumidor_final'] ?? false) || $data['tipo_id_cliente'] === '07') {
            $data['tipo_id_cliente'] = '07';
        }

        $this->enriquecerDetalles($data, $estConfig ?: null);
        // IVA recalculado en el servidor con la configuración de facturación de la serie
        // (al subtotal / línea por línea): no se guarda lo que mande quien llama.
        // Un recibo "sin impuestos" no lleva IVA: se deja tal cual.
        if (\App\Helpers\Booleano::es($data['con_impuestos'] ?? true)) {
            $data = \App\Helpers\CalculoIvaDocumento::normalizar($data, 'el recibo');
        }
        $this->rules->validar($data, $estConfig ?? []);
        $this->normalizarYValidarStock($data, $estConfig, $id);

        $db = Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) $db->beginTransaction();

        try {
            $idEmpresa = (int) $data['id_empresa'];
            $idUsuario = (int) $data['id_usuario'];
            $nivel     = (int) ($_SESSION['nivel'] ?? 1);

            $idBodega = (int) ($data['id_bodega'] ?? 0);
            if ($idBodega > 0 && !$this->getBodegaService()->validarAccesoUsuario($idUsuario, $idBodega, $idEmpresa, $nivel)) {
                throw new \Exception('Acceso denegado a la bodega seleccionada.');
            }

            $this->repository->updateCabecera($id, $data);
            $this->repository->deleteDetalles($id);
            $this->repository->deletePagos($id);
            $this->repository->deleteInfoAdicional($id);
            $this->guardarLineas($id, $data, $idEmpresa, $idUsuario);

            // Descripción editada por el usuario en el modal: el mismo código queda con la
            // descripción nueva también en el catálogo (si Empresa → Facturación lo permite).
            \App\Services\modulos\DescripcionProductoDocumentoService::actualizarCatalogo(
                $data['detalles'] ?? [], $idEmpresa, $idUsuario, $estConfig ?: null,
                $this->getInventarioService()->getProductoRepository(), $this->logService, 'recibos_venta'
            );

            $this->logService->registrar(
                $idUsuario, $idEmpresa, 'MODIFICAR', 'recibos_venta_cabecera', $id,
                $cabecera, ['id_recibo' => $id, 'total' => $data['importe_total'] ?? 0]
            );

            $numRecibo = $data['establecimiento'] . '-' . $data['punto_emision'] . '-' . str_pad((string)$data['secuencial'], 9, '0', STR_PAD_LEFT);
            // El revert solo debe bloquearse por stock negativo si la empresa exige stock
            // positivo; si esa opción está desmarcada, el negativo es válido para ella.
            $toBoolRevert = fn($v) => ($v === true || $v === 't' || $v === 'true' || $v === 1 || $v === '1');
            $soloStockPositivo = $toBoolRevert($estConfig['factura_solo_stock_positivo'] ?? false);
            $this->getInventarioService()->revertirMovimientosPorReferencia(self::REF_TIPO, $id, $idEmpresa, $idUsuario, !$soloStockPositivo);
            $this->getInventarioService()->procesarSalidaPorVenta(
                $id, $data['detalles'] ?? [], (int)$data['id_establecimiento'],
                $idEmpresa, $idUsuario, "Recibo # $numRecibo", true, self::REF_TIPO
            );

            // Devengado de suscripciones (NIIF 15): las líneas se reemplazaron, el cronograma
            // del recibo (si lo generó una suscripción) se rehace con las líneas nuevas.
            SuscripcionDevengoService::crear()->rehacerCronogramaDocumento($idEmpresa, $idUsuario, 'recibo', $id);

            if ($managedTransaction) $db->commit();
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) $db->rollBack();
            throw $e;
        }

        // El asiento contable YA NO se genera al actualizar el recibo. Lo genera la
        // sincronización de contabilidad (SincronizadorAsientosService) para los recibos
        // sin asiento. Así, actualizar el recibo nunca falla por cuentas sin configurar.
        $this->lastAsientoWarning = null;

        return $id;
    }

    public function getPorId(int $id, int $idEmpresa): ?array
    {
        $res = $this->repository->getPorId($id);
        if (!$res || (int)$res['id_empresa'] !== $idEmpresa) return null;

        $res['detalles'] = $this->repository->getDetalles($id);
        foreach ($res['detalles'] as &$d) {
            $d['impuestos'] = $this->repository->getImpuestosDetalle((int)$d['id']);
        }
        unset($d);

        $res['pagos']          = $this->repository->getPagos($id);
        $res['info_adicional'] = $this->repository->getInfoAdicional($id);

        return $res;
    }

    /** Anula los ingresos (cobros) activos vinculados a este recibo. */
    private function anularCobrosVinculados(int $id, int $idEmpresa, int $idUsuario): void
    {
        $db = Database::getConnection();
        $st = $db->prepare(
            "SELECT DISTINCT ic.id
             FROM ingresos_detalle idt
             INNER JOIN ingresos_cabecera ic ON idt.id_ingreso = ic.id
             WHERE idt.tipo_documento = 'RECIBO'
               AND idt.id_referencia_documento = ?
               AND ic.id_empresa = ?
               AND ic.eliminado = false
               AND ic.estado != 'anulado'"
        );
        $st->execute([$id, $idEmpresa]);
        $ids = $st->fetchAll(\PDO::FETCH_COLUMN);
        if (empty($ids)) return;

        $ingresoService = new IngresoService(
            new \App\repositories\modulos\IngresoRepository(),
            new \App\Rules\modulos\IngresoRules(),
            $this->logService
        );
        foreach ($ids as $idIngreso) {
            $ingresoService->anular((int)$idIngreso, $idEmpresa, $idUsuario);
        }
    }

    /** Anula el asiento contable del recibo (si existe). */
    private function anularAsiento(array $cabecera, int $idEmpresa, int $idUsuario): void
    {
        // El seguimiento de costeo de este recibo ya no aplica (se anula/elimina el documento):
        // se marca eliminado para que no siga reportándose como pendiente. Se hace antes del
        // return por falta de asiento porque el seguimiento pudo quedar escrito aunque el
        // asiento en sí no llegara a guardarse.
        $idRecibo = (int)($cabecera['id'] ?? 0);
        if ($idRecibo > 0) {
            (new \App\repositories\modulos\CosteoVentaSeguimientoRepository())
                ->eliminar($idEmpresa, 'recibo_venta', $idRecibo, $idUsuario);
        }

        $idAsiento = (int)($cabecera['id_asiento_contable'] ?? 0);
        if ($idAsiento <= 0) return;

        $asientoService = new AsientoContableService(
            new \App\repositories\modulos\AsientoContableRepository(),
            new \App\Rules\modulos\AsientoContableRules(),
            $this->logService
        );
        try {
            $asientoService->anular($idAsiento, $idEmpresa, $idUsuario);
        } catch (\Throwable $eA) {
            if (stripos($eA->getMessage(), 'ya se encuentra anulado') === false) {
                throw $eA;
            }
        }
    }

    public function anular(int $id, int $idEmpresa, int $idUsuario): void
    {
        $cabecera = $this->repository->getPorId($id);
        if (!$cabecera || (int)$cabecera['id_empresa'] !== $idEmpresa) {
            throw new \Exception('Recibo no encontrado.');
        }
        if (($cabecera['estado'] ?? '') === 'anulado') {
            throw new \Exception('El recibo ya está anulado.');
        }

        // Anular revierte cobros, asiento e inventario del recibo: si su período
        // está cerrado, ese movimiento no puede tocarse.
        $this->validarPeriodoContable(
            $cabecera['fecha_emision'] ?? null,
            $idEmpresa,
            'No se puede anular el recibo porque su período contable está cerrado.'
        );

        $db = Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) $db->beginTransaction();

        try {
            $this->anularCobrosVinculados($id, $idEmpresa, $idUsuario);
            $this->anularAsiento($cabecera, $idEmpresa, $idUsuario);
            // Devengado de suscripciones (NIIF 15): anular cronograma y revertir lo devengado.
            SuscripcionDevengoService::crear()->anularDocumento($idEmpresa, $idUsuario, 'recibo', $id);
            $this->repository->actualizarEstado($id, 'anulado', $idUsuario);
            // El saldo realmente vuelve al inventario al anular: nunca debe bloquearse.
            $this->getInventarioService()->revertirMovimientosPorReferencia(self::REF_TIPO, $id, $idEmpresa, $idUsuario, true);
            // Si el recibo se emitió desde una orden Car-Wash, la orden vuelve a descontar su inventario.
            OrdenCarWashService::reponerPorDocumentoAnulado('RECIBO', $id, $idEmpresa, $idUsuario);

            $this->logService->registrar(
                $idUsuario, $idEmpresa, 'ANULAR', 'recibos_venta_cabecera', $id,
                $cabecera, ['id_recibo' => $id, 'nuevo_estado' => 'anulado']
            );

            if ($managedTransaction) $db->commit();
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    public function eliminar(int $id, int $idEmpresa, int $idUsuario): void
    {
        $cabecera = $this->repository->getPorId($id);
        if (!$cabecera || (int)$cabecera['id_empresa'] !== $idEmpresa) {
            throw new \Exception('Recibo no encontrado.');
        }

        // Igual que al anular: eliminar revierte cobros, asiento e inventario.
        $this->validarPeriodoContable(
            $cabecera['fecha_emision'] ?? null,
            $idEmpresa,
            'No se puede eliminar el recibo porque su período contable está cerrado.'
        );

        $db = Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) $db->beginTransaction();

        try {
            // Revertir todo antes de eliminar lógicamente.
            $this->anularCobrosVinculados($id, $idEmpresa, $idUsuario);
            $this->anularAsiento($cabecera, $idEmpresa, $idUsuario);
            // Devengado de suscripciones (NIIF 15): igual que anular().
            SuscripcionDevengoService::crear()->anularDocumento($idEmpresa, $idUsuario, 'recibo', $id);
            // El saldo realmente vuelve al inventario al eliminar: nunca debe bloquearse.
            $this->getInventarioService()->revertirMovimientosPorReferencia(self::REF_TIPO, $id, $idEmpresa, $idUsuario, true);
            $this->repository->eliminarLogico($id, $idUsuario);
            // Si el recibo se emitió desde una orden Car-Wash, la orden vuelve a descontar su inventario.
            OrdenCarWashService::reponerPorDocumentoAnulado('RECIBO', $id, $idEmpresa, $idUsuario);

            $this->logService->registrar(
                $idUsuario, $idEmpresa, 'ELIMINAR', 'recibos_venta_cabecera', $id,
                $cabecera, ['id_recibo' => $id, 'eliminado' => true]
            );

            if ($managedTransaction) $db->commit();
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Ciclo del recibo: nace 'borrador' y pasa a 'emitido' cuando queda PAGADO POR
     * COMPLETO (decisión del usuario, 04-10-2026). Desde ahí es una venta en firme: la
     * sincronización contable solo contabiliza recibos emitidos. Nunca vuelve a borrador,
     * aunque después se anule el cobro (queda emitido con saldo pendiente).
     *
     * Lo llama IngresoService al registrar o modificar un cobro, DENTRO de su transacción
     * (el estado cambia junto con el cobro o no cambia). Registra la auditoría.
     *
     * @param int[] $idsRecibo Recibos que tocó el cobro.
     * @return int[] Los que pasaron a 'emitido' en esta llamada.
     */
    public function emitirSiPagados(array $idsRecibo, int $idEmpresa, int $idUsuario): array
    {
        $emitidos = [];
        foreach (array_unique(array_filter(array_map('intval', $idsRecibo))) as $id) {
            if ($this->repository->emitirSiPagado($id, $idEmpresa, $idUsuario)) {
                $emitidos[] = $id;
                $this->logService->registrar(
                    $idUsuario, $idEmpresa, 'EMITIR', 'recibos_venta_cabecera', $id,
                    ['estado' => 'borrador'], ['estado' => 'emitido', 'motivo' => 'Recibo pagado por completo']
                );
            }
        }
        return $emitidos;
    }

    /**
     * Asiento de los recibos ya emitidos que todavía no lo tienen. Va DESPUÉS del commit
     * del cobro y nunca lanza: lo contable no bloquea lo operativo. Si falla (p. ej. falta
     * configurar la cuenta), lo retoma la contabilidad automática al abrir Recibos de Venta
     * o la sincronización manual, que buscan justamente los recibos emitidos sin asiento.
     *
     * @param int[] $idsRecibo
     */
    public function generarAsientoEmitidos(array $idsRecibo, int $idEmpresa): void
    {
        foreach (array_unique(array_filter(array_map('intval', $idsRecibo))) as $id) {
            try {
                $cab = $this->repository->getPorId($id);
                if (!$cab || (int) ($cab['id_empresa'] ?? 0) !== $idEmpresa
                    || ($cab['estado'] ?? '') !== 'emitido' || !empty($cab['id_asiento_contable'])) {
                    continue;
                }
                $this->procesarAsientoContablePorSincronizacion($id);
            } catch (\Throwable $e) {
                error_log('[ReciboVenta] Asiento no generado al emitir el recibo #' . $id . ': ' . $e->getMessage());
            }
        }
    }

    /**
     * Genera una FACTURA DE VENTA a partir de un recibo:
     *  - Recalcula el IVA de cada ítem según la tarifa del producto (la factura
     *    lleva impuestos obligatoriamente si los ítems tienen impuestos).
     *  - Crea la factura (numeración propia de facturas, inventario y asiento de
     *    factura los maneja FacturaVentaService).
     *  - Deja el recibo en estado 'facturado' (visible, conserva su número) y
     *    revierte todo lo suyo: inventario, cobros y asiento contable.
     *
     * @return array ['id_factura' => int, 'numero_factura' => string]
     */
    public function generarFacturaDesdeRecibo(int $idRecibo, int $idEmpresa, int $idUsuario, array $empresaConfig): array
    {
        $recibo = $this->getPorId($idRecibo, $idEmpresa);
        if (!$recibo) {
            throw new \Exception('Recibo no encontrado.');
        }
        $estado = $recibo['estado'] ?? '';
        if ($estado === 'anulado')   throw new \Exception('El recibo está anulado; no se puede facturar.');
        if ($estado === 'facturado') throw new \Exception('El recibo ya fue facturado.');
        if (empty($recibo['detalles'])) throw new \Exception('El recibo no tiene ítems.');

        $numRecibo = ($recibo['establecimiento'] ?? '') . '-' . ($recibo['punto_emision'] ?? '') . '-' . ($recibo['secuencial'] ?? '');

        // ── 1. Construir los detalles de la factura recalculando el IVA por ítem ──
        $detFactura = [];
        $ivaTotal   = 0.0;
        $idBodega   = 0;
        foreach ($recibo['detalles'] as $d) {
            $base = round((float) $d['precio_total_sin_impuesto'], 2);

            // Tarifa de IVA: la del producto (catálogo) o, si es ítem libre, la de la línea.
            $tar = null;
            if (!empty($d['id_producto'])) {
                $tar = $this->repository->getTarifaIvaProducto((int) $d['id_producto']);
            }
            if (!$tar && !empty($d['id_tarifa_iva'])) {
                $tar = $this->repository->getTarifaIvaById((int) $d['id_tarifa_iva']);
            }
            $pct    = $tar ? (float) $tar['porcentaje_iva'] : 0.0;
            $codPct = $tar ? (string) $tar['codigo'] : '0';
            $idTar  = $tar ? (int) $tar['id'] : (int) ($d['id_tarifa_iva'] ?? 0);

            $ivaLinea = round($base * $pct / 100, 2);
            $ivaTotal += $ivaLinea;

            if ($idBodega === 0 && !empty($d['id_bodega'])) {
                $idBodega = (int) $d['id_bodega'];
            }

            $detFactura[] = [
                'id_producto'               => !empty($d['id_producto']) ? (int) $d['id_producto'] : null,
                'id_bodega'                 => !empty($d['id_bodega']) ? (int) $d['id_bodega'] : null,
                'id_unidad_medida'          => $d['id_unidad_medida'] ?? null,
                'codigo_principal'          => $d['codigo_principal'] ?? null,
                'codigo_auxiliar'           => $d['codigo_auxiliar'] ?? null,
                'descripcion'               => $d['descripcion'],
                'nombre'                    => $d['descripcion'],
                'cantidad'                  => $d['cantidad'],
                'precio_unitario'           => $d['precio_unitario'],
                'descuento'                 => $d['descuento'],
                'precio_total_sin_impuesto' => $base,
                'id_tarifa_iva'             => $idTar,
                'lote'                      => $d['numero_lote'] ?? null,
                'caducidad'                 => $d['fecha_caducidad'] ?? null,
                'nup'                       => $d['nup'] ?? null,
                'impuestos'                 => [[
                    'codigo_impuesto'   => '2',
                    'codigo_porcentaje' => $codPct,
                    'tarifa'            => $pct,
                    'base_imponible'    => $base,
                    'valor'             => $ivaLinea,
                ]],
            ];
        }

        // Respetar el modo de cálculo del IVA del establecimiento: en 'subtotal' el IVA
        // de cada tarifa se calcula sobre la suma de bases y se reparte entre las líneas.
        // Manda el establecimiento del punto con que se emite la factura (el del recibo).
        $modoIva = \App\Helpers\IvaSubtotal::modoPunto((int) $recibo['id_punto_emision'], $idEmpresa, $empresaConfig);
        if ($modoIva === 'subtotal') {
            $lineasIva = [];
            foreach ($detFactura as $k => $df) {
                $lineasIva[$k] = ['grupo' => $df['id_tarifa_iva'], 'base' => $df['precio_total_sin_impuesto'], 'pct' => $df['impuestos'][0]['tarifa']];
            }
            $ivaTotal = 0.0;
            foreach (\App\Helpers\IvaSubtotal::repartir($lineasIva, $modoIva) as $k => $ivaLinea) {
                $detFactura[$k]['impuestos'][0]['valor'] = $ivaLinea;
                $ivaTotal += $ivaLinea;
            }
        }

        $ivaTotal     = round($ivaTotal, 2);
        // total_sin_impuestos ya es NETO (suma de precio_total_sin_impuesto = base tras descuento),
        // por eso el descuento NO se vuelve a restar en el importe total.
        $totalSinImp  = round((float) $recibo['total_sin_impuestos'], 2);
        $totalDesc    = round((float) $recibo['total_descuento'], 2);
        $totalIce     = round((float) ($recibo['total_ice'] ?? 0), 2);
        $propina      = round((float) ($recibo['propina'] ?? 0), 2);
        $importeTotal = round($totalSinImp + $ivaTotal + $totalIce + $propina, 2);

        // Se abre la transacción ANTES de calcular el secuencial y se mantiene hasta el INSERT
        // final (FacturaVentaService::crear() más abajo): el lock de obtenerSiguienteSecuencial()
        // se libera solo al COMMIT/ROLLBACK (CLAUDE.md §8).
        $db = Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) {
            $db->beginTransaction();
        }

        // ── 2. Secuencial propio de facturas para el mismo punto de emisión ──
        $sec = (new \App\Services\SecuencialService())
            ->obtenerSiguienteSecuencial((int) $recibo['id_punto_emision'], 'Facturas de venta');
        $secuencial = $sec['formateado'];
        $numFactura = ($recibo['establecimiento'] ?? '') . '-' . ($recibo['punto_emision'] ?? '') . '-' . $secuencial;

        // ── 3. Payload de la factura ──
        $pagos = [[
            'forma_pago'    => '01', // Sin utilización del sistema financiero (efectivo)
            'total'         => $importeTotal,
            'plazo'         => (int) ($recibo['dias_credito'] ?? 0),
            'unidad_tiempo' => 'dias',
        ]];

        $payload = [
            'id_empresa'          => $idEmpresa,
            'id_usuario'          => $idUsuario,
            'empresa_config'      => $empresaConfig,
            'id_establecimiento'  => (int) $recibo['id_establecimiento'],
            'id_punto_emision'    => (int) $recibo['id_punto_emision'],
            'establecimiento'     => $recibo['establecimiento'],
            'punto_emision'       => $recibo['punto_emision'],
            'secuencial'          => $secuencial,
            'fecha_emision'       => $recibo['fecha_emision'],
            'id_cliente'          => (int) $recibo['id_cliente'],
            'id_vendedor'         => !empty($recibo['id_vendedor']) ? (int) $recibo['id_vendedor'] : null,
            'dias_credito'        => (int) ($recibo['dias_credito'] ?? 0),
            'moneda'              => $recibo['moneda'] ?? 'DOLAR',
            'observaciones'       => trim('Generada desde recibo ' . $numRecibo . '. ' . ($recibo['observaciones'] ?? '')),
            'id_bodega'           => $idBodega,
            'total_sin_impuestos' => $totalSinImp,
            'total_descuento'     => $totalDesc,
            'total_ice'           => $totalIce,
            'propina'             => $propina,
            'importe_total'       => $importeTotal,
            'detalles'            => $detFactura,
            'pagos'               => $pagos,
            'info_adicional'      => $recibo['info_adicional'] ?? [],
        ];

        $facturaService = new FacturaVentaService(
            new \App\repositories\modulos\FacturaVentaRepository(),
            new \App\Rules\modulos\FacturaVentaRules(),
            $this->logService
        );

        // ── 4. Liberar el inventario del recibo para que la factura pueda consumirlo y crear
        //       la factura, en la MISMA transacción. Si falla, el rollBack deja las salidas del
        //       recibo como estaban: no hay que "restaurarlas" (antes se volvían a registrar
        //       encima de las que el rollBack ya había conservado → stock descontado dos veces). ──
        try {
            $this->getInventarioService()->revertirMovimientosPorReferencia(self::REF_TIPO, $idRecibo, $idEmpresa, $idUsuario, true);
            $idFactura = $facturaService->crear($payload);
            if ($managedTransaction) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        // crear() no generó el XML porque esta llamada fue anidada (no controló su propia
        // transacción): se hace aquí, ya con la factura confirmada.
        $facturaService->generarYGuardarXml($idFactura, $empresaConfig);

        // ── 5. Factura creada: finalizar el recibo (cobros + asiento) y marcarlo facturado ──
        $managed = !$db->inTransaction();
        if ($managed) $db->beginTransaction();
        try {
            $this->anularCobrosVinculados($idRecibo, $idEmpresa, $idUsuario);
            $this->anularAsiento($recibo, $idEmpresa, $idUsuario);
            // El recibo queda ANULADO para que la venta NO se duplique (recibo + factura).
            $this->repository->marcarAnuladoPorFactura($idRecibo, $idUsuario, $numFactura);

            $this->logService->registrar(
                $idUsuario, $idEmpresa, 'FACTURAR', 'recibos_venta_cabecera', $idRecibo,
                $recibo, ['id_recibo' => $idRecibo, 'nuevo_estado' => 'anulado', 'id_factura' => $idFactura, 'numero_factura' => $numFactura]
            );

            if ($managed) $db->commit();
        } catch (\Throwable $e) {
            if ($managed && $db->inTransaction()) $db->rollBack();
            error_log("[ReciboVenta] Factura #$numFactura creada pero el recibo $idRecibo no quedó facturado: " . $e->getMessage());
            throw new \Exception("La factura {$numFactura} se generó, pero el recibo no pudo marcarse como facturado automáticamente. Anúlelo manualmente. Detalle: " . $e->getMessage());
        }

        return ['id_factura' => $idFactura, 'numero_factura' => $numFactura];
    }

    /**
     * Genera un RECIBO DE VENTA a partir de una factura de venta.
     *  - El recibo es un documento COMPLETO: descarga inventario y genera asiento
     *    (regla confirmada con el usuario), con numeración PROPIA de recibos.
     *  - Factura AUTORIZADA: no se toca (queda intacta).
     *  - Factura BORRADOR: según $accionBorrador se ELIMINA (traspasando su
     *    inventario al recibo) o se DEJA tal cual.
     *
     * @param string $accionBorrador 'eliminar' | 'dejar' (solo aplica a borradores)
     * @return array{id_recibo:int, numero_recibo:string, factura_eliminada:bool}
     */
    public function generarReciboDesdeFactura(int $idFactura, int $idEmpresa, int $idUsuario, array $empresaConfig, string $accionBorrador = 'dejar'): array
    {
        $facturaRepo = new \App\repositories\modulos\FacturaVentaRepository();
        $factura = $facturaRepo->getPorId($idFactura);
        if (!$factura || (int)($factura['id_empresa'] ?? 0) !== $idEmpresa) {
            throw new \Exception('Factura no encontrada.');
        }
        $estadoFactura = $factura['estado'] ?? '';
        if ($estadoFactura === 'anulado') {
            throw new \Exception('La factura está anulada; no se puede generar un recibo.');
        }
        $eliminarFactura = ($estadoFactura === 'borrador') && ($accionBorrador === 'eliminar');

        $detallesF = $facturaRepo->getDetalles($idFactura);
        foreach ($detallesF as &$d) {
            $d['impuestos'] = $facturaRepo->getImpuestosDetalle((int)$d['id']);
        }
        unset($d);
        if (empty($detallesF)) {
            throw new \Exception('La factura no tiene ítems.');
        }
        $pagosF = $facturaRepo->getPagos($idFactura);
        $infoF  = $facturaRepo->getInfoAdicional($idFactura);

        $numFactura = ($factura['establecimiento'] ?? '') . '-' . ($factura['punto_emision'] ?? '') . '-' . ($factura['secuencial'] ?? '');

        // ── Detalles del recibo (espejo de la factura, con impuestos) ──
        $detRecibo = [];
        $idBodega  = 0;
        foreach ($detallesF as $d) {
            if ($idBodega === 0 && !empty($d['id_bodega'])) $idBodega = (int)$d['id_bodega'];
            $detRecibo[] = [
                'id_producto'               => !empty($d['id_producto']) ? (int)$d['id_producto'] : null,
                'id_bodega'                 => !empty($d['id_bodega']) ? (int)$d['id_bodega'] : null,
                'id_unidad_medida'          => $d['id_unidad_medida'] ?? null,
                'id_medida'                 => $d['id_unidad_medida'] ?? null,
                'codigo_principal'          => $d['codigo_principal'] ?? null,
                'codigo_auxiliar'           => $d['codigo_auxiliar'] ?? null,
                'descripcion'               => $d['descripcion'] ?? '',
                'nombre'                    => $d['descripcion'] ?? '',
                'info_adicional'            => $d['info_adicional'] ?? null,
                'cantidad'                  => $d['cantidad'],
                'precio_unitario'           => $d['precio_unitario'],
                'descuento'                 => $d['descuento'] ?? 0,
                'precio_total_sin_impuesto' => $d['precio_total_sin_impuesto'] ?? 0,
                'id_tarifa_iva'             => !empty($d['id_tarifa_iva']) ? (int)$d['id_tarifa_iva'] : null,
                'lote'                      => $d['numero_lote'] ?? null,
                'caducidad'                 => $d['fecha_caducidad'] ?? null,
                'nup'                       => $d['nup'] ?? null,
                'impuestos'                 => $d['impuestos'] ?? [],
            ];
        }

        // Se abre la transacción ANTES de calcular el secuencial y se mantiene hasta el INSERT
        // final ($this->crear() más abajo): el lock de obtenerSiguienteSecuencial() se libera
        // solo al COMMIT/ROLLBACK (CLAUDE.md §8).
        $db = \App\core\Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) {
            $db->beginTransaction();
        }

        // ── Secuencial PROPIO de recibos para el mismo punto de emisión ──
        $sec = (new \App\Services\SecuencialService())
            ->obtenerSiguienteSecuencial((int)$factura['id_punto_emision'], 'Recibos de venta', $factura['fecha_emision'] ?? date('Y-m-d'));
        $secuencial   = $sec['formateado'];
        $numeroRecibo = ($factura['establecimiento'] ?? '') . '-' . ($factura['punto_emision'] ?? '') . '-' . $secuencial;

        // ── Pagos (metadata de forma de pago, espejo de la factura) ──
        $pagosRecibo = [];
        foreach ($pagosF as $p) {
            $pagosRecibo[] = [
                'forma_pago'    => $p['forma_pago'] ?? '01',
                'total'         => (float)($p['total'] ?? 0),
                'plazo'         => (int)($p['plazo'] ?? 0),
                'unidad_tiempo' => 'dias',
            ];
        }
        if (empty($pagosRecibo)) {
            $pagosRecibo = [[
                'forma_pago'    => '01',
                'total'         => (float)($factura['importe_total'] ?? 0),
                'plazo'         => (int)($factura['plazo'] ?? 0),
                'unidad_tiempo' => 'dias',
            ]];
        }

        $payload = [
            'id_empresa'          => $idEmpresa,
            'id_usuario'          => $idUsuario,
            'empresa_config'      => $empresaConfig,
            'id_establecimiento'  => (int)$factura['id_establecimiento'],
            'id_punto_emision'    => (int)$factura['id_punto_emision'],
            'establecimiento'     => $factura['establecimiento'],
            'punto_emision'       => $factura['punto_emision'],
            'secuencial'          => $secuencial,
            'fecha_emision'       => $factura['fecha_emision'] ?? date('Y-m-d'),
            'id_cliente'          => (int)$factura['id_cliente'],
            'id_vendedor'         => !empty($factura['id_vendedor']) ? (int)$factura['id_vendedor'] : null,
            'dias_credito'        => (int)($factura['plazo'] ?? 0),
            'plazo'               => (int)($factura['plazo'] ?? 0),
            'moneda'              => $factura['moneda'] ?? 'DOLAR',
            'con_impuestos'       => true,
            'estado'              => 'borrador',
            'observaciones'       => trim('Generado desde factura ' . $numFactura . '. ' . ($factura['observaciones'] ?? '')),
            'id_bodega'           => $idBodega,
            'total_sin_impuestos' => (float)($factura['total_sin_impuestos'] ?? 0),
            'total_descuento'     => (float)($factura['total_descuento'] ?? 0),
            'total_ice'           => (float)($factura['total_ice'] ?? 0),
            'propina'             => (float)($factura['propina'] ?? 0),
            'importe_total'       => (float)($factura['importe_total'] ?? 0),
            'detalles'            => $detRecibo,
            'pagos'               => $pagosRecibo,
            'info_adicional'      => $infoF,
        ];

        // Todo en la MISMA transacción: liberar el inventario de la factura borrador (así el
        // recibo lo consume sin chocar con "solo stock positivo"), crear el recibo y eliminar
        // la factura. Si algo falla, el rollBack deja la factura con su inventario intacto.
        // Antes: (a) al fallar el recibo se "restauraba" la salida de la factura encima de la
        // que el rollBack ya había conservado → doble descuento; (b) si después no se podía
        // eliminar la factura (abierta por otro usuario, ya recibida por el SRI) solo se
        // registraba en el log y la factura quedaba viva SIN su salida de inventario.
        $facturaEliminada = false;
        try {
            if ($eliminarFactura) {
                $this->getInventarioService()->revertirMovimientosPorReferencia('factura_venta', $idFactura, $idEmpresa, $idUsuario, true);
            }

            $idRecibo = $this->crear($payload);

            // Trazabilidad recibo → factura de origen.
            $this->repository->setFacturaOrigen($idRecibo, $idFactura);

            if ($eliminarFactura) {
                $facturaService = new FacturaVentaService(
                    $facturaRepo,
                    new \App\Rules\modulos\FacturaVentaRules(),
                    $this->logService
                );
                try {
                    $facturaService->eliminar($idFactura, $idEmpresa, $idUsuario);
                } catch (\Throwable $e) {
                    throw new \Exception("No se generó el recibo porque la factura borrador {$numFactura} no se pudo eliminar: "
                        . $e->getMessage() . ' Puede generar el recibo dejando la factura tal cual.', 0, $e);
                }
                $facturaEliminada = true;
            }

            if ($managedTransaction) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        $this->logService->registrar(
            $idUsuario, $idEmpresa, 'GENERAR_RECIBO', 'recibos_venta_cabecera', $idRecibo,
            null,
            ['id_factura_origen' => $idFactura, 'numero_factura' => $numFactura, 'numero_recibo' => $numeroRecibo, 'factura_eliminada' => $facturaEliminada]
        );

        return ['id_recibo' => $idRecibo, 'numero_recibo' => $numeroRecibo, 'factura_eliminada' => $facturaEliminada];
    }

    public function obtenerAsientoSugerido(int $idEmpresa, array $invoiceData): array
    {
        // Catálogo de cuentas PROPIO e independiente de Facturas de Venta (tipo_asiento='recibos_venta').
        $builder = new AsientoBuilderService();
        return $builder->generarAsientoSugerido($idEmpresa, 'recibos_venta', $invoiceData);
    }

    /**
     * «¿De dónde sale este valor?» de la pestaña Asiento contable (ver
     * FacturaVentaService::desgloseAsiento()). Solo lectura. null si el recibo no es de la
     * empresa o —sin acceso total— no lo creó el usuario (§6).
     */
    public function desgloseAsiento(int $idRecibo, int $idEmpresa, ?int $idUsuarioFiltro = null): ?array
    {
        $recibo = $this->repository->getPorId($idRecibo);
        if (!$recibo || (int) $recibo['id_empresa'] !== $idEmpresa) {
            return null;
        }
        if ($idUsuarioFiltro !== null && (int) ($recibo['created_by'] ?? 0) !== $idUsuarioFiltro) {
            return null;
        }
        return AsientoBuilderService::lineasDesglosePublicas(
            (new AsientoBuilderService())->desgloseReciboVenta($idEmpresa, $idRecibo, (int) ($recibo['id_cliente'] ?? 0))
        );
    }

    public function procesarAsientoContablePorSincronizacion(int $idRecibo): void
    {
        $cabecera = $this->repository->getPorId($idRecibo);
        if (!$cabecera) return;
        $numRecibo = ($cabecera['establecimiento'] ?? '') . '-' . ($cabecera['punto_emision'] ?? '') . '-' . ($cabecera['secuencial'] ?? '');
        $this->procesarAsientoContable($idRecibo, $cabecera, $numRecibo);
    }

    public function procesarAsientoContable(int $idRecibo, array $data, string $numRecibo): void
    {
        $idEmpresa = (int)$data['id_empresa'];
        $idUsuario = (int)$data['id_usuario'];

        // Interruptor por empresa (Configuración Contable → Módulos que contabilizan): apagado,
        // no se crea asiento a un documento que aún no lo tiene; el que ya lo tiene se mantiene al día.
        if (ContabilidadInterruptorService::crear()->omitirGeneracion($idEmpresa, 'recibos_venta', self::REF_TIPO, $idRecibo)) {
            return;
        }
        $fechaEmision = $data['fecha_emision'] ?? date('Y-m-d');

        $clienteRepo = new \App\repositories\modulos\ClienteRepository();
        $cliente = $clienteRepo->findById((int)$data['id_cliente'], $idEmpresa);
        $clienteNombre = $cliente['nombre'] ?? 'Consumidor Final';

        // NUNCA usar 'id_venta' aquí: recibos_venta_cabecera tiene su propia numeración de IDs,
        // separada de ventas_cabecera. Usar id_venta=idRecibo contabilizaría los datos de una
        // venta ajena si el ID coincidiera por casualidad (bug real ya detectado y corregido).
        $data['id_recibo'] = $idRecibo;
        $detallesSugeridos = $this->obtenerAsientoSugerido($idEmpresa, $data);

        $detalles = [];
        foreach ($detallesSugeridos as $det) {
            $detalles[] = [
                'id_cuenta_contable'   => $det['id_cuenta_contable'],
                'debe'                 => $det['debe'],
                'haber'                => $det['haber'],
                'referencia_detalle'   => $det['referencia_detalle'] ?: "Recibo # $numRecibo",
                'documento_referencia' => "Recibo # $numRecibo",
                'id_entidad'           => (int)$data['id_cliente'],
                'tipo_entidad'         => 'cliente',
            ];
        }

        if (empty($detalles)) {
            return;
        }

        $asientoService = new AsientoContableService(
            new \App\repositories\modulos\AsientoContableRepository(),
            new \App\Rules\modulos\AsientoContableRules(),
            $this->logService
        );

        $asientoPrevio = $asientoService->getAsientoPorOrigen(self::REF_TIPO, $idRecibo, $idEmpresa);
        $idAsiento = $asientoPrevio ? (int)$asientoPrevio['id'] : 0;

        $cabeceraData = [
            'id'                   => $idAsiento > 0 ? $idAsiento : null,
            'fecha_asiento'        => $fechaEmision,
            'tipo_comprobante'     => 'ventas',
            'numero_comprobante'   => '',
            'concepto'             => "Recibo # " . $numRecibo . " - Cliente: " . $clienteNombre,
            'estado'               => 'contabilizado',
            'modulo_origen'        => self::REF_TIPO,
            'id_referencia_origen' => $idRecibo,
            'observaciones'        => $data['observaciones'] ?? null,
        ];

        $idAsientoGenerado = $asientoService->guardarAsiento($cabeceraData, $detalles, $idEmpresa, $idUsuario);
        $this->repository->updateAsientoContable($idRecibo, $idAsientoGenerado);
    }
}
