<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\OrdenListado;
use App\repositories\BaseRepository;
use PDO;

class CotizacionPublicidadRepository extends BaseRepository
{
    /**
     * presupuesto es VARCHAR (lo llena un input numérico): se convierte a número solo
     * si lo es, para que filtro y orden comparen como número y no como texto
     * (como texto, "1500" < "200").
     */
    private const PRESUPUESTO_NUM = "(CASE WHEN q.presupuesto ~ '^ *-{0,1}[0-9]+([.][0-9]+){0,1} *$' THEN TRIM(q.presupuesto)::numeric END)";

    /**
     * Whitelist y mapa del ORDER BY (OrdenListado, CLAUDE.md §9). Clave = data-sort de la vista.
     * El Número visible es «numero-año Vversión» y el número se reinicia por cliente y año:
     * ordenar solo por q.numero mezclaba años y versiones; se ordena por la tupla completa.
     */
    public const MAPA_ORDEN = [
        'numero'          => 'ROW(EXTRACT(YEAR FROM q.fecha_emision), q.numero, q.version)',
        'fecha_emision'   => 'q.fecha_emision',
        'cliente_nombre'  => 'c.nombre',
        'contacto'        => 'q.contacto',
        'proyecto'        => 'q.proyecto',
        'observaciones'   => 'q.observaciones',
        'vendedor_nombre' => 'ven.nombre',
        'presupuesto'     => self::PRESUPUESTO_NUM,
        'comision'        => 'q.comision',
        'importe_total'   => 'q.importe_total',
        'estado'          => 'q.estado',
    ];

    public function __construct()
    {
        parent::__construct('cotizacion_publicidad_cabecera');
    }

    public function query(string $sql, array $params = []): \PDOStatement
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st;
    }

    public function getListado(
        int $idEmpresa,
        string $buscar = '',
        int $page = 1,
        int $perPage = 20,
        string $ordenCol = 'fecha_emision',
        string $ordenDir = 'DESC',
        ?int $idUsuario = null,
        array $orden = []
    ): array {
        $offset = ($page - 1) * $perPage;
        ['where' => $where, 'params' => $params, 'joins' => $joins] = $this->filtroListado($idEmpresa, $buscar, $idUsuario);

        $sqlCount = "SELECT COUNT(*) FROM cotizacion_publicidad_cabecera q $joins $where";
        $total = $this->query($sqlCount, $params)->fetchColumn();

        // Orden (una o varias columnas). Sin $orden se usa el par col/dir de siempre.
        if ($orden === []) {
            $orden = [['col' => $ordenCol, 'dir' => $ordenDir]];
        }
        $orderBy = OrdenListado::clausula($orden, self::MAPA_ORDEN, 'q.fecha_emision', 'q.id DESC');

        $sql = "SELECT q.*,
                       c.nombre         AS cliente_nombre,
                       c.identificacion AS cliente_ruc,
                       c.email          AS cliente_email,
                       ven.nombre       AS vendedor_nombre,
                       u.nombre         AS usuario_nombre
                FROM cotizacion_publicidad_cabecera q $joins
                $where
                $orderBy" .($perPage > 0 ? " LIMIT $perPage OFFSET $offset" : "");

        $rows = $this->query($sql, $params)->fetchAll();
        return ['rows' => $rows, 'total' => (int) $total];
    }

    /**
     * Vista agrupada: Cliente → Cotización (número + año) → Versiones.
     *
     * - Entran los clientes y cotizaciones que tienen al menos UNA versión que cumple el
     *   buscador/filtros (mismo filtroListado() que la lista plana); se pagina por cliente.
     * - La fila de cada cotización muestra su ÚLTIMA versión real (la de mayor versión,
     *   aunque el filtro no la alcance) y cuántas versiones tiene; el total del cliente
     *   suma solo esas últimas versiones (decisión del cliente: sumar todas duplicaría).
     * - Bajo cada cotización van las versiones que cumplen el filtro, de la más nueva a la
     *   más antigua.
     * - Orden: clientes por nombre (ASC, o DESC si el orden pedido incluye Cliente DESC);
     *   cotizaciones según el orden de la pantalla aplicado a su última versión.
     *
     * @param int $perPage Clientes por página; 0 = todos (exportación).
     * @return array{clientes: array<int, array>, total: int}
     */
    public function getListadoAgrupado(
        int $idEmpresa,
        string $buscar = '',
        int $page = 1,
        int $perPage = 25,
        ?int $idUsuario = null,
        array $orden = []
    ): array {
        ['where' => $where, 'params' => $params, 'joins' => $joins] = $this->filtroListado($idEmpresa, $buscar, $idUsuario);
        $anio = 'EXTRACT(YEAR FROM q.fecha_emision)::int';
        // Versiones que cumplen el filtro: definen qué clientes y cotizaciones se ven.
        $cte = "WITH m AS (SELECT q.id_cliente, q.numero, {$anio} AS anio FROM cotizacion_publicidad_cabecera q {$joins} {$where})";

        $total = (int) $this->query("{$cte} SELECT COUNT(DISTINCT id_cliente) FROM m", $params)->fetchColumn();
        if ($total === 0) {
            return ['clientes' => [], 'total' => 0];
        }

        // Dirección del nombre de cliente: la del criterio «cliente_nombre», si lo hay.
        $dirCliente = 'ASC';
        $ordenCot   = [];
        foreach ($orden as $c) {
            if (($c['col'] ?? '') === 'cliente_nombre') {
                $dirCliente = OrdenListado::primeraDir([$c], 'ASC');
            } else {
                $ordenCot[] = $c;
            }
        }
        if ($ordenCot === []) {
            $ordenCot = [['col' => 'numero', 'dir' => 'DESC']];
        }

        // ── 1. Página de clientes ──
        $limite  = $perPage > 0 ? ' LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (max(1, $page) - 1) * $perPage : '';
        $clientes = $this->query(
            "{$cte} SELECT c.id, c.nombre, c.identificacion
               FROM clientes c
              WHERE c.id IN (SELECT DISTINCT id_cliente FROM m)
              ORDER BY c.nombre {$dirCliente}, c.id{$limite}",
            $params
        )->fetchAll(PDO::FETCH_ASSOC);
        if ($clientes === []) {
            return ['clientes' => [], 'total' => $total];
        }

        $inCli = [];
        $paramsCli = [];
        foreach ($clientes as $i => $c) {
            $inCli[] = ":pc{$i}";
            $paramsCli[":pc{$i}"] = (int) $c['id'];
        }
        $inCli = implode(',', $inCli);

        // ── 2. Última versión de cada cotización con alguna coincidencia ──
        // El alcance de «última versión» es el del usuario (empresa, no eliminadas y
        // registros propios), no el del buscador. Placeholders propios (_b): PDO no admite
        // repetir el mismo nombre en una sentencia.
        $paramsUlt = $params + $paramsCli + [':id_empresa_b' => $idEmpresa];
        $propios   = '';
        if ($idUsuario !== null) {
            $propios = ' AND b.created_by = :id_usuario_b';
            $paramsUlt[':id_usuario_b'] = $idUsuario;
        }
        $orderCot = OrdenListado::clausula($ordenCot, self::MAPA_ORDEN, 'ROW(EXTRACT(YEAR FROM q.fecha_emision), q.numero, q.version)', 'q.id DESC');
        $ultimas = $this->query(
            "{$cte}
             SELECT q.*,
                    c.nombre         AS cliente_nombre,
                    c.identificacion AS cliente_ruc,
                    c.email          AS cliente_email,
                    ven.nombre       AS vendedor_nombre,
                    u.nombre         AS usuario_nombre
               FROM (
                    SELECT DISTINCT ON (b.id_cliente, b.numero, EXTRACT(YEAR FROM b.fecha_emision)) b.*,
                           COUNT(*) OVER (PARTITION BY b.id_cliente, b.numero, EXTRACT(YEAR FROM b.fecha_emision)) AS num_versiones
                      FROM cotizacion_publicidad_cabecera b
                     WHERE b.id_empresa = :id_empresa_b AND b.eliminado = FALSE{$propios}
                       AND b.id_cliente IN ({$inCli})
                     ORDER BY b.id_cliente, b.numero, EXTRACT(YEAR FROM b.fecha_emision), b.version DESC, b.id DESC
                    ) q
              INNER JOIN clientes c ON q.id_cliente = c.id
               LEFT JOIN vendedores ven ON q.id_vendedor = ven.id
               LEFT JOIN usuarios u ON q.id_usuario = u.id
              WHERE (q.id_cliente, q.numero, {$anio}) IN (SELECT id_cliente, numero, anio FROM m)
              {$orderCot}",
            $paramsUlt
        )->fetchAll(PDO::FETCH_ASSOC);

        // ── 3. Versiones que cumplen el filtro, de esos clientes ──
        $versiones = $this->query(
            "SELECT q.*,
                    c.nombre         AS cliente_nombre,
                    c.identificacion AS cliente_ruc,
                    c.email          AS cliente_email,
                    ven.nombre       AS vendedor_nombre,
                    u.nombre         AS usuario_nombre
               FROM cotizacion_publicidad_cabecera q {$joins}
               {$where} AND q.id_cliente IN ({$inCli})
              ORDER BY q.version DESC, q.id DESC",
            $params + $paramsCli
        )->fetchAll(PDO::FETCH_ASSOC);

        // ── Armar el árbol en el orden ya resuelto por SQL ──
        $clave = static fn(array $r): string =>
            $r['id_cliente'] . '-' . $r['numero'] . '-' . date('Y', strtotime((string) $r['fecha_emision']));
        $versPorCot = [];
        foreach ($versiones as $v) {
            $versPorCot[$clave($v)][] = $v;
        }
        $cotsPorCli = [];
        foreach ($ultimas as $u) {
            $k = $clave($u);
            $cotsPorCli[(int) $u['id_cliente']][] = [
                'clave'         => $k,
                'ultima'        => $u,
                'num_versiones' => (int) $u['num_versiones'],
                'versiones'     => $versPorCot[$k] ?? [],
            ];
        }

        $out = [];
        foreach ($clientes as $c) {
            $cots = $cotsPorCli[(int) $c['id']] ?? [];
            $out[] = [
                'id'             => (int) $c['id'],
                'nombre'         => (string) $c['nombre'],
                'identificacion' => (string) ($c['identificacion'] ?? ''),
                'cotizaciones'   => $cots,
                // Solo la última versión de cada cotización.
                'total'          => round(array_sum(array_map(fn($x) => (float) $x['ultima']['importe_total'], $cots)), 2),
            ];
        }
        return ['clientes' => $out, 'total' => $total];
    }

    /**
     * WHERE del listado (empresa, eliminado, registros propios, texto libre y filtros
     * `clave:valor`) y sus JOIN. Lo comparten la lista plana (getListado) y la vista
     * agrupada por cliente (getListadoAgrupado): las dos filtran exactamente igual.
     *
     * @return array{where:string, params:array, joins:string}
     */
    private function filtroListado(int $idEmpresa, string $buscar, ?int $idUsuario): array
    {
        $params = [':id_empresa' => $idEmpresa];

        $where = "WHERE q.id_empresa = :id_empresa AND q.eliminado = FALSE";

        if ($idUsuario !== null) {
            $where .= " AND q.created_by = :id_usuario";
            $params[':id_usuario'] = $idUsuario;
        }

        // Número tal como se ve en el listado: 001-2026 V1 (número-año de emisión V versión).
        $numeroVisible = "CONCAT(LPAD(q.numero::text, 3, '0'), '-', EXTRACT(YEAR FROM q.fecha_emision)::int, ' V', q.version)";
        // Nº de la factura de venta generada al convertir la cotización.
        $numFactura = "(SELECT CONCAT(fv.establecimiento,'-',fv.punto_emision,'-',fv.secuencial) FROM ventas_cabecera fv WHERE fv.id = q.id_factura_convertida)";
        $presupuestoNum = self::PRESUPUESTO_NUM;

        $parsed = \App\Helpers\FiltrosBusqueda::parsear($buscar);
        // Texto libre: las columnas del listado y campos que identifican la cotización
        // aunque no sean columnas. Decisión del usuario: la columna Estado NO entra en
        // el texto libre (se filtra solo desde el modal de filtros).
        if ($parsed['texto_libre'] !== '') {
            $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(
                [
                    $numeroVisible,                 // Número
                    'CAST(q.numero AS TEXT)',
                    'q.fecha_emision::text',        // Fecha
                    'c.nombre',                     // Cliente
                    'q.contacto',                   // Contacto
                    'q.proyecto',                   // Proyecto
                    'ven.nombre',                   // Ejecutivo
                    'q.presupuesto',                // Presupuesto
                    'q.comision::text',             // Comisión %
                    'q.importe_total::text',        // Total
                    'q.observaciones',              // Observaciones
                    // Fuera del listado, pero identifican la cotización:
                    'c.identificacion',
                    'u.nombre',                     // usuario
                    $numFactura,                    // factura generada
                    "(SELECT STRING_AGG(CONCAT_WS(' ', d.descripcion, cat.nombre), ' ') FROM cotizacion_publicidad_detalle d LEFT JOIN cotizacion_publicidad_categorias cat ON cat.id = d.id_categoria WHERE d.id_cotizacion = q.id)",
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
            'texto'  => [
                'cliente'       => 'c.nombre',
                'ruc'           => 'c.identificacion',
                'proyecto'      => 'q.proyecto',
                'contacto'      => 'q.contacto',
                'obs'           => 'q.observaciones',
                'observaciones' => 'q.observaciones',
                'factura'       => $numFactura,
            ],
            'exacto' => [
                'estado'      => 'q.estado',
                // Número visible exacto, p. ej. cotizacion:"001-2026 V1".
                'cotizacion'  => $numeroVisible,
                'id_vendedor' => 'q.id_vendedor',
                'id_usuario'  => 'q.id_usuario',
            ],
            'fecha'   => [
                'fecha' => 'q.fecha_emision',
            ],
            'numerico' => [
                'total'       => 'q.importe_total',
                'comision'    => 'q.comision',
                'presupuesto' => $presupuestoNum,
                'numero'      => 'q.numero',
                'version'     => 'q.version',
                'subtotal'    => 'q.total_sin_impuestos',
                'valor_comision' => 'q.total_comision',
                'iva'         => 'q.total_iva',
            ],
            'existe' => [
                // Categoría de alguna de las líneas cotizadas.
                'id_categoria' => [
                    'sql'  => 'EXISTS (SELECT 1 FROM cotizacion_publicidad_detalle dc WHERE dc.id_cotizacion = q.id AND {cond})',
                    'col'  => 'dc.id_categoria',
                    'tipo' => 'exacto',
                ],
            ],
        ]);

        $joins = "INNER JOIN clientes c ON q.id_cliente = c.id
                  LEFT JOIN vendedores ven ON q.id_vendedor = ven.id
                  LEFT JOIN usuarios u ON q.id_usuario = u.id";

        return ['where' => $where, 'params' => $params, 'joins' => $joins];
    }

    /** Ejecutivos (vendedores) con alguna cotización en la empresa (select del modal de filtros). */
    public function getVendedoresConCotizaciones(int $idEmpresa): array
    {
        $sql = "SELECT DISTINCT ven.id, ven.nombre
                FROM cotizacion_publicidad_cabecera q
                JOIN vendedores ven ON ven.id = q.id_vendedor
                WHERE q.id_empresa = :id_empresa AND q.eliminado = false
                ORDER BY ven.nombre";
        return $this->query($sql, [':id_empresa' => $idEmpresa])->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Usuarios que han registrado alguna cotización en la empresa (select del modal de filtros). */
    public function getUsuariosConCotizaciones(int $idEmpresa): array
    {
        $sql = "SELECT DISTINCT u.id, u.nombre
                FROM cotizacion_publicidad_cabecera q
                JOIN usuarios u ON u.id = q.id_usuario
                WHERE q.id_empresa = :id_empresa AND q.eliminado = false
                ORDER BY u.nombre";
        return $this->query($sql, [':id_empresa' => $idEmpresa])->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Categorías usadas en alguna línea de las cotizaciones de la empresa (select del modal de filtros). */
    public function getCategoriasUsadas(int $idEmpresa): array
    {
        $sql = "SELECT DISTINCT cat.id, cat.nombre
                FROM cotizacion_publicidad_cabecera q
                JOIN cotizacion_publicidad_detalle d ON d.id_cotizacion = q.id
                JOIN cotizacion_publicidad_categorias cat ON cat.id = d.id_categoria
                WHERE q.id_empresa = :id_empresa AND q.eliminado = false
                ORDER BY cat.nombre";
        return $this->query($sql, [':id_empresa' => $idEmpresa])->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Búsqueda libre DENTRO de las cotizaciones (pestaña "Detalles" del modal de
     * filtros): devuelve cada línea cotizada y cada costo de proveedor que coincide con
     * el texto, junto con la cotización a la que pertenece. Mismo alcance que el
     * listado (empresa, no eliminadas, registros propios por created_by).
     */
    public function buscarEnDetalles(int $idEmpresa, string $q, ?int $idUsuario = null, int $limit = 50): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $params = [':id_empresa' => $idEmpresa];
        $whereBase = "q.id_empresa = :id_empresa AND q.eliminado = false";
        if ($idUsuario !== null) {
            $whereBase .= " AND q.created_by = :id_usuario";
            $params[':id_usuario'] = $idUsuario;
        }

        $condDet = \App\Helpers\FiltrosBusqueda::condicionTexto(
            ['d.descripcion', 'cat.nombre', 'd.precio_unitario::text', 'd.ciudades::text', 'd.dias::text',
             'd.cantidad::text', 'd.precio_total_sin_impuesto::text'],
            $q, $params, 'dt'
        );
        $condCosto = \App\Helpers\FiltrosBusqueda::condicionTexto(
            ['p.razon_social', 'p.nombre_comercial', 'p.identificacion', 'co.factura_proveedor', 'co.valor_costo::text',
             'co.observacion_costo', 'd.descripcion'],
            $q, $params, 'co'
        );
        if ($condDet === '' || $condCosto === '') {
            return [];
        }

        $limit = max(1, min(200, $limit));
        $sql = "WITH base AS (
                    SELECT q.id, CONCAT(LPAD(q.numero::text, 3, '0'), '-', EXTRACT(YEAR FROM q.fecha_emision)::int, ' V', q.version) AS numero,
                           q.fecha_emision, q.estado, q.proyecto, c.nombre AS cliente
                    FROM cotizacion_publicidad_cabecera q
                    INNER JOIN clientes c ON c.id = q.id_cliente
                    WHERE $whereBase
                )
                SELECT * FROM (
                    SELECT 'LINEA' AS origen,
                           cat.nombre AS tipo,
                           d.descripcion,
                           d.cantidad,
                           d.precio_total_sin_impuesto AS monto,
                           NULL AS extra,
                           b.id AS id_cotizacion, b.numero, b.fecha_emision, b.estado, b.proyecto, b.cliente
                    FROM cotizacion_publicidad_detalle d
                    JOIN base b ON b.id = d.id_cotizacion
                    LEFT JOIN cotizacion_publicidad_categorias cat ON cat.id = d.id_categoria
                    WHERE $condDet
                    UNION ALL
                    SELECT 'COSTO' AS origen,
                           p.razon_social AS tipo,
                           d.descripcion,
                           NULL AS cantidad,
                           co.valor_costo AS monto,
                           NULLIF(CONCAT_WS(' ', co.factura_proveedor, co.observacion_costo), '') AS extra,
                           b.id AS id_cotizacion, b.numero, b.fecha_emision, b.estado, b.proyecto, b.cliente
                    FROM cotizacion_publicidad_costos co
                    JOIN cotizacion_publicidad_detalle d ON d.id = co.id_detalle
                    JOIN base b ON b.id = d.id_cotizacion
                    LEFT JOIN proveedores p ON p.id = co.id_proveedor
                    WHERE $condCosto
                ) x
                ORDER BY x.fecha_emision DESC, x.id_cotizacion DESC, x.origen
                LIMIT $limit";

        return $this->query($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPorId(int $id): ?array
    {
        $sql = "SELECT q.*,
                       c.nombre         AS cliente_nombre,
                       c.identificacion AS cliente_ruc,
                       c.direccion      AS cliente_direccion,
                       c.email          AS cliente_email,
                       c.telefono       AS cliente_telefono,
                       c.plazo          AS cliente_plazo,
                       ven.nombre       AS vendedor_nombre,
                       u.nombre         AS usuario_nombre
                FROM cotizacion_publicidad_cabecera q
                INNER JOIN clientes c ON q.id_cliente = c.id
                LEFT JOIN vendedores ven ON q.id_vendedor = ven.id
                LEFT JOIN usuarios u ON q.id_usuario = u.id
                WHERE q.id = ? AND q.eliminado = FALSE";
        $row = $this->query($sql, [$id])->fetch();
        return $row ?: null;
    }

    /**
     * Candado de la numeración (cliente + año) dentro de la transacción en curso (CLAUDE.md §8):
     * leer MAX(numero|version) → +1 → insertar va bajo este candado, o dos guardados a la vez
     * para el mismo cliente sacan el mismo número. Se libera solo al COMMIT/ROLLBACK.
     */
    public function lockNumeracion(int $idEmpresa, int $idCliente, int $anio): void
    {
        $this->query(
            "SELECT pg_advisory_xact_lock(hashtext('cotpub_numero:' || CAST(:e AS text) || ':' || CAST(:c AS text) || ':' || CAST(:a AS text)))",
            [':e' => $idEmpresa, ':c' => $idCliente, ':a' => $anio]
        );
    }

    /**
     * Candado de una cotización mientras se genera su factura: dos ventanas no pueden
     * facturarla a la vez (la regla «una sola factura activa» se revalida bajo este candado).
     */
    public function lockFacturacion(int $idCotizacion): void
    {
        $this->query(
            "SELECT pg_advisory_xact_lock(hashtext('cotpub_factura:' || CAST(:id AS text)))",
            [':id' => $idCotizacion]
        );
    }

    /**
     * Siguiente número para una cotización NUEVA (version=1): MAX(numero)+1
     * filtrado por cliente + año de la fecha de emisión.
     */
    public function siguienteNumero(int $idEmpresa, int $idCliente, int $anio): int
    {
        $sql = "SELECT COALESCE(MAX(numero), 0) + 1
                FROM cotizacion_publicidad_cabecera
                WHERE id_empresa = ? AND id_cliente = ? AND anio = ? AND eliminado = FALSE";
        return (int) $this->query($sql, [$idEmpresa, $idCliente, $anio])->fetchColumn();
    }

    /**
     * Siguiente versión para un numero ya existente (clonar cotización): MAX(version)+1.
     */
    public function siguienteVersion(int $idEmpresa, int $idCliente, int $numero, int $anio): int
    {
        $sql = "SELECT COALESCE(MAX(version), 0) + 1
                FROM cotizacion_publicidad_cabecera
                WHERE id_empresa = ? AND id_cliente = ? AND numero = ? AND anio = ? AND eliminado = FALSE";
        return (int) $this->query($sql, [$idEmpresa, $idCliente, $numero, $anio])->fetchColumn();
    }

    public function existeNumeroVersion(int $idEmpresa, int $idCliente, int $numero, int $version, int $anio, ?int $excluirId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM cotizacion_publicidad_cabecera
                WHERE id_empresa = ? AND id_cliente = ? AND numero = ? AND version = ? AND anio = ? AND eliminado = FALSE";
        $params = [$idEmpresa, $idCliente, $numero, $version, $anio];
        if ($excluirId !== null) {
            $sql .= " AND id <> ?";
            $params[] = $excluirId;
        }
        return (int) $this->query($sql, $params)->fetchColumn() > 0;
    }

    public function insertCabecera(array $data): int
    {
        $sql = "INSERT INTO cotizacion_publicidad_cabecera (
                    id_empresa, id_cliente, id_vendedor, id_usuario, contacto,
                    fecha_emision, proyecto, numero, version, presupuesto,
                    id_tarifa_iva, comision, observaciones, estado,
                    total_sin_impuestos, total_comision, total_iva, importe_total, moneda,
                    created_by, updated_by
                ) VALUES (
                    ?,?,?,?,?,  ?,?,?,?,?,  ?,?,?,?,  ?,?,?,?,?,  ?,?
                ) RETURNING id";
        return (int) $this->query($sql, [
            (int) $data['id_empresa'],
            (int) $data['id_cliente'],
            !empty($data['id_vendedor']) ? (int) $data['id_vendedor'] : null,
            (int) $data['id_usuario'],
            !empty($data['contacto']) ? $data['contacto'] : null,
            $data['fecha_emision'],
            !empty($data['proyecto']) ? $data['proyecto'] : null,
            (int) $data['numero'],
            (int) ($data['version'] ?? 1),
            (float) ($data['presupuesto'] ?? 0),
            (int) $data['id_tarifa_iva'],
            (float) ($data['comision'] ?? 0),
            !empty($data['observaciones']) ? $data['observaciones'] : null,
            $data['estado'] ?? 'borrador',
            (float) ($data['total_sin_impuestos'] ?? 0),
            (float) ($data['total_comision'] ?? 0),
            (float) ($data['total_iva'] ?? 0),
            (float) ($data['importe_total'] ?? 0),
            $data['moneda'] ?? 'DOLAR',
            (int) $data['id_usuario'],
            (int) $data['id_usuario'],
        ])->fetchColumn();
    }

    public function updateCabecera(int $id, array $data): void
    {
        $sql = "UPDATE cotizacion_publicidad_cabecera SET
                    id_cliente            = ?,
                    id_vendedor           = ?,
                    contacto              = ?,
                    fecha_emision         = ?,
                    proyecto              = ?,
                    presupuesto           = ?,
                    id_tarifa_iva         = ?,
                    comision              = ?,
                    observaciones         = ?,
                    total_sin_impuestos   = ?,
                    total_comision        = ?,
                    total_iva             = ?,
                    importe_total         = ?,
                    updated_by            = ?,
                    updated_at            = NOW()
                WHERE id = ?";
        $this->query($sql, [
            (int) $data['id_cliente'],
            !empty($data['id_vendedor']) ? (int) $data['id_vendedor'] : null,
            !empty($data['contacto']) ? $data['contacto'] : null,
            $data['fecha_emision'],
            !empty($data['proyecto']) ? $data['proyecto'] : null,
            (float) ($data['presupuesto'] ?? 0),
            (int) $data['id_tarifa_iva'],
            (float) ($data['comision'] ?? 0),
            !empty($data['observaciones']) ? $data['observaciones'] : null,
            (float) ($data['total_sin_impuestos'] ?? 0),
            (float) ($data['total_comision'] ?? 0),
            (float) ($data['total_iva'] ?? 0),
            (float) ($data['importe_total'] ?? 0),
            (int) $data['id_usuario'],
            $id,
        ]);
    }

    public function actualizarEstado(int $id, string $estado, int $idUsuario): void
    {
        $sql = "UPDATE cotizacion_publicidad_cabecera SET estado = ?, updated_by = ?, updated_at = NOW() WHERE id = ?";
        $this->query($sql, [$estado, $idUsuario, $id]);
    }

    public function marcarConvertida(int $id, int $idFactura, int $idUsuario): void
    {
        $sql = "UPDATE cotizacion_publicidad_cabecera
                SET estado = 'convertida', id_factura_convertida = ?, fecha_convertida = NOW(), updated_by = ?, updated_at = NOW()
                WHERE id = ?";
        $this->query($sql, [$idFactura, $idUsuario, $id]);
    }

    public function eliminar(int $id, int $idEmpresa, int $idUsuario): bool
    {
        $sql = "UPDATE cotizacion_publicidad_cabecera
                SET eliminado = true, deleted_at = NOW(), deleted_by = ?, updated_by = ?, updated_at = NOW()
                WHERE id = ? AND id_empresa = ? AND eliminado = false";
        $st = $this->query($sql, [$idUsuario, $idUsuario, $id, $idEmpresa]);
        return $st->rowCount() > 0;
    }

    public function getDetalles(int $idCotizacion): array
    {
        $sql = "SELECT d.*, cat.nombre AS categoria_nombre
                FROM cotizacion_publicidad_detalle d
                LEFT JOIN cotizacion_publicidad_categorias cat ON d.id_categoria = cat.id
                WHERE d.id_cotizacion = ?
                ORDER BY d.id ASC";
        return $this->query($sql, [$idCotizacion])->fetchAll();
    }

    public function insertDetalle(array $data): int
    {
        $sql = "INSERT INTO cotizacion_publicidad_detalle (
                    id_cotizacion, id_categoria, descripcion, precio_unitario,
                    ciudades, dias, cantidad, precio_total_sin_impuesto
                ) VALUES (?,?,?,?,?,?,?,?) RETURNING id";
        return (int) $this->query($sql, [
            (int) $data['id_cotizacion'],
            !empty($data['id_categoria']) ? (int) $data['id_categoria'] : null,
            $data['descripcion'],
            (float) $data['precio_unitario'],
            (int) ($data['ciudades'] ?? 1),
            (int) ($data['dias'] ?? 1),
            (float) $data['cantidad'],
            (float) $data['precio_total_sin_impuesto'],
        ])->fetchColumn();
    }

    /**
     * Actualiza una línea existente en sitio (conserva su id), para que los
     * costos ya guardados (cotizacion_publicidad_costos.id_detalle) sigan
     * siendo válidos al editar la cotización.
     */
    public function updateDetalle(int $id, array $data): void
    {
        $sql = "UPDATE cotizacion_publicidad_detalle SET
                    id_categoria              = ?,
                    descripcion               = ?,
                    precio_unitario           = ?,
                    ciudades                  = ?,
                    dias                      = ?,
                    cantidad                  = ?,
                    precio_total_sin_impuesto = ?
                WHERE id = ?";
        $this->query($sql, [
            !empty($data['id_categoria']) ? (int) $data['id_categoria'] : null,
            $data['descripcion'],
            (float) $data['precio_unitario'],
            (int) ($data['ciudades'] ?? 1),
            (int) ($data['dias'] ?? 1),
            (float) $data['cantidad'],
            (float) $data['precio_total_sin_impuesto'],
            $id,
        ]);
    }

    /**
     * Elimina líneas de detalle por id (usado cuando el usuario quita ítems al
     * editar). Debe llamarse DESPUÉS de deleteCostosDeDetalles() para esos
     * mismos ids: cotizacion_publicidad_costos.id_detalle referencia esta tabla.
     */
    public function deleteDetallesPorIds(array $ids): void
    {
        if (empty($ids)) return;
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $this->query("DELETE FROM cotizacion_publicidad_detalle WHERE id IN ($ph)", array_values($ids));
    }

    public function deleteCostosDeDetalles(array $idsDetalle): void
    {
        if (empty($idsDetalle)) return;
        $ph = implode(',', array_fill(0, count($idsDetalle), '?'));
        $this->query("DELETE FROM cotizacion_publicidad_costos WHERE id_detalle IN ($ph)", array_values($idsDetalle));
    }

    // ─── Costos por proveedor (pestaña "Costos", N filas por línea cotizada) ─

    /**
     * Costos de todas las líneas de una cotización, agrupables por id_detalle
     * en el front (una línea cotizada puede tener costos de varios proveedores).
     */
    public function getCostosPorCotizacion(int $idCotizacion): array
    {
        $sql = "SELECT co.*, p.razon_social AS proveedor_nombre
                FROM cotizacion_publicidad_costos co
                INNER JOIN cotizacion_publicidad_detalle d ON co.id_detalle = d.id
                LEFT JOIN proveedores p ON co.id_proveedor = p.id
                WHERE d.id_cotizacion = ?
                ORDER BY co.id_detalle ASC, co.id ASC";
        return $this->query($sql, [$idCotizacion])->fetchAll();
    }

    public function deleteCostosPorCotizacion(int $idCotizacion): void
    {
        $this->query(
            "DELETE FROM cotizacion_publicidad_costos
             WHERE id_detalle IN (SELECT id FROM cotizacion_publicidad_detalle WHERE id_cotizacion = ?)",
            [$idCotizacion]
        );
    }

    public function insertCosto(array $data): int
    {
        $sql = "INSERT INTO cotizacion_publicidad_costos (
                    id_detalle, id_proveedor, id_compra, factura_proveedor, valor_costo, observacion_costo
                ) VALUES (?,?,?,?,?,?) RETURNING id";
        return (int) $this->query($sql, [
            (int) $data['id_detalle'],
            !empty($data['id_proveedor']) ? (int) $data['id_proveedor'] : null,
            !empty($data['id_compra']) ? (int) $data['id_compra'] : null,
            !empty($data['factura_proveedor']) ? $data['factura_proveedor'] : null,
            (float) ($data['valor_costo'] ?? 0),
            !empty($data['observacion_costo']) ? $data['observacion_costo'] : null,
        ])->fetchColumn();
    }

    /**
     * IDs de compras (facturas de proveedor) ya vinculadas a costos de esta
     * cotización, para no dejar elegir la misma factura dos veces.
     */
    public function getIdsCompraUsados(int $idCotizacion): array
    {
        $sql = "SELECT co.id_compra
                FROM cotizacion_publicidad_costos co
                INNER JOIN cotizacion_publicidad_detalle d ON co.id_detalle = d.id
                WHERE d.id_cotizacion = ? AND co.id_compra IS NOT NULL";
        return array_map('intval', $this->query($sql, [$idCotizacion])->fetchAll(PDO::FETCH_COLUMN));
    }

    public function getTarifaIva(int $id): ?array
    {
        $sql = "SELECT id, codigo, tarifa, porcentaje_iva FROM tarifa_iva WHERE id = ?";
        $row = $this->query($sql, [$id])->fetch();
        return $row ?: null;
    }

    // ─── Catálogo de categorías del módulo ──────────────────────────────────

    public function getCategorias(int $idEmpresa): array
    {
        $sql = "SELECT id, nombre FROM cotizacion_publicidad_categorias
                WHERE id_empresa = ? AND eliminado = FALSE AND status = TRUE
                ORDER BY nombre ASC";
        return $this->query($sql, [$idEmpresa])->fetchAll();
    }

    public function insertCategoria(int $idEmpresa, string $nombre, int $idUsuario): int
    {
        $sql = "INSERT INTO cotizacion_publicidad_categorias (id_empresa, nombre, created_by, updated_by)
                VALUES (?,?,?,?) RETURNING id";
        return (int) $this->query($sql, [$idEmpresa, $nombre, $idUsuario, $idUsuario])->fetchColumn();
    }

    public function actualizarCategoria(int $id, int $idEmpresa, string $nombre, int $idUsuario): bool
    {
        $sql = "UPDATE cotizacion_publicidad_categorias
                SET nombre = ?, updated_by = ?, updated_at = NOW()
                WHERE id = ? AND id_empresa = ? AND eliminado = false";
        $st = $this->query($sql, [$nombre, $idUsuario, $id, $idEmpresa]);
        return $st->rowCount() > 0;
    }

    /**
     * True si la categoría está referenciada en al menos una línea de una
     * cotización no eliminada (bloquea el borrado para no dejar líneas huérfanas).
     */
    public function categoriaEnUso(int $idCategoria): bool
    {
        $sql = "SELECT COUNT(*) FROM cotizacion_publicidad_detalle d
                INNER JOIN cotizacion_publicidad_cabecera c ON d.id_cotizacion = c.id
                WHERE d.id_categoria = ? AND c.eliminado = false";
        return (int) $this->query($sql, [$idCategoria])->fetchColumn() > 0;
    }

    public function eliminarCategoria(int $id, int $idEmpresa, int $idUsuario): bool
    {
        $sql = "UPDATE cotizacion_publicidad_categorias
                SET eliminado = true, deleted_at = NOW(), deleted_by = ?, updated_by = ?, updated_at = NOW()
                WHERE id = ? AND id_empresa = ? AND eliminado = false";
        $st = $this->query($sql, [$idUsuario, $idUsuario, $id, $idEmpresa]);
        return $st->rowCount() > 0;
    }
}
