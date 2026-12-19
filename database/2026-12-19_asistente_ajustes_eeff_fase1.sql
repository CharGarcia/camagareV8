-- ============================================================================
-- Asistente de ajustes con IA en Estados Financieros — fase 1 (diagnóstico, solo lectura)
-- Diseño: docs/diseno/asistente-ajustes-eeff.md (§10 Datos)
-- Requiere antes: database/2026-12-16_asistente_whatsapp_fase1.sql (créditos y acciones)
-- Idempotente: se puede ejecutar varias veces (pgAdmin → Query Tool → F5).
-- Datos: solo crea tablas nuevas. No toca tablas existentes.
-- Revertir: DROP TABLE eeff_ajustes_mensajes, eeff_ajustes_conversaciones;
-- ============================================================================

-- Una conversación por panel abierto: qué reporte, rango y establecimiento se estaba viendo.
CREATE TABLE IF NOT EXISTS eeff_ajustes_conversaciones (
    id                 SERIAL PRIMARY KEY,
    id_empresa         INTEGER NOT NULL REFERENCES empresas(id),
    id_usuario         INTEGER NOT NULL REFERENCES usuarios(id),
    id_establecimiento INTEGER REFERENCES empresas(id),   -- empresa del reporte (mismo RUC); null = la activa
    tipo_reporte       VARCHAR(30) NOT NULL,              -- situacion | resultados | ...
    fecha_inicio       DATE NOT NULL,
    fecha_fin          DATE NOT NULL,
    titulo             VARCHAR(200),                      -- primer mensaje, recortado
    created_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by         INTEGER,
    updated_by         INTEGER,
    eliminado          BOOLEAN NOT NULL DEFAULT false,
    deleted_at         TIMESTAMP,
    deleted_by         INTEGER
);
CREATE INDEX IF NOT EXISTS ix_eeff_ajustes_conv_usuario
    ON eeff_ajustes_conversaciones (id_empresa, id_usuario, updated_at DESC) WHERE eliminado = false;

-- Mensajes de cada conversación. id_accion enlaza el consumo y el costo (asistente_acciones).
CREATE TABLE IF NOT EXISTS eeff_ajustes_mensajes (
    id                SERIAL PRIMARY KEY,
    id_empresa        INTEGER NOT NULL REFERENCES empresas(id),
    id_conversacion   INTEGER NOT NULL REFERENCES eeff_ajustes_conversaciones(id),
    rol               VARCHAR(10) NOT NULL CHECK (rol IN ('user', 'assistant')),
    texto             TEXT NOT NULL,
    herramientas      TEXT,                               -- nombres separados por coma
    id_accion         BIGINT REFERENCES asistente_acciones(id),
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by        INTEGER,
    updated_by        INTEGER,
    eliminado         BOOLEAN NOT NULL DEFAULT false,
    deleted_at        TIMESTAMP,
    deleted_by        INTEGER
);
CREATE INDEX IF NOT EXISTS ix_eeff_ajustes_mensajes_conv
    ON eeff_ajustes_mensajes (id_conversacion, id) WHERE eliminado = false;
