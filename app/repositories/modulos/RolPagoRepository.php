<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use App\Helpers\FiltrosBusqueda;
use App\Helpers\OrdenListado;
use PDO;

class RolPagoRepository extends BaseRepository
{
    /**
     * Situación de pago de la corrida (claves de CatalogoRol::PAGO). Requiere el JOIN de
     * joinPago() (alias pg). Mismo criterio por línea que estadoPago(): lo que cuenta es el
     * egreso vigente enlazado; las líneas en cero o en contra no tienen nada que pagar.
     */
    private const SQL_PAGO = "(CASE WHEN r.estado IN ('borrador', 'anulado') THEN r.estado
        WHEN COALESCE(pg.total, 0) = 0 THEN 'sin_valor'
        WHEN pg.cubiertos = pg.total THEN 'pagado'
        WHEN pg.con_pago > 0 THEN 'parcial'
        ELSE 'pendiente' END)";

    /**
     * Situación contable (claves de CatalogoRol::CONTABLE): asiento de nómina VIGENTE del rol, o
     * el migrado del mes (el diario del sistema anterior no se enlaza al rol: se reconoce por
     * período, igual que en SincronizadorAsientosService). No se usa r.id_asiento, que puede
     * apuntar a un asiento ya anulado. Quincena y semana no se contabilizan: 'na'.
     */
    private const SQL_CONTABLE = "(CASE WHEN r.estado IN ('borrador', 'anulado') THEN 'na'
        WHEN EXISTS (SELECT 1 FROM asientos_contables_cabecera ac
                      WHERE ac.id_empresa = r.id_empresa AND ac.modulo_origen = 'nomina' AND ac.id_referencia_origen = r.id
                        AND ac.eliminado = false AND ac.estado <> 'anulado') THEN 'si'
        WHEN r.tipo_rol <> 'MENSUAL' THEN 'na'
        WHEN EXISTS (SELECT 1 FROM asientos_contables_cabecera am
                      WHERE am.id_empresa = r.id_empresa AND am.modulo_origen = 'migracion' AND am.tipo_comprobante = 'nomina'
                        AND am.eliminado = false AND am.estado <> 'anulado'
                        AND am.fecha_asiento >= make_date(r.periodo_anio, r.periodo_mes, 1)
                        AND am.fecha_asiento < make_date(r.periodo_anio, r.periodo_mes, 1) + INTERVAL '1 month') THEN 'si'
        ELSE 'no' END)";

    /**
     * Columnas por las que se puede ordenar el listado: es la whitelist Y el mapa a
     * la vez — lo único que puede llegar al ORDER BY sale de aquí (ver OrdenListado).
     *
     * Las seis primeras son las columnas visibles de la tabla (`data-sort` en la
     * vista). `periodo` no es un campo: el período se muestra como "Julio 2026 #1"
     * pero se guarda en tres columnas, así que se ordena por el número que forman las
     * tres juntas (año·10000 + mes·100 + número). Así DESC deja arriba el período más
     * reciente, que es el orden por defecto del módulo.
     *
     * Las últimas no tienen encabezado propio; se conservan porque pudieron
     * quedar guardadas en `__ordenCol__` de usuarios que ya ordenaron el listado.
     */
    public const MAPA_ORDEN = [
        'tipo_rol'   => 'r.tipo_rol',
        'periodo'    => '(r.periodo_anio * 10000 + r.periodo_mes * 100 + r.numero_periodo)',
        'empleados'  => '(SELECT COUNT(*) FROM rol_detalle d WHERE d.id_rol = r.id)',
        'total_neto' => 'r.total_neto',
        'pago'       => self::SQL_PAGO,
        'contable'   => self::SQL_CONTABLE,
        // Compatibilidad con preferencias de orden ya guardadas.
        'estado'       => 'r.estado',
        'periodo_anio' => 'r.periodo_anio',
        'periodo_mes'  => 'r.periodo_mes',
        'fecha_pago'   => 'r.fecha_pago',
        'id'           => 'r.id',
    ];

    public function __construct()
    {
        parent::__construct('rol_cabecera');
    }

    // ─── Listado de corridas ─────────────────────────────────────────────────
    public function getListado(int $idEmpresa, string $buscar, int $page, int $perPage, string $ordenCol, string $ordenDir, ?int $idUsuarioFiltro = null, array $ordenMulti = []): array
    {
        // Sin criterios múltiples (llamadas que solo mandan sort/dir), la columna
        // suelta es el único criterio.
        if ($ordenMulti === []) {
            $ordenMulti = [['col' => $ordenCol, 'dir' => $ordenDir]];
        }

        $params = [':id_empresa' => $idEmpresa];
        $where  = $this->getBaseWhere($idEmpresa, 'r', $idUsuarioFiltro);
        if ($idUsuarioFiltro !== null) {
            $params[':id_usuario_filtro'] = $idUsuarioFiltro;
        }
        $where .= " AND r.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)";

        $numEmpleados = self::MAPA_ORDEN['empleados'];

        $parsed = FiltrosBusqueda::parsear($buscar);
        if ($parsed['texto_libre'] !== '') {
            // Texto libre: las columnas del listado + lo que identifica la corrida.
            // Decisión del usuario: las columnas Tipo y Estado NO entran en el texto
            // libre; se filtran desde el modal.
            $condicion = FiltrosBusqueda::condicionTexto(
                [
                    self::exprPeriodoTexto('r'),                           // Período ("Julio 2026 #1")
                    "{$numEmpleados}::text",                               // Empleados
                    'r.total_neto::text',                                  // Neto
                    'r.descripcion',
                    "TO_CHAR(r.fecha_pago, 'DD-MM-YYYY')",                 // Fecha de pago
                    'r.fecha_pago::text',
                    'u.nombre',                                            // Usuario que registró
                    // Empleados incluidos en la corrida (nombre e identificación)
                    "(SELECT STRING_AGG(CONCAT_WS(' ', e.nombres_apellidos, e.identificacion), ' ')
                        FROM rol_detalle d JOIN empleados e ON e.id = d.id_empleado WHERE d.id_rol = r.id)",
                ],
                $parsed['texto_libre'],
                $params,
                'tl'
            );
            if ($condicion !== '') {
                $where .= " AND {$condicion}";
            }
        }
        // Claves del modal de filtros (FiltrosModal en la vista). Las viejas se conservan.
        FiltrosBusqueda::aplicarFiltros($where, $params, $parsed['filtros'], [
            'texto'    => [
                'descripcion' => 'r.descripcion',
                // Tipo + período ("Rol Mensual Julio 2026", "Quincena Julio 2026 #1"): lo usa
                // la pestaña Detalles para dejar el listado en una sola corrida.
                'corrida'     => self::exprCorridaTexto('r'),
            ],
            'exacto'   => [
                'tipo'    => 'r.tipo_rol',
                'estado'  => 'r.estado',
                'mes'     => 'r.periodo_mes',
                'anio'    => 'r.periodo_anio',
                'usuario' => 'r.created_by',
                // asiento:si / asiento:no / asiento:na (no aplica)
                'asiento' => self::SQL_CONTABLE,
                'pago'    => self::SQL_PAGO,
            ],
            'fecha'    => ['fecha' => 'r.fecha_pago'],
            'numerico' => [
                'neto'            => 'r.total_neto',
                'ingresos'        => 'r.total_ingresos',
                'egresos'         => 'r.total_egresos',
                'aporte_patronal' => 'r.total_aporte_patronal',
                'empleados'       => "{$numEmpleados}::numeric",
            ],
            // Empleados de la corrida: entra si ALGUNA línea del rol cumple.
            'existe'   => [
                'empleado'       => ['tipo' => 'texto', 'col' => 'e.nombres_apellidos',
                                     'sql' => 'EXISTS (SELECT 1 FROM rol_detalle d JOIN empleados e ON e.id = d.id_empleado WHERE d.id_rol = r.id AND {cond})'],
                'identificacion' => ['tipo' => 'texto', 'col' => 'e.identificacion',
                                     'sql' => 'EXISTS (SELECT 1 FROM rol_detalle d JOIN empleados e ON e.id = d.id_empleado WHERE d.id_rol = r.id AND {cond})'],
            ],
        ]);

        $from = "FROM {$this->table} r LEFT JOIN usuarios u ON u.id = r.created_by
                 " . $this->joinPago($idEmpresa) . " {$where}";
        $stTotal = $this->db->prepare("SELECT COUNT(*) {$from}");
        $stTotal->execute($params);
        $total = (int) $stTotal->fetchColumn();

        // Una o varias columnas, siempre validadas contra MAPA_ORDEN, con r.id como
        // desempate para que dos filas empatadas no bailen entre páginas.
        $orderBy = OrdenListado::clausula($ordenMulti, self::MAPA_ORDEN, self::MAPA_ORDEN['periodo'], 'r.id DESC');
        $sql = "SELECT r.*, {$numEmpleados} AS num_empleados, " . self::colsSituacion() . "
                {$from} {$orderBy}";
        if ($perPage > 0) {
            $sql .= ' LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage);
        }
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return ['rows' => $st->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
    }

    /** Columnas pago / contable y el avance del pago (requieren joinPago()). */
    private static function colsSituacion(): string
    {
        return self::SQL_PAGO . ' AS pago, ' . self::SQL_CONTABLE . ' AS contable,
                COALESCE(pg.total, 0) AS pago_total, COALESCE(pg.cubiertos, 0) AS pago_cubiertos';
    }

    /**
     * Resumen de pago por corrida (alias pg): líneas con algo que pagar o ya pagadas (total), las
     * cubiertas por completo (cubiertos) y las que tienen algún pago (con_pago). Se agrega de una
     * sola vez para toda la empresa en lugar de una subconsulta por fila.
     */
    private function joinPago(int $idEmpresa, array $idsRol = []): string
    {
        $soloRoles = $idsRol ? ' AND d.id_rol IN (' . implode(',', array_map('intval', $idsRol)) . ')' : '';
        return "LEFT JOIN (
                    SELECT d.id_rol,
                           COUNT(*) FILTER (WHERE ROUND(d.neto, 2) > 0 OR COALESCE(p.pagado, 0) > 0) AS total,
                           COUNT(*) FILTER (WHERE COALESCE(p.pagado, 0) > 0 AND ROUND(d.neto - p.pagado, 2) <= 0) AS cubiertos,
                           COUNT(*) FILTER (WHERE COALESCE(p.pagado, 0) > 0) AS con_pago
                    FROM rol_detalle d
                    LEFT JOIN (SELECT ed.id_referencia_documento, ROUND(SUM(ed.monto_pagado), 2) AS pagado
                                 FROM egresos_detalle ed
                                 JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                                WHERE ec.id_empresa = {$idEmpresa} AND ed.tipo_documento = 'ROL'
                                  AND ec.estado != 'anulado' AND ec.eliminado = false AND ed.eliminado = false
                                GROUP BY ed.id_referencia_documento) p ON p.id_referencia_documento = d.id
                    WHERE d.id_empresa = {$idEmpresa}{$soloRoles}
                    GROUP BY d.id_rol) pg ON pg.id_rol = r.id";
    }

    /**
     * Situación de pago y contable de unas corridas: id => [pago, contable, pago_total, pago_cubiertos].
     * La misma del listado, para el modal del rol y la búsqueda por detalle.
     */
    public function getSituacion(array $idsRol, int $idEmpresa): array
    {
        $idsRol = array_values(array_unique(array_map('intval', $idsRol)));
        if (!$idsRol) {
            return [];
        }
        $st = $this->db->prepare('SELECT r.id, ' . self::colsSituacion() . "
                                  FROM {$this->table} r " . $this->joinPago($idEmpresa, $idsRol) . '
                                  WHERE r.id_empresa = :e AND r.eliminado = false AND r.id IN (' . implode(',', $idsRol) . ')');
        $st->execute([':e' => $idEmpresa]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) {
            $id = (int) $f['id'];
            unset($f['id']);
            $out[$id] = $f;
        }
        return $out;
    }

    /** Período como se muestra en el listado ("Julio 2026", "Quincena 2 · 16 al 31 de Julio 2026"). */
    private static function exprPeriodoTexto(string $a): string
    {
        return '(' . \App\models\CatalogoRol::sqlNombrePeriodo($a) . ')';
    }

    /** Tipo + período de la corrida ("Rol Mensual Julio 2026"): filtro `corrida:`. */
    private static function exprCorridaTexto(string $a): string
    {
        $casos = '';
        foreach (\App\models\CatalogoRol::TIPOS as $cod => $nombre) {
            $casos .= " WHEN '" . str_replace("'", "''", $cod) . "' THEN '" . str_replace("'", "''", $nombre) . "'";
        }
        return "CONCAT(CASE {$a}.tipo_rol{$casos} ELSE {$a}.tipo_rol END, ' ', " . self::exprPeriodoTexto($a) . ')';
    }

    /** Años de período usados por la empresa (select "Año" del modal de filtros). */
    public function getAniosUsados(int $idEmpresa): array
    {
        $st = $this->db->prepare("SELECT DISTINCT periodo_anio FROM {$this->table}
                                  WHERE id_empresa = :id_empresa AND eliminado = false AND periodo_anio IS NOT NULL
                                  ORDER BY periodo_anio DESC");
        $st->execute([':id_empresa' => $idEmpresa]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Usuarios que crearon alguna corrida de rol en la empresa (select "Usuario que registró"). */
    public function getUsuariosConRoles(int $idEmpresa): array
    {
        $st = $this->db->prepare("SELECT DISTINCT u.id, u.nombre
                                  FROM {$this->table} r
                                  JOIN usuarios u ON u.id = r.created_by
                                  WHERE r.id_empresa = :id_empresa AND r.eliminado = false
                                  ORDER BY u.nombre");
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Búsqueda libre DENTRO de las corridas (pestaña "Detalles" del modal de filtros):
     * cada línea de empleado y cada rubro (ingreso/egreso) que coincide con el texto,
     * junto con la corrida a la que pertenece. Mismo alcance que el listado (empresa,
     * no eliminadas, ambiente actual y registros propios por created_by si aplica).
     * No busca en columnas de estado ni de tipo.
     */
    public function buscarEnDetalles(int $idEmpresa, string $q, ?int $idUsuario = null, int $limit = 50): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $params = [':id_empresa' => $idEmpresa];
        $whereBase = "r.id_empresa = :id_empresa AND r.eliminado = false
                      AND r.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)";
        if ($idUsuario !== null) {
            $whereBase .= ' AND r.created_by = :id_usuario';
            $params[':id_usuario'] = $idUsuario;
        }

        // Línea del empleado: nombre, identificación, cargo, sueldo base y neto.
        $condEmp = FiltrosBusqueda::condicionTexto(
            ['e.nombres_apellidos', 'e.identificacion', 'e.cargo', 'd.sueldo_base::text', 'd.neto::text'],
            $q, $params, 'em'
        );
        // Rubro: concepto, código, valor y la observación de la novedad de origen.
        $condRub = FiltrosBusqueda::condicionTexto(
            ['rr.concepto', 'rr.codigo', 'rr.valor::text', 'n.observacion'],
            $q, $params, 'rb'
        );
        if ($condEmp === '' || $condRub === '') {
            return [];
        }

        $limit = max(1, min(200, $limit));
        $corrida = self::exprCorridaTexto('r');
        $sql = "WITH base AS (
                    SELECT r.id, r.estado, r.fecha_pago, r.periodo_anio, r.periodo_mes, {$corrida} AS corrida
                    FROM {$this->table} r
                    WHERE {$whereBase}
                )
                SELECT * FROM (
                    SELECT 'EMPLEADO' AS origen,
                           e.nombres_apellidos AS empleado, e.identificacion,
                           e.cargo AS concepto,
                           d.neto AS monto,
                           b.id AS id_rol, b.corrida, b.fecha_pago, b.estado, b.periodo_anio, b.periodo_mes
                    FROM rol_detalle d
                    JOIN base b ON b.id = d.id_rol
                    JOIN empleados e ON e.id = d.id_empleado
                    WHERE {$condEmp}
                    UNION ALL
                    SELECT CASE WHEN rr.tipo = 'egreso' THEN 'EGRESO' ELSE 'INGRESO' END AS origen,
                           e.nombres_apellidos AS empleado, e.identificacion,
                           rr.concepto,
                           rr.valor AS monto,
                           b.id AS id_rol, b.corrida, b.fecha_pago, b.estado, b.periodo_anio, b.periodo_mes
                    FROM rol_detalle_rubro rr
                    JOIN rol_detalle d ON d.id = rr.id_detalle
                    JOIN base b ON b.id = d.id_rol
                    JOIN empleados e ON e.id = d.id_empleado
                    LEFT JOIN novedades n ON n.id = rr.id_novedad
                    WHERE {$condRub}
                ) x
                ORDER BY x.periodo_anio DESC, x.periodo_mes DESC, x.id_rol DESC, x.empleado, x.origen
                LIMIT {$limit}";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function existsCorrida(int $idEmpresa, string $tipo, int $anio, int $mes, int $numero, ?int $excludeId = null): bool
    {
        $sql = "SELECT 1 FROM {$this->table}
                WHERE id_empresa = :e AND tipo_rol = :t AND periodo_anio = :a AND periodo_mes = :m
                  AND numero_periodo = :n AND eliminado = false
                  AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :e)";
        $p = [':e' => $idEmpresa, ':t' => $tipo, ':a' => $anio, ':m' => $mes, ':n' => $numero];
        if ($excludeId !== null) { $sql .= " AND id != :id"; $p[':id'] = $excludeId; }
        $st = $this->db->prepare($sql);
        $st->execute($p);
        return $st->fetchColumn() !== false;
    }

    public function createCabecera(array $d): int
    {
        $sql = "INSERT INTO {$this->table} (
                    id_empresa, tipo_rol, periodo_anio, periodo_mes, numero_periodo,
                    fecha_desde, fecha_hasta, fecha_pago, descripcion, estado, tipo_ambiente,
                    created_by, updated_by, created_at, updated_at, eliminado
                ) VALUES (
                    :id_empresa, :tipo_rol, :periodo_anio, :periodo_mes, :numero_periodo,
                    :fecha_desde, :fecha_hasta, :fecha_pago, :descripcion, 'borrador',
                    (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa),
                    :id_u, :id_u, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, false
                )";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':id_empresa'    => $d['id_empresa'],
            ':tipo_rol'      => $d['tipo_rol'],
            ':periodo_anio'  => (int) $d['periodo_anio'],
            ':periodo_mes'   => (int) $d['periodo_mes'],
            ':numero_periodo' => (int) ($d['numero_periodo'] ?? 0),
            ':fecha_desde'   => $d['fecha_desde'] ?: null,
            ':fecha_hasta'   => $d['fecha_hasta'] ?: null,
            ':fecha_pago'    => $d['fecha_pago'] ?: null,
            ':descripcion'   => $d['descripcion'] ?? null,
            ':id_u'          => $d['id_usuario'],
        ]);
        return $this->lastInsertId();
    }

    public function updateCabecera(int $id, int $idEmpresa, array $d): bool
    {
        $sql = "UPDATE {$this->table} SET
                    tipo_rol = :tipo_rol, periodo_anio = :periodo_anio, periodo_mes = :periodo_mes,
                    numero_periodo = :numero_periodo, fecha_desde = :fecha_desde, fecha_hasta = :fecha_hasta,
                    fecha_pago = :fecha_pago, descripcion = :descripcion,
                    updated_by = :id_u, updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false";
        $st = $this->db->prepare($sql);
        return $st->execute([
            ':tipo_rol'      => $d['tipo_rol'],
            ':periodo_anio'  => (int) $d['periodo_anio'],
            ':periodo_mes'   => (int) $d['periodo_mes'],
            ':numero_periodo' => (int) ($d['numero_periodo'] ?? 0),
            ':fecha_desde'   => $d['fecha_desde'] ?: null,
            ':fecha_hasta'   => $d['fecha_hasta'] ?: null,
            ':fecha_pago'    => $d['fecha_pago'] ?: null,
            ':descripcion'   => $d['descripcion'] ?? null,
            ':id_u'          => $d['id_usuario'],
            ':id'            => $id,
            ':id_empresa'    => $idEmpresa,
        ]);
    }

    public function updateTotalesEstado(int $id, array $tot, string $estado): void
    {
        $sql = "UPDATE {$this->table} SET
                    total_ingresos = :ti, total_egresos = :te, total_neto = :tn,
                    total_aporte_patronal = :tap, estado = :estado, updated_at = CURRENT_TIMESTAMP
                WHERE id = :id";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':ti' => $tot['ingresos'], ':te' => $tot['egresos'], ':tn' => $tot['neto'],
            ':tap' => $tot['aporte_patronal'], ':estado' => $estado, ':id' => $id,
        ]);
    }

    public function setIdAsiento(int $id, ?int $idAsiento): void
    {
        $st = $this->db->prepare("UPDATE {$this->table} SET id_asiento = :a, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
        $st->execute([':a' => $idAsiento, ':id' => $id]);
    }

    /**
     * Fuerza el updated_at del rol a un valor exacto (no CURRENT_TIMESTAMP) — usado SOLO por
     * RolAsientoService::contabilizar() justo después de setIdAsiento()/setEstado() para
     * resincronizarlo con el updated_at de su(s) asiento(s) recién vinculado(s). Sin esto, el
     * rol queda "más nuevo" que su propio asiento (porque estos dos métodos lo tocan DESPUÉS de
     * guardarAsiento) y SincronizadorAsientosService lo vuelve a marcar pendiente de inmediato.
     */
    public function forzarUpdatedAt(int $id, string $fecha): void
    {
        $st = $this->db->prepare("UPDATE {$this->table} SET updated_at = :f WHERE id = :id");
        $st->execute([':f' => $fecha, ':id' => $id]);
    }

    public function setEstado(int $id, int $idEmpresa, string $estado, int $idUsuario): bool
    {
        $st = $this->db->prepare("UPDATE {$this->table} SET estado = :e, updated_by = :u, updated_at = CURRENT_TIMESTAMP
                                  WHERE id = :id AND id_empresa = :emp AND eliminado = false");
        return $st->execute([':e' => $estado, ':u' => $idUsuario, ':id' => $id, ':emp' => $idEmpresa]);
    }

    /**
     * ¿El rol lo INSERTÓ la migración desde el sistema anterior? (migracion_mysql_map, entidad
     * 'roles_pago' o 'quincenas', vinculado IS NOT TRUE). Un rol nativo que la migración solo enlazó por período
     * (vinculado = true) no cuenta como migrado. Sin la tabla del mapa (empresa sin migración)
     * devuelve false.
     */
    public function esRolMigrado(int $idRol, int $idEmpresa): bool
    {
        if (!$this->db->query("SELECT to_regclass('public.migracion_mysql_map')")->fetchColumn()) {
            return false;
        }
        $st = $this->db->prepare("SELECT 1 FROM migracion_mysql_map
                                   WHERE entidad IN ('roles_pago', 'quincenas') AND id_destino = :id AND id_empresa = :emp
                                     AND vinculado IS NOT TRUE LIMIT 1");
        $st->execute([':id' => $idRol, ':emp' => $idEmpresa]);
        return $st->fetchColumn() !== false;
    }

    /**
     * Candado de la contabilización de un rol (§8). La nómina es un origen multi-asiento, así que
     * AsientoContableService::guardarAsiento() no toma su candado por origen: sin este, dos
     * contabilizaciones simultáneas (dos pestañas del sincronizador, o el sincronizador mientras
     * alguien pulsa Contabilizar) leían ambas "sin asientos" y creaban dos juegos. Se libera solo
     * al COMMIT/ROLLBACK.
     */
    /** Abre una transacción solo si no hay una en curso; true si la abrió este llamado (y debe cerrarla). */
    public function beginTransactionPropia(): bool
    {
        if ($this->db->inTransaction()) {
            return false;
        }
        return $this->db->beginTransaction();
    }

    public function lockContabilizacion(int $idRol, int $idEmpresa): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('rol_asiento:' || :e || ':' || :r))");
        $st->execute([':e' => $idEmpresa, ':r' => $idRol]);
    }

    public function findCabecera(int $id, int $idEmpresa): ?array
    {
        $st = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = :id AND id_empresa = :emp AND eliminado = false");
        $st->execute([':id' => $id, ':emp' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Igual que findCabecera(), pero sin filtrar por id_empresa: se usa desde
     * SincronizadorAsientosService, que ya filtró el id por empresa en su propia
     * consulta (mismo patrón que FacturaVentaRepository::getPorId() y análogos).
     */
    public function findCabeceraPorId(int $id): ?array
    {
        $st = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = :id AND eliminado = false");
        $st->execute([':id' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function deleteLogic(int $id, int $idEmpresa, int $idUsuario): bool
    {
        $st = $this->db->prepare("UPDATE {$this->table} SET eliminado = true, deleted_by = :u, deleted_at = CURRENT_TIMESTAMP
                                  WHERE id = :id AND id_empresa = :emp");
        return $st->execute([':u' => $idUsuario, ':id' => $id, ':emp' => $idEmpresa]);
    }

    /**
     * Corridas de rol NO pagadas aún (borrador/generado) con fecha_pago dentro del
     * rango: egresos de nómina futuros ya conocidos, para el Flujo de Caja proyectado.
     */
    public function getRolesProgramados(int $idEmpresa, string $desde, string $hasta): array
    {
        $sql = "SELECT id, tipo_rol, fecha_pago, descripcion, total_neto
                FROM {$this->table}
                WHERE id_empresa = :id_empresa AND eliminado = false
                  AND estado IN ('borrador', 'generado')
                  AND fecha_pago IS NOT NULL
                  AND fecha_pago BETWEEN :desde AND :hasta
                  AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)
                ORDER BY fecha_pago ASC";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa, ':desde' => $desde, ':hasta' => $hasta]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    // ─── Detalle ─────────────────────────────────────────────────────────────
    /** Borra UNA fila puntual de rol_detalle (cascade elimina sus rubros). */
    public function borrarDetalleUno(int $idDetalle): void
    {
        $this->db->prepare("DELETE FROM rol_detalle WHERE id = :d")->execute([':d' => $idDetalle]);
    }

    /**
     * [id_empleado => id_detalle] de TODAS las filas actuales de un rol (pagadas o
     * no). Se usa para regenerar preservando IDs estables: a quien sigue
     * calificando se le actualiza SU MISMA fila en vez de borrarla y reinsertarla
     * — el id_detalle no puede cambiar en cada refresco porque otras pantallas
     * (PDF/Excel/correo individual) lo guardan mientras el usuario interactúa.
     */
    public function getIdsEmpleadoExistentesDelRol(int $idRol): array
    {
        $map = [];
        $st = $this->db->prepare("SELECT id, id_empleado FROM rol_detalle WHERE id_rol = :r");
        $st->execute([':r' => $idRol]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $map[(int) $r['id_empleado']] = (int) $r['id'];
        }
        return $map;
    }

    public function insertDetalle(int $idRol, int $idEmpresa, int $idEmpleado, array $t): int
    {
        $colsModo = $this->colsModalidadEscritura();
        $sql = "INSERT INTO rol_detalle (id_rol, id_empresa, id_empleado, dias_trabajados, sueldo_base,
                    total_ingresos, total_egresos, aporte_iess, aporte_patronal, retencion_renta, neto"
                    . ($colsModo ? ', ' . implode(', ', $colsModo) : '') . ")
                VALUES (:r, :emp, :e, :dias, :sb, :ti, :te, :ap, :app, :ir, :neto"
                    . ($colsModo ? ', ' . implode(', ', self::placeholdersModalidad($colsModo, '')) : '') . ")";
        $params = [
            ':r' => $idRol, ':emp' => $idEmpresa, ':e' => $idEmpleado,
            ':dias' => $t['dias_trabajados'], ':sb' => $t['sueldo_base'],
            ':ti' => $t['total_ingresos'], ':te' => $t['total_egresos'],
            ':ap' => $t['aporte_iess'], ':app' => $t['aporte_patronal'],
            ':ir' => $t['retencion_renta'] ?? 0, ':neto' => $t['neto'],
        ];
        $params += $this->paramsModalidad($t, '', $colsModo);
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $this->lastInsertId();
    }

    /**
     * Cómo se pagó cada beneficio en ESTA línea del rol (columna de rol_detalle => clave del cálculo).
     * Se guardan al generar el rol para que cambiar después la pestaña Laboral del empleado no
     * altere las provisiones ni el asiento de los roles ya generados. Sin el SQL
     * database/2026-11-27_nomina_modalidades_cuentas.sql no se escriben y se lee la ficha actual,
     * como antes.
     */
    private const COLS_MODALIDAD = ['decimo_tercero_modo', 'decimo_cuarto_modo', 'fondos_reserva_modo'];

    /**
     * Vacaciones y desahucio (database/2026-12-14_empleados_vacaciones_desahucio.sql): mismas reglas,
     * pero con su propio SQL, así que se comprueban aparte. Sin él, la ficha tampoco tiene la opción
     * y todos provisionan, como antes.
     */
    private const COLS_MODALIDAD_VD = ['vacaciones_modo', 'desahucio_modo'];

    /** ¿Existen en rol_detalle las columnas de vacaciones/desahucio? */
    private function tieneModalidadesVD(): bool
    {
        return $this->columnaExiste('rol_detalle', 'desahucio_modo');
    }

    /** Columnas de modalidad que se escriben (lista vacía si no existe ninguna). */
    private function colsModalidadEscritura(): array
    {
        $cols = $this->tieneModalidades() ? self::COLS_MODALIDAD : [];
        if ($this->tieneModalidadesVD()) {
            $cols = array_merge($cols, self::COLS_MODALIDAD_VD);
        }
        return $cols;
    }

    /** ¿Existen en rol_detalle las columnas de modalidad? */
    private function tieneModalidades(): bool
    {
        return $this->columnaExiste('rol_detalle', 'fondos_reserva_modo');
    }

    /**
     * Parámetros de las columnas de modalidad (placeholder = nombre de la columna + sufijo) a partir
     * del cálculo, cuyas claves se llaman igual que la columna; vacío → NULL (usa la ficha).
     */
    private function paramsModalidad(array $t, string $sufijo, array $cols): array
    {
        $out = [];
        foreach ($cols as $c) {
            $x = trim((string) ($t[$c] ?? ''));
            $out[":{$c}{$sufijo}"] = $x === '' ? null : substr($x, 0, 20);
        }
        return $out;
    }

    /** Placeholders de las columnas de modalidad para un VALUES/SET (con sufijo). */
    private static function placeholdersModalidad(array $cols, string $sufijo): array
    {
        return array_map(fn($c) => ":{$c}{$sufijo}", $cols);
    }

    /**
     * Columnas decimo_tercero / decimo_cuarto / fondos_reserva / vacaciones / desahucio de una línea
     * del rol: lo guardado en la línea (cómo se pagó ese mes) y, para las líneas anteriores al SQL,
     * la ficha del empleado. Sin el SQL de vacaciones/desahucio salen vacías (= provisiona).
     */
    private function colsModalidadLinea(): string
    {
        if ($this->tieneModalidades()) {
            $sql = "COALESCE(d.decimo_tercero_modo, e.decimo_tercero) AS decimo_tercero,
                    COALESCE(d.decimo_cuarto_modo, e.decimo_cuarto) AS decimo_cuarto,
                    COALESCE(d.fondos_reserva_modo, e.fondos_reserva) AS fondos_reserva";
        } else {
            $sql = 'e.decimo_tercero, e.decimo_cuarto, e.fondos_reserva';
        }
        if ($this->tieneModalidadesVD()) {
            $sql .= ",\n                    COALESCE(d.vacaciones_modo, e.vacaciones) AS vacaciones,
                    COALESCE(d.desahucio_modo, e.desahucio) AS desahucio";
        } elseif ($this->columnaExiste('empleados', 'vacaciones')) {
            $sql .= ', e.vacaciones, e.desahucio';
        }
        return $sql;
    }

    public function insertRubro(int $idDetalle, int $idEmpresa, array $r): void
    {
        $sql = "INSERT INTO rol_detalle_rubro (id_detalle, id_empresa, tipo, concepto, codigo, origen, valor, aporta_iess, id_novedad)
                VALUES (:d, :emp, :tipo, :concepto, :codigo, :origen, :valor, :ai, :idn)";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':d' => $idDetalle, ':emp' => $idEmpresa, ':tipo' => $r['tipo'], ':concepto' => $r['concepto'],
            ':codigo' => $r['codigo'] ?? null, ':origen' => $r['origen'], ':valor' => $r['valor'],
            ':ai' => !empty($r['aporta_iess']) ? 'true' : 'false', ':idn' => $r['id_novedad'] ?? null,
        ]);
    }

    // ─── Regeneración PARCIAL (rol con pagos parciales: no se puede borrarDetalle) ─

    /**
     * [id_empleado => true] de empleados de este rol que YA tienen un egreso ROL
     * registrado. A propósito SIN try/catch: solo se llama después de confirmar
     * tienePagos()=true (que sí es resiliente), así que aquí las tablas de egresos
     * ya se sabe que existen — si esta consulta fallara igual, es mejor abortar la
     * regeneración completa (excepción) que arriesgarse a tratar como "no pagado"
     * a un empleado que sí lo está, y sobrescribir su línea ya vinculada a un egreso.
     */
    public function getEmpleadosPagadosDelRol(int $idRol): array
    {
        $sql = "SELECT DISTINCT d.id_empleado
                FROM rol_detalle d
                JOIN egresos_detalle ed ON ed.id_referencia_documento = d.id AND ed.tipo_documento = 'ROL'
                JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                WHERE d.id_rol = :r AND ec.estado != 'anulado' AND ec.eliminado = false AND ed.eliminado = false";
        $set = [];
        $st = $this->db->prepare($sql);
        $st->execute([':r' => $idRol]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $idEmp) {
            $set[(int) $idEmp] = true;
        }
        return $set;
    }

    /** Actualiza en el sitio (mismo id) los totales calculados de una línea ya existente. */
    public function updateDetalle(int $idDetalle, array $t): void
    {
        $colsModo = $this->colsModalidadEscritura();
        $setModo = implode('', array_map(fn($c) => ", {$c} = :{$c}", $colsModo));
        $sql = "UPDATE rol_detalle SET
                    dias_trabajados = :dias, sueldo_base = :sb,
                    total_ingresos = :ti, total_egresos = :te,
                    aporte_iess = :ap, aporte_patronal = :app, retencion_renta = :ir, neto = :neto"
                    . $setModo . "
                WHERE id = :id";
        $params = [
            ':dias' => $t['dias_trabajados'], ':sb' => $t['sueldo_base'],
            ':ti' => $t['total_ingresos'], ':te' => $t['total_egresos'],
            ':ap' => $t['aporte_iess'], ':app' => $t['aporte_patronal'],
            ':ir' => $t['retencion_renta'] ?? 0, ':neto' => $t['neto'], ':id' => $idDetalle,
        ];
        $params += $this->paramsModalidad($t, '', $colsModo);
        $st = $this->db->prepare($sql);
        $st->execute($params);
    }

    /** Reemplaza los rubros de una línea ya existente (borra e inserta los nuevos). */
    public function reemplazarRubrosDetalle(int $idDetalle, int $idEmpresa, array $rubros): void
    {
        $this->db->prepare("DELETE FROM rol_detalle_rubro WHERE id_detalle = :d")->execute([':d' => $idDetalle]);
        foreach ($rubros as $r) {
            $this->insertRubro($idDetalle, $idEmpresa, $r);
        }
    }

    /** Suma los totales actuales de TODAS las líneas de un rol (para recalcular la cabecera tras una regeneración parcial). */
    public function sumarTotalesDelRol(int $idRol): array
    {
        $sql = "SELECT COALESCE(SUM(total_ingresos), 0) AS ingresos, COALESCE(SUM(total_egresos), 0) AS egresos,
                       COALESCE(SUM(neto), 0) AS neto, COALESCE(SUM(aporte_patronal), 0) AS aporte_patronal
                FROM rol_detalle WHERE id_rol = :r";
        $st = $this->db->prepare($sql);
        $st->execute([':r' => $idRol]);
        $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'ingresos'        => (float) ($r['ingresos'] ?? 0),
            'egresos'         => (float) ($r['egresos'] ?? 0),
            'neto'            => (float) ($r['neto'] ?? 0),
            'aporte_patronal' => (float) ($r['aporte_patronal'] ?? 0),
        ];
    }

    // ─── Lectores masivos (para generación en lote, evitan N+1) ───────────────
    // Los ids provienen de la BD (getEmpleadosActivos) → se interpolan como enteros.

    /** [id_empleado => rubros_fijos[]] para todos los empleados. */
    public function getRubrosFijosMasivo(int $idEmpresa, array $ids): array
    {
        $map = array_fill_keys(array_map('intval', $ids), []);
        if (empty($ids)) return $map;
        $in = implode(',', array_map('intval', $ids));
        $st = $this->db->prepare("SELECT id_empleado, tipo, nombre, valor, aporta_iess, frecuencia
                                  FROM empleado_rubros_fijos
                                  WHERE id_empresa = :emp AND id_empleado IN ($in) AND eliminado = false");
        $st->execute([':emp' => $idEmpresa]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $map[(int) $r['id_empleado']][] = $r;
        }
        return $map;
    }

    /** [id_empleado => novedades[]] del período+aplica_en para todos los empleados. */
    public function getNovedadesMasivo(int $idEmpresa, array $ids, int $anio, int $mes, string $aplicaEn): array
    {
        $map = array_fill_keys(array_map('intval', $ids), []);
        if (empty($ids)) return $map;
        $in = implode(',', array_map('intval', $ids));
        $colIess = $this->colMarcaIessNovedad();
        $st = $this->db->prepare("SELECT id_empleado, id, tipo_codigo, tipo_nombre, valor, motivo_nombre, {$colIess}
                                  FROM novedades
                                  WHERE id_empresa = :emp AND id_empleado IN ($in) AND periodo_anio = :a
                                    AND periodo_mes = :m AND aplica_en = :ap AND estado = 'activo' AND eliminado = false
                                    AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :emp)");
        $st->execute([':emp' => $idEmpresa, ':a' => $anio, ':m' => $mes, ':ap' => $aplicaEn]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $map[(int) $r['id_empleado']][] = $r;
        }
        return $map;
    }

    /**
     * [id_empleado => ['neteo'=>neto ya pagado por egreso en SEMANAL/QUINCENA del mes,
     *                  'descuentos'=>total_egresos de esas mismas corridas]] para el neteo mensual.
     *
     * 'neteo' es lo que ya salió de caja (se resta del rol mensual). 'descuentos' son los
     * egresos (descuentos, anticipos y préstamos cobrados, etc.) que YA redujeron ese
     * pago de quincena/semana: sin restarlos también en el mensual, el descuento no
     * afecta el total del mes (solo se corre de la quincena al cierre de mes). Se agregan
     * por id de rol_detalle (no por fila de pago) para no duplicar si hubo pagos parciales.
     * Los INGRESOS de esas mismas corridas los da getIngresosNeteoMasivo().
     */
    public function getPagadoNeteoMasivo(int $idEmpresa, array $ids, int $anio, int $mes): array
    {
        $map = array_fill_keys(array_map('intval', $ids), ['neteo' => 0.0, 'descuentos' => 0.0]);
        if (empty($ids)) return $map;
        $in = implode(',', array_map('intval', $ids));
        $sql = "SELECT sub.id_empleado, COALESCE(SUM(sub.pagado), 0) AS neteo, COALESCE(SUM(sub.total_egresos), 0) AS descuentos
                FROM (
                    SELECT d.id, d.id_empleado, d.total_egresos, SUM(ed.monto_pagado) AS pagado
                    FROM egresos_detalle ed
                    JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                    JOIN rol_detalle d ON d.id = ed.id_referencia_documento
                    JOIN rol_cabecera c ON c.id = d.id_rol
                    WHERE ed.tipo_documento = 'ROL' AND ec.estado != 'anulado' AND ec.eliminado = false AND ed.eliminado = false
                      AND d.id_empresa = :emp AND d.id_empleado IN ($in)
                      AND c.periodo_anio = :a AND c.periodo_mes = :m
                      AND c.tipo_rol IN ('SEMANAL','QUINCENA') AND c.eliminado = false
                      AND c.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :emp)
                    GROUP BY d.id, d.id_empleado, d.total_egresos
                ) sub
                GROUP BY sub.id_empleado";
        try {
            $st = $this->db->prepare($sql);
            $st->execute([':emp' => $idEmpresa, ':a' => $anio, ':m' => $mes]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $map[(int) $r['id_empleado']] = ['neteo' => (float) $r['neteo'], 'descuentos' => (float) $r['descuentos']];
            }
        } catch (\Throwable $e) {
            // egresos no disponible → todos en 0
        }
        return $map;
    }

    /**
     * [id_empleado => rubros] con los INGRESOS de las corridas SEMANAL/QUINCENA del mes
     * que entran al neteo (las mismas líneas que getPagadoNeteoMasivo: con algún pago
     * por egreso no anulado), sin su base (origen 'sueldo'): horas, otros ingresos y
     * rubros fijos de esas corridas. El rol mensual los vuelve a sumar como ingreso
     * —el neteo ya resta todo lo pagado— y lleva a la base del IESS los que aportan.
     */
    public function getIngresosNeteoMasivo(int $idEmpresa, array $ids, int $anio, int $mes): array
    {
        $map = array_fill_keys(array_map('intval', $ids), []);
        if (empty($ids)) return $map;
        $in = implode(',', array_map('intval', $ids));
        $sql = "SELECT d.id_empleado, c.tipo_rol, c.numero_periodo,
                       rr.concepto, rr.codigo, rr.origen, rr.valor, rr.aporta_iess
                FROM rol_detalle_rubro rr
                JOIN rol_detalle d ON d.id = rr.id_detalle
                JOIN rol_cabecera c ON c.id = d.id_rol
                WHERE rr.tipo = 'ingreso' AND rr.origen <> 'sueldo'
                  AND d.id_empresa = :emp AND d.id_empleado IN ($in)
                  AND c.periodo_anio = :a AND c.periodo_mes = :m
                  AND c.tipo_rol IN ('SEMANAL','QUINCENA') AND c.eliminado = false
                  AND c.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :emp)
                  AND EXISTS (
                      SELECT 1 FROM egresos_detalle ed
                      JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                      WHERE ed.tipo_documento = 'ROL' AND ed.id_referencia_documento = d.id
                        AND ec.estado != 'anulado' AND ec.eliminado = false AND ed.eliminado = false
                  )
                ORDER BY d.id_empleado, c.tipo_rol, c.numero_periodo, rr.id";
        try {
            $st = $this->db->prepare($sql);
            $st->execute([':emp' => $idEmpresa, ':a' => $anio, ':m' => $mes]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $map[(int) $r['id_empleado']][] = $r;
            }
        } catch (\Throwable $e) {
            // egresos no disponible → sin ingresos que netear
        }
        return $map;
    }

    /**
     * [id_novedad => monto pagado por egreso] para novedades de anticipo/préstamo.
     * El rol descuenta solo lo pagado (egresos con tipo_documento='ANTICIPO').
     */
    public function getAnticiposPagadosMasivo(int $idEmpresa, array $idsNovedad): array
    {
        $map = array_fill_keys(array_map('intval', $idsNovedad), 0.0);
        if (empty($idsNovedad)) return $map;
        $in = implode(',', array_map('intval', $idsNovedad));
        $sql = "SELECT ed.id_referencia_documento AS id_novedad, COALESCE(SUM(ed.monto_pagado), 0) AS pagado
                FROM egresos_detalle ed
                JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                WHERE ed.tipo_documento = 'ANTICIPO' AND ec.estado != 'anulado'
                  AND ec.eliminado = false AND ed.eliminado = false
                  AND ec.id_empresa = :emp AND ed.id_referencia_documento IN ($in)
                GROUP BY ed.id_referencia_documento";
        try {
            $st = $this->db->prepare($sql);
            $st->execute([':emp' => $idEmpresa]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $map[(int) $r['id_novedad']] = (float) $r['pagado'];
            }
        } catch (\Throwable $e) {
            // egresos no disponible → nada pagado
        }
        // Anticipos migrados marcados como desembolsados (sin egreso): cuentan como pagados por su valor.
        try {
            $st2 = $this->db->prepare("SELECT id, valor FROM novedades
                WHERE id_empresa = :emp AND id IN ($in) AND tipo_codigo IN (" . \App\models\CatalogoNovedades::sqlPagoPorEgreso() . ")
                  AND desembolsado_migrado = true AND eliminado = false");
            $st2->execute([':emp' => $idEmpresa]);
            foreach ($st2->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $id = (int) $r['id'];
                $map[$id] = max($map[$id] ?? 0.0, (float) $r['valor']);
            }
        } catch (\Throwable $e) {
            // columna desembolsado_migrado ausente (BD sin migrar) → sin efecto
        }
        return $map;
    }

    /**
     * Total desembolsado (egreso PRESTAMO{tipoCodigo}) para un empleado en ese tipo de
     * préstamo. Se usa para bloquear la edición/eliminación de una cuota: una vez que hay
     * algún desembolso registrado, las cuotas existentes de ese empleado+tipo ya no deben
     * tocarse (el rol descuenta según el total de cuotas registrado en ese momento).
     */
    public function getDesembolsadoPrestamoEmpleado(int $idEmpresa, int $idEmpleado, string $tipoCodigo): float
    {
        $sql = "SELECT COALESCE(SUM(ed.monto_pagado), 0)
                FROM egresos_detalle ed
                JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                WHERE ed.tipo_documento = :td AND ed.id_referencia_documento = :emp2
                  AND ec.estado != 'anulado' AND ec.eliminado = false AND ed.eliminado = false
                  AND ec.id_empresa = :emp";
        // Solo egresos REALES (no anulados). Las cuotas migradas con desembolsado_migrado=true
        // NO se suman aquí: su "desembolso" es el propio valor de cada cuota (no hay egreso que
        // quede sin respaldo), así que no deben bloquear las demás cuotas del empleado. La cuota
        // migrada en sí se bloquea por su propio flag (NovedadService::yaDesembolsada), igual
        // que en el listado (NovedadRepository::anexarEstadoPago).
        try {
            $st = $this->db->prepare($sql);
            $st->execute([':td' => 'PRESTAMO' . $tipoCodigo, ':emp2' => $idEmpleado, ':emp' => $idEmpresa]);
            return (float) $st->fetchColumn();
        } catch (\Throwable $e) {
            return 0.0; // egresos no disponible → sin desembolso
        }
    }

    /**
     * [id_novedad => true] de cuotas de préstamo cuyo préstamo AÚN NO fue desembolsado
     * (lo pagado por egreso PRESTAMO{codigo} para ese empleado < total de sus cuotas de ese tipo).
     * El rol no debe descontar la cuota hasta que el préstamo se haya entregado (pagado).
     */
    public function getPrestamosNoDesembolsadosMasivo(int $idEmpresa, array $idsNovedad): array
    {
        if (empty($idsNovedad)) return [];
        $in = implode(',', array_map('intval', $idsNovedad));
        // Por cada novedad de préstamo: total de cuotas de su (empleado,tipo) y lo desembolsado.
        $sql = "SELECT x.id_novedad
                FROM (
                    SELECT n.id AS id_novedad, n.id_empleado, n.tipo_codigo,
                           (SELECT COALESCE(SUM(n2.valor), 0) FROM novedades n2
                             WHERE n2.id_empresa = n.id_empresa AND n2.id_empleado = n.id_empleado
                               AND n2.tipo_codigo = n.tipo_codigo AND n2.eliminado = false AND n2.estado = 'activo') AS total_cuotas,
                           (SELECT COALESCE(SUM(ed.monto_pagado), 0)
                              FROM egresos_detalle ed JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                             WHERE ed.tipo_documento = ('PRESTAMO' || n.tipo_codigo)
                               AND ed.id_referencia_documento = n.id_empleado
                               AND ec.estado != 'anulado' AND ec.eliminado = false AND ed.eliminado = false)
                           + (SELECT COALESCE(SUM(n3.valor), 0) FROM novedades n3
                               WHERE n3.id_empresa = n.id_empresa AND n3.id_empleado = n.id_empleado
                                 AND n3.tipo_codigo = n.tipo_codigo AND n3.desembolsado_migrado = true
                                 AND n3.eliminado = false AND n3.estado = 'activo') AS desembolsado
                    FROM novedades n
                    WHERE n.id IN ($in) AND n.desembolsado_migrado = false
                ) x
                WHERE ROUND(x.total_cuotas - x.desembolsado, 2) > 0";
        $set = [];
        try {
            $st = $this->db->prepare($sql);
            $st->execute();
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
                $set[(int) $id] = true;
            }
        } catch (\Throwable $e) {
            // egresos no disponible → no bloquear (comportamiento anterior)
        }
        return $set;
    }

    /** ¿El rol tiene algún pago registrado (egreso no anulado contra sus líneas)? Si sí, no debe regenerarse. */
    public function tienePagos(int $idRol): bool
    {
        $sql = "SELECT EXISTS(
                    SELECT 1 FROM egresos_detalle ed JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                    WHERE ed.tipo_documento = 'ROL' AND ec.estado != 'anulado'
                      AND ec.eliminado = false AND ed.eliminado = false
                      AND ed.id_referencia_documento IN (SELECT id FROM rol_detalle WHERE id_rol = :r)
                )";
        try {
            $st = $this->db->prepare($sql);
            $st->execute([':r' => $idRol]);
            return (bool) $st->fetchColumn();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** N° de empleados del rol con saldo pendiente de pago (líneas aún no cubiertas por egresos). */
    public function contarLineasPendientesPago(int $idRol, int $idEmpresa): int
    {
        $sql = "SELECT COUNT(*)
                FROM rol_detalle rd
                WHERE rd.id_rol = :r AND rd.id_empresa = :e
                  AND ROUND(rd.neto - COALESCE((SELECT SUM(ed.monto_pagado)
                        FROM egresos_detalle ed JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                       WHERE ed.tipo_documento = 'ROL' AND ec.estado != 'anulado'
                         AND ec.eliminado = false AND ed.eliminado = false
                         AND ed.id_referencia_documento = rd.id), 0), 2) > 0";
        try {
            $st = $this->db->prepare($sql);
            $st->execute([':r' => $idRol, ':e' => $idEmpresa]);
            return (int) $st->fetchColumn();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Avisos de novedades PENDIENTES DE DESEMBOLSO para un período+aplica_en: anticipos sin
     * pagar y cuotas de préstamo cuyo préstamo aún no fue desembolsado. Esas novedades NO se
     * descuentan en el rol hasta pagarlas en Egresos → Nómina.
     * @return array<int,array{tipo:string,empleado:string,concepto:string,monto:float}>
     */
    public function getAvisosPendientes(int $idEmpresa, int $anio, int $mes, string $aplicaEn): array
    {
        $avisos = [];
        $p = [':emp' => $idEmpresa, ':a' => $anio, ':m' => $mes, ':ap' => $aplicaEn];
        try {
            // Anticipos (código 3) sin pagar por egreso.
            $sqlA = "SELECT emp.nombres_apellidos AS empleado, n.tipo_nombre AS concepto,
                            (n.valor - COALESCE(pa.total_pagado, 0)) AS monto
                     FROM novedades n JOIN empleados emp ON emp.id = n.id_empleado
                     LEFT JOIN (SELECT ed.id_referencia_documento, SUM(ed.monto_pagado) AS total_pagado
                                FROM egresos_detalle ed JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                                WHERE ed.tipo_documento = 'ANTICIPO' AND ec.estado != 'anulado'
                                  AND ec.eliminado = false AND ed.eliminado = false
                                GROUP BY ed.id_referencia_documento) pa ON pa.id_referencia_documento = n.id
                     WHERE n.id_empresa = :emp AND n.periodo_anio = :a AND n.periodo_mes = :m AND n.aplica_en = :ap
                       AND n.tipo_codigo IN (" . \App\models\CatalogoNovedades::sqlPagoPorEgreso() . ") AND n.estado = 'activo' AND n.eliminado = false
                       AND n.desembolsado_migrado = false
                       AND n.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :emp)
                       AND ROUND(n.valor - COALESCE(pa.total_pagado, 0), 2) > 0
                     ORDER BY emp.nombres_apellidos";
            $st = $this->db->prepare($sqlA);
            $st->execute($p);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $avisos[] = ['tipo' => 'anticipo', 'empleado' => $r['empleado'], 'concepto' => $r['concepto'], 'monto' => (float) $r['monto']];
            }

            // Préstamo Empresa (9): cuota de este período cuyo préstamo aún no fue desembolsado.
            // Quirografario (7) e Hipotecario (8) no aplican aquí: los desembolsa el
            // IESS/banco directamente al empleado, no la empresa (ver CatalogoNovedades::CODS_PRESTAMO).
            $sqlP = "SELECT emp.nombres_apellidos AS empleado, n.tipo_nombre AS concepto, n.valor AS monto
                     FROM novedades n JOIN empleados emp ON emp.id = n.id_empleado
                     WHERE n.id_empresa = :emp AND n.periodo_anio = :a AND n.periodo_mes = :m AND n.aplica_en = :ap
                       AND n.tipo_codigo = '9' AND n.estado = 'activo' AND n.eliminado = false
                       AND n.desembolsado_migrado = false
                       AND n.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :emp)
                       AND ROUND((SELECT COALESCE(SUM(n2.valor), 0) FROM novedades n2
                             WHERE n2.id_empresa = n.id_empresa AND n2.id_empleado = n.id_empleado
                               AND n2.tipo_codigo = n.tipo_codigo AND n2.eliminado = false AND n2.estado = 'activo'
                               AND n2.desembolsado_migrado = false)
                           - (SELECT COALESCE(SUM(ed.monto_pagado), 0) FROM egresos_detalle ed JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                               WHERE ed.tipo_documento = ('PRESTAMO' || n.tipo_codigo) AND ed.id_referencia_documento = n.id_empleado
                                 AND ec.estado != 'anulado' AND ec.eliminado = false AND ed.eliminado = false), 2) > 0
                     ORDER BY emp.nombres_apellidos";
            $st2 = $this->db->prepare($sqlP);
            $st2->execute($p);
            foreach ($st2->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $avisos[] = ['tipo' => 'prestamo', 'empleado' => $r['empleado'], 'concepto' => $r['concepto'], 'monto' => (float) $r['monto']];
            }
        } catch (\Throwable $e) {
            // egresos/nómina no disponible → sin avisos
        }
        return $avisos;
    }

    /**
     * Semanas/quincenas del mes con saldo pendiente, por empleado: su rol MENSUAL no las
     * descuenta (solo resta lo ya pagado) y Egresos no deja pagarlo hasta que se paguen o
     * anulen (EgresoRules::validarNominaParcialMensual). Para el aviso del rol mensual.
     * @return array<int,array{empleado:string,tipo_rol:string,numero_periodo:int,saldo:float}>
     */
    public function getParcialesPendientesPeriodo(int $idEmpresa, int $anio, int $mes): array
    {
        $sql = "SELECT * FROM (
                    SELECT emp.nombres_apellidos AS empleado, c.tipo_rol, c.numero_periodo,
                           ROUND(d.neto - COALESCE((SELECT SUM(ed.monto_pagado)
                                 FROM egresos_detalle ed JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                                 WHERE ed.tipo_documento = 'ROL' AND ed.id_referencia_documento = d.id
                                   AND ec.estado <> 'anulado' AND ec.eliminado = false AND ed.eliminado = false), 0), 2) AS saldo
                    FROM rol_detalle d
                    JOIN rol_cabecera c ON c.id = d.id_rol
                    JOIN empleados emp ON emp.id = d.id_empleado
                    WHERE d.id_empresa = :emp AND c.tipo_rol IN ('SEMANAL','QUINCENA')
                      AND c.periodo_anio = :a AND c.periodo_mes = :m
                      AND c.estado IN ('generado','pagado','contabilizado') AND c.eliminado = false
                      AND c.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :emp)
                      -- Si el mensual ya empezó a pagarse, ya no bloquea: es esa semana/quincena la
                      -- que no se puede pagar (doble pago), y eso lo informa Egresos.
                      AND NOT EXISTS (
                          SELECT 1 FROM rol_detalle dm JOIN rol_cabecera cm ON cm.id = dm.id_rol
                          WHERE dm.id_empresa = d.id_empresa AND dm.id_empleado = d.id_empleado
                            AND cm.tipo_rol = 'MENSUAL' AND cm.periodo_anio = c.periodo_anio AND cm.periodo_mes = c.periodo_mes
                            AND cm.estado <> 'anulado' AND cm.eliminado = false AND cm.tipo_ambiente = c.tipo_ambiente
                            AND (cm.estado = 'pagado' OR EXISTS (
                                SELECT 1 FROM egresos_detalle ed2 JOIN egresos_cabecera ec2 ON ec2.id = ed2.id_egreso
                                WHERE ed2.tipo_documento = 'ROL' AND ed2.id_referencia_documento = dm.id
                                  AND ec2.estado <> 'anulado' AND ec2.eliminado = false AND ed2.eliminado = false)))
                ) t
                WHERE t.saldo > 0
                ORDER BY t.empleado, t.tipo_rol, t.numero_periodo";
        try {
            $st = $this->db->prepare($sql);
            $st->execute([':emp' => $idEmpresa, ':a' => $anio, ':m' => $mes]);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return []; // egresos no disponible → sin aviso
        }
    }

    /** [id_empleado => true] de empleados con rol MENSUAL PAGADO ese período (exclusión semanal/quincena). */
    public function getMensualPagadoMasivo(int $idEmpresa, array $ids, int $anio, int $mes): array
    {
        if (empty($ids)) return [];
        $in = implode(',', array_map('intval', $ids));
        $sql = "SELECT DISTINCT d.id_empleado
                FROM rol_detalle d JOIN rol_cabecera c ON c.id = d.id_rol
                WHERE d.id_empresa = :emp AND d.id_empleado IN ($in)
                  AND c.tipo_rol = 'MENSUAL' AND c.periodo_anio = :a AND c.periodo_mes = :m AND c.eliminado = false
                  AND (
                    c.estado IN ('pagado','contabilizado')
                    OR (SELECT COALESCE(SUM(ed.monto_pagado), 0)
                          FROM egresos_detalle ed JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                         WHERE ed.tipo_documento = 'ROL' AND ec.estado != 'anulado'
                           AND ec.eliminado = false AND ed.eliminado = false
                           AND ed.id_referencia_documento = d.id) > 0
                  )";
        $set = [];
        try {
            $st = $this->db->prepare($sql);
            $st->execute([':emp' => $idEmpresa, ':a' => $anio, ':m' => $mes]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $e) {
                $set[(int) $e] = true;
            }
        } catch (\Throwable $e) {
            // roles/egresos no disponible → sin exclusión
        }
        return $set;
    }

    /**
     * Inserta todas las líneas de detalle en lotes (INSERT multifila) y devuelve el mapa
     * [id_empleado => id_detalle]. $filas: [ ['id_empleado'=>int, 'calc'=>[...]], ... ].
     */
    public function insertDetalleMasivo(int $idRol, int $idEmpresa, array $filas): array
    {
        $map = [];
        $colsModo = $this->colsModalidadEscritura();
        foreach (array_chunk($filas, 500) as $chunk) {
            $vals = [];
            $params = [];
            $i = 0;
            foreach ($chunk as $f) {
                $t = $f['calc'];
                $vals[] = "(:r{$i}, :emp{$i}, :e{$i}, :dias{$i}, :sb{$i}, :ti{$i}, :te{$i}, :ap{$i}, :app{$i}, :ir{$i}, :neto{$i}"
                        . ($colsModo ? ', ' . implode(', ', self::placeholdersModalidad($colsModo, (string) $i)) : '') . ')';
                $params += $this->paramsModalidad($t, (string) $i, $colsModo);
                $params[":r{$i}"] = $idRol;
                $params[":emp{$i}"] = $idEmpresa;
                $params[":e{$i}"] = $f['id_empleado'];
                $params[":dias{$i}"] = $t['dias_trabajados'];
                $params[":sb{$i}"] = $t['sueldo_base'];
                $params[":ti{$i}"] = $t['total_ingresos'];
                $params[":te{$i}"] = $t['total_egresos'];
                $params[":ap{$i}"] = $t['aporte_iess'];
                $params[":app{$i}"] = $t['aporte_patronal'];
                $params[":ir{$i}"] = $t['retencion_renta'] ?? 0;
                $params[":neto{$i}"] = $t['neto'];
                $i++;
            }
            $sql = "INSERT INTO rol_detalle (id_rol, id_empresa, id_empleado, dias_trabajados, sueldo_base,
                        total_ingresos, total_egresos, aporte_iess, aporte_patronal, retencion_renta, neto"
                        . ($colsModo ? ', ' . implode(', ', $colsModo) : '') . ")
                    VALUES " . implode(', ', $vals) . " RETURNING id, id_empleado";
            $st = $this->db->prepare($sql);
            $st->execute($params);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $map[(int) $row['id_empleado']] = (int) $row['id'];
            }
        }
        return $map;
    }

    /**
     * Inserta todos los rubros en lotes (INSERT multifila).
     * $filas: [ ['id_detalle'=>int, 'rubro'=>[...]], ... ].
     */
    public function insertRubrosMasivo(int $idEmpresa, array $filas): void
    {
        foreach (array_chunk($filas, 1000) as $chunk) {
            $vals = [];
            $params = [];
            $i = 0;
            foreach ($chunk as $f) {
                $r = $f['rubro'];
                $vals[] = "(:d{$i}, :emp{$i}, :tipo{$i}, :con{$i}, :cod{$i}, :ori{$i}, :val{$i}, :ai{$i}, :idn{$i})";
                $params[":d{$i}"] = $f['id_detalle'];
                $params[":emp{$i}"] = $idEmpresa;
                $params[":tipo{$i}"] = $r['tipo'];
                $params[":con{$i}"] = $r['concepto'];
                $params[":cod{$i}"] = $r['codigo'] ?? null;
                $params[":ori{$i}"] = $r['origen'];
                $params[":val{$i}"] = $r['valor'];
                $params[":ai{$i}"] = !empty($r['aporta_iess']) ? 'true' : 'false';
                $params[":idn{$i}"] = $r['id_novedad'] ?? null;
                $i++;
            }
            $sql = "INSERT INTO rol_detalle_rubro (id_detalle, id_empresa, tipo, concepto, codigo, origen, valor, aporta_iess, id_novedad)
                    VALUES " . implode(', ', $vals);
            $st = $this->db->prepare($sql);
            $st->execute($params);
        }
    }

    /**
     * Condición SQL "este rol vino migrado del sistema anterior" (rol/quincena insertado por la
     * migración, no vinculado a uno nativo). El sistema anterior ya pagó esos roles: sus líneas
     * NO deben salir como pendientes de pago aunque su egreso no haya quedado enlazado (pagos en
     * lote, egresos sin código ROL_PAGOS/QUINCENA, egresos fuera del rango migrado, etc.).
     * Mismo criterio que `novedades.desembolsado_migrado` para anticipos/préstamos.
     */
    public static function sqlRolMigrado(string $colIdRol, string $colIdEmpresa): string
    {
        return "EXISTS (SELECT 1 FROM migracion_mysql_map mrm
                         WHERE mrm.id_empresa = {$colIdEmpresa} AND mrm.id_destino = {$colIdRol}
                           AND mrm.entidad IN ('roles_pago','quincenas') AND mrm.vinculado = false)";
    }

    /**
     * Monto pagado por cada línea de rol (desde egresos), para saber si un empleado está pagado.
     *
     * Un rol migrado del sistema anterior se trata igual que uno nativo: cuenta solo lo que
     * tenga enlazado desde egresos (los migrados, si `cruzarEgresosConRoles` logró enlazarlos).
     * Antes (02-10-2026) toda línea migrada se daba por pagada por su neto aunque no tuviera
     * egreso; el usuario lo retiró el 08-10-2026 porque dejaba roles "Pagados" sin ninguna
     * referencia de pago que mostrar — si no hay egreso enlazado, debe verse pendiente.
     */
    public function getPagadoPorDetalle(int $idRol): array
    {
        $sql ="SELECT d.id_referencia_documento AS id_detalle, COALESCE(SUM(d.monto_pagado), 0) AS pagado
                FROM egresos_detalle d
                JOIN egresos_cabecera e ON e.id = d.id_egreso
                WHERE d.tipo_documento = 'ROL' AND e.estado != 'anulado' AND e.eliminado = false AND d.eliminado = false
                  AND d.id_referencia_documento IN (SELECT id FROM rol_detalle WHERE id_rol = :r)
                GROUP BY d.id_referencia_documento";
        $map = [];
        try {
            $st = $this->db->prepare($sql);
            $st->execute([':r' => $idRol]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $map[(int) $row['id_detalle']] = (float) $row['pagado'];
            }
        } catch (\Throwable $e) {
            // Si el módulo de egresos aún no está, tratar todo como no pagado.
        }
        return $map;
    }

    /**
     * Egresos que pagan una línea (empleado) del rol, con sus formas de pago: es lo que se
     * muestra en la pestaña «Pago» de la ficha del empleado. Incluye los anulados (marcados
     * con su estado) para que se entienda por qué un pago ya no cuenta; el monto pagado
     * vigente lo decide getPagadoPorDetalle(), no esta lista.
     */
    public function getEgresosPorDetalle(int $idDetalle, int $idEmpresa): array
    {
        $sql = "SELECT e.id, e.numero_egreso, e.establecimiento, e.punto_emision, e.secuencial,
                       e.fecha_emision, e.estado, e.monto_total, e.observaciones, e.created_at,
                       d.monto_pagado, d.numero_documento, d.descripcion,
                       u.nombre AS usuario_nombre,
                       COALESCE(p.razon_social, emp.nombres_apellidos, e.beneficiario_nombre, '') AS pagado_a
                FROM egresos_detalle d
                JOIN egresos_cabecera e ON e.id = d.id_egreso
                LEFT JOIN usuarios u ON u.id = e.created_by
                LEFT JOIN proveedores p ON p.id = e.id_proveedor
                LEFT JOIN empleados emp ON emp.id = e.id_empleado
                WHERE d.tipo_documento = 'ROL' AND d.id_referencia_documento = :det
                  AND d.eliminado = false AND e.eliminado = false AND e.id_empresa = :emp
                ORDER BY e.fecha_emision, e.id";
        try {
            $st = $this->db->prepare($sql);
            $st->execute([':det' => $idDetalle, ':emp' => $idEmpresa]);
            $egresos = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return []; // módulo de egresos ausente
        }
        if (!$egresos) return [];

        $ids = implode(',', array_map(fn($r) => (int) $r['id'], $egresos));
        $pagos = [];
        try {
            $rs = $this->db->query("SELECT ep.id_egreso, ep.monto, ep.referencia, ep.tipo_operacion_bancaria,
                                           ep.numero_cheque, ep.fecha_cobro, ep.estado_cheque,
                                           COALESCE(efc.nombre, 'Forma de pago no disponible') AS forma_pago_nombre,
                                           efc.tipo AS forma_pago_tipo,
                                           be.nombre_banco AS banco_nombre
                                    FROM egresos_pagos ep
                                    LEFT JOIN empresa_formas_pago efc ON efc.id = ep.id_forma_pago
                                    LEFT JOIN bancos_ecuador be ON be.id = efc.id_banco
                                    WHERE ep.id_egreso IN ($ids) AND ep.eliminado = false
                                    ORDER BY ep.id");
            foreach ($rs->fetchAll(PDO::FETCH_ASSOC) as $p) {
                $pagos[(int) $p['id_egreso']][] = $p;
            }
        } catch (\Throwable $e) {
            // sin formas de pago: se muestra solo la cabecera del egreso
        }
        foreach ($egresos as &$e) {
            $e['pagos'] = $pagos[(int) $e['id']] ?? [];
        }
        return $egresos;
    }

    /**
     * Estado de pago de una línea del rol, el mismo en el listado, la ficha y el PDF:
     *   en_contra  neto negativo: no hay nada que pagar (lo debe el empleado).
     *   sin_valor  neto 0 y sin pagos: nada que pagar; se entrega el recibo para firmar.
     *   pendiente / parcial / pagado según lo pagado por egreso.
     * sin_valor y en_contra no congelan la línea (no hubo pago): si el rol cambia, el estado
     * se recalcula.
     */
    public static function estadoPago(float $neto, float $pagado): string
    {
        $neto = round($neto, 2);
        $pagado = round($pagado, 2);
        if ($pagado <= 0) {
            if ($neto < 0) return 'en_contra';
            if ($neto == 0.0) return 'sin_valor';
            return 'pendiente';
        }
        return round($neto - $pagado, 2) <= 0 ? 'pagado' : 'parcial';
    }

    public function getDetalleCompleto(int $idRol, int $idEmpresa): array
    {
        $sql = "SELECT d.*, e.nombres_apellidos, e.identificacion, e.email, e.cargo,
                       {$this->colsModalidadLinea()}
                FROM rol_detalle d JOIN empleados e ON e.id = d.id_empleado
                WHERE d.id_rol = :r AND d.id_empresa = :emp
                ORDER BY e.nombres_apellidos";
        $st = $this->db->prepare($sql);
        $st->execute([':r' => $idRol, ':emp' => $idEmpresa]);
        $detalle = $st->fetchAll(PDO::FETCH_ASSOC);
        if ($detalle) {
            $ids = array_column($detalle, 'id');
            $in = implode(',', array_map('intval', $ids));
            $rub = $this->db->query("SELECT r.*, n.observacion AS novedad_observacion{$this->colRolOrigenNovedad()}
                                      FROM rol_detalle_rubro r
                                      LEFT JOIN novedades n ON n.id = r.id_novedad
                                      WHERE r.id_detalle IN ($in) ORDER BY r.tipo DESC, r.id");
            $rubros = $rub->fetchAll(PDO::FETCH_ASSOC);
            $pagos = $this->getPagadoPorDetalle($idRol);
            foreach ($detalle as &$d) {
                $d['rubros'] = array_values(array_filter($rubros, fn($x) => (int) $x['id_detalle'] === (int) $d['id']));
                $pagado = round((float) ($pagos[(int) $d['id']] ?? 0), 2);
                $neto = round((float) $d['neto'], 2);
                $d['pagado'] = $pagado;
                $d['saldo'] = round($neto - $pagado, 2);
                $d['estado_pago'] = self::estadoPago($neto, $pagado);
            }
        }
        return $detalle;
    }

    /** Una línea (empleado) del rol con sus rubros, para PDF/correo individual. */
    public function getLinea(int $idDetalle, int $idEmpresa): ?array
    {
        $sql = "SELECT d.*, e.nombres_apellidos, e.identificacion, e.email, e.cargo,
                       {$this->colsModalidadLinea()}
                FROM rol_detalle d JOIN empleados e ON e.id = d.id_empleado
                WHERE d.id = :d AND d.id_empresa = :emp";
        $st = $this->db->prepare($sql);
        $st->execute([':d' => $idDetalle, ':emp' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $rub = $this->db->prepare("SELECT r.*, n.observacion AS novedad_observacion{$this->colRolOrigenNovedad()}
                                   FROM rol_detalle_rubro r
                                   LEFT JOIN novedades n ON n.id = r.id_novedad
                                   WHERE r.id_detalle = :d ORDER BY r.tipo DESC, r.id");
        $rub->execute([':d' => $idDetalle]);
        $row['rubros'] = $rub->fetchAll(PDO::FETCH_ASSOC);
        return $row;
    }

    /**
     * Igual que getLinea(), pero busca por (id_rol, id_empleado) en vez de id_detalle:
     * se usa para volver a ubicar la línea de un empleado después de refrescar la
     * corrida, ya que regenerar borra e reinserta rol_detalle con IDs nuevos.
     */
    public function getLineaPorEmpleado(int $idRol, int $idEmpleado, int $idEmpresa): ?array
    {
        $sql = "SELECT d.*, e.nombres_apellidos, e.identificacion, e.email, e.cargo,
                       {$this->colsModalidadLinea()}
                FROM rol_detalle d JOIN empleados e ON e.id = d.id_empleado
                WHERE d.id_rol = :r AND d.id_empleado = :emp2 AND d.id_empresa = :emp";
        $st = $this->db->prepare($sql);
        $st->execute([':r' => $idRol, ':emp2' => $idEmpleado, ':emp' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $rub = $this->db->prepare("SELECT r.*, n.observacion AS novedad_observacion{$this->colRolOrigenNovedad()}
                                   FROM rol_detalle_rubro r
                                   LEFT JOIN novedades n ON n.id = r.id_novedad
                                   WHERE r.id_detalle = :d ORDER BY r.tipo DESC, r.id");
        $rub->execute([':d' => $row['id']]);
        $row['rubros'] = $rub->fetchAll(PDO::FETCH_ASSOC);
        return $row;
    }

    // ─── Lectores para el motor de cálculo ───────────────────────────────────
    public function getEmpleadosActivos(int $idEmpresa, ?string $inicioMes = null, ?string $finMes = null): array
    {
        // periodos_json = TODOS los tramos de empleo que solapan el mes (puede haber
        // reingresos en el mismo mes). Se suman sus días en PHP para prorratear.
        $selPeriodos = 'NULL AS periodos_json';
        if ($inicioMes !== null && $finMes !== null) {
            $selPeriodos = "(SELECT json_agg(json_build_object('i', p.fecha_ingreso, 's', p.fecha_salida) ORDER BY p.fecha_ingreso)
                             FROM empleado_periodos p
                             WHERE p.id_empleado = e.id AND p.eliminado = false
                               AND p.fecha_ingreso <= :fin_mes
                               AND (p.fecha_salida IS NULL OR p.fecha_salida >= :inicio_mes)) AS periodos_json";
        }

        // Vacaciones / desahucio (database/2026-12-14_empleados_vacaciones_desahucio.sql): sin el SQL
        // no se leen y el cálculo los trata como 'provisiona', lo de siempre.
        $selVacDes = $this->columnaExiste('empleados', 'vacaciones') ? ' e.vacaciones, e.desahucio,' : '';

        $sql = "SELECT e.id, e.identificacion, e.nombres_apellidos, e.sueldo_base, e.valor_semanal, e.valor_quincena,
                       e.aporte_personal, e.aporte_patronal, e.aporta_iess, e.fondos_reserva, e.decimo_tercero, e.decimo_cuarto,
                       e.excluir_calculo_ir,{$selVacDes}
                       {$selPeriodos}
                FROM empleados e
                WHERE e.id_empresa = :emp AND e.eliminado = false AND e.estado = 'activo'";
        $params = [':emp' => $idEmpresa];

        // Solo empleados con al menos un período (vigente o cerrado) que solape el
        // rango del rol: sin ningún período registrado que cubra esas fechas, NO
        // se incluye (antes se incluía igual y se asumía "mes completo" sin
        // periodos; eso ya no aplica: hace falta el período para poder calcular).
        if ($inicioMes !== null && $finMes !== null) {
            $sql .= " AND EXISTS (
                SELECT 1 FROM empleado_periodos p
                WHERE p.id_empleado = e.id AND p.eliminado = false
                  AND p.fecha_ingreso <= :fin_mes
                  AND (p.fecha_salida IS NULL OR p.fecha_salida >= :inicio_mes)
            )";
            $params[':inicio_mes'] = $inicioMes;
            $params[':fin_mes'] = $finMes;
        }
        $sql .= " ORDER BY e.nombres_apellidos";
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Empleados activos que quedaron FUERA de getEmpleadosActivos() por no tener
     * ningún período que cubra el rango: en vez de excluirlos en silencio, se usa
     * para avisar al usuario (ficha del empleado → pestaña Periodos).
     */
    public function getEmpleadosActivosSinPeriodo(int $idEmpresa, string $inicioMes, string $finMes): array
    {
        $sql = "SELECT e.id, e.nombres_apellidos, e.identificacion
                FROM empleados e
                WHERE e.id_empresa = :emp AND e.eliminado = false AND e.estado = 'activo'
                  AND NOT EXISTS (
                    SELECT 1 FROM empleado_periodos p
                    WHERE p.id_empleado = e.id AND p.eliminado = false
                      AND p.fecha_ingreso <= :fin_mes
                      AND (p.fecha_salida IS NULL OR p.fecha_salida >= :inicio_mes)
                  )
                  AND NOT EXISTS (
                    -- No avisar si el rol es ANTERIOR al período vigente (el abierto, sin
                    -- fecha_salida) del empleado: si ese período vigente empieza DESPUÉS
                    -- de este mes, el rol es de antes de que el empleado trabajara aquí —
                    -- no es un dato faltante que el usuario deba corregir, es esperado.
                    SELECT 1 FROM empleado_periodos pv
                    WHERE pv.id_empleado = e.id AND pv.eliminado = false
                      AND pv.fecha_salida IS NULL
                      AND pv.fecha_ingreso > :fin_mes2
                  )
                  AND NOT (
                    -- No avisar si el empleado YA SALIÓ antes de este mes: tiene períodos,
                    -- todos cerrados con fecha_salida anterior al inicio del rol (aunque su
                    -- ficha siga en estado 'activo', registrar la salida no lo cambia).
                    EXISTS (SELECT 1 FROM empleado_periodos px
                            WHERE px.id_empleado = e.id AND px.eliminado = false)
                    AND NOT EXISTS (
                        SELECT 1 FROM empleado_periodos py
                        WHERE py.id_empleado = e.id AND py.eliminado = false
                          AND (py.fecha_salida IS NULL OR py.fecha_salida >= :inicio_mes2)
                    )
                  )
                ORDER BY e.nombres_apellidos";
        $st = $this->db->prepare($sql);
        $st->execute([':emp' => $idEmpresa, ':inicio_mes' => $inicioMes, ':fin_mes' => $finMes, ':fin_mes2' => $finMes, ':inicio_mes2' => $inicioMes]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Meses (periodo_anio/mes + tipo_rol) en los que el empleado tiene un rol PAGADO:
     * la corrida está contabilizada/pagada, o su línea recibió pago vía egreso (no anulado).
     * Se usa para impedir editar la fecha de ingreso/salida de un rol ya pagado.
     */
    public function getMesesRolPagado(int $idEmpresa, int $idEmpleado): array
    {
        $sql = "SELECT DISTINCT c.periodo_anio AS anio, c.periodo_mes AS mes, c.tipo_rol
                FROM rol_detalle d
                JOIN rol_cabecera c ON c.id = d.id_rol
                WHERE d.id_empresa = :emp AND d.id_empleado = :e AND c.eliminado = false
                  AND (
                    c.estado IN ('pagado','contabilizado')
                    OR (SELECT COALESCE(SUM(ed.monto_pagado), 0)
                          FROM egresos_detalle ed
                          JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                         WHERE ed.tipo_documento = 'ROL' AND ec.estado != 'anulado'
                           AND ec.eliminado = false AND ed.eliminado = false
                           AND ed.id_referencia_documento = d.id) > 0
                  )";
        $st = $this->db->prepare($sql);
        $st->execute([':emp' => $idEmpresa, ':e' => $idEmpleado]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * ¿El empleado tiene un rol PAGADO para ese tipo y período? (corrida contabilizada/pagada
     * o línea con pago por egreso no anulado). Se usa para bloquear cambios de novedades que
     * afectarían un rol ya pagado.
     */
    public function existeRolPagadoPeriodo(int $idEmpresa, int $idEmpleado, string $tipoRol, int $anio, int $mes): bool
    {
        $sql = "SELECT 1
                FROM rol_detalle d
                JOIN rol_cabecera c ON c.id = d.id_rol
                WHERE d.id_empresa = :emp AND d.id_empleado = :e
                  AND c.tipo_rol = :t AND c.periodo_anio = :a AND c.periodo_mes = :m
                  AND c.eliminado = false
                  AND (
                    c.estado IN ('pagado','contabilizado')
                    OR (SELECT COALESCE(SUM(ed.monto_pagado), 0)
                          FROM egresos_detalle ed
                          JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                         WHERE ed.tipo_documento = 'ROL' AND ec.estado != 'anulado'
                           AND ec.eliminado = false AND ed.eliminado = false
                           AND ed.id_referencia_documento = d.id) > 0
                  )
                LIMIT 1";
        $st = $this->db->prepare($sql);
        $st->execute([':emp' => $idEmpresa, ':e' => $idEmpleado, ':t' => $tipoRol, ':a' => $anio, ':m' => $mes]);
        return (bool) $st->fetchColumn();
    }

    /**
     * [id_empleado => numero_periodo] de los empleados que ya tienen una línea en un rol de
     * QUINCENA vigente (no anulado ni eliminado) del mes, en el ambiente actual de la empresa.
     * Sin `$idsEmpleado`, todos los de ese mes. Para no aceptar además una novedad Quincena
     * (CatalogoNovedades::COD_QUINCENA): se descontaría dos veces.
     */
    public function getEmpleadosConRolQuincena(int $idEmpresa, int $anio, int $mes, array $idsEmpleado = []): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsEmpleado))));
        $filtro = $ids ? ' AND d.id_empleado IN (' . implode(',', $ids) . ')' : '';
        $sql = "SELECT d.id_empleado, MIN(c.numero_periodo) AS numero_periodo
                FROM rol_detalle d
                JOIN rol_cabecera c ON c.id = d.id_rol
                WHERE d.id_empresa = :emp AND c.tipo_rol = 'QUINCENA'
                  AND c.periodo_anio = :a AND c.periodo_mes = :m
                  AND c.eliminado = false AND c.estado <> 'anulado'
                  AND c.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :emp)
                  {$filtro}
                GROUP BY d.id_empleado";
        $st = $this->db->prepare($sql);
        $st->execute([':emp' => $idEmpresa, ':a' => $anio, ':m' => $mes]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id_empleado']] = (int) $r['numero_periodo'];
        }
        return $out;
    }

    /**
     * Empleados con una novedad Quincena (CatalogoNovedades::COD_QUINCENA) activa en el mes,
     * del ambiente actual: [id_empleado => ['empleado' => nombre, 'valor' => suma]]. El rol de
     * QUINCENA los omite (su quincena ya está en Novedades y la descuenta el rol mensual).
     */
    public function getEmpleadosConQuincenaNovedad(int $idEmpresa, int $anio, int $mes): array
    {
        $sql = "SELECT n.id_empleado, emp.nombres_apellidos AS empleado, emp.identificacion, SUM(n.valor) AS valor
                FROM novedades n JOIN empleados emp ON emp.id = n.id_empleado
                WHERE n.id_empresa = :emp AND n.tipo_codigo = :cod
                  AND n.periodo_anio = :a AND n.periodo_mes = :m
                  AND n.estado = 'activo' AND n.eliminado = false
                  AND n.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :emp)
                GROUP BY n.id_empleado, emp.nombres_apellidos, emp.identificacion
                ORDER BY emp.nombres_apellidos";
        try {
            $st = $this->db->prepare($sql);
            $st->execute([':emp' => $idEmpresa, ':cod' => \App\models\CatalogoNovedades::COD_QUINCENA, ':a' => $anio, ':m' => $mes]);
        } catch (\Throwable $e) {
            return []; // novedades no desplegado → nadie se omite
        }
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id_empleado']] = ['empleado' => $r['empleado'], 'identificacion' => $r['identificacion'], 'valor' => (float) $r['valor']];
        }
        return $out;
    }

    /**
     * Roles ABIERTOS del empleado: corridas en estado 'generado' (no pagadas) donde el
     * empleado tiene una línea con saldo pendiente. Se usan para avisar/regenerar al
     * editar datos del empleado que afectan al rol.
     */
    public function getRolesAbiertosEmpleado(int $idEmpresa, int $idEmpleado): array
    {
        $sql = "SELECT c.id, c.tipo_rol, c.periodo_anio, c.periodo_mes, c.estado
                FROM rol_detalle d
                JOIN rol_cabecera c ON c.id = d.id_rol
                WHERE d.id_empresa = :emp AND d.id_empleado = :e
                  AND c.eliminado = false AND c.estado = 'generado'
                  AND ROUND(d.neto - COALESCE((SELECT SUM(ed.monto_pagado)
                          FROM egresos_detalle ed
                          JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                         WHERE ed.tipo_documento = 'ROL' AND ec.estado != 'anulado'
                           AND ec.eliminado = false AND ed.eliminado = false
                           AND ed.id_referencia_documento = d.id), 0), 2) > 0
                ORDER BY c.periodo_anio, c.periodo_mes, c.tipo_rol";
        $st = $this->db->prepare($sql);
        $st->execute([':emp' => $idEmpresa, ':e' => $idEmpleado]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** IDs de roles en estado 'generado' para un período+tipo (para auto-regenerar). */
    public function getRolesAfectados(int $idEmpresa, string $tipoRol, int $anio, int $mes): array
    {
        // 'pagado'/'contabilizado' YA NO se excluyen: el rol mensual sigue siendo
        // corregible después de contabilizarse (base devengado — su asiento se
        // resincroniza solo). 'anulado' sí queda fuera.
        $st = $this->db->prepare("SELECT id FROM {$this->table}
                                  WHERE id_empresa = :emp AND tipo_rol = :t AND periodo_anio = :a AND periodo_mes = :m
                                    AND estado IN ('generado', 'pagado', 'contabilizado') AND eliminado = false
                                    AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :emp)");
        $st->execute([':emp' => $idEmpresa, ':t' => $tipoRol, ':a' => $anio, ':m' => $mes]);
        return array_map('intval', array_column($st->fetchAll(PDO::FETCH_ASSOC), 'id'));
    }

    public function getRubrosFijos(int $idEmpleado, int $idEmpresa): array
    {
        $st = $this->db->prepare("SELECT tipo, nombre, valor, aporta_iess, frecuencia
                                  FROM empleado_rubros_fijos
                                  WHERE id_empleado = :e AND id_empresa = :emp AND eliminado = false");
        $st->execute([':e' => $idEmpleado, ':emp' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Columna de la marca "aporta al IESS" de la novedad para los SELECT. Sin el SQL
     * novedades_aporta_iess.sql aplicado sale NULL, y RolCalculoService usa lo de
     * siempre según el tipo (CatalogoNovedades::aportaIessPorDefecto).
     */
    private function colMarcaIessNovedad(): string
    {
        return $this->columnaExiste('novedades', 'aporta_iess') ? 'aporta_iess' : 'NULL AS aporta_iess';
    }

    /**
     * ", n.id_rol_origen" para los rubros: marca el descuento automático por saldo en contra
     * (RolSaldoContraService), que el asiento cruza contra la cuenta por cobrar al empleado.
     * Sin database/2026-11-27_roles_saldo_en_contra.sql sale NULL.
     */
    private function colRolOrigenNovedad(): string
    {
        return $this->columnaExiste('novedades', 'id_rol_origen') ? ', n.id_rol_origen' : ', NULL AS id_rol_origen';
    }

    /** [id_empleado => neto] de las líneas del rol. */
    public function getNetosDelRol(int $idRol, int $idEmpresa): array
    {
        $st = $this->db->prepare("SELECT id_empleado, neto FROM rol_detalle WHERE id_rol = :r AND id_empresa = :e");
        $st->execute([':r' => $idRol, ':e' => $idEmpresa]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id_empleado']] = round((float) $r['neto'], 2);
        }
        return $out;
    }

    public function getNovedades(int $idEmpresa, int $idEmpleado, int $anio, int $mes, string $aplicaEn): array
    {
        $colIess = $this->colMarcaIessNovedad();
        $st = $this->db->prepare("SELECT id, tipo_codigo, tipo_nombre, valor, motivo_nombre, {$colIess}
                                  FROM novedades
                                  WHERE id_empresa = :emp AND id_empleado = :e AND periodo_anio = :a
                                    AND periodo_mes = :m AND aplica_en = :ap AND estado = 'activo' AND eliminado = false
                                    AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :emp)");
        $st->execute([':emp' => $idEmpresa, ':e' => $idEmpleado, ':a' => $anio, ':m' => $mes, ':ap' => $aplicaEn]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Tarifas del año desde la tabla global 'salarios'. */
    public function getSalario(int $anio): array
    {
        $st = $this->db->prepare("SELECT * FROM salarios WHERE ano = :a AND status = 1 ORDER BY ano DESC LIMIT 1");
        $st->execute([':a' => $anio]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if ($r) return $r;
        // Fallback: el año más reciente disponible.
        $r = $this->db->query("SELECT * FROM salarios WHERE status = 1 ORDER BY ano DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        return $r ?: ['sbu' => 460, 'hora_normal' => 240, 'hora_nocturna' => 25, 'hora_suplementaria' => 50, 'hora_extraordinaria' => 100, 'fondo_reserva' => 8.33];
    }

    /**
     * Neteo del mensual = lo REALMENTE PAGADO al empleado (vía egresos) en sus
     * corridas SEMANAL/QUINCENA del mismo mes. El pago es por empleado, no por corrida.
     */
    public function getPagadoNeteo(int $idEmpresa, int $idEmpleado, int $anio, int $mes): float
    {
        $sql = "SELECT COALESCE(SUM(ed.monto_pagado), 0)
                FROM egresos_detalle ed
                JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                JOIN rol_detalle d ON d.id = ed.id_referencia_documento
                JOIN rol_cabecera c ON c.id = d.id_rol
                WHERE ed.tipo_documento = 'ROL'
                  AND ec.estado != 'anulado' AND ec.eliminado = false AND ed.eliminado = false
                  AND d.id_empresa = :emp AND d.id_empleado = :e
                  AND c.periodo_anio = :a AND c.periodo_mes = :m
                  AND c.tipo_rol IN ('SEMANAL','QUINCENA') AND c.eliminado = false
                  AND c.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :emp)";
        try {
            $st = $this->db->prepare($sql);
            $st->execute([':emp' => $idEmpresa, ':e' => $idEmpleado, ':a' => $anio, ':m' => $mes]);
            return (float) $st->fetchColumn();
        } catch (\Throwable $e) {
            return 0.0; // si el módulo de egresos aún no está disponible
        }
    }
}
