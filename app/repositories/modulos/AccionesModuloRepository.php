<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

/**
 * Acciones especiales habilitadas a un usuario de nivel 1, o quitadas a un administrador
 * de nivel 2 (clave de AccionesModulo::claveBloqueo()), en una empresa (tabla
 * `usuarios_acciones_permitidas`, ver database/2026-12-21_usuarios_acciones_permitidas.sql).
 * Catálogo: App\Helpers\AccionesModulo.
 *
 * Mientras no se ejecute el SQL, la tabla no existe: las lecturas devuelven vacío
 * (ningún nivel 1 puede, que es lo seguro) en vez de romper.
 */
class AccionesModuloRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('usuarios_acciones_permitidas');
    }

    public function disponible(): bool
    {
        return $this->tablaExiste($this->table);
    }

    /** @return string[] claves guardadas (habilitaciones o bloqueos) del usuario en ese módulo y empresa. */
    public function getHabilitadas(int $idEmpresa, int $idUsuario, string $modulo): array
    {
        if (!$this->disponible()) {
            return [];
        }
        $st = $this->db->prepare(
            "SELECT accion FROM {$this->table}
              WHERE id_empresa = :id_empresa AND id_usuario = :id_usuario
                AND modulo = :modulo AND eliminado = false"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':id_usuario' => $idUsuario, ':modulo' => $modulo]);
        return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Fila vigente con esa clave (habilitación o bloqueo), o null si no hay. */
    public function getHabilitacion(int $idEmpresa, int $idUsuario, string $modulo, string $accion): ?array
    {
        if (!$this->disponible()) {
            return null;
        }
        $st = $this->db->prepare(
            "SELECT * FROM {$this->table}
              WHERE id_empresa = :id_empresa AND id_usuario = :id_usuario
                AND modulo = :modulo AND accion = :accion AND eliminado = false
              LIMIT 1"
        );
        $st->execute([
            ':id_empresa' => $idEmpresa,
            ':id_usuario' => $idUsuario,
            ':modulo'     => $modulo,
            ':accion'     => $accion,
        ]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Serializa los cambios sobre las acciones de un mismo usuario, empresa y módulo (§8). */
    public function lock(int $idEmpresa, int $idUsuario, string $modulo): void
    {
        $st = $this->db->prepare(
            "SELECT pg_advisory_xact_lock(hashtext('acciones_permitidas:' || :id_empresa || ':' || :id_usuario || ':' || :modulo))"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':id_usuario' => $idUsuario, ':modulo' => $modulo]);
    }

    public function crear(int $idEmpresa, int $idUsuario, string $modulo, string $accion, int $idActor): int
    {
        $st = $this->db->prepare(
            "INSERT INTO {$this->table} (id_empresa, id_usuario, modulo, accion, created_at, created_by, eliminado)
             VALUES (:id_empresa, :id_usuario, :modulo, :accion, NOW(), :created_by, false)
             RETURNING id"
        );
        $st->execute([
            ':id_empresa' => $idEmpresa,
            ':id_usuario' => $idUsuario,
            ':modulo'     => $modulo,
            ':accion'     => $accion,
            ':created_by' => $idActor,
        ]);
        return (int) $st->fetchColumn();
    }

    /** Eliminación lógica de la habilitación o del bloqueo. */
    public function eliminar(int $id, int $idEmpresa, int $idActor): bool
    {
        $st = $this->db->prepare(
            "UPDATE {$this->table}
                SET eliminado = true, deleted_at = NOW(), deleted_by = :deleted_by,
                    updated_at = NOW(), updated_by = :updated_by
              WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false"
        );
        $st->execute([':deleted_by' => $idActor, ':updated_by' => $idActor, ':id' => $id, ':id_empresa' => $idEmpresa]);
        return $st->rowCount() > 0;
    }
}
