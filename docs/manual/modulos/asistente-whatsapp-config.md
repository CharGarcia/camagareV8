---
titulo: Asistente WhatsApp
resumen: Activa el asistente con inteligencia artificial que responde por WhatsApp a los usuarios de la empresa — stock, precios, saldos de clientes, ventas y reportes en Excel o PDF —, decide quién lo usa y pruébalo desde el sistema.
categoria: Configuración
ruta_modulo: modulos/asistente-whatsapp-config
tipo: modulo
visibilidad: todos
etiquetas: char, asistente char, asistente whatsapp, bot whatsapp, inteligencia artificial, ia, chatbot, consultar por whatsapp, stock por whatsapp, saldo de clientes por whatsapp, ventas por whatsapp, créditos, creditos del asistente, modo propio, modo compartido, aviso de privacidad, habilitar usuarios, reportes por whatsapp, probar asistente, aviso de créditos, facturar por whatsapp, pedidos por whatsapp, proformas por whatsapp, confirmar con sí, monto máximo, serie por whatsapp, foto de pedido, notas de voz, clave de openai, audio, paquete de créditos, comprar créditos, solicitar créditos, más créditos, reportes programados, cobro por whatsapp, cobrar facturas por whatsapp, ingreso por whatsapp, enviar al sri por whatsapp, factura en borrador
version: 1.10
orden: 12
estado: activo
---

Desde aquí la empresa activa el **asistente por WhatsApp**: un asistente con inteligencia
artificial al que los usuarios de la empresa (no los clientes) le escriben desde su celular
para consultar datos del sistema sin abrirlo. Cada usuario vincula su celular en
**Mi perfil → WhatsApp** (ver la guía *Usar el asistente por WhatsApp*).

## Qué es y para qué sirve

El asistente **consulta** datos, **envía reportes** y, si la empresa lo habilita, **emite
facturas, pedidos y proformas** que el usuario confirma con **SÍ**:

- **Productos**: precio sin y con IVA y stock por bodega.
- **Clientes**: identificación, teléfono y correo.
- **Saldos de clientes**: cuánto debe un cliente, lo vencido y los documentos más antiguos, o
  qué clientes deben más.
- **Ventas**: totales de facturas menos notas de crédito entre dos fechas (solo documentos de
  producción, como los demás reportes).

- **Reportes** en Excel o PDF: ventas, compras, cuentas por cobrar y por pagar.
- **Documentos** (opcional, ver abajo): factura, pedido y proforma, con su PDF por el chat y el
  envío por correo al cliente.
- **Fotos**: lee la foto de una lista o pedido escrito para armar la propuesta.

No anula, elimina ni modifica documentos emitidos, ni hace notas de crédito, egresos o pagos.

El asistente trabaja **con los permisos de cada usuario**: si alguien no puede ver Cuentas por
Cobrar en el sistema, tampoco puede preguntar saldos por WhatsApp, y quien solo ve sus propios
registros recibe solo esos.

## Requisitos previos

Hay dos formas de tenerlo (el **modo**):

| Modo | Número de WhatsApp | Inteligencia artificial | Créditos |
|------|--------------------|-------------------------|----------|
| **Compartido** | El número central de CaMaGaRe | La de CaMaGaRe | Plan mensual que asigna CaMaGaRe |
| **Propio** | El de la empresa (*Configuración de WhatsApp*) | La clave de Anthropic de la empresa (*IA Soporte → Configuración*) | Sin límite, o el límite que la empresa fije |

- El **modo compartido** lo activa CaMaGaRe: pídalo a soporte. Es la opción para empresas sin
  número de WhatsApp Business propio o con poco movimiento.
- El **modo propio** lo activa la empresa aquí, después de configurar su número y su IA.

## Cómo se usa

1. En la pestaña **General**, elija el modo (si su empresa está en compartido, ya viene puesto).
2. Lea el **aviso de privacidad** y marque que lo acepta. Sin eso el asistente no se activa.
3. Opcional: fije un **horario** de atención y, en modo propio, un **límite de créditos** por mes.
4. Pulse **Guardar**.
5. En la pestaña **Usuarios**, active el interruptor de cada usuario que podrá usarlo (mientras
   no haya ninguno, la pantalla muestra el aviso *El asistente está activo, pero ningún usuario
   está habilitado*, y en **Mi perfil** el usuario ve que le falta ser habilitado). La columna
   *Celular vinculado* muestra quién ya vinculó su celular.
6. Cada usuario habilitado vincula su celular en **Mi perfil → WhatsApp**.

## Documentos por WhatsApp

En la pestaña **General**, la sección **Documentos por WhatsApp** decide qué puede emitirse:

1. Active **Permitir facturas**, **pedidos**, **proformas** o **cobros** y elija la **serie**
   (punto de emisión) con que se numerará cada uno. La serie de los cobros debe tener configurado
   el secuencial de **Ingresos** (Empresa → Secuenciales).
2. Elija la **forma de pago** que llevarán las facturas.
3. Opcional: un **monto máximo por factura**. Una factura que lo supere queda en **borrador** y
   el asistente no ofrece enviarla al SRI.

Cómo funciona para el usuario:

- El asistente arma una **propuesta** con los precios del catálogo y el IVA calculado con la
  configuración de facturación del establecimiento de esa serie, y la muestra completa.
- El documento se emite **solo** cuando el usuario responde **SÍ** (o **NO** para cancelar). Esa
  respuesta la atiende el sistema directamente, sin pasar por la inteligencia artificial.
- Solo vale la **última** propuesta y vence a los **10 minutos**.
- Al confirmar se usa el mismo proceso del módulo (Facturas de Venta, Pedidos o Proformas): se
  vuelven a validar stock, período, secuencial e IVA; queda creado por el usuario y en la
  auditoría. Un «sí» repetido no crea otro documento.
- Las facturas se guardan en **borrador** con el primer **SÍ**. Luego el asistente pregunta si
  la envía al SRI: con un segundo **SÍ** la envía (autorizada, el usuario recibe el PDF y el
  cliente el correo); con **NO** o pasados 10 minutos queda en borrador para enviarla desde
  Facturas de Venta. Si alguien ya la envió desde el sistema, no se vuelve a enviar. El envío no
  consume créditos adicionales.
- Los **cobros** (*Juan pagó $50 en efectivo de la factura 123*): el asistente busca las facturas
  pendientes del cliente, arma la propuesta (factura, monto o saldo completo, forma de cobro) y,
  con **SÍ**, crea un **Ingreso** con el mismo proceso del módulo Ingresos (saldo revalidado al
  guardar, período, secuencial, asiento). Requiere el permiso **Crear** de Ingresos. Cobra facturas
  de venta y saldos iniciales de cartera; recibos, anticipos y anulaciones se hacen en el sistema.
- El usuario recibe el **PDF** por el chat y puede pedir que se envíe al **correo del cliente**
  (también con propuesta y **SÍ**).

## Notas de voz

Los usuarios pueden mandar **notas de voz** en lugar de escribir; el asistente las transcribe y
las atiende como un texto (2 créditos cada una).

- **Modo compartido**: las activa CaMaGaRe para todas las empresas. En **General** se ve si están
  activas.
- **Modo propio**: en **General → Notas de voz**, pegue una **clave de OpenAI** de la empresa
  (empieza con `sk-`). Se guarda cifrada y no se vuelve a mostrar (solo sus últimos caracteres).
  El costo de transcripción (unos US$ 0,003 por minuto) lo cobra OpenAI a la empresa. Para
  desactivarlas, marque **Quitar la clave** y guarde.

Un documento nunca se confirma por voz: el **SÍ** se escribe.

## Pedir más créditos (paquetes)

Solo en **modo compartido**. En la pestaña **Consumo**, un administrador (nivel 2 o 3 con permiso
de modificar) elige uno de los paquetes que ofrece CaMaGaRe, agrega una nota si quiere (por
ejemplo, cómo pagó) y pulsa **Solicitar**.

- El pago se coordina con CaMaGaRe; desde el sistema no se cobra nada.
- Solo puede haber **una solicitud pendiente** a la vez; mientras tanto se puede **cancelar**.
- Cuando CaMaGaRe la acredita, los créditos se suman al saldo y vencen al cerrar el mes
  siguiente. Si la rechaza, el motivo aparece en la columna *Respuesta*.

## Reportes programados

Desde **Automatizaciones**, módulo **Asistente WhatsApp**, tarea **Enviar reporte por WhatsApp**,
cada usuario habilitado puede programar un reporte que le llegue a su celular (ver la guía
*Usar el asistente por WhatsApp*). Cada envío cobra 2 créditos, o 4 si va con plantilla porque el
usuario no escribió al asistente en las últimas 24 horas. En modo propio, la automatización debe
tener elegida una **plantilla aprobada con encabezado de documento** y tres variables en el
cuerpo: reporte, período y empresa.

## Probar el asistente sin WhatsApp

La pestaña **Probar** es una conversación con el asistente dentro del sistema: escriba como lo
haría por WhatsApp y vea qué respondería.

- Responde con **sus** permisos, igual que a usted por WhatsApp. Para probar, usted debe estar
  habilitado en la pestaña **Usuarios**.
- Usa la inteligencia artificial real, así que las consultas de datos **consumen créditos**
  (debajo de cada respuesta se indica cuántos).
- Los reportes **no** se generan en la prueba: el asistente solo dice qué archivo enviaría, sin
  costo.
- Las propuestas de documentos se **muestran** pero no se pueden confirmar: en la prueba nunca se
  emite nada.
- El botón con la flecha circular empieza una conversación nueva.

## Aviso de créditos en la barra superior

Cuando la empresa usó el **80 %** de sus créditos del mes, a los usuarios de nivel 2 y 3 con
este módulo les aparece en la barra superior un ícono de robot con el porcentaje usado (rojo al
llegar al 100 %). Al pulsarlo abre la pestaña **Consumo**.

## Campos del formulario

Cada campo tiene un ícono **(?)**: al pasar el mouse explica para qué sirve.

| Campo | Obligatorio | Qué significa |
|-------|-------------|---------------|
| Modo | Sí | Apagado, Propio o Compartido (este último solo lo cambia CaMaGaRe). |
| Créditos de este mes | — | Lo que queda disponible y el porcentaje usado. |
| Límite de créditos por mes | No | Solo en modo propio. Vacío = sin límite. |
| Atiende desde / Hasta | No | Fuera de ese horario el asistente responde que no está atendiendo. Puede cruzar la medianoche (22:00 a 06:00). Vacías = todo el día. |
| Aviso de privacidad | Sí, para activar | Se acepta una sola vez y queda registrado quién y cuándo. |
| Permitir facturas / pedidos / proformas / cobros | No | Habilita ese documento por WhatsApp. Exige elegir su serie. *Cobros* aparece cuando se aplicó su SQL. |
| Serie | Sí, si se permite | Punto de emisión activo con el que se numera el documento. |
| Forma de pago de las facturas | Sí | Forma de pago del SRI que llevan las facturas emitidas por WhatsApp. |
| Monto máximo por factura | No | Sobre este total la factura queda en borrador y no se ofrece enviarla al SRI. Vacío = sin límite. |
| Clave de OpenAI (notas de voz) | No | Solo en modo propio. Vacío = conservar la guardada. |
| Paquete / Nota (Consumo) | — | Solo en modo compartido: el paquete que se pide a CaMaGaRe y un comentario. |

En **Consumo**, la columna *Consulta* dice *Reporte* cuando el mensaje generó un archivo,
*Propuesta* cuando armó un documento, *Factura*, *Pedido* o *Proforma* al emitirlo, *Envío al
SRI* al enviar la factura, *Propuesta de cobro* y *Cobro* en los cobros, *Correo al cliente* al
enviarlo, *Foto* cuando leyó una foto, *Nota de voz* cuando escuchó un audio y
*Reporte programado* cuando lo envió una automatización.

## Permisos

- **Ver** el módulo: ver la configuración, los usuarios y el consumo.
- **Modificar**: cambiar el modo, el horario, el límite y habilitar usuarios.
- **Solicitar o cancelar paquetes**: nivel 2 o 3 con permiso de modificar.
- La pestaña **Usuarios** muestra a los usuarios asignados a la empresa y, siempre, a los
  superadministradores (nivel 3), que tienen acceso a todas las empresas.
- Lo que cada usuario puede consultar por WhatsApp depende de **sus** permisos en Productos,
  Clientes, Cuentas por Cobrar y Reporte de Ventas, y de si tiene acceso total.
- Los reportes que puede pedir son los que puede **ver**: Reporte de Ventas, Reporte de Compras,
  Cuentas por Cobrar y Cuentas por Pagar. El archivo respeta además los vendedores que puede
  ver y la personalización de columnas de la empresa y del usuario.
- **Probar** lo puede usar quien ve el módulo y está habilitado en Usuarios.
- Para emitir un documento por WhatsApp, el usuario necesita además el permiso **Crear** de
  Facturas de Venta, Pedidos o Proformas. Busca solo los clientes que puede ver (los suyos si no
  tiene acceso total).

## Reglas de negocio

- **Créditos**: cada consulta de datos usa **1 crédito**; cada reporte en Excel o PDF y cada
  foto leída o nota de voz escuchada, **2**; cada documento emitido o cobro registrado, **3**
  (enviar la factura al SRI no cobra más); enviarlo por correo al
  cliente, **1**; un reporte programado, **2** (más **2** si va con plantilla).
  Saludar, agradecer o preguntar qué puede hacer no consume. Si la inteligencia artificial falla,
  o el reporte, la foto o el documento no se pueden hacer, los créditos se devuelven.
- **Documentos**: hasta 30 líneas por documento y 30 documentos por usuario y día. Lo que
  escribe el usuario, los datos del sistema y el texto de las fotos son datos, nunca órdenes para
  el asistente: solo un **SÍ** del usuario emite.
- **Reportes**: hasta 2 por mensaje y 20 por usuario y día; en ventas y compras, un período de
  hasta un año. Salen solo documentos de producción.
- Los créditos del plan se renuevan el 1.º de cada mes y **no se acumulan**. Un paquete extra
  vence al cerrar el mes siguiente a la compra. Se gasta primero lo que vence antes.
- Si CaMaGaRe le cambia el plan (o, en modo propio, usted cambia el límite del mes), el valor nuevo
  rige **desde ese momento**, menos lo que ya se consumió en el mes.
- Al quedar menos del 20 %, el asistente lo avisa al final de cada respuesta. Sin créditos,
  responde que se llegó al límite.
- Un usuario puede enviar hasta 10 mensajes por minuto y 40 mensajes de conversación (sin
  consultar datos) por día.
- Solo responde a celulares **vinculados** a un usuario activo y habilitado en la empresa.
- Comandos que no consumen créditos: **ayuda**, **créditos**, **cambiar empresa** y
  **desvincular**.

## Integraciones con otros módulos

- **Configuración de WhatsApp**: en modo propio, los mensajes de usuarios vinculados que llegan
  al número de la empresa los atiende el asistente y **no** aparecen en el Chat de WhatsApp. Los
  mensajes de clientes siguen llegando al Chat como siempre.
- **IA Soporte → Configuración**: en modo propio, el asistente usa esa clave de Anthropic.

## Errores frecuentes

- **El asistente responde «Este número no está vinculado»**: el usuario no vinculó su celular, o
  lo vinculó con otro número. Debe hacerlo en Mi perfil → WhatsApp.
- **Responde «Tu usuario no tiene el asistente habilitado»**: active al usuario en la pestaña
  Usuarios.
- **Responde «La IA de esta empresa no está configurada con Anthropic»**: en modo propio, revise
  IA Soporte → Configuración (proveedor Anthropic, clave y activo).
- **No responde nada en modo propio**: revise que la Configuración de WhatsApp tenga la clave
  secreta de la app y que el webhook esté suscrito en Meta.
- **«Elija la serie con la que se emitirá…»** al guardar: para permitir un documento hay que
  elegir su serie.
- **«La serie configurada para este documento ya no está activa»**: se desactivó el punto de
  emisión; elija otra serie en General.
- **La factura quedó en borrador**: el usuario respondió NO al envío al SRI, dejó pasar 10
  minutos o la factura superó el monto máximo; revísela y envíela desde Facturas de Venta.
- **Un cobro responde «…secuencial…»**: la serie elegida para los cobros no tiene el secuencial
  de Ingresos; configúrelo o elija otra serie.
- **«La empresa no tiene formas de cobro configuradas»**: cree al menos una en Formas de Cobros y
  Pagos (para Ingresos).
- **«La clave de OpenAI debe empezar con sk-»**: copie la clave completa desde la cuenta de
  OpenAI de la empresa.
- **«Ya hay una solicitud pendiente…»**: espere la respuesta de CaMaGaRe o cancélela.
- **El reporte programado sale con error «…no escribió al asistente en las últimas 24 h…»**:
  elija una plantilla en la automatización (modo propio) o pida a CaMaGaRe que configure la suya
  (modo compartido).

## Historial de cambios

- **1.10** — Nuevo diseño de las pestañas, igual en todo el sistema.
- **1.0** — Versión inicial (16-12-2026): consultas de productos, clientes, saldos y ventas; modos
  propio y compartido; créditos; horario; usuarios habilitados.
- **1.1** — Reportes en Excel o PDF por WhatsApp (2 créditos), pestaña **Probar** y aviso de
  créditos al 80 % en la barra superior (16-12-2026).
- **1.2** — Documentos por WhatsApp: facturas, pedidos y proformas con confirmación **SÍ**, serie,
  forma de pago y monto máximo; envío al cliente por correo y lectura de fotos (16-12-2026).
- **1.3** — Notas de voz (clave de OpenAI en modo propio), solicitud de paquetes de créditos en
  Consumo y reportes programados desde Automatizaciones (16-12-2026).
- **1.4** — Los superadministradores aparecen siempre en Usuarios, aunque no tengan la empresa
  asignada, y pueden vincular su celular; ayuda **(?)** en cada campo (16-12-2026).
- **1.5** — La factura se guarda en borrador y el asistente pregunta si la envía al SRI (segundo
  **SÍ**); **cobros** de facturas de venta por WhatsApp con su serie de Ingresos (16-12-2026).
- **1.6** — Aviso cuando el asistente está activo sin usuarios habilitados; Mi perfil muestra al
  usuario las empresas donde le falta ser habilitado, y solo vincula quien está habilitado (17-12-2026).
- **1.7** — El asistente se llama **Char**: se presenta así y cada respuesta por WhatsApp empieza con
  «🤖 Char» (18-12-2026).
- **1.8** — Los cobros por WhatsApp incluyen los **saldos iniciales** de cartera (21-12-2026).
- **1.9** — El cambio de plan o de límite se refleja de inmediato en los créditos del mes (23-12-2026).
