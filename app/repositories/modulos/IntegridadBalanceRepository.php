<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\core\Database;
use App\Helpers\AmbienteReporte;
use App\Helpers\CierreEjercicioSql;
use PDO;

/**
 * Controles de integridad de los reportes contables (Estados Financieros y Balance de
 * Comprobación) sobre el rango que se está generando.
 *
 * Usa EXACTAMENTE los mismos filtros con que esos reportes suman (asientos contabilizados, no
 * eliminados, de PRODUCCIÓN — §4 —, sin el asiento de cierre generado), así que lo que señala
 * es lo que de verdad está sumando mal, o dejando de sumar, en lo que el usuario ve:
 *
 *  - asientos cuyo Debe no suma lo mismo que su Haber (rompen la partida doble);
 *  - asientos que suman aunque su documento esté anulado, eliminado o sea de pruebas;
 *  - documentos con más de un asiento vivo (el valor se cuenta dos veces);
 *  - asientos del rango que el reporte NO suma por su estado o por no tener ambiente;
 *  - saldos de activo/pasivo/patrimonio anteriores al rango sin asiento de apertura en su
 *    primer día (los reportes por rango solo ven el movimiento del rango).
 *
 * Solo lee. Cada consulta va en su propio SAVEPOINT si hay una transacción abierta, y ante una
 * tabla o columna inexistente devuelve vacío: un control que falla nunca rompe el reporte.
 */
class IntegridadBalanceRepository
{
    private PDO $db;

    /**
     * Documentos cuyo asiento debe ser UNO solo y debe morir con el documento. Tabla y si tiene
     * columna `estado`. Fuera quedan nómina, depreciación y demás orígenes que generan varios
     * asientos legítimos por la misma referencia.
     */
    private const DOCUMENTOS = [
        'factura_venta'      => ['tabla' => 'ventas_cabecera',           'estado' => true,  'nombre' => 'Factura de Venta'],
        'nota_credito'       => ['tabla' => 'notas_credito_cabecera',    'estado' => true,  'nombre' => 'Nota de Crédito'],
        'recibo_venta'       => ['tabla' => 'recibos_venta_cabecera',    'estado' => true,  'nombre' => 'Recibo'],
        'retencion_venta'    => ['tabla' => 'retencion_venta_cabecera',  'estado' => false, 'nombre' => 'Retención de Venta'],
        'compra'             => ['tabla' => 'compras_cabecera',          'estado' => false, 'nombre' => 'Compra'],
        'liquidacion_compra' => ['tabla' => 'liquidaciones_cabecera',    'estado' => true,  'nombre' => 'Liquidación de Compra'],
        'retencion_compra'   => ['tabla' => 'retencion_compra_cabecera', 'estado' => true,  'nombre' => 'Retención de Compra'],
        'ingreso'            => ['tabla' => 'ingresos_cabecera',         'estado' => true,  'nombre' => 'Ingreso'],
        'egreso'             => ['tabla' => 'egresos_cabecera',          'estado' => true,  'nombre' => 'Egreso'],
        'consignacion_venta' => ['tabla' => 'consignaciones_ventas',     'estado' => true,  'nombre' => 'Consignación'],
        'retorno_cv'         => ['tabla' => 'retornos_cv',               'estado' => true,  'nombre' => 'Retorno de Consignación'],
        'cambio_producto_cv' => ['tabla' => 'cambios_producto_cv',       'estado' => true,  'nombre' => 'Cambio de Producto'],
        'FACTURACION_CV'     => ['tabla' => 'consignaciones_facturas',   'estado' => true,  'nombre' => 'Facturación de Consignación'],
    ];

    /**
     * ¿Se puede abrir en el modal de Asientos Contables? Este solo muestra los asientos del ambiente
     * en que está configurada la empresa (AsientoContableRepository::getDetalleAsiento()).
     */
    private const ABRIBLE = "COALESCE(a.tipo_ambiente::TEXT = (SELECT em.tipo_ambiente::TEXT FROM empresas em WHERE em.id = a.id_empresa), FALSE)";

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /** Filtro común: los asientos que el reporte suma en el rango (alias a). */
    private static function sumados(string $a = 'a'): string
    {
        return "{$a}.id_empresa = :e AND {$a}.eliminado = FALSE AND {$a}.estado = 'contabilizado'
                AND {$a}.tipo_ambiente::TEXT = " . AmbienteReporte::literal() . "
                AND {$a}.fecha_asiento BETWEEN CAST(:d AS DATE) AND CAST(:h AS DATE)
                AND " . CierreEjercicioSql::rango($a, ':d');
    }

    /**
     * Asientos que el reporte suma y cuyo Debe ≠ Haber (solo sus líneas vivas).
     *
     * @return array{total:int, muestra:list<array{id:int,abrible:bool,numero:string,fecha:string,debe:float,haber:float}>}
     */
    public function descuadrados(int $idEmpresa, string $desde, string $hasta, int $muestra = 5): array
    {
        $filas = $this->consultar(
            "WITH s AS (
                SELECT a.id, a.numero_comprobante, a.fecha_asiento, " . self::ABRIBLE . " AS abrible,
                       COALESCE(SUM(d.debe), 0) AS debe, COALESCE(SUM(d.haber), 0) AS haber
                  FROM asientos_contables_cabecera a
                  LEFT JOIN asientos_contables_detalle d ON d.id_asiento = a.id AND d.eliminado = FALSE
                 WHERE " . self::sumados() . "
                 GROUP BY a.id, a.numero_comprobante, a.fecha_asiento
                HAVING ABS(COALESCE(SUM(d.debe), 0) - COALESCE(SUM(d.haber), 0)) >= 0.01
             )
             SELECT s.*, COUNT(*) OVER () AS total FROM s ORDER BY s.fecha_asiento, s.id LIMIT " . max(1, $muestra),
            $idEmpresa, $desde, $hasta
        );
        return [
            'total'   => (int) ($filas[0]['total'] ?? 0),
            'muestra' => array_map(fn ($r) => [
                'id' => (int) $r['id'], 'abrible' => self::esVerdadero($r['abrible']),
                'numero' => self::numeroAsiento($r), 'fecha' => (string) $r['fecha_asiento'],
                'debe' => (float) $r['debe'], 'haber' => (float) $r['haber'],
            ], $filas),
        ];
    }

    /**
     * Asientos que el reporte suma aunque su documento esté eliminado (o ya no exista), anulado,
     * o sea de pruebas: inflan el reporte con un documento que no vale.
     *
     * @return array{total:int, muestra:list<array{numero:string,documento:string,motivo:string}>}
     */
    public function deDocumentosQueNoValen(int $idEmpresa, string $desde, string $hasta, int $muestra = 5): array
    {
        $total = 0;
        $lista = [];
        foreach (self::DOCUMENTOS as $origen => $cfg) {
            $anulado = $cfg['estado'] ? "LOWER(CAST(x.estado AS VARCHAR)) IN ('anulado','anulada')" : 'FALSE';
            $filas = $this->consultar(
                "SELECT a.id, a.numero_comprobante, a.fecha_asiento, x.id AS id_doc,
                        CASE WHEN x.id IS NULL OR x.eliminado THEN 'eliminado'
                             WHEN {$anulado} THEN 'anulado'
                             ELSE 'de pruebas' END AS motivo,
                        COUNT(*) OVER () AS total
                   FROM asientos_contables_cabecera a
                   LEFT JOIN {$cfg['tabla']} x ON x.id = a.id_referencia_origen
                  WHERE " . self::sumados() . "
                    AND a.modulo_origen = '{$origen}' AND a.id_referencia_origen IS NOT NULL
                    AND (x.id IS NULL OR x.eliminado OR {$anulado}
                         OR x.tipo_ambiente::TEXT <> " . AmbienteReporte::literal() . ")
                  ORDER BY a.fecha_asiento, a.id LIMIT " . max(1, $muestra),
                $idEmpresa, $desde, $hasta
            );
            if (!$filas) {
                continue;
            }
            $total += (int) $filas[0]['total'];
            foreach ($filas as $r) {
                $lista[] = ['numero' => self::numeroAsiento($r), 'documento' => $cfg['nombre'], 'motivo' => (string) $r['motivo']];
            }
        }
        return ['total' => $total, 'muestra' => array_slice($lista, 0, $muestra)];
    }

    /**
     * Documentos con más de un asiento que el reporte suma (el mismo valor contado dos o más
     * veces). Se cuentan todos los asientos vivos del documento, aunque alguno quede fuera del
     * rango: el que está dentro ya es uno de más si hay otro.
     *
     * @return array{total:int, muestra:list<array{documento:string,asientos:string}>}
     */
    public function documentosConVariosAsientos(int $idEmpresa, string $desde, string $hasta, int $muestra = 5): array
    {
        $origenes = "'" . implode("','", array_keys(self::DOCUMENTOS)) . "'";
        $filas = $this->consultar(
            "WITH r AS (
                SELECT DISTINCT a.modulo_origen, a.id_referencia_origen
                  FROM asientos_contables_cabecera a
                 WHERE " . self::sumados() . "
                   AND a.modulo_origen IN ({$origenes}) AND a.id_referencia_origen IS NOT NULL
             ), v AS (
                SELECT b.modulo_origen, b.id_referencia_origen,
                       string_agg(COALESCE(NULLIF(b.numero_comprobante, ''), '#' || b.id), ', ' ORDER BY b.id) AS asientos,
                       COUNT(*) AS n
                  FROM r
                  JOIN asientos_contables_cabecera b ON b.modulo_origen = r.modulo_origen
                   AND b.id_referencia_origen = r.id_referencia_origen
                 WHERE b.id_empresa = :e2 AND b.eliminado = FALSE AND b.estado = 'contabilizado'
                   AND b.tipo_ambiente::TEXT = " . AmbienteReporte::literal() . "
                 GROUP BY b.modulo_origen, b.id_referencia_origen
                HAVING COUNT(*) > 1
             )
             SELECT v.*, COUNT(*) OVER () AS total FROM v ORDER BY v.modulo_origen, v.id_referencia_origen LIMIT " . max(1, $muestra),
            $idEmpresa, $desde, $hasta, [':e2' => $idEmpresa]
        );
        return [
            'total'   => (int) ($filas[0]['total'] ?? 0),
            'muestra' => array_map(fn ($r) => [
                'documento' => (self::DOCUMENTOS[$r['modulo_origen']]['nombre'] ?? $r['modulo_origen']),
                'asientos'  => (string) $r['asientos'],
            ], $filas),
        ];
    }

    /**
     * Asientos vivos del rango que el reporte NO suma: estado distinto de contabilizado/anulado
     * (p. ej. borrador) o sin ambiente. Pertenecen a la empresa y a la fecha, pero no se ven.
     *
     * @return array{total:int, muestra:list<array{id:int,abrible:bool,numero:string,estado:string}>}
     */
    public function noSumados(int $idEmpresa, string $desde, string $hasta, int $muestra = 5): array
    {
        $filas = $this->consultar(
            "SELECT a.id, a.numero_comprobante, a.fecha_asiento, " . self::ABRIBLE . " AS abrible,
                    CASE WHEN a.tipo_ambiente IS NULL OR a.tipo_ambiente::TEXT = '' THEN 'sin ambiente'
                         ELSE COALESCE(NULLIF(a.estado, ''), 'sin estado') END AS estado,
                    COUNT(*) OVER () AS total
               FROM asientos_contables_cabecera a
              WHERE a.id_empresa = :e AND a.eliminado = FALSE
                AND a.fecha_asiento BETWEEN CAST(:d AS DATE) AND CAST(:h AS DATE)
                AND (COALESCE(a.estado, '') NOT IN ('contabilizado', 'anulado')
                     OR (a.estado = 'contabilizado' AND (a.tipo_ambiente IS NULL OR a.tipo_ambiente::TEXT = '')))
              ORDER BY a.fecha_asiento, a.id LIMIT " . max(1, $muestra),
            $idEmpresa, $desde, $hasta
        );
        return [
            'total'   => (int) ($filas[0]['total'] ?? 0),
            'muestra' => array_map(fn ($r) => [
                'id' => (int) $r['id'], 'abrible' => self::esVerdadero($r['abrible']),
                'numero' => self::numeroAsiento($r), 'estado' => (string) $r['estado'],
            ], $filas),
        ];
    }

    /**
     * ¿Faltan los saldos iniciales del rango? Los reportes por rango solo suman el movimiento
     * del rango (CierreEjercicioSql::rango): sin un asiento de apertura en su primer día, el
     * Estado de Situación y el Balance de Comprobación no traen lo acumulado antes.
     *
     * Devuelve la fecha del primer movimiento anterior de activo, pasivo o patrimonio cuando lo
     * hay y no existe apertura en $desde; null si está bien. Cuenta como apertura la generada
     * por Cierre del Ejercicio, la registrada con tipo «apertura» y la que lo parece (solo
     * cuentas 1/2/3 y cuatro líneas o más), igual que el diagnóstico de Supercías.
     */
    public function faltaApertura(int $idEmpresa, string $desde): ?string
    {
        $amb = AmbienteReporte::literal();
        $base = "a.id_empresa = :e AND a.eliminado = FALSE AND a.estado = 'contabilizado' AND a.tipo_ambiente::TEXT = {$amb}";
        $filas = $this->consultarLibre(
            "SELECT (SELECT MIN(a.fecha_asiento)
                       FROM asientos_contables_cabecera a
                      WHERE {$base} AND a.fecha_asiento < CAST(:d AS DATE)
                        AND " . CierreEjercicioSql::acumulado('a') . "
                        AND EXISTS (SELECT 1 FROM asientos_contables_detalle d
                                      JOIN plan_cuentas pc ON pc.id = d.id_cuenta_contable
                                     WHERE d.id_asiento = a.id AND d.eliminado = FALSE AND pc.codigo ~ '^[123]'
                                       AND (d.debe <> 0 OR d.haber <> 0))) AS primero,
                    EXISTS (SELECT 1
                              FROM asientos_contables_cabecera a
                             WHERE {$base} AND a.fecha_asiento = CAST(:d AS DATE)
                               AND (a.modulo_origen = '" . CierreEjercicioSql::ORIGEN_APERTURA . "'
                                    OR LOWER(COALESCE(a.tipo_comprobante, '')) = 'apertura'
                                    OR ((SELECT COUNT(*) FROM asientos_contables_detalle d WHERE d.id_asiento = a.id AND d.eliminado = FALSE) >= 4
                                        AND NOT EXISTS (SELECT 1 FROM asientos_contables_detalle d
                                                          JOIN plan_cuentas pc ON pc.id = d.id_cuenta_contable
                                                         WHERE d.id_asiento = a.id AND d.eliminado = FALSE
                                                           AND pc.codigo !~ '^[123]')))) AS hay_apertura",
            [':e' => $idEmpresa, ':d' => $desde]
        );
        $f = $filas[0] ?? null;
        if (!$f || empty($f['primero']) || self::esVerdadero($f['hay_apertura'])) {
            return null;
        }
        return (string) $f['primero'];
    }

    private static function esVerdadero(mixed $v): bool
    {
        return in_array($v, [true, 't', 1, '1'], true);
    }

    private static function numeroAsiento(array $r): string
    {
        $n = trim((string) ($r['numero_comprobante'] ?? ''));
        return $n !== '' ? $n : '#' . (int) $r['id'];
    }

    private function consultar(string $sql, int $idEmpresa, string $desde, string $hasta, array $extra = []): array
    {
        return $this->consultarLibre($sql, array_merge([':e' => $idEmpresa, ':d' => $desde, ':h' => $hasta], $extra));
    }

    /** Ejecuta sin romper: SAVEPOINT si hay transacción; tabla/columna inexistente → vacío. */
    private function consultarLibre(string $sql, array $params): array
    {
        $enTx = $this->db->inTransaction();
        try {
            if ($enTx) { $this->db->exec('SAVEPOINT integridad_balance'); }
            $st = $this->db->prepare($sql);
            $st->execute($params);
            $filas = $st->fetchAll(PDO::FETCH_ASSOC);
            if ($enTx) { $this->db->exec('RELEASE SAVEPOINT integridad_balance'); }
            return $filas;
        } catch (\Throwable $e) {
            if ($enTx) { $this->db->exec('ROLLBACK TO SAVEPOINT integridad_balance'); }
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'consultarLibre']);
            return [];
        }
    }
}
