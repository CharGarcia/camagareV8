<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

/**
 * Foto o PDF del documento físico de una compra (tabla compras_adjuntos).
 * El archivo vive en storage/compras_adjuntos/; aquí solo la fila.
 */
class CompraAdjuntoRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('compras_adjuntos');
    }

    /** Cabecera mínima de la compra para validar empresa, dueño y XML. */
    public function getCompra(int $idCompra, int $idEmpresa): ?array
    {
        $st = $this->db->prepare(
            "SELECT id, created_by, estado,
                    (detalle_xml IS NOT NULL AND btrim(detalle_xml) <> '') AS tiene_xml
               FROM compras_cabecera
              WHERE id = :id AND id_empresa = :e AND eliminado = false
              LIMIT 1"
        );
        $st->execute([':id' => $idCompra, ':e' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function listar(int $idCompra, int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT a.id, a.nombre_original, a.tipo_mime, a.tamano, a.created_at, u.nombre AS subido_por
               FROM compras_adjuntos a
               LEFT JOIN usuarios u ON u.id = a.created_by
              WHERE a.id_compra = :c AND a.id_empresa = :e AND a.eliminado = false
              ORDER BY a.id"
        );
        $st->execute([':c' => $idCompra, ':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function contar(int $idCompra, int $idEmpresa): int
    {
        $st = $this->db->prepare(
            "SELECT COUNT(*) FROM compras_adjuntos
              WHERE id_compra = :c AND id_empresa = :e AND eliminado = false"
        );
        $st->execute([':c' => $idCompra, ':e' => $idEmpresa]);
        return (int) $st->fetchColumn();
    }

    /** Adjunto vigente de una compra vigente (trae created_by de la compra para registros propios). */
    public function getAdjunto(int $id, int $idEmpresa): ?array
    {
        $st = $this->db->prepare(
            "SELECT a.*, c.created_by AS compra_created_by
               FROM compras_adjuntos a
               JOIN compras_cabecera c ON c.id = a.id_compra AND c.id_empresa = a.id_empresa AND c.eliminado = false
              WHERE a.id = :id AND a.id_empresa = :e AND a.eliminado = false
              LIMIT 1"
        );
        $st->execute([':id' => $id, ':e' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function insertar(int $idCompra, int $idEmpresa, string $ruta, string $nombre, string $mime, int $tamano, int $idUsuario): int
    {
        $st = $this->db->prepare(
            "INSERT INTO compras_adjuntos
                    (id_compra, id_empresa, ruta, nombre_original, tipo_mime, tamano, created_by, updated_by, updated_at)
             VALUES (:c, :e, :r, :n, :m, :s, :u, :u, now())
             RETURNING id"
        );
        $st->execute([
            ':c' => $idCompra, ':e' => $idEmpresa, ':r' => $ruta, ':n' => $nombre,
            ':m' => $mime, ':s' => $tamano, ':u' => $idUsuario,
        ]);
        return (int) $st->fetchColumn();
    }

    public function eliminar(int $id, int $idEmpresa, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE compras_adjuntos
                SET eliminado = true, deleted_at = now(), deleted_by = :u, updated_at = now(), updated_by = :u
              WHERE id = :id AND id_empresa = :e AND eliminado = false"
        );
        $st->execute([':u' => $idUsuario, ':id' => $id, ':e' => $idEmpresa]);
    }
}
