---
titulo: Roles de pago
resumen: Cálculo del sueldo de cada empleado en un periodo, con sus ingresos y descuentos.
categoria: Nómina
ruta_modulo: modulos/roles-pago
tipo: modulo
visibilidad: todos
etiquetas: rol de pago, estado del rol, rol generado, rol pagado, rol contabilizado, rol sin asiento, vacaciones mensualizadas, provision de vacaciones, provision de desahucio, desahucio, no provisionar, fondos de reserva en rol, fondos de reserva planilla iess, fondos de reserva por pagar iess, decimo mensualizado, decimo acumulado, ingresos no gravados, gasto fondos de reserva, cuentas propias del empleado, asiento por empleado, un asiento general, asiento automatico, cambie la forma de pago, recibos, recibo para firmar, firma del empleado, neto cero, sin valor a pagar, imprimir recibos, empleado en contra, descuento automatico, cuenta por cobrar empleado, saldo en contra mes siguiente, sale en contra, neto negativo, valor negativo, saldo en contra, debe a la empresa, mover prestamo al siguiente mes, roles, enviar rol por correo, correo del empleado, editar correo, varios correos, destinatario, avisos del rol, avisos tapan el modal, no se puede cerrar el rol, empleados sin periodo, pendientes de desembolso, nomina, sueldo, quincena, semanal, mensual, pago de empleados, descuentos, liquido a recibir, neteo, quincena sin pagar, quincena pendiente, no aparece el rol mensual en egresos, no puedo pagar el rol mensual, doble pago, pagar dos veces, anticipo sin pagar, prestamo sin desembolsar, no puedo desembolsar el prestamo, cuota perdida, cargar novedades por excel, por pagar, ya entregado, ingresos de quincena, bono en quincena, horas extra en quincena, observacion, observaciones, detalle de novedad, motivo del descuento, asiento contable, contabilizacion, cuentas de nomina, prestamo quirografario, prestamo hipotecario, prestamo empresa, prestamos iess, aporte iess, base del iess, con iess, sin iess, bonos, comisiones, horas extra, dias no laborados, faltas, dias laborados, sueldo ganado, fondos de reserva, decimo tercero, decimo cuarto, buscar rol de pago, buscador, filtros, filtrar roles, buscar empleado en el rol, buscar rubro, chips, ordenar, ordenamiento, ordenar por periodo, ordenar columnas, orden del listado, periodo mas reciente, imprimir, impresora, eliminar rol, anular rol, rol eliminado, nomina duplicada, nomina contabilizada dos veces, asiento duplicado, asiento general e individual, rol migrado, asiento migrado, cuadre del asiento, asiento no cuadra con el rol, gasto de nomina inflado, asiento sigue contabilizado, asiento de rol eliminado, pagado, pago pendiente, pago parcial, estado de pago, referencia del pago, egreso del rol, ver egreso, pdf del egreso, comprobante de egreso, con que se pago, como se pago, transferencia, cheque, pestaña pago, rol migrado incompleto, faltan empleados en el rol, empleados inactivos desaparecen, rol migrado cambio de valores, rol migrado se recalcula, quincena en novedades, empleado omitido en la quincena, falta un empleado en la quincena, quincena cargada por excel
version: 1.31
orden: 30
estado: activo
---

El **rol de pago** calcula lo que cobra cada empleado en un periodo: el sueldo,
más lo que suman las novedades a favor, menos los descuentos.

## Tipos de rol

Un mismo módulo cubre los tres ritmos de pago:

| Tipo | Periodo | Dato adicional |
|------|---------|----------------|
| Mensual | Un mes completo | — |
| Quincenal | Una quincena por mes (el anticipo de mitad de mes) | — |
| Semanal | Una semana | **Semana**: de 1 a 5 |

Por mes se genera **una sola quincena**: al elegir *Quincena* en **Nuevo** no
hay número que escoger. Las novedades que se registran para la quincena se
descuentan en esa única corrida (con dos quincenas se cargaban en ambas). Las
quincenas 2 que ya existían, por ejemplo las migradas del sistema anterior, se
siguen viendo y pagando.

**Quincena registrada en Novedades.** Si un empleado ya tiene su quincena del
mes como novedad **Quincena** (a mano o por la plantilla de Novedades), el rol de
QUINCENA de ese mes **lo omite** y lo avisa en *Empleados omitidos: su quincena
ya está en Novedades*: esa quincena la descuenta el rol mensual, igual que un
anticipo (*Pendientes de desembolso* mientras no se pague). Para pagarla con el
rol de quincena, elimine la novedad y vuelva a abrir el rol. Al revés, no se
puede registrar la novedad Quincena de un empleado que ya está en el rol de
QUINCENA del mes.

En el listado, la columna **Tipo** distingue cada ritmo con su propio color e
ícono de calendario: **Rol Mensual** en celeste, **Quincena** en gris oscuro y
**Semanal** en ámbar. El mismo distintivo encabeza la ventana del rol al abrirlo.

La columna **Período** dice de qué parte del mes se trata, sin números sueltos:

| Tipo | Cómo se muestra |
|------|-----------------|
| Mensual | *Mayo 2026* |
| Quincenal | *Quincena 1 · 1 al 15 de Mayo 2026* (una quincena 2 anterior: *Quincena 2 · 16 al 31 de Mayo 2026*) |
| Semanal | *Semana 3 · 15 al 21 de Mayo 2026* |

Los días son **por convención**, no fechas registradas: la quincena 1 va del 1
al 15 y la 2 del 16 al último día del mes; las semanas van de 7 en 7 (1 al 7,
8 al 14, 15 al 21, 22 al 28 y la semana 5 del 29 al fin de mes). Si la semana 5
no cabe en el mes (febrero no bisiesto) se muestra solo *Semana 5 · Febrero
2026*. El mismo texto aparece en la ventana del rol, en el PDF, en el Excel y
sirve para buscar en el listado.

El mes debe estar entre 1 y 12, y el año ser válido.

## Neteo entre roles

Cuando se paga por quincenas o semanas, lo ya entregado en el periodo se
descuenta del siguiente rol: el sistema **netea** para que el empleado no cobre
dos veces lo mismo. Por eso el orden de generación importa: primero la quincena
1, después la 2.

En la **quincena** y la **semana** solo hay **ingresos** (con o sin IESS) y
**descuentos**. Los **días no laborados** y el **aviso de salida** afectan
siempre al rol **mensual**, aunque al registrarlos se elija quincena o semana.

Al cerrar el mes, el rol mensual:

- **resta** lo que ya se pagó en las quincenas o semanas del mes (*Neteo
  semanas/quincenas del mes*) y los descuentos que se aplicaron en ellas;
- **vuelve a sumar** los ingresos que esas corridas pagaron además de su base
  (horas, otros ingresos, rubros fijos quincenales). Aparecen con el nombre de la
  corrida, por ejemplo *"Otros Ingresos — Quincena 1"*. Así el mensual no los
  descuenta, y los que aportan al IESS entran a la base del mes (en la quincena
  no se calcula IESS).

Ejemplo con sueldo de 480, quincena de 240 y un bono de 50 con IESS registrado
para la quincena:

| Rol | Concepto | Valor |
|-----|----------|-------|
| Quincena 1 | Quincena + bono | 290,00 (pagado) |
| Mensual | Sueldo | 480,00 |
| Mensual | Otros Ingresos — Quincena 1 | 50,00 |
| Mensual | Aporte IESS (9,45% de 530) | −50,09 |
| Mensual | Neteo semanas/quincenas del mes | −290,00 |
| Mensual | Neto a pagar | 189,91 |

En el mes el empleado recibe 290,00 + 189,91 = 479,91: el sueldo más el bono,
menos el IESS de ambos.

Solo se netean las quincenas y semanas que **ya tienen un pago** registrado en
Egresos; si una quincena todavía no se pagó, sus ingresos se cobran cuando se
pague esa quincena.

### Quincenas o semanas sin pagar bloquean el pago del rol mensual

Como el mensual solo resta lo ya pagado, pagarlo mientras una quincena o semana
del mismo mes sigue pendiente le entregaría al empleado el mes completo **y**
después esa quincena. Para evitar el doble pago, por empleado:

- **El rol mensual no se puede pagar** mientras el empleado tenga una quincena o
  semana del mes con saldo pendiente. En **Egresos → Nómina** su rol mensual no
  aparece, *Generar egresos* lo deja en la lista de errores con el motivo, y al
  ver el rol mensual sale el aviso **«semana(s)/quincena(s) del mes sin
  pagar»** con cada empleado y el saldo. Pague primero esa quincena (el rol
  mensual se recalcula solo y la descuenta) o anúlela si no se va a pagar.
- **Una quincena o semana no se puede pagar** si el rol mensual de ese empleado
  ya tiene un pago (o el rol está marcado *Pagado*): no se descontó en el mes,
  así que pagarla sería pagar dos veces. Tampoco aparece en Egresos → Nómina.
  En ese caso el resto del rol mensual sí se puede terminar de pagar.
- Una quincena y el rol mensual del mismo empleado no pueden ir **en el mismo
  egreso**: registre primero el egreso de la quincena.

Los demás empleados del rol no se ven afectados.

### Anticipos y préstamos empresa sin pagar también bloquean el pago del rol

El rol descuenta el **Anticipo** solo por lo que ya se le entregó al empleado
por egreso, y la cuota del **Préstamo Empresa** solo cuando el préstamo ya se
desembolsó. La misma regla se aplica, por empleado y período, al rol (mensual,
quincena o semana) donde se descuentan:

- **El rol no se puede pagar** mientras tenga un anticipo sin pagar o una cuota
  de un préstamo empresa sin desembolsar en su período. Pague primero el anticipo
  o el desembolso en **Egresos → Nómina** (el rol se recalcula y lo descuenta) o
  cambie la novedad a otro período. El aviso amarillo del rol los lista.
- **El anticipo no se puede pagar** si el rol donde se descontaría ya tiene un
  pago: ya no se recuperaría.
- **El préstamo empresa no se puede desembolsar** si alguna de sus cuotas cae en
  un rol ya pagado que no la descontó: esa cuota no se cobraría nunca.
- En esos dos casos la novedad tampoco se puede mover de período (su rol ya está
  pagado). Si corresponde pagarla: anule el egreso de ese rol, pague el anticipo
  o el desembolso, y vuelva a pagar el rol, que ya sale con el descuento.

Aplica igual a las novedades registradas a mano y a las **cargadas por Excel**
en la columna *POR PAGAR / POR DESEMBOLSAR*. Las cargadas como *YA ENTREGADO /
YA DESEMBOLSADO* ya se dan por pagadas: se descuentan sin pedir el egreso y no
bloquean nada. Los préstamos quirografario e hipotecario no entran aquí: los
desembolsa el IESS o el banco y se descuentan directo.

### Empleados con valor a pagar en contra

Un empleado sale **en contra** cuando sus descuentos (préstamos, descuentos,
IESS, lo ya pagado en la quincena, etc.) superan lo que gana en el rol: su neto
queda negativo y no hay nada que pagarle.

- Al **generar** el rol aparece un aviso, y al **abrirlo** un aviso rojo
  *«N empleado(s) con valor a pagar en contra — revisar»*, con el nombre de cada
  uno, el valor en contra y los descuentos y cuotas de préstamo de Novedades que
  lleva ese mes.
- En la lista del rol su neto se ve en rojo y el estado de pago dice
  **En contra** (no *Pago pendiente*).

**Descuento automático en el mes siguiente.** El sistema registra solo, en
**Novedades**, un **Descuento** por el valor en contra en el **mes siguiente**
(la observación dice *«Saldo en contra del rol de Julio 2026…»*). El rol mensual
de ese mes lo descuenta como cualquier descuento. Ese descuento se mantiene al día
con el rol que lo originó:

- Si se corrige el rol (otra novedad, un ajuste de valores, un cambio en la ficha)
  y el empleado **sigue** en contra, el descuento se **actualiza** al nuevo valor.
- Si **deja** de salir en contra, el descuento se **elimina**.
- Si el rol se **anula** o **elimina**, sus descuentos automáticos también se eliminan.
- En Novedades **no** se puede eliminar ni cambiar su valor o empleado: se corrige
  el rol del mes en que salió en contra. Sí se puede **pasar a otro mes** (y
  editar la observación); los ajustes posteriores respetan el mes elegido.
- Si el rol del mes donde se descuenta ya está **pagado o contabilizado** para
  ese empleado, el descuento ya no se toca. El aviso del rol lo indica en rojo.

Antes de dar el rol por bueno conviene revisarlo: si prefiere que el empleado no
salga en contra, pase un préstamo o descuento al mes siguiente en **Novedades**
(cambiando su período). El rol se recalcula solo.

**En el asiento**, el valor en contra va al **Debe** del concepto *Saldo en contra
de empleados por cobrar* (cuenta por cobrar al empleado), y en el mes siguiente,
al descontarse, al **Haber** de ese mismo concepto: la cuenta queda en cero. Si
ese concepto no tiene cuenta en Configuración Contable → Nómina, se usa la de
*Préstamos Empresa por Cobrar* y, si tampoco tiene, la de *Descuentos*. Si el
empleado se va de la empresa sin un rol siguiente, el saldo queda en esa cuenta
por cobrar hasta que se cobre (Ingresos) o se dé de baja con un asiento.

## De dónde salen las cifras

- El **sueldo** viene de la ficha del empleado.
- Los **ingresos y descuentos variables** vienen de las **novedades** del periodo:
  horas extra, faltas, anticipos, préstamos.
- Las **vacaciones** gozadas en el periodo se reflejan también.

Por eso, antes de generar un rol conviene revisar que todas las novedades del
periodo estén registradas: lo que no esté cargado, no se paga ni se descuenta.

## Qué suma a la base del IESS

El aporte personal y el patronal se calculan solo en el rol **mensual** y solo
si el empleado aporta al IESS (pestaña *Laboral* de su ficha). Suman a la base:

- el **sueldo** del mes, menos los **días no laborados** (ver más abajo);
- las **horas** nocturnas, suplementarias y extraordinarias, y los **Otros
  Ingresos** (bonos, comisiones), cuando la novedad está marcada **Aporta IESS:
  Sí**;
- los **rubros fijos** de ingreso marcados con IESS en la ficha del empleado;
- las **vacaciones** que se pagan en el rol.

Lo que no suma aparece en el rol con *(sin IESS)*, por ejemplo *"Otros Ingresos
(sin IESS)"*. Esa misma base es la de las provisiones (décimo tercero,
vacaciones, fondos de reserva) y la del Impuesto a la Renta. Los roles en estado
*generado* se recalculan solos al cambiar la marca de una novedad.

## Días no laborados

En el rol **mensual**, los días no laborados (novedad *Días no laborados*)
restan del **sueldo ganado**: aparecen en la columna de ingresos con valor
negativo, junto al sueldo. Por ejemplo, con sueldo de 500 y 3 días no laborados:

| Concepto | Valor |
|----------|-------|
| Sueldo | 500,00 |
| Días no laborados (3d) | −50,00 |
| Sueldo de los días laborados | 450,00 |

Sobre esos 450 se calculan el **aporte al IESS** (42,53 en lugar de 47,25), el
**Impuesto a la Renta**, los **fondos de reserva** y el **décimo tercero** que se
pagan en el rol, las **provisiones** y la base del módulo *Décimo Tercero*. El
**décimo cuarto** no cambia: se sigue calculando por los días de contrato del
mes, igual que en el módulo *Décimo Cuarto*.

Los días no laborados se aplican **siempre en el rol mensual**, aunque al
registrarlos se elija quincena o semana.

## Ficha del empleado dentro del rol

Al abrir el detalle de un empleado en una corrida ya generada, el encabezado del
modal tiene un botón rojo para el **PDF** del rol individual y, junto a él, uno
verde para el **Excel**: una tabla Concepto/Ingreso/Egreso con los mismos
rubros del PDF, más el neto a recibir.

Las pestañas **Provisiones** y **Asiento contable** solo aparecen en el rol
**mensual**. En una quincena o una semana no se muestran: esos roles no
provisionan ni se contabilizan por sí solos (se netean en el rol mensual, y su
pago se registra al hacer el egreso).

### Enviar el rol por correo

El botón del sobre (**Enviar por correo**) abre un cuadro con el correo del
empleado ya escrito (el de su ficha), igual que en *Facturas de Venta*. Antes de
enviar se puede **corregir, borrar o agregar destinatarios**, separados por coma
o espacio (por ejemplo, el correo personal y el de la empresa). Si la ficha no
tiene correo, el cuadro aparece vacío y basta con escribirlo. Lo que se escribe
ahí solo vale para ese envío: no cambia el correo guardado en la ficha.

En el desglose de ingresos y egresos, cuando el rubro proviene de una novedad
(hora extra, anticipo, cuota de préstamo, falta, etc.) se muestra debajo del
concepto la **observación** que se escribió al registrar esa novedad, en letra
pequeña. Así se ve el motivo sin salir del rol. Si la novedad se guardó sin
observación, no aparece nada adicional. Lo mismo se imprime en el **PDF** del
rol individual del empleado.

En los **Excel** (el del rol completo y el de la ficha individual) la observación
se agrega dentro de la misma celda del concepto, separada por un guion:
`Horas extra 50% (6h) — cobertura del feriado`. Aplica tanto a la hoja principal
como a las hojas *Novedades* y *Otros Detalles*.

### Empleados sin valor a recibir y recibos para firmar

Cuando el neto de un empleado es **0**, su estado es **Sin valor a pagar**: no se
le genera egreso (*Generar egresos* lo omite) y no cuenta como pendiente, así que
el rol pasa a *Pagado* cuando los demás quedan pagados. No congela su línea: si
después el rol cambia (una novedad nueva), pasa solo a *Pago pendiente* o a *En
contra*.

Para que el empleado **firme un recibo**, también cuando no recibe dinero, hay un
**Recibo** de una página, con el monto en letras y las firmas *Recibí conforme*
(nombre y cédula del empleado) y *Empleador*. Su texto depende del neto:

| Neto | Lo que dice el recibo |
|------|----------------------|
| Mayor a 0 | *«Yo, … recibí de [empresa] la cantidad de $ X (SON: …) por concepto de mi rol …»* |
| 0 | Declara haber recibido su rol con valor a recibir de $ 0.00, porque los descuentos compensaron sus ingresos. |
| En contra | Declara haber recibido su rol y **reconoce el saldo a favor de la empresa** (en números y letras) y el rol en que se le descontará. |

Debajo van el total de ingresos, el de descuentos, el neto y una línea para la
fecha. Se imprime así:

- **Uno por uno**: botón con la **pluma** (*Recibo para firmar*) en la ficha del
  empleado, junto a PDF, Excel y Correo.
- **Todos a la vez**: botón **Recibos** en el pie de la ventana del rol: un solo
  PDF con una página por empleado.

El **PDF** del rol del empleado (con el detalle de ingresos y egresos) también
trae las firmas, y con neto 0 o en contra agrega una nota: *«Sin valor a recibir
en este rol»* o *«Saldo en contra del empleado: $ X, que se descontará en el rol
de …»*. El correo del rol lleva ese mismo PDF.

### Pago y Contabilidad: la situación de cada rol

El listado muestra dos columnas independientes, y los mismos dos distintivos
salen en el título al abrir el rol. Un rol puede estar pagado sin asiento, o
contabilizado sin haberse pagado.

| Columna | Valor | Qué significa |
|---------|-------|---------------|
| Pago | Pago pendiente | Ningún empleado tiene un egreso vigente de este rol |
| Pago | Pago parcial | Falta pagar a algún empleado, o a alguno se le pagó solo una parte |
| Pago | Pagado | Todos los empleados con valor a recibir están pagados por completo |
| Pago | Sin valor a pagar | Ningún empleado tiene valor a recibir |
| Pago | Borrador / Anulado | El rol aún no se genera, o está anulado |
| Contabilidad | Contabilizado | Tiene un asiento de nómina vigente (o el migrado de ese mes) |
| Contabilidad | Sin asiento | Es un rol mensual que todavía no tiene asiento |
| Contabilidad | No aplica | Quincena o semana (se contabilizan dentro del mensual), borrador o anulado |

El **Pago** sale de los egresos reales, se hayan hecho con *Generar egresos* o
desde el módulo *Egresos*. Al pasar el mouse se ve cuántos empleados están
pagados. Abrir o recalcular el rol no cambia estas columnas por sí solo.

### Pestaña Pago: con qué egreso se pagó el rol

En la lista de empleados del rol, la última columna **Pago** muestra el estado de
pago de cada uno: **Pagado**, **Pago parcial**, **Pago pendiente**, **Sin valor a
pagar** (neto 0) o **En contra** (neto negativo). Al pasar el
mouse se ve cuánto se pagó y cuánto falta. Al hacer **clic sobre ese estado** se
abre la ficha del empleado directo en la pestaña **Pago** (también se puede
abrir la ficha con clic en el nombre y luego ir a esa pestaña).

La pestaña Pago muestra:

- Un resumen con el **neto del rol**, lo **pagado** y el **saldo**.
- Una tarjeta por cada **egreso** que pagó este rol, con su número, fecha, el
  monto aplicado a este rol (si un egreso pagó varios documentos, aquí solo se
  ve la parte que corresponde a este empleado), a quién se pagó, quién lo
  registró y sus observaciones.
- Dentro de cada egreso, la tabla de **formas de pago**: nombre de la forma de
  pago, banco, tipo de operación (transferencia, depósito o cheque), número de
  cheque, referencia o número de operación y fecha de cobro del cheque.
- El botón **PDF** de cada egreso, que genera el comprobante de egreso igual que
  desde el módulo *Egresos*. Solo aparece si el usuario tiene permiso de ver ese
  módulo.

Un egreso **anulado** se sigue mostrando, marcado como tal, para que se entienda
por qué el rol volvió a quedar pendiente; su monto no cuenta como pagado.

Un rol **migrado del sistema anterior** se trata igual que uno nativo: solo
cuenta como pagado lo que tenga un egreso enlazado. Si la migración cruzó los
egresos viejos con esa línea, se muestran igual que los nativos; si no quedó
ninguno enlazado, el empleado figura **pendiente de pago**. En ese caso, vuelva
a migrar *Egresos* para que se crucen, o registre el pago en *Egresos → Nómina*,
donde ese rol sí aparece como pendiente.

## Asiento contable del rol mensual

Solo el rol **mensual** se contabiliza; las quincenas y semanas se netean dentro
de él. Cada rubro va a la cuenta de su concepto en **Configuración Contable →
Nómina**, o a la cuenta propia del empleado si tiene una en las *Reglas por
Empleado*.

Las cuotas de préstamo descontadas en el rol mensual salen en su propia línea
cuando su concepto tiene cuenta:

| Novedad | Concepto en Configuración Contable | Naturaleza |
|---------|------------------------------------|------------|
| Préstamo Quirografario | Préstamos Quirografarios por Pagar | Pasivo |
| Préstamo hipotecario | Préstamos Hipotecarios por Pagar | Pasivo |
| Préstamo Empresa | Préstamos Empresa por Cobrar | Activo |

Esas tres cuentas son **opcionales**: si el concepto queda sin cuenta, la cuota se
contabiliza en **Descuentos**, como antes. Siguen yendo a Descuentos, aunque el
concepto tenga cuenta, las cuotas cargadas como rubro fijo de descuento en la
ficha del empleado y las descontadas en una quincena o semana (llegan al mensual
dentro de *Descuentos aplicados en quincenas/semanas del mes*).

Cambiar la configuración no modifica los asientos ya generados: las cuentas
nuevas se usan en los roles que se contabilicen desde ese momento.

### Fondos de reserva, décimos, vacaciones y desahucio según cómo se pagan

El **gasto** de un beneficio va siempre a su cuenta de gasto, se pague como se
pague; lo que cambia según la forma de pago (pestaña **Laboral** del empleado)
es la **contrapartida**:

| Forma de pago en la ficha | Debe | Haber |
|---------------------------|------|-------|
| Fondos de Reserva *En Rol Mensual* | Fondos de Reserva pagados en rol | Sueldos por Pagar (va en el líquido) |
| Fondos de Reserva *Planilla IESS* | Gasto Fondos de Reserva | Fondos de Reserva por Pagar IESS |
| Fondos de Reserva *a partir del año* | Antes del año: Gasto Fondos de Reserva · Después: Fondos de Reserva pagados en rol | Antes: Fondos de Reserva por Pagar · Después: Sueldos por Pagar |
| Décimo *Mensualiza* | Décimo Tercero / Cuarto mensualizado | Sueldos por Pagar (va en el líquido) |
| Décimo *Acumula* | Gasto Décimo Tercero / Cuarto | Décimo Tercero / Cuarto por Pagar |
| Vacaciones *Provisiona* | Gasto Vacaciones | Vacaciones por Pagar |
| Vacaciones *Mensualiza (en rol)* | Vacaciones mensualizadas | Sueldos por Pagar (va en el líquido) |
| Desahucio *Provisiona* | Gasto Desahucio | Desahucio por Pagar |
| Vacaciones o Desahucio *No se provisiona* | — (no hay línea) | — |

Los conceptos **Fondos de Reserva pagados en rol**, **Décimo Tercero
mensualizado**, **Décimo Cuarto mensualizado**, **Vacaciones mensualizadas** y
**Fondos de Reserva por Pagar IESS** son **opcionales**. Si no tienen cuenta, el valor va a la cuenta del
concepto de siempre:

- *pagados en rol* y *mensualizados* → **Gasto** del beneficio y, si tampoco
  tiene cuenta, **Ingresos No Gravados** (donde iban antes).
- *Fondos de Reserva por Pagar IESS* → **Fondos de Reserva por Pagar**.

Así el gasto de fondos de reserva y de décimos de la empresa se ve completo en
su cuenta, sin quedar escondido en *Ingresos No Gravados*, y cada pasivo se
cancela con su propio pago (al IESS, en el rol o en el módulo del décimo).

**Cada rol guarda cómo se pagaba cada beneficio al generarse.** Cambiar después
la pestaña Laboral del empleado no altera las provisiones ni el asiento de los
roles ya generados; rige para los roles que se generen desde ese momento.

### Cuentas propias del empleado

Un empleado puede tener sus propias cuentas desde la pestaña **Contable** de su
ficha (o en *Configuración Contable → Nómina → Reglas por Empleado*, que es lo
mismo). Para cada línea, el asiento toma:

1. la **cuenta propia** del empleado (también la de un concepto de respaldo: si
   el empleado tiene su propio *Gasto Fondos de Reserva*, ahí van sus fondos de
   reserva pagados en rol);
2. si no tiene, la cuenta **General** del concepto o, si no la hay, la de su
   respaldo.

### Un solo asiento o uno por cada empleado

- **Empleado con cuentas personalizadas**: siempre tiene **su propio asiento**,
  con sus cuentas (y la General en los conceptos que no personalizó).
- **Empleados que usan la Configuración General**: se elige en *Configuración
  Contable → Nómina → 1. Configuración General*:
  - **Un solo asiento para todos** (por defecto): todos juntos en un asiento,
    sumado por cuenta.
  - **Un asiento por cada empleado**: uno por cada uno, con su nombre en el
    concepto, con las cuentas generales.

Rige para los roles que se contabilicen desde ese momento. Si se vuelve a
contabilizar un rol que ya tenía asientos, se reacomodan: se actualizan los que
existían y se anulan los que sobran, sin duplicar la nómina.

### El asiento tiene que cuadrar con el rol

Antes de guardar, el sistema comprueba que el asiento refleje el rol, no solo que
el Debe sea igual al Haber. Para cada empleado:

- El **Debe** debe ser igual a sus ingresos más el aporte patronal y las provisiones del mes.
- **Sueldos por Pagar** debe ser igual a su líquido a recibir.
- La suma de los líquidos de todos los empleados debe ser igual al total neto del rol.

Si algo no coincide, el rol **no se contabiliza** y el mensaje dice qué empleado y
qué valor no cuadra. Al terminar, el sistema también verifica que el rol quede con
un solo juego de asientos; si quedaría con otro asiento vivo además de los
generados, no guarda nada y lo indica.

### Roles migrados del sistema anterior

Los roles traídos por la migración ya tienen su contabilidad: el asiento de
nómina del sistema anterior, que se migra aparte. Por eso no se les genera un
asiento propio. Tampoco se genera el primer asiento de un rol cuyo mes ya tiene
un asiento de nómina migrado: la nómina de ese mes ya está contabilizada.

Un rol o quincena migrado **conserva los valores del sistema anterior** y no se
vuelve a calcular: al abrirlo se ve tal como vino, con todos sus empleados,
incluidos los que hoy están inactivos. El botón **Generar** responde *"Este rol
se migró del sistema anterior: conserva los valores de ese sistema…"*.

### Al anular o eliminar un rol

Anular o eliminar un rol **anula todos sus asientos** en la misma operación (un
rol mensual puede tener uno por empleado). Si alguno no se puede anular (por
ejemplo, porque su fecha cae en un período contable cerrado), el rol **no cambia**
y el sistema muestra el motivo.

Volver a generar un rol ya contabilizado no quita su asiento: el rol sigue
*Contabilizado*, el asiento sigue vigente y se actualiza solo. Por eso eliminarlo también anula ese
asiento: antes quedaba vivo, y si el rol se volvía a crear la nómina del mes se
contabilizaba dos o más veces.

## Buscar y filtrar el listado

Arriba de la tabla hay un solo grupo: el botón del **embudo**, el cuadro de
búsqueda y el botón de columnas.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en las columnas de la corrida: período
(por ejemplo *Julio 2026* o *Quincena 2 · 16 al 31 de Julio 2026*), número de
empleados y neto.
Además busca en la descripción, la fecha de pago, el usuario que creó la
corrida y en el **nombre e identificación de los empleados incluidos** en el
rol. Las columnas **Tipo**, **Pago** y **Contabilidad** no entran en la búsqueda libre: para
filtrar por ellas use la ventana de filtros. Puede escribir varias palabras en
cualquier orden y no importan mayúsculas ni tildes. Para limpiar, borre el
texto o pulse Escape en el cuadro. Mientras busca, aparece un **círculo
girando** al final del cuadro y la tabla se ve atenuada.

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios,
en dos pestañas. Llene los que necesite y pulse **Aplicar**; nada se aplica
hasta ese momento. La ventana solo se cierra con la X, Cancelar, Aplicar o
Limpiar filtros.

**Pestaña Rol** (datos de la corrida):

| Bloque | Filtros |
|--------|---------|
| Corrida | Fecha de pago (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), mes y año del período, tipo de rol (mensual, quincena o semanal), pago (pendiente, parcial, pagado, sin valor a pagar, borrador, anulado), contabilidad (contabilizado, sin asiento, no aplica), corrida (tipo y período, por ejemplo *Rol Mensual Julio 2026*), descripción y usuario que registró |
| Valores | Neto, número de empleados, total de ingresos, total de egresos y aporte patronal (cada uno con mínimo y máximo) |
| Empleado | Empleado incluido e identificación: muestra las corridas donde aparece ese empleado |

Los selectores *Año del período* y *Usuario que registró* listan solo lo que la
empresa ya usó.

**Pestaña Búsqueda por detalle** (lo que hay dentro de cada corrida). Es un único cuadro,
**Buscar libremente dentro de los roles de pago**: escriba un empleado, una
identificación, un cargo, un rubro (*Sueldo*, *Horas suplementarias*, *IESS*,
*Transporte*…), un valor o la observación de la novedad que originó un rubro, y
aparece la lista de **cada línea de empleado o rubro que coincide** con la
corrida a la que pertenece (tipo y período, fecha de pago, pago y contabilidad). Un clic en
la fila deja el listado mostrando solo esa corrida; el ícono de la derecha la
abre directamente.

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**. La **×** quita solo ese filtro, y con el cuadro vacío la tecla
**Retroceso** quita el último.

> Quien no tenga **acceso total** solo ve las corridas que creó él mismo, también
> en la pestaña Detalles.

## Ordenar el listado

Al entrar, el listado muestra **primero el período más reciente**: el rol de
agosto de 2026 va arriba del de julio, y dentro de un mismo mes la quincena 2 va
arriba de la quincena 1.

**Todas las columnas ordenan.** Un clic en el título de cualquiera —*Tipo*,
*Período*, *Empleados*, *Neto*, *Pago* o *Contabilidad*— ordena por ella; otro clic invierte la
dirección. La flecha del encabezado indica el orden vigente.

**Varias columnas a la vez.** Con **Shift + clic** en un segundo encabezado se
encadena otro criterio, hasta **tres**: por ejemplo *Tipo* y, dentro de cada
tipo, el *Período* más reciente. Un número pequeño junto a la flecha indica la
prioridad de cada columna. El tercer Shift + clic sobre una columna la saca del
orden.

El orden elegido **se guarda para cada usuario** y se conserva al volver al
módulo. Para regresar al orden de fábrica, ordene por *Período* de mayor a menor.

## Errores frecuentes

- **"No se puede regenerar el rol: ya está contabilizado y su asiento … es de un período contable cerrado"**: el rol ya tiene asiento en un mes cerrado. Para recalcularlo, reabra ese período en Periodos Contables. Un rol sin asiento sí se puede regenerar.
- **"No se pudo anular el asiento contable del rol de pagos: …"**: al anular o
  eliminar el rol, uno de sus asientos no se pudo anular y no se cambió nada; el
  texto que sigue dice por qué (lo más común, un período contable cerrado).
- **El gasto de nómina de un mes sale duplicado en el Balance**: hasta la versión
  1.13, eliminar un rol que se había regenerado dejaba su asiento vivo. Anule en
  *Contabilidad → Asientos Contables* los asientos de nómina (*NO-…*) de los roles
  eliminados; el del rol vigente se queda.
- **"No se contabilizó: el empleado … tiene valor a pagar en contra …"**: falta aplicar el SQL del descuento automático (`database/2026-11-27_roles_saldo_en_contra.sql`). Mientras tanto, pase un préstamo o descuento al mes siguiente en Novedades y vuelva a contabilizar.
- **"No se puede eliminar. Este descuento lo registró el sistema…"** (Novedades): es el descuento automático por saldo en contra. Corrija el rol del mes en que el empleado salió en contra; el descuento se actualiza o elimina solo.
- **"El asiento no cuadra con el rol de pagos, no se contabilizó: …"**: lo más común es un grupo de rubros que suma en negativo, o un rol cuyos totales no coinciden con sus rubros. Revise al empleado que nombra el mensaje y vuelva a generar el rol.
- **"Este rol se migró del sistema anterior …"** / **"La nómina de … ya está contabilizada con asiento(s) migrado(s) …"**: ese mes ya tiene su asiento de nómina del sistema anterior; no hace falta contabilizarlo otra vez.
- **"El rol quedaría con asientos duplicados …"**: el rol ya tiene otro asiento de nómina vivo. Anule el sobrante en *Contabilidad → Asientos Contables* y vuelva a contabilizar.
- **Un mes migrado tiene la nómina dos veces (un asiento general y uno por empleado)**: hasta la versión 1.16 el sistema generaba asiento también a los roles migrados. El soporte técnico lo corrige con un script que conserva el asiento migrado y anula los generados.
- **A un rol migrado le faltan empleados o cambió de valores** (por lo general,
  los empleados que hoy están inactivos): hasta la versión 1.19, abrir un rol lo
  recalculaba solo con los empleados activos, también si era migrado. Se
  corrige volviendo a ejecutar **Roles de pago** y **Quincenas** en la
  migración desde MySQL: restaura cada rol migrado desde el sistema anterior sin
  tocar los pagos ya enlazados.
- **"No se puede pagar el Rol Mensual … tiene pendiente de pago Quincena 1 …"**:
  pague primero esa quincena o semana en otro egreso (el rol mensual la
  descontará) o anúlela. Ver *Quincenas o semanas sin pagar bloquean el pago del
  rol mensual*.
- **"No se puede pagar la Quincena … su Rol Mensual … ya fue pagado"**: el mes
  ya se pagó completo sin descontar esa quincena; pagarla sería un doble pago.
  Si de verdad corresponde, anule el egreso del rol mensual, pague la quincena y
  vuelva a pagar el mensual (ya con el descuento).
- **"No se puede pagar el Rol Mensual … tiene Anticipo (… sin pagar)"** o
  **"… préstamo sin desembolsar"**: pague primero el anticipo o el desembolso en
  Egresos → Nómina, o cambie la novedad a otro período.
- **"No se puede pagar el Anticipo … ya se pagó sin descontarlo"** / **"No se
  puede desembolsar el Préstamo Empresa … cuotas caen en roles ya pagados"**:
  anule el egreso de ese rol, pague el anticipo o el desembolso y vuelva a pagar
  el rol (ya con el descuento).
- **"Solo se puede generar una quincena por mes"** / **"Ya existe una corrida
  para ese tipo y período"**: ese mes ya tiene su quincena; ábrala desde el listado.
- **"La semana debe estar entre 1 y 5"**:
  revise el periodo elegido.
- **Falta una hora extra en el rol**: la novedad está imputada a otro mes o año.
- **El líquido no coincide con lo esperado**: compare con las novedades del
  periodo; casi siempre es una novedad no registrada o imputada al periodo
  equivocado.
- **La cuota de un préstamo sigue saliendo en Descuentos**: su concepto no tiene
  cuenta en Configuración Contable → Nómina, o la cuota se descontó en una
  quincena o semana en lugar del rol mensual.
- **Los fondos de reserva pagados en el rol salen en Ingresos No Gravados**: ni
  *Fondos de Reserva pagados en rol* ni *Gasto Fondos de Reserva* tienen cuenta.
  Asigne una a cualquiera de los dos (igual con los décimos mensualizados).
- **Cambié la forma de pago del empleado y el rol de este mes no cambió**: el rol
  guarda la forma de pago con la que se generó. Vuelva a generarlo (botón
  **Generar**) si todavía no está pagado.
- **Un empleado salió en un asiento aparte**: tiene cuentas personalizadas
  (pestaña **Contable** de su ficha). Si debe ir con los demás, vuelva esa
  pestaña a **General** y contabilice de nuevo el rol.

## Historial de cambios

- **1.31** — La columna **Estado** se separa en **Pago** (pendiente, parcial o pagado, según los egresos reales) y **Contabilidad** (con o sin asiento vigente), en el listado, los filtros, la búsqueda por detalle y el título del rol. Antes un solo estado mostraba la última acción, y abrir un rol pagado o contabilizado lo volvía a *Generado*.
- **1.30** — En el detalle de un empleado de una quincena o semana ya no aparecen las pestañas **Provisiones** y **Asiento contable**, que no aplican a esos roles (antes se veían con el aviso de que solo aplican al rol mensual).
- **1.29** — Vacaciones y desahucio se provisionan **según la ficha del empleado** (antes siempre, a todos): *Provisiona*, *No se provisiona* y, solo vacaciones, *Mensualiza (en rol)*, que paga cada mes 1/24 de la base gravada como **Vacaciones mensualizadas** (no aporta al IESS) y va al nuevo concepto opcional del mismo nombre (sin cuenta, a *Gasto Vacaciones*). Cada rol guarda también estas dos opciones al generarse.
- **1.28** — La opción del asiento del rol pasa de Configuración de Empresa a *Configuración Contable → Nómina → Configuración General* y solo decide cómo salen los empleados que usan las cuentas generales: **un solo asiento para todos** (por defecto) o **uno por cada empleado**. El empleado con cuentas personalizadas siempre tiene su propio asiento. Antes, en *Automático*, bastaba un empleado con cuentas propias para que todo el rol saliera en un asiento por empleado.

- **1.27** — Fondos de reserva y décimos se contabilizan **según cómo se pagan**: lo pagado en el rol va a los conceptos nuevos *Fondos de Reserva pagados en rol* y *Décimo Tercero/Cuarto mensualizado* (sin cuenta, al Gasto del beneficio; antes iba a *Ingresos No Gravados*) y la provisión de fondos de reserva por *Planilla IESS* va a *Fondos de Reserva por Pagar IESS*. Cada rol guarda la forma de pago de cada beneficio: cambiar después la ficha del empleado ya no altera los roles generados. La empresa elige si el asiento es **automático**, **uno general** o **uno por empleado**. Las cuentas propias del empleado se configuran en la nueva pestaña **Contable** de su ficha.

- **1.26** — Estado **Sin valor a pagar** para el empleado con neto 0 (antes salía *Pago pendiente* para siempre). Nuevo **Recibo** para firmar («Recibí de … la cantidad de …», con monto en letras y texto propio para neto 0 o en contra): uno por uno con el botón de la pluma en la ficha del empleado, o todos a la vez con el botón **Recibos** del rol. El PDF del empleado aclara *«Sin valor a recibir en este rol»* o el saldo en contra y el mes en que se descuenta.

- **1.25** — Cuando un empleado sale en contra, el sistema registra solo un **Descuento** por ese valor en el mes siguiente (Novedades) y lo mantiene al día: se actualiza si el rol cambia y se elimina si el empleado deja de salir en contra o el rol se anula. El rol con empleados en contra ya se contabiliza: el saldo va a una cuenta por cobrar al empleado (concepto nuevo *Saldo en contra de empleados por cobrar*) que se cancela al descontarse el mes siguiente.

- **1.24** — Aviso de **empleados con valor a pagar en contra** (neto negativo) al generar y al abrir el rol, con el valor y los préstamos/descuentos que se pueden pasar al mes siguiente. Esos empleados se ven con el neto en rojo y el estado **En contra**, y al contabilizar el mensaje los nombra en lugar del error genérico de cuadre.

- **1.23** — El rol de QUINCENA omite a los empleados que ya tienen su quincena del mes registrada en Novedades (tipo *Quincena*) y lo avisa. Esa quincena se descuenta en el rol mensual como un anticipo y, en el asiento, va a la cuenta de Anticipos.

- **1.22** — El aviso *empleados activos sin período* ya no lista a quien salió de la empresa antes del mes del rol (todos sus períodos cerrados con fecha de salida anterior), aunque su ficha siga en estado activo.

- **1.21** — El rol mensual de un empleado ya no se puede pagar mientras tenga una quincena o semana del mes sin pagar (no estaba descontada), y una quincena o semana ya no se puede pagar si el rol mensual de ese empleado ya tiene pagos. Al ver el rol mensual, un aviso lista las quincenas/semanas pendientes. Igual con anticipos y préstamos empresa (a mano o cargados por Excel como *por pagar*): el rol no se paga con un anticipo sin pagar o un préstamo sin desembolsar de su período, el anticipo no se paga si su rol ya se pagó, y el préstamo no se desembolsa si alguna cuota cae en un rol ya pagado. Evita pagar dos veces o perder una cuota. Además, **Nuevo** genera una sola quincena por mes (ya no se elige quincena 1 o 2).

- **1.20** — Los roles y quincenas migrados del sistema anterior ya no se recalculan al abrirlos ni con **Generar**: antes se perdían las líneas de los empleados inactivos y cambiaban los valores de los demás. Volver a migrarlos los restaura.

- **1.19** — El botón **Enviar por correo** de la ficha del empleado muestra el destinatario antes de enviar y deja editarlo o agregar más correos, como en Facturas de Venta. Ya no se desactiva cuando la ficha no tiene correo.

- **1.18** — Al ver un rol, los avisos (empleados activos sin período y anticipos/préstamos pendientes de desembolso) se muestran como **acordeones cerrados** con el número de casos en el título; al abrirlos, la lista tiene su propio scroll. Antes, con muchos avisos, tapaban la ventana y no se podía ni cerrarla.

- **1.17** — El asiento del rol mensual se comprueba contra el rol antes de guardarse (Debe = ingresos + aporte patronal + provisiones, Sueldos por Pagar = líquido, total neto de la cabecera) y no queda más de un juego de asientos por rol. Los roles migrados ya no reciben asiento propio (duplicaba el asiento de nómina migrado), ni el primer asiento de un mes que ya tiene asiento de nómina migrado.

- **1.16** — Un rol ya contabilizado no se puede regenerar si su asiento está en un período contable cerrado. Antes se recalculaba igual y la nómina quedaba distinta de su asiento. Marcarlo como pagado sigue permitido.
- **1.15** — Nueva columna **Pago** en la lista de empleados del rol (ventana
  más ancha) y pestaña **Pago** en la ficha del empleado: clic en el estado
  *Pagado / Parcial / Pendiente* abre la ficha en esa pestaña, donde se ven los
  egresos que pagaron el rol, sus formas de pago (banco, transferencia, cheque,
  referencia) y el botón PDF del comprobante de egreso. Además, los roles y
  quincenas **migrados** ya no se dan por pagados sin más (cambia lo de 1.13):
  cuentan solo los egresos enlazados, y sin ninguno el empleado sale
  *Pendiente* y vuelve a aparecer en *Generar egresos* y en *Egresos → Nómina*.
  El listado ya no tiene la columna con la papelera: eliminar una corrida se hace
  desde el botón **Eliminar** del modal del rol. La columna **Tipo** muestra
  cada tipo de rol con su color e ícono (mensual celeste, quincena gris oscuro, semanal
  ámbar), igual que el título de la ventana del rol. La columna **Período** ya
  no muestra *Mayo 2026 #1*: dice *Quincena 1 · 1 al 15 de Mayo 2026* o
  *Semana 3 · 15 al 21 de Mayo 2026* (días por convención), en el listado, la
  ventana del rol, el PDF, el Excel y la búsqueda.
- **1.14** — Corrección: eliminar un rol anula todos sus asientos en la misma
  operación, y anularlo también lo hace dentro de la misma operación. Antes, un rol
  contabilizado que se volvía a generar quedaba en *Generado*, se podía eliminar y
  su asiento seguía contabilizado: al recrear el rol, la nómina del mes se
  contabilizaba dos o más veces. Al anular, un asiento que fallaba por un motivo
  distinto del período cerrado también quedaba vivo.
- **1.13** — Los roles y quincenas migrados del sistema anterior muestran a cada
  empleado como **pagado**, aunque el egreso de ese pago no haya quedado enlazado
  en la migración. El aviso de préstamos empresa por desembolsar ya no cuenta las
  cuotas migradas.
- **1.12** — En el PDF del rol personal de cada empleado, las firmas
  **Recibí conforme** y **Empleador** quedan algo más abajo, con espacio
  suficiente para firmar a mano, y el logo de la empresa se imprime más grande (también en la planilla
  general con todos los empleados).
- **1.11** — En la ventana de filtros, la pestaña *Detalles* se llama ahora
  **Búsqueda por detalle**, y la ventana ya no tiene barra de desplazamiento
  vertical propia: se muestra completa.
- **1.10** — El botón **PDF** del documento pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **1.9** — **El listado abre por el período más reciente** y **todas las
  columnas ordenan** (*Tipo*, *Período*, *Empleados*, *Neto* y *Estado*; antes
  solo tres). Con **Shift + clic** se ordena por hasta tres columnas a la vez.

- **1.8** — **Un rol al que le queda $0.01 sigue pendiente.** Antes ese
  centavo lo marcaba como pagado: el rol no aparecía en el pago por lote y su
  estado salía *Pagado*. Ahora cuenta como **Parcial** y se puede terminar de
  pagar, igual que en *Egresos*.


- **1.7** — El rol mensual vuelve a sumar los ingresos pagados en las quincenas y semanas del mes (antes el neteo los descontaba a fin de mes) y los que aportan al IESS entran a la base del mes. En quincena y semana solo hay ingresos y descuentos: los días no laborados y el aviso de salida van siempre al rol mensual.
- **1.6** — En el rol mensual los días no laborados restan del sueldo ganado (ingreso negativo): bajan el aporte al IESS, el Impuesto a la Renta, las provisiones y la base del décimo tercero, y los fondos de reserva y el décimo tercero pagados en el rol se calculan sobre los días laborados. El décimo cuarto sigue por días de contrato.
- **1.5** — Las horas y los Otros Ingresos suman a la base del IESS según la marca *Aporta IESS* de la novedad (antes las horas siempre sumaban y Otros Ingresos nunca). Lo que va sin IESS se señala en el concepto del rubro.
- **1.4** — Nuevo buscador del listado: búsqueda libre en todas las columnas (sin Tipo ni Estado) y en los empleados incluidos, botón embudo con la ventana de filtros (se suman asiento, corrida, descripción, usuario, totales, número de empleados y empleado incluido) y pestaña Detalles para buscar dentro de las líneas de empleado y los rubros. Los filtros activos se ven como chips dentro del cuadro.
- **1.3** — El asiento del rol mensual lleva las cuotas de préstamo quirografario, hipotecario y empresa a su propia cuenta cuando está configurada en Configuración Contable → Nómina.
- **1.2** — El desglose de ingresos/egresos del empleado (modal, PDF individual y Excel) muestra la observación de la novedad que originó cada rubro.
- **1.1** — Botón para exportar a Excel la ficha individual del empleado, junto al de PDF.
- **1.0** — Versión inicial.
