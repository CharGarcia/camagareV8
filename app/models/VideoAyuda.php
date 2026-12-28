<?php
/**
 * Modelo VideoAyuda - Catálogo GLOBAL de videos de ayuda del sistema.
 * Tabla: videos_ayuda (sin id_empresa; ayuda única para toda la aplicación).
 *
 * Acceso a datos puro con PDO y consultas preparadas (CLAUDE.md §6).
 * La lógica de negocio (subida de archivo, transacción y auditoría) vive en
 * App\Services\VideoAyudaService.
 */

declare(strict_types=1);

namespace App\models;

class VideoAyuda extends BaseModel
{
    /** Columnas permitidas para ordenar el listado de gestión. */
    public const COLUMNAS_ORDEN = ['titulo', 'categoria', 'orden', 'estado', 'tamano_bytes', 'vistas', 'created_at'];

    /**
     * Videos visibles para el visor (cualquier usuario autenticado):
     * activos y no eliminados. Al buscar basta que aparezca alguna de las palabras (la gente
     * escribe frases): salen primero los que tienen más palabras y luego los más parecidos.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getVisibles(string $buscar = '', ?int $idUsuario = null): array
    {
        // "liked" = si el usuario actual ya dio like (para pintar el corazón).
        $params = [];
        if ($idUsuario !== null) {
            $likedSql = "EXISTS (SELECT 1 FROM videos_ayuda_likes l WHERE l.id_video = videos_ayuda.id AND l.id_usuario = :u_liked) AS liked";
            $params[':u_liked'] = $idUsuario;
        } else {
            $likedSql = "FALSE AS liked";
        }
        $sql = "SELECT id, titulo, descripcion, categoria, etiquetas, mime_type, tamano_bytes, orden,
                       estado, compartible, token_publico,
                       COALESCE(likes, 0) AS likes,
                       (SELECT string_agg(vm.ruta_modulo, ',' ORDER BY vm.ruta_modulo)
                        FROM videos_ayuda_modulos vm WHERE vm.id_video = videos_ayuda.id) AS modulos,
                       $likedSql
                FROM videos_ayuda
                WHERE eliminado = FALSE AND estado = 'activo'";
        [$sql, $relevancia] = $this->aplicarBusqueda($sql, $buscar, $params, false);
        $sql .= " ORDER BY {$relevancia}orden ASC, categoria ASC NULLS FIRST, titulo ASC";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Listado para la pantalla de gestión (superadmin): todos los no eliminados.
     * Al buscar deben aparecer todas las palabras, en cualquier campo; con el orden de fábrica
     * sale primero lo más parecido, y si el usuario eligió una columna manda esa.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getAll(string $ordenCol = 'orden', string $ordenDir = 'ASC', string $buscar = ''): array
    {
        $col = in_array($ordenCol, self::COLUMNAS_ORDEN, true) ? $ordenCol : 'orden';
        $dir = strtoupper($ordenDir) === 'DESC' ? 'DESC' : 'ASC';

        $sql = "SELECT id, titulo, descripcion, categoria, etiquetas, archivo, nombre_original,
                       mime_type, tamano_bytes, orden, estado, vistas, COALESCE(likes,0) AS likes, created_at,
                       compartible, token_publico, vistas_publicas,
                       (SELECT string_agg(vm.ruta_modulo, ',' ORDER BY vm.ruta_modulo)
                        FROM videos_ayuda_modulos vm WHERE vm.id_video = videos_ayuda.id) AS modulos
                FROM videos_ayuda
                WHERE eliminado = FALSE";
        $params = [];
        [$sql, $relevancia] = $this->aplicarBusqueda($sql, $buscar, $params, true);
        if ($col !== 'orden' || $dir !== 'ASC') {
            $relevancia = '';
        }
        $sql .= " ORDER BY {$relevancia}{$col} {$dir}, id DESC";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Palabras que no distinguen un video de otro; se ignoran si la búsqueda trae alguna más. */
    private const PALABRAS_VACIAS = [
        'quiero', 'quisiera', 'necesito', 'puedo', 'puede', 'hacer', 'crear', 'ver', 'como', 'para', 'por', 'que', 'con',
        'un', 'una', 'uno', 'unos', 'unas', 'el', 'la', 'los', 'las', 'de', 'del', 'en', 'al', 'mi', 'mis', 'su', 'sus', 'lo', 'se', 'a', 'y', 'e', 'o',
        'sobre', 'este', 'esta', 'video', 'videos', 'ayuda',
    ];

    /** Dónde se busca => peso: cuánto acerca el video a lo buscado. */
    private const CAMPOS_BUSQUEDA = [
        'titulo'      => 8,
        'etiquetas'   => 4,
        "replace(modulos, 'modulos/', '')" => 3,
        'categoria'   => 2,
        'descripcion' => 1,
    ];

    /**
     * Envuelve un listado de videos (que traiga `modulos`) para que deje solo los que coinciden.
     *
     * @param array<string,mixed> $params
     * @param bool $todas true: deben aparecer todas las palabras; false: basta una
     * @return array{0:string,1:string} la consulta y el inicio del ORDER BY por parecido ('' sin búsqueda)
     */
    private function aplicarBusqueda(string $sql, string $buscar, array &$params, bool $todas): array
    {
        $columnas = $condicion = $hallada = $nombres = [];
        foreach ($this->pesosBusqueda($buscar, $params) as $i => $peso) {
            $columnas[] = "{$peso} AS peso_{$i}";
            $condicion[] = "peso_{$i} > 0";
            $hallada[] = "(peso_{$i} > 0)::int";
            $nombres[] = "peso_{$i}";
        }
        if ($columnas === []) {
            return [$sql, ''];
        }
        return [
            'SELECT * FROM (SELECT v.*, ' . implode(', ', $columnas) . " FROM ({$sql}) v) b WHERE ("
                . implode($todas ? ' AND ' : ' OR ', $condicion) . ')',
            '(' . implode(' + ', $hallada) . ') DESC, (' . implode(' + ', $nombres) . ') DESC, ',
        ];
    }

    /**
     * Una columna `peso_N` por palabra buscada, sobre un listado de videos: 0 si la palabra no
     * aparece en ningún campo. Ignora tildes y mayúsculas, y compara por raíz («empleados» =
     * «empleado», «pagar» = «pagos») con el diccionario español de PostgreSQL. También acepta la
     * palabra a medio escribir («emplea»), pero solo desde su inicio: «rol» no encuentra «control».
     *
     * @param array<string,mixed> $params
     * @return list<string> expresiones SQL; vacío si no hay nada que buscar
     */
    private function pesosBusqueda(string $buscar, array &$params): array
    {
        $texto = strtr(mb_strtolower($buscar, 'UTF-8'), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        $palabras = array_values(array_unique(preg_split('/[^a-z0-9]+/', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: []));
        $utiles = array_values(array_diff($palabras, self::PALABRAS_VACIAS));
        $palabras = array_slice($utiles !== [] ? $utiles : $palabras, 0, 8);

        $pesos = [];
        foreach ($palabras as $i => $palabra) {
            $suma = [];
            foreach (array_keys(self::CAMPOS_BUSQUEDA) as $j => $campo) {
                // Guiones, barras, comas y puntos separan palabras.
                $limpio = "' ' || regexp_replace(translate(lower(COALESCE({$campo}, '')), 'áéíóúüñ', 'aeiouun'), '[^a-z0-9]+', ' ', 'g')";
                $params[":raiz_{$i}_{$j}"] = $palabra;
                $params[":inicio_{$i}_{$j}"] = '% ' . $palabra . '%';
                $suma[] = "CASE WHEN to_tsvector('spanish', {$limpio}) @@ plainto_tsquery('spanish', :raiz_{$i}_{$j})"
                    . " OR {$limpio} LIKE :inicio_{$i}_{$j} THEN " . self::CAMPOS_BUSQUEDA[$campo] . ' ELSE 0 END';
            }
            $pesos[] = implode(' + ', $suma);
        }
        return $pesos;
    }

    /**
     * Un video por id (no eliminado). Devuelve todas las columnas (incluye "archivo").
     */
    public function find(int $id): ?array
    {
        $st = $this->db->prepare(
            "SELECT * FROM videos_ayuda WHERE id = :id AND eliminado = FALSE LIMIT 1"
        );
        $st->execute([':id' => $id]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Inserta un video. Retorna el id generado.
     *
     * @param array{titulo:string,descripcion:?string,categoria:?string,archivo:string,
     *   nombre_original:?string,mime_type:?string,tamano_bytes:int,orden:int,estado:string,
     *   created_by:?int} $data
     */
    public function crear(array $data): int
    {
        $sql = "INSERT INTO videos_ayuda
                    (titulo, descripcion, categoria, etiquetas, archivo, nombre_original, mime_type,
                     tamano_bytes, orden, estado, created_by, updated_by)
                VALUES
                    (:titulo, :descripcion, :categoria, :etiquetas, :archivo, :nombre_original, :mime_type,
                     :tamano_bytes, :orden, :estado, :created_by, :created_by)
                RETURNING id";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':titulo'          => $data['titulo'],
            ':descripcion'     => $data['descripcion'] ?? null,
            ':categoria'       => $data['categoria'] ?? null,
            ':etiquetas'       => $data['etiquetas'] ?? null,
            ':archivo'         => $data['archivo'],
            ':nombre_original' => $data['nombre_original'] ?? null,
            ':mime_type'       => $data['mime_type'] ?? null,
            ':tamano_bytes'    => $data['tamano_bytes'] ?? 0,
            ':orden'           => $data['orden'] ?? 0,
            ':estado'          => $data['estado'] ?? 'activo',
            ':created_by'      => $data['created_by'] ?? null,
        ]);
        return (int) $st->fetchColumn();
    }

    /**
     * Actualiza los metadatos de un video. Si $archivo es null, conserva el archivo actual.
     *
     * @param array{titulo:string,descripcion:?string,categoria:?string,orden:int,
     *   estado:string,updated_by:?int,archivo?:?string,nombre_original?:?string,
     *   mime_type?:?string,tamano_bytes?:?int} $data
     */
    public function actualizar(int $id, array $data): bool
    {
        $sets = [
            'titulo = :titulo',
            'descripcion = :descripcion',
            'categoria = :categoria',
            'etiquetas = :etiquetas',
            'orden = :orden',
            'estado = :estado',
            'updated_by = :updated_by',
            'updated_at = CURRENT_TIMESTAMP',
        ];
        $params = [
            ':titulo'      => $data['titulo'],
            ':descripcion' => $data['descripcion'] ?? null,
            ':categoria'   => $data['categoria'] ?? null,
            ':etiquetas'   => $data['etiquetas'] ?? null,
            ':orden'       => $data['orden'] ?? 0,
            ':estado'      => $data['estado'] ?? 'activo',
            ':updated_by'  => $data['updated_by'] ?? null,
            ':id'          => $id,
        ];

        // Reemplazo del archivo (opcional).
        if (!empty($data['archivo'])) {
            $sets[] = 'archivo = :archivo';
            $sets[] = 'nombre_original = :nombre_original';
            $sets[] = 'mime_type = :mime_type';
            $sets[] = 'tamano_bytes = :tamano_bytes';
            $params[':archivo']         = $data['archivo'];
            $params[':nombre_original'] = $data['nombre_original'] ?? null;
            $params[':mime_type']       = $data['mime_type'] ?? null;
            $params[':tamano_bytes']    = $data['tamano_bytes'] ?? 0;
        }

        $sql = 'UPDATE videos_ayuda SET ' . implode(', ', $sets) . ' WHERE id = :id AND eliminado = FALSE';
        $st = $this->db->prepare($sql);
        return $st->execute($params);
    }

    /**
     * Incrementa el contador rápido de vistas de un video (activo, no eliminado).
     * Devuelve true si se incrementó (el video existe y está activo).
     */
    public function incrementarVista(int $id): bool
    {
        $st = $this->db->prepare(
            "UPDATE videos_ayuda
             SET vistas = COALESCE(vistas, 0) + 1
             WHERE id = :id AND eliminado = FALSE"
        );
        $st->execute([':id' => $id]);
        return $st->rowCount() > 0;
    }

    /**
     * Inserta el detalle de una reproducción (log de uso).
     */
    public function insertarVistaDetalle(int $idVideo, ?int $idUsuario, ?int $idEmpresa, string $ip, string $userAgent): void
    {
        $st = $this->db->prepare(
            "INSERT INTO videos_ayuda_vistas (id_video, id_usuario, id_empresa, ip, user_agent)
             VALUES (:v, :u, :e, :ip, :ua)"
        );
        $st->execute([
            ':v'  => $idVideo,
            ':u'  => $idUsuario,
            ':e'  => $idEmpresa,
            ':ip' => $ip,
            ':ua' => $userAgent,
        ]);
    }

    // ── Módulos donde se muestra y enlace público ───────────────────────

    /** La pantalla de Inicio (/home/index) también puede mostrar videos, aunque no es un módulo del menú. */
    public const RUTA_INICIO = 'home';

    /**
     * Pantalla de Inicio y módulos del menú, para elegir dónde se muestra un video.
     *
     * @return array<int,array{ruta:string,nombre_submodulo:string,nombre_modulo:string}>
     */
    public function getModulosMenu(): array
    {
        $sql = "SELECT DISTINCT ON (mm.nombre_modulo, sm.nombre_submodulo, sm.ruta)
                       sm.ruta, sm.nombre_submodulo, COALESCE(mm.nombre_modulo, '') AS nombre_modulo
                FROM submodulos_menu sm
                LEFT JOIN modulos_menu mm ON mm.id = sm.id_modulo
                WHERE sm.status = 1 AND sm.ruta LIKE 'modulos/%'
                ORDER BY mm.nombre_modulo, sm.nombre_submodulo, sm.ruta";
        $inicio = ['ruta' => self::RUTA_INICIO, 'nombre_submodulo' => 'Inicio', 'nombre_modulo' => 'Pantalla al ingresar'];
        return array_merge([$inicio], $this->db->query($sql)->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * Módulos que tienen al menos un video activo (para activar o desactivar su ícono).
     *
     * @return array<int,array{ruta:string,nombre:string}>
     */
    public function getModulosConVideo(): array
    {
        $sql = "SELECT vm.ruta_modulo AS ruta, COALESCE(MIN(sm.nombre_submodulo), 'Inicio') AS nombre
                FROM videos_ayuda_modulos vm
                INNER JOIN videos_ayuda v ON v.id = vm.id_video AND v.eliminado = FALSE AND v.estado = 'activo'
                LEFT JOIN submodulos_menu sm ON REPLACE(LOWER(sm.ruta), '_', '-') = vm.ruta_modulo AND sm.status = 1
                WHERE sm.id IS NOT NULL OR vm.ruta_modulo = '" . self::RUTA_INICIO . "'
                GROUP BY vm.ruta_modulo
                ORDER BY nombre";
        return $this->db->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<int,string> rutas normalizadas */
    public function getModulosDeVideo(int $idVideo): array
    {
        $st = $this->db->prepare('SELECT ruta_modulo FROM videos_ayuda_modulos WHERE id_video = :v ORDER BY ruta_modulo');
        $st->execute([':v' => $idVideo]);
        return array_map('strval', $st->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * Reemplaza los módulos de un video (tabla puente: el historial queda en log_sistema).
     *
     * @param array<int,string> $rutas ya normalizadas
     */
    public function reemplazarModulos(int $idVideo, array $rutas, int $idUsuario): void
    {
        $this->db->prepare('DELETE FROM videos_ayuda_modulos WHERE id_video = :v')->execute([':v' => $idVideo]);
        $st = $this->db->prepare(
            'INSERT INTO videos_ayuda_modulos (id_video, ruta_modulo, created_by) VALUES (:v, :r, :u)'
        );
        foreach ($rutas as $ruta) {
            $st->execute([':v' => $idVideo, ':r' => $ruta, ':u' => $idUsuario]);
        }
    }

    /**
     * Videos activos de un módulo (ruta normalizada).
     *
     * @return array<int,array<string,mixed>>
     */
    public function getPorModulo(string $ruta): array
    {
        $st = $this->db->prepare(
            "SELECT v.id, v.titulo, v.descripcion, v.estado, v.compartible, v.token_publico
             FROM videos_ayuda_modulos vm
             INNER JOIN videos_ayuda v ON v.id = vm.id_video
             WHERE vm.ruta_modulo = :r AND v.eliminado = FALSE AND v.estado = 'activo'
             ORDER BY v.orden ASC, v.titulo ASC"
        );
        $st->execute([':r' => $ruta]);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Enciende o apaga compartir. El código se crea la primera vez y se conserva. */
    public function guardarCompartible(int $id, bool $compartible, string $tokenNuevo): void
    {
        $st = $this->db->prepare(
            'UPDATE videos_ayuda
             SET compartible = CAST(:c AS BOOLEAN),
                 token_publico = CASE WHEN CAST(:c2 AS BOOLEAN) THEN COALESCE(token_publico, :t) ELSE token_publico END
             WHERE id = :id AND eliminado = FALSE'
        );
        $valor = $compartible ? 'true' : 'false';
        $st->execute([':c' => $valor, ':c2' => $valor, ':t' => $tokenNuevo, ':id' => $id]);
    }

    public function findPorToken(string $token): ?array
    {
        $st = $this->db->prepare(
            "SELECT id, titulo, descripcion, archivo, mime_type
             FROM videos_ayuda
             WHERE token_publico = :t AND compartible = TRUE AND eliminado = FALSE AND estado = 'activo'
             LIMIT 1"
        );
        $st->execute([':t' => $token]);
        return $st->fetch(\PDO::FETCH_ASSOC) ?: null;
    }

    public function incrementarVistaPublica(int $id): void
    {
        $this->db->prepare('UPDATE videos_ayuda SET vistas_publicas = vistas_publicas + 1 WHERE id = :id')
            ->execute([':id' => $id]);
    }

    // ── Likes ────────────────────────────────────────────────────────────

    /** ¿El usuario ya dio like a este video? */
    public function usuarioDioLike(int $idVideo, int $idUsuario): bool
    {
        $st = $this->db->prepare(
            "SELECT 1 FROM videos_ayuda_likes WHERE id_video = :v AND id_usuario = :u LIMIT 1"
        );
        $st->execute([':v' => $idVideo, ':u' => $idUsuario]);
        return (bool) $st->fetchColumn();
    }

    public function insertarLike(int $idVideo, int $idUsuario): void
    {
        // ON CONFLICT: si por concurrencia ya existe, no falla.
        $st = $this->db->prepare(
            "INSERT INTO videos_ayuda_likes (id_video, id_usuario) VALUES (:v, :u)
             ON CONFLICT (id_video, id_usuario) DO NOTHING"
        );
        $st->execute([':v' => $idVideo, ':u' => $idUsuario]);
    }

    public function eliminarLike(int $idVideo, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "DELETE FROM videos_ayuda_likes WHERE id_video = :v AND id_usuario = :u"
        );
        $st->execute([':v' => $idVideo, ':u' => $idUsuario]);
    }

    /** Cuenta real de likes (fuente de verdad = tabla de likes). */
    public function contarLikes(int $idVideo): int
    {
        $st = $this->db->prepare("SELECT COUNT(*) FROM videos_ayuda_likes WHERE id_video = :v");
        $st->execute([':v' => $idVideo]);
        return (int) $st->fetchColumn();
    }

    /** Sincroniza el contador rápido en videos_ayuda. */
    public function actualizarContadorLikes(int $idVideo, int $likes): void
    {
        $st = $this->db->prepare("UPDATE videos_ayuda SET likes = :n WHERE id = :v");
        $st->execute([':n' => $likes, ':v' => $idVideo]);
    }

    // ── Detalle de vistas (quién ha visto) ──────────────────────────────

    /**
     * Quién ha visto un video, agrupado por usuario: nombre, número de
     * reproducciones y última fecha. Ordenado por la más reciente.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getVistasDetalle(int $idVideo): array
    {
        $sql = "SELECT vv.id_usuario,
                       COALESCE(u.nombre, 'Usuario #' || vv.id_usuario) AS usuario,
                       COUNT(*)          AS reproducciones,
                       MAX(vv.created_at) AS ultima
                FROM videos_ayuda_vistas vv
                LEFT JOIN usuarios u ON u.id = vv.id_usuario
                WHERE vv.id_video = :v
                GROUP BY vv.id_usuario, u.nombre
                ORDER BY ultima DESC";
        $st = $this->db->prepare($sql);
        $st->execute([':v' => $idVideo]);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Eliminación lógica.
     */
    public function eliminarLogico(int $id, int $idUsuario): bool
    {
        $st = $this->db->prepare(
            "UPDATE videos_ayuda
             SET eliminado = TRUE, deleted_at = CURRENT_TIMESTAMP, deleted_by = :u
             WHERE id = :id AND eliminado = FALSE"
        );
        return $st->execute([':u' => $idUsuario, ':id' => $id]);
    }
}
