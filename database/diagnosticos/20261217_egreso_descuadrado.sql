-- Egreso que no genera asiento: «El asiento no está cuadrado. Total Debe (1972.42) no
-- coincide con Total Haber (1932.37)». Lista lo que paga (Debe) y cómo se paga (Haber),
-- con los totales de cada lado. Solo lectura. Cambiar el RUC y el número del egreso.
WITH eg AS (
    SELECT e.id, e.monto_total, e.estado, e.fecha_emision, e.tipo_egreso, e.id_egreso_concepto
    FROM egresos_cabecera e
    JOIN empresas em ON em.id = e.id_empresa AND em.ruc = '1793225118001'
    WHERE e.eliminado = FALSE
      AND COALESCE(e.establecimiento, '') || '-' || COALESCE(e.punto_emision, '') || '-' || LPAD(e.secuencial, 9, '0') = '001-001-000000293'
)
SELECT 'PAGA (Debe)' AS lado, d.tipo_documento AS tipo, d.numero_documento AS documento, d.descripcion,
       d.monto_documento, d.monto_pagado AS valor, pc.codigo || ' ' || pc.nombre AS cuenta_de_la_linea,
       SUM(d.monto_pagado) OVER () AS total_lado, eg.monto_total AS total_egreso, eg.estado, eg.fecha_emision
FROM eg
JOIN egresos_detalle d ON d.id_egreso = eg.id AND d.eliminado = FALSE
LEFT JOIN plan_cuentas pc ON pc.id = d.id_cuenta_contable
UNION ALL
SELECT 'FORMA DE PAGO (Haber)', fp.nombre, p.referencia, p.tipo_operacion_bancaria,
       NULL, p.monto, NULL,
       SUM(p.monto) OVER (), eg.monto_total, eg.estado, eg.fecha_emision
FROM eg
JOIN egresos_pagos p ON p.id_egreso = eg.id AND p.eliminado = FALSE
LEFT JOIN empresa_formas_pago fp ON fp.id = p.id_forma_pago
ORDER BY 1 DESC, 2, 3;
