<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use PDO;

/**
 * Ubicación del cliente deducida de sus entregas de consignación hechas en la app.
 *
 * El GPS de una entrega dice dónde estaba quien la confirmó, que no siempre es donde
 * el cliente: se confirman entregas juntas o desde otro sitio. Por eso un punto solo es
 * confiable si se repite en días distintos y no lo comparten muchos clientes (un
 * courier, la bodega: ahí se dejan paquetes, no está el cliente). Las entregas marcadas en la web no cuentan:
 * guardan la ubicación de la computadora.
 *
 * La misma consulta, para todos los clientes a la vez, está en
 * database/2026-12-28_clientes_ubicacion_confiable.sql: si cambia aquí, cambiarla allá.
 */
class ClienteUbicacionRepository
{
    /** Lecturas con peor precisión no sirven para ubicar a nadie. */
    public const PRECISION_MAX_M = 100;
    /** Entregas a esta distancia o menos se consideran el mismo lugar. */
    private const RADIO_M = 150;
    /** Días distintos en que debe repetirse un lugar para confiar en él. */
    private const DIAS_MIN = 2;
    /** Entregas «en bloque»: del mismo usuario, a otro cliente, casi a la vez y en el mismo sitio. */
    private const BLOQUE_MIN = 10;
    private const BLOQUE_M = 100;
    /** Sitio compartido: tantos clientes distintos con entregas a esta distancia o menos. */
    private const COMPARTIDO_CLIENTES = 5;
    private const COMPARTIDO_M = 100;

    private PDO $db;

    public function __construct()
    {
        $this->db = \App\core\Database::getConnection();
    }

    /** Metros entre dos puntos cercanos (aproximación plana, suficiente a esta escala). */
    private static function metros(string $a, string $b): string
    {
        return "111320 * sqrt(power(({$a}.latitud - {$b}.latitud)::float8, 2)"
            . " + power(({$a}.longitud - {$b}.longitud)::float8 * cos(radians({$a}.latitud::float8)), 2))";
    }

    private static function enBloque(string $e, string $idCliente): string
    {
        return "EXISTS (SELECT 1
                  FROM consignaciones_ventas_entregas o
                  JOIN consignaciones_ventas co ON co.id = o.id_consignacion
                 WHERE o.id_empresa = {$e}.id_empresa AND o.eliminado = false AND o.canal = 'movil'
                   AND o.created_by = {$e}.created_by AND o.id <> {$e}.id
                   AND co.id_cliente <> {$idCliente}
                   AND o.latitud IS NOT NULL AND o.longitud IS NOT NULL
                   AND o.capturado_en BETWEEN {$e}.capturado_en - interval '" . self::BLOQUE_MIN . " minutes'
                                          AND {$e}.capturado_en + interval '" . self::BLOQUE_MIN . " minutes'
                   AND " . self::metros($e, 'o') . ' < ' . self::BLOQUE_M . ')';
    }

    /** ¿La entrega se hizo en un sitio compartido por muchos clientes de la empresa? */
    private static function enSitioCompartido(string $e): string
    {
        return "(SELECT COUNT(DISTINCT cs.id_cliente)
                   FROM consignaciones_ventas_entregas s
                   JOIN consignaciones_ventas cs ON cs.id = s.id_consignacion AND cs.eliminado = false
                  WHERE s.id_empresa = {$e}.id_empresa AND s.eliminado = false AND s.canal = 'movil'
                    AND s.latitud IS NOT NULL AND s.longitud IS NOT NULL
                    AND " . self::metros($e, 's') . ' <= ' . self::COMPARTIDO_M . ') >= ' . self::COMPARTIDO_CLIENTES;
    }

    /** Serializa «leer la ficha → decidir → escribir» del mismo cliente (CLAUDE.md §8). */
    public function lock(int $idEmpresa, int $idCliente): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('cliente_ubicacion:' || :e || ':' || :c))");
        $st->execute([':e' => (string) $idEmpresa, ':c' => (string) $idCliente]);
    }

    /**
     * Ubicación de la ficha y si es automática: vacía, o igual al punto de una entrega de
     * la app (antes cada entrega la reemplazaba). Una puesta a mano no coincide con ninguna.
     *
     * @return array{latitud:?float, longitud:?float, automatica:bool}|null
     */
    public function ficha(int $idEmpresa, int $idCliente): ?array
    {
        $st = $this->db->prepare(
            "SELECT c.latitud, c.longitud,
                    CASE WHEN c.latitud IS NULL OR c.longitud IS NULL OR EXISTS (
                        SELECT 1 FROM consignaciones_ventas_entregas e
                          JOIN consignaciones_ventas cv ON cv.id = e.id_consignacion
                         WHERE cv.id_empresa = c.id_empresa AND cv.id_cliente = c.id
                           AND e.canal = 'movil'
                           AND round(e.latitud, 6) = round(c.latitud, 6)
                           AND round(e.longitud, 6) = round(c.longitud, 6)
                    ) THEN 1 ELSE 0 END AS automatica
               FROM clientes c
              WHERE c.id = :c AND c.id_empresa = :e AND c.eliminado = false"
        );
        $st->execute([':c' => $idCliente, ':e' => $idEmpresa]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) {
            return null;
        }
        return [
            'latitud'    => $r['latitud'] !== null ? (float) $r['latitud'] : null,
            'longitud'   => $r['longitud'] !== null ? (float) $r['longitud'] : null,
            'automatica' => (int) $r['automatica'] === 1,
        ];
    }

    /**
     * Lugar que más días se repite entre las entregas del cliente, o null si ninguno se
     * repite. Devuelve el punto de una entrega real (no un promedio), para que la ficha
     * se siga reconociendo como automática.
     *
     * @return array{latitud:float, longitud:float, dias:int}|null
     */
    public function confiable(int $idEmpresa, int $idCliente): ?array
    {
        $st = $this->db->prepare(
            "WITH app AS (
                SELECT e.id, e.latitud, e.longitud, e.precision_m, e.capturado_en::date AS dia
                  FROM consignaciones_ventas_entregas e
                  JOIN consignaciones_ventas cv ON cv.id = e.id_consignacion
                 WHERE cv.id_empresa = :e AND cv.id_cliente = :c AND cv.eliminado = false
                   AND e.eliminado = false AND e.canal = 'movil'
                   AND e.latitud IS NOT NULL AND e.longitud IS NOT NULL
                   AND COALESCE(e.precision_m, 0) <= " . self::PRECISION_MAX_M . "
                   AND NOT " . self::enBloque('e', 'cv.id_cliente') . "
                   AND NOT (" . self::enSitioCompartido('e') . ")
            )
            SELECT a.latitud, a.longitud, COUNT(DISTINCT b.dia) AS dias
              FROM app a
              JOIN app b ON " . self::metros('a', 'b') . ' <= ' . self::RADIO_M . "
             GROUP BY a.id, a.latitud, a.longitud, a.precision_m
            HAVING COUNT(DISTINCT b.dia) >= " . self::DIAS_MIN . "
             ORDER BY COUNT(DISTINCT b.dia) DESC, COUNT(*) DESC, a.precision_m ASC NULLS LAST, a.id DESC
             LIMIT 1"
        );
        $st->execute([':e' => $idEmpresa, ':c' => $idCliente]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ? ['latitud' => (float) $r['latitud'], 'longitud' => (float) $r['longitud'], 'dias' => (int) $r['dias']] : null;
    }

    /**
     * ¿Esta entrega no sirve para ubicar al cliente? Se confirmó en bloque o en un sitio
     * compartido por muchos clientes.
     */
    public function entregaNoUbica(int $idEmpresa, int $idEntrega): bool
    {
        $st = $this->db->prepare(
            "SELECT 1
               FROM consignaciones_ventas_entregas e
               JOIN consignaciones_ventas cv ON cv.id = e.id_consignacion
              WHERE e.id = :id AND e.id_empresa = :e
                AND (" . self::enBloque('e', 'cv.id_cliente') . ' OR ' . self::enSitioCompartido('e') . ')'
        );
        $st->execute([':id' => $idEntrega, ':e' => $idEmpresa]);
        return (bool) $st->fetchColumn();
    }
}
