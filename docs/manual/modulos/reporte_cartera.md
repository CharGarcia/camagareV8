---
titulo: Reporte de Cartera
resumen: Estado de cuenta cronológico de un cliente o proveedor, con saldo corriendo, exportable a PDF/Excel y por correo; y comportamiento de pago (si los clientes nos pagan, o si pagamos a los proveedores, dentro del crédito y en cuántos días).
categoria: Reportes
ruta_modulo: modulos/reporte_cartera
tipo: modulo
visibilidad: todos
etiquetas: cartera, estado de cuenta, filtro por documento, numero de factura, kardex de cliente, kardex de proveedor, saldo, cuentas por cobrar, cuentas por pagar, historial de pagos, historial de cobros, deuda, adeudado, cedula y ruc, cliente duplicado, proveedor duplicado, identificacion repetida, ruc es la cedula mas 001, mismo tercero dos fichas, estado de cuenta partido, acceso total, permiso de ver todos, registros propios, solo mis clientes, solo mis documentos, no veo un cliente, no aparece el proveedor en el buscador, imprimir, impresora, pdf cortado, columnas cortadas en el pdf, no sale el saldo en el pdf, falta el abono en el pdf, pdf se sale de la hoja, numero de documento montado, documento se pasa a la otra columna, recibos en borrador, no salen los recibos, recibos no aparecen, historial de una factura, buscar factura sin cliente, buscar por numero de factura, no se de que cliente es la factura, historial del documento, cobros de una factura, pagos de una compra, notas de credito de una factura, ver todo lo de una factura, seguimiento de factura, reporte lento, se demora, tarda mucho, todos los clientes tarda, personalizar reporte, ocultar columnas, columnas del estado de cuenta, pdf horizontal, logo en el pdf, pdf con logo, estado de cuenta con logo, comportamiento de pago, puntualidad, paga a tiempo, pago a tiempo, dias de atraso, dias de credito, dias en pagar, cuanto se demora en pagar, cliente moroso, morosidad, mal pagador, buen pagador, fecha de pago, fecha de cancelacion, vencimiento, plazo del cliente, pago tardio, historial de pago del cliente, limpiar filtros, borrar filtros, quitar filtros, empezar de nuevo, pago a proveedores, pagamos a tiempo, puntualidad con proveedores, plazo del proveedor, dias de credito compra, vendedor, filtrar por vendedor, cartera por vendedor, cobranza por vendedor, asesor, tramos, antiguedad, 30 60 90 dias, cobrado por tramo, cuanto me pagaron en 30 dias, valores cobrados, porcentaje cobrado, cancelar reporte, detener reporte, se queda cargando, todos los clientes, sin seleccionar cliente, casilla todos, ordenar por atraso, mayor atraso, mas atrasados, documentos mas vencidos, ordenar por saldo, mayor saldo, menor saldo, quien debe mas, ordenar por deuda, una sola lista, lista unica, todos en una tabla, no por separado, barra horizontal, scroll horizontal, mover a los lados, no encuentro la barra, columnas de la derecha, titulos fijos, encabezado fijo, no se ven los titulos, totales flotantes, totales abajo
version: 1.32
orden: 0
estado: activo
---

El Reporte de Cartera muestra, para uno o varios clientes o proveedores, el
historial completo de documentos (facturas, compras, notas de crédito/débito)
y de pagos o cobros, ordenado por fecha con un saldo que se va acumulando —
como el kardex de un producto, pero aplicado a la deuda de un tercero. Al
final se ve cuánto se le adeuda (o se le debe) hasta la fecha.

## Qué es y para qué sirve

Complementa a [Cuentas por Cobrar](cuentas_por_cobrar.md) y
[Cuentas por Pagar](cuentas_por_pagar.md): esos módulos listan **documentos
con saldo pendiente** (una fila por factura/compra); este módulo arma el
**historial cronológico de un tercero puntual** — cada cargo (lo que se le
factura) y cada abono (lo que paga o se le cobra) en el orden en que
ocurrieron, con el saldo corriendo después de cada movimiento. Sirve para
enviarle a un cliente su estado de cuenta, o para revisar con un proveedor en
qué quedó su saldo.

## Cómo se usa

1. Elegir el tipo: **Cliente** o **Proveedor**.
2. Buscar y seleccionar uno o varios (aparecen como chips debajo del
   buscador; se puede quitar cada uno con la X). **Si no se elige a nadie, el
   reporte sale de todos**: en *Estado de cuenta*, todos los que tienen saldo
   pendiente a la fecha de corte; en *Comportamiento de pago*, todos los que
   tienen documentos en el período. En las dos pestañas, sin selección todos
   salen en **una sola lista** con la columna **Cliente** (o **Proveedor**).
3. Ajustar el período con **Mes/Año** (atajo) o con **Fecha Desde/Fecha
   Hasta** directamente. Dejar las fechas vacías trae todo el historial.
4. Opcionalmente, elegir un **Documento**: el buscador (a la derecha del
   cliente/proveedor) lista las facturas, recibos, compras, liquidaciones,
   importaciones y saldos iniciales **del cliente o proveedor ya
   seleccionado**; se puede escribir parte del número (con o sin guiones ni
   ceros). Al elegir uno, el estado de cuenta muestra solo ese documento y
   los abonos que lo cancelan (cobros o pagos, retenciones, notas de
   crédito/débito). Con un documento fijado, **Backspace o Delete** limpia
   el filtro de una vez.
5. Hacer clic en **Mostrar** (abajo a la derecha de la tarjeta de filtros, junto a **Limpiar**). Aparece una tarjeta por cada entidad
   elegida, con su tabla de movimientos y saldo final (sin selección, una sola
   tarjeta con todos; ver *Estado de cuenta sin cliente elegido*). El reporte **solo se
   consulta al presionar Mostrar**: si después se cambia cualquier filtro
   (tipo, cliente, fechas, vendedor o documento), lo que estaba en pantalla se
   retira y hay que volver a presionar **Mostrar**. Para empezar de cero,
   **Limpiar** borra todos los filtros (clientes o proveedores, documento,
   vendedor) y vuelve al mes actual.
   Al bajar por una tabla larga, sus **títulos** quedan pegados debajo de la
   tarjeta de filtros y la fila de **TOTALES** al pie de la ventana, hasta
   llegar al final de esa tabla (igual que en Reporte de Ventas). Vale en las
   dos pestañas.
   Mientras se genera aparece el botón **Cancelar** (en el pie de la tarjeta y
   junto al aviso de carga): detiene la espera para cambiar los filtros sin
   aguardar el resultado. Cambiar un filtro durante la generación también la
   cancela.
6. En el **encabezado de cada tarjeta**, a la derecha, están los botones
   **PDF**, **Excel** y **Correo** de ese cliente o proveedor: exportan o
   envían el estado de cuenta de **esa entidad** con el período y el
   documento filtrados. El modal de correo precarga el email registrado en
   su ficha (se puede cambiar o agregar varios separados por coma).
   Van junto al saldo, con el mismo diseño que en los demás reportes.

## Estado de cuenta sin cliente elegido: una sola lista

Si no eliges ningún cliente (o proveedor), el estado de cuenta sale en **una
sola tabla** con todos los que tienen saldo pendiente, en lugar de una tabla
por cada uno:

- La primera columna dice **Cliente** (o **Proveedor**) y la lista va ordenada
  por nombre, o por saldo con el filtro **Ordenar por** (mayor o menor saldo
  primero).
- Cada uno empieza con su fila **Saldo anterior** (si tiene) y luego sus
  movimientos. La columna **Saldo** corre por cada cliente: no se mezcla con
  el de los demás.
- La fila **TOTALES** suma la deuda generada, los abonos y el saldo de todos.
- **PDF**, **Excel** y **Correo** envían esa misma lista única.

Si eliges uno o varios clientes, cada uno sigue saliendo en su propia tabla.

## Ver el historial completo de un documento

Para saber qué pasó con una factura, un recibo, una compra o un saldo inicial
—cuándo se emitió, todos sus cobros o pagos, sus retenciones y sus notas de
crédito o débito— busque el número en **Documento** y pulse **Mostrar**.

**No hace falta elegir antes el cliente o proveedor.** Con el buscador de
clientes vacío, escriba al menos 3 caracteres del número y el sistema busca en
todos los documentos de la empresa (del tipo elegido: Cliente o Proveedor); cada
resultado muestra a quién pertenece. Al elegir el documento, su cliente o
proveedor queda seleccionado automáticamente. Si ya hay clientes elegidos, la
búsqueda se limita a los documentos de ellos.

- Con un documento elegido **las fechas no cuentan**: se muestra todo su
  historial, aunque la factura sea de un año y los cobros de otro. Por eso
  **Año**, **Mes**, **Fecha Desde** y **Fecha Hasta** quedan bloqueados mientras
  haya un documento fijado.
- El saldo que queda al final es lo que todavía se debe de ese documento
  (cero si ya está cancelado).
- El PDF, el Excel y el correo salen igual: historial completo del documento.
- Para volver al estado de cuenta por fechas, borre el documento con
  **Backspace** o **Delete**; los filtros de fecha se desbloquean.

## Campos del formulario

| Campo | Obligatorio | Qué significa |
|-------|-------------|----------------|
| Tipo | Sí | Cliente o Proveedor. Cambiarlo limpia la selección de entidades (son catálogos distintos). |
| Cliente(s) / Proveedor(es) | No | Uno o varios, por buscador predictivo. **Vacío = todos**: en *Estado de cuenta*, todo cliente/proveedor con saldo pendiente (mayor a cero) a la fecha de corte (Fecha Hasta, o la fecha actual si no se indica); en *Comportamiento de pago*, todos los que tienen documentos en el período. |
| Ordenar por | No | **Nombre** (por defecto), **Mayor saldo** o **Menor saldo**; en *Comportamiento de pago* además **Mayor atraso** y **Menor atraso** (ver *Ordenar por días de atraso*). Ordena a los clientes o proveedores en pantalla, PDF y Excel, en las dos pestañas. En *Estado de cuenta* cuenta el saldo final; en *Comportamiento de pago*, el saldo pendiente de sus documentos. A igual saldo, por nombre. Con orden por nombre y clientes elegidos a mano, salen en el orden en que se eligieron. |
| Vendedor | No | Solo con **Cliente**, en las dos pestañas. Limita el reporte a las facturas y recibos de ese vendedor y a lo que los cancela (cobros, retenciones y notas de crédito). Ver *Filtrar por vendedor*. |
| Tramos | No | Solo en *Comportamiento de pago*: los cortes de días de las columnas *Cobrado* (30 · 60 · 90 por defecto). |
| Mes / Año | No | Atajo que llena Fecha Desde/Hasta con el mes o año elegido. |
| Fecha Desde / Fecha Hasta | No | Rango del estado de cuenta. Vacío en ambos = todo el historial. Si se llena Fecha Desde, el saldo antes de esa fecha se muestra como "Saldo Anterior". |
| Documento | No | Número de un documento del cliente/proveedor seleccionado; sin ninguno elegido busca en toda la empresa y, al elegirlo, selecciona a su dueño. Limita el estado de cuenta a ese documento y a los abonos que lo cancelan, **sin importar las fechas** (historial completo). El número se compara normalizado: `001-001-13`, `001001000000013` y `001-001-000000013` son el mismo documento. |

## Filtrar por vendedor

El filtro **Vendedor** (solo con el tipo *Cliente*) sirve en las dos pestañas:

- **Estado de cuenta**: muestra solo las facturas y recibos de ese vendedor y lo
  que los cancela —sus cobros, retenciones, notas de crédito y notas de
  débito—. El saldo es **lo que el cliente debe de las ventas de ese vendedor**,
  no su saldo total.
- **Comportamiento de pago**: analiza solo las facturas y recibos de ese
  vendedor. Así se ve qué tan bien cobra cada asesor.
- El vendedor es el que quedó **en la factura o el recibo**, no el de la ficha
  del cliente.
- Los **saldos iniciales** no tienen vendedor: con un vendedor elegido quedan
  fuera, igual que sus cobros.
- Si una retención sustenta facturas de varios vendedores, cuenta solo lo
  retenido en las facturas del vendedor elegido.
- Sin cliente elegido, salen solo los clientes que tienen algo de ese vendedor.
- El PDF y el Excel indican el vendedor filtrado.

## Comportamiento de pago: ¿el cliente paga a tiempo? ¿pagamos a tiempo al proveedor?

La pestaña **Comportamiento de pago** (junto a *Estado de cuenta*) muestra, por
cada factura, recibo o saldo inicial de un cliente, **cuándo quedó pagado**, en
**cuántos días** se pagó desde la fecha de la factura y si fue **dentro del
crédito o con atraso**. Sirve para decidir a quién dar más crédito, a quién
cobrarle de contado o a quién llamar primero.

Se usa con los mismos filtros (clientes —vacío = todos—, vendedor, Año/Mes, fechas, documento) y
el botón **Mostrar**. Los filtros se arman y se cambian desde la misma pestaña,
sin volver a *Estado de cuenta*; el botón **Limpiar** los borra todos para
empezar de nuevo. Las fechas eligen **qué facturas se analizan** (por su
fecha de emisión); sus cobros cuentan aunque sean de fechas posteriores. Sin
cliente elegido entran todos los que tienen facturas en el período, deban o no,
en **una sola lista** (ver *Sin cliente elegido: una sola lista*).
Con el tipo **Proveedor** se analiza lo contrario: qué tan puntual es la empresa
al pagar sus compras (ver *Comportamiento de pago de proveedores*, más abajo).

### Vencimiento según

Elige desde qué fecha se mide el atraso (son las mismas tres bases que tiene
Cuentas por Cobrar):

| Opción | La factura vence | Para qué sirve |
|--------|------------------|----------------|
| **Días de crédito de la factura** (por defecto) | Fecha de emisión + los días de crédito guardados en esa factura. El saldo inicial vence en su propia fecha de vencimiento | Medir contra lo que se pactó en cada venta |
| **Plazo del cliente** | Fecha de emisión + el plazo que tiene hoy la ficha del cliente | Medir contra la política de crédito del cliente |
| **Fecha de emisión** | El mismo día de la factura (sin crédito) | Ver los días reales que tardó en pagar desde que se facturó |

### Columnas

| Columna | Qué significa |
|---------|----------------|
| Cliente / Proveedor | Solo en la lista de todos (sin cliente elegido): a quién pertenece el documento |
| Documento / Tipo | Factura, recibo o saldo inicial |
| Emisión | Fecha de la factura |
| Días crédito factura | Días de crédito guardados en el documento |
| Plazo cliente | Plazo configurado en la ficha del cliente |
| Vence | Fecha de vencimiento según la opción elegida |
| Valor / Saldo | Valor del documento y lo que todavía se debe |
| Cobrado 0–30 días, 31–60, 61–90, más de 90 | **Valores** cobrados en cada tramo de días contados **desde la emisión**. Ver *Cobrado por tramo de días* |
| Fecha de cancelación | Fecha del pago con el que la factura quedó en cero |
| Días en pagar | Días entre la emisión y la fecha de cancelación (no depende de *Vencimiento según*) |
| Días prom. por monto | Promedio de días de todos los pagos, pesando cada uno por su valor. Si pagó el 90% al día 5 y el resto al día 60, aquí sale cerca de 10, mientras *Días en pagar* dice 60 |
| Días de atraso | Fecha de cancelación − vencimiento. **Positivo (rojo)** = pagó tarde; **cero o negativo (verde)** = pagó a tiempo (−5 = cinco días antes de vencer). En una factura pendiente ya vencida, los días que lleva vencida a hoy |
| Estado | **Pagó a tiempo**, **Pagó con atraso**, **Pendiente al día** o **Pendiente vencida** |

### Resumen del cliente

En el encabezado de cada cliente (y en la banda del PDF):

- **A tiempo**: porcentaje de las facturas ya pagadas que se pagaron dentro del
  crédito (entre paréntesis, cuántas de cuántas).
- **Prom. días en pagar** y **Prom. atraso**: promedios sobre las facturas ya
  pagadas. Un atraso promedio negativo significa que en promedio paga antes de
  vencer.
- **Atraso máx.**: el mayor atraso con que pagó una factura.
- **Vencido pendiente**: lo que debe de facturas ya vencidas.
- **Cobrado acumulado**: qué porcentaje del valor de sus documentos se cobró
  hasta el final de cada tramo, por ejemplo «30 d: 60% · 60 d: 90% · 90 d: 95%».

La tarjeta de filtros muestra los mismos indicadores para todos los clientes
generados. Cada cliente tiene botones **PDF** y **Excel**; el botón
**Personalizar** también permite elegir las columnas de esta pestaña (estando en
ella).

### Sin cliente elegido: una sola lista

Si no eliges ningún cliente (o proveedor), el reporte sale en **una sola tabla**
con los documentos de todos, en lugar de una tabla por cliente. La primera
columna dice **Cliente** (o **Proveedor**), la lista va ordenada por nombre (o por
saldo, con **Ordenar por**) y,
dentro de cada uno, por fecha de emisión. El encabezado dice «Todos los clientes
(N)», sus indicadores y la fila **TOTALES** se calculan sobre toda la lista, y
los botones **PDF** y **Excel** descargan esa misma lista única.

Si eliges uno o varios clientes, cada uno sigue saliendo en su propia tabla con
su propio resumen.

### Ordenar por días de atraso

En esta pestaña, **Ordenar por** tiene dos opciones más:

- **Mayor atraso**: primero los documentos con más días de atraso (los pagados
  más tarde y los pendientes vencidos hace más tiempo).
- **Menor atraso**: al revés; los pagados antes de vencer (atraso negativo)
  quedan arriba.

En la lista única (sin cliente elegido) se ordenan **los documentos**, sin
importar de qué cliente son. Con clientes elegidos, cada tabla ordena sus
documentos y las tablas van según el mayor (o menor) atraso de cada cliente.
Los documentos sin atraso (pendientes que todavía no vencen) siempre quedan al
final. El PDF y el Excel salen en el mismo orden. En *Estado de cuenta* estas
opciones no aparecen.

### Cómo se calcula

- Cuenta como pago todo lo que rebaja la factura en el estado de cuenta:
  **cobros**, **retenciones** y **notas de crédito**, cada uno con su fecha.
- La **fecha de cancelación** es la del pago con el que lo abonado llega al
  valor de la factura. Si se pagó por partes, cuenta el último pago.
- Una factura que se anuló con una nota de crédito por el total cuenta como
  pagada en la fecha de la nota.
- Las notas de débito no se suman a la factura en esta pestaña.
- Igual que el resto del reporte, solo entran documentos de **producción**.

### Cobrado por tramo de días

Además de los días, la pestaña muestra **cuánto dinero** entró en cada tramo:

- El selector **Tramos** elige los cortes: 30·60·90 (por defecto),
  15·30·60·90, 30·60·90·120, 15·30·45·60·90 o 30·60·90·180·360 días.
  Son los mismos que la vista *Por antigüedad* de Cuentas por Cobrar.
- Con 30·60·90 salen cuatro columnas: *Cobrado 0–30 días*, *31–60*, *61–90*
  y *más de 90*.
- Cada pago (cobro, retención o nota de crédito) cae en el tramo según los
  **días desde la emisión** hasta su fecha. Si una factura se pagó por partes,
  cada parte va a su tramo. Ejemplo: una factura de 100 cobrada 60 al día 10 y
  40 al día 40 pone 60 en *0–30* y 40 en *31–60*.
- Los tramos se cuentan siempre desde la emisión; *Vencimiento según* no los
  cambia.
- Se cuenta hasta el valor del documento; lo cobrado de más no entra.
- Lo que falta cobrar queda en *Saldo*.
- La fila **TOTALES** suma cada tramo.
- **Personalizar** las muestra u oculta como un solo grupo
  (*Cobrado por tramo de días*), en pantalla, Excel y PDF.
- Con proveedores las columnas dicen **Pagado** en lugar de *Cobrado*.

### Comportamiento de pago de proveedores

Con el **Tipo: Proveedor** la pestaña funciona igual, pero mide si **la empresa**
le paga a tiempo a cada proveedor. Sirve para cuidar la relación con los
proveedores y negociar mejores plazos.

- **Documentos analizados**: compras (facturas, notas de venta y demás
  comprobantes que generan deuda), liquidaciones de compra, facturas del
  proveedor del exterior y saldos iniciales de Cuentas por Pagar.
- **Qué cuenta como pago**: los **pagos** (egresos), las **retenciones** de la
  compra o liquidación y las **notas de crédito** que el mismo proveedor emitió a
  esa compra. Una liquidación marcada como pagada en el sistema anterior cuenta
  como pagada en su propia fecha.
- **Vencimiento según** cambia sus rótulos:
  - **Días de crédito del documento**: los mismos de Cuentas por Pagar. Es el
    plazo de la forma de pago registrada en la compra o liquidación (un mes = 30
    días, un año = 365) o el plazo de la factura del exterior. Sin plazo, vence
    el día de emisión.
  - **Plazo del proveedor**: el plazo de la ficha del proveedor.
  - **Fecha de emisión**: sin crédito.
- Las columnas se llaman *Días crédito compra* y *Plazo proveedor*. Las demás
  significan lo mismo que con clientes.

## Personalizar las columnas del estado de cuenta

Un administrador (niveles 2 y 3) puede decidir, para **toda la empresa**, qué
columnas lleva el estado de cuenta en **pantalla**, en el **Excel** y en el
**PDF**, y si el PDF sale vertical u horizontal. Se hace con el botón
**Personalizar**, arriba a la derecha de la tarjeta de filtros, en **Toda la
empresa**. Cualquier usuario puede además ocultar columnas solo para sí mismo con
**Solo para mí**, pero no volver a mostrar lo que el administrador ocultó.

- Columnas disponibles: **Fecha**, **Tipo**, **Documento**, **Detalle**,
  **Deuda Generada**, **Abono** y **Saldo**. *Documento* identifica la fila y
  no se puede ocultar.
- Cada medio se elige por separado: por ejemplo, todo en pantalla y el PDF sin
  la columna *Tipo*.
- Al ocultar un importe, su total deja de salir en la fila **TOTALES**. Si se
  oculta **Saldo**, el saldo anterior se muestra junto a su etiqueta
  (*Saldo Anterior: 150.00*). El saldo final sigue visible en el encabezado de
  la tarjeta y en los indicadores del PDF.
- Lo que se envía **por correo** (PDF y Excel adjuntos) usa la misma
  configuración.
- Sin personalizar, el reporte muestra las siete columnas y el PDF sale
  vertical, como siempre.

Detalle del botón en la guía [Personalizar un reporte (para ti o para toda la
empresa)](../guias/personalizar-reportes.md).

## Cómo sale el PDF

El PDF del estado de cuenta tiene el mismo formato que los demás reportes del
sistema: encabezado con el **logo** de la empresa, su nombre, el título
*Estado de Cuenta* y el nombre del cliente o proveedor; un recuadro con la
identificación, el período y el documento filtrado; una banda con **Saldo
Anterior**, **Deuda Generada**, **Abonos** y **Saldo**; el listado de
movimientos y la fila de totales. Cada cliente o proveedor empieza en hoja
nueva y las hojas van numeradas al pie. El logo es el del establecimiento (o,
si no tiene, el del primer punto de emisión que tenga uno); sin logo cargado el
encabezado sale centrado.

## Permisos

Es un reporte de solo lectura: aplica el permiso **Ver** (`r`) y, además, el de
**Acceso total**:

- **Con acceso total** (o siendo superadministrador): se puede consultar el
  estado de cuenta de cualquier cliente o proveedor de la empresa.
- **Sin acceso total**: solo aparecen los clientes y proveedores **con los que
  ese usuario trabajó**, es decir, aquellos que tienen al menos un documento
  registrado por él (factura, recibo, compra, liquidación, importación o saldo
  inicial). Los demás no salen en el buscador ni en el reporte sin selección (todos), ni en el
  PDF, el Excel o el correo.
- El estado de cuenta que se abre sale **completo**, con todos los movimientos
  del tercero, aunque los haya registrado otra persona. Es su saldo real: debe
  cuadrar con Cuentas por Cobrar / por Pagar y es lo que se le envía por correo.
  Recortarlo a "lo que yo registré" mostraría un saldo que no existe.

El permiso se administra en *Configuración → Permisos por módulo*.

## Reglas de negocio

- **Deuda Generada** (llamada "Cargo" internamente; aumenta lo que la entidad debe): facturas de venta, recibos de
  venta, notas de débito emitidas y el saldo inicial de CxC (del lado
  cliente); facturas de compra, liquidaciones de compra, facturas de
  proveedor del exterior, notas de débito recibidas y el saldo inicial de CxP
  (del lado proveedor).
- **Abonos** (disminuyen la deuda): cobros, retenciones y notas de crédito
  emitidas (cliente); pagos, retenciones y notas de crédito recibidas
  (proveedor). Las notas de crédito/débito **recibidas** de un proveedor no
  tienen tabla propia — son filas de `compras_cabecera` distinguidas por
  `tipo_comprobante` (`04` NC, `05` ND).
- Se excluyen documentos anulados, en borrador o (en el caso de recibos de
  venta) ya facturados — el mismo criterio que usan Cuentas por Cobrar y
  Cuentas por Pagar. Excepción: el **recibo de venta** se guarda como *borrador* y solo pasa a
  *emitido* al quedar pagado, así que el recibo en borrador
  **sí** es deuda generada; solo se excluye si está anulado o facturado.
- **A quién se atribuye cada abono**: al cliente o proveedor **del documento
  que cancela**, no al que quedó escrito en el propio abono. Un cobro se
  atribuye al cliente de la factura, recibo o saldo inicial que cobra; una
  retención de venta, al cliente de la venta a la que aplica (por su enlace
  directo o por el número de documento sustento); una nota de crédito o
  débito, al cliente de la factura que modifica. Del lado proveedor, un pago
  se atribuye al proveedor de la compra, liquidación, importación o saldo
  inicial que paga, y una retención al de la compra o liquidación retenida.
  Solo si el abono no tiene documento enlazado se usa el tercero indicado en
  el abono. Es el mismo enlace que usan Cuentas por Cobrar y Cuentas por
  Pagar, así los saldos cuadran entre los tres módulos.
- **Cobros y pagos a saldos iniciales** cuentan como abono (antes solo se
  restaban los cobros a facturas y recibos, y el saldo inicial quedaba
  siempre como deuda completa).
- **Ambiente**: solo entran los documentos del ambiente actual de la
  empresa (producción o pruebas), igual que Cuentas por Cobrar / Pagar. Un
  abono cuyo documento sea de otro ambiente tampoco se muestra, para no
  restar algo cuyo cargo no está en el estado de cuenta.
- En un mismo día, los cargos se listan antes que los abonos, así el saldo
  corriente no se ve negativo entre una factura y su cobro del mismo día.
- El **saldo corriente** de cada movimiento es el saldo anterior más el
  cargo o menos el abono, en orden cronológico. Si se filtra por Fecha Desde,
  el saldo de arranque ("Saldo Anterior") es la suma de todo lo ocurrido
  antes de esa fecha, para que el saldo corriente del rango visible sea
  correcto aunque no se vea el historial completo.
- Con varias entidades seleccionadas, cada una se calcula y se muestra por
  separado (no se mezclan saldos entre clientes/proveedores distintos); las
  tarjetas de KPI superiores sí suman los totales de todas las entidades
  incluidas.
- **Sin selección (todos)**: la lista de entidades con saldo pendiente se calcula con una
  sola consulta agregada (no una por cliente/proveedor), así que no es más
  lenta cuantos más clientes tenga la empresa. Solo entran los que tienen
  saldo mayor a cero a la fecha de corte — un cliente sin movimientos, o que
  ya pagó todo, no aparece.

## Un mismo cliente o proveedor con cédula y con RUC

Cuando el mismo contribuyente está cargado **dos veces** —una ficha con la
**cédula** (10 dígitos) y otra con el **RUC** (13 dígitos), que en las personas
naturales es esa cédula seguida de **001**, por ejemplo `1717136574` y
`1717136574001`— el reporte lo trata como **una sola persona**:

- El buscador muestra **una entrada**, se escriba la cédula o el RUC.
- El estado de cuenta sale **completo en una sola sección**: incluye los
  documentos y los abonos de las dos fichas, y el saldo final es el real. Antes
  salían dos secciones, cada una con la mitad de los movimientos.
- Sin cliente o proveedor elegido (todos), el contribuyente aparece **una vez**, no dos.
- El buscador de **Documento** también mira las dos fichas, así que encuentra la
  factura aunque se haya emitido con la otra identificación.
- El PDF, el Excel y el correo del estado de cuenta salen con ese mismo detalle
  unificado.

Si elige a mano las dos fichas del mismo contribuyente, se genera **un solo**
estado de cuenta, no el mismo repetido.

Solo se cruzan la cédula y su RUC terminado en 001. Un RUC de sucursal (…002),
el consumidor final (`9999999999999`) o un pasaporte se comportan como siempre.

## Integraciones con otros módulos

Lee de Facturación, Recibos de Venta, Notas de Crédito/Débito, Compras,
Liquidaciones de Compra, Importaciones, Ingresos, Egresos, Retenciones de
venta y de compra, y Saldos Iniciales. No escribe en ninguna de esas tablas —
es puramente de lectura.

## Errores frecuentes

- **"Seleccione al menos un Cliente/Proveedor..."**: no se puede generar,
  exportar ni enviar el reporte sin al menos una entidad seleccionada.
- **Un cliente con recibos sale con saldo a favor que no tiene**: hasta la versión
  1.10 el recibo en *borrador* no entraba como deuda, pero su cobro sí entraba como
  abono. Corregido en la 1.11.
- **El saldo no cuadra con Cuentas por Cobrar**: revisar el rango de fechas —
  si hay Fecha Desde, el saldo mostrado parte de "Saldo Anterior" (todo lo
  anterior a esa fecha), no de cero.

## Qué comprobantes de compra cuentan como deuda

En la cartera de proveedores entra como **cargo** todo comprobante de compra que
genera una obligación con el proveedor: la factura, la **nota de venta**, la
liquidación de compra, los documentos de instituciones financieras, las
planillas de servicios básicos y los demás tipos autorizados por el SRI. Solo
quedan fuera las notas de crédito (que son abono), las notas de débito (que se
suman a la factura que modifican), las guías de remisión y los comprobantes de
retención. La columna *Detalle* indica el tipo de cada documento. Es el mismo
criterio que usa Cuentas por Pagar y que el asiento contable de la compra, así
que los tres deben coincidir.

## Historial de cambios

- **1.32** (21-12-2026) — En el estado de cuenta y la puntualidad, un **saldo inicial** cuya factura real (de producción, mismo cliente y número) existe ya no se suma como cargo: el cargo es la factura. Un cobro registrado contra ese saldo inicial sigue como abono y deja ver el saldo a favor si se cobró dos veces.
- **1.31** (12-12-2026) — El botón **Personalizar** lo tiene ahora todo usuario: con *Solo para mí* oculta columnas para sí mismo (sin poder mostrar lo que la empresa ocultó); los administradores eligen además *Toda la empresa*. También se pueden **ocultar filtros** de la tarjeta (un filtro oculto deja de filtrar); ver la guía *Personalizar un reporte*.
- **1.30** — Corregido el lado **proveedor** (estado de cuenta y puntualidad de pago): las compras con **valores de terceros** (planillas de luz y agua: bomberos, tasa de basura) entraban sin esos valores, por lo que el saldo salía por debajo del real o negativo después de pagarlas, y las **facturas del proveedor del exterior** de pruebas se contaban como deuda. Ahora cuadra con **Cuentas por Pagar**.
- **1.29** — Si la tabla es más ancha que la pantalla, la **barra para moverse a los lados** queda pegada al borde inferior de la ventana mientras bajas: ya no hay que bajar hasta el final de la lista para encontrarla. Los totales flotantes se apoyan encima de ella. En celular y tablet no aparece (la tabla se desliza con el dedo).
- **1.28** — **Ordenar por** suma *Mayor atraso* y *Menor atraso* en *Comportamiento de pago*: ordena los documentos por días de atraso, en pantalla, PDF y Excel.
- **1.27** — Nuevo filtro **Ordenar por**: Nombre, Mayor saldo o Menor saldo, en las dos pestañas. El PDF y el Excel salen en el mismo orden e indican el orden elegido.
- **1.26** — En *Estado de cuenta*, sin cliente o proveedor elegido el reporte sale en **una sola lista** con la columna **Cliente/Proveedor**, la fila *Saldo anterior* de cada uno y una sola fila de TOTALES, en pantalla, PDF, Excel y correo. Con clientes elegidos sigue saliendo una tabla por cliente.
- **1.25** — En *Comportamiento de pago*, sin cliente o proveedor elegido el reporte sale en **una sola lista** con la columna **Cliente/Proveedor**, en pantalla, PDF y Excel, con un solo resumen y una sola fila de TOTALES. Con clientes elegidos sigue saliendo una tabla por cliente.
- **1.24** — Al bajar por la pantalla, los **títulos de las columnas** quedan fijos debajo de la tarjeta de filtros y los **TOTALES** al pie de la ventana, en *Estado de cuenta* y en *Comportamiento de pago*, como en Reporte de Ventas.
- **1.23** — Se retira la casilla **Todos**: sin cliente o proveedor elegido el reporte sale de todos, en las dos pestañas (estado de cuenta: los que tienen saldo; comportamiento de pago: los que tienen documentos en el período). Botón **Cancelar** para detener la generación en curso.
- **1.22** — Filtro **Vendedor** en *Estado de cuenta* y *Comportamiento de pago* (solo clientes): las facturas y recibos de ese vendedor con lo que los cancela. En *Comportamiento de pago*, selector **Tramos** (30·60·90 y otros) y columnas con los **valores cobrados en cada tramo de días** desde la emisión, con su total y el porcentaje acumulado cobrado por cliente. Secciones nuevas *Filtrar por vendedor* y *Cobrado por tramo de días*.
- **1.21** — Los botones **Limpiar** y **Mostrar** pasan al pie de la tarjeta de filtros, a la derecha; arriba quedan solo los filtros. El botón «Generar» pasa a llamarse «Mostrar».
- **1.20** — **Comportamiento de pago** también para **proveedores** (Tipo: Proveedor): por cada compra, liquidación, factura del exterior o saldo inicial muestra cuándo se terminó de pagar, en cuántos días y si fue dentro del plazo de la forma de pago, del plazo del proveedor o desde la emisión. El nombre del cliente o proveedor elegido se muestra en un recuadro claro (antes se veía azul y oscuro). Nueva sección *Comportamiento de pago de proveedores*.
- **1.19** — Botón **Limpiar** junto a **Generar**: borra de una vez los clientes o proveedores elegidos, el documento y *Todos*, vuelve al mes actual y, en *Comportamiento de pago*, deja *Vencimiento según* en los días de crédito de la factura. Funciona en las dos pestañas sin cambiar de pestaña.
- **1.18** — Nueva pestaña **Comportamiento de pago**: por cada factura, recibo o saldo inicial del cliente muestra la fecha en que quedó pagado, los días que tardó en pagarse desde la emisión y los días de atraso respecto a su vencimiento, con el selector **Vencimiento según** (días de crédito de la factura, plazo del cliente o fecha de emisión). Resumen por cliente (% pagado a tiempo, promedios, atraso máximo, vencido pendiente), PDF y Excel. Nueva sección *Comportamiento de pago*.
- **1.17** — El **Documento** se puede buscar **sin elegir antes el cliente o proveedor**: con al menos 3 caracteres del número busca en toda la empresa y, al elegirlo, deja seleccionado a su dueño (si estaba marcado *Todos*, se desmarca). Quien no tiene acceso total solo encuentra documentos de los clientes o proveedores con los que trabajó.
- **1.16** — Con un **Documento** elegido se muestra su **historial completo**: el documento y todos sus cobros o pagos, retenciones y notas de crédito/débito, sin importar el rango de fechas (antes las fechas recortaban el historial). Los filtros de fecha se bloquean mientras hay un documento fijado. Aplica también al PDF, el Excel y el correo. Nueva sección *Ver el historial completo de un documento*.
- **1.15** — **El reporte es mucho más rápido**, sobre todo con varios clientes o proveedores y con la opción *Todos*. Antes se hacían dos consultas completas por cada cliente o proveedor (movimientos y saldo anterior); ahora una sola consulta trae los movimientos y el saldo anterior de todos los seleccionados. Los resultados no cambian. También se generan más rápido el PDF, el Excel y el correo.
- **1.14** — El estado de cuenta ya no se genera solo al elegir un cliente o cambiar un filtro: se muestra únicamente al presionar **Generar**. Al cambiar un filtro se retira lo que había en pantalla. El PDF y el Excel responden sus errores con un aviso claro (por ejemplo, cuando no hay cliente seleccionado).
- **1.13** — Botón **Personalizar** (administradores): la empresa elige qué columnas del estado de cuenta se ven en pantalla, Excel y PDF y la orientación del PDF; aplica también a lo que se envía por correo. El **PDF** adopta el formato común de los reportes: logo de la empresa, recuadro de datos, banda de indicadores y totales. Los botones **PDF / Excel / Correo** de cada estado de cuenta pasan a la derecha del encabezado, con texto e ícono como en los demás reportes. Sin personalizar, las columnas son las de siempre.
- **1.12** — El reporte muestra solo documentos de **producción**, aunque la empresa esté configurada en pruebas (ver el artículo *Los reportes solo muestran documentos de producción*).
- **1.11** — **Corrección: los Recibos de Venta no entraban como deuda generada**
  (se descartaban los recibos en *borrador*, que es el estado normal de un recibo
  creado en el sistema), pero sus cobros sí se restaban como abono: el cliente
  quedaba con un saldo a favor que no existía. Ahora el recibo cuenta salvo que esté
  anulado o facturado, igual que en Cuentas por Cobrar.
- **1.10** — PDF del estado de cuenta: con un **detalle largo** (p. ej. un cobro con banco,
  cuenta y referencia) la tabla se salía de la hoja y las columnas **Deuda Generada**, **Abono**
  y **Saldo** quedaban cortadas. Ahora cada columna tiene un ancho fijo: el detalle y los números
  de documento largos se parten en varias líneas dentro de su celda. Cada cliente o proveedor
  sigue empezando en hoja nueva, y las hojas llevan numeración al pie.

- **1.9** — El botón **PDF** del estado de cuenta de cada cliente o proveedor pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **1.8** — El reporte respeta el permiso de **Acceso total**: quien no lo tiene
  solo consulta el estado de cuenta de los clientes y proveedores con los que él
  trabajó (los que tienen al menos un documento suyo), en pantalla, en el PDF,
  en el Excel y en el correo. El estado de cuenta en sí sigue saliendo completo,
  con todos los movimientos del tercero. Sección *Permisos* reescrita.
- **1.7** — Un mismo cliente o proveedor cargado **dos veces** —con la cédula y con el RUC,
  que es esa cédula + `001`— deja de salir en dos estados de cuenta con la mitad
  de los movimientos cada uno: ahora es **una sola sección** con todo su
  movimiento y el saldo real, tanto en pantalla como en el PDF, el Excel y el
  correo. Con *Todos* marcado aparece una vez. Nueva sección *Un mismo cliente o
  proveedor con cédula y con RUC*.
- **1.6** — El estado de cuenta de **clientes** es mucho más rápido. Las notas de
  crédito/débito y las retenciones que no apuntan a una factura se enlazan por el
  número del documento, y ese número se recalculaba para todas las facturas una vez
  por cada nota o retención: el tiempo crecía como facturas × documentos. Ahora se
  calcula una sola vez por consulta; con 20.000 facturas y 2.000 retenciones esa
  parte pasó de unos 83 segundos a menos de un segundo. Los resultados no cambian.
- **1.5** — La cartera de proveedores incluye todos los comprobantes de compra que generan deuda (notas de venta, documentos financieros, planillas, etc.), no solo la factura, y las liquidaciones de compra ya contabilizadas. Las compras anuladas o rechazadas quedan fuera. Antes esos documentos tenían asiento de cuenta por pagar pero no aparecían en el reporte.
- **1.4** — Nuevo filtro **Documento**: buscador de los documentos del
  cliente/proveedor seleccionado; al elegir uno, el estado de cuenta se
  limita a ese documento y a sus abonos (cobros/pagos, retenciones, notas).
  Los botones **PDF / Excel / Correo** pasan al encabezado de cada estado de
  cuenta, antes del nombre del cliente o proveedor, y actúan sobre esa
  entidad; el correo precarga el email de su ficha.
- **1.3** — Corrección del cálculo de saldos: los abonos (cobros/pagos,
  retenciones, notas de crédito) se atribuyen ahora al tercero del documento
  que cancelan, igual que Cuentas por Cobrar / Pagar, en vez de filtrarse
  solo por el cliente/proveedor escrito en el abono. Se incorporan los
  cobros y pagos a **saldos iniciales**, que antes nunca se restaban. Se
  respeta el ambiente actual de la empresa en cargos y abonos, se excluyen
  las líneas de egreso eliminadas y las retenciones de compra en estado
  "anulada". La opción **Todos** usa exactamente las mismas reglas que el
  estado de cuenta individual.
- **1.2** — La columna "Cargo" se renombró a "Deuda Generada" en pantalla,
  PDF, Excel y correo (el nombre interno `CARGO`/`total_cargos` no cambió).
- **1.1** — Fecha Desde/Hasta se calculan por defecto desde Mes/Año (mes
  actual preseleccionado) en vez de fijarse aparte. Se agregó la opción
  **Todos**, que incluye automáticamente a los clientes/proveedores con
  saldo pendiente sin tener que buscarlos uno por uno.
- **1.0** — Versión inicial: estado de cuenta de cliente/proveedor con
  filtros de entidad (multi-selección) y fecha/mes/año, export a PDF/Excel y
  envío por correo.
