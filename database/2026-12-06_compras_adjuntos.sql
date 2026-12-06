-- ============================================================================
--  Compras: foto o PDF del documento físico (2026-12-06)
-- ----------------------------------------------------------------------------
--  Una compra registrada a mano (factura física, nota de venta, liquidación,
--  ticket, etc.) no trae XML ni RIDE del SRI. Esta tabla guarda la foto o el
--  PDF escaneado del documento para tenerlo de respaldo en el sistema.
--
--  Tabla nueva:
--    compras_adjuntos   OPERATIVA. Archivos adjuntos a una compra.
--                       El archivo vive en storage/compras_adjuntos/{empresa}/{compra}/
--                       (fuera de public/: solo se sirve por el controlador, con permisos).
--
--  Eliminar un adjunto es lógico (eliminado = true); el archivo queda en disco.
--
--  Ejecutar en pgAdmin ANTES de desplegar el código. Idempotente.
--  Toca datos: no. Reversible: sí (DROP TABLE compras_adjuntos).
-- ============================================================================

BEGIN;

CREATE TABLE IF NOT EXISTS compras_adjuntos (
    id              SERIAL PRIMARY KEY,
    id_compra       INT          NOT NULL REFERENCES compras_cabecera (id),
    id_empresa      INT          NOT NULL,
    ruta            VARCHAR(300) NOT NULL,                 -- relativa a storage/compras_adjuntos/
    nombre_original VARCHAR(200) NOT NULL,                 -- nombre con el que se subió
    tipo_mime       VARCHAR(60)  NOT NULL,                 -- image/jpeg, image/png, image/webp, application/pdf
    tamano          INT          NULL,                     -- bytes
    created_at      TIMESTAMP    NOT NULL DEFAULT now(),
    updated_at      TIMESTAMP    NULL,
    created_by      INT          NULL,
    updated_by      INT          NULL,
    eliminado       BOOLEAN      NOT NULL DEFAULT false,
    deleted_at      TIMESTAMP    NULL,
    deleted_by      INT          NULL
);

CREATE INDEX IF NOT EXISTS idx_compras_adjuntos_compra
    ON compras_adjuntos (id_empresa, id_compra)
    WHERE eliminado = false;

COMMIT;
