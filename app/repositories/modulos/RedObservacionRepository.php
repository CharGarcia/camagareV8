<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\core\Database;
use PDO;

/**
 * Observaciones de una Revisión contable de la Red (red_observaciones) y el informe de la tarea
 * (conclusión y publicación en red_tareas). Fase 2, paso 6. Solo acceso a datos.
 */
class RedObservacionRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    public function crear(array $d, int $idUsuario): int
    {
        $st = $this->db->prepare(
            "INSERT INTO red_observaciones (id_tarea, id_empresa, tipo, importancia, ref_tipo, ref_id, ref_origen, ref_etiqueta,
                                            hallazgo, recomendacion, estado, created_by, created_at)
             VALUES (:t, :e, :ti, :im, :rt, :ri, :ro, :re, :h, :r, 'pendiente', :u, now()) RETURNING id"
        );
        $st->execute([':t' => $d['id_tarea'], ':e' => $d['id_empresa'], ':ti' => $d['tipo'], ':im' => $d['importancia'],
                      ':rt' => $d['ref_tipo'], ':ri' => $d['ref_id'], ':ro' => $d['ref_origen'], ':re' => $d['ref_etiqueta'],
                      ':h' => $d['hallazgo'], ':r' => $d['recomendacion'], ':u' => $idUsuario]);
        return (int) $st->fetchColumn();
    }

    /** El autor corrige el texto; una devuelta vuelve a «pendiente». La referencia no cambia. */
    public function actualizar(int $id, array $d, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE red_observaciones
                SET tipo = :ti, importancia = :im, hallazgo = :h, recomendacion = :r, estado = 'pendiente',
                    updated_by = :u, updated_at = now()
              WHERE id = :id AND eliminado = false"
        );
        $st->execute([':ti' => $d['tipo'], ':im' => $d['importancia'], ':h' => $d['hallazgo'], ':r' => $d['recomendacion'],
                      ':u' => $idUsuario, ':id' => $id]);
    }

    public function eliminar(int $id, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE red_observaciones SET eliminado = true, deleted_at = now(), deleted_by = :u, updated_by = :u2, updated_at = now()
              WHERE id = :id AND eliminado = false"
        );
        $st->execute([':u' => $idUsuario, ':u2' => $idUsuario, ':id' => $id]);
    }

    public function decidir(int $id, string $estado, ?string $observacion, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE red_observaciones
                SET estado = :s, observacion_revisor = :o, decidido_por = :u, decidido_at = now(), updated_by = :u2, updated_at = now()
              WHERE id = :id AND eliminado = false"
        );
        $st->execute([':s' => $estado, ':o' => $observacion, ':u' => $idUsuario, ':u2' => $idUsuario, ':id' => $id]);
    }

    public function lock(int $id): ?array
    {
        $st = $this->db->prepare("SELECT * FROM red_observaciones WHERE id = :id AND eliminado = false FOR UPDATE");
        $st->execute([':id' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function getIdTarea(int $id): ?int
    {
        $st = $this->db->prepare("SELECT id_tarea FROM red_observaciones WHERE id = :id AND eliminado = false");
        $st->execute([':id' => $id]);
        $v = $st->fetchColumn();
        return $v === false ? null : (int) $v;
    }

    /** @param string[]|null $estados solo esos estados (null = todas) */
    public function listarDeTarea(int $idTarea, ?array $estados = null): array
    {
        $params = [':t' => $idTarea];
        $filtro = '';
        if ($estados !== null) {
            $in = [];
            foreach (array_values($estados) as $i => $e) {
                $in[] = ':s' . $i;
                $params[':s' . $i] = $e;
            }
            $filtro = ' AND estado IN (' . implode(', ', $in) . ')';
        }
        $st = $this->db->prepare(
            "SELECT * FROM red_observaciones WHERE id_tarea = :t AND eliminado = false{$filtro}
              ORDER BY CASE importancia WHEN 'alta' THEN 1 WHEN 'media' THEN 2 ELSE 3 END,
                       CASE tipo WHEN 'error' THEN 1 WHEN 'riesgo' THEN 2 ELSE 3 END, id"
        );
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array{pendiente:int, devuelta:int, aprobada:int, descartada:int} */
    public function contar(int $idTarea): array
    {
        $n = ['pendiente' => 0, 'devuelta' => 0, 'aprobada' => 0, 'descartada' => 0];
        $st = $this->db->prepare("SELECT estado, COUNT(*) FROM red_observaciones WHERE id_tarea = :t AND eliminado = false GROUP BY estado");
        $st->execute([':t' => $idTarea]);
        foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $e => $c) {
            $n[$e] = (int) $c;
        }
        return $n;
    }

    public function lockTareaObservaciones(int $idTarea): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('red_observacion:' || :t))");
        $st->execute([':t' => (string) $idTarea]);
    }

    /** Conclusión e informe de la tarea. */
    public function getInforme(int $idTarea): ?array
    {
        $st = $this->db->prepare(
            "SELECT id, id_empresa, tipo, estado, periodo_desde, periodo_hasta, conclusion, informe_publicado_at, informe_publicado_by
               FROM red_tareas WHERE id = :t AND eliminado = false"
        );
        $st->execute([':t' => $idTarea]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function guardarConclusion(int $idTarea, string $conclusion, int $idUsuario): void
    {
        $st = $this->db->prepare("UPDATE red_tareas SET conclusion = :c, updated_by = :u, updated_at = now() WHERE id = :t AND eliminado = false");
        $st->execute([':c' => $conclusion, ':u' => $idUsuario, ':t' => $idTarea]);
    }

    public function publicarInforme(int $idTarea, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE red_tareas SET informe_publicado_at = now(), informe_publicado_by = :u, updated_by = :u2, updated_at = now()
              WHERE id = :t AND eliminado = false AND informe_publicado_at IS NULL"
        );
        $st->execute([':u' => $idUsuario, ':u2' => $idUsuario, ':t' => $idTarea]);
    }
}
