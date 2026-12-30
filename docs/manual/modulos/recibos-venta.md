---
titulo: Recibos de venta
resumen: Documento de venta interno, con o sin impuestos, que no se envía al SRI.
categoria: Ventas
ruta_modulo: modulos/recibo-venta
tipo: modulo
visibilidad: todos
etiquetas: personalizar recibo, color del recibo, diseño del recibo, quitar columna subsidio, saldo, stock, existencias, saldo en la linea, no se ve el saldo, saldo con lector, lector de codigo de barras, escaner, pistola lectora, no sale la descripcion, recibo de venta, recibos, buscar recibos, buscador, filtros, filtrar recibos, buscar por cliente, buscar por producto, estado de pago, saldo pendiente, nota de venta, venta sin factura, documento interno, sin impuestos, numeracion por fecha, numero con el año, reiniciar numeracion, reinicio anual, reinicio mensual, correlativo por año, correlativo por mes, modo de numeracion, secuenciales no configurados, secuencial cargando, no sale el numero del recibo, sin serie, lote, vencimiento, caducidad, fecha de vencimiento, lote y vencimiento, ancho de columna, agrandar columna, ensanchar, codigo cortado, descripcion cortada, no se ve la descripcion completa, redimensionar, precio con impuestos, precio con iva, sale en cero, tipo de identificacion, tipo de documento del cliente, ruc o cedula, es ruc o cedula, cedula o pasaporte, consumidor final, no se cual identificacion tiene el cliente, buscador de clientes, buscar cliente, elegir cliente, datos del cliente, imprimir, impresora, estado del recibo, borrador, emitido, recibo pagado sigue en borrador, no cambia a emitido, recibo sin asiento, asiento del recibo, cuando se emite, no puedo modificar el recibo, no aparece actualizar, editar recibo emitido, corregir recibo, iva del listado, iva diferente, iva no coincide, iva con descuento, columna iva, pdf en dos hojas, segunda hoja casi vacia, totales en otra pagina, el pdf corta la pagina, hoja de mas, stock descontado dos veces, generar factura desde recibo, generar recibo desde factura, no se pudo eliminar la factura borrador, abono, abonos, cobro parcial, registrar cobro, cobro duplicado, se cobro todo el saldo, factura pagada sola, cobro al autorizar, categoria del producto, marca del producto, ver marca, ver categoria, informacion del producto, ficha del producto, codigo de barras, ubicacion del producto, donde esta el producto, icono i, pasar el mouse, de donde sale el valor del asiento, desglose del asiento, a que corresponde cada valor, que lineas forman la cuenta, cambiar la descripcion del producto en el recibo, editar descripcion, modificar descripcion del item, recibo migrado, asiento migrado, corregir asiento migrado, no deja modificar el asiento, vista previa del asiento
version: 1.47
orden: 35
estado: activo
---

El **recibo de venta** es un documento de venta interno: sirve para respaldar una
entrega y su cobro **sin emitir un comprobante electrónico**. No se envía al SRI.

Funciona como una factura en todo lo demás: descuenta inventario, registra el
cobro y genera su asiento contable.

## Con o sin impuestos

El recibo tiene un interruptor para emitirlo **con o sin impuestos**. Al
cambiarlo, los totales se recalculan al momento.

Es la diferencia principal con la factura, que siempre sigue las reglas
tributarias. Elija según lo que respalde el documento.

## Cómo se emite

1. Pulse **Nuevo**.
2. Elija el cliente.
3. Añada los productos.
4. Decida si lleva impuestos.
5. Registre el cobro.
6. Guarde.

### Tipo de identificación del cliente

Al escribir en el buscador de clientes, cada resultado muestra a la derecha la
**identificación** y, justo después, el **tipo de identificación** (*Ruc*,
*Cedula*, *Pasaporte*, *Venta a consumidor final*, *Identificación del exterior*).
Así se distingue de un vistazo un RUC de una cédula antes de elegir, sin abrir la
ficha del cliente.

Una vez elegido el cliente, el tipo se mantiene visible en la línea de datos que
aparece bajo el buscador, después de la identificación, junto a la dirección y el
correo. Lo mismo al abrir un recibo ya guardado.

El tipo es el que tenga registrado el cliente en su ficha; si no tiene ninguno,
no se muestra nada (no aparece una etiqueta vacía).

### Lote y fecha de vencimiento

En los productos que manejan lote, la columna **Vencimiento** depende del lote
elegido: mientras no se elija lote se listan todas las fechas disponibles del
producto en esa bodega, y al elegir uno la lista queda **acotada a la fecha de ese
lote**. Así no puede quedar registrada una combinación lote/vencimiento que no
exista en bodega. También funciona al revés: elegir la fecha selecciona su lote.
Para volver a ver todas las fechas, devuelva el lote a *Lote...*.

**Cuando el establecimiento no exige lote**, el sistema elige uno solo al descontar:
toma el **lote real que vence primero** y solo usa el grupo *sin lote* si el producto no
tiene ningún lote en esa bodega. Y si no se eligió vencimiento, la línea queda **sin
vencimiento**: ya no se guarda la fecha del día. Es el mismo criterio de la factura de
venta.

Al **abrir un recibo ya guardado**, la línea muestra el lote y el vencimiento **con
los que se emitió**, aunque el inventario haya cambiado desde entonces.

### Saldo en la línea del recibo

Al elegir un producto, su **Saldo** en la bodega de la cabecera queda visible debajo de
la descripción (verde si hay existencias, rojo si es cero o negativo), también cuando se
usa el **lector de código de barras**, que elige el producto al instante sin que
alcance a verse la lista del buscador.

- Solo en productos inventariables y si la empresa tiene **"La facturación afecta al
  inventario"** (Empresa → Facturación). Los servicios y los ítems libres no lo muestran.
- Al **reabrir un borrador** cada línea vuelve a mostrar su saldo, sin contar lo que ya
  tomó ese mismo recibo; al cambiar la **bodega**, pasa a ser el de la nueva bodega.
- Si la línea tiene lote, el saldo es el del lote elegido; la unidad es la de la línea.
- En un recibo emitido no se muestra. Es el mismo comportamiento de la factura de venta.

### Ver el código y la descripción completos

En la tabla de productos del recibo:

- La **descripción** crece en alto con su texto, así que se lee completa sin
  desplazarse dentro del campo. Si es muy larga (más de unas diez líneas), el
  campo muestra una barra para desplazarse.
- Las columnas **Código** y **Descripción** se pueden ensanchar o estrechar:
  - **Arrastrando** el borde derecho de su encabezado.
  - Con **doble clic** en ese mismo borde, la columna se ajusta sola al texto más
    largo del recibo (la descripción, hasta un máximo; lo que no quepa baja a
    otra línea).
- Las columnas **Precios** y **Medida** solo aparecen cuando algún producto del
  recibo tiene listas de precios adicionales o unidades de medida; si ninguno las
  usa, se ocultan y la descripción ocupa ese espacio (igual que en Facturas de venta).

El ancho que elija se **guarda para su usuario** y se mantiene en los siguientes
recibos, sin afectar a los demás usuarios, a las columnas del listado ni a los
anchos que tenga en Facturas de Venta (cada módulo guarda los suyos). Si al
ensanchar ya no cabe toda la tabla, aparece una barra para desplazarse a los lados
en lugar de achicar Cantidad, Precio o IVA.

### Modificar la descripción de un producto en el recibo

Si en **Empresa → Facturación** está encendido **¿Se puede editar la descripción de un producto o servicio en la factura?** (viene apagado), después de elegir un producto o servicio puede escribir sobre su **Descripción** para cambiarla, igual que en [Facturas de Venta](modulos/factura-venta):

- Al **guardar**, la descripción nueva queda en este documento **y también en el catálogo de Productos**: ese mismo **código** pasa a llamarse así de ahora en adelante. Los documentos ya emitidos conservan la descripción con la que se guardaron.
- Si ya existe **otro producto con ese mismo nombre**, el guardado se rechaza con *No se puede cambiar la descripción…*: use otra descripción o elija ese producto. Máximo 300 caracteres.
- El cambio en el catálogo queda registrado en la auditoría del sistema (quién y cuándo).
- Con un producto ya elegido, la Descripción deja de buscar: para cambiar de producto use la columna **Código** o elimine la línea.
- Si deja la descripción en blanco, vuelve el nombre del catálogo.
- También funciona al revés: si primero escribe la descripción y después pone en **Código** el de un producto que ya existe, la línea queda con ese producto y **conserva la descripción escrita**. Ya no sale *El código … ya existe en el catálogo de productos*.
- Con la opción **apagada**, lo que escriba sobre un producto ya elegido es solo una búsqueda: si sale del campo sin elegir otro producto, vuelve la descripción original (no aplica si la empresa permite registros libres).

### Ficha del producto en cada línea (ícono ⓘ)

Cada línea con un producto del catálogo muestra un **ícono ⓘ** en la esquina superior
derecha de la descripción. Al **pasar el puntero** encima (o al **tocarlo** en celular o
tablet) se abre una tarjeta con:

- **Categoría** y **marca** del producto.
- **Código**, **código auxiliar** y **código de barras**.
- **Unidad base** del producto.
- **Precio base** del catálogo (el precio actual del producto, sin IVA; puede ser distinto
  del precio puesto en la línea).
- **Ubicación** en bodega (la que se registró en el módulo Productos).
- **Saldo en la bodega**, cuando el recibo afecta al inventario.
- Si es **bien** o **servicio**.

Sirve para confirmar que se eligió el producto correcto. La tarjeta se cierra al sacar
el puntero, al tocar fuera o con **Esc**. Los datos salen del **catálogo actual** del
producto (no de cuando se guardó el recibo); los ítems **libres** no tienen ícono y la
tarjeta no muestra el costo. Funciona igual que en Facturas de Venta.

### Servicios libres: largo máximo del concepto

Con **Permitir ingreso de registros libremente (solo servicios)** activo en *Empresa →
Facturación*, un concepto escrito a mano se puede registrar como **servicio libre**, que se
crea en Productos al guardar el recibo. Su nombre admite **hasta 300 caracteres**.

- Si el texto pasa de 300, la opción de la lista se ve **en rojo** con cuántos caracteres
  tiene, y al elegirla (o al salir del campo) aparece el aviso **Concepto demasiado largo**
  con cuántos sobran. La fila no se convierte en servicio libre hasta que se acorte.
- Los servicios libres no mueven inventario ni piden lote, caducidad o NUP, aunque la
  empresa también trabaje con inventario.

## Qué genera

| Efecto | Detalle |
|--------|---------|
| Inventario | Descuenta stock igual que una factura |
| Cobro | Se registra como cobro de tipo recibo |
| Contabilidad | Genera asiento de venta **cuando el recibo pasa a Emitido** (ver *Estado del recibo*) |
| SRI | **No** se envía |

## Estado del recibo: borrador y emitido

El recibo tiene dos columnas distintas en el listado: **Estado** (en qué etapa está
el documento) y **Pago** (cuánto se ha cobrado).

| Estado | Cuándo |
|--------|--------|
| Borrador | Al guardarlo, y mientras no esté pagado por completo (pendiente o abonado) |
| Emitido | **Automáticamente** al registrar el cobro que lo deja pagado por completo |
| Facturado | Al generar una factura desde el recibo |
| Anulado | Al anularlo |

- El paso a **Emitido** ocurre con cualquier cobro que complete el total: desde el
  botón de cobro del propio recibo, desde *Ingresos*, la Caja POS, la conciliación de
  cobros, etc. Queda registrado en el historial del recibo (acción *EMITIR*).
- Al quedar **Emitido** se genera su **asiento contable**. Si la configuración
  contable de recibos no está completa, el cobro igual se guarda y el asiento lo
  completa después la contabilidad automática (al abrir Recibos de Venta) o la
  sincronización de *Asientos Contables*.
- Un recibo emitido **queda en firme: no se puede modificar** (el botón *Actualizar*
  desaparece y el sistema rechaza cualquier cambio). Para corregirlo, **anúlelo** y
  emita uno nuevo. Sí se le pueden seguir registrando cobros si quedó saldo.
- Un recibo emitido **no vuelve a borrador**, aunque luego se anule el cobro: queda
  emitido con saldo pendiente.
- Esto aplica también a los recibos migrados del sistema anterior, que ya llegaron
  como *Emitido*. Un recibo *Facturado* tampoco se modifica: los cambios se hacen en
  la factura generada.
- En borrador o emitido, el recibo **cuenta como venta** en los reportes y como
  deuda en Cuentas por Cobrar y Cartera; lo que cambia es el asiento.

## Buscar y filtrar el listado

Arriba de la tabla hay un solo grupo: el botón del **embudo**, el cuadro de
búsqueda y los botones de columnas, PDF y Excel.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en las columnas del recibo: número, fecha,
cliente, identificación, subtotal, descuento, IVA, ICE, propina, total,
vendedor, observaciones y usuario. Además busca en el número de la **factura
generada** desde el recibo y en los **códigos y descripciones de los productos**
del recibo. Las columnas **Impuestos** (con o sin), **Pago** y
**Estado** no entran en la búsqueda libre: para filtrar por ellas use la ventana
de filtros. Puede escribir varias palabras en cualquier orden y no importan
mayúsculas ni tildes. Para limpiar, borre el texto o pulse Escape en el cuadro.
Mientras busca, aparece un **círculo girando** al final del cuadro y la tabla se
ve atenuada.

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios,
en dos pestañas. Llene los que necesite y pulse **Aplicar**; nada se aplica
hasta ese momento. La ventana solo se cierra con la X, Cancelar, Aplicar o
Limpiar filtros.

**Pestaña Recibo** (datos de la cabecera):

| Bloque | Filtros |
|--------|---------|
| Documento | Fecha de emisión (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), estado (borrador, emitido, facturado, anulado), estado de pago (pendiente / abonado / pagado), serie, N° recibo, secuencial, con o sin impuestos, origen (directo, desde factura de venta, POS / caja), con o sin asiento contable, días de crédito |
| Valores | Total, saldo pendiente, subtotal, descuento, IVA, ICE y propina (cada uno con mínimo y máximo) |
| Tercero | Cliente, RUC / cédula, vendedor, usuario que registró, observaciones, factura generada |

Los selectores *Serie*, *Vendedor* y *Usuario que registró* listan solo lo que
la empresa ya usó en sus recibos. El *estado de pago* y el *saldo pendiente* se
calculan con la misma regla que la columna Pago: los cobros de
Ingresos no anulados registrados contra el recibo.

**Pestaña Búsqueda por detalle** (lo que hay dentro del recibo). Es un único cuadro,
**Buscar libremente dentro de los recibos**: escriba un producto, un código, un
lote, una forma de pago, un plazo o un dato de la información adicional, y
aparece la lista de **cada línea que coincide** con el recibo al que pertenece
(número, fecha, cliente y estado). Un clic en la fila deja el listado mostrando
solo ese recibo; el ícono de la derecha lo abre directamente.

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**. La **×** quita solo ese filtro, y con el cuadro vacío la tecla
**Retroceso** quita el último.

## Exportar el documento

En la barra de acciones superior del modal, junto al botón **PDF**, hay un
botón **Excel** (icono verde) que descarga el detalle, los totales y la forma
de pago de ese recibo puntual. Ambos se habilitan solo con el recibo ya
guardado.

## Cuándo no usarlo

Si la operación requiere comprobante válido para el cliente, hay que emitir
**factura**. El recibo no sustituye a un comprobante electrónico ante el SRI.

## ¿De dónde sale cada valor del asiento?

En la pestaña **Asiento contable** cada línea es una cuenta con la suma de todo lo que
el recibo lleva a esa cuenta. El ícono **ⓘ** junto al nombre de la cuenta abre una ventana con
las **líneas del recibo** que forman ese valor (cantidad y valor de cada una) y el
total. Lo que no corresponde a ninguna línea (centavos de redondeo, un movimiento de
inventario de un producto que no está en el detalle) aparece como *Diferencia con el
total del documento*.

Se calcula con la configuración contable actual: si el asiento se editó a mano o las
cuentas cambiaron después de generarlo, la ventana avisa que la suma no coincide. Mismo
funcionamiento que en Facturas de Venta (ver *¿De dónde sale cada valor del asiento?*
en ese artículo).

## Corregir el asiento de un recibo migrado o emitido

El asiento de un recibo **emitido** (también los que vinieron de la **migración** del
sistema anterior, con su asiento histórico enlazado), **facturado** o **anulado** se puede
corregir desde la pestaña **Asiento contable** con el botón **Guardar asiento**. La pestaña
muestra el asiento registrado, no una vista previa con los importes de pantalla. Aplican
las reglas de siempre: la fecha del asiento (la actual y la nueva) no puede estar en un
**período contable cerrado**, debe cuadrar (Debe = Haber), se avisa si deja de coincidir
con el total del recibo y el cambio queda en la auditoría. Hace falta permiso para
modificar asientos contables. Un recibo en **borrador** todavía no lleva asiento: la
pestaña muestra la vista previa.

## Errores frecuentes

- **«Secuenciales no configurados»** al abrir un recibo nuevo: ningún punto de emisión, o la
  serie elegida, tiene el secuencial **Recibos de venta**. Agréguelo en **Empresa → Puntos de
  Emisión y Secuenciales** (*Agregar Tipo Documento* → *Recibos de venta* → *Guardar
  Secuenciales*) y vuelva a abrir el recibo. Hasta entonces no se puede guardar.
- **El lector de código de barras deja el código pero no la descripción**: el Enter llegaba antes que la respuesta del servidor; corregido. Si la lista muestra *No se pudo buscar (conexión)*, presione Enter otra vez en el campo Código.

- **El cliente pide su factura y solo tiene un recibo**: emita la factura; el
  recibo es interno.
- **El stock bajó dos veces**: se emitió recibo *y* factura por la misma entrega. Hasta la
  versión 1.29 también pasaba cuando **generar la factura desde el recibo** (o el recibo
  desde una factura borrador) fallaba a mitad de camino: el sistema volvía a descontar lo
  que ya estaba descontado. Ahora, si algo falla, todo queda exactamente como estaba.
- **"No se generó el recibo porque la factura borrador … no se pudo eliminar"**: al pedir
  el recibo eliminando la factura borrador, la factura no se pudo borrar (otro usuario la
  tiene abierta, o el SRI ya la recibió). No se crea nada. Genere el recibo **dejando la
  factura** tal cual, o resuelva primero lo que dice el mensaje.
- **El recibo está pagado y sigue en Borrador**: pasa a *Emitido* cuando lo cobrado
  cubre todo el total; con un abono parcial sigue en borrador. Los recibos que ya
  estaban pagados antes de la versión 1.22 se ponen al día con el script
  `database/20261004_recibos_pagados_a_emitido.sql`.
- **No aparece el botón Actualizar / "no se puede modificar"**: el recibo está
  *Emitido* (pagado por completo). Anúlelo y emita uno nuevo con los datos correctos.
- **El recibo emitido no tiene asiento**: falta la cuenta en *Configuración
  Contable* (recibos de venta). Configúrela y abra Recibos de Venta, o sincronice
  desde *Asientos Contables*.
- **El IVA del listado no coincide con el del recibo** (sale más alto, justo en el valor del
  descuento): error de la columna calculada en recibos con descuento, corregido en la versión
  1.25. El documento y su PDF siempre tuvieron el IVA correcto.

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

Un documento que mueve cartera, inventario o contabilidad no puede tocar un
período ya cerrado. El sistema lo comprueba en las cuatro operaciones:

| Operación | Qué se comprueba |
|-----------|------------------|
| Emitir | Que la fecha de emisión no caiga en un período cerrado |
| Modificar | La fecha nueva **y** aquella con la que está registrado |
| Anular | La fecha del documento (anular revierte sus movimientos) |
| Eliminar | La fecha del documento |

Al modificar se revisan las dos fechas a propósito: mover un documento de un
mes cerrado a uno abierto lo alteraría igual. Los períodos se abren y se
cierran en **Contabilidad → Períodos Contables**; reabrir el período permite
la operación de inmediato.

## Registrar un cobro (abono) desde la pestaña Pagos

En la pestaña **Pagos** del recibo se registran cobros totales o parciales.
Antes de guardar, el sistema pide **confirmar el monto y la forma de cobro**, y
después de cada cobro el **Monto queda vacío**: para el siguiente abono hay que
escribirlo. Así un clic o Enter de más no cobra el resto del recibo con la misma
forma de cobro.

Las **observaciones** del ingreso se arman solas con el mismo texto que el módulo
Ingresos, por ejemplo *Cobro recibo de venta 4; Cobrado con CAJA $20.00*, y se
actualizan al cambiar el monto, la forma de cobro o la referencia. Si escribe su
propio texto, se respeta.

## Personalizar el PDF

Cada empresa puede cambiar el modelo, el color, el logo y las columnas del PDF, y
agregar textos propios, código QR y firmas en
[Plantillas PDF → Personalizar](modulos/plantillas-pdf). La
**tirilla** no cambia.

Las columnas *Subsidio* y *Precio sin Subsidio* salen solo si algún ítem del recibo
tiene subsidio. Sin ellas, los códigos, la cantidad, el descuento y la descripción
tienen más espacio.

## Historial de cambios

- **1.47** (30-12-2026) — Si falta el secuencial **Recibos de venta**, el recibo nuevo lo avisa al abrirse y no deja guardar. Antes el número se quedaba en «Cargando…» sin explicar el motivo.
- **1.46** (22-12-2026) — La personalización del PDF suma tipo de hoja, tamaño de letra, ancho de columnas, cambio de lado y orden de los cuadros, y más datos que se pueden quitar.
- **1.45** (22-12-2026) — PDF: las columnas de **subsidio** ya no salen si ningún ítem lo tiene; se corrigen los títulos partidos («Cantida-d») y los códigos que invadían la columna vecina.
- **1.44** (22-12-2026) — El PDF se puede personalizar por empresa en *Plantillas PDF → Personalizar*. Sin personalizar, sale igual que antes.
- **1.43** (22-12-2026) — PDF: la etiqueta **Dirección** de los datos del cliente sale con tilde.
- **1.42** — Corregido: después de abrir un recibo **emitido, facturado o anulado**, el siguiente **Nuevo recibo** quedaba con campos bloqueados y **sin mostrar el Saldo** al elegir o escanear un producto. El saldo también sale ahora al reabrir un borrador si la empresa no usa lote ni vencimiento, al recuperar un recibo sin guardar y al duplicar. Ver *Saldo en la línea del recibo*.
- **1.41** — **Saldo en la línea** igual que en la factura de venta: en verde o rojo según haya existencias, y ya no aparece en servicios ni ítems libres, ni queda el saldo del producto anterior al limpiar la línea, ni en un recibo emitido. Ver *Saldo en la línea del recibo*.
- **1.40** — **Servicios libres**: el largo del concepto (máximo 300 caracteres) se revisa **al crearlo**, con un aviso que dice cuántos caracteres sobran; antes recién fallaba al guardar el recibo. Ver *Servicios libres: largo máximo del concepto*.
- **1.39** — Pestaña **Asiento contable** de un recibo **migrado** o ya **emitido**: muestra el asiento registrado y se puede corregir y guardar (antes la vista previa con los importes de pantalla lo reemplazaba al abrir el recibo y no dejaba editarlo). Período contable cerrado lo sigue bloqueando al guardar. Ver *Corregir el asiento de un recibo migrado o emitido*.
- **1.38** — Detalle: con **¿Se puede editar la descripción de un producto o servicio en la factura?** encendido, la descripción que se cambia en el recibo queda **también en el catálogo de Productos** (mismo código, nombre nuevo). Si primero se escribe la descripción y luego se pone un **código que ya existe**, la línea toma ese producto con la descripción escrita. Se rechaza si otro producto ya tiene ese nombre.
- **1.37** — Detalle: con la opción de Empresa → Facturación **¿Se puede editar la descripción de un producto o servicio en la factura?** encendida (viene apagada), después de elegir un producto se puede modificar su descripción solo para ese recibo, manteniendo el código. Apagada, un texto escrito sobre un producto ya elegido sin elegir otro ya no se guarda: vuelve la descripción original.
- **1.36** — Detalle: con el **lector de código de barras** el producto se completa siempre, aunque el internet esté lento. El Enter del lector espera la búsqueda del código y elige el producto cuyo código, código de barras o código auxiliar coincide exactamente (si no hay coincidencia exacta, la lista queda abierta para elegir). Se descartan respuestas atrasadas de búsquedas anteriores y, si la conexión falla, la lista lo indica y basta presionar Enter de nuevo.

- **1.35** — En la pestaña **Asiento contable**, el ícono **ⓘ** de cada línea muestra **de qué líneas del recibo sale ese valor**. Ver *¿De dónde sale cada valor del asiento?*.
- **1.34** — La ficha del producto (ícono ⓘ de cada línea) muestra también el **precio base** del catálogo. Ver *Ficha del producto en cada línea (ícono ⓘ)*.
- **1.33** — Nuevo **ícono ⓘ** en cada línea de producto: al pasar el puntero (o tocarlo en celular) muestra categoría, marca, códigos, unidad base, ubicación y saldo en bodega. Reemplaza al ícono de ubicación, que mostraba solo la ubicación. Ver *Ficha del producto en cada línea (ícono ⓘ)*.
- **1.32** — Nueva pestaña **Información** en la ventana de el recibo (solo niveles 2 y 3, solo lectura): quién la creó y modificó, con fecha y hora, y sus acciones registradas. Ver la guía *Pestaña Información*.
- **1.31** — Pestaña **Pagos**: registrar un cobro pide **confirmar monto y forma de cobro**, y después de cada cobro el **Monto queda vacío** en lugar de traer el saldo restante. Las **observaciones** del cobro usan el mismo formato que Ingresos (*Cobro recibo de venta 4; Cobrado con …*); antes decían *Cobro de recibo 001-…*.
- **1.30** — Los **decimales de cantidad y precio** salen del **establecimiento de la serie** del recibo, no del primer establecimiento de la empresa: en la ventana (al elegir la serie), al guardar, en el PDF y al **generar la factura desde el recibo** (o el recibo desde una factura borrador), que usan la configuración del establecimiento del documento de origen.
- **1.29** — **Generar la factura desde el recibo** (y el recibo desde una factura borrador) es ahora un solo paso: si algo falla, no queda nada a medias. Antes, un fallo volvía a descontar el inventario que el recibo ya había descontado (stock dos veces abajo), y si la factura borrador no se podía eliminar quedaba viva **sin** su salida de inventario.
- **1.28** — Al crear un **cliente nuevo** desde el recibo, la ficha se cierra sola y el cliente queda seleccionado en el recibo. Lo mismo con un **producto nuevo**: se agrega solo al detalle del recibo.
- **1.27** — El PDF ya no manda los **totales y la información adicional** a una segunda hoja cuando
  caben en la primera. Antes saltaba de página siempre que el detalle pasara de cierta
  altura, aunque quedara espacio libre; ahora mide el alto real de ese bloque y solo lo pasa
  a la hoja siguiente si de verdad no cabe. Las **firmas** y la **leyenda** viajan con ese bloque, para que
  no queden solas en una hoja.
- **1.26** — En el modal, el total **(-) Descuento** y el descuento de cada línea muestran a su
  lado el porcentaje que representan (sobre el subtotal antes del descuento y sobre cantidad ×
  precio, respectivamente). Solo si hay descuento y solo en pantalla, igual que en Facturas de Venta.
  La columna **Adicional** de los ítems obedece al mismo interruptor de la factura
  (Empresa → Facturación, *¿Mostrar la columna Adicional…?*, encendido por defecto).
  La columna **Iva** de los ítems queda junto a **Subtotal**, como en la factura.
- **1.25** — La columna **IVA** del listado mostraba un valor mayor al del documento en los
  recibos **con descuento** (sumaba el descuento otra vez al deducir el IVA desde los totales).
  Corregido; mismo arreglo que en Facturas de Venta 2.38.
- **1.24** — Anular, eliminar o modificar un recibo de suscripción con ingreso diferido: mismo
  tratamiento que la factura (cronograma anulado o rehecho y reverso de lo ya devengado).
- **1.23** — Recibos generados por una [suscripción](modulos/suscripciones) que reconoce el
  ingreso durante el período: el asiento acredita a **Ingresos diferidos** la parte de los
  servicios que corresponde a meses futuros, y al ingreso solo la del mes de emisión.
- **1.22** — El recibo pasa **automáticamente a Emitido** cuando queda pagado por
  completo (antes se quedaba en *Borrador* para siempre). Al emitirse recibe su
  **asiento contable**: desde el 12-08-2026 los recibos nuevos no lo tenían, porque la
  contabilidad solo toma recibos emitidos. Un recibo emitido no vuelve a borrador
  aunque se anule el cobro, y **ya no se puede modificar**: para corregirlo hay que
  anularlo (aplica también a los migrados). Script para poner al día los ya pagados:
  `database/20261004_recibos_pagados_a_emitido.sql`. Nueva sección *Estado del
  recibo: borrador y emitido*.
- **1.21** — El IVA se calcula con la configuración de facturación (al
  subtotal o línea por línea) del establecimiento de la **serie elegida**; antes
  se tomaba la del primer establecimiento de la empresa. Al cambiar de serie los
  totales se recalculan. Redondeo corregido (98,10 × 15% = 14,72). Ver [Cómo se
  calcula el IVA](conceptos/calculo-iva).
- **1.20** — En la ventana de filtros, la pestaña *Detalles* se llama ahora
  **Búsqueda por detalle**, y la ventana ya no tiene barra de desplazamiento
  vertical propia: se muestra completa.
- **1.19** — En **iPad/iPhone** la lista de productos del detalle ya se despliega
  pegada al campo de código o descripción: antes quedaba escondida detrás del
  teclado en pantalla. Al tocar el campo, este se sube a la vista para dejar sitio
  a la lista.

- **1.18** — La tabla de productos tiene el mismo diseño que Facturas de venta: la
  **Descripción** es más ancha y el **Código** se ensancha con su texto. Las columnas
  **Precios** y **Medida** solo se muestran cuando algún producto las usa. La columna
  *Estado de pago* del listado y su filtro se llaman ahora **Pago**.
- **1.17** — Con el IVA configurado **al subtotal**, el IVA de cada línea se reajusta al
  guardar para que su suma sea exactamente el IVA sobre el subtotal. La factura
  que se genera desde un recibo también respeta ahora ese modo (antes lo
  calculaba siempre línea por línea). Además, los documentos con muchas líneas abren mucho más rápido.
- **1.16** — El botón **PDF** del documento pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **1.15** — El **buscador de clientes** muestra el **tipo de identificación**
  junto a la identificación en cada resultado, y también en la línea de datos
  del cliente una vez elegido. Sirve para distinguir un RUC de una cédula o de
  un consumidor final sin salir del recibo. Igual que en *Facturas de Venta*.

- **1.14** — **Un recibo con $0.01 de saldo queda como Abonada, no como
  Pagada.** Mismo criterio que *Cuentas por Cobrar* e *Ingresos*: hay saldo
  mientras quede al menos un centavo. Afecta al badge de la columna **Pago**, al
  filtro `pago:…` y al panel de cobro del modal.

- **1.13** — Corregido: al **abrir un recibo guardado** —o al recuperar un
  borrador— la columna **P. Con Imp.** salía en 0.00 en todas las líneas. El
  precio con impuestos se calcula ahora también en esos dos casos. No cambia
  ningún valor guardado: es solo lo que se ve en pantalla. Mismo arreglo que en
  Facturas de Venta.

- **1.12** — Igual que en la factura de venta: cuando el establecimiento **no exige
  lote**, al descontar se elige el **lote real que vence primero** en vez del grupo *sin
  lote*, y si no se eligió vencimiento la línea queda sin vencimiento (antes se guardaba
  la fecha del día).
- **1.11** — En la tabla de productos del recibo, la **descripción** se ve
  completa: crece en alto con su texto (antes quedaba en poco más de una línea y el
  resto se escondía tras una barra). Las columnas **Código** y **Descripción** se
  ensanchan arrastrando el borde del encabezado, o con doble clic para ajustarlas
  al texto más largo; el ancho se guarda por usuario. Es el mismo comportamiento de
  Facturas de Venta. Ver *"Ver el código y la descripción completos"*.
- **1.10** — Con **"La facturación afecta al inventario"** apagado en Empresa, el
  recibo ya no descuenta stock (lo hacía igual por un error al leer la opción). Con
  **"Obligatorio usar Lotes"** apagado, la línea sin lote toma el lote que vence primero.
- **1.9** — **Búsqueda del listado más rápida**: el conteo y la página salen
  de una sola consulta y el total cobrado se calcula solo para los 20 recibos visibles (antes, para todos los de la empresa en cada carga). Las fechas y los montos solo se comparan
  cuando lo escrito tiene números, así que buscar un nombre o un producto responde
  antes. Si se sigue escribiendo, la búsqueda anterior se cancela. Los resultados
  son los mismos que antes.
- **1.8** — Nuevo **buscador del listado**: la búsqueda libre recorre todas las
  columnas (incluido el IVA), la factura generada y los productos del recibo; el
  botón del embudo abre la ventana de filtros con pestañas *Recibo* y *Detalles*,
  y los filtros activos se ven como etiquetas dentro del cuadro. Se agregan los
  filtros de saldo pendiente, origen, asiento contable, días de crédito,
  vendedor y usuario como selectores y factura generada; el estado
  *Autorizado*, que un recibo nunca tiene, se reemplaza por los estados reales.
- **1.7** — La columna **Vencimiento** de cada línea se limita ahora al **lote
  seleccionado** (y elegir la fecha selecciona su lote). Antes se ofrecían todas
  las fechas del producto, con lo que podía registrarse una combinación
  lote/vencimiento inexistente en bodega. Al reabrir un recibo se conserva el
  vencimiento con el que se emitió. Las fechas se muestran en formato `d-m-a`.
- **1.6** — El módulo respeta ahora el **cierre contable**: no se puede emitir,
  modificar, anular ni eliminar un recibo cuyo período esté cerrado. Antes no se
  comprobaba en ninguna de las cuatro operaciones.
- **1.5** — El número del documento puede numerarse **por fecha de emisión**,
  reiniciando el correlativo cada año o cada mes (`202600017`, `202609017`). Se
  activa por punto de emisión en **Empresa → Secuenciales**; por defecto sigue
  siendo el correlativo corrido de siempre.

- **1.4** — La **tirilla** respeta la *Presentación de los ítems* configurada en
  el módulo Empresa (pestaña Facturación): agrupa las líneas por nombre, lote o
  NUP y anexa a la descripción la unidad, el lote, la caducidad o el NUP, igual
  que ya lo hacían el PDF y el XML. Con la configuración por defecto la tirilla
  sale exactamente igual que antes: una línea por ítem.

- **1.3** — La ventana de la tirilla ya no desaparece al cancelar la
  impresión: antes el navegador avisaba igual al imprimir que al cancelar y la
  ventana desaparecía a los 2 segundos, obligando a pedir la tirilla otra vez.
  Ahora avisa de que se cerrará en 10 segundos y deja a mano **Imprimir de
  nuevo** —que reinicia la cuenta— y **Cerrar**.
- **1.2** — La tirilla se adapta al ancho de papel del driver en vez de imponer el
  suyo, con columnas de ancho proporcional y tipografía sans-serif: ya no sale
  reescalada, con los importes corridos ni con la letra entrecortada en
  impresoras térmicas de 80 mm.
- **1.1** — Botón **Excel** en la barra de acciones del modal, para exportar
  el detalle, totales y forma de pago de un recibo puntual.
- **1.0** — Versión inicial.
