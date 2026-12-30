---
titulo: Seguimiento a clientes
resumen: Llame a sus clientes después de la venta, recupere a los que dejaron de comprar y resuelva sus reclamos.
categoria: Ventas
ruta_modulo: modulos/seguimiento-clientes
tipo: modulo
visibilidad: todos
etiquetas: postventa, post venta, llamadas a clientes, encuesta, satisfacción, satisfaccion, calificación, reclamos, quejas, recuperar clientes, clientes perdidos, dejó de comprar, fidelización, excluir cliente, no llamar, guion
version: 2.1
orden: 31
estado: activo
---

Este módulo le dice a qué clientes llamar después de una venta, qué preguntarles
y qué reclamos quedaron por resolver. Trabaja con sus clientes y sus facturas.

## Qué es y para qué sirve

- Saber cómo le fue al cliente unos días después de su **primera compra**.
- Recuperar a los clientes que **dejaron de comprar**, viendo cuánto le compraban.
- Convertir cada **reclamo** en un pendiente con responsable y fecha límite.

La pantalla tiene dos pestañas:

| Pestaña | Qué muestra |
|---|---|
| **Llamadas** | Clientes por llamar e historial de llamadas |
| **Pendientes** | Reclamos y sugerencias por resolver |

Cada empresa ve solo a sus clientes y tiene su propia configuración, su guion y
sus preguntas.

## Requisitos previos

- Tener clientes en el módulo **Clientes**, con teléfono o correo.
- Tener facturas autorizadas por el SRI en producción.
- Para enviar correos, tener configurado el correo de la empresa.
- Para atender llamadas se necesita el permiso **Modificar**.

## Cómo se arma la lista por llamar

La lista se llena sola con sus facturas autorizadas. Se revisa al abrir la
pantalla o al terminar una acción, cada 6 horas como mínimo.

| Motivo | Cuándo entra el cliente |
|--------|--------|
| Primera compra | A los 5 días de su primera factura |
| Dejó de comprar | Con 60 días o más desde su última factura |
| Periódico | Sigue comprando y pasaron 180 días desde el último formulario respondido |

- Entran como máximo **10 clientes por día**, primero los de primera compra.
- Entre una llamada y otra al mismo cliente pasan al menos **60 días**.
- A quien dejó de comprar se lo llama **una sola vez**, salvo que vuelva a comprar.
- No entran el Consumidor final, los clientes inactivos, los que no tienen teléfono ni correo y los que no compran hace más de 2 años.
- Si el cliente tiene un vendedor asignado, la llamada le toca a ese vendedor cuando tiene permiso en el módulo.

Los días y el máximo por día se cambian en **Configuración**. Con **Nuevo** se
agrega un cliente a mano.

## Cómo hacer una llamada

1. En **Llamadas**, filtre por la situación **Por llamar** y abra al cliente.
2. Lea la presentación de **Qué decir** y revise sus **Compras**: la última, cuánto compró en el año anterior a ella y qué productos.
3. Si no pudo hablar, pulse **No contestó**, **Llamar después**, **Número equivocado** o **No desea llamadas**.
4. Si contestó, llene el formulario con sus respuestas y pulse **Guardar formulario**.

Puede corregir el teléfono o el correo en la misma ficha. Ese cambio sirve para
los seguimientos y no modifica la ficha del cliente. Después de 3 intentos sin
respuesta, el cliente sale de la lista.

## Enviar el formulario por WhatsApp o correo

1. Confirme el celular o el correo con el cliente.
2. Pulse **Enviar por WhatsApp** o **Enviar por correo**.
3. Con WhatsApp se abre el mensaje listo: falta pulsar enviar allí.

El cliente ve el nombre y el logo de su empresa. El enlace se responde una sola
vez y vence a los 15 días. Si no responde en 3 días, puede enviarle un solo
recordatorio.

## Resolver un reclamo o una sugerencia

Cada problema y cada sugerencia crea un pendiente. Los problemas indican el
producto o servicio y el motivo: atención, entrega, calidad, precio u otro.

1. En **Pendientes**, ábralo y elija un responsable.
2. Al terminar, cámbielo a **Resuelto** o **Descartado** y escriba qué se hizo.
3. Avísele al cliente por WhatsApp, correo o teléfono. Mientras no lo haga, queda en **Falta avisar al cliente**.

Si el cliente reportó un problema desde el enlace, además vuelve a **Por llamar**
con la marca *Reportó un problema*.

## Dejar de llamar a un cliente

- **No desea llamadas**: cuando el propio cliente lo pide.
- **Excluir cliente**: lo decide un administrador y puede escribir el motivo.

En los dos casos el cliente no vuelve a entrar en la lista. Para incluirlo de
nuevo, use **Volver a incluir** en su ficha o en **Configuración → Clientes
excluidos**. No use **Eliminar** para esto: el cliente puede volver a aparecer.

## Configuración

La ven los niveles 2 y 3, con el botón junto a Excel.

| Pestaña | Qué se cambia |
|---|---|
| **A quién y cuándo llamar** | Los días de cada motivo, los intentos y el máximo por día |
| **Guion del asesor** | La presentación, la forma de responder y la despedida |
| **Preguntas** | Las preguntas del formulario y en qué motivo se hacen |
| **Clientes excluidos** | A quién no se llama, y volver a incluirlo |

Si solo quiere agregar clientes a mano, ponga **0** en *Llamadas nuevas por día*.

## Permisos

| Permiso | Qué permite |
|---------|-------------|
| Ver | Ver los listados y las fichas |
| Crear | Agregar un cliente con **Nuevo** |
| Modificar | Registrar llamadas, enviar formularios y resolver pendientes |
| Eliminar | Eliminar un seguimiento |
| Acceso total | Ver los de todos los asesores |

Sin acceso total, cada asesor ve lo que tiene asignado o creó, y en **Nuevo** solo
encuentra a los clientes de su vendedor o los que él registró. Repartir llamadas
entre asesores es de los niveles 2 y 3: marque las filas y elija el asesor.

## Errores frecuentes

- **La lista está vacía**: no hay facturas autorizadas en producción, sus clientes no tienen teléfono ni correo, o el máximo por día está en 0.
- **El asesor no ve ninguna llamada**: todavía no se le asignó ninguna.
- **Un cliente no aparece en «Nuevo»**: está inactivo en Clientes, o el asesor no tiene acceso a ese cliente.
- **No se pudo enviar el correo**: revise la dirección y el correo configurado de su empresa, o envíelo por WhatsApp.
- **El cliente dice que el enlace no abre**: venció, ya respondió con el asesor o fue excluido.

## Historial de cambios

- **2.1** — Las pestañas tienen el mismo diseño que las de Tareas y Obligaciones.
- **2.0** — El módulo queda disponible para todas las empresas, con sus propios clientes y facturas.
