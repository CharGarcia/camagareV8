-- =============================================================================
-- Reemplazar una cuenta contable por otra desde el Mayor (Estados Financieros)
-- -----------------------------------------------------------------------------
-- Qué hace:
--   1. asientos_reemplazos_cuenta (operativa): cada reemplazo aplicado desde el Mayor
--      auxiliar de una cuenta: cuenta origen y destino, rango y filtros del Mayor, cuántas
--      líneas y asientos cambió, motivo, y si se deshizo.
--   2. asientos_reemplazos_cuenta_lineas (operativa): qué líneas de asiento cambió cada
--      reemplazo y si su asiento ya estaba marcado como «editado a mano», para que
--      «Deshacer» devuelva exactamente esas líneas a la cuenta original.
-- Requiere: asientos_contables_cabecera y asientos_contables_detalle.
-- Toca datos: no. Solo crea tablas nuevas.
-- Idempotente: sí (IF NOT EXISTS). Se puede reejecutar.
-- Bloqueo: ninguno (solo tablas nuevas).
-- Revertir:
--   DROP TABLE IF EXISTS asientos_reemplazos_cuenta_lineas, asientos_reemplazos_cuenta;
-- =============================================================================

CREATE TABLE IF NOT EXISTS asientos_reemplazos_cuenta (
    id                  SERIAL PRIMARY KEY,
    id_empresa          INTEGER       NOT NULL,
    id_cuenta_origen    INTEGER       NOT NULL,
    id_cuenta_destino   INTEGER       NOT NULL,
    fecha_desde         DATE          NOT NULL,
    fecha_hasta         DATE          NOT NULL,
    id_centro_costo     INTEGER,
    id_proyecto         INTEGER,
    lineas              INTEGER       NOT NULL DEFAULT 0,
    asientos            INTEGER       NOT NULL DEFAULT 0,
    total_debe          NUMERIC(18,2) NOT NULL DEFAULT 0,
    total_haber         NUMERIC(18,2) NOT NULL DEFAULT 0,
    lineas_saltadas     INTEGER       NOT NULL DEFAULT 0,
    motivo              VARCHAR(300)  NOT NULL,
    estado              VARCHAR(12)   NOT NULL DEFAULT 'aplicado' CHECK (estado IN ('aplicado', 'deshecho')),
    lineas_revertidas   INTEGER,
    deshecho_at         TIMESTAMP,
    deshecho_by         INTEGER,
    created_at          TIMESTAMP     NOT NULL DEFAULT NOW(),
    updated_at          TIMESTAMP     NOT NULL DEFAULT NOW(),
    created_by          INTEGER,
    updated_by          INTEGER,
    eliminado           BOOLEAN       NOT NULL DEFAULT FALSE,
    deleted_at          TIMESTAMP,
    deleted_by          INTEGER
);
CREATE INDEX IF NOT EXISTS idx_asientos_reemplazos_cuenta_origen
    ON asientos_reemplazos_cuenta (id_empresa, id_cuenta_origen) WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS idx_asientos_reemplazos_cuenta_destino
    ON asientos_reemplazos_cuenta (id_empresa, id_cuenta_destino) WHERE eliminado = false;

CREATE TABLE IF NOT EXISTS asientos_reemplazos_cuenta_lineas (
    id                    SERIAL PRIMARY KEY,
    id_reemplazo          INTEGER   NOT NULL REFERENCES asientos_reemplazos_cuenta(id),
    id_empresa            INTEGER   NOT NULL,
    id_asiento            INTEGER   NOT NULL,
    id_asiento_detalle    INTEGER   NOT NULL,
    editado_manual_antes  BOOLEAN   NOT NULL DEFAULT FALSE,
    created_at            TIMESTAMP NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_asientos_reemplazos_cuenta_lineas_reemplazo
    ON asientos_reemplazos_cuenta_lineas (id_reemplazo);
