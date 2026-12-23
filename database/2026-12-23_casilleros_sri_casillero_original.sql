-- Declaración de IVA (F104) y de Retenciones (F103): recuerda el casillero que había calculado el sistema cuando el usuario lo
-- cambia a mano en el detalle de casilleros, para conservar ese cambio al presionar GENERAR.
-- Seguro de repetir. No cambia datos.
ALTER TABLE public.casilleros_declaracion_sri
    ADD COLUMN IF NOT EXISTS casillero_original character varying(10);

-- Comprobación (debe devolver 1 fila):
SELECT column_name, data_type FROM information_schema.columns
WHERE table_schema = 'public' AND table_name = 'casilleros_declaracion_sri' AND column_name = 'casillero_original';
