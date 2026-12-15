-- ============================================================================
--  Documentos de la presentación anual (Presentación Supercias — Fase 3)
-- ----------------------------------------------------------------------------
--  Para qué: los documentos redactados que acompañan a los estados financieros
--  de cada año: informe de gerencia, informe del comisario, acta de la junta
--  general y nómina de administradores y socios. Se generan con un texto base
--  (Estados Financieros › Presentación anual › Documentos) que el usuario
--  completa o cambia.
--
--   ef_presentacion_documentos   uno por presentación y tipo.
--      datos      lo que se pide para redactarlo (fecha, tipo de junta,
--                 asistentes, destino de utilidades, comisario…).
--      contenido  el texto, HTML ya depurado. Las marcas [[…]] se cambian por
--                 tablas al imprimir (cifras, asistentes, socios…).
--
--  Requiere: database/2026-12-15_presentacion_anual_eeff.sql (Fase 2).
--  Tabla operativa (lleva id_empresa y campos de auditoría).
--  Toca datos: no. Reversible: sí (DROP TABLE; la presentación anual sigue
--  funcionando sin la pestaña Documentos).
--  Idempotente: se puede ejecutar varias veces sin efecto.
-- ============================================================================

CREATE TABLE IF NOT EXISTS ef_presentacion_documentos (
    id                      SERIAL PRIMARY KEY,
    id_empresa              INT NOT NULL,
    id_presentacion         INT NOT NULL REFERENCES ef_presentaciones (id),
    tipo                    VARCHAR(30) NOT NULL,          -- informe_gerencia | informe_comisario | acta_junta | nomina
    datos                   JSONB NULL,
    contenido               TEXT NULL,
    generado_at             TIMESTAMP NULL,                -- último «Generar texto base»
    created_at              TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at              TIMESTAMP NULL,
    created_by              INT NULL,
    updated_by              INT NULL,
    eliminado               BOOLEAN NOT NULL DEFAULT false,
    deleted_at              TIMESTAMP NULL,
    deleted_by              INT NULL,
    CONSTRAINT ck_ef_presentacion_documentos_tipo
        CHECK (tipo IN ('informe_gerencia', 'informe_comisario', 'acta_junta', 'nomina'))
);

COMMENT ON TABLE ef_presentacion_documentos IS
    'Documentos redactados de la presentación anual (informe de gerencia, del comisario, acta de junta, nómina). Uno vigente por presentación y tipo.';

CREATE UNIQUE INDEX IF NOT EXISTS ux_ef_presentacion_documentos_tipo
    ON ef_presentacion_documentos (id_presentacion, tipo)
    WHERE eliminado = false;
