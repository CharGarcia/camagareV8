<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

/**
 * Red Contable — la Red activada por cada empresa (tabla empresas_red).
 *
 * Una fila vigente (eliminado = false) por empresa. Desactivar la Red no borra la
 * fila: pone activo = false y conserva el seudónimo, que no se reutiliza nunca.
 */
class RedEmpresaRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('empresas_red');
    }

    /** Candado de la configuración de la Red de una empresa (dentro de la transacción del llamador). */
    public function lockEmpresa(int $idEmpresa): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('empresas_red:' || :e))");
        $st->execute([':e' => (string) $idEmpresa]);
    }

    /** Candado global para generar seudónimos sin choques. */
    public function lockSeudonimos(): void
    {
        $this->db->query("SELECT pg_advisory_xact_lock(hashtext('empresas_red:seudonimo'))");
    }

    /** Fila vigente de la empresa (activa o no), o null si nunca activó la Red. */
    public function getPorEmpresa(int $idEmpresa): ?array
    {
        $st = $this->db->prepare(
            "SELECT er.*, u.nombre AS aceptado_por_nombre
               FROM empresas_red er
               LEFT JOIN usuarios u ON u.id = er.aceptado_por
              WHERE er.id_empresa = :e AND er.eliminado = false
              LIMIT 1"
        );
        $st->execute([':e' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $row['activo']   = \App\Helpers\Booleano::es($row['activo']);
        $row['trabajos'] = json_decode((string) ($row['trabajos'] ?? '[]'), true) ?: [];
        return $row;
    }

    public function existeSeudonimo(string $seudonimo): bool
    {
        $st = $this->db->prepare("SELECT 1 FROM empresas_red WHERE seudonimo = :s LIMIT 1");
        $st->execute([':s' => $seudonimo]);
        return (bool) $st->fetchColumn();
    }

    public function insertar(array $d): int
    {
        $st = $this->db->prepare(
            "INSERT INTO empresas_red
                (id_empresa, activo, seudonimo, trabajos, terminos_version, aceptado_por, aceptado_at, aceptado_ip, created_by, updated_by, updated_at)
             VALUES
                (:e, true, :s, CAST(:t AS jsonb), :v, :u, now(), :ip, :u, :u, now())
             RETURNING id"
        );
        $st->execute([
            ':e'  => $d['id_empresa'],
            ':s'  => $d['seudonimo'],
            ':t'  => json_encode(array_values($d['trabajos'])),
            ':v'  => $d['terminos_version'],
            ':u'  => $d['id_usuario'],
            ':ip' => $d['ip'],
        ]);
        return (int) $st->fetchColumn();
    }

    /** Reactiva la Red con una nueva aceptación de términos. */
    public function reactivar(int $id, array $trabajos, string $version, int $idUsuario, ?string $ip): void
    {
        $st = $this->db->prepare(
            "UPDATE empresas_red
                SET activo = true, trabajos = CAST(:t AS jsonb), terminos_version = :v,
                    aceptado_por = :u, aceptado_at = now(), aceptado_ip = :ip,
                    updated_by = :u, updated_at = now()
              WHERE id = :id AND eliminado = false"
        );
        $st->execute([':t' => json_encode(array_values($trabajos)), ':v' => $version, ':u' => $idUsuario, ':ip' => $ip, ':id' => $id]);
    }

    public function actualizarTrabajos(int $id, array $trabajos, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE empresas_red SET trabajos = CAST(:t AS jsonb), updated_by = :u, updated_at = now()
              WHERE id = :id AND eliminado = false"
        );
        $st->execute([':t' => json_encode(array_values($trabajos)), ':u' => $idUsuario, ':id' => $id]);
    }

    public function desactivar(int $id, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE empresas_red SET activo = false, updated_by = :u, updated_at = now()
              WHERE id = :id AND eliminado = false"
        );
        $st->execute([':u' => $idUsuario, ':id' => $id]);
    }
}
