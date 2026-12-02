-- ============================================================================
-- REPARACIÓN · Roles de pago migrados: el Sueldo no figuraba como "aporta IESS"
-- ----------------------------------------------------------------------------
-- Problema (corregido en el código el 18-09-2026):
--   La migración desde MySQL (MigracionMysqlService::lineaRolMensual) guardaba el
--   rubro «Sueldo» (origen 'sueldo') de los roles MENSUALES con aporta_iess = false.
--   El motor del sistema (RolCalculoService) lo marca true en todo rol mensual,
--   aporte o no el empleado al IESS (eso lo decide el aporte de la línea).
--   Efectos en los meses migrados:
--     · Décimo tercero con base «Solo lo que aporta IESS» (la opción por defecto):
--       el sueldo no entraba al total ganado → el décimo salía corto.
--     · Roles de pago → Ver rol → empleado → pestañas Provisiones y Asiento: la
--       base de 13º, vacaciones, fondos de reserva y desahucio salía sin el sueldo.
--   No cambia totales, neto, aportes al IESS ni la línea «Gasto Sueldos» del
--   asiento (el sueldo se clasifica por su origen, no por esta marca).
--   Las quincenas migradas NO se tocan: el motor tampoco marca la quincena, y
--   el 13º y las provisiones solo leen roles MENSUALES.
--
-- Qué hace este script:
--   Pone aporta_iess = true en los rubros de ingreso «Sueldo» de los roles
--   MENSUALES que insertó la migración (migracion_mysql_map, entidad
--   'roles_pago', vinculado = false), vivos (eliminado = false), de UNA empresa
--   por ejecución. Los roles nativos y los vinculados no se tocan.
--   Deja en log_sistema (accion 'MARCAR_SUELDO_IESS_MIG') una fila por rol con
--   los rubros tocados (id, empleado y valor).
--   NO toca rol_cabecera.updated_at a propósito: el sincronizador de asientos
--   vuelve a contabilizar los roles cuyo updated_at es más nuevo que su asiento.
--   Tampoco toca asientos. Los roles migrados no deberían tener asiento propio
--   (su contabilidad es el histórico migrado): si la columna
--   roles_con_asiento_propio del PASO 1 no es 0, revíselos aparte.
--
-- Toca datos: SÍ (rol_detalle_rubro.aporta_iess) + log_sistema.
-- Idempotente: solo toma rubros que sigan en false (0 filas la segunda vez).
-- Reversible: bloque REVERTIR al final (usa log_sistema).
--
-- Alternativa sin SQL: volver a correr «Roles de pago (mensual)» en
-- Configuración → Migración MySQL hace la misma corrección (sin fila en
-- log_sistema). Requiere que la conexión a la base anterior siga disponible.
--
-- Orden recomendado:
--   1. Desplegar el código corregido. Además de la migración, desde el mismo
--      cambio el décimo tercero deja de sumar los roles ANULADOS (también los
--      migrados con status 0 del sistema anterior, que aquí quedan anulados).
--   2. PASO 1 (solo lectura): qué empresas tienen rubros por corregir.
--   3. PASO 2 (corrección), una vez por empresa: poner su id en «par» y
--      ejecutar el bloque completo, desde su WITH hasta el punto y coma.
--      (Pegar TODO el archivo y F5 ejecutaría también el PASO 2 sin revisar.)
--   4. COMPROBACIÓN.
--   5. PASO 3 (solo lectura): empleados cuyo décimo tercero cambia al
--      recalcular. Recalcular esas declaraciones en Décimo tercero → Calcular
--      (mismo año y base). Los empleados con pago registrado NO se recalculan:
--      su diferencia hay que resolverla aparte.
-- ============================================================================


-- ============================================================================
-- PASO 1 · VISTA PREVIA (solo lectura): rubros «Sueldo» por corregir, por empresa
-- ============================================================================
SELECT rc.id_empresa,
       em.nombre                                              AS empresa,
       COUNT(DISTINCT rc.id)                                  AS roles,
       COUNT(DISTINCT rd.id)                                  AS lineas,
       COUNT(*)                                               AS rubros_a_corregir,
       SUM(rr.valor)                                          AS sueldo_fuera_de_la_base,
       MIN(make_date(rc.periodo_anio, rc.periodo_mes, 1))     AS primer_mes,
       MAX(make_date(rc.periodo_anio, rc.periodo_mes, 1))     AS ultimo_mes,
       COUNT(DISTINCT rc.id) FILTER (WHERE rc.estado = 'anulado')        AS roles_anulados,
       COUNT(DISTINCT rc.id) FILTER (WHERE rc.id_asiento IS NOT NULL)    AS roles_con_asiento_propio
  FROM rol_detalle_rubro rr
  JOIN rol_detalle  rd ON rd.id = rr.id_detalle AND rd.id_empresa = rr.id_empresa
  JOIN rol_cabecera rc ON rc.id = rd.id_rol     AND rc.id_empresa = rd.id_empresa
  LEFT JOIN empresas em ON em.id = rc.id_empresa
 WHERE rc.tipo_rol = 'MENSUAL' AND rc.eliminado = false
   AND rr.tipo = 'ingreso' AND rr.origen = 'sueldo' AND rr.aporta_iess = false
   AND EXISTS (SELECT 1 FROM migracion_mysql_map m
                WHERE m.id_empresa = rc.id_empresa AND m.entidad = 'roles_pago'
                  AND m.id_destino = rc.id AND m.vinculado = false)
 GROUP BY rc.id_empresa, em.nombre
 ORDER BY rc.id_empresa;


-- ============================================================================
-- PASO 2 · CORRECCIÓN (una empresa por ejecución)
-- ============================================================================
WITH par AS (
    SELECT 0 AS id_empresa,   -- << id de la empresa a corregir (con 0 no toca nada)
           2 AS id_usuario    -- << usuario que ejecuta (producción: 2)
),
obj AS (
    SELECT rr.id AS id_rubro, rd.id_empleado, rc.id AS id_rol, rc.id_empresa,
           rc.periodo_mes || '/' || rc.periodo_anio AS periodo, rr.valor
      FROM par
      JOIN rol_cabecera rc      ON rc.id_empresa = par.id_empresa
      JOIN rol_detalle rd       ON rd.id_rol = rc.id AND rd.id_empresa = rc.id_empresa
      JOIN rol_detalle_rubro rr ON rr.id_detalle = rd.id AND rr.id_empresa = rd.id_empresa
     WHERE rc.tipo_rol = 'MENSUAL' AND rc.eliminado = false
       AND rr.tipo = 'ingreso' AND rr.origen = 'sueldo' AND rr.aporta_iess = false
       AND EXISTS (SELECT 1 FROM migracion_mysql_map m
                    WHERE m.id_empresa = rc.id_empresa AND m.entidad = 'roles_pago'
                      AND m.id_destino = rc.id AND m.vinculado = false)
),
upd AS (
    UPDATE rol_detalle_rubro rr
       SET aporta_iess = true
      FROM obj
     WHERE rr.id = obj.id_rubro AND rr.aporta_iess = false
    RETURNING obj.id_rubro, obj.id_empleado, obj.id_rol, obj.id_empresa, obj.periodo, obj.valor
),
aud AS (
    INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro,
                             datos_anteriores, datos_nuevos, ip_usuario, user_agent, created_at)
    SELECT (SELECT id_usuario FROM par), u.id_empresa, 'MARCAR_SUELDO_IESS_MIG', 'rol_cabecera', u.id_rol,
           jsonb_build_object('periodo', u.periodo, 'aporta_iess', false,
               'rubros', jsonb_agg(jsonb_build_object('id', u.id_rubro, 'id_empleado', u.id_empleado, 'valor', u.valor) ORDER BY u.id_rubro)),
           jsonb_build_object('periodo', u.periodo, 'aporta_iess', true,
               'rubros', jsonb_agg(jsonb_build_object('id', u.id_rubro, 'id_empleado', u.id_empleado, 'valor', u.valor) ORDER BY u.id_rubro)),
           NULL, 'SQL 20260918_roles_migrados_sueldo_aporta_iess', now()
      FROM upd u
     GROUP BY u.id_empresa, u.id_rol, u.periodo
    RETURNING id
)
SELECT (SELECT COUNT(*) FROM upd)                    AS rubros_corregidos,
       (SELECT COUNT(DISTINCT id_rol) FROM upd)      AS roles_corregidos,
       (SELECT COUNT(*) FROM aud)                    AS filas_en_log_sistema;


-- ============================================================================
-- COMPROBACIÓN (después del PASO 2)
-- ============================================================================
-- a) El PASO 1 ya no debe listar la empresa corregida.
-- b) Lo corregido por este script, por empresa (acumulado si se corrió varias veces):
-- SELECT ls.id_empresa,
--        COUNT(*)                                             AS roles_corregidos,
--        SUM(jsonb_array_length(ls.datos_nuevos -> 'rubros')) AS rubros_corregidos,
--        MAX(ls.created_at)                                   AS ultima_ejecucion
--   FROM log_sistema ls
--  WHERE ls.accion = 'MARCAR_SUELDO_IESS_MIG'
--  GROUP BY ls.id_empresa
--  ORDER BY ls.id_empresa;


-- ============================================================================
-- PASO 3 · DÉCIMO TERCERO (solo lectura): empleados cuyo total ganado cambia al
-- recalcular con las reglas corregidas: el sueldo de los roles migrados cuenta
-- como «aporta IESS» (aunque el PASO 2 aún no se haya corrido en esa empresa) y
-- los roles anulados ya no suman. Es una estimación: si alguien editó a mano el
-- total ganado, o se regeneraron roles después de calcular, también sale aquí
-- (recalcular pisa ese total). Los «ya pagados» no se recalculan.
-- Requiere antes database/2026-12-02_decimo_tercero_ingresos_fuera_sistema.sql:
-- lo cargado como «Fuera del sistema» se conserva al recalcular y aquí se suma.
-- ============================================================================
SELECT dc.id_empresa, dc.anio, dc.base_calculo, dc.estado AS estado_declaracion,
       dd.identificacion,
       TRIM(dd.apellidos || ' ' || dd.nombres)                AS empleado,
       dd.total_ganado                                        AS total_ganado_guardado,
       ROUND(g.total, 2) + dd.ingresos_fuera_sistema          AS total_ganado_al_recalcular,
       dd.valor                                               AS decimo_guardado,
       CASE WHEN dd.mensualiza OR g.total + dd.ingresos_fuera_sistema <= 0 THEN 0
            ELSE ROUND((g.total + dd.ingresos_fuera_sistema) / 12, 2) END AS decimo_al_recalcular,
       p.pagado                                               AS ya_pagado_no_se_recalcula
  FROM decimo_tercero_cabecera dc
  JOIN decimo_tercero_detalle dd ON dd.id_cabecera = dc.id AND dd.id_empresa = dc.id_empresa
  CROSS JOIN LATERAL (
      -- Mismo cálculo que DecimoTerceroRepository::getTotalGanadoEmpleado()
      SELECT COALESCE(SUM(rr.valor), 0) AS total
        FROM rol_detalle_rubro rr
        JOIN rol_detalle  rd ON rd.id = rr.id_detalle
        JOIN rol_cabecera rc ON rc.id = rd.id_rol
       WHERE rd.id_empleado = dd.id_empleado AND rd.id_empresa = dc.id_empresa
         AND rc.tipo_rol = 'MENSUAL' AND rc.eliminado = false AND rc.estado <> 'anulado'
         AND rr.tipo = 'ingreso' AND rr.origen NOT IN ('decimo', 'fondos')
         AND make_date(rc.periodo_anio, rc.periodo_mes, 1)
             BETWEEN date_trunc('month', dc.fecha_desde) AND date_trunc('month', dc.fecha_hasta)
         AND (dc.base_calculo = 'todos'
              OR rr.aporta_iess = true
              OR (rr.origen = 'sueldo'
                  AND EXISTS (SELECT 1 FROM migracion_mysql_map m
                               WHERE m.id_empresa = rc.id_empresa AND m.entidad = 'roles_pago'
                                 AND m.id_destino = rc.id AND m.vinculado = false)))
  ) g
  CROSS JOIN LATERAL (
      SELECT EXISTS (SELECT 1 FROM egresos_detalle ed
                       JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                      WHERE ed.id_referencia_documento = dd.id AND ed.tipo_documento = 'DECIMO_TERCERO'
                        AND ec.estado <> 'anulado' AND ec.eliminado = false AND ed.eliminado = false) AS pagado
  ) p
 WHERE dc.eliminado = false
   AND ROUND(g.total, 2) + dd.ingresos_fuera_sistema <> dd.total_ganado
 ORDER BY dc.id_empresa, dc.anio, empleado;


-- ============================================================================
-- REVERTIR (solo si hiciera falta; poner el id de la empresa)
-- ============================================================================
-- UPDATE rol_detalle_rubro rr
--    SET aporta_iess = false
--   FROM log_sistema ls
--  CROSS JOIN LATERAL jsonb_array_elements(ls.datos_anteriores -> 'rubros') AS x(r)
--  WHERE ls.accion = 'MARCAR_SUELDO_IESS_MIG'
--    AND ls.id_empresa = 0          -- << id de la empresa
--    AND rr.id = (x.r ->> 'id')::int
--    AND rr.id_empresa = ls.id_empresa;
