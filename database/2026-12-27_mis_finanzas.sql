-- Mis Finanzas (modulos/mis-finanzas): finanzas personales de cada usuario.
-- Solo crea tablas nuevas y sus categorías; no toca datos existentes. Se puede ejecutar más de una vez.
-- Para revertir (borra lo registrado en el módulo):
--   DROP TABLE mf_movimientos, mf_fijos, mf_deudas, mf_categorias, mf_perfil;
--
-- Excepción aprobada a CLAUDE.md §4: son datos de la PERSONA, no de la empresa. Llevan id_usuario en
-- lugar de id_empresa y toda consulta filtra por id_usuario + eliminado = false.
BEGIN;

CREATE TABLE IF NOT EXISTS mf_perfil (
    id          SERIAL PRIMARY KEY,
    id_usuario  INTEGER NOT NULL REFERENCES usuarios(id),
    reserva     NUMERIC(14,2),                       -- ahorros disponibles; NULL = no lo ha dicho
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP,
    created_by  INTEGER,
    updated_by  INTEGER,
    eliminado   BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at  TIMESTAMP,
    deleted_by  INTEGER,
    CONSTRAINT ck_mf_perfil_reserva CHECK (reserva IS NULL OR reserva >= 0)
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mf_perfil_usuario ON mf_perfil (id_usuario) WHERE eliminado = false;

-- Categorías: generales (id_usuario NULL, con codigo) y propias de cada usuario.
CREATE TABLE IF NOT EXISTS mf_categorias (
    id          SERIAL PRIMARY KEY,
    id_usuario  INTEGER REFERENCES usuarios(id),
    codigo      VARCHAR(30),
    tipo        VARCHAR(10) NOT NULL,                -- ingreso | gasto
    clase       VARCHAR(15),                         -- solo gasto: fija | ajustable | prescindible
    nombre      VARCHAR(60) NOT NULL,
    icono       VARCHAR(40),
    orden       INTEGER NOT NULL DEFAULT 100,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP,
    created_by  INTEGER,
    updated_by  INTEGER,
    eliminado   BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at  TIMESTAMP,
    deleted_by  INTEGER,
    CONSTRAINT ck_mf_categorias_tipo  CHECK (tipo IN ('ingreso', 'gasto')),
    CONSTRAINT ck_mf_categorias_clase CHECK ((tipo = 'ingreso' AND clase IS NULL)
                                          OR (tipo = 'gasto' AND clase IS NOT NULL AND clase IN ('fija', 'ajustable', 'prescindible')))
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mf_categorias_codigo ON mf_categorias (codigo) WHERE id_usuario IS NULL;
CREATE UNIQUE INDEX IF NOT EXISTS uq_mf_categorias_propia ON mf_categorias (id_usuario, tipo, lower(nombre))
    WHERE id_usuario IS NOT NULL AND eliminado = false;

-- Préstamos, tarjetas y compras a cuotas.
-- Saldo actual = saldo_inicial + compras hechas con la tarjeta - capital pagado (se calcula).
CREATE TABLE IF NOT EXISTS mf_deudas (
    id            SERIAL PRIMARY KEY,
    id_usuario    INTEGER NOT NULL REFERENCES usuarios(id),
    tipo          VARCHAR(10) NOT NULL,              -- prestamo | tarjeta | compra
    nombre        VARCHAR(80) NOT NULL,
    saldo_inicial NUMERIC(14,2) NOT NULL,
    tasa_anual    NUMERIC(7,4),                      -- % nominal anual; NULL = no la sabe
    cuota         NUMERIC(14,2) NOT NULL,            -- lo que paga cada mes
    primer_pago   DATE NOT NULL,                     -- su día es el de pago de cada mes
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP,
    created_by    INTEGER,
    updated_by    INTEGER,
    eliminado     BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at    TIMESTAMP,
    deleted_by    INTEGER,
    CONSTRAINT ck_mf_deudas_tipo  CHECK (tipo IN ('prestamo', 'tarjeta', 'compra')),
    CONSTRAINT ck_mf_deudas_cuota CHECK (cuota > 0),
    CONSTRAINT ck_mf_deudas_tasa  CHECK (tasa_anual IS NULL OR (tasa_anual >= 0 AND tasa_anual <= 100))
);
CREATE INDEX IF NOT EXISTS idx_mf_deudas_usuario ON mf_deudas (id_usuario) WHERE eliminado = false;

-- Ingresos y gastos que se repiten cada mes.
CREATE TABLE IF NOT EXISTS mf_fijos (
    id           SERIAL PRIMARY KEY,
    id_usuario   INTEGER NOT NULL REFERENCES usuarios(id),
    tipo         VARCHAR(10) NOT NULL,
    id_categoria INTEGER NOT NULL REFERENCES mf_categorias(id),
    id_deuda     INTEGER REFERENCES mf_deudas(id),   -- tarjeta con la que se paga; NULL = no usa tarjeta
    descripcion  VARCHAR(200),
    monto        NUMERIC(14,2) NOT NULL,
    dia          SMALLINT NOT NULL,
    desde        DATE NOT NULL,                      -- día 1 del primer mes
    hasta        DATE,                               -- día 1 del último mes; NULL = sigue
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP,
    created_by   INTEGER,
    updated_by   INTEGER,
    eliminado    BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at   TIMESTAMP,
    deleted_by   INTEGER,
    CONSTRAINT ck_mf_fijos_tipo  CHECK (tipo IN ('ingreso', 'gasto')),
    CONSTRAINT ck_mf_fijos_monto CHECK (monto > 0),
    CONSTRAINT ck_mf_fijos_dia   CHECK (dia BETWEEN 1 AND 31)
);
CREATE INDEX IF NOT EXISTS idx_mf_fijos_usuario ON mf_fijos (id_usuario) WHERE eliminado = false;

-- Lo que entró, lo que se gastó y los pagos de deudas.
--   gasto con id_deuda = comprado con esa tarjeta (sube su saldo).
--   pago  = pago de id_deuda, separado en capital e interés.
--   monto 0 solo en los de un fijo: «este mes no».
CREATE TABLE IF NOT EXISTS mf_movimientos (
    id           SERIAL PRIMARY KEY,
    id_usuario   INTEGER NOT NULL REFERENCES usuarios(id),
    tipo         VARCHAR(10) NOT NULL,
    id_categoria INTEGER REFERENCES mf_categorias(id),
    id_fijo      INTEGER REFERENCES mf_fijos(id),
    id_deuda     INTEGER REFERENCES mf_deudas(id),
    fecha        DATE NOT NULL,
    periodo      DATE NOT NULL,                      -- día 1 del mes al que corresponde
    monto        NUMERIC(14,2) NOT NULL,
    capital      NUMERIC(14,2),
    interes      NUMERIC(14,2),
    descripcion  VARCHAR(200),
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP,
    created_by   INTEGER,
    updated_by   INTEGER,
    eliminado    BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at   TIMESTAMP,
    deleted_by   INTEGER,
    CONSTRAINT ck_mf_mov_tipo  CHECK (tipo IN ('ingreso', 'gasto', 'pago')),
    CONSTRAINT ck_mf_mov_monto CHECK (monto > 0 OR (monto = 0 AND id_fijo IS NOT NULL)),
    CONSTRAINT ck_mf_mov_pago  CHECK ((tipo = 'pago' AND id_deuda IS NOT NULL AND capital IS NOT NULL AND interes IS NOT NULL)
                                   OR (tipo <> 'pago' AND id_categoria IS NOT NULL))
);
CREATE INDEX IF NOT EXISTS idx_mf_mov_usuario_periodo ON mf_movimientos (id_usuario, periodo) WHERE eliminado = false;
CREATE INDEX IF NOT EXISTS idx_mf_mov_deuda ON mf_movimientos (id_deuda) WHERE eliminado = false AND id_deuda IS NOT NULL;
-- Un fijo se confirma una sola vez por mes.
CREATE UNIQUE INDEX IF NOT EXISTS uq_mf_mov_fijo_periodo ON mf_movimientos (id_fijo, periodo)
    WHERE eliminado = false AND id_fijo IS NOT NULL;

INSERT INTO mf_categorias (codigo, tipo, clase, nombre, icono, orden)
SELECT v.codigo, v.tipo, v.clase, v.nombre, v.icono, v.orden
  FROM (VALUES
    ('sueldo',         'ingreso', NULL,           'Sueldo',                      'bi-briefcase',       10),
    ('ventas',         'ingreso', NULL,           'Ventas o facturas',           'bi-receipt',         20),
    ('ocasional',      'ingreso', NULL,           'Trabajo ocasional',           'bi-tools',           30),
    ('renta',          'ingreso', NULL,           'Arriendo que recibo',         'bi-key',             40),
    ('ayuda',          'ingreso', NULL,           'Ayuda familiar o pensión',    'bi-people',          50),
    ('otro_ingreso',   'ingreso', NULL,           'Otro ingreso',                'bi-plus-circle',     90),
    ('vivienda',       'gasto',   'fija',         'Arriendo o vivienda',         'bi-house',           10),
    ('mercado',        'gasto',   'ajustable',    'Mercado',                     'bi-cart',            20),
    ('transporte',     'gasto',   'ajustable',    'Pasajes y transporte',        'bi-bus-front',       30),
    ('servicios',      'gasto',   'ajustable',    'Luz, agua y gas',             'bi-lightning',       40),
    ('comunicaciones', 'gasto',   'ajustable',    'Internet y teléfono',         'bi-wifi',            50),
    ('salud',          'gasto',   'fija',         'Salud',                       'bi-heart-pulse',     60),
    ('educacion',      'gasto',   'fija',         'Educación',                   'bi-book',            70),
    ('familia',        'gasto',   'fija',         'Hijos y familia',             'bi-people',          80),
    ('seguros',        'gasto',   'fija',         'Seguros e impuestos',         'bi-shield-check',    90),
    ('comidas',        'gasto',   'prescindible', 'Comidas fuera de casa',       'bi-cup-straw',      100),
    ('ropa',           'gasto',   'prescindible', 'Ropa y calzado',              'bi-bag',            110),
    ('diversion',      'gasto',   'prescindible', 'Diversión y suscripciones',   'bi-film',           120),
    ('otro_gasto',     'gasto',   'prescindible', 'Otros gastos',                'bi-three-dots',     190)
  ) AS v(codigo, tipo, clase, nombre, icono, orden)
 WHERE NOT EXISTS (SELECT 1 FROM mf_categorias c WHERE c.id_usuario IS NULL AND c.codigo = v.codigo);

COMMIT;

-- Comprobación (debe decir 5 tablas y 19 categorías):
-- SELECT (SELECT count(*) FROM information_schema.tables WHERE table_schema = 'public' AND table_name LIKE 'mf\_%') AS tablas,
--        (SELECT count(*) FROM mf_categorias WHERE id_usuario IS NULL) AS categorias;
