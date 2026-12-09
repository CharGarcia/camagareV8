-- ============================================================================
-- Empleados: «Relación de trabajo IESS» (pestaña Puesto de la ficha)
-- ----------------------------------------------------------------------------
-- Qué hace : agrega la columna empleados.relacion_trabajo_iess, donde se guarda
--            la relación de trabajo tal como la reporta el IESS en su consulta
--            «ConsultaRolEmpleados» (p. ej. «06-CODIGO DEL TRABAJO - CT» o
--            «16-CTTO TIEMPO Y/O JORNADA PARCIAL»). La llena el módulo
--            Carga de Empleados y se puede editar en la ficha.
-- Datos    : no modifica filas existentes (la columna nace vacía).
-- Reversible: ALTER TABLE empleados DROP COLUMN IF EXISTS relacion_trabajo_iess;
-- Idempotente: se puede ejecutar más de una vez.
-- El código funciona aunque este SQL no se haya aplicado: sin la columna, el
-- dato simplemente no se guarda.
-- ============================================================================

ALTER TABLE empleados
    ADD COLUMN IF NOT EXISTS relacion_trabajo_iess VARCHAR(100);

COMMENT ON COLUMN empleados.relacion_trabajo_iess IS
    'Relación de trabajo según el IESS (código y descripción, p. ej. 16-CTTO TIEMPO Y/O JORNADA PARCIAL).';

-- Verificación: debe salir 1 fila
-- SELECT column_name, data_type, character_maximum_length
-- FROM information_schema.columns
-- WHERE table_name = 'empleados' AND column_name = 'relacion_trabajo_iess';
