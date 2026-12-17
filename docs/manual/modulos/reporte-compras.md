---
titulo: Reporte de compras
resumen: Compras del periodo con filtros por proveedor y producto, agrupables y exportables.
categoria: Reportes
ruta_modulo: modulos/reporte_compras
tipo: modulo
visibilidad: todos
etiquetas: subtotal, iva, total, tarjetas de totales, tipo de documento, columna tipo, reporte de compras, compras, cuanto compre, fila de totales, total al final de la tabla, no sale el total en pantalla, suma de la tabla, total en el excel, por proveedor, por producto, gasto, exportar, pdf, excel, establecimientos, sucursales, matriz, mismo ruc, consolidado por ruc, boton buscar, boton mostrar, no se actualiza, no cambia al elegir, hay que pulsar buscar, hay que pulsar mostrar, donde esta el boton mostrar, boton amarillo, filtros sin aplicar, grafico, ocultar grafico, acordeon, mostrar grafico, personalizar, columnas, ocultar columnas, pdf vertical, pdf horizontal, orientacion del pdf, detalle del documento, panel lateral, clic en la fila, otros rubros, propina, servicio 10%, tasa de pernoctacion, hotel, restaurante, valores de terceros, bomberos, tasa de basura, planilla de luz, el total no cuadra con las bases, base mas iva no da el total, liquidacion de compra, liquidaciones, no salen las liquidaciones, no aparecen las liquidaciones
version: 1.13
orden: 20
estado: activo
---

El **reporte de compras** muestra qué se compró en el periodo, a quién y de qué.
Es el espejo del reporte de ventas.

## Filtros

| Filtro | Para qué |
|--------|----------|
| Tipo de documento | Un solo tipo (factura, nota de venta, liquidación de compra, nota de crédito, nota de débito, etc.) o **Todas las compras**, donde las notas de crédito restan |
| Fecha desde / hasta | El periodo a consultar |
| Proveedor | Compras a un proveedor concreto |
| Producto | Compras de un producto concreto |

Se combinan entre sí para acotar la consulta.

El reporte incluye las compras registradas **y las liquidaciones de compra** que
emite la empresa (tipo 03), siempre que estén autorizadas, aprobadas o
contabilizadas. Las liquidaciones en borrador o anuladas no se cuentan. Al hacer
clic en una liquidación se abre su propio detalle.

**El reporte solo se consulta al pulsar Mostrar** (abajo a la derecha de la tarjeta de filtros, o Enter en el formulario).
Cambiar un filtro —tipo de documento, agrupación, año, mes, fechas,
establecimientos, proveedor, producto, info adicional o los botones de
limpiar— no actualiza la tabla: el botón **Mostrar se pone en ámbar** para avisar
que hay filtros sin aplicar. Así se pueden ajustar varios filtros seguidos y
lanzar una sola consulta.

El selector **Tipo de documento** empieza siempre con **Todas las compras** y
luego ofrece únicamente los tipos que ya tienen compras registradas en la
empresa (por ejemplo facturas, notas de crédito o notas de venta). Un tipo de
documento del que aún no se ha registrado ninguna compra no aparece en la lista.

## Consolidar varios establecimientos (solo desde la matriz)

Cuando un mismo RUC tiene varios establecimientos registrados como empresas
distintas (matriz y sucursales), el reporte muestra por defecto solo las compras
de la empresa activa. Desde la **matriz** aparece el filtro **Establecimientos**,
el mismo que tienen Cuentas por Cobrar, Cuentas por Pagar y el Reporte
Consolidado:

- **Solo este (matriz)**: comportamiento normal.
- **Consolidado (N establec.)**: junta las compras de todos los establecimientos
  del mismo RUC a los que el usuario tiene acceso. Tarjetas, tabla, gráfico, PDF
  y Excel consolidan de la misma forma; las agrupaciones (por proveedor,
  producto, fecha o mes) suman los establecimientos en una sola fila.

Reglas:

- El filtro **solo aparece en la matriz** del grupo (la empresa marcada como
  matriz en *Empresas*) y solo si existe al menos otro establecimiento accesible.
- En el **detallado**, cada comprobante lleva un **badge con el código del
  establecimiento** (001, 002, …) delante del número. En el PDF y el Excel del
  detallado se agrega la columna **Estab.** y el encabezado indica *Alcance:
  Consolidado por RUC*.
- Los filtros **Proveedor** y **Producto** se cruzan entre establecimientos por
  identificación y por código de producto (cada establecimiento tiene su propia
  lista).
- El selector **Tipo de documento** lista los tipos con compras de la empresa
  activa; en consolidado, un tipo que solo exista en una sucursal se consulta
  con "Todas las compras".
- En la agrupación **por producto**, un mismo producto puede aparecer una vez
  por establecimiento si su código no coincide entre ellos.
- Cada establecimiento se filtra por **su propio ambiente** (producción o
  pruebas), no por el de la matriz.

## Tarjetas de totales: Subtotal, IVA, ICE y Total

En el pie de la tarjeta de filtros, junto al número de comprobantes, el reporte
muestra:

| Tarjeta | Qué suma |
|---------|----------|
| **Subtotal** | El subtotal general sin impuestos de los comprobantes, de todas las tarifas juntas (0 %, exento y con IVA). |
| **IVA** | El IVA de los comprobantes. |
| **ICE** | El ICE de los comprobantes. |
| **Total** | Lo que se paga al proveedor: subtotal, impuestos, otros rubros y valores de terceros. |

- Con **Todas las compras**, las notas de crédito restan.
- El desglose por tarifa (base 0 % y base con IVA) sigue en las columnas de la
  tabla, en el Excel y en el PDF.
- El PDF lleva bajo el encabezado una banda con los mismos indicadores
  (comprobantes, subtotal, IVA, total y el ICE cuando hay).

## Columna Tipo del detallado

En la vista detallada, la columna **Tipo** va justo después de **Nro Documento** y
dice qué comprobante es cada fila (factura, nota de venta, liquidación de compra,
nota de crédito, nota de débito, etc.). Va en ese orden en pantalla, Excel y PDF, y
se puede ocultar con **Personalizar**.

## Agrupación

Los resultados se agrupan por proveedor, producto o periodo, según lo que se
quiera responder: *a qué proveedor le compro más*, *qué producto me está costando
más este año*, *cómo evoluciona el gasto mes a mes*.

**Fila de totales**: todas las vistas terminan con una fila **TOTAL** (en gris, al
pie de la tabla) que suma las filas mostradas: bases, IVA, ICE, otros rubros, gran total y, según
la vista, el número de comprobantes, la cantidad comprada o las retenciones. Respeta
todos los filtros y coincide con las tarjetas de arriba. El **Excel** trae la misma
fila al final y el PDF la suya (*TOTALES*).

En **Por producto** el total sale de las líneas (bases + IVA + ICE de cada producto),
así que puede quedar algo por debajo del *Total* de las tarjetas, que es el
total de cada comprobante e incluye valores que no son de ningún producto.

## Otros rubros y valores de terceros

Algunas compras traen valores que no son base, IVA ni ICE. El reporte los muestra en
dos columnas propias, justo antes del **Gran Total** (en todas las vistas menos
*Por producto*, porque no pertenecen a ningún producto):

| Columna | Qué trae |
|---|---|
| **Otros rubros** | La **propina** (10 % de servicio de restaurantes y hoteles) y los **otros rubros de terceros** del comprobante electrónico (p. ej. la tasa de pernoctación de los hoteles) |
| **Val. terceros** | Lo que el proveedor recauda para terceros en las planillas de luz o agua (bomberos, tasa de basura). No forma parte del valor declarado al SRI, pero sí se paga con la planilla |

El **Gran Total** es la suma de todo lo que se paga al proveedor:

> Base 0% + Base IVA + IVA + ICE + Otros rubros + Val. terceros = Gran Total

Por eso, en una planilla con valores de terceros el Gran Total del reporte es mayor que
el total del comprobante (el declarado al SRI) y coincide con lo que se debe en
Cuentas por Pagar. La tarjeta *Total* de arriba usa el mismo criterio.

Ambas columnas tienen su suma en la fila TOTAL, salen en el Excel y en el PDF, y un
administrador puede ocultarlas con **Personalizar**.

### Detalle del documento

En la vista *Detallado*, al hacer clic en una fila se abre a la derecha el detalle de la
compra. Al pie, debajo de *Subtotal* e *IVA*, aparece una línea por cada rubro que el
documento tenga: **ICE**, **Propina**, los **otros rubros de terceros** (con su concepto,
p. ej. *Tasa de pernoctación*) y los **Valores de terceros**. El **Total Documento** los
incluye y coincide con el *Gran Total* de esa fila del reporte. Los rubros en cero no
se muestran. El **IVA** y el **ICE** del detalle se toman de los impuestos de cada línea,
igual que las columnas del reporte, así que muestran el mismo valor que la fila.

## Compras por producto

Filtrar por producto sirve para negociar: muestra cuánto se le ha comprado de ese
artículo a cada proveedor y a qué precio, lo que deja ver si el precio subió sin
que nadie lo notara.

Tenga presente que solo aparece con precisión lo que esté **vinculado a un
producto del catálogo**: las líneas de compra sin vincular llevan el código del
proveedor y no se agrupan con las demás.

## Exportar

Disponible en **PDF** y **Excel**. Cada hoja del PDF lleva al pie, a la derecha,
su **número de página** sobre el total (*Página 2/5*).

## Personalizar columnas y PDF (para ti o para la empresa)

El botón **Personalizar**, arriba a la derecha del encabezado de filtros, lo
tiene todo usuario: con **Solo para mí** cada uno oculta columnas para sí mismo
(sin poder mostrar lo que la empresa ocultó), y el administrador (niveles 2 y 3)
elige con **Toda la empresa** para todos los usuarios qué columnas
muestra cada vista del reporte (detallado, por proveedor, por producto, por
fecha y por mes) en pantalla y Excel, cuáles salen en el PDF y si el PDF va
vertical u horizontal. Sin personalizar, el reporte se ve como siempre: el PDF
sale horizontal y, en el detallado, sin *F. Registro* ni *Nro Autorización*.

El paso a paso está en la guía *Personalizar un reporte (para ti o para toda la empresa)*.

## Errores frecuentes

- **Un producto no aparece con todo lo comprado**: hay líneas de compra sin
  vincular al catálogo.
- **Las cifras no cuadran con cuentas por pagar**: este reporte muestra lo
  comprado, no lo pendiente de pago.
- **No sale una liquidación de compra**: revise que esté autorizada (o
  aprobada/contabilizada), que sea de producción y que su fecha esté en el
  periodo; los borradores y las anuladas no se muestran.
- **Cambié un filtro y la tabla no cambia**: los filtros no consultan solos;
  pulse **Mostrar** (el botón queda en ámbar mientras haya cambios sin aplicar).

## Historial de cambios

- **1.13** (17-12-2026) — Las tarjetas de totales muestran **Subtotal** (general, todas las tarifas juntas), **IVA**, **ICE** y **Total** (antes Subtotal 0 %, Base IVA y Gran Total); el PDF lleva una banda con esos indicadores bajo el encabezado. La columna **Tipo** del detallado pasa a ir justo después de **Nro Documento**.
- **1.12** (12-12-2026) — El botón **Personalizar** lo tiene ahora todo usuario: con *Solo para mí* oculta columnas para sí mismo (sin poder mostrar lo que la empresa ocultó); los administradores eligen además *Toda la empresa*. También se pueden **ocultar filtros** de la tarjeta (un filtro oculto deja de filtrar); ver la guía *Personalizar un reporte*.
- **1.11** — El botón **Mostrar** pasa al pie de la tarjeta de filtros, a la derecha; arriba quedan solo los filtros. El botón «Buscar» pasa a llamarse «Mostrar».
- **1.10** (16-11-2026) — El reporte ahora incluye las **liquidaciones de compra** (antes no aparecían en ninguna vista): detallado, por proveedor, por producto, por fecha y por mes, tarjetas, Excel y PDF. Se puede filtrar por el tipo *Liquidación de compra* y, al hacer clic, se abre el detalle de la liquidación. Solo cuentan las autorizadas, aprobadas o contabilizadas.
- **1.9** (11-11-2026) — Nuevas columnas **Otros rubros** (propina y otros rubros de terceros) y **Val. terceros** (valores de terceros de planillas) antes del Gran Total, en las vistas detallado, por proveedor, por fecha y por mes, en pantalla, Excel y PDF. El **Gran Total** (columna y tarjeta) ahora suma también los valores de terceros: es todo lo que se paga al proveedor. Antes esos valores no tenían columna y el total no coincidía con la suma de bases e impuestos. El **detalle del documento** (panel lateral) lista esos mismos rubros y su total los incluye.
- **1.8** (10-11-2026) — Nuevo botón **Personalizar** (solo administradores): columnas visibles por vista en pantalla, Excel y PDF, y orientación del PDF, para toda la empresa. Además, el **PDF** ahora reparte el ancho de la hoja entre sus columnas: ocupa de margen a margen y el detallado ya no se sale por la derecha.
- **1.7** — Nueva **fila TOTAL** al pie de la tabla en pantalla y al final del **Excel**, en todas las vistas (detallado, por proveedor, por producto, por fecha y por mes). Antes los totales solo se veían en las tarjetas de arriba y en el PDF.
- **1.6** — El reporte muestra solo documentos de **producción**, aunque la empresa esté configurada en pruebas (ver el artículo *Los reportes solo muestran documentos de producción*).
- **1.5** — El **gráfico de compras** queda dentro de un acordeón, **cerrado por
  defecto**: se abre con un clic en su título o en la flecha del extremo derecho.
- **1.4** — El **PDF** muestra el **número de página al pie** de cada hoja
  (*Página 2/5*), en todas las agrupaciones.
- **1.3** — Los filtros **ya no consultan al cambiarlos**: el reporte se genera
  solo al pulsar **Buscar** (o Enter). Mientras haya filtros sin aplicar, el
  botón se muestra en ámbar. Antes cada cambio de selector, fecha, proveedor o
  producto lanzaba una consulta.
- **1.2** — Nuevo filtro **Establecimientos** (solo desde la matriz del grupo
  RUC) para consolidar las compras de todas las sucursales del mismo RUC: badge
  del establecimiento en el detallado, columna "Estab." en PDF y Excel, y línea
  "Alcance" en el encabezado. Los filtros Proveedor y Producto cruzan por
  identificación y código entre establecimientos.
- **1.1** (03-09-2026) — Se documenta el filtro *Tipo de documento*: lista solo
  los tipos con compras registradas, con "Todas las compras" como primera opción.
- **1.0** — Versión inicial.
