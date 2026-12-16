-- ============================================================================
-- Asistente por WhatsApp — fase 4: notas de voz, reportes programados y solicitud de
-- paquetes de créditos. Diseño: docs/diseno/asistente-whatsapp.md §14 y §15.
--
-- Requiere: 2026-12-16_asistente_whatsapp_fase1.sql (y el de la fase 3 para las fotos).
-- Idempotente.
--
-- Qué toca:
--   * asistente_config_global: clave de OpenAI de CaMaGaRe (cifrada, para notas de voz del
--     modo compartido), interruptor de voz, plantilla de Meta para los reportes programados
--     y paquetes de créditos que las empresas pueden solicitar (con precio referencial).
--   * asistente_config_empresa: clave de OpenAI de la empresa (cifrada) para notas de voz en
--     modo propio.
--   * asistente_solicitudes_paquete (nueva): pedidos de paquetes de créditos de cada empresa,
--     que CaMaGaRe acredita o rechaza.
--   No modifica datos existentes.
--
-- Cómo revertir:
--   DROP TABLE IF EXISTS asistente_solicitudes_paquete;
--   ALTER TABLE asistente_config_global
--     DROP COLUMN IF EXISTS openai_api_key, DROP COLUMN IF EXISTS voz_activa,
--     DROP COLUMN IF EXISTS plantilla_reporte, DROP COLUMN IF EXISTS plantilla_reporte_idioma,
--     DROP COLUMN IF EXISTS paquetes;
--   ALTER TABLE asistente_config_empresa DROP COLUMN IF EXISTS voz_api_key;
-- ============================================================================

ALTER TABLE asistente_config_global ADD COLUMN IF NOT EXISTS openai_api_key           TEXT;          -- cifrada (enc1:)
ALTER TABLE asistente_config_global ADD COLUMN IF NOT EXISTS voz_activa               BOOLEAN NOT NULL DEFAULT false;
-- Plantilla aprobada en la cuenta de Meta del número central: encabezado DOCUMENTO y cuerpo con
-- {{1}} reporte, {{2}} período, {{3}} empresa. Se usa cuando el usuario no escribió en 24 h.
ALTER TABLE asistente_config_global ADD COLUMN IF NOT EXISTS plantilla_reporte        VARCHAR(100);
ALTER TABLE asistente_config_global ADD COLUMN IF NOT EXISTS plantilla_reporte_idioma VARCHAR(10) NOT NULL DEFAULT 'es';
-- [{"creditos": 50, "precio": 5.00}, …] — lo que las empresas pueden solicitar.
ALTER TABLE asistente_config_global ADD COLUMN IF NOT EXISTS paquetes                 JSONB NOT NULL
    DEFAULT '[{"creditos": 50, "precio": null}, {"creditos": 100, "precio": null}]'::jsonb;

-- Modo propio: la empresa pone su propia clave de OpenAI para las notas de voz (cifrada).
ALTER TABLE asistente_config_empresa ADD COLUMN IF NOT EXISTS voz_api_key TEXT;

-- Solicitudes de paquetes de créditos (las hace la empresa; las acredita CaMaGaRe).
CREATE TABLE IF NOT EXISTS asistente_solicitudes_paquete (
    id              SERIAL PRIMARY KEY,
    id_empresa      INTEGER NOT NULL REFERENCES empresas(id),
    creditos        INTEGER NOT NULL CHECK (creditos > 0),
    precio          NUMERIC(12,2),                  -- referencial, el vigente al solicitar
    nota            VARCHAR(300),
    estado          VARCHAR(12) NOT NULL DEFAULT 'pendiente'
                    CHECK (estado IN ('pendiente', 'acreditada', 'rechazada', 'cancelada')),
    respuesta       VARCHAR(300),
    id_movimiento   BIGINT,                         -- movimiento de créditos al acreditar
    atendida_at     TIMESTAMP,
    atendida_by     INTEGER,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by      INTEGER,
    updated_by      INTEGER,
    eliminado       BOOLEAN NOT NULL DEFAULT false,
    deleted_at      TIMESTAMP,
    deleted_by      INTEGER
);
CREATE INDEX IF NOT EXISTS ix_asistente_solicitudes_estado
    ON asistente_solicitudes_paquete (estado, id) WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS ix_asistente_solicitudes_empresa
    ON asistente_solicitudes_paquete (id_empresa, id DESC) WHERE eliminado = false;

-- Comprobación (debe salir columnas = 6 y tabla_solicitudes = true):
-- SELECT (SELECT COUNT(*) FROM information_schema.columns WHERE table_name = 'asistente_config_global'
--           AND column_name IN ('openai_api_key','voz_activa','plantilla_reporte','plantilla_reporte_idioma','paquetes'))
--      + (SELECT COUNT(*) FROM information_schema.columns WHERE table_name = 'asistente_config_empresa'
--           AND column_name = 'voz_api_key') AS columnas,
--        to_regclass('asistente_solicitudes_paquete') IS NOT NULL AS tabla_solicitudes;
