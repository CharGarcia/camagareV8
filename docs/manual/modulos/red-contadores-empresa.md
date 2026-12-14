---
titulo: Red Contable
resumen: Activa la Red Contable de CaMaGaRe para que contadores y auditores inscritos revisen tu contabilidad de un periodo y propongan cuentas para los asientos pendientes.
categoria: Contabilidad
ruta_modulo: modulos/red-contadores-empresa
tipo: modulo
visibilidad: todos
etiquetas: red contable, red de contadores, contador externo, delegar, tercerizar, outsourcing contable, ayuda contable, solicitar trabajo, revisión contable, revisar contabilidad, auditoría externa, cuentas para asientos, asientos pendientes, periodo, registrar ingresos, registrar egresos, contador freelance, en revisión, revisión de la red, aprobado, rechazado, avance, propuestas de cuenta, aprobar cuenta, cuenta nueva, plan de cuentas, configuración contable, informe, informe de revisión, observaciones, hallazgos, conclusión, pdf del informe
version: 1.6
orden: 0
estado: activo
---

La Red Contable son contadores y auditores inscritos en CaMaGaRe que pueden hacer por tu
empresa el trabajo contable que no alcanzas a hacer. Desde esta pantalla activas la Red, eliges
qué trabajos delegas y envías solicitudes. Un supervisor de CMG coordina cada solicitud.

## Qué es y para qué sirve

Sirve para delegar trabajo contable a contadores de confianza sin darles una cuenta en tu
empresa. La Red ofrece dos trabajos, siempre sobre un **periodo** (desde–hasta) que eliges tú:

- **Revisión contable**: un contador o auditor revisa la contabilidad del periodo (saldos,
  asientos y documentos) y te entrega observaciones y recomendaciones.
- **Cuentas para asientos**: completa las cuentas contables que faltan para que los documentos
  del periodo sin asiento puedan generarlo. Usa las cuentas que ya tiene tu empresa; si hace falta
  una nueva, la sugiere y alguien la aprueba antes de crearla.

La Red **solo consulta y propone**: no modifica tus documentos ni tus asientos. El miembro no entra
a tu sistema: ve, en su propio panel, el resumen, el balance, los mayores y los asientos **de
producción** del periodo de la solicitud, con tu empresa identificada solo por el seudónimo. Puede
consultarlo mientras la solicitud está abierta y su acceso vigente, y cada consulta queda registrada
(la ves en la pestaña **Información** de la solicitud).

Así funciona:

1. Tu empresa activa la Red y envía una solicitud («Revisión de noviembre») con el periodo y los archivos de respaldo.
2. El supervisor de CMG la revisa y se la asigna a un contador o auditor de la Red.
3. El miembro hace el trabajo sobre el periodo que indicaste.
4. Otro miembro (del mismo nivel o más alto) o el supervisor revisa su trabajo antes de entregártelo.

> **Ingresos y Egresos** ya no se ofrecen: quien trabaja en la Red no sabe cómo se cobró o pagó
> cada documento. Las solicitudes de ese tipo enviadas antes siguen hasta terminar.

**Confidencialidad:** los miembros de la Red no ven el nombre ni el RUC de tu empresa.
Trabajan con un código (seudónimo) y solo se comunican con el supervisor de CMG, nunca contigo
directamente. Solo entran a lo que cada solicitud permite y mientras está abierta. Todo lo que
hacen queda registrado.

## Requisitos previos

- Un **administrador** de la empresa debe activar la Red y aceptar los términos.
- Los usuarios que envían solicitudes necesitan permiso en este módulo
  (`/config/permisos-modulos`).

## Cómo se usa

### Activar la Red

1. Entra a **Red Contable** y pulsa **Activar la Red** (botón con engranaje, junto a **Excel**).
2. Marca los trabajos que delegas (Revisión contable, Cuentas para asientos o ambos).
3. Lee los términos, marca **Leí y acepto los términos** y pulsa **Activar**.

Luego el mismo botón se llama **Configurar la Red**. Ahí cambias los trabajos delegados o
desactivas la Red. Si la activaste con términos anteriores, para cambiar los trabajos debes leer
y aceptar los términos vigentes.

### Enviar una solicitud

1. Pulsa **Nueva solicitud** (arriba a la derecha).
2. Elige el trabajo, escribe un título y, si quieres, la fecha límite.
3. Indica el **periodo a trabajar** (desde y hasta). La Red solo ve la contabilidad de esas fechas.
4. En **¿Qué necesitas?** describe el trabajo: qué revisar, qué te preocupa, indicaciones.
5. Adjunta los archivos de respaldo: estados de cuenta, Excel, XML, PDF…
6. Pulsa **Enviar solicitud**.

### Seguir una solicitud

Haz clic en la fila para abrirla:

- **Solicitud**: los datos que enviaste. Se pueden cambiar mientras está *Solicitada* o *Asignada*.
- **Archivos**: agrega más respaldos mientras la solicitud está abierta.
- **Mensajes**: conversación con el supervisor de CMG.
- **Propuestas de cuenta** (solo en Cuentas para asientos): las cuentas que propone la Red (ver abajo).
- **Informe** (solo en Revisión contable, cuando está publicado): la conclusión y las observaciones (ver abajo).
- **Información** (solo administradores): quién la creó y la modificó, y su historial.

La columna **Avance** muestra cuántas transacciones registró la Red y cuántas ya están aprobadas
(por ejemplo *3/5*).

### Aprobar las cuentas que propone la Red (Cuentas para asientos)

En una solicitud de **Cuentas para asientos**, el contador de la Red propone con qué cuenta
contabilizar los documentos del periodo que no tienen asiento. Cuando las entrega, aparecen en la
pestaña **Propuestas de cuenta** de la solicitud. Cada propuesta dice el concepto que falta, dónde
se pondría (un proveedor, un cliente, una forma de cobro, un concepto, o la General), cuántos
documentos afecta, la cuenta y la justificación del contador.

- Si es una **cuenta nueva**, puedes corregir su nombre o su código antes de aprobar; la cuenta se
  crea en el **Plan de Cuentas** al aprobar, bajo la cuenta madre que se propuso.
- **Aprobar**: la cuenta queda en la **Configuración Contable** solo donde faltaba (nunca reemplaza
  una cuenta que ya tenías) y se generan los asientos pendientes del periodo. La propuesta dice
  cuántos se generaron.
- **Devolver** (con observación): vuelve al contador para corregirla.
- **Rechazar** (con observación): no se aplica.

Si alguien ya había puesto una cuenta en ese lugar, la propuesta queda **Ya resuelta** y no se
cambia nada. Las propuestas de cuentas existentes también las puede aprobar el revisor de la Red
o el supervisor de CMG: la primera decisión es la que vale.

### Informe de la Revisión contable

Cuando la Red termina una **Revisión contable** y el supervisor de CMG la publica, la solicitud
muestra la pestaña **Informe** (y te llega un mensaje en la solicitud). Trae:

- La **conclusión** general de la revisión del periodo.
- Las **observaciones aprobadas**, de la más importante a la menos: tipo (*Error*, *Riesgo* o
  *Mejora*), importancia, sobre qué es (una cuenta, un asiento, un hallazgo o general), qué se
  encontró y qué se recomienda.

El botón PDF descarga, imprime o muestra el informe. La revisión **solo observa**: no cambió nada
de tu contabilidad; las correcciones las haces tú en cada módulo. El informe no lleva nombres de
los miembros de la Red.

### Solicitudes de Ingresos y Egresos enviadas antes

Cada cobro o pago que registra la Red aparece en **Ingresos** o **Egresos** con la insignia
**En revisión (Red)**. Mientras está así reserva el saldo de lo que cobra o paga, pero no tiene
asiento ni cuenta en bancos, caja ni reportes, y nadie de la empresa lo puede modificar ni anular.

Un contador de mayor nivel (o el supervisor de CMG) lo revisa:

- **Aprobado**: pasa a *Registrado*, se genera su asiento y cuenta en bancos y reportes como
  cualquier otro.
- **Devuelto**: vuelve al contador para corregirlo; sigue *En revisión (Red)*.
- **Rechazado**: queda *Anulado* y libera el saldo que reservaba.

Cuando todo está revisado, la solicitud pasa a *Terminada*.

## Campos del formulario

| Campo | Obligatorio | Qué significa |
|-------|-------------|---------------|
| Trabajo | Sí | Revisión contable o Cuentas para asientos. Solo aparecen los trabajos que delegaste. |
| Título | Sí | Un nombre corto para reconocer la solicitud (hasta 200 caracteres). |
| Fecha límite | No | Hasta cuándo necesitas el trabajo. No puede ser anterior a hoy. |
| Periodo a trabajar | Sí | Desde y hasta qué fecha trabaja la Red. No puede empezar en el futuro ni pasar de un año. |
| ¿Qué necesitas? | No | Las indicaciones para el contador. No escribas contraseñas ni claves. |
| Archivos de respaldo | No | Hasta 20 archivos de 10 MB cada uno (PDF, XML, Excel, CSV, imágenes, Word, ZIP, TXT). |

## Permisos

- **Activar, configurar o desactivar la Red**: solo administradores (nivel 2) y superadministradores (nivel 3).
- **Ver**: el listado de solicitudes.
- **Crear**: enviar solicitudes nuevas.
- **Modificar**: cambiar una solicitud, agregar o quitar archivos y cancelarla.
- **Acceso total**: ve las solicitudes de toda la empresa. Sin acceso total, cada usuario ve solo las que él envió.
- **Aprobar propuestas de cuenta**: administradores (nivel 2 y 3) y el **contador registrado de la empresa** (el usuario cuya cédula coincide con el RUC del contador en los datos de la empresa). Ellos ven las propuestas de cualquier solicitud de la empresa.

## Reglas de negocio

- La Red solo puede entrar a la empresa mientras esté **activa**. Si la desactivas, nadie de la
  Red puede entrar desde ese momento. Las solicitudes abiertas quedan en pausa hasta que la
  vuelvas a activar, y al reactivarla hay que aceptar los términos otra vez.
- Solo puedes pedir trabajos que hayas delegado en la configuración.
- La Red solo ve la contabilidad del **periodo** de la solicitud, y solo mientras la solicitud está abierta.
- Una solicitud se puede **cambiar o cancelar** solo mientras está *Solicitada* o *Asignada*.
  Cuando el contador ya empezó, pide los cambios por **Mensajes**.
- Cancelar pide un motivo. La solicitud no se borra: queda en el listado como *Cancelada*.
- Enviar dos veces la misma solicitud (doble clic o reintento tras un error de conexión) no
  crea otra: el sistema avisa que ya estaba registrada.
- Los archivos quitados no se borran del servidor: quedan guardados para la auditoría.
- Una propuesta de cuenta aprobada **solo completa** lo que faltaba en la Configuración Contable:
  nunca cambia una cuenta ya puesta. Aprobarla crea la cuenta nueva (si lo era), guarda la regla y
  queda registrada en el historial; luego se generan los asientos pendientes del periodo.

Estados de una solicitud:

| Estado | Qué significa |
|--------|---------------|
| Solicitada | La enviaste; el supervisor todavía no la asigna. |
| Asignada | Ya tiene un contador, que aún no empieza. |
| En proceso | El contador está registrando. |
| Entregada / En revisión | El contador terminó y un revisor está revisando lo registrado. |
| En corrección | El revisor devolvió algún registro para corregirlo. |
| Terminada | Todo lo registrado fue revisado. |
| Cancelada | La cancelaste (o el supervisor la cerró); se muestra el motivo. |

## Integraciones con otros módulos

- **Contabilidad**: la Red consulta los saldos, asientos y documentos del periodo, sin modificarlos.
- **Configuración contable**: una cuenta propuesta en *Cuentas para asientos* se aplica solo cuando
  alguien la aprueba, y únicamente completa lo que la empresa no tenía configurado.
- **Ingresos y Egresos** (solicitudes anteriores): lo que registró la Red aparece marcado
  «En revisión (Red)» hasta que se aprueba (pasa a *Registrado*) o se rechaza (queda *Anulado*).

## Errores frecuentes

- **«Solo un administrador de la empresa puede activar o desactivar la Red»**: pídele a un administrador que lo haga.
- **«La empresa no delegó ese trabajo a la Red»**: actívalo en **Configurar la Red**.
- **«Indica el periodo a trabajar»**: llena las dos fechas del periodo.
- **«El periodo puede ser de un año como máximo»**: divide el trabajo en dos solicitudes.
- **«… ya no se ofrece en la Red Contable»**: Ingresos y Egresos se retiraron; elige otro trabajo.
- **«La solicitud ya está en proceso»**: el contador ya empezó; escribe al supervisor en **Mensajes**.
- **«Los términos se actualizaron»**: recarga la página, vuelve a leer los términos y acéptalos.
- **«Esta propuesta ya fue decidida o no te toca revisarla»**: otra persona ya la decidió, la solicitud no está en revisión o no eres administrador ni el contador de la empresa.
- **«Escribe qué hay que corregir…» / «Escribe por qué se rechaza…»**: para devolver o rechazar hace falta la observación.
- **«Ya existe una cuenta con el código …»**: deja el código vacío para que se asigne el siguiente libre.
- **«Tipo de archivo no permitido»**: convierte el archivo a PDF, Excel o ZIP.

## Historial de cambios

- **1.6** — Pestaña **Informe** en las solicitudes de Revisión contable: conclusión y observaciones aprobadas, con PDF, cuando el supervisor de CMG lo publica.
- **1.5** — Pestaña **Propuestas de cuenta** en las solicitudes de Cuentas para asientos: aprobar (crea la cuenta nueva si hace falta, la deja en la Configuración Contable y genera los asientos), devolver o rechazar.
- **1.4** — Los miembros consultan la contabilidad del periodo en un expediente de solo lectura, sin entrar al sistema; cada consulta queda registrada.
- **1.3** — Trabajos nuevos **Revisión contable** y **Cuentas para asientos**, con periodo obligatorio. Ingresos y Egresos dejan de ofrecerse. Términos v1: quien activó con los anteriores los acepta al cambiar los trabajos.

- **1.2** — Lo que registra la Red aparece en Ingresos y Egresos **En revisión (Red)** y, al revisarse, queda *Registrado* (aprobado) o *Anulado* (rechazado).
- **1.1** — El servicio pasa a llamarse **Red Contable CaMaGaRe** (antes Red de Contadores).
- **1.0** — Versión inicial: activar la Red, solicitudes con archivos y mensajes con el supervisor.
