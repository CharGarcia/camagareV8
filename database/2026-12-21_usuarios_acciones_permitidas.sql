-- ============================================================================
--  Acciones especiales que un usuario de nivel 1 SÍ puede hacer en un módulo
-- ----------------------------------------------------------------------------
--  Para qué: algunas acciones no se pueden revertir (hoy: «Anular en el SRI» de
--  Factura de venta) y no bastan los permisos r/w/u/d del submódulo. En
--  /config/permisos-modulos, al elegir un usuario de nivel 1 y una empresa,
--  aparece la tarjeta «Acciones especiales — {módulo}» con una casilla por
--  acción (catálogo: app/helpers/AccionesModulo.php).
--
--  Al revés que usuarios_pestanas_ocultas: aquí se guardan las acciones
--  HABILITADAS. Sin filas, el usuario de nivel 1 NO puede. Los niveles 2 y 3
--  pueden siempre (con el permiso del submódulo).
--
--  Tabla operativa (lleva id_empresa). Quitar = eliminado = true; volver a
--  habilitar crea una fila nueva.
--
--  Toca datos: no. Reversible: sí (DROP TABLE usuarios_acciones_permitidas;
--  ningún usuario de nivel 1 puede hacer acciones especiales).
--  Idempotente: se puede ejecutar varias veces sin efecto.
-- ============================================================================

CREATE TABLE IF NOT EXISTS usuarios_acciones_permitidas (
    id           SERIAL PRIMARY KEY,
    id_empresa   INT NOT NULL,
    id_usuario   INT NOT NULL,            -- usuario al que se le habilita la acción
    modulo       VARCHAR(100) NOT NULL,   -- ruta MVC del módulo (p. ej. modulos/factura-venta)
    accion       VARCHAR(50) NOT NULL,    -- clave de la acción (p. ej. anular_sri)
    created_at   TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at   TIMESTAMP NULL,
    created_by   INT NULL,
    updated_by   INT NULL,
    eliminado    BOOLEAN NOT NULL DEFAULT false,
    deleted_at   TIMESTAMP NULL,
    deleted_by   INT NULL
);

COMMENT ON TABLE usuarios_acciones_permitidas IS
    'Acciones especiales (p. ej. Anular en el SRI) habilitadas a un usuario de nivel 1 en una empresa. Sin filas = no puede. Se configura en /config/permisos-modulos.';

CREATE UNIQUE INDEX IF NOT EXISTS ux_usuarios_acciones_permitidas
    ON usuarios_acciones_permitidas (id_empresa, id_usuario, modulo, accion)
    WHERE eliminado = false;

-- Comprobación (debe devolver 1 fila, no NULL):
-- SELECT to_regclass('public.usuarios_acciones_permitidas');
