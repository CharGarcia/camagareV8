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

    /**
     * Cuentas de la empresa por id (las que no son de la empresa o están eliminadas no salen).
     * @param int[] $ids
     * @return array<int,array{id:int,codigo:string,nombre:string,nivel:int,supercias_esf:?string}>
     */
    public function cuentasPorId(int $idEmpresa, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($v) => $v > 0)));
        if (!$ids) {
            return [];
        }
        $ph = [];
        $params = [':id_empresa' => $idEmpresa];
        foreach ($ids as $i => $id) {
            $ph[] = ":i{$i}";
            $params[":i{$i}"] = $id;
        }
        $st = $this->db->prepare(
            'SELECT id, codigo, nombre, nivel, supercias_esf
               FROM plan_cuentas
              WHERE id_empresa = :id_empresa AND eliminado = false AND id IN (' . implode(',', $ph) . ')'
        );
        $st->execute($params);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id']] = ['id' => (int) $r['id'], 'codigo' => (string) $r['codigo'], 'nombre' => (string) $r['nombre'],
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
        $id = (int) $st->fetchColumn();
        if ($this->fase3Disponible()) {
            $this->db->prepare('UPDATE eeff_ajustes_propuestas SET normas = CAST(:n AS JSONB), cifra_cuenta = :cc, cifra_valor = :cv WHERE id = :id')
                ->execute([':n' => json_encode($d['normas'] ?? [], JSON_UNESCAPED_UNICODE), ':cc' => $d['cifra_cuenta'] ?? null,
                    ':cv' => $d['cifra_valor'] ?? null, ':id' => $id]);
        }
        return $id;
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
        foreach (['lineas', 'validacion', 'simulacion', 'normas'] as $k) {
            $r[$k] = isset($r[$k]) && $r[$k] !== null ? (json_decode((string) $r[$k], true) ?: []) : [];
        }
        return $r;
    }

    // ── Fase 3: riesgo completo, cuentas protegidas y topes ─────────────────

    /** ¿Están las tablas y columnas de la fase 3 (cuentas protegidas, topes, normas)? */
    public function fase3Disponible(): bool
    {
        static $cache = null;
        return $cache ??= $this->tablaExiste('eeff_cuentas_protegidas') && $this->tablaExiste('eeff_ajustes_config')
            && $this->columnaExiste('eeff_ajustes_propuestas', 'normas');
    }

    /**
     * Cuentas de impuestos de la empresa: las de la plantilla de asiento de las declaraciones, las
     * usadas por los asientos de declaraciones guardadas, y las del ESF Supercías de impuestos
     * corrientes (10105 activos por impuestos; 20107 obligaciones con la administración tributaria,
     * filtradas por nombre porque esa partida también agrupa IESS y beneficios de ley).
     * @return array<int,string> id_cuenta → por qué se considera de impuestos
     */
    public function cuentasImpuestos(int $idEmpresa): array
    {
        $out = [];
        $st = $this->db->prepare(
            "SELECT id FROM plan_cuentas
              WHERE id_empresa = :e AND eliminado = false AND nivel = '5'
                AND (supercias_esf LIKE '10105%'
                     OR (supercias_esf LIKE '20107%' AND nombre ~* '(iva|reten|impuesto|renta|sri|tribut)'))"
        );
        $st->execute([':e' => $idEmpresa]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $out[(int) $id] = 'cuenta de impuestos corrientes (mapeo Supercías)';
        }
        if ($this->tablaExiste('declaracion_asiento_plantilla')) {
            $st = $this->db->prepare('SELECT DISTINCT id_cuenta_contable, tipo_declaracion FROM declaracion_asiento_plantilla
                                       WHERE id_empresa = :e AND eliminado = false AND id_cuenta_contable IS NOT NULL');
            $st->execute([':e' => $idEmpresa]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $out[(int) $r['id_cuenta_contable']] = 'cuenta de la plantilla de asiento de la declaración de ' . $r['tipo_declaracion'];
            }
        }
        foreach (['declaracion_iva_cabecera' => 'IVA', 'declaracion_retenciones_cabecera' => 'retenciones'] as $tabla => $tipo) {
            if (!$this->tablaExiste($tabla)) {
                continue;
            }
            $st = $this->db->prepare(
                "SELECT DISTINCT d.id_cuenta_contable
                   FROM {$tabla} c
                   JOIN asientos_contables_detalle d ON d.id_asiento = c.id_asiento AND d.eliminado = false
                  WHERE c.id_empresa = :e AND c.eliminado = false AND c.estado <> 'anulado' AND c.id_asiento IS NOT NULL"
            );
            $st->execute([':e' => $idEmpresa]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
                $out[(int) $id] ??= "cuenta usada en el asiento de la declaración de {$tipo}";
            }
        }
        return $out;
    }

    /**
     * Declaraciones de PRODUCCIÓN no anuladas (IVA y F103) cuyo período incluye la fecha.
     * @return list<array{tipo:string,periodo:string}>
     */
    public function declaracionesDeLaFecha(int $idEmpresa, string $fecha): array
    {
        $out = [];
        foreach ([
            ['declaracion_iva_cabecera', 'IVA'],
            ['declaracion_retenciones_cabecera', 'Retenciones (F103)'],
        ] as [$tabla, $tipo]) {
            if (!$this->tablaExiste($tabla)) {
                continue;
            }
            $st = $this->db->prepare(
                "SELECT fecha_desde, fecha_hasta FROM {$tabla}
                  WHERE id_empresa = :e AND eliminado = false AND tipo_ambiente = '2' AND estado <> 'anulado'
                    AND fecha_desde <= :f AND fecha_hasta >= :f
                  ORDER BY fecha_desde LIMIT 1"
            );
            $st->execute([':e' => $idEmpresa, ':f' => $fecha]);
            if ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                $out[] = ['tipo' => $tipo, 'periodo' => date('d-m-Y', strtotime($r['fecha_desde'])) . ' al ' . date('d-m-Y', strtotime($r['fecha_hasta']))];
            }
        }
        if ($r = $this->rentaDeclarada($idEmpresa, (int) substr($fecha, 0, 4))) {
            $out[] = ['tipo' => 'Impuesto a la renta (' . $r['formulario'] . ')', 'periodo' => 'ejercicio ' . $r['anio'] . ', presentada el '
                . date('d-m-Y', strtotime($r['fecha_presentacion'])) . ($r['numero_formulario'] ? ', Nº ' . $r['numero_formulario'] : ''), 'renta' => true];
        }
        return $out;
    }

    /** Cuentas protegidas de la empresa: id_cuenta → {nivel, motivo}. */
    public function protegidas(int $idEmpresa): array
    {
        if (!$this->fase3Disponible()) {
            return [];
        }
        $st = $this->db->prepare('SELECT id_cuenta_contable, nivel, motivo FROM eeff_cuentas_protegidas p '
            . $this->getBaseWhere($idEmpresa, 'p'));
        $st->execute([':id_empresa' => $idEmpresa]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id_cuenta_contable']] = ['nivel' => $r['nivel'], 'motivo' => $r['motivo']];
        }
        return $out;
    }

    /** Lista para la ventana de configuración. */
    public function listarProtegidas(int $idEmpresa): array
    {
        $st = $this->db->prepare(
            'SELECT p.id, p.nivel, p.motivo, p.created_at, c.codigo, c.nombre, u.nombre AS creado_por
               FROM eeff_cuentas_protegidas p
               JOIN plan_cuentas c ON c.id = p.id_cuenta_contable
               LEFT JOIN usuarios u ON u.id = p.created_by '
            . $this->getBaseWhere($idEmpresa, 'p') . ' ORDER BY c.codigo'
        );
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getProtegida(int $id, int $idEmpresa): ?array
    {
        $st = $this->db->prepare('SELECT p.* FROM eeff_cuentas_protegidas p ' . $this->getBaseWhere($idEmpresa, 'p') . ' AND p.id = :id FOR UPDATE');
        $st->execute([':id_empresa' => $idEmpresa, ':id' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Alta o actualización (una fila viva por cuenta). Devuelve [id, antes]. */
    public function guardarProtegida(int $idEmpresa, int $idCuenta, string $nivel, string $motivo, int $idUsuario): array
    {
        $st = $this->db->prepare('SELECT * FROM eeff_cuentas_protegidas WHERE id_empresa = :e AND id_cuenta_contable = :c AND eliminado = false FOR UPDATE');
        $st->execute([':e' => $idEmpresa, ':c' => $idCuenta]);
        $antes = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        $motivo = (string) $this->caparTexto('motivo', $motivo, 'eeff_cuentas_protegidas');
        if ($antes) {
            $this->db->prepare('UPDATE eeff_cuentas_protegidas SET nivel = :n, motivo = :m, updated_at = NOW(), updated_by = :u WHERE id = :id')
                ->execute([':n' => $nivel, ':m' => $motivo, ':u' => $idUsuario, ':id' => $antes['id']]);
            return [(int) $antes['id'], $antes];
        }
        $st = $this->db->prepare('INSERT INTO eeff_cuentas_protegidas (id_empresa, id_cuenta_contable, nivel, motivo, created_by, updated_by)
                                  VALUES (:e, :c, :n, :m, :u, :u) RETURNING id');
        $st->execute([':e' => $idEmpresa, ':c' => $idCuenta, ':n' => $nivel, ':m' => $motivo, ':u' => $idUsuario]);
        return [(int) $st->fetchColumn(), null];
    }

    public function eliminarProtegida(int $id, int $idEmpresa, int $idUsuario): void
    {
        $this->db->prepare('UPDATE eeff_cuentas_protegidas SET eliminado = true, deleted_at = NOW(), deleted_by = :u
                             WHERE id = :id AND id_empresa = :e AND eliminado = false')
            ->execute([':u' => $idUsuario, ':id' => $id, ':e' => $idEmpresa]);
    }

    /** Topes de la empresa (null = valores por defecto). */
    public function config(int $idEmpresa): ?array
    {
        if (!$this->fase3Disponible()) {
            return null;
        }
        $st = $this->db->prepare('SELECT * FROM eeff_ajustes_config c ' . $this->getBaseWhere($idEmpresa, 'c'));
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Guarda los topes; devuelve los anteriores (para el log). */
    public function guardarConfig(int $idEmpresa, int $maxLineas, ?float $maxMonto, int $idUsuario): ?array
    {
        $st = $this->db->prepare('SELECT * FROM eeff_ajustes_config WHERE id_empresa = :e AND eliminado = false FOR UPDATE');
        $st->execute([':e' => $idEmpresa]);
        $antes = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($antes) {
            $this->db->prepare('UPDATE eeff_ajustes_config SET max_lineas = :l, max_monto = :m, updated_at = NOW(), updated_by = :u WHERE id = :id')
                ->execute([':l' => $maxLineas, ':m' => $maxMonto, ':u' => $idUsuario, ':id' => $antes['id']]);
        } else {
            $this->db->prepare('INSERT INTO eeff_ajustes_config (id_empresa, max_lineas, max_monto, created_by, updated_by) VALUES (:e, :l, :m, :u, :u)')
                ->execute([':e' => $idEmpresa, ':l' => $maxLineas, ':m' => $maxMonto, ':u' => $idUsuario]);
        }
        return $antes;
    }

    /** Cuentas de movimiento de la empresa (para elegir cuentas protegidas). */
    public function cuentasMovimiento(int $idEmpresa): array
    {
        $st = $this->db->prepare("SELECT id, codigo, nombre FROM plan_cuentas
                                   WHERE id_empresa = :e AND eliminado = false AND nivel = '5' ORDER BY codigo LIMIT 3000");
        $st->execute([':e' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Cuenta bancaria (forma de pago) ligada a una cuenta contable, si la hay. */
    public function formaPagoDeCuenta(int $idEmpresa, int $idCuenta): ?array
    {
        $st = $this->db->prepare('SELECT id, nombre FROM empresa_formas_pago
                                   WHERE id_empresa = :e AND eliminado = false AND id_cuenta_contable = :c ORDER BY id LIMIT 1');
        $st->execute([':e' => $idEmpresa, ':c' => $idCuenta]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Última conciliación bancaria de la cuenta con fin hasta la fecha. */
    public function conciliacionAl(int $idEmpresa, int $idFormaPago, string $hasta): ?array
    {
        if (!$this->tablaExiste('control_bancario_conciliaciones')) {
            return null;
        }
        $st = $this->db->prepare('SELECT fecha_inicio, fecha_fin, saldo_final, saldo_banco FROM control_bancario_conciliaciones
                                   WHERE id_empresa = :e AND eliminado = false AND id_forma_pago = :f AND fecha_fin <= :h
                                   ORDER BY fecha_fin DESC, id DESC LIMIT 1');
        $st->execute([':e' => $idEmpresa, ':f' => $idFormaPago, ':h' => $hasta]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Marco contable de la empresa (Datos societarios): NIIF_PYMES | NIIF_COMPLETAS | null. */
    public function marcoContable(int $idEmpresa): ?string
    {
        if (!$this->tablaExiste('empresa_datos_societarios')) {
            return null;
        }
        $st = $this->db->prepare('SELECT marco_contable FROM empresa_datos_societarios WHERE id_empresa = :e AND eliminado = false ORDER BY id DESC LIMIT 1');
        $st->execute([':e' => $idEmpresa]);
        $m = $st->fetchColumn();
        return $m ? (string) $m : null;
    }

    // ── Fase 5: renta declarada, no deducibles y configuración global ──────

    public function fase5Disponible(): bool
    {
        static $cache = null;
        return $cache ??= $this->tablaExiste('declaracion_renta_presentada') && $this->tablaExiste('eeff_cuentas_no_deducibles')
            && $this->tablaExiste('eeff_asistente_config_global');
    }

    /** Renta presentada del ejercicio (o null). */
    public function rentaDeclarada(int $idEmpresa, int $anio): ?array
    {
        if (!$this->fase5Disponible()) {
            return null;
        }
        $st = $this->db->prepare('SELECT r.* FROM declaracion_renta_presentada r ' . $this->getBaseWhere($idEmpresa, 'r') . ' AND r.anio = :a');
        $st->execute([':id_empresa' => $idEmpresa, ':a' => $anio]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function listarRenta(int $idEmpresa): array
    {
        $st = $this->db->prepare('SELECT r.id, r.anio, r.formulario, r.fecha_presentacion, r.numero_formulario, r.sustitutiva, r.observaciones,
                                         u.nombre AS creado_por
                                    FROM declaracion_renta_presentada r LEFT JOIN usuarios u ON u.id = r.created_by '
            . $this->getBaseWhere($idEmpresa, 'r') . ' ORDER BY r.anio DESC');
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getRenta(int $id, int $idEmpresa): ?array
    {
        $st = $this->db->prepare('SELECT r.* FROM declaracion_renta_presentada r ' . $this->getBaseWhere($idEmpresa, 'r') . ' AND r.id = :id FOR UPDATE');
        $st->execute([':id_empresa' => $idEmpresa, ':id' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Alta o actualización por ejercicio (una fila viva por año). Devuelve [id, antes]. */
    public function guardarRenta(int $idEmpresa, array $d, int $idUsuario): array
    {
        $st = $this->db->prepare('SELECT * FROM declaracion_renta_presentada WHERE id_empresa = :e AND anio = :a AND eliminado = false FOR UPDATE');
        $st->execute([':e' => $idEmpresa, ':a' => $d['anio']]);
        $antes = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        $v = [':f' => $d['formulario'], ':fp' => $d['fecha_presentacion'], ':n' => $d['numero_formulario'],
            ':s' => $d['sustitutiva'] ? 'true' : 'false', ':o' => $d['observaciones'], ':u' => $idUsuario];
        if ($antes) {
            $this->db->prepare('UPDATE declaracion_renta_presentada SET formulario = :f, fecha_presentacion = :fp, numero_formulario = :n,
                                  sustitutiva = :s, observaciones = :o, updated_at = NOW(), updated_by = :u WHERE id = :id')
                ->execute($v + [':id' => $antes['id']]);
            return [(int) $antes['id'], $antes];
        }
        $st = $this->db->prepare('INSERT INTO declaracion_renta_presentada (id_empresa, anio, formulario, fecha_presentacion, numero_formulario,
                                         sustitutiva, observaciones, created_by, updated_by)
                                  VALUES (:e, :a, :f, :fp, :n, :s, :o, :u, :u) RETURNING id');
        $st->execute($v + [':e' => $idEmpresa, ':a' => $d['anio']]);
        return [(int) $st->fetchColumn(), null];
    }

    public function eliminarRenta(int $id, int $idEmpresa, int $idUsuario): void
    {
        $this->db->prepare('UPDATE declaracion_renta_presentada SET eliminado = true, deleted_at = NOW(), deleted_by = :u
                             WHERE id = :id AND id_empresa = :e AND eliminado = false')
            ->execute([':u' => $idUsuario, ':id' => $id, ':e' => $idEmpresa]);
    }

    /**
     * Cuentas de gasto no deducibles: las marcadas por la empresa y las de costos/gastos (clases
     * 5 y 6) que lo dicen en el nombre. @return array<int,string> id_cuenta → por qué
     */
    public function noDeducibles(int $idEmpresa): array
    {
        $out = [];
        $st = $this->db->prepare("SELECT id FROM plan_cuentas WHERE id_empresa = :e AND eliminado = false AND nivel = '5'
                                     AND (codigo LIKE '5%' OR codigo LIKE '6%') AND nombre ~* 'no[[:space:]]+deducible'");
        $st->execute([':e' => $idEmpresa]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $out[(int) $id] = 'el nombre de la cuenta dice «no deducible»';
        }
        if ($this->fase5Disponible()) {
            $st = $this->db->prepare('SELECT id_cuenta_contable, motivo FROM eeff_cuentas_no_deducibles n ' . $this->getBaseWhere($idEmpresa, 'n'));
            $st->execute([':id_empresa' => $idEmpresa]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $out[(int) $r['id_cuenta_contable']] = 'marcada como no deducible por la empresa' . ($r['motivo'] ? ': ' . $r['motivo'] : '');
            }
        }
        return $out;
    }

    public function listarNoDeducibles(int $idEmpresa): array
    {
        $st = $this->db->prepare('SELECT n.id, n.motivo, c.codigo, c.nombre, u.nombre AS creado_por
                                    FROM eeff_cuentas_no_deducibles n
                                    JOIN plan_cuentas c ON c.id = n.id_cuenta_contable
                                    LEFT JOIN usuarios u ON u.id = n.created_by '
            . $this->getBaseWhere($idEmpresa, 'n') . ' ORDER BY c.codigo');
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getNoDeducible(int $id, int $idEmpresa): ?array
    {
        $st = $this->db->prepare('SELECT n.* FROM eeff_cuentas_no_deducibles n ' . $this->getBaseWhere($idEmpresa, 'n') . ' AND n.id = :id FOR UPDATE');
        $st->execute([':id_empresa' => $idEmpresa, ':id' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Alta o actualización (una fila viva por cuenta). Devuelve [id, antes]. */
    public function guardarNoDeducible(int $idEmpresa, int $idCuenta, string $motivo, int $idUsuario): array
    {
        $st = $this->db->prepare('SELECT * FROM eeff_cuentas_no_deducibles WHERE id_empresa = :e AND id_cuenta_contable = :c AND eliminado = false FOR UPDATE');
        $st->execute([':e' => $idEmpresa, ':c' => $idCuenta]);
        $antes = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        $motivo = (string) $this->caparTexto('motivo', $motivo, 'eeff_cuentas_no_deducibles');
        if ($antes) {
            $this->db->prepare('UPDATE eeff_cuentas_no_deducibles SET motivo = :m, updated_at = NOW(), updated_by = :u WHERE id = :id')
                ->execute([':m' => $motivo, ':u' => $idUsuario, ':id' => $antes['id']]);
            return [(int) $antes['id'], $antes];
        }
        $st = $this->db->prepare('INSERT INTO eeff_cuentas_no_deducibles (id_empresa, id_cuenta_contable, motivo, created_by, updated_by)
                                  VALUES (:e, :c, :m, :u, :u) RETURNING id');
        $st->execute([':e' => $idEmpresa, ':c' => $idCuenta, ':m' => $motivo, ':u' => $idUsuario]);
        return [(int) $st->fetchColumn(), null];
    }

    public function eliminarNoDeducible(int $id, int $idEmpresa, int $idUsuario): void
    {
        $this->db->prepare('UPDATE eeff_cuentas_no_deducibles SET eliminado = true, deleted_at = NOW(), deleted_by = :u
                             WHERE id = :id AND id_empresa = :e AND eliminado = false')
            ->execute([':u' => $idUsuario, ':id' => $id, ':e' => $idEmpresa]);
    }

    /** Configuración GLOBAL (una fila, sin id_empresa). Sin la tabla, los valores de siempre. */
    public function configGlobal(): array
    {
        $def = ['activo' => true, 'mensaje_inactivo' => null, 'modelo' => null, 'creditos_consulta' => 1, 'creditos_propuesta' => 2,
            'max_turnos_dia' => 60, 'max_vueltas' => 8, 'tope_usd_mes' => null, 'updated_at' => null, 'updated_by' => null];
        if (!$this->fase5Disponible()) {
            return $def;
        }
        $r = $this->db->query('SELECT * FROM eeff_asistente_config_global WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        if (!$r) {
            return $def;
        }
        $r['activo'] = in_array($r['activo'], [true, 't', 1, '1'], true);
        foreach (['creditos_consulta', 'creditos_propuesta', 'max_turnos_dia', 'max_vueltas'] as $k) {
            $r[$k] = (int) $r[$k];
        }
        return $r + $def;
    }

    /** Guarda la configuración global; devuelve la anterior (para el log). */
    public function guardarConfigGlobal(array $d, int $idUsuario): array
    {
        $antes = $this->db->query('SELECT * FROM eeff_asistente_config_global WHERE id = 1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC) ?: [];
        $this->db->prepare(
            'INSERT INTO eeff_asistente_config_global (id, activo, mensaje_inactivo, modelo, creditos_consulta, creditos_propuesta,
                    max_turnos_dia, max_vueltas, created_by, updated_by)
             VALUES (1, :a, :mi, :m, :cc, :cp, :t, :v, :u, :u)
             ON CONFLICT (id) DO UPDATE SET activo = EXCLUDED.activo, mensaje_inactivo = EXCLUDED.mensaje_inactivo, modelo = EXCLUDED.modelo,
                    creditos_consulta = EXCLUDED.creditos_consulta, creditos_propuesta = EXCLUDED.creditos_propuesta,
                    max_turnos_dia = EXCLUDED.max_turnos_dia, max_vueltas = EXCLUDED.max_vueltas, updated_at = NOW(), updated_by = EXCLUDED.updated_by'
        )->execute([':a' => $d['activo'] ? 'true' : 'false', ':mi' => $d['mensaje_inactivo'], ':m' => $d['modelo'],
            ':cc' => $d['creditos_consulta'], ':cp' => $d['creditos_propuesta'], ':t' => $d['max_turnos_dia'], ':v' => $d['max_vueltas'], ':u' => $idUsuario]);
        if ($this->columnaExiste('eeff_asistente_config_global', 'tope_usd_mes')) {
            $this->db->prepare('UPDATE eeff_asistente_config_global SET tope_usd_mes = :t WHERE id = 1')->execute([':t' => $d['tope_usd_mes'] ?? null]);
        }
        return $antes;
    }

    /** Consumo de todas las empresas en los últimos $dias días: totales y las 15 que más usan. */
    public function consumoGlobal(int $dias): array
    {
        $desde = date('Y-m-d', strtotime('-' . max(1, $dias) . ' days'));
        $where = "a.detalle LIKE :pref AND a.created_at >= :d";
        $p = [':pref' => self::PREFIJO_ACCION . '%', ':d' => $desde];
        $st = $this->db->prepare("SELECT COUNT(*) AS consultas, COALESCE(SUM(a.creditos), 0) AS creditos, COALESCE(SUM(a.costo_usd), 0) AS costo_usd,
                                         COUNT(DISTINCT a.id_empresa) AS empresas, COUNT(*) FILTER (WHERE a.resultado = 'error') AS errores
                                    FROM asistente_acciones a WHERE {$where}");
        $st->execute($p);
        $tot = $st->fetch(PDO::FETCH_ASSOC);
        $st = $this->db->prepare("SELECT a.id_empresa, e.nombre_comercial, e.ruc, e.establecimiento, COUNT(*) AS consultas,
                                         COALESCE(SUM(a.creditos), 0) AS creditos, COALESCE(SUM(a.costo_usd), 0) AS costo_usd
                                    FROM asistente_acciones a LEFT JOIN empresas e ON e.id = a.id_empresa
                                   WHERE {$where}
                                   GROUP BY a.id_empresa, e.nombre_comercial, e.ruc, e.establecimiento
                                   ORDER BY costo_usd DESC, consultas DESC LIMIT 15");
        $st->execute($p);
        $prop = 0;
        if ($this->tablaExiste('eeff_ajustes_propuestas')) {
            $s2 = $this->db->prepare("SELECT COUNT(*) FILTER (WHERE true) AS total, COUNT(*) FILTER (WHERE estado = 'creada') AS creadas
                                        FROM eeff_ajustes_propuestas WHERE created_at >= :d");
            $s2->execute([':d' => $desde]);
            $prop = $s2->fetch(PDO::FETCH_ASSOC);
        }
        return ['desde' => $desde, 'totales' => $tot, 'empresas' => $st->fetchAll(PDO::FETCH_ASSOC), 'propuestas' => $prop];
    }

    // ── Fase 4: controles por estado ────────────────────────────────────────

    /** Mapeo Supercías de las cuentas de movimiento, por código: {nombre, esf, eri}. */
    public function mapeoSupercias(int $idEmpresa): array
    {
        $st = $this->db->prepare("SELECT codigo, nombre, supercias_esf, supercias_eri FROM plan_cuentas
                                   WHERE id_empresa = :e AND eliminado = false AND nivel = '5'");
        $st->execute([':e' => $idEmpresa]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(string) $r['codigo']] = ['nombre' => (string) $r['nombre'],
                'esf' => trim((string) ($r['supercias_esf'] ?? '')), 'eri' => trim((string) ($r['supercias_eri'] ?? ''))];
        }
        return $out;
    }

    /** Tipo de compañía (Datos societarios): SA | CIA_LTDA | SAS | OTRA | null. */
    public function tipoCompania(int $idEmpresa): ?string
    {
        if (!$this->tablaExiste('empresa_datos_societarios')) {
            return null;
        }
        $st = $this->db->prepare('SELECT tipo_compania FROM empresa_datos_societarios WHERE id_empresa = :e AND eliminado = false ORDER BY id DESC LIMIT 1');
        $st->execute([':e' => $idEmpresa]);
        $t = $st->fetchColumn();
        return $t ? (string) $t : null;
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
        if ($this->fase5Disponible()) {
            $st = $this->db->prepare("SELECT 'Impuesto a la renta (' || r.formulario || ')' AS tipo, 'anual' AS tipo_periodo, r.anio AS periodo_anio, NULL AS periodo_valor,
                        make_date(r.anio, 1, 1) AS fecha_desde, make_date(r.anio, 12, 31) AS fecha_hasta,
                        CASE WHEN r.sustitutiva THEN 'presentada (sustitutiva)' ELSE 'presentada' END AS estado, NULL AS valor, NULL AS id_asiento,
                        r.fecha_presentacion, r.numero_formulario
                   FROM declaracion_renta_presentada r
                  WHERE r.id_empresa = :e AND r.eliminado = false AND r.anio BETWEEN :ad AND :ah ORDER BY r.anio");
            $st->execute([':e' => $idEmpresa, ':ad' => (int) substr($desde, 0, 4), ':ah' => (int) substr($hasta, 0, 4)]);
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
