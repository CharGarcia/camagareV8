-- Mis Finanzas: cada persona cambia el nombre, la clase o esconde las opciones de gastos e ingresos.
-- Las opciones generales no se modifican: aquí se guarda solo lo que cambió cada usuario.
-- Ejecutar DESPUÉS de 2026-12-27_mis_finanzas.sql. Se puede ejecutar más de una vez.
-- Para revertir: DROP TABLE mf_categorias_ajustes;
BEGIN;

CREATE TABLE IF NOT EXISTS mf_categorias_ajustes (
    id            SERIAL PRIMARY KEY,
    id_usuario    INTEGER NOT NULL REFERENCES usuarios(id),
    id_categoria  INTEGER NOT NULL REFERENCES mf_categorias(id),
    nombre        VARCHAR(60),                       -- NULL = el original
    clase         VARCHAR(15),                       -- NULL = la original
    oculta        BOOLEAN NOT NULL DEFAULT FALSE,    -- no se ofrece al registrar; lo ya registrado se conserva
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP,
    created_by    INTEGER,
    updated_by    INTEGER,
    eliminado     BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at    TIMESTAMP,
    deleted_by    INTEGER,
    CONSTRAINT ck_mf_cat_ajustes_clase CHECK (clase IS NULL OR clase IN ('fija', 'ajustable', 'prescindible'))
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mf_cat_ajustes ON mf_categorias_ajustes (id_usuario, id_categoria) WHERE eliminado = false;

COMMIT;
