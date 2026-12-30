<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\FiltrosBusqueda;
use App\Helpers\OrdenListado;
use App\repositories\BaseRepository;
use PDO;

/**
 * Seguimiento a clientes (postventa). Dos modos según la empresa que lo usa:
 *  - SISTEMA (vende el sistema): sus clientes son las empresas de CaMaGaRe; `id_empresa` es la ATENDIDA.
 *  - EMPRESA (las demás): sus clientes son los de su módulo Clientes (`id_cliente`); `id_empresa` es ella misma.
 *
 * CLAUDE.md §4: el aislamiento lo da `id_empresa_gestora` (quien hace el seguimiento), no `id_empresa`.
 * Toda consulta filtra por gestora(), que exige haber llamado antes a usarEmpresa(). El alcance propio va en $idAsesor.
 *
 * La clave del cliente (columna `ruc`) es el RUC en modo SISTEMA y «C» + id_cliente en modo EMPRESA.
 */
class SeguimientoClientesRepository extends BaseRepository
{
    public const MAPA_ORDEN = [
        'fecha' => 's.fecha_programada', 'empresa' => self::CLIENTE, 'contacto' => 's.contacto_nombre',
        'telefono' => 's.contacto_telefono', 'etapa' => 's.etapa', 'estado' => 's.estado', 'intentos' => 's.intentos',
        'uso' => 'ultimo_uso', 'calificacion' => 's.calificacion', 'asesor' => 'a.nombre', 'completado' => 's.completado_at',
    ];
    public const MAPA_ORDEN_PENDIENTES = [
        'fecha' => 'p.created_at', 'empresa' => self::CLIENTE, 'tipo' => 'p.tipo', 'modulo' => 'p.modulo', 'motivo' => 'p.motivo',
        'detalle' => 'p.detalle', 'grave' => 'p.grave', 'estado' => 'p.estado', 'responsable' => 'r.nombre',
        'limite' => 'p.fecha_limite', 'avisado' => 'p.avisado_at',
    ];
    public const MAPA_ORDEN_REFERIDOS = [
        'fecha' => 'f.created_at', 'refiere' => 'f.refiere_nombre', 'empresa' => self::CLIENTE, 'nombre' => 'f.nombre',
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

    /** Nombre del cliente de un seguimiento: el de Clientes o el de la empresa atendida. */
    private const CLIENTE = "COALESCE(c.nombre, " . self::EMPRESA . ")";
    private const DE_SEGUIMIENTO = 'JOIN empresas e ON e.id = s.id_empresa LEFT JOIN clientes c ON c.id = s.id_cliente';
    /** Compras que cuentan: facturas autorizadas en producción. */
    private const VENTA_OK = "v.eliminado = false AND v.estado = 'autorizado' AND v.tipo_ambiente = '2'";
    /** Clientes a los que se les puede hacer seguimiento: activos, sin Consumidor final ni la propia empresa. */
    private const CLIENTE_OK = "c.eliminado = false AND c.status = 1 AND c.tipo_id <> '07' AND c.identificacion <> '9999999999999'
                                AND NOT EXISTS (SELECT 1 FROM empresas ep WHERE ep.id = c.id_empresa AND ep.ruc = c.identificacion)";

    private int $gestora = 0;
    private bool $sistema = false;
    private string $rucGestora = '';
    private string $nombreGestora = '';
    /** ¿Es la primera vendedora? Le tocan las empresas que no tienen asignado quién les vende. */
    private bool $principal = false;

    public function __construct()
    {
        parent::__construct('seguimientos');
    }

    /** Fija la empresa que hace el seguimiento y el modo. Obligatorio antes de cualquier consulta. */
    public function usarEmpresa(int $idEmpresa): void
    {
        $this->gestora = 0;
        $e = $this->fila(
            "SELECT e.id, " . self::RUC_E . " AS ruc, " . self::EMPRESA . " AS nombre,
                    (" . self::RUC_E . " <> '' AND " . self::RUC_E . " IN (" . self::RUC_VENDEDORAS . ")) AS vende
               FROM empresas e WHERE e.id = :id AND e.eliminado = false", [':id' => $idEmpresa])
            ?? throw new \InvalidArgumentException('Elija la empresa con la que va a trabajar.');
        $this->sistema = (bool) $e['vende'];
        $this->rucGestora = (string) $e['ruc'];
        $this->nombreGestora = (string) $e['nombre'];
        $this->principal = false;
        $id = (int) $e['id'];
        if ($this->sistema) {
            // Todos los establecimientos de quien vende el sistema trabajan sobre la misma lista.
            $id = (int) ($this->fila("SELECT sc.id_empresa_gestora AS id FROM seguimiento_config sc JOIN empresas e ON e.id = sc.id_empresa_gestora
                  WHERE " . self::RUC_E . " = :r ORDER BY sc.id LIMIT 1", [':r' => $this->rucGestora])['id']
                ?? $this->fila("SELECT MIN(e.id) AS id FROM empresas e WHERE e.eliminado = false AND " . self::RUC_E . " = :r
                      AND EXISTS (SELECT 1 FROM empresas x WHERE x.id_empresa_suscripciones = e.id AND x.eliminado = false)", [':r' => $this->rucGestora])['id']);
            $this->principal = (int) ($this->fila('SELECT id_empresa_gestora AS id FROM seguimiento_config ORDER BY id LIMIT 1')['id'] ?? $id) === $id;
        }
        $this->gestora = $id;
    }

    public function gestora(): int
    {
        return $this->gestora > 0 ? $this->gestora : throw new \LogicException('Falta usarEmpresa(): no se sabe qué empresa hace el seguimiento.');
    }

    public function esSistema(): bool
    {
        $this->gestora();
        return $this->sistema;
    }

    public function nombreGestora(): string
    {
        $this->gestora();
        return $this->nombreGestora;
    }

    /** Id de clientes a partir de la clave del cliente («C15»), o 0. */
    public static function idCliente(string $clave): int
    {
        return preg_match('/^C(\d{1,9})$/', $clave, $m) ? (int) $m[1] : 0;
    }

    /** Condición sobre `empresas e`: es cliente de esta vendedora del sistema. */
    private function carteraSistema(): string
    {
        $r = preg_replace('/\D/', '', $this->rucGestora);
        return "COALESCE((SELECT regexp_replace(COALESCE(cv.ruc, ''), '[^0-9]', '', 'g') FROM empresas cv
                           WHERE cv.id = e.id_empresa_suscripciones AND cv.eliminado = false), '" . ($this->principal ? $r : '') . "') = '{$r}'";
    }

    /** Condición sobre `clientes c`: lo que ve quien no tiene acceso total (§6), como en los reportes comerciales. */
    private static function alcanceClientes(array $alcance): string
    {
        $vend = array_map('intval', $alcance['id_vendedor_filtro'] ?? []);
        if ($vend !== []) {
            return ' AND c.id_vendedor IN (' . implode(',', $vend) . ')';
        }
        return ($alcance['id_usuario_filtro'] ?? null) !== null ? ' AND c.created_by = ' . (int) $alcance['id_usuario_filtro'] : '';
    }

    public function disponible(): bool
    {
        return $this->tablaExiste('seguimientos') && $this->columnaExiste('seguimientos', 'id_empresa_gestora');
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

    /** INSERT con las columnas del arreglo (claves fijadas en el Service, nunca del usuario). La empresa que hace el seguimiento se pone sola. */
    public function insertar(string $tabla, array $d): int
    {
        if (in_array($tabla, ['seguimientos', 'seguimiento_config', 'seguimiento_preguntas', 'seguimiento_no_contactar', 'seguimiento_clientes_excluidos'], true)) {
            $d['id_empresa_gestora'] = $this->gestora();
        }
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
        return $this->buscarConfig() ?? throw new \RuntimeException('Falta la configuración del seguimiento (seguimiento_config).');
    }

    public function buscarConfig(): ?array
    {
        return $this->fila('SELECT * FROM seguimiento_config WHERE id_empresa_gestora = ' . $this->gestora());
    }

    /** Configuración y preguntas de la primera vendedora del sistema: base para otra que empiece. */
    public function getConfigPrincipal(): ?array
    {
        return $this->fila('SELECT * FROM seguimiento_config ORDER BY id LIMIT 1');
    }

    public function getPreguntasDe(int $idGestora): array
    {
        return $this->filas('SELECT * FROM seguimiento_preguntas WHERE eliminado = false AND id_empresa_gestora = :g ORDER BY orden, id', [':g' => $idGestora]);
    }

    public function getPreguntas(?string $etapa = null): array
    {
        if ($etapa === null) {
            return $this->getPreguntasDe($this->gestora());
        }
        return $this->filas(
            "SELECT * FROM seguimiento_preguntas
              WHERE id_empresa_gestora = " . $this->gestora() . " AND eliminado = false AND estado = 'activo' AND :e = ANY(string_to_array(etapas, ','))
              ORDER BY orden, id",
            [':e' => $etapa]
        );
    }

    public function getPregunta(int $id): ?array
    {
        return $this->fila('SELECT * FROM seguimiento_preguntas WHERE id = :id AND eliminado = false AND id_empresa_gestora = ' . $this->gestora(), [':id' => $id]);
    }

    // ─── Generación automática ──────────────────────────────────────────────────

    public function lock(string $clave): void
    {
        $this->ejecutar("SELECT pg_advisory_xact_lock(hashtext('seguimiento:' || :c))", [':c' => $this->gestora() . ':' . $clave]);
    }

    /**
     * Clientes (un RUC = un cliente) activos y sin seguimiento abierto, con lo que hace falta
     * para decidir si toca llamarlos. Excluye la demo y a quien vende el sistema.
     */
    public function getClientesParaGenerar(): array
    {
        $g = $this->gestora();
        if (!$this->sistema) {
            return $this->getCompradoresParaGenerar();
        }
        return $this->filas(
            "WITH cli AS (
                SELECT " . self::RUC_E . " AS ruc, e.id,
                       LEAST(COALESCE(e.created_at, e.fecha_agregado), COALESCE(e.fecha_agregado, e.created_at)) AS alta
                  FROM empresas e
                 WHERE e.eliminado = false AND e.estado = '1' AND COALESCE(e.es_demo, false) = false AND " . $this->carteraSistema() . "
             ), uso AS (
                SELECT id_empresa, MAX(f) AS f FROM (
                    SELECT id_empresa, MAX(ultima_actividad) AS f FROM metricas_actividad_usuario GROUP BY id_empresa
                    UNION ALL
                    SELECT id_empresa, MAX(ultimo_uso) FROM usuarios_submodulos_uso GROUP BY id_empresa
                ) q GROUP BY id_empresa
             )
             SELECT c.ruc, CURRENT_DATE - MIN(c.alta)::date AS dias_alta,
                    CURRENT_DATE - MAX(uso.f)::date AS dias_sin_uso,
                    MAX(u.dias) AS dias_ultimo, MAX(u.estado) AS ultimo_estado, MAX(u.etapa) AS ultima_etapa,
                    EXISTS (SELECT 1 FROM seguimientos s WHERE s.id_empresa_gestora = {$g} AND s.ruc = c.ruc AND s.etapa = 'bienvenida') AS tuvo_bienvenida,
                    EXISTS (SELECT 1 FROM seguimientos s WHERE s.id_empresa_gestora = {$g} AND s.ruc = c.ruc AND s.etapa = 'mes') AS tuvo_mes
               FROM cli c
               LEFT JOIN uso ON uso.id_empresa = c.id
               LEFT JOIN LATERAL (
                    SELECT CURRENT_DATE - COALESCE(s.completado_at, s.updated_at, s.created_at)::date AS dias, s.estado, s.etapa
                      FROM seguimientos s
                     WHERE s.id_empresa_gestora = {$g} AND s.ruc = c.ruc AND s.estado NOT IN ('pendiente', 'enviado')
                     ORDER BY COALESCE(s.completado_at, s.updated_at, s.created_at) DESC LIMIT 1
               ) u ON true
              WHERE c.ruc <> '' AND c.alta IS NOT NULL
                AND c.ruc NOT IN (" . self::RUC_VENDEDORAS . ")
                AND NOT EXISTS (SELECT 1 FROM seguimiento_clientes_excluidos x WHERE x.id_empresa_gestora = {$g} AND x.ruc = c.ruc AND x.eliminado = false)
                AND NOT EXISTS (SELECT 1 FROM seguimientos s WHERE s.id_empresa_gestora = {$g} AND s.ruc = c.ruc AND s.eliminado = false AND s.estado IN ('pendiente', 'enviado'))
              GROUP BY c.ruc
              ORDER BY MIN(c.alta)"
        );
    }

    /**
     * Modo EMPRESA: clientes que ya compraron, con teléfono o correo y sin seguimiento abierto.
     * dias_alta = desde la primera factura; dias_sin_uso = desde la última. Primero quien compró más recientemente.
     */
    private function getCompradoresParaGenerar(): array
    {
        $g = $this->gestora();
        return $this->filas(
            "WITH compras AS (
                SELECT v.id_cliente, MIN(v.fecha_emision) AS primera, MAX(v.fecha_emision) AS ultima
                  FROM ventas_cabecera v WHERE v.id_empresa = {$g} AND " . self::VENTA_OK . " GROUP BY v.id_cliente
             )
             SELECT 'C' || c.id AS ruc, CURRENT_DATE - k.primera AS dias_alta, CURRENT_DATE - k.ultima AS dias_sin_uso,
                    u.dias AS dias_ultimo, u.estado AS ultimo_estado, u.etapa AS ultima_etapa, false AS tuvo_mes,
                    EXISTS (SELECT 1 FROM seguimientos s WHERE s.id_empresa_gestora = {$g} AND s.ruc = 'C' || c.id AND s.etapa = 'bienvenida') AS tuvo_bienvenida
               FROM compras k
               JOIN clientes c ON c.id = k.id_cliente AND c.id_empresa = {$g} AND " . self::CLIENTE_OK . "
               LEFT JOIN LATERAL (
                    SELECT CURRENT_DATE - COALESCE(s.completado_at, s.updated_at, s.created_at)::date AS dias, s.estado, s.etapa
                      FROM seguimientos s
                     WHERE s.id_empresa_gestora = {$g} AND s.ruc = 'C' || c.id AND s.estado NOT IN ('pendiente', 'enviado')
                     ORDER BY COALESCE(s.completado_at, s.updated_at, s.created_at) DESC LIMIT 1
               ) u ON true
              WHERE (COALESCE(c.telefono, '') ~ '[0-9]{6}' OR COALESCE(c.email, '') LIKE '%@%')
                AND NOT EXISTS (SELECT 1 FROM seguimiento_clientes_excluidos x WHERE x.id_empresa_gestora = {$g} AND x.ruc = 'C' || c.id AND x.eliminado = false)
                AND NOT EXISTS (SELECT 1 FROM seguimientos s WHERE s.id_empresa_gestora = {$g} AND s.ruc = 'C' || c.id AND s.eliminado = false AND s.estado IN ('pendiente', 'enviado'))
              ORDER BY k.ultima DESC, c.id"
        );
    }

    /**
     * El propio cliente como contacto (id 0): su ficha de Clientes o, si vende el sistema, los datos de la empresa atendida.
     * Se respetan el teléfono y el correo que el asesor corrigió en un seguimiento anterior.
     */
    public function getContactoCliente(string $clave, array $alcance = []): array
    {
        $g = $this->gestora();
        $ant = "LEFT JOIN LATERAL (SELECT s.contacto_telefono, s.contacto_correo FROM seguimientos s
                       WHERE s.id_empresa_gestora = {$g} AND s.ruc = :k AND s.id_usuario_contacto IS NULL AND s.eliminado = false ORDER BY s.id DESC LIMIT 1) ant ON true
                WHERE NOT EXISTS (SELECT 1 FROM seguimiento_clientes_excluidos x WHERE x.id_empresa_gestora = {$g} AND x.ruc = :k2 AND x.eliminado = false)";
        // En las fichas suele haber varios correos separados por coma o punto y coma: se usa el primero.
        $correo = static fn (string $c): string => "NULLIF(split_part(regexp_replace(trim(COALESCE({$c}, '')), '[;,\\s]+', ',', 'g'), ',', 1), '')";
        if ($this->sistema) {
            return $this->filas(
                "SELECT 0 AS id, " . self::EMPRESA . " AS nombre, 0 AS nivel, e.id AS id_empresa, " . self::EMPRESA . " AS empresa, NULL AS id_cliente,
                        COALESCE(ant.contacto_telefono, NULLIF(e.telefono, '')) AS telefono, COALESCE(ant.contacto_correo, " . $correo('e.mail') . ") AS correo, 0 AS uso
                   FROM empresas e {$ant} AND " . self::RUC_E . " = :r AND e.eliminado = false AND e.estado = '1' AND " . $this->carteraSistema() . "
                  ORDER BY (COALESCE(e.telefono, '') <> '') DESC, e.es_matriz DESC, e.id LIMIT 1",
                [':k' => $clave, ':k2' => $clave, ':r' => $clave]
            );
        }
        return $this->filas(
            "SELECT 0 AS id, c.nombre, 0 AS nivel, {$g} AS id_empresa, c.nombre AS empresa, c.id AS id_cliente,
                    COALESCE(ant.contacto_telefono, NULLIF(c.telefono, '')) AS telefono, COALESCE(ant.contacto_correo, " . $correo('c.email') . ") AS correo, 0 AS uso
               FROM clientes c {$ant} AND c.id = :c AND c.id_empresa = {$g} AND " . self::CLIENTE_OK . self::alcanceClientes($alcance),
            [':k' => $clave, ':k2' => $clave, ':c' => self::idCliente($clave)]
        );
    }

    /** Usuario del vendedor asignado en la ficha del cliente, o null. */
    public function usuarioDelVendedor(int $idCliente): ?int
    {
        $ced = "regexp_replace(COALESCE(u.cedula, ''), '[^0-9]', '', 'g')";
        $ide = "regexp_replace(COALESCE(v.identificacion, ''), '[^0-9]', '', 'g')";
        $vinc = $this->columnaExiste('vendedores', 'id_usuario_vinculado') ? 'COALESCE(v.id_usuario_vinculado = u.id, false)' : 'false';
        $r = $this->fila(
            "SELECT u.id FROM clientes c
               JOIN vendedores v ON v.id = c.id_vendedor AND v.id_empresa = c.id_empresa AND v.eliminado = false
               JOIN usuarios u ON u.eliminado = false AND u.estado = '1'
                AND ({$vinc} OR (LENGTH({$ide}) >= 10 AND LENGTH({$ced}) >= 10 AND LEFT({$ide}, 10) = LEFT({$ced}, 10)))
              WHERE c.id = :c AND c.id_empresa = " . $this->gestora() . " ORDER BY CASE WHEN {$vinc} THEN 0 ELSE 1 END, u.id LIMIT 1", [':c' => $idCliente]);
        return $r === null ? null : (int) $r['id'];
    }

    /**
     * Personas del cliente a las que se puede llamar: usuarios activos de sus empresas, sin los
     * del equipo que vende el sistema, ni quien pidió no recibir llamadas o no autorizó que lo contacten.
     * Primero el dueño o gerente (lo que declaró cada usuario) y después quien más usa el sistema.
     */
    public function getContactos(string $ruc, int $diasMinimo, bool $incluirRecientes = false): array
    {
        $g = $this->gestora();
        $recientes = $incluirRecientes ? '' :
            "AND NOT EXISTS (SELECT 1 FROM seguimientos s
                              WHERE s.id_empresa_gestora = {$g} AND s.id_usuario_contacto = u.id AND s.eliminado = false AND s.ruc <> :r2
                                AND (s.estado IN ('pendiente', 'enviado') OR s.created_at > NOW() - make_interval(days => " . (int) $diasMinimo . ")))";
        $p = [':r' => $ruc] + ($incluirRecientes ? [] : [':r2' => $ruc]);
        [$cargo, $autoriza, $vigente] = $this->sqlDatosUsuario();
        return $this->filas(
            "SELECT * FROM (
                SELECT DISTINCT ON (u.id) u.id, u.nombre, u.nivel, e.id AS id_empresa, " . self::EMPRESA . " AS empresa, NULL AS id_cliente,
                       COALESCE(ant.contacto_telefono, NULLIF(u.telefono, '')) AS telefono,
                       COALESCE(ant.contacto_correo, NULLIF(u.mail, '')) AS correo,
                       COALESCE(m.latidos, 0) AS uso, {$cargo} AS cargo
                  FROM empresas e
                  JOIN empresa_asignada ea ON ea.id_empresa = e.id
                  JOIN usuarios u ON u.id = ea.id_usuario
                  LEFT JOIN LATERAL (SELECT SUM(latidos) AS latidos FROM metricas_actividad_usuario x
                                      WHERE x.id_empresa = e.id AND x.id_usuario = u.id AND x.fecha > CURRENT_DATE - 60) m ON true
                  LEFT JOIN LATERAL (SELECT s.contacto_telefono, s.contacto_correo FROM seguimientos s
                                      WHERE s.id_empresa_gestora = {$g} AND s.id_usuario_contacto = u.id AND s.eliminado = false{$vigente} ORDER BY s.id DESC LIMIT 1) ant ON true
                 WHERE " . self::RUC_E . " = :r AND e.eliminado = false AND e.estado = '1' AND " . $this->carteraSistema() . "
                   AND u.eliminado = false AND u.estado = '1' AND u.nivel IN (1, 2) AND COALESCE(u.solo_red, false) = false
                   AND NOT EXISTS (SELECT 1 FROM seguimiento_no_contactar n WHERE n.id_empresa_gestora = {$g} AND n.id_usuario = u.id AND n.eliminado = false)
                   AND NOT EXISTS (SELECT 1 FROM seguimiento_clientes_excluidos x WHERE x.id_empresa_gestora = {$g} AND x.ruc = " . self::RUC_E . " AND x.eliminado = false)
                   AND NOT EXISTS (SELECT 1 FROM empresa_asignada ev JOIN empresas v ON v.id = ev.id_empresa
                                    WHERE ev.id_usuario = u.id
                                      AND regexp_replace(COALESCE(v.ruc, ''), '[^0-9]', '', 'g') IN (" . self::RUC_VENDEDORAS . "))
                   AND {$autoriza} IS DISTINCT FROM false
                   {$recientes}
                 ORDER BY u.id, COALESCE(m.latidos, 0) DESC, e.id
             ) q ORDER BY (cargo IS NOT DISTINCT FROM 'gerente') DESC, uso DESC, (telefono IS NOT NULL) DESC, nivel DESC, id",
            $p
        );
    }

    /**
     * Lo que cada usuario declara al actualizar sus datos: [cargo, autoriza contacto, condición para que
     * valga el teléfono de un seguimiento anterior (solo si es más nuevo que lo que escribió el usuario)].
     */
    private function sqlDatosUsuario(): array
    {
        return $this->columnaExiste('usuarios', 'datos_confirmados_at')
            ? ['u.cargo', 'u.acepta_contacto', ' AND (u.datos_confirmados_at IS NULL OR COALESCE(s.updated_at, s.created_at) >= u.datos_confirmados_at)']
            : ['NULL::varchar', 'NULL::boolean', ''];
    }

    /** ¿No autorizó que lo contacten? */
    public function sinAutorizacion(int $idUsuario): bool
    {
        return $idUsuario > 0 && $this->columnaExiste('usuarios', 'datos_confirmados_at')
            && $this->fila('SELECT 1 FROM usuarios WHERE id = :u AND acepta_contacto = false', [':u' => $idUsuario]) !== null;
    }

    /** ¿Los intentos guardan a qué persona se llamó? (SQL 2026-12-31) */
    public function intentosConPersona(): bool
    {
        return $this->columnaExiste('seguimiento_intentos', 'id_usuario_contacto');
    }

    /**
     * Todos los usuarios activos del cliente, para la ficha, también los que no se pueden llamar
     * (eso lo decide getContactos()). Con su uso en 30 días y la última llamada que se les hizo.
     */
    public function getUsuariosCliente(string $ruc): array
    {
        $g = $this->gestora();
        [$cargo, $autoriza, $vigente] = $this->sqlDatosUsuario();
        $ult = $this->intentosConPersona()
            ? "LEFT JOIN LATERAL (SELECT i.created_at, i.resultado FROM seguimiento_intentos i JOIN seguimientos s ON s.id = i.id_seguimiento
                                   WHERE i.id_usuario_contacto = u.id AND i.medio = 'llamada' AND i.eliminado = false
                                     AND s.id_empresa_gestora = {$g} AND s.eliminado = false ORDER BY i.id DESC LIMIT 1) l ON true"
            : 'LEFT JOIN (SELECT NULL::timestamp AS created_at, NULL::varchar AS resultado) l ON true';
        return $this->filas(
            "WITH emp AS (
                SELECT e.id FROM empresas e
                 WHERE " . self::RUC_E . " = :r AND e.eliminado = false AND e.estado = '1' AND " . $this->carteraSistema() . "
             )
             SELECT u.id, u.nombre, u.nivel, COALESCE(ant.contacto_telefono, NULLIF(u.telefono, '')) AS telefono,
                    COALESCE(ant.contacto_correo, NULLIF(u.mail, '')) AS correo,
                    {$cargo} AS cargo, ({$autoriza} IS NOT DISTINCT FROM false) AS sin_autorizacion,
                    m.ultima AS ultimo_uso, COALESCE(m.dias, 0) AS dias_uso, l.created_at AS llamada_at, l.resultado AS llamada,
                    EXISTS (SELECT 1 FROM seguimiento_no_contactar n WHERE n.id_empresa_gestora = {$g} AND n.id_usuario = u.id AND n.eliminado = false) AS no_contactar
               FROM usuarios u
               LEFT JOIN LATERAL (SELECT MAX(x.ultima_actividad) AS ultima, COUNT(DISTINCT x.fecha) FILTER (WHERE x.fecha > CURRENT_DATE - 30) AS dias
                                    FROM metricas_actividad_usuario x WHERE x.id_usuario = u.id AND x.id_empresa IN (SELECT id FROM emp)) m ON true
               LEFT JOIN LATERAL (SELECT s.contacto_telefono, s.contacto_correo FROM seguimientos s
                                   WHERE s.id_empresa_gestora = {$g} AND s.id_usuario_contacto = u.id AND s.eliminado = false{$vigente} ORDER BY s.id DESC LIMIT 1) ant ON true
               {$ult}
              WHERE u.id IN (SELECT ea.id_usuario FROM empresa_asignada ea WHERE ea.id_empresa IN (SELECT id FROM emp))
                AND u.eliminado = false AND u.estado = '1' AND u.nivel IN (1, 2) AND COALESCE(u.solo_red, false) = false
              ORDER BY ({$cargo} IS NOT DISTINCT FROM 'gerente') DESC, COALESCE(m.dias, 0) DESC, m.ultima DESC NULLS LAST, u.nombre, u.id",
            [':r' => $ruc]
        );
    }

    /** Llamadas con tope diario que ya se agregaron hoy: en modo EMPRESA todas; si no, las periódicas y por inactividad. */
    public function contarGeneradosHoy(): int
    {
        return (int) $this->fila("SELECT COUNT(*) AS n FROM seguimientos
             WHERE id_empresa_gestora = " . $this->gestora() . " AND origen = 'sistema'" . ($this->sistema ? " AND etapa IN ('semestral', 'inactivo')" : '') . ' AND created_at >= CURRENT_DATE')['n'];
    }

    /** Cierra los formularios vencidos y los referidos fuera de plazo. */
    public function cerrarVencidos(): void
    {
        $this->db->exec("UPDATE seguimientos SET estado = 'sin_respuesta', updated_at = NOW()
                          WHERE id_empresa_gestora = " . $this->gestora() . " AND estado = 'enviado' AND eliminado = false AND token_expira < NOW()");
        $this->db->exec("UPDATE seguimiento_referidos SET estado = 'vencido', updated_at = NOW()
                          WHERE estado IN ('registrado', 'contactado') AND eliminado = false AND vence_at < CURRENT_DATE
                            AND id_seguimiento IN (SELECT id FROM seguimientos WHERE id_empresa_gestora = " . $this->gestora() . ")");
    }

    public function marcarGeneracion(): void
    {
        $this->db->exec('UPDATE seguimiento_config SET ultima_generacion = NOW() WHERE id_empresa_gestora = ' . $this->gestora());
    }

    // ─── Empresas, usuarios y equipo ────────────────────────────────────────────

    public function buscarEmpresas(string $q, array $alcance = []): array
    {
        $p = [];
        if (!$this->esSistema()) {
            $cond = FiltrosBusqueda::condicionTexto(['c.nombre', 'c.identificacion'], $q, $p);
            return $this->filas("SELECT 'C' || c.id AS ruc, c.identificacion, c.id, c.nombre AS empresa FROM clientes c
                  WHERE c.id_empresa = " . $this->gestora() . " AND " . self::CLIENTE_OK . self::alcanceClientes($alcance) . ($cond !== '' ? " AND {$cond}" : '') . "
                  ORDER BY c.nombre, c.id LIMIT 15", $p);
        }
        $cond = FiltrosBusqueda::condicionTexto(['e.nombre', 'e.nombre_comercial', 'e.ruc'], $q, $p);
        return $this->filas(
            "SELECT DISTINCT ON (" . self::RUC_E . ") " . self::RUC_E . " AS ruc, " . self::RUC_E . " AS identificacion, e.id, " . self::EMPRESA . " AS empresa
               FROM empresas e
              WHERE e.eliminado = false AND e.estado = '1' AND " . self::RUC_E . " <> '' AND " . $this->carteraSistema() . "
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
                AND id_seguimiento IN (SELECT id FROM seguimientos WHERE id_empresa_gestora = " . $this->gestora() . ")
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

    /** Establecimientos de quien vende el sistema (para elegir dónde van los referidos). */
    public function getEmpresasVendedoras(): array
    {
        if (!$this->esSistema()) {
            return [];
        }
        return $this->filas("SELECT e.id, " . self::EMPRESA . " || ' (' || COALESCE(e.establecimiento, '001') || ')' AS nombre
               FROM empresas e
              WHERE e.eliminado = false AND e.estado = '1' AND " . self::RUC_E . " = :r
              ORDER BY (SELECT COUNT(*) FROM empresas x WHERE x.id_empresa_suscripciones = e.id AND x.eliminado = false) DESC, e.id", [':r' => $this->rucGestora]);
    }

    /** Quienes pueden atender: permiso de Modificar en el módulo en la empresa que hace el seguimiento (y el nivel 3, si vende el sistema). */
    public function getAsesores(): array
    {
        $deLaEmpresa = $this->esSistema() ? self::RUC_E . " = '" . preg_replace('/\D/', '', $this->rucGestora) . "'" : 'e.id = ' . $this->gestora();
        return $this->filas(
            "SELECT u.id, u.nombre FROM usuarios u
              WHERE u.eliminado = false AND u.estado = '1'
                AND (" . ($this->sistema ? 'u.nivel = 3 OR ' : '') . "EXISTS (
                    SELECT 1 FROM modulos_asignados ma
                      JOIN submodulos_menu sm ON sm.id = ma.id_submodulo AND REPLACE(LOWER(sm.ruta), '_', '-') = 'modulos/seguimiento-clientes'
                      JOIN empresas e ON e.id = ma.id_empresa AND e.eliminado = false
                     WHERE ma.id_usuario = u.id AND ma.u = 1 AND {$deLaEmpresa}))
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

    /** Últimos productos y servicios que compró el cliente: clave => nombre. */
    public function getProductosDeCliente(int $idCliente): array
    {
        $rows = $this->filas(
            "SELECT 'producto:' || d.id_producto AS clave, LEFT(MAX(d.descripcion), 150) AS nombre
               FROM ventas_cabecera v JOIN ventas_detalle d ON d.id_venta = v.id
              WHERE v.id_cliente = :c AND v.id_empresa = " . $this->gestora() . " AND " . self::VENTA_OK . "
              GROUP BY d.id_producto ORDER BY MAX(v.fecha_emision) DESC, nombre LIMIT 20", [':c' => $idCliente]);
        return array_column($rows, 'nombre', 'clave');
    }

    /** Compras del cliente: la última y lo que compró en el año anterior a ella (así se ve cuánto compraba quien dejó de comprar). */
    public function getCompras(int $idCliente): array
    {
        $de = "FROM ventas_cabecera v WHERE v.id_cliente = :c AND v.id_empresa = " . $this->gestora() . " AND " . self::VENTA_OK;
        return $this->fila(
            "WITH f AS (SELECT v.fecha_emision, v.total_sin_impuestos {$de})
             SELECT u.ultima, COUNT(f.fecha_emision) AS facturas, COALESCE(SUM(f.total_sin_impuestos), 0) AS total
               FROM (SELECT MAX(fecha_emision) AS ultima FROM f) u LEFT JOIN f ON f.fecha_emision > u.ultima - INTERVAL '1 year'
              GROUP BY u.ultima", [':c' => $idCliente]) ?? ['ultima' => null, 'facturas' => 0, 'total' => 0];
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
            "SELECT s.*, " . self::CLIENTE . " AS empresa, COALESCE(c.identificacion, s.ruc) AS identificacion, a.nombre AS asesor
               FROM seguimientos s " . self::DE_SEGUIMIENTO . " LEFT JOIN usuarios a ON a.id = s.id_asesor
              WHERE s.id = :id AND s.eliminado = false AND s.id_empresa_gestora = " . $this->gestora() . ($bloquear ? ' FOR UPDATE OF s' : ''), [':id' => $id]);
    }

    /** Formulario público: solo con la empresa atendida y la que hace el seguimiento activas (§6, endpoints sin sesión). No exige usarEmpresa(). */
    public function getPorToken(string $token, bool $bloquear = false): ?array
    {
        return $this->fila(
            "SELECT s.*, " . self::CLIENTE . " AS empresa, COALESCE(c.identificacion, s.ruc) AS identificacion, a.nombre AS asesor
               FROM seguimientos s
               JOIN empresas e ON e.id = s.id_empresa AND e.estado = '1' AND e.eliminado = false
               JOIN empresas g ON g.id = s.id_empresa_gestora AND g.estado = '1' AND g.eliminado = false
               LEFT JOIN clientes c ON c.id = s.id_cliente
               LEFT JOIN usuarios a ON a.id = s.id_asesor
              WHERE s.token = :t AND s.eliminado = false AND s.token_expira > NOW()
                AND s.estado IN ('enviado', 'pendiente', 'completado')" . ($bloquear ? ' FOR UPDATE OF s' : ''), [':t' => $token]);
    }

    public function hayAbierto(string $ruc): ?array
    {
        return $this->fila("SELECT id FROM seguimientos WHERE id_empresa_gestora = " . $this->gestora() . " AND ruc = :r AND eliminado = false AND estado IN ('pendiente', 'enviado')", [':r' => $ruc]);
    }

    /** Días desde el último seguimiento cerrado del cliente. */
    public function diasUltimo(string $ruc): ?int
    {
        $r = $this->fila("SELECT CURRENT_DATE - MAX(COALESCE(completado_at, updated_at, created_at))::date AS d
             FROM seguimientos WHERE id_empresa_gestora = " . $this->gestora() . " AND ruc = :r AND eliminado = false AND estado IN ('completado', 'sin_respuesta')", [':r' => $ruc]);
        return $r['d'] === null ? null : (int) $r['d'];
    }

    public function noContactar(int $idUsuario): ?array
    {
        return $this->fila('SELECT * FROM seguimiento_no_contactar WHERE id_usuario = :u AND eliminado = false AND id_empresa_gestora = ' . $this->gestora(), [':u' => $idUsuario]);
    }

    public function clienteExcluido(string $ruc): ?array
    {
        return $this->fila('SELECT x.*, u.nombre AS usuario FROM seguimiento_clientes_excluidos x LEFT JOIN usuarios u ON u.id = x.created_by
              WHERE x.ruc = :r AND x.eliminado = false AND x.id_empresa_gestora = ' . $this->gestora(), [':r' => $ruc]);
    }

    public function getClientesExcluidos(): array
    {
        return $this->filas('SELECT x.ruc, COALESCE(c.identificacion, x.ruc) AS identificacion, x.motivo, x.created_at, ' . self::CLIENTE . ' AS empresa, u.nombre AS usuario
               FROM seguimiento_clientes_excluidos x JOIN empresas e ON e.id = x.id_empresa LEFT JOIN usuarios u ON u.id = x.created_by
               LEFT JOIN clientes c ON c.id_empresa = x.id_empresa AND x.ruc = \'C\' || c.id
              WHERE x.eliminado = false AND x.id_empresa_gestora = ' . $this->gestora() . ' ORDER BY x.created_at DESC, x.id DESC');
    }

    /** Saca al cliente de la lista: cancela lo abierto (el enlace enviado deja de servir) y quita las rellamadas. */
    public function cerrarPorExclusion(string $ruc, int $idUsuario): void
    {
        $this->ejecutar("UPDATE seguimientos SET estado = 'cancelado', token = NULL, token_expira = NULL, updated_by = :u, updated_at = NOW()
              WHERE id_empresa_gestora = " . $this->gestora() . " AND ruc = :r AND eliminado = false AND estado IN ('pendiente', 'enviado')", [':u' => $idUsuario, ':r' => $ruc]);
        $this->ejecutar('UPDATE seguimientos SET volver_llamar = false, updated_by = :u, updated_at = NOW()
              WHERE ruc = :r AND eliminado = false AND volver_llamar AND id_empresa_gestora = ' . $this->gestora(), [':u' => $idUsuario, ':r' => $ruc]);
    }

    public function hayProblemasGraves(string $ruc): bool
    {
        return $this->fila("SELECT 1 AS x FROM seguimiento_pendientes p JOIN seguimientos s ON s.id = p.id_seguimiento
              WHERE s.id_empresa_gestora = " . $this->gestora() . " AND s.ruc = :r AND p.eliminado = false AND p.grave AND p.estado IN ('abierto', 'en_proceso') LIMIT 1", [':r' => $ruc]) !== null;
    }

    /** Días desde la última oferta a esa persona (o al cliente, si no hay persona), sin contar la de este seguimiento. */
    public function diasUltimaOferta(array $s): ?int
    {
        $r = $this->fila('SELECT CURRENT_DATE - MAX(oferta_at)::date AS d FROM seguimientos
             WHERE (id_usuario_contacto = :u OR (id_usuario_contacto IS NULL AND ruc = :r)) AND id <> :s AND eliminado = false
               AND id_empresa_gestora = ' . $this->gestora(), [':u' => (int) $s['id_usuario_contacto'], ':r' => $s['ruc'], ':s' => (int) $s['id']]);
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
              WHERE s.id_empresa_gestora = " . $this->gestora() . " AND s.ruc = :r AND s.id <> :id AND s.eliminado = false ORDER BY fecha DESC LIMIT 20", [':r' => $ruc, ':id' => $excepto]);
    }

    public function getHijo(string $tabla, int $id, bool $bloquear = false): ?array
    {
        if (!in_array($tabla, ['seguimiento_pendientes', 'seguimiento_videos', 'seguimiento_referidos'], true)) {
            throw new \LogicException('Tabla no válida.');
        }
        return $this->fila("SELECT t.*, s.contacto_nombre, s.contacto_telefono, s.contacto_correo, s.id_asesor, s.created_by AS seg_creador,
                    s.ruc AS ruc_cliente, " . self::CLIENTE . " AS empresa
               FROM {$tabla} t JOIN seguimientos s ON s.id = t.id_seguimiento " . self::DE_SEGUIMIENTO . "
              WHERE t.id = :id AND t.eliminado = false AND s.id_empresa_gestora = " . $this->gestora() . ($bloquear ? ' FOR UPDATE OF t' : ''), [':id' => $id]);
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
              WHERE " . self::RUC_E . " = :g
                AND regexp_replace(COALESCE(c.identificacion, ''), '[^0-9]', '', 'g') IN (:r, :r2)
                AND v.eliminado = false AND v.estado = 'autorizado' AND v.tipo_ambiente = '2' AND v.fecha_emision >= :d
              ORDER BY v.fecha_emision, v.id LIMIT 5",
            [':g' => $this->esSistema() ? $this->rucGestora : '-', ':r' => $ruc, ':r2' => $ruc . '001', ':d' => $desde]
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

    /** Filtro «Situación» de cada listado: valor => condición SQL. */
    private const SITUACIONES_PENDIENTES = [
        'abiertos'   => "p.estado IN ('abierto', 'en_proceso')",
        'por_avisar' => "(p.estado IN ('resuelto', 'descartado') AND p.avisado_at IS NULL)",
        'cerrados'   => "(p.estado IN ('resuelto', 'descartado') AND p.avisado_at IS NOT NULL)",
    ];
    private const SITUACIONES_REFERIDOS = [
        'en_curso'  => "f.estado IN ('registrado', 'contactado', 'contrato')",
        'por_pagar' => "f.estado = 'por_pagar'",
        'cerrados'  => "f.estado IN ('pagada', 'no_contrato', 'vencido', 'no_valido')",
    ];

    private static function situacionesLlamadas(int $diasRecordatorio): array
    {
        $recordar = "(s.estado = 'enviado' AND s.recordatorio_at IS NULL AND s.enviado_at <= NOW() - make_interval(days => {$diasRecordatorio}))";
        return [
            'por_llamar'  => "((s.estado = 'pendiente' AND s.fecha_programada <= CURRENT_DATE) OR {$recordar} OR (s.estado = 'completado' AND s.volver_llamar))",
            'programadas' => "(s.estado = 'pendiente' AND s.fecha_programada > CURRENT_DATE)",
            'enviados'    => "(s.estado = 'enviado')",
            'videos'      => "EXISTS (SELECT 1 FROM seguimiento_videos sv WHERE sv.id_seguimiento = s.id AND sv.eliminado = false
                                       AND sv.ayudo IS NULL AND sv.revisar_desde <= CURRENT_DATE)
                              AND NOT EXISTS (SELECT 1 FROM seguimiento_clientes_excluidos x WHERE x.id_empresa_gestora = s.id_empresa_gestora AND x.ruc = s.ruc AND x.eliminado = false)",
            'historial'   => "(s.estado NOT IN ('pendiente', 'enviado'))",
        ];
    }

    /** Columnas del cliente donde busca el texto libre (en modo EMPRESA `empresas e` es la propia empresa: no se busca ahí). */
    private function camposCliente(): array
    {
        return $this->sistema ? ['e.nombre', 'e.nombre_comercial', 'e.ruc'] : ['c.nombre', 'c.identificacion'];
    }

    public function listarSeguimientos(string $buscar, int $page, int $perPage, array $orden, ?int $idAsesor, int $diasRecordatorio): array
    {
        $p = [];
        $where = 'WHERE s.eliminado = false AND s.id_empresa_gestora = ' . $this->gestora() . $this->alcance($p, $idAsesor);
        $this->filtrar($where, $p, $buscar, [...$this->camposCliente(), 's.contacto_nombre', 's.contacto_telefono', 's.contacto_correo', 'a.nombre'], [
            'texto'    => ['empresa' => self::CLIENTE, 'ruc' => 'COALESCE(c.identificacion, s.ruc)', 'contacto' => 's.contacto_nombre', 'telefono' => 's.contacto_telefono', 'correo' => 's.contacto_correo', 'asesor' => 'a.nombre'],
            'exacto'   => ['etapa' => 's.etapa', 'estado' => 's.estado'],
            'fecha'    => ['fecha' => 's.fecha_programada', 'completado' => 's.completado_at'],
            'numerico' => ['calificacion' => 's.calificacion', 'nps' => 's.nps', 'intentos' => 's.intentos'],
        ], self::situacionesLlamadas($diasRecordatorio));
        return $this->paginar(
            "SELECT s.*, " . self::CLIENTE . " AS empresa, a.nombre AS asesor,
                    (" . ($this->sistema ? 'SELECT MAX(m.ultima_actividad) FROM metricas_actividad_usuario m WHERE m.id_empresa = s.id_empresa'
                        : 'SELECT MAX(v.fecha_emision) FROM ventas_cabecera v WHERE v.id_cliente = s.id_cliente AND v.id_empresa = s.id_empresa AND ' . self::VENTA_OK) . ") AS ultimo_uso,
                    (s.estado = 'enviado' AND s.recordatorio_at IS NULL AND s.enviado_at <= NOW() - make_interval(days => {$diasRecordatorio})) AS recordar",
            'FROM seguimientos s ' . self::DE_SEGUIMIENTO . " LEFT JOIN usuarios a ON a.id = s.id_asesor {$where}",
            $p, OrdenListado::clausula($orden, self::MAPA_ORDEN, 's.fecha_programada', 's.id DESC'), $page, $perPage
        );
    }

    public function listarPendientes(string $buscar, int $page, int $perPage, array $orden, ?int $idAsesor): array
    {
        $p = [];
        $where = 'WHERE p.eliminado = false AND s.eliminado = false AND s.id_empresa_gestora = ' . $this->gestora() . $this->alcance($p, $idAsesor, 'p.id_responsable');
        $this->filtrar($where, $p, $buscar, [...$this->camposCliente(), 's.contacto_nombre', 'p.modulo', 'p.detalle', 'p.solucion', 'r.nombre'], [
            'texto'  => ['empresa' => self::CLIENTE, 'modulo' => 'p.modulo', 'detalle' => 'p.detalle', 'responsable' => 'r.nombre'],
            'exacto' => ['tipo' => 'p.tipo', 'motivo' => 'p.motivo', 'estado' => 'p.estado', 'grave' => "CASE WHEN p.grave THEN 'si' ELSE 'no' END"],
            'fecha'  => ['fecha' => 'p.created_at', 'limite' => 'p.fecha_limite'],
        ], self::SITUACIONES_PENDIENTES);
        return $this->paginar(
            "SELECT p.*, " . self::CLIENTE . " AS empresa, s.contacto_nombre, r.nombre AS responsable",
            'FROM seguimiento_pendientes p JOIN seguimientos s ON s.id = p.id_seguimiento ' . self::DE_SEGUIMIENTO . "
             LEFT JOIN usuarios r ON r.id = p.id_responsable {$where}",
            $p, OrdenListado::clausula($orden, self::MAPA_ORDEN_PENDIENTES, 'p.created_at', 'p.id DESC'), $page, $perPage
        );
    }

    public function listarReferidos(string $buscar, int $page, int $perPage, array $orden, ?int $idAsesor): array
    {
        $p = [];
        $where = 'WHERE f.eliminado = false AND s.eliminado = false AND s.id_empresa_gestora = ' . $this->gestora() . $this->alcance($p, $idAsesor);
        $this->filtrar($where, $p, $buscar, ['f.refiere_nombre', ...$this->camposCliente(), 'f.nombre', 'f.empresa_referida', 'f.ruc', 'f.telefono', 'f.correo'], [
            'texto'    => ['refiere' => 'f.refiere_nombre', 'empresa' => self::CLIENTE, 'nombre' => 'f.nombre', 'referida' => 'f.empresa_referida', 'ruc' => 'f.ruc'],
            'exacto'   => ['estado' => 'f.estado'],
            'fecha'    => ['fecha' => 'f.created_at', 'vence' => 'f.vence_at', 'pagada' => 'f.pagada_at'],
            'numerico' => ['comision' => 'f.comision'],
        ], self::SITUACIONES_REFERIDOS);
        return $this->paginar(
            "SELECT f.*, " . self::CLIENTE . " AS empresa",
            'FROM seguimiento_referidos f JOIN seguimientos s ON s.id = f.id_seguimiento ' . self::DE_SEGUIMIENTO . " {$where}",
            $p, OrdenListado::clausula($orden, self::MAPA_ORDEN_REFERIDOS, 'f.created_at', 'f.id DESC'), $page, $perPage
        );
    }

    /** Módulos con problemas y sin ningún video activo: qué grabar primero. */
    public function modulosSinVideo(): array
    {
        return $this->filas(
            "SELECT p.modulo, COUNT(*) AS problemas, COUNT(DISTINCT s.ruc) AS clientes,
                    COUNT(*) FILTER (WHERE p.motivo = 'capacitacion') AS dudas
               FROM seguimiento_pendientes p JOIN seguimientos s ON s.id = p.id_seguimiento AND s.eliminado = false AND s.id_empresa_gestora = " . $this->gestora() . "
              WHERE p.eliminado = false AND p.tipo = 'problema' AND p.ruta_modulo IS NOT NULL
                AND NOT EXISTS (SELECT 1 FROM videos_ayuda_modulos vm JOIN videos_ayuda v ON v.id = vm.id_video
                                 WHERE vm.ruta_modulo = p.ruta_modulo AND v.eliminado = false AND v.estado = 'activo')
              GROUP BY p.modulo ORDER BY dudas DESC, problemas DESC, p.modulo LIMIT 50"
        );
    }

    private function filtrar(string &$where, array &$p, string $buscar, array $libres, array $mapas, array $situaciones): void
    {
        $parsed = FiltrosBusqueda::parsear($buscar);
        // Las situaciones se cruzan entre sí (no son valores de una columna), por eso no van en los mapas.
        $sit = $parsed['filtros']['situacion'] ?? null;
        $conds = $sit === null ? [] : array_intersect_key($situaciones, array_flip(array_map('strval', (array) $sit['valor'])));
        if ($conds !== []) {
            $where .= ' AND ' . ($sit['neg'] ? 'NOT ' : '') . '(' . implode(' OR ', $conds) . ')';
        }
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
