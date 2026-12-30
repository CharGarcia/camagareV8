---
titulo: Supervisión de la Red Contable
resumen: Pantalla del equipo de CMG para revisar las postulaciones a la Red Contable, administrar a los miembros y asignar las solicitudes de trabajo de las empresas.
categoria: Contabilidad
ruta_modulo: modulos/red-contadores-supervision
tipo: modulo
visibilidad: todos
etiquetas: red contable, red de contadores, supervisor, supervisión, postulaciones, solicitudes de trabajo, asignar trabajo, asignar contador, seudónimo, aprobar contador, rechazar contador, miembros, suspender, nivel, auxiliar contable, contador, auditor, revisor, contador externo, CMG, revisar registros, aprobar registros, devolver, rechazar, revisión de la red, en revisión, entregada, transacciones aprobadas, pago al contador, diagnosticar, documentos sin asiento, sin asiento, cuentas que faltan, propuestas de cuenta, aprobar cuenta, cuenta nueva, revisión contable, hallazgos, auditoría contable, observaciones, informe, publicar informe, conclusión, pago, pagar a los contadores, conteo para pago, valor acordado, liquidación, cuánto pagar, aviso de postulación, correo de nueva postulación, notificación
version: 2.2
orden: 0
estado: activo
---

Desde esta pantalla el equipo de CMG decide quién entra a la Red Contable y administra a
sus miembros, y reparte las solicitudes de trabajo que envían las empresas.

## Qué es y para qué sirve

La Red Contable son contadores y auditores que hacen trabajo contable para las empresas que usan
CaMaGaRe (Revisión contable y Cuentas para asientos), sin entrar al sistema de la empresa. Entran
por dos caminos:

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

Cada vez que una postulación queda **completa** (el postulante web confirmó su correo, o un
usuario pulsó «Unirme a la Red» desde el sistema), CMG recibe un correo **«Nueva postulación»**
con sus datos y el botón **Revisar postulaciones**. Llega al correo de la ficha de la empresa
administradora de CaMaGaRe; para mandarlo a otros correos, el administrador del servidor los
anota en `red_contable.correo_avisos` de la configuración. Las postulaciones web sin confirmar
no generan aviso (aparecen como *Sin verificar*).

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
   con el que la conoce la Red, el trabajo pedido, el **periodo** a trabajar (en Revisión contable y
   Cuentas para asientos), la descripción y los archivos que adjuntó.
3. En **Asignación** elige:
   - **Quién hace el trabajo**: solo aparecen habilitados los miembros cuyo nivel alcanza el
     mínimo del trabajo. Al lado de cada nombre ves su nivel, cuántos trabajos abiertos tiene y si
     es el contador registrado de la empresa (★) o ya trabaja en ella.
   - **Quién lo revisa**: miembros de un nivel más alto. En **Revisión contable** y **Cuentas para
     asientos** también vale alguien del **mismo nivel**, siempre que sea Contador o Auditor (un
     contador revisa a otro contador). Si lo dejas en *Supervisor de CMG*, lo revisas tú.
   - **Acceso a la empresa hasta**: vacío toma la fecha límite de la solicitud o, si no tiene,
     7 días. Máximo 60 días.
   - **Valor acordado** (opcional): lo que CMG le pagará al miembro por esta tarea, en dólares.
     Sirve para el control de pagos; el miembro no lo ve en la asignación.
   - **Instrucciones para la Red** (opcional): llegan al miembro como tu primer mensaje.
4. Pulsa **Guardar asignación**. La solicitud pasa a *Asignada* y el miembro y el revisor reciben
   un correo con el seudónimo del cliente, nunca el nombre de la empresa.

Mientras nadie empieza a trabajar puedes cambiar a quien lo hace. Después solo se cambian el
revisor y la fecha de acceso.

### Diagnosticar los documentos sin asiento

En **Revisión contable** y **Cuentas para asientos** la ficha muestra **Documentos sin asiento del
periodo** con el resumen del último diagnóstico. El botón **Diagnosticar** intenta generar el
asiento de cada documento del periodo que no lo tiene **sin grabar nada** (todo se deshace al
terminar) y guarda qué le falta a cada uno; la Red lo ve en la pestaña **Sin asiento** de su
expediente. Se toma solo la primera vez que asignas la solicitud; vuelve a pulsarlo cuando la
empresa haya corregido algo. Puede tardar unos segundos y revisa hasta 300 documentos por vez
(si hay más, lo avisa como ensayo parcial).

### Propuestas de cuenta (Cuentas para asientos)

En **Cuentas para asientos**, la ficha trae **Propuestas de cuenta** → **Ver propuestas**: las
cuentas que el miembro propuso para los documentos sin asiento (una existente o una nueva, con su
justificación). El supervisor puede decidir **todas**, también las de cuenta nueva (puede corregir
el nombre o el código antes de aprobar) y las devueltas, con la tarea en proceso, entregada, en
revisión o en corrección. El revisor de la Red decide solo las de cuentas existentes; la empresa
(administrador o su contador registrado) decide todas desde su pantalla.

Aprobar crea la cuenta nueva si hace falta, la deja en la **Configuración Contable** solo donde
faltaba (si ya había una, la propuesta queda *Ya resuelta* sin cambiar nada), genera los asientos
pendientes del periodo y renueva el diagnóstico. La tarea se cierra sola cuando no queda nada por
revisar.

### Revisión contable: hallazgos, observaciones e informe

En **Revisión contable**, la ficha trae el bloque **Revisión contable**:

- **Actualizar hallazgos**: corre la revisión automática de Auditoría Contable sobre el periodo
  de la solicitud (sin guardar incidencias en la empresa) y deja la foto que el miembro ve en la
  pestaña **Hallazgos** del expediente. Se toma sola al asignar; vuelve a tomarla si cambias el
  periodo o si la empresa corrigió algo. Se guardan hasta 400 hallazgos.
- **Observaciones e informe**: la conclusión del miembro y sus observaciones (tipo, importancia,
  sobre qué es, qué encontró y qué recomienda). Puedes **aprobar**, **devolver** (con lo que hay
  que corregir) o **descartar** cada una, también las devueltas, mientras la tarea esté en
  proceso, entregada, en revisión o en corrección. Si no quedan observaciones por revisar, aparece
  **Terminar la revisión**.
- **Publicar informe a la empresa**: con la revisión **Terminada**. La empresa ve en su solicitud
  la pestaña **Informe** (conclusión y observaciones aprobadas, sin nombres de la Red) y lo
  descarga en PDF; además recibe un mensaje en la solicitud. Se publica una sola vez.

### Conteo para pago

Botón **Conteo para pago** (en Contadores y en Solicitudes): lo que se aprobó de cada miembro en un
periodo, para pagarle. Elige **Aprobado del … al …** (por defecto, el mes actual; hasta un año) y
pulsa **Mostrar**. Solo aparecen los miembros con algo aprobado en ese periodo:

| Columna | Qué cuenta | Fecha que usa |
|---|---|---|
| Trabajos terminados | Trabajos que hizo y quedaron *Terminados* | Cuando se terminó |
| Valor acordado | La suma del valor que anotaste al asignar esos trabajos | Cuando se terminó |
| Propuestas aprobadas | Propuestas de cuenta aprobadas (las *Ya resueltas* no cuentan) | Cuando se aprobó |
| Observaciones aprobadas | Observaciones de Revisión contable aprobadas | Cuando se aprobó |
| Trabajos revisados | Trabajos terminados en los que fue el revisor de la Red | Cuando se terminó |
| Transacciones aprobadas | Registros aprobados de los trabajos de Ingresos y Egresos (fase 1) | Cuando se aprobó |

Haz clic en un miembro para ver el detalle por trabajo: empresa, seudónimo, si lo hizo o lo
revisó y lo que aporta cada uno. Un trabajo terminado sin valor acordado sale en amarillo con
0,00. Hay buscador, orden por columna, columnas ocultables y descarga en **Excel** y **PDF** con la
fila de totales. El sistema **no paga**: el pago se hace por fuera con estos números.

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
| Transacciones aprobadas | Registros aprobados de los trabajos que hizo el miembro de Ingresos y Egresos (también es la columna **Aprobadas** del listado, en PDF y Excel). Para todo lo aprobado, incluidos los trabajos nuevos, usa **Conteo para pago**. |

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
- **Revisión**: en Ingresos y Egresos la hace alguien de un nivel más alto (al auditor lo revisa
  el supervisor de CMG). En Revisión contable y Cuentas para asientos también puede revisar alguien
  del mismo nivel, desde Contador. Nadie revisa su propio trabajo.
- **Expediente**: en Revisión contable y Cuentas para asientos, quien hace el trabajo y quien lo
  revisa consultan desde su panel la contabilidad de producción del periodo (resumen, balance,
  mayores, asientos y documentos sin asiento), sin entrar al sistema. La primera vez que quien lo hace lo abre, la tarea pasa
  a *En proceso*. El acceso vence con la fecha **Acceso a la empresa hasta**.
- **Trabajos ofrecidos**: Revisión contable y Cuentas para asientos (nivel mínimo Contador, con
  periodo de hasta un año). Ingresos y Egresos ya no se ofrecen a las empresas; las solicitudes
  enviadas antes se atienden como siempre.
- Si la empresa **desactiva la Red**, sus solicitudes abiertas quedan en pausa (ícono rojo en la
  bandeja) y no se pueden asignar hasta que la reactive.
- **Ciclo de una solicitud**: *Solicitada* → *Asignada* → *En proceso* → *Entregada* → *En
  revisión* → *Terminada*, o *En corrección* si se devolvió algo (y vuelve a *Entregada*).
- Solo se entrega con al menos un registro por revisar y ninguno devuelto sin corregir.
- Aprobar o rechazar valida el período contable de la fecha del documento.
- **Diagnóstico sin asiento**: es un ensayo; nunca crea asientos ni cambia la configuración de la
  empresa. La foto no lleva el nombre ni el RUC de la empresa y los documentos van por su número.
- Lo que la Red registra no cuenta en bancos, asientos ni reportes hasta que se aprueba.
- Todo queda en la auditoría del sistema (acciones `RED_…`).

## Integraciones con otros módulos

- **Red Contable (empresa)**: las empresas activan la Red y envían solicitudes; aquí se asignan
  y la empresa ve el estado y tus mensajes.
- **Panel del miembro** (`/red-contadores`): el miembro ve sus trabajos y tus instrucciones,
  entra a la empresa en modo tarea, entrega a revisión y, si es revisor, revisa desde ahí.
- **Ingresos y Egresos**: lo que registra la Red queda *En revisión (Red)*; al aprobarlo pasa a
  *Registrado* con su asiento, y al rechazarlo se anula.
- **Asientos contables**: el diagnóstico usa la misma generación que *Generar asientos
  pendientes*, con las mismas reglas de Configuración Contable.
- **Usuarios**: aprobar a un externo crea su usuario automáticamente; no hace falta crearlo en
  Usuarios del sistema.

## Errores frecuentes

- **No llega el correo «Nueva postulación»**: revisa que la ficha de la empresa administradora tenga un correo válido (o `red_contable.correo_avisos` en la configuración) y la carpeta de correo no deseado. La postulación igual aparece en Postulaciones.
- **«La supervisión de la Red Contable solo funciona en la empresa administradora»**: cambia a la empresa de CMG en el selector de empresas.
- **«El postulante todavía no verificó su correo»**: pídele que abra el enlace del correo o que vuelva a enviar el formulario.
- **«El correo del postulante ya pertenece a otro usuario del sistema»**: pídele otro correo o revisa ese usuario en Usuarios del sistema.
- **«Este registro ya fue revisado o la tarea no está en revisión»**: el revisor ya lo decidió, o la tarea está cerrada; recarga la página.
- **«La fecha … corresponde a un periodo contable cerrado»** al aprobar o rechazar: abre el período o pide a la empresa que lo haga.
- **«Este trabajo no tiene diagnóstico de documentos sin asiento»**: solo existe en Revisión contable y Cuentas para asientos.
- **«Otro usuario estaba modificando este documento…»** en el diagnóstico: alguien guardaba ese documento o la configuración contable mientras se ensayaba; vuelve a pulsar **Diagnosticar** en un momento.
- **«El informe se publica cuando la revisión está terminada»**: decide antes todas las observaciones (o pulsa Terminar la revisión).
- **«Esta observación ya fue decidida o no te toca revisarla»**: recarga Observaciones e informe.
- **«Esta propuesta ya fue decidida o no te toca revisarla»**: ya la decidió la empresa o el revisor, o la tarea está cerrada; recarga la ficha.
- **Propuesta «Ya resuelta»**: el lugar ya tenía cuenta cuando se aprobó; no se cambió nada.
- **Aprobé y no le llegó el correo**: el mensaje de la aprobación lo avisa. Puede usar *¿Olvidaste tu contraseña?* en la pantalla de ingreso con el mismo correo.

## Historial de cambios

- **2.2** — Nuevo diseño de las pestañas, igual en todo el sistema.
- **2.1** — Correo **«Nueva postulación»** a CMG cuando una postulación queda completa.
- **2.0** — **Conteo para pago**: por miembro y periodo, trabajos terminados con su valor acordado, propuestas y observaciones aprobadas, trabajos revisados y transacciones; detalle por trabajo, Excel y PDF.
- **1.9** — **Revisión contable** en la ficha: **Actualizar hallazgos** (foto de Auditoría Contable del periodo, se toma sola al asignar), decidir las **observaciones**, **Terminar la revisión** y **Publicar informe** a la empresa.
- **1.8** — **Propuestas de cuenta** en la ficha de Cuentas para asientos: el supervisor aprueba, devuelve o rechaza todas (también cuentas nuevas).
- **1.7** — Botón **Diagnosticar** (documentos sin asiento del periodo y qué cuenta les falta, sin grabar nada); se toma solo al asignar.
- **1.6** — Expediente de solo lectura para los miembros en los trabajos de la fase 2.
- **1.5** — Trabajos **Revisión contable** y **Cuentas para asientos** con periodo; en ellos revisa también alguien del mismo nivel (desde Contador). Campo **Valor acordado** en la asignación. Ingresos y Egresos dejan de ofrecerse.

- **1.4** — **Revisar registros**: página de revisión con la empresa real; aprobar, devolver o rechazar cada registro de la Red, con la última palabra sobre lo devuelto. La ficha muestra los registros por estado. Columna **Aprobadas** por miembro (pantalla, PDF y Excel).
- **1.3** — La ficha muestra el **RUC** (verificado o no en el SRI), la dirección y si está obligado a llevar contabilidad. Excel y PDF incluyen el RUC.
- **1.2** — Bandeja **Solicitudes**: asignar quién hace el trabajo y quién lo revisa, acceso, instrucciones, mensajes con la empresa y con la Red, cancelar, PDF y Excel.
- **1.1** — Nuevo nombre: **Red Contable CaMaGaRe** (antes Red de Contadores). Los roles Preparador/Revisor se reemplazan por tres niveles: Auxiliar contable, Contador y Auditor. Nuevas columnas *Aspira a* y *Nivel*.
- **1.0** — Versión inicial: postulaciones, aprobar con rol, rechazar, miembros (suspender, reactivar, rol), formulario público.
