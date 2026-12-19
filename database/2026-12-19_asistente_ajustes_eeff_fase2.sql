-- ============================================================================
-- Asistente de ajustes con IA en Estados Financieros — fase 2 (propuestas de asiento)
-- Diseño: docs/diseno/asistente-ajustes-eeff.md (§4, §5, §7 y §10)
-- Requiere antes: database/2026-12-19_asistente_ajustes_eeff_fase1.sql
-- Idempotente: se puede ejecutar varias veces (pgAdmin → Query Tool → F5).
-- Datos: solo crea una tabla nueva. No toca tablas existentes.
-- Revertir: DROP TABLE eeff_ajustes_propuestas;
-- ============================================================================

-- Asiento propuesto por la IA. Nunca se contabiliza solo: «Crear en borrador» (una persona)
-- lo registra como borrador en Asientos Contables, y ahí otra revisión lo contabiliza.
CREATE TABLE IF NOT EXISTS eeff_ajustes_propuestas (
    id                  SERIAL PRIMARY KEY,
    id_empresa          INTEGER NOT NULL REFERENCES empresas(id),
    id_usuario          INTEGER NOT NULL REFERENCES usuarios(id),          -- a quien la IA se la propuso
    id_conversacion     INTEGER NOT NULL REFERENCES eeff_ajustes_conversaciones(id),
    id_mensaje          INTEGER REFERENCES eeff_ajustes_mensajes(id),      -- respuesta de la IA que la trae
    id_accion           BIGINT REFERENCES asistente_acciones(id),          -- turno (costo y créditos)
    fecha               DATE NOT NULL,
    glosa               VARCHAR(300) NOT NULL,
    lineas              JSONB NOT NULL,         -- [{id_cuenta, codigo, nombre, debe, haber, glosa, riesgo, motivo}]
    justificacion       TEXT NOT NULL,
    soporte             VARCHAR(500),           -- documento de respaldo que indicó la IA o el usuario
    cifra_objetivo      VARCHAR(200),
    total               NUMERIC(18,2) NOT NULL,
    riesgo              VARCHAR(10) NOT NULL CHECK (riesgo IN ('verde', 'amarillo', 'rojo')),
    validacion          JSONB NOT NULL,         -- [{nivel, texto}] lo que revisó el validador PHP
    simulacion          JSONB,                  -- antes / después de cada estado
    estado              VARCHAR(12) NOT NULL DEFAULT 'pendiente'
                        CHECK (estado IN ('pendiente', 'creada', 'descartada')),
    id_asiento_contable INTEGER REFERENCES asientos_contables_cabecera(id),
    soporte_confirmado  VARCHAR(500),           -- lo que escribió quien la creó (obligatorio si es amarilla)
    acepta_efecto       BOOLEAN NOT NULL DEFAULT false,  -- casilla «Entiendo el efecto tributario»
    creada_por          INTEGER REFERENCES usuarios(id),
    creada_at           TIMESTAMP,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by          INTEGER,
    updated_by          INTEGER,
    eliminado           BOOLEAN NOT NULL DEFAULT false,
    deleted_at          TIMESTAMP,
    deleted_by          INTEGER
);
CREATE INDEX IF NOT EXISTS ix_eeff_ajustes_propuestas_conv
    ON eeff_ajustes_propuestas (id_conversacion, id) WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS ix_eeff_ajustes_propuestas_asiento
    ON eeff_ajustes_propuestas (id_asiento_contable) WHERE id_asiento_contable IS NOT NULL;
