<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

/**
 * Diseño del PDF de un documento por empresa (tabla `documentos_personalizacion`, ver
 * database/2026-12-22_documentos_personalizacion.sql). Mientras no se ejecute ese SQL las
 * lecturas devuelven null y el documento sale con el diseño estándar.
 */
class DocumentoPersonalizacionRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('documentos_personalizacion');
    }

    public function disponible(): bool
    {
        return $this->tablaExiste($this->table);
    }

    public function getVigente(int $idEmpresa, string $tipo): ?array
    {
        if (!$this->disponible()) {
            return null;
        }
        $st = $this->db->prepare(
            "SELECT * FROM {$this->table}
              WHERE id_empresa = :id_empresa AND tipo_documento = :tipo AND eliminado = false"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':tipo' => $tipo]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Todos los diseños vigentes de la empresa, con quién y cuándo los cambió por última vez. */
    public function getVigentes(int $idEmpresa): array
    {
        if (!$this->disponible()) {
            return [];
        }
        $st = $this->db->prepare(
            "SELECT d.tipo_documento, d.configuracion, COALESCE(d.updated_at, d.created_at) AS cambiado_at, u.nombre AS cambiado_por
               FROM {$this->table} d
               LEFT JOIN usuarios u ON u.id = COALESCE(d.updated_by, d.created_by)
              WHERE d.id_empresa = :id_empresa AND d.eliminado = false"
        );
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Serializa los guardados de una empresa (§8). Dentro de la transacción del llamador. */
    public function lock(int $idEmpresa, string $tipo): void
    {
        $st = $this->db->prepare(
            "SELECT pg_advisory_xact_lock(hashtext('documento_personalizacion:' || :id_empresa || ':' || :tipo))"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':tipo' => $tipo]);
    }

    public function crear(int $idEmpresa, string $tipo, string $configuracion, int $idActor): int
    {
        $st = $this->db->prepare(
            "INSERT INTO {$this->table} (id_empresa, tipo_documento, configuracion, created_at, created_by, eliminado)
             VALUES (:id_empresa, :tipo, :configuracion, NOW(), :created_by, false)
             RETURNING id"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':tipo' => $tipo, ':configuracion' => $configuracion, ':created_by' => $idActor]);
        return (int) $st->fetchColumn();
    }

    public function actualizar(int $id, int $idEmpresa, string $configuracion, int $idActor): void
    {
        $st = $this->db->prepare(
            "UPDATE {$this->table}
                SET configuracion = :configuracion, updated_at = NOW(), updated_by = :updated_by
              WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false"
        );
        $st->execute([':configuracion' => $configuracion, ':updated_by' => $idActor, ':id' => $id, ':id_empresa' => $idEmpresa]);
    }

    /** Eliminación lógica: el documento vuelve al diseño estándar. */
    public function eliminar(int $id, int $idEmpresa, int $idActor): void
    {
        $st = $this->db->prepare(
            "UPDATE {$this->table}
                SET eliminado = true, deleted_at = NOW(), deleted_by = :deleted_by
              WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false"
        );
        $st->execute([':deleted_by' => $idActor, ':id' => $id, ':id_empresa' => $idEmpresa]);
    }
}
