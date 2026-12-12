---
titulo: Reporte de ingresos y egresos
resumen: Todo el movimiento de dinero del periodo en un solo listado, filtrable y exportable.
categoria: Reportes
ruta_modulo: modulos/reporte_ingresos_egresos
tipo: modulo
visibilidad: todos
etiquetas: reporte de ingresos y egresos, proyecto, por proyecto, ingresos y egresos de un proyecto, obra, anulados, ingresos anulados, egresos anulados, vigentes, movimiento de dinero, cobros y pagos, por tercero, forma de pago, formas de pago, forma de cobro, con qué pagó, efectivo o transferencia, concepto, vendedor, asesor, cobros por vendedor, comisiones, asesor del cliente, otros conceptos, saldo inicial, saldos iniciales, exportar, excel detallado, pdf, imprimir, logo en el pdf, totales en el pdf, reporte de ingresos por vendedor, reporte de egresos, pdf por vendedor, anticipo, anticipos, anticipo aplicado, cruce de anticipo, ingresos repetidos, ingreso duplicado, doble conteo, saldo de anticipos, anticipos por cliente, anticipos de proveedores, anticipos recibidos, anticipos entregados, entrada de dinero, salida de dinero, flujo de caja, monetario, no monetario, solo monetarios, cruces, compensaciones, favoritos, filtro favorito, detalle del ingreso, ver comprobante, clic en la fila, agrupado, por comprobante, una fila por ingreso, sin detallar facturas, como en el ingreso, personalizar, personalizar reporte, ocultar columnas, columnas del pdf, columnas del excel, pdf horizontal, colspan, tiempo de cobro, tiempo de pago, dias de cobro, dias en cobrar, dias en pagar, a cuantos dias cobramos, a cuantos dias pagamos, tramos, 30 60 90, antiguedad del cobro, cobrado por tramo, pagado por tramo, puntualidad, filtro año, filtro mes, cobros del mes, cobros de un mes, totales fijos, totales flotantes
version: 1.19
orden: 30
estado: activo
---

Este reporte junta **ingresos y egresos en un mismo listado**, al nivel de cada
línea de detalle. Es la vista completa del movimiento de dinero: qué entró, qué
salió, de quién y por qué concepto.

Al entrar, el reporte **no carga datos**: elija los filtros y presione **Mostrar**
(o Enter en el cuadro de búsqueda). Los botones **Limpiar** y **Mostrar** están en
el pie de la tarjeta de filtros, a la derecha. **Limpiar** devuelve los filtros a los valores
iniciales y deja la tabla en blanco hasta la siguiente búsqueda.

## Filtros combinables

| Filtro | Para qué |
|--------|----------|
| Año y Mes | Ponen solas las fechas Desde y Hasta: un mes elegido, del primer al último día de ese mes; *Todo el año*, del 1 de enero al 31 de diciembre. Al abrir el reporte vienen el año y el mes actuales |
| Fechas (Desde / Hasta) | El periodo. Si se cambian a mano, Año y Mes pasan a «—» (rango libre) |
| Tercero | Un cliente, proveedor o empleado concreto |
| Vendedor | Los cobros de las facturas y recibos de venta de un vendedor, y los cobros de saldos iniciales e ingresos por otros conceptos de sus clientes |
| Forma de pago | Efectivo, banco, tarjeta… |
| Operación bancaria | Transferencia, cheque, depósito |
| Concepto | El motivo del ingreso o egreso |
| Proyecto | Los ingresos y egresos de un proyecto (el elegido en su cabecera). Solo aparece si la empresa tiene proyectos; incluye los cerrados. No se aplica a la vista *Anticipos* |
| Estado | *Vigentes* (por defecto) o *Anulados* |
| Movimientos | *Todos* (por defecto), *Solo monetarios* (sin lo cobrado o pagado con formas de tipo Anticipo u Otros) o *Solo no monetarios* (solo eso) |
| Tipo de documento | Qué documento originó el movimiento |
| Monto | Rango de valores |
| Texto libre | Búsqueda sobre la descripción |

**Favoritos**: la estrella junto a cada selector (Mostrar, Ver por, Estado,
Movimientos, Tipo de tercero, Vendedor, Forma de cobro/pago, Operación bancaria,
Concepto, Proyecto, Tipo de documento) guarda ese valor como su favorito: al entrar al
reporte, y al presionar **Limpiar**, el filtro toma su valor favorito. Cada usuario
tiene los suyos. Con un favorito puesto, el reporte igual no carga datos hasta
presionar **Mostrar**.

Todos se combinan entre sí. La consulta típica —*todo lo que le pagué a este
proveedor por transferencia este trimestre*— sale con tres filtros.

## Ingresos y egresos anulados

El reporte muestra por defecto solo los comprobantes **vigentes**: un ingreso o
egreso anulado **no aparece ni suma** en los totales, las vistas resumidas, el
Excel ni el PDF. Así los valores cuadran con los módulos de Ingresos y Egresos.

Para revisar los anulados, elija **Anulados** en el filtro *Estado*: el reporte
muestra entonces solo esos. Nunca se mezclan vigentes y anulados en un mismo
resultado.

## Cobrado, no monetario y entrada de dinero

No todo lo que cancela un ingreso o egreso es dinero que entra o sale de caja o
bancos. El reporte considera **no monetarias** las formas de cobro/pago de tipo:

- **Anticipo**: un anticipo pasa por dos comprobantes. Cuando el cliente lo
  entrega (o la empresa se lo entrega al proveedor) se registra un ingreso (o
  egreso) con un concepto de anticipo: ahí **sí entra (o sale) dinero**. Cuando
  después se aplica a una factura (o compra), otro ingreso (o egreso) la cancela con
  la forma de tipo Anticipo: ese **no mueve dinero**, el dinero ya entró antes. Si
  el reporte sumara los dos, el mismo dinero saldría dos veces.
- **Otros**: cruces, compensaciones y demás formas que no pasan por caja ni bancos.

Las formas de tipo Efectivo, Bancaria, Tarjeta, Payphone y Nuvei son monetarias.
El tipo de cada forma se ve y se cambia en *Formas de cobro y pago*, que indica junto al tipo si mueve dinero (ver el artículo *Formas de cobro y pago*).

Por eso el reporte muestra los valores por separado, arriba en los indicadores:

| Indicador | Qué suma |
|-----------|----------|
| **Ingresos cobrados / Egresos pagados** | Todo, como en los módulos de Ingresos y Egresos, incluidas las formas no monetarias |
| **No monetario** | La parte cancelada con formas de tipo Anticipo u Otros |
| **Entrada / salida de dinero** | Cobrado (o pagado) menos lo no monetario |
| **Neto (dinero)** | Entrada de dinero menos salida de dinero |

Con *Ingresos y Egresos* juntos, *No monetario* y *Entrada / salida de dinero*
muestran dos valores: ingresos / egresos.

En cada forma de ver:

- **Documento**: cada línea con su **monto completo**; debajo, las marcas
  **Anticipo aplicado $…** y **Otros (no monetario) $…** cuando corresponde. Si el
  comprobante se pagó una parte con esas formas y otra en efectivo o banco, la
  marca muestra solo esa parte; con varias líneas, se reparte entre ellas en
  proporción a su valor.
- **Tercero**: columnas *Total*, *No monetario* y *Entrada/salida de dinero*.
- **Fecha** y **Mes**: ingresos y egresos con su columna *No monetario*; el
  **Neto** es de dinero.
- **Forma de cobro/pago**: cada forma con su total real; las de tipo Anticipo u
  Otros van marcadas *no es entrada/salida de dinero*.
- **Excel**: las hojas *Ingresos y Egresos* (columnas *No monetario* y
  *Entrada/salida de dinero*), *Detalle completo* y *Cobros y pagos* (columna
  *No monetario*); arriba, los totales de cobrado, no monetario (con el desglose
  anticipo / otros) y dinero.

Así, al filtrar por la forma de cobro **Anticipo**, el reporte muestra lo que se
canceló con anticipos (*Ingresos cobrados*), y *Entrada de dinero* queda en cero o
en la parte pagada con otras formas.

### Filtro Movimientos: monetarios y no monetarios

El filtro **Movimientos** separa el reporte según la forma de cobro o pago:

| Opción | Qué muestra |
|--------|-------------|
| **Todos** (por defecto) | Todo, con las marcas de lo no monetario. Cuadra con los módulos de Ingresos y Egresos |
| **Solo monetarios** | Únicamente el dinero que entró o salió. Úselo para cuadrar con caja y bancos |
| **Solo no monetarios** | Únicamente lo cobrado o pagado con formas de tipo Anticipo u Otros |

Con *Solo monetarios* o *Solo no monetarios*:

- Cada línea muestra solo su parte de ese tipo (si un comprobante se pagó una parte
  en efectivo y otra con anticipo, cada opción muestra la suya). Las líneas que no
  tienen nada de ese tipo **no aparecen**.
- La vista *Forma de cobro/pago* y la hoja *Cobros y pagos* traen solo las formas
  de ese tipo.
- Los totales, el Excel y el PDF salen con el mismo criterio, y el filtro queda
  anotado en *Filtros aplicados*.
- *Solo monetarios* + *Solo no monetarios* = *Todos*.
- No afecta a la vista *Anticipos (saldos)*, que justamente muestra los anticipos.

## Anticipos: saldos por cliente y proveedor

En **Ver por → Anticipos (saldos)** el reporte muestra, por cliente (anticipos
recibidos) y por proveedor (anticipos entregados):

| Columna | Qué es |
|---------|--------|
| **Saldo anterior** | Saldos iniciales de anticipos y todo lo recibido menos lo aplicado antes de la fecha *Desde* |
| **Recibido / entregado** | Ingresos (o egresos) del periodo con un concepto de anticipo |
| **Aplicado** | Lo cobrado (o pagado) en el periodo con la forma de tipo Anticipo |
| **Saldo final** | Saldo anterior + recibido − aplicado: lo que aún queda a favor |

- **Con un cliente o proveedor elegido** en el filtro *Tercero*, la vista muestra
  **sus movimientos**: una fila de saldo anterior y cada anticipo recibido o
  aplicado (con la factura que canceló), con el saldo después de cada uno.
- Esta vista usa solo las **fechas**, **Mostrar** (ingresos, egresos o ambos), el
  **cliente/proveedor** y la **búsqueda** por nombre o identificación. Siempre son
  comprobantes vigentes. Los demás filtros no la afectan.
- Usa las mismas fuentes que la pestaña **Anticipos** de la ficha del cliente o
  proveedor y que el saldo de la forma de cobro tipo Anticipo, así que los saldos
  cuadran entre esas pantallas (salvo que la empresa esté en ambiente de pruebas:
  el reporte, como todos, cuenta solo documentos de producción).
- El PDF y el Excel salen con la misma tabla (hoja *Anticipos* en el Excel).

## Filtro por vendedor: cuánto cobró cada vendedor

El vendedor de un cobro es el **vendedor de la factura o del recibo de venta que
se cobró**, no el vendedor asignado al cliente. Es el mismo criterio de Cuentas
por Cobrar y del Reporte de Ventas por Vendedor, así que los valores cuadran entre
esas pantallas.

La excepción son los **ingresos por otros conceptos** (líneas de tipo *Otro*, que
no cobran ningún documento: anticipos, otros ingresos): como no hay factura de la
cual tomar el vendedor, se usa el **vendedor asignado al cliente** del ingreso. Si
el ingreso no tiene cliente, o el cliente no tiene vendedor, la línea queda sin
asesor.

Lo mismo pasa con los **cobros de saldos iniciales** (líneas *Saldo inicial*): el
saldo inicial no guarda vendedor, así que se usa el **vendedor asignado al cliente
del saldo inicial** (o, si el saldo no quedó enlazado a un cliente, el del cliente
del ingreso).

Ese vendedor se ve en la columna **Asesor** de la vista Documento, en el PDF y en
las hojas del Excel.

- Al elegir un vendedor, el reporte muestra **solo ingresos**: los egresos no
  tienen vendedor. Si además elige *Solo egresos*, el resultado queda vacío.
- Un ingreso que cobra facturas de varios vendedores se reparte: cada línea
  aparece con el vendedor de su propia factura.
- **No entran** los cobros que no cancelan una factura o un recibo con vendedor:
  facturas de reembolso y cobros de facturas sin vendedor asignado. Tampoco los
  cobros migrados del sistema anterior cuya factura no se migró. Los cobros de
  saldos iniciales y los ingresos por otros conceptos sí entran cuando el cliente
  tiene ese vendedor asignado.
- En la vista **Forma de cobro/pago** el valor es el del cobro completo: si un
  mismo ingreso cobra facturas de dos vendedores, su forma de pago aparece entera
  para cada uno.

## Formas de ver

- **Documento (agrupado)** — *la vista por defecto*: una fila por cada ingreso o
  egreso, **tal como se registró**, en lugar de una fila por cada factura cobrada
  o pagada. La columna
  *Documentos* junta las facturas, recibos o compras que cancela (con *N doc.* si
  son varias; al pasar el mouse se ve el valor de cada una) y el *Valor* es el del
  comprobante. Si un filtro (tipo de documento, monto, búsqueda) deja fuera
  alguna línea, el valor es la suma de las líneas que sí cumplen, igual que en
  los totales. La columna *Forma de cobro/pago* muestra con qué se cobró o pagó
  el comprobante, cada forma con su valor (*Efectivo $50.00; Banco Pichincha
  $30.00*).
- **Documento (detalle)**: cada línea de cada comprobante (una por factura
  cobrada o pagada), con su asesor. Es la vista de auditoría. La columna *Forma
  de cobro/pago* muestra solo los nombres de las formas del comprobante, porque
  los valores son del comprobante entero, no de cada línea; al pasar el mouse se
  ven con su valor.
- **Tercero (resumen)**: agrupado por cliente, proveedor o empleado, para saber
  cuánto se movió con cada uno.
- **Forma de cobro/pago**: cuánto entró y salió por cada forma (efectivo, cada
  banco, tarjeta…).
- **Fecha** y **Mes**: ingresos, egresos y neto por día o por mes.
- **Tiempo de cobro/pago**: a cuántos días desde su emisión se cobró cada factura o
  se pagó cada compra, con el valor repartido por tramos de días (ver *Tiempo de
  cobro/pago*, más abajo).
- **Anticipos (saldos)**: saldo anterior, recibido/entregado, aplicado y saldo
  final de anticipos por cliente y proveedor (ver *Anticipos: saldos por cliente
  y proveedor*).

## Tiempo de cobro/pago: ¿a cuántos días se cobró cada factura? ¿a cuántos se pagó cada compra?

La forma de ver **Tiempo de cobro/pago** muestra, por cada factura, recibo o saldo
inicial cobrado (ingresos) y cada compra, liquidación o saldo inicial pagado
(egresos), **cuántos días pasaron desde la emisión del documento hasta el
cobro o pago**, y en qué **tramo de días** cae ese valor. Es la misma idea que el
*Cobrado por tramo de días* del Comportamiento de pago del **Reporte de Cartera**,
pero mirada desde los cobros y pagos del período: las fechas eligen **los
ingresos y egresos** del período, no las facturas.

- **Tramos**: al elegir esta vista aparece el selector **Tramos** (30·60·90 por
  defecto, 15·30·60·90, 30·60·90·120, 15·30·45·60·90 o 30·60·90·180·360 días),
  los mismos de Cartera y Cuentas por Cobrar. Tiene estrella de favorito.
- **Días** = fecha del ingreso o egreso − fecha de emisión del documento. Si se
  cobró antes de la fecha del documento sale negativo y cuenta en el primer tramo.
- Cada línea pone su valor cobrado o pagado en la columna de su tramo (*Cobrado
  0–30 días*, *31–60*, …; con egresos dice *Pagado*). Si una factura se cobró por
  partes en varios ingresos, cada parte va a su tramo.
- Al final de cada flujo, una fila **TOTAL** con:
  - lo cobrado/pagado y el total de cada tramo;
  - debajo de cada valor, el **% del valor en cada tramo**; al pasar el mouse sobre
    cada porcentaje se ve el acumulado hasta ese tramo (por ejemplo, «hasta 60 días: 90%»);
  - los **días promedio pesados por el valor** (*prom.*): lo cobrado pronto pesa más
    que un centavo cobrado tarde.
- **Totales flotantes**: al bajar por la lista, la fila TOTAL queda pegada al pie de
  la ventana hasta que se llega a su lugar, junto con los títulos fijos arriba. Con
  ingresos y egresos flota el total del flujo que se está leyendo.
- Con **Ingresos y Egresos** los dos flujos salen por separado, cada uno con sus
  totales: cobros y pagos no se suman entre sí.
- Solo entran las líneas que cobran o pagan un documento **registrado en el
  sistema**. Las de otros conceptos no tienen documento y no aparecen. Si hay
  cobros de facturas o compras que no están en el sistema (sin enlace al
  documento, por ejemplo migradas), un aviso al pie dice cuántas líneas quedaron
  fuera; en el PDF y el Excel va en los filtros como *No incluidas*.
- Respeta los demás filtros (fechas, tercero, vendedor, forma, concepto,
  movimientos, búsqueda…). Clic en una fila abre el ingreso o egreso.
- **PDF**: un listado por flujo con su total, el porcentaje por tramo debajo y,
  en la banda de indicadores, lo cobrado/pagado, los días promedio y el
  porcentaje cobrado/pagado en el primer tramo. Sale horizontal (se puede
  cambiar con **Personalizar**).
- **Excel**: hoja **Tiempo de cobro-pago** con fechas y valores como números,
  una columna por tramo y, por cada flujo, su total y sus porcentajes (entre
  paréntesis, el acumulado).
- **Personalizar** permite ocultar columnas de esta vista; las columnas por
  tramo se muestran u ocultan como un solo grupo.

## Ver el detalle de un ingreso o egreso

En las vistas **Documento (agrupado)** y **Documento (detalle)**, y en los movimientos de la vista **Anticipos** con un
cliente o proveedor elegido, **haga clic en cualquier fila**: se abre a la derecha
un panel con el ingreso o egreso completo:

- **Encabezado**: número, fecha, cliente / proveedor / empleado, concepto, estado
  y observaciones.
- **Documentos cobrados o pagados**: cada línea con su valor y, si se pagó con
  formas que no mueven dinero, la parte de *Anticipo* u *Otros*.
- **Formas de cobro / pago**: cada forma con su valor, operación bancaria, número
  de cheque y referencia; las que no mueven dinero llevan la marca *No mueve
  dinero*.
- **Totales**: entrada/salida de dinero, no monetario y total del comprobante.

El panel muestra el comprobante entero aunque los filtros dejen ver solo una de
sus líneas. Lo puede abrir quien tiene acceso a este reporte, aunque no tenga
permiso en los módulos de Ingresos o Egresos.

## Exportar a Excel y PDF

El **Excel** sale en varias hojas:

- **Ingresos y Egresos** (primera hoja): una fila por cada ingreso o egreso, con
  **Tipo** (ingreso o egreso), **número**, **fecha**, **cliente / proveedor /
  empleado**, **valor**, **detalle** (el cuerpo del comprobante: cada línea en un
  renglón, con el documento cobrado o pagado, su descripción y su valor),
  **formas de cobro/pago** detalladas (cada forma en un renglón, con su valor,
  operación bancaria, número de cheque y referencia: *Banco Pichincha $107.33
  (Transferencia, Ref. 55584745)*), **observaciones** y **asesor**. Arriba lleva los filtros aplicados (periodo,
  vendedor, tercero…) y los totales de ingresos, egresos y neto. El valor de cada
  fila es la suma de sus líneas que cumplen los filtros, así cuadra con los totales.
- **Por tercero / Por forma de pago / Por día / Por mes / Anticipos**: solo cuando en pantalla
  está esa forma de ver; es el mismo resumen que se ve.
- **Detalle completo**: una fila por cada línea de cada comprobante, con número,
  fecha, estado, concepto, tercero e identificación, vendedor, documento cobrado o
  pagado (tipo, número, fecha, valor, saldo anterior y saldo actual), ingreso o
  egreso en columnas separadas, total del comprobante, formas de cobro/pago (con
  operación bancaria, número de cheque y referencia), cuenta contable,
  observaciones, usuario que lo registró y fecha de registro.
- **Cobros y pagos**: una fila por cada forma de cobro o pago de los comprobantes,
  con la operación bancaria, número de cheque, referencia, fecha de cobro,
  beneficiario del cheque y los documentos que cancela.

Las fechas del Excel son fechas reales (se pueden ordenar y filtrar como fechas) y
los valores salen con dos decimales. El Excel no tiene tope de filas.

### Qué trae el PDF

El **PDF** es la vista de la pantalla en hoja, con el mismo formato que el
Reporte de Ventas:

- **Encabezado con el logo** del establecimiento, el nombre de la empresa y el
  título según lo que se muestra: *Reporte de Ingresos*, *Reporte de Egresos* o
  *Reporte de Ingresos y Egresos*, más la vista (*Por tercero*, *Por mes*…).
  Si se filtró por **vendedor** o por un **tercero**, su nombre va debajo del
  título (*Vendedor: Juan Pérez*).
- **Caja "Filtros aplicados"** con el periodo y todos los filtros usados.
- **Banda de indicadores**: ingresos cobrados, egresos pagados, entrada y salida
  de dinero y neto (con un solo flujo: comprobantes, lo cobrado o pagado, lo no
  monetario y la entrada o salida de dinero). En la vista Anticipos:
  saldo anterior, recibido/entregado, aplicado y saldo final.
- **Las columnas que un filtro deja con un único valor no se repiten en cada
  fila**: al filtrar por vendedor desaparece la columna *Asesor*; al elegir un
  tercero, la de *Cliente / Proveedor / Empleado*; al elegir un concepto o un
  tipo de documento, esa columna. El estado no va como columna: todo el PDF es de
  vigentes o todo de anulados, según el filtro. Ese dato ya está en el encabezado.
- En las vistas Documento (agrupado y detalle) va la columna **Forma de
  cobro/pago**, igual que en pantalla: con el valor de cada forma en la vista
  agrupada y solo los nombres en la de detalle.
- Con ingresos y egresos juntos, los valores van en **dos columnas, Ingreso y
  Egreso**, para poder sumar cada una; con *Solo ingresos* o *Solo egresos* va
  una sola. En *Por día* / *Por mes* se muestran solo las columnas del flujo
  elegido (y el neto cuando son los dos).
- Al final, la fila **TOTALES** con la suma de cada columna de valores y de
  conteos (en *Forma de cobro/pago* no se suman los comprobantes, porque uno
  cobrado con dos formas se contaría dos veces; sí los pagos).
- Todas las vistas salen en hoja **vertical** (A4), salvo que el administrador
  elija horizontal con **Personalizar**. Las vistas Documento (agrupado
  y detalle) y los movimientos de anticipos usan una letra algo más pequeña para
  que quepan todas las columnas; un texto largo pasa a la línea siguiente dentro de
  su celda. La cabecera de la tabla se repite en cada página y abajo va
  *Página X/Y*.
- El PDF se arma fila por fila, así que sale en segundos aunque traiga miles de
  líneas (1.000 líneas, unos 7 segundos).

## Personalizar las columnas del reporte (para ti o para la empresa)

Todo usuario ve el botón **Personalizar** en el encabezado de la tarjeta de
filtros: con **Solo para mí** oculta columnas para sí mismo (sin poder mostrar lo
que la empresa ocultó). Un administrador (nivel 2 o 3), con **Toda la empresa**,
decide **para todos los usuarios de la empresa** qué
columnas salen en **pantalla**, en el **Excel** y en el **PDF** de cada forma de
ver, y si el PDF sale **vertical u horizontal**. La ventana se abre en la vista
que está elegida en *Ver por* (con *Anticipos* y un cliente o proveedor elegido,
en la vista de sus movimientos); arriba se puede cambiar a otra vista.

- Cada formato conserva sus columnas de siempre y solo se eligen las que se
  ocultan. Una **raya (—)** indica que esa columna no existe en ese formato (por
  ejemplo, *No monetario* de la vista agrupada solo existe en el Excel, y *Estado*
  no va en el PDF).
- Las columnas con **candado** (el número del comprobante, el tercero, la forma,
  la fecha o el mes…) identifican la fila y siempre se muestran.
- **Qué hoja del Excel sigue a qué vista**: la hoja *Ingresos y Egresos* sigue a
  la vista **Documento (agrupado)** y la hoja *Detalle completo* a **Documento
  (detalle)**, sea cual sea la vista elegida al exportar; la hoja de cada resumen
  (por tercero, forma, día, mes, anticipos) sigue a su vista. La hoja *Cobros y
  pagos* no se personaliza.
- En el PDF, el importe con ingresos y egresos juntos sigue yendo en dos columnas
  (Ingreso y Egreso): ocultar *Valor* / *Monto* quita las dos. Las columnas que
  un filtro deja con un único valor se siguen quitando solas.
- Sin personalizar, el reporte sale exactamente como antes. **Restablecer** vuelve
  todas las vistas a sus valores por defecto.

Más detalle en la guía *Personalizar un reporte (para ti o para toda la empresa)*.

## Para qué se usa

Para responder preguntas que ningún otro módulo responde de una vez: cuánto se le
ha pagado en total a un proveedor, cuánto entró por tarjeta el mes pasado, cuánto
cobró cada vendedor, qué movimientos hubo por encima de cierto monto.

## Errores frecuentes

- **Falta un movimiento**: revise las fechas; el reporte usa la fecha del ingreso
  o egreso, no la del documento cobrado o pagado. Si el comprobante está anulado,
  solo aparece con el filtro *Estado* en *Anulados*.
- **Los totales no cuadran con el flujo de caja**: compruebe si tiene filtros
  activos que estén acotando el resultado.
- **Un cliente aparece dos veces el mismo día por el mismo valor**: suele ser el
  ingreso que recibió el anticipo y el que lo aplicó a la factura. Son dos
  comprobantes distintos; el segundo lleva la marca *Anticipo aplicado* y no suma
  en *Entrada de dinero*. Con *Movimientos → Solo monetarios* el segundo no aparece.
- **La entrada de dinero no cuadra con el módulo de Ingresos o Egresos**: esos
  módulos muestran el total de cada comprobante, incluido lo pagado con anticipo u
  otras formas no monetarias. Compárelos con *Ingresos cobrados* / *Egresos
  pagados*, que sí lo incluyen.
- **Una forma que sí mueve dinero sale como no monetaria** (o al revés): revise su
  tipo en *Formas de cobro y pago*. Solo los tipos Anticipo y Otros son no
  monetarios.
- **El saldo de anticipos no cuadra con la ficha del cliente**: revise si la
  empresa está en ambiente de pruebas; el reporte cuenta solo documentos de
  producción.
- **Al elegir un vendedor no aparecen egresos**: es lo esperado; los egresos no
  tienen vendedor.
- **Falta un cobro de un vendedor**: revise que la factura cobrada tenga ese
  vendedor asignado. El reporte toma el vendedor de la factura, no el del cliente.
- **Un ingreso por otros conceptos o un cobro de saldo inicial sale sin asesor**:
  el ingreso no tiene cliente o el cliente no tiene vendedor asignado. Asigne el vendedor en la ficha del
  cliente; el reporte lo toma de ahí al instante.

## Historial de cambios

- **1.19** (12-12-2026) — El botón **Personalizar** lo tiene ahora todo usuario: con *Solo para mí* oculta columnas para sí mismo (sin poder mostrar lo que la empresa ocultó); los administradores eligen además *Toda la empresa*. También se pueden **ocultar filtros** de la tarjeta (un filtro oculto deja de filtrar); ver la guía *Personalizar un reporte*.
- **1.18** — Filtros **Año** y **Mes**: ponen solas las fechas Desde y Hasta (un mes o el año completo). En Tiempo de cobro/pago, la fila de totales lleva los porcentajes por tramo y queda **flotante** al pie de la ventana.
- **1.17** — Nueva forma de ver **Tiempo de cobro/pago**: días desde la emisión de cada factura, recibo, compra o saldo inicial hasta su cobro o pago, con el valor por tramos de días (selector **Tramos**), totales, días promedio por valor y porcentajes, en pantalla, Excel y PDF.
- **1.16** — Botón **Personalizar** (administradores): la empresa elige qué columnas salen en pantalla, Excel y PDF de cada vista y la orientación del PDF. La cabecera de la tabla y los avisos (sin resultados, generando…) ocupan siempre el ancho exacto de las columnas visibles.
- **1.15** — Los botones **Limpiar** y **Mostrar** pasan al pie de la tarjeta de filtros, a la derecha; arriba quedan solo los filtros. El botón «Buscar» pasa a llamarse «Mostrar».
- **1.14** — Columna **Forma de cobro/pago** en las vistas Documento (agrupado y detalle), en pantalla y en el PDF; en la primera hoja del Excel van detalladas (una por renglón, con operación bancaria, cheque y referencia).
- **1.13** — El PDF sale siempre en hoja **vertical**, también en las vistas Documento (agrupado y detalle) y en los movimientos de anticipos, que antes salían en horizontal.
- **1.12** — El panel lateral del detalle muestra completas las descripciones de los documentos, ítems y formas de cobro/pago, en lugar de cortarlas con «…».
- **1.11** — Filtro **Proyecto**: muestra los ingresos y egresos de un proyecto; el PDF y el Excel lo indican en los filtros aplicados.
- **1.10** — Nueva forma de ver **Documento (agrupado)**, que ahora es la vista
  por defecto: una fila por ingreso o
  egreso, como se registró, con sus documentos juntos en una celda, en lugar de
  una fila por cada factura. Funciona también en el PDF (horizontal, columna
  *Documentos*); en el Excel ya era la primera hoja.

- **1.9** — Los **anticipos aplicados ya no se cuentan dos veces**: los
  indicadores separan *Ingresos cobrados / Egresos pagados* (todo, como en los
  módulos), *No monetario* (formas de tipo Anticipo y Otros) y *Entrada / salida
  de dinero*; el **Neto** es de dinero. Las vistas Tercero, Fecha y Mes, el Excel y
  el PDF traen las mismas columnas, y en la vista Documento las líneas pagadas con
  esas formas llevan su marca. Nuevo filtro **Movimientos** (*Todos*, *Solo monetarios*, *Solo no monetarios*), que
  separa el dinero que entró o salió de lo que no movió dinero. Nueva forma de ver **Anticipos (saldos)**:
  saldo anterior, recibido, aplicado y saldo final por cliente y proveedor, o los
  movimientos de uno solo. El **PDF ya no tarda minutos** con muchas líneas (se
  arma fila por fila). Además, el reporte **ya no se carga solo al entrar** ni al
  presionar *Limpiar*: los datos salen al presionar **Buscar**. Los filtros tienen **favoritos** (estrella) y, al hacer clic en una fila, se abre el **detalle del ingreso o egreso** con sus documentos y formas de cobro/pago.
- **1.8** — Los ingresos y egresos **anulados ya no aparecen ni suman** en el
  reporte. El filtro *Estado* ofrece *Vigentes* (por defecto) o *Anulados*; se
  quitó la opción *Todos*, que los mezclaba en los totales.
- **1.7** — El reporte muestra solo documentos de **producción**, aunque la empresa esté configurada en pruebas (ver el artículo *Los reportes solo muestran documentos de producción*).
- **1.6** — **PDF rediseñado** con el formato del Reporte de Ventas: logo del
  establecimiento, título según el flujo y la vista (con el vendedor o tercero
  filtrado debajo), caja de filtros aplicados, indicadores, columnas Ingreso y
  Egreso separadas, fila de **TOTALES** al final y sin repetir en cada fila las
  columnas que un filtro deja fijas (p. ej. *Asesor* al filtrar por vendedor).
  Las vistas resumidas salen en hoja vertical.
- **1.5** — Los **cobros de saldos iniciales** toman como asesor el vendedor
  asignado al cliente del saldo inicial, tanto en el filtro por vendedor como en
  la columna **Asesor**, el PDF y el Excel. Antes salían sin asesor y no entraban
  al filtrar por vendedor.
- **1.4** — Los **ingresos por otros conceptos** (líneas *Otro*) toman como asesor
  el vendedor asignado al cliente, tanto en el filtro por vendedor como en la
  columna **Asesor**, que ahora también se ve en la vista Documento y en el PDF.
  El **Excel** abre con una hoja nueva, *Ingresos y Egresos*, con una fila por
  comprobante: tipo, número, fecha, cliente/proveedor/empleado, valor, detalle
  (el cuerpo del comprobante), observaciones y asesor; la hoja de todas las
  columnas pasa a llamarse *Detalle completo*.
- **1.3** — Nuevo filtro **Vendedor**: muestra los cobros de las facturas y recibos
  de venta de ese vendedor. El **Excel** ahora sale con todo el detalle: filtros y
  totales arriba, hoja *Detalle* con todas las columnas (vendedor, documento
  cobrado o pagado con sus saldos, formas de cobro/pago, cuenta contable, usuario
  que registró…) y hoja *Cobros y pagos* con una fila por cada forma de cobro o
  pago. El PDF muestra los filtros aplicados y sus fechas pasan a día-mes-año con
  guiones. Corregido: elegir *Solo egresos* junto con un cliente daba error en
  lugar de un resultado vacío.
- **1.2** — Al filtrar por forma de pago u operación bancaria, la vista Detalle ya no
  incluye egresos cuya forma de pago fue cambiada (los pagos anteriores quedan
  eliminados lógicamente y no deben cumplir el filtro). Los cheques anulados desde el
  egreso tampoco cuentan: no suman en la vista Por forma ni cumplen los filtros de
  forma de pago y operación bancaria (mismo criterio que el asiento contable y Conciliación
  Bancaria).
- **1.1** — El detalle exportado a Excel/PDF ya no se corta en 5000 filas; el tope
  de 5000 se mantiene solo para la vista en pantalla.
- **1.0** — Versión inicial.
