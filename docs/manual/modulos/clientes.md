---
titulo: Clientes
resumen: Registro de los clientes de la empresa: datos de identificación, búsqueda, permisos y eliminación.
categoria: Ventas
ruta_modulo: modulos/clientes
tipo: modulo
visibilidad: todos
etiquetas: clientes, observaciones, observacion del cliente, notas del cliente, cliente vip, quien solicito el cliente, contable, cuenta contable, cuentas contables, asiento contable, configuracion contable, cuenta por cobrar del cliente, cuenta de ventas del cliente, cliente, cartera, buscar cliente, buscador, filtros, filtrar clientes, clientes sin correo, clientes por ciudad, clientes por vendedor, chips, ordenar por dos columnas, ordenar por ciudad y nombre, ruc, cedula, consumidor final, deudores, cobro automatico, cobros pendientes, forma de cobro, ingreso automatico, cheque, dias de credito, visitas, dias de visita, ruta de visita, rutero, frecuencia de visita, vendedor, preventa, visita del vendedor, horario de atencion, orden de visita, importar clientes, carga masiva, asignar vendedor, transacciones, productos vendidos, servicios vendidos, historial de ventas, que le vendi, ultimo precio, precio de venta, estado de cuenta, kardex, saldo del cliente, historial de cobros, cobros realizados, ingresos, ver ingreso, cedula y ruc, cliente duplicado, proveedor duplicado, identificacion repetida, ruc es la cedula mas 001, mismo tercero dos fichas, estado de cuenta partido, cedula falsa, cedula invalida, cedula incorrecta, ruc invalido, digito verificador, validar cedula, comprobar cedula, imprimir, impresora, detalle adicional, det adicional, informacion adicional, info adicional, por documento, ver factura, ver documento, detalle de la factura, qr de registro, registro por qr, autorregistro, el cliente llena sus datos, formulario para clientes, actualizar datos del cliente, codigo qr clientes, imprimir qr
version: 4.2
orden: 10
estado: activo
---

El módulo de **Clientes** mantiene el registro de las personas y empresas a las
que se les factura. Es la base de las facturas de venta, las proformas, los
cobros y las cuentas por cobrar.

## Qué es y para qué sirve

Cada cliente pertenece a **una empresa**: los clientes registrados en una empresa
no se ven desde otra. Si trabaja con varias empresas, debe registrarlos en cada una.

Un cliente guardado aquí queda disponible en todos los documentos de venta sin
volver a escribir sus datos.

## Cómo se usa

1. Abra el módulo desde el menú *Ventas → Clientes*.
2. Pulse **Nuevo** para registrar un cliente.
3. Complete la identificación (RUC, cédula o pasaporte), el nombre y los datos de contacto.
4. Guarde. El cliente queda disponible de inmediato en facturas y proformas.

La pestaña **General** está ordenada en cuatro filas:

| Fila | Campos |
|---|---|
| 1 | Tipo de identificación, Identificación, Vendedor asignado, Estado |
| 2 | Razón social / Nombre |
| 3 | Correo electrónico, Dirección |
| 4 | Provincia, Ciudad, Teléfono, Plazo (días) |

Para modificar un cliente existente, haga clic sobre su fila en el listado.

**Estado** es un interruptor: encendido (**Activo**) el cliente está activo;
apagado, inactivo.

**Valores por defecto (estrella de favoritos).** Junto a *Tipo de
identificación*, *Estado*, *Provincia*, *Plazo (días)*, *Vendedor
asignado* y *Frecuencia de visita* hay una estrella. Escriba o seleccione el valor que usa casi siempre
y pulse la estrella: cada vez que abra **Nuevo**, ese campo ya vendrá cargado.
Para quitarlo, pulse la estrella otra vez con el mismo valor puesto. El favorito
es por usuario y por empresa.

Al guardar desde el listado de Clientes, la ficha **no se cierra**: se queda
abierta y se refresca con lo que quedó realmente grabado, para que siga
completando pestañas sin volver a buscar el cliente. Mientras se guarda aparece
el aviso **Guardando cliente...** (o **Actualizando cliente...** si ya existía);
espere a que termine.

## Crear un cliente desde un documento (factura, nota, pedido…)

Los documentos que tienen el botón **Registrar nuevo cliente** junto al
buscador (factura de venta, recibo, notas de crédito y débito, retención de
venta, proforma, pedido, guía de remisión, ingreso, suscripción, orden de
lavado o de taller, entre otros) abren esta misma ficha. Al pulsar **Guardar**
con un cliente **nuevo**:

- la ficha **se cierra sola** y vuelve al documento;
- el cliente **ya queda seleccionado** en el documento, con sus datos (correo,
  dirección, vendedor, plazo, etc., según el documento);
- aparece el aviso *«Cliente creado y seleccionado»*.

Solo ocurre si el documento está abierto y todavía se puede editar (por
ejemplo, una factura en borrador). Si después quiere completar más pestañas del
cliente, ábralo desde el listado de Clientes.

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
  corríjalo antes de guardar el cliente.
- Pasaporte, consumidor final e identificación del exterior no tienen este
  cálculo y no muestran aviso.

## Buscar y filtrar el listado

Arriba de la tabla hay un solo grupo: el botón del **embudo**, el cuadro de
búsqueda y los botones de columnas, PDF, Excel y Mapa.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en las columnas del listado:
identificación, razón social, correo, teléfono, dirección, plazo, provincia,
ciudad y vendedor. Además busca en la observación de la ruta de visita y en el
nombre del usuario que registró al cliente. Las columnas **Tipo Id.**,
**Estado** y **Días de visita** no entran en la búsqueda libre: para filtrar por
ellas use la ventana de filtros. Puede escribir varias palabras en cualquier
orden y no importan mayúsculas ni tildes: *garcia quito* encuentra a los García
de Quito. Para limpiar, borre el texto o pulse Escape en el cuadro. Mientras
busca, aparece un **círculo girando** al final del cuadro y la tabla se ve
atenuada.

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios.
Llene los que necesite y pulse **Aplicar**; nada se aplica hasta ese momento.
La ventana solo se cierra con la X, Cancelar, Aplicar o Limpiar filtros.

| Bloque | Filtros |
|--------|---------|
| Identificación | Tipo de identificación (RUC, cédula, pasaporte, consumidor final, exterior), RUC / cédula, razón social, estado (activo / inactivo) |
| Contacto | Correo, con o sin correo registrado, teléfono, dirección |
| Ubicación | Provincia, ciudad, con o sin ubicación en el mapa |
| Comercial | Vendedor, plazo en días (mínimo y máximo), con o sin cobro automático |
| Visitas | Día de visita, frecuencia de visita (semanal, quincenal, mensual), semana del mes |
| Registro | Fecha de registro (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), usuario que registró |

Los selectores de *Provincia*, *Ciudad*, *Vendedor* y *Usuario* listan solo lo
que la empresa ya usa en sus clientes. *Con cobro automático* son los clientes
que tienen una forma de cobro predeterminada en la pestaña Cobros. El filtro
*Día de visita* trae a los clientes que se visitan ese día; para ver la ruta de
un vendedor un día concreto, combine *Vendedor* con *Día de visita*.

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**. La **×** quita solo ese filtro, y con el cuadro vacío la tecla
**Retroceso** quita el último.

**Filtros escritos a mano.** Quien ya conoce la sintaxis `clave:valor` puede
seguir escribiéndola en el cuadro (por ejemplo `dia_visita:lun,mie` para varios
días o `-dia_visita:sabado` para los que **no** se visitan ese día, incluidos
los que no tienen ruta). Los enlaces guardados con esos filtros siguen
funcionando.

El listado permite además mostrar u ocultar columnas, ajustar su ancho y
exportar a PDF y Excel **con la misma búsqueda y filtros** que tenga en
pantalla. Esas preferencias se guardan por usuario.

Para cambiar el ancho, arrastre el borde derecho del título de la columna. El
orden del listado no cambia al hacerlo.

## Ordenar por varias columnas

Pulse el título de una columna para ordenar por ella y vuelva a pulsarlo para
invertir el sentido, como en el resto del sistema. En este listado puede además
**encadenar hasta tres columnas**: mantenga presionada la tecla **Shift** (⇧) y
pulse el título de la segunda columna.

Así, para ver la cartera **agrupada por ciudad** y, dentro de cada ciudad, por
razón social: pulse *Ciudad* y después Shift+clic en *Razón Social*. El número
pequeño junto a cada flecha indica qué columna manda (`1`) y cuál desempata
(`2`). Un tercer Shift+clic sobre la misma columna la saca del orden.

El orden queda guardado para usted y los botones de **PDF** y **Excel** exportan
con ese mismo orden. Los detalles están en *Cómo ordenar los listados*.

## Días de visita del vendedor (pestaña Visitas)

La pestaña **Visitas** define cuándo el vendedor debe pasar por el cliente. Es
opcional: un cliente sin días marcados simplemente no forma parte de ninguna ruta.

| Campo | Obligatorio | Qué significa |
|-------|-------------|---------------|
| Días de visita | No | Los días de la semana en que se visita al cliente. Puede marcar varios |
| Frecuencia | Sí, si marcó días | *Semanal* (todas las semanas), *Quincenal* o *Mensual* |
| Semanas del mes | Sí, si la frecuencia no es semanal | En qué semanas del mes aplica la visita (S1 a S5) |
| Orden en la ruta | No | Secuencia del recorrido del día: el número menor se visita primero |
| Horario en que atienden | No | Franja de atención del cliente, por ejemplo de 08:00 a 11:00 |
| Nota para el vendedor | No | Indicación práctica: por quién preguntar, cómo llegar, restricciones |

### Cómo se combinan

Los días dicen *qué día* y la frecuencia dice *cada cuánto*. Marcar **martes** con
frecuencia **quincenal** y semanas **1 y 3** significa: se visita el martes de la
primera semana y el martes de la tercera semana de cada mes.

Con frecuencia **semanal** el bloque de semanas del mes ni siquiera aparece: se
visita todas las semanas, así que elegirlas no aportaría nada. Al pie de la
pestaña se muestra siempre el resumen de la pauta tal como quedará guardada
(por ejemplo: *Quincenal · Mar · S1, S3 · 08:00-11:00*).

### Cómo se ve en el listado

El listado trae la columna **Días de visita**, con la semana completa como una
matriz de siete letras (L M X J V S D): resaltadas las de visita, en gris el
resto, para poder recorrer la columna de un vistazo. Si la frecuencia no es
semanal, se añade una etiqueta que lo indica. Al pasar el cursor sobre la celda
se ve la pauta completa. Como toda columna, puede ocultarla o ajustar su ancho
desde el engranaje del listado; también sale en el PDF y en el Excel.

> El **orden en la ruta** no se copia al replicar un cliente hacia otra empresa,
> porque depende del vendedor asignado en cada una. Los días, la frecuencia, el
> horario y la nota sí se copian: describen al cliente, no a la empresa.

## Cobro automático (pestaña Cobros)

En la ficha del cliente, la pestaña **Cobros** define cómo se le cobra sin tener
que registrar el ingreso a mano.

| Campo | Para qué sirve |
|-------|----------------|
| Forma de cobro | Activa el cobro automático. Con **Ninguna** no se genera ningún ingreso solo |
| Operación bancaria | Solo si la forma es de tipo banco: depósito, transferencia o cheque |
| Concepto de ingreso | Concepto contable con el que se registra el cobro. Se llena solo con el concepto de **facturas de venta** |
| Monto mínimo / máximo | Rango dentro del cual el saldo del documento entra en el cobro automático |
| Días de crédito | Difiere la fecha de cobro: fecha de emisión del documento + estos días |

Deje vacío el mínimo o el máximo para no aplicar ese límite.

La **Forma de Pago SRI (Predeterminada)** del cliente ya no está en esta pestaña:
se elige en la pestaña **SRI** de la misma ficha.

### Al autorizar una factura

Cuando el cliente tiene **forma de cobro** configurada, cada factura de venta suya
que el SRI autoriza **genera sola su ingreso**, por el saldo real del documento.

Se omite si la forma de cobro fue desactivada, si el saldo queda fuera del rango,
o si la factura ya está cobrada — por ejemplo una venta del POS, que registra su
propio cobro en el momento. Nunca se cobra dos veces el mismo documento.

Si el cobro no se puede registrar, la factura **igual queda autorizada**: el
problema se anota en el registro del sistema, no interrumpe la facturación.

### Cobro con cheque

A diferencia de los pagos a proveedores, el cheque aquí lo entrega el cliente: su
número viene impreso en el documento físico, así que **no se asigna solo**. El
cobro se registra sin número de cheque y con la fecha de cobro diferida por los
días de crédito; complete el número después en el ingreso si lo necesita.

### Generar cobros pendientes

El botón **Generar cobros pendientes**, al pie de la pestaña *Cobros*, registra de
una sola vez los ingresos de las facturas y recibos de venta de ese cliente
**emitidos hasta hoy que todavía tienen saldo**. Sirve para ponerse al día cuando
la forma de cobro se configuró después de que ya se habían emitido documentos.

Antes de hacer nada le muestra **cuántos cobros son y por qué monto total**, con
el detalle de los documentos, y pide confirmación.

Cobra el **saldo real** de cada documento: el importe menos lo ya cobrado, menos
las retenciones que le hizo el cliente, menos las notas de crédito. Es el mismo
saldo que ve en Cuentas por Cobrar y en el selector de documentos de Ingresos.
Quedan fuera los documentos que no entran en el rango de monto; el aviso le dice
cuántos son.

Cada cobro se registra por separado: si uno falla —por ejemplo, porque su período
contable está cerrado— los demás igual se generan y se le informa cuál falló y por
qué. El botón solo aparece si el cliente ya está guardado, tiene forma de cobro
configurada y usted tiene permiso para crear ingresos.

> Los **saldos iniciales** de cartera no entran en el cobro automático: se cobran
> desde el módulo Ingresos, para revisarlos uno a uno.

## Transacciones: productos y servicios vendidos

La pestaña *Transacciones* lista lo que se le ha vendido al cliente a partir de sus
**facturas de venta**, **recibos de venta** y **notas de crédito**. Es de solo
lectura.

Tiene tres vistas:

| Vista | Qué muestra |
|-------|-------------|
| Detalle | Una fila por línea de documento: fecha, tipo y número del documento, código, descripción, **Det. Adicional**, cantidad, precio unitario, descuento, subtotal e IVA |
| Por producto | Una fila por producto o servicio (mismo código y descripción): veces vendido, cantidad total, último precio, fecha de la última venta y total |
| Por documento | Una fila por factura, recibo o nota de crédito: fecha, tipo, número, cuántos ítems tiene, subtotal, IVA y total del documento. El ícono de comentario junto a los ítems indica que alguno trae detalle adicional |

La columna **Det. Adicional** es el texto propio de cada ítem que se escribió en
la factura o el recibo (por ejemplo una serie, un lote o una observación). Si es
largo se recorta con «…»; al pasar el cursor se ve completo. Las notas de
crédito no tienen detalle adicional por ítem.

Las **notas de crédito** se ven en rojo y **restan** en cantidades y totales,
porque son devoluciones o descuentos posteriores. No aparecen los documentos en
borrador, anulados ni los que el SRI no aceptó; tampoco los recibos ya
convertidos en factura, para no contar dos veces la misma venta.

El **subtotal** de cada línea va **sin impuestos** y a su lado se muestra el
**IVA** de esa misma línea; al pasar el cursor por encima se ve la tarifa
aplicada (por ejemplo 15 %). Al pie de la tabla se totalizan los dos: el neto sin
impuestos y el IVA del conjunto que esté viendo filtrado.

Haga clic en el título de una columna para ordenar por ella; otro clic invierte
el orden. La tabla muestra **20 filas por página**; para avanzar, use las flechas
de la derecha (al lado se ve cuántas filas está viendo del total).

La pestaña **solo aparece** si el cliente tiene documentos: a un cliente al que
todavía no se le ha vendido nada no se le muestra esta pestaña.

### Ver el detalle de un documento

En la vista **Por documento** haga clic en la fila; en la vista **Detalle**, en
el número del documento. Se abre una ventana de solo lectura, encima de la
ficha, con:

- los datos del documento: tipo, número, fecha de emisión, autorización (en
  facturas y notas de crédito) y, en las notas de crédito, la factura que
  modifican y el motivo;
- todas sus líneas, cada una con su **Det. Adicional**, y los totales (subtotal
  sin impuestos, descuento, IVA y total del documento);
- la **Información adicional** del documento (los campos adicionales que se
  agregaron al emitirlo);
- el botón **PDF** del documento.

La ventana respeta los mismos permisos que la pestaña: solo abre documentos que
usted puede ver en Facturas, Recibos o Notas de Crédito de venta.

### Buscar en las transacciones

El buscador de la pestaña encuentra por **palabras sueltas**, en cualquier orden
y sin distinguir tildes ni mayúsculas, en el código, la descripción, el detalle
adicional y el número y tipo de documento.

También acepta filtros por campo con la sintaxis `clave:valor`:

| Filtro | Ejemplo | Qué hace |
|--------|---------|----------|
| `producto:` (o `descripcion:`, `servicio:`) | `producto:arroz` | Busca solo en la descripción |
| `codigo:` | `codigo:7861` | Busca solo en el código |
| `documento:` | `documento:000123` | Número del documento |
| `tipo:` | `tipo:credito` o `-tipo:credito` | Tipo de documento; el `-` lo excluye |
| `fecha:` | `fecha:2026-08` o `fecha:2026-01..2026-03` | Año, mes, día o rango |
| `precio:` | `precio:>10` | Precio unitario |
| `cantidad:` | `cantidad:1..5` | Cantidad |
| `total:` (o `subtotal:`) | `total:>=100` | Subtotal de la línea |
| `adicional:` | `adicional:serie` o `-adicional:serie` | Busca solo en el detalle adicional de los ítems; el `-` lo excluye |

En la vista **Por documento** el buscador muestra los documentos que tienen
alguna línea que coincide; los ítems, el subtotal y el IVA de la fila cuentan
solo esas líneas, y el total es siempre el del documento completo.

## Estado de cuenta e historial de cobros

La pestaña *Estado de cuenta* muestra en orden cronológico todo lo que suma a la
deuda del cliente (**cargos**: facturas, recibos, notas de débito y saldos
iniciales) y todo lo que la baja (**abonos**: cobros, retenciones y notas de
crédito), con el **saldo corriendo** fila por fila. Es el mismo cálculo del
*Reporte de Cartera*, que sigue las reglas de **Cuentas por Cobrar**.

La pestaña **solo aparece** si se cumplen dos cosas: que el usuario tenga acceso
al **Reporte de Cartera** (de donde sale el cálculo) y que el cliente tenga
movimientos. El botón **Excel** descarga exactamente lo que está viendo —los
movimientos del período elegido, con el saldo de cada fila y el resumen— en una
hoja de cálculo.

Al abrir la pestaña **no se consulta nada todavía**: elija el período si lo
necesita y pulse **Mostrar**. Recién entonces aparecen los movimientos y el
resumen.

Al pie, debajo de los movimientos, se resumen los totales del período: ventas y
cargos, cobros, retenciones y notas de crédito, y el saldo por cobrar.

- **Desde / Hasta**: limitan el período. Con *Desde*, la primera fila es el
  **saldo anterior** a esa fecha, así el saldo final sigue siendo el real.
  Cambiar una fecha no actualiza la pantalla: hay que pulsar **Mostrar** (o
  Enter sobre la fecha).
- **Este mes / Mes pasado / Este año / Año pasado**: enlaces debajo de las
  fechas que llenan *Desde* y *Hasta* con ese período. Solo ponen las fechas;
  después pulse **Mostrar**.
- **Mostrar**: consulta el estado de cuenta con las fechas elegidas; sin fechas
  trae toda la historia del cliente.
- **Limpiar** (borrador): quita las fechas y vacía lo que se estaba viendo;
  vuelva a pulsar **Mostrar**.
- **Movimientos** (selector junto a las fechas): *Todos los movimientos* o
  **Historial de cobros**, que deja a la vista solo los cobros (ingresos). El saldo de
  cada fila sigue siendo el que quedó después de ese cobro. El resumen del pie
  también cambia: queda **solo el total de cobros** del período; los cargos, las
  retenciones y notas de crédito y los saldos se ocultan hasta volver a *Todos
  los movimientos*. El **Excel** también sale solo con los cobros.
- **PDF**: genera el estado de cuenta del período en PDF y pregunta si quiere
  imprimirlo, descargarlo o verlo. Es el mismo documento del *Reporte de
  Cartera* y trae todos los movimientos del período, aunque esté activo
  *Historial de cobros*.
- **Correo**: envía el estado de cuenta por cobrar del cliente con el período de
  las fechas. Se abre una ventana con el **correo de la ficha ya puesto**, que
  puede cambiar o completar (varios correos separados por coma), y la opción de
  adjuntar PDF, Excel o ambos. El adjunto es el mismo estado de cuenta del
  *Reporte de Cartera* y lleva siempre todos los movimientos del período, aunque
  esté activo *Historial de cobros*. Cambiar el correo aquí no modifica la ficha.

La última fila de la tabla, fija al pie, muestra los **totales y el saldo final
del período**: es el mismo saldo de la tarjeta del resumen. El saldo de cada
fila es el que había **a esa fecha**.

La tabla muestra **todos los movimientos del período** y se recorre con su barra
de desplazamiento, así la última fila es el saldo final. Solo si el período pasa
de 500 movimientos se reparte en páginas (flechas arriba a la derecha) y una fila
avisa que hay más. Los totales del pie y el saldo anterior corresponden siempre a
**todo el período filtrado**.

### Ver un ingreso con un clic

Cada cobro es un **ingreso**. Haga **clic en la fila del cobro** y se despliega
debajo su detalle: número, fecha, concepto, documentos que cobró, formas de cobro
(banco, cheque, referencia) y quién lo registró. El botón rojo de PDF descarga el
comprobante de ingreso. Otro clic en la fila lo pliega.

Un ingreso que cobra varias facturas del cliente aparece en **una fila por cada
factura cobrada**, cada una con su abono y su saldo, igual que en el PDF del
estado de cuenta. Cualquiera de esas filas despliega el mismo ingreso.

## Anticipos

La pestaña *Anticipos* muestra el dinero que el cliente entregó por adelantado y
cuánto le queda **a favor**. Cada fila es un movimiento, con el saldo corriendo:

| Movimiento | Qué es | Efecto |
|------------|--------|--------|
| Saldo inicial | El anticipo con el que arrancó el sistema (módulo *Saldos iniciales*) | Suma |
| Anticipo recibido | Un ingreso registrado con un concepto de tipo *anticipo de cliente* | Suma |
| Aplicado a un cobro | Un cobro pagado con la forma de cobro tipo *anticipo* | Resta |

Al pie se ven los tres totales: lo recibido, lo ya aplicado y el **saldo a favor**.
Ese saldo es el mismo que aparece al elegir la forma de cobro *anticipo* mientras
se registra un cobro: sale de la misma fórmula, así que no puede discrepar.

Solo cuentan los ingresos y egresos del **ambiente** en que trabaja la empresa
(pruebas o producción): un anticipo registrado mientras la empresa estaba en
pruebas no suma ni se aplica en producción. Los saldos iniciales sí cuentan siempre.

La pestaña **solo aparece** si el cliente tiene anticipos y el usuario puede ver
**Ingresos**, que es donde se registran.

## Si el mismo cliente está cargado con cédula y con RUC

Un mismo contribuyente puede tener **dos fichas**: una con la **cédula** (10
dígitos) y otra con el **RUC** (13 dígitos), que en las personas naturales es esa
cédula seguida de **001** —por ejemplo `1717136574` y `1717136574001`—. Al abrir
cualquiera de las dos, las consultas de la ficha muestran **el total del
cliente**, no solo lo de esa fila:

- **Resumen comercial**: los documentos y el total vendido suman las dos fichas.
- **Transacciones**: lista los productos y servicios de los documentos de ambas.
- **Estado de cuenta**: un solo kardex, con el saldo real (el mismo que muestran
  Cuentas por cobrar y el Reporte de Cartera).

Los **datos de la ficha** (nombre, dirección, correo…) siguen siendo los de la
fila que abrió, y **no se fusiona nada**: son dos registros y se pueden editar o
eliminar por separado. La pestaña **Anticipos** tampoco se suma, se queda en la
ficha: es el saldo que se consume al registrar un cobro, y ahí cada ficha
tiene el suyo.

## Cuentas contables del cliente (pestaña Contable)

Si usted puede ver **Configuración Contable**, la ficha muestra la pestaña
**Contable**. Ahí se configuran las cuentas con las que se arma el asiento de
los documentos de venta **de este cliente**, sin salir de la ficha. Es la misma
regla por cliente de *Configuración Contable → Reglas por Clientes*: lo que
cambie aquí se ve allá y viceversa.

- Las cuentas son las del asiento de *Ventas con Factura* (facturas y notas de
  crédito). Las de *Recibos de Venta* del cliente se configuran en
  *Configuración Contable → Reglas por Clientes*.
- De entrada solo se ve la cuenta de **ventas** (Subtotal), que es la que
  normalmente cambia de un cliente a otro. Para personalizar el resto (cuenta
  por cobrar, costo, inventario, descuento, IVA por tarifa, etc.) use **Mostrar
  las demás cuentas (N)**; se reparten en dos columnas, **Debe** y **Haber**.
  Los conceptos que ya tienen cuenta propia o que no tienen cuenta en ningún
  lado se ven siempre.
- Si el concepto tiene cuenta propia del cliente, se ve escrita. Si no, el
  campo muestra en gris la cuenta de la configuración **General** que se usará.
  Los conceptos en **rojo** no tienen cuenta ni aquí ni en General: el asiento
  quedaría incompleto.
- Escriba parte del código o del nombre de la cuenta y elíjala de la lista: se
  **guarda al instante**. Para quitarla, borre el campo (Retroceso o Suprimir
  la borra de una vez) o use la papelera de la fila.
- Para copiar de una vez las cuentas de General o quitar todas las cuentas
  propias del cliente, use *Configuración Contable → Reglas por Clientes*.

> Importante: en cuanto el cliente tiene **una sola** cuenta propia (sin contar
> las de IVA), todo el documento se contabiliza con sus cuentas; lo que no le
> haya asignado toma la General y ya no se reparte por producto, categoría,
> marca ni tipo de producción. El IVA por tarifa sigue su propia cascada.

Con la ficha nueva (sin guardar) la pestaña pide primero guardar el cliente.

## QR de registro: que el cliente escriba sus datos

El botón **QR de registro**, junto a **Mapa**, abre el código QR de la empresa.
El cliente lo escanea con su celular, llena sus datos y queda registrado en
Clientes al instante, sin que nadie los digite. Es **un solo QR para toda la
empresa**: sirve en todos los establecimientos.

En la ventana puede:

- Ver el QR y el **enlace** (con el botón para copiarlo y mandarlo, por ejemplo,
  por WhatsApp).
- Personalizar el **Título** y el **Mensaje** del impreso. Se muestran en la
  hoja impresa y arriba del formulario que ve el cliente.
- **Imprimir QR**: genera una hoja A4 con el logo, el nombre de la empresa, el
  título, el mensaje y el código, y pregunta si quiere imprimir, descargar o ver.
- Apagar **QR activo**: el enlace deja de funcionar (el cliente ve *«Este enlace
  no está disponible o ha sido desactivado.»*). Al volver a encenderlo funciona
  el mismo QR impreso.
- Ver cuántos registros llegaron por QR (total, hoy, nuevos y actualizados).

Guía completa, con lo que ve el cliente y sus reglas:
[QR de registro de clientes](guias/qr-registro-clientes).

## Crear clientes por WhatsApp (Char)

Con el asistente de WhatsApp, quien tenga permiso de **Crear** en Clientes puede registrar un
cliente nuevo escribiéndole a Char: nombre, cédula/RUC/pasaporte y correo (teléfono y dirección
opcionales). Se aplican las mismas validaciones de esta pantalla, no se duplica una
identificación existente y el cliente se crea solo al responder **SÍ**, con plazo 0 días. Queda
en el historial de cambios como creado por ese usuario. Detalle en la guía *Usar el asistente por
WhatsApp*.

## Carga masiva desde Excel

En *Configuración → Importador desde Excel* la entidad **Clientes** permite
cargar o actualizar clientes en bloque (se reconocen por identificación). La
plantilla incluye al final la columna opcional **VENDEDOR**, donde se escribe la
identificación o el nombre exacto del vendedor asignado; la hoja de consulta
*Vendedores* del mismo archivo lista los que existen en la empresa. Si la celda
va vacía, un cliente que ya existía conserva su vendedor. Detalle y errores
frecuentes en la guía *Importar datos desde Excel*.

## Permisos

Lo que puede hacer cada persona depende de los permisos asignados al submódulo:

- **Ver**: consultar el listado.
- **Crear**, **Modificar**, **Eliminar**: las acciones correspondientes.
- **Acceso total**: ver los clientes de toda la empresa. Sin este permiso, cada
  usuario ve únicamente *los clientes que él mismo creó*.

Si no ve clientes que sabe que existen, lo más probable es que le falte el
permiso de acceso total.

Las pestañas de consulta de la ficha dependen de los permisos de los módulos de
donde salen sus datos:

- **Transacciones**: aparece si puede ver **Facturas de Venta**, **Recibos de
  Venta** o **Notas de Crédito**, y solo trae los documentos de los módulos que
  puede ver. Sin *acceso total* en uno de ellos, de ese módulo ve únicamente los
  documentos que usted registró.
- **Estado de cuenta**: aparece si puede ver **Cuentas por Cobrar** o el
  **Reporte de Cartera**. Para desplegar un cobro hace falta, además, permiso
  para ver **Ingresos**.
- **Contable**: aparece si puede ver **Configuración Contable**. Para asignar
  cuentas hace falta permiso de **crear** en ese módulo (sin él, la pestaña es
  de solo lectura), y para quitarlas, permiso de **eliminar**. La búsqueda de
  cuentas usa el **Plan de Cuentas**, que también debe poder ver.

## Eliminar un cliente

La eliminación es **lógica**: el cliente deja de aparecer en los listados pero no
se borra de la base de datos, y los documentos que ya lo referencian siguen
intactos. Toda eliminación queda registrada en la auditoría del sistema con el
usuario y la fecha.

## Errores frecuentes

- **"… el máximo permitido es 3.650 días (10 años)"**: el plazo escrito es demasiado
  grande (suele ser un teléfono o una fecha escrita en ese campo). Corrija el valor. Ver
  [Límite del plazo de crédito](../conceptos/plazo-credito.md).
- **«Ubicación aproximada» al usar el botón GPS / el punto del mapa no es el lugar real**: el dispositivo no está usando GPS (apagado, bajo techo o un computador de escritorio, que ubica por la red a cientos de metros). Active el GPS, dé permiso de ubicación precisa al navegador y vuelva a pulsar **Usar mi ubicación (GPS)**, o arrastre el marcador hasta el punto exacto antes de guardar.
- **Aviso ámbar «Cédula incorrecta, revisar.»**: revise el número, lo más
  probable es un dígito mal digitado. Si está seguro de que es correcto (el SRI lo
  encuentra, o el documento físico lo confirma), puede guardar igual: el aviso no
  bloquea.
- **No aparece en la factura**: verifique que el cliente esté en la misma empresa
  en la que está facturando.
- **No puedo editarlo**: le falta el permiso de modificar, o el cliente lo creó
  otro usuario y usted no tiene acceso total.
- **«Indique la frecuencia de visita»**: marcó días de visita pero no eligió cada
  cuánto se repiten. Elija semanal, quincenal o mensual, o quite los días con el
  botón *Limpiar* si este cliente no lleva ruta.
- **«Con frecuencia quincenal debe indicar al menos una semana del mes»**: falta
  marcar en qué semanas aplica. Solo la frecuencia semanal se guarda sin semanas.
- **No veo las pestañas Transacciones o Estado de cuenta**: le falta permiso para
  ver Facturas, Recibos o Notas de Crédito (Transacciones), o Cuentas por Cobrar
  o el Reporte de Cartera (Estado de cuenta). También pudo ocultarlas con el
  botón de configurar pestañas de la ficha.
- **La pestaña pide «Guarde el cliente»**: la ficha es nueva. Al guardarla, la
  pestaña se carga sola.
- **Faltan ventas en Transacciones**: sin *acceso total* en Facturas de Venta
  solo ve las que usted registró; además no se muestran las anuladas, en
  borrador o no aceptadas por el SRI, ni las del otro ambiente
  (pruebas/producción).
- **Un cobro no se despliega al hacer clic**: necesita permiso para ver Ingresos.
- **No veo la pestaña Contable**: le falta permiso para ver Configuración
  Contable, o la ocultó con el botón de configurar pestañas.
- **En la pestaña Contable no puedo escribir**: tiene permiso de ver, pero no de
  crear, en Configuración Contable.

## Observaciones del cliente (pestaña Comercial)

En la pestaña **Comercial** de la ficha, debajo del resumen de ventas, está el campo
**Observaciones**: un texto libre de hasta 1.000 caracteres para anotar lo que el
equipo deba saber del cliente. Por ejemplo, quién solicitó crearlo, que es un
cliente VIP o cómo hay que atenderlo.

Cada vez que se escribe o se cambia la observación, el sistema anota en el
historial del cliente **quién** lo hizo, **cuándo**, qué texto había antes y cuál
quedó, igual que con el nombre o cualquier otro dato. Se consulta en la pestaña
**Información** de la ficha (niveles 2 y 3).

Es una **nota interna**: no sale en facturas, proformas ni en ningún otro
documento. Se guarda con el botón Guardar de la ficha, queda en el historial de
cambios del cliente y **no se copia** al replicar el cliente a otra empresa.

## Historial de cambios

- **4.2** (24-12-2026) — Corregido: al arrastrar el borde de una columna para cambiar su ancho, el listado ya no se reordena. Aplica a todos los listados con columnas ajustables.
- **4.1** (18-12-2026) — Los clientes también se pueden crear por WhatsApp con el asistente Char, con las mismas validaciones.
- **4.0** (26-11-2026) — Nuevo botón **QR de registro** junto a Mapa: un QR por empresa para que el cliente registre o actualice sus datos desde el celular, con título y mensaje personalizables e impresión del QR.
- **3.9** (24-11-2026) — Pestaña **Estado de cuenta**: nuevo botón **Mostrar** junto a Limpiar; los datos ya no se cargan al abrir la pestaña ni al cambiar una fecha, sino al pulsarlo. Con *Historial de cobros* activo, el resumen del pie muestra solo el total de cobros. Enlaces **Este mes / Mes pasado / Este año / Año pasado** debajo de las fechas para llenar el período. El **Excel** respeta *Historial de cobros*. Nueva fila fija de **totales y saldo final** al pie de la tabla. Un ingreso que cobra varias facturas sale ahora en una fila por factura (antes una sola), para que la columna **Saldo** coincida fila por fila con el PDF. La tabla ya no se corta de 20 en 20: muestra todo el período (hasta 500 movimientos por página), para que la última fila sea el saldo final. Nuevo botón **PDF** junto a Excel. *Todos los movimientos / Historial de cobros* pasa a ser el selector **Movimientos**, junto a las fechas. Nuevo botón **Correo** para enviar el estado de cuenta, con el correo del cliente editable antes de enviar.
- **3.8** — El **Estado** de la ficha pasa a ser un interruptor (*Activo*), igual que en Productos; la estrella de favorito sigue funcionando. Al guardar aparece el aviso *Guardando / Actualizando cliente...* mientras el servidor responde.
- **3.7** — Nuevo campo **Observaciones** en la pestaña *Comercial* de la ficha: nota interna del cliente (quién pidió crearlo, cliente VIP, cómo atenderlo). Sus cambios quedan en el historial del cliente (quién, cuándo, antes y después).
- **3.6** — Nueva pestaña **SRI** en la ventana del cliente: ahí pasa la **Forma de Pago SRI (Predeterminada)**, que antes estaba en *Cobros*. En *Cobros*, la primera opción de **Forma de Cobro** ahora dice **Ninguna** (sin cobro automático). El **Concepto de ingreso predeterminado** ahora se llena solo con el de facturas de venta cada vez que se abre la ficha; antes quedaba vacío desde la segunda ficha abierta.
- **3.5** — *Transacciones*: nueva columna **Det. Adicional** (el texto propio de cada ítem), nueva vista **Por documento** y, con un clic en un documento, una ventana con sus líneas, su **información adicional** y su PDF. El buscador también busca en el detalle adicional (filtro `adicional:`). Igual que en la ficha de proveedores.
- **3.4** — La pestaña **Estado de cuenta** del cliente carga más rápido cuando se filtra desde una fecha: el saldo anterior y los movimientos salen de una sola consulta en lugar de dos. Los valores no cambian.
- **3.3** — Nueva pestaña **Información** en la ventana del cliente (solo niveles 2 y 3, solo lectura): quién lo creó y modificó, con fecha y hora, y sus acciones registradas. Ver la guía *Pestaña Información*.
- **3.2** — Pestaña **General** del modal reordenada: identificación, vendedor y estado en la primera fila; razón social sola; correo y dirección; y provincia, ciudad, teléfono y plazo en la última fila.
- **3.1** — El **Plazo de Crédito (Días)** admite como máximo **3.650 días (10 años)**; un valor mayor (p. ej. un teléfono escrito por error) se rechaza al guardar. Ver [Límite del plazo de crédito](../conceptos/plazo-credito.md).
- **3.0** — Creado desde un documento (factura, nota, retención, pedido…), el cliente nuevo se **cierra solo y queda seleccionado** en el documento. Desde el listado de Clientes la ficha sigue sin cerrarse al guardar.
- **2.9** — Anticipos: solo cuentan los ingresos del ambiente de la empresa
  (pruebas o producción), igual que en el resto de saldos. Antes un anticipo
  registrado en pruebas seguía sumando en producción.
- **2.8** — La pestaña **Contable** muestra de entrada solo la cuenta de ventas; las demás
  se despliegan con *Mostrar las demás cuentas*.
- **2.7** — La pestaña **Contable** queda solo con las cuentas de *Ventas con Factura*:
  sin selector de tipo de asiento, indicadores ni botones de copiar, quitar o abrir
  Configuración Contable. *Recibos de Venta* se configura desde Configuración Contable.
- **2.6** — Nueva pestaña **Contable** en la ficha: las cuentas del asiento de
  facturas/notas de crédito y de recibos de venta de ese cliente (reglas por
  cliente de Configuración Contable) se ven y se editan desde la propia ficha.

- **2.5** — Los botones y enlaces de **PDF** de los documentos preguntan ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **2.4** — Corregido: **Usar mi ubicación (GPS)** en la pestaña *Ubicación* no tomaba la ubicación exacta, sino la primera lectura aproximada del navegador (por red, a cientos de metros) o una guardada en caché. Ahora espera hasta unos 20 segundos a que el GPS fije un punto de ±20 m, muestra la precisión mientras la obtiene, se queda con la lectura más precisa y avisa si la ubicación sigue siendo aproximada (peor que ±100 m).
- **2.3** — Aviso (sin bloquear) cuando la cédula o el RUC no supera el
  dígito verificador; se retira solo si el SRI encuentra el número y se refuerza
  si el SRI no lo encuentra.
- **2.2** — Estrella de favoritos en *Plazo de Crédito (Días)* y *Vendedor
  asignado*: los valores marcados se precargan al crear un cliente nuevo.
- **2.1** — Nuevo buscador del listado: el cuadro ya no despliega sugerencias;
  lo que se escribe se busca en todas las columnas del listado (identificación,
  razón social, correo, teléfono, dirección, plazo, provincia, ciudad y
  vendedor), salvo Tipo Id., Estado y Días de visita. Los filtros pasan a una
  **ventana propia** (botón del embudo, se aplican con *Aplicar*) con criterios
  nuevos: con/sin correo, provincia, ciudad y vendedor como lista, con/sin
  ubicación en el mapa, con/sin cobro automático, día, frecuencia y semana de
  visita, fecha de registro y usuario que registró. Los filtros activos se ven
  como etiquetas dentro del cuadro y la tabla se atenúa mientras busca. Los
  buscadores de cliente de facturas, pedidos y demás documentos no cambian.
- **2.0** — El listado se puede **ordenar por hasta tres columnas a la vez**:
  Shift+clic en el título de la segunda columna la encadena a la primera (por
  ejemplo, agrupar por *Ciudad* y dentro ordenar por *Razón Social*). Cada
  encabezado activo muestra un número con su prioridad. El orden se guarda por
  usuario y se respeta al exportar a PDF y Excel. Nueva sección *Ordenar por
  varias columnas* y artículo *Cómo ordenar los listados*.
- **1.9** — Si el mismo contribuyente está cargado **dos veces** —una ficha con la cédula y
  otra con el RUC, que es esa cédula + `001`—, el **Resumen comercial**, las
  **Transacciones** y el **Estado de cuenta** de la ficha muestran el total del
  cliente, sumando las dos fichas, en vez de la mitad en cada una. Nueva sección
  *Si el mismo cliente está cargado con cédula y con RUC*.
- **1.8** — Las pestañas de consulta **solo aparecen cuando hay algo que mostrar**:
  *Transacciones* si el cliente tiene documentos, *Estado de cuenta* si tiene
  movimientos y además el usuario puede ver el **Reporte de Cartera** (antes
  bastaba con Cuentas por Cobrar), y la nueva pestaña **Anticipos** si tiene
  anticipos. El estado de cuenta se puede **descargar en Excel** con el período
  que esté viendo.
- **1.7** — La ficha del cliente ya no tiene barra de desplazamiento propia dentro
  del modal: cuando el contenido no cabe en la pantalla se desplaza el modal
  completo, igual que en Facturas de Venta o Compras.
- **1.6** — *Transacciones* muestra el **IVA de cada línea** (con su tarifa en el
  tooltip) y el total de IVA al pie. Al abrir la ficha de un cliente, la cabecera
  del modal muestra su **nombre**.
- **1.5** — Las pestañas *Transacciones* y *Estado de cuenta* muestran **20 filas
  por página**, con los botones de avance y el contador de filas arriba a la
  derecha. En el estado de cuenta, el resumen del período pasó al pie, debajo de
  los movimientos.
  Además, el estado de cuenta abre mucho más rápido: el cruce de las notas de
  crédito/débito y de las retenciones con su factura ya no recalcula el número de
  cada factura por cada documento (ver *Reporte de Cartera*).
- **1.4** — Pestaña **Transacciones**: productos y servicios vendidos al cliente
  (facturas, recibos y notas de crédito), en detalle o agrupados por producto,
  con buscador, filtros `clave:valor`, orden por columna y último precio.
  Pestaña **Estado de cuenta**: movimientos con saldo corriendo (mismo cálculo
  que el Reporte de Cartera y Cuentas por Cobrar), rango de fechas, vista de
  historial de cobros y detalle del ingreso con un clic. La ficha es más ancha
  para dar espacio a estas tablas.
- **1.3** — Carga masiva desde Excel: la plantilla de clientes admite la columna
  VENDEDOR para asignar el vendedor por identificación o nombre.
- **1.2** — Pestaña *Visitas*: días de visita del vendedor, frecuencia (semanal,
  quincenal, mensual), semanas del mes, orden dentro de la ruta, horario de
  atención y nota para el vendedor. Columna *Días de visita* en el listado, en el
  PDF y en el Excel, y filtros de búsqueda `dia_visita:`, `frecuencia:` y
  `semana_visita:`.
- **1.1** — Cobro automático al autorizar la factura de venta; rango de monto
  (mínimo y máximo); cobro con cheque y fecha diferida por días de crédito;
  botón *Generar cobros pendientes*; la ficha ya no se cierra al guardar, se
  refresca en la misma ventana.
- **1.0** — Versión inicial.
