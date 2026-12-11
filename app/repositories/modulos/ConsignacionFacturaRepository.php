<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

/**
 * Repositorio del documento "Facturación de Consignaciones en Ventas".
 *
 * Documento con estructura de factura (fecha, serie, secuencial, cliente a
 * facturar, vendedor) cuyas líneas provienen de una o varias consignaciones
 * ENTREGADAS. Al "Generar factura" se crea la Factura de Venta relacionada.
 *
 * Estados del documento: borrador | facturada | anulada.
 * Saldo facturable por línea de consignación:
 *   saldo = cantidad_consignada − retornado − facturado (solo docs 'facturada').
 */
class ConsignacionFacturaRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('consignaciones_facturas');
    }

    /**
     * Series REALMENTE usadas en documentos de facturación de consignaciones
     * guardados, para el filtro "Serie" del buscador — a diferencia de $puntos
     * (solo sirve para elegir la serie de un documento NUEVO), esto incluye
     * series de cualquier establecimiento y aunque el punto ya no tenga
     * secuencial configurado.
     */
    public function getSeriesDistintas(int $idEmpresa): array
    {
        $sql = "SELECT DISTINCT establecimiento, punto_emision
                FROM consignaciones_facturas
                WHERE id_empresa = :id_empresa AND eliminado = false AND establecimiento IS NOT NULL AND establecimiento != ''
                ORDER BY establecimiento, punto_emision";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll();
    }

    /** Vendedores usados en documentos de facturación de consignaciones: filtro del modal de filtros. */
    public function getVendedoresUsados(int $idEmpresa): array
    {
        $sql = "SELECT DISTINCT v.id, v.nombre
                FROM consignaciones_facturas cf
                JOIN vendedores v ON v.id = cf.id_vendedor
                WHERE cf.id_empresa = :id_empresa AND cf.eliminado = false
                ORDER BY v.nombre";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Usuarios que registraron documentos de facturación de consignaciones: filtro del modal. */
    public function getUsuariosUsados(int $idEmpresa): array
    {
        $sql = "SELECT DISTINCT u.id, u.nombre
                FROM consignaciones_facturas cf
                JOIN usuarios u ON u.id = cf.created_by
                WHERE cf.id_empresa = :id_empresa AND cf.eliminado = false
                ORDER BY u.nombre";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Búsqueda libre DENTRO de los documentos (pestaña "Detalles" del modal de filtros):
     * cada línea facturada (producto, lote, NUP, bodega, consignación de origen) y cada
     * dato de información adicional que coincide con el texto, con el documento al que
     * pertenece. Mismo alcance que el listado: empresa, no eliminados y registros propios
     * (created_by) cuando $idUsuario viene informado. No busca en el estado.
     */
    public function buscarEnDetalles(int $idEmpresa, string $q, ?int $idUsuario = null, int $limit = 50): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $params = [':id_empresa' => $idEmpresa];
        $whereBase = "cf.id_empresa = :id_empresa AND cf.eliminado = false";
        if ($idUsuario !== null) {
            $whereBase .= " AND cf.created_by = :id_usuario";
            $params[':id_usuario'] = $idUsuario;
        }

        // Rendimiento (17-09-2026): las líneas se filtran por empresa, y producto y bodega se
        // buscan en su catálogo como conjunto; el nº de la consignación de origen, montos,
        // cantidades y fechas solo si la palabra tiene dígitos.
        $digitos = \App\Helpers\FiltrosBusqueda::SI_DIGITOS;
        $fecha   = \App\Helpers\FiltrosBusqueda::SI_FECHA;
        $numero  = \App\Helpers\FiltrosBusqueda::SI_NUMERO;
        $condProd = \App\Helpers\FiltrosBusqueda::condicionTexto(
            ['d.lote', 'd.nup',
             ['col' => "CONCAT_WS(' ', px.codigo, px.nombre, px.codigo_barras)",
              'sql' => "d.id_producto IN (SELECT px.id FROM productos px WHERE px.id_empresa = :id_empresa AND {cond})"],
             ['col' => 'bx.nombre',
              'sql' => "d.id_bodega IN (SELECT bx.id FROM bodegas bx WHERE bx.id_empresa = :id_empresa AND {cond})"],
             ['sql' => "CONCAT(cv.serie, '-', cv.secuencial)", 'si' => $digitos],
             ['sql' => "TO_CHAR(d.fecha_caducidad, 'DD-MM-YYYY')", 'si' => $fecha],
             ['sql' => 'd.cantidad', 'si' => $numero],
             ['sql' => 'd.precio_unitario', 'si' => $numero],
             ['sql' => 'd.total', 'si' => $numero]],
            $q, $params, 'pr'
        );
        $condInfo = \App\Helpers\FiltrosBusqueda::condicionTexto(
            // Sin las claves del JSON; replace() en vez de regexp_replace(): la mitad de costo por fila.
            ["replace(replace(COALESCE(b.info_adicional, ''), '\"nombre\":', ''), '\"valor\":', '')"],
            $q, $params, 'ia'
        );
        if ($condProd === '' || $condInfo === '') {
            return [];
        }

        $limit = max(1, min(200, $limit));
        $sql = "WITH base AS (
                    SELECT cf.id, cf.serie, cf.secuencial, cf.fecha_emision, cf.estado, cf.id_factura,
                           cf.numero_factura, cf.info_adicional, c.nombre AS cliente_nombre
                    FROM consignaciones_facturas cf
                    LEFT JOIN clientes c ON c.id = cf.id_cliente
                    WHERE $whereBase
                )
                SELECT * FROM (
                    SELECT 'PRODUCTO' AS origen, p.codigo AS tipo, p.nombre AS descripcion,
                           NULLIF(CONCAT_WS(' / ', NULLIF(d.lote, ''), NULLIF(d.nup, ''), TO_CHAR(d.fecha_caducidad, 'DD-MM-YYYY')), '') AS extra,
                           CONCAT(cv.serie, '-', cv.secuencial) AS consignacion,
                           d.cantidad, d.total AS monto, NULL AS info_adicional,
                           b.id, b.serie, b.secuencial, b.fecha_emision, b.estado, b.id_factura, b.numero_factura, b.cliente_nombre
                    FROM consignaciones_facturas_detalles d
                    JOIN base b ON b.id = d.id_consignacion_factura
                    LEFT JOIN productos p ON p.id = d.id_producto
                    LEFT JOIN consignaciones_ventas cv ON cv.id = d.id_consignacion
                    WHERE d.id_empresa = :id_empresa AND d.eliminado = false AND $condProd
                    UNION ALL
                    SELECT 'INFO' AS origen, NULL AS tipo, NULL AS descripcion, NULL AS extra, NULL AS consignacion,
                           NULL::numeric AS cantidad, NULL::numeric AS monto, b.info_adicional,
                           b.id, b.serie, b.secuencial, b.fecha_emision, b.estado, b.id_factura, b.numero_factura, b.cliente_nombre
                    FROM base b
                    WHERE $condInfo
                ) x
                ORDER BY x.fecha_emision DESC, x.id DESC, x.origen DESC
                LIMIT $limit";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ─── SALDO FACTURABLE ─────────────────────────────────────────────────────

    /**
     * Líneas de una consignación ENTREGADA con saldo facturable ( > 0 ), con los
     * datos "tal cual" de la consignación de origen.
     */
    public function getLineasFacturables(int $idEmpresa, int $idConsignacion): array
    {
        $sql = "
            SELECT * FROM (
                SELECT
                    cvd.id                AS id_consignacion_detalle,
                    cvd.id_consignacion   AS id_consignacion,
                    cvd.id_producto,
                    cvd.cantidad          AS cantidad_consignada,
                    cvd.precio_unitario,
                    cvd.subtotal,
                    cvd.id_impuesto,
                    cvd.porcentaje_impuesto,
                    cvd.valor_impuesto,
                    cvd.total,
                    cvd.id_bodega,
                    cvd.lote,
                    cvd.nup,
                    cvd.fecha_caducidad,
                    cv.serie,
                    cv.secuencial,
                    cv.fecha_emision,
                    cv.id_cliente,
                    p.nombre  AS producto_nombre,
                    p.codigo  AS producto_codigo,
                    p.inventariable,
                    p.tipo_produccion,
                    b.nombre  AS bodega_nombre,
                    COALESCE(( " . $this->sqlRetornado('cvd.id') . " ), 0) AS cantidad_retornada,
                    COALESCE(( " . $this->sqlFacturado('cvd.id') . " ), 0) AS cantidad_facturada,
                    COALESCE(( " . $this->sqlCambiado('cvd.id') . " ), 0) AS cantidad_cambiada
                FROM consignaciones_ventas_detalles cvd
                INNER JOIN consignaciones_ventas cv ON cv.id = cvd.id_consignacion
                INNER JOIN productos p ON p.id = cvd.id_producto
                LEFT JOIN bodegas b ON b.id = cvd.id_bodega
                WHERE cv.id = :idc
                  AND cv.id_empresa = :e
                  AND cv.eliminado = false
                  AND cv.estado = 'Entregada'
                  AND cvd.eliminado = false
            ) t
            WHERE (t.cantidad_consignada - t.cantidad_retornada - t.cantidad_facturada - t.cantidad_cambiada) > 0
            ORDER BY t.id_consignacion_detalle ASC
        ";
        $st = $this->db->prepare($sql);
        $st->execute([':idc' => $idConsignacion, ':e' => $idEmpresa]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);

        // saldo = consignado − retornado − facturado − entregado a cambio
        foreach ($rows as &$r) {
            $r['saldo_facturable'] = (float) $r['cantidad_consignada']
                - (float) $r['cantidad_retornada']
                - (float) $r['cantidad_facturada']
                - (float) $r['cantidad_cambiada'];
        }
        unset($r);

        return $rows;
    }

    /** Saldo facturable de UNA línea de consignación (validación en el Service). */
    public function getSaldoFacturableLinea(int $idConsignacionDetalle, int $idEmpresa, ?int $excluirDoc = null): float
    {
        $sqlCant = "SELECT cvd.cantidad
                    FROM consignaciones_ventas_detalles cvd
                    INNER JOIN consignaciones_ventas cv ON cv.id = cvd.id_consignacion
                    WHERE cvd.id = :id AND cvd.id_empresa = :e
                      AND cvd.eliminado = false AND cv.eliminado = false";
        $stCant = $this->db->prepare($sqlCant);
        $stCant->execute([':id' => $idConsignacionDetalle, ':e' => $idEmpresa]);
        $cantidad = $stCant->fetchColumn();
        if ($cantidad === false) {
            return 0.0;
        }

        $stRet = $this->db->prepare("SELECT COALESCE((" . $this->sqlRetornado(':id') . "), 0)");
        $stRet->execute([':id' => $idConsignacionDetalle]);
        $retornado = (float) $stRet->fetchColumn();

        $excSql = '';
        $params = [':id' => $idConsignacionDetalle];
        if ($excluirDoc !== null) {
            $excSql = ' AND cf.id <> :exc';
            $params[':exc'] = $excluirDoc;
        }
        $stFac = $this->db->prepare("SELECT COALESCE((" . $this->sqlFacturado(':id', $excSql) . "), 0)");
        $stFac->execute($params);
        $facturado = (float) $stFac->fetchColumn();

        $stCam = $this->db->prepare("SELECT COALESCE((" . $this->sqlCambiado(':id') . "), 0)");
        $stCam->execute([':id' => $idConsignacionDetalle]);
        $cambiado = (float) $stCam->fetchColumn();

        return (float) $cantidad - $retornado - $facturado - $cambiado;
    }

    /** Cantidad facturada (docs 'facturada') por línea de consignación. */
    public function getFacturadoPorConsignacion(int $idConsignacion, int $idEmpresa): array
    {
        $sql = "
            SELECT cfd.id_consignacion_detalle AS idd, COALESCE(SUM(cfd.cantidad), 0) AS cant
            FROM consignaciones_facturas_detalles cfd
            INNER JOIN consignaciones_facturas cf ON cf.id = cfd.id_consignacion_factura
            WHERE cfd.id_consignacion = :idc AND cfd.id_empresa = :e
              AND (cfd.eliminado = false OR cfd.eliminado IS NULL)
              AND cf.eliminado = false AND cf.estado = 'facturada'
            GROUP BY cfd.id_consignacion_detalle
        ";
        $st = $this->db->prepare($sql);
        $st->execute([':idc' => $idConsignacion, ':e' => $idEmpresa]);
        $map = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $map[(int) $r['idd']] = (float) $r['cant'];
        }
        return $map;
    }

    /** Subconsulta de cantidad retornada activa de una línea de consignación. */
    private function sqlRetornado(string $idExpr): string
    {
        return "SELECT SUM(rcd.cantidad)
                FROM retornos_cv_detalles rcd
                INNER JOIN retornos_cv rc ON rc.id = rcd.id_retorno
                WHERE rcd.id_consignacion_detalle = $idExpr
                  AND rcd.eliminado = false
                  AND rc.eliminado = false
                  AND rc.estado = 'Emitida'";
    }

    /** Subconsulta de cantidad facturada (docs 'facturada') de una línea de consignación. */
    private function sqlFacturado(string $idExpr, string $excSql = ''): string
    {
        return "SELECT SUM(cfd.cantidad)
                FROM consignaciones_facturas_detalles cfd
                INNER JOIN consignaciones_facturas cf ON cf.id = cfd.id_consignacion_factura
                WHERE cfd.id_consignacion_detalle = $idExpr
                  AND cfd.eliminado = false
                  AND cf.eliminado = false AND cf.estado = 'facturada'
                  $excSql";
    }

    /**
     * Subconsulta de cantidad ENTREGADA A CAMBIO desde una línea de consignación (Cambios de
     * productos Emitida): esa unidad ya es del cliente, no se puede facturar ni retornar.
     * Vive en CambioProductoCvRepository para que los cuatro módulos que calculan el saldo
     * (Retornos, Facturación CV, kardex de la consignación y Reporte de inventarios) usen
     * exactamente la misma definición.
     */
    private function sqlCambiado(string $idExpr): string
    {
        return CambioProductoCvRepository::sqlEntregadoEnCambios($idExpr);
    }

    // ─── LISTADO ──────────────────────────────────────────────────────────────

    public function getListado(int $idEmpresa, string $buscar, int $page, int $perPage, string $ordenCol, string $ordenDir, ?int $idUsuarioFiltro): array
    {
        $where  = "WHERE cf.id_empresa = :e AND cf.eliminado = false";
        $params = [':e' => $idEmpresa];

        if ($idUsuarioFiltro !== null) {
            $where .= " AND cf.created_by = :uid";
            $params[':uid'] = $idUsuarioFiltro;
        }

        $parsed = \App\Helpers\FiltrosBusqueda::parsear($buscar);
        if ($parsed['texto_libre'] !== '') {
            // Texto libre (buscador FiltrosModal de la vista): SOLO las columnas del listado —
            // nº del documento, nº de la factura, observaciones, fecha y cliente.
            //
            // Qué NO entra, por decisión del usuario, y dónde se busca en su lugar:
            //   - Estado → modal de filtros (decisión anterior).
            //   - Identificación del cliente, vendedor, usuario que registró, total e
            //     información adicional → sus filtros del modal (17-09-2026).
            //   - Productos, lote, NUP y el nº de las consignaciones de origen → pestaña
            //     "Detalles" del modal de filtros (buscarEnDetalles()), que SÍ dice qué línea
            //     coincidió; desde el listado el documento aparecía sin que se viera el motivo.
            //
            // Rendimiento (17-09-2026): el cliente se busca como CONJUNTO por palabra
            // (FiltrosBusqueda::condicionTexto, `col` + `sql`) en vez de recorrer su tabla, y la
            // fecha solo si la palabra puede serlo.
            $fecha   = \App\Helpers\FiltrosBusqueda::SI_FECHA;
            $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(
                [
                    "CONCAT(cf.serie, '-', cf.secuencial)",               // Secuencial (serie-secuencial)
                    \App\Helpers\SecuencialFormato::sqlNumeroCompleto('cf.establecimiento', 'cf.punto_emision', 'cf.secuencial'), // el mismo nº en formato canónico
                    'cf.numero_factura',                                  // Factura
                    'cf.observaciones',                                   // Observaciones
                    ['sql' => "TO_CHAR(cf.fecha_emision, 'DD-MM-YYYY')", 'si' => $fecha], // Fecha (como se muestra)
                    ['sql' => 'cf.fecha_emision', 'si' => $fecha],
                    // Cliente: SOLO el nombre, que es la columna del listado.
                    ['col' => 'cx.nombre',
                     'sql' => "cf.id_cliente IN (SELECT cx.id FROM clientes cx WHERE cx.id_empresa = :e AND {cond})"],
                ],
                $parsed['texto_libre'],
                $params,
                'tl'
            );
            if ($condicion !== '') {
                $where .= " AND {$condicion}";
            }
        }
        // Claves del modal de filtros (FiltrosModal en la vista). Las claves viejas se
        // conservan: viajan en los enlaces de PDF/Excel.
        \App\Helpers\FiltrosBusqueda::aplicarFiltros($where, $params, $parsed['filtros'], [
            'texto'  => [
                'cliente'       => 'c.nombre',
                'ruc'           => 'c.identificacion',
                'factura'       => 'cf.numero_factura',
                'observaciones' => 'cf.observaciones',
                'numero'        => "CONCAT(cf.serie, '-', cf.secuencial)",
            ],
            'exacto' => [
                'estado'      => 'cf.estado',
                'serie'       => "CONCAT(cf.establecimiento,'-',cf.punto_emision)",
                'id_vendedor' => 'cf.id_vendedor',
                'id_usuario'  => 'cf.created_by',
                // asiento:si / asiento:no (asiento de reingreso a costo)
                'asiento'     => "CASE WHEN cf.id_asiento_reingreso IS NULL THEN 'no' ELSE 'si' END",
            ],
            'fecha'  => [
                'fecha' => 'cf.fecha_emision',
            ],
            'numerico' => [
                'total'      => 'cf.total',
                'subtotal'   => 'cf.subtotal',
                'impuesto'   => 'cf.impuesto',
                'secuencial' => 'cf.secuencial::numeric',
            ],
            'existe' => [
                // Nº de la consignación de origen de alguna línea
                'consignacion' => ['tipo' => 'texto', 'col' => "CONCAT(cvx.serie, '-', cvx.secuencial)",
                                   'sql'  => 'EXISTS (SELECT 1 FROM consignaciones_facturas_detalles dx
                                                       JOIN consignaciones_ventas cvx ON cvx.id = dx.id_consignacion
                                                      WHERE dx.id_consignacion_factura = cf.id AND dx.eliminado = false AND {cond})'],
            ],
        ]);

        $colMap = [
            'fecha'         => 'cf.fecha_emision',
            'secuencial'    => 'cf.secuencial',
            'cliente'       => 'c.nombre',
            'factura'       => 'cf.numero_factura',
            'observaciones' => 'cf.observaciones',
            'estado'        => 'cf.estado',
        ];
        $sort = $colMap[$ordenCol] ?? 'cf.fecha_emision';
        $dir  = strtoupper($ordenDir) === 'ASC' ? 'ASC' : 'DESC';

        // Conteo + página en UNA consulta (App\Helpers\ListadoPaginado): el WHERE con texto
        // libre se evaluaba dos veces (COUNT y SELECT). La factura de venta solo se une a las
        // filas de la página.
        $joins = "LEFT JOIN clientes c ON c.id = cf.id_cliente
                LEFT JOIN vendedores v ON v.id = cf.id_vendedor";

        return \App\Helpers\ListadoPaginado::consultar(
            function (string $sql, array $p): array {
                $st = $this->db->prepare($sql);
                $st->execute($p);
                return $st->fetchAll(PDO::FETCH_ASSOC);
            },
            [
                'tabla'       => 'consignaciones_facturas',
                'alias'       => 'cf',
                'joinsFiltro' => $joins . "
                LEFT JOIN usuarios u ON u.id = cf.created_by",
                'joinsFinal'  => $joins . "
                LEFT JOIN ventas_cabecera vc ON vc.id = cf.id_factura",
                'where'       => $where,
                'orderBy'     => "ORDER BY $sort $dir, cf.id DESC",
                'perPage'     => $perPage,
                'offset'      => $perPage > 0 ? ($page - 1) * $perPage : 0,
                'conBusqueda' => trim($buscar) !== '',
                'select'      => "cf.*, c.nombre AS cliente_nombre, c.identificacion AS cliente_identificacion,
                       v.nombre AS vendedor_nombre,
                       vc.estado AS estado_factura, vc.eliminado AS factura_eliminada",
            ],
            $params
        );
    }

    /** Consignaciones ENTREGADAS con saldo facturable ( > 0 ), buscador del modal. */
    public function buscarConsignacionesFacturables(int $idEmpresa, string $q): array
    {
        $sql = "
            SELECT cv.id AS id_consignacion, cv.serie, cv.secuencial, cv.fecha_emision,
                   cv.id_cliente, c.nombre AS cliente_nombre, c.identificacion AS cliente_identificacion
            FROM consignaciones_ventas cv
            INNER JOIN clientes c ON c.id = cv.id_cliente
            WHERE cv.id_empresa = :e AND cv.eliminado = false
              AND cv.estado = 'Entregada'
              AND (
                    c.nombre ILIKE :q OR c.identificacion ILIKE :q
                    OR cv.secuencial ILIKE :q
                    OR (cv.serie || '-' || cv.secuencial) ILIKE :q
              )
              AND EXISTS (
                    SELECT 1
                    FROM consignaciones_ventas_detalles cvd
                    WHERE cvd.id_consignacion = cv.id AND cvd.eliminado = false
                      AND (cvd.cantidad
                           - COALESCE(( " . $this->sqlRetornado('cvd.id') . " ), 0)
                           - COALESCE(( " . $this->sqlFacturado('cvd.id') . " ), 0)
                           - COALESCE(( " . $this->sqlCambiado('cvd.id') . " ), 0)) > 0
              )
            ORDER BY cv.fecha_emision DESC, cv.id DESC
            LIMIT 15
        ";
        $st = $this->db->prepare($sql);
        $st->execute([':e' => $idEmpresa, ':q' => '%' . $q . '%']);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ─── CRUD del documento ───────────────────────────────────────────────────

    /**
     * ¿Ya hay un documento ACTIVO con este número en esta serie (punto + ambiente)?
     *
     * Compara el secuencial SIN los ceros de relleno: '1' y '000000001' son el mismo número
     * para el generador —que trabaja con `CAST(secuencial AS BIGINT)`— pero no para una
     * comparación de texto plano. Se cruza por `id_punto_emision`, la misma clave que usa
     * `SecuencialRepository` para saber qué números están ocupados.
     */
    public function existeSecuencial(int $idEmpresa, int $idPuntoEmision, string $secuencial, string $tipoAmbiente, ?int $excluirId = null): bool
    {
        $sql = "SELECT 1
                  FROM consignaciones_facturas
                 WHERE id_empresa = :e
                   AND id_punto_emision = :punto
                   AND COALESCE(tipo_ambiente, '1') = :amb
                   AND eliminado = false
                   AND regexp_replace(TRIM(secuencial), '^0+', '') = regexp_replace(TRIM(:sec), '^0+', '')";
        $params = [':e' => $idEmpresa, ':punto' => $idPuntoEmision, ':amb' => $tipoAmbiente, ':sec' => $secuencial];

        if ($excluirId !== null) {
            $sql .= " AND id <> :excluir";
            $params[':excluir'] = $excluirId;
        }

        $st = $this->db->prepare($sql . " LIMIT 1");
        $st->execute($params);
        return (bool) $st->fetchColumn();
    }

    public function create(array $data): int
    {
        $fields = array_keys($data);
        $placeholders = array_map(fn($f) => ":$f", $fields);
        $sql = "INSERT INTO consignaciones_facturas (" . implode(', ', $fields) . ")
                VALUES (" . implode(', ', $placeholders) . ") RETURNING id";
        $st = $this->db->prepare($sql);
        foreach ($data as $k => $v) {
            $st->bindValue(":$k", $v);
        }
        $st->execute();
        return (int) $st->fetchColumn();
    }

    public function insertDetalle(array $d): int
    {
        $sql = "INSERT INTO consignaciones_facturas_detalles (
                    id_consignacion_factura, id_empresa, id_consignacion, id_consignacion_detalle,
                    id_producto, cantidad, precio_unitario, descuento, id_impuesto, porcentaje_impuesto, valor_impuesto,
                    subtotal, total, id_bodega, lote, nup, fecha_caducidad, eliminado
                ) VALUES (
                    :cf, :e, :idc, :idcd, :prod, :cant, :pu, :desc, :idi, :pi, :vi,
                    :sub, :tot, :idb, :lote, :nup, :fc, false
                ) RETURNING id";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':cf'   => $d['id_consignacion_factura'],
            ':e'    => $d['id_empresa'],
            ':idc'  => $d['id_consignacion'],
            ':idcd' => $d['id_consignacion_detalle'],
            ':prod' => $d['id_producto'],
            ':cant' => $d['cantidad'],
            ':pu'   => $d['precio_unitario'] ?? 0,
            ':desc' => $d['descuento'] ?? 0,
            ':idi'  => $d['id_impuesto'] ?? null,
            ':pi'   => $d['porcentaje_impuesto'] ?? 0,
            ':vi'   => $d['valor_impuesto'] ?? 0,
            ':sub'  => $d['subtotal'] ?? 0,
            ':tot'  => $d['total'] ?? 0,
            ':idb'  => $d['id_bodega'] ?? null,
            ':lote' => (isset($d['lote']) && $d['lote'] !== '') ? $d['lote'] : null,
            ':nup'  => (isset($d['nup']) && $d['nup'] !== '') ? $d['nup'] : null,
            ':fc'   => (isset($d['fecha_caducidad']) && $d['fecha_caducidad'] !== '') ? $d['fecha_caducidad'] : null,
        ]);
        return (int) $st->fetchColumn();
    }

    /**
     * Línea de un registro generado por un Cambio de productos: igual que insertDetalle() más
     * id_cambio_detalle (la línea de entrega del cambio). Solo se llama con la migración
     * 20260916_facturacion_cv_registro_cambio.sql aplicada.
     */
    public function insertDetalleRegistroCambio(array $d): int
    {
        $sql = "INSERT INTO consignaciones_facturas_detalles (
                    id_consignacion_factura, id_empresa, id_consignacion, id_consignacion_detalle,
                    id_producto, cantidad, precio_unitario, descuento, id_impuesto, porcentaje_impuesto, valor_impuesto,
                    subtotal, total, id_bodega, lote, nup, fecha_caducidad, id_cambio_detalle, eliminado
                ) VALUES (
                    :cf, :e, :idc, :idcd, :prod, :cant, :pu, 0, :idi, :pi, :vi,
                    :sub, :tot, :idb, :lote, :nup, :fc, :icd, false
                ) RETURNING id";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':cf'   => $d['id_consignacion_factura'],
            ':e'    => $d['id_empresa'],
            ':idc'  => $d['id_consignacion'],
            ':idcd' => $d['id_consignacion_detalle'],
            ':prod' => $d['id_producto'],
            ':cant' => $d['cantidad'],
            ':pu'   => $d['precio_unitario'] ?? 0,
            ':idi'  => $d['id_impuesto'] ?? null,
            ':pi'   => $d['porcentaje_impuesto'] ?? 0,
            ':vi'   => $d['valor_impuesto'] ?? 0,
            ':sub'  => $d['subtotal'] ?? 0,
            ':tot'  => $d['total'] ?? 0,
            ':idb'  => $d['id_bodega'] ?? null,
            ':lote' => (isset($d['lote']) && $d['lote'] !== '') ? $d['lote'] : null,
            ':nup'  => (isset($d['nup']) && $d['nup'] !== '') ? $d['nup'] : null,
            ':fc'   => (isset($d['fecha_caducidad']) && $d['fecha_caducidad'] !== '') ? $d['fecha_caducidad'] : null,
            ':icd'  => $d['id_cambio_detalle'],
        ]);
        return (int) $st->fetchColumn();
    }

    /** Registros vigentes ('facturada') que generó un Cambio de productos. */
    public function getRegistrosVigentesDeCambio(int $idCambio, int $idEmpresa): array
    {
        if (!CambioProductoCvRepository::registroFacturacionDisponible()) {
            return [];
        }
        $sql = "SELECT id, serie, secuencial, id_factura, numero_factura, estado
                FROM consignaciones_facturas
                WHERE id_cambio_producto = :c AND id_empresa = :e AND eliminado = false AND estado = 'facturada'
                ORDER BY id";
        $st = $this->db->prepare($sql);
        $st->execute([':c' => $idCambio, ':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(int $id, int $idEmpresa): ?array
    {
        $sql = "SELECT cf.*, c.nombre AS cliente_nombre, c.identificacion AS cliente_identificacion,
                       c.direccion AS cliente_direccion, c.email AS cliente_email,
                       v.nombre AS vendedor_nombre,
                       vc.estado AS estado_factura, vc.eliminado AS factura_eliminada, vc.importe_total
                FROM consignaciones_facturas cf
                LEFT JOIN clientes c ON c.id = cf.id_cliente
                LEFT JOIN vendedores v ON v.id = cf.id_vendedor
                LEFT JOIN ventas_cabecera vc ON vc.id = cf.id_factura
                WHERE cf.id = :id AND cf.id_empresa = :e AND cf.eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $id, ':e' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function getDetalles(int $idDoc, int $idEmpresa): array
    {
        // saldo_facturable = cantidad de la línea de consignación − retornado − facturado
        // (docs 'facturada') − entregado a cambio. Para editar un borrador es el máximo por línea.
        $saldoExpr = "(
            (SELECT cvd2.cantidad FROM consignaciones_ventas_detalles cvd2 WHERE cvd2.id = cfd.id_consignacion_detalle)
            - COALESCE(( " . $this->sqlRetornado('cfd.id_consignacion_detalle') . " ), 0)
            - COALESCE(( " . $this->sqlFacturado('cfd.id_consignacion_detalle') . " ), 0)
            - COALESCE(( " . $this->sqlCambiado('cfd.id_consignacion_detalle') . " ), 0)
        )";
        // Cantidad en la unidad de su línea de consignación (CAJA X100…): la factura generada la
        // lleva y el reingreso la convierte a la del producto (p.id_medida).
        $conUnidad = $this->columnaExiste('consignaciones_ventas_detalles', 'id_unidad_medida');
        $unidad = $conUnidad ? "cvdu.id_unidad_medida, um.nombre AS unidad_nombre" : "NULL::integer AS id_unidad_medida, NULL AS unidad_nombre";
        $joinUnidad = $conUnidad
            ? "LEFT JOIN consignaciones_ventas_detalles cvdu ON cvdu.id = cfd.id_consignacion_detalle
                LEFT JOIN unidades_medida um ON um.id = cvdu.id_unidad_medida"
            : "";
        $sql = "SELECT cfd.*, p.nombre AS producto_nombre, p.codigo AS producto_codigo,
                       p.inventariable, p.tipo_produccion, p.id_medida, {$unidad},
                       b.nombre AS bodega_nombre,
                       cv.serie AS consignacion_serie, cv.secuencial AS consignacion_secuencial,
                       ti.codigo AS tarifa_codigo_sri, ti.porcentaje_iva AS tarifa_porcentaje,
                       $saldoExpr AS saldo_facturable
                FROM consignaciones_facturas_detalles cfd
                INNER JOIN productos p ON p.id = cfd.id_producto
                LEFT JOIN tarifa_iva ti ON ti.id = cfd.id_impuesto
                LEFT JOIN bodegas b ON b.id = cfd.id_bodega
                LEFT JOIN consignaciones_ventas cv ON cv.id = cfd.id_consignacion
                {$joinUnidad}
                WHERE cfd.id_consignacion_factura = :id AND cfd.id_empresa = :e
                  AND (cfd.eliminado = false OR cfd.eliminado IS NULL)
                ORDER BY cfd.id ASC";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $idDoc, ':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ─── Ítems adicionales (no vienen de una consignación) ────────────────────
    // Tabla aparte (database/2026-12-11_facturacion_cv_items_adicionales.sql) para que no
    // entren en el saldo facturable, retornos, cambios ni reportes de consignaciones.

    /** ¿Ya se aplicó la migración de ítems adicionales? Sin ella el módulo funciona como antes. */
    public function itemsExtraDisponible(): bool
    {
        return $this->tablaExiste('consignaciones_facturas_items_extra');
    }

    public function getItemsExtra(int $idDoc, int $idEmpresa): array
    {
        if (!$this->itemsExtraDisponible()) {
            return [];
        }
        $sql = "SELECT x.*, p.nombre AS producto_nombre, p.codigo AS producto_codigo,
                       p.inventariable, p.tipo_produccion,
                       b.nombre AS bodega_nombre,
                       ti.codigo AS tarifa_codigo_sri, ti.porcentaje_iva AS tarifa_porcentaje
                FROM consignaciones_facturas_items_extra x
                INNER JOIN productos p ON p.id = x.id_producto
                LEFT JOIN tarifa_iva ti ON ti.id = x.id_impuesto
                LEFT JOIN bodegas b ON b.id = x.id_bodega
                WHERE x.id_consignacion_factura = :id AND x.id_empresa = :e AND x.eliminado = false
                ORDER BY x.id ASC";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $idDoc, ':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function insertItemExtra(array $d): int
    {
        $sql = "INSERT INTO consignaciones_facturas_items_extra (
                    id_consignacion_factura, id_empresa, id_producto, id_bodega, cantidad, precio_unitario,
                    descuento, id_impuesto, porcentaje_impuesto, valor_impuesto, subtotal, total,
                    lote, fecha_caducidad, nup, created_by, updated_by, eliminado
                ) VALUES (
                    :cf, :e, :prod, :idb, :cant, :pu, :desc, :idi, :pi, :vi, :sub, :tot,
                    :lote, :fc, :nup, :u, :u2, false
                ) RETURNING id";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':cf'   => $d['id_consignacion_factura'],
            ':e'    => $d['id_empresa'],
            ':prod' => $d['id_producto'],
            ':idb'  => !empty($d['id_bodega']) ? (int) $d['id_bodega'] : null,
            ':cant' => $d['cantidad'],
            ':pu'   => $d['precio_unitario'] ?? 0,
            ':desc' => $d['descuento'] ?? 0,
            ':idi'  => $d['id_impuesto'] ?? null,
            ':pi'   => $d['porcentaje_impuesto'] ?? 0,
            ':vi'   => $d['valor_impuesto'] ?? 0,
            ':sub'  => $d['subtotal'] ?? 0,
            ':tot'  => $d['total'] ?? 0,
            ':lote' => (isset($d['lote']) && $d['lote'] !== '') ? $d['lote'] : null,
            ':fc'   => (isset($d['fecha_caducidad']) && $d['fecha_caducidad'] !== '') ? $d['fecha_caducidad'] : null,
            ':nup'  => (isset($d['nup']) && $d['nup'] !== '') ? $d['nup'] : null,
            ':u'    => $d['id_usuario'] ?? null,
            ':u2'   => $d['id_usuario'] ?? null,
        ]);
        return (int) $st->fetchColumn();
    }

    /** Eliminación lógica de los ítems adicionales de un documento (se reescriben al actualizar). */
    public function deleteItemsExtra(int $idDoc, int $idEmpresa, int $idUsuario): void
    {
        if (!$this->itemsExtraDisponible()) {
            return;
        }
        $st = $this->db->prepare("UPDATE consignaciones_facturas_items_extra
                                  SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :u
                                  WHERE id_consignacion_factura = :id AND id_empresa = :e AND eliminado = false");
        $st->execute([':u' => $idUsuario, ':id' => $idDoc, ':e' => $idEmpresa]);
    }

    /** IVA y total de un ítem adicional (recalculados al generar la factura). */
    public function updateImpuestoItemExtra(int $idItem, int $idEmpresa, float $valorImpuesto, float $total, int $idUsuario): void
    {
        $st = $this->db->prepare("UPDATE consignaciones_facturas_items_extra
                                  SET valor_impuesto = :vi, total = :t, updated_at = CURRENT_TIMESTAMP, updated_by = :u
                                  WHERE id = :id AND id_empresa = :e AND eliminado = false");
        $st->execute([':vi' => $valorImpuesto, ':t' => $total, ':u' => $idUsuario, ':id' => $idItem, ':e' => $idEmpresa]);
    }

    /** Producto del catálogo para un ítem adicional (activo y de la empresa). */
    public function getProductoParaItem(int $idProducto, int $idEmpresa): ?array
    {
        $st = $this->db->prepare("SELECT p.id, p.nombre, p.codigo, p.inventariable, p.tipo_produccion, p.tarifa_iva, p.precio_base
                                  FROM productos p
                                  WHERE p.id = :id AND p.id_empresa = :e AND p.eliminado = false
                                  LIMIT 1");
        $st->execute([':id' => $idProducto, ':e' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Precios que el usuario puede elegir sin editar el precio: el precio base del producto y
     * los de su lista de precios vigentes. Para «¿Se puede editar el precio en la factura?» = No.
     *
     * @return float[]
     */
    public function getPreciosPermitidos(int $idProducto, int $idEmpresa): array
    {
        $st = $this->db->prepare("SELECT p.precio_base AS precio FROM productos p
                                   WHERE p.id = :p AND p.id_empresa = :e AND p.eliminado = false
                                  UNION ALL
                                  SELECT pp.precio FROM productos_precios pp
                                   WHERE pp.id_producto = :p2 AND pp.id_empresa = :e2 AND pp.eliminado = false");
        $st->execute([':p' => $idProducto, ':e' => $idEmpresa, ':p2' => $idProducto, ':e2' => $idEmpresa]);
        return array_map('floatval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Tipo de identificación del cliente (07 = consumidor final) y su marca de consumidor final. */
    public function getTipoIdentificacionCliente(int $idCliente, int $idEmpresa): array
    {
        return (new FacturaVentaRepository())->getTipoIdCliente($idCliente, $idEmpresa) ?: [];
    }

    /** ¿La bodega es de la empresa y está vigente? */
    public function bodegaDeEmpresa(int $idBodega, int $idEmpresa): bool
    {
        $st = $this->db->prepare("SELECT 1 FROM bodegas WHERE id = :id AND id_empresa = :e AND eliminado = false LIMIT 1");
        $st->execute([':id' => $idBodega, ':e' => $idEmpresa]);
        return (bool) $st->fetchColumn();
    }

    public function update(int $id, int $idEmpresa, array $data): void
    {
        $fields = [];
        foreach ($data as $k => $v) {
            $fields[] = "$k = :$k";
        }
        $sql = "UPDATE consignaciones_facturas SET " . implode(', ', $fields) . " WHERE id = :id_ AND id_empresa = :e_";
        $st = $this->db->prepare($sql);
        foreach ($data as $k => $v) {
            $st->bindValue(":$k", $v);
        }
        $st->bindValue(':id_', $id);
        $st->bindValue(':e_', $idEmpresa);
        $st->execute();
    }

    /** IVA y total de una línea (recalculados con la configuración de facturación al generar la factura). */
    public function updateImpuestoDetalle(int $idDetalle, int $idEmpresa, float $valorImpuesto, float $total): void
    {
        $st = $this->db->prepare("UPDATE consignaciones_facturas_detalles SET valor_impuesto = :vi, total = :t
                                  WHERE id = :id AND id_empresa = :e AND eliminado = false");
        $st->execute([':vi' => $valorImpuesto, ':t' => $total, ':id' => $idDetalle, ':e' => $idEmpresa]);
    }

    public function deleteDetalles(int $idDoc, int $idEmpresa): void
    {
        $sql = "UPDATE consignaciones_facturas_detalles SET eliminado = true
                WHERE id_consignacion_factura = :id AND id_empresa = :e AND eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $idDoc, ':e' => $idEmpresa]);
    }

    public function eliminar(int $id, int $idEmpresa, int $idUsuario): void
    {
        $sql = "UPDATE consignaciones_facturas
                SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :u
                WHERE id = :id AND id_empresa = :e AND eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $id, ':e' => $idEmpresa, ':u' => $idUsuario]);

        $this->deleteDetalles($id, $idEmpresa);
    }

    public function updateEstado(int $id, int $idEmpresa, string $estado, int $idUsuario): void
    {
        $sql = "UPDATE consignaciones_facturas
                SET estado = :est, updated_by = :u, updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :e";
        $st = $this->db->prepare($sql);
        $st->execute([':est' => $estado, ':u' => $idUsuario, ':id' => $id, ':e' => $idEmpresa]);
    }

    /** Enlaza la factura creada y marca el documento como 'facturada'. */
    public function linkFactura(int $id, int $idEmpresa, int $idFactura, string $numeroFactura, int $idUsuario): void
    {
        $sql = "UPDATE consignaciones_facturas
                SET id_factura = :f, numero_factura = :n, estado = 'facturada',
                    updated_by = :u, updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :e";
        $st = $this->db->prepare($sql);
        $st->execute([':f' => $idFactura, ':n' => $numeroFactura, ':u' => $idUsuario, ':id' => $id, ':e' => $idEmpresa]);
    }

    public function updateAsientoReingreso(int $id, int $idEmpresa, ?int $idAsiento): void
    {
        $sql = "UPDATE consignaciones_facturas SET id_asiento_reingreso = :a, updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :e";
        $st = $this->db->prepare($sql);
        $st->bindValue(':a', $idAsiento, $idAsiento === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $st->bindValue(':id', $id, PDO::PARAM_INT);
        $st->bindValue(':e', $idEmpresa, PDO::PARAM_INT);
        $st->execute();
    }

    // ─── Reversión (al anular/eliminar la factura de origen) ──────────────────

    /**
     * Documento 'facturada' que GENERÓ la factura $idFactura (para la reversión automática y para
     * anularla desde este módulo). Excluye los registros creados por Cambios de productos: apuntan
     * a esa misma factura, pero no la generaron ni tienen reingreso que revertir.
     */
    public function getDocPorFactura(int $idFactura, int $idEmpresa): ?array
    {
        $sql = "SELECT * FROM consignaciones_facturas
                WHERE id_factura = :f AND id_empresa = :e AND eliminado = false AND estado = 'facturada'"
             . CambioProductoCvRepository::sqlNoEsRegistroDeCambio('consignaciones_facturas') . "
                ORDER BY id
                LIMIT 1";
        $st = $this->db->prepare($sql);
        $st->execute([':f' => $idFactura, ':e' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Documentos de facturación que incluyen una consignación (historial read-only del modal de consignación). */
    public function getFacturasDeConsignacion(int $idConsignacion, int $idEmpresa): array
    {
        $sql = "SELECT DISTINCT cf.id, cf.serie, cf.secuencial, cf.fecha_emision, cf.numero_factura,
                       cf.total, cf.estado, cf.id_factura, vc.eliminado AS factura_eliminada, vc.estado AS estado_factura
                FROM consignaciones_facturas cf
                INNER JOIN consignaciones_facturas_detalles cfd ON cfd.id_consignacion_factura = cf.id
                LEFT JOIN ventas_cabecera vc ON vc.id = cf.id_factura
                WHERE cfd.id_consignacion = :idc AND cf.id_empresa = :e AND cf.eliminado = false
                  AND cf.estado = 'facturada'
                  AND (cfd.eliminado = false OR cfd.eliminado IS NULL)
                ORDER BY cf.id DESC";
        $st = $this->db->prepare($sql);
        $st->execute([':idc' => $idConsignacion, ':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ─── HELPERS ──────────────────────────────────────────────────────────────

    /** Línea de consignación de origen con datos autoritativos. */
    public function getConsignacionDetalle(int $idConsDet, int $idEmpresa): ?array
    {
        $sql = "SELECT cvd.*, cv.serie, cv.secuencial, cv.id_cliente, cv.id_vendedor,
                       cv.id_punto_emision, cv.establecimiento, cv.punto_emision, cv.estado AS consignacion_estado,
                       p.nombre AS producto_nombre, p.codigo AS producto_codigo,
                       p.inventariable, p.tipo_produccion, p.tarifa_iva
                FROM consignaciones_ventas_detalles cvd
                INNER JOIN consignaciones_ventas cv ON cv.id = cvd.id_consignacion
                INNER JOIN productos p ON p.id = cvd.id_producto
                WHERE cvd.id = :id AND cvd.id_empresa = :e
                  AND cvd.eliminado = false AND cv.eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $idConsDet, ':e' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function getEstablecimientoPorPunto(int $idPunto): ?int
    {
        $st = $this->db->prepare("SELECT id_establecimiento FROM empresa_punto_emision WHERE id = ? LIMIT 1");
        $st->execute([$idPunto]);
        $val = $st->fetchColumn();
        return ($val !== false && $val !== null) ? (int) $val : null;
    }

    /** Costo unitario al que salió la mercadería en la consignación (kardex de la salida). */
    public function getCostoUnitarioConsignacion(int $idConsignacion, int $idProducto): float
    {
        $sql = "SELECT COALESCE(SUM(costo_total), 0) / NULLIF(SUM(ABS(cantidad)), 0)
                FROM inventario_kardex
                WHERE referencia_tipo = 'CONSIGNACION_VENTA'
                  AND referencia_id   = :idc
                  AND id_producto     = :prod
                  AND tipo_movimiento = 'salida'
                  AND eliminado       = false";
        $st = $this->db->prepare($sql);
        $st->execute([':idc' => $idConsignacion, ':prod' => $idProducto]);
        return (float) ($st->fetchColumn() ?: 0);
    }

    /** Tarifa de IVA (id, porcentaje_iva, codigo SRI) configurada en el producto. */
    public function getTarifaIvaProducto(int $idProducto): ?array
    {
        $sql = "SELECT ti.id, ti.porcentaje_iva, ti.codigo
                FROM productos p
                JOIN tarifa_iva ti ON ti.id = p.tarifa_iva
                WHERE p.id = ?";
        $st = $this->db->prepare($sql);
        $st->execute([$idProducto]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Tarifa de IVA por id. */
    public function getTarifaIvaById(int $idTarifa): ?array
    {
        $st = $this->db->prepare("SELECT id, porcentaje_iva, codigo FROM tarifa_iva WHERE id = ?");
        $st->execute([$idTarifa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}
