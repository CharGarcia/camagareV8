-- =============================================================================
-- Estados Financieros → tipo de reporte «Patente municipal y 1,5 por mil».
--
-- Tabla de la patente municipal de cada empresa: los tramos de patrimonio que fija la
-- ordenanza de su cantón (COOTAD art. 548). El sistema calcula
--   valor = fracción básica + (patrimonio − desde) × % sobre el excedente
-- y lo ajusta al mínimo (USD 10) y máximo (USD 25.000) de la ley.
-- El 1,5 por mil no necesita tabla (es igual en todo el país).
--
-- Tabla operativa (con id_empresa). Guardar la tabla desde la pantalla marca los tramos
-- anteriores como eliminados (eliminación lógica) e inserta los nuevos.
-- Idempotente: se puede ejecutar varias veces.
--
-- Cómo revertir (solo si nadie la usa): DROP TABLE IF EXISTS patente_municipal_tramos;
-- =============================================================================

CREATE TABLE IF NOT EXISTS patente_municipal_tramos (
    id                    SERIAL PRIMARY KEY,
    id_empresa            INTEGER        NOT NULL REFERENCES empresas(id),
    orden                 INTEGER        NOT NULL DEFAULT 0,
    desde                 NUMERIC(16, 2) NOT NULL DEFAULT 0,
    hasta                 NUMERIC(16, 2),
    fraccion_basica       NUMERIC(14, 2) NOT NULL DEFAULT 0,
    porcentaje_excedente  NUMERIC(9, 4)  NOT NULL DEFAULT 0,
    created_at            TIMESTAMP      NOT NULL DEFAULT NOW(),
    updated_at            TIMESTAMP,
    created_by            INTEGER,
    updated_by            INTEGER,
    eliminado             BOOLEAN        NOT NULL DEFAULT false,
    deleted_at            TIMESTAMP,
    deleted_by            INTEGER
);

CREATE INDEX IF NOT EXISTS idx_patente_municipal_tramos_empresa
    ON patente_municipal_tramos (id_empresa, orden) WHERE eliminado = false;

COMMENT ON TABLE  patente_municipal_tramos IS 'Tabla de la patente municipal por empresa (tramos de patrimonio de la ordenanza del cantón). Estados Financieros → Patente municipal y 1,5 por mil.';
COMMENT ON COLUMN patente_municipal_tramos.desde IS 'Patrimonio desde (fracción básica del tramo).';
COMMENT ON COLUMN patente_municipal_tramos.hasta IS 'Patrimonio hasta; NULL = en adelante.';
COMMENT ON COLUMN patente_municipal_tramos.fraccion_basica IS 'Impuesto de la fracción básica (USD).';
COMMENT ON COLUMN patente_municipal_tramos.porcentaje_excedente IS 'Porcentaje que se aplica sobre lo que pasa de «desde».';

-- Comprobación: la tabla y sus columnas.
SELECT column_name, data_type
  FROM information_schema.columns
 WHERE table_name = 'patente_municipal_tramos'
 ORDER BY ordinal_position;
