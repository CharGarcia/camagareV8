-- Mis Finanzas: seguros y otros cargos que el banco cobra dentro de la cuota (no bajan la deuda).
-- Ejecutar DESPUÉS de 2026-12-27_mis_finanzas.sql. Se puede ejecutar más de una vez.
-- Para revertir: ALTER TABLE mf_deudas DROP COLUMN seguros;
BEGIN;

ALTER TABLE mf_deudas ADD COLUMN IF NOT EXISTS seguros NUMERIC(14,2) NOT NULL DEFAULT 0;

ALTER TABLE mf_deudas DROP CONSTRAINT IF EXISTS ck_mf_deudas_seguros;
ALTER TABLE mf_deudas ADD CONSTRAINT ck_mf_deudas_seguros CHECK (seguros >= 0 AND seguros < cuota);

COMMIT;
