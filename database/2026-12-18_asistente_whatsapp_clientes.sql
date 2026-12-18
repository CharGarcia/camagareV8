-- =============================================================================
-- Asistente WhatsApp (Char) — crear clientes por WhatsApp.
--
-- asistente_propuestas.tipo admite 'cliente': propuesta de cliente nuevo que el
-- usuario confirma con SÍ (se crea con ClienteService, como en el módulo Clientes).
-- Mientras no se ejecute, el asistente simplemente no ofrece crear clientes.
--
-- Requiere: database/2026-12-16_asistente_whatsapp_sri_cobros.sql.
-- Idempotente: se puede ejecutar varias veces.
--
-- Cómo revertir (solo si no hay propuestas de tipo 'cliente'):
--   ALTER TABLE asistente_propuestas DROP CONSTRAINT IF EXISTS asistente_propuestas_tipo_check;
--   ALTER TABLE asistente_propuestas ADD CONSTRAINT asistente_propuestas_tipo_check
--     CHECK (tipo IN ('factura', 'pedido', 'proforma', 'correo', 'enviar_sri', 'cobro'));
-- =============================================================================

ALTER TABLE asistente_propuestas DROP CONSTRAINT IF EXISTS asistente_propuestas_tipo_check;
ALTER TABLE asistente_propuestas ADD CONSTRAINT asistente_propuestas_tipo_check
    CHECK (tipo IN ('factura', 'pedido', 'proforma', 'correo', 'enviar_sri', 'cobro', 'cliente'));

-- Comprobación: la restricción debe incluir 'cliente'.
SELECT conname, pg_get_constraintdef(oid) AS definicion
  FROM pg_constraint
 WHERE conrelid = 'asistente_propuestas'::regclass AND conname = 'asistente_propuestas_tipo_check';
