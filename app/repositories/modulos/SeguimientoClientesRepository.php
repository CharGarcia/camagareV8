<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\FiltrosBusqueda;
use App\Helpers\OrdenListado;
use App\repositories\BaseRepository;
use PDO;

/**
 * Seguimiento a clientes (postventa de CaMaGaRe).
 *
 * Excepción a CLAUDE.md §4 (como el Chat de soporte): `id_empresa` es la empresa ATENDIDA,
 * así que los listados NO filtran por la empresa activa. Quién entra lo decide el controlador
 * (equipo de la empresa que vende el sistema) y el alcance propio va en $idAsesor.
 */
class SeguimientoClientesRepository extends BaseRepository
{
    public const MAPA_ORDEN = [
        'fecha' => 's.fecha_programada', 'empresa' => 'e.nombre', 'contacto' => 's.contacto_nombre',
        'telefono' => 's.contacto_telefono', 'etapa' => 's.etapa', 'estado' => 's.estado', 'intentos' => 's.intentos',
        'uso' => 'ultimo_uso', 'calificacion' => 's.calificacion', 'asesor' => 'a.nombre', 'completado' => 's.completado_at',
    ];
    public const MAPA_ORDEN_PENDIENTES = [
        'fecha' => 'p.created_at', 'empresa' => 'e.nombre', 'tipo' => 'p.tipo', 'modulo' => 'p.modulo', 'motivo' => 'p.motivo',
        'detalle' => 'p.detalle', 'grave' => 'p.grave', 'estado' => 'p.estado', 'responsable' => 'r.nombre',
        'limite' => 'p.fecha_limite', 'avisado' => 'p.avisado_at',
    ];
    public const MAPA_ORDEN_REFERIDOS = [
        'fecha' => 'f.created_at', 'refiere' => 'f.refiere_nombre', 'empresa' => 'e.nombre', 'nombre' => 'f.nombre',
        'telefono' => 'f.telefono', 'estado' => 'f.estado', 'vence' => 'f.vence_at', 'base' => 'f.valor_base',
        'comision' => 'f.comision', 'pagada' => 'f.pagada_at',
    ];

    private const EMPRESA = "COALESCE(NULLIF(e.nombre_comercial, ''), e.nombre)";
    private const RUC_E = "regexp_replace(COALESCE(e.ruc, ''), '[^0-9]', '', 'g')";
    /** RUC de las empresas que venden el sistema (controladoras de suscripciones). */
    private const RUC_VENDEDORAS = "SELECT regexp_replace(COALESCE(cv.ruc, ''), '[^0-9]', '', 'g')
                                      FROM empresas cv
                                     WHERE cv.eliminado = false
                                       AND EXISTS (SELECT 1 FROM empresas x WHERE x.id_empresa_suscripciones = cv.id AND x.eliminado = false)";

    public function __construct()
    {
        parent::__construct('seguimientos');
    }

    public function disponible(): bool
    {
        return $this->tablaExiste('seguimiento_referidos');
    }

    private function filas(string $sql, array $p = []): array
    {
        $st = $this->db->prepare($sql);
        $st->execute($p);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    private function fila(string $sql, array $p = []): ?array
    {
        return $this->filas($sql, $p)[0] ?? null;
    }

    private function ejecutar(string $sql, array $p): int
    {
        $st = $this->db->prepare($sql);
        $st->execute($p);
        return $st->rowCount();
    }

    /** INSERT con las columnas del arreglo (claves fijadas en el Service, nunca del usuario). */
    public function insertar(string $tabla, array $d): int
    {
        $cols = array_keys($d);
        $st = $this->db->prepare("INSERT INTO {$tabla} (" . implode(', ', $cols) . ') VALUES (:' . implode(', :', $cols) . ') RETURNING id');
        $st->execute($this->valores($tabla, $d));
        return (int) $st->fetchColumn();
    }

    public function actualizar(string $tabla, int $id, array $d, ?int $idUsuario): void
    {
        $d['updated_by'] = $idUsuario;
        $set = implode(', ', array_map(static fn (string $c): string => "{$c} = :{$c}", array_keys($d)));
        $this->ejecutar("UPDATE {$tabla} SET {$set}, updated_at = NOW() WHERE id = :pk", $this->valores($tabla, $d) + [':pk' => $id]);
    }

    public function eliminar(string $tabla, int $id, int $idUsuario): void
    {
        $this->ejecutar("UPDATE {$tabla} SET eliminado = true, deleted_at = NOW(), deleted_by = :u WHERE id = :id AND eliminado = false",
            [':u' => $idUsuario, ':id' => $id]);
    }

    private function valores(string $tabla, array $d): array
    {
        $p = [];
        foreach ($d as $c => $v) {
            $p[":{$c}"] = is_bool($v) ? ($v ? 'true' : 'false') : (is_string($v) ? $this->caparTexto($c, $v, $tabla) : $v);
        }
        return $p;
    }

    // ─── Configuración y preguntas ──────────────────────────────────────────────

    public function getConfig(): array
    {
        return $this->fila('SELECT * FROM seguimiento_config WHERE id = 1')
            ?? throw new \RuntimeException('Falta la configuración del seguimiento (seguimiento_config).');
    }

    public function getPreguntas(?string $etapa = null): array
    {
        if ($etapa === null) {
            return $this->filas('SELECT * FROM seguimiento_preguntas WHERE eliminado = false ORDER BY orden, id');
        }
        return $this->filas(
            "SELECT * FROM seguimiento_preguntas
              WHERE eliminado = false AND estado = 'activo' AND :e = ANY(string_to_array(etapas, ','))
              ORDER BY orden, id",
            [':e' => $etapa]
        );
    }

    public function getPregunta(int $id): ?array
    {
        return $this->fila('SELECT * FROM seguimiento_preguntas WHERE id = :id AND eliminado = false', [':id' => $id]);
    }

    // ─── Generación automática ──────────────────────────────────────────────────

    public function lock(string $clave): void
    {
        $this->ejecutar("SELECT pg_advisory_xact_lock(hashtext('seguimiento:' || :c))", [':c' => $clave]);
    }

    /**
     * Clientes (un RUC = un cliente) activos y sin seguimiento abierto, con lo que hace falta
     * para decidir si toca llamarlos. Excluye la demo y a quien vende el sistema.
     */
    public function getClientesParaGenerar(): array
    {
        return $this->filas(
            "WITH cli AS (
                SELECT " . self::RUC_E . " AS ruc, e.id,
                       LEAST(COALESCE(e.created_at, e.fecha_agregado), COALESCE(e.fecha_agregado, e.created_at)) AS alta
                  FROM empresas e
                 WHERE e.eliminado = false AND e.estado = '1' AND COALESCE(e.es_demo, false) = false
             ), uso AS (
                SELECT id_empresa, MAX(f) AS f FROM (
                    SELECT id_empresa, MAX(ultima_actividad) AS f FROM metricas_actividad_usuario GROUP BY id_empresa
                    UNION ALL
                    SELECT id_empresa, MAX(ultimo_uso) FROM usuarios_submodulos_uso GROUP BY id_empresa
                ) q GROUP BY id_empresa
             )
             SELECT c.ruc, CURRENT_DATE - MIN(c.alta)::date AS dias_alta,
                    CURRENT_DATE - MAX(uso.f)::date AS dias_sin_uso,
                    MAX(u.dias) AS dias_ultimo, MAX(u.estado) AS ultimo_estado,
                    EXISTS (SELECT 1 FROM seguimientos s WHERE s.ruc = c.ruc AND s.etapa = 'bienvenida') AS tuvo_bienvenida,
                    EXISTS (SELECT 1 FROM seguimientos s WHERE s.ruc = c.ruc AND s.etapa = 'mes') AS tuvo_mes
               FROM cli c
               LEFT JOIN uso ON uso.id_empresa = c.id
               LEFT JOIN LATERAL (
                    SELECT CURRENT_DATE - COALESCE(s.completado_at, s.updated_at, s.created_at)::date AS dias, s.estado
                      FROM seguimientos s
                     WHERE s.ruc = c.ruc AND s.estado NOT IN ('pendiente', 'enviado')
                     ORDER BY COALESCE(s.completado_at, s.updated_at, s.created_at) DESC LIMIT 1
               ) u ON true
              WHERE c.ruc <> '' AND c.alta IS NOT NULL
                AND c.ruc NOT IN (" . self::RUC_VENDEDORAS . ")
                AND NOT EXISTS (SELECT 1 FROM seguimientos s WHERE s.ruc = c.ruc AND s.eliminado = false AND s.estado IN ('pendiente', 'enviado'))
              GROUP BY c.ruc
              ORDER BY MIN(c.alta)"
        );
    }

    /**
     * Personas del cliente a las que se puede llamar: usuarios activos de sus empresas, sin los
     * del equipo que vende el sistema ni quien pidió no recibir llamadas. Primero quien más lo usa.
     */
    public function getContactos(string $ruc, int $diasMinimo, bool $incluirRecientes = false): array
    {
        $recientes = $incluirRecientes ? '' :
            "AND NOT EXISTS (SELECT 1 FROM seguimientos s
                              WHERE s.id_usuario_contacto = u.id AND s.eliminado = false AND s.ruc <> :r2
                                AND (s.estado IN ('pendiente', 'enviado') OR s.created_at > NOW() - make_interval(days => " . (int) $diasMinimo . ")))";
        $p = [':r' => $ruc] + ($incluirRecientes ? [] : [':r2' => $ruc]);
        return $this->filas(
            "SELECT * FROM (
                SELECT DISTINCT ON (u.id) u.id, u.nombre, u.nivel, e.id AS id_empresa, " . self::EMPRESA . " AS empresa,
                       COALESCE(ant.contacto_telefono, NULLIF(u.telefono, '')) AS telefono,
                       COALESCE(ant.contacto_correo, NULLIF(u.mail, '')) AS correo,
                       COALESCE(m.latidos, 0) AS uso
                  FROM empresas e
                  JOIN empresa_asignada ea ON ea.id_empresa = e.id
                  JOIN usuarios u ON u.id = ea.id_usuario
                  LEFT JOIN LATERAL (SELECT SUM(latidos) AS latidos FROM metricas_actividad_usuario x
                                      WHERE x.id_empresa = e.id AND x.id_usuario = u.id AND x.fecha > CURRENT_DATE - 60) m ON true
                  LEFT JOIN LATERAL (SELECT s.contacto_telefono, s.contacto_correo FROM seguimientos s
                                      WHERE s.id_usuario_contacto = u.id AND s.eliminado = false ORDER BY s.id DESC LIMIT 1) ant ON true
                 WHERE " . self::RUC_E . " = :r AND e.eliminado = false AND e.estado = '1'
                   AND u.eliminado = false AND u.estado = '1' AND u.nivel IN (1, 2) AND COALESCE(u.solo_red, false) = false
                   AND NOT EXISTS (SELECT 1 FROM seguimiento_no_contactar n WHERE n.id_usuario = u.id AND n.eliminado = false)
                   AND NOT EXISTS (SELECT 1 FROM empresa_asignada ev JOIN empresas v ON v.id = ev.id_empresa
                                    WHERE ev.id_usuario = u.id
                                      AND regexp_replace(COALESCE(v.ruc, ''), '[^0-9]', '', 'g') IN (" . self::RUC_VENDEDORAS . "))
                   {$recientes}
                 ORDER BY u.id, COALESCE(m.latidos, 0) DESC, e.id
             ) q ORDER BY uso DESC, (telefono IS NOT NULL) DESC, nivel DESC, id",
            $p
        );
    }

    /** Llamadas periódicas y por inactividad que el sistema ya agregó hoy. */
    public function contarGeneradosHoy(): int
    {
        return (int) $this->fila("SELECT COUNT(*) AS n FROM seguimientos
             WHERE origen = 'sistema' AND etapa IN ('semestral', 'inactivo') AND created_at >= CURRENT_DATE")['n'];
    }

    /** Cierra los formularios vencidos y los referidos fuera de plazo. */
    public function cerrarVencidos(): void
    {
        $this->db->exec("UPDATE seguimientos SET estado = 'sin_respuesta', updated_at = NOW()
                          WHERE estado = 'enviado' AND eliminado = false AND token_expira < NOW()");
        $this->db->exec("UPDATE seguimiento_referidos SET estado = 'vencido', updated_at = NOW()
                          WHERE estado IN ('registrado', 'contactado') AND eliminado = false AND vence_at < CURRENT_DATE");
    }

    public function marcarGeneracion(): void
    {
        $this->db->exec('UPDATE seguimiento_config SET ultima_generacion = NOW() WHERE id = 1');
    }

    // ─── Empresas, usuarios y equipo ────────────────────────────────────────────

    public function buscarEmpresas(string $q): array
    {
        $p = [];
        $cond = FiltrosBusqueda::condicionTexto(['e.nombre', 'e.nombre_comercial', 'e.ruc'], $q, $p);
        return $this->filas(
            "SELECT DISTINCT ON (" . self::RUC_E . ") " . self::RUC_E . " AS ruc, e.id, " . self::EMPRESA . " AS empresa
               FROM empresas e
              WHERE e.eliminado = false AND e.estado = '1' AND " . self::RUC_E . " <> ''
                AND " . self::RUC_E . " NOT IN (" . self::RUC_VENDEDORAS . ")" . ($cond !== '' ? " AND {$cond}" : '') . "
              ORDER BY " . self::RUC_E . ", e.id LIMIT 15",
            $p
        );
    }

    public function rucExisteComoCliente(string $ruc): bool
    {
        return $this->fila("SELECT 1 AS x FROM empresas e WHERE e.eliminado = false
              AND (" . self::RUC_E . " = :r OR " . self::RUC_E . " = :r2) LIMIT 1", [':r' => $ruc, ':r2' => $ruc . '001']) !== null;
    }

    /** ¿El teléfono o el correo es de alguien que ya usa el sistema? */
    public function esUsuarioDelSistema(string $telefono, string $correo): bool
    {
        $tel = substr(preg_replace('/\D/', '', $telefono) ?? '', -9);
        return $this->fila(
            "SELECT 1 AS x FROM usuarios WHERE eliminado = false
               AND ((:c <> '' AND lower(mail) = :c2) OR (:t <> '' AND right(regexp_replace(COALESCE(telefono, ''), '[^0-9]', '', 'g'), 9) = :t2)) LIMIT 1",
            [':c' => $correo, ':c2' => $correo, ':t' => strlen($tel) === 9 ? $tel : '', ':t2' => $tel]
        ) !== null;
    }

    /** Referido anterior todavía vigente (o ya ganado) de la misma persona. */
    public function referidoRepetido(string $telefono, string $correo, string $ruc): ?array
    {
        $tel = substr(preg_replace('/\D/', '', $telefono) ?? '', -9);
        return $this->fila(
            "SELECT id, nombre FROM seguimiento_referidos
              WHERE eliminado = false AND estado NOT IN ('no_contrato', 'vencido', 'no_valido')
                AND ((:c <> '' AND lower(correo) = :c2) OR (:r <> '' AND ruc = :r2)
                  OR (:t <> '' AND right(regexp_replace(COALESCE(telefono, ''), '[^0-9]', '', 'g'), 9) = :t2))
              ORDER BY id LIMIT 1",
            [':c' => $correo, ':c2' => $correo, ':r' => $ruc, ':r2' => $ruc, ':t' => strlen($tel) === 9 ? $tel : '', ':t2' => $tel]
        );
    }

    /** ¿Ya estaba en el CRM de la empresa? (compara los últimos 9 dígitos del teléfono) */
    public function contactoEnCrm(int $idEmpresaCrm, string $telefono, string $correo): bool
    {
        if (!$this->tablaExiste('crm_contactos')) {
            return false;
        }
        $tel = substr(preg_replace('/\D/', '', $telefono) ?? '', -9);
        return $this->fila(
            "SELECT 1 AS x FROM crm_contactos WHERE id_empresa = :e AND eliminado = false
               AND ((:c <> '' AND lower(correo) = :c2) OR (:t <> '' AND right(regexp_replace(COALESCE(telefono, ''), '[^0-9]', '', 'g'), 9) = :t2)) LIMIT 1",
            [':e' => $idEmpresaCrm, ':c' => $correo, ':c2' => $correo, ':t' => strlen($tel) === 9 ? $tel : '', ':t2' => $tel]
        ) !== null;
    }

    /** Empresas que venden el sistema (para elegir dónde van los referidos). */
    public function getEmpresasVendedoras(): array
    {
        return $this->filas("SELECT e.id, " . self::EMPRESA . " || ' (' || COALESCE(e.establecimiento, '001') || ')' AS nombre
               FROM empresas e
              WHERE e.eliminado = false AND e.estado = '1' AND " . self::RUC_E . " IN (" . self::RUC_VENDEDORAS . ")
              ORDER BY (SELECT COUNT(*) FROM empresas x WHERE x.id_empresa_suscripciones = e.id AND x.eliminado = false) DESC, e.id");
    }

    /** Quienes pueden atender: permiso de actualizar en el módulo en una empresa vendedora, o nivel 3. */
    public function getAsesores(): array
    {
        return $this->filas(
            "SELECT u.id, u.nombre FROM usuarios u
              WHERE u.eliminado = false AND u.estado = '1'
                AND (u.nivel = 3 OR EXISTS (
                    SELECT 1 FROM modulos_asignados ma
                      JOIN submodulos_menu sm ON sm.id = ma.id_submodulo AND REPLACE(LOWER(sm.ruta), '_', '-') = 'modulos/seguimiento-clientes'
                      JOIN empresas e ON e.id = ma.id_empresa AND e.eliminado = false
                     WHERE ma.id_usuario = u.id AND ma.u = 1 AND " . self::RUC_E . " IN (" . self::RUC_VENDEDORAS . ")))
              ORDER BY u.nombre"
        );
    }

    /** Módulos que usa el contacto: ruta normalizada => nombre. */
    public function getModulosDeUsuario(int $idUsuario, string $ruc): array
    {
        $rows = $this->filas(
            "SELECT DISTINCT REPLACE(LOWER(sm.ruta), '_', '-') AS ruta, sm.nombre_submodulo AS nombre
               FROM modulos_asignados ma
               JOIN submodulos_menu sm ON sm.id = ma.id_submodulo AND sm.status = 1 AND sm.ruta LIKE 'modulos/%'
               JOIN empresas e ON e.id = ma.id_empresa
              WHERE ma.id_usuario = :u AND ma.r = 1 AND " . self::RUC_E . " = :r
              ORDER BY nombre",
            [':u' => $idUsuario, ':r' => $ruc]
        );
        return array_column($rows, 'nombre', 'ruta');
    }

    /** Uso reciente del cliente: última vez, días activos en 30 días y módulos más usados. */
    public function getUso(string $ruc): array
    {
        $r = $this->fila(
            "SELECT MAX(m.ultima_actividad) AS ultima, COUNT(DISTINCT m.fecha) FILTER (WHERE m.fecha > CURRENT_DATE - 30) AS dias,
                    COUNT(DISTINCT m.id_usuario) FILTER (WHERE m.fecha > CURRENT_DATE - 30) AS usuarios
               FROM metricas_actividad_usuario m JOIN empresas e ON e.id = m.id_empresa
              WHERE " . self::RUC_E . " = :r", [':r' => $ruc]) ?? [];
        $r['modulos'] = array_column($this->filas(
            "SELECT sm.nombre_submodulo AS n FROM usuarios_submodulos_uso x
               JOIN empresas e ON e.id = x.id_empresa JOIN submodulos_menu sm ON sm.id = x.id_submodulo
              WHERE " . self::RUC_E . " = :r GROUP BY sm.nombre_submodulo ORDER BY SUM(x.veces) DESC LIMIT 5", [':r' => $ruc]), 'n');
        return $r;
    }

    /** Conversaciones con el chat de soporte en los últimos 90 días. */
    public function getSoporte(string $ruc): array
    {
        if (!$this->tablaExiste('soporte_conversaciones')) {
            return ['total' => 0, 'abiertas' => 0, 'calificacion' => null];
        }
        return $this->fila(
            "SELECT COUNT(*) AS total, COUNT(*) FILTER (WHERE c.cerrada_at IS NULL) AS abiertas, ROUND(AVG(c.calificacion), 1) AS calificacion
               FROM soporte_conversaciones c JOIN empresas e ON e.id = c.id_empresa
              WHERE c.eliminado = false AND c.created_at > NOW() - INTERVAL '90 days' AND " . self::RUC_E . " = :r", [':r' => $ruc]);
    }

    // ─── Seguimientos ───────────────────────────────────────────────────────────

    public function getPorId(int $id, bool $bloquear = false): ?array
    {
        return $this->fila(
            "SELECT s.*, " . self::EMPRESA . " AS empresa, a.nombre AS asesor
               FROM seguimientos s JOIN empresas e ON e.id = s.id_empresa LEFT JOIN usuarios a ON a.id = s.id_asesor
              WHERE s.id = :id AND s.eliminado = false" . ($bloquear ? ' FOR UPDATE OF s' : ''), [':id' => $id]);
    }

    /** Formulario público: solo con la empresa activa (§6, endpoints sin sesión). */
    public function getPorToken(string $token, bool $bloquear = false): ?array
    {
        return $this->fila(
            "SELECT s.*, " . self::EMPRESA . " AS empresa, a.nombre AS asesor
               FROM seguimientos s
               JOIN empresas e ON e.id = s.id_empresa AND e.estado = '1' AND e.eliminado = false
               LEFT JOIN usuarios a ON a.id = s.id_asesor
              WHERE s.token = :t AND s.eliminado = false AND s.token_expira > NOW()
                AND s.estado IN ('enviado', 'pendiente', 'completado')" . ($bloquear ? ' FOR UPDATE OF s' : ''), [':t' => $token]);
    }

    public function hayAbierto(string $ruc): ?array
    {
        return $this->fila("SELECT id FROM seguimientos WHERE ruc = :r AND eliminado = false AND estado IN ('pendiente', 'enviado')", [':r' => $ruc]);
    }

    /** Días desde el último seguimiento cerrado del cliente. */
    public function diasUltimo(string $ruc): ?int
    {
        $r = $this->fila("SELECT CURRENT_DATE - MAX(COALESCE(completado_at, updated_at, created_at))::date AS d
             FROM seguimientos WHERE ruc = :r AND eliminado = false AND estado IN ('completado', 'sin_respuesta')", [':r' => $ruc]);
        return $r['d'] === null ? null : (int) $r['d'];
    }

    public function noContactar(int $idUsuario): ?array
    {
        return $this->fila('SELECT * FROM seguimiento_no_contactar WHERE id_usuario = :u AND eliminado = false', [':u' => $idUsuario]);
    }

    public function hayProblemasGraves(string $ruc): bool
    {
        return $this->fila("SELECT 1 AS x FROM seguimiento_pendientes p JOIN seguimientos s ON s.id = p.id_seguimiento
              WHERE s.ruc = :r AND p.eliminado = false AND p.grave AND p.estado IN ('abierto', 'en_proceso') LIMIT 1", [':r' => $ruc]) !== null;
    }

    /** Días desde la última oferta a esa persona, sin contar la de este seguimiento. */
    public function diasUltimaOferta(int $idUsuario, int $exceptoSeguimiento): ?int
    {
        $r = $this->fila('SELECT CURRENT_DATE - MAX(oferta_at)::date AS d FROM seguimientos
             WHERE id_usuario_contacto = :u AND id <> :s AND eliminado = false', [':u' => $idUsuario, ':s' => $exceptoSeguimiento]);
        return $r['d'] === null ? null : (int) $r['d'];
    }

    public function detalle(string $tabla, int $idSeguimiento): array
    {
        $tablas = ['seguimiento_intentos', 'seguimiento_respuestas', 'seguimiento_pendientes', 'seguimiento_videos', 'seguimiento_referidos'];
        if (!in_array($tabla, $tablas, true)) {
            throw new \LogicException('Tabla no válida.');
        }
        return $this->filas("SELECT t.*, u.nombre AS usuario FROM {$tabla} t LEFT JOIN usuarios u ON u.id = t.created_by
              WHERE t.id_seguimiento = :s AND t.eliminado = false ORDER BY t.id", [':s' => $idSeguimiento]);
    }

    /** Seguimientos anteriores del mismo cliente. */
    public function getAnteriores(string $ruc, int $excepto): array
    {
        return $this->filas(
            "SELECT s.id, s.etapa, s.estado, s.contacto_nombre, s.calificacion, s.nps, s.notas,
                    COALESCE(s.completado_at, s.updated_at, s.created_at) AS fecha, a.nombre AS asesor,
                    (SELECT string_agg(p.detalle || ' (' || p.estado || ')', ' · ' ORDER BY p.id) FROM seguimiento_pendientes p
                      WHERE p.id_seguimiento = s.id AND p.eliminado = false) AS pendientes
               FROM seguimientos s LEFT JOIN usuarios a ON a.id = s.id_asesor
              WHERE s.ruc = :r AND s.id <> :id AND s.eliminado = false ORDER BY fecha DESC LIMIT 20", [':r' => $ruc, ':id' => $excepto]);
    }

    public function getHijo(string $tabla, int $id, bool $bloquear = false): ?array
    {
        if (!in_array($tabla, ['seguimiento_pendientes', 'seguimiento_videos', 'seguimiento_referidos'], true)) {
            throw new \LogicException('Tabla no válida.');
        }
        return $this->fila("SELECT t.*, s.contacto_nombre, s.contacto_telefono, s.contacto_correo, s.id_asesor, s.created_by AS seg_creador,
                    s.ruc AS ruc_cliente, " . self::EMPRESA . " AS empresa
               FROM {$tabla} t JOIN seguimientos s ON s.id = t.id_seguimiento JOIN empresas e ON e.id = t.id_empresa
              WHERE t.id = :id AND t.eliminado = false" . ($bloquear ? ' FOR UPDATE OF t' : ''), [':id' => $id]);
    }

    /** Primera factura de producción del referido en las empresas que venden el sistema. */
    public function primerasFacturas(string $ruc, string $desde): array
    {
        return $this->filas(
            "SELECT v.id, v.id_empresa, v.fecha_emision, v.total_sin_impuestos,
                    v.establecimiento || '-' || v.punto_emision || '-' || v.secuencial AS numero
               FROM ventas_cabecera v
               JOIN clientes c ON c.id = v.id_cliente
               JOIN empresas e ON e.id = v.id_empresa
              WHERE " . self::RUC_E . " IN (" . self::RUC_VENDEDORAS . ")
                AND regexp_replace(COALESCE(c.identificacion, ''), '[^0-9]', '', 'g') IN (:r, :r2)
                AND v.eliminado = false AND v.estado = 'autorizado' AND v.tipo_ambiente = '2' AND v.fecha_emision >= :d
              ORDER BY v.fecha_emision, v.id LIMIT 5",
            [':r' => $ruc, ':r2' => $ruc . '001', ':d' => $desde]
        );
    }

    // ─── Listados ───────────────────────────────────────────────────────────────

    /** Alcance propio (§6): lo asignado al asesor o creado por él. */
    private function alcance(array &$p, ?int $idAsesor, string $extra = ''): string
    {
        if ($idAsesor === null) {
            return '';
        }
        $p[':uf1'] = $idAsesor;
        $p[':uf2'] = $idAsesor;
        if ($extra !== '') {
            $p[':uf3'] = $idAsesor;
        }
        return ' AND (s.id_asesor = :uf1 OR s.created_by = :uf2' . ($extra !== '' ? " OR {$extra} = :uf3" : '') . ')';
    }

    /** Condición de cada pestaña del listado de llamadas. */
    private function condVista(string $vista, int $diasRecordatorio): string
    {
        $recordar = "(s.estado = 'enviado' AND s.recordatorio_at IS NULL AND s.enviado_at <= NOW() - make_interval(days => {$diasRecordatorio}))";
        return match ($vista) {
            'por_llamar'  => "((s.estado = 'pendiente' AND s.fecha_programada <= CURRENT_DATE) OR {$recordar} OR (s.estado = 'completado' AND s.volver_llamar))",
            'programadas' => "(s.estado = 'pendiente' AND s.fecha_programada > CURRENT_DATE)",
            'enviados'    => "(s.estado = 'enviado')",
            'videos'      => "EXISTS (SELECT 1 FROM seguimiento_videos sv WHERE sv.id_seguimiento = s.id AND sv.eliminado = false
                                       AND sv.ayudo IS NULL AND sv.revisar_desde <= CURRENT_DATE)",
            'historial'   => "(s.estado NOT IN ('pendiente', 'enviado'))",
            default       => 'true',
        };
    }

    public function conteosSeguimientos(array $vistas, ?int $idAsesor, int $diasRecordatorio): array
    {
        $p = [];
        $cols = array_map(fn (string $v): string => 'COUNT(*) FILTER (WHERE ' . $this->condVista($v, $diasRecordatorio) . ") AS {$v}", $vistas);
        $w = $this->alcance($p, $idAsesor);
        return array_map('intval', $this->fila('SELECT ' . implode(', ', $cols) . " FROM seguimientos s WHERE s.eliminado = false{$w}", $p));
    }

    public function listarSeguimientos(string $vista, string $buscar, int $page, int $perPage, array $orden, ?int $idAsesor, int $diasRecordatorio): array
    {
        $p = [];
        $where = 'WHERE s.eliminado = false AND ' . $this->condVista($vista, $diasRecordatorio) . $this->alcance($p, $idAsesor);
        $this->filtrar($where, $p, $buscar, ['e.nombre', 'e.nombre_comercial', 'e.ruc', 's.contacto_nombre', 's.contacto_telefono', 's.contacto_correo', 'a.nombre'], [
            'texto'    => ['empresa' => self::EMPRESA, 'ruc' => 's.ruc', 'contacto' => 's.contacto_nombre', 'telefono' => 's.contacto_telefono', 'correo' => 's.contacto_correo', 'asesor' => 'a.nombre'],
            'exacto'   => ['etapa' => 's.etapa', 'estado' => 's.estado'],
            'fecha'    => ['fecha' => 's.fecha_programada', 'completado' => 's.completado_at'],
            'numerico' => ['calificacion' => 's.calificacion', 'nps' => 's.nps', 'intentos' => 's.intentos'],
        ]);
        return $this->paginar(
            "SELECT s.*, " . self::EMPRESA . " AS empresa, a.nombre AS asesor,
                    (SELECT MAX(m.ultima_actividad) FROM metricas_actividad_usuario m WHERE m.id_empresa = s.id_empresa) AS ultimo_uso,
                    (s.estado = 'enviado' AND s.recordatorio_at IS NULL AND s.enviado_at <= NOW() - make_interval(days => {$diasRecordatorio})) AS recordar",
            "FROM seguimientos s JOIN empresas e ON e.id = s.id_empresa LEFT JOIN usuarios a ON a.id = s.id_asesor {$where}",
            $p, OrdenListado::clausula($orden, self::MAPA_ORDEN, 's.fecha_programada', 's.id DESC'), $page, $perPage
        );
    }

    public function conteosPendientes(?int $idAsesor): array
    {
        $p = [];
        $w = $this->alcance($p, $idAsesor, 'p.id_responsable');
        return array_map('intval', $this->fila(
            "SELECT COUNT(*) FILTER (WHERE p.estado IN ('abierto', 'en_proceso')) AS abiertos,
                    COUNT(*) FILTER (WHERE p.estado IN ('resuelto', 'descartado') AND p.avisado_at IS NULL) AS por_avisar,
                    COUNT(*) FILTER (WHERE p.estado IN ('resuelto', 'descartado') AND p.avisado_at IS NOT NULL) AS cerrados,
                    COUNT(*) AS todos
               FROM seguimiento_pendientes p JOIN seguimientos s ON s.id = p.id_seguimiento
              WHERE p.eliminado = false AND s.eliminado = false{$w}", $p));
    }

    public function listarPendientes(string $vista, string $buscar, int $page, int $perPage, array $orden, ?int $idAsesor): array
    {
        $p = [];
        $where = 'WHERE p.eliminado = false AND s.eliminado = false' . match ($vista) {
            'abiertos'   => " AND p.estado IN ('abierto', 'en_proceso')",
            'por_avisar' => " AND p.estado IN ('resuelto', 'descartado') AND p.avisado_at IS NULL",
            'cerrados'   => " AND p.estado IN ('resuelto', 'descartado') AND p.avisado_at IS NOT NULL",
            default      => '',
        } . $this->alcance($p, $idAsesor, 'p.id_responsable');
        $this->filtrar($where, $p, $buscar, ['e.nombre', 'e.nombre_comercial', 's.contacto_nombre', 'p.modulo', 'p.detalle', 'p.solucion', 'r.nombre'], [
            'texto'  => ['empresa' => self::EMPRESA, 'modulo' => 'p.modulo', 'detalle' => 'p.detalle', 'responsable' => 'r.nombre'],
            'exacto' => ['tipo' => 'p.tipo', 'motivo' => 'p.motivo', 'estado' => 'p.estado', 'grave' => "CASE WHEN p.grave THEN 'si' ELSE 'no' END"],
            'fecha'  => ['fecha' => 'p.created_at', 'limite' => 'p.fecha_limite'],
        ]);
        return $this->paginar(
            "SELECT p.*, " . self::EMPRESA . " AS empresa, s.contacto_nombre, r.nombre AS responsable",
            "FROM seguimiento_pendientes p JOIN seguimientos s ON s.id = p.id_seguimiento JOIN empresas e ON e.id = p.id_empresa
             LEFT JOIN usuarios r ON r.id = p.id_responsable {$where}",
            $p, OrdenListado::clausula($orden, self::MAPA_ORDEN_PENDIENTES, 'p.created_at', 'p.id DESC'), $page, $perPage
        );
    }

    public function conteosReferidos(?int $idAsesor): array
    {
        $p = [];
        $w = $this->alcance($p, $idAsesor);
        return array_map('intval', $this->fila(
            "SELECT COUNT(*) FILTER (WHERE f.estado IN ('registrado', 'contactado', 'contrato')) AS en_curso,
                    COUNT(*) FILTER (WHERE f.estado = 'por_pagar') AS por_pagar,
                    COUNT(*) FILTER (WHERE f.estado IN ('pagada', 'no_contrato', 'vencido', 'no_valido')) AS cerrados,
                    COUNT(*) AS todos
               FROM seguimiento_referidos f JOIN seguimientos s ON s.id = f.id_seguimiento
              WHERE f.eliminado = false AND s.eliminado = false{$w}", $p));
    }

    public function listarReferidos(string $vista, string $buscar, int $page, int $perPage, array $orden, ?int $idAsesor): array
    {
        $p = [];
        $where = 'WHERE f.eliminado = false AND s.eliminado = false' . match ($vista) {
            'en_curso'  => " AND f.estado IN ('registrado', 'contactado', 'contrato')",
            'por_pagar' => " AND f.estado = 'por_pagar'",
            'cerrados'  => " AND f.estado IN ('pagada', 'no_contrato', 'vencido', 'no_valido')",
            default     => '',
        } . $this->alcance($p, $idAsesor);
        $this->filtrar($where, $p, $buscar, ['f.refiere_nombre', 'e.nombre', 'e.nombre_comercial', 'f.nombre', 'f.empresa_referida', 'f.ruc', 'f.telefono', 'f.correo'], [
            'texto'    => ['refiere' => 'f.refiere_nombre', 'empresa' => self::EMPRESA, 'nombre' => 'f.nombre', 'referida' => 'f.empresa_referida', 'ruc' => 'f.ruc'],
            'exacto'   => ['estado' => 'f.estado'],
            'fecha'    => ['fecha' => 'f.created_at', 'vence' => 'f.vence_at', 'pagada' => 'f.pagada_at'],
            'numerico' => ['comision' => 'f.comision'],
        ]);
        return $this->paginar(
            "SELECT f.*, " . self::EMPRESA . " AS empresa",
            "FROM seguimiento_referidos f JOIN seguimientos s ON s.id = f.id_seguimiento JOIN empresas e ON e.id = f.id_empresa {$where}",
            $p, OrdenListado::clausula($orden, self::MAPA_ORDEN_REFERIDOS, 'f.created_at', 'f.id DESC'), $page, $perPage
        );
    }

    /** Módulos con problemas y sin ningún video activo: qué grabar primero. */
    public function modulosSinVideo(): array
    {
        return $this->filas(
            "SELECT p.modulo, COUNT(*) AS problemas, COUNT(DISTINCT s.ruc) AS clientes,
                    COUNT(*) FILTER (WHERE p.motivo = 'capacitacion') AS dudas
               FROM seguimiento_pendientes p JOIN seguimientos s ON s.id = p.id_seguimiento AND s.eliminado = false
              WHERE p.eliminado = false AND p.tipo = 'problema' AND p.ruta_modulo IS NOT NULL
                AND NOT EXISTS (SELECT 1 FROM videos_ayuda_modulos vm JOIN videos_ayuda v ON v.id = vm.id_video
                                 WHERE vm.ruta_modulo = p.ruta_modulo AND v.eliminado = false AND v.estado = 'activo')
              GROUP BY p.modulo ORDER BY dudas DESC, problemas DESC, p.modulo LIMIT 50"
        );
    }

    private function filtrar(string &$where, array &$p, string $buscar, array $libres, array $mapas): void
    {
        $parsed = FiltrosBusqueda::parsear($buscar);
        if ($parsed['texto_libre'] !== '') {
            $c = FiltrosBusqueda::condicionTexto($libres, $parsed['texto_libre'], $p);
            if ($c !== '') {
                $where .= " AND {$c}";
            }
        }
        FiltrosBusqueda::aplicarFiltros($where, $p, $parsed['filtros'], $mapas);
    }

    private function paginar(string $select, string $from, array $p, string $orderBy, int $page, int $perPage): array
    {
        $total = (int) $this->fila("SELECT COUNT(*) AS n {$from}", $p)['n'];
        $limit = $perPage > 0 ? ' LIMIT ' . $perPage . ' OFFSET ' . (max(1, $page) - 1) * $perPage : '';
        return ['rows' => $this->filas("{$select} {$from} {$orderBy}{$limit}", $p), 'total' => $total];
    }
}
