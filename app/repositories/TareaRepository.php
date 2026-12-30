<?php
declare(strict_types=1);

namespace App\repositories;

use App\repositories\BaseRepository;
use PDO;

class TareaRepository extends BaseRepository
{
    protected string $table = 'tareas';

    public function __construct()
    {
        parent::__construct($this->table);
    }

    /**
     * Listado paginado de tareas (global, sin id_empresa).
     */
    public function getListado(
        string $buscar,
        int    $page,
        int    $perPage,
        string $ordenCol,
        string $ordenDir,
        bool   $incluirArchivadas = false,
        int    $idUsuario = 0,
        array  $filtros   = [],
        int    $nivel     = 1
    ): array {
        // Visibilidad: SuperAdmin (N3) ve todo. Otros solo lo que crearon o tienen asignado.
        $whereSql = "WHERE t.eliminado = false";
        $params = [];

        if ($nivel < 3) {
            // Obtenemos el correo del usuario para un matching más robusto
            $selMail = $this->db->prepare("SELECT mail FROM usuarios WHERE id = :id_u");
            $selMail->execute([':id_u' => $idUsuario]);
            $uMail = strtolower(trim((string)$selMail->fetchColumn()));

            $whereSql .= " AND (
                t.created_by = :id_usuario 
                OR t.id IN (
                    SELECT id_tarea FROM tareas_responsables 
                    WHERE id_usuario = :id_usuario_aux 
                       OR (:u_mail <> '' AND LOWER(correo_cache) = :u_mail_aux)
                )
            )";
            $params[':id_usuario']     = $idUsuario;
            $params[':id_usuario_aux'] = $idUsuario;
            $params[':u_mail']         = $uMail;
            $params[':u_mail_aux']     = $uMail;
        }

        if ($incluirArchivadas) {
            $whereSql .= ' AND t.archivada = true';
        } else {
            $whereSql .= ' AND t.archivada = false';
        }

        // --- Filtros Especializados ---
        if (!empty($filtros['desde'])) {
            $whereSql .= ' AND t.fecha_tarea >= :desde';
            $params[':desde'] = $filtros['desde'];
        }
        if (!empty($filtros['hasta'])) {
            $whereSql .= ' AND t.fecha_tarea <= :hasta';
            $params[':hasta'] = $filtros['hasta'];
        }
        if (!empty($filtros['obligacion'])) {
            $whereSql .= ' AND t.id_obligacion = :id_oblig';
            $params[':id_oblig'] = (int)$filtros['obligacion'];
        }
        if (!empty($filtros['estado'])) {
            $whereSql .= ' AND t.estado = :estado';
            $params[':estado'] = $filtros['estado'];
        }
        if (!empty($filtros['responsable'])) {
            $val = $filtros['responsable'];
            if (str_starts_with($val, 'u_')) {
                $idU = (int) substr($val, 2);
                $whereSql .= ' AND t.id IN (SELECT id_tarea FROM tareas_responsables WHERE id_usuario = :id_resp_u)';
                $params[':id_resp_u'] = $idU;
            } elseif (str_starts_with($val, 'r_')) {
                $idR = (int) substr($val, 2);
                $whereSql .= ' AND t.id IN (SELECT id_tarea FROM tareas_responsables WHERE id_resp_tarea = :id_resp_r)';
                $params[':id_resp_r'] = $idR;
            }
        }

        if ($buscar !== '') {
            // Todas las palabras escritas, en cualquier orden y sin distinguir tildes.
            $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(
                ['t.cliente_nombre', 't.cliente_correo', 'co.nombre'], $buscar, $params, 'ac'
            );
            if ($condicion !== '') {
                $whereSql .= " AND {$condicion}";
            }
        }

        $cols = [
            'cliente_nombre'  => 't.cliente_nombre',
            'cliente_correo'  => 't.cliente_correo',
            'obligacion'      => 'co.nombre',
            'fecha_tarea'     => 't.fecha_tarea',
            'estado'          => 't.estado',
            'periodicidad'    => 't.periodicidad',
            'created_at'      => 't.created_at',
        ];
        $col = $cols[$ordenCol] ?? 't.fecha_tarea';
        $dir = ($ordenDir === 'DESC') ? 'DESC' : 'ASC';

        $joins = "LEFT JOIN cat_obligaciones co ON co.id = t.id_obligacion
                  LEFT JOIN usuarios uc ON uc.id = t.created_by";

        // Contar
        $sqlCount = "SELECT COUNT(*) FROM {$this->table} t {$joins} {$whereSql}";
        $stCount  = $this->db->prepare($sqlCount);
        $stCount->execute($params);
        $total = (int) $stCount->fetchColumn();

        // Filas
        $offset  = ($page - 1) * $perPage;
        $sqlRows = "SELECT t.id, t.cliente_nombre, t.cliente_correo, t.id_cliente,
                           t.periodicidad, t.fecha_tarea, t.estado,
                           t.notas, t.resumen, t.archivada,
                           t.id_tarea_origen, t.id_obligacion,
                           t.created_at, t.updated_at,
                           co.nombre AS obligacion_nombre,
                           uc.nombre AS creado_por_nombre
                    FROM {$this->table} t
                    {$joins}
                    {$whereSql}
                    ORDER BY {$col} {$dir}";

        if ($perPage > 0) {
            $sqlRows .= ' LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset;
        }

        $stRows = $this->db->prepare($sqlRows);
        $stRows->execute($params);
        $rows = $stRows->fetchAll(PDO::FETCH_ASSOC);

        return ['total' => $total, 'rows' => $rows];
    }

    /**
     * Obtiene una tarea por ID con datos relacionados.
     */
    public function findByIdCompleto(int $id): ?array
    {
        $sql = "SELECT t.*,
                       co.nombre AS obligacion_nombre,
                       uc.nombre AS creado_por_nombre,
                       ua.nombre AS actualizado_por_nombre
                FROM {$this->table} t
                LEFT JOIN cat_obligaciones co ON co.id = t.id_obligacion
                LEFT JOIN usuarios uc ON uc.id = t.created_by
                LEFT JOIN usuarios ua ON ua.id = t.updated_by
                WHERE t.id = :id AND t.eliminado = false";
        $st  = $this->db->prepare($sql);
        $st->execute([':id' => $id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Obtiene una tarea por ID simple (para uso interno).
     */
    public function findByIdGlobal(int $id): ?array
    {
        $sql = "SELECT * FROM {$this->table} WHERE id = :id AND eliminado = false";
        $st  = $this->db->prepare($sql);
        $st->execute([':id' => $id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * true si el usuario puede ver la tarea, y por tanto abrirla, modificarla,
     * eliminarla o tocar sus adjuntos. Misma regla de visibilidad que getListado():
     * nivel 3 (superadmin) ve todas; el resto solo las que creó o en las que figura
     * como responsable (por usuario o por su correo). Una tarea inexistente o
     * eliminada da false en cualquier nivel.
     */
    public function puedeVerTarea(int $idTarea, int $idUsuario, int $nivel): bool
    {
        if ($nivel >= 3) {
            $st = $this->db->prepare("SELECT 1 FROM {$this->table} WHERE id = :id AND eliminado = false");
            $st->execute([':id' => $idTarea]);
            return (bool) $st->fetchColumn();
        }

        $selMail = $this->db->prepare("SELECT mail FROM usuarios WHERE id = :id_u");
        $selMail->execute([':id_u' => $idUsuario]);
        $uMail = strtolower(trim((string) $selMail->fetchColumn()));

        $sql = "SELECT 1
                FROM {$this->table} t
                WHERE t.id = :id_tarea
                  AND t.eliminado = false
                  AND (
                    t.created_by = :id_usuario
                    OR t.id IN (
                      SELECT id_tarea FROM tareas_responsables
                      WHERE id_usuario = :id_usuario_rep
                         OR (:u_mail <> '' AND LOWER(correo_cache) = :u_mail_aux)
                    )
                  )";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':id_tarea'       => $idTarea,
            ':id_usuario'     => $idUsuario,
            ':id_usuario_rep' => $idUsuario,
            ':u_mail'         => $uMail,
            ':u_mail_aux'     => $uMail,
        ]);
        return (bool) $st->fetchColumn();
    }

    /**
     * Crea una nueva tarea.
     */
    public function create(array $data): int
    {
        $sql = "INSERT INTO {$this->table} (
                    id_obligacion, id_cliente, cliente_nombre, cliente_correo,
                    periodicidad, fecha_tarea, estado, notas, resumen,
                    motivo_cancelacion, archivada, id_tarea_origen,
                    eliminado, created_at, created_by
                ) VALUES (
                    :id_obligacion, :id_cliente, :cliente_nombre, :cliente_correo,
                    :periodicidad, :fecha_tarea, :estado, :notas, :resumen,
                    :motivo_cancelacion, :archivada, :id_tarea_origen,
                    false, CURRENT_TIMESTAMP, :created_by
                )";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':id_obligacion'      => $data['id_obligacion'],
            ':id_cliente'         => $data['id_cliente'] ?? null,
            ':cliente_nombre'     => $data['cliente_nombre'],
            ':cliente_correo'     => $data['cliente_correo'],
            ':periodicidad'       => $data['periodicidad'],
            ':fecha_tarea'        => $data['fecha_tarea'],
            ':estado'             => $data['estado'] ?? 'por_realizar',
            ':notas'              => $data['notas'] ?? null,
            ':resumen'            => $data['resumen'] ?? null,
            ':motivo_cancelacion' => $data['motivo_cancelacion'] ?? null,
            ':archivada'          => ($data['archivada'] ?? false) ? 'true' : 'false',
            ':id_tarea_origen'    => $data['id_tarea_origen'] ?? null,
            ':created_by'         => $data['created_by'],
        ]);
        return $this->lastInsertId('tareas_id_seq');
    }

    /**
     * Actualiza una tarea existente.
     */
    public function update(int $id, array $data): bool
    {
        $sql = "UPDATE {$this->table}
                SET id_obligacion      = :id_obligacion,
                    id_cliente         = :id_cliente,
                    cliente_nombre     = :cliente_nombre,
                    cliente_correo     = :cliente_correo,
                    periodicidad       = :periodicidad,
                    fecha_tarea        = :fecha_tarea,
                    estado             = :estado,
                    notas              = :notas,
                    resumen            = :resumen,
                    motivo_cancelacion = :motivo_cancelacion,
                    archivada          = :archivada,
                    updated_by         = :updated_by,
                    updated_at         = CURRENT_TIMESTAMP
                WHERE id = :id AND eliminado = false";
        $st = $this->db->prepare($sql);
        return $st->execute([
            ':id_obligacion'      => $data['id_obligacion'],
            ':id_cliente'         => $data['id_cliente'] ?? null,
            ':cliente_nombre'     => $data['cliente_nombre'],
            ':cliente_correo'     => $data['cliente_correo'],
            ':periodicidad'       => $data['periodicidad'],
            ':fecha_tarea'        => $data['fecha_tarea'],
            ':estado'             => $data['estado'],
            ':notas'              => $data['notas'] ?? null,
            ':resumen'            => $data['resumen'] ?? null,
            ':motivo_cancelacion' => $data['motivo_cancelacion'] ?? null,
            ':archivada'          => ($data['archivada'] ?? false) ? 'true' : 'false',
            ':updated_by'         => $data['updated_by'],
            ':id'                 => $id,
        ]);
    }

    /**
     * Eliminación lógica.
     */
    public function delete(int $id, int $idUsuario): bool
    {
        $sql = "UPDATE {$this->table}
                SET eliminado = true, deleted_by = :uid, deleted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                WHERE id = :id";
        $st  = $this->db->prepare($sql);
        return $st->execute([':id' => $id, ':uid' => $idUsuario]);
    }

    // ─── Responsables ───────────────────────────────────────────

    public function getResponsables(int $idTarea): array
    {
        $sql = "SELECT tr.id, tr.id_usuario, tr.id_resp_tarea, tr.nombre_cache, tr.correo_cache,
                       COALESCE(u.nombre, rt.nombre, tr.nombre_cache) AS nombre,
                       COALESCE(u.mail, rt.correo, tr.correo_cache) AS mail,
                       CASE WHEN tr.id_usuario IS NOT NULL THEN 'usuario' ELSE 'propio' END AS tipo
                FROM tareas_responsables tr
                LEFT JOIN usuarios u  ON u.id  = tr.id_usuario
                LEFT JOIN responsables_tareas rt ON rt.id = tr.id_resp_tarea
                WHERE tr.id_tarea = :id_tarea
                ORDER BY nombre ASC";
        $st  = $this->db->prepare($sql);
        $st->execute([':id_tarea' => $idTarea]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Limpia los responsables de una tarea.
     */
    public function clearResponsables(int $idTarea): void
    {
        $sql = "DELETE FROM tareas_responsables WHERE id_tarea = :id_tarea";
        $st  = $this->db->prepare($sql);
        $st->execute([':id_tarea' => $idTarea]);
    }

    /**
     * Vincula un responsable a una tarea (usuario del sistema o externo).
     * Evita duplicados insertando en una sola operación.
     */
    public function vincularResponsable(int $idTarea, array $r): void
    {
        $sql = "INSERT INTO tareas_responsables 
                (id_tarea, id_usuario, id_resp_tarea, nombre_cache, correo_cache, created_at)
                VALUES 
                (:id_tarea, :id_usuario, :id_resp_tarea, :nombre, :correo, CURRENT_TIMESTAMP)";
        
        $st = $this->db->prepare($sql);
        $st->execute([
            ':id_tarea'      => $idTarea,
            ':id_usuario'    => !empty($r['id_usuario']) ? (int)$r['id_usuario'] : null,
            ':id_resp_tarea' => !empty($r['id_resp_tarea']) ? (int)$r['id_resp_tarea'] : null,
            ':nombre'        => $r['nombre'] ?? '',
            ':correo'        => $r['mail'] ?? $r['correo'] ?? ''
        ]);
    }

    /**
     * Elimina todos los responsables de una tarea (para re-asignar).
     */
    public function deleteResponsables(int $idTarea): void
    {
        $sql = "DELETE FROM tareas_responsables WHERE id_tarea = :id_tarea";
        $st  = $this->db->prepare($sql);
        $st->execute([':id_tarea' => $idTarea]);
    }

    // ─── Adjuntos ─────────────────────────────────────────────

    /**
     * Obtiene los adjuntos activos de una tarea.
     */
    public function getAdjuntos(int $idTarea): array
    {
        $sql = "SELECT id, nombre_archivo, ruta_archivo, tipo_mime, tamanio, created_at
                FROM tareas_adjuntos
                WHERE id_tarea = :id_tarea AND eliminado = false
                ORDER BY created_at ASC";
        $st  = $this->db->prepare($sql);
        $st->execute([':id_tarea' => $idTarea]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Inserta un adjunto.
     */
    public function addAdjunto(array $data): int
    {
        $sql = "INSERT INTO tareas_adjuntos (id_tarea, nombre_archivo, ruta_archivo, tipo_mime, tamanio, created_by, created_at)
                VALUES (:id_tarea, :nombre_archivo, :ruta_archivo, :tipo_mime, :tamanio, :created_by, CURRENT_TIMESTAMP)";
        $st  = $this->db->prepare($sql);
        $st->execute([
            ':id_tarea'       => $data['id_tarea'],
            ':nombre_archivo' => $data['nombre_archivo'],
            ':ruta_archivo'   => $data['ruta_archivo'],
            ':tipo_mime'      => $data['tipo_mime'] ?? null,
            ':tamanio'        => $data['tamanio'] ?? null,
            ':created_by'     => $data['created_by'],
        ]);
        return $this->lastInsertId('tareas_adjuntos_id_seq');
    }

    /**
     * Eliminación lógica de adjunto.
     */
    public function deleteAdjunto(int $idAdjunto, int $idUsuario): ?string
    {
        // Obtener ruta antes de marcar eliminado
        $sel = $this->db->prepare("SELECT ruta_archivo FROM tareas_adjuntos WHERE id = :id AND eliminado = false");
        $sel->execute([':id' => $idAdjunto]);
        $row = $sel->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;

        $sql = "UPDATE tareas_adjuntos
                SET eliminado = true, deleted_by = :uid, deleted_at = CURRENT_TIMESTAMP
                WHERE id = :id";
        $st  = $this->db->prepare($sql);
        $st->execute([':id' => $idAdjunto, ':uid' => $idUsuario]);

        return $row['ruta_archivo'];
    }

    /**
     * Tarea dueña de un adjunto activo (null si el adjunto no existe o ya se eliminó).
     * Sirve para validar el acceso al adjunto a través de su tarea.
     */
    public function getIdTareaDeAdjunto(int $idAdjunto): ?int
    {
        $st = $this->db->prepare("SELECT id_tarea FROM tareas_adjuntos WHERE id = :id AND eliminado = false");
        $st->execute([':id' => $idAdjunto]);
        $idTarea = $st->fetchColumn();
        return $idTarea === false ? null : (int) $idTarea;
    }

    /**
     * Busca usuarios del sistema para el selector de responsables.
     *
     * El texto pasa por FiltrosBusqueda::condicionTexto(): todas las palabras
     * escritas, en cualquier orden y sin distinguir tildes.
     */
    // Los catálogos de este módulo (clientes, responsables) son globales, pero cada usuario solo
    // puede ver los suyos: si no, los buscadores muestran datos de otras empresas. Nivel 3 ve todo.

    /** Subconsulta con los id de las tareas que ve el usuario (misma regla que puedeVerTarea). */
    private function sqlTareasVisibles(int $idUsuario, array &$params): string
    {
        $st = $this->db->prepare("SELECT mail FROM usuarios WHERE id = :id");
        $st->execute([':id' => $idUsuario]);
        $mail = strtolower(trim((string) $st->fetchColumn()));

        $params[':vis_creador'] = $idUsuario;
        $params[':vis_resp']    = $idUsuario;
        $porCorreo = '';
        if ($mail !== '') {
            $porCorreo = ' OR LOWER(trv.correo_cache) = :vis_mail';
            $params[':vis_mail'] = $mail;
        }
        return "SELECT tv.id FROM tareas tv
                WHERE tv.eliminado = false
                  AND (tv.created_by = :vis_creador
                       OR EXISTS (SELECT 1 FROM tareas_responsables trv
                                  WHERE trv.id_tarea = tv.id AND (trv.id_usuario = :vis_resp{$porCorreo})))";
    }

    /** Clientes del catálogo que creó el usuario o que están en sus tareas. */
    private function filtroClientes(int $idUsuario, int $nivel, array &$params): string
    {
        if ($nivel >= 3) {
            return '';
        }
        $visibles = $this->sqlTareasVisibles($idUsuario, $params);
        $params[':cat_creador'] = $idUsuario;
        return " AND (clientes_tareas.created_by = :cat_creador
                 OR clientes_tareas.id IN (SELECT tc.id_cliente FROM tareas tc WHERE tc.id IN ({$visibles})))";
    }

    /** Responsables externos que creó el usuario o que están en sus tareas. */
    private function filtroResponsables(int $idUsuario, int $nivel, array &$params): string
    {
        if ($nivel >= 3) {
            return '';
        }
        $visibles = $this->sqlTareasVisibles($idUsuario, $params);
        $params[':cat_creador'] = $idUsuario;
        return " AND (responsables_tareas.created_by = :cat_creador
                 OR responsables_tareas.id IN (SELECT trc.id_resp_tarea FROM tareas_responsables trc WHERE trc.id_tarea IN ({$visibles})))";
    }

    /** El propio usuario, los de sus empresas activas y los que ya están en sus tareas. */
    private function filtroUsuarios(int $idUsuario, int $nivel, array &$params): string
    {
        if ($nivel >= 3) {
            return '';
        }
        $visibles = $this->sqlTareasVisibles($idUsuario, $params);
        $params[':cat_yo']  = $idUsuario;
        $params[':cat_emp'] = $idUsuario;
        return " AND (usuarios.id = :cat_yo
                 OR usuarios.id IN (SELECT otro.id_usuario
                                    FROM empresa_asignada mia
                                    JOIN empresas e ON e.id = mia.id_empresa AND e.estado = '1' AND e.eliminado = false
                                    JOIN empresa_asignada otro ON otro.id_empresa = mia.id_empresa
                                    WHERE mia.id_usuario = :cat_emp)
                 OR usuarios.id IN (SELECT tru.id_usuario FROM tareas_responsables tru WHERE tru.id_tarea IN ({$visibles})))";
    }

    /** ¿Puede asignar a este usuario del sistema? (incluye inactivos que ya están en sus tareas) */
    public function puedeUsarUsuario(int $idElegido, int $idUsuario, int $nivel): bool
    {
        $params = [];
        $filtro = $this->filtroUsuarios($idUsuario, $nivel, $params);
        $st = $this->db->prepare("SELECT 1 FROM usuarios WHERE id = :id{$filtro}");
        $st->execute([':id' => $idElegido] + $params);
        return (bool) $st->fetchColumn();
    }

    /** ¿Puede asignar a este responsable externo? */
    public function puedeUsarResponsable(int $idElegido, int $idUsuario, int $nivel): bool
    {
        $params = [];
        $filtro = $this->filtroResponsables($idUsuario, $nivel, $params);
        $st = $this->db->prepare("SELECT 1 FROM responsables_tareas WHERE id = :id{$filtro}");
        $st->execute([':id' => $idElegido] + $params);
        return (bool) $st->fetchColumn();
    }

    public function buscarUsuariosSistema(string $buscar, int $idUsuario, int $nivel, int $limit = 15): array
    {
        $params    = [];
        $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(['nombre', 'mail'], trim($buscar), $params, 'ac');
        $filtro    = $condicion !== '' ? "AND {$condicion}" : '';
        $alcance   = $this->filtroUsuarios($idUsuario, $nivel, $params);

        $sql = "SELECT id, nombre, mail, 'usuario' AS tipo
                FROM usuarios
                WHERE estado = 1
                  {$filtro}{$alcance}
                ORDER BY nombre ASC
                LIMIT :lim";
        $st  = $this->db->prepare($sql);
        foreach ($params as $ph => $valor) {
            $st->bindValue($ph, $valor);
        }
        $st->bindValue(':lim', $limit, PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Busca responsables propios (responsables_tareas) para el selector.
     */
    public function buscarResponsablesPropios(string $buscar, int $idUsuario, int $nivel, int $limit = 15): array
    {
        $params    = [];
        $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(
            ['nombre', 'correo', 'cedula'], trim($buscar), $params, 'ac'
        );
        $filtro    = $condicion !== '' ? "AND {$condicion}" : '';
        $filtro   .= $this->filtroResponsables($idUsuario, $nivel, $params);

        $sql = "SELECT id, cedula, nombre, correo AS mail, 'propio' AS tipo
                FROM responsables_tareas
                WHERE eliminado = false
                  {$filtro}
                ORDER BY nombre ASC
                LIMIT :lim";
        $st  = $this->db->prepare($sql);
        foreach ($params as $ph => $valor) {
            $st->bindValue($ph, $valor);
        }
        $st->bindValue(':lim', $limit, PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ─── CRUD responsables_tareas ─────────────────────────────────

    public function createResponsableTarea(array $data): int
    {
        $sql = "INSERT INTO responsables_tareas (cedula, nombre, correo, telefono, created_by, created_at)
                VALUES (:cedula, :nombre, :correo, :telefono, :created_by, CURRENT_TIMESTAMP)";
        $st  = $this->db->prepare($sql);
        $st->execute([
            ':cedula'     => $data['cedula'] ?? null,
            ':nombre'     => $data['nombre'],
            ':correo'     => $data['correo'],
            ':telefono'   => $data['telefono'] ?? null,
            ':created_by' => $data['created_by'],
        ]);
        return $this->lastInsertId('responsables_tareas_id_seq');
    }

    public function findResponsableTareaByCedula(string $cedula, int $idUsuario, int $nivel): ?array
    {
        $params  = [':cedula' => $cedula];
        $alcance = $this->filtroResponsables($idUsuario, $nivel, $params);
        $sql = "SELECT * FROM responsables_tareas WHERE cedula = :cedula AND eliminado = false{$alcance} LIMIT 1";
        $st  = $this->db->prepare($sql);
        $st->execute($params);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function findResponsableTareaByNameEmail(string $nombre, string $email, int $idUsuario, int $nivel): ?array
    {
        $nombre = trim($nombre);
        $email  = trim($email);
        if ($nombre === '') {
            return null;
        }
        // Dedup por ENTIDAD: mismo nombre (y mismo correo si se proporcionó).
        // NO deduplicar solo por correo: dos responsables pueden compartir un correo
        // (p. ej. un correo de empresa), y hacerlo reutilizaba/pisaba al equivocado.
        $alcanceParams = [];
        $alcance = $this->filtroResponsables($idUsuario, $nivel, $alcanceParams);
        if ($email !== '') {
            $sql = "SELECT * FROM responsables_tareas
                    WHERE UPPER(nombre) = UPPER(:nombre) AND UPPER(correo) = UPPER(:email)
                      AND eliminado = false{$alcance}
                    LIMIT 1";
            $params = [':nombre' => $nombre, ':email' => $email];
        } else {
            $sql = "SELECT * FROM responsables_tareas
                    WHERE UPPER(nombre) = UPPER(:nombre)
                      AND eliminado = false{$alcance}
                    LIMIT 1";
            $params = [':nombre' => $nombre];
        }
        $st = $this->db->prepare($sql);
        $st->execute($params + $alcanceParams);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function updateResponsableTarea(int $id, array $data): bool
    {
        $sql = "UPDATE responsables_tareas
                SET cedula = :cedula, nombre = :nombre, correo = :correo,
                    telefono = :telefono, updated_by = :updated_by, updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND eliminado = false";
        $st  = $this->db->prepare($sql);
        return $st->execute([
            ':cedula'     => $data['cedula'] ?? null,
            ':nombre'     => $data['nombre'],
            ':correo'     => $data['correo'],
            ':telefono'   => $data['telefono'] ?? null,
            ':updated_by' => $data['updated_by'],
            ':id'         => $id,
        ]);
    }
    public function findClienteTareaById(int $id, int $idUsuario, int $nivel): ?array
    {
        $params  = [':id' => $id];
        $alcance = $this->filtroClientes($idUsuario, $nivel, $params);
        $sql = "SELECT * FROM clientes_tareas WHERE id = :id AND eliminado = false{$alcance} LIMIT 1";
        $st  = $this->db->prepare($sql);
        $st->execute($params);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Busca en clientes_tareas para el selector del modal.
     * También busca en clientes de empresa para importar.
     */
    public function buscarClientesTareas(string $buscar, int $idUsuario, int $nivel, int $limit = 20): array
    {
        $params    = [];
        $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(
            ['nombre', 'correo', 'ruc'], trim($buscar), $params, 'ac'
        );
        $filtro    = $condicion !== '' ? "AND {$condicion}" : '';
        $filtro   .= $this->filtroClientes($idUsuario, $nivel, $params);

        $sql = "SELECT id, ruc, nombre, correo, 'propio' AS origen
                FROM clientes_tareas
                WHERE eliminado = false
                  {$filtro}
                ORDER BY nombre ASC
                LIMIT :lim";
        $st  = $this->db->prepare($sql);
        foreach ($params as $ph => $valor) {
            $st->bindValue($ph, $valor);
        }
        $st->bindValue(':lim', $limit, PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Busca clientes de la tabla operativa clientes (para importar al módulo).
     */
    public function buscarClientesEmpresa(string $buscar, ?int $idEmpresa = null, int $limit = 15): array
    {
        // Sin empresa activa no se busca: saldrían clientes de todas las empresas.
        if ($idEmpresa === null || $idEmpresa <= 0) {
            return [];
        }
        $params    = [];
        $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(
            ['c.nombre', 'c.email', 'c.identificacion'], trim($buscar), $params, 'ac'
        );
        $filtro    = $condicion !== '' ? "AND {$condicion}" : '';

        $sql = "SELECT DISTINCT c.id, c.identificacion AS ruc, c.nombre,
                       COALESCE(c.email, '') AS correo, 'empresa' AS origen
                FROM clientes c
                WHERE c.id_empresa = :id_empresa AND c.eliminado = false
                  {$filtro}
                ORDER BY c.nombre ASC LIMIT :lim";

        $st  = $this->db->prepare($sql);
        foreach ($params as $ph => $valor) {
            $st->bindValue($ph, $valor);
        }
        $st->bindValue(':lim', $limit, PDO::PARAM_INT);
        $st->bindValue(':id_empresa', $idEmpresa, PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtiene correos de un cliente de clientes_tareas por nombre.
     */
    public function getCorreosClienteTarea(string $nombre, int $idUsuario, int $nivel): array
    {
        $params = [':nombre' => $nombre];
        $alcance = $this->filtroClientes($idUsuario, $nivel, $params);
        $sql = "SELECT id, ruc, nombre, correo
                FROM clientes_tareas
                WHERE eliminado = false
                  AND UPPER(nombre) = UPPER(:nombre)
                  AND correo IS NOT NULL AND correo <> ''{$alcance}
                ORDER BY correo ASC";
        $st  = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ─── CRUD clientes_tareas ─────────────────────────────────

    public function createClienteTarea(array $data): int
    {
        $sql = "INSERT INTO clientes_tareas (ruc, nombre, correo, telefono, created_by, created_at)
                VALUES (:ruc, :nombre, :correo, :telefono, :created_by, CURRENT_TIMESTAMP)";
        $st  = $this->db->prepare($sql);
        $st->execute([
            ':ruc'        => $data['ruc'] ?? null,
            ':nombre'     => $data['nombre'],
            ':correo'     => $data['correo'],
            ':telefono'   => $data['telefono'] ?? null,
            ':created_by' => $data['created_by'],
        ]);
        return $this->lastInsertId('clientes_tareas_id_seq');
    }

    public function findClienteTareaByRuc(string $ruc, int $idUsuario, int $nivel): ?array
    {
        $params  = [':ruc' => $ruc];
        $alcance = $this->filtroClientes($idUsuario, $nivel, $params);
        $sql = "SELECT * FROM clientes_tareas WHERE ruc = :ruc AND eliminado = false{$alcance} LIMIT 1";
        $st  = $this->db->prepare($sql);
        $st->execute($params);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function findClienteTareaByNameEmail(string $nombre, string $email, int $idUsuario, int $nivel): ?array
    {
        $nombre = trim($nombre);
        $email  = trim($email);
        if ($nombre === '') {
            return null;
        }
        // Dedup por ENTIDAD: mismo nombre (y mismo correo si se proporcionó).
        // NO deduplicar solo por correo: dos empresas/clientes pueden compartir un correo,
        // y hacerlo pisaba el nombre nuevo con el del otro registro al actualizar.
        $alcanceParams = [];
        $alcance = $this->filtroClientes($idUsuario, $nivel, $alcanceParams);
        if ($email !== '') {
            $sql = "SELECT * FROM clientes_tareas
                    WHERE UPPER(nombre) = UPPER(:nombre) AND UPPER(correo) = UPPER(:email)
                      AND eliminado = false{$alcance}
                    LIMIT 1";
            $params = [':nombre' => $nombre, ':email' => $email];
        } else {
            $sql = "SELECT * FROM clientes_tareas
                    WHERE UPPER(nombre) = UPPER(:nombre)
                      AND eliminado = false{$alcance}
                    LIMIT 1";
            $params = [':nombre' => $nombre];
        }
        $st = $this->db->prepare($sql);
        $st->execute($params + $alcanceParams);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function updateClienteTarea(int $id, array $data): bool
    {
        $sql = "UPDATE clientes_tareas
                SET ruc = :ruc, nombre = :nombre, correo = :correo,
                    telefono = :telefono, updated_by = :updated_by, updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND eliminado = false";
        $st  = $this->db->prepare($sql);
        return $st->execute([
            ':ruc'        => $data['ruc'] ?? null,
            ':nombre'     => $data['nombre'],
            ':correo'     => $data['correo'],
            ':telefono'   => $data['telefono'] ?? null,
            ':updated_by' => $data['updated_by'],
            ':id'         => $id,
        ]);
    }

    public function getAlertaTareasCount(int $idUsuario): int
    {
        $sql = "SELECT COUNT(*) 
                FROM tareas t
                WHERE t.eliminado = false 
                  AND (
                    t.estado = 'vencida' 
                    OR (t.estado = 'por_realizar' AND t.fecha_tarea <= (CURRENT_DATE + INTERVAL '2 days'))
                  )
                  AND (
                    t.created_by = :id_usuario 
                    OR t.id IN (
                      SELECT id_tarea FROM tareas_responsables 
                      WHERE id_usuario = :id_usuario_rep
                         OR (:u_mail <> '' AND LOWER(correo_cache) = :u_mail_aux)
                    )
                  )";
        $selMail = $this->db->prepare("SELECT mail FROM usuarios WHERE id = :id_u");
        $selMail->execute([':id_u' => $idUsuario]);
        $uMail = strtolower(trim((string)$selMail->fetchColumn()));

        $st = $this->db->prepare($sql);
        $st->execute([
            ':id_usuario'      => $idUsuario,
            ':id_usuario_rep'  => $idUsuario,
            ':u_mail'          => $uMail,
            ':u_mail_aux'      => $uMail
        ]);
        return (int)$st->fetchColumn();
    }

    /**
     * Desglose para la campana del navbar: cuántas tareas del usuario están VENCIDAS
     * y cuántas POR VENCER (dentro de 2 días). Mismo criterio de visibilidad que
     * getAlertaTareasCount (creadas por el usuario o donde es responsable).
     *
     *   vencidas   = estado 'vencida' o 'por_realizar' con fecha ya pasada
     *   por_vencer = 'por_realizar' con fecha entre hoy y hoy+2
     * (rangos disjuntos → el total = vencidas + por_vencer coincide con getAlertaTareasCount)
     *
     * @return array{vencidas:int,por_vencer:int}
     */
    public function getAlertaTareasDetalle(int $idUsuario): array
    {
        $selMail = $this->db->prepare("SELECT mail FROM usuarios WHERE id = :id_u");
        $selMail->execute([':id_u' => $idUsuario]);
        $uMail = strtolower(trim((string) $selMail->fetchColumn()));

        $sql = "SELECT
                  COUNT(*) FILTER (
                     WHERE t.estado = 'vencida'
                        OR (t.estado = 'por_realizar' AND t.fecha_tarea < CURRENT_DATE)
                  ) AS vencidas,
                  COUNT(*) FILTER (
                     WHERE t.estado = 'por_realizar'
                       AND t.fecha_tarea >= CURRENT_DATE
                       AND t.fecha_tarea <= CURRENT_DATE + 2
                  ) AS por_vencer
                FROM tareas t
                WHERE t.eliminado = false
                  AND (
                    t.created_by = :id_usuario
                    OR t.id IN (
                      SELECT id_tarea FROM tareas_responsables
                      WHERE id_usuario = :id_usuario_rep
                         OR (:u_mail <> '' AND LOWER(correo_cache) = :u_mail_aux)
                    )
                  )";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':id_usuario'     => $idUsuario,
            ':id_usuario_rep' => $idUsuario,
            ':u_mail'         => $uMail,
            ':u_mail_aux'     => $uMail,
        ]);
        $row = $st->fetch(\PDO::FETCH_ASSOC) ?: [];
        return [
            'vencidas'   => (int) ($row['vencidas'] ?? 0),
            'por_vencer' => (int) ($row['por_vencer'] ?? 0),
        ];
    }

    /**
     * Lista de la campana del navbar: las tareas VENCIDAS y POR VENCER del usuario,
     * con el mismo criterio y la misma visibilidad que getAlertaTareasDetalle (así el
     * total de cada grupo cuadra con el badge).
     *
     * Trae hasta $limite tareas por grupo, de la más cercana a hoy hacia afuera: las
     * vencidas de la más reciente a la más antigua y las por vencer de la más próxima
     * a la más lejana. Cada fila lleva el total real de su grupo (total_grupo), para
     * poder avisar cuántas quedaron fuera de la lista.
     *
     *   grupo = 'vencida'    → estado 'vencida' o 'por_realizar' con fecha ya pasada
     *   grupo = 'por_vencer' → 'por_realizar' con fecha entre hoy y hoy+2
     *   dias  = fecha_tarea - hoy (negativo si ya venció)
     *
     * @return array<int,array<string,mixed>>
     */
    public function getAlertaTareasLista(int $idUsuario, int $limite): array
    {
        $selMail = $this->db->prepare("SELECT mail FROM usuarios WHERE id = :id_u");
        $selMail->execute([':id_u' => $idUsuario]);
        $uMail = strtolower(trim((string) $selMail->fetchColumn()));

        $sql = "WITH alertas AS (
                    SELECT t.id, t.cliente_nombre, t.fecha_tarea, t.id_obligacion,
                           CASE WHEN t.estado = 'vencida' OR t.fecha_tarea < CURRENT_DATE
                                THEN 'vencida' ELSE 'por_vencer' END AS grupo
                    FROM tareas t
                    WHERE t.eliminado = false
                      AND (
                        t.estado = 'vencida'
                        OR (t.estado = 'por_realizar' AND t.fecha_tarea <= CURRENT_DATE + 2)
                      )
                      AND (
                        t.created_by = :id_usuario
                        OR t.id IN (
                          SELECT id_tarea FROM tareas_responsables
                          WHERE id_usuario = :id_usuario_rep
                             OR (:u_mail <> '' AND LOWER(correo_cache) = :u_mail_aux)
                        )
                      )
                ), numeradas AS (
                    SELECT a.*,
                           COUNT(*) OVER (PARTITION BY a.grupo) AS total_grupo,
                           ROW_NUMBER() OVER (
                               PARTITION BY a.grupo
                               ORDER BY ABS(a.fecha_tarea - CURRENT_DATE), a.id
                           ) AS rn
                    FROM alertas a
                )
                SELECT n.id, n.cliente_nombre, n.fecha_tarea, n.grupo, n.total_grupo,
                       (n.fecha_tarea - CURRENT_DATE) AS dias,
                       co.nombre AS obligacion
                FROM numeradas n
                LEFT JOIN cat_obligaciones co ON co.id = n.id_obligacion
                WHERE n.rn <= CAST(:limite AS INTEGER)
                ORDER BY n.grupo, n.rn";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':id_usuario'     => $idUsuario,
            ':id_usuario_rep' => $idUsuario,
            ':u_mail'         => $uMail,
            ':u_mail_aux'     => $uMail,
            ':limite'         => $limite,
        ]);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Tareas VENCIDAS o POR VENCER (fecha dentro de $dias) con su responsable resuelto
     * (correo + nombre). Devuelve una fila por (tarea, responsable). Es GLOBAL: la tabla
     * `tareas` no depende de empresa. Para el recordatorio diario por correo.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getTareasVencidasYPorVencer(int $dias): array
    {
        $sql = "SELECT t.id,
                       t.cliente_nombre,
                       t.fecha_tarea,
                       t.estado,
                       co.nombre AS obligacion,
                       LOWER(COALESCE(NULLIF(TRIM(u.mail), ''), NULLIF(TRIM(rt.correo), ''), NULLIF(TRIM(tr.correo_cache), '')))  AS resp_correo,
                       COALESCE(NULLIF(TRIM(u.nombre), ''), NULLIF(TRIM(rt.nombre), ''), NULLIF(TRIM(tr.nombre_cache), ''))        AS resp_nombre
                FROM tareas t
                JOIN tareas_responsables tr    ON tr.id_tarea = t.id
                LEFT JOIN usuarios u           ON u.id  = tr.id_usuario
                LEFT JOIN responsables_tareas rt ON rt.id = tr.id_resp_tarea
                LEFT JOIN cat_obligaciones co  ON co.id = t.id_obligacion
                WHERE t.eliminado = false
                  AND t.archivada = false
                  AND (
                        t.estado = 'vencida'
                        OR (t.estado = 'por_realizar' AND t.fecha_tarea <= CURRENT_DATE + CAST(:dias AS INTEGER))
                      )
                ORDER BY resp_correo, t.fecha_tarea ASC";
        $st = $this->db->prepare($sql);
        $st->execute([':dias' => $dias]);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Marca como 'vencida' toda tarea 'por_realizar' cuya fecha ya pasó.
     * Mantiene la columna estado consistente con la fecha (para filtros/reportes).
     * @return int Número de tareas actualizadas.
     */
    public function marcarVencidasPorFecha(): int
    {
        $sql = "UPDATE tareas
                   SET estado = 'vencida', updated_at = NOW()
                 WHERE estado = 'por_realizar'
                   AND fecha_tarea < CURRENT_DATE
                   AND eliminado = false
                   AND archivada = false";
        return (int) $this->db->exec($sql);
    }

    // ─── Clientes: listado + combo de obligaciones vigentes ──────

    /**
     * Listado paginado de clientes CON obligaciones vigentes ("Detalle por cliente").
     * Nivel 3 (superadmin) ve todos; el resto solo clientes cuyas tareas vigentes
     * creó o donde figura como responsable (mismo criterio de "registros propios"
     * que getListado()).
     */
    public function getClientesListado(string $buscar, int $page, int $perPage, string $ordenCol, string $ordenDir, int $idUsuario, int $nivel): array
    {
        $colsPermitidas = ['nombre', 'ruc', 'correo', 'created_at', 'obligaciones_vigentes'];
        $orden    = in_array($ordenCol, $colsPermitidas, true) ? $ordenCol : 'nombre';
        $ordenDir = strtoupper($ordenDir) === 'DESC' ? 'DESC' : 'ASC';

        $visSql = 't.eliminado = false AND t.archivada = false';
        $params = [];
        if ($nivel < 3) {
            $selMail = $this->db->prepare("SELECT mail FROM usuarios WHERE id = :id_u");
            $selMail->execute([':id_u' => $idUsuario]);
            $uMail = strtolower(trim((string) $selMail->fetchColumn()));

            $visSql .= " AND (
                t.created_by = :id_usuario
                OR t.id IN (
                    SELECT id_tarea FROM tareas_responsables
                    WHERE id_usuario = :id_usuario_aux
                       OR (:u_mail <> '' AND LOWER(correo_cache) = :u_mail_aux)
                )
            )";
            $params[':id_usuario']     = $idUsuario;
            $params[':id_usuario_aux'] = $idUsuario;
            $params[':u_mail']         = $uMail;
            $params[':u_mail_aux']     = $uMail;
        }

        $buscarSql = '';
        if ($buscar !== '') {
            // Todas las palabras escritas, en cualquier orden y sin distinguir tildes.
            $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(
                ['c.nombre', 'c.ruc', 'c.correo'], $buscar, $params, 'ac'
            );
            if ($condicion !== '') {
                $buscarSql = " AND {$condicion}";
            }
        }

        // Subconsulta única (evita repetir los mismos parámetros con nombre dos veces
        // en la misma sentencia, que PDO/pgsql no soporta de forma confiable).
        $baseSql = "FROM clientes_tareas c
                     JOIN (
                         SELECT id_cliente, COUNT(DISTINCT id_obligacion) AS n
                         FROM tareas t
                         WHERE {$visSql}
                         GROUP BY id_cliente
                     ) v ON v.id_cliente = c.id AND v.n > 0
                     WHERE c.eliminado = false{$buscarSql}";

        $countSt = $this->db->prepare("SELECT COUNT(*) {$baseSql}");
        $countSt->execute($params);
        $total = (int) $countSt->fetchColumn();

        $offset = ($page - 1) * $perPage;
        $sql = "SELECT c.id, c.ruc, c.nombre, c.correo, c.telefono, c.created_at, v.n AS obligaciones_vigentes
                {$baseSql}
                ORDER BY {$orden} {$ordenDir}
                LIMIT :lim OFFSET :off";
        $st = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $st->bindValue($k, $v);
        }
        $st->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $st->bindValue(':off', $offset, PDO::PARAM_INT);
        $st->execute();

        return ['rows' => $st->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
    }

    /**
     * Combo vigente de un cliente: una fila por cada obligación con tarea activa
     * (no archivada), tomando la más reciente por obligación. Nivel 3 ve todas; el
     * resto solo las tareas que creó o donde es responsable — mismo criterio que
     * getClientesListado(), así el combo cuadra con su contador "N vigentes".
     */
    public function getComboVigentePorCliente(int $idCliente, int $idUsuario, int $nivel): array
    {
        $visSql = '';
        $params = [':id_cliente' => $idCliente];
        if ($nivel < 3) {
            $selMail = $this->db->prepare("SELECT mail FROM usuarios WHERE id = :id_u");
            $selMail->execute([':id_u' => $idUsuario]);
            $uMail = strtolower(trim((string) $selMail->fetchColumn()));

            $visSql = " AND (
                t.created_by = :id_usuario
                OR t.id IN (
                    SELECT id_tarea FROM tareas_responsables
                    WHERE id_usuario = :id_usuario_aux
                       OR (:u_mail <> '' AND LOWER(correo_cache) = :u_mail_aux)
                )
            )";
            $params[':id_usuario']     = $idUsuario;
            $params[':id_usuario_aux'] = $idUsuario;
            $params[':u_mail']         = $uMail;
            $params[':u_mail_aux']     = $uMail;
        }

        $sql = "SELECT DISTINCT ON (t.id_obligacion)
                       t.id, t.id_obligacion, co.nombre AS obligacion_nombre,
                       t.periodicidad, t.fecha_tarea, t.estado
                FROM tareas t
                JOIN cat_obligaciones co ON co.id = t.id_obligacion
                WHERE t.id_cliente = :id_cliente AND t.eliminado = false AND t.archivada = false{$visSql}
                ORDER BY t.id_obligacion, t.fecha_tarea DESC";
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Tareas por realizar, vencidas o realizadas (no canceladas ni archivadas) de un cliente en las
     * que figura un responsable dado. Mismo criterio de visibilidad que el combo:
     * nivel 3 todas; el resto, las que creó o en las que es responsable.
     *
     * El responsable se identifica por id_usuario, si no por id_resp_tarea y, si no
     * tiene ninguno, por nombre + correo guardados en la vinculación.
     *
     * @param array $resp ['id_usuario'?, 'id_resp_tarea'?, 'nombre'?, 'correo'?]
     * @return int[]
     */
    public function getTareasClienteConResponsable(int $idCliente, array $resp, int $idUsuario, int $nivel): array
    {
        $params = [':id_cliente' => $idCliente];
        $condResp = $this->condicionResponsable($resp, $params);

        $visSql = '';
        if ($nivel < 3) {
            $selMail = $this->db->prepare("SELECT mail FROM usuarios WHERE id = :id_u");
            $selMail->execute([':id_u' => $idUsuario]);
            $uMail = strtolower(trim((string) $selMail->fetchColumn()));

            $visSql = " AND (
                t.created_by = :id_usuario
                OR t.id IN (
                    SELECT id_tarea FROM tareas_responsables
                    WHERE id_usuario = :id_usuario_aux
                       OR (:u_mail <> '' AND LOWER(correo_cache) = :u_mail_aux)
                )
            )";
            $params[':id_usuario']     = $idUsuario;
            $params[':id_usuario_aux'] = $idUsuario;
            $params[':u_mail']         = $uMail;
            $params[':u_mail_aux']     = $uMail;
        }

        $sql = "SELECT t.id
                FROM tareas t
                WHERE t.id_cliente = :id_cliente
                  AND t.eliminado = false
                  AND t.archivada = false
                  AND t.estado IN ('por_realizar', 'vencida', 'realizada_continua', 'realizada_finalizada')
                  AND EXISTS (SELECT 1 FROM tareas_responsables tr WHERE tr.id_tarea = t.id AND {$condResp})
                  {$visSql}
                ORDER BY t.id";
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Quita de la tarea las vinculaciones de un responsable (ver condicionResponsable).
     */
    public function quitarResponsable(int $idTarea, array $resp): void
    {
        $params = [':id_tarea' => $idTarea];
        $condResp = $this->condicionResponsable($resp, $params);
        $st = $this->db->prepare("DELETE FROM tareas_responsables tr WHERE tr.id_tarea = :id_tarea AND {$condResp}");
        $st->execute($params);
    }

    /**
     * true si el responsable ya está vinculado a la tarea.
     */
    public function tieneResponsable(int $idTarea, array $resp): bool
    {
        $params = [':id_tarea' => $idTarea];
        $condResp = $this->condicionResponsable($resp, $params);
        $st = $this->db->prepare("SELECT 1 FROM tareas_responsables tr WHERE tr.id_tarea = :id_tarea AND {$condResp} LIMIT 1");
        $st->execute($params);
        return (bool) $st->fetchColumn();
    }

    /** Condición SQL (alias tr) que identifica a un responsable dentro de tareas_responsables. */
    private function condicionResponsable(array $resp, array &$params): string
    {
        if (!empty($resp['id_usuario'])) {
            $params[':resp_id_usuario'] = (int) $resp['id_usuario'];
            return 'tr.id_usuario = :resp_id_usuario';
        }
        if (!empty($resp['id_resp_tarea'])) {
            $params[':resp_id_resp'] = (int) $resp['id_resp_tarea'];
            return 'tr.id_resp_tarea = :resp_id_resp';
        }
        $params[':resp_nombre'] = mb_strtolower(trim((string) ($resp['nombre'] ?? '')), 'UTF-8');
        $params[':resp_correo'] = mb_strtolower(trim((string) ($resp['correo'] ?? '')), 'UTF-8');
        return "tr.id_usuario IS NULL AND tr.id_resp_tarea IS NULL
                AND LOWER(TRIM(COALESCE(tr.nombre_cache, ''))) = :resp_nombre
                AND LOWER(TRIM(COALESCE(tr.correo_cache, ''))) = :resp_correo";
    }

    /**
     * true si el cliente ya tiene una tarea activa (no archivada) para esa obligación.
     */
    public function existeObligacionActivaParaCliente(int $idCliente, int $idObligacion): bool
    {
        $sql = "SELECT 1 FROM tareas
                WHERE id_cliente = :id_cliente AND id_obligacion = :id_obligacion
                  AND eliminado = false AND archivada = false
                LIMIT 1";
        $st = $this->db->prepare($sql);
        $st->execute([':id_cliente' => $idCliente, ':id_obligacion' => $idObligacion]);
        return (bool) $st->fetchColumn();
    }
}
