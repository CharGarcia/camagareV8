<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\core\Database;

/**
 * Documentos sin asiento contable que la detección de «asientos pendientes» deja fuera a
 * propósito, para que no queden sin contabilizar en silencio:
 *
 *  - Documentos MIGRADOS cuyo asiento del sistema anterior SÍ está en la base pero quedó sin
 *    enlazar (id_asiento_contable vacío). La detección no los genera (duplicaría el asiento), así
 *    que nadie los veía: el cuadre los mostraba como «Documento sin asiento». Caso real
 *    (17-12-2026): 85 facturas de dos empresas migradas en una segunda pasada.
 *  - Facturas, notas de crédito y notas de débito de venta en BORRADOR: no se contabilizan hasta
 *    autorizarlas, pero ya suman en Cuentas por Cobrar.
 */
class DocumentosSinAsientoRepository
{
    /**
     * Módulos migrados que se contabilizaban en el sistema anterior. 'prefijo' es el del diario
     * migrado (SincronizadorAsientosService::PREFIJO_DIARIO_MIGRACION); 'total' la columna que se
     * compara con el Debe del asiento. Retenciones en venta no tiene total: no se enlaza sola.
     * Todos los valores son literales del código (seguros de interpolar).
     */
    public const MIGRADOS = [
        'facturas'           => ['tabla' => 'ventas_cabecera',           'prefijo' => 'FAC', 'total' => 'importe_total',  'nombre' => 'Facturas de Venta',     'numero' => "d.establecimiento || '-' || d.punto_emision || '-' || d.secuencial"],
        'recibos'            => ['tabla' => 'recibos_venta_cabecera',    'prefijo' => 'REC', 'total' => 'importe_total',  'nombre' => 'Recibos de Venta',      'numero' => "d.establecimiento || '-' || d.punto_emision || '-' || d.secuencial"],
        'notas_credito'      => ['tabla' => 'notas_credito_cabecera',    'prefijo' => 'NCV', 'total' => 'importe_total',  'nombre' => 'Notas de Crédito',      'numero' => "d.establecimiento || '-' || d.punto_emision || '-' || d.secuencial"],
        'compras'            => ['tabla' => 'compras_cabecera',          'prefijo' => 'COM', 'total' => 'importe_total',  'nombre' => 'Compras',               'numero' => "d.establecimiento_prov || '-' || d.punto_emision_prov || '-' || d.secuencial_prov"],
        'ingresos'           => ['tabla' => 'ingresos_cabecera',         'prefijo' => 'ING', 'total' => 'monto_total',    'nombre' => 'Ingresos',              'numero' => "d.establecimiento || '-' || d.punto_emision || '-' || d.secuencial"],
        'egresos'            => ['tabla' => 'egresos_cabecera',          'prefijo' => 'EGR', 'total' => 'monto_total',    'nombre' => 'Egresos',               'numero' => "d.establecimiento || '-' || d.punto_emision || '-' || d.secuencial"],
        'retenciones_compra' => ['tabla' => 'retencion_compra_cabecera', 'prefijo' => 'RET', 'total' => 'total_retenido', 'nombre' => 'Retenciones en Compra', 'numero' => "d.establecimiento || '-' || d.punto_emision || '-' || d.secuencial"],
    ];

    /** Documentos de venta que suman en Cuentas por Cobrar y pueden quedar en borrador. */
    public const BORRADORES = [
        'Facturas de Venta' => 'ventas_cabecera',
        'Notas de Crédito'  => 'notas_credito_cabecera',
        'Notas de Débito'   => 'nota_debito_cabecera',
    ];

    private \PDO $db;

    public function __construct(?\PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /** ¿Existe el mapa de la migración? Sin él no hay migrados que revisar. */
    public function hayMapaMigracion(): bool
    {
        try {
            return (bool) $this->db->query("SELECT to_regclass('public.migracion_mysql_map')")->fetchColumn();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Documentos migrados de la empresa cuyo asiento del sistema anterior está en la base pero sin
     * enlazar. 'resultado': 'ok' (asiento vivo, misma empresa, mismo valor ±0,05 y sin otro
     * documento del módulo enlazado), 'valor' (el valor no coincide) o 'ocupado' (asiento anulado
     * o ya enlazado a otro documento). Sin borradores ni anulados.
     *
     * @return array<int,array{entidad:string,id:int,numero:string,id_asiento:int,resultado:string}>
     */
    public function migradosSinEnlazar(int $idEmpresa, string $entidad): array
    {
        $m = self::MIGRADOS[$entidad] ?? null;
        if ($m === null || !$this->hayMapaMigracion()) {
            return [];
        }
        $sql = "SELECT d.id, {$m['numero']} AS numero, a.id AS id_asiento,
                       CASE
                           WHEN a.eliminado OR a.estado = 'anulado' OR a.id_empresa <> d.id_empresa THEN 'ocupado'
                           WHEN EXISTS (SELECT 1 FROM {$m['tabla']} o
                                         WHERE o.id_asiento_contable = a.id AND o.id <> d.id AND o.eliminado = FALSE) THEN 'ocupado'
                           WHEN ABS(a.total_debe - COALESCE(d.{$m['total']}, 0)) > 0.05 THEN 'valor'
                           ELSE 'ok'
                       END AS resultado
                  FROM {$m['tabla']} d
                  JOIN migracion_mysql_map mm ON mm.entidad = :ent AND mm.id_destino = d.id
                                             AND mm.id_empresa = d.id_empresa AND mm.vinculado IS NOT TRUE
                  JOIN migracion_mysql_map mc ON mc.id_empresa = d.id_empresa AND mc.entidad = 'contabilidad'
                                             AND mc.clave_natural = :pre || mm.id_origen
                  JOIN asientos_contables_cabecera a ON a.id = mc.id_destino
                 WHERE d.id_empresa = :e
                   AND d.eliminado = FALSE
                   AND d.id_asiento_contable IS NULL
                   AND COALESCE(LOWER(d.estado::TEXT), '') NOT LIKE 'anulad%'
                   AND COALESCE(LOWER(d.estado::TEXT), '') NOT IN ('borrador', 'en_revision')
                 ORDER BY d.id";
        try {
            $st = $this->db->prepare($sql);
            $st->execute([':ent' => $entidad, ':pre' => $m['prefijo'], ':e' => $idEmpresa]);
            $out = [];
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $out[] = [
                    'entidad'    => $entidad,
                    'id'         => (int) $r['id'],
                    'numero'     => (string) ($r['numero'] ?? ''),
                    'id_asiento' => (int) $r['id_asiento'],
                    'resultado'  => (string) $r['resultado'],
                ];
            }
            return $out;
        } catch (\Throwable $e) {
            return []; // tabla o columna inexistente en esta base: se omite
        }
    }

    /** Cuántos documentos migrados de la empresa se pueden enlazar solos (resultado 'ok'). */
    public function contarEnlazables(int $idEmpresa): int
    {
        $n = 0;
        foreach (array_keys(self::MIGRADOS) as $entidad) {
            foreach ($this->migradosSinEnlazar($idEmpresa, $entidad) as $r) {
                if ($r['resultado'] === 'ok') {
                    $n++;
                }
            }
        }
        return $n;
    }

    /**
     * Enlaza UN documento con su asiento. Solo si sigue sin asiento y el asiento sigue libre (lo
     * repite la condición del UPDATE, por si otro proceso lo enlazó entre la lectura y aquí).
     */
    public function enlazar(string $entidad, int $idEmpresa, int $idDocumento, int $idAsiento, int $idUsuario): bool
    {
        $m = self::MIGRADOS[$entidad] ?? null;
        if ($m === null) {
            return false;
        }
        $st = $this->db->prepare(
            "UPDATE {$m['tabla']} d
                SET id_asiento_contable = :a, updated_at = NOW(), updated_by = :u
              WHERE d.id = :id AND d.id_empresa = :e AND d.eliminado = FALSE
                AND d.id_asiento_contable IS NULL
                AND NOT EXISTS (SELECT 1 FROM {$m['tabla']} o
                                 WHERE o.id_asiento_contable = :a2 AND o.id <> d.id AND o.eliminado = FALSE)"
        );
        $st->execute([':a' => $idAsiento, ':a2' => $idAsiento, ':u' => $idUsuario, ':id' => $idDocumento, ':e' => $idEmpresa]);
        return $st->rowCount() === 1;
    }

    /**
     * Asientos vivos del rango cuyas líneas NO cuadran (suma del Debe ≠ suma del Haber), del
     * ambiente actual de la empresa. Hoy el sistema no deja grabar uno así, pero pueden venir de
     * la migración o de antes de esa validación, y descuadran el balance sin que nada lo diga.
     *
     * @return array{total:int, muestra:array<int,array{id:int,numero:string,fecha:string,debe:float,haber:float}>}
     */
    public function asientosDescuadradosEnRango(int $idEmpresa, string $desde, string $hasta, int $muestra = 5): array
    {
        $sql = "WITH s AS (
                    SELECT c.id, c.numero_comprobante, c.fecha_asiento,
                           COALESCE(SUM(d.debe), 0) AS debe, COALESCE(SUM(d.haber), 0) AS haber
                      FROM asientos_contables_cabecera c
                      JOIN asientos_contables_detalle d ON d.id_asiento = c.id AND d.eliminado = FALSE
                     WHERE c.id_empresa = :e AND c.eliminado = FALSE AND c.estado <> 'anulado'
                       AND c.fecha_asiento BETWEEN CAST(:d AS DATE) AND CAST(:h AS DATE)
                       AND c.tipo_ambiente::TEXT = (SELECT tipo_ambiente::TEXT FROM empresas WHERE id = :e2)
                     GROUP BY c.id, c.numero_comprobante, c.fecha_asiento
                    HAVING ABS(COALESCE(SUM(d.debe), 0) - COALESCE(SUM(d.haber), 0)) >= 0.01
                )
                SELECT s.*, COUNT(*) OVER () AS total FROM s ORDER BY s.fecha_asiento, s.id LIMIT " . max(1, $muestra);
        try {
            $st = $this->db->prepare($sql);
            $st->execute([':e' => $idEmpresa, ':e2' => $idEmpresa, ':d' => $desde, ':h' => $hasta]);
            $filas = $st->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return ['total' => 0, 'muestra' => []];
        }
        return [
            'total'   => (int) ($filas[0]['total'] ?? 0),
            'muestra' => array_map(fn ($r) => [
                'id' => (int) $r['id'], 'numero' => (string) ($r['numero_comprobante'] ?? ''),
                'fecha' => (string) $r['fecha_asiento'], 'debe' => (float) $r['debe'], 'haber' => (float) $r['haber'],
            ], $filas),
        ];
    }

    /**
     * Facturas, notas de crédito y notas de débito de venta en borrador con fecha en el rango, del
     * ambiente actual de la empresa (las de pruebas no van a la contabilidad de producción).
     *
     * @return array<string,string[]> nombre del módulo => números (en orden de fecha)
     */
    public function borradoresEnRango(int $idEmpresa, string $desde, string $hasta): array
    {
        $out = [];
        foreach (self::BORRADORES as $nombre => $tabla) {
            try {
                $st = $this->db->prepare(
                    "SELECT d.establecimiento || '-' || d.punto_emision || '-' || d.secuencial
                       FROM {$tabla} d
                      WHERE d.id_empresa = :e AND d.eliminado = FALSE
                        AND LOWER(d.estado) = 'borrador'
                        AND CAST(d.fecha_emision AS DATE) BETWEEN CAST(:d AS DATE) AND CAST(:h AS DATE)
                        AND d.tipo_ambiente::TEXT = (SELECT tipo_ambiente::TEXT FROM empresas WHERE id = :e2)
                      ORDER BY d.fecha_emision, d.id"
                );
                $st->execute([':e' => $idEmpresa, ':e2' => $idEmpresa, ':d' => $desde, ':h' => $hasta]);
                $nums = $st->fetchAll(\PDO::FETCH_COLUMN);
            } catch (\Throwable $e) {
                continue; // tabla o columna inexistente: se omite
            }
            if ($nums) {
                $out[$nombre] = array_map('strval', $nums);
            }
        }
        return $out;
    }
}
