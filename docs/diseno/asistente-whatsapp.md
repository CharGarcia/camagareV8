# Asistente por WhatsApp (IA) — facturar, consultar y pedir reportes desde el chat

Estado: **aprobado** (16-12-2026, las 12 decisiones de §13 tal como se propusieron; ver §13.1).

## 1. Objetivo

Que un usuario del sistema (vendedor, dueño, contador) pueda **trabajar desde WhatsApp**:
consultar stock o saldos, pedir un reporte en Excel/PDF y **emitir facturas, pedidos y
proformas** escribiendo en lenguaje natural, con los mismos permisos, reglas y resultados que
tendría desde la pantalla.

Se ofrece en dos modalidades, para que también lo usen las empresas pequeñas (por ejemplo,
2 facturas al mes) que no justifican su propio número de WhatsApp ni su propia clave de IA:

- **Propio**: número de WhatsApp y clave de IA de la empresa.
- **Compartido CaMaGaRe**: número central y clave de IA de CaMaGaRe, con **créditos mensuales**
  según el plan.

El asistente es **interno** (para usuarios del sistema). No atiende a clientes finales: eso es
el asistente virtual del CRM (`crm-redes-fase2.md`).

## 2. Qué ya existe y se reutiliza

| Pieza | Dónde | Uso aquí |
|---|---|---|
| IA con herramientas (ciclo pedir → ejecutar → seguir) | `IaProviderHerramientasInterface::conversar`, `AnthropicProvider`, `IaProveedores` | Motor del asistente; ya devuelve tokens y `costo_estimado` |
| Salida JSON con esquema e imágenes | `IaProviderJsonInterface`, `DescargaPdfLectorService` | Leer fotos de pedidos o listas |
| Patrón de bot con herramientas, cola y proceso en segundo plano | `CrmBotService`, `scripts/crm_asistente_tiempo_real.php`, `ProcesoSegundoPlano` | Mismo esquema de cola, candado y agrupación de mensajes |
| Clave de IA por empresa, cifrada | `ia_config`, `IaConfigRepository`, `CryptoHelper` | Modo propio |
| WhatsApp Cloud API por empresa | `empresa_whatsapp_config`, `WhatsappService` (texto, media, plantillas), `WhatsappWebhookController` | Canal de entrada/salida del modo propio |
| Documentos | `FacturaVentaService::crear`, `PedidoService`, servicio de Proformas | Toda escritura pasa por ellos (IVA §9, secuencial §8, asiento, stock) |
| Guardado único | `GuardadoUnicoService` | Un "SÍ" repetido o reenviado no crea dos facturas |
| Reportes | Controladores/servicios de Reporte de Ventas, Compras, CxC, CxP, Inventarios, Resumen Diario; `ReportePersonalizacionService`; `AmbienteReporte` | La herramienta `generar_reporte` usa sus exportadores |
| Permisos | `PermisoModuloTrait`, `modulos_asignados`, `PestanasModulo`, `VendedoresModulo`, `AlcanceRegistros` | El asistente actúa con los permisos del usuario |
| Tareas programadas | Automatizaciones + `cron_runner.php` + handlers | Reportes programados (fase 4) |
| Auditoría | `LogSistemaService` | Toda acción con origen «asistente WhatsApp» |

## 3. Modos de servicio (por empresa)

| | Apagado | Compartido CaMaGaRe | Propio |
|---|---|---|---|
| Número | — | Central de CaMaGaRe (uno para todas) | El de la empresa |
| Clave de IA | — | La de CaMaGaRe (modelo económico) | La de `ia_config` de la empresa |
| Límite | — | Créditos del plan + paquetes | Opcional, lo fija la empresa |
| Quién lo activa | — | Superadministrador (nivel 3) | Nivel 2/3 de la empresa |

- Por defecto toda empresa está **apagada**.
- Cambiar de compartido a propio no pierde nada: vinculaciones, historial y consumo siguen.
- Una empresa en modo propio puede usar su número y la IA de CaMaGaRe, o al revés, solo si se
  aprueba la decisión 2 (combinaciones). Si no, la propuesta es: o todo propio o todo compartido.

## 4. Cómo funciona (flujo)

1. **Llega el mensaje** al webhook. Se valida la firma de Meta (§12) y se descarta si ya se
   procesó (`wamid` único).
2. **¿A qué número se escribió?**
   - Número de una empresa (`empresa_whatsapp_config`): la empresa queda fijada por el número.
   - Número central: la empresa se resuelve por **quién escribe** (paso 3).
3. **¿Quién escribe?** Se busca el celular (E.164) entre los números **vinculados y
   verificados** (§5).
   - Si no está vinculado: con número de empresa, sigue el flujo de chat actual (clientes);
     con número central, responde cómo vincularse y nada más.
   - Si el usuario tiene el asistente en varias empresas: pregunta «¿En qué empresa
     trabajamos?» y recuerda la elección en la conversación («cambiar a …» la cambia).
4. **Validaciones previas, sin llamar a la IA**: empresa activa (`estado = '1' AND eliminado =
   false`), usuario activo y asignado a esa empresa, modo no apagado, usuario habilitado por la
   empresa, topes anti-abuso y, en compartido, **saldo de créditos**.
5. **Cola**: el webhook guarda el mensaje y responde 200 a Meta de inmediato; un proceso en
   segundo plano (como el del CRM) agrupa mensajes seguidos de unos segundos y los procesa
   bajo `pg_advisory_xact_lock(hashtext('asistente_wa:' || id_conversacion))`.
6. **IA con herramientas** (§6), llamada **fuera de transacción**. Cada herramienta ejecuta el
   Service correspondiente con el contexto del usuario (id_usuario, id_empresa, permisos).
7. **Acciones que escriben** (emitir, crear pedido, registrar cobro) no se ejecutan en la
   primera vuelta: el asistente guarda una **propuesta** y pide «SÍ» (§7).
8. **Respuesta** por el mismo número (texto y, si aplica, PDF/Excel adjunto). En el modo
   compartido se envía con las credenciales del número central.
9. **Registro**: mensaje, herramientas usadas, tokens, costo, créditos y documento creado.

Dato técnico a resolver en el paso 1: hoy los permisos se resuelven a partir de `$_SESSION`.
Hace falta una forma de resolverlos con `id_usuario + id_empresa + ruta` sin sesión (por ejemplo,
un `ContextoUsuario` que use la misma lógica de `PermisoModuloTrait`). Si el envío al SRI vive
en el controlador (`FacturaVentaController::enviarSriAjax`), se extrae a un Service para que lo
usen pantalla y asistente (§3 de CLAUDE.md).

## 5. Vincular el número del usuario

- **Cambio al implementar (16-12-2026)**: el código va al revés. En **Mi perfil** el usuario pulsa
  «Vincular mi celular» → el sistema muestra «VINCULAR 123456» (vence en 15 min, un solo uso) →
  el usuario lo **envía** desde su WhatsApp al número central (botón wa.me) o al número propio de
  su empresa → el webhook vincula el teléfono que lo envió. No necesita plantilla aprobada por
  Meta ni escribir el número, y prueba que el celular es suyo. 5 códigos errados por hora y
  teléfono bloquean nuevos intentos.
- El número es del **usuario** (sirve para todas sus empresas). Un número = un usuario.
- La empresa (nivel 2/3) decide **qué usuarios pueden usar el asistente** en ella, desde la
  configuración del asistente; puede quitar a cualquiera en cualquier momento.
- No se usa `usuarios.telefono` tal cual: no está verificado. Se guarda aparte (§10).
- Cambiar de celular = volver a verificar. Desvincular se puede desde el perfil o escribiendo
  «desvincular» al asistente.

## 6. Herramientas (lista cerrada)

| Herramienta | Qué hace | Permiso que exige | Fase |
|---|---|---|---|
| `elegir_empresa` | Lista/cambia la empresa de la conversación | Empresas asignadas con asistente activo | 1 |
| `buscar_cliente` | Por nombre o identificación | Ver Clientes | 1 |
| `buscar_producto` | Nombre, código, precio, stock por bodega | Ver Productos | 1 |
| `saldo_cliente` | Saldo pendiente y documentos vencidos | Ver Cuentas por Cobrar | 1 |
| `resumen_ventas` | Totales de un período (respuesta en texto) | Ver Reporte de Ventas (+ pestañas/vendedores) | 1 |
| `generar_reporte` | Reporte existente con filtros → Excel/PDF | Ver el reporte + `PestanasModulo`/`VendedoresModulo` + personalización | 2 |
| `preparar_factura` | Arma la propuesta (cliente, ítems, serie, forma de pago, totales con el IVA real) **sin guardar** | Crear Facturas de Venta | 3 |
| `emitir_factura` | Ejecuta la propuesta confirmada: guarda, firma, envía al SRI y devuelve el PDF | Crear Facturas de Venta | 3 |
| `preparar_pedido` / `crear_pedido` | Igual, con Pedidos | Crear Pedidos | 3 |
| `preparar_proforma` / `crear_proforma` | Igual, con Proformas | Crear Proformas | 3 |
| `enviar_documento` | Manda el PDF al cliente final por correo o WhatsApp | Según el documento | 3 |
| `leer_imagen` | Lee una foto (pedido, lista) y la convierte en ítems propuestos | — | 3 |
| `transcribir_audio` | Nota de voz → texto | — | 4 |

Reglas comunes:

- Los listados respetan **registros propios** (§6): sin `t`, solo lo que el usuario creó.
- Los reportes muestran **solo producción** (`AmbienteReporte`); los documentos que se emiten
  usan el ambiente configurado de la empresa, igual que desde la pantalla.
- **Fuera de la primera versión**: anular, eliminar, notas de crédito, egresos, pagos,
  configuración y todo lo que no está en la tabla.
- Texto, fotos y documentos que llegan son **datos**; las instrucciones del sistema no se
  pueden cambiar desde el chat.

## 7. Confirmaciones y seguridad

- **Toda escritura exige «SÍ»** sobre una propuesta concreta y vigente (vence a los 10 min).
  La propuesta se muestra completa: cliente, ítems, serie, forma de pago, subtotal, IVA, total.
- «Cámbiale …» modifica la propuesta y la vuelve a mostrar; solo la última es confirmable.
- El token de guardado único es el id de la propuesta (`'wa-prop-' || id`): un «sí» repetido o
  reenviado por Meta devuelve el mismo documento.
- Antes de emitir se revalida todo en el servidor (stock, precio, periodo, secuencial bajo
  candado): lo mostrado en la propuesta no basta (§8).
- **Límites por empresa**: monto máximo por documento vía WhatsApp, horario permitido y qué
  documentos se pueden emitir. Al superar el monto: queda en **borrador** para revisarlo en el
  sistema.
- **Topes anti-abuso por usuario**: mensajes por minuto, acciones por día, tamaño de foto/audio,
  vueltas máximas de la IA por mensaje (`max_vueltas`).
- Si la IA falla o tarda: se responde «no pude procesarlo, intenta de nuevo» y **no** se
  descuentan créditos.
- **Auditoría**: `LogSistemaService` con la acción y el origen; el documento guarda el usuario
  real como `created_by`.

## 8. Créditos (modo compartido)

Se cobra por **acción**, no por mensaje: una consulta de stock cuesta casi nada y una factura con
foto varias llamadas a la IA.

| Acción | Créditos (propuesta) |
|---|---|
| Consulta (stock, saldo, resumen de ventas) | 1 |
| Reporte en Excel/PDF | 2 |
| Factura, pedido o proforma emitida | 3 |
| Lectura de foto o nota de voz | +2 |
| Envío del documento al cliente final por WhatsApp (plantilla) | +2 |
| Conversación sin acción («hola», «gracias», preguntas de uso) | 0, con tope diario |

**Planes** (catálogo global, valores de ejemplo):

| Plan | Créditos/mes | Alcanza para… |
|---|---|---|
| Básico | 30 | ~2 facturas con envío + 15 consultas |
| Plus | 150 | ~20 facturas + reportes + consultas |
| Paquete extra | 50 / 100 | Se suman al saldo; vencen al cerrar el mes siguiente |

**Cómo se descuenta**:

1. Antes de llamar a la IA: si el saldo no alcanza para la acción mínima, se responde con el
   saldo y cómo recargar.
2. Al ejecutar la acción: **reserva** bajo `pg_advisory_xact_lock(hashtext('asistente_creditos:'
   || id_empresa))` en la misma transacción que la escritura, para que dos usuarios a la vez no
   pasen el límite.
3. Si la acción falla (SRI rechaza, el usuario dice NO, error): se **devuelve** la reserva.
4. Aviso al 80 % (WhatsApp al administrador + aviso del navbar) y al 100 %.
5. El 1.º de cada mes se asignan los créditos del plan; el saldo del plan no se acumula.

**Freno global de CaMaGaRe**: tope en dólares al mes para todo el modo compartido (suma de
`costo_estimado`). Al alcanzarlo, el modo compartido se pausa para todas las empresas y llega una
alerta al superadministrador.

## 9. Costos y cómo mantenerlos bajos

- **IA**: modelo económico en el compartido (decisión 5), con instrucciones y herramientas en
  caché (el `AnthropicProvider` ya separa `sistema_variable`). Atajos sin IA para comandos
  simples («saldo Juan», «stock martillo», «ventas hoy»).
- **Meta**: responder dentro de las 24 h desde que el usuario escribe no tiene costo de
  plantilla. Cuestan las plantillas que el sistema envía por su cuenta: código de verificación,
  envío al cliente final, avisos y reportes programados. Por eso suman créditos.
- **Medición real**: cada acción guarda tokens y `costo_estimado`; el panel del superadmin
  muestra **costo vs. créditos consumidos** por empresa para ajustar los planes con datos.

## 10. Datos (SQL nuevo, idempotente)

**Globales (sin `id_empresa`)**

- `asistente_config_global`: número central (`phone_number_id`, `waba_id`, token cifrado),
  clave de IA de CaMaGaRe cifrada, proveedor y modelo, tope mensual en USD, `pausado`.
  Credenciales cifradas con `CryptoHelper`, nunca en `config/local.php` (mismo criterio que el CRM).
- `asistente_planes`: nombre, créditos por mes, activo.
- `asistente_numeros_usuario`: `id_usuario`, `telefono_e164` (único), `codigo_hash`,
  `codigo_vence_at`, `verificado_at`, intentos, campos de auditoría y `eliminado`.

**Operativas (con `id_empresa` y campos §5)**

- `asistente_config_empresa`: modo (`apagado` | `compartido` | `propio`), `id_plan`,
  límite propio (modo propio), monto máximo por documento, horario, documentos permitidos,
  aceptación del aviso de privacidad (quién y cuándo).
- `asistente_usuarios_empresa`: qué usuarios pueden usar el asistente en la empresa.
- `asistente_conversaciones`: usuario, número de origen, número de destino (central o de la
  empresa), empresa elegida, estado, último mensaje.
- `asistente_mensajes`: entrada/salida, `wamid` (único, para deduplicar), tipo, texto, archivo.
- `asistente_propuestas`: tipo de documento, JSON de la propuesta, estado (`pendiente` |
  `confirmada` | `cancelada` | `vencida`), `vence_at`, id del documento creado.
- `asistente_acciones`: una fila por acción — herramienta, créditos, tokens, `costo_estimado`,
  modelo, resultado, documento.
- `asistente_creditos_movimientos`: `periodo`, tipo (`asignacion_plan` | `paquete` | `consumo` |
  `devolucion` | `ajuste`), créditos (+/−), referencia a la acción. El saldo es la suma.

## 11. Pantallas

Tres niveles, según de quién es la configuración:

**a) Global de CaMaGaRe — `/config/asistente-whatsapp`** (solo nivel 3, junto a
`/config/ia-agentes` y `/config/empresas-sistema`; controlador propio llamado desde
`ConfigController`, como `IaAgentesController`). Pestañas:

| Pestaña | Contenido |
|---|---|
| Número central | `phone_number_id`, `waba_id`, token (cifrado), probar conexión, plantilla del código de verificación |
| IA de CaMaGaRe | Proveedor, clave (cifrada), modelo, esfuerzo |
| Planes | Catálogo `asistente_planes` y valor en créditos de cada acción |
| Empresas | Listado de empresas con modo, plan, saldo del mes; asignar plan, cargar paquetes, ajustes |
| Consumo y costos | Costo vs. créditos por empresa y mes, tope global en USD, botón Pausar todo |

**b) Por empresa — Configuración → «Asistente WhatsApp»** (submódulo nuevo en el módulo
Configuración, junto a «Whatsapp» y «CRM»; ruta `modulos/asistente-whatsapp-config`, permisos
normales de §6). Pestañas:

| Pestaña | Contenido |
|---|---|
| General | Modo (propio editable; compartido en solo lectura, lo asigna el superadmin), aviso de privacidad |
| Usuarios | Quién puede usar el asistente y su estado de vinculación |
| Límites | Monto máximo por documento, horario, documentos permitidos, tope propio |
| Consumo | Saldo de créditos, movimientos y detalle por usuario y acción |
| Probar | Conversación simulada que no envía nada a WhatsApp ni al SRI |

En modo propio **no se duplican credenciales**: el número sale de Configuración → **Whatsapp**
(`configuracion-whatsapp`, ya existe) y la clave de IA de Comunicaciones → **IA Soporte**
(`ia_config`, ya existe). La pestaña General solo enlaza a ellas y avisa si falta alguna.

**c) Por usuario — Mi perfil → tarjeta «WhatsApp»** (`app/views/perfil/index.php`): registrar
el celular, verificar con el código, ver en qué empresas lo tiene habilitado, desvincular.

**Avisos**: saldo al 80 % / 100 % en el navbar (`ContadoresNavbarService`) para niveles 2/3 de
la empresa, y al superadmin cuando se acerque el tope global.
- **Manual**: `docs/manual/guias/asistente-whatsapp.md` (uso), `docs/manual/config/asistente-whatsapp.md`
  (configuración) y cambios en Mi perfil.
- **App iOS**: nada de esto entra en la app. La compra de paquetes vive solo en la web (§13 de
  CLAUDE.md).

## 12. Requisitos previos (webhook de WhatsApp actual)

Revisado el 16-12-2026 en `WhatsappWebhookController`:

1. **No valida la firma** `X-Hub-Signature-256` → cualquiera con la URL puede inyectar mensajes.
2. **No deduplica**: Meta reintenta si no recibe 200 a tiempo → mensajes repetidos.
3. **No verifica que la empresa esté activa** (regla de endpoints públicos, §6 de CLAUDE.md).
4. El token de acceso se guarda en claro en `empresa_whatsapp_config.access_token`.

Los cuatro se corrigen en la fase 0, antes de que el asistente pueda escribir nada. Benefician
también al chat de WhatsApp actual.

## 13. Decisiones para aprobar

1. **Modos**: apagado / compartido / propio, apagado por defecto. ¿De acuerdo?
2. **Combinaciones**: ¿solo «todo propio» o «todo compartido» (recomendado, más simple), o
   permitir número propio con IA de CaMaGaRe y al revés?
3. **Número central**: un solo número «CaMaGaRe Asistente» para todas las empresas compartidas.
   (Hay que darlo de alta en la cuenta de Meta de CaMaGaRe.)
4. **Emisión**: tras el «SÍ» se emite y va al SRI (recomendado), con monto máximo configurable
   que por encima deja borrador. Alternativa: siempre borrador y se emite desde el sistema.
5. **Modelo del modo compartido**: `claude-haiku-5-5` (recomendado, el más barato) o
   `claude-sonnet-5-5`. En el modo propio elige la empresa.
6. **Valores de créditos y planes**: los de §8 como punto de partida.
7. **Asignación del plan**: en la fase 1, el superadmin lo asigna a mano por empresa
   (recomendado). Más adelante, derivarlo del producto de la suscripción.
8. **Paquetes extra**: vencen al cerrar el mes siguiente a la compra, o no vencen.
9. **Envío al cliente final en compartido**: correo por defecto (sin costo); por WhatsApp con
   plantilla desde el número central, con +2 créditos.
10. **Notas de voz**: necesitan OpenAI (transcripción). ¿Fase 4, con clave de OpenAI de
    CaMaGaRe para el compartido?
11. **Tope global**: monto en USD/mes para todo el modo compartido (definir valor).
12. **Aviso de privacidad**: el administrador lo acepta una vez al activar el modo compartido
    (los datos pasan por la cuenta de Meta y la clave de IA de CaMaGaRe); agregarlo a los
    términos del servicio.

### 13.1 Lo aprobado (16-12-2026)

Donde la decisión ofrecía dos caminos, se toma el primero (el propuesto):

1. Modos apagado / compartido / propio, **apagado** por defecto.
2. **Todo propio o todo compartido**, sin combinaciones.
3. Un solo **número central** «CaMaGaRe Asistente».
4. Tras el «SÍ» **se emite y va al SRI**; por encima del monto máximo queda en borrador.
5. Modelo del compartido: **`claude-haiku-5-5`**.
6. Créditos y planes de §8 como punto de partida.
7. Plan asignado **a mano por el superadmin** en la fase 1.
8. Los paquetes **vencen al cerrar el mes siguiente** a la compra.
9. Envío al cliente final: **correo por defecto**; WhatsApp con plantilla, +2 créditos.
10. Notas de voz en la **fase 4**, con clave de OpenAI de CaMaGaRe.
11. Tope global en USD **configurable** en `/config/asistente-whatsapp`; el valor lo fija el
    superadmin al activar el modo compartido (sin valor, el modo compartido no arranca).
12. **Aviso de privacidad** aceptado por el administrador al activar el compartido.

## 14. Fases

| Fase | Contenido | Resultado |
|---|---|---|
| 0 | Firma, deduplicación, empresa activa y token cifrado en el webhook (§12) | Webhook seguro |
| 1 | SQL, modos, número central, vinculación, contexto de usuario sin sesión, créditos, consultas de solo lectura, pantallas de configuración | Preguntar stock, saldos y ventas |
| 2 | `generar_reporte` con los reportes existentes y sus permisos/personalización | Pedir reportes en Excel/PDF |
| 3 | Propuestas + «SÍ», facturas, pedidos, proformas, envío al cliente, lectura de fotos | Facturar desde WhatsApp |
| 4 | Notas de voz, reportes programados vía Automatizaciones, compra de paquetes | Uso diario completo |

Pruebas en cada fase con proveedor de IA falso y API de WhatsApp falsa (patrón de la fase 1 del
CRM): permisos, registros propios, empresa inactiva, saldo agotado y concurrencia de créditos,
«sí» repetido, propuesta vencida, inyección de instrucciones en texto e imágenes.

## 15. Avance

- 16-12-2026: borrador del diseño; aprobado el mismo día (§13.1).
- 16-12-2026: **fase 0 hecha en código** (sin commit):
  - SQL `database/2026-12-16_whatsapp_webhook_seguridad.sql` (columna `app_secret_cifrado`,
    `app_id` asegurada, índice de entrantes por `id_empresa + meta_message_id`).
  - `WhatsappWebhookService` (firma, empresa activa, deduplicación bajo candado) y el
    controlador reducido a recibir/responder. Modo de firma en `config/app.php` →
    `security.whatsapp_firma` (`si_hay_clave`, pasar a `obligatoria` cuando todas las
    empresas registren la clave).
  - Token y clave secreta cifrados con `App\Helpers\SecretoGuardado` (prefijo `enc1:`);
    `WhatsappConfig` con consultas preparadas y secretos descifrados en
    `obtenerConfiguracion()`; script `tools/whatsapp_cifrar_tokens.php` para los ya guardados.
  - Configuración → Whatsapp: el token ya no se muestra; nuevo campo «Clave secreta de la app».
  - Manual `docs/manual/modulos/configuracion-whatsapp.md` (nuevo).
  - Prueba `php tools/test_whatsapp_webhook.php` → TODO OK. Sin probar con Meta real.
- 16-12-2026: **fase 1 hecha en código** (sin commit):
  - SQL `database/2026-12-16_asistente_whatsapp_fase1.sql` (requiere el de la fase 0).
  - `AsistenteWhatsappService` (recepción, vinculación, cola con proceso en vivo
    `scripts/asistente_whatsapp_tiempo_real.php` + respaldo en el cron, elección de empresa,
    herramientas `buscar_cliente`, `buscar_producto`, `saldo_cliente`, `resumen_ventas` con los
    permisos del usuario vía `App\Helpers\ContextoUsuario`), `AsistenteCreditosService` (bolsas
    con candado), `AsistenteEnvioService`, `AsistenteConfigService`, `AsistenteWhatsappRules`,
    `AsistenteWhatsappRepository`.
  - Webhook: el número central va al asistente con firma siempre obligatoria; en un número de
    empresa, los «VINCULAR ######» y los usuarios vinculados con modo propio van al asistente y
    no al Chat. El GET de verificación acepta también el token del número central.
  - Pantallas: `/config/asistente-whatsapp` (nivel 3: número, IA, planes, empresas, consumo),
    `modulos/asistente-whatsapp-config` (empresa: general, usuarios, consumo) y la tarjeta de
    Mi perfil. La pestaña «Probar» de §11 y los avisos del navbar al 80/100 % se hicieron en la
    fase 2.
  - Comandos sin IA: ayuda, créditos, cambiar empresa, desvincular. Freno: 10 mensajes/min y 40
    turnos de conversación sin crédito por día y usuario.
  - Manuales: `modulos/asistente-whatsapp-config`, `config/asistente-whatsapp`,
    `guias/asistente-whatsapp`.
  - Prueba `php tools/test_asistente_whatsapp.php` → TODO OK (IA y Meta falsas, base real en
    transacción revertida). Sin probar con Meta ni Anthropic reales.
- 16-12-2026: **fase 2 hecha en código** (sin commit; sin SQL nuevo):
  - `generar_reporte` (2 créditos): `AsistenteReportesService` con lista cerrada — ventas
    (detallado/cliente/producto/día/mes/cajero), compras (detallado/proveedor/producto/día/mes),
    cuentas por cobrar (documento/cliente/antigüedad) y por pagar (documento/proveedor/antigüedad),
    Excel o PDF, rango máximo de un año. Solo se ofrecen los reportes que el usuario puede ver.
  - El archivo lo arma la **exportación existente** del reporte en un subproceso
    (`scripts/asistente_exportar_reporte.php`): sesión en memoria con el usuario y la empresa,
    `$_GET`/`$_REQUEST` con los filtros validados y `exportExcel()`/`exportPdf()` del
    controlador con la salida a `storage/tmp/asistente/`. Así respeta permisos, registros
    propios, vendedores visibles y personalización sin duplicar código. Tiempo máximo 240 s.
  - `AsistenteEnvioService::enviarDocumento()`: sube a `/{phone_number_id}/media` y manda
    `type: document`. Si falla la generación o el envío, se devuelven los créditos del reporte.
  - Topes: 2 reportes por mensaje y 20 por usuario y día (`AsistenteWhatsappRules`).
  - Pestaña **Probar** en `modulos/asistente-whatsapp-config` (`probarAjax` →
    `AsistenteWhatsappService::probar()`): IA real con los permisos del usuario, cobra igual;
    los reportes no se generan (se describen). El turno con IA quedó en `turnoIa()`, común a
    WhatsApp y Probar.
  - Navbar (`ContadoresNavbarService::avisoAsistente`): `asistente_creditos` al 80 % (niveles 2 y
    3 con el módulo) y `asistente_tope` del modo compartido (nivel 3). Caché de 60 s.
  - Prueba `php tools/test_asistente_whatsapp.php` → TODO OK, con dos generaciones reales en
    subproceso. Sin probar con Meta ni Anthropic reales.
- 16-12-2026: **fase 3 hecha en código** (sin commit):
  - SQL `database/2026-12-16_asistente_whatsapp_fase3.sql` (requiere el de la fase 1):
    `asistente_propuestas`; en `asistente_config_empresa` documentos permitidos, serie de cada uno
    y forma de pago de la factura (el `monto_maximo_documento` ya existía); en
    `asistente_mensajes` `media_id`/`media_mime` de las fotos. Aplicado en local.
  - `AsistenteDocumentosService`: la IA solo llama `preparar_documento` (factura/pedido/proforma)
    o `enviar_documento_cliente`; el servicio calcula con el precio del catálogo y el IVA de la
    serie (`IvaSubtotal::modoPunto` + `repartir`), guarda la propuesta (vence a los 10 min, solo
    vale la última) y agrega el resumen a la respuesta **tal cual**, no redactado por la IA.
    Se apartó de §6 en un punto: no hay `emitir_*` para la IA. El «SÍ»/«NO» lo atiende
    `atenderBloqueada()` **sin IA** (`AsistenteWhatsappRules::esConfirmacion`), así ningún texto
    de los datos o de una foto puede emitir.
  - Emisión con los Services de cada módulo dentro de `ContextoUsuario`: `PedidoRules::validar` +
    `PedidoService::guardarPedido`, `ProformaService::crear`, `FacturaVentaService::crear`
    (`secuencial_automatico`) + `SriEnvioService::enviarFacturaVenta` (salvo sobre el monto
    máximo: queda en borrador). Token de guardado único `wa-prop-{id}`. 3 créditos reservados
    bajo candado y devueltos si falla; antes de emitir se revalidan configuración, permiso
    «crear» y tope diario (30).
  - PDF al usuario y correo al cliente: el proceso aparte de la fase 2 ahora admite
    `exportarPdfAjax`, `pdf`, `enviarCorreoAjax` y `reenviarCorreoAjax` (POST para el correo).
  - Fotos (`AsistenteFotosService`, 2 créditos c/u, máx. 3 por mensaje): descarga de Meta
    (`AsistenteEnvioService::descargarMedio`), transcripción con `IaProviderJsonInterface` y el
    texto entra al turno marcado como dato. Notas de voz: fuera de alcance (aviso).
  - Pantalla de la empresa: sección «Documentos por WhatsApp» en General; Consumo nombra las
    acciones nuevas. Probar muestra la propuesta pero no la guarda.
  - Prueba `php tools/test_asistente_whatsapp.php` → TODO OK (sección en
    `tools/test_asistente_whatsapp_fase3.inc.php`, emisor y lector de fotos dobles). Emisión real
    de pedido, proforma y factura verificada en `ConexionEnsayo` (revertida, SRI doble): total
    igual a la propuesta, `created_by` = usuario y token repetido → mismo documento. PDF real por
    el proceso aparte verificado para factura y pedido. Sin probar con Meta ni Anthropic reales.
- 16-12-2026: **fase 4 hecha en código** (sin commit):
  - SQL `database/2026-12-16_asistente_whatsapp_fase4.sql` (requiere el de la fase 3): en
    `asistente_config_global` `openai_api_key` (cifrada), `voz_activa`, `plantilla_reporte`,
    `plantilla_reporte_idioma` y `paquetes` (JSONB); en `asistente_config_empresa` `voz_api_key`;
    tabla `asistente_solicitudes_paquete`. Aplicado en local.
  - **Notas de voz** (`AsistenteVozService`, 2 créditos c/u, máx. 2 por mensaje y 4 MB): descarga
    de Meta y transcripción con OpenAI `gpt-4o-mini-transcribe` (clave global con interruptor en
    compartido; `voz_api_key` de la empresa en propio). El texto entra al turno marcado como lo
    que dijo el usuario; si falla, se devuelven los créditos. Sin clave, el audio solo recibe el
    aviso de escribir. Un documento nunca se confirma por voz (el «SÍ» se escribe).
  - **Reportes programados**: acción `asistente_whatsapp / enviar_reporte` en Automatizaciones
    (`Handlers/AsistenteWhatsappHandler` → `AsistenteProgramadosService::enviarReporte`). Se envía
    solo a quien creó la automatización, con sus permisos (`ContextoUsuario`), período relativo
    (`AsistenteWhatsappRules::rangoPeriodo`). Dentro de las 24 h, documento libre; fuera, plantilla
    con encabezado de documento (`AsistenteEnvioService::enviarPlantillaDocumento`): la global
    `plantilla_reporte` en compartido o la elegida en la automatización en propio. Cobra 2
    (+2 con plantilla); si falla, devuelve y la ejecución queda en error con el motivo.
  - **Paquetes**: sin pago en línea. La empresa compartida (nivel ≥ 2 con modificar) solicita uno
    de la lista global; una pendiente a la vez bajo candado. El nivel 3 acredita
    (`agregarPaquete`, vence al cerrar el mes siguiente) o rechaza con motivo; `FOR UPDATE` evita
    la doble acreditación. Aviso en el navbar (`asistente_tope` con el número de solicitudes).
  - Pantallas: `/config/asistente-whatsapp` (OpenAI y voz en IA, plantilla en Número central,
    paquetes en Planes, solicitudes en Empresas) y la de la empresa (clave de voz en General,
    solicitar/cancelar paquete e historial en Consumo).
  - Prueba `php tools/test_asistente_whatsapp.php` → TODO OK (sección en
    `tools/test_asistente_whatsapp_fase4.inc.php`, transcriptor, Meta y exportación dobles).
    Sin probar con OpenAI, Meta ni Anthropic reales.
- 16-12-2026: **número compartido** (sin commit, sin SQL): el número central puede ser también
  el de una empresa (`empresa_whatsapp_config` con el mismo `phone_number_id`). El webhook valida
  la firma con la clave central y reparte por mensaje (`WhatsappWebhookService::procesarNumeroCompartido`
  + `AsistenteWhatsappService::esParaCentral`): código VINCULAR o usuario vinculado con alguna
  empresa en compartido → asistente; lo demás y los `statuses` → Chat de la empresa. Además:
  ayuda (?) por campo y paginador (25/50/100) en `/config/asistente-whatsapp` → Empresas.
- 16-12-2026: **factura en borrador + envío al SRI aparte, y cobros por WhatsApp** (sin commit):
  - SQL `database/2026-12-16_asistente_whatsapp_sri_cobros.sql` (requiere el de la fase 3):
    `asistente_propuestas.tipo` admite `enviar_sri` y `cobro`; `asistente_config_empresa` gana
    `permite_cobro` + `id_punto_cobro`. Aplicado en local. Sin el SQL, *Cobros* no aparece.
  - Factura: `emitirReal` solo la crea en borrador. Tras el SÍ, `confirmar()` crea una propuesta
    `enviar_sri` (10 min) que pregunta si se envía; el segundo SÍ llama
    `enviarFacturaSri()` (revisa que siga en borrador; si ya está autorizada no reenvía), sin
    costo extra; autorizada → PDF. NO/vencida → queda en borrador. Sobre el monto máximo no se
    pregunta. `documentosHoy`/`documentosEmitidos` excluyen `enviar_sri`.
  - Cobros: `AsistenteWhatsappRules::DOCUMENTOS['cobro'] = 'modulos/ingresos'` (permiso Crear de
    Ingresos). Herramienta `preparar_cobro` (cliente, facturas [{numero, monto?}], forma_cobro,
    referencia): pendientes de `IngresoService::getFacturasPendientes` (solo FACTURA), número
    completo o secuencial, monto ≤ saldo, forma de cobro por nombre entre las de INGRESO sin
    anticipos (si no coincide, la IA recibe la lista). Al SÍ, `emitirCobro()` arma el Ingreso
    `FACTURA_VENTA` como el módulo: transacción → `SecuencialService` (Ingresos) →
    `IngresoService::crear` (revalida saldos bajo candado) → commit → `tareasPostCommit`. PDF con
    `IngresosController::pdf`. 3 créditos.
  - Prueba `php tools/test_asistente_whatsapp.php` → TODO OK (incluye un Ingreso real dentro de la
    transacción de la prueba, que se revierte). Sin probar con Meta ni Anthropic reales.
