-- NIIF para las PYMES: 35 resúmenes propios para la biblioteca «Normativa para la IA» (/config/normativa-ia)
-- Generado 20-12-2026 20:23:58 con la misma lógica del formulario (NormativaIaRules + NormativaIaService::trocear).
-- Requiere el SQL de la fase 3 (tabla ia_normativa_documentos). Se puede correr dos veces: omite los títulos que ya existen.
-- Autor del registro: el primer superadministrador activo. Queda registro en log_sistema.

BEGIN;

-- 1. NIIF para las PYMES — Sección 1: Pequeñas y medianas entidades (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 1: Pequeñas y medianas entidades (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 1: Pequeñas y medianas entidades (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 1', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 1: Pequeñas y medianas entidades A quién está dirigida: a las entidades que no tienen obligación pública de rendir cuentas y que publican estados financieros con propósito de información general para usuarios externos (socios que no administran, acreedores, agencias de crédito). Obligación pública de rendir cuentas: la tiene una entidad cuyos instrumentos de deuda o de patrimonio se negocian en un mercado público (bolsa de valores, mercado extrabursátil) o están en proceso de emitirse para ese mercado, o que mantiene activos en calidad de fiduciaria para un amplio grupo de terceros como una de sus actividades principales (bancos, cooperativas de crédito, aseguradoras, intermediarios de valores, fondos de inversión, fondos de pensiones). Esas entidades aplican las NIIF completas. Una entidad con obligación pública de rendir cuentas no$niif$),
        (1, 'Sección 1', $niif$fondos de inversión, fondos de pensiones). Esas entidades aplican las NIIF completas. Una entidad con obligación pública de rendir cuentas no puede declarar que cumple la NIIF para las PYMES aunque la ley local se lo permita. Una subsidiaria cuya controladora usa NIIF completas puede usar la NIIF para las PYMES en sus propios estados financieros si ella misma no tiene obligación pública de rendir cuentas. Aplicación en Ecuador: la Superintendencia de Compañías, Valores y Seguros define qué compañías aplican NIIF completas y cuáles NIIF para las PYMES; el criterio vigente está en el instructivo de la Resolución SCVS-INC-DNCDN-2019-0009 (umbrales de activos, ventas y número de trabajadores, y exclusión de las entidades del mercado de valores, entre otras). Verifique los umbrales en esa resolución. Uso en ajustes: antes de citar una sección, confirmar que la empresa aplica NIIF para las PYMES y no NIIF completas; si aplica NIIF completas, la referencia correcta son las NIC/NIIF.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 1: Pequeñas y medianas entidades (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 2. NIIF para las PYMES — Sección 2: Conceptos y principios generales (resumen) (3 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 2: Conceptos y principios generales (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 3, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 2: Conceptos y principios generales (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 2', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 2: Conceptos y principios generales Objetivo de los estados financieros: dar información útil sobre la situación financiera, el rendimiento y los flujos de efectivo a usuarios que no pueden exigir informes hechos a su medida. Características cualitativas: comprensibilidad, relevancia, materialidad o importancia relativa (una omisión o error es material si puede influir en las decisiones de los usuarios), fiabilidad, esencia sobre forma (se registra la realidad económica, no solo la forma legal), prudencia (sin crear reservas ocultas ni subestimar a propósito), integridad, comparabilidad, oportunidad y equilibrio entre costo y beneficio. Elementos: - Activo: recurso controlado por la entidad, resultado de sucesos pasados, del que se esperan beneficios económicos futuros. - Pasivo: obligación presente surgida de sucesos pasados, cuya$niif$),
        (1, 'Sección 2', $niif$resultado de sucesos pasados, del que se esperan beneficios económicos futuros. - Pasivo: obligación presente surgida de sucesos pasados, cuya liquidación implica una salida de recursos. - Patrimonio: lo que queda de los activos después de restar los pasivos. - Ingresos y gastos: aumentos y disminuciones de beneficios económicos del período. Reconocimiento: una partida se reconoce si es probable que el beneficio económico entre o salga de la entidad y su valor se puede medir con fiabilidad. No reconocer una partida que cumple los criterios no se arregla revelando políticas ni con notas. Base de acumulación (devengo): las transacciones se registran cuando ocurren, no cuando se cobran o pagan. Compensación: no se compensan activos con pasivos ni ingresos con gastos, salvo que una sección lo exija o lo permita. Uso en ajustes: - Todo ajuste debe acercar los estados financieros a la realidad económica (esencia sobre forma) y ser material para justificarse. - Un saldo que no representa un recurso controlado ni una obligación real no cumple las definiciones de activo o pasivo y debe corregirse. - No se compensan saldos de clientes y proveedores para "cuadrar". Tercera edición (2025): la$niif$),
        (2, 'Sección 2', $niif$las definiciones de activo o pasivo y debe corregirse. - No se compensan saldos de clientes y proveedores para "cuadrar". Tercera edición (2025): la sección pasa a llamarse «Conceptos y Principios Fundamentales», actualiza los conceptos según el Marco Conceptual de 2018, y la medición del valor razonable se trata en la nueva Sección 12.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 2: Conceptos y principios generales (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":3}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 3. NIIF para las PYMES — Sección 3: Presentación de estados financieros (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 3: Presentación de estados financieros (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 3: Presentación de estados financieros (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 3', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 3: Presentación de estados financieros Presentación razonable: los estados financieros muestran fielmente los efectos de las transacciones aplicando la NIIF para las PYMES, con información adicional en notas cuando haga falta. Declaración de cumplimiento: la entidad que cumple la norma lo declara en las notas de forma explícita y sin reservas. No puede hacerlo si no cumple todos sus requerimientos. Negocio en marcha: la gerencia evalúa si la entidad seguirá operando al menos los doce meses siguientes al cierre. Si hay incertidumbres importantes, las revela; si la entidad no es un negocio en marcha, cambia la base de preparación. Frecuencia y comparativos: se presentan al menos una vez al año, con la información del período anterior para todos los importes, salvo que una sección permita otra cosa. Uniformidad: la presentación y la$niif$),
        (1, 'Sección 3', $niif$al año, con la información del período anterior para todos los importes, salvo que una sección permita otra cosa. Uniformidad: la presentación y la clasificación se mantienen de un período a otro. Si se cambian, se reclasifican también las cifras comparativas y se revela el cambio. Juego completo: estado de situación financiera; estado del resultado integral (en un solo estado o en dos); estado de cambios en el patrimonio; estado de flujos de efectivo; y notas. Si los únicos cambios del patrimonio provienen del resultado, dividendos, correcciones de errores y cambios de políticas, puede presentarse un estado de resultados y ganancias acumuladas en lugar del estado del resultado integral y del de cambios en el patrimonio. Uso en ajustes: - Una reclasificación entre rubros obliga a reclasificar también el comparativo. - Un ajuste no debe romper la uniformidad de la presentación sin revelarlo.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 3: Presentación de estados financieros (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 4. NIIF para las PYMES — Sección 4: Estado de situación financiera (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 4: Estado de situación financiera (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 4: Estado de situación financiera (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 4', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 4: Estado de situación financiera Contenido mínimo: efectivo y equivalentes; cuentas por cobrar comerciales y otras; activos financieros; inventarios; propiedades, planta y equipo; propiedades de inversión; activos intangibles; activos biológicos; inversiones en asociadas y negocios conjuntos; cuentas por pagar comerciales y otras; pasivos financieros; activos y pasivos por impuestos corrientes; impuestos diferidos; provisiones; participaciones no controladoras; y patrimonio atribuible a los propietarios. Corriente y no corriente: se separan, salvo que una presentación por orden de liquidez sea más fiable. - Un activo es corriente si se espera realizar o consumir en el ciclo normal de operación, se mantiene para negociar o se realizará dentro de los doce meses siguientes al cierre (también el efectivo no restringido). - Un pasivo es$niif$),
        (1, 'Sección 4', $niif$se mantiene para negociar o se realizará dentro de los doce meses siguientes al cierre (también el efectivo no restringido). - Un pasivo es corriente si se liquidará en el ciclo normal, vence dentro de los doce meses siguientes o la entidad no tiene un derecho incondicional a aplazar su pago más de doce meses. - Los activos y pasivos por impuestos diferidos no se clasifican como corrientes. Revelaciones del patrimonio: acciones o participaciones autorizadas, emitidas y pagadas, su valor nominal, y una descripción de cada reserva. Uso en ajustes: - Reclasificar a corto plazo la porción de una deuda de largo plazo que vence en los próximos doce meses. - Saldos deudores en cuentas de pasivo (por ejemplo anticipos a proveedores dentro de cuentas por pagar) o acreedores en cuentas de activo (anticipos de clientes dentro de cuentas por cobrar) se reclasifican al rubro que corresponde. - No se compensan cuentas por cobrar y por pagar del mismo tercero si no hay derecho legal de compensación. - En Ecuador, el formulario de la Superintendencia de Compañías exige estos rubros con su código.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 4: Estado de situación financiera (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 5. NIIF para las PYMES — Sección 5: Estado del resultado integral y estado de resultados (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 5: Estado del resultado integral y estado de resultados (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 5: Estado del resultado integral y estado de resultados (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 5', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 5: Estado del resultado integral y estado de resultados Formas de presentarlo: un único estado del resultado integral, o dos estados (un estado de resultados, y otro que parte del resultado y agrega el otro resultado integral). Partidas mínimas: ingresos de actividades ordinarias; costos financieros; participación en asociadas y negocios conjuntos; gasto por impuestos; resultado de operaciones discontinuadas; resultado del período; partidas del otro resultado integral; y resultado integral total. Otro resultado integral (ORI) en una PYME: solo pocas partidas, entre ellas ciertas diferencias de cambio por negocios en el extranjero, las ganancias y pérdidas actuariales cuando la entidad elige reconocerlas en ORI, algunos cambios de valor razonable de instrumentos de cobertura y el superávit por revaluación de propiedades, planta y$niif$),
        (1, 'Sección 5', $niif$elige reconocerlas en ORI, algunos cambios de valor razonable de instrumentos de cobertura y el superávit por revaluación de propiedades, planta y equipo. Desglose de gastos: por naturaleza (depreciación, materiales, sueldos) o por función (costo de ventas, administración, distribución). Si se presenta por función, se revela la naturaleza de algunos gastos, como la depreciación y los beneficios a empleados. No se presentan partidas como "extraordinarias". Las correcciones de errores de períodos anteriores y los cambios de políticas contables se reconocen de forma retroactiva en el patrimonio, no en el resultado del período actual (Sección 10). Uso en ajustes: - Un ajuste no debe llevar a resultados del período un error de años anteriores. - No se registra en ORI una partida que la norma manda al resultado. - En Ecuador, la participación de trabajadores (15% de la utilidad) y el impuesto a la renta se presentan antes del resultado neto del ejercicio.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 5: Estado del resultado integral y estado de resultados (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 6. NIIF para las PYMES — Sección 6: Estado de cambios en el patrimonio y estado de resultados y ganancias acumuladas (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 6: Estado de cambios en el patrimonio y estado de resultados y ganancias acumuladas (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 6: Estado de cambios en el patrimonio y estado de resultados y ganancias acumuladas (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 6', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 6: Estado de cambios en el patrimonio y estado de resultados y ganancias acumuladas Contenido: para cada componente del patrimonio (capital, reservas, resultados acumulados, otro resultado integral) se concilia el saldo inicial con el final, separando: - el resultado del período; - el otro resultado integral; - las transacciones con los propietarios (aportes, distribuciones y dividendos, cambios de participación); - los efectos de aplicar retroactivamente políticas contables o de reexpresar por corrección de errores. El saldo inicial de cada componente debe coincidir con el saldo final del período anterior. Si se corrige un error de un período anterior, el ajuste se muestra como reexpresión del saldo inicial, no como movimiento del período. Alternativa simplificada: el estado de resultados y ganancias acumuladas puede usarse cuando$niif$),
        (1, 'Sección 6', $niif$del saldo inicial, no como movimiento del período. Alternativa simplificada: el estado de resultados y ganancias acumuladas puede usarse cuando los únicos cambios del patrimonio provienen del resultado, de dividendos, de correcciones de errores de períodos anteriores y de cambios de políticas contables. Uso en ajustes: - Si la apertura del ejercicio no coincide con el cierre anterior, la causa suele ser un asiento registrado en el período cerrado después de presentar los estados, o un asiento de apertura mal armado; la diferencia se explica y se corrige como reexpresión. - En Ecuador, la reserva legal se apropia de las utilidades según la Ley de Compañías: las sociedades anónimas al menos el 10% hasta llegar al 50% del capital; las compañías limitadas al menos el 5% hasta el 20% del capital. - Los movimientos de capital y reservas requieren acta de junta o escritura como soporte.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 6: Estado de cambios en el patrimonio y estado de resultados y ganancias acumuladas (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 7. NIIF para las PYMES — Sección 7: Estado de flujos de efectivo (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 7: Estado de flujos de efectivo (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 7: Estado de flujos de efectivo (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 7', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 7: Estado de flujos de efectivo Efectivo y equivalentes: el efectivo en caja y bancos y las inversiones a corto plazo de gran liquidez, fáciles de convertir en importes conocidos y con un riesgo poco importante de cambio de valor (normalmente con vencimiento de tres meses o menos desde que se adquieren). Los sobregiros bancarios exigibles a la vista que forman parte de la gestión del efectivo pueden incluirse restando. Clasificación de los flujos: - Operación: las actividades principales que producen ingresos y otras que no son de inversión ni de financiación. - Inversión: compra y venta de activos a largo plazo y de otras inversiones no incluidas en los equivalentes. - Financiación: cambios en el capital aportado y en los préstamos. Los intereses y dividendos se clasifican de forma uniforme de un período a otro. El impuesto a las$niif$),
        (1, 'Sección 7', $niif$cambios en el capital aportado y en los préstamos. Los intereses y dividendos se clasifican de forma uniforme de un período a otro. El impuesto a las ganancias va en operación, salvo que se identifique con inversión o financiación. Métodos para operación: - Indirecto: parte del resultado y lo ajusta por las partidas que no son efectivo (depreciaciones, provisiones, ganancias o pérdidas no realizadas) y por los cambios en inventarios, cuentas por cobrar y cuentas por pagar. - Directo: muestra los cobros y pagos brutos. Las transacciones que no mueven efectivo (comprar un activo con deuda, convertir deuda en capital) no se incluyen y se revelan. Se concilia el efectivo y sus equivalentes del flujo con las partidas del estado de situación financiera. Uso en ajustes: - Si el efectivo final del flujo no coincide con la suma de las cuentas de efectivo del balance, falta clasificar una cuenta como efectivo, hay una mal clasificada o hay movimientos sin rubro de flujo. - El método directo y el indirecto deben dar el mismo flujo de operación. - El efectivo inicial debe coincidir con el efectivo final del período anterior.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 7: Estado de flujos de efectivo (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 8. NIIF para las PYMES — Sección 8: Notas a los estados financieros (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 8: Notas a los estados financieros (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 8: Notas a los estados financieros (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 8', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 8: Notas a los estados financieros Contenido: las notas dan información adicional a la de los estados: describen las partidas, las desagregan y explican las que no cumplen las condiciones para reconocerse. Deben incluir: - la base de preparación y las políticas contables específicas usadas; - la información que exige cada sección de la norma y que no está en los estados; - la información adicional que sea relevante para entender cualquiera de los estados. Estructura: se presentan de forma sistemática, con referencia cruzada desde cada partida de los estados a su nota. El orden habitual es: declaración de cumplimiento con la NIIF para las PYMES; resumen de políticas contables importantes; información de apoyo de las partidas en el mismo orden de los estados; y otras revelaciones. Juicios y estimaciones: se revelan los juicios de la$niif$),
        (1, 'Sección 8', $niif$información de apoyo de las partidas en el mismo orden de los estados; y otras revelaciones. Juicios y estimaciones: se revelan los juicios de la gerencia, distintos de las estimaciones, que más afectan los importes reconocidos; y los supuestos clave sobre el futuro y otras fuentes de incertidumbre que tienen un riesgo importante de causar ajustes materiales en el período siguiente. Uso en ajustes: - Toda corrección de error de períodos anteriores, cambio de política o cambio importante de estimación requiere su revelación en notas (Sección 10). - Un ajuste no reemplaza a la nota ni la nota reemplaza al ajuste: si una partida cumple las condiciones para reconocerse, revelarla no basta. - En Ecuador, las notas forman parte del juego de estados financieros que se presentan a la Superintendencia de Compañías.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 8: Notas a los estados financieros (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 9. NIIF para las PYMES — Sección 9: Estados financieros consolidados y separados (resumen) (3 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 9: Estados financieros consolidados y separados (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 3, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 9: Estados financieros consolidados y separados (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 9', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 9: Estados financieros consolidados y separados Obligación de consolidar: una controladora presenta estados consolidados que incluyen todas sus subsidiarias, salvo excepciones (por ejemplo, si ella misma es subsidiaria y su controladora última publica estados consolidados con NIIF, o si la subsidiaria se adquirió para venderla dentro de un año). Control (edición 2015): el poder de dirigir las políticas financieras y de operación de otra entidad para obtener beneficios de sus actividades. Se presume cuando la controladora posee, directa o indirectamente, más de la mitad del poder de voto, y puede existir con menos por acuerdos, poder para nombrar a la mayoría del directorio u otras vías. Procedimiento: se suman línea por línea los activos, pasivos, patrimonio, ingresos, gastos y flujos; se eliminan la inversión de la controladora y su$niif$),
        (1, 'Sección 9', $niif$Procedimiento: se suman línea por línea los activos, pasivos, patrimonio, ingresos, gastos y flujos; se eliminan la inversión de la controladora y su parte del patrimonio de cada subsidiaria; se eliminan totalmente los saldos, transacciones, ingresos y gastos entre entidades del grupo y las ganancias no realizadas entre ellas; se presenta por separado la participación no controladora. Todas las entidades usan la misma fecha de cierre y políticas uniformes. Estados separados: si la entidad los presenta, mide sus inversiones en subsidiarias, asociadas y negocios conjuntos al costo menos deterioro, al valor razonable con cambios en resultados o con el método de la participación, aplicando la misma política a cada categoría. Uso en ajustes: - Los saldos entre compañías del grupo (cuentas por cobrar y por pagar, ventas y compras) deben coincidir entre ambas partes para poder eliminarse; una diferencia indica partidas en tránsito o registros faltantes. - En CaMaGaRe, el consolidado por RUC de varios establecimientos de una misma compañía no es una consolidación de grupo: es la suma de la misma entidad, y los saldos entre establecimientos deben quedar en cero. Tercera edición (2025):$niif$),
        (2, 'Sección 9', $niif$no es una consolidación de grupo: es la suma de la misma entidad, y los saldos entre establecimientos deben quedar en cero. Tercera edición (2025): adopta el modelo de control de la NIIF 10 (poder sobre la participada, exposición a rendimientos variables y capacidad de usar el poder para influir en esos rendimientos).$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 9: Estados financieros consolidados y separados (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":3}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 10. NIIF para las PYMES — Sección 10: Políticas contables, estimaciones y errores (resumen) (3 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 10: Políticas contables, estimaciones y errores (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 3, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 10: Políticas contables, estimaciones y errores (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 10', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 10: Políticas contables, estimaciones y errores Políticas contables: son los principios y prácticas que la entidad aplica al preparar sus estados financieros. Si la norma trata la transacción, se aplica la norma. Si no la trata, la gerencia usa su juicio para obtener información relevante y fiable, mirando primero las secciones que tratan temas parecidos y luego los conceptos de la Sección 2; también puede apoyarse en las NIIF completas. Uniformidad: las políticas se aplican igual a transacciones similares. Solo se cambian si la norma lo exige o si el cambio da información más fiable y relevante. Un cambio voluntario de política se aplica de forma retroactiva, como si siempre se hubiera aplicado, salvo que sea impracticable determinar sus efectos. Cambios en estimaciones contables (vida útil, valor residual, provisión para cuentas$niif$),
        (1, 'Sección 2', $niif$aplicado, salvo que sea impracticable determinar sus efectos. Cambios en estimaciones contables (vida útil, valor residual, provisión para cuentas incobrables, otras provisiones, valor neto realizable de inventarios): se aplican de forma prospectiva, afectando el período del cambio y los siguientes. No se reexpresan períodos anteriores. Errores de períodos anteriores: omisiones o inexactitudes en estados financieros ya emitidos por no usar, o usar mal, información fiable que estaba disponible (errores aritméticos, mala aplicación de políticas, descuidos, interpretación incorrecta de hechos, fraudes). Los errores materiales se corrigen de forma retroactiva en los primeros estados financieros que se preparan después de descubrirlos: se reexpresa la información comparativa del período en que ocurrió o, si ocurrió antes del período más antiguo presentado, se reexpresan los saldos iniciales de activos, pasivos y patrimonio (normalmente contra resultados acumulados). Si es impracticable, se corrige desde el período más antiguo en que sea practicable. Se revela la naturaleza del error y el importe corregido en cada partida. Uso en ajustes: - Distinguir corregir un error (retroactivo,$niif$),
        (2, 'Sección 2', $niif$practicable. Se revela la naturaleza del error y el importe corregido en cada partida. Uso en ajustes: - Distinguir corregir un error (retroactivo, contra resultados acumulados) de cambiar una estimación (prospectivo, contra resultados del período). - Un error de un ejercicio cuyo impuesto a la renta ya se declaró no se registra en ese ejercicio cerrado: se corrige en el período actual contra resultados acumulados, y el efecto tributario se evalúa con una declaración sustitutiva cuando corresponda. - Un error inmaterial puede corregirse en el período actual.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 10: Políticas contables, estimaciones y errores (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":3}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 11. NIIF para las PYMES — Sección 11: Instrumentos financieros básicos (resumen) (3 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 11: Instrumentos financieros básicos (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 3, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 11: Instrumentos financieros básicos (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 11', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 11: Instrumentos financieros básicos Alcance: efectivo; depósitos; cuentas, pagarés y préstamos por cobrar y por pagar; bonos e instrumentos de deuda simples; inversiones en acciones sin opción de venta. La entidad puede elegir aplicar en su lugar los requerimientos de reconocimiento y medición de las NIIF completas para instrumentos financieros. Medición inicial: al precio de la transacción (incluidos los costos de transacción, salvo los que se miden a valor razonable con cambios en resultados). Si el acuerdo es en realidad una financiación (plazo de pago más largo que el normal sin intereses o con tasa fuera de mercado), se mide al valor presente de los pagos futuros descontados a una tasa de mercado. Medición posterior: - Instrumentos de deuda: costo amortizado con el método del interés efectivo. Las partidas corrientes sin$niif$),
        (1, 'Sección 11', $niif$a una tasa de mercado. Medición posterior: - Instrumentos de deuda: costo amortizado con el método del interés efectivo. Las partidas corrientes sin interés se miden al importe no descontado que se espera cobrar o pagar. - Inversiones en acciones: a valor razonable con cambios en resultados si cotizan o su valor razonable se mide con fiabilidad; si no, al costo menos deterioro. Deterioro: al cierre se evalúa si hay evidencia objetiva de deterioro (dificultades financieras importantes del deudor, incumplimientos o mora en los pagos, probabilidad de quiebra o reorganización). Si existe, la pérdida va a resultados (para cuentas por cobrar, contra una provisión). Si la pérdida disminuye después, se revierte sin superar lo que habría sido el costo amortizado sin deterioro. Baja en cuentas: un activo financiero se da de baja cuando expiran o se liquidan los derechos sobre sus flujos, o cuando se transfieren sustancialmente sus riesgos y ventajas. Un pasivo financiero, cuando se extingue (pagado, cancelado o expirado). Uso en ajustes: - Saldos antiguos de clientes o proveedores sin movimiento requieren evaluar deterioro o baja. - Un castigo de cuentas por cobrar necesita evidencia de la$niif$),
        (2, 'Sección 11', $niif$antiguos de clientes o proveedores sin movimiento requieren evaluar deterioro o baja. - Un castigo de cuentas por cobrar necesita evidencia de la incobrabilidad. - En Ecuador, la deducibilidad tributaria de la provisión y de los castigos de cuentas incobrables tiene límites y requisitos propios en la LRTI y su Reglamento, distintos del criterio contable. Tercera edición (2025): une los instrumentos financieros básicos y los demás en una sola Sección 11 «Instrumentos Financieros» (Parte I básicos, Parte II otros y coberturas) y mantiene el modelo de deterioro por evidencia objetiva (pérdida incurrida), sin pérdidas crediticias esperadas.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 11: Instrumentos financieros básicos (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":3}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 12. NIIF para las PYMES — Sección 12: Otros temas relacionados con los instrumentos financieros (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 12: Otros temas relacionados con los instrumentos financieros (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 12: Otros temas relacionados con los instrumentos financieros (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 12', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 12: Otros temas relacionados con los instrumentos financieros Alcance: los instrumentos financieros más complejos que no entran en la Sección 11, por ejemplo derivados (opciones, futuros, contratos a término, permutas de tasas de interés), instrumentos con rendimientos ligados a precios de materias primas o a índices, y la contabilidad de coberturas. Medición: estos instrumentos se reconocen inicialmente a su valor razonable (normalmente el precio de la transacción) y se miden después al valor razonable, con los cambios en resultados. Si no se puede medir con fiabilidad el valor razonable de ciertos instrumentos de patrimonio sin cotización, se miden al costo menos deterioro. Contabilidad de coberturas: es opcional y solo para riesgos específicos (tasa de interés, tipo de cambio, precio de materias primas, inversión neta en un$niif$),
        (1, 'Sección 11', $niif$de coberturas: es opcional y solo para riesgos específicos (tasa de interés, tipo de cambio, precio de materias primas, inversión neta en un negocio en el extranjero). Requiere documentar la relación de cobertura, que el riesgo cubierto y el instrumento estén claramente identificados y que se espere que la cobertura sea altamente eficaz. Cuando se cumplen las condiciones, la ganancia o pérdida del instrumento de cobertura se reconoce de forma que compense la de la partida cubierta (en resultados o, en algunas coberturas de flujos de efectivo, en el otro resultado integral hasta que la partida cubierta afecte resultados). Uso en ajustes: - Un derivado vigente al cierre (por ejemplo un contrato de cambio de divisas o un swap de tasa con el banco) debe reconocerse a valor razonable; no basta con registrar los pagos. - La mayoría de PYMES ecuatorianas no tiene estos instrumentos; si aparecen, la IA debe pedir el contrato y la valoración al banco. Tercera edición (2025): estos temas pasan a la Parte II de la Sección 11 «Instrumentos Financieros», y la Sección 12 se convierte en «Medición del Valor Razonable», basada en la NIIF 13.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 12: Otros temas relacionados con los instrumentos financieros (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 13. NIIF para las PYMES — Sección 13: Inventarios (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 13: Inventarios (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 13: Inventarios (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 13', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 13: Inventarios Medición: al menor entre el costo y el precio de venta estimado menos los costos de terminación y venta. Costo: - Compra: precio, aranceles e impuestos no recuperables (el IVA que se recupera como crédito tributario no forma parte del costo), transporte y manejo, menos descuentos y rebajas. - Transformación: mano de obra directa y costos indirectos fijos y variables. Los indirectos fijos se distribuyen según la capacidad normal de producción; los desperdicios anormales van a gasto. - No forman parte del costo: almacenamiento posterior (salvo que sea necesario en la producción), gastos administrativos que no contribuyen a dar condición y ubicación al inventario, y costos de venta. Fórmulas de costo: identificación específica para partidas no intercambiables; para las demás, primera entrada primera salida (FIFO) o costo$niif$),
        (1, 'Sección 13', $niif$venta. Fórmulas de costo: identificación específica para partidas no intercambiables; para las demás, primera entrada primera salida (FIFO) o costo promedio ponderado. No se permite último en entrar primero en salir (LIFO). La misma fórmula se usa para inventarios de naturaleza y uso parecidos. Deterioro: si el inventario está dañado, obsoleto o su precio de venta bajó, se reduce a su precio de venta menos los costos de terminación y venta; la pérdida va a resultados y se revierte si cambian las circunstancias. Gasto: el costo del inventario vendido se reconoce como costo de ventas en el mismo período en que se reconoce el ingreso. Uso en ajustes: - El saldo contable de inventarios debe coincidir con el kardex valorizado. - Faltantes o sobrantes de una toma física se reconocen en resultados con su acta. - Productos vendidos sin costo registrado indican costo de ventas omitido. - En Ecuador, la deducibilidad de bajas por obsolescencia, daño o destrucción tiene requisitos tributarios propios en el Reglamento de la LRTI.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 13: Inventarios (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 14. NIIF para las PYMES — Sección 14: Inversiones en asociadas (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 14: Inversiones en asociadas (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 14: Inversiones en asociadas (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 14', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 14: Inversiones en asociadas Qué es una asociada: una entidad sobre la que el inversor tiene influencia significativa y que no es subsidiaria ni negocio conjunto. Influencia significativa es el poder de participar en las decisiones de política financiera y de operación, sin llegar a controlarlas. Se presume si el inversor tiene, directa o indirectamente, el 20% o más del poder de voto, y se presume que no la tiene con menos del 20%, salvo que se demuestre lo contrario. Medición: el inversor elige una política para todas sus asociadas: - Modelo del costo: costo menos deterioro acumulado; los dividendos recibidos se reconocen como ingreso. No se permite para asociadas con precio de cotización publicado, que van a valor razonable. - Método de la participación: se reconoce al costo y se ajusta por la parte del inversor en los resultados$niif$),
        (1, 'Sección 14', $niif$publicado, que van a valor razonable. - Método de la participación: se reconoce al costo y se ajusta por la parte del inversor en los resultados y en el otro resultado integral de la asociada; los dividendos recibidos reducen el valor de la inversión. - Modelo del valor razonable: a valor razonable con cambios en resultados; si medirlo implica un costo o esfuerzo desproporcionado, se usa el modelo del costo. Uso en ajustes: - Una inversión del 20% al 50% en otra compañía registrada como simple cuenta por cobrar, o sin reconocer la participación en sus resultados cuando la política es el método de la participación, debe corregirse. - Los dividendos recibidos no se registran como ingreso si se aplica el método de la participación. - En Ecuador, la tributación de los dividendos y de las utilidades de asociadas tiene reglas propias en la LRTI y su Reglamento.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 14: Inversiones en asociadas (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 15. NIIF para las PYMES — Sección 15: Inversiones en negocios conjuntos (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 15: Inversiones en negocios conjuntos (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 15: Inversiones en negocios conjuntos (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 15', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 15: Inversiones en negocios conjuntos Qué es: un acuerdo contractual por el que dos o más partes emprenden una actividad económica sometida a control conjunto, es decir, las decisiones estratégicas financieras y de operación requieren el consentimiento unánime de las partes que comparten el control. Tres formas (edición 2015): - Operaciones controladas de forma conjunta: cada partícipe usa sus propios activos e incurre en sus propios gastos y pasivos; reconoce los activos que controla, los pasivos y gastos en que incurre y su parte de los ingresos. - Activos controlados de forma conjunta: cada partícipe reconoce su parte de los activos conjuntos, de los pasivos, ingresos y gastos. - Entidades controladas de forma conjunta: se crea una sociedad u otra entidad; el partícipe elige para todas el modelo del costo, el método de la$niif$),
        (1, 'Sección 14', $niif$- Entidades controladas de forma conjunta: se crea una sociedad u otra entidad; el partícipe elige para todas el modelo del costo, el método de la participación o el modelo del valor razonable, con las mismas reglas que las asociadas (Sección 14). Transacciones con el negocio conjunto: si el partícipe le vende o aporta activos, reconoce solo la parte de la ganancia o pérdida que corresponde a los otros partícipes; si la transacción muestra un deterioro, reconoce toda la pérdida. Uso en ajustes: - En Ecuador son comunes los consorcios y las asociaciones para contratos de obra o servicios: cada partícipe debe reconocer su parte de los activos, pasivos, ingresos y gastos del consorcio según la forma del acuerdo. - Los aportes y anticipos entre el partícipe y el consorcio deben conciliarse con los registros del consorcio. - Los consorcios tienen obligaciones tributarias propias (RUC, declaraciones) definidas en la LRTI y su Reglamento. Tercera edición (2025): actualiza la terminología y la clasificación de los acuerdos conjuntos en línea con la NIIF 11 (operaciones conjuntas y negocios conjuntos).$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 15: Inversiones en negocios conjuntos (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 16. NIIF para las PYMES — Sección 16: Propiedades de inversión (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 16: Propiedades de inversión (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 16: Propiedades de inversión (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 16', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 16: Propiedades de inversión Qué son: terrenos o edificios (o partes de ellos) que el dueño, o el arrendatario en un arrendamiento financiero, mantiene para obtener rentas, plusvalía o ambas, y no para usarlos en la producción o el suministro de bienes o servicios, con fines administrativos ni para venderlos en el curso normal de las operaciones. Propiedades de uso mixto: se separan entre propiedad de inversión y propiedades, planta y equipo. Si el valor razonable de la parte de inversión no se puede medir con fiabilidad sin costo o esfuerzo desproporcionado, toda la propiedad se contabiliza como propiedades, planta y equipo (Sección 17). Medición: - Inicial: al costo (precio de compra y gastos directamente atribuibles, como honorarios legales, impuestos por la transferencia y otros costos de la transacción). - Posterior: al valor$niif$),
        (1, 'Sección 17', $niif$y gastos directamente atribuibles, como honorarios legales, impuestos por la transferencia y otros costos de la transacción). - Posterior: al valor razonable en cada cierre, con los cambios en resultados, si se puede medir con fiabilidad sin costo o esfuerzo desproporcionado. Si no, se contabiliza como propiedades, planta y equipo con el modelo del costo, hasta que se pueda medir el valor razonable. Transferencias: una propiedad pasa a o desde propiedades de inversión solo cuando cambia su uso o cuando deja de poder medirse con fiabilidad su valor razonable. Uso en ajustes: - Un local o terreno arrendado a terceros registrado como activo fijo de uso propio y depreciado puede requerir reclasificarse a propiedad de inversión y medirse a valor razonable con un avalúo. - Los cambios de valor razonable van a resultados, no al otro resultado integral. - En Ecuador, las ganancias por medición a valor razonable no realizadas suelen tener un tratamiento tributario distinto (diferencias temporarias, Sección 29).$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 16: Propiedades de inversión (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 17. NIIF para las PYMES — Sección 17: Propiedades, planta y equipo (resumen) (3 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 17: Propiedades, planta y equipo (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 3, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 17: Propiedades, planta y equipo (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 17', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 17: Propiedades, planta y equipo Qué son: activos tangibles que se usan en la producción o el suministro de bienes y servicios, para arrendar a terceros o con fines administrativos, y que se espera usar más de un período. Los repuestos importantes y el equipo de mantenimiento permanente son propiedades, planta y equipo si se usan más de un período. Terrenos y edificios se contabilizan por separado aunque se compren juntos. Medición inicial (costo): precio de compra con aranceles e impuestos no recuperables, menos descuentos; costos directamente atribuibles para dejar el activo en el lugar y las condiciones de uso; y la estimación inicial de los costos de desmantelamiento o rehabilitación del lugar. No forman parte del costo los gastos de apertura, publicidad, capacitación ni administración general. Si el pago se aplaza más de lo$niif$),
        (1, 'Sección 17', $niif$del lugar. No forman parte del costo los gastos de apertura, publicidad, capacitación ni administración general. Si el pago se aplaza más de lo normal, el costo es el valor presente. Medición posterior: modelo del costo (costo menos depreciación y deterioro acumulados) o, desde la edición 2015, modelo de revaluación (valor razonable menos depreciación y deterioro posteriores; el aumento va al otro resultado integral como superávit por revaluación, salvo que revierta una disminución anterior reconocida en resultados). Depreciación: - El importe depreciable (costo menos valor residual) se distribuye de forma sistemática durante la vida útil, desde que el activo está disponible para su uso. - Los componentes importantes con patrones de consumo distintos se deprecian por separado. - Los terrenos no se deprecian. - Si cambian el valor residual, la vida útil o el patrón de consumo, se ajustan como cambio de estimación (prospectivo, Sección 10). - El mantenimiento diario va a gasto. Baja: al venderlo o cuando no se esperan beneficios de su uso o venta. La ganancia o pérdida va a resultados y no es ingreso de actividades ordinarias. Uso en ajustes: - Un activo totalmente depreciado que$niif$),
        (2, 'Sección 10', $niif$uso o venta. La ganancia o pérdida va a resultados y no es ingreso de actividades ordinarias. Uso en ajustes: - Un activo totalmente depreciado que sigue en uso no se reactiva con depreciación negativa: se revisa su vida útil hacia adelante. - La depreciación acumulada no puede superar el costo. - En Ecuador, el Reglamento de la LRTI fija porcentajes máximos de depreciación deducible (por ejemplo inmuebles 5%, instalaciones, maquinaria y muebles 10%, vehículos 20%, equipos de cómputo y software 33%); la diferencia con la depreciación contable puede ser una diferencia temporaria (Sección 29).$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 17: Propiedades, planta y equipo (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":3}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 18. NIIF para las PYMES — Sección 18: Activos intangibles distintos de la plusvalía (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 18: Activos intangibles distintos de la plusvalía (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 18: Activos intangibles distintos de la plusvalía (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 18', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 18: Activos intangibles distintos de la plusvalía Qué es un intangible: un activo identificable, no monetario y sin apariencia física. Es identificable si se puede separar de la entidad (vender, licenciar, arrendar) o si surge de derechos contractuales o legales (licencias de software, marcas adquiridas, patentes, concesiones, derechos de uso). Reconocimiento: si es probable que genere beneficios económicos futuros, su costo se puede medir con fiabilidad y no proviene de desembolsos internos. Lo que no se reconoce como activo (va a gasto): los desembolsos internos en investigación y desarrollo (en la edición 2015 todo el gasto de investigación y desarrollo interno va a resultados); marcas, listas de clientes y similares generados internamente; gastos de puesta en marcha, capacitación, publicidad y reubicación; y la plusvalía generada$niif$),
        (1, 'Sección 18', $niif$listas de clientes y similares generados internamente; gastos de puesta en marcha, capacitación, publicidad y reubicación; y la plusvalía generada internamente. Medición: al costo menos amortización y deterioro acumulados. Amortización: todos los intangibles tienen vida útil finita. Se amortizan de forma sistemática durante su vida útil, desde que están disponibles para su uso, normalmente con método lineal y valor residual cero. Si la vida útil no se puede estimar con fiabilidad, se determina con la mejor estimación de la gerencia sin superar diez años. Un cambio de vida útil o método es un cambio de estimación (prospectivo). Uso en ajustes: - Gastos de publicidad, capacitación o desarrollo interno activados como intangibles deben pasarse a gasto (si son de un período anterior, como corrección de error, Sección 10). - Licencias de software adquiridas registradas como gasto completo pueden requerir activarse y amortizarse si son materiales. - En Ecuador, el Reglamento de la LRTI fija reglas propias para la amortización deducible de intangibles.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 18: Activos intangibles distintos de la plusvalía (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 19. NIIF para las PYMES — Sección 19: Combinaciones de negocios y plusvalía (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 19: Combinaciones de negocios y plusvalía (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 19: Combinaciones de negocios y plusvalía (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 19', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 19: Combinaciones de negocios y plusvalía Qué es: la unión de entidades o negocios separados en una sola entidad que informa, normalmente cuando una adquiere el control de otra o de un negocio (compra de acciones, compra de activos netos que forman un negocio, fusión). Método de adquisición: 1. Identificar a la adquirente (la que obtiene el control). 2. Medir el costo de la combinación: el valor razonable de lo entregado (efectivo, activos, pasivos asumidos, instrumentos de patrimonio emitidos) más los costos directamente atribuibles a la combinación (en la edición 2015). 3. Distribuir ese costo, a la fecha de adquisición, entre los activos identificables adquiridos y los pasivos y pasivos contingentes asumidos, medidos a su valor razonable. Plusvalía: la diferencia en la que el costo supera la participación de la adquirente en el$niif$),
        (1, 'Sección 19', $niif$contingentes asumidos, medidos a su valor razonable. Plusvalía: la diferencia en la que el costo supera la participación de la adquirente en el valor razonable neto de lo identificable. Se mide después al costo menos amortización y deterioro acumulados. Se amortiza durante su vida útil; si esta no se puede estimar con fiabilidad, se usa la mejor estimación de la gerencia sin superar diez años. Exceso de la participación sobre el costo (compra en condiciones ventajosas): se revisa primero la identificación y medición de activos, pasivos y del costo; si el exceso persiste, se reconoce de inmediato en resultados. Uso en ajustes: - Una compra de negocio registrada solo como "inversión" sin distribuir el precio, o una plusvalía sin amortizar, debe corregirse. - En una fusión entre compañías del mismo grupo (bajo control común) la sección no aplica; la entidad define su política. - En Ecuador, la amortización de la plusvalía y las fusiones tienen reglas tributarias propias en la LRTI y su Reglamento. Tercera edición (2025): alinea la sección con la NIIF 3 revisada (los costos de la transacción van a gasto, entre otros cambios).$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 19: Combinaciones de negocios y plusvalía (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 20. NIIF para las PYMES — Sección 20: Arrendamientos (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 20: Arrendamientos (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 20: Arrendamientos (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 20', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 20: Arrendamientos Clasificación: un arrendamiento es financiero si transfiere sustancialmente todos los riesgos y ventajas de la propiedad del bien; si no, es operativo. Indicios de financiero: transfiere la propiedad al final del plazo; tiene opción de compra a un precio muy inferior al valor razonable; el plazo cubre la mayor parte de la vida económica del bien; el valor presente de los pagos mínimos es casi igual al valor razonable del bien; o el bien es tan especializado que solo lo puede usar el arrendatario. Arrendatario: - Financiero: reconoce un activo y un pasivo por el menor entre el valor razonable del bien y el valor presente de los pagos mínimos. Cada pago se reparte entre carga financiera y reducción del pasivo; el activo se deprecia. - Operativo: los pagos se reconocen como gasto en forma lineal durante el plazo,$niif$),
        (1, 'Sección 20', $niif$carga financiera y reducción del pasivo; el activo se deprecia. - Operativo: los pagos se reconocen como gasto en forma lineal durante el plazo, salvo que otra base represente mejor el beneficio o que los pagos aumenten para compensar la inflación esperada. Arrendador: - Financiero: reconoce una cuenta por cobrar igual a la inversión neta en el arrendamiento. - Operativo: mantiene el activo, lo deprecia y reconoce el ingreso en forma lineal. Uso en ajustes: - Un leasing con opción de compra simbólica registrado solo como gasto de arriendo debe reconocerse como activo y pasivo. - En Ecuador, la deducibilidad del arrendamiento mercantil tiene requisitos propios en la LRTI y su Reglamento. Tercera edición (2025): mantiene la clasificación en arrendamientos financieros y operativos; no adopta el modelo de la NIIF 16 (activo por derecho de uso para todo arrendamiento).$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 20: Arrendamientos (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 21. NIIF para las PYMES — Sección 21: Provisiones y contingencias (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 21: Provisiones y contingencias (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 21: Provisiones y contingencias (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 21', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 21: Provisiones y contingencias Cuándo se reconoce una provisión (pasivo de importe o vencimiento incierto): la entidad tiene una obligación presente, legal o implícita, como resultado de un suceso pasado; es probable (más probable que no) que deba desprenderse de recursos para liquidarla; y el importe se puede estimar con fiabilidad. No se reconocen provisiones por pérdidas operativas futuras. Medición: la mejor estimación del importe necesario para liquidar la obligación al cierre. Para muchos casos parecidos, el valor esperado; para una obligación única, el desenlace más probable ajustado por los otros posibles. Si el efecto del dinero en el tiempo es importante, se descuenta. Lo que se espera recuperar de terceros se reconoce como activo separado solo si su cobro es prácticamente seguro. Uso posterior: la provisión solo se aplica$niif$),
        (1, 'Sección 21', $niif$se espera recuperar de terceros se reconoce como activo separado solo si su cobro es prácticamente seguro. Uso posterior: la provisión solo se aplica a los desembolsos para los que se creó y se revisa en cada cierre para llevarla a la mejor estimación actual (cambio de estimación, prospectivo). Pasivos contingentes: obligaciones posibles, o presentes que no cumplen los criterios de reconocimiento. No se reconocen; se revelan, salvo que la salida de recursos sea remota. Activos contingentes: no se reconocen; se revelan si la entrada de beneficios es probable. Si es prácticamente segura, el activo ya no es contingente y se reconoce. Uso en ajustes: - Una provisión sin obligación presente (por ejemplo una reserva genérica para imprevistos) no cumple la norma y debe revertirse. - Un juicio laboral o tributario con pérdida probable debe provisionarse con la mejor estimación. - En Ecuador, muchas provisiones contables no son deducibles hasta que se pagan, lo que genera diferencias temporarias (Sección 29).$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 21: Provisiones y contingencias (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 22. NIIF para las PYMES — Sección 22: Pasivos y patrimonio (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 22: Pasivos y patrimonio (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 22: Pasivos y patrimonio (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 22', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 22: Pasivos y patrimonio Clasificación: un instrumento es pasivo si obliga a entregar efectivo u otro activo financiero; es patrimonio si representa una participación residual en los activos después de restar todos los pasivos. Algunos instrumentos rescatables pueden clasificarse como patrimonio si cumplen condiciones específicas. Emisión de acciones o participaciones: se reconoce en el patrimonio cuando la otra parte entrega el efectivo u otros recursos. Si las acciones se emiten antes de recibir los recursos, lo pendiente de cobro se presenta restando del patrimonio, no como activo. Los aportes se miden al valor razonable de lo recibido, neto de los costos directos de la emisión. Distribuciones: los dividendos y otras distribuciones a los propietarios se restan directamente del patrimonio. Las transacciones con los propietarios,$niif$),
        (1, 'Sección 22', $niif$los dividendos y otras distribuciones a los propietarios se restan directamente del patrimonio. Las transacciones con los propietarios, cuando actúan como tales, no pasan por resultados. Capitalizaciones, emisiones gratuitas y divisiones de acciones no cambian el patrimonio total: solo reclasifican importes entre sus componentes. Uso en ajustes: - El capital social contable debe coincidir con el inscrito en la Superintendencia de Compañías; un aumento o disminución de capital requiere escritura o acta de junta. - Los aportes para futuras capitalizaciones son patrimonio solo si son irrevocables y están respaldados por una resolución de junta; si el socio puede exigir su devolución, son pasivo. - Cualquier movimiento de capital o de reserva legal necesita el acta o la escritura como soporte.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 22: Pasivos y patrimonio (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 23. NIIF para las PYMES — Sección 23: Ingresos de actividades ordinarias (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 23: Ingresos de actividades ordinarias (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 23: Ingresos de actividades ordinarias (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 23', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 23: Ingresos de actividades ordinarias Medición: al valor razonable de la contraprestación recibida o por recibir, neta de descuentos comerciales, por pronto pago y rebajas por volumen. No son ingreso los importes cobrados por cuenta de terceros (IVA y otros impuestos, cobros para otros). Si el cobro se aplaza y en realidad es una financiación, el ingreso es el valor presente y la diferencia se reconoce como interés. Venta de bienes: se reconoce cuando se transfirieron al comprador los riesgos y ventajas importantes de la propiedad, la entidad ya no conserva el control efectivo de los bienes, el importe y los costos se miden con fiabilidad y es probable recibir los beneficios. Prestación de servicios: se reconoce según el grado de terminación al cierre, si el resultado se puede estimar con fiabilidad; si no, solo hasta el monto de$niif$),
        (1, 'Sección 23', $niif$de servicios: se reconoce según el grado de terminación al cierre, si el resultado se puede estimar con fiabilidad; si no, solo hasta el monto de los gastos reconocidos que se consideren recuperables. Intereses, regalías y dividendos: intereses con el método del interés efectivo; regalías según el acuerdo; dividendos cuando nace el derecho a cobrarlos. Uso en ajustes: - Los anticipos cobrados a clientes antes de entregar el bien o el servicio son pasivo, no ingreso. - Lo facturado por adelantado por servicios futuros se difiere. - El ingreso contable debe cuadrar con las ventas facturadas del período menos las notas de crédito; las diferencias de corte (entregas sin facturar o facturas sin entrega) se corrigen en el período correcto. Tercera edición (2025): la sección se reescribe con un modelo de cinco pasos basado en la NIIF 15 (identificar el contrato, las obligaciones de desempeño, el precio, asignarlo y reconocer el ingreso cuando se cumple cada obligación), aplicable desde 2027.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 23: Ingresos de actividades ordinarias (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 24. NIIF para las PYMES — Sección 24: Subvenciones del gobierno (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 24: Subvenciones del gobierno (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 24: Subvenciones del gobierno (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 24', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 24: Subvenciones del gobierno Qué son: ayudas del gobierno (nacional, local o internacional, o de organismos similares) en forma de transferencia de recursos a cambio del cumplimiento, pasado o futuro, de ciertas condiciones relacionadas con las actividades de la entidad. No incluyen: las ayudas que no se pueden valorar razonablemente y las transacciones con el gobierno que no se distinguen de las operaciones comerciales normales. Tampoco los beneficios que se dan mediante la determinación de la ganancia fiscal (exoneraciones, deducciones adicionales, créditos tributarios), que se tratan en la Sección 29. Reconocimiento: - Sin condiciones de rendimiento futuras: se reconoce como ingreso cuando la subvención es exigible. - Con condiciones de rendimiento futuras: se reconoce como ingreso solo cuando se cumplen esas condiciones. - Lo$niif$),
        (1, 'Sección 29', $niif$cuando la subvención es exigible. - Con condiciones de rendimiento futuras: se reconoce como ingreso solo cuando se cumplen esas condiciones. - Lo recibido antes de cumplir los criterios de reconocimiento es un pasivo. Medición: al valor razonable del activo recibido o por recibir. Uso en ajustes: - Un fondo no reembolsable recibido con condiciones aún no cumplidas (por ejemplo mantener empleo o ejecutar un proyecto) registrado como ingreso del período debe pasar a pasivo hasta cumplirlas. - Un préstamo del Estado a tasa inferior a la de mercado o condonable requiere evaluar si una parte es subvención. - Los incentivos tributarios ecuatorianos (deducciones adicionales, exoneraciones de la LRTI) no son subvenciones de esta sección.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 24: Subvenciones del gobierno (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 25. NIIF para las PYMES — Sección 25: Costos por préstamos (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 25: Costos por préstamos (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 25: Costos por préstamos (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 25', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 25: Costos por préstamos Qué son: los intereses y otros costos en que la entidad incurre por fondos tomados en préstamo, entre ellos: - los gastos por intereses calculados con el método del interés efectivo (Sección 11); - las cargas financieras de los arrendamientos financieros (Sección 20); - las diferencias de cambio de préstamos en moneda extranjera, en la medida en que se consideren ajustes de los costos por intereses. Reconocimiento: en la NIIF para las PYMES todos los costos por préstamos se reconocen como gasto en resultados en el período en que se incurren. A diferencia de las NIIF completas (NIC 23), no se capitalizan en el costo de los activos que tardan en estar listos para su uso o venta (construcciones, plantas, inventarios de largo ciclo). Revelaciones: los costos financieros del período se presentan en el estado del$niif$),
        (1, 'Sección 5', $niif$su uso o venta (construcciones, plantas, inventarios de largo ciclo). Revelaciones: los costos financieros del período se presentan en el estado del resultado integral (Sección 5) y el gasto por intereses total de los pasivos financieros no medidos a valor razonable se revela (Sección 11). Uso en ajustes: - Intereses de un préstamo para construir un edificio o una planta sumados al costo del activo deben pasarse a gasto si la empresa aplica NIIF para las PYMES (si es de un período anterior, como corrección de error, Sección 10). - Los intereses devengados y no pagados al cierre deben registrarse como gasto y como pasivo. - En Ecuador, la deducibilidad de los intereses tiene límites propios en la LRTI (por ejemplo, los préstamos del exterior y con partes relacionadas).$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 25: Costos por préstamos (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 26. NIIF para las PYMES — Sección 26: Pagos basados en acciones (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 26: Pagos basados en acciones (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 26: Pagos basados en acciones (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 26', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 26: Pagos basados en acciones Qué son: transacciones en las que la entidad recibe bienes o servicios (normalmente servicios de empleados o directivos) y a cambio entrega instrumentos de patrimonio propios (acciones, opciones sobre acciones) o asume un pasivo en efectivo cuyo importe depende del valor de sus acciones. Tipos: - Liquidados con instrumentos de patrimonio: se reconoce el gasto (o el activo) y un aumento del patrimonio. Con empleados, se mide al valor razonable de los instrumentos concedidos a la fecha de concesión; si no se puede medir con fiabilidad, la gerencia usa su mejor estimación con un método de valoración. - Liquidados en efectivo: se reconoce un pasivo medido al valor razonable, que se vuelve a medir en cada cierre y al liquidarse, con los cambios en resultados. - Con alternativas de liquidación: se contabilizan$niif$),
        (1, 'Sección 26', $niif$razonable, que se vuelve a medir en cada cierre y al liquidarse, con los cambios en resultados. - Con alternativas de liquidación: se contabilizan como liquidados en efectivo, salvo que la entidad tenga una práctica de liquidar con patrimonio o la opción no tenga sustancia comercial. Período de irrevocabilidad: si el empleado debe completar un período de servicio para tener derecho, el gasto se reparte durante ese período. Uso en ajustes: - Acciones o participaciones entregadas a empleados o socios administradores como remuneración, sin registrar ningún gasto, deben reconocerse. - Bonos ligados al valor de la compañía que se pagan en efectivo son un pasivo que se reajusta en cada cierre. - Es poco común en PYMES ecuatorianas; si aparece, la IA debe pedir el acuerdo y la valoración.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 26: Pagos basados en acciones (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 27. NIIF para las PYMES — Sección 27: Deterioro del valor de los activos (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 27: Deterioro del valor de los activos (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 27: Deterioro del valor de los activos (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 27', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 27: Deterioro del valor de los activos Alcance: inventarios (medidos al menor entre costo y precio de venta menos costos de terminación y venta) y activos no financieros como propiedades, planta y equipo, intangibles, plusvalía y propiedades de inversión medidas al costo. No aplica a activos por impuestos diferidos, a beneficios a empleados ni a activos financieros (estos van por la Sección 11). Indicios: en cada cierre se revisa si hay indicios de deterioro, por ejemplo una caída importante del valor de mercado del activo; cambios adversos tecnológicos, de mercado, económicos o legales; aumento de las tasas de interés; activos netos con valor en libros mayor que la capitalización de mercado; obsolescencia o daño físico; planes de discontinuar o reestructurar; o un rendimiento peor que el esperado. Medición: si hay indicios, se$niif$),
        (1, 'Sección 11', $niif$de mercado; obsolescencia o daño físico; planes de discontinuar o reestructurar; o un rendimiento peor que el esperado. Medición: si hay indicios, se estima el importe recuperable, que es el mayor entre el valor razonable menos los costos de venta y el valor en uso (valor presente de los flujos futuros esperados). Si el valor en libros supera el importe recuperable, la diferencia es una pérdida por deterioro en resultados (o contra el superávit de revaluación si el activo está revaluado). Si no se puede estimar para un activo individual, se usa su unidad generadora de efectivo. Reversión: si los indicios desaparecen, la pérdida se revierte sin superar el valor en libros que habría tenido el activo sin el deterioro. La pérdida de la plusvalía no se revierte. Uso en ajustes: - Maquinaria paralizada, locales cerrados o productos obsoletos son indicios que obligan a evaluar el deterioro antes del cierre. - En Ecuador, las pérdidas por deterioro suelen no ser deducibles hasta la venta o baja del activo, lo que genera diferencias temporarias (Sección 29).$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 27: Deterioro del valor de los activos (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 28. NIIF para las PYMES — Sección 28: Beneficios a los empleados (resumen) (3 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 28: Beneficios a los empleados (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 3, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 28: Beneficios a los empleados (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 28', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 28: Beneficios a los empleados Principio general: se reconoce el costo de todos los beneficios que los empleados ganaron por sus servicios en el período, como pasivo (después de restar lo ya pagado) y como gasto, salvo que otra sección permita incluirlo en el costo de un activo (inventarios o propiedades, planta y equipo). Beneficios a corto plazo: sueldos, aportes a la seguridad social, vacaciones pagadas, participación en las ganancias e incentivos que se pagan dentro de los doce meses siguientes. Se reconocen sin descontar. Las ausencias remuneradas acumulables (vacaciones) se reconocen a medida que el empleado presta el servicio que aumenta su derecho. La participación en las ganancias se reconoce cuando hay una obligación presente, legal o implícita, y se puede estimar con fiabilidad. Beneficios post-empleo: - Planes de$niif$),
        (1, 'Sección 28', $niif$ganancias se reconoce cuando hay una obligación presente, legal o implícita, y se puede estimar con fiabilidad. Beneficios post-empleo: - Planes de aportaciones definidas: la entidad paga aportes fijos y no tiene más obligación; se reconoce el aporte del período. - Planes de beneficios definidos: la entidad garantiza el beneficio. Se reconoce un pasivo por el valor presente de la obligación menos los activos del plan, medido con el método de la unidad de crédito proyectada cuando puede hacerse sin costo o esfuerzo desproporcionado. Las ganancias y pérdidas actuariales se reconocen en resultados o en el otro resultado integral, según la política elegida, siempre de la misma forma. Otros beneficios a largo plazo y beneficios por terminación: se reconocen como pasivo. Las indemnizaciones por despido, cuando la entidad está comprometida de forma demostrable a terminar el contrato o a ofrecer el beneficio. Aplicación en Ecuador: - Décimo tercero, décimo cuarto, vacaciones, aportes al IESS, fondos de reserva y la participación de trabajadores en las utilidades (15%, Código del Trabajo) son beneficios a corto plazo que se provisionan mes a mes o al cierre. - La jubilación patronal y la$niif$),
        (2, 'Sección 28', $niif$en las utilidades (15%, Código del Trabajo) son beneficios a corto plazo que se provisionan mes a mes o al cierre. - La jubilación patronal y la bonificación por desahucio (Código del Trabajo) son beneficios definidos: normalmente se miden con un estudio actuarial. - La deducibilidad tributaria de estas provisiones tiene condiciones propias en la LRTI y su Reglamento. Uso en ajustes: - Provisiones de décimos o vacaciones cuyo saldo no coincide con lo devengado menos lo pagado. - Participación de trabajadores no registrada al cierre. - Jubilación patronal o desahucio sin estudio actuarial actualizado.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 28: Beneficios a los empleados (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":3}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 29. NIIF para las PYMES — Sección 29: Impuesto a las ganancias (resumen) (3 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 29: Impuesto a las ganancias (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 3, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 29: Impuesto a las ganancias (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 29', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 29: Impuesto a las ganancias Impuesto corriente: se reconoce un pasivo por el impuesto por pagar del período y de períodos anteriores. Si lo pagado (anticipos, retenciones que le efectuaron) supera lo adeudado, el exceso es un activo. Se mide con las tasas y leyes aprobadas, o prácticamente aprobadas, al cierre. Impuesto diferido: reconoce el efecto fiscal futuro de recuperar o liquidar los activos y pasivos por su valor en libros. Surge de: - diferencias temporarias (entre la base fiscal de un activo o pasivo y su valor en libros); - pérdidas fiscales y créditos fiscales no usados. Las diferencias temporarias imponibles generan pasivos por impuesto diferido; las deducibles, activos por impuesto diferido, en la medida en que sea probable tener ganancias fiscales futuras contra las cuales usarlas. Medición: con las tasas que se espera$niif$),
        (1, 'Sección 29', $niif$impuesto diferido, en la medida en que sea probable tener ganancias fiscales futuras contra las cuales usarlas. Medición: con las tasas que se espera aplicar cuando se realice la diferencia, aprobadas al cierre. No se descuentan. El valor en libros de los activos por impuesto diferido se revisa en cada cierre. Presentación: el gasto por impuesto se reconoce en el mismo lugar que la transacción que lo origina (resultados, otro resultado integral o patrimonio). Los activos y pasivos por impuestos diferidos son no corrientes. Se compensan solo si hay derecho legal y se liquidan ante la misma autoridad fiscal. Aplicación en Ecuador: - La tarifa del impuesto a la renta de sociedades la fija la LRTI. - El Reglamento de la LRTI enumera de forma limitada los casos en que se admiten impuestos diferidos para fines tributarios (por ejemplo ciertas provisiones, deterioros, pérdidas tributarias). Contablemente se reconocen según la norma; tributariamente, solo los casos admitidos. Uso en ajustes: - El pasivo por impuesto a la renta del cierre debe cuadrar con la conciliación tributaria y la declaración. - Las retenciones en la fuente que le efectuaron y los anticipos pagados se compensan$niif$),
        (2, 'Sección 29', $niif$debe cuadrar con la conciliación tributaria y la declaración. - Las retenciones en la fuente que le efectuaron y los anticipos pagados se compensan contra el impuesto causado. - Un ajuste que cambia la utilidad de un ejercicio ya declarado afecta la conciliación tributaria y puede exigir declaración sustitutiva.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 29: Impuesto a las ganancias (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":3}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 30. NIIF para las PYMES — Sección 30: Conversión de la moneda extranjera (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 30: Conversión de la moneda extranjera (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 30: Conversión de la moneda extranjera (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 30', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 30: Conversión de la moneda extranjera Moneda funcional: la del entorno económico principal en el que opera la entidad, normalmente aquella en la que genera y gasta el efectivo, la que influye en los precios de venta y en los costos. Moneda extranjera es cualquier otra. Registro inicial: una transacción en moneda extranjera se registra en la moneda funcional con la tasa de cambio de contado de la fecha de la transacción (puede usarse una tasa promedio de un período si no varía de forma importante). Al cierre: - Partidas monetarias (efectivo, cuentas por cobrar y por pagar, préstamos) en moneda extranjera: se convierten con la tasa de cierre. - Partidas no monetarias medidas al costo histórico (inventarios, activos fijos, anticipos): se mantienen con la tasa de la fecha de la transacción. - Partidas no monetarias medidas a valor$niif$),
        (1, 'Sección 30', $niif$histórico (inventarios, activos fijos, anticipos): se mantienen con la tasa de la fecha de la transacción. - Partidas no monetarias medidas a valor razonable: con la tasa de la fecha en que se midió ese valor. Las diferencias de cambio de las partidas monetarias van a resultados del período. Negocios en el extranjero: para incluirlos en los estados de la entidad, sus activos y pasivos se convierten a la tasa de cierre y sus ingresos y gastos a la tasa de cada transacción (o promedio); la diferencia va al otro resultado integral. Aplicación en Ecuador: la moneda de curso legal es el dólar de los Estados Unidos, que es la moneda funcional habitual. Las operaciones en euros, pesos colombianos u otras monedas son moneda extranjera. Uso en ajustes: - Cuentas por cobrar o por pagar, préstamos o cuentas bancarias en otra moneda que no se ajustaron a la tasa de cierre deben ajustarse, con la diferencia en resultados. - Anticipos a proveedores del exterior (partidas no monetarias) no se reajustan por tipo de cambio.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 30: Conversión de la moneda extranjera (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 31. NIIF para las PYMES — Sección 31: Hiperinflación (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 31: Hiperinflación (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 31: Hiperinflación (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 31', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 31: Hiperinflación Alcance: aplica a la entidad cuya moneda funcional es la de una economía hiperinflacionaria. Indicadores de hiperinflación (juicio, no una regla fija): la población prefiere mantener su riqueza en activos no monetarios o en una moneda extranjera estable; los precios se expresan en una moneda extranjera estable; las ventas y compras a crédito se pactan con precios que compensan la pérdida de poder adquisitivo; las tasas de interés, salarios y precios se ligan a un índice de precios; y la tasa acumulada de inflación en tres años se acerca o supera el 100%. Reexpresión: los estados financieros se expresan en la unidad de medida corriente al cierre, usando un índice general de precios: - las partidas monetarias no se reexpresan, porque ya están en la unidad corriente; - las partidas no monetarias medidas al costo se$niif$),
        (1, 'Sección 31', $niif$de precios: - las partidas monetarias no se reexpresan, porque ya están en la unidad corriente; - las partidas no monetarias medidas al costo se reexpresan con el cambio del índice desde la fecha de adquisición; - los componentes del patrimonio y las partidas del estado de resultados se reexpresan desde su fecha de origen; - la ganancia o pérdida por la posición monetaria neta se reconoce en resultados. Las cifras comparativas también se reexpresan. Aplicación en Ecuador: la moneda funcional habitual es el dólar de los Estados Unidos, que no es la moneda de una economía hiperinflacionaria, por lo que la sección normalmente no aplica. Solo sería relevante para una subsidiaria o negocio en el extranjero que opere en un país con hiperinflación. Uso en ajustes: la IA no debe proponer reexpresiones por inflación para empresas ecuatorianas que usan el dólar.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 31: Hiperinflación (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 32. NIIF para las PYMES — Sección 32: Hechos ocurridos después del período sobre el que se informa (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 32: Hechos ocurridos después del período sobre el que se informa (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 32: Hechos ocurridos después del período sobre el que se informa (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 32', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 32: Hechos ocurridos después del período sobre el que se informa Qué son: sucesos, favorables o desfavorables, que ocurren entre la fecha de cierre y la fecha en que se autoriza la publicación de los estados financieros. Hechos que implican ajuste: dan evidencia de condiciones que ya existían al cierre. Por ejemplo: la sentencia de un juicio que confirma una obligación presente al cierre; la quiebra de un cliente que confirma el deterioro de su cuenta por cobrar; ventas de inventario que muestran su valor neto realizable al cierre; la determinación del costo de activos comprados o vendidos antes del cierre; el descubrimiento de fraudes o errores. Se ajustan los importes reconocidos. Hechos que no implican ajuste: muestran condiciones que surgieron después del cierre. Por ejemplo: la caída del valor de mercado de inversiones; una$niif$),
        (1, 'Sección 32', $niif$Hechos que no implican ajuste: muestran condiciones que surgieron después del cierre. Por ejemplo: la caída del valor de mercado de inversiones; una combinación de negocios; la destrucción de una planta por un incendio; la declaración de dividendos. No se ajustan; si son importantes, se revela su naturaleza y una estimación de su efecto. Los dividendos acordados después del cierre no son pasivo al cierre. Se revela la fecha en que se autorizó la publicación de los estados financieros y quién la autorizó. Uso en ajustes: - Un ajuste propuesto después del cierre debe distinguir si la evidencia muestra una condición del cierre (se ajusta con fecha del cierre, si el período sigue abierto) o un hecho nuevo (va al período siguiente). - En Ecuador, los estados aprobados por la junta y presentados a la Superintendencia de Compañías no se modifican: los errores descubiertos después se corrigen según la Sección 10.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 32: Hechos ocurridos después del período sobre el que se informa (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 33. NIIF para las PYMES — Sección 33: Informaciones a revelar sobre partes relacionadas (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 33: Informaciones a revelar sobre partes relacionadas (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 33: Informaciones a revelar sobre partes relacionadas (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 33', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 33: Informaciones a revelar sobre partes relacionadas Partes relacionadas de la entidad: - Personas (y sus familiares cercanos) que la controlan o la controlan de forma conjunta, que tienen influencia significativa sobre ella o que son miembros del personal clave de la gerencia de la entidad o de su controladora. - Entidades del mismo grupo (controladora, subsidiarias, otras subsidiarias de la misma controladora), asociadas y negocios conjuntos, planes de beneficios post-empleo de sus empleados, y entidades controladas por las personas anteriores. Qué se revela: - La relación entre controladora y subsidiaria, aunque no haya transacciones, y el nombre de la controladora. - El total de remuneraciones del personal clave de la gerencia. - Por cada tipo de parte relacionada con transacciones en el período: la naturaleza de la relación, el$niif$),
        (1, 'Sección 33', $niif$del personal clave de la gerencia. - Por cada tipo de parte relacionada con transacciones en el período: la naturaleza de la relación, el importe de las transacciones, los saldos pendientes y sus condiciones (plazos, garantías), las provisiones por incobrables y el gasto por deudas incobrables con ellas. - Solo se afirma que las transacciones se hicieron en condiciones de mercado si se puede demostrar. Uso en ajustes: - Préstamos a socios o administradores registrados en cuentas genéricas (por ejemplo "otras cuentas por cobrar") deben identificarse como partes relacionadas. - Saldos con compañías relacionadas deben coincidir con los registros de la otra compañía. - En Ecuador, la LRTI y su Reglamento definen partes relacionadas para fines tributarios y establecen el régimen de precios de transferencia (anexo e informe según montos de operaciones), además de restricciones a ciertos pagos y préstamos con partes relacionadas.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 33: Informaciones a revelar sobre partes relacionadas (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 34. NIIF para las PYMES — Sección 34: Actividades especializadas (resumen) (3 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 34: Actividades especializadas (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 3, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 34: Actividades especializadas (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 34', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 34: Actividades especializadas Agricultura (activos biológicos y productos agrícolas): - Un activo biológico es un animal o una planta vivos (ganado, cultivos de camarón, plantaciones). El producto agrícola es lo cosechado (fruta, leche, camarón cosechado). - Si el valor razonable se puede determinar fácilmente sin costo o esfuerzo desproporcionado, el activo biológico se mide en cada cierre a valor razonable menos costos de venta, con los cambios en resultados. Si no, se usa el modelo del costo (costo menos depreciación y deterioro). - El producto agrícola cosechado se mide a valor razonable menos costos de venta en el punto de cosecha; ese valor pasa a ser su costo como inventario (Sección 13). - Plantas productoras (las que dan frutos varios años, como cacao, banano o palma): en la edición 2015 siguen el tratamiento de activos$niif$),
        (1, 'Sección 13', $niif$(Sección 13). - Plantas productoras (las que dan frutos varios años, como cacao, banano o palma): en la edición 2015 siguen el tratamiento de activos biológicos; la tercera edición las lleva a propiedades, planta y equipo. Actividades de extracción (minería, petróleo, gas): los desembolsos de exploración y evaluación pueden contabilizarse según una política uniforme, con las secciones de propiedades, planta y equipo e intangibles para los activos tangibles e intangibles, y con la Sección 21 para las obligaciones de desmantelamiento y rehabilitación. Acuerdos de concesión de servicios: un operador privado construye o mejora infraestructura pública y la opera por un período. Reconoce un activo financiero si tiene derecho incondicional a cobrar efectivo del concedente, o un intangible si recibe el derecho a cobrar a los usuarios del servicio. Otros temas de la sección: servicios financieros y otras actividades especializadas que la norma menciona en forma breve. Uso en ajustes: - En Ecuador son comunes las camaroneras, bananeras, floricultoras y ganaderas: el inventario de camarón en piscina o el ganado debe medirse según esta sección, y los costos de cosecha y de mantenimiento$niif$),
        (2, 'Sección 21', $niif$y ganaderas: el inventario de camarón en piscina o el ganado debe medirse según esta sección, y los costos de cosecha y de mantenimiento separarse entre activo y gasto. - La diferencia entre la medición contable a valor razonable y el costo tributario genera diferencias temporarias (Sección 29).$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 34: Actividades especializadas (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":3}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

-- 35. NIIF para las PYMES — Sección 35: Transición a la NIIF para las PYMES (resumen) (2 fragmentos)
WITH u AS (SELECT MIN(id) AS id FROM usuarios WHERE nivel = 3 AND estado = 1 AND eliminado = false),
doc AS (
    INSERT INTO ia_normativa_documentos (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, fragmentos, created_by, created_at)
    SELECT 'NIIF para las PYMES — Sección 35: Transición a la NIIF para las PYMES (resumen)', 'NIIF para las PYMES', 'NIIF_PYMES', '2015 (resumen propio CaMaGaRe)', DATE '2017-01-01', NULL, 'Resumen propio, no es el texto oficial; revisar contra la norma.', 'listo', 2, u.id, NOW()
      FROM u
     WHERE NOT EXISTS (SELECT 1 FROM ia_normativa_documentos x WHERE x.titulo = 'NIIF para las PYMES — Sección 35: Transición a la NIIF para las PYMES (resumen)' AND x.eliminado = false)
    RETURNING id, created_by
),
frag AS (
    INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
    SELECT doc.id, f.indice, NULL, f.referencia, f.contenido
      FROM doc, (VALUES
        (0, 'Sección 35', $niif$RESUMEN PROPIO redactado para CaMaGaRe con palabras propias. NO es el texto oficial de la NIIF para las PYMES (Fundación IFRS). Edición de referencia: 2015, vigente en Ecuador; las notas sobre la tercera edición (2025, aplicable desde 2027) son informativas. Para el texto y los párrafos exactos, consulte la norma oficial. NIIF para las PYMES — Sección 35: Transición a la NIIF para las PYMES A quién aplica: a la entidad que adopta por primera vez la NIIF para las PYMES, sea que antes aplicara principios locales (en Ecuador, las NEC) o las NIIF completas. Fecha de transición: el inicio del primer período comparativo que se presenta. A esa fecha se prepara un estado de situación financiera de apertura en el que se reconocen todos los activos y pasivos que exige la norma, se dan de baja los que no permite, se reclasifican las partidas y se miden según la norma. Los ajustes resultantes se reconocen directamente en resultados acumulados (u otra categoría del patrimonio). Excepciones y exenciones: algunas partidas no se cambian de forma retroactiva (por ejemplo bajas anteriores de activos y pasivos financieros, o las estimaciones contables hechas en su momento). Hay exenciones$niif$),
        (1, 'Sección 35', $niif$forma retroactiva (por ejemplo bajas anteriores de activos y pasivos financieros, o las estimaciones contables hechas en su momento). Hay exenciones opcionales, como usar el valor razonable o una revaluación anterior como costo atribuido de las propiedades, planta y equipo. Revelaciones: se explica cómo afectó la transición, con conciliaciones del patrimonio a la fecha de transición y al cierre del último período con el marco anterior, y del resultado de ese último período. Uso en ajustes: - En Ecuador, las compañías adoptaron NIIF entre 2010 y 2012 según el cronograma de la Superintendencia de Compañías. - El saldo de "resultados acumulados provenientes de la adopción por primera vez de las NIIF" tiene un tratamiento propio según la normativa de la Superintendencia (por ejemplo, el saldo acreedor no se distribuye como dividendo; se usa para absorber pérdidas, aumentar capital o devolverse en la liquidación). Verifique la resolución vigente antes de moverlo. - Una entidad que pasa de NIIF completas a NIIF para las PYMES, o que adopta la tercera edición, aplica las reglas de transición que correspondan.$niif$)
      ) AS f(indice, referencia, contenido)
    RETURNING 1
)
INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_anteriores, datos_nuevos, ip_usuario, user_agent)
SELECT doc.created_by, NULL, 'crear', 'ia_normativa_documentos', doc.id, NULL, '{"titulo":"NIIF para las PYMES — Sección 35: Transición a la NIIF para las PYMES (resumen)","fuente":"NIIF para las PYMES","marco":"NIIF_PYMES","version":"2015 (resumen propio CaMaGaRe)","vigente_desde":"2017-01-01","vigente_hasta":null,"observaciones":"Resumen propio, no es el texto oficial; revisar contra la norma.","archivo":null,"paginas":null,"fragmentos":2}', NULL, 'Carga SQL pgAdmin (NIIF PYMES resúmenes)' FROM doc;

COMMIT;

-- Verificación (debe dar 35 documentos y 78 fragmentos):
SELECT COUNT(*) AS documentos, SUM(fragmentos) AS fragmentos FROM ia_normativa_documentos
 WHERE marco = 'NIIF_PYMES' AND titulo LIKE 'NIIF para las PYMES — Sección %(resumen)' AND eliminado = false;
