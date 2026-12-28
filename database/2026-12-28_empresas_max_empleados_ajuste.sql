-- ============================================================================
-- Empresas que ya superan su cupo: subirlo a los empleados activos que tienen hoy
-- ----------------------------------------------------------------------------
-- Ejecutar UNA SOLA VEZ, después de 2026-12-28_empresas_max_empleados.sql y antes
-- de desplegar. Ejemplo: 12 activos con cupo 5 → cupo 12.
--
-- Solo SUBE el cupo de las empresas excedidas; las demás no cambian. No toca
-- empleados. No repetirlo más adelante: subiría también a las empresas a las que
-- se les haya bajado el cupo a propósito.
--
-- El resultado es la lista de empresas ajustadas: guárdela (botón «Save results to
-- file» de pgAdmin) para revisar cuánto cobrar a cada una.
--
-- pgAdmin: Query Tool → pegar todo el archivo → ejecutar (F5).
-- ============================================================================

UPDATE empresas e
   SET max_empleados = x.activos
  FROM (SELECT em.id_empresa, COUNT(*)::int AS activos
          FROM empleados em
         WHERE em.eliminado = false AND em.estado = 'activo'
         GROUP BY em.id_empresa) x
 WHERE x.id_empresa = e.id
   AND e.eliminado = false
   AND x.activos > e.max_empleados
RETURNING e.id, e.nombre, e.ruc, e.establecimiento, e.max_empleados AS cupo_nuevo;
