---
titulo: Liquidaciones de compra
resumen: Comprobante que emite la empresa cuando el proveedor no puede emitir factura.
categoria: Compras
ruta_modulo: modulos/liquidacion-compra
tipo: modulo
visibilidad: todos
etiquetas: personalizar liquidacion, color de la liquidacion, diseño del pdf, liquidacion de compra, anular liquidacion, anular en el sri, sigue autorizada en el sri, no deja anular la liquidacion, anular sin entrar al portal, plazo para anular, dia 7, liquidacion, proveedor sin factura, comprobante 03, sri, sustento, eliminar, borrar, borrador, anular, buscar liquidacion, buscador, filtros, filtrar liquidaciones, buscar por producto, saldo pendiente, estado de pago, chips, aparecen documentos que no busque, resultados que no corresponden, la busqueda trae otros documentos, totales, subtotal, descuento, iva, redondeo, centavos, decimales, decimales de precio, calculo del iva, al subtotal, linea por linea, no cuadra, diferencia de un centavo, error en diferencias, exento, no objeto de iva, codigo del item, item sin codigo, item sin descripcion, falta el codigo, error en estructura de comprobante, rechazado por estructura, no autorizado, informacion adicional, ruc proveedor, campo que no se puede borrar, no me deja eliminar la fila, concepto muy largo, limite de caracteres, maximo 100 caracteres, value too long, no se pudo guardar la liquidacion, registrar pago, pagar liquidacion, egreso de liquidacion, pestaña pagos, no deja pagar, error al registrar pago, secuencial de egreso, imprimir, impresora, retencion, emitir retencion, retener liquidacion, pestaña retenciones, comprobante de retencion, columna saldo, cuanto se debe, saldo por pagar, datos de otra liquidacion, modal no se actualiza, pestaña liquidacion, pagada en el sistema anterior, liquidaciones migradas pendientes, liquidaciones 2020, liquidaciones antiguas sin pago, sistema anterior no registraba pagos, aviso, avisos, novedad sri, documentos con novedad, devuelto, no autorizado, pendientes de enviar, borrador, borradores, proveedor del exterior, proveedor extranjero, no residente, identificacion del exterior, pasaporte, importacion de servicios, servicios del exterior, pago al exterior, pais de pago, convenio de doble tributacion, ats pago exterior, no aparece el proveedor, numero saltado, secuencial saltado, falta un numero, error 45, secuencial registrado, restaurar liquidacion, recuperar liquidacion eliminada, liquidaciones eliminadas, estado:eliminada, liquidacion migrada, asiento migrado, corregir asiento migrado, no deja modificar el asiento, descripcion cortada, no se ve toda la descripcion, texto completo del item, ancho de columna, ensanchar columna, pdf descripcion cortada, codigo partido en el pdf, espacios en blanco en el pdf
version: 1.42
orden: 40
estado: activo
---

La **liquidación de compra** es el comprobante que emite la propia empresa cuando
compra a alguien que no puede darle factura. En lugar de recibir el documento, la
empresa lo emite y lo envía al SRI.

## Cuándo se usa

En los casos que la normativa permite: proveedores sin RUC, personas naturales no
obligadas a facturar en ciertos supuestos, servicios ocasionales.

No es un sustituto de la factura: si el proveedor puede emitirla, corresponde
registrar una compra normal.

El proveedor debe estar registrado con **cédula**, **pasaporte** o
**identificación del exterior**. Con RUC no se puede emitir: ese proveedor
factura. En el buscador del formulario solo aparecen los proveedores con esos
tres tipos de identificación.

## Proveedores del exterior (servicios de no residentes)

La liquidación también se emite al pagar **servicios** a una persona o empresa
**no residente** en Ecuador que no tiene establecimiento en el país (por ejemplo,
una asesoría, una licencia o un servicio técnico contratado afuera). Es lo que
se conoce como *importación de servicios*.

1. Registre al proveedor en **Proveedores** con el tipo **Identificación del
   exterior**.
2. Elíjalo en la liquidación. El sistema marca solo el **Pago al exterior**.
3. En la subpestaña **Pago al exterior** (junto a *Sustento Tributario*)
   complete:

| Campo | Qué indicar |
|---|---|
| Tipo de pago | *02 - Pago al exterior* (o *01 - Pago local* si se pagó en Ecuador) |
| País donde se efectuó el pago | País de la tabla del SRI |
| Aplica convenio de doble tributación | SI / NO |
| Sujeto a retención según norma legal | SI / NO (solo sin convenio; con convenio SI se deshabilita y va como *NA*) |
| Concepto de Renta si no hay retención | Opcional: concepto 500 a 525 cuando la liquidación no lleva retención de Renta |

Con pago al exterior el país y el convenio son obligatorios, y también *sujeto a
retención* cuando el convenio es NO: sin ellos no se guarda y la subpestaña
muestra un **!**. Si la liquidación no lleva retención de Renta, el anexo
necesita el **concepto de Renta** (el 332 no vale para no residentes): lo
reporta con la base de la liquidación al 0 %, sin crear ninguna retención. El **ATS** los reporta en el bloque *pago al
exterior* de la liquidación; con pago local van como *NA*.

> La compra de **bienes** al exterior no se respalda con liquidación: es una
> importación y se sustenta con la declaración aduanera. Las retenciones de IVA y
> de renta del pago al exterior se emiten desde la pestaña **Retenciones**, con
> los porcentajes que indique su contador.

## Cómo se emite

1. Pulse **Nuevo**.
2. Elija el **proveedor**.
3. Indique la **fecha de emisión**.
4. Elija la **serie de emisión** y revise el **secuencial**.
5. Elija el **código de sustento tributario**.
6. Añada al menos un **ítem**.
7. Guarde y envíe al SRI.

## Datos obligatorios

| Campo | Regla |
|-------|-------|
| Proveedor | Obligatorio |
| Fecha de emisión | Obligatoria |
| Serie de emisión | Obligatoria |
| Código de sustento tributario | Obligatorio |
| Secuencial | Obligatorio |
| Ítems | Al menos uno |
| Código de cada ítem | Obligatorio: el SRI lo exige en cada línea |
| Descripción de cada ítem | Obligatoria: el SRI la exige en cada línea |
| Cantidad de cada ítem | Mayor a cero |

### Ítems incompletos

**Cada ítem necesita código y descripción.** Son dos campos que el SRI exige en
todas las líneas del comprobante: si falta alguno, devuelve la liquidación con
*ERROR EN ESTRUCTURA DE COMPROBANTE* y no dice cuál es la línea que falla.

Para que eso no ocurra, el sistema avisa antes: al **guardar** y al **enviar al
SRI** revisa las líneas y, si encuentra alguna incompleta, muestra el número de
ítem y deja el cursor en el primer campo que falta. La misma comprobación se hace
en el servidor, así que una liquidación guardada hace tiempo con ítems sin código
también se detiene antes de firmarse y enviarse.

### Ver la descripción completa de cada ítem

El detalle de ítems se ve igual que en **Facturas de Venta**: la **Descripción**
y el **Adicional** muestran todo su texto y la fila crece en alto según lo que se
escriba (pasadas unas diez líneas, el campo muestra su propia barra).

Las columnas **Código**, **Descripción** y **Adicional** se ensanchan arrastrando
el borde derecho de su encabezado; con **doble clic** en ese borde se ajustan al
texto más largo. El ancho elegido queda guardado para su usuario.

En el **PDF** de la liquidación el detalle sigue el mismo diseño que el PDF de la
factura: la descripción y el detalle adicional salen completos en varias líneas,
el código sale en una sola línea (si es muy largo, con letra más estrecha, sin
partirse) y la descripción se queda con todo el ancho que no usan el código y las
cifras. Cada fila mide lo que ocupa su texto, sin espacios en blanco de sobra.
Si la empresa usa una plantilla de PDF personalizada, rige el diseño de esa
plantilla.

## Cómo se calculan los totales

Los totales salen de la **configuración de facturación de la empresa** (*Empresa →
Configuración*), la misma que usan las facturas de venta:

| Configuración | Qué controla en la liquidación |
|---------------|-------------------------------|
| Decimales de precio | Con cuántos decimales se muestra y se guarda el precio unitario |
| Decimales de cantidad | Con cuántos decimales se muestra la cantidad |
| Cálculo del IVA | **Línea por línea** (se redondea el IVA de cada ítem y se suman) o **Al subtotal** (se suma la base de cada tarifa y se calcula el IVA una sola vez sobre ese subtotal) |

Las dos formas de calcular el IVA pueden diferir en **un centavo**: es normal y
depende de lo que la empresa haya configurado. El mismo criterio se aplica en la
pantalla, en el PDF y en el XML que se envía al SRI, así que los tres muestran
siempre el mismo valor.

El **Subtotal** del pie del formulario es el subtotal **neto**: ya tiene restado el
descuento de cada línea. Es el número que viaja al SRI como *Subtotal sin
impuestos*, y el TOTAL es ese subtotal más el IVA.

Los subtotales por tarifa se muestran **por concepto**, no por porcentaje: *0%*,
*Exento de IVA* y *No objeto de impuesto* aparecen en líneas separadas aunque los
tres tengan tarifa cero, igual que en el PDF y en el XML.

Si al abrir una liquidación ya autorizada los totales no coinciden al centavo con
lo que usted recuerda, es porque la configuración del cálculo del IVA cambió
después de emitirla: el documento conserva los valores con los que se emitió y no
se recalcula.

## Información adicional

En la pestaña **Info. Adicional** se añaden los datos extra que acompañan al
comprobante (referencias, observaciones, datos de contacto). Son hasta 15 campos,
el tope que admite el SRI. El **concepto** admite hasta **100 caracteres** y el
**detalle** hasta **300**: el campo no deja escribir más, y si un texto más largo
llegara por otra vía se recorta al tope en vez de rechazar la liquidación.

Dos filas las controla el sistema y se reconocen por el icono de la derecha:

| Fila | Icono | Qué se puede hacer |
|------|-------|--------------------|
| **Correo del proveedor** | Candado | El concepto es fijo; el detalle se puede corregir a mano. La repone el sistema al elegir el proveedor |
| **RUC Proveedor** | Escudo | Ni se edita ni se elimina |

**RUC Proveedor** es un campo obligatorio para el SRI (Resolución
NAC-DGERCGC26-00000027): identifica al proveedor del sistema de facturación
electrónica, no al proveedor de la compra. Lo toma de la configuración general
(*Configuración → RUC Proveedor (SRI)*, solo superadministrador) y lo vuelve a
poner en cada guardado, así que la fila no tiene botón para borrarla y su valor no
se puede escribir: cualquier cambio quedaría sin efecto en el comprobante.

La fila aparece mientras la liquidación se pueda editar. En una **autorizada o
anulada** solo se ve si el campo estaba guardado: los documentos emitidos antes de
esa resolución no lo llevan, y la pantalla muestra lo que realmente viajó al SRI.

## Buscar y filtrar el listado

Arriba de la tabla hay un solo grupo: el botón del **embudo**, el cuadro de
búsqueda y los botones de columnas, PDF y Excel.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en las columnas de la liquidación: N°
liquidación, secuencial, fecha, proveedor, identificación, subtotal, descuento,
total y usuario; además, en las observaciones. Puede escribir varias palabras en
cualquier orden y no importan mayúsculas ni tildes. Para limpiar, borre el texto
o pulse Escape en el cuadro. Mientras busca, aparece un **círculo girando** al
final del cuadro y la tabla se ve atenuada.

**Lo que NO entra en la búsqueda libre, y dónde buscarlo.** Para que el cuadro
devuelva solo liquidaciones donde se vea por qué coinciden, estos datos se
consultan en la ventana de filtros (botón del embudo):

| Dato | Dónde se busca |
|------|----------------|
| Clave de acceso y N° de autorización | Pestaña *Liquidación* → **N° autorización** |
| Productos o servicios de la liquidación (código y descripción) | Pestaña *Búsqueda por detalle* |
| Correo y Estado | Pestaña *Liquidación* |

En un comprobante electrónico la clave de acceso y el número de autorización son
el mismo número de 49 dígitos, que lleva dentro la fecha, el RUC y el número del
documento (el filtro *N° autorización* busca en los dos). Al escribir un número de
documento en el cuadro aparecían liquidaciones ajenas cuya clave contenía por
casualidad esa secuencia; ahora ese número solo encuentra la liquidación que
realmente lo tiene.

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios,
en dos pestañas. Llene los que necesite y pulse **Aplicar**; nada se aplica
hasta ese momento. La ventana solo se cierra con la X, Cancelar, Aplicar o
Limpiar filtros.

**Pestaña Liquidación** (datos de la cabecera):

| Bloque | Filtros |
|--------|---------|
| Documento | Fecha de emisión (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), serie, secuencial, estado (borrador, autorizado, anulado), estado de pago (pendiente / abonada / pagada), estado de correo (pendiente / enviado), N° liquidación, N° autorización o clave de acceso, sustento tributario, con o sin asiento contable, con o sin retención |
| Valores | Total, subtotal, descuento, saldo pendiente y valor retenido (cada uno con mínimo y máximo) |
| Proveedor | Proveedor, identificación, usuario, observaciones |

Los selectores *Serie*, *Sustento tributario* y *Usuario* listan solo lo que la
empresa ya usó. El *estado de pago* y el *saldo pendiente* se calculan con los
pagos registrados en Egresos y las retenciones no anuladas de la liquidación.

**Pestaña Búsqueda por detalle** (lo que hay dentro de la liquidación). Es un único cuadro,
**Buscar libremente dentro de las liquidaciones**: escriba un producto o
servicio, un código, una forma de pago SRI, un plazo o un dato de la
información adicional, y aparece la lista de **cada línea que coincide** con la
liquidación a la que pertenece (número, fecha, proveedor y estado). Un clic en
la fila deja el listado mostrando solo esa liquidación; el ícono de la derecha
la abre directamente.

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**. La **×** quita solo ese filtro, y con el cuadro vacío la tecla
**Retroceso** quita el último.

### Abrir el listado desde los avisos de la barra superior

Los avisos de la barra superior llevan directo a los documentos de los que hablan,
con el listado ya filtrado:

- **Documentos con novedad del SRI** (ícono rojo de alerta) → *Liquidaciones de compra*: el listado
  se abre con el filtro **Novedad SRI: Devuelto / no autorizado / con error**, es
  decir, las liquidaciones cuyo último envío al SRI fue devuelto, no autorizado o terminó
  con error. Son las que hay que corregir y volver a enviar.
- **Pendientes de enviar al SRI** (ícono amarillo de liquidaciones en borrador): el listado
  se abre con el filtro **Estado: Borrador**, las liquidaciones guardadas que todavía no se
  han enviado al SRI.

El filtro aparece como una etiqueta dentro del cuadro de búsqueda; quítela con la
**×** para volver a ver todo el listado. El filtro **Novedad SRI** también se puede
elegir a mano en la ventana de filtros (pestaña *Liquidación*, bloque *Documento*). Si su
usuario solo ve sus propios registros, el aviso cuenta los de toda la empresa pero el
listado muestra solo los suyos.

## Columna Saldo del listado

La columna **Saldo** muestra lo que falta pagar de cada liquidación: el total
menos los pagos registrados en Egresos (no anulados) y las retenciones emitidas
(no anuladas). Es el mismo valor que usa el filtro *Saldo pendiente*.

- En **rojo**, si todavía hay saldo por pagar.
- En **verde** ($0.00), si ya está pagada por completo.
- Con un guion (—), si la liquidación está **anulada**.

Se puede ordenar el listado por esta columna, ocultarla con el botón de columnas,
y sale también en el PDF y el Excel del listado.

## Liquidaciones pagadas en el sistema anterior

El sistema anterior no registraba los pagos de las liquidaciones hasta 2020. Por
eso, las liquidaciones **migradas con fecha hasta el 31-12-2020** que llegaban sin
pagos quedan marcadas como **pagadas en el sistema anterior**:

- Su saldo es **$0.00** en este listado, en **Cuentas por pagar**, en la ficha y
  el estado de cuenta del **proveedor** y en el **Reporte de cartera** (ahí
  aparece un abono *Pagada en el sistema anterior* por lo que les faltaba).
- No aparecen entre las liquidaciones **pendientes de pago** de **Egresos** ni
  admiten un pago nuevo; la pestaña **Pagos** lo explica.
- **No se creó ningún egreso**: no mueven caja ni bancos, y sus asientos,
  declaraciones y ATS no cambian.

Solo aplica a liquidaciones que vinieron del sistema anterior; las registradas en
este sistema nunca se marcan.

## Al abrir una liquidación

La ventana de la liquidación se abre **siempre en la pestaña «Liquidación»**, aunque
la última vez se haya cerrado en Pagos, Retenciones, Asiento contable o SRI. Así
se ven de inmediato los datos de la liquidación que se acaba de abrir; las demás
pestañas cargan su información al entrar en ellas.

## Documentos del módulo

Desde la liquidación guardada están disponibles el **PDF** del documento, su
**Excel**, su **XML** y el envío por **correo** o **WhatsApp**, en la barra de
acciones al inicio del formulario.

## Registrar un pago desde la liquidación

En la pestaña **Pagos** de una liquidación **autorizada** se registra su pago sin
salir del módulo; el sistema genera el **Egreso** correspondiente.

1. Elija la **serie** (punto de emisión) del egreso, el **concepto**, la **forma
   de pago** y, si es banco, el tipo de operación y su número.
2. El monto propuesto es el **saldo pendiente**: total menos retenciones y pagos
   anteriores. Puede pagar menos (abono parcial), nunca más. Después de cada pago
   el **Monto queda vacío**: el siguiente abono hay que escribirlo, para que un
   clic o Enter de más no pague el resto con la misma forma de pago.
3. Pulse **Registrar Pago y Generar Egreso** y **confirme el monto y la forma de
   pago** en el aviso. El número del egreso lo asigna el sistema al guardar, así que
   dos personas pagando a la vez no reciben el mismo número.

Las **observaciones** del egreso se arman solas con el mismo texto que el módulo
Egresos, por ejemplo *Pago liquidación de compra 45; Pagado con CAJA $100.00*, y
se actualizan al cambiar el monto, la forma de pago o la referencia. Si escribe
su propio texto, se respeta.

El saldo se vuelve a calcular en el momento de guardar: si alguien registró otro
pago mientras tenía la pestaña abierta, el sistema lo tiene en cuenta. El egreso
genera su asiento contable como cualquier egreso.

## Emitir la retención de la liquidación

En la pestaña **Retenciones** de una liquidación guardada se ven las retenciones
emitidas sobre ella y se crea una nueva con **Emitir Retención**.

**La retención solo se emite sobre una liquidación ya autorizada por el SRI.**
Mientras la liquidación esté en borrador, enviada sin respuesta o devuelta, el
botón **Emitir Retención** queda inhabilitado y la pestaña indica el motivo:
*La retención se emite cuando la liquidación esté autorizada por el SRI*. Primero
envíe la liquidación desde la pestaña **SRI** y, cuando quede autorizada, el botón
se habilita (si la pestaña Retenciones ya estaba abierta, se refresca sola). La
razón: una liquidación sin autorizar todavía puede ser devuelta o corregida, y la
retención debe sustentarse en el comprobante definitivo. La misma regla la aplica
el servidor y el módulo de Retenciones (ver más abajo), así que no hay forma de
saltársela.

1. Pulse **Emitir Retención**: se abre el comprobante de retención con el
   proveedor, el número y la fecha de la liquidación, el tipo de documento
   **03 - Liquidación de compra**, el sustento tributario y los totales (subtotal
   e IVA) ya cargados.
2. Elija los códigos de retención y revise bases y porcentajes.
3. Guarde y envíe al SRI. Al cerrar la retención, la pestaña se actualiza.

La retención es la misma del módulo **Retenciones en compras** y sigue sus
permisos: sin permiso de crear allí no aparece el botón, y sin acceso a ese
módulo la pestaña lo indica. Los datos se toman de la liquidación **guardada**;
si cambió algo, guárdela antes de emitir la retención. También se puede retener
una liquidación desde el propio módulo de Retenciones eligiéndola en **Nº Doc.
Retenido**.

Una liquidación que ya tiene retención **no se puede eliminar**: primero hay que
eliminar la retención.

## Anular una liquidación

Una liquidación **autorizada** no se elimina: se **anula**. El SRI permite anularla
**directamente**, sin que el proveedor tenga que aceptar, hasta el **día 7 del mes
siguiente** a la emisión (o el siguiente día hábil si ese día cae en fin de semana).
Fuera de ese plazo el botón **Anular** avisa *Fuera de plazo* y no deja seguir.

Mientras el SRI siga mostrando la liquidación como **autorizada**, no se anula en el
sistema: el servidor lo consulta al SRI y responde *La liquidación sigue AUTORIZADA en
el SRI* (y, si ya pasó el día 7, que el plazo para anularla allá venció). Esto se revisa
aunque la pantalla no lo detecte y aplica a todos los usuarios. Si la anulación en el SRI
la pidió el propio sistema y el SRI la aceptó, se anula aquí aunque el SRI tarde en
reflejarla.

Al anular, el sistema marca la liquidación como **ANULADA**, anula su **asiento
contable** y limpia sus casilleros de la declaración de IVA. Los **pagos (egresos)** y
la **retención** que tenga no se tocan: anúlelos desde sus módulos si corresponde.

### Anular en el SRI con el mismo botón

Si la empresa tiene registrada la clave del SRI (Descargas SRI), el botón **Anular**
de una liquidación autorizada en producción la anula **primero en el SRI y luego en el
sistema**, sin entrar al portal. La confirmación muestra los datos que se enviarán:
tipo *Liquidación de compra*, fecha de autorización, clave de acceso, identificación y
correo del **proveedor** (el receptor de la liquidación). Si el proveedor tiene varios
correos, al SRI va solo el primero.

La pestaña **SRI** avisa cuándo se puede anular así (recuadro verde que parpadea al
abrirla) y muestra las *Solicitudes de anulación en el SRI*. Un usuario de nivel 1
necesita además la casilla **Anular en el SRI — Liquidación de compra** en Permisos de
módulos. Detalle completo en la guía *Anular en el SRI desde el sistema*
(`guias/anulacion-en-el-sri`).

Sin la clave del SRI, en ambiente de pruebas o si ya la anuló en el portal, el botón
Anular la anula solo en el sistema, como antes.

## Eliminar una liquidación

Solo se pueden eliminar las liquidaciones en estado **borrador** —incluidas las
que llegaron así desde una migración—. Una vez emitida al SRI (autorizada) el
comprobante ya no se borra: se **anula**.

El botón **Eliminar** aparece abajo a la izquierda del formulario, y solo si su
usuario tiene el permiso de eliminar en el módulo. Al confirmar:

- La liquidación deja de aparecer en el listado (eliminación lógica: el registro
  se conserva en la base y queda anotado en la auditoría).
- Se **anula el asiento contable** de la liquidación, si tenía uno.
- Se **anulan los pagos (egresos) vinculados** que no estuvieran ya anulados.
- Se limpian los casilleros de la declaración de IVA correspondientes.

Si la liquidación tiene una **retención asociada**, el sistema no la deja
eliminar: primero elimine la retención desde el módulo *Retenciones de compra* y
vuelva a intentarlo.

## Número saltado: liquidación eliminada que ya pasó por el SRI

La regla es la misma para todos los comprobantes electrónicos: ver
[Comprobantes eliminados y números del SRI](../conceptos/comprobantes-eliminados-y-secuenciales.md).

El número de una liquidación nueva no siempre es "la última + 1". Qué pasa con el
número de una liquidación eliminada depende de lo **último** que respondió el SRI:

| Último resultado del SRI | ¿Se vuelve a usar el número? |
|---|---|
| Nunca se envió, o **DEVUELTA** | Sí: la siguiente liquidación nueva lo toma. |
| **NO AUTORIZADA** | Sí: la siguiente liquidación nueva lo toma (el SRI lo acepta con otra clave de acceso). |
| **RECIBIDA** o **EN PROCESAMIENTO** (sin resolver) | No: el SRI todavía puede autorizarla. Se salta. |
| **AUTORIZADA** | No: el número ya es de ese comprobante. Se salta. |

Cuando se salta un número, una liquidación nueva con ese número sería rechazada
con *«ERROR 45 SECUENCIAL REGISTRADO»*, por eso se propone el siguiente libre.
Para revisar qué liquidación se eliminó con un número que falta, o para
recuperarla, el superadministrador usa el listado con `estado:eliminada` (ver la
sección siguiente); los demás usuarios deben pedírselo.

## Ver y restaurar liquidaciones eliminadas desde el listado

El superadministrador puede ver las liquidaciones eliminadas escribiendo en el
buscador del listado:

```
estado:eliminada
```

Aparecen las liquidaciones eliminadas del ambiente actual, atenuadas, con el
número tachado y dos etiquetas: **Eliminada** (con la fecha) y lo último que
respondió el SRI (**No enviada al SRI**, **SRI: NO AUTORIZADA**, **SRI:
RECIBIDA**, etc.). El filtro se combina con los demás, por ejemplo
`estado:eliminada proveedor:perez`. Para los demás usuarios no muestra nada.

Al hacer clic en una fila se pide confirmación y la liquidación se **restaura como
borrador** con su mismo número, para corregirla y reenviarla al SRI.

Qué tener en cuenta:

- Solo se restauran liquidaciones que se eliminaron en **borrador**.
- Los **pagos (egresos)** que se anularon al eliminarla **no se recuperan**: la
  liquidación vuelve con su saldo completo y, si hace falta, se paga de nuevo.
- No se restaura si su **período contable está cerrado**, si otra liquidación
  vigente ya usa ese número o si alguna retención vigente apunta a ella.
- Se vuelven a generar sus casilleros de la declaración de IVA.
- La restauración queda registrada en el historial del sistema (acción *RESTAURAR*).

## Personalizar el PDF

Cada empresa puede cambiar el modelo, el color y el logo del PDF de la liquidación, y agregar
textos propios, código QR y firmas en
[Plantillas PDF → Personalizar](modulos/plantillas-pdf). También puede ocultar
el detalle adicional, el descuento (si no hay) o la dirección del proveedor. El XML que va
al SRI no cambia.

## Errores frecuentes

- **"Solo se pueden registrar pagos de liquidaciones autorizadas por el SRI"**:
  la liquidación está en borrador o anulada; emítala primero.
- **"El monto a pagar (…) supera el saldo pendiente de la liquidación"**: ya se
  pagó o retuvo parte del valor; recargue la pestaña **Pagos** para ver el saldo
  actual.
- **"No se pudo reservar el número del egreso"**: la serie elegida no tiene
  configurado el secuencial de **Egresos** (Empresa → Secuenciales).
- **"Solo se pueden eliminar liquidaciones en estado borrador"**: el comprobante
  ya fue emitido. Use **Anular** en la barra de acciones.
- **"No se puede eliminar la liquidación porque tiene una retención asociada"**:
  elimine primero esa retención en el módulo *Retenciones de compra*.
- **"La liquidación debe tener al menos un ítem"**: añada el detalle antes de
  guardar.
- **"El ítem N no tiene código"** o **"…no tiene descripción"**: complete esa
  línea. El SRI exige los dos campos y rechazaría el comprobante.
- **"No se puede enviar al SRI: el ítem N no tiene código…"**: la liquidación se
  guardó antes con esa línea incompleta. Ábrala, corrija el ítem, guarde y vuelva
  a enviarla.
- **No aparece el botón para borrar la fila "RUC Proveedor"**: es correcto, ese
  campo es obligatorio para el SRI y el sistema lo repone en cada guardado.
- **"Debe seleccionar el código de sustento tributario"**: es obligatorio para
  que el SRI acepte el comprobante.
- **El SRI rechaza el comprobante**: revise que los datos del proveedor sean
  correctos y que el sustento elegido corresponda al tipo de compra.
- **Aviso de asiento pendiente aunque el proveedor tiene sus cuentas**: desde la
  versión 1.13 el asiento resuelve las cuentas igual que una compra: primero las
  del **proveedor**; si no tiene, las de cada línea por **ítem, categoría o
  marca**; y al final la configuración General. Si el aviso persiste,
  "Ver detalle" indica la cuenta que realmente falta (p. ej. el IVA de una tarifa).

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

## Corregir el asiento de una liquidación migrada

Las liquidaciones que vinieron de la **migración** del sistema anterior conservan su
asiento histórico, enlazado a la liquidación. Ese asiento se puede corregir desde la
pestaña **Asiento contable** con el botón **Guardar asiento**, igual que el de cualquier
otra liquidación, siempre que la fecha del asiento (la actual y la nueva) **no esté en un
período contable cerrado**. Aplican las reglas de siempre: debe cuadrar (Debe = Haber), se
avisa si deja de coincidir con el total de la liquidación y el cambio queda en la
auditoría. Guardar la liquidación **no regenera** ese asiento: queda como lo deja el
usuario.

## Historial de cambios

- **1.42** — No se guarda la liquidación si su número ya lo tiene otra de la misma serie. El mensaje indica el siguiente número libre o qué corregir en Empresa.
- **1.41** (22-12-2026) — La personalización del PDF suma tipo de hoja, tamaño de letra, ancho de columnas, cambio de lado y orden de los cuadros, y más datos que se pueden quitar.
- **1.40** (22-12-2026) — PDF: el código de barras de la clave de acceso queda centrado dentro de su recuadro; antes se salía por los lados.
- **1.39** (22-12-2026) — El PDF se puede personalizar por empresa en *Plantillas PDF → Personalizar*. Sin personalizar, sale igual que antes.
- **1.38** (21-12-2026) — Al anular, el servidor consulta el estado en el SRI: si la liquidación sigue **autorizada** allá, no se anula en el sistema (y avisa si ya venció el plazo del día 7). Antes solo lo revisaba la pantalla, y únicamente el plazo.
- **1.37** (21-12-2026) — El botón **Anular** anula la liquidación **en el SRI y en el sistema** sin entrar al portal (con la clave del SRI de Descargas SRI; solo el primer correo del proveedor). La pestaña SRI lo avisa y lista las solicitudes de anulación. Nueva sección *Anular una liquidación*.
- **1.36** — El detalle de ítems se ve como en Facturas de Venta: **Descripción** y **Adicional** muestran el texto completo (crecen en alto con su contenido) y las columnas Código, Descripción y Adicional se ensanchan arrastrando el encabezado; el ancho se guarda por usuario. En el **PDF**, el detalle sigue el diseño del PDF de la factura: código en una sola línea sin partirse, descripción más ancha y filas sin espacios en blanco de sobra. Ver *Ver la descripción completa de cada ítem*.

- **1.35** — Pestaña **Asiento contable** de una **liquidación migrada**: su asiento histórico ya se puede corregir y guardar (antes la pestaña no lo encontraba). Período contable cerrado lo sigue bloqueando. Ver *Corregir el asiento de una liquidación migrada*.

- **1.34** — Al **enviar al SRI**, si en la misma serie hay números **anteriores sin autorizar** (borradores, devueltos o no autorizados) o números libres por debajo, aparece el aviso *Hay secuenciales anteriores sin autorizar* con la lista (los del mismo mes, resaltados). Solo avisa: se puede continuar o cancelar. Ver el artículo *Comprobantes eliminados y números del SRI*.
- **1.33** — *Pago al exterior*: nuevo campo **Concepto de Renta si no hay retención** (500 a 525), que el ATS reporta al 0 % cuando la liquidación no tiene retención. Con convenio de doble tributación **SI**, *Sujeto a retención según norma legal* ya no se pide y sale como *NA*. Requiere `database/2026-11-16_pago_exterior_concepto_renta.sql`.
- **1.32** — En el listado, la columna que muestra el estado ante el SRI (borrador, autorizado, anulado…) se llama ahora **Estado SRI** (antes solo «Estado»), igual en el selector de columnas, el filtro y las exportaciones a PDF y Excel, para no confundirla con el estado de pago o de correo.
- **1.31** — Nueva pestaña **Información** en la ventana de la liquidación (solo niveles 2 y 3, solo lectura): quién la creó y modificó, con fecha y hora, y sus acciones registradas. Ver la guía *Pestaña Información*.
- **1.30** — Se quitó el aviso del triángulo amarillo junto al Secuencial (números omitidos): su consulta hacía lento el sistema. Los documentos eliminados se siguen viendo y restaurando desde el listado con `estado:eliminada`.
- **1.29** — **Número saltado**: si el siguiente número de la serie lo tiene el SRI
  recibido o autorizado de una liquidación eliminada, el secuencial de la
  liquidación nueva muestra un triángulo amarillo que explica el salto. El
  superadministrador puede ver las liquidaciones eliminadas con `estado:eliminada`
  y **restaurarlas** como borrador con su mismo número.
- **1.28** — Pestaña **Pagos**: registrar un pago pide **confirmar monto y forma de pago**, el monto queda vacío después de cada pago y las **observaciones** usan el mismo formato que Egresos (*Pago liquidación de compra 45; Pagado con …*).
- **1.27** — Los **decimales de cantidad y precio** salen del **establecimiento de la serie** de la liquidación: en la ventana (al elegir la serie), al guardar (XML) y en el PDF. Antes el guardado tomaba el primer establecimiento de la empresa y el PDF no recibía los decimales configurados (salía con los de por defecto).
- **1.26** — **Proveedores del exterior**: el buscador de proveedor ahora muestra
  también a los proveedores con **identificación del exterior** (antes solo
  cédula y pasaporte, aunque el SRI los acepta). Nueva subpestaña **Pago al
  exterior** (tipo de pago, país, convenio de doble tributación y sujeción a
  retención), que el **ATS** reporta en la liquidación; antes toda liquidación se
  declaraba como pago local.
- **1.25** — La retención de una liquidación solo se puede emitir cuando la
  liquidación ya está **autorizada por el SRI**. En borrador o sin autorizar, el
  botón **Emitir Retención** queda inhabilitado con el motivo a la vista, y el
  servidor rechaza el intento con el mensaje *"La liquidación de compra … aún no
  está autorizada por el SRI"*. Igual desde el módulo de Retenciones.
- **1.24** — Al hacer clic en los avisos de la barra superior (*Documentos con novedad
  del SRI* y documentos en borrador pendientes de enviar) el listado se abre ya
  filtrado con esos documentos. Nuevo filtro **Novedad SRI** en la ventana de filtros.
- **1.23** — El IVA se calcula con la configuración de facturación (al
  subtotal o línea por línea) del establecimiento de la **serie elegida**; antes
  se tomaba la del primer establecimiento de la empresa. Al cambiar de serie los
  totales se recalculan. Redondeo corregido (98,10 × 15% = 14,72). Ver [Cómo se
  calcula el IVA](conceptos/calculo-iva).
- **1.22** — Las liquidaciones migradas hasta 2020 que llegaban sin pagos (el
  sistema anterior no los registraba) quedan **pagadas en el sistema anterior**:
  saldo $0.00 en todo el sistema, sin crear egresos.
- **1.21** — Nueva columna **Saldo** en el listado (también en PDF y Excel,
  ordenable). Corregido: al abrir una liquidación después de haber visto otra, la
  ventana podía quedar en la pestaña de la anterior (Pagos, Retenciones…) con sus
  datos; ahora siempre abre en la pestaña **Liquidación** con la información del
  documento abierto.
- **1.20** — En la ventana de filtros, la pestaña *Detalles* se llama ahora
  **Búsqueda por detalle**, y la ventana ya no tiene barra de desplazamiento
  vertical propia: se muestra completa.
- **1.19** — Corregido: el aviso **«Liquidación sin guardar»** podía aparecer al
  abrir una liquidación nueva aunque la anterior ya se hubiera guardado (pasaba
  al pulsar *Guardar* justo después de escribir). Si el aviso sale una última
  vez con una liquidación que ya existe, elegir **Nueva liquidación** lo descarta.

- **1.18** — El botón **Emitir Retención** de la pestaña **Retenciones** ahora
  funciona: abre el comprobante de retención con los datos de la liquidación ya
  cargados (antes mostraba «Módulo de retenciones no cargado»). Nueva sección
  *Emitir la retención de la liquidación*.
- **1.17** — El **Detalle Adicional** de cada ítem ahora se incluye en el XML
  que se envía al SRI (como detalle adicional del ítem, hasta 300 caracteres);
  antes solo se guardaba en el sistema. En el PDF aparece la columna
  **Det. Adicional** solo si algún ítem trae ese dato.
- **1.16** — Con el IVA configurado **al subtotal**, los centavos de diferencia se reparten
  entre las líneas (ninguna cambia más de un centavo). Antes caían todos en
  la última línea, que en liquidaciones grandes podía quedar varios centavos
  desviada o incluso con IVA negativo.
- **1.15** — El botón **PDF** del documento pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **1.14** — Corregido: el botón **Registrar Pago y Generar Egreso** de la pestaña **Pagos** no
  funcionaba nunca, porque el egreso se enviaba sin número y el sistema lo
  rechazaba. Ahora el número se asigna en la serie elegida al guardar, el saldo
  se calcula en el servidor, se valida que la liquidación esté autorizada y
  pertenezca a la empresa, y el egreso genera su asiento contable. También se
  impide modificar una liquidación de otra empresa. Nueva sección *Registrar un
  pago desde la liquidación*.
- **1.13** — Corregido: el asiento contable de la liquidación ignoraba las cuentas
  configuradas en el **proveedor** y solo leía la configuración General, por lo
  que aparecían avisos de asientos pendientes de liquidaciones cuyo proveedor ya
  tenía sus cuentas. Ahora se aplica la misma cascada que en Compras: si el
  proveedor tiene cuentas propias, mandan; si no, cada línea toma la cuenta de su
  **ítem → categoría → marca**, y por último la General (por pagar, gasto e
  inventario).
- **1.12** — Las filas de **Info. Adicional** tienen tope en pantalla (concepto
  100 caracteres, detalle 300). Antes un concepto de más de 100 caracteres hacía
  fallar el guardado completo de la liquidación sin explicación; ahora el campo
  no deja pasar el tope y, si un texto más largo llega por otra vía, se recorta.

- **1.11** — **Aviso de ítems incompletos y campo *RUC Proveedor* protegido.**
  - Si un ítem no tiene **código** o **descripción**, el sistema avisa al guardar y
    al enviar al SRI, indicando el número de ítem y dejando el cursor en el campo
    que falta. Antes la liquidación se guardaba y se numeraba sin ruido, y el error
    aparecía recién al enviarla a autorizar, como *ERROR EN ESTRUCTURA DE
    COMPROBANTE*, sin decir qué línea lo causaba. La comprobación también corre en
    el servidor, así que alcanza a las liquidaciones guardadas antes de este cambio.
  - La fila **RUC Proveedor** de *Info. Adicional* ya **no se puede eliminar ni
    editar**: es un campo obligatorio del SRI que el sistema repone en cada
    guardado. Antes se mostraba como una fila normal, con su botón de borrar, y
    borrarla dejaba el comprobante sin el dato.

- **1.10** — Corregido: al **enviar la liquidación por correo** desde su ventana, el cuadro del
  correo del destinatario no aceptaba texto —se veía, pero al escribir no pasaba nada—.
  Ya se puede escribir la dirección con normalidad.

- **1.9** — **Los totales se calculan con la configuración de facturación de la
  empresa.** Antes la pantalla usaba siempre 2 decimales y siempre calculaba el IVA
  línea por línea, sin mirar la configuración: en una empresa con más decimales de
  precio el valor se recortaba al cargar el producto y al reabrir el documento, y en
  una configurada *Al subtotal* el IVA salía por el otro camino. Además:
  - El **Subtotal** del formulario ahora es el **neto** (con el descuento restado),
    que es lo que exige el SRI. Antes se enviaba el bruto y, con cualquier descuento,
    el comprobante se rechazaba por diferencias y el asiento contable quedaba
    descuadrado justo por el monto del descuento (la liquidación se guardaba sin
    asiento, en silencio).
  - El **IVA se guarda a centavos**. Antes se guardaba con todos sus decimales, así
    que el PDF, el XML, el asiento y los casilleros de la declaración de IVA —que lo
    suman— no cuadraban con el total del documento.
  - Los subtotales por tarifa se muestran **por concepto** (0%, Exento, No objeto)
    en vez de fundirse en un solo *Subtotal 0%*.
  - Ver *Cómo se calculan los totales*.

- **1.8** — **Una liquidación con $0.01 de saldo queda como Abonada,
  no como Pagada.** Mismo criterio que *Cuentas por Pagar* y *Egresos*: hay
  saldo mientras quede al menos un centavo. Afecta al filtro `pago:…` y al panel
  de pago del modal.


- **1.7** — Corregido: al buscar un **número de documento** en el cuadro aparecían
  también documentos que no lo tenían. La búsqueda libre miraba dentro de la **clave de
  acceso** (49 dígitos, que llevan la fecha, el RUC y el número del documento) y cualquier
  número corto caía ahí por casualidad. Ahora la clave se consulta en la ventana de
  filtros,
  junto con el **número de autorización** (el filtro *N° autorización* busca en los dos);
  los **productos o servicios** de la liquidación pasan a la pestaña *Detalles*, que sí
  muestra qué línea coincidió.

- **1.6** — **Búsqueda del listado más rápida**: el conteo y la página salen
  de una sola consulta y la condición de búsqueda se evalúa una sola vez (antes, dos: una para contar y otra para la página). Las fechas y los montos solo se comparan
  cuando lo escrito tiene números, así que buscar un nombre o un producto responde
  antes. Si se sigue escribiendo, la búsqueda anterior se cancela. Los resultados
  son los mismos que antes.
- **1.5** — Nuevo buscador del listado: el cuadro ya no despliega sugerencias; lo que
  se escribe se busca en las columnas de la liquidación (y en autorización, clave de
  acceso, observaciones y productos), salvo Correo y Estado. Los filtros pasan a una
  **ventana propia** (botón del embudo, se aplican con *Aplicar*) con dos pestañas:
  **Liquidación** (criterios nuevos: estado de pago, estado de correo, autorización,
  sustento, con/sin asiento y retención, subtotal, descuento, saldo pendiente, valor
  retenido, usuario y observaciones) y **Detalles**, búsqueda libre dentro de los
  productos, formas de pago e información adicional. Los filtros activos se ven como
  etiquetas dentro del cuadro y la tabla se atenúa mientras busca.
- **1.4** — Corregido el **PDF** de las liquidaciones con muchas líneas. Cuando el detalle
  no cabía en una página, cada línea siguiente abría una página nueva casi vacía (41
  líneas daban 5 páginas; 80, 44), y a veces quedaba una página en blanco. Ahora el
  detalle sigue en la página siguiente con el encabezado de la tabla repetido, y el pie
  —totales, información adicional, observaciones y forma de pago— ya no se parte: si no
  cabe entero pasa completo a la página siguiente, y si cabe ya no salta sin necesidad.
  Además, una descripción o un código largos ya no se montan sobre la línea siguiente
  (pasaba con textos en mayúsculas).
- **1.3** — El módulo respeta ahora el **cierre contable**: no se puede emitir,
  modificar, anular ni eliminar una liquidación cuyo período esté cerrado. Antes no se
  comprobaba en ninguna de las cuatro operaciones.
- **1.2** — Se puede eliminar una liquidación en estado borrador desde el formulario (botón Eliminar). Anula su asiento y sus pagos vinculados; bloqueada si tiene retención asociada.
- **1.1** — Nuevo botón Excel en el documento de la liquidación (junto a PDF y XML).
- **1.0** — Versión inicial.
