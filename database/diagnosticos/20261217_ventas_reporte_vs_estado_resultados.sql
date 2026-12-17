-- Diagnóstico (SOLO LECTURA): Reporte de Ventas (facturas + recibos − NC, sin IVA, solo
-- producción) contra los ingresos (cuentas 4.x) del Estado de Resultados, MES POR MES, con los
-- mismos filtros que el reporte (asientos contabilizados, producción, sin cierre/apertura).
-- Cambiar RUC, establecimiento y fechas en el CTE p. No modifica nada.
WITH p AS (
    SELECT e.id AS id_empresa, DATE '2026-01-01' AS desde, DATE '2026-12-31' AS hasta
    FROM empresas e
    WHERE e.ruc = '1793225118001' AND e.establecimiento = '001' AND e.eliminado = FALSE
),
rep AS (
    SELECT DATE_TRUNC('month', v.fecha_emision)::DATE AS mes, v.total_sin_impuestos AS valor
    FROM ventas_cabecera v, p
    WHERE v.id_empresa = p.id_empresa AND v.eliminado = FALSE AND v.tipo_ambiente = '2'
      AND v.estado IN ('autorizado', 'autorizada', 'AUTORIZADO', 'AUTORIZADA')
      AND v.fecha_emision BETWEEN p.desde AND p.hasta
    UNION ALL
    SELECT DATE_TRUNC('month', r.fecha_emision)::DATE, r.total_sin_impuestos
    FROM recibos_venta_cabecera r, p
    WHERE r.id_empresa = p.id_empresa AND r.eliminado = FALSE AND r.tipo_ambiente = '2'
      AND r.estado NOT IN ('anulado', 'facturado')
      AND r.fecha_emision BETWEEN p.desde AND p.hasta
    UNION ALL
    SELECT DATE_TRUNC('month', n.fecha_emision)::DATE, -n.total_sin_impuestos
    FROM notas_credito_cabecera n, p
    WHERE n.id_empresa = p.id_empresa AND n.eliminado = FALSE AND n.tipo_ambiente = '2'
      AND n.estado IN ('autorizado', 'autorizada', 'AUTORIZADO', 'AUTORIZADA')
      AND n.fecha_emision BETWEEN p.desde AND p.hasta
),
cont AS (
    SELECT DATE_TRUNC('month', ac.fecha_asiento)::DATE AS mes,
           COALESCE(ad.haber, 0) - COALESCE(ad.debe, 0) AS valor,
           ac.modulo_origen
    FROM p
    JOIN asientos_contables_cabecera ac ON ac.id_empresa = p.id_empresa AND ac.eliminado = FALSE
         AND ac.estado = 'contabilizado' AND ac.tipo_ambiente = '2'
         AND ac.fecha_asiento BETWEEN p.desde AND p.hasta
         AND COALESCE(ac.modulo_origen, '') NOT IN ('cierre_ejercicio', 'apertura_ejercicio')
    JOIN asientos_contables_detalle ad ON ad.id_asiento = ac.id AND ad.eliminado = FALSE
    JOIN plan_cuentas pc ON pc.id = ad.id_cuenta_contable AND pc.codigo LIKE '4%'
),
meses AS (SELECT mes FROM rep UNION SELECT mes FROM cont)
SELECT TO_CHAR(m.mes, 'MM-YYYY') AS mes,
       ROUND(COALESCE((SELECT SUM(valor) FROM rep WHERE rep.mes = m.mes), 0), 2) AS reporte_ventas_neto,
       ROUND(COALESCE((SELECT SUM(valor) FROM cont WHERE cont.mes = m.mes), 0), 2) AS estado_resultados_4x,
       ROUND(COALESCE((SELECT SUM(valor) FROM cont WHERE cont.mes = m.mes), 0)
           - COALESCE((SELECT SUM(valor) FROM rep WHERE rep.mes = m.mes), 0), 2) AS diferencia,
       (SELECT STRING_AGG(o.modulo_origen || ': ' || o.v, ', ')
          FROM (SELECT COALESCE(modulo_origen, '(sin origen)') AS modulo_origen, ROUND(SUM(valor), 2) AS v
                  FROM cont WHERE cont.mes = m.mes GROUP BY 1 ORDER BY 1) o) AS contable_por_origen
FROM meses m
ORDER BY m.mes;
