-- Mis Finanzas: cada usuario elige si sus ventas y compras enlazadas se cuentan con IVA o sin IVA.
-- Por defecto, sin IVA: nadie ve cambiar sus valores hasta que lo active.
-- Ejecutar DESPUÉS de 2026-12-27_mis_finanzas.sql. Se puede ejecutar más de una vez.
-- Para revertir: ALTER TABLE mf_perfil DROP COLUMN con_iva;
BEGIN;

ALTER TABLE mf_perfil ADD COLUMN IF NOT EXISTS con_iva BOOLEAN NOT NULL DEFAULT FALSE;

COMMIT;
