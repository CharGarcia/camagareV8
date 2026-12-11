---
titulo: Proveedores
resumen: Registro de proveedores con sus datos de pago, retenciones y valores predeterminados que agilizan cada compra.
categoria: Compras
ruta_modulo: modulos/proveedores
tipo: modulo
visibilidad: todos
etiquetas: proveedores, contable, rehacer asientos, regenerar asientos, regenerar asiento contable, corregir asientos de compras, aplicar cuentas a compras anteriores, actualizar asientos, recontabilizar, aplicar a documentos ya contabilizados, cuenta contable, cuentas contables, asiento contable, configuracion contable, cuenta por pagar del proveedor, cuenta de gasto del proveedor, buscar proveedor, buscador, filtros, filtrar proveedores, proveedores sin correo, proveedores por banco, proveedores por ciudad, chips, ordenar por dos columnas, ordenar por ciudad y razon social, proveedor, acreedor, ruc, retencion, quitar retencion, borrar concepto de retencion, serie de la retencion, punto de emision de la retencion, secuencial de la retencion, retencion automatica, cuenta bancaria, plazo, credito, parte relacionada, pago automatico, cheque, egreso automatico, pagos pendientes, resumen comercial, por pagar, buscar, buscador, filtrar, copiar a otra empresa, replicar, duplicar, multiempresa, valores de terceros, otros conceptos, valores adicionales, bomberos, tasa de basura, planilla de luz, transacciones, productos comprados, servicios comprados, historial de compras, que le compre, ultimo precio, precio de compra, estado de cuenta, kardex, saldo del proveedor, historial de pagos, pagos realizados, egresos, ver egreso, cedula y ruc, cliente duplicado, proveedor duplicado, identificacion repetida, ruc es la cedula mas 001, mismo tercero dos fichas, estado de cuenta partido, cedula falsa, cedula invalida, cedula incorrecta, ruc invalido, digito verificador, validar cedula, comprobar cedula, imprimir, impresora, pestaña informacion, quien creo el proveedor, quien modifico el proveedor, historial del proveedor, detalle adicional, det adicional, informacion adicional, info adicional, por documento, ver compra, ver documento, detalle de la compra, lote, observacion del item
version: 2.22
orden: 10
estado: activo
---

El módulo de **Proveedores** guarda a quién se le compra. Es la base de las
compras, las retenciones, los egresos y los pagos por transferencia.

Su valor real está en los **valores predeterminados**: bien configurado un
proveedor, cada compra suya llega con la retención, la forma de pago y el
concepto ya propuestos.

## Cómo se registra

1. Pulse **Nuevo**.
2. Complete la **identificación** (RUC o cédula) y la **razón social**.
3. Añada los datos de contacto y ubicación.
4. Configure los valores predeterminados (ver más abajo). No son obligatorios,
   pero es lo que ahorra tiempo después.
5. Guarde.

Al guardar desde el listado de Proveedores, la ficha **no se cierra**: se queda
abierta y se refresca con lo que quedó realmente grabado, para que siga
completando pestañas sin volver a buscar el proveedor. Mientras se guarda aparece
el aviso **Guardando proveedor...** (o **Actualizando proveedor...** si ya
existía); espere a que termine.

Si crea un proveedor **nuevo** desde un documento (compra, egreso, orden de
compra, liquidación, retención de compra o importación), al guardar la ficha
se cierra sola y el proveedor queda seleccionado en el documento. Ver la guía
*Crear un cliente, proveedor o producto sin salir del documento*.

## Campos

| Campo | Obligatorio | Qué significa |
|-------|-------------|---------------|
| Identificación | Sí | RUC, cédula o pasaporte |
| Razón social | Sí | Nombre legal, el que sale en los documentos |
| Nombre comercial | No | Cómo se lo conoce habitualmente |
| Dirección, ciudad, provincia | No | Ubicación del proveedor |
| Teléfono, correo | No | Contacto |
| Parte relacionada | No | Está en la pestaña *SRI*. Marque si lo es: se reporta en el anexo |
| Estado | Sí | Interruptor **Activo**: encendido = activo, apagado = inactivo. Admite estrella de favorito |

Razón social, nombre comercial y dirección admiten hasta **300 caracteres**, el
máximo que el SRI permite en un comprobante electrónico. Si un texto llega más
largo —por ejemplo desde una factura descargada del SRI— se guarda recortado a
ese largo en lugar de rechazar el registro.

## Aviso de cédula o RUC mal digitados (dígito verificador)

Al terminar de escribir una cédula (10 dígitos) o un RUC (13 dígitos), el
sistema comprueba su **dígito verificador**, el cálculo que tienen todas las
cédulas y RUC ecuatorianos. Si no cuadra, aparece debajo de *Identificación* un
**aviso en color ámbar**: «Cédula incorrecta, revisar.» (en un RUC: «RUC
incorrecto, revisar.»).

- Es **solo un aviso**: **no impide guardar**. Existen cédulas y RUC reales que
  no cumplen ese cálculo, así que la decisión es suya.
- Si el SRI **encuentra** el número, el aviso **desaparece solo**: el número
  existe aunque no cumpla el cálculo.
- Si el SRI responde **No encontrado**, se añade «El SRI no encontró este
  número.». Casi siempre es un dígito cambiado:
  corríjalo antes de guardar el proveedor.
- Pasaporte, consumidor final e identificación del exterior no tienen este
  cálculo y no muestran aviso.

## Datos de pago

| Campo | Para qué sirve |
|-------|----------------|
| Banco, número y tipo de cuenta | Necesarios para pagarle por transferencia y para generar el archivo bancario |
| Forma de pago predeterminada | Activa el pago automático: sin ella no se genera ningún egreso solo |
| Operación bancaria predeterminada | Solo si la forma es de tipo banco: transferencia, depósito, débito o cheque |
| Plazo | Días de crédito que le da el proveedor. Define cuándo vence la factura en Cuentas por Pagar |
| Monto mínimo / máximo de pago automático | Rango dentro del cual sus documentos entran en los pagos automáticos |
| Concepto de egreso predeterminado | Concepto contable con el que se registra el egreso |

Deje vacío el mínimo o el máximo para no aplicar ese límite: se puede configurar
solo "mayor a", solo "menor a", o un rango cerrado.

## Pago automático de las compras

Cuando el proveedor tiene **forma de pago predeterminada**, cada compra suya que
entra por **Descargas del SRI** genera sola su egreso, por el total del documento
y con fecha de emisión igual a la de la compra.

Se omite, y queda anotado en el historial de la descarga, si la forma de pago fue
desactivada, si el proveedor tiene retenciones configuradas (aún no existe la
retención, así que pagar el total sería incorrecto), si el monto queda fuera del
rango, o si falta concepto de egreso o punto de emisión activo.

Si la empresa exige **aprobar las compras**, la factura queda pendiente y no se
paga al descargarla: el egreso se genera **al aprobarla**, con las mismas
condiciones, pero por el **saldo** de la factura en ese momento (descuenta las
notas de crédito que hayan llegado mientras esperaba). El motivo, si se omite,
aparece al aprobar. Ver *Compras → Pago automático al aprobar*.

### Pago con cheque

Si la operación bancaria es **Cheque**, el egreso se genera con:

- **Número de cheque**: el consecutivo siguiente al último cheque emitido con esa
  forma de pago. Si no hay ninguno previo, el pago automático se omite y debe
  emitir el primero a mano.
- **Fecha de cobro**: fecha de emisión del documento de compra + los *Días de
  Crédito* del proveedor.

### Generar pagos pendientes

El botón **Generar pagos pendientes**, al pie de la pestaña *Pagos*, registra de
una sola vez los egresos de las compras de ese proveedor **emitidas hasta hoy que
todavía no tienen pago**. Sirve para ponerse al día cuando la forma de pago se
configuró después de que ya habían entrado facturas.

Antes de hacer nada le muestra **cuántos pagos son y por qué monto total**, con el
detalle de los documentos, y pide confirmación.

Mientras el sistema trabaja, en pantalla aparece un aviso con un indicador de
carga: primero *Revisando compras pendientes…* (al buscar las facturas) y, tras
confirmar, *Generando N pago(s)…*. Si son muchos documentos puede tardar; no
cierre la ventana hasta que el aviso se reemplace por el resultado.

A diferencia del pago automático en caliente, aquí se paga el **saldo real** de
cada factura (total + valores de terceros − retenciones − notas de crédito +
notas de débito), el mismo que muestra Cuentas por Pagar. Por eso sí funciona con
proveedores a los que se les retiene. Quedan fuera las facturas sin saldo y las
que no entran en el rango de monto configurado; el aviso le dice cuántas son.

En las **planillas de luz y agua**, ese saldo incluye los rubros que la
distribuidora recauda para terceros (bomberos, tasa de basura), que no forman
parte del importe declarado al SRI pero sí se transfieren. Ver *Planillas de luz
y agua: valores de terceros* en el manual de Compras.

Cada pago se registra por separado: si uno falla —por ejemplo, porque su período
contable está cerrado— los demás igual se generan y se le informa cuál falló y por
qué. El botón solo aparece si el proveedor ya está guardado, tiene forma de pago
configurada y usted tiene permiso para crear egresos.

## Resumen comercial

En la pestaña *Comercial* se muestran, **solo como lectura**, tres cifras del
proveedor en la empresa y ambiente activos:

| Dato | Qué suma |
|------|----------|
| Documentos recibidos | Compras, notas de crédito/débito y liquidaciones |
| Total compras | Facturas y liquidaciones − notas de crédito + notas de débito |
| Por pagar | Saldo pendiente, con el mismo criterio de Cuentas por Pagar, más los saldos iniciales |

## Transacciones: productos y servicios comprados

La pestaña *Transacciones* lista lo que se le ha comprado al proveedor a partir
de sus **compras** (facturas, notas de venta, notas de débito y demás
comprobantes) y sus **liquidaciones de compra**. Es de solo lectura.

Tiene tres vistas:

| Vista | Qué muestra |
|-------|-------------|
| Detalle | Una fila por línea de documento: fecha, tipo y número del documento, código, descripción, **Det. Adicional**, cantidad, precio unitario, descuento, subtotal e IVA |
| Por producto | Una fila por producto o servicio (mismo código y descripción): veces comprado, cantidad total, último precio pagado, fecha de la última compra y total |
| Por documento | Una fila por compra o liquidación: fecha, tipo, número, cuántos ítems tiene, subtotal, IVA y total del documento. El ícono de comentario junto a los ítems indica que alguno trae detalle adicional |

La columna **Det. Adicional** es el texto propio de cada ítem (por ejemplo el
lote, la serie o una observación del producto) tal como viene en el comprobante
del proveedor. Si es largo se recorta con «…»; al pasar el cursor se ve completo.

Las **notas de crédito** del proveedor se ven en rojo y **restan** en cantidades
y totales, porque son devoluciones o descuentos posteriores. Los documentos
anulados o rechazados no aparecen.

El **subtotal** de cada línea va **sin impuestos** y a su lado se muestra el
**IVA** de esa misma línea; al pasar el cursor por encima se ve la tarifa
aplicada (por ejemplo 15 %). Al pie de la tabla se totalizan los dos: el neto sin
impuestos y el IVA del conjunto que esté viendo filtrado.

Haga clic en el título de una columna para ordenar por ella; otro clic invierte
el orden. La tabla muestra **20 filas por página**; para avanzar, use las flechas
de la derecha (al lado se ve cuántas filas está viendo del total).

La pestaña **solo aparece** si el proveedor tiene documentos: a un proveedor al
que todavía no se le ha comprado nada no se le muestra esta pestaña.

### Ver el detalle de un documento

En la vista **Por documento** haga clic en la fila; en la vista **Detalle**, en
el número del documento. Se abre una ventana de solo lectura, encima de la
ficha, con:

- los datos del documento: tipo, número, fecha de emisión, autorización y, en
  las notas de crédito, el documento modificado y el motivo;
- todas sus líneas, cada una con su **Det. Adicional**, y los totales (subtotal
  sin impuestos, descuento, IVA y total del documento);
- la **Información adicional** del documento: los campos que el emisor agrega
  al comprobante (dirección, correo, teléfono, observaciones, etc.);
- el botón **PDF** del documento. En las compras solo está disponible si la
  compra tiene su XML electrónico; las registradas a mano no lo tienen.

La ventana respeta los mismos permisos que la pestaña: solo abre documentos que
usted puede ver en Compras o en Liquidaciones de Compra.

### Buscar en las transacciones

El buscador de la pestaña encuentra por **palabras sueltas**, en cualquier orden
y sin distinguir tildes ni mayúsculas, en el código, la descripción, el detalle
adicional y el número y tipo de documento: `aceite oliva` encuentra *CARBONELL ACEITE SOL OLIVA PET*.

También acepta filtros por campo con la sintaxis `clave:valor`:

| Filtro | Ejemplo | Qué hace |
|--------|---------|----------|
| `producto:` (o `descripcion:`, `servicio:`) | `producto:arroz` | Busca solo en la descripción |
| `codigo:` | `codigo:7861` | Busca solo en el código |
| `documento:` | `documento:582276` | Número del documento |
| `tipo:` | `tipo:credito` o `-tipo:credito` | Tipo de documento; el `-` lo excluye |
| `fecha:` | `fecha:2026-08` o `fecha:2026-01..2026-03` | Año, mes, día o rango |
| `precio:` | `precio:>10` | Precio unitario |
| `cantidad:` | `cantidad:1..5` | Cantidad |
| `total:` (o `subtotal:`) | `total:>=100` | Subtotal de la línea |
| `adicional:` | `adicional:lote` o `-adicional:lote` | Busca solo en el detalle adicional de los ítems; el `-` lo excluye |

En la vista **Por documento** el buscador muestra los documentos que tienen
alguna línea que coincide; los ítems, el subtotal y el IVA de la fila cuentan
solo esas líneas, y el total es siempre el del documento completo.

## Estado de cuenta e historial de pagos

La pestaña *Estado de cuenta* muestra en orden cronológico todo lo que suma a la
deuda con el proveedor (**cargos**: compras, liquidaciones, facturas del
exterior, notas de débito y saldos iniciales) y todo lo que la baja (**abonos**:
pagos, retenciones y notas de crédito), con el **saldo corriendo** fila por fila.
Es el mismo cálculo del *Reporte de Cartera*, que sigue las reglas de **Cuentas
por Pagar**: cada compra entra por lo que se paga, con los **valores de
terceros** de las planillas de luz y agua (bomberos, tasa de basura), y solo
cuentan los documentos de **producción** (las importaciones de pruebas no).

Los datos **no se cargan solos** al abrir la pestaña: elija el período (o déjelo
en blanco para ver todo) y pulse **Mostrar**.

La pestaña **solo aparece** si se cumplen dos cosas: que el usuario tenga acceso
al **Reporte de Cartera** (de donde sale el cálculo) y que el proveedor tenga
movimientos. El botón **Excel** descarga exactamente lo que está viendo —los
movimientos del período elegido, con el saldo de cada fila y el resumen— en una
hoja de cálculo.

El *Por pagar* de la pestaña Comercial se calcula documento por documento y no
incluye facturas del exterior: si el proveedor tiene importaciones o documentos
pagados de más, puede no coincidir con el saldo de esta pestaña.

Al abrir la pestaña **no se consulta nada todavía**: elija el período si lo
necesita y pulse **Mostrar**. Recién entonces aparecen los movimientos y el
resumen.

Al pie, debajo de los movimientos, se resumen los totales del período: compras y
cargos, pagos, retenciones y notas de crédito, y el saldo por pagar.

- **Desde / Hasta**: limitan el período. Con *Desde*, la primera fila es el
  **saldo anterior** a esa fecha, así el saldo final sigue siendo el real.
  Cambiar una fecha no actualiza la pantalla: hay que pulsar **Mostrar** (o
  Enter sobre la fecha).
- **Este mes / Mes pasado / Este año / Año pasado**: enlaces debajo de las
  fechas que llenan *Desde* y *Hasta* con ese período. Solo ponen las fechas;
  después pulse **Mostrar**.
- **Mostrar**: consulta el estado de cuenta con las fechas elegidas; sin fechas
  trae toda la historia del proveedor.
- **Limpiar** (borrador): quita las fechas y vacía lo que se estaba viendo;
  vuelva a pulsar **Mostrar**.
- **Movimientos** (selector junto a las fechas): *Todos los movimientos* o
  **Historial de pagos**, que deja a la vista solo los pagos (egresos). El saldo de
  cada fila sigue siendo el que quedó después de ese pago. El resumen del pie
  también cambia: queda **solo el total de pagos** del período; los cargos, las
  retenciones y notas de crédito y los saldos se ocultan hasta volver a *Todos
  los movimientos*. El **Excel** también sale solo con los pagos.
- **PDF**: genera el estado de cuenta del período en PDF y pregunta si quiere
  imprimirlo, descargarlo o verlo. Es el mismo documento del *Reporte de
  Cartera* y trae todos los movimientos del período, aunque esté activo
  *Historial de pagos*.

La última fila de la tabla, fija al pie, muestra los **totales y el saldo final
del período**: es el mismo saldo de la tarjeta del resumen. El saldo de cada
fila es el que había **a esa fecha**.

La tabla muestra **todos los movimientos del período** y se recorre con su barra
de desplazamiento, así la última fila es el saldo final. Solo si el período pasa
de 500 movimientos se reparte en páginas (flechas arriba a la derecha) y una fila
avisa que hay más. Los totales del pie y el saldo anterior corresponden siempre a
**todo el período filtrado**.

### Ver un egreso con un clic

Cada pago es un **egreso**. Haga **clic en la fila del pago** y se despliega
debajo su detalle: número, fecha, concepto, documentos que pagó, formas de pago
(banco, cheque, referencia) y quién lo registró. El botón rojo de PDF descarga
el comprobante de egreso. Otro clic en la fila lo pliega.

Un egreso que paga varias facturas del proveedor aparece en **una fila por cada
factura pagada**, cada una con su abono y su saldo, igual que en el PDF del
estado de cuenta. Cualquiera de esas filas despliega el mismo egreso.

## Anticipos

La pestaña *Anticipos* muestra el dinero entregado por adelantado al proveedor y
cuánto queda **a favor**. Cada fila es un movimiento, con el saldo corriendo:

| Movimiento | Qué es | Efecto |
|------------|--------|--------|
| Saldo inicial | El anticipo con el que arrancó el sistema (módulo *Saldos iniciales*) | Suma |
| Anticipo entregado | Un egreso registrado con un concepto de tipo *anticipo a proveedor* | Suma |
| Aplicado a un pago | Un pago hecho con la forma de pago tipo *anticipo* | Resta |

Al pie se ven los tres totales: lo entregado, lo ya aplicado y el **saldo a favor**.
Ese saldo es el mismo que aparece al elegir la forma de pago *anticipo* mientras se
registra un pago: sale de la misma fórmula, así que no puede discrepar.

Solo cuentan los ingresos y egresos del **ambiente** en que trabaja la empresa
(pruebas o producción): un anticipo registrado mientras la empresa estaba en
pruebas no suma ni se aplica en producción. Los saldos iniciales sí cuentan siempre.

La pestaña **solo aparece** si el proveedor tiene anticipos y el usuario puede ver
**Egresos**, que es donde se registran.

## Si el mismo proveedor está cargado con cédula y con RUC

Un mismo contribuyente puede tener **dos fichas**: una con la **cédula** (10
dígitos) y otra con el **RUC** (13 dígitos), que en las personas naturales es esa
cédula seguida de **001** —por ejemplo `1717136574` y `1717136574001`—. Al abrir
cualquiera de las dos, las consultas de la ficha muestran **el total del
proveedor**, no solo lo de esa fila:

- **Resumen comercial**: los documentos y el total comprado suman las dos fichas.
- **Transacciones**: lista los productos y servicios de los documentos de ambas.
- **Estado de cuenta**: un solo kardex, con el saldo real (el mismo que muestran
  Cuentas por pagar y el Reporte de Cartera).

Los **datos de la ficha** (nombre, dirección, correo…) siguen siendo los de la
fila que abrió, y **no se fusiona nada**: son dos registros y se pueden editar o
eliminar por separado. La pestaña **Anticipos** tampoco se suma, se queda en la
ficha: es el saldo que se consume al registrar un pago, y ahí cada ficha
tiene el suyo.

## Retenciones y sustento

| Campo | Para qué sirve |
|-------|----------------|
| Retención de IVA | Porcentaje que se le suele retener de IVA |
| Retención de renta | Porcentaje habitual de retención en la fuente |
| Sustento tributario | El código de sustento con el que se registran sus compras |
| Parte relacionada | Marca al proveedor como parte relacionada; se reporta en el anexo transaccional (ATS) |
| Concepto de egreso predeterminado | Concepto que se propone al pagarle |

Estos valores son **propuestas**, no imposiciones: al registrar la compra o la
retención se pueden cambiar. Configurarlos bien evita el error más común, que es
retener con el porcentaje equivocado por descuido.

### Quitar un concepto de retención

Junto a cada buscador (renta e IVA) hay un botón rojo con una **X**: lo limpia de
una vez. También se limpia entero al pulsar **Retroceso** o **Supr** sobre un
concepto ya elegido. Al **guardar** la ficha, el proveedor queda sin ese concepto
y la retención automática ya no lo incluye; si se quitan los dos, sus compras ya
no generan retención automática.

### Serie de la retención automática

En la misma pestaña **Retenciones**, el campo **Serie de la retención** indica de
qué serie (establecimiento-punto de emisión, p. ej. *001-101*) sale la retención
que el sistema genera solo al registrar sus compras desde las descargas del SRI o
un XML. El número de la retención es **el siguiente consecutivo de esa serie**.

- Solo aparecen las series activas que tienen configurado el secuencial de
  **Retenciones de compras** (en *Empresas → Secuenciales*). Si no aparece la
  serie que busca, configúrele ese secuencial.
- Si se deja en *Primera serie con retenciones*, el sistema usa la primera serie
  de la empresa (por código de establecimiento y punto) que tenga ese secuencial.
- Al emitir la retención a mano desde una compra o liquidación de ese proveedor
  (botón de su pestaña *Retenciones*), la ventana también propone esa serie y su
  consecutivo; se puede cambiar.

## Cuentas contables del proveedor (pestaña Contable)

Si usted puede ver **Configuración Contable**, la ficha muestra la pestaña
**Contable**. Ahí se configuran las cuentas con las que se arma el asiento de
las compras y liquidaciones de compra **de este proveedor**, sin salir de la
ficha. Es la misma regla por proveedor de *Configuración Contable → Reglas por
Proveedores*: lo que cambie aquí se ve allá y viceversa.

- Las cuentas son las del asiento de *Adquisiciones de Compras/Servicios*, que
  cubre compras y liquidaciones de compra.
- De entrada solo se ve la cuenta del **Subtotal** de la compra (el gasto o
  costo), que es la que normalmente cambia de un proveedor a otro. Para
  personalizar el resto (cuenta por pagar, descuento, ICE, IVA por tarifa, etc.)
  use **Mostrar las demás cuentas (N)**; se reparten en dos columnas, **Debe** y
  **Haber**. Los conceptos que ya tienen cuenta propia o que no tienen cuenta en
  ningún lado se ven siempre.
- Si el concepto tiene cuenta propia del proveedor, se ve escrita. Si no, el
  campo muestra en gris la cuenta de la configuración **General** que se usará.
  Los conceptos en **rojo** no tienen cuenta ni aquí ni en General: el asiento
  quedaría incompleto.
- Escriba parte del código o del nombre de la cuenta y elíjala de la lista: se
  **guarda al instante**. Para quitarla, borre el campo (Retroceso o Suprimir
  la borra de una vez) o use la papelera de la fila.
- Para copiar de una vez las cuentas de General o quitar todas las cuentas
  propias del proveedor, use *Configuración Contable → Reglas por Proveedores*.

> Importante: en cuanto el proveedor tiene **una sola** cuenta propia, todo el
> documento se contabiliza con sus cuentas; lo que no le haya asignado toma la
> General y ya no se reparte por producto, categoría o marca. El IVA por tarifa
> sigue su propia cascada.

Con la ficha nueva (sin guardar) la pestaña pide primero guardar el proveedor.

## Rehacer los asientos ya contabilizados del proveedor

Cambiar una cuenta en la pestaña **Contable** afecta a los documentos que se
contabilicen desde ahora. Para llevar el cambio a las compras **ya
contabilizadas**, al pie de la misma pestaña está **Aplicar a documentos ya
contabilizados**:

1. Elija el rango **Desde / Hasta** (fecha de emisión del documento). De entrada
   va del 1 de enero del año en curso a hoy.
2. Pulse **Mostrar**. Se arma el asiento de cada compra y liquidación de compra
   del proveedor con la configuración contable de hoy y se compara con el
   guardado. La lista muestra solo los que **cambian**, con cada cuenta *antes →
   después* (Debe y Haber). Todavía no se ha modificado nada.
3. Desmarque lo que no quiera rehacer y pulse **Rehacer N asiento(s)**. Tras
   confirmar, cada asiento se actualiza (es el mismo asiento, no se crea otro) y
   la lista se vuelve a calcular.

Tenga en cuenta:

- El asiento se rehace **completo**, igual que al volver a guardar la compra:
  si desde que se contabilizó cambió otra cuenta (por pagar, IVA, la General),
  también cambia. Por eso conviene revisar la lista antes de confirmar.
- **Se dejan como están**, con su motivo: los asientos de un **período
  cerrado**, los **corregidos a mano** (use *Restaurar automático* en el
  documento si quiere rehacerlo), los documentos **migrados del sistema
  anterior** y los que tienen el asiento en el otro ambiente (pruebas o
  producción) o más de un asiento (revíselos en *Auditoría Contable*).
- **No se pueden rehacer** los documentos cuyo asiento no se arma con la
  configuración de hoy (falta una cuenta, descuadre por redondeo sin cuenta de
  ajuste, etc.): se listan con el error.
- Se revisan hasta **300 documentos** por vez; si son más, acorte el rango.
- Queda registrado en el historial del sistema con cada documento y las
  cuentas que cambiaron.
- Es la misma herramienta que *Aplicar a compras ya contabilizadas* de las
  reglas por palabra clave de Configuración Contable, aplicada a un proveedor.

## Buscar y filtrar el listado

Arriba de la tabla hay un solo grupo: el botón del **embudo**, el cuadro de
búsqueda y los botones de columnas, PDF, Excel y Mapa.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en las columnas del listado:
identificación, razón social, nombre comercial, correo, teléfono, dirección,
plazo, banco, provincia y ciudad, y además en el **número de cuenta bancaria**
del proveedor. Las columnas **Tipo Id.**, **Tipo Empresa**, **Rela. SRI** y
**Estado** no entran en la búsqueda libre: para filtrar por ellas use la ventana
de filtros (escribir `activo`, `si` o `no` ya no filtra esas columnas). Busca por
**palabras sueltas** en cualquier orden y **sin distinguir tildes ni
mayúsculas**: escribir `comercial andina` encuentra *COMERCIAL SANTA ANDINA
S.A.* aunque las palabras no estén juntas. Para limpiar, borre el texto o pulse
Escape en el cuadro. Mientras busca, aparece un **círculo girando** al final del
cuadro y la tabla se ve atenuada.

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios.
Llene los que necesite y pulse **Aplicar**; nada se aplica hasta ese momento.
La ventana solo se cierra con la X, Cancelar, Aplicar o Limpiar filtros.

| Bloque | Filtros |
|--------|---------|
| Identificación | Tipo de identificación, RUC / identificación, razón social, nombre comercial |
| Clasificación | Tipo de empresa, relacionado SRI (sí / no), estado (activo / inactivo) |
| Contacto | Correo, con o sin correo registrado, teléfono, dirección |
| Ubicación | Provincia, ciudad, con o sin ubicación en el mapa |
| Pago | Banco, plazo en días (mínimo y máximo), con o sin pago automático |
| Tributario | Retención de renta, retención de IVA y sustento tributario predeterminados |
| Registro | Fecha de registro (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), usuario que registró |

Los selectores de tipo de empresa, banco, provincia, ciudad, retenciones,
sustento y usuario listan solo lo que la empresa ya usa en sus proveedores.
*Con pago automático* son los proveedores que tienen una forma de pago
predeterminada (ver *Pago automático de las compras*). En *Relacionado SRI*, los
proveedores sin ese dato cuentan como **No**, igual que en la tabla.

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**. La **×** quita solo ese filtro, y con el cuadro vacío la tecla
**Retroceso** quita el último.

Quien ya conoce la sintaxis `clave:valor` puede seguir escribiéndola en el
cuadro (`ciudad:quito`, `plazo:30..60`, `estado:inactivo`, `-relacionado:si`);
los enlaces guardados con esos filtros siguen funcionando. Los botones de **PDF**
y **Excel** exportan con la misma búsqueda y filtros que haya en pantalla.

## Ordenar el listado

Pulse el título de una columna para ordenar por ella y vuelva a pulsarlo para
invertir el sentido. De fábrica el listado sale por razón social.

Puede **encadenar hasta tres columnas**: mantenga presionada la tecla **Shift**
(⇧) y pulse el título de la segunda.

| Para ver… | Ordene así |
|-----------|-----------|
| Los proveedores de cada ciudad, en orden alfabético | *Ciudad*, luego Shift+clic en *Razón Social* |
| Cada tipo de contribuyente por separado | *Tipo*, luego Shift+clic en *Razón Social* |
| Los proveedores agrupados por banco | *Banco*, luego Shift+clic en *Razón Social* |

El número pequeño junto a cada flecha indica qué columna manda (`1`) y cuál
desempata (`2`). Un tercer Shift+clic sobre la misma columna la saca del orden, y
un clic normal en cualquier encabezado vuelve a dejar una sola.

El orden se guarda para usted y las exportaciones salen con ese mismo orden.
Detalles en *Cómo ordenar los listados*.

## Copiar proveedores a otra empresa

Si trabaja con varias empresas, no hace falta volver a teclear la misma ficha en
cada una.

- **Un proveedor**: dentro de su ficha, marque *Aplicar también en otras
  empresas*, elija las empresas y guarde. Al terminar se muestra en qué empresas
  quedó creado, reactivado u omitido.
- **Todos de golpe**: en el listado, el botón **Copiar a otra empresa** copia
  todos los proveedores de la empresa activa hacia la que elija.

Reglas en ambos casos:

- Si el proveedor **ya existe** en la empresa destino (misma identificación), **no
  se duplica ni se sobrescribe**: se respeta lo que ya haya allí.
- Si existía pero estaba **eliminado**, se **reactiva** tal como estaba.
- Solo aparecen las empresas que usted tiene asignadas y en las que tiene permiso
  de **crear** proveedores.
- Los datos que dependen de cada empresa —forma de pago y concepto de egreso
  predeterminados, rango de monto para el pago automático, la serie de la
  retención y la ubicación geográfica— **no se copian**: se configuran en la empresa destino. Los
  catálogos generales (banco, cuenta, tipo de empresa, retenciones y sustento
  tributario) sí se copian.

## Permisos

Con **acceso total** se ven los proveedores de toda la empresa. Sin ese permiso,
cada usuario ve solo los que creó él — revíselo si alguien reporta proveedores
que "desaparecieron".

Copiar proveedores a otra empresa exige permiso de **crear** en el módulo, tanto
en la empresa de origen como en la de destino. En el copiado masivo, un usuario
sin *acceso total* copia únicamente los proveedores que él creó.

Las pestañas de consulta dependen de los permisos de los módulos de donde salen
sus datos:

- **Transacciones**: aparece si puede ver **Compras** o **Liquidaciones de
  Compra**, y solo trae los documentos de los módulos que puede ver. Sin
  *acceso total* en uno de ellos, de ese módulo ve únicamente los documentos
  que usted registró.
- **Estado de cuenta**: aparece si puede ver **Cuentas por Pagar** o el
  **Reporte de Cartera**. Para desplegar un egreso hace falta, además, permiso
  para ver **Egresos**.
- **Contable**: aparece si puede ver **Configuración Contable**. Para asignar
  cuentas hace falta permiso de **crear** en ese módulo (sin él, la pestaña es
  de solo lectura), y para quitarlas, permiso de **eliminar**. La búsqueda de
  cuentas usa el **Plan de Cuentas**, que también debe poder ver.
  El bloque **Aplicar a documentos ya contabilizados** aparece solo con
  permiso de **modificar** en Configuración Contable y, además, de **ver** y
  **modificar** en **Asientos Contables** (rehace asientos).

## Eliminar

Es una eliminación **lógica**: el proveedor sale del listado y las compras que ya
lo referencian se conservan intactas. Si solo quiere dejar de usarlo, cámbielo a
**inactivo**.

## Errores frecuentes

- **"… el máximo permitido es 3.650 días (10 años)"**: el plazo escrito es demasiado
  grande (suele ser un teléfono o una fecha escrita en ese campo). Corrija el valor. Ver
  [Límite del plazo de crédito](../conceptos/plazo-credito.md).
- **«Ubicación aproximada» al usar el botón GPS / el punto del mapa no es el lugar real**: el dispositivo no está usando GPS (apagado, bajo techo o un computador de escritorio, que ubica por la red a cientos de metros). Active el GPS, dé permiso de ubicación precisa al navegador y vuelva a pulsar **Usar mi ubicación (GPS)**, o arrastre el marcador hasta el punto exacto antes de guardar.
- **Aviso ámbar «Cédula incorrecta, revisar.»**: revise el número, lo más
  probable es un dígito mal digitado. Si está seguro de que es correcto (el SRI lo
  encuentra, o el documento físico lo confirma), puede guardar igual: el aviso no
  bloquea.
- **No aparece al registrar una compra**: está inactivo o pertenece a otra empresa.
- **La retención sale con el porcentaje equivocado**: revise las retenciones
  predeterminadas de su ficha; se aplican a cada compra nueva.
- **La retención automática salió con un número de otra serie**: elija la serie
  correcta en *Retenciones → Serie de la retención*. Si la serie no aparece en la
  lista, no tiene configurado el secuencial de *Retenciones de compras*.
- **"La serie elegida para las retenciones no está disponible"**: la serie se
  desactivó, se eliminó o perdió su secuencial de retenciones. Elija otra o deje
  *Primera serie con retenciones*.
- **"No se generó retención: No hay ninguna serie con el secuencial de
  Retenciones de compras configurado"** (historial de la descarga del SRI): la
  empresa no tiene ninguna serie que emita retenciones; configure ese secuencial.
- **Quiero que un proveedor ya no tenga retención automática**: quite los dos
  conceptos con la **X** y guarde.
- **No se puede pagar por transferencia**: le faltan banco, número o tipo de
  cuenta.
- **La factura vence en la fecha equivocada**: revise el campo *Plazo*.
- **No se generó el pago automático de una compra**: revise el historial de la
  descarga del SRI; ahí queda escrito el motivo (forma de pago inactiva,
  retenciones configuradas, monto fuera de rango, falta de concepto de egreso).
  Si la compra esperó aprobación, el motivo aparece al aprobarla.
- **"Generar pagos pendientes" no incluye una factura**: si está pendiente de
  aprobación, no se paga hasta aprobarla; al aprobarla se genera su pago.
- **El botón "Generar pagos pendientes" no aparece**: el proveedor aún no está
  guardado, no tiene forma de pago predeterminada, o usted no tiene permiso para
  crear egresos.
- **Se generaron menos pagos de los esperados**: el aviso indica cuántas facturas
  quedaron fuera por no tener saldo o por caer fuera del rango de monto.
- **Una factura del SRI no se registraba por "value too long"**: la dirección o la
  razón social del emisor venía más larga que el campo. Ya no bloquea la carga;
  ver *Descargas del SRI → Errores frecuentes*.
- **No veo las pestañas Transacciones o Estado de cuenta**: le falta permiso para
  ver Compras o Liquidaciones de Compra (Transacciones), o Cuentas por Pagar o el
  Reporte de Cartera (Estado de cuenta). También pudo ocultarlas con el botón de
  configurar pestañas de la ficha.
- **La pestaña pide "Guarde el proveedor"**: la ficha es nueva. Al guardarla, la
  pestaña se carga sola.
- **Faltan compras en Transacciones**: sin *acceso total* en Compras solo ve las
  que usted registró; además no se muestran las anuladas o rechazadas ni las del
  otro ambiente (pruebas/producción).
- **Un pago no se despliega al hacer clic**: necesita permiso para ver Egresos.
- **No veo la pestaña Contable**: le falta permiso para ver Configuración
  Contable, o la ocultó con el botón de configurar pestañas.
- **En la pestaña Contable no puedo escribir**: tiene permiso de ver, pero no de
  crear, en Configuración Contable.
- **No veo «Aplicar a documentos ya contabilizados»**: le falta permiso de
  modificar en Configuración Contable, o de ver y modificar en Asientos
  Contables.
- **Cambié la cuenta y un asiento no aparece en la lista**: o ya tiene la cuenta
  nueva, o está entre los que se dejan (período cerrado, corregido a mano,
  migrado, otro ambiente). Despliegue *Se dejan como están* para ver el motivo.

## Historial de cambios

- **2.22** (11-12-2026) — Pestaña **Contable**: nuevo bloque **Aplicar a documentos ya contabilizados** para rehacer, con la configuración de hoy, los asientos de las compras y liquidaciones del proveedor en un rango de fechas, con vista previa de lo que cambia en cada asiento antes de confirmar. Requiere modificar en Configuración Contable y ver y modificar en Asientos Contables.
- **2.21** (11-12-2026) — Corregido el **Estado de cuenta**: las compras con **valores de terceros** (planillas de luz y agua: bomberos, tasa de basura) entraban sin esos valores, así que al pagarlas completas el saldo quedaba por debajo del real o negativo; y las **facturas del proveedor del exterior** registradas en pruebas se sumaban a la deuda. Ahora el saldo coincide con **Cuentas por Pagar**.
- **2.20** (02-12-2026) — Pestaña **Retenciones**: botón **X** para quitar el concepto de renta o de IVA (también con Retroceso/Supr sobre el concepto elegido), y nuevo campo **Serie de la retención** para elegir de qué serie sale la retención automática. Corregido: la retención automática tomaba la primera serie del primer establecimiento aunque no emitiera retenciones (p. ej. una serie solo de reembolsos), y el consecutivo salía de esa serie; ahora usa la serie elegida o la primera con el secuencial de *Retenciones de compras*. Corregido: un proveedor nuevo podía quedar con los conceptos de retención del último proveedor abierto.
- **2.19** (24-11-2026) — Pestaña **Estado de cuenta**: nuevo botón **Mostrar** junto a Limpiar; los datos ya no se cargan al abrir la pestaña ni al cambiar una fecha, sino al pulsarlo. Con *Historial de pagos* activo, el resumen del pie muestra solo el total de pagos. Enlaces **Este mes / Mes pasado / Este año / Año pasado** debajo de las fechas para llenar el período. El **Excel** respeta *Historial de pagos*. Nueva fila fija de **totales y saldo final** al pie de la tabla. Un egreso que paga varias facturas sale ahora en una fila por factura (antes una sola), para que la columna **Saldo** coincida fila por fila con el PDF. La tabla ya no se corta de 20 en 20: muestra todo el período (hasta 500 movimientos por página), para que la última fila sea el saldo final. Nuevo botón **PDF** junto a Excel. *Todos los movimientos / Historial de pagos* pasa a ser el selector **Movimientos**, junto a las fechas.
- **2.18** — El **Estado** de la ficha pasa a ser un interruptor (*Activo*), igual que en Productos y Clientes; la estrella de favorito sigue funcionando. Al guardar aparece el aviso *Guardando / Actualizando proveedor...* mientras el servidor responde.
- **2.17** — *Transacciones*: nueva columna **Det. Adicional** (el texto propio de cada ítem), nueva vista **Por documento** y, con un clic en un documento, una ventana con sus líneas, su **información adicional** y su PDF. El buscador también busca en el detalle adicional (filtro `adicional:`).
- **2.16** — La pestaña **Estado de cuenta** del proveedor carga más rápido cuando se filtra desde una fecha: el saldo anterior y los movimientos salen de una sola consulta en lugar de dos. Los valores no cambian.
- **2.15** — Nueva pestaña **Información** en la ventana del proveedor (solo niveles 2 y 3, solo lectura): quién lo creó y modificó, con fecha y hora, y sus acciones registradas. Ver la guía *Pestaña Información*.
- **2.14** — *Generar pagos pendientes* muestra un aviso de progreso mientras revisa las compras y mientras genera los pagos, para que se sepa que el sistema está trabajando.
- **2.13** — El **Plazo** admite como máximo **3.650 días (10 años)** o su equivalente en meses o años; un valor mayor se rechaza al guardar. Ver [Límite del plazo de crédito](../conceptos/plazo-credito.md).
- **2.12** — Creado desde un documento (compra, egreso, retención, importación…), el proveedor nuevo **se cierra solo y queda seleccionado** en el documento. Desde el listado la ficha sigue sin cerrarse al guardar.
- **2.11** — Anticipos: solo cuentan los egresos del ambiente de la empresa
  (pruebas o producción), igual que en el resto de saldos. Antes un anticipo
  registrado en pruebas seguía sumando en producción.
- **2.10** — La pestaña **Contable** muestra de entrada solo la cuenta del Subtotal de la
  compra; las demás se despliegan con *Mostrar las demás cuentas*.
- **2.9** — La pestaña **Contable** queda solo con las cuentas: sin selector de tipo de
  asiento, indicadores ni botones de copiar, quitar o abrir Configuración Contable.
- **2.8** — Nueva pestaña **Contable** en la ficha: las cuentas del asiento de
  compras y liquidaciones de ese proveedor (reglas por proveedor de
  Configuración Contable) se ven y se editan desde la propia ficha.

- **2.7** — Los botones y enlaces de **PDF** de los documentos preguntan ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **2.6** — Corregido: **Usar mi ubicación (GPS)** en la pestaña *Ubicación* no tomaba la ubicación exacta, sino la primera lectura aproximada del navegador (por red, a cientos de metros) o una guardada en caché. Ahora espera hasta unos 20 segundos a que el GPS fije un punto de ±20 m, muestra la precisión mientras la obtiene, se queda con la lectura más precisa y avisa si la ubicación sigue siendo aproximada (peor que ±100 m).
- **2.5** — Aviso (sin bloquear) cuando la cédula o el RUC no supera el
  dígito verificador; se retira solo si el SRI encuentra el número y se refuerza
  si el SRI no lo encuentra.
- **2.4** — El **pago automático** se genera también al **aprobar** una factura
  del SRI que quedó pendiente de aprobación, por su saldo en ese momento.
  *Generar pagos pendientes* ya no incluye facturas pendientes de aprobación.
- **2.3** — Nuevo buscador del listado: el cuadro ya no despliega sugerencias;
  lo que se escribe se busca en las columnas del listado y en el número de
  cuenta bancaria, salvo Tipo Id., Tipo Empresa, Rela. SRI y Estado (escribir
  `activo`, `si` o `no` ya no filtra esas columnas). Los filtros pasan a una
  **ventana propia** (botón del embudo, se aplican con *Aplicar*) con criterios
  nuevos: tipo de empresa, banco, provincia y ciudad como lista, con/sin correo,
  con/sin ubicación en el mapa, con/sin pago automático, retenciones y sustento
  predeterminados, fecha de registro y usuario que registró. *Relacionado SRI =
  No* ahora incluye a los proveedores sin ese dato (se ven como "No" en la
  tabla). Los filtros activos se ven como etiquetas dentro del cuadro y la tabla
  se atenúa mientras busca.
- **2.2** — El listado se puede **ordenar por hasta tres columnas a la vez**:
  Shift+clic en el título de la segunda columna la encadena a la primera (por
  ejemplo *Ciudad* y, dentro de cada una, la *Razón Social*). Cada encabezado
  activo muestra un número con su prioridad. Nueva sección *Ordenar el listado*.

- **2.1** — Si el mismo contribuyente está cargado **dos veces** —una ficha con la cédula y
  otra con el RUC, que es esa cédula + `001`—, el **Resumen comercial**, las
  **Transacciones** y el **Estado de cuenta** de la ficha muestran el total del
  proveedor, sumando las dos fichas, en vez de la mitad en cada una. Nueva sección
  *Si el mismo proveedor está cargado con cédula y con RUC*.
- **2.0** — Las pestañas de consulta **solo aparecen cuando hay algo que mostrar**:
  *Transacciones* si el proveedor tiene documentos, *Estado de cuenta* si tiene
  movimientos y además el usuario puede ver el **Reporte de Cartera** (antes
  bastaba con Cuentas por Pagar), y la nueva pestaña **Anticipos** si tiene
  anticipos. El estado de cuenta se puede **descargar en Excel** con el período
  que esté viendo.
- **1.9** — La ficha del proveedor ya no tiene barra de desplazamiento propia
  dentro del modal: cuando el contenido no cabe en la pantalla se desplaza el
  modal completo, igual que en Facturas de Venta o Compras.
- **1.8** — *Transacciones* muestra el **IVA de cada línea** (con su tarifa en el
  tooltip) y el total de IVA al pie. Al abrir la ficha de un proveedor, la
  cabecera del modal muestra su **nombre**.
- **1.7** — Las pestañas *Transacciones* y *Estado de cuenta* muestran **20 filas
  por página**, con los botones de avance y el contador de filas arriba a la
  derecha. En el estado de cuenta, el resumen del período pasó al pie, debajo de
  los movimientos.
- **1.6** — La casilla **Parte relacionada** pasó de la pestaña *Comercial* a la
  pestaña *SRI*, junto al sustento tributario: es un dato tributario del anexo,
  no comercial. No cambia cómo se guarda ni el filtro `relacionado:` del listado.
- **1.5** — Pestaña **Transacciones**: productos y servicios comprados al
  proveedor (compras y liquidaciones), en detalle o agrupados por producto, con
  buscador, filtros `clave:valor`, orden por columna y último precio pagado.
  Pestaña **Estado de cuenta**: movimientos con saldo corriendo (mismo cálculo
  que el Reporte de Cartera y Cuentas por Pagar), rango de fechas, vista de
  historial de pagos y detalle del egreso con un clic. La ficha es más ancha
  para dar espacio a estas tablas.
- **1.4** — Razón social, nombre comercial y dirección aceptan hasta 300
  caracteres (antes 200, 200 y 150). Un texto más largo se recorta en vez de
  impedir que el proveedor se cree, que era lo que hacía fallar el registro
  automático de facturas descargadas del SRI.
- **1.3** — El **pago automático** (tanto el de las descargas del SRI como el
  botón *Generar pagos pendientes*) ya cubre los **valores de terceros** de las
  planillas de luz y agua. Antes pagaba solo el importe declarado al SRI y la
  planilla quedaba con unos centavos pendientes. El **saldo por pagar** del
  resumen comercial de la ficha se calcula con el mismo criterio.
- **1.2** — El buscador del listado cubre todas las columnas (incluidas banco,
  tipo de identificación, tipo de empresa, provincia y ciudad), por palabras y sin
  tildes; nuevos filtros `banco:` y `tipo_id:`, y `estado:`/`relacionado:` ya
  funcionan. Copiar un proveedor —o todos— a otra empresa, igual que en Clientes.
- **1.1** — Rango de monto (mínimo y máximo) para el pago automático; pago con
  cheque con número consecutivo y fecha de cobro por días de crédito; botón
  *Generar pagos pendientes*; resumen comercial de solo lectura; la ficha ya no
  se cierra al guardar, se refresca en la misma ventana.
- **1.0** — Versión inicial.
