---
titulo: Retenciones de compra
resumen: Comprobantes de retención que la empresa emite a sus proveedores y envía al SRI.
categoria: Compras
ruta_modulo: modulos/retenciones_compras
tipo: modulo
visibilidad: todos
etiquetas: personalizar retencion, color de la retencion, diseño del pdf, retencion, retenciones, retencion de liquidacion, retener liquidacion de compra, liquidacion de compra, vincular compra, vincular documento, documento sustento, buscar compra para retener, comprobante de retencion, proveedor, iva, renta, sustento tributario, sri, plazo, base imponible, porcentaje, advertencias, ruc proveedor, ruc del proveedor del sistema, informacion adicional, resolucion 27, pdf, ride, imprimir, imprimir retencion, impresora, descargar pdf, ver pdf, buscar retencion, buscador, filtros, filtrar retenciones, buscar por codigo de retencion, estado de correo, chips, aparecen documentos que no busque, resultados que no corresponden, la busqueda trae otros documentos, archivo no cumple estructura xml, totalDigits, tarifa 14.99, retencion antes de la factura, enlazar retencion, retencion sin compra, factura registrada despues, aviso, avisos, novedad sri, documentos con novedad, devuelto, no autorizado, pendientes de enviar, borrador, borradores, eliminar retencion autorizada, borrar retencion, volver a cargar retencion, superadmin, conceptos sugeridos, retencion predeterminada del proveedor, conceptos del proveedor, codigos sugeridos, numero saltado, secuencial saltado, falta un numero, error 45, secuencial registrado, restaurar retencion, recuperar retencion eliminada, retenciones eliminadas, estado:eliminada, no autorizada, anular retencion, anular fuera de plazo, dia 7, plazo para anular, motivo de la excepcion, codigo repetido, codigo duplicado, mismo codigo dos veces, retencion migrada, asiento migrado, corregir asiento migrado, no deja modificar el asiento, asiento bloqueado, fecha del documento sustento, retencion anterior a la liquidacion, retencion anterior a la factura, fecha no coincide, anular en el sri, anular retencion en el sri, anular sin entrar al portal, esperando al receptor, el proveedor debe aceptar la anulacion, sin efecto
version: 1.44
orden: 30
estado: activo
---

Cuando la empresa está obligada a retener, al recibir una factura de compra debe
emitir un **comprobante de retención** al proveedor y enviarlo al SRI. Este
módulo gestiona esos comprobantes.

La retención siempre se apoya en un **documento de sustento**: la factura de
compra que la origina o la **liquidación de compra** que emitió la empresa.

## Cómo se emite

Lo habitual es generarla desde la propia compra o liquidación (pestaña
**Retenciones** → **Emitir Retención**): así el proveedor y el documento de
sustento —con su tipo, número, fecha y totales— vienen ya cargados.

1. Abra la compra o la liquidación de compra y genere la retención.
2. Revise el **proveedor** y la **fecha de emisión**.
3. Compruebe el **documento de sustento**: tipo, número y fecha de emisión.
4. Elija los códigos de retención de la lista y revise bases y porcentajes.
5. Guarde y envíe al SRI.

### Conceptos sugeridos del proveedor

Si el proveedor tiene configuradas retenciones predeterminadas en su ficha
(pestaña **Retenciones**: *Retención en la Fuente (Renta)* y *Retención de IVA*),
al pulsar **Emitir Retención** desde la compra o la liquidación esos conceptos
aparecen ya cargados como líneas sugeridas:

- La de **renta** toma como base el **subtotal** del documento.
- La de **IVA** toma como base el **IVA** del documento; si el documento no tiene
  IVA, no se sugiere.
- Si la tarifa del código cambió en el catálogo del SRI, se usa la vigente a la
  fecha de hoy con el mismo código. Si el código ya no está activo ni vigente, esa
  línea no se sugiere.

Son solo sugerencias: puede cambiar el código, la base o quitar la línea antes de
guardar. Si el proveedor no tiene conceptos asignados, el modal abre con una línea
vacía, como siempre.

El porcentaje sale del código que elija en la lista del catálogo del SRI y solo se
puede escribir cuando ese código es de **tarifa variable** (ver *El porcentaje lo
decide el catálogo*, más abajo).

## Buscar y filtrar el listado

Arriba de la tabla hay un solo grupo: el botón del **embudo**, el cuadro de
búsqueda y los botones de columnas, PDF y Excel.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en las columnas de la retención: N°
retención, secuencial, fecha, proveedor, identificación, documento sustento,
período fiscal y total retenido. Puede escribir varias palabras en cualquier
orden y no importan mayúsculas ni tildes. Para limpiar, borre el texto o pulse
Escape en el cuadro. Mientras busca, aparece un **círculo girando** al final del
cuadro y la tabla se ve atenuada.
El **número del documento sustento** se encuentra con o sin guiones:
`001-001-000000123`, `001001000000123` o solo una parte, como `123`.

**Lo que NO entra en la búsqueda libre, y dónde buscarlo.** Para que el cuadro
devuelva solo retenciones donde se vea por qué coinciden, estos datos se
consultan en la ventana de filtros (botón del embudo):

| Dato | Dónde se busca |
|------|----------------|
| Clave de acceso y N° de autorización | Pestaña *Retención* |
| Usuario que registró | Pestaña *Retención* |
| Códigos y conceptos de retención de las líneas | Pestaña *Búsqueda por detalle* |
| Tipo Doc., Correo y Estado | Pestaña *Retención* |

En un comprobante electrónico la clave de acceso y el número de autorización son
el mismo número de 49 dígitos, que lleva dentro la fecha, el RUC y el número del
documento. Al escribir un número de documento en el cuadro aparecían retenciones
ajenas cuya clave contenía por casualidad esa secuencia; ahora ese número solo
encuentra la retención que realmente lo tiene.

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios,
en dos pestañas. Llene los que necesite y pulse **Aplicar**; nada se aplica
hasta ese momento. La ventana solo se cierra con la X, Cancelar, Aplicar o
Limpiar filtros.

**Pestaña Retención** (datos de la cabecera):

| Bloque | Filtros |
|--------|---------|
| Documento | Fecha de emisión (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), serie, secuencial, estado (borrador, pendiente, autorizada, no autorizada, anulada), estado de correo (pendiente / enviado), período fiscal, secuencial que contiene, N° autorización, clave de acceso, con o sin asiento contable, usuario |
| Documento sustento | Fecha del documento sustento, tipo de documento, vinculada o no a una compra o liquidación del sistema, N° del documento sustento, sustento tributario |
| Valores | Total retenido, total del documento sustento, total de renta, de IVA y de ISD (cada uno con mínimo y máximo) |
| Proveedor | Proveedor, RUC / identificación |

Los selectores *Serie*, *Tipo de documento*, *Sustento tributario* y *Usuario*
listan solo lo que la empresa ya usó.

**Pestaña Búsqueda por detalle** (las líneas de la retención). Es un único cuadro, **Buscar
libremente dentro de las retenciones**: escriba un código de retención (por
ejemplo *303*), un concepto, el impuesto (*renta*, *IVA*, *ISD*), una base, un
porcentaje o un valor, y aparece la lista de **cada línea que coincide** con la
retención a la que pertenece (número, fecha, proveedor y estado). Un clic en la
fila deja el listado mostrando solo esa retención; el ícono de la derecha la abre
directamente.

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**. La **×** quita solo ese filtro, y con el cuadro vacío la tecla
**Retroceso** quita el último.

### Abrir el listado desde los avisos de la barra superior

Los avisos de la barra superior llevan directo a los documentos de los que hablan,
con el listado ya filtrado:

- **Documentos con novedad del SRI** (ícono rojo de alerta) → *Retenciones de compra*: el listado
  se abre con el filtro **Novedad SRI: Devuelto / no autorizado / con error**, es
  decir, las retenciones cuyo último envío al SRI fue devuelto, no autorizado o terminó
  con error. Son las que hay que corregir y volver a enviar.
- **Pendientes de enviar al SRI** (ícono amarillo de retenciones en borrador): el listado
  se abre con el filtro **Estado: Borrador**, las retenciones guardadas que todavía no se
  han enviado al SRI.

El filtro aparece como una etiqueta dentro del cuadro de búsqueda; quítela con la
**×** para volver a ver todo el listado. El filtro **Novedad SRI** también se puede
elegir a mano en la ventana de filtros (pestaña *Retención*, bloque *Documento*). Si su
usuario solo ve sus propios registros, el aviso cuenta los de toda la empresa pero el
listado muestra solo los suyos.

## Cómo buscar el código de retención

En las líneas de la retención puede buscar el código del catálogo del SRI desde
**cualquiera de las tres columnas** —Código, Concepto o **% Ret.**—: escriba en
la que le resulte más natural y aparecerá la lista de coincidencias.

- Desde **Código** o **Concepto** se busca en todas las columnas del catálogo a
  la vez: código, concepto, porcentaje, impuesto y código del anexo. Así, escribir
  `1.75` en el concepto encuentra los códigos que retienen ese porcentaje, y
  `iva 100` encuentra la retención del 100 % de IVA.
- Desde **% Ret.** se busca solo por porcentaje, para que teclear `2` no le
  devuelva todos los conceptos que contienen un 2. Puede escribir `1,75` o
  `1.75 %`: el signo y la coma decimal se interpretan igual.
- Se pueden escribir **varias palabras** en cualquier orden (`renta honorarios`)
  y no importan mayúsculas ni tildes.
- Elija una opción de la lista para que se completen el código, el concepto, el
  impuesto y el porcentaje. Con **Esc** se cierra la lista sin tocar lo escrito.

Solo se listan los códigos **vigentes a la fecha de emisión** de la retención. Si
alguno coincide pero está fuera de vigencia, la lista lo avisa al pie en lugar de
callarlo: es la causa habitual de "el código existe pero no me aparece". La
vigencia (Desde / Hasta) se revisa en **Configuración → Retenciones SRI**.

## Datos obligatorios

| Campo | Regla |
|-------|-------|
| Proveedor | Obligatorio, y debe ser un proveedor de la empresa activa |
| Fecha de emisión | Obligatoria, y no puede ser posterior a hoy |
| Tipo de documento de sustento | Obligatorio, y debe ser uno de los códigos válidos del SRI |
| Número del documento de sustento | Obligatorio, con el formato `000-000-000000000` |
| Fecha de emisión del documento de sustento | Obligatoria, no posterior a la de la retención y, si está vinculada a una compra o liquidación, igual a la fecha de ese documento |
| Período fiscal | Es siempre el mes de la fecha de emisión; se calcula solo |

## Qué comprueba el sistema al guardar

La comprobación tiene **dos niveles**, porque no todo lo que llama la atención en
una retención es un error.

### Lo que impide guardar

Son datos que hacen inválido el comprobante —el SRI lo rechazaría— o que dejarían
un registro inconsistente. Hay que corregirlos:

- El **código de retención no existe** en el catálogo del SRI.
- El **mismo código de retención está en dos líneas** (del mismo impuesto). Si
  hay que retener más base con ese código, se suma en una sola línea. El aviso
  aparece ya al elegir el código repetido en el buscador. Las retenciones
  importadas del SRI se registran tal como vienen.
- El **impuesto no corresponde al código**: por ejemplo, un código de renta
  marcado como IVA.
- La **base de la retención de renta supera el subtotal** del documento de
  sustento.
- La **base de la retención de IVA supera el IVA** del documento. Es el error
  más habitual: la retención de IVA se calcula sobre **el IVA**, no sobre el
  subtotal. En una factura de 200 + 30 de IVA, retener el 70 % significa
  30 × 70 % = 21, con base 30 —no con base 200—.
- El **documento de sustento vinculado es de otro proveedor**, está anulado o
  pertenece a otra empresa. Ocurre al cambiar el proveedor después de haber
  abierto la retención desde una compra.
- Con la retención **vinculada a una compra o liquidación del sistema**, las
  fechas se comparan con la **fecha real de ese documento**, no con la que se
  escribió en la retención:
  - La **fecha del documento de sustento** debe ser la fecha de emisión de la
    compra o liquidación. Si no coincide, sale *"La fecha del documento de
    sustento (…) no coincide con la fecha de emisión de …"*.
  - La **retención no puede tener fecha anterior** a la compra o liquidación.
    Se emite al pago o crédito en cuenta y se entrega dentro de los cinco días
    de recibido el comprobante (Art. 50 de la Ley de Régimen Tributario
    Interno), así que nunca puede ser anterior a él.
- La retención se emite **a la propia empresa** (el proveedor tiene la misma
  identificación que quien retiene).
- El **porcentaje no es el que fija el catálogo** para ese código (ver más abajo).

### La fecha de emisión y el envío al SRI

Dos reglas que conviene entender juntas, porque tiran en direcciones opuestas:

- **Para enviar al SRI, la fecha de emisión debe ser la de hoy.** Si intenta
  enviar una retención fechada otro día, el envío se detiene antes de salir con
  el aviso *"la fecha de emisión de la retención (…) debe ser la fecha actual"*.
  Edite la retención, ponga la fecha de hoy y vuelva a enviar.
- **El plazo legal es de cinco días hábiles** desde el documento de sustento. Se
  cuentan de lunes a viernes: sábados y domingos no cuentan. Una factura del
  viernes se puede retener hasta el viernes siguiente sin aviso.

Puestas juntas significan que **una retención atrasada no se arregla poniéndole
una fecha pasada**: el SRI no la aceptaría. Lo que corresponde es emitirla con la
fecha de hoy y aceptar el aviso de plazo, que deja constancia de que se emitió
fuera de término.

### Períodos contables cerrados

Una retención mueve cartera y genera asiento, así que **ninguna operación puede
tocar un período cerrado**:

| Operación | Qué se comprueba |
|-----------|------------------|
| Emitir | Que la fecha de emisión no caiga en un período cerrado |
| Modificar | La fecha nueva **y** aquella con la que está registrada |
| Anular | La fecha de la retención (anular revierte su asiento) |
| Eliminar | La fecha de la retención |

Al modificar se revisan las dos fechas a propósito: cambiar una retención de un
mes cerrado a uno abierto lo alteraría igual. Los períodos se abren y se cierran
en **Contabilidad → Períodos Contables**; reabrir el período permite la operación
de inmediato.

El mismo control rige en **Compras** al registrar, modificar o eliminar una
compra.

### Lo que avisa y usted decide

Son criterios tributarios donde el contador puede tener razón. El sistema **no
guarda nada** hasta que usted los acepte expresamente en el aviso; si continúa,
queda constancia de lo aceptado junto al registro de la retención.

Cada aviso muestra debajo la **norma en la que se apoya**, para que pueda ir a
comprobarla en lugar de tener que creerse el mensaje:

| Aviso | Base legal que se muestra |
|-------|---------------------------|
| Se emite **fuera del plazo** de cinco días hábiles desde el documento de sustento | Art. 50 de la Ley de Régimen Tributario Interno |
| El **código no está vigente** a la fecha de emisión | Catálogo de códigos del SRI vigente a esa fecha |
| La **base de renta es menor a USD 50** | Resolución NAC-DGERCGC14-00787 |
| Se retiene **solo una parte del IVA**, o se retiene IVA sobre un documento sin IVA | Resolución NAC-DGERCGC20-00000061 |
| El **tipo de documento no coincide** con el del documento vinculado | — (no es una regla tributaria, sino una discrepancia entre dos datos del sistema) |

La retención fuera de plazo sigue siendo válida: se avisa, pero se puede
registrar con su fecha real.

Los comprobantes que llegan **descargados del SRI** ya están autorizados: se
registran tal cual y no pasan por estas comprobaciones.

## El porcentaje lo decide el catálogo

El porcentaje de cada línea no se escribe libremente: lo determina el código que
elija, según lo que tenga registrado **Configuración → Retenciones SRI**.

| En el catálogo | En la retención |
|----------------|-----------------|
| Porcentaje **definido** (1.75 %, 10 %, 70 %…) | Ese es el que se aplica. El campo queda **bloqueado** y el sistema rechaza cualquier otro valor |
| Porcentaje en **0** | El concepto es de **tarifa variable**: el campo queda abierto y usted escribe el que corresponda al caso, incluido 0 |

Así, el 0 del catálogo cumple dos funciones a la vez:

- **Conceptos que no retienen**: el **332** (*otras compras de bienes y servicios
  no sujetas a retención*), la compra de inmuebles, el transporte público, los
  pagos con tarjeta de crédito, los rendimientos financieros exentos. Se dejan en
  0 y la retención se guarda con total 0.
- **Conceptos de tarifa variable**: dividendos y pagos al exterior, donde el
  porcentaje depende del convenio de doble tributación, del beneficiario o de la
  tabla aplicable. Al estar en 0, el campo permite escribir el que corresponda.

En el catálogo actual hay 28 códigos de 147 en esa situación.

**Si una tarifa cambió**, no se corrige retención por retención: se actualiza el
código en **Configuración → Retenciones SRI** y desde ahí rige para todas. Y si
un concepto resulta ser de porcentaje variable pero está registrado con una
tarifa fija, basta con ponerlo en 0 para poder escribirlo en cada retención.

## Una sola retención por documento y proveedor

No se puede emitir dos veces la retención del mismo documento **al mismo
proveedor**: el sistema lo bloquea al guardar e indica cuál es la retención que ya
lo cubre (su número, su fecha y su estado), para que pueda encontrarla.

Lo que identifica al documento es la combinación **proveedor + tipo de documento +
número**. Dos proveedores distintos pueden entregarle facturas con el mismo número
—cada uno numera por su cuenta— y ambas se pueden retener sin problema.

Detalles que conviene conocer:

- Un **borrador** ya reserva el documento. Si le aparece el bloqueo y no encuentra
  la retención, búsquela por el número del documento en el listado: puede estar sin
  emitir, o haberla creado otro usuario.
- Las retenciones **eliminadas** o **anuladas** no bloquean: el documento vuelve a
  quedar libre.
- Las retenciones de **otro ambiente** (las de pruebas cuando la empresa ya está en
  producción) tampoco bloquean, igual que no aparecen en el listado.

## Elegir la compra o liquidación desde este módulo

Con **Nueva** también se puede emitir la retención sobre un documento ya
registrado, sin ir a Compras ni a Liquidaciones:

1. Elija el **proveedor**.
2. Haga clic en **Nº Doc. Retenido**: aparece la lista de sus compras y
   liquidaciones de compra (las más recientes primero), cada una marcada como
   *Compra* o *Liquidación de compra*. Escribiendo el número o el secuencial se
   filtra; si todavía no eligió proveedor, escriba al menos tres dígitos del
   número para buscar entre todos.
3. Elija el documento. Se cargan el proveedor, el número, la fecha, el tipo de
   documento (03 para liquidaciones), el sustento tributario y los totales, y
   junto a la etiqueta aparece el aviso **Compra** o **Liquidación de compra**
   indicando que la retención quedó vinculada.

Si el documento ya tiene una retención registrada, la lista lo avisa en rojo.

**Liquidaciones de compra: solo autorizadas.** Una liquidación de compra que la
empresa todavía no envió al SRI, o que el SRI no ha autorizado, aparece en la
lista pero **no se puede elegir**: se ve atenuada con el aviso *Sin autorizar en
el SRI: no se puede retener hasta que esté autorizada*. Primero autorice la
liquidación en su módulo y luego emita la retención. Si aun así se intenta
guardar una retención vinculada a una liquidación sin autorizar, el servidor la
rechaza con el mensaje *"La liquidación de compra … aún no está autorizada por el
SRI"*. Las compras (facturas de proveedores) no tienen esta restricción, porque
las emite el proveedor y llegan ya autorizadas.
Para quitar el vínculo pulse **Backspace** o **Supr** en el número: se borra de
una vez y puede elegir otro documento o escribir el número a mano (documento no
registrado en el sistema, con sus totales en la tarjeta *Documento sustento*).
Cambiar de proveedor también quita el vínculo con el documento del proveedor
anterior.

No aparecen los documentos anulados, eliminados ni los de otro ambiente (pruebas
o producción).

## Retención emitida antes de registrar la factura

Si la retención se emitió **antes** de registrar la factura (escribiendo el número a
mano porque la compra todavía no estaba en el sistema), se **enlaza sola** cuando la
factura se registra, a mano o por XML/descarga del SRI, o cuando se corrige el número o
el proveedor de la compra al editarla. Deben coincidir el **proveedor**, el **tipo de
documento** y el **número** (da igual si se escribió con o sin ceros a la izquierda) y
el ambiente (pruebas/producción). Si la compra ya tiene otra retención, no se enlaza.
Desde ese momento la retención resta del saldo de la compra en Cuentas por Pagar y el
XML usa los totales de la compra registrada. El enlace queda en el historial de la
retención (acción *ENLAZAR_COMPRA*).

## Relación con la compra

Una compra que ya tiene retención **no se puede eliminar**: primero hay que
eliminar la retención. Es una protección deliberada, porque la retención declara
al SRI una compra que dejaría de existir.

## Anular una retención también en el SRI

Si la empresa tiene registrada la clave del SRI en **Descargas SRI** y el usuario puede
*Anular en el SRI*, el botón **Anular** de una retención autorizada pide primero la
anulación en el portal del SRI, en segundo plano (ver la guía *Anular en el SRI desde el
sistema*). Funciona igual desde Retenciones de compras, Compras y Liquidaciones de compra.

- El SRI le da al **proveedor 5 días hábiles** para aceptar la anulación. Mientras tanto
  la retención queda *Esperando al receptor* (pestaña **SRI → Solicitudes de anulación en
  el SRI**) y sigue vigente aquí. Cuando el SRI la marca ANULADA, el sistema la anula sola.
- Si el proveedor no acepta a tiempo, queda *Sin efecto* y la retención sigue autorizada.
- Fuera del plazo del día 7 el SRI no acepta la solicitud, así que no se envía; la
  excepción del superadministrador (abajo) solo sirve para anular en el sistema una
  retención que el SRI ya no reporta como autorizada.

## Anular una retención y el plazo del día 7

El SRI permite anular una retención hasta el **día 7 del mes siguiente** a su
emisión (o el lunes siguiente si ese día cae en fin de semana). Igual que en
Facturas de Venta:

- **Dentro del plazo**, cualquier usuario con permiso de *Modificar* la anula con
  el botón **Anular**.
- **Fuera del plazo**, el sistema avisa *Fuera de las reglas de anulación*, indica
  la fecha en que venció el plazo y no deja anularla: **solo un superadministrador**
  puede hacerlo. La regla la aplica también el servidor, así que no depende de la
  pantalla.
- El **superadministrador** (nivel 3) sí puede anularla fuera de plazo. La
  confirmación se titula *Anulación fuera de las reglas del SRI*, indica qué norma
  está omitiendo y le pide el **motivo de la excepción**, que es obligatorio. Al
  terminar, el mensaje confirma que la retención se anuló **fuera de las reglas**, y
  la excepción queda en el historial de la retención con la fecha vencida y el
  motivo (auditoría, acción *ANULAR*).

En todos los casos, si la retención está **autorizada**, primero debe anularse en el
portal del SRI: mientras el SRI la siga mostrando como autorizada, el sistema no la
anula. Tampoco se anula si su período contable está cerrado.

## Eliminar una retención autorizada (solo superadministrador)

Por regla, una retención **autorizada** no se elimina: se anula. El
**superadministrador** (nivel 3) tiene una excepción para corregir una retención
**cargada con errores**, por ejemplo una traída desde *Descargas del SRI* que se
quiere volver a cargar:

1. Abra la retención: el botón **Eliminar** aparece en cualquier estado.
2. Confirme el aviso. Se revierten el asiento contable y los casilleros de la
   declaración de IVA, y la retención sale del listado.
3. Vuelva a cargar el XML desde *Descargas del SRI*: como la anterior quedó
   eliminada, se registra de nuevo.

Tenga en cuenta:

- **En el SRI no se anula nada.** El comprobante sigue autorizado allá; solo se
  borra la copia del sistema. Si lo que quiere es anular la retención ante el SRI,
  use **Anular**.
- Si el período contable de la retención está **cerrado**, no se puede eliminar,
  tampoco el superadministrador.
- La eliminación queda en el historial como *ELIMINAR_FORZADO_SUPERADMIN*, con el
  estado que tenía la retención.

## Número saltado: retención eliminada que ya pasó por el SRI

La regla es la misma para todos los comprobantes electrónicos: ver
[Comprobantes eliminados y números del SRI](../conceptos/comprobantes-eliminados-y-secuenciales.md).

El número de una retención nueva no siempre es "la última + 1". Qué pasa con el
número de una retención eliminada depende de lo **último** que respondió el SRI:

| Último resultado del SRI | ¿Se vuelve a usar el número? |
|---|---|
| Nunca se envió, o **DEVUELTA** | Sí: la siguiente retención nueva lo toma. |
| **NO AUTORIZADA** | Sí: la siguiente retención nueva lo toma (el SRI lo acepta con otra clave de acceso). |
| **RECIBIDA** o **EN PROCESAMIENTO** (sin resolver) | No: el SRI todavía puede autorizarla. Se salta. |
| **AUTORIZADA** | No: el número ya es de ese comprobante. Se salta. |

Cuando se salta un número, una retención nueva con ese número sería rechazada con
*«ERROR 45 SECUENCIAL REGISTRADO»*, por eso se propone el siguiente libre. Esto
vale también al emitir la retención desde una compra o una liquidación. Para
revisar qué retención se eliminó con un número que falta, o para recuperarla, el
superadministrador usa el listado de este módulo con `estado:eliminada`; los demás
usuarios deben pedírselo.

## Ver y restaurar retenciones eliminadas desde el listado

El superadministrador puede ver las retenciones eliminadas escribiendo en el
buscador del listado:

```
estado:eliminada
```

Aparecen las retenciones eliminadas del ambiente actual, atenuadas, con el número
tachado y dos etiquetas: **Eliminada** (con la fecha) y lo último que respondió el
SRI (**No enviada al SRI**, **SRI: NO AUTORIZADA**, **SRI: RECIBIDA**, etc.). El
filtro se combina con los demás, por ejemplo `estado:eliminada proveedor:perez`.
Para los demás usuarios no muestra nada.

Al hacer clic en una fila se pide confirmación y la retención se **restaura** con
su mismo número y su mismo estado (borrador o no autorizada), para corregirla y
reenviarla al SRI.

Qué tener en cuenta:

- Solo se restauran retenciones que se eliminaron en **borrador** o **no
  autorizada**. Una autorizada eliminada por el superadministrador se vuelve a
  cargar desde *Descargas del SRI*.
- No se restaura si su **período contable está cerrado** o si otra retención
  vigente ya usa ese número.
- Tampoco si, mientras estuvo eliminada, **la compra o liquidación que retenía se
  eliminó**, si ese documento **ya tiene otra retención vigente**, o si otra
  retención vigente del mismo proveedor ya retiene el **mismo documento de
  sustento** (solo se permite una por documento y proveedor).
- Se vuelven a generar sus casilleros de la declaración de IVA. El asiento
  contable se genera cuando la retención se autorice.
- La restauración queda registrada en el historial del sistema (acción *RESTAURAR*).

## Documentos del módulo

Desde la retención guardada están disponibles el **PDF** del comprobante, su
**Excel**, su **XML** y el envío por **correo**, en la barra de acciones al
inicio del formulario.

### Imprimir, descargar o ver el PDF

Al pulsar el botón **PDF** el sistema genera el comprobante y pregunta qué hacer
con él:

- **Imprimir**: abre directamente el cuadro de impresión con la retención ya
  cargada; solo hay que elegir la impresora y confirmar. El navegador siempre
  muestra ese cuadro: por seguridad, ninguna página web puede imprimir sin él.
- **Descargar**: guarda el archivo PDF en el equipo, como antes.
- **Ver**: abre el PDF en otra pestaña del navegador.

En el celular, **Imprimir** abre el PDF en otra pestaña, desde donde se imprime o
se comparte con las opciones del teléfono. Si al elegir **Ver** no se abre nada,
el navegador está bloqueando las ventanas emergentes del sistema: permítalas o
use **Descargar**.

### Envío automático del correo

Cuando el SRI autoriza la retención, el sistema envía el comprobante al correo
del proveedor y la columna **Correo** del listado pasa a **Enviado**. Esto
también ocurre cuando la autorización no se resuelve en el primer intento: si al
volver a enviar la retención el SRI responde que ya estaba autorizada, el correo
sale igual y el asiento contable se genera en ese momento.

El envío automático requiere que la empresa lo tenga activado en su
configuración de correo y que el proveedor tenga un correo válido en su ficha.
Si el proveedor no tiene correo, la columna se queda en **Pendiente**; puede
enviarlo a mano desde el botón de correo del formulario indicando el
destinatario.

## RUC Proveedor en la información adicional

Por la Resolución NAC-DGERCGC26-00000027, todo comprobante electrónico debe llevar
en su información adicional el campo **"RUC Proveedor"**: el RUC de la empresa que
provee el sistema de facturación electrónica. **No es el RUC del proveedor al que
se le retiene** —ese va en los datos del sujeto retenido— ni el de su empresa.

Igual que en la factura de venta, lo agrega el sistema solo:

- En el formulario aparece bajo el documento sustento, en **Información
  adicional**, como una fila fija con candado: no se puede editar ni quitar.
- Va en el **XML** que se envía al SRI y en el **PDF** de la retención —también en
  el que recibe el proveedor por correo—, en el recuadro *Información adicional*
  junto a los totales.
- El valor queda **guardado con la retención al crearla**: si después cambia la
  configuración, las retenciones ya emitidas no se alteran. Las creadas antes de
  que el sistema incorporara el campo no lo llevan, y en ellas no aparece.

El valor lo configura el superadministrador en `/config/sri-proveedor`.

## Corregir el asiento de una retención migrada o autorizada

Una retención **autorizada**, anulada o que vino de la **migración** del sistema anterior
no deja modificar sus datos, pero su **asiento contable** sí se puede corregir desde la
pestaña **Asiento contable** con el botón **Guardar asiento**. En las migradas es el
asiento histórico enlazado a la retención. Aplican las reglas de siempre: la fecha del
asiento (la actual y la nueva) no puede estar en un **período contable cerrado**, debe
cuadrar (Debe = Haber), se avisa si deja de coincidir con el total de la retención y el
cambio queda en la auditoría. Hace falta permiso para modificar asientos contables.

## Personalizar el PDF

Cada empresa puede cambiar el modelo, el color y el logo del PDF de la retención, y agregar
textos propios, código QR y firmas en
[Plantillas PDF → Personalizar](modulos/plantillas-pdf). Las columnas se
pueden renombrar y reordenar, pero no ocultar. El XML que va
al SRI no cambia.

## Errores frecuentes

- **La retención no genera asiento: "el código de retención … no existe en el catálogo
  del SRI"**: el código guardado en la retención no está en el catálogo de retenciones
  (por ejemplo, 344, que es el casillero del formulario; los códigos vigentes son 3440,
  344A o 344B). A un código así no se le puede asignar cuenta: corrija el código en la
  retención y el asiento se genera en la siguiente pasada.
- **La retención no genera asiento: "el código de retención … no tiene cuenta contable"**:
  asígnele la cuenta en Configuración Contable → Retenciones en Compra.
- **Una retención con valor cero no tiene asiento**: es lo esperado, no hay nada
  que contabilizar. Tampoco aparece en el aviso de asientos pendientes.
- **"El tipo de documento de sustento no es válido"**: use uno de los códigos
  admitidos por el SRI.
- **"La base de la retención de IVA supera el IVA del documento"**: puso el
  subtotal donde va el IVA. La base de la retención de IVA es el **valor del
  IVA** de la factura; el porcentaje (30 %, 70 %, 100 %…) se aplica sobre él.
- **"El código de retención no existe en el catálogo del SRI"**: se escribió a
  mano un código que no está en Configuración → Retenciones SRI. Elíjalo de la
  lista, o agréguelo al catálogo si es nuevo. Sin código válido la retención no
  se puede declarar después en el Formulario 103.
- **"El documento de sustento vinculado es del proveedor ..."**: la retención se
  abrió desde una compra y luego se cambió el proveedor. Vuelva a abrirla desde
  la compra correcta.
- **"El código X retiene N % y no admite otro porcentaje"**: el porcentaje lo fija
  el catálogo. Si el que usted necesita es el correcto y el catálogo está
  desactualizado, corrija el código en Configuración → Retenciones SRI; si el
  concepto es de tarifa variable, póngalo en 0 allí y el campo se podrá escribir
  en cada retención.
- **"La fecha de emisión de la retención … debe ser la fecha actual"** al enviar al
  SRI: el comprobante quedó fechado otro día. Abra la retención, ponga la fecha de
  hoy, guarde y vuelva a enviar. Si con eso se pasa del plazo de cinco días hábiles,
  saldrá el aviso correspondiente: acéptelo, es la forma correcta de registrar una
  retención atrasada.
- **No me deja escribir el porcentaje**: el campo se bloquea cuando el código
  elegido tiene una tarifa definida. Es el comportamiento previsto.
- **No puedo eliminar la compra**: elimine antes su retención.
- **"El documento de sustento ... ya está retenido en la retención ..."**: ese
  proveedor ya tiene una retención viva sobre ese mismo documento. El mensaje dice
  cuál es; si es un borrador que no sirve, elimínelo y vuelva a intentar. Recuerde
  que dos proveedores distintos **sí** pueden tener el mismo número de factura.
- **No aparece un código de retención que sí existe**: casi siempre es la
  **vigencia**. Solo se listan los códigos vigentes a la fecha de emisión de la
  retención; la lista avisa cuántos quedaron fuera por ese motivo. Corrija la
  fecha de emisión o la vigencia del código en Configuración → Retenciones SRI.
- **"El SRI devolvió la retención con errores" con motivo "RESPUESTA INESPERADA DEL
  SRI" o "ERROR REPORTADO POR EL SERVICIO DEL SRI"**: el SRI no rechazó la
  retención, su servicio contestó mal (mantenimiento, intermitencia o un error
  interno) y no llegó a recibirla. Espere unos minutos y vuelva a enviar; el
  detalle del historial SRI muestra lo que respondió el servicio. Si el motivo es
  un código del SRI (por ejemplo 35 "ARCHIVO NO CUMPLE ESTRUCTURA XML"), sí es un
  rechazo real: corrija lo que indica el detalle antes de reenviar.
- **"ARCHIVO NO CUMPLE ESTRUCTURA XML" … `Value '14.99' has 4 total digits`**: pasaba
  cuando el documento sustento no está registrado en el sistema y se escribieron a mano
  su subtotal e IVA: la tarifa se deducía dividiendo IVA entre subtotal y, por los
  centavos, salía 14,99 % en lugar de 15 %. Corregido en la versión 1.22: vuelva a
  enviar la retención.

## Historial de cambios

- **1.44** (22-12-2026) — La personalización del PDF suma tipo de hoja, tamaño de letra, ancho de columnas, cambio de lado y orden de los cuadros, y más datos que se pueden quitar.
- **1.43** (22-12-2026) — PDF: el código de barras de la clave de acceso queda centrado dentro de su recuadro; antes se salía por los lados.
- **1.42** (22-12-2026) — El PDF se puede personalizar por empresa en *Plantillas PDF → Personalizar*. Sin personalizar, sale igual que antes.
- **1.41** — **Anular en el SRI** desde el botón Anular (también desde Compras y Liquidaciones): la solicitud va al portal del SRI y la retención se anula aquí cuando el proveedor la acepta y el SRI la marca ANULADA. Ver *Anular una retención también en el SRI*.
- **1.40** — Con la retención vinculada a una compra o liquidación, las fechas se comparan con la **fecha real del documento**: la fecha del sustento debe coincidir con ella y la retención no puede ser anterior. Antes solo se comparaban con la fecha escrita en la retención, y así se pudo autorizar una retención fechada antes que su liquidación.
- **1.39** — Pestaña **Asiento contable** de una retención **migrada** o ya **autorizada**: el asiento ya se puede corregir y guardar (antes quedaba bloqueado junto con el resto de la retención). Período contable cerrado lo sigue bloqueando al guardar. Ver *Corregir el asiento de una retención migrada o autorizada*.
- **1.38** — Al **enviar al SRI**, si en la misma serie hay números **anteriores sin autorizar** (borradores, devueltos o no autorizados) o números libres por debajo, aparece el aviso *Hay secuenciales anteriores sin autorizar* con la lista (los del mismo mes, resaltados). Solo avisa: se puede continuar o cancelar. Ver el artículo *Comprobantes eliminados y números del SRI*.
- **1.37** — En el listado, la columna que muestra el estado ante el SRI (borrador, autorizado, anulado…) se llama ahora **Estado SRI** (antes solo «Estado»), igual en el selector de columnas, el filtro y las exportaciones a PDF y Excel, para no confundirla con el estado de pago o de correo.
- **1.36** — Nueva pestaña **Información** en la ventana de la retención (solo niveles 2 y 3, solo lectura): quién la creó y modificó, con fecha y hora, y sus acciones registradas. Ver la guía *Pestaña Información*.
- **1.35** — Anular fuera del plazo del SRI: el servidor solo lo permite al superadministrador y con motivo (antes lo controlaba solo la pantalla). Los avisos dicen claramente que se está anulando **fuera de las reglas de anulación**.
- **1.34** — No se puede ingresar el **mismo código de retención en dos líneas** (del mismo impuesto): se avisa al elegirlo y el servidor lo rechaza al guardar.
- **1.33** — Se corrigió el botón **Anular** de las retenciones autorizadas: aparecía deshabilitado y no se podía usar.
- **1.32** — El superadministrador puede **anular una retención fuera del plazo** del día 7 del mes siguiente, como en Facturas de Venta: debe indicar el motivo, que queda en la auditoría. Para los demás usuarios el plazo sigue bloqueando.
- **1.31** — Se quitó el aviso del triángulo amarillo junto al Secuencial (números omitidos): su consulta hacía lento el sistema. Los documentos eliminados se siguen viendo y restaurando desde el listado con `estado:eliminada`.
- **1.30** — **Número saltado**: si el siguiente número de la serie lo tiene el SRI
  recibido o autorizado de una retención eliminada, el secuencial de la retención
  nueva muestra un triángulo amarillo que explica el salto. El superadministrador
  puede ver las retenciones eliminadas con `estado:eliminada` y **restaurarlas**
  (borrador o no autorizada) con su mismo número.
- **1.29** — Al emitir la retención desde la compra o la liquidación, los conceptos de
  retención asignados al proveedor (renta e IVA) se cargan como líneas sugeridas con
  la base del documento.
- **1.28** — Corregido: las retenciones con **valor retenido cero** aparecían en el
  aviso de asientos pendientes de generar («quedaron sin asiento porque les falta un
  dato»), aunque no tienen nada que contabilizar. Ya no se cuentan como pendientes.
- **1.27** — El proveedor creado desde **Registrar nuevo proveedor** queda seleccionado en la retención.
- **1.27** — Una **liquidación de compra** solo se puede retener cuando ya está
  **autorizada por el SRI**: en el buscador de **Nº Doc. Retenido** las no
  autorizadas se ven atenuadas y no se pueden elegir, y el servidor rechaza la
  retención vinculada a una liquidación sin autorizar. Misma regla en el botón
  **Emitir Retención** de la liquidación.
- **1.26** — El superadministrador puede **eliminar** una retención en cualquier
  estado, también autorizada, para volver a cargar una que entró con errores. No
  anula nada en el SRI. Ver *Eliminar una retención autorizada*.
- **1.25** — En la búsqueda libre, el número del documento sustento se encuentra
  también escrito sin guiones (`001001000000123`), como se copia del RIDE o del XML.
- **1.24** — Al hacer clic en los avisos de la barra superior (*Documentos con novedad
  del SRI* y documentos en borrador pendientes de enviar) el listado se abre ya
  filtrado con esos documentos. Nuevo filtro **Novedad SRI** en la ventana de filtros.
- **1.23** — Una retención emitida antes de registrar la factura de compra se enlaza
  sola a esa factura cuando se registra (a mano o por XML/SRI) o cuando se corrige su
  número o proveedor. Antes quedaba suelta y la compra seguía con el saldo completo.
- **1.22** — Corregido el rechazo del SRI «ARCHIVO NO CUMPLE ESTRUCTURA XML» (*Value
  '14.99' has 4 total digits*) en retenciones cuyo documento sustento se capturó a mano:
  la tarifa de IVA del documento ahora es siempre una tarifa válida del SRI (15 %, 12 %,
  5 %…) y no el resultado de dividir IVA entre subtotal. Si el IVA corresponde solo a una
  parte del subtotal, el resto se declara como base 0 %.
- **1.21** — En la ventana de filtros, la pestaña *Detalles* se llama ahora
  **Búsqueda por detalle**, y la ventana ya no tiene barra de desplazamiento
  vertical propia: se muestra completa.
- **1.20** — Desde **Nuevo** se puede elegir la **compra o liquidación de compra**
  a retener en el campo **Nº Doc. Retenido** (ver *Elegir la compra o liquidación
  desde este módulo*). Antes solo se podía vincular abriendo la retención desde la
  compra, y las liquidaciones de compra no tenían forma de retenerse. Al emitirla
  desde una compra o liquidación, junto a **Nº Doc. Retenido** aparece el aviso
  del documento vinculado (*Compra* / *Liquidación de compra*). El XML de
  una retención sobre liquidación lleva ahora el número de autorización de la
  liquidación.
- **1.19** — En **Nº Doc. Retenido** se puede escribir solo el secuencial (`1311`): al salir del campo se completa como `001-001-000001311`. Antes quedaba como `131-1` y no se completaba.
- **1.18** — Cuando un código de retención no tiene cuenta o no existe en el catálogo
  del SRI, el aviso de asientos pendientes lo dice así, en lugar de «error inesperado».
- **1.17** — El botón **PDF** de la retención pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el comprobante ya cargado),
  **Descargar** o **Ver** en otra pestaña. Antes solo descargaba el archivo.

- **1.16** — El **código de retención de renta** se toma del **Catálogo del ATS**, como
  piden la ficha técnica de comprobantes electrónicos (campo `codigoRetencion`) y la del
  ATS (campo `codRetAir`); el de IVA, de la Tabla 20 de la ficha (9, 10, 1, 11, 2, 3, 7, 8).
  Antes, al elegir el concepto en el selector se guardaba otro código del catálogo (por
  ejemplo 3120 en lugar de 312A) y ese iba al XML, al RIDE y al ATS. Ahora el selector
  guarda el código correcto, y las retenciones ya registradas con el código anterior se
  corrigen solas al generar su XML, su RIDE o el ATS. Los comprobantes ya autorizados
  conservan su XML autorizado. La validación acepta el código ATS y, si no lo encuentra,
  busca por el otro código del catálogo. Lo mismo al importar el XML de una retención.

- **1.15** — Corregido: al buscar un **número de documento** en el cuadro aparecían
  también documentos que no lo tenían. La búsqueda libre miraba dentro de la **clave de
  acceso** (49 dígitos, que llevan la fecha, el RUC y el número del documento) y cualquier
  número corto caía ahí por casualidad. Ahora la clave se consulta en la ventana de
  filtros,
  junto con el **número de autorización** y el **usuario que registró**; los **códigos y
  conceptos de retención** de las líneas pasan a la pestaña *Detalles*, que sí muestra qué
  línea coincidió.

- **1.14** — Nuevo buscador del listado: el cuadro ya no despliega sugerencias; lo que
  se escribe se busca en las columnas de la retención (y en clave de acceso,
  autorización, usuario y códigos/conceptos de retención), salvo Tipo Doc., Correo y
  Estado, y ahora exige todas las palabras en cualquier orden. Los filtros pasan a una
  **ventana propia** (botón del embudo, se aplican con *Aplicar*) con dos pestañas:
  **Retención** (criterios nuevos: estado de correo, N° autorización, con/sin asiento,
  usuario como lista, fecha y tipo del documento sustento, vinculada a una compra,
  sustento tributario y total del documento sustento) y **Detalles**, búsqueda libre
  dentro de las líneas de retención. El filtro de estado ofrecía valores que no existen
  (*autorizado*, *anulado*); ahora lista los reales (borrador, pendiente, autorizada, no
  autorizada, anulada). Los filtros activos se ven como etiquetas dentro del cuadro y la
  tabla se atenúa mientras busca.
- **1.13** — Corregido el **"ERROR 45 SECUENCIAL REGISTRADO"** al enviar al SRI. Pasaba
  cuando se eliminaba una retención en borrador que el SRI ya había recibido: su número
  quedaba libre en el sistema y la siguiente retención lo volvía a tomar, pero el SRI ya
  lo tenía con otra clave. Ahora el número de un documento eliminado que el SRI recibió
  no se reutiliza, **no se puede eliminar** una retención en borrador que el SRI ya
  recibió o autorizó (hay que anularla o esperar su resolución), y el error se explica
  con el número y el ambiente afectados. Detalle en la guía *"Clave de acceso en
  procesamiento"*, sección *Error 45*.
- **1.12** — El modal de retención se abre **siempre en la pestaña *Retención***, tanto al
  crear una nueva como al cargar una existente (desde el listado, desde la pestaña
  *Retenciones* de una compra o desde una liquidación). Antes, si el usuario había dejado
  activa *Asiento contable* o *SRI* al cerrar, la siguiente retención se abría en esa
  pestaña y no en el detalle.
- **1.11** — Corregido el **PDF** de las retenciones con muchas líneas. Cuando el detalle
  no cabía en una página, cada línea siguiente abría una página nueva casi vacía (41
  líneas daban 3 páginas; 46, 8). Ahora el detalle sigue en la página siguiente con el
  encabezado de la tabla repetido, y ni el recuadro de totales ni las observaciones se
  parten entre dos páginas: antes el *TOTAL RETENIDO* o el título *Observaciones* podían
  quedar solos. Además, el concepto de una línea ya no puede montarse sobre la
  siguiente (pasaba con algunos textos en mayúsculas).
- **1.10** — El **PDF** y el **formulario** de la retención muestran ahora el campo
  **"RUC Proveedor"** (Resolución NAC-DGERCGC26-00000027) en la información adicional,
  igual que la factura de venta. El XML ya lo enviaba al SRI en las retenciones creadas
  desde que se incorporó el campo, pero el comprobante impreso —el que recibe el
  proveedor por correo— y la pantalla no lo mostraban.
- **1.9** — El envío al SRI ahora comprueba que la **fecha de emisión sea la de hoy**,
  como ya hacían factura de venta, factura de reembolso y liquidación de compra. Antes
  la retención salía hacia el SRI con cualquier fecha y era el propio SRI quien la
  rechazaba. El aviso dice qué fecha tiene y cuál debe tener.
- **1.8** — El **porcentaje lo decide el catálogo**. Si el código tiene una tarifa
  definida, el campo queda bloqueado y no se admite otro valor; si está en 0, el
  concepto es de porcentaje variable —dividendos, pagos al exterior— y se escribe el
  que corresponda. Con esto se corrige además que los códigos que **no retienen**
  (el 332 y los otros 27 conceptos informativos del catálogo) se rechazaran al guardar.
  Una tarifa reformada por el SRI se corrige ahora en Configuración → Retenciones SRI,
  no retención por retención.
  Además, cada aviso muestra la **norma en la que se apoya** (artículo de la ley o
  número de resolución del SRI), para poder revisarla antes de aceptarlo.
- **1.7** — El módulo comprueba ahora los requisitos de fondo de una retención, en
  dos niveles: lo que la haría inválida ante el SRI **impide guardar** (código
  inexistente o de otro impuesto, base mayor que la del documento de sustento —el
  caso típico: retener el IVA sobre el subtotal—, documento de otro proveedor,
  retención a la propia empresa, fecha futura, período contable cerrado); lo que
  es criterio tributario **se avisa y se confirma**, y hasta que se acepta no se
  guarda nada (fuera del plazo de cinco días hábiles, porcentaje distinto al del
  catálogo, código no vigente, base de renta bajo USD 50, retención parcial del
  IVA). Lo aceptado queda registrado junto a la retención.
  Antes, el plazo de cinco días era un bloqueo que impedía registrar cualquier
  retención atrasada; ahora se cuenta en días hábiles —como dice la ley— y se
  puede continuar tras confirmarlo.
  Al emitir desde una compra se arrastra también el **tipo de documento**: si la
  compra era una liquidación o una nota de débito, la retención salía marcada
  como factura.
  El período fiscal se recalcula siempre desde la fecha de emisión.
  Además, el módulo respeta ahora el **cierre contable**: no se puede emitir,
  modificar, anular ni eliminar una retención cuyo período esté cerrado. Antes no
  se comprobaba en ninguna de las cuatro operaciones.
- **1.6** — Al enviar al SRI, cuando el servicio del SRI responde algo que no es su
  formato normal (una falla interna, una página de mantenimiento o una respuesta
  vacía), el aviso y el historial SRI quedaban en "devuelta con errores" sin ningún
  motivo. Ahora siempre se muestra qué respondió el SRI y se indica que se trata de
  una intermitencia del servicio y no de un rechazo del comprobante.
  Además, el envío ya no sigue la redirección que a veces devuelve el frente del SRI
  (era lo que terminaba en "No fue posible comunicarse con los servidores del SRI")
  y reintenta hasta tres veces antes de rendirse; ese mensaje ya no muestra el
  detalle técnico de la conexión.
- **1.5** — Corregido el envío automático del correo al autorizar. Cuando el SRI
  ya tenía la retención autorizada de un intento anterior (el caso típico: el
  primer envío queda "en procesamiento" y el segundo la encuentra resuelta), la
  retención quedaba autorizada pero sin correo enviado y sin asiento contable.
  Ahora ese camino hace lo mismo que una autorización directa.
- **1.4** — Corregido el buscador del listado: los filtros `monto:`, `total:`, `renta:`,
  `iva:` e `isd:` apuntaban a columnas que no existen en la tabla y rompían la búsqueda
  con un error de base de datos. Ahora `monto:` y `total:` usan el total retenido, y
  `renta:`, `iva:` e `isd:` se calculan desde el detalle de la retención.
- **1.3** — La unicidad del documento de sustento ahora considera al **proveedor**:
  antes bastaba con que otro proveedor tuviera una factura con el mismo número para
  que el sistema bloqueara la retención. Se aplica también al editar un borrador, no
  bloquean ya las retenciones de otro ambiente, y el mensaje dice cuál es la retención
  que ocupa el documento.
- **1.2** — El código de retención se puede buscar desde las columnas Código,
  Concepto o % Ret., y la búsqueda cubre todas las columnas del catálogo. La lista
  avisa cuando hay códigos que coinciden pero no están vigentes a la fecha de emisión.
- **1.1** — Nuevo botón Excel en el documento de la retención (junto a PDF y XML).
- **1.0** — Versión inicial.
