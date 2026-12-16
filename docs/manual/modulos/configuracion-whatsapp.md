---
titulo: Configuración de WhatsApp
resumen: Conecta el número de WhatsApp Business de la empresa con el sistema (Meta Cloud API) y protege el webhook.
categoria: Configuración
ruta_modulo: modulos/configuracion-whatsapp
tipo: modulo
visibilidad: todos
etiquetas: whatsapp, configurar whatsapp, meta, cloud api, token, identificador de acceso, clave secreta de la app, app secret, webhook, firma, phone number id, waba, avisos de mensajes no leidos
version: 1.3
orden: 10
estado: activo
---

En esta pantalla se conecta el número de **WhatsApp Business** de la empresa con el
sistema. Sin esta conexión no funcionan el Chat de WhatsApp, las Plantillas, las
Campañas ni el envío de facturas, proformas u órdenes por WhatsApp.

## Qué es y para qué sirve

El sistema usa la **WhatsApp Cloud API** de Meta. Cada empresa registra aquí los datos de
su app de Meta y de su número. Con ellos el sistema envía mensajes y recibe, por el
**webhook**, los mensajes que escriben los clientes.

## Requisitos previos

- Una app en **Meta for Developers** con el producto WhatsApp agregado.
- Un número de WhatsApp Business dado de alta en esa app.
- Un **token permanente** (de un usuario del sistema de Meta Business), no el temporal de 24 horas.

## Cómo se usa

1. Copie de Meta los datos que pide el formulario (ver la tabla de campos) y pulse
   **Guardar configuración**.
2. Pulse **Probar conexión** para comprobar que el token y la cuenta son válidos.
3. En Meta → WhatsApp → Configuración, registre el webhook con la **URL de devolución de
   llamada** que muestra la pantalla y el mismo **Identificador de verificación**, y
   suscríbase al campo `messages`.
4. Registre la **Clave secreta de la app**: es la que permite comprobar que los mensajes que
   llegan los envió Meta.

## Campos del formulario

| Campo | Obligatorio | Qué significa |
|-------|-------------|---------------|
| Identificador del número de teléfono | Sí | El *Phone number ID* del número en Meta |
| Identificador de la cuenta de WhatsApp Business | Sí | El *WABA ID* |
| App ID | Sí | El ID de la app de Meta (Configuración → Básica) |
| Identificador de acceso | Sí, la primera vez | El token permanente. Se guarda **cifrado** y no se vuelve a mostrar: la pantalla solo indica que está guardado y sus últimos caracteres. Déjelo vacío para conservarlo; escriba uno nuevo para reemplazarlo |
| Clave secreta de la app | Recomendado | La *App Secret* (Meta → tu App → Configuración de la app → Básica → Mostrar). Se guarda cifrada y tampoco se vuelve a mostrar |
| Identificador de verificación | Sí | Una frase secreta que usted inventa y escribe igual en Meta al registrar el webhook |

## Permisos

Ver para entrar y probar la conexión; crear o modificar para guardar los datos y los avisos
de mensajes no leídos.

## Reglas de negocio

- **Secretos cifrados**: el token y la clave secreta se guardan cifrados y nunca vuelven a
  la pantalla ni al navegador.
- **Firma de Meta**: si la empresa registró la clave secreta, cada mensaje que llega al
  webhook se verifica con la firma de Meta; uno con firma inválida se descarta. Mientras
  una empresa no registre la clave, sus mensajes se siguen recibiendo, pero el sistema
  avisa en esta pantalla. Más adelante la clave pasará a ser obligatoria.
- **Mensajes repetidos**: si Meta reenvía un mensaje (lo hace cuando no recibe respuesta a
  tiempo), el sistema lo guarda una sola vez.
- **Empresa inactiva**: si la empresa está inactiva, los mensajes que lleguen a su número
  se ignoran.
- **Número compartido con el asistente de CaMaGaRe**: si este número es también el número
  central del Asistente WhatsApp, los mensajes de los usuarios vinculados al asistente (y los
  códigos «VINCULAR») los atiende el asistente y no aparecen en el Chat; los de los clientes
  siguen llegando al Chat como siempre.

## Integraciones con otros módulos

Chat de WhatsApp, Plantillas de WhatsApp, Campañas de WhatsApp, envío de documentos
(Facturas de Venta, Proformas, Taller) y los avisos de mensajes no leídos de Automatizaciones.

## Errores frecuentes

- **«Los campos de Token, Phone ID, WABA ID y App ID son obligatorios»**: falta alguno de
  esos datos. El token solo es obligatorio la primera vez; después puede dejarlo vacío.
- **Los clientes escriben y en el Chat no aparece nada**: revise en Meta que el webhook
  tenga la URL y el identificador de verificación correctos y que esté suscrito a
  `messages`. Si registró la clave secreta, compruebe que sea la de **la misma app** del
  número: con otra clave la firma no coincide y los mensajes se descartan.
- **«Probar conexión» falla después de una actualización del sistema**: vuelva a pegar el
  token y guarde.

## Historial de cambios

- **1.3** — 16-12-2026: el número de la empresa puede ser también el número central del
  Asistente WhatsApp (los usuarios vinculados van al asistente; los clientes, al Chat).
- **1.2** — 16-12-2026: si la empresa activa el **Asistente WhatsApp** en modo propio, los
  mensajes de sus usuarios vinculados (y los códigos «VINCULAR») los atiende el asistente y no
  aparecen en el Chat. Ver el artículo *Asistente WhatsApp*.
- **1.1** — 16-12-2026: el token se guarda cifrado y ya no se muestra; nuevo campo
  **Clave secreta de la app** para verificar la firma de Meta en el webhook; los mensajes
  repetidos se guardan una sola vez y los números de empresas inactivas se ignoran.
- **1.0** — Versión inicial.
