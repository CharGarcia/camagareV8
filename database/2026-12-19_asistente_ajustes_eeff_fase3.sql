-- =============================================================================
-- Asistente de ajustes con IA en Estados Financieros — FASE 3 (normativa y riesgo)
-- -----------------------------------------------------------------------------
-- Qué hace:
--   1. Biblioteca GLOBAL de normativa (sin id_empresa): ia_normativa_documentos y
--      sus fragmentos con índice de texto (tsvector en español). La carga el nivel 3
--      en /config/normativa-ia; la IA solo cita lo que devuelve buscar_normativa.
--   2. eeff_cuentas_protegidas (operativa): cuentas que la empresa marca como
--      siempre rojo (no se ajustan) o siempre amarillo (piden soporte).
--   3. eeff_ajustes_config (operativa): topes por empresa (líneas y monto por propuesta).
--   4. eeff_ajustes_propuestas: columnas normas (citas), cifra_cuenta y cifra_valor.
--   5. Tarjeta «Normativa para la IA» en /config (solo nivel 3).
-- Requiere: haber aplicado antes 2026-12-19_asistente_ajustes_eeff_fase1.sql y _fase2.sql.
-- Toca datos: solo inserta la tarjeta de /config. No modifica registros existentes.
-- Idempotente: sí (IF NOT EXISTS / comprobación previa). Se puede reejecutar.
-- Bloqueo: el ALTER de eeff_ajustes_propuestas es instantáneo (columnas sin valor por defecto).
-- Revertir:
--   DELETE FROM configuracion_opcion_enlaces WHERE ruta = '/config/normativa-ia';
--   DELETE FROM configuracion_opciones WHERE nombre = 'Normativa para la IA';
--   ALTER TABLE eeff_ajustes_propuestas DROP COLUMN IF EXISTS normas, DROP COLUMN IF EXISTS cifra_cuenta, DROP COLUMN IF EXISTS cifra_valor;
--   DROP TABLE IF EXISTS eeff_ajustes_config, eeff_cuentas_protegidas, ia_normativa_fragmentos, ia_normativa_documentos;
-- =============================================================================

-- --- 1. Biblioteca global de normativa ----------------------------------------
CREATE TABLE IF NOT EXISTS ia_normativa_documentos (
    id              SERIAL PRIMARY KEY,
    titulo          VARCHAR(300) NOT NULL,
    fuente          VARCHAR(200) NOT NULL,          -- p. ej. «NIIF para las PYMES», «LORTI», «Resolución SRI»
    marco           VARCHAR(20)  NOT NULL CHECK (marco IN ('NIIF_PYMES', 'NIIF_COMPLETAS', 'TRIBUTARIO', 'SOCIETARIO', 'OTRO')),
    version         VARCHAR(100),
    vigente_desde   DATE NOT NULL,
    vigente_hasta   DATE,
    archivo         VARCHAR(300),                   -- PDF guardado en storage/ia_normativa/ (NULL si se pegó el texto)
    paginas         INTEGER,
    fragmentos      INTEGER NOT NULL DEFAULT 0,
    estado          VARCHAR(12) NOT NULL DEFAULT 'listo' CHECK (estado IN ('listo', 'error', 'baja')),
    error_mensaje   VARCHAR(500),
    observaciones   TEXT,
    created_at      TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP,
    created_by      INTEGER,
    updated_by      INTEGER,
    eliminado       BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at      TIMESTAMP,
    deleted_by      INTEGER
);

CREATE TABLE IF NOT EXISTS ia_normativa_fragmentos (
    id              SERIAL PRIMARY KEY,
    id_documento    INTEGER NOT NULL REFERENCES ia_normativa_documentos(id),
    indice          INTEGER NOT NULL,
    pagina          INTEGER,
    referencia      VARCHAR(200),                   -- artículo / sección / párrafo detectado
    contenido       TEXT NOT NULL,
    contenido_tsv   TSVECTOR GENERATED ALWAYS AS (
                        to_tsvector('spanish', COALESCE(referencia, '') || ' ' || contenido)
                    ) STORED,
    created_at      TIMESTAMP NOT NULL DEFAULT NOW(),
    eliminado       BOOLEAN NOT NULL DEFAULT FALSE
);
CREATE INDEX IF NOT EXISTS idx_ia_normativa_fragmentos_tsv ON ia_normativa_fragmentos USING GIN (contenido_tsv);
CREATE INDEX IF NOT EXISTS idx_ia_normativa_fragmentos_doc ON ia_normativa_fragmentos (id_documento, indice);

-- --- 2. Cuentas protegidas por empresa ----------------------------------------
CREATE TABLE IF NOT EXISTS eeff_cuentas_protegidas (
    id                  SERIAL PRIMARY KEY,
    id_empresa          INTEGER NOT NULL,
    id_cuenta_contable  INTEGER NOT NULL,
    nivel               VARCHAR(10) NOT NULL CHECK (nivel IN ('rojo', 'amarillo')),
    motivo              VARCHAR(300) NOT NULL,
    created_at          TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at          TIMESTAMP,
    created_by          INTEGER,
    updated_by          INTEGER,
    eliminado           BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at          TIMESTAMP,
    deleted_by          INTEGER
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_eeff_cuentas_protegidas
    ON eeff_cuentas_protegidas (id_empresa, id_cuenta_contable) WHERE eliminado = false;

-- --- 3. Topes por empresa -------------------------------------------------------
CREATE TABLE IF NOT EXISTS eeff_ajustes_config (
    id              SERIAL PRIMARY KEY,
    id_empresa      INTEGER NOT NULL,
    max_lineas      INTEGER NOT NULL DEFAULT 20 CHECK (max_lineas BETWEEN 2 AND 50),
    max_monto       NUMERIC(18,2) CHECK (max_monto IS NULL OR max_monto > 0),   -- NULL = sin tope
    created_at      TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP,
    created_by      INTEGER,
    updated_by      INTEGER,
    eliminado       BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at      TIMESTAMP,
    deleted_by      INTEGER
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_eeff_ajustes_config_empresa
    ON eeff_ajustes_config (id_empresa) WHERE eliminado = false;

-- --- 4. Citas y cifra objetivo en las propuestas --------------------------------
ALTER TABLE eeff_ajustes_propuestas
    ADD COLUMN IF NOT EXISTS normas       JSONB,
    ADD COLUMN IF NOT EXISTS cifra_cuenta VARCHAR(40),
    ADD COLUMN IF NOT EXISTS cifra_valor  NUMERIC(18,2);

-- --- 5. Tarjeta en /config (solo nivel 3) ---------------------------------------
DO $$
DECLARE
    v_id INTEGER;
BEGIN
    SELECT id INTO v_id FROM configuracion_opciones WHERE nombre = 'Normativa para la IA' LIMIT 1;
    IF v_id IS NULL THEN
        INSERT INTO configuracion_opciones
            (nombre, descripcion, icono, clase_color, nivel_minimo, orden, activo)
        VALUES
            ('Normativa para la IA',
             'Biblioteca de normas (NIIF, NIC, LORTI, resoluciones de SRI y Supercías) que cita el Asistente IA de Estados Financieros al proponer ajustes.',
             'journal-bookmark', 'primary', 3, 40, TRUE)
        RETURNING id INTO v_id;

        INSERT INTO configuracion_opcion_enlaces
            (id_opcion, etiqueta, ruta, clase_btn, orden)
        VALUES
            (v_id, 'Administrar', '/config/normativa-ia', 'primary', 0);
    END IF;
END $$;
