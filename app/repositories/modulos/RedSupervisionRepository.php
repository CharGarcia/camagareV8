<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\FiltrosBusqueda;
use App\Helpers\OrdenListado;
use App\repositories\BaseRepository;
use PDO;

/**
 * Red Contable — solicitudes de trabajo vistas por el SUPERVISOR de CMG.
 *
 * A diferencia de RedTareaRepository (la empresa), estas consultas cruzan empresas
 * A PROPÓSITO: el supervisor atiende a todas las empresas que activaron la Red (como la
 * bandeja del chat de soporte). Siguen filtrando eliminado = false. Solo las usa el
 * controlador de supervisión, que exige estar en la empresa administradora (CMG).
 *
 * Diseño: docs/diseno/red-contadores-fase1.md §9
 */
class RedSupervisionRepository extends BaseRepository
{
    /** Whitelist + mapa del ORDER BY (clave data-sort → expresión SQL). */
    public const MAPA_ORDEN = [
        'numero'    => 't.id',
        'fecha'     => 't.created_at',
        'empresa'   => 'e.nombre',
        'seudonimo' => 'r.seudonimo',
        'tipo'      => 't.tipo',
        'titulo'    => 't.titulo',
        'limite'    => 't.fecha_limite',
        'estado'    => 't.estado',
        'miembro'   => 'c.nombres',
        'revisor'   => 'rv.nombres',
        'adjuntos'  => 'adjuntos',
        'avance'    => 'items_aprobados',
    ];

    public function __construct()
    {
        parent::__construct('red_tareas');
    }

    // ─── Listado ────────────────────────────────────────────────────────────────

    /**
     * @param string[] $estados vacío = todos
     * @return array{rows: array, total: int}
     */
    public function getListado(array $estados, string $buscar, int $page, int $perPage, array $orden): array
    {
        $params = [];
        $where = 'WHERE t.eliminado = false';
        if ($estados !== []) {
            $in = [];
            foreach (array_values($estados) as $i => $s) {
                $in[] = ':est' . $i;
                $params[':est' . $i] = $s;
            }
            $where .= ' AND t.estado IN (' . implode(',', $in) . ')';
        }

        $parsed = FiltrosBusqueda::parsear($buscar);
        if ($parsed['texto_libre'] !== '') {
            $cond = FiltrosBusqueda::condicionTexto(
                ['t.titulo', 't.descripcion', 'e.nombre', 'e.ruc', 'r.seudonimo', 'c.nombres', 'rv.nombres', 'CAST(t.id AS TEXT)'],
                $parsed['texto_libre'],
                $params
            );
            if ($cond !== '') {
                $where .= ' AND ' . $cond;
            }
        }
        FiltrosBusqueda::aplicarFiltros($where, $params, $parsed['filtros'], [
            'texto'    => ['titulo' => 't.titulo', 'descripcion' => 't.descripcion', 'empresa' => 'e.nombre', 'ruc' => 'e.ruc',
                           'seudonimo' => 'r.seudonimo', 'miembro' => 'c.nombres', 'revisor' => 'rv.nombres', 'solicitante' => 'u.nombre'],
            'exacto'   => ['estado' => 't.estado', 'tipo' => 't.tipo'],
            'fecha'    => ['fecha' => 't.created_at', 'limite' => 't.fecha_limite'],
            'numerico' => ['numero' => 't.id'],
        ]);

        $from = "FROM red_tareas t
                 JOIN empresas e ON e.id = t.id_empresa
                 LEFT JOIN empresas_red r ON r.id_empresa = t.id_empresa AND r.eliminado = false
                 LEFT JOIN red_contadores c ON c.id = t.id_contador
                 LEFT JOIN red_contadores rv ON rv.id = t.id_revisor
                 LEFT JOIN usuarios u ON u.id = t.created_by
                 {$where}";

        $st = $this->db->prepare("SELECT COUNT(*) {$from}");
        $st->execute($params);
        $total = (int) $st->fetchColumn();

        $orderBy = OrdenListado::clausula($orden, self::MAPA_ORDEN, 't.created_at', 't.id DESC');
        $limit = $perPage > 0 ? ' LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (max(1, $page) - 1) * $perPage : '';

        $st = $this->db->prepare(
            "SELECT t.id, t.id_empresa, t.tipo, t.titulo, t.estado, t.fecha_limite, t.acceso_hasta, t.created_at,
                    e.nombre AS empresa, e.ruc AS empresa_ruc, r.seudonimo, r.activo AS red_activa,
                    c.nombres AS miembro, c.nivel AS miembro_nivel,
                    rv.nombres AS revisor, rv.nivel AS revisor_nivel,
                    u.nombre AS solicitante,
                    (SELECT COUNT(*) FROM red_tareas_adjuntos a WHERE a.id_tarea = t.id AND a.eliminado = false) AS adjuntos,
                    (SELECT COUNT(*) FROM red_tareas_items i
                      WHERE i.id_tarea = t.id AND i.eliminado = false AND i.estado_revision <> 'rechazado') AS items_total,
                    (SELECT COUNT(*) FROM red_tareas_items i
                      WHERE i.id_tarea = t.id AND i.eliminado = false AND i.estado_revision = 'aprobado') AS items_aprobados
             {$from}
             {$orderBy}{$limit}"
        );
        $st->execute($params);
        return ['rows' => $st->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
    }

    /** @return array<string,int> estado => cantidad */
    public function contarPorEstado(): array
    {
        $st = $this->db->query("SELECT estado, COUNT(*) FROM red_tareas WHERE eliminado = false GROUP BY estado");
        return array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    // ─── Una tarea ──────────────────────────────────────────────────────────────

    public function getPorId(int $id): ?array
    {
        $st = $this->db->prepare(
            "SELECT t.*,
                    e.nombre AS empresa, e.ruc AS empresa_ruc, e.estado AS empresa_estado, e.eliminado AS empresa_eliminado,
                    r.seudonimo, r.activo AS red_activa, r.trabajos AS red_trabajos,
                    c.nombres AS miembro, c.nivel AS miembro_nivel, c.estado AS miembro_estado,
                    rv.nombres AS revisor, rv.nivel AS revisor_nivel, rv.estado AS revisor_estado,
                    u.nombre AS solicitante,
                    (SELECT COUNT(*) FROM red_tareas_items i
                      WHERE i.id_tarea = t.id AND i.eliminado = false AND i.estado_revision <> 'rechazado') AS items_total,
                    (SELECT COUNT(*) FROM red_tareas_items i
                      WHERE i.id_tarea = t.id AND i.eliminado = false AND i.estado_revision = 'aprobado') AS items_aprobados,
                    (SELECT COUNT(*) FROM red_tareas_items i
                      WHERE i.id_tarea = t.id AND i.eliminado = false AND i.estado_revision IN ('pendiente', 'devuelto')) AS items_por_revisar
               FROM red_tareas t
               JOIN empresas e ON e.id = t.id_empresa
               LEFT JOIN empresas_red r ON r.id_empresa = t.id_empresa AND r.eliminado = false
               LEFT JOIN red_contadores c ON c.id = t.id_contador
               LEFT JOIN red_contadores rv ON rv.id = t.id_revisor
               LEFT JOIN usuarios u ON u.id = t.created_by
              WHERE t.id = :id AND t.eliminado = false
              LIMIT 1"
        );
        $st->execute([':id' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Bloquea la fila de la tarea hasta el fin de la transacción. */
    public function lockTarea(int $id): ?array
    {
        $st = $this->db->prepare("SELECT * FROM red_tareas WHERE id = :id AND eliminado = false FOR UPDATE");
        $st->execute([':id' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Fija quién hace el trabajo, quién lo revisa y hasta cuándo tiene acceso. Una
     * solicitud nueva pasa a «asignada»; en los demás estados el estado no cambia.
     */
    public function asignar(int $id, int $idContador, ?int $idRevisor, string $accesoHasta, int $idUsuario, ?string $valorAcordado = null): void
    {
        $st = $this->db->prepare(
            "UPDATE red_tareas
                SET id_contador = :c, id_revisor = :r, acceso_hasta = :h, valor_acordado = :v,
                    estado = CASE WHEN estado = 'solicitada' THEN 'asignada' ELSE estado END,
                    updated_by = :u, updated_at = now()
              WHERE id = :id AND eliminado = false"
        );
        $st->bindValue(':c', $idContador, PDO::PARAM_INT);
        $st->bindValue(':r', $idRevisor, $idRevisor === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $st->bindValue(':h', $accesoHasta);
        $st->bindValue(':v', $valorAcordado, $valorAcordado === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $st->bindValue(':u', $idUsuario, PDO::PARAM_INT);
        $st->bindValue(':id', $id, PDO::PARAM_INT);
        $st->execute();
    }

    /** Guarda la foto del diagnóstico de los documentos sin asiento del periodo (JSON). */
    public function guardarHallazgos(int $id, string $json, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE red_tareas
                SET hallazgos = CAST(:d AS jsonb), hallazgos_at = now(), hallazgos_by = :u,
                    updated_by = :u2, updated_at = now()
              WHERE id = :id AND eliminado = false"
        );
        $st->execute([':d' => $json, ':u' => $idUsuario, ':u2' => $idUsuario, ':id' => $id]);
    }

    public function guardarDiagnostico(int $id, string $json, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE red_tareas
                SET diagnostico = CAST(:d AS jsonb), diagnostico_at = now(), diagnostico_by = :u,
                    updated_by = :u2, updated_at = now()
              WHERE id = :id AND eliminado = false"
        );
        $st->execute([':d' => $json, ':u' => $idUsuario, ':u2' => $idUsuario, ':id' => $id]);
    }

    public function cancelar(int $id, string $motivo, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE red_tareas SET estado = 'cancelada', motivo = :m, acceso_hasta = now(), updated_by = :u, updated_at = now()
              WHERE id = :id AND eliminado = false"
        );
        $st->execute([':m' => $motivo, ':u' => $idUsuario, ':id' => $id]);
    }

    // ─── Miembros que pueden tomarla ───────────────────────────────────────────

    /**
     * Miembros activos con cuenta, con su carga de trabajo abierta y dos marcas para la
     * empresa de la tarea: si su cédula es la del contador registrado de la empresa y si
     * ya tiene esa empresa asignada como usuario del sistema (§4 del diseño).
     *
     * @param string[] $estadosAbiertos
     */
    public function getMiembrosActivos(int $idEmpresa, array $estadosAbiertos): array
    {
        $params = [':e' => $idEmpresa, ':e2' => $idEmpresa];
        $in = [];
        foreach (array_values($estadosAbiertos) as $i => $s) {
            $in[] = ':ab' . $i;
            $params[':ab' . $i] = $s;
        }
        $in = implode(',', $in);
        $st = $this->db->prepare(
            "SELECT c.id, c.nombres, c.nivel, c.ciudad,
                    (SELECT COUNT(*) FROM red_tareas t
                      WHERE t.id_contador = c.id AND t.eliminado = false AND t.estado IN ({$in})) AS carga,
                    (c.cedula = LEFT(COALESCE((SELECT ruc_contador FROM empresas WHERE id = :e), ''), 10)) AS es_contador_empresa,
                    EXISTS (SELECT 1 FROM empresa_asignada ea WHERE ea.id_usuario = c.id_usuario AND ea.id_empresa = :e2) AS conoce_empresa
               FROM red_contadores c
               JOIN usuarios us ON us.id = c.id_usuario
              WHERE c.estado = 'aprobado' AND c.eliminado = false
              ORDER BY c.nombres"
        );
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Miembro activo con cuenta, bloqueado hasta el fin de la transacción. */
    public function lockMiembroActivo(int $id): ?array
    {
        $st = $this->db->prepare(
            "SELECT c.id, c.nombres, c.correo, c.nivel, c.estado, c.id_usuario
               FROM red_contadores c
              WHERE c.id = :id AND c.eliminado = false AND c.estado = 'aprobado' AND c.id_usuario IS NOT NULL
              FOR UPDATE"
        );
        $st->execute([':id' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // ─── Adjuntos y mensajes ───────────────────────────────────────────────────

    public function getAdjuntos(int $idTarea): array
    {
        $st = $this->db->prepare(
            "SELECT a.id, a.nombre, a.tamano, a.created_at, u.nombre AS subido_por
               FROM red_tareas_adjuntos a
               LEFT JOIN usuarios u ON u.id = a.created_by
              WHERE a.id_tarea = :t AND a.eliminado = false
              ORDER BY a.id"
        );
        $st->execute([':t' => $idTarea]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getAdjunto(int $id): ?array
    {
        $st = $this->db->prepare(
            "SELECT a.id, a.id_tarea, a.ruta, a.nombre
               FROM red_tareas_adjuntos a
               JOIN red_tareas t ON t.id = a.id_tarea AND t.eliminado = false
              WHERE a.id = :id AND a.eliminado = false
              LIMIT 1"
        );
        $st->execute([':id' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Los dos canales de la tarea; el supervisor ve el nombre real de cada autor. */
    public function getMensajes(int $idTarea): array
    {
        $st = $this->db->prepare(
            "SELECT m.id, m.canal, m.autor, m.mensaje, m.created_at, u.nombre AS nombre_autor
               FROM red_tareas_mensajes m
               LEFT JOIN usuarios u ON u.id = m.id_usuario
              WHERE m.id_tarea = :t AND m.eliminado = false
              ORDER BY m.created_at, m.id"
        );
        $st->execute([':t' => $idTarea]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ─── Panel del miembro ─────────────────────────────────────────────────────

    /**
     * Mensajes del canal 'red' de varias tareas (instrucciones del supervisor y respuestas
     * del miembro). Al miembro el supervisor le sale como «Supervisor CMG».
     *
     * @param int[] $idsTareas
     * @return array<int, array> id_tarea => mensajes
     */
    public function getMensajesRed(array $idsTareas): array
    {
        $idsTareas = array_values(array_unique(array_map('intval', $idsTareas)));
        if ($idsTareas === []) {
            return [];
        }
        $in = [];
        $params = [];
        foreach ($idsTareas as $i => $id) {
            $in[] = ':t' . $i;
            $params[':t' . $i] = $id;
        }
        $st = $this->db->prepare(
            "SELECT m.id_tarea, m.autor, m.mensaje, m.created_at,
                    CASE WHEN m.autor = 'contador' THEN u.nombre ELSE NULL END AS nombre_autor
               FROM red_tareas_mensajes m
               LEFT JOIN usuarios u ON u.id = m.id_usuario
              WHERE m.id_tarea IN (" . implode(',', $in) . ") AND m.canal = 'red' AND m.eliminado = false
              ORDER BY m.created_at, m.id"
        );
        $st->execute($params);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $m) {
            $out[(int) $m['id_tarea']][] = $m;
        }
        return $out;
    }

    /**
     * Tareas donde el miembro trabaja o revisa. Nunca trae el nombre ni el RUC de la
     * empresa, ni el título/descripción que escribió ella: el miembro ve el seudónimo y
     * las instrucciones del supervisor (canal 'red').
     */
    public function getTareasDeMiembro(int $idContador): array
    {
        $st = $this->db->prepare(
            "SELECT t.id, t.tipo, t.estado, t.fecha_limite, t.acceso_hasta, t.periodo_desde, t.periodo_hasta, r.seudonimo,
                    CASE WHEN t.id_contador = :c THEN 'trabajo' ELSE 'revision' END AS papel
               FROM red_tareas t
               LEFT JOIN empresas_red r ON r.id_empresa = t.id_empresa AND r.eliminado = false
              WHERE (t.id_contador = :c2 OR t.id_revisor = :c3)
                AND t.eliminado = false AND t.estado <> 'cancelada'
              ORDER BY CASE WHEN t.estado = 'aprobada' THEN 1 ELSE 0 END, t.fecha_limite NULLS LAST, t.id DESC
              LIMIT 100"
        );
        $st->execute([':c' => $idContador, ':c2' => $idContador, ':c3' => $idContador]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
