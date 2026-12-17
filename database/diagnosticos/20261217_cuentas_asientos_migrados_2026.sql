-- =====================================================================================
-- Diagnóstico (SOLO LECTURA): cuentas que usan los asientos MIGRADOS de 2026 enlazados a
-- documentos (facturas, recibos, NC de venta, compras, liquidaciones) y que NO están
-- configuradas en ningún concepto de Configuración Contable de esa empresa.
--
-- Esas cuentas son las que hacen que el «Cuadre» de Estados Financieros marque documentos
-- bien contabilizados como descuadre:
--   - 4.x / 5.x / 6.x → Estado de Resultados (ya resuelto en el código: grupos_migrados).
--   - 1.x / 2.x       → Estado de Situación (CxC, CxP, Inventarios): pendiente de decidir.
-- Una fila por empresa (establecimiento), tipo de documento y cuenta. No modifica nada.
-- =====================================================================================
WITH mig AS (
    SELECT v.id_empresa, 'Factura de venta'::TEXT AS documento, v.id_asiento_contable AS id_asiento
    FROM ventas_cabecera v WHERE v.eliminado = FALSE AND v.id_asiento_contable IS NOT NULL
    UNION ALL
    SELECT r.id_empresa, 'Recibo de venta', r.id_asiento_contable
    FROM recibos_venta_cabecera r WHERE r.eliminado = FALSE AND r.id_asiento_contable IS NOT NULL
    UNION ALL
    SELECT n.id_empresa, 'Nota de crédito venta', n.id_asiento_contable
    FROM notas_credito_cabecera n WHERE n.eliminado = FALSE AND n.id_asiento_contable IS NOT NULL
    UNION ALL
    SELECT c.id_empresa, 'Compra', c.id_asiento_contable
    FROM compras_cabecera c WHERE c.eliminado = FALSE AND c.id_asiento_contable IS NOT NULL
    UNION ALL
    SELECT l.id_empresa, 'Liquidación de compra', l.id_asiento_contable
    FROM liquidaciones_cabecera l WHERE l.eliminado = FALSE AND l.id_asiento_contable IS NOT NULL
),
lin AS (
    SELECT mig.id_empresa, mig.documento, ad.id_cuenta_contable, ac.id AS id_asiento, ad.debe, ad.haber
    FROM mig
    JOIN asientos_contables_cabecera ac ON ac.id = mig.id_asiento AND ac.id_empresa = mig.id_empresa
    JOIN asientos_contables_detalle ad ON ad.id_asiento = ac.id AND ad.eliminado = FALSE
    WHERE ac.modulo_origen = 'migracion' AND ac.eliminado = FALSE AND ac.estado = 'contabilizado'
      AND ac.fecha_asiento BETWEEN '2026-01-01' AND '2026-12-31'
),
conf AS (
    SELECT DISTINCT ap.id_empresa, ap.id_cuenta
    FROM asientos_programados ap
    WHERE ap.eliminado = FALSE AND ap.id_cuenta IS NOT NULL
)
SELECT e.ruc, e.nombre, e.establecimiento, e.id AS id_empresa,
       lin.documento,
       pc.codigo, pc.nombre AS cuenta,
       CASE LEFT(pc.codigo, 1)
            WHEN '4' THEN 'Resultados: ingresos'
            WHEN '5' THEN 'Resultados: costos'
            WHEN '6' THEN 'Resultados: gastos'
            WHEN '1' THEN 'Situación: activo'
            WHEN '2' THEN 'Situación: pasivo'
            ELSE 'Otro' END AS grupo,
       COUNT(DISTINCT lin.id_asiento) AS asientos,
       ROUND(SUM(lin.debe), 2) AS debe,
       ROUND(SUM(lin.haber), 2) AS haber
FROM lin
JOIN empresas e ON e.id = lin.id_empresa
JOIN plan_cuentas pc ON pc.id = lin.id_cuenta_contable
WHERE NOT EXISTS (SELECT 1 FROM conf WHERE conf.id_empresa = lin.id_empresa AND conf.id_cuenta = lin.id_cuenta_contable)
GROUP BY e.ruc, e.nombre, e.establecimiento, e.id, lin.documento, pc.codigo, pc.nombre
ORDER BY e.ruc, e.establecimiento, lin.documento, pc.codigo;
