-- =============================================================================
-- Recorrido de usuarios de la app móvil (actividad_ubicaciones)
-- =============================================================================
-- Una fila por cada acción que un usuario registra desde la app móvil (pedido,
-- factura, cobro, proforma, cliente, proveedor, orden de servicio, compra, pago),
-- con la ubicación GPS del celular en ese momento. La pantalla
-- modulos/recorrido-usuarios une esas filas en orden de hora (más las entregas de
-- consignación y las marcaciones de asistencia, que ya guardan su ubicación en sus
-- propias tablas y se leen de ahí).
--
-- Se activa por empresa en Configuración de Empresa → pestaña «Recorrido de
-- usuarios» (config_modulos, clave ubicacion_acciones). Sin activar, la app no
-- pide la ubicación y no se escribe nada aquí.
--
-- Diseño: docs/diseno/recorrido-usuarios-app-movil.md
-- Ejecutar en pgAdmin ANTES de desplegar el código. Sin la tabla el código
-- degrada: la app sigue guardando sus documentos y el recorrido sale vacío.
-- =============================================================================

CREATE TABLE IF NOT EXISTS actividad_ubicaciones (
    id                    BIGSERIAL PRIMARY KEY,
    id_empresa            INTEGER       NOT NULL REFERENCES empresas(id),
    id_usuario            INTEGER       NOT NULL,
    modulo                VARCHAR(60)   NOT NULL,          -- ruta MVC: modulos/pedidos…
    accion                VARCHAR(30)   NOT NULL,          -- crear | cobrar | pago | cargar
    tabla                 VARCHAR(60)   NOT NULL,          -- tabla del registro (como log_sistema)
    id_registro           BIGINT        NOT NULL,
    referencia            VARCHAR(160)  NULL,              -- «Pedido 001-002-000000123»
    tipo_tercero          VARCHAR(10)   NULL,              -- cliente | proveedor
    id_tercero            INTEGER       NULL,
    tipo_ambiente         CHAR(1)       NULL,              -- del documento, si lo tiene
    latitud               NUMERIC(10,7) NULL,
    longitud              NUMERIC(10,7) NULL,
    precision_m           NUMERIC(8,2)  NULL,
    simulada              BOOLEAN       NOT NULL DEFAULT false,  -- Android: ubicación falsa (mocked)
    motivo_sin_ubicacion  VARCHAR(30)   NULL,              -- sin_permiso | gps_apagado | sin_senal | app_antigua
    distancia_tercero_m   INTEGER       NULL,              -- a la ubicación registrada del cliente/proveedor
    capturado_en          TIMESTAMP     NOT NULL,          -- hora de la lectura en el celular
    dispositivo_id        VARCHAR(128)  NULL,
    created_at            TIMESTAMP     NOT NULL DEFAULT NOW(),
    updated_at            TIMESTAMP     NULL,
    created_by            INTEGER       NULL,
    updated_by            INTEGER       NULL,
    eliminado             BOOLEAN       NOT NULL DEFAULT false,
    deleted_at            TIMESTAMP     NULL,
    deleted_by            INTEGER       NULL
);

-- Recorrido: un usuario en un rango de horas.
CREATE INDEX IF NOT EXISTS idx_actividad_ubic_usuario_fecha
    ON actividad_ubicaciones (id_empresa, id_usuario, capturado_en)
    WHERE eliminado = false;

-- Una sola parada por acción sobre un registro (reintentos de guardado).
CREATE UNIQUE INDEX IF NOT EXISTS uq_actividad_ubic_registro
    ON actividad_ubicaciones (id_empresa, tabla, id_registro, accion)
    WHERE eliminado = false;

COMMENT ON TABLE actividad_ubicaciones IS 'Ubicación GPS de cada acción registrada desde la app móvil (recorrido de usuarios)';
COMMENT ON COLUMN actividad_ubicaciones.capturado_en IS 'Hora de la lectura GPS en el celular (no la del servidor)';
COMMENT ON COLUMN actividad_ubicaciones.distancia_tercero_m IS 'Distancia en línea recta a la ubicación registrada del cliente o proveedor';

-- -----------------------------------------------------------------------------
-- Submódulo del menú — REFERENCIA, ajustar a tu proceso habitual de alta de
-- submódulos (id_modulo = menú Reportes de tu base). No lo ejecuto yo.
-- -----------------------------------------------------------------------------
-- INSERT INTO submodulos_menu (nombre_submodulo, ruta, id_modulo, orden, status)
-- VALUES ('Recorrido de usuarios', 'modulos/recorrido-usuarios', <id_modulo_reportes>, 99, 1);
