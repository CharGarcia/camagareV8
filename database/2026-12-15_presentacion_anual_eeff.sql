-- ============================================================================
--  Presentación anual de estados financieros (Presentación Supercias — Fase 2)
-- ----------------------------------------------------------------------------
--  Para qué: el paquete que una sociedad presenta cada año a la
--  Superintendencia de Compañías. Se arma desde Estados Financieros ›
--  Presentación anual:
--
--   1. ef_presentaciones        una por empresa y año. Guarda una COPIA FIJA
--                               de las cifras (Situación financiera,
--                               Resultados, Cambios en el patrimonio y Flujos
--                               de efectivo del año y del año anterior), para
--                               que lo presentado no cambie si luego se
--                               corrige un asiento. Se vuelven a tomar con
--                               «Actualizar cifras» mientras esté en borrador.
--   2. ef_presentacion_notas    notas explicativas, editables. Una nota puede
--                               llevar al final el detalle de una cuenta
--                               (tomado de las cifras) o la lista de socios.
--
--  Requiere: database/2026-12-15_datos_societarios.sql (Fase 1).
--  Tablas operativas (llevan id_empresa y campos de auditoría).
--  Toca datos: no. Reversible: sí (DROP TABLE de las dos; el reporte sigue
--  funcionando y la ventana avisa que falta el SQL).
--  Idempotente: se puede ejecutar varias veces sin efecto.
-- ============================================================================

-- 1. Presentaciones (una por año) ------------------------------------------------
CREATE TABLE IF NOT EXISTS ef_presentaciones (
    id                      SERIAL PRIMARY KEY,
    id_empresa              INT NOT NULL,
    anio                    INT NOT NULL,
    nivel                   SMALLINT NOT NULL DEFAULT 4,   -- nivel de cuentas que muestran los estados
    estado                  VARCHAR(15) NOT NULL DEFAULT 'borrador',  -- borrador | cerrada
    cifras                  JSONB NULL,                    -- copia fija de los 4 estados (año y año anterior)
    cifras_at               TIMESTAMP NULL,
    cifras_by               INT NULL,
    observaciones           TEXT NULL,
    cerrada_at              TIMESTAMP NULL,
    cerrada_by              INT NULL,
    created_at              TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at              TIMESTAMP NULL,
    created_by              INT NULL,
    updated_by              INT NULL,
    eliminado               BOOLEAN NOT NULL DEFAULT false,
    deleted_at              TIMESTAMP NULL,
    deleted_by              INT NULL,
    CONSTRAINT ck_ef_presentaciones_estado CHECK (estado IN ('borrador', 'cerrada')),
    CONSTRAINT ck_ef_presentaciones_nivel  CHECK (nivel BETWEEN 1 AND 5)
);

COMMENT ON TABLE ef_presentaciones IS
    'Presentación anual de estados financieros a la Superintendencia de Compañías. Una vigente por empresa y año; cifras = copia fija de los estados.';

CREATE UNIQUE INDEX IF NOT EXISTS ux_ef_presentaciones_anio
    ON ef_presentaciones (id_empresa, anio)
    WHERE eliminado = false;

-- 2. Notas explicativas --------------------------------------------------------
CREATE TABLE IF NOT EXISTS ef_presentacion_notas (
    id                      SERIAL PRIMARY KEY,
    id_empresa              INT NOT NULL,
    id_presentacion         INT NOT NULL REFERENCES ef_presentaciones (id),
    orden                   INT NOT NULL DEFAULT 0,
    titulo                  VARCHAR(200) NOT NULL,
    contenido               TEXT NULL,                     -- HTML ya depurado (HTMLPurifier)
    anexo                   VARCHAR(20) NULL,              -- NULL | cuenta | socios
    cuenta_codigo           VARCHAR(50) NULL,              -- con anexo = cuenta
    created_at              TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at              TIMESTAMP NULL,
    created_by              INT NULL,
    updated_by              INT NULL,
    eliminado               BOOLEAN NOT NULL DEFAULT false,
    deleted_at              TIMESTAMP NULL,
    deleted_by              INT NULL,
    CONSTRAINT ck_ef_presentacion_notas_anexo CHECK (anexo IS NULL OR anexo IN ('cuenta', 'socios'))
);

COMMENT ON TABLE ef_presentacion_notas IS
    'Notas explicativas de una presentación anual de estados financieros. Se numeran por orden al imprimir.';

CREATE INDEX IF NOT EXISTS ix_ef_presentacion_notas_presentacion
    ON ef_presentacion_notas (id_presentacion, orden)
    WHERE eliminado = false;
