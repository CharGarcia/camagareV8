-- ============================================================================
--  Presentación anual: opción «Primer ejercicio» (Presentación Supercias)
-- ----------------------------------------------------------------------------
--  Para qué: las compañías en su primer año de operación presentan los estados
--  financieros SIN la columna del año anterior. Con primer_ejercicio = true, los
--  PDF de la presentación (estados, notas, informe de gerencia) muestran un
--  solo año. Por defecto false: todo sigue saliendo comparativo, como antes.
--
--  Requiere: database/2026-12-15_presentacion_anual_eeff.sql (Fase 2).
--  Toca datos: no (columna nueva con valor por defecto). Reversible: sí
--  (ALTER TABLE ef_presentaciones DROP COLUMN primer_ejercicio).
--  Idempotente: se puede ejecutar varias veces sin efecto.
-- ============================================================================

ALTER TABLE ef_presentaciones
    ADD COLUMN IF NOT EXISTS primer_ejercicio BOOLEAN NOT NULL DEFAULT false;

COMMENT ON COLUMN ef_presentaciones.primer_ejercicio IS
    'Primer ejercicio de la compañía: los estados se presentan sin el año anterior.';
