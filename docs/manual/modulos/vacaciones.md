---
titulo: Vacaciones
resumen: Días de vacaciones a los que tiene derecho cada empleado, los que ya gozó y su saldo.
categoria: Nómina
ruta_modulo: modulos/vacaciones
tipo: modulo
visibilidad: todos
etiquetas: vacaciones, dias de vacaciones, descanso, saldo de vacaciones, antiguedad, gozadas, periodo vacacional, buscar vacaciones, buscador, filtros, filtrar vacaciones, vacaciones por empleado, chips, periodos, periodos de vacaciones, periodos tomados, periodos pagados, vacaciones tomadas, vacaciones pagadas, vacaciones no gozadas, vacaciones acumuladas, saldo inicial de vacaciones, ajustar saldo, empleados de otro sistema, migracion de empleados, vacaciones al dia, solicitud de vacaciones, solicitar vacaciones, pedir vacaciones, permiso de vacaciones, formulario de vacaciones, enlace por correo, aprobar vacaciones, rechazar vacaciones, autorizar vacaciones, solicitudes pendientes, pdf de vacaciones, imprimir vacaciones, detalle de vacaciones
version: 1.10
orden: 40
estado: activo
---

El módulo de **Vacaciones** lleva la cuenta de los días que le corresponden a
cada empleado, los que ya tomó y los que le quedan.

## Días de derecho

El derecho crece con la antigüedad: la base son **15 días por año** y, pasados
los cinco primeros años, se suma **un día más por cada año adicional** (16 días
el sexto año, 17 el séptimo…), con un **tope de 30 días**.

El sistema calcula el derecho a partir de la fecha de ingreso del empleado, así
que esa fecha tiene que estar bien en su ficha.

### Saldo de cada vacación (a su fecha desde)

Al registrar o abrir una vacación, el panel de saldo se calcula **a la fecha
desde de esa vacación**, no a la fecha de hoy. Así cada registro muestra lo que
el empleado tenía disponible justo antes de él, y ese número no cambia aunque
después se registren otras vacaciones. Si cambia la fecha desde, el saldo se
vuelve a calcular.

| Dato | Qué es |
|------|--------|
| Antigüedad a esa fecha | Tiempo desde la fecha de ingreso hasta la fecha desde, y los días de derecho de ese año |
| Derecho acumulado | Días ganados desde el ingreso hasta la fecha desde, con la parte proporcional del año en curso |
| Tomados/pagados antes del sistema | Días de los períodos marcados como ya tomados o pagados antes de usar el sistema |
| Vacaciones anteriores | Días de las vacaciones registradas que empiezan antes de esta (sin las anuladas ni la que está abierta) |
| Disponible al (fecha) | Derecho acumulado − tomados/pagados antes − vacaciones anteriores |
| Esta vacación | Días gozados de la vacación que está registrando o editando |
| Queda después | Disponible − esta vacación. En rojo si queda en negativo |

> Ejemplo: un empleado tiene vacaciones en marzo y en agosto. Al abrir la de
> marzo se ve lo que tenía en marzo (sin restar la de agosto); al abrir la de
> agosto, lo que tenía en agosto (ya restada la de marzo).

En la ficha del empleado (módulo **Empleados**, pestaña *Vacaciones*) el saldo
general del empleado sigue siendo a la fecha de hoy.

## Períodos ya tomados o pagados antes del sistema

Cuando un empleado viene de otro sistema con varios años en la empresa, el
sistema le calcula todo el derecho desde su fecha de ingreso y el saldo sale
inflado. Para dejarlo al día, marque los **períodos** (años de trabajo) que el
empleado ya **tomó** o **cobró** antes de usar el sistema: sus días dejan de
contar en el saldo.

### Cómo marcarlos

1. Abra la ficha del empleado en el módulo **Empleados** y vaya a la pestaña
   **Vacaciones**. Ahí se muestra un cuadro con todos sus períodos, del más
   antiguo al más nuevo. (Al registrar una vacación en este módulo solo se ve el
   saldo del empleado, no el detalle de períodos.)
2. Marque la casilla de cada período ya tomado o pagado. Puede marcar varios a
   la vez, o todos con la casilla del encabezado.
3. En **Antes del sistema** aparecen los días del período completo. Si solo tomó
   una parte (por ejemplo 10 de 15), cambie el número.
4. Si quiere, escriba una **observación** (por ejemplo *Tomadas en el sistema
   anterior*).
5. Pulse **Marcar como tomados** o **Marcar como pagados** y confirme.

Marcar un período no genera ningún valor ni toca el rol de pagos: solo ajusta el
saldo de días.

### Qué muestra el cuadro

| Columna | Qué significa |
|---------|---------------|
| # | Número del período: 1 es el primer año de trabajo |
| Desde / Hasta | Fechas del año de trabajo, contadas desde la fecha de ingreso |
| Derecho | Días que da ese año. En el año en curso muestra lo acumulado hasta hoy y el total (por ejemplo *7,5 de 16*) |
| Antes del sistema | Días marcados como tomados o pagados antes de usar el sistema |
| En el sistema | Días de las vacaciones registradas en este módulo que se descuentan de ese período |
| Pendiente | Días que al empleado todavía le quedan de ese período |
| Situación | Pendiente, Parcial, Vacaciones tomadas (marcado como tomado), Pagado antes del sistema, Gozado en el sistema o En curso |

Las vacaciones registradas en el sistema se descuentan del **período pendiente
más antiguo** que no esté marcado. Por eso, si registró vacaciones antes de
marcar los períodos viejos, esas vacaciones pueden aparecer cubriendo el primer
año: marque igual los períodos que el empleado ya tomó antes, aunque se vean
como *Gozado en el sistema*, y esos días pasarán solos al período que sigue.

El **año en curso** no se puede marcar hasta que se complete. Si el empleado
gozó más días de los que lleva acumulados, el cuadro lo avisa como días gozados
por adelantado y el saldo queda en negativo.

### Quitar una marca

Pulse la flecha circular al final de la fila y confirme. Los días de ese período
vuelven a contar en el saldo. Para cambiar los días de un período ya marcado,
quite la marca y vuelva a marcarlo.

Si después de marcar se corrige la **fecha de ingreso** del empleado, los
períodos marcados con las fechas anteriores muestran un aviso: revíselos y
quite la marca de los que ya no correspondan.

## Registrar días gozados

1. Pulse **Nuevo**.
2. Elija el **empleado**.
3. Indique **desde** y **hasta**.
4. Revise los **días gozados** calculados.
5. Indique el **mes del rol** en el que se refleja.
6. Guarde.

> También puede registrarlas desde la ficha del empleado (módulo **Empleados**,
> pestaña *Vacaciones*, botón **Registrar vacación**): es el mismo formulario con
> el empleado ya fijado, y ahí mismo se ven, se editan y se eliminan las que ya
> tiene registradas.

Al **editar** una vacación puede cambiar su **estado** (registrado, pagado o
anulado); el que elija es el que queda guardado.

## Solicitudes de vacaciones

El empleado **no entra al sistema**: recibe por correo un enlace personal, llena
ahí su solicitud y en el sistema se aprueba o se rechaza. Al aprobarla, la
vacación queda registrada sola, con sus días y su valor.

### 1. Enviarle el enlace al empleado

1. Abra la ficha del empleado (módulo **Empleados**) y vaya a la pestaña
   **Vacaciones**.
2. Pulse **Enviar solicitud**. Se propone el correo de la ficha; puede cambiarlo.
3. Confirme.

El empleado recibe un correo con el botón *Solicitar mis vacaciones*. El enlace
es **personal**, sirve **una sola vez** y **caduca a los 15 días**. Si le envía
otro, el anterior queda anulado: siempre vale el último.

> Si la empresa no tiene configurado el correo, el envío falla y el sistema lo
> avisa en ese momento: use **Copiar enlace** y mándeselo por WhatsApp o como
> prefiera. El enlace funciona igual.

### 2. Lo que llena el empleado

Al abrir el enlace ve su nombre, su antigüedad y los **días que tiene
disponibles**, y completa:

| Campo | Detalle |
|-------|---------|
| Desde / Hasta | Días que quiere tomar. Los días se calculan solos con ese rango |
| Días que solicita | Sugeridos por las fechas; puede corregirlos si no toma el rango completo |
| Motivo | Opcional |
| Teléfono de contacto | Opcional: dónde ubicarlo mientras esté de vacaciones |

No puede pedir más días de los que abarcan las fechas, ni más de su saldo, ni
fechas de hace más de 30 días. Al enviar, el enlace se consume y la solicitud
queda **esperando aprobación**.

### 3. Aprobar o rechazar

En la pestaña **Vacaciones** de la ficha del empleado (módulo **Empleados**):

- **Aprobar** (✔) registra la vacación del empleado con esas fechas y días: el
  valor se calcula con su sueldo, el mes del rol sale de la fecha *desde* y el
  saldo se actualiza al momento. Puede dejar un comentario.
- **Rechazar** (✘) pide el **motivo**, que es obligatorio.
- En ambos casos, la casilla *Avisar al empleado por correo* le manda el
  resultado. Si la desmarca, no se le avisa.
- Mientras el empleado no haya usado el enlace, puede **anularlo** (✘).

Aprobar una solicitud es lo mismo que registrar la vacación a mano: si el rol
mensual de ese período ya está pagado, el sistema no deja aprobarla y dice por
qué.

### Estados de una solicitud

| Estado | Qué significa |
|--------|---------------|
| Enviada al empleado | El enlace salió y se espera que el empleado lo llene |
| Esperando aprobación | El empleado ya la envió |
| Aprobada | Se registró la vacación (queda enlazada a ella) |
| Rechazada | No se registró nada; el motivo queda guardado |
| Anulada | El enlace se anuló antes de que el empleado lo usara |

### Imprimir la solicitud

El botón **PDF** (🗎) de cada solicitud descarga el documento con los datos del
empleado, las fechas y días pedidos, el motivo, la resolución (quién y cuándo) y
las firmas del empleado y de quien autoriza.

## PDF del detalle de vacaciones de un empleado

En la pestaña **Vacaciones** de la ficha del empleado, el botón **Detalle PDF**
descarga su historial completo:

- Resumen: fecha de ingreso, antigüedad, sueldo base, derecho del año, derecho
  acumulado, días tomados o pagados antes del sistema, gozados y **saldo**.
- Cuadro de **períodos** (años de trabajo) con su situación.
- **Vacaciones registradas** con fechas, días, días de derecho, **valor**, mes
  del rol, estado y observación, con los totales al pie.
- Si hay vacaciones en estado *pagado*, se suma aparte el **valor ya pagado por
  vacaciones**. Las anuladas salen en gris y no suman.

## Validaciones

| Regla | Detalle |
|-------|---------|
| Empleado | Obligatorio |
| Fechas desde y hasta | Ambas obligatorias |
| Orden de fechas | *Hasta* no puede ser anterior a *desde* |
| Días gozados | Mayores a cero |
| Mes del rol | Entre 1 y 12 |

## Relación con el rol de pago

Las vacaciones registradas se reflejan en el rol del mes indicado. Por eso el
campo *mes del rol* importa: unas vacaciones tomadas a fin de mes pueden
liquidarse en el rol del mes siguiente.

## Buscar y filtrar el listado

Arriba de la tabla hay un solo grupo: el botón del **embudo**, el cuadro de
búsqueda, el botón de columnas y los botones **PDF** y **Excel**.

**Ordenar.** Clic en el encabezado de cualquier columna para ordenar por ella; un
segundo clic invierte el orden. Con **Shift + clic** se encadenan hasta tres
columnas (por ejemplo, empleado y dentro de cada empleado la fecha).

**Columnas.** El botón de columnas oculta o muestra las que quiera, incluidas
*Mes del rol*, *Usuario* y *Registrado*; se recuerda por usuario.

**PDF y Excel.** Descargan el listado completo con la búsqueda, los filtros y el
orden que tenga en pantalla. El PDF totaliza días y valor sin contar las
vacaciones anuladas. El Excel incluye además la observación.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en las columnas de la vacación: empleado,
identificación, desde, hasta (tal como se ven, por ejemplo *07-07-2026*), días y
valor. Además busca en la observación, en el mes del rol al que se imputa (por
ejemplo *Julio 2026*) y en el usuario que la registró. La columna **Estado** no
entra en la búsqueda libre: para filtrar por ella use la ventana de filtros.
Puede escribir varias palabras en cualquier orden y no importan mayúsculas ni
tildes. Para limpiar, borre el texto o pulse Escape en el cuadro. Mientras
busca, aparece un **círculo girando** al final del cuadro y la tabla se ve
atenuada.

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios.
Llene los que necesite y pulse **Aplicar**; nada se aplica hasta ese momento. La
ventana solo se cierra con la X, Cancelar, Aplicar o Limpiar filtros.

| Bloque | Filtros |
|--------|---------|
| Vacación | Desde (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), hasta, mes y año del rol, estado (registrado, pagado, anulado) y si afecta al rol |
| Valores | Días gozados, días de derecho y valor (cada uno con mínimo y máximo) |
| Empleado | Empleado, identificación, observación y usuario que registró |
| Registro | Fecha de registro (con los mismos atajos) |

Los selectores *Año del rol* y *Usuario que registró* listan solo lo que la
empresa ya usó.

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**. La **×** quita solo ese filtro, y con el cuadro vacío la tecla
**Retroceso** quita el último.

> Quien no tenga **acceso total** solo ve las vacaciones que registró él mismo.

## Permisos

| Acción | Permiso que necesita |
|--------|----------------------|
| Ver el listado, el saldo y el cuadro de períodos | Ver |
| Registrar vacaciones y marcar períodos | Crear |
| Quitar la marca de un período | Eliminar. Sin **acceso total**, solo las marcas que hizo el propio usuario |
| Enviarle el enlace al empleado | Crear |
| Aprobar una solicitud (registra la vacación) | Crear |
| Rechazar una solicitud o anular un enlace | Actualizar |
| Ver e imprimir solicitudes | Ver |

> Sin **acceso total**, cada usuario solo ve y resuelve las solicitudes que él
> mismo envió, igual que con las vacaciones del listado.

## Errores frecuentes

- **"La fecha hasta no puede ser anterior a la fecha desde"**: invirtió las
  fechas.
- **El saldo de días no es el que esperaba**: revise la fecha de ingreso del
  empleado, que es la base del cálculo de antigüedad, y que los períodos que ya
  tomó o cobró antes de usar el sistema estén marcados.
- **"El período ya está marcado"**: otro usuario lo marcó mientras usted tenía
  la ventana abierta. Cierre y vuelva a elegir al empleado.
- **"El período todavía está en curso"**: solo se marcan años de trabajo
  completos.
- **"El empleado no tiene fecha de ingreso"**: regístrela en su ficha (módulo
  Empleados); sin ella no hay períodos que mostrar.
- **El empleado dice que "el enlace no es válido o ya no está disponible"**: ya
  lo usó, el enlace caducó (15 días), se envió uno nuevo que anuló al anterior, o
  la empresa está inactiva. Envíele uno nuevo desde su ficha.
- **"No se pudo enviar el correo"** al mandar la solicitud: la empresa no tiene
  configurado el correo. El enlace sí se creó: cópielo y envíeselo usted.
- **"Esta solicitud ya fue resuelta"**: otro usuario la aprobó o la rechazó
  mientras usted tenía la ventana abierta. Actualícela.
- **"Las solicitudes de vacaciones todavía no están habilitadas en la base de
  datos"**: falta aplicar `database/modulos_vacaciones_solicitudes.sql`. Avise al
  administrador; el resto del módulo sigue funcionando igual.

## Historial de cambios

- **1.10** — El listado se puede ordenar por cualquier columna (hasta tres con Shift + clic), suma las columnas *Mes del rol*, *Usuario* y *Registrado*, el filtro por fecha de registro y la descarga en **PDF** y **Excel**.
- **1.9** — El saldo del formulario de cada vacación se calcula ahora **a su
  fecha desde** (antes era a la fecha de hoy y cambiaba con cada registro nuevo).
  Muestra *Disponible al (fecha)*, *Esta vacación* y *Queda después*. Igual en el
  formulario que se abre desde la ficha del empleado.

- **1.8** — Se quitaron los botones **Períodos** y **Solicitudes** del listado, y
  el formulario de cada vacación ya no muestra el detalle de períodos (solo el
  panel de saldo). Los períodos y las solicitudes se manejan desde la pestaña
  **Vacaciones** de la ficha del empleado (módulo **Empleados**).

- **1.7** — El botón **PDF** del documento pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **1.6** — Corregido: en la ventana de **Solicitudes**, los cuadros para escribir —el correo al
  *enviar la solicitud*, el *comentario* al aprobar y el *motivo* al rechazar— no
  aceptaban texto: se veían, pero al escribir no pasaba nada. Ya se puede escribir con
  normalidad (también desde la pestaña *Vacaciones* de Empleados).

- **1.5** — Las vacaciones se pueden registrar, editar y eliminar también desde
  la ficha del empleado (pestaña *Vacaciones*), con el mismo formulario. Además,
  al editar una vacación ya **no se pierde su estado**: antes, guardar una
  vacación *pagada* o *anulada* la devolvía a *registrada*.
- **1.4** — Solicitudes de vacaciones: se le envía al empleado un enlace personal
  por correo, él llena su solicitud desde ahí (sin entrar al sistema) y se
  aprueba o se rechaza desde la pestaña *Vacaciones* de su ficha o desde la
  bandeja **Solicitudes** del listado. Al aprobar se registra la vacación. Nuevos
  PDF: la solicitud (con firmas) y el detalle de vacaciones del empleado (con
  períodos, valores y lo ya pagado). Requiere aplicar
  `database/modulos_vacaciones_solicitudes.sql`.

- **1.3** — En la columna *Situación* del cuadro de períodos, los marcados como
  tomados se muestran como *Vacaciones tomadas* (antes *Tomado antes del
  sistema*). Aplica aquí y en la pestaña *Vacaciones* del módulo Empleados.

- **1.2** — Períodos ya tomados o pagados antes del sistema: al elegir un
  empleado se ve el cuadro de sus años de trabajo y se marcan los que ya gozó o
  cobró (completos o en parte), para dejar al día el saldo de quienes vienen de
  otro sistema. Nuevo botón **Períodos** en el listado, y el mismo cuadro en la
  pestaña **Vacaciones** de la ficha del empleado (módulo Empleados). El panel de
  saldo muestra ahora el derecho acumulado y los días tomados/pagados antes.

- **1.1** — Nuevo buscador del listado: búsqueda libre en todas las columnas
  (sin Estado) y botón embudo con la ventana de filtros; se suman los filtros de
  afecta al rol, días de derecho, identificación, observación y usuario que
  registró. Los filtros activos se ven como chips dentro del cuadro.
- **1.0** — Versión inicial.
