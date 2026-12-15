-- ============================================================================
--  ATS presentados en el SRI (marca manual por periodo)
-- ----------------------------------------------------------------------------
--  Para qué: en el módulo Anexo Transaccional (ATS) el usuario marca un periodo
--  como «presentado en el SRI» después de cargarlo en el DIMM / portal. Al
--  volver a elegir ese periodo, la pantalla avisa que ya se presentó y pide
--  confirmar antes de generarlo otra vez (sería una declaración sustitutiva),
--  para que nadie cargue dos veces el mismo anexo.
--
--  El ATS se presenta por RUC: el aviso mira todas las empresas del mismo RUC a
--  las que el usuario tiene acceso. Cada fila guarda la empresa desde la que se
--  marcó.
--
--  Tabla operativa (lleva id_empresa). Quitar la marca = eliminado = true.
--  Un periodo puede tener varias filas vigentes: la original y sus sustitutivas.
--
--  Toca datos: no. Reversible: sí (DROP TABLE ats_presentaciones; el módulo
--  sigue funcionando y solo avisa de lo generado/descargado).
--  Idempotente: se puede ejecutar varias veces sin efecto.
-- ============================================================================

CREATE TABLE IF NOT EXISTS ats_presentaciones (
    id                  SERIAL PRIMARY KEY,
    id_empresa          INT NOT NULL,
    anio                SMALLINT NOT NULL,
    mes                 CHAR(2) NOT NULL,              -- '01'..'12'
    semestral           BOOLEAN NOT NULL DEFAULT false, -- RIMPE semestral (junio/diciembre)
    tipo                VARCHAR(15) NOT NULL DEFAULT 'original', -- original | sustitutiva
    fecha_presentacion  DATE NOT NULL,
    numero_comprobante  VARCHAR(50) NULL,              -- número de comprobante/adhesivo del SRI (opcional)
    observacion         VARCHAR(300) NULL,
    created_at          TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at          TIMESTAMP NULL,
    created_by          INT NULL,
    updated_by          INT NULL,
    eliminado           BOOLEAN NOT NULL DEFAULT false,
    deleted_at          TIMESTAMP NULL,
    deleted_by          INT NULL,
    CONSTRAINT ck_ats_presentaciones_tipo CHECK (tipo IN ('original', 'sustitutiva')),
    CONSTRAINT ck_ats_presentaciones_mes  CHECK (mes ~ '^(0[1-9]|1[0-2])$')
);

COMMENT ON TABLE ats_presentaciones IS
    'Periodos del ATS marcados como presentados en el SRI (marca manual). Sirve para avisar antes de volver a generar/cargar el mismo anexo.';

CREATE INDEX IF NOT EXISTS ix_ats_presentaciones_periodo
    ON ats_presentaciones (id_empresa, anio, mes)
    WHERE eliminado = false;

-- Comprobación (debe devolver 1 fila, no NULL):
-- SELECT to_regclass('public.ats_presentaciones');
