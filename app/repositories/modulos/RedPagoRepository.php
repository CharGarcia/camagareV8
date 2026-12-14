<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\core\Database;
use App\Helpers\FiltrosBusqueda;
use App\Helpers\OrdenListado;
use PDO;

/**
 * Red Contable — conteo para el pago (diseño fase 2, §12-5; paso 7). Solo lectura: cuenta lo
 * aprobado de cada miembro en un periodo. La liquidación (pagar) sigue siendo otra fase.
 *
 * Qué se cuenta y con qué fecha:
 *  - Trabajos terminados (los hizo) y su valor acordado: red_tareas.aprobada_at.
 *  - Trabajos revisados (fue el revisor de la Red): red_tareas.aprobada_at.
 *  - Observaciones y propuestas aprobadas: decidido_at (las propuestas «resueltas» no cuentan:
 *    alguien llenó la cuenta antes y la propuesta no cambió nada).
 *  - Transacciones aprobadas (trabajos de la fase 1): red_tareas_items.revisado_at.
 * La Red es de CMG, no de una empresa: el conteo es global (sin id_empresa), como la supervisión.
 */
class RedPagoRepository
{
    public const MAPA_ORDEN = [
        'nombres'       => 'rc.nombres',
        'cedula'        => 'rc.cedula',
        'nivel'         => 'rc.nivel',
        'terminados'    => 'terminados',
        'valor'         => 'valor',
        'revisados'     => 'revisados',
        'observaciones' => 'observaciones',
        'propuestas'    => 'propuestas',
        'transacciones' => 'transacciones',
    ];

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * Una fila por miembro con algo aprobado en el periodo.
     *
     * @return array{rows: array, total: int, totales: array}
     */
    public function resumen(string $desde, string $hasta, string $buscar, int $page, int $perPage, array $orden): array
    {
        $params = [];
        $cte = $this->cte($desde, $hasta, $params);
        $where = 'WHERE rc.eliminado = false AND (COALESCE(th.n, 0) + COALESCE(tr.n, 0) + COALESCE(ob.n, 0) + COALESCE(pr.n, 0) + COALESCE(it.n, 0)) > 0';
        $parsed = FiltrosBusqueda::parsear($buscar);
        if ($parsed['texto_libre'] !== '') {
            $cond = FiltrosBusqueda::condicionTexto(['rc.nombres', 'rc.cedula', 'rc.correo'], $parsed['texto_libre'], $params);
            if ($cond !== '') {
                $where .= ' AND ' . $cond;
            }
        }
        FiltrosBusqueda::aplicarFiltros($where, $params, $parsed['filtros'], [
            'texto'  => ['nombres' => 'rc.nombres', 'cedula' => 'rc.cedula', 'correo' => 'rc.correo'],
            'exacto' => ['nivel' => 'rc.nivel', 'estado' => 'rc.estado'],
        ]);
        $from = "FROM red_contadores rc
                 LEFT JOIN th ON th.m = rc.id
                 LEFT JOIN tr ON tr.m = rc.id
                 LEFT JOIN ob ON ob.m = rc.id
                 LEFT JOIN pr ON pr.m = rc.id
                 LEFT JOIN it ON it.m = rc.id
                 {$where}";
        $cols = "COALESCE(th.n, 0) AS terminados, COALESCE(th.v, 0) AS valor, COALESCE(tr.n, 0) AS revisados,
                 COALESCE(ob.n, 0) AS observaciones, COALESCE(pr.n, 0) AS propuestas, COALESCE(it.n, 0) AS transacciones";

        $st = $this->db->prepare("{$cte} SELECT COUNT(*), COALESCE(SUM(th.n), 0), COALESCE(SUM(th.v), 0), COALESCE(SUM(tr.n), 0),
                                         COALESCE(SUM(ob.n), 0), COALESCE(SUM(pr.n), 0), COALESCE(SUM(it.n), 0) {$from}");
        $st->execute($params);
        $t = $st->fetch(PDO::FETCH_NUM);

        $orderBy = OrdenListado::clausula($orden, self::MAPA_ORDEN, 'rc.nombres', 'rc.id');
        $limit = $perPage > 0 ? ' LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (max(1, $page) - 1) * $perPage : '';
        $st = $this->db->prepare("{$cte} SELECT rc.id, rc.nombres, rc.cedula, rc.correo, rc.nivel, rc.estado, {$cols}
                                  {$from} {$orderBy}{$limit}");
        $st->execute($params);
        return [
            'rows'    => $st->fetchAll(PDO::FETCH_ASSOC),
            'total'   => (int) $t[0],
            'totales' => ['terminados' => (int) $t[1], 'valor' => round((float) $t[2], 2), 'revisados' => (int) $t[3],
                          'observaciones' => (int) $t[4], 'propuestas' => (int) $t[5], 'transacciones' => (int) $t[6]],
        ];
    }

    /** Totales de un miembro (su panel). Sin fechas: todo lo aprobado. */
    public function deMiembro(int $idContador, ?string $desde = null, ?string $hasta = null): array
    {
        $params = [];
        $cte = $this->cte($desde, $hasta, $params);
        $params[':m'] = $idContador;
        $st = $this->db->prepare("{$cte} SELECT
                COALESCE((SELECT n FROM th WHERE m = :m), 0) AS terminados, COALESCE((SELECT v FROM th WHERE m = :m2), 0) AS valor,
                COALESCE((SELECT n FROM tr WHERE m = :m3), 0) AS revisados, COALESCE((SELECT n FROM ob WHERE m = :m4), 0) AS observaciones,
                COALESCE((SELECT n FROM pr WHERE m = :m5), 0) AS propuestas, COALESCE((SELECT n FROM it WHERE m = :m6), 0) AS transacciones");
        foreach (['m2', 'm3', 'm4', 'm5', 'm6'] as $k) {
            $params[':' . $k] = $idContador;
        }
        $st->execute($params);
        $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        $out = [];
        foreach (['terminados', 'valor', 'revisados', 'observaciones', 'propuestas', 'transacciones'] as $k) {
            $out[$k] = $k === 'valor' ? round((float) ($r[$k] ?? 0), 2) : (int) ($r[$k] ?? 0);
        }
        return $out;
    }

    /**
     * Trabajos de un miembro (los hizo o los revisó) con algo que cuenta en el periodo, con lo que
     * aporta cada uno. Lo ve solo el supervisor (trae el nombre de la empresa).
     */
    public function detalle(int $idContador, string $desde, string $hasta): array
    {
        $rango = static fn (string $col, string $k): string => "{$col} >= CAST(:d{$k} AS date) AND {$col} < CAST(:h{$k} AS date) + 1";
        $params = [':m' => $idContador, ':m2' => $idContador, ':m3' => $idContador];
        foreach (['t', 'o', 'p', 'i'] as $k) {
            $params[':d' . $k] = $desde;
            $params[':h' . $k] = $hasta;
        }
        $st = $this->db->prepare(
            "SELECT t.id, t.tipo, t.estado, t.periodo_desde, t.periodo_hasta, t.aprobada_at, t.valor_acordado,
                    e.nombre AS empresa, r.seudonimo,
                    CASE WHEN t.id_contador = :m THEN 'trabajo' ELSE 'revision' END AS papel,
                    (t.estado = 'aprobada' AND " . $rango('t.aprobada_at', 't') . ") AS terminada,
                    (SELECT COUNT(*) FROM red_observaciones o WHERE o.id_tarea = t.id AND o.eliminado = false
                        AND o.estado = 'aprobada' AND " . $rango('o.decidido_at', 'o') . ") AS observaciones,
                    (SELECT COUNT(*) FROM red_propuestas_cuenta p WHERE p.id_tarea = t.id AND p.eliminado = false
                        AND p.estado = 'aprobada' AND " . $rango('p.decidido_at', 'p') . ") AS propuestas,
                    (SELECT COUNT(*) FROM red_tareas_items i WHERE i.id_tarea = t.id AND i.eliminado = false
                        AND i.estado_revision = 'aprobado' AND " . $rango('i.revisado_at', 'i') . ") AS transacciones
               FROM red_tareas t
               JOIN empresas e ON e.id = t.id_empresa
               LEFT JOIN empresas_red r ON r.id_empresa = t.id_empresa AND r.eliminado = false
              WHERE t.eliminado = false AND (t.id_contador = :m2 OR t.id_revisor = :m3)
              ORDER BY t.aprobada_at NULLS LAST, t.id"
        );
        $st->execute($params);
        $filas = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) {
            $f['terminada'] = $f['terminada'] === true || $f['terminada'] === 't' || $f['terminada'] === '1' || $f['terminada'] === 1;
            // El revisor no suma lo que se aprobó del trabajo: solo el trabajo revisado.
            if ($f['papel'] === 'revision') {
                $f['observaciones'] = $f['propuestas'] = $f['transacciones'] = 0;
            }
            if ($f['terminada'] || (int) $f['observaciones'] + (int) $f['propuestas'] + (int) $f['transacciones'] > 0) {
                $filas[] = $f;
            }
        }
        return $filas;
    }

    /**
     * Subconsultas por miembro (th: terminados, tr: revisados, ob, pr, it). Sin fechas = todo.
     * Cada CTE usa sus propios marcadores: PDO no admite repetir un nombre.
     */
    private function cte(?string $desde, ?string $hasta, array &$params): string
    {
        $rango = function (string $col, string $k) use ($desde, $hasta, &$params): string {
            if ($desde === null || $hasta === null) {
                return 'true';
            }
            $params[':d' . $k] = $desde;
            $params[':h' . $k] = $hasta;
            return "{$col} >= CAST(:d{$k} AS date) AND {$col} < CAST(:h{$k} AS date) + 1";
        };
        return "WITH
            th AS (SELECT id_contador AS m, COUNT(*) AS n, SUM(COALESCE(valor_acordado, 0)) AS v FROM red_tareas
                    WHERE eliminado = false AND estado = 'aprobada' AND id_contador IS NOT NULL AND " . $rango('aprobada_at', 'th') . "
                    GROUP BY id_contador),
            tr AS (SELECT id_revisor AS m, COUNT(*) AS n FROM red_tareas
                    WHERE eliminado = false AND estado = 'aprobada' AND id_revisor IS NOT NULL AND " . $rango('aprobada_at', 'tr') . "
                    GROUP BY id_revisor),
            ob AS (SELECT t.id_contador AS m, COUNT(*) AS n FROM red_observaciones o
                     JOIN red_tareas t ON t.id = o.id_tarea AND t.eliminado = false
                    WHERE o.eliminado = false AND o.estado = 'aprobada' AND " . $rango('o.decidido_at', 'ob') . "
                    GROUP BY t.id_contador),
            pr AS (SELECT t.id_contador AS m, COUNT(*) AS n FROM red_propuestas_cuenta p
                     JOIN red_tareas t ON t.id = p.id_tarea AND t.eliminado = false
                    WHERE p.eliminado = false AND p.estado = 'aprobada' AND " . $rango('p.decidido_at', 'pr') . "
                    GROUP BY t.id_contador),
            it AS (SELECT t.id_contador AS m, COUNT(*) AS n FROM red_tareas_items i
                     JOIN red_tareas t ON t.id = i.id_tarea AND t.eliminado = false
                    WHERE i.eliminado = false AND i.estado_revision = 'aprobado' AND " . $rango('i.revisado_at', 'it') . "
                    GROUP BY t.id_contador)";
    }
}
