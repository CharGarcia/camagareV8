-- ============================================================================
--  Sello visible de las firmas de la presentación anual (Presentación Supercias)
-- ----------------------------------------------------------------------------
--  Para qué: al iniciar las firmas, el sistema guarda dónde quedó en cada PDF el
--  espacio de firma de cada persona (página y recuadro sobre la línea de firma).
--  Al firmar, la firma electrónica se dibuja ahí como un sello visible:
--  «Firmado electrónicamente por …, fecha, emisor del certificado».
--
--   posiciones_firma  JSONB: lista de {id, pagina, rect:[x1,y1,x2,y2]} en puntos PDF.
--
--  Sin esta columna todo sigue funcionando: la firma queda invisible (solo se ve
--  en el panel de firmas de Adobe Reader o en FirmaEC), como antes.
--  Solo aplica a las firmas que se inicien después de aplicar el script.
--
--  Requiere: database/2026-12-15_presentacion_firmas.sql (Fase 4).
--  Toca datos: no. Reversible: sí (DROP COLUMN posiciones_firma).
--  Idempotente: se puede ejecutar varias veces sin efecto.
-- ============================================================================

ALTER TABLE ef_presentacion_firma_archivos
    ADD COLUMN IF NOT EXISTS posiciones_firma JSONB NULL;

COMMENT ON COLUMN ef_presentacion_firma_archivos.posiciones_firma IS
    'Dónde va el sello visible de cada firmante: [{id, pagina, rect:[x1,y1,x2,y2]}] en puntos PDF.';
