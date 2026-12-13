-- ============================================================
-- Conciliación de Cobros: perfiles de mapeo para los estados de
-- cuenta en PDF de PRODUBANCO y BANCO DEL PACÍFICO
-- (config/conciliacion-perfiles).
--
-- Requiere antes: 20260923_conciliacion_perfiles_global.sql y el código
-- de ConciliacionImportService que soporta el grupo (?<descripcion>...),
-- meses en español, fechas sin año, secciones (seccion_inicio/seccion_fin)
-- y PDF protegidos por el banco (App\lib\PdfDescifrado).
--
-- PRODUBANCO (Estado Digital de Cuenta, validado con nov-2026):
--   "Quito Nov  5 124532113  TRANSFERENCIA CTAS TERCEROS BCA ENL +4000.00  4160.29 4160.29"
--   ciudad, fecha sin año (M j), número, descripción, valor con signo,
--   saldo contable, saldo disponible. Los débitos llevan "-" y se descartan solos.
--
-- BANCO DEL PACÍFICO (Estado de Cuenta Corriente, validado con nov-2026,
-- PDF protegido): créditos, cheques y débitos van en bloques con el mismo
-- formato; solo se lee el bloque "VALORES ACREDITADOS".
--   "2026-11-26  CONCPTO:... GUA-PRINCIPAL TRANSFERENCIA INTERBANCARIA CR  119.89 0.00"
--
-- Idempotente: no inserta si ya existe un perfil con ese nombre.
-- ============================================================

INSERT INTO conciliacion_perfiles (
    id_banco, nombre_perfil, tipo_archivo, fila_inicio, formato_fecha,
    separador_decimal, mapeo_columnas, activo
)
SELECT
    (SELECT id FROM bancos_ecuador WHERE codigo_banco = '0036' LIMIT 1),
    'Produbanco - PDF (estado digital de cuenta)',
    'PDF',
    0,
    'M j',
    '.',
    '{"regex_linea":"/(?<fecha>[A-Za-z]{3,10}\\.?\\s+\\d{1,2})\\s+(?<documento>[A-Za-z0-9\\-]+)\\s+(?<descripcion>.+?)\\s+(?<monto>[+-]?[\\d,]+\\.\\d{2})\\s+[+-]?[\\d,]+\\.\\d{2}\\s+[+-]?[\\d,]+\\.\\d{2}\\s*$/"}'::jsonb,
    TRUE
WHERE NOT EXISTS (
    SELECT 1 FROM conciliacion_perfiles
    WHERE nombre_perfil = 'Produbanco - PDF (estado digital de cuenta)' AND eliminado = FALSE
);

INSERT INTO conciliacion_perfiles (
    id_banco, nombre_perfil, tipo_archivo, fila_inicio, formato_fecha,
    separador_decimal, mapeo_columnas, activo
)
SELECT
    (SELECT id FROM bancos_ecuador WHERE codigo_banco = '0030' LIMIT 1),
    'Banco del Pacífico - PDF (cuenta corriente)',
    'PDF',
    0,
    'Y-m-d',
    '.',
    '{"regex_linea":"/^(?<fecha>\\d{4}-\\d{2}-\\d{2})\\s+(?<descripcion>.+?)\\s+(?<monto>[\\d,]+\\.\\d{2})\\s+[\\d,]+\\.\\d{2}\\s*$/","seccion_inicio":"VALORES ACREDITADOS","seccion_fin":"TOTAL DE VALORES ACREDITADOS"}'::jsonb,
    TRUE
WHERE NOT EXISTS (
    SELECT 1 FROM conciliacion_perfiles
    WHERE nombre_perfil = 'Banco del Pacífico - PDF (cuenta corriente)' AND eliminado = FALSE
);

-- Verificación
SELECT p.id, p.nombre_perfil, b.nombre_banco, p.formato_fecha, p.mapeo_columnas
FROM conciliacion_perfiles p
LEFT JOIN bancos_ecuador b ON b.id = p.id_banco
WHERE p.nombre_perfil IN ('Produbanco - PDF (estado digital de cuenta)', 'Banco del Pacífico - PDF (cuenta corriente)');
