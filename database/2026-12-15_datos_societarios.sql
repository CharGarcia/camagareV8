-- ============================================================================
--  Datos societarios de la empresa (Presentación Supercias — Fase 1)
-- ----------------------------------------------------------------------------
--  Para qué: los documentos que una sociedad presenta cada año a la
--  Superintendencia de Compañías (notas a los estados financieros, informe de
--  gerencia, informe del comisario, acta de la junta y nómina de
--  administradores y socios) necesitan datos que el sistema no tenía:
--
--   1. empresa_datos_societarios   tipo de compañía, expediente, capital,
--                                  objeto social, marco contable, comisario,
--                                  correos del representante y del contador.
--                                  Una fila por empresa.
--   2. empresa_socios              socios / accionistas con su capital.
--   3. empresa_administradores     gerente, presidente, comisario, etc.
--
--  Se cargan desde Estados Financieros › Datos societarios.
--
--  Tablas operativas (llevan id_empresa y campos de auditoría).
--  Toca datos: no. Reversible: sí (DROP TABLE de las tres; el reporte
--  sigue funcionando y el botón muestra que falta el SQL).
--  Idempotente: se puede ejecutar varias veces sin efecto.
-- ============================================================================

-- 1. Datos de la compañía ------------------------------------------------------
CREATE TABLE IF NOT EXISTS empresa_datos_societarios (
    id                      SERIAL PRIMARY KEY,
    id_empresa              INT NOT NULL,
    tipo_compania           VARCHAR(20)  NULL,          -- SA | CIA_LTDA | SAS | OTRA
    expediente_supercias    VARCHAR(20)  NULL,
    capital_suscrito        NUMERIC(16,2) NULL,
    capital_pagado          NUMERIC(16,2) NULL,
    valor_nominal           NUMERIC(14,4) NULL,         -- valor de cada acción o participación
    fecha_constitucion      DATE         NULL,
    fecha_inscripcion_rm    DATE         NULL,          -- inscripción en el Registro Mercantil
    plazo_duracion_anios    INT          NULL,
    objeto_social           TEXT         NULL,
    marco_contable          VARCHAR(20)  NULL,          -- NIIF_PYMES | NIIF_COMPLETAS
    requiere_comisario      BOOLEAN      NOT NULL DEFAULT false,
    correo_representante    VARCHAR(150) NULL,
    correo_contador         VARCHAR(150) NULL,
    observaciones           TEXT         NULL,
    created_at              TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at              TIMESTAMP NULL,
    created_by              INT NULL,
    updated_by              INT NULL,
    eliminado               BOOLEAN NOT NULL DEFAULT false,
    deleted_at              TIMESTAMP NULL,
    deleted_by              INT NULL
);

COMMENT ON TABLE empresa_datos_societarios IS
    'Datos societarios de la empresa para los documentos de la Superintendencia de Compañías. Una fila vigente por empresa.';

CREATE UNIQUE INDEX IF NOT EXISTS ux_empresa_datos_societarios
    ON empresa_datos_societarios (id_empresa)
    WHERE eliminado = false;

-- 2. Socios / accionistas -----------------------------------------------------
CREATE TABLE IF NOT EXISTS empresa_socios (
    id                      SERIAL PRIMARY KEY,
    id_empresa              INT NOT NULL,
    tipo_identificacion     VARCHAR(10)  NOT NULL DEFAULT 'CEDULA',   -- CEDULA | RUC | PASAPORTE
    identificacion          VARCHAR(20)  NOT NULL,
    nombre                  VARCHAR(250) NOT NULL,
    tipo_persona            VARCHAR(10)  NOT NULL DEFAULT 'NATURAL',  -- NATURAL | JURIDICA
    nacionalidad            VARCHAR(60)  NULL,
    correo                  VARCHAR(150) NULL,
    telefono                VARCHAR(30)  NULL,
    capital                 NUMERIC(16,2) NOT NULL DEFAULT 0,
    numero_acciones         NUMERIC(16,2) NULL,         -- acciones o participaciones
    fecha_ingreso           DATE         NULL,
    estado                  VARCHAR(10)  NOT NULL DEFAULT 'activo',   -- activo | inactivo
    created_at              TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at              TIMESTAMP NULL,
    created_by              INT NULL,
    updated_by              INT NULL,
    eliminado               BOOLEAN NOT NULL DEFAULT false,
    deleted_at              TIMESTAMP NULL,
    deleted_by              INT NULL
);

COMMENT ON TABLE empresa_socios IS
    'Socios o accionistas de la empresa con su capital: nómina de socios, acta de junta y firmas de la presentación Supercias.';

CREATE UNIQUE INDEX IF NOT EXISTS ux_empresa_socios_identificacion
    ON empresa_socios (id_empresa, identificacion)
    WHERE eliminado = false;

CREATE INDEX IF NOT EXISTS ix_empresa_socios_empresa
    ON empresa_socios (id_empresa)
    WHERE eliminado = false;

-- 3. Administradores ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS empresa_administradores (
    id                      SERIAL PRIMARY KEY,
    id_empresa              INT NOT NULL,
    cargo                   VARCHAR(30)  NOT NULL,      -- GERENTE_GENERAL | PRESIDENTE | COMISARIO | SECRETARIO | OTRO
    cargo_detalle           VARCHAR(100) NULL,          -- nombre del cargo cuando es OTRO
    tipo_identificacion     VARCHAR(10)  NOT NULL DEFAULT 'CEDULA',
    identificacion          VARCHAR(20)  NOT NULL,
    nombre                  VARCHAR(250) NOT NULL,
    nacionalidad            VARCHAR(60)  NULL,
    correo                  VARCHAR(150) NULL,
    es_representante_legal  BOOLEAN      NOT NULL DEFAULT false,
    fecha_nombramiento      DATE         NULL,
    periodo_anios           INT          NULL,
    fecha_inscripcion_rm    DATE         NULL,
    estado                  VARCHAR(10)  NOT NULL DEFAULT 'activo',   -- activo | inactivo
    created_at              TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at              TIMESTAMP NULL,
    created_by              INT NULL,
    updated_by              INT NULL,
    eliminado               BOOLEAN NOT NULL DEFAULT false,
    deleted_at              TIMESTAMP NULL,
    deleted_by              INT NULL
);

COMMENT ON TABLE empresa_administradores IS
    'Administradores de la empresa (gerente, presidente, comisario…) con su nombramiento: nómina de administradores y firmas de la presentación Supercias.';

CREATE INDEX IF NOT EXISTS ix_empresa_administradores_empresa
    ON empresa_administradores (id_empresa)
    WHERE eliminado = false;

-- Comprobación (deben devolver las 3 tablas, no NULL):
-- SELECT to_regclass('public.empresa_datos_societarios'),
--        to_regclass('public.empresa_socios'),
--        to_regclass('public.empresa_administradores');
