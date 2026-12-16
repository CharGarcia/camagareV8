-- =============================================================================
-- Asistente WhatsApp — factura en borrador con envío al SRI aparte, y cobros de
-- facturas de venta por WhatsApp (docs/diseno/asistente-whatsapp.md §15).
--
-- 1. asistente_propuestas.tipo admite:
--    'enviar_sri' → la pregunta «¿envío la factura al SRI?» (segundo SÍ).
--    'cobro'      → propuesta de cobro (crea un Ingreso que cobra facturas).
-- 2. asistente_config_empresa: permite_cobro + id_punto_cobro (serie de Ingresos).
--
-- Requiere: database/2026-12-16_asistente_whatsapp_fase3.sql.
-- Idempotente: se puede ejecutar varias veces.
--
-- Cómo revertir (solo si no hay propuestas con esos tipos):
--   ALTER TABLE asistente_propuestas DROP CONSTRAINT IF EXISTS asistente_propuestas_tipo_check;
--   ALTER TABLE asistente_propuestas ADD CONSTRAINT asistente_propuestas_tipo_check
--     CHECK (tipo IN ('factura', 'pedido', 'proforma', 'correo'));
--   ALTER TABLE asistente_config_empresa DROP COLUMN IF EXISTS permite_cobro,
--     DROP COLUMN IF EXISTS id_punto_cobro;
-- =============================================================================

ALTER TABLE asistente_propuestas DROP CONSTRAINT IF EXISTS asistente_propuestas_tipo_check;
ALTER TABLE asistente_propuestas ADD CONSTRAINT asistente_propuestas_tipo_check
    CHECK (tipo IN ('factura', 'pedido', 'proforma', 'correo', 'enviar_sri', 'cobro'));

ALTER TABLE asistente_config_empresa ADD COLUMN IF NOT EXISTS permite_cobro  BOOLEAN NOT NULL DEFAULT false;
ALTER TABLE asistente_config_empresa ADD COLUMN IF NOT EXISTS id_punto_cobro INTEGER REFERENCES empresa_punto_emision(id);

COMMENT ON COLUMN asistente_config_empresa.permite_cobro  IS 'Permite registrar cobros de facturas de venta por WhatsApp (crea un Ingreso).';
COMMENT ON COLUMN asistente_config_empresa.id_punto_cobro IS 'Serie (punto de emisión) con la que se numeran los Ingresos creados por WhatsApp.';

-- Comprobación: la restricción con 'enviar_sri' y 'cobro', y las dos columnas nuevas.
SELECT conname, pg_get_constraintdef(oid) AS definicion
  FROM pg_constraint
 WHERE conrelid = 'asistente_propuestas'::regclass AND conname = 'asistente_propuestas_tipo_check';
SELECT column_name, data_type
  FROM information_schema.columns
 WHERE table_name = 'asistente_config_empresa' AND column_name IN ('permite_cobro', 'id_punto_cobro');
