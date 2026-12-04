-- ============================================================================
-- Portal público «Mis comprobantes» (2026-12-04)
--
-- Un solo portal para todas las empresas: el cliente/proveedor escribe su cédula
-- o RUC, verifica con un código enviado a un correo registrado en sus fichas y ve
-- los comprobantes autorizados (producción) que le emitieron las empresas cuya
-- ficha tiene ese correo. Ver docs/manual/guias/portal-mis-comprobantes.md.
--
-- Tablas:
--   portal_comprobantes_codigos   códigos de 6 dígitos enviados al correo (globales:
--                                 el código no pertenece a una empresa, sino a la
--                                 identificación + correo que se verifica).
--   portal_comprobantes_sesiones  sesión del portal tras verificar (correos verificados).
--   portal_comprobantes_accesos   bitácora: consultas, listados y descargas (PDF/XML/ZIP).
--   portal_comprobantes_empresas  opción por empresa «Publicar mis comprobantes en el
--                                 portal». Sin fila = publica (valor por defecto).
--
-- Ejecutar en pgAdmin ANTES de desplegar el código. Es idempotente.
-- ============================================================================

BEGIN;

CREATE TABLE IF NOT EXISTS portal_comprobantes_codigos (
    id              BIGSERIAL PRIMARY KEY,
    identificacion  VARCHAR(20)  NOT NULL,
    correo          VARCHAR(255) NOT NULL,
    codigo_hash     VARCHAR(255) NOT NULL,
    intentos        SMALLINT     NOT NULL DEFAULT 0,
    expira_at       TIMESTAMP    NOT NULL,
    verificado_at   TIMESTAMP    NULL,
    ip              VARCHAR(45)  NOT NULL,
    user_agent      VARCHAR(300) NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_pc_codigos_ident ON portal_comprobantes_codigos (identificacion, created_at);
CREATE INDEX IF NOT EXISTS idx_pc_codigos_ip    ON portal_comprobantes_codigos (ip, created_at);
CREATE INDEX IF NOT EXISTS idx_pc_codigos_correo ON portal_comprobantes_codigos (correo, created_at);

CREATE TABLE IF NOT EXISTS portal_comprobantes_sesiones (
    id              BIGSERIAL PRIMARY KEY,
    token_hash      CHAR(64)     NOT NULL UNIQUE,
    identificacion  VARCHAR(20)  NOT NULL,
    correos         JSONB        NOT NULL DEFAULT '[]'::jsonb,
    ip              VARCHAR(45)  NOT NULL,
    user_agent      VARCHAR(300) NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT now(),
    ultimo_uso_at   TIMESTAMP    NOT NULL DEFAULT now(),
    expira_at       TIMESTAMP    NOT NULL,
    cerrada_at      TIMESTAMP    NULL
);

CREATE TABLE IF NOT EXISTS portal_comprobantes_accesos (
    id              BIGSERIAL PRIMARY KEY,
    id_sesion       BIGINT       NULL REFERENCES portal_comprobantes_sesiones (id),
    id_empresa      INTEGER      NULL REFERENCES empresas (id),
    identificacion  VARCHAR(20)  NULL,
    tipo_documento  VARCHAR(30)  NULL,
    id_documento    INTEGER      NULL,
    accion          VARCHAR(20)  NOT NULL,   -- consulta | ingreso | pdf | xml | zip
    ip              VARCHAR(45)  NOT NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_pc_accesos_ip      ON portal_comprobantes_accesos (ip, accion, created_at);
CREATE INDEX IF NOT EXISTS idx_pc_accesos_empresa ON portal_comprobantes_accesos (id_empresa, created_at);
CREATE INDEX IF NOT EXISTS idx_pc_accesos_doc     ON portal_comprobantes_accesos (tipo_documento, id_documento);

CREATE TABLE IF NOT EXISTS portal_comprobantes_empresas (
    id          SERIAL PRIMARY KEY,
    id_empresa  INTEGER   NOT NULL REFERENCES empresas (id),
    publicar    BOOLEAN   NOT NULL DEFAULT true,
    created_at  TIMESTAMP NOT NULL DEFAULT now(),
    updated_at  TIMESTAMP NULL,
    created_by  INTEGER   NULL,
    updated_by  INTEGER   NULL,
    eliminado   BOOLEAN   NOT NULL DEFAULT false,
    deleted_at  TIMESTAMP NULL,
    deleted_by  INTEGER   NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_pc_empresas_empresa
    ON portal_comprobantes_empresas (id_empresa) WHERE eliminado = false;

COMMENT ON TABLE portal_comprobantes_codigos  IS 'Portal Mis comprobantes: códigos de verificación enviados al correo (global).';
COMMENT ON TABLE portal_comprobantes_sesiones IS 'Portal Mis comprobantes: sesiones verificadas y sus correos (global).';
COMMENT ON TABLE portal_comprobantes_accesos  IS 'Portal Mis comprobantes: bitácora de consultas y descargas.';
COMMENT ON TABLE portal_comprobantes_empresas IS 'Portal Mis comprobantes: si la empresa publica sus comprobantes (sin fila = sí).';

-- Índices para buscar las fichas de un tercero en TODAS las empresas (el índice
-- existente empieza por id_empresa y no sirve sin ella) y las liquidaciones por
-- proveedor. Sin CONCURRENTLY para que todo el script corra de una vez en pgAdmin
-- (pgAdmin lo ejecuta dentro de una transacción); en tablas de este tamaño la
-- creación tarda segundos y solo pausa las escrituras de esas tablas mientras dura.
CREATE INDEX IF NOT EXISTS idx_clientes_identificacion_global
    ON clientes (identificacion) WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS idx_proveedores_identificacion_global
    ON proveedores (identificacion) WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS idx_liquidaciones_proveedor
    ON liquidaciones_cabecera (id_proveedor);

COMMIT;
