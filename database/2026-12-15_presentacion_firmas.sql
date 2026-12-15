-- ============================================================================
--  Firmas electrónicas de la presentación anual (Presentación Supercias — Fase 4)
-- ----------------------------------------------------------------------------
--  Para qué: firmar con firma electrónica (.p12) los PDF de la presentación anual
--  cerrada: estados financieros con notas, informe de gerencia, informe del
--  comisario, acta de la junta y nómina. El representante legal firma con la
--  firma de la empresa; los demás firmantes reciben un enlace por correo donde
--  suben su propio .p12 (no se guarda: solo se usa para firmar en ese momento).
--  Cada firma se agrega al final del PDF sin tocar las anteriores.
--
--   ef_presentacion_firma_archivos  un PDF por presentación y documento; la
--        ruta apunta a la última versión firmada (relativa a storage/).
--   ef_presentacion_firmantes       una persona por presentación (por
--        identificación) con los documentos que debe firmar y su enlace (token).
--   ef_presentacion_firmas          bitácora de cada firma: certificado usado,
--        IP, huella del PDF antes y después.
--
--  Requiere: database/2026-12-15_presentacion_anual_eeff.sql (Fase 2) y
--            database/2026-12-15_presentacion_documentos.sql (Fase 3).
--  Tablas operativas (llevan id_empresa y campos de auditoría; created_by
--  queda NULL cuando firma alguien por enlace, sin sesión).
--  Toca datos: no. Reversible: sí (DROP TABLE; la presentación sigue
--  funcionando sin la pestaña Firmas).
--  Idempotente: se puede ejecutar varias veces sin efecto.
-- ============================================================================

CREATE TABLE IF NOT EXISTS ef_presentacion_firma_archivos (
    id                      SERIAL PRIMARY KEY,
    id_empresa              INT NOT NULL,
    id_presentacion         INT NOT NULL REFERENCES ef_presentaciones (id),
    documento               VARCHAR(30) NOT NULL,   -- estados | informe_gerencia | informe_comisario | acta_junta | nomina
    archivo_ruta            TEXT NOT NULL,          -- relativa a storage/
    hash_sha256             CHAR(64) NOT NULL,      -- huella del archivo vigente
    firmas_requeridas       SMALLINT NOT NULL DEFAULT 0,
    firmas_hechas           SMALLINT NOT NULL DEFAULT 0,
    created_at              TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at              TIMESTAMP NULL,
    created_by              INT NULL,
    updated_by              INT NULL,
    eliminado               BOOLEAN NOT NULL DEFAULT false,
    deleted_at              TIMESTAMP NULL,
    deleted_by              INT NULL,
    CONSTRAINT ck_ef_firma_archivos_documento
        CHECK (documento IN ('estados', 'informe_gerencia', 'informe_comisario', 'acta_junta', 'nomina'))
);

CREATE UNIQUE INDEX IF NOT EXISTS ux_ef_firma_archivos_documento
    ON ef_presentacion_firma_archivos (id_presentacion, documento)
    WHERE eliminado = false;

CREATE TABLE IF NOT EXISTS ef_presentacion_firmantes (
    id                      SERIAL PRIMARY KEY,
    id_empresa              INT NOT NULL,
    id_presentacion         INT NOT NULL REFERENCES ef_presentaciones (id),
    identificacion          VARCHAR(20) NOT NULL,   -- la que debe traer su certificado
    nombre                  VARCHAR(200) NOT NULL,
    cargos                  TEXT NOT NULL,          -- p. ej. "Gerente general · Presidente de la junta"
    correo                  VARCHAR(150) NULL,
    documentos              JSONB NOT NULL,         -- lista de documentos que firma
    es_representante        BOOLEAN NOT NULL DEFAULT false,
    token                   VARCHAR(64) NOT NULL,   -- enlace de firma (secreto)
    estado                  VARCHAR(15) NOT NULL DEFAULT 'pendiente',
    envios                  INT NOT NULL DEFAULT 0,
    enviado_at              TIMESTAMP NULL,
    intentos_fallidos       INT NOT NULL DEFAULT 0, -- clave o certificado incorrectos desde el enlace
    firmado_at              TIMESTAMP NULL,
    created_at              TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at              TIMESTAMP NULL,
    created_by              INT NULL,
    updated_by              INT NULL,
    eliminado               BOOLEAN NOT NULL DEFAULT false,
    deleted_at              TIMESTAMP NULL,
    deleted_by              INT NULL,
    CONSTRAINT ck_ef_firmantes_estado CHECK (estado IN ('pendiente', 'firmado'))
);

CREATE UNIQUE INDEX IF NOT EXISTS ux_ef_firmantes_token
    ON ef_presentacion_firmantes (token);

CREATE UNIQUE INDEX IF NOT EXISTS ux_ef_firmantes_identificacion
    ON ef_presentacion_firmantes (id_presentacion, identificacion)
    WHERE eliminado = false;

CREATE TABLE IF NOT EXISTS ef_presentacion_firmas (
    id                      SERIAL PRIMARY KEY,
    id_empresa              INT NOT NULL,
    id_presentacion         INT NOT NULL REFERENCES ef_presentaciones (id),
    id_archivo              INT NOT NULL REFERENCES ef_presentacion_firma_archivos (id),
    id_firmante             INT NOT NULL REFERENCES ef_presentacion_firmantes (id),
    metodo                  VARCHAR(10) NOT NULL,   -- empresa | enlace
    cert_sujeto             TEXT NULL,
    cert_emisor             TEXT NULL,
    cert_serie              VARCHAR(100) NULL,
    cert_vence              TIMESTAMP NULL,
    ip                      VARCHAR(45) NULL,
    hash_antes              CHAR(64) NOT NULL,
    hash_despues            CHAR(64) NOT NULL,
    created_at              TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at              TIMESTAMP NULL,
    created_by              INT NULL,
    updated_by              INT NULL,
    eliminado               BOOLEAN NOT NULL DEFAULT false,
    deleted_at              TIMESTAMP NULL,
    deleted_by              INT NULL,
    CONSTRAINT ck_ef_firmas_metodo CHECK (metodo IN ('empresa', 'enlace'))
);

CREATE UNIQUE INDEX IF NOT EXISTS ux_ef_firmas_archivo_firmante
    ON ef_presentacion_firmas (id_archivo, id_firmante)
    WHERE eliminado = false;

CREATE INDEX IF NOT EXISTS ix_ef_firmas_presentacion
    ON ef_presentacion_firmas (id_presentacion);
