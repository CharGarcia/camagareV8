<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

/**
 * Red Contable — seguimiento de lo que la Red registra en una tarea (red_tareas_items,
 * diseño §8): cada documento creado o modificado en modo tarea y su estado de revisión.
 */
class RedRevisionRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('red_tareas_items');
    }

    /**
     * Anota el documento en la tarea. Si ya estaba y lo habían devuelto, vuelve a
     * «pendiente» (se corrigió y espera otra revisión).
     */
    public function registrarItem(int $idTarea, int $idEmpresa, string $tabla, int $idRegistro, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "INSERT INTO red_tareas_items (id_tarea, id_empresa, tabla, id_registro, estado_revision, created_by)
             VALUES (:t, :e, :tabla, :r, 'pendiente', :u)
             ON CONFLICT (id_tarea, tabla, id_registro) WHERE eliminado = false
             DO UPDATE SET estado_revision = CASE WHEN red_tareas_items.estado_revision = 'devuelto'
                                                  THEN 'pendiente' ELSE red_tareas_items.estado_revision END,
                           updated_at = now(), updated_by = :u"
        );
        $st->execute([':t' => $idTarea, ':e' => $idEmpresa, ':tabla' => $tabla, ':r' => $idRegistro, ':u' => $idUsuario]);
    }

    /** Ítem vigente de un documento (la Red lo registró) o null. */
    public function getItemDeRegistro(string $tabla, int $idRegistro, int $idEmpresa): ?array
    {
        $st = $this->db->prepare(
            "SELECT id, id_tarea, estado_revision, observacion, created_by
               FROM red_tareas_items
              WHERE tabla = :tabla AND id_registro = :r AND id_empresa = :e AND eliminado = false
              ORDER BY id DESC LIMIT 1"
        );
        $st->execute([':tabla' => $tabla, ':r' => $idRegistro, ':e' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
