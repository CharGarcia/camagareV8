---
titulo: Asistente WhatsApp (CaMaGaRe)
resumen: Configuración central del asistente por WhatsApp — número central, IA de CaMaGaRe, planes de créditos, modo de cada empresa y créditos extra.
categoria: Configuración
ruta_modulo: config/asistente-whatsapp
tipo: modulo
visibilidad: superadmin
etiquetas: asistente whatsapp, número central, numero central, modo compartido, planes de créditos, paquetes de créditos, tope de gasto, costo ia, anthropic, haiku, webhook central, clave secreta, consumo por empresa
version: 1.1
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

## Permisos

Solo el **nivel 3** (superadministrador). El modo **propio** lo activa cada empresa desde su
propia pantalla; aquí solo se ve.

## Reglas de negocio

- En el número central la **firma de Meta es siempre obligatoria**: un mensaje sin firma válida
  se rechaza.
- Un plan con empresas asignadas no se puede eliminar; desactívelo.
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

## Historial de cambios

- **1.0** — Versión inicial (16-12-2026).
- **1.1** — Reportes en Excel o PDF por WhatsApp y aviso del tope en la barra superior (16-12-2026).
