-- ============================================================================
--  Adjuntos de la presentación anual (Presentación Supercias — Fase 5)
-- ----------------------------------------------------------------------------
--  Para qué: los PDF que la compañía presenta junto con lo que genera el
--  sistema y que vienen de fuera: el informe de auditoría externa (si está
--  obligada) y otros anexos. Entran en el ZIP de entrega
--  (Estados Financieros › Presentación anual › Entrega).
--
--   ef_presentacion_adjuntos  tipo auditoria_externa (uno vigente) u otro
--        (varios, con descripción). El archivo va en storage/ (ruta relativa)
--        con su huella SHA-256. Eliminar = eliminación lógica.
--
--  Requiere: database/2026-12-15_presentacion_anual_eeff.sql (Fase 2).
--  Tabla operativa (lleva id_empresa y campos de auditoría).
--  Toca datos: no. Reversible: sí (DROP TABLE; la presentación sigue
--  funcionando sin adjuntos).
--  Idempotente: se puede ejecutar varias veces sin efecto.
-- ============================================================================

CREATE TABLE IF NOT EXISTS ef_presentacion_adjuntos (
    id                      SERIAL PRIMARY KEY,
    id_empresa              INT NOT NULL,
    id_presentacion         INT NOT NULL REFERENCES ef_presentaciones (id),
    tipo                    VARCHAR(30) NOT NULL,   -- auditoria_externa | otro
    descripcion             VARCHAR(200) NULL,
    nombre_original         VARCHAR(255) NOT NULL,
    archivo_ruta            TEXT NOT NULL,          -- relativa a storage/
    hash_sha256             CHAR(64) NOT NULL,
    tamano                  INT NOT NULL,
    created_at              TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at              TIMESTAMP NULL,
    created_by              INT NULL,
    updated_by              INT NULL,
    eliminado               BOOLEAN NOT NULL DEFAULT false,
    deleted_at              TIMESTAMP NULL,
    deleted_by              INT NULL,
    CONSTRAINT ck_ef_adjuntos_tipo CHECK (tipo IN ('auditoria_externa', 'otro'))
);

CREATE INDEX IF NOT EXISTS ix_ef_adjuntos_presentacion
    ON ef_presentacion_adjuntos (id_presentacion)
    WHERE eliminado = false;
