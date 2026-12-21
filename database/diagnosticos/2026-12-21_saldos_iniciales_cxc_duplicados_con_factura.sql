-- Diagnóstico (solo lectura, no modifica datos)
-- Saldos iniciales CxC vigentes que tienen una FACTURA REAL (ventas_cabecera, no anulada)
-- con el mismo número en la misma empresa: la deuda está dos veces en la cartera.
-- Resumen por empresa. Ejecutar de una sola vez en pgAdmin (F5).
--
-- Columnas:
--   casos                 saldos iniciales que tienen factura real con su número
--   factura_en_pruebas    de esos, la factura real es de ambiente PRUEBAS (número que coincide por casualidad)
--   cliente_distinto      la factura real es de otro cliente
--   fantasma_casos/monto  el saldo inicial sigue pendiente pero la factura real ya está en cero
--                         (cartera inflada: se puede volver a cobrar)
--   doble_cobro_casos/monto  se cobró el saldo inicial Y también la factura (mismo documento cobrado dos veces)
--   ambos_pendientes      saldo inicial y factura con saldo (aún no se cobró ninguno: deuda contada dos veces)

WITH si AS (
    SELECT s.id, s.id_empresa, s.id_cliente, s.nro_documento, s.saldo_inicial,
           lpad(regexp_replace(split_part(s.nro_documento, '-', 1), '[^0-9]', '', 'g'), 3, '0') AS est,
           lpad(regexp_replace(split_part(s.nro_documento, '-', 2), '[^0-9]', '', 'g'), 3, '0') AS pto,
           lpad(regexp_replace(split_part(s.nro_documento, '-', 3), '[^0-9]', '', 'g'), 9, '0') AS sec,
           (SELECT COALESCE(SUM(d.monto_cobrado), 0)
              FROM ingresos_detalle d
              JOIN ingresos_cabecera i ON i.id = d.id_ingreso
             WHERE d.tipo_documento = 'SALDO_INICIAL' AND d.id_referencia_documento = s.id
               AND i.estado <> 'anulado' AND i.eliminado = false) AS cobrado_si
    FROM saldos_iniciales_cxc s
    WHERE s.eliminado = false
      AND s.nro_documento LIKE '%-%-%'
),
cruce AS (
    SELECT si.*,
           v.id AS id_venta, v.id_cliente AS id_cliente_venta, v.tipo_ambiente,
           v.importe_total
             - (SELECT COALESCE(SUM(d.monto_cobrado), 0)
                  FROM ingresos_detalle d
                  JOIN ingresos_cabecera i ON i.id = d.id_ingreso
                 WHERE d.tipo_documento = 'FACTURA' AND d.id_referencia_documento = v.id
                   AND i.estado <> 'anulado' AND i.eliminado = false)
             - (SELECT COALESCE(SUM(rd.valor_retenido), 0)
                  FROM retencion_venta_detalle rd
                  JOIN retencion_venta_cabecera r ON r.id = rd.id_retencion
                 WHERE r.eliminado = false AND r.id_venta = v.id)
             - (SELECT COALESCE(SUM(n.importe_total), 0)
                  FROM notas_credito_cabecera n
                 WHERE n.id_empresa = v.id_empresa AND n.estado <> 'anulado' AND n.eliminado = false
                   AND regexp_replace(n.num_doc_modificado, '[^0-9]', '', 'g') = si.est || si.pto || si.sec)
             AS saldo_factura,
           (SELECT COALESCE(SUM(d.monto_cobrado), 0)
              FROM ingresos_detalle d
              JOIN ingresos_cabecera i ON i.id = d.id_ingreso
             WHERE d.tipo_documento = 'FACTURA' AND d.id_referencia_documento = v.id
               AND i.estado <> 'anulado' AND i.eliminado = false) AS cobrado_factura
    FROM si
    JOIN ventas_cabecera v
      ON v.id_empresa = si.id_empresa
     AND v.eliminado = false
     AND v.estado <> 'anulado'
     AND v.establecimiento = si.est
     AND v.punto_emision   = si.pto
     AND lpad(v.secuencial, 9, '0') = si.sec
)
SELECT c.id_empresa,
       e.nombre,
       e.ruc,
       e.establecimiento,
       COUNT(*)                                                         AS casos,
       COUNT(*) FILTER (WHERE c.tipo_ambiente = '1')                    AS factura_en_pruebas,
       COUNT(*) FILTER (WHERE c.id_cliente_venta IS DISTINCT FROM c.id_cliente) AS cliente_distinto,
       COUNT(*) FILTER (WHERE c.tipo_ambiente = '2'
                          AND c.saldo_inicial - c.cobrado_si > 0.01
                          AND c.saldo_factura <= 0.01)                  AS fantasma_casos,
       ROUND(SUM(CASE WHEN c.tipo_ambiente = '2'
                       AND c.saldo_inicial - c.cobrado_si > 0.01
                       AND c.saldo_factura <= 0.01
                      THEN c.saldo_inicial - c.cobrado_si ELSE 0 END), 2) AS fantasma_monto,
       COUNT(*) FILTER (WHERE c.tipo_ambiente = '2'
                          AND c.cobrado_si > 0 AND c.cobrado_factura > 0) AS doble_cobro_casos,
       ROUND(SUM(CASE WHEN c.tipo_ambiente = '2' AND c.cobrado_si > 0 AND c.cobrado_factura > 0
                      THEN LEAST(c.cobrado_si, c.cobrado_factura) ELSE 0 END), 2) AS doble_cobro_monto,
       COUNT(*) FILTER (WHERE c.tipo_ambiente = '2'
                          AND c.saldo_inicial - c.cobrado_si > 0.01
                          AND c.saldo_factura > 0.01)                   AS ambos_pendientes
FROM cruce c
JOIN empresas e ON e.id = c.id_empresa
GROUP BY c.id_empresa, e.nombre, e.ruc, e.establecimiento
ORDER BY fantasma_monto DESC, doble_cobro_monto DESC, casos DESC;
