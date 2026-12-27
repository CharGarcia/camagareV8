-- Mis Finanzas, fase 2: enlazar ventas, compras y rol de pagos.
-- Ejecutar DESPUÉS de 2026-12-27_mis_finanzas.sql. Solo crea tablas nuevas y una categoría; no toca
-- ventas, compras, empleados ni roles. Se puede ejecutar más de una vez.
-- Para revertir: DROP TABLE mf_enlaces_documentos, mf_enlaces, mf_vinculos_rol;
BEGIN;

-- Qué enlazó cada usuario, por empresa. Los valores no se copian: se leen del documento.
CREATE TABLE IF NOT EXISTS mf_enlaces (
    id          SERIAL PRIMARY KEY,
    id_usuario  INTEGER NOT NULL REFERENCES usuarios(id),
    id_empresa  INTEGER NOT NULL REFERENCES empresas(id),
    tipo        VARCHAR(10) NOT NULL,                -- ventas | compras | rol
    modo        VARCHAR(10) NOT NULL,                -- auto | elegir
    alcance     VARCHAR(10) NOT NULL DEFAULT 'todas',-- compras: personal | todas
    desde       DATE NOT NULL,                       -- cobros y pagos desde esta fecha
    id_empleado INTEGER REFERENCES empleados(id),    -- solo rol
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP,
    created_by  INTEGER,
    updated_by  INTEGER,
    eliminado   BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at  TIMESTAMP,
    deleted_by  INTEGER,
    CONSTRAINT ck_mf_enlaces_tipo    CHECK (tipo IN ('ventas', 'compras', 'rol')),
    CONSTRAINT ck_mf_enlaces_modo    CHECK (modo IN ('auto', 'elegir')),
    CONSTRAINT ck_mf_enlaces_alcance CHECK (alcance IN ('personal', 'todas')),
    CONSTRAINT ck_mf_enlaces_rol     CHECK ((tipo = 'rol') = (id_empleado IS NOT NULL))
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mf_enlaces ON mf_enlaces (id_usuario, id_empresa, tipo, COALESCE(id_empleado, 0)) WHERE eliminado = false;

-- Documentos que el usuario incluyó, excluyó o cambió de categoría.
CREATE TABLE IF NOT EXISTS mf_enlaces_documentos (
    id           SERIAL PRIMARY KEY,
    id_usuario   INTEGER NOT NULL REFERENCES usuarios(id),
    id_empresa   INTEGER NOT NULL REFERENCES empresas(id),
    documento    VARCHAR(15) NOT NULL,               -- FACTURA | RECIBO | COMPRA | LIQUIDACION
    id_documento INTEGER NOT NULL,
    incluido     BOOLEAN,                            -- NULL = lo que diga el enlace
    id_categoria INTEGER REFERENCES mf_categorias(id),
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP,
    created_by   INTEGER,
    updated_by   INTEGER,
    eliminado    BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at   TIMESTAMP,
    deleted_by   INTEGER,
    CONSTRAINT ck_mf_enl_doc CHECK (documento IN ('FACTURA', 'RECIBO', 'COMPRA', 'LIQUIDACION'))
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mf_enlaces_documentos ON mf_enlaces_documentos (id_usuario, documento, id_documento) WHERE eliminado = false;

-- Comprobación de que el usuario es ese empleado: código al correo de la ficha o aprobación de la empresa.
CREATE TABLE IF NOT EXISTS mf_vinculos_rol (
    id           SERIAL PRIMARY KEY,
    id_usuario   INTEGER NOT NULL REFERENCES usuarios(id),
    id_empresa   INTEGER NOT NULL REFERENCES empresas(id),
    id_empleado  INTEGER NOT NULL REFERENCES empleados(id),
    estado       VARCHAR(12) NOT NULL,               -- codigo | solicitado | aprobado | rechazado
    codigo_hash  VARCHAR(255),
    expira_at    TIMESTAMP,
    intentos     INTEGER NOT NULL DEFAULT 0,
    envios       INTEGER NOT NULL DEFAULT 0,         -- códigos enviados en la última hora
    envios_desde TIMESTAMP,
    resuelto_at  TIMESTAMP,
    resuelto_por INTEGER,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP,
    created_by   INTEGER,
    updated_by   INTEGER,
    eliminado    BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at   TIMESTAMP,
    deleted_by   INTEGER,
    CONSTRAINT ck_mf_vinculos_estado CHECK (estado IN ('codigo', 'solicitado', 'aprobado', 'rechazado'))
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mf_vinculos_rol ON mf_vinculos_rol (id_usuario, id_empleado) WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS idx_mf_vinculos_solicitudes ON mf_vinculos_rol (id_empresa) WHERE eliminado = false AND estado = 'solicitado';

INSERT INTO mf_categorias (codigo, tipo, clase, nombre, icono, orden)
SELECT 'negocio', 'gasto', 'ajustable', 'Gastos del negocio', 'bi-shop', 95
 WHERE NOT EXISTS (SELECT 1 FROM mf_categorias WHERE id_usuario IS NULL AND codigo = 'negocio');

COMMIT;
