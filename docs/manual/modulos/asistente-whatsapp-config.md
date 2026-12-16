---
titulo: Asistente WhatsApp
resumen: Activa el asistente con inteligencia artificial que responde por WhatsApp a los usuarios de la empresa — stock, precios, saldos de clientes y ventas — y decide quién lo usa.
categoria: Configuración
ruta_modulo: modulos/asistente-whatsapp-config
tipo: modulo
visibilidad: todos
etiquetas: asistente whatsapp, bot whatsapp, inteligencia artificial, ia, chatbot, consultar por whatsapp, stock por whatsapp, saldo de clientes por whatsapp, ventas por whatsapp, créditos, creditos del asistente, modo propio, modo compartido, aviso de privacidad, habilitar usuarios
version: 1.0
orden: 12
estado: activo
---

Desde aquí la empresa activa el **asistente por WhatsApp**: un asistente con inteligencia
artificial al que los usuarios de la empresa (no los clientes) le escriben desde su celular
para consultar datos del sistema sin abrirlo. Cada usuario vincula su celular en
**Mi perfil → WhatsApp** (ver la guía *Usar el asistente por WhatsApp*).

## Qué es y para qué sirve

En esta primera versión el asistente **solo consulta**:

- **Productos**: precio sin y con IVA y stock por bodega.
- **Clientes**: identificación, teléfono y correo.
- **Saldos de clientes**: cuánto debe un cliente, lo vencido y los documentos más antiguos, o
  qué clientes deben más.
- **Ventas**: totales de facturas menos notas de crédito entre dos fechas (solo documentos de
  producción, como los demás reportes).

Todavía no crea, modifica ni envía documentos.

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
5. En la pestaña **Usuarios**, active el interruptor de cada usuario que podrá usarlo. La columna
   *Celular vinculado* muestra quién ya vinculó su celular.
6. Cada usuario habilitado vincula su celular en **Mi perfil → WhatsApp**.

## Campos del formulario

| Campo | Obligatorio | Qué significa |
|-------|-------------|---------------|
| Modo | Sí | Apagado, Propio o Compartido (este último solo lo cambia CaMaGaRe). |
| Créditos de este mes | — | Lo que queda disponible y el porcentaje usado. |
| Límite de créditos por mes | No | Solo en modo propio. Vacío = sin límite. |
| Atiende desde / Hasta | No | Fuera de ese horario el asistente responde que no está atendiendo. Puede cruzar la medianoche (22:00 a 06:00). Vacías = todo el día. |
| Aviso de privacidad | Sí, para activar | Se acepta una sola vez y queda registrado quién y cuándo. |

## Permisos

- **Ver** el módulo: ver la configuración, los usuarios y el consumo.
- **Modificar**: cambiar el modo, el horario, el límite y habilitar usuarios.
- Lo que cada usuario puede consultar por WhatsApp depende de **sus** permisos en Productos,
  Clientes, Cuentas por Cobrar y Reporte de Ventas, y de si tiene acceso total.

## Reglas de negocio

- **Créditos**: cada consulta de datos usa **1 crédito**. Saludar, agradecer o preguntar qué
  puede hacer no consume. Si la inteligencia artificial falla, el crédito se devuelve.
- Los créditos del plan se renuevan el 1.º de cada mes y **no se acumulan**. Un paquete extra
  vence al cerrar el mes siguiente a la compra. Se gasta primero lo que vence antes.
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

## Historial de cambios

- **1.0** — Versión inicial (16-12-2026): consultas de productos, clientes, saldos y ventas; modos
  propio y compartido; créditos; horario; usuarios habilitados.
