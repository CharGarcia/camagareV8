-- ============================================================================
-- Conciliación Bancaria (modulos/control-bancario): carga del estado de cuenta
-- (14-12-2026, fase 1)
-- ----------------------------------------------------------------------------
-- Se sube el extracto del banco (Excel/CSV/PDF, leído con un formato de
-- conciliacion_perfiles que tenga «modo_salidas»), el sistema propone el cruce
-- de cada línea con un cobro/pago registrado y, al Aplicar, registra la Fecha
-- Banco de lo confirmado (control_bancario_movimientos, por origen).
--
-- - control_bancario_extractos         : un archivo subido (cabecera).
-- - control_bancario_extracto_lineas   : cada línea del banco y su estado de cruce.
-- - control_bancario_extracto_cruces   : línea ↔ movimiento (origen_tipo/origen_id
--                                        del listado: ingreso, egreso, trasp_in,
--                                        trasp_out, liq_tarj_l). Admite que una línea
--                                        cubra varios movimientos. Guarda la Fecha
--                                        Banco anterior para poder deshacer (Anular).
--
-- No destructiva e idempotente. En pgAdmin: ejecutar todo el bloque.
-- Requiere: empresas, empresa_formas_pago, conciliacion_perfiles.
-- ============================================================================

BEGIN;

CREATE TABLE IF NOT EXISTS control_bancario_extractos (
    id                  SERIAL PRIMARY KEY,
    id_empresa          INTEGER NOT NULL REFERENCES empresas(id),
    id_forma_pago       INTEGER NOT NULL REFERENCES empresa_formas_pago(id),
    id_perfil           INTEGER NULL REFERENCES conciliacion_perfiles(id),
    nombre_archivo      VARCHAR(255) NOT NULL,
    hash_archivo        VARCHAR(64)  NOT NULL,
    fecha_desde         DATE NULL,
    fecha_hasta         DATE NULL,
    saldo_inicial_banco NUMERIC(14,2) NULL,
    saldo_final_banco   NUMERIC(14,2) NULL,
    total_creditos      NUMERIC(14,2) NOT NULL DEFAULT 0,
    total_debitos       NUMERIC(14,2) NOT NULL DEFAULT 0,
    total_lineas        INTEGER NOT NULL DEFAULT 0,
    -- borrador: cargado, se revisa el cruce | aplicado: ya registró las Fechas Banco
    -- anulado: deshecho (las Fechas Banco volvieron a su valor anterior)
    estado              VARCHAR(12) NOT NULL DEFAULT 'borrador'
        CHECK (estado IN ('borrador', 'aplicado', 'anulado')),
    aplicado_at         TIMESTAMP NULL,
    aplicado_by         INTEGER NULL,
    observaciones       TEXT NULL,

    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INTEGER,
    updated_by INTEGER,
    eliminado  BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at TIMESTAMP,
    deleted_by INTEGER
);

CREATE INDEX IF NOT EXISTS idx_cbe_forma
    ON control_bancario_extractos (id_empresa, id_forma_pago, eliminado);
CREATE INDEX IF NOT EXISTS idx_cbe_hash
    ON control_bancario_extractos (id_empresa, id_forma_pago, hash_archivo) WHERE eliminado = FALSE;

CREATE TABLE IF NOT EXISTS control_bancario_extracto_lineas (
    id              SERIAL PRIMARY KEY,
    id_empresa      INTEGER NOT NULL REFERENCES empresas(id),
    id_extracto     INTEGER NOT NULL REFERENCES control_bancario_extractos(id),
    orden           INTEGER NOT NULL,
    fecha           DATE NOT NULL,
    descripcion     VARCHAR(500) NOT NULL DEFAULT '',
    referencia      VARCHAR(100) NULL,
    monto           NUMERIC(14,2) NOT NULL,          -- + entra a la cuenta, - sale
    saldo_banco     NUMERIC(14,2) NULL,
    -- Huella de la línea (cuenta + fecha + monto + descripción + referencia + n.º de
    -- repetición): detecta la misma línea en otro extracto que se solapa.
    hash_linea      VARCHAR(64) NOT NULL,
    -- sin_cruce | sugerido | ambiguo | confirmado | ignorado | duplicada
    estado          VARCHAR(12) NOT NULL DEFAULT 'sin_cruce'
        CHECK (estado IN ('sin_cruce', 'sugerido', 'ambiguo', 'confirmado', 'ignorado', 'duplicada')),
    regla           VARCHAR(30) NULL,               -- qué regla propuso el cruce
    motivo_ignorado VARCHAR(300) NULL,

    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INTEGER,
    updated_by INTEGER,
    eliminado  BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at TIMESTAMP,
    deleted_by INTEGER
);

CREATE INDEX IF NOT EXISTS idx_cbel_extracto
    ON control_bancario_extracto_lineas (id_extracto, eliminado);
CREATE INDEX IF NOT EXISTS idx_cbel_hash
    ON control_bancario_extracto_lineas (id_empresa, hash_linea) WHERE eliminado = FALSE;

CREATE TABLE IF NOT EXISTS control_bancario_extracto_cruces (
    id                    SERIAL PRIMARY KEY,
    id_empresa            INTEGER NOT NULL REFERENCES empresas(id),
    id_extracto           INTEGER NOT NULL REFERENCES control_bancario_extractos(id),
    id_linea              INTEGER NOT NULL REFERENCES control_bancario_extracto_lineas(id),
    origen_tipo           VARCHAR(12) NOT NULL,
    origen_id             INTEGER NOT NULL,
    monto                 NUMERIC(14,2) NOT NULL,   -- con signo, como la línea
    -- Al Aplicar: Fecha Banco que tenía el movimiento antes (para Anular) y si existía
    -- ya una clasificación manual (si no, Anular la quita).
    fecha_banco_anterior  DATE NULL,
    tenia_clasificacion   BOOLEAN NULL,
    aplicado              BOOLEAN NOT NULL DEFAULT FALSE,

    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INTEGER,
    updated_by INTEGER,
    eliminado  BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at TIMESTAMP,
    deleted_by INTEGER
);

CREATE INDEX IF NOT EXISTS idx_cbec_linea
    ON control_bancario_extracto_cruces (id_linea) WHERE eliminado = FALSE;
CREATE INDEX IF NOT EXISTS idx_cbec_origen
    ON control_bancario_extracto_cruces (id_empresa, origen_tipo, origen_id) WHERE eliminado = FALSE;

-- Fase 2: el cruce de una línea «solo en el banco» que se registró desde la ventana del cruce
-- (comisión, débito, interés) apunta al egreso/ingreso creado ahí. ALTER aparte: si la tabla ya
-- existía (fase 1 aplicada), el CREATE TABLE IF NOT EXISTS no agrega columnas.
ALTER TABLE control_bancario_extracto_cruces
    ADD COLUMN IF NOT EXISTS documento_creado BOOLEAN NOT NULL DEFAULT FALSE;
COMMENT ON COLUMN control_bancario_extracto_cruces.documento_creado IS
    'TRUE si el egreso/ingreso del cruce se registró desde la carga del estado de cuenta (fase 2).';

COMMIT;