---
titulo: Cuentas por cobrar
resumen: Qué le deben los clientes, desde cuándo, y registro del cobro sobre el mismo listado.
categoria: Tesorería
ruta_modulo: modulos/cuentas_por_cobrar
tipo: modulo
visibilidad: todos
etiquetas: cuentas por cobrar, ocultar filtros, quitar filtros, filtros visibles, personalizar para mi, solo para mi, seleccionar clientes, marcar clientes, varios clientes, grupo de clientes, grupo de empresas, reporte de varios clientes, ver solo seleccionados, casilla del cliente, saldo a favor, saldo a favor del cliente, cobrado de mas, pago en exceso, saldo negativo, pago supera la deuda, personalizar, personalizar columnas, ocultar columnas, columnas del pdf, columnas del excel, pdf horizontal, pdf vertical, comprobar con contabilidad, cuadrar con contabilidad, cartera vs contabilidad, no cuadra con contabilidad, cuenta por cobrar contable, mayor de cuentas por cobrar, borrador, factura en borrador, sin autorizar, facturas migradas, no coincide con ingresos, distinto a ingresos, cxc, cartera, deudas de clientes, saldo pendiente, vencido, morosidad, cobrar, recibos de venta, tipo de documento, envio masivo, estado de cuenta, recordatorio de pago, fecha de corte, saldo a una fecha, fecha hasta, vendedor, cartera por vendedor, filtrar por vendedor, producto, cartera por producto, filtrar por producto, que deben por un producto, consolidado, establecimientos, sucursales, matriz, mismo ruc, cartera consolidada, todas las sucursales, serie, punto de emision, serie inactiva, registrar cobro, cedula y ruc, cliente duplicado, proveedor duplicado, mismo cliente dos veces, mismo proveedor dos veces, identificacion repetida, ruc es la cedula mas 001, unificar fichas, cartera partida en dos, tildes, acentos, eñe, buscar sin tildes, no encuentra al cliente, no aparece el cliente, buscar por apellido, buscar por varias palabras, mayor, mayor del cliente, cartera como mayor, agrupado por cliente, subtotal por cliente, total general, seccion por cliente, fila de totales, totales al final, suma de la tabla, total del listado, sumatoria, no carga al entrar, boton aplicar, aplicar filtros, listado vacio al entrar, detalle por cliente, columnas del detalle, nc, abonos, retenciones, dias vencidos, dias transcurridos, antiguedad del documento, columna dias, dias desde la emision, cuadricula del pdf, lineas de la tabla del pdf, ruc delante del nombre, asesor, vendedor del documento, fecha un dia antes, ordenar, ordenamiento, orden alfabetico, a-z, z-a, ordenar por cliente, ordenar por saldo, ordenar por vencimiento, clic en la columna, ordenar la tabla, ordenar el excel, ordenar el pdf, flecha de la columna, saldo junto al nombre, saldo del cliente, pdf vertical, pdf horizontal, orientacion del pdf, hoja vertical, pdf apaisado, acceso total, permiso de ver todos, registros propios, solo mis facturas, no veo las facturas de otro, cada usuario ve lo suyo, documentos migrados no aparecen, cartera del vendedor, mis clientes, clientes asignados, vendedor vinculado, usuario del sistema, el vendedor no ve nada, asesor solo ve sus clientes, logo, logo en el pdf, logo de la empresa, encabezado del pdf, filtros del pdf, filtros aplicados, resumen de filtros, filtros en el pdf, mostrar filtros del pdf, columna asesor, columna vendedor, ocultar columna asesor, quitar columna vendedor, se repite el asesor, nivel de usuario, administrador ve todo, el vendedor ve la cartera de todos, pdf de la factura, descargar pdf, descargar factura, imprimir factura, ride, pdf del recibo, acciones de la fila, botones de la fila, detalle del documento, panel de detalle, ver detalle, error http, http 403, no carga el detalle, no aparece el boton de cobro, no aparece el historial, no aparece whatsapp, whatsapp no configurado, permiso de ingresos, reporte de cartera, celular, movil, telefono, botones pequeños, menu del celular, menu bloqueado, menu no responde, lineas montadas, lineas encimadas, lineas pisadas, texto montado en el pdf, filas cortadas, fila partida entre paginas, paginas en blanco, hojas en blanco en el pdf, pdf descuadrado, encabezado de columnas en cada pagina, encabezado por cada cliente, encabezado por cliente, no se ve a que columna corresponde, rotulo de columnas, estado de cuenta por whatsapp, whatsapp por cliente, resumen vencido, resumen total, deuda total por whatsapp, cuantas facturas debe, cobranza por whatsapp, correo por cliente, estado de cuenta por correo, enviar correo al cliente, numero de documento montado, documento se pasa a la otra columna, numero cortado en el pdf, cobrar dos veces, doble cobro, cobro duplicado, supera el saldo pendiente, vendedores que puede ver, solo algunos vendedores, ocultar vendedores, coordinador de zona, cartera de ciertos vendedores, detalle de lo que se cobra, concepto del cobro, por concepto de, que servicio se cobra, mensaje generico de whatsapp, whatsapp sin detalle, descripcion del servicio en whatsapp, conceptos repetidos, plantilla de cobro, factura_por_cobrar, cuenta_por_cobrar, estado_cuenta_cliente, saldo total del cliente por whatsapp, vencimiento segun, plazo del cliente, dias de credito del cliente, dias de credito del documento, vencer desde la emision, sin credito, antiguedad de cartera, aging, por antiguedad, tramos de dias, 15 30 60 90 dias, vencidos por dias, cartera por edades, columnas de vencimiento, pdf de un solo cliente, sin columna cliente, ocultar columna cliente, se repite el nombre del cliente, datos viejos, se quedan los datos anteriores, limpiar pantalla, cifras no coinciden con el filtro, favoritos, filtro favorito, estrella, valor por defecto del filtro, recordar filtros, filtros guardados
version: 2.54
orden: 40
estado: activo
---

**Cuentas por cobrar** es la cartera de la empresa: qué facturas siguen sin
cobrarse, de qué cliente y cuántos días llevan vencidas.

## El listado se consulta al presionar Mostrar

Los botones **Limpiar** y **Mostrar** están en el pie de la tarjeta de filtros,
a la derecha, junto a los totales; arriba quedan solo los filtros.

Cada vez que se aplica un filtro, la pantalla **se limpia primero** —tabla,
tarjetas, contador y documentos marcados— y luego aparece lo nuevo; nunca quedan
cifras de la consulta anterior. Las listas (Documento, Estado, Vencimiento según,
Vendedor, Establecimientos), el cliente y el producto vuelven a consultar solos;
las **fechas** y el botón **Limpiar** dejan la tabla en blanco hasta presionar
**Mostrar**.

Al entrar al módulo **no se consulta nada**: la tabla muestra la invitación
*«Elija los filtros y presione Mostrar»* y las tarjetas de arriba quedan en
cero. Primero se arman los filtros (documento, estado, vendedor, fechas,
cliente, producto, establecimientos) y recién al presionar **Mostrar** el
sistema va a buscar la cartera.

- Así se evita la consulta pesada de "toda la cartera" cada vez que alguien
  abre el módulo de paso, y se pueden elegir varios filtros sin que la pantalla
  se recargue en cada cambio.
- **Antes del primer Mostrar** ningún filtro dispara la consulta: cambiar el
  estado, el vendedor o agregar un producto solo prepara la búsqueda.
- **Después del primer Mostrar** el módulo se comporta como siempre: cambiar un
  filtro vuelve a consultar de inmediato.
- El botón **Limpiar** deja los filtros en sus valores por defecto; si todavía
  no se aplicó nada, tampoco consulta.

## Fila de totales al final de la tabla

Todas las vistas terminan con una fila **TOTAL** que suma lo que se ve en
pantalla (después de los filtros y del texto escrito en el buscador):

- **Detallado**: *TOTAL (N documentos)* con la suma de cada columna de importe
  que esté visible —Total, Abonos, Notas de crédito, Retenciones, Cobrado y
  Saldo—. Si una de esas columnas se ocultó con **Personalizar**,
  su total tampoco aparece.
- **Por cliente** y **Por antigüedad**: el *TOTAL GENERAL* de siempre.
- **Por producto**: *TOTAL (N productos · N docs)*. El valor es la suma del
  valor de los productos; el **Cobrado** y el **Saldo** cuentan cada documento
  **una sola vez**, aunque tenga varios productos (por eso no es la suma de las
  filas de producto).

Con muchas filas, la fila TOTAL queda pegada al borde inferior de la ventana
hasta llegar al final de la lista.

El **PDF** y el **Excel** de cada vista terminan con la misma fila de totales
(en el Excel, en negrita y con fondo gris). En el Detallado suman las columnas de
importe que la empresa dejó visibles en ese medio. En *Por producto*, la fila
TOTALES también cuenta cada documento una sola vez en Docs., Total Docs.,
Cobrado y Saldo.

## De dónde sale el saldo

El listado se arma con:

- Las **facturas de venta** emitidas y no cobradas.
- Los **recibos de venta** (comprobante interno) con saldo pendiente. No se
  incluyen los anulados ni los que ya se convirtieron en factura (en ese caso
  la deuda pasa a la factura).
- Los **saldos iniciales** cargados al empezar a usar el sistema.

Y se descuenta lo que ya se cobró: cada ingreso que cobra un documento reduce
su saldo. En las facturas también restan las notas de crédito y las retenciones
que le practicó el cliente, y suman las notas de débito; los recibos de venta
solo se reducen con cobros.

Fórmula de cada factura:

```
saldo = total de la factura + notas de débito − cobros − retenciones − notas de crédito
```

### Saldo a favor del cliente (documento cobrado de más)

Si la fórmula da un valor **negativo**, lo abonado supera lo que el cliente
debía y la diferencia es dinero a su favor. Pasa cuando llega un documento
después de que la factura ya estaba cubierta: una retención seguida de una nota
de crédito por el total, o una nota de crédito o retención sobre una factura ya
cobrada.

- En el filtro **Estado** elija **Saldo a favor** para ver solo esos documentos.
  También aparecen dentro de *Pagadas* y *Todos*.
- En la columna **Estado** dicen **Saldo a favor** (en azul) en lugar de
  *Pagada*, y el **Saldo** se ve en negativo. El Excel y el PDF dicen lo mismo.
- No entran en *Saldo Pendiente*, *Vencidas* ni *Al Día*, ni en las tarjetas de
  arriba: esas siguen mostrando solo lo que falta cobrar.

Ese valor debe devolverse al cliente o pasarse a anticipo. Desde la pestaña
Pagos de la factura, el botón **Pasar a anticipo del cliente** lo registra como
anticipo; a partir de ahí el documento deja de aparecer con saldo a favor y
vuelve a *Pagada*, con saldo 0.00. La columna **Cobrado** sigue mostrando solo
los cobros reales: lo pasado a anticipo no se resta ahí, sino que se suma
directamente al saldo. Por eso, en esos documentos, total − cobrado −
retenciones − notas de crédito da el valor trasladado y no cero. Más detalle en *Saldo a favor del cliente* de
[Facturas de Venta](factura-venta.md).

### Cómo se enlazan las retenciones y las notas con la factura

- Una **retención** se aplica a la factura desde la que se registró o, si vino
  del SRI, a la factura que figura como *documento de sustento* en sus líneas.
  Si una misma retención sustenta **varias facturas**, cada factura recibe
  solo el valor retenido de **sus** líneas, no el total de la retención.
- Las **notas de crédito y débito** se aplican a la factura que consta como
  *documento modificado*.
- En ambos casos el número se compara **normalizado** (sin guiones y con ceros a la izquierda): `001-001-1120`,
  `001001000001120` y `001-001-000001120` son la misma factura. Un formato
  distinto ya no deja la retención o la nota sin descontar.
- La misma regla la usan el buscador de documentos pendientes de **Ingresos** y
  el estado de pago de **Facturas de Venta**, así que los tres muestran el
  mismo saldo para la misma factura.

## Buscar el cliente: tildes, ñ y varias palabras

El buscador **Cliente** de la tarjeta de filtros encuentra al cliente aunque no
se escriban las tildes ni la eñe: `PENA` encuentra a *MENDOZA PEÑA*, `COMPANIA`
encuentra a *COMPAÑIA…* y `MOVIL` encuentra a *ARMARIO MÓVIL*. También funciona
al revés: escribir la tilde o la eñe aunque la ficha esté guardada sin ellas.

Además busca **por palabras sueltas y en cualquier orden**: `PEÑA MENDOZA`
encuentra a *MENDOZA PEÑA DANILO*, sin necesidad de escribir el nombre completo
ni en el mismo orden en que está guardado. Cada palabra puede aparecer en el
nombre o en la identificación, así que `1716782832001` también sirve.

Basta con escribir **dos letras** para que aparezca la lista. Al elegir un
cliente queda como una etiqueta y se pueden elegir varios.

## Quién ve qué: nivel del usuario y permiso de Acceso total

La cartera respeta el nivel del usuario y el permiso **Acceso total** del módulo
(*Configuración → Permisos por módulo*), con la misma regla que el Reporte de
Ventas y el Reporte de Ventas por Vendedor:

- **Administradores (nivel 2) y superadministradores (nivel 3)**: ven la cartera
  completa de la empresa, tengan o no marcado *Acceso total*.
- **Usuarios de nivel 1 con acceso total**: también ven la cartera completa.
- **Nivel 1 sin acceso total y el usuario es un vendedor**: ve **solo lo de su
  vendedor**, es decir los documentos que llevan **su nombre** en el campo
  *Vendedor* y, si un documento no tiene vendedor, los de los **clientes que tiene
  asignados** (campo *Vendedor* de la ficha del cliente). Nunca ve los que llevan
  el nombre de otro vendedor, aunque el cliente sea suyo. Los saldos iniciales no
  llevan vendedor: entran si el cliente es suyo.
- **Nivel 1 sin acceso total y el usuario no es vendedor** (un cajero, un
  digitador): ve solo los documentos que **él registró** — las facturas y los
  recibos de venta que emitió y los saldos iniciales que cargó.
- En los dos casos, lo que no sale en la tabla tampoco entra en las tarjetas de
  arriba, en el gráfico de antigüedad, en las vistas *Por cliente* y *Por
  producto*, ni en el PDF y el Excel: todo parte del mismo listado. Tampoco se
  puede llegar a un documento ajeno por otras vías: registrar un cobro, ver el
  historial, abrir su detalle, descargar su PDF o mandar el recordatorio por
  correo o WhatsApp responde *No tiene permiso sobre este registro: no pertenece
  a su cartera*. En el **envío
  masivo**, los documentos ajenos que hubieran quedado seleccionados simplemente
  se omiten.
- A estos usuarios **el filtro *Vendedor* les queda fijo**: el vendedor ve su
  propio nombre y quien no es vendedor ve *Sin vendedor vinculado*. No pueden
  elegir otro, y el sistema ignora cualquier otro vendedor que se le envíe. En el
  resumen de *Filtros aplicados* del Excel y del PDF, *Vendedor* muestra su
  nombre; al vendedor, además, se le oculta la columna del asesor (ver
  *Filtrar por vendedor*).
- **Nivel 1 con acceso total y vendedores desmarcados por el administrador**:
  en *Configuración → Permisos por módulo*, tarjeta **Vendedores que puede ver —
  Cuentas por Cobrar**, el administrador puede desmarcar vendedores. El usuario
  ve entonces solo la cartera de los vendedores marcados (y, en documentos sin
  vendedor, la de los clientes de esos vendedores), en la tabla, las tarjetas,
  las vistas *Por cliente* y *Por producto*, el PDF y el Excel; cobrar, ver el
  historial o notificar un documento de un vendedor desmarcado responde *No
  tiene permiso sobre este registro*. El selector *Vendedor* ofrece solo los
  marcados; con uno solo, queda fijo. Sin configurar nada, ve a todos. En
  *Filtros aplicados*, *Vendedor* muestra *N vendedores habilitados* cuando no
  eligió uno, y la columna del asesor se mantiene porque las filas son de
  varios.

**Cómo sabe el sistema qué vendedor es el usuario.** Se resuelve en este orden:
primero el campo **Usuario del sistema** de la ficha del vendedor (módulo
Vendedores), que es lo que el administrador declaró a mano; si no está, la
**cédula del usuario** contra la identificación del vendedor (también calza si
uno tiene el RUC de persona natural y el otro la cédula). En consolidado por
RUC se busca el vendedor en cada establecimiento. Para quien ve la cartera
completa, el filtro *Vendedor* de la pantalla sirve para acotar y no cambia quién
ve qué.

Dos advertencias para usuarios sin vendedor: los documentos que se **migraron**
desde el sistema anterior quedaron a nombre del usuario que corrió la
migración, así que solo él (o alguien con acceso total) los verá; y un saldo
inicial cargado sin usuario registrado no aparece para nadie que no tenga
acceso total.

## Filtros favoritos

Junto al nombre de los filtros **Documento**, **Estado**, **Vencimiento según**,
**Vendedor** y **Establecimientos** —y junto al selector de tramos de la vista
*Por antigüedad*— hay una **estrella**. Elija el valor que usa siempre y haga
clic en la estrella: queda amarilla y ese valor se pondrá solo cada vez que entre
al módulo y cada vez que presione **Limpiar**. Para quitarlo, con ese mismo valor
elegido, vuelva a hacer clic en la estrella.

Los favoritos son de cada usuario y de cada empresa. Las fechas, el cliente y el
producto no tienen favorito.

## Ordenar el listado

La cartera se abre **ordenada por cliente, de la A a la Z**. Para verla de otra
forma, haga clic en el título de la columna: el primer clic ordena de menor a
mayor (A-Z, la fecha más antigua, el monto más bajo) y volver a hacer clic en la
misma columna invierte el orden. La flecha azul del título indica por cuál
columna está ordenada la tabla y en qué sentido.

Se puede ordenar por **Documento**, **Origen**, **Cliente**, **F.Emisión**,
**F.Vencimiento**, **Total**, **Cobrado**, **Saldo** y **Estado** (por días
vencidos).

- Cuando dos filas coinciden en la columna elegida, aparece primero la de
  vencimiento más próximo.
- Las filas sin dato en esa columna (por ejemplo, un documento sin fecha de
  vencimiento) van siempre al final, se ordene de mayor a menor o al revés.
- Las mayúsculas y las tildes no cambian el orden: *Álvarez* y *ALVAREZ* quedan
  juntos.
- El orden elegido **queda guardado para usted**: la próxima vez que entre al
  módulo, el listado se abre así.
- El **PDF y el Excel salen en el mismo orden** que la pantalla. El PDF se
  genera en **hoja vertical** (A4 retrato), en cualquiera de las vistas.

En las vistas *Por cliente* y *Por producto* las secciones salen siempre en
**orden alfabético** (el cliente o el producto, de la A a la Z), tanto en
pantalla como en el PDF y el Excel; el orden que elija en las cabeceras acomoda
los documentos dentro de cada sección.

## El PDF del listado: logo, encabezado y resumen de filtros

Si el filtro **Cliente** deja un solo cliente (su cédula y su RUC cuentan como
uno), el PDF omite la columna **Cliente**: repetiría el mismo nombre en cada
fila y ya figura en el resumen de filtros. Con dos o más clientes la columna
sigue saliendo para saber de quién es cada documento.

El PDF del listado (botón **PDF** de la cabecera de la tabla), en cualquiera de
las vistas (*Detallado*, *Por cliente* y *Por producto*), empieza con el **logo
de la empresa a la izquierda del nombre**; al centro van el nombre de la empresa,
el título del reporte y la fecha en que se generó. Es el logo del establecimiento
principal (el primero activo, normalmente el 001), el que se sube en **Empresa**,
pestaña **Establecimiento**. Si no hay logo cargado, el encabezado sale solo con
el nombre, centrado.

Debajo del encabezado va el recuadro **Filtros aplicados**, con la misma
descripción que encabeza el Excel: alcance, tipo de documento, estado, vendedor,
producto, período y cliente. Así un PDF impreso o reenviado dice por sí solo de
qué cartera es, sin depender de quién lo generó. Los filtros que no se usaron
salen como *Todos*.

Más abajo van las **tarjetas de totales** (documentos, saldo total, vencido y al
día; la vista *Por producto* no las lleva) y la tabla. Si los filtros no
devuelven ningún documento, la tabla sale con sus encabezados y una línea que lo
dice —*No se encontraron cuentas por cobrar con los filtros aplicados*—, en vez
de una hoja con las tarjetas en cero y nada debajo.

La hoja es **A4 vertical** y la tabla sale con letra de **8 puntos** (8.5 en los
encabezados de columna y en el título del recuadro de filtros), un tamaño pensado
para que las 8-10 columnas entren en el ancho de la hoja sin recortar nada: lo que
no cabe en una celda pasa a la línea de abajo, no se corta.

Cada hoja lleva al pie, a la derecha, su **número de página** sobre el total
(*Página 2/5*), en las tres vistas, para ordenar el reporte impreso o citar una
hoja concreta.

El **Excel** lleva ese mismo resumen en su encabezado, con una línea por filtro
(y, en las vistas agrupadas, también la vista usada).

No confundir con el **PDF de un documento** (botón rojo de cada fila), que
descarga la factura o el recibo (ver *Acciones de cada documento*).

## Filtrar por tipo de documento

El filtro **Documento** permite ver todo junto o solo un tipo:

- **Todos**: facturas, recibos de venta y saldos iniciales.
- **Facturas de venta**: solo facturas.
- **Recibos de venta**: solo recibos.
- **Saldos iniciales**: solo los saldos de apertura.

Las tarjetas superiores, el gráfico de antigüedad y las exportaciones a PDF y
Excel respetan este filtro. La columna **Origen** de la tabla indica de qué
tipo es cada fila.

## Filtrar por vendedor

El filtro **Vendedor** deja ver solo la cartera de un vendedor: las facturas y
los recibos de venta que tienen a ese vendedor asignado en el documento. La
lista muestra todos los vendedores de la empresa, incluidos los inactivos,
porque un vendedor dado de baja puede seguir teniendo cartera pendiente. A un
usuario de nivel 1 sin *Acceso total* no le aparece la lista: el filtro queda fijo
en su propio vendedor (ver *Quién ve qué*).

Las tarjetas superiores, el gráfico de antigüedad y las exportaciones a PDF y
Excel respetan el filtro, igual que el de tipo de documento y el de cliente.
Con el filtro en **Todos**, el **Excel** incluye la columna **Vendedor** con el
nombre del vendedor asignado a cada factura o recibo (en los saldos iniciales,
el vendedor asignado al cliente), y la vista *Por cliente* muestra la columna **Asesor** en pantalla,
en el PDF y en el Excel.

**Al elegir un vendedor, esa columna desaparece** —en pantalla, en el PDF y en el
Excel— porque repetiría el mismo nombre en todas las filas: el vendedor elegido
ya consta en el resumen de *Filtros aplicados* del encabezado, y el espacio que
ocupaba pasa a la columna *N. Documento*. Lo mismo ocurre con el usuario que
tiene el filtro fijo en su propio vendedor (ver *Quién ve qué*). En cambio, el
usuario de nivel 1 **sin vendedor vinculado**, que ve solo lo que él registró,
sí conserva la columna: sus documentos pueden ser de varios asesores.

> Los **saldos iniciales** no guardan vendedor propio: toman el **vendedor asignado
> al cliente** (campo *Vendedor* de la ficha del cliente). Al elegir un vendedor
> aparecen los saldos iniciales de sus clientes, en el listado, las tarjetas, el
> gráfico y las exportaciones. Si el cliente no tiene vendedor asignado, su saldo
> inicial solo aparece con **Todos**.

## Filtrar por producto

El buscador **Producto** de la tarjeta de filtros funciona como el de Cliente:
al escribir dos o más letras aparece la lista de productos de la empresa (por
nombre o código) y al elegir uno queda como una etiqueta; se pueden elegir
varios. La cartera se acota a los documentos que tienen al menos una línea de
ese producto. Sirve para ver qué se debe por un producto o una familia y para
sacar el PDF o el Excel de esa cartera: el encabezado de ambos indica los
productos filtrados.

- Si se escribe un texto y se presiona **Enter** sin elegir de la lista, se
  filtra por ese texto sobre el **nombre o código de las líneas** (útil para
  familias: "ACEITE" trae todos los aceites).
- Encuentra igual **sin tildes ni eñe** y por palabras en cualquier orden, como
  el buscador de Cliente.
- Aplica a **facturas y recibos de venta**, buscando en sus líneas de detalle.
- En el consolidado de establecimientos, el producto elegido se cruza con los
  productos de las sucursales por **código**.
- Los **saldos iniciales** no tienen líneas, así que mientras haya un producto
  escrito quedan fuera del listado, de las tarjetas y del gráfico de antigüedad
  (igual que ocurre con el filtro Vendedor).
- El saldo que se muestra es el **saldo completo del documento**, no la parte
  correspondiente al producto: un cobro no se reparte por línea.
- Se combina con el resto de filtros (estado, fechas, cliente, vendedor y
  establecimientos).

### Vista "Por producto"

Junto a los botones **Detallado** y **Por cliente** está **Por producto**:
muestra la cartera agrupada por producto, un grupo por código (o por nombre si
la línea no tiene código), igual que la vista por cliente. Cada grupo indica
cuántos documentos pendientes contienen el producto, la **cantidad** vendida en
ellos, el **valor del producto** en esos documentos (base más impuestos de la
línea), y el **cobrado** y el **saldo** de los documentos. Al desplegar el grupo
aparecen los documentos con sus acciones normales (cobrar, historial, correo).

- Sin filtro de producto, la vista lista **todos los productos** presentes en la
  cartera pendiente. Con productos elegidos o texto escrito, solo esos.
- Un documento con varios productos aparece en cada uno de ellos, así que el
  saldo de los grupos no se suma entre sí.
- Los saldos iniciales no tienen líneas y no entran en esta vista; se avisa al
  pie cuántos quedaron fuera.
- **PDF y Excel** en esta vista salen como **resumen por producto**: una sola
  fila por producto con código, nombre, número de documentos, cantidad, valor
  del producto, total de los documentos, cobrado y saldo, sin el detalle de
  documentos ni clientes (igual que un resumen agrupado). Para ver el detalle de
  documentos se exporta desde la vista Detallado con el filtro de producto.

## Vista "Por cliente": la cartera como el mayor de una cuenta

El botón **Por cliente** resume la cartera en **una línea por cliente**: su
identificación, cuántos documentos tiene y sus totales —total, NC, abonos,
retenciones y, sobre todo, el **saldo por cobrar** de ese cliente, en rojo
mientras deba algo—. Al desplegar una línea se lee como el **mayor de una
cuenta contable**: debajo aparecen los documentos de ese cliente. Al final del
listado va la fila **TOTAL GENERAL** con la suma de todos.

- El listado arranca **plegado**: de un vistazo se ve cuánto debe cada cliente.
  Un clic en su línea despliega los documentos y otro la vuelve a plegar; el
  saldo del cliente se sigue viendo en los dos estados.
- El **saldo va junto al nombre**, en una etiqueta roja (o verde si ya no debe
  nada), además de su columna: así se lee de inmediato sin recorrer la fila
  hasta el final.
- Dentro de cada cliente los documentos van en **orden cronológico** por fecha
  de emisión; los clientes se ordenan **alfabéticamente (A-Z)**.
- Cada documento conserva sus acciones normales (PDF, cobrar, historial,
  correo, WhatsApp), con las mismas reglas de *Acciones de cada documento*.
- La línea de cada cliente con saldo lleva sus propios botones de **correo** y
  de **WhatsApp** para enviarle su **estado de cuenta**. El de correo abre la
  misma ventana de revisión del envío masivo, ya cargada con las facturas y
  recibos con saldo de ese cliente (ver *Envío masivo de recordatorios por
  correo*); el de WhatsApp se explica en *Estado de cuenta del cliente por
  WhatsApp*.

### Elegir varios clientes de la lista para un solo reporte

Sirve, por ejemplo, para sacar juntas las cuentas de varias empresas de un mismo
grupo que se cobran a una sola persona, sin buscarlas una por una en el filtro.

1. Presiona **Mostrar** y cambia a la vista **Por cliente**.
2. Marca la **casilla** que está junto al nombre de cada cliente que quieras.
   La casilla del título de la tabla marca o desmarca todos los clientes de la
   lista. Si escribiste algo en *Filtrar tabla…*, solo marca los que se ven.
3. Aparece el botón **Ver solo seleccionados (N clientes)**, al lado de los botones de
   vista. Al presionarlo, esos clientes pasan al filtro **Cliente** como
   etiquetas y la cartera se vuelve a consultar solo con ellos.
4. Presiona **PDF** o **Excel**. El reporte sale solo con esos clientes y con el
   **TOTAL GENERAL** de todos ellos. Funciona en cualquier vista.

- La **x** junto al botón quita todas las marcas. Para volver a ver a todos los
  clientes, quita las etiquetas del filtro Cliente o presiona **Limpiar**.
- Las marcas se borran cada vez que se vuelve a consultar, por ejemplo al
  cambiar un filtro.
- Si un cliente está registrado dos veces, una con cédula y otra con RUC,
  aparece en una sola línea y al elegirlo entran sus dos fichas.
- Un saldo inicial sin ficha de cliente vinculada no se puede marcar: el
  sistema avisa que no se puede filtrar.

**Desde el Detallado (o Por producto).** También se puede elegir sin cambiar de
vista: marca la casilla de **algún documento** de cada cliente (o **Todos**) y
presiona **Ver solo seleccionados (N clientes)**. Pasan al filtro los
**clientes** de esos documentos, así que el listado muestra **todos** sus
documentos pendientes, no solo los marcados. Son las mismas casillas del envío
masivo por correo; la **x** las desmarca. Los saldos iniciales y los documentos
de otro establecimiento no tienen casilla en esta vista: elige a esos clientes
desde *Por cliente*.

### Estado de cuenta del cliente por WhatsApp

Con la empresa con WhatsApp configurado, el botón verde de la línea del cliente
abre una ventana donde se elige qué enviar:

- **Resumen vencido**: solo los documentos ya vencidos (días de mora mayor a
  cero) con saldo.
- **Resumen total de la deuda**: todos los documentos con saldo.

Cada opción muestra cuántos documentos y qué valor abarca; el vencido se
desactiva si el cliente no tiene nada vencido. El teléfono sale de la ficha del
cliente (se puede corregir) y abajo se ve el mensaje tal como llegará, por
ejemplo: *Estimado(a) CLIENTE, le recordamos que estamos pendientes del pago de
3 factura(s) por un valor de $1,250.00, por concepto de: Mantenimiento mensual,
Hosting anual. Atentamente, MI EMPRESA. Agradecemos su puntual pago.* La firma
es el nombre comercial de la empresa activa (o su razón social si no tiene).

El campo **Detalle de lo que se cobra** se llena con los productos o servicios
de los documentos del resumen elegido (el vencido puede tener menos que el
total), sin repetir, y se puede cambiar antes de enviar. Aparece solo cuando la
plantilla aprobada ya es la versión con detalle; ver *Detalle de lo que se
cobra en los mensajes de WhatsApp*.

- Entran facturas, recibos y saldos iniciales del cliente que estén en el
  listado filtrado. El número y el valor se **recalculan al enviar** con el
  saldo real, así que el mensaje nunca lleva un monto desactualizado.
- En el **consolidado** entran también los documentos de **los otros
  establecimientos** del mismo RUC (la ventana lo avisa); el mensaje sale con
  el WhatsApp y la plantilla de la empresa activa.
- Requiere la plantilla rápida **Estado de Cuenta del Cliente**
  (`estado_cuenta_cliente`) creada y **aprobada por Meta** en Plantillas de
  WhatsApp. Si falta, la ventana lo avisa y no deja enviar.
- Cada envío queda en la bandeja de WhatsApp y en el registro de auditoría.

**El detalle de cada cliente** no repite las columnas del listado general (el
cliente ya es la cabecera de la sección): muestra **fecha, n. de documento,
total, NC, abonos, retenciones, saldo, días y asesor**. La columna *Asesor*
**no aparece cuando se está filtrando por un vendedor** (ver *Filtrar por
vendedor*): en ese caso su espacio pasa a *N. Documento*.

En el **PDF** de esta vista, la cabecera de cada cliente va pegada a sus
documentos y entre un cliente y el siguiente queda un espacio en blanco del
doble de ancho, para que cada sección se distinga como un bloque aparte al
imprimir. Debajo del nombre de cada cliente se repite el **encabezado de
columnas** (Fecha, N. Documento, Total, …), así que se puede leer cualquier
sección sin subir a buscar el rótulo; además, ese mismo encabezado aparece al
principio de cada página para los clientes cuyos documentos siguen en la hoja
siguiente.

| Columna | Qué muestra |
|---|---|
| Fecha | Fecha de emisión del documento. |
| N. Documento | Número del comprobante. Los recibos de venta y los saldos iniciales llevan una marca (`REC`, `SI`); las facturas no. En consolidado antecede el código del establecimiento. |
| Total | Valor del documento. Si tuvo **nota de débito**, se indica al lado (`+valor`), porque esa nota suma al saldo. |
| NC | Notas de crédito aplicadas al documento. |
| Abonos | Cobros recibidos (efectivo, banco, tarjeta…). |
| Retenciones | Retenciones que practicó el cliente. |
| Saldo | Lo que falta cobrar: total + ND − NC − abonos − retenciones. En rojo si hay saldo. |
| Días | Días transcurridos desde la emisión hasta la *Fecha Hasta* del filtro (hasta hoy si está vacía). Sale **en rojo** cuando el documento está vencido. Al pasar el mouse se ven la fecha de emisión y la de vencimiento. Ver *La columna Días y el estado de vencimiento*. |
| Asesor | Vendedor asignado al documento. En los saldos iniciales, el vendedor asignado al cliente. |

- Un cliente cargado dos veces —con la cédula y con el RUC— forma **una sola
  sección** (ver *Un mismo cliente registrado con cédula y con RUC*).

### PDF y Excel de esta vista

Con la vista **Por cliente** activa, los botones **PDF** y **Excel** salen con
esa misma estructura, no como lista plana. A diferencia de la pantalla, en el
archivo **todas las secciones salen desplegadas** (con su detalle), esté como
esté el listado en ese momento:

- **PDF**: cabecera con el nombre y el **saldo** del cliente
  (`ALVAREZ RAZO FABRICIO GABRIEL · saldo: 1,234.56`), la tabla de
  sus documentos con **las mismas columnas de la pantalla** (fecha, n. de
  documento, total, NC, abonos, retenciones, saldo, días y asesor) y, al cierre
  del reporte, el **TOTAL GENERAL**. Cada cliente no lleva fila de subtotal: su
  saldo ya está en la cabecera de la sección. Arriba van el logo, los filtros
  aplicados (ver *El PDF: logo y filtros del encabezado*) y las tarjetas de
  resumen. La **fila de encabezado de columnas se repite en todas las páginas**,
  y ninguna línea se parte entre una hoja y la siguiente: cada documento sale
  entero en una sola página.
- **Excel**: una **sección por cliente** (título con su identificación, nombre y
  saldo, en el mismo formato del PDF), sus documentos con esas mismas columnas —más *Origen* y
  *Estado*, que en una hoja de cálculo no estorban— y el **TOTAL GENERAL** al
  final de la hoja. El cliente no va como columna: es el título de la sección,
  igual que la cuenta en el mayor.
- En **consolidado por RUC** ambos archivos agregan la columna **Estab.** con el
  establecimiento dueño de cada documento.
- Para la lista plana de siempre (una fila por documento, con cliente y
  RUC/cédula como columnas) se exporta desde la vista **Detallado**.

## Consolidado de establecimientos (solo desde la matriz)

Cuando un mismo RUC tiene varios establecimientos registrados como empresas
distintas (matriz y sucursales), la cartera de cada uno vive por separado. Desde
la **matriz** se puede ver la cartera de todo el grupo en una sola pantalla con el
filtro **Establecimientos**:

- **Solo este (matriz)**: comportamiento normal, únicamente los documentos de la
  empresa activa.
- **Consolidado (N establec.)**: suma los documentos de todos los
  establecimientos del mismo RUC a los que el usuario tiene acceso. Las tarjetas
  (documentos, saldo, vencido, al día), el gráfico de antigüedad, la vista *Por
  cliente*, el PDF y el Excel consolidan de la misma forma. Aparece una tarjeta
  extra con la cantidad de establecimientos incluidos.

Reglas:

- El filtro **solo aparece en la matriz** del grupo (la empresa marcada como
  matriz en *Empresas*) y solo si existe al menos otro establecimiento accesible.
  En una sucursal no se muestra.
- Un usuario que no es superadministrador solo ve los establecimientos que tiene
  asignados; los demás no entran al consolidado aunque compartan RUC.
- Cada documento muestra un **badge con el código del establecimiento** (001,
  002, …) al inicio de la columna *Documento*; al pasar el mouse se ve el nombre.
- **Cobrar un documento de otra sucursal desde la matriz**: el botón de cobro
  de la fila abre el mismo modal, pero el ingreso se registra **en los libros de
  la sucursal dueña del documento**: sus series (puntos de emisión), su
  secuencial de ingresos, sus conceptos, sus formas de cobro y su contabilidad.
  El modal lo avisa con una franja azul con el nombre del establecimiento. La
  matriz no registra nada propio: no hay asiento intercompañías.
- Para cobrar en una sucursal el usuario necesita permiso de **crear** en
  Cuentas por Cobrar **y** en Ingresos **en esa sucursal** (superadministrador
  siempre puede). Si le falta alguno, el botón de cobro no aparece en esa fila.
- El historial de cobros (con acceso al Reporte de cartera), el **PDF** del
  documento y el **detalle** que se abre al hacer clic en la fila sí se consultan
  desde la matriz; el PDF sale con los datos y el logo de la sucursal dueña. El
  correo y el WhatsApp de recordatorio **por documento no**: usan la
  configuración de correo y las plantillas de la empresa activa, así que para
  esos documentos se envían desde la sucursal. El **envío masivo por correo**
  y el **estado de cuenta por correo o por WhatsApp** de la vista *Por cliente*
  sí los incluyen, con la configuración de la empresa activa (ver *Estado de
  cuenta del cliente por WhatsApp* y *Envío masivo de recordatorios por
  correo*).
- El buscador de **Cliente** busca en todos los establecimientos y muestra al
  cliente una sola vez por identificación; al elegirlo, el filtro alcanza sus
  documentos en todas las sucursales (el cruce es por RUC/cédula, porque cada
  establecimiento tiene su propia lista de clientes).
- El filtro **Vendedor** es por establecimiento: en consolidado solo acota los
  documentos del establecimiento donde existe ese vendedor.
- Cada establecimiento se filtra por **su propio ambiente** (producción o
  pruebas), no por el de la matriz.
- En el **Excel** el encabezado indica *Alcance: Consolidado por RUC* con la
  lista de establecimientos (el PDF no imprime el alcance), y en los dos
  archivos se agrega la columna **Estab.**

## Un mismo cliente registrado con cédula y con RUC

Es habitual que el mismo cliente esté cargado **dos veces**: una ficha con la
**cédula** (10 dígitos) y otra con el **RUC** (13 dígitos), que en las personas
naturales es esa misma cédula seguida de **001**. Por ejemplo
`1717136574` y `1717136574001`. Son dos filas distintas en `clientes`, cada una con
sus propios documentos, aunque para efectos prácticos sean la misma persona.

Cuentas por cobrar los trata como **uno solo**:

- El **buscador de cliente** muestra **una sola entrada**, no dos. Se puede escribir
  la cédula o el RUC: en ambos casos aparece la misma opción (se muestra la ficha
  con el RUC, que es la identificación completa).
- Al elegirla, el listado trae los documentos de **las dos fichas**, y los totales
  de arriba suman las dos.
- La vista **Agrupado por cliente** los junta en **una sola tarjeta**, con su
  saldo total, en vez de dos tarjetas con la deuda partida.
- En el **envío masivo de recordatorios** se manda **un solo correo** con todos sus
  documentos, no dos correos con la mitad cada uno.

Esto es solo de consulta: **no se fusionan ni se modifican las fichas**, y cada
documento sigue perteneciendo a la ficha con la que se emitió. Si quiere dejar
una sola ficha de verdad, hay que hacerlo en el módulo de Clientes.

**Qué NO se agrupa**: solo se cruzan la cédula de 10 dígitos y su RUC terminado
en 001. Un RUC de sucursal (…002, …003), el consumidor final
(`9999999999999`), un pasaporte o cualquier otra identificación se comportan
como siempre: cada ficha por su lado. Las fichas **sin identificación** tampoco
se agrupan entre sí.

## Fecha Hasta como fecha de corte

El filtro **Fecha Hasta** no solo limita qué documentos se muestran (los
emitidos hasta esa fecha): también es la **fecha de corte del saldo**. Los
cobros, retenciones y notas de crédito o débito fechados **después** de esa
fecha no se descuentan, así el listado muestra lo que se debía **ese día**.

Ejemplo: una factura cobrada el 31 de mayo aparece pendiente, con su saldo
completo, en cualquier consulta con Fecha Hasta igual o anterior al 30 de mayo,
y desaparece de los pendientes a partir del 31.

Aplica por igual a facturas, recibos de venta y **saldos iniciales**; las
tarjetas, el gráfico de antigüedad y las exportaciones respetan el corte. Sin
Fecha Hasta, el saldo es el actual. La fecha que manda para un cobro es la
**fecha del ingreso**.

## Vencimiento según: crédito del documento, plazo del cliente o emisión

El selector **Vencimiento según** de los filtros decide desde qué fecha un
documento cuenta como vencido. Con eso cambian la mora (días vencidos), los
estados *Vencidas* y *Al día*, las tarjetas *Vencido* y *Al Día*, el color de las
filas y la vista *Por antigüedad*:

| Opción | Fecha de vencimiento |
|---|---|
| **Crédito del documento** (por defecto) | Emisión + los días de crédito guardados en la factura o recibo. El saldo inicial usa su propia fecha de vencimiento. |
| **Plazo del cliente** | Emisión + el **Plazo de crédito (días)** que tiene **hoy** la ficha del cliente. Sirve cuando las facturas se emitieron sin días de crédito. |
| **Fecha de emisión** | Sin crédito: el documento vence el mismo día que se emite. |

El selector sale en el resumen de filtros del PDF y del Excel. Los recordatorios
automáticos y el registro del cobro siguen usando el crédito del documento.

## Vista "Por antigüedad": saldo vencido por rangos de días

El botón **Por antigüedad** muestra una línea por cliente con su **saldo
pendiente repartido en columnas** según los días que lleva vencido: *Por
vencer*, luego un rango por cada tramo y al final *Más de N días*, con el total
del cliente y el **TOTAL** de todos al pie. Lo vencido sale en rojo.

Junto a los botones de vista aparece el selector de **tramos**: 30·60·90,
15·30·60·90, 30·60·90·120, 15·30·45·60·90 o 30·60·90·180·360 días. Cambiarlo no
vuelve a consultar: solo reparte de nuevo las columnas.

- Solo cuenta lo que tiene saldo: lo pagado no aparece.
- Los días vencidos siguen el selector **Vencimiento según** (sección anterior).
- Al hacer clic en un cliente se despliegan sus documentos, cada uno en la
  columna que le toca, con su emisión, vencimiento y días vencidos.
- El **PDF** y el **Excel** salen con esta misma estructura y los mismos tramos.
  Con más de 5 columnas de días, el PDF sale en hoja horizontal.

## La columna Días y el estado de vencimiento

Son dos cosas distintas y conviene no confundirlas.

**La columna *Días*** muestra la **antigüedad del documento**: los días que
pasaron desde su **fecha de emisión** hasta la **Fecha Hasta** del filtro. Si deja
la *Fecha Hasta* vacía, se cuenta hasta hoy. Es decir, si saca el reporte con
corte al 30 de junio, un documento emitido el 1 de junio muestra 29 días, no los
que lleva hasta hoy. Vale igual para facturas, recibos de venta y saldos
iniciales.

**El estado de vencimiento** (la etiqueta *VENCIDA / VIGENTE / PAGADA*, el número
en rojo, el color de la fila y los tramos del gráfico de antigüedad) se calcula
aparte, desde la **fecha de vencimiento** —según el selector **Vencimiento
según**: por defecto, la emisión más los **días de crédito** del documento— y
**siempre contra el día de hoy**, no contra la fecha de corte. Por eso en la vista *Por cliente* el número
de la columna *Días* sale **en rojo cuando el documento está vencido**: la cifra
es la antigüedad, el color avisa de la mora.

Un documento con cero días de crédito (contado) vence el mismo día que se emite,
así que su antigüedad y su mora coinciden.

Puede filtrar entre ver solo lo pendiente, solo lo vencido o todo.

## Acciones de cada documento: PDF, cobro, historial, correo y WhatsApp

La columna **Acciones** de cada fila muestra solo los botones que el usuario
puede usar sobre ese documento; los que no aplican **no aparecen** (no se
muestran deshabilitados):

| Botón | Qué hace | Cuándo aparece |
| --- | --- | --- |
| PDF (rojo) | Descarga el PDF de la factura o del recibo | Facturas y recibos. Los saldos iniciales no son un documento impreso |
| Cobro (verde) | Abre el modal para registrar el cobro | El documento tiene saldo y el usuario tiene permiso de **crear** en Cuentas por Cobrar **y** en **Ingresos** |
| Historial (reloj) | Lista los movimientos que mueven el saldo | El usuario tiene acceso (ver) al **Reporte de cartera** |
| Correo | Recordatorio de pago por correo | Facturas y recibos de la empresa activa |
| WhatsApp | Recordatorio por WhatsApp | Facturas de la empresa activa, solo si la empresa tiene **WhatsApp configurado** |

- El **PDF del documento** es el mismo que se descarga desde Facturas o Recibos
  de venta (misma plantilla y datos del establecimiento). Se abre en otra
  pestaña, así la cartera no pierde los filtros.
- El PDF y el detalle se conceden con el permiso de **Cuentas por Cobrar**: quien
  ve el documento en la cartera puede descargarlo y ver su detalle aunque no
  tenga acceso a los módulos de Facturas o Recibos. Siguen valiendo las reglas de
  *Quién ve qué*: un documento que no es de su cartera responde *No tiene
  permiso sobre este registro: no pertenece a su cartera*.
- Los permisos del cobro y del historial también los valida el servidor: aunque
  alguien intente la acción por otra vía, sin el permiso responde con el aviso
  correspondiente.

### Ver el detalle del documento

Un clic sobre la fila (fuera de los botones) abre a la derecha el panel **Detalle
del Documento**: número, fecha, cliente, ítems con cantidad y precio, subtotal,
IVA y total. En los saldos iniciales muestra solo el valor, porque no tienen
ítems.

### En el celular

- Los botones **PDF**, **Excel** y **Envío Masivo Email** de la cabecera de la
  tabla se muestran **solo con su ícono** (rojo PDF, verde Excel, azul sobre de
  correo) para ocupar menos espacio. En pantallas medianas y grandes llevan
  también su texto.
- El **menú lateral** (botón de las tres rayas) funciona normalmente en esta
  pantalla.

## Registrar el cobro

El cobro se registra desde el propio listado, sin salir a otro módulo, tanto
para facturas como para recibos de venta y saldos iniciales. Lo que se registra
aquí es exactamente lo mismo que un ingreso: reduce el saldo del documento y
genera su asiento.

Por eso, además del permiso de **crear** en Cuentas por Cobrar, se exige permiso
de **crear en Ingresos** (*Configuración → Permisos por módulo*). Sin alguno de
los dos, el botón de cobro no aparece; en el consolidado se mira el permiso en la
sucursal dueña del documento.

### Serie del cobro: solo puntos de emisión activos

La lista **Serie** del modal muestra únicamente los puntos de emisión en estado
**activo**; los inactivos no aparecen. Es el mismo criterio de Ingresos y
Facturas de Venta, porque el cobro emite un ingreso nuevo con el secuencial de
esa serie. En el consolidado, la lista es la de la sucursal dueña del documento.

- Para usar una serie que no aparece, actívela en **Empresa**, pestaña
  **Puntos de Emisión**.
- Si la empresa no tiene ningún punto activo, la lista muestra *Sin series
  activas* y el cobro no se puede registrar.
- Si una serie se inactiva con el modal ya abierto, al guardar el sistema
  rechaza el cobro con el aviso *La serie (punto de emisión) no es válida o
  está inactiva*: cierre el modal y vuelva a abrirlo.

El recordatorio por **correo** funciona para facturas y recibos; el envío por
**WhatsApp** está disponible solo para facturas y solo si la empresa tiene
WhatsApp configurado (si no, el botón no aparece).

En el WhatsApp de una fila se elige la plantilla y abajo se ve el mensaje tal
como llegará:

- **Factura por Cobrar** (`factura_por_cobrar`): el saldo de **esa factura**,
  con su PDF adjunto.
- **Cuenta por Cobrar** (`cuenta_por_cobrar`): el saldo pendiente de **todo el
  cliente**, sumando todos sus documentos con saldo del listado (facturas,
  recibos y saldos iniciales, también los de las otras fichas del mismo
  contribuyente con cédula o RUC). Antes enviaba solo el saldo de la factura de
  la fila aunque el texto hablaba del saldo del cliente.
- Una **plantilla libre** sale con el texto que se aprobó; sus variables se
  envían en blanco.

## Detalle de lo que se cobra en los mensajes de WhatsApp

Para que el cliente sepa **qué servicio o producto** se le está cobrando, las
plantillas de cobro llevan la frase *por concepto de: …*:

| Plantilla | Dónde se usa | Qué detalle lleva |
| --- | --- | --- |
| Factura por Cobrar | WhatsApp de una fila, Facturas de Venta | Los productos o servicios de esa factura |
| Cuenta por Cobrar | WhatsApp de una fila | Los de todos los documentos pendientes del cliente |
| Estado de Cuenta del Cliente | Vista *Por cliente* | Los de los documentos del resumen elegido (vencido o total) |

**Cómo se arma.** Se toman las descripciones de los ítems de los documentos,
del más antiguo al más reciente, y se juntan separadas por comas **sin
repetir**: *Mantenimiento mensual*, *mantenimiento  mensual* y *MANTENIMIENTO
MENSUAL.* cuentan como un solo concepto (no importan mayúsculas, tildes ni
espacios de más). El detalle tiene un largo máximo de 250 caracteres: si no
caben todos los conceptos, se corta y termina en *y N concepto(s) más*. Los
saldos iniciales no tienen ítems y no aportan concepto; si ningún documento
tiene ítems, el mensaje dice *documentos pendientes de pago*.

**Se puede cambiar.** El campo **Detalle de lo que se cobra** de la ventana de
WhatsApp viene lleno y se puede editar (por ejemplo, *Mensualidad de octubre
del plan Premium*). Los saltos de línea se convierten en espacios, porque
WhatsApp no los admite dentro de una variable. Si se deja vacío, se envía el
detalle automático.

**Requiere la versión nueva de la plantilla.** WhatsApp solo deja enviar el
texto exacto que Meta aprobó, así que el detalle necesita una variable más en
la plantilla. Las plantillas que ya estaban aprobadas **siguen funcionando
igual, sin el detalle**; la ventana avisa *Esta plantilla aún no incluye el
detalle de lo que se cobra*. Para activarlo:

1. Entre a **Plantillas de WhatsApp** y edite la plantilla.
2. Pulse **Usar el texto sugerido** (el cuerpo queda con la variable del
   detalle) y guarde.
3. Espere la aprobación de Meta. Mientras está en revisión, esa plantilla no se
   puede enviar.

## Historial de la factura

El botón del reloj de cada fila abre el **Historial de Cobros**, que lista
**todos los movimientos que mueven el saldo del documento**, no solo los cobros
en efectivo o banco. El botón aparece solo a quien tiene acceso al **Reporte de
cartera** (permiso de ver en *Configuración → Permisos por módulo*):

| Tipo | Qué es | Efecto |
| --- | --- | --- |
| Cobro | Ingreso registrado contra el documento | Abona |
| Retención | Retención en la fuente que le practicó el cliente | Abona |
| Nota de crédito | Devolución o descuento posterior | Abona |
| Nota de débito | Cargo adicional al cliente | **Suma** al saldo |

El pie de la tabla muestra el **total abonado**; si el documento tiene notas de
débito, aparece además una línea con los **cargos**, que no se restan del saldo
sino que lo aumentan.

Las reglas de enlace son las mismas con las que se calcula el saldo: si una
retención o una nota de crédito **no aparece aquí, tampoco está descontando** en
la columna Saldo. Es la forma más rápida de comprobar por qué una factura sigue
pendiente (ver *Por qué un saldo no cuadra*).

Los **saldos iniciales** también muestran sus retenciones y notas de crédito
(las que apuntan a su número de documento). Los **recibos de venta** solo llevan
cobros: no admiten retención ni nota de crédito.

## Envío masivo de recordatorios por correo

Marque los documentos con el casillero de cada fila (o el casillero **Todos**
de la cabecera) y use el botón **Envío Masivo Email**. Antes de enviar se abre
una ventana de **revisión por cliente**: cuántos documentos y qué saldo suma
cada uno, y el **correo destinatario** precargado desde la ficha del cliente.

En esa ventana puede:

- **Corregir el correo** de cualquier cliente o poner **varios destinatarios**
  separados por coma. El cambio aplica solo a ese envío (la ficha del cliente
  no se modifica).
- **Completar** el correo de un cliente que no lo tiene registrado (su casilla
  aparece resaltada).
- **Omitir** a un cliente dejando su correo vacío.

Al confirmar, el sistema envía **un solo correo por cliente** con la tabla
resumen de sus documentos pendientes — facturas y recibos mezclados — con
emisión, vencimiento, días vencidos, total y saldo de cada uno, más el
**total pendiente**.

Detalles del envío:

- Los documentos que ya no tienen saldo al momento del envío se excluyen del
  resumen automáticamente.
- Los saldos iniciales no participan del envío masivo (no tienen ficha de
  contacto); para ellos use el cobro directo.
- En el **consolidado** también entran los documentos de los otros
  establecimientos del mismo RUC; el correo sale con la configuración de la
  empresa activa.
- Para enviar el estado de cuenta de **un solo cliente** sin marcar casilleros,
  use el botón de correo de su línea en la vista **Por cliente**.
- Cada envío queda registrado en la auditoría del sistema con los correos
  usados.

## Por qué un saldo no cuadra

Casi siempre por una de estas tres razones, en este orden de frecuencia:

1. **Falta registrar la retención** que le practicó el cliente. La factura queda
   con ese saldo pendiente para siempre.
2. **Falta la nota de crédito** de una devolución ya acordada.
3. El cobro se registró **contra otro documento** del mismo cliente.

Y un caso que el reporte **no** descuenta a propósito:

- Una retención o nota de crédito cuyo documento de sustento **no existe** como
  factura ni como saldo inicial (por ejemplo, de una factura anterior al uso
  del sistema). Regístrela como saldo inicial o corrija el número.

## Comprobar la cartera con la contabilidad

El botón **Comprobar con Contabilidad** (en la cabecera de la tabla, junto a PDF y Excel)
compara el saldo de la cartera con el de las **cuentas por cobrar** de la
contabilidad (las configuradas para Facturas de Venta y Recibos de Venta), al
inicio y al final del período, y lista documento por documento (factura,
recibo, cobro, retención, nota de crédito o débito) lo que cada lado movió.
No modifica nada.

- **"Según Cartera"** es la suma de los saldos de **todas** las facturas,
  recibos y saldos iniciales de la empresa activa —también los ya cobrados y
  los cobrados de más—, con los abonos hasta cada fecha: lo mismo que el
  listado con *Estado: Todos* y esa *Fecha Hasta*.
- No aplica los filtros de cliente, vendedor, producto ni el consolidado: la
  cuenta contable no los distingue.
- Las **facturas en borrador** suman en la cartera pero no tienen asiento:
  salen como *Documento sin asiento*. Una retención o NC cuyo sustento no es
  ninguna factura de la cartera sale como *Documento que no suma aquí*.
- Solo la ve quien tiene acceso a la contabilidad: permiso de ver el módulo
  **Estados financieros** en la empresa activa.

Cómo leer la pantalla y qué significa cada situación:
[Comprobar un módulo con la contabilidad](../conceptos/comprobacion-con-contabilidad.md).

## Facturas en borrador (sin autorizar) también son cartera

El listado incluye **toda factura que no esté anulada**, también las que siguen
en **borrador** (aún sin autorizar por el SRI): las del POS que esperan la
respuesta del SRI y las **migradas** del sistema anterior que allá quedaron
pendientes, con error o devueltas por el SRI. Es el mismo criterio del buscador
de **documentos pendientes de cobro** de *Ingresos*, así que las dos pantallas
muestran las mismas facturas con el mismo saldo. Si una factura en borrador no
debe cobrarse, anúlela.

El **envío automático de estados de cuenta** a los clientes (automatizaciones)
sigue incluyendo solo facturas autorizadas.

## Cómo se evita cobrar dos veces el mismo documento

El cobro de una factura, un recibo o un saldo inicial se registra como un
**Ingreso** y pasa por la misma revisión que todos los ingresos: al guardar, el
documento se **bloquea** y su **saldo real** se vuelve a calcular en ese momento.
Si otra persona lo cobró mientras usted tenía abierta la ventana de cobro (desde
aquí, desde Ingresos o desde la factura), el sistema lo rechaza en vez de
cobrarlo dos veces. El botón de cobro queda bloqueado mientras se guarda, así que
un doble clic no genera dos ingresos.

## Personalizar columnas y filtros (para ti o para la empresa)

El botón **Personalizar**, arriba a la derecha del encabezado de filtros, lo tiene
**todo usuario**. Con **Solo para mí** cada uno elige, para sí mismo, las columnas
de la vista **Detallado** (por separado para la **pantalla**, el **Excel** y el
**PDF**), si el PDF sale vertical u horizontal y **qué filtros ve** arriba. Los
administradores (niveles 2 y 3) pueden elegir además **Toda la empresa**, que
aplica a todos los usuarios. Un usuario **solo puede ocultar más** de lo que dejó
la empresa: lo que ella ocultó le sale con un edificio con candado.

Cualquier columna se puede activar en cualquiera de los tres: Documento, Origen,
Cliente, RUC/Cédula, Vendedor, F.Emisión, F.Vencimiento, Días, Total, Abonos,
Notas de crédito, Retenciones, Cobrado, Saldo y Estado. *Documento* siempre se
muestra.

| Sin personalizar | Columnas |
|------------------|----------|
| Pantalla | Documento, Origen, Cliente, F.Emisión, F.Vencimiento, Total, Cobrado, Saldo, Estado |
| Excel | Las quince |
| PDF (vertical) | Documento, Origen, Cliente, F.Emisión, F.Vencimiento, Total, Cobrado, Saldo |

Filtros que se pueden ocultar: Documento, Estado, Vencimiento según, Vendedor,
Establecimientos (solo en la matriz), Fecha desde, Fecha hasta, Cliente y
Producto. **Un filtro oculto deja de filtrar**: el reporte, el Excel y el PDF usan
su valor inicial (*Todos*, *Saldo pendiente*, *Crédito del documento*, sin fechas,
sin cliente ni producto), aunque tuviera un favorito guardado con la estrella.

Reglas que se mantienen:

- La casilla de selección y la columna **Acciones** de la pantalla no se pueden
  quitar.
- **Vendedor** se omite sola cuando el listado ya está acotado a un vendedor.
- En el PDF, **Cliente** se omite sola cuando el listado es de un único cliente.
- En el PDF, el estado (*Vigente* / *30d vencida*) va junto a la fecha de
  vencimiento; si se activa la columna **Estado**, pasa a esa columna.
- La fila **TOTALES** del PDF suma los importes que estén visibles.

Las columnas de las vistas **Por cliente**, **Por producto** y **Por antigüedad**
no cambian (los filtros ocultos sí valen para todas las vistas). El paso a paso
está en la guía *Personalizar un reporte (para ti o para toda la empresa)*.

## Errores frecuentes

- **"timestamp out of range" (SQLSTATE 22008)**: un documento tenía un plazo de
  crédito absurdo (p. ej. una fecha escrita como número de días en el XML del
  proveedor). Desde ahora el vencimiento se calcula con un tope de 100 años y la
  pantalla carga; corrija el plazo de ese documento.
- **"El monto (…) supera el saldo pendiente (…)"**, **"Esta factura ya se
  encuentra pagada"** o **"… ya no tiene saldo suficiente"**: otro cobro ya cubrió
  parte o todo el documento; recargue el listado para ver el saldo actual.
- **Un cliente aparece debiendo algo que ya pagó**: revise si el ingreso quedó
  aplicado a esa factura concreta.
- **El saldo es menor de lo esperado**: puede haber notas de crédito aplicadas.
- **El modal de cobro muestra Nota Crédito 0.00 aunque emití la NC**: en los
  **saldos iniciales** era un error de la pantalla — la nota sí estaba
  descontada del saldo, pero el recuadro se mostraba siempre en cero; ya está
  corregido. En una **factura**, en cambio, significa que la nota no está
  enlazada: abra el **Historial de Cobros** y, si tampoco aparece ahí, revise en
  el módulo de Notas de Crédito el **documento modificado** (debe ser el número
  de la factura), que la NC no esté anulada y que se haya emitido desde el
  **mismo establecimiento** que la factura.
- **No veo las facturas de otro vendedor**: un usuario de nivel 1 sin el permiso
  de *acceso total* ve solo lo de su vendedor (documentos a su nombre y, sin
  vendedor, los de sus clientes) si es vendedor, y solo lo que él registró si no
  lo es (ver *Quién ve qué: nivel del usuario y permiso de Acceso total*). Si un
  vendedor no ve nada, revise que su ficha tenga el *Usuario del sistema* o la
  misma cédula que su usuario, y que los documentos lleven su nombre. Si faltan
  documentos **antiguos** a un usuario sin vendedor, suele ser porque se migraron
  a nombre de quien corrió la migración.
- **Un vendedor no ve una factura de su cliente**: si la factura lleva el nombre
  de otro vendedor, es de ese vendedor y no le aparece, aunque el cliente esté
  asignado a él.
- **Un vendedor ve la cartera de todos**: revise el nivel de su usuario (los
  niveles 2 y 3 ven la cartera completa) y que no tenga marcado *Acceso total*
  en este módulo.
- **Una serie no aparece en el modal de cobro**: está **inactiva**. Solo se
  ofrecen los puntos de emisión activos; actívela en Empresa, pestaña Puntos de
  Emisión (ver *Serie del cobro: solo puntos de emisión activos*).
- **Al hacer clic en una fila, el panel de detalle decía "HTTP 403"**: el panel
  consultaba el documento en los módulos de Facturas o Recibos de venta, y el
  usuario no tenía acceso a ellos. Ya está corregido: el detalle (y el PDF) se
  piden a Cuentas por Cobrar. Si ahora el panel muestra un aviso, es el motivo
  real (por ejemplo, que el documento no pertenece a su cartera).
- **No aparece el botón de cobro, de historial o de WhatsApp**: no es un error.
  El cobro exige permiso de crear en Cuentas por Cobrar y en Ingresos, el
  historial exige acceso al Reporte de cartera y WhatsApp exige que la empresa lo
  tenga configurado (ver *Acciones de cada documento*).
- **En el celular, el menú lateral se veía oscurecido y no dejaba elegir nada**:
  el fondo oscuro del menú quedaba por encima del propio menú en esta pantalla
  (y en las demás que tienen el panel de detalle). Ya está corregido.

## Consulta desde la app móvil

En la app del celular (iPhone y Android) está **Cuentas por cobrar** en el menú, para quien
tenga permiso de ver este módulo. Muestra los totales (saldo, vencido y al día),
el saldo de cada cliente de mayor a menor y, al tocarlo, sus documentos con
saldo, sus fechas y los días vencidos. Se filtra por **Pendientes**, **Vencidas**
o **Al día** y se busca por nombre o identificación.

Es solo consulta y de la empresa activa: no registra cobros, no exporta y no
tiene la vista consolidada. Aplica el mismo alcance del usuario que la web
(acceso total o solo lo propio, vendedor vinculado y vendedores que puede ver) y, como todo
reporte, solo documentos de producción. El vencimiento se cuenta según el plazo
del documento. Ver la guía *App móvil*.

## Historial de cambios
- **2.54** (21-12-2026) — Un **saldo inicial** cuya factura real (de producción, mismo cliente y número) entró después al sistema ya no se cuenta: el pendiente es la factura. Antes el mismo documento salía dos veces y se podía cobrar dos veces. Ver *Si la factura real entra después del saldo inicial* en el manual de Saldos Iniciales.
- **2.53** (12-12-2026) — **Personalizar** pasa a ser de cada usuario (*Solo para mí*); los administradores eligen además *Toda la empresa*. Nuevo: se pueden **ocultar filtros** de la tarjeta (Documento, Estado, Vendedor, fechas, Cliente, Producto…); un filtro oculto deja de filtrar. Ver *Personalizar columnas y filtros (para ti o para la empresa)*.
- **2.52** (11-12-2026) — **Ver solo seleccionados** también desde la vista **Detallado** (y *Por producto*): toma los clientes de los documentos marcados. Corregido: el botón se veía siempre y no hacía nada sin marcas; ahora aparece solo con algo marcado. El selector de tramos se ve solo en *Por antigüedad*.
- **2.51** (11-12-2026) — En la vista **Por cliente**, cada cliente lleva una **casilla**. Con el botón **Ver solo seleccionados** el listado, el PDF y el Excel salen solo con los clientes marcados. Ver *Elegir varios clientes de la lista para un solo reporte*.
- **2.50** (11-12-2026) — El **Excel** de las vistas Detallado y Por producto termina con una fila **TOTALES**. Corregido: en el PDF *Por producto*, la fila TOTALES sumaba varias veces el Cobrado y el Saldo de un documento con varios productos; ahora cada documento cuenta una sola vez, igual que en pantalla.
- **2.49** (11-12-2026) — Las vistas **Detallado** y **Por producto** terminan con una fila **TOTAL** (antes solo la tenían *Por cliente* y *Por antigüedad*). Ver *Fila de totales al final de la tabla*.
- **2.48** (10-12-2026) — Si la tabla es más ancha que la pantalla, la **barra para moverse a los lados** queda pegada al borde inferior de la ventana mientras bajas: ya no hay que bajar hasta el final de la lista para encontrarla. Los totales flotantes se apoyan encima de ella. En celular y tablet no aparece (la tabla se desliza con el dedo).
- **2.47** (09-12-2026) — Los botones **Limpiar** y **Mostrar** pasan al pie de la tarjeta de filtros, a la derecha; arriba quedan solo los filtros.
- **2.46** (05-12-2026) — Cuentas por cobrar en la **app móvil** (solo consulta): saldo por cliente y sus documentos. Ver *Consulta desde la app móvil*.
- **2.45** (17-11-2026) — Nuevo estado **Saldo a favor** en el filtro Estado: lista los documentos cobrados de más (cobros + retenciones + notas de crédito por encima del total), que antes se veían solo como *Pagada*. La columna Estado, el Excel y el PDF los rotulan **Saldo a favor**. Ver *Saldo a favor del cliente (documento cobrado de más)*.
- **2.44** (16-11-2026) — Con muchas filas, los **títulos de las columnas quedan fijos** bajo la tarjeta de filtros al bajar por la lista, y en las vistas *Por cliente* y *Por antigüedad* la fila de **TOTAL** queda **pegada al borde inferior de la pantalla** hasta llegar al final de la lista: títulos y totales se ven a la vez. El PDF y el Excel no cambian.
- **2.43** (10-11-2026) — Nuevo botón **Personalizar** (solo administradores): columnas de la vista Detallado elegibles por separado para pantalla, Excel y PDF, y orientación del PDF, para toda la empresa. Se pueden agregar columnas que antes solo estaban en el Excel (RUC/Cédula, Vendedor, Días, Abonos, Notas de crédito, Retenciones).
- **2.42** — Corregido: un documento con un plazo de crédito desmedido (millones de días) hacía fallar la consulta con *timestamp out of range*; el vencimiento ahora se limita a 100 años.
- **2.41** — El PDF de la factura que se envía por **WhatsApp** desde Cuentas por Cobrar usa la configuración del **establecimiento de la serie** de la factura (decimales, presentación de ítems, dirección, leyendas), igual que el módulo Facturas de Venta. Antes tomaba siempre el primer establecimiento de la empresa. El logo propio del punto de emisión sigue mandando.
- **2.40** — **Favoritos en los filtros**: estrella junto a Documento, Estado,
  Vencimiento según, Vendedor, Establecimientos y los tramos de la vista Por
  antigüedad. El valor marcado se pone solo al entrar y al presionar **Limpiar**.
- **2.39** — Al aplicar un filtro la pantalla se limpia antes de mostrar lo nuevo
  (tabla, tarjetas, contador y selección): ya no quedan a la vista cifras de la
  consulta anterior mientras carga o si la consulta falla. Cambiar las fechas o
  presionar **Limpiar** deja la tabla en blanco hasta presionar **Mostrar**.
- **2.38** — En el PDF **Detallado** y en el **Por antigüedad**, si se filtró un
  solo cliente ya no sale la columna **Cliente** (el nombre va en el resumen de
  filtros); en el de antigüedad tampoco la fila TOTAL, que repetía su única
  fila. Con varios clientes la columna se mantiene.
- **2.37** — Selector **Vencimiento según** (crédito del documento, plazo del
  cliente o fecha de emisión) y vista **Por antigüedad**: saldo de cada cliente
  repartido en columnas de días vencidos con tramos elegibles, también en PDF y
  Excel.
- **2.36** — Más rápido con mucha información: el listado y las tarjetas se
  calculan en una sola consulta que revisa retenciones y notas de crédito solo
  de los documentos que aún tienen saldo (antes recorría todo el histórico, tres
  veces por carga). Los **PDF** (Detallado, Por cliente y Por producto) se arman por bloques: con miles de documentos tardan
  segundos en vez de minutos, y la cabecera de columnas sigue apareciendo en cada
  hoja; los totales salen una sola vez, al final.
- **2.35** — Los mensajes de WhatsApp dicen **qué se cobra**: campo **Detalle
  de lo que se cobra** (editable) que se llena con los productos o servicios de
  los documentos, sin repetir conceptos. La ventana de WhatsApp de una fila
  muestra el mensaje tal como llegará. **Cuenta por Cobrar** envía ahora el
  saldo de todo el cliente y no solo el de la factura de la fila. Requiere
  editar las plantillas `factura_por_cobrar`, `cuenta_por_cobrar` y
  `estado_cuenta_cliente` con el texto sugerido y que Meta las apruebe; sin eso
  siguen saliendo como antes. Nueva sección *Detalle de lo que se cobra en los
  mensajes de WhatsApp*.
- **2.34** — El reporte muestra solo documentos de **producción**, aunque la empresa esté configurada en pruebas (ver el artículo *Los reportes solo muestran documentos de producción*).
- **2.33** — **Vendedores que puede ver**: el administrador puede desmarcar, por
  usuario, los vendedores cuya cartera no debe ver en este módulo (*Permisos
  por módulo*, tarjeta *Vendedores que puede ver — Cuentas por Cobrar*). Aplica
  al usuario de nivel 1 con acceso total; sin configurar nada, ve a todos. El
  selector *Vendedor* ofrece solo los marcados. Requiere
  `database/2026-10-06_usuarios_vendedores_ocultos.sql`.
- **2.32** — Nuevo botón **Comprobar con Contabilidad**: compara el saldo de la
  cartera con las cuentas por cobrar, documento por documento. Nueva sección
  *Comprobar la cartera con la contabilidad*.
- **2.31** — El botón de los filtros se llama ahora **Mostrar** (antes *Aplicar*).
- **2.30** — Las facturas en **borrador** (sin autorizar, incluidas las migradas que
  en el sistema anterior quedaron pendientes en el SRI) ahora aparecen en la cartera,
  igual que en el buscador de documentos pendientes de *Ingresos*. Antes una misma
  factura se podía cobrar desde Ingresos pero no salía aquí. Nueva sección *Facturas
  en borrador (sin autorizar) también son cartera*.

- **2.29** — Documentado cómo se impide cobrar dos veces el mismo documento (nueva sección *Cómo se evita cobrar dos veces el mismo documento*). Revisado: los tres cobros del módulo (factura, recibo y saldo inicial) validan el saldo real con el documento bloqueado, y el saldo que muestra el módulo coincide con el que usa esa validación.

- **2.28** — PDF: el **número de documento** ya no se monta sobre la columna de al lado.
  En la vista *Detallado* la columna **Documento** es más ancha, y en todas las vistas un
  número demasiado largo (p. ej. de un saldo inicial) se parte en dos líneas dentro de su
  celda.

- **2.27** — Los botones y enlaces de **PDF** de los documentos preguntan ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **2.26** — En la vista **Por cliente**, cada cliente con saldo tiene también
  un botón de **correo** que abre la revisión del envío masivo con sus facturas
  y recibos pendientes. El envío por correo (masivo o por cliente) incluye ahora,
  en el consolidado, los documentos de los otros establecimientos.

- **2.25** — En la vista **Por cliente**, cada cliente con saldo tiene un botón
  de **WhatsApp** para enviarle su **estado de cuenta**: resumen vencido o total
  de la deuda, con el número de documentos, el valor y la firma de la empresa.
  En el consolidado incluye los documentos de todos los establecimientos.
  Requiere la plantilla rápida `estado_cuenta_cliente` aprobada por Meta.
  Nueva sección *Estado de cuenta del cliente por WhatsApp*.

- **2.24** — Los **saldos iniciales** ya entran en la **cartera por vendedor**:
  toman el vendedor asignado al cliente. Antes, al elegir un vendedor quedaban
  fuera del listado, las tarjetas, el gráfico y las exportaciones, y la columna
  del asesor salía vacía. Actualizadas *Filtrar por vendedor* y *Columnas*.

- **2.23** — Los **PDF del listado** (vistas *Detallado*, *Por cliente* y *Por
  producto*) muestran el **número de página al pie** de cada hoja (*Página 2/5*).
  Actualizada *El PDF del listado*.

- **2.22** — En el PDF **Por cliente**, el **encabezado de columnas vuelve a
  repetirse bajo cada cliente**, además de seguir apareciendo al principio de
  cada página. Al unificar el listado en una sola tabla (2.20) el rótulo había
  quedado solo al tope de la hoja, así que un cliente que empezaba a media página
  mostraba sus documentos sin saber a qué columna correspondía cada valor. El
  primer cliente no lo repite: el encabezado de la tabla está justo encima.
  Actualizada *Vista "Por cliente"*.

- **2.21** — El **PDF de la vista *Detallado*** ya avisa cuando el filtro no
  devuelve nada: antes salía con las tarjetas en cero, sin encabezados de tabla y
  sin explicación; ahora imprime la cabecera de columnas y la línea *No se
  encontraron cuentas por cobrar con los filtros aplicados*, como ya hacían las
  vistas *Por cliente* y *Por producto*. Actualizada *El PDF del listado*.

  En pantalla, los **mensajes que ocupan toda la fila** de la tabla (*Elija los
  filtros y presione Mostrar*, *Cargando…*, *No se encontraron cuentas por
  cobrar*, los de error) se **ajustan al número de columnas de la vista activa**.
  En la vista *Por cliente* con la columna *Asesor* oculta —al filtrar por un
  vendedor, o siendo un usuario vendedor— la tabla tiene 10 columnas y esos
  mensajes seguían ocupando 11: el navegador agregaba una columna de más y la
  fila se salía del ancho de los encabezados.

- **2.20** — **El PDF *Por cliente* ya no sale con las líneas montadas.** Cuando
  la sección de un cliente empezaba en el último centímetro de la hoja, su
  primera línea se partía: unos datos quedaban pisando el pie de esa página, el
  resto se repartía entre las hojas siguientes y aparecían **una o dos páginas
  casi en blanco** con renglones sueltos. Ocurría en uno de cada cinco reportes
  de varias páginas, según dónde cayera el corte. Ahora todo el listado va en
  **una sola tabla** —cada cliente es una fila de cabecera dentro de ella—, así
  que ninguna línea se corta y el **encabezado de columnas se repite en todas
  las páginas** (antes solo aparecía al empezar cada cliente). La separación
  entre clientes, los anchos de las columnas y el resto del diseño no cambian.
  El mismo arreglo se aplicó al PDF *Por proveedor* de **Cuentas por pagar**.
  Actualizada *PDF y Excel de esta vista*.

- **2.19** — La columna **Días** pasa a mostrar la **antigüedad del documento**
  —días desde su emisión hasta la *Fecha Hasta* del filtro, o hasta hoy si no hay
  corte— en vez de los días vencidos. El estado *VENCIDA / VIGENTE*, el color rojo
  y los tramos del gráfico de antigüedad **no cambian**: siguen calculándose desde
  la fecha de vencimiento contra el día de hoy. En el Excel la columna se llama
  ahora *Días*, no *Días Vencidos*.

  En los **PDF** del módulo, además: las **cuadrículas de las tablas de
  documentos se marcan** (antes las líneas casi no se veían al imprimir), en la
  vista *Por cliente* se **duplicó la separación entre un cliente y el
  siguiente**, y la cabecera de cada cliente **ya no lleva el RUC delante del
  nombre**. Actualizadas *Vista "Por cliente"*, *El PDF del listado* y la nueva
  *La columna Días y el estado de vencimiento*.

- **2.18** — **El centavo pendiente ya se puede cobrar.** El saldo de
  $0.01 que este reporte mostraba como pendiente no se ofrecía en *Ingresos*,
  que lo daba por pagado. Los dos módulos usan ahora el mismo criterio: **hay
  saldo mientras quede al menos un centavo**. Este reporte no cambia; el que se
  corrigió fue Ingresos.

- **2.17** — Los **PDF del módulo se leen más grandes**: la tabla pasa de 7 a
  **8 puntos** y los encabezados de columna de 7.5 a **8.5**; el recuadro
  *Filtros aplicados* queda en 8 puntos, con su título en 8.5. Las columnas
  siguen entrando en el A4 vertical (un listado de 250 documentos ocupa una
  página más que antes). Actualizada *El PDF del listado*.

- **2.16** — El **PDF del listado** vuelve a imprimir el recuadro **Filtros
  aplicados** (alcance, tipo de documento, estado, vendedor, producto, período y
  cliente), con la misma descripción que encabeza el Excel, en las tres vistas
  (*Detallado*, *Por cliente* y *Por producto*). Además, **al filtrar por un
  vendedor se oculta su columna** —*Vendedor* en el Excel detallado y *Asesor* en
  la vista *Por cliente*, en pantalla, PDF y Excel—: repetía el mismo nombre en
  todas las filas y ese nombre ya consta en el resumen de filtros; el espacio
  pasa a *N. Documento*. Vale también para el usuario con el filtro fijo en su
  propio vendedor; el de nivel 1 sin vendedor vinculado conserva la columna.
  Actualizadas *El PDF del listado*, *Filtrar por vendedor*, *Quién ve qué* y
  *Vista "Por cliente"*.

- **2.15** — Cada fila tiene un botón **PDF** que descarga la factura o el recibo
  (el mismo de sus módulos), también para quien no tiene acceso a Facturas o
  Recibos de venta. Los botones que no se pueden usar **ya no se muestran**: el
  **cobro** exige permiso de crear en Cuentas por Cobrar **y en Ingresos**
  (también lo valida el servidor), el **historial** exige acceso al **Reporte de
  cartera** y **WhatsApp** solo aparece si la empresa lo tiene configurado. En el
  consolidado, el botón de cobro sin permiso ya no sale deshabilitado: no
  aparece. El **detalle del documento** (clic en la fila) deja de responder
  *HTTP 403* a quien no tiene acceso a Facturas o Recibos, y en el consolidado
  muestra el detalle completo del documento de otra sucursal. El **PDF del
  listado** ya no imprime el recuadro de filtros aplicados (el Excel sí). En el
  celular, los botones PDF, Excel y Envío Masivo Email quedan solo con su ícono
  y el **menú lateral** vuelve a responder. Nueva sección *Acciones de cada
  documento*; actualizadas *El PDF del listado*, *Registrar el cobro*,
  *Historial de la factura* y *Consolidado de establecimientos*.

- **2.14** — Los **administradores (nivel 2)** ven la cartera completa aunque no
  tengan marcado *Acceso total*, igual que el superadministrador, y pueden
  cobrar, ver el historial y notificar cualquier documento. El permiso sigue
  decidiendo solo para los usuarios de nivel 1. El vendedor sin acceso total pasa
  a ver **solo lo de su vendedor**: los documentos a su nombre y, si no tienen
  vendedor, los de sus clientes asignados; ya no ve ni puede cobrar los documentos
  de sus clientes emitidos a nombre de otro vendedor. A estos usuarios el **filtro
  Vendedor** les aparece fijo en su nombre, también en el encabezado del Excel y
  del PDF. Es la misma regla del Reporte de Ventas y del Reporte de Ventas por
  Vendedor, que ahora comparten los tres módulos. Sección *Quién ve qué*
  actualizada.
- **2.13** — El **PDF** (en sus tres vistas) lleva el **logo de la empresa a la
  izquierda del nombre**. Su recuadro de filtros aplicados se acorta: ya no
  muestra la vista, el alcance, el tipo de documento ni el estado, y *Producto*
  y *Cliente* salen solo cuando se filtró por ellos. El Excel no cambia. Nueva
  sección *El PDF: logo y filtros del encabezado*.
- **2.12** — El permiso de **Acceso total** ahora se aplica **por vendedor**: sin
  él, el vendedor vinculado al usuario (campo *Usuario del sistema* de su ficha o
  la misma cédula) ve la cartera de sus **clientes asignados** y los documentos
  emitidos a su nombre, en la tabla, las tarjetas, la antigüedad, las vistas
  agrupadas, el PDF, el Excel, el cobro, el historial y los envíos. Quien no es
  vendedor sigue viendo solo lo que él registró. Antes (2.9) se miraba solo quién
  registró el documento, así que un asesor no veía las facturas de sus clientes
  hechas por caja. Sección *Quién ve qué* actualizada.
- **2.11** — Se quitó la fila **SUBTOTAL** de cada cliente en la vista *Por
  cliente*: su saldo ya aparece en la línea del cliente y en la cabecera de la
  sección del PDF y el Excel. El **TOTAL GENERAL** del listado se mantiene.
- **2.10** — En el PDF y el Excel de la vista *Por cliente*, la cabecera de cada
  sección muestra el **saldo** en lugar del número de documentos:
  `1715920656001 - ALVAREZ RAZO FABRICIO GABRIEL · saldo: 1,234.56`.
- **2.9** — El módulo respeta el permiso de **Acceso total**: quien no lo tiene
  ve solo los documentos que él registró, tanto en la tabla como en las tarjetas,
  el gráfico de antigüedad, las vistas agrupadas y las exportaciones, y ya no
  puede cobrar, consultar el historial ni notificar documentos de otro usuario.
  Antes el permiso no cambiaba nada: cualquiera con permiso de ver la cartera la
  veía completa. Nueva sección *Quién ve qué: el permiso de Acceso total*.
- **2.8** — En la vista *Por cliente* (y en la de *Por producto*) las secciones
  salen ahora en **orden alfabético**, no por saldo, tanto en pantalla como en
  el PDF y el Excel. La línea de cada cliente muestra además su **saldo junto al
  nombre**, en una etiqueta de color. El **PDF sale en hoja vertical** (antes
  horizontal) en las tres vistas.
- **2.7** — El listado se abre **ordenado por cliente de la A a la Z** (antes
  salía por fecha de vencimiento) y ahora se puede **ordenar por cualquier
  columna** haciendo clic en su título, como en el Reporte de Ventas. El orden
  elegido queda guardado para el usuario y **el PDF y el Excel salen con ese
  mismo orden**. Nueva sección *Ordenar el listado*.
- **2.6** — El **detalle de cada cliente** (vista *Por cliente*) pasa a mostrar
  **fecha, n. de documento, total, NC, abonos, retenciones, saldo, días y
  asesor**, en vez de repetir las columnas del listado general; el **PDF** y el
  **Excel** de esa vista salen con las mismas columnas. De paso se corrigió que
  las fechas del listado se mostraban **un día antes** del real (se interpretaban
  en horario UTC).
- **2.5** — La vista **Por cliente** ahora se lee como el **mayor de una
  cuenta**: cada cliente es una línea con su **saldo por cobrar** y, al
  desplegarla, aparecen sus documentos cerrados con una fila de **SUBTOTAL**;
  al final del listado, el **TOTAL GENERAL**. El **PDF** y el **Excel** de esa
  vista salen con la misma estructura (antes salían siempre como lista plana,
  y en pantalla la agrupación no mostraba subtotales ni total general). Además,
  al entrar al módulo **ya no se carga nada**: el listado se consulta al
  presionar **Aplicar**. Nuevas secciones *El listado se consulta al presionar
  Aplicar* y *Vista "Por cliente": la cartera como el mayor de una cuenta*.
- **2.4** — El buscador de **Cliente** (y el de **Producto**) ya no distingue
  tildes ni eñe —`PENA` encuentra a *MENDOZA PEÑA*, `COMPANIA` a *COMPAÑIA*— y
  busca por palabras sueltas en cualquier orden, igual que el resto de
  buscadores del sistema. Antes exigía escribir el texto exacto, con sus tildes
  y en el mismo orden. Nueva sección *Buscar el cliente: tildes, ñ y varias
  palabras*.
- **2.3** — Un mismo cliente cargado **dos veces** —una ficha con la cédula y otra con el
  RUC, que es esa cédula + `001`— deja de aparecer partido en dos: el buscador
  muestra una sola entrada, el listado trae los documentos de las dos fichas, la
  vista agrupada las junta en una tarjeta y el envío masivo manda un solo correo.
  Nueva sección *Un mismo cliente registrado con cédula y con RUC*.
- **2.2** — La lista **Serie** del modal de cobro ya no ofrece puntos de emisión
  **inactivos**: solo los activos, igual que Ingresos y Facturas de Venta. El
  servidor también rechaza un cobro con una serie inactiva, y si la empresa no
  tiene ninguna activa la lista lo indica (*Sin series activas*). Nueva sección
  *Serie del cobro: solo puntos de emisión activos*.
- **2.1** — El listado abre más rápido: la consulta que arma la cartera dejó de
  recalcular por cada documento a qué ambiente pertenece su empresa, lo que en
  bases con muchos documentos degradaba la pantalla entera. También se corrigió el
  orden: las filas con la misma fecha de vencimiento ya no cambian de posición
  entre una carga y otra.
- **2.0** — El **Historial de Cobros** deja de listar solo los ingresos: ahora
  muestra también las **retenciones**, las **notas de crédito** (abonan) y las
  **notas de débito** (cargan), cada una con su tipo, número y monto, con el
  total abonado y los cargos separados en el pie. Aplica tanto a facturas como a
  saldos iniciales. Nueva sección *Historial de la factura*. Además: en el modal
  de cobro de un **saldo inicial**, el recuadro **Nota Crédito** mostraba
  siempre 0.00 aunque la nota sí estuviera descontada del saldo — ya muestra el
  valor real; y un ingreso pagado con **varias formas de cobro** ya no aparece
  repetido ni se suma dos veces en el total.
- **1.9** — Buscador **Producto** con lista y etiquetas (igual que Cliente) y
  nueva vista **Por producto**: la cartera agrupada por producto con cantidad,
  valor del producto, cobrado y saldo de los documentos, exportable a PDF y
  Excel. Aplica a facturas y recibos; los saldos iniciales no tienen líneas y
  quedan fuera con este filtro o en esta vista.
- **1.8** — Consolidado, fase 2: desde la matriz ya se puede **registrar el
  cobro** de una factura, recibo o saldo inicial de otra sucursal. El ingreso se
  registra en los libros de la sucursal dueña (sus series, secuencial, conceptos,
  formas de cobro y contabilidad) y exige permiso de crear en esa sucursal. El
  correo y el WhatsApp siguen enviándose desde la sucursal.
- **1.7** — Nuevo filtro **Establecimientos** para ver la cartera **consolidada
  de todos los establecimientos del mismo RUC**, disponible solo desde la
  **matriz** del grupo (fase 1, solo lectura): los documentos de las sucursales
  se listan con el badge de su establecimiento, suman en tarjetas, antigüedad,
  PDF y Excel, y permiten ver su historial, pero el cobro, el correo y el
  WhatsApp se registran desde la empresa dueña del documento. El buscador de
  cliente cruza por identificación entre establecimientos.
- **1.6** — El PDF y el Excel exportados muestran, bajo el encabezado, los
  **filtros aplicados** (tipo de documento, estado, vendedor, período y cliente),
  para que quien lo reciba sepa exactamente qué cartera está viendo. En el Excel
  los montos ahora son celdas numéricas con dos decimales y sin separador de
  miles, listas para sumar.
- **1.5** — Nuevo filtro **Vendedor** en la tarjeta de filtros: acota facturas y
  recibos al vendedor asignado en el documento. Aplica a listado, tarjetas,
  gráfico de antigüedad y exportaciones. Los saldos iniciales, que no tienen
  vendedor, se excluyen mientras haya un vendedor seleccionado. El Excel
  incorpora la columna **Vendedor**.
- **1.4** — Los **saldos iniciales** respetan la fecha de corte igual que las
  facturas: con Fecha Hasta, un cobro, retención o nota de crédito posterior a
  esa fecha ya no descuenta el saldo inicial (antes se usaba el acumulado
  cobrado sin importar la fecha). Aplica al listado, a las tarjetas y al
  gráfico de antigüedad.
- **1.3** — Corrección del cruce del saldo: (1) una retención que sustenta
  varias facturas ya no resta su total completo a cada una, sino solo el valor
  retenido de las líneas de cada factura; (2) las retenciones y las notas de
  crédito/débito se enlazan a la factura comparando el número **normalizado** (sin guiones, con ceros a la izquierda) del
  número, así un formato distinto (`001-001-1120`) ya no deja el abono sin
  descontar. La misma regla quedó compartida con Ingresos y Facturas de Venta.
- **1.2** — El envío masivo de correo ahora agrupa por cliente: un solo correo
  con la tabla resumen de todos sus documentos pendientes (facturas y recibos)
  y el total, con ventana previa para revisar, corregir o completar el correo
  de cada cliente antes de enviar.
- **1.1** — Se incorporan los recibos de venta al listado y se agrega el filtro
  **Documento** (Todos / Facturas de venta / Recibos de venta / Saldos
  iniciales). Cobro, historial y recordatorio por correo disponibles para
  recibos.
- **1.0** — Versión inicial.
