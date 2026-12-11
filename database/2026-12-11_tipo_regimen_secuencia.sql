-- Tipos de Régimen (/tiposRegimen): «Crear nuevo» fallaba con
--   llave duplicada viola restricción de unicidad «tipo_regimen_pkey»
-- porque los registros del catálogo se cargaron con id explícito y la secuencia del id
-- quedó atrás (last_value = 1 con ids 1..3). Se avanza la secuencia al id máximo.
-- Idempotente: se puede ejecutar varias veces. No cambia ningún registro.

SELECT setval(
    pg_get_serial_sequence('tipo_regimen', 'id'),
    GREATEST((SELECT COALESCE(MAX(id), 0) FROM tipo_regimen), 1),
    (SELECT COUNT(*) > 0 FROM tipo_regimen)
);
