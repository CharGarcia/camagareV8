---
titulo: Notas de crédito
resumen: Documento que anula o rebaja total o parcialmente una factura de venta ya autorizada.
categoria: Ventas
ruta_modulo: modulos/notas_credito
tipo: modulo
visibilidad: todos
etiquetas: personalizar nota de credito, color de la nota de credito, diseño del pdf, falta completar, campo obligatorio, campo vacio, texto gris, cursor en el campo, nota de credito, notas de credito, devolucion, descuento, anular factura, corregir factura, sri, buscar nota de credito, buscador, filtros, filtrar notas de credito, buscar por producto, filtro de fechas, documento modificado, chips, aparecen notas que no busque, resultados que no corresponden, buscar por clave de acceso, lote, lotes, nup, serial, numero de serie, caducidad, vencimiento, fecha de vencimiento, devolver al inventario, reingreso de stock, devolucion de mercaderia, lote equivocado, bodega de reintegro, sin bodegas asignadas, no tiene bodegas, no se refleja en inventario, no aparece en inventario, no devolvio stock, informacion adicional, info adicional, limite de caracteres, maximo 300 caracteres, value too long, no se pudo guardar la nota, codigo, codigo del producto, columna codigo, buscar por codigo, iva, tarifa iva, iva 12, 12%, iva anterior, iva historico, factura año anterior, exento, no objeto de impuesto, tarifa 0, descuento por pronto pago, pronto pago, descuento posterior, descuento comercial, rebaja de precio, bonificacion, no afecta inventario, sin afectar inventario, sin devolver mercaderia, nota de credito sin productos, linea libre, linea manual, subtotal negativo, valor negativo, descuento mayor, sin bodega, invalid input syntax for type integer, vendedor, asesor, vendedor de la nota de credito, cambiar vendedor, comision, motivo, cambiar vendedor nota autorizada, corregir vendedor, vendedor de la factura, vendedor equivocado, vendedor del cliente, imprimir, impresora, aviso, avisos, novedad sri, documentos con novedad, devuelto, no autorizado, pendientes de enviar, borrador, borradores, pdf en dos hojas, segunda hoja casi vacia, totales en otra pagina, el pdf corta la pagina, hoja de mas, registrar otra nota, nueva nota despues de guardar, seguir en esta, crear otra, elegir lote, escoger lote, que lote devolver, columna lote, columna nup, devolver a otro lote, lote no salio con la factura, solo quedan por devolver, numero saltado, se salto un numero, falta un numero, no sigue el secuencial, secuencial no consecutivo, error 45, secuencial registrado, no autorizada, reusar numero, estado:eliminada, ver notas eliminadas, nota de credito eliminada, nota borrada, restaurar nota de credito, recuperar nota eliminada, deshacer eliminar, no puedo buscar clientes, no aparecen clientes, no aparecen productos, no puedo buscar productos, usuario nivel 1 no ve clientes, nota de credito migrada, asiento migrado, corregir asiento migrado, no deja modificar el asiento, boton actualizar, guardar o actualizar, dice actualizar, descripcion cortada, no se ve toda la descripcion, ancho de columna, ensanchar columna, pdf de la nota de credito, numero de items, cantidad de lineas, tabla de productos, diseño del detalle, factura no existe, factura no encontrada, numero de factura equivocado, punto de emision equivocado, nota de credito no se cruza, no descuenta la factura, no rebaja el saldo, factura de otro cliente, anular nota de credito, anular en el sri, anular sin entrar al portal, esperando al receptor, el cliente debe aceptar la anulacion, sin efecto, sigue autorizada en el sri
version: 1.59
orden: 30
estado: activo
---

La **nota de crédito** es el documento con el que se corrige una factura ya
emitida: una devolución de mercadería, un descuento posterior o un error en el
valor facturado.

No confundir con anular: la anulación deja la factura sin efecto por completo; la
nota de crédito rebaja una parte (o el total) dejando el rastro de por qué.

## Solo sobre facturas autorizadas

Únicamente se puede emitir una nota de crédito sobre una factura en estado
**autorizado**. Si la factura todavía está en borrador o fue rechazada por el
SRI, corrija la factura directamente: no hace falta nota de crédito.

El campo **Factura / Documento a modificar** lista solo las facturas (y saldos
iniciales) del cliente con **saldo pendiente mayor a cero**: total menos cobros,
notas de crédito y retenciones ya aplicadas. Cada opción muestra el total y el
saldo. Una factura ya pagada no aparece en la lista; si igual necesita emitir la
nota sobre ella, puede escribir el número a mano.

Para **buscar una factura por su secuencial**, escriba solo el número (por ejemplo
`1311`): la lista muestra las facturas del cliente cuyo número lo contiene. Para
digitar el número completo, escríbalo con sus 15 dígitos o con guiones
(`001-001-000001311`); al salir del campo, un número de hasta 9 dígitos se completa
como `001-001-` más el secuencial.

### Aviso si la factura no existe en el sistema

Al **Guardar**, el sistema comprueba el número del campo *Factura / Documento a
modificar* y muestra un aviso cuando:

- **La factura no existe**: no hay ninguna factura ni saldo inicial con ese número
  en la empresa. Suele pasar con el punto de emisión equivocado (por ejemplo
  `001-001-…` en lugar de `001-101-…`; recuerde que un número de hasta 9 dígitos se
  completa como `001-001-`).
- **La factura está anulada**.
- **La factura es de otro cliente**.

Puede **Revisar el número** (el cursor vuelve al campo) o **Guardar de todas
formas**, por ejemplo si la factura se emitió en otro sistema. Tenga en cuenta que
una nota de crédito a un número que no existe **no rebaja el saldo** de ninguna
factura en la cartera, y una vez autorizada por el SRI no se corrige: hay que
anularla en el SRI y emitir otra con el número correcto.

### Por qué el número de factura se puede escribir libremente

El campo *Factura / Documento a modificar* acepta cualquier número **a propósito**:
algunas empresas emiten la nota de crédito en CaMaGaRe sobre facturas hechas en
**otro sistema** (antes de usar CaMaGaRe o en otro programa). Si el campo solo
aceptara facturas registradas aquí, esas notas de crédito no se podrían emitir. Por
eso el sistema avisa, pero no bloquea.

Según el Reglamento de Comprobantes de Venta del SRI, la nota de crédito debe
indicar el **número y la fecha de la factura que modifica**. Además, solo puede
emitirla **quien emitió esa factura** y a nombre del **mismo cliente**. El SRI **no
comprueba** que ese número corresponda a una factura real: autoriza el documento con
el número que se le envía. Que el número sea el correcto es responsabilidad de quien
emite la nota de crédito.

Recomendaciones:

- Elija la factura de la **lista** que aparece al seleccionar el cliente, en lugar
  de escribir el número a mano.
- Si la escribe, use el **número completo** con su establecimiento y punto de
  emisión (por ejemplo `001-101-000031159`). Si escribe solo el secuencial, se
  completa como `001-001-`, que puede no ser su punto de emisión.

### Si la nota se emitió con un número de factura equivocado

Una nota de crédito autorizada por el SRI no se puede modificar. Para corregirla:

1. **Anúlela en el SRI**.
2. **Anúlela también en el sistema**.
3. **Emita una nueva nota de crédito** sobre la factura correcta.

## No puede superar el total de la factura

La suma de **todas** las notas de crédito de una factura no puede exceder su
importe total. Si lo intenta, el sistema muestra el total acumulado y el de la
factura, y no deja guardar.

Esto contempla el caso de varias notas parciales: la tercera nota no puede
llevarse por delante lo que ya rebajaron las dos anteriores.

## Cómo se emite

1. Desde la factura, genere la nota de crédito (o, desde **Nueva Nota de Crédito**,
   elija el cliente y luego la factura).
2. Revise el **Vendedor** (junto a *Bodega Reintegro*): se llena solo y puede cambiarlo.
3. Indique el **motivo** de la devolución o el ajuste (campo *Motivo SRI*, a la derecha de
   la *Fecha del documento*).
4. Deje solo las líneas y cantidades que se devuelven o rebajan.
5. Revise el total.
6. Guarde y envíe al SRI.

### El vendedor de la nota

El campo **Vendedor** indica a qué asesor se le descuenta la nota en los reportes.

- Al elegir la **factura a modificar** se propone el **vendedor de esa factura**: la
  nota se le descuenta a quien hizo la venta, aunque hoy el cliente tenga asignado otro
  vendedor. Da lo mismo crear la nota desde este módulo o desde la factura o el recibo.
- Mientras no se elija la factura, o si el documento es un **saldo inicial** o una factura
  sin vendedor, queda el **vendedor asignado al cliente** (ficha del cliente).
- Se puede cambiar por otro o dejar en *Seleccione...* (sin vendedor).
- Solo se listan vendedores activos. Si el vendedor de la factura o de una nota ya
  guardada fue desactivado, se muestra igual con la marca *(inactivo)*.
- El **Reporte de Ventas** (filtro *Vendedor*) y el **Reporte de Ventas por Asesor**
  toman el vendedor guardado en la nota.

### Información adicional

Las filas de *Info. Adicional* (concepto / detalle) viajan en el XML y salen en el
RIDE. El **concepto** admite hasta **300 caracteres** y el **detalle** hasta
**500**; el campo no deja escribir más. Si un texto más largo llegara por otra
vía (por ejemplo, copiado desde la factura de origen), se recorta al tope en vez
de rechazar la nota.

### Columna Código

Cada línea del detalle muestra el **Código** del producto o servicio, igual que en la
factura de venta. Al cargar la factura de origen se llena solo. También sirve para
buscar: al escribir un código aparece la lista de productos y, al elegir uno, se
completan código, descripción, precio e IVA. Si escribe un código a mano sin elegir
de la lista, la línea queda como ítem libre con ese código. Editar la descripción
limpia el código, porque deja de corresponder al producto.

### Ver la descripción completa de cada ítem

El detalle se ve igual que en **Facturas de Venta**: la **Descripción** muestra
todo su texto y la fila crece en alto según lo que se escriba (pasadas unas diez
líneas, el campo muestra su propia barra). Las columnas **Código** y
**Descripción** se ensanchan arrastrando el borde derecho de su encabezado; con
**doble clic** en ese borde se ajustan al texto más largo. El ancho elegido queda
guardado para su usuario. Al pie de la tabla, **Items:** indica cuántas líneas tiene la nota.

### El IVA de cada línea viene de la factura

Al cargar la factura de origen, cada línea toma la **tarifa de IVA con la que se
facturó**, no la tarifa actual del producto. Una factura de un año anterior con IVA
**12%** genera la nota con **12%**, aunque esa tarifa ya esté inactiva en el sistema;
en esa línea el selector de IVA muestra *12%* además de las tarifas vigentes. En una
línea nueva agregada a mano solo aparecen las tarifas vigentes.

La tarifa se reconoce por el **código del SRI**, no solo por el porcentaje: así una
línea **Exenta de IVA** o **No objeto de impuesto** conserva su código aunque las tres
tarifas de 0% tengan el mismo porcentaje.

### Cómo leer la columna Subtotal

La columna **Subtotal** de cada línea muestra el valor **neto: cantidad x precio
unitario, menos el descuento de esa línea, y sin IVA**. Es el mismo criterio de
la factura de venta y el mismo valor que viaja al XML del SRI y al RIDE.

El subtotal de una línea **nunca puede ser negativo**. Cantidad, precio y descuento
no aceptan el signo menos, y el **descuento no puede ser mayor que cantidad x precio**.
Si la línea queda así (por ejemplo, con un valor pegado), el subtotal se ve en rojo y
al guardar aparece el aviso con el campo a corregir.

En el pie, el **Subtotal** es el bruto (antes de descuentos) y el descuento se
resta en su propia línea, igual que en la factura de venta. Es decir: la suma de
la columna Subtotal del detalle equivale a **Subtotal menos (-) Descuento**. Si
la nota no tiene descuentos, ambos valores coinciden.

Los **Subtotal 15%**, **Subtotal 0%**, etc. del pie son bases imponibles netas:
ya tienen el descuento aplicado, de modo que el IVA que se muestra debajo es
exactamente el porcentaje de esa base.

## Registrar otra nota de crédito después de guardar

Al guardar una nota de crédito **nueva** desde el módulo, la ventana no se cierra: queda
abierta en solo lectura con la nota ya numerada y aparece la pregunta *"¿Desea registrar
una nueva nota de crédito o seguir en esta?"*:

- **Registrar nueva**: limpia la ventana para empezar otra nota en el acto, sin cerrar ni
  volver a pulsar **Nueva**.
- **Seguir en esta**: deja abierta la nota recién guardada para enviarla al SRI, sacar el
  PDF o mandarla por correo.

La pregunta no aparece al actualizar una nota ya guardada, ni cuando la nota se crea desde
una factura de venta o un recibo (ahí la nota nace de ese documento).

## Si se cierra el modal sin guardar

Mientras se captura una nota de crédito nueva, el sistema va guardando un
borrador local en el navegador. Si el modal se cierra sin guardar (o si falla el
guardado por un corte de red), al volver a **Nueva nota de crédito** aparece un
aviso con el nombre del cliente y dos opciones: **Cargar borrador**, que repone
cliente, motivo, documento modificado, las líneas del detalle con sus cantidades,
precios, descuentos y tarifa de IVA, y la información adicional; o **Nueva
nota**, que descarta el borrador y empieza en blanco.

El borrador es por usuario y por empresa, y se descarta solo al guardar la nota
o al elegir "Nueva nota".

## Al abrir una nota de crédito

La ventana se abre **siempre en la pestaña «Nota de crédito»**, aunque la última
vez se haya cerrado en Asiento contable o SRI. Así se ven de inmediato los datos
de la nota que se acaba de abrir; las demás pestañas cargan su información al
entrar en ellas. Si abre dos notas seguidas muy rápido, se muestra siempre la
última que eligió. Lo mismo aplica al abrir la nota desde la factura de venta.

## Editar y eliminar

Solo se pueden **editar** o **eliminar** notas de crédito en estado **borrador**.
Una vez enviada y autorizada, el documento es definitivo ante el SRI: si está
mal, hay que gestionarlo como cualquier comprobante autorizado erróneo.

**Excepción: el vendedor.** En una nota ya autorizada (o anulada) el campo
**Vendedor** sigue habilitado: se elige el nuevo y se pulsa **Guardar**. Solo se
cambia el vendedor (el vendedor no va en el XML del SRI, solo se usa en los
reportes), y el cambio queda en el historial del registro. Requiere el permiso de
modificar. Funciona igual que en **Factura de Venta**.

**Botón Guardar o Actualizar.** El botón del pie dice **Guardar** al crear la nota,
al abrirla y justo después de guardarla. Pasa a decir **Actualizar** solo cuando la
nota ya existe y modificas algo (fecha, motivo, bodega, vendedor, ítems o
información adicional). Si deshaces el cambio, vuelve a decir *Guardar*, igual que en
**Factura de Venta**.

## Número saltado: nota de crédito eliminada que ya pasó por el SRI

La regla es la misma para todos los comprobantes electrónicos: ver
[Comprobantes eliminados y números del SRI](../conceptos/comprobantes-eliminados-y-secuenciales.md).

El número de una nota nueva no siempre es "la última + 1". Qué pasa con el número
de una nota de crédito eliminada depende de lo **último** que respondió el SRI:

| Último resultado del SRI | ¿Se vuelve a usar el número? |
|---|---|
| Nunca se envió, o **DEVUELTA** | Sí: la siguiente nota nueva lo toma. |
| **NO AUTORIZADA** | Sí: la siguiente nota nueva lo toma. El SRI acepta ese número con otra clave de acceso (otra fecha). |
| **RECIBIDA** o **EN PROCESAMIENTO** (sin resolver) | No: el SRI todavía puede autorizarla. Se salta. |
| **AUTORIZADA** | No: el número ya es de ese comprobante. Se salta. |

Cuando se salta, usar ese número en una nota nueva haría que el SRI la rechace con
*«ERROR 45 SECUENCIAL REGISTRADO»*, por eso se propone el siguiente libre.

Para revisar qué nota se eliminó con un número que falta, o para no perder ese
número, **solo el superadministrador** la restaura desde el listado de este módulo
con `estado:eliminada` (ver abajo); los demás usuarios deben pedírselo. Esto vale
también para las notas de crédito abiertas desde **Facturas de Venta**.

### Ver y restaurar notas de crédito eliminadas desde el listado

El superadministrador puede ver las notas eliminadas escribiendo en el buscador:

```
estado:eliminada
```

Aparecen **todas** las notas de crédito eliminadas del ambiente actual, hayan
pasado o no por el SRI, atenuadas, con el número tachado y dos etiquetas:
**Eliminada** y lo que pasó con ella en el SRI (**No enviada al SRI**, **SRI: NO
AUTORIZADA**, **SRI: RECIBIDA**, etc.). Se combina con los demás filtros, por
ejemplo `estado:eliminada serie:001-001` o `estado:eliminada cliente:perez`. Para
los demás usuarios este filtro no muestra nada.

Al hacer clic en una fila se pide confirmación y la nota se **restaura como
borrador** con su mismo número. Sirve para una nota que se eliminó **sin haberse
registrado en el SRI** o que quedó **NO AUTORIZADA**: al reenviarla con la fecha de
hoy cambia la clave de acceso y el SRI la acepta con el mismo número.

Qué tener en cuenta:

- Solo se restauran notas que se eliminaron **en borrador**.
- No se restaura si su **período contable está cerrado**, si otra nota vigente ya
  usa ese número (pasa con las NO AUTORIZADAS o nunca enviadas: la siguiente nota
  nueva toma su número), si al eliminarla se **revirtió inventario** (la devolución
  de mercadería no se rehace) o si la nota **afectó el devengado de una
  suscripción** (al eliminarla se devolvió). En esos casos hay que emitirla de nuevo.
- La restauración queda registrada en el historial del sistema (acción *RESTAURAR*).

## Efecto en el inventario y la cartera

Una nota de crédito por devolución **devuelve la mercadería al inventario** y
reduce el saldo por cobrar de esa factura. La devolución de stock ocurre solo si el
establecimiento tiene activado **"La facturación afecta al inventario"** (Empresa →
Facturación): con esa opción apagada la venta no descontó nada, así que tampoco hay
nada que devolver.

La mercadería vuelve **con el mismo lote, NUP / serial y fecha de caducidad** con que
salió en la factura que la nota modifica; no hay que digitarlos.

La devolución es el espejo exacto de la venta:

- **Combos y kits**: vuelven también sus **componentes**, en la misma proporción en
  que salieron (3 combos con 2 envases cada uno devuelven 6 envases).
- **Servicios**: un producto de tipo servicio no sale con la venta y tampoco entra
  con la nota, aunque esté marcado como inventariable.
- **Otra unidad** (p. ej. se vendió 1 CAJA X100): vuelve en la unidad del producto
  (100 unidades). Si el ítem de la nota no quedó enlazado a su línea de la factura,
  se toma la unidad en que la factura vendió ese producto, siempre que haya sido una
  sola.

### La bodega de reintegro, cuando la nota devuelve productos

La mercadería vuelve a la bodega elegida en **Bodega Reintegro**. Ese campo es
obligatorio **cuando la nota lleva al menos una línea con un producto inventariable**:
sin bodega, la nota no deja guardar. Si todas las líneas son libres (sin producto) o
de servicios, la bodega no hace falta, porque la nota no mueve inventario (ver la
sección siguiente).

El combo solo muestra las bodegas a las que el usuario tiene acceso (**Bodegas →
Accesos**). Si al usuario le denegaron **todas** las bodegas, puede emitir notas por
descuento, pero no notas que devuelvan productos: al guardar aparece el aviso *"Esta
nota de crédito devuelve productos al inventario y usted no tiene bodegas
asignadas"*, y un administrador debe asignarle al menos la bodega a la que regresa la
mercadería. Una empresa que no tiene ninguna bodega (solo servicios) no se ve afectada.

La nota **guarda la bodega** a la que devolvió la mercadería: al abrirla de nuevo, el
combo muestra esa bodega, y al editar un borrador el reingreso vuelve a ella salvo
que se cambie a propósito. Si el usuario ya no tiene acceso a esa bodega, aparece con
la marca *(sin acceso)*; en un borrador hay que elegir otra para poder guardar.

### Cada ítem recuerda su línea de la factura

Al cargar la factura en la nota de crédito, cada ítem queda enlazado —sin que se vea en
pantalla— a la línea de la factura de la que viene, y devuelve **el lote y el NUP de esa
línea**. Por eso, para una devolución parcial basta con dejar las líneas que realmente
regresan y borrar las demás:

| Factura | El cliente devuelve | En la nota de crédito | Vuelve al inventario |
|---|---|---|---|
| Línea 1: lote A x 5 · Línea 2: lote B x 5 | 3 unidades del lote B | Borrar la línea 1 y poner 3 en la línea 2 | 3 al **lote B** |
| Seriales S1, S2 y S3, una línea cada uno | El serial S3 | Dejar solo la línea de S3 | El **serial S3** |

Algunos casos no tienen una línea de factura de la cual tomar el lote, y se reparten
entre los lotes que sacó la factura **en el orden en que salieron**, descontando lo que
otras notas de crédito de la misma factura ya devolvieron:

- ítems agregados con **Agregar línea**;
- ítems a los que se les cambió el producto o se les editó la descripción (eso rompe el
  enlace con la línea);
- líneas cuyo lote eligió el sistema al facturar, porque el establecimiento no exige lote.

Si un ítem devuelve más de lo que salió de su lote, el excedente sigue ese mismo reparto.
Lo que no se pueda atribuir a ningún lote (nota sobre un saldo inicial, factura sin lote,
o unidades de más sobre lo vendido) entra al inventario sin lote.

### Elegir el lote y el NUP que se devuelven

Si el establecimiento de la **serie** de la nota trabaja con lotes y/o NUP (Empresa →
Facturación: **lote obligatorio** / **NUP obligatorio**), el detalle muestra las columnas
**Lote** y **NUP**. En ellas el usuario decide a qué lote o serial regresa la mercadería:

- Cada lista trae **solo los lotes / NUP que salieron con la factura modificada**, con su
  fecha de vencimiento y lo que **aún se puede devolver** de cada uno (*disp.*), ya
  descontado lo que devolvieron otras notas de crédito de la misma factura.
- Al cargar la factura, cada ítem llega con el lote y el NUP de su línea ya elegidos; se
  pueden cambiar.
- Al elegir un NUP se fija también su lote; al cambiar de lote, la lista de NUP muestra
  solo los de ese lote.
- Si la factura sacó lotes de ese producto, elegirlo es **obligatorio**. Si no sacó
  ninguno (factura sin lote, saldo inicial, producto que no estaba en la factura), la
  columna muestra *—* y el ítem sigue el reparto automático de la sección anterior.

Al guardar, el sistema vuelve a comprobar la elección y **no deja guardar** si:

- el lote o NUP no salió con esa factura: *"El lote X de «producto» no salió con la
  factura..."*;
- se devuelve más de lo que queda de ese lote: *"Del lote X de «producto» solo quedan N
  por devolver en la factura..."*. Hay que bajar la cantidad o elegir otro lote.

Las columnas se ocultan si el establecimiento no exige lote ni NUP. Si la nota no lleva
lote elegido, la devolución se reparte sola, como antes.

## Nota de crédito por descuento, sin afectar el inventario

Para rebajar el valor de una factura **sin que regrese mercadería** (descuento por
pronto pago, descuento comercial posterior, rebaja de precio acordada con el cliente,
bonificación), la nota **no debe llevar los productos de la factura**: si los lleva,
el sistema entiende que el cliente los devolvió y los vuelve a sumar al stock.

Cómo hacerla:

1. Cree la nota de crédito y elija la factura a modificar, igual que siempre.
2. Si al cargar la factura aparecen sus líneas, **bórrelas todas**.
3. Pulse **Agregar línea** y llene una sola línea:
   - **Descripción**: el motivo, por ejemplo *"Descuento por pronto pago factura
     001-001-000000123"*. Escríbala sin elegir nada de la lista de productos.
   - **Código**: vacío o uno propio (por ejemplo `DPP`), escrito a mano.
   - **Cantidad**: 1.
   - **Precio**: el valor del descuento **sin IVA**.
   - **IVA**: la misma tarifa con la que se facturó (si la factura tenía varias
     tarifas, una línea por tarifa con su parte del descuento).
4. **Bodega Reintegro** puede quedar vacía: una nota sin productos no la necesita.
5. Guarde y envíe al SRI como cualquier otra nota.

Una línea **sin producto** nunca mueve inventario. Tampoco lo mueve un producto marcado
como **no inventariable** (un servicio): si hace este tipo de notas a menudo, puede crear
un servicio llamado *"Descuento por pronto pago"* en Productos y elegirlo en la línea.

Lo demás funciona igual que en una nota por devolución: se autoriza en el SRI, rebaja el
saldo por cobrar de la factura, genera su asiento contable y entra en la declaración de IVA.

## Anular una nota de crédito (también en el SRI)

Una nota de crédito **autorizada** se anula con el botón **Anular**. Si la empresa
tiene registrada la clave del SRI en **Descargas SRI** y el usuario puede *Anular en el
SRI*, el mismo botón pide primero la anulación en el portal del SRI, en segundo plano.
Ver la guía *Anular en el SRI desde el sistema*.

- En la nota de crédito el SRI **no anula en el acto**: le da al **cliente 5 días
  hábiles** para aceptar la anulación. Mientras tanto la nota queda *Esperando al
  receptor* (pestaña **SRI → Solicitudes de anulación en el SRI**) y **sigue vigente en
  el sistema**. Cuando el SRI la marca ANULADA, el sistema la anula aquí sola (reintegra
  el inventario, anula el asiento y limpia la declaración).
- Si el cliente no acepta a tiempo, la solicitud queda *Sin efecto* y la nota sigue
  autorizada.
- Mientras el SRI la reporte **AUTORIZADA**, no se puede anular solo en el sistema: el
  servidor lo comprueba. Si ya la anuló en el portal del SRI, pulse Anular y se anula aquí.
- Plazo: hasta el **día 7 del mes siguiente** a la emisión.

## Exportar el documento

En la barra de acciones superior del modal, además de **PDF** y **XML**, hay
un botón **Excel** (icono verde) que descarga el detalle y los totales de esa
nota de crédito puntual. Igual que PDF y XML, solo se habilita cuando el
documento ya está guardado.

En el **PDF**, el detalle sigue el diseño del PDF de la factura: la descripción y
el detalle adicional salen completos en varias líneas, y el código y las cifras
toman el ancho que necesitan (si son muy largos, con letra más estrecha, sin
salirse de su celda).

## Buscar y filtrar el listado

Arriba de la tabla hay un solo grupo: el botón del **embudo**, el cuadro de
búsqueda y los botones de columnas, PDF y Excel.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en las columnas de la nota: N° nota,
secuencial, fecha, cliente, identificación, documento modificado, subtotal,
descuento, total, motivo, vendedor y usuario; además, en las observaciones. Puede escribir
varias palabras en cualquier orden y no importan mayúsculas ni tildes. Para
limpiar, borre el texto o pulse Escape en el cuadro. Mientras busca, aparece un
**círculo girando** al final del cuadro y la tabla se ve atenuada.

**Lo que NO entra en la búsqueda libre, y dónde buscarlo.** Para que el cuadro
devuelva solo notas donde se vea por qué coinciden, estos datos se consultan en
la ventana de filtros (botón del embudo):

| Dato | Dónde se busca |
|------|----------------|
| Clave de acceso y N° de autorización | Pestaña *Nota de crédito* |
| Productos o servicios de la nota (código y descripción) | Pestaña *Búsqueda por detalle* |
| Correo y Estado | Pestaña *Nota de crédito* |

En un comprobante electrónico la clave de acceso y el número de autorización son
el mismo número de 49 dígitos, que lleva dentro la fecha, el RUC y el número del
documento. Al escribir un número de documento en el cuadro aparecían notas ajenas
cuya clave contenía por casualidad esa secuencia; ahora ese número solo encuentra
la nota que realmente lo tiene.

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios,
en dos pestañas. Llene los que necesite y pulse **Aplicar**; nada se aplica
hasta ese momento. La ventana solo se cierra con la X, Cancelar, Aplicar o
Limpiar filtros.

**Pestaña Nota de crédito** (datos de la cabecera):

| Bloque | Filtros |
|--------|---------|
| Documento | Fecha de emisión (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), estado (borrador, autorizado, anulado), correo (enviado o pendiente), serie, N° nota, secuencial, con o sin asiento contable, fecha de autorización, usuario que registró |
| Documento modificado | N° de la factura modificada, fecha de esa factura, motivo |
| Valores | Total, subtotal y descuento (cada uno con mínimo y máximo) |
| Cliente | Cliente, RUC / cédula, observaciones, N° autorización, clave de acceso, vendedor |

El selector *Usuario que registró* lista solo a quienes ya registraron notas
de crédito en la empresa, *Vendedor* solo a los vendedores que tienen notas, y
*Serie* solo las series con notas guardadas.

**Pestaña Búsqueda por detalle** (lo que hay dentro de la nota). Es un único cuadro,
**Buscar libremente dentro de las notas de crédito**: escriba un producto, un
código, una cantidad, un valor o un dato de la información adicional (por
ejemplo, un correo), y aparece la lista de **cada línea que coincide** con la
nota a la que pertenece (número, fecha, factura modificada, cliente y estado).
Un clic en la fila deja el listado mostrando solo esa nota; el ícono de la
derecha la abre directamente.

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**. La **×** quita solo ese filtro, y con el cuadro vacío la tecla
**Retroceso** quita el último.

### Abrir el listado desde los avisos de la barra superior

Los avisos de la barra superior llevan directo a los documentos de los que hablan,
con el listado ya filtrado:

- **Documentos con novedad del SRI** (ícono rojo de alerta) → *Notas de crédito*: el listado
  se abre con el filtro **Novedad SRI: Devuelto / no autorizado / con error**, es
  decir, las notas de crédito cuyo último envío al SRI fue devuelto, no autorizado o terminó
  con error. Son las que hay que corregir y volver a enviar.
- **Pendientes de enviar al SRI** (ícono amarillo de notas de crédito en borrador): el listado
  se abre con el filtro **Estado: Borrador**, las notas de crédito guardadas que todavía no se
  han enviado al SRI.

El filtro aparece como una etiqueta dentro del cuadro de búsqueda; quítela con la
**×** para volver a ver todo el listado. El filtro **Novedad SRI** también se puede
elegir a mano en la ventana de filtros (pestaña *Nota de crédito*, bloque *Documento*). Si su
usuario solo ve sus propios registros, el aviso cuenta los de toda la empresa pero el
listado muestra solo los suyos.

## Exportar el listado

Los botones **Excel** y **PDF** de la parte superior del listado exportan las
notas de crédito que coinciden con el buscador y el orden aplicados en ese
momento (no solo la página visible). Ambos incluyen la columna **Vendedor**.

## Si falta un dato al guardar

Cuando al pulsar **Guardar** falta un dato o hay uno incorrecto, el aviso dice
cuál es y, al cerrarlo, **el cursor queda en ese campo**, resaltado en rojo hasta
que lo corrija. Aplica al cliente, la serie, la bodega de reintegro, la factura a
modificar y su fecha, el motivo, y la descripción, cantidad, lote, NUP, precio y
descuento de cada línea. Si falta agregar ítems, el cursor queda en la factura a
modificar. Si estaba en otra pestaña, se vuelve sola a la de la nota.

El texto gris que se ve dentro de un campo vacío (por ejemplo *Motivo de la NC*)
es solo una **guía**, no un dato ya ingresado.

## Errores frecuentes

- **"Solo se pueden generar notas de crédito para facturas en estado
  autorizado"**: la factura aún no fue autorizada por el SRI.
- **"La suma de las notas de crédito excede el total de la factura"**: ya hay
  notas anteriores sobre esa factura; revise cuánto queda por rebajar.
- **La nota de crédito no rebaja el saldo de la factura**: el número del documento
  modificado no coincide con la factura (por ejemplo, otro punto de emisión). Desde la
  versión 1.53 se avisa al guardar; si ya está autorizada, anúlela en el SRI y emita otra.
- **"Solo se pueden editar Notas de Crédito en estado borrador"**: ya fue
  enviada.
- **"Esta nota de crédito devuelve productos al inventario y usted no tiene bodegas
  asignadas"**: el usuario tiene denegadas todas las bodegas y la nota lleva productos.
  Pida al administrador que le asigne al menos una en **Bodegas → Accesos**. Si la nota
  es solo un descuento, quite los productos y use líneas libres.
- **"Seleccione la bodega de reintegro"**: la nota lleva productos inventariables y el
  campo **Bodega Reintegro** está vacío.
- **"invalid input syntax for type integer"** al guardar una nota con líneas sin
  producto: error corregido en la versión 1.20.
- **El descuento sumó stock al inventario**: la nota se hizo con los productos de la
  factura. Para un descuento use líneas sin producto (ver *Nota de crédito por
  descuento, sin afectar el inventario*).
- **La nota se emitió pero la mercadería no aparece en Inventarios**: revise que el
  establecimiento tenga activada *"La facturación afecta al inventario"* y que el
  producto sea inventariable. Las notas guardadas sin bodega antes de la versión 1.19
  no devolvieron stock y deben corregirse con una entrada manual en Inventarios.

## La fecha de emisión y el envío al SRI

Para enviar al SRI, la **fecha de emisión debe ser la de hoy**. Si intenta enviar
la nota de crédito fechada otro día, el envío se detiene antes de salir —sin gastar
un intento contra el SRI— con el aviso *"la fecha de emisión de la nota de crédito
(…) debe ser la fecha actual"*. Ponga la fecha de hoy, guarde y vuelva a enviar.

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

## Corregir el asiento de una nota de crédito migrada

Las notas de crédito que vinieron de la **migración** del sistema anterior conservan su
asiento histórico, enlazado a la nota. Ese asiento se puede corregir desde la pestaña
**Asiento contable** con el botón **Guardar asiento**, igual que el de cualquier otra nota
de crédito, siempre que la fecha del asiento (la actual y la nueva) **no esté en un período
contable cerrado**. Aplican las reglas de siempre: debe cuadrar (Debe = Haber), se avisa si
deja de coincidir con el total de la nota y el cambio queda en la auditoría. Guardar la
nota de crédito **no regenera** ese asiento: queda como lo deja el usuario.

## Personalizar el PDF

Cada empresa puede cambiar el modelo, el color, el logo y las columnas del PDF, y
agregar textos propios, código QR y firmas en
[Plantillas PDF → Personalizar](modulos/plantillas-pdf). El XML del SRI no cambia, y
el comprobante que se modifica y su motivo salen siempre.

## Historial de cambios

- **1.59** — No se guarda la nota de crédito si su número ya lo tiene otra de la misma serie. El mensaje indica el siguiente número libre o qué corregir en Empresa.
- **1.58** (24-12-2026) — Al borrar todos los productos y pulsar **Agregar línea**, el aviso «No hay items.» ya no se queda encima de la línea nueva.
- **1.57** (22-12-2026) — La personalización del PDF suma tipo de hoja, tamaño de letra, ancho de columnas, cambio de lado y orden de los cuadros, y más datos que se pueden quitar.
- **1.56** (22-12-2026) — PDF: el código de barras de la clave de acceso queda centrado dentro de su recuadro; antes se salía por los lados.
- **1.55** (22-12-2026) — El PDF se puede personalizar por empresa en *Plantillas PDF → Personalizar*. Sin personalizar, sale igual que antes.
- **1.54** — **Anular en el SRI** desde el botón Anular: la solicitud va al portal del SRI y la nota se anula aquí cuando el cliente la acepta y el SRI la marca ANULADA. Mientras el SRI la reporte autorizada, el servidor no deja anularla solo en el sistema. Ver *Anular una nota de crédito (también en el SRI)*.
- **1.53** — Al guardar, aviso si la **factura a modificar no existe** en el sistema (ni como saldo inicial), está **anulada** o es de **otro cliente**; se puede revisar el número o guardar de todas formas. Ver *Aviso si la factura no existe en el sistema*, *Por qué el número de factura se puede escribir libremente* y *Si la nota se emitió con un número de factura equivocado*.
- **1.52** — La tabla de productos de la nota tiene el mismo diseño que la de Facturas de Venta: casillas sin borde que se marcan en azul al escribir, el pie dice **Agregar línea** (antes *Agregar línea manual*) y a la derecha muestra **Items:** con el número de líneas.
- **1.51** — El detalle de la nota se ve como en Facturas de Venta: la **Descripción** muestra el texto completo (crece en alto con su contenido) y las columnas Código y Descripción se ensanchan arrastrando el encabezado; el ancho se guarda por usuario. En el **PDF**, una cantidad o un valor grande ensancha su columna en lugar de salirse de la celda. Ver *Ver la descripción completa de cada ítem*.
- **1.50** — El botón del pie dice **Guardar** al abrir o recién guardar una nota de crédito y cambia a **Actualizar** solo cuando modificas algo. Ver *Editar y eliminar*.
- **1.49** — Pestaña **Asiento contable** de una **nota de crédito migrada**: su asiento histórico ya se puede corregir y guardar (antes se veía como vista previa, sin poder editarlo). Período contable cerrado lo sigue bloqueando. Ver *Corregir el asiento de una nota de crédito migrada*.

- **1.48** — Al **enviar al SRI**, si en la misma serie hay números **anteriores sin autorizar** (borradores, devueltos o no autorizados) o números libres por debajo, aparece el aviso *Hay secuenciales anteriores sin autorizar* con la lista (los del mismo mes, resaltados). Solo avisa: se puede continuar o cancelar. Ver el artículo *Comprobantes eliminados y números del SRI*.
- **1.47** — Al guardar con un **dato faltante o incorrecto**, el campo queda además **resaltado en rojo** con el cursor puesto, también cuando el error lo devuelve el servidor (antes solo en las revisiones de pantalla, y el texto de guía del campo hacía creer que ya estaba lleno). Ver *Si falta un dato al guardar*.

- **1.46** — Los buscadores de **cliente** y de **producto** de la nota ya no dependen del permiso de *Facturas de Venta*: basta con poder ver Notas de Crédito (antes un usuario de nivel 1 sin acceso a Facturas no podía buscar clientes ni productos, ni quedaba seleccionado el cliente creado con «nuevo cliente»).
- **1.45** — Al guardar una nota de crédito sobre una factura que ya tenía cobros o retención, si la factura queda cobrada de más aparece el aviso **Saldo a favor del cliente** con el valor. Es informativo: la nota se guarda igual. Ver *Saldo a favor del cliente* en [Facturas de Venta](factura-venta.md).
- **1.44** — En la ventana de la nota, los **importes siempre se ven con 2 decimales**: el subtotal de cada ítem, los subtotales por tarifa, el descuento, el IVA y el total (antes tomaban los decimales de precio de la configuración). La **cantidad** y el **precio unitario** sí se muestran con los decimales de la configuración de facturación del establecimiento de la serie, y se ajustan a ellos al salir del campo; el descuento de la línea, a 2 decimales. Un valor ya guardado con más decimales que la configuración se muestra completo, para no alterar el importe del documento.
- **1.43** — En el listado, la columna que muestra el estado ante el SRI (borrador, autorizado, anulado…) se llama ahora **Estado SRI** (antes solo «Estado»), igual en el selector de columnas, el filtro y las exportaciones a PDF y Excel, para no confundirla con el estado de pago o de correo.
- **1.42** — Nueva pestaña **Información** en la ventana de la nota de crédito (solo niveles 2 y 3, solo lectura): quién la creó y modificó, con fecha y hora, y sus acciones registradas. Ver la guía *Pestaña Información*.
- **1.41** — El **PDF del listado** respeta ahora el ancho de cada columna y ocupa toda la hoja, con el mismo diseño que el PDF del listado de Ingresos. Sale en **hoja vertical** (antes horizontal); los nombres largos de cliente, motivo y vendedor bajan a varias líneas.
- **1.40** — Se quitó el aviso del triángulo amarillo junto al Secuencial (números omitidos): su consulta hacía lento el sistema. Los documentos eliminados se siguen viendo y restaurando desde el listado con `estado:eliminada`.
- **1.39** — **Número saltado**: si el generador salta un número porque el SRI ya tiene recibida o autorizada una nota eliminada con ese número, el secuencial de la nota nueva muestra un aviso con el detalle (y, para el superadministrador, el botón para restaurarla). Nuevo filtro `estado:eliminada` (solo superadministrador) para ver las notas eliminadas y **restaurarlas** como borrador con su mismo número.
- **1.38** — Los **decimales de cantidad y precio** (y el logo, la dirección y las leyendas del PDF) salen de la configuración de facturación del **establecimiento de la serie** de la nota, no del primer establecimiento de la empresa: en la ventana (al elegir la serie), al guardar (XML) y en el PDF, correo y WhatsApp. Antes, en empresas con varios establecimientos con decimales distintos, el XML generado al guardar podía llevar otros decimales que la nota autorizada.
- **1.37** — La devolución es el espejo de la venta: vuelven también los **componentes** de combos y kits, los **servicios** no entran aunque estén marcados como inventariables, y un ítem sin enlace a su línea de factura se convierte con la unidad en que la factura lo vendió (antes vender 1 CAJA x100 sacaba 100 y la nota devolvía 1).
- **1.36** — Si el establecimiento trabaja con lotes y/o NUP, el detalle muestra las columnas **Lote** y **NUP** para elegir a cuál regresa la mercadería, entre los que salieron con la factura y con lo que aún se puede devolver de cada uno. No deja guardar un lote ajeno a la factura ni más de lo que queda de él. Requiere el SQL `database/20261020_nc_detalle_lote_nup.sql` para volver a mostrar la elección al reabrir la nota.
- **1.35** — Al guardar una nota de crédito nueva, el sistema pregunta si se desea **registrar una nueva** o **seguir en esta** (mismo modelo que Ingresos). Además, el botón Guardar queda bloqueado hasta que la nota guardada termina de recargarse, para que un segundo clic no cree otra.
- **1.34** — El botón **Registrar nuevo cliente** no funcionaba (decía «no está disponible»): ahora abre la ficha del cliente y, al guardarlo, queda seleccionado en la nota.
- **1.33** — El PDF ya no manda los **totales y la información adicional** a una segunda hoja cuando
  caben en la primera. Antes saltaba de página siempre que el detalle pasara de cierta
  altura, aunque quedara espacio libre; ahora mide el alto real de ese bloque y solo lo pasa
  a la hoja siguiente si de verdad no cabe.
- **1.32** — Nota de crédito sobre una factura de [suscripción](modulos/suscripciones) con
  ingreso diferido: lo que devuelve de un servicio sale primero de lo **aún no devengado**
  (del último mes hacia atrás) y su asiento debita *Ingresos diferidos* por esa parte; solo
  el excedente reduce la cuenta de ingreso. Al anular o eliminar la NC, el diferido se restaura.

- **1.31** — Al hacer clic en los avisos de la barra superior (*Documentos con novedad
  del SRI* y documentos en borrador pendientes de enviar) el listado se abre ya
  filtrado con esos documentos. Nuevo filtro **Novedad SRI** en la ventana de filtros.
- **1.30** — El IVA se calcula con la configuración de facturación (al
  subtotal o línea por línea) del establecimiento de la **serie elegida**; antes
  se tomaba la del primer establecimiento de la empresa. Al cambiar de serie los
  totales se recalculan. Redondeo corregido (98,10 × 15% = 14,72). Ver [Cómo se
  calcula el IVA](conceptos/calculo-iva).
- **1.29** — Corregido: al abrir una nota de crédito después de haber visto otra,
  la ventana podía quedar en la pestaña de la anterior (Asiento contable, SRI) con
  sus datos; ahora siempre abre en la pestaña **Nota de crédito** con la
  información de la nota elegida.
- **1.28** — En la ventana de filtros, la pestaña *Detalles* se llama ahora
  **Búsqueda por detalle**, y la ventana ya no tiene barra de desplazamiento
  vertical propia: se muestra completa.
- **1.27** — Corregido: el **subtotal de una línea** podía quedar en negativo al llenarla
  (se aceptaba el signo menos en cantidad, precio o descuento, y un descuento mayor que
  el valor de la línea). Ahora no se puede escribir el signo menos, la línea se marca en
  rojo si el descuento la supera y no deja guardar.
- **1.26** — La factura a modificar se puede buscar escribiendo solo su
  **secuencial**. Antes el campo le ponía guiones mientras se escribía (`1311`
  quedaba como `131-1`) y la búsqueda no encontraba la factura.
- **1.25** — La nota de crédito respeta ahora el cálculo del IVA configurado en la
  empresa (**línea por línea** o **al subtotal**), igual que la factura.
  Antes siempre calculaba línea por línea: al devolver completa una
  factura grande hecha al subtotal, la NC podía salir unos centavos por
  encima de la factura y el sistema la rechazaba por exceder su total. Además, los documentos con muchas líneas abren mucho más rápido.
- **1.24** — El botón **PDF** del documento pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **1.23** — El **Vendedor** de la nota se toma de la **factura que modifica**, no del
  vendedor actual del cliente. Antes, al crear la nota desde este módulo, quedaba el
  vendedor de la ficha del cliente, y si se lo habían cambiado después de la venta, la
  nota se le descontaba a otro asesor en los reportes. Saldos iniciales y facturas sin
  vendedor siguen usando el del cliente.

- **1.22** — En una nota ya **autorizada o anulada** se puede cambiar el **Vendedor** y
  guardar (antes el campo quedaba bloqueado). Solo se actualiza el vendedor; el resto del
  documento sigue sin poder editarse. Mismo comportamiento que Factura de Venta. El
  listado suma la columna **Vendedor** (ordenable, en PDF y Excel), el filtro **Vendedor**
  en la ventana de filtros y el vendedor entra en la búsqueda libre.

- **1.21** — Nuevo campo **Vendedor** en la nota, junto a *Bodega Reintegro*: se propone
  el vendedor del cliente (o el de la factura/recibo cuando la nota se genera desde ahí) y
  se puede cambiar. El Reporte de Ventas y el Reporte de Ventas por Asesor usan ahora este
  vendedor. El **Motivo SRI** pasa a la fila del documento modificado, a la derecha de la
  *Fecha del documento*; el cursor arranca en *Cliente* y con Enter recorre factura →
  fecha → motivo → detalle. Requiere el script `database/20260924_nc_cabecera_id_vendedor.sql`,
  que completa el vendedor de las notas ya emitidas (el de su factura o, si no tiene, el
  del cliente).

- **1.20** — **Notas de crédito por descuento** (pronto pago, rebajas posteriores) sin
  afectar el inventario: una nota cuyas líneas son todas libres o de servicios ya no exige
  **Bodega Reintegro**, y un usuario sin bodegas asignadas puede emitirla (antes el botón
  **Nueva Nota de Crédito** lo bloqueaba). La bodega sigue siendo obligatoria cuando la nota
  lleva algún producto inventariable. Se corrige además el error *"invalid input syntax for
  type integer"* al guardar una nota con líneas sin producto.

- **1.19** — La **bodega de reintegro** pasa a ser obligatoria. Antes, un usuario con todas
  las bodegas denegadas veía el combo vacío y la nota se guardaba y autorizaba sin devolver
  la mercadería al inventario, sin ningún aviso. Ahora el botón **Nueva Nota de Crédito**
  avisa *"Sin bodegas asignadas"* y el guardado se rechaza si no hay bodega o si el usuario
  no tiene acceso a la elegida. Además la nota **guarda la bodega de reintegro** y la
  muestra al reabrirla (antes no se guardaba: al editar un borrador el reingreso iba a la
  bodega que tuviera el combo en ese momento). Requiere el script
  `database/20260924_nc_cabecera_id_bodega.sql`, que completa la bodega de las notas ya
  emitidas a partir del kardex.

- **1.18** — Al cargar la factura de origen, el IVA de cada línea se reconoce por el
  código del SRI de esa línea: las líneas en **0%**, **Exento** o **No objeto** ya no
  se confunden entre sí (antes podían salir todas como *No objeto*). Las facturas con
  IVA de años anteriores (12%) mantienen su tarifa.

- **1.17** — El buscador **Factura / Documento a modificar** muestra solo documentos con
  saldo pendiente mayor a cero, e indica el saldo de cada uno.

- **1.16** — El **PDF (RIDE)** de la nota usa el mismo formato de ítems que la factura de
  venta: filas compactas (antes salían demasiado altas), columna *Detalle Adicional* solo
  si algún ítem la trae y ancho del código según su contenido.

- **1.15** — El detalle muestra la columna **Código** (antes no se veía), editable y con
  búsqueda de productos, igual que en la factura de venta.

- **1.14** — Las filas de **Info. Adicional** tienen tope en pantalla (concepto
  300 caracteres, detalle 500), el largo que admite cada línea del comprobante.
  Un texto más largo que llegue por otra vía se recorta en lugar de hacer fallar
  el guardado completo de la nota sin explicación.

- **1.13** — Cada ítem cargado desde la factura queda enlazado a su **línea de factura** y
  devuelve el **lote y el NUP de esa línea**. Antes, en una devolución parcial de una factura
  con varios lotes o seriales del mismo producto, la nota repartía por orden de salida y
  podía devolver al lote o al serial equivocado. Además, al generar la nota desde la
  **Factura de Venta**, el número del documento modificado ya viene lleno (antes quedaba vacío).
  Requiere el script `database/20260919_nc_detalle_linea_factura.sql`.
- **1.12** — La devolución de stock de la nota de crédito ahora regresa el producto con
  el **lote, NUP y fecha de caducidad** de la factura original (antes entraba sin ellos).
  Las notas ya emitidas se corrigen con el script `database/nc_reparar_lote_nup_caducidad.sql`.
- **1.11** — Corregido: al buscar un **número de documento** en el cuadro aparecían
  también notas que no lo tenían. La búsqueda libre miraba dentro de la **clave de
  acceso** y del **número de autorización** —el mismo número de 49 dígitos, que lleva
  la fecha, el RUC y el número del documento— y cualquier número corto caía ahí por
  casualidad. Ahora esos dos datos se consultan en la ventana de filtros, y los
  **productos o servicios** de la nota pasan a la pestaña *Detalles*, que sí muestra qué
  línea coincidió.

- **1.10** — La nota de crédito devuelve stock solo si **"La facturación afecta al
  inventario"** está activada en el establecimiento, igual que la factura lo descuenta
  solo en ese caso.
- **1.9** — **Búsqueda del listado más rápida**: el conteo y la página salen
  de una sola consulta y la condición de búsqueda se evalúa una sola vez (antes, dos: una para contar y otra para la página). Las fechas y los montos solo se comparan
  cuando lo escrito tiene números, así que buscar un nombre o un producto responde
  antes. Si se sigue escribiendo, la búsqueda anterior se cancela. Los resultados
  son los mismos que antes.
- **1.8** — Nuevo buscador del listado: el cuadro ya no despliega sugerencias;
  lo que se escribe se busca en las columnas de la nota (y en autorización,
  clave de acceso, observaciones y productos), salvo Correo y Estado. Los
  filtros pasan a una **ventana propia** (botón del embudo, se aplican con
  *Aplicar*) con dos pestañas: **Nota de crédito** (filtros por campo, con
  criterios nuevos: correo, con/sin asiento, fecha de autorización, usuario
  como lista, fecha del documento modificado, descuento, observaciones,
  autorización y clave de acceso) y **Detalles** (búsqueda dentro de los
  productos e información adicional). Los filtros activos se ven como
  etiquetas dentro del cuadro y la tabla se atenúa mientras carga.
- **1.7** — El envío al SRI comprueba ahora que la **fecha de emisión sea la de
  hoy**, como ya hacían factura de venta y liquidación de compra. Antes el documento
  salía con cualquier fecha y era el propio SRI quien lo rechazaba.
- **1.6** — El módulo respeta ahora el **cierre contable**: no se puede emitir,
  modificar, anular ni eliminar una nota de crédito cuyo período esté cerrado. Antes no se
  comprobaba en ninguna de las cuatro operaciones.
- **1.5** — Corregido el botón **Nueva Nota de Crédito**: después de enviar una
  nota al SRI, al crear la siguiente el modal conservaba datos de la anterior
  (estado *Autorizado*, botón **Guardar** deshabilitado, botones de Anular y
  del SRI activos, historial y asiento contable de la nota previa, y la
  pestaña **SRI** abierta si el envío había sido rechazado). Ya no hace falta
  recargar la pantalla: el modal arranca limpio y en borrador.
- **1.4** — Corregida la recuperación del borrador local: al elegir "Cargar
  borrador" el modal se abría vacío (el aviso además mostraba el cliente como
  "desconocido"). Ahora repone todos los campos y las líneas del detalle.
- **1.3** — Corregida la columna **Subtotal** del detalle en el modal: mostraba
  el valor con el IVA incluido, por lo que no cuadraba con el Subtotal del pie
  ni con el documento emitido. Ahora muestra el neto sin impuestos. Los
  subtotales por tarifa del pie pasan a calcularse sobre la base con descuento
  aplicado, y todos los importes se redondean a 2 decimales línea por línea.
- **1.2** — Botón **Excel** en la barra de acciones del modal, para exportar
  el detalle y totales de una nota de crédito puntual (antes solo existía
  para el listado completo).
- **1.1** — Agregada la exportación a Excel y PDF del listado (no existía).
- **1.0** — Versión inicial.
