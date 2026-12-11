-- ============================================================================
--  20261211_diagnostico_existencias_lento.sql
--  Reporte de Inventarios → pestaña Existencias ("En general", sin agrupar) tarda mucho.
--  SOLO LECTURA: no modifica ni borra nada. EXPLAIN ANALYZE ejecuta el SELECT del
--  reporte (el mismo que corre al pulsar «Mostrar») y devuelve en qué se fue el tiempo.
--
--  CÓMO EJECUTARLO EN pgAdmin (Query Tool):
--   1. Sacar el id de la empresa (seleccionar SOLO esta línea y F5):
--        SELECT id, ruc, nombre FROM empresas WHERE ruc = '1792708389001';
--      y en la ÚLTIMA línea del archivo cambiar PONER_AQUI_EL_ID por ese número
--      (sin cambiarlo, el archivo da error a propósito).
--   2. Seleccionar TODO el archivo y pulsar F5.
--   3. Copiar TODAS las filas del resultado (QUERY PLAN) y pegármelas.
--  Si se ejecuta dos veces seguidas, el DEALLOCATE del inicio evita el error
--  "prepared statement already exists".
-- ============================================================================

DEALLOCATE ALL;

PREPARE existencias(integer) AS
SELECT * FROM (
            SELECT t.*, (t.stock_actual * t.costo_unitario) AS valor_total,
                   (t.stock_actual + t.consignado) AS stock_total,
                   CASE
                       WHEN t.stock_actual <= 0 THEN 'QUIEBRE'
                       WHEN t.stock_minimo > 0 AND t.stock_actual <= t.stock_minimo THEN 'ALERTA'
                       WHEN t.stock_maximo > 0 AND t.stock_actual > t.stock_maximo THEN 'EXCESO'
                       ELSE 'NORMAL'
                   END AS estado_stock
            FROM (
            WITH consignado_agg_lineas AS MATERIALIZED (
                    SELECT cvd.id, cvd.id_empresa, cvd.id_producto, cvd.id_bodega, cvd.cantidad,
                           cvd.lote, cvd.nup, cvd.fecha_caducidad
                    FROM consignaciones_ventas_detalles cvd
                    INNER JOIN consignaciones_ventas cv ON cv.id = cvd.id_consignacion
                    WHERE cvd.id_empresa = $1 AND cvd.eliminado = false
                      AND cv.eliminado = false AND COALESCE(cv.estado, '') <> 'Anulada'
                ),
                consignado_agg AS (
                    SELECT l.id_empresa, l.id_producto, l.id_bodega,
                           SUM(l.cantidad - COALESCE(ret.total, 0) - COALESCE(fac.total, 0) - COALESCE(cam.total, 0)) AS consignado
                    FROM consignado_agg_lineas l
                    LEFT JOIN (SELECT rcd.id_consignacion_detalle AS id, SUM(rcd.cantidad) AS total
                FROM retornos_cv_detalles rcd
                INNER JOIN retornos_cv rc ON rc.id = rcd.id_retorno
                WHERE rcd.id_consignacion_detalle IN (SELECT id FROM consignado_agg_lineas)
                  AND rcd.eliminado = false AND rc.eliminado = false AND rc.estado = 'Emitida'
                GROUP BY rcd.id_consignacion_detalle) ret ON ret.id = l.id
                    LEFT JOIN (SELECT cfd.id_consignacion_detalle AS id, SUM(cfd.cantidad) AS total
                FROM consignaciones_facturas_detalles cfd
                INNER JOIN consignaciones_facturas cf ON cf.id = cfd.id_consignacion_factura
                WHERE cfd.id_consignacion_detalle IN (SELECT id FROM consignado_agg_lineas)
                  AND cfd.eliminado = false AND cf.eliminado = false AND cf.estado = 'facturada'
                GROUP BY cfd.id_consignacion_detalle) fac ON fac.id = l.id
                    LEFT JOIN (SELECT cd.id_origen_detalle AS id, SUM(cd.cantidad) AS total
                FROM cambios_producto_cv_detalles cd
                INNER JOIN cambios_producto_cv cc ON cc.id = cd.id_cambio
                WHERE cd.tipo_linea = 'entrega' AND cd.origen_tipo = 'CONSIGNACION'
                  AND cd.id_origen_detalle IN (SELECT id FROM consignado_agg_lineas)
                  AND cd.eliminado = false AND cc.eliminado = false AND cc.estado = 'Emitida' AND NOT EXISTS (SELECT 1
                                   FROM consignaciones_facturas_detalles rfd
                                   INNER JOIN consignaciones_facturas rf ON rf.id = rfd.id_consignacion_factura
                                  WHERE rfd.id_cambio_detalle = cd.id
                                    AND rfd.eliminado = false AND rf.eliminado = false AND rf.estado = 'facturada')
                GROUP BY cd.id_origen_detalle) cam ON cam.id = l.id
                    GROUP BY l.id_empresa, l.id_producto, l.id_bodega
                )
            SELECT * FROM (
                SELECT u.id_producto, u.id_bodega, COALESCE(u.stock_minimo, 0) AS stock_minimo,
                       COALESCE(u.stock_maximo, 0) AS stock_maximo,
                       p.codigo AS producto_codigo, p.nombre AS producto_nombre,
                       p.id_categoria, COALESCE(cat.nombre, 'Sin categoría') AS categoria_nombre,
                       p.id_marca, COALESCE(mar.nombre, 'Sin marca') AS marca_nombre,
                       b.nombre AS bodega_nombre,
                       -- Stock en vivo (suma del kardex), no el pb.stock_actual cacheado: ese
                       -- puede desincronizarse si algo toca productos_bodegas sin pasar por el
                       -- kardex — mismo motivo que el Saldo de Movimientos.
                       COALESCE(u.stock_actual, 0) AS stock_actual,
                       -- Costo del kardex; si no lo hay (sin movimientos o último costo 0),
                       -- el costo de la ficha del producto.
                       COALESCE(NULLIF(u.costo_unitario, 0), p.costo_producto, 0) AS costo_unitario,
                       COALESCE(ca.consignado, 0) AS consignado
                FROM (
                    SELECT CAST($1 AS integer) AS id_empresa,
                           COALESCE(ka.id_producto, pb.id_producto) AS id_producto,
                           COALESCE(ka.id_bodega, pb.id_bodega) AS id_bodega,
                           pb.stock_minimo, pb.stock_maximo,
                           ka.stock_actual, ka.costo_unitario
                    FROM (
                        SELECT id_producto, id_bodega,
                               SUM(cantidad) AS stock_actual,
                               (MAX(ARRAY[EXTRACT(EPOCH FROM fecha_movimiento), id, costo_unitario]))[3] AS costo_unitario
                        FROM inventario_kardex
                        WHERE id_empresa = $1 AND eliminado = false
                        GROUP BY id_producto, id_bodega
                    ) ka
                    FULL JOIN (
                        SELECT id_producto, id_bodega, stock_minimo, stock_maximo
                        FROM productos_bodegas
                        WHERE id_empresa = $1 AND eliminado = false
                    ) pb ON pb.id_producto = ka.id_producto AND pb.id_bodega = ka.id_bodega
                ) u
                INNER JOIN productos p ON p.id = u.id_producto AND p.id_empresa = u.id_empresa
                INNER JOIN bodegas b ON b.id = u.id_bodega
                LEFT JOIN categorias cat ON cat.id = p.id_categoria
                LEFT JOIN marcas mar ON mar.id = p.id_marca
                LEFT JOIN consignado_agg ca ON ca.id_producto = u.id_producto
                    AND ca.id_bodega = u.id_bodega AND ca.id_empresa = u.id_empresa
                WHERE u.id_empresa = $1
                   AND p.eliminado = false AND p.inventariable = true
                   AND b.eliminado = false
            ) base
        ) t
        ) e WHERE 1=1 ORDER BY e.producto_nombre ASC, e.producto_nombre ASC, e.bodega_nombre ASC LIMIT 5001;

EXPLAIN (ANALYZE, BUFFERS, SETTINGS) EXECUTE existencias(23);
