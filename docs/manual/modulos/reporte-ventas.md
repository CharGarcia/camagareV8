---
titulo: Reporte de ventas
resumen: Ventas del periodo con filtros por cliente, vendedor, cajero, producto, borradores y anuladas, agrupables, ordenables y exportables.
categoria: Reportes
ruta_modulo: modulos/reporte_ventas
tipo: modulo
visibilidad: todos
etiquetas: precio promedio, precio promedio por unidad, valor promedio, promedio por mes, promedio por año, ventas por año, comparar años, tipo de documento, columna tipo, factura o nota de credito, personalizar, personalizar columnas, ocultar columnas, columnas del pdf, columnas del excel, pdf horizontal, pdf vertical, orientacion del pdf, reporte de ventas, ventas, cuanto vendi, por cliente, por vendedor, por producto, estadisticas, exportar, pdf, excel, establecimientos, sucursales, matriz, mismo ruc, consolidado por ruc, borradores, borrador, facturas en borrador, incluir borradores, documentos sin autorizar, pendientes de enviar al sri, ordenar, ordenamiento, ordenar por columna, de mayor a menor, quien compro mas, saldo por cobrar, saldo x cobrar, cuanto me debe el cliente, nro facturas, numero de documentos, cartera en el reporte de ventas, acceso total, permiso de ver todos, registros propios, solo mis ventas, no veo las ventas de otro, cada usuario ve lo suyo, documentos migrados no aparecen, cartera del vendedor, mis clientes, clientes asignados, vendedor vinculado, usuario del sistema, el vendedor no ve nada, asesor solo ve sus clientes, nivel de usuario, administrador ve todo, el asesor ve las ventas de todos, imprimir el reporte, logo en el pdf, el pdf sale angosto, el pdf no ocupa la hoja, nombre del producto cortado, filtros aplicados en el pdf, encabezado del pdf, totales repetidos en el pdf, pdf horizontal, numero de pagina, boton buscar, boton mostrar, no se actualiza, no cambia al elegir, hay que pulsar buscar, hay que pulsar mostrar, donde esta el boton mostrar, boton amarillo, filtros sin aplicar, unidades vendidas, unidades por mes, cantidades por mes, cuantas unidades vendi, ventas por producto y mes, producto por mes, rotacion mensual, tabla por meses, una columna por mes, marca, categoria, filtrar por marca, filtrar por categoria, total de una categoria, solo lo de la categoria, la factura completa, el total no cuadra con el filtro, filtrar por producto, filtrar por variante, fila de totales, total al final de la tabla, no sale el total en pantalla, suma de la tabla, ventas de una marca, ventas de una categoria, linea de productos, participacion por producto, porcentaje de ventas, porcentaje de unidades, % venta, % unidades, unidad de medida, total venta sin iva, producto mas vendido, cajero, por cajero, por usuario, ventas por usuario, ventas de un cajero, quien facturo, recibos de venta, recibos no aparecen, no salen los recibos, recibos en borrador, todos los documentos, facturas y recibos juntos, facturas recibos y notas de credito, ventas totales, grafico, ocultar grafico, acordeon, vendedores que puede ver, solo algunos vendedores, ocultar vendedores, coordinador de zona, ver las ventas de ciertos vendedores, donde esta el resumen diario, cliente por categoria, categorias por cliente, que compro cada cliente, cuanto compro cada cliente de cada categoria, productos por cliente, unidades por cliente, una columna por categoria, total general por cliente, motivo de la nota de credito, columna motivo, por que se hizo la nota de credito, razon de la devolucion, rentabilidad, utilidad, utilidad por producto, utilidad bruta, ganancia, cuanto gane, margen, margen de ganancia, markup, costo de ventas, costo de lo vendido, rentabilidad por categoria, rentabilidad por marca, rentabilidad por mes, producto mas rentable, productos que dejan perdida, vendido bajo el costo, ocultar costos al vendedor, rentabilidad por cliente, rentabilidad por vendedor, cliente mas rentable, utilidad por vendedor, cuanto deja cada cliente, solo servicios, solo productos, bienes y servicios, tipo de produccion, separar productos de servicios, utilidad negativa, perdida, por que sale negativo, donde se perdio, detalle de la rentabilidad, documentos de la fila, precio bajo el costo, descuento alto, costo fuera de lo normal, costo equivocado, nc sin reingreso, anuladas, facturas anuladas, documentos anulados, anuladas por cliente, facturas anuladas de un cliente, ver anuladas, solo anuladas, incluir anuladas, que facturas se anularon, notas de credito anuladas, recibos anulados
version: 1.34
orden: 10
estado: activo
---

El **reporte de ventas** responde a la pregunta de cuánto se vendió, a quién y de
qué, en el periodo que se indique.

## Filtros

| Filtro | Para qué |
|--------|----------|
| Tipo de documento | *Facturas*, *Recibos*, *Notas de crédito*, *Facturas − NC* o **Todos (Facturas + Recibos − NC)**: facturas y recibos suman y las notas de crédito restan. Un recibo ya facturado no se cuenta (su venta está en la factura) |
| Fecha desde / hasta | El periodo a consultar |
| Cliente | Ventas de un cliente concreto |
| Vendedor | Ventas de un vendedor concreto. Las notas de crédito entran por **su propio vendedor** (el campo *Vendedor* de la nota), también en *Facturas − NC* |
| Cajero | Documentos de un usuario concreto: el **responsable** del documento (casi siempre el mismo que la columna *Usuario* del detallado, que muestra quién lo registró). Lista los usuarios asignados a la empresa. A un usuario que solo ve sus propios documentos (o los de su vendedor) no se le muestra: su alcance ya lo limita |
| Producto / Variante | Solo lo vendido de los productos cuya descripción o código (o variante) contiene el texto. Ver la sección *Filtrar por producto, variante, marca o categoría* |
| Marca / Categoría | Solo los productos de esa marca o categoría (las de la ficha del producto). Están en la primera fila, a continuación de *Agrupar por*. Ver la sección *Filtrar por producto, variante, marca o categoría* |
| Tipo | *Todos*, **Solo productos** o **Solo servicios**, según el *Tipo de producción* de la ficha del producto (bien o servicio). Como Marca y Categoría, cuenta solo esas líneas, en todas las vistas y en las tarjetas de totales. Las líneas sin producto del catálogo (concepto libre) no entran cuando se elige un tipo |
| Borradores | *Sin borradores* (por defecto), *Con borradores* o *Solo borradores*. Ver la sección *Documentos en borrador* |
| Anuladas | *Sin anuladas* (por defecto), *Con anuladas* o *Solo anuladas*. Ver la sección *Documentos anulados* |

Los filtros se combinan: *las ventas del producto X al cliente Y en marzo*.

**El reporte solo se consulta al pulsar Mostrar** (abajo a la derecha de la tarjeta de filtros, o Enter en el formulario).
Cambiar un filtro —tipo de documento, agrupación, marca, categoría, año, mes,
fechas, establecimientos, cliente, borradores, anuladas, vendedor, producto, variante,
info adicional o los botones de limpiar— no actualiza la tabla: el botón
**Mostrar se pone en ámbar** para avisar que hay filtros sin aplicar. Así se
pueden ajustar varios filtros seguidos y lanzar una sola consulta. Ordenar por
una columna sí regenera la tabla, siempre que no haya filtros pendientes; si
los hay, el orden queda guardado y se aplica al pulsar Mostrar.

## Filtrar por producto, variante, marca o categoría

Los selectores **Marca** y **Categoría** (primera fila, después de *Agrupar por*)
acotan el reporte a los productos que tienen esa marca o esa categoría en su
ficha (módulo *Productos*). Solo listan las marcas y categorías de la empresa
activa, y se pueden combinar entre sí y con el resto de filtros. La estrella
junto a cada uno lo guarda como favorito.

Qué cambia según la vista:

La misma regla vale para los buscadores **Producto** y **Variante**: los cuatro
filtros miran las **líneas** de cada documento y **solo cuenta lo vendido de lo
filtrado**, en todas las vistas:

- En **Por producto**, **Por variante**, **Unidades por producto / mes** y
  **Unidades por cliente / categoría** solo aparecen los productos que cumplen el
  filtro, con sus cantidades e importes. Buscar *aceite* en *Por producto* muestra
  solo los aceites, no el resto de productos de esas facturas.
- En el **Detallado**, **Por cliente**, **Por fecha**, **Por mes** y **Por cajero**
  aparecen los documentos con al menos una línea que cumple, pero sus **bases, IVA
  y total son solo los de esas líneas**: una factura de $100 con $10 de la
  categoría *Lácteos* sale con $10 al filtrar por *Lácteos*.
- Las **tarjetas de arriba** (documentos y totales) siguen la misma regla, así que
  coinciden con la suma de la tabla en cualquier vista.
- Lo que es del documento entero no se reparte por líneas: la columna
  **Retenciones** del detallado y el **Saldo x Cobrar** de *Por cliente* siguen
  siendo los del documento completo.
- La marca y la categoría son las que el producto tiene **hoy** en su ficha: si un
  producto cambió de categoría, sus ventas anteriores cuentan en la nueva.
- Las **notas de crédito** no registran variante: con el buscador *Variante* no
  entra ninguna (en *Facturas − NC* no se resta nada).
- En **consolidado por RUC**, la marca o categoría elegida se cruza **por
  nombre** con las de los demás establecimientos (cada uno tiene su propia
  lista); si en una sucursal la marca se llama distinto, sus ventas no entran.
- Un producto **sin marca** (o sin categoría) en su ficha nunca sale al filtrar
  por marca (o categoría).
- El PDF indica la marca y la categoría usadas en la caja *Filtros aplicados*.

## El estado importa

Es lo que más cambia las cifras:

- **Autorizada**: la venta real, aprobada por el SRI. Es lo que hay que mirar
  para saber cuánto se vendió.
- **Borrador**: factura o nota de crédito guardada pero aún no enviada al SRI.
  Todavía puede cambiar.
- **Recibos de venta**: no pasan por el SRI: el
  recibo se guarda como *borrador* y solo pasa a *emitido* cuando queda pagado por
  completo (un recibo a crédito sigue en borrador). Por eso **todo recibo cuenta como
  venta salvo que esté anulado o facturado**, igual que en Cuentas por Cobrar y
  en la Caja POS. El selector *Borradores* no les aplica (con *Solo borradores*
  no sale ningún recibo).
- **Anulada**: dejada sin efecto. No es venta y por defecto no entra en el
  reporte; la tarjeta de documentos solo muestra cuántas hay (*Anul.*). Para
  verlas, use el selector **Anuladas** (sección *Documentos anulados*).

Por defecto el reporte suma únicamente lo que es venta: facturas y notas de
crédito autorizadas, y recibos no anulados. Un recibo que ya se facturó no se cuenta
dos veces: aparece como la factura.

Si el reporte no coincide con lo esperado, revise primero los selectores
**Borradores** y **Anuladas**.

## Documentos en borrador

El selector **Borradores** (segunda fila de filtros, bajo *Tipo de documento*)
decide si los documentos en borrador entran al reporte:

- **Sin borradores** (por defecto): solo los documentos válidos, como siempre.
- **Con borradores**: agrega los borradores a la tabla, las tarjetas, el gráfico,
  el PDF y el Excel. Sirve para ver cuánto se vendería si se emiten los
  pendientes.
- **Solo borradores**: lista únicamente los borradores, para revisar qué falta
  enviar al SRI.

Cuando se incluyen borradores:

- En el detallado cada documento muestra su estado (*BORRADOR* en gris).
- La tarjeta de documentos cambia a *Doc. Aut. + Borr.* o *Doc. Borradores*, y
  el **Total** indica *(con borradores)* o *(solo borradores)*.
- El PDF y el Excel llevan en el encabezado la línea *Estados*, y el Excel del
  detallado agrega la columna **Estado**.
- Con *Facturas − NC* la opción se aplica a ambos documentos: también se restan
  las notas de crédito en borrador.

La estrella junto al selector lo guarda como favorito, para que el reporte abra
siempre con esa opción. Solo aparecen los borradores del ambiente actual de la
empresa (producción o pruebas), igual que en el listado de Facturas de Venta.

## Documentos anulados

El selector **Anuladas** (junto a *Borradores*) decide si los documentos
anulados entran al reporte:

- **Sin anuladas** (por defecto): no aparecen, como siempre.
- **Con anuladas**: se agregan a la tabla, las tarjetas, el gráfico, el PDF y el
  Excel, junto a los documentos válidos.
- **Solo anuladas**: lista únicamente los documentos anulados.

**Ver las facturas anuladas de un cliente**: elija el cliente en el filtro
*Cliente*, el período en las fechas, *Solo anuladas* en el selector y pulse
**Mostrar**. Con *Tipo de documento* puede ver también notas de crédito o recibos
anulados.

Cuando se incluyen anuladas:

- En el detallado cada documento muestra su estado (*ANULADO* en rojo) y la fila
  sale tachada.
- La tarjeta de documentos cambia a *Doc. Aut. + Anul.* o *Doc. Anulados*, y el
  **Total** indica *(con anuladas)* o *(solo anuladas)*. Ojo: con *Con
  anuladas* el total suma documentos que ya no son venta.
- El PDF lleva en el encabezado la línea *Anuladas* y el Excel la línea
  *Estados*; el Excel del detallado agrega la columna **Estado**.
- Se combina con *Borradores*: *Solo borradores* + *Solo anuladas* lista ambos.

Como el resto del reporte, solo muestra documentos de **producción**. La
estrella junto al selector lo guarda como favorito.

## Consolidar varios establecimientos (solo desde la matriz)

Cuando un mismo RUC tiene varios establecimientos registrados como empresas
distintas (matriz y sucursales), el reporte muestra por defecto solo las ventas
de la empresa activa. Desde la **matriz** aparece el filtro **Establecimientos**,
el mismo que tienen Cuentas por Cobrar, Cuentas por Pagar y el Reporte
Consolidado:

- **Solo este (matriz)**: comportamiento normal.
- **Consolidado (N establec.)**: junta las ventas de todos los establecimientos
  del mismo RUC a los que el usuario tiene acceso. Tarjetas, tabla, gráfico, PDF
  y Excel consolidan de la misma forma; las agrupaciones (por cliente, producto,
  fecha o mes) suman los establecimientos en una sola fila.

Reglas:

- El filtro **solo aparece en la matriz** del grupo (la empresa marcada como
  matriz en *Empresas*) y solo si existe al menos otro establecimiento accesible.
- En el **detallado**, cada factura lleva un **badge con el código del
  establecimiento** (001, 002, …) delante del número. En el PDF y el Excel del
  detallado se agrega la columna **Estab.** y el encabezado indica *Alcance:
  Consolidado por RUC*.
- Los filtros **Cliente** y **Producto** se cruzan entre establecimientos por
  identificación y por código de producto (cada establecimiento tiene su propia
  lista). El filtro **Vendedor** es por establecimiento: en consolidado solo
  acota las ventas del establecimiento donde existe ese vendedor.
- En la agrupación **por producto**, un mismo producto puede aparecer una vez
  por establecimiento si su código no coincide entre ellos.
- Cada establecimiento se filtra por **su propio ambiente** (producción o
  pruebas), no por el de la matriz.

## Tarjetas de totales: Subtotal, IVA y Total

En el pie de la tarjeta de filtros, junto al número de documentos, el reporte
muestra tres totales:

| Tarjeta | Qué suma |
|---------|----------|
| **Subtotal** | El subtotal general sin impuestos, ya con descuentos, de todas las tarifas juntas (0 %, exento y con IVA). |
| **IVA** | El IVA de los documentos. |
| **Total** | El valor total de los documentos, con impuestos. |

- Con **Facturas − NC** o **Todos**, las notas de crédito restan en las tres.
- El **Subtotal** es el mismo valor que la venta del período en el Estado de
  Resultados (Estados Financieros), que también se registra sin IVA.
- Con filtros por producto, variante, marca o categoría, las tres tarjetas suman
  solo las líneas que cumplen.
- El desglose por tarifa (base 0 % / exento y base con IVA) sigue en las columnas
  de la tabla, en el Excel y en el PDF. La banda de indicadores del PDF muestra
  los mismos Subtotal, IVA y Total que la pantalla.

## Columna Tipo del detallado

En la vista **Detallado**, la columna **Tipo**, justo después de **Nro Documento**,
dice qué es cada fila: **Factura**, **Recibo** o **Nota de crédito**. Sirve sobre todo
con **Facturas − NC** y **Todos**, donde se mezclan documentos de distinto tipo.

- Sale en la pantalla, el Excel y el PDF.
- Se puede ordenar por ella (clic en el título) y ocultar con **Personalizar**.

## Agrupación

Los resultados se pueden agrupar (por cliente, por producto, por cajero, por
periodo) para pasar del detalle al resumen sin cambiar de pantalla. Es lo que
permite ver de un vistazo qué cliente compra más, qué producto rota mejor o
cuánto vendió cada usuario.

**Fila de totales en pantalla**: todas las vistas terminan con una fila **TOTAL**
(en gris, al pie de la tabla) que suma las filas mostradas: bases, IVA, gran total
y, según la vista, el número de documentos, el saldo por cobrar, las unidades o
las retenciones. Coincide con las tarjetas de arriba y con la fila *TOTALES
GENERALES* del PDF, y respeta todos los filtros (en *Facturas − NC* las notas de
crédito restan).

### Detallado de notas de crédito: la columna Motivo

Al elegir **Tipo de documento = Notas de Crédito en Ventas** con la vista
**Detallado**, la tabla agrega la columna **Motivo**, justo después del cliente,
con el motivo que se escribió al emitir cada nota de crédito. Si el texto es
largo se corta con puntos suspensivos; al pasar el mouse se lee completo. La
columna se puede ordenar con un clic y sale también en el **Excel** y en el
**PDF** (en el PDF el texto baja a varias líneas, no se corta). No aparece en
los demás tipos de documento ni en las vistas agrupadas.

### Por cajero

Una fila por usuario responsable de los documentos, con el número de documentos, bases, IVA y total; con gráfico, PDF y
Excel. Los documentos sin usuario (por ejemplo, algunos migrados) se juntan en
*Sin cajero*. Combinada con el filtro **Cajero** muestra solo ese usuario.

### Por cliente: la columna Saldo x Cobrar

En la agrupación **Por cliente**, junto al nombre va el **Saldo x Cobrar**: lo
que queda pendiente de los documentos incluidos en el reporte. Así, en la misma
fila, se ve cuánto compró el cliente y cuánto de eso sigue sin cobrarse.

- Es el saldo de **los documentos del reporte**, con los filtros aplicados (mes,
  vendedor, establecimiento…), no la cartera histórica del cliente: por eso
  cuadra con el *Gran Total* de su propia fila.
- Se calcula igual que en **Cuentas por Cobrar** —total + notas de débito −
  cobros − retenciones − notas de crédito—, así que el mismo cliente muestra el
  mismo saldo en los dos módulos. Si tuvo notas de débito, el saldo puede quedar
  algo por encima del total facturado: esa es la razón.
- Con el tipo de documento **Notas de crédito** la columna sale en cero (una nota
  de crédito no genera saldo por cobrar), y en **Recibos de venta** es el total
  del recibo menos lo cobrado.
- El **número de documentos** de cada cliente, que antes ocupaba esta columna,
  sigue disponible: aparece al pasar el mouse por el nombre del cliente y, en el
  **PDF** y el **Excel**, como la columna **Documentos** / **Nro Documentos**,
  justo después del cliente (en el PDF con su total al pie).
- La columna ordena el reporte como cualquier otra, y sale igual en el PDF y en
  el Excel (con su total al pie, en el PDF).

### Por producto: participación en ventas y en unidades

La agrupación **Por producto** muestra **una fila por producto** con estas
columnas:

| Columna | Qué muestra |
|---|---|
| Código | Código del producto (en una línea sin producto del catálogo, el código escrito en el documento) |
| Producto | Nombre del producto |
| Unidad de Medida | La unidad de la ficha del producto (UNIDAD, KILO, CAJA…) |
| Total Venta | Lo vendido del producto **sin impuestos** (subtotal de las líneas, sin IVA ni ICE) |
| Cantidad | Unidades vendidas |
| % Venta | Qué parte del *Total Venta* de todo el reporte corresponde a ese producto |
| % Unidades | Qué parte de las unidades vendidas de todo el reporte corresponde a ese producto |

- Los porcentajes se calculan sobre **los productos del reporte**, con los
  filtros aplicados (período, cliente, vendedor, marca…): la suma de cada
  columna de porcentaje da 100 %.
- El producto ya **no se divide por tarifa de IVA**: si se vendió con IVA y sin
  IVA, sale en una sola fila. Las columnas de base 0 %, base IVA e IVA ya no se
  muestran en esta vista; siguen en las tarjetas de arriba y en las demás
  agrupaciones.
- Como el *Total Venta* es sin impuestos, **no coincide con el Gran Total** de
  las tarjetas, que sí incluye el IVA.
- La **cantidad se suma tal como está en cada línea**: si un producto se vendió
  unas veces por unidad y otras por ciento, las cantidades se suman sin
  convertir, y la unidad que se muestra es la de la ficha del producto.
- Con **Facturas − NC**, a cada producto se le resta lo devuelto en notas de
  crédito, tanto en dinero como en unidades.
- Al pie va la fila **TOTAL** con el total vendido, las unidades y el número de
  productos. El gráfico muestra el *Total Venta* sin IVA de cada producto.
- Ordena por cualquiera de las columnas. El PDF y el Excel salen con las mismas
  columnas, la misma fila TOTAL y el mismo orden.

### Unidades por producto / mes

La agrupación **Unidades por Producto / Mes** responde a *cuántas unidades de
cada producto se vendieron cada mes*. Es una tabla de cantidades, no de dinero:

- Una **fila por producto** con su **código**, su **descripción**, **una columna
  por cada mes** del período elegido y, al final, la columna **Total** con las
  unidades del producto en todo el período.
- Los meses son los que abarcan las fechas *Desde* y *Hasta* del filtro,
  **tengan o no ventas** (un mes sin ventas sale en cero, en gris). Con el año
  completo salen doce columnas; con un solo mes, una. Al elegir esta agrupación,
  el selector *Mes* pasa a *Todos* para abrir el año entero, pero se puede volver
  a acotar. Si se deja alguna fecha vacía, ese extremo se toma del primer o
  último mes con ventas.
- **Solo aparecen los productos que vendieron algo** en el período (total mayor
  que cero). Los que no se movieron no ocupan fila.
- La última fila, **TOTAL**, suma cada mes y el total de todos los productos
  listados, y el título indica cuántos productos son.
- Las cantidades se muestran sin decimales cuando son enteras y con dos cuando
  no (p. ej. 2.50 kg).
- El producto se identifica por su **código**: en consolidado por RUC, el mismo
  código de distintos establecimientos se suma en una sola fila. Una línea sin
  producto del catálogo (concepto libre) muestra el código y la descripción que
  se escribieron en la factura.
- Con **Facturas − NC**, a cada mes se le restan las unidades devueltas en notas
  de crédito de ese mes; un producto que quede en cero o en negativo no aparece.
- Con **Recibos de venta** o **Notas de crédito** se cuentan las unidades de
  esos documentos.
- El gráfico muestra la **curva de unidades vendidas por mes** (la suma de todos
  los productos de la tabla), sin signo de dólar.
- Se combina con todos los filtros, en especial **Marca** y **Categoría** (ver
  *Filtrar por producto, variante, marca o categoría*): *cuántas unidades de la marca X vendí cada
  mes de este año*.
- Ordena por código, descripción, total o **por cualquier mes** (clic en la
  cabecera del mes). El PDF y el Excel salen con las mismas columnas, la misma
  fila TOTAL y el mismo orden; con más de seis meses el PDF sale en hoja
  horizontal.

### Unidades y precio promedio por producto (por mes o por año)

La agrupación **Unidades y Precio Prom. por Producto** responde a *cuánto vendí de
cada producto y a qué precio promedio*, mes a mes o año a año. Cada celda muestra
las **unidades** y, debajo, el **precio promedio por unidad**.

**Las fechas deciden las columnas**; no hay otro selector:

| Fechas elegidas | Columnas |
|---|---|
| Año 2026, Mes *Todos* | Enero a diciembre y Total |
| Año 2026, Mes *Marzo* | Marzo y Total |
| Del 01-10-2025 al 31-03-2026 | Los seis meses y Total |
| Año *Todos* | Una columna por año y Total |
| Del 01-01-2025 al 31-12-2026 | 2025, 2026 y Total |

- **Hasta 12 meses** sale una columna por mes; **más de 12**, una por año. Cuentan
  los meses del calendario que toca el rango: del 15-10-2025 al 14-10-2026 son 13,
  así que sale por año. Sobre la tabla se lee *Por mes* o *Por año*.
- Si alguna fecha está vacía, ese extremo es el primer o el último mes con ventas.
- Por año, cada columna cuenta **solo lo que cae dentro de las fechas**, y van del
  primer al último año con ventas.
- **Precio promedio** = venta sin IVA, con los descuentos ya restados, dividida para
  las unidades. El de la columna **Total** es el de todo el período (venta total
  entre unidades totales), no el promedio de los meses. Se muestra con dos
  decimales, o con cuatro si vale menos de 1.
- Las cantidades se suman tal como están en cada línea: si un producto se vende a
  veces por unidad y otras por caja, el promedio sale mezclado.
- La fila **TOTAL** suma las unidades y calcula el promedio de todos los productos
  listados; sirve sobre todo al filtrar un producto, una marca o una categoría.
- Con **Facturas − NC** se restan las unidades y el valor de las notas de crédito.
  Solo aparecen los productos con más de cero unidades en el período.
- Al ordenar por un mes, un año o el Total, se ordena por las **unidades**.
- En el **Excel**, unidades y precio promedio van en **columnas separadas**, con el
  promedio a cuatro decimales. El PDF sale como la pantalla.
- No muestra costos: la ve cualquier usuario con acceso al reporte.

### Unidades por cliente / categoría

La agrupación **Unidades por Cliente / Categoría** responde a *cuántos productos
de cada categoría compró cada cliente* (por ejemplo, cuántos implantes y cuántas
firmas) en las fechas *Desde* y *Hasta* del filtro:

- Una **fila por cliente**, con su nombre y su RUC o cédula debajo.
- **Una columna por cada categoría** con ventas en el período (las de la ficha
  del producto, módulo *Productos*), en orden alfabético. Cada celda muestra las
  **unidades** vendidas de esa categoría a ese cliente; en gris si no compró.
- Al final de la fila, **Total Unidades** (todas las categorías) y **Total Venta
  sin IVA** (subtotal de las líneas, sin impuestos, igual que en *Por producto*).
- La última fila, **TOTAL GENERAL**, suma cada categoría, las unidades y la venta
  de todos los clientes, e indica cuántos clientes son.
- Las líneas sin producto del catálogo (concepto libre) y los productos sin
  categoría van en la columna **Sin categoría**, al final.
- Solo aparecen las categorías que vendieron algo y los clientes que compraron
  algo en el período.
- La **cantidad se suma tal como está en cada línea**, sin convertir unidades
  (igual que en *Por producto*).
- Con **Facturas − NC** se restan las unidades y el valor devueltos en notas de
  crédito; un cliente que quede en cero o en negativo no aparece.
- En **consolidado por RUC**, las categorías se juntan **por nombre** y el
  cliente **por su identificación**, así que el mismo cliente o la misma
  categoría de varios establecimientos salen una sola vez.
- Se combina con todos los filtros: por ejemplo, *Categoría* para ver una sola
  columna, *Cliente* para ver un solo cliente o *Vendedor* para su cartera.
- El gráfico muestra las unidades vendidas de cada categoría (suma de todos los
  clientes).
- Ordena por cliente, por los totales o **por cualquier categoría** (clic en la
  cabecera): *Implantes* de mayor a menor deja arriba a quien más implantes
  compró. El PDF y el Excel salen con las mismas columnas, la misma fila TOTAL
  GENERAL y el mismo orden; con más de cuatro categorías el PDF sale en hoja
  horizontal.

## Rentabilidad: utilidad por producto, categoría, marca, mes, cliente y vendedor

En **Agrupar por** hay un grupo **Rentabilidad (utilidad)** con seis vistas que
responden a *cuánto se ganó* con lo vendido en las fechas *Desde* y *Hasta*:

| Vista | Una fila por |
|-------|--------------|
| **Rentabilidad por Producto** | Cada producto vendido (código y nombre). |
| **Rentabilidad por Categoría** | Cada categoría de la ficha del producto. |
| **Rentabilidad por Marca** | Cada marca de la ficha del producto. |
| **Rentabilidad por Mes** | Cada mes del período (el filtro *Mes* pasa a *Todos*). |
| **Rentabilidad por Cliente** | Cada cliente (nombre y, debajo, su cédula o RUC). |
| **Rentabilidad por Vendedor** | Cada vendedor del documento; los documentos sin vendedor van en **Sin vendedor**. |

### Columnas de la rentabilidad

| Columna | Qué es |
|---------|--------|
| Productos | Cuántos productos distintos se vendieron en esa categoría, marca, mes, cliente o vendedor (en *por Cliente* viene apagada en pantalla y PDF). |
| Clientes | Solo en *por Vendedor*: cuántos clientes distintos atendió. |
| Cantidad | Unidades vendidas, tal como están en cada línea (sin convertir unidades). |
| Venta sin IVA | Subtotal de las líneas, sin impuestos y ya con el descuento. |
| Costo | Costo de lo vendido (ver *De dónde sale el costo*). |
| Utilidad | Venta sin IVA − Costo. En rojo si es negativa (se vendió bajo el costo). |
| Margen % | Utilidad ÷ Venta × 100: cuánto de cada dólar vendido es ganancia. |
| Markup % | Utilidad ÷ Costo × 100: cuánto se recarga sobre el costo. Raya (—) si no hay costo. Es el mismo cálculo que la columna *Utilidad %* del Excel de Productos. |
| % Utilidad | Participación de la fila en la utilidad total del reporte. |

En **Rentabilidad por Producto** también existen las columnas **Categoría**,
**Marca**, **Precio prom.** y **Costo prom.** (por unidad). Vienen apagadas en
pantalla y en el PDF, y encendidas en el Excel; un administrador puede activarlas con
**Personalizar**.

La tarjeta de filtros suma la tarjeta **Utilidad bruta**: la utilidad del reporte,
el margen entre paréntesis, el costo y la venta sin impuestos. El gráfico muestra la
utilidad de cada fila (los 30 primeros) y, en *por Mes*, la curva mes a mes.

### De dónde sale el costo

- **Del kardex**: es el costo con el que el documento descargó el inventario (la
  salida de la factura o del recibo; el reingreso de la nota de crédito). Es el
  mismo costo del asiento de **Costo de ventas**, así que el reporte cuadra con la
  contabilidad.
- **Kits / productos con componentes**: el costo de los componentes que descargó
  la factura se suma al producto vendido.
- **Sin movimiento de inventario** (servicios, empresas cuya facturación no afecta
  al inventario, conceptos libres): el costo se **estima** con el **costo de la
  ficha** del producto × la cantidad.
- **Sin costo**: si no hay costo en el kardex ni en la ficha, el costo queda en 0 y
  la utilidad sale igual a la venta.

Un **triángulo** junto al costo avisa de los dos últimos casos. Si es **celeste**,
parte del costo es estimado con la ficha. Si es **amarillo**, hay ventas sin costo.
Al pasar el mouse dice cuánto es en cada caso. El Excel trae ambos valores en las
columnas **Costo estimado (ficha)** y **Venta sin costo**. El PDF los resume en una
nota bajo los indicadores.

### Rentabilidad con notas de crédito y otros filtros

- Con **Facturas − NC** o **Todos**, las notas de crédito **restan** la venta,
  las unidades y el costo de lo devuelto.
- Se combina con todos los filtros: cliente, vendedor, cajero, producto, marca,
  categoría, borradores y establecimientos. Por ejemplo, *Rentabilidad por
  Producto* con el filtro *Categoría* muestra la utilidad de cada producto de esa
  categoría, y con el filtro *Vendedor* muestra cuánto dejó la cartera de ese vendedor.
- **Ver un solo producto**: en *Rentabilidad por Producto*, escriba el producto en el
  filtro **Producto**. Combinado con *Cliente* o *Vendedor*, muestra cuánto dejó cada
  producto con ese cliente o ese vendedor.
- **Solo productos o solo servicios**: el filtro **Tipo** separa la rentabilidad de
  los bienes de la de los servicios (por el *Tipo de producción* de la ficha).
- El **vendedor** es el del documento, el mismo que usa el filtro *Vendedor*; no se
  toma el vendedor asignado al cliente.
- En **consolidado por RUC**, el mismo cliente de varios establecimientos (o con
  cédula y RUC) sale una sola vez, y los vendedores se juntan por nombre.
- En **consolidado por RUC**, las categorías y las marcas de los distintos
  establecimientos se juntan **por nombre**.
- Los productos sin categoría o sin marca van en **Sin categoría** / **Sin marca**.
- Ordena por cualquier columna (por defecto, de mayor a menor utilidad; *por Mes*,
  del mes más antiguo al más reciente). El PDF y el Excel salen con las mismas
  columnas, la fila TOTAL y el mismo orden.

### Ver de dónde sale la utilidad de una fila (detalle)

**Haga clic en cualquier fila** de una vista de rentabilidad (un producto, una
categoría, un mes, un cliente…) y se abre una ventana con **los documentos que forman
esa fila**: una línea por documento y producto, **la peor utilidad primero**. Así, si
una fila sale en negativo, arriba aparece el documento donde se perdió.

La ventana muestra arriba la venta, el costo, la utilidad y el margen de la fila (los
mismos de la tabla) y, debajo, cada línea con:

| Columna | Qué es |
|---------|--------|
| Fecha / Documento | Clic en el número abre el documento en el panel lateral. Las notas de crédito llevan la marca **NC** (en *Facturas − NC* restan). |
| Cliente / Producto | De esa línea. |
| Cant. / P. unit. / Desc. | Cantidad, precio unitario neto (venta ÷ cantidad, ya con el descuento) y descuento. |
| Venta / C. unit. / Costo | Venta sin IVA, costo unitario y costo de esa línea. Al pasar el mouse por el costo unitario se ve el costo promedio del producto en el detalle. |
| Origen del costo | *Kardex*, *Kardex + kit*, *Componentes del kit*, *Estimado (ficha)* o *Sin costo*. |
| Utilidad / Margen | En rojo si es negativa. |
| Posible causa | Lo que el sistema detecta en esa línea (ver la tabla siguiente). |

| Posible causa | Qué significa | Qué revisar |
|---------------|---------------|-------------|
| **Precio bajo el costo** | Se vendió a un precio unitario menor que su costo. | El precio de la factura o el de la lista de precios. |
| **Descuento alto** | Sin el descuento la línea cubría el costo; con el descuento quedó por debajo. | El descuento aplicado en la factura. |
| **Costo fuera de lo normal** | El costo unitario de esa salida supera en más de 30 % el costo promedio del producto en el detalle. | Las entradas del producto en el kardex (*Reporte de Inventarios → Movimientos*): suele ser una compra o un ajuste cargado con un costo equivocado que subió el costo promedio. |
| **NC sin reingreso** | La nota de crédito restó la venta pero no reingresó el producto al inventario. | La bodega de reintegro de la nota de crédito. |
| **Kit** | El costo incluye los componentes del kit que descargó el documento. | Los componentes del producto y sus costos. |
| **Sin costo** | La salida del kardex quedó con costo 0, o la ficha no tiene costo. | Que el producto haya entrado al inventario con costo (compras, cargas, saldo inicial). |
| **Costo estimado** | El documento no movió inventario; el costo es el de la ficha. | El costo de la ficha del producto. |

Arriba de la tabla, **Posibles causas** cuenta cuántas líneas tiene cada una. El detalle
usa **los mismos filtros con que se generó la tabla**: si cambia un filtro sin pulsar
*Mostrar*, el detalle sigue mostrando lo de la tabla en pantalla. Muestra hasta 2.000
líneas (las de menor utilidad); con más, acote las fechas u otros filtros.

### Quién puede ver la rentabilidad

La rentabilidad muestra el costo de los productos. Un administrador puede
**ocultársela a un usuario de nivel 1** (por ejemplo, a un vendedor): en
*Configuración → Permisos por módulo*, tarjeta **Pestañas que puede ver — Reporte
de Ventas**, se desmarca **Rentabilidad (costo y utilidad)**. Ese usuario deja de
ver las vistas de rentabilidad en *Agrupar por*. Sin configurar, todos las ven; los niveles
2 y 3 siempre.

## Ordenar los resultados

Los títulos de las columnas ordenan el reporte: un clic ordena de menor a mayor y
otro clic invierte el orden. La flecha del título indica por cuál se está
ordenando. Funciona en el detallado y en todas las agrupaciones: por ejemplo,
*Por cliente* ordenado por **Gran Total** deja arriba al cliente que más compró.

- **El PDF y el Excel salen con ese mismo orden**, el que esté marcado en la
  pantalla al momento de descargarlos.
- Cada agrupación ordena por sus propias columnas. Si cambia de agrupación y la
  columna elegida no existe en la nueva, se vuelve al orden habitual de esa
  vista: el detallado por fecha, *Por cliente* por total, *Por producto* y *Por
  variante* por cantidad vendida, *Por fecha* / *Por mes* por el periodo y
  *Unidades por producto / mes* por el total de unidades.
- En *Unidades por producto / mes* también ordena **cada columna de mes**. Si
  después cambia el período y ese mes ya no está, se vuelve al orden por total.
- El orden elegido **se recuerda** para la próxima vez que abra el reporte.

## Quién ve qué: nivel del usuario y permiso de Acceso total

El reporte respeta el nivel del usuario y el permiso **Acceso total** del módulo
(*Configuración → Permisos por módulo*), con la misma regla que Cuentas por
Cobrar y el Reporte de Ventas por Vendedor:

- **Administradores (nivel 2) y superadministradores (nivel 3)**: ven todas las
  ventas de la empresa (y del grupo, en consolidado), tengan o no marcado
  *Acceso total*.
- **Usuarios de nivel 1 con acceso total**: también ven todas las ventas.
- **Nivel 1 sin acceso total y el usuario es un vendedor**: ve **solo lo de su
  vendedor**, es decir las ventas que llevan **su nombre** en el campo *Vendedor*
  y, si una venta no tiene vendedor, las de los **clientes que tiene asignados**
  (campo *Vendedor* de la ficha del cliente). Nunca ve las que llevan el nombre de
  otro vendedor, aunque el cliente sea suyo. Las notas de crédito siguen la misma
  regla con el vendedor de la propia nota: si la nota no tiene vendedor, cuentan
  para el vendedor asignado a su cliente.
- **Nivel 1 sin acceso total y el usuario no es vendedor** (un cajero, un
  digitador): ve solo los documentos que **él registró** — las facturas, los
  recibos de venta y las notas de crédito que emitió.
- En los dos casos, lo que no sale en la tabla tampoco entra en las tarjetas de
  arriba, en el resumen de estados, en ninguna agrupación (*Por cliente*, *Por
  producto*, *Por mes*…), en el neto *Facturas − NC*, ni en el PDF y el Excel:
  todo parte del mismo filtro. Los buscadores de *Producto* e *Información
  adicional* solo sugieren valores tomados de esos documentos. El resumen de
  ventas de la **app móvil** aplica la misma regla.
- A estos usuarios **el filtro *Vendedor* les queda fijo**: el vendedor ve su
  propio nombre y quien no es vendedor ve *Sin vendedor vinculado*. No pueden
  elegir otro, y el sistema ignora cualquier otro vendedor que se le envíe.
- **Nivel 1 con acceso total y vendedores desmarcados por el administrador**:
  en *Configuración → Permisos por módulo*, tarjeta **Vendedores que puede ver —
  Reporte de Ventas**, el administrador puede desmarcar vendedores. El usuario
  ve entonces solo las ventas de los vendedores marcados (y, en documentos sin
  vendedor, las de los clientes de esos vendedores), en la tabla, los totales,
  las agrupaciones, el PDF, el Excel y la app móvil. El selector *Vendedor*
  ofrece solo los marcados; con uno solo, queda fijo. Sin configurar nada, ve a
  todos. En el resumen de *Filtros aplicados*, *Vendedor* muestra *N
  vendedores habilitados* cuando no eligió uno.

**Cómo sabe el sistema qué vendedor es el usuario.** Se resuelve en este orden:
primero el campo **Usuario del sistema** de la ficha del vendedor (módulo
Vendedores), que es lo que el administrador declaró a mano; si no está, la
**cédula del usuario** contra la identificación del vendedor (también calza si
uno tiene el RUC de persona natural y el otro la cédula). En consolidado por
RUC se busca el vendedor en cada establecimiento. Para quien ve todo, el filtro
*Vendedor* de la pantalla sirve para acotar y no cambia quién ve qué.

Para usuarios sin vendedor, una advertencia sobre documentos antiguos: los que
se **migraron** desde el sistema anterior quedaron a nombre del usuario que
corrió la migración, así que solo él (o alguien con acceso total) los verá.

## Resumen diario: ahora es un módulo propio

El botón **Resumen diario** ya no está en este reporte. El resumen del día (ventas,
compras, ingresos y egresos, con su PDF y Excel) se saca desde el módulo
**Resumen Diario** (ver el artículo *Resumen diario*).

## Exportar

El reporte se exporta a **PDF** y **Excel**, con las mismas filas, los mismos
filtros y el mismo orden que se ve en pantalla. El Excel es el que conviene
cuando se va a seguir analizando por fuera.

### Qué trae el PDF

El PDF es la misma pantalla en hoja, pensado para imprimir o enviar por correo:

- **Encabezado con el logo** del establecimiento a la izquierda del nombre de la
  empresa, el título del reporte con la agrupación elegida (*Reporte de Ventas ·
  Por producto*) y la fecha y hora en que se generó. Si el establecimiento no
  tiene logo cargado, el encabezado sale centrado, sin espacio vacío.
- **Caja "Filtros aplicados"**, en dos columnas, con todo lo que se usó para
  armar ese reporte: alcance (este establecimiento o consolidado por RUC), tipo
  de documento, período, agrupación, borradores, vendedor, cliente y producto, y
  —solo si se usaron— variante, info adicional y estado. Así la hoja impresa se
  entiende sin tener el módulo abierto.
- **Banda de indicadores** con los totales del reporte:
  documentos, subtotal, IVA y total (los mismos de las tarjetas de la pantalla).
- **El listado ocupa todo el ancho de la hoja.** En las vistas agrupadas la hoja
  va vertical y la columna descriptiva (producto, cliente) se lleva el espacio
  que sobra, para que los nombres largos se lean; en la vista **Detallado**, que
  tiene once columnas, la hoja sale **horizontal**, igual que **Unidades por
  producto / mes** cuando el período pasa de seis meses (con más de doce, la
  letra se reduce un punto para que entren todas las columnas). Un nombre o un
  código más largo que su columna se parte en varias líneas: nunca se pisa con
  la columna vecina ni se sale de la hoja.
- Cada cliente muestra su **RUC** debajo del nombre, igual que en la pantalla;
  en *Por producto* el código va en su propia columna. Las filas van sombreadas
  de forma alterna.
- La **cabecera de la tabla se repite en cada página**, abajo a la derecha va
  *Página X/Y*, y la fila **TOTALES GENERALES** aparece una sola vez al final
  (con el número de productos, clientes o documentos que se sumaron).

## Personalizar columnas y PDF (para ti o para la empresa)

El botón **Personalizar**, arriba a la derecha del encabezado de filtros, lo
tiene todo usuario: con **Solo para mí** cada uno oculta columnas para sí mismo
(sin poder mostrar lo que la empresa ocultó), y el administrador (niveles 2 y 3)
decide con **Toda la empresa** para todos los usuarios qué columnas
se ven en cada agrupación del reporte (detallado, por cliente, por producto, por
variante, por fecha, por cajero, por mes y las de unidades), por separado
para la **pantalla**, el **Excel** y el **PDF**, y si el PDF sale vertical u
horizontal.

Cada formato conserva sus columnas de siempre y lo que se elige es **cuáles
ocultar**. Donde la ventana muestra una raya (—) la columna no existe en ese
formato: por ejemplo, *Clave de acceso* y *RUC/Cédula* como columna aparte solo
van en el Excel (en pantalla y en el PDF el RUC va bajo el nombre del cliente).

Qué no se personaliza:

- La columna que identifica la fila (Nro Documento, Cliente, Producto, Variante,
  Fecha, Cajero, Mes): siempre se muestra.
- Las columnas que dependen de los datos: los **meses** de *Unidades por
  producto y mes*, los meses o años de *Unidades y precio promedio por
  producto*, las **categorías** de *Unidades por cliente y categoría*,
  **Motivo** (notas de crédito) y **Estab.** (consolidado).

Al ocultar una columna, las demás se reparten su ancho en el PDF y la fila de
totales se ajusta sola. Las tarjetas de arriba no cambian.

**Orientación del PDF**: *Automática* es la de siempre (horizontal en el
detallado, vertical en los agrupados y, en las vistas de unidades, según cuántos
meses o categorías haya). Si se pide **vertical** en el detallado, la letra se
reduce para que quepa; conviene ocultar antes algunas columnas en el PDF.

El paso a paso está en la guía *Personalizar un reporte (para ti o para toda la empresa)*.

## Errores frecuentes

- **Las cifras no coinciden con la contabilidad**: revise el selector
  **Borradores**; con borradores las cifras incluyen documentos que todavía no
  son ventas. Las anuladas nunca cuentan.
- **Falta una venta**: compruebe su fecha de emisión y que no esté anulada. Si
  está en borrador, elija *Con borradores*.
- **No veo las ventas de otros vendedores**: un usuario de nivel 1 sin el permiso
  de *acceso total* ve solo lo de su vendedor (ventas a su nombre y, sin
  vendedor, las de sus clientes) si es vendedor, y solo lo que registró si no lo
  es (ver *Quién ve qué: nivel del usuario y permiso de Acceso total*). Si un
  vendedor no ve nada, revise que su ficha tenga el *Usuario del sistema* o la
  misma cédula que su usuario, y que las ventas lleven su nombre. Si a un usuario
  sin vendedor le faltan documentos **antiguos**, suele ser porque se migraron a
  nombre de otro usuario.
- **Un vendedor no ve una venta a su cliente**: si la venta lleva el nombre de
  otro vendedor, es de ese vendedor y no le aparece, aunque el cliente esté
  asignado a él.
- **Un vendedor ve las ventas de todos**: revise el nivel de su usuario (los
  niveles 2 y 3 ven todo el reporte) y que no tenga marcado *Acceso total* en
  este módulo.
- **El Excel salió en otro orden**: se exporta con el orden que estaba marcado en
  la pantalla; si cambió la agrupación después de ordenar, revise la flecha de la
  cabecera antes de descargar.
- **Filtro por marca y el total no baja**: en el Detallado y en las vistas por
  cliente, fecha o mes, el filtro deja el documento completo si tiene una línea
  de esa marca. Para ver solo lo vendido de la marca use *Por producto* o
  *Unidades por producto / mes*.
- **Un producto no sale al filtrar por marca o categoría**: revise que las
  tenga asignadas en su ficha (módulo *Productos*).
- **En Unidades por producto / mes falta un producto**: solo se listan los que
  vendieron más de cero unidades en el período (con *Facturas − NC*, más de lo
  que se devolvió).
- **No salen los recibos de venta**: hasta la versión 1.11 el reporte solo
  contaba los recibos *emitidos*, y los recibos creados en el sistema quedan en
  *borrador*, así que no aparecían. Desde la 1.12 cuentan todos los recibos no
  anulados ni facturados.
- **Cambié un filtro y la tabla no cambia**: los filtros no consultan solos;
  pulse **Mostrar** (el botón queda en ámbar mientras haya cambios sin aplicar).
- **La columna Retenciones del detallado no cuadra con la retención**: desde la
  versión 1.9 se calcula igual que en Cuentas por Cobrar y en el modal de la
  factura (suma de lo retenido en las líneas que sustentan esa factura). Si una
  factura sigue mostrando un valor distinto, revise en *Retenciones en ventas*
  que el número de sustento de la retención apunte a esa factura.

## Historial de cambios

- **1.34** (22-12-2026) — Nueva agrupación **Unidades y Precio Prom. por Producto**: unidades y precio promedio sin IVA de cada producto, por mes o por año según las fechas elegidas, en pantalla, gráfico, PDF y Excel. Corregido el gráfico de *Unidades por Cliente / Categoría*, que no mostraba las categorías.
- **1.33** (17-12-2026) — Nueva columna **Tipo** en el detallado, después de Nro Documento (Factura, Recibo o Nota de crédito), en pantalla, Excel y PDF.
- **1.32** (17-12-2026) — Las tarjetas de totales del pie y la banda de indicadores del PDF muestran **Subtotal** (general, todas las tarifas juntas), **IVA** y **Total**, en lugar de Subtotal 0 %, Base IVA y Gran Total. El desglose por tarifa sigue en las columnas de la tabla, el Excel y el PDF.
- **1.31** (12-12-2026) — El botón **Personalizar** lo tiene ahora todo usuario: con *Solo para mí* oculta columnas para sí mismo (sin poder mostrar lo que la empresa ocultó); los administradores eligen además *Toda la empresa*. También se pueden **ocultar filtros** de la tarjeta (un filtro oculto deja de filtrar); ver la guía *Personalizar un reporte*.
- **1.30** — Si la tabla es más ancha que la pantalla, la **barra para moverse a los lados** queda pegada al borde inferior de la ventana mientras bajas: ya no hay que bajar hasta el final de la lista para encontrarla. Los totales flotantes se apoyan encima de ella. En celular y tablet no aparece (la tabla se desliza con el dedo).
- **1.29** — El botón **Mostrar** pasa al pie de la tarjeta de filtros, a la derecha; arriba quedan solo los filtros. El botón «Buscar» pasa a llamarse «Mostrar».
- **1.28** (09-12-2026) — Nuevo selector **Anuladas** (*Sin anuladas* / *Con anuladas* / *Solo anuladas*): permite ver los documentos anulados, por ejemplo las facturas anuladas de un cliente. Se refleja en la tabla, las tarjetas, el PDF y el Excel.
- **1.27** (20-11-2026) — **Detalle de una fila de rentabilidad**: al hacer clic en una fila se abre la lista de documentos que la forman, la peor utilidad primero, con el origen del costo y la **posible causa** (precio bajo el costo, descuento alto, costo fuera de lo normal, NC sin reingreso, kit, sin costo, costo estimado). Corregido: con un filtro por línea activo (Marca, Categoría, Tipo, Producto), el costo de los demás productos de la misma factura ya no se carga a las líneas filtradas.
- **1.26** (20-11-2026) — Nuevas vistas **Rentabilidad por Cliente** y **Rentabilidad por Vendedor** (con clientes y productos distintos). Nuevo filtro **Tipo** (*Solo productos* / *Solo servicios*), que aplica a todas las vistas del reporte, al PDF y al Excel.
- **1.25** (20-11-2026) — Nuevas agrupaciones de **Rentabilidad**: por **Producto**, por **Categoría**, por **Marca** y por **Mes**, con venta sin IVA, costo de lo vendido (del kardex; si no hubo movimiento, se estima con la ficha del producto), utilidad, margen %, markup % y % de la utilidad. También llegan a la tarjeta **Utilidad bruta**, al gráfico, al PDF y al Excel. El administrador puede ocultárselas a un usuario de nivel 1 en *Permisos por módulo*.
- **1.24** (16-11-2026) — Con muchas filas, los **títulos de las columnas quedan fijos** bajo la tarjeta de filtros al bajar por la lista y la fila de **TOTAL** (más oscura que el resto) queda **pegada al borde inferior de la pantalla** hasta llegar al final: títulos y totales se ven a la vez. El PDF y el Excel no cambian.
- **1.23** (10-11-2026) — Nuevo botón **Personalizar** (solo administradores): columnas a ocultar por agrupación, por separado para pantalla, Excel y PDF, y orientación del PDF, para toda la empresa.
- **1.22** — El detallado ya no muestra la columna **Cajero** (pantalla, Excel y PDF): queda solo **Usuario**, quien registró el documento. El filtro **Cajero** y la agrupación **Por cajero** siguen igual.
- **1.21** — Nueva columna **Motivo** en el detallado cuando el tipo de documento es **Notas de Crédito en Ventas**: en pantalla, en el Excel y en el PDF.
- **1.20** — Nueva **fila TOTAL** al pie de la tabla en pantalla para el detallado, por cliente, por variante, por fecha, por cajero y por mes (antes solo la tenían las vistas de productos y de cliente / categoría). Suma las filas mostradas y coincide con las tarjetas de arriba y con el PDF.
- **1.19** — Los filtros **Producto**, **Variante**, **Marca** y **Categoría** cuentan solo lo vendido de lo filtrado en todas las vistas: en el detallado, por cliente, por fecha, por mes, por cajero y en las tarjetas de totales ya no se suma la factura completa, sino solo sus líneas que cumplen el filtro. *Producto* y *Variante* ahora también acotan las líneas en *Por producto* y demás vistas por producto (antes mostraban todos los productos de esas facturas). Corregido el error que daba el buscador *Variante* con notas de crédito o *Facturas − NC*.
- **1.18** — Nueva agrupación **Unidades por Cliente / Categoría**: una fila por cliente,
  una columna por categoría con las unidades compradas, Total Unidades, Total Venta sin IVA
  y fila TOTAL GENERAL, en pantalla, gráfico, PDF y Excel (ver *Unidades por cliente /
  categoría*).
- **1.17** — Se quita el botón **Resumen diario** (ventana, tirilla, PDF y correo). El resumen
  del día pasa a su propio módulo, **Resumen Diario**, que junta ventas, compras, ingresos y
  egresos de un día en pantalla, PDF y Excel.
- **1.16** — El **resumen diario** (ventana, PDF y correo) agrega en cada día el
  **Detalle de pagos**, antes del resumen de cobros: pagado a, número de ingreso,
  documentos que cobró, forma de pago y valor, con su total (igual al total cobrado).
- **1.15** — El reporte muestra solo documentos de **producción**, aunque la empresa esté configurada en pruebas (ver el artículo *Los reportes solo muestran documentos de producción*).
- **1.14** — El **PDF del resumen diario** cambia el resumen de cada día: ya no
  lleva las secciones *Documentos* ni *Detalle de impuestos*; en su lugar, tras el
  detalle de documentos, va una sola tabla a todo el ancho, **Resumen de cobros**,
  con una fila por forma de cobro, las columnas **Facturas** y **Recibos** (cuántos
  documentos de cada tipo se cobraron con esa forma, en lugar del texto
  *N documento(s)*), el valor cobrado y la fila final **Total cobrado**. La ventana,
  la tirilla y el correo no cambian.

- **1.13** — **Vendedores que puede ver**: el administrador puede desmarcar, por
  usuario, los vendedores cuyas ventas no debe ver en este reporte (*Permisos
  por módulo*, tarjeta *Vendedores que puede ver — Reporte de Ventas*). Aplica
  al usuario de nivel 1 con acceso total; sin configurar nada, ve a todos. El
  selector *Vendedor* ofrece solo los marcados. Requiere
  `database/2026-10-06_usuarios_vendedores_ocultos.sql`.
- **1.12** — El **gráfico de ventas** queda dentro de un acordeón, **cerrado por
  defecto**: se abre con un clic en su título o en la flecha del extremo derecho. Nuevo tipo de documento **Todos (Facturas + Recibos − NC)**, en pantalla,
  tarjetas, gráfico, todas las agrupaciones, PDF y Excel. Nuevo filtro **Cajero** (usuario responsable del documento) y nueva
  agrupación **Por cajero**, en pantalla, gráfico, PDF y Excel. Nuevo botón
  **Resumen diario** (respeta el tipo de documento y los demás filtros; detalle de
  facturas y recibos por día con su saldo en la ventana, el PDF y el correo; PDF con logo y firmas *Realizado por* /
  *Aprobado por*): un bloque por día con documentos, detalle de impuestos y
  cobro por forma de pago, con **tirilla**, **PDF** y **envío por correo** (ver
  *Resumen diario (tipo cierre de caja)*). **Corrección: los recibos de venta no
  aparecían** en el reporte, porque se exigía el estado *emitido* y los recibos
  creados en el sistema quedan en *borrador*; ahora cuenta todo recibo no anulado
  ni facturado (también en la lista de años y en el contador de documentos).

- **1.11** — Las **notas de crédito** se filtran por **su propio vendedor** (nuevo campo
  *Vendedor* de la nota), ya no por el de la factura que modifican. Las notas ya emitidas
  reciben el vendedor de su factura (o el del cliente) con el script
  `database/20260924_nc_cabecera_id_vendedor.sql`.

- **1.10** — La agrupación **Por producto** cambia de columnas: Código, Producto,
  **Unidad de Medida**, **Total Venta** (sin impuestos), Cantidad, **% Venta** y
  **% Unidades** (participación de cada producto sobre el total del reporte),
  con fila TOTAL al pie, en pantalla, PDF y Excel. El producto ya no se separa
  en una fila por tarifa de IVA, y en *Facturas − NC* las unidades devueltas
  ahora se restan (antes se sumaban).
- **1.9** — **Corrección de la columna Retenciones** del detallado: se calculaba
  sumando el total de la retención una vez por cada línea de su detalle (una
  retención con IVA y renta salía **duplicada**), una retención que sustentaba
  varias facturas se cargaba entera a cada una, y un número de sustento sin
  guiones o sin ceros no enlazaba. Ahora usa la misma regla que Cuentas por
  Cobrar y el modal de la factura: lo retenido en las líneas que sustentan esa
  factura, con el número normalizado. En el **PDF y el Excel de la agrupación Por cliente** se agrega la
  columna con el **número de documentos** de cada cliente (después del cliente,
  antes del saldo; en el PDF con total al pie). Los filtros **ya no consultan al cambiarlos**: el reporte se genera
  solo al pulsar **Buscar** (o Enter); mientras haya filtros sin aplicar el
  botón se muestra en ámbar (igual que en el Reporte de Compras). Nueva
  agrupación **Unidades por Producto / Mes**: una fila por
  producto (código y descripción), **una columna por cada mes** del período
  elegido con las unidades vendidas, y la columna **Total** del período; solo
  los productos con ventas, con fila TOTAL al pie, gráfico de unidades por mes,
  orden por cualquier mes y PDF/Excel con las mismas columnas (horizontal con
  más de seis meses). Nuevos filtros **Marca** y **Categoría** (primera fila,
  después de *Agrupar por*, con favorito), que aplican a todas las vistas, al
  PDF y al Excel; el buscador de *Cliente* ocupa el espacio que sobra de esa
  fila. Nuevas secciones *Filtrar por marca o categoría* y *Unidades
  por producto / mes*.
- **1.8** — **PDF rediseñado**. Ahora lleva el **logo de la empresa** en el
  encabezado, una caja **"Filtros aplicados"** con todo lo que se usó para armar
  el reporte y una banda con los indicadores de las tarjetas. El listado **ocupa
  todo el ancho de la hoja** (antes quedaba angosto y con márgenes grandes), la
  columna del **nombre del producto se hizo mucho más ancha** y muestra el código
  debajo, y el **Detallado sale en hoja horizontal** para que entren sus doce
  columnas. Los textos largos se parten en varias líneas en lugar de invadir la
  columna vecina, la cabecera se repite en cada página, se numeran las páginas y
  la fila de totales aparece **una sola vez al final** (antes se repetía al pie
  de cada hoja con la cifra global, como si fuera el total de esa hoja). Sección
  *Exportar* ampliada.
- **1.7** — Los **administradores (nivel 2)** ven todas las ventas aunque no
  tengan marcado *Acceso total*, igual que el superadministrador. El permiso
  sigue decidiendo solo para los usuarios de nivel 1. El vendedor sin acceso total
  pasa a ver **solo lo de su vendedor**: las ventas a su nombre y, si no tienen
  vendedor, las de sus clientes asignados; ya no ve las ventas a sus clientes
  emitidas a nombre de otro vendedor. A estos usuarios el **filtro Vendedor** les
  aparece fijo en su nombre. Es la misma regla de Cuentas por Cobrar y del Reporte
  de Ventas por Vendedor, que ahora comparten los tres reportes. Sección *Quién ve
  qué* actualizada.
- **1.6** — El reporte respeta el permiso de **Acceso total**: sin él, el
  vendedor vinculado al usuario (campo *Usuario del sistema* de su ficha o la
  misma cédula) ve las ventas de sus **clientes asignados** y las emitidas a su
  nombre; quien no es vendedor ve solo lo que él registró. Aplica en la tabla,
  las tarjetas, el resumen de estados, todas las agrupaciones, el PDF, el Excel,
  los buscadores de Producto/Información adicional y el resumen de la app móvil.
  Antes el permiso no cambiaba nada: cualquiera con permiso de ver el reporte
  veía las ventas de toda la empresa. Nueva sección *Quién ve qué: el permiso de
  Acceso total*.
- **1.5** — En la agrupación **Por cliente**, la columna *Nro Facturas* se
  reemplazó por **Saldo x Cobrar**: lo que queda pendiente de los documentos del
  reporte, con el mismo cálculo de Cuentas por Cobrar. Aplica en pantalla, en el
  PDF (con su total al pie) y en el Excel; el número de documentos pasó al título
  del nombre del cliente. Nueva sección *Por cliente: la columna Saldo x Cobrar*.
- **1.4** — Las columnas de la tabla ahora **ordenan el reporte**: un clic ordena
  de menor a mayor y otro invierte, en el detallado y en todas las agrupaciones.
  El **PDF y el Excel respetan ese orden**, y la columna elegida se guarda como
  preferencia del usuario para la próxima vez.
- **1.3** — Nuevo selector **Borradores** (segunda fila de filtros): *Sin
  borradores* (por defecto, como antes), *Con borradores* o *Solo borradores*.
  Se aplica a la tabla, las tarjetas, el gráfico, el PDF y el Excel; el Excel
  del detallado agrega la columna Estado cuando hay borradores. La tabla de
  filtros ya no menciona un filtro "Estado", que no existía en pantalla.
- **1.2** — Nuevo filtro **Establecimientos** (solo desde la matriz del grupo
  RUC) para consolidar las ventas de todas las sucursales del mismo RUC: badge
  del establecimiento en el detallado, columna "Estab." en PDF y Excel, y línea
  "Alcance" en el encabezado. Los filtros Cliente y Producto cruzan por
  identificación y código entre establecimientos.
- **1.1** — Selector de **Vendedor** en los filtros (segunda fila, antes de Producto); los campos de esa fila se compactaron para caber en una sola línea. Las notas de crédito toman el vendedor de la factura que modifican, tanto para el filtro como para la columna Vendedor del detallado.
- **1.0** — Versión inicial.
