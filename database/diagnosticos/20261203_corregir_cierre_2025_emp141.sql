-- =====================================================================================
-- Corrige el asiento de CIERRE 2025 migrado de la empresa 141 (RUC 1791958713001)
-- Asiento 318167 · DIARIO-580179 · 31-12-2025 · "CIERRE 2025"
--
-- QUÉ HACE: el sistema anterior calculó el cierre con una utilidad de 5.820,30, pero las
-- cuentas de resultados 2025 (4, 5, 6) suman 5.785,30. Por eso el balance muestra
-- "Pérdida del Ejercicio -35,00". Se ajustan las 4 líneas del asiento y sus totales:
--     7.1.1.01.001 Resumen resultados        Debe   5.820,30 -> 5.785,30
--     2.1.3.05.001 Participación trab. 15%   Haber    873,04 ->   867,80
--     2.1.5.06.001 Impuesto a la renta 22%   Haber  1.088,39 -> 1.081,85
--     3.3.4.01.001 Utilidad neta ejercicio   Haber  3.858,87 -> 3.835,65
-- TOCA DATOS: sí, solo esas 4 líneas y la cabecera del asiento 318167. Deja registro en
-- log_sistema con los valores anteriores y los nuevos.
-- SEGURO: solo actúa si el asiento tiene EXACTAMENTE los valores de hoy; si ya se corrigió
-- o algo no coincide, avisa y no cambia nada (se puede reejecutar).
-- REVERSIBLE: sí, con los valores anteriores de arriba (también quedan en log_sistema).
-- OJO: si se vuelve a migrar la contabilidad 2025 de esta empresa, la migración reconstruye
-- este asiento con los valores del sistema anterior y la corrección se pierde.
-- =====================================================================================

DO $$
DECLARE
    v_emp     INTEGER := 141;
    v_asiento BIGINT  := 318167;
    v_user    INTEGER := NULL;   -- opcional: su id de usuario, para updated_by y log_sistema
    v_antes   JSONB;
    v_despues JSONB;
    v_ok      INTEGER;
BEGIN
    -- 1. Comprobar que el asiento está tal como lo dejó la migración
    SELECT COUNT(*) INTO v_ok
    FROM asientos_contables_detalle ad
    JOIN plan_cuentas pc ON pc.id = ad.id_cuenta_contable
    JOIN asientos_contables_cabecera ac ON ac.id = ad.id_asiento
    WHERE ad.id_asiento = v_asiento AND ad.eliminado = false
      AND ac.id_empresa = v_emp AND ac.eliminado = false AND ac.numero_comprobante = 'DIARIO-580179'
      AND (   (pc.codigo = '7.1.1.01.001' AND ad.debe = 5820.30 AND ad.haber = 0)
           OR (pc.codigo = '2.1.3.05.001' AND ad.debe = 0 AND ad.haber = 873.04)
           OR (pc.codigo = '2.1.5.06.001' AND ad.debe = 0 AND ad.haber = 1088.39)
           OR (pc.codigo = '3.3.4.01.001' AND ad.debe = 0 AND ad.haber = 3858.87));

    IF v_ok <> 4 OR (SELECT COUNT(*) FROM asientos_contables_detalle
                      WHERE id_asiento = v_asiento AND eliminado = false) <> 4 THEN
        RAISE NOTICE 'No se cambió nada: el asiento % no tiene los valores esperados (¿ya estaba corregido?).', v_asiento;
        RETURN;
    END IF;

    -- 2. Foto "antes" para la auditoría
    SELECT jsonb_build_object(
             'total_debe', ac.total_debe, 'total_haber', ac.total_haber,
             'lineas', (SELECT jsonb_agg(jsonb_build_object('id', ad.id, 'cuenta', pc.codigo, 'debe', ad.debe, 'haber', ad.haber) ORDER BY ad.id)
                          FROM asientos_contables_detalle ad JOIN plan_cuentas pc ON pc.id = ad.id_cuenta_contable
                         WHERE ad.id_asiento = ac.id AND ad.eliminado = false))
      INTO v_antes
    FROM asientos_contables_cabecera ac WHERE ac.id = v_asiento;

    -- 3. Ajustar las 4 líneas
    UPDATE asientos_contables_detalle ad
       SET debe  = CASE pc.codigo WHEN '7.1.1.01.001' THEN 5785.30 ELSE 0 END,
           haber = CASE pc.codigo WHEN '2.1.3.05.001' THEN 867.80
                                  WHEN '2.1.5.06.001' THEN 1081.85
                                  WHEN '3.3.4.01.001' THEN 3835.65
                                  ELSE 0 END,
           updated_at = CURRENT_TIMESTAMP,
           updated_by = v_user
      FROM plan_cuentas pc
     WHERE pc.id = ad.id_cuenta_contable
       AND ad.id_asiento = v_asiento AND ad.eliminado = false;

    -- 4. Totales de la cabecera
    UPDATE asientos_contables_cabecera
       SET total_debe = 5785.30, total_haber = 5785.30,
           updated_at = CURRENT_TIMESTAMP, updated_by = v_user
     WHERE id = v_asiento AND id_empresa = v_emp;

    -- 5. Verificar que cuadra antes de terminar (si no, se revierte todo)
    IF (SELECT SUM(debe) - SUM(haber) FROM asientos_contables_detalle
         WHERE id_asiento = v_asiento AND eliminado = false) <> 0 THEN
        RAISE EXCEPTION 'El asiento % quedaría descuadrado; no se aplicó nada.', v_asiento;
    END IF;

    -- 6. Auditoría
    SELECT jsonb_build_object(
             'total_debe', ac.total_debe, 'total_haber', ac.total_haber,
             'lineas', (SELECT jsonb_agg(jsonb_build_object('id', ad.id, 'cuenta', pc.codigo, 'debe', ad.debe, 'haber', ad.haber) ORDER BY ad.id)
                          FROM asientos_contables_detalle ad JOIN plan_cuentas pc ON pc.id = ad.id_cuenta_contable
                         WHERE ad.id_asiento = ac.id AND ad.eliminado = false),
             'motivo', 'Cierre 2025 migrado calculado con utilidad 5820.30; la real es 5785.30 (diferencia 35.00)')
      INTO v_despues
    FROM asientos_contables_cabecera ac WHERE ac.id = v_asiento;

    INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
    VALUES (v_user, v_emp, 'Corregir Asiento Cierre 2025 (SQL)', 'asientos_contables_cabecera', v_asiento, v_antes, v_despues, 'pgAdmin', 'SQL manual');

    RAISE NOTICE 'Asiento % corregido: utilidad de cierre 5.785,30.', v_asiento;
END $$;

-- Comprobación (deben salir 4 filas: 5785.30 / 867.80 / 1081.85 / 3835.65):
-- SELECT pc.codigo, pc.nombre, ad.debe, ad.haber
-- FROM asientos_contables_detalle ad JOIN plan_cuentas pc ON pc.id = ad.id_cuenta_contable
-- WHERE ad.id_asiento = 318167 AND ad.eliminado = false ORDER BY ad.id;
