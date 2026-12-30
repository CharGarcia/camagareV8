---
titulo: Asistente WhatsApp (CaMaGaRe)
resumen: Configuración central del asistente por WhatsApp — número central, IA de CaMaGaRe, planes de créditos, modo de cada empresa y créditos extra.
categoria: Configuración
ruta_modulo: config/asistente-whatsapp
tipo: modulo
visibilidad: superadmin
etiquetas: cambiar de plan, subir de plan, no se actualizan los créditos, sin saldo después de cambiar el plan, char, asistente char, asistente whatsapp, número central, numero central, modo compartido, planes de créditos, paquetes de créditos, tope de gasto, costo ia, anthropic, haiku, webhook central, clave secreta, consumo por empresa, documentos por whatsapp, lectura de fotos, notas de voz, openai, transcripción, plantilla de reportes, solicitudes de paquetes, acreditar créditos, mismo número, número compartido, paginador de empresas, ayuda de campos
version: 1.10
orden: 0
estado: activo
---

Pantalla del superadministrador para el **modo compartido** del asistente por WhatsApp: el
número de WhatsApp y la inteligencia artificial de CaMaGaRe que usan las empresas sin número
ni IA propios, con un plan de créditos por mes. Se abre en **Configuración → Asistente
WhatsApp (CaMaGaRe)**. La configuración de cada empresa está en el artículo *Asistente WhatsApp*.

## Qué es y para qué sirve

- **Número central**: un solo número de WhatsApp Business (p. ej. «CaMaGaRe Asistente») para
  todas las empresas en modo compartido. Si un usuario trabaja con varias, el asistente le
  pregunta con cuál.
- **IA de CaMaGaRe**: la clave de Anthropic, el modelo (por defecto Claude Haiku, el más
  económico) y un **tope de gasto mensual** en dólares.
- **Planes**: créditos por mes (de inicio, Básico 30 y Plus 150).
- **Empresas**: aquí se pone a cada empresa en modo compartido con su plan y se le agregan
  créditos extra.

## Requisitos previos

1. Una app de Meta con un número de WhatsApp Business dedicado al asistente.
2. El token permanente de un usuario del sistema de Meta con permiso sobre ese número.
3. La clave de Anthropic de CaMaGaRe.

## Cómo se usa

1. **Número central**: escriba el número visible (con 593), el *Phone Number ID*, el *WABA ID*,
   el token y la **clave secreta de la app**. Invente un token de verificación.
2. En Meta, suscriba el webhook con la URL que muestra la pantalla y ese token de verificación,
   y marque el campo *messages*.
3. **IA de CaMaGaRe**: pegue la clave de Anthropic, elija el modelo y fije el **tope mensual**.
   Sin tope, el modo compartido no arranca.
4. **Planes**: revise o cree los planes.
5. **Empresas**: busque la empresa, elija *Compartido* y el plan, y guarde. Con el botón **+**
   agrega un **paquete** (vence al cerrar el mes siguiente) o una **cortesía/ajuste** (vence este
   mes).
6. **Notas de voz** (pestaña IA): pegue la clave de OpenAI y active el interruptor. Sin clave no
   se puede activar.
7. **Plantilla de reportes** (pestaña Número central): cree en Meta una plantilla de categoría
   *utilidad*, con **encabezado de documento** y tres variables en el cuerpo, en este orden:
   {{1}} reporte, {{2}} período, {{3}} empresa. Cuando Meta la apruebe, escriba aquí su nombre e
   idioma. Se usa para los reportes programados de usuarios que no escribieron en 24 horas.
8. **Paquetes** (pestaña Planes): escriba los paquetes que las empresas pueden pedir, separados
   por coma, en la forma `créditos:precio` (el precio es solo de referencia), por ejemplo
   `50:5, 100:9`. Hasta 6.

Cada campo tiene un ícono **(?)**: al pasar el mouse explica qué es y de dónde se copia en Meta,
Anthropic u OpenAI. La pestaña **Empresas** muestra 25, 50 o 100 empresas por página, con buscador
por nombre o RUC.

## Usar el mismo número de la empresa que administra el sistema

El número central puede ser el mismo que la empresa ya tiene en su *Configuración de WhatsApp*.
Copie de allí el *Identificador del número de teléfono* (Phone Number ID), el *Identificador de la
cuenta* (WABA ID) y el *Identificador de verificación*. El **token** y la **clave secreta de la
app** no se pueden copiar de esa pantalla porque están cifrados: cópielos de Meta (son los mismos
si es la misma app). No hay que tocar el webhook en Meta.

Con el número compartido, el sistema reparte cada mensaje:

- **Al asistente**: los códigos «VINCULAR######» y los mensajes de usuarios con el celular
  vinculado que tengan alguna empresa en modo compartido.
- **Al Chat de WhatsApp de la empresa**: todos los demás (clientes, proveedores, usuarios sin
  asistente) y los estados de los mensajes enviados.

La pantalla lo avisa debajo del Phone Number ID. Un usuario vinculado que quiera hablar con una
persona (soporte) debe escribir desde otro número o desvincularse con **desvincular**.

## Solicitudes de paquetes

Las empresas en modo compartido piden paquetes desde su pantalla. Aparecen en la pestaña
**Empresas → Solicitudes de paquetes por atender**, y en la barra superior sale el ícono del
asistente con el número de solicitudes.

- **Acreditar**: después de confirmar el pago, suma los créditos como paquete (vence al cerrar el
  mes siguiente). Se puede dejar una nota (por ejemplo, la factura emitida).
- **Rechazar**: pide el motivo, que la empresa ve en su historial.
- Una solicitud se atiende una sola vez; si dos personas la atienden a la vez, la segunda recibe
  el aviso de que ya fue atendida.

## Campos del formulario

| Campo | Obligatorio | Qué significa |
|-------|-------------|---------------|
| Número visible | Sí | El que ven los usuarios en Mi perfil para escribirle al asistente. |
| Phone Number ID / WABA ID | Sí | Identificadores de Meta del número central. |
| Token de acceso | Sí | Se guarda cifrado; nunca se vuelve a mostrar. Vacío = conservar. |
| Clave secreta de la app | Sí | Firma de los mensajes. Sin ella, el número central rechaza todo. |
| Token de verificación | Sí | El mismo que se pone en Meta al suscribir el webhook. |
| Clave de Anthropic | Sí | Se guarda cifrada. |
| Modelo | Sí | Haiku (económico), Sonnet u Opus. |
| Tope de gasto por mes (USD) | Sí | Al llegar, el asistente compartido se pausa para todas las empresas. |
| Pausa manual | No | Detiene el modo compartido sin borrar nada. |
| Clave de OpenAI | Para notas de voz | Se guarda cifrada. Vacío = conservar. |
| Notas de voz activas | No | Las empresas en modo compartido pueden mandar audios. |
| Plantilla de reportes / idioma | No | Nombre exacto (minúsculas, números y _) e idioma (es, es_EC…) de la plantilla aprobada. |
| Paquetes | No | Lista `créditos:precio` que ven las empresas al solicitar. |

## Permisos

Solo el **nivel 3** (superadministrador). El modo **propio** lo activa cada empresa desde su
propia pantalla; aquí solo se ve.

## Reglas de negocio

- En el número central la **firma de Meta es siempre obligatoria**: un mensaje sin firma válida
  se rechaza.
- Un plan con empresas asignadas no se puede eliminar; desactívelo.
- **Cambiar de plan rige desde ese momento**, también para el mes en curso: la empresa pasa a tener
  los créditos del plan nuevo **menos lo que ya consumió**. Ejemplo: usó los 30 del Básico y pasa a
  Plus (150): le quedan 120. Si baja a un plan menor que lo ya usado, el plan queda en 0 hasta el mes
  siguiente. Los paquetes y ajustes no se tocan.
- Lo mismo ocurre al **editar los créditos de un plan**: cambia el mes en curso de **todas** las
  empresas que lo tienen.
- **Consumo y costos** muestra, por empresa, los mensajes, créditos y el costo de IA del mes. En
  modo propio el costo lo paga la empresa y no se muestra.
- Cada cambio queda en el Log del sistema (sin los secretos).
- Al llegar al **80 % del tope mensual** en dólares, a los usuarios de nivel 3 les aparece en la
  barra superior un ícono de billetes con el porcentaje gastado (rojo al 100 %), que abre esta
  pantalla.
- Los reportes que piden los usuarios se arman en un proceso aparte del servidor con la misma
  exportación del reporte (`scripts/asistente_exportar_reporte.php`), usan el PHP configurado en
  `sri_lote_php_bin` y se envían como documento por el número que recibió el mensaje. El archivo
  temporal se borra al enviarlo.
- **Documentos (fase 3)**: cada empresa habilita en su pantalla facturas, pedidos o proformas con
  su serie. La IA solo **propone**; el «SÍ» del usuario lo atiende el sistema sin IA y emite con el
  Service del módulo, con el token de guardado único `wa-prop-{id de la propuesta}`. El PDF que
  recibe el usuario y el correo al cliente salen, en el mismo proceso aparte, de las acciones PDF y
  de correo de cada módulo.
- **Fotos**: se descargan de Meta con el token del canal (máximo 5 MB, JPG/PNG/WEBP), las
  transcribe la misma IA del turno (Anthropic) y el archivo se borra enseguida. Su costo en dólares
  se suma al del mensaje.
- **Notas de voz (fase 4)**: se descargan de Meta (máximo 4 MB), las transcribe OpenAI
  (`gpt-4o-mini-transcribe`, unos US$ 0,003 por minuto) y el audio se borra enseguida. Su costo se
  suma al del mensaje y cuenta para el tope mensual. En modo propio usa la clave de OpenAI de la
  empresa.
- **Reportes programados**: tarea de Automatizaciones que genera el reporte con los permisos de
  quien la creó y se lo envía solo a él. Dentro de las 24 horas va como documento libre; fuera de
  ellas, con la plantilla de reportes (o la que elija la empresa en modo propio).

## Integraciones con otros módulos

- El webhook es el mismo de *Configuración de WhatsApp* (`/whatsapp-webhook`): el sistema
  reconoce el número central por su *Phone Number ID*.
- El cron de cada minuto atiende la cola como respaldo del proceso en vivo.

## Errores frecuentes

- **Los usuarios escriben y no hay respuesta**: revise la clave secreta de la app (en *Errores
  del sistema* aparece «Firma inválida o sin clave secreta en el número central»), el token y la
  suscripción del webhook.
- **Responde «todavía no está activo»**: falta la clave de Anthropic o el tope mensual.
- **Responde «en pausa temporal»**: se alcanzó el tope mensual; súbalo o espere al mes siguiente.
- **Los reportes no llegan**: en *Errores del sistema* aparece «Asistente WhatsApp: no se generó el
  reporte…» (revise el PHP del servidor y el tiempo máximo de 4 minutos) o «no se pudo enviar el
  archivo…» (lo rechazó Meta; el token debe tener permiso para subir archivos).
- **El usuario no recibe el PDF del documento**: en *Errores del sistema* aparece «Asistente
  WhatsApp: no se generó el PDF…» con el motivo. El documento sí quedó emitido.
- **«No pude descargar la foto»**: el token del canal no puede leer archivos de Meta o la foto
  pasa de 5 MB.
- **Las notas de voz no se entienden**: en *Consumo* la acción aparece sin costo de voz; revise
  que la clave de OpenAI sea válida y tenga saldo.
- **Los reportes programados fallan con «…CaMaGaRe aún no configuró la plantilla de reportes»**:
  configure la plantilla en Número central.

## Historial de cambios

- **1.10** — Nuevo diseño de las pestañas, igual en todo el sistema.
- **1.9** (23-12-2026) — La clave, los planes y los créditos de CaMaGaRe también se pueden dar solo para
  Estados Financieros en **Configuración → Asistente IA de Estados Financieros → Empresas**; si allí se
  fija un tope en USD, ese gasto deja de sumar al tope de esta pantalla.
- **1.0** — Versión inicial (16-12-2026).
- **1.1** — Reportes en Excel o PDF por WhatsApp y aviso del tope en la barra superior (16-12-2026).
- **1.2** — Documentos con confirmación «SÍ», envío al cliente por correo y lectura de fotos
  (16-12-2026). Requiere `database/2026-12-16_asistente_whatsapp_fase3.sql`.
- **1.3** — Notas de voz con OpenAI, plantilla de reportes programados, paquetes y solicitudes de
  paquetes de las empresas (16-12-2026). Requiere `database/2026-12-16_asistente_whatsapp_fase4.sql`.
- **1.4** — El número central puede ser el mismo de la empresa que administra el sistema; ayuda
  **(?)** en cada campo; paginador en la pestaña Empresas (16-12-2026).
- **1.5** — El código de vinculación va todo junto (VINCULAR123456) y se reconoce sin importar
  mayúsculas, espacios ni signos (17-12-2026).
- **1.6** — El asistente se llama **Char**: se presenta así y cada respuesta por WhatsApp empieza con
  «🤖 Char» (18-12-2026).
- **1.7** — Corregido: al cambiar una empresa de plan, los créditos del mes en curso no se actualizaban
  y el aviso seguía mostrando «sin créditos» hasta el mes siguiente (23-12-2026).
- **1.8** — Corregido: en esta pantalla el selector de empresas de la barra superior mostraba solo la
  empresa actual (23-12-2026).
