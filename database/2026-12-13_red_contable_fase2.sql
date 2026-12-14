-- ============================================================================
--  Red Contable CaMaGaRe — fase 2 (2026-12-13)
-- ----------------------------------------------------------------------------
--  Dos trabajos nuevos para contadores y auditores de la Red:
--    revision_contable  la empresa pide revisar su contabilidad de un periodo; el
--                       miembro solo lee y entrega observaciones (informe).
--    cuentas_asientos   el miembro propone con qué cuenta de la empresa contabilizar
--                       los documentos que no generaron asiento (o sugiere el nombre
--                       de una cuenta nueva); al aprobarse se guarda la regla.
--  Ingresos y Egresos dejan de ofrecerse (decisión del 13-12-2026); sus tablas y
--  valores se conservan.
--  Diseño: docs/diseno/red-contadores-fase2.md
--
--  Requiere: database/2026-12-05_red_contadores.sql (fase 1) ya aplicado.
--
--  Cambios:
--    red_tareas            + periodo_desde, periodo_hasta, valor_acordado, conclusion,
--                            informe_publicado_at, informe_publicado_by,
--                            diagnostico (JSONB), diagnostico_at, diagnostico_by
--                            (foto de los documentos sin asiento del periodo, paso 4);
--                            hallazgos (JSONB), hallazgos_at, hallazgos_by (foto de Auditoría
--                            Contable del periodo, paso 6);
--                            aprobada_at (cuándo se terminó: base del conteo para pago, paso 7;
--                            se llena con updated_at en las ya terminadas);
--                            CHECK de tipo con los dos trabajos nuevos.
--    red_observaciones     OPERATIVA, nueva. Observaciones de una revisión contable.
--    red_propuestas_cuenta OPERATIVA, nueva. Propuestas de cuenta para asientos.
--
--  Ejecutar en pgAdmin ANTES de desplegar el código. Idempotente: se puede volver a
--  correr completo. Toca datos: solo llena aprobada_at de las tareas ya terminadas. Reversible: sí (DROP de las dos tablas nuevas y
--  de las columnas nuevas de red_tareas; volver el CHECK de tipo al de la fase 1).
-- ============================================================================

-- ── red_tareas: periodo, valor acordado e informe ────────────────────────────
ALTER TABLE red_tareas ADD COLUMN IF NOT EXISTS periodo_desde        DATE          NULL;
ALTER TABLE red_tareas ADD COLUMN IF NOT EXISTS periodo_hasta        DATE          NULL;
ALTER TABLE red_tareas ADD COLUMN IF NOT EXISTS valor_acordado       NUMERIC(12,2) NULL;   -- lo anota el supervisor (pago por tarea)
ALTER TABLE red_tareas ADD COLUMN IF NOT EXISTS conclusion           TEXT          NULL;   -- revisión contable: conclusión del miembro
ALTER TABLE red_tareas ADD COLUMN IF NOT EXISTS informe_publicado_at TIMESTAMP     NULL;
ALTER TABLE red_tareas ADD COLUMN IF NOT EXISTS informe_publicado_by INT           NULL;
-- Foto del diagnóstico de los documentos sin asiento del periodo (ensayo que no graba nada, ver
-- DiagnosticoAsientosService). La toma el supervisor; la Red la consulta en «Sin asiento».
ALTER TABLE red_tareas ADD COLUMN IF NOT EXISTS diagnostico          JSONB         NULL;
ALTER TABLE red_tareas ADD COLUMN IF NOT EXISTS diagnostico_at       TIMESTAMP     NULL;
ALTER TABLE red_tareas ADD COLUMN IF NOT EXISTS diagnostico_by       INT           NULL;
-- Foto de los hallazgos de Auditoría Contable del periodo (solo detección, no guarda incidencias).
-- La toma el supervisor (y al asignar una Revisión contable); la Red la consulta en «Hallazgos».
ALTER TABLE red_tareas ADD COLUMN IF NOT EXISTS hallazgos            JSONB         NULL;
ALTER TABLE red_tareas ADD COLUMN IF NOT EXISTS hallazgos_at         TIMESTAMP     NULL;
ALTER TABLE red_tareas ADD COLUMN IF NOT EXISTS hallazgos_by         INT           NULL;
-- Cuándo quedó terminada (aprobada). Base del conteo para pago por periodo (paso 7).
ALTER TABLE red_tareas ADD COLUMN IF NOT EXISTS aprobada_at          TIMESTAMP     NULL;
UPDATE red_tareas SET aprobada_at = COALESCE(updated_at, created_at)
 WHERE estado = 'aprobada' AND aprobada_at IS NULL;
CREATE INDEX IF NOT EXISTS ix_red_tareas_aprobada_at
    ON red_tareas (aprobada_at) WHERE eliminado = false AND estado = 'aprobada';

COMMENT ON COLUMN red_tareas.periodo_desde  IS 'Trabajos de lectura (revisión contable, cuentas para asientos): primer día del periodo.';
COMMENT ON COLUMN red_tareas.periodo_hasta  IS 'Trabajos de lectura: último día del periodo. El miembro no ve nada fuera de él.';
COMMENT ON COLUMN red_tareas.valor_acordado IS 'Valor que CMG pagará al miembro por la tarea (lo anota el supervisor). NULL = por definir.';

ALTER TABLE red_tareas DROP CONSTRAINT IF EXISTS ck_red_tareas_tipo;
ALTER TABLE red_tareas ADD CONSTRAINT ck_red_tareas_tipo
    CHECK (tipo IN ('ingresos', 'egresos', 'revision_contable', 'cuentas_asientos')) NOT VALID;

ALTER TABLE red_tareas DROP CONSTRAINT IF EXISTS ck_red_tareas_periodo;
ALTER TABLE red_tareas ADD CONSTRAINT ck_red_tareas_periodo
    CHECK (periodo_desde IS NULL OR periodo_hasta IS NULL OR periodo_desde <= periodo_hasta) NOT VALID;

ALTER TABLE red_tareas DROP CONSTRAINT IF EXISTS ck_red_tareas_valor;
ALTER TABLE red_tareas ADD CONSTRAINT ck_red_tareas_valor
    CHECK (valor_acordado IS NULL OR valor_acordado >= 0) NOT VALID;

-- ── red_observaciones (OPERATIVA) ────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS red_observaciones (
    id                  SERIAL PRIMARY KEY,
    id_tarea            INT          NOT NULL REFERENCES red_tareas (id),
    id_empresa          INT          NOT NULL REFERENCES empresas (id),
    tipo                VARCHAR(10)  NOT NULL,                  -- error | riesgo | mejora
    importancia         VARCHAR(5)   NOT NULL,                  -- alta | media | baja
    ref_tipo            VARCHAR(20)  NOT NULL DEFAULT 'general',-- cuenta | asiento | documento | hallazgo | general
    ref_id              BIGINT       NULL,                      -- id de la cuenta, asiento, documento o hallazgo
    ref_origen          VARCHAR(50)  NULL,                      -- módulo del documento (factura_venta, compra…)
    ref_etiqueta        VARCHAR(200) NULL,                      -- texto legible guardado al observar
    hallazgo            TEXT         NOT NULL,
    recomendacion       TEXT         NULL,
    estado              VARCHAR(12)  NOT NULL DEFAULT 'pendiente', -- pendiente | aprobada | devuelta | descartada
    observacion_revisor TEXT         NULL,
    decidido_por        INT          NULL,
    decidido_at         TIMESTAMP    NULL,
    created_at          TIMESTAMP    NOT NULL DEFAULT now(),
    updated_at          TIMESTAMP    NULL,
    created_by          INT          NULL,
    updated_by          INT          NULL,
    eliminado           BOOLEAN      NOT NULL DEFAULT false,
    deleted_at          TIMESTAMP    NULL,
    deleted_by          INT          NULL,
    CONSTRAINT ck_red_observaciones_tipo        CHECK (tipo IN ('error', 'riesgo', 'mejora')),
    CONSTRAINT ck_red_observaciones_importancia CHECK (importancia IN ('alta', 'media', 'baja')),
    CONSTRAINT ck_red_observaciones_ref         CHECK (ref_tipo IN ('cuenta', 'asiento', 'documento', 'hallazgo', 'general')),
    CONSTRAINT ck_red_observaciones_estado      CHECK (estado IN ('pendiente', 'aprobada', 'devuelta', 'descartada'))
);
COMMENT ON TABLE red_observaciones IS
    'Observaciones de una revisión contable hecha por la Red (se revisan una por una; las aprobadas forman el informe).';

CREATE INDEX IF NOT EXISTS ix_red_observaciones_tarea
    ON red_observaciones (id_tarea) WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS ix_red_observaciones_autor
    ON red_observaciones (created_by, estado) WHERE eliminado = false;

-- ── red_propuestas_cuenta (OPERATIVA) ────────────────────────────────────────
CREATE TABLE IF NOT EXISTS red_propuestas_cuenta (
    id                  SERIAL PRIMARY KEY,
    id_tarea            INT          NOT NULL REFERENCES red_tareas (id),
    id_empresa          INT          NOT NULL REFERENCES empresas (id),
    -- El hueco que resuelve (mismo vocabulario que asientos_programados)
    tipo_asiento        VARCHAR(50)  NOT NULL,                  -- ventas_factura, adquisiciones_compras…
    id_asiento_tipo     INT          NULL,                      -- concepto (asientos_tipo.id); NULL en IVA por tarifa
    concepto            VARCHAR(150) NOT NULL,                  -- etiqueta legible del concepto
    codigo_tarifa_iva   VARCHAR(5)   NULL,
    tipo_referencia     VARCHAR(30)  NOT NULL,                  -- general | producto | categoria | marca | cliente | proveedor | item_compra | tipo_produccion | …
    id_referencia       INT          NULL,
    referencia_texto    VARCHAR(300) NULL,
    referencia_etiqueta VARCHAR(300) NULL,                      -- texto legible del nivel (nombre del producto…)
    documentos          JSONB        NOT NULL DEFAULT '[]'::jsonb, -- [{origen,id}] pendientes al proponer
    -- Lo que se propone: una cuenta existente o una nueva
    id_cuenta           INT          NULL,
    cuenta_nueva_nombre VARCHAR(200) NULL,
    cuenta_nueva_codigo VARCHAR(50)  NULL,
    cuenta_nueva_madre  INT          NULL,
    justificacion       TEXT         NOT NULL,
    -- Decisión
    estado              VARCHAR(12)  NOT NULL DEFAULT 'pendiente', -- pendiente | aprobada | devuelta | rechazada | resuelta
    aprobado_como       VARCHAR(12)  NULL,                      -- red | empresa | supervisor
    observacion_revisor TEXT         NULL,
    decidido_por        INT          NULL,
    decidido_at         TIMESTAMP    NULL,
    id_cuenta_creada    INT          NULL,
    id_regla            INT          NULL,                      -- asientos_programados.id guardado
    resultado           JSONB        NULL,                      -- {generados, omitidos, pendientes, errores[]}
    created_at          TIMESTAMP    NOT NULL DEFAULT now(),
    updated_at          TIMESTAMP    NULL,
    created_by          INT          NULL,
    updated_by          INT          NULL,
    eliminado           BOOLEAN      NOT NULL DEFAULT false,
    deleted_at          TIMESTAMP    NULL,
    deleted_by          INT          NULL,
    CONSTRAINT ck_red_propuestas_estado  CHECK (estado IN ('pendiente', 'aprobada', 'devuelta', 'rechazada', 'resuelta')),
    CONSTRAINT ck_red_propuestas_como    CHECK (aprobado_como IS NULL OR aprobado_como IN ('red', 'empresa', 'supervisor')),
    -- O una cuenta existente o el nombre de una nueva, nunca las dos ni ninguna.
    CONSTRAINT ck_red_propuestas_cuenta  CHECK ((id_cuenta IS NOT NULL) <> (NULLIF(TRIM(cuenta_nueva_nombre), '') IS NOT NULL))
);
COMMENT ON TABLE red_propuestas_cuenta IS
    'Propuestas de la Red de con qué cuenta contabilizar documentos sin asiento. Al aprobarse se guarda la regla en asientos_programados.';

CREATE INDEX IF NOT EXISTS ix_red_propuestas_tarea
    ON red_propuestas_cuenta (id_tarea) WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS ix_red_propuestas_empresa_estado
    ON red_propuestas_cuenta (id_empresa, estado) WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS ix_red_propuestas_autor
    ON red_propuestas_cuenta (created_by, estado) WHERE eliminado = false;

-- ── Verificación (debe devolver 13 columnas nuevas y 2 tablas) ────────────────
-- SELECT column_name FROM information_schema.columns
--  WHERE table_name = 'red_tareas'
--    AND column_name IN ('periodo_desde','periodo_hasta','valor_acordado','conclusion','informe_publicado_at','informe_publicado_by',
--                      'diagnostico','diagnostico_at','diagnostico_by','hallazgos','hallazgos_at','hallazgos_by','aprobada_at');
-- SELECT table_name FROM information_schema.tables
--  WHERE table_name IN ('red_observaciones','red_propuestas_cuenta');
