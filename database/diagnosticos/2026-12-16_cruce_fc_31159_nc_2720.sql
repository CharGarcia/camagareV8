-- Diagnóstico (solo lectura): factura 001-001-000031159 vs NC 001-101-000002720, RUC 1792708389001.
-- El sistema cruza la NC con la factura por: misma id_empresa
--   + num_doc_modificado normalizado = establecimiento-punto-secuencial de la factura
--   + NC con estado <> 'anulado' y eliminado = false.   (AbonosVentaSql::cteNotasPorFactura)

-- Consulta 1: ambos documentos en todas las empresas (establecimientos) de ese RUC.
SELECT 'FACTURA' AS doc, e.id AS id_empresa, e.establecimiento AS estab_empresa,
       v.id, v.establecimiento || '-' || v.punto_emision || '-' || v.secuencial AS numero,
       NULL::text AS num_doc_modificado, v.id_cliente, v.importe_total,
       v.estado, v.tipo_ambiente, v.eliminado
FROM ventas_cabecera v
JOIN empresas e ON e.id = v.id_empresa
WHERE e.ruc = '1792708389001'
  AND ltrim(v.secuencial::text, '0') = '31159'
  AND v.establecimiento::text LIKE '%1' AND v.punto_emision::text LIKE '%1'
UNION ALL
SELECT 'NOTA CREDITO', e.id, e.establecimiento,
       nc.id, nc.establecimiento || '-' || nc.punto_emision || '-' || nc.secuencial,
       nc.num_doc_modificado, nc.id_cliente, nc.importe_total,
       nc.estado, nc.tipo_ambiente, nc.eliminado
FROM notas_credito_cabecera nc
JOIN empresas e ON e.id = nc.id_empresa
WHERE e.ruc = '1792708389001'
  AND ltrim(nc.secuencial::text, '0') = '2720'
  AND nc.punto_emision::text LIKE '%101';

-- Resultado consulta 1: factura id 92430 = 001-101-000031159; NC id 4500 apunta a 001-001-000031159
-- (punto de emisión 001 en vez de 101). Misma empresa 23, cliente 4985, ambos autorizados.

-- Consulta 2: ¿qué número de sustento dice el XML autorizado de la NC?
SELECT nc.id, nc.num_doc_modificado, nc.fecha_emision_docs_sustento, nc.numero_autorizacion,
       substring(nc.detalle_xml from '<numDocModificado>([^<]*)</numDocModificado>') AS num_doc_en_xml,
       substring(nc.detalle_xml from '<fechaEmisionDocSustento>([^<]*)</fechaEmisionDocSustento>') AS fecha_sustento_xml,
       (nc.detalle_xml IS NULL) AS sin_xml,
       nc.created_at, nc.created_by, u.nombre AS creado_por
FROM notas_credito_cabecera nc
LEFT JOIN usuarios u ON u.id = nc.created_by
WHERE nc.id = 4500 AND nc.id_empresa = 23;

-- Resultado consulta 2: el XML de la NC 4500 también dice numDocModificado = 001-001-000031159
-- (fecha sustento 10/09/2026). Sin numero_autorizacion. Creada 2026-12-11 16:06 por usuario 23.

-- OPCIÓN B (solo si el usuario decide cruzarla en el sistema aunque el XML diga otro número):
-- Toca datos: 1 fila. Reversible: volver a poner '001-001-000031159'.
-- BEGIN;
-- UPDATE notas_credito_cabecera
--    SET num_doc_modificado = '001-101-000031159', updated_at = NOW()
--  WHERE id = 4500 AND id_empresa = 23 AND num_doc_modificado = '001-001-000031159';
-- -- debe decir UPDATE 1
-- COMMIT;
-- Comprobación: SELECT id, num_doc_modificado FROM notas_credito_cabecera WHERE id = 4500;
