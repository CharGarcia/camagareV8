---
titulo: Proformas
resumen: Cotizaciones al cliente y su conversión en factura de venta.
categoria: Ventas
ruta_modulo: modulos/proformas
tipo: modulo
visibilidad: todos
etiquetas: personalizar proforma, color de la proforma, diseño de la proforma, proforma, proformas, crm, oportunidad, proforma desde el crm, embudo de ventas, ordenar por dos columnas, ordenar por estado y fecha, cotizacion, cotizar, presupuesto, oferta, duplicar, duplicar proforma, copiar proforma, repetir cotizacion, volver a cotizar, regresar a borrador, volver a borrador, reabrir proforma, reabrir, desaprobar, quitar aprobacion, editar proforma aprobada, convertir a factura, enviar a pedidos, generar pedido, pasar a pedido, crear pedido desde proforma, despacho, orden de despacho, items sin producto, concepto libre, linea sin producto, pestana pedidos, enviar por whatsapp, exportar excel, info productos, ficha de productos, catalogo, imagenes de productos, informacion adicional, plantillas, plantilla de proforma, guardar como plantilla, condiciones, terminos y condiciones, anexo, pdf de condiciones, texto con formato, clausulas, numeracion por fecha, numero con el año, reiniciar numeracion, reinicio anual, reinicio mensual, correlativo por año, correlativo por mes, modo de numeracion, pdf de la proforma, codigo del producto en el pdf, columna codigo, buscar por codigo, codigo en el detalle, columna codigo en la proforma, observaciones en el pdf, numero repetido, secuencial repetido, secuencial duplicado, dos proformas con el mismo numero, buscar proforma, buscador, filtros, filtrar proformas, buscar por producto, proformas vencidas, proformas sin facturar, filtro de fechas, chips, imprimir, impresora, vendedor del cliente, vendedor asignado, vendedor por defecto, celular, movil, telefono, columnas cortadas, descripcion completa, iva al subtotal, iva item por item, iva linea por linea, calculo del iva, cambiar la descripcion del producto en la proforma, editar descripcion, modificar descripcion del item, item libre, items libres, servicio libre, facturacion libre, registros libremente, producto que no esta en el catalogo, crear servicio desde la proforma, boton actualizar, guardar o actualizar, dice actualizar
version: 1.40
orden: 15
estado: activo
---

Una **proforma** es la cotización que se entrega al cliente antes de vender. No
tiene efecto tributario ni contable: no se envía al SRI, no mueve inventario y no
genera cuentas por cobrar. Cuando el cliente acepta, se convierte en factura con
un clic.

## Estados y su recorrido

Una proforma pasa por estos estados, y el sistema controla el orden:

| Desde | Puede pasar a |
|-------|---------------|
| Borrador | Aprobada, Anulada |
| Aprobada | Rechazada, Anulada, **Borrador** (solo administradores, ver *Regresar a borrador*) |

Cualquier otro salto se rechaza. El significado de cada uno:

- **Borrador**: se está preparando. **Es el único estado en el que se puede editar.**
- **Aprobada**: el cliente la aceptó. Ya se puede facturar.
- **Rechazada**: el cliente no la tomó. Queda como historial.
- **Anulada**: se descarta.
- **Convertida**: ya generó una factura.

## Cómo se usa

1. Pulse **Nuevo**.
2. Elija el cliente. Si el cliente tiene un **vendedor asignado** en su ficha,
   ese vendedor se completa solo en la proforma (puede cambiarlo). Si el cliente
   no tiene vendedor, se mantiene el que ya estaba elegido.
3. Agregue los productos con su cantidad, precio y descuento.
4. Guarde. La proforma queda en **borrador**.
5. Envíela al cliente. Si la acepta, cámbiela a **aprobada**.
6. Pulse **Convertir a factura**.

**Buscar el producto por código o por descripción.** Cada línea del detalle
tiene dos columnas para ubicar el producto: **Código** y **Descripción**.
Escriba en cualquiera de las dos y se despliega la misma lista de sugerencias
(código, nombre y precio); al elegir una, la línea se completa con el código, el
nombre, el precio y el IVA del producto. Con un producto ya elegido, **Backspace
o Supr** en cualquiera de esos dos campos limpia la selección completa (código,
descripción y producto) de una vez, para volver a buscar. Escribir un ítem que
no está en el catálogo depende de la configuración de la empresa: ver
la sección **Ítems libres** más abajo.
La tabla de ítems de una **plantilla** busca igual.

## Ítems libres: productos o servicios que no están en el catálogo

Funciona igual que en **Facturas de Venta** y depende de la opción **Permitir
ingreso de registros libremente (solo servicios)** de *Empresa → Facturación*, del
establecimiento de la serie de la proforma:

- **Encendida**: escriba la descripción del ítem. Al final de la lista de
  sugerencias aparece **«ó cotizar como servicio libre»**; elíjala (o simplemente
  salga del campo sin elegir un producto) y la línea queda resaltada en amarillo,
  con la tarifa de IVA por defecto para ítems libres si la empresa la configuró.
  Escriba el precio. **Al guardar la proforma**, el sistema crea ese ítem en el
  catálogo de **Productos** como **servicio**, con código automático (S001,
  S002…) o con el código que usted haya escrito en la columna **Código** (si ese
  código ya existe, el guardado se rechaza). Desde ahí la línea es un producto
  más: la proforma se puede enviar a pedidos, facturar o convertir en recibo.
- **Largo máximo del concepto: 300 caracteres** (el nombre del catálogo de
  Productos, límite de la Ficha Técnica del SRI). Si el texto se pasa, la opción
  de la lista se ve **en rojo** con cuántos caracteres tiene, y al elegirla (o al
  salir del campo) aparece el aviso **Concepto demasiado largo** con cuántos
  sobran; la línea queda marcada en rojo y no pasa a ítem libre hasta que se
  acorte. Lo mismo en el detalle de las **plantillas**.
- **Apagada**: solo se pueden cotizar productos y servicios del catálogo. Un
  texto escrito sin elegir un producto se marca en rojo y la proforma no se
  guarda hasta que elija uno de la lista (o cree el producto con el botón de
  nuevo producto).
- Las líneas libres que una proforma **ya tenía guardadas** antes (sin producto)
  se conservan al editarla o duplicarla aunque la opción esté apagada. Si la
  opción está encendida, al volver a guardarla se crean en el catálogo como
  servicios.
- Las **plantillas** siguen la misma regla: un ítem escrito a mano en el detalle
  de una plantilla se crea en el catálogo como servicio **al guardar la
  plantilla** (con la opción encendida), o no se deja guardar (con la opción
  apagada). Así, al usar la plantilla, la proforma ya trae productos del catálogo.

## Modificar la descripción de un producto

Si en **Empresa → Facturación** está encendido **¿Se puede editar la descripción de un producto o servicio en la factura?** (viene apagado), después de elegir un producto del catálogo puede escribir sobre su **Descripción** para cambiarla:

- El cambio vale **solo para esa proforma**. El **código** se mantiene y el catálogo de Productos **no cambia**.
- Con un producto ya elegido, la Descripción deja de buscar: para cambiar de producto use la columna **Código**.
- Si deja la descripción en blanco, vuelve el nombre del catálogo.
- Con la opción **apagada**, lo que escriba sobre un producto ya elegido es solo una búsqueda: si sale del campo sin elegir otro producto, vuelve la descripción original. Para convertir la línea en un concepto libre, bórrela con **Retroceso** (limpia el producto) y escriba el texto.
- Las líneas de las **Plantillas** no cambian con esta opción.

## Convertir en factura

Solo se factura una proforma **aprobada**. La factura se crea **en borrador**,
copiando cliente, productos, cantidades y precios, para que pueda revisarla antes
de enviarla al SRI.

Si intenta convertir una proforma que **ya generó una factura vigente**, el
sistema pide confirmación antes de crear otra. Es a propósito: evita duplicar una
venta por error, pero permite refacturar cuando de verdad hace falta (por ejemplo
si la factura anterior fue anulada).

## Enviar a pedidos

Cuando lo cotizado hay que **despachar** antes (o en vez) de facturar, el botón
del **carrito** de la barra superior del modal genera un **pedido** con los
productos de la proforma.

El pedido nace en estado **Pendiente**, con el mismo cliente, los mismos
productos, cantidades y precios. **No mueve inventario ni emite nada al SRI**: es
la orden de despacho de lo cotizado.

Su **fecha de pedido es la del momento en que se genera, con hora incluida**
(21-09-2026 15:46:27), no la fecha de la proforma: lo que interesa es cuándo se
mandó a despachar. La pestaña *Pedidos* la muestra con esa hora; el listado del
módulo Pedidos, como siempre, muestra solo el día.

Lo que **no** viaja desde la proforma son los datos de entrega —**fecha, horario
y responsable**—, porque la proforma no los tiene. Quedan vacíos y se completan
abriendo el pedido en el módulo **Pedidos**.

Condiciones para poder enviarlo:

| Requisito | Por qué |
|---|---|
| La proforma está **en borrador, aprobada o ya facturada** | No hace falta esperar a la aprobación: el pedido no factura ni emite nada, así que se puede ir preparando la entrega mientras la cotización se negocia. Una proforma *rechazada* o *anulada* sí se rechaza |
| **Todos** los ítems tienen un producto del catálogo | Un pedido se despacha, se consume desde Consignaciones y se factura **por producto**. Una línea de concepto libre (texto escrito a mano, sin producto) no tiene cómo viajar |
| Existe un punto de emisión con secuencial de **Pedidos** configurado | El pedido necesita su propio número |
| Permiso de **crear** en Proformas | Igual que convertir a factura |

> **Desde un borrador, el pedido es una copia del momento.** Si después edita la
> proforma —cambia cantidades, agrega o quita productos— el pedido **no se
> actualiza solo**: hay que corregirlo en el módulo Pedidos. El sistema lo
> advierte en el diálogo antes de generarlo.

A diferencia del pedido, la **factura** y el **recibo** sí exigen que la proforma
esté aprobada. La diferencia es deliberada: esos documentos sí tienen efecto
tributario.

**Si hay ítems sin producto no se crea nada.** El sistema corta la operación
entera y muestra la lista de líneas que hay que corregir. Para resolverlo,
regrese la proforma a borrador, asigne un producto a esas líneas y vuelva a
intentarlo. Se bloquea todo en lugar de saltarse esas líneas a propósito: un
pedido al que le faltan ítems en silencio se despacha incompleto.

Si la proforma **ya tiene un pedido**, el sistema pide confirmación antes de
crear otro — mismo criterio que con las facturas.

La proforma **no cambia de estado** al generar un pedido: *Convertida* significa
*facturada*, y un pedido no factura. La relación queda visible en la pestaña
**Pedidos** del modal, con el número, la fecha de entrega, el valor y el estado
de cada pedido generado.

> Los precios viajan al pedido para que el listado muestre el valor de lo
> cotizado. Tenga en cuenta que el modal del módulo Pedidos no captura precios:
> si vuelve a guardar ese pedido desde ahí, sus valores quedan en cero (el
> detalle de productos y cantidades se conserva).

## Editar

Solo se puede editar una proforma en **borrador**. Fuera de ese estado, el modal
se abre en modo solo lectura (cliente, detalle, información adicional y
vigencia bloqueados; sin botón Guardar) — no solo se rechaza al guardar, se ve
bloqueado desde que se abre. Si ya está aprobada y necesita cambiarla, tiene dos
caminos: anularla y crear una nueva, o —cuando el cambio es menor— convertirla a
factura y corregir en la factura antes de enviarla. Si es **administrador o
superadministrador**, tiene un tercer camino: regresarla a borrador.

**Botón Guardar o Actualizar.** El botón del pie dice **Guardar** al crear la
proforma, al abrirla y justo después de guardarla. Pasa a decir **Actualizar** solo
cuando la proforma ya existe y modificas algo (cliente, fecha, vigencia, vendedor,
ítems, observaciones, condiciones o información adicional). Si deshaces el cambio,
vuelve a decir *Guardar*, igual que en **Facturas de Venta**.

## Regresar a borrador

El botón **↺ Regresar a borrador**, junto a *Anular* en la barra de acciones del
modal, devuelve una proforma **aprobada** al estado **borrador** para poder
corregirla sin perder el número ni volver a capturarla.

**Quién puede**: solo **administrador (nivel 2)** y **superadministrador (nivel 3)**,
además del permiso de *actualizar* sobre el módulo. A un usuario de nivel 1 el
botón ni siquiera le aparece, y si la petición llega por otra vía el servidor la
rechaza igual.

**Desde qué estados**: únicamente desde **aprobada**. Una proforma *rechazada*,
*anulada* o ya *convertida* en factura no se reabre — para esos casos, duplíquela.

Al reabrirla:

- La proforma vuelve a ser editable y aparece otra vez el botón **Guardar**.
- Conserva su número, su serie y su fecha de emisión.
- Hay que **volver a aprobarla** antes de facturarla.
- Si el cliente la había aprobado desde el correo, ese registro **se conserva**
  como historial, pero el aviso pasa a mostrarse en gris advirtiendo que la
  proforma se reabrió y debe aprobarse de nuevo. Si el cliente todavía tiene el
  enlace del correo, puede volver a aprobarla desde ahí.
- El cambio queda registrado en el historial del sistema (quién lo hizo y cuándo).

## Duplicar

El botón **Duplicar** (ícono de hojas, en la barra de acciones del modal) crea
una **nueva proforma en borrador** con los mismos datos de la que está abierta,
sin tocar la original. Sirve para volver a cotizar lo mismo: al mismo cliente
cuando la cotización venció, o a otro cliente cambiando solo ese dato.

Se copia: cliente, vendedor, vigencia, observaciones, condiciones, todos los
ítems con sus cantidades, precios, descuentos e IVA, y la información adicional.

**No** se copia nada propio del documento original:

| Dato | En la copia |
|---|---|
| Número (secuencial) | Uno **nuevo**, el siguiente de la misma serie |
| Fecha de emisión | La de **hoy** |
| Estado | **Borrador** (aunque la original estuviera aprobada, rechazada o anulada) |
| Aprobación del cliente por correo | Se descarta |
| Factura generada | No se arrastra |

Se puede duplicar una proforma en **cualquier** estado; lo que se copia es la
cotización, no el recorrido del documento. Al terminar, el modal se queda abierto
sobre la copia —ya en borrador y editable— para ajustar lo que haga falta antes
de aprobarla. Requiere permiso de **crear**.

## Decimales y cálculo del IVA

La proforma usa la **misma configuración de la empresa que las facturas de
venta**, que se define en *Empresa → Establecimientos*:

| Configuración | Qué controla |
|---|---|
| **Decimales de cantidad** | Cuántos decimales se muestran y se escriben en la columna *Cant.* |
| **Decimales de precio** | Cuántos decimales se muestran en *P. Sin Imp.* y *P. Con Imp.* |
| **Cálculo del IVA** | *Línea por línea* (se redondea el IVA de cada renglón y se suman) o *Al subtotal* (se calcula sobre la base acumulada de cada tarifa) |

Si escribe una cantidad o un precio con **más decimales de los configurados**
(por ejemplo `1.23456` con 2 decimales de cantidad), el sistema calcula y guarda
el valor ya ajustado (`1.23`) y, al salir del campo, lo deja escrito así. De esa
forma lo que se ve, lo que se guarda y lo que imprime el PDF son siempre lo mismo.
Aplica igual en las filas de las **plantillas**. El servidor repite ese ajuste al
guardar y recalcula con él el subtotal de cada línea, el IVA y los totales, así que
la proforma nunca queda grabada con más decimales de los configurados.

Los importes (descuento, subtotal y totales) siempre llevan 2 decimales, y cada
paso del cálculo se redondea a 2 decimales, exactamente igual que en facturas.

La pantalla, el **PDF** y el **Excel** muestran las mismas cifras. El pie de
totales es el mismo en las tres: **Subtotal** (antes de descuento), un
**Subtotal por cada tarifa de IVA**, **(-) Descuento**, un **(+) IVA por cada
tarifa** y el **TOTAL**.

**El IVA siempre sigue la configuración vigente.** Si la empresa calcula el IVA
**al subtotal** o **ítem por ítem**, ese modo se aplica en la pantalla, al
guardar, en el **PDF** (también personalizado), en el **Excel**,
en el total que se cita en el **correo** y en **WhatsApp**, y al **convertir**
la proforma en factura, recibo de venta o pedido. Si una proforma se guardó
cuando la empresa tenía otro modo, sus salidas y conversiones se calculan con
el modo actual. Cantidades, precios y descuentos se mantienen tal como se
cotizaron; solo el IVA (y por tanto el total) puede variar en algún centavo.

> Si cambia la configuración de **decimales**, las proformas ya guardadas
> conservan las cantidades y precios con los que se grabaron. Se ajustan cuando
> se vuelve a abrir y guardar la proforma.

## Buscar y filtrar el listado

Arriba de la tabla hay un solo grupo: el botón del **embudo**, el cuadro de
búsqueda y los botones de columnas, PDF y Excel.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en las columnas de la proforma: número,
secuencial, fecha, cliente, RUC / CI, vendedor, total y observaciones. Además
busca en el usuario que la registró y en los **códigos y descripciones de los
productos** cotizados. Las columnas **Estado** y **Correo** no entran en la
búsqueda libre: para filtrar por ellas use la ventana de filtros. Puede
escribir varias palabras en cualquier orden y no importan mayúsculas ni tildes.
Para limpiar, borre el texto o pulse Escape en el cuadro. Mientras busca,
aparece un **círculo girando** al final del cuadro y la tabla se ve atenuada.

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios,
en dos pestañas. Llene los que necesite y pulse **Aplicar**; nada se aplica
hasta ese momento. La ventana solo se cierra con la X, Cancelar, Aplicar o
Limpiar filtros.

**Pestaña Proforma** (datos de la cabecera):

| Bloque | Filtros |
|--------|---------|
| Documento | Fecha de emisión (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), estado, correo (enviado o pendiente), serie, número, secuencial, días de vigencia, vigencia (vigente o vencida), facturada o sin facturar, aprobada por el cliente desde el correo, usuario que registró |
| Valores | Total, subtotal y descuento (cada uno con mínimo y máximo) |
| Cliente | Cliente, RUC / cédula, vendedor, observaciones |

El selector *Estado* trae los estados del recorrido (borrador, aprobada,
rechazada, convertida, anulada) y, si la empresa tiene proformas migradas con
otro estado (por ejemplo *Emitida*), también ese. *Vigencia* compara la fecha
de emisión más los días de vigencia con la fecha de hoy. *Vendedor* y *Usuario
que registró* listan solo a quienes ya aparecen en proformas de la empresa.

**Pestaña Búsqueda por detalle** (lo que hay dentro de la proforma). Es un único cuadro,
**Buscar libremente dentro de las proformas**: escriba un producto, un código,
una cantidad, un valor o un dato de la información adicional, y aparece la
lista de **cada línea que coincide** con la proforma a la que pertenece
(número, fecha, cliente y estado). Un clic en la fila deja el listado mostrando
solo esa proforma; el ícono de la derecha la abre directamente.

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**. La **×** quita solo ese filtro, y con el cuadro vacío la tecla
**Retroceso** quita el último.

## Ordenar el listado

Pulse el título de una columna para ordenar por ella y vuelva a pulsarlo para
invertir el sentido. De fábrica el listado muestra lo más reciente primero.

Puede **encadenar hasta tres columnas**: mantenga presionada la tecla **Shift**
(⇧) y pulse el título de la segunda.

| Para ver… | Ordene así |
|-----------|-----------|
| Lo pendiente de aprobar, por antigüedad | *Estado*, luego Shift+clic en *Fecha* |
| Las proformas de cada cliente en el tiempo | *Cliente*, luego Shift+clic en *Fecha* |
| El trabajo de cada vendedor, por importe | *Vendedor*, luego Shift+clic en *Total* |

El número pequeño junto a cada flecha indica qué columna manda (`1`) y cuál
desempata (`2`). Un tercer Shift+clic sobre la misma columna la saca del orden, y
un clic normal en cualquier encabezado vuelve a dejar una sola.

El orden se guarda para usted y las exportaciones salen con ese mismo orden.
Detalles en *Cómo ordenar los listados*.

## El PDF de la proforma

El botón **PDF** de la barra de acciones del modal descarga la cotización con el
logo y los datos de la empresa, el bloque **PROFORMA** (número, fecha y hasta
cuándo es válida), el cliente y el detalle.

La tabla del detalle trae, por cada ítem: **Código**, **Descripción**, **Cant.**,
**P. Unit.**, **Desc.**, **IVA** y **Subtotal** — las mismas columnas que el
Excel. El código es el del producto tal como quedó guardado en la línea. Cuando
un texto no cabe en el ancho de su columna (un código largo, una descripción
extensa) **se parte en varias líneas dentro de su celda**: la fila crece y nada
se corta ni se monta sobre la columna vecina.

Al pie, las **observaciones** y la **información adicional** salen a la
**izquierda, a la misma altura que el bloque de totales**, aprovechando el
espacio que antes quedaba vacío junto a ellos.

Este es el diseño estándar. Cada empresa puede cambiar el modelo, el color, el
logo y las columnas, y agregar textos propios, código QR y la firma *Aceptado por
el cliente* en [Plantillas PDF → Personalizar](modulos/plantillas-pdf). Las
plantillas del diseñador ya no se usan para proformas.

## Exportar a Excel

Desde la proforma guardada, el botón **Excel** (junto al de PDF, en la barra de
acciones superior del modal) descarga la cotización en formato `.xlsx`: datos
de la empresa, número y fecha de la proforma, cliente, el detalle de ítems
(código, descripción, cantidad, precio unitario, descuento, IVA % y subtotal),
los totales, la información adicional y las observaciones. Igual que el PDF,
no está disponible en una proforma nueva sin guardar.

## Información adicional por producto e Info Productos

Cada línea del detalle tiene una columna **Adicional** para anotar un dato libre
sobre ese ítem (por ejemplo color, talla, condición o una aclaración para el
cliente). Ese mismo dato se ve también en la pestaña **Info Productos**, que
muestra en formato de catálogo — con la imagen guardada en la ficha del
producto — cada línea de la proforma; el campo de información adicional se
puede editar desde cualquiera de las dos pestañas, es el mismo dato. Los ítems
sin producto vinculado (líneas libres) o sin imagen cargada se muestran con un
marcador genérico.

El botón **Descargar PDF** de esa pestaña descarga la ficha de productos sin
necesidad de enviarla por correo primero.

Como cualquier otra pestaña, **Info Productos** se puede ocultar desde el
engranaje junto a las pestañas si no se usa.

## Ficha de productos en el correo

Al enviar la proforma por correo, aparece la opción **"Adjuntar ficha de
productos con imágenes"**. Si se marca, además del PDF de la proforma se envía
un segundo PDF tipo catálogo con la imagen, código/nombre, cantidad e
información adicional de cada línea — útil para que el cliente reconozca
visualmente lo cotizado. Es opcional y no se adjunta si no se marca la casilla.

## Condiciones: anexo en PDF aparte de la proforma

En el pie del modal, junto a **Info. Adicional** y **Vigencia**, está la
sub-pestaña **Condiciones**. Es un editor de texto con formato (títulos,
negrita, cursiva, subrayado, color, alineación, listas, sangría y enlaces)
pensado para escribir todo lo que la cotización necesite aclarar y que no cabe
en la proforma: garantías, forma y plazos de pago, tiempos de entrega,
exclusiones, cláusulas, etc.

Lo que se escribe ahí **no se imprime dentro de la proforma**. Se genera como un
**PDF anexo independiente** (`Condiciones_<número>.pdf`) con el nombre de la
empresa, el número de la proforma, la fecha y el cliente en la cabecera, y el
texto con su formato debajo.

- **Descargar PDF**: el botón dentro de la misma pestaña descarga el anexo. Se
  genera a partir de lo **guardado**, así que hay que guardar la proforma antes
  (si se editaron las condiciones y no se ha guardado, el PDF sale con la
  versión anterior).
- **Correo**: el anexo viaja **siempre** junto al PDF de la proforma cuando la
  proforma tiene condiciones guardadas; no hay que marcar nada. El diálogo de
  envío lo avisa con la línea "Se adjuntará también el PDF de condiciones". Si
  la proforma no tiene condiciones, simplemente no se adjunta.
- **WhatsApp**: la plantilla de Meta admite un único documento, así que la
  proforma va en el mensaje de plantilla y las condiciones se envían como un
  **segundo mensaje** con el PDF. Meta solo acepta ese segundo mensaje si el
  cliente escribió a la empresa en las últimas 24 horas (conversación abierta);
  si lo rechaza, la proforma ya salió y el sistema avisa que el anexo no pudo
  enviarse por ese canal, para que se envíe por correo.
- **Info. Adicional**: el sistema **no** agrega ninguna fila automática. Si
  quiere que en la proforma impresa conste que existe el anexo, agregue a su
  criterio una línea en Info. Adicional (por ejemplo, concepto `Condiciones` y
  detalle `Ver anexo adjunto`).

Las condiciones solo se editan mientras la proforma está en **borrador**, igual
que el resto del documento. No admite imágenes: el contenido se guarda como
texto y una imagen incrustada haría crecer el registro sin control.

## Plantillas

Una plantilla guarda una "foto" del **detalle de ítems**, la **información
adicional**, la **vigencia** y las **condiciones** para reutilizarla y armar una
proforma nueva más rápido. No incluye cliente ni fechas — eso se define en cada
proforma.

Para crear una: en la pestaña **Plantillas** pulsa **"Nueva plantilla"**. Se
abre un formulario propio (nombre, vigencia, detalle de ítems con buscador de
producto e información adicional por línea, e información adicional de
cabecera) — es independiente de la proforma que estés editando en ese momento.

Para usarla: en la pestaña **Plantillas** pulsa **Usar** sobre la que
necesites. Si el detalle actual ya tiene datos, se pide confirmación porque
**reemplaza** por completo el detalle, la información adicional, la vigencia y
las condiciones — no los combina. Al aplicarla, el modal cambia automáticamente a la pestaña
**Proforma** para que veas el resultado.

Para modificarla, pulsa el ícono de lápiz — abre el mismo formulario con sus
datos cargados. Eliminar una plantilla no afecta a las proformas que ya se
generaron con ella.

El IVA de cada línea de la plantilla se recalcula con la tarifa **vigente** al
usarla, no con la que tenía cuando se guardó — así una plantilla antigua no
aplica un IVA desactualizado.

Los ítems escritos a mano (que no están en el catálogo) siguen la misma regla
que en la proforma: ver la sección **Ítems libres**. Con la opción encendida se
crean como servicios en el catálogo al guardar la plantilla; con la opción
apagada solo se pueden elegir productos del catálogo, y las líneas libres que la
plantilla ya tenía guardadas se conservan.

## Enviar la proforma por WhatsApp

Desde la proforma guardada, el botón de **WhatsApp** la manda al cliente con su
PDF adjunto. Se elige la plantilla aprobada y el número (viene precargado el de
la ficha del cliente, con el código de país).

Para esto existe la plantilla del sistema **`proforma`**, que se crea en el módulo
de Plantillas de WhatsApp y rellena, en este orden, el **nombre del cliente**, el
**número de la proforma** y el **valor total**. Mientras Meta no la apruebe no
aparece en la lista. Las plantillas de enlace de pago no se ofrecen aquí: una
proforma todavía no es un cobro.

El mensaje enviado queda registrado en la conversación del cliente dentro del
Chat de WhatsApp.

## Eliminar

**Una proforma convertida no se puede eliminar.** Existe una factura que nació de
ella, y borrarla dejaría esa factura sin su origen. Anúlela si ya no aplica.

En el resto de casos la eliminación es lógica: desaparece del listado pero se
conserva en la base de datos con el usuario y la fecha.

## Permisos

Con **acceso total** se ven las proformas de toda la empresa; sin él, cada
vendedor ve solo las suyas — que suele ser justo lo que se quiere en un equipo
comercial.

Dos acciones dependen además del **nivel del usuario**, no solo del permiso:

| Acción | Requisito |
|---|---|
| **Duplicar** | Permiso de *crear* |
| **Regresar a borrador** | Permiso de *actualizar* **y** ser administrador (nivel 2) o superadministrador (nivel 3) |

## Serie y secuencial

La proforma se numera con la **serie** (establecimiento + punto de emisión) y su
**secuencial**. En el selector *Serie* del modal solo aparecen los puntos de
emisión que ya tienen configurado el secuencial del documento **Proformas** en
*Empresa → Puntos de emisión*; el resto se oculta porque no podrían numerar.

Al abrir una **proforma nueva** el sistema pide el siguiente número disponible de
esa serie y lo muestra en *Secuencial* (campo de solo lectura). Si detecta un
número faltante (hueco) en la numeración lo recupera y marca el campo en
**amarillo**; al pasar el cursor se indica el motivo.

Si la serie elegida **no tiene secuencial configurado**, o la empresa no tiene
ninguna serie disponible para proformas, el sistema **avisa apenas se abre el
modal** y **no deja guardar** hasta configurarlo. Es el mismo comportamiento que
en Facturas de Venta.

### Dos proformas no pueden quedarse con el mismo número

El número no se toma del que muestra la pantalla: al guardar, el servidor vuelve
a pedir el siguiente disponible de esa serie y **bloquea el punto de emisión**
hasta terminar de grabar. Por eso, si dos personas guardan una proforma de la
misma serie en el mismo instante, cada una recibe un número distinto aunque el
campo *Secuencial* les mostrara el mismo antes de guardar.

Además, la base de datos rechaza cualquier intento de repetir número dentro de
una serie. Si eso llega a ocurrir, el sistema avisa que **el número acaba de ser
tomado por otra proforma**: basta con volver a pulsar *Guardar* para que le
asigne el siguiente.

## Errores frecuentes

- **"La proforma debe estar aprobada para generar una factura"**: cámbiela a
  aprobada primero.
- **"Solo se pueden editar proformas en estado borrador"**: ya fue aprobada;
  anúlela y cree una nueva, o corrija en la factura resultante.
- **"No se puede eliminar una proforma ya convertida a factura"**: use anular.
- **"Secuencial no configurado"**: la serie elegida no tiene numeración para
  proformas, o no hay ninguna serie disponible. Configúrela en *Empresa → Puntos
  de emisión* antes de emitir.
- **El cliente no aparece**: regístrelo primero en Clientes, en esta misma empresa.
- **"La configuración de facturación del establecimiento no permite ítems
  libres…"**: hay líneas escritas a mano sin producto del catálogo y la opción
  *Permitir ingreso de registros libremente* está apagada. Elija un producto de la
  lista en esas líneas, o pida al administrador que encienda la opción.
- **"El código … ya existe en el catálogo de productos"**: escribió en la columna
  Código de un ítem libre un código que ya usa otro producto. Cámbielo o déjelo
  vacío para que se genere uno automático.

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

## Proformas creadas desde el CRM

En una oportunidad del **CRM**, el botón **Crear proforma** abre este módulo con
una proforma nueva y el cliente de la oportunidad ya puesto (el título del modal
dice de qué oportunidad sale). Se completa como cualquier otra proforma. Al
guardarla:

- queda **enlazada a la oportunidad**, y el valor de la oportunidad pasa a ser el
  total de la proforma;
- si después se edita la proforma (mientras esté en borrador), la oportunidad
  sigue su nuevo total;
- cada oportunidad admite **una** proforma. Si la oportunidad ya tiene una, o
  está ganada o perdida, la proforma no se guarda y se avisa el motivo.

Si la proforma se cierra sin guardar, no queda nada enlazado. Detalle en el
manual del **CRM**.

## Historial de cambios

- **1.40** (24-12-2026) — Al abrir una proforma guardada (o crearla desde una plantilla), la columna **P. Con Imp.** ya muestra el precio con IVA; antes repetía el precio sin IVA. Los totales nunca estuvieron afectados.
- **1.39** (22-12-2026) — La personalización del PDF suma tipo de hoja, tamaño de letra, ancho de columnas, cambio de lado y orden de los cuadros, y más datos que se pueden quitar.
- **1.38** (22-12-2026) — El PDF se puede personalizar por empresa en *Plantillas PDF → Personalizar*. Sin personalizar, sale igual que antes.
- **1.37** — **Ítems libres** (proforma y plantillas): el largo del concepto (máximo 300 caracteres) se revisa **al escribirlo**, con un aviso que dice cuántos caracteres sobran; antes recién fallaba al guardar. Ver *Ítems libres: productos o servicios que no están en el catálogo*.
- **1.36** — El botón del pie dice **Guardar** al abrir o recién guardar una proforma y cambia a **Actualizar** solo cuando modificas algo. Ver *Editar*.
- **1.35** — Las **plantillas** también siguen la regla de ítems libres: con *Permitir ingreso de registros libremente* encendido, un ítem escrito a mano se ofrece como «servicio libre» y se crea en el catálogo al guardar la plantilla; apagado, solo productos del catálogo (las líneas libres ya guardadas se conservan).
- **1.34** — **Ítems libres como en Facturas de Venta**: con *Permitir ingreso de registros libremente* encendido, un ítem escrito a mano se ofrece como «servicio libre» y al guardar la proforma se crea en el catálogo como servicio (así puede pasar a pedido, factura o recibo). Con la opción apagada solo se cotizan productos del catálogo; las líneas libres ya guardadas se conservan.

- **1.33** — Detalle: con la opción de Empresa → Facturación **¿Se puede editar la descripción de un producto o servicio en la factura?** encendida (viene apagada), después de elegir un producto se puede modificar su descripción solo para esa proforma, manteniendo el código. Apagada, un texto escrito sobre un producto ya elegido sin elegir otro ya no se guarda: vuelve la descripción original.
- **1.32** — Nueva pestaña **Información** en la ventana de la proforma (solo niveles 2 y 3, solo lectura): quién la creó y modificó, con fecha y hora, y sus acciones registradas. Ver la guía *Pestaña Información*.
- **1.31** — **Crear proforma desde una oportunidad del CRM**: abre una proforma nueva con el cliente puesto y, al guardarla, la deja enlazada a la oportunidad, que toma su total como valor.
- **1.30** — Los **decimales de cantidad y precio** y el logo salen del **establecimiento de la serie** de la proforma, no del primer establecimiento de la empresa: en la ventana (al elegir la serie), al guardar y en el PDF, la ficha de productos, las condiciones y el correo. La conversión a factura, recibo o pedido no cambia: sigue emitiendo por el primer establecimiento con secuencial configurado.
- **1.29** — En una proforma **aprobada, facturada, rechazada o anulada** las pestañas
  **Vigencia** y **Condiciones** del pie del modal vuelven a poder abrirse para consultar
  su contenido (y descargar el PDF de condiciones); antes quedaban bloqueadas junto con
  los campos y solo se veía Info. Adicional. Los campos siguen en solo lectura.
- **1.28** — En el modal, el total **(-) Descuento** y el descuento de cada línea muestran a su
  lado el porcentaje que representan (sobre el subtotal bruto y sobre cantidad × precio,
  respectivamente). Solo si hay descuento y solo en pantalla, no en el PDF.
- **1.27** — El IVA se calcula con la configuración de facturación (al
  subtotal o línea por línea) del establecimiento de la **serie elegida**; antes
  se tomaba la del primer establecimiento de la empresa. Al cambiar de serie los
  totales se recalculan. Redondeo corregido (98,10 × 15% = 14,72). Ver [Cómo se
  calcula el IVA](conceptos/calculo-iva).
  El PDF, la plantilla PDF, el Excel y el correo muestran el IVA **guardado** (ya no
  lo recalculan con la configuración del momento de imprimir).
- **1.26** — El **PDF** (diseño propio o plantilla de la empresa), el **Excel** y el
  total citado en el **correo** y en **WhatsApp** calculan el IVA con el modo
  configurado hoy (al subtotal o ítem por ítem), igual que las conversiones.
- **1.25** — Al convertir la proforma en **factura**, **recibo de venta** o
  **pedido**, el IVA se recalcula con el modo configurado en la empresa (al
  subtotal o ítem por ítem). Antes se copiaba el IVA grabado en la proforma, que
  podía corresponder a otra configuración.
- **1.24** — En el **celular**, las columnas **Código** y **Descripción** del
  detalle (y de las plantillas) se ven completas: la tabla se desplaza hacia los
  lados en vez de achicar las columnas hasta cortar el texto.
- **1.23** — La **cantidad** y el **precio** escritos a mano se ajustan a los
  decimales configurados para la empresa (antes se calculaba y guardaba el valor
  con todos los decimales escritos, y el PDF lo mostraba redondeado, así que el
  subtotal podía no cuadrar con cantidad × precio). El servidor también lo ajusta
  al guardar.
- **1.22** — Al elegir el cliente, el campo **Vendedor** se completa con el
  vendedor asignado en la ficha del cliente.
- **1.21** — En la ventana de filtros, la pestaña *Detalles* se llama ahora
  **Búsqueda por detalle**, y la ventana ya no tiene barra de desplazamiento
  vertical propia: se muestra completa.
- **1.20** — Corregido: el aviso **«Proforma sin guardar»** podía aparecer al
  abrir una proforma nueva aunque la anterior ya se hubiera guardado (pasaba al
  pulsar *Guardar* justo después de escribir). Si el aviso sale una última vez
  con una proforma que ya existe, elegir **Nueva proforma** lo descarta.

- **1.19** — Ya se pueden seleccionar productos y clientes cuyo nombre o código
  lleva un apóstrofo (p. ej. `PANTALLA 4.3'`, `D'ONOFRIO`). Antes el clic en el
  resultado de la búsqueda no hacía nada y no mostraba ningún aviso.
- **1.18** — Con el IVA configurado **al subtotal** (Empresa → Facturación), el IVA de
  cada línea se reajusta al guardar para que su suma sea exactamente el IVA
  calculado sobre el subtotal. En proformas con muchas líneas el PDF mostraba
  el IVA línea por línea, con unos centavos de diferencia contra el total.
- **1.17** — El botón **PDF** del documento pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. También los PDF de la ficha de
  productos y de las condiciones. Ver la guía *Descargar archivos*.

- **1.16** — El detalle de la proforma (y el de las plantillas) muestra la
  columna **Código** junto a *Descripción*. El código se puede escribir y
  también sirve para **buscar el producto**: al teclear en Código o en
  Descripción se despliega la misma lista de sugerencias. Antes el código solo
  se veía en el PDF, el Excel y la pestaña *Info Productos*. Nuevo apartado
  *Buscar el producto por código o por descripción* en *Cómo se usa*.
- **1.15** — El botón **Enviar a pedidos** ya funciona (antes solo avisaba
  "próximamente"). Genera un pedido en estado *Pendiente* con el cliente, los
  productos, las cantidades y los precios de la proforma; los datos de entrega se
  completan después en el módulo Pedidos, y con la **fecha y hora** del momento en que se
  genera. Se puede desde una proforma en **borrador**, **aprobada** o ya
  facturada —no desde una rechazada o anulada— y solo si **todos** los ítems tienen producto de
  catálogo: si hay líneas de concepto libre, no se crea nada y el sistema las
  nombra. Nueva pestaña **Pedidos** en el modal, con los pedidos generados desde
  esa proforma. Nueva sección *Enviar a pedidos*.
- **1.14** — Nuevo buscador del listado: el cuadro ya no despliega sugerencias;
  lo que se escribe se busca en todas las columnas (incluidos vendedor, total y
  los productos cotizados, cada palabra por separado y sin importar tildes),
  salvo Estado y Correo. Los filtros pasan a una **ventana propia** (botón del
  embudo, se aplican con *Aplicar*) con dos pestañas: **Proforma** (filtros por
  campo, con criterios nuevos: correo, días de vigencia, vigente/vencida,
  facturada, aprobada por el cliente, usuario, subtotal, descuento y vendedor)
  y **Detalles** (búsqueda dentro de los productos y la información adicional).
  El filtro de estado encuentra también las proformas migradas con el estado en
  mayúsculas. Los filtros activos se ven como etiquetas dentro del cuadro y la
  tabla se atenúa mientras carga.
- **1.13** — El **PDF de la proforma** muestra el **código** de cada ítem en la
  primera columna, en lugar del número de línea (1, 2, 3…), igual que el Excel.
  Las celdas del detalle **parten el texto en varias líneas** cuando no cabe en
  su columna, así que un código o una descripción larga ya no se recorta ni pisa
  la columna siguiente. Las **observaciones y la información adicional** pasan a
  imprimirse **a la izquierda del bloque de totales**, a su misma altura. Nueva
  sección *El PDF de la proforma*. En *Serie y secuencial* se explica qué impide
  que dos proformas terminen con el mismo número.

- **1.12** — El listado se puede **ordenar por hasta tres columnas a la vez**:
  Shift+clic en el título de la segunda columna la encadena a la primera (por
  ejemplo *Estado* y, dentro de cada uno, la *Fecha*). Cada encabezado activo
  muestra un número con su prioridad. Nueva sección *Ordenar el listado*.

- **1.11** — El botón **Duplicar** ya funciona (antes solo avisaba "próximamente").
  Crea una copia en borrador con número nuevo de la misma serie y fecha de hoy,
  copiando cliente, ítems, condiciones e información adicional, y deja el modal
  abierto sobre la copia. Nuevo botón **Regresar a borrador** junto a *Anular*,
  que reabre una proforma aprobada para editarla conservando su número; es solo
  para **administrador y superadministrador**. Nuevas secciones *Duplicar* y
  *Regresar a borrador*.

- **1.10** — El número del documento puede numerarse **por fecha de emisión**,
  reiniciando el correlativo cada año o cada mes (`202600017`, `202609017`). Se
  activa por punto de emisión en **Empresa → Secuenciales**; por defecto sigue
  siendo el correlativo corrido de siempre.

- **1.9** — Nueva sub-pestaña **Condiciones** (junto a Vigencia): editor de texto
  con formato para las condiciones adicionales de la cotización. No se imprimen en
  la proforma: se generan como un **PDF anexo aparte**, descargable desde la misma
  pestaña, que acompaña siempre a la proforma al enviarla por correo (y por
  WhatsApp como segundo mensaje, cuando Meta lo permite).
  Las **plantillas** también guardan las condiciones y las precargan al usarlas.
  El sistema no agrega filas a Info. Adicional; esa referencia la escribe el
  usuario si la quiere.
- **1.8** — La proforma respeta la **configuración de la empresa** (decimales de
  cantidad, decimales de precio y modo de cálculo del IVA), la misma que usan las
  facturas de venta; antes usaba decimales fijos y sumaba el IVA siempre línea por
  línea. Los cálculos redondean a 2 decimales en cada paso, igual que en facturas, y
  el **PDF** y el **Excel** muestran el mismo pie de totales que la pantalla
  (Subtotal, subtotales por tarifa, descuento e IVA por tarifa) leyendo los valores
  guardados en vez de recalcularlos. Nueva sección *Decimales y cálculo del IVA*.
- **1.7** — El **PDF de la proforma** muestra los valores exactamente como se ven
  en pantalla: precio unitario con 4 decimales (antes se redondeaba a 2), subtotal
  de línea calculado igual que el modal (cantidad × precio − descuento) y el bloque
  de totales con el mismo desglose: **Subtotal**, un **Subtotal por cada tarifa de
  IVA**, el **(-) Descuento** y un **(+) IVA por cada tarifa**. El IVA ya no se
  deduce restando totales, se suma por línea.
- **1.6** — En el **PDF de la proforma** el logo de la empresa ocupa todo el
  espacio superior izquierdo: a lo ancho hasta donde arranca la tarjeta
  "PROFORMA" y a lo alto hasta el nombre de la empresa. La imagen se ajusta
  dentro de ese recuadro sin deformarse, así que un logo horizontal (proporción
  ancha) es el que mejor aprovecha el espacio.
- **1.5** — Se documenta la **serie y el secuencial**: solo se ofrecen series con
  numeración de proformas configurada, y el sistema avisa y bloquea el guardado
  cuando no la hay (incluido el caso de no tener ninguna serie disponible).
- **1.4** — Pestaña **Plantillas**: guarda detalle + información adicional +
  vigencia como plantilla reutilizable y la aplica para armar proformas más
  rápido.
- **1.3** — Pestaña **Info Productos** (catálogo con imagen por línea), campo de
  información adicional por producto persistido, y ficha de productos con
  imágenes como adjunto opcional del correo.
- **1.2** — Se agrega el botón **Excel** para exportar la proforma a `.xlsx`.
- **1.1** — Se documenta el envío de la proforma por WhatsApp y la plantilla del
  sistema `proforma`.
- **1.0** — Versión inicial.
