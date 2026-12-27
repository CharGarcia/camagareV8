---
titulo: Formulario de contacto de la web
resumen: Cómo llegan al correo los mensajes que se escriben en www.camagare.com.ec y qué revisar si dejan de llegar.
categoria: Configuración
tipo: guia
visibilidad: superadmin
etiquetas: robots, bots, spam, correo basura, formulario de contacto, contacto web, mensajes de la web, no llegan los mensajes, no pudimos enviar el mensaje, correo de la web, camagare.com.ec, clientes nuevos, whatsapp
version: 1.0
orden: 90
estado: activo
---

El formulario de **www.camagare.com.ec/contacto/** envía cada mensaje a este sistema, y el
sistema lo manda por correo a **info@camagare.com**. La web está en otro servidor que no
tiene correo saliente, por eso no lo envía ella misma.

## Qué llega en el correo

- El asunto dice *Nuevo mensaje desde la web* y el nombre de la persona.
- Trae su nombre, correo, teléfono, la fecha y el mensaje.
- Al **responder**, se le contesta directamente a quien escribió.

Los mensajes **no se guardan** en el sistema: solo llegan por correo.

## Requisitos previos

- La configuración de correo **notificaciones** del sistema debe estar funcionando. Es la
  misma de los demás avisos.

## Límites contra el correo basura

- Hasta **5 mensajes por hora** desde una misma conexión y **60 por hora** en total.
- **Clave de un solo uso**: la página la pide al sistema cuando alguien empieza a escribir. Sin
  ella, vencida (2 horas) o ya usada, el mensaje se rechaza. Un robot que envía directamente,
  sin abrir la página, no pasa.
- **Tiempo mínimo**: se rechaza lo que llega antes de 3 segundos. La página espera sola lo que
  falte, así que una persona no lo nota.
- **Enlaces**: hasta 2 en el mensaje y ninguno en el nombre.
- Un campo invisible descarta a los robots que lo llenan.

El visitante no tiene que resolver ninguna prueba. Un robot avanzado que use un navegador real
podría pasar; en ese caso lo frenan los límites por hora.

## Errores frecuentes

- **«No pudimos enviar el mensaje en este momento»**: falló el envío del correo. El visitante
  ve un enlace para mandar el mismo mensaje por WhatsApp. Revise el motivo en *Errores del
  sistema* y la clave del correo de notificaciones.
- **«No pudimos comprobar el envío»**: la clave venció o ya se usó. La página pide otra y lo
  reintenta sola una vez; si se repite, basta con recargar la página.
- **«Quita los enlaces del mensaje»**: el texto trae más enlaces de los permitidos.
- **«Recibimos varios mensajes seguidos»**: se llegó al límite por hora.
- **El visitante ve que se envió, pero no llega**: revise la carpeta de spam.

## Historial de cambios

- **1.0** (27-12-2026) — El sistema envía los mensajes del formulario de la web.
