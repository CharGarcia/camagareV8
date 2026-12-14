<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

class PlanCuentaRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('plan_cuentas');
    }

    /**
     * JOIN del centro de costo (alias cc) y el proyecto (alias p) de la cuenta `pc`: el
     * sugerido vigente HOY (por periodo, ver PlanCuentaDimensionRepository). Sin la migración
     * aplicada, el valor fijo antiguo. La consulta debe exponer pc.id y pc.id_empresa.
     */
    private function joinDimensionVigente(): string
    {
        if ($this->tablaExiste(PlanCuentaDimensionRepository::TABLA)) {
            // Centro y proyecto tienen periodos independientes: uno por cada lado.
            $lateral = fn(string $col, string $alias) => "LEFT JOIN LATERAL (
                            SELECT v.{$col} AS id_dim
                            FROM " . PlanCuentaDimensionRepository::TABLA . " v
                            WHERE v.id_cuenta = pc.id AND v.id_empresa = pc.id_empresa AND v.eliminado = false
                              AND v.{$col} IS NOT NULL
                              AND daterange(v.vigente_desde, v.vigente_hasta, '[]') @> CURRENT_DATE
                            ORDER BY v.vigente_desde DESC NULLS LAST, v.id DESC
                            LIMIT 1
                        ) {$alias} ON true";
            return $lateral('id_centro_costo', 'dimcc') . "
                        " . $lateral('id_proyecto', 'dimpr') . "
                        LEFT JOIN centro_costos cc ON cc.id = dimcc.id_dim
                        LEFT JOIN proyectos p ON p.id = dimpr.id_dim";
        }
        return "LEFT JOIN centro_costos cc ON cc.id = pc.id_centro_costos
                        LEFT JOIN proyectos p ON p.id = pc.id_proyecto";
    }

    /**
     * Obtiene el listado de cuentas con filtros y paginación.
     */
    public function getListado(int $idEmpresa, string $buscar, int $page, int $perPage, string $ordenCol, string $ordenDir): array
    {
        $ordenDir = strtoupper($ordenDir) === 'DESC' ? 'DESC' : 'ASC';
        $whitelist = ['codigo', 'nombre', 'nivel', 'status'];
        if (!in_array($ordenCol, $whitelist)) $ordenCol = 'codigo';

        $whereSql = "WHERE pc.id_empresa = :id_empresa AND pc.eliminado = false";
        $params = [':id_empresa' => $idEmpresa];

        if ($buscar !== '') {
            $whereSql .= " AND (pc.codigo ILIKE :buscar OR pc.nombre ILIKE :buscar)";
            $params[':buscar'] = "%{$buscar}%";
        }

        // 1. Total
        $stTotal = $this->db->prepare("SELECT COUNT(*) FROM {$this->table} pc {$whereSql}");
        $stTotal->execute($params);
        $total = (int) $stTotal->fetchColumn();

        // 2. Filas
        $offset = ($page - 1) * $perPage;
        $joinDim = $this->joinDimensionVigente();
        $sqlRows = "SELECT pc.*,
                           cc.nombre as centro_costo_nombre,
                           p.nombre as proyecto_nombre
                    FROM {$this->table} pc
                    {$joinDim}
                    {$whereSql}
                    ORDER BY pc.{$ordenCol} {$ordenDir}, pc.id DESC";
                    
        if ($perPage > 0) {
            $sqlRows .= " LIMIT " . (int)$perPage . " OFFSET " . (int)$offset;
        }

        $st = $this->db->prepare($sqlRows);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);

        return ['rows' => $rows, 'total' => $total];
    }

    public function create(array $data): int
    {
        $sql = "INSERT INTO {$this->table} (
                    id_empresa, id_usuario, id_centro_costos, id_proyecto,
                    codigo, nivel, nombre, codigo_sri,
                    supercias_esf, supercias_eri, supercias_ecp_codigo, supercias_ecp_subcodigo,
                    status, eliminado, created_by, created_at
                ) VALUES (
                    :id_empresa, :id_usuario, :id_centro_costos, :id_proyecto,
                    :codigo, :nivel, :nombre, :codigo_sri,
                    :supercias_esf, :supercias_eri, :supercias_ecp_codigo, :supercias_ecp_subcodigo,
                    :status, false, :created_by, CURRENT_TIMESTAMP
                )";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':id_empresa'   => $data['id_empresa'],
            ':id_usuario'   => $data['id_usuario'],
            ':id_centro_costos' => $data['id_centro_costos'] ?: null,
            ':id_proyecto'  => $data['id_proyecto'] ?: null,
            ':codigo'       => $data['codigo'],
            ':nivel'        => $data['nivel'],
            ':nombre'       => $data['nombre'],
            ':codigo_sri'   => $data['codigo_sri'] ?? null,
            ':supercias_esf' => $data['supercias_esf'] ?? null,
            ':supercias_eri' => $data['supercias_eri'] ?? null,
            ':supercias_ecp_codigo' => $data['supercias_ecp_codigo'] ?? null,
            ':supercias_ecp_subcodigo' => $data['supercias_ecp_subcodigo'] ?? null,
            ':status'       => $data['status'] ?? 1,
            ':created_by'   => $data['created_by']
        ]);
        return $this->lastInsertId();
    }

    public function update(int $id, int $idEmpresa, array $data): bool
    {
        // id_centro_costos / id_proyecto ya no se tocan aquí: el centro o proyecto de la
        // cuenta se maneja por periodo (PlanCuentaDimensionService). Quedan como respaldo.
        $sql = "UPDATE {$this->table} SET
                codigo = :codigo,
                nivel = :nivel,
                nombre = :nombre,
                codigo_sri = :codigo_sri,
                supercias_esf = :supercias_esf,
                supercias_eri = :supercias_eri,
                supercias_ecp_codigo = :supercias_ecp_codigo,
                supercias_ecp_subcodigo = :supercias_ecp_subcodigo,
                status = :status,
                updated_by = :updated_by,
                updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false";
        $st = $this->db->prepare($sql);
        return $st->execute([
            ':codigo'       => $data['codigo'],
            ':nivel'        => $data['nivel'],
            ':nombre'       => $data['nombre'],
            ':codigo_sri'   => $data['codigo_sri'] ?? null,
            ':supercias_esf' => $data['supercias_esf'] ?? null,
            ':supercias_eri' => $data['supercias_eri'] ?? null,
            ':supercias_ecp_codigo' => $data['supercias_ecp_codigo'] ?? null,
            ':supercias_ecp_subcodigo' => $data['supercias_ecp_subcodigo'] ?? null,
            ':status'       => $data['status'] ?? 1,
            ':updated_by'   => $data['updated_by'],
            ':id'           => $id,
            ':id_empresa'   => $idEmpresa
        ]);
    }

    public function delete(int $id, int $idEmpresa, int $idUsuario): bool
    {
        $sql = "UPDATE {$this->table} SET 
                eliminado = true, 
                deleted_by = :id_u,
                deleted_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :id_empresa";
        $st = $this->db->prepare($sql);
        return $st->execute([
            ':id' => $id, 
            ':id_empresa' => $idEmpresa,
            ':id_u' => $idUsuario
        ]);
    }

    public function getDetalleCompleto(int $id, int $idEmpresa): ?array
    {
        $sql = "SELECT pc.*, 
                       u_crea.nombre AS creado_por_nombre,
                       u_act.nombre AS actualizado_por_nombre
                FROM {$this->table} pc
                LEFT JOIN usuarios u_crea ON u_crea.id = pc.created_by
                LEFT JOIN usuarios u_act ON u_act.id = pc.updated_by
                WHERE pc.id = :id AND pc.id_empresa = :id_empresa AND pc.eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $id, ':id_empresa' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Obtiene las cuentas raíz (nivel 1) que faltan por crear.
     */
    public function getFaltantesNivelUno(int $idEmpresa): array
    {
        $sql = "SELECT codigo FROM {$this->table}
                WHERE id_empresa = :id_e AND nivel = '1' AND eliminado = false
                AND codigo IN ('1','2','3','4','5')";
        $st = $this->db->prepare($sql);
        $st->execute([':id_e' => $idEmpresa]);
        $existencia = $st->fetchAll(PDO::FETCH_COLUMN);

        $roots = [
            '1' => 'ACTIVOS',
            '2' => 'PASIVOS',
            '3' => 'PATRIMONIO',
            '4' => 'INGRESOS',
            '5' => 'COSTOS Y GASTOS',
        ];

        $faltantes = [];
        foreach ($roots as $cod => $nom) {
            if (!in_array($cod, $existencia)) {
                $faltantes[] = ['codigo' => $cod, 'nombre' => $nom];
            }
        }
        return $faltantes;
    }

    /**
     * Cuenta cuántas cuentas tiene una empresa.
     */
    public function contarPorEmpresa(int $idEmpresa): int
    {
        $id = (int) $idEmpresa;
        $st = $this->db->prepare("SELECT COUNT(*) FROM {$this->table} WHERE id_empresa = :id_e AND eliminado = false");
        $st->execute([':id_e' => $id]);
        return (int) $st->fetchColumn();
    }

    /**
     * Crea masivamente las 6 cuentas raíz.
     */
    public function crearRaicesIniciales(int $idEmpresa, int $idUsuario): void
    {
        $roots = [
            ['c' => '1', 'n' => 'ACTIVOS'],
            ['c' => '2', 'n' => 'PASIVOS'],
            ['c' => '3', 'n' => 'PATRIMONIO'],
            ['c' => '4', 'n' => 'INGRESOS'],
            ['c' => '5', 'n' => 'COSTOS Y GASTOS'],
        ];
        
        $sql = "INSERT INTO {$this->table} (
                    id_empresa, id_usuario, codigo, nivel, nombre, status, eliminado, created_by, created_at
                ) VALUES (
                    :id_e, :id_u, :cod, '1', :nom, 1, false, :id_u, CURRENT_TIMESTAMP
                )";
        $st = $this->db->prepare($sql);
        
        foreach ($roots as $r) {
            $st->execute([
                ':id_e' => $idEmpresa,
                ':id_u' => $idUsuario,
                ':cod' => $r['c'],
                ':nom' => $r['n']
            ]);
        }
    }

    /**
     * Busca el último código hijo de un padre para autogenerar el siguiente.
     */
    /** Candado de los códigos hijos de una cuenta hasta el fin de la transacción (§8). */
    public function lockCodigoHijo(int $idEmpresa, string $codigoPadre): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('plan_cuenta_hijo:' || :e || ':' || :c))");
        $st->execute([':e' => (string) $idEmpresa, ':c' => $codigoPadre]);
    }

    public function getUltimoCodigoHijo(int $idEmpresa, string $codigoPadre): ?string
    {
        $nivelPadre = count(explode('.', $codigoPadre));
        $nuevoNivel = $nivelPadre + 1;

        $sql = "SELECT codigo FROM {$this->table}
                WHERE id_empresa = :id_e AND eliminado = false
                AND nivel = :nivel
                AND codigo LIKE :prefijo
                ORDER BY codigo DESC LIMIT 1";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':id_e'    => $idEmpresa,
            ':nivel'   => $nuevoNivel,
            ':prefijo' => $codigoPadre . '.%',
        ]);
        return $st->fetchColumn() ?: null;
    }

    /**
     * Verifica si una cuenta tiene subcuentas.
     */
    public function tieneHijos(int $idEmpresa, string $codigo): bool
    {
        $sql = "SELECT COUNT(*) FROM {$this->table}
                WHERE id_empresa = :id_e AND eliminado = false
                AND codigo LIKE :prefijo AND codigo != :c";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':id_e'    => $idEmpresa,
            ':prefijo' => $codigo . '.%',
            ':c'       => $codigo,
        ]);
        return ((int)$st->fetchColumn()) > 0;
    }

    /**
     * Indica si al menos una cuenta de la empresa ya tiene movimientos contables
     * (está referenciada por un detalle de asiento activo del diario). No modifica datos.
     */
    public function tieneCuentasUsadas(int $idEmpresa): bool
    {
        $sql = "SELECT EXISTS (
                    SELECT 1
                    FROM {$this->table} pc
                    INNER JOIN asientos_contables_detalle acd
                            ON acd.id_cuenta_contable = pc.id
                           AND acd.id_empresa = pc.id_empresa
                           AND acd.eliminado = false
                    WHERE pc.id_empresa = :id_e AND pc.eliminado = false
                )";
        $st = $this->db->prepare($sql);
        $st->execute([':id_e' => $idEmpresa]);
        return (bool) $st->fetchColumn();
    }

    /**
     * Indica si una cuenta puntual ya tiene movimientos contables
     * (está referenciada por un detalle de asiento activo del diario).
     */
    public function tieneMovimientos(int $id, int $idEmpresa): bool
    {
        $sql = "SELECT EXISTS (
                    SELECT 1
                    FROM asientos_contables_detalle acd
                    WHERE acd.id_cuenta_contable = :id
                      AND acd.id_empresa = :id_e
                      AND acd.eliminado = false
                )";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $id, ':id_e' => $idEmpresa]);
        return (bool) $st->fetchColumn();
    }

    /**
     * Indica si una cuenta puntual está configurada en Programación Contable
     * (asientos_programados.id_cuenta), es decir, si algún tipo de asiento
     * automático la usa como cuenta de contrapartida.
     */
    public function estaEnProgramacionContable(int $id, int $idEmpresa): bool
    {
        $sql = "SELECT EXISTS (
                    SELECT 1
                    FROM asientos_programados ap
                    WHERE ap.id_cuenta = :id
                      AND ap.id_empresa = :id_e
                      AND ap.eliminado = false
                )";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $id, ':id_e' => $idEmpresa]);
        return (bool) $st->fetchColumn();
    }

    /**
     * Elimina lógicamente solo las cuentas que NO han sido usadas.
     * Una cuenta se conserva si tiene movimientos contables (detalle de asiento activo)
     * o está configurada en Programación Contable (asientos_programados), o si es ancestro
     * (cuenta padre) de una cuenta usada o configurada — para no romper la jerarquía.
     * Todo lo demás (cuentas sin uso ni descendientes usados) se elimina.
     * Devuelve el número de cuentas eliminadas.
     */
    public function eliminarCuentasNoUsadas(int $idEmpresa, int $idUsuario): int
    {
        $sql = "UPDATE {$this->table} pc SET
                    eliminado = true,
                    deleted_by = :id_u,
                    deleted_at = CURRENT_TIMESTAMP
                WHERE pc.id_empresa = :id_e
                  AND pc.eliminado = false
                  AND NOT EXISTS (
                        SELECT 1
                        FROM {$this->table} usada
                        INNER JOIN asientos_contables_detalle acd
                                ON acd.id_cuenta_contable = usada.id
                               AND acd.id_empresa = usada.id_empresa
                               AND acd.eliminado = false
                        WHERE usada.id_empresa = pc.id_empresa
                          AND usada.eliminado = false
                          AND (usada.codigo = pc.codigo OR usada.codigo LIKE pc.codigo || '.%')
                  )
                  -- Configurada en Programación Contable (asientos_programados), ella o una hija:
                  -- mismo criterio que la eliminación individual (estaEnProgramacionContable()).
                  -- Sin esto se borraban cuentas aún sin movimientos pero ya configuradas (p. ej.
                  -- las de retenciones), y cada documento posterior seguía asentando en una
                  -- cuenta eliminada que el balance no suma: descuadre silencioso.
                  AND NOT EXISTS (
                        SELECT 1
                        FROM {$this->table} conf
                        INNER JOIN asientos_programados ap
                                ON ap.id_cuenta = conf.id
                               AND ap.id_empresa = conf.id_empresa
                               AND ap.eliminado = false
                        WHERE conf.id_empresa = pc.id_empresa
                          AND conf.eliminado = false
                          AND (conf.codigo = pc.codigo OR conf.codigo LIKE pc.codigo || '.%')
                  )";
        $st = $this->db->prepare($sql);
        $st->execute([':id_e' => $idEmpresa, ':id_u' => $idUsuario]);
        return $st->rowCount();
    }

    /**
     * Devuelve todas las cuentas de la empresa (activas y eliminadas lógicamente)
     * como mapa codigo => ['id' => int, 'nombre' => string, 'eliminado' => bool].
     * Usado para reparar la jerarquía (detectar y restaurar/crear cuentas padre faltantes).
     */
    /**
     * Cuentas activas de la empresa con sus códigos de entidades de control (SRI / Supercías),
     * indexadas por código. Para completar códigos vacíos desde el plan modelo.
     */
    public function getCodigosControlPorCodigo(int $idEmpresa): array
    {
        $sql = "SELECT id, codigo, nivel, codigo_sri, supercias_esf, supercias_eri, supercias_ecp_codigo, supercias_ecp_subcodigo
                FROM {$this->table} WHERE id_empresa = :id_e AND eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([':id_e' => $idEmpresa]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[(string) $row['codigo']] = $row;
        }
        return $out;
    }

    /** Actualiza solo los códigos de entidades de control de una cuenta (no toca nombre ni estado). */
    public function actualizarCodigosControl(int $id, int $idEmpresa, array $codigos, int $idUsuario): bool
    {
        $sql = "UPDATE {$this->table} SET
                    codigo_sri = :codigo_sri,
                    supercias_esf = :supercias_esf,
                    supercias_eri = :supercias_eri,
                    supercias_ecp_codigo = :supercias_ecp_codigo,
                    supercias_ecp_subcodigo = :supercias_ecp_subcodigo,
                    updated_by = :updated_by,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false";
        $st = $this->db->prepare($sql);
        return $st->execute([
            ':codigo_sri'              => (string) ($codigos['codigo_sri'] ?? ''),
            ':supercias_esf'           => ($codigos['supercias_esf'] ?? '') !== '' ? $codigos['supercias_esf'] : null,
            ':supercias_eri'           => ($codigos['supercias_eri'] ?? '') !== '' ? $codigos['supercias_eri'] : null,
            ':supercias_ecp_codigo'    => ($codigos['supercias_ecp_codigo'] ?? '') !== '' ? $codigos['supercias_ecp_codigo'] : null,
            ':supercias_ecp_subcodigo' => ($codigos['supercias_ecp_subcodigo'] ?? '') !== '' ? $codigos['supercias_ecp_subcodigo'] : null,
            ':updated_by'              => $idUsuario,
            ':id'                      => $id,
            ':id_empresa'              => $idEmpresa,
        ]);
    }

    public function getMapaCodigos(int $idEmpresa): array
    {
        $sql = "SELECT id, codigo, nombre, eliminado FROM {$this->table} WHERE id_empresa = :id_e";
        $st = $this->db->prepare($sql);
        $st->execute([':id_e' => $idEmpresa]);

        $mapa = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $mapa[$row['codigo']] = [
                'id'        => (int) $row['id'],
                'nombre'    => (string) $row['nombre'],
                'eliminado' => (bool) $row['eliminado'],
            ];
        }
        return $mapa;
    }

    /**
     * Indica si la jerarquía del plan está incompleta: existe alguna cuenta activa
     * de nivel > 1 cuyo padre inmediato NO existe activo. Basta verificar el padre
     * inmediato de cada cuenta: si toda la cadena estuviera rota, el eslabón faltante
     * más cercano igual se detecta aquí. No modifica datos.
     */
    public function tieneJerarquiaIncompleta(int $idEmpresa): bool
    {
        $sql = "SELECT EXISTS (
                    SELECT 1 FROM {$this->table} c
                    WHERE c.id_empresa = :id_e
                      AND c.eliminado = false
                      AND c.codigo LIKE '%.%'
                      AND NOT EXISTS (
                            SELECT 1 FROM {$this->table} p
                            WHERE p.id_empresa = c.id_empresa
                              AND p.eliminado = false
                              AND p.codigo = regexp_replace(c.codigo, '\.[^.]+$', '')
                      )
                )";
        $st = $this->db->prepare($sql);
        $st->execute([':id_e' => $idEmpresa]);
        return (bool) $st->fetchColumn();
    }

    /**
     * Restaura (des-elimina) una cuenta previamente eliminada lógicamente.
     */
    public function restaurarCuenta(int $id, int $idEmpresa, int $idUsuario): void
    {
        $sql = "UPDATE {$this->table} SET
                    eliminado = false,
                    updated_by = :id_u,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :id_e";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $id, ':id_e' => $idEmpresa, ':id_u' => $idUsuario]);
    }

    public function findByCodigo(string $codigo, int $idEmpresa): ?array
    {
        $sql = "SELECT id, codigo, nombre FROM {$this->table} WHERE codigo = :codigo AND id_empresa = :id_empresa AND eliminado = false LIMIT 1";
        $st = $this->db->prepare($sql);
        $st->execute([':codigo' => $codigo, ':id_empresa' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Obtiene las cuentas de Nivel 5 (movimiento) para una empresa.
     */
    public function getCuentasMovimiento(int $idEmpresa): array
    {
        $sql = "SELECT id, nombre, codigo, nivel 
                FROM plan_cuentas 
                WHERE id_empresa = ? 
                AND nivel = '5'
                AND eliminado = false 
                ORDER BY codigo ASC";
        $st = $this->db->prepare($sql);
        $st->execute([$idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Cuentas de un nivel específico, opcionalmente acotadas a las hijas de un código padre.
     * Sirve tanto para listar las raíces (nivel 1, sin prefijo) como las cuentas de nivel 4
     * bajo una raíz elegida (prefijo = código de la raíz).
     */
    public function getCuentasPorNivel(int $idEmpresa, string $nivel, ?string $prefijoCodigo = null): array
    {
        $sql = "SELECT id, codigo, nombre FROM {$this->table}
                WHERE id_empresa = :id_e AND eliminado = false AND nivel = :nivel";
        $params = [':id_e' => $idEmpresa, ':nivel' => $nivel];

        if ($prefijoCodigo !== null && $prefijoCodigo !== '') {
            $sql .= " AND codigo LIKE :prefijo";
            $params[':prefijo'] = $prefijoCodigo . '.%';
        }

        $sql .= " ORDER BY codigo ASC";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function searchCuentas(int $idEmpresa, string $q, string $tipo = '', int $limit = 10): array
    {
        $params = [':id_e' => $idEmpresa, ':q' => "%$q%"];
        $whereTipo = "";

        if ($tipo !== '') {
            $tiposMapeados = [
                'activo' => '1',
                'pasivo' => '2',
                'patrimonio' => '3',
                'ingreso' => '4',
            ];

            $partes = array_map('trim', explode(',', strtolower($tipo)));
            $condiciones = [];
            $yaAgregoCostoGasto = false;
            foreach ($partes as $idx => $p) {
                if ($p === 'costo' || $p === 'gasto' || $p === 'costo_gasto') {
                    // Costo y Gasto conviven según el plan de cuentas de cada empresa: unas los
                    // agrupan juntos en la clase 5 (modelo Supercías), otras los separan en 5/6
                    // (plan clásico). Buscar ambos prefijos cubre los dos casos sin excluir cuentas
                    // válidas — antes "gasto" solo mapeaba a 5% y ocultaba las cuentas 6% reales.
                    if (!$yaAgregoCostoGasto) {
                        $condiciones[] = "(codigo LIKE '5%' OR codigo LIKE '6%')";
                        $yaAgregoCostoGasto = true;
                    }
                } elseif (isset($tiposMapeados[$p])) {
                    $prefijo = $tiposMapeados[$p];
                    $paramName = ":pref_{$idx}";
                    $condiciones[] = "codigo LIKE {$paramName}";
                    $params[$paramName] = "{$prefijo}%";
                }
            }
            if (!empty($condiciones)) {
                $whereTipo = " AND (" . implode(" OR ", $condiciones) . ")";
            }
        }

        // Con el centro de costo y el proyecto vigentes hoy, para mostrarlos junto al nombre
        // en los buscadores (se calculan solo sobre las cuentas ya filtradas y limitadas).
        $sql = "SELECT pc.id, pc.codigo, pc.nombre,
                       cc.nombre AS centro_costo_nombre,
                       p.nombre  AS proyecto_nombre
                FROM (
                    SELECT id, id_empresa, codigo, nombre, id_centro_costos, id_proyecto
                    FROM plan_cuentas
                    WHERE id_empresa = :id_e
                    AND nivel = '5'
                    AND (codigo ILIKE :q OR nombre ILIKE :q)
                    AND eliminado = false
                    {$whereTipo}
                    ORDER BY codigo ASC LIMIT " . (int)$limit . "
                ) pc
                " . $this->joinDimensionVigente() . "
                ORDER BY pc.codigo ASC";
        
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
