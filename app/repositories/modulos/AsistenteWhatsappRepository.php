<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\FiltrosBusqueda;
use App\repositories\BaseRepository;
use PDO;

/**
 * Acceso a datos del asistente por WhatsApp (docs/diseno/asistente-whatsapp.md §10).
 * Sin lógica de negocio: créditos, permisos y reglas viven en los Services/Rules.
 * Los secretos se leen y guardan tal cual (cifrados); se descifran en el Service.
 */
class AsistenteWhatsappRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('asistente_config_empresa');
    }

    /** ¿Ya se aplicó el SQL de la fase 1? */
    public function disponible(): bool
    {
        return $this->tablaExiste('asistente_config_empresa');
    }

    // ── Configuración global (modo compartido) ──────────────────────────────

    public function configGlobal(): ?array
    {
        $row = $this->db->query('SELECT * FROM asistente_config_global WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** @param array<string, mixed> $campos columnas ya validadas */
    public function guardarConfigGlobal(array $campos, int $idUsuario): void
    {
        $permitidas = ['phone_number_id', 'waba_id', 'numero_visible', 'access_token', 'app_secret',
            'webhook_verify_token', 'ia_proveedor', 'ia_api_key', 'ia_modelo', 'tope_usd_mes', 'pausado'];
        $sets = [];
        $p = [':u' => $idUsuario];
        foreach ($campos as $c => $v) {
            if (!in_array($c, $permitidas, true)) {
                continue;
            }
            $sets[] = "{$c} = :{$c}";
            $p[":{$c}"] = is_bool($v) ? ($v ? 'true' : 'false') : $v;
        }
        $this->db->exec('INSERT INTO asistente_config_global (id) VALUES (1) ON CONFLICT (id) DO NOTHING');
        if (!$sets) {
            return;
        }
        $this->db->prepare(
            'UPDATE asistente_config_global SET ' . implode(', ', $sets) . ', updated_by = :u, updated_at = CURRENT_TIMESTAMP WHERE id = 1'
        )->execute($p);
    }

    /** Costo en USD del modo compartido en un mes (freno global). */
    public function costoCompartidoMes(string $periodo): float
    {
        $st = $this->db->prepare(
            "SELECT COALESCE(SUM(costo_usd), 0) FROM asistente_acciones
              WHERE modo = 'compartido' AND to_char(created_at, 'YYYY-MM') = :p"
        );
        $st->execute([':p' => $periodo]);
        return (float) $st->fetchColumn();
    }

    // ── Planes (catálogo global) ────────────────────────────────────────────

    public function planes(bool $soloActivos = false): array
    {
        $sql = 'SELECT id, nombre, creditos_mes, activo, orden FROM asistente_planes WHERE eliminado = false'
            . ($soloActivos ? ' AND activo = true' : '') . ' ORDER BY orden, nombre, id';
        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function planPorId(int $id): ?array
    {
        $st = $this->db->prepare('SELECT id, nombre, creditos_mes, activo, orden FROM asistente_planes WHERE id = :id AND eliminado = false');
        $st->execute([':id' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function guardarPlan(?int $id, string $nombre, int $creditos, bool $activo, int $orden, int $idUsuario): int
    {
        $p = [':n' => $nombre, ':c' => $creditos, ':a' => $activo ? 'true' : 'false', ':o' => $orden, ':u' => $idUsuario];
        if ($id) {
            $p[':id'] = $id;
            $this->db->prepare(
                'UPDATE asistente_planes SET nombre = :n, creditos_mes = :c, activo = :a, orden = :o,
                        updated_by = :u, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND eliminado = false'
            )->execute($p);
            return $id;
        }
        $st = $this->db->prepare(
            'INSERT INTO asistente_planes (nombre, creditos_mes, activo, orden, created_by) VALUES (:n, :c, :a, :o, :u) RETURNING id'
        );
        $st->execute($p);
        return (int) $st->fetchColumn();
    }

    public function eliminarPlan(int $id, int $idUsuario): void
    {
        $this->db->prepare(
            'UPDATE asistente_planes SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :u WHERE id = :id AND eliminado = false'
        )->execute([':id' => $id, ':u' => $idUsuario]);
    }

    public function empresasConPlan(int $idPlan): int
    {
        $st = $this->db->prepare('SELECT COUNT(*) FROM asistente_config_empresa WHERE id_plan = :p AND eliminado = false');
        $st->execute([':p' => $idPlan]);
        return (int) $st->fetchColumn();
    }

    // ── Configuración por empresa ───────────────────────────────────────────

    public function configEmpresa(int $idEmpresa): ?array
    {
        $st = $this->db->prepare(
            'SELECT c.*, p.nombre AS plan_nombre, p.creditos_mes AS plan_creditos
               FROM asistente_config_empresa c
               LEFT JOIN asistente_planes p ON p.id = c.id_plan AND p.eliminado = false
              WHERE c.id_empresa = :e AND c.eliminado = false
              LIMIT 1'
        );
        $st->execute([':e' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** @param array<string, mixed> $campos */
    public function guardarConfigEmpresa(int $idEmpresa, array $campos, int $idUsuario): void
    {
        $permitidas = ['modo', 'id_plan', 'limite_creditos_propio', 'hora_desde', 'hora_hasta',
            'privacidad_aceptada_at', 'privacidad_aceptada_by'];
        $campos = array_intersect_key($campos, array_flip($permitidas));
        $existe = $this->configEmpresa($idEmpresa) !== null;
        $p = [':e' => $idEmpresa, ':u' => $idUsuario];
        foreach ($campos as $c => $v) {
            $p[":{$c}"] = $v;
        }
        if ($existe) {
            if (!$campos) {
                return;
            }
            $sets = array_map(fn($c) => "{$c} = :{$c}", array_keys($campos));
            $this->db->prepare(
                'UPDATE asistente_config_empresa SET ' . implode(', ', $sets) . ', updated_by = :u, updated_at = CURRENT_TIMESTAMP
                  WHERE id_empresa = :e AND eliminado = false'
            )->execute($p);
            return;
        }
        $cols = array_keys($campos);
        $this->db->prepare(
            'INSERT INTO asistente_config_empresa (id_empresa' . ($cols ? ', ' . implode(', ', $cols) : '') . ', created_by)
             VALUES (:e' . ($cols ? ', :' . implode(', :', $cols) : '') . ', :u)'
        )->execute($p);
    }

    /** Empresas activas con su configuración del asistente (pantalla del superadmin). */
    public function empresasConConfig(string $buscar = ''): array
    {
        $p = [];
        $cond = FiltrosBusqueda::condicionTexto(['e.nombre', 'e.nombre_comercial', 'e.ruc'], $buscar, $p, 'bq');
        $st = $this->db->prepare(
            "SELECT e.id AS id_empresa, e.ruc, e.nombre, e.nombre_comercial, e.establecimiento,
                    COALESCE(c.modo, 'apagado') AS modo, c.id_plan, p.nombre AS plan_nombre,
                    p.creditos_mes AS plan_creditos, c.limite_creditos_propio, c.privacidad_aceptada_at,
                    (SELECT COUNT(*) FROM asistente_usuarios_empresa ue
                      WHERE ue.id_empresa = e.id AND ue.eliminado = false) AS usuarios
               FROM empresas e
               LEFT JOIN asistente_config_empresa c ON c.id_empresa = e.id AND c.eliminado = false
               LEFT JOIN asistente_planes p ON p.id = c.id_plan
              WHERE e.estado = '1' AND e.eliminado = false" . ($cond !== '' ? " AND {$cond}" : '') . "
              ORDER BY (COALESCE(c.modo, 'apagado') = 'apagado'), e.nombre_comercial, e.nombre, e.id
              LIMIT 300"
        );
        $st->execute($p);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Usuarios habilitados ────────────────────────────────────────────────

    /** Usuarios asignados a la empresa, con si están habilitados y si vincularon su celular. */
    public function usuariosDeEmpresa(int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT u.id, u.nombre, u.nivel, u.mail,
                    (ue.id IS NOT NULL) AS habilitado,
                    n.telefono, n.verificado_at
               FROM empresa_asignada ea
               JOIN usuarios u ON u.id = ea.id_usuario AND u.eliminado = false AND u.estado = 1
                              AND COALESCE(u.solo_red, false) = false
               LEFT JOIN asistente_usuarios_empresa ue
                      ON ue.id_empresa = ea.id_empresa AND ue.id_usuario = u.id AND ue.eliminado = false
               LEFT JOIN asistente_numeros_usuario n ON n.id_usuario = u.id AND n.eliminado = false
              WHERE ea.id_empresa = :e
              GROUP BY u.id, u.nombre, u.nivel, u.mail, ue.id, n.telefono, n.verificado_at
              ORDER BY u.nombre, u.id"
        );
        $st->execute([':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function usuarioAsignado(int $idEmpresa, int $idUsuario): bool
    {
        $st = $this->db->prepare('SELECT 1 FROM empresa_asignada WHERE id_empresa = :e AND id_usuario = :u LIMIT 1');
        $st->execute([':e' => $idEmpresa, ':u' => $idUsuario]);
        return (bool) $st->fetchColumn();
    }

    public function usuarioHabilitado(int $idEmpresa, int $idUsuario): bool
    {
        $st = $this->db->prepare(
            'SELECT 1 FROM asistente_usuarios_empresa WHERE id_empresa = :e AND id_usuario = :u AND eliminado = false LIMIT 1'
        );
        $st->execute([':e' => $idEmpresa, ':u' => $idUsuario]);
        return (bool) $st->fetchColumn();
    }

    public function habilitarUsuario(int $idEmpresa, int $idUsuario, int $idAccion): void
    {
        $this->db->prepare(
            'INSERT INTO asistente_usuarios_empresa (id_empresa, id_usuario, created_by)
             SELECT :e, :u, :a
              WHERE NOT EXISTS (SELECT 1 FROM asistente_usuarios_empresa
                                 WHERE id_empresa = :e2 AND id_usuario = :u2 AND eliminado = false)'
        )->execute([':e' => $idEmpresa, ':u' => $idUsuario, ':a' => $idAccion, ':e2' => $idEmpresa, ':u2' => $idUsuario]);
    }

    public function deshabilitarUsuario(int $idEmpresa, int $idUsuario, int $idAccion): void
    {
        $this->db->prepare(
            'UPDATE asistente_usuarios_empresa SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :a
              WHERE id_empresa = :e AND id_usuario = :u AND eliminado = false'
        )->execute([':e' => $idEmpresa, ':u' => $idUsuario, ':a' => $idAccion]);
    }

    /**
     * Empresas en las que el usuario puede usar el asistente con el modo dado: empresa
     * activa, usuario asignado y habilitado.
     */
    public function empresasDelUsuario(int $idUsuario, string $modo): array
    {
        $st = $this->db->prepare(
            "SELECT e.id AS id_empresa, COALESCE(NULLIF(TRIM(e.nombre_comercial), ''), e.nombre) AS nombre, e.establecimiento
               FROM asistente_usuarios_empresa ue
               JOIN asistente_config_empresa c ON c.id_empresa = ue.id_empresa AND c.eliminado = false AND c.modo = :m
               JOIN empresas e ON e.id = ue.id_empresa AND e.estado = '1' AND e.eliminado = false
               JOIN empresa_asignada ea ON ea.id_empresa = e.id AND ea.id_usuario = ue.id_usuario
              WHERE ue.id_usuario = :u AND ue.eliminado = false
              GROUP BY e.id, e.nombre_comercial, e.nombre, e.establecimiento
              ORDER BY 2, e.id"
        );
        $st->execute([':u' => $idUsuario, ':m' => $modo]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Números propios de las empresas del usuario con el asistente en modo propio (para Mi perfil). */
    public function numerosPropiosDelUsuario(int $idUsuario): array
    {
        $st = $this->db->prepare(
            "SELECT e.id AS id_empresa, COALESCE(NULLIF(TRIM(e.nombre_comercial), ''), e.nombre) AS nombre
               FROM asistente_usuarios_empresa ue
               JOIN asistente_config_empresa c ON c.id_empresa = ue.id_empresa AND c.eliminado = false AND c.modo = 'propio'
               JOIN empresas e ON e.id = ue.id_empresa AND e.estado = '1' AND e.eliminado = false
              WHERE ue.id_usuario = :u AND ue.eliminado = false
              ORDER BY 2"
        );
        $st->execute([':u' => $idUsuario]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Celular del usuario ─────────────────────────────────────────────────

    public function numeroDeUsuario(int $idUsuario): ?array
    {
        $st = $this->db->prepare(
            'SELECT id, id_usuario, telefono, verificado_at, codigo_vence_at
               FROM asistente_numeros_usuario WHERE id_usuario = :u AND eliminado = false LIMIT 1'
        );
        $st->execute([':u' => $idUsuario]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Deja un código de vinculación pendiente (no toca un número ya verificado hasta usarse). */
    public function guardarCodigo(int $idUsuario, string $hash, int $minutos): void
    {
        $fila = $this->numeroDeUsuario($idUsuario);
        if ($fila) {
            $this->db->prepare(
                'UPDATE asistente_numeros_usuario
                    SET codigo_hash = :h, codigo_vence_at = NOW() + make_interval(mins => :m),
                        updated_by = :u, updated_at = CURRENT_TIMESTAMP
                  WHERE id = :id'
            )->execute([':h' => $hash, ':m' => $minutos, ':u' => $idUsuario, ':id' => $fila['id']]);
            return;
        }
        $this->db->prepare(
            'INSERT INTO asistente_numeros_usuario (id_usuario, codigo_hash, codigo_vence_at, created_by)
             VALUES (:u, :h, NOW() + make_interval(mins => :m), :u2)'
        )->execute([':u' => $idUsuario, ':h' => $hash, ':m' => $minutos, ':u2' => $idUsuario]);
    }

    /** Fila con un código vigente (bloqueada para la vinculación). */
    public function numeroPorCodigo(string $hash): ?array
    {
        $st = $this->db->prepare(
            'SELECT id, id_usuario, telefono FROM asistente_numeros_usuario
              WHERE codigo_hash = :h AND eliminado = false AND codigo_vence_at > NOW()
              LIMIT 1 FOR UPDATE'
        );
        $st->execute([':h' => $hash]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** ¿Ese teléfono ya está vinculado a OTRO usuario? */
    public function telefonoDeOtroUsuario(string $telefono, int $idUsuario): bool
    {
        $st = $this->db->prepare(
            'SELECT 1 FROM asistente_numeros_usuario
              WHERE telefono = :t AND id_usuario <> :u AND eliminado = false LIMIT 1'
        );
        $st->execute([':t' => $telefono, ':u' => $idUsuario]);
        return (bool) $st->fetchColumn();
    }

    public function verificarNumero(int $id, string $telefono): void
    {
        $this->db->prepare(
            'UPDATE asistente_numeros_usuario
                SET telefono = :t, verificado_at = CURRENT_TIMESTAMP, codigo_hash = NULL, codigo_vence_at = NULL,
                    updated_at = CURRENT_TIMESTAMP
              WHERE id = :id'
        )->execute([':t' => $telefono, ':id' => $id]);
    }

    public function desvincular(int $idUsuario, int $idAccion): bool
    {
        $st = $this->db->prepare(
            'UPDATE asistente_numeros_usuario SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :a
              WHERE id_usuario = :u AND eliminado = false'
        );
        $st->execute([':u' => $idUsuario, ':a' => $idAccion]);
        return $st->rowCount() > 0;
    }

    /** Usuario activo dueño de un teléfono verificado. */
    public function usuarioPorTelefono(string $telefono): ?array
    {
        $st = $this->db->prepare(
            'SELECT u.id, u.nombre, u.nivel
               FROM asistente_numeros_usuario n
               JOIN usuarios u ON u.id = n.id_usuario AND u.eliminado = false AND u.estado = 1
                              AND COALESCE(u.solo_red, false) = false
              WHERE n.telefono = :t AND n.eliminado = false AND n.verificado_at IS NOT NULL
              LIMIT 1'
        );
        $st->execute([':t' => $telefono]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function registrarIntentoFallido(string $telefono): void
    {
        $this->db->prepare('INSERT INTO asistente_vinculacion_intentos (telefono) VALUES (:t)')->execute([':t' => $telefono]);
    }

    public function intentosFallidosRecientes(string $telefono, int $minutos): int
    {
        $st = $this->db->prepare(
            'SELECT COUNT(*) FROM asistente_vinculacion_intentos
              WHERE telefono = :t AND created_at > NOW() - make_interval(mins => :m)'
        );
        $st->execute([':t' => $telefono, ':m' => $minutos]);
        return (int) $st->fetchColumn();
    }

    // ── Conversaciones y mensajes ───────────────────────────────────────────

    public function conversacionId(string $canal, string $telefono): int
    {
        $st = $this->db->prepare(
            'INSERT INTO asistente_conversaciones (canal, telefono) VALUES (:c, :t)
             ON CONFLICT (canal, telefono) WHERE eliminado = false DO UPDATE SET updated_at = CURRENT_TIMESTAMP
             RETURNING id'
        );
        $st->execute([':c' => $canal, ':t' => $telefono]);
        return (int) $st->fetchColumn();
    }

    /** false si el mensaje ya estaba (Meta lo reenvió). */
    public function guardarEntrante(int $idConv, string $wamid, string $tipo, string $texto): bool
    {
        $st = $this->db->prepare(
            "INSERT INTO asistente_mensajes (id_conversacion, direccion, wamid, tipo, texto)
             VALUES (:c, 'IN', :w, :t, :x)
             ON CONFLICT (wamid) WHERE direccion = 'IN' AND wamid IS NOT NULL DO NOTHING"
        );
        $st->execute([':c' => $idConv, ':w' => $wamid !== '' ? $wamid : null, ':t' => $tipo, ':x' => $texto]);
        if ($st->rowCount() === 0) {
            return false;
        }
        $this->db->prepare('UPDATE asistente_conversaciones SET ultimo_entrante_at = CURRENT_TIMESTAMP WHERE id = :c')
            ->execute([':c' => $idConv]);
        return true;
    }

    public function guardarSaliente(int $idConv, ?int $idEmpresa, string $texto, string $wamid = ''): void
    {
        $this->db->prepare(
            "INSERT INTO asistente_mensajes (id_conversacion, id_empresa, direccion, wamid, tipo, texto, procesado)
             VALUES (:c, :e, 'OUT', :w, 'text', :x, true)"
        )->execute([':c' => $idConv, ':e' => $idEmpresa, ':w' => $wamid !== '' ? $wamid : null, ':x' => $texto]);
    }

    /** Pone la conversación en la cola; varios mensajes seguidos corren la espera. */
    public function encolar(int $idConv, int $segundos): void
    {
        $this->db->prepare(
            'UPDATE asistente_conversaciones
                SET pendiente_at = clock_timestamp() + make_interval(secs => :s), intentos = 0
              WHERE id = :c'
        )->execute([':s' => $segundos, ':c' => $idConv]);
    }

    /** Toma (y saca de la cola) las conversaciones vencidas; SKIP LOCKED: nunca dos veces la misma. */
    public function tomarPendientes(int $limite): array
    {
        $st = $this->db->prepare(
            'UPDATE asistente_conversaciones SET pendiente_at = NULL
              WHERE id IN (SELECT id FROM asistente_conversaciones
                            WHERE pendiente_at IS NOT NULL AND pendiente_at <= clock_timestamp() AND eliminado = false
                            ORDER BY pendiente_at
                            LIMIT ' . max(1, min(200, $limite)) . '
                            FOR UPDATE SKIP LOCKED)
              RETURNING id'
        );
        $st->execute();
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    public function segundosParaProximo(): ?float
    {
        $v = $this->db->query(
            'SELECT EXTRACT(EPOCH FROM (MIN(pendiente_at) - clock_timestamp()))
               FROM asistente_conversaciones WHERE pendiente_at IS NOT NULL AND eliminado = false'
        )->fetchColumn();
        return $v === null || $v === false ? null : max(0.0, (float) $v);
    }

    public function reencolar(int $idConv, int $segundos): int
    {
        $st = $this->db->prepare(
            'UPDATE asistente_conversaciones
                SET pendiente_at = clock_timestamp() + make_interval(secs => :s), intentos = intentos + 1
              WHERE id = :c RETURNING intentos'
        );
        $st->execute([':s' => $segundos, ':c' => $idConv]);
        return (int) $st->fetchColumn();
    }

    public function bloquearConversacion(int $idConv): ?array
    {
        $st = $this->db->prepare('SELECT * FROM asistente_conversaciones WHERE id = :c AND eliminado = false FOR UPDATE');
        $st->execute([':c' => $idConv]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function fijarUsuarioEmpresa(int $idConv, ?int $idUsuario, ?int $idEmpresa): void
    {
        $this->db->prepare(
            'UPDATE asistente_conversaciones SET id_usuario = :u, id_empresa = :e, updated_at = CURRENT_TIMESTAMP WHERE id = :c'
        )->execute([':u' => $idUsuario, ':e' => $idEmpresa, ':c' => $idConv]);
    }

    /** Mensajes entrantes aún no atendidos, del más antiguo al más nuevo. */
    public function entrantesSinProcesar(int $idConv): array
    {
        $st = $this->db->prepare(
            "SELECT id, tipo, texto FROM asistente_mensajes
              WHERE id_conversacion = :c AND direccion = 'IN' AND procesado = false
              ORDER BY id LIMIT 20"
        );
        $st->execute([':c' => $idConv]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param list<int> $ids */
    public function marcarProcesados(array $ids, ?int $idEmpresa): void
    {
        if (!$ids) {
            return;
        }
        $in = implode(',', array_map('intval', $ids));
        $this->db->prepare("UPDATE asistente_mensajes SET procesado = true, id_empresa = :e WHERE id IN ({$in})")
            ->execute([':e' => $idEmpresa]);
    }

    /** Últimos mensajes ya atendidos con esa empresa (contexto para el modelo). */
    public function historial(int $idConv, int $idEmpresa, int $limite): array
    {
        $st = $this->db->prepare(
            "SELECT direccion, texto FROM (
                SELECT id, direccion, texto FROM asistente_mensajes
                 WHERE id_conversacion = :c AND id_empresa = :e AND procesado = true
                   AND created_at > NOW() - INTERVAL '24 hours' AND COALESCE(texto, '') <> ''
                 ORDER BY id DESC LIMIT " . max(1, min(40, $limite)) . "
             ) x ORDER BY id"
        );
        $st->execute([':c' => $idConv, ':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function entrantesUltimoMinuto(int $idConv): int
    {
        $st = $this->db->prepare(
            "SELECT COUNT(*) FROM asistente_mensajes
              WHERE id_conversacion = :c AND direccion = 'IN' AND created_at > NOW() - INTERVAL '1 minute'"
        );
        $st->execute([':c' => $idConv]);
        return (int) $st->fetchColumn();
    }

    // ── Acciones (consumo y costos) ─────────────────────────────────────────

    /** @param array<string, mixed> $d */
    public function registrarAccion(array $d): int
    {
        $st = $this->db->prepare(
            'INSERT INTO asistente_acciones
                (id_empresa, id_usuario, id_conversacion, modo, herramientas, creditos, tokens_entrada, tokens_salida,
                 costo_usd, modelo, resultado, detalle)
             VALUES (:e, :u, :c, :m, :h, :cr, :te, :ts, :co, :mo, :r, :d) RETURNING id'
        );
        $st->execute([
            ':e' => $d['id_empresa'], ':u' => $d['id_usuario'], ':c' => $d['id_conversacion'] ?? null,
            ':m' => $d['modo'], ':h' => $d['herramientas'] ?? null, ':cr' => (int) ($d['creditos'] ?? 0),
            ':te' => (int) ($d['tokens_entrada'] ?? 0), ':ts' => (int) ($d['tokens_salida'] ?? 0),
            ':co' => (float) ($d['costo_usd'] ?? 0), ':mo' => $d['modelo'] ?? null,
            ':r' => $d['resultado'], ':d' => isset($d['detalle']) ? mb_substr((string) $d['detalle'], 0, 500) : null,
        ]);
        return (int) $st->fetchColumn();
    }

    /** @param array<string, mixed> $d */
    public function actualizarAccion(int $idAccion, array $d): void
    {
        $permitidas = ['herramientas', 'creditos', 'tokens_entrada', 'tokens_salida', 'costo_usd', 'modelo', 'resultado', 'detalle'];
        $d = array_intersect_key($d, array_flip($permitidas));
        if (isset($d['detalle'])) {
            $d['detalle'] = mb_substr((string) $d['detalle'], 0, 500);
        }
        if (!$d) {
            return;
        }
        $p = [':id' => $idAccion];
        foreach ($d as $c => $v) {
            $p[":{$c}"] = $v;
        }
        $sets = array_map(fn($c) => "{$c} = :{$c}", array_keys($d));
        $this->db->prepare('UPDATE asistente_acciones SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($p);
    }

    /** Turnos sin crédito (conversación sin herramientas) de un usuario hoy: tope anti-abuso. */
    public function turnosSinCreditoHoy(int $idUsuario): int
    {
        $st = $this->db->prepare(
            "SELECT COUNT(*) FROM asistente_acciones
              WHERE id_usuario = :u AND creditos = 0 AND resultado = 'respondido' AND created_at >= CURRENT_DATE"
        );
        $st->execute([':u' => $idUsuario]);
        return (int) $st->fetchColumn();
    }

    /** Turnos de hoy del usuario en que se generó al menos un reporte (tope diario). */
    public function reportesHoy(int $idUsuario): int
    {
        $st = $this->db->prepare(
            "SELECT COUNT(*) FROM asistente_acciones
              WHERE id_usuario = :u AND created_at >= CURRENT_DATE AND herramientas LIKE '%generar_reporte%'"
        );
        $st->execute([':u' => $idUsuario]);
        return (int) $st->fetchColumn();
    }

    public function rucEmpresa(int $idEmpresa): string
    {
        $st = $this->db->prepare('SELECT ruc FROM empresas WHERE id = :e');
        $st->execute([':e' => $idEmpresa]);
        return (string) $st->fetchColumn();
    }

    /** Consumo del mes de una empresa por usuario. */
    public function consumoPorUsuario(int $idEmpresa, string $periodo): array
    {
        $st = $this->db->prepare(
            "SELECT u.nombre, COUNT(*) AS turnos, COALESCE(SUM(a.creditos), 0) AS creditos
               FROM asistente_acciones a
               JOIN usuarios u ON u.id = a.id_usuario
              WHERE a.id_empresa = :e AND to_char(a.created_at, 'YYYY-MM') = :p
              GROUP BY u.nombre ORDER BY 3 DESC, 1"
        );
        $st->execute([':e' => $idEmpresa, ':p' => $periodo]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function ultimasAcciones(int $idEmpresa, int $limite = 50): array
    {
        $st = $this->db->prepare(
            'SELECT a.created_at, u.nombre AS usuario, a.herramientas, a.creditos, a.resultado
               FROM asistente_acciones a JOIN usuarios u ON u.id = a.id_usuario
              WHERE a.id_empresa = :e ORDER BY a.id DESC LIMIT ' . max(1, min(200, $limite))
        );
        $st->execute([':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Costo y créditos del mes por empresa (panel del superadmin). */
    public function resumenMesPorEmpresa(string $periodo): array
    {
        $st = $this->db->prepare(
            "SELECT a.id_empresa, COALESCE(NULLIF(TRIM(e.nombre_comercial), ''), e.nombre) AS empresa, a.modo,
                    COUNT(*) AS turnos, COALESCE(SUM(a.creditos), 0) AS creditos,
                    COALESCE(SUM(a.costo_usd), 0) AS costo_usd
               FROM asistente_acciones a JOIN empresas e ON e.id = a.id_empresa
              WHERE to_char(a.created_at, 'YYYY-MM') = :p
              GROUP BY a.id_empresa, e.nombre_comercial, e.nombre, a.modo
              ORDER BY costo_usd DESC"
        );
        $st->execute([':p' => $periodo]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Créditos ────────────────────────────────────────────────────────────

    /** Candado de los créditos de una empresa (§8): reservar/devolver bajo la misma transacción. */
    public function bloquearCreditos(int $idEmpresa): void
    {
        $this->db->prepare('SELECT pg_advisory_xact_lock(hashtext(:k))')->execute([':k' => 'asistente_creditos:' . $idEmpresa]);
    }

    public function existeBolsaPlan(int $idEmpresa, string $periodo): bool
    {
        $st = $this->db->prepare(
            "SELECT 1 FROM asistente_creditos_movimientos WHERE id_empresa = :e AND periodo = :p AND tipo = 'plan' LIMIT 1"
        );
        $st->execute([':e' => $idEmpresa, ':p' => $periodo]);
        return (bool) $st->fetchColumn();
    }

    public function movimiento(int $idEmpresa, string $tipo, int $creditos, string $periodo, ?string $vence,
                               ?int $idBolsa, ?int $idAccion, ?string $nota, ?int $idUsuario): int
    {
        $st = $this->db->prepare(
            'INSERT INTO asistente_creditos_movimientos
                (id_empresa, tipo, creditos, periodo, vence_periodo, id_bolsa, id_accion, nota, created_by)
             VALUES (:e, :t, :c, :p, :v, :b, :a, :n, :u) RETURNING id'
        );
        $st->execute([
            ':e' => $idEmpresa, ':t' => $tipo, ':c' => $creditos, ':p' => $periodo, ':v' => $vence,
            ':b' => $idBolsa, ':a' => $idAccion, ':n' => $nota !== null ? mb_substr($nota, 0, 250) : null, ':u' => $idUsuario,
        ]);
        return (int) $st->fetchColumn();
    }

    /** Bolsas vigentes en el periodo con su saldo, la que vence antes primero. */
    public function bolsasVigentes(int $idEmpresa, string $periodo): array
    {
        $st = $this->db->prepare(
            "SELECT b.id, b.tipo, b.creditos, b.vence_periodo,
                    b.creditos + COALESCE((SELECT SUM(m.creditos) FROM asistente_creditos_movimientos m
                                            WHERE m.id_bolsa = b.id), 0) AS saldo
               FROM asistente_creditos_movimientos b
              WHERE b.id_empresa = :e AND b.id_bolsa IS NULL AND b.tipo IN ('plan', 'paquete', 'ajuste')
                AND b.periodo <= :p AND b.vence_periodo >= :p2
              ORDER BY b.vence_periodo, b.id"
        );
        $st->execute([':e' => $idEmpresa, ':p' => $periodo, ':p2' => $periodo]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Consumos (netos de devoluciones) de una acción, por bolsa. */
    public function consumosDeAccion(int $idAccion): array
    {
        $st = $this->db->prepare(
            'SELECT id_bolsa, id_empresa, SUM(creditos) AS neto FROM asistente_creditos_movimientos
              WHERE id_accion = :a AND id_bolsa IS NOT NULL GROUP BY id_bolsa, id_empresa HAVING SUM(creditos) < 0'
        );
        $st->execute([':a' => $idAccion]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function movimientosEmpresa(int $idEmpresa, int $limite = 100): array
    {
        $st = $this->db->prepare(
            'SELECT m.created_at, m.tipo, m.creditos, m.periodo, m.vence_periodo, m.nota, u.nombre AS usuario
               FROM asistente_creditos_movimientos m LEFT JOIN usuarios u ON u.id = m.created_by
              WHERE m.id_empresa = :e ORDER BY m.id DESC LIMIT ' . max(1, min(500, $limite))
        );
        $st->execute([':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Consultas de datos para las herramientas (solo lectura) ─────────────

    public function nombreEmpresa(int $idEmpresa): string
    {
        $st = $this->db->prepare("SELECT COALESCE(NULLIF(TRIM(nombre_comercial), ''), nombre) FROM empresas WHERE id = :e");
        $st->execute([':e' => $idEmpresa]);
        return (string) $st->fetchColumn();
    }

    public function empresaActiva(int $idEmpresa): bool
    {
        $st = $this->db->prepare("SELECT 1 FROM empresas WHERE id = :e AND estado = '1' AND eliminado = false");
        $st->execute([':e' => $idEmpresa]);
        return (bool) $st->fetchColumn();
    }

    public function buscarClientes(int $idEmpresa, string $texto, ?int $idUsuarioFiltro, int $limite = 8): array
    {
        $p = [];
        $cond = FiltrosBusqueda::condicionTexto(['c.nombre', 'c.identificacion'], $texto, $p, 'bq');
        if ($cond === '') {
            return [];
        }
        $where = $this->getBaseWhere($idEmpresa, 'c', $idUsuarioFiltro);
        $p[':id_empresa'] = $idEmpresa;
        if ($idUsuarioFiltro !== null) {
            $p[':id_usuario_filtro'] = $idUsuarioFiltro;
        }
        $st = $this->db->prepare(
            "SELECT c.id, c.nombre, c.identificacion, c.telefono, c.email
               FROM clientes c
              {$where} AND COALESCE(c.status, 1) = 1 AND {$cond}
              ORDER BY c.nombre, c.id
              LIMIT " . max(1, min(20, $limite))
        );
        $st->execute($p);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Productos activos con precio, IVA y stock por bodega. */
    public function buscarProductos(int $idEmpresa, string $texto, int $limite = 8): array
    {
        $p = [':e' => $idEmpresa];
        $cond = FiltrosBusqueda::condicionTexto(['p.nombre', 'p.codigo'], $texto, $p, 'bq');
        if ($cond === '') {
            return [];
        }
        $st = $this->db->prepare(
            "SELECT p.id, p.codigo, p.nombre, p.precio_base, COALESCE(ti.porcentaje_iva, 0) AS porcentaje_iva,
                    COALESCE(p.inventariable, false) AS inventariable,
                    (SELECT COALESCE(json_agg(json_build_object('bodega', b.nombre, 'stock', pb.stock_actual) ORDER BY b.nombre), '[]')
                       FROM productos_bodegas pb
                       JOIN bodegas b ON b.id = pb.id_bodega AND b.eliminado = false
                      WHERE pb.id_producto = p.id AND pb.id_empresa = p.id_empresa AND pb.eliminado = false) AS bodegas
               FROM productos p
               LEFT JOIN tarifa_iva ti ON ti.id = p.tarifa_iva
              WHERE p.id_empresa = :e AND p.eliminado = false AND COALESCE(p.status, 1) = 1 AND {$cond}
              ORDER BY p.nombre, p.id
              LIMIT " . max(1, min(20, $limite))
        );
        $st->execute($p);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
