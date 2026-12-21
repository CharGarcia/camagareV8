-- Diagnóstico (solo lectura): INSTITUTO CAMBRIDGE (cliente 124, empresa 1).
-- Las facturas 001-001-1648/1655/1662/1670 existen como factura (ventas_cabecera) y como
-- saldo inicial. Esta consulta muestra qué le dejó el saldo en cero a cada factura.

SELECT v.id                                   AS id_venta,
       CONCAT(v.establecimiento,'-',v.punto_emision,'-',v.secuencial) AS factura,
       v.fecha_emision, v.estado, v.tipo_ambiente, v.importe_total,
       (SELECT COALESCE(SUM(d.monto_cobrado),0) FROM ingresos_detalle d JOIN ingresos_cabecera i ON i.id = d.id_ingreso
         WHERE d.tipo_documento = 'FACTURA' AND d.id_referencia_documento = v.id
           AND i.estado <> 'anulado' AND i.eliminado = false)          AS cobrado_factura,
       (SELECT string_agg(i.numero_ingreso || ' ' || i.fecha_emision || ' $' || d.monto_cobrado, ' | ')
          FROM ingresos_detalle d JOIN ingresos_cabecera i ON i.id = d.id_ingreso
         WHERE d.tipo_documento = 'FACTURA' AND d.id_referencia_documento = v.id
           AND i.estado <> 'anulado' AND i.eliminado = false)          AS ingresos_que_la_cobran,
       (SELECT COALESCE(SUM(n.importe_total),0) FROM notas_credito_cabecera n
         WHERE n.id_empresa = v.id_empresa AND n.estado <> 'anulado' AND n.eliminado = false
           AND regexp_replace(n.num_doc_modificado,'[^0-9]','','g')
               = regexp_replace(CONCAT(v.establecimiento,v.punto_emision,v.secuencial),'[^0-9]','','g')) AS notas_credito,
       (SELECT COALESCE(SUM(rd.valor_retenido),0) FROM retencion_venta_detalle rd JOIN retencion_venta_cabecera r ON r.id = rd.id_retencion
         WHERE r.eliminado = false AND r.id_empresa = v.id_empresa
           AND (r.id_venta = v.id OR regexp_replace(COALESCE(rd.num_doc_sustento,''),'[^0-9]','','g')
               = regexp_replace(CONCAT(v.establecimiento,v.punto_emision,v.secuencial),'[^0-9]','','g'))) AS retenciones
FROM ventas_cabecera v
WHERE v.id_empresa = 1
  AND v.id_cliente = 124
  AND v.eliminado = false
  AND v.secuencial::text ~ '0*(1648|1655|1662|1670)$'
ORDER BY v.secuencial;
