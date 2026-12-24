---
titulo: Compras
resumen: Registro de las facturas de compra, carga desde el XML del SRI y entrada de la mercadería al inventario.
categoria: Compras
ruta_modulo: modulos/compras
tipo: modulo
visibilidad: todos
etiquetas: compras, compra, eliminar nota de credito de compra, nota de credito anulada, eliminar compra, eliminar factura electronica, se vuelve a descargar, no volver a descargar, claves a no registrar, documentos para no descargar, factura anulada en el sri, emitida por error, mover a otro establecimiento, reasignar establecimiento, cambiar sucursal de la compra, compra en otro establecimiento, mismo ruc varios establecimientos, factura de compra, detalle de items, descripcion completa, descripcion cortada, no se ve el codigo, buscar compra, buscador, aparecen compras que no busque, resultados que no corresponden, la busqueda trae otras compras, buscar por numero de autorizacion, filtros, filtrar compras, buscar por producto comprado, filtro de fechas, saldo pendiente, estado de pago, chips, ordenar por dos columnas, ordenar por proveedor y fecha, asiento contable, editar asiento, pestaña asiento, corregir asiento migrado, asiento de compra migrada, compra migrada sin asiento, migrada no genera asiento, no deja modificar el asiento, proveedor, xml, sri, entrada de mercaderia, vincular producto, retencion, orden de compra, vincular orden, pedido a proveedor, comparar pedido vs facturado, entrega parcial, recibido parcial, cerrar orden, sustento tributario, codigo de sustento, autorizacion, fecha de caducidad, ats, persona natural, obligada a llevar contabilidad, tipo de contribuyente, registro manual, compra fisica, pagar la compra, pestaña pagos, pagar todas las compras del proveedor, pagar varias facturas, compras pendientes de pago, misma forma de pago, pago masivo, saldo pendiente, valores de terceros, otros conceptos, valores adicionales, bomberos, tasa de basura, recoleccion de basura, planilla de luz, planilla de agua, servicios basicos, informacion adicional, info adicional, nombre muy largo, limite de caracteres, value too long, no se pudo guardar la compra, imprimir, impresora, retencion antes de la factura, enlazar retencion, pdf en dos hojas, segunda hoja casi vacia, totales en otra pagina, el pdf corta la pagina, hoja de mas, asiento no cuadra, el asiento no se genera, asiento manual, registrar asiento a mano, importe total no es subtotal mas iva, supera el maximo de ajuste, xml inconsistente, iva de cabecera distinto al de las lineas, seguro campesino, generar contabilidad, centro de costo, proyecto, centro de costo por factura, proyecto por factura, dos facturas mismo proveedor distinto proyecto, otros rubros de terceros, tasa de pernoctacion, tasa turistica, hotel, hospedaje, rubro dentro del total, iva inflado en el listado, nota de credito de compra, devolucion al proveedor, restar inventario, salida de inventario por nota de credito, procesar salidas, adicional, columna adicional, detalle adicional, det. adicional, informacion adicional del item, detallesAdicionales, dato extra por linea, conceptos de retencion sugeridos, retencion predeterminada del proveedor, datos del proveedor, direccion del proveedor, telefono del proveedor, correo del proveedor, editar proveedor desde la compra, corregir proveedor, abrir ficha del proveedor, direccion cortada, correo cortado, de donde sale el valor del asiento, desglose del asiento, a que corresponde cada valor, que lineas forman la cuenta, detalle de la cuenta por pagar, foto del documento, adjuntar documento, adjuntar foto, subir pdf, escanear factura, factura fisica, respaldo del documento, documento escaneado, foto de la factura, tomar foto, archivo adjunto, pestaña documento, pdf de la compra, descripcion cortada en el pdf, espacios en blanco en el pdf
version: 2.63
orden: 20
estado: activo
---

El módulo de **Compras** registra las facturas que recibe la empresa. De aquí
salen las cuentas por pagar, las retenciones de compra, la entrada de mercadería
al inventario y el gasto contable.

## Dos formas de registrar una compra

- **Desde el XML del SRI**: la forma recomendada. El comprobante llega ya
  descargado del SRI y el sistema lee el XML y arma la compra completa.
- **Manual**: se captura a mano, para comprobantes que no son electrónicos.

Al cargar desde XML, el sistema valida que el archivo sea un comprobante del SRI
con formato válido. Si el comprobante no trae XML o el archivo está dañado, lo
rechaza con un mensaje explícito.

Ninguna compra "nace" de una orden de compra — la orden es un pedido interno
previo (ver [Órdenes de Compra](../modulos/ordenes-compra.md)); cuando llega la
factura electrónica, se **vincula** con la orden desde la compra ya cargada
(ver más abajo).

## Tipos de comprobante del registro manual

El selector **Tipo de Comprobante** del modal ofrece únicamente los documentos
que se capturan a mano:

| Código | Comprobante |
|---|---|
| 01 | Factura (cuando no llega por XML del SRI) |
| 02 | Nota o boleta de venta |
| 08 | Boletos o entradas a espectáculos públicos |
| 11 | Pasajes expedidos por empresas de aviación |
| 12 | Documentos emitidos por instituciones financieras |
| 15 | Comprobante de venta emitido en el Exterior |
| 16 | FUE / DAU / DAV |
| 19 | Comprobantes de Pago de Cuotas o Aportes |
| 20 | Documentos por Servicios Administrativos (Inst. del Estado) |
| 21 | Carta de Porte Aéreo |

La **factura (01)** se puede registrar a mano cuando no llega por el XML del
SRI (p. ej. una factura física o una que no se pudo descargar); si existe el
XML, sigue siendo preferible cargarlo. Las liquidaciones de compra (03) y notas
de crédito/débito (04 / 05) entran por su vía propia — la carga del **XML del
SRI** — y no se capturan a mano desde este selector. Una compra ya registrada con uno de esos
códigos **conserva su tipo**: al abrirla, el modal agrega su opción y la
muestra normalmente.

## Adjuntar la foto o el PDF del documento físico

Una compra registrada a mano no tiene XML ni PDF del SRI. Para tener el
documento de respaldo en el sistema, la ventana de la compra tiene la pestaña
**Documento**, donde se adjunta la **foto** o el **PDF escaneado** del
comprobante (por ejemplo, el frente y el reverso de una factura física o de una
nota de venta).

- **Subir foto o PDF**: elija uno o varios archivos. Se aceptan **JPG, PNG,
  WEBP y PDF**, hasta **10 MB por archivo** y **10 archivos por compra**.
- **Tomar foto** (en el celular): abre la cámara para fotografiar el documento.
  Las fotos grandes se reducen solas antes de subir, sin perder legibilidad.
- **Compra nueva**: puede elegir los archivos antes de guardar; quedan como
  *pendiente de guardar* y se adjuntan automáticamente al pulsar **Guardar**.
- **Compra ya guardada**: cada archivo se adjunta al elegirlo.
- Clic sobre una foto la muestra en grande (con opción de descargarla); clic
  sobre un PDF ofrece **Imprimir / Descargar / Ver**.
- El número junto al nombre de la pestaña indica cuántos archivos tiene la
  compra. Si una compra guardada no tiene ninguno, la pestaña muestra un
  **«!» amarillo** como recordatorio.

Adjuntar el documento es **opcional, pero recomendado**: al registrar una compra
manual sin haber elegido archivos, el sistema pregunta *¿Desea adjuntar la foto
o el PDF del documento físico?* — **Adjuntar ahora** abre la pestaña Documento y
el selector de archivos; **Ahora no** deja la compra guardada igual. La pregunta
sale solo al crear la compra, no cada vez que se modifica.

La pestaña **no aparece** en las compras cargadas desde el XML del SRI: esas ya
tienen su comprobante electrónico (botones XML y PDF de la barra superior).

Adjuntar el documento **no cambia** montos, IVA ni el asiento, por eso se
permite también en compras de un período contable cerrado o migradas. Cada
archivo adjuntado o quitado queda en la pestaña **Información** de la compra.
Quitar un archivo lo retira de la compra, pero el sistema conserva la copia
(nada se borra físicamente).

## Deducible y rubro del gasto personal

Cada compra lleva el campo **Deducible**, que decide a qué declaración va:

- **Deducible para declaración IVA**: compras del giro del negocio. Entran en la
  Declaración de IVA (crédito tributario) y como costos y gastos deducibles en la
  Declaración de Renta.
- **Gasto personal**: compras personales del dueño (persona natural). No dan
  crédito tributario de IVA; sirven para la **rebaja por gastos personales** del
  impuesto a la renta y para el Anexo de Gastos Personales.

La opción **Gasto personal** solo aparece si la empresa es **Persona Natural**
(obligada o no a llevar contabilidad), según el *Tipo de Contribuyente* de
Configuración → Empresa. En una sociedad, contribuyente especial o sector
público el selector solo ofrece *Deducible para declaración IVA*, y el sistema
rechaza guardar una compra como gasto personal. Si una compra antigua de esas
empresas ya estaba guardada como gasto personal, se sigue mostrando así y se
puede pasar a *Declaración de IVA*.

**Comprobantes emitidos a la cédula.** Si el comprobante electrónico se emitió a
la **cédula** del dueño (los 10 primeros dígitos del RUC) y no a su RUC, la
compra es **gasto personal**: un comprobante así no da crédito tributario de
IVA. Al registrarla desde el XML del SRI ya entra como *Gasto personal*, y al
abrirla el campo *Deducible* queda fijo en esa opción (no se puede pasar a
*Declaración de IVA*). Si una compra antigua quedó mal clasificada, basta con
abrirla y guardarla para que se corrija. La excepción es el período contable
cerrado: ahí *Deducible* no se puede cambiar y se muestra lo guardado.

Cuando se elige *Gasto personal* aparece el campo **Rubro gasto personal**, con
los rubros del formulario del SRI: **Vivienda, Salud, Educación (arte y
cultura), Alimentación, Vestimenta y Turismo nacional**. Al escoger un proveedor,
el sistema sugiere el rubro de la última compra de gasto personal que se le
registró, para no tener que elegirlo cada vez; el campo tiene estrella de
favorito por si casi siempre es el mismo. Las compras de gasto personal sin rubro
se muestran como **Sin rubro** en la Declaración de Renta, que avisa cuántas hay
para clasificarlas.

En el listado se puede filtrar por rubro con `rubro:salud` (o `rubro:sin_rubro`
para encontrar las que faltan por clasificar).

**Compras de solo lectura** (migradas electrónicas o de un período contable
cerrado): el resto del documento no se puede editar, pero su clasificación sí.
Se corrigen en el modal y se guardan con el botón **Actualizar** del pie, que
guarda *Deducible*, *Rubro* (y el *Sustento Tributario* en las migradas
electrónicas) sin tocar nada más; el cambio queda en el historial. Si en la
compra no queda nada editable, el botón no aparece.

| Caso | Deducible | Rubro |
|------|-----------|-------|
| Compra migrada, período abierto | Editable | Editable (al elegir *Gasto personal*) |
| Período contable cerrado | Bloqueado | Editable si la compra ya es *Gasto personal* |

*Deducible* se bloquea con el período cerrado porque decide si la compra entra
a la Declaración de IVA de ese mes. Al cambiarlo, el sistema actualiza los
casilleros de IVA de la compra; el asiento contable no cambia (no depende de
este campo). También se puede clasificar el rubro sin abrir la compra desde la
pestaña *Clasificar gastos personales* de la Declaración de Renta.

**Compras antiguas con Deducible «04»**: una migración anterior dejó en algunas
compras el código del sistema anterior en vez de la opción. Se corrigen a
*Declaración de IVA* con el SQL `20261008_compras_deducible_codigos_legados.sql`
(deja registro en el historial); mientras tanto, el modal las muestra como
*Declaración de IVA* y al guardarlas se graba el valor correcto.

## Sustento tributario y datos de autorización

En el registro **manual** el modal pide, además del comprobante, el **sustento
tributario** (Tabla 5 del SRI), el **N° de autorización**, el rango **Desde /
Hasta** y la **fecha de caducidad**. Que esos campos aparezcan o no depende del
**Tipo de Contribuyente** configurado en la empresa (Configuración → Empresa):

| Tipo de contribuyente | Sustento y datos de autorización |
|---|---|
| Persona Natural (no obligada a llevar contabilidad) | **No aparecen**, salvo el **N° de autorización**, que se muestra al final de la fila de *Tipo Registro*, *Deducible* y *Rubro gasto personal* para ver la clave de acceso del SRI de las compras electrónicas. Es opcional: lo que quede vacío el sistema lo completa solo al guardar, porque este contribuyente no presenta ATS |
| Persona Natural Obligada a llevar contabilidad | **Aparecen y son obligatorios** |
| Sociedad | **Aparecen y son obligatorios** |
| Contribuyente especial | **Aparecen y son obligatorios** |
| Sector público | **Aparecen y son obligatorios** |

El sustento tributario se filtra por el **tipo de comprobante** elegido: primero
seleccione el comprobante y recién ahí se cargan los sustentos válidos para ese
tipo.

En una **factura de reembolso recibida** (la que un proveedor le emite para
recuperar gastos que pagó a nombre de su empresa) elija el sustento como en
cualquier compra, normalmente *01 - Crédito tributario para declaración de IVA*.
**No** use el *08 - Valor pagado para solicitar reembolso de gasto*: ese código
es del intermediario que pide el reembolso, no de quien lo recibe. El ATS
reporta esta factura como comprobante **tipo 41** (*emitido por reembolso*),
que solo admite los sustentos 01 a 07.

**Corregir el sustento en una compra migrada ELECTRÓNICA.** Una compra
migrada **electrónica** (respaldada por un XML del SRI) es de solo lectura
(no se puede editar nada más, ver más abajo), pero el selector de **Sustento
Tributario** queda habilitado y se guarda con el botón **Actualizar** del pie
del modal, porque las compras migradas llegan sin esta clasificación bien resuelta
y el ATS/Declaración de IVA la necesitan correcta. Guardarlo no abre el resto
del documento a edición, y sigue respetando las mismas reglas: no se puede
tocar si el período contable de la compra está cerrado.

**Compras migradas y edición.** Una compra que viene de una migración es de
**solo lectura** si es **electrónica** — no tiene otra forma de editarse salvo
el Sustento Tributario de arriba. Una compra migrada **física**, en cambio,
**sí se puede editar por completo**: a diferencia de una electrónica, no tiene
un XML autorizado que la respalde como fuente de verdad, así que el usuario
puede corregir datos que la migración trajo mal (proveedor, fechas, montos,
detalle, etc.). En ambos casos, si el **período contable** de la compra está
cerrado, sigue siendo de solo lectura sin excepción. Guardar cambios en una
migrada física **no regenera su asiento contable**: conserva el histórico
migrado tal cual, para no duplicar la contabilidad.

**Corregir el asiento de una compra migrada.** Aunque la compra migrada
electrónica sea de solo lectura, su **asiento contable** (el histórico que trajo
la migración) sí se puede corregir desde la pestaña **Asiento contable** con el
botón **Guardar asiento**, siempre que el **período contable** de la compra
esté abierto y que la fecha del asiento tampoco caiga en un período cerrado. Se
aplican las mismas reglas que al editar desde *Contabilidad › Asientos
Contables*: debe cuadrar (Debe = Haber), se avisa si deja de coincidir con el
total del documento y el cambio queda en la auditoría. Hace falta permiso para
modificar asientos contables.

**Compra migrada sin asiento.** Si el sistema anterior no traía el asiento de
la compra migrada, el aviso del modal lo dice. Esa compra se contabiliza como
cualquier otra: *Generar contabilidad* le crea el asiento. Si su comprobante no
cuadra, se puede registrar a mano en la pestaña **Asiento contable** (ver
*Comprobante electrónico que no cuadra: asiento a mano*). Si el sistema anterior
sí trae su asiento, no se crea otro: hay que volver a migrar la Contabilidad
para enlazarlo.

## Pestaña ATS

La pestaña **ATS** del modal reúne los datos que no cambian la compra en sí,
pero sí cómo se reporta en el anexo transaccional. Tiene dos tarjetas:

**Parte relacionada.** Se marca cuando la transacción es con una parte
relacionada. Se activa sola al elegir un proveedor que ya está registrado como
tal en su ficha.

**Pago al exterior.** El anexo pide, en **cada** compra, si el pago se hizo
dentro o fuera del país:

| Campo | Cuándo se llena |
|---|---|
| Tipo de pago | Siempre. Arranca en *pago local* |
| País donde se efectuó el pago | Solo si es pago al exterior |
| Aplica convenio de doble tributación | Solo si es pago al exterior |
| Sujeto a retención según norma legal | Solo si es pago al exterior **sin** convenio |
| Concepto de Renta si no hay retención | Solo si es pago al exterior y la compra no lleva retención |

Si elige **pago al exterior**, el país y el convenio son obligatorios, y también
*sujeto a retención* cuando el convenio es **NO**: sin ellos el SRI rechaza el
anexo. Con convenio **SI** ese campo se deshabilita y el anexo lo reporta como
"NA", como pide la ficha del SRI.

**Concepto de Renta si no hay retención.** El anexo necesita un concepto de
Renta para cada compra. En un pago local sin retención usa el 332 (*no sujeto*),
pero el SRI no lo acepta para pagos al exterior. Si la compra al exterior no
lleva retención (por ejemplo, **materia prima comprada a Colombia**, que por el
convenio de la Comunidad Andina tributa allá), elija aquí el concepto de pago a
no residentes que indique su contador (por ejemplo **501 - Beneficios /
servicios empresariales**). El anexo lo reporta con la base de la compra, 0 % y
0,00; no se crea ninguna retención. Si la compra sí tiene retención, el anexo
usa la retención y este campo se ignora. Con pago local quedan deshabilitados y el anexo
los reporta como "NA". Un aviso en el nombre de la pestaña señala lo que falta.

El sistema propone *pago al exterior* cuando elige un **comprobante emitido en
el Exterior (15)** o un proveedor con **pasaporte o identificación del
exterior** — pero la decisión final es suya, puede cambiarla.

Las compras registradas antes de que existiera esta pestaña quedaron como
**pago local**, que es lo que el anexo venía reportando. Si alguna era un pago
al exterior, ábrala y corríjala: el anexo avisa cuando encuentra un comprobante
del exterior declarado como pago local.

Como el resto de pestañas del modal, la pestaña ATS se puede ocultar por
usuario desde el ícono de configuración de pestañas.

## Formas de pago SRI (no confundir con Pagos)

Son dos cosas distintas dentro del mismo modal:

- **Formas de pago SRI** — sub-pestaña junto a *Info Adicional*. Es un **dato
  tributario del comprobante**: con qué medio se pactó pagar (efectivo,
  transferencia, tarjeta…) y a qué plazo. Es lo que viaja en el bloque `<pagos>`
  del comprobante electrónico y en el ATS. **No mueve dinero.**
- **Pagos** — pestaña propia, con Saldo Pendiente. Aquí se registra el **egreso
  real** que abona la deuda al proveedor y baja la cuenta por pagar.

El SRI exige que las formas de pago sumen exactamente el total del comprobante.
Esa validación se aplica **solo en el registro manual**, que es donde usted
captura los montos:

| Tipo de registro | Se valida el cuadre |
|---|---|
| Manual (físico) | **Sí.** No se guarda hasta que las formas de pago sumen el total |
| Electrónico (XML del SRI) | **No.** Se guarda tal cual lo declaró el emisor |
| Migrado | **No.** Se conserva lo que traía el sistema anterior |

Si aparece *"Las formas de pago SRI no coinciden con el total de la compra"*
—mensaje del botón **Guardar**, no del registro de un pago— abra la sub-pestaña
*Formas de pago SRI* y cuadre los montos. Con **una sola** forma de pago el
sistema la rellena sola con el total; en cuanto agrega una segunda, los montos
quedan a su cargo.

## No se puede repetir un comprobante

El sistema impide registrar **dos veces el mismo número de comprobante para el
mismo proveedor**. Si aparece ese aviso, la compra ya está en el sistema: búsquela
en el listado antes de volver a capturarla.

## Vincular los productos (paso clave)

Las compras que llegan del SRI traen los **códigos del proveedor**, que casi nunca
coinciden con los de su catálogo. Por eso, antes de que la mercadería entre al
inventario hay que **vincular cada línea con un producto suyo**.

Si intenta procesar la entrada sin vincular, el sistema avisa:

> El ítem '…' debe estar vinculado a un producto del catálogo.

Una vez vinculada, se ve el **código del producto**, para confirmar de un vistazo
que se eligió el producto correcto:

- En la pestaña **Detalle**, en la columna **Código** (antes de la descripción),
  en azul. Mientras la línea no esté vinculada, esa columna muestra en gris el
  código del proveedor que trae el comprobante. La descripción no cambia: es la
  del comprobante y se guarda tal cual.
- En la pestaña **Inventario**, delante del nombre del producto (p. ej.
  *GUA-001 - Guantes de nitrilo*).

La vinculación se guarda: la próxima compra de ese proveedor con el mismo código
se relaciona sola. Es un trabajo que se hace una vez por producto y proveedor.

## Vincular con la orden de compra

Si esta factura corresponde a un pedido que se hizo antes por
[Órdenes de Compra](../modulos/ordenes-compra.md), la pestaña **Orden de
Compra** del modal permite enlazarla:

1. Busque y elija la orden ya **Aprobada** o **Recibida parcial** (el
   proveedor la aprobó desde el correo, o alguien la aprobó manualmente —
   Borrador o Enviado no bastan), del mismo proveedor, y pulse **Vincular**.
   Una orden puede tener **varias compras vinculadas** (entregas parciales
   del proveedor): según cuánto cubra esta factura del total pedido, la
   orden queda en **Recibido parcial** (falta saldo) o **Recibido**
   (se completó).
2. La pestaña muestra una comparación por producto: cantidad y precio
   **pedidos** vs. **facturados** — este último es el acumulado de *todas*
   las compras vinculadas a la orden, no solo la que se está viendo, con la
   lista de esas compras justo arriba de la tabla. Cada línea se marca como
   *OK*, *Diferencia*, *Pendiente* (pedido y aún no facturado en ninguna
   compra) o *No pedido* (facturado sin estar en la orden). El
   emparejamiento usa el producto del catálogo de cada línea — en la compra,
   si la línea no tiene un producto vinculado directamente, se resuelve con
   la misma homologación código-proveedor → producto de la sección anterior.
3. **Cerrar orden**: si la orden queda en Recibido parcial y el proveedor ya
   no va a entregar el saldo, este botón la fuerza a Recibido sin más
   compras.
4. **Desvincular esta compra** deshace solo ese enlace y recalcula el
   estado de la orden con las compras que le queden vinculadas.

Es solo informativo: no bloquea guardar la compra ni afecta inventario o
cuentas por pagar.

## Entrada al inventario

Una compra registrada **no mueve el stock por sí sola**. La mercadería entra
cuando se procesan las entradas, indicando la bodega de destino. Ese paso:

- Suma el stock del producto en esa bodega.
- Genera el movimiento en el kardex con su costo.

Solo entran los productos **inventariables** y vinculados al catálogo.

Cada pulsación de **Procesar** registra una sola vez: si aparece *Error de conexión*
y se vuelve a pulsar, el sistema reconoce que ese envío ya se registró y no ingresa
la mercadería otra vez (avisa *«ya estaba registrado»*). Una parte enviada después,
a propósito, sí entra.

**Lote, NUP y caducidad son opcionales aquí.** Aunque la empresa tenga activados
los interruptores *Obligatorio usar Lotes*, *Obligatorio usar Fecha de
Caducidad* u *Obligatorio usar NUP* (en Empresa → configuración de facturación),
esas reglas aplican a la **facturación** (la salida de la mercadería), no al
ingreso desde una compra. El documento del proveedor muchas veces no trae ese
dato, así que la entrada al inventario no lo exige: llénelos solo si los conoce
y los necesita para la trazabilidad.

### Compras por cajas u otra presentación

El stock de un producto se lleva siempre en **su** unidad (la de su ficha, p. ej.
UNIDAD). Si el proveedor factura por cajas, en la tabla de envío a inventario
elija en **Medida** la unidad de la caja (p. ej. **CAJA X100**, creada en
[Unidades de medida](modulos/unidades-medida) con factor 100) y deje la cantidad y
el costo **tal como vienen en la factura**:

| Factura del proveedor | Medida elegida | Entra al inventario |
|---|---|---|
| 10 cajas a $15,00 | CAJA X100 | **1.000 unidades a $0,15** |

- Bajo la cantidad aparece en azul lo que realmente entrará, p. ej.
  *= 1000 UNIDAD a 0.1500*. El **total no cambia** ($150,00).
- El kardex anota la conversión en la observación: *… (10 CAJA X100 = 1000)*.
- Solo se ofrecen medidas del mismo tipo que el producto. Con la medida del
  propio producto no se convierte nada (como siempre).
- El aviso de **saldo por enviar** y la marca **Enviado** se calculan con la
  medida elegida en la fila. Si envió una parte por cajas y vuelve a abrir la
  compra, elija de nuevo la medida de la caja para ver el saldo correcto.

## Retenciones

Desde la compra se genera la retención al proveedor (pestaña **Retenciones** →
**Emitir Retención**). Si el proveedor tiene conceptos de retención asignados en su
ficha (renta e IVA), se cargan como líneas sugeridas: la de renta con el subtotal de
la compra como base y la de IVA con el IVA de la compra (si la compra no tiene IVA,
no se sugiere). Se pueden cambiar o quitar antes de guardar. La retención es un documento aparte que también
se envía al SRI.

**Importante**: una compra con retención asociada **no se puede eliminar**. Hay
que eliminar primero la retención. El sistema lo avisa con ese mismo mensaje.

Si la retención se emitió **antes** de registrar la factura (escribiendo el número a
mano porque la compra todavía no estaba en el sistema), se **enlaza sola** cuando la
factura se registra, a mano o por XML/descarga del SRI, o cuando se corrige el número o
el proveedor de la compra al editarla. Deben coincidir el **proveedor**, el **tipo de
documento** y el **número** (da igual si se escribió con o sin ceros a la izquierda) y
el ambiente (pruebas/producción). Si la compra ya tiene otra retención, no se enlaza.
Desde ese momento la retención resta del saldo de la compra en Cuentas por Pagar y el
XML usa los totales de la compra registrada. El enlace queda en el historial de la
retención (acción *ENLAZAR_COMPRA*).

## Qué pasa al eliminar una compra

Eliminar una compra **anula también su asiento contable**, en el mismo paso. Antes
el asiento quedaba vivo: la compra desaparecía del listado pero seguía sumando en
el Balance y en Cuentas por Pagar, y si el mismo documento del proveedor se volvía
a registrar, quedaba contabilizado dos veces.

El asiento no se borra: queda en estado **anulado**, así que el rastro de lo que
existió se conserva y deja de afectar los reportes.

Por eso, si la fecha de la compra cae en un **período contable cerrado**, la
eliminación se rechaza — no se puede tocar la contabilidad de un período cerrado.
Reabra el período si realmente necesita eliminarla.

Si en su empresa quedaron asientos huérfanos de antes de este cambio, la
**Auditoría Contable** los detecta como *huérfano* y los anula, de uno en uno o en
lote (ver [Auditoría Contable](auditoria-contable)).

## Eliminar un comprobante electrónico: que no se vuelva a descargar

Si la compra, **nota de crédito** o **nota de débito** de compra es un **comprobante electrónico** (su número de autorización es una
clave de acceso de 49 dígitos), al pulsar **Eliminar** el sistema avisa que la
próxima descarga del SRI, manual o automática, lo volvería a registrar. Por eso
pregunta **por qué lo elimina**:

| Opción | Cuándo usarla | Qué pasa |
|---|---|---|
| **Fue anulado en el SRI o lo emitieron por error** | El proveedor anuló el comprobante en el SRI o se lo emitió a la empresa por equivocación. | Se agrega a *Claves a no registrar* para **todos los establecimientos** de la empresa (mismo RUC): no vuelve a entrar en ninguno. |
| **Lo voy a registrar en otro establecimiento** | El comprobante entró en un establecimiento y corresponde a otro de la misma empresa. | Se agrega a *Claves a no registrar* **solo en este establecimiento**. El otro sí puede descargarlo o cargar su XML. |
| **Solo eliminar** | Quiere borrarlo para volver a descargarlo, por ejemplo después de corregir algo. | No se agrega a la lista: la próxima descarga lo vuelve a registrar. |

También puede escribir una **observación** (opcional), que se guarda en la lista
junto con el tipo y número del comprobante.

**Para mover una compra a otro establecimiento:** lo más directo es el botón
**Reasignar establecimiento** de la ventana de la compra (ver *Reasignar la
compra a otro establecimiento del mismo RUC*). Si prefiere volver a cargarla:
1. En el establecimiento donde entró, elimínela con *Lo voy a registrar en otro establecimiento*.
2. Cambie al otro establecimiento y descárguela desde **Descargas SRI** o cargue su XML.

Agregar a la lista y eliminar la compra se hacen juntos: si la eliminación no se
puede hacer (periodo cerrado, retención asociada), el documento tampoco se
agrega. Si luego necesita volver a descargarlo, quítelo de la pestaña
*Claves a no registrar* de [Descargas del SRI](descargas-sri).

Las compras físicas (con autorización que no es una clave de 49 dígitos) se
eliminan con el aviso de siempre.

## Notas de crédito y débito de compra

Las notas de crédito y débito que emite el proveedor se registran también en este
módulo y quedan vinculadas al documento que modifican. En Cuentas por Pagar no
aparecen como documentos sueltos: se restan del saldo de la factura a la que
corresponden.

**Notas de débito que llegan del SRI.** Su XML no trae líneas de detalle como una
factura, sino *motivos* (razón y valor) y un único bloque de impuestos en la
cabecera. El sistema crea una línea por motivo y adjunta los impuestos a la
primera. Algunos emisores declaran ese impuesto con **base 0,00** aunque el total
sin impuestos sea mayor (típico en intereses por mora, código 6 = no objeto de
IVA). Como el SRI rechaza en el ATS un comprobante sin ninguna base, el sistema
registra como base el total sin impuestos cuando el caso es inequívoco (un solo
impuesto de IVA y el valor del IVA cuadra con ese total) y lo deja escrito en las
**Observaciones** de la compra, empezando por *"XML del SRI inconsistente"*. Si
hay varios impuestos o el IVA no cuadra, se guarda tal como vino y la observación
pide revisarlo a mano.

### Restar del inventario los productos de una nota de crédito

Cuando la nota de crédito es por **mercadería devuelta al proveedor**, sus
productos se pueden sacar del inventario desde la misma nota:

1. Abra la nota de crédito y vaya a la pestaña **Inventario**. Un aviso rojo
   indica que los productos **se restarán** del inventario.
2. Vincule cada línea con su producto del catálogo (igual que en una factura) y
   elija la **bodega** de donde sale, la medida y la cantidad.
3. Marque las líneas y pulse **Procesar Salidas**.

Cada línea genera una **salida** en el kardex de esa bodega, con origen *Nota de
crédito de compra* y el costo de la línea. Como en la entrada, si la medida es
distinta a la del producto (p. ej. cajas) la cantidad se convierte a la unidad
del producto.

- Si la bodega **no tiene stock suficiente**, la salida no se registra y se
  avisa cuánto hay disponible: no se puede devolver lo que no está en bodega.
- Una nota de crédito que solo es un **descuento o ajuste de precio** (no hubo
  devolución física) no debe procesarse: deje la pestaña Inventario sin tocar.
- Para deshacer una salida, use la papelera en *Movimientos procesados en
  inventario*: el stock vuelve a sumarse. Eliminar la nota de crédito también
  revierte sus salidas.

Antes de este cambio, la pestaña registraba **entradas** también en las notas
de crédito (el stock subía en vez de bajar). Si alguna quedó así, elimine ese
movimiento con la papelera y vuelva a procesar la nota: ahora se registra como
salida.

## Planillas de luz y agua: valores de terceros

Las facturas de servicios básicos cobran, además de su propio importe, rubros que
la empresa recauda **para terceros**: contribución al Cuerpo de Bomberos, tasa de
recolección de basura y similares. Esos valores **no forman parte del importe de
la factura** que se declara al SRI ni de las bases de IVA — el emisor los publica
como campos sueltos de la información adicional del comprobante.

Al cargar una de estas facturas desde **Descargas SRI**, el sistema los reconoce
solo y los totaliza aparte. En la compra se ven así:

| Línea | Ejemplo |
|---|---|
| TOTAL | 66.59 — el importe de la factura, el que se declara |
| (+) Valores de terceros | 2.41 — bomberos y tasa de basura |
| **TOTAL A PAGAR** | **69.00** — lo que se transfiere al proveedor |

Ese **total a pagar** es el que usan **todos** los caminos por los que se paga la
planilla: la pestaña **Pagos** de la propia compra, **Cuentas por Pagar**, el
módulo de **Egresos** y el **pago automático** configurado en la ficha del
proveedor. Así la planilla se salda por su valor real y no queda un descuadre de
centavos cada mes. El **subtotal, el IVA y el total** que se declaran al SRI (y
que alimentan el ATS y la declaración de IVA) no cambian: los valores de terceros
nunca se suman ahí.

En la pestaña **Pagos** de la compra, cuando la factura trae estos rubros aparece
la tarjeta **Valores de Terceros** junto a las de retenciones y notas de crédito,
y el **saldo pendiente** ya los incluye. Si la tarjeta no aparece, esa factura no
trae valores de terceros.

El detalle de cada rubro queda en la pestaña **Info Adicional** de la compra, tal
como lo envió el proveedor, y se imprime en el PDF. El **nombre** de cada campo
admite hasta **255 caracteres** (el valor no tiene tope); si un XML trae un
nombre más largo, se recorta a 255 en vez de rechazar la compra.

El reconocimiento es automático y no depende de la distribuidora: se detectan los
campos cuyo nombre menciona *bomberos*, *basura*, *recolección* o *terceros* y
cuyo valor es un número. En una compra registrada a mano se consigue lo mismo
agregando el rubro en la pestaña Info Adicional con uno de esos nombres.

## Hoteles y similares: otros rubros de terceros dentro del total

Algunas facturas electrónicas traen, además de la propina, **otros rubros que el
emisor cobra por cuenta de terceros y que sí están dentro del total**: el caso
típico es la **tasa de pernoctación** (tasa turística) de un hotel. El SRI tiene
un bloque propio para eso en el XML de la factura (`otrosRubrosTerceros`), y el
total del comprobante lo incluye. Ejemplo real:

| Línea | Valor |
|---|---|
| Subtotal sin impuestos | 138.06 |
| IVA 15 % | 20.71 |
| (+) Propina | 13.50 |
| (+) Otros rubros de terceros — *Tasa de pernoctación* | 2.50 |
| **TOTAL** | **174.77** |

Al cargar la factura desde **Descargas SRI** el sistema lee ese bloque y lo
muestra como una fila **(+) Otros rubros de terceros** justo antes del TOTAL,
con el detalle de cada rubro (concepto y valor) al pasar el cursor por el ícono
de información. La fila solo aparece cuando la factura lo trae y **no se edita**:
viene del XML autorizado. También se imprime en el PDF de la compra, una fila por
rubro con su concepto, y en el Excel del documento.

Qué cambia con esto:

- La columna **IVA del listado** y de las exportaciones ya no incluye ese valor
  (antes salía inflada, porque el IVA se deducía como total menos subtotal menos
  propina).
- El **asiento contable cuadra solo**: el rubro se contabiliza en la **misma
  cuenta de gasto de la compra** (la del concepto *Subtotal factura de compras*,
  o la que corresponda por proveedor o por ítem). No hay que configurar ninguna
  cuenta nueva ni registrar el asiento a mano.
- Si se **edita el detalle** de una compra electrónica, el total recalculado
  conserva el rubro; antes se perdía.
- **Cuentas por Pagar**, el **ATS** y la **declaración de IVA** no cambian: el
  saldo ya era el total completo y el rubro nunca fue base de impuestos.

No confundir con los **valores de terceros de las planillas** de la sección
anterior: aquellos quedan **fuera** del total de la factura y se muestran
**debajo** del TOTAL; estos están **dentro** y van **antes** del TOTAL.

Las compras cargadas **antes** de esta versión que traían el bloque quedaron sin
el valor: la actualización de base de datos
(`database/migrations/20261009_compras_otros_rubros_terceros.sql`) incluye un
backfill comentado que lo recupera del XML guardado.

## Reasignar la compra a otro establecimiento del mismo RUC

Cuando el RUC tiene **más de un establecimiento** (en esta empresa o en otras
empresas registradas con el mismo RUC), al abrir una compra guardada aparece:

- Un **aviso azul** bajo la barra de botones que dice en qué establecimiento está
  la compra, cuántos establecimientos tiene el RUC y que las **reasignaciones
  masivas** se hacen en **Documentos › Reasignar establecimientos**.
- El botón **Reasignar establecimiento** (ícono de tienda), junto al botón Excel.

Al presionarlo se elige el **establecimiento destino** (agrupado por empresa si
el RUC tiene varias) y se confirma. El número del comprobante no cambia; solo a
qué establecimiento queda atribuida la compra. Si el destino es de **otra
empresa** del mismo RUC, la compra pasa a esa empresa y deja de verse en el
listado de esta.

- Si la compra tiene **asiento contable, pagos o inventario**, el sistema lo
  avisa y pide marcar *Sí, anular y reasignar*: se anulan y hay que volver a
  generarlos en el destino.
- Si tiene una **retención emitida**, no se puede reasignar: primero anule la
  retención desde su módulo.
- Una **nota de crédito de compra atada a la factura que modifica** (su
  *documento modificado* es una factura vigente del mismo proveedor) no se puede
  reasignar: no aparece el botón y el aviso explica el motivo, porque la nota
  descuenta del saldo de esa factura.
- Las notas de crédito y de débito de compra se abren en esta misma ventana, así
  que el aviso y el botón también aparecen en ellas (con su nombre).
- El botón también está disponible en compras migradas o de solo lectura.
- Requiere permiso de **modificar** en Compras y en **Documentos › Reasignar
  establecimientos**. Sin ese permiso solo se ve el aviso.

Para mover muchas compras a la vez (por fechas o por establecimiento de origen)
use el módulo [Reasignar establecimiento](reasignar-establecimiento).

## Al abrir una compra

La ventana de la compra se abre **siempre en la pestaña «Detalle de Compra»** (y,
abajo, en *Info Adicional*), aunque la última vez se haya cerrado en Pagos,
Retenciones, Inventario, Asiento contable u otra. Así se ven de inmediato los
datos de la compra que se acaba de abrir; las demás pestañas cargan su
información al entrar en ellas. Si abre dos compras seguidas muy rápido, se
muestra siempre la última que eligió.

En el **detalle de ítems**, igual que en Factura de Venta, la descripción de cada
línea se muestra en dos filas (con desplazamiento si es más larga) y el código
se ensancha hasta verse completo; si la tabla no cabe, aparece una barra de
desplazamiento horizontal. La descripción se guarda en una sola línea: Enter no
inserta saltos.

### Datos del proveedor bajo el buscador

Al elegir el proveedor (y al abrir una compra ya guardada) aparece debajo, en una
sola línea, su **identificación** con el tipo (*Ruc*, *Cedula*…), la
**dirección**, el **teléfono** y el **correo**. Es la misma línea que muestra el
cliente en Facturas de Venta.

- La línea ocupa siempre **un solo renglón**. Si la dirección o el correo son
  largos, se recortan con puntos suspensivos (**…**); al dejar el puntero encima
  se ve el texto completo. En el celular, la línea baja a más renglones y se
  muestra todo.
- Si el proveedor tiene **varios correos**, se muestra el primero y cuántos más
  hay (*+2*); la lista completa sale al dejar el puntero encima.
- A la derecha está **Editar**, que abre la **ficha del proveedor** encima de la
  compra. Al guardar la ficha, la línea (y el nombre, si cambió) se actualizan
  solos; el resto de la compra no se toca. Cierre la ficha para seguir con la
  compra.
- **Editar** solo aparece si usted tiene permiso de **modificar** en el módulo
  Proveedores. Está disponible también en compras electrónicas, porque cambia la
  ficha del proveedor, no el comprobante.
- La ficha que se edita es la del proveedor **para toda la empresa**, no solo
  para esta compra.

### Columna Adicional de cada ítem

Junto a la descripción está la columna **Adicional**, igual que en Factura de
Venta: un dato extra de la línea (lote, serie, placa, período, etc.), hasta 300
caracteres. Se ve igual que la descripción: en dos filas y, si es más largo, con
desplazamiento dentro de la celda; se guarda en una sola línea.

- En una compra **electrónica**, se llena sola con lo que el proveedor puso en el
  XML de cada ítem (*detalles adicionales*), tanto al cargar el XML como al
  descargar los comprobantes del SRI. Si el ítem trae varios, se guardan juntos
  como `Nombre: valor | Nombre: valor`. Como el resto del detalle del XML, no se
  edita.
- En una compra **manual**, se escribe a mano en cada línea.

En el **PDF** de la compra aparece la columna **Det. Adicional** solo cuando algún
ítem tiene información.

El detalle del PDF sigue el mismo diseño que el PDF de la factura: la descripción y
el detalle adicional salen completos en varias líneas; el código y las cifras salen
en una sola línea (si son muy largos, con letra más estrecha, sin partirse), y la
descripción se queda con todo el ancho que ellos no usan. Cada fila mide lo que
ocupa su texto, sin espacios en blanco de sobra. Si la empresa usa una plantilla
de PDF personalizada, rige el diseño de esa plantilla.

Las compras electrónicas registradas **antes** de esta columna no la traen, pero
el dato está en su XML guardado. El administrador del sistema lo recupera con
`database/2026-10-29_compras_detalle_info_adicional_desde_xml.sql`: primero en
vista previa (no cambia nada, lista qué compras se actualizarían) y luego
aplicándolo. Solo llena líneas que tienen el adicional vacío y omite, con aviso,
las compras cuyas líneas ya no coinciden con el XML (se agregaron o quitaron
líneas, o cambió la cantidad o el precio).

### Los totales son los del comprobante

En una compra cargada desde el XML del SRI, el subtotal, el descuento, el IVA y
el total que se ven en la ventana son **los que declaró el proveedor en el
comprobante**, los mismos del listado y del PDF. El sistema no los vuelve a
calcular a partir de las líneas: en facturas con descuento o con precios de
varios decimales, la suma de las líneas puede diferir por un centavo del total
declarado, y lo que manda es el XML.

Lo mismo aplica al guardar: abrir una compra electrónica y pulsar **Guardar**
(por ejemplo para vincular productos o cambiar el sustento tributario) conserva
exactamente los valores del XML. Solo en una compra **manual**, donde las líneas sí
se editan, los totales se recalculan a partir de lo que se escribe, redondeando
cada línea a dos decimales.

## Documentos del módulo

Desde la compra guardada se puede generar el **PDF** del documento, exportarlo a
**Excel** y consultar su **XML**. Los botones están en la barra de acciones al
inicio del formulario (solo visibles si la compra es un comprobante electrónico
con XML guardado).

## Buscar y filtrar el listado

Arriba de la tabla hay un solo grupo: el botón del **embudo**, el cuadro de
búsqueda y los botones de columnas, PDF y Excel.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en el N° de comprobante, el secuencial, la
fecha, el proveedor, el subtotal, el IVA, el total y el **saldo**; además, en las
observaciones y en el documento modificado de las notas de crédito. Puede
escribir varias palabras en cualquier orden y no importan mayúsculas ni tildes.
Para limpiar, borre el texto o pulse Escape en el cuadro. Mientras busca,
aparece un **círculo girando** al final del cuadro y la tabla se ve atenuada.

**Lo que NO entra en la búsqueda libre, y dónde buscarlo.** Para que el cuadro
devuelva solo compras donde se vea por qué coinciden, estos datos se consultan
en la ventana de filtros (botón del embudo):

| Dato | Dónde se busca |
|------|----------------|
| N° de autorización | Pestaña *Compra* → **N° autorización** |
| RUC / cédula del proveedor | Pestaña *Compra* → **RUC / cédula** |
| Usuario que registró | Pestaña *Compra* → **Usuario que registró** |
| Productos comprados (código y descripción) | Pestaña *Búsqueda por detalle* |
| Tipo, Sustento, Pago, Estado | Pestaña *Compra* |

El número de autorización de un comprobante electrónico son 49 dígitos que
llevan dentro la fecha, el RUC y el número del documento, así que al escribir un
número de factura en el cuadro aparecían compras ajenas cuya autorización
contenía por casualidad esa secuencia. Ahora ese número solo encuentra la compra
que realmente lo tiene.

**Montos y fechas.** Las fechas y los montos solo se comparan cuando lo escrito
tiene números. El **saldo** se busca cuando se escribe un monto con decimales
(`34.78` o `34,78`, con punto o con coma): calcularlo es lo más costoso de la
búsqueda y así escribir un nombre o un producto responde mucho más rápido. Para
buscar compras con un saldo aproximado, use el rango *Saldo pendiente* de la
ventana de filtros.

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios,
en dos pestañas. Llene los que necesite y pulse **Aplicar**; nada se aplica
hasta ese momento. La ventana solo se cierra con la X, Cancelar, Aplicar o
Limpiar filtros.

**Pestaña Compra** (datos de la cabecera):

| Bloque | Filtros |
|--------|---------|
| Documento | Fecha de emisión (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), fecha de registro, estado, estado de pago (pendiente / abonada / pagada), tipo de comprobante, tipo de registro (electrónico, física o migrado), serie del proveedor, N° comprobante, secuencial, N° autorización, sustento tributario, deducible (declaración de IVA o gasto personal), documento modificado, con o sin asiento contable, con o sin orden de compra, con o sin retención, parte relacionada |
| Valores | Total, subtotal, IVA, descuento, saldo pendiente y valor retenido (cada uno con mínimo y máximo) |
| Proveedor | Proveedor, RUC / cédula, usuario que registró, observaciones |

Los selectores *Tipo de comprobante* y *Sustento tributario* listan solo lo que
la empresa ya usó. El *estado de pago* y el *saldo pendiente* se calculan con la
misma regla que las columnas Pago y Saldo: pagos de Egresos, notas de crédito y
retenciones; las notas de crédito cuentan siempre como pagadas.

**Pestaña Búsqueda por detalle** (lo que hay dentro de la compra). Es un único cuadro,
**Buscar libremente dentro de las compras**: escriba un producto, un código,
una forma de pago SRI, un plazo, un dato de la información adicional o un
comprobante de reembolso de terceros, y aparece la lista de **cada línea que
coincide** con la compra a la que pertenece (número, fecha, proveedor y estado).
Un clic en la fila deja el listado mostrando solo esa compra; el ícono de la
derecha la abre directamente. Por ejemplo, *extra* lista todas las compras
donde aparece ese producto.

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**. La **×** quita solo ese filtro, y con el cuadro vacío la tecla
**Retroceso** quita el último. El aviso *N pendientes de aprobación* del título
también aplica su filtro como etiqueta, que se puede quitar igual.

## Ordenar el listado

Pulse el título de una columna para ordenar por ella y vuelva a pulsarlo para
invertir el sentido. De fábrica el listado muestra **lo más reciente primero**.

Puede **encadenar hasta tres columnas**: mantenga presionada la tecla **Shift**
(⇧) y pulse el título de la segunda. Usos típicos en compras:

| Para ver… | Ordene así |
|-----------|-----------|
| Todo lo comprado a cada proveedor, en orden de fecha | *Proveedor*, luego Shift+clic en *Fecha* |
| Las compras más altas dentro de cada tipo de comprobante | *Tipo*, luego Shift+clic en *Total* |
| El detalle de un proveedor por número de comprobante | *Proveedor*, luego Shift+clic en *N° Comprobante* |

El número pequeño junto a cada flecha indica qué columna manda (`1`) y cuál
desempata (`2`). Un tercer Shift+clic sobre la misma columna la saca del orden, y
un clic normal en cualquier encabezado vuelve a dejar una sola.

El orden se guarda para usted. Detalles en *Cómo ordenar los listados*.

## Exportar el listado

Los botones **Excel** y **PDF** de la parte superior del listado exportan las
compras que coinciden con el buscador y el orden aplicados en ese momento (no
solo la página visible), incluido el orden por varias columnas.

## Pestaña Asiento contable

La pestaña muestra el asiento que la compra generó en contabilidad y permite
corregirlo sin salir del modal.

- **Solo se ve** si el usuario tiene permiso de ver *Contabilidad → Asientos
  Contables*; **solo se edita** si además puede modificar ese módulo.
- Mientras la compra no tenga asiento, la pestaña muestra la **vista previa** de
  lo que armarán las reglas contables; no hay nada que guardar todavía.
- Al pulsar **Guardar asiento** se comprueba que el Debe sea igual al Haber, que
  todas las líneas tengan cuenta y que **la cuenta por pagar del asiento siga
  coincidiendo con el total de la compra**. Si hay diferencia, se avisa y usted
  decide si guardar igual; si falta la línea de la cuenta por pagar, no se puede
  guardar.
- Cada línea tiene las columnas **Centro de costo** y **Proyecto** (se ven
  si la empresa tiene alguno registrado). Así, dos facturas del mismo
  proveedor y con la misma cuenta pueden ir a proyectos o centros distintos:
  abra la compra, cambie el centro o proyecto de la línea y pulse **Guardar
  asiento**. Al elegir otra cuenta en una línea se propone el centro o
  proyecto de su periodo (Plan de Cuentas), solo si la línea está vacía.
- Un asiento corregido a mano **ya no se regenera** al volver a guardar la
  compra. El botón **Restaurar automático** descarta la corrección y lo vuelve a
  armar desde la configuración contable.

El detalle completo está en el manual de [Asientos contables](modulos/asientos-contables).

### Comprobante electrónico que no cuadra: asiento a mano

Algunos proveedores emiten comprobantes cuyo **importe total no es subtotal +
IVA + ICE + propina**, y el SRI los autoriza igual. Dos casos reales:

- Una medicina prepagada suma al total el aporte *Seguro Campesino 0.5%*, que
  solo aparece en la información adicional, no como impuesto.
- Un banco declara en la cabecera un IVA distinto del que suman sus líneas.

El sistema guarda la compra **tal como viene en el XML**, sin corregirla. Pero
el asiento automático no puede cuadrar, y *Generar contabilidad* la reporta como
"no cuadran aunque las cuentas estén configuradas".

En ese caso, al abrir la compra, la pestaña **Asiento contable** deja registrar
el asiento a mano:

1. Muestra las líneas que el sistema sí pudo calcular (gasto o inventario, IVA y
   cuenta por pagar) y cuánto falta, y si falta al Debe o al Haber.
2. Agregue la línea de la diferencia con la cuenta que corresponda, por ejemplo
   el gasto del aporte o el Ajuste por redondeo.
3. Pulse **Guardar asiento**. Se aplican las mismas comprobaciones de siempre:
   Debe igual a Haber, todas las líneas con cuenta y la cuenta por pagar igual
   al total de la compra.

El asiento queda enlazado a la compra, así que *Generar contabilidad* deja de
reportarla. Queda además marcado como editado a mano, por lo que el sistema no lo
vuelve a armar, y el registro queda en la auditoría.

Solo se ofrece cuando se cumplen todas estas condiciones:

- La compra es **electrónica**. Una compra física se corrige editando sus totales.
- No está anulada, pendiente de aprobación ni rechazada.
- Si es migrada, el sistema anterior no trajo su asiento.
- Todavía no tiene asiento.
- **Todas las cuentas están configuradas**. Si el asiento falla porque falta una
  cuenta, hay que configurarla en *Configuración contable*.
- El usuario puede modificar Compras y modificar *Contabilidad → Asientos
  Contables*.

## Permisos

Con **acceso total** se ven las compras de toda la empresa; sin él, cada usuario
ve solo las que registró.

La pestaña **Asiento contable** no se rige por los permisos de Compras sino por
los de *Contabilidad → Asientos Contables* (ver la sección anterior).

Pestaña **Documento** (foto o PDF): verla requiere el permiso de **ver**;
adjuntar, el de **crear** o **modificar**; quitar un archivo, el de
**modificar**. Sin acceso total, solo en las compras que registró el usuario.

## Registrar un pago desde la compra (pestaña Pagos)

En la pestaña **Pagos** de la compra se registran pagos totales o parciales
(abonos); el sistema genera el **Egreso** correspondiente.

- La primera vez que abre la pestaña, el **Monto** trae el saldo pendiente.
  Puede cambiarlo para registrar un abono.
- La **Fecha Emisión** es la fecha con la que se genera el egreso. Los botones
  **Hoy** y **Documento**, sobre el campo, la ponen en la fecha de hoy o en la
  fecha de emisión de la compra; también puede escribir otra. El sistema
  **recuerda su elección** y la próxima vez el campo ya viene así.
- Al pulsar **Registrar Pago y Generar Egreso** (o Enter en el formulario) el
  sistema pide **confirmar el monto y la forma de pago**. Si ese pago cubre todo el
  saldo, el aviso lo indica.
- Después de cada pago el **Monto queda vacío**: el siguiente abono hay que
  escribirlo, para que un clic o Enter de más no pague el resto con la misma forma
  de pago.
- Las **observaciones** del egreso se arman solas con el mismo texto que el módulo
  Egresos, por ejemplo *Pago factura de compra 42869; Pagado con BANCO PICHINCHA
  $500.00 (cheque #45)*, y se actualizan al cambiar el monto, la forma de pago o la
  referencia. Si escribe su propio texto, se respeta.

### Pagar las demás compras del proveedor con la misma forma de pago

Después de registrar el pago, si el mismo proveedor tiene **más compras con saldo
pendiente**, el sistema pregunta: *"Hay más compras pendientes de pago… ¿Desea
generar los pagos con esta misma forma de pago?"* y muestra la lista con el
documento, la fecha y el saldo de cada una.

- **No, solo este**: no pasa nada más; el pago que acaba de registrar ya quedó.
- **Sí, generar pagos**: se genera **un egreso por cada compra**, por su **saldo
  completo**, con la misma serie, fecha, concepto, forma de pago y operación
  bancaria del pago recién registrado.

Qué compras entran: las del mismo proveedor con saldo mayor a cero, ya
descontadas retenciones, notas de crédito y abonos anteriores (también las
pagadas en parte). No entran las anuladas, las rechazadas ni las **pendientes de
aprobación**. Un usuario sin *Acceso total* solo ve y paga las compras que él
registró.

- **Fecha de los egresos**: si pagó con **Hoy** o con una fecha escrita, todos
  llevan esa fecha. Si pagó con **Documento**, cada egreso lleva la fecha de
  emisión de **su propia compra**; una compra cuya fecha cae en un periodo
  cerrado no se paga y aparece en la lista de las que fallaron.
- Con **cheque**, cada egreso lleva el siguiente número de cheque y la fecha de
  cobro indicada en el formulario.
- Con **transferencia, depósito o débito**, todos los egresos llevan el mismo
  número de referencia que escribió.
- Si alguna compra no se puede pagar, las demás sí se pagan y al final se indica
  cuáles fallaron y por qué.

No usa la configuración de la pestaña *Pagos* del proveedor ni su rango de
monto: eso es solo para *Generar pagos pendientes* del módulo Proveedores.

## ¿De dónde sale cada valor del asiento?

En la pestaña **Asiento contable** cada línea es una cuenta con la suma de todo lo que
la compra lleva a esa cuenta (por ejemplo, *Proveedores 84,10* junta todas las líneas
del comprobante). El ícono **ⓘ** junto al nombre de la cuenta abre una ventana con las **líneas
de la compra** que forman ese valor y el total:

- **Cuenta por pagar**: subtotal + IVA + ICE de cada línea.
- **Gasto** o **Inventario**: el subtotal de cada línea (las de productos inventariables
  van a Inventario; el resto, a Gasto).
- **IVA en compras**: el IVA de cada línea, por tarifa.

Lo que no corresponde a una línea (otros rubros de terceros del comprobante, propina,
centavos de redondeo) aparece aparte. Se calcula con la configuración contable actual:
si el asiento se editó o registró a mano, o las cuentas cambiaron después de generarlo,
la ventana avisa que la suma no coincide. En una compra cuyo comprobante no cuadra (asiento
registrado a mano) no hay desglose automático.

## Errores frecuentes

- **"… el máximo permitido es 3.650 días (10 años)"**: el plazo escrito es demasiado
  grande (suele ser un teléfono o una fecha escrita en ese campo). Corrija el valor. Ver
  [Límite del plazo de crédito](../conceptos/plazo-credito.md).
- **"Ya existe una compra registrada con ese número de comprobante para este
  proveedor"**: está duplicando. Búsquela en el listado.
- **"El ítem debe estar vinculado a un producto del catálogo"**: falta vincular
  esa línea antes de procesar la entrada al inventario.
- **"… solo se aceptan fotos (JPG, PNG, WEBP) o PDF"** / **"… no es un PDF
  válido"** (pestaña Documento): el archivo no es una foto ni un PDF real (por
  ejemplo, un Word renombrado). Expórtelo a PDF o tome una foto.
- **"… supera el máximo de 10 MB"**: escanee el PDF con menor resolución o
  divídalo en partes.
- **"No se puede eliminar la compra porque tiene una retención asociada"**:
  elimine primero la retención.
- **"El comprobante no tiene XML"** o **"El XML no tiene un formato válido del
  SRI"**: el archivo no es un comprobante electrónico válido; regístrela a mano.
- **El stock no subió tras registrar la compra**: registrar no es lo mismo que
  procesar la entrada. Compruebe además que el producto sea inventariable.
- **"La compra está pendiente de aprobación"** al pagar o al procesar el
  inventario: la empresa exige aprobar las compras. Un aprobador debe autorizarla
  primero (por el correo o desde el listado).
- **"No puede aprobar una compra que usted mismo registró"**: la autorización
  tiene que darla otra persona. Es intencional.
- **Aprobé una factura del SRI y no se generó el pago**: el aviso al aprobar
  dice por qué (proveedor sin pago automático o con retenciones configuradas,
  saldo fuera del rango, ya tenía pago, sin saldo o un error como un período
  cerrado). Páguela desde la pestaña *Pagos* o con *Generar pagos pendientes* del
  proveedor.
- **La compra no generó asiento contable**: si está pendiente de aprobación, el
  asiento se genera al aprobarla, no al registrarla.
- **"Algunos asientos de Facturas de Compra no cuadran aunque las cuentas estén
  configuradas"** al generar la contabilidad: el importe total del comprobante
  no es subtotal + IVA. No es un error de carga: la compra está tal como vino del
  SRI. Si es electrónica, registre el asiento a mano desde la pestaña *Asiento
  contable* (ver *Comprobante electrónico que no cuadra*). Si es física, corrija
  sus totales.
- **"No se puede registrar el asiento: la fecha ... corresponde a un período
  contable cerrado"** al eliminar: la eliminación anula el asiento, y eso no se
  puede hacer en un período cerrado. Reabra el período.
- **La compra no se guardaba y el error no decía por qué** con un campo de *Info
  Adicional* cuyo nombre era muy largo (más de 255 caracteres, típico de un XML
  con un campo mal armado): hasta la versión 2.18 ese solo campo hacía fallar el
  registro entero. Ahora el nombre se recorta a 255 y la compra se guarda.

## Aprobación de compras

Si la empresa lo configura en el módulo **Aprobaciones**, una compra registrada
a mano queda **pendiente de aprobación** en lugar de quedar registrada de una
vez. Mientras esté pendiente:

- **no se puede pagar** (no se le registra el egreso),
- **no se puede procesar su inventario** (no mueve stock),
- **no se genera su asiento contable**.

Los aprobadores reciben un correo con un enlace para aprobar o rechazar sin
iniciar sesión, y también pueden hacerlo abriendo la compra desde el listado
(botones *Aprobar* y *Rechazar* arriba del modal). Al aprobarla pasa a
**Registrado** y recién entonces se genera su asiento y se habilitan el pago y
el inventario. Si la rechazan, la compra **no se elimina**: queda como
*Rechazada* con el motivo, para que haya rastro de que el documento llegó y se
decidió no aceptarlo.

Quien registra la compra **no puede aprobarla** (salvo un superadministrador):
la autorización tiene que venir de otra persona. En el buscador, el filtro
rápido *Pend. aprobación* deja el listado solo con las que esperan decisión, y
el título del módulo muestra cuántas hay.

Dos cosas que conviene tener claras:

- La aprobación aplica **a toda compra nueva**, tanto la que se captura a mano
  como la que entra por la **descarga del SRI**. Cuando se registra un lote de
  comprobantes, los aprobadores reciben **un solo correo** con la lista de todas
  las que quedaron pendientes, no uno por documento. Además, una factura del SRI
  que quede pendiente **no genera su pago automático al descargarse**: si el
  proveedor lo tiene configurado, el egreso se genera **al aprobarla** (ver
  *Pago automático al aprobar*).
- Quedan fuera los **documentos históricos**: las compras que vienen de una
  migración o de una importación de datos antiguos entran como registradas. Son
  operaciones que ya ocurrieron; ponerlas a esperar aprobación las dejaría sin
  asiento y sin poder pagarse.
- Si en Aprobaciones se configuró un **monto mínimo**, las compras por debajo de
  ese valor se registran directamente, sin pedir autorización.

### Pago automático al aprobar

Al aprobar una **factura descargada del SRI**, el sistema genera el pago que
habría hecho al descargarla si la aprobación no la hubiera detenido. Aplica lo
mismo desde el modal que desde el enlace del correo, y usa la configuración de
pago automático del proveedor (ver *Proveedores → Pago automático de las
compras*):

- Se paga el **saldo** de la factura en el momento de aprobarla: si mientras
  esperaba llegó una nota de crédito, se descuenta.
- El egreso lleva la **fecha de la factura**, igual que en la descarga.
- **No se genera** si el proveedor no tiene pago automático, tiene retenciones
  configuradas, el saldo queda fuera de su rango de monto, la factura ya tiene
  un pago o no le queda saldo. Al aprobar aparece el motivo.
- Si el pago falla (por ejemplo, un período contable cerrado), la compra **queda
  aprobada igual** y el aviso lo indica; se paga a mano o con *Generar pagos
  pendientes* del proveedor.
- Las compras **registradas a mano** y las **liquidaciones de compra** no
  generan pago automático al aprobarlas, igual que no lo generan al registrarse.

Mientras la compra está pendiente, *Generar pagos pendientes* del proveedor
tampoco la incluye. Si dos aprobadores la aprueban a la vez, solo una de las
aprobaciones pasa, así que no se paga dos veces.

## Historial de cambios

- **2.63** (24-12-2026) — Corregido: en una compra nueva hecha a mano, la pestaña **Inventario** proponía cantidad 1 y costo 0 hasta reabrir la compra. Ahora toma la cantidad y el precio de la línea, salvo que usted escriba otros en esa pestaña.
- **2.62** (22-12-2026) — PDF: el código de barras de la clave de acceso queda centrado dentro de su recuadro; antes se salía por los lados.
- **2.61** — Una **compra migrada sin asiento** (el sistema anterior no lo traía) ya puede registrar su asiento a mano en la pestaña *Asiento contable* cuando el comprobante no cuadra; antes quedaba sin salida. El aviso del modal ahora dice si la compra migrada tiene asiento o no.
- **2.60** — **PDF** de la compra: el detalle sigue el diseño del PDF de la factura. El código y las cifras toman el ancho que necesitan, la **descripción** se queda con el resto (antes quedaba angosta) y cada fila mide lo que ocupa su texto, sin espacios en blanco de sobra. Descripción y detalle adicional salen completos y centrados.
- **2.59** — En una **compra migrada** (de solo lectura) la pestaña **Asiento contable** ya se puede editar y guardar si el período contable está abierto. Ver *Corregir el asiento de una compra migrada*.
- **2.58** — Empresas **Persona Natural no obligada a llevar contabilidad**: el **N° de autorización** ahora se ve en la ventana de la compra, en la misma fila que *Tipo Registro*, *Deducible* y *Rubro gasto personal* (antes estaba oculto y no se podía consultar la autorización de una compra electrónica). Sigue siendo opcional. Ver *Sustento tributario y datos de autorización*.
- **2.57** — Nueva pestaña **Documento** en la compra: adjuntar la **foto** o el **PDF** del documento físico de las compras registradas a mano (también con la cámara del celular y antes de guardar una compra nueva). Es opcional pero sugerido: al crear una compra manual sin documento el sistema ofrece adjuntarlo y la pestaña muestra «!». Ver *Adjuntar la foto o el PDF del documento físico*. Requiere `database/2026-12-06_compras_adjuntos.sql`.
- **2.56** — Una **nota de crédito de compra atada a la factura que modifica** ya no se puede pasar a otro establecimiento (ni desde su ventana ni en *Documentos › Reasignar establecimientos*). Ver *Reasignar la compra a otro establecimiento del mismo RUC*.
- **2.55** — Ventana de la compra: si el RUC tiene varios establecimientos, un **aviso** lo indica (y remite a *Documentos › Reasignar establecimientos* para las reasignaciones masivas) y el botón **Reasignar establecimiento** mueve la compra abierta a otro establecimiento del mismo RUC. Ver *Reasignar la compra a otro establecimiento del mismo RUC*.
- **2.54** — Pestaña **Pagos**: después de registrar un pago, si el proveedor tiene más compras con saldo, el sistema ofrece **pagarlas con la misma forma de pago** (un egreso por compra). Ver *Pagar las demás compras del proveedor con la misma forma de pago*. Además, botones **Hoy / Documento** para elegir la fecha del egreso, recordados por usuario.
- **2.53** — En la pestaña **Asiento contable**, el ícono **ⓘ** de cada línea muestra **de qué líneas de la compra sale ese valor** (cuenta por pagar, gasto, inventario, IVA). Ver *¿De dónde sale cada valor del asiento?*.
- **2.52** — La pestaña de Descargas SRI donde quedan los comprobantes eliminados (antes *Documentos para no descargar*) ahora se llama **Claves a no registrar**; los avisos al eliminar usan el nombre nuevo.
- **2.51** — **Facturas de reembolso recibidas**: el sustento tributario ya no se fuerza ni se bloquea en *08*. Ese código es del intermediario que pide el reembolso; la factura recibida lleva el sustento normal de la compra (normalmente 01) y el ATS la reporta como comprobante tipo 41. Las que quedaron con 08 se corrigen eligiendo el sustento en la compra.
- **2.50** — Pestaña **ATS**, *Pago al exterior*: nuevo campo **Concepto de Renta si no hay retención** (códigos 500 a 525) para las compras al exterior sin retención, que el anexo reporta al 0 % en lugar del 332 que el SRI rechaza. Con convenio de doble tributación **SI**, *Sujeto a retención según norma legal* ya no se pide y sale como "NA". Requiere `database/2026-11-16_pago_exterior_concepto_renta.sql` para guardar el concepto.
- **2.49** — El aviso al eliminar un comprobante electrónico también aplica, con su propio título, a las **notas de crédito y de débito de compra**: se puede dejar la nota en *Documentos para no descargar* (anulada en el SRI o registrada en otro establecimiento). El mensaje final dice *Nota de crédito eliminada* o *Nota de débito eliminada* según el documento.
- **2.48** — Al **eliminar un comprobante electrónico** se pregunta el motivo: *anulado en el SRI o emitido por error* (no se vuelve a descargar en ningún establecimiento), *lo voy a registrar en otro establecimiento* (no se vuelve a descargar solo en este) o *solo eliminar*. Las dos primeras lo agregan a *Documentos para no descargar* de Descargas SRI. Requiere `database/2026-11-15_documentos_ignorados_sri_alcance.sql`. Ver *Eliminar un comprobante electrónico: que no se vuelva a descargar*.
- **2.47** — Bajo el buscador del proveedor aparece una **línea con sus datos** (identificación, dirección, teléfono y correo), como la del cliente en Facturas de Venta, con el enlace **Editar** que abre la ficha del proveedor sin salir de la compra. La dirección y el correo largos se recortan con «…» y se ven completos al dejar el puntero encima. Ver *Datos del proveedor bajo el buscador*.
- **2.46** — Nueva pestaña **Información** en la ventana de la compra (solo niveles 2 y 3, solo lectura): quién la creó y modificó, con fecha y hora, sus acciones registradas y los movimientos de inventario que generó. Ver la guía *Pestaña Información*.
- **2.45** — Pestaña **Pagos**: registrar un pago pide **confirmar monto y forma de pago** (también al pulsar Enter), el monto queda vacío después de cada pago y las **observaciones** usan el mismo formato que Egresos (*Pago factura de compra 42869; Pagado con …*). Antes decían *Pago de Compra #…*.
- **2.44** — Los **días de crédito** de una compra manual admiten como máximo **3.650 días (10 años)**. En la compra electrónica, un plazo mayor que venga en el XML del proveedor se guarda en el tope, sin rechazar el comprobante (el XML se conserva intacto). Ver [Límite del plazo de crédito](../conceptos/plazo-credito.md).
- **2.43** — En el **PDF** de la compra, la cantidad, el precio unitario, el descuento y el precio total de cada ítem se imprimen **tal cual vienen en el XML del proveedor** (p. ej. `12.251000` o `7.739130`), sin la configuración de decimales de facturación de la empresa, que es solo para los documentos que ella emite. Antes se redondeaban (a 2 decimales en la práctica). Aplica también a las plantillas de PDF personalizadas de compras.
- **2.42** — El detalle de ítems tiene el mismo diseño que el de **Facturas de Venta**: filas compactas con campos sin borde, la papelera aparece al pasar sobre la línea, la **Descripción** y el **Adicional** crecen en alto con su texto, y las columnas **Código**, **Descripción** y **Adicional** se ensanchan arrastrando el borde del encabezado (doble clic: se ajustan al texto más largo; el ancho se guarda por usuario). La casilla **Cant.** se ensancha con la cantidad escrita para que se vea completa.
- **2.41** — **Emitir Retención** carga como sugeridos los conceptos de retención (renta e IVA) asignados al proveedor, con la base de la compra.
- **2.40** — Nueva columna **Adicional** en el detalle de ítems: se toma del XML del proveedor (también en las descargas del SRI) o se escribe a mano en las compras manuales, y sale en el PDF como *Det. Adicional* cuando hay información. Requiere `database/2026-10-29_compras_detalle_info_adicional.sql`; las compras ya registradas se completan desde su XML con `database/2026-10-29_compras_detalle_info_adicional_desde_xml.sql`.
- **2.39** — En el asiento de la compra, la línea del IVA se rotula **IVA en compras** (antes *IVA crédito tributario*).
- **2.38** — La pestaña **Asiento contable** tiene las columnas **Centro de costo** y **Proyecto** por línea: se puede asignar a cada compra un centro o proyecto distinto del que la cuenta tiene por periodo.
- **2.37** — El **detalle de ítems** se ve como en Factura de Venta: la descripción ocupa dos filas y el código se ensancha a su contenido, así se leen completos.
- **2.36** — **Procesar** el envío a inventario registra una sola vez: un reintento tras «Error de conexión» ya no vuelve a ingresar la mercadería.
- **2.35** — **Notas de crédito de compra**: la pestaña Inventario ahora **resta**
  del inventario los productos de la nota (botón *Procesar Salidas*, salida en el
  kardex con origen *Nota de crédito de compra*), validando el stock de la bodega.
  Antes registraba entradas por error.
- **2.34** — La opción **Gasto personal** de *Deducible* solo aparece en empresas
  de Persona Natural (obligada o no a llevar contabilidad); en las demás el
  servidor también la rechaza. Una compra cuyo comprobante se emitió a la
  **cédula** del dueño (no al RUC) queda fija como *Gasto personal*.
- **2.33** — En las compras de solo lectura (migradas electrónicas o de período
  cerrado) desaparecen los botones ✓ junto a *Sustento Tributario* y *Deducible*
  y los mensajes debajo de esos campos: *Sustento*, *Deducible* y *Rubro* se
  guardan juntos con el botón **Actualizar** del pie del modal.
- **2.32** — Las facturas con **otros rubros de terceros dentro del total** (bloque
  `otrosRubrosTerceros` del XML del SRI; p. ej. la *tasa de pernoctación* de un
  hotel) ya se registran completas: fila **(+) Otros rubros de terceros** antes del
  TOTAL en la compra, en el PDF y en el Excel; la columna IVA del listado deja de
  salir inflada; el asiento cuadra solo (el rubro va al mismo gasto de la compra) y
  al editar el detalle el total conserva el rubro. Nueva sección *Hoteles y
  similares: otros rubros de terceros dentro del total*. Exige el SQL
  `database/migrations/20261009_compras_otros_rubros_terceros.sql`.
- **2.31** — Un proveedor creado desde la retención abierta encima de la compra ya no cambia el proveedor de la compra; al crear uno desde la compra, la ficha se cierra sola.
- **2.30** — Las compras **electrónicas cuyo importe total no es subtotal + IVA**
  (rubros del emisor dentro del total, como el *Seguro Campesino 0.5%*, o IVA de
  cabecera distinto al de las líneas) ya se pueden contabilizar: la pestaña
  *Asiento contable* muestra las líneas calculadas y deja completar y guardar el
  asiento a mano. Queda enlazado a la compra, marcado como editado a mano y
  auditado, y *Generar contabilidad* deja de reportarla. La compra no se modifica.
- **2.29** — El PDF ya no manda los **totales y la información adicional** a una segunda hoja cuando
  caben en la primera. Antes saltaba de página siempre que el detalle pasara de cierta
  altura, aunque quedara espacio libre; ahora mide el alto real de ese bloque y solo lo pasa
  a la hoja siguiente si de verdad no cabe.
- **2.29** — En compras de solo lectura (migradas / período cerrado) se puede
  corregir *Deducible* y *Rubro* con un guardado propio; corrección de las
  compras con Deducible «04» heredado de una migración antigua.
- **2.28** — Nuevo campo **Rubro gasto personal** (vivienda, salud, educación,
  alimentación, vestimenta, turismo) para las compras marcadas *Gasto personal*;
  se sugiere el rubro de la última compra del proveedor, se filtra con
  `rubro:` y alimenta el desglose por rubro de la Declaración de Renta.
- **2.27** — Compras con **descuento** cargadas desde el XML: la ventana mostraba un
  subtotal, IVA o total distinto al del listado (recalculaba desde las líneas y el
  IVA línea por línea), y abrir y guardar la compra sin tocar nada podía cambiar el
  total guardado en un centavo, que luego aparecía como saldo pendiente. Ahora se
  muestra y se conserva lo que declaró el comprobante. Ver *Los totales son los del
  comprobante*.
- **2.26** — El asiento contable de la factura de compra ya incluye el **ICE** (al
  Debe, cuenta *ice factura compra* de Configuración Contable → Adquisiciones de
  Compras). Antes una factura con ICE (bebidas, por ejemplo) no se podía
  contabilizar: descuadraba por el valor del ICE y el aviso pedía configurar
  cuentas que ya estaban. Si esa cuenta no está asignada, el aviso ahora la nombra.
- **2.25** — Notas de débito del SRI cuyo impuesto viene con base 0,00 aunque el
  total sin impuestos sea mayor: el sistema registra como base ese total (si es el
  único impuesto de IVA y cuadra) y lo anota en las Observaciones de la compra. Antes
  la nota salía con las cuatro bases en cero en el ATS y el SRI la rechazaba. Ver
  *Notas de crédito y débito de compra*.
- **2.24** — Al registrar (o corregir) una compra, si ya existía una retención emitida
  a ese proveedor sobre ese mismo número de documento, la retención se enlaza sola a
  la compra y su valor se descuenta del saldo.
- **2.23** — El selector **Tipo de Comprobante** del registro manual vuelve a
  ofrecer la **Factura (01)**, para registrar a mano facturas que no llegan por
  el XML del SRI.
- **2.22** — La ventana de la compra se abre siempre en la pestaña **Detalle de
  Compra** con los datos de la compra elegida; al abrir dos compras seguidas ya
  no pueden quedar mostrados los datos de la anterior.
- **2.21** — En la ventana de filtros, la pestaña *Detalles* se llama ahora
  **Búsqueda por detalle**, y la ventana ya no tiene barra de desplazamiento
  vertical propia: se muestra completa.
- **2.20** — El botón **PDF** del documento pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. También el PDF de cada egreso en la
  pestaña de pagos. Ver la guía *Descargar archivos*.

- **2.19** — **Compras por cajas**: al pasar la compra al inventario, si se elige
  una medida distinta a la del producto (p. ej. CAJA X100 en un producto por
  UNIDAD), la cantidad y el costo se convierten solos: 10 cajas de $15,00 entran
  como 1.000 unidades a $0,15. Bajo la cantidad se ve lo que realmente entrará.
  Nueva sección *Compras por cajas u otra presentación*. Nueva columna
  **Código** en la pestaña Detalle (código del producto vinculado, o el del
  proveedor en gris si falta vincular) y el código delante del nombre en la
  pestaña Inventario (*GUA-001 - Guantes de nitrilo*).

- **2.18** — El **nombre** de cada campo de *Info Adicional* tiene un tope de
  **255 caracteres** en pantalla, y si un XML trae uno más largo se recorta a 255
  en lugar de fallar el registro completo de la compra sin explicación.

- **2.17** — Corregido: al **rechazar una compra** desde su ventana, el cuadro del *motivo del
  rechazo* no aceptaba texto —se veía, pero al escribir no pasaba nada—. Ya se puede
  escribir el motivo con normalidad.

- **2.16** — **Una compra con $0.01 de saldo queda como Abonada, no como
  Pagada.** Antes, el centavo restante se daba por pagado. Ahora el criterio es
  el mismo de *Cuentas por Pagar* y *Egresos*: hay saldo mientras quede al menos
  un centavo. Afecta al badge de la columna **Pago**, al filtro
  `pago:pagada|abonada|pendiente`, al color del saldo y al panel de pago del
  modal. Las notas de crédito (04) siguen contando como pagadas.


- **2.15** — Corregido: al buscar un **número de factura** en el cuadro aparecían
  también compras que no lo tenían. La búsqueda libre miraba dentro del **número de
  autorización** —49 dígitos que llevan la fecha, el RUC y el número del documento— y
  cualquier número corto caía ahí por casualidad. Ahora la autorización se consulta en
  la ventana de filtros (pestaña *Compra*), igual que el **RUC del proveedor** y el
  **usuario que registró**; los **productos comprados** pasan a la pestaña *Detalles*,
  que sí muestra qué línea coincidió. El cuadro de búsqueda queda para el N° de
  comprobante, la fecha, el proveedor, los importes, el saldo, las observaciones y el
  documento modificado.

- **2.14** — **Pago automático al aprobar**: al aprobar una factura descargada
  del SRI se genera su pago automático, por el saldo de la factura y con la
  configuración del proveedor; antes no se generaba y había que pagarla a mano.
  *Generar pagos pendientes* ya no incluye compras pendientes de aprobación, y
  una misma compra ya no puede aprobarse dos veces a la vez. Nueva sección
  *Pago automático al aprobar*.

- **2.13** — **Búsqueda del listado más rápida**: el conteo y la página salen de
  una sola consulta, los pagos, notas de crédito y retenciones se calculan solo
  para las 20 compras visibles (antes, para todas las de la empresa), y el saldo
  solo se busca cuando se escribe un monto con decimales. Los montos escritos con
  coma decimal (`34,78`) ahora sí se encuentran. Corregido: una compra de un tipo
  de comprobante repetido en el catálogo (código 52) salía dos veces en el listado.
- **2.12** — Nuevo buscador del listado: el cuadro ya no despliega sugerencias;
  lo que se escribe se busca en las columnas de la compra (incluidos IVA, saldo
  y los productos comprados), salvo Tipo, Sustento, Pago y Estado. Los filtros
  pasan a una **ventana propia** (botón del embudo, se aplican con *Aplicar*)
  con dos pestañas: **Compra** (filtros por campo, con criterios nuevos: estado
  de pago, tipo de registro, deducible, sustento como lista, documento
  modificado, con/sin asiento, orden de compra y retención, parte relacionada,
  IVA, descuento, saldo pendiente, valor retenido y usuario como lista) y
  **Detalles**, un cuadro de **búsqueda libre dentro de las compras**
  (productos, formas de pago, información adicional y reembolsos de terceros)
  que dice a qué compra pertenece cada coincidencia. Los filtros activos se ven
  como etiquetas dentro del cuadro. Nueva sección *Buscar y filtrar el listado*.
- **2.11** — El listado se puede **ordenar por hasta tres columnas a la vez**:
  Shift+clic en el título de la segunda columna la encadena a la primera (por
  ejemplo *Proveedor* y, dentro de cada proveedor, la *Fecha*). Cada encabezado
  activo muestra un número con su prioridad. El orden se guarda por usuario y se
  respeta al exportar a PDF y Excel. Además, la columna **Pago** ya no responde al
  clic: no es ordenable y al pulsarla se perdía el orden que estuviera aplicado.
  Nueva sección *Ordenar el listado*.
- **2.10** — Una compra **migrada FÍSICA** ya se puede editar por completo (antes
  era de solo lectura igual que una electrónica): no tiene XML que la respalde
  como fuente de verdad, así que hacía falta poder corregir datos mal traídos de
  la migración. Guardar cambios no regenera el asiento contable de la compra
  (se conserva el histórico migrado, para no duplicar la contabilidad). Las
  migradas **electrónicas** siguen de solo lectura, con la excepción del
  Sustento Tributario (ver 2.9).
- **2.9** — En una compra **migrada** (solo lectura) ahora se puede corregir el
  **Sustento Tributario** sin abrir el resto del documento: el selector queda
  habilitado con su propio botón de guardado. Antes, si el dato venía mal
  clasificado desde el sistema anterior, no había forma de arreglarlo salvo
  editando la base de datos directamente.
- **2.8** — La pestaña **Pagos** de la compra ya toma en cuenta los **valores de
  terceros** de las planillas de luz y agua: antes el saldo pendiente se calculaba
  solo con el importe declarado al SRI, así que la planilla quedaba con unos
  centavos por pagar aunque se hubiera cancelado completa (y el egreso se
  registraba corto). Ahora aparece la tarjeta *Valores de Terceros* y el saldo los
  incluye, igual que en Egresos y Cuentas por Pagar. Mismo arreglo en el **pago
  automático** de la ficha del proveedor y en el pago que se genera solo al
  descargar la factura del SRI.
- **2.7** — Nueva pestaña **ATS** en el modal, con dos tarjetas: *Parte
  relacionada* (que estaba abajo, como sub-pestaña del detalle) y *Pago al
  exterior*, nueva — tipo de pago, país, convenio de doble tributación y
  sujeción a retención. Estos últimos son datos que el anexo transaccional exige
  en cada compra y que hasta ahora se reportaban siempre como pago local, lo que
  hacía que el SRI rechazara los comprobantes emitidos en el exterior. Las
  compras ya registradas quedan como pago local, igual que antes.
- **2.6** — El asiento automático tolera más centavos de redondeo en facturas con muchas líneas: 1 centavo por línea con IVA (mínimo 3), llevados a la cuenta de Ajuste por redondeo. Si aun así no cuadra, el mensaje pide revisar subtotal, IVA e importe total de la compra.
- **2.5** — La pestaña **Asiento contable** ahora solo aparece si el usuario tiene acceso a Contabilidad → Asientos Contables, y con permiso de modificar permite corregir el asiento y guardarlo desde el propio modal, validando que siga cuadrando con el total de la compra. Un asiento corregido a mano deja de regenerarse al reguardar la compra; se vuelve al automático con **Restaurar automático**.

- **2.4** — Se corrigió la **paginación del listado**: al pasar de página podía
  repetirse una compra y quedar otra sin mostrarse nunca, porque las compras que
  comparten fecha de emisión no tenían un orden estable. Ahora el listado ordena
  de forma determinista y el contador "desde-hasta/total" cuadra siempre con las
  compras que se recorren. Además el listado se volvió notablemente más rápido:
  dejó de arrastrar el XML completo de cada comprobante en cada fila y se
  agregaron índices de base de datos para el filtro por empresa y ambiente. Sin
  cambios en la forma de usar el módulo.

- **2.3** — El cuadre de las **formas de pago SRI** contra el total ya solo se
  exige en el **registro manual**. Un comprobante **electrónico** (o migrado) se
  guarda tal cual viene del XML descargado del SRI, aunque el emisor haya
  declarado un importe distinto o no haya declarado formas de pago: antes ese
  descuadre bloqueaba el guardado sin dejar forma de corregirlo, porque esos
  campos están deshabilitados. El aviso del registro manual ahora dice cuánto
  falta y abre la sub-pestaña correspondiente. Nueva sección *Formas de pago
  SRI (no confundir con Pagos)*.
- **2.2** — El selector **Tipo de Comprobante** del modal se acotó a los
  documentos que se capturan a mano: **02, 08, 11, 12, 15, 16, 19, 20 y 21**.
  Los demás códigos del catálogo (factura 01, liquidación 03, notas 04/05,
  retenciones, guías, RECAP, etc.) ya no se ofrecen para captura manual; las
  compras ya registradas con esos códigos conservan su tipo al abrirlas. Nueva
  sección *Tipos de comprobante del registro manual*.
- **2.1** — Corregido el registro **manual** en empresas **Persona Natural
  Obligada a llevar contabilidad**: el sistema pedía el sustento tributario
  pero mantenía el campo oculto, así que la compra no se podía guardar. Ahora
  la única exenta de sustento y datos de autorización es la **Persona Natural
  no obligada a llevar contabilidad** (la única que no presenta ATS); los
  demás tipos de contribuyente ven esos campos y son obligatorios. Nueva
  sección *Sustento tributario y datos de autorización*.
- **2.0** — Las facturas de **servicios básicos** (luz, agua) que descargan del
  SRI ahora reconocen los **valores recaudados para terceros** (contribución
  bomberos, tasa de recolección de basura) que viajan en la información
  adicional del comprobante. Se totalizan aparte del importe declarado y se
  suman al saldo por pagar y al egreso, de modo que la planilla se cancele por
  su valor real. Nueva sección *Planillas de luz y agua: valores de terceros*.
- **1.9** — El modal ya no arrastra datos de la compra abierta anteriormente:
  al registrar una compra nueva (o al abrir otra) se limpian el **asiento
  contable**, el aviso y los botones de **aprobación** (pendiente / rechazada)
  y el botón de **emitir retención**, que quedaba habilitado sin compra
  guardada. Antes había que recargar la pantalla.
- **1.8** — Nueva **aprobación de compras**: si se activa en el módulo
  Aprobaciones, la compra registrada a mano queda pendiente y no se puede pagar,
  ni procesar su inventario, ni se genera su asiento hasta autorizarla. Se añade
  el filtro por **Estado** en el buscador. Nota: la columna de estado ya existía
  pero el listado mostraba siempre "Registrado"; ahora refleja el estado real.
- **1.7** — Eliminar una compra ahora **anula su asiento contable**. Antes el
  asiento sobrevivía a la compra y seguía sumando en el Balance y en Cuentas por
  Pagar (y duplicaba el gasto si el documento se volvía a registrar). Efecto
  secundario esperado: ya no se puede eliminar una compra cuya fecha esté en un
  período contable cerrado.
- **1.6** — La entrada al inventario desde una compra ya **no exige** lote, fecha
  de caducidad ni NUP, aunque esos campos estén marcados como obligatorios en la
  configuración de la empresa (esa configuración sigue aplicando a la
  facturación).
- **1.5** — Entregas parciales: una orden de compra puede vincularse con
  varias compras (una orden en Recibido parcial también aparece para
  vincular); nuevo botón "Cerrar orden" para cerrar manualmente una
  Recibido parcial. La comparación pedido-vs-facturado ahora es el
  acumulado de todas las compras vinculadas, no solo la actual.
- **1.4** — Vincular con una orden de compra ahora requiere que esté en
  estado **Aprobada** (antes bastaba Borrador o Aprobado), acorde al nuevo
  flujo de aprobación de Órdenes de Compra.
- **1.3** — Pestaña "Orden de Compra" en el modal: vincula la compra con la
  orden de compra del proveedor que la originó y compara cantidades/precios
  pedidos vs. facturados.
- **1.2** — Nuevo botón Excel en el documento de la compra (junto a PDF y XML).
- **1.1** — Corregidos los botones Excel y PDF del listado: no descargaban nada.
- **1.0** — Versión inicial.
