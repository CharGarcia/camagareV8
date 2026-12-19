<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

/**
 * Asistente de ajustes con IA en Estados Financieros (docs/diseno/asistente-ajustes-eeff.md).
 * Fase 1: conversaciones y mensajes del panel, y las consultas de solo lectura que las
 * herramientas no encuentran en otro repositorio (declaraciones presentadas, conciliaciones).
 * Fase 2: propuestas de asiento (eeff_ajustes_propuestas).
 */
class AjustesEeffRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('eeff_ajustes_conversaciones');
    }

    /** ¿Ya se aplicó el SQL de la fase 1? */
    public function disponible(): bool
    {
        return $this->tablaExiste('eeff_ajustes_conversaciones') && $this->tablaExiste('eeff_ajustes_mensajes')
            && $this->tablaExiste('asistente_acciones');
    }

    // ── Conversaciones ──────────────────────────────────────────────────────

    /** @param array{id_empresa:int,id_usuario:int,id_establecimiento:?int,tipo_reporte:string,fecha_inicio:string,fecha_fin:string,titulo:string} $d */
    public function crearConversacion(array $d): int
    {
        $st = $this->db->prepare(
            'INSERT INTO eeff_ajustes_conversaciones
                (id_empresa, id_usuario, id_establecimiento, tipo_reporte, fecha_inicio, fecha_fin, titulo, created_by, updated_by)
             VALUES (:e, :u, :est, :t, :fi, :ff, :ti, :u, :u) RETURNING id'
        );
        $st->execute([
            ':e' => $d['id_empresa'], ':u' => $d['id_usuario'], ':est' => $d['id_establecimiento'],
            ':t' => $d['tipo_reporte'], ':fi' => $d['fecha_inicio'], ':ff' => $d['fecha_fin'],
            ':ti' => $this->caparTexto('titulo', $d['titulo'], 'eeff_ajustes_conversaciones'),
        ]);
        return (int) $st->fetchColumn();
    }

    /** La conversación, solo si es de esa empresa y de ese usuario (cada uno ve las suyas). */
    public function getConversacion(int $id, int $idEmpresa, int $idUsuario): ?array
    {
        $st = $this->db->prepare(
            'SELECT * FROM eeff_ajustes_conversaciones c ' . $this->getBaseWhere($idEmpresa, 'c', $idUsuario, 'id_usuario') . ' AND c.id = :id'
        );
        $st->execute([':id_empresa' => $idEmpresa, ':id_usuario_filtro' => $idUsuario, ':id' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Las últimas conversaciones del usuario en la empresa. */
    public function listarConversaciones(int $idEmpresa, int $idUsuario, int $limite = 15): array
    {
        $st = $this->db->prepare(
            'SELECT c.id, c.titulo, c.tipo_reporte, c.fecha_inicio, c.fecha_fin, c.updated_at
               FROM eeff_ajustes_conversaciones c ' . $this->getBaseWhere($idEmpresa, 'c', $idUsuario, 'id_usuario') . '
              ORDER BY c.updated_at DESC, c.id DESC LIMIT ' . max(1, min(50, $limite))
        );
        $st->execute([':id_empresa' => $idEmpresa, ':id_usuario_filtro' => $idUsuario]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Marca la conversación como usada y guarda el contexto del reporte del último mensaje
     * (reporte, rango y establecimiento): así el siguiente mensaje sabe si el usuario lo cambió.
     *
     * @param array{id_establecimiento:?int, tipo_reporte:string, fecha_inicio:string, fecha_fin:string}|null $contexto
     */
    public function tocarConversacion(int $id, int $idUsuario, ?array $contexto = null): void
    {
        if ($contexto === null) {
            $this->db->prepare('UPDATE eeff_ajustes_conversaciones SET updated_at = CURRENT_TIMESTAMP, updated_by = :u WHERE id = :id')
                ->execute([':id' => $id, ':u' => $idUsuario]);
            return;
        }
        $this->db->prepare(
            'UPDATE eeff_ajustes_conversaciones
                SET id_establecimiento = :est, tipo_reporte = :t, fecha_inicio = :fi, fecha_fin = :ff,
                    updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id = :id'
        )->execute([':id' => $id, ':u' => $idUsuario, ':est' => $contexto['id_establecimiento'],
            ':t' => $contexto['tipo_reporte'], ':fi' => $contexto['fecha_inicio'], ':ff' => $contexto['fecha_fin']]);
    }

    /** Eliminación lógica (§5): la conversación deja de aparecer; sus mensajes quedan. */
    public function eliminarConversacion(int $id, int $idEmpresa, int $idUsuario): bool
    {
        $st = $this->db->prepare(
            'UPDATE eeff_ajustes_conversaciones
                SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :u, updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id = :id AND id_empresa = :e AND id_usuario = :u AND eliminado = false'
        );
        $st->execute([':id' => $id, ':e' => $idEmpresa, ':u' => $idUsuario]);
        return $st->rowCount() > 0;
    }

    // ── Mensajes ────────────────────────────────────────────────────────────

    public function agregarMensaje(int $idEmpresa, int $idConversacion, string $rol, string $texto, int $idUsuario,
        ?string $herramientas = null, ?int $idAccion = null): int
    {
        $st = $this->db->prepare(
            'INSERT INTO eeff_ajustes_mensajes (id_empresa, id_conversacion, rol, texto, herramientas, id_accion, created_by, updated_by)
             VALUES (:e, :c, :r, :t, :h, :a, :u, :u) RETURNING id'
        );
        $st->execute([':e' => $idEmpresa, ':c' => $idConversacion, ':r' => $rol, ':t' => $texto,
            ':h' => $herramientas, ':a' => $idAccion, ':u' => $idUsuario]);
        return (int) $st->fetchColumn();
    }

    /** Mensajes de la conversación, del más antiguo al más nuevo (los últimos $limite). */
    public function getMensajes(int $idConversacion, int $idEmpresa, int $limite = 40): array
    {
        $st = $this->db->prepare(
            'SELECT * FROM (
                SELECT m.id, m.rol, m.texto, m.herramientas, m.created_at
                  FROM eeff_ajustes_mensajes m
                 WHERE m.id_conversacion = :c AND m.id_empresa = :id_empresa AND m.eliminado = false
                 ORDER BY m.id DESC LIMIT ' . max(1, min(200, $limite)) . '
             ) x ORDER BY x.id ASC'
        );
        $st->execute([':c' => $idConversacion, ':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Prefijo de asistente_acciones.detalle que identifica los turnos de este asistente. */
    public const PREFIJO_ACCION = 'eeff:';

    /** Turnos con IA del usuario hoy en este asistente (freno anti-abuso). */
    public function turnosHoy(int $idEmpresa, int $idUsuario): int
    {
        $st = $this->db->prepare(
            "SELECT COUNT(*) FROM asistente_acciones
              WHERE id_empresa = :e AND id_usuario = :u AND detalle LIKE :p AND created_at >= CURRENT_DATE"
        );
        $st->execute([':e' => $idEmpresa, ':u' => $idUsuario, ':p' => self::PREFIJO_ACCION . '%']);
        return (int) $st->fetchColumn();
    }

    // ── Propuestas de asiento (fase 2) ──────────────────────────────────────

    /** ¿Ya se aplicó el SQL de la fase 2? */
    public function propuestasDisponibles(): bool
    {
        return $this->tablaExiste('eeff_ajustes_propuestas');
    }

    /**
     * Cuentas del plan de la empresa por código (las que pidió la IA), con lo que necesita el
     * validador: nivel (solo se usa el 5, de movimiento) y el mapeo Supercías del efectivo.
     *
     * @param string[] $codigos
     * @return array<string,array{id:int,codigo:string,nombre:string,nivel:int,supercias_esf:?string}> por código
     */
    public function cuentasPorCodigo(int $idEmpresa, array $codigos): array
    {
        $codigos = array_values(array_unique(array_filter(array_map('strval', $codigos))));
        if (!$codigos) {
            return [];
        }
        $ph = [];
        $params = [':id_empresa' => $idEmpresa];
        foreach ($codigos as $i => $c) {
            $ph[] = ":c{$i}";
            $params[":c{$i}"] = $c;
        }
        $st = $this->db->prepare(
            'SELECT id, codigo, nombre, nivel, supercias_esf
               FROM plan_cuentas
              WHERE id_empresa = :id_empresa AND eliminado = false AND codigo IN (' . implode(',', $ph) . ')'
        );
        $st->execute($params);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(string) $r['codigo']] = ['id' => (int) $r['id'], 'codigo' => (string) $r['codigo'], 'nombre' => (string) $r['nombre'],
                'nivel' => (int) $r['nivel'], 'supercias_esf' => $r['supercias_esf'] !== null ? (string) $r['supercias_esf'] : null];
        }
        return $out;
    }

    /** Ambiente SRI actual de la empresa ('1' pruebas, '2' producción): con él se graban sus asientos. */
    public function ambienteEmpresa(int $idEmpresa): string
    {
        $st = $this->db->prepare('SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :e');
        $st->execute([':e' => $idEmpresa]);
        return (string) $st->fetchColumn();
    }

    /** Códigos de las cuentas de efectivo (ESF Supercías 10101…, las mismas que usa el EFE). */
    public function codigosEfectivo(int $idEmpresa): array
    {
        $st = $this->db->prepare("SELECT codigo FROM plan_cuentas
                                   WHERE id_empresa = :e AND eliminado = false AND supercias_esf LIKE '10101%'");
        $st->execute([':e' => $idEmpresa]);
        return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    public function crearPropuesta(array $d): int
    {
        $st = $this->db->prepare(
            'INSERT INTO eeff_ajustes_propuestas
                (id_empresa, id_usuario, id_conversacion, id_accion, fecha, glosa, lineas, justificacion, soporte, cifra_objetivo,
                 total, riesgo, validacion, simulacion, created_by, updated_by)
             VALUES (:e, :u, :c, :a, :f, :g, CAST(:l AS JSONB), :j, :s, :co, :t, :r, CAST(:v AS JSONB), CAST(:si AS JSONB), :u, :u)
             RETURNING id'
        );
        $st->execute([
            ':e' => $d['id_empresa'], ':u' => $d['id_usuario'], ':c' => $d['id_conversacion'], ':a' => $d['id_accion'] ?: null,
            ':f' => $d['fecha'],
            ':g' => $this->caparTexto('glosa', $d['glosa'], 'eeff_ajustes_propuestas'),
            ':l' => json_encode($d['lineas'], JSON_UNESCAPED_UNICODE),
            ':j' => $d['justificacion'],
            ':s' => $d['soporte'] !== null ? $this->caparTexto('soporte', $d['soporte'], 'eeff_ajustes_propuestas') : null,
            ':co' => $d['cifra_objetivo'] !== null ? $this->caparTexto('cifra_objetivo', $d['cifra_objetivo'], 'eeff_ajustes_propuestas') : null,
            ':t' => $d['total'], ':r' => $d['riesgo'],
            ':v' => json_encode($d['validacion'], JSON_UNESCAPED_UNICODE),
            ':si' => json_encode($d['simulacion'], JSON_UNESCAPED_UNICODE),
        ]);
        return (int) $st->fetchColumn();
    }

    /**
     * Una propuesta de la empresa. $idUsuario la acota a las del usuario (registros propios,
     * §6); null = de toda la empresa. $bloquear la toma con FOR UPDATE (crear el asiento una vez).
     */
    public function getPropuesta(int $id, int $idEmpresa, ?int $idUsuario, bool $bloquear = false): ?array
    {
        $st = $this->db->prepare(
            'SELECT p.* FROM eeff_ajustes_propuestas p ' . $this->getBaseWhere($idEmpresa, 'p', $idUsuario, 'id_usuario')
            . ' AND p.id = :id' . ($bloquear ? ' FOR UPDATE' : '')
        );
        $params = [':id_empresa' => $idEmpresa, ':id' => $id];
        if ($idUsuario !== null) {
            $params[':id_usuario_filtro'] = $idUsuario;
        }
        $st->execute($params);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ? self::decodificarPropuesta($r) : null;
    }

    /** Propuestas de una conversación, en orden. */
    public function propuestasDeConversacion(int $idConversacion, int $idEmpresa): array
    {
        $st = $this->db->prepare(
            'SELECT p.*, a.numero_comprobante, a.estado AS estado_asiento
               FROM eeff_ajustes_propuestas p
               LEFT JOIN asientos_contables_cabecera a ON a.id = p.id_asiento_contable AND a.eliminado = false
              WHERE p.id_conversacion = :c AND p.id_empresa = :e AND p.eliminado = false
              ORDER BY p.id'
        );
        $st->execute([':c' => $idConversacion, ':e' => $idEmpresa]);
        return array_map([self::class, 'decodificarPropuesta'], $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Asocia las propuestas del turno a la respuesta de la IA que las presenta. */
    public function asignarMensajePropuestas(array $ids, int $idMensaje, int $idEmpresa): void
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return;
        }
        $st = $this->db->prepare('UPDATE eeff_ajustes_propuestas SET id_mensaje = :m
                                   WHERE id_empresa = :e AND id = ANY(CAST(:ids AS INTEGER[]))');
        $st->execute([':m' => $idMensaje, ':e' => $idEmpresa, ':ids' => '{' . implode(',', $ids) . '}']);
    }

    public function marcarPropuestaCreada(int $id, int $idAsiento, int $idUsuario, ?string $soporte, bool $aceptaEfecto): void
    {
        $this->db->prepare(
            "UPDATE eeff_ajustes_propuestas
                SET estado = 'creada', id_asiento_contable = :a, creada_por = :u, creada_at = CURRENT_TIMESTAMP,
                    soporte_confirmado = :s, acepta_efecto = :ac, updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id = :id AND estado = 'pendiente'"
        )->execute([':id' => $id, ':a' => $idAsiento, ':u' => $idUsuario,
            ':s' => $soporte !== null ? $this->caparTexto('soporte_confirmado', $soporte, 'eeff_ajustes_propuestas') : null,
            ':ac' => $aceptaEfecto ? 'true' : 'false']);
    }

    public function descartarPropuesta(int $id, int $idUsuario): bool
    {
        $st = $this->db->prepare(
            "UPDATE eeff_ajustes_propuestas SET estado = 'descartada', updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id = :id AND estado = 'pendiente'"
        );
        $st->execute([':id' => $id, ':u' => $idUsuario]);
        return $st->rowCount() > 0;
    }

    private static function decodificarPropuesta(array $r): array
    {
        foreach (['lineas', 'validacion', 'simulacion'] as $k) {
            $r[$k] = isset($r[$k]) && $r[$k] !== null ? (json_decode((string) $r[$k], true) ?: []) : [];
        }
        return $r;
    }

    // ── Consultas de las herramientas ───────────────────────────────────────

    /**
     * Declaraciones de IVA y de retenciones (F103) de PRODUCCIÓN que tocan el rango: qué meses
     * ya están declarados (§7 del diseño: sus cuentas de impuestos no se ajustan).
     */
    public function declaracionesPresentadas(int $idEmpresa, string $desde, string $hasta): array
    {
        $out = [];
        if ($this->tablaExiste('declaracion_iva_cabecera')) {
            $st = $this->db->prepare(
                "SELECT 'IVA' AS tipo, d.tipo_periodo, d.periodo_anio, d.periodo_valor, d.fecha_desde, d.fecha_hasta,
                        d.estado, d.iva_a_pagar AS valor, d.id_asiento
                   FROM declaracion_iva_cabecera d
                  WHERE d.id_empresa = :e AND d.eliminado = false AND d.tipo_ambiente = '2'
                    AND d.fecha_hasta >= :desde AND d.fecha_desde <= :hasta
                  ORDER BY d.fecha_desde"
            );
            $st->execute([':e' => $idEmpresa, ':desde' => $desde, ':hasta' => $hasta]);
            $out = array_merge($out, $st->fetchAll(PDO::FETCH_ASSOC));
        }
        if ($this->tablaExiste('declaracion_retenciones_cabecera')) {
            $st = $this->db->prepare(
                "SELECT 'Retenciones (F103)' AS tipo, 'mensual' AS tipo_periodo, d.periodo_anio, d.periodo_mes AS periodo_valor,
                        d.fecha_desde, d.fecha_hasta, d.estado, d.total_retenido AS valor, d.id_asiento
                   FROM declaracion_retenciones_cabecera d
                  WHERE d.id_empresa = :e AND d.eliminado = false AND d.tipo_ambiente = '2'
                    AND d.fecha_hasta >= :desde AND d.fecha_desde <= :hasta
                  ORDER BY d.fecha_desde"
            );
            $st->execute([':e' => $idEmpresa, ':desde' => $desde, ':hasta' => $hasta]);
            $out = array_merge($out, $st->fetchAll(PDO::FETCH_ASSOC));
        }
        return $out;
    }

    /**
     * Conciliaciones bancarias vigentes de las cuentas bancarias de la empresa cuyo fin cae en el
     * rango: saldo del sistema y saldo del estado de cuenta (saldo_banco) al cerrar cada una.
     */
    public function conciliacionesBancarias(int $idEmpresa, string $desde, string $hasta, int $limite = 24): array
    {
        if (!$this->tablaExiste('control_bancario_conciliaciones')) {
            return [];
        }
        $st = $this->db->prepare(
            'SELECT c.id_forma_pago, f.nombre AS cuenta_bancaria, c.fecha_inicio, c.fecha_fin,
                    c.saldo_inicial, c.saldo_final, c.saldo_banco
               FROM control_bancario_conciliaciones c
               JOIN empresa_formas_pago f ON f.id = c.id_forma_pago
              WHERE c.id_empresa = :e AND c.eliminado = false
                AND c.fecha_fin BETWEEN :desde AND :hasta
              ORDER BY f.nombre, c.fecha_fin DESC
              LIMIT ' . max(1, min(100, $limite))
        );
        $st->execute([':e' => $idEmpresa, ':desde' => $desde, ':hasta' => $hasta]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
