<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

/**
 * Acceso a datos de la carga del estado de cuenta en Conciliación Bancaria
 * (modulos/control-bancario): control_bancario_extractos (archivo), _extracto_lineas (cada línea
 * del banco) y _extracto_cruces (línea ↔ cobro/pago del listado). Sin lógica de negocio: el cruce
 * y la aplicación de la Fecha Banco viven en ControlBancarioExtractoService.
 *
 * Toda consulta filtra por id_empresa y eliminado = false (§4). SQL: database/2026-12-14_control_bancario_extractos.sql.
 */
class ControlBancarioExtractoRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('control_bancario_extractos');
    }

    /** ¿Existen las tablas? (el código no debe romperse si el SQL aún no se aplicó). */
    public function tablasDisponibles(): bool
    {
        return (bool) $this->db->query("SELECT to_regclass('control_bancario_extracto_cruces') IS NOT NULL")->fetchColumn();
    }

    /** Candado transaccional de la cuenta: dos cargas/aplicaciones de la misma cuenta no se pisan (§8). */
    public function lockCuenta(int $idEmpresa, int $idFormaPago): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('cb_extracto:' || :e || ':' || :f))");
        $st->execute([':e' => $idEmpresa, ':f' => $idFormaPago]);
    }

    // ── Extracto (cabecera) ──────────────────────────────────────────────────

    public function crearExtracto(array $d): int
    {
        $sql = "INSERT INTO control_bancario_extractos (
                    id_empresa, id_forma_pago, id_perfil, nombre_archivo, hash_archivo,
                    fecha_desde, fecha_hasta, saldo_inicial_banco, saldo_final_banco,
                    total_creditos, total_debitos, total_lineas, estado, created_by, updated_by
                ) VALUES (
                    :id_empresa, :id_forma_pago, :id_perfil, :nombre_archivo, :hash_archivo,
                    :fecha_desde, :fecha_hasta, :saldo_inicial_banco, :saldo_final_banco,
                    :total_creditos, :total_debitos, :total_lineas, 'borrador', :usuario, :usuario
                ) RETURNING id";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':id_empresa' => $d['id_empresa'],
            ':id_forma_pago' => $d['id_forma_pago'],
            ':id_perfil' => $d['id_perfil'] ?: null,
            ':nombre_archivo' => mb_substr((string) $d['nombre_archivo'], 0, 255),
            ':hash_archivo' => $d['hash_archivo'],
            ':fecha_desde' => $d['fecha_desde'],
            ':fecha_hasta' => $d['fecha_hasta'],
            ':saldo_inicial_banco' => $d['saldo_inicial_banco'],
            ':saldo_final_banco' => $d['saldo_final_banco'],
            ':total_creditos' => $d['total_creditos'],
            ':total_debitos' => $d['total_debitos'],
            ':total_lineas' => $d['total_lineas'],
            ':usuario' => $d['usuario_id'],
        ]);
        return (int) $st->fetchColumn();
    }

    public function getExtracto(int $id, int $idEmpresa): ?array
    {
        $sql = "SELECT x.*, p.nombre_perfil, fp.nombre AS cuenta_nombre,
                       uc.nombre AS creado_por, ua.nombre AS aplicado_por
                FROM control_bancario_extractos x
                LEFT JOIN conciliacion_perfiles p ON p.id = x.id_perfil
                LEFT JOIN empresa_formas_pago fp ON fp.id = x.id_forma_pago
                LEFT JOIN usuarios uc ON uc.id = x.created_by
                LEFT JOIN usuarios ua ON ua.id = x.aplicado_by
                WHERE x.id = :id AND x.id_empresa = :e AND x.eliminado = FALSE";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $id, ':e' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Historial de cargas de la cuenta, la más reciente primero. */
    public function listarExtractos(int $idEmpresa, int $idFormaPago, int $limite = 100): array
    {
        $sql = "SELECT x.id, x.nombre_archivo, x.fecha_desde, x.fecha_hasta, x.total_lineas,
                       x.total_creditos, x.total_debitos, x.saldo_final_banco, x.estado,
                       x.created_at, x.aplicado_at, uc.nombre AS creado_por,
                       (SELECT COUNT(*) FROM control_bancario_extracto_lineas l
                         WHERE l.id_extracto = x.id AND l.eliminado = FALSE
                           AND l.estado IN ('confirmado', 'sugerido')) AS lineas_cruzadas
                FROM control_bancario_extractos x
                LEFT JOIN usuarios uc ON uc.id = x.created_by
                WHERE x.id_empresa = :e AND x.id_forma_pago = :f AND x.eliminado = FALSE
                ORDER BY x.created_at DESC, x.id DESC
                LIMIT " . max(1, $limite);
        $st = $this->db->prepare($sql);
        $st->execute([':e' => $idEmpresa, ':f' => $idFormaPago]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Carga vigente (no anulada) del mismo archivo en la misma cuenta, si la hay. */
    public function getExtractoPorHash(int $idEmpresa, int $idFormaPago, string $hash): ?array
    {
        $sql = "SELECT id, estado, created_at FROM control_bancario_extractos
                WHERE id_empresa = :e AND id_forma_pago = :f AND hash_archivo = :h
                  AND eliminado = FALSE AND estado <> 'anulado'
                ORDER BY id DESC LIMIT 1";
        $st = $this->db->prepare($sql);
        $st->execute([':e' => $idEmpresa, ':f' => $idFormaPago, ':h' => $hash]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function cambiarEstadoExtracto(int $id, int $idEmpresa, string $estado, int $idUsuario): void
    {
        $extra = $estado === 'aplicado'
            ? ', aplicado_at = CURRENT_TIMESTAMP, aplicado_by = :u2'
            : '';
        $sql = "UPDATE control_bancario_extractos
                SET estado = :estado, updated_at = CURRENT_TIMESTAMP, updated_by = :u {$extra}
                WHERE id = :id AND id_empresa = :e AND eliminado = FALSE";
        $params = [':estado' => $estado, ':u' => $idUsuario, ':id' => $id, ':e' => $idEmpresa];
        if ($extra !== '') {
            $params[':u2'] = $idUsuario;
        }
        $this->db->prepare($sql)->execute($params);
    }

    /** Elimina (lógicamente) una carga en borrador con sus líneas y cruces. */
    public function eliminarExtracto(int $id, int $idEmpresa, int $idUsuario): void
    {
        foreach (['control_bancario_extracto_cruces', 'control_bancario_extracto_lineas'] as $tabla) {
            $this->db->prepare("UPDATE {$tabla} SET eliminado = TRUE, deleted_at = CURRENT_TIMESTAMP, deleted_by = :u
                                WHERE id_extracto = :id AND id_empresa = :e AND eliminado = FALSE")
                ->execute([':u' => $idUsuario, ':id' => $id, ':e' => $idEmpresa]);
        }
        $this->db->prepare("UPDATE control_bancario_extractos SET eliminado = TRUE, deleted_at = CURRENT_TIMESTAMP, deleted_by = :u
                            WHERE id = :id AND id_empresa = :e AND eliminado = FALSE")
            ->execute([':u' => $idUsuario, ':id' => $id, ':e' => $idEmpresa]);
    }

    // ── Líneas ───────────────────────────────────────────────────────────────

    public function insertarLinea(array $d): int
    {
        $sql = "INSERT INTO control_bancario_extracto_lineas (
                    id_empresa, id_extracto, orden, fecha, descripcion, referencia, monto, saldo_banco,
                    hash_linea, estado, regla, created_by, updated_by
                ) VALUES (
                    :id_empresa, :id_extracto, :orden, :fecha, :descripcion, :referencia, :monto, :saldo_banco,
                    :hash_linea, :estado, :regla, :usuario, :usuario
                ) RETURNING id";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':id_empresa' => $d['id_empresa'],
            ':id_extracto' => $d['id_extracto'],
            ':orden' => $d['orden'],
            ':fecha' => $d['fecha'],
            ':descripcion' => mb_substr((string) $d['descripcion'], 0, 500),
            ':referencia' => $d['referencia'] !== null ? mb_substr((string) $d['referencia'], 0, 100) : null,
            ':monto' => $d['monto'],
            ':saldo_banco' => $d['saldo_banco'],
            ':hash_linea' => $d['hash_linea'],
            ':estado' => $d['estado'],
            ':regla' => $d['regla'],
            ':usuario' => $d['usuario_id'],
        ]);
        return (int) $st->fetchColumn();
    }

    public function getLineas(int $idExtracto, int $idEmpresa): array
    {
        $sql = "SELECT l.*
                FROM control_bancario_extracto_lineas l
                WHERE l.id_extracto = :x AND l.id_empresa = :e AND l.eliminado = FALSE
                ORDER BY l.orden, l.id";
        $st = $this->db->prepare($sql);
        $st->execute([':x' => $idExtracto, ':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getLinea(int $idLinea, int $idEmpresa): ?array
    {
        $st = $this->db->prepare("SELECT * FROM control_bancario_extracto_lineas
                                  WHERE id = :id AND id_empresa = :e AND eliminado = FALSE");
        $st->execute([':id' => $idLinea, ':e' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function actualizarLinea(int $idLinea, int $idEmpresa, string $estado, ?string $regla, ?string $motivo, int $idUsuario): void
    {
        $sql = "UPDATE control_bancario_extracto_lineas
                SET estado = :estado, regla = :regla, motivo_ignorado = :motivo,
                    updated_at = CURRENT_TIMESTAMP, updated_by = :u
                WHERE id = :id AND id_empresa = :e AND eliminado = FALSE";
        $this->db->prepare($sql)->execute([
            ':estado' => $estado, ':regla' => $regla,
            ':motivo' => $motivo !== null ? mb_substr($motivo, 0, 300) : null,
            ':u' => $idUsuario, ':id' => $idLinea, ':e' => $idEmpresa,
        ]);
    }

    /**
     * Huellas de líneas que ya están en OTRA carga vigente de la misma cuenta (extractos que se
     * solapan): esas líneas se marcan como duplicadas y no se vuelven a cruzar.
     *
     * @param string[] $hashes
     * @return array<string, int> hash => id del extracto donde ya está
     */
    public function hashesEnOtrasCargas(int $idEmpresa, int $idFormaPago, array $hashes, int $idExtractoExcluir = 0): array
    {
        if (!$hashes) {
            return [];
        }
        $in = [];
        $params = [':e' => $idEmpresa, ':f' => $idFormaPago, ':x' => $idExtractoExcluir];
        foreach (array_values(array_unique($hashes)) as $i => $h) {
            $in[] = ":h{$i}";
            $params[":h{$i}"] = $h;
        }
        $sql = "SELECT l.hash_linea, MIN(l.id_extracto) AS id_extracto
                FROM control_bancario_extracto_lineas l
                INNER JOIN control_bancario_extractos x ON x.id = l.id_extracto
                WHERE l.id_empresa = :e AND l.eliminado = FALSE AND l.estado <> 'duplicada'
                  AND x.id_forma_pago = :f AND x.eliminado = FALSE AND x.estado <> 'anulado'
                  AND x.id <> :x
                  AND l.hash_linea IN (" . implode(',', $in) . ")
                GROUP BY l.hash_linea";
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[$r['hash_linea']] = (int) $r['id_extracto'];
        }
        return $out;
    }

    // ── Cruces ───────────────────────────────────────────────────────────────

    public function insertarCruce(int $idEmpresa, int $idExtracto, int $idLinea, string $origenTipo, int $origenId, float $monto, int $idUsuario): int
    {
        $sql = "INSERT INTO control_bancario_extracto_cruces (
                    id_empresa, id_extracto, id_linea, origen_tipo, origen_id, monto, created_by, updated_by
                ) VALUES (:e, :x, :l, :t, :o, :m, :u, :u) RETURNING id";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':e' => $idEmpresa, ':x' => $idExtracto, ':l' => $idLinea,
            ':t' => $origenTipo, ':o' => $origenId, ':m' => $monto, ':u' => $idUsuario,
        ]);
        return (int) $st->fetchColumn();
    }

    public function quitarCrucesLinea(int $idLinea, int $idEmpresa, int $idUsuario): void
    {
        $this->db->prepare("UPDATE control_bancario_extracto_cruces
                            SET eliminado = TRUE, deleted_at = CURRENT_TIMESTAMP, deleted_by = :u
                            WHERE id_linea = :l AND id_empresa = :e AND eliminado = FALSE")
            ->execute([':u' => $idUsuario, ':l' => $idLinea, ':e' => $idEmpresa]);
    }

    /** Cruces vigentes de una carga (con su línea), en el orden de las líneas. */
    public function getCruces(int $idExtracto, int $idEmpresa): array
    {
        $sql = "SELECT c.*, l.fecha AS fecha_linea, l.estado AS estado_linea, l.orden
                FROM control_bancario_extracto_cruces c
                INNER JOIN control_bancario_extracto_lineas l ON l.id = c.id_linea AND l.eliminado = FALSE
                WHERE c.id_extracto = :x AND c.id_empresa = :e AND c.eliminado = FALSE
                ORDER BY l.orden, c.id";
        $st = $this->db->prepare($sql);
        $st->execute([':x' => $idExtracto, ':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Movimientos (origen_tipo:origen_id) ya cruzados en OTRA carga vigente de la cuenta: no se
     * ofrecen de nuevo para que un mismo cobro/pago no quede emparejado con dos líneas del banco.
     *
     * @return array<string, int> "tipo:id" => id del extracto
     */
    public function origenesCruzadosEnOtrasCargas(int $idEmpresa, int $idFormaPago, int $idExtractoExcluir): array
    {
        $sql = "SELECT c.origen_tipo, c.origen_id, MIN(c.id_extracto) AS id_extracto
                FROM control_bancario_extracto_cruces c
                INNER JOIN control_bancario_extractos x ON x.id = c.id_extracto
                INNER JOIN control_bancario_extracto_lineas l ON l.id = c.id_linea
                WHERE c.id_empresa = :e AND c.eliminado = FALSE
                  AND l.eliminado = FALSE AND l.estado IN ('sugerido', 'confirmado')
                  AND x.id_forma_pago = :f AND x.eliminado = FALSE AND x.estado <> 'anulado'
                  AND x.id <> :x
                GROUP BY c.origen_tipo, c.origen_id";
        $st = $this->db->prepare($sql);
        $st->execute([':e' => $idEmpresa, ':f' => $idFormaPago, ':x' => $idExtractoExcluir]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[$r['origen_tipo'] . ':' . $r['origen_id']] = (int) $r['id_extracto'];
        }
        return $out;
    }

    public function marcarCruceAplicado(int $idCruce, int $idEmpresa, ?string $fechaAnterior, bool $teniaClasificacion, int $idUsuario): void
    {
        $this->db->prepare("UPDATE control_bancario_extracto_cruces
                            SET aplicado = TRUE, fecha_banco_anterior = :f, tenia_clasificacion = :t,
                                updated_at = CURRENT_TIMESTAMP, updated_by = :u
                            WHERE id = :id AND id_empresa = :e AND eliminado = FALSE")
            ->execute([
                ':f' => $fechaAnterior, ':t' => $teniaClasificacion ? 'true' : 'false',
                ':u' => $idUsuario, ':id' => $idCruce, ':e' => $idEmpresa,
            ]);
    }

    public function marcarCruceDeshecho(int $idCruce, int $idEmpresa, int $idUsuario): void
    {
        $this->db->prepare("UPDATE control_bancario_extracto_cruces
                            SET aplicado = FALSE, updated_at = CURRENT_TIMESTAMP, updated_by = :u
                            WHERE id = :id AND id_empresa = :e AND eliminado = FALSE")
            ->execute([':u' => $idUsuario, ':id' => $idCruce, ':e' => $idEmpresa]);
    }

    /**
     * Cruces aplicados de OTRA carga posterior sobre los mismos movimientos: si existen, anular
     * esta carga pisaría la Fecha Banco que puso la otra.
     */
    public function cargasPosterioresSobreOrigenes(int $idEmpresa, int $idExtracto): array
    {
        $sql = "SELECT DISTINCT c2.id_extracto
                FROM control_bancario_extracto_cruces c
                INNER JOIN control_bancario_extracto_cruces c2
                        ON c2.origen_tipo = c.origen_tipo AND c2.origen_id = c.origen_id
                       AND c2.id_extracto > c.id_extracto AND c2.eliminado = FALSE AND c2.aplicado = TRUE
                INNER JOIN control_bancario_extractos x2 ON x2.id = c2.id_extracto
                       AND x2.eliminado = FALSE AND x2.estado = 'aplicado'
                WHERE c.id_extracto = :x AND c.id_empresa = :e AND c.eliminado = FALSE AND c.aplicado = TRUE";
        $st = $this->db->prepare($sql);
        $st->execute([':x' => $idExtracto, ':e' => $idEmpresa]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    // ── Fase 2: registrar en el sistema lo que solo está en el banco ─────────

    /** ¿Está aplicada la columna de la fase 2 (documento_creado)? */
    public function registroDisponible(): bool
    {
        return (bool) $this->db->query(
            "SELECT EXISTS (SELECT 1 FROM information_schema.columns
                            WHERE table_name = 'control_bancario_extracto_cruces' AND column_name = 'documento_creado')"
        )->fetchColumn();
    }

    /** Marca el cruce de la línea como «documento registrado desde la carga». */
    public function marcarDocumentoCreado(int $idCruce, int $idEmpresa): void
    {
        $this->db->prepare("UPDATE control_bancario_extracto_cruces SET documento_creado = TRUE
                            WHERE id = :id AND id_empresa = :e")
            ->execute([':id' => $idCruce, ':e' => $idEmpresa]);
    }

    /**
     * Series activas de la empresa que tienen configurado el secuencial del tipo de documento
     * ('Egresos' o 'Ingresos'): sin esa configuración el registro se rechazaría al numerar.
     */
    public function puntosConSecuencial(int $idEmpresa, string $tipoDocumento): array
    {
        $sql = "SELECT p.id,
                       LPAD(REGEXP_REPLACE(e.codigo, '[^0-9]', '', 'g'), 3, '0') AS establecimiento,
                       LPAD(REGEXP_REPLACE(p.codigo_punto, '[^0-9]', '', 'g'), 3, '0') AS punto,
                       COALESCE(p.nombre, '') AS nombre
                FROM empresa_punto_emision p
                JOIN empresa_establecimiento e ON e.id = p.id_establecimiento
                WHERE e.id_empresa = :e AND p.eliminado = FALSE AND e.eliminado = FALSE
                  AND LOWER(COALESCE(p.estado, '')) = 'activo'
                  AND EXISTS (SELECT 1 FROM empresa_secuencial s
                              WHERE s.id_punto_emision = p.id AND s.tipo_documento = :t AND s.eliminado = FALSE)
                ORDER BY 2, 3";
        $st = $this->db->prepare($sql);
        $st->execute([':e' => $idEmpresa, ':t' => $tipoDocumento]);
        return $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Id del pago (egresos_pagos / ingresos_pagos) de la cuenta bancaria dentro del documento
     * recién creado: es el «origen» con el que Conciliación Bancaria ancla cada movimiento.
     */
    public function idPagoDelDocumento(string $tipo, int $idDocumento, int $idFormaPago): ?int
    {
        $sql = $tipo === 'egreso'
            ? "SELECT id FROM egresos_pagos WHERE id_egreso = :d AND id_forma_pago = :f AND COALESCE(eliminado, FALSE) = FALSE ORDER BY id LIMIT 1"
            : "SELECT id FROM ingresos_pagos WHERE id_ingreso = :d AND id_forma_cobro = :f ORDER BY id LIMIT 1";
        $st = $this->db->prepare($sql);
        $st->execute([':d' => $idDocumento, ':f' => $idFormaPago]);
        $id = $st->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /** Proveedores activos de la empresa para el buscador de la ventana Registrar. */
    public function buscarProveedores(int $idEmpresa, string $q, int $limite = 15): array
    {
        $sql = "SELECT id, razon_social, identificacion
                FROM proveedores
                WHERE id_empresa = :e AND eliminado = FALSE
                  AND (:q = '' OR razon_social ILIKE :like1 OR identificacion ILIKE :like2)
                ORDER BY razon_social
                LIMIT {$limite}";
        $st = $this->db->prepare($sql);
        $st->execute([':e' => $idEmpresa, ':q' => $q, ':like1' => '%' . $q . '%', ':like2' => '%' . $q . '%']);
        return $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    public function getProveedor(int $idProveedor, int $idEmpresa): ?array
    {
        $st = $this->db->prepare("SELECT id, razon_social FROM proveedores WHERE id = :id AND id_empresa = :e AND eliminado = FALSE");
        $st->execute([':id' => $idProveedor, ':e' => $idEmpresa]);
        return $st->fetch(\PDO::FETCH_ASSOC) ?: null;
    }
}
