<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\PalabraClave;
use App\repositories\BaseRepository;
use PDO;

/**
 * Lecturas para rehacer, con la configuración contable de hoy, el asiento de compras y
 * liquidaciones de compra ya contabilizadas. Lo usan:
 *  - «Aplicar a compras ya contabilizadas» de una regla por palabra clave (AplicarReglaPalabraClaveService).
 *  - «Aplicar a documentos ya contabilizados» de la pestaña Contable del proveedor
 *    (AplicarConfiguracionProveedorService).
 * El motor común es RehacerAsientosComprasService.
 */
class RehacerAsientosComprasRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('asientos_contables_cabecera');
    }

    /**
     * Compras y liquidaciones de compra ya contabilizadas (con asiento enlazado), con lo necesario
     * para decidir si se pueden rehacer: asiento vivo, editado a mano, período cerrado, migrado
     * (mapa de la migración o asiento que no es del propio documento) y otro_asiento (el asiento
     * enlazado no es el que encontraría el guardado: otro ambiente o duplicado).
     *
     * Filtros ($f), todos opcionales:
     *  - patron / patron_excluir: expresiones sobre la descripción normalizada de la línea
     *    (con patron solo entran documentos con alguna línea que lo cumpla; `lineas` cuenta esas).
     *  - id_proveedor, anio, desde, hasta (fecha de emisión, 'Y-m-d').
     *
     * @return array<int,array{origen:string,id:int,numero:string,fecha:string,id_proveedor:?int,proveedor:string,
     *         lineas:int,id_asiento:int,asiento:string,vivo:bool,editado:bool,cerrado:bool,migrado:bool,otro_asiento:bool}>
     */
    public function documentos(int $idEmpresa, array $f): array
    {
        $params = [':e' => $idEmpresa, ':e2' => $idEmpresa, ':e3' => $idEmpresa, ':e4' => $idEmpresa, ':e5' => $idEmpresa];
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
        $norm = PalabraClave::sqlNormalizar('d.descripcion');
        foreach ($defs as $i => [$origen, $cab, $det, $fk, $numero, $estado, $entMig]) {
            $params[":de{$i}"] = $idEmpresa;
            $cond = '';
            if (($f['patron'] ?? '') !== '') {
                $params[":pat{$i}"] = (string) $f['patron'];
                $cond .= " AND {$norm} ~ :pat{$i}";
            }
            if (($f['patron_excluir'] ?? '') !== '') {
                $params[":px{$i}"] = (string) $f['patron_excluir'];
                $cond .= " AND NOT {$norm} ~ :px{$i}";
            }
            if (isset($f['anio']) && $f['anio'] !== null) {
                $params[":an{$i}"] = (int) $f['anio'];
                $cond .= " AND EXTRACT(YEAR FROM c.fecha_emision) = :an{$i}";
            }
            if (isset($f['id_proveedor']) && $f['id_proveedor'] !== null) {
                $params[":pv{$i}"] = (int) $f['id_proveedor'];
                $cond .= " AND c.id_proveedor = :pv{$i}";
            }
            if (!empty($f['desde'])) {
                $params[":fd{$i}"] = (string) $f['desde'];
                $cond .= " AND c.fecha_emision::date >= :fd{$i}";
            }
            if (!empty($f['hasta'])) {
                $params[":fh{$i}"] = (string) $f['hasta'];
                $cond .= " AND c.fecha_emision::date <= :fh{$i}";
            }
            $mig = 'false';
            if ($hayMapa) {
                $params[":me{$i}"] = $idEmpresa;
                $mig = "EXISTS (SELECT 1 FROM migracion_mysql_map mm WHERE mm.entidad = '{$entMig}' AND mm.id_destino = c.id
                                   AND (mm.id_empresa = :me{$i} OR mm.id_empresa IS NULL))";
            }
            // LEFT JOIN: sin patrón entra también un documento sin líneas de detalle.
            $partes[] = "SELECT '{$origen}' AS origen, c.id, c.fecha_emision, {$numero} AS numero, c.id_proveedor,
                                c.id_asiento_contable AS id_asiento, COUNT(d.id) AS lineas, {$mig} AS migrado_mapa
                           FROM {$cab} c LEFT JOIN {$det} d ON d.{$fk} = c.id
                          WHERE c.id_empresa = :de{$i} AND c.eliminado = false AND {$estado}
                            AND COALESCE(c.id_asiento_contable, 0) > 0{$cond}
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

    /** Razón social de un proveedor de la empresa (no eliminado), o null. */
    public function getNombreProveedor(int $idEmpresa, int $idProveedor): ?string
    {
        $st = $this->db->prepare("SELECT razon_social FROM proveedores WHERE id = :id AND id_empresa = :e AND eliminado = false");
        $st->execute([':id' => $idProveedor, ':e' => $idEmpresa]);
        $v = $st->fetchColumn();
        return $v === false ? null : (string) $v;
    }
}
