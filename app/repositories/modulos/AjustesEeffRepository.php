<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

/**
 * Asistente de ajustes con IA en Estados Financieros (docs/diseno/asistente-ajustes-eeff.md).
 * Fase 1: conversaciones y mensajes del panel, y las consultas de solo lectura que las
 * herramientas no encuentran en otro repositorio (declaraciones presentadas, conciliaciones).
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

    public function tocarConversacion(int $id, int $idUsuario): void
    {
        $this->db->prepare('UPDATE eeff_ajustes_conversaciones SET updated_at = CURRENT_TIMESTAMP, updated_by = :u WHERE id = :id')
            ->execute([':id' => $id, ':u' => $idUsuario]);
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
