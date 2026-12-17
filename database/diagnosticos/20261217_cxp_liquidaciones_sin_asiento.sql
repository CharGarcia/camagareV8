-- Liquidaciones de compra que el botón «Revisar» de Cuentas por Pagar muestra como «Documento
-- sin asiento». El cuadre solo reconoce un asiento CONTABILIZADO, del ambiente actual de la
-- empresa, con modulo_origen 'liquidacion_compra' o enlazado en id_asiento_contable. Esta
-- consulta muestra todos los asientos que tiene cada liquidación y dice por qué no cuenta.
-- Solo lectura. Cambiar el RUC.
WITH emp AS (
    SELECT id, tipo_ambiente::TEXT AS amb FROM empresas WHERE ruc = '1793225118001' AND eliminado = FALSE LIMIT 1
)
SELECT l.establecimiento || '-' || l.punto_emision || '-' || l.secuencial AS liquidacion,
       l.fecha_emision, l.estado AS estado_liquidacion, l.tipo_ambiente AS ambiente_liquidacion,
       l.importe_total, l.id_asiento_contable AS asiento_enlazado,
       a.id AS id_asiento, a.numero_comprobante, a.modulo_origen, a.estado AS estado_asiento,
       a.tipo_ambiente AS ambiente_asiento, a.eliminado AS asiento_eliminado, a.fecha_asiento,
       CASE
           WHEN a.id IS NULL                                   THEN 'No tiene ningún asiento'
           WHEN a.eliminado                                    THEN 'Asiento eliminado'
           WHEN a.estado <> 'contabilizado'                    THEN 'Asiento en estado ' || a.estado
           WHEN COALESCE(a.tipo_ambiente::TEXT, '') <> emp.amb THEN 'Asiento de otro ambiente (' || COALESCE(a.tipo_ambiente::TEXT, 'vacío') || ')'
           WHEN a.modulo_origen <> 'liquidacion_compra' AND a.id <> COALESCE(l.id_asiento_contable, 0)
                                                               THEN 'Asiento de otro módulo sin enlazar'
           ELSE 'El asiento debería contar: revisar sus cuentas'
       END AS por_que_no_cuenta
FROM liquidaciones_cabecera l
JOIN emp ON emp.id = l.id_empresa
LEFT JOIN asientos_contables_cabecera a
       ON a.id_empresa = l.id_empresa
      AND (   (a.modulo_origen = 'liquidacion_compra' AND a.id_referencia_origen = l.id)
           OR a.id = l.id_asiento_contable)
WHERE l.eliminado = FALSE
  AND COALESCE(LOWER(l.estado), '') NOT LIKE 'anulad%'
  AND NOT EXISTS (
      SELECT 1 FROM asientos_contables_cabecera ok
       WHERE ok.id_empresa = l.id_empresa AND ok.eliminado = FALSE AND ok.estado = 'contabilizado'
         AND ok.tipo_ambiente::TEXT = emp.amb
         AND (   (ok.modulo_origen = 'liquidacion_compra' AND ok.id_referencia_origen = l.id)
              OR ok.id = l.id_asiento_contable))
ORDER BY l.fecha_emision, liquidacion, a.id;
