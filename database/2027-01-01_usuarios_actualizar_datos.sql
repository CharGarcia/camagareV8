-- Actualización de datos al ingresar: cargo, autorización para contactar y vigencia de los datos.
-- Se puede ejecutar varias veces. Ejecutar ANTES del deploy (sin él, la ventana no aparece).
BEGIN;

ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS cargo VARCHAR(20) NULL;
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS acepta_contacto BOOLEAN NULL;
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS acepta_contacto_at TIMESTAMP NULL;
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS datos_confirmados_at TIMESTAMP NULL;
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS datos_pospuestos SMALLINT NOT NULL DEFAULT 0;

ALTER TABLE usuarios DROP CONSTRAINT IF EXISTS usuarios_cargo_check;
ALTER TABLE usuarios ADD CONSTRAINT usuarios_cargo_check
    CHECK (cargo IN ('gerente', 'administrador', 'contador', 'ventas', 'otro'));

COMMENT ON COLUMN usuarios.cargo IS 'Cargo que declara la persona: gerente (dueño o gerente), administrador, contador, ventas, otro.';
COMMENT ON COLUMN usuarios.acepta_contacto IS 'Autoriza llamadas y WhatsApp de soporte y seguimiento. NULL = todavía no se le pregunta.';
COMMENT ON COLUMN usuarios.acepta_contacto_at IS 'Cuándo respondió la autorización vigente.';
COMMENT ON COLUMN usuarios.datos_confirmados_at IS 'Última vez que la persona guardó o confirmó sus datos.';
COMMENT ON COLUMN usuarios.datos_pospuestos IS 'Veces que pulsó «Más tarde» desde la última confirmación.';

COMMIT;
