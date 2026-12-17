-- Igual que la revisión de facturas, para el resto de documentos MIGRADOS: su asiento del
-- sistema anterior está en la base pero el documento no lo tiene enlazado (id_asiento_contable
-- vacío). Resumen por empresa y módulo. Solo lectura. Todas las empresas.
-- OK = asiento vivo, misma empresa, mismo valor y no enlazado a otro documento del módulo.
WITH docs AS (
    SELECT 'Recibos de venta' AS modulo, 'recibos' AS entidad, 'REC' AS prefijo, d.id, d.id_empresa, d.id_asiento_contable, d.importe_total AS total, d.estado::TEXT AS estado, d.eliminado
      FROM recibos_venta_cabecera d
    UNION ALL SELECT 'Notas de crédito', 'notas_credito', 'NCV', d.id, d.id_empresa, d.id_asiento_contable, d.importe_total, d.estado::TEXT, d.eliminado FROM notas_credito_cabecera d
    UNION ALL SELECT 'Compras', 'compras', 'COM', d.id, d.id_empresa, d.id_asiento_contable, d.importe_total, d.estado::TEXT, d.eliminado FROM compras_cabecera d
    UNION ALL SELECT 'Ingresos', 'ingresos', 'ING', d.id, d.id_empresa, d.id_asiento_contable, d.monto_total, d.estado::TEXT, d.eliminado FROM ingresos_cabecera d
    UNION ALL SELECT 'Egresos', 'egresos', 'EGR', d.id, d.id_empresa, d.id_asiento_contable, d.monto_total, d.estado::TEXT, d.eliminado FROM egresos_cabecera d
    UNION ALL SELECT 'Retenciones en compra', 'retenciones_compra', 'RET', d.id, d.id_empresa, d.id_asiento_contable, d.total_retenido, d.estado::TEXT, d.eliminado FROM retencion_compra_cabecera d
    UNION ALL SELECT 'Retenciones en venta', 'retenciones_venta', 'RET', d.id, d.id_empresa, d.id_asiento_contable, NULL::NUMERIC, NULL::TEXT, d.eliminado FROM retencion_venta_cabecera d
),
cand AS (
    SELECT d.*, a.id AS id_asiento, a.eliminado AS a_elim, a.estado AS a_estado, a.id_empresa AS a_emp, a.total_debe
      FROM docs d
      JOIN migracion_mysql_map mm ON mm.entidad = d.entidad AND mm.id_destino = d.id AND mm.id_empresa = d.id_empresa
                                 AND mm.vinculado IS NOT TRUE
      JOIN migracion_mysql_map mc ON mc.id_empresa = d.id_empresa AND mc.entidad = 'contabilidad'
                                 AND mc.clave_natural = d.prefijo || mm.id_origen
      JOIN asientos_contables_cabecera a ON a.id = mc.id_destino
     WHERE d.eliminado = FALSE
       AND d.id_asiento_contable IS NULL
       AND COALESCE(LOWER(d.estado), '') NOT LIKE 'anulad%'
       AND COALESCE(LOWER(d.estado), '') NOT IN ('borrador', 'en_revision')
),
clas AS (
    SELECT c.*,
           CASE
               WHEN c.a_elim OR c.a_estado = 'anulado' OR c.a_emp <> c.id_empresa      THEN 'NO'
               WHEN EXISTS (SELECT 1 FROM docs o WHERE o.entidad = c.entidad AND o.id <> c.id
                              AND o.id_asiento_contable = c.id_asiento AND o.eliminado = FALSE) THEN 'NO'
               WHEN c.total IS NULL OR ABS(c.total_debe - c.total) > 0.05            THEN 'REVISAR'
               ELSE 'OK'
           END AS resultado
      FROM cand c
)
SELECT e.ruc, e.nombre AS empresa, cl.modulo,
       COUNT(*)                                        AS documentos,
       COUNT(*) FILTER (WHERE cl.resultado = 'OK')      AS ok,
       COUNT(*) FILTER (WHERE cl.resultado = 'REVISAR') AS revisar,
       COUNT(*) FILTER (WHERE cl.resultado = 'NO')      AS no_enlazar
  FROM clas cl
  JOIN empresas e ON e.id = cl.id_empresa
 GROUP BY e.ruc, e.nombre, cl.modulo
 ORDER BY e.nombre, cl.modulo;
