-- ============================================================================
-- Décimo Tercero: ingresos ganados FUERA del sistema + meses con rol
-- ----------------------------------------------------------------------------
-- Un empleado que ya trabajaba en la empresa antes de empezar a usar el sistema
-- (migrado o cargado a mitad de período) tiene sus días completos, pero el
-- "total ganado" solo suma los roles mensuales que existen aquí: el décimo
-- salía corto (p. ej. 3 sueldos / 12).
--
--   ingresos_fuera_sistema  Lo que ganó en los meses que no tienen rol en el
--                           sistema. Lo escribe el usuario en la grilla de la
--                           declaración. total_ganado = roles + este valor, y
--                           se CONSERVA al recalcular.
--   meses_con_rol           Cuántos meses del período tienen rol mensual (no
--                           anulado) para el empleado. Sirve para avisar en la
--                           grilla a quién le faltan meses. NULL = declaración
--                           calculada antes de este cambio (sin aviso hasta
--                           recalcular).
--
-- Aditivo y repetible: no modifica valores existentes.
-- APLICAR EN PRODUCCIÓN ANTES DE DESPLEGAR EL CÓDIGO.
-- ============================================================================

ALTER TABLE decimo_tercero_detalle
    ADD COLUMN IF NOT EXISTS ingresos_fuera_sistema NUMERIC(12,2) NOT NULL DEFAULT 0;

ALTER TABLE decimo_tercero_detalle
    ADD COLUMN IF NOT EXISTS meses_con_rol SMALLINT;

COMMENT ON COLUMN decimo_tercero_detalle.ingresos_fuera_sistema IS
    'Ingresos del período ganados en meses sin rol en el sistema (manual). total_ganado = roles + este valor.';
COMMENT ON COLUMN decimo_tercero_detalle.meses_con_rol IS
    'Meses del período con rol MENSUAL no anulado para el empleado. NULL = calculado antes del 02-12-2026.';
