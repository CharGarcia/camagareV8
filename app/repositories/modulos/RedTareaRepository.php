<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\FiltrosBusqueda;
use App\Helpers\OrdenListado;
use App\repositories\BaseRepository;
use PDO;

/**
 * Red Contable — tareas (solicitudes de trabajo), sus adjuntos y mensajes.
 *
 * Esta clase cubre lo que ve y hace la EMPRESA: todas las consultas filtran por
 * id_empresa + eliminado = false (getBaseWhere) y los mensajes, por el canal
 * 'empresa'. Lo del supervisor y del contador vive en sus propios repositorios.
 */
class RedTareaRepository extends BaseRepository
{
    /** Whitelist + mapa del ORDER BY (clave data-sort → expresión SQL). */
    public const MAPA_ORDEN = [
        'numero'       => 't.id',
        'fecha'        => 't.created_at',
        'tipo'         => 't.tipo',
        'titulo'       => 't.titulo',
        'fecha_limite' => 't.fecha_limite',
        'estado'       => 't.estado',
        'solicitante'  => 'u.nombre',
        'avance'       => 'items_aprobados',
    ];

    public function __construct()
    {
        parent::__construct('red_tareas');
    }

    // ─── Listado ────────────────────────────────────────────────────────────────

    /**
     * @param array $orden criterios de OrdenListado
     * @return array{rows: array, total: int}
     */
    public function getListadoEmpresa(int $idEmpresa, ?int $idUsuarioFiltro, string $buscar, int $page, int $perPage, array $orden): array
    {
        $params = [':id_empresa' => $idEmpresa];
        if ($idUsuarioFiltro !== null) {
            $params[':id_usuario_filtro'] = $idUsuarioFiltro;
        }
        $where = $this->getBaseWhere($idEmpresa, 't', $idUsuarioFiltro);

        $parsed = FiltrosBusqueda::parsear($buscar);
        if ($parsed['texto_libre'] !== '') {
            $cond = FiltrosBusqueda::condicionTexto(
                ['t.titulo', 't.descripcion', "CAST(t.id AS TEXT)", 'u.nombre'],
                $parsed['texto_libre'],
                $params
            );
            if ($cond !== '') {
                $where .= ' AND ' . $cond;
            }
        }
        FiltrosBusqueda::aplicarFiltros($where, $params, $parsed['filtros'], [
            'texto'    => ['titulo' => 't.titulo', 'descripcion' => 't.descripcion', 'solicitante' => 'u.nombre'],
            'exacto'   => ['estado' => 't.estado', 'tipo' => 't.tipo'],
            'fecha'    => ['fecha' => 't.created_at', 'limite' => 't.fecha_limite'],
            'numerico' => ['numero' => 't.id'],
        ]);

        $from = "FROM red_tareas t
                 LEFT JOIN usuarios u ON u.id = t.created_by
                 {$where}";

        $st = $this->db->prepare("SELECT COUNT(*) {$from}");
        $st->execute($params);
        $total = (int) $st->fetchColumn();

        $orderBy = OrdenListado::clausula($orden, self::MAPA_ORDEN, 't.created_at', 't.id DESC');
        $limit = $perPage > 0 ? ' LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (max(1, $page) - 1) * $perPage : '';

        $sql = "SELECT t.id, t.tipo, t.titulo, t.descripcion, t.estado, t.fecha_limite, t.periodo_desde, t.periodo_hasta, t.created_at, t.created_by,
                       u.nombre AS solicitante,
                       (SELECT COUNT(*) FROM red_tareas_items i
                         WHERE i.id_tarea = t.id AND i.eliminado = false AND i.estado_revision <> 'rechazado') AS items_total,
                       (SELECT COUNT(*) FROM red_tareas_items i
                         WHERE i.id_tarea = t.id AND i.eliminado = false AND i.estado_revision = 'aprobado') AS items_aprobados,
                       (SELECT COUNT(*) FROM red_tareas_adjuntos a
                         WHERE a.id_tarea = t.id AND a.eliminado = false) AS adjuntos
                {$from}
                {$orderBy}{$limit}";
        $st = $this->db->prepare($sql);
        $st->execute($params);

        return ['rows' => $st->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
    }

    /** Conteo de solicitudes abiertas de la empresa (para el aviso de desactivar). */
    public function contarAbiertas(int $idEmpresa, array $estados): int
    {
        $in = implode(',', array_map(static fn (int $i): string => ':s' . $i, array_keys($estados)));
        $params = [':e' => $idEmpresa];
        foreach (array_values($estados) as $i => $s) {
            $params[':s' . $i] = $s;
        }
        $st = $this->db->prepare("SELECT COUNT(*) FROM red_tareas WHERE id_empresa = :e AND eliminado = false AND estado IN ({$in})");
        $st->execute($params);
        return (int) $st->fetchColumn();
    }

    // ─── Una tarea ──────────────────────────────────────────────────────────────

    public function getPorId(int $id, int $idEmpresa): ?array
    {
        $st = $this->db->prepare(
            "SELECT t.*, u.nombre AS solicitante,
                    (SELECT COUNT(*) FROM red_tareas_items i
                      WHERE i.id_tarea = t.id AND i.eliminado = false AND i.estado_revision <> 'rechazado') AS items_total,
                    (SELECT COUNT(*) FROM red_tareas_items i
                      WHERE i.id_tarea = t.id AND i.eliminado = false AND i.estado_revision = 'aprobado') AS items_aprobados
               FROM red_tareas t
               LEFT JOIN usuarios u ON u.id = t.created_by
              WHERE t.id = :id AND t.id_empresa = :e AND t.eliminado = false
              LIMIT 1"
        );
        $st->execute([':id' => $id, ':e' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Bloquea la fila de la tarea hasta el fin de la transacción (cambios de estado). */
    public function getParaActualizar(int $id, int $idEmpresa): ?array
    {
        $st = $this->db->prepare(
            "SELECT * FROM red_tareas WHERE id = :id AND id_empresa = :e AND eliminado = false FOR UPDATE"
        );
        $st->execute([':id' => $id, ':e' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function insertar(array $d): int
    {
        $st = $this->db->prepare(
            "INSERT INTO red_tareas (id_empresa, tipo, titulo, descripcion, estado, fecha_limite, periodo_desde, periodo_hasta, solicitada_por, created_by, updated_by, updated_at)
             VALUES (:e, :tipo, :titulo, :desc, 'solicitada', :limite, :pd, :ph, :u, :u, :u, now())
             RETURNING id"
        );
        $st->execute([
            ':e'      => $d['id_empresa'],
            ':tipo'   => $d['tipo'],
            ':titulo' => $d['titulo'],
            ':desc'   => $d['descripcion'],
            ':limite' => $d['fecha_limite'],
            ':pd'     => $d['periodo_desde'] ?? null,
            ':ph'     => $d['periodo_hasta'] ?? null,
            ':u'      => $d['id_usuario'],
        ]);
        return (int) $st->fetchColumn();
    }

    /** Edición de la empresa: solo mientras nadie empezó (lo controla el Service). */
    public function actualizarDatos(int $id, int $idEmpresa, array $d, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE red_tareas
                SET tipo = :tipo, titulo = :titulo, descripcion = :desc, fecha_limite = :limite,
                    periodo_desde = :pd, periodo_hasta = :ph,
                    updated_by = :u, updated_at = now()
              WHERE id = :id AND id_empresa = :e AND eliminado = false"
        );
        $st->execute([
            ':tipo' => $d['tipo'], ':titulo' => $d['titulo'], ':desc' => $d['descripcion'],
            ':limite' => $d['fecha_limite'], ':pd' => $d['periodo_desde'] ?? null, ':ph' => $d['periodo_hasta'] ?? null, ':u' => $idUsuario, ':id' => $id, ':e' => $idEmpresa,
        ]);
    }

    public function cancelar(int $id, int $idEmpresa, string $motivo, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE red_tareas SET estado = 'cancelada', motivo = :m, acceso_hasta = now(), updated_by = :u, updated_at = now()
              WHERE id = :id AND id_empresa = :e AND eliminado = false"
        );
        $st->execute([':m' => $motivo, ':u' => $idUsuario, ':id' => $id, ':e' => $idEmpresa]);
    }

    // ─── Adjuntos ───────────────────────────────────────────────────────────────

    public function getAdjuntos(int $idTarea, int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT a.id, a.nombre, a.tamano, a.created_at, a.created_by, u.nombre AS subido_por
               FROM red_tareas_adjuntos a
               LEFT JOIN usuarios u ON u.id = a.created_by
              WHERE a.id_tarea = :t AND a.id_empresa = :e AND a.eliminado = false
              ORDER BY a.id"
        );
        $st->execute([':t' => $idTarea, ':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function contarAdjuntos(int $idTarea, int $idEmpresa): int
    {
        $st = $this->db->prepare("SELECT COUNT(*) FROM red_tareas_adjuntos WHERE id_tarea = :t AND id_empresa = :e AND eliminado = false");
        $st->execute([':t' => $idTarea, ':e' => $idEmpresa]);
        return (int) $st->fetchColumn();
    }

    public function getAdjunto(int $id, int $idEmpresa): ?array
    {
        $st = $this->db->prepare(
            "SELECT a.*, t.estado AS estado_tarea, t.created_by AS tarea_created_by
               FROM red_tareas_adjuntos a
               JOIN red_tareas t ON t.id = a.id_tarea AND t.eliminado = false
              WHERE a.id = :id AND a.id_empresa = :e AND a.eliminado = false
              LIMIT 1"
        );
        $st->execute([':id' => $id, ':e' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function insertarAdjunto(int $idTarea, int $idEmpresa, string $ruta, string $nombre, int $tamano, int $idUsuario): int
    {
        $st = $this->db->prepare(
            "INSERT INTO red_tareas_adjuntos (id_tarea, id_empresa, ruta, nombre, tamano, created_by, updated_by, updated_at)
             VALUES (:t, :e, :r, :n, :s, :u, :u, now()) RETURNING id"
        );
        $st->execute([':t' => $idTarea, ':e' => $idEmpresa, ':r' => $ruta, ':n' => $nombre, ':s' => $tamano, ':u' => $idUsuario]);
        return (int) $st->fetchColumn();
    }

    public function eliminarAdjunto(int $id, int $idEmpresa, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE red_tareas_adjuntos SET eliminado = true, deleted_at = now(), deleted_by = :u
              WHERE id = :id AND id_empresa = :e AND eliminado = false"
        );
        $st->execute([':u' => $idUsuario, ':id' => $id, ':e' => $idEmpresa]);
    }

    // ─── Mensajes (canal empresa ↔ supervisor) ──────────────────────────────────

    /**
     * Mensajes del canal 'empresa'. El nombre del supervisor no se muestra a la
     * empresa: el autor 'supervisor' sale como "Supervisor CMG" en la vista.
     */
    public function getMensajesEmpresa(int $idTarea, int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT m.id, m.autor, m.mensaje, m.created_at, m.id_usuario,
                    CASE WHEN m.autor = 'empresa' THEN u.nombre ELSE NULL END AS nombre_autor
               FROM red_tareas_mensajes m
               LEFT JOIN usuarios u ON u.id = m.id_usuario
              WHERE m.id_tarea = :t AND m.id_empresa = :e AND m.canal = 'empresa' AND m.eliminado = false
              ORDER BY m.created_at, m.id"
        );
        $st->execute([':t' => $idTarea, ':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function insertarMensaje(int $idTarea, int $idEmpresa, int $idUsuario, string $canal, string $autor, string $mensaje): int
    {
        $st = $this->db->prepare(
            "INSERT INTO red_tareas_mensajes (id_tarea, id_empresa, id_usuario, canal, autor, mensaje, created_by, updated_by, updated_at)
             VALUES (:t, :e, :u, :c, :a, :m, :u, :u, now()) RETURNING id"
        );
        $st->execute([':t' => $idTarea, ':e' => $idEmpresa, ':u' => $idUsuario, ':c' => $canal, ':a' => $autor, ':m' => $mensaje]);
        return (int) $st->fetchColumn();
    }
}
