-- =====================================================================================
-- Reglas por palabra clave (Configuración Contable → Adquisiciones de Compras)
-- Diseño: docs/diseno/reglas-palabra-clave.md · Manual: docs/manual/modulos/configuracion-contable.md
--
-- Qué hace: crea la tabla operativa reglas_palabra_clave (por empresa). Las cuentas de cada
--           regla se guardan en asientos_programados con tipo_referencia = 'palabra_clave'
--           (no cambia esa tabla).
-- Toca datos: NO (solo crea la tabla y sus índices).
-- Reversible: sí. DROP TABLE IF EXISTS reglas_palabra_clave;  (y, si ya se usaron,
--           UPDATE asientos_programados SET eliminado = true WHERE tipo_referencia = 'palabra_clave';)
-- Idempotente: se puede ejecutar varias veces. Pegar en el Query Tool de pgAdmin y F5.
-- Orden: ejecutar ANTES de desplegar el código (sin la tabla, el sistema simplemente no
--        aplica reglas por palabra clave).
-- =====================================================================================

CREATE TABLE IF NOT EXISTS reglas_palabra_clave (
    id              SERIAL PRIMARY KEY,
    id_empresa      INTEGER      NOT NULL,
    tipo_asiento    VARCHAR(40)  NOT NULL DEFAULT 'adquisiciones_compras',
    nombre          VARCHAR(120) NOT NULL,
    palabras        JSONB        NOT NULL DEFAULT '[]'::jsonb,
    excluir         JSONB        NOT NULL DEFAULT '[]'::jsonb,
    patron          TEXT         NOT NULL,
    patron_excluir  TEXT,
    id_proveedor    INTEGER,
    prioridad       SMALLINT     NOT NULL DEFAULT 100,
    estado          VARCHAR(10)  NOT NULL DEFAULT 'activo',
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP,
    created_by      INTEGER,
    updated_by      INTEGER,
    eliminado       BOOLEAN      NOT NULL DEFAULT false,
    deleted_at      TIMESTAMP,
    deleted_by      INTEGER
);

COMMENT ON TABLE reglas_palabra_clave IS 'Reglas de Configuración Contable: si la descripción de una línea de compra contiene alguna palabra (y ninguna de excluir), usa las cuentas de la regla (asientos_programados.tipo_referencia = ''palabra_clave'').';
COMMENT ON COLUMN reglas_palabra_clave.patron IS 'Expresión regular normalizada (minúsculas, sin tildes) que arma ReglaPalabraClaveService; nunca la escribe el usuario.';
COMMENT ON COLUMN reglas_palabra_clave.id_proveedor IS 'Solo para ese proveedor; gana a las cuentas propias del proveedor en las líneas que coinciden.';

CREATE INDEX IF NOT EXISTS idx_reglas_palabra_clave_empresa
    ON reglas_palabra_clave (id_empresa, tipo_asiento)
    WHERE eliminado = false AND estado = 'activo';

CREATE UNIQUE INDEX IF NOT EXISTS uq_reglas_palabra_clave_nombre
    ON reglas_palabra_clave (id_empresa, tipo_asiento, lower(nombre))
    WHERE eliminado = false;

-- Comprobación (debe salir 1 fila con la tabla y 2 índices):
-- SELECT to_regclass('public.reglas_palabra_clave') AS tabla,
--        (SELECT count(*) FROM pg_indexes WHERE tablename = 'reglas_palabra_clave' AND indexname LIKE '%palabra_clave%') AS indices;
