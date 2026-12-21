---
titulo: Ingresos
resumen: Registro del dinero que entra: cobros de facturas, anticipos y otros ingresos, con su asiento contable.
categoria: Tesorería
ruta_modulo: modulos/ingresos
tipo: modulo
visibilidad: todos
etiquetas: ingresos, columna cheque, numero de cheque en el listado, ver cheque del ingreso, cheque recibido, banco del cheque, cheque protestado, cheque cobrado, filtrar por banco, saldo a favor pasado a anticipo, traslado a anticipo, ingreso que no se puede modificar, cobrar factura de reembolso, cobro de reembolso, no aparece factura de reembolso, concepto facturas de reembolso, proyecto, filtrar por proyecto, columna proyecto, ingresos de un proyecto, ingreso de un proyecto, obra, asignar proyecto, ingreso por proyecto, proyecto en el pdf, documentos pendientes, no coincide con cuentas por cobrar, solo mis documentos, vendedor, acceso total, cobro, cobrar, buscar ingreso, buscador, filtros, filtrar ingresos, filtrar por forma de cobro, buscar por factura cobrada, buscar por cheque, buscar por transferencia, filtro de fechas, chips, editar ingreso, modificar ingreso, corregir ingreso, cambiar monto cobrado, quitar factura del ingreso, periodo cerrado, solo lectura, no deja editar, no puedo modificar, ordenar por dos columnas, ordenar por recibi de y fecha, recibo, dinero que entra, anticipo, deposito, efectivo, transferencia, caja, excel, exportar, combinar conceptos, mezclar conceptos, otros conceptos, varios documentos, cobro sin factura, tipo real, tipo de ingreso, numero de ingreso, serie, secuencial, numero repetido, numero duplicado, numeracion por fecha, numero con el año, reiniciar numeracion, reinicio anual, reinicio mensual, correlativo por año, correlativo por mes, modo de numeracion, orden de formas de cobro, saldo de la forma de cobro, saldo disponible, ocultar saldo, aparecen documentos que no busque, resultados que no corresponden, buscar por numero de documento cobrado, cuenta del anticipo, anticipo sin cuenta, cuenta contable del concepto, cuenta por defecto, falta cuenta contable, cobrar factura y dejar anticipo, excedente como anticipo, listado no se actualiza, no aparece el ingreso guardado, no se ve el cambio, vuelve a la primera pagina, se pierde la pagina, refrescar listado, recargar tabla, fila resaltada, observaciones automaticas, observaciones se llenan solas, observaciones se completan solas, glosa del ingreso, concepto del comprobante, descripcion del cobro, cobro factura de venta, falta un centavo, centavo pendiente, no puedo cobrar el centavo, diferencia de un centavo, saldo de 0.01, queda un centavo, referencia muy larga, glosa larga, no guarda el ingreso, no se guarda el cobro, error al guardar ingreso, value too long, texto demasiado largo, se corta la referencia, limite de caracteres, imprimir, impresora, doble clic, ingreso duplicado, cobro duplicado, cobrar dos veces, doble cobro, ya no tiene saldo suficiente, crear cliente desde el ingreso, nuevo cliente, registrar cliente, crear forma de cobro, crear concepto, no aparece el boton de crear cliente, falta el boton nuevo cliente, ingreso anulado con asiento vivo, asiento sigue contabilizado, no se anulo el asiento, asiento de documento anulado, no se pudo anular el asiento contable del ingreso, eliminar ingreso, registrar otro ingreso, guardar y nuevo, guardar y crear otro, seguir en este, varios ingresos seguidos, no cerrar el modal, continuar registrando, no pasa nada al guardar, se queda pensando, tarda en guardar, guardando, demora al guardar, no muestra mensaje al guardar, boton mas, boton agregar forma de cobro, olvide agregar la forma de cobro, la suma de cobros no coincide, descuadre, faltan por asignar, forma de cobro no se agrego, en revision, en revisión red, red contable, ingreso en revision, no puedo anular, no deja modificar, lo registro la red, ingreso migrado, asiento migrado, corregir asiento migrado, no deja modificar el asiento
version: 3.35
orden: 10
estado: activo
---

El módulo de **Ingresos** registra todo el dinero que entra a la empresa: el
cobro de una factura, un anticipo de cliente o cualquier otro ingreso. Cada
ingreso genera su asiento contable y, cuando cobra documentos, reduce las cuentas
por cobrar.

## Las tres partes de un ingreso

Un ingreso siempre tiene tres partes y **las tres deben cuadrar entre sí**:

1. **Cabecera**: fecha, secuencial, tipo de ingreso y de quién se recibe.
2. **Detalle**: qué se está cobrando (documentos pendientes o conceptos libres).
3. **Formas de cobro**: cómo entró el dinero (efectivo, transferencia, cheque…).

La suma del detalle y la suma de las formas de cobro deben ser **iguales al total
del ingreso**. Si no cuadran, el sistema no deja guardar y dice exactamente qué
suma no coincide.

## Cómo se registra un cobro

1. Pulse **Nuevo**.
2. Revise la fecha y el secuencial (se propone el siguiente).
3. Elija el **tipo de ingreso** y complete **Recibo de** (de quién viene el dinero).
4. En el detalle, busque los **documentos pendientes** del cliente y marque los
   que está cobrando, total o parcialmente.
5. En la pestaña **Formas de Cobro**, indique cómo entró el dinero. Puede combinar varias.
6. Guarde.

Si es un ingreso que no cobra ninguna factura, elija el **concepto** que
corresponda en lugar de documentos pendientes.

### Una sola forma de cobro: no hace falta el botón +

El **Monto** de la fila de captura se llena solo con lo que falta cobrar. Si el
dinero entró por **una sola forma**, basta con elegirla (o tenerla marcada como
favorita con la estrella) y pulsar **Guardar**: el sistema la agrega sola a la
lista, como si hubiera pulsado **+**. Si es un cheque, igual debe llenar su
número y fecha de cobro.

El botón **+** solo hace falta cuando se cobra con **varias formas** (p. ej.
parte en efectivo y parte por transferencia): agregue las primeras con **+**; la
última puede quedar en la fila de captura y se toma sola al guardar.

Si aun así las formas de cobro no cubren el total, el sistema abre la pestaña
**Formas de Cobro** y dice cuánto falta (o cuánto sobra).

La lista de **formas de cobro** sigue el **Orden** configurado en
[Formas de cobro y pago](formas-cobros-pagos.md) (las que no tienen orden van al
final, por nombre), y el saldo de cada forma se ve junto a su nombre solo si allí
tiene marcado **Mostrar saldo**.

*Referencia / Glosa General* admite hasta **255 caracteres** y *Nº de cheque*
hasta **50**. Para un detalle más largo del cobro use **Observaciones
Generales**, que no tiene tope.

**Fecha de cobro en cuentas bancarias.** Si el cobro entra por **transferencia
o depósito**, su fecha de cobro es la **fecha de emisión** del ingreso: se pone
sola y no queda pendiente. Solo el **cheque** lleva su propia fecha de cobro (la
que trae girada) y queda pendiente hasta que se registre su **Fecha Banco** en
[Conciliación bancaria](control-bancario.md).

## Combinar varios conceptos en un mismo ingreso

Un ingreso puede cobrar **a la vez** una factura de venta, un recibo de venta
y/o "Otros conceptos" (dinero recibido sin documento) — no hace falta un
ingreso separado por cada tipo. Los botones de concepto de la barra superior
ya no son excluyentes: cada uno **agrega** documentos a lo ya cargado, en vez
de reemplazarlo.

- **"Documentos"** y **"Otros conceptos"** se muestran siempre juntos: use el
  buscador de documentos pendientes para las facturas/recibos, y el botón
  **"+ Agregar línea"** de "Otros conceptos" para el resto.
- **Cuenta contable obligatoria por línea manual cuando se mezcla**: si el
  ingreso combina un documento de módulo con líneas de "Otros conceptos", cada
  línea manual debe traer su propia cuenta contable (buscador integrado en esa
  misma cuadrícula). Sin eso, el sistema no sabe si ese ingreso es parte de la
  cartera del documento (p. ej. Cuentas por Cobrar de la factura) o una cuenta
  totalmente distinta, así que lo exige explícito antes de guardar.
- El total del ingreso es la suma de **ambos bloques**.

### Botones que solo aparecen si hay algo que cobrar

Los botones de concepto ligados a un documento (**Factura de venta**,
**Recibo de venta**, **Factura de reembolso**) solo se muestran si la empresa
tiene al menos un documento pendiente de ese tipo. Si no hay ninguna factura,
recibo o reembolso pendiente, el botón correspondiente no aparece.

La revisión se repite **cada vez que se abre un ingreso nuevo** (también con
*Registrar nuevo*): si se acaba de cobrar la última factura de reembolso
pendiente, el botón desaparece; si se autoriza una nueva, aparece, sin recargar
la página. Un concepto de este tipo creado desde el propio ingreso tampoco
muestra su botón hasta que haya algo que cobrar.

Además, el botón necesita su **concepto** en *Opciones de Ingreso/Egreso*. Las
empresas nuevas lo traen creado («Facturas ventas», «Recibos de venta»,
«Facturas de reembolso»). Una **factura de reembolso** solo se puede cobrar
cuando ya está **autorizada** por el SRI.

Los demás conceptos (los que no dependen de buscar un documento, como
**Anticipo Cliente**, o cualquiera del desplegable "Otro concepto…")
**siempre se muestran**, sin importar si hay pendientes o no.

### La columna "Tipo" del listado muestra el tipo real, no el botón usado

La columna **Tipo** del listado muestra el tipo **real** de lo que
efectivamente se cobró (Factura de Venta, Recibo de Venta, Factura de
Reembolso), calculado a partir de los documentos del detalle — no el botón de
concepto que se usó para armarlo. Si el ingreso combina más de un tipo (ver
"Combinar varios conceptos" arriba), la columna los junta con `+`. Si es un
concepto sin documento (Anticipo Cliente, Préstamos…), muestra directamente el
nombre del concepto elegido.

## Cuenta contable de las líneas de "Otros conceptos"

Cada línea de "Otros conceptos" lleva su cuenta contable, y el sistema la propone
sola a partir del **concepto** que se pulsa: es la cuenta que ese concepto tiene
en *Configuración Contable → Ingresos y Egresos* (la misma que se ve en
*Opciones de Ingreso/Egreso* y la que usa el asiento).

- **Anticipo Cliente** pone su cuenta aunque ya haya facturas o recibos
  cargados: así se cobra una factura y el excedente queda como anticipo en la
  misma operación, sin buscar la cuenta a mano. Si no queda ninguna línea, el
  botón agrega una.
- La cuenta propuesta llega a las líneas que no tienen cuenta y a las que siguen
  en blanco (sin descripción ni monto). **Nunca cambia** una cuenta elegida a
  mano en el buscador, ni la de una línea ya escrita con otro concepto.
- **Factura de venta** y **Recibo de venta** no proponen cuenta: la suya es
  Cuentas por Cobrar, que el asiento toma del propio documento. Con documentos
  ya cargados tampoco la propone **Factura de reembolso**. En esos casos, la
  línea sin documento necesita que se elija la cuenta.
- Si un concepto no propone ninguna cuenta, revise que la tenga asignada en
  *Configuración Contable → Ingresos y Egresos*.
- La cuenta elegida en cada línea **queda guardada con la línea** y es la que usa
  el asiento siempre, también cuando el asiento se vuelve a generar sin abrir el
  ingreso (al sincronizar los asientos desde Estados Financieros). Líneas
  distintas con la misma cuenta se suman en una sola línea del asiento.

## Observaciones que se completan solas

Mientras arma un ingreso **nuevo**, el campo **Observaciones Generales** se va
llenando solo con lo que se carga en el detalle, sin escribir nada:

| Lo que se carga | Texto en Observaciones |
|-----------------|------------------------|
| Una factura de venta | `Cobro factura de venta 1` |
| Varias facturas de venta | `Cobro facturas de venta 1, 2` |
| Una factura y un recibo | `Cobro factura de venta 1; recibo de venta 4` |
| Una factura de reembolso | `Cobro factura de reembolso 001-001-000000009` |
| Un saldo inicial | `Cobro saldo inicial` y el número del documento |
| Una línea de "Otros conceptos" | Su descripción, tal como se escribe |
| Las formas de cobro | `Cobrado con EFECTIVO $50.00, BANCO PICHINCHA $100.00 (transferencia ref. 4455), BANCO GUAYAQUIL $30.00 (cheque #123)` |

- Las **facturas y los recibos de venta** van solo con su **secuencial**, sin
  establecimiento ni punto de emisión y sin los ceros de la izquierda: la
  factura `001-001-000000123` aparece como `123`. Las facturas de reembolso y
  los saldos iniciales conservan su número completo.
- Las **formas de cobro** van al final, después de "Cobrado con": cada una con
  su nombre y su monto y, entre paréntesis, el tipo de operación bancaria
  (transferencia, depósito o el número de cheque) y la referencia si se
  escribió una. Si quita una forma de cobro, sale del texto.

- Si quita un documento, lo desmarca o deja su monto en cero, sale del texto:
  ya no se va a cobrar.
- **Si escribe su propio texto, ese manda**: desde ese momento el campo no se
  vuelve a tocar, aunque agregue o quite documentos. Si lo borra por completo,
  se vuelve a llenar solo con el siguiente documento o línea que cargue.
- Al **editar** un ingreso guardado, las observaciones siguen actualizándose
  solas únicamente si son el texto automático tal cual. Un texto escrito a mano,
  o un ingreso antiguo sin observaciones, no se cambia.

Es el texto que se ve en la columna *Observaciones* del listado y como
*Concepto* en el comprobante PDF y Excel.

## Campos obligatorios

| Campo | Regla |
|-------|-------|
| Fecha de emisión | Obligatoria |
| Secuencial | Obligatorio |
| Tipo de ingreso | Obligatorio |
| Recibo de | Obligatorio |
| Concepto | Obligatorio cuando es "otros ingresos" |
| Detalle | Al menos una línea, con monto mayor a cero |
| Formas de cobro | Al menos una, con monto mayor a cero |
| Total | Mayor a cero |

## Editar un ingreso ya guardado

Al abrir un ingreso desde el listado, el modal se titula **Editar Ingreso** y
permite corregir prácticamente todo, sea cual sea su tipo (cobro de factura,
recibo de venta, reembolso, anticipo u otro concepto):

- La **fecha de emisión** y el campo **Recibo de**.
- Las **observaciones** (ver *Observaciones que se completan solas*).
- Los **documentos cobrados**: quitar uno, cambiar el monto cobrado o agregar
  otro documento pendiente del mismo tipo (el botón del concepto activo en la
  barra superior vuelve a abrir el buscador). Al editar, el buscador y los
  saldos ya descuentan lo que este mismo ingreso cobraba, así que el saldo
  disponible es el real.
- Las líneas de **Otros conceptos**, con su cuenta contable.
- Las **formas de cobro**.

Lo único que no cambia es la **identidad del documento**: la serie, el
secuencial y el concepto de cabecera (el que define el tipo del ingreso y su
asiento). Si el concepto está mal, anule el ingreso y registre uno nuevo.

Al pulsar **Actualizar** el sistema vuelve a validar el cuadre, el saldo real de
cada documento (por si otro ingreso lo cobró mientras tanto), el periodo
contable y regenera el asiento contable con los datos nuevos. El cambio queda en
el historial de auditoría con los datos anteriores y los nuevos.

## Qué pasa en el listado al guardar

Mientras se guarda aparece el aviso **«Guardando ingreso…»** (o **«Actualizando ingreso…»**) con una rueda de carga mientras el sistema
verifica el periodo, registra el ingreso y su asiento y vuelve a abrir el
documento. No cierre la ventana mientras se muestra; el aviso desaparece solo cuando sale el
mensaje de guardado o el de error.

Al pulsar **Guardar** (ingreso nuevo) o **Actualizar** (ingreso editado), el
modal **no se cierra**: se recarga en el mismo lugar con el ingreso ya guardado
—el número asignado, los botones de PDF y correo y la pestaña *Asiento*— para
seguir trabajando sobre él (imprimirlo, enviarlo, revisar el asiento). Se cierra
solo con la X o con Cancelar. Mientras tanto, el listado de atrás se actualiza
**sin moverse de donde estaba**: sigue en la misma página, con el mismo texto de
búsqueda, los mismos filtros y el mismo orden. La fila del ingreso guardado se
resalta en verde unos segundos, ya con los datos nuevos (fecha, Recibo de,
observaciones, monto y tipo).

Si ese ingreso no cae en la página que se está viendo —por ejemplo, uno nuevo
mientras se ve la página 3, o uno que ya no cumple el filtro activo—, se muestra
igual arriba de todo para que se vea qué se guardó. Al buscar, filtrar o cambiar
de página vuelve a su lugar.

### Registrar varios ingresos seguidos

Al guardar un ingreso **nuevo**, en cuanto queda registrado aparece la pregunta
*"¿Desea registrar un nuevo ingreso o seguir en este?"* con tres opciones:

- **Registrar nuevo**: el mismo modal se limpia y queda listo para el siguiente
  ingreso (fecha de hoy, serie y favoritos del usuario ya puestos), sin cerrarlo
  ni volver a pulsar *Nuevo*. Útil cuando se registran muchos cobros de corrido.
- **Seguir en este**: el modal se queda con el ingreso recién guardado para
  imprimirlo, enviarlo por correo o revisar su asiento.
- **Cerrar**: cierra el modal y vuelve al listado, donde ya aparece el ingreso.

La pregunta solo sale al **crear**; al pulsar *Actualizar* sobre un ingreso ya
existente no aparece. El ingreso guardado ya está en el listado antes de elegir,
así que ninguna de las dos opciones lo deshace.

## El periodo contable manda

No se puede **registrar, modificar ni anular** un ingreso si su periodo contable
está cerrado. El sistema lo comprueba en las tres operaciones, y en la
modificación valida tanto el periodo original como el nuevo si se cambia la
fecha.

Cuando el periodo de la fecha del ingreso ya está cerrado, el modal **abre en
solo lectura**: muestra la etiqueta **PERIODO CERRADO** junto al número y un
aviso amarillo con el motivo, todos los campos quedan bloqueados y no aparecen
los botones **Actualizar** ni **Anular**. Así el bloqueo se ve al abrir, y no
recién al intentar guardar.

Si necesita corregir un ingreso de un periodo cerrado, hay que reabrir el periodo
desde Periodos Contables (con el criterio del contador) o registrar el ajuste en
un periodo abierto.

## Anular, no eliminar

Un ingreso registrado **se anula**, no se borra. Al anularlo:

- Se libera el saldo de los documentos que había cobrado.
- Se anula su asiento contable, en la misma operación: si el asiento no se puede
  anular (por ejemplo, porque su fecha cae en un período contable cerrado), el
  ingreso **tampoco** se anula y el sistema muestra el motivo. Nunca queda un
  ingreso anulado con su asiento vivo. Lo mismo vale al **eliminar** un ingreso.

**Caso especial — pagos con tarjeta**: si el ingreso vino de un cobro con
tarjeta, no se puede anular desde aquí. Primero hay que **reversar el pago desde
la factura, en la pestaña Pagos**; al hacerlo, el ingreso se anula solo. El
sistema lo avisa con ese mensaje si lo intenta al revés.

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

## Proyecto del ingreso

Si la empresa tiene al menos un **proyecto activo** (Contabilidad → Proyectos), el
modal muestra el campo **Proyecto** en la primera fila, a continuación de **Recibo
de**. Si no tiene ninguno, el campo no aparece y el ingreso se registra como siempre.

- Cada ingreso pertenece a **un solo proyecto**. Se elige en la cabecera y no
  hace falta tocar el asiento.
- Al generarse el asiento contable, el proyecto se pone en **todas sus líneas**
  (cuentas del concepto, documentos cobrados y banco o caja). Así el ingreso aparece
  en la pestaña **Documentos** del proyecto, y su gasto o ingreso cuenta en la
  pestaña **Avance**.
- Si se cambia o se quita el proyecto al editar el ingreso, el asiento se regenera
  con el nuevo valor.
- El nombre del proyecto sale en el **comprobante PDF**, en el recuadro de datos
  del encabezado (línea **Proyecto**). En las plantillas PDF personalizadas está la
  variable `{cc_proyecto}`.
- La estrella junto al campo deja un proyecto como favorito para los ingresos nuevos.
- En el **listado**, la columna **Proyecto** (se puede ocultar y ordenar como las
  demás) y el filtro **Proyecto** del embudo, que incluye también los proyectos ya
  cerrados. En el buscador, `proyecto:obra` busca por nombre y el texto libre
  también encuentra el nombre del proyecto. El PDF y el Excel del listado traen la
  columna. Todo esto aparece solo si la empresa tiene proyectos activos.
- En el **Reporte de Ingresos y Egresos** se pueden filtrar los ingresos de un proyecto.
- Solo se pueden elegir proyectos activos. Un ingreso que ya tenía un proyecto que
  después se cerró lo conserva al editarlo.
- Si el asiento fue **corregido a mano** desde la pestaña *Asiento contable*, el
  sistema ya no lo regenera: cambiar el proyecto del ingreso no lo actualiza hasta
  pulsar **Restaurar automático** en esa pestaña.
- Pagar una compra o cobrar una factura desde aquí no carga el costo o la venta al
  proyecto: eso está en el asiento de la compra o de la factura. Para que cuente
  en *Ejecutado*, el proyecto se asigna en el documento original.

## Asiento contable

Cada ingreso genera su asiento automáticamente según la configuración contable de
la empresa. Al modificarlo, el asiento se regenera; al anularlo, se anula.

Las líneas de "Otros conceptos" van al asiento con la cuenta de cada línea: la
que propone el concepto o la que se elija a mano (ver *Cuenta contable de las
líneas de "Otros conceptos"*).

**Referencia de cada línea.** Cada línea del asiento lleva como referencia el
ingreso, con solo su secuencial, y lo que esa línea representa, con el mismo
detalle que las *Observaciones que se completan solas*:

| Línea | Referencia |
|-------|------------|
| Forma de cobro (banco / caja) | `Ingreso 8 · Cobro: BANCO PICHINCHA (transferencia ref. 4455)` o `… (cheque #123)` |
| Cartera cancelada | `Ingreso 8 · Cobro facturas de venta 1, 2; recibo de venta 4` |
| Factura de reembolso cobrada | `Ingreso 8 · Cobro factura de reembolso 001-001-000000009` |
| Línea de "Otros conceptos" | `Ingreso 8 · ` y la descripción de la línea |

Es lo que se ve en la pestaña *Asiento* del ingreso, en el modal del Libro
Diario y en la columna *Documento Ref.* de Mayores. Los asientos ya generados
conservan su referencia anterior (`Ingreso 001-101-000000008`) hasta que el
ingreso se vuelva a guardar o se regenere el asiento.

**Cobro de facturas de venta, recibos y facturas de reembolso.** La línea del
Haber no usa la cuenta del concepto: cancela la **misma Cuenta por Cobrar** que
el documento cobrado cargó en su propio asiento. Si el documento aún no tiene
asiento, usa la Cuenta por Cobrar de Configuración Contable: *Ventas con
Factura*, *Recibos de Venta* o, para la factura de reembolso, *Factura de
Reembolso → Cuentas por Cobrar Cliente* (y si esa no está puesta, la de Ventas
con Factura). Por eso esos conceptos no tienen cuenta propia en *Opciones de
Ingreso/Egreso*.

**Registrar el asiento a mano.** Si el ingreso no tiene asiento (por ejemplo, un ingreso
migrado que el sistema anterior nunca contabilizó, o uno al que le faltó una
cuenta en la configuración contable), la pestaña *Asiento contable* propone las
líneas que arman las reglas contables y deja completarlas o corregirlas. Al pulsar
**Guardar asiento**, el asiento queda enlazado al ingreso, marcado como editado a mano
(el sistema ya no lo regenera) y deja de aparecer en el aviso de asientos
pendientes. Si las reglas no alcanzan a armarlo, la pestaña dice qué falta y
cuánto le falta al Debe o al Haber.

- Hace falta permiso de **modificar** en este módulo y de **ver y modificar**
  Asientos Contables.
- El asiento debe cuadrar (Debe = Haber). Si no refleja el valor del ingreso, el
  sistema avisa y deja guardarlo de todos modos; la confirmación queda en la
  auditoría.
- No se permite si el ingreso está anulado, si su fecha está en un período contable
  cerrado o si ya está enlazado a su asiento del sistema anterior.

**Corregir el asiento de un ingreso migrado.** Un ingreso que vino de la **migración** y
ya está enlazado a su asiento del sistema anterior muestra ese asiento en la pestaña
*Asiento contable* y se puede corregir allí con **Guardar asiento**, siempre que la fecha
del asiento (la actual y la nueva) no esté en un **período contable cerrado**. Aplican las
mismas reglas: debe cuadrar, se avisa si no refleja el valor del ingreso y el cambio queda
en la auditoría. Guardar el ingreso no regenera ese asiento.

## Columna Cheque del listado

El listado tiene la columna **Cheque**, junto a *Recibo de*, con el número de cada
cheque recibido en el ingreso y el banco, por ejemplo *N° 001234 · PICHINCHA*.

> El banco que se ve es el de la **forma de cobro**: la cuenta de la empresa donde
> se deposita el cheque. El sistema no registra el banco del cliente que giró el
> cheque.

- **Dos cheques** se ven uno debajo del otro. Con **tres o más** se ve el
  primero y una etiqueta **+N**; al pasar el mouse sobre ella aparece la lista
  completa.
- Un **cheque protestado** (devuelto por el banco) se ve en gris y tachado; al
  pasar el mouse muestra el motivo del protesto.
- Un **cheque ya cobrado** (con *Fecha Banco* en Control Bancario) lleva un
  visto verde; al pasar el mouse muestra la fecha en que el banco lo acreditó.
- Si el ingreso no tiene cheques (efectivo, transferencia), la celda muestra
  **—**.

La columna no se puede ordenar, porque un ingreso puede tener varios cheques. Se
puede ocultar desde el botón de columnas, como las demás. Para buscar, escriba
el número en el cuadro de búsqueda o use los filtros **Nº de cheque** y **Banco
donde se deposita** de la ventana de filtros. En el Excel y el PDF del listado
sale como *001234 (PICHINCHA); 000871 (PRODUBANCO, protestado)*.

## Cheques posfechados

Si la empresa configuró la cuenta **Cheques posfechados por cobrar** (Configuración
Contable → Cobros y Pagos), un cheque con fecha posterior a la del ingreso va a esa
cuenta y no a Bancos; pasa a Bancos cuando se registra su **Fecha Banco** en Conciliación
Bancaria. Mientras ese cheque tenga Fecha Banco, el ingreso no se puede editar (quite
antes la fecha); anularlo anula también el asiento de cobro. Si el banco devuelve el
cheque, se registra el **protesto** desde Conciliación Bancaria y el ingreso se anula. Ver
[Cheques posfechados en la contabilidad](../guias/cheques-posfechados.md).

## Buscar y filtrar el listado

Arriba de la tabla hay dos piezas: el botón **Filtros** y el cuadro de búsqueda.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en las columnas del ingreso: número, serie,
secuencial, fecha, "Recibo de" (sea el texto escrito, el cliente o el concepto),
observaciones, monto y número de cheque. Puede escribir varias palabras en cualquier orden
(`perez mayo`) y no importan mayúsculas ni tildes. Para limpiar, borre el texto o
pulse Escape en el cuadro.

**Lo que NO entra en la búsqueda libre, y dónde buscarlo.** El cuadro devuelve
solo ingresos donde se vea por qué coinciden; el resto se consulta en la ventana
de filtros:

| Dato | Dónde se busca |
|------|----------------|
| N° de las facturas o recibos cobrados | Pestaña *Búsqueda por detalle* |
| Identificación / RUC del cliente | Pestaña *Ingreso* → **RUC / cédula** |
| Usuario que registró | Pestaña *Ingreso* |
| Tipo y Estado | Pestaña *Ingreso* |

La pestaña *Búsqueda por detalle* busca dentro de los ingresos —documentos cobrados, su
descripción, montos y cuenta contable, y también las formas de cobro con su
referencia, cheque y operación bancaria— y muestra **qué línea coincidió**,
mientras que desde el cuadro el ingreso aparecía sin que se viera el motivo.
Mientras busca, aparece un **círculo girando** al final del cuadro; cuando desaparece, el listado ya muestra el resultado. Mientras tanto la tabla se ve atenuada, también al cambiar de página o de orden.

**Filtros.** Pulse **Filtros** para abrir la ventana con todos los criterios,
repartidos en dos pestañas. Llene los que necesite y pulse **Aplicar**; nada
se aplica hasta ese momento, así que puede combinar varios sin que la tabla se
recargue a cada paso. Cada pestaña muestra cuántos filtros suyos están activos.

**Pestaña Ingreso** (datos de la cabecera):

| Bloque | Filtros |
|--------|---------|
| Documento | Fecha de emisión (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), estado, tipo de ingreso, serie, Nº de ingreso, secuencial, monto (mínimo y máximo), concepto de ingreso, con o sin asiento contable, usuario que registró |
| Tercero | Recibo de, cliente, RUC / cédula, observaciones |
| Cheque | Nº de cheque (`cheque:001234`) y banco donde se deposita (`banco:pichincha`) |

**Pestaña Búsqueda por detalle** (lo que hay dentro del ingreso). Es un único cuadro,
**Buscar libremente dentro de los ingresos**: escriba un número de factura o
recibo, una descripción, una cuenta contable, una forma de cobro, una
referencia, un número de cheque, una operación bancaria o un monto, y aparece
la lista de **cada línea o pago que coincide** con el ingreso al que pertenece
(número, fecha, "Recibo de" y estado). Un clic en la fila deja el listado
mostrando solo ese ingreso; el ícono de la derecha lo abre directamente. Por
ejemplo, *transferencia* lista todos los pagos por transferencia y en qué
ingreso están, y *001-001-000000011* muestra en qué ingreso se cobró esa
factura.

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**, delante del texto que escribe. La **×** de la etiqueta quita solo
ese filtro, y con el cuadro vacío la tecla **Retroceso** quita el último. Pulsar
la etiqueta vuelve a abrir la ventana para ajustarla. El botón del embudo
muestra cuántos hay activos, y el botón **Limpiar filtros** de la ventana los
borra todos de una vez.

La búsqueda libre y los filtros se combinan entre sí, y los botones **PDF** y
**Excel** del listado exportan exactamente lo que se ve. El PDF del listado sale
en hoja **A4 vertical**.

## Ordenar el listado

Pulse el título de una columna para ordenar por ella y vuelva a pulsarlo para
invertir el sentido. De fábrica el listado muestra **lo más reciente primero**.

Puede **encadenar hasta tres columnas**: mantenga presionada la tecla **Shift**
(⇧) y pulse el título de la segunda. Usos típicos en cobros:

| Para ver… | Ordene así |
|-----------|-----------|
| Todo lo cobrado a cada persona, en orden de fecha | *Recibí de*, luego Shift+clic en *Fecha* |
| Los cobros más altos dentro de cada tipo | *Tipo*, luego Shift+clic en *Monto* |
| Lo anulado y lo vigente por separado, por fecha | *Estado*, luego Shift+clic en *Fecha* |

El número pequeño junto a cada flecha indica qué columna manda (`1`) y cuál
desempata (`2`). Un tercer Shift+clic sobre la misma columna la saca del orden, y
un clic normal en cualquier encabezado vuelve a dejar una sola.

La columna **Recibí de** se ordena por lo que se ve: el texto libre si lo hay y,
si no, el nombre del cliente.

El orden se guarda para usted y los botones de PDF y Excel del listado exportan
con ese mismo orden. Detalles en *Cómo ordenar los listados*.

## Comprobante en PDF y Excel

Al abrir un ingreso ya guardado, la barra de acciones superior del modal
muestra el botón **PDF** (comprobante de ingreso) y, junto a él, el botón
**Excel**: descarga el mismo comprobante (cabecera, documentos cobrados y
formas de cobro) en un archivo `.xlsx`. Ambos botones quedan ocultos mientras
el ingreso es nuevo y no se ha guardado.

El PDF incluye al final el **asiento contable** del ingreso, siempre que esté
cuadrado. Si alguna línea tiene **centro de costo** o **proyecto**, el asiento
muestra esas columnas junto a la cuenta; si ninguna los tiene, no aparecen.

## Crear un cliente, forma de cobro o concepto sin salir del ingreso

A la izquierda de la barra superior del modal hay atajos para registrar, sin
cerrar el ingreso, una **forma de cobro**, un **concepto de ingreso** o un
**cliente** nuevos. Cada botón aparece **solo si el usuario tiene permiso de
crear** en ese módulo (Formas de Cobro y Pago, Opciones de Ingreso/Egreso,
Clientes); si no lo tiene, el botón no se muestra.

Lo que se crea queda listo para usarse en el ingreso abierto:

Al pulsar **Guardar**, la ventana del registro nuevo se cierra sola (sin un
aviso que haya que aceptar) y vuelve al ingreso:

- **Cliente**: queda seleccionado en *Recibo de*.
- **Forma de cobro**: se agrega a la lista *Forma de Cobro* y queda
  seleccionada (si se creó solo para Egresos, no aparece aquí y se avisa).
- **Concepto** sin relación con módulos: se agrega a *Otro concepto…* y queda
  seleccionado. Un concepto ligado a un módulo aparece como botón en la barra
  y queda elegido, igual que si se pulsara (si es de cobro de facturas, se abren
  los documentos pendientes). Un concepto creado solo como *Egreso* no aparece
  aquí y se avisa.

En un ingreso en solo lectura (anulado o de periodo cerrado) nada de esto
cambia el documento.

## Permisos

Con **acceso total** se ven los ingresos de toda la empresa; sin él, cada usuario
ve solo los que registró. En una caja con varios turnos esto suele ser lo
deseable; para el contador o el administrador, active el acceso total.

## Documentos «En revisión (Red)»

Si la empresa usa la **Red Contable CaMaGaRe**, lo que un miembro de la Red registra en Ingresos aparece en
el listado con la insignia amarilla **En revisión (Red)** hasta que otro miembro de mayor nivel lo
revise. Mientras está en revisión:

- **Reserva el saldo** de lo que cobra: ese documento no se puede cobrar dos veces.
- **No tiene asiento contable** ni cuenta en bancos, caja, Conciliación Bancaria, cheques,
  transferencias, el tablero ni los reportes. Al aprobarse pasa a *Registrado* y se contabiliza
  (su asiento se genera en ese momento). Si la revisión lo **rechaza**, queda *Anulado* y libera
  el saldo que reservaba. Si lo **devuelve**, sigue en revisión hasta que el miembro lo corrija.
- **No se puede modificar, anular, eliminar, contabilizar a mano, descargar en PDF ni enviar por
  correo** desde la empresa (tampoco imprimir sus cheques): lo resuelve
  la revisión de la Red (aprobar, devolver para corregir o rechazar).
- Si es un **anticipo**, todavía no da saldo a favor al cliente; lo que la Red **aplica** de un
  anticipo sí queda reservado.

Nadie más puede crear un ingreso en revisión: el sistema lo decide por la sesión del miembro de la
Red, no por el formulario.

## Qué documentos pendientes ve cada usuario

El buscador de **documentos pendientes de cobro** (facturas, recibos, facturas
de reembolso y saldos iniciales) aplica la misma regla que *Cuentas por Cobrar*,
así que cada usuario ve en las dos pantallas los mismos documentos:

- **Administradores (nivel 2), superadministradores (nivel 3) y usuarios con
  acceso total en Ingresos**: todos los documentos pendientes de la empresa.
- **Nivel 1 sin acceso total y el usuario es un vendedor**: solo los documentos
  que llevan su nombre en *Vendedor* y, si un documento no tiene vendedor, los de
  los clientes que tiene asignados.
- **Nivel 1 sin acceso total y el usuario no es vendedor**: solo los documentos
  que él registró.

Las facturas en **borrador** (sin autorizar por el SRI, incluidas las migradas)
se pueden cobrar y aparecen tanto aquí como en *Cuentas por Cobrar*.

## Cómo se evita cobrar dos veces lo mismo

Todo ingreso, venga de donde venga (este módulo, cobro rápido desde la factura o
el recibo, Cuentas por Cobrar, Saldos Iniciales, Conciliación de Cobros, cobro
automático al autorizar en el SRI, Payphone, Nuvei o suscripciones), pasa por la
misma revisión al guardar:

- Cada factura, recibo, factura de reembolso o saldo inicial que cobra se
  **bloquea** mientras se guarda y se vuelve a calcular su **saldo real** en ese
  momento. Si otra persona lo cobró mientras usted tenía el formulario abierto, el
  sistema lo rechaza en vez de cobrarlo dos veces.
- Al **editar** un ingreso, su propio cobro anterior no cuenta como ya cobrado:
  puede corregir el monto hasta el saldo del documento.
- El botón **Guardar** queda bloqueado desde el primer clic hasta que el sistema
  responde, así que un doble clic no genera dos ingresos.

## Errores frecuentes

- **"El documento … ya no tiene saldo suficiente (disponible: $…)"**: otro
  ingreso ya cobró parte o todo ese documento. Cierre y vuelva a abrir la
  búsqueda de documentos pendientes para ver el saldo actual.

- **«Este documento lo registró la Red Contable y espera revisión»**: el ingreso está
  *En revisión (Red)*; no se modifica, anula ni elimina hasta que la Red lo apruebe o lo rechace.
- **"La suma de los detalles no coincide con el total"**: revise las líneas del
  detalle; suele faltar un documento o sobrar un centavo por redondeo.
- **"La suma de las formas de cobro no coincide con el total"**: el dinero
  declarado no llega al total cobrado. Ajuste los montos por forma de pago.
- **"El periodo contable está cerrado"**: la fecha cae en un mes ya cerrado.
- **"No se pudo anular el asiento contable del ingreso: …"**: el ingreso no se
  anuló ni se eliminó porque su asiento no pudo anularse; el texto que sigue dice
  por qué (lo más común, un período contable cerrado en la fecha del asiento).
  Corrija esa causa y vuelva a intentarlo.
- **Conciliación Bancaria marca «Asiento de documento anulado»**: es un ingreso
  anulado antes de la versión 3.12 cuyo asiento quedó contabilizado. Anule ese
  asiento en *Contabilidad → Asientos Contables*.
- **"Debes reversar el pago con tarjeta primero"**: vaya a la factura, pestaña
  Pagos, y reverse ahí.
- **No encuentro la factura a cobrar**: compruebe que está a nombre de ese
  cliente, que no está ya cobrada y que no fue anulada.
- **Falta un centavo y no puedo cobrarlo**: hasta la versión 2.9, un documento al
  que le quedaba exactamente **$0.01** no se ofrecía para cobro —el sistema lo
  daba por pagado—, pero *Cuentas por Cobrar* sí lo seguía mostrando como
  pendiente. Desde la 3.0 el criterio es el mismo en los dos lados: **hay saldo
  mientras quede al menos un centavo**, y ese centavo se cobra como cualquier
  otro importe.
- **"Falta cuenta contable"**: el ingreso mezcla facturas o recibos con una línea
  de "Otros conceptos" que no tiene cuenta. Elíjala en la columna *Cuenta
  contable* de esa línea; si es un anticipo, pulse **Anticipo Cliente** y se pone
  sola.
- **"value too long for type character varying(100)"** al guardar: le pasó a las
  versiones anteriores a la 3.1 cuando la *Referencia / Glosa General* de una
  forma de cobro superaba los 100 caracteres. El ingreso no se guardaba. Desde
  la 3.1 ese campo admite 255 caracteres y muestra el tope al escribir; el
  detalle más largo va en **Observaciones Generales**.

## Historial de cambios

- **3.35** — El buscador de documentos pendientes ya no ofrece un **saldo inicial** cuya factura real (de producción, mismo cliente y número) existe en el sistema: se cobra la factura. Al guardar también se revalida, así que no se puede cobrar dos veces el mismo documento (21-12-2026).
- **3.34** — Columna **Cheque** en el listado, después de *Recibo de*: número de cada cheque recibido y banco donde se deposita, con los protestados tachados y un visto en los ya cobrados. También sale en el Excel y el PDF del listado. El número de cheque entra en la búsqueda libre, y la ventana de filtros suma **Nº de cheque** y **Banco donde se deposita**.
- **3.33** — Pestaña **Asiento contable** de un **ingreso migrado** enlazado a su asiento del sistema anterior: el asiento ya se puede corregir y guardar (antes la pestaña lo mostraba sin dejar editarlo). Período contable cerrado lo sigue bloqueando. Ver *Corregir el asiento de un ingreso migrado* en *Asiento contable*.
- **3.32** — Revisión de la Red Contable: al **aprobar** un documento *En revisión (Red)* pasa a *Registrado* con su asiento; al **rechazarlo** queda *Anulado* y libera el saldo.
- **3.31** — Estado **En revisión (Red)**: lo que registra un miembro de la Red Contable reserva el saldo, pero no tiene asiento ni cuenta en bancos, caja ni reportes hasta que se aprueba; no se puede modificar, anular ni eliminar desde la empresa.
- **3.30** — Nuevo tipo de ingreso que crea el sistema: el **traslado del saldo a favor de una factura al anticipo del cliente** (botón *Pasar a anticipo del cliente* en la pestaña Pagos de la factura). Es un ingreso de *Anticipo Cliente*, en positivo, que no mueve dinero: su forma de cobro es la de tipo **Anticipo** de clientes, y en este caso suma al anticipo del cliente en lugar de consumirlo. **No se puede modificar**; para deshacerlo se anula. Ver *Pasar el saldo a favor a anticipo del cliente* en [Facturas de Venta](factura-venta.md).
- **3.29** — El modal del ingreso tiene la pestaña **Información** (solo
  administradores): quién lo registró, quién lo modificó por última vez y la
  línea de tiempo de sus acciones (creación, ediciones, anulación), con fecha y
  hora. Ver la guía *Pestaña Información*.

- **3.28** — Prevención: todos los importes del ingreso (líneas y formas de
  cobro) se guardan en **centavos exactos**. Si una línea llegaba con más de dos
  decimales —posible al cobrar **por ítems**—, cada línea se redondeaba por
  separado al guardarse y lo cobrado a un documento podía quedar un centavo
  distinto del total del ingreso. Ahora el total, la suma de las líneas y la
  suma de las formas de cobro son siempre el mismo valor. Recuerde que la
  columna *Abonos* de Cuentas por Cobrar suma **todos** los ingresos vigentes
  que cobran el documento, no solo el último.

- **3.27** — La columna **Cuenta contable** de las líneas de otros conceptos ya
  se llena con la cuenta del asiento del ingreso cuando la línea no la tenía
  guardada (ingresos migrados o antiguos): también si el asiento es el de la
  migración o agrupó varias líneas en una sola cuenta.
- **3.26** — Ingresos migrados que cobran facturas que no se migraron (la línea
  del documento no tiene factura enlazada): su asiento ya no queda incompleto con
  el aviso «El concepto de este ingreso no tiene cuenta contable asignada». Ese
  cobro va a la **Cuenta por Cobrar** de Configuración Contable → Ventas con
  Factura (o Recibos de Venta), igual que el de una factura sin asiento propio.
  Si ese ingreso trae además líneas de otros conceptos, toman la cuenta del
  concepto **Otros ingresos (migración)**, esté activo o no. Al abrir un ingreso
  cuyo concepto está **inactivo**, el concepto se muestra igual (marcado
  «inactivo») y sus líneas sin cuenta muestran la del concepto. En la pestaña
  **Asiento contable** de un ingreso sin asiento, lo que el sistema no pudo
  resolver aparece como una última línea con su monto y sin cuenta: solo hay que
  elegirla.
- **3.25** — El PDF del listado de ingresos sale en hoja A4 vertical (antes
  horizontal).
- **3.24** — Con una sola forma de cobro ya no hace falta pulsar **+**: al
  guardar, la forma y el monto que quedaron en la fila de captura se agregan
  solos. Si las formas de cobro no cubren el total, se abre la pestaña Formas de
  Cobro y el aviso dice cuánto falta o cuánto sobra.
- **3.23** — El cobro de una **factura de reembolso** cancela en el asiento la
  Cuenta por Cobrar que cargó la propia factura (antes iba a la cuenta del
  concepto, que podía no ser la misma). Las empresas nuevas traen el concepto
  «Facturas de reembolso» creado; su cuenta se configura en Configuración
  Contable → Factura de Reembolso, no en el concepto. El botón **Factura de
  reembolso** (como los de factura y recibo de venta) solo aparece si hay
  documentos pendientes de cobro, y se revisa de nuevo al abrir cada ingreso
  nuevo, no solo al cargar la página.
- **3.22** — El panel lateral con el detalle de una factura o recibo (clic en su número dentro del ingreso) muestra la **descripción completa** de cada ítem, en varias líneas, en lugar de cortarla con «…».
- **3.21** — Columna y filtro **Proyecto** en el listado (y en su PDF/Excel), y filtro Proyecto en el Reporte de Ingresos y Egresos; el campo Proyecto del modal pasa a la primera fila.
- **3.20** — Campo **Proyecto** en el modal (si la empresa tiene proyectos activos): el ingreso pertenece a un proyecto, que se pone en todas las líneas de su asiento y sale en el encabezado del comprobante PDF.
- **3.19** — Al pulsar **Guardar** o **Actualizar** aparece el aviso **«Guardando ingreso…»** mientras el sistema verifica el periodo, registra el ingreso y su asiento y recarga el documento; antes no se veía ninguna señal hasta el mensaje final.
- **3.18** — El asiento contable del **comprobante PDF** muestra el **centro de costo** y el **proyecto** de cada línea, cuando los tiene.
- **3.17** — La pestaña **Asiento contable** de un ingreso sin asiento propone las líneas de la configuración contable y permite **registrar el asiento a mano**; queda enlazado al ingreso.
- **3.16** — La pregunta al guardar un ingreso nuevo suma el botón **Cerrar**, que cierra el modal y vuelve al listado.
- **3.15** — Forma de cobro y concepto creados desde el ingreso: la ventana se cierra sin un aviso que aceptar y quedan seleccionados; un concepto ligado a un módulo también queda elegido; un concepto creado solo para Egresos ya no aparece en Ingresos.
- **3.14** — Al guardar un ingreso nuevo se pregunta *Registrar nuevo / Seguir en
  este*: la primera opción limpia el modal para el siguiente ingreso sin cerrarlo.
- **3.13** — Cheques posfechados con cuenta puente: el cheque con fecha futura va a
  *Cheques posfechados por cobrar* hasta su Fecha Banco; un ingreso con un cheque ya
  cobrado no se puede editar sin quitar antes esa fecha; protesto desde Conciliación
  Bancaria (anula el ingreso).
- **3.12** — Corrección: al anular o eliminar un ingreso, su asiento contable se
  anula en la misma operación. Antes, si el asiento fallaba, el ingreso quedaba
  anulado con el asiento todavía contabilizado y no se avisaba (Conciliación Bancaria lo
  mostraba como «Asiento de documento anulado»). Al eliminar un ingreso migrado del
  sistema anterior, su asiento tampoco se anulaba; ahora sí.
- **3.11** — El buscador de documentos pendientes respeta el alcance del usuario
  (vendedor o registros propios) igual que *Cuentas por Cobrar*; antes mostraba los
  de toda la empresa a cualquier usuario. Nueva sección *Qué documentos pendientes
  ve cada usuario*.
- **3.10** — Los atajos de la barra superior del modal (crear forma de cobro,
  concepto y cliente) solo aparecen si el usuario tiene permiso de crear en ese
  módulo. La forma de cobro y el concepto recién creados quedan seleccionados en el
  ingreso, igual que el cliente.
- **3.9** — Corrección: la cuenta elegida a mano en las líneas de *Otros conceptos* se
  perdía cuando el asiento se regeneraba sin abrir el ingreso (sincronización de
  asientos) y tomaba la del concepto (en un ingreso que también cobra facturas o
  recibos, Cuentas por Cobrar). Ahora el asiento usa siempre la cuenta guardada en cada
  línea. Además, en un ingreso que cobra facturas o recibos sin asiento propio y lleva
  «Otros conceptos», el saldo de esos documentos ya no se suma a la cuenta de la línea
  manual: va a la Cuenta por Cobrar oficial de Ventas con Factura / Recibos de Venta (o la
  del cliente), aunque el concepto del ingreso sea un anticipo. Los asientos ya generados
  mal se corrigen volviendo a guardar el ingreso.
- **3.8** — En la ventana de filtros, la pestaña *Detalles* se llama ahora
  **Búsqueda por detalle**, y la ventana ya no tiene barra de desplazamiento
  vertical propia: se muestra completa.
- **3.7** — Corregido: al agregar una forma de cobro, la línea (y las observaciones automáticas) guardaban el saldo que muestra la lista (`Banco Pichincha — $1,250.00`); ahora se registra solo el nombre de la forma.
- **3.6** — Los cobros bancarios por **transferencia o depósito** toman como fecha de cobro la fecha de emisión del ingreso; solo el cheque queda pendiente de confirmar su Fecha Banco en Conciliación Bancaria.
- **3.5** — Corregido: el saldo de un **saldo inicial por cobrar** no restaba las **notas de crédito** emitidas contra ese documento (Saldos Iniciales y Cuentas por Cobrar sí las restaban), así que desde Ingresos se podía volver a cobrar la parte que la nota ya había cancelado.
- **3.4** — El botón **Guardar** queda bloqueado desde el primer clic hasta que el sistema responde: un doble clic mientras se verificaba el período contable podía registrar el mismo cobro dos veces. Nueva sección *Cómo se evita cobrar dos veces lo mismo*.
- **3.3** — El botón **PDF** del documento pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **3.2** — **Observaciones automáticas: secuencial corto y formas de cobro.**
  Las facturas y los recibos de venta ya no van con el número completo (`Cobro
  factura de venta 001-001-000000123`) sino solo con el secuencial, sin
  establecimiento ni punto y sin ceros a la izquierda (`Cobro factura de venta
  123`); reembolsos y saldos iniciales siguen con su número completo. Además, el texto
  ahora cierra con las **formas de cobro** cargadas: `Cobrado con EFECTIVO
  $50.00, BANCO PICHINCHA $100.00 (transferencia ref. 4455)`, con el número de
  cheque cuando corresponde. La **referencia de cada línea del asiento** sigue
  la misma regla: antes todas decían `Ingreso 001-101-000000008`; ahora dicen
  `Ingreso 8 · Cobro facturas de venta 1, 2`, `Ingreso 8 · Cobro: BANCO
  PICHINCHA (cheque #123)`, etc. (ver *Asiento contable*). Y al **Guardar** o
  **Actualizar**, el modal ya no se cierra: se recarga con el ingreso guardado
  para imprimirlo, enviarlo o revisar su asiento sin volver a abrirlo (ver *Qué
  pasa en el listado al guardar*). Mismo cambio en *Egresos*.

- **3.1** — **El ingreso ya no se pierde por un texto largo.** *Referencia /
  Glosa General* pasa de 100 a **255 caracteres** y muestra el tope al escribir
  (el *Nº de cheque* admite 50). Antes no avisaba de ningún límite y, al
  guardar, la base de datos rechazaba el cobro entero con un error técnico
  (*value too long for type character varying(100)*): se perdía el ingreso
  completo. Además, si el texto llega desde otro módulo (conciliación bancaria,
  pagos de compras), ahora se guarda recortado en vez de perder el ingreso.
  Mismo cambio en *Egresos*.

- **3.0** — **Un documento está pendiente mientras le quede al menos un centavo.**
  Antes, la búsqueda de documentos por cobrar descartaba los que tenían
  exactamente $0.01 de saldo, de modo que ese centavo no se podía cobrar aunque
  *Cuentas por Cobrar* lo siguiera reportando como pendiente. Ahora ambos
  módulos usan el mismo criterio (saldo mayor que cero). Aplica a facturas de
  venta, recibos de venta, facturas de reembolso y saldos iniciales CXC.

- **2.9** — **Observaciones automáticas**: al registrar un ingreso,
  *Observaciones Generales* se llena sola con lo que se va cargando
  (`Cobro factura de venta 001-001-000000001`, recibos, reembolsos, saldos
  iniciales y las descripciones de "Otros conceptos"). Si el usuario escribe su
  propio texto, el sistema ya no lo cambia. Nueva sección *Observaciones que se
  completan solas*.

- **2.8** — Al guardar un ingreso nuevo o editado, el listado se actualiza en la
  misma página, con la búsqueda, los filtros y el orden que tenía, y resalta la
  fila del ingreso guardado con sus datos nuevos. Antes volvía siempre a la
  primera página, así que un ingreso editado en otra página (o con el listado
  ordenado por otra columna) no se veía actualizado. Nueva sección *Qué pasa en
  el listado al guardar*.

- **2.7** — Al pulsar **Anticipo Cliente**, las líneas de "Otros conceptos" toman
  la cuenta del anticipo aunque ya haya facturas o recibos cargados (antes
  quedaban sin cuenta y el guardado la exigía). La cuenta propuesta es la de
  *Configuración Contable → Ingresos y Egresos*: antes solo se leía la del módulo
  de Opciones, así que una cuenta asignada únicamente allá no aparecía. También
  reemplaza la que otro concepto haya dejado en una línea aún en blanco, sin tocar
  las elegidas a mano. **Factura de venta** y **Recibo de venta** ya no proponen
  su cuenta de cartera en esas líneas, y un concepto creado desde el propio modal
  propone su cuenta sin recargar la página.

- **2.6** — El cuadro encuentra el ingreso escribiendo su número completo `001-001-000000001`, aunque el
  documento tenga el número guardado sin la serie o con el secuencial sin los ceros de
  la izquierda (pasa en registros antiguos y migrados): el listado lo arma a partir de
  la serie y el secuencial.

- **2.5** — El cuadro de búsqueda del listado queda para lo que se ve en la tabla:
  número, serie, secuencial, fecha, "Recibo de", observaciones y monto. Los **números de
  las facturas o recibos cobrados** pasan a la pestaña *Detalles* del modal de filtros,
  que además muestra qué línea coincidió; la **identificación del cliente** y el
  **usuario que registró** se consultan en sus filtros. Antes el ingreso aparecía en la
  lista sin que se viera el motivo.

- **2.4** — La lista de **formas de cobro** respeta el **Orden** definido en
  *Formas de cobro y pago* (antes era siempre alfabética) y muestra el saldo solo
  de las formas que tienen marcado **Mostrar saldo**. Sin configurar nada, se ve
  igual que antes.
- **2.3** — **Búsqueda del listado más rápida**: el conteo y la página salen
  de una sola consulta y el tipo de cada ingreso (según sus documentos cobrados) se calcula solo para los 20 visibles. Las fechas y los montos solo se comparan
  cuando lo escrito tiene números, así que buscar un nombre o un producto responde
  antes. Si se sigue escribiendo, la búsqueda anterior se cancela. Los resultados
  son los mismos que antes.
- **2.2** — Nuevo buscador del listado: el cuadro de búsqueda ya no despliega
  sugerencias; lo que se escribe se busca **en todas las columnas** (incluidos
  los números de los documentos cobrados y el usuario que registró). Los
  filtros pasan a una **ventana propia** (botón *Filtros*, se aplican con
  *Aplicar*) con dos pestañas: **Ingreso** (filtros por campo de la cabecera,
  con criterios nuevos como concepto, con/sin asiento y
  usuario) y **Detalles**, un cuadro de **búsqueda libre dentro de los
  ingresos** (documentos cobrados y formas de cobro) que lista cada línea o
  pago que coincide y dice a qué ingreso pertenece. Los filtros activos se ven
  como etiquetas junto al cuadro. Nueva sección *Buscar y filtrar el listado*.
- **2.1** — Al abrir un ingreso guardado con una **serie que ya no se usa para
  emitir** (por ejemplo, migrados con `001-001` cuando la empresa ya trabaja con
  `001-101`, o un punto de emisión desactivado), el campo *Serie* mostraba en
  blanco; ahora muestra la serie original del documento. Además, al pulsar
  *Actualizar* el servidor conserva siempre la serie y el secuencial con que se
  guardó el ingreso (antes podía reescribirlos con la primera serie del combo).
- **2.0** — **Edición completa** de un ingreso guardado, sea cual sea su tipo:
  además de fecha, "Recibo de" y formas de cobro, ahora se pueden quitar o
  agregar documentos cobrados, cambiar sus montos, editar las observaciones y
  las líneas de "Otros conceptos" (antes, los ingresos que cobraban facturas
  tenían los documentos y las observaciones bloqueados). La única puerta es el
  **periodo contable**: si está cerrado, el modal abre en **solo lectura** con
  la etiqueta *PERIODO CERRADO* y un aviso del motivo, sin botones Actualizar
  ni Anular. Nueva sección *Editar un ingreso ya guardado*.
- **1.9** — El listado se puede **ordenar por hasta tres columnas a la vez**:
  Shift+clic en el título de la segunda columna la encadena a la primera (por
  ejemplo *Recibí de* y, dentro de cada uno, la *Fecha*). Cada encabezado activo
  muestra un número con su prioridad. El orden se guarda por usuario y se respeta
  al exportar a PDF y Excel. Nueva sección *Ordenar el listado*.
- **1.8** — El número del documento puede numerarse **por fecha de emisión**,
  reiniciando el correlativo cada año o cada mes (`202600017`, `202609017`). Se
  activa por punto de emisión en **Empresa → Secuenciales**; por defecto sigue
  siendo el correlativo corrido de siempre.

- **1.7** — El saldo pendiente de las facturas en el buscador de documentos usa
  la misma regla que Cuentas por Cobrar: una retención que sustenta varias
  facturas reparte lo retenido por línea (antes restaba su total a cada una), y
  las retenciones y notas de crédito/débito se enlazan a la factura comparando
  el número normalizado (sin guiones y con ceros a la izquierda).
- **1.6** — Corregido un caso en que el número seguía repitiéndose pese a la
  corrección anterior: los ingresos creados **automáticamente** (cobro con
  tarjeta al facturar, cobro de suscripciones) guardaban el secuencial sin los
  ceros a la izquierda, y la validación que impide repetir un número compara el
  texto, así que `16` y `000000016` pasaban como si fueran distintos. Ahora el
  formato lo fija el sistema al escribir, venga el ingreso del formulario o de
  un cobro automático.
- **1.5** — Se documenta cómo se asigna el **número del documento**: la serie
  y el secuencial definitivos los pone el sistema al guardar, no al abrir el
  formulario, así que dos ingresos creados a la vez ya no pueden salir con el
  mismo número.

- **1.4** — La columna "Tipo" del listado muestra el tipo real del documento
  (Factura de Venta, Recibo de Venta, Factura de Reembolso) en vez de repetir
  siempre el `tipo_ingreso` de cabecera, que podía no coincidir con lo
  realmente cobrado.
- **1.3** — Los botones de concepto ligados a documento (Factura de venta,
  Recibo de venta, Factura de reembolso) solo se muestran si hay algún
  pendiente de ese tipo en la empresa. Se quitó el botón "Agregar documentos"
  (redundante con los botones de concepto de la barra superior).
- **1.2** — Los conceptos del ingreso (Factura de venta, Recibo de venta, Otros
  conceptos...) dejan de ser excluyentes: se pueden combinar en un mismo
  ingreso (p. ej. el cobro de una factura + un ingreso sin documento). Exige
  cuenta contable explícita en las líneas manuales cuando se mezclan con un
  documento de módulo.
- **1.1** — Botón para exportar el comprobante a Excel, junto al de PDF, en la
  barra de acciones superior del modal.
- **1.0** — Versión inicial.
