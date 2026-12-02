-- ============================================================================
-- Décimo Tercero: distinguir el "fuera del sistema" escrito a mano del sugerido
-- ----------------------------------------------------------------------------
-- El sistema sugiere el valor de "Fuera del sistema" de los empleados a los que
-- les faltan meses de rol:  sueldo base ÷ 30 × días sin rol (días laborados menos
-- 30 por cada mes con rol).
-- Con la base "Solo lo que aporta al IESS" ese valor se aplica solo al calcular.
--
--   fuera_sistema_manual   true  = el usuario escribió (o aceptó) el valor: se
--                                  conserva tal cual al volver a calcular.
--                          false = lo puso el sistema (o está en cero): se
--                                  vuelve a calcular en cada recálculo, así no
--                                  se duplica si después se cargan más roles.
--
-- Requiere antes: 2026-12-02_decimo_tercero_ingresos_fuera_sistema.sql
-- Repetible. APLICAR EN PRODUCCIÓN ANTES DE DESPLEGAR EL CÓDIGO.
-- ============================================================================

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
         WHERE table_name = 'decimo_tercero_detalle' AND column_name = 'fuera_sistema_manual'
    ) THEN
        ALTER TABLE decimo_tercero_detalle
            ADD COLUMN fuera_sistema_manual BOOLEAN NOT NULL DEFAULT false;

        -- Lo que ya estaba cargado antes de este cambio lo escribió un usuario.
        -- Solo se marca al crear la columna: no se repite en una segunda corrida.
        UPDATE decimo_tercero_detalle
           SET fuera_sistema_manual = true
         WHERE ingresos_fuera_sistema > 0;
    END IF;
END $$;

COMMENT ON COLUMN decimo_tercero_detalle.fuera_sistema_manual IS
    'true = ingresos_fuera_sistema escrito por el usuario (se conserva al recalcular); false = sugerido por el sistema o cero.';
