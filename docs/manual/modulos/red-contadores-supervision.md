---
titulo: Supervisión de la Red Contable
resumen: Pantalla del equipo de CMG para revisar las postulaciones a la Red Contable, administrar a los miembros y asignar las solicitudes de trabajo de las empresas.
categoria: Contabilidad
ruta_modulo: modulos/red-contadores-supervision
tipo: modulo
visibilidad: todos
etiquetas: red contable, red de contadores, supervisor, supervisión, postulaciones, solicitudes de trabajo, asignar trabajo, asignar contador, seudónimo, aprobar contador, rechazar contador, miembros, suspender, nivel, auxiliar contable, contador, auditor, revisor, contador externo, CMG, revisar registros, aprobar registros, devolver, rechazar, revisión de la red, en revisión, entregada, transacciones aprobadas, pago al contador
version: 1.4
orden: 0
estado: activo
---

Desde esta pantalla el equipo de CMG decide quién entra a la Red Contable y administra a
sus miembros, y reparte las solicitudes de trabajo que envían las empresas.

## Qué es y para qué sirve

La Red Contable son contadores que registran trabajo contable de las empresas que usan
CaMaGaRe (por ahora, cobros y pagos). Entran por dos caminos:

- **Formulario web** (`/red-contadores/registro`): cualquier contador, aunque no use el sistema.
  Debe confirmar su correo antes de que su postulación llegue a esta bandeja.
- **Usuario del sistema**: desde **Mi perfil → Ir a la Red**. Postula con su propio usuario y no
  necesita confirmar el correo.

El supervisor revisa la experiencia de cada postulante y lo aprueba o lo rechaza.

## Requisitos previos

- Permiso **Ver** en este submódulo (`/config/permisos-modulos`). Para aprobar, rechazar, suspender
  o cambiar el nivel se necesita **Modificar**.
- Trabajar **en la empresa administradora de CaMaGaRe** (la marcada como administradora de
  suscripciones). En cualquier otra empresa la pantalla avisa que no está disponible. El
  superadministrador entra siempre.

## Cómo se usa

### Revisar las postulaciones

1. Entra a **Supervisión de contadores**. Arriba a la derecha están las pestañas
   **Postulaciones**, **Miembros**, **Rechazados** y **Todos**, cada una con su cantidad.
2. En **Postulaciones** haz clic en una fila para abrir la ficha: datos, experiencia, áreas,
   cuándo confirmó el correo y cuándo aceptó el acuerdo de confidencialidad.
3. Revisa el **nivel al que aspira** (la ficha muestra qué hace ese nivel). El selector **Nivel**
   ya viene con ese valor; cámbialo si corresponde y pulsa **Aprobar**, o pulsa **Rechazar** y
   escribe el motivo.

Al aprobar:

- Si la cédula ya es **usuario del sistema**, se usa ese usuario: entra con su clave de siempre.
- Si no, se crea una **cuenta solo de la Red** y el contador recibe un correo para crear su
  contraseña. Esa cuenta **no** pertenece a ninguna empresa: solo ve su panel de la Red.

### Administrar a los miembros

En **Miembros** abre la ficha de un contador para:

- **Guardar nivel**: subir o bajar al contador de nivel.
- **Suspender** (pide un motivo): deja de poder trabajar en la Red. Si tiene cuenta solo de la
  Red, además ya no puede iniciar sesión.
- **Reactivar** a un miembro suspendido.

### Los niveles de la Red

| Nivel | Qué hace | Lo revisa |
|-------|----------|-----------|
| **Auxiliar contable** | Registros básicos de poco impacto: cargar facturas, cobros y pagos simples. | Un contador o un auditor |
| **Contador** | Trabajo contable completo: conciliaciones, ajustes y preparación de declaraciones. | Un auditor |
| **Auditor** | Trabajo especializado: auditoría de la contabilidad. | El supervisor de CMG |

El trabajo siempre lo revisa alguien de un nivel **más alto**, nunca quien lo hizo. El postulante
indica el nivel al que aspira; el nivel con el que entra lo decide el supervisor.

### Asignar las solicitudes de las empresas

1. Pulsa **Solicitudes** (junto a Excel). Se abre la bandeja con las pestañas **Por asignar**,
   **En curso**, **Por revisar**, **Cerradas** y **Todas**. Para volver, pulsa **Contadores**.
2. Haz clic en una solicitud. Ves la empresa real y su RUC (solo CMG los ve), el **seudónimo**
   con el que la conoce la Red, el trabajo pedido, la descripción y los archivos que adjuntó.
3. En **Asignación** elige:
   - **Quién hace el trabajo**: solo aparecen habilitados los miembros cuyo nivel alcanza el
     mínimo del trabajo. Al lado de cada nombre ves su nivel, cuántos trabajos abiertos tiene y si
     es el contador registrado de la empresa (★) o ya trabaja en ella.
   - **Quién lo revisa**: solo miembros de un nivel más alto. Si lo dejas en *Supervisor de CMG*,
     lo revisas tú.
   - **Acceso a la empresa hasta**: vacío toma la fecha límite de la solicitud o, si no tiene,
     7 días. Máximo 60 días.
   - **Instrucciones para la Red** (opcional): llegan al miembro como tu primer mensaje.
4. Pulsa **Guardar asignación**. La solicitud pasa a *Asignada* y el miembro y el revisor reciben
   un correo con el seudónimo del cliente, nunca el nombre de la empresa.

Mientras nadie empieza a trabajar puedes cambiar a quien lo hace. Después solo se cambian el
revisor y la fecha de acceso.

### Revisar los registros de la Red

Cuando el miembro entrega el trabajo, la solicitud pasa a *Entregada* (pestaña **Por revisar**) y
el revisor recibe un correo. En la ficha, **Registros de la Red** muestra cuántos hay por revisar,
aprobados, devueltos y rechazados; **Revisar registros** abre la página de revisión, con la empresa
real y cada documento completo (líneas, cuentas y formas de cobro o pago).

En cada registro puedes **Aprobar** (el documento queda *Registrado* y genera su asiento),
**Devolver para corregir** o **Rechazar** (el documento se anula). Para devolver o rechazar la
observación es obligatoria; la ve quien hizo el trabajo.

Normalmente revisa el miembro asignado como revisor; tú revisas cuando lo dejaste en *Supervisor
de CMG*. En cualquier caso puedes decidir tú, y además tienes la **última palabra** sobre lo
devuelto: si el miembro no está de acuerdo con una devolución, puedes aprobarlo o rechazarlo aunque
la tarea esté *En corrección*. Si un miembro **abandona** una tarea sin entregarla (*En proceso*),
también puedes decidir sus registros para destrabarla: en ese caso la tarea no se cierra sola y
luego puedes cancelarla.

Cuando no queda nada por revisar, la solicitud se cierra sola: **Terminada** si no hubo
devoluciones, o *En corrección* si las hubo (vuelve al miembro, que corrige y entrega otra vez).

### Mensajes con la empresa y con la Red

La ficha tiene dos conversaciones separadas:

- **Con la empresa**: la empresa te ve como *Supervisor CMG*.
- **Con la Red**: solo la ven quien hace el trabajo y quien lo revisa. No escribas ahí el nombre
  de la empresa ni datos que la identifiquen.

Lo que escribe la empresa nunca le llega a la Red, y al revés.

### Cancelar una solicitud

**Cancelar solicitud** (abajo a la izquierda) pide un motivo, que ve la empresa. La Red pierde el
acceso en ese momento. No se puede cancelar si hay registros esperando revisión.

### Compartir el formulario público

El botón **Formulario público** (junto a Excel) abre la página de postulación. Copia su dirección
para publicarla en la web de CaMaGaRe o enviarla a un contador.

### Buscar y exportar

El buscador filtra por nombres, cédula, RUC, correo, ciudad, título, años de experiencia, estado,
nivel, nivel al que aspira, origen y fechas. **PDF** y **Excel** exportan la pestaña elegida con los filtros aplicados.

## Campos de la ficha

| Campo | Qué significa |
|-------|---------------|
| Cédula, correo, teléfono, ciudad | Datos de contacto que escribió el postulante (o los de su usuario del sistema). |
| RUC | RUC de persona natural con el que postuló. Dice **verificado en el SRI** o, en rojo, **sin verificar en el SRI** si el SRI no respondió al postular: revísalo a mano antes de aprobar. |
| Obligado a llevar contabilidad, Dirección (SRI) | Datos del SRI del RUC; sirven para registrarlo como proveedor al pagarle. |
| Título y registro profesional | Opcionales. |
| Años de experiencia, Especialidades, Experiencia | Lo que el postulante cuenta de sí mismo. |
| ¿Conoce CaMaGaRe? | Si dijo que ya usa el sistema. |
| Origen | *Formulario web* o *Usuario del sistema*. |
| Nivel al que aspira | El nivel que pidió el postulante y qué hace ese nivel. |
| Correo verificado | Cuándo abrió el enlace de confirmación (los usuarios del sistema no lo necesitan). |
| Acuerdo de confidencialidad | Versión, fecha e IP con que lo aceptó. |
| Cuenta para entrar | Si usa su usuario del sistema o una cuenta solo de la Red. |
| Última decisión / Motivo | Quién aprobó, rechazó o suspendió, cuándo y por qué. |
| Transacciones aprobadas | Registros aprobados de los trabajos que hizo el miembro (también es la columna **Aprobadas** del listado, en PDF y Excel). Es la base de su pago. |

## Permisos

- **Ver**: el listado, las fichas y las exportaciones.
- **Modificar**: aprobar, rechazar, suspender, reactivar y cambiar el nivel; asignar, escribir
  mensajes y cancelar solicitudes; aprobar, devolver o rechazar los registros de la Red.
- Solo funciona en la empresa administradora de CaMaGaRe; el nivel 3 entra siempre.

## Reglas de negocio

- **Una persona por cédula**: nadie puede estar dos veces en la Red.
- Una postulación web **no aparece** en la bandeja hasta que el postulante confirma su correo.
  El enlace vence en 48 horas; si vence, el postulante vuelve a enviar el formulario.
- Desde una misma conexión se aceptan como máximo 5 postulaciones por hora.
- El formulario público responde igual si la cédula ya está en la Red: no revela quién está.
- El **motivo** de un rechazo o una suspensión es una nota interna: el contador no lo ve. Al
  rechazado solo le llega un correo de agradecimiento.
- Un rechazado puede volver a postular; su postulación vuelve a la bandeja.
- Las cuentas solo de la Red son de nivel *Usuario*, no tienen empresas asignadas ni acceso a la
  app móvil, y solo pueden abrir su panel (`/red-contadores`).
- **Confidencialidad**: la Red ve el seudónimo de la empresa, el tipo de trabajo, la fecha límite y
  las instrucciones del supervisor. No ve el nombre, el RUC, el título ni la descripción que
  escribió la empresa.
- **Revisión**: siempre la hace alguien de un nivel más alto; al auditor lo revisa el supervisor
  de CMG. Nadie revisa su propio trabajo.
- Si la empresa **desactiva la Red**, sus solicitudes abiertas quedan en pausa (ícono rojo en la
  bandeja) y no se pueden asignar hasta que la reactive.
- **Ciclo de una solicitud**: *Solicitada* → *Asignada* → *En proceso* → *Entregada* → *En
  revisión* → *Terminada*, o *En corrección* si se devolvió algo (y vuelve a *Entregada*).
- Solo se entrega con al menos un registro por revisar y ninguno devuelto sin corregir.
- Aprobar o rechazar valida el período contable de la fecha del documento.
- Lo que la Red registra no cuenta en bancos, asientos ni reportes hasta que se aprueba.
- Todo queda en la auditoría del sistema (acciones `RED_…`).

## Integraciones con otros módulos

- **Red Contable (empresa)**: las empresas activan la Red y envían solicitudes; aquí se asignan
  y la empresa ve el estado y tus mensajes.
- **Panel del miembro** (`/red-contadores`): el miembro ve sus trabajos y tus instrucciones,
  entra a la empresa en modo tarea, entrega a revisión y, si es revisor, revisa desde ahí.
- **Ingresos y Egresos**: lo que registra la Red queda *En revisión (Red)*; al aprobarlo pasa a
  *Registrado* con su asiento, y al rechazarlo se anula.
- **Usuarios**: aprobar a un externo crea su usuario automáticamente; no hace falta crearlo en
  Usuarios del sistema.

## Errores frecuentes

- **«La supervisión de la Red Contable solo funciona en la empresa administradora»**: cambia a la empresa de CMG en el selector de empresas.
- **«El postulante todavía no verificó su correo»**: pídele que abra el enlace del correo o que vuelva a enviar el formulario.
- **«El correo del postulante ya pertenece a otro usuario del sistema»**: pídele otro correo o revisa ese usuario en Usuarios del sistema.
- **«Este registro ya fue revisado o la tarea no está en revisión»**: el revisor ya lo decidió, o la tarea está cerrada; recarga la página.
- **«La fecha … corresponde a un periodo contable cerrado»** al aprobar o rechazar: abre el período o pide a la empresa que lo haga.
- **Aprobé y no le llegó el correo**: el mensaje de la aprobación lo avisa. Puede usar *¿Olvidaste tu contraseña?* en la pantalla de ingreso con el mismo correo.

## Historial de cambios

- **1.4** — **Revisar registros**: página de revisión con la empresa real; aprobar, devolver o rechazar cada registro de la Red, con la última palabra sobre lo devuelto. La ficha muestra los registros por estado. Columna **Aprobadas** por miembro (pantalla, PDF y Excel).
- **1.3** — La ficha muestra el **RUC** (verificado o no en el SRI), la dirección y si está obligado a llevar contabilidad. Excel y PDF incluyen el RUC.
- **1.2** — Bandeja **Solicitudes**: asignar quién hace el trabajo y quién lo revisa, acceso, instrucciones, mensajes con la empresa y con la Red, cancelar, PDF y Excel.
- **1.1** — Nuevo nombre: **Red Contable CaMaGaRe** (antes Red de Contadores). Los roles Preparador/Revisor se reemplazan por tres niveles: Auxiliar contable, Contador y Auditor. Nuevas columnas *Aspira a* y *Nivel*.
- **1.0** — Versión inicial: postulaciones, aprobar con rol, rechazar, miembros (suspender, reactivar, rol), formulario público.
