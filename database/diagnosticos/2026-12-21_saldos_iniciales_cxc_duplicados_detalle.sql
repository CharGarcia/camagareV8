-- Diagnóstico (solo lectura): detalle, uno por uno, de los saldos iniciales CxC de la
-- empresa 1 que tienen factura real con el mismo número. Retenciones cruzadas por id_venta
-- o por número de documento sustento (como AbonosVentaSql).

WITH si AS (
    SELECT s.id, s.id_empresa, s.id_cliente, s.nro_documento, s.saldo_inicial,
           lpad(regexp_replace(split_part(s.nro_documento, '-', 1), '[^0-9]', '', 'g'), 3, '0') AS est,
           lpad(regexp_replace(split_part(s.nro_documento, '-', 2), '[^0-9]', '', 'g'), 3, '0') AS pto,
           lpad(regexp_replace(split_part(s.nro_documento, '-', 3), '[^0-9]', '', 'g'), 9, '0') AS sec
    FROM saldos_iniciales_cxc s
    WHERE s.eliminado = false AND s.id_empresa = 1 AND s.nro_documento LIKE '%-%-%'
)
SELECT si.id                         AS id_saldo_inicial,
       si.nro_documento,
       c.nombre                      AS cliente,
       si.saldo_inicial,
       (SELECT string_agg(i.numero_ingreso || ' (' || i.fecha_emision || ') $' || d.monto_cobrado, ' | ')
          FROM ingresos_detalle d JOIN ingresos_cabecera i ON i.id = d.id_ingreso
         WHERE d.tipo_documento = 'SALDO_INICIAL' AND d.id_referencia_documento = si.id
           AND i.estado <> 'anulado' AND i.eliminado = false)          AS cobros_al_saldo_inicial,
       v.id                          AS id_venta,
       v.tipo_ambiente,
       v.importe_total               AS total_factura,
       (SELECT string_agg(i.numero_ingreso || ' (' || i.fecha_emision || ') $' || d.monto_cobrado, ' | ')
          FROM ingresos_detalle d JOIN ingresos_cabecera i ON i.id = d.id_ingreso
         WHERE d.tipo_documento = 'FACTURA' AND d.id_referencia_documento = v.id
           AND i.estado <> 'anulado' AND i.eliminado = false)          AS cobros_a_la_factura,
       (SELECT COALESCE(SUM(rd.valor_retenido), 0)
          FROM retencion_venta_detalle rd JOIN retencion_venta_cabecera r ON r.id = rd.id_retencion
         WHERE r.eliminado = false AND r.id_empresa = v.id_empresa
           AND (r.id_venta = v.id
                OR regexp_replace(COALESCE(rd.num_doc_sustento, ''), '[^0-9]', '', 'g') = si.est || si.pto || si.sec)) AS retenido,
       (SELECT COALESCE(SUM(n.importe_total), 0)
          FROM notas_credito_cabecera n
         WHERE n.id_empresa = v.id_empresa AND n.estado <> 'anulado' AND n.eliminado = false
           AND regexp_replace(n.num_doc_modificado, '[^0-9]', '', 'g') = si.est || si.pto || si.sec) AS notas_credito
FROM si
JOIN ventas_cabecera v
  ON v.id_empresa = si.id_empresa AND v.eliminado = false AND v.estado <> 'anulado'
 AND v.establecimiento = si.est AND v.punto_emision = si.pto AND lpad(v.secuencial, 9, '0') = si.sec
LEFT JOIN clientes c ON c.id = si.id_cliente
ORDER BY si.nro_documento;
