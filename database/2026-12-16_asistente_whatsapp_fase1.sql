-- ============================================================================
-- Asistente por WhatsApp — fase 1 (consultas, créditos, número central)
-- Diseño: docs/diseno/asistente-whatsapp.md (§10 Datos)
-- Requiere antes: database/2026-12-16_whatsapp_webhook_seguridad.sql
-- Idempotente: se puede ejecutar varias veces (pgAdmin → Query Tool → F5).
-- Datos: solo crea tablas nuevas; inserta la fila única de asistente_config_global y los
--        planes Básico (30) y Plus (150) si no hay ninguno. No toca tablas existentes.
-- Revertir: DROP de las 10 tablas asistente_* (no hay otras dependencias).
-- ============================================================================

-- ── GLOBALES (sin id_empresa) ───────────────────────────────────────────────

-- Configuración de CaMaGaRe para el modo compartido: número central + IA. Una sola fila (id = 1).
CREATE TABLE IF NOT EXISTS asistente_config_global (
    id                    INTEGER PRIMARY KEY DEFAULT 1 CHECK (id = 1),
    phone_number_id       VARCHAR(100),
    waba_id               VARCHAR(100),
    numero_visible        VARCHAR(30),              -- número en formato 593…, para wa.me y pantallas
    access_token          TEXT,                     -- cifrado (enc1:)
    app_secret            TEXT,                     -- cifrado (enc1:), firma del webhook
    webhook_verify_token  VARCHAR(100),             -- token de verificación del webhook en Meta
    ia_proveedor          VARCHAR(30) NOT NULL DEFAULT 'anthropic',
    ia_api_key            TEXT,                     -- cifrada (enc1:)
    ia_modelo             VARCHAR(60) NOT NULL DEFAULT 'claude-haiku-5-5',
    tope_usd_mes          NUMERIC(12,2),            -- sin valor, el modo compartido no arranca
    pausado               BOOLEAN NOT NULL DEFAULT false,
    created_at            TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by            INTEGER,
    updated_by            INTEGER
);
INSERT INTO asistente_config_global (id) VALUES (1) ON CONFLICT (id) DO NOTHING;

CREATE TABLE IF NOT EXISTS asistente_planes (
    id            SERIAL PRIMARY KEY,
    nombre        VARCHAR(60) NOT NULL,
    creditos_mes  INTEGER NOT NULL CHECK (creditos_mes >= 0),
    activo        BOOLEAN NOT NULL DEFAULT true,
    orden         INTEGER NOT NULL DEFAULT 0,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by    INTEGER,
    updated_by    INTEGER,
    eliminado     BOOLEAN NOT NULL DEFAULT false,
    deleted_at    TIMESTAMP,
    deleted_by    INTEGER
);
INSERT INTO asistente_planes (nombre, creditos_mes, orden)
SELECT v.nombre, v.creditos, v.orden
  FROM (VALUES ('Básico', 30, 1), ('Plus', 150, 2)) AS v(nombre, creditos, orden)
 WHERE NOT EXISTS (SELECT 1 FROM asistente_planes);

-- Celular verificado de cada usuario (es del usuario, sirve para todas sus empresas).
CREATE TABLE IF NOT EXISTS asistente_numeros_usuario (
    id               SERIAL PRIMARY KEY,
    id_usuario       INTEGER NOT NULL REFERENCES usuarios(id),
    telefono         VARCHAR(20),                 -- solo dígitos, con código de país (593…); NULL hasta verificar
    verificado_at    TIMESTAMP,
    codigo_hash      VARCHAR(64),                 -- sha256 del código de vinculación pendiente
    codigo_vence_at  TIMESTAMP,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by       INTEGER,
    updated_by       INTEGER,
    eliminado        BOOLEAN NOT NULL DEFAULT false,
    deleted_at       TIMESTAMP,
    deleted_by       INTEGER
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_asistente_numeros_usuario
    ON asistente_numeros_usuario (id_usuario) WHERE eliminado = false;
CREATE UNIQUE INDEX IF NOT EXISTS ux_asistente_numeros_telefono
    ON asistente_numeros_usuario (telefono) WHERE eliminado = false AND telefono IS NOT NULL;
CREATE INDEX IF NOT EXISTS ix_asistente_numeros_codigo
    ON asistente_numeros_usuario (codigo_hash) WHERE eliminado = false AND codigo_hash IS NOT NULL;

-- Intentos fallidos de vinculación por teléfono (freno a adivinar códigos).
CREATE TABLE IF NOT EXISTS asistente_vinculacion_intentos (
    id          BIGSERIAL PRIMARY KEY,
    telefono    VARCHAR(20) NOT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS ix_asistente_vinc_intentos ON asistente_vinculacion_intentos (telefono, created_at);

-- ── POR EMPRESA ─────────────────────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS asistente_config_empresa (
    id                       SERIAL PRIMARY KEY,
    id_empresa               INTEGER NOT NULL REFERENCES empresas(id),
    modo                     VARCHAR(12) NOT NULL DEFAULT 'apagado'
                             CHECK (modo IN ('apagado', 'compartido', 'propio')),
    id_plan                  INTEGER REFERENCES asistente_planes(id),
    limite_creditos_propio   INTEGER CHECK (limite_creditos_propio IS NULL OR limite_creditos_propio >= 0),
    monto_maximo_documento   NUMERIC(14,2),        -- fase 3 (emisión)
    hora_desde               TIME,
    hora_hasta               TIME,
    privacidad_aceptada_at   TIMESTAMP,
    privacidad_aceptada_by   INTEGER,
    created_at               TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at               TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by               INTEGER,
    updated_by               INTEGER,
    eliminado                BOOLEAN NOT NULL DEFAULT false,
    deleted_at               TIMESTAMP,
    deleted_by               INTEGER
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_asistente_config_empresa
    ON asistente_config_empresa (id_empresa) WHERE eliminado = false;

-- Usuarios que la empresa habilita para usar el asistente.
CREATE TABLE IF NOT EXISTS asistente_usuarios_empresa (
    id          SERIAL PRIMARY KEY,
    id_empresa  INTEGER NOT NULL REFERENCES empresas(id),
    id_usuario  INTEGER NOT NULL REFERENCES usuarios(id),
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by  INTEGER,
    updated_by  INTEGER,
    eliminado   BOOLEAN NOT NULL DEFAULT false,
    deleted_at  TIMESTAMP,
    deleted_by  INTEGER
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_asistente_usuarios_empresa
    ON asistente_usuarios_empresa (id_empresa, id_usuario) WHERE eliminado = false;

-- Conversación = un teléfono en un canal (número central, o el número propio de una empresa).
-- id_empresa: la empresa con la que se está trabajando; en el número central puede ser NULL
-- hasta que el usuario la elige (por eso no es NOT NULL, excepción consciente a §4/§5).
CREATE TABLE IF NOT EXISTS asistente_conversaciones (
    id                  SERIAL PRIMARY KEY,
    canal               VARCHAR(40) NOT NULL,      -- 'central' o 'empresa:{id}'
    telefono            VARCHAR(20) NOT NULL,
    id_usuario          INTEGER REFERENCES usuarios(id),
    id_empresa          INTEGER REFERENCES empresas(id),
    pendiente_at        TIMESTAMP,                 -- cola: cuándo responder (agrupa mensajes seguidos)
    intentos            INTEGER NOT NULL DEFAULT 0,
    ultimo_entrante_at  TIMESTAMP,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    eliminado           BOOLEAN NOT NULL DEFAULT false
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_asistente_conversaciones
    ON asistente_conversaciones (canal, telefono) WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS ix_asistente_conversaciones_cola
    ON asistente_conversaciones (pendiente_at) WHERE pendiente_at IS NOT NULL AND eliminado = false;

CREATE TABLE IF NOT EXISTS asistente_mensajes (
    id                BIGSERIAL PRIMARY KEY,
    id_conversacion   INTEGER NOT NULL REFERENCES asistente_conversaciones(id),
    id_empresa        INTEGER REFERENCES empresas(id),
    direccion         VARCHAR(3) NOT NULL CHECK (direccion IN ('IN', 'OUT')),
    wamid             VARCHAR(500),
    tipo              VARCHAR(20) NOT NULL DEFAULT 'text',
    texto             TEXT,
    procesado         BOOLEAN NOT NULL DEFAULT false,
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_asistente_mensajes_wamid
    ON asistente_mensajes (wamid) WHERE direccion = 'IN' AND wamid IS NOT NULL;
CREATE INDEX IF NOT EXISTS ix_asistente_mensajes_conv ON asistente_mensajes (id_conversacion, id);

-- Una fila por turno atendido: herramientas, créditos, tokens y costo.
CREATE TABLE IF NOT EXISTS asistente_acciones (
    id                BIGSERIAL PRIMARY KEY,
    id_empresa        INTEGER NOT NULL REFERENCES empresas(id),
    id_usuario        INTEGER NOT NULL REFERENCES usuarios(id),
    id_conversacion   INTEGER REFERENCES asistente_conversaciones(id),
    modo              VARCHAR(12) NOT NULL,
    herramientas      TEXT,                        -- nombres separados por coma
    creditos          INTEGER NOT NULL DEFAULT 0,
    tokens_entrada    INTEGER NOT NULL DEFAULT 0,
    tokens_salida     INTEGER NOT NULL DEFAULT 0,
    costo_usd         NUMERIC(12,6) NOT NULL DEFAULT 0,
    modelo            VARCHAR(60),
    resultado         VARCHAR(20) NOT NULL,        -- respondido | sin_creditos | error | rechazado | atajo
    detalle           VARCHAR(500),
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS ix_asistente_acciones_empresa ON asistente_acciones (id_empresa, created_at);
CREATE INDEX IF NOT EXISTS ix_asistente_acciones_usuario ON asistente_acciones (id_usuario, created_at);

-- Créditos por bolsas: una fila positiva (plan del mes, paquete, ajuste) es una bolsa con su
-- vencimiento; los consumos y devoluciones apuntan a su bolsa (id_bolsa). Saldo de una bolsa =
-- su valor + lo que apunta a ella. Se consume primero la bolsa que vence antes.
CREATE TABLE IF NOT EXISTS asistente_creditos_movimientos (
    id              BIGSERIAL PRIMARY KEY,
    id_empresa      INTEGER NOT NULL REFERENCES empresas(id),
    tipo            VARCHAR(20) NOT NULL
                    CHECK (tipo IN ('plan', 'paquete', 'ajuste', 'consumo', 'devolucion')),
    creditos        INTEGER NOT NULL,              -- + bolsas y devoluciones, − consumos
    periodo         CHAR(7) NOT NULL,              -- YYYY-MM en que se registró
    vence_periodo   CHAR(7),                       -- solo bolsas: último mes en que se puede usar
    id_bolsa        BIGINT REFERENCES asistente_creditos_movimientos(id),
    id_accion       BIGINT REFERENCES asistente_acciones(id),
    nota            VARCHAR(250),
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by      INTEGER
);
CREATE INDEX IF NOT EXISTS ix_asistente_creditos_empresa ON asistente_creditos_movimientos (id_empresa, vence_periodo);
CREATE INDEX IF NOT EXISTS ix_asistente_creditos_bolsa ON asistente_creditos_movimientos (id_bolsa);
CREATE UNIQUE INDEX IF NOT EXISTS ux_asistente_creditos_plan_mes
    ON asistente_creditos_movimientos (id_empresa, periodo) WHERE tipo = 'plan';

-- Comprobación (deben salir 10 filas):
-- SELECT table_name FROM information_schema.tables WHERE table_name LIKE 'asistente\_%' ORDER BY 1;
