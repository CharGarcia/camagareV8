<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

/**
 * Red Contable — modo tarea: el miembro entra a la empresa de una tarea suya.
 *
 * Una sola consulta decide si la tarea se puede trabajar (§6.1 del diseño): asignada a
 * él, en un estado trabajable, con acceso vigente, la empresa activa (CLAUDE.md §6,
 * mismo criterio que los endpoints públicos) y con la Red activa para ese trabajo, y el
 * miembro activo. Si algo falla, la tarea "no existe" para el modo tarea.
 */
class RedModoTareaRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('red_tareas');
    }

    /**
     * @param string[] $estados estados trabajables
     */
    public function getTrabajable(int $idTarea, int $idUsuario, array $estados, bool $bloquear = false): ?array
    {
        $params = [':t' => $idTarea, ':u' => $idUsuario];
        $in = [];
        foreach (array_values($estados) as $i => $s) {
            $in[] = ':s' . $i;
            $params[':s' . $i] = $s;
        }
        $st = $this->db->prepare(
            "SELECT t.id, t.id_empresa, t.tipo, t.estado, t.acceso_hasta, t.id_contador,
                    e.ruc AS empresa_ruc, r.seudonimo,
                    c.id AS id_miembro, c.cedula AS miembro_cedula, e.ruc_contador,
                    EXISTS (SELECT 1 FROM empresa_asignada ea WHERE ea.id_usuario = c.id_usuario AND ea.id_empresa = t.id_empresa) AS empresa_asignada
               FROM red_tareas t
               JOIN red_contadores c ON c.id = t.id_contador
                                    AND c.id_usuario = :u AND c.estado = 'aprobado' AND c.eliminado = false
               JOIN empresas e ON e.id = t.id_empresa AND e.estado = '1' AND e.eliminado = false
               JOIN empresas_red r ON r.id_empresa = t.id_empresa AND r.eliminado = false AND r.activo = true
                                  AND r.trabajos @> jsonb_build_array(t.tipo)
              WHERE t.id = :t AND t.eliminado = false
                AND t.estado IN (" . implode(',', $in) . ")
                AND t.acceso_hasta IS NOT NULL AND t.acceso_hasta > now()
              LIMIT 1" . ($bloquear ? ' FOR UPDATE OF t' : '')
        );
        $st->execute($params);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** La primera vez que el miembro entra, la tarea pasa de «asignada» a «en proceso». */
    public function marcarEnProgreso(int $idTarea, int $idUsuario): bool
    {
        $st = $this->db->prepare(
            "UPDATE red_tareas SET estado = 'en_progreso', updated_by = :u, updated_at = now()
              WHERE id = :t AND estado = 'asignada' AND eliminado = false"
        );
        $st->execute([':u' => $idUsuario, ':t' => $idTarea]);
        return $st->rowCount() > 0;
    }
}
