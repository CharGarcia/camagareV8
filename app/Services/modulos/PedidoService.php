<?php

namespace App\Services\Modulos;

use App\Repositories\Modulos\PedidoRepository;
use App\Services\BloqueoEdicionService;
use App\Services\LogSistemaService;
use App\Services\SecuencialService;
use App\core\Database;
use Exception;
use PDOException;

class PedidoService {
    /** Debe coincidir con PedidosController::TABLA_BLOQUEO. */
    private const TABLA_BLOQUEO = 'pedidos_cabecera';

    private $repository;
    private $db;
    private BloqueoEdicionService $bloqueoService;
    private LogSistemaService $logService;

    public function __construct() {
        $this->repository = new PedidoRepository();
        $this->db = Database::getConnection();
        $this->bloqueoService = new BloqueoEdicionService();
        $this->logService = new LogSistemaService();
    }

    /**
     * @param array $ordenMulti Criterios de orden múltiple (ver App\Helpers\OrdenListado).
     *        Vacío = se ordena por $ordenCol/$ordenDir, como siempre.
     */
    public function getListado(int $idEmpresa, string $buscar, int $page, int $perPage, string $ordenCol, string $ordenDir, ?int $idUsuarioFiltro = null, array $ordenMulti = []): array {
        $result = $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro, $ordenMulti);
        foreach ($result['rows'] as &$r) {
            if (!empty($r['fecha_pedido'])) $r['fecha_pedido'] = date('d-m-Y H:i:s', strtotime($r['fecha_pedido']));
            if (!empty($r['created_at'])) $r['created_at'] = date('d-m-Y H:i:s', strtotime($r['created_at']));
            if (!empty($r['updated_at'])) $r['updated_at'] = date('d-m-Y H:i:s', strtotime($r['updated_at']));
        }
        unset($r);
        return $result;
    }

    /**
     * Deja fechas y horas en el mismo formato en los dos lados del log.
     *
     * La fila de la base y lo que manda el formulario no escriben igual el mismo
     * dato: `fecha_pedido` es `timestamp` ("2026-09-21 00:00:00") y las horas de
     * entrega son `time` ("08:00:00"), mientras el navegador manda "2026-09-21" y
     * "08:00". Sin igualarlos, el diff de `LogSistemaService` marcaba esos campos
     * como modificados en CADA edición aunque nadie los hubiera tocado, y el
     * historial del pedido se llenaba de cambios que nunca ocurrieron.
     *
     * Solo reescribe esos campos: el resto de la fila se conserva tal cual para
     * que el detalle completo de /config/log-sistema siga viéndolo todo.
     */
    private function normalizarParaAuditoria(?array $fila): ?array
    {
        if (!$fila) {
            return $fila;
        }

        foreach (['fecha_pedido', 'fecha_entrega'] as $campo) {
            if (!empty($fila[$campo])) {
                $fila[$campo] = substr((string) $fila[$campo], 0, 10);
            }
        }

        foreach (['hora_inicial_entrega', 'hora_maxima_entrega'] as $campo) {
            if (!empty($fila[$campo])) {
                $fila[$campo] = substr((string) $fila[$campo], 0, 5);
            }
        }

        return $fila;
    }

    /**
     * Unidad de cada línea (CAJA X100…, Empresa → Facturación → «Mostrar unidad de medida»): solo
     * se guarda si es compatible con la del producto; si no, NULL (= unidad del producto). La
     * cantidad del pedido queda en esa unidad; Consignación y Factura la heredan.
     */
    private function normalizarUnidades(array $detalles, int $idEmpresa): array {
        $conColumna = $this->repository->columnaUnidadMedidaExiste();
        $inv = null;
        $prodRepo = null;
        foreach ($detalles as $i => $det) {
            $idUnidad = (int) ($det['id_unidad_medida'] ?? 0);
            $detalles[$i]['id_unidad_medida'] = null;
            if (!$conColumna || $idUnidad <= 0 || empty($det['id_producto'])) {
                continue;
            }
            $inv      ??= new \App\Services\modulos\InventarioService(new \App\repositories\modulos\InventarioRepository(), $this->logService);
            $prodRepo ??= new \App\repositories\modulos\ProductoRepository();
            $prod = $prodRepo->getDatosMovimientoInventario((int) $det['id_producto'], $idEmpresa);
            $detalles[$i]['id_unidad_medida'] = $inv->unidadLineaGuardable(
                $idUnidad,
                !empty($prod['id_medida']) ? (int) $prod['id_medida'] : null,
                $idEmpresa
            );
        }
        return $detalles;
    }

    public function guardarPedido($cabecera, $detalles, $id_empresa, $id_usuario) {
        // Defensa en profundidad: aunque la UI ya deshabilita "Guardar" cuando otro usuario
        // tiene el pedido en uso (edición o consumo desde Consignaciones), se re-verifica aquí
        // por si la petición llega igual (doble clic ya en vuelo, F5 con caché, etc.).
        if (!empty($cabecera['id'])) {
            $enUso = $this->bloqueoService->verificarLibreOPropio(self::TABLA_BLOQUEO, (int) $cabecera['id'], $id_empresa, $id_usuario);
            if ($enUso !== null) {
                throw new Exception("Este pedido lo está usando ahora mismo {$enUso['usuario']}. Espera a que termine e intenta de nuevo.");
            }
        }

        $detalles = $this->normalizarUnidades($detalles, (int) $id_empresa);

        $guardado = new \App\Services\GuardadoUnicoService();
        try {
            $this->db->beginTransaction();

            // Guardado único (CLAUDE.md §8): un reintento del mismo formulario nuevo devuelve el
            // pedido ya creado. Va antes del candado del secuencial.
            if (empty($cabecera['id']) && ($previo = $guardado->previo($cabecera['token_guardado'] ?? '', (int) $id_empresa, 'pedidos'))) {
                $this->db->rollBack();
                return $previo['id_registro'];
            }

            $fecha_entrega = !empty($cabecera['fecha_entrega']) ? $cabecera['fecha_entrega'] : null;
            $hora_inicial_entrega = !empty($cabecera['hora_inicial_entrega']) ? $cabecera['hora_inicial_entrega'] : null;
            $hora_maxima_entrega = !empty($cabecera['hora_maxima_entrega']) ? $cabecera['hora_maxima_entrega'] : null;

            if (empty($cabecera['id'])) {
                // Nuevo
                $stmtAmb = $this->db->prepare("SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa");
                $stmtAmb->execute(['id_empresa' => $id_empresa]);
                $tipoAmbiente = $stmtAmb->fetchColumn() ?: '1';

                $idPuntoEmision = !empty($cabecera['id_punto_emision']) ? (int) $cabecera['id_punto_emision'] : null;
                $secuencial = !empty($cabecera['secuencial']) ? $cabecera['secuencial'] : null;

                if ($idPuntoEmision !== null) {
                    // Serializa la generación del número por punto de emisión dentro de esta
                    // transacción (mismo patrón de advisory lock usado para comandas): así dos
                    // usuarios guardando "al mismo tiempo" quedan en fila y el segundo recalcula
                    // el secuencial ya viendo el pedido que acaba de confirmar el primero.
                    $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('pedido_secuencial:' || :punto || ':' || :amb))")
                              ->execute(['punto' => $idPuntoEmision, 'amb' => $tipoAmbiente]);

                    // Secuencial AUTORITATIVO del servidor: se recalcula aquí y NO se confía en el
                    // valor que trae el navegador (readonly / vista previa cargada al abrir el
                    // modal, puede llegar desfasado si el modal quedó abierto un rato).
                    $secRes = (new SecuencialService())->obtenerSiguienteSecuencial($idPuntoEmision, 'Pedidos', $cabecera['fecha_pedido'] ?? null);
                    $secuencial = $secRes['formateado'] ?? str_pad((string) ($secRes['secuencial'] ?? 1), 9, '0', STR_PAD_LEFT);

                    if ($this->repository->existeSecuencial($id_empresa, $idPuntoEmision, $secuencial, $tipoAmbiente)) {
                        throw new Exception(\App\Services\SecuencialService::mensajeRepetido((int) $idPuntoEmision, (int) $id_empresa, 'Pedidos', (string) $secuencial, $cabecera['fecha_pedido'] ?? null));
                    }
                }

                // Origen del pedido: solo se escribe si la proforma lo mandó Y la migración
                // 20260921_add_id_proforma_to_pedidos.sql ya está aplicada. Sin esa guarda,
                // un ambiente con el código desplegado antes que el SQL no podría guardar
                // NINGÚN pedido (la columna no existiría).
                $idProforma = !empty($cabecera['id_proforma']) ? (int) $cabecera['id_proforma'] : null;
                $conProforma = $idProforma !== null && $this->repository->columnaProformaExiste();

                $sql = "INSERT INTO pedidos_cabecera
                        (id_empresa, id_cliente, fecha_pedido, observaciones,
                        estado, observaciones_internas, fecha_entrega, hora_inicial_entrega, hora_maxima_entrega, id_responsable_entrega,
                        id_establecimiento, id_punto_emision, establecimiento, punto_emision, secuencial, tipo_ambiente, created_by"
                        . ($conProforma ? ", id_proforma" : "") . ")
                        VALUES
                        (:id_empresa, :id_cliente, :fecha_pedido, :observaciones,
                        :estado, :observaciones_internas, :fecha_entrega, :hora_inicial_entrega, :hora_maxima_entrega, :id_responsable_entrega,
                        :id_establecimiento, :id_punto_emision, :establecimiento, :punto_emision, :secuencial, :tipo_ambiente, :created_by"
                        . ($conProforma ? ", :id_proforma" : "") . ")
                        RETURNING id";

                $params = [
                        'id_empresa' => $id_empresa,
                        'id_cliente' => $cabecera['id_cliente'],
                        'fecha_pedido' => $cabecera['fecha_pedido'],
                        'observaciones' => $cabecera['observaciones'] ?? '',
                        'estado' => 'Pendiente',
                        'observaciones_internas' => $cabecera['observaciones_internas'] ?? '',
                        'fecha_entrega' => $fecha_entrega,
                        'hora_inicial_entrega' => $hora_inicial_entrega,
                        'hora_maxima_entrega' => $hora_maxima_entrega,
                        'id_responsable_entrega' => !empty($cabecera['id_responsable_entrega']) ? $cabecera['id_responsable_entrega'] : null,
                        'id_establecimiento' => !empty($cabecera['id_establecimiento']) ? $cabecera['id_establecimiento'] : null,
                        'id_punto_emision' => $idPuntoEmision,
                        'establecimiento' => !empty($cabecera['establecimiento']) ? $cabecera['establecimiento'] : null,
                        'punto_emision' => !empty($cabecera['punto_emision']) ? $cabecera['punto_emision'] : null,
                        'secuencial' => $secuencial,
                        'tipo_ambiente' => $tipoAmbiente,
                        'created_by' => $id_usuario
                ];
                if ($conProforma) {
                    $params['id_proforma'] = $idProforma;
                }

                $stmt = $this->db->prepare($sql);
                try {
                    $stmt->execute($params);
                } catch (PDOException $e) {
                    if (($e->errorInfo[0] ?? '') === '23505') {
                        throw new Exception(\App\Services\SecuencialService::mensajeRepetido((int) $idPuntoEmision, (int) $id_empresa, 'Pedidos', (string) $secuencial, $cabecera['fecha_pedido'] ?? null));
                    }
                    throw $e;
                }

                $id_pedido = $stmt->fetchColumn();

                // Se audita lo que REALMENTE se guardó, no lo que mandó el navegador: el
                // secuencial lo recalcula el servidor y el estado se fuerza a 'Pendiente'.
                $this->logService->registrar(
                    $id_usuario,
                    $id_empresa,
                    'CREAR_PEDIDO',
                    'pedidos_cabecera',
                    (int) $id_pedido,
                    null,
                    $this->normalizarParaAuditoria(array_merge($cabecera, [
                        'estado'                 => 'Pendiente',
                        'secuencial'             => $secuencial,
                        'id_punto_emision'       => $idPuntoEmision,
                        'fecha_entrega'          => $fecha_entrega,
                        'hora_inicial_entrega'   => $hora_inicial_entrega,
                        'hora_maxima_entrega'    => $hora_maxima_entrega,
                        'tipo_ambiente'          => $tipoAmbiente,
                    ]))
                );
            } else {
                // Actualizar Pedido
                $id_pedido = $cabecera['id'];
                $cabeceraAnterior = $this->repository->obtenerPorId((int) $id_pedido, $id_empresa);

                // Sin estado en la petición (p. ej. la app móvil) el pedido conserva el que tenía.
                if ($cabeceraAnterior && trim((string) ($cabecera['estado'] ?? '')) === '') {
                    $cabecera['estado'] = $cabeceraAnterior['estado'];
                }

                // Cambiar el estado a mano es solo de administradores.
                if ($cabeceraAnterior && ($cabecera['estado'] ?? '') !== ($cabeceraAnterior['estado'] ?? '')) {
                    $this->exigirAdministradorParaEstado();
                }

                // Un pedido que procesó una consignación no cambia de estado desde aquí.
                if ($cabeceraAnterior
                    && ($cabeceraAnterior['estado'] ?? '') === 'Procesado'
                    && ($cabecera['estado'] ?? 'Pendiente') !== 'Procesado'
                    && !$this->estadoEsManual($cabeceraAnterior, (int) $id_empresa)) {
                    throw new Exception('Este pedido lo procesó una consignación de venta: su estado no se cambia a mano. Para devolverlo a Pendiente, anule o elimine la consignación.');
                }

                $sql = "UPDATE pedidos_cabecera SET
                        id_cliente = :id_cliente, 
                        fecha_pedido = :fecha_pedido, 
                        observaciones = :observaciones,
                        estado = :estado,
                        observaciones_internas = :observaciones_internas,
                        fecha_entrega = :fecha_entrega,
                        hora_inicial_entrega = :hora_inicial_entrega,
                        hora_maxima_entrega = :hora_maxima_entrega,
                        id_responsable_entrega = :id_responsable_entrega,
                        id_establecimiento = :id_establecimiento,
                        id_punto_emision = :id_punto_emision,
                        establecimiento = :establecimiento,
                        punto_emision = :punto_emision,
                        secuencial = :secuencial,
                        updated_at = CURRENT_TIMESTAMP,
                        updated_by = :updated_by
                        WHERE id = :id AND id_empresa = :id_empresa";
                
                $stmt = $this->db->prepare($sql);
                $stmt->execute([
                    'id_cliente' => $cabecera['id_cliente'],
                    'fecha_pedido' => $cabecera['fecha_pedido'],
                    'observaciones' => $cabecera['observaciones'] ?? '',
                    'estado' => $cabecera['estado'] ?? 'Pendiente',
                    'observaciones_internas' => $cabecera['observaciones_internas'] ?? '',
                    'fecha_entrega' => $fecha_entrega,
                    'hora_inicial_entrega' => $hora_inicial_entrega,
                    'hora_maxima_entrega' => $hora_maxima_entrega,
                    'id_responsable_entrega' => !empty($cabecera['id_responsable_entrega']) ? $cabecera['id_responsable_entrega'] : null,
                    'id_establecimiento' => !empty($cabecera['id_establecimiento']) ? $cabecera['id_establecimiento'] : null,
                    'id_punto_emision' => !empty($cabecera['id_punto_emision']) ? $cabecera['id_punto_emision'] : null,
                    'establecimiento' => !empty($cabecera['establecimiento']) ? $cabecera['establecimiento'] : null,
                    'punto_emision' => !empty($cabecera['punto_emision']) ? $cabecera['punto_emision'] : null,
                    'secuencial' => !empty($cabecera['secuencial']) ? $cabecera['secuencial'] : null,
                    'updated_by' => $id_usuario,
                    'id' => $id_pedido,
                    'id_empresa' => $id_empresa
                ]);

                $this->logService->registrar(
                    $id_usuario,
                    $id_empresa,
                    'ACTUALIZAR_PEDIDO',
                    'pedidos_cabecera',
                    (int) $id_pedido,
                    $this->normalizarParaAuditoria($cabeceraAnterior ?: null),
                    $this->normalizarParaAuditoria(array_merge($cabecera, [
                        'fecha_entrega'        => $fecha_entrega,
                        'hora_inicial_entrega' => $hora_inicial_entrega,
                        'hora_maxima_entrega'  => $hora_maxima_entrega,
                    ]))
                );

                $this->sincronizarDetalles((int) $id_pedido, $id_empresa, $detalles);
                $this->db->commit();
                return $id_pedido;
            }

            // Insertar Detalles (pedido nuevo: no hay nada que proteger todavía)
            $stmtDet = $this->prepararInsertDetalle();

            foreach ($detalles as $det) {
                $stmtDet->execute($this->paramsInsertDetalle((int) $id_pedido, $det));
            }

            $guardado->registrar($cabecera['token_guardado'] ?? '', (int) $id_empresa, 'pedidos', (int) $id_pedido, $secuencial, (int) $id_usuario);

            $this->db->commit();
            return $id_pedido;

        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Reemplaza el detalle de un pedido EXISTENTE respetando lo ya consumido por
     * una Consignación de Venta o Factura de Venta (§ verificado con el usuario):
     * las líneas ya registradas en otro documento se actualizan en su lugar
     * (conservan su id, nunca se borran-y-reinsertan) y no se puede quitarlas ni
     * reducir su cantidad por debajo de lo ya consumido. Las líneas realmente
     * nuevas (sin id) se insertan; las que el usuario quitó y NO tenían consumo
     * se dan de baja lógica normalmente.
     */
    private function sincronizarDetalles(int $id_pedido, int $id_empresa, array $detallesNuevos): void {
        $existentes = $this->repository->obtenerDetalles($id_pedido, $id_empresa);
        $consumo = $this->repository->getCantidadConsumidaPorDetalle(array_column($existentes, 'id'));

        // Líneas nuevas que traen un id de pedidos_detalle real (edición in-situ).
        $porId = [];
        foreach ($detallesNuevos as $det) {
            $idDet = (int) ($det['id'] ?? 0);
            if ($idDet > 0) {
                $porId[$idDet] = $det;
            }
        }

        $conUnidad = $this->repository->columnaUnidadMedidaExiste();
        $stmtUpdate = $this->db->prepare(
            "UPDATE pedidos_detalle SET id_producto = :id_producto, cantidad = :cantidad,
                precio_unitario = :precio, subtotal = :subtotal, iva = :iva, total = :total"
            . ($conUnidad ? ", id_unidad_medida = :id_unidad_medida" : "") . "
             WHERE id = :id"
        );
        $stmtBaja = $this->db->prepare("UPDATE pedidos_detalle SET eliminado = true WHERE id = :id");

        foreach ($existentes as $existente) {
            $idExistente = (int) $existente['id'];
            $consumida = (float) ($consumo[$idExistente] ?? 0);
            $nombre = $existente['producto_nombre'] ?? ('producto #' . $existente['id_producto']);

            if (!isset($porId[$idExistente])) {
                // El usuario quitó esta línea del formulario.
                if ($consumida > 0.0001) {
                    throw new Exception("No se puede quitar \"{$nombre}\" del pedido: ya tiene {$consumida} registrado en una consignación o factura.");
                }
                $stmtBaja->execute(['id' => $idExistente]);
                continue;
            }

            $nuevo = $porId[$idExistente];
            unset($porId[$idExistente]);

            if ($consumida > 0.0001 && (int) $nuevo['id_producto'] !== (int) $existente['id_producto']) {
                throw new Exception("No se puede cambiar el producto de \"{$nombre}\": ya tiene {$consumida} registrado en una consignación o factura.");
            }

            // Lo consumido está contado en la unidad de la línea: cambiarla cambiaría el saldo.
            $unidadNueva = $nuevo['id_unidad_medida'] ?? null;
            $unidadAntes = !empty($existente['id_unidad_medida']) ? (int) $existente['id_unidad_medida'] : null;
            if ($conUnidad && $consumida > 0.0001 && $unidadNueva !== $unidadAntes) {
                throw new Exception("No se puede cambiar la unidad de medida de \"{$nombre}\": ya tiene {$consumida} registrado en una consignación o factura.");
            }

            $nuevaCantidad = (float) ($nuevo['cantidad'] ?? 0);
            if ($nuevaCantidad < $consumida - 0.0001) {
                throw new Exception("No se puede reducir la cantidad de \"{$nombre}\" a {$nuevaCantidad}: ya tiene {$consumida} registrado en una consignación o factura.");
            }

            $params = [
                'id_producto' => $nuevo['id_producto'],
                'cantidad' => $nuevaCantidad,
                'precio' => $nuevo['precio_unitario'] ?? 0,
                'subtotal' => $nuevo['subtotal'] ?? 0,
                'iva' => $nuevo['iva'] ?? 0,
                'total' => $nuevo['total'] ?? 0,
                'id' => $idExistente,
            ];
            if ($conUnidad) {
                $params['id_unidad_medida'] = $unidadNueva;
            }
            $stmtUpdate->execute($params);
        }

        $stmtIns = $this->prepararInsertDetalle();
        foreach ($detallesNuevos as $det) {
            $idDet = (int) ($det['id'] ?? 0);
            if ($idDet > 0) {
                continue; // ya se procesó como actualización arriba (o se ignoró un id ajeno a este pedido)
            }
            $stmtIns->execute($this->paramsInsertDetalle($id_pedido, $det));
        }
    }

    /** INSERT de una línea del pedido (con su unidad cuando ya existe la columna). */
    private function prepararInsertDetalle(): \PDOStatement {
        $conUnidad = $this->repository->columnaUnidadMedidaExiste();
        return $this->db->prepare(
            "INSERT INTO pedidos_detalle (id_pedido, id_producto, cantidad, precio_unitario, subtotal, iva, total"
            . ($conUnidad ? ", id_unidad_medida" : "") . ")
             VALUES (:id_pedido, :id_producto, :cantidad, :precio, :subtotal, :iva, :total"
            . ($conUnidad ? ", :id_unidad_medida" : "") . ")"
        );
    }

    private function paramsInsertDetalle(int $idPedido, array $det): array {
        $params = [
            'id_pedido' => $idPedido,
            'id_producto' => $det['id_producto'],
            'cantidad' => $det['cantidad'],
            'precio' => $det['precio_unitario'] ?? 0,
            'subtotal' => $det['subtotal'] ?? 0,
            'iva' => $det['iva'] ?? 0,
            'total' => $det['total'] ?? 0,
        ];
        if ($this->repository->columnaUnidadMedidaExiste()) {
            $params['id_unidad_medida'] = $det['id_unidad_medida'] ?? null;
        }
        return $params;
    }

    public const ESTADOS = ['Pendiente', 'Procesado', 'Anulado'];

    /**
     * El estado de un pedido solo lo cambia a mano un administrador (niveles 2 y 3). Vive en el
     * Service porque el pedido se guarda desde la web y desde la app móvil: así ninguna entrada
     * se lo salta. El cambio automático por consignación no pasa por aquí.
     */
    private function exigirAdministradorParaEstado(): void {
        if ((int) ($_SESSION['nivel'] ?? 1) < 2) {
            throw new Exception('Solo un usuario administrador puede cambiar el estado de un pedido.');
        }
    }

    /**
     * ¿El estado actual del pedido se puso a mano? Un pedido congelado (Procesado / Anulado) se
     * puede volver a cambiar de estado solo en ese caso: si lo dejó Procesado una consignación,
     * el estado depende de ese documento y cambiarlo aquí lo dejaría contradiciéndolo.
     */
    public function estadoEsManual(array $cabecera, int $idEmpresa): bool {
        $estado = (string) ($cabecera['estado'] ?? '');
        if ($estado === 'Anulado') {
            return true; // ningún documento anula un pedido: siempre es manual
        }
        if ($estado !== 'Procesado') {
            return false;
        }
        return !$this->repository->estaCubiertoPorConsignacion((int) $cabecera['id'], $idEmpresa);
    }

    /**
     * Cambia SOLO el estado de un pedido congelado cuyo estado se puso a mano (p. ej. alguien lo
     * marcó Procesado sin consignarlo y hay que devolverlo a Pendiente). No toca nada más.
     */
    public function cambiarEstadoManual(int $id, string $nuevoEstado, int $idEmpresa, int $idUsuario): void {
        if (!in_array($nuevoEstado, self::ESTADOS, true)) {
            throw new Exception('Estado no válido.');
        }

        $enUso = $this->bloqueoService->verificarLibreOPropio(self::TABLA_BLOQUEO, $id, $idEmpresa, $idUsuario);
        if ($enUso !== null) {
            throw new Exception("Este pedido lo está usando ahora mismo {$enUso['usuario']}. Espera a que termine e intenta de nuevo.");
        }

        try {
            $this->db->beginTransaction();

            // Candado antes de leer (§8): una consignación guardándose a la vez recalcula este mismo estado.
            $this->repository->lockEstado($id, $idEmpresa);

            $anterior = $this->repository->obtenerPorId($id, $idEmpresa);
            if (!$anterior) {
                throw new Exception('El pedido no existe.');
            }
            $estadoAnterior = (string) ($anterior['estado'] ?? '');

            if ($estadoAnterior !== $nuevoEstado) {
                $this->exigirAdministradorParaEstado();

                if ($estadoAnterior === 'Procesado' && !$this->estadoEsManual($anterior, $idEmpresa)) {
                    throw new Exception('Este pedido lo procesó una consignación de venta: su estado no se cambia a mano. Para devolverlo a Pendiente, anule o elimine la consignación.');
                }

                $this->repository->actualizarEstado($id, $idEmpresa, $nuevoEstado, $idUsuario);

                $this->logService->registrar(
                    $idUsuario,
                    $idEmpresa,
                    'CAMBIAR_ESTADO_PEDIDO',
                    'pedidos_cabecera',
                    $id,
                    ['estado' => $estadoAnterior],
                    ['estado' => $nuevoEstado]
                );
            }

            $this->db->commit();
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function eliminarPedido($id, $id_empresa, $id_usuario) {
        $enUso = $this->bloqueoService->verificarLibreOPropio(self::TABLA_BLOQUEO, (int) $id, $id_empresa, $id_usuario);
        if ($enUso !== null) {
            throw new Exception("Este pedido lo está usando ahora mismo {$enUso['usuario']}. Espera a que termine e intenta de nuevo.");
        }

        try {
            $this->db->beginTransaction();

            $cabeceraAnterior = $this->repository->obtenerPorId((int) $id, $id_empresa);

            $detalles = $this->repository->obtenerDetalles((int) $id, $id_empresa);
            $consumo = $this->repository->getCantidadConsumidaPorDetalle(array_column($detalles, 'id'));
            $totalConsumido = array_sum($consumo);
            if ($totalConsumido > 0.0001) {
                throw new Exception("No se puede eliminar este pedido: tiene ítems ya registrados en una consignación o factura ({$totalConsumido} unidad(es) en total).");
            }

            $sql = "UPDATE pedidos_cabecera SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :user
                    WHERE id = :id AND id_empresa = :id_empresa";
            $this->db->prepare($sql)->execute(['user' => $id_usuario, 'id' => $id, 'id_empresa' => $id_empresa]);

            $sqlDet = "UPDATE pedidos_detalle SET eliminado = true
                       WHERE id_pedido = :id";
            $this->db->prepare($sqlDet)->execute(['id' => $id]);

            $this->logService->registrar($id_usuario, $id_empresa, 'ELIMINAR_PEDIDO', 'pedidos_cabecera', (int) $id, $this->normalizarParaAuditoria($cabeceraAnterior ?: null));

            $this->db->commit();
            return true;
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
