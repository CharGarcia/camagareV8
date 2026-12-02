-- ============================================================================
-- Proveedores: serie (punto de emisión) para la retención automática
-- ----------------------------------------------------------------------------
-- La ficha del proveedor (pestaña Retenciones) ya guarda los conceptos de renta
-- e IVA. Con esta columna el usuario elige también DE QUÉ SERIE sale la
-- retención que se genera automáticamente al registrar la compra (descargas
-- del SRI / XML), para que el consecutivo sea el de esa serie.
--
-- Sin valor (NULL) el sistema usa la primera serie de la empresa que tenga
-- configurado el secuencial "Retenciones de compras".
--
-- El código funciona aunque este SQL aún no se haya aplicado (no guarda la
-- serie y usa la regla por defecto). Idempotente.
-- ============================================================================

ALTER TABLE proveedores
    ADD COLUMN IF NOT EXISTS id_punto_emision_retencion integer NULL;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'fk_proveedores_punto_retencion'
    ) THEN
        ALTER TABLE proveedores
            ADD CONSTRAINT fk_proveedores_punto_retencion
            FOREIGN KEY (id_punto_emision_retencion) REFERENCES empresa_punto_emision(id);
    END IF;
END $$;

COMMENT ON COLUMN proveedores.id_punto_emision_retencion IS
    'Serie (empresa_punto_emision) de la que se genera la retención automática del proveedor. NULL = primera serie con secuencial "Retenciones de compras".';
