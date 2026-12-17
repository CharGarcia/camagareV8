-- Para las liquidaciones de compra autorizadas sin asiento: ¿qué son los asientos del mismo día
-- y el mismo valor? Si son el PAGO (egreso) no cuentan como registro de la liquidación; si son
-- asientos de diario o migrados de otro tipo, puede que el contador la registrara a mano.
-- Agrupa por empresa y por origen del asiento (en los migrados, por el prefijo de su clave en el
-- diario del sistema anterior: EGR = egreso, COM = compra, DIA/otros = diario). Solo lectura.
WITH liq AS (
    SELECT l.id, l.id_empresa, l.fecha_emision::DATE AS fecha, l.importe_total
      FROM liquidaciones_cabecera l
     WHERE l.eliminado = FALSE
       AND l.estado IN ('autorizado', 'contabilizado')
       AND l.id_asiento_contable IS NULL
       AND NOT EXISTS (SELECT 1 FROM asientos_contables_cabecera ok
                        WHERE ok.id_empresa = l.id_empresa AND ok.eliminado = FALSE AND ok.estado <> 'anulado'
                          AND ok.modulo_origen = 'liquidacion_compra' AND ok.id_referencia_origen = l.id)
),
cruce AS (
    SELECT liq.id_empresa, liq.id AS id_liq, a.id AS id_asiento,
           CASE WHEN a.modulo_origen = 'migracion'
                THEN 'migracion ' || COALESCE((SELECT MIN(SUBSTRING(mc.clave_natural FROM '^[A-Z]+'))
                                                 FROM migracion_mysql_map mc
                                                WHERE mc.id_empresa = a.id_empresa AND mc.entidad = 'contabilidad'
                                                  AND mc.id_destino = a.id), 'sin clave')
                ELSE COALESCE(a.modulo_origen, 'diario manual') END AS origen
      FROM liq
      JOIN asientos_contables_cabecera a
        ON a.id_empresa = liq.id_empresa AND a.eliminado = FALSE AND a.estado <> 'anulado'
       AND a.fecha_asiento = liq.fecha AND ABS(a.total_debe - liq.importe_total) < 0.01
)
SELECT e.ruc, e.nombre AS empresa, c.origen,
       COUNT(DISTINCT c.id_liq)     AS liquidaciones,
       COUNT(DISTINCT c.id_asiento) AS asientos
  FROM cruce c
  JOIN empresas e ON e.id = c.id_empresa
 GROUP BY e.ruc, e.nombre, c.origen
 ORDER BY e.nombre, liquidaciones DESC;
