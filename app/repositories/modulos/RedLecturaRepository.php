<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\FiltrosBusqueda;
use App\repositories\BaseRepository;
use PDO;

/**
 * Red Contable — acceso de SOLO LECTURA de un miembro a la contabilidad de una tarea
 * (fase 2, docs/diseno/red-contadores-fase2.md §6 y §7).
 *
 * El miembro nunca entra a la empresa: estas consultas son la única puerta a sus datos, y
 * cada una se acota a la empresa y al PERIODO de la tarea, en el ambiente de producción
 * (CLAUDE.md §4, reportes). Quién puede leer lo decide getTareaLegible(); el resto de
 * métodos confían en el id_empresa y el periodo que ella devolvió (los pasa el Service).
 */
class RedLecturaRepository extends BaseRepository
{
    /** Columnas del buscador de asientos (texto libre). */
    private const BUSCAR_ASIENTOS = ['ac.numero_comprobante', 'ac.concepto', 'ac.modulo_origen'];

    public function __construct()
    {
        parent::__construct('red_tareas');
    }

    /**
     * La tarea, si el usuario puede leerla: es quien la hace o quien la revisa (miembro activo),
     * la tarea está en uno de $estados, es de un trabajo de lectura ($tipos), tiene periodo y
     * acceso vigente, la empresa está activa y su Red también, con ese trabajo delegado.
     * Si algo falla devuelve null: el miembro no distingue «no existe» de «no puedes».
     *
     * @param string[] $tipos
     * @param string[] $estados
     */
    public function getTareaLegible(int $idTarea, int $idUsuario, array $tipos, array $estados, bool $bloquear = false): ?array
    {
        $params = [':t' => $idTarea, ':u' => $idUsuario, ':u2' => $idUsuario];
        $inTipos = $this->lista('tp', $tipos, $params);
        $inEstados = $this->lista('es', $estados, $params);
        $st = $this->db->prepare(
            "SELECT t.id, t.id_empresa, t.tipo, t.estado, t.periodo_desde, t.periodo_hasta, t.acceso_hasta,
                    t.id_contador, t.id_revisor, r.seudonimo, c.id AS id_miembro, c.nivel AS nivel_miembro,
                    CASE WHEN t.id_contador = c.id THEN 'trabajo' ELSE 'revision' END AS papel
               FROM red_tareas t
               JOIN red_contadores c ON c.id_usuario = :u AND c.estado = 'aprobado' AND c.eliminado = false
                                    AND (c.id = t.id_contador OR c.id = t.id_revisor)
               JOIN empresas e ON e.id = t.id_empresa AND e.estado = '1' AND e.eliminado = false
               JOIN empresas_red r ON r.id_empresa = t.id_empresa AND r.eliminado = false AND r.activo = true
                                  AND r.trabajos @> jsonb_build_array(t.tipo)
              WHERE t.id = :t AND t.eliminado = false
                AND t.tipo IN ($inTipos) AND t.estado IN ($inEstados)
                AND t.periodo_desde IS NOT NULL AND t.periodo_hasta IS NOT NULL
                AND t.acceso_hasta IS NOT NULL AND t.acceso_hasta > now()
                AND EXISTS (SELECT 1 FROM usuarios u WHERE u.id = :u2 AND u.eliminado = false)
              LIMIT 1" . ($bloquear ? ' FOR UPDATE OF t' : '')
        );
        $st->execute($params);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Foto del diagnóstico de documentos sin asiento guardada en la tarea (null si aún no hay). */
    public function getDiagnostico(int $idTarea): ?array
    {
        $st = $this->db->prepare("SELECT diagnostico, diagnostico_at FROM red_tareas WHERE id = :t AND eliminado = false");
        $st->execute([':t' => $idTarea]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r || $r['diagnostico'] === null) {
            return null;
        }
        $foto = json_decode((string) $r['diagnostico'], true);
        return is_array($foto) ? $foto + ['tomado_at' => (string) $r['diagnostico_at']] : null;
    }

    /** Foto de los hallazgos de Auditoría Contable guardada en la tarea (null si aún no hay). */
    public function getHallazgos(int $idTarea): ?array
    {
        $st = $this->db->prepare("SELECT hallazgos, hallazgos_at FROM red_tareas WHERE id = :t AND eliminado = false");
        $st->execute([':t' => $idTarea]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r || $r['hallazgos'] === null) {
            return null;
        }
        $foto = json_decode((string) $r['hallazgos'], true);
        return is_array($foto) ? $foto + ['tomado_at' => (string) $r['hallazgos_at']] : null;
    }

    /** Totales de los asientos del periodo (producción). */
    public function getResumenAsientos(int $idEmpresa, string $desde, string $hasta): array
    {
        $st = $this->db->prepare(
            "WITH a AS (
                 SELECT ac.id, ac.estado,
                        COALESCE(SUM(ad.debe), 0) AS debe, COALESCE(SUM(ad.haber), 0) AS haber,
                        COUNT(ad.id) AS lineas
                   FROM asientos_contables_cabecera ac
                   LEFT JOIN asientos_contables_detalle ad ON ad.id_asiento = ac.id AND ad.eliminado = false
                  WHERE ac.id_empresa = :e AND ac.eliminado = false AND ac.tipo_ambiente = '2'
                    AND ac.fecha_asiento >= :d AND ac.fecha_asiento < CAST(:h AS date) + 1
                  GROUP BY ac.id, ac.estado
             )
             SELECT COUNT(*) FILTER (WHERE estado = 'contabilizado')                         AS contabilizados,
                    COUNT(*) FILTER (WHERE estado <> 'contabilizado')                        AS otros,
                    COUNT(*) FILTER (WHERE estado = 'contabilizado' AND ABS(debe - haber) >= 0.01) AS descuadrados,
                    COUNT(*) FILTER (WHERE estado = 'contabilizado' AND lineas = 0)          AS sin_lineas,
                    COALESCE(SUM(debe) FILTER (WHERE estado = 'contabilizado'), 0)           AS total_debe,
                    COALESCE(SUM(haber) FILTER (WHERE estado = 'contabilizado'), 0)          AS total_haber
               FROM a"
        );
        $st->execute([':e' => $idEmpresa, ':d' => $desde, ':h' => $hasta]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /** Asientos contabilizados del periodo por módulo de origen: modulo => cantidad. */
    public function getAsientosPorOrigen(int $idEmpresa, string $desde, string $hasta): array
    {
        $st = $this->db->prepare(
            "SELECT COALESCE(NULLIF(ac.modulo_origen, ''), 'manual') AS modulo, COUNT(*) AS n
               FROM asientos_contables_cabecera ac
              WHERE ac.id_empresa = :e AND ac.eliminado = false AND ac.tipo_ambiente = '2'
                AND ac.estado = 'contabilizado'
                AND ac.fecha_asiento >= :d AND ac.fecha_asiento < CAST(:h AS date) + 1
              GROUP BY 1 ORDER BY 2 DESC, 1"
        );
        $st->execute([':e' => $idEmpresa, ':d' => $desde, ':h' => $hasta]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR) ?: []);
    }

    /**
     * Listado paginado de los asientos del periodo (producción), con su cuadre.
     *
     * @return array{filas: array, total: int}
     */
    public function listarAsientos(int $idEmpresa, string $desde, string $hasta, string $buscar, int $pagina, int $porPagina): array
    {
        $params = [':e' => $idEmpresa, ':d' => $desde, ':h' => $hasta];
        $where = "WHERE ac.id_empresa = :e AND ac.eliminado = false AND ac.tipo_ambiente = '2'
                    AND ac.fecha_asiento >= :d AND ac.fecha_asiento < CAST(:h AS date) + 1";

        $parsed = FiltrosBusqueda::parsear($buscar);
        $cond = FiltrosBusqueda::condicionTexto(self::BUSCAR_ASIENTOS, (string) $parsed['texto_libre'], $params, 'rb');
        if ($cond !== '') {
            $where .= ' AND ' . $cond;
        }
        FiltrosBusqueda::aplicarFiltros($where, $params, $parsed['filtros'], [
            'texto'  => ['numero' => 'ac.numero_comprobante', 'concepto' => 'ac.concepto', 'origen' => 'ac.modulo_origen'],
            'exacto' => ['estado' => 'ac.estado'],
            'fecha'  => ['fecha' => 'ac.fecha_asiento'],
        ]);

        $st = $this->db->prepare("SELECT COUNT(*) FROM asientos_contables_cabecera ac $where");
        $st->execute($params);
        $total = (int) $st->fetchColumn();

        $porPagina = max(1, min(100, $porPagina));
        $offset = max(0, ($pagina - 1) * $porPagina);
        $st = $this->db->prepare(
            "SELECT ac.id, ac.fecha_asiento, ac.tipo_comprobante, ac.numero_comprobante, ac.concepto, ac.estado,
                    COALESCE(NULLIF(ac.modulo_origen, ''), 'manual') AS modulo_origen,
                    COALESCE(s.debe, 0) AS debe, COALESCE(s.haber, 0) AS haber
               FROM asientos_contables_cabecera ac
               LEFT JOIN LATERAL (
                    SELECT SUM(ad.debe) AS debe, SUM(ad.haber) AS haber
                      FROM asientos_contables_detalle ad
                     WHERE ad.id_asiento = ac.id AND ad.eliminado = false
               ) s ON true
              $where
              ORDER BY ac.fecha_asiento, ac.numero_comprobante, ac.id
              LIMIT $porPagina OFFSET $offset"
        );
        $st->execute($params);
        return ['filas' => $st->fetchAll(PDO::FETCH_ASSOC) ?: [], 'total' => $total];
    }

    /** Un asiento del periodo (producción) con sus líneas; null si no es de la empresa o está fuera del periodo. */
    public function getAsiento(int $idEmpresa, int $idAsiento, string $desde, string $hasta): ?array
    {
        $st = $this->db->prepare(
            "SELECT ac.id, ac.fecha_asiento, ac.tipo_comprobante, ac.numero_comprobante, ac.concepto, ac.estado,
                    ac.observaciones, COALESCE(NULLIF(ac.modulo_origen, ''), 'manual') AS modulo_origen,
                    ac.id_referencia_origen
               FROM asientos_contables_cabecera ac
              WHERE ac.id = :a AND ac.id_empresa = :e AND ac.eliminado = false AND ac.tipo_ambiente = '2'
                AND ac.fecha_asiento >= :d AND ac.fecha_asiento < CAST(:h AS date) + 1"
        );
        $st->execute([':a' => $idAsiento, ':e' => $idEmpresa, ':d' => $desde, ':h' => $hasta]);
        $cab = $st->fetch(PDO::FETCH_ASSOC);
        if (!$cab) {
            return null;
        }
        $st = $this->db->prepare(
            "SELECT d.id, pc.id AS id_cuenta, pc.codigo AS codigo_cuenta, pc.nombre AS nombre_cuenta,
                    d.debe, d.haber, d.referencia_detalle, d.documento_referencia,
                    cc.nombre AS centro_costo, pr.nombre AS proyecto,
                    COALESCE(cl.nombre, pv.razon_social, em.nombres_apellidos) AS tercero
               FROM asientos_contables_detalle d
               LEFT JOIN plan_cuentas  pc ON pc.id = d.id_cuenta_contable
               LEFT JOIN centro_costos cc ON cc.id = d.id_centro_costo
               LEFT JOIN proyectos     pr ON pr.id = d.id_proyecto
               LEFT JOIN clientes      cl ON d.tipo_entidad = 'cliente'   AND cl.id = d.id_entidad
               LEFT JOIN proveedores   pv ON d.tipo_entidad = 'proveedor' AND pv.id = d.id_entidad
               LEFT JOIN empleados     em ON d.tipo_entidad = 'empleado'  AND em.id = d.id_entidad
              WHERE d.id_asiento = :a AND d.eliminado = false
              ORDER BY CASE WHEN d.debe > 0 THEN 1 ELSE 2 END, d.id"
        );
        $st->execute([':a' => $idAsiento]);
        $cab['lineas'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return $cab;
    }

    /** Cuenta del plan de la empresa (para validar el mayor que pide el miembro). */
    public function getCuenta(int $idEmpresa, int $idCuenta): ?array
    {
        $st = $this->db->prepare(
            "SELECT id, codigo, nombre, nivel FROM plan_cuentas
              WHERE id = :c AND id_empresa = :e AND eliminado = false"
        );
        $st->execute([':c' => $idCuenta, ':e' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Placeholders de una lista IN (...) con prefijo propio. */
    private function lista(string $prefijo, array $valores, array &$params): string
    {
        $in = [];
        foreach (array_values($valores) as $i => $v) {
            $in[] = ':' . $prefijo . $i;
            $params[':' . $prefijo . $i] = $v;
        }
        return $in === [] ? 'NULL' : implode(',', $in);
    }
}
