-- =====================================================================================
-- Diagnóstico (SOLO LECTURA): Ventas vs. cuentas de ingresos, documento por documento.
-- Misma lógica que el «Cuadre» del Estado de Resultados (Estados Financieros):
--   Según Ventas   = subtotal sin impuestos de Facturas autorizadas/contabilizadas
--                    + Recibos emitidos − Notas de Crédito autorizadas/contabilizadas
--   Contabilidad   = movimiento (haber − debe) en las cuentas de los conceptos
--                    SUBTOTAL/DESCUENTO de Facturas y Recibos de Venta (cualquier nivel de
--                    la cascada), sin asientos de cierre/apertura, en el ambiente de la empresa.
-- No modifica nada. Ajustar el RUC y las fechas en el CTE «par».
-- Devuelve solo los documentos/asientos con diferencia dentro del período.
-- =====================================================================================
WITH par AS (
    SELECT '1793225118001'::TEXT AS ruc, DATE '2026-01-01' AS fi, DATE '2026-12-31' AS ff
),
emp AS (
    SELECT e.id, e.establecimiento, CAST(e.tipo_ambiente AS VARCHAR(1)) AS t
    FROM empresas e, par
    WHERE e.ruc = par.ruc AND e.eliminado = FALSE
),
cta AS (
    SELECT DISTINCT ap.id_empresa, ap.id_cuenta
    FROM asientos_programados ap
    JOIN asientos_tipo at ON at.id = ap.id_asiento_tipo
    WHERE ap.id_empresa IN (SELECT id FROM emp) AND ap.eliminado = FALSE AND ap.id_cuenta IS NOT NULL
      AND at.codigo IN ('SUBTOTALFACTURAVENTA', 'SUBTOTALRECIBOVENTA', 'DESCUENTOFACTURAVENTA', 'DESCUENTORECIBOVENTA')
),
d AS (
    SELECT v.id_empresa, 'factura_venta'::VARCHAR AS tipo, v.id AS id_doc, v.fecha_emision AS fecha,
           COALESCE(v.total_sin_impuestos, 0) AS monto
    FROM ventas_cabecera v JOIN emp ON emp.id = v.id_empresa
    WHERE v.eliminado = FALSE AND v.estado IN ('autorizado', 'contabilizado') AND v.tipo_ambiente = emp.t
    UNION ALL
    SELECT r.id_empresa, 'recibo_venta', r.id, r.fecha_emision, COALESCE(r.total_sin_impuestos, 0)
    FROM recibos_venta_cabecera r JOIN emp ON emp.id = r.id_empresa
    WHERE r.eliminado = FALSE AND r.estado = 'emitido' AND r.tipo_ambiente = emp.t
    UNION ALL
    SELECT n.id_empresa, 'nota_credito', n.id, n.fecha_emision, -COALESCE(n.total_sin_impuestos, 0)
    FROM notas_credito_cabecera n JOIN emp ON emp.id = n.id_empresa
    WHERE n.eliminado = FALSE AND n.estado IN ('autorizado', 'contabilizado')
      AND (n.tipo_ambiente IS NULL OR n.tipo_ambiente = emp.t)
),
m AS (
    SELECT DISTINCT ON (id_asiento) id_asiento, tipo, id_doc
    FROM (
        SELECT id_asiento_contable AS id_asiento, 'factura_venta'::VARCHAR AS tipo, id AS id_doc
        FROM ventas_cabecera WHERE id_empresa IN (SELECT id FROM emp) AND id_asiento_contable IS NOT NULL
        UNION ALL
        SELECT id_asiento_contable, 'recibo_venta', id
        FROM recibos_venta_cabecera WHERE id_empresa IN (SELECT id FROM emp) AND id_asiento_contable IS NOT NULL
        UNION ALL
        SELECT id_asiento_contable, 'nota_credito', id
        FROM notas_credito_cabecera WHERE id_empresa IN (SELECT id FROM emp) AND id_asiento_contable IS NOT NULL
    ) x
    ORDER BY id_asiento, tipo, id_doc
),
ka AS (
    SELECT ac.id_empresa,
           CASE WHEN ac.modulo_origen IN ('factura_venta', 'recibo_venta', 'nota_credito') AND ac.id_referencia_origen IS NOT NULL
                     THEN ac.modulo_origen::VARCHAR
                WHEN m.id_asiento IS NOT NULL THEN m.tipo
                ELSE 'asiento' END AS tipo,
           CASE WHEN ac.modulo_origen IN ('factura_venta', 'recibo_venta', 'nota_credito') AND ac.id_referencia_origen IS NOT NULL
                     THEN ac.id_referencia_origen
                WHEN m.id_asiento IS NOT NULL THEN m.id_doc
                ELSE ac.id END AS id_doc,
           ac.id AS id_asiento, ac.fecha_asiento, ac.numero_comprobante, ac.concepto, ac.modulo_origen,
           (ad.haber - ad.debe) AS monto
    FROM asientos_contables_detalle ad
    JOIN asientos_contables_cabecera ac ON ac.id = ad.id_asiento
    JOIN emp ON emp.id = ac.id_empresa
    JOIN cta ON cta.id_empresa = ac.id_empresa AND cta.id_cuenta = ad.id_cuenta_contable
    LEFT JOIN m ON m.id_asiento = ac.id
    WHERE ac.estado = 'contabilizado' AND ac.eliminado = FALSE AND ad.eliminado = FALSE
      AND ac.tipo_ambiente = emp.t
      AND COALESCE(ac.modulo_origen, '') NOT IN ('cierre_ejercicio', 'apertura_ejercicio')
),
k AS (
    SELECT id_empresa, tipo, id_doc,
           MIN(fecha_asiento) AS fecha, SUM(monto) AS monto,
           STRING_AGG(DISTINCT numero_comprobante, ', ') AS asientos,
           MIN(modulo_origen) AS modulo_origen, MIN(concepto) AS concepto
    FROM ka GROUP BY 1, 2, 3
),
dd AS (
    SELECT id_empresa, tipo, id_doc, MIN(fecha) AS fecha, SUM(monto) AS monto FROM d GROUP BY 1, 2, 3
),
j AS (
    SELECT COALESCE(dd.id_empresa, k.id_empresa) AS id_empresa,
           COALESCE(dd.tipo, k.tipo) AS tipo, COALESCE(dd.id_doc, k.id_doc) AS id_doc,
           dd.fecha AS fecha_doc, dd.monto AS monto_doc,
           k.fecha AS fecha_asiento, k.monto AS monto_asiento, k.asientos, k.modulo_origen, k.concepto
    FROM dd FULL OUTER JOIN k ON k.id_empresa = dd.id_empresa AND k.tipo = dd.tipo AND k.id_doc = dd.id_doc
),
p AS (
    SELECT j.*,
           CASE WHEN j.fecha_doc BETWEEN par.fi AND par.ff THEN j.monto_doc ELSE 0 END AS efecto_doc,
           CASE WHEN j.fecha_asiento BETWEEN par.fi AND par.ff THEN j.monto_asiento ELSE 0 END AS efecto_contable
    FROM j, par
    WHERE j.fecha_doc BETWEEN par.fi AND par.ff OR j.fecha_asiento BETWEEN par.fi AND par.ff
)
SELECT emp.establecimiento AS estab,
       p.tipo,
       CASE p.tipo
           WHEN 'factura_venta' THEN (SELECT CONCAT(x.establecimiento, '-', x.punto_emision, '-', x.secuencial, ' (', x.estado, ')') FROM ventas_cabecera x WHERE x.id = p.id_doc)
           WHEN 'recibo_venta'  THEN (SELECT CONCAT(x.establecimiento, '-', x.punto_emision, '-', x.secuencial, ' (', x.estado, ')') FROM recibos_venta_cabecera x WHERE x.id = p.id_doc)
           WHEN 'nota_credito'  THEN (SELECT CONCAT(x.establecimiento, '-', x.punto_emision, '-', x.secuencial, ' (', x.estado, ')') FROM notas_credito_cabecera x WHERE x.id = p.id_doc)
       END AS documento,
       p.id_doc,
       TO_CHAR(p.fecha_doc, 'DD-MM-YYYY') AS fecha_doc,
       ROUND(p.monto_doc, 2) AS segun_ventas,
       TO_CHAR(p.fecha_asiento, 'DD-MM-YYYY') AS fecha_asiento,
       p.asientos,
       ROUND(p.monto_asiento, 2) AS segun_contabilidad,
       ROUND(p.efecto_doc - p.efecto_contable, 2) AS diferencia_en_periodo,
       CASE WHEN p.monto_asiento IS NULL THEN 'Documento sin asiento en las cuentas de ventas'
            WHEN p.monto_doc IS NULL AND p.tipo = 'asiento' THEN 'Asiento sin documento (' || COALESCE(p.modulo_origen, 's/origen') || ')'
            WHEN p.monto_doc IS NULL THEN 'Asiento de un documento que Ventas no cuenta (borrador/anulado/eliminado)'
            WHEN ABS(p.monto_doc - p.monto_asiento) > 0.005 THEN 'Monto distinto'
            ELSE 'Fecha en otro período' END AS motivo,
       p.concepto
FROM p
JOIN emp ON emp.id = p.id_empresa
WHERE ABS(p.efecto_doc - p.efecto_contable) > 0.005
ORDER BY emp.establecimiento, ABS(p.efecto_doc - p.efecto_contable) DESC;
