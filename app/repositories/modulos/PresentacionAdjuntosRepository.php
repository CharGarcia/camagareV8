<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

/**
 * Adjuntos de la presentación anual (Presentación Supercias — Fase 5): informe de auditoría
 * externa y otros anexos en PDF. SQL: database/2026-12-15_presentacion_adjuntos.sql.
 */
class PresentacionAdjuntosRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('ef_presentacion_adjuntos');
    }

    public function tablasListas(): bool
    {
        return $this->tablaExiste('ef_presentacion_adjuntos');
    }

    public function listar(int $idPresentacion, int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT id, tipo, descripcion, nombre_original, archivo_ruta, hash_sha256, tamano, created_at
               FROM ef_presentacion_adjuntos
              " . $this->getBaseWhere($idEmpresa) . " AND id_presentacion = :p
              ORDER BY CASE tipo WHEN 'auditoria_externa' THEN 0 ELSE 1 END, id"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':p' => $idPresentacion]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function get(int $id, int $idEmpresa): ?array
    {
        $st = $this->db->prepare("SELECT * FROM ef_presentacion_adjuntos " . $this->getBaseWhere($idEmpresa) . " AND id = :id");
        $st->execute([':id_empresa' => $idEmpresa, ':id' => $id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    public function crear(int $idEmpresa, int $idPresentacion, string $tipo, ?string $descripcion, string $nombre, string $ruta, string $hash, int $tamano, int $idUsuario): int
    {
        $st = $this->db->prepare(
            "INSERT INTO ef_presentacion_adjuntos
                (id_empresa, id_presentacion, tipo, descripcion, nombre_original, archivo_ruta, hash_sha256, tamano, created_by, updated_by)
             VALUES (:e, :p, :t, :d, :n, :r, :h, :s, :u, :u) RETURNING id"
        );
        $st->bindValue(':e', $idEmpresa, PDO::PARAM_INT);
        $st->bindValue(':p', $idPresentacion, PDO::PARAM_INT);
        $st->bindValue(':t', $tipo);
        $st->bindValue(':d', $descripcion, $descripcion === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $st->bindValue(':n', $nombre);
        $st->bindValue(':r', $ruta);
        $st->bindValue(':h', $hash);
        $st->bindValue(':s', $tamano, PDO::PARAM_INT);
        $st->bindValue(':u', $idUsuario, PDO::PARAM_INT);
        $st->execute();
        return (int) $st->fetchColumn();
    }

    /** Eliminación lógica de un adjunto, o de todos los de un tipo en la presentación. */
    public function eliminar(int $idEmpresa, int $idUsuario, ?int $id, ?int $idPresentacion = null, ?string $tipo = null): int
    {
        $sql = "UPDATE ef_presentacion_adjuntos SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :u
                 WHERE id_empresa = :e AND eliminado = false";
        $params = [':u' => $idUsuario, ':e' => $idEmpresa];
        if ($id !== null) {
            $sql .= ' AND id = :id';
            $params[':id'] = $id;
        } else {
            $sql .= ' AND id_presentacion = :p AND tipo = :t';
            $params[':p'] = $idPresentacion;
            $params[':t'] = $tipo;
        }
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->rowCount();
    }
}
