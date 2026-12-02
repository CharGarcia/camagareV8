<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use App\Helpers\FiltrosBusqueda;
use PDO;

class VacacionRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('vacaciones');
    }

    /**
     * Columnas ordenables del listado: clave `data-sort` de la vista → expresión SQL.
     * Es la whitelist del ORDER BY (OrdenListado::clausula). Las claves antiguas
     * (fecha_desde, fecha_hasta, dias_gozados, periodo_anio) siguen valiendo para las
     * preferencias guardadas.
     */
    public const MAPA_ORDEN = [
        'empleado'       => 'e.nombres_apellidos',
        'identificacion' => 'e.identificacion',
        'desde'          => 'v.fecha_desde',
        'hasta'          => 'v.fecha_hasta',
        'dias'           => 'v.dias_gozados',
        'valor'          => 'v.valor',
        'mes_rol'        => '(COALESCE(v.periodo_anio, 0) * 100 + COALESCE(v.periodo_mes, 0))',
        'estado'         => 'v.estado',
        'usuario'        => 'u.nombre',
        'registro'       => 'v.created_at',
        'id'             => 'v.id',
        'fecha_desde'    => 'v.fecha_desde',
        'fecha_hasta'    => 'v.fecha_hasta',
        'dias_gozados'   => 'v.dias_gozados',
        'periodo_anio'   => 'v.periodo_anio',
    ];

    public function getListado(int $idEmpresa, string $buscar, int $page, int $perPage, string $ordenCol, string $ordenDir, ?int $idUsuarioFiltro = null, array $ordenMulti = []): array
    {
        // Una o varias columnas (Shift+clic), validadas contra MAPA_ORDEN; v.id desempata
        // para que las filas empatadas no bailen entre páginas.
        $ordenMulti = \App\Helpers\OrdenListado::normalizar(
            $ordenMulti !== [] ? $ordenMulti : [['col' => $ordenCol, 'dir' => $ordenDir]]
        );
        $orderBy = \App\Helpers\OrdenListado::clausula($ordenMulti, self::MAPA_ORDEN, 'v.fecha_desde', 'v.id DESC');

        $params = [':id_empresa' => $idEmpresa];
        $where  = $this->getBaseWhere($idEmpresa, 'v', $idUsuarioFiltro);
        if ($idUsuarioFiltro !== null) $params[':id_usuario_filtro'] = $idUsuarioFiltro;
        $where .= " AND v.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)";

        $parsed = FiltrosBusqueda::parsear($buscar);
        if ($parsed['texto_libre'] !== '') {
            // Texto libre: las columnas del listado + lo que identifica la vacación.
            // Decisión del usuario: la columna Estado NO entra en el texto libre; se
            // filtra desde el modal.
            $casosMes = '';
            foreach (\App\models\CatalogoNovedades::MESES as $num => $nombre) {
                $casosMes .= ' WHEN ' . (int) $num . " THEN '" . str_replace("'", "''", $nombre) . "'";
            }
            $condicion = FiltrosBusqueda::condicionTexto(
                [
                    'e.nombres_apellidos',                                  // Empleado
                    'e.identificacion',                                     // Identificación
                    "TO_CHAR(v.fecha_desde, 'DD-MM-YYYY')",                 // Desde (como se muestra)
                    'v.fecha_desde::text',
                    "TO_CHAR(v.fecha_hasta, 'DD-MM-YYYY')",                 // Hasta
                    'v.fecha_hasta::text',
                    'v.dias_gozados::text',                                 // Días
                    'v.valor::text',                                        // Valor
                    'v.observacion',
                    "CONCAT(CASE v.periodo_mes{$casosMes} END, ' ', v.periodo_anio)", // Mes del rol ("Julio 2026")
                    'u.nombre',                                             // Usuario que registró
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
                'empleado'       => 'e.nombres_apellidos',
                'observacion'    => 'v.observacion',
                'identificacion' => 'e.identificacion',
            ],
            'exacto'   => [
                'estado'     => 'v.estado',
                'mes'        => 'v.periodo_mes',
                'anio'       => 'v.periodo_anio',
                'usuario'    => 'v.created_by',
                // afecta_rol:si / afecta_rol:no
                'afecta_rol' => "CASE WHEN COALESCE(v.afecta_rol, false) THEN 'si' ELSE 'no' END",
            ],
            'fecha'    => ['desde' => 'v.fecha_desde', 'hasta' => 'v.fecha_hasta', 'registro' => 'v.created_at'],
            'numerico' => ['dias' => 'v.dias_gozados', 'valor' => 'v.valor', 'dias_derecho' => 'v.dias_derecho'],
        ]);

        $from = "FROM {$this->table} v JOIN empleados e ON e.id = v.id_empleado
                 LEFT JOIN usuarios u ON u.id = v.created_by {$where}";

        $stTotal = $this->db->prepare("SELECT COUNT(*) {$from}");
        $stTotal->execute($params);
        $total = (int) $stTotal->fetchColumn();

        $sql = "SELECT v.*, e.nombres_apellidos AS empleado_nombre, e.identificacion AS empleado_identificacion,
                       u.nombre AS usuario_nombre
                {$from} {$orderBy}";
        if ($perPage > 0) $sql .= ' LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage);
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return ['rows' => $st->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
    }

    /** Años del mes del rol usados por la empresa (select "Año" del modal de filtros). */
    public function getAniosUsados(int $idEmpresa): array
    {
        $st = $this->db->prepare("SELECT DISTINCT periodo_anio FROM {$this->table}
                                  WHERE id_empresa = :id_empresa AND eliminado = false AND periodo_anio IS NOT NULL
                                  ORDER BY periodo_anio DESC");
        $st->execute([':id_empresa' => $idEmpresa]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Usuarios que registraron alguna vacación en la empresa (select "Usuario que registró"). */
    public function getUsuariosConVacaciones(int $idEmpresa): array
    {
        $st = $this->db->prepare("SELECT DISTINCT u.id, u.nombre
                                  FROM {$this->table} v
                                  JOIN usuarios u ON u.id = v.created_by
                                  WHERE v.id_empresa = :id_empresa AND v.eliminado = false
                                  ORDER BY u.nombre");
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create(array $d): int
    {
        $sql = "INSERT INTO {$this->table} (
                    id_empresa, id_empleado, fecha_desde, fecha_hasta, dias_gozados, dias_derecho,
                    valor, periodo_mes, periodo_anio, afecta_rol, observacion, estado, tipo_ambiente,
                    created_by, updated_by, created_at, updated_at, eliminado
                ) VALUES (
                    :id_empresa, :id_empleado, :fecha_desde, :fecha_hasta, :dias_gozados, :dias_derecho,
                    :valor, :periodo_mes, :periodo_anio, :afecta_rol, :observacion, :estado,
                    (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa),
                    :id_u, :id_u, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, false
                )";
        $st = $this->db->prepare($sql);
        $st->execute($this->bind($d));
        return $this->lastInsertId();
    }

    public function update(int $id, int $idEmpresa, array $d): bool
    {
        $sql = "UPDATE {$this->table} SET
                    id_empleado = :id_empleado, fecha_desde = :fecha_desde, fecha_hasta = :fecha_hasta,
                    dias_gozados = :dias_gozados, dias_derecho = :dias_derecho, valor = :valor,
                    periodo_mes = :periodo_mes, periodo_anio = :periodo_anio, afecta_rol = :afecta_rol,
                    observacion = :observacion, estado = :estado, updated_by = :id_u, updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false";
        $st = $this->db->prepare($sql);
        $p = $this->bind($d);
        $p[':id'] = $id;
        unset($p[':id_empresa']);
        $p[':id_empresa'] = $idEmpresa;
        return $st->execute($p);
    }

    private function bind(array $d): array
    {
        return [
            // update() lo reemplaza por el de la sesión, así que puede no venir en $d.
            ':id_empresa'   => $d['id_empresa'] ?? null,
            ':id_empleado'  => (int) $d['id_empleado'],
            ':fecha_desde'  => $d['fecha_desde'],
            ':fecha_hasta'  => $d['fecha_hasta'],
            ':dias_gozados' => (float) $d['dias_gozados'],
            ':dias_derecho' => (float) ($d['dias_derecho'] ?? 15),
            ':valor'        => (float) ($d['valor'] ?? 0),
            ':periodo_mes'  => (int) $d['periodo_mes'],
            ':periodo_anio' => (int) $d['periodo_anio'],
            ':afecta_rol'   => !empty($d['afecta_rol']) ? 'true' : 'false',
            ':observacion'  => $d['observacion'] ?? null,
            ':estado'       => $d['estado'] ?? 'registrado',
            ':id_u'         => $d['id_usuario'],
        ];
    }

    public function deleteLogic(int $id, int $idEmpresa, int $idUsuario): bool
    {
        $st = $this->db->prepare("UPDATE {$this->table} SET eliminado = true, deleted_by = :u, deleted_at = CURRENT_TIMESTAMP
                                  WHERE id = :id AND id_empresa = :emp");
        return $st->execute([':u' => $idUsuario, ':id' => $id, ':emp' => $idEmpresa]);
    }

    public function setEstado(int $id, int $idEmpresa, string $estado, int $idUsuario): bool
    {
        $st = $this->db->prepare("UPDATE {$this->table} SET estado = :e, updated_by = :u, updated_at = CURRENT_TIMESTAMP
                                  WHERE id = :id AND id_empresa = :emp AND eliminado = false");
        return $st->execute([':e' => $estado, ':u' => $idUsuario, ':id' => $id, ':emp' => $idEmpresa]);
    }

    public function getDetalle(int $id, int $idEmpresa): ?array
    {
        $st = $this->db->prepare("SELECT v.*, e.nombres_apellidos AS empleado_nombre, e.identificacion AS empleado_identificacion
                                  FROM {$this->table} v JOIN empleados e ON e.id = v.id_empleado
                                  WHERE v.id = :id AND v.id_empresa = :emp AND v.eliminado = false");
        $st->execute([':id' => $id, ':emp' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // ─── Lectores para el motor ──────────────────────────────────────────────
    public function getEmpleado(int $idEmpleado, int $idEmpresa): ?array
    {
        $st = $this->db->prepare("SELECT id, nombres_apellidos, identificacion, sueldo_base
                                  FROM empleados WHERE id = :id AND id_empresa = :emp AND eliminado = false");
        $st->execute([':id' => $idEmpleado, ':emp' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Fecha de ingreso más reciente del empleado (para antigüedad). */
    public function getFechaIngreso(int $idEmpleado, int $idEmpresa): ?string
    {
        $st = $this->db->prepare("SELECT fecha_ingreso FROM empleado_periodos
                                  WHERE id_empleado = :e AND id_empresa = :emp AND eliminado = false
                                  ORDER BY fecha_ingreso DESC LIMIT 1");
        $st->execute([':e' => $idEmpleado, ':emp' => $idEmpresa]);
        $f = $st->fetchColumn();
        return $f !== false ? (string) $f : null;
    }

    /** Total de días gozados (no anulados) del empleado, excluyendo un registro. */
    public function getDiasGozadosTotal(int $idEmpleado, int $idEmpresa, ?int $excludeId = null): float
    {
        $sql = "SELECT COALESCE(SUM(dias_gozados), 0) FROM {$this->table}
                WHERE id_empleado = :e AND id_empresa = :emp AND eliminado = false AND estado != 'anulado'
                  AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :emp)";
        $p = [':e' => $idEmpleado, ':emp' => $idEmpresa];
        if ($excludeId !== null) { $sql .= " AND id != :id"; $p[':id'] = $excludeId; }
        $st = $this->db->prepare($sql);
        $st->execute($p);
        return (float) $st->fetchColumn();
    }

    /**
     * Días gozados (no anulados) de las vacaciones del empleado que empiezan antes de
     * una fecha. Las del mismo día cuentan como anteriores si son más antiguas que la
     * vacación $excludeId (o todas, si es una vacación nueva); esa nunca cuenta.
     */
    public function getDiasGozadosAntesDe(int $idEmpleado, int $idEmpresa, string $fecha, ?int $excludeId = null): float
    {
        $sql = "SELECT COALESCE(SUM(dias_gozados), 0) FROM {$this->table}
                WHERE id_empleado = :e AND id_empresa = :emp AND eliminado = false AND estado != 'anulado'
                  AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :emp2)
                  AND (fecha_desde < :f1 OR (fecha_desde = :f2 AND (:id1 = 0 OR id < :id2)))";
        $id = (int) ($excludeId ?? 0);
        $p = [':e' => $idEmpleado, ':emp' => $idEmpresa, ':emp2' => $idEmpresa, ':f1' => $fecha, ':f2' => $fecha, ':id1' => $id, ':id2' => $id];
        if ($id > 0) { $sql .= " AND id != :id3"; $p[':id3'] = $id; }
        $st = $this->db->prepare($sql);
        $st->execute($p);
        return (float) $st->fetchColumn();
    }

    /**
     * Vacaciones registradas del empleado, de la más reciente a la más antigua
     * (PDF del detalle de vacaciones). Incluye las anuladas: el PDF las muestra
     * como tales y no las suma en los totales.
     */
    public function getPorEmpleado(int $idEmpleado, int $idEmpresa): array
    {
        $st = $this->db->prepare("SELECT * FROM {$this->table}
                                  WHERE id_empleado = :e AND id_empresa = :emp AND eliminado = false
                                    AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :emp)
                                  ORDER BY fecha_desde DESC, id DESC");
        $st->execute([':e' => $idEmpleado, ':emp' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Valor de vacaciones a incluir en el rol mensual del empleado. */
    public function getValorParaRol(int $idEmpresa, int $idEmpleado, int $anio, int $mes): float
    {
        $st = $this->db->prepare("SELECT COALESCE(SUM(valor), 0) FROM {$this->table}
                                  WHERE id_empresa = :emp AND id_empleado = :e
                                    AND periodo_anio = :a AND periodo_mes = :m
                                    AND afecta_rol = true AND estado != 'anulado' AND eliminado = false
                                    AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :emp)");
        $st->execute([':emp' => $idEmpresa, ':e' => $idEmpleado, ':a' => $anio, ':m' => $mes]);
        return (float) $st->fetchColumn();
    }

    /** [id_empleado => valor de vacaciones que alimenta el rol] para todos los empleados (batch). */
    public function getValorParaRolMasivo(int $idEmpresa, array $ids, int $anio, int $mes): array
    {
        $map = array_fill_keys(array_map('intval', $ids), 0.0);
        if (empty($ids)) return $map;
        $in = implode(',', array_map('intval', $ids));
        $st = $this->db->prepare("SELECT id_empleado, COALESCE(SUM(valor), 0) AS v FROM {$this->table}
                                  WHERE id_empresa = :emp AND id_empleado IN ($in)
                                    AND periodo_anio = :a AND periodo_mes = :m
                                    AND afecta_rol = true AND estado != 'anulado' AND eliminado = false
                                    AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :emp)
                                  GROUP BY id_empleado");
        $st->execute([':emp' => $idEmpresa, ':a' => $anio, ':m' => $mes]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $map[(int) $r['id_empleado']] = (float) $r['v'];
        }
        return $map;
    }

    public function buscarEmpleados(int $idEmpresa, string $q): array
    {
        $st = $this->db->prepare("SELECT id, nombres_apellidos, identificacion FROM empleados
                                  WHERE id_empresa = :emp AND eliminado = false AND estado = 'activo'
                                    AND (nombres_apellidos ILIKE :q OR identificacion ILIKE :q)
                                  ORDER BY nombres_apellidos LIMIT 15");
        $st->execute([':emp' => $idEmpresa, ':q' => '%' . $q . '%']);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
