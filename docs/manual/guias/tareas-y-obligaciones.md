---
titulo: Tareas y obligaciones
resumen: Controla las declaraciones, anexos, pagos y demás tareas de sus clientes, con responsables, recordatorios y avisos por correo.
categoria: Herramientas
tipo: guia
visibilidad: todos
etiquetas: tareas, obligaciones, recordatorio, vencimiento, fecha límite, por vencer, vencida, agenda tributaria, declaraciones pendientes, anexos, contador, clientes del contador, responsable, periodicidad, campana, correo al cliente, comprobante, tareas archivadas, duplicar obligaciones, cambiar responsable, no aparece el responsable, no encuentro al usuario, no aparece el cliente, responsable no está disponible, privacidad
version: 1.0
orden: 39
estado: activo
---

**Tareas y obligaciones** (`Configuración → Tareas y obligaciones`) lleva la agenda
de lo que se hace para los clientes: declaraciones, anexos, pagos o cualquier otra
tarea con fecha. El sistema recuerda lo que está por vencer y avisa al cliente
cuando está hecho.

## Cómo crear una tarea

1. Entre a **Configuración → Tareas y obligaciones** y haga clic en **Nueva tarea**.
2. Busque el **cliente** o créelo con el botón **+**. Revise su correo: allí llega el aviso.
3. Elija la **obligación**. Si no está en la lista, créela con el botón **+**.
4. Indique la **periodicidad** y la **fecha a realizar**.
5. Añada uno o más **responsables**: un usuario del sistema, o alguien externo con su nombre y correo.
6. Haga clic en **Guardar**.

## Campos de la tarea

| Campo | Obligatorio | Qué significa |
|-------|-------------|---------------|
| Cliente | Sí | Para quién se hace la tarea |
| Correo(s) para notificación | Sí | Dónde recibe el aviso el cliente. Puede ser más de uno |
| Obligación | Sí | Qué hay que hacer, por ejemplo Declaración de IVA mensual |
| Periodicidad | Sí | Cada cuánto se repite, desde semanal hasta cada 5 años |
| Fecha a realizar | Sí | Fecha en que debe hacerse |
| Responsables | Sí, al menos uno | Quién la hace y recibe los recordatorios |
| Notas adicionales | No | Comentarios sobre la tarea |
| Resumen de lo realizado | No | Se incluye en el correo al cliente |
| Motivo de cancelación | Solo al cancelar | Se incluye en el correo al cliente |

## Recordatorios de tareas por vencer

- Las tareas vencidas y las que vencen en dos días o menos aparecen en la **campana** de la barra superior.
- Cada responsable recibe además un **correo diario** con las suyas.
- Una tarea pendiente cuya fecha ya pasó queda como **Vencida**.

Detalle: [Avisos de tareas vencidas y por vencer](guias/avisos-de-tareas).

## Cómo marcar una tarea como realizada o cancelada

Abra la tarea y cambie el **estado**:

| Estado | Qué ocurre |
|--------|------------|
| Realizada y continua | Se archiva y se crea la siguiente, con la nueva fecha y los mismos responsables |
| Realizada y finalizada | Se archiva y no se repite |
| Cancelada | Se archiva. Hay que escribir el motivo |

En los tres casos el cliente recibe un correo. Antes de guardar puede adjuntar el
comprobante (PDF, Word, Excel, imagen o XML, hasta 200 KB por archivo). Las tareas
terminadas se consultan activando **Solo archivadas**.

## Duplicar obligaciones o cambiar el responsable

En la pestaña **Detalle por cliente**, abra un cliente:

- **Duplicar a otro cliente** copia sus obligaciones a otro. Las que el otro cliente ya tenga activas se omiten.
- **Cambiar responsable en todas sus tareas** reemplaza a una persona por otra de una sola vez. Detalle: [Cambiar el responsable de todas las tareas de un cliente](guias/cambiar-responsable-tareas-cliente).

## Quién ve cada tarea, cliente y responsable

- **Tareas**: cada usuario ve las que creó y aquellas en las que es responsable.
- **Usuarios del sistema**: el buscador muestra a los usuarios de sus empresas activas y a los que ya comparten una tarea con usted.
- **Responsables externos y clientes**: ve los que creó usted y los que están en sus tareas. También puede elegir clientes de la empresa en la que está trabajando.
- **Superadministrador**: ve todo.

La lista de **obligaciones** es común para todos los usuarios.

## Errores frecuentes

- **No aparece un compañero en el buscador**: no comparte ninguna empresa activa con usted. Pida que se la asignen, o añádalo como responsable externo con su nombre y correo.
- **«Uno de los responsables no está disponible»**: esa persona ya no comparte empresa ni tareas con usted. Quítela y vuelva a buscarla.
- **No aparece un cliente que registró otra persona**: créelo con el botón **+**. Será un registro suyo y no cambia el del otro usuario.
- **El cliente no recibió el correo**: revise que su dirección esté bien escrita en la tarea.

## Historial de cambios

- **1.0** — Versión inicial. Los buscadores de clientes y responsables, y el filtro de responsables, muestran solo los datos de las empresas y de las tareas del usuario.
