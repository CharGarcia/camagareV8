-- Diagnóstico (solo lectura): saldos iniciales CxC de INSTITUTO CAMBRIDGE S.A.
-- Empresa RUC 1717136574001. No modifica datos.
-- Consulta 1: a qué cliente (id) quedó enlazado cada saldo inicial y cuánto saldo le queda.

SELECT s.id_empresa,
       e.establecimiento,
       e.tipo_ambiente           AS ambiente_empresa,
       s.id                      AS id_saldo_inicial,
       s.nro_documento,
       s.fecha_emision,
       s.id_cliente,
       c.nombre                  AS cliente_enlazado,
       c.identificacion          AS ident_cliente_enlazado,
       c.eliminado               AS cliente_eliminado,
       s.nombre_cliente          AS nombre_en_saldo,
       s.ruc_cliente             AS ruc_en_saldo,
       s.saldo_inicial,
       s.saldo_pendiente         AS saldo_pendiente_guardado,
       s.estado,
       (SELECT COALESCE(SUM(d.monto_cobrado), 0)
          FROM ingresos_detalle d
          JOIN ingresos_cabecera i ON i.id = d.id_ingreso
         WHERE d.tipo_documento = 'SALDO_INICIAL'
           AND d.id_referencia_documento = s.id
           AND i.estado <> 'anulado' AND i.eliminado = false) AS cobrado_en_ingresos
FROM saldos_iniciales_cxc s
JOIN empresas e      ON e.id = s.id_empresa
LEFT JOIN clientes c ON c.id = s.id_cliente
WHERE e.ruc = '1717136574001'
  AND s.eliminado = false
  AND (s.nombre_cliente ILIKE '%CAMBRIDGE%' OR c.nombre ILIKE '%CAMBRIDGE%')
ORDER BY s.id_empresa, s.fecha_emision, s.id;
