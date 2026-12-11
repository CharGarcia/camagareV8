-- ============================================================================
-- Facturación de consignaciones (modulos/facturacion-cv): ÍTEMS ADICIONALES
--
-- Además de las líneas que vienen de las consignaciones, el documento puede llevar
-- ítems adicionales del catálogo de productos (bienes o servicios) que NO salieron
-- en consignación: transporte, un producto extra vendido en el momento, etc.
--
-- Van en una tabla APARTE de consignaciones_facturas_detalles a propósito: esa
-- tabla alimenta el saldo facturable de las consignaciones, los retornos, los
-- cambios de productos y los reportes de inventario; un ítem sin línea de
-- consignación no debe aparecer en ninguno de esos cálculos.
--
-- Al "Generar factura", estos ítems van a la Factura de Venta como líneas normales:
-- la factura saca su stock de la bodega elegida (si el producto es inventariable y
-- el establecimiento afecta inventario). No tienen reingreso ni asiento de reingreso.
--
-- Cumplen la configuración de facturación del establecimiento de la serie del documento,
-- igual que Factura de Venta: precio / descuento / IVA editables o no, lote, caducidad y
-- NUP obligatorios, solo stock positivo y límite de consumidor final.
--
-- Idempotente: se puede ejecutar más de una vez.
-- ============================================================================

CREATE TABLE IF NOT EXISTS consignaciones_facturas_items_extra (
    id                        SERIAL PRIMARY KEY,
    id_consignacion_factura   INTEGER NOT NULL REFERENCES consignaciones_facturas(id) ON DELETE CASCADE,
    id_empresa                INTEGER NOT NULL,
    id_producto               INTEGER NOT NULL,
    id_bodega                 INTEGER,
    cantidad                  NUMERIC(15,6) NOT NULL,
    precio_unitario           NUMERIC(15,6) NOT NULL DEFAULT 0,
    descuento                 NUMERIC(15,6) DEFAULT 0,
    id_impuesto               INTEGER,
    porcentaje_impuesto       NUMERIC(5,2) DEFAULT 0,
    valor_impuesto            NUMERIC(15,6) DEFAULT 0,
    subtotal                  NUMERIC(15,6) DEFAULT 0,
    total                     NUMERIC(15,6) DEFAULT 0,
    lote                      VARCHAR(100),                 -- Lote / caducidad / NUP: según la
    fecha_caducidad           DATE,                         -- configuración de facturación del
    nup                       VARCHAR(100),                 -- establecimiento (obligatorio_*)
    created_at               TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at                TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_by                INTEGER,
    updated_by                INTEGER,
    eliminado                 BOOLEAN DEFAULT FALSE,
    deleted_at                TIMESTAMP,
    deleted_by                INTEGER
);

-- Por si una versión previa de este script ya creó la tabla sin estas columnas.
ALTER TABLE consignaciones_facturas_items_extra ADD COLUMN IF NOT EXISTS lote            VARCHAR(100);
ALTER TABLE consignaciones_facturas_items_extra ADD COLUMN IF NOT EXISTS fecha_caducidad DATE;
ALTER TABLE consignaciones_facturas_items_extra ADD COLUMN IF NOT EXISTS nup             VARCHAR(100);

CREATE INDEX IF NOT EXISTS idx_cons_facturas_extra_cabecera
    ON consignaciones_facturas_items_extra (id_consignacion_factura)
    WHERE eliminado = false;
