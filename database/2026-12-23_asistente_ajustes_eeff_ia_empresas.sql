-- =============================================================================
-- Asistente de ajustes (EEFF): IA y créditos por empresa
-- Pantalla: /config/asistente-ajustes-eeff (nivel 3) → sección «Empresas»
--
-- Va DESPUÉS de 2026-12-16_asistente_whatsapp_fase1.sql y de
-- 2026-12-19_asistente_ajustes_eeff_fase5.sql. Se puede ejecutar más de una vez.
-- Ninguna empresa cambia: sin fila en la tabla nueva, todo sigue como hasta ahora.
--
--   * eeff_asistente_config_empresa (nueva): qué IA usa cada empresa en Estados Financieros
--       asistente  = igual que su Asistente WhatsApp (valor inicial)
--       compartido = la IA y los créditos de CaMaGaRe
--       propio     = la IA de la empresa (IA Soporte)
--   * asistente_creditos_movimientos.ambito: separa el saldo propio de Estados Financieros
--     ('eeff') del saldo del Asistente WhatsApp ('asistente').
--   * eeff_asistente_config_global.tope_usd_mes: tope mensual en USD solo para Estados
--     Financieros. NULL = comparte el tope del Asistente WhatsApp, como hasta ahora.
--   * La tarjeta de Configuración pasa a llamarse «Asistente IA de Estados Financieros».
-- =============================================================================

BEGIN;

CREATE TABLE IF NOT EXISTS eeff_asistente_config_empresa (
    id          SERIAL      PRIMARY KEY,
    id_empresa  INTEGER     NOT NULL REFERENCES empresas(id),
    ia_origen   VARCHAR(12) NOT NULL DEFAULT 'asistente'
                CHECK (ia_origen IN ('asistente', 'compartido', 'propio')),
    id_plan     INTEGER     REFERENCES asistente_planes(id),
    created_at  TIMESTAMP   NOT NULL DEFAULT NOW(),
    updated_at  TIMESTAMP   NOT NULL DEFAULT NOW(),
    created_by  INTEGER,
    updated_by  INTEGER,
    eliminado   BOOLEAN     NOT NULL DEFAULT FALSE,
    deleted_at  TIMESTAMP,
    deleted_by  INTEGER
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_eeff_asistente_config_empresa
    ON eeff_asistente_config_empresa (id_empresa) WHERE eliminado = false;

ALTER TABLE asistente_creditos_movimientos
    ADD COLUMN IF NOT EXISTS ambito VARCHAR(12) NOT NULL DEFAULT 'asistente';

-- Una bolsa de plan por empresa, mes y ámbito (antes: por empresa y mes).
CREATE UNIQUE INDEX IF NOT EXISTS ux_asistente_creditos_plan_mes_ambito
    ON asistente_creditos_movimientos (id_empresa, periodo, ambito) WHERE tipo = 'plan';
DROP INDEX IF EXISTS ux_asistente_creditos_plan_mes;

ALTER TABLE eeff_asistente_config_global
    ADD COLUMN IF NOT EXISTS tope_usd_mes NUMERIC(12,2) CHECK (tope_usd_mes IS NULL OR tope_usd_mes > 0);

UPDATE configuracion_opciones
   SET nombre = 'Asistente IA de Estados Financieros',
       descripcion = 'Encendido, modelo de IA, créditos y límites del Asistente IA de Estados Financieros, qué empresas usan los créditos de CaMaGaRe, y su consumo.'
 WHERE nombre = 'Asistente de ajustes (EEFF)';

COMMIT;

-- Comprobación (debe devolver true, true, true):
SELECT to_regclass('eeff_asistente_config_empresa') IS NOT NULL AS tabla_empresas,
       EXISTS (SELECT 1 FROM information_schema.columns
                WHERE table_name = 'asistente_creditos_movimientos' AND column_name = 'ambito') AS columna_ambito,
       EXISTS (SELECT 1 FROM information_schema.columns
                WHERE table_name = 'eeff_asistente_config_global' AND column_name = 'tope_usd_mes') AS columna_tope;
