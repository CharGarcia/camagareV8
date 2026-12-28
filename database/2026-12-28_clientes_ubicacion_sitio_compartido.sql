-- =============================================================================
-- Quita de las fichas de clientes los sitios compartidos (courier, bodega) — EMPRESA 23
-- =============================================================================
-- La app guardaba en la ficha el punto de la última entrega. Cuando el paquete se deja
-- en un courier, el cliente quedaba «ubicado» en el courier. Este script deja SIN
-- UBICACIÓN a esos clientes: sin dato es mejor que con uno equivocado.
--
-- Solo toca ubicaciones automáticas (iguales al punto de una entrega de la app) en un
-- sitio con entregas de 5 clientes distintos o más a 100 m o menos. No toca las puestas
-- a mano. El valor anterior queda en log_sistema (UBICACION_SITIO_COMPARTIDO).
--
-- Ejecutar solo si se confirmó que esos sitios no son donde están los clientes, y
-- DESPUÉS de desplegar el código. Para otra empresa, cambiar el 23.
-- =============================================================================

WITH objetivo AS (
    SELECT 23 AS id_empresa_objetivo
), app AS (
    SELECT cv.id_cliente, e.latitud, e.longitud
      FROM consignaciones_ventas_entregas e
      JOIN consignaciones_ventas cv ON cv.id = e.id_consignacion AND cv.eliminado = false
     WHERE e.id_empresa = (SELECT id_empresa_objetivo FROM objetivo)
       AND e.eliminado = false AND e.canal = 'movil'
       AND e.latitud IS NOT NULL AND e.longitud IS NOT NULL
), cambios AS (
    SELECT c.id, c.id_empresa, c.latitud, c.longitud
      FROM clientes c
     WHERE c.id_empresa = (SELECT id_empresa_objetivo FROM objetivo)
       AND c.eliminado = false AND c.latitud IS NOT NULL AND c.longitud IS NOT NULL
       AND EXISTS (SELECT 1 FROM app a
                    WHERE a.id_cliente = c.id
                      AND round(a.latitud, 6) = round(c.latitud, 6)
                      AND round(a.longitud, 6) = round(c.longitud, 6))
       AND (SELECT COUNT(DISTINCT a.id_cliente) FROM app a
             WHERE 111320 * sqrt(power((c.latitud - a.latitud)::float8, 2)
                   + power((c.longitud - a.longitud)::float8 * cos(radians(c.latitud::float8)), 2)) <= 100) >= 5
), actualizados AS (
    UPDATE clientes c
       SET latitud = NULL, longitud = NULL, geocodificado_en = NULL, updated_at = CURRENT_TIMESTAMP
      FROM cambios x
     WHERE c.id = x.id
    RETURNING c.id
), registro AS (
    INSERT INTO log_sistema (id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, user_agent, created_at)
    SELECT x.id_empresa, 'UBICACION_SITIO_COMPARTIDO', 'clientes', x.id,
           json_build_object('latitud', x.latitud, 'longitud', x.longitud),
           json_build_object('latitud', NULL, 'longitud', NULL),
           'SQL 2026-12-28_clientes_ubicacion_sitio_compartido', CURRENT_TIMESTAMP
      FROM cambios x
    RETURNING 1
)
SELECT (SELECT COUNT(*) FROM actualizados) AS clientes_sin_ubicacion_ahora,
       (SELECT COUNT(*) FROM registro) AS total_en_log;
