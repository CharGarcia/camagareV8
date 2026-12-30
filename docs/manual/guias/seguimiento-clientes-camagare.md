---
titulo: Seguimiento a clientes de CaMaGaRe
resumen: Llamadas de postventa a los usuarios del sistema, con guion, formulario, videos de ayuda, pendientes y comisión por referidos.
categoria: Herramientas
tipo: guia
visibilidad: superadmin
etiquetas: excluir cliente, no hacer encuesta, no llamar, clientes excluidos, postventa, post venta, llamadas, encuesta, satisfacción, satisfaccion, calificación, nps, asesor, referidos, comisión, recomendar, sugerencias, guion, llamar clientes, fidelización
version: 1.11
orden: 31
estado: activo
---

Este módulo sirve para llamar a los clientes de CaMaGaRe, saber cómo les va con
el sistema y resolver lo que reporten. Esta guía es para la empresa que vende el
sistema. Las demás empresas usan el mismo módulo con sus propios clientes: vea
[Seguimiento a clientes](modulos/seguimiento-clientes).

## Qué es y para qué sirve

El sistema arma una lista de **a quién llamar**, muestra al asesor **qué decir**
y guarda las respuestas, los problemas y las sugerencias.

La pantalla tiene tres pestañas:

| Pestaña | Qué muestra | Cómo se llena |
|---|---|---|
| **Llamadas** | Clientes por llamar e historial | Solo, cuando a un cliente le toca una llamada |
| **Pendientes** | Problemas y sugerencias por resolver | Solo, al guardar un formulario con un problema o una sugerencia |
| **Referidos** | Personas recomendadas y comisiones | Al registrar a la persona que recomendó un cliente |

Mientras no haya llamadas hechas, **Pendientes** y **Referidos** salen vacíos.
Los niveles 2 y 3 ven las tres pestañas. Al nivel 1 se le pueden ocultar (vea *Permisos*).

El asesor ve el nombre, el teléfono, el correo y cuánto usa el sistema cada
cliente. No ve sus ventas, su contabilidad ni sus documentos.

## Requisitos previos

- Tener activa la empresa que vende el sistema.
- Tener permiso en el módulo. Para atender llamadas se necesita **Modificar**.
- Para enviar un video, debe estar marcado **Se puede compartir** en Videos de ayuda.
- Para enviar correos, el correo del sistema debe estar configurado.

## Cómo se arma la lista por llamar

La lista se actualiza sola al terminar cada acción: registrar una llamada, guardar
o enviar el formulario, asignar, resolver un pendiente o avanzar un referido.

Además, el sistema busca clientes a los que ya les toca una llamada. Lo hace al
abrir la pantalla o al terminar una acción, cada 6 horas como mínimo, y siempre
que se guarda la configuración. Entran:

| Motivo | Cuándo |
|--------|--------|
| Primeros días | A los 7 días de creada la empresa |
| Primer mes | A los 30 días |
| Periódico | Cada 6 meses desde el último formulario respondido |
| Dejó de usar | Con 15 días o más sin entrar al sistema |

- Los clientes son las empresas que le pagan la suscripción a la empresa activa. Si hay otra empresa que también vende el sistema, cada una ve solo a los suyos.
- La lista muestra **una fila por cliente** y propone primero al dueño o gerente y, si nadie declaró ese cargo, a la persona que más usa el sistema. En la ficha están todos sus usuarios.
- Entre un seguimiento y otro pasan al menos **90 días**. La única excepción es la llamada del primer mes.
- Las llamadas periódicas y de quien dejó de usar entran de a **10 por día**, para que la lista no se llene de golpe.
- Quien pidió no recibir llamadas no vuelve a aparecer.

Todos estos números se cambian en **Configuración**, el botón junto a Excel, que
abre una ventana en la misma página. Solo lo ven los niveles 2 y 3. Con el botón **Nuevo** se
agrega un seguimiento a mano.

### Elegir a quién se llama

En **Configuración → A quién y cuándo llamar → A quién se llama** hay dos opciones:

- **A los usuarios del cliente**: la persona que más usa el sistema. Es la opción inicial.
- **Al teléfono y correo de la empresa del cliente**: los datos registrados en la empresa. Aquí **No desea llamadas** excluye al cliente completo.

El cambio rige para los seguimientos nuevos.

## Filtrar por situación

Al entrar, cada pestaña muestra todos sus registros. Para ver solo una parte,
abra los filtros (el embudo) y elija la **Situación**.

| Pestaña | Situaciones |
|---|---|
| Llamadas | Por llamar, Programadas, Formulario enviado, Preguntar por el video, Historial |
| Pendientes | Abiertos, Falta avisar al cliente, Cerrados |
| Referidos | En curso, Comisión por pagar, Cerrados |

## Cómo hacer una llamada

1. En **Llamadas**, filtre por la situación **Por llamar** y abra al cliente.
2. Lea la presentación de **Qué decir** y revise el uso y el historial.
3. Si no pudo hablar, pulse **No contestó**, **Llamar después**, **Número equivocado** o **No desea llamadas**.
4. Si contestó, pregúntele si responde en ese momento o si prefiere el formulario por WhatsApp o correo.
5. Si responde con usted, llene el formulario y pulse **Guardar formulario**.

Después de 3 intentos sin respuesta, el cliente sale de la lista hasta la próxima ronda.

### Elegir a otro usuario de la empresa

La ficha muestra en **Usuarios de la empresa** a todos los usuarios activos del
cliente, con su teléfono, correo, último uso del sistema y última llamada.

Para llamar a otro, pulse **Llamar** junto a su nombre. Reemplaza a la persona de
ese seguimiento y, si ya se había enviado el formulario, ese enlace deja de servir.
El botón solo aparece mientras el seguimiento está abierto.

Cada usuario declara su cargo, su celular y si autoriza que lo contacten al
[actualizar sus datos](guias/actualizar-mis-datos). Vale siempre el teléfono más reciente:
el que escribió el usuario o el que corrigió el asesor después.

No se puede llamar a quien tiene la marca **No autorizó contacto** o **No desea
llamadas**, ni a quien dice **De su equipo**, porque también está asignado a la empresa que vende el sistema.

## Excluir a una persona o a un cliente

**A una persona:** en su ficha, pulse **No desea llamadas**. No se la vuelve a
elegir. Si el cliente tiene otros usuarios, más adelante se puede llamar a otro.

**A un cliente completo** (solo niveles 2 y 3): en la ficha, pulse **Excluir
cliente** y escriba el motivo. Vale para todas las personas y establecimientos de
su RUC:

- se cancela el seguimiento que tenga abierto y el enlace enviado deja de servir;
- no vuelve a entrar en la lista ni se puede crear uno con **Nuevo**;
- sus pendientes siguen en **Pendientes**, para poder resolverlos.

Si el cliente no está en la lista, créelo con **Nuevo** y exclúyalo desde su ficha.

**Para volver a incluirlo**, use **Volver a incluir** en su ficha o en
**Configuración → Clientes excluidos**. Entra de nuevo en la lista cuando le
toque; para llamarlo antes, use **Nuevo**.

No use **Eliminar** para esto: el cliente puede volver a aparecer en la lista.

## Enviar el formulario por WhatsApp o correo

1. Confirme el celular o el correo con el cliente y corríjalo si hace falta.
2. Pulse **Enviar por WhatsApp** o **Enviar por correo**.
3. Con WhatsApp se abre el mensaje listo: falta pulsar enviar allí. El correo lo envía el sistema.

El enlace es personal, se responde una sola vez y vence a los 15 días. Si en 3
días no responde, vuelve a la lista para enviarle **un solo recordatorio**. Si al
responder reporta un problema, aparece en **Por llamar** con la marca *Reportó un
problema*.

## Recomendar videos de ayuda

Al marcar un módulo con problemas aparecen sus videos. Marque uno o varios y
envíelos por WhatsApp o correo. También puede buscar otro video.

A los 3 días el cliente sale con la situación **Preguntar por el video**: abra su ficha y marque
si le ayudó. En **Pendientes**, el botón **Módulos sin video** muestra qué videos
conviene grabar primero.

## Pendientes

Cada problema y cada sugerencia crea un pendiente, con responsable y fecha límite
(1 día si es grave, 7 días los demás problemas).

1. Abra el pendiente y asigne un responsable.
2. Al terminar, cámbielo a **Resuelto** o **Descartado** y escriba qué se hizo.
3. Avísele al cliente por WhatsApp, correo o teléfono. Mientras no lo haga, queda en **Falta avisar al cliente**.

## Comisión por referidos

Cuando un cliente califica con **80 % o más** y no tiene problemas graves
abiertos, aparece **Ofrecer comisión por referido**. Se le ofrece como máximo una
vez cada 6 meses.

1. Ofrézcale la comisión y envíele las condiciones.
2. Registre a la persona recomendada. Se crea sola una oportunidad en el CRM con origen *Referido*.
3. En **Referidos**, avance el estado: *Contactado*, *Contrató*, *Comisión por pagar*, *Pagada*.
4. Cuando el nuevo cliente ya pagó, un administrador escribe el valor del primer pago **sin IVA** y el sistema calcula la comisión. **Buscar su primer pago** lo busca en las facturas.
5. Avísele a quien recomendó y, al entregar la comisión, registre el pago.

El sistema **no transfiere dinero**: solo registra lo que ya se entregó.

No genera comisión: la propia empresa de quien recomienda, alguien que ya usa el
sistema, alguien que ya está en el CRM o alguien que otra persona recomendó
antes. El referido tiene 90 días para contratar.

## Permisos

| Permiso | Qué permite |
|---------|-------------|
| Ver | Ver los listados y las fichas |
| Crear | Agregar un seguimiento a mano |
| Modificar | Registrar llamadas, enviar formularios y videos, resolver pendientes |
| Eliminar | Eliminar un seguimiento |
| Acceso total | Ver los de todos los asesores |

Sin acceso total, cada asesor ve solo lo que tiene asignado o creó. Lo que está
**Sin asignar** lo ve quien tiene acceso total.

Asignar llamadas a un asesor es solo de los niveles 2 y 3: marque las filas y
elija el asesor. Un usuario de nivel 1 no puede, aunque tenga acceso total.

La configuración, las preguntas y las comisiones son de los niveles 2 y 3.

Para ocultar pestañas a un usuario de nivel 1, use la tarjeta **Pestañas que
puede ver — Seguimiento a clientes** en Configuración → Permisos por módulo. Por
ejemplo, un asesor puede ver solo **Llamadas** y quien resuelve problemas, solo
**Pendientes**. Sin configurar nada, ve las tres.

## Errores frecuentes

- **El asesor no ve ninguna llamada**: todavía no se le asignó ninguna. Un administrador (nivel 2 o 3) debe asignarlas.
- **Aparecen los clientes de otra empresa**: el módulo muestra los de la empresa activa. Cambie a la que vende el sistema en el selector de empresas.
- **El video sale «no disponible para enviar»**: active **Se puede compartir** en Videos de ayuda.
- **No aparece la oferta de referidos**: la calificación es menor a la mínima, hay un problema grave abierto o ya se le ofreció hace poco.
- **El cliente dice que el enlace no abre**: venció, ya respondió con el asesor o su empresa está inactiva.

## Historial de cambios

- **1.11** — Se propone primero al dueño o gerente, y no se propone a quien no autorizó que lo contacten.
- **1.10** — La ficha muestra a todos los usuarios de la empresa, con su uso y su última llamada, para elegir a quién llamar.
- **1.9** — Se puede elegir si se llama a los usuarios o a los datos de la empresa del cliente. Las demás empresas ya pueden usar el módulo con sus propios clientes.
- **1.8** — Se puede excluir a un cliente completo, y ver los excluidos en Configuración.
- **1.7** — Solo los niveles 2 y 3 asignan llamadas a los asesores.
- **1.6** — Se quita el botón **Actualizar lista**: la lista se actualiza sola.
- **1.5** — Al entrar ya no viene puesto ningún filtro: se ven todos los registros.
- **1.4** — La configuración se abre en una ventana, sin salir de la página.
- **1.3** — Los tres listados pasan a ser pestañas, que se pueden ocultar por usuario. Las situaciones pasan a los filtros y **Nuevo** queda arriba a la derecha.
- **1.2** — Cada listado muestra su nombre, qué contiene y cómo se llena.
- **1.1** — El botón Configuración pasa junto a Excel.
- **1.0** — Versión inicial.
