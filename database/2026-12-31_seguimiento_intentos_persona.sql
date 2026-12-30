-- Seguimiento a clientes: guardar a qué persona se llamó en cada intento, para mostrar en la ficha
-- la última llamada de cada usuario del cliente. Se puede ejecutar varias veces, antes o después del deploy.
BEGIN;

ALTER TABLE seguimiento_intentos ADD COLUMN IF NOT EXISTS id_usuario_contacto INT NULL;
COMMENT ON COLUMN seguimiento_intentos.id_usuario_contacto IS 'usuarios.id de la persona a la que se llamó o escribió; NULL si se llamó al cliente.';

-- Lo anterior: la persona del seguimiento, salvo que se la haya cambiado (ahí no se sabe a quién se llamó).
UPDATE seguimiento_intentos i
   SET id_usuario_contacto = s.id_usuario_contacto
  FROM seguimientos s
 WHERE s.id = i.id_seguimiento AND i.id_usuario_contacto IS NULL AND s.id_usuario_contacto IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM log_sistema l
                    WHERE l.tabla_afectada = 'seguimientos' AND l.id_registro = s.id AND l.accion = 'ACTUALIZAR'
                      AND l.datos_anteriores::text LIKE '%"contacto"%');

CREATE INDEX IF NOT EXISTS ix_seguimiento_intentos_persona
    ON seguimiento_intentos (id_usuario_contacto, created_at) WHERE eliminado = false;

COMMIT;
