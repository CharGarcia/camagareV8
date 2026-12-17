-- Diagnóstico (SOLO LECTURA): cómo están armados los asientos migrados con cuentas mal
-- puestas, para decidir la cuenta correcta antes de corregir. No modifica nada.
--   A: STRADAXPRES (123)  compras con «CLIENTE A» (1.1.2.01.001)
--   B: MARIN GOMEZ (217)  compras con «Aporte Personal 9.35%» / «Prestamo Quirografario»
--   C: MARIN GOMEZ (217)  facturas con «Préstamos Empleados» (1.1.3.01.001)
--   D: MAFRE (215)        facturas con «Iva Pagado» (1.1.3.01.007) al haber
WITH docs AS (
    SELECT c.id_empresa, 'compra'::TEXT AS doc, c.tipo_comprobante, c.id_asiento_contable AS id_asiento
    FROM compras_cabecera c WHERE c.eliminado = FALSE AND c.id_asiento_contable IS NOT NULL AND c.id_empresa IN (123, 217)
    UNION ALL
    SELECT v.id_empresa, 'factura', NULL, v.id_asiento_contable
    FROM ventas_cabecera v WHERE v.eliminado = FALSE AND v.id_asiento_contable IS NOT NULL AND v.id_empresa IN (217, 215)
),
casos AS (
    SELECT DISTINCT
           CASE WHEN d.id_empresa = 123 AND d.doc = 'compra'  AND pc.codigo = '1.1.2.01.001' THEN 'A'
                WHEN d.id_empresa = 217 AND d.doc = 'compra'  AND pc.codigo IN ('6.1.1.03.001', '6.1.1.03.004') THEN 'B'
                WHEN d.id_empresa = 217 AND d.doc = 'factura' AND pc.codigo = '1.1.3.01.001' THEN 'C'
                WHEN d.id_empresa = 215 AND d.doc = 'factura' AND pc.codigo = '1.1.3.01.007' THEN 'D' END AS caso,
           d.id_empresa, d.tipo_comprobante, ac.id AS id_asiento
    FROM docs d
    JOIN asientos_contables_cabecera ac ON ac.id = d.id_asiento AND ac.id_empresa = d.id_empresa
    JOIN asientos_contables_detalle ad ON ad.id_asiento = ac.id AND ad.eliminado = FALSE
    JOIN plan_cuentas pc ON pc.id = ad.id_cuenta_contable
    WHERE ac.modulo_origen = 'migracion' AND ac.eliminado = FALSE AND ac.estado = 'contabilizado'
      AND ac.fecha_asiento BETWEEN '2026-01-01' AND '2026-12-31'
)
SELECT ca.caso, ca.id_empresa,
       STRING_AGG(DISTINCT COALESCE(ca.tipo_comprobante, '-'), ', ') AS tipos_comprobante,
       pc.codigo, pc.nombre AS cuenta,
       COUNT(DISTINCT ca.id_asiento) AS asientos,
       ROUND(SUM(ad.debe), 2) AS debe, ROUND(SUM(ad.haber), 2) AS haber,
       MIN(ca.id_asiento) AS ejemplo_id_asiento
FROM casos ca
JOIN asientos_contables_detalle ad ON ad.id_asiento = ca.id_asiento AND ad.eliminado = FALSE
JOIN plan_cuentas pc ON pc.id = ad.id_cuenta_contable
WHERE ca.caso IS NOT NULL
GROUP BY ca.caso, ca.id_empresa, pc.codigo, pc.nombre
ORDER BY ca.caso, pc.codigo;
