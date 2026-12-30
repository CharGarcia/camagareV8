---
titulo: Reporte de inventarios
resumen: Existencias y movimientos por producto y bodega, para cuadrar y valorar el stock.
categoria: Reportes
ruta_modulo: modulos/reporte_inventarios
tipo: modulo
visibilidad: todos
etiquetas: reporte de inventario, filtros en el excel, saldo al, fecha del saldo en el excel, encabezado del excel, ordenar consignaciones, ordenar movimientos, ordenar valorizacion, ordenar auditoria, ordenar tabla, ordenar de mayor a menor, pdf ordenado, excel ordenado, exportar en el mismo orden, comprobar con contabilidad, cuadrar con contabilidad, inventario vs contabilidad, kardex vs contabilidad, valor del inventario contable, cuenta de inventario, no cuadra con contabilidad, no descarga el excel, excel no descarga, excel en blanco, demasiados datos, excel muy grande, filtrar por año, no descarga el pdf, pdf en blanco, pdf muy grande, excel de la consignacion, numero de factura en el excel, numero de retorno en el excel, totales en el excel, existencias, stock por bodega, valorizacion, kardex, faltantes, exportar, auditoria, stock cacheado, corregir stock, consignaciones, stock por lote, por caducidad, que se vence, vencimientos, limpiar filtros, lento, tarda, se cuelga, tarda en abrir, tarda en entrar, busqueda lenta, se recarga la pagina, ordenar por columna, pierde el resultado, no puedo abrir otro modulo mientras carga, primeras 5000 filas, listado recortado, lote, nup, asesor, detalle de consignacion, totales del detalle, pdf del documento relacionado, permisos, pestañas, no veo la pestaña, no aparece consignaciones, no aparece existencias, pestañas que puede ver, pestañas por usuario, ocultar pestañas, me quitaron una pestaña, pdf de la consignacion, estado de la consignacion, imprimir consignacion con saldo, consignacion completa, saldo en poder del cliente, no veo una bodega, bodegas asignadas, acceso a bodegas, solo mi bodega, falta una bodega, no aparece la bodega, codigo de producto en consignacion, codigo del producto en el detalle, codigo como primera columna, columna codigo, codigo de producto en el reporte, ordenar por codigo, lote mas consignacion, que lote tiene cada cliente, lote por cliente, consignacion por lote, con quien salio el lote, entregas por lote, se genera solo, se consulta solo, no muestra datos, boton mostrar, hay que pulsar mostrar, al elegir el producto se pone a cargar, al cambiar el anio se pone a cargar, no quiero que cargue solo, carga sola, consulta automatica, lotes en cero, lote agotado, no muestra lotes vacios, stock cero, lotes sin stock, filas en cero, por que no aparece el lote, lote desaparecio del reporte, boton mostrar bloqueado, no puedo pulsar mostrar, doble clic en mostrar, barra de progreso, porcentaje de avance, cuanto falta, se queda cargando, indicador de carga, stock negativo, por que esta en negativo, saldo negativo, negativo en existencias, seguimiento, trazabilidad del lote, de donde sale el negativo, lote sin entrada, lote duplicado, lote mal escrito, movimientos de otro ambiente, kardex de un lote, filtros no funcionan, no filtra, no coge los filtros, filtro de estado, filtro consignado, saldo a fecha, fecha de corte, saldo inicial, saldo anterior, saldo de arranque, saldo al inicio del mes, kardex empieza en cero, saldo empieza en cero, resumen de cuadre, cuadre de inventario, no cuadra, movimientos y existencias no coinciden, saldo distinto, reverso por cambio a borrador, retorno en borrador, reactivacion, entrada por reactivacion, correcciones, ocultar correcciones, movimientos que se anulan, el saldo no es el stock, filtro de lote en existencias, stock del lote, costo en cero, no muestra el costo, costo del producto, costo de la ficha, actualice el costo, cambie el costo y no se ve, de donde sale el costo, consignacion de otra bodega, consignacion de otro usuario, no veo una consignacion, cancelar, cancelar reporte, detener consulta, parar la consulta, tarda mucho, cancelar excel, cancelar pdf, filtrar por marca, marca en consignaciones, consignaciones por marca, fecha hasta menor que desde, rango de fechas, fechas al reves, diferencia en el resumen de cuadre, no cuadra y auditoria no muestra nada, caducados, productos caducados, vencidos, lotes vencidos, por vencer, proximos a vencer, vencen este mes, vigentes, selector vencimiento, negativos en lote mas caducidad, nup negativo, nup al vender, caducidad de la migracion, lote partido en varias filas, observaciones cortadas, no se ve toda la observacion, texto cortado con puntos suspensivos, numero de factura en el seguimiento, ref del documento, buscar el documento del negativo, pdf del documento en el seguimiento, facturacion de consignacion en el seguimiento, detalle del movimiento, ver movimiento, de donde salio, quien registro el movimiento, como se ingreso, como salio el producto, documento del movimiento, stock antes y despues, corregir cantidad, cantidad equivocada, ingrese mal la compra, compra en cajas, cajas a unidades, corregir ingreso de compra, editar movimiento, consignaciones con saldo, solo con saldo, filtro saldo, consignaciones liquidadas, sin saldo, consignaciones abiertas, pendientes de liquidar, personalizar consignaciones, columnas de consignaciones, valor saldo, personalizar existencias, personalizar movimientos, personalizar kardex, personalizar valorizacion, personalizar auditoria, ocultar columnas, quitar columnas, columnas del excel, columnas del pdf, boton personalizar, personalizar en cada pestaña
version: 1.64
orden: 40
estado: activo
---

El **reporte de inventarios** muestra las existencias y los movimientos del
periodo, por producto y por bodega. Es la herramienta para el conteo físico y
para valorar lo que hay en almacén.

## El código del producto, siempre en la primera columna

En las cinco pestañas, el **código del producto es la primera columna** de la
tabla —también en el PDF y en el Excel—, para poder identificar el artículo sin
depender del nombre. Se exceptúan las dos vistas que llevan el **nombre** del
producto en una columna aparte y lejos del código: *Lote + consignación*
(pantalla, PDF y Excel) y el **PDF/Excel de Consignaciones detallado**. En esas
dos, el código va **pegado a la columna del nombre** en lugar de abrir la tabla,
para leer de corrido "código — producto".

Dónde aparece según lo que esté mostrando cada pestaña:

| Vista | Qué lleva en la primera columna |
|---|---|
| Existencias (Detallado, Por lotes, Por caducidad, Lote + caducidad) | Código del producto de la fila |
| Existencias (Lote + consignación) | Fecha del documento; el código va justo antes de *Descripción* |
| Movimientos (Detallado) | Código del producto del movimiento |
| Cualquier pestaña con *Agrupar por* en **Por Producto** | Código del producto, y el nombre pasa a la columna siguiente |
| Consignaciones (Detallado) | Códigos de los productos del documento, separados por coma. En el PDF y el Excel cada fila es una línea, y el código va justo antes de *Producto* |
| Auditoría | Código del producto de la discrepancia |

Cuando la fila **no es un producto** —agrupados por categoría, bodega, marca,
tipo, origen, fecha o mes— no hay un código que mostrar y la primera columna
sigue siendo la del grupo.

En **Existencias con *Agrupar por* en Detallado**, la columna Código también
ordena: un clic en su encabezado ordena el listado por código.

## Qué permite ver

- Existencias actuales por producto y bodega, y —si hace falta— desglosadas
  por lote, por caducidad o por ambos.
- Qué lote salió con qué cliente y en qué consignación (*Lote + consignación*).
- Movimientos del periodo: qué entró, qué salió y de dónde vino cada movimiento
  (columnas Entradas, Salidas y Saldo). En la vista **Detallado** los
  movimientos salen ordenados por **fecha, del más antiguo al más reciente**,
  mezclando productos y bodegas; el saldo de cada fila sigue siendo el saldo
  corrido de su propio producto y bodega. Lo mismo en el PDF y el Excel.
  Con una fecha *Desde*, el listado **arranca con el saldo inicial** (ver
  *Saldo inicial en Movimientos*).
- Valor del inventario según el costo registrado (ver *De dónde sale el costo*).
- Consignaciones vigentes/entregadas, a nivel de cabecera con detalle por línea.
- Auditoría: diferencias entre el stock guardado y el saldo real del kardex.

## De dónde sale el costo en Existencias y Valorización

El **costo unitario** de cada producto y bodega es el del **último movimiento
del kardex** (la última compra, ajuste, transferencia, etc.). Con ese costo se
calcula el valor (stock × costo), igual que lo registra la contabilidad.

Si el kardex **no tiene costo** —el producto aún no tiene movimientos en esa
bodega o su último movimiento quedó con costo 0— se usa el **costo de la ficha
del producto** (campo Costo en el módulo Productos).

Por eso, cambiar el costo en la ficha de un producto que **ya tiene compras**
no cambia lo que muestra este reporte: manda el costo del kardex. Para que el
reporte refleje otro costo hay que registrar un movimiento (compra o ajuste)
con ese costo.

Las pestañas **Movimientos** y **Consignaciones** muestran siempre el costo con
que se registró cada movimiento; no usan el de la ficha.

## Ver el stock por lote o por caducidad (selector Detalle)

En **Existencias**, el primer selector (**Detalle**) decide hasta dónde se
desglosa el stock de cada producto. Las cuatro primeras opciones muestran
siempre el mismo total; lo que cambia es en cuántas filas se reparte:

| Detalle | Una fila por | Para qué sirve |
|---|---|---|
| **En general** | producto y bodega | El stock del día a día. Es el que permite editar mínimo, máximo y categoría al hacer clic en la fila. |
| **Por lotes** | producto, bodega y lote | Cuánto queda de cada lote. Si un lote entró con dos caducidades distintas, aquí se ven sumadas. No lleva columna de caducidad (tampoco en el Excel). |
| **Por caducidad** | producto, bodega y fecha de caducidad | Qué se vence y cuándo, sin importar de qué lote venga. |
| **Lote + caducidad** | cada combinación de lote, NUP y caducidad | El máximo detalle, para cuadrar un lote concreto. |
| **Lote + consignación** | cada lote/NUP **entregado en consignación** | Con qué cliente y con qué documento salió cada lote. Ver abajo. |

Mientras el Detalle no esté en *En general*, los selectores **Agrupar por** y
**Estado** quedan desactivados: el desglose ya define las filas por sí solo, y
el estado (quiebre, bajo mínimo, sobre máximo) se mide contra el mínimo y el
máximo del producto en la bodega, que no existen por lote ni por caducidad. El
selector **Consignado** sí aplica en los desgloses.

La columna **Consignación** acompaña al desglose elegido: si la fila no
distingue caducidad, lo consignado tampoco, de modo que el stock propio y lo
que está en poder de clientes siempre se pueden comparar en la misma fila.

> El desglose por lote/caducidad se calcula desde el kardex, no desde el stock
> guardado del producto: el sistema no almacena un stock por lote.

**Los lotes agotados no aparecen.** En los tres desgloses (*Por lotes*, *Por
caducidad* y *Lote + caducidad*) solo se listan las filas cuyo **stock total**
—lo que hay en bodega más lo que está en poder de clientes— es **distinto de
cero**. Un lote que entró y ya salió completo sumaría 0 y solo estorbaría: el
kardex conserva todos los lotes que alguna vez existieron, así que sin este
filtro el listado terminaba siendo casi todo histórico muerto. El total del
reporte no cambia (esas filas aportaban 0). Para ver el movimiento de un lote
ya agotado, está la pestaña **Movimientos**, filtrando por ese lote.

> *En general* sí conserva las filas en cero: ahí la fila es el producto en la
> bodega y "sin stock" (estado **QUIEBRE**) es justamente lo que se quiere ver.
> Y si una fila del desglose muestra un total **negativo**, se sigue mostrando:
> es una inconsistencia que hay que revisar en la pestaña *Auditoría*.

## Qué filtros aplican en Existencias

| Filtro | En general (detallado o agrupado) | Por lotes / caducidad / lote + caducidad | Lote + consignación |
|---|---|---|---|
| Bodega, Categoría, Marca, Producto | Sí | Sí | Sí |
| Lote, NUP, Caducidad desde/hasta | Cambia el Detalle solo (ver abajo) | Sí | Sí |
| Estado | Sí | No (desactivado) | No (desactivado) |
| Consignado | Sí | Sí | Sí (por saldo) |
| Saldo a fecha | Sí | Sí | Sí (consignaciones emitidas hasta ese día) |

En los agrupados (*Por Producto*, *Por Categoría*, *Por Bodega*), **Estado** y
**Consignado** se evalúan en cada producto y bodega **antes** de sumar: el grupo
suma solo los que cumplen.

**Producto**: lo normal es elegirlo de la lista que aparece al escribir. Si se
escribe y se pulsa **Mostrar** sin elegirlo, el texto igual filtra, por nombre
o código que lo contenga. Al volver a escribir en el campo se descarta el
producto elegido antes.

**Saldo a fecha** incluye **todo el día** elegido: los movimientos de esa fecha
cuentan, sea cual sea su hora.

### Ver solo los caducados o los que están por vencer (selector Vencimiento)

En Existencias, el selector **Vencimiento** filtra los lotes por su fecha de
caducidad sin tener que calcular fechas:

| Opción | Qué muestra |
|---|---|
| **Caducados** | Lotes con caducidad **anterior** a hoy. Un lote que vence hoy todavía no cuenta como caducado. |
| **Vencen en 30 días** | Lotes que vencen desde hoy hasta dentro de 30 días. |
| **Vencen en 90 días** | Igual, con 90 días. |
| **Vigentes (no caducados)** | Lotes que vencen hoy o después. |

Si se puso una fecha en **Saldo al**, el vencimiento se cuenta a esa fecha en
lugar de hoy (por ejemplo, qué estaba caducado al cierre del mes). Los lotes
**sin fecha de caducidad** no aparecen con ninguna opción. Se puede combinar con
*Caducidad desde* y *Caducidad hasta*: se muestra lo que cumple los dos. Como es
un filtro de caducidad, el Detalle pasa solo a **Por caducidad** (ver abajo), y
el Excel lo indica en su encabezado.

### Filtrar por lote, NUP o caducidad cambia el Detalle

Si el Detalle está en **En general** y se escribe un **Lote**, un **NUP** o una
**Caducidad**, al pulsar **Mostrar** el Detalle cambia solo y aparece un aviso:

| Filtro escrito | El Detalle pasa a |
|---|---|
| NUP | Lote + caducidad |
| Lote | Por lotes |
| Solo caducidad | Por caducidad |

El motivo: en *En general* la fila es el producto en la bodega y su Stock es la
suma de **todos** sus lotes. El filtro de lote solo decidía qué productos
salían, y el número no coincidía con el saldo de ese lote en **Movimientos**.
En los desgloses el filtro sí recorta la suma, así que el Stock es el del lote.
El PDF y el Excel siguen la misma regla.

## Lote + consignación: qué lote tiene cada cliente

Las otras opciones de *Detalle* responden "cuánto queda"; esta responde **"con
quién salió"**. Cada fila es una **línea de consignación** —un producto con su
lote y su NUP dentro de un documento—, no un par producto/bodega:

| Columna | Qué contiene |
|---|---|
| Fecha / Secuencial | Fecha y número de la consignación |
| Cliente / Asesor | A quién se entregó y qué vendedor la hizo |
| Código / Descripción | Código y nombre del producto de esa línea, uno junto al otro |
| Lote / NUP | Lote y NUP de esa línea |
| Responsable traslado | Quien trasladó la mercadería |
| Bodega | Bodega de la que salió |
| Consignado | Cantidad entregada en esa línea |
| Retornado / Facturado / A cambio | Lo que ya salió del saldo: devuelto, facturado o entregado a cambio de otro producto |
| Saldo | Entregado − retornado − facturado − a cambio: lo que sigue en poder del cliente |

Un clic en la fila abre el **detalle completo de esa consignación**, el mismo
de la pestaña Consignaciones.

**Filtros que aplican**: Bodega, Categoría, Marca, Producto, Lote, NUP,
Caducidad y **Fecha de corte** (aquí significa *consignaciones emitidas hasta
esa fecha*). El selector **Consignado** filtra por saldo: *Con consignado*
deja solo lo que sigue en poder del cliente y *Sin consignado*, lo ya
liquidado. El selector **Estado** queda desactivado: quiebre o bajo mínimo son
estados del stock de un producto, y aquí la fila es una entrega.

> Esta opción aparece solo si el usuario también puede **ver Consignaciones de
> ventas**: muestra datos de ese módulo, no del kardex.

## El reporte solo se genera al pulsar Mostrar

Ninguna pestaña consulta por su cuenta. Elegir un producto o un cliente en el
buscador, cambiar el selector **Detalle** o cambiar **Año** y **Mes** solo deja
el filtro puesto: la tabla no se mueve hasta que se pulsa **Mostrar**.

Así se pueden acomodar varios filtros seguidos sin que cada cambio dispare una
búsqueda —una consulta sin acotar recorre todo el inventario o todo el kardex— y
sin quedarse esperando resultados que todavía no se pidieron.

Al abrir el módulo, y cada vez que se limpian los filtros, la tabla muestra
*Aplica los filtros y genera el reporte* hasta el primer Mostrar.

## Rango de fechas: Hasta no puede ser anterior a Desde

En todas las pestañas, el calendario de **Hasta** no deja elegir un día anterior
a **Desde** (ni Desde uno posterior a Hasta), tanto en las fechas del periodo
como en las de **caducidad**. Si se escribe a mano un rango invertido, **Mostrar**,
**Excel** y **PDF** avisan *«Rango de fechas no válido»* y no consultan.

Antes se podía: el reporte salía sin error pero mal. En *Movimientos*, el
**Resumen de cuadre** mostraba una diferencia (p. ej. *Diferencia de −1.00*) que
no existe, y la pestaña *Auditoría* no encontraba nada porque el inventario sí
estaba bien. Si vio ese aviso, revise primero las fechas.

## Limpiar los filtros

Cada pestaña tiene, en el pie de su tarjeta de filtros (a la derecha), junto al
botón **Mostrar**, un botón con un icono de goma de borrar que devuelve todos sus filtros al valor inicial. No vuelve a consultar
solo: deja la tabla en blanco para que elija los filtros nuevos y pulse Mostrar.

## Ordenar por columna en Existencias

Con *Agrupar por* en **Detallado**, un clic en el encabezado de una columna
ordena el listado por esa columna y un segundo clic invierte el orden. La tabla
se vuelve a pedir con el nuevo orden sin recargar la página y sin perder los
filtros elegidos.

## Ordenar por columna en todas las pestañas

En **Existencias** (con cualquier Detalle o agrupación distinta de *Detallado*),
**Movimientos**, **Valorización**, **Consignaciones**, **Auditoría** y en la
ventana de **detalle de una consignación**, un clic en el encabezado de una
columna ordena por ella y cada clic siguiente invierte el sentido. Los
encabezados se ven igual que en Cuentas por Cobrar: las columnas que se pueden
ordenar llevan un ícono de flechas gris, y la columna activa lo cambia por un
ícono azul que indica el sentido.

- **Primer clic**: las columnas de cantidades (Saldo, Stock, Valor total,
  Consignado…) empiezan de **mayor a menor**; las de texto y fecha, de menor a
  mayor (A→Z, la más antigua primero).

- Ordena las filas que ya están en pantalla, al instante y sin volver a
  consultar. Los números se ordenan como números, las fechas por fecha y el
  texto alfabéticamente (sin distinguir mayúsculas ni tildes).
- En celdas con dos líneas cuenta la primera: en Consignaciones, la columna
  Fecha ordena por fecha (no por número) y Cliente por nombre.
- Las celdas vacías o con "-" quedan siempre al final.
- Al pulsar **Mostrar** otra vez el listado vuelve al orden original.
- El **PDF** y el **Excel** de la pestaña salen en el mismo orden que la
  tabla en pantalla (también el de *Detallado* en Existencias). Si el archivo
  no tiene esa columna (p. ej. *Mínimo* en Existencias agrupado, *Caducidad*
  o *Estado*), sale en el orden normal del reporte. Las filas de TOTALES quedan
  al final.
- En Consignaciones *En general* la pantalla muestra una fila por documento y
  el archivo una por línea: el orden se aplica a las líneas (*Total productos*
  ordena por *Consignado*).
- El **Excel** de la ventana de detalle de una consignación sigue el orden de
  esa ventana. El PDF del documento conserva el orden de sus líneas.
- En Movimientos, ordenar por otra columna que no sea la fecha mezcla el
  orden del kardex: el **Saldo** de cada fila sigue siendo el que tenía en su
  fecha, no un acumulado del nuevo orden.

## Mientras se genera el reporte

Una búsqueda larga (un año de movimientos, todas las existencias, una
exportación) no deja esperando al resto del sistema: mientras carga se puede
abrir otro módulo en otra pestaña del navegador o usar los buscadores de
producto y cliente.

El botón **Mostrar** se **bloquea** mientras esa pestaña genera su reporte —se
pone en gris con un indicador girando— y se libera al llegar los datos o al
fallar la consulta. Así no se lanzan cuatro consultas pesadas por impaciencia.
Cada pestaña tiene su propio botón y su propio bloqueo: se puede dejar cargando
*Movimientos* e irse a pedir *Existencias*.

Con él se bloquean también las demás acciones de esa pestaña: **PDF**, **Excel**
y, en *Auditoría*, **Corregir todo** —que mientras se recalcula estaría operando
sobre el resultado anterior—. Todas vuelven a habilitarse al terminar.

En la tabla aparece mientras tanto un mensaje **"Generando el reporte…"** con
una barra de avance y su porcentaje. El avance tiene dos tramos y el pie de la
barra dice en cuál va:

| Tramo | Qué dice | De dónde sale el porcentaje |
|---|---|---|
| Hasta 80 % | *Consultando la base de datos · 3,2 s* | **Estimado.** El servidor arma la respuesta completa antes de mandar nada, así que no hay avance que informar. La referencia es lo que tardó la última consulta de esa misma pestaña en ese navegador. Si esta tarda más, la barra sigue avanzando cada vez más lento en lugar de quedarse quieta. Los **segundos** de al lado sí son exactos. |
| 80 – 99 % | *Recibiendo datos · 1,4 MB de 4,7 MB* | **Real.** Son los datos que ya llegaron al navegador sobre el total que el servidor anunció. |

La barra no llega a 100 %: al terminar, la tabla con los datos ocupa su lugar.

### Cancelar un reporte que tarda demasiado

Debajo de la barra hay un botón **Cancelar**. Al pulsarlo la consulta se
detiene **también en el servidor** (no solo deja de esperarse en la pantalla),
la tabla avisa *"Consulta cancelada"* y el botón **Mostrar** vuelve a quedar
libre para ajustar los filtros (un rango de fechas más corto, una bodega, una
marca) y volver a consultar. Funciona igual en las cinco pestañas.

El aviso **"Generando Excel…"** o **"Generando PDF…"** de las exportaciones trae
el mismo botón **Cancelar**: corta la descarga y la consulta.

Volver a pulsar **Mostrar** con otros filtros mientras la anterior sigue
corriendo también cancela la anterior en el servidor.

Si aun así se llegaran a solapar dos búsquedas de la misma pestaña, la anterior
se descarta y la tabla muestra solo el resultado de la última.

## Cómo se calcula el stock (saldo en vivo)

El **saldo de Movimientos** y el **stock de Existencias** se calculan siempre
en vivo, sumando y restando el kardex (`SUM(cantidad)`: entradas suman,
salidas restan) — nunca se confía en un campo de saldo guardado
(`stock_posterior` del kardex, `productos_bodegas.stock_actual`). Esto evita
que un stock cacheado desincronizado (por ejemplo, por una migración
incompleta) muestre un número que no corresponde a la suma real de
movimientos.

## Ver el detalle de un movimiento (de dónde salió o entró)

En la pestaña **Movimientos**, con *Agrupar por* en **Ninguno** (detalle), cada fila
de entrada o salida se puede **pulsar**: abre la ventana **Detalle del movimiento**,
de solo lectura, que explica cómo se registró ese movimiento:

- **El movimiento**: si fue entrada o salida y cuánto, el producto, la bodega, la
  unidad, el **stock antes y después** que se grabó en ese momento, el costo unitario
  y total, el lote, NUP, fabricación y caducidad, si generó asiento contable, quién lo
  **registró** y cuándo (y quién lo modificó, si cambió), y sus observaciones.
- **El documento que lo generó**, con su número y el ícono rojo para descargar su
  **PDF**: fecha, estado, cliente o proveedor, totales y sus líneas. Aplica a facturas,
  notas de crédito, recibos, compras, consignaciones, facturaciones de consignación,
  retornos y cambios de producto. Si no tienes permiso para ver el módulo de ese
  documento, solo se muestra su número.
- **Los demás movimientos de inventario del mismo documento** (otros productos, lotes
  o bodegas, y sus correcciones), con el que abriste resaltado.

Si el movimiento está **anulado**, es una **corrección** (reverso, reactivación,
edición o eliminación) o es de **otro ambiente**, la ventana lo avisa arriba. Las
filas del saldo inicial y las de las vistas agrupadas no abren detalle.

### Corregir la cantidad de un movimiento

Si un documento movió una cantidad equivocada (p. ej. una compra de **6 cajas de 25**
ingresó **6** en vez de **150**, y luego la consignación, el reingreso de su
facturación y la factura también movieron 6), en el detalle del movimiento aparece el
recuadro **Corregir cantidad y costo de este movimiento** en los movimientos de:

| Movimiento | Permiso que se necesita |
|---|---|
| Compra y nota de crédito de compra | Modificar en **Compras** |
| Consignación | Modificar en **Consignaciones** |
| Facturación de consignación (reingreso) | Modificar en **Facturación de consignaciones** |
| Factura de venta | Modificar en **Facturas de venta** |

1. Escribe la cantidad correcta y elige la **unidad** en que la escribes (las del
   mismo tipo que la unidad del producto). Al lado se ve a cuánto equivale en la
   unidad del producto, p. ej. *= 150 UNIDAD*.
2. Si el **costo** también está mal, escribe el **costo unitario** en esa misma unidad
   (10,00 la caja). Déjalo vacío para mantener el costo total. Se puede corregir solo el
   costo, sin cambiar la cantidad.
3. Pulsa **Guardar corrección** y confirma.

Qué cambia: la cantidad del movimiento (conserva si es entrada o salida) y el
**stock de la bodega**. Sin costo escrito, el **costo total** del movimiento se mantiene y
se reparte entre la nueva cantidad (cambia el costo unitario), así que los **asientos** de
esos documentos siguen cuadrando y no hay que rehacerlos. Si escribes un costo que cambia
el total de una consignación, un reingreso o una factura, sale un aviso: su asiento se armó
con el costo anterior y hay que revisarlo o rehacerlo desde el documento. La observación del movimiento
guarda la corrección (*Corregido el …: 6 → 150 (6 CAJA X25 = 150)*) y queda en la
auditoría.

Qué **no** cambia: el documento. En la **compra**, lo *enviado a inventario* sí se ve
corregido (lo lee del kardex). La consignación, la facturación y la factura conservan
sus cantidades, saldos, PDF y XML; la corrección es solo del stock.

**Orden para corregir una cadena**: primero la **compra** (la entrada), después la
**consignación**, luego el **reingreso** de la facturación y al final la **factura**.
Si se corrige una salida antes de que exista el stock, la bodega quedaría en negativo
y no se permite. Si la bodega ya está en negativo, se permite la corrección que no lo empeora.

No se puede corregir si la fecha del movimiento está en un **período contable
cerrado**, si el movimiento está anulado o si la corrección dejaría la bodega en
negativo. Los retornos y cambios de consignación se corrigen desde su documento. Para
evitar el error en documentos nuevos, en la línea de la consignación elige la unidad
de la caja (6 cajas mueven 150 unidades); requiere que el establecimiento muestre la
unidad de medida.

## Saldo inicial en Movimientos

En **Movimientos**, vista **Detallado**, cuando hay una fecha *Desde* (por
ejemplo, al elegir un mes), el listado empieza con una fila **SALDO INICIAL**
por cada producto y bodega: lo que había antes de esa fecha, sumando todo el
kardex anterior. A partir de ahí, el **Saldo** de cada movimiento del periodo
parte de ese valor, así que el saldo de la última fila es el stock real al
cierre del periodo.

- Sin producto elegido, sale el saldo inicial de los productos y bodegas que
  **tuvieron movimientos** en el periodo.
- Con un producto elegido, sale el saldo inicial de **todas sus bodegas**,
  aunque no se hayan movido en el periodo.
- Si el saldo inicial es cero, no se muestra la fila (el saldo parte de cero).
- Respeta los filtros de bodega, categoría, marca, lote, NUP y caducidad.
- **No** se calcula si se filtra por **Tipo**, **Origen**, **Usuario** u
  **Observaciones**: con esos filtros solo se ve una parte de los movimientos y
  el saldo corrido ya no es un stock, así que sumarle el saldo inicial daría un
  número engañoso. Tampoco con el año en *Todos* (no hay periodo anterior).
- El PDF y el Excel llevan las mismas filas de saldo inicial.

## Resumen de cuadre en Movimientos

Al elegir un **producto** en **Movimientos** y pulsar **Mostrar**, sobre la tabla
aparece el **Resumen de cuadre**, con una fila por bodega:

| Columna | Qué suma |
|---|---|
| **Saldo inicial** | Lo que había antes de la fecha *Desde* (0 si el año está en *Todos*) |
| **+ Entradas** | Compras, cargas, retornos, reingresos, ajustes de entrada del periodo |
| **− Salidas** | Consignaciones, facturas, ajustes de salida del periodo |
| **± Correcciones** | Reversos y reactivaciones por cambio de estado, eliminaciones y ediciones (ver abajo), con cuántos movimientos son |
| **= Saldo final** | Saldo inicial + entradas − salidas ± correcciones. Es el saldo de la última fila del listado |
| **Existencias** | Lo que muestra la pestaña **Existencias** a la fecha *Hasta*, con los mismos filtros de bodega, lote, NUP y caducidad |
| **Cuadre** | **Cuadra** si el saldo final y Existencias son iguales |

Respeta los filtros de bodega, lote, NUP y caducidad. Si se filtra por **Tipo**,
**Origen**, **Usuario** u **Observaciones**, no se muestran ni el resumen ni la
columna **Saldo** del listado (en pantalla, PDF y Excel): con esos filtros solo
se sumarían los movimientos elegidos y el número no sería el stock. Para verlos,
quite esos filtros.

**Si sale "No cuadra"**, el resumen dice la diferencia y su causa. La causa
normal son **movimientos de otro ambiente** (pruebas/producción): Existencias
los suma y Movimientos no los muestra. Si no es eso, revise la pestaña
*Auditoría*.

## Correcciones: reversos por Borrador, eliminaciones y ediciones

Algunos movimientos no son mercadería nueva, sino la **corrección** de un
movimiento anterior del mismo documento. En el listado llevan la etiqueta
**Corrección** junto al Origen (y *[Corrección]* en el Excel/PDF):

| Origen | Cuándo se genera |
|---|---|
| Retorno de consignación (cambio de estado) | Al pasar un retorno de *Emitida* a *Borrador* o *Anulada* (salida: se deshace la entrada) y al volverlo a *Emitida* (entrada otra vez) |
| Retorno de consignación (reversa) | Al eliminar un retorno emitido |
| Consignación (editada) / (reversa) | Al editar o eliminar una consignación |

Un retorno **solo se puede editar en Borrador**, así que para cambiar hasta una
observación el usuario lo pasa a Borrador y lo vuelve a emitir. Eso deja dos
movimientos (salida y entrada) que se anulan entre sí.

El filtro **Correcciones** decide qué se ve:

- **Ocultar las que se anulan** (por defecto): no se muestran las correcciones
  que suman cero entre sí (un retorno pasado a Borrador y vuelto a *Emitida*),
  ni los documentos que en neto no movieron nada (un retorno creado y eliminado,
  o pasado a Borrador y dejado así, dentro del periodo). **El saldo final no
  cambia**, y el resumen de cuadre dice cuántos movimientos se ocultaron.
- **Mostrar todas**: el kardex completo, movimiento por movimiento, para
  auditar.

Una corrección que **no** se compensa siempre se ve. Por ejemplo, el reverso de
un retorno que se quedó en Borrador cuando su entrada es de un periodo anterior.
Si se elige un **Origen**, no se oculta nada.

## NUP y caducidad: cómo se agrupan los lotes

En *Por caducidad* y *Lote + caducidad* el reporte corrige dos formas de
registrar que partían un mismo lote en varias filas, una positiva y muchas
negativas, aunque no faltara mercadería:

- **NUP que se pone al vender.** El lote entra sin NUP (compra, migración) y
  cada unidad sale con su NUP (consignación, factura). Un NUP solo forma una fila
  propia si **entró** con ese NUP (compra, ajuste, transferencia…); si no, sus
  salidas se descuentan de la fila del lote sin NUP. Un retorno o una nota de
  crédito no cuentan como entrada: devuelven una unidad que ya había salido.
- **Un lote, una caducidad.** Muchos lotes quedaron registrados con varias
  caducidades: la principal y variantes (el fin de ese mes, una fecha suelta o,
  en lo migrado sin vencimiento, la fecha del propio movimiento). Las salidas
  iban a una y las entradas a otra, y el lote aparecía partido en negativos y
  positivos. Como un lote del fabricante tiene una sola caducidad, el reporte
  muestra todo el lote con la caducidad con la que **entró la mayor cantidad**
  (si empatan, la de la primera entrada). Desde la versión 1.56 los documentos
  de salida (factura, consignación, transferencia, POS, encerado…) proponen y
  graban esa **misma** caducidad al elegir el lote, así que las ventas nuevas ya
  no crean variantes.

Esto solo cambia cómo se agrupa: **el kardex no se modifica** y el stock total
del producto es el mismo. Lo consignado y el filtro **Vencimiento** usan la
misma caducidad corregida. Con un filtro de **NUP** escrito no se agrupa: se ven
los movimientos de esa unidad tal como se registraron. En el *Seguimiento* cada
movimiento muestra el NUP y la caducidad con que se registró.

## Por qué una fila sale en negativo (seguimiento)

En **Existencias**, cuando el stock de una fila es **negativo** el número se ve
en rojo y se puede **pulsar**: abre el *Seguimiento del stock negativo*, que
muestra exactamente los movimientos de kardex que producen ese número.

Está disponible en *En general*, *Por lotes*, *Por caducidad* y *Lote +
caducidad*. No está en los agrupados (por producto, categoría o bodega): esa
fila resume varios productos o bodegas, así que no hay un historial único que
seguir. Pulsar el número **no** abre la edición de mínimo/máximo: esa se sigue
abriendo haciendo clic en el resto de la fila.

El seguimiento respeta la clave de la fila: si estás en *Por lotes*, sigue ese
lote (sumando todas sus caducidades, igual que la fila); si estás en *En
general*, sigue el producto en esa bodega con todos sus lotes. También aplica
la **fecha de corte** con la que se generó la tabla, para que el saldo final
del seguimiento sea el mismo número que estás mirando.

### Qué muestra

1. **Un diagnóstico arriba**, en una frase: en qué fecha y con qué documento (con su **número**, p. ej. 001-001-000000123, para buscarlo en su módulo, y el ícono de su **PDF**) el
   saldo cruzó a negativo por primera vez, y cuánto salió en ese movimiento.
2. **Los movimientos, en orden cronológico**, con su **saldo corrido** y el texto completo de cada columna (las observaciones largas pasan a la línea siguiente). La fila
   donde el saldo pasa a negativo va resaltada en rojo.
3. **Los otros lotes del mismo producto y bodega**, con su saldo, ordenados de
   más negativo a más positivo.

### Las tres causas que el seguimiento nombra solo

| Aviso | Qué significa | Qué revisar |
|---|---|---|
| **Esta clave no tiene ninguna entrada** | Solo hay salidas: el stock salió sin haber ingresado nunca con ese lote o esa caducidad | Suele ser una venta a la que se le asignó un lote que nunca se compró, o una compra/ingreso sin registrar |
| **N movimientos son de otro ambiente** | Hay movimientos con un `tipo_ambiente` distinto al de la empresa. **Suman en Existencias pero no se ven en la pestaña Movimientos**, así que el negativo parece salir de la nada si solo se mira allí | Van marcados en la tabla del seguimiento con la etiqueta *otro ambiente* |
| (sin aviso, pero visible abajo) **El mismo lote escrito de dos formas** | `A-123` y `A 123`, o uno con un espacio al final, se agrupan por separado: uno queda negativo y el otro con el positivo que le sobra | La tabla *Otros lotes del mismo producto y bodega* los pone juntos; se corrigen desde los documentos que los crearon |

La tabla de abajo es la única parte del modal que **ignora** los filtros de lote,
NUP y caducidad de la pantalla: si los aplicara, escondería justo el lote gemelo
que se está buscando. En *En general* esa tabla no muestra "los otros" lotes sino
**de qué se compone la fila**, y el título lo dice.

> El seguimiento **no corrige nada**: solo explica. La corrección se hace en el
> documento que originó el movimiento, o —cuando lo que está desfasado es el
> stock guardado frente al kardex— desde la pestaña **Auditoría**.

> No confundir con *Auditoría*: esa pestaña compara el stock **guardado** con el
> del kardex y no detecta negativos (si los dos valores coinciden en −50, para
> ella no hay discrepancia). El seguimiento es lo contrario: da por bueno el
> kardex y explica cómo llegó a ser negativo.


## Para el conteo físico

El uso más común: se imprime el listado de existencias, se cuenta en bodega, se
anotan las diferencias y se ajustan en Inventario. Es lo que convierte un conteo
en una corrección trazable en lugar de un número cambiado a mano.

## Solo productos inventariables

Únicamente aparecen los productos marcados como **inventariables**. Si un
artículo no está en el reporte, revise su ficha antes de dar por perdido el
stock.

## Exportar

Disponible en **PDF** y **Excel**. Para el conteo, el PDF es el más práctico.

### Encabezado del Excel de Existencias

Antes de la tabla, el Excel de **Existencias** indica a qué corresponde el
stock que trae:

- **Saldo al**: la fecha de *Saldo a fecha* si se eligió una; si no, la fecha y
  hora de la descarga con la nota *(saldo actual)*.
- **Generado el**: fecha y hora en que se descargó el archivo.
- **Todos los filtros** de la pantalla con su valor: Detalle, Agrupar por (solo
  con Detalle *En general*), Bodega, Categoría, Marca, Producto, Estado,
  Consignado, Lote, NUP y el rango de Caducidad. Los que no se usaron dicen
  *Todos* o *Todas*. Si se escribió un producto sin elegirlo de la lista, sale
  como **Búsqueda**.
- **No se repite lo que ya está en las columnas**: si el Excel trae la columna
  Bodega, Categoría, Producto, Estado, Consignación, Lote, NUP o Caducidad, ese
  filtro no aparece en el encabezado, porque el dato se lee en cada fila. La
  única excepción es un rango de Caducidad aplicado (desde/hasta), que sí se
  indica aunque exista la columna.

### Encabezado del Excel de Movimientos

El Excel de **Movimientos** lleva el mismo tipo de encabezado:

- **Periodo** (fechas Desde/Hasta; sin ellas, *Todo el histórico*) y
  **Generado el**.
- **Agrupar por**, **Correcciones** y los filtros con su valor: Tipo, Bodega,
  Categoría, Marca, Origen, Usuario, Producto, Lote, NUP, Caducidad y
  Observaciones. Los que no se usaron dicen *Todos* o *Todas*.
- Con la misma regla: si el Excel trae la columna (por ejemplo Bodega, Producto,
  Tipo, Origen, Lote u Observaciones en *Detallado*), ese filtro no se repite
  arriba. El Periodo y un rango de Caducidad aplicado se indican siempre.

### Excel o PDF con muchos datos

Cada descarga tiene un máximo de filas:

| Formato | Máximo por descarga | Por qué |
|---|---|---|
| **Excel** | Depende de las columnas de la vista: unas **20.000 filas** en Movimientos detallado | Más filas agotan la memoria del servidor |
| **PDF** | **1.000 filas** | El PDF tarda cada vez más con el largo: 1.000 filas ya son cerca de un minuto |

Si el reporte lo supera, en vez de descargar aparece el aviso **Demasiados datos
para Excel** (o **para PDF**) con el total de filas y el máximo permitido. Si el
PDF no alcanza, pruebe con el Excel, que admite muchas más filas.

Para descargarlo, parta el reporte y exporte cada parte por separado:

- **Movimientos y Consignaciones**: filtre por año con *Fecha desde* y *Fecha
  hasta* (del 01-01 al 31-12 de un mismo año). Si un año sigue siendo mucho,
  hágalo por meses o trimestres.
- **Existencias y Valorización**: acote por bodega, categoría o producto, o use
  *Agrupar por* en lugar del detalle.

## Pestaña Consignaciones

Muestra la mercadería que está **en poder de clientes**: lo entregado en
consignación menos lo devuelto y lo facturado.

### Qué muestra cada fila

Cada fila es una **consignación** (un documento), con:

| Columna | Qué contiene |
|---|---|
| Código | Códigos de los productos de la consignación, separados por coma |
| Fecha | Fecha de emisión y, debajo, el secuencial del documento |
| Cliente | Nombre y, debajo, la identificación |
| Asesor | Vendedor asignado a la consignación |
| Responsable traslado | Quien trasladó la mercadería |
| Lote | Lotes de las líneas de la consignación, separados por coma |
| NUP | NUP de las líneas, separados por coma |
| Total productos | **Suma de las cantidades entregadas** y, debajo, cuántas líneas tiene el documento. Al pasar el mouse se ve el desglose: consignado, retornado y facturado |
| Saldo | Entregado − devuelto − facturado: lo que sigue en poder del cliente |
| Estado | Entregada, Emitida o Anulada |

Una consignación **Anulada** se sigue listando, pero su **Saldo es 0**: al
anularla la mercadería volvió a la bodega, así que el cliente ya no tiene nada.
Tampoco suma en la columna **Consignado** de la pestaña Existencias.

Cuando la consignación mezcla varios códigos, lotes o NUP, la celda los muestra
separados por coma y recorta con puntos suspensivos; el valor completo aparece
al pasar el mouse.

### Búsqueda y filtros

Los filtros de **Producto, Bodega, Marca, Lote, NUP y Caducidad** actúan sobre
las líneas: si busca un lote o una marca, el "Total productos" y el "Saldo" de cada fila suman
**solo** las líneas de ese lote, no el documento entero. Los de **Cliente,
Asesor, Responsable, Estado, fechas y N° Consignación** actúan sobre el
documento completo. El N° de consignación acepta tanto el secuencial solo
(`000000113`) como el número con serie (`001-001-000000113`).

### Ver solo las consignaciones con saldo (filtro Saldo)

El filtro **Saldo** deja ver:

| Opción | Qué muestra |
|---|---|
| Todas | Todas las consignaciones (lo de siempre) |
| Con saldo | Solo las que el cliente **todavía tiene en su poder**: saldo del documento mayor a cero |
| Sin saldo | Solo las ya liquidadas (todo retornado, facturado o entregado a cambio) y las anuladas |

Se decide por **documento**: una consignación con saldo sale entera, con su
"Total productos" completo aunque algunas de sus líneas ya estén liquidadas. En
**Por cliente** y **Por producto** solo se cuentan y suman las consignaciones
que cumplen el filtro. El Excel y el PDF de la pestaña respetan el filtro.

### Personalizar la pestaña

El botón **Personalizar** del encabezado de la tarjeta de Consignaciones elige
qué columnas se ven en pantalla, en el Excel y en el PDF, la orientación del PDF
y qué filtros de la pestaña se muestran (ver
[Personalizar un reporte](../guias/personalizar-reportes.md)). La ventana abre en
la vista que esté elegida en **Agrupar por** (Detallado, Por cliente o Por
producto) y se puede cambiar de vista dentro de ella. Además de quitar columnas,
se puede agregar **Valor saldo** (el saldo valorizado al costo de la
consignación), que por defecto no aparece. En Detallado la pantalla muestra una
fila por consignación y el Excel/PDF una por línea: por eso varias columnas
(Producto, Bodega, Retornado, Facturado, N.º de documentos…) solo se eligen para
el Excel y el PDF. Las demás pestañas tienen el mismo botón (ver
[Personalizar las columnas de cada pestaña](#personalizar-las-columnas-de-cada-pestaña)).

### Detalle de una consignación

Al hacer clic en una fila se abre el detalle con sus líneas de producto:
**código del producto** (primera columna), producto, bodega, lote, NUP,
consignado, retornado, facturado, a cambio y saldo, con una fila de
**totales** al pie.

La barra superior del detalle tiene un botón **PDF** que descarga el **estado
completo de la consignación**: el mismo diseño del comprobante de Consignaciones
de Ventas, pero con las columnas *Ret* (retornado), *Fact* (facturado) y
**Saldo** llenas por cada línea, una fila de totales y, al cierre, el resumen:
consignado, devuelto, facturado, entregado a cambio y **saldo en poder del
cliente**. Ese PDF es siempre el documento **entero**, aunque el detalle esté
filtrado por lote, producto o bodega, y usa el modelo general del sistema aunque
la empresa tenga una plantilla de diseño activa para la consignación. Se descarga
sin firmas: es un estado del documento, no un comprobante de entrega.

Junto al PDF está el botón **Excel**, que descarga también el documento
**entero**: una fila por línea con consignado, retornado, facturado, a cambio y
saldo, más dos columnas con los **números de los retornos** (*N.º retornos*) y
de las **facturas de venta** (*N.º facturas*) que explican esas cantidades. Al
final lleva una fila de **totales**.

Si hay filtros de línea activos, el detalle muestra **solo las líneas que
coinciden** — así los totales del detalle cuadran con los de la fila del
listado — y avisa con un enlace **Ver todas las líneas** para mostrar el
documento completo.

### Excel de la pestaña Consignaciones

En la vista **Detallado**, el Excel (y el PDF) de la pestaña trae una fila por
línea de producto con las mismas columnas que el Excel de una consignación:
*N.º retornos* junto a *Retornado*, *N.º facturas* junto a *Facturado* y una
fila de **TOTALES** al final (consignado, retornado, facturado, a cambio y
saldo). Si una línea tiene varios documentos, van separados por coma. Ya no
lleva la columna *Valor a costo*, ni tampoco las vistas agrupadas (por cliente o
por producto).

### De dónde salen "Retornado" y "Facturado"

Las cantidades **Retornado** y **Facturado** son enlaces: al hacer clic se
abren los documentos que las explican, con su fecha, número, cantidad, total y
un botón para **imprimir el PDF** de cada uno.

- **Retornado**: los retornos de consignación emitidos (módulo Retornos CV).
- **Facturado**: la **factura de venta** (su número real
  `establecimiento-punto-secuencial`), no el documento interno de facturación
  de consignación. Si la factura no está en estado *facturada*, se indica su
  estado debajo del número.

La columna **A cambio** es lo que el cliente se quedó como reposición en un
[Cambio de productos](modulos/cambio-producto-cv): también baja del saldo
(`saldo = consignado − retornado − facturado − a cambio`), aunque no abre
documentos al hacer clic. Los cambios emitidos desde la versión 1.16 registran
esa unidad como **facturada** en la factura de venta de lo que el cliente
devolvió: aparece en **Facturado**, con el número de esa factura, y no en *A
cambio*.

El PDF se abre en el módulo dueño del documento, así que el botón **solo
aparece si el usuario tiene permiso de ver** sobre **Facturas de Venta** o
**Retornos CV**, según el caso; si no lo tiene, la columna PDF no se muestra.
Si el documento fue eliminado, en lugar del botón aparece un guion.

## Pestaña Auditoría

Compara, para cada producto y bodega, el stock **guardado**
(`productos_bodegas.stock_actual`) contra el **real** (la suma en vivo del
kardex). Solo se listan las combinaciones que difieren.

**Con qué criterio se calcula el "real".** Con exactamente el mismo que usan
los movimientos (ventas, compras, consignaciones, ajustes…) cuando recalculan
el stock guardado: se suman solo los movimientos del **ambiente de la empresa**
(`tipo_ambiente`) y el resultado se redondea a **dos decimales**. Ese mismo
criterio lo aplican el botón **Corregir** y el recálculo que hace la ficha de
producto al registrar un saldo inicial o un ajuste. Que los tres coincidan es lo
que garantiza que, una vez corregida una fila, el siguiente movimiento no la
vuelva a desigualar.

Antes no era así: la Auditoría y Corregir sumaban **todo** el kardex, sin
filtrar ambiente ni redondear. En una empresa con movimientos de otro ambiente
—por ejemplo, históricos que entraron con el valor por defecto antes de que se
guardara la columna— la pestaña marcaba una discrepancia que el recálculo nunca
iba a incluir, Corregir la igualaba a esa suma y el siguiente movimiento la
volvía a desigualar: la misma fila reaparecía cada vez. Los movimientos de otro
ambiente **no son tema de la Auditoría**: se detectan y se marcan en el
*seguimiento* de un stock negativo de la pestaña Existencias (aviso *N
movimientos son de otro ambiente*) y se normalizan con el script
`database/fix_inventario_kardex_tipo_ambiente.sql`.

El botón **Corregir** de cada fila deja el stock guardado igual al real del
kardex — es la única acción de escritura del módulo. Antes de corregir,
confirme que el kardex de ese producto/bodega está completo; si el kardex
tiene movimientos faltantes, "corregir" solo iguala el guardado a un kardex
incompleto, no repara el dato real. Ante la duda, un conteo físico es la única
forma de saber el stock verdadero.

Toda corrección queda registrada en la auditoría del sistema
(`log_sistema`), con el valor anterior y el nuevo.

**Corregir todo**: además del botón por fila, hay un botón **Corregir todo** en la
cabecera de la tabla que corrige de una vez todas las discrepancias visibles con
los filtros actuales (respeta bodega/producto/búsqueda si están puestos). Pide
confirmación mostrando cuántas va a corregir antes de ejecutar. Cada corrección
individual queda igual de auditada en `log_sistema` que si se hiciera fila por
fila.

La Auditoría siempre queda limitada a la empresa activa en sesión, sin importar
el nivel del usuario: cada empresa revisa su propio inventario.

### Por qué aparecen discrepancias

Además de migraciones incompletas, la causa más frecuente es una condición de
carrera: dos movimientos del mismo producto/bodega procesándose casi al mismo
tiempo (dos ventas simultáneas, una compra mientras se hace un ajuste, etc.)
podían leer el mismo stock de partida y uno sobrescribía silenciosamente el
resultado del otro en el caché — aunque el kardex sí quedaba completo. Se
corrigió con un bloqueo por producto/bodega (`InventarioRepository::lockStock()`)
en todos los puntos donde se lee el stock antes de escribirlo (ventas,
compras, consignaciones, retornos, cambios de producto y ajustes manuales).
Los productos con discrepancias que ya existían antes de esta corrección
siguen apareciendo aquí hasta que se corrigen manualmente.

Otras causas, menos frecuentes:

- **Migración desde el sistema anterior**: en las primeras versiones el kardex
  migrado no actualizaba el stock guardado. Las empresas migradas antes de esa
  corrección arrastran diferencias en todos sus productos con movimientos.
- **Escrituras fuera del flujo estándar**: cualquier proceso que inserte o
  anule movimientos del kardex sin pasar por el inventario del sistema deja la
  copia guardada desfasada.

**¿Si corrijo ahora, vuelve a descuadrar?** No, salvo que ocurra una de las
causas anteriores. El bloqueo por producto/bodega evita la condición de carrera
y, como la Auditoría, Corregir y el recálculo de los movimientos usan el mismo
criterio, una fila corregida se mantiene igual mientras los movimientos entren
por el sistema. Trabajar con saldos positivos (no permitir vender sin stock) es
otra regla distinta: impide negativos, pero no tiene relación con que la copia
guardada coincida con el kardex.

### Comprobar el inventario con la contabilidad

El botón **Comprobar con Contabilidad** (en la cabecera de la tabla de
Auditoría, junto a *Corregir todo*) compara el **valor** del inventario según el kardex con el saldo de
las **cuentas de inventario** de la contabilidad (las configuradas para
compras, ventas, recibos, importaciones y consignaciones), al inicio y al final
del período, y lista documento por documento lo que cada lado movió. No
modifica nada.

- **"Según Kardex"** es el valor por movimientos, de **todas las bodegas**:
  cada entrada suma su costo y cada salida resta el costo con que salió (el
  mismo que la venta lleva a Costo de Ventas). **No es** el valor de la pestaña
  Valorización, que multiplica el stock por el último costo.
- Los filtros de bodega, producto y búsqueda de la pestaña no aplican: la
  contabilidad no distingue bodega ni producto.
- Los **ajustes del módulo Inventario** (y los de la pestaña Existencias) tienen su
  propio asiento y salen como *Ajuste de inventario*. Los ajustes anteriores a
  esa función, los que hace la ficha de un producto, las cargas de inventario,
  las órdenes de taller y los saldos iniciales del kardex no generan asiento:
  salen como *Documento sin asiento*. Las
  **facturas migradas** del sistema anterior sí tienen asiento, pero solo de la
  venta (sin el costo contra inventario): salen como *Asiento sin cuenta de
  inventario*, con enlace a ese asiento. Una compra
  sale como *Monto distinto* cuando el asiento registró el inventario por el
  precio de la factura y el kardex por otro costo.
- Solo la ve quien tiene acceso a la contabilidad: permiso de ver el módulo
  **Estados financieros** en la empresa activa.

Cómo leer la pantalla y qué significa cada situación:
[Comprobar un módulo con la contabilidad](../conceptos/comprobacion-con-contabilidad.md).

## Cuántas filas se muestran

En pantalla, cada pestaña muestra **como máximo 5.000 filas**. Si el resultado
llega a ese tope, la tabla lo dice en su última fila: no es un error, es que
el filtro es demasiado amplio para leerlo en pantalla. Dos salidas:

- Afinar los filtros (una bodega, una categoría, un rango de fechas).
- Descargar el **Excel** o el **PDF**, que llegan hasta 50.000 filas y también
  avisan en su última línea si hubiera que recortar.

El desglose *Por lotes* y *Lote + caducidad* es el que más filas genera: cada
producto se multiplica por sus lotes en cada bodega. Conviene usarlo con un
producto o una bodega ya elegidos.

En **Movimientos**, el selector Año arranca en el año más reciente con
movimientos en vez de *Todos*: el saldo corrido obliga a recorrer todo el
histórico del kardex, y sin acotar la fecha la consulta tarda unos segundos
para luego mostrar un listado recortado igualmente. Se puede poner *Todos*
cuando haga falta.

## Qué bodegas ve cada usuario

El reporte muestra únicamente las bodegas a las que el usuario tiene acceso,
según *Bodegas → pestaña Accesos*. Por defecto todos ven todas las bodegas de su
empresa: solo se ocultan aquellas cuyo acceso se le haya quitado expresamente
ahí.

- El filtro **Bodega** de cada pestaña ofrece solo las bodegas permitidas
  (salvo Consignaciones, ver abajo).
- **También se aplica con el filtro en *Todas***: el listado, los indicadores, el
  PDF y el Excel de Existencias, Movimientos, Valorización y Auditoría cuentan
  únicamente esas bodegas. Escribir a mano el número de una bodega ajena en la
  dirección no devuelve nada.
- **Excepción: la pestaña Consignaciones no se limita por bodega.** Quien tiene
  esa pestaña ve todas las consignaciones de la empresa —listado, búsqueda por
  número, detalle, documentos de cada línea, PDF y Excel—, aunque las haya
  emitido otro usuario desde una bodega a la que él no tiene acceso. Su filtro
  **Bodega** ofrece todas las bodegas de la empresa. El
  desglose *Lote + consignación* de Existencias sí respeta las bodegas
  permitidas, porque es stock.
- Ajustar inventario, editar mínimo/máximo y corregir la auditoría rechazan una
  bodega sin acceso con *No tiene acceso a esa bodega*.
- **Administrador (nivel 2) y superadministrador (nivel 3)** ven todas las
  bodegas de la empresa, sin excepción.

## Permisos

- El permiso de **ver** sobre este módulo abre la página. **No hace falta tener
  permiso sobre Inventario ni sobre Consignaciones de Ventas**: el reporte ya no
  depende de otros módulos.
- Qué pestañas ve cada usuario de **nivel 1** lo decide el administrador en
  *Configuración → Permisos por módulo*, tarjeta **Pestañas que puede ver —
  Reporte de Inventarios**: una casilla por pestaña (Existencias, Movimientos,
  Valorización, Consignaciones y Auditoría). **Sin configurar nada, ve las cinco**;
  desmarcar una la oculta.
- El reporte se abre en la primera pestaña visible, en el orden de la barra. Si
  le ocultaron todas, en lugar de las pestañas ve un aviso que le indica pedir al
  administrador que le habilite alguna.
- La misma regla vale para los datos, el PDF y el Excel de cada pestaña y para sus acciones (editar mínimo/máximo, ajustar inventario, corregir la auditoría, ver el detalle de una consignación): una dirección escrita a mano responde *No tiene permiso para esta acción*. El detalle *Lote + consignación* de Existencias exige ver la pestaña Consignaciones.
- Editar mínimo/máximo y categoría, ajustar inventario y corregir la auditoría exigen además el permiso de **actualizar** sobre este reporte.
- El **administrador** (nivel 2) y el **superadministrador** (nivel 3) ven las cinco pestañas siempre.
- Los permisos se asignan en *Configuración → Permisos por módulo*.

## Errores frecuentes

- **No veo una pestaña (o ninguna)**: a ese usuario se la ocultaron en
  *Configuración → Permisos por módulo*, tarjeta *Pestañas que puede ver —
  Reporte de Inventarios*. El administrador la vuelve a marcar y el usuario
  recarga la página. Ya no depende de los permisos de Inventario ni de
  Consignaciones de Ventas.
- **Un producto no aparece**: no es inventariable.
- **Falta una bodega, o su stock no suma en los totales**: a ese usuario se le
  quitó el acceso a esa bodega en *Bodegas → Accesos*. Es una restricción de
  acceso, no un filtro: poner *Todas* en el selector no la trae de vuelta. No
  aplica a la pestaña Consignaciones, que muestra las de todas las bodegas.
- **El stock está en otra bodega**: revise el filtro de bodega.
- **Movimientos y Existencias dan números distintos**: elija el producto en
  Movimientos y mire el *Resumen de cuadre*, que compara los dos y dice la
  causa. Revise también que Movimientos no tenga filtros de Tipo, Origen,
  Usuario u Observaciones (con ellos no se muestran el Saldo ni el resumen).
- **No aparece la columna Saldo en Movimientos**: hay un filtro de Tipo,
  Origen, Usuario u Observaciones. Quítelo para ver el saldo (el stock).
- **Aparece "Reverso por cambio a Borrador del Retorno…"**: alguien pasó ese
  retorno a Borrador (normalmente para editarlo). Si luego lo volvió a emitir,
  hay una entrada por reactivación que lo compensa; con *Correcciones* en
  *Ocultar las que se anulan* el par no se muestra. Si no hay reactivación, el
  retorno sigue en Borrador y esa mercadería no cuenta en el stock.
- **El valor no coincide con la contabilidad**: compare contra el mayor de la
  cuenta de inventario; las diferencias suelen venir de compras sin procesar sus
  entradas.
- **Existencias y Valorización vacías, pero Movimientos (Kardex) sí muestra
  datos**: en empresas migradas desde el sistema anterior, el kardex migrado no
  actualizaba el stock cacheado del producto/bodega del que leen estas dos
  pestañas. Se corrigió para migraciones nuevas; las empresas ya migradas antes
  de la corrección necesitan el script de reparación
  `database/migrations/20260730_backfill_productos_bodegas_migracion.sql`.
- **El módulo tarda en abrir**: desde la versión 1.45 la página se muestra sin
  consultar el kardex; los selectores **Año**, **Origen** y **Usuario** de
  Movimientos se completan un instante después. Si esos tres selectores tardan
  en llenarse, falta ejecutar
  `database/20260916_reporte_inventarios_indices_ajuste.sql` en esa base: sin
  sus índices llenarlos recorre el kardex completo de la empresa.

## Personalizar las columnas de cada pestaña

Cada pestaña (**Existencias**, **Movimientos**, **Valorización**,
**Consignaciones** y **Auditoría**) tiene un botón **Personalizar** en el
encabezado de su tarjeta. Sirve para quitar las columnas que no se usan, por
separado en pantalla, en el Excel y en el PDF, y para elegir la orientación del
PDF. Lo puede usar cualquier usuario para sí mismo (**Solo para mí**); los
niveles 2 y 3 también pueden fijarlo para **Toda la empresa**, y lo que la
empresa ocultó ya no lo puede volver a mostrar un usuario. Detalle en
[Personalizar un reporte](../guias/personalizar-reportes.md).

- La ventana abre en la vista de lo que se está viendo en esa pestaña: cada
  **Detalle** de Existencias (En general, Por lotes, Por caducidad, Lote +
  caducidad, Lote + consignación) y cada **Agrupar por** (Por producto, Por
  categoría o bodega, etc.) se personaliza por separado. Dentro de la ventana
  se puede pasar a otra vista.
- Al guardar, si la pestaña ya tenía datos en pantalla se vuelven a pedir con
  las columnas nuevas.
- Sin personalizar, cada pestaña sale **exactamente igual** que antes.
- Algunas columnas solo existen en un medio, como hasta ahora: **Estado** del
  stock (Existencias · En general) solo va en el Excel y el PDF; **Mínimo**
  (Existencias agrupadas) y **Caducidad** (Movimientos · Detallado) solo en
  pantalla.
- En **Movimientos · Detallado**, la columna **Saldo** sigue desapareciendo sola
  cuando un filtro de Tipo, Origen, Usuario u Observaciones hace que el saldo
  corrido no sea el stock, aunque esté marcada.
- **Auditoría** no tiene Excel ni PDF: solo se eligen las columnas de pantalla.
  **Producto** y **Acción** (el botón Corregir) no se pueden ocultar.
- Las columnas **Producto** (o **Grupo** en los agrupados) y **Cliente** en
  Consignaciones no se pueden ocultar.
- Ocultar una columna en Existencias · En general no cambia el orden: si la
  tabla estaba ordenada por esa columna, sigue ordenada por ella.

## Historial de cambios

- **1.64** — Las pestañas tienen el mismo diseño que las de Tareas y Obligaciones.
- **1.63** — **Botón Personalizar en todas las pestañas**: Existencias, Movimientos, Valorización y Auditoría ahora tienen, como Consignaciones, el botón **Personalizar** en su tarjeta para elegir qué columnas salen en pantalla, Excel y PDF. Cada Detalle / Agrupar por se personaliza aparte; sin personalizar todo sale igual que antes. En **Consignaciones** se agregó el filtro **Saldo** (Todas / Con saldo / Sin saldo), que deja ver solo las consignaciones que aún tienen saldo en poder del cliente.
- **1.62** — **Detalle de cada movimiento**: en la pestaña **Movimientos**, al pulsar una fila se abre una ventana con cómo se registró esa entrada o salida (quién y cuándo, stock antes y después, costo, lote), el documento que la generó con sus líneas y su PDF, y los demás movimientos del mismo documento. En los movimientos de **compra, consignación, reingreso por facturación de consignación y factura de venta** se puede **corregir la cantidad y el costo** (también en otra unidad, p. ej. 6 cajas = 150 unidades); se ajusta el stock y, en la compra, lo enviado.
- **1.61** — **Seguimiento del stock negativo con el número y el PDF del documento**: el aviso y la nueva columna **Documento** muestran el número de la factura, nota de crédito, recibo, compra (serie del proveedor), consignación, facturación de consignación, retorno o cambio de producto, en lugar del id interno («ref.»), para poder buscarlo; el ícono rojo de la última columna, **PDF**, abre el documento (Imprimir / Descargar / Ver). Los movimientos sin serie (cargas, ajustes, transferencias…) siguen mostrando el id interno.
- **1.60** — **Seguimiento del stock negativo con el detalle completo**: la columna **Observaciones** (y cualquier otra con texto largo) ya no se corta con «…»; el texto se muestra entero en varias líneas.
- **1.59** — **Existencias carga mucho más rápido en empresas con muchas consignaciones**: el cálculo de la columna **Consignado** (lo que está en poder de los clientes) era la parte más lenta de las pestañas Existencias y Valorización, y también de sus Excel y PDF. Ahora se suma directamente por producto y bodega. Los desgloses **Por lotes**, **Por caducidad** y **Lote + caducidad** también tardan menos (en una empresa con más de 500.000 movimientos, alrededor de la mitad en los dos primeros y un tercio menos en el último). Las filas y las cantidades son exactamente las mismas.
- **1.58** — Los botones **Limpiar** y **Mostrar** pasan al pie de la tarjeta de filtros, a la derecha; arriba quedan solo los filtros.
- **1.57** — **Lote + caducidad ya no se queda cargando**: en empresas con muchos lotes y movimientos el desglose **Lote + caducidad** (y, en menor medida, **Por lotes** y **Por caducidad**) no terminaba de generar el reporte, tampoco su Excel ni su PDF. Ahora carga en segundos y muestra exactamente las mismas filas y cantidades. Las filas de un mismo lote y caducidad salen ordenadas por NUP (primero la fila sin NUP).
- **1.56** — **Los documentos nuevos usan la caducidad principal del lote**: al elegir un lote en una factura, consignación, transferencia, POS o encerado, la caducidad que se propone y se graba es la misma que muestra este reporte (la de la mayor cantidad entrada), en lugar de la fecha más tardía registrada en el lote.
- **1.55** — **Menos negativos falsos en Lote + caducidad**: las salidas con un NUP que nunca entró se descuentan del lote sin NUP, y cada lote se muestra con una sola caducidad (la de la mayor cantidad entrada), aunque se haya registrado con variantes. No modifica el kardex.
- **1.54** — **Selector Vencimiento en Existencias**: Caducados, Vencen en 30 días, Vencen en 90 días y Vigentes, contados a hoy o a la fecha de Saldo al.
- **1.53** — **Control del rango de fechas**: Hasta ya no puede ser anterior a Desde (periodo y caducidad, en todas las pestañas, en pantalla y en el servidor). Con el rango invertido, el resumen de cuadre de Movimientos anunciaba diferencias inexistentes.
- **1.52** — **Cancelar un reporte largo**: la barra de progreso de las cinco pestañas y el aviso «Generando Excel/PDF…» traen un botón **Cancelar** que detiene la consulta también en el servidor. **Filtro Marca en Consignaciones**: muestra solo las líneas de productos de esa marca (el listado, el detalle, el Excel y el PDF).
- **1.51** — **Encabezado en el Excel de Movimientos**: el Excel de Movimientos indica el periodo, la fecha de generación, Agrupar por, Correcciones y los filtros aplicados, sin repetir los que ya salen como columna (Bodega, Producto, Tipo, Origen, Lote, Observaciones…).
- **1.50** — **Encabezado del Excel sin repetir columnas**: los filtros cuyo dato ya sale como columna del Excel (Bodega, Categoría, Producto, Estado, Consignación, Lote, NUP, Caducidad) ya no se listan en el encabezado. Se mantiene el rango de Caducidad cuando se aplicó.
- **1.49** — **Excel de Existencias**: se retira la columna **Caducidad** del detalle *Por lotes* (agregada en la 1.48). El Excel lleva ahora un encabezado con **Saldo al** (fecha de corte o, sin ella, fecha y hora de la descarga), **Generado el** y todos los filtros aplicados con su valor.
- **1.48** — **Caducidad en el Excel de *Por lotes***: el Excel de Existencias con el detalle *Por lotes* incluye la columna **Caducidad** junto al Lote; si un lote tiene varias fechas de caducidad, salen todas separadas por coma. La pantalla y el PDF no cambian.
- **1.47** — **Consignaciones anuladas sin saldo**: una consignación Anulada ya no cuenta como mercadería en poder del cliente; su Saldo es 0 en la pestaña Consignaciones (listado, agrupados, detalle, PDF y Excel) y no suma en el **Consignado** de Existencias. Antes seguía mostrando el saldo completo aunque el stock ya había vuelto a la bodega.
- **1.46** — **Ordenar por Saldo**: el primer clic en una columna de cantidades (Saldo, Stock, Valor…) ordena de mayor a menor; antes empezaba por los saldos en 0.00 y la tabla parecía no ordenarse. Los encabezados ordenables usan el mismo diseño que Cuentas por Cobrar.
- **1.45** — **El módulo abre sin esperar al kardex**: al entrar ya no se consultan los movimientos para llenar los selectores Año, Origen y Usuario de Movimientos; se completan después de que la página se muestra. Año arranca en el año en curso y, si el último año con movimientos es otro, se cambia solo a ese.
- **1.44** — **PDF y Excel en el orden de pantalla**: al descargar, las filas salen ordenadas por la columna y el sentido elegidos en la tabla (y por el orden de *Detallado* en Existencias). El Excel del detalle de una consignación sigue el orden de esa ventana.
- **1.43** — **Ordenar por columna en todas las pestañas**: clic en el encabezado de Existencias (agrupado o desglosado), Movimientos, Valorización, Consignaciones, Auditoría y el detalle de una consignación ordena en pantalla; segundo clic invierte el orden.
- **1.42** — **Movimientos sin columna Saldo al filtrar por clase**: con un filtro de Tipo, Origen, Usuario u Observaciones el detalle (pantalla, PDF y Excel) ya no muestra la columna **Saldo**, que en ese caso era solo el acumulado de lo filtrado y se confundía con el stock. Reemplaza al aviso amarillo de la 1.33.
- **1.41** — **Consignaciones sin restricción de bodega**: la pestaña Consignaciones (listado, búsqueda por número, detalle, PDF y Excel) muestra las consignaciones de todas las bodegas de la empresa, aunque el usuario no tenga acceso a la bodega que la emitió, y su filtro **Bodega** lista todas las bodegas. Las demás pestañas siguen limitadas a las bodegas permitidas.
- **1.40** — **Existencias y Valorización**: si el kardex no tiene costo (producto sin movimientos o último costo 0), se usa el costo de la ficha del producto en vez de mostrar 0. Ver *De dónde sale el costo en Existencias y Valorización*.
- **1.39** — **Comprobar con Contabilidad** reconoce los ajustes de inventario que ahora generan asiento (*Ajuste de inventario*); el ajuste de la ventana de la pestaña **Existencias** también genera su asiento (ver el manual de Inventario).
- **1.38** — El reporte muestra solo documentos de **producción**, aunque la empresa esté configurada en pruebas (ver el artículo *Los reportes solo muestran documentos de producción*).
- **1.37** — **Pestañas por usuario**: qué pestañas ve cada usuario de nivel 1
  se configura ahora en *Permisos por módulo*, tarjeta **Pestañas que puede
  ver — Reporte de Inventarios** (sin configurar, ve las cinco). Se retiró la
  regla anterior que mostraba u ocultaba pestañas según el permiso de ver
  **Inventario** o **Consignaciones de Ventas**: el reporte ya no depende de
  otros módulos. Requiere `database/2026-10-06_usuarios_pestanas_ocultas.sql`.
- **1.36** — Pestaña Auditoría: el stock **real**, el botón **Corregir** y el
  recálculo de la ficha de producto usan ahora **el mismo criterio** que los
  movimientos al recalcular el stock guardado (solo el ambiente de la empresa,
  dos decimales). Antes la Auditoría y Corregir sumaban todo el kardex sin
  filtrar, con lo que una fila con movimientos de otro ambiente se marcaba,
  se "corregía" y volvía a aparecer con el siguiente movimiento. Nueva
  explicación *Con qué criterio se calcula el "real"* y respuesta a *¿Si
  corrijo ahora, vuelve a descuadrar?*.
- **1.35** — PDF **Estado de consignación** (detalle de una consignación con su
  saldo): la caja del encabezado con el número y el estado se ajusta ahora a su
  contenido. Antes dejaba casi un centímetro en blanco bajo *Estado: Emitida*.
- **1.34** — Pestaña Auditoría: nuevo botón **Comprobar con Contabilidad**, que
  compara el valor del inventario según el kardex con las cuentas de inventario,
  documento por documento.
- **1.33** — **Resumen de cuadre y correcciones en Movimientos**. Con un producto
  elegido, un resumen por bodega muestra saldo inicial + entradas − salidas ±
  correcciones = saldo final, y lo compara con Existencias (con la causa si no
  cuadra). Los reversos y reactivaciones por cambio de estado, las eliminaciones
  y las ediciones se marcan como **Corrección**, y el nuevo filtro
  **Correcciones** oculta por defecto las que se anulan entre sí. Con filtros de
  Tipo/Origen/Usuario/Observaciones se avisa que el Saldo no es el stock. En
  **Existencias**, filtrar por lote, NUP o caducidad en *En general* cambia el
  Detalle al desglose correspondiente, para que el Stock sea el del lote.

- **1.32** — **Saldo inicial en Movimientos**: con una fecha *Desde*, el
  Detallado (y su PDF/Excel) arranca con una fila *SALDO INICIAL* por producto
  y bodega, y el saldo corrido parte de ella en vez de cero.

- **1.31** — Los botones y enlaces de **PDF** de los documentos preguntan ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **1.30** — **Consignaciones en Excel**: el Excel del Detallado lleva los
  números de retornos y de facturas de cada línea y una fila de totales, y ya no
  la columna *Valor a costo* (tampoco en las vistas agrupadas). Nuevo botón **Excel** en el detalle de cada
  consignación.
- **1.29** — **PDF con muchos datos**: el PDF admite hasta 1.000 filas; si el
  reporte las supera aparece el mismo aviso que en el Excel, en lugar de una
  pestaña en blanco. El Excel y el PDF se descargan sin abrir otra pestaña.
- **1.28** — **Excel con muchos datos**: si el reporte supera el máximo de filas
  que se puede armar en Excel, ya no se abre una pestaña en blanco: aparece un
  aviso con el total y cómo acotarlo (por año en Movimientos y Consignaciones).
- **1.27** — **Existencias: filtros que no se aplicaban**. *Estado* no filtraba
  en los agrupados (Por Producto / Categoría / Bodega). *Consignado* no filtraba
  en *Por lotes*, *Por caducidad* ni *Lote + caducidad*, y *Estado* seguía
  activo en esos desgloses sin hacer nada; ahora queda desactivado. El producto
  escrito sin elegirlo de la lista se descartaba; ahora filtra por nombre o
  código, también en el PDF y el Excel. Al reescribir el producto ya no se
  queda puesto el elegido antes. *Saldo a fecha* dejaba fuera los movimientos
  del mismo día; ahora cuenta el día completo. Se añadió la sección *Qué
  filtros aplican en Existencias*.
- **1.26** — **Movimientos (Detallado)**: el listado, el PDF y el Excel se
  ordenan por **fecha del movimiento, del más antiguo al más reciente**. Antes
  se agrupaban por producto y bodega y solo dentro de cada uno iban por fecha.
- **1.25** — **Existencias**: el stock negativo de una fila ahora se puede
  pulsar y abre el **Seguimiento del stock negativo**: los movimientos de
  kardex que componen esa fila, en orden y con saldo corrido, con la fila donde
  el saldo cruzó a negativo resaltada, y los demás lotes del mismo producto y
  bodega debajo. Nombra solo las dos causas que no se ven en la tabla: que la
  clave no tenga ninguna entrada, y que haya movimientos de **otro ambiente**
  (que suman en Existencias pero no aparecen en la pestaña Movimientos).
  Disponible en *En general* y en los tres desgloses; respeta la fecha de corte
  con la que se generó la tabla.
- **1.24** — **Mientras carga**: el botón **Mostrar** de cada pestaña queda
  bloqueado —junto con su PDF, su Excel y el *Corregir todo* de Auditoría—
  mientras esa pestaña genera su reporte, así que ya no se pueden
  encadenar consultas pesadas a fuerza de clics. En la tabla aparece un mensaje
  *Generando el reporte…* con barra de avance y porcentaje: hasta el 80 % es una
  estimación por tiempo (con los segundos transcurridos al lado, que sí son
  exactos) y del 80 al 99 % es el avance real de la descarga de los datos.
- **1.23** — **Existencias**: los desgloses *Por lotes*, *Por caducidad* y
  *Lote + caducidad* ya no listan los lotes agotados. Solo salen las filas con
  **stock total distinto de cero** (bodega + consignado). El kardex guarda
  todos los lotes que alguna vez entraron, así que el listado venía cargado de
  filas en 0 que no aportaban nada. Aplica también al PDF y al Excel. *En
  general* no cambia: ahí las filas en cero (QUIEBRE) se siguen viendo, y un
  total negativo en el desglose también, por ser una inconsistencia.
- **1.22** — El **código del producto** pasa a ir pegado al nombre en las dos
  vistas donde estaban separados: en *Lote + consignación* queda justo antes de
  **Descripción** (pantalla, PDF y Excel), y en el **PDF/Excel de
  Consignaciones detallado**, justo antes de **Producto**. Así se leen de
  corrido "código — producto" en lugar de tener que cruzar la fila entera.
- **1.21** — Ninguna pestaña vuelve a consultar sola: elegir un producto o un
  cliente en el buscador, cambiar el selector *Detalle* o cambiar *Año* y *Mes*
  ya no lanza la búsqueda. La tabla se actualiza únicamente al pulsar
  **Mostrar**, así se pueden acomodar varios filtros seguidos sin disparar una
  consulta en cada cambio.
- **1.20** — Nueva opción **Lote + consignación** en el selector *Detalle* de
  Existencias: una fila por lote/NUP entregado, con fecha, secuencial, cliente,
  asesor, responsable de traslado, bodega y el desglose consignado / retornado
  / facturado / a cambio / saldo. Responde "con qué cliente y con qué documento
  salió este lote". Solo la ven los usuarios que además pueden ver
  Consignaciones de ventas.
- **1.19** — El **código del producto pasa a ser la primera columna** de todos
  los reportes del módulo: Existencias (detallado y los tres desgloses),
  Movimientos, Valorización, Consignaciones y Auditoría, y también en sus
  exportaciones a PDF y Excel. En los agrupados *Por Producto*, el código deja
  de ir pegado al nombre ("COD - Nombre") y ocupa su propia columna. En
  Auditoría deja de mostrarse en letra pequeña bajo el nombre. En Existencias
  detallado, la columna Código es ordenable.
- **1.18** — Pestaña **Consignaciones**: el detalle de una consignación muestra
  el **código del producto** como primera columna, y la ventana del detalle es
  más ancha para que la columna nueva quepa sin apretar el nombre del producto.
- **1.17** — El reporte respeta las **bodegas asignadas al usuario**. Antes el
  selector de bodega ya venía filtrado, pero los datos no: con el filtro en
  *Todas* —o escribiendo el número de la bodega en la dirección de una
  exportación— se veía el stock, el kardex y las consignaciones de bodegas sin
  acceso. Ahora la restricción se aplica a las cinco pestañas, a sus
  indicadores, a su PDF y Excel, al detalle de una consignación y a las acciones
  que escriben (ajuste, mínimo/máximo y corrección de auditoría).
- **1.16** — Lo que un cambio de productos entrega desde una consignación ahora
  se registra en Facturación de consignaciones y se ve en **Facturado** (con la
  factura de venta de lo devuelto), no en *A cambio*. El saldo no cambia.
- **1.15** — **El reporte abre y busca mucho más rápido.** Medido sobre 1,8
  millones de movimientos de kardex (una empresa con 300.000, entre otras 100
  empresas) y 20.000 líneas de consignación, con resultados idénticos a la
  versión anterior: Movimientos del año en curso de 5,1 s a 0,8 s (*Por mes*, de
  4,7 s a 0,4 s); Existencias de 2,0 s a 1,3 s, y filtrando **dejan de recalcular
  la empresa entera** (1 categoría: de 2,6 s a 0,06 s; 1 producto: de 1,1 s a
  0,01 s); Valorización y el valor de inventario de *Índices financieros*, de 1,3 s
  a 1,0 s; Consignaciones, de 1,1 s a 0,5 s. Otros cambios que se notan: ordenar
  una columna de Existencias ya no recarga la página ni borra el resultado;
  mientras un reporte o una exportación se genera, el usuario puede seguir
  usando el sistema en otra pestaña (antes todo quedaba esperando a que
  terminara); si se pulsa Mostrar varias veces, gana siempre la última búsqueda;
  y la respuesta de cada búsqueda viaja comprimida y sin una copia de los datos
  que la pantalla no usaba (5.000 filas: de 7 MB a unos cientos de KB).
  **Requiere ejecutar** `database/20260916_reporte_inventarios_indices_ajuste.sql`,
  que **reemplaza** al SQL de las versiones 1.7 y 1.9: crea los índices de los
  selectores Usuario y Año y **quita** `idx_kardex_stock_por_bodega`, que con el
  código anterior dejaba la pestaña Consignaciones en ~45 s. Sin ese SQL el
  reporte funciona igual, solo que tarda más en abrir.
- **1.14** — PDF del estado de la consignación: sin la columna *Cambio*;
  *Retorno* y *Facturados* se abrevian a **Ret** y **Fact** y la Descripción
  toma el ancho sobrante. Lo entregado a cambio se sigue viendo en el resumen
  final y sigue descontado del saldo.
- **1.13** — Pestaña **Consignaciones**: el detalle de una consignación trae un
  botón **PDF** que descarga el estado completo del documento (mismo diseño del
  comprobante de Consignaciones de Ventas) con lo retornado, lo facturado, lo
  entregado a cambio y el saldo por línea, y el resumen del saldo en poder del
  cliente.
- **1.12** — Pestaña **Consignaciones**: el saldo descuenta también lo entregado
  **a cambio** (Cambios de productos); nueva columna *A cambio* en el detalle,
  los totales y el Excel. El consignado que resta la pestaña Existencias aplica
  el mismo descuento.
- **1.11** — Las pestañas se muestran según el acceso del usuario a otros módulos: **Existencias, Movimientos, Valorización y Auditoría** solo si puede ver **Inventario**, y **Consignaciones** solo si puede ver **Consignaciones de Ventas**. El reporte abre en la primera pestaña permitida y, sin ninguna, muestra un aviso. Nueva sección *Permisos*.
- **1.10** — Pestaña **Consignaciones**: al buscar ya se ve en pantalla lo que se
  buscó. El listado agrega las columnas **Lote** y **NUP**, "Productos" pasa a
  mostrar la **suma de las cantidades entregadas** (con el desglose
  consignado/retornado/facturado al pasar el mouse y, debajo, el número de líneas
  del documento) y "Vendedor" se llama **Asesor**, como en el resto del sistema.
  El detalle de una consignación ahora respeta los filtros de línea (antes la
  fila sumaba solo el lote buscado y el detalle mostraba el documento entero, con
  otro total) y cierra con una fila de totales; un enlace permite ver igualmente
  todas las líneas. En Retornado/Facturado, cada documento relacionado trae un
  botón para imprimir su PDF —visible solo para quien tenga permiso de ver el
  módulo dueño del documento—, y en Facturado se muestra el número de la
  **factura de venta** en lugar del documento interno de facturación de
  consignación. El Excel y el PDF del reporte incluyen ahora Asesor, Lote, NUP,
  Retornado y Facturado.
- **1.9** — **El reporte tarda mucho menos en mostrar los datos.** Medido sobre
  una carga de prueba de 2.000 productos × 5 bodegas y 300.000 movimientos:
  Existencias pasó de 27 s a 1,6 s, Valorización de 30 s a 1,2 s y Auditoría
  de 4,9 s a 0,4 s. Tres motivos: (1) cada *Mostrar* calculaba además unos
  indicadores que la pantalla no enseña, repitiendo entera la consulta que
  acababa de hacer — ya no se calculan; (2) el stock, el costo y lo consignado
  se consultaban de nuevo para cada línea del listado, y ahora se calculan una
  sola vez para toda la empresa; (3) hay un tope de filas en pantalla, porque
  el desglose por lote podía generar cientos de miles de filas y dejar el
  navegador colgado (ver *Cuántas filas se muestran*). Además, **Movimientos**
  arranca con un año seleccionado en vez de *Todos*. **Requiere ejecutar**
  `database/20260914_indices_reporte_inventarios_arranque.sql`, que ahora trae
  un tercer índice (el del stock por producto y bodega); sin él el reporte da
  los mismos números, pero más despacio. *(Ese SQL quedó reemplazado en la
  versión 1.15: su tercer índice resultó dañino.)*
- **1.8** — **Existencias**: nuevo selector **Detalle** (En general / Por
  lotes / Por caducidad / Lote + caducidad) como primer filtro. Antes, las
  opciones *Por Lote*, *Por NUP* y *Por Caducidad* de **Agrupar por** hacían
  las tres exactamente lo mismo (una fila por cada combinación de lote, NUP y
  caducidad; solo cambiaba el orden), así que no había forma de ver el stock
  de un lote completo ni de saber qué se vence un día concreto. Esas tres
  opciones salen de *Agrupar por*, que se queda con las consolidaciones
  (Producto, Categoría, Bodega). **Consignaciones**: la columna *Productos*
  contaba productos distintos, así que una consignación con el mismo producto
  en varias líneas (una por lote) anunciaba menos líneas de las que luego
  aparecían al abrirla; ahora cuenta las líneas del documento. Además el
  **N° de consignación** pasa a ser el primer filtro, en **Movimientos** el
  **Tipo de movimiento** pasa a ser el primero, y las cinco pestañas tienen un
  botón para **limpiar todos los filtros** junto a *Mostrar*.
- **1.7** — El módulo **abre mucho más rápido**. Al entrar, la pantalla
  llenaba los selectores "Origen", "Usuario" y "Año" recorriendo TODOS los
  movimientos de kardex de la empresa (tres veces), y la lista de categorías
  contaba además cuántos productos tiene cada una, dato que ningún selector
  muestra. Medido sobre 600.000 movimientos: entre 0,7 y 1,3 segundos de
  espera antes de ver nada, creciendo cada mes. Ahora esos selectores se
  resuelven por índice (1,3 ms en la misma prueba) y la página ya no descarga
  una librería de gráficos externa que no usaba. **Requiere ejecutar**
  `database/20260914_indices_reporte_inventarios_arranque.sql` *(reemplazado en
  la versión 1.15)*; sin él el reporte funciona igual, solo que sin la mejora de
  velocidad. La misma
  corrección acelera la apertura del módulo **Inventario**, que llenaba dos
  de esos selectores de la misma forma.
- **1.6** — Pestaña **Consignaciones** mucho más rápida. El cálculo del saldo
  vigente repetía por cada línea la búsqueda del costo en el kardex sin ningún
  índice que la sostuviera, y además ejecutaba dos veces la consulta completa
  en cada "Mostrar" (una para la tabla y otra para unos indicadores que la
  pantalla no muestra). Se notaba sobre todo al filtrar por **Responsable
  traslado**. Requiere ejecutar `database/indices_reporte_consignaciones.sql`.
  Corrección relacionada: una consignación cuyo producto o cliente ya no
  existiera en su tabla desaparecía del listado sin aviso y su saldo no sumaba
  en los totales; ahora se muestra igual, con el nombre en blanco.
- **1.5** — Quitado el check **Todas las empresas** de Auditoría (era solo
  para Nivel 3): cada empresa audita y corrige únicamente su propio
  inventario, sin excepción de nivel.
- **1.4** — Botón **Corregir todo** en Auditoría (corrige de una vez todas las
  discrepancias filtradas) y check **Todas las empresas** para Nivel 3 (audita
  y corrige el sistema completo, no solo la empresa activa).
- **1.3** — Corregida la causa raíz más frecuente de las discrepancias que
  detecta Auditoría: una condición de carrera al escribir el stock guardado
  cuando dos movimientos del mismo producto/bodega se procesaban casi al
  mismo tiempo. Ver "Por qué aparecen discrepancias" arriba.
- **1.2** — Nueva pestaña **Auditoría** para revisar y corregir diferencias
  entre el stock cacheado y el kardex. El saldo de Movimientos y el stock de
  Existencias ahora se calculan siempre en vivo desde el kardex, en lugar de
  confiar en campos de saldo guardados. Nueva pestaña **Consignaciones** a
  nivel de cabecera con detalle por línea.
- **1.1** — Corrección: el kardex migrado desde el sistema anterior no
  sincronizaba el stock cacheado, dejando vacías Existencias y Valorización
  para empresas migradas.
- **1.0** — Versión inicial.
