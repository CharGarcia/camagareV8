-- Mis Finanzas: clientes y proveedores cuyos documentos se cuentan siempre.
-- Ejecutar DESPUÉS de 2026-12-28_mis_finanzas_enlaces.sql. Solo crea una tabla nueva. Se puede ejecutar más de una vez.
-- Para revertir: DROP TABLE mf_enlaces_fijos;
BEGIN;

CREATE TABLE IF NOT EXISTS mf_enlaces_fijos (
    id           SERIAL PRIMARY KEY,
    id_usuario   INTEGER NOT NULL REFERENCES usuarios(id),
    id_empresa   INTEGER NOT NULL REFERENCES empresas(id),
    tipo         VARCHAR(10) NOT NULL,               -- ventas | compras
    id_tercero   INTEGER NOT NULL,                   -- clientes.id en ventas; proveedores.id en compras
    id_categoria INTEGER REFERENCES mf_categorias(id),
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP,
    created_by   INTEGER,
    updated_by   INTEGER,
    eliminado    BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at   TIMESTAMP,
    deleted_by   INTEGER,
    CONSTRAINT ck_mf_enlaces_fijos_tipo CHECK (tipo IN ('ventas', 'compras'))
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mf_enlaces_fijos ON mf_enlaces_fijos (id_usuario, id_empresa, tipo, id_tercero) WHERE eliminado = false;

COMMIT;
