-- ============================================================================
--  Personalización del PDF de documentos (pantallas «Personalizar…»)
-- ----------------------------------------------------------------------------
--  Para qué: cada empresa elige el modelo, el color, el logo, las columnas, los
--  datos visibles y los textos propios de sus documentos impresos, desde
--  Plantillas PDF → Personalizar.
--
--  Una fila por empresa y tipo de documento ('factura_venta',
--  'proforma', 'nota_credito', 'recibo_venta',
--  'liquidacion_compra', 'retencion_compra', 'guia_remision').
--  `configuracion` es un JSON; sus claves están en
--  app/helpers/PersonalizacionDocumento.php.
--  Sin fila, el documento sale con el diseño estándar de siempre.
--  «Restablecer» = marcar eliminado = true.
--
--  Tabla operativa (lleva id_empresa).
--  Toca datos: no. Reversible: sí (DROP TABLE documentos_personalizacion;
--  los documentos vuelven al diseño estándar).
--  Idempotente: se puede ejecutar varias veces sin efecto.
-- ============================================================================

CREATE TABLE IF NOT EXISTS documentos_personalizacion (
    id              SERIAL PRIMARY KEY,
    id_empresa      INT NOT NULL,
    tipo_documento  VARCHAR(50) NOT NULL,   -- factura_venta | proforma | nota_credito | recibo_venta | liquidacion_compra | retencion_compra | guia_remision
    configuracion   TEXT NOT NULL,          -- JSON
    created_at      TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP NULL,
    created_by      INT NULL,
    updated_by      INT NULL,
    eliminado       BOOLEAN NOT NULL DEFAULT false,
    deleted_at      TIMESTAMP NULL,
    deleted_by      INT NULL
);

COMMENT ON TABLE documentos_personalizacion IS
    'Diseño del PDF de un documento por empresa (modelo, color, logo, columnas, textos). Sin fila = diseño estándar. Se configura en Plantillas PDF > Personalizar.';

-- Una sola configuración vigente por empresa y tipo de documento.
CREATE UNIQUE INDEX IF NOT EXISTS ux_documentos_personalizacion
    ON documentos_personalizacion (id_empresa, tipo_documento)
    WHERE eliminado = false;

-- Comprobación (debe devolver documentos_personalizacion, no NULL):
-- SELECT to_regclass('public.documentos_personalizacion');
