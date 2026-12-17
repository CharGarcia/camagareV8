-- Enlaza las facturas de venta MIGRADAS con su asiento del sistema anterior, que ya está en la
-- base pero quedó sin enlazar (ventas_cabecera.id_asiento_contable vacío). Sin el enlace, el
-- cuadre de Cuentas por Cobrar las mostraba como «Documento sin asiento» y el asiento como
-- «asiento sin documento». No crea ni cambia asientos: solo llena el enlace.
-- Solo enlaza lo que la consulta de revisión marcaba «OK»: asiento vivo, de la misma empresa,
-- con el mismo valor y no enlazado a otra factura. Todas las empresas.
BEGIN;

UPDATE ventas_cabecera v
   SET id_asiento_contable = a.id,
       updated_at = NOW()
  FROM migracion_mysql_map mm
  JOIN migracion_mysql_map mc ON mc.id_empresa = mm.id_empresa AND mc.entidad = 'contabilidad'
                             AND mc.clave_natural = 'FAC' || mm.id_origen
  JOIN asientos_contables_cabecera a ON a.id = mc.id_destino
 WHERE mm.entidad = 'facturas' AND mm.id_destino = v.id AND mm.id_empresa = v.id_empresa
   AND mm.vinculado IS NOT TRUE
   AND v.eliminado = FALSE
   AND v.estado IN ('autorizado', 'contabilizado')
   AND v.id_asiento_contable IS NULL
   AND a.id_empresa = v.id_empresa
   AND a.eliminado = FALSE AND a.estado <> 'anulado'
   AND ABS(a.total_debe - v.importe_total) <= 0.05
   AND NOT EXISTS (SELECT 1 FROM ventas_cabecera o
                    WHERE o.id_asiento_contable = a.id AND o.id <> v.id AND o.eliminado = FALSE);

-- Debe decir UPDATE 85 (79 de 365SECURITY + 6 de SPRINT CAR WASH). Si sale otro número,
-- ejecutar ROLLBACK; y avisar. Si coincide:
COMMIT;
