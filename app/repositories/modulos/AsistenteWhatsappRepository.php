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
            'webhook_verify_token', 'ia_proveedor', 'ia_api_key', 'ia_modelo', 'tope_usd_mes', 'pausado',
            // Fase 4
            'openai_api_key', 'voz_activa', 'plantilla_reporte', 'plantilla_reporte_idioma', 'paquetes'];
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

    /**
     * Costo en USD del modo compartido en un mes (freno global). Si Estados Financieros tiene
     * su propio tope, su gasto se cuenta aparte (costoEeffMes) y no suma aquí.
     */
    public function costoCompartidoMes(string $periodo): float
    {
        return $this->costoMes($periodo, $this->topeEeff() !== null ? "AND COALESCE(detalle, '') NOT LIKE 'eeff:%'" : '');
    }

    /** Costo en USD del Asistente IA de Estados Financieros con la IA de CaMaGaRe en un mes. */
    public function costoEeffMes(string $periodo): float
    {
        return $this->costoMes($periodo, "AND detalle LIKE 'eeff:%'");
    }

    private function costoMes(string $periodo, string $filtro): float
    {
        $st = $this->db->prepare(
            "SELECT COALESCE(SUM(costo_usd), 0) FROM asistente_acciones
              WHERE modo = 'compartido' AND to_char(created_at, 'YYYY-MM') = :p {$filtro}"
        );
        $st->execute([':p' => $periodo]);
        return (float) $st->fetchColumn();
    }

    // ── IA por empresa en Estados Financieros (/config/asistente-ajustes-eeff) ──

    /** ¿Ya se aplicó database/2026-12-23_asistente_ajustes_eeff_ia_empresas.sql? */
    public function eeffEmpresasDisponible(): bool
    {
        return $this->tablaExiste('eeff_asistente_config_empresa')
            && $this->columnaExiste('asistente_creditos_movimientos', 'ambito')
            && $this->columnaExiste('eeff_asistente_config_global', 'tope_usd_mes');
    }

    /** Tope mensual en USD solo de Estados Financieros; null = comparte el del Asistente WhatsApp. */
    public function topeEeff(): ?float
    {
        if (!$this->eeffEmpresasDisponible()) {
            return null;
        }
        $t = $this->db->query('SELECT tope_usd_mes FROM eeff_asistente_config_global WHERE id = 1')->fetchColumn();
        return $t === false || $t === null ? null : (float) $t;
    }

    /** Qué IA usa la empresa en Estados Financieros (ia_origen) y su plan; null = nunca se asignó. */
    public function configEeffEmpresa(int $idEmpresa): ?array
    {
        if (!$this->eeffEmpresasDisponible()) {
            return null;
        }
        $st = $this->db->prepare(
            'SELECT c.id, c.id_empresa, c.ia_origen, c.id_plan, p.nombre AS plan_nombre, p.creditos_mes AS plan_creditos
               FROM eeff_asistente_config_empresa c
               LEFT JOIN asistente_planes p ON p.id = c.id_plan AND p.eliminado = false
              WHERE c.id_empresa = :e AND c.eliminado = false'
        );
        $st->execute([':e' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function guardarConfigEeffEmpresa(int $idEmpresa, string $origen, ?int $idPlan, int $idUsuario): void
    {
        $this->db->prepare(
            'INSERT INTO eeff_asistente_config_empresa (id_empresa, ia_origen, id_plan, created_by, updated_by)
             VALUES (:e, :o, :p, :u, :u2)
             ON CONFLICT (id_empresa) WHERE eliminado = false
             DO UPDATE SET ia_origen = EXCLUDED.ia_origen, id_plan = EXCLUDED.id_plan,
                           updated_by = EXCLUDED.updated_by, updated_at = NOW()'
        )->execute([':e' => $idEmpresa, ':o' => $origen, ':p' => $idPlan, ':u' => $idUsuario, ':u2' => $idUsuario]);
    }

    /** Empresas activas con la IA que usan en Estados Financieros (pantalla del superadmin). */
    public function empresasEeff(string $buscar = '', int $limite = 25, int $desde = 0): array
    {
        $p = [];
        $cond = FiltrosBusqueda::condicionTexto(['e.nombre', 'e.nombre_comercial', 'e.ruc'], $buscar, $p, 'bq');
        $st = $this->db->prepare(
            "SELECT e.id AS id_empresa, e.ruc, e.nombre, e.nombre_comercial, e.establecimiento,
                    COALESCE(x.ia_origen, 'asistente') AS ia_origen, x.id_plan,
                    COALESCE(c.modo, 'apagado') AS modo_whatsapp, pw.nombre AS plan_whatsapp
               FROM empresas e
               LEFT JOIN eeff_asistente_config_empresa x ON x.id_empresa = e.id AND x.eliminado = false
               LEFT JOIN asistente_config_empresa c ON c.id_empresa = e.id AND c.eliminado = false
               LEFT JOIN asistente_planes pw ON pw.id = c.id_plan AND pw.eliminado = false
              WHERE e.estado = '1' AND e.eliminado = false" . ($cond !== '' ? " AND {$cond}" : '') . "
              ORDER BY (COALESCE(x.ia_origen, 'asistente') = 'asistente'), (COALESCE(c.modo, 'apagado') <> 'compartido'),
                       e.nombre_comercial, e.nombre, e.id
              LIMIT " . max(1, min(200, $limite)) . ' OFFSET ' . max(0, $desde)
        );
        $st->execute($p);
        return $st->fetchAll(PDO::FETCH_ASSOC);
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
        $n = (int) $st->fetchColumn();
        if ($this->eeffEmpresasDisponible()) {
            $st = $this->db->prepare('SELECT COUNT(*) FROM eeff_asistente_config_empresa WHERE id_plan = :p AND eliminado = false');
            $st->execute([':p' => $idPlan]);
            $n += (int) $st->fetchColumn();
        }
        return $n;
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
            'privacidad_aceptada_at', 'privacidad_aceptada_by', 'monto_maximo_documento',
            // Fase 3 (documentos por WhatsApp)
            'permite_factura', 'permite_pedido', 'permite_proforma',
            'id_punto_factura', 'id_punto_pedido', 'id_punto_proforma', 'forma_pago_factura',
            // Cobros de facturas (database/2026-12-16_asistente_whatsapp_sri_cobros.sql)
            'permite_cobro', 'id_punto_cobro',
            // Fase 4 (notas de voz en modo propio)
            'voz_api_key'];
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
    /** Total de empresas activas que coinciden con la búsqueda (paginador de la pestaña Empresas). */
    public function contarEmpresasConConfig(string $buscar = ''): int
    {
        $p = [];
        $cond = FiltrosBusqueda::condicionTexto(['e.nombre', 'e.nombre_comercial', 'e.ruc'], $buscar, $p, 'bq');
        $st = $this->db->prepare("SELECT COUNT(*) FROM empresas e WHERE e.estado = '1' AND e.eliminado = false" . ($cond !== '' ? " AND {$cond}" : ''));
        $st->execute($p);
        return (int) $st->fetchColumn();
    }

    public function empresasConConfig(string $buscar = '', int $limite = 25, int $desde = 0): array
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
              LIMIT " . max(1, min(200, $limite)) . " OFFSET " . max(0, $desde)
        );
        $st->execute($p);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Usuarios habilitados ────────────────────────────────────────────────

    /**
     * Usuarios de la empresa, con si están habilitados y si vincularon su celular.
     * Nivel 3 (superadministrador) tiene acceso a todas las empresas sin fila en
     * empresa_asignada (CLAUDE.md §6), así que se incluye siempre.
     */
    public function usuariosDeEmpresa(int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT u.id, u.nombre, u.nivel, u.mail,
                    (ue.id IS NOT NULL) AS habilitado,
                    n.telefono, n.verificado_at
               FROM usuarios u
               LEFT JOIN asistente_usuarios_empresa ue
                      ON ue.id_empresa = :e AND ue.id_usuario = u.id AND ue.eliminado = false
               LEFT JOIN asistente_numeros_usuario n ON n.id_usuario = u.id AND n.eliminado = false
              WHERE u.eliminado = false AND u.estado = 1 AND COALESCE(u.solo_red, false) = false
                AND (u.nivel = 3 OR EXISTS (SELECT 1 FROM empresa_asignada ea WHERE ea.id_empresa = :e2 AND ea.id_usuario = u.id))
              GROUP BY u.id, u.nombre, u.nivel, u.mail, ue.id, n.telefono, n.verificado_at
              ORDER BY u.nombre, u.id"
        );
        $st->execute([':e' => $idEmpresa, ':e2' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function usuarioAsignado(int $idEmpresa, int $idUsuario): bool
    {
        // Nivel 3 accede a todas las empresas aunque no tenga fila en empresa_asignada (CLAUDE.md §6).
        $st = $this->db->prepare(
            "SELECT 1 FROM usuarios u
              WHERE u.id = :u AND u.eliminado = false AND u.estado = 1
                AND (u.nivel = 3 OR EXISTS (SELECT 1 FROM empresa_asignada ea WHERE ea.id_empresa = :e AND ea.id_usuario = u.id))
              LIMIT 1"
        );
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
    /** Empresa activa que usa este Phone Number ID en su Configuración de WhatsApp (número compartido). */
    public function empresaConNumero(string $phoneNumberId): ?string
    {
        $st = $this->db->prepare(
            "SELECT COALESCE(NULLIF(TRIM(e.nombre_comercial), ''), e.nombre)
               FROM empresa_whatsapp_config w
               JOIN empresas e ON e.id = w.id_empresa AND e.estado = '1' AND e.eliminado = false
              WHERE w.phone_number_id = :p AND w.status = TRUE AND w.eliminado = FALSE
              ORDER BY w.id LIMIT 1"
        );
        $st->execute([':p' => $phoneNumberId]);
        $n = $st->fetchColumn();
        return $n === false ? null : (string) $n;
    }

    public function empresasDelUsuario(int $idUsuario, string $modo): array
    {
        $st = $this->db->prepare(
            "SELECT e.id AS id_empresa, COALESCE(NULLIF(TRIM(e.nombre_comercial), ''), e.nombre) AS nombre, e.establecimiento
               FROM asistente_usuarios_empresa ue
               JOIN asistente_config_empresa c ON c.id_empresa = ue.id_empresa AND c.eliminado = false AND c.modo = :m
               JOIN empresas e ON e.id = ue.id_empresa AND e.estado = '1' AND e.eliminado = false
               JOIN usuarios u ON u.id = ue.id_usuario AND u.eliminado = false AND u.estado = 1
              WHERE ue.id_usuario = :u AND ue.eliminado = false
                AND (u.nivel = 3 OR EXISTS (SELECT 1 FROM empresa_asignada ea WHERE ea.id_empresa = e.id AND ea.id_usuario = ue.id_usuario))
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
               JOIN usuarios u ON u.id = ue.id_usuario AND u.eliminado = false AND u.estado = 1
              WHERE ue.id_usuario = :u AND ue.eliminado = false
                AND (u.nivel = 3 OR EXISTS (SELECT 1 FROM empresa_asignada ea WHERE ea.id_empresa = e.id AND ea.id_usuario = ue.id_usuario))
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

    /**
     * Empresas asignadas al usuario donde el asistente está activo (compartido o propio) pero el
     * usuario todavía no está habilitado: para avisarle en Mi perfil que falta habilitarlo.
     */
    public function empresasSinHabilitar(int $idUsuario): array
    {
        $st = $this->db->prepare(
            "SELECT e.id AS id_empresa, COALESCE(NULLIF(TRIM(e.nombre_comercial), ''), e.nombre) AS nombre, c.modo
               FROM empresa_asignada ea
               JOIN empresas e ON e.id = ea.id_empresa AND e.estado = '1' AND e.eliminado = false
               JOIN asistente_config_empresa c ON c.id_empresa = e.id AND c.eliminado = false AND c.modo IN ('compartido', 'propio')
              WHERE ea.id_usuario = :u
                AND NOT EXISTS (SELECT 1 FROM asistente_usuarios_empresa ue
                                 WHERE ue.id_empresa = e.id AND ue.id_usuario = ea.id_usuario AND ue.eliminado = false)
              GROUP BY e.id, e.nombre_comercial, e.nombre, c.modo
              ORDER BY 2, e.id
              LIMIT 50"
        );
        $st->execute([':u' => $idUsuario]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Cuántos usuarios están habilitados en el asistente de la empresa. */
    public function usuariosHabilitadosCount(int $idEmpresa): int
    {
        $st = $this->db->prepare(
            'SELECT COUNT(*) FROM asistente_usuarios_empresa ue
               JOIN usuarios u ON u.id = ue.id_usuario AND u.eliminado = false AND u.estado = 1
              WHERE ue.id_empresa = :e AND ue.eliminado = false'
        );
        $st->execute([':e' => $idEmpresa]);
        return (int) $st->fetchColumn();
    }

    /** ¿El usuario está habilitado en el asistente de alguna empresa (compartido o propio)? */
    public function usuarioConAsistente(int $idUsuario): bool
    {
        return (bool) ($this->empresasDelUsuario($idUsuario, 'compartido') || $this->numerosPropiosDelUsuario($idUsuario));
    }

    /** Candado de la transacción en curso para generar códigos de vinculación de a uno. */
    public function bloquearGeneracionCodigos(): void
    {
        $this->db->query("SELECT pg_advisory_xact_lock(hashtext('asistente_wa_codigo'))");
    }

    /** ¿Otro usuario tiene ese mismo código todavía vigente? (para no repetir códigos) */
    public function codigoVigenteDeOtro(string $hash, int $idUsuario): bool
    {
        $st = $this->db->prepare(
            'SELECT 1 FROM asistente_numeros_usuario
              WHERE codigo_hash = :h AND id_usuario <> :u AND eliminado = false AND codigo_vence_at > NOW()
              LIMIT 1'
        );
        $st->execute([':h' => $hash, ':u' => $idUsuario]);
        return (bool) $st->fetchColumn();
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
    public function guardarEntrante(int $idConv, string $wamid, string $tipo, string $texto, ?string $mediaId = null, ?string $mediaMime = null): bool
    {
        // Fotos (fase 3): id y tipo del archivo en Meta, si la columna ya existe.
        $conMedia = $mediaId !== null && $this->fase3Disponible();
        $st = $this->db->prepare(
            "INSERT INTO asistente_mensajes (id_conversacion, direccion, wamid, tipo, texto" . ($conMedia ? ', media_id, media_mime' : '') . ")
             VALUES (:c, 'IN', :w, :t, :x" . ($conMedia ? ', :mi, :mm' : '') . ")
             ON CONFLICT (wamid) WHERE direccion = 'IN' AND wamid IS NOT NULL DO NOTHING"
        );
        $par = [':c' => $idConv, ':w' => $wamid !== '' ? $wamid : null, ':t' => $tipo, ':x' => $texto];
        if ($conMedia) {
            $par[':mi'] = mb_substr($mediaId, 0, 200);
            $par[':mm'] = mb_substr((string) $mediaMime, 0, 100);
        }
        $st->execute($par);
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

    /** ¿Ya se le envió hoy a esta conversación un mensaje que contiene $marca? (avisos una vez al día) */
    public function salienteHoyCon(int $idConv, string $marca): bool
    {
        $st = $this->db->prepare(
            "SELECT 1 FROM asistente_mensajes
              WHERE id_conversacion = :c AND direccion = 'OUT' AND created_at >= CURRENT_DATE AND texto LIKE :m
              LIMIT 1"
        );
        $st->execute([':c' => $idConv, ':m' => '%' . $marca . '%']);
        return (bool) $st->fetchColumn();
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
            "SELECT id, tipo, texto" . ($this->fase3Disponible() ? ', media_id, media_mime' : '') . " FROM asistente_mensajes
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

    /**
     * Filtro del saldo: 'asistente' (Asistente WhatsApp) o 'eeff' (saldo propio de Estados
     * Financieros). Sin el SQL que agrega la columna solo existe el del asistente.
     */
    private function filtroAmbito(string $alias, string $ambito): string
    {
        if (!$this->columnaExiste('asistente_creditos_movimientos', 'ambito')) {
            return '';
        }
        return ' AND ' . $alias . ".ambito = '" . ($ambito === 'eeff' ? 'eeff' : 'asistente') . "'";
    }

    /** Bolsa del plan del mes (única por empresa, periodo y ámbito) o null si aún no se crea. */
    public function bolsaPlan(int $idEmpresa, string $periodo, string $ambito = 'asistente'): ?array
    {
        $st = $this->db->prepare(
            "SELECT m.id, m.creditos FROM asistente_creditos_movimientos m
              WHERE m.id_empresa = :e AND m.periodo = :p AND m.tipo = 'plan'" . $this->filtroAmbito('m', $ambito) . ' LIMIT 1'
        );
        $st->execute([':e' => $idEmpresa, ':p' => $periodo]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Cambia los créditos que da la bolsa del plan; sus consumos no se tocan. */
    public function actualizarBolsaPlan(int $idBolsa, int $idEmpresa, int $creditos, string $nota): void
    {
        $this->db->prepare(
            "UPDATE asistente_creditos_movimientos SET creditos = :c, nota = :n
              WHERE id = :id AND id_empresa = :e AND tipo = 'plan'"
        )->execute([':c' => $creditos, ':n' => mb_substr($nota, 0, 250), ':id' => $idBolsa, ':e' => $idEmpresa]);
    }

    public function movimiento(int $idEmpresa, string $tipo, int $creditos, string $periodo, ?string $vence,
                               ?int $idBolsa, ?int $idAccion, ?string $nota, ?int $idUsuario, string $ambito = 'asistente'): int
    {
        // Sin la columna solo existe el saldo del asistente; el otro valor sale de una lista fija.
        $eeff = $ambito === 'eeff';
        $st = $this->db->prepare(
            'INSERT INTO asistente_creditos_movimientos
                (id_empresa, tipo, creditos, periodo, vence_periodo, id_bolsa, id_accion, nota, created_by' . ($eeff ? ', ambito' : '') . ')
             VALUES (:e, :t, :c, :p, :v, :b, :a, :n, :u' . ($eeff ? ", 'eeff'" : '') . ') RETURNING id'
        );
        $st->execute([
            ':e' => $idEmpresa, ':t' => $tipo, ':c' => $creditos, ':p' => $periodo, ':v' => $vence,
            ':b' => $idBolsa, ':a' => $idAccion, ':n' => $nota !== null ? mb_substr($nota, 0, 250) : null, ':u' => $idUsuario,
        ]);
        return (int) $st->fetchColumn();
    }

    /** Bolsas vigentes en el periodo con su saldo, la que vence antes primero. */
    public function bolsasVigentes(int $idEmpresa, string $periodo, string $ambito = 'asistente'): array
    {
        $st = $this->db->prepare(
            "SELECT b.id, b.tipo, b.creditos, b.vence_periodo,
                    b.creditos + COALESCE((SELECT SUM(m.creditos) FROM asistente_creditos_movimientos m
                                            WHERE m.id_bolsa = b.id), 0) AS saldo
               FROM asistente_creditos_movimientos b
              WHERE b.id_empresa = :e AND b.id_bolsa IS NULL AND b.tipo IN ('plan', 'paquete', 'ajuste')
                AND b.periodo <= :p AND b.vence_periodo >= :p2" . $this->filtroAmbito('b', $ambito) . "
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
              WHERE m.id_empresa = :e' . $this->filtroAmbito('m', 'asistente') . ' ORDER BY m.id DESC LIMIT ' . max(1, min(500, $limite))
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

    /** Proveedores activos por razón social, nombre comercial o identificación. */
    public function buscarProveedores(int $idEmpresa, string $texto, int $limite = 8): array
    {
        $p = [];
        $cond = FiltrosBusqueda::condicionTexto(['p.razon_social', 'p.nombre_comercial', 'p.identificacion'], $texto, $p, 'bq');
        if ($cond === '') {
            return [];
        }
        $where = $this->getBaseWhere($idEmpresa, 'p', null);
        $p[':id_empresa'] = $idEmpresa;
        $st = $this->db->prepare(
            "SELECT p.id, p.razon_social AS nombre, p.identificacion
               FROM proveedores p
              {$where} AND COALESCE(p.status, true) = true AND {$cond}
              ORDER BY p.razon_social, p.id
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
    // ── Fase 3: documentos con confirmación «SÍ» ────────────────────────────

    private ?bool $fase3 = null;

    /** ¿Está aplicado database/2026-12-16_asistente_whatsapp_fase3.sql? */
    public function fase3Disponible(): bool
    {
        return $this->fase3 ??= $this->tablaExiste('asistente_propuestas');
    }

    private ?bool $cobros = null;

    /** ¿Ya se aplicó el SQL de cobros por WhatsApp (permite_cobro / id_punto_cobro)? */
    private ?bool $clientes = null;

    /** SQL 2026-12-18_asistente_whatsapp_clientes.sql aplicado: las propuestas admiten el tipo 'cliente'. */
    public function clientesDisponible(): bool
    {
        if ($this->clientes === null) {
            $def = $this->fase3Disponible() ? (string) $this->db->query(
                "SELECT pg_get_constraintdef(oid) FROM pg_constraint
                  WHERE conrelid = 'asistente_propuestas'::regclass AND conname = 'asistente_propuestas_tipo_check'")->fetchColumn() : '';
            $this->clientes = str_contains($def, "'cliente'");
        }
        return $this->clientes;
    }

    public function cobrosDisponible(): bool
    {
        return $this->cobros ??= $this->fase3Disponible() && $this->columnaExiste('asistente_config_empresa', 'permite_cobro');
    }

    /** Puntos de emisión activos de la empresa (para elegir la serie de cada documento). */
    public function puntosEmision(int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT pe.id, pe.id_establecimiento, ep.codigo AS establecimiento, pe.codigo_punto AS punto,
                    COALESCE(NULLIF(TRIM(pe.nombre), ''), ep.codigo || '-' || pe.codigo_punto) AS nombre
               FROM empresa_punto_emision pe
               JOIN empresa_establecimiento ep ON ep.id = pe.id_establecimiento AND ep.id_empresa = :e
                AND ep.eliminado = false AND ep.estado = 'activo'
              WHERE pe.eliminado = false AND pe.estado = 'activo'
              ORDER BY ep.codigo, pe.codigo_punto"
        );
        $st->execute([':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function puntoEmision(int $idPunto, int $idEmpresa): ?array
    {
        foreach ($this->puntosEmision($idEmpresa) as $p) {
            if ((int) $p['id'] === $idPunto) {
                return $p;
            }
        }
        return null;
    }

    /** Catálogo global de formas de pago del SRI [codigo => nombre]. */
    public function formasPagoSri(): array
    {
        return $this->db->query("SELECT codigo, nombre FROM formas_pago_sri ORDER BY codigo")->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /** Cliente activo de la empresa (con registros propios si $idUsuarioFiltro). */
    public function clientePorId(int $idEmpresa, int $idCliente, ?int $idUsuarioFiltro): ?array
    {
        $p = [':id_empresa' => $idEmpresa, ':idc' => $idCliente];
        if ($idUsuarioFiltro !== null) {
            $p[':id_usuario_filtro'] = $idUsuarioFiltro;
        }
        $st = $this->db->prepare(
            "SELECT c.id, c.nombre, c.identificacion, c.email, c.telefono
               FROM clientes c
              {$this->getBaseWhere($idEmpresa, 'c', $idUsuarioFiltro)} AND c.id = :idc AND COALESCE(c.status, 1) = 1"
        );
        $st->execute($p);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Productos activos por id, con lo que necesita una línea de documento. */
    /** Producto activo de la empresa con ese nombre exacto (sin distinguir mayúsculas ni espacios), para no duplicar servicios. */
    public function productoIdPorNombre(int $idEmpresa, string $nombre): ?int
    {
        $st = $this->db->prepare(
            "SELECT id FROM productos
              WHERE id_empresa = :e AND eliminado = false AND COALESCE(status, 1) = 1
                AND lower(regexp_replace(trim(nombre), '\\s+', ' ', 'g')) = lower(:n)
              ORDER BY id LIMIT 1"
        );
        $st->execute([':e' => $idEmpresa, ':n' => $nombre]);
        $id = $st->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /** Tarifa de IVA activa (la indicada, o la primera, como FacturaVentaRepository::crearServicioLibre). */
    public function tarifaIvaLibre(?int $idTarifa): ?array
    {
        if ($idTarifa) {
            $st = $this->db->prepare('SELECT id, porcentaje_iva, codigo FROM tarifa_iva WHERE id = :i AND status = 1');
            $st->execute([':i' => $idTarifa]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            if ($r) {
                return $r;
            }
        }
        $r = $this->db->query('SELECT id, porcentaje_iva, codigo FROM tarifa_iva WHERE status = 1 ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    public function productosPorIds(int $idEmpresa, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $this->db->prepare(
            "SELECT p.id, p.codigo, p.codigo_auxiliar, p.nombre, p.precio_base, p.id_medida,
                    p.tarifa_iva AS id_tarifa_iva, COALESCE(ti.porcentaje_iva, 0) AS porcentaje_iva,
                    ti.codigo AS codigo_porcentaje, COALESCE(p.inventariable, false) AS inventariable
               FROM productos p
               LEFT JOIN tarifa_iva ti ON ti.id = p.tarifa_iva
              WHERE p.id IN ({$in}) AND p.id_empresa = ? AND p.eliminado = false AND COALESCE(p.status, 1) = 1"
        );
        $st->execute([...$ids, $idEmpresa]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id']] = $r;
        }
        return $out;
    }

    public function crearPropuesta(array $d): int
    {
        $st = $this->db->prepare(
            "INSERT INTO asistente_propuestas (id_empresa, id_usuario, id_conversacion, tipo, datos, resumen, total, vence_at, created_by)
             VALUES (:e, :u, :c, :t, CAST(:d AS jsonb), :r, :tot, CURRENT_TIMESTAMP + make_interval(mins => :min), :u)
             RETURNING id"
        );
        $st->execute([':e' => $d['id_empresa'], ':u' => $d['id_usuario'], ':c' => $d['id_conversacion'] ?? null,
            ':t' => $d['tipo'], ':d' => json_encode($d['datos'], JSON_UNESCAPED_UNICODE), ':r' => $d['resumen'],
            ':tot' => $d['total'] ?? null, ':min' => (int) $d['minutos']]);
        return (int) $st->fetchColumn();
    }

    /** Las pendientes anteriores del usuario dejan de ser confirmables (solo vale la última). */
    public function reemplazarPropuestas(int $idEmpresa, int $idUsuario, int $exceptoId): void
    {
        $this->db->prepare(
            "UPDATE asistente_propuestas SET estado = 'reemplazada', updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id_empresa = :e AND id_usuario = :u AND estado = 'pendiente' AND id <> :x AND eliminado = false"
        )->execute([':e' => $idEmpresa, ':u' => $idUsuario, ':x' => $exceptoId]);
    }

    /** Última propuesta pendiente del usuario en la empresa (vencida o no). */
    /** La propuesta pendiente deja de aceptar «1»/«2» (el usuario ya escribió otra cosa). */
    public function marcarPropuestaSinNumeros(int $idEmpresa, int $idUsuario): void
    {
        $this->db->prepare(
            "UPDATE asistente_propuestas SET datos = datos || '{\"sin_numeros\": true}'::jsonb
              WHERE id_empresa = :e AND id_usuario = :u AND estado = 'pendiente' AND eliminado = false
                AND COALESCE(datos->>'sin_numeros', '') = ''"
        )->execute([':e' => $idEmpresa, ':u' => $idUsuario]);
    }

    public function propuestaPendiente(int $idEmpresa, int $idUsuario): ?array
    {
        $st = $this->db->prepare(
            "SELECT *, vence_at <= CURRENT_TIMESTAMP AS vencida FROM asistente_propuestas
              WHERE id_empresa = :e AND id_usuario = :u AND estado = 'pendiente' AND eliminado = false
              ORDER BY id DESC LIMIT 1"
        );
        $st->execute([':e' => $idEmpresa, ':u' => $idUsuario]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /**
     * Toma la propuesta para ejecutarla: pendiente y vigente → procesando, en una sola
     * sentencia (dos «sí» a la vez: solo uno la obtiene). null si ya no se puede.
     */
    public function tomarPropuesta(int $id, int $idEmpresa, int $idUsuario): ?array
    {
        $st = $this->db->prepare(
            "UPDATE asistente_propuestas SET estado = 'procesando', updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id = :id AND id_empresa = :e AND id_usuario = :u AND estado = 'pendiente'
                AND vence_at > CURRENT_TIMESTAMP AND eliminado = false
              RETURNING *"
        );
        $st->execute([':id' => $id, ':e' => $idEmpresa, ':u' => $idUsuario]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    public function actualizarPropuesta(int $id, array $campos, int $idUsuario): void
    {
        $permitidas = ['estado', 'id_documento', 'numero', 'mensaje', 'id_accion'];
        $campos = array_intersect_key($campos, array_flip($permitidas));
        if (!$campos) {
            return;
        }
        $p = [':id' => $id, ':u' => $idUsuario];
        foreach ($campos as $c => $v) {
            $p[":{$c}"] = $c === 'mensaje' && $v !== null ? mb_substr((string) $v, 0, 1000) : $v;
        }
        $sets = array_map(fn($c) => "{$c} = :{$c}", array_keys($campos));
        $this->db->prepare('UPDATE asistente_propuestas SET ' . implode(', ', $sets)
            . ', updated_at = CURRENT_TIMESTAMP, updated_by = :u WHERE id = :id')->execute($p);
    }

    /** Documentos que el usuario emitió por el asistente (para enviarlos por correo). */
    public function documentosEmitidos(int $idEmpresa, int $idUsuario, int $limite = 10): array
    {
        $st = $this->db->prepare(
            "SELECT id, tipo, id_documento, numero, total, datos->>'id_cliente' AS id_cliente,
                    datos->>'cliente' AS cliente, created_at
               FROM asistente_propuestas
              WHERE id_empresa = :e AND id_usuario = :u AND estado = 'emitida' AND tipo NOT IN ('correo', 'enviar_sri')
                AND id_documento IS NOT NULL AND eliminado = false
              ORDER BY id DESC LIMIT " . max(1, min(30, $limite))
        );
        $st->execute([':e' => $idEmpresa, ':u' => $idUsuario]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Documentos emitidos hoy por el usuario (tope diario). */
    public function documentosHoy(int $idUsuario): int
    {
        $st = $this->db->prepare(
            "SELECT COUNT(*) FROM asistente_propuestas
              WHERE id_usuario = :u AND estado = 'emitida' AND tipo NOT IN ('correo', 'enviar_sri') AND created_at >= CURRENT_DATE"
        );
        $st->execute([':u' => $idUsuario]);
        return (int) $st->fetchColumn();
    }

    // ── Fase 4: reportes programados y paquetes de créditos ────────────────

    private ?bool $fase4 = null;

    /** ¿Está aplicado database/2026-12-16_asistente_whatsapp_fase4.sql? */
    public function fase4Disponible(): bool
    {
        return $this->fase4 ??= $this->tablaExiste('asistente_solicitudes_paquete');
    }

    /** Usuario activo con su celular verificado (destino de un reporte programado). */
    public function usuarioVinculado(int $idUsuario): ?array
    {
        $st = $this->db->prepare(
            'SELECT u.id, u.nombre, u.nivel, n.telefono
               FROM usuarios u
               JOIN asistente_numeros_usuario n ON n.id_usuario = u.id AND n.eliminado = false AND n.verificado_at IS NOT NULL
              WHERE u.id = :u AND u.eliminado = false AND u.estado = 1 AND COALESCE(u.solo_red, false) = false
              LIMIT 1'
        );
        $st->execute([':u' => $idUsuario]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Fecha del último mensaje que el usuario escribió en esa conversación (ventana de 24 h de Meta). */
    public function ultimoEntranteAt(int $idConv): ?string
    {
        $st = $this->db->prepare("SELECT MAX(created_at) FROM asistente_mensajes WHERE id_conversacion = :c AND direccion = 'IN'");
        $st->execute([':c' => $idConv]);
        $v = $st->fetchColumn();
        return $v ? (string) $v : null;
    }

    public function crearSolicitudPaquete(int $idEmpresa, int $creditos, ?float $precio, string $nota, int $idUsuario): int
    {
        $st = $this->db->prepare(
            'INSERT INTO asistente_solicitudes_paquete (id_empresa, creditos, precio, nota, created_by, updated_by)
             VALUES (:e, :c, :p, :n, :u, :u2) RETURNING id'
        );
        $st->execute([':e' => $idEmpresa, ':c' => $creditos, ':p' => $precio, ':n' => $nota !== '' ? mb_substr($nota, 0, 300) : null,
            ':u' => $idUsuario, ':u2' => $idUsuario]);
        return (int) $st->fetchColumn();
    }

    /** Bloquea la empresa mientras se revisa si ya tiene una solicitud pendiente (una a la vez). */
    public function bloquearSolicitudes(int $idEmpresa): void
    {
        $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('asistente_solicitud:' || :e::text))")->execute([':e' => $idEmpresa]);
    }

    public function solicitudPendienteEmpresa(int $idEmpresa): ?array
    {
        $st = $this->db->prepare(
            "SELECT * FROM asistente_solicitudes_paquete
              WHERE id_empresa = :e AND estado = 'pendiente' AND eliminado = false ORDER BY id DESC LIMIT 1"
        );
        $st->execute([':e' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function solicitudesEmpresa(int $idEmpresa, int $limite = 20): array
    {
        $st = $this->db->prepare(
            'SELECT s.id, s.creditos, s.precio, s.nota, s.estado, s.respuesta, s.created_at, s.atendida_at, u.nombre AS solicitante
               FROM asistente_solicitudes_paquete s
               LEFT JOIN usuarios u ON u.id = s.created_by
              WHERE s.id_empresa = :e AND s.eliminado = false
              ORDER BY s.id DESC LIMIT ' . max(1, min(100, $limite))
        );
        $st->execute([':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Solicitudes pendientes de todas las empresas (pantalla de CaMaGaRe, nivel 3). */
    public function solicitudesPendientes(): array
    {
        return $this->db->query(
            "SELECT s.id, s.id_empresa, s.creditos, s.precio, s.nota, s.created_at,
                    COALESCE(NULLIF(TRIM(e.nombre_comercial), ''), e.nombre) AS empresa, e.ruc, u.nombre AS solicitante, u.mail
               FROM asistente_solicitudes_paquete s
               JOIN empresas e ON e.id = s.id_empresa
               LEFT JOIN usuarios u ON u.id = s.created_by
              WHERE s.estado = 'pendiente' AND s.eliminado = false
              ORDER BY s.id"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function contarSolicitudesPendientes(): int
    {
        return (int) $this->db->query(
            "SELECT COUNT(*) FROM asistente_solicitudes_paquete WHERE estado = 'pendiente' AND eliminado = false"
        )->fetchColumn();
    }

    /** Toma la solicitud pendiente para atenderla (FOR UPDATE: dos clics no la atienden dos veces). */
    public function tomarSolicitud(int $id, ?int $idEmpresa = null): ?array
    {
        $st = $this->db->prepare(
            "SELECT * FROM asistente_solicitudes_paquete
              WHERE id = :id AND estado = 'pendiente' AND eliminado = false" . ($idEmpresa !== null ? ' AND id_empresa = :e' : '') . '
              FOR UPDATE'
        );
        $p = [':id' => $id];
        if ($idEmpresa !== null) {
            $p[':e'] = $idEmpresa;
        }
        $st->execute($p);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function cerrarSolicitud(int $id, string $estado, ?string $respuesta, ?int $idMovimiento, int $idUsuario): void
    {
        $this->db->prepare(
            'UPDATE asistente_solicitudes_paquete
                SET estado = :s, respuesta = :r, id_movimiento = :m, atendida_at = CURRENT_TIMESTAMP, atendida_by = :u,
                    updated_at = CURRENT_TIMESTAMP, updated_by = :u2
              WHERE id = :id'
        )->execute([':s' => $estado, ':r' => $respuesta !== null && $respuesta !== '' ? mb_substr($respuesta, 0, 300) : null,
            ':m' => $idMovimiento, ':u' => $idUsuario, ':u2' => $idUsuario, ':id' => $id]);
    }
}
