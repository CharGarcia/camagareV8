-- ============================================================================
-- Asistente por WhatsApp — fase 3: documentos con confirmación «SÍ» y fotos.
-- Diseño: docs/diseno/asistente-whatsapp.md §6, §7 y §15.
--
-- Requiere: 2026-12-16_whatsapp_webhook_seguridad.sql (fase 0) y
--           2026-12-16_asistente_whatsapp_fase1.sql (fase 1). Idempotente.
--
-- Qué toca:
--   * asistente_config_empresa: qué documentos se pueden emitir por WhatsApp, con qué
--     serie cada uno y la forma de pago de las facturas (columnas nuevas, sin datos).
--   * asistente_mensajes: id y tipo del archivo de las fotos que llegan.
--   * asistente_propuestas (nueva): la propuesta que el usuario confirma con «SÍ».
--   No modifica datos existentes.
--
-- Cómo revertir:
--   DROP TABLE IF EXISTS asistente_propuestas;
--   ALTER TABLE asistente_mensajes DROP COLUMN IF EXISTS media_id, DROP COLUMN IF EXISTS media_mime;
--   ALTER TABLE asistente_config_empresa
--     DROP COLUMN IF EXISTS permite_factura, DROP COLUMN IF EXISTS permite_pedido,
--     DROP COLUMN IF EXISTS permite_proforma, DROP COLUMN IF EXISTS id_punto_factura,
--     DROP COLUMN IF EXISTS id_punto_pedido, DROP COLUMN IF EXISTS id_punto_proforma,
--     DROP COLUMN IF EXISTS forma_pago_factura;
-- ============================================================================

ALTER TABLE asistente_config_empresa ADD COLUMN IF NOT EXISTS permite_factura    BOOLEAN NOT NULL DEFAULT false;
ALTER TABLE asistente_config_empresa ADD COLUMN IF NOT EXISTS permite_pedido     BOOLEAN NOT NULL DEFAULT false;
ALTER TABLE asistente_config_empresa ADD COLUMN IF NOT EXISTS permite_proforma   BOOLEAN NOT NULL DEFAULT false;
ALTER TABLE asistente_config_empresa ADD COLUMN IF NOT EXISTS id_punto_factura   INTEGER REFERENCES empresa_punto_emision(id);
ALTER TABLE asistente_config_empresa ADD COLUMN IF NOT EXISTS id_punto_pedido    INTEGER REFERENCES empresa_punto_emision(id);
ALTER TABLE asistente_config_empresa ADD COLUMN IF NOT EXISTS id_punto_proforma  INTEGER REFERENCES empresa_punto_emision(id);
-- Código de formas_pago_sri ('01' = sin utilización del sistema financiero).
ALTER TABLE asistente_config_empresa ADD COLUMN IF NOT EXISTS forma_pago_factura VARCHAR(2) NOT NULL DEFAULT '01';

ALTER TABLE asistente_mensajes ADD COLUMN IF NOT EXISTS media_id   VARCHAR(200);
ALTER TABLE asistente_mensajes ADD COLUMN IF NOT EXISTS media_mime VARCHAR(100);

-- Propuesta de documento (o de envío por correo) que el usuario confirma con «SÍ».
-- Solo la última pendiente de cada usuario y conversación es confirmable; vence a los 10 min.
-- El token de guardado único del documento es 'wa-prop-' || id: un «sí» repetido devuelve
-- el mismo documento.
CREATE TABLE IF NOT EXISTS asistente_propuestas (
    id                BIGSERIAL PRIMARY KEY,
    id_empresa        INTEGER NOT NULL REFERENCES empresas(id),
    id_usuario        INTEGER NOT NULL REFERENCES usuarios(id),
    id_conversacion   INTEGER REFERENCES asistente_conversaciones(id),
    tipo              VARCHAR(12) NOT NULL CHECK (tipo IN ('factura', 'pedido', 'proforma', 'correo')),
    datos             JSONB NOT NULL,
    resumen           TEXT NOT NULL,
    total             NUMERIC(14,2),
    estado            VARCHAR(12) NOT NULL DEFAULT 'pendiente'
                      CHECK (estado IN ('pendiente', 'procesando', 'emitida', 'cancelada', 'reemplazada', 'vencida', 'fallida')),
    vence_at          TIMESTAMP NOT NULL,
    id_documento      INTEGER,
    numero            VARCHAR(40),
    mensaje           TEXT,
    id_accion         BIGINT REFERENCES asistente_acciones(id),
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by        INTEGER,
    updated_by        INTEGER,
    eliminado         BOOLEAN NOT NULL DEFAULT false,
    deleted_at        TIMESTAMP,
    deleted_by        INTEGER
);
CREATE INDEX IF NOT EXISTS ix_asistente_propuestas_usuario
    ON asistente_propuestas (id_empresa, id_usuario, estado, id DESC) WHERE eliminado = false;

-- Comprobación (debe salir 1 fila con 7 columnas nuevas = 7):
-- SELECT (SELECT COUNT(*) FROM information_schema.columns WHERE table_name = 'asistente_config_empresa'
--           AND column_name IN ('permite_factura','permite_pedido','permite_proforma','id_punto_factura',
--                               'id_punto_pedido','id_punto_proforma','forma_pago_factura')) AS columnas,
--        to_regclass('asistente_propuestas') IS NOT NULL AS tabla_propuestas;
