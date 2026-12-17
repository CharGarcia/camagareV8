-- Facturas autorizadas SIN asiento que el aviso de «asientos pendientes» no cuenta. Dice, por
-- cada una, cuál regla la deja fuera (SincronizadorAsientosService::construirExclusionMigracion).
-- Solo lectura. Cambiar el RUC.
WITH emp AS (
    SELECT id FROM empresas WHERE ruc = '1793225118001' AND eliminado = FALSE LIMIT 1
)
SELECT v.establecimiento || '-' || v.punto_emision || '-' || v.secuencial AS factura,
       v.fecha_emision, v.estado, v.importe_total, v.id_asiento_contable,
       mm.id_origen AS id_sistema_anterior, mm.vinculado,
       (mm.id IS NOT NULL) AS es_migrada,
       mc.id_destino AS id_asiento_historico,
       ah.estado AS estado_asiento_historico, ah.eliminado AS asiento_historico_eliminado,
       (pc.id IS NOT NULL) AS periodo_cerrado,
       CASE
           WHEN mm.id IS NOT NULL AND mm.vinculado IS NOT TRUE AND mc.id IS NOT NULL
                THEN 'Migrada: el sistema anterior tiene su asiento (FAC' || mm.id_origen || '), así que no se genera; '
                     || CASE WHEN ah.id IS NULL THEN 'pero ese asiento NO está en la base'
                             WHEN ah.eliminado OR ah.estado = 'anulado' THEN 'pero ese asiento está anulado/eliminado'
                             ELSE 'y existe, pero no está enlazado a la factura' END
           WHEN mm.id IS NOT NULL AND mm.vinculado IS NOT TRUE AND pc.id IS NOT NULL
                THEN 'Migrada y en período cerrado'
           WHEN pc.id IS NOT NULL THEN 'Período contable cerrado'
           ELSE 'Debería salir en el aviso'
       END AS por_que_no_sale
FROM ventas_cabecera v
JOIN emp ON emp.id = v.id_empresa
LEFT JOIN migracion_mysql_map mm ON mm.entidad = 'facturas' AND mm.id_destino = v.id AND mm.id_empresa = v.id_empresa
LEFT JOIN migracion_mysql_map mc ON mc.id_empresa = v.id_empresa AND mc.entidad = 'contabilidad'
                                AND mc.clave_natural = 'FAC' || mm.id_origen
LEFT JOIN asientos_contables_cabecera ah ON ah.id = mc.id_destino
LEFT JOIN periodos_contables pc ON pc.id_empresa = v.id_empresa AND pc.eliminado = FALSE AND pc.status = 0
                               AND v.fecha_emision::DATE BETWEEN pc.fecha_inicial AND pc.fecha_final
WHERE v.eliminado = FALSE
  AND v.estado IN ('autorizado', 'contabilizado')
  AND v.fecha_emision >= '2026-01-01'
  AND NOT EXISTS (
      SELECT 1 FROM asientos_contables_cabecera a
      WHERE a.id_empresa = v.id_empresa AND a.eliminado = FALSE AND a.estado <> 'anulado'
        AND (a.id = v.id_asiento_contable OR (a.modulo_origen = 'factura_venta' AND a.id_referencia_origen = v.id))
  )
ORDER BY v.fecha_emision, factura;
