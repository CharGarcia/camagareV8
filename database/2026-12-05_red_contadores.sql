-- ============================================================================
--  Red Contable CaMaGaRe — fase 1 (2026-12-05)
-- ----------------------------------------------------------------------------
--  Contadores inscritos en la red hacen trabajo (Ingresos y Egresos) de empresas
--  que activan la opción; otro contador de mayor rango lo revisa; CMG supervisa.
--  Diseño: docs/diseno/red-contadores-fase1.md
--
--  Tablas:
--    red_contadores        GLOBAL. Miembros y postulantes de la red (sin id_empresa).
--    empresas_red          OPERATIVA. La empresa activó la Red (términos, seudónimo,
--                          trabajos que delega). Una fila vigente por empresa.
--    red_tareas            OPERATIVA. Trabajo solicitado por una empresa.
--    red_tareas_adjuntos   OPERATIVA. Archivos que acompañan la solicitud.
--    red_tareas_items      OPERATIVA. Cada registro que el contador creó o modificó en
--                          la tarea y el resultado de su revisión (base del pago).
--    red_tareas_mensajes   OPERATIVA. Mensajes contador↔supervisor y empresa↔supervisor.
--  Columna nueva:
--    usuarios.solo_red     cuenta creada para un contador externo: solo entra al panel
--                          de la red, no tiene empresas propias y no entra a la app móvil.
--
--  NO incluye el menú ni los permisos (submodulos_menu / modulos_asignados): los
--  registra el usuario en /config/permisos-modulos.
--
--  Ingresos y Egresos no necesitan cambio de tabla: su columna `estado` es
--  VARCHAR(20) sin CHECK y acepta el valor nuevo 'en_revision'.
--
--  Ejecutar en pgAdmin ANTES de desplegar el código. Idempotente.
--  Toca datos: no. Reversible: sí (DROP de las seis tablas y de usuarios.solo_red).
-- ============================================================================

BEGIN;

-- ── usuarios.solo_red ────────────────────────────────────────────────────────
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS solo_red BOOLEAN NOT NULL DEFAULT false;
COMMENT ON COLUMN usuarios.solo_red IS
    'Cuenta solo de la Red Contable: entra únicamente a /red-contadores, sin empresas propias ni app móvil.';

-- ── red_contadores (GLOBAL) ──────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS red_contadores (
    id                    SERIAL PRIMARY KEY,
    id_usuario            INT NULL REFERENCES usuarios (id),   -- NULL mientras es postulante web
    cedula                VARCHAR(13)  NOT NULL,
    ruc                   VARCHAR(13)  NULL,                    -- RUC de persona natural (cédula + 001); obligatorio al postular
    nombres               VARCHAR(150) NOT NULL,
    -- Datos del SRI del RUC: para registrarlo como proveedor al pagarle.
    razon_social          VARCHAR(200) NULL,
    direccion             VARCHAR(150) NULL,
    cod_provincia         VARCHAR(5)   NULL,
    cod_ciudad            VARCHAR(10)  NULL,
    obligado_contabilidad VARCHAR(2)   NULL,                    -- SI | NO | NULL (no se sabe)
    ruc_verificado_at     TIMESTAMP    NULL,                    -- NULL: el SRI no respondió al postular (revisar a mano)
    correo                VARCHAR(150) NOT NULL,
    telefono              VARCHAR(20)  NULL,
    ciudad                VARCHAR(80)  NULL,
    origen                VARCHAR(10)  NOT NULL,                -- sistema | web
    estado                VARCHAR(15)  NOT NULL DEFAULT 'postulante',
    nivel                 VARCHAR(15)  NOT NULL DEFAULT 'auxiliar',  -- auxiliar | contador | auditor (lo fija el supervisor)
    nivel_solicitado      VARCHAR(15)  NULL,                    -- al que aspira el postulante
    titulo                VARCHAR(150) NULL,
    registro_profesional  VARCHAR(50)  NULL,
    anios_experiencia     SMALLINT     NULL,
    especialidades        JSONB        NULL,                    -- ["contabilidad","tributacion",...]
    experiencia           TEXT         NULL,
    conoce_camagare       BOOLEAN      NOT NULL DEFAULT false,
    acuerdo_version       VARCHAR(10)  NULL,
    acuerdo_aceptado_at   TIMESTAMP    NULL,
    acuerdo_ip            VARCHAR(45)  NULL,
    correo_token_hash     VARCHAR(255) NULL,                    -- verificación del correo (postulante web)
    correo_token_expira   TIMESTAMP    NULL,
    correo_verificado_at  TIMESTAMP    NULL,
    resuelto_por          INT          NULL,
    resuelto_at           TIMESTAMP    NULL,
    motivo                TEXT         NULL,
    created_at            TIMESTAMP    NOT NULL DEFAULT now(),
    updated_at            TIMESTAMP    NULL,
    created_by            INT          NULL,                    -- NULL: postulación web sin sesión
    updated_by            INT          NULL,
    eliminado             BOOLEAN      NOT NULL DEFAULT false,
    deleted_at            TIMESTAMP    NULL,
    deleted_by            INT          NULL,
    CONSTRAINT ck_red_contadores_origen CHECK (origen IN ('sistema', 'web')),
    CONSTRAINT ck_red_contadores_estado CHECK (estado IN ('postulante', 'aprobado', 'rechazado', 'suspendido')),
    CONSTRAINT ck_red_contadores_nivel  CHECK (nivel IN ('auxiliar', 'contador', 'auditor')),
    CONSTRAINT ck_red_contadores_nivel_solicitado CHECK (nivel_solicitado IS NULL OR nivel_solicitado IN ('auxiliar', 'contador', 'auditor'))
);
COMMENT ON TABLE red_contadores IS
    'Red Contable CaMaGaRe: miembros y postulantes (tabla global). Una persona por cédula.';

CREATE UNIQUE INDEX IF NOT EXISTS ux_red_contadores_cedula
    ON red_contadores (cedula) WHERE eliminado = false;
-- Si la tabla ya existía de una versión anterior de este script (solo en desarrollo):
ALTER TABLE red_contadores ADD COLUMN IF NOT EXISTS ruc                   VARCHAR(13)  NULL;
ALTER TABLE red_contadores ADD COLUMN IF NOT EXISTS razon_social          VARCHAR(200) NULL;
ALTER TABLE red_contadores ADD COLUMN IF NOT EXISTS direccion             VARCHAR(150) NULL;
ALTER TABLE red_contadores ADD COLUMN IF NOT EXISTS cod_provincia         VARCHAR(5)   NULL;
ALTER TABLE red_contadores ADD COLUMN IF NOT EXISTS cod_ciudad            VARCHAR(10)  NULL;
ALTER TABLE red_contadores ADD COLUMN IF NOT EXISTS obligado_contabilidad VARCHAR(2)   NULL;
ALTER TABLE red_contadores ADD COLUMN IF NOT EXISTS ruc_verificado_at     TIMESTAMP    NULL;

CREATE UNIQUE INDEX IF NOT EXISTS ux_red_contadores_usuario
    ON red_contadores (id_usuario) WHERE eliminado = false AND id_usuario IS NOT NULL;
CREATE UNIQUE INDEX IF NOT EXISTS ux_red_contadores_ruc
    ON red_contadores (ruc) WHERE eliminado = false AND ruc IS NOT NULL;
CREATE INDEX IF NOT EXISTS idx_red_contadores_estado
    ON red_contadores (estado) WHERE eliminado = false;

-- ── empresas_red (OPERATIVA) ─────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS empresas_red (
    id                SERIAL PRIMARY KEY,
    id_empresa        INT          NOT NULL REFERENCES empresas (id),
    activo            BOOLEAN      NOT NULL DEFAULT true,
    seudonimo         VARCHAR(10)  NOT NULL,                    -- R-0427: lo que ve el contador externo
    trabajos          JSONB        NOT NULL DEFAULT '[]'::jsonb, -- ["ingresos","egresos"]
    terminos_version  VARCHAR(10)  NOT NULL,
    aceptado_por      INT          NOT NULL,
    aceptado_at       TIMESTAMP    NOT NULL,
    aceptado_ip       VARCHAR(45)  NULL,
    created_at        TIMESTAMP    NOT NULL DEFAULT now(),
    updated_at        TIMESTAMP    NULL,
    created_by        INT          NULL,
    updated_by        INT          NULL,
    eliminado         BOOLEAN      NOT NULL DEFAULT false,
    deleted_at        TIMESTAMP    NULL,
    deleted_by        INT          NULL
);
COMMENT ON TABLE empresas_red IS
    'La empresa activó la Red Contable: términos aceptados, seudónimo y trabajos que delega.';

CREATE UNIQUE INDEX IF NOT EXISTS ux_empresas_red_empresa
    ON empresas_red (id_empresa) WHERE eliminado = false;
-- El seudónimo no se reutiliza nunca, ni siquiera de filas eliminadas.
CREATE UNIQUE INDEX IF NOT EXISTS ux_empresas_red_seudonimo
    ON empresas_red (seudonimo);

-- ── red_tareas (OPERATIVA) ───────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS red_tareas (
    id              SERIAL PRIMARY KEY,
    id_empresa      INT          NOT NULL REFERENCES empresas (id),
    tipo            VARCHAR(20)  NOT NULL,                      -- ingresos | egresos
    titulo          VARCHAR(200) NOT NULL,
    descripcion     TEXT         NULL,
    estado          VARCHAR(15)  NOT NULL DEFAULT 'solicitada',
    id_contador     INT          NULL REFERENCES red_contadores (id),
    id_revisor      INT          NULL REFERENCES red_contadores (id),
    fecha_limite    DATE         NULL,
    acceso_hasta    TIMESTAMP    NULL,                          -- vence el modo tarea
    solicitada_por  INT          NOT NULL,
    motivo          TEXT         NULL,                          -- de la cancelación
    created_at      TIMESTAMP    NOT NULL DEFAULT now(),
    updated_at      TIMESTAMP    NULL,
    created_by      INT          NULL,
    updated_by      INT          NULL,
    eliminado       BOOLEAN      NOT NULL DEFAULT false,
    deleted_at      TIMESTAMP    NULL,
    deleted_by      INT          NULL,
    CONSTRAINT ck_red_tareas_tipo   CHECK (tipo IN ('ingresos', 'egresos')),
    CONSTRAINT ck_red_tareas_estado CHECK (estado IN ('solicitada', 'asignada', 'en_progreso', 'entregada',
                                                       'en_revision', 'devuelta', 'aprobada', 'cancelada')),
    -- Nadie revisa su propio trabajo.
    CONSTRAINT ck_red_tareas_revisor CHECK (id_revisor IS NULL OR id_contador IS NULL OR id_revisor <> id_contador)
);
COMMENT ON TABLE red_tareas IS
    'Trabajo solicitado por una empresa a la Red Contable (asignado por el supervisor CMG).';

CREATE INDEX IF NOT EXISTS idx_red_tareas_empresa  ON red_tareas (id_empresa, estado) WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS idx_red_tareas_contador ON red_tareas (id_contador, estado) WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS idx_red_tareas_revisor  ON red_tareas (id_revisor, estado)  WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS idx_red_tareas_estado   ON red_tareas (estado, created_at)  WHERE eliminado = false;

-- ── red_tareas_adjuntos (OPERATIVA) ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS red_tareas_adjuntos (
    id          SERIAL PRIMARY KEY,
    id_tarea    INT          NOT NULL REFERENCES red_tareas (id),
    id_empresa  INT          NOT NULL,
    ruta        VARCHAR(300) NOT NULL,                          -- relativa a storage/red/
    nombre      VARCHAR(200) NOT NULL,                          -- nombre original del archivo
    tamano      INT          NULL,
    created_at  TIMESTAMP    NOT NULL DEFAULT now(),
    updated_at  TIMESTAMP    NULL,
    created_by  INT          NULL,
    updated_by  INT          NULL,
    eliminado   BOOLEAN      NOT NULL DEFAULT false,
    deleted_at  TIMESTAMP    NULL,
    deleted_by  INT          NULL
);
CREATE INDEX IF NOT EXISTS idx_red_tareas_adjuntos_tarea ON red_tareas_adjuntos (id_tarea) WHERE eliminado = false;

-- ── red_tareas_items (OPERATIVA) ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS red_tareas_items (
    id               SERIAL PRIMARY KEY,
    id_tarea         INT          NOT NULL REFERENCES red_tareas (id),
    id_empresa       INT          NOT NULL,
    tabla            VARCHAR(60)  NOT NULL,                     -- ingresos_cabecera | egresos_cabecera
    id_registro      INT          NOT NULL,
    estado_revision  VARCHAR(12)  NOT NULL DEFAULT 'pendiente',
    observacion      TEXT         NULL,
    revisado_por     INT          NULL,
    revisado_at      TIMESTAMP    NULL,
    created_at       TIMESTAMP    NOT NULL DEFAULT now(),
    updated_at       TIMESTAMP    NULL,
    created_by       INT          NULL,
    updated_by       INT          NULL,
    eliminado        BOOLEAN      NOT NULL DEFAULT false,
    deleted_at       TIMESTAMP    NULL,
    deleted_by       INT          NULL,
    CONSTRAINT ck_red_tareas_items_estado CHECK (estado_revision IN ('pendiente', 'aprobado', 'devuelto', 'rechazado'))
);
COMMENT ON TABLE red_tareas_items IS
    'Registros hechos por la Red en una tarea y su revisión. Lo aprobado es la transacción que se paga.';

CREATE UNIQUE INDEX IF NOT EXISTS ux_red_tareas_items_registro
    ON red_tareas_items (id_tarea, tabla, id_registro) WHERE eliminado = false;
-- Desde el documento: ¿lo hizo la red y en qué estado de revisión está?
CREATE INDEX IF NOT EXISTS idx_red_tareas_items_doc
    ON red_tareas_items (tabla, id_registro) WHERE eliminado = false;

-- ── red_tareas_mensajes (OPERATIVA) ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS red_tareas_mensajes (
    id          SERIAL PRIMARY KEY,
    id_tarea    INT          NOT NULL REFERENCES red_tareas (id),
    id_empresa  INT          NOT NULL,
    id_usuario  INT          NOT NULL,
    canal       VARCHAR(10)  NOT NULL,                          -- red | empresa
    autor       VARCHAR(12)  NOT NULL,                          -- empresa | supervisor | contador
    mensaje     TEXT         NOT NULL,
    created_at  TIMESTAMP    NOT NULL DEFAULT now(),
    updated_at  TIMESTAMP    NULL,
    created_by  INT          NULL,
    updated_by  INT          NULL,
    eliminado   BOOLEAN      NOT NULL DEFAULT false,
    deleted_at  TIMESTAMP    NULL,
    deleted_by  INT          NULL,
    -- 'red': contador ↔ supervisor (el contador nunca habla con la empresa).
    -- 'empresa': empresa ↔ supervisor.
    CONSTRAINT ck_red_tareas_mensajes_canal CHECK (canal IN ('red', 'empresa')),
    -- Quién escribió: la empresa solo escribe en 'empresa', el contador solo en 'red'.
    CONSTRAINT ck_red_tareas_mensajes_autor CHECK (
        (autor = 'empresa'    AND canal = 'empresa') OR
        (autor = 'contador'   AND canal = 'red') OR
        (autor = 'supervisor')
    )
);
CREATE INDEX IF NOT EXISTS idx_red_tareas_mensajes_tarea
    ON red_tareas_mensajes (id_tarea, canal, created_at) WHERE eliminado = false;

COMMIT;

-- Comprobación (debe devolver 6 tablas y la columna):
-- SELECT to_regclass('public.red_contadores'), to_regclass('public.empresas_red'),
--        to_regclass('public.red_tareas'), to_regclass('public.red_tareas_adjuntos'),
--        to_regclass('public.red_tareas_items'), to_regclass('public.red_tareas_mensajes'),
--        (SELECT 1 FROM information_schema.columns WHERE table_name = 'usuarios' AND column_name = 'solo_red');
