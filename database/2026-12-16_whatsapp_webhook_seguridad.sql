-- ============================================================================
-- WhatsApp: seguridad del webhook (fase 0 del asistente por WhatsApp)
-- Diseño: docs/diseno/asistente-whatsapp.md §12
--
-- 1. app_secret_cifrado: «Clave secreta de la app» de Meta, cifrada. Con ella el
--    webhook valida la firma X-Hub-Signature-256 de cada evento.
-- 2. app_id: ya se usa desde la pantalla de configuración; se asegura la columna.
-- 3. Índice para deduplicar mensajes entrantes por empresa + id de Meta (wamid).
--
-- Idempotente: se puede ejecutar varias veces.
-- El cifrado de los tokens que ya están guardados NO se hace aquí (necesita la
-- llave de la aplicación): correr después  php tools/whatsapp_cifrar_tokens.php
-- ============================================================================

ALTER TABLE empresa_whatsapp_config ADD COLUMN IF NOT EXISTS app_id VARCHAR(100);
ALTER TABLE empresa_whatsapp_config ADD COLUMN IF NOT EXISTS app_secret_cifrado TEXT;

COMMENT ON COLUMN empresa_whatsapp_config.access_token IS
    'Token de acceso de Meta. Cifrado con prefijo enc1: (CryptoHelper); un valor sin prefijo es un token antiguo aún sin cifrar.';
COMMENT ON COLUMN empresa_whatsapp_config.app_secret_cifrado IS
    'Clave secreta de la app de Meta, cifrada (enc1:). Valida la firma X-Hub-Signature-256 del webhook.';

CREATE INDEX IF NOT EXISTS idx_whatsapp_mensajes_entrantes_meta
    ON whatsapp_mensajes (id_empresa, meta_message_id)
    WHERE direccion = 'IN';
