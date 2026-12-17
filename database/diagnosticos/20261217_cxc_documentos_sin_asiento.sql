-- Cuadre de Cuentas por Cobrar: facturas e ingresos (cobros) de 2026 que el cuadre marca
-- como «documento sin asiento». Por cada uno, si existe ALGÚN asiento suyo (en cualquier
-- estado o ambiente) y por qué no cuenta. Solo lectura. Cambiar el RUC.
WITH emp AS (
    SELECT id, CAST(tipo_ambiente AS VARCHAR(1)) AS amb FROM empresas WHERE ruc = '1793225118001' AND eliminado = FALSE LIMIT 1
),
docs AS (
    SELECT 'factura_venta' AS tipo, v.id, v.fecha_emision, v.estado, v.tipo_ambiente::TEXT AS amb_doc,
           v.establecimiento || '-' || v.punto_emision || '-' || v.secuencial AS numero, v.id_asiento_contable
    FROM ventas_cabecera v, emp
    WHERE v.id_empresa = emp.id AND v.eliminado = FALSE AND v.fecha_emision >= '2026-01-01'
    UNION ALL
    SELECT 'ingreso', i.id, i.fecha_emision, i.estado, i.tipo_ambiente::TEXT,
           i.establecimiento || '-' || i.punto_emision || '-' || i.secuencial, i.id_asiento_contable
    FROM ingresos_cabecera i, emp
    WHERE i.id_empresa = emp.id AND i.eliminado = FALSE AND i.estado NOT IN ('anulado', 'en_revision')
      AND i.fecha_emision >= '2026-01-01'
)
SELECT d.tipo, d.numero, d.fecha_emision, d.estado AS estado_doc, d.amb_doc, d.id_asiento_contable,
       ac.id AS id_asiento, ac.numero_comprobante, ac.fecha_asiento, ac.estado AS estado_asiento,
       ac.tipo_ambiente AS amb_asiento, ac.eliminado AS asiento_eliminado, ac.modulo_origen,
       CASE WHEN ac.id IS NULL THEN 'NO TIENE NINGÚN ASIENTO'
            WHEN ac.eliminado THEN 'asiento eliminado'
            WHEN ac.estado <> 'contabilizado' THEN 'asiento en estado ' || ac.estado
            WHEN ac.tipo_ambiente::TEXT <> (SELECT amb FROM emp) THEN 'asiento de otro ambiente (' || ac.tipo_ambiente || ')'
            ELSE 'asiento válido' END AS diagnostico
FROM docs d
LEFT JOIN asientos_contables_cabecera ac
       ON ac.id_empresa = (SELECT id FROM emp)
      AND (ac.id = d.id_asiento_contable
           OR (ac.modulo_origen = d.tipo AND ac.id_referencia_origen = d.id))
WHERE NOT EXISTS (
    SELECT 1 FROM asientos_contables_cabecera v
    WHERE v.id_empresa = (SELECT id FROM emp) AND v.eliminado = FALSE AND v.estado = 'contabilizado'
      AND v.tipo_ambiente::TEXT = (SELECT amb FROM emp)
      AND (v.id = d.id_asiento_contable OR (v.modulo_origen = d.tipo AND v.id_referencia_origen = d.id))
)
ORDER BY d.fecha_emision, d.tipo, d.numero;
