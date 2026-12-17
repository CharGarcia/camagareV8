-- Facturas migradas cuyo asiento del sistema anterior SÍ está en la base pero NO está enlazado
-- a la factura (ventas_cabecera.id_asiento_contable vacío). Solo lectura: revisa que el asiento
-- corresponda (mismo valor, no enlazado a otro documento) antes de enlazarlo. TODAS las empresas.
SELECT e.ruc, e.nombre AS empresa, v.id AS id_factura,
       v.establecimiento || '-' || v.punto_emision || '-' || v.secuencial AS factura,
       v.fecha_emision, v.importe_total,
       a.id AS id_asiento, a.numero_comprobante, a.fecha_asiento, a.estado AS estado_asiento,
       a.modulo_origen, a.total_debe, a.total_haber, a.concepto,
       (SELECT string_agg(o.establecimiento || '-' || o.punto_emision || '-' || o.secuencial, ', ')
          FROM ventas_cabecera o
         WHERE o.id_asiento_contable = a.id AND o.id <> v.id AND o.eliminado = FALSE) AS ya_enlazado_a_otra,
       CASE
           WHEN a.eliminado OR a.estado = 'anulado'                  THEN 'NO: el asiento está anulado/eliminado'
           WHEN a.id_empresa <> v.id_empresa                         THEN 'NO: el asiento es de otra empresa'
           WHEN EXISTS (SELECT 1 FROM ventas_cabecera o
                         WHERE o.id_asiento_contable = a.id AND o.id <> v.id AND o.eliminado = FALSE)
                                                                     THEN 'NO: ya está enlazado a otra factura'
           WHEN ABS(a.total_debe - v.importe_total) > 0.05           THEN 'REVISAR: el valor no coincide con la factura'
           ELSE 'OK: se puede enlazar'
       END AS se_puede_enlazar
FROM ventas_cabecera v
JOIN empresas e ON e.id = v.id_empresa AND e.eliminado = FALSE
JOIN migracion_mysql_map mm ON mm.entidad = 'facturas' AND mm.id_destino = v.id AND mm.id_empresa = v.id_empresa
                           AND mm.vinculado IS NOT TRUE
JOIN migracion_mysql_map mc ON mc.id_empresa = v.id_empresa AND mc.entidad = 'contabilidad'
                           AND mc.clave_natural = 'FAC' || mm.id_origen
JOIN asientos_contables_cabecera a ON a.id = mc.id_destino
WHERE v.eliminado = FALSE
  AND v.estado IN ('autorizado', 'contabilizado')
  AND v.id_asiento_contable IS NULL
ORDER BY e.nombre, v.fecha_emision, factura;
