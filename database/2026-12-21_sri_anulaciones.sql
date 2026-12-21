-- ============================================================================
--  Anulación en el SRI desde el sistema (solicitudes enviadas al portal)
-- ----------------------------------------------------------------------------
--  Para qué: el botón «Anular» de Factura de venta (y, después, de los demás
--  comprobantes electrónicos) anula el documento primero en el portal del SRI
--  (Facturación electrónica → Anulación) y luego en el sistema. Cada intento
--  queda aquí: qué se envió, qué respondió el SRI y en qué estado quedó.
--  Diseño: docs/diseno/anulacion-sri-fase1.md
--
--  Estados:
--    procesando          el servidor está enviando la solicitud al portal
--    enviada             el SRI aceptó la solicitud; falta anular en el sistema
--    pendiente_receptor  (NC, ND, retenciones — fase 3) espera que el receptor acepte
--    anulada_sri         el SRI confirmó; el sistema no pudo anularla aún (se reintenta)
--    completada          anulada en el SRI y en el sistema
--    rechazada_sri       el SRI devolvió un error; no cambió nada
--    error_verificar     se cortó la comunicación: no se sabe si el SRI la recibió
--    sin_efecto          (fase 3) el receptor no aceptó en 5 días hábiles
--
--  Tabla operativa (lleva id_empresa). Toca datos: no.
--  Reversible: sí (DROP TABLE sri_anulaciones; el botón Anular vuelve a anular
--  solo en el sistema, como antes). Idempotente: se puede ejecutar varias veces.
-- ============================================================================

CREATE TABLE IF NOT EXISTS sri_anulaciones (
    id                       SERIAL PRIMARY KEY,
    id_empresa               INT NOT NULL,
    modulo                   VARCHAR(40) NOT NULL,     -- factura_venta, nota_credito, ...
    id_documento             INT NOT NULL,             -- id en la tabla del módulo
    tipo_comprobante         CHAR(2) NOT NULL,         -- 01 factura, 03 liquidación, 04 NC, 05 ND, 06 guía, 07 retención
    clave_acceso             VARCHAR(49) NOT NULL,
    fecha_autorizacion       DATE NULL,                -- la que se envió al SRI
    identificacion_receptor  VARCHAR(20) NULL,         -- la que se envió al SRI
    correo_receptor          VARCHAR(150) NULL,        -- solo el primer correo
    estado                   VARCHAR(20) NOT NULL DEFAULT 'procesando',
    mensaje_sri              TEXT NULL,                -- respuesta del portal, tal cual
    mensaje_sistema          TEXT NULL,                -- por qué no se pudo anular en el sistema
    intentos                 SMALLINT NOT NULL DEFAULT 0,
    enviado_at               TIMESTAMP NULL,
    confirmado_at            TIMESTAMP NULL,
    created_at               TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at               TIMESTAMP NULL,
    created_by               INT NULL,
    updated_by               INT NULL,
    eliminado                BOOLEAN NOT NULL DEFAULT false,
    deleted_at               TIMESTAMP NULL,
    deleted_by               INT NULL,
    CONSTRAINT ck_sri_anulaciones_estado CHECK (estado IN (
        'procesando', 'enviada', 'pendiente_receptor', 'anulada_sri',
        'completada', 'rechazada_sri', 'error_verificar', 'sin_efecto'
    ))
);

COMMENT ON TABLE sri_anulaciones IS
    'Solicitudes de anulación enviadas al portal del SRI desde el sistema (botón Anular). Ver docs/diseno/anulacion-sri-fase1.md.';

-- Una sola solicitud viva por comprobante: un doble clic, dos usuarios a la vez o
-- un reintento nunca mandan dos solicitudes al SRI para la misma clave.
CREATE UNIQUE INDEX IF NOT EXISTS ux_sri_anulaciones_viva
    ON sri_anulaciones (id_empresa, clave_acceso)
    WHERE eliminado = false
      AND estado IN ('procesando', 'enviada', 'pendiente_receptor', 'anulada_sri', 'completada', 'error_verificar');

-- Historial de un documento (pestaña SRI del modal).
CREATE INDEX IF NOT EXISTS ix_sri_anulaciones_documento
    ON sri_anulaciones (id_empresa, modulo, id_documento)
    WHERE eliminado = false;

-- Seguimiento del cron: solo las que no terminaron.
CREATE INDEX IF NOT EXISTS ix_sri_anulaciones_pendientes
    ON sri_anulaciones (estado, updated_at)
    WHERE eliminado = false AND estado IN ('procesando', 'enviada', 'anulada_sri', 'error_verificar', 'pendiente_receptor');

-- Comprobación (debe devolver 1 fila, no NULL):
-- SELECT to_regclass('public.sri_anulaciones');
