---
titulo: Inventario
resumen: Existencias por bodega y kardex con todos los movimientos de cada producto.
categoria: Inventario
ruta_modulo: modulos/inventario
tipo: modulo
visibilidad: todos
etiquetas: inventario, stock, existencias, kardex, movimientos, ajuste, entradas, salidas, bodega, costo, buscar movimientos, buscador, filtros, filtrar movimientos, buscar por lote, buscar por serial, movimientos por bodega, chips, buscar por codigo de barras, buscar por bodega, buscar movimientos de una factura, buscar por mes, imprimir movimiento, pdf del movimiento, comprobante de movimiento, ficha del movimiento, imprimir registro, imprimir un movimiento, asiento del ajuste, contabilidad del ajuste, merma, faltante, sobrante, perdida de inventario, baja de inventario, asiento contable inventario, buscar por observacion, observacion de la carga, buscar carga de inventario, columna observaciones, editar movimiento, no se puede editar, candado, solo lectura, modificar movimiento, anular movimiento, movimiento bloqueado, costo del producto, costo de la ficha, costo unitario del ajuste, entrada con costo, costo en cero, encerar, encerar existencias, encerar inventario, dejar stock en cero, poner stock en cero, borrar existencias, inventario en cero, reiniciar inventario, empezar inventario de cero, inventario fisico, revertir encerado, corregir cantidad, cantidad equivocada, cajas a unidades, corregir compra, corregir consignacion, corregir ingreso
version: 1.19
orden: 20
estado: activo
---

El módulo de **Inventario** responde dos preguntas: *cuánto tengo* de cada
producto y *por qué* tengo esa cantidad. Lo primero es el **stock**; lo segundo,
el **kardex**.

## Stock y kardex

- **Stock**: la existencia actual de cada producto en cada bodega. Es una foto.
- **Kardex**: el historial de movimientos que llevó a esa cantidad, con su costo.
  Es la película.

Cuando el stock no cuadra, la respuesta siempre está en el kardex.

## Buscar y filtrar los movimientos

Arriba de la tabla hay un solo grupo: el botón del **embudo**, el cuadro de
búsqueda y los botones de columnas, PDF y Excel. Al lado queda el interruptor
**Ver anulados**, que muestra solo los movimientos anulados.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en: fecha (tal como se ve, *02-09-2026*, o
al revés, *2026-09*, para un mes entero), producto y su código, cantidad, lote,
fecha de caducidad, NUP/serial y observaciones. Puede escribir varias palabras en
cualquier orden y no importan mayúsculas ni tildes. Para limpiar, borre el texto
o pulse Escape en el cuadro. Mientras busca, aparece un **círculo girando** al
final del cuadro y la tabla se ve atenuada.

Las observaciones llevan el número del documento que originó el movimiento
(*Salida por Factura # 001-101-000000127*, *Ingreso por Compra #015-915-000066550*),
así que escribir ese número trae todos los movimientos de ese documento.

En los movimientos que vienen de una **carga de inventario**, la búsqueda también
encuentra la **observación general de la carga** (la que se escribe al importarla
o se corrige luego en *Cargas de inventario*): escribir *conteo bodega norte* trae
todos los movimientos de esa carga. De las cargas migradas del sistema anterior
cuenta solo su referencia. Lo mismo vale para el filtro **Observaciones** de la
ventana de filtros y para `obs:` en el cuadro (por ejemplo `obs:"bodega norte"`, o
`-obs:norte` para excluirlos).

**Columna Obs.** Muestra el texto en varios renglones en vez de cortarlo en una
sola línea: arriba la observación del movimiento y, si viene de una carga de
inventario, debajo en gris (con el ícono de caja) la observación general de la
carga. Cada una ocupa hasta dos renglones; el texto completo aparece al dejar el
cursor sobre la celda. En el PDF y el Excel van las dos juntas, separadas por
« · ».

**Lo que NO entra en la búsqueda libre, y dónde buscarlo:**

| Dato | Dónde se busca |
|------|----------------|
| Bodega | Selector *Bodega* de la ventana de filtros, o `bodega:central` en el cuadro |
| Unidad de medida | Selector *Unidad de medida*, o `medida:unidad` |
| Usuario | Selector *Usuario*, o `usuario:carlos` |
| Código de barras del producto | `barras:7861234567890` en el cuadro |
| Código auxiliar del producto | `auxiliar:ABC-12` en el cuadro |
| Tipo (entrada / salida) y Origen | Ventana de filtros |

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios.
Llene los que necesite y pulse **Aplicar**; nada se aplica hasta ese momento.
La ventana solo se cierra con la X, Cancelar, Aplicar o Limpiar filtros.

| Bloque | Filtros |
|--------|---------|
| Movimiento | Fecha del movimiento (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), tipo (entrada / salida), origen (factura de venta, compra, ajuste manual…), bodega, usuario, unidad de medida, observaciones |
| Producto | Producto, código, categoría |
| Lote y serie | Lote, NUP / serial, fecha de caducidad, con o sin lote, con o sin NUP / serial |
| Valores | Cantidad, costo unitario y costo total (cada uno con mínimo y máximo) |

El selector de *Origen* lista solo los orígenes que ya tienen movimientos en la
empresa, y *Categoría* solo las categorías de productos con movimientos. La
*Cantidad* se filtra sin signo, igual que se ve en la columna (una salida de 5
unidades es cantidad 5).

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**. La **×** quita solo ese filtro, y con el cuadro vacío la tecla
**Retroceso** quita el último. Los botones de **PDF** y **Excel** exportan con
la misma búsqueda y filtros que haya en pantalla.

## De dónde salen los movimientos

Casi ningún movimiento se registra a mano: los generan otros módulos.

| Movimiento | Lo origina |
|------------|------------|
| Entrada | Procesar las entradas de una **compra** |
| Salida | Emitir una **factura de venta** o un recibo |
| Entrada | Una **nota de crédito** de venta (devolución del cliente) |
| Entrada / salida | Traslados entre bodegas |
| Entrada / salida | **Ajuste manual** |

Por eso, si el stock de un producto está mal, lo primero es mirar qué documento
generó el movimiento equivocado, no corregir el número a mano.

## Qué movimientos se pueden editar o anular

En el listado, un **candado** gris junto a la fecha marca los movimientos que no
se pueden editar desde aquí; al dejar el cursor encima se ve el motivo. Al
abrirlos, la ventana queda en **solo lectura**, sin el botón *Guardar Cambios*, con
el motivo en un aviso amarillo.

Un movimiento **se puede editar** cuando se cumple todo esto:

| Condición | Si no se cumple |
|-----------|-----------------|
| Es un **ajuste manual** de este módulo | Si lo generó un documento (factura, nota de crédito, compra, carga de inventario, transferencia, consignación, orden de taller…), se corrige desde ese documento |
| La fecha está en un **período contable abierto** | Hay que reabrir el período en Periodos Contables |
| Usted tiene acceso a la **bodega** del movimiento | Pida acceso a esa bodega |
| No está **anulado** | Primero hay que habilitarlo |
| Tiene permiso de **modificar** en Inventario | La ventana se abre en solo lectura |

Excepciones:

- Si el **documento de origen ya fue eliminado** (factura, nota de crédito o de
  débito, recibo, compra o nota de crédito de compra), su movimiento queda libre
  para corregirlo o anularlo aquí. Lo que **no** se puede es **habilitar** de nuevo
  un movimiento anulado de un documento eliminado: volvería a mover el stock por un
  documento que ya no existe.
- Los movimientos de una **compra** no se editan, pero sí se pueden **anular**
  desde aquí.
- Los que vienen de la **migración** o de un **saldo inicial** no se editan ni se
  anulan: si la cantidad está mal, se corrige con un ajuste nuevo.

El botón **Anular** aparece solo cuando el movimiento se puede anular (y con
permiso de eliminar). Al guardar, el sistema revisa además que el stock no quede
negativo.

### Editar un movimiento de compra, consignación, reingreso o factura

Los movimientos de una **compra** (o nota de crédito de compra), una **consignación**,
el **reingreso** de una facturación de consignación y una **factura de venta** se pueden
editar aquí **en todo menos el producto y el tipo de movimiento** (entrada/salida), p. ej.
cuando se ingresaron **6** y eran **6 cajas de 25 = 150 unidades**. Hace falta permiso de
**modificar** en el módulo de ese documento (Compras, Consignaciones, Facturación de
consignaciones o Facturas de venta); sin él, la ventana se abre en solo lectura.

Al abrirlo sale un aviso azul y quedan abiertos: **bodega, cantidad, unidad, costo
unitario, lote, caducidad, NUP y observaciones**.

- **Cantidad y costo** se escriben en la **unidad elegida** y se guardan en la del
  producto: 6 CAJA X25 a 10,00 la caja = 150 unidades a 0,40.
- **Costo vacío**: se mantiene el **costo total** del movimiento y se reparte entre la nueva
  cantidad, así los asientos siguen cuadrando.
- **Si cambia el costo total** de una consignación, un reingreso o una factura, el asiento
  de ese documento se armó con el costo anterior y **no se rehace solo**: al guardar sale
  un aviso para revisarlo o rehacerlo desde el documento. En la compra, el asiento sale de
  la factura del proveedor y no depende de esto.
- **Bodega**: se actualiza el stock de las dos bodegas.

Solo cambia el **inventario**: el documento conserva sus cantidades, saldos, PDF y XML (en
la compra, lo *enviado a inventario* sí se ve corregido). Corrija primero la **compra** (la
entrada) y después las salidas, o la bodega quedaría en negativo y no se permite (si ya está en negativo, se permite la corrección que no lo empeora; el motivo de un rechazo se muestra en el aviso). Tampoco
se permite con el período contable cerrado. En *Reporte de Inventarios* → Movimientos →
detalle del movimiento se puede corregir la cantidad y el costo del mismo modo.

## Ajuste manual

El ajuste sirve para cuadrar el sistema con la realidad física: mercadería
dañada, faltantes tras un conteo, sobrantes. Registra un movimiento con su
motivo, de modo que quede el rastro de quién ajustó y por qué.

Un ajuste no es un atajo para corregir un error de otro documento: si la compra
entró mal, corrija la compra.

El ajuste manual **no registra NUP / series**. Las series se registran con una
**carga de inventario** de entrada o salida, una compra o una importación. Al
editar un movimiento que ya tiene NUP, la ventana lo muestra (sin poder cambiarlo)
y lo conserva al guardar.

Para cuadrar muchos productos tras un conteo físico, use una **carga de
inventario de tipo Ajuste**: se escribe lo contado y el sistema registra solo la
diferencia.

### Costo unitario del ajuste

- En una **entrada**, al elegir el producto el campo **Costo Unitario** se llena
  con el **costo de la ficha del producto** (el que se ve y se edita en
  Productos). Si actualizó ese costo, la siguiente entrada ya lo propone. Se puede
  cambiar antes de guardar; el kardex graba el valor que quede en el campo.
- Si el producto no tiene costo en su ficha, el campo queda vacío.
- En una **salida** el campo queda vacío: el sistema la valora al **costo
  promedio** del producto en esa bodega. Al pasar de Entrada a Salida, el costo
  propuesto se borra solo; uno escrito a mano se respeta.

## Asiento contable del ajuste

Cada ajuste registrado en este módulo (desde la ventana, la importación CSV o la
ventana de ajuste de la pestaña **Existencias** del Reporte de Inventarios) genera su
**asiento contable** a costo, para que la cuenta de Inventario siga al stock:

| Ajuste | Debe | Haber |
|--------|------|-------|
| Entrada (sobrante) | Inventario | Sobrante de inventario |
| Salida (faltante, merma, daño) | Faltante / merma de inventario | Inventario |

- **Importe**: cantidad × costo unitario. En una **salida sin costo unitario**, el
  sistema toma el **costo promedio** del producto en esa bodega y lo deja grabado
  en el kardex, para que el movimiento y el asiento no queden en cero.
- **Cuentas**: se configuran en **Configuración Contable → Ajustes de
  Inventario**. Si no se pone una cuenta de Inventario propia, se usa la de
  *Ventas con Factura*.
- **Sin cuentas configuradas**, el ajuste se guarda igual y queda pendiente: el
  asiento se genera solo en cuanto se configuren las cuentas (al abrir el módulo
  o desde Estados Financieros).
- **Editar** el ajuste actualiza su asiento; **anularlo** anula el asiento y
  **habilitarlo** lo vuelve a generar. Si el período contable del asiento está
  cerrado, el ajuste no se puede editar ni anular.
- El asiento se ve en la pestaña **Asiento contable** de la ventana del
  movimiento (solo para quien tiene acceso a Contabilidad → Asientos Contables;
  con permiso de modificar asientos, se puede corregir ahí mismo) y en **Asientos
  Contables**, con el origen *Ajuste de inventario* y el número **AI-000001**,
  **AI-000002**… Si el movimiento no tiene asiento, la pestaña dice por qué (falta
  una cuenta, no tiene costo, es de otro documento, está anulado…). Al abrirla, si
  las cuentas ya están configuradas, el asiento que faltaba se genera en ese
  momento. La pestaña se puede ocultar con el engranaje junto a las pestañas.
- **No generan asiento**: los ajustes registrados antes de existir esta función,
  los que hace la ficha de un **Producto** al cambiar su stock, las **cargas de
  inventario**, las importaciones y los saldos iniciales.
- Se puede apagar en **Configuración Contable → Módulos que contabilizan →
  Ajustes de Inventario**.

## Encerar existencias (dejar el stock en cero)

Sirve para empezar de cero, por ejemplo antes de cargar un **inventario
físico**: deja en **cero**, a una **fecha de corte**, el saldo de cada producto
de una, varias o todas las bodegas.

**Quién puede**: solo los **administradores (nivel 2 y 3)** con permiso de
crear en Inventario. Para el resto, el botón no aparece y el servidor rechaza la
acción.

**Cómo se usa**

1. Pulse **Encerar existencias** (botón rojo junto a *Nuevo*).
2. Elija la **fecha de corte**, las **bodegas** (o marque *Todas las bodegas*) y
   escriba el **motivo** en la observación.
3. Pulse **Previsualizar**: muestra cuántos productos y movimientos se
   generarán, las unidades que salen y entran, el valor de las salidas y el
   detalle por bodega, producto, lote y NUP. Todavía no se graba nada.
4. Escriba **ENCERAR** en la casilla de confirmación y pulse **Encerar
   existencias**.

**Qué hace**

- No borra nada: por cada producto / bodega / lote / NUP con saldo distinto de
  cero a la fecha de corte registra en el kardex un movimiento que lo compensa:
  una **salida** si el saldo es positivo y una **entrada** si es negativo.
- Esos movimientos llevan la fecha de corte (al cierre del día), el origen
  **Encerado de existencias** y la observación *Encerado de existencias #N al
  dd-mm-aaaa: motivo*. Se valoran al costo promedio de entradas del producto en
  esa bodega.
- **No genera asiento contable.**
- Los movimientos **posteriores** a la fecha de corte se mantienen: si encera al
  31 de diciembre y en enero hubo ventas, el stock de hoy queda igual a lo que se
  movió desde enero.
- Un movimiento de encerado no se edita ni se anula uno por uno: se revierte el
  encerado completo.

**Revertir**

En la pestaña **Historial** de la misma ventana están todos los encerados, con
quién y cuándo los hizo. **Revertir** pide un motivo y anula todos los
movimientos de ese encerado: el stock vuelve a como estaba. Si hay un encerado
**posterior** que comparte bodegas con él, primero hay que revertir ese.

**Límites**: la fecha de corte no puede ser futura ni estar en un período
contable cerrado (tampoco para revertir), y cada encerado admite hasta 2.500
productos/bodega con saldo; si son más, encere menos bodegas a la vez.

## Imprimir un movimiento

Abra el movimiento desde el listado. Arriba de la ventana, antes de las
pestañas, está la barra de acciones con el botón rojo de **PDF**: genera el
*comprobante del movimiento* y lo descarga.

El comprobante es una hoja A4 vertical con los datos de la empresa y su logo, el
número del movimiento (*MOV-000123*) y:

| Bloque | Contiene |
|--------|----------|
| Datos del movimiento | Fecha, tipo (entrada / salida), origen y bodega |
| Producto | Código, descripción y unidad de medida |
| Cantidades y costos | Cantidad con su signo, costo unitario, costo total, stock anterior y posterior |
| Trazabilidad | Lote, fabricación, caducidad y NUP / serial, solo si el movimiento los tiene |
| Observaciones | El motivo registrado |
| Registro | Quién lo registró y cuándo; si está anulado, también quién lo anuló y cuándo |

Al pie hay tres líneas de firma —**Realizado por**, **Aprobado por** y **Recibí
conforme**— para usarlo como respaldo físico de una entrega o de un ajuste.

El botón solo aparece con un movimiento ya guardado: mientras registra uno
nuevo, la barra avisa que primero hay que guardarlo.

Un movimiento **anulado** también se imprime, y el comprobante lleva una franja
roja *MOVIMIENTO ANULADO - NO AFECTA EL STOCK ACTUAL* para que no se confunda
con uno vigente.

Este comprobante es un **documento interno**: no es un comprobante autorizado
por el SRI, y así lo dice su pie de página.

## Solo productos inventariables

Únicamente los productos marcados como **inventariables** en su ficha generan
movimientos. Un servicio, o un producto no inventariable, se factura sin
problema pero no aparece en el kardex ni tiene stock.

## Caducidad que se propone al elegir un lote

Al elegir un lote en una factura, consignación, transferencia, POS, orden de
producción o encerado, el sistema propone la **caducidad principal del lote**:
la fecha con la que entró la mayor cantidad de ese lote (si empatan, la de la
primera entrada). Un lote del fabricante tiene una sola caducidad, pero algunos
quedaron registrados con variantes (el fin del mes, una fecha suelta o, en lo
migrado sin vencimiento, la fecha del movimiento); antes se proponía la variante
más tardía y el documento la grababa. Si ninguna entrada del lote tiene
caducidad, se propone la que ya tenía. Es la misma fecha que muestra el Reporte
de Inventarios en *Lote + caducidad*.

## Errores frecuentes

- **"Falta aplicar el SQL … inventario_encerados"**: el botón *Encerar existencias* necesita su tabla; hay que ejecutar ese SQL en la base de datos.
- **"Primero revierta el encerado #N"**: hay un encerado posterior en alguna de las mismas bodegas; reviértalo primero.
- **"…su fecha corresponde a un período contable cerrado"**: el ajuste o el movimiento es de un mes cerrado en Periodos Contables. No se puede registrar, modificar, anular ni habilitar desde aquí; registre el ajuste en el período abierto o pida que reabran el mes.
- **Compré y el stock no subió**: registrar la compra no mueve el stock. Hay que
  **procesar las entradas** y, antes, vincular cada línea con un producto del
  catálogo.
- **El producto no aparece en el kardex**: no está marcado como inventariable.
- **El stock está en la bodega equivocada**: revise la bodega elegida al procesar
  la entrada.
- **El costo del kardex no es el que esperaba**: el costo entra con el documento
  que originó el movimiento; revise el precio de esa compra.
- **El ajuste no tiene asiento contable**: faltan las cuentas en Configuración
  Contable → Ajustes de Inventario (el aviso de Estados Financieros dice cuál), el
  ajuste no tiene costo, o *Ajustes de Inventario* está apagado en Módulos que
  contabilizan.

## Historial de cambios

- **1.19** — Los movimientos de **compra, consignación, reingreso de facturación de consignación y factura de venta** se pueden **editar** aquí en todo menos el producto y el tipo (bodega, cantidad, unidad, costo, lote, caducidad, NUP, observaciones), con permiso de modificar el módulo de ese documento. Cantidad y costo en la unidad elegida (6 cajas = 150 unidades). Solo cambia el inventario; si cambia el costo total, avisa que el asiento del documento no se rehízo.
- **1.18** — Al elegir un lote, la caducidad propuesta es la **principal del lote** (la de la mayor cantidad entrada), no la fecha más tardía registrada: las ventas, consignaciones, transferencias y encerados nuevos ya no copian variantes de la caducidad.
- **1.17** — Nuevo botón **Encerar existencias** (solo niveles 2 y 3): deja en cero, a una fecha de corte, el stock de las bodegas elegidas con movimientos de compensación (sin asiento contable), con vista previa, confirmación e historial para **revertir** el encerado completo. **Requiere ejecutar** `database/2026-11-18_inventario_encerados.sql`.
- **1.16** — El saldo de cada bodega se toma **siempre del Kardex**, sea cual sea el proceso que movió el stock. Corregidos tres casos en que quedaba distinto: un ajuste de entrada sobre saldo negativo lo dejaba en 0, con **lotes obligatorios** se guardaba el saldo de un solo lote como saldo de la bodega, y al editar una factura o recibo con dos líneas del mismo producto el saldo quedaba corrido.
- **1.15** — Al anular un movimiento cuando el stock ya se consumió, el saldo de la bodega queda en el valor real (negativo, igual que el Kardex) y no en 0. Editar un ajuste cambiando de producto o de bodega actualiza **las dos** bodegas (antes la anterior conservaba el movimiento). La importación de ajustes por CSV es **todo o nada** y ya no acepta columnas de vínculo con documentos. Dos anulaciones simultáneas del mismo movimiento ya no devuelven el stock dos veces.
- **1.14** — Ya no se puede **habilitar** un movimiento anulado cuyo documento de origen está eliminado. Corregido: los movimientos de una **compra** se reconocían como «de un documento eliminado» mirando otra compra (la del mismo número que la línea), así que a veces quedaban libres para editarlos aquí con la compra vigente, o al revés.
- **1.13** — En un ajuste de **entrada**, el **Costo Unitario** se llena solo con el
  costo de la ficha del producto al elegirlo (antes salía vacío y, si no se escribía,
  la entrada quedaba con costo 0). Las salidas siguen valorándose al costo promedio.
- **1.12** — Se ve de antemano qué movimientos se pueden editar: **candado** en el
  listado con el motivo al pasar el cursor, y la ventana se abre en **solo lectura**
  con el motivo cuando no se puede editar (antes había que intentar guardar para
  enterarse). **Anular** aparece solo si el movimiento se puede anular, y *Guardar
  Cambios* solo con permiso de modificar.
- **1.11** — El buscador encuentra también la **observación general de la carga de
  inventario** en los movimientos de esa carga (también con el filtro Observaciones
  y con `obs:`), y la columna **Obs.** la muestra
  debajo de la del movimiento. La columna Obs. es más ancha y muestra el texto en
  varios renglones (antes se cortaba en una línea de 150 px).
- **1.10** — Los ajustes y las ediciones, anulaciones y habilitaciones hechas desde Inventario respetan los períodos contables cerrados. Antes el movimiento se guardaba igual y su asiento simplemente no se generaba.
- **1.9** — Los **ajustes** del módulo generan su **asiento contable** a costo
  (Inventario contra Sobrante o Faltante / merma), con las cuentas de
  Configuración Contable → Ajustes de Inventario. Una salida sin costo unitario se
  valora al costo promedio. Nueva pestaña **Asiento contable** en la ventana del
  movimiento. Ver *Asiento contable del ajuste*.
- **1.8** — Corregido: en el buscador de producto al registrar un movimiento,
  algunos productos aparecían en la lista pero no se podían seleccionar (los que
  tienen comillas en el nombre, como `TUBO 1/2"`, o no tienen código). Además, el
  stock del lote de un movimiento anterior ya no se queda guardado al abrir otro.

- **1.7** — El botón **PDF** del documento pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **1.6** — La ventana de un movimiento tiene arriba una **barra de acciones** con
  el botón de **PDF**: imprime el comprobante de ese movimiento (datos, cantidades
  y costos, trazabilidad, observaciones, quién lo registró y tres líneas de firma).
  Los movimientos **anulados** también se imprimen, con una franja roja que lo
  advierte. Además, el botón de **PDF del listado** vuelve a funcionar: antes
  respondía *"Error al generar PDF"* siempre, porque usaba un generador que no está
  instalado; ahora usa el mismo del resto del sistema y **descarga** el archivo. Y
  ese PDF ya respeta **todos** los filtros de la pantalla: el de **tipo (entrada /
  salida)** se perdía por el camino y el archivo salía con entradas y salidas
  mezcladas aunque en pantalla se viera solo una de las dos.

- **1.5** — El cuadro de búsqueda queda para fecha, producto y código, cantidad, lote,
  caducidad, NUP y observaciones. **Bodega**, **unidad de medida** y **usuario** pasan a
  buscarse desde sus selectores de la ventana de filtros (o con `bodega:`, `medida:` y
  `usuario:`), y los **códigos de barras y auxiliar** con `barras:` y `auxiliar:`. La fecha
  ahora también se encuentra escrita al revés (`2026-09` para todo el mes). Y la búsqueda
  responde más rápido: ya no formatea la fecha, la caducidad y la cantidad de todos los
  movimientos cuando lo que se escribe son letras, y resuelve el producto una sola vez en
  el catálogo en lugar de hacerlo movimiento por movimiento.

- **1.4** — La ventana de ajuste manual ya no ofrece "Registrar seriales
  individuales (NUP)": las series escritas ahí nunca se guardaban. Al editar un
  movimiento que tiene NUP, este se muestra y se conserva (antes, guardar la
  edición lo borraba).
- **1.3** — Nuevo buscador de movimientos: el cuadro ya no despliega
  sugerencias; lo que se escribe se busca en todas las columnas del listado
  (fecha, producto, bodega, cantidad, medida, lote, caducidad, NUP, usuario y
  observaciones), salvo Tipo y Origen. Los filtros pasan a una **ventana propia**
  (botón del embudo, se aplican con *Aplicar*) con criterios nuevos: categoría
  del producto, observaciones, fecha de caducidad, con/sin lote, con/sin NUP,
  cantidad, costo unitario y costo total. Los filtros activos se ven como
  etiquetas dentro del cuadro y la tabla se atenúa mientras busca. Además, los
  botones de **PDF** y **Excel** ahora respetan la búsqueda y los filtros
  (antes exportaban sin ellos).
- **1.2** — Si la base todavía no tiene los índices de los selectores "Origen" y
  "Usuario", el módulo ya no abre **más lento** que antes de la versión 1.1: la
  búsqueda por índice sin su índice releía el kardex una vez por cada usuario
  (medido: 2,4 s con 300.000 movimientos), y ahora en ese caso se hace una sola
  pasada. **Requiere ejecutar** `database/20260916_reporte_inventarios_indices_ajuste.sql`,
  que reemplaza al SQL de la versión 1.1; con él los selectores cargan en ~1 ms.
- **1.1** — El módulo **abre más rápido**. Los selectores "Origen" y
  "Usuario" del filtro se llenaban recorriendo todos los movimientos de
  kardex de la empresa; ahora se resuelven por índice. **Requiere ejecutar**
  `database/20260914_indices_reporte_inventarios_arranque.sql`; sin él el
  módulo funciona igual, solo que sin la mejora de velocidad.
- **1.0** — Versión inicial.
