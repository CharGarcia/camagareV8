-- SOLO LECTURA. Empresas y meses en que la Declaración de IVA (F104) pudo sumar valores del
-- Formulario 103 (retenciones de renta), por compartir número de casillero. Cero filas = no se ve
-- ningún caso. declaracion_iva_guardada = SI: esa declaración se guardó y conviene revisarla.
-- Solo ve los periodos del F103 que ya se generaron, en producción.
WITH mezclados AS (
    SELECT c.id_empresa,
           date_trunc('month', c.fecha)::date AS mes,
           string_agg(DISTINCT c.casillero, ', ') AS casilleros,
           SUM(c.valor) AS valor
    FROM casilleros_declaracion_sri c
    WHERE c.formulario = '103'
      AND c.tipo_ambiente = '2'
      AND EXISTS (
          SELECT 1 FROM sri_casilleros_etiquetas t
          WHERE t.eliminado = false
            AND c.casillero IN (t.casillero_bruto, t.casillero_neto, t.casillero_impuesto)
      )
    GROUP BY c.id_empresa, date_trunc('month', c.fecha)
)
SELECT m.id_empresa,
       e.nombre AS empresa,
       e.ruc,
       to_char(m.mes, 'YYYY-MM') AS periodo,
       m.casilleros,
       m.valor AS valor_del_103,
       CASE WHEN EXISTS (
           SELECT 1
           FROM declaracion_iva_cabecera d
           JOIN empresas ed ON ed.id = d.id_empresa
           WHERE left(ed.ruc, 10) = left(e.ruc, 10)
             AND d.eliminado = false
             AND d.tipo_ambiente = '2'
             AND m.mes BETWEEN d.fecha_desde AND d.fecha_hasta
       ) THEN 'SI' ELSE 'NO' END AS declaracion_iva_guardada
FROM mezclados m
JOIN empresas e ON e.id = m.id_empresa
ORDER BY m.mes DESC, e.nombre;
