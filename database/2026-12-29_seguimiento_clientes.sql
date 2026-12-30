-- ============================================================================
-- Seguimiento a clientes (postventa de CaMaGaRe) — fase 1
-- ----------------------------------------------------------------------------
-- Qué hace: crea las tablas del módulo modulos/seguimiento-clientes y carga la
--   configuración inicial, el guion del asesor y las 6 preguntas.
-- Tipo de tabla: datos del PROVEEDOR del sistema sobre sus clientes. id_empresa
--   es la empresa ATENDIDA (el cliente), no la del asesor: excepción a §4 como
--   el Chat de soporte. Solo entra el equipo de la empresa que vende el sistema.
-- Toca datos existentes: no. Idempotente: sí (no pisa lo ya configurado).
-- Orden: ejecutar ANTES de desplegar el código.
-- pgAdmin: Query Tool → pegar todo el archivo → ejecutar (F5).
-- Revertir: DROP TABLE seguimiento_referidos, seguimiento_videos,
--   seguimiento_pendientes, seguimiento_respuestas, seguimiento_intentos,
--   seguimientos, seguimiento_no_contactar, seguimiento_preguntas, seguimiento_config;
-- ============================================================================
BEGIN;

-- 1. Configuración (una sola fila, id = 1)
CREATE TABLE IF NOT EXISTS seguimiento_config (
    id                      SMALLINT PRIMARY KEY DEFAULT 1 CHECK (id = 1),
    dias_bienvenida         INT NOT NULL DEFAULT 7,
    dias_mes                INT NOT NULL DEFAULT 30,
    dias_ciclo              INT NOT NULL DEFAULT 180,
    dias_inactivo           INT NOT NULL DEFAULT 15,
    dias_minimo             INT NOT NULL DEFAULT 90,
    max_intentos            INT NOT NULL DEFAULT 3,
    cupo_diario             INT NOT NULL DEFAULT 10,
    dias_enlace             INT NOT NULL DEFAULT 15,
    dias_recordatorio       INT NOT NULL DEFAULT 3,
    dias_revisar_video      INT NOT NULL DEFAULT 3,
    umbral_referido         NUMERIC(5,2) NOT NULL DEFAULT 80,
    porcentaje_comision     NUMERIC(5,2) NOT NULL DEFAULT 20,
    dias_referido           INT NOT NULL DEFAULT 90,
    dias_entre_ofertas      INT NOT NULL DEFAULT 180,
    id_empresa_crm          INT NULL,
    guion_presentacion      TEXT NOT NULL,
    guion_modalidad         TEXT NOT NULL,
    guion_video             TEXT NOT NULL,
    guion_referido          TEXT NOT NULL,
    guion_cierre            TEXT NOT NULL,
    condiciones_referido    TEXT NOT NULL,
    ultima_generacion       TIMESTAMP NULL,
    created_at              TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at              TIMESTAMP NULL,
    updated_by              INT NULL
);
COMMENT ON COLUMN seguimiento_config.cupo_diario IS 'Máximo de llamadas semestrales y por inactividad que se agregan solas cada día.';
COMMENT ON COLUMN seguimiento_config.id_empresa_crm IS 'Empresa donde se crean las oportunidades de los referidos. NULL = la que vende el sistema.';

INSERT INTO seguimiento_config (id, guion_presentacion, guion_modalidad, guion_video, guion_referido, guion_cierre, condiciones_referido)
VALUES (1,
 'Buenos días, ¿hablo con {contacto}? Le saluda {asesor}, de CaMaGaRe, el sistema que usan en {empresa}. Le llamo para saber cómo le va con el sistema.',
 'Son pocas preguntas y toman unos 3 minutos. ¿Las resolvemos ahora o prefiere que le envíe el formulario por WhatsApp o por correo?',
 'Tenemos un video corto que explica justo eso. ¿Se lo envío por WhatsApp o por correo? Si después de verlo todavía tiene dudas, me avisa y lo revisamos.',
 'Me alegra que le vaya bien con el sistema. Le cuento algo: si nos recomienda a alguien y esa persona contrata CaMaGaRe, usted recibe el {porcentaje}% de comisión de esa venta. ¿Conoce a alguien a quien le pueda servir? ¿Está de acuerdo en que la llamemos, o prefiere comentarle usted primero?',
 'Anoto lo que me comentó y lo paso al equipo. Le avisamos cuando tengamos respuesta. Muchas gracias por su tiempo, {contacto}.',
 E'La comisión es el {porcentaje}% del primer pago del nuevo cliente, sin IVA. No incluye renovaciones.\nSe gana cuando el nuevo cliente ya pagó.\nSe entrega por transferencia o como descuento en su suscripción.\nEl nuevo cliente debe contratar dentro de {dias} días desde que usted lo registra.\nSi dos personas recomiendan al mismo cliente, vale la primera que lo registró.\nNo aplica para su propia empresa, otro establecimiento del mismo RUC ni para quien ya era cliente o ya estaba en contacto con nosotros.')
ON CONFLICT (id) DO NOTHING;

-- 2. Preguntas del formulario
CREATE TABLE IF NOT EXISTS seguimiento_preguntas (
    id           SERIAL PRIMARY KEY,
    texto        VARCHAR(300) NOT NULL,
    tipo         VARCHAR(12) NOT NULL
                 CHECK (tipo IN ('escala5', 'escala10', 'opciones', 'texto', 'sugerencia', 'dificultad')),
    opciones     VARCHAR(500) NULL,                -- separadas por |
    texto_na     VARCHAR(80) NULL,                 -- opción «no aplica» de las escalas
    etapas       VARCHAR(80) NOT NULL,             -- bienvenida,mes,semestral,inactivo,manual
    obligatoria  BOOLEAN NOT NULL DEFAULT false,
    orden        INT NOT NULL DEFAULT 0,
    estado       VARCHAR(10) NOT NULL DEFAULT 'activo' CHECK (estado IN ('activo', 'inactivo')),
    created_at   TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at   TIMESTAMP NULL,
    created_by   INT NULL,
    updated_by   INT NULL,
    eliminado    BOOLEAN NOT NULL DEFAULT false,
    deleted_at   TIMESTAMP NULL,
    deleted_by   INT NULL
);

INSERT INTO seguimiento_preguntas (texto, tipo, opciones, texto_na, etapas, obligatoria, orden)
SELECT * FROM (VALUES
 ('¿Cómo se ha sentido con el sistema?', 'escala5', NULL, NULL, 'bienvenida,mes,semestral,inactivo,manual', true, 10),
 ('¿Pudo empezar a trabajar o necesita ayuda con algo?', 'opciones', 'Ya trabajo con normalidad|Necesito ayuda', NULL, 'bienvenida', false, 20),
 ('¿Hay algo que se le haga difícil o que no le esté funcionando?', 'dificultad', NULL, NULL, 'bienvenida,mes,semestral,inactivo,manual', false, 30),
 ('¿Cómo le ha ido con la atención de soporte?', 'escala5', NULL, 'No la he usado', 'mes,semestral,inactivo,manual', false, 40),
 ('¿Qué le gustaría que mejoremos o agreguemos?', 'sugerencia', NULL, NULL, 'bienvenida,mes,semestral,inactivo,manual', false, 50),
 ('¿Qué tan probable es que nos recomiende?', 'escala10', NULL, NULL, 'semestral', false, 60)
) AS v(texto, tipo, opciones, texto_na, etapas, obligatoria, orden)
WHERE NOT EXISTS (SELECT 1 FROM seguimiento_preguntas);

-- 3. Personas que pidieron no recibir llamadas
CREATE TABLE IF NOT EXISTS seguimiento_no_contactar (
    id           SERIAL PRIMARY KEY,
    id_usuario   INT NOT NULL,
    motivo       VARCHAR(300) NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at   TIMESTAMP NULL,
    created_by   INT NULL,
    updated_by   INT NULL,
    eliminado    BOOLEAN NOT NULL DEFAULT false,
    deleted_at   TIMESTAMP NULL,
    deleted_by   INT NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_seguimiento_no_contactar
    ON seguimiento_no_contactar (id_usuario) WHERE eliminado = false;

-- 4. Seguimientos: uno por ronda y por cliente (RUC)
CREATE TABLE IF NOT EXISTS seguimientos (
    id                   SERIAL PRIMARY KEY,
    id_empresa           INT NOT NULL,              -- empresa atendida
    ruc                  VARCHAR(20) NOT NULL,      -- agrupa los establecimientos del mismo cliente
    id_usuario_contacto  INT NOT NULL,
    contacto_nombre      VARCHAR(200) NOT NULL,
    contacto_telefono    VARCHAR(30) NULL,
    contacto_correo      VARCHAR(150) NULL,
    etapa                VARCHAR(12) NOT NULL CHECK (etapa IN ('bienvenida', 'mes', 'semestral', 'inactivo', 'manual')),
    estado               VARCHAR(14) NOT NULL DEFAULT 'pendiente'
                         CHECK (estado IN ('pendiente', 'enviado', 'completado', 'sin_respuesta', 'no_desea', 'cancelado')),
    fecha_programada     DATE NOT NULL DEFAULT CURRENT_DATE,
    hora_programada      TIME NULL,
    id_asesor            INT NULL,
    intentos             INT NOT NULL DEFAULT 0,
    origen               VARCHAR(10) NOT NULL DEFAULT 'sistema' CHECK (origen IN ('sistema', 'manual')),
    token                VARCHAR(64) NULL,
    token_expira         TIMESTAMP NULL,
    enviado_at           TIMESTAMP NULL,
    enviado_medio        VARCHAR(10) NULL CHECK (enviado_medio IN ('whatsapp', 'correo')),
    recordatorio_at      TIMESTAMP NULL,
    respondido_por       VARCHAR(8) NULL CHECK (respondido_por IN ('asesor', 'cliente')),
    calificacion         NUMERIC(5,2) NULL,         -- 0 a 100, preguntas de 1 a 5
    nps                  SMALLINT NULL,
    notas                TEXT NULL,
    completado_at        TIMESTAMP NULL,
    volver_llamar        BOOLEAN NOT NULL DEFAULT false,
    oferta_at            TIMESTAMP NULL,
    oferta_medio         VARCHAR(10) NULL,
    created_at           TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at           TIMESTAMP NULL,
    created_by           INT NULL,
    updated_by           INT NULL,
    eliminado            BOOLEAN NOT NULL DEFAULT false,
    deleted_at           TIMESTAMP NULL,
    deleted_by           INT NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_seguimientos_abierto
    ON seguimientos (ruc) WHERE eliminado = false AND estado IN ('pendiente', 'enviado');
CREATE UNIQUE INDEX IF NOT EXISTS ux_seguimientos_token ON seguimientos (token) WHERE token IS NOT NULL;
CREATE INDEX IF NOT EXISTS ix_seguimientos_estado ON seguimientos (estado, fecha_programada) WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS ix_seguimientos_ruc ON seguimientos (ruc, created_at) WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS ix_seguimientos_contacto ON seguimientos (id_usuario_contacto) WHERE eliminado = false;

-- 5. Cada llamada o envío
CREATE TABLE IF NOT EXISTS seguimiento_intentos (
    id               SERIAL PRIMARY KEY,
    id_seguimiento   INT NOT NULL REFERENCES seguimientos(id),
    id_empresa       INT NOT NULL,
    resultado        VARCHAR(16) NOT NULL
                     CHECK (resultado IN ('contesto', 'no_contesto', 'llamar_despues', 'equivocado', 'no_desea', 'enlace', 'recordatorio')),
    medio            VARCHAR(10) NOT NULL DEFAULT 'llamada' CHECK (medio IN ('llamada', 'whatsapp', 'correo')),
    rellamar_at      TIMESTAMP NULL,
    nota             VARCHAR(500) NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at       TIMESTAMP NULL,
    created_by       INT NULL,
    updated_by       INT NULL,
    eliminado        BOOLEAN NOT NULL DEFAULT false,
    deleted_at       TIMESTAMP NULL,
    deleted_by       INT NULL
);
CREATE INDEX IF NOT EXISTS ix_seguimiento_intentos ON seguimiento_intentos (id_seguimiento);

-- 6. Respuestas (guardan el texto de la pregunta: si luego se edita, el historial no cambia)
CREATE TABLE IF NOT EXISTS seguimiento_respuestas (
    id               SERIAL PRIMARY KEY,
    id_seguimiento   INT NOT NULL REFERENCES seguimientos(id),
    id_empresa       INT NOT NULL,
    id_pregunta      INT NOT NULL REFERENCES seguimiento_preguntas(id),
    pregunta         VARCHAR(300) NOT NULL,
    tipo             VARCHAR(12) NOT NULL,
    valor_num        SMALLINT NULL,
    valor_texto      TEXT NULL,
    no_aplica        BOOLEAN NOT NULL DEFAULT false,
    created_at       TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at       TIMESTAMP NULL,
    created_by       INT NULL,
    updated_by       INT NULL,
    eliminado        BOOLEAN NOT NULL DEFAULT false,
    deleted_at       TIMESTAMP NULL,
    deleted_by       INT NULL,
    CONSTRAINT uq_seguimiento_respuestas UNIQUE (id_seguimiento, id_pregunta)
);

-- 7. Problemas y sugerencias por resolver
CREATE TABLE IF NOT EXISTS seguimiento_pendientes (
    id               SERIAL PRIMARY KEY,
    id_seguimiento   INT NOT NULL REFERENCES seguimientos(id),
    id_empresa       INT NOT NULL,
    tipo             VARCHAR(10) NOT NULL CHECK (tipo IN ('problema', 'sugerencia')),
    motivo           VARCHAR(14) NULL CHECK (motivo IN ('error', 'capacitacion', 'lentitud', 'otro')),
    ruta_modulo      VARCHAR(150) NULL,             -- normalizada, como videos_ayuda_modulos
    modulo           VARCHAR(150) NULL,
    detalle          TEXT NOT NULL,
    grave            BOOLEAN NOT NULL DEFAULT false,
    estado           VARCHAR(12) NOT NULL DEFAULT 'abierto'
                     CHECK (estado IN ('abierto', 'en_proceso', 'resuelto', 'descartado')),
    id_responsable   INT NULL,
    fecha_limite     DATE NULL,
    solucion         TEXT NULL,
    resuelto_at      TIMESTAMP NULL,
    avisado_at       TIMESTAMP NULL,
    avisado_medio    VARCHAR(10) NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at       TIMESTAMP NULL,
    created_by       INT NULL,
    updated_by       INT NULL,
    eliminado        BOOLEAN NOT NULL DEFAULT false,
    deleted_at       TIMESTAMP NULL,
    deleted_by       INT NULL
);
CREATE INDEX IF NOT EXISTS ix_seguimiento_pendientes_estado ON seguimiento_pendientes (estado) WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS ix_seguimiento_pendientes_seg ON seguimiento_pendientes (id_seguimiento);

-- 8. Videos de ayuda enviados
CREATE TABLE IF NOT EXISTS seguimiento_videos (
    id               SERIAL PRIMARY KEY,
    id_seguimiento   INT NOT NULL REFERENCES seguimientos(id),
    id_empresa       INT NOT NULL,
    id_video         INT NOT NULL,
    titulo           VARCHAR(255) NOT NULL,
    medio            VARCHAR(10) NOT NULL CHECK (medio IN ('whatsapp', 'correo')),
    revisar_desde    DATE NOT NULL,
    ayudo            BOOLEAN NULL,
    ayudo_at         TIMESTAMP NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at       TIMESTAMP NULL,
    created_by       INT NULL,
    updated_by       INT NULL,
    eliminado        BOOLEAN NOT NULL DEFAULT false,
    deleted_at       TIMESTAMP NULL,
    deleted_by       INT NULL
);
CREATE INDEX IF NOT EXISTS ix_seguimiento_videos_seg ON seguimiento_videos (id_seguimiento);
CREATE INDEX IF NOT EXISTS ix_seguimiento_videos_revisar
    ON seguimiento_videos (revisar_desde) WHERE eliminado = false AND ayudo IS NULL;

-- 9. Referidos y comisiones
CREATE TABLE IF NOT EXISTS seguimiento_referidos (
    id                 SERIAL PRIMARY KEY,
    id_seguimiento     INT NOT NULL REFERENCES seguimientos(id),
    id_empresa         INT NOT NULL,                -- empresa de quien recomienda
    id_usuario_refiere INT NOT NULL,
    refiere_nombre     VARCHAR(200) NOT NULL,
    nombre             VARCHAR(200) NOT NULL,
    empresa_referida   VARCHAR(200) NULL,
    ruc                VARCHAR(20) NULL,
    telefono           VARCHAR(30) NULL,
    correo             VARCHAR(150) NULL,
    acepta_llamada     BOOLEAN NOT NULL DEFAULT false,
    registrado_por     VARCHAR(8) NOT NULL DEFAULT 'asesor' CHECK (registrado_por IN ('asesor', 'cliente')),
    estado             VARCHAR(12) NOT NULL DEFAULT 'registrado'
                       CHECK (estado IN ('registrado', 'contactado', 'contrato', 'por_pagar', 'pagada', 'no_contrato', 'vencido', 'no_valido')),
    motivo             VARCHAR(300) NULL,
    vence_at           DATE NOT NULL,
    id_empresa_crm     INT NULL,
    id_contacto_crm    INT NULL,
    id_oportunidad_crm INT NULL,
    porcentaje         NUMERIC(5,2) NOT NULL,
    fecha_contrato     DATE NULL,
    valor_base         NUMERIC(14,2) NULL,          -- primer pago sin IVA
    comision           NUMERIC(14,2) NULL,
    forma_entrega      VARCHAR(14) NULL CHECK (forma_entrega IN ('transferencia', 'descuento')),
    pagada_at          DATE NULL,
    pago_referencia    VARCHAR(200) NULL,
    avisado_at         TIMESTAMP NULL,
    created_at         TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at         TIMESTAMP NULL,
    created_by         INT NULL,
    updated_by         INT NULL,
    eliminado          BOOLEAN NOT NULL DEFAULT false,
    deleted_at         TIMESTAMP NULL,
    deleted_by         INT NULL
);
CREATE INDEX IF NOT EXISTS ix_seguimiento_referidos_estado ON seguimiento_referidos (estado) WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS ix_seguimiento_referidos_seg ON seguimiento_referidos (id_seguimiento);

COMMIT;

-- Comprobación: debe devolver 1 y 6
SELECT (SELECT COUNT(*) FROM seguimiento_config) AS configuracion,
       (SELECT COUNT(*) FROM seguimiento_preguntas) AS preguntas;
