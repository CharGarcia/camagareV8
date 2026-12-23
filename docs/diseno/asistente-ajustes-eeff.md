# Asistente de ajustes con IA en Estados Financieros

Estado: **aprobado** (19-12-2026, las 10 decisiones de §13 tal como se propusieron; ver §13.1). Sin código.

## 1. Objetivo

Que el contador pueda pedirle a la IA, en lenguaje natural y desde el propio módulo
`modulos/estados_financieros`, ayuda para **encontrar y corregir descuadres y errores de
clasificación** en los estados financieros, y que la IA le **proponga asientos de ajuste**
justificados en la normativa vigente. Ejemplo:

> «Caja está en negativo; crúzala con Bancos, que está en positivo. Bancos debe cerrar en 2.000.»

Aplica a todos los estados del módulo:

- Estado de Resultados / **Estado de Resultados Integral (ERI)**
- Estado de Situación Financiera (ESF)
- Estado de Cambios en el Patrimonio (ECP)
- Estado de Flujos de Efectivo (EFE)

### 1.1 Lo que NO es

- **No es una herramienta para llegar a una cifra deseada.** Una cifra objetivo («Bancos debe
  tener 2.000») se toma como una **hipótesis que hay que respaldar** (estado de cuenta,
  conciliación, arqueo), no como una orden. Si la cifra no tiene respaldo, la IA explica la
  diferencia en lugar de forzarla.
- **No toca impuestos ya declarados ni ingresos declarados**, ni oculta gastos no deducibles,
  ni reduce bases imponibles sin documento de soporte (§7). La IA puede *señalar* un problema
  tributario y decir qué se corrige con una declaración sustitutiva; nunca disfrazarlo.
- **No contabiliza.** La IA solo propone; el asiento nace en **borrador** y lo contabiliza una
  persona (§4).

## 2. Qué ya existe y se reutiliza

| Pieza existente | Uso en este asistente |
|---|---|
| `App\Services\Ia\IaProviderHerramientasInterface` + `IaProveedores::conHerramientas()` (Anthropic / OpenAI) | Ciclo de conversación: la IA pide una herramienta → el sistema la ejecuta → la IA sigue |
| Patrón de propuestas del asistente de WhatsApp (`asistente_propuestas`, confirmación sin IA en `atenderBloqueada()`) | `eeff_ajustes_propuestas`: la IA crea la propuesta y la confirma un clic del usuario, sin pasar por la IA |
| `AsistenteWhatsappService::promptFijo()` / `promptVariable()` | Reglas fijas (en caché del proveedor) + contexto variable (empresa, reporte, rango, establecimiento) |
| Créditos `asistente_creditos_movimientos` (candado `asistente_creditos:{empresa}`) | Cobro por consulta y por propuesta (§8) |
| `App\Services\Ia\IaRagService` | Búsqueda en la biblioteca de normativa (§6). Hoy los documentos son **por empresa** (`ia_documentos.id_empresa`): la normativa necesita una biblioteca **global** (§10) |
| `IaConfigRepository` | Clave y modelo de IA de la empresa (modo propio) o la central (modo compartido) |
| `EstadosFinancierosService` (ER, ESF, ECP, EFE, por períodos, consolidado por RUC) | Calcular los estados reales y **simulados** con la propuesta (§5) |
| `diagnosticoDescuadreAjax`, `SincronizadorAsientosService::avisoIntegridad()` (`IntegridadBalanceRepository`) | Herramientas de diagnóstico: partida doble, asientos de documentos que no valen, repetidos, no sumados, falta de apertura, documentos sin asiento |
| `CuadreModulosService` (botones **Comparar**: ventas, compras, costo, bancos, caja, tarjetas, CxC, inventarios, anticipos, activos fijos, depreciación, CxP) | Herramienta `cuadre_modulos`: qué módulo explica la diferencia y en qué mes nace |
| Conciliación Bancaria (`control_bancario_conciliaciones`, carga de extracto `conciliacion_cargas` / `conciliacion_lineas`) | Saldo real del banco para respaldar o refutar una cifra objetivo |
| `AsientoContableService::guardarAsiento()` (admite estado `borrador`) | Crear el asiento propuesto, en borrador |
| `periodos_contables` | Bloquear propuestas en períodos cerrados |
| `declaracion_iva_cabecera` y Declaración de Retenciones F103 | Saber qué meses ya están declarados (§7, rojo) |
| `plan_cuentas.codigo_sri` + mapeo Supercías | Saber qué cuentas alimentan formularios y casilleros |
| `LogSistemaService` | Auditoría de cada consulta, propuesta, validación y asiento creado |

## 3. Pantalla

- Botón **Asistente de ajustes (IA)** en el `card-header` de la tarjeta de control, junto a
  **Personalizar**. Solo lo ven los usuarios con acceso (§9).
- Abre un **panel lateral** (offcanvas derecho) con el chat. El panel ya conoce el **reporte
  que se está viendo, el rango de fechas, el establecimiento o el consolidado**: no hay que
  repetirlo.
- Botones de inicio rápido según el reporte abierto, p. ej.:
  - ESF: «¿Por qué hay cuentas con saldo contrario a su naturaleza?»
  - ER/ERI: «Revisa la clasificación de ingresos, costos y gastos»
  - ECP: «¿La utilidad del ejercicio cuadra con el ER?»
  - EFE: «¿El efectivo final cuadra con el ESF?»
  - Cualquiera: «Explícame los avisos de integridad de este balance»
- Cada **propuesta** sale como una tarjeta:
  - Tabla de líneas (cuenta, Debe, Haber, glosa) con un badge de riesgo por línea (🟢 🟡 🔴, §7).
  - Justificación y **norma citada** (de la biblioteca, §6) y documento de soporte requerido.
  - **Impacto**: tabla *antes / después* de los totales afectados de cada estado (§5).
  - Resultado del **validador** (§4.3): lo que pasó y lo que no.
  - Botones **Crear asiento en borrador** (deshabilitado si hay algo en rojo) y **Descartar**.
- Tras crear el asiento: enlace al borrador en Asientos Contables y botón **Mostrar** para
  recalcular el reporte.

## 4. Cómo funciona (flujo)

```
Usuario escribe
   └─► Service arma prompt fijo + contexto variable + historial
        └─► IA ⇄ herramientas de solo lectura (§5)  ← diagnóstico
             └─► IA llama proponer_asiento(...)
                  └─► Validador PHP (§4.3) + matriz de riesgo (§7) + simulación (§5)
                       └─► Propuesta guardada (eeff_ajustes_propuestas) → tarjeta en pantalla
                            └─► Clic «Crear en borrador» (sin IA)
                                 └─► AsientoContableService::guardarAsiento(estado='borrador')
                                      └─► Un nivel 2/3 lo revisa y contabiliza en Asientos Contables
```

### 4.1 Diagnóstico primero

Las instrucciones fijas obligan a la IA a **diagnosticar antes de proponer**: buscar en el mayor
de la cuenta qué movimientos producen el problema y si algún módulo lo explica (`cuadre_modulos`).
En el ejemplo de Caja negativa lo correcto suele ser **reclasificar los movimientos concretos**
(pagos registrados en caja que salieron del banco, depósitos no registrados), con su glosa y
referencia, y no un único asiento por la diferencia.

### 4.2 Cifra objetivo

Si el usuario da una cifra («Bancos debe cerrar en 2.000»), la IA la compara con
`saldo_conciliacion_bancaria` (o con el arqueo y el documento que indique el usuario):

- **Coincide con el respaldo** → propone el ajuste y cita el respaldo como soporte.
- **No hay respaldo** → la propuesta sale en 🟡 con la leyenda *«cifra sin respaldo»* y pide
  adjuntar o indicar el documento.
- **Contradice el respaldo** → no propone llegar a esa cifra; explica la diferencia.

### 4.3 Validador (PHP, independiente de la IA)

`App\Rules\modulos\AjusteEeffRules` revisa toda propuesta antes de mostrarla. La IA no puede
saltarse nada de esto, aunque lo intente:

1. Partida doble exacta (Debe = Haber, dos decimales).
2. Cuentas **de movimiento**, activas, de la empresa (`validarCuentasUtilizables()`).
3. Fecha dentro del rango del reporte y en un **período abierto** (`periodos_contables`).
4. Matriz de riesgo (§7): rojo bloquea, amarillo exige soporte y confirmación explícita.
5. Tope de líneas y de monto por propuesta (configurable; evita «asientos escoba»).
6. Cada línea con glosa; la propuesta con justificación y norma o la marca «sin cita».
7. Ninguna línea contra cuentas que alimentan una declaración **ya presentada** del mismo mes.

## 5. Herramientas de la IA (lista cerrada)

Todas respetan la empresa activa, el establecimiento/consolidado y el ambiente de producción
de los reportes (§4 de CLAUDE.md, `AmbienteReporte`).

**Solo lectura**

| Herramienta | Qué devuelve | Fuente |
|---|---|---|
| `saldos_cuentas(desde, hasta, nivel?, grupo?)` | Balance de comprobación del rango | `EstadosFinancierosService` |
| `estado_financiero(tipo)` | ER/ERI, ESF, ECP o EFE del rango | `EstadosFinancierosService` |
| `mayor_cuenta(id_cuenta, desde, hasta, limite)` | Movimientos con documento de origen | Repositorio de Mayores |
| `controles_integridad()` | Los avisos del balance (descuadrados, repetidos, sin asiento…) | `avisoIntegridad()` |
| `diagnostico_descuadre()` | Dónde está la diferencia del balance | `diagnosticoDescuadreAjax` |
| `cuadre_modulos(modulo)` | Módulo vs. contabilidad por mes | `CuadreModulosService` |
| `saldo_conciliacion_bancaria(id_cuenta_bancaria, fecha)` | Saldo según estado de cuenta / conciliación | Conciliación Bancaria |
| `declaraciones_presentadas(desde, hasta)` | Meses con IVA / F103 declarados | Declaraciones |
| `buscar_cuenta(texto)` | Cuentas del plan con naturaleza, grupo y `codigo_sri` | `PlanCuentaRepository` |
| `buscar_normativa(consulta)` | Fragmentos de la biblioteca con su fuente (§6) | `IaRagService` |

**Única herramienta que «escribe»**

`proponer_asiento(fecha, glosa, lineas[{id_cuenta, debe, haber, glosa}], justificacion, normas[], soporte, cifra_objetivo?)`.
Solo crea la propuesta y devuelve el resultado del validador y de la simulación, para que la IA
corrija si algo falló. No existe herramienta para contabilizar, editar ni anular asientos.

### 5.1 Simulación antes / después

El servicio suma las líneas propuestas a los saldos reales **en memoria** (sin grabar) y vuelve a
calcular los cuatro estados. La tarjeta muestra solo lo que cambia, p. ej.:

| Estado | Rubro | Antes | Después |
|---|---|---|---|
| ESF | Caja | -350,00 | 0,00 |
| ESF | Bancos | 2.350,00 | 2.000,00 |
| ER/ERI | Utilidad del ejercicio | 12.400,00 | 12.400,00 (sin cambio) |
| EFE | Efectivo y equivalentes al final | 2.000,00 | 2.000,00 (sin cambio) |

## 6. Normativa (biblioteca, nunca de memoria)

- Biblioteca **global** de textos revisados y fechados: NIIF para las PYMES (secciones 2, 3, 4,
  5, 6, 7, 10, 29), NIIF completas / NIC 1, 7, 8, 12 según el marco de la empresa
  (dato societario «marco contable»), LORTI y su Reglamento (deducibilidad, conciliación
  tributaria, participación de trabajadores) y resoluciones de la Superintendencia de Compañías
  y del SRI sobre presentación y declaraciones sustitutivas.
- La IA **solo cita lo que devuelve `buscar_normativa`** (fuente, artículo/sección, vigencia).
  Si no encuentra respaldo, lo dice y la propuesta sale con la marca *«sin cita normativa»* (🟡).
- La biblioteca la carga el nivel 3 desde /config (§11). No se cita ninguna norma que no esté
  cargada, aunque el modelo «la conozca».

## 7. Matriz de riesgo

La aplica el validador PHP, por línea, con la clasificación de la cuenta (grupo, naturaleza,
`codigo_sri`, cuentas configuradas de impuestos) y la lista de cuentas protegidas de la empresa.

| Nivel | Casos | Efecto |
|---|---|---|
| 🟢 Permitido | Reclasificación **dentro del mismo grupo** sin efecto en resultados ni impuestos (Caja ↔ Bancos, entre cuentas por cobrar, corriente ↔ no corriente, saldo contrario reclasificado a su cuenta correcta) | Se puede crear en borrador |
| 🟡 Con advertencia | Afecta **resultados** (cambia la base de impuesto a la renta y el 15 % de trabajadores); corrección de errores de períodos anteriores (NIC 8 / sección 10 → contra resultados acumulados); cifra objetivo sin respaldo; sin cita normativa | Exige documento de soporte y una casilla «Entiendo el efecto tributario»; avisa si correspondería una **declaración sustitutiva** |
| 🔴 Bloqueado | Cuentas de IVA, retenciones o impuesto a la renta de **meses ya declarados**; ingresos ya declarados; capital social y reservas legales (salvo con acta); **períodos cerrados**; ajuste por diferencia «a cifra» que contradice el respaldo; ajustes que eliminan gastos no deducibles o ingresos sin documento | No se puede crear; la tarjeta explica por qué y qué procede (sustitutiva, reapertura del período, acta) |

Cada empresa puede añadir **cuentas protegidas** propias (siempre rojo o siempre amarillo).

## 8. Créditos y costo

- Mismo sistema de créditos del asistente de WhatsApp: modo **propio** (clave de IA de la
  empresa) o **compartido** (clave central, con bolsas de créditos).
- Propuesta: 1 crédito por consulta de diagnóstico, 3 créditos por propuesta de asiento
  (la simulación recalcula los estados). Tope diario configurable.
- Modelo recomendado: el más capaz del proveedor configurado (el razonamiento contable lo
  necesita); prompt fijo en caché para bajar costo; las herramientas devuelven resúmenes, no
  listados completos (límites por defecto).

## 9. Permisos y auditoría

- Acceso: **niveles 2 y 3**, y usuarios de nivel 1 con permiso **Crear** en
  `modulos/asientos_contables` *y* acceso al módulo (§13.1, decisión 1).
- El asiento creado en borrador lleva `created_by` = el usuario que confirmó, tipo
  **«Ajuste asistido»** y la referencia a la propuesta.
- `log_sistema` registra: consulta, propuesta (con líneas, validaciones, riesgo, normas,
  tokens), confirmación o descarte y el id del asiento.
- La pestaña **Información** del asiento muestra que nació de una propuesta asistida.
- Registros propios (§6 de CLAUDE.md): sin acceso total, el usuario solo ve sus propuestas.

## 10. Datos (SQL nuevo, idempotente)

- `eeff_ajustes_conversaciones` (operativa: `id_empresa`, `id_usuario`, reporte, rango,
  establecimiento, campos de auditoría §5).
- `eeff_ajustes_mensajes` (rol, texto, herramientas usadas, tokens, costo).
- `eeff_ajustes_propuestas` (operativa: fecha, glosa, líneas JSONB, justificación, normas
  JSONB, soporte, cifra objetivo, resultado del validador JSONB, riesgo máximo, simulación
  JSONB, estado `pendiente|creada|descartada|vencida`, `id_asiento_contable`, auditoría §5).
- `eeff_cuentas_protegidas` (operativa: `id_empresa`, `id_cuenta`, nivel `rojo|amarillo`, motivo).
- `ia_normativa_documentos` + fragmentos (**global**, sin `id_empresa`): título, fuente,
  artículo/sección, vigencia desde/hasta, texto, embeddings o índice de texto.
- Nuevo tipo de asiento «Ajuste asistido» en el catálogo de tipos.

## 11. Configuración

- `/config/asistente-ajustes-eeff` (nivel 3): activar el asistente, modelo, créditos por
  acción, topes, y la **biblioteca de normativa** (subir, versionar, dar de baja).
- En la empresa (nivel 2/3): cuentas protegidas y tope de monto por propuesta.

## 12. Riesgos y cómo se controlan

| Riesgo | Control |
|---|---|
| La IA inventa una norma | Solo cita lo que devuelve `buscar_normativa`; sin cita → amarillo |
| La IA propone un asiento que descuadra o usa una cuenta de grupo | Validador PHP; la IA recibe el error y corrige |
| Uso para maquillar cifras o reducir impuestos | Matriz de riesgo en PHP, cruce con declaraciones presentadas, cifra objetivo contra respaldo, auditoría completa |
| Texto malicioso en glosas o nombres de cuentas (inyección) | Regla fija: el contenido de las herramientas es dato, no instrucción; la IA no tiene herramientas de escritura reales |
| Asiento creado sin revisión | Siempre en borrador; contabilizar es un paso humano aparte |
| Costo de IA | Créditos, topes, caché del prompt, resúmenes en herramientas |

## 13. Decisiones para aprobar

1. **Quién lo usa**: niveles 2 y 3 *y* nivel 1 con permiso Crear en Asientos Contables
   (propuesto), o solo niveles 2 y 3.
2. **Alcance de ajustes**: permitir 🟡 (afectan resultados, con soporte y aviso tributario)
   (propuesto), o solo 🟢 reclasificaciones.
3. **Quién contabiliza** el borrador: cualquiera con permiso de Actualizar en Asientos Contables
   (propuesto), o solo nivel 2/3.
4. **Créditos**: reutilizar las bolsas del asistente WhatsApp (propuesto) o bolsa aparte.
5. **Créditos por acción**: 1 por diagnóstico y 3 por propuesta (propuesto).
6. **Proveedor y modelo**: el configurado en la empresa, con el modelo más capaz por defecto
   (propuesto).
7. **Biblioteca de normativa**: global, cargada por el nivel 3 (propuesto); qué textos van en
   la primera carga.
8. **Tope por propuesta**: 20 líneas y sin tope de monto por defecto, configurable (propuesto).
9. **Cifra objetivo sin respaldo**: amarillo con soporte obligatorio (propuesto) o rojo.
10. **Varias propuestas por conversación**: sí, cada una independiente (propuesto).

### 13.1 Lo aprobado (19-12-2026)

El usuario aprobó las 10 decisiones tal como se propusieron:

1. Lo usan los niveles 2 y 3 y los de nivel 1 con permiso **Crear** en Asientos Contables (además del acceso al módulo).
2. Se permiten propuestas 🟢 y 🟡. Las 🟡 piden soporte, la casilla del efecto tributario y avisan si corresponde una sustitutiva. Las 🔴 nunca se crean.
3. Contabiliza el borrador quien tenga permiso **Actualizar** en Asientos Contables.
4. Se reutilizan las bolsas de créditos del asistente de WhatsApp (`asistente_creditos_movimientos`).
5. Cuesta 1 crédito por consulta de diagnóstico y 3 por propuesta de asiento.
6. Usa el proveedor configurado en la empresa, con el modelo más capaz por defecto.
7. La biblioteca de normativa es global y la carga el nivel 3. Primera carga: los textos de §6 (NIIF para las PYMES, NIIF completas/NIC 1, 7, 8 y 12, LORTI y su Reglamento, resoluciones de Supercías y SRI).
8. El tope es de 20 líneas por propuesta, sin tope de monto por defecto; ambos se configuran por empresa.
9. Una cifra objetivo sin respaldo sale en 🟡 con soporte obligatorio.
10. Una conversación admite varias propuestas, cada una independiente.

## 14. Fases

1. **Fase 1 — Diagnóstico (solo lectura)**: panel, conversación, herramientas de lectura,
   créditos, auditoría. Explica descuadres, saldos contrarios y avisos de integridad. No crea nada.
2. **Fase 2 — Propuesta de asiento**: `proponer_asiento`, validador, simulación antes/después,
   crear en borrador, tipo «Ajuste asistido».
3. **Fase 3 — Normativa y riesgo**: biblioteca global, `buscar_normativa`, matriz de riesgo
   completa, cuentas protegidas, cruce con declaraciones presentadas, cifra objetivo contra la
   conciliación bancaria.
4. **Fase 4 — Controles por estado**: ECP (utilidad vs. ER, reserva legal, apertura), EFE
   (efectivo inicial/final vs. ESF, clasificación de actividades), ERI (otro resultado integral),
   consolidado por RUC.

Cada fase incluye su prueba en `tools/` (IA falsa, como `tools/test_asistente_whatsapp.php`, y
`App\core\ConexionEnsayo` para lo que escribe) y la actualización del manual
(`docs/manual/modulos/estados-financieros.md`).

## 15. Avance

- 19-12-2026: borrador del diseño.
- 19-12-2026: diseño aprobado (§13.1).
- 19-12-2026: **fase 1 hecha en código, sin commit** (SQL `database/2026-12-19_asistente_ajustes_eeff_fase1.sql`, aplicado solo en local).
  - Piezas: `AjustesEeffRepository`, `AjustesEeffRules`, `AjustesEeffHerramientasService` (10 herramientas de solo lectura: `estado_financiero`, `saldos_contrarios`, `mayor_cuenta`, `controles_integridad`, `diagnostico_descuadre`, `cuadre_modulos`, `cuadre_por_mes`, `conciliacion_bancaria`, `declaraciones_presentadas`, `buscar_cuenta`), `AjustesEeffService` y 4 endpoints `asistenteIa*Ajax` en `EstadosFinancierosController`.
  - Pantalla: panel `views/modulos/estados_financieros/panel_asistente_ia.php` con `public/js/modulos/estados_financieros_asistente_ia.js` y el botón «Asistente IA» en la tarjeta de control.
  - Al implementar: los turnos se guardan en `asistente_acciones` con `detalle = 'eeff:{id_conversacion}'` (cuentan para el tope en USD del modo compartido y para el máximo de 60 turnos diarios por usuario). Una empresa con el asistente apagado usa su IA propia (IA Soporte), sin control de créditos. `AsistenteWhatsappService::proveedorIa()` pasó a público para reutilizarlo.
  - `buscar_normativa` queda para la fase 3; la fase 1 solo nombra el marco general, sin citar artículos.
  - Prueba: `php tools/test_ajustes_eeff.php` (TODO OK; IA falsa). Sin probar con Anthropic real ni en el navegador.
  - Después: la línea de contexto del panel sigue a los filtros y, si cambia reporte/fechas/establecimiento dentro de una conversación, el chat y la IA lo saben (`AjustesEeffService::cambioContexto()`).
- 19-12-2026: **fase 2 hecha en código, sin commit** (SQL `database/2026-12-19_asistente_ajustes_eeff_fase2.sql`, aplicado solo en local; va después del de la fase 1).
  - `AjustesEeffPropuestaService`: `proponer()` (validador §4.3 en PHP, matriz de riesgo, simulación §5.1, guarda en `eeff_ajustes_propuestas`), `crearBorrador()` y `descartar()`. Forma de la propuesta en `AjustesEeffRules::propuesta()`.
  - Herramienta `proponer_asiento(fecha, glosa, lineas[{codigo, debe, haber, glosa}], justificacion, soporte?, cifra_objetivo?)` definida en `AjustesEeffService` (las de lectura siguen aparte). Las líneas usan el **código** de la cuenta, no el id, porque es lo que la IA ve en las herramientas.
  - Cobro: 1 de la consulta + 2 por propuesta guardada (3 en total); si el validador la rechaza se devuelven los 2. Tope de 5 propuestas por respuesta.
  - Riesgo de esta fase: verde = solo clases 1 y 2; amarillo = toca clase 3 o 4-6, o trae cifra objetivo; rojo = fecha en período cerrado. Los errores de forma o de cuentas (no cuadra, cuenta de grupo o inexistente, fecha fuera del rango, otro establecimiento) no se guardan: vuelven a la IA para que corrija.
  - **Cambio frente a §9**: el asiento se graba como Diario **manual** (`modulo_origen = 'manual'`), no con un origen nuevo «Ajuste asistido». Con un origen nuevo, Control Bancario lo clasificaría como documento (depósito/transferencia) y Auditoría lo trataría distinto que a los asientos manuales. El vínculo queda en `eeff_ajustes_propuestas.id_asiento_contable`, en el concepto («Ajuste asistido (IA): …»), en Observaciones (número de propuesta, justificación, soporte) y en `log_sistema`.
  - Crear en borrador: permiso Crear en Asientos Contables; solo el usuario a quien se le propuso; candado `FOR UPDATE` sobre la propuesta (repetir no crea otro asiento). Amarilla: soporte y casilla «Entiendo el efecto contable y tributario» obligatorios. Contabilizar: se abre el borrador con el modal de asientos ya incluido en la vista y se guarda (permiso Actualizar).
  - En el historial de la IA, cada respuesta lleva «[Propuesta #N …: estado]» para que sepa qué se creó o descartó.
  - Pendiente para la fase 3: cruce con declaraciones presentadas (hoy es un aviso informativo), cifra objetivo contra la conciliación, cuentas protegidas, «sin cita normativa», topes configurables por empresa (hoy constantes: 20 líneas, sin tope de monto).
  - Prueba: `php tools/test_ajustes_eeff.php` (TODO OK; IA falsa). Sin probar con Anthropic real ni en el navegador.
  - Después: el panel se guarda a la derecha (botón ») y queda una ceja en el borde para volver; la ceja dice «Trabajando» / «Respuesta lista».
- 19-12-2026: **fase 3 hecha en código, sin commit** (SQL `database/2026-12-19_asistente_ajustes_eeff_fase3.sql`, aplicado solo en local; va después de los de las fases 1 y 2).
  - Biblioteca global: `ia_normativa_documentos` + `ia_normativa_fragmentos` (tsvector generado, búsqueda OR como IA Soporte). Pantalla `/config/normativa-ia` (nivel 3, tarjeta en Configuración): PDF (Smalot) o texto pegado, fragmentos de ~1.200 caracteres con la referencia detectada (Art., Sección, NIC/NIIF, Párrafo), vigencia, marco, baja/reactivar/eliminar, «Probar la búsqueda». Piezas: `NormativaIaRules`, `NormativaIaRepository`, `NormativaIaService`, `NormativaIaController` (global, raíz de cada capa).
  - Herramienta `buscar_normativa(consulta, fecha?)`: vigentes a la fecha, marco NIIF de la empresa (Datos societarios) + tributario/societario/otro. Cobra como consulta (1 crédito). `proponer_asiento` recibe `normas` (id_fragmento); el servidor guarda solo las que existen y rigen (`citasVigentes`). Sin cita → amarillo.
  - Matriz de riesgo completa en `AjustesEeffPropuestaService::evaluarRiesgo()`. Cuenta «de impuestos» = plantilla de asiento de las declaraciones, cuentas usadas por asientos de declaraciones guardadas, o ESF Supercías 10105 / 20107 con nombre de impuesto (20107 también agrupa IESS). Mes declarado = declaración de IVA o F103 de producción no anulada que cubre la fecha (la renta no se guarda en el sistema: no se cruza). Capital = ESF 301; reserva legal = 30401 o 304 con «legal» en el nombre; con «acta» en el soporte baja a amarillo.
  - Cifra objetivo estructurada (`cifra_cuenta`, `cifra_valor`): saldo después del ajuste (de la simulación) y conciliación de la forma de pago ligada a esa cuenta con fin = fin del reporte.
  - Configuración por empresa (niveles 2 y 3, engranaje del panel): `eeff_cuentas_protegidas` y `eeff_ajustes_config` (`AjustesEeffConfigService`). Topes: líneas 2-50 (20 por defecto), monto opcional.
  - **Cambios frente al diseño**: no se hizo el «tipo de asiento Ajuste asistido» (ver fase 2) ni la configuración global de modelo/créditos en `/config/asistente-ajustes-eeff` (se siguen usando los del Asistente WhatsApp); la pantalla de nivel 3 es solo la biblioteca (`/config/normativa-ia`). No se detectan automáticamente «gastos no deducibles eliminados»: lo cubren el prompt, la cita normativa y las cuentas protegidas.
  - Prueba: `php tools/test_ajustes_eeff.php` (TODO OK; IA falsa). La carga de PDF no se prueba en la herramienta (necesita una subida HTTP real).
- 19-12-2026: **fase 4 hecha en código, sin commit, sin SQL**. Herramienta `controles_estado(estado, desde?, hasta?)` (cambios_patrimonio | flujo_efectivo | resultados | consolidado | todos), en `AjustesEeffControlesService` (solo lectura; reutiliza `getEcpMatriz`, `getEfeDetalle`, `evaluarSupercias` —una sola vez por llamada— y `getConsolidadoRuc`).
  - ECP: resultado ECP vs. utilidad neta del ER; 99 = 9901 + 9902 por componente; cuentas sin columna; apertura del patrimonio (asientos tipo apertura) vs. patrimonio total del ESF del período anterior; reserva legal (ESF 301 capital, 30401 o 304 «legal») con tope por tipo de compañía (SA 10 %/50 %, CIA_LTDA 5 %/20 %; SAS/OTRA → info).
  - EFE: 9507 vs. ESF 10101, 9505 vs. movimiento, 9820 vs. 9501, 9506 vs. efectivo del ESF anterior, «otros» y cuentas sin conciliar.
  - ERI: sin casillero ERI, ORI (movimientos ECP 305), nombres que sugieren ORI dentro de resultados y, si el rango termina el 31-12 con utilidad, ERI 601 / 603 en cero.
  - Consolidado: cuadre por establecimiento y del total general; cuentas «sucursal / matriz / relacionadas» por nombre y si se compensan.
  - Período anterior: año anterior si el rango es año calendario; si no, el mismo largo justo antes.
  - Prompt: empezar por controles_estado y separar lo que va por asiento de lo que va por mapeo Supercías.
  - Prueba: sección «6. Controles por estado» de `tools/test_ajustes_eeff.php` (escenario con apertura 900 vs. cierre 1.000; TODO OK).
  - Con esto quedan hechas las 4 fases del §14.
- 19-12-2026: **fase 5 hecha en código, sin commit** (pedida por el usuario con los 4 pendientes; SQL `database/2026-12-19_asistente_ajustes_eeff_fase5.sql`, aplicado solo en local; va después de los de las fases 1, 2 y 3).
  - **Renta**: tabla operativa `declaracion_renta_presentada` (una fila viva por empresa y año; F101/F102, fecha de presentación posterior al ejercicio y no futura, número, sustitutiva). Se registra en el engranaje del panel (niveles 2 y 3). `declaracionesDeLaFecha()` la incluye para todo el año (cuentas de impuestos → rojo) y `evaluarRiesgo()` pone en rojo las líneas de clases 3-6 y en amarillo las reclasificaciones de balance del año. También sale en `declaraciones_presentadas`. Nombre genérico para que el módulo Declaración de Renta pueda usarla más adelante.
  - **No deducibles**: `eeff_cuentas_no_deducibles` (marcadas por la empresa, solo clases 5-6 nivel 5) + las de clases 5-6 con «no deducible» en el nombre. Acreditar una de ellas cuando la propuesta debita un costo/gasto deducible → rojo, o amarillo si el soporte menciona factura/comprobante/liquidación/nota de venta/contrato; acreditarla contra balance → amarillo.
  - **Ajuste asistido**: no se creó un `tipo_comprobante` nuevo (rompería las reglas que dependen de 'diario': editar, duplicar, restablecer). El asiento sigue siendo Diario con `modulo_origen = 'ajuste_ia'` (sin `id_referencia_origen`), registrado en `App\Helpers\OrigenAsiento` y `RedContadores`; Control Bancario lo trata como manual.
  - **Configuración global**: tabla `eeff_asistente_config_global` (una fila, sin id_empresa): activo + mensaje, modelo (`AjustesEeffRules::MODELOS_GLOBAL`), créditos por consulta y por propuesta, consultas por día, vueltas de herramientas. Pantalla `/config/asistente-ajustes-eeff` (nivel 3, tarjeta en Configuración) con consumo (asistente_acciones `eeff:%`). Piezas: `AjustesEeffGlobalService`, `AsistenteAjustesEeffGlobalController`, `ConfigController::asistenteAjustesEeff()`. `AjustesEeffService` la lee una vez por petición (`cfg()`).
  - Prueba: `php tools/test_ajustes_eeff.php` (secciones «Normativa y riesgo» y «7. Configuración global»; TODO OK).
- 23-12-2026: **IA por empresa** (SQL `database/2026-12-23_asistente_ajustes_eeff_ia_empresas.sql`, aplicado solo en local). Tabla `eeff_asistente_config_empresa` (`ia_origen` asistente | compartido | propio, `id_plan`); sin fila = asistente. La regla única es `AjustesEeffIaEmpresaService::resolver()`: hay saldo aparte (`asistente_creditos_movimientos.ambito = 'eeff'`) solo cuando lo asignado difiere del modo de WhatsApp. Tope propio `eeff_asistente_config_global.tope_usd_mes`: con valor, `costoCompartidoMes()` excluye `eeff:%`. La pausa manual de WhatsApp sigue deteniendo a ambos. Pantalla renombrada a «Asistente IA de Estados Financieros» (misma URL). Prueba: sección «IA por empresa» de `tools/test_ajustes_eeff.php`.
