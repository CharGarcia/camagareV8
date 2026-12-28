-- ============================================================================
-- Empresas: cupo de empleados ACTIVOS (max_empleados), 5 por defecto
-- ----------------------------------------------------------------------------
-- Qué hace:
--   Agrega empresas.max_empleados (entero, 5 por defecto). TODAS las empresas,
--   actuales y nuevas, quedan con 5. Lo cambia solo el superadministrador en
--   Configuración → Empresas del sistema.
--
-- Efecto: la empresa que ya tenga más de 5 activos NO pierde a nadie; solo no
--   puede crear ni reactivar empleados hasta que se le suba el cupo. Por eso,
--   apenas se ejecute y despliegue, revisar la consulta del final.
--
-- Orden: ejecutar ESTE SQL antes de desplegar el código (sin él, el código no
--   aplica ningún límite).
-- Idempotente: volver a ejecutarlo no cambia los cupos ya asignados.
-- Reversible: ALTER TABLE empresas DROP COLUMN IF EXISTS max_empleados;
--
-- pgAdmin: Query Tool → pegar todo el archivo → ejecutar (F5).
-- ============================================================================

ALTER TABLE empresas ADD COLUMN IF NOT EXISTS max_empleados INTEGER NOT NULL DEFAULT 5;

COMMENT ON COLUMN empresas.max_empleados IS
    'Empleados activos permitidos. 0 = no puede tener empleados activos.';

-- Empresas que ya superan su cupo (hay que ajustarlas a mano):
SELECT e.id, e.nombre, e.ruc, e.establecimiento,
       COUNT(em.id) AS empleados_activos, e.max_empleados AS cupo,
       COUNT(em.id) - e.max_empleados AS excedente
  FROM empresas e
  JOIN empleados em ON em.id_empresa = e.id AND em.eliminado = false AND em.estado = 'activo'
 WHERE e.eliminado = false
 GROUP BY e.id, e.nombre, e.ruc, e.establecimiento, e.max_empleados
HAVING COUNT(em.id) > e.max_empleados
 ORDER BY empleados_activos DESC, e.nombre;
