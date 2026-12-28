-- =============================================================================
-- Ubicación confiable de clientes a partir de las entregas de la app
-- =============================================================================
-- Hasta el 28-12-2026 cada entrega de consignación hecha en la app reemplazaba la
-- ubicación de la ficha del cliente, aunque se hubiera confirmado desde otro sitio.
-- Este script corrige UNA VEZ las fichas actuales con el lugar que se repite en días
-- distintos. Las entregas nuevas ya siguen esa regla en el código
-- (ClienteUbicacionService / ClienteUbicacionRepository: mismas condiciones).
--
-- NO toca: ubicaciones puestas a mano (no coinciden con ninguna entrega) ni clientes
-- sin un lugar repetido. Cada cambio queda en log_sistema con el valor anterior.
-- Ejecutar DESPUÉS de desplegar el código. Se puede repetir: la segunda vez cambia 0.
-- Aplica a todas las empresas.
-- Ajuste del mismo día: no cuenta los sitios compartidos por 5 clientes o más (courier,
-- bodega). Las fichas que ya quedaron ahí: 2026-12-28_clientes_ubicacion_sitio_compartido.sql
-- =============================================================================

WITH app AS (
    SELECT e.id, e.id_empresa, cv.id_cliente, e.latitud, e.longitud, e.precision_m,
           e.capturado_en, e.created_by
      FROM consignaciones_ventas_entregas e
      JOIN consignaciones_ventas cv ON cv.id = e.id_consignacion AND cv.eliminado = false
     WHERE e.eliminado = false AND e.canal = 'movil'
       AND e.latitud IS NOT NULL AND e.longitud IS NOT NULL
), util AS (
    -- Precisas y no confirmadas en bloque (otro cliente, mismo usuario, < 100 m, 10 min).
    SELECT a.*
      FROM app a
     WHERE COALESCE(a.precision_m, 0) <= 100
       AND NOT EXISTS (
            SELECT 1 FROM app o
             WHERE o.id_empresa = a.id_empresa AND o.created_by = a.created_by
               AND o.id_cliente <> a.id_cliente
               AND o.capturado_en BETWEEN a.capturado_en - interval '10 minutes'
                                      AND a.capturado_en + interval '10 minutes'
               AND 111320 * sqrt(power((a.latitud - o.latitud)::float8, 2)
                   + power((a.longitud - o.longitud)::float8 * cos(radians(a.latitud::float8)), 2)) < 100)
       -- Ni en un sitio compartido por muchos clientes.
       AND (SELECT COUNT(DISTINCT s.id_cliente) FROM app s
             WHERE s.id_empresa = a.id_empresa
               AND 111320 * sqrt(power((a.latitud - s.latitud)::float8, 2)
                   + power((a.longitud - s.longitud)::float8 * cos(radians(a.latitud::float8)), 2)) <= 100) < 5
), grupos AS (
    SELECT a.id, a.id_empresa, a.id_cliente, a.latitud, a.longitud, a.precision_m,
           COUNT(DISTINCT b.capturado_en::date) AS dias, COUNT(*) AS n
      FROM util a
      JOIN util b ON b.id_empresa = a.id_empresa AND b.id_cliente = a.id_cliente
       AND 111320 * sqrt(power((a.latitud - b.latitud)::float8, 2)
           + power((a.longitud - b.longitud)::float8 * cos(radians(a.latitud::float8)), 2)) <= 150
     GROUP BY a.id, a.id_empresa, a.id_cliente, a.latitud, a.longitud, a.precision_m
), confiable AS (
    SELECT DISTINCT ON (id_empresa, id_cliente) *
      FROM grupos
     WHERE dias >= 2
     ORDER BY id_empresa, id_cliente, dias DESC, n DESC, precision_m ASC NULLS LAST, id DESC
), cambios AS (
    SELECT c.id, c.id_empresa, c.latitud AS lat_antes, c.longitud AS lon_antes,
           k.latitud, k.longitud, k.dias
      FROM clientes c
      JOIN confiable k ON k.id_empresa = c.id_empresa AND k.id_cliente = c.id
     WHERE c.eliminado = false
       AND (c.latitud IS NULL OR c.longitud IS NULL OR (
            (round(c.latitud, 6), round(c.longitud, 6)) IS DISTINCT FROM (round(k.latitud, 6), round(k.longitud, 6))
            AND EXISTS (SELECT 1 FROM consignaciones_ventas_entregas e
                          JOIN consignaciones_ventas cv ON cv.id = e.id_consignacion
                         WHERE cv.id_empresa = c.id_empresa AND cv.id_cliente = c.id AND e.canal = 'movil'
                           AND round(e.latitud, 6) = round(c.latitud, 6)
                           AND round(e.longitud, 6) = round(c.longitud, 6))))
), actualizados AS (
    UPDATE clientes c
       SET latitud = x.latitud, longitud = x.longitud,
           geocodificado_en = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
      FROM cambios x
     WHERE c.id = x.id
    RETURNING c.id
), registro AS (
    INSERT INTO log_sistema (id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, user_agent, created_at)
    SELECT x.id_empresa, 'UBICACION_POR_ENTREGAS', 'clientes', x.id,
           json_build_object('latitud', x.lat_antes, 'longitud', x.lon_antes),
           json_build_object('latitud', x.latitud, 'longitud', x.longitud, 'dias_coincidentes', x.dias),
           'SQL 2026-12-28_clientes_ubicacion_confiable', CURRENT_TIMESTAMP
      FROM cambios x
    RETURNING 1
)
SELECT x.id_empresa, COUNT(*) AS clientes_corregidos,
       COUNT(*) FILTER (WHERE x.lat_antes IS NULL) AS no_tenian_ubicacion,
       COUNT(*) FILTER (WHERE 111320 * sqrt(power((x.latitud - x.lat_antes)::float8, 2)
           + power((x.longitud - x.lon_antes)::float8, 2)) > 300) AS estaban_a_mas_de_300_m,
       (SELECT COUNT(*) FROM actualizados) AS total_actualizados,
       (SELECT COUNT(*) FROM registro) AS total_en_log
  FROM cambios x
 GROUP BY x.id_empresa
 ORDER BY 2 DESC;
