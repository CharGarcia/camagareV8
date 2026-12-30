---
titulo: Descargas del SRI
resumen: Descarga de los comprobantes electrónicos que otros emitieron a nombre de la empresa.
categoria: Compras
ruta_modulo: modulos/descargas-sri
tipo: modulo
visibilidad: todos
etiquetas: descargas sri, generar descarga del sri, ingresar al sri, entrar al sri, extensión de chrome, comprobantes recibidos del sri, no se abre el sri, vista previa, ver comprobante, consultar clave de acceso, pdf de la clave de acceso, imprimir comprobante del sri, ride del comprobante, detalle del documento, ver factura antes de registrar, cancelar carga, claves a no registrar, documentos para no descargar, lista negra, ignorar documento, no volver a descargar, documento anulado, factura anulada en el sri, emitida por error, otro establecimiento, alcance, comprobantes recibidos, xml, facturas de proveedores, importar compras, portal sri, empresas del sistema, documentos entre empresas, compra automática, factura entre empresas, adicional del item, detalle adicional, pdf, ride, leer pdf, cargar pdf, registrar desde pdf, comprobante sin xml, inteligencia artificial, clave de acceso, archivo txt, documento de más de un mes, sri no responde, no carga el documento, ingreso manual, registrar a mano, digitar comprobante, comprobante emitido sin xml, factura emitida en otro sistema, sin ia
version: 1.26
orden: 50
estado: activo
---

Este módulo trae automáticamente los **comprobantes electrónicos que otros
emitieron a nombre de la empresa**: facturas de proveedores, notas de crédito,
retenciones que le practicaron. Evita capturarlas a mano.

## Qué hace

Se conecta al portal del SRI con las credenciales de la empresa y descarga los
comprobantes recibidos del periodo indicado. De cada uno guarda el XML íntegro
tal como lo entrega el SRI.

Desde ahí, los comprobantes se pueden registrar como compras sin volver a
escribir nada.

## Generar descarga del SRI

Requiere Google Chrome con la **extensión de CaMaGaRe** (se instala una sola vez
desde esta pantalla) y la clave del SRI guardada en *Contraseña SRI*.

1. Elija la empresa y pulse **Generar descarga del SRI**.
2. El sistema ingresa al SRI. Usted solo ve el avance; no aparecen las pantallas
   de ingreso. Puede tardar hasta un par de minutos.
3. **Comprobantes recibidos** se abre sola en una pestaña nueva cuando está lista.
4. Elija año, mes, día y tipo de documento, y pulse **Consultar**.
5. Pulse el botón azul **Enviar comprobantes al sistema**, que aparece cuando la
   consulta muestra resultados. Repita los pasos 4 y 5 para otros períodos.

Tenga en cuenta:

- Si tenía abierta una sesión del SRI en ese Chrome, **se cierra**: puede ser de
  otra empresa.
- Si el ingreso desde el sistema no está disponible, o la extensión es anterior a
  la **1.23.0**, el portal se abre a la vista y la extensión escribe el RUC y la
  clave, como antes.
- Si el SRI rechaza la clave, el sistema **no vuelve a intentar** hasta que un
  administrador la actualice en *Contraseña SRI*, para que el SRI no bloquee al
  usuario.

## Duplicados

El sistema evita registrar dos veces el mismo comprobante, aunque se descargue
varias veces o dos personas lo hagan a la vez. Si un documento ya existe, no se
duplica.

## Claves a no registrar

En esta pestaña se ponen los comprobantes que la descarga **no debe registrar**,
aunque el SRI los siga entregando: un documento anulado, uno emitido a la empresa
por error, o uno que se registró en otro establecimiento. Aplica a la descarga
manual, a la automática, a la carga de XML y a la lectura desde PDF.

Cada documento tiene un **alcance**:

- **Todos los establecimientos**: no se descarga en ningún establecimiento de la
  empresa (mismo RUC).
- **Solo {establecimiento}**: no se descarga solo en ese establecimiento; los
  demás del mismo RUC sí pueden descargarlo. Sirve para registrar en otro
  establecimiento un comprobante que entró en el que no correspondía.

**Cómo se agregan:**
- **Desde Compras o Retenciones de venta, al eliminar un comprobante
  electrónico**: el sistema pregunta el motivo y lo agrega con el alcance que
  corresponde (ver *Eliminar un comprobante electrónico* en [Compras](compras) y
  *Retención electrónica: que no se vuelva a descargar* en
  [Retenciones de venta](retenciones-ventas)). Es la forma más habitual.
- **A mano en esta pestaña**: se pega la clave de acceso de 49 dígitos, se elige
  **No descargar en** (*Todos los establecimientos* o *Solo este establecimiento*)
  y, si quiere, se escribe una observación.

Si una clave que estaba *solo para este establecimiento* se vuelve a agregar para
*todos*, el alcance se amplía; no se duplica. Para volver a descargar un
documento, quítelo de la lista con la papelera.

## Consultar un comprobante por clave de acceso (vista previa)

En la pestaña **Por Clave de Acceso** se puede ver un comprobante completo
**antes de registrarlo**:

1. Escriba o pegue la clave de acceso de 49 dígitos y pulse **Consultar** (o
   Enter).
2. El sistema la consulta en el SRI y abre una ventana con todo el documento:
   tipo, número, fechas de emisión y autorización, ambiente, emisor, comprador
   (o proveedor / sujeto retenido), el **detalle de ítems** con cantidades,
   precios, descuentos e impuesto de cada línea, los subtotales por tarifa de
   IVA, el total, las formas de pago y la información adicional. En una
   retención muestra cada retención con su documento sustento; en una nota de
   crédito o débito, el documento que modifica.
3. Arriba de la ventana se indica qué pasará al registrar: *se registrará en
   compras* (documento recibido), *en ventas* (emitido por la empresa) o *como
   gasto personal*. Con el ícono verde se descarga el XML y con el ícono rojo
   se obtiene el **PDF** del comprobante (ver *PDF del comprobante consultado*).
4. Pulse **Registrar** para cargarlo al sistema o **Cancelar** para cerrar sin
   guardar nada. El resultado queda en la tabla de resultados de abajo.

**Consultar no registra nada.** El botón **Registrar** no aparece cuando el
documento no es de la empresa (otro RUC), cuando su clave está en *Claves a no
registrar* o cuando es un tipo que el sistema no registra (guía de remisión);
en esos casos la ventana solo sirve para ver el documento.

Lo que se registra es exactamente el XML que se mostró en la ventana. Si el
documento ya estaba registrado, se avisa *Ya estaba registrado* y no se duplica.

### PDF del comprobante consultado

El botón rojo de PDF, en la barra superior de la ventana, genera el RIDE del
comprobante con los datos de su XML autorizado, **sin registrarlo**. Al
terminar pregunta si desea **Imprimir**, **Descargar** o **Ver** el PDF.

- **Factura, liquidación de compra, nota de crédito y nota de débito**: mismo
  formato que el PDF de **Compras** (emisor, comprador, detalle, subtotales por
  tarifa de IVA, total, información adicional y formas de pago). Si la empresa
  tiene activa una plantilla PDF de Compras, se usa esa plantilla.
- **Comprobante de retención**: el mismo formato del PDF de **Retenciones en
  Ventas**, con cada retención, su código y su documento sustento.
- **Guía de remisión**: no tiene formato PDF; el botón no aparece.

Como el emisor es un tercero, en el lugar del logo dice *NO TIENE LOGO*. Si la
ventana estuvo abierta mucho tiempo o se consultaron más de cinco claves después,
el PDF avisa *Vuelva a consultar la clave de acceso*: basta pulsar **Consultar**
otra vez.

## Después de descargar

Descargar **no es lo mismo que registrar la compra**. El comprobante queda
disponible para convertirlo en compra; solo entonces afecta a cuentas por pagar y
puede generar entrada de inventario.

Recuerde que las líneas traen los **códigos del proveedor**: para que la
mercadería entre al inventario hay que vincularlas con productos de su catálogo.

## Registrar un comprobante desde su PDF

La pestaña **Desde PDF** sirve cuando solo tiene el **PDF** del comprobante (el
RIDE) y no su archivo XML. El sistema lee los datos del PDF, usted los revisa y
recién entonces se registra. **No se consulta al SRI**: la fuente es el PDF.

Si tiene el XML, use *Carga Masiva XML*: el XML es el documento firmado por el
emisor; el PDF es solo su impresión.

### Requisito

La lectura se hace con inteligencia artificial y usa la cuenta de IA de la
propia empresa: debe estar configurado **Anthropic (Claude)** con su clave en
*IA Soporte → Configuración*. **La pestaña solo aparece si la empresa actual
tiene esa IA configurada, o si el usuario es superadministrador (nivel 3)**, que
puede leer con la IA de otra empresa. En cualquier otro caso la pestaña no se
muestra y el sistema rechaza la lectura. Cada PDF
leído consume de esa cuenta (centavos por documento) y el archivo se envía a ese
proveedor para leerlo.

### Usar la IA de otra empresa (solo superadministrador)

No todas las empresas tienen IA configurada. Un usuario de **nivel 3** ve, junto
a *Leer PDF*, el botón **Usar IA de otra empresa**: abre la lista de empresas
que sí tienen Anthropic configurado y, al elegir una, los PDF se leen con la
cuenta de esa empresa.

- Solo cambia **con qué cuenta se lee** el PDF. El comprobante se registra
  siempre en la empresa en la que está trabajando.
- El **consumo se carga a la empresa que presta** su IA. Cada lectura queda en
  el log del sistema de las dos empresas: en la que leyó (*Leer PDF IA*, con la
  empresa que prestó) y en la que prestó (*Prestar IA lectura PDF*, con la
  empresa que la usó), con tokens y costo estimado.
- La elección vale mientras la pantalla esté abierta; al recargar vuelve a la IA
  de la empresa actual. La **x** junto al aviso la quita.
- Los niveles 1 y 2 no ven el botón y el sistema ignora la opción si no es un
  superadministrador quien la pide.
- El botón no aparece si ninguna otra empresa tiene IA configurada.

### Cómo se usa

1. Elija el **Tipo de documento** (o *Detectar automáticamente*): factura,
   liquidación de compra, nota de crédito, nota de débito o comprobante de
   retención.
2. Elija uno o varios PDF (hasta 10, de 5 MB cada uno) y pulse **Leer PDF**.
   Sirven también los PDF escaneados.
3. Cada archivo queda *Por revisar*. Pulse **Revisar**: se abre una ventana con
   todo lo leído. El botón rojo de arriba abre el PDF para compararlo.
4. Corrija lo que haga falta. Puede cambiar cualquier dato, y agregar o quitar
   líneas del detalle, tarifas de IVA, formas de pago y retenciones.
   **Verificar datos** vuelve a comprobar todo sin registrar.
5. Pulse **Aprobar y registrar**. El comprobante aparece en *Resultados del
   Procesamiento*, igual que los demás.

### Qué comprueba el sistema

- **Que no exista ya**: antes de registrar busca el comprobante por su clave de
  acceso y por su número (emisor + serie + secuencial), así que también detecta
  los que se digitaron a mano. Si existe, lo avisa al abrir la revisión y no lo
  registra otra vez.
- **La clave de acceso**: debe tener 49 dígitos y superar su dígito verificador.
  Como la clave lleva dentro el tipo, la fecha, el RUC del emisor y el número,
  esos datos se toman de ella y deben coincidir con el formulario.
- **Que el comprobante sea de la empresa**: su RUC debe ser el del emisor o el
  del comprador / proveedor / sujeto retenido.
- **Las sumas**: líneas contra subtotal, IVA de cada tarifa, total y formas de
  pago. Si algo no cuadra aparece como *diferencia*: puede corregirlo o
  registrar igual después de confirmarlo.

### Cómo queda registrado

Igual que un comprobante descargado del SRI, con las mismas reglas: documentos
ignorados, periodo contable cerrado, retención y egreso automáticos y aprobación
de compras. Queda en el estado que el sistema usa para cada documento: las
compras como *registradas* (o *pendientes de aprobación* si la empresa lo
exige) y las ventas, liquidaciones, notas y retenciones emitidas como
*autorizadas*, con el número y la fecha de autorización que trae el PDF.

El XML que se guarda con el documento **lo arma el sistema** con los datos que
usted aprobó; no es el XML firmado del emisor y lleva una nota que lo indica.
El PDF original se conserva como respaldo y el registro queda en el log del
sistema (*Registrar desde PDF*), con las diferencias que se hayan aceptado.

### Límites

- **Código de retención**: el PDF casi nunca lo imprime. El sistema propone los
  códigos del catálogo con ese impuesto y porcentaje; si hay uno solo lo pone, y
  si hay varios debe elegirlo usted (es obligatorio).
- **ICE e IRBPNR**: un comprobante con esos impuestos no se puede registrar
  desde el PDF, porque el impreso no trae su código. Cárguelo con su XML.
- **Reembolsos y rubros de terceros** (facturas de reembolso, planillas con
  tasas incluidas): no se leen desde el PDF; use el XML.
- **Guías de remisión**: no se registran, igual que en el resto del módulo.

## Registrar a mano un comprobante emitido por la empresa

La pestaña **Ingreso manual** sirve para los comprobantes que **emitió la
propia empresa** (por ejemplo, desde otro sistema de facturación) y de los que
el SRI solo entrega el PDF, no el XML. **No usa inteligencia artificial**: está
disponible para todas las empresas.

### Cómo se usa

1. Si quiere, adjunte el **PDF de respaldo**. No se lee: sirve para abrirlo con
   el botón rojo de la ventana mientras digita y queda guardado con el registro.
2. Pulse **Nuevo comprobante**. La ventana es la misma de *Desde PDF*, pero
   vacía y **sin la tarjeta del emisor**: el emisor es la propia empresa y sus
   datos (RUC, razón social, dirección) se toman de *Empresas*, no se digitan.
3. Escriba primero la **clave de acceso**: el sistema completa el **tipo de
   documento** (factura, liquidación de compra, nota de crédito, nota de débito
   o comprobante de retención), la fecha, el establecimiento, el punto de
   emisión y el secuencial. El tipo también se puede elegir en la misma ventana;
   arranca en *Factura*.
4. En la tarjeta del **Comprador** use **Buscar cliente** (por nombre o
   identificación) para llenar sus datos, o escríbalos. El **Tipo de
   identificación** se propone según el número (RUC, cédula, consumidor final o
   pasaporte) y se puede cambiar, por ejemplo a *Identificación del exterior*.
   En liquidaciones y retenciones el receptor es un proveedor y no hay buscador.
5. Complete el detalle. Al escribir en **Código** o **Descripción** de una línea
   aparece la lista de **Productos** (por nombre o código): al elegir uno se
   ponen su código, nombre, precio y tarifa de IVA. La columna **Adicional** es
   el detalle adicional del ítem (por ejemplo, color o serie) y se guarda en la
   línea de la venta. En facturas, liquidaciones y notas de crédito, el
   **subtotal de cada línea**, el **IVA por tarifa**, los **totales** y, si hay
   una sola, la **forma de pago** se calculan solos con el detalle, con la
   configuración de IVA del establecimiento de la serie (al subtotal o línea a
   línea). Por eso la tabla *IVA por tarifa* no se muestra: su desglose aparece
   en **Totales**. En la nota de débito (sin detalle de ítems) la tabla sí se
   ve y el IVA se digita. Si el documento autorizado dice otra cosa, corrija los valores antes
   de registrar. Complete también las formas de pago o las retenciones.
   **Verificar datos** comprueba todo
   sin registrar. La ventana separa en tarjetas el **Comprobante** y el
   **Comprador** (a quien se emite; en *Desde PDF* también el **Emisor**); arriba
   muestra la lista de lo que hace falta para registrar según el tipo, y los
   campos obligatorios llevan un asterisco rojo.
6. Pulse **Aprobar y registrar**.

### Reglas

- **Solo comprobantes emitidos por la empresa**: si el RUC del emisor no es el
  de la empresa, el sistema no lo registra. Los comprobantes recibidos se cargan
  con su XML, por clave de acceso o *Desde PDF*.
- Se hacen las mismas comprobaciones que en *Desde PDF*: clave de acceso válida,
  que no exista ya en el sistema y que las sumas cuadren.
- La **serie** (establecimiento-punto de emisión del número) debe existir en la
  empresa: si no, el sistema avisa y no registra (así un número mal digitado no
  crea una serie nueva). Las facturas y liquidaciones de compra necesitan al
  menos una **forma de pago**.
- Queda registrado como **autorizado** en el módulo que le corresponde: la
  factura en *Facturas de Venta*, la liquidación en *Liquidaciones de Compra*,
  las notas en *Notas de Crédito* y *Notas de Débito* y la retención en
  *Retenciones de Compras*. Guarda el **número y la fecha de autorización**
  (el número es la clave de acceso; si no se indica la fecha de autorización,
  se usa la de emisión), el cliente o proveedor (se crea si no existe), el
  detalle con su IVA, las formas de pago y la información adicional. La nota de
  crédito queda ligada, ítem por ítem, a la factura que modifica si esa factura
  está en el sistema. El adicional de cada ítem se guarda en la factura y en la
  liquidación; la nota de crédito no tiene dónde guardarlo.
- Se registra en el **ambiente actual de la empresa**, igual que una descarga:
  si la empresa está en pruebas, el documento queda en pruebas y no aparece en
  los reportes, que muestran solo producción.
- Los productos del detalle que no existen en el catálogo se crean con su
  código y descripción. El registro **no mueve inventario**.
- El XML guardado tiene **el mismo formato que el de las descargas del SRI**
  (sobre de autorización con el comprobante adentro) y cumple el esquema oficial
  del SRI de cada tipo. Lo arma el sistema con lo que usted digitó y lleva una
  nota que lo indica. En el log del sistema queda como *Registrar manual*.
- Tiene los mismos límites que *Desde PDF* (ICE, IRBPNR, reembolsos y rubros
  de terceros no se pueden ingresar a mano).

## Documentos que le emiten otras empresas del sistema

Si el emisor también usa este sistema, no hace falta descargar su comprobante
del SRI: cuando esa empresa lo emite y el SRI lo **autoriza en producción**, se
registra **solo** en su empresa a los pocos minutos, igual que si lo hubiera
descargado aquí.

- **Qué documentos**: facturas (quedan como compra o gasto personal), notas de
  crédito, notas de débito, retenciones que le practicaron (retención en ventas)
  y liquidaciones de compra donde usted es el proveedor. Las guías de remisión
  no se registran.
- **Solo producción**: los comprobantes emitidos en ambiente de pruebas no se
  registran, porque no tienen validez tributaria.
- **Mismas reglas que la descarga**: respeta la lista de *documentos ignorados*,
  no registra en un periodo contable cerrado y genera la
  retención y el egreso automáticos, y la aprobación de compras, igual que un
  documento descargado. Si después descarga el mismo comprobante del SRI,
  aparece como *Ya estaba registrado*: nunca se duplica.
- **Varias empresas con el mismo RUC** (establecimientos): el comprobante se
  registra **una sola vez**, en la primera empresa creada con ese RUC.
- **Si no se puede registrar** (p. ej. periodo cerrado), el sistema lo intenta
  **una vez más** a los 30 minutos. Si vuelve a fallar queda con error en el
  historial y ya no insiste: cárguelo desde esta pantalla como cualquier otro
  comprobante. El registro corre en segundo plano y no hace más lenta la
  emisión ni el uso del sistema.
- **Dónde se ve**: en el *Historial de Descargas*, con el ícono de empresas
  conectadas y origen *empresa_sistema*. El detalle muestra cada documento y si
  se registró, ya existía, se ignoró o tuvo error.

La pestaña **Documentos del sistema**, después de *Claves a no
registrar*, explica esta función y tiene el interruptor
*Registrar automáticamente lo que me emiten*. Viene **activado**; solo los
administradores (nivel 2) y superadministradores (nivel 3) pueden cambiarlo, y
el cambio vale para todas las empresas del mismo RUC. Si lo desactiva, esos
comprobantes se siguen pudiendo bajar del SRI como cualquier otro.

## Permisos

| Permiso | Qué habilita |
|---|---|
| Ver | Abrir el módulo, ver la configuración, el historial y los documentos ignorados |
| Crear | Descargar y registrar comprobantes, procesar claves, TXT, XML y PDF, e ignorar documentos |
| Modificar | Guardar la configuración de descarga |
| Eliminar | Quitar documentos de la lista de ignorados |

La extensión de Chrome no usa estos permisos: se identifica con el token
personal del usuario, así que sigue funcionando igual.

### La contraseña del portal SRI

La tarjeta **Contraseña SRI** solo la ven los **administradores (nivel 2)** y
**superadministradores (nivel 3)**. Un usuario de nivel 1 con permiso en el
módulo puede descargar y registrar comprobantes, pero no ve ni puede cambiar
las credenciales del portal, aunque tenga el permiso *Modificar*.

La clave se guarda cifrada y **nunca se devuelve a la pantalla**: el campo
siempre aparece vacío y dejarlo así conserva la que ya estaba guardada. Por eso
tampoco hay un botón de "ver clave" — no habría nada que mostrar. Si se olvida,
se escribe una nueva; no hay forma de recuperarla desde el sistema.

## Errores frecuentes

- **No descarga nada**: revise las credenciales del SRI de la empresa y el rango
  de fechas.
- **La retención automática salió con el número de otra serie**: la retención
  automática sale de la serie elegida en la ficha del proveedor (*Retenciones →
  Serie de la retención*) o, si no eligió ninguna, de la primera serie de la
  empresa con el secuencial de *Retenciones de compras*. Ver *Proveedores →
  Serie de la retención automática*.
- **Por Clave de Acceso o Por Archivo TXT: "El SRI no da respuesta a documentos
  con fecha mayor a un mes atrás"**: el SRI solo entrega por clave de acceso los
  comprobantes de hasta un mes atrás (la fecha sale de los 8 primeros dígitos de
  la clave). Descargue el XML del portal del SRI o pídaselo al emisor y cárguelo
  en la pestaña **Carga Masiva XML**.
- **Por Archivo TXT: "El archivo debe ser de tipo TXT (.txt)"**: solo se acepta
  el archivo `.txt` que descarga del portal del SRI (Comprobantes Electrónicos
  Recibidos). Si lo abrió y guardó en Excel, vuelva a descargarlo como TXT.
- **Carga Masiva XML: "no son de tipo XML (.xml)"**: solo se procesan archivos
  `.xml`. Si la carpeta tiene otros archivos (PDF, imágenes), se omiten y el
  aviso final indica cuántos se dejaron fuera.
- **Carga Masiva XML: "Carga incompleta"**: la carga no tiene límite de
  archivos; el sistema los envía **por lotes de 10** (o menos, si son pesados) y
  muestra el avance. Si un lote no llega al servidor (corte de conexión, otro
  registro en curso para la misma empresa), los demás lotes sí se procesan y el
  aviso final **lista por nombre los archivos que quedaron sin procesar**.
  Vuelva a cargar solo esos; los ya registrados no se duplican.
- **No aparece la pestaña "Desde PDF"**: la empresa actual no tiene IA
  configurada y usted no es superadministrador. Configure Anthropic en
  *IA Soporte → Configuración*, o pida a un superadministrador que lea el PDF
  con la IA de otra empresa.
- **Desde PDF: "configure Anthropic (Claude) con su API key"**: le aparece al
  superadministrador cuando la empresa actual no tiene IA y no eligió la de
  otra. Use **Usar IA de otra empresa** o configure la de esta.
- **Desde PDF: "El archivo no parece un comprobante electrónico del SRI"**: el
  PDF es otro tipo de documento (una proforma, un estado de cuenta) o está
  ilegible. Regístrelo a mano o con su XML.
- **Desde PDF: "La clave de acceso no supera el dígito verificador"**: la clave
  se leyó con algún dígito cambiado. Corríjala en la ventana comparándola con la
  que está bajo el código de barras del PDF.
- **Desde PDF: "El comprobante no pertenece a la empresa"**: el RUC de la
  empresa activa no es el del emisor ni el del receptor del PDF. Revise que
  esté en la empresa correcta.
- **La extensión avisa "el RUC o la clave del SRI son incorrectos" aunque en el
  sistema están bien**: pasaba cuando el navegador tenía **guardados el RUC y la
  clave de otra empresa** y los dejaba puestos en la pantalla de ingreso del SRI;
  la extensión escribía encima, pero el navegador volvía a poner lo guardado y el
  SRI recibía la clave vieja. Desde la versión **1.22.0** de la extensión, los dos
  campos se **borran por completo** antes de escribir y se **comprueba** que
  quedaron exactamente con el RUC y la clave que mandó el sistema antes de pulsar
  *Ingresar*; si el navegador insiste en reponer lo guardado, la extensión no envía
  nada y muestra un aviso rojo pidiendo escribirlos a mano. Para evitarlo del todo,
  elimine en Chrome la contraseña guardada para `srienlinea.sri.gob.ec`
  (*Configuración → Autocompletar y contraseñas*). Actualice la extensión desde
  `chrome://extensions` (botón **Actualizar**) si no la tiene.
- **"No tiene permiso para esta acción"**: pida que le asignen el submódulo en
  *Permisos de módulos*. Antes el módulo se abría sin permiso asignado; ahora lo
  exige, igual que los demás.
- **El comprobante está descargado pero no aparece en compras**: falta
  registrarlo como compra.
- **La descarga tarda**: el portal del SRI impone sus propios tiempos; para
  periodos largos conviene descargar por tramos.
- **"XML obtenido pero error en registro: el código del documento de sustento es
  obligatorio"**: ocurría al registrar retenciones cuyo XML no incluye el código
  del documento de sustento (el SRI lo permite: en la versión 1.0.0 del
  comprobante de retención ese dato es opcional). Ya no bloquea: el dato se guarda
  **tal como viene en el XML**; si la línea no lo trae, queda **vacío** (hasta la
  versión 1.10 se asumía *01 – Factura*; ya no).
- **"XML obtenido pero error en registro: Línea 1: la fecha del documento de
  sustento es obligatoria"** o **"…el número del documento de sustento es
  obligatorio"**: ocurría con retenciones cuyo XML no incluye la fecha o el
  número del documento de sustento. Es típico de los **bancos**: al retener
  sobre rendimientos financieros (intereses) el sustento es el código **12 –
  Documento emitido por institución financiera**, con número en ceros y sin
  fecha; al retener **ISD** por una transferencia al exterior no hay comprobante
  de respaldo (sustento **00**, sin número ni fecha). En la versión 1.0.0 del
  comprobante ambos datos son opcionales; no es un problema de versión. Ya no
  bloquea: los datos se guardan **tal como vienen en el XML** y, si el
  comprobante no trae el número o la fecha del sustento, esa línea queda con
  ese dato **vacío**. No se completa con la fecha de la retención ni con un
  número en ceros. Lo mismo aplica al **código** del documento de sustento.
  Requiere aplicar en la base
  `database/20261005_retencion_venta_detalle_sustento_opcional.sql`.
- **Un XML válido se marca como ERROR al subirlo**: ocurría con archivos en los
  que el emisor deja un salto de línea entre `<comprobante>` y el bloque `CDATA`
  del sobre de autorización. El lector exigía que el comprobante empezara justo
  en la declaración `<?xml`, así que descartaba el archivo completo. Ya se
  admiten esos espacios; vuelva a subir el archivo.
- **"XML obtenido pero error en registro: value too long for type character
  varying(150)"**: el comprobante traía un dato más largo de lo que aceptaba la
  columna donde se guarda —normalmente la **dirección o la razón social del
  proveedor**, que el SRI admite hasta 300 caracteres. El XML se descargaba bien
  pero el documento no llegaba a registrarse. Ya no ocurre: el sistema recorta el
  texto al largo que admite el campo en lugar de rechazar el comprobante
  completo. Con la actualización de base de datos aplicada, los datos se guardan
  completos (hasta 300 caracteres); sin ella, la dirección se guarda recortada
  pero la factura se registra igual.
- **La compra muestra IVA en el listado pero la línea del detalle dice 0%**: el
  XML del emisor es inconsistente. Algunos proveedores (por ejemplo los recaudos
  de BANECUADOR) declaran en los totales del comprobante un IVA del 15% y en la
  única línea del detalle ponen tarifa 0%. El SRI lo autoriza igual porque el
  total del comprobante cuadra con los totales, no con el detalle. El sistema lo
  resuelve así al registrar la compra:
  - Si el comprobante tiene **una sola línea** y **una sola tarifa** en los
    totales, la línea se registra con el IVA de los totales (tarifa, base y
    valor), que es lo que el proveedor cobró y lo que cuadra con el total. La
    compra queda con una observación que lo explica.
  - Si tiene **varias líneas o varias tarifas**, no hay forma de saber a qué
    línea pertenece la diferencia: el detalle se guarda tal como vino y la
    compra queda con una observación pidiendo revisar las tarifas antes de
    declarar. Corríjalas desde el modal de *Compras*.
  Las compras registradas antes de este cambio no se corrigen solas; hay que
  editar la tarifa de la línea en *Compras*.
- **La base con IVA de una compra no coincide con su subtotal en la Declaración
  de IVA, el ATS o el Reporte de Compras**: es otro caso de XML inconsistente.
  Algunos proveedores (por ejemplo SERVIENTREGA) informan como base del IVA de
  cada línea el precio **antes del descuento**, aunque el IVA sí lo calculan sobre
  el subtotal ya descontado. El SRI lo autoriza porque los totales del comprobante
  cuadran. El sistema lo resuelve así al registrar la compra:
  - Si la base de las líneas no coincide con la de los totales, pero el subtotal
    de esas líneas sí, cada línea se registra con su subtotal como base. La compra
    queda con una observación que lo explica.
  - Si tampoco coincide el subtotal, el detalle se guarda tal como vino.
  El valor del IVA no cambia en ningún caso. Las compras registradas antes de este
  cambio se corrigen con una actualización de datos que aplica el administrador
  del sistema.
- **El enlace del correo para aprobar una compra descargada del SRI dice que ya
  no está pendiente**: les ocurrió a las facturas y liquidaciones cargadas antes
  de la versión 1.9 en empresas que exigen aprobar las compras. Quedaban
  registradas aunque los aprobadores recibían el correo, así que el enlace ya no
  tenía nada que aprobar y tampoco se generaba su pago automático. Las cargas
  nuevas quedan pendientes, como se explica en *Compras → Aprobación de
  compras*; las anteriores las revisa el administrador del sistema.
- **"SQLSTATE[23514]: Check violation … retencion_compra_cabecera_estado_check"**:
  ocurría al cargar un comprobante de retención **emitido por la propia
  empresa** (retención en compras). El sistema lo grababa con un estado que la
  tabla no admite y el comprobante no se registraba. Ya no ocurre: vuelva a
  cargar el XML. Si el archivo es el sobre de autorización del SRI y dice
  **AUTORIZADO**, la retención queda directamente **autorizada**, con su número
  y fecha de autorización, y ya no aparece como pendiente de envío.
- **El XML descargado o enviado por correo de una retención en compras cargada
  desde el SRI no tiene firma ni autorización**: al registrarla, el sistema
  reemplazaba el XML cargado por uno generado con los datos guardados. Ahora se
  conserva el archivo tal como se cargó (con su firma y su autorización), que es
  el que se descarga y se envía al proveedor.
- **La retención en compras cargada desde el SRI sale sin proveedor (nombre en
  blanco), sin enlace a la compra y con las líneas sin concepto**: el sistema leía
  los datos del proveedor de una sección del XML que el comprobante de retención
  no usa, así que llegaban vacíos; y las líneas guardaban el código pero no el
  concepto del catálogo. Ahora el proveedor se toma del *sujeto retenido* del XML
  (y se enlaza la compra si ya está registrada), y cada línea queda enlazada al
  concepto de *Configuración → Retenciones SRI* que corresponde a su impuesto,
  código y porcentaje. Las retenciones cargadas antes no se corrigen solas: el
  superadministrador puede eliminarlas desde *Retenciones en Compras* y volver a
  cargarlas.

## Historial de cambios

- **1.26** — Nuevo diseño de las pestañas, igual en todo el sistema.
- **1.25** (24-12-2026) — *Resultados del Procesamiento*: un documento que ya estaba en el sistema se muestra en verde como **Ya registrado**. Antes salía en rojo como *No registrado*, aunque el mensaje era correcto.
- **1.24** (22-12-2026) — **Generar descarga del SRI** ya no muestra las pantallas de ingreso: el sistema ingresa al SRI y Comprobantes recibidos se abre sola cuando está lista. Requiere la extensión de Chrome **1.23.0**; con una anterior funciona como antes. Ver *Generar descarga del SRI*.
- **1.23** (17-12-2026) — **Por Clave de Acceso**: la ventana del comprobante tiene un botón **PDF** que genera el RIDE desde el XML, sin registrar nada (factura, liquidación, nota de crédito, nota de débito y retención). Ver *PDF del comprobante consultado*.
- **1.22** (10-12-2026) — **Por Clave de Acceso** ya no registra de inmediato: el botón **Consultar** abre una ventana con todo el documento (emisor, comprador, detalle de ítems, impuestos, pagos, retenciones e información adicional) y el usuario decide **Registrar** o **Cancelar**.
- **1.21** (02-12-2026) — La **retención automática** usa la serie elegida en la ficha del proveedor o, si no hay, la primera serie con el secuencial de *Retenciones de compras*. Antes tomaba la primera serie del primer establecimiento aunque no emitiera retenciones, y el consecutivo salía mal.
- **1.20** — **Carga Masiva XML sin límite de archivos**: antes todos los XML
  viajaban en un solo envío y el servidor descartaba sin aviso los que pasaban
  de su tope (20). Ahora se envían por lotes de 10 con una barra de avance, y si
  alguno no se procesa el aviso final lo lista por nombre. El correo a los
  aprobadores de compras sigue siendo **uno solo por carga**, al terminar el
  último lote, con todas las compras que quedaron pendientes.
- **1.19** — Nueva pestaña **Ingreso manual**: registra a mano, sin
  inteligencia artificial, los comprobantes **emitidos por la empresa** cuyo XML
  no entrega el SRI. Usa la misma ventana de *Desde PDF*, con el emisor lleno y
  la clave de acceso que completa tipo, número y fecha. Quedan como
  **autorizados**. Ver *Registrar a mano un comprobante emitido por la empresa*.
  La pestaña *Documentos para no descargar* pasa a llamarse **Claves a no
  registrar**.
  La pestaña *Documentos de empresas del sistema* pasa a llamarse **Documentos
  del sistema**. En el ingreso manual, el detalle permite elegir **Productos**,
  tiene la columna **Adicional** y calcula solo el IVA por tarifa y los totales.
  Al registrar una **factura de venta emitida** (descargada, cargada por XML o
  ingresada a mano), el adicional de cada ítem se guarda en la línea de la venta.
  Las facturas, liquidaciones de compra y notas de crédito y de débito
  **emitidas** que se registran desde su XML ahora guardan el **número y la
  fecha de autorización** del sobre del SRI (antes solo la retención los
  guardaba). El XML que arman *Desde PDF* y el ingreso manual usa el mismo sobre
  que las descargas. El ingreso manual exige que la serie exista en la empresa
  y, en facturas y liquidaciones, una forma de pago. La **nota de crédito
  emitida** registrada desde su XML guarda ahora su información adicional, el
  tipo de documento que modifica y el producto de cada ítem; si la factura que
  modifica está en el sistema, cada ítem queda ligado a su línea (como cuando se
  crea en *Notas de Crédito*). La **liquidación de compra** guarda el adicional
  de cada ítem.
- **1.18** — En **Por Clave de Acceso** y **Por Archivo TXT**, si el SRI no
  entrega un comprobante con fecha de hace más de un mes, el mensaje lo explica
  e indica cargar el XML en **Carga Masiva XML**, en lugar del error técnico de
  la consulta. **Por Archivo TXT** solo acepta archivos `.txt` y **Carga Masiva
  XML** solo procesa archivos `.xml` (los demás de la carpeta se omiten y se
  avisa cuántos). Ver *Errores frecuentes*.
- **1.17** — *Documentos para no descargar* tiene **alcance**: *todos los
  establecimientos* del RUC (como antes) o *solo este establecimiento*, para
  registrar el comprobante en otro. Nueva columna **Alcance** y selector **No
  descargar en** al agregar a mano. Al eliminar un comprobante electrónico en
  **Compras** o en **Retenciones de venta** el sistema pregunta el motivo y lo agrega solo. Requiere
  `database/2026-11-15_documentos_ignorados_sri_alcance.sql`. Ver *Documentos
  para no descargar*.
- **1.16** — Nueva pestaña **Desde PDF**: lee con inteligencia artificial el PDF
  (RIDE) de una factura, liquidación de compra, nota de crédito, nota de débito
  o comprobante de retención; el usuario revisa y corrige los datos y, al
  aprobar, se registra como un comprobante descargado. Comprueba antes que no
  exista ya en el sistema. No consulta al SRI. Requiere la IA de la empresa
  configurada. Ver *Registrar un comprobante desde su PDF*. El
  superadministrador (nivel 3) puede leer con la IA de otra empresa que sí la
  tenga, con el botón **Usar IA de otra empresa**.
- **1.15** — **Documentos de empresas del sistema** pasa a su propia **pestaña**,
  después de *Documentos para no descargar*, con la explicación de qué documentos
  entran solos, sus reglas y dónde se ven (antes era una tarjeta de Descarga Automática).
- **1.14** — Al registrar una factura descargada, el **adicional de cada ítem**
  que trae el XML del proveedor se guarda en la columna *Adicional* del detalle
  de la compra.
- **1.13** — Los comprobantes que le emite **otra empresa del sistema** se
  registran solos al ser autorizados por el SRI en producción, sin descargarlos.
  Nueva sección *Documentos que le emiten otras empresas del sistema* y tarjeta
  para activarlo o desactivarlo.
- **1.12** — Extensión de Chrome **1.22.0**: al ingresar al portal del SRI, la
  extensión **borra por completo** el RUC y la clave que el navegador hubiera
  dejado puestos (de otra empresa) y **comprueba** que los campos quedaron con
  los datos que mandó el sistema antes de pulsar *Ingresar*. Antes el navegador
  reponía lo guardado y el SRI respondía *clave incorrecta*. Ver *Errores
  frecuentes*.
- **1.11** — El registro de retenciones ya no falla con *la fecha del documento de
  sustento es obligatoria* ni con *el número del documento de sustento es
  obligatorio* cuando el XML del SRI omite esos datos (retenciones de bancos sobre
  intereses, sustento **12**, o de ISD por transferencias al exterior, sustento
  **00**; opcionales en la versión 1.0.0). El código, el número y la fecha del
  documento de sustento se guardan tal como vienen en el XML: lo que no viene
  queda vacío (el código ya no se asume como *01 – Factura*). Exige el SQL
  `database/20261005_retencion_venta_detalle_sustento_opcional.sql`.
- **1.10** — Corregido el error *retencion_compra_cabecera_estado_check* al
  cargar retenciones emitidas por la empresa. Si el XML es el sobre de
  autorización del SRI con estado **AUTORIZADO**, la retención se registra como
  autorizada, con número, fecha de autorización y XML autorizado. Además, la
  retención conserva el XML cargado en lugar de reemplazarlo por uno regenerado
  sin firma. Las retenciones en compras cargadas toman el proveedor del sujeto
  retenido (antes quedaba en blanco y sin enlace a la compra) y enlazan cada línea
  con su concepto del catálogo de retenciones del SRI.

- **1.9** — En empresas que exigen aprobar las compras (módulo *Aprobaciones*),
  las facturas y liquidaciones descargadas del SRI quedan **pendientes de
  aprobación**, como ya indicaba *Compras → Aprobación de compras*. Por un error
  se grababan como registradas, aunque los aprobadores recibían el correo. Al
  aprobar una factura se genera su pago automático, si el proveedor lo tiene
  configurado (ver *Compras → Pago automático al aprobar*). Las notas de crédito
  y de débito siguen entrando como registradas. Ver *Errores frecuentes*.

- **1.8** — Al registrar una compra desde el SRI, si la base del IVA de las líneas
  no coincide con la de los totales del comprobante pero el subtotal de las líneas
  sí, cada línea se registra con su subtotal como base y la compra queda con una
  observación. Antes esa base inflada llegaba a la Declaración de IVA, al ATS y al
  Reporte de Compras. Las notas de crédito recibidas guardan además el descuento
  total de sus líneas, que antes quedaba en 0 y no salían al filtrar por descuento
  en *Compras*. Ver *Errores frecuentes*.

- **1.7** — Al registrar una compra desde el SRI, si el IVA de los totales del
  comprobante no coincide con el del detalle, el sistema corrige la línea desde
  los totales cuando el caso es inequívoco (una línea, una tarifa) y, si no,
  deja una observación en la compra. Antes el IVA de esos comprobantes no
  entraba en la Declaración de IVA ni en el Reporte de Compras. Ver *Errores
  frecuentes*.

- **1.6** — Un comprobante ya no se queda sin registrar porque un dato del emisor
  (dirección, razón social, nombre comercial o descripción de un ítem) venga más
  largo de lo que aceptaba el campo: el texto se recorta al largo del campo en
  vez de rechazar la carga entera. Ver *Errores frecuentes*.
- **1.5** — La carga de XML acepta sobres de autorización en los que el
  comprobante va separado de la etiqueta `<comprobante>` por saltos de línea o
  espacios (antes el archivo se rechazaba entero con estado ERROR). Además, las
  **notas de crédito** conservan el código del ítem de cada línea, que el SRI
  nombra `codigoInterno` en vez de `codigoPrincipal`.
- **1.4** — La tarjeta **Contraseña SRI** queda reservada a administradores y
  superadministradores; los usuarios de nivel 1 ya no la ven ni pueden guardar
  credenciales. Se retiró el botón de "ver clave", que nunca tuvo nada que
  mostrar porque la clave guardada no viaja a la pantalla. Nueva sección
  *La contraseña del portal SRI*.
- **1.3** — Las facturas de **servicios básicos** (luz, agua) cargadas desde el
  SRI reconocen los **valores de terceros** (contribución bomberos, tasa de
  recolección de basura) que el emisor declara en la información adicional. Se
  totalizan aparte del importe de la factura y se suman al saldo por pagar. Ver
  *Compras → Planillas de luz y agua: valores de terceros*.
- **1.2** — El registro automático de retenciones ya no falla cuando el XML del
  SRI omite el código del documento de sustento (dato opcional en la versión
  1.0.0 del comprobante): se asume el del propio comprobante o **01 – Factura**.
- **1.1** — El módulo pasa a exigir el permiso del submódulo (antes entraba
  cualquier usuario con sesión). Nueva sección *Permisos*.
- **1.0** — Versión inicial.
