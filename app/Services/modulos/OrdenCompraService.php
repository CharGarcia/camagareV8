<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\OrdenCompraRepository;
use App\Rules\modulos\OrdenCompraRules;
use App\Services\LogSistemaService;
use App\Services\SecuencialService;
use App\core\Database;
use PDO;

class OrdenCompraService
{
    /** Estados válidos de una orden de compra (clave guardada => etiqueta). */
    public const ESTADOS = [
        'borrador' => 'Borrador',
        'enviado'  => 'Enviado',
        'aprobado' => 'Aprobado',
        'parcial'  => 'Recibido parcial',
        'recibido' => 'Recibido',
        'anulado'  => 'Anulado',
    ];

    public function __construct(
        private OrdenCompraRepository $repository,
        private OrdenCompraRules      $rules,
        private LogSistemaService     $logService
    ) {}

    /**
     * Totales de una orden a partir de su detalle, agrupados por tarifa de IVA.
     * Punto único de cálculo: lo usan el PDF, el Excel y la página de aprobación del
     * proveedor (el modal replica esta misma fórmula en JS para el cálculo en vivo).
     *
     * Se redondea a centavos en cada paso — base de cada línea, IVA de cada línea sobre
     * esa base ya redondeada y acumulados — para que la suma de los subtotales que se ven
     * impresos coincida siempre con el TOTAL, sin arrastrar decimales invisibles.
     *
     * Devuelve:
     *   subtotal   → suma de las bases (sin impuestos)
     *   grupos     → por código de tarifa: ['label', 'porcentaje', 'base', 'iva']
     *   total_iva  → suma del IVA de todos los grupos
     *   total      → subtotal + total_iva
     */
    public static function calcularTotales(array $detalles): array
    {
        $r2 = static fn(float $v): float => round($v, 2);

        $subtotal = 0.0;
        $grupos   = [];

        foreach ($detalles as $d) {
            $base = $r2(((float) ($d['cantidad'] ?? 0)) * ((float) ($d['precio_unitario'] ?? 0)));
            $pct  = (float) ($d['porcentaje_iva'] ?? 0);
            // El código distingue tarifas que comparten porcentaje (0%, Exento, No objeto);
            // si la línea es anterior a la tarifa por línea, cae en el grupo del 0%.
            $cod  = (string) ($d['codigo_iva'] ?? '');
            if ($cod === '') {
                $cod = 'p' . number_format($pct, 2, '.', '');
            }
            $label = trim((string) ($d['nombre_tarifa_iva'] ?? '')) ?: (rtrim(rtrim(number_format($pct, 2, '.', ''), '0'), '.') . '%');

            $subtotal = $r2($subtotal + $base);

            if (!isset($grupos[$cod])) {
                $grupos[$cod] = ['label' => $label, 'porcentaje' => $pct, 'base' => 0.0, 'iva' => 0.0];
            }
            $grupos[$cod]['base'] = $r2($grupos[$cod]['base'] + $base);
            $grupos[$cod]['iva']  = $r2($grupos[$cod]['iva'] + $r2($base * $pct / 100));
        }

        $totalIva = 0.0;
        foreach ($grupos as $g) {
            $totalIva = $r2($totalIva + $g['iva']);
        }

        return [
            'subtotal'  => $subtotal,
            'grupos'    => $grupos,
            'total_iva' => $totalIva,
            'total'     => $r2($subtotal + $totalIva),
        ];
    }

    public function getListado(
        int $idEmpresa,
        string $buscar,
        int $page,
        int $perPage,
        string $ordenCol,
        string $ordenDir,
        ?int $idUsuarioFiltro = null
    ): array {
        return $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro);
    }

    public function getById(int $id, int $idEmpresa): ?array
    {
        $orden = $this->repository->getById($id, $idEmpresa);
        if (!$orden) return null;
        $orden['detalle'] = $this->repository->getDetalle($id, $idEmpresa);
        return $orden;
    }

    public function getSiguienteSecuencial(int $idPuntoEmision, ?string $fecha = null): array
    {
        $secService = new SecuencialService();
        return $secService->obtenerSiguienteSecuencial($idPuntoEmision, 'Órdenes de compra', $fecha);
    }

    public function crear(array $data, array $items): int
    {
        $this->rules->validarCabecera($data);
        $this->rules->validarDetalle($items);
        if (!isset(self::ESTADOS[$data['estado'] ?? 'borrador'])) {
            throw new \Exception('Estado no válido.');
        }

        $db = $this->repository->getDb();

        $this->repository->beginTransaction();
        try {
            $db = $this->repository->getDb();

            // Obtener datos del punto de emisión
            $estabData = $this->_getDatosSerie((int)$data['id_establecimiento'], (int)$data['id_punto_emision']);

            // Obtener siguiente secuencial
            $secService = new SecuencialService();
            $secResult  = $secService->obtenerSiguienteSecuencial((int)$data['id_punto_emision'], 'Órdenes de compra', $data['fecha_orden'] ?? null);

            $data['establecimiento'] = $estabData['establecimiento'];
            $data['punto_emision']   = $estabData['punto_emision'];
            $data['secuencial']      = $secResult['formateado'];

            // El listado filtra por el tipo_ambiente vigente de la empresa (separa
            // pruebas/producción); sin esto la orden se guarda pero no aparece en la lista.
            $stmtAmb = $db->prepare("SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa");
            $stmtAmb->execute([':id_empresa' => $data['id_empresa']]);
            $data['tipo_ambiente'] = $stmtAmb->fetchColumn() ?: '1';

            // Mismo control anti-duplicado que Factura de Venta: el candado de
            // obtenerSiguienteSecuencial() ya evita la mayoría de las carreras, pero si
            // hay puntos de emisión "gemelos" (mismo código, distinto id) el candado no
            // los detecta — este chequeo + el índice único de la tabla son la red final.
            if ($this->repository->existeSecuencial(
                (int) $data['id_empresa'],
                (int) $data['id_establecimiento'],
                (int) $data['id_punto_emision'],
                (string) $data['secuencial']
            )) {
                throw new \Exception(\App\Services\SecuencialService::mensajeRepetido((int) $data['id_punto_emision'], (int) $data['id_empresa'], 'Órdenes de compra', (string) $data['secuencial'], $data['fecha_emision'] ?? null));
            }

            try {
                $idOrden = $this->repository->insertar($data);
            } catch (\PDOException $e) {
                if (($e->errorInfo[0] ?? '') === '23505') {
                    throw new \Exception(\App\Services\SecuencialService::mensajeRepetido((int) $data['id_punto_emision'], (int) $data['id_empresa'], 'Órdenes de compra', (string) $data['secuencial'], $data['fecha_emision'] ?? null));
                }
                throw $e;
            }
            $this->_marcarFechasEstado($idOrden, (int) $data['id_empresa'], (string) ($data['estado'] ?? 'borrador'), (int) $data['created_by']);

            foreach ($items as $item) {
                $this->repository->insertarDetalle([
                    'id_orden'        => $idOrden,
                    'id_empresa'      => $data['id_empresa'],
                    'id_producto'     => $item['id_producto'] ?? null,
                    'descripcion'     => trim($item['descripcion']),
                    'cantidad'        => (float)$item['cantidad'],
                    'precio_unitario' => (float)$item['precio_unitario'],
                    'codigo_iva'      => trim((string)($item['codigo_iva'] ?? '')),
                    'porcentaje_iva'  => (float)($item['porcentaje_iva'] ?? 0),
                    'notas'           => trim((string)($item['notas'] ?? '')),
                    'created_by'      => $data['created_by'],
                ]);
            }

            $this->logService->registrar(
                (int)$data['created_by'],
                (int)$data['id_empresa'],
                'crear',
                'ordenes_compra',
                $idOrden,
                null,
                $data
            );

            $this->repository->commit();
            return $idOrden;
        } catch (\Throwable $e) {
            $this->repository->rollBack();
            throw $e;
        }
    }

    public function actualizar(int $id, int $idEmpresa, array $data, array $items): void
    {
        $this->rules->validarCabecera($data);
        $this->rules->validarDetalle($items);

        $this->repository->beginTransaction();
        try {
            $anterior = $this->repository->getById($id, $idEmpresa);
            if (!$anterior) throw new \Exception('Orden de compra no encontrada.');
            $this->_validarEditable($anterior);

            // El estado se elige a mano en el modal (cualquiera de la lista, desde 2026-11-06).
            if (!isset(self::ESTADOS[$data['estado'] ?? 'borrador'])) {
                throw new \Exception('Estado no válido.');
            }

            $estabData = $this->_getDatosSerie((int)$data['id_establecimiento'], (int)$data['id_punto_emision']);
            $data['establecimiento'] = $estabData['establecimiento'];
            $data['punto_emision']   = $estabData['punto_emision'];

            $this->repository->actualizar($id, $idEmpresa, $data);
            $this->_marcarFechasEstado($id, $idEmpresa, (string) ($data['estado'] ?? 'borrador'), (int) $data['updated_by']);
            $this->repository->eliminarDetalle($id, $idEmpresa);

            foreach ($items as $item) {
                $this->repository->insertarDetalle([
                    'id_orden'        => $id,
                    'id_empresa'      => $idEmpresa,
                    'id_producto'     => $item['id_producto'] ?? null,
                    'descripcion'     => trim($item['descripcion']),
                    'cantidad'        => (float)$item['cantidad'],
                    'precio_unitario' => (float)$item['precio_unitario'],
                    'codigo_iva'      => trim((string)($item['codigo_iva'] ?? '')),
                    'porcentaje_iva'  => (float)($item['porcentaje_iva'] ?? 0),
                    'notas'           => trim((string)($item['notas'] ?? '')),
                    'created_by'      => $data['updated_by'],
                ]);
            }

            $this->logService->registrar(
                (int)$data['updated_by'],
                $idEmpresa,
                'actualizar',
                'ordenes_compra',
                $id,
                $anterior,
                $data
            );

            $this->repository->commit();
        } catch (\Throwable $e) {
            $this->repository->rollBack();
            throw $e;
        }
    }

    /** Solo se puede eliminar una orden en Borrador. Enviada/Aprobada se anulan (anular()); Recibida se desvincula primero. */
    public function eliminar(int $id, int $idEmpresa, int $idUsuario): void
    {
        $this->repository->beginTransaction();
        try {
            $anterior = $this->repository->getById($id, $idEmpresa);
            if (!$anterior) throw new \Exception('Orden de compra no encontrada.');

            $estado = $anterior['estado'] ?? '';
            if ($estado !== 'borrador') {
                $mapa = [
                    'enviado'  => 'Esta orden ya fue enviada al proveedor: no se puede eliminar, solo anular.',
                    'aprobado' => 'Esta orden ya fue aprobada: no se puede eliminar, solo anular.',
                    'parcial'  => 'Esta orden ya tiene entregas recibidas; desvincule primero todas las compras desde Compras.',
                    'recibido' => 'Esta orden ya fue recibida (vinculada a una compra); desvincúlela primero desde la compra correspondiente.',
                    'anulado'  => 'Esta orden ya está anulada.',
                ];
                throw new \Exception($mapa[$estado] ?? 'Solo se puede eliminar una orden en estado Borrador.');
            }
            if ($this->_yaEnviada($anterior)) {
                throw new \Exception('Esta orden ya fue enviada al proveedor: no se puede eliminar, solo anular.');
            }

            $this->repository->eliminar($id, $idEmpresa, $idUsuario);

            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                'eliminar',
                'ordenes_compra',
                $id,
                $anterior,
                null
            );

            $this->repository->commit();
        } catch (\Throwable $e) {
            $this->repository->rollBack();
            throw $e;
        }
    }

    /** Anula una orden Enviada o Aprobada (no elimina el registro, solo cambia su estado). */
    public function anular(int $id, int $idEmpresa, int $idUsuario): void
    {
        $orden = $this->repository->getById($id, $idEmpresa);
        if (!$orden) throw new \Exception('Orden de compra no encontrada.');

        $estado = $orden['estado'] ?? '';
        if (!in_array($estado, ['enviado', 'aprobado'], true)) {
            $mapa = [
                'borrador' => 'Una orden en Borrador se elimina, no se anula.',
                'parcial'  => 'Esta orden ya tiene entregas recibidas; no se puede anular. Desvincule las compras o ciérrela como recibida desde Compras.',
                'recibido' => 'Esta orden ya fue recibida (vinculada a una compra); desvincúlela primero desde la compra correspondiente.',
                'anulado'  => 'Esta orden ya está anulada.',
            ];
            throw new \Exception($mapa[$estado] ?? 'Esta orden no se puede anular en su estado actual.');
        }

        $this->repository->cambiarEstado($id, $idEmpresa, 'anulado', $idUsuario, false);
        $this->logService->registrar($idUsuario, $idEmpresa, 'anular', 'ordenes_compra', $id, ['estado' => $estado], ['estado' => 'anulado']);
    }

    /**
     * Duplica una orden Enviada/Aprobada/Recibida Parcialmente en una nueva orden en
     * Borrador, para poder corregirla y volver a enviarla (la original ya no se puede
     * editar directamente). Si viene de Recibido Parcial, solo copia el SALDO pendiente
     * de cada línea (pedido - ya recibido en las compras vinculadas), no el pedido
     * completo — para no duplicar lo que ya llegó. $anularOriginal solo aplica cuando la
     * original está en Enviado/Aprobado (sin entregas reales todavía); una orden con
     * entregas parciales no se anula automáticamente, porque ya tiene historial real.
     */
    public function duplicar(int $id, int $idEmpresa, int $idUsuario, bool $anularOriginal): int
    {
        $orden = $this->repository->getById($id, $idEmpresa);
        if (!$orden) throw new \Exception('Orden de compra no encontrada.');

        $estado = $orden['estado'] ?? '';
        // Un Borrador que ya salió (regresado a Borrador a mano) también se duplica: sus ítems
        // están bloqueados y duplicar es la forma de corregirla.
        $borradorYaEnviado = $estado === 'borrador' && $this->_yaEnviada($orden);
        if (!$borradorYaEnviado && !in_array($estado, ['enviado', 'aprobado', 'parcial'], true)) {
            throw new \Exception('Solo se puede duplicar una orden Enviada, Aprobada o Recibida Parcialmente.');
        }

        $lineas = $this->repository->getDetalle($id, $idEmpresa);
        $items  = [];

        if ($estado === 'parcial') {
            $recibido = $this->repository->getRecibidoAcumuladoPorProducto($id, $idEmpresa);
            foreach ($lineas as $l) {
                $idProd       = (int) ($l['id_producto'] ?? 0);
                $cantPedida   = (float) ($l['cantidad'] ?? 0);
                $cantRestante = $idProd > 0 ? max(0.0, $cantPedida - ($recibido[$idProd] ?? 0.0)) : $cantPedida;
                if ($cantRestante <= 0.001) continue; // esta línea ya se recibió completa
                $items[] = [
                    'id_producto'     => $l['id_producto'] ?? null,
                    'descripcion'     => $l['descripcion'],
                    'cantidad'        => $cantRestante,
                    'precio_unitario' => $l['precio_unitario'],
                    'codigo_iva'      => $l['codigo_iva'] ?? '',
                    'porcentaje_iva'  => $l['porcentaje_iva'] ?? 0,
                    'notas'           => $l['notas'] ?? '',
                ];
            }
        } else {
            foreach ($lineas as $l) {
                $items[] = [
                    'id_producto'     => $l['id_producto'] ?? null,
                    'descripcion'     => $l['descripcion'],
                    'cantidad'        => $l['cantidad'],
                    'precio_unitario' => $l['precio_unitario'],
                    'codigo_iva'      => $l['codigo_iva'] ?? '',
                    'porcentaje_iva'  => $l['porcentaje_iva'] ?? 0,
                    'notas'           => $l['notas'] ?? '',
                ];
            }
        }
        if (empty($items)) {
            throw new \Exception('No quedan cantidades pendientes por duplicar: esta orden ya se recibió por completo.');
        }

        $data = [
            'id_empresa'         => $idEmpresa,
            'id_proveedor'       => $orden['id_proveedor'],
            'id_establecimiento' => $orden['id_establecimiento'],
            'id_punto_emision'   => $orden['id_punto_emision'],
            'fecha_orden'        => date('Y-m-d'),
            'fecha_recepcion'    => null,
            'solicitado_por'     => $orden['solicitado_por'] ?? null,
            'observaciones'      => trim('Duplicada de la orden ' . ($orden['numero_orden'] ?? '') . '.'),
            'estado'             => 'borrador',
            'created_by'         => $idUsuario,
            'updated_by'         => $idUsuario,
        ];

        $idNueva = $this->crear($data, $items);

        // Solo se ofrece anular la original cuando aún no tiene entregas reales.
        if ($anularOriginal && in_array($estado, ['enviado', 'aprobado'], true)) {
            $this->anular($id, $idEmpresa, $idUsuario);
        }

        return $idNueva;
    }

    /**
     * Genera (o reutiliza si ya existe) el token de aprobación pública de la orden.
     * Se llama al enviar el correo, para poder incluir el enlace de aprobación.
     */
    public function obtenerTokenAprobacion(int $id, int $idEmpresa): string
    {
        $orden = $this->repository->getById($id, $idEmpresa);
        if (!$orden) throw new \Exception('Orden de compra no encontrada.');
        if (!empty($orden['aprobacion_token'])) {
            return (string) $orden['aprobacion_token'];
        }
        $token = bin2hex(random_bytes(24));
        $this->repository->setTokenAprobacion($id, $token);
        return $token;
    }

    /** Marca la orden como enviada al proveedor (borrador → enviado); no hace nada si ya no está en borrador. */
    public function marcarEnviado(int $id, int $idEmpresa, int $idUsuario): void
    {
        $orden = $this->repository->getById($id, $idEmpresa);
        if (!$orden) throw new \Exception('Orden de compra no encontrada.');
        if (($orden['estado'] ?? '') !== 'borrador') {
            return; // ya se envió antes (reenvío) o está en un estado posterior: no hay transición que hacer.
        }
        $this->repository->marcarEnviado($id, $idEmpresa, $idUsuario);
        $this->logService->registrar($idUsuario, $idEmpresa, 'enviar', 'ordenes_compra', $id, ['estado' => 'borrador'], ['estado' => 'enviado']);
    }

    /**
     * Aprueba la orden (enviado → aprobado). $idUsuario null = aprobación pública del
     * proveedor por token (sin sesión); con id = aprobación manual desde el sistema.
     */
    public function marcarAprobado(int $id, int $idEmpresa, ?int $idUsuario, string $aprobadoPor, string $ip = '0.0.0.0'): void
    {
        $orden = $this->repository->getById($id, $idEmpresa);
        if (!$orden) throw new \Exception('Orden de compra no encontrada.');

        $estado = $orden['estado'] ?? '';
        if ($estado !== 'enviado') {
            $mapa = [
                'borrador' => 'Esta orden todavía no ha sido enviada al proveedor.',
                'aprobado' => 'Esta orden ya fue aprobada.',
                'recibido' => 'Esta orden ya fue recibida.',
                'anulado'  => 'Esta orden está anulada.',
            ];
            throw new \Exception($mapa[$estado] ?? 'Esta orden no puede aprobarse en su estado actual.');
        }

        $this->repository->marcarAprobado($id, $idEmpresa, $idUsuario, $aprobadoPor, $ip);
        try {
            $this->logService->registrar(
                $idUsuario ?? 0, $idEmpresa, 'aprobar', 'ordenes_compra', $id,
                ['estado' => 'enviado'], ['estado' => 'aprobado', 'aprobado_por' => $aprobadoPor, 'ip' => $ip]
            );
        } catch (\Throwable $e) { /* log no crítico: no debe impedir que la aprobación quede registrada */ }
    }

    /** Orden por su token público de aprobación (para la página /aprobar-orden-compra/{token}). */
    public function getAprobacionPorToken(string $token): ?array
    {
        $orden = $this->repository->getPorTokenAprobacion($token);
        if (!$orden) return null;
        $orden['detalle'] = $this->repository->getDetalle((int) $orden['id'], (int) $orden['id_empresa']);
        return $orden;
    }

    /** Aprobación pública por el proveedor desde el enlace del correo (sin sesión). */
    public function aprobarPorTokenProveedor(string $token, string $ip): array
    {
        $orden = $this->getAprobacionPorToken($token);
        if (!$orden) {
            throw new \Exception('El enlace no es válido o la orden ya no está disponible.');
        }
        $this->marcarAprobado((int) $orden['id'], (int) $orden['id_empresa'], null, 'Proveedor (vía correo)', $ip);
        return ['numero_orden' => $orden['numero_orden'] ?? ''];
    }

    /**
     * Cambia el estado elegido a mano en el modal, sin tocar cabecera ni ítems. Se permite
     * cualquier estado de la lista (decisión del usuario, 2026-11-06), incluso Recibido
     * parcial / Recibido sin compra vinculada. Una orden que ya salió (fecha_envio puesta)
     * y se regresa a Borrador sigue con sus ítems de solo lectura (_validarEditable).
     */
    public function cambiarEstadoManual(int $id, int $idEmpresa, int $idUsuario, string $estado, string $nombreUsuario): void
    {
        if (!isset(self::ESTADOS[$estado])) {
            throw new \Exception('Estado no válido.');
        }

        $this->repository->beginTransaction();
        try {
            $orden = $this->repository->getById($id, $idEmpresa);
            if (!$orden) throw new \Exception('Orden de compra no encontrada.');

            $anterior = (string) ($orden['estado'] ?? '');
            if ($anterior === $estado) {
                throw new \Exception('La orden ya está en estado ' . self::ESTADOS[$estado] . '.');
            }

            $this->repository->cambiarEstadoManual($id, $idEmpresa, $estado, $idUsuario, 'Manual (' . $nombreUsuario . ')');
            $this->logService->registrar(
                $idUsuario, $idEmpresa, 'cambiar_estado', 'ordenes_compra', $id,
                ['estado' => $anterior], ['estado' => $estado, 'origen' => 'manual']
            );

            $this->repository->commit();
        } catch (\Throwable $e) {
            $this->repository->rollBack();
            throw $e;
        }
    }

    /**
     * Si se guarda el formulario con un estado ya "emitido" elegido en el selector, deja las
     * mismas fechas que el cambio manual (fecha de envío, aprobación, recepción). Borrador y
     * Anulado no marcan nada.
     */
    private function _marcarFechasEstado(int $id, int $idEmpresa, string $estado, int $idUsuario): void
    {
        if (!in_array($estado, ['enviado', 'aprobado', 'parcial', 'recibido'], true)) return;
        $this->repository->cambiarEstadoManual($id, $idEmpresa, $estado, $idUsuario, 'Manual');
    }

    /** true si la orden ya salió alguna vez al proveedor (aunque ahora esté de vuelta en Borrador). */
    private function _yaEnviada(array $orden): bool
    {
        return !empty($orden['fecha_envio']);
    }

    /**
     * Bloquea la edición de cabecera e ítems una vez enviada la orden: solo lectura desde
     * 'enviado' en adelante, y también en Borrador si la orden ya salió alguna vez y la
     * regresaron a Borrador con el cambio manual de estado.
     */
    private function _validarEditable(array $orden): void
    {
        $estado = $orden['estado'] ?? '';
        $participios = ['enviado' => 'enviada', 'aprobado' => 'aprobada', 'parcial' => 'recibida parcialmente', 'recibido' => 'recibida', 'anulado' => 'anulada'];
        if (isset($participios[$estado])) {
            throw new \Exception("Esta orden ya fue {$participios[$estado]} y no se puede editar.");
        }
        if ($this->_yaEnviada($orden)) {
            throw new \Exception('Esta orden ya fue enviada al proveedor: aunque esté en Borrador, sus ítems no se pueden editar. Duplíquela para corregirla.');
        }
    }

    private function _getDatosSerie(int $idEstablecimiento, int $idPuntoEmision): array
    {
        $db = $this->repository->getDb();
        $sql = "SELECT ee.codigo AS establecimiento, pe.codigo_punto AS punto_emision
                FROM empresa_establecimiento ee
                JOIN empresa_punto_emision pe ON pe.id = :id_punto AND pe.id_establecimiento = ee.id
                WHERE ee.id = :id_estab AND ee.estado = 'activo' AND pe.estado = 'activo'
                LIMIT 1";
        $st = $db->prepare($sql);
        $st->execute([':id_punto' => $idPuntoEmision, ':id_estab' => $idEstablecimiento]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new \Exception('No se encontraron datos del establecimiento o punto de emisión seleccionado.');
        }
        return $row;
    }
}
