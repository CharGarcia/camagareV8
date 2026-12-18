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

-- =============================================================================
-- Tablas de REFERENCIA por cantón (catálogo global, sin id_empresa): las usa toda empresa
-- de ese cantón que no tenga tabla propia. Una vigente por cantón (cod_ciudad de empresas).
--   origen 'sistema' = cargada por CaMaGaRe desde la ordenanza publicada.
--   origen 'empresa' = compartida por una empresa al guardar su tabla (verificar).
-- tramos: [{"desde":0,"hasta":5000,"fraccion_basica":10,"porcentaje_excedente":0}, …]
-- tarifa_no_obligados: tarifa única anual para quien no lleva contabilidad (NULL = misma tabla).
-- =============================================================================

CREATE TABLE IF NOT EXISTS patente_tablas_canton (
    id                   SERIAL PRIMARY KEY,
    cod_ciudad           VARCHAR(10)   NOT NULL,
    tramos               JSONB         NOT NULL,
    tarifa_no_obligados  NUMERIC(14, 2),
    fuente               VARCHAR(300),
    origen               VARCHAR(10)   NOT NULL DEFAULT 'empresa' CHECK (origen IN ('sistema', 'empresa')),
    id_empresa_origen    INTEGER,
    created_at           TIMESTAMP     NOT NULL DEFAULT NOW(),
    updated_at           TIMESTAMP,
    created_by           INTEGER,
    updated_by           INTEGER,
    eliminado            BOOLEAN       NOT NULL DEFAULT false,
    deleted_at           TIMESTAMP,
    deleted_by           INTEGER
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_patente_tablas_canton_vigente
    ON patente_tablas_canton (cod_ciudad) WHERE eliminado = false;

COMMENT ON TABLE patente_tablas_canton IS 'Tabla de referencia de la patente municipal por cantón (global). Estados Financieros → Patente municipal y 1,5 por mil.';

-- Guayaquil: Ordenanza Sustitutiva del Impuesto Anual de Patente, R.O. Edición Especial 1037
-- del 29-01-2026. Factor sobre el excedente 0,0031 = 0,31 %. No obligados: USD 15.
INSERT INTO patente_tablas_canton (cod_ciudad, tramos, tarifa_no_obligados, fuente, origen)
SELECT c.codigo, '[
  {"desde":0,"hasta":5000,"fraccion_basica":10,"porcentaje_excedente":0},
  {"desde":5000,"hasta":10000,"fraccion_basica":10,"porcentaje_excedente":0.31},
  {"desde":10000,"hasta":20000,"fraccion_basica":25.5,"porcentaje_excedente":0.32},
  {"desde":20000,"hasta":40000,"fraccion_basica":57.5,"porcentaje_excedente":0.33},
  {"desde":40000,"hasta":80000,"fraccion_basica":123.5,"porcentaje_excedente":0.34},
  {"desde":80000,"hasta":160000,"fraccion_basica":259.5,"porcentaje_excedente":0.35},
  {"desde":160000,"hasta":320000,"fraccion_basica":539.5,"porcentaje_excedente":0.36},
  {"desde":320000,"hasta":640000,"fraccion_basica":1115.5,"porcentaje_excedente":0.37},
  {"desde":640000,"hasta":1280000,"fraccion_basica":2299.5,"porcentaje_excedente":0.38},
  {"desde":1280000,"hasta":2560000,"fraccion_basica":4731.5,"porcentaje_excedente":0.39},
  {"desde":2560000,"hasta":5120000,"fraccion_basica":9723.5,"porcentaje_excedente":0.40},
  {"desde":5120000,"hasta":6348414,"fraccion_basica":19963.5,"porcentaje_excedente":0.41},
  {"desde":6348414,"hasta":null,"fraccion_basica":25000,"porcentaje_excedente":0}
]'::jsonb, 15, 'Ordenanza Sustitutiva del Impuesto Anual de Patente de Guayaquil, R.O. E.E. 1037 del 29-01-2026', 'sistema'
  FROM ciudad c
 WHERE c.nombre = 'GUAYAQUIL'
   AND NOT EXISTS (SELECT 1 FROM patente_tablas_canton p WHERE p.cod_ciudad = c.codigo AND p.eliminado = false);

-- Quito: Código Municipal del DMQ (Ordenanza 095-2025, R.O. E.E. 172 del 08-05-2025),
-- art. 1538.3 «Tarifa para sujetos obligados a llevar contabilidad» (citado en la Gaceta
-- Tributaria Digital 0367-M, enero 2026). Base: patrimonio neto del ejercicio anterior.
-- Los techos por rango de patrimonio (máx. 5.000 entre 250.000 y 750.000, … 25.000 desde
-- 10.000.000; Ordenanza 0339) van como tramos de valor fijo: 700 + 2 % llega a 5.000 en 265.000.
-- No obligados: tarifa única USD 15 (Ordenanza 086-2024).
INSERT INTO patente_tablas_canton (cod_ciudad, tramos, tarifa_no_obligados, fuente, origen)
SELECT c.codigo, '[
  {"desde":0,"hasta":10000,"fraccion_basica":0,"porcentaje_excedente":1},
  {"desde":10000,"hasta":20000,"fraccion_basica":100,"porcentaje_excedente":1.2},
  {"desde":20000,"hasta":30000,"fraccion_basica":220,"porcentaje_excedente":1.4},
  {"desde":30000,"hasta":40000,"fraccion_basica":360,"porcentaje_excedente":1.6},
  {"desde":40000,"hasta":50000,"fraccion_basica":520,"porcentaje_excedente":1.8},
  {"desde":50000,"hasta":265000,"fraccion_basica":700,"porcentaje_excedente":2},
  {"desde":265000,"hasta":750000,"fraccion_basica":5000,"porcentaje_excedente":0},
  {"desde":750000,"hasta":1000000,"fraccion_basica":6000,"porcentaje_excedente":0},
  {"desde":1000000,"hasta":1500000,"fraccion_basica":7000,"porcentaje_excedente":0},
  {"desde":1500000,"hasta":2000000,"fraccion_basica":8000,"porcentaje_excedente":0},
  {"desde":2000000,"hasta":3500000,"fraccion_basica":10000,"porcentaje_excedente":0},
  {"desde":3500000,"hasta":6000000,"fraccion_basica":15000,"porcentaje_excedente":0},
  {"desde":6000000,"hasta":10000000,"fraccion_basica":20000,"porcentaje_excedente":0},
  {"desde":10000000,"hasta":null,"fraccion_basica":25000,"porcentaje_excedente":0}
]'::jsonb, 15, 'Código Municipal DMQ art. 1538.3 (Ord. 095-2025) y techos por rango de patrimonio (Ord. 0339); no obligados USD 15 (Ord. 086-2024)', 'sistema'
  FROM ciudad c
 WHERE c.nombre = 'QUITO'
   AND NOT EXISTS (SELECT 1 FROM patente_tablas_canton p WHERE p.cod_ciudad = c.codigo AND p.eliminado = false);

-- Comprobación: tablas de referencia vigentes.
SELECT c.nombre AS canton, p.origen, jsonb_array_length(p.tramos) AS tramos, p.tarifa_no_obligados, p.fuente
  FROM patente_tablas_canton p
  JOIN ciudad c ON c.codigo = p.cod_ciudad
 WHERE p.eliminado = false
 ORDER BY c.nombre;
