-- Videos de ayuda: (1) aviso «Ver video» en los módulos y (2) enlace público para compartir.
-- Catálogo GLOBAL (sin id_empresa), igual que videos_ayuda. Se puede ejecutar más de una vez.
BEGIN;

-- Compartir: apagado al inicio en todos los videos; el código del enlace se genera al encenderlo.
ALTER TABLE videos_ayuda ADD COLUMN IF NOT EXISTS compartible BOOLEAN NOT NULL DEFAULT FALSE;
ALTER TABLE videos_ayuda ADD COLUMN IF NOT EXISTS token_publico VARCHAR(64);
ALTER TABLE videos_ayuda ADD COLUMN IF NOT EXISTS vistas_publicas INTEGER NOT NULL DEFAULT 0;

CREATE UNIQUE INDEX IF NOT EXISTS uq_videos_ayuda_token_publico
    ON videos_ayuda (token_publico) WHERE token_publico IS NOT NULL;

-- Módulos donde se muestra cada video. ruta_modulo va normalizada: minúsculas y con guiones
-- (modulos/factura-venta), porque en el menú conviven rutas con «-» y con «_».
CREATE TABLE IF NOT EXISTS videos_ayuda_modulos (
    id          SERIAL PRIMARY KEY,
    id_video    INTEGER NOT NULL REFERENCES videos_ayuda(id) ON DELETE CASCADE,
    ruta_modulo VARCHAR(150) NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_by  INTEGER,
    CONSTRAINT uq_videos_ayuda_modulos UNIQUE (ruta_modulo, id_video)
);
CREATE INDEX IF NOT EXISTS idx_videos_ayuda_modulos_video ON videos_ayuda_modulos (id_video);

COMMIT;
