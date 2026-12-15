-- ============================================================================
-- Empleados: forma de pago de Vacaciones y Desahucio (pestaña Laboral)
-- ----------------------------------------------------------------------------
-- Contexto:
--   El rol de pagos provisionaba Vacaciones (base/24) y Desahucio (25% de la
--   base / 12) a TODOS los empleados, sin opción. Ahora cada empleado elige:
--     Vacaciones: provisiona | mensualiza (se paga base/24 en el rol) | no_provisiona
--     Desahucio:  provisiona | no_provisiona
--   El valor por defecto (provisiona) reproduce lo de siempre: ningún empleado
--   ni rol cambia hasta que alguien elija otra opción.
--
-- Qué hace:
--   1) Agrega a empleados: vacaciones, desahucio (VARCHAR(20), default 'provisiona').
--   2) Agrega a rol_detalle: vacaciones_modo, desahucio_modo (cómo se pagaba al
--      generar la línea; NULL = usar la ficha del empleado). Las líneas ya
--      generadas quedan en NULL: leen la ficha, que dice 'provisiona' = lo de antes.
--   3) Inserta en asientos_tipo (catálogo GLOBAL, sin id_empresa) el concepto
--      OPCIONAL de nómina:
--        VACACIONESROLNOMINA  Vacaciones mensualizadas  gasto  Debe
--      Sin cuenta usa Gasto Vacaciones y, si tampoco tiene, Ingresos No Gravados.
--   NO toca asientos ya generados ni cuentas ya configuradas.
--
-- Orden: ejecutar ESTE SQL antes de desplegar el código (el código funciona
--   igual sin él: todos los empleados provisionan, como antes).
--
-- Reversible: sí.
--   ALTER TABLE empleados   DROP COLUMN IF EXISTS vacaciones, DROP COLUMN IF EXISTS desahucio;
--   ALTER TABLE rol_detalle DROP COLUMN IF EXISTS vacaciones_modo, DROP COLUMN IF EXISTS desahucio_modo;
--   UPDATE asientos_tipo SET eliminado = true WHERE codigo = 'VACACIONESROLNOMINA';
--
-- Idempotente: se puede ejecutar varias veces.
-- ----------------------------------------------------------------------------
-- CÓMO EJECUTARLO EN pgAdmin
--   Query Tool → pegar TODO el archivo → ejecutar (F5).
-- ============================================================================

BEGIN;

-- 1) Ficha del empleado -----------------------------------------------------
ALTER TABLE empleados ADD COLUMN IF NOT EXISTS vacaciones VARCHAR(20) DEFAULT 'provisiona';
ALTER TABLE empleados ADD COLUMN IF NOT EXISTS desahucio  VARCHAR(20) DEFAULT 'provisiona';

UPDATE empleados SET vacaciones = 'provisiona' WHERE vacaciones IS NULL;
UPDATE empleados SET desahucio  = 'provisiona' WHERE desahucio  IS NULL;

COMMENT ON COLUMN empleados.vacaciones IS 'Vacaciones en el rol: provisiona (acumula el pasivo) | mensualiza (base/24 pagado en el rol) | no_provisiona.';
COMMENT ON COLUMN empleados.desahucio  IS 'Desahucio en el rol: provisiona (25% de la base / 12) | no_provisiona.';

-- 2) Modalidad guardada en la línea del rol ----------------------------------
ALTER TABLE rol_detalle ADD COLUMN IF NOT EXISTS vacaciones_modo VARCHAR(20);
ALTER TABLE rol_detalle ADD COLUMN IF NOT EXISTS desahucio_modo  VARCHAR(20);

COMMENT ON COLUMN rol_detalle.vacaciones_modo IS 'Cómo se pagaban las vacaciones al generar la línea (provisiona/mensualiza/no_provisiona). NULL = usar la ficha del empleado.';
COMMENT ON COLUMN rol_detalle.desahucio_modo  IS 'Cómo se trataba el desahucio al generar la línea (provisiona/no_provisiona). NULL = usar la ficha del empleado.';

-- 3) Concepto contable opcional ---------------------------------------------
INSERT INTO asientos_tipo (tipo_asiento, referencia, detalle, codigo, tipo_cuenta, debe_haber)
SELECT v.tipo_asiento, v.referencia, v.detalle, v.codigo, v.tipo_cuenta, v.debe_haber
FROM (VALUES
    ('nomina', 'Vacaciones mensualizadas',
     'Vacaciones que se pagan cada mes en el rol (empleado con «Mensualiza»). Opcional: sin cuenta usa Gasto Vacaciones y, si tampoco tiene, Ingresos No Gravados.',
     'VACACIONESROLNOMINA', 'gasto', 'debe')
) AS v(tipo_asiento, referencia, detalle, codigo, tipo_cuenta, debe_haber)
WHERE NOT EXISTS (SELECT 1 FROM asientos_tipo WHERE codigo = v.codigo);

COMMIT;

-- ============================================================================
-- COMPROBAR QUE QUEDÓ APLICADO
-- ----------------------------------------------------------------------------
-- SELECT COUNT(*) FILTER (WHERE vacaciones IS NULL OR desahucio IS NULL) AS sin_opcion
-- FROM empleados;
-- Debe salir 0.
--
-- SELECT codigo, referencia FROM asientos_tipo
-- WHERE codigo = 'VACACIONESROLNOMINA' AND eliminado = false;
-- Debe salir 1 fila.
-- ============================================================================
