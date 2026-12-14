-- =====================================================================================
-- Asientos migrados desde MySQL: montos negativos y Documento Ref. por línea
-- Fecha: 2026-12-13
--
-- QUÉ HACE (solo asientos con modulo_origen = 'migracion'):
--   1. Línea con DEBE negativo  → el monto pasa positivo al HABER (Debe -X ≡ Haber +X).
--      Línea con HABER negativo → el monto pasa positivo al DEBE.
--      El saldo de cada cuenta NO cambia; solo deja de verse "Debe -225,00" en el Mayor.
--      Caso: EGR162380 (egreso 1941) restaba la NC 001-102-000000002 como Debe -225.
--   2. Recalcula total_debe / total_haber de la cabecera de esos asientos.
--   3. En egresos/ingresos migrados, cada línea toma como Documento Ref. el número
--      EEE-PPP-SSSSSS... que nombra su propio detalle (antes todas llevaban el del
--      asiento: factura 007 y NC 002 salían como "001-102-000000008").
--
-- TOCA DATOS: sí (asientos_contables_detalle y asientos_contables_cabecera).
-- RESPALDO: antes de cambiar, copia las líneas afectadas a bk_20261213_asientos_det_migrados.
-- REVERSIBLE: sí, con el bloque comentado "REVERTIR" al final.
-- IDEMPOTENTE: sí; una segunda ejecución no encuentra nada que cambiar.
-- El migrador (MigracionMysqlService) ya aplica el mismo criterio al migrar o re-migrar.
-- Ejecutar todo de una vez en el Query Tool de pgAdmin (F5).
-- =====================================================================================

-- 0) Respaldo de las líneas que se van a tocar (solo la primera vez)
CREATE TABLE IF NOT EXISTS bk_20261213_asientos_det_migrados AS
SELECT d.id, d.id_asiento, d.debe, d.haber, d.documento_referencia
  FROM asientos_contables_detalle d
 WHERE false;

INSERT INTO bk_20261213_asientos_det_migrados (id, id_asiento, debe, haber, documento_referencia)
SELECT d.id, d.id_asiento, d.debe, d.haber, d.documento_referencia
  FROM asientos_contables_detalle d
  JOIN asientos_contables_cabecera c ON c.id = d.id_asiento
 WHERE c.modulo_origen = 'migracion'
   AND d.eliminado = false
   AND (   d.debe < 0
        OR d.haber < 0
        OR (    c.tipo_comprobante IN ('egresos', 'ingresos')
            AND substring(d.referencia_detalle from '\d{3}-\d{3}-\d{6,}') IS NOT NULL
            AND d.documento_referencia IS DISTINCT FROM substring(d.referencia_detalle from '\d{3}-\d{3}-\d{6,}')))
   AND NOT EXISTS (SELECT 1 FROM bk_20261213_asientos_det_migrados b WHERE b.id = d.id);

-- 1) Montos negativos al otro lado
UPDATE asientos_contables_detalle d
   SET haber = d.haber - d.debe,
       debe = 0,
       updated_at = now()
  FROM asientos_contables_cabecera c
 WHERE c.id = d.id_asiento
   AND c.modulo_origen = 'migracion'
   AND d.eliminado = false
   AND d.debe < 0;

UPDATE asientos_contables_detalle d
   SET debe = d.debe - d.haber,
       haber = 0,
       updated_at = now()
  FROM asientos_contables_cabecera c
 WHERE c.id = d.id_asiento
   AND c.modulo_origen = 'migracion'
   AND d.eliminado = false
   AND d.haber < 0;

-- 2) Totales de la cabecera de los asientos tocados
UPDATE asientos_contables_cabecera c
   SET total_debe  = t.debe,
       total_haber = t.haber,
       updated_at  = now()
  FROM (SELECT d.id_asiento, SUM(d.debe) AS debe, SUM(d.haber) AS haber
          FROM asientos_contables_detalle d
         WHERE d.id_asiento IN (SELECT id_asiento FROM bk_20261213_asientos_det_migrados)
           AND d.eliminado = false
         GROUP BY d.id_asiento) t
 WHERE c.id = t.id_asiento;

-- 3) Documento Ref. por línea en egresos/ingresos migrados
UPDATE asientos_contables_detalle d
   SET documento_referencia = substring(d.referencia_detalle from '\d{3}-\d{3}-\d{6,}'),
       updated_at = now()
  FROM asientos_contables_cabecera c
 WHERE c.id = d.id_asiento
   AND c.modulo_origen = 'migracion'
   AND c.tipo_comprobante IN ('egresos', 'ingresos')
   AND d.eliminado = false
   AND substring(d.referencia_detalle from '\d{3}-\d{3}-\d{6,}') IS NOT NULL
   AND d.documento_referencia IS DISTINCT FROM substring(d.referencia_detalle from '\d{3}-\d{3}-\d{6,}');

-- -------------------------------------------------------------------------------------
-- COMPROBACIÓN (ejecutar aparte):
--   a) Deben salir 0 filas:
-- SELECT COUNT(*) FROM asientos_contables_detalle d
--   JOIN asientos_contables_cabecera c ON c.id = d.id_asiento
--  WHERE c.modulo_origen = 'migracion' AND d.eliminado = false AND (d.debe < 0 OR d.haber < 0);
--   b) El caso EGR162380 (id 218258): Debe 225 + 225, Haber 225 (NC) + 225 (banco),
--      cabecera 450 / 450, cada línea con su documento:
-- SELECT d.id, d.debe, d.haber, d.documento_referencia FROM asientos_contables_detalle d
--  WHERE d.id_asiento = 218258 ORDER BY d.id;
--   c) Cuántas líneas se respaldaron/tocaron:
-- SELECT COUNT(*) FROM bk_20261213_asientos_det_migrados;
-- -------------------------------------------------------------------------------------
-- REVERTIR (ejecutar aparte, solo si hiciera falta):
-- UPDATE asientos_contables_detalle d
--    SET debe = b.debe, haber = b.haber, documento_referencia = b.documento_referencia, updated_at = now()
--   FROM bk_20261213_asientos_det_migrados b WHERE b.id = d.id;
-- UPDATE asientos_contables_cabecera c
--    SET total_debe = t.debe, total_haber = t.haber, updated_at = now()
--   FROM (SELECT id_asiento, SUM(debe) AS debe, SUM(haber) AS haber FROM asientos_contables_detalle
--          WHERE eliminado = false AND id_asiento IN (SELECT id_asiento FROM bk_20261213_asientos_det_migrados)
--          GROUP BY id_asiento) t
--  WHERE c.id = t.id_asiento;
-- =====================================================================================
