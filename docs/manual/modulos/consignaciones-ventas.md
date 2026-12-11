---
titulo: Consignaciones de venta
resumen: Mercadería entregada a un cliente que sigue siendo de la empresa hasta que se vende.
categoria: Ventas
ruta_modulo: modulos/consignaciones-ventas
tipo: modulo
visibilidad: todos
etiquetas: consignacion, columnas por cliente, personalizar pdf de consignacion, caducidad solo para algunos clientes, ocultar columnas del pdf, consignaciones, unidad de medida, cajas, caja, ciento, docena, consignar por caja, salen unidades en vez de cajas, medida, buscar consignacion, buscador, filtros, filtrar consignaciones, buscar por producto, buscar por lote, buscar por NUP, chips, asesor, vendedor, vendedor del cliente, asesor automatico, mercaderia en consignacion, entrega, deposito, liquidar, facturar consignacion, numeracion por fecha, numero con el año, reiniciar numeracion, reinicio anual, reinicio mensual, correlativo por año, correlativo por mes, modo de numeracion, cargar desde pedido, llamar pedido, stock por lote, stock del lote, el stock no se actualiza, lote, vencimiento, caducidad, fecha de vencimiento, NUP, acceso total, registros propios, solo mis documentos, quien ve que, permiso actualizar, no puedo guardar, boton guardar no aparece, no tengo permiso para esta accion, demora al guardar, guardar lento, se queda guardando, estado del pedido, pedido procesado, pedido pendiente, eliminar consignacion, editar consignacion, no puedo eliminar la consignacion, documentos relacionados, el stock no volvio, devolver stock, costo promedio, kardex anulado, pestana pedidos, pedidos relacionados, pedido de la consignacion, pendiente del pedido, asiento no generado, faltan cuentas, asiento incompleto, aparecen documentos que no busque, resultados que no corresponden, buscar por producto en el listado, codigo del producto, codigo de producto, ver codigo, NUP repetido, nup duplicado, serie repetida, el nup no puede repetirse, mismo nup dos productos, nup por lote, cada unidad su nup, numero de serie repetido, el modal se cierra al guardar, no se cierra el modal, seguir en la consignacion, imprimir despues de guardar, guardar y seguir, no contabilizar consignaciones, sin asiento de consignacion, apagar asiento, modulos que contabilizan, enfoque sin reclasificacion, consignacion sin asiento, aviso de asientos pendientes, asiento de documento anulado, asiento sigue contabilizado, no se anulo el asiento, no se pudo anular el asiento contable, consignacion duplicada, pedido consignado dos veces, dos consignaciones del mismo pedido, ya tiene consignado, saldo del pedido, pedido en dos ventanas, doble clic, guardar dos veces, se guardo dos veces, no se recibio respuesta del servidor, error al guardar, varias bodegas, distintas bodegas, bodega por producto, bodega por linea, bodega por fila, cambiar de bodega, bodega de despacho, se borran los productos al cambiar de bodega, se pierden los productos agregados, sacar de otra bodega, telefono del cliente en el pdf, telefono en la consignacion, anular consignacion, consignacion anulada, anular devuelve el stock, reactivar consignacion anulada, no descuenta inventario, facturacion afecta al inventario, producto no inventariable en consignacion, no puedo buscar clientes, no aparecen clientes, buscar cliente, crear cliente, nuevo cliente, registrar cliente desde la consignacion, usuario nivel 1 no ve clientes, consignacion migrada, asiento migrado, corregir asiento migrado, no deja modificar el asiento
version: 1.57
orden: 45
estado: activo
---

Una **consignación** es mercadería entregada a un cliente que **sigue siendo de la
empresa** hasta que él la vende. No es una venta: es un traslado de custodia.

Por eso no genera factura al entregarla; la factura llega después, cuando el
cliente reporta lo vendido.

## El recorrido

1. **Entrega**: se registra qué se le deja al cliente.
2. **Seguimiento**: se controla qué le queda y qué vendió.
3. **Facturación**: lo vendido se factura desde el módulo de facturación de
   consignaciones.

## La entrega

Al registrar la entrega queda constancia de la mercadería, la fecha y el cliente.
Cuando la entrega se hace desde la aplicación móvil, se guarda además la
evidencia: ubicación, hora y firma de quien recibe.

Marcar una entrega como realizada desde la web también deja registro del usuario,
la hora y el canal.

### Las líneas de productos

Cada línea del modal empieza con el **código** del producto, en su propia columna,
y al lado el nombre. El código se llena solo al elegir el producto, ya sea
buscándolo por nombre o por código, o al cargarlo desde un pedido. No se escribe
a mano: sale del catálogo de productos. La pestaña **Resumen** también muestra el
código antes del nombre de cada producto.

### Consignar en cajas, cientos o docenas (unidad de medida)

Con **Empresa → Facturación → Mostrar unidad de medida** activo, cada línea muestra la
columna **Medida**, igual que en Facturas de venta: las unidades del mismo tipo que la
del producto (UNIDAD, PAR, DOCENA, CIENTO…). La **cantidad y el precio quedan en la unidad
elegida** y el inventario descuenta la cantidad convertida a la unidad del producto:
4 CIENTO salen como **400** unidades, y el kardex lo anota en la observación
(*«… (4 CIENTO = 400)»*). Con la opción apagada no hay columna y todo va en la unidad del
producto, como siempre.

- Al cambiar de unidad, el precio se convierte solo (precio del producto × unidades que
  trae la medida), igual que en la factura.
- Las líneas que vienen de un **pedido** traen la unidad del pedido y no se puede cambiar
  (el saldo del pedido se compara en esa unidad).
- El **retorno**, el **cambio de productos** y la **facturación** de la consignación usan la
  unidad de la línea: retornar 1 CIENTO devuelve 100 unidades a la bodega, y la factura
  generada sale en CIENTO.
- Las consignaciones registradas antes de este cambio no tienen unidad: siguen en la unidad
  del producto.

## El asesor se llena solo al elegir el cliente

Al seleccionar un cliente en el buscador del comprobante, el campo **Asesor** se
completa automáticamente con el vendedor asignado a ese cliente (en *Clientes →
Vendedor*), igual que en las facturas de venta. Siempre se puede cambiar a mano
después.

Pasa lo mismo **al cargar un pedido**: el cliente entra desde el pedido y el
Asesor se completa con el vendedor de ese cliente. Si antes de cargar el pedido
ya había un asesor elegido, no se toca.

Si el vendedor asignado al cliente **no está en la lista** del campo —porque está
inactivo, o porque el usuario no tiene **Acceso total** y ese vendedor no le
pertenece— igualmente se selecciona: se agrega a la lista solo para ese
documento. Así la consignación queda con el asesor correcto del cliente en vez de
quedarse en blanco.

Si se cambia a un cliente **sin vendedor asignado**, o se borra el cliente, el
Asesor que había puesto el cliente anterior se limpia: así la consignación no se
guarda con el vendedor de otro cliente. Si el asesor fue elegido a mano o es el
marcado como favorito con la estrella, se deja como estaba.

## Cargar ítems desde un pedido

El botón **Cargar desde Pedido** trae a la consignación las líneas pendientes de un
pedido, con su cantidad y su precio ya cargados. De cada línea se elige la
cantidad a despachar y, en los productos que manejan lote, el **lote**, la **fecha
de vencimiento** y el **NUP**.

En una consignación **nueva**, además del cliente, el asesor y el punto de llegada,
se toman del pedido la **Fecha Entrega** y el horario (**Hora Desde** / **Hora
Hasta**), reemplazando la fecha y hora actuales con las que se abre el formulario.
Si el pedido no tiene alguno de esos datos, se conserva el valor que ya estaba. En
una consignación ya guardada no se modifican.

**Lote por defecto solo cuando no hay nada que elegir.** Al agregar un producto
(a mano o desde un pedido), si en esa bodega tiene **un solo lote**, el lote y su
vencimiento se llenan solos. Si tiene **dos o más lotes**, la línea queda en
*Lote...* y hay que **elegir cuál sale**: el sistema no adivina. Si la empresa
exige lote, no se puede guardar hasta elegirlo.

**El vencimiento depende del lote**, igual que al cargar una línea a mano en el
detalle de la consignación. Mientras no se elija lote, la lista muestra todas las
fechas disponibles del producto en esa bodega. Al elegir un lote, la lista de
vencimiento queda **acotada a la fecha de ese lote**: no es posible guardar una
combinación que no exista en bodega. También funciona al revés —elegir primero la
fecha selecciona su lote—. Para volver a ver todas las fechas, devuelva el lote a
*Lote...*.

Como al elegir el lote el vencimiento se llena solo, **el cursor salta directo al
NUP**: es el único dato que queda por teclear en esa línea. Lo mismo si se elige
primero la fecha. Si el lote no tiene vencimiento registrado, el cursor no se
mueve, porque esa fecha queda pendiente.

Al **abrir una consignación ya guardada**, cada línea muestra el lote y el
vencimiento **con los que se guardó**, aunque el inventario haya cambiado desde
entonces: manda el documento, no el catálogo.

Cada línea muestra el **stock disponible** en la bodega de esa fila (verde si
alcanza para la cantidad de la fila, rojo si no). Al elegir un **lote**, el badge
pasa a **Stock lote** y muestra lo que queda de ese lote en esa bodega.

El stock **cuadra entre filas**: a cada fila se le descuenta lo que ya tomaron
del mismo producto, bodega y lote las líneas que ya están en la consignación y
las filas de arriba. Se reparte en orden: si un lote tiene 10 y dos filas piden
6 cada una, la primera muestra 10 (verde) y la segunda 4 (rojo). Al cambiar una
fila de lote, de bodega o de cantidad, lo que soltó vuelve a las demás y todos
los badges se actualizan. Pasando el mouse sobre el badge se ve el detalle
(stock, ya tomado en otras filas y lo que queda). La casilla **Desagr.** parte la
línea en una fila por unidad, para asignar un NUP distinto a cada una; conviene
desmarcarla en cantidades grandes. Marcarla o desmarcarla en un producto **no
borra** lo ya escrito en los demás (cantidad, precio, lote y NUP se conservan);
en el producto que se parte o se agrupa se conservan el precio y el lote.

Al pulsar **Agregar**, el botón queda inactivo hasta terminar, para que un
segundo clic no duplique ni deje la carga a medias. Si algún ítem no se puede
agregar (fila incompleta o un error), el aviso final dice cuántos se agregaron
y lista los que no, con el motivo.

### Sacar productos de distintas bodegas en una misma carga

Cada fila del pedido tiene su propia columna **Bodega**. La **Bodega de
Despacho** de arriba es solo la bodega **por defecto** con la que arrancan las
filas: en cualquier fila se puede elegir otra, y al hacerlo se actualizan su
stock y sus lotes, sin tocar la cantidad ni el NUP ya escritos. Así, de un mismo
pedido se pueden despachar unos productos de una bodega y otros de otra, y
agregarlos todos de una sola vez.

Cambiar la **Bodega de Despacho** tampoco borra nada: pasa a la nueva bodega
únicamente las filas que todavía no se han tocado. Las filas en las que ya se
escribió una cantidad, un lote, un NUP o se eligió una bodega a mano se quedan
exactamente como están. Antes, cambiar la bodega reconstruía toda la tabla y se
perdía lo configurado.

En el detalle de la consignación cada línea muestra también su **Bodega** (la
columna aparece solo si el usuario tiene más de una bodega) y se puede cambiar
ahí mismo. La bodega de la cabecera es la bodega por defecto de las líneas que
se agregan a mano; las líneas que vienen de un pedido conservan la bodega con la
que se cargaron. Al guardar, el stock se descuenta de la bodega de **cada línea**.

No es todo o nada: las filas a las que les falte lote, vencimiento o NUP (cuando
la empresa los exige) se omiten y se listan al final, pero las filas completas sí
se agregan.

### Un pedido no se puede consignar dos veces

Al guardar, el sistema vuelve a comprobar el **saldo de cada línea del pedido**:
lo pedido menos lo que ya está en otras consignaciones vigentes. Si la cantidad
supera lo pendiente, la consignación **no se guarda** y el mensaje dice qué
producto, de qué pedido, cuánto queda y en qué consignación ya se consignó. Por
ejemplo: *«La línea ILCM 3510N IMPLANTE CM 3,5X10,0MM del pedido 001-101-000037565
pide 2 y ya tiene 2 consignado en la consignación 001-101-000052654: quedan 0
pendientes…»*.

Esto cubre el caso de tener el **mismo pedido cargado en dos ventanas** (dos
pestañas, dos equipos o un formulario que quedó abierto): las dos muestran todo
pendiente, pero solo la primera que se guarda lo consigna. La otra recibe el
aviso. Vuelva a cargar el pedido para ver el saldo real.

Al **editar** una consignación, sus propias líneas no cuentan como consumo. Si el
pedido ya estaba consignado de más desde antes de este control, se puede seguir
editando mientras no se aumente la cantidad de esa línea.

### Una línea agregada a mano también cuenta para el pedido

Si a una consignación que ya usa un pedido se le agrega **a mano** una línea de un
producto que todavía está pendiente en ese pedido (por ejemplo, la unidad que faltó
al cargarlo), al guardar el sistema la **vincula sola** a esa línea del pedido, y el
pedido la cuenta como consignada. Así no queda en *Parcial 4/5* con las 5 unidades
ya consignadas.

Se vincula solo si la cantidad entera de la línea cabe en lo que queda pendiente;
si no cabe, o el producto no está en ningún pedido de esa consignación, queda como
línea suelta. Tampoco busca en otros pedidos del cliente que la consignación no use.

Si en una fila que vino del pedido se **borra el producto o se elige otro**, la fila
deja de estar vinculada a esa línea del pedido (antes conservaba el vínculo y el
pedido contaba como consignado un producto distinto).

### Pulsar Guardar dos veces no duplica

Mientras se guarda, el botón queda en *Guardando…* y los clics extra se
ignoran. Además, cada formulario de consignación nueva lleva una clave propia:
si el mismo formulario llega dos veces al servidor, por ejemplo porque la
conexión falló y se mostró *«No se recibió respuesta del servidor»* aunque la
consignación sí se había guardado, el segundo intento **no crea otra**. Abre la
que ya existía con el aviso *«ya estaba registrada; no se creó otra»*. Ante ese
error, volver a pulsar **Guardar** es seguro.

### El pedido cambia de estado solo

Al guardar la consignación, el pedido pasa a **Procesado** cuando todas sus líneas
quedaron cubiertas por lo consignado, y vuelve a **Pendiente** si al editar o
eliminar la consignación alguna línea deja de estarlo. Solo se revisan los pedidos
que usa esa consignación: un pedido **anulado** no cambia, y el estado que se haya
puesto a mano en cualquier otro pedido tampoco.

Ese cambio **queda registrado en el historial del pedido**, en su pestaña *Información*,
a nombre de quien guardó la consignación y diciendo de qué consignación vino — por
ejemplo *Estado actualizado al guardar la consignación 001-001-000000123 · Estado:
Pendiente → Procesado*. Así, quien abra el pedido y vea que lo modificó alguien que
nunca lo abrió, entiende por qué.

### La pestaña Pedidos

En el modal de la consignación, la pestaña **Pedidos** muestra los pedidos de los
que se cargaron líneas en esta consignación. De cada pedido se ve el número, el
estado (Pendiente, Procesado o Anulado), la fecha, la entrega programada con su
horario, el responsable de entrega, el cliente, el total y las observaciones.

Debajo aparecen **todas las líneas del pedido**, no solo las que se cargaron aquí,
para ver qué quedó pendiente. Las que se cargaron en esta consignación llevan una
marca y, por cada línea, se muestra:

| Columna | Qué indica |
|---------|------------|
| Pedido | Cantidad pedida |
| En esta consignación | Cantidad cargada en esta consignación |
| Total registrado | Cantidad ya registrada en consignaciones y facturas de venta, incluida esta |
| Pendiente | Lo que falta despachar del pedido |

Si una línea se quitó del pedido después de cargarla, aparece con la etiqueta
*Eliminada del pedido* y sin pendiente. Quien tiene acceso al módulo **Pedidos**
puede abrir el pedido desde su número (se abre en otra pestaña del navegador). Si
la consignación no se cargó desde ningún pedido, la pestaña lo indica.

## Contabilidad

Una consignación **no es una venta**, así que su asiento no registra ingresos: es
una **reclasificación de inventario a costo**, es decir, mercadería que sale del
almacén propio pero sigue siendo un activo de la empresa.

La pestaña **Asiento contable** muestra el asiento solo cuando ya está
**generado y completo**. Mientras no lo esté, no muestra líneas sueltas con
importes: explica el motivo. Puede ser que la consignación no tenga costo de
inventario, o que falte configurar la cuenta de *Mercadería en consignación* o de
*Inventario* en **Configuración contable**, sección *Consignaciones en Ventas*.
Apenas la configuración está completa, el asiento se genera solo al guardar la
consignación o al abrir esa pestaña.

**Consignaciones migradas.** Una consignación que vino de la **migración** y está enlazada
a su asiento del sistema anterior muestra ese asiento en la pestaña **Asiento contable**,
y se puede corregir allí con **Guardar asiento**, siempre que la fecha del asiento (la
actual y la nueva) no esté en un **período contable cerrado**. Debe cuadrar (Debe = Haber)
y el cambio queda en la auditoría. Guardar la consignación no regenera ese asiento.

## Empresas que no contabilizan las consignaciones

Algunas empresas prefieren **no reclasificar** la mercadería entregada en
consignación: la dejan dentro de *Inventario* y solo la factura mueve cuentas
(ingreso, IVA, cuenta por cobrar y costo de ventas). Es tan válido como el
tratamiento anterior: en ambos casos la mercadería sigue siendo de la empresa hasta
que el cliente la vende.

Se elige en **Configuración contable → Módulos que contabilizan**, apagando
*Consignaciones en Ventas*. Con el interruptor apagado:

- Las consignaciones **nuevas no generan asiento**. La pestaña *Asiento contable*
  lo explica en lugar de pedir cuentas.
- **No aparecen como pendientes** en el aviso de Balance de comprobación, Mayores,
  Asientos ni Estados Financieros.
- Las consignaciones que **ya tenían asiento lo conservan** y se siguen
  actualizando si se editan.
- **Retornos** y **Facturación de consignaciones** no tienen interruptor propio:
  siguen a su consignación de origen. Si esa consignación tiene asiento, generan el
  asiento inverso (Debe *Inventario* / Haber *Mercadería en consignación*). Si no lo
  tiene, no generan nada, porque la mercadería nunca salió de *Inventario*.
- En **Cambios de productos**, lo entregado desde una consignación sin asiento sale
  de *Inventario* en vez de *Mercadería en consignación*.

Al apagarlo, si la cuenta *Mercadería en consignación* tiene saldo, el sistema lo
muestra. Ese saldo corresponde a consignaciones ya contabilizadas y se irá
descargando con sus retornos y facturaciones. Si se prefiere pasarlo a *Inventario*
de una vez, se registra un asiento manual.

Si se vuelve a encender, las consignaciones que quedaron sin asiento se
contabilizan solas al abrir el módulo o al sincronizar Estados Financieros (salvo
las de períodos cerrados).

## Exportar

En la pestaña General del comprobante, junto al botón **PDF**, hay un botón
**Excel** que descarga el detalle de la consignación en una hoja de cálculo,
con **las mismas columnas que el PDF** para ese cliente (ver *Columnas del
detalle por cliente*), **salvo la Caducidad**, que el Excel no lleva aunque
esté marcada. La columna **Acon** va en blanco para anotar a mano el
acondicionamiento. En el encabezado, la línea **Saldo al** indica la fecha y
hora en que se descargó el Excel: lo retornado y lo facturado son los
registrados hasta ese momento. Al final lleva, como el PDF, los espacios de firma
**Emitido por** (el usuario que registró la consignación), **Responsable de
traslado** y **Recibí conforme** (sin nombre, lo escribe quien recibe) y,
debajo, **Verificación de acondicionamiento por** (se firma a mano).
Requiere que la consignación esté guardada.

### Cómo se arma el PDF

En el recuadro de datos del cliente, debajo de la **Dirección** va el
**Teléfono** del cliente (el de su ficha) y, en la misma fila a la derecha, la
**Entrega** (fecha y horario). Si el cliente no tiene teléfono se ve un guion.

El listado de productos puede tener las columnas Código, Descripción, **Bod.**
(bodega), Lote, NUP, **Caducidad**, **Cant.** (cantidad), Ret, Fact y Acon.
Cuáles salen depende del cliente (ver la sección siguiente). Lote y Caducidad,
además, solo aparecen si alguna línea los tiene; la caducidad sale en formato
dd-mm-aaaa. Si el nombre de la bodega no cabe, pasa a varias líneas y la fila
crece, igual que la descripción.

#### Columnas del detalle por cliente

Las columnas del PDF y del Excel se eligen en **Configuración de Empresa →
pestaña Consignaciones**: unas columnas por defecto para todos los clientes y,
para los clientes que se agreguen a la lista, sus propias columnas. Sin
configurar, salen todas menos **Caducidad**. Así, por ejemplo, la fecha de
caducidad se puede mostrar en el PDF solo a los clientes que la piden (en el
Excel no sale nunca). Descripción y Cantidad salen siempre. El estado de la consignación del Reporte de Inventarios
usa las mismas columnas (con el Saldo en lugar de Acon).

Debajo del listado de productos, en este orden:

1. **TOTAL ÍTEMS**, la suma de las cantidades entregadas, al pie de la columna
   *Cant.*
2. Las **observaciones** del documento, a ancho completo (antes iban apretadas
   arriba, junto a los datos del cliente). Si la consignación no tiene
   observaciones, ese recuadro no se dibuja.
3. Las firmas.

Las firmas son tres en línea —**Emitido por**, **Responsable de traslado** y
**Recibí conforme**— y, debajo, una cuarta para la **verificación de
acondicionamiento**.

Bajo *Emitido por* sale el nombre del **usuario que registró la consignación**,
no el de quien imprime el documento ni el de la empresa: el dato queda fijo con
el comprobante, así que reimprimirlo meses después sigue mostrando a quien lo
emitió. *Recibí conforme* y la verificación de acondicionamiento van **sin
nombre impreso**: los escribe y firma a mano quien recibe la mercadería.

Las líneas de firma quedan a poco más de un centímetro bajo las observaciones
(o bajo la tabla, si no hay observaciones): espacio suficiente para firmar a
mano sin dejar un hueco grande en el comprobante. Si el contenido llega muy
abajo, las firmas pasan a una página nueva en vez de montarse sobre la tabla.

Cuando la consignación tiene **muchos productos**, el listado continúa en las
páginas siguientes y **cada página repite la fila de encabezados**.
*Ret* es lo retornado y *Fact* lo facturado; la columna Descripción ocupa todo
el ancho que dejan libre las demás. Ninguna fila se parte entre dos hojas, y el TOTAL ÍTEMS, las
observaciones y las firmas se mantienen completos: si no caben en lo que resta
de página, pasan enteros a la siguiente.

Si la empresa usa una **plantilla propia** (módulo *Plantillas de Documentos*),
manda esa plantilla y no este diseño; ahí el usuario emisor es el campo
`{cg_emitido_por}` y el total de ítems, `{total_items}`.

## Buscar y filtrar el listado

Arriba de la tabla hay un solo grupo: el botón del **embudo**, el cuadro de
búsqueda y los botones de columnas, PDF y Excel.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en las columnas de la consignación:
fecha, número (serie y secuencial), cliente, asesor y observaciones. Puede
escribir varias palabras en cualquier orden y no importan mayúsculas ni tildes.
Para limpiar, borre el texto o pulse Escape en el cuadro. Mientras busca,
aparece un **círculo girando** al final del cuadro y la tabla se ve atenuada.

**Lo que NO entra en la búsqueda libre, y dónde buscarlo.** El cuadro devuelve
solo consignaciones donde se vea por qué coinciden; el resto se consulta en la
ventana de filtros (botón del embudo):

| Dato | Dónde se busca |
|------|----------------|
| Productos consignados, lote y NUP | Pestaña *Búsqueda por detalle* |
| N° de las facturas de consignación, retornos y cambios de producto | Pestaña *Búsqueda por detalle* |
| RUC o cédula del cliente | Pestaña *Consignación* → **RUC / cédula** |
| Puntos de partida y de llegada | Pestaña *Consignación* |
| Total | Pestaña *Consignación* → **Total** (mínimo y máximo) |
| Responsable de traslado | Pestaña *Consignación* |
| Usuario que registró | Pestaña *Consignación* |
| Estado | Pestaña *Consignación* |

La pestaña *Búsqueda por detalle* es además más clara para eso: muestra **qué línea o qué
documento coincidió** (el producto, el lote, el número del retorno…), mientras que
desde el cuadro la consignación aparecía en la lista sin que se viera el motivo.

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios,
en dos pestañas. Llene los que necesite y pulse **Aplicar**; nada se aplica
hasta ese momento. La ventana solo se cierra con la X, Cancelar, Aplicar o
Limpiar filtros.

**Pestaña Consignación** (datos de la cabecera):

| Bloque | Filtros |
|--------|---------|
| Documento | Fecha de emisión (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), fecha de entrega, estado (borrador, emitida, entregada, anulada), serie, Nº consignación, secuencial, con o sin asiento contable, con o sin factura de consignación, usuario que registró |
| Valores | Total, subtotal e IVA (cada uno con mínimo y máximo) |
| Cliente | Cliente, RUC / cédula, asesor, responsable de traslado, punto de llegada, observaciones |

Los selectores *Serie*, *Usuario que registró*, *Asesor* y *Responsable de
traslado* listan solo lo que la empresa ya usó en sus consignaciones. *Con
factura de consignación* cuenta las facturas que no están anuladas.

**Pestaña Búsqueda por detalle** (lo que hay dentro de la consignación). Es un único cuadro,
**Buscar libremente dentro de las consignaciones**: escriba un producto, un
código, un lote, un NUP, una bodega o el número de una factura, retorno o cambio
relacionado, y aparece la lista de **cada coincidencia** con la consignación a
la que pertenece (número, fecha, cliente y estado). Un clic en la fila deja el
listado mostrando solo esa consignación; el ícono de la derecha la abre
directamente.

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**. La **×** quita solo ese filtro, y con el cuadro vacío la tecla
**Retroceso** quita el último. El PDF y el Excel del listado salen con los
mismos filtros.

## Qué habilita cada permiso

- **Ver**: abrir el listado y los documentos, con su PDF, su Excel y el envío
  por correo.
- **Crear**: el botón **Nueva**.
- **Actualizar**: guardar los cambios de un documento existente y mover su
  **estado** (entregar / anular). **No hace falta tener además *Crear***.
- **Eliminar**: el botón **Eliminar** del documento.

El formulario muestra solo lo que el permiso permite: sin *Actualizar*, los
campos, el botón **Guardar** y el selector de estado quedan en solo lectura; sin
*Eliminar*, el botón no aparece.

*Acceso total* no reemplaza a ninguno de los cuatro: solo amplía **qué
documentos** se ven (ver el punto siguiente).

## Quién ve cada documento

Depende del permiso **Acceso total** del módulo (se administra en
*Configuración → Permisos de módulos*):

- **Con acceso total**: ve y gestiona los documentos de toda la empresa.
- **Sin acceso total**: solo los que creó ese mismo usuario. El listado ya los
  filtraba; ahora el alcance es el mismo también al **abrir un documento, su
  PDF, su Excel, enviarlo por correo, cambiarle el estado o eliminarlo**. Si se
  intenta llegar a un documento ajeno por un enlace directo, el sistema
  responde *«No tiene permiso sobre este registro: lo creó otro usuario»*.

El superadministrador (nivel 3) siempre ve todo.

## Editar o eliminar una consignación

Solo se edita una consignación en **Borrador** (el selector de estado la devuelve a
Borrador). Al guardar la edición, o al eliminarla, las salidas de inventario que
tenía **se anulan**: la mercadería vuelve a la bodega exactamente como salió y al
mismo costo, y al editar se registra de nuevo con las cantidades nuevas. En el
Kardex esas salidas quedan como **ANULADO** (se ven con *Ver anulados*), igual que
cuando se edita una factura de venta. El asiento de la consignación se calcula
solo con las salidas vigentes.

Las consignaciones editadas antes de este cambio pueden tener en el Kardex
entradas **Consignación (editada)**: eran el reverso que se registraba al
editar. Al volver a editar o eliminar una de ellas, esas entradas también se
anulan junto con las salidas, así que el stock queda bien.

**No se puede editar ni eliminar** mientras la consignación tenga documentos
vigentes que la usan: retornos (emitidos o en borrador), facturaciones de
consignación (en borrador o facturadas) o cambios de productos que entregan desde
ella. El mensaje dice cuáles son: hay que anularlos o eliminarlos primero. Los
documentos **anulados** no cuentan.

## Anular una consignación

Al pasar el estado a **Anulada**, la mercadería **vuelve a la bodega** (sus salidas
del Kardex quedan como **ANULADO**) y se anula su asiento, igual que al eliminarla.
Pide las mismas condiciones que eliminar: ningún retorno, facturación de
consignación ni cambio de productos vigente que la use, y período contable abierto.

Si la consignación salió de un **pedido**, lo anulado **deja de contar como
consumido**: el saldo del pedido queda otra vez disponible para consignar o facturar
y el pedido vuelve a **Pendiente** si ya no está cubierto. En el Reporte de
Inventarios la consignación anulada queda con **saldo 0**.

En la pestaña **Resumen** del modal aparece una fila **Anulación** por cada línea
que el cliente aún tenía, y el **Saldo total** cierra en 0.

Una consignación anulada **ya no se puede reactivar**: el selector de estado queda
bloqueado. Si se anuló por error, hay que registrar una consignación nueva.

Las consignaciones que se anularon **antes** de este cambio pudieron quedar con su
mercadería fuera de la bodega. Para devolverla, use **Eliminar** en esa
consignación: el botón también aparece en las anuladas.

## La pestaña Información

En el modal de la consignación, la pestaña **Información** es solo de consulta y
tiene el mismo diseño que la pestaña *Información* de Pedidos. **Solo la ven los
administradores y superadministradores (niveles 2 y 3)**. Muestra:

- **Creado**: quién registró la consignación, con fecha y hora.
- **Última edición**: quién la modificó por última vez, cuándo y qué cambió.
- **Acciones registradas**: línea de tiempo con cada acción registrada
  (creación, ediciones, cambios de estado, entrega, eliminación), su usuario, la
  fecha y hora, y los campos que cambiaron.
- **Movimientos de inventario generados**: cada salida que la consignación sacó de
  la bodega, con usuario, fecha y hora, producto, bodega, lote, NUP y cantidad.
  Los movimientos **anulados** también aparecen, con quién y cuándo los anuló.

Se puede ocultar con el **engranaje** de las pestañas, como las demás. En una
consignación migrada o anterior al registro de cambios, la última edición puede
no tener detalle: la pestaña lo avisa.

## Qué productos descuentan del inventario

La consignación sigue la **misma regla que la factura**: descuenta stock solo si el
establecimiento de su serie tiene activa **La facturación afecta al inventario**
(Empresa → Facturación) y el producto es **inventariable** y no es un servicio. El
retorno devuelve exactamente lo que la consignación sacó, así que lo que no salió de
bodega tampoco vuelve a entrar.

## Errores frecuentes

- **"No se pudo anular el asiento contable de la consignación: …"**: al eliminar una
  consignación, su asiento contable se anula en la misma operación; si no se puede, no
  se cambia nada y el texto que sigue dice por qué (lo más común, un período contable
  cerrado en la fecha del asiento). Corrija esa causa y vuelva a intentarlo.
- **«No se puede eliminar (o editar) la consignación porque tiene documentos
  relacionados»**: la consignación ya tiene retornos, facturaciones o cambios de
  productos vigentes. Anule o elimine los documentos que nombra el mensaje y
  vuelva a intentarlo.
- **«La línea … del pedido … ya tiene … consignado»**: esa línea del pedido ya
  se despachó en otra consignación (la que nombra el mensaje), normalmente
  porque el pedido estaba abierto en otra ventana. Vuelva a cargar el pedido; si
  de verdad hay que enviar más, aumente primero la cantidad en el pedido.
- **Hay dos consignaciones del mismo pedido**: si se crearon antes de este
  control, la que sobra se corrige con un **Retorno CV** de sus productos (una
  consignación *Entregada* no se puede eliminar, y pasarla a *Anulada* no
  devuelve el stock).
- **La consignación no aparece en ventas**: es correcto, no es una venta hasta
  que se factura.
- **El stock bajó pero no hay venta**: es el comportamiento esperado; la
  mercadería salió de la bodega.
- **No puedo facturar lo consignado**: use el módulo de facturación de
  consignaciones, no el de facturas de venta.
- **La pestaña Asiento contable dice que falta configurar una cuenta**: complete
  la sección *Consignaciones en Ventas* de Configuración contable y vuelva a abrir
  la pestaña; el asiento se genera en ese momento.

## Al guardar, la consignación queda abierta

El modal **ya no se cierra** al guardar. Se queda abierto mostrando la consignación
tal como quedó registrada: con su **número definitivo**, su estado y los botones de
PDF, correo y WhatsApp ya disponibles. Así se puede imprimirla, enviarla o revisar
la pestaña del asiento sin tener que buscarla otra vez en el listado.

Lo que se ve después de guardar no es lo que había en pantalla, sino el documento
**recargado desde la base**: si el servidor asignó un número distinto al de la vista
previa, o el estado cambió, se ve al instante.

Una consignación recién guardada queda en estado **Emitida**, así que el modal se
muestra **en modo lectura**, exactamente igual que si la abriera desde el listado:
para retocarla, cambie el estado a **Borrador** con el selector de arriba y los
campos se desbloquean. Estando en Borrador, el botón pasa a llamarse **Actualizar**
y guarda sobre la misma consignación, sin crear otra.

Para registrar una nueva, cierre el modal y use **Nueva consignación**. El listado
del fondo se actualiza igual que antes, con la consignación ya incluida.

## El número no se puede repetir

El número que se ve al abrir una consignación nueva es una **vista previa**: el
número definitivo lo asigna el sistema **al guardar**, no antes.

Por eso, si dos personas abren el formulario a la vez —o si uno lo deja abierto
un rato mientras otro emite—, cada consignación recibe un número distinto: la
segunda toma el siguiente libre en el momento de guardar. Puede entonces guardarse
con un número diferente al que mostraba la pantalla; el mensaje de confirmación
dice cuál quedó.

La base de datos rechaza además, por su cuenta, cualquier intento de guardar dos
consignaciones activas con el mismo número en la misma serie. Si eso llega a
ocurrir aparece *«El número … ya está en uso. Vuelva a guardar para tomar el
siguiente número libre»*: basta con volver a pulsar **Guardar**.

Una consignación **eliminada** libera su número, que se volverá a ofrecer; una
**anulada** lo conserva.

## El NUP no se puede repetir en el mismo lote

Cada unidad se identifica por **producto + lote + NUP**, no por el NUP solo. Dentro
de una misma consignación, esa combinación no puede aparecer dos veces: sería la
misma unidad contada dos veces, y arrastraría el error a los retornos, a la
facturación y a los cambios de productos, que heredan el NUP de la línea.

Lo que **sí se permite**, porque es habitual y no es un error:

- El mismo NUP en **productos distintos**, incluso si el lote se llama igual.
- El mismo NUP en **otro lote** del mismo producto.
- Una línea con NUP y **cantidad mayor que 1**, cuando el NUP identifica un grupo
  y no una sola unidad.

Mayúsculas y espacios no cuentan: `ab-1` y `AB-1 ` son la misma unidad. Si la
línea no tiene lote, el «sin lote» funciona como un lote más, así que dos líneas
sin lote del mismo producto tampoco pueden llevar el mismo NUP.

El aviso llega en dos momentos. Al traer ítems **desde un pedido**, antes de
agregarlos: el mensaje nombra el producto y el lote de cada repetido, y no se
agrega ninguna fila hasta corregirlo. Y al **guardar**, que es el control que
vale para todo lo demás —ítems agregados a mano, NUP cambiado después de traerlo
del pedido y consignaciones que se vuelven a editar—; ahí el mensaje dice en qué
dos filas está el NUP repetido.

Este control rige para lo que se guarda de ahora en adelante. Los documentos
antiguos no se tocan, pero si abre uno que ya traía un NUP repetido en el mismo
lote y lo guarda, deberá corregirlo antes.

## Numeración por fecha de emisión

Por defecto el número de estos documentos es un **correlativo corrido** que nunca
se reinicia (`000000017`). En **Empresa → Secuenciales** se puede configurar, por
cada punto de emisión, que el correlativo **vuelva a empezar en cada periodo**:

- **Anual** → `202600017` (documento 17 del año 2026)
- **Mensual** → `202609017` (documento 17 de septiembre de 2026)

Con ese modo activo, **al cambiar la fecha del documento su número se recalcula
solo**, para que caiga en el periodo correcto. Una vez guardado, el número queda
fijo aunque después se le cambie la fecha, y los documentos ya emitidos conservan
siempre el que tenían.

El detalle completo (qué tipos lo permiten, qué pasa al cambiar de modo y cuántos
documentos admite cada periodo) está en el manual de **Empresa**, sección
*Secuenciales por punto de emisión*.

## Períodos contables cerrados

Lo que mueve inventario o contabilidad no puede tocar un período ya cerrado.
Registrarla, modificarla y eliminarla se rechazan si la fecha cae en un mes
cerrado.

Al modificar se revisan **las dos fechas** —la nueva y aquella con la que está
registrado—: mover un documento de un mes cerrado a uno abierto lo alteraría
igual. Los períodos se abren y se cierran en **Contabilidad → Períodos
Contables**; reabrir el período permite la operación de inmediato.

## Historial de cambios

- **1.57** — Pestaña **Asiento contable** de una **consignación migrada**: su asiento del sistema anterior ya se puede ver, corregir y guardar. Período contable cerrado lo sigue bloqueando. Ver *Consignaciones migradas* en *Contabilidad*.
- **1.56** — Las **columnas del detalle** del PDF y del Excel se personalizan en *Configuración de Empresa → Consignaciones*: columnas por defecto para la empresa y columnas propias por cliente. **Caducidad** ya no sale para todos: por defecto está apagada y se activa en el PDF para los clientes que se elijan. El **Excel ya no lleva la columna Caducidad** y muestra en el encabezado **Saldo al** con la fecha y hora en que se descargó.
- **1.55** — El **PDF** incluye la columna **Caducidad** después de NUP (solo si alguna línea la tiene). Para que todo quepa en la hoja, *Bodega* pasa a llamarse **Bod.** y *Cantidad* **Cant.**; un nombre de bodega largo pasa a varias líneas en vez de cortarse.
- **1.54** — El **Excel** del comprobante incluye la columna **Caducidad** (después de NUP) con la fecha de vencimiento de cada línea; la columna **Cambio** se reemplaza por **Acon** (en blanco, para anotar el acondicionamiento a mano), y al final los espacios de firma **Emitido por**, **Responsable de traslado**, **Recibí conforme** y **Verificación de acondicionamiento por**, como en el PDF.
- **1.53** — El **buscador de clientes** del modal ya no depende del permiso de *Facturas de Venta*: basta con poder ver Consignaciones (antes un usuario de nivel 1 sin acceso a Facturas no podía buscar ni elegir clientes). Nuevo botón **Registrar nuevo cliente** en la barra de acciones (solo con permiso de crear en Clientes): el cliente creado queda seleccionado en la consignación.
- **1.52** — Al cambiar a un cliente sin vendedor asignado, o al borrar el cliente, el **Asesor** que había puesto el cliente anterior se limpia (antes se quedaba y la consignación podía guardarse con el vendedor de otro cliente). Un asesor elegido a mano o el favorito no se tocan.
- **1.51** — La pestaña **Información** pasa a ser la pieza común del sistema (ver la guía *Pestaña Información*); la línea de tiempo se titula *Acciones registradas*.
- **1.50** — Nueva pestaña **Información** en el modal (solo niveles 2 y 3, solo lectura): quién creó y modificó la consignación, con fecha y hora, la línea de tiempo de sus acciones y los movimientos de inventario que generó, incluidos los anulados.
- **1.49** — **Anular libera el pedido**: una consignación Anulada ya no cuenta como consumo de su pedido; al anularla se recalcula el estado del pedido (vuelve a *Pendiente* si queda saldo), igual que al eliminarla. La pestaña **Resumen** de una anulada muestra la fila *Anulación* y saldo 0.
- **1.48** — Al cargar desde un pedido, el stock de cada fila se actualiza al cambiar el **lote** (muestra el stock de ese lote en la bodega de la fila), la **bodega** o la cantidad, y **cuadra entre filas**: descuenta lo que ya tomaron las filas de arriba y las líneas de la consignación.
- **1.47** — **Unidad de medida por línea** (Empresa → Facturación → *Mostrar unidad de medida*), como en Facturas de venta: 4 CIENTO descuentan 400 unidades del inventario. Antes no había selector y la cantidad salía siempre en la unidad del producto (4 cajas salían como 4 unidades). Las líneas cargadas desde un pedido heredan su unidad; retornos, cambios y facturación convierten igual.
- **1.46** — Corregido: editar una consignación con el punto de partida o de llegada vacío fallaba al guardar.
- **1.45** — **Anular devuelve la mercadería a la bodega** y anula el asiento; antes solo cambiaba el estado y el stock quedaba fuera sin forma de recuperarlo. Una anulada ya no se reactiva, y en las anuladas antiguas aparece **Eliminar** para devolver lo que quedó fuera. La consignación descuenta inventario con la **misma regla que la factura** (establecimiento de su serie con «La facturación afecta al inventario» y producto inventariable que no sea servicio); antes descontaba siempre y el retorno no devolvía esas líneas.
- **1.44** — Al **cargar desde un pedido**, los productos llegan en el **mismo orden del pedido**. Antes, si el pedido se había editado, el pedido se veía en un orden y la consignación los cargaba en otro.
- **1.43** — PDF del documento: la **Fecha emisión** muestra también la **hora** en que se registró la consignación. En consignaciones migradas o registradas con una fecha anterior se muestra solo la fecha.
- **1.42** — **Líneas agregadas a mano vinculadas al pedido.** Al guardar, una línea agregada a mano de un producto pendiente en un pedido que la consignación ya usa queda vinculada a ese pedido (antes el pedido no la contaba y quedaba en «Parcial»). Borrar o cambiar el producto de una fila que vino del pedido ya no deja el vínculo anterior.
- **1.41** — **Pedidos con muchos ítems: ya no se pierden líneas al agregarlos.** Marcar *Desagr.* en un producto borraba la cantidad, el lote y el NUP de todas las demás filas, que luego se omitían por «falta lote»; ahora se conservan. El lote elegido ya no se pierde si la lista de lotes termina de cargar después. **Agregar** usa los lotes ya consultados (antes repetía una consulta por ítem y tardaba), no se puede pulsar dos veces y un ítem con error ya no corta el agregado de los siguientes.
- **1.40** — El botón **Nuevo Vendedor** del modal no hacía nada (mostraba «Abre modal de vendedor»): ahora abre la ficha del vendedor y, al guardarlo, queda elegido como *Asesor*. Solo aparece con permiso de crear en Vendedores.
- **1.39** — PDF del documento: se agrega el **teléfono del cliente** debajo de
  la dirección, y la **Entrega** pasa a esa misma fila (antes ocupaba una fila
  sola), así el recuadro del cliente no crece.
- **1.38** — **Productos de distintas bodegas en una misma consignación.** Al
  cargar desde un pedido, cada fila tiene su propia columna **Bodega**; la
  *Bodega de Despacho* es solo la bodega por defecto. Cambiarla ya no reconstruye
  la tabla (antes se perdían las cantidades, lotes y NUP ya escritos): solo pasa a
  la nueva bodega las filas que todavía no se habían tocado. El detalle de la
  consignación muestra la bodega de cada línea (si el usuario tiene más de una) y
  permite cambiarla; el stock se descuenta de la bodega de cada línea.
- **1.37** — Al agregar un producto a la consignación, el **lote se llena solo
  únicamente si el producto tiene un solo lote** en la bodega. Con dos o más
  lotes la línea queda en *Lote...* para elegir cuál sale. Antes se
  preseleccionaba siempre el más antiguo, y si no se revisaba se consignaba un
  lote distinto al que se estaba entregando.
- **1.36** — PDF del documento: la caja del encabezado (número y estado, arriba a
  la derecha) se ajusta ahora a su contenido. Antes tenía un alto fijo que dejaba
  casi un centímetro en blanco bajo *Estado: Emitida*, y el bloque de datos del
  cliente empezaba más abajo de lo necesario.
- **1.35** — PDF del documento: se acerca el bloque de firmas (*Emitido por*,
  *Responsable de traslado*, *Recibí conforme* y verificación de
  acondicionamiento) a las observaciones. Antes quedaba un espacio en blanco de
  más de dos centímetros entre ambos; ahora es de poco más de uno, suficiente
  para firmar a mano.
- **1.34** — Corrección: un pedido **ya no se puede consignar dos veces**. Al
  guardar, el sistema vuelve a comprobar el saldo de cada línea del pedido y
  rechaza lo que exceda lo pendiente, indicando en qué consignación ya se
  despachó. Antes ese saldo solo se revisaba al cargar el pedido en la ventana, y
  con el mismo pedido abierto en dos ventanas se guardaban las dos. Nueva sección
  *Un pedido no se puede consignar dos veces*. Además, **pulsar Guardar dos veces
  ya no crea dos consignaciones**: si el mismo formulario llega dos veces (doble
  clic o reintento tras un error de conexión), se devuelve la ya guardada. Nueva
  sección *Pulsar Guardar dos veces no duplica*.
- **1.33** — Corrección: al eliminar una consignación, su asiento se anula en la
  misma operación. Antes se anulaba después y, si fallaba por un motivo distinto del
  período cerrado, la consignación quedaba eliminada con su asiento contabilizado.
  Ahora, si el asiento no se puede anular, la consignación no se elimina y se muestra
  el motivo.
- **1.32** — En la ventana de filtros, la pestaña *Detalles* se llama ahora
  **Búsqueda por detalle**, y la ventana ya no tiene barra de desplazamiento
  vertical propia: se muestra completa.
- **1.31** — En **iPad/iPhone** la lista de productos del detalle se despliega
  pegada al campo aunque el teclado en pantalla esté abierto (antes podía quedar
  escondida detrás del teclado). Al tocar el campo, este se sube a la vista para
  dejar sitio a la lista.

- **1.30** — Las consignaciones con muchas líneas abren mucho más rápido: los
  lotes de todas las líneas se consultan de una sola vez.
- **1.29** — El botón **PDF** del documento pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **1.29** — Al **cargar desde un pedido** en una consignación nueva, la **Fecha
  Entrega** y el horario de entrega (**Hora Desde** / **Hora Hasta**) se toman del
  pedido. Antes quedaban la fecha y la hora del momento en que se abrió el formulario.
- **1.28** — Interruptor **Módulos que contabilizan** (Configuración contable): la
  empresa puede dejar de contabilizar las consignaciones. Apagado, las nuevas no
  generan asiento ni figuran como pendientes; retornos y facturaciones siguen a su
  consignación de origen.
- **1.27** — Al guardar, el **modal ya no se cierra**: se queda abierto con la
  consignación recargada desde la base (número definitivo, estado y botones de PDF,
  correo y WhatsApp), en modo lectura como al abrirla desde el listado. El documento
  queda identificado, así que lo que se guarde después actualiza esa misma
  consignación en vez de crear otra.
- **1.26** — El **NUP no puede repetirse dentro del mismo lote del mismo producto**
  en una consignación: se avisa al traer ítems de un pedido y se bloquea al guardar,
  también en los ítems agregados a mano y al editar un documento ya guardado. El
  mismo NUP en otro producto, o en otro lote, sigue siendo válido — antes la única
  comprobación miraba el NUP suelto, así que rechazaba esos casos legítimos y en
  cambio dejaba pasar los repetidos escritos con otras mayúsculas.
- **1.25** — El **cambio de estado que la consignación provoca en el pedido** (Pendiente
  ↔ Procesado) ahora queda registrado en el historial de ese pedido, indicando de qué
  consignación vino. Antes ese recálculo dejaba el pedido marcado como modificado por
  quien guardó la consignación, sin ninguna edición que lo explicara.
- **1.24** — Las líneas de productos del modal muestran el **código** del producto en su
  propia columna, antes del nombre; la pestaña **Resumen** también lo muestra.
- **1.23** — El cuadro de búsqueda del listado queda para lo que se ve en la tabla: fecha,
  número, cliente, asesor y observaciones. Así el listado solo devuelve consignaciones donde
  se vea POR QUÉ coinciden. Los **productos** (con su lote y NUP) y los **documentos
  relacionados** pasan a la pestaña *Detalles* del modal de filtros, que además muestra
  cuál de ellos coincidió; el resto de datos que no son columna —RUC del cliente, montos,
  responsable, usuario— se consultan en sus filtros. Antes, el documento aparecía en la
  lista sin que se viera el motivo.
  También salieron del cuadro los puntos de partida y llegada, que tienen sus propios
  filtros (`partida:` y `llegada:`).

- **1.22** — La **búsqueda del listado vuelve a ser instantánea** en empresas con
  decenas de miles de consignaciones: encuentra exactamente lo mismo, pero deja de
  revisar la tabla completa de clientes, productos y líneas en cada tecla. En la
  prueba con 50.000 consignaciones pasó de 0,7–1,8 segundos por búsqueda a
  centésimas de segundo.

- **1.21** — Nueva pestaña **Pedidos** con los pedidos de los que se cargó la
  consignación: sus datos y todas sus líneas con lo pedido, lo cargado aquí, lo ya
  registrado y lo pendiente. La pestaña **Asiento contable** ya no muestra líneas con
  importes y sin cuenta cuando el asiento no está completo: muestra el asiento solo
  cuando ya está generado y, si no, explica qué falta.
- **1.20** — La búsqueda del listado y la de la pestaña **Detalles** ya no se quedan
  cargando en empresas con muchas consignaciones: antes, con decenas de miles de
  consignaciones, podían tardar minutos sin mostrar respuesta; ahora contestan en
  alrededor de un segundo y encuentran exactamente lo mismo. Si se sigue escribiendo
  mientras busca, la búsqueda anterior se cancela y solo se muestra la última.
- **1.19** — Eliminar una consignación ahora **devuelve el inventario a la
  bodega** (antes el stock quedaba descontado). Editarla ya no duplica el costo del
  asiento ni baja el costo promedio de los productos: las salidas anteriores se
  anulan (quedan como ANULADO en el Kardex) en lugar de registrar entradas de
  reverso sin costo (las de consignaciones editadas antes también se anulan al
  volver a editarlas o eliminarlas). No se puede editar ni eliminar mientras tenga retornos,
  facturaciones o cambios de productos vigentes. Al editar, el stock disponible
  que muestra el formulario cuenta lo que la propia consignación ya tiene tomado.
  Nueva sección *Editar o eliminar una consignación*.
- **1.18** — Guardar, editar o eliminar una consignación ya no demora en las
  empresas que trabajan con pedidos: en cada guardado se revisaban **todos** los
  pedidos de la empresa enlazados alguna vez a una consignación, y podía tardar
  minutos; ahora solo los que usa esa consignación. Un pedido **anulado** ya no
  vuelve a Pendiente ni a Procesado al editar o eliminar la consignación que lo
  consumía. Nueva sección *El pedido cambia de estado solo*.
- **1.17** — Lo que un [Cambio de productos](modulos/cambio-producto-cv) entrega
  desde la consignación ahora queda registrado en Facturación de consignaciones:
  en el resumen de la consignación, el PDF y el Excel aparece como **Facturación**
  (con la factura de venta de lo que el cliente devolvió) en lugar de *Cambio de
  producto*. El saldo es el mismo. Como toda consignación con factura asociada,
  ya no se puede cambiar su estado.
- **1.16** — Nuevo buscador del listado: el cuadro ya no despliega sugerencias;
  lo que se escribe se busca en las columnas de la consignación y además en los
  productos consignados (código, nombre, lote, NUP) y en las facturas, retornos
  y cambios relacionados, salvo la columna Estado. Los filtros pasan a una
  **ventana propia** (botón del embudo, se aplican con *Aplicar*) con dos
  pestañas: **Consignación** (filtros por campo, con criterios nuevos: fecha de
  entrega, Nº consignación, con/sin asiento, con/sin factura de consignación,
  usuario, subtotal, IVA, punto de llegada, observaciones, y asesor y
  responsable de traslado como listas) y **Detalles**, un cuadro de **búsqueda
  libre dentro de las consignaciones** que dice a qué consignación pertenece
  cada coincidencia. Los filtros activos se ven como etiquetas dentro del
  cuadro. Nueva sección *Buscar y filtrar el listado*.

- **1.15** — PDF del documento: se quita la columna **Caducidad**; el ancho
  que se libera lo toma la **Descripción**. La fecha de caducidad se sigue
  guardando y mostrando en el modal, solo deja de imprimirse.
- **1.14** — PDF del documento: se quita la columna **Cambio** y las columnas
  *Retorno* y *Facturados* pasan a llamarse **Ret** y **Fact**; el ancho que
  se libera lo toma la **Descripción**, que ahora se lee completa con menos
  cortes de línea. Lo entregado a cambio sigue descontándose del saldo.
- **1.13** — La pestaña **Resumen** (kardex de la consignación) muestra un
  movimiento **Cambio de producto** por cada unidad que el cliente se quedó como
  reposición en un [Cambio de productos](modulos/cambio-producto-cv); baja del
  saldo igual que una facturación. El PDF y el Excel del documento tienen la
  columna **Cambio** junto a *Retorno* y *Facturados*.
- **1.12** — El PDF de una consignación con muchos productos ya no sale
  troceado. A partir de unas 18 líneas, el documento se partía en decenas de
  hojas con un solo dato cada una (25 productos llegaban a producir 23 páginas,
  60 productos, 338) y el total, las observaciones y las firmas quedaban sueltos
  en hojas aparte. Ahora el listado continúa de forma normal en las páginas
  siguientes, repitiendo los encabezados de columna, y esos tres bloques se
  dibujan completos. De paso, las descripciones largas ya no se recortan y un
  lote, NUP o código más ancho que su columna se ajusta dentro de la celda en
  vez de montarse sobre la siguiente.

- **1.11** — El permiso **Actualizar** ya sirve por sí solo: para guardar el
  cambio de una consignación existente también se exigía *Crear*, así que quien
  solo podía corregir recibía *«No tiene permiso para esta acción»*. Además, el
  formulario respeta los permisos: sin *Actualizar* los campos, **Guardar** y el
  selector de estado quedan en solo lectura, y **Eliminar** aparece solo con
  permiso de eliminar (antes se mostraban siempre y el error salía al pulsarlos).

- **1.10** — En el celular, la lista de productos ya no desaparece al buscar
  por código o descripción. Cuando el teclado tapa el campo del detalle —la tabla
  de productos queda en la parte baja del formulario— el formulario sube el campo
  por encima del teclado y la lista aparece pegada a él, justo debajo (o justo
  encima, si abajo no queda sitio).
- **1.9** — Cambios en el PDF: la firma **Entregado por** pasó a llamarse
  **Emitido por** y muestra el nombre del usuario que registró la consignación
  (antes salía el nombre de la empresa); se agregó una cuarta firma,
  **verificación de acondicionamiento**; **Recibí conforme** ya no imprime el
  nombre del cliente, se llena a mano; las **observaciones** se movieron debajo
  del listado de productos, a ancho completo; y al pie de la columna *Cantidad*
  aparece el **total de ítems**. Además, al cargar ítems desde un pedido, elegir
  el lote lleva el cursor directo al **NUP**.

- **1.8** — El **número ya no se puede repetir**: lo asigna el servidor al
  guardar (antes se guardaba el de la vista previa, así que dos formularios
  abiertos a la vez podían tomar el mismo) y la base lo rechaza si aun así
  coincidiera. Además, el **Asesor** también se completa al cargar un pedido, y
  el vendedor asignado al cliente se selecciona aunque no esté en la lista
  (inactivo o de otro usuario) en vez de dejar el campo en blanco.
- **1.7** — Al seleccionar un cliente, el campo **Asesor** se completa
  automáticamente con el vendedor asignado a ese cliente (antes había que
  elegirlo a mano en cada consignación).
- **1.6** — El permiso **Acceso total** ahora manda también fuera del
  listado: sin él, un usuario ya no puede abrir, exportar, enviar por correo,
  cambiar de estado ni eliminar una consignación creada por otro usuario, ni
  siquiera con el enlace directo. Igual para la firma de una entrega.
- **1.5** — La regla del vencimiento por lote se aplica también al **detalle de la
  consignación** (las líneas cargadas a mano), no solo a las que vienen de un
  pedido. Al abrir una consignación guardada se respeta el lote y el vencimiento
  con los que se registró.
- **1.4** — Al cargar ítems **desde un pedido**, la lista de **fecha de
  vencimiento** se limita ahora al **lote seleccionado** (y elegir la fecha
  selecciona su lote). Antes se ofrecían todas las fechas del producto, con lo
  que podía quedar guardada una combinación lote/vencimiento inexistente en
  bodega. Las fechas se muestran además en formato `d-m-a`.
- **1.3** — El módulo respeta ahora el **cierre contable**: no se puede operar
  sobre una consignación cuyo período esté cerrado. Antes no se comprobaba.
- **1.2** — El número del documento puede numerarse **por fecha de emisión**,
  reiniciando el correlativo cada año o cada mes (`202600017`, `202609017`). Se
  activa por punto de emisión en **Empresa → Secuenciales**; por defecto sigue
  siendo el correlativo corrido de siempre.

- **1.1** — Nuevo botón **Excel** en la barra de acciones del comprobante,
  junto al de PDF: descarga el detalle de la consignación en una hoja de
  cálculo.
- **1.0** — Versión inicial.
