---
titulo: Egresos
resumen: Registro del dinero que sale: pagos a proveedores y empleados, con su asiento contable.
categoria: Tesorería
ruta_modulo: modulos/egresos
tipo: modulo
visibilidad: todos
etiquetas: egresos, columna cheque, numero de cheque en el listado, ver cheque del egreso, banco del cheque, cheque cobrado, filtrar por banco, proyecto, filtrar por proyecto, columna proyecto, egresos de un proyecto, egreso de un proyecto, obra, asignar proyecto, gasto por proyecto, proyecto en el pdf, saldo inicial por pagar, saldos iniciales cxp, cuenta por pagar de apertura, no aparece el saldo inicial, pagar saldo inicial, egreso, pago, buscar egreso, buscador, filtros, filtrar egresos, buscar cheque, buscar por compra pagada, buscar por beneficiario, filtro de fechas, chips, editar egreso, modificar egreso, corregir egreso, cambiar monto pagado, quitar factura del egreso, cambiar beneficiario, periodo cerrado, solo lectura, no deja editar, no puedo modificar, ordenar por dos columnas, ordenar por beneficiario y fecha, pagar, dinero que sale, proveedor, empleado, cheque, transferencia, comprobante de egreso, excel, exportar, anular cheque, cheque anulado, cheque dañado, reimprimir cheque, combinar conceptos, mezclar conceptos, otros conceptos, varios documentos, gasto sin factura, tipo real, tipo de egreso, decimo cuarto, decimo tercero, prestamos, rol de pago, numero de egreso, serie, secuencial, numero repetido, numero duplicado, numeracion por fecha, numero con el año, reiniciar numeracion, reinicio anual, reinicio mensual, correlativo por año, correlativo por mes, modo de numeracion, orden de formas de pago, saldo de la forma de pago, saldo disponible, ocultar saldo, aparecen documentos que no busque, resultados que no corresponden, buscar por numero de documento cobrado, cuenta del anticipo, anticipo sin cuenta, anticipo a proveedor, cuenta contable del concepto, cuenta por defecto, falta cuenta contable, pagar compra y dar anticipo, listado no se actualiza, no aparece el egreso guardado, no se ve el cambio, vuelve a la primera pagina, se pierde la pagina, refrescar listado, recargar tabla, fila resaltada, observaciones automaticas, observaciones se llenan solas, observaciones se completan solas, glosa del egreso, concepto del comprobante, descripcion del pago, pago factura de compra, falta un centavo, centavo pendiente, no puedo pagar el centavo, diferencia de un centavo, saldo de 0.01, queda un centavo, referencia muy larga, no guarda el egreso, no se guarda el pago, error al guardar egreso, value too long, texto demasiado largo, se corta la referencia, limite de caracteres, saldo equivocado, valor a pagar incorrecto, saldo menor al real, nota de venta, retencion de otro proveedor, descuenta una retencion que no es, imprimir, impresora, siguiente egreso, egreso anterior, navegar entre egresos, pasar al siguiente, flechas del modal, recorrer egresos, pago duplicado, pagar dos veces, doble pago, doble clic, egreso duplicado, ya no tiene saldo suficiente, declaracion ya pagada, crear proveedor desde el egreso, nuevo proveedor, nuevo empleado, registrar proveedor, registrar empleado, crear forma de pago, crear concepto, no aparece el boton de crear proveedor, falta el boton nuevo proveedor, asiento de documento anulado, asiento sigue contabilizado, no se anulo el asiento, no se pudo anular el asiento contable, registrar otro egreso, guardar y nuevo, guardar y crear otro, seguir en este, varios egresos seguidos, no cerrar el modal, continuar registrando, no pasa nada al guardar, se queda pensando, tarda en guardar, guardando, demora al guardar, no muestra mensaje al guardar, boton mas, boton agregar forma de pago, olvide agregar la forma de pago, la suma de pagos no coincide, inconsistencia, faltan por asignar, forma de pago no se agrego, pagar quincena, quincena por pagar, quincena de novedades, en revision, en revisión red, red contable, egreso en revision, no puedo anular, no deja modificar, lo registro la red, egreso migrado, asiento migrado, corregir asiento migrado, no deja modificar el asiento
version: 1.63
orden: 20
estado: activo
---

El módulo de **Egresos** registra todo el dinero que sale de la empresa: el pago
a un proveedor, a un empleado o cualquier otro desembolso. Es el reflejo exacto
de Ingresos, y funciona igual.

## Las tres partes de un egreso

Como en los ingresos, un egreso tiene tres partes que **deben cuadrar entre sí**:

1. **Cabecera**: fecha, número, tipo de egreso y a quién se le paga.
2. **Detalle**: qué se está pagando (documentos pendientes o conceptos).
3. **Formas de pago**: cómo salió el dinero (efectivo, transferencia, cheque…).

El total del detalle y el total pagado deben coincidir. Si no, el sistema muestra
ambas cifras y no deja guardar.

## A quién se le paga

Todo egreso necesita un **tipo de sujeto**:

- **Proveedor**: hay que elegir el proveedor.
- **Empleado**: hay que elegir el empleado.

Según lo que elija, el formulario pide uno u otro. No se puede dejar sin
seleccionar.

## Cómo se registra un pago

1. Pulse **Nuevo**.
2. Revise la fecha y el número (se genera automáticamente).
3. Elija el tipo de egreso y el sujeto: proveedor o empleado.
4. En el detalle, busque sus **documentos pendientes** y marque los que está
   pagando, total o parcialmente.
5. En la pestaña **Formas de Pago**, indique cómo salió el dinero. Puede combinar varias.
6. Guarde.

### Una sola forma de pago: no hace falta el botón +

El **Monto** de la fila de captura se llena solo con lo que falta pagar. Si el
dinero salió por **una sola forma**, basta con elegirla (o tenerla marcada como
favorita con la estrella) y pulsar **Guardar**: el sistema la agrega sola a la
lista, como si hubiera pulsado **+**. Si es un cheque, igual debe llenar su
número y fecha de cobro. Vale también al editar un egreso ya guardado.

El botón **+** solo hace falta cuando se paga con **varias formas** (p. ej. parte
con cheque y parte por transferencia): agregue las primeras con **+**; la última
puede quedar en la fila de captura y se toma sola al guardar.

Si aun así las formas de pago no cubren el total, el sistema abre la pestaña
**Formas de Pago** y dice cuánto falta (o cuánto sobra).

La lista de **formas de pago** sigue el **Orden** configurado en
[Formas de cobro y pago](formas-cobros-pagos.md) (las que no tienen orden van al
final, por nombre), y el saldo de cada forma se ve junto a su nombre solo si allí
tiene marcado **Mostrar saldo**.

*Nº Referencia / Comprobante* admite hasta **255 caracteres** y *Nº de cheque*
hasta **50**. Para un texto más largo use **Observaciones**, que no tiene tope.

### Pagar cuentas por pagar de saldos iniciales

Las facturas pendientes cargadas en [Saldos Iniciales](saldos-iniciales.md)
(pestaña *Cuentas por pagar*) aparecen en el mismo buscador de **facturas de
compra pendientes**, con la etiqueta **SALDO INI.**, y se pagan igual que una
compra: total o parcialmente, solas o junto con otras facturas del proveedor.

- Se buscan por número de documento, nombre o RUC del proveedor.
- Las **notas de crédito** cargadas como saldo inicial no aparecen: no se pagan.
- Con **Pagar por ítems**, un saldo inicial es un solo ítem por todo su pendiente.
- Al guardar, editar o anular el egreso, el pendiente del saldo inicial se
  actualiza en Saldos Iniciales y en Cuentas por Pagar.

## Combinar varios conceptos en un mismo egreso

Un egreso puede pagar **a la vez** una factura de compra, una liquidación,
roles pendientes y/o "Otros conceptos" (gastos sin documento, como un pago que
no tiene factura de compra que lo respalde) — no hace falta un egreso separado
por cada tipo. Los botones de concepto de la barra superior ya no son
excluyentes: cada uno **agrega** documentos a lo ya cargado, en vez de
reemplazarlo.

- **"Documentos"** y **"Otros conceptos"** se muestran siempre juntos: use el
  buscador de documentos pendientes para las facturas/liquidaciones/roles, y
  el botón **"+ Agregar línea"** de "Otros conceptos" para el resto.
- El **beneficiario es único por egreso** (un solo Proveedor o un solo
  Empleado, nunca ambos): si el concepto que elige implica un beneficiario
  distinto al ya usado (p. ej. pasar de un concepto de Proveedor a uno de
  Nómina), el sistema avisa que se perderá lo ya cargado antes de continuar.
- **Cuenta contable obligatoria por línea manual cuando se mezcla**: si el
  egreso combina un documento de módulo con líneas de "Otros conceptos", cada
  línea manual debe traer su propia cuenta contable (buscador integrado en esa
  misma cuadrícula). Sin eso, el sistema no sabe si ese gasto es parte de la
  cartera del documento (p. ej. Cuentas por Pagar de la compra) o una cuenta
  totalmente distinta, así que lo exige explícito antes de guardar.
- El total del egreso es la suma de **ambos bloques**.

### Botones que solo aparecen si hay algo que pagar

Los botones de concepto ligados a un documento (**Compra**, **Liquidación**,
**Nómina**) solo se muestran si la empresa tiene al menos un documento
pendiente de ese tipo. Si no hay ninguna factura de compra, liquidación o rol
pendiente, el botón correspondiente no aparece — no tendría nada que buscar.

Los demás conceptos (los que no dependen de buscar un documento, como
**Anticipo Proveedor**, o cualquiera del desplegable "Otro concepto…": SRI,
IESS, etc.) **siempre se muestran**, sin importar si hay pendientes o no.

### La columna "Tipo" del listado muestra el tipo real, no el botón usado

La columna **Tipo** del listado no repite el nombre del botón de concepto que
se usó para armar el egreso (eso solo decide qué buscador se abre) — muestra
el tipo **real** de lo que efectivamente se pagó, calculado a partir de los
documentos del detalle: **Compra**, **Liquidación**, **Rol de Pago**,
**Décimo Cuarto**, **Décimo Tercero**, **Préstamo Quirografario/Hipotecario/
Empresa**, **Anticipo Empleado**. El botón **Nómina**, por ejemplo, busca
indistintamente rol, décimos, préstamos y anticipos de empleado — pero cada
egreso que resulte de eso muestra en el listado cuál de esos fue realmente.
Las quincenas registradas como novedad (*Quincena por pagar* en Novedades)
aparecen ahí también, con la etiqueta **QUINCENA**, y se pagan igual que un
anticipo de empleado.

Los anticipos y préstamos empresa **migrados del sistema anterior** no aparecen
en el buscador de **Nómina**: ya se pagaron allá, aunque su egreso no haya
quedado enlazado en la migración. Los **roles y quincenas migrados**, en cambio,
sí aparecen mientras tengan saldo: solo cuenta como pagado lo que tenga un
egreso enlazado (si el pago viejo existía y no se cruzó, vuelva a migrar
*Egresos*).

El rol **mensual** de un empleado no aparece mientras ese empleado tenga una
quincena o semana del mismo mes sin pagar, y una quincena o semana no aparece si
el rol mensual de ese empleado ya tiene pagos: el mensual solo descuenta lo ya
pagado, así que cualquiera de los dos casos pagaría dos veces lo mismo. Al
guardar se vuelve a comprobar (ver *Roles de pago → Quincenas o semanas sin
pagar bloquean el pago del rol mensual*).

Lo mismo con anticipos y préstamos empresa: un rol no aparece mientras su
empleado tenga en ese período un anticipo sin pagar o una cuota de préstamo sin
desembolsar; un anticipo no aparece si el rol donde se descontaría ya tiene
pagos; y el desembolso de un préstamo no aparece si alguna cuota cae en un rol
ya pagado que no la descontó (ver *Roles de pago → Anticipos y préstamos
empresa sin pagar también bloquean el pago del rol*).

Si el egreso combina más de un tipo (ver "Combinar varios conceptos" arriba),
la columna los junta con `+` (p. ej. "Compra + Otros Conceptos"). Si es un
concepto sin documento (Anticipo Proveedor, SRI, IESS…), muestra directamente
el nombre del concepto elegido.

## Cuenta contable de las líneas de "Otros conceptos"

Cada línea de "Otros conceptos" lleva su cuenta contable, y el sistema la propone
sola a partir del **concepto** que se pulsa: es la cuenta que ese concepto tiene
en *Configuración Contable → Ingresos y Egresos* (la misma que se ve en
*Opciones de Ingreso/Egreso* y la que usa el asiento).

- **Anticipo Proveedor** pone su cuenta aunque ya haya compras, liquidaciones o
  roles cargados: así se paga una factura y se entrega un anticipo para el
  próximo pedido en la misma operación, sin buscar la cuenta a mano. Si no queda
  ninguna línea, el botón agrega una.
- La cuenta propuesta llega a las líneas que no tienen cuenta y a las que siguen
  en blanco (sin descripción ni monto). **Nunca cambia** una cuenta elegida a
  mano en el buscador, ni la de una línea ya escrita con otro concepto.
- **Compra**, **Liquidación** y **Nómina** no proponen cuenta: la suya es
  Cuentas por Pagar o Sueldos por Pagar, que el asiento toma del propio
  documento. Con documentos ya cargados tampoco la proponen **Quincena** ni
  **Préstamo**. En esos casos, la línea sin documento necesita que se elija la
  cuenta.
- Si un concepto no propone ninguna cuenta, revise que la tenga asignada en
  *Configuración Contable → Ingresos y Egresos*.
- La cuenta elegida en cada línea **queda guardada con la línea** y es la que usa
  el asiento siempre, también cuando el asiento se vuelve a generar sin abrir el
  egreso (al anular un cheque o al sincronizar los asientos desde Estados
  Financieros). Líneas distintas con la misma cuenta se suman en una sola línea
  del asiento.

## Observaciones que se completan solas

Mientras arma un egreso **nuevo**, el campo **Observaciones del Egreso** se va
llenando solo con lo que se carga en el detalle, sin escribir nada:

| Lo que se carga | Texto en Observaciones |
|-----------------|------------------------|
| Una factura de compra | `Pago factura de compra 42869` |
| Varias facturas de compra | `Pago facturas de compra 42869, 111` |
| Una compra y una liquidación | `Pago factura de compra 42869; liquidación de compra 45` |
| Nómina (roles, anticipos, préstamos, décimos) | `Pago Rol Mensual 9/2026`, `Pago Décimo Tercero 2026`… |
| Una línea de "Otros conceptos" | Su descripción, tal como se escribe |
| Las formas de pago | `Pagado con EFECTIVO $50.00, BANCO PICHINCHA $500.00 (cheque #45), BANCO GUAYAQUIL $100.00 (transferencia ref. 4455)` |

- Las **facturas y las liquidaciones de compra** van solo con su **secuencial**,
  sin establecimiento ni punto de emisión y sin los ceros de la izquierda: la
  factura `002-004-000042869` aparece como `42869`. Los documentos de nómina
  conservan su número completo.
- Las **formas de pago** van al final, después de "Pagado con": cada una con su
  nombre y su monto y, entre paréntesis, el tipo de operación bancaria
  (transferencia, depósito, débito o el número de cheque) y la referencia si se
  escribió una. Si quita una forma de pago, o anula un cheque, sale del texto.

- El texto no repite el **beneficiario**: el proveedor o el empleado ya tienen su
  propia columna en el listado y su campo en el comprobante.
- Si quita un documento, lo desmarca o deja su monto en cero, sale del texto:
  ya no se va a pagar.
- **Si escribe su propio texto, ese manda**: desde ese momento el campo no se
  vuelve a tocar, aunque agregue o quite documentos. Si lo borra por completo,
  se vuelve a llenar solo con el siguiente documento o línea que cargue.
- Al **editar** un egreso guardado, las observaciones siguen actualizándose
  solas únicamente si son el texto automático tal cual. Un texto escrito a mano,
  o un egreso antiguo sin observaciones, no se cambia.

Es el texto que se ve en la columna *Observaciones* del listado y como
*Concepto* en el comprobante PDF y Excel.

## Reglas que aplica el sistema

| Regla | Qué significa |
|-------|---------------|
| La fecha no puede ser futura | No se registran pagos con fecha posterior a hoy |
| El monto no puede superar el saldo pendiente | En cada línea, no se paga más de lo que se debe. El aviso indica la línea y ambos montos |
| Solo se pagan compras aprobadas y vigentes | No se paga una compra **pendiente de aprobación**, **rechazada** ni **anulada** (ver abajo) |
| Al menos una línea de detalle | Un egreso vacío no se guarda |
| Al menos una forma de pago | Hay que declarar por dónde salió el dinero |
| Todos los montos mayores a cero | Ni líneas ni pagos en cero |
| El detalle debe cuadrar con lo pagado | Ambos totales tienen que ser iguales |

### Compras que no se pueden pagar

Si la empresa exige **aprobar las compras** (módulo *Aprobaciones*), una compra
recién registrada queda **pendiente de aprobación** y no se paga hasta que la
aprueben. Si la rechazan, ya no se paga. Tampoco se pagan las compras anuladas.

- El buscador de documentos pendientes **no las muestra**, ni por proveedor ni
  en la búsqueda general.
- Al guardar, el sistema lo vuelve a comprobar, también cuando el pago se
  registra desde **Cuentas por Pagar** o desde la propia compra. El aviso dice
  cuál es la compra y por qué no se puede pagar.
- Una compra pendiente sigue apareciendo en **Cuentas por Pagar**, porque es una
  deuda real, pero no se puede pagar hasta aprobarla. Al aprobar una factura
  descargada del SRI se genera su pago automático, si el proveedor lo tiene
  configurado (ver *Compras → Pago automático al aprobar*).
- Un egreso que **ya pagaba** una compra se puede seguir editando aunque esa
  compra haya cambiado de estado después. Lo que no se permite es agregarle una
  compra que no se puede pagar.

## Editar un egreso ya guardado

Al abrir un egreso desde el listado, el modal se titula **Editar Egreso** y
permite corregir prácticamente todo, sea cual sea su tipo (pago de compra,
liquidación, nómina, anticipo o gasto general):

- La **fecha de emisión**.
- El **beneficiario** (tipo Proveedor/Empleado y la persona).
- Las **observaciones** (ver *Observaciones que se completan solas*).
- Los **documentos pagados**: quitar uno, cambiar el monto pagado o agregar
  otro documento pendiente del mismo tipo (el botón del concepto activo en la
  barra superior vuelve a abrir el buscador). Al editar, el buscador y los
  saldos ya descuentan lo que este mismo egreso pagaba, así que el saldo
  disponible es el real.
- Las líneas de **Otros conceptos**, con su cuenta contable.
- Las **formas de pago** (los cheques ya anulados se conservan como historial).

Lo único que no cambia es la **identidad del documento**: la serie, el
secuencial y el concepto de cabecera (el que define el tipo del egreso y su
asiento). Si el concepto está mal, anule el egreso y registre uno nuevo.

Al pulsar **Actualizar** el sistema aplica las mismas reglas que al registrar
(cuadre, montos, cuenta contable por línea cuando se mezclan conceptos), vuelve
a comprobar el saldo real de cada documento (por si otro egreso lo pagó
mientras tanto) y el periodo contable, regenera el asiento contable y, si el
egreso paga nómina (roles semanales/quincenas, anticipos o préstamos),
resincroniza el rol afectado con lo realmente pagado. El cambio queda en el
historial de auditoría con los datos anteriores y los nuevos.

## Pasar al egreso anterior o al siguiente

Con un egreso abierto, las flechas **‹** y **›** del encabezado del modal (junto
a la **X** de cerrar) abren el egreso anterior o el siguiente **sin cerrar el
modal**. Atajo de teclado: **Alt + ←** y **Alt + →**.

- El recorrido sigue el **listado tal como se ve**: la misma búsqueda, filtros y
  orden. La fila del egreso abierto queda resaltada en el listado.
- Al llegar al final (o al inicio) de la página, pasa solo a la página siguiente
  (o anterior) del listado.
- Cada flecha se desactiva cuando ya no hay más egresos en esa dirección.
- Las flechas no aparecen al registrar un egreso nuevo.
- Si modificó algo y no pulsó **Actualizar**, el sistema avisa **Cambios sin
  guardar** antes de pasar a otro egreso: **Seguir editando** lo deja donde
  estaba; **Descartar y continuar** pierde esos cambios. La fecha de cobro y el
  nombre en el cheque no cuentan, porque se guardan al instante.

## Qué pasa en el listado al guardar

Mientras se guarda aparece el aviso **«Guardando egreso…»** (o **«Actualizando egreso…»**) con una rueda de carga mientras el sistema
verifica el periodo, registra el egreso y su asiento y vuelve a abrir el
documento. No cierre la ventana mientras se muestra; el aviso desaparece solo cuando sale el
mensaje de guardado o el de error.

Al pulsar **Guardar** (egreso nuevo) o **Actualizar** (egreso editado), el modal
**no se cierra**: se recarga en el mismo lugar con el egreso ya guardado —el
número asignado, los botones de PDF, correo e impresión de cheques y la pestaña
*Asiento*— para seguir trabajando sobre él. Se cierra solo con la X o con
Cancelar. Mientras tanto, el listado de atrás se actualiza **sin moverse de donde
estaba**: sigue en la misma página, con el mismo texto de búsqueda, los mismos
filtros y el mismo orden. La fila del egreso guardado se resalta en verde unos
segundos, ya con los datos nuevos (fecha, beneficiario, observaciones, monto y
tipo).

Si ese egreso no cae en la página que se está viendo —por ejemplo, uno nuevo
mientras se ve la página 3, o uno que ya no cumple el filtro activo—, se muestra
igual arriba de todo para que se vea qué se guardó. Al buscar, filtrar o cambiar
de página vuelve a su lugar.

### Registrar varios egresos seguidos

Al guardar un egreso **nuevo**, en cuanto queda registrado aparece la pregunta
*"¿Desea registrar un nuevo egreso o seguir en este?"* con tres opciones:

- **Registrar nuevo**: el mismo modal se limpia y queda listo para el siguiente
  egreso (fecha de hoy, serie y favoritos del usuario ya puestos), sin cerrarlo
  ni volver a pulsar *Nuevo*. Útil cuando se registran muchos pagos de corrido.
- **Seguir en este**: el modal se queda con el egreso recién guardado para
  imprimirlo, imprimir el cheque, enviarlo por correo o revisar su asiento.
- **Cerrar**: cierra el modal y vuelve al listado, donde ya aparece el egreso.

La pregunta solo sale al **crear**; al pulsar *Actualizar* sobre un egreso ya
existente no aparece. El egreso guardado ya está en el listado antes de elegir,
así que ninguna de las dos opciones lo deshace.

## El periodo contable manda

No se puede **registrar, modificar ni anular** un egreso si su periodo contable
está cerrado. En la modificación se valida tanto el periodo original como el
nuevo si se cambia la fecha.

Cuando el periodo de la fecha del egreso ya está cerrado, el modal **abre en
solo lectura**: muestra la etiqueta **PERIODO CERRADO** junto al número y un
aviso amarillo con el motivo, todos los campos quedan bloqueados y no aparecen
los botones **Actualizar** ni **Anular** (tampoco los de editar o anular un
cheque). Así el bloqueo se ve al abrir, y no recién al intentar guardar.

Para corregir algo de un periodo cerrado hay que reabrirlo desde Periodos
Contables, con el criterio del contador, o registrar el ajuste en un periodo
abierto.

## Anular, no eliminar

Un egreso se **anula**, no se borra. Al anularlo se libera el saldo de los
documentos que había pagado y se anula su asiento contable.

## Cheques

### Columna Cheque del listado

El listado tiene la columna **Cheque**, junto a Beneficiario, con el número y el
banco de cada cheque del egreso, por ejemplo *N° 001234 · Banco Pichincha*. El
banco es el de la forma de pago con la que se giró el cheque.

- **Dos cheques** se ven uno debajo del otro. Con **tres o más** se ve el
  primero y una etiqueta **+N**; al pasar el mouse sobre ella aparece la lista
  completa.
- Un **cheque anulado** se ve en gris y tachado; al pasar el mouse muestra el
  motivo de la anulación.
- Un **cheque ya cobrado** (con *Fecha Banco* en Control Bancario) lleva un
  visto verde; al pasar el mouse muestra la fecha en que el banco lo pagó.
- Si el egreso no tiene cheques (efectivo, transferencia), la celda muestra
  **—**.

La columna no se puede ordenar, porque un egreso puede tener varios cheques. Se
puede ocultar desde el botón de columnas, como las demás. Para buscar, escriba
el número en el cuadro de búsqueda o use los filtros **Nº de cheque** y **Banco
del cheque** de la ventana de filtros. En el Excel y el PDF del listado sale
como *001234 (Banco Pichincha); 000871 (Produbanco, anulado)*.

### Fecha de cobro e impresión

Cuando el pago sale por cheque se puede registrar su **fecha de cobro**, para
saber cuándo se hizo efectivo. En cambio, si el pago bancario es por
**transferencia, depósito o débito**, la fecha de cobro es automáticamente la
**fecha de emisión** del egreso y no queda pendiente: solo el cheque espera a que
se confirme su **Fecha Banco** en Conciliación Bancaria. Los cheques se imprimen desde la propia fila de
pago del egreso, o en lote desde el listado (botón **Imprimir cheques**, junto a Excel), tanto
a PDF (descarga) como directo a la impresora (abre el diálogo de impresión del
navegador). Cada impresión queda registrada (control anti-reimpresión): si un
cheque ya se imprimió, el sistema avisa y pide confirmar antes de reimprimirlo. En la lista de
**Imprimir cheques** los cheques aparecen del más reciente al más antiguo (por
fecha de cobro), y un clic en cualquier parte de la fila lo marca o desmarca.

### Cómo saber si un cheque ya se cobró

La fecha que se captura en el egreso es la **fecha girada en el cheque** (la
posfechada); no significa que el banco ya lo haya pagado. El cheque cuenta como
**cobrado** cuando en [Conciliación bancaria](control-bancario.md) se le registró la
**Fecha Banco**, es decir, la fecha real en que el banco lo hizo efectivo.

Dónde verlo:

- **En el egreso**: la fila del pago siempre dice en qué estado está el cheque.
  - **✔ Cobrado el DD-MM-AAAA** (verde): el banco ya lo hizo efectivo en esa
    fecha. A partir de ahí desaparecen los botones de editar fecha, cambiar el
    nombre del beneficiario y anular el cheque.
  - **⏳ No cobrado** (ámbar): sigue en circulación, todavía se puede corregir
    o anular.
- **En Conciliación bancaria**: la columna **Fecha Banco** del movimiento, y en el
  reporte de Conciliación las secciones *Cheques emitidos en circulación (no
  cobrados)* y *Cheques cobrados por el banco en el período*.

Esto funciona igual en empresas que **no llevan contabilidad**: la marca de
cobrado se reconoce tanto si la conciliación quedó anclada al asiento como si
quedó anclada directamente al pago (cuentas sin cuenta contable).

### Anular un cheque

Si un cheque se dañó al imprimir, se emitió con datos equivocados o por
cualquier motivo no se va a usar, se puede **anular** desde el icono
<i class="bi bi-ban"></i> junto a su fila, en la pestaña **Formas de Pago** del
egreso. El sistema pide el **motivo** de la anulación.

La anulación **se aplica al pulsar Guardar**, no antes. Mientras tanto el cheque
aparece en **"Cheques anulados"** con la marca *Se anula al guardar* y un enlace
**Deshacer**. Antes de guardar hay que cubrir su valor, de una de dos formas:

- **Reemplazarlo** por otra forma de pago (otro cheque, una transferencia…) por
  el mismo valor: la compra sigue pagada, ahora con el pago nuevo.
- **Bajar lo pagado** de cada documento en el detalle del egreso: la compra (o
  el documento) vuelve a quedar con **saldo pendiente** por esa diferencia.

Si se cierra el egreso sin guardar, el cheque sigue vigente. Si en realidad no se
pagó nada, lo que corresponde es **anular el egreso** completo.

Anular un cheque **no anula el egreso**: el documento sigue vigente, solo se
anula ese cheque puntual. El cheque anulado:

- Queda visible como historial (tachado, con motivo y fecha) en una tabla
  aparte, **"Cheques anulados"**, debajo de las formas de pago activas — nunca
  se borra.
- Deja de contarse en el total pagado. El egreso no se puede guardar hasta que las
  formas de pago vuelvan a cubrir el total (el total de formas de pago se marca en
  rojo mientras no cuadre).
- Su número **no se reutiliza**: el siguiente cheque autogenerado sigue la
  secuencia normal, saltándose el anulado.
- Deja de aparecer en Conciliación Bancaria y en el listado de "Cheques por
  imprimir"; si ya se había impreso, tampoco se puede volver a imprimir.

No se puede anular un cheque si:

- El egreso ya está anulado.
- El cheque ya fue reportado como **cobrado** (conciliado en Conciliación
  Bancaria) — a esa altura ya no es una anulación, es un ajuste bancario.
- El periodo contable del egreso está cerrado.

### Configurar impresión por banco

Cada banco tiene su propio formato de cheque preimpreso (posición del
beneficiario, el monto, la fecha, etc.). Junto al botón de imprimir cheque (fila
individual) y en el modal de impresión en lote (junto al selector "Cuenta /
Banco") hay un icono **engranaje** ("Configurar impresión"): abre el diseñador
visual del módulo **Plantillas de Documentos**, ya listo para el banco de esa
cuenta. Si el banco no tiene todavía una plantilla propia, el sistema crea una
automáticamente (hoja A4 vertical, con los campos en una posición inicial) y la
activa; desde ahí se arrastran los campos a su posición exacta.

Los ajustes que se guarden ahí **aplican a todos los cheques de ese banco**, sin
afectar a los de otros bancos. Ver también
[Plantillas de Documentos](modulos/plantillas-pdf).

## Cheques posfechados en la contabilidad

Si la empresa configuró la cuenta **Cheques posfechados por pagar** (Configuración
Contable → Cobros y Pagos), un cheque con fecha posterior a la del egreso se acredita a
esa cuenta y no a Bancos; pasa a Bancos cuando se registra su **Fecha Banco** en
Conciliación Bancaria. Cambiar la fecha de cobro de un cheque rehace el asiento del egreso.
Mientras un cheque posfechado tenga Fecha Banco, sus pagos no se pueden editar. Ver
[Cheques posfechados en la contabilidad](../guias/cheques-posfechados.md).

## El número del documento

Cada documento lleva una **serie** (establecimiento y punto de emisión, por
ejemplo `001-101`) y un **secuencial**, que juntos forman el Nº de documento:
`001-101-000000123`.

El número que se ve al abrir el formulario es solo una **vista previa**: el
definitivo lo asigna el sistema en el momento de guardar, tomando el siguiente
libre de esa serie. Por eso, si dos personas abren el formulario a la vez, el
segundo en guardar recibe el número siguiente y no el mismo — el documento no
se pierde ni se rechaza, simplemente sale con el número que le toca.

Si se elimina un documento, su número queda libre y el sistema lo vuelve a
ofrecer al siguiente que se cree en esa serie, para que la numeración no
quede con saltos.

### Numeración por fecha de emisión

Por defecto el número es un **correlativo corrido** que nunca se reinicia
(`000000017`). En **Empresa → Secuenciales** se puede configurar, para este tipo
de documento y por cada punto de emisión, que el correlativo **vuelva a empezar
en cada periodo** según la **fecha de emisión** del documento:

- **Anual** → `202600017` (documento 17 del año 2026)
- **Mensual** → `202609017` (documento 17 de septiembre de 2026)

Cuando ese modo está activo, **al cambiar la fecha del documento su número se
recalcula solo**, para que caiga en el periodo correcto. Una vez guardado, el
número queda fijo aunque después se le cambie la fecha. Los documentos ya
emitidos conservan siempre el número que tenían.

El detalle completo (qué tipos lo permiten, qué pasa al cambiar de modo y
cuántos documentos admite cada periodo) está en el manual de **Empresa**, sección
*Secuenciales por punto de emisión*.

## Proyecto del egreso

Si la empresa tiene al menos un **proyecto activo** (Contabilidad → Proyectos), el
modal muestra el campo **Proyecto** en la primera fila, a continuación de **Buscar
Proveedor / Empleado**. Si no tiene ninguno, el campo no aparece y el egreso se
registra como siempre.

- Cada egreso pertenece a **un solo proyecto**. Se elige en la cabecera y no
  hace falta tocar el asiento.
- Al generarse el asiento contable, el proyecto se pone en **todas sus líneas**
  (cuentas del concepto, documentos pagados y banco o caja). Así el egreso aparece
  en la pestaña **Documentos** del proyecto, y su gasto o ingreso cuenta en la
  pestaña **Avance**.
- Si se cambia o se quita el proyecto al editar el egreso, el asiento se regenera
  con el nuevo valor.
- El nombre del proyecto sale en el **comprobante PDF**, en el recuadro de datos
  del encabezado (línea **Proyecto**). En las plantillas PDF personalizadas está la
  variable `{cc_proyecto}`.
- La estrella junto al campo deja un proyecto como favorito para los egresos nuevos.
- En el **listado**, la columna **Proyecto** (se puede ocultar y ordenar como las
  demás) y el filtro **Proyecto** del embudo, que incluye también los proyectos ya
  cerrados. En el buscador, `proyecto:obra` busca por nombre y el texto libre
  también encuentra el nombre del proyecto. El PDF y el Excel del listado traen la
  columna. Todo esto aparece solo si la empresa tiene proyectos activos.
- En el **Reporte de Ingresos y Egresos** se pueden filtrar los egresos de un proyecto.
- Solo se pueden elegir proyectos activos. Un egreso que ya tenía un proyecto que
  después se cerró lo conserva al editarlo.
- Si el asiento fue **corregido a mano** desde la pestaña *Asiento contable*, el
  sistema ya no lo regenera: cambiar el proyecto del egreso no lo actualiza hasta
  pulsar **Restaurar automático** en esa pestaña.
- Pagar una compra o cobrar una factura desde aquí no carga el costo o la venta al
  proyecto: eso está en el asiento de la compra o de la factura. Para que cuente
  en *Ejecutado*, el proyecto se asigna en el documento original.

## Asiento contable

Cada egreso genera su asiento automáticamente según la configuración contable de
la empresa; al anularlo, el asiento se anula. Las líneas de "Otros conceptos" van
al asiento con la cuenta de cada línea: la que propone el concepto o la que se
elija a mano (ver *Cuenta contable de las líneas de "Otros conceptos"*).

**Referencia de cada línea.** Cada línea del asiento lleva como referencia el
egreso, con solo su secuencial, y lo que esa línea representa, con el mismo
detalle que las *Observaciones que se completan solas*:

| Línea | Referencia |
|-------|------------|
| Forma de pago (banco / caja) | `Egreso 18 · Pago: BANCO PICHINCHA (cheque #45)` o `… (transferencia ref. 4455)` |
| Cartera cancelada | `Egreso 18 · Pago factura de compra 42869; liquidación de compra 45` |
| Nómina | `Egreso 18 · ` y la cuenta de nómina de siempre (`Sueldos por Pagar (rol mensual)`…) |
| Línea de "Otros conceptos" | `Egreso 18 · ` y la descripción de la línea |
| Nota de crédito cruzada | `Egreso 18 · Cruce nota de crédito de compra 5636` (al **Haber**) |

**Nota de crédito de compra cruzada en el egreso.** Si el egreso descuenta una nota de
crédito de compra (va en negativo, contra facturas del mismo proveedor), el asiento la
devuelve al **Haber** de la misma Cuenta por Pagar que debitó su propio asiento (o, si no
tiene asiento, a la Cuenta por Pagar de Facturas de Compra). Así el Debe (facturas) y el
Haber (forma de pago + nota de crédito) cuadran.

Es lo que se ve en la pestaña *Asiento* del egreso, en el modal del Libro Diario
y en la columna *Documento Ref.* de Mayores. Los asientos ya generados conservan
su referencia anterior (`Egreso 001-001-000000018`) hasta que el egreso se vuelva
a guardar o se regenere el asiento.

**Registrar el asiento a mano.** Si el egreso no tiene asiento (por ejemplo, un egreso
migrado que el sistema anterior nunca contabilizó, o uno al que le faltó una
cuenta en la configuración contable), la pestaña *Asiento contable* propone las
líneas que arman las reglas contables y deja completarlas o corregirlas. Al pulsar
**Guardar asiento**, el asiento queda enlazado al egreso, marcado como editado a mano
(el sistema ya no lo regenera) y deja de aparecer en el aviso de asientos
pendientes. Si las reglas no alcanzan a armarlo, la pestaña dice qué falta y
cuánto le falta al Debe o al Haber.

- Hace falta permiso de **modificar** en este módulo y de **ver y modificar**
  Asientos Contables.
- El asiento debe cuadrar (Debe = Haber). Si no refleja el valor del egreso, el
  sistema avisa y deja guardarlo de todos modos; la confirmación queda en la
  auditoría.
- No se permite si el egreso está anulado, si su fecha está en un período contable
  cerrado o si ya está enlazado a su asiento del sistema anterior.

**Corregir el asiento de un egreso migrado.** Un egreso que vino de la **migración** y
ya está enlazado a su asiento del sistema anterior muestra ese asiento en la pestaña
*Asiento contable* y se puede corregir allí con **Guardar asiento**, siempre que la fecha
del asiento (la actual y la nueva) no esté en un **período contable cerrado**. Aplican las
mismas reglas: debe cuadrar, se avisa si no refleja el valor del egreso y el cambio queda
en la auditoría. Guardar el egreso no regenera ese asiento.

## Buscar y filtrar el listado

Arriba de la tabla hay un solo grupo: el botón del **embudo**, el cuadro de
búsqueda y los botones de columnas, PDF y Excel.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en las columnas del egreso: número, serie,
secuencial, fecha, sujeto (proveedor, empleado u otro beneficiario), número de cheque,
observaciones y monto. Puede escribir varias palabras en cualquier orden y no
importan mayúsculas ni tildes. Para limpiar, borre el texto o pulse Escape en el
cuadro. Mientras busca, aparece un **círculo girando** al final del cuadro y la
tabla se ve atenuada; cuando desaparece, el listado ya muestra el resultado.

**Lo que NO entra en la búsqueda libre, y dónde buscarlo.** El cuadro devuelve
solo egresos donde se vea por qué coinciden; el resto se consulta en la ventana
de filtros:

| Dato | Dónde se busca |
|------|----------------|
| N° de los documentos pagados (compras, liquidaciones, roles…) | Pestaña *Búsqueda por detalle* |
| Identificación / RUC del proveedor o del empleado | Pestaña *Egreso* → **RUC / cédula** |
| Usuario que registró | Pestaña *Egreso* |
| Tipo y Estado | Pestaña *Egreso* |

La pestaña *Búsqueda por detalle* busca dentro de los egresos —documentos pagados, su
descripción, montos y cuenta contable, y también las formas de pago con su
referencia, cheque, beneficiario del cheque y operación bancaria— y muestra **qué
línea coincidió**, mientras que desde el cuadro el egreso aparecía sin que se
viera el motivo.

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios,
en dos pestañas. Llene los que necesite y pulse **Aplicar**; nada se aplica
hasta ese momento. La ventana solo se cierra con la X, Cancelar, Aplicar o
Limpiar filtros.

**Pestaña Egreso** (datos de la cabecera):

| Bloque | Filtros |
|--------|---------|
| Documento | Fecha de emisión (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), estado, tipo de egreso, serie, Nº de egreso, secuencial, monto (mínimo y máximo), concepto de egreso, con o sin asiento contable, usuario que registró |
| Beneficiario | Tipo de beneficiario (proveedor, empleado u otro), beneficiario, RUC / cédula, observaciones |
| Cheque | Nº de cheque (`cheque:001234`) y banco del cheque (`banco:pichincha`) |

El selector *Tipo de egreso* lista solo los tipos que la empresa ya usó.

**Pestaña Búsqueda por detalle** (lo que hay dentro del egreso). Es un único cuadro,
**Buscar libremente dentro de los egresos**: escriba un número de compra o de
rol, una descripción, una cuenta contable, una forma de pago, una referencia,
un número de cheque, el beneficiario del cheque o un monto, y aparece la lista
de **cada documento o pago que coincide** con el egreso al que pertenece
(número, fecha, beneficiario y estado). Un clic en la fila deja el listado
mostrando solo ese egreso; el ícono de la derecha lo abre directamente. Por
ejemplo, *cheque 22* muestra en qué egreso se giró ese cheque.

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**. La **×** de la etiqueta quita solo ese filtro, y con el cuadro vacío
la tecla **Retroceso** quita el último. Pulsar la etiqueta vuelve a abrir la
ventana. El embudo muestra cuántos hay activos.

La búsqueda libre y los filtros se combinan entre sí, y los botones **PDF** y
**Excel** del listado exportan exactamente lo que se ve.

## Ordenar el listado

Pulse el título de una columna para ordenar por ella y vuelva a pulsarlo para
invertir el sentido. De fábrica el listado muestra **lo más reciente primero**.

Puede **encadenar hasta tres columnas**: mantenga presionada la tecla **Shift**
(⇧) y pulse el título de la segunda. Usos típicos en pagos:

| Para ver… | Ordene así |
|-----------|-----------|
| Todo lo pagado a cada beneficiario, en orden de fecha | *Beneficiario*, luego Shift+clic en *Fecha* |
| Los pagos más altos dentro de cada tipo | *Tipo*, luego Shift+clic en *Monto* |
| Lo anulado y lo vigente por separado, por fecha | *Estado*, luego Shift+clic en *Fecha* |

El número pequeño junto a cada flecha indica qué columna manda (`1`) y cuál
desempata (`2`). Un tercer Shift+clic sobre la misma columna la saca del orden, y
un clic normal en cualquier encabezado vuelve a dejar una sola.

La columna **Beneficiario** se ordena por lo que se ve, sea proveedor, empleado o
un beneficiario escrito a mano.

El orden se guarda para usted y los botones de PDF y Excel del listado exportan
con ese mismo orden. Detalles en *Cómo ordenar los listados*.

## Comprobante en PDF y Excel

Al abrir un egreso ya guardado, la barra de acciones superior del modal
muestra el botón **PDF** (comprobante de egreso) y, junto a él, el botón
**Excel**: descarga el mismo comprobante (cabecera, documentos pagados y
formas de pago) en un archivo `.xlsx`. Ambos botones quedan ocultos mientras
el egreso es nuevo y no se ha guardado.

El PDF incluye al final el **asiento contable** del egreso, siempre que esté
cuadrado. Si alguna línea tiene **centro de costo** o **proyecto**, el asiento
muestra esas columnas junto a la cuenta; si ninguna los tiene, no aparecen.

## Crear un proveedor, empleado, forma de pago o concepto sin salir del egreso

A la izquierda de la barra superior del modal hay atajos para registrar, sin
cerrar el egreso, una **forma de pago**, un **concepto de egreso**, un
**proveedor** o un **empleado** nuevos. Cada botón aparece **solo si el usuario
tiene permiso de crear** en ese módulo (Formas de Cobro y Pago, Opciones de
Ingreso/Egreso, Proveedores, Empleados); si no lo tiene, el botón no se muestra.

Lo que se crea queda listo para usarse en el egreso abierto:

Al pulsar **Guardar**, la ventana del registro nuevo se cierra sola (sin un
aviso que haya que aceptar) y vuelve al egreso:

- **Proveedor / Empleado**: queda como beneficiario del egreso (cambia solo el
  tipo *Proveedor/Empleado* si hace falta). Si el egreso ya tenía documentos de
  otro beneficiario, el sistema pregunta antes de quitarlos.
- **Forma de pago**: se agrega a la lista *Forma de pago* y queda seleccionada
  (si se creó solo para Ingresos, no aparece aquí y se avisa).
- **Concepto** sin relación con módulos: se agrega a *Otro concepto…* y queda
  seleccionado. Un concepto ligado a un módulo aparece como botón en la barra
  y queda elegido, igual que si se pulsara (si es de compras, liquidaciones o
  roles, se abren los documentos pendientes). Un concepto creado solo como
  *Ingreso* no aparece aquí y se avisa.

En un egreso en solo lectura (anulado o de periodo cerrado) nada de esto
cambia el documento.

## Permisos

Con **acceso total** se ven los egresos de toda la empresa; sin él, cada usuario
ve solo los que registró.

## Documentos «En revisión (Red)»

Si la empresa usa la **Red Contable CaMaGaRe**, lo que un miembro de la Red registra en Egresos aparece en
el listado con la insignia amarilla **En revisión (Red)** hasta que otro miembro de mayor nivel lo
revise. Mientras está en revisión:

- **Reserva el saldo** de lo que paga: ese documento no se puede pagar dos veces.
- **No tiene asiento contable** ni cuenta en bancos, caja, Conciliación Bancaria, cheques,
  transferencias, el tablero ni los reportes. Al aprobarse pasa a *Registrado* y se contabiliza
  (su asiento se genera en ese momento). Si la revisión lo **rechaza**, queda *Anulado* y libera
  el saldo que reservaba. Si lo **devuelve**, sigue en revisión hasta que el miembro lo corrija.
- **No se puede modificar, anular, eliminar, contabilizar a mano, descargar en PDF ni enviar por
  correo** desde la empresa (tampoco imprimir sus cheques): lo resuelve
  la revisión de la Red (aprobar, devolver para corregir o rechazar).
- Si es un **anticipo**, todavía no da saldo a favor con el proveedor; lo que la Red **aplica** de un
  anticipo sí queda reservado.

Nadie más puede crear un egreso en revisión: el sistema lo decide por la sesión del miembro de la
Red, no por el formulario.

## Cómo se evita pagar dos veces lo mismo

Todo egreso, venga de donde venga (este módulo, Compras, Liquidaciones, Cuentas
por Pagar, Saldos Iniciales, declaraciones, roles de pago o el pago automático a
proveedores), pasa por la misma revisión al guardar:

- Cada documento que paga se **bloquea** mientras se guarda y se vuelve a
  calcular su **saldo real** en ese momento: si otra persona lo pagó mientras
  usted tenía el formulario abierto, el sistema lo rechaza en vez de pagarlo dos
  veces.
- Las **declaraciones de IVA y de retenciones** se pagan **una sola vez**: un
  segundo pago de la misma declaración se rechaza e indica el egreso que ya la
  pagó.
- El botón **Guardar** queda bloqueado desde el primer clic hasta que el sistema
  responde, así que un doble clic no genera dos egresos.

## Errores frecuentes

- **«Este documento lo registró la Red Contable y espera revisión»**: el egreso está
  *En revisión (Red)*; no se modifica ni anula hasta que la Red lo apruebe o lo rechace.
- **"No se puede pagar el Rol Mensual … tiene pendiente de pago Quincena …"** /
  **"No se puede pagar la Quincena … su Rol Mensual … ya fue pagado"** /
  **"… tiene Anticipo (… sin pagar)"** / **"No se puede pagar el Anticipo …"** /
  **"No se puede desembolsar el Préstamo Empresa …"**: ver
  *Roles de pago → Errores frecuentes*.
- **"No se pudo anular el asiento contable del egreso: …"**: al anular un egreso, su
  asiento contable se anula en la misma operación; si no se puede, no se cambia nada y
  el texto que sigue dice por qué (lo más común, un período contable cerrado en la
  fecha del asiento). Corrija esa causa y vuelva a intentarlo.
- **"El documento … ya no tiene saldo suficiente (disponible: $…)"**: otro
  egreso ya pagó parte o todo ese documento. Cierre y vuelva a abrir la búsqueda
  de documentos pendientes para ver el saldo actual.
- **"La declaración … ya tiene su pago registrado en el egreso …"**: esa
  declaración ya está pagada; si el pago estaba mal, anule ese egreso primero.
- **"El total detallado no coincide con el total pagado"**: revise ambas
  columnas; el mensaje muestra las dos cifras.
- **"El monto a pagar no puede superar el saldo pendiente"**: está pagando de más
  en esa línea; el aviso indica cuál y cuánto se debe realmente.
- **"La fecha de emisión no puede ser posterior a la fecha actual"**: corrija la
  fecha.
- **"Debe seleccionar el Proveedor / el Empleado"**: falta el sujeto del pago.
- **"El periodo contable está cerrado"**: la fecha cae en un mes ya cerrado.
- **No encuentro la factura a pagar**: compruebe que esté a nombre de ese
  proveedor, que no esté ya pagada y que la compra no fuera anulada, rechazada o
  siga **pendiente de aprobación** (ver *Compras que no se pueden pagar*).
- **Falta un centavo y no puedo pagarlo**: hasta la versión 1.22, un documento al
  que le quedaba exactamente **$0.01** no se ofrecía para pago —el sistema lo
  daba por pagado—, pero *Cuentas por Pagar* sí lo seguía mostrando como
  pendiente. Desde la 1.23 el criterio es el mismo en los dos lados: **hay saldo
  mientras quede al menos un centavo**.
- **"La compra ... está pendiente de aprobación: no se puede pagar hasta que la
  aprueben"**: un aprobador debe autorizarla primero, desde el correo o desde el
  modal de Compras.
- **"La compra ... fue rechazada en la aprobación"** o **"... está anulada: no se
  puede pagar"**: esa compra no se paga. Revise el motivo en el modal de Compras.
- **"Falta cuenta contable"**: el egreso mezcla compras, liquidaciones o roles con
  una línea de "Otros conceptos" que no tiene cuenta. Elíjala en la columna
  *Cuenta contable* de esa línea; si es un anticipo, pulse **Anticipo Proveedor**
  y se pone sola.
- **"value too long for type character varying(100)"** al guardar: el *Nº
  Referencia / Comprobante* de una forma de pago pasaba de 100 caracteres y el
  egreso no se guardaba. Desde la 1.24 ese campo admite 255 caracteres.
- **El valor a pagar de una factura o nota de venta sale menor de lo que debo**:
  el saldo descuenta las retenciones emitidas a ese documento. Hasta la 1.25,
  una retención **migrada** (sin enlace directo a la compra) se reconocía solo
  por el número del documento, y se restaba a **cualquier** compra con ese número
  aunque fuera de otro proveedor (p. ej. todas las `001-001-000000054`). Desde la
  1.26 solo se descuenta si además es del **mismo proveedor**.

## Historial de cambios

- **1.63** (24-12-2026) — El botón para crear una **opción de egreso** abre la ventana ya marcada como **Egreso**. Antes venía marcada como Ingreso y, si no se cambiaba, la opción no aparecía en Egresos.
- **1.62** (17-12-2026) — El asiento de un egreso que cruza una **nota de crédito de compra** (en negativo) ya no queda descuadrado por el valor de la nota («Total Debe no coincide con Total Haber»): la nota va al Haber de su Cuenta por Pagar.
- **1.61** — Columna **Cheque** en el listado, después de Beneficiario: número y banco de cada cheque del egreso, con los anulados tachados y un visto en los ya cobrados. También sale en el Excel y el PDF del listado. El número de cheque entra en la búsqueda libre, y la ventana de filtros suma **Nº de cheque** y **Banco del cheque**.
- **1.60** — Pestaña **Asiento contable** de un **egreso migrado** enlazado a su asiento del sistema anterior: el asiento ya se puede corregir y guardar (antes la pestaña lo mostraba sin dejar editarlo). Período contable cerrado lo sigue bloqueando. Ver *Corregir el asiento de un egreso migrado* en *Asiento contable*.
- **1.59** — Revisión de la Red Contable: al **aprobar** un documento *En revisión (Red)* pasa a *Registrado* con su asiento; al **rechazarlo** queda *Anulado* y libera el saldo.
- **1.58** — Estado **En revisión (Red)**: lo que registra un miembro de la Red Contable reserva el saldo, pero no tiene asiento ni cuenta en bancos, caja, cheques ni reportes hasta que se aprueba; no se puede modificar ni anular desde la empresa.

- **1.57** — En **Nómina** aparecen las quincenas registradas como novedad (*Quincena por pagar*), con la etiqueta **QUINCENA**; se pagan como un anticipo de empleado y el rol mensual descuenta lo pagado.

- **1.56** — El modal del egreso tiene la pestaña **Información** (solo
  administradores): quién lo registró, quién lo modificó por última vez y la
  línea de tiempo de sus acciones (creación, ediciones, anulación), con fecha y
  hora. Ver la guía *Pestaña Información*.

- **1.55** — La columna **Cuenta contable** de las líneas de otros conceptos ya
  se llena con la cuenta del asiento del egreso cuando la línea no la tenía
  guardada (egresos migrados o antiguos): también si el asiento es el de la
  migración o agrupó varias líneas en una sola cuenta.
- **1.54** — Egresos migrados que pagan compras o liquidaciones que no se
  migraron (la línea no tiene documento enlazado): ese pago va a la **Cuenta por
  Pagar** de Configuración Contable → Adquisiciones de Compras/Servicios, en vez
  de dejar el asiento incompleto por «concepto sin cuenta contable». Las líneas
  de otros conceptos de esos egresos toman la cuenta del concepto **Otros egresos
  (migración)**, esté activo o no. Un egreso cuyo concepto está **inactivo** lo
  muestra igual al abrirlo (marcado «inactivo»). En la pestaña **Asiento
  contable** de un egreso sin asiento, lo que falta aparece como una última línea
  con su monto y sin cuenta: solo hay que elegirla.
- **1.53** — Con una sola forma de pago ya no hace falta pulsar **+**: al
  guardar (o actualizar), la forma y el monto que quedaron en la fila de captura
  se agregan solos. Si las formas de pago no cubren el total, se abre la pestaña
  Formas de Pago y el aviso dice cuánto falta o cuánto sobra. Al quitar una
  forma de pago, el monto sugerido vuelve a mostrar lo pendiente.
- **1.52** — En **Nómina**, el rol mensual de un empleado no se ofrece ni se puede guardar mientras tenga una quincena o semana del mes sin pagar, y una quincena o semana no se ofrece ni se puede guardar si el rol mensual de ese empleado ya tiene pagos (evita el doble pago). Igual con anticipos y préstamos empresa: el rol no se paga con un anticipo sin pagar o un préstamo sin desembolsar de su período, el anticipo no se paga si su rol ya se pagó, y el préstamo no se desembolsa si alguna cuota cae en un rol ya pagado.
- **1.51** — El panel lateral con el detalle de una compra o liquidación (clic en su número dentro del egreso) muestra la **descripción completa** de cada ítem, en varias líneas, en lugar de cortarla con «…».
- **1.50** — Columna y filtro **Proyecto** en el listado (y en su PDF/Excel), y filtro Proyecto en el Reporte de Ingresos y Egresos; el campo Proyecto del modal pasa a la primera fila.
- **1.49** — Campo **Proyecto** en el modal (si la empresa tiene proyectos activos): el egreso pertenece a un proyecto, que se pone en todas las líneas de su asiento y sale en el encabezado del comprobante PDF.
- **1.48** — Al pulsar **Guardar** o **Actualizar** aparece el aviso **«Guardando egreso…»** mientras el sistema verifica el periodo, registra el egreso y su asiento y recarga el documento; antes no se veía ninguna señal hasta el mensaje final.
- **1.47** — El asiento contable del **comprobante PDF** muestra el **centro de costo** y el **proyecto** de cada línea, cuando los tiene.
- **1.46** — La pestaña **Asiento contable** de un egreso sin asiento propone las líneas de la configuración contable y permite **registrar el asiento a mano**; queda enlazado al egreso.
- **1.45** — La pregunta al guardar un egreso nuevo suma el botón **Cerrar**, que cierra el modal y vuelve al listado.
- **1.44** — El buscador de **facturas de compra pendientes** muestra también las **cuentas por pagar cargadas en Saldos Iniciales** (marcadas «SALDO INI.»), para pagarlas desde Egresos junto con las compras. Pagar, editar o anular el egreso actualiza el pendiente del saldo inicial en Saldos Iniciales y Cuentas por Pagar.
- **1.43** — El botón **Imprimir cheques** pasa a la barra del listado, junto a los botones PDF y Excel.
- **1.42** — Proveedor, empleado, forma de pago y concepto creados desde el egreso: la ventana se cierra sola y quedan seleccionados; un concepto ligado a un módulo también queda elegido; un concepto creado solo para Ingresos ya no aparece en Egresos.
- **1.41** — El buscador de **Nómina** vuelve a mostrar los roles y quincenas
  migrados del sistema anterior que tengan saldo: solo cuenta como pagado lo que
  tenga un egreso enlazado (anticipos y préstamos migrados siguen fuera). Además,
  un pago cuya forma de pago ya no exista se sigue mostrando en el egreso y en su
  PDF como «Forma de pago no disponible», en vez de desaparecer.
- **1.40** — Al guardar un egreso nuevo se pregunta *Registrar nuevo / Seguir en
  este*: la primera opción limpia el modal para el siguiente egreso sin cerrarlo.
- **1.39** — Corregido: anular un cheque se guardaba al instante y, si no se agregaba
  otra forma de pago, el egreso quedaba descubierto con la compra figurando pagada. Ahora
  la anulación se aplica al **Guardar**, junto con el pago que la reemplaza o con la baja
  de lo pagado a cada documento (la compra vuelve a quedar con saldo). Se puede deshacer
  antes de guardar.
- **1.38** — Cheques posfechados con cuenta puente (*Cheques posfechados por pagar*)
  hasta su Fecha Banco; cambiar la fecha de cobro de un cheque rehace el asiento.
- **1.37** — Corrección: al anular un egreso, su asiento contable se anula en la
  misma operación. Antes, si el asiento fallaba, el egreso quedaba anulado con el
  asiento todavía contabilizado y no se avisaba (Conciliación Bancaria lo mostraba como
  «Asiento de documento anulado»). Ahora, si el asiento no se puede anular, el egreso
  tampoco se anula y se muestra el motivo.
- **1.36** — El buscador de **Nómina** ya no muestra como pendientes los roles,
  quincenas, anticipos y préstamos empresa migrados del sistema anterior, que ya
  se pagaron allá. Antes salían con saldo cuando su pago no quedaba enlazado.
- **1.35** — Los atajos de la barra superior del modal (crear forma de pago,
  concepto, proveedor y empleado) solo aparecen si el usuario tiene permiso de crear
  en ese módulo. Lo recién creado queda seleccionado en el egreso: el proveedor o
  empleado como beneficiario, la forma de pago en su lista y el concepto general en
  *Otro concepto…* (antes el proveedor/empleado creado había que buscarlo a mano).
- **1.34** — Corrección: la cuenta elegida a mano en las líneas de *Otros conceptos* se
  perdía cuando el asiento se regeneraba sin abrir el egreso (anular un cheque,
  sincronizar asientos) y tomaba la del concepto (en un egreso que también paga
  compras, Cuentas por Pagar). Ahora el asiento usa siempre la cuenta guardada en
  cada línea. Además, en un egreso que paga compras sin asiento propio y lleva «Otros
  conceptos», el saldo de esas compras ya no se suma a la cuenta de la línea manual: va a
  la Cuenta por Pagar oficial de Adquisiciones (o la del proveedor), aunque el concepto del
  egreso sea otro. Los asientos ya generados mal se corrigen
  volviendo a guardar el egreso.
- **1.33** — En la ventana de filtros, la pestaña *Detalles* se llama ahora
  **Búsqueda por detalle**, y la ventana ya no tiene barra de desplazamiento
  vertical propia: se muestra completa.
- **1.32** — Corregido: al agregar una forma de pago, la línea (y las observaciones automáticas) guardaban el saldo que muestra la lista (`Banco Pichincha — $1,250.00`); ahora se registra solo el nombre de la forma.
- **1.31** — Los pagos bancarios por **transferencia, depósito o débito** toman como fecha de cobro la fecha de emisión del egreso; solo el cheque queda pendiente de confirmar su Fecha Banco en Conciliación Bancaria.
- **1.30** — No se puede pagar dos veces lo mismo. Corregido: los pagos de  **saldos iniciales por pagar**, **facturas de importación** y **declaraciones**  se rechazaban siempre con *"ya no tiene saldo suficiente (disponible: $0.00)"*;  ahora se valida su saldo real. Una declaración solo admite un pago vigente, y  el botón **Guardar** ya no permite un doble clic que generaba dos egresos.  Nueva sección *Cómo se evita pagar dos veces lo mismo*.
- **1.29** — Flechas **anterior / siguiente** en el encabezado del modal para
  recorrer los egresos del listado sin cerrarlo (también con **Alt + ← / →**).
  Nueva sección *Pasar al egreso anterior o al siguiente*. Si hay cambios sin
  guardar, pide confirmación antes de descartarlos.

- **1.28** — En la lista de **Imprimir cheques**, los cheques se ordenan del más
  reciente al más antiguo y se seleccionan con un clic en cualquier parte de la
  fila, no solo en la casilla.

- **1.27** — El botón **PDF** del documento pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **1.26** — El saldo pendiente de compras y liquidaciones ya no descuenta
  retenciones migradas de **otro proveedor** que tengan el mismo número de
  documento. Mismo criterio en *Cuentas por Pagar*.

- **1.25** — **Observaciones automáticas: secuencial corto y formas de pago.**
  Las facturas y las liquidaciones de compra ya no van con el número completo
  (`Pago factura de compra 002-004-000042869`) sino solo con el secuencial, sin
  establecimiento ni punto y sin ceros a la izquierda (`Pago factura de compra
  42869`); la nómina sigue con su número completo. Además, el texto ahora
  cierra con las **formas de pago** cargadas: `Pagado con EFECTIVO $50.00, BANCO
  PICHINCHA $500.00 (cheque #45)`, con el tipo de operación y la referencia
  cuando las hay. La **referencia de cada línea del asiento** sigue la misma
  regla: antes todas decían `Egreso 001-001-000000018`; ahora dicen `Egreso 18 ·
  Pago factura de compra 42869`, `Egreso 18 · Pago: BANCO PICHINCHA (cheque
  #45)`, etc. (ver *Asiento contable*). Y al **Guardar** o **Actualizar**, el
  modal ya no se cierra: se recarga con el egreso guardado para imprimirlo,
  enviarlo, imprimir cheques o revisar su asiento sin volver a abrirlo (ver *Qué
  pasa en el listado al guardar*). Mismo cambio en *Ingresos*.

- **1.24** — **El egreso ya no se pierde por un texto largo.** *Nº Referencia /
  Comprobante* pasa de 100 a **255 caracteres**, con el tope visible al escribir
  (el *Nº de cheque* admite 50). Y si el texto llega desde otro módulo —el pago
  registrado desde **Compras** manda ahí las observaciones cuando no hay nº de
  operación—, se guarda recortado en vez de rechazar el egreso entero, que era
  lo que pasaba antes con el error *value too long for type character
  varying(100)*. Mismo cambio en *Ingresos*.

- **1.23** — **Un documento está pendiente mientras le quede al menos un centavo.**
  Antes, la búsqueda de documentos por pagar descartaba los que tenían
  exactamente $0.01 de saldo, así que ese centavo no se podía pagar aunque
  *Cuentas por Pagar* lo siguiera reportando como pendiente. Ahora el criterio
  es el mismo en los dos lados: el saldo se **redondea a centavos** y el
  documento sigue pendiente mientras quede al menos uno. El redondeo importa
  porque los importes de egresos se guardan con seis decimales: sin él, un
  residuo de $0.000001 dejaría el documento "pendiente" para siempre, porque no
  hay forma de pagar menos de un centavo. Aplica a compras, liquidaciones de
  compra, roles de pago, anticipos, préstamos y décimos.


- **1.22** — **Observaciones automáticas**: al registrar un egreso,
  *Observaciones del Egreso* se llena sola con lo que se va cargando
  (`Pago factura de compra 002-004-000042869`, liquidaciones, roles y demás
  documentos de nómina, y las descripciones de "Otros conceptos"). Si el usuario
  escribe su propio texto, el sistema ya no lo cambia. Nueva sección
  *Observaciones que se completan solas*.

- **1.21** — Al guardar un egreso nuevo o editado, el listado se actualiza en la
  misma página, con la búsqueda, los filtros y el orden que tenía, y resalta la
  fila del egreso guardado con sus datos nuevos. Antes volvía siempre a la
  primera página, así que un egreso editado en otra página (o con el listado
  ordenado por otra columna) no se veía actualizado. Nueva sección *Qué pasa en
  el listado al guardar*.

- **1.20** — Al pulsar **Anticipo Proveedor**, las líneas de "Otros conceptos"
  toman la cuenta del anticipo aunque ya haya compras, liquidaciones o roles
  cargados (antes quedaban sin cuenta y el guardado la exigía). La cuenta
  propuesta es la de *Configuración Contable → Ingresos y Egresos*: antes solo se
  leía la del módulo de Opciones, así que una cuenta asignada únicamente allá no
  aparecía. También reemplaza la que otro concepto haya dejado en una línea aún en
  blanco, sin tocar las elegidas a mano. **Compra**, **Liquidación** y **Nómina**
  ya no proponen su cuenta de cartera en esas líneas, y un concepto creado desde
  el propio modal propone su cuenta sin recargar la página.

- **1.19** — El cuadro encuentra el egreso escribiendo su número completo `001-001-000000001`, aunque el
  documento tenga el número guardado sin la serie o con el secuencial sin los ceros de
  la izquierda (pasa en registros antiguos y migrados): el listado lo arma a partir de
  la serie y el secuencial.

- **1.18** — El cuadro de búsqueda del listado queda para lo que se ve en la tabla:
  número, serie, secuencial, fecha, sujeto, observaciones y monto. Los **números de los
  documentos pagados** pasan a la pestaña *Detalles* del modal de filtros, que además
  muestra qué línea coincidió; la **identificación del proveedor o empleado** y el
  **usuario que registró** se consultan en sus filtros. Antes el egreso aparecía en la
  lista sin que se viera el motivo.

- **1.17** — La lista de **formas de pago** respeta el **Orden** definido en
  *Formas de cobro y pago* (antes era siempre alfabética) y muestra el saldo solo
  de las formas que tienen marcado **Mostrar saldo**. Sin configurar nada, se ve
  igual que antes.

- **1.16** — **No se pagan compras pendientes de aprobación, rechazadas ni
  anuladas.** El buscador de documentos pendientes ya no las ofrece, y guardar un
  egreso que las incluya se rechaza con un aviso claro, también desde Cuentas por
  Pagar. Antes el módulo Egresos permitía pagarlas. Nueva sección *Compras que no
  se pueden pagar*.

- **1.15** — **Búsqueda del listado más rápida**: el conteo y la página salen
  de una sola consulta y el tipo de cada egreso (según sus documentos pagados) se calcula solo para los 20 visibles. Las fechas y los montos solo se comparan
  cuando lo escrito tiene números, así que buscar un nombre o un producto responde
  antes. Si se sigue escribiendo, la búsqueda anterior se cancela. Los resultados
  son los mismos que antes.
- **1.14** — Corregido: sin **acceso total**, el listado mostraba los egresos de
  toda la empresa, aunque esta guía (sección *Permisos*) ya decía que cada usuario
  ve solo los que registró. Ahora el listado, la búsqueda y la exportación a PDF
  y Excel muestran únicamente los egresos creados por el usuario. Con acceso total
  (y el superadministrador) se sigue viendo toda la empresa.
- **1.13** — Nuevo buscador del listado: el cuadro ya no despliega sugerencias;
  lo que se escribe se busca en las columnas del egreso (incluidos el RUC del
  beneficiario, el usuario y los números de los documentos pagados), salvo Tipo
  y Estado. Los filtros pasan a una **ventana propia** (botón del embudo, se
  aplican con *Aplicar*) con dos pestañas: **Egreso** (filtros por campo, con
  criterios nuevos: tipo de egreso como lista, concepto, con/sin asiento,
  usuario, tipo de beneficiario, beneficiario y RUC) y **Detalles**, un cuadro
  de **búsqueda libre dentro de los egresos** (documentos pagados y formas de
  pago, incluidos cheques) que dice a qué egreso pertenece cada coincidencia.
  Corregido el filtro de estado, que ofrecía "Aprobado", un valor que los
  egresos no usan. Nueva sección *Buscar y filtrar el listado*.
- **1.12** — Al abrir un egreso guardado con una **serie que ya no se usa para
  emitir** (por ejemplo, migrados con `001-001` cuando la empresa ya trabaja con
  `001-101`, o un punto de emisión desactivado), el campo *Serie* mostraba en
  blanco; ahora muestra la serie original del documento.
- **1.11** — **Edición completa** de un egreso guardado, sea cual sea su tipo:
  además de fecha y formas de pago, ahora se pueden quitar o agregar documentos
  pagados, cambiar sus montos, el beneficiario, las observaciones y las líneas
  de "Otros conceptos" (antes, los egresos ligados a Compra, Liquidación o
  Nómina solo permitían tocar la fecha y las formas de pago). La única puerta
  es el **periodo contable**: si está cerrado, el modal abre en **solo lectura**
  con la etiqueta *PERIODO CERRADO* y un aviso del motivo, sin botones
  Actualizar ni Anular. Nueva sección *Editar un egreso ya guardado*.
- **1.10** — El listado se puede **ordenar por hasta tres columnas a la vez**:
  Shift+clic en el título de la segunda columna la encadena a la primera (por
  ejemplo *Beneficiario* y, dentro de cada uno, la *Fecha*). Cada encabezado
  activo muestra un número con su prioridad. El orden se guarda por usuario y se
  respeta al exportar a PDF y Excel. Nueva sección *Ordenar el listado*.
- **1.9** — El número del documento puede numerarse **por fecha de emisión**,
  reiniciando el correlativo cada año o cada mes (`202600017`, `202609017`). Se
  activa por punto de emisión en **Empresa → Secuenciales**; por defecto sigue
  siendo el correlativo corrido de siempre.

- **1.9** — Corregido un caso en que el número seguía repitiéndose pese a la
  corrección anterior: los egresos creados **automáticamente** (pago desde una
  compra, pago de declaraciones) guardaban el secuencial sin los ceros a la
  izquierda, y la validación que impide repetir un número compara el texto, así
  que `16` y `000000016` pasaban como si fueran distintos. Ahora el formato lo
  fija el sistema al escribir, venga el egreso del formulario o de un pago
  automático.
- **1.8** — Se documenta cómo se asigna el **número del documento**: la serie
  y el secuencial definitivos los pone el sistema al guardar, no al abrir el
  formulario, así que dos egresos creados a la vez ya no pueden salir con el
  mismo número.

- **1.7** — La fila del pago con cheque ahora indica siempre su estado:
  "Cobrado el DD-MM-AAAA" (con la fecha real del banco) o "No cobrado". Además,
  ese estado ya se reconoce en empresas sin contabilidad: antes nunca aparecía
  en cuentas bancarias sin cuenta contable, así que el sistema seguía dejando
  editarle la fecha o anular un cheque que el banco ya había pagado.
- **1.6** — La columna "Tipo" del listado muestra el tipo real del documento
  (Rol de Pago, Décimo Cuarto, Décimo Tercero, Préstamo...) en vez de repetir
  siempre el nombre del botón de concepto usado (p. ej. todo lo pagado desde
  "Nómina" salía como "Rol de Pago" aunque fuera un décimo o un préstamo).
- **1.5** — Los botones de concepto ligados a documento (Compra, Liquidación,
  Nómina) solo se muestran si hay algún pendiente de ese tipo en la empresa.
  Se quitó el botón "Agregar documentos" (redundante con los botones de
  concepto de la barra superior).
- **1.4** — Los conceptos del egreso (Compra, Liquidación, Nómina, Otros
  conceptos...) dejan de ser excluyentes: se pueden combinar en un mismo
  egreso (p. ej. una factura de compra + un gasto sin factura). Exige cuenta
  contable explícita en las líneas manuales cuando se mezclan con un
  documento de módulo.
- **1.3** — Anular un cheque puntual sin anular el egreso: queda como
  historial visible, deja de contarse en el total y se puede cubrir con otra
  forma de pago desde el mismo modal.
- **1.2** — Botón para exportar el comprobante a Excel, junto al de PDF, en la
  barra de acciones superior del modal.
- **1.1** — Configurar impresión de cheque por banco desde la fila de pago y el
  modal de impresión en lote (abre el diseñador visual, crea la plantilla del
  banco si no existe).
- **1.0** — Versión inicial.
