-- ============================================================================
-- Preferencia de método de contabilización por empresa y tipo de asiento.
--
-- Hoy la usa Nómina: Configuración Contable → Nómina → Configuración General →
-- «Asiento del rol mensual» ('general' = un solo asiento por rol, por defecto;
-- 'por_empleado' = un asiento por cada empleado). La lee
-- RolAsientoService::contabilizar() vía AsientoProgramadoRepository::getMetodoPreferencia().
--
-- Idempotente: si la tabla ya existe (se creó a mano en su momento) no cambia nada.
-- Sin esta tabla el sistema usa el valor por defecto (un solo asiento).
-- ============================================================================

CREATE TABLE IF NOT EXISTS asientos_preferencia_empresa (
    id            SERIAL PRIMARY KEY,
    id_empresa    INTEGER      NOT NULL,
    tipo_asiento  VARCHAR(60)  NOT NULL,
    metodo        VARCHAR(30)  NOT NULL DEFAULT 'general',
    created_at    TIMESTAMP    NOT NULL DEFAULT NOW(),
    updated_at    TIMESTAMP    NULL,
    created_by    INTEGER      NULL,
    updated_by    INTEGER      NULL,
    eliminado     BOOLEAN      NOT NULL DEFAULT false,
    deleted_at    TIMESTAMP    NULL,
    deleted_by    INTEGER      NULL
);

-- Una preferencia viva por empresa y tipo de asiento.
CREATE UNIQUE INDEX IF NOT EXISTS ux_asientos_preferencia_empresa_tipo
    ON asientos_preferencia_empresa (id_empresa, tipo_asiento)
    WHERE eliminado = false;
