-- Mis Finanzas: recordatorios de facturar, cobrar, pagar y otros, con aviso opcional por correo.
-- Ejecutar DESPUÉS de 2026-12-27_mis_finanzas.sql. Se puede ejecutar más de una vez.
-- Para revertir: DROP TABLE mf_recordatorios;
--                ALTER TABLE mf_perfil DROP COLUMN avisar_correo, DROP COLUMN correo_ultimo;
BEGIN;

CREATE TABLE IF NOT EXISTS mf_recordatorios (
    id              SERIAL PRIMARY KEY,
    id_usuario      INTEGER NOT NULL REFERENCES usuarios(id),
    tipo            VARCHAR(10) NOT NULL,                -- facturar | cobrar | pagar | otro
    titulo          VARCHAR(120) NOT NULL,
    a_quien         VARCHAR(120),
    monto           NUMERIC(14,2),                       -- NULL = no lo sabe todavía
    fecha           DATE NOT NULL,                       -- la próxima vez que toca
    dia             SMALLINT NOT NULL,                   -- día elegido: el 31 vuelve al 31 después de febrero
    repite          VARCHAR(5) NOT NULL DEFAULT 'no',    -- no | mes | anio
    anticipacion    SMALLINT NOT NULL DEFAULT 0,         -- días antes que avisa
    recordar_desde  DATE,                                -- «Recordar después»: no avisa antes de esta fecha
    id_categoria    INTEGER REFERENCES mf_categorias(id),-- la última con la que lo registró
    estado          VARCHAR(10) NOT NULL DEFAULT 'pendiente',  -- pendiente | hecho
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP,
    created_by      INTEGER,
    updated_by      INTEGER,
    eliminado       BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at      TIMESTAMP,
    deleted_by      INTEGER,
    CONSTRAINT ck_mf_recordatorios_tipo   CHECK (tipo IN ('facturar', 'cobrar', 'pagar', 'otro')),
    CONSTRAINT ck_mf_recordatorios_repite CHECK (repite IN ('no', 'mes', 'anio')),
    CONSTRAINT ck_mf_recordatorios_estado CHECK (estado IN ('pendiente', 'hecho')),
    CONSTRAINT ck_mf_recordatorios_monto  CHECK (monto IS NULL OR monto > 0),
    CONSTRAINT ck_mf_recordatorios_dia    CHECK (dia BETWEEN 1 AND 31),
    CONSTRAINT ck_mf_recordatorios_antic  CHECK (anticipacion BETWEEN 0 AND 30)
);
CREATE INDEX IF NOT EXISTS ix_mf_recordatorios_usuario ON mf_recordatorios (id_usuario, fecha) WHERE eliminado = false AND estado = 'pendiente';

ALTER TABLE mf_perfil ADD COLUMN IF NOT EXISTS avisar_correo BOOLEAN NOT NULL DEFAULT FALSE;
ALTER TABLE mf_perfil ADD COLUMN IF NOT EXISTS correo_ultimo DATE;   -- último día revisado: un correo al día como máximo

COMMIT;
