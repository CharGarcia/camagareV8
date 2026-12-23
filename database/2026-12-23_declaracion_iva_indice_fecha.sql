-- Declaración de IVA (F104) y de Retenciones (F103): GENERAR busca, limpia y suma los casilleros
-- por empresa y rango de fechas; la tabla solo tenía índice por id_empresa, así que recorría todos
-- los años de la empresa. Seguro de repetir. No cambia datos.
CREATE INDEX IF NOT EXISTS idx_casilleros_sri_empresa_fecha
    ON public.casilleros_declaracion_sri (id_empresa, fecha);

-- IVA de las liquidaciones de compra por línea (ya venía en 20260911_indices_impuestos_detalle_iva.sql;
-- si ya existe, no hace nada).
CREATE INDEX IF NOT EXISTS idx_liquidaciones_detalle_impuestos_detalle
    ON public.liquidaciones_detalle_impuestos (id_detalle);

ANALYZE public.casilleros_declaracion_sri;
