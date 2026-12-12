<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;
use Exception;

class OpcionIngresoEgresoRepository extends BaseRepository
{
    /**
     * Cuenta contable que Configuración Contable tiene programada para la opción en cada
     * naturaleza ('opcion_ingreso' / 'opcion_egreso'). Es la que esa pantalla muestra —y la que
     * manda sobre la columna del módulo— con el mismo COALESCE que usa
     * AsientoProgramadoRepository::getReglasOpcionesIngresoEgreso().
     */
    private const SELECT_CUENTAS_PROGRAMADAS = "
                       COALESCE(api.id_cuenta, t.id_cuenta_contable) AS id_cuenta_ingreso,
                       pci.codigo AS cuenta_ingreso_codigo,
                       pci.nombre AS cuenta_ingreso_nombre,
                       COALESCE(ape.id_cuenta, t.id_cuenta_contable) AS id_cuenta_egreso,
                       pce.codigo AS cuenta_egreso_codigo,
                       pce.nombre AS cuenta_egreso_nombre";

    /** Joins que alimentan SELECT_CUENTAS_PROGRAMADAS (placeholders distintos: PDO/pgsql no repite). */
    private const JOIN_CUENTAS_PROGRAMADAS = "
                LEFT JOIN asientos_programados api ON api.id_referencia = t.id
                                                 AND api.tipo_referencia = 'opcion_ingreso'
                                                 AND api.id_empresa = :emp_ap_ing
                                                 AND api.eliminado = false
                LEFT JOIN plan_cuentas pci ON pci.id = COALESCE(api.id_cuenta, t.id_cuenta_contable)
                LEFT JOIN asientos_programados ape ON ape.id_referencia = t.id
                                                 AND ape.tipo_referencia = 'opcion_egreso'
                                                 AND ape.id_empresa = :emp_ap_egr
                                                 AND ape.eliminado = false
                LEFT JOIN plan_cuentas pce ON pce.id = COALESCE(ape.id_cuenta, t.id_cuenta_contable)";

    public function __construct()
    {
        parent::__construct('empresa_opciones_ingreso_egreso');
        $this->runMigrations();
    }

    private function runMigrations(): void
    {
        try {
            $q = $this->db->query("SELECT 1 FROM information_schema.tables WHERE table_name = 'empresa_opciones_ingreso_egreso'");
            if (!$q->fetch()) {
                $sql = "
                    CREATE TABLE empresa_opciones_ingreso_egreso (
                        id SERIAL PRIMARY KEY,
                        id_empresa INT NOT NULL,
                        nombre VARCHAR(200) NOT NULL,
                        aplica_ingresos BOOLEAN DEFAULT FALSE,
                        aplica_egresos BOOLEAN DEFAULT FALSE,
                        comportamiento VARCHAR(50) DEFAULT 'GENERAL',
                        id_cuenta_contable INT NULL REFERENCES plan_cuentas(id) ON DELETE SET NULL,
                        estado VARCHAR(20) DEFAULT 'ACTIVO',
                        tipo_cuenta_contable VARCHAR(50) NULL,

                        eliminado BOOLEAN DEFAULT FALSE,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        deleted_at TIMESTAMP NULL,
                        created_by INT NULL,
                        updated_by INT NULL,
                        deleted_by INT NULL
                    );
                    CREATE INDEX idx_opciones_ingreso_egreso_empresa ON empresa_opciones_ingreso_egreso(id_empresa, eliminado);
                ";
                $this->db->exec($sql);
            } else {
                // Inyectar columna comportamineto si no existe
                $check = $this->db->query("SELECT column_name FROM information_schema.columns WHERE table_name = 'empresa_opciones_ingreso_egreso' AND column_name = 'comportamiento'");
                if (!$check->fetch()) {
                    $this->db->exec("ALTER TABLE empresa_opciones_ingreso_egreso ADD COLUMN comportamiento VARCHAR(50) DEFAULT 'GENERAL'");
                }

                // Inyectar columna tipo_cuenta_contable si no existe (filtro opcional del buscador
                // de cuentas: CSV de activo/pasivo/patrimonio/ingreso/costo/gasto; vacío = sin restricción)
                $checkTc = $this->db->query("SELECT column_name FROM information_schema.columns WHERE table_name = 'empresa_opciones_ingreso_egreso' AND column_name = 'tipo_cuenta_contable'");
                if (!$checkTc->fetch()) {
                    $this->db->exec("ALTER TABLE empresa_opciones_ingreso_egreso ADD COLUMN tipo_cuenta_contable VARCHAR(50) NULL");
                }
            }
        } catch (Exception $e) {
            // Silent catch for runtime safety
        }
    }

    public function getListado(int $idEmpresa, string $buscar = '', int $page = 1, int $perPage = 20, string $ordenCol = 'nombre', string $ordenDir = 'ASC'): array
    {
        $offset = ($page - 1) * $perPage;
        $params = [':id_empresa' => $idEmpresa];

        $where = "WHERE t.id_empresa = :id_empresa AND t.eliminado = FALSE";

        // Buscador estándar (FiltrosModal). La cuenta se busca en la columna del concepto y en
        // sus asientos programados de ingreso y egreso (lo que muestra el listado para los
        // conceptos libres); las cuentas "oficiales" de un módulo se resuelven en el Service.
        $cuentas = "CONCAT_WS(' ', pc.codigo, pc.nombre, pci.codigo, pci.nombre, pce.codigo, pce.nombre)";
        $parsed = \App\Helpers\FiltrosBusqueda::parsear($buscar);
        if ($parsed['texto_libre'] !== '') {
            $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(['t.nombre', $cuentas], $parsed['texto_libre'], $params, 'tl');
            if ($condicion !== '') {
                $where .= " AND {$condicion}";
            }
        }
        \App\Helpers\FiltrosBusqueda::aplicarFiltros($where, $params, $parsed['filtros'], [
            'texto'  => ['nombre' => 't.nombre', 'cuenta' => $cuentas],
            'exacto' => [
                'estado'          => 'UPPER(t.estado)',
                'aplica_ingresos' => 'COALESCE(t.aplica_ingresos, false)',
                'aplica_egresos'  => 'COALESCE(t.aplica_egresos, false)',
            ],
        ]);

        $sqlCount = "SELECT COUNT(*)
                     FROM empresa_opciones_ingreso_egreso t
                     LEFT JOIN plan_cuentas pc ON t.id_cuenta_contable = pc.id
                     " . self::JOIN_CUENTAS_PROGRAMADAS . "
                     $where";
        $stCount = $this->db->prepare($sqlCount);
        $stCount->execute($params + [':emp_ap_ing' => $idEmpresa, ':emp_ap_egr' => $idEmpresa]);
        $total = (int) $stCount->fetchColumn();

        $validCols = ['id', 'nombre', 'aplica_ingresos', 'aplica_egresos', 'estado', 'created_at'];
        if (!in_array($ordenCol, $validCols)) {
            $ordenCol = 'nombre';
        }
        $ordenDir = strtoupper($ordenDir) === 'DESC' ? 'DESC' : 'ASC';

        $sql = "SELECT t.*,
                       pc.codigo AS cuenta_codigo,
                       pc.nombre AS cuenta_nombre,
                       " . self::SELECT_CUENTAS_PROGRAMADAS . "
                FROM empresa_opciones_ingreso_egreso t
                LEFT JOIN plan_cuentas pc ON t.id_cuenta_contable = pc.id
                " . self::JOIN_CUENTAS_PROGRAMADAS . "
                $where
                ORDER BY t.$ordenCol $ordenDir, t.id DESC
                LIMIT :limit OFFSET :offset";

        $st = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $st->bindValue($key, $val);
        }
        $st->bindValue(':emp_ap_ing', $idEmpresa, PDO::PARAM_INT);
        $st->bindValue(':emp_ap_egr', $idEmpresa, PDO::PARAM_INT);
        $st->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $st->bindValue(':offset', $offset, PDO::PARAM_INT);
        $st->execute();
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);

        return ['rows' => $rows, 'total' => $total];
    }

    public function getById(int $id, int $idEmpresa): ?array
    {
        $sql = "SELECT t.*,
                       pc.codigo AS cuenta_codigo,
                       pc.nombre AS cuenta_nombre,
                       " . self::SELECT_CUENTAS_PROGRAMADAS . "
                FROM empresa_opciones_ingreso_egreso t
                LEFT JOIN plan_cuentas pc ON t.id_cuenta_contable = pc.id
                " . self::JOIN_CUENTAS_PROGRAMADAS . "
                WHERE t.id = :id AND t.id_empresa = :id_empresa AND t.eliminado = FALSE";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':id'          => $id,
            ':id_empresa'  => $idEmpresa,
            ':emp_ap_ing'  => $idEmpresa,
            ':emp_ap_egr'  => $idEmpresa
        ]);
        $res = $st->fetch(PDO::FETCH_ASSOC);
        return $res ?: null;
    }

    public function create(array $data): int
    {
        $sql = "INSERT INTO empresa_opciones_ingreso_egreso (
                    id_empresa, nombre, aplica_ingresos, aplica_egresos, comportamiento, id_cuenta_contable, estado, tipo_cuenta_contable, created_by
                ) VALUES (
                    :id_empresa, :nombre, :ingresos, :egresos, :comp, :id_cuenta, :estado, :tipo_cuenta, :usr
                ) RETURNING id";

        $st = $this->db->prepare($sql);
        $st->execute([
            ':id_empresa' => (int) $data['id_empresa'],
            ':nombre'     => trim($data['nombre']),
            ':ingresos'   => !empty($data['aplica_ingresos']) ? 'true' : 'false',
            ':egresos'    => !empty($data['aplica_egresos']) ? 'true' : 'false',
            ':comp'       => $data['comportamiento'] ?? 'GENERAL',
            ':id_cuenta'  => !empty($data['id_cuenta_contable']) ? (int)$data['id_cuenta_contable'] : null,
            ':estado'     => $data['estado'] ?? 'ACTIVO',
            ':tipo_cuenta' => !empty($data['tipo_cuenta_contable']) ? $data['tipo_cuenta_contable'] : null,
            ':usr'        => (int)$data['id_usuario']
        ]);
        return (int)$st->fetchColumn();
    }

    public function update(int $id, int $idEmpresa, array $data): bool
    {
        $sql = "UPDATE empresa_opciones_ingreso_egreso SET
                    nombre = :nombre,
                    aplica_ingresos = :ingresos,
                    aplica_egresos = :egresos,
                    comportamiento = :comp,
                    id_cuenta_contable = :id_cuenta,
                    estado = :estado,
                    tipo_cuenta_contable = :tipo_cuenta,
                    updated_by = :usr,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :id_empresa AND eliminado = FALSE";

        $st = $this->db->prepare($sql);
        return $st->execute([
            ':nombre'     => trim($data['nombre']),
            ':ingresos'   => !empty($data['aplica_ingresos']) ? 'true' : 'false',
            ':egresos'    => !empty($data['aplica_egresos']) ? 'true' : 'false',
            ':comp'       => $data['comportamiento'] ?? 'GENERAL',
            ':id_cuenta'  => !empty($data['id_cuenta_contable']) ? (int)$data['id_cuenta_contable'] : null,
            ':estado'     => $data['estado'] ?? 'ACTIVO',
            ':tipo_cuenta' => !empty($data['tipo_cuenta_contable']) ? $data['tipo_cuenta_contable'] : null,
            ':usr'        => (int)$data['id_usuario'],
            ':id'         => $id,
            ':id_empresa' => $idEmpresa
        ]);
    }

    /**
     * Actualiza únicamente la cuenta contable asignada a una opción.
     * Usado desde Configuración Contable para sincronizar la cuenta de la opción.
     */
    public function updateCuentaContable(int $id, int $idEmpresa, ?int $idCuenta, int $idUsuario): bool
    {
        $sql = "UPDATE empresa_opciones_ingreso_egreso SET
                    id_cuenta_contable = :id_cuenta,
                    updated_by = :usr,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :id_empresa AND eliminado = FALSE";
        $st = $this->db->prepare($sql);
        return $st->execute([
            ':id_cuenta'  => $idCuenta !== null && $idCuenta > 0 ? $idCuenta : null,
            ':usr'        => $idUsuario,
            ':id'         => $id,
            ':id_empresa' => $idEmpresa
        ]);
    }

    public function logicalDelete(int $id, int $idEmpresa, int $idUsuario): bool
    {
        $sql = "UPDATE empresa_opciones_ingreso_egreso SET
                    eliminado = TRUE,
                    deleted_by = :usr,
                    deleted_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :id_empresa";
        $st = $this->db->prepare($sql);
        return $st->execute([
            ':usr' => $idUsuario,
            ':id' => $id,
            ':id_empresa' => $idEmpresa
        ]);
    }

    public function estaUsado(int $id, int $idEmpresa): bool
    {
        // 1. Verificar en ingresos_cabecera
        $sqlIng = "SELECT COUNT(*) FROM ingresos_cabecera 
                   WHERE id_ingreso_concepto = :id 
                     AND id_empresa = :id_empresa 
                     AND eliminado = FALSE";
        $stIng = $this->db->prepare($sqlIng);
        $stIng->execute([':id' => $id, ':id_empresa' => $idEmpresa]);
        if ((int)$stIng->fetchColumn() > 0) {
            return true;
        }

        // 2. Verificar en egresos_cabecera
        $sqlEgr = "SELECT COUNT(*) FROM egresos_cabecera 
                   WHERE id_egreso_concepto = :id 
                     AND id_empresa = :id_empresa 
                     AND eliminado = FALSE";
        $stEgr = $this->db->prepare($sqlEgr);
        $stEgr->execute([':id' => $id, ':id_empresa' => $idEmpresa]);
        if ((int)$stEgr->fetchColumn() > 0) {
            return true;
        }

        return false;
    }

    /**
     * Conceptos sin cuenta contable que ya usan ingresos/egresos vigentes (un concepto que nadie usa
     * no deja ningún asiento pendiente). Activos e inactivos (`activo`): un inactivo sigue
     * necesitando cuenta (AsientoBuilderService no filtra por estado), pero Configuración Contable
     * solo lista los activos — el aviso de la sincronización lo manda a configurar en este módulo.
     * Misma lectura de la cuenta que el resto del sistema: COALESCE(asientos_programados, columna).
     * Los documentos con fecha en un período contable cerrado no cuentan: no se contabilizan.
     *
     * @return array<int, array{nombre:string, comportamiento:?string, activo:bool}>
     */
    public function getUsadosSinCuenta(int $idEmpresa): array
    {
        $abiertoI = 'NOT ' . PeriodosContablesRepository::sqlEnPeriodoCerrado('i.fecha_emision', 'i.id_empresa');
        $abiertoE = 'NOT ' . PeriodosContablesRepository::sqlEnPeriodoCerrado('e.fecha_emision', 'e.id_empresa');
        $sql = "SELECT DISTINCT o.nombre, o.comportamiento,
                       (UPPER(COALESCE(o.estado, 'ACTIVO')) = 'ACTIVO') AS activo
                  FROM empresa_opciones_ingreso_egreso o
                  LEFT JOIN asientos_programados ap
                         ON ap.id_referencia   = o.id
                        AND ap.tipo_referencia IN ('opcion_ingreso', 'opcion_egreso')
                        AND ap.id_empresa      = o.id_empresa
                        AND ap.eliminado       = false
                 WHERE o.id_empresa = :id_empresa AND o.eliminado = false
                   AND COALESCE(ap.id_cuenta, o.id_cuenta_contable) IS NULL
                   AND (EXISTS (SELECT 1 FROM ingresos_cabecera i
                                WHERE i.id_ingreso_concepto = o.id AND i.id_empresa = o.id_empresa AND i.eliminado = false
                                  AND {$abiertoI})
                        OR EXISTS (SELECT 1 FROM egresos_cabecera e
                                   WHERE e.id_egreso_concepto = o.id AND e.id_empresa = o.id_empresa AND e.eliminado = false
                                     AND {$abiertoE}))
                 ORDER BY o.nombre";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return array_map(fn($r) => [
            'nombre'         => (string) $r['nombre'],
            'comportamiento' => $r['comportamiento'],
            'activo'         => (bool) $r['activo'],
        ], $st->fetchAll(PDO::FETCH_ASSOC));
    }
}
