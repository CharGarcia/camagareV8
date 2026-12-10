<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\PalabraClave;
use App\repositories\BaseRepository;
use PDO;

/**
 * Reglas por palabra clave de Configuración Contable (compras y liquidaciones de compra).
 * Las cuentas de cada regla viven en asientos_programados (tipo_referencia = 'palabra_clave',
 * id_referencia = id de la regla). Diseño: docs/diseno/reglas-palabra-clave.md.
 */
class ReglaPalabraClaveRepository extends BaseRepository
{
    public const TIPO_ASIENTO = 'adquisiciones_compras';

    public function __construct()
    {
        parent::__construct('reglas_palabra_clave');
    }

    public function disponible(): bool
    {
        return PalabraClave::disponible($this->db);
    }

    /** Candado de las reglas de la empresa (crear/editar: nombre único). Se libera al COMMIT/ROLLBACK. */
    public function lock(int $idEmpresa): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('reglas_palabra:' || :e))");
        $st->execute([':e' => $idEmpresa]);
    }

    public function getById(int $idEmpresa, int $id): ?array
    {
        $rows = $this->getDatos($idEmpresa, [$id]);
        return $rows[$id] ?? null;
    }

    /**
     * Datos de varias reglas vivas de la empresa: [id => fila] con palabras/excluir decodificadas
     * y el nombre del proveedor.
     */
    public function getDatos(int $idEmpresa, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $st = $this->db->prepare(
            "SELECT r.id, r.nombre, r.palabras, r.excluir, r.patron, r.patron_excluir, r.id_proveedor,
                    p.razon_social AS proveedor, r.prioridad, r.estado, r.created_at, r.updated_at
               FROM reglas_palabra_clave r
               LEFT JOIN proveedores p ON p.id = r.id_proveedor AND p.id_empresa = r.id_empresa
              WHERE r.id_empresa = :e AND r.eliminado = false
                AND r.id = ANY(string_to_array(:ids, ',')::int[])"
        );
        $st->execute([':e' => $idEmpresa, ':ids' => implode(',', $ids)]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $r['id'] = (int) $r['id'];
            $r['palabras'] = json_decode((string) $r['palabras'], true) ?: [];
            $r['excluir'] = json_decode((string) $r['excluir'], true) ?: [];
            $r['id_proveedor'] = $r['id_proveedor'] !== null ? (int) $r['id_proveedor'] : null;
            $r['prioridad'] = (int) $r['prioridad'];
            $out[$r['id']] = $r;
        }
        return $out;
    }

    /** Todas las reglas vivas de la empresa (activas e inactivas), por prioridad y antigüedad. */
    public function listar(int $idEmpresa): array
    {
        $st = $this->db->prepare("SELECT id FROM reglas_palabra_clave
                                   WHERE id_empresa = :e AND eliminado = false AND tipo_asiento = :ta
                                   ORDER BY prioridad, id");
        $st->execute([':e' => $idEmpresa, ':ta' => self::TIPO_ASIENTO]);
        $ids = $st->fetchAll(PDO::FETCH_COLUMN);
        $datos = $this->getDatos($idEmpresa, $ids);
        return array_values(array_filter(array_map(fn($id) => $datos[(int) $id] ?? null, $ids)));
    }

    /** Todas las reglas ACTIVAS de la empresa (para «Probar texto»). */
    public function getActivas(int $idEmpresa): array
    {
        $st = $this->db->prepare("SELECT id FROM reglas_palabra_clave
                                   WHERE id_empresa = :e AND eliminado = false AND estado = 'activo' AND tipo_asiento = :ta");
        $st->execute([':e' => $idEmpresa, ':ta' => self::TIPO_ASIENTO]);
        return $this->getDatos($idEmpresa, $st->fetchAll(PDO::FETCH_COLUMN));
    }

    public function existeNombre(int $idEmpresa, string $nombre, ?int $excluirId): bool
    {
        $st = $this->db->prepare("SELECT 1 FROM reglas_palabra_clave
                                   WHERE id_empresa = :e AND tipo_asiento = :ta AND eliminado = false
                                     AND lower(nombre) = lower(:n) AND id <> :x LIMIT 1");
        $st->execute([':e' => $idEmpresa, ':ta' => self::TIPO_ASIENTO, ':n' => $nombre, ':x' => (int) $excluirId]);
        return (bool) $st->fetchColumn();
    }

    public function getNombreProveedor(int $idEmpresa, int $idProveedor): ?string
    {
        $st = $this->db->prepare("SELECT razon_social FROM proveedores WHERE id = :id AND id_empresa = :e AND eliminado = false");
        $st->execute([':id' => $idProveedor, ':e' => $idEmpresa]);
        $n = $st->fetchColumn();
        return $n !== false ? (string) $n : null;
    }

    public function create(array $d): int
    {
        $st = $this->db->prepare(
            "INSERT INTO reglas_palabra_clave (id_empresa, tipo_asiento, nombre, palabras, excluir, patron, patron_excluir,
                                               id_proveedor, prioridad, estado, created_by, created_at, eliminado)
             VALUES (:e, :ta, :n, :pal::jsonb, :exc::jsonb, :pat, :patx, :prov, :prio, 'activo', :u, CURRENT_TIMESTAMP, false)
             RETURNING id"
        );
        $st->execute([
            ':e' => $d['id_empresa'], ':ta' => self::TIPO_ASIENTO, ':n' => $d['nombre'],
            ':pal' => json_encode($d['palabras'], JSON_UNESCAPED_UNICODE), ':exc' => json_encode($d['excluir'], JSON_UNESCAPED_UNICODE),
            ':pat' => $d['patron'], ':patx' => $d['patron_excluir'], ':prov' => $d['id_proveedor'],
            ':prio' => $d['prioridad'], ':u' => $d['id_usuario'],
        ]);
        return (int) $st->fetchColumn();
    }

    public function update(int $id, int $idEmpresa, array $d): bool
    {
        $st = $this->db->prepare(
            "UPDATE reglas_palabra_clave
                SET nombre = :n, palabras = :pal::jsonb, excluir = :exc::jsonb, patron = :pat, patron_excluir = :patx,
                    id_proveedor = :prov, prioridad = :prio, updated_by = :u, updated_at = CURRENT_TIMESTAMP
              WHERE id = :id AND id_empresa = :e AND eliminado = false"
        );
        return $st->execute([
            ':n' => $d['nombre'], ':pal' => json_encode($d['palabras'], JSON_UNESCAPED_UNICODE),
            ':exc' => json_encode($d['excluir'], JSON_UNESCAPED_UNICODE), ':pat' => $d['patron'], ':patx' => $d['patron_excluir'],
            ':prov' => $d['id_proveedor'], ':prio' => $d['prioridad'], ':u' => $d['id_usuario'], ':id' => $id, ':e' => $idEmpresa,
        ]);
    }

    public function setEstado(int $id, int $idEmpresa, string $estado, int $idUsuario): bool
    {
        $st = $this->db->prepare("UPDATE reglas_palabra_clave SET estado = :s, updated_by = :u, updated_at = CURRENT_TIMESTAMP
                                   WHERE id = :id AND id_empresa = :e AND eliminado = false");
        return $st->execute([':s' => $estado, ':u' => $idUsuario, ':id' => $id, ':e' => $idEmpresa]);
    }

    /** Eliminación lógica de la regla y de sus cuentas (asientos_programados). Devuelve las cuentas quitadas. */
    public function eliminar(int $id, int $idEmpresa, int $idUsuario): int
    {
        $st = $this->db->prepare("UPDATE reglas_palabra_clave SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :u
                                   WHERE id = :id AND id_empresa = :e AND eliminado = false");
        $st->execute([':u' => $idUsuario, ':id' => $id, ':e' => $idEmpresa]);
        $st = $this->db->prepare("UPDATE asientos_programados SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :u
                                   WHERE id_empresa = :e AND tipo_referencia = 'palabra_clave' AND id_referencia = :id AND eliminado = false");
        $st->execute([':u' => $idUsuario, ':id' => $id, ':e' => $idEmpresa]);
        return $st->rowCount();
    }

    /**
     * Cuentas de compras de varias reglas: [id_regla => [id_asiento_tipo => 'código - nombre']]
     * (solo conceptos; el IVA por tarifa se ve en Personalizar).
     */
    public function getCuentas(int $idEmpresa, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $st = $this->db->prepare(
            "SELECT ap.id_referencia, ap.id_asiento_tipo, pc.codigo || ' - ' || pc.nombre AS cuenta
               FROM asientos_programados ap
               JOIN asientos_tipo at ON at.id = ap.id_asiento_tipo AND at.tipo_asiento = :ta
               JOIN plan_cuentas pc ON pc.id = ap.id_cuenta AND pc.id_empresa = ap.id_empresa
              WHERE ap.id_empresa = :e AND ap.eliminado = false AND ap.tipo_referencia = 'palabra_clave'
                AND ap.id_referencia = ANY(string_to_array(:ids, ',')::int[])
              ORDER BY ap.id"
        );
        $st->execute([':e' => $idEmpresa, ':ta' => self::TIPO_ASIENTO, ':ids' => implode(',', $ids)]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id_referencia']][(int) $r['id_asiento_tipo']] ??= (string) $r['cuenta'];
        }
        return $out;
    }

    /**
     * Líneas de compras y liquidaciones de la empresa (opcionalmente de un año), agrupadas por
     * (ítem, proveedor): SQL de un CTE con item, id_proveedor, norm (texto normalizado) y n (líneas).
     * Usa los marcadores con el prefijo $pfx para no repetir nombres en la consulta.
     */
    private function sqlLineas(int $idEmpresa, ?int $anio, array &$params, string $pfx): string
    {
        $partes = [];
        foreach ([['compras_cabecera', 'compras_detalle', 'id_compra'], ['liquidaciones_cabecera', 'liquidaciones_detalle', 'id_cabecera']] as $i => [$cab, $det, $fk]) {
            $params[":{$pfx}e{$i}"] = $idEmpresa;
            $filtroAnio = '';
            if ($anio !== null) {
                $params[":{$pfx}a{$i}"] = $anio;
                $filtroAnio = " AND EXTRACT(YEAR FROM c.fecha_emision) = :{$pfx}a{$i}";
            }
            $partes[] = "SELECT TRIM(d.descripcion) AS item, c.id_proveedor
                           FROM {$det} d JOIN {$cab} c ON c.id = d.{$fk}
                          WHERE c.id_empresa = :{$pfx}e{$i} AND c.eliminado = false
                            AND COALESCE(TRIM(d.descripcion), '') <> ''{$filtroAnio}";
        }
        return "SELECT l.item, l.id_proveedor, " . PalabraClave::sqlNormalizar('l.item') . " AS norm, COUNT(*) AS n
                  FROM (" . implode(' UNION ALL ', $partes) . ") l
                 GROUP BY l.item, l.id_proveedor";
    }

    /**
     * Cobertura y choques de todas las reglas activas: [id_regla => {lineas, items, proveedores,
     * lineas_perdidas, contra: [nombres]}]. Una regla «pierde» una línea cuando otra regla activa
     * también coincide y le gana (la de proveedor sobre la general; luego prioridad, luego la más antigua).
     */
    public function getCobertura(int $idEmpresa, ?int $anio): array
    {
        $params = [':e' => $idEmpresa, ':ta' => self::TIPO_ASIENTO];
        $lineas = $this->sqlLineas($idEmpresa, $anio, $params, 'l');
        $sql = "WITH par AS ({$lineas}),
                r AS (SELECT id, nombre, patron, patron_excluir, id_proveedor, prioridad FROM reglas_palabra_clave
                       WHERE id_empresa = :e AND tipo_asiento = :ta AND eliminado = false AND estado = 'activo'),
                m AS (SELECT par.item, par.id_proveedor, par.n, r.id, r.nombre, r.id_proveedor AS rprov, r.prioridad
                        FROM par JOIN r ON par.norm ~ r.patron
                                       AND (r.patron_excluir IS NULL OR NOT par.norm ~ r.patron_excluir)
                                       AND (r.id_proveedor IS NULL OR r.id_proveedor = par.id_proveedor)),
                g AS (SELECT m.*, first_value(m.id) OVER w AS ganador, first_value(m.nombre) OVER w AS ganador_nombre
                        FROM m WINDOW w AS (PARTITION BY m.item, m.id_proveedor ORDER BY (m.rprov IS NULL), m.prioridad, m.id))
                SELECT id, SUM(n) AS lineas, COUNT(DISTINCT item) AS items, COUNT(DISTINCT id_proveedor) AS proveedores,
                       COALESCE(SUM(n) FILTER (WHERE ganador <> id), 0) AS lineas_perdidas,
                       COALESCE(json_agg(DISTINCT ganador_nombre) FILTER (WHERE ganador <> id), '[]') AS contra
                  FROM g GROUP BY id";
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id']] = [
                'lineas' => (int) $r['lineas'], 'items' => (int) $r['items'], 'proveedores' => (int) $r['proveedores'],
                'lineas_perdidas' => (int) $r['lineas_perdidas'], 'contra' => json_decode((string) $r['contra'], true) ?: [],
            ];
        }
        return $out;
    }

    /**
     * Vista previa de una regla (nueva o en edición) sobre los ítems de la empresa: por ítem, cuántas
     * líneas coinciden y cuántas NO cambiarían por otra cosa:
     *  - excluido: lo quita una palabra de Excluir;
     *  - item_exacto: el ítem tiene regla propia (solo frena a una regla general);
     *  - lineas_otra/otra: otra regla activa le gana en esas líneas;
     *  - lineas_propio: su proveedor tiene cuentas propias (solo frena a una regla general).
     */
    public function vistaPrevia(int $idEmpresa, string $patron, ?string $patronExcluir, ?int $idProveedor, int $prioridad, int $idRegla, ?int $anio, int $max = 300): array
    {
        $params = [':e' => $idEmpresa, ':ta' => self::TIPO_ASIENTO, ':pat' => $patron, ':e2' => $idEmpresa, ':ta2' => self::TIPO_ASIENTO,
                   ':e3' => $idEmpresa, ':ta3' => self::TIPO_ASIENTO,
                   ':idr' => $idRegla, ':idr2' => $idRegla > 0 ? $idRegla : 2147483647, ':prio' => $prioridad, ':prio2' => $prioridad];
        $lineas = $this->sqlLineas($idEmpresa, $anio, $params, 'l');
        $condProv = '';
        if ($idProveedor !== null) {
            $condProv = ' AND par.id_proveedor = :prov';
            $params[':prov'] = $idProveedor;
        }
        $excl = 'false';
        if ($patronExcluir !== null) {
            $excl = 'c.norm ~ :patx';
            $params[':patx'] = $patronExcluir;
        }
        // Otra regla le gana a esta en la línea: la de proveedor a la general; entre iguales, menor
        // prioridad y, a igual prioridad, la más antigua (una regla nueva es la más reciente).
        $esGeneral = $idProveedor === null ? 'true' : 'false';
        $leGana = "((r.id_proveedor IS NOT NULL AND {$esGeneral})
                    OR ((r.id_proveedor IS NULL) = {$esGeneral}
                        AND (r.prioridad < :prio OR (r.prioridad = :prio2 AND r.id < :idr2))))";
        $sql = "WITH par AS ({$lineas}),
                c AS (SELECT par.* FROM par WHERE par.norm ~ :pat{$condProv})
                SELECT c.item, SUM(c.n) AS lineas, COUNT(DISTINCT c.id_proveedor) AS proveedores,
                       bool_or({$excl}) AS excluido,
                       bool_or(ie.existe) AS item_exacto,
                       COALESCE(SUM(c.n) FILTER (WHERE ot.id IS NOT NULL), 0) AS lineas_otra,
                       MAX(ot.nombre) AS otra,
                       COALESCE(SUM(c.n) FILTER (WHERE pp.existe), 0) AS lineas_propio
                  FROM c
                  LEFT JOIN LATERAL (
                        SELECT r.id, r.nombre FROM reglas_palabra_clave r
                         WHERE r.id_empresa = :e AND r.tipo_asiento = :ta AND r.eliminado = false AND r.estado = 'activo'
                           AND r.id <> :idr AND c.norm ~ r.patron
                           AND (r.patron_excluir IS NULL OR NOT c.norm ~ r.patron_excluir)
                           AND (r.id_proveedor IS NULL OR r.id_proveedor = c.id_proveedor)
                           AND {$leGana}
                         ORDER BY (r.id_proveedor IS NULL), r.prioridad, r.id LIMIT 1) ot ON true
                  LEFT JOIN LATERAL (
                        SELECT EXISTS (SELECT 1 FROM asientos_programados ap
                                         JOIN asientos_tipo at ON at.id = ap.id_asiento_tipo AND at.tipo_asiento = :ta2
                                        WHERE ap.id_empresa = :e2 AND ap.eliminado = false AND ap.tipo_referencia = 'item_compra'
                                          AND TRIM(ap.referencia_texto) = c.item) AS existe) ie ON true
                  LEFT JOIN LATERAL (
                        SELECT {$esGeneral} AND EXISTS (SELECT 1 FROM asientos_programados ap
                                         JOIN asientos_tipo at ON at.id = ap.id_asiento_tipo AND at.tipo_asiento = :ta3
                                        WHERE ap.id_empresa = :e3 AND ap.eliminado = false AND ap.tipo_referencia = 'proveedor'
                                          AND ap.id_referencia = c.id_proveedor) AS existe) pp ON true
                 GROUP BY c.item
                 ORDER BY SUM(c.n) DESC, c.item
                 LIMIT " . max(1, $max);
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return array_map(static fn(array $r): array => [
            'item' => (string) $r['item'], 'lineas' => (int) $r['lineas'], 'proveedores' => (int) $r['proveedores'],
            'excluido' => (bool) $r['excluido'], 'item_exacto' => (bool) $r['item_exacto'],
            'lineas_otra' => (int) $r['lineas_otra'], 'otra' => $r['otra'], 'lineas_propio' => (int) $r['lineas_propio'],
        ], $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Proveedores de una regla guardada: por proveedor, las líneas de compras y liquidaciones que
     * coinciden con sus palabras (sin las que quita Excluir, igual que la cobertura de la tabla) y en
     * cuántas se aplica o por qué no. Cada línea cae en un solo estado, en el orden del asiento:
     *  propio  → regla general y el proveedor tiene cuentas propias (mandan las del proveedor);
     *  item    → el ítem tiene regla de ítem exacto ($itemFrena);
     *  otra    → otra regla activa le gana (proveedor > prioridad > antigüedad);
     *  aplica  → la regla pone sus cuentas.
     * @return array<int,array{id_proveedor:?int, proveedor:string, identificacion:string, lineas:int, items:int,
     *         aplica:int, propio:int, item:int, otra:int, otras:string[], ejemplos:string[]}>
     */
    public function proveedoresDeRegla(int $idEmpresa, array $regla, bool $itemFrena, ?int $anio): array
    {
        $idRegla = (int) $regla['id'];
        $esGeneral = $regla['id_proveedor'] === null ? 'true' : 'false';
        $params = [':e' => $idEmpresa, ':ta' => self::TIPO_ASIENTO, ':pat' => (string) $regla['patron'],
                   ':e2' => $idEmpresa, ':ta2' => self::TIPO_ASIENTO, ':e3' => $idEmpresa, ':ta3' => self::TIPO_ASIENTO,
                   ':e4' => $idEmpresa, ':idr' => $idRegla, ':idr2' => $idRegla,
                   ':prio' => (int) $regla['prioridad'], ':prio2' => (int) $regla['prioridad']];
        $lineas = $this->sqlLineas($idEmpresa, $anio, $params, 'l');
        $cond = '';
        if ($regla['id_proveedor'] !== null) {
            $cond .= ' AND par.id_proveedor = :prov';
            $params[':prov'] = (int) $regla['id_proveedor'];
        }
        if (!empty($regla['patron_excluir'])) {
            $cond .= ' AND NOT par.norm ~ :patx';
            $params[':patx'] = (string) $regla['patron_excluir'];
        }
        $frena = $itemFrena ? 'true' : 'false';
        $leGana = "((r.id_proveedor IS NOT NULL AND {$esGeneral})
                    OR ((r.id_proveedor IS NULL) = {$esGeneral}
                        AND (r.prioridad < :prio OR (r.prioridad = :prio2 AND r.id < :idr2))))";
        $sql = "WITH par AS ({$lineas}),
                c AS (SELECT par.* FROM par WHERE par.norm ~ :pat{$cond}),
                s AS (
                    SELECT c.item, c.id_proveedor, c.n, ot.nombre AS otra,
                           CASE WHEN pp.existe THEN 'propio'
                                WHEN ie.existe AND {$frena} THEN 'item'
                                WHEN ot.id IS NOT NULL THEN 'otra'
                                ELSE 'aplica' END AS estado
                      FROM c
                      LEFT JOIN LATERAL (
                            SELECT r.id, r.nombre FROM reglas_palabra_clave r
                             WHERE r.id_empresa = :e AND r.tipo_asiento = :ta AND r.eliminado = false AND r.estado = 'activo'
                               AND r.id <> :idr AND c.norm ~ r.patron
                               AND (r.patron_excluir IS NULL OR NOT c.norm ~ r.patron_excluir)
                               AND (r.id_proveedor IS NULL OR r.id_proveedor = c.id_proveedor)
                               AND {$leGana}
                             ORDER BY (r.id_proveedor IS NULL), r.prioridad, r.id LIMIT 1) ot ON true
                      LEFT JOIN LATERAL (
                            SELECT EXISTS (SELECT 1 FROM asientos_programados ap
                                             JOIN asientos_tipo at ON at.id = ap.id_asiento_tipo AND at.tipo_asiento = :ta2
                                            WHERE ap.id_empresa = :e2 AND ap.eliminado = false AND ap.tipo_referencia = 'item_compra'
                                              AND TRIM(ap.referencia_texto) = c.item) AS existe) ie ON true
                      LEFT JOIN LATERAL (
                            SELECT {$esGeneral} AND EXISTS (SELECT 1 FROM asientos_programados ap
                                             JOIN asientos_tipo at ON at.id = ap.id_asiento_tipo AND at.tipo_asiento = :ta3
                                            WHERE ap.id_empresa = :e3 AND ap.eliminado = false AND ap.tipo_referencia = 'proveedor'
                                              AND ap.id_asiento_tipo > 0 AND ap.id_referencia = c.id_proveedor) AS existe) pp ON true)
                SELECT s.id_proveedor, COALESCE(p.razon_social, '') AS proveedor, COALESCE(p.identificacion, '') AS identificacion,
                       SUM(s.n) AS lineas, COUNT(*) AS items,
                       COALESCE(SUM(s.n) FILTER (WHERE s.estado = 'aplica'), 0) AS aplica,
                       COALESCE(SUM(s.n) FILTER (WHERE s.estado = 'propio'), 0) AS propio,
                       COALESCE(SUM(s.n) FILTER (WHERE s.estado = 'item'), 0) AS item,
                       COALESCE(SUM(s.n) FILTER (WHERE s.estado = 'otra'), 0) AS otra,
                       COALESCE(to_json(array_agg(DISTINCT s.otra) FILTER (WHERE s.estado = 'otra')), '[]') AS otras,
                       to_json((array_agg(s.item ORDER BY s.n DESC, s.item))[1:3]) AS ejemplos
                  FROM s
                  LEFT JOIN proveedores p ON p.id = s.id_proveedor AND p.id_empresa = :e4
                 GROUP BY s.id_proveedor, p.razon_social, p.identificacion
                 ORDER BY SUM(s.n) DESC, p.razon_social";
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return array_map(static fn(array $r): array => [
            'id_proveedor' => $r['id_proveedor'] !== null ? (int) $r['id_proveedor'] : null,
            'proveedor' => (string) $r['proveedor'], 'identificacion' => (string) $r['identificacion'],
            'lineas' => (int) $r['lineas'], 'items' => (int) $r['items'], 'aplica' => (int) $r['aplica'],
            'propio' => (int) $r['propio'], 'item' => (int) $r['item'], 'otra' => (int) $r['otra'],
            'otras' => json_decode((string) $r['otras'], true) ?: [], 'ejemplos' => json_decode((string) $r['ejemplos'], true) ?: [],
        ], $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Compras y liquidaciones de compra ya contabilizadas con al menos una línea que la regla toma
     * (sus palabras, sin Excluir y, si la regla es de un proveedor, solo de ese proveedor). Para
     * «Aplicar a compras ya contabilizadas». Trae lo necesario para decidir si se pueden rehacer:
     * asiento vivo, editado a mano, período cerrado y migrado (mapa de la migración o asiento que no
     * es del propio documento).
     * @return array<int,array{origen:string,id:int,numero:string,fecha:string,id_proveedor:?int,proveedor:string,
     *         lineas:int,id_asiento:int,asiento:string,vivo:bool,editado:bool,cerrado:bool,migrado:bool}>
     */
    public function documentosDeRegla(int $idEmpresa, array $regla, ?int $anio): array
    {
        $params = [':e' => $idEmpresa, ':e2' => $idEmpresa, ':e3' => $idEmpresa, ':e4' => $idEmpresa];
        $partes = [];
        $defs = [
            ['compra', 'compras_cabecera', 'compras_detalle', 'id_compra',
             "c.establecimiento_prov || '-' || c.punto_emision_prov || '-' || c.secuencial_prov",
             "COALESCE(c.estado, '') NOT IN ('anulado', 'pendiente_aprobacion', 'rechazada')", 'compras'],
            ['liquidacion_compra', 'liquidaciones_cabecera', 'liquidaciones_detalle', 'id_cabecera',
             "c.establecimiento || '-' || c.punto_emision || '-' || c.secuencial",
             "c.estado IN ('autorizado', 'contabilizado')", 'liquidaciones'],
        ];
        $hayMapa = $this->db->query("SELECT to_regclass('migracion_mysql_map') IS NOT NULL")->fetchColumn();
        $hayMapa = $hayMapa === true || $hayMapa === 't' || $hayMapa === 1 || $hayMapa === '1';
        foreach ($defs as $i => [$origen, $cab, $det, $fk, $numero, $estado, $entMig]) {
            $params[":de{$i}"] = $idEmpresa;
            $params[":pat{$i}"] = (string) $regla['patron'];
            $cond = '';
            if ($anio !== null) {
                $params[":an{$i}"] = $anio;
                $cond .= " AND EXTRACT(YEAR FROM c.fecha_emision) = :an{$i}";
            }
            if ($regla['id_proveedor'] !== null) {
                $params[":pv{$i}"] = (int) $regla['id_proveedor'];
                $cond .= " AND c.id_proveedor = :pv{$i}";
            }
            $norm = PalabraClave::sqlNormalizar('d.descripcion');
            if (!empty($regla['patron_excluir'])) {
                $params[":px{$i}"] = (string) $regla['patron_excluir'];
                $cond .= " AND NOT {$norm} ~ :px{$i}";
            }
            $mig = 'false';
            if ($hayMapa) {
                $params[":me{$i}"] = $idEmpresa;
                $mig = "EXISTS (SELECT 1 FROM migracion_mysql_map mm WHERE mm.entidad = '{$entMig}' AND mm.id_destino = c.id
                                   AND (mm.id_empresa = :me{$i} OR mm.id_empresa IS NULL))";
            }
            $partes[] = "SELECT '{$origen}' AS origen, c.id, c.fecha_emision, {$numero} AS numero, c.id_proveedor,
                                c.id_asiento_contable AS id_asiento, COUNT(*) AS lineas, {$mig} AS migrado_mapa
                           FROM {$det} d JOIN {$cab} c ON c.id = d.{$fk}
                          WHERE c.id_empresa = :de{$i} AND c.eliminado = false AND {$estado}
                            AND COALESCE(c.id_asiento_contable, 0) > 0
                            AND {$norm} ~ :pat{$i}{$cond}
                          GROUP BY c.id";
        }
        $sql = "WITH d AS (" . implode(' UNION ALL ', $partes) . ")
                SELECT d.origen, d.id, d.fecha_emision, d.numero, d.id_proveedor, d.lineas, d.id_asiento,
                       COALESCE(p.razon_social, '') AS proveedor,
                       COALESCE(a.numero_comprobante, '') AS asiento,
                       (a.id IS NOT NULL) AS vivo,
                       COALESCE(a.editado_manual, false) AS editado,
                       EXISTS (SELECT 1 FROM periodos_contables pc
                                WHERE pc.id_empresa = :e3 AND pc.eliminado = false AND pc.status = 0
                                  AND COALESCE(a.fecha_asiento, d.fecha_emision)::date BETWEEN pc.fecha_inicial AND pc.fecha_final) AS cerrado,
                       (d.migrado_mapa OR (a.id IS NOT NULL AND COALESCE(a.modulo_origen, '') <> d.origen)) AS migrado,
                       -- Rehacer actualiza el asiento que encuentra AsientoContableRepository::getAsientoPorOrigen()
                       -- (el más reciente del documento, en el ambiente ACTUAL de la empresa). Si no es el
                       -- enlazado (otro ambiente o asientos duplicados), se crearía uno nuevo: se deja.
                       (a.id IS NOT NULL AND g.id IS DISTINCT FROM a.id) AS otro_asiento
                  FROM d
                  LEFT JOIN asientos_contables_cabecera a ON a.id = d.id_asiento AND a.id_empresa = :e
                       AND a.eliminado = false AND a.estado <> 'anulado'
                  LEFT JOIN LATERAL (
                        SELECT x.id FROM asientos_contables_cabecera x
                         WHERE x.modulo_origen = d.origen AND x.id_referencia_origen = d.id AND x.id_empresa = :e4
                           AND x.eliminado = false AND x.estado <> 'anulado'
                           AND x.tipo_ambiente = (SELECT CAST(em.tipo_ambiente AS VARCHAR(1)) FROM empresas em WHERE em.id = :e5)
                         ORDER BY x.id DESC LIMIT 1) g ON true
                  LEFT JOIN proveedores p ON p.id = d.id_proveedor AND p.id_empresa = :e2
                 ORDER BY d.fecha_emision DESC, d.id DESC";
        $params[':e5'] = $idEmpresa;
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $b = static fn($v): bool => $v === true || $v === 't' || $v === 1 || $v === '1';
        return array_map(static fn(array $r): array => [
            'origen' => (string) $r['origen'], 'id' => (int) $r['id'], 'numero' => (string) $r['numero'],
            'fecha' => substr((string) $r['fecha_emision'], 0, 10),
            'id_proveedor' => $r['id_proveedor'] !== null ? (int) $r['id_proveedor'] : null, 'proveedor' => (string) $r['proveedor'],
            'lineas' => (int) $r['lineas'], 'id_asiento' => (int) $r['id_asiento'], 'asiento' => (string) $r['asiento'],
            'vivo' => $b($r['vivo']), 'editado' => $b($r['editado']), 'cerrado' => $b($r['cerrado']), 'migrado' => $b($r['migrado']),
            'otro_asiento' => $b($r['otro_asiento']),
        ], $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Detalle vivo de varios asientos de la empresa, sumado por cuenta:
     * [id_asiento => [id_cuenta => ['debe' => x, 'haber' => y]]].
     */
    public function detalleAsientosPorCuenta(int $idEmpresa, array $idsAsiento): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsAsiento))));
        if (!$ids) {
            return [];
        }
        $st = $this->db->prepare(
            "SELECT d.id_asiento, d.id_cuenta_contable, SUM(d.debe) AS debe, SUM(d.haber) AS haber
               FROM asientos_contables_detalle d
              WHERE d.id_empresa = :e AND d.eliminado = false AND d.id_asiento = ANY(string_to_array(:ids, ',')::int[])
              GROUP BY d.id_asiento, d.id_cuenta_contable"
        );
        $st->execute([':e' => $idEmpresa, ':ids' => implode(',', $ids)]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id_asiento']][(int) $r['id_cuenta_contable']] = ['debe' => round((float) $r['debe'], 2), 'haber' => round((float) $r['haber'], 2)];
        }
        return $out;
    }

    /** Código y nombre de cuentas de la empresa: [id => 'código - nombre']. */
    public function nombresCuentas(int $idEmpresa, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $st = $this->db->prepare("SELECT id, codigo || ' - ' || nombre FROM plan_cuentas
                                   WHERE id_empresa = :e AND id = ANY(string_to_array(:ids, ',')::int[])");
        $st->execute([':e' => $idEmpresa, ':ids' => implode(',', $ids)]);
        return array_map('strval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * Para la tabla de Ítems de compra: qué regla GENERAL (sin proveedor) activa le tocaría a cada
     * texto, según el orden de prioridad. [texto => {id, nombre}]
     */
    public function reglaGeneralDeTextos(int $idEmpresa, array $textos): array
    {
        $textos = array_values(array_unique(array_filter(array_map(fn($t) => trim((string) $t), $textos), 'strlen')));
        if (!$textos) {
            return [];
        }
        $st = $this->db->prepare(
            "SELECT t.item, w.id, w.nombre
               FROM jsonb_array_elements_text(:t::jsonb) AS t(item)
               CROSS JOIN LATERAL (
                    SELECT r.id, r.nombre FROM reglas_palabra_clave r
                     WHERE r.id_empresa = :e AND r.tipo_asiento = :ta AND r.eliminado = false AND r.estado = 'activo'
                       AND r.id_proveedor IS NULL
                       AND " . PalabraClave::sqlNormalizar('t.item') . " ~ r.patron
                       AND (r.patron_excluir IS NULL OR NOT " . PalabraClave::sqlNormalizar('t.item') . " ~ r.patron_excluir)
                     ORDER BY r.prioridad, r.id LIMIT 1) w"
        );
        $st->execute([':t' => json_encode($textos, JSON_UNESCAPED_UNICODE), ':e' => $idEmpresa, ':ta' => self::TIPO_ASIENTO]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(string) $r['item']] = ['id' => (int) $r['id'], 'nombre' => (string) $r['nombre']];
        }
        return $out;
    }

    // ── Fase 2: sugerencias de palabras y alta desde el aviso ──────────────────────────────────

    /**
     * Palabras que se repiten en líneas que HOY van a la General o quedan sin cuenta: sin ítem
     * configurado, sin regla por palabra clave que las tome y de proveedores sin cuentas propias.
     * [palabra => {items, proveedores, lineas, ejemplos[]}] con al menos $min ítems distintos,
     * sin las que están en más del $maxPct de los ítems de la empresa (demasiado generales).
     */
    public function palabrasFrecuentes(int $idEmpresa, ?int $anio, int $min = 3, float $maxPct = 0.15, int $limite = 80): array
    {
        $params = [":e" => $idEmpresa, ":ta" => self::TIPO_ASIENTO, ":e2" => $idEmpresa, ":ta2" => self::TIPO_ASIENTO,
                   ":e3" => $idEmpresa, ":ta3" => self::TIPO_ASIENTO, ":min" => max(1, $min), ":pct" => $maxPct];
        $lineas = $this->sqlLineas($idEmpresa, $anio, $params, "l");
        $sql = "WITH par AS ({$lineas}),
                tot AS (SELECT COUNT(DISTINCT item) AS n FROM par),
                libre AS (
                    SELECT par.* FROM par
                     WHERE NOT EXISTS (SELECT 1 FROM asientos_programados ap
                                         JOIN asientos_tipo at ON at.id = ap.id_asiento_tipo AND at.tipo_asiento = :ta
                                        WHERE ap.id_empresa = :e AND ap.eliminado = false AND ap.tipo_referencia = 'item_compra'
                                          AND TRIM(ap.referencia_texto) = par.item)
                       AND NOT EXISTS (SELECT 1 FROM asientos_programados ap
                                         JOIN asientos_tipo at ON at.id = ap.id_asiento_tipo AND at.tipo_asiento = :ta2
                                        WHERE ap.id_empresa = :e2 AND ap.eliminado = false AND ap.tipo_referencia = 'proveedor'
                                          AND ap.id_referencia = par.id_proveedor)
                       AND NOT EXISTS (SELECT 1 FROM reglas_palabra_clave r
                                        WHERE r.id_empresa = :e3 AND r.tipo_asiento = :ta3 AND r.eliminado = false AND r.estado = 'activo'
                                          AND par.norm ~ r.patron
                                          AND (r.patron_excluir IS NULL OR NOT par.norm ~ r.patron_excluir)
                                          AND (r.id_proveedor IS NULL OR r.id_proveedor = par.id_proveedor))),
                t AS (SELECT DISTINCT libre.item, libre.id_proveedor, libre.n, w
                        FROM libre, regexp_split_to_table(libre.norm, '[^a-z0-9]+') AS w
                       WHERE " . PalabraClave::sqlPalabraSugerible("w") . "),
                todas AS (SELECT w, COUNT(DISTINCT par.item) AS items_empresa
                            FROM par, regexp_split_to_table(par.norm, '[^a-z0-9]+') AS w
                           WHERE w IN (SELECT w FROM t) GROUP BY w)
                SELECT t.w, COUNT(DISTINCT t.item) AS items, COUNT(DISTINCT t.id_proveedor) AS proveedores, SUM(t.n) AS lineas,
                       to_json((array_agg(DISTINCT t.item))[1:3]) AS ejemplos
                  FROM t JOIN todas ON todas.w = t.w CROSS JOIN tot
                 WHERE todas.items_empresa <= GREATEST(10, tot.n * CAST(:pct AS numeric))
                 GROUP BY t.w
                HAVING COUNT(DISTINCT t.item) >= :min
                 ORDER BY SUM(t.n) DESC, t.w
                 LIMIT " . max(1, $limite);
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(string) $r["w"]] = [
                "items" => (int) $r["items"], "proveedores" => (int) $r["proveedores"], "lineas" => (int) $r["lineas"],
                "ejemplos" => json_decode((string) $r["ejemplos"], true) ?: [],
            ];
        }
        return $out;
    }

    /**
     * Qué cuenta de Subtotal «le corresponde» a las líneas con cada palabra, según la propia
     * empresa: el ítem configurado, si no la cuenta propia del proveedor y, si no, el asiento ya
     * contabilizado de la compra cuando tiene UNA sola cuenta de costo/gasto (clases 5/6) al Debe.
     * [palabra => {total: líneas con evidencia, cuentas: [id_cuenta => líneas]}]
     */
    public function evidenciaCuentas(int $idEmpresa, array $palabras, int $idSubtotal, ?int $anio): array
    {
        $palabras = array_values(array_unique(array_filter(array_map("strval", $palabras))));
        $patron = PalabraClave::patronSql($palabras);
        if ($patron === null || $idSubtotal <= 0) {
            return [];
        }
        $params = [":w" => "{" . implode(",", $palabras) . "}", ":e" => $idEmpresa, ":e2" => $idEmpresa, ":e3" => $idEmpresa,
                   ":sub" => $idSubtotal, ":sub2" => $idSubtotal];
        $partes = [];
        foreach ([["compras_cabecera", "compras_detalle", "id_compra"], ["liquidaciones_cabecera", "liquidaciones_detalle", "id_cabecera"]] as $i => [$cab, $det, $fk]) {
            $params[":le{$i}"] = $idEmpresa;
            $params[":lp{$i}"] = $patron;
            $filtroAnio = "";
            if ($anio !== null) {
                $params[":la{$i}"] = $anio;
                $filtroAnio = " AND EXTRACT(YEAR FROM c.fecha_emision) = :la{$i}";
            }
            $norm = PalabraClave::sqlNormalizar("d.descripcion");
            $partes[] = "SELECT TRIM(d.descripcion) AS item, c.id_proveedor, c.id_asiento_contable AS ida, {$norm} AS norm
                           FROM {$det} d JOIN {$cab} c ON c.id = d.{$fk}
                          WHERE c.id_empresa = :le{$i} AND c.eliminado = false AND {$norm} ~ :lp{$i}{$filtroAnio}";
        }
        $sql = "WITH lin AS (" . implode(" UNION ALL ", $partes) . "),
                uno AS (SELECT ad.id_asiento, MIN(ad.id_cuenta_contable) AS cta
                          FROM asientos_contables_detalle ad
                          JOIN asientos_contables_cabecera ac ON ac.id = ad.id_asiento AND ac.eliminado = false AND ac.estado <> 'anulado'
                          JOIN plan_cuentas pc ON pc.id = ad.id_cuenta_contable
                         WHERE ad.id_empresa = :e AND ad.eliminado = false AND ad.debe > 0 AND LEFT(pc.codigo, 1) IN ('5', '6')
                           AND ad.id_asiento IN (SELECT ida FROM lin WHERE ida IS NOT NULL)
                         GROUP BY ad.id_asiento HAVING COUNT(DISTINCT ad.id_cuenta_contable) = 1),
                ev AS (SELECT w.w, COALESCE(ai.id_cuenta, apv.id_cuenta, u.cta) AS cta
                         FROM lin
                         JOIN unnest(CAST(:w AS text[])) AS w(w) ON lin.norm ~ ('\\m' || w.w || '\\M')
                         LEFT JOIN LATERAL (SELECT ap.id_cuenta FROM asientos_programados ap
                                             WHERE ap.id_empresa = :e2 AND ap.eliminado = false AND ap.tipo_referencia = 'item_compra'
                                               AND ap.id_asiento_tipo = :sub AND TRIM(ap.referencia_texto) = lin.item
                                             ORDER BY ap.id LIMIT 1) ai ON true
                         LEFT JOIN LATERAL (SELECT ap.id_cuenta FROM asientos_programados ap
                                             WHERE ap.id_empresa = :e3 AND ap.eliminado = false AND ap.tipo_referencia = 'proveedor'
                                               AND ap.id_asiento_tipo = :sub2 AND ap.id_referencia = lin.id_proveedor
                                             ORDER BY ap.id LIMIT 1) apv ON true
                         LEFT JOIN uno u ON u.id_asiento = lin.ida)
                SELECT w, cta, COUNT(*) AS lineas FROM ev WHERE cta IS NOT NULL GROUP BY w, cta";
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $w = (string) $r["w"];
            $out[$w] ??= ["total" => 0, "cuentas" => []];
            $out[$w]["total"] += (int) $r["lineas"];
            $out[$w]["cuentas"][(int) $r["cta"]] = (int) $r["lineas"];
        }
        return $out;
    }

    /**
     * Regla activa general cuyo ÚNICO criterio es esa palabra (sin Excluir): la que se reutiliza
     * al crear desde el aviso, para que un reintento no cree otra igual.
     */
    public function reglaDePalabraUnica(int $idEmpresa, string $palabra): ?array
    {
        $st = $this->db->prepare(
            "SELECT id FROM reglas_palabra_clave
              WHERE id_empresa = :e AND tipo_asiento = :ta AND eliminado = false AND estado = 'activo'
                AND id_proveedor IS NULL AND patron_excluir IS NULL AND patron = :p
              ORDER BY id LIMIT 1"
        );
        $st->execute([":e" => $idEmpresa, ":ta" => self::TIPO_ASIENTO, ":p" => PalabraClave::patronSql([$palabra])]);
        $id = $st->fetchColumn();
        return $id === false ? null : $this->getById($idEmpresa, (int) $id);
    }
}
