-- =====================================================================================
-- Conciliación Bancaria › Cargar estado de cuenta: completa el bloque «Entradas y salidas»
-- de los formatos de banco ya existentes (conciliacion_perfiles, catálogo global).
--
-- Requiere antes: database/2026-12-14_control_bancario_extractos.sql
-- Se puede correr más de una vez (solo agrega/reemplaza claves del mapeo).
-- No cambia lo que lee Conciliación de Cobros (sigue leyendo solo los créditos).
--
-- Banco del Pacífico (PDF) NO se incluye: sus débitos van en bloques (CHEQUES PAGADOS /
-- VALORES DEBITADOS) cuyos textos de cierre hay que confirmar con un extracto real.
-- Configurarlo en /config/conciliacion-perfiles → «Por secciones del PDF» y probarlo con
-- «Ver / Probar».
-- =====================================================================================
BEGIN;

-- Produbanco Excel: el signo va en la columna +/- (col 4); SALDO CONTABLE en la col 6.
UPDATE conciliacion_perfiles
   SET mapeo_columnas = mapeo_columnas
           || '{"modo_salidas": "tipo", "tipo_debito": "-", "saldo": {"col": 6}}'::jsonb,
       updated_at = CURRENT_TIMESTAMP
 WHERE nombre_perfil = 'Produbanco - Excel (estado de cuenta)' AND eliminado = FALSE;

-- Banco Pichincha Excel: columna Tipo (col 4) = C / D; Saldo en la col 7.
UPDATE conciliacion_perfiles
   SET mapeo_columnas = mapeo_columnas
           || '{"modo_salidas": "tipo", "tipo_debito": "D", "saldo": {"col": 7}}'::jsonb,
       updated_at = CURRENT_TIMESTAMP
 WHERE nombre_perfil = 'Banco Pichincha - Excel (movimientos)' AND eliminado = FALSE;

-- Produbanco PDF: los débitos vienen con signo negativo (-100.00).
UPDATE conciliacion_perfiles
   SET mapeo_columnas = mapeo_columnas || '{"modo_salidas": "signo"}'::jsonb,
       updated_at = CURRENT_TIMESTAMP
 WHERE nombre_perfil = 'Produbanco - PDF (estado digital de cuenta)' AND eliminado = FALSE;

-- Pichincha PDF (reporte de movimientos): tipo C / D y el saldo de cada línea
-- (probado con un extracto real: 35 líneas, saldos cuadrados línea a línea).
UPDATE conciliacion_perfiles
   SET mapeo_columnas = mapeo_columnas
           || jsonb_build_object(
                  'modo_salidas', 'tipo',
                  'tipo_debito', 'D',
                  'regex_linea', '/(?<fecha>\d{2}\/\d{2}\/\d{4})\s+(?<documento>\d+)\s+(?<tipo>[A-Z])\s+[A-Z. ]+?\s+(?<monto>[\d,]+\.\d{2})\s+(?<saldo>[\d,]+\.\d{2})\s+\d+\s*$/'
              ),
       updated_at = CURRENT_TIMESTAMP
 WHERE nombre_perfil = 'Pichincha' AND tipo_archivo = 'PDF' AND eliminado = FALSE;

COMMIT;

-- Verificación: los 4 formatos deben mostrar modo_salidas.
SELECT id, nombre_perfil, tipo_archivo, activo,
       mapeo_columnas->>'modo_salidas' AS modo_salidas,
       mapeo_columnas->>'tipo_debito'  AS tipo_debito,
       mapeo_columnas->'saldo'         AS saldo
  FROM conciliacion_perfiles
 WHERE eliminado = FALSE
 ORDER BY nombre_perfil;
