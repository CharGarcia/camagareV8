<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

class InventarioRepository extends BaseRepository
{
    /**
     * Movimientos POSITIVOS que no son una entrada propia del lote: devuelven al stock una
     * unidad que ya había salido (retornos, reversos, ediciones/eliminaciones de
     * consignación, notas de crédito…). Llevan el NUP/caducidad de la salida, así que no
     * deciden cuál es la caducidad del lote ni "fundan" un NUP propio.
     */
    public const REFERENCIAS_DEVOLUCION = [
        'RETORNO_CV', 'CAMBIO_ESTADO_RETORNO_CV', 'ELIMINACION_RETORNO_CV',
        'EDICION_CONSIGNACION_VENTA', 'ELIMINACION_CONSIGNACION_VENTA',
        'FACTURACION_CV', 'CAMBIO_PRODUCTO_CV', 'nota_credito',
    ];

    /**
     * CADUCIDAD PRINCIPAL DE CADA LOTE — subconsulta (id_producto, numero_lote, caducidad).
     *
     * Un lote del fabricante tiene una sola caducidad, pero en el kardex muchos lotes quedaron
     * con varias: la principal y variantes (fin de mes, fechas sueltas, o la fecha del
     * movimiento que puso la migración cuando el vencimiento venía en cero). Antes cada
     * salida tomaba MAX(fecha_caducidad) del lote, es decir la VARIANTE más tardía, y así la
     * propagaba a cada documento nuevo (caso medido 24-11-2026: lote W020419902 con principal
     * 23-02-2027 ofrecía 30-11-2027).
     *
     * Regla: la caducidad con la que ENTRÓ más cantidad en las entradas propias del lote, en
     * cualquier bodega (sin devoluciones ni transferencias, que copian la de origen); empate:
     * la de la primera entrada. Sin ninguna entrada con caducidad, el lote no aparece aquí y
     * el llamador usa la que tenía (COALESCE con su MAX de siempre).
     *
     * La usan el selector de lotes de todos los documentos de salida, el lote automático,
     * las series de Transferencias, el Encerado y el Reporte de Inventarios: todos tienen que
     * mostrar y grabar la misma fecha.
     *
     * @param string $paramEmpresa placeholder de la empresa en la consulta del llamador (p. ej. ':e').
     * @param string $condExtra    condiciones adicionales sobre el alias `x` (p. ej. " AND x.id_producto = :p"),
     *                             para leer solo los productos que hacen falta.
     */
    public static function sqlCaducidadPrincipalLote(string $paramEmpresa, string $condExtra = ''): string
    {
        $excluir = implode(', ', array_map(
            static fn($v) => "'" . $v . "'",
            array_merge(self::REFERENCIAS_DEVOLUCION, ['transferencia_inventario'])
        ));
        return "SELECT DISTINCT ON (c.id_producto, c.numero_lote)
                       c.id_producto, c.numero_lote, c.fecha_caducidad AS caducidad
                FROM (
                    SELECT x.id_producto, x.numero_lote, x.fecha_caducidad,
                           SUM(x.cantidad) AS entrada, MIN(x.fecha_movimiento) AS primera
                    FROM inventario_kardex x
                    WHERE x.id_empresa = {$paramEmpresa} AND x.eliminado = false AND x.cantidad > 0
                      AND NULLIF(TRIM(x.numero_lote), '') IS NOT NULL AND x.fecha_caducidad IS NOT NULL
                      AND COALESCE(x.referencia_tipo, '') NOT IN ({$excluir}){$condExtra}
                    GROUP BY x.id_producto, x.numero_lote, x.fecha_caducidad
                ) c
                ORDER BY c.id_producto, c.numero_lote, c.entrada DESC, c.primera ASC";
    }

    /**
     * Observación general de una carga de inventario (alias `ic`) tal como se muestra: de las
     * migradas solo la referencia. Misma regla que App\Helpers\ObservacionCargaInventario.
     */
    private const OBS_CARGA_SQL =
        "CASE WHEN ic.observacion ~ 'Ref\\s*:'
              THEN NULLIF(NULLIF(TRIM(substring(ic.observacion from 'Ref\\s*:\\s*([^·]*)')), ''), '—')
              ELSE ic.observacion END";

    public function __construct()
    {
        parent::__construct('inventario_kardex');
    }

    // ────────────────────────────────────────────────────────────────
    // STOCK ACTUAL
    // ────────────────────────────────────────────────────────────────

    /**
     * Stock actual de varios productos a la vez en una sola bodega (una sola
     * consulta, evita N+1). Devuelve [id_producto => stock]; los productos
     * sin ningún movimiento no aparecen en el resultado (asumir 0).
     * @param int|null    $excludeRefId   ID de referencia a excluir (para ediciones)
     * @param string|null $excludeRefTipo Tipo de referencia a excluir (para ediciones)
     */
    public function getStockActualPorProductos(
        array $idProductos,
        int $idBodega,
        int $idEmpresa,
        ?int $excludeRefId = null,
        ?string $excludeRefTipo = null
    ): array {
        $idProductos = array_values(array_unique(array_map('intval', $idProductos)));
        if (empty($idProductos)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($idProductos), '?'));
        $params = array_merge([$idBodega, $idEmpresa, $idEmpresa], $idProductos);

        // Al editar un documento, su propio movimiento no debe restar del saldo que se
        // muestra: el saldo relevante es el que habría "sin este documento" (igual que
        // hace getStockActual() / getLotesDisponibles()).
        $whereExcluir = "";
        if ($excludeRefId !== null && $excludeRefTipo !== null) {
            $whereExcluir = " AND NOT (referencia_id = ? AND referencia_tipo = ?)";
            $params[] = $excludeRefId;
            $params[] = $excludeRefTipo;
        }

        $sql = "SELECT id_producto, COALESCE(SUM(cantidad), 0) AS stock
                FROM inventario_kardex
                WHERE id_bodega = ? AND id_empresa = ? AND eliminado = false
                  AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = ?)
                  AND id_producto IN ($placeholders)
                  $whereExcluir
                GROUP BY id_producto";
        $st = $this->db->prepare($sql);
        $st->execute($params);

        $resultado = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $resultado[(int) $row['id_producto']] = (float) $row['stock'];
        }
        return $resultado;
    }

    /**
     * Obtiene el stock actual real sumando todos los movimientos del Kardex.
     * Es la fuente de verdad absoluta para validaciones.
     * @param int|null $excludeRefId ID de referencia a excluir (para ediciones)
     * @param string|null $excludeRefTipo Tipo de referencia a excluir (para ediciones)
     */
    public function getStockActual(int $idProducto, int $idBodega, int $idEmpresa, ?int $excludeRefId = null, ?string $excludeRefTipo = null, ?string $lote = null): float
    {
        $whereExcluir = "";
        $params = [':e' => $idEmpresa, ':p' => $idProducto, ':b' => $idBodega];

        if ($excludeRefId !== null && $excludeRefTipo !== null) {
            $whereExcluir = " AND NOT (referencia_id = :erid AND referencia_tipo = :ertipo)";
            $params[':erid'] = $excludeRefId;
            $params[':ertipo'] = $excludeRefTipo;
        }

        $whereLote = "";
        if ($lote !== null && $lote !== '') {
            if ($lote === 'sin_lote') {
                $whereLote = " AND (numero_lote IS NULL OR numero_lote = '' OR numero_lote = 'sin_lote')";
            } else {
                $whereLote = " AND numero_lote = :lote";
                $params[':lote'] = $lote;
            }
        }

        $sql = "SELECT ROUND(COALESCE(SUM(cantidad), 0), 2) 
                FROM inventario_kardex 
                WHERE id_empresa = :e AND id_producto = :p AND id_bodega = :b AND eliminado = false 
                  AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :e)
                  $whereExcluir $whereLote";
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return (float) $st->fetchColumn();
    }
    
    /**
     * Obtiene el stock actual registrado en la tabla de caché (denormalizada).
     * Útil para listados rápidos de stock resumen.
     */
    public function getStockCache(int $idProducto, int $idBodega, int $idEmpresa): float
    {
        $sql = "SELECT stock_actual FROM productos_bodegas
                WHERE id_empresa = :e AND id_producto = :p AND id_bodega = :b AND eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([':e' => $idEmpresa, ':p' => $idProducto, ':b' => $idBodega]);
        return (float) ($st->fetchColumn() ?: 0);
    }

    public function getStockLote(int $idProducto, int $idBodega, int $idEmpresa, string $lote, ?int $excludeRefId = null, ?string $excludeRefTipo = null): float
    {
        $whereExcluir = "";
        $params = [':e' => $idEmpresa, ':p' => $idProducto, ':b' => $idBodega];

        if ($excludeRefId !== null && $excludeRefTipo !== null) {
            $whereExcluir = " AND NOT (referencia_id = :erid AND referencia_tipo = :ertipo)";
            $params[':erid'] = $excludeRefId;
            $params[':ertipo'] = $excludeRefTipo;
        }

        if ($lote === 'sin_lote') {
            $whereLote = " AND (numero_lote IS NULL OR numero_lote = '' OR numero_lote = 'sin_lote')";
        } else {
            $whereLote = " AND numero_lote = :l";
            $params[':l'] = $lote;
        }

        $sql = "SELECT ROUND(COALESCE(SUM(cantidad), 0), 2) FROM inventario_kardex
                WHERE id_empresa = :e AND id_producto = :p AND id_bodega = :b 
                  AND eliminado = false 
                  AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :e)
                  $whereLote $whereExcluir";
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return (float) ($st->fetchColumn() ?: 0);
    }

    /** Id de la factura de venta a partir de su número «001-001-000000123» (null si no existe). */
    public function getIdVentaPorNumero(int $idEmpresa, string $numDoc): ?int
    {
        if (!preg_match('/^(\d+)-(\d+)-(\d+)$/', trim($numDoc), $m)) {
            return null;
        }
        $st = $this->db->prepare(
            "SELECT id FROM ventas_cabecera
             WHERE id_empresa = :e AND eliminado = false
               AND LPAD(establecimiento::text, 3, '0') = :est
               AND LPAD(punto_emision::text, 3, '0') = :pto
               AND LPAD(secuencial::text, 9, '0') = :sec
             ORDER BY id DESC LIMIT 1"
        );
        $st->execute([
            ':e'   => $idEmpresa,
            ':est' => str_pad($m[1], 3, '0', STR_PAD_LEFT),
            ':pto' => str_pad($m[2], 3, '0', STR_PAD_LEFT),
            ':sec' => str_pad($m[3], 9, '0', STR_PAD_LEFT),
        ]);
        $id = $st->fetchColumn();
        return $id ? (int) $id : null;
    }

    /**
     * Lo que la factura sacó de inventario, con su lote/caducidad/NUP. Con $idProducto = null
     * trae todos los productos de la factura en una sola consulta (selector de lotes de la NC).
     */
    public function getSalidasVentaProducto(int $idEmpresa, ?int $idProducto, int $idVenta): array
    {
        $filtroProd = $idProducto !== null ? 'AND id_producto = :p' : '';
        $st = $this->db->prepare(
            "SELECT id_producto, numero_lote, fecha_caducidad, nup, ABS(cantidad) AS cantidad
             FROM inventario_kardex
             WHERE id_empresa = :e AND referencia_id = :v {$filtroProd}
               AND referencia_tipo = 'factura_venta' AND tipo_movimiento = 'salida'
               AND eliminado = false
             ORDER BY id"
        );
        $params = [':e' => $idEmpresa, ':v' => $idVenta];
        if ($idProducto !== null) $params[':p'] = $idProducto;
        $st->execute($params);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Lote/caducidad/NUP escritos en las líneas de la factura (respaldo cuando el kardex no lo trae). */
    public function getLotesDetalleVenta(?int $idProducto, int $idVenta): array
    {
        $filtroProd = $idProducto !== null ? 'AND id_producto = :p' : '';
        $st = $this->db->prepare(
            "SELECT id_producto, numero_lote, fecha_caducidad, nup, cantidad
             FROM ventas_detalle
             WHERE id_venta = :v AND id_producto IS NOT NULL {$filtroProd}
             ORDER BY id"
        );
        $params = [':v' => $idVenta];
        if ($idProducto !== null) $params[':p'] = $idProducto;
        $st->execute($params);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Líneas de una factura por id, con su producto y lote/NUP (enlace de cada ítem de una NC). */
    public function getLineasVenta(int $idVenta, array $idsDetalle): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsDetalle))));
        if (!$ids) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $st = $this->db->prepare(
            "SELECT id, id_producto, numero_lote, nup, id_unidad_medida
             FROM ventas_detalle
             WHERE id_venta = ? AND id IN ($marcas)"
        );
        $st->execute(array_merge([$idVenta], $ids));

        $lineas = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $l) {
            $lineas[(int) $l['id']] = $l;
        }
        return $lineas;
    }

    /**
     * Lo ya devuelto por notas de crédito vigentes del mismo documento, por producto, lote y NUP.
     * $excluirIdNc deja fuera una nota (la que se está editando: su devolución se rehace).
     */
    public function getDevueltoPorNcDeDocumento(int $idEmpresa, ?int $idProducto, string $numDoc, ?int $excluirIdNc = null): array
    {
        $filtroProd = $idProducto !== null ? 'AND id_producto = :p' : '';
        $filtroNc   = $excluirIdNc ? 'AND referencia_id <> :x' : '';
        $st = $this->db->prepare(
            "SELECT id_producto, COALESCE(numero_lote, '') AS lote, COALESCE(nup, '') AS nup, SUM(cantidad) AS cantidad
             FROM inventario_kardex
             WHERE id_empresa = :e {$filtroProd} {$filtroNc}
               AND referencia_tipo = 'nota_credito' AND eliminado = false
               AND referencia_id IN (
                   SELECT id FROM notas_credito_cabecera
                   WHERE id_empresa = :e2 AND num_doc_modificado = :n AND eliminado = false
               )
             GROUP BY 1, 2, 3"
        );
        $params = [':e' => $idEmpresa, ':e2' => $idEmpresa, ':n' => $numDoc];
        if ($idProducto !== null) $params[':p'] = $idProducto;
        if ($excluirIdNc) $params[':x'] = $excluirIdNc;
        $st->execute($params);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Bloqueo transaccional de lo que se puede devolver de un producto de una factura: dos notas
     * de crédito simultáneas sobre la misma factura no deben leer el mismo disponible por lote
     * (cada una podría devolver el lote completo). Se libera solo al COMMIT/ROLLBACK.
     */
    public function lockDevolucionDocumento(int $idEmpresa, string $numDoc, int $idProducto): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('nc_devolucion:' || :e || ':' || :n || ':' || :p))");
        $st->execute([':e' => $idEmpresa, ':n' => $numDoc, ':p' => $idProducto]);
    }

    /**
     * Bloqueo transaccional (se libera solo al COMMIT/ROLLBACK) por producto+bodega.
     * DEBE llamarse antes de leer el stock (getStockActual/getStockCache) en cualquier
     * secuencia que luego escriba (registrarMovimiento + actualizarStock), para que dos
     * movimientos concurrentes del mismo producto/bodega no lean el mismo stock de partida
     * y uno sobreescriba silenciosamente el resultado del otro en productos_bodegas.stock_actual.
     */
    public function lockStock(int $idProducto, int $idBodega, int $idEmpresa): void
    {
        $sql = "SELECT pg_advisory_xact_lock(hashtext('stock:' || :e || ':' || :p || ':' || :b))";
        $st = $this->db->prepare($sql);
        $st->execute([':e' => $idEmpresa, ':p' => $idProducto, ':b' => $idBodega]);
    }

    /**
     * Primera salida vigente de un componente registrada junto a la salida de su producto padre:
     * misma referencia, producto, bodega y cantidad, con id >= $desdeId (procesarSalidaPorVenta
     * inserta el padre y enseguida sus componentes). Sirve para revertir una línea de un
     * documento que solo guardó el id del movimiento principal (p. ej. líneas de Taller).
     */
    public function findSalidaComponente(string $refTipo, int $refId, int $idProducto, int $idBodega, float $cantidad, int $desdeId, int $idEmpresa): ?int
    {
        $st = $this->db->prepare("SELECT id FROM inventario_kardex
                                   WHERE id_empresa = :e AND referencia_tipo = :t AND referencia_id = :r
                                     AND id_producto = :p AND id_bodega = :b AND eliminado = false
                                     AND tipo_movimiento = 'salida' AND ABS(cantidad + :c) < 0.000001 AND id >= :d
                                   ORDER BY id LIMIT 1");
        $st->execute([':e' => $idEmpresa, ':t' => $refTipo, ':r' => $refId, ':p' => $idProducto,
                      ':b' => $idBodega, ':c' => $cantidad, ':d' => $desdeId]);
        $id = $st->fetchColumn();
        return $id ? (int) $id : null;
    }

    /**
     * ¿El documento tiene algún movimiento vigente con estas referencias (cualquier producto)?
     *
     * @param string[] $tipos
     */
    public function tieneMovimientosReferencia(array $tipos, int $refId, int $idEmpresa): bool
    {
        if ($tipos === [] || $refId <= 0) return false;
        $ph = implode(',', array_fill(0, count($tipos), '?'));
        $st = $this->db->prepare("SELECT 1 FROM inventario_kardex
                                   WHERE id_empresa = ? AND referencia_id = ? AND eliminado = false
                                     AND referencia_tipo IN ({$ph}) LIMIT 1");
        $st->execute(array_merge([$idEmpresa, $refId], array_values($tipos)));
        return (bool) $st->fetchColumn();
    }

    /**
     * Neto vigente (suma de cantidades con signo, eliminado = false) que un documento movió de
     * un producto en una bodega, sumando sus referencia_tipo (el original y sus reversos).
     * Negativo = salió de bodega; positivo = entró. Es lo que de verdad hay que reversar, sin
     * depender de que la regla "¿afecta inventario?" siga igual que cuando se registró.
     *
     * @param string[] $tipos
     */
    public function getNetoMovimientos(array $tipos, int $refId, int $idProducto, int $idBodega, int $idEmpresa, ?string $lote = null): float
    {
        if ($tipos === [] || $refId <= 0) return 0.0;
        $ph = implode(',', array_fill(0, count($tipos), '?'));
        $params = array_merge([$idEmpresa, $refId, $idProducto, $idBodega], array_values($tipos));
        // $lote (opcional): solo ese lote; '' o 'sin_lote' = movimientos sin lote. null = todos.
        $whereLote = '';
        if ($lote !== null) {
            $whereLote = " AND COALESCE(NULLIF(numero_lote, 'sin_lote'), '') = ?";
            $params[] = ($lote === 'sin_lote') ? '' : $lote;
        }
        $st = $this->db->prepare("SELECT COALESCE(SUM(cantidad), 0) FROM inventario_kardex
                                   WHERE id_empresa = ? AND referencia_id = ? AND id_producto = ? AND id_bodega = ?
                                     AND eliminado = false AND referencia_tipo IN ({$ph}){$whereLote}");
        $st->execute($params);
        return (float) $st->fetchColumn();
    }

    /**
     * Guarda el saldo de la bodega. El valor que se escribe es SIEMPRE el del kardex vigente
     * (getStockActual: ambiente actual de la empresa, sin exclusiones ni filtro de lote), no el
     * que calculó el llamador: el saldo de Existencias no puede apartarse del kardex. Antes cada
     * flujo escribía su propio cálculo y algunos lo hacían mal (tope en 0 de un ajuste sobre
     * saldo negativo, saldo de un solo lote con "lotes obligatorios", salida excluida al editar
     * una factura con dos líneas del mismo producto). $nuevoStock queda solo como control: si no
     * coincide, se deja constancia en el log para ubicar al llamador.
     *
     * Llamar con el candado de stock tomado (lockStock) y después de registrar el movimiento.
     */
    public function actualizarStock(int $idProducto, int $idBodega, int $idEmpresa, float $nuevoStock, int $userId): void
    {
        $real = $this->getStockActual($idProducto, $idBodega, $idEmpresa);
        if (abs($real - $nuevoStock) > 0.01) {
            $origen = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1] ?? [];
            error_log(sprintf('[Inventario] Saldo calculado %s ≠ kardex %s (prod %d, bodega %d) en %s::%s; se guarda el del kardex.',
                $nuevoStock, $real, $idProducto, $idBodega, $origen['class'] ?? '?', $origen['function'] ?? '?'));
        }
        $nuevoStock = $real;

        $sql = "INSERT INTO productos_bodegas (id_empresa, id_producto, id_bodega, stock_actual, created_by, updated_by)
                VALUES (:e, :p, :b, :stock, :uid, :uid)
                ON CONFLICT (id_producto, id_bodega)
                DO UPDATE SET
                    stock_actual = EXCLUDED.stock_actual,
                    updated_by = EXCLUDED.updated_by,
                    updated_at = CURRENT_TIMESTAMP,
                    eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':e' => $idEmpresa, ':p' => $idProducto, ':b' => $idBodega,
            ':stock' => $nuevoStock, ':uid' => $userId
        ]);
    }

    /** Fila actual de productos_bodegas de un producto/bodega (para el "antes" de la auditoría). */
    public function getProductoBodega(int $idProducto, int $idBodega, int $idEmpresa): ?array
    {
        $sql = "SELECT * FROM productos_bodegas
                WHERE id_producto = :p AND id_bodega = :b AND id_empresa = :e AND eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([':p' => $idProducto, ':b' => $idBodega, ':e' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Actualiza el mínimo/máximo de stock de un producto en una bodega puntual (edición en línea desde reportes). */
    public function actualizarMinMax(int $idProducto, int $idBodega, int $idEmpresa, float $stockMinimo, float $stockMaximo, int $userId): void
    {
        $sql = "UPDATE productos_bodegas
                SET stock_minimo = :min, stock_maximo = :max, updated_by = :uid, updated_at = CURRENT_TIMESTAMP
                WHERE id_producto = :p AND id_bodega = :b AND id_empresa = :e AND eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':min' => $stockMinimo, ':max' => $stockMaximo,
            ':p' => $idProducto, ':b' => $idBodega, ':e' => $idEmpresa, ':uid' => $userId,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // KARDEX MOVIMIENTOS
    // ────────────────────────────────────────────────────────────────

    /**
     * Busca el lote más antiguo (por FIFO) en una bodega específica.
     * @param bool $soloConStock Si es true, solo devuelve lotes con saldo > 0.
     */
    public function getLoteMasAntiguo(int $idProducto, int $idBodega, int $idEmpresa, ?string $soloLote = null, bool $soloConStock = true): ?array
    {
        $whereLote = $soloLote !== null ? "AND k.numero_lote = :lote" : "";
        $whereStock = $soloConStock ? "WHERE stock > 0" : "";
        
        // GROUP BY solo numero_lote (no nup): el NUP es opcional (obligatorio_nup),
        // y agrupar también por él fragmentaba el saldo del lote en una fila por
        // cada serial — un lote con stock repartido entre varios NUP podía
        // aparecer sin saldo suficiente en ninguna fila individual, aunque el
        // lote completo sí tuviera stock.
        //
        // Los lotes REALES van primero y el grupo sin lote (NULL / '' / 'SIN LOTE')
        // queda al final: ese grupo arrastra como caducidad las fechas de ventas
        // anteriores (antes se grababa la fecha del día cuando la salida no traía
        // una real), así que parecía el próximo a vencer y se elegía antes que un
        // lote real con saldo. Entre lotes reales manda la caducidad, como siempre.
        // La caducidad es la principal del lote (sqlCaducidadPrincipalLote), no MAX().
        $sql = "SELECT numero_lote, fecha_caducidad, nup
                FROM (
                    SELECT k.numero_lote,
                           (k.numero_lote IS NULL OR k.numero_lote = '' OR UPPER(k.numero_lote) IN ('SIN LOTE', 'SIN_LOTE')) AS sin_lote,
                           COALESCE(MAX(cl.caducidad), MAX(k.fecha_caducidad)) as fecha_caducidad,
                           MIN(k.nup) as nup, MIN(k.id) as first_id, SUM(k.cantidad) as stock
                    FROM inventario_kardex k
                    LEFT JOIN (" . self::sqlCaducidadPrincipalLote(':e', ' AND x.id_producto = :p') . ") cl
                           ON cl.id_producto = k.id_producto AND cl.numero_lote = k.numero_lote
                    WHERE k.id_empresa = :e AND k.id_producto = :p AND k.id_bodega = :b AND k.eliminado = false
                      AND k.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :e2)
                    $whereLote
                    GROUP BY k.numero_lote
                ) t
                $whereStock
                ORDER BY sin_lote ASC, fecha_caducidad ASC NULLS LAST, first_id ASC
                LIMIT 1";

        $params = [':e' => $idEmpresa, ':e2' => $idEmpresa, ':p' => $idProducto, ':b' => $idBodega];
        if ($soloLote !== null) $params[':lote'] = $soloLote;

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function registrarMovimiento(array $data): int
    {
        // Verificar si existe la columna id_medida para compatibilidad. Una vez por proceso: la
        // consulta a information_schema costaba más que el propio INSERT y se hacía por movimiento.
        static $hasMedida = null;
        if ($hasMedida === null) {
            $colsSql = "SELECT column_name FROM information_schema.columns WHERE table_name = 'inventario_kardex' AND column_name = 'id_medida'";
            $hasMedida = (bool)$this->db->query($colsSql)->fetchColumn();
        }

        // fecha_movimiento: por defecto CURRENT_TIMESTAMP (comportamiento de siempre, sin
        // parámetro de por medio). Si el llamador pasa 'fecha_movimiento' explícitamente
        // (p. ej. una corrección retroactiva de kardex con la fecha real del documento
        // original), se usa esa fecha en su lugar — único caso donde se aparta de "ahora".
        $fechaMovExpr = !empty($data['fecha_movimiento']) ? ':fecha_mov' : 'CURRENT_TIMESTAMP';

        // tipo_ambiente DEBE guardarse con el ambiente actual de la empresa: el
        // listado del kardex filtra por él. Si se deja el DEFAULT ('1'), los
        // movimientos de una empresa en producción ('2') quedan invisibles.
        $cols = "id_empresa, id_producto, id_bodega, tipo_movimiento, referencia_tipo, referencia_id, fecha_movimiento, cantidad, costo_unitario, costo_total, stock_anterior, stock_posterior, numero_lote, fecha_caducidad, nup, observaciones, created_by, updated_by, tipo_ambiente";
        $vals = ":emp, :prod, :bod, :tipo, :ref_tipo, :ref_id, {$fechaMovExpr}, :cant, :costo_u, :costo_t, :stock_ant, :stock_post, :lote, :cad, :nup, :obs, :uid, :uid, (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :emp_amb)";

        if ($hasMedida) {
            $cols .= ", id_medida";
            $vals .= ", :id_medida";
        }

        // Ajuste que genera asiento contable (solo lo marcan los ajustes del módulo Inventario).
        // Sin la columna (SQL 20261008 pendiente) el movimiento se graba igual, sin la marca.
        $contabiliza = !empty($data['contabiliza_ajuste']) && $this->tieneColumnasAjusteContable();
        if ($contabiliza) {
            $cols .= ", contabiliza_ajuste";
            $vals .= ", true";
        }

        $sql = "INSERT INTO inventario_kardex ({$cols}) VALUES ({$vals}) RETURNING id";
        $st = $this->db->prepare($sql);

        $params = [
            ':emp'       => $data['id_empresa'],
            ':emp_amb'   => $data['id_empresa'],
            ':prod'      => $data['id_producto'],
            ':bod'       => $data['id_bodega'],
            ':tipo'      => $data['tipo_movimiento'],
            ':ref_tipo'  => $data['referencia_tipo']  ?? null,
            ':ref_id'    => $data['referencia_id']    ?? null,
            ':cant'      => $data['cantidad'],
            ':costo_u'   => $data['costo_unitario']  ?? 0,
            ':costo_t'   => $data['costo_total']     ?? 0,
            ':stock_ant' => $data['stock_anterior']  ?? 0,
            ':stock_post'=> $data['stock_posterior'] ?? 0,
            ':lote'      => $data['numero_lote']     ?? null,
            ':cad'       => $data['fecha_caducidad'] ?? null,
            ':nup'       => $data['nup']             ?? null,
            ':obs'       => $data['observaciones']   ?? null,
            ':uid'       => $data['id_usuario']
        ];

        if (!empty($data['fecha_movimiento'])) {
            $params[':fecha_mov'] = $data['fecha_movimiento'];
        }

        if ($hasMedida) {
            $params[':id_medida'] = $data['id_medida'] ?? null;
        }

        $st->execute($params);
        return (int) $st->fetchColumn();
    }

    /**
     * ¿Existen inventario_kardex.contabiliza_ajuste e id_asiento_contable?
     * (database/20261008_ajustes_inventario_asiento.sql). Una vez por proceso.
     */
    public function tieneColumnasAjusteContable(): bool
    {
        static $tiene = null;
        if ($tiene === null) {
            $st = $this->db->query(
                "SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_name = 'inventario_kardex'
                   AND column_name IN ('contabiliza_ajuste', 'id_asiento_contable')"
            );
            $tiene = (int) $st->fetchColumn() === 2;
        }
        return $tiene;
    }

    /** Enlaza (o desvincula, con null) el asiento contable de un ajuste de inventario. */
    public function updateAsientoContable(int $idKardex, int $idEmpresa, ?int $idAsiento): void
    {
        $st = $this->db->prepare(
            "UPDATE inventario_kardex SET id_asiento_contable = :a
             WHERE id = :id AND id_empresa = :e"
        );
        $st->execute([':a' => $idAsiento, ':id' => $idKardex, ':e' => $idEmpresa]);
    }

    /** Entradas ordenadas de más antigua a más nueva (FIFO) */
    public function getEntradasFIFO(int $idProducto, int $idBodega, int $idEmpresa): array
    {
        return $this->getEntradas($idProducto, $idBodega, $idEmpresa, 'ASC');
    }

    /** Entradas ordenadas de más nueva a más antigua (LIFO) */
    public function getEntradasLIFO(int $idProducto, int $idBodega, int $idEmpresa): array
    {
        return $this->getEntradas($idProducto, $idBodega, $idEmpresa, 'DESC');
    }

    private function getEntradas(int $idProducto, int $idBodega, int $idEmpresa, string $orden): array
    {
        // Entradas con stock residual > 0 (cantidad - salidas posteriores agrupadas)
        // Para simplificar: tomamos entradas directas con stock_posterior creciente
        $sql = "SELECT id, fecha_movimiento, cantidad, costo_unitario, numero_lote, fecha_caducidad, nup,
                       (cantidad - COALESCE(
                            (SELECT SUM(ABS(k2.cantidad))
                             FROM inventario_kardex k2
                             WHERE k2.id_empresa = k.id_empresa
                               AND k2.id_producto = k.id_producto
                               AND k2.id_bodega = k.id_bodega
                               AND k2.tipo_movimiento = 'salida'
                               AND k2.referencia_id IS DISTINCT FROM k.referencia_id
                               /* Simplificado: referencia a la entrada original en futuras versiones */
                               AND k2.eliminado = false
                            ), 0) 
                       ) AS stock_disponible
                FROM inventario_kardex k
                WHERE k.id_empresa = :e AND k.id_producto = :p AND k.id_bodega = :b
                  AND k.tipo_movimiento = 'entrada' AND k.eliminado = false
                ORDER BY k.fecha_movimiento {$orden}";
        $st = $this->db->prepare($sql);
        $st->execute([':e' => $idEmpresa, ':p' => $idProducto, ':b' => $idBodega]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Costo promedio ponderado actual del producto en la bodega */
    public function getCostoPromedio(int $idProducto, int $idBodega, int $idEmpresa): float
    {
        $sql = "SELECT CASE WHEN SUM(cantidad) > 0
                    THEN ROUND(SUM(costo_total)::numeric / SUM(cantidad)::numeric, 6)
                    ELSE 0 END AS costo_promedio
                FROM inventario_kardex
                WHERE id_empresa = :e AND id_producto = :p AND id_bodega = :b
                  AND tipo_movimiento = 'entrada' AND eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([':e' => $idEmpresa, ':p' => $idProducto, ':b' => $idBodega]);
        return (float) ($st->fetchColumn() ?: 0);
    }

    /**
     * Costo unitario al que salió un producto con un documento (sus salidas vigentes, p. ej. las de
     * una consignación). Lo usa quien devuelve esas unidades a bodega, para que entren al mismo
     * costo con que salieron y no bajen el costo promedio. 0 si no hay salidas con costo.
     */
    public function getCostoUnitarioSalidas(string $referenciaTipo, int $referenciaId, int $idProducto, int $idEmpresa): float
    {
        $sql = "SELECT COALESCE(SUM(costo_total), 0) / NULLIF(SUM(ABS(cantidad)), 0)
                FROM inventario_kardex
                WHERE id_empresa = :e AND referencia_tipo = :tipo AND referencia_id = :ref
                  AND id_producto = :p AND tipo_movimiento = 'salida' AND eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([':e' => $idEmpresa, ':tipo' => $referenciaTipo, ':ref' => $referenciaId, ':p' => $idProducto]);
        return round((float) ($st->fetchColumn() ?: 0), 6);
    }



    /** Unidad (id_medida) en que se lleva el stock del producto, o null. */
    public function getIdMedidaProducto(int $idProducto, int $idEmpresa): ?int
    {
        $st = $this->db->prepare("SELECT id_medida FROM productos WHERE id = :p AND id_empresa = :e");
        $st->execute([':p' => $idProducto, ':e' => $idEmpresa]);
        $v = $st->fetchColumn();
        return $v ? (int) $v : null;
    }

    /**
     * Corrige la cantidad y/o el costo de un movimiento (InventarioService::corregirCantidadMovimiento).
     * Solo cantidad, costo unitario y total, unidad, stock posterior y observación: la fecha, el
     * lote y la referencia al documento no cambian.
     */
    public function corregirCantidadMovimiento(int $id, int $idEmpresa, float $cantidad, float $costoUnitario, float $costoTotal,
                                               float $stockPosterior, ?int $idMedida, string $observaciones, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE inventario_kardex
                SET cantidad = :cant, costo_unitario = :cu, costo_total = :ct, stock_posterior = :sp, id_medida = :m,
                    observaciones = :obs, updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id = :id AND id_empresa = :e AND eliminado = false"
        );
        $st->execute([
            ':cant' => $cantidad, ':cu' => $costoUnitario, ':ct' => $costoTotal, ':sp' => $stockPosterior, ':m' => $idMedida,
            ':obs' => $observaciones, ':u' => $idUsuario, ':id' => $id, ':e' => $idEmpresa,
        ]);
        if ($st->rowCount() !== 1) {
            throw new \RuntimeException('El movimiento ya no existe o fue anulado.');
        }
    }

    public function find(int $id, int $idEmpresa): ?array
    {
        $sql = "SELECT k.*, p.nombre AS producto_nombre, p.codigo AS producto_codigo,
                       b.nombre AS bodega_nombre, u.nombre AS usuario_nombre
                FROM inventario_kardex k
                INNER JOIN productos p ON p.id = k.id_producto
                INNER JOIN bodegas   b ON b.id = k.id_bodega
                LEFT JOIN unidades_medida um ON um.id = k.id_medida
                LEFT JOIN usuarios   u ON u.id = k.created_by
                WHERE k.id = :id AND k.id_empresa = :e AND k.eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $id, ':e' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * De los ids dados, los documentos de origen que ya están eliminados (`eliminado = true`).
     * `$tabla` sale SIEMPRE de la lista fija de InventarioService::TABLA_ORIGEN, nunca del
     * usuario (es lo único que se interpola). Si la tabla no existe en esta base, ninguno.
     *
     * @param int[] $ids
     * @return int[]
     */
    public function getIdsOrigenEliminados(string $tabla, int $idEmpresa, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === [] || !preg_match('/^[a-z_]+$/', $tabla)) return [];

        $st = $this->db->prepare('SELECT to_regclass(:t) IS NOT NULL');
        $st->execute([':t' => 'public.' . $tabla]);
        if (!$st->fetchColumn()) return [];

        $ph = implode(',', array_fill(0, count($ids), '?'));
        if ($tabla === 'compras_detalle') {
            // El kardex de compras apunta a la LÍNEA: la compra está eliminada si lo está su
            // cabecera. Antes se buscaba ese id en compras_cabecera (otra compra).
            $st = $this->db->prepare("SELECT d.id FROM compras_detalle d
                                        JOIN compras_cabecera c ON c.id = d.id_compra
                                       WHERE c.id_empresa = ? AND c.eliminado = true AND d.id IN ({$ph})");
            $st->execute(array_merge([$idEmpresa], $ids));
            return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        }
        $st = $this->db->prepare("SELECT id FROM {$tabla} WHERE id_empresa = ? AND eliminado = true AND id IN ({$ph})");
        $st->execute(array_merge([$idEmpresa], $ids));
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Igual que find(), pero incluye movimientos anulados (eliminado=true) — para verlos/habilitarlos. */
    public function findIncluyendoEliminados(int $id, int $idEmpresa): ?array
    {
        $sql = "SELECT k.*, p.nombre AS producto_nombre, p.codigo AS producto_codigo,
                       b.nombre AS bodega_nombre, u.nombre AS usuario_nombre,
                       um.nombre AS nombre_medida, um.abreviatura AS abreviatura_medida,
                       ua.nombre AS anulado_por
                FROM inventario_kardex k
                INNER JOIN productos p ON p.id = k.id_producto
                INNER JOIN bodegas   b ON b.id = k.id_bodega
                LEFT JOIN unidades_medida um ON um.id = k.id_medida
                LEFT JOIN usuarios   u ON u.id = k.created_by
                LEFT JOIN usuarios   ua ON ua.id = k.deleted_by
                WHERE k.id = :id AND k.id_empresa = :e";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $id, ':e' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function getMovimientosPorReferencia(string $tipo, int $id, int $idEmpresa): array
    {
        $sql = "SELECT k.*, p.nombre AS producto_nombre, p.codigo AS producto_codigo,
                       b.nombre AS bodega_nombre, um.abreviatura AS medida_abreviatura
                FROM inventario_kardex k
                INNER JOIN productos p ON p.id = k.id_producto
                INNER JOIN bodegas   b ON b.id = k.id_bodega
                LEFT JOIN unidades_medida um ON um.id = k.id_medida
                WHERE k.referencia_tipo = :tipo AND k.referencia_id = :id 
                  AND k.id_empresa = :e AND k.eliminado = false
                ORDER BY k.id ASC";
        $st = $this->db->prepare($sql);
        $st->execute([':tipo' => $tipo, ':id' => $id, ':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * ¿Ya se usó lo que ingresó un documento? Antes de anular sus movimientos (p. ej. una
     * carga de inventario aprobada) se recorre en orden cronológico el kardex de cada
     * producto/bodega que tocó y se recalcula el saldo que habría habido SIN el documento,
     * desde el momento en que se aplicó.
     *
     * Devuelve una fila por cada grupo en conflicto, con el primer movimiento que lo provoca:
     *  - nivel 'producto' (producto+bodega), 'lote' y 'nup' (solo los lotes y series que trae
     *    el documento): si el documento ingresó stock y sin él el saldo habría quedado
     *    negativo, esas unidades ya salieron (venta, consignación, transferencia…). Si el
     *    saldo ya era negativo al aplicarse, el movimiento devuelto es el del propio documento.
     *  - nivel 'nup' de un documento que SACÓ la serie: si sin él la serie quedaría más de una
     *    vez en stock (volvió a entrar después).
     *
     * Solo cuentan los movimientos vigentes del mismo ambiente (pruebas/producción) que los
     * del documento. Llamarlo con el stock bloqueado (lockStock) si a continuación se anula.
     *
     * @return array<int, array<string, mixed>> nivel, id_producto, id_bodega, clave (lote o
     *         NUP), cantidad_doc, saldo_sin, datos del movimiento (id_movimiento,
     *         fecha_movimiento, referencia_tipo, referencia_id, observaciones) y nombres.
     */
    public function getConsumoPosteriorPorReferencia(string $referenciaTipo, int $referenciaId, int $idEmpresa): array
    {
        $sql = "WITH doc AS (
                    SELECT id_producto, id_bodega, tipo_ambiente,
                           NULLIF(TRIM(numero_lote), '') AS lote,
                           NULLIF(TRIM(nup), '')         AS nup
                    FROM inventario_kardex
                    WHERE id_empresa = :e AND referencia_tipo = :tipo AND referencia_id = :ref
                      AND eliminado = false
                ),
                grupos AS (
                    SELECT 'producto'::text AS nivel, id_producto, id_bodega, tipo_ambiente, ''::text AS clave FROM doc
                    UNION
                    SELECT 'lote', id_producto, id_bodega, tipo_ambiente, lote FROM doc WHERE lote IS NOT NULL
                    UNION
                    SELECT 'nup', id_producto, id_bodega, tipo_ambiente, nup FROM doc WHERE nup IS NOT NULL
                ),
                movs AS (
                    SELECT g.nivel, g.id_producto, g.id_bodega, g.clave,
                           k.id, k.fecha_movimiento, k.cantidad, k.referencia_tipo, k.referencia_id, k.observaciones,
                           (k.referencia_tipo = :tipo2 AND k.referencia_id = :ref2) AS es_doc
                    FROM grupos g
                    JOIN inventario_kardex k
                      ON k.id_empresa = :e2 AND k.id_producto = g.id_producto AND k.id_bodega = g.id_bodega
                     AND k.tipo_ambiente = g.tipo_ambiente AND k.eliminado = false
                     AND (g.nivel = 'producto'
                          OR (g.nivel = 'lote' AND TRIM(k.numero_lote) = g.clave)
                          OR (g.nivel = 'nup'  AND TRIM(k.nup) = g.clave))
                ),
                saldos AS (
                    SELECT m.*,
                           SUM(CASE WHEN m.es_doc THEN 0 ELSE m.cantidad END) OVER w AS saldo_sin,
                           BOOL_OR(m.es_doc) OVER w AS desde_doc,
                           SUM(CASE WHEN m.es_doc THEN m.cantidad ELSE 0 END)
                               OVER (PARTITION BY m.nivel, m.id_producto, m.id_bodega, m.clave) AS cantidad_doc
                    FROM movs m
                    WINDOW w AS (PARTITION BY m.nivel, m.id_producto, m.id_bodega, m.clave
                                 ORDER BY m.fecha_movimiento, m.id)
                )
                SELECT DISTINCT ON (s.nivel, s.id_producto, s.id_bodega, s.clave)
                       s.nivel, s.id_producto, s.id_bodega, s.clave, s.cantidad_doc,
                       ROUND(s.saldo_sin, 4) AS saldo_sin,
                       s.id AS id_movimiento, s.fecha_movimiento, s.cantidad,
                       s.referencia_tipo, s.referencia_id, s.observaciones,
                       p.codigo AS producto_codigo, p.nombre AS producto_nombre, b.nombre AS bodega_nombre
                FROM saldos s
                LEFT JOIN productos p ON p.id = s.id_producto
                LEFT JOIN bodegas   b ON b.id = s.id_bodega
                WHERE s.desde_doc
                  AND ((s.cantidad_doc > 0 AND s.saldo_sin < -0.005)
                    OR (s.nivel = 'nup' AND s.cantidad_doc < 0 AND s.saldo_sin > 1.005))
                ORDER BY s.nivel, s.id_producto, s.id_bodega, s.clave, s.fecha_movimiento, s.id";

        $st = $this->db->prepare($sql);
        $st->execute([
            ':e'     => $idEmpresa,
            ':e2'    => $idEmpresa,
            ':tipo'  => $referenciaTipo,
            ':tipo2' => $referenciaTipo,
            ':ref'   => $referenciaId,
            ':ref2'  => $referenciaId,
        ]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getKardex(int $idEmpresa, array $filtros = [], int $page = 1, int $perPage = 50): array
    {
        $params = [':e' => $idEmpresa];
        // "Ver anulados" muestra SOLO los movimientos anulados (eliminado=true), como una
        // vista separada — el listado normal sigue mostrando solo los activos por defecto.
        $condEliminado = !empty($filtros['ver_anulados']) ? 'k.eliminado = true' : 'k.eliminado = false';
        $where  = "WHERE k.id_empresa = :e AND $condEliminado AND k.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :e)";

        // Buscador con sintaxis de tokens (texto libre + filtros clave:valor).
        // Ver §9 CLAUDE.md — mismo patrón que Proveedores.
        $parsed = \App\Helpers\FiltrosBusqueda::parsear((string)($filtros['buscar'] ?? ''));
        if ($parsed['texto_libre'] !== '') {
            // Texto libre del listado de Movimientos de Inventario (único llamador que manda
            // texto): fecha, producto (nombre y código), cantidad, lote, caducidad, NUP y
            // observaciones — estas llevan el nº del documento de origen ("Salida por Factura
            // # 001-101-000000127"), así que buscar ese número trae sus movimientos.
            //
            // Qué NO entra, por decisión del usuario, y dónde se busca en su lugar:
            //   - Tipo (entrada/salida) y Origen (referencia_tipo) → modal de filtros
            //     (decisión anterior).
            //   - Bodega, medida y usuario (18-09-2026; aunque son columnas, el usuario los
            //     quiso fuera) → selectores del modal y filtros `bodega:`, `medida:`, `usuario:`.
            //   - Código auxiliar y código de barras del producto (no se ven en la tabla) →
            //     filtros `auxiliar:` y `barras:`.
            //
            // Rendimiento (18-09-2026). El kardex es la tabla más grande del sistema, y antes
            // cada búsqueda formateaba fecha, caducidad y cantidad como texto en TODOS los
            // movimientos de la empresa aunque se escribieran letras, y comparaba el producto
            // movimiento por movimiento. Ahora esas tres columnas solo se evalúan si la palabra
            // puede ser una fecha o un número, y el producto se resuelve UNA vez por palabra en
            // su propia tabla (conjunto `col` + `sql`). Encuentra lo mismo.
            $fecha  = \App\Helpers\FiltrosBusqueda::SI_FECHA;
            $numero = \App\Helpers\FiltrosBusqueda::SI_NUMERO;
            $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(
                [
                    'k.numero_lote',                                        // Lote
                    'k.nup',                                                // NUP/Serial
                    'k.observaciones',                                      // Obs.
                    // Obs. de los movimientos de una carga de inventario: también la
                    // observación general de la carga (se edita en Cargas de Inventario y no se
                    // copia al movimiento; la columna Obs. la muestra al lado). Conjunto por
                    // palabra, sin depender de la fila de afuera (ver condicionTexto()).
                    ['col' => self::OBS_CARGA_SQL,
                     'sql' => "k.referencia_tipo = 'carga_inventario' AND k.referencia_id IN (SELECT ic.id FROM inventario_cargas ic WHERE ic.id_empresa = :e AND ic.eliminado = false AND {cond})"],
                    // Producto: nombre y código (los dos se ven en la celda).
                    ['col' => "CONCAT_WS(' ', px.codigo, px.nombre)",
                     'sql' => "k.id_producto IN (SELECT px.id FROM productos px WHERE px.id_empresa = :e AND {cond})"],
                    ['sql' => "TO_CHAR(k.fecha_movimiento, 'DD-MM-YYYY HH24:MI:SS')", 'si' => $fecha], // Fecha (como se muestra)
                    // La misma fecha en formato ISO: "2026-08" encuentra el mes, igual que en
                    // Facturas, Consignaciones y Pedidos.
                    ['sql' => "TO_CHAR(k.fecha_movimiento, 'YYYY-MM-DD')", 'si' => $fecha],
                    ['sql' => "TO_CHAR(k.fecha_caducidad, 'DD-MM-YYYY')", 'si' => $fecha],            // Caducidad
                    ['sql' => 'ROUND(ABS(k.cantidad), 2)', 'si' => $numero],                           // Cant.
                ],
                $parsed['texto_libre'],
                $params,
                'tl'
            );
            if ($condicion !== '') {
                $where .= " AND {$condicion}";
            }
        }
        \App\Helpers\FiltrosBusqueda::aplicarFiltros($where, $params, $parsed['filtros'], [
            'texto' => [
                'producto' => 'p.nombre',
                'codigo'   => 'p.codigo',
                'lote'     => 'k.numero_lote',
                'nup'      => 'k.nup',
                // Como la columna Obs.: la del movimiento y, si viene de una carga de
                // inventario, también la observación general de la carga. El CASE hace que
                // la subconsulta (por PK) solo corra en los movimientos de cargas.
                'obs'      => "CONCAT_WS(' ', k.observaciones, CASE WHEN k.referencia_tipo = 'carga_inventario' THEN "
                            . "(SELECT " . str_replace('ic.', 'icf.', self::OBS_CARGA_SQL) . " FROM inventario_cargas icf "
                            . "WHERE icf.id = k.referencia_id AND icf.id_empresa = k.id_empresa AND icf.eliminado = false) END)",
                'bodega'   => 'b.nombre',
                // Salieron del texto libre el 18-09-2026: estos filtros son ahora la forma de
                // buscarlos a propósito (los JOIN um y u ya están en el conteo y en las filas).
                'medida'          => 'um.nombre',
                'usuario'         => 'u.nombre',
                'barras'          => 'p.codigo_barras',
                'codigo_barras'   => 'p.codigo_barras',
                'auxiliar'        => 'p.codigo_auxiliar',
                'codigo_auxiliar' => 'p.codigo_auxiliar',
            ],
            'exacto' => [
                'tipo'       => 'k.tipo_movimiento',
                'origen'     => 'k.referencia_tipo',
                'id_bodega'  => 'k.id_bodega',
                'id_usuario' => 'k.created_by',
                'id_medida'  => 'k.id_medida',
                // Selects nuevos del modal de filtros.
                'id_categoria' => 'p.id_categoria',
                'con_lote'     => "CASE WHEN NULLIF(TRIM(COALESCE(k.numero_lote, '')), '') IS NULL THEN 'no' ELSE 'si' END",
                'con_nup'      => "CASE WHEN NULLIF(TRIM(COALESCE(k.nup, '')), '') IS NULL THEN 'no' ELSE 'si' END",
            ],
            'fecha' => [
                'fecha'      => 'k.fecha_movimiento',
                'caducidad'  => 'k.fecha_caducidad',
                'registro'   => 'k.created_at',
            ],
            'numerico' => [
                // La columna Cant. se muestra sin signo (el signo lo da el tipo).
                'cantidad'       => 'ABS(k.cantidad)',
                'costo_unitario' => 'k.costo_unitario',
                'costo_total'    => 'ABS(k.costo_total)',
            ],
        ]);

        // Filtros explícitos (compatibilidad con exportaciones y getKardexAjax)
        if (!empty($filtros['id_producto'])) {
            $where .= ' AND k.id_producto = :prod';
            $params[':prod'] = (int)$filtros['id_producto'];
        }
        if (!empty($filtros['id_bodega'])) {
            $where .= ' AND k.id_bodega = :bod';
            $params[':bod'] = (int)$filtros['id_bodega'];
        }
        if (!empty($filtros['tipo_movimiento'])) {
            $where .= ' AND k.tipo_movimiento = :tipo';
            $params[':tipo'] = $filtros['tipo_movimiento'];
        }
        if (!empty($filtros['desde'])) {
            $where .= ' AND k.fecha_movimiento >= :desde';
            $params[':desde'] = $filtros['desde'] . ' 00:00:00';
        }
        if (!empty($filtros['hasta'])) {
            $where .= ' AND k.fecha_movimiento <= :hasta';
            $params[':hasta'] = $filtros['hasta'] . ' 23:59:59';
        }
        if (!empty($filtros['id_usuario'])) {
            $where .= ' AND k.created_by = :uid_filtro';
            $params[':uid_filtro'] = (int)$filtros['id_usuario'];
        }
        if (!empty($filtros['numero_lote'])) {
            $where .= ' AND k.numero_lote ILIKE :lote';
            $params[':lote'] = '%' . $filtros['numero_lote'] . '%';
        }
        if (!empty($filtros['nup'])) {
            $where .= ' AND k.nup ILIKE :nup';
            $params[':nup'] = '%' . $filtros['nup'] . '%';
        }
        if (!empty($filtros['referencia_tipo'])) {
            $where .= ' AND k.referencia_tipo = :ref_tipo';
            $params[':ref_tipo'] = $filtros['referencia_tipo'];
        }
        if (!empty($filtros['id_medida'])) {
            $where .= ' AND k.id_medida = :id_m';
            $params[':id_m'] = (int)$filtros['id_medida'];
        }

        // Mismos JOIN que las filas: el texto libre usa también u (usuario).
        $sqlCount = "SELECT COUNT(*), COALESCE(SUM(k.cantidad), 0) as total_cantidad
                     FROM inventario_kardex k
                     INNER JOIN productos p ON p.id = k.id_producto
                     INNER JOIN bodegas b ON b.id = k.id_bodega
                     LEFT JOIN unidades_medida um ON um.id = k.id_medida
                     LEFT JOIN usuarios u ON u.id = k.created_by
                     $where";
        $stCount  = $this->db->prepare($sqlCount);
        $stCount->execute($params);
        $resCount = $stCount->fetch(PDO::FETCH_ASSOC);
        $total = (int) ($resCount['count'] ?? 0);
        $saldo = (float) ($resCount['total_cantidad'] ?? 0);

        // Mapeo selectivo para ordenamiento
        $colMap = [
            'fecha_movimiento' => 'k.fecha_movimiento',
            'producto_nombre'  => 'p.nombre',
            'bodega_nombre'    => 'b.nombre',
            'tipo_movimiento'  => 'k.tipo_movimiento',
            'cantidad'         => 'k.cantidad',
            'numero_lote'      => 'k.numero_lote',
            'fecha_caducidad'  => 'k.fecha_caducidad',
            'nup'              => 'k.nup',
            'usuario_nombre'   => 'u.nombre',
            'observaciones'    => 'k.observaciones'
        ];
        $sort = $colMap[$filtros['sort'] ?? ''] ?? 'k.fecha_movimiento';
        $dir  = strtoupper($filtros['dir'] ?? '') === 'ASC' ? 'ASC' : 'DESC';

        $offset = ($page - 1) * $perPage;
        $sql = "SELECT k.*, p.nombre AS producto_nombre, p.codigo AS producto_codigo,
                       b.nombre AS bodega_nombre, u.nombre AS usuario_nombre,
                       um.nombre AS nombre_medida, um.abreviatura AS abreviatura_medida,
                       ic.observacion AS carga_observacion
                FROM inventario_kardex k
                INNER JOIN productos p ON p.id = k.id_producto
                INNER JOIN bodegas   b ON b.id = k.id_bodega
                LEFT JOIN unidades_medida um ON um.id = k.id_medida
                LEFT JOIN usuarios   u ON u.id = k.created_by
                LEFT JOIN inventario_cargas ic ON k.referencia_tipo = 'carga_inventario'
                     AND ic.id = k.referencia_id AND ic.id_empresa = k.id_empresa AND ic.eliminado = false
                $where
                ORDER BY $sort $dir, k.id DESC" . ($perPage > 0 ? " LIMIT $perPage OFFSET $offset" : "");
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);

        // Obs. de un movimiento de carga = la de su línea (o "Carga de inventario #N") más la
        // observación general de la carga, que es la que el usuario escribe y corrige. Así lo
        // que encuentra el buscador se ve en la columna, en pantalla y en PDF/Excel. De las
        // cargas migradas solo la referencia (igual que el listado de Cargas de Inventario).
        // `obs_movimiento` y `obs_carga` van por separado para que la celda los pinte en dos
        // renglones; `observaciones` queda con los dos juntos para PDF/Excel.
        foreach ($rows as &$r) {
            $obsCarga = \App\Helpers\ObservacionCargaInventario::paraMostrar($r['carga_observacion'] ?? null);
            $obsMov   = trim((string) ($r['observaciones'] ?? ''));
            if ($obsCarga !== '' && $obsMov !== '' && mb_stripos($obsMov, $obsCarga) !== false) {
                $obsCarga = ''; // la línea ya la repite
            }
            $r['obs_movimiento'] = $obsMov;
            $r['obs_carga']      = $obsCarga;
            if ($obsCarga !== '') {
                $r['observaciones'] = $obsMov !== '' ? $obsMov . ' · ' . $obsCarga : $obsCarga;
            }
            unset($r['carga_observacion']);
        }
        unset($r);

        return [
            'total' => $total,
            'rows' => $rows,
            'saldo' => $saldo
        ];
    }

    public function getStockResumen(int $idEmpresa, array $filtros = [], int $page = 1, int $perPage = 20): array
    {
        $params = [':e' => $idEmpresa];
        $where  = "WHERE p.id_empresa = :e AND p.eliminado = false AND p.inventariable = true";

        if (!empty($filtros['buscar'])) {
            $where .= " AND (p.nombre ILIKE :b OR p.codigo ILIKE :b OR b.nombre ILIKE :b)";
            $params[':b'] = '%' . $filtros['buscar'] . '%';
        }
        if (!empty($filtros['id_bodega'])) {
            $where .= " AND b.id = :id_bod";
            $params[':id_bod'] = (int) $filtros['id_bodega'];
        }

        // Conteo total para paginación
        $sqlCount = "SELECT COUNT(*)
                     FROM productos p
                     INNER JOIN productos_bodegas pb ON pb.id_producto = p.id AND pb.id_empresa = p.id_empresa AND pb.eliminado = false
                     INNER JOIN bodegas b ON b.id = pb.id_bodega AND b.eliminado = false
                     $where";
        $stCount = $this->db->prepare($sqlCount);
        $stCount->execute($params);
        $total = (int) $stCount->fetchColumn();

        // Ordenamiento
        $colMap = [
            'codigo' => 'p.codigo',
            'nombre' => 'p.nombre',
            'bodega' => 'b.nombre',
            'stock'  => 'pb.stock_actual',
            'minimo' => 'pb.stock_minimo'
        ];
        $sort = $colMap[$filtros['sort'] ?? ''] ?? 'p.nombre';
        $dir  = strtoupper($filtros['dir'] ?? '') === 'DESC' ? 'DESC' : 'ASC';

        $offset = ($page - 1) * $perPage;
        $sql = "SELECT p.id, p.codigo, p.nombre, p.tipo_produccion, p.inventariable,
                       b.id AS id_bodega, b.nombre AS bodega_nombre,
                       COALESCE(pb.stock_actual, 0) AS stock_actual,
                       COALESCE(pb.stock_minimo, 0) AS stock_minimo,
                       COALESCE(pb.stock_maximo, 0) AS stock_maximo
                FROM productos p
                INNER JOIN productos_bodegas pb ON pb.id_producto = p.id AND pb.id_empresa = p.id_empresa AND pb.eliminado = false
                INNER JOIN bodegas b ON b.id = pb.id_bodega AND b.eliminado = false
                $where
                ORDER BY $sort $dir, b.nombre, p.id DESC" . ($perPage > 0 ? " LIMIT $perPage OFFSET $offset" : "");

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return [
            'total' => $total,
            'rows'  => $st->fetchAll(PDO::FETCH_ASSOC)
        ];
    }

    public function getResumenEstadistico(int $idEmpresa): array
    {
        $sql = "SELECT 
                    COUNT(*) FILTER (WHERE pb.stock_actual <= 0)::int as quiebre,
                    COUNT(*) FILTER (WHERE pb.stock_actual > 0 AND pb.stock_actual <= pb.stock_minimo)::int as alerta,
                    COALESCE(SUM(pb.stock_actual * (
                        SELECT COALESCE(k.costo_unitario, 0)
                        FROM inventario_kardex k
                        WHERE k.id_producto = p.id AND k.id_empresa = :e AND k.eliminado = false
                        ORDER BY k.fecha_movimiento DESC, k.id DESC
                        LIMIT 1
                    )), 0)::float as valor_total
                FROM productos p
                INNER JOIN productos_bodegas pb ON pb.id_producto = p.id AND pb.id_empresa = :e AND pb.eliminado = false
                WHERE p.id_empresa = :e AND p.eliminado = false AND p.inventariable = true";
        
        $st = $this->db->prepare($sql);
        $st->execute([':e' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: ['quiebre' => 0, 'alerta' => 0, 'valor_total' => 0];
    }

    /**
     * Obtiene los lotes con stock disponible para un producto en una bodega específica.
     */
    public function getLotesDisponibles(int $idProducto, int $idBodega, int $idEmpresa, ?int $excludeRefId = null, ?string $excludeRefTipo = null): array
    {
        $whereExcluir = "";
        $params = [':e' => $idEmpresa, ':p' => $idProducto, ':b' => $idBodega];

        if ($excludeRefId !== null && $excludeRefTipo !== null) {
            $whereExcluir = " AND NOT (k.referencia_id = :erid AND k.referencia_tipo = :ertipo)";
            $params[':erid'] = $excludeRefId;
            $params[':ertipo'] = $excludeRefTipo;
        }

        // Caducidad = la principal del lote (sqlCaducidadPrincipalLote), no MAX(): con MAX
        // se ofrecía —y se grababa en el documento— la variante más tardía del lote.
        $sql = "SELECT COALESCE(k.numero_lote, 'sin_lote') as numero_lote,
                       COALESCE(MAX(cl.caducidad), MAX(k.fecha_caducidad)) as fecha_caducidad,
                       ROUND(SUM(k.cantidad), 2) as stock_lote
                FROM inventario_kardex k
                LEFT JOIN (" . self::sqlCaducidadPrincipalLote(':e', ' AND x.id_producto = :p') . ") cl
                       ON cl.id_producto = k.id_producto AND cl.numero_lote = k.numero_lote
                WHERE k.id_empresa = :e AND k.id_producto = :p AND k.id_bodega = :b AND k.eliminado = false
                  AND k.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :e)
                  $whereExcluir
                GROUP BY COALESCE(k.numero_lote, 'sin_lote')
                HAVING ROUND(SUM(k.cantidad), 2) > 0
                ORDER BY 2 ASC NULLS LAST, 1 ASC";
        
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * getLotesDisponibles() + getStockActual() para VARIOS pares producto/bodega en
     * una sola consulta. Al abrir una factura en borrador de cientos de líneas se
     * pedían por separado (una petición HTTP por línea, dos consultas cada una);
     * con la base remota eso eran segundos de pura latencia.
     *
     * Mismo resultado que las dos funciones originales:
     *   - data: lotes con stock > 0, ordenados por caducidad (nulos al final) y lote.
     *   - stock_total: suma de TODOS los movimientos del par (incluye lotes en cero
     *     o negativos), como getStockActual() sin filtro de lote.
     *
     * @param array<int, array{0:int,1:int}> $pares [[id_producto, id_bodega], …]
     * @return array<string, array{data: array, stock_total: float}> clave "idProducto_idBodega";
     *         todo par pedido viene en el resultado (sin movimientos: data vacía, stock 0).
     */
    public function getLotesDisponiblesVarios(array $pares, int $idEmpresa, ?int $excludeRefId = null, ?string $excludeRefTipo = null): array
    {
        $resultado = [];
        $prods = [];
        $bods  = [];
        foreach ($pares as [$p, $b]) {
            $p = (int) $p; $b = (int) $b;
            if ($p <= 0 || $b <= 0 || isset($resultado["{$p}_{$b}"])) continue;
            $resultado["{$p}_{$b}"] = ['data' => [], 'stock_total' => 0.0];
            $prods[] = $p;
            $bods[]  = $b;
        }
        if (!$resultado) return [];

        $whereExcluir = "";
        $params = [
            ':e'     => $idEmpresa,
            ':prods' => '{' . implode(',', $prods) . '}',
            ':bods'  => '{' . implode(',', $bods) . '}',
        ];
        if ($excludeRefId !== null && $excludeRefTipo !== null) {
            $whereExcluir = " AND NOT (k.referencia_id = :erid AND k.referencia_tipo = :ertipo)";
            $params[':erid']   = $excludeRefId;
            $params[':ertipo'] = $excludeRefTipo;
        }

        $sql = "WITH pares AS (
                    SELECT x.p, x.b FROM unnest(CAST(:prods AS int[]), CAST(:bods AS int[])) AS x(p, b)
                ),
                cad_lote AS MATERIALIZED (" . self::sqlCaducidadPrincipalLote(':e', ' AND x.id_producto = ANY(CAST(:prods AS int[]))') . "),
                g AS (
                    SELECT k.id_producto, k.id_bodega,
                           COALESCE(k.numero_lote, 'sin_lote') AS numero_lote,
                           -- La principal del lote, no MAX(): ver sqlCaducidadPrincipalLote().
                           COALESCE(MAX(cl.caducidad), MAX(k.fecha_caducidad)) AS fecha_caducidad,
                           SUM(k.cantidad) AS suma
                    FROM inventario_kardex k
                    JOIN pares ON k.id_producto = pares.p AND k.id_bodega = pares.b
                    LEFT JOIN cad_lote cl ON cl.id_producto = k.id_producto AND cl.numero_lote = k.numero_lote
                    WHERE k.id_empresa = :e AND k.eliminado = false
                      AND k.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :e)
                      $whereExcluir
                    GROUP BY k.id_producto, k.id_bodega, COALESCE(k.numero_lote, 'sin_lote')
                )
                SELECT id_producto, id_bodega, numero_lote, fecha_caducidad,
                       ROUND(suma, 2) AS stock_lote,
                       ROUND(SUM(suma) OVER (PARTITION BY id_producto, id_bodega), 2) AS stock_total
                FROM g
                ORDER BY id_producto, id_bodega, fecha_caducidad ASC NULLS LAST, numero_lote ASC";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $k = (int) $row['id_producto'] . '_' . (int) $row['id_bodega'];
            if (!isset($resultado[$k])) continue;
            $resultado[$k]['stock_total'] = (float) $row['stock_total'];
            if ((float) $row['stock_lote'] > 0) {   // = HAVING ROUND(SUM(cantidad), 2) > 0
                $resultado[$k]['data'][] = [
                    'numero_lote'     => $row['numero_lote'],
                    'fecha_caducidad' => $row['fecha_caducidad'],
                    'stock_lote'      => $row['stock_lote'],
                ];
            }
        }
        return $resultado;
    }

    // insertarAjuste es un alias de registrarMovimiento para compatibilidad
    public function insertarAjuste(array $data): int
    {
        return $this->registrarMovimiento($data);
    }

    /**
     * Tipos de referencia (origen del movimiento) presentes en el kardex de la
     * empresa. Alimenta el <select> "Origen" de Inventario y del Reporte de
     * Inventarios, así que se ejecuta en CADA carga de esas páginas.
     *
     * Un "SELECT DISTINCT ... WHERE id_empresa = :e" recorre TODOS los
     * movimientos de la empresa para devolver ~10 valores: con 600.000 filas
     * eso medía ~140 ms y crece con el histórico. Aquí se usa el patrón
     * "loose index scan" (recursiva que salta al siguiente valor distinto
     * usando idx_kardex_referencia): hace tantos saltos como valores distintos
     * existen, no como filas hay. Medido en ~0,8 ms con esas mismas 600.000
     * filas. Requiere idx_kardex_referencia (id_empresa, referencia_tipo, …)
     * WHERE eliminado = false — ver database/indices_reporte_consignaciones.sql.
     *
     * SIN ese índice el salto no tiene atajo: cada paso relee todos los
     * movimientos de la empresa, y con ~10 tipos queda muy por encima del
     * DISTINCT. Por eso, si el índice no existe (SQL aún no aplicado en esa
     * base), se usa el DISTINCT de una sola pasada. Mismo resultado.
     */
    /**
     * Categorías de producto que tienen algún movimiento de inventario en la empresa
     * (select "Categoría" del modal de filtros de Movimientos de Inventario). Recorre
     * categorías → productos → EXISTS en el kardex (idx_kardex_empresa_producto), sin
     * leer el kardex completo.
     */
    public function getCategoriasConMovimientos(int $idEmpresa): array
    {
        $st = $this->db->prepare("SELECT c.id, c.nombre
                                    FROM categorias c
                                   WHERE c.id_empresa = :e AND c.eliminado = false
                                     AND EXISTS (SELECT 1 FROM productos p
                                                  WHERE p.id_categoria = c.id AND p.id_empresa = :e
                                                    AND EXISTS (SELECT 1 FROM inventario_kardex k
                                                                 WHERE k.id_empresa = :e AND k.id_producto = p.id
                                                                   AND k.eliminado = false))
                                   ORDER BY c.nombre ASC");
        $st->execute([':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getTiposReferencia(int $idEmpresa): array
    {
        if (!$this->indiceExiste('idx_kardex_referencia')) {
            $st = $this->db->prepare("SELECT DISTINCT referencia_tipo
                                        FROM inventario_kardex
                                       WHERE id_empresa = :e AND eliminado = false
                                         AND referencia_tipo IS NOT NULL
                                       ORDER BY referencia_tipo ASC");
            $st->execute([':e' => $idEmpresa]);
            return $st->fetchAll(PDO::FETCH_COLUMN);
        }

        $sql = "WITH RECURSIVE tipos AS (
                    (SELECT referencia_tipo
                       FROM inventario_kardex
                      WHERE id_empresa = :e AND eliminado = false
                        AND referencia_tipo IS NOT NULL
                      ORDER BY referencia_tipo
                      LIMIT 1)
                    UNION ALL
                    SELECT (SELECT k.referencia_tipo
                              FROM inventario_kardex k
                             WHERE k.id_empresa = :e AND k.eliminado = false
                               AND k.referencia_tipo > t.referencia_tipo
                             ORDER BY k.referencia_tipo
                             LIMIT 1)
                      FROM tipos t
                     WHERE t.referencia_tipo IS NOT NULL
                )
                SELECT referencia_tipo
                  FROM tipos
                 WHERE referencia_tipo IS NOT NULL
                 ORDER BY referencia_tipo ASC";
        $st = $this->db->prepare($sql);
        $st->execute([':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Usuarios que tienen al menos un movimiento de kardex en la empresa.
     * Alimenta el <select> "Usuario" de Inventario y del Reporte de
     * Inventarios (se ejecuta en cada carga de esas páginas).
     *
     * Misma historia que getTiposReferencia(): el DISTINCT sobre el JOIN
     * recorría el kardex completo (~157 ms con 600.000 filas) para devolver
     * un puñado de usuarios. Se resuelve primero la lista de created_by
     * distintos con un loose index scan (~1 ms) y recién ahí se cruza contra
     * usuarios. Requiere idx_kardex_empresa_usuario — ver
     * database/20260916_reporte_inventarios_indices_ajuste.sql.
     *
     * Sin ese índice cada salto relee toda la empresa (medido: 2,4 s con 300.000
     * movimientos y 6 usuarios, contra 0,4 s de una sola pasada), así que en una
     * base donde el SQL todavía no se aplicó se usa la pasada única.
     */
    public function getUsuariosConMovimientos(int $idEmpresa): array
    {
        if (!$this->indiceExiste('idx_kardex_empresa_usuario')) {
            $st = $this->db->prepare("SELECT u.id, u.nombre
                                        FROM usuarios u
                                       WHERE u.id IN (SELECT created_by FROM inventario_kardex
                                                       WHERE id_empresa = :e AND eliminado = false)
                                       ORDER BY u.nombre ASC");
            $st->execute([':e' => $idEmpresa]);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        }

        $sql = "WITH RECURSIVE autores AS (
                    (SELECT created_by
                       FROM inventario_kardex
                      WHERE id_empresa = :e AND eliminado = false
                        AND created_by IS NOT NULL
                      ORDER BY created_by
                      LIMIT 1)
                    UNION ALL
                    SELECT (SELECT k.created_by
                              FROM inventario_kardex k
                             WHERE k.id_empresa = :e AND k.eliminado = false
                               AND k.created_by > a.created_by
                             ORDER BY k.created_by
                             LIMIT 1)
                      FROM autores a
                     WHERE a.created_by IS NOT NULL
                )
                SELECT u.id, u.nombre
                  FROM autores a
                  JOIN usuarios u ON u.id = a.created_by
                 WHERE a.created_by IS NOT NULL
                 ORDER BY u.nombre ASC";
        $st = $this->db->prepare($sql);
        $st->execute([':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
