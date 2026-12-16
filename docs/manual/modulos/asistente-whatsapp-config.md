---
titulo: Asistente WhatsApp
resumen: Activa el asistente con inteligencia artificial que responde por WhatsApp a los usuarios de la empresa — stock, precios, saldos de clientes, ventas y reportes en Excel o PDF —, decide quién lo usa y pruébalo desde el sistema.
categoria: Configuración
ruta_modulo: modulos/asistente-whatsapp-config
tipo: modulo
visibilidad: todos
etiquetas: asistente whatsapp, bot whatsapp, inteligencia artificial, ia, chatbot, consultar por whatsapp, stock por whatsapp, saldo de clientes por whatsapp, ventas por whatsapp, créditos, creditos del asistente, modo propio, modo compartido, aviso de privacidad, habilitar usuarios, reportes por whatsapp, probar asistente, aviso de créditos
version: 1.1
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

## Probar el asistente sin WhatsApp

La pestaña **Probar** es una conversación con el asistente dentro del sistema: escriba como lo
haría por WhatsApp y vea qué respondería.

- Responde con **sus** permisos, igual que a usted por WhatsApp. Para probar, usted debe estar
  habilitado en la pestaña **Usuarios**.
- Usa la inteligencia artificial real, así que las consultas de datos **consumen créditos**
  (debajo de cada respuesta se indica cuántos).
- Los reportes **no** se generan en la prueba: el asistente solo dice qué archivo enviaría, sin
  costo.
- El botón con la flecha circular empieza una conversación nueva.

## Aviso de créditos en la barra superior

Cuando la empresa usó el **80 %** de sus créditos del mes, a los usuarios de nivel 2 y 3 con
este módulo les aparece en la barra superior un ícono de robot con el porcentaje usado (rojo al
llegar al 100 %). Al pulsarlo abre la pestaña **Consumo**.

## Campos del formulario

| Campo | Obligatorio | Qué significa |
|-------|-------------|---------------|
| Modo | Sí | Apagado, Propio o Compartido (este último solo lo cambia CaMaGaRe). |
| Créditos de este mes | — | Lo que queda disponible y el porcentaje usado. |
| Límite de créditos por mes | No | Solo en modo propio. Vacío = sin límite. |
| Atiende desde / Hasta | No | Fuera de ese horario el asistente responde que no está atendiendo. Puede cruzar la medianoche (22:00 a 06:00). Vacías = todo el día. |
| Aviso de privacidad | Sí, para activar | Se acepta una sola vez y queda registrado quién y cuándo. |

En **Consumo**, la columna *Consulta* dice *Reporte* cuando el mensaje generó un archivo.

## Permisos

- **Ver** el módulo: ver la configuración, los usuarios y el consumo.
- **Modificar**: cambiar el modo, el horario, el límite y habilitar usuarios.
- Lo que cada usuario puede consultar por WhatsApp depende de **sus** permisos en Productos,
  Clientes, Cuentas por Cobrar y Reporte de Ventas, y de si tiene acceso total.
- Los reportes que puede pedir son los que puede **ver**: Reporte de Ventas, Reporte de Compras,
  Cuentas por Cobrar y Cuentas por Pagar. El archivo respeta además los vendedores que puede
  ver y la personalización de columnas de la empresa y del usuario.
- **Probar** lo puede usar quien ve el módulo y está habilitado en Usuarios.

## Reglas de negocio

- **Créditos**: cada consulta de datos usa **1 crédito** y cada reporte en Excel o PDF, **2**.
  Saludar, agradecer o preguntar qué puede hacer no consume. Si la inteligencia artificial falla,
  o el reporte no se puede generar o enviar, los créditos se devuelven.
- **Reportes**: hasta 2 por mensaje y 20 por usuario y día; en ventas y compras, un período de
  hasta un año. Salen solo documentos de producción.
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
- **1.1** — Reportes en Excel o PDF por WhatsApp (2 créditos), pestaña **Probar** y aviso de
  créditos al 80 % en la barra superior (16-12-2026).
