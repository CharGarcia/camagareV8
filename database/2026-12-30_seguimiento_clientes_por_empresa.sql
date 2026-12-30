-- ============================================================================
-- Seguimiento a clientes: el mismo módulo para todas las empresas
-- ----------------------------------------------------------------------------
-- Qué hace: separa seguimientos, configuración, preguntas y exclusiones por la
--   empresa que HACE el seguimiento (id_empresa_gestora). Lo ya registrado queda
--   a nombre de la empresa que vende el sistema. Crea además la tabla de clientes
--   excluidos (incluye lo de 2026-12-30_seguimiento_clientes_excluidos.sql: si ya
--   lo ejecutó no pasa nada).
-- Requiere: 2026-12-29_seguimiento_clientes.sql (ya aplicado).
-- Toca datos existentes: solo llena la columna nueva. Idempotente: sí.
-- Orden: ejecutar ANTES de desplegar el código, y desplegar enseguida: hasta el
--   despliegue no se podrán crear seguimientos nuevos (lo demás sigue funcionando).
-- pgAdmin: Query Tool → pegar todo el archivo → ejecutar (F5).
-- ============================================================================
BEGIN;

-- 1. Clientes excluidos (el cliente completo)
CREATE TABLE IF NOT EXISTS seguimiento_clientes_excluidos (
    id           SERIAL PRIMARY KEY,
    id_empresa   INT NOT NULL,
    ruc          VARCHAR(20) NOT NULL,
    motivo       VARCHAR(300) NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at   TIMESTAMP NULL,
    created_by   INT NULL,
    updated_by   INT NULL,
    eliminado    BOOLEAN NOT NULL DEFAULT false,
    deleted_at   TIMESTAMP NULL,
    deleted_by   INT NULL
);

-- 2. Empresa que hace el seguimiento
ALTER TABLE seguimiento_config             ADD COLUMN IF NOT EXISTS id_empresa_gestora INT NULL;
ALTER TABLE seguimiento_preguntas          ADD COLUMN IF NOT EXISTS id_empresa_gestora INT NULL;
ALTER TABLE seguimiento_no_contactar       ADD COLUMN IF NOT EXISTS id_empresa_gestora INT NULL;
ALTER TABLE seguimiento_clientes_excluidos ADD COLUMN IF NOT EXISTS id_empresa_gestora INT NULL;
ALTER TABLE seguimientos                   ADD COLUMN IF NOT EXISTS id_empresa_gestora INT NULL;

DO $$
DECLARE v_gestora INT;
BEGIN
    IF EXISTS (SELECT 1 FROM seguimiento_config WHERE id_empresa_gestora IS NULL)
       OR EXISTS (SELECT 1 FROM seguimientos WHERE id_empresa_gestora IS NULL) THEN
        -- La que vende el sistema: a la que más empresas le pagan la suscripción.
        SELECT cv.id INTO v_gestora
          FROM empresas cv
         WHERE cv.eliminado = false
           AND EXISTS (SELECT 1 FROM empresas x WHERE x.id_empresa_suscripciones = cv.id AND x.eliminado = false)
         ORDER BY (SELECT COUNT(*) FROM empresas x WHERE x.id_empresa_suscripciones = cv.id AND x.eliminado = false) DESC, cv.id
         LIMIT 1;
        IF v_gestora IS NULL THEN
            RAISE EXCEPTION 'Ninguna empresa figura como vendedora del sistema (empresas.id_empresa_suscripciones).';
        END IF;
        UPDATE seguimiento_config             SET id_empresa_gestora = v_gestora WHERE id_empresa_gestora IS NULL;
        UPDATE seguimiento_preguntas          SET id_empresa_gestora = v_gestora WHERE id_empresa_gestora IS NULL;
        UPDATE seguimiento_no_contactar       SET id_empresa_gestora = v_gestora WHERE id_empresa_gestora IS NULL;
        UPDATE seguimiento_clientes_excluidos SET id_empresa_gestora = v_gestora WHERE id_empresa_gestora IS NULL;
        UPDATE seguimientos                   SET id_empresa_gestora = v_gestora WHERE id_empresa_gestora IS NULL;
    END IF;
END $$;

ALTER TABLE seguimiento_config             ALTER COLUMN id_empresa_gestora SET NOT NULL;
ALTER TABLE seguimiento_preguntas          ALTER COLUMN id_empresa_gestora SET NOT NULL;
ALTER TABLE seguimiento_no_contactar       ALTER COLUMN id_empresa_gestora SET NOT NULL;
ALTER TABLE seguimiento_clientes_excluidos ALTER COLUMN id_empresa_gestora SET NOT NULL;
ALTER TABLE seguimientos                   ALTER COLUMN id_empresa_gestora SET NOT NULL;

COMMENT ON COLUMN seguimientos.id_empresa_gestora IS 'Empresa que hace el seguimiento. Todo listado filtra por ella.';

-- 3. Configuración: una fila por empresa (antes era una sola, id = 1)
ALTER TABLE seguimiento_config DROP CONSTRAINT IF EXISTS seguimiento_config_id_check;
ALTER TABLE seguimiento_config ALTER COLUMN id TYPE INT;
CREATE SEQUENCE IF NOT EXISTS seguimiento_config_id_seq OWNED BY seguimiento_config.id;
SELECT setval('seguimiento_config_id_seq', (SELECT COALESCE(MAX(id), 1) FROM seguimiento_config));
ALTER TABLE seguimiento_config ALTER COLUMN id SET DEFAULT nextval('seguimiento_config_id_seq');
CREATE UNIQUE INDEX IF NOT EXISTS ux_seguimiento_config_gestora ON seguimiento_config (id_empresa_gestora);
ALTER TABLE seguimiento_config ADD COLUMN IF NOT EXISTS contacto_tipo VARCHAR(10) NOT NULL DEFAULT 'usuarios'
    CHECK (contacto_tipo IN ('usuarios', 'cliente'));
COMMENT ON COLUMN seguimiento_config.contacto_tipo IS
    'A quién llama la empresa que vende el sistema: usuarios del cliente o datos de su empresa. Las demás llaman siempre al cliente.';

-- 4. Seguimientos: el cliente puede venir del módulo Clientes y no tener usuario
ALTER TABLE seguimientos ADD COLUMN IF NOT EXISTS id_cliente INT NULL;
ALTER TABLE seguimientos ALTER COLUMN id_usuario_contacto DROP NOT NULL;
ALTER TABLE seguimiento_referidos ALTER COLUMN id_usuario_refiere DROP NOT NULL;
COMMENT ON COLUMN seguimientos.id_cliente IS 'clientes.id cuando la empresa sigue a sus propios clientes; NULL si el cliente es una empresa del sistema.';
COMMENT ON COLUMN seguimientos.ruc IS 'Clave del cliente: RUC de la empresa atendida o «C» + id_cliente (no cambia si se corrige su identificación).';

DROP INDEX IF EXISTS ux_seguimientos_abierto;
DROP INDEX IF EXISTS ux_seguimiento_no_contactar;
DROP INDEX IF EXISTS ux_seguimiento_clientes_excluidos;
CREATE UNIQUE INDEX IF NOT EXISTS ux_seguimientos_abierto_gestora
    ON seguimientos (id_empresa_gestora, ruc) WHERE eliminado = false AND estado IN ('pendiente', 'enviado');
CREATE UNIQUE INDEX IF NOT EXISTS ux_seguimiento_no_contactar_gestora
    ON seguimiento_no_contactar (id_empresa_gestora, id_usuario) WHERE eliminado = false;
CREATE UNIQUE INDEX IF NOT EXISTS ux_seguimiento_excluidos_gestora
    ON seguimiento_clientes_excluidos (id_empresa_gestora, ruc) WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS ix_seguimientos_gestora
    ON seguimientos (id_empresa_gestora, estado, fecha_programada) WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS ix_seguimientos_gestora_ruc ON seguimientos (id_empresa_gestora, ruc, created_at);
CREATE INDEX IF NOT EXISTS ix_seguimiento_preguntas_gestora ON seguimiento_preguntas (id_empresa_gestora) WHERE eliminado = false;

-- 5. Motivos de los problemas con productos o servicios
ALTER TABLE seguimiento_pendientes DROP CONSTRAINT IF EXISTS seguimiento_pendientes_motivo_check;
ALTER TABLE seguimiento_pendientes ADD CONSTRAINT seguimiento_pendientes_motivo_check
    CHECK (motivo IN ('error', 'capacitacion', 'lentitud', 'otro', 'atencion', 'entrega', 'calidad', 'precio'));

COMMIT;

-- Comprobación: debe mostrar UNA fila con el nombre de la empresa que vende el sistema
SELECT c.id, e.nombre AS empresa_que_vende_el_sistema,
       (SELECT COUNT(*) FROM seguimientos s WHERE s.id_empresa_gestora = c.id_empresa_gestora) AS seguimientos
  FROM seguimiento_config c JOIN empresas e ON e.id = c.id_empresa_gestora
 ORDER BY c.id;
