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

    // ─── Paso 7: entregar, revisar y cerrar ─────────────────────────────────────

    /**
     * Tarea bloqueada (FOR UPDATE) con lo que deciden entregar y revisar: quién la hace y
     * quién la revisa (con su usuario y estado), si la empresa y su Red siguen activas, y el
     * seudónimo. Nunca el nombre de la empresa (la pantalla del supervisor lo lee aparte).
     */
    public function lockTarea(int $idTarea): ?array
    {
        $st = $this->db->prepare("SELECT id FROM red_tareas WHERE id = :t AND eliminado = false FOR UPDATE");
        $st->execute([':t' => $idTarea]);
        if ($st->fetchColumn() === false) {
            return null;
        }
        return $this->getTarea($idTarea);
    }

    public function getTarea(int $idTarea): ?array
    {
        $st = $this->db->prepare(
            "SELECT t.id, t.id_empresa, t.tipo, t.estado, t.acceso_hasta, t.fecha_limite, t.periodo_desde, t.periodo_hasta,
                    t.id_contador, t.id_revisor, r.seudonimo,
                    c.id_usuario AS contador_usuario, c.nombres AS contador_nombres, c.correo AS contador_correo,
                    c.nivel AS contador_nivel, c.estado AS contador_estado,
                    v.id_usuario AS revisor_usuario, v.nombres AS revisor_nombres, v.correo AS revisor_correo,
                    v.nivel AS revisor_nivel, v.estado AS revisor_estado,
                    (e.estado = '1' AND e.eliminado = false) AS empresa_activa,
                    (r.id IS NOT NULL AND r.activo = true AND r.trabajos @> jsonb_build_array(t.tipo)) AS red_activa
               FROM red_tareas t
               JOIN empresas e ON e.id = t.id_empresa
               LEFT JOIN empresas_red r ON r.id_empresa = t.id_empresa AND r.eliminado = false
               LEFT JOIN red_contadores c ON c.id = t.id_contador AND c.eliminado = false
               LEFT JOIN red_contadores v ON v.id = t.id_revisor AND v.eliminado = false
              WHERE t.id = :t AND t.eliminado = false"
        );
        $st->execute([':t' => $idTarea]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function cambiarEstadoTarea(int $idTarea, string $estado, int $idUsuario): void
    {
        $st = $this->db->prepare(
            // aprobada_at: cuándo se terminó (base del conteo para pago, fase 2 paso 7).
            "UPDATE red_tareas SET estado = :s, updated_at = now(), updated_by = :u,
                    aprobada_at = CASE WHEN :s2 = 'aprobada' THEN now() ELSE aprobada_at END
              WHERE id = :t AND eliminado = false"
        );
        $st->execute([':s' => $estado, ':s2' => $estado, ':u' => $idUsuario, ':t' => $idTarea]);
    }

    /** Cuántos registros hay en cada estado de revisión (claves de RedContadores::ESTADOS_ITEM). */
    public function contarItems(int $idTarea): array
    {
        $st = $this->db->prepare(
            "SELECT estado_revision, COUNT(*) FROM red_tareas_items
              WHERE id_tarea = :t AND eliminado = false GROUP BY estado_revision"
        );
        $st->execute([':t' => $idTarea]);
        $out = ['pendiente' => 0, 'aprobado' => 0, 'devuelto' => 0, 'rechazado' => 0];
        foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $n) {
            $out[$k] = (int) $n;
        }
        return $out;
    }

    /**
     * Registros de las tareas con el resumen del documento (número, fecha, contraparte,
     * monto y su estado), agrupados por tarea.
     *
     * @param int[] $idsTareas
     * @return array<int, array<int, array>>
     */
    public function getItemsDeTareas(array $idsTareas): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsTareas))));
        if ($ids === []) {
            return [];
        }
        $ph = [];
        $params = [];
        foreach ($ids as $i => $id) {
            $ph[] = ':t' . $i;
            $params[':t' . $i] = $id;
        }
        $st = $this->db->prepare(
            "SELECT i.id, i.id_tarea, i.id_empresa, i.tabla, i.id_registro, i.estado_revision, i.observacion,
                    i.revisado_at, i.created_at,
                    COALESCE(ic.numero_ingreso, ec.numero_egreso)      AS numero,
                    COALESCE(ic.fecha_emision, ec.fecha_emision)        AS fecha,
                    COALESCE(ic.monto_total, ec.monto_total)            AS monto,
                    COALESCE(ic.estado, ec.estado)                      AS estado_documento,
                    COALESCE(ic.recibo_de, ec.beneficiario_nombre)      AS contraparte,
                    COALESCE(ic.tipo_ingreso, ec.tipo_egreso)           AS tipo_documento,
                    u.nombre AS revisado_por_nombre
               FROM red_tareas_items i
               LEFT JOIN ingresos_cabecera ic ON i.tabla = 'ingresos_cabecera' AND ic.id = i.id_registro AND ic.id_empresa = i.id_empresa
               LEFT JOIN egresos_cabecera ec  ON i.tabla = 'egresos_cabecera'  AND ec.id = i.id_registro AND ec.id_empresa = i.id_empresa
               LEFT JOIN usuarios u ON u.id = i.revisado_por
              WHERE i.id_tarea IN (" . implode(',', $ph) . ") AND i.eliminado = false
              ORDER BY i.id_tarea, i.id"
        );
        $st->execute($params);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id_tarea']][] = $r;
        }
        return $out;
    }

    /** Tarea de un registro, sin bloquear (para bloquear después en orden tarea → registro). */
    public function getIdTareaDeItem(int $idItem): ?int
    {
        $st = $this->db->prepare("SELECT id_tarea FROM red_tareas_items WHERE id = :i AND eliminado = false");
        $st->execute([':i' => $idItem]);
        $v = $st->fetchColumn();
        return $v === false ? null : (int) $v;
    }

    /** Registro bloqueado (FOR UPDATE) o null. */
    public function lockItem(int $idItem): ?array
    {
        $st = $this->db->prepare(
            "SELECT id, id_tarea, id_empresa, tabla, id_registro, estado_revision, observacion, created_by
               FROM red_tareas_items WHERE id = :i AND eliminado = false FOR UPDATE"
        );
        $st->execute([':i' => $idItem]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function resolverItem(int $idItem, string $estado, ?string $observacion, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE red_tareas_items
                SET estado_revision = :s, observacion = :o, revisado_por = :u, revisado_at = now(),
                    updated_at = now(), updated_by = :u
              WHERE id = :i AND eliminado = false"
        );
        $st->execute([':s' => $estado, ':o' => $observacion, ':u' => $idUsuario, ':i' => $idItem]);
    }

    /** Registros aprobados de los trabajos que hizo el miembro (base del pago, §2 fila 5). */
    public function contarAprobadosDeMiembro(int $idContador): int
    {
        $st = $this->db->prepare(
            "SELECT COUNT(*) FROM red_tareas_items i
               JOIN red_tareas t ON t.id = i.id_tarea AND t.eliminado = false
              WHERE t.id_contador = :c AND i.eliminado = false AND i.estado_revision = 'aprobado'"
        );
        $st->execute([':c' => $idContador]);
        return (int) $st->fetchColumn();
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
