-- Liquidaciones de compra AUTORIZADAS sin ningún asiento, en TODAS las empresas, resumidas por
-- empresa: cuántas vienen de la migración, cuántas tienen en el diario migrado un asiento con
-- clave «LETRAS + id del sistema anterior» (y con qué prefijo) y cuántas tienen un asiento del
-- mismo día y el mismo valor (posible registro a mano). Solo lectura.
WITH liq AS (
    SELECT l.id, l.id_empresa, l.fecha_emision, l.importe_total, mm.id_origen,
           (mm.id IS NOT NULL) AS es_migrada,
           (SELECT MIN(SUBSTRING(mc.clave_natural FROM '^[A-Z]+'))
              FROM migracion_mysql_map mc
             WHERE mc.id_empresa = l.id_empresa AND mc.entidad = 'contabilidad'
               AND mm.id_origen IS NOT NULL
               AND mc.clave_natural ~ ('^[A-Z]+' || mm.id_origen::TEXT || '$')) AS prefijo_historico,
           EXISTS (SELECT 1 FROM asientos_contables_cabecera a
                    WHERE a.id_empresa = l.id_empresa AND a.eliminado = FALSE AND a.estado <> 'anulado'
                      AND a.fecha_asiento = l.fecha_emision::DATE
                      AND ABS(a.total_debe - l.importe_total) < 0.01) AS asiento_mismo_dia_valor
      FROM liquidaciones_cabecera l
      LEFT JOIN migracion_mysql_map mm ON mm.id_empresa = l.id_empresa AND mm.id_destino = l.id
                                      AND mm.entidad = 'liquidaciones'
     WHERE l.eliminado = FALSE
       AND l.estado IN ('autorizado', 'contabilizado')
       AND l.id_asiento_contable IS NULL
       AND NOT EXISTS (SELECT 1 FROM asientos_contables_cabecera ok
                        WHERE ok.id_empresa = l.id_empresa AND ok.eliminado = FALSE AND ok.estado <> 'anulado'
                          AND ok.modulo_origen = 'liquidacion_compra' AND ok.id_referencia_origen = l.id)
)
SELECT e.ruc, e.nombre AS empresa,
       COUNT(*)                                              AS liquidaciones_sin_asiento,
       COUNT(*) FILTER (WHERE liq.es_migrada)                AS migradas,
       COUNT(*) FILTER (WHERE liq.prefijo_historico IS NOT NULL) AS con_asiento_historico,
       string_agg(DISTINCT liq.prefijo_historico, ', ')      AS prefijos_historicos,
       COUNT(*) FILTER (WHERE liq.asiento_mismo_dia_valor)   AS con_asiento_mismo_dia_valor,
       SUM(liq.importe_total)                                AS total,
       MIN(liq.fecha_emision)                                AS desde,
       MAX(liq.fecha_emision)                                AS hasta
  FROM liq
  JOIN empresas e ON e.id = liq.id_empresa
 GROUP BY e.ruc, e.nombre
 ORDER BY e.nombre;
