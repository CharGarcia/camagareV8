-- =============================================================================
-- Asistente de ajustes con IA en Estados Financieros — FASE 5
-- -----------------------------------------------------------------------------
-- Qué hace:
--   1. declaracion_renta_presentada (operativa): ejercicios con declaración de
--      impuesto a la renta (F101/F102) ya presentada al SRI. Con un ejercicio
--      marcado, el asistente bloquea (rojo) los ajustes que cambian el resultado
--      o las cuentas de impuestos de ese año.
--   2. eeff_cuentas_no_deducibles (operativa): cuentas de gasto que la empresa
--      marca como no deducibles (además de las que lo dicen en el nombre). El
--      asistente bloquea reclasificarlas a gastos deducibles sin documento.
--   3. eeff_asistente_config_global (GLOBAL, sin id_empresa, una sola fila):
--      encendido general, modelo, créditos por consulta y por propuesta,
--      consultas por usuario y día, y vueltas de herramientas por consulta.
--      Se administra en /config/asistente-ajustes-eeff (solo nivel 3).
--   4. Tarjeta «Asistente de ajustes (EEFF)» en /config (solo nivel 3).
-- Requiere: haber aplicado antes las fases 1, 2 y 3 (2026-12-19_asistente_ajustes_eeff_fase*.sql).
-- Toca datos: inserta la fila de configuración global (con los valores que ya
--   regían) y la tarjeta de /config. No modifica registros existentes.
-- Idempotente: sí (IF NOT EXISTS / comprobación previa). Se puede reejecutar.
-- Bloqueo: ninguno (solo tablas nuevas).
-- Revertir:
--   DELETE FROM configuracion_opcion_enlaces WHERE ruta = '/config/asistente-ajustes-eeff';
--   DELETE FROM configuracion_opciones WHERE nombre = 'Asistente de ajustes (EEFF)';
--   DROP TABLE IF EXISTS eeff_asistente_config_global, eeff_cuentas_no_deducibles, declaracion_renta_presentada;
-- =============================================================================

-- --- 1. Ejercicios con renta declarada ----------------------------------------
CREATE TABLE IF NOT EXISTS declaracion_renta_presentada (
    id                  SERIAL PRIMARY KEY,
    id_empresa          INTEGER      NOT NULL,
    anio                SMALLINT     NOT NULL CHECK (anio BETWEEN 2000 AND 2100),
    formulario          VARCHAR(10)  NOT NULL DEFAULT 'F101' CHECK (formulario IN ('F101', 'F102')),
    fecha_presentacion  DATE         NOT NULL,
    numero_formulario   VARCHAR(40),                -- número de formulario / adhesivo del SRI
    sustitutiva         BOOLEAN      NOT NULL DEFAULT FALSE,
    observaciones       VARCHAR(500),
    created_at          TIMESTAMP    NOT NULL DEFAULT NOW(),
    updated_at          TIMESTAMP    NOT NULL DEFAULT NOW(),
    created_by          INTEGER,
    updated_by          INTEGER,
    eliminado           BOOLEAN      NOT NULL DEFAULT FALSE,
    deleted_at          TIMESTAMP,
    deleted_by          INTEGER
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_declaracion_renta_presentada_anio
    ON declaracion_renta_presentada (id_empresa, anio) WHERE eliminado = false;

-- --- 2. Cuentas no deducibles -------------------------------------------------
CREATE TABLE IF NOT EXISTS eeff_cuentas_no_deducibles (
    id                  SERIAL PRIMARY KEY,
    id_empresa          INTEGER      NOT NULL,
    id_cuenta_contable  INTEGER      NOT NULL,
    motivo              VARCHAR(300),
    created_at          TIMESTAMP    NOT NULL DEFAULT NOW(),
    updated_at          TIMESTAMP    NOT NULL DEFAULT NOW(),
    created_by          INTEGER,
    updated_by          INTEGER,
    eliminado           BOOLEAN      NOT NULL DEFAULT FALSE,
    deleted_at          TIMESTAMP,
    deleted_by          INTEGER
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_eeff_cuentas_no_deducibles
    ON eeff_cuentas_no_deducibles (id_empresa, id_cuenta_contable) WHERE eliminado = false;

-- --- 3. Configuración global del asistente ------------------------------------
CREATE TABLE IF NOT EXISTS eeff_asistente_config_global (
    id                  INTEGER      PRIMARY KEY DEFAULT 1 CHECK (id = 1),
    activo              BOOLEAN      NOT NULL DEFAULT TRUE,
    mensaje_inactivo    VARCHAR(300),
    modelo              VARCHAR(60),                -- NULL = el modelo más capaz por defecto
    creditos_consulta   SMALLINT     NOT NULL DEFAULT 1 CHECK (creditos_consulta BETWEEN 0 AND 20),
    creditos_propuesta  SMALLINT     NOT NULL DEFAULT 2 CHECK (creditos_propuesta BETWEEN 0 AND 20),
    max_turnos_dia      SMALLINT     NOT NULL DEFAULT 60 CHECK (max_turnos_dia BETWEEN 1 AND 500),
    max_vueltas         SMALLINT     NOT NULL DEFAULT 8 CHECK (max_vueltas BETWEEN 2 AND 15),
    created_at          TIMESTAMP    NOT NULL DEFAULT NOW(),
    updated_at          TIMESTAMP    NOT NULL DEFAULT NOW(),
    created_by          INTEGER,
    updated_by          INTEGER
);
INSERT INTO eeff_asistente_config_global (id) VALUES (1) ON CONFLICT (id) DO NOTHING;

-- --- 4. Tarjeta en /config ----------------------------------------------------
DO $$
DECLARE
    v_id INTEGER;
BEGIN
    SELECT id INTO v_id FROM configuracion_opciones WHERE nombre IN ('Asistente de ajustes (EEFF)', 'Asistente IA de Estados Financieros') LIMIT 1;
    IF v_id IS NULL THEN
        INSERT INTO configuracion_opciones
            (nombre, descripcion, icono, clase_color, nivel_minimo, orden, activo)
        VALUES
            ('Asistente de ajustes (EEFF)',
             'Encendido, modelo de IA, créditos y límites del Asistente IA de Estados Financieros para todas las empresas, y su consumo.',
             'robot', 'primary', 3, 41, TRUE)
        RETURNING id INTO v_id;

        INSERT INTO configuracion_opcion_enlaces
            (id_opcion, etiqueta, ruta, clase_btn, orden)
        VALUES
            (v_id, 'Administrar', '/config/asistente-ajustes-eeff', 'primary', 0);
    END IF;
END $$;
