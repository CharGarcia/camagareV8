---
titulo: Guías de remisión
resumen: Documento electrónico que ampara el traslado de mercadería entre dos puntos.
categoria: Ventas
ruta_modulo: modulos/guias_remision
tipo: modulo
visibilidad: todos
etiquetas: personalizar guia, color de la guia, firma del transportista, diseño del pdf, guia de remision, secuencial ya existe, secuencial repetido, guardada con otro numero, guias, traslado, transporte, envio, placa, transportista, sri, mercaderia en transito, ride, pdf, imprimir guia, guia desde transferencia, traslado entre bodegas, traslado entre establecimientos, buscar guia, buscador, filtros, filtrar guias, buscar por producto, filtro de fechas, chips, aparecen documentos que no busque, resultados que no corresponden, la busqueda trae otros documentos, aviso, avisos, novedad sri, documentos con novedad, devuelto, no autorizado, pendientes de enviar, borrador, borradores, guia eliminada, restaurar guia, recuperar guia eliminada, estado:eliminada, numero saltado, se salto un numero, error 45, secuencial registrado, sin documento de sustento, numero de documento de sustento, fecha invalida, fecha del documento de sustento, mensajes del sri, error 35, archivo no cumple estructura xml, codigointerno, linea sin codigo, historial de envios, informacion, quien creo, quien modifico, auditoria, falta completar un campo, campo obligatorio, campo vacio, texto gris, placeholder, ejemplo en el campo, cursor en el campo
version: 1.25
orden: 55
estado: activo
---

La **guía de remisión** es el documento electrónico que respalda el traslado de
mercadería: quién la envía, quién la recibe, quién la transporta y en qué
vehículo. Se envía al SRI como cualquier otro comprobante electrónico.

## Antes de emitirla

Necesita tener registrados:

- El **cliente** que recibe la mercadería (destinatario).
- El **transportista**, con su identificación.
- El establecimiento, punto de emisión y secuencial configurados.

## Cómo se emite

1. Pulse **Nuevo**.
2. Elija **establecimiento** y **punto de emisión**; revise el **secuencial**.
3. Seleccione el **destinatario**.
4. Seleccione el **transportista** e ingrese la **placa** del vehículo.
5. Indique la **fecha de emisión** y la **fecha de inicio del transporte**.
6. Añada los productos que se trasladan.
7. Guarde y envíe al SRI.

### Valores que se completan solos en una guía nueva

Al crear una guía, tanto desde el módulo como desde el modal de Facturas de
Venta, el sistema propone:

| Campo | Valor propuesto |
|-------|-----------------|
| Motivo traslado | `VENTA` |
| Punto de partida | Dirección del establecimiento de la serie elegida (cambia si cambia la serie) |
| Punto de llegada (destino) | Dirección del cliente seleccionado |
| Ruta | Dirección del cliente seleccionado |

Son solo propuestas: si escribe otro texto, el sistema no lo vuelve a pisar
aunque cambie de cliente o de serie. Los favoritos de campo tienen prioridad
sobre estos valores.

### Crear el cliente o el transportista sin salir de la guía

Si el destinatario o el transportista todavía no existen, no hace falta ir a
sus módulos: en la **barra superior del modal** de la guía hay dos botones,
**Registrar nuevo cliente** (ícono de persona) y **Registrar nuevo
transportista** (ícono de camión), igual que en Facturas de Venta. Abren la
ficha correspondiente encima de la guía y, al guardarla, el registro nuevo
queda **seleccionado automáticamente** como destinatario o transportista (en
el caso del transportista también se copia su placa si el campo estaba vacío).

Cada botón aparece solo si el usuario tiene permiso de **crear** en
**Clientes** o en **Transportistas**, respectivamente.

### Guía enviada al SRI: solo lectura

Una vez que la guía se envió al SRI (autorizada, no autorizada, devuelta o
anulada) **ya no se puede editar**, igual que las facturas de venta: todos los
campos, las líneas de productos y la información adicional quedan bloqueados y
desaparecen los botones **Guardar**, **Agregar línea** y los de crear cliente o
transportista. El servidor aplica la misma regla, así que no hay forma de
modificarla desde otra pantalla. Solo se editan las guías en **borrador**.

## Correo al destinatario y al transportista

Al quedar **autorizada** por el SRI, la guía se envía por correo (XML y PDF)
si la empresa tiene activo el **envío automático** en su configuración de
correo. Los destinatarios son el **correo del cliente** (destinatario de la
mercadería) **y el correo del transportista**, tal como constan en sus fichas;
si alguna ficha tiene varios correos separados por coma, se envía a todos.

Para reenviarla en cualquier momento, en la barra superior del modal está el
botón **Enviar por correo** (ícono de sobre), disponible solo en guías
autorizadas. Propone esos mismos correos y permite editarlos antes de enviar.

El listado muestra la columna **Correo** (Pendiente / Enviado); para ver solo
las pendientes o las enviadas use el filtro **Correo** de la ventana de filtros
(ver *Buscar y filtrar el listado*).

## Documento de sustento

Es la factura (o el comprobante) que respalda el traslado. Escriba el número en
**Número documento** y elija uno de la lista: al seleccionarlo se completan
solos el **tipo**, la **fecha del documento** y su **número de autorización**, y
además se cargan el cliente, las direcciones y los productos de esa factura.

Si escribe el número a mano, indique también la **fecha doc. sustento**: el SRI
la exige en el XML y es la que aparece en el RIDE junto al número.

### Con o sin documento de sustento

| Tipo doc. sustento | Qué pide el sistema |
|--------------------|---------------------|
| Un tipo elegido (Factura, Liquidación, Nota de crédito…) | **Número documento** (formato `000-000-000000000`) y **Fecha doc. sustento** obligatorios (llevan asterisco rojo). La fecha no puede ser posterior a la fecha de salida. |
| **- Sin documento sustento -** | Nada: número y fecha se bloquean y se vacían, y la guía viaja al SRI sin datos de sustento. |

Antes, una guía con tipo *Factura* (el valor que trae una guía nueva) pero sin
número se guardaba igual y el SRI la devolvía con un error de **fecha
inválida**. Ahora no deja guardarla, y si una guía antigua quedó así, el botón
**Enviar al SRI** avisa qué falta antes de enviarla.

## Fechas de la guía

Deben ir en orden: **emisión → salida → llegada**. La fecha de salida no puede
ser anterior a la de emisión, y la de llegada no puede ser anterior a la de
salida (pueden ser el mismo día). El modal ya no deja elegir fechas fuera de ese
orden y el sistema lo vuelve a comprobar al guardar.

La **fecha de salida** es además la que el SRI toma como fecha del comprobante,
así que al enviar debe ser hoy o posterior.

## Anular una guía

Solo se anulan las guías **autorizadas**: en el resto de estados el botón no
aparece, y una guía en borrador se descarta eliminándola.

La anulación se hace primero en el **portal del SRI**; aquí solo se refleja. Si
el SRI todavía reporta la guía como autorizada, el sistema no deja anularla y lo
avisa. El plazo es hasta el **día 7 del mes siguiente** al de emisión (o el
siguiente día hábil), igual que en las facturas de venta.

## Datos obligatorios

| Campo | Regla |
|-------|-------|
| Establecimiento y punto de emisión | Obligatorios |
| Secuencial | Obligatorio |
| Destinatario | Obligatorio |
| Transportista | Obligatorio |
| Placa del vehículo | Obligatoria |
| Fecha de emisión | Obligatoria |
| Fecha de inicio de transporte | Obligatoria |
| Número y fecha del documento de sustento | Obligatorios si se eligió un tipo de documento de sustento |
| Fecha de fin de transporte | Obligatoria |
| Dirección de partida, dirección de destino, motivo y ruta | Obligatorios |
| Código del establecimiento de destino | Obligatorio |
| Productos | Al menos una línea con descripción |

### Si falta un campo al guardar

Cuando falta un dato obligatorio, el aviso indica cuál es y, al cerrarlo, **el
cursor queda en ese campo**, resaltado en rojo hasta que lo complete. Si el
campo está en otra pestaña del modal, se vuelve sola a la pestaña de la guía.

El texto gris que se ve dentro de un campo vacío (por ejemplo `ABC-1234` en la
placa o `001` en el código de establecimiento de destino) es solo un **ejemplo
del formato**, no un dato ya ingresado: hay que escribirlo.

## El PDF de la guía (RIDE)

El botón **PDF** del modal **descarga** el RIDE (archivo
`guia_remision_001-001-000000123.pdf`) con el mismo diseño de los demás
comprobantes electrónicos (factura, nota de crédito, retención):

- **Encabezado**: el logo del **establecimiento** que emite la guía —el mismo
  que se configura en Empresa → Establecimientos y que sale en la factura; si no
  hay ninguno se imprime *SIN LOGO*—, datos del emisor
  (nombre comercial, razón social, dirección matriz y de sucursal, contribuyente
  especial, obligado a llevar contabilidad, agente de retención y régimen RIMPE)
  y, a la derecha, RUC, número de la guía, número de autorización, fecha y hora
  de autorización, ambiente, tipo de emisión y la clave de acceso con su código
  de barras.
- **Transportista y traslado**: nombre del transportista y, debajo, su
  **correo** (si en su ficha hay varios correos, se imprimen uno por línea);
  luego identificación, placa, fechas de inicio y fin del transporte y punto
  de partida.
- **Destinatario**: nombre, identificación, punto de llegada, motivo del
  traslado, ruta, documento aduanero, código de establecimiento de destino y el
  documento de sustento (tipo, número, fecha y autorización) cuando se registró.
- **Detalle**: código principal, código auxiliar, cantidad y descripción.
- **Pie**: información adicional, observaciones y el mensaje personalizado que
  la empresa haya configurado para sus PDF.

La clave de acceso, el número y la fecha de autorización se toman de la guía; si
esas columnas están vacías pero la guía tiene guardado el sobre del SRI, se leen
de ahí. Una guía que nunca se envió al SRI no tiene autorización que mostrar: el
código de barras aparece solo cuando existe clave de acceso.

Las plantillas del diseñador ya no se usan para las guías; el formato se ajusta como
indica la sección siguiente.

## Personalizar el PDF

Cada empresa puede cambiar el modelo, el color y el logo del PDF de la guía,
ocultar el código auxiliar, el correo del transportista u otros datos, y agregar
textos propios, código QR y firmas (por ejemplo, *Transportista* y *Destinatario*)
en [Plantillas PDF → Personalizar](modulos/plantillas-pdf). El XML que va al SRI
no cambia.

## Exportar a Excel

Junto al botón **PDF** hay un botón **Excel** que descarga el mismo comprobante
en formato `.xlsx` (archivo `Guia_Remision_001-001-000000123.xlsx`). Como una
guía de remisión no tiene totales monetarios —es un documento de transporte, no
de venta—, el Excel muestra: fecha de emisión, estado, destinatario, direcciones
de partida y destino, motivo del traslado, ruta, transportista, placa y fechas
de inicio/fin de transporte, seguido del detalle de productos y cantidades
transportadas, y la información adicional si la guía la tiene. Ambos botones
solo aparecen en una guía ya guardada.

## Buscar y filtrar el listado

Arriba de la tabla hay un solo grupo: el botón del **embudo**, el cuadro de
búsqueda y los botones de columnas, PDF y Excel.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en las columnas de la guía: número,
secuencial, fecha de emisión, destinatario, RUC / cédula, transportista, placa,
motivo, fecha de inicio y usuario. Además busca en la identificación del
transportista, el documento de sustento, las direcciones de partida y destino,
la ruta y las observaciones. Puede escribir varias palabras en cualquier orden y
no importan mayúsculas ni tildes. Para limpiar, borre el texto o pulse Escape
en el cuadro. Mientras busca, aparece un **círculo girando** al final del
cuadro y la tabla se ve atenuada.

**Lo que NO entra en la búsqueda libre, y dónde buscarlo.** Para que el cuadro
devuelva solo guías donde se vea por qué coinciden, estos datos se consultan en
la ventana de filtros (botón del embudo):

| Dato | Dónde se busca |
|------|----------------|
| Clave de acceso y N° de autorización | Pestaña *Guía* |
| Productos transportados (código y descripción) | Pestaña *Búsqueda por detalle* |
| Estado y Correo | Pestaña *Guía* |

En un comprobante electrónico la clave de acceso y el número de autorización son
el mismo número de 49 dígitos, que lleva dentro la fecha, el RUC y el número del
documento. Al escribir un número de documento en el cuadro aparecían guías ajenas
cuya clave contenía por casualidad esa secuencia; ahora ese número solo encuentra
la guía que realmente lo tiene.

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios,
en dos pestañas. Llene los que necesite y pulse **Aplicar**; nada se aplica
hasta ese momento. La ventana solo se cierra con la X, Cancelar, Aplicar o
Limpiar filtros.

**Pestaña Guía** (datos de la cabecera):

| Bloque | Filtros |
|--------|---------|
| Documento | Fecha de emisión (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), estado (borrador, autorizado, anulado), correo (enviado o pendiente), serie, N° guía, secuencial, usuario que registró, fecha de autorización, clave de acceso |
| Traslado | Fecha de inicio y de fin del transporte, transportista, placa, motivo, dirección de partida, dirección de destino, ruta |
| Documento sustento | N° del documento de sustento y su fecha |
| Destinatario | Destinatario, RUC / cédula |

Los selectores *Usuario que registró* y *Transportista* listan solo a quienes
ya aparecen en guías de la empresa, y *Serie* solo las series con guías
guardadas.

**Pestaña Búsqueda por detalle** (lo que hay dentro de la guía). Es un único cuadro,
**Buscar libremente dentro de las guías**: escriba un producto, un código, una
cantidad o un dato de la información adicional, y aparece la lista de **cada
línea que coincide** con la guía a la que pertenece (número, fecha,
destinatario, transportista y estado). Un clic en la fila deja el listado
mostrando solo esa guía; el ícono de la derecha la abre directamente.

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**. La **×** quita solo ese filtro, y con el cuadro vacío la tecla
**Retroceso** quita el último.

### Abrir el listado desde los avisos de la barra superior

Los avisos de la barra superior llevan directo a los documentos de los que hablan,
con el listado ya filtrado:

- **Documentos con novedad del SRI** (ícono rojo de alerta) → *Guías de remisión*: el listado
  se abre con el filtro **Novedad SRI: Devuelto / no autorizado / con error**, es
  decir, las guías cuyo último envío al SRI fue devuelto, no autorizado o terminó
  con error. Son las que hay que corregir y volver a enviar.
- **Pendientes de enviar al SRI** (ícono amarillo de guías en borrador): el listado
  se abre con el filtro **Estado: Borrador**, las guías guardadas que todavía no se
  han enviado al SRI.

El filtro aparece como una etiqueta dentro del cuadro de búsqueda; quítela con la
**×** para volver a ver todo el listado. El filtro **Novedad SRI** también se puede
elegir a mano en la ventana de filtros (pestaña *Guía*, bloque *Documento*). Si su
usuario solo ve sus propios registros, el aviso cuenta los de toda la empresa pero el
listado muestra solo los suyos.

## Número saltado: guía eliminada que ya pasó por el SRI

La regla es la misma para todos los comprobantes electrónicos: ver
[Comprobantes eliminados y números del SRI](../conceptos/comprobantes-eliminados-y-secuenciales.md).

El número de una guía nueva no siempre es "la última + 1". Qué pasa con el número
de una guía eliminada depende de lo **último** que respondió el SRI:

| Último resultado del SRI | ¿Se vuelve a usar el número? |
|---|---|
| Nunca se envió, **DEVUELTA** o **NO AUTORIZADA** | Sí: la siguiente guía nueva lo toma. |
| **RECIBIDA** o **EN PROCESAMIENTO** (sin resolver) | No: el SRI todavía puede autorizarla. Se salta. |
| **AUTORIZADA** | No: el número ya es de ese comprobante. Se salta. |

Cuando se salta un número, una guía nueva con ese número sería rechazada con
*«ERROR 45 SECUENCIAL REGISTRADO»*, por eso el sistema propone el siguiente libre.
Para revisar qué guía se eliminó con un número que falta, o para recuperarla, el
superadministrador usa el listado de este módulo con `estado:eliminada` (ver
abajo); los demás usuarios deben pedírselo. Esto vale también para las guías
creadas desde **Facturas de Venta**.

### Ver y restaurar guías eliminadas desde el listado

El superadministrador puede ver las guías eliminadas escribiendo en el buscador:

```
estado:eliminada
```

Aparecen **todas** las guías eliminadas del ambiente actual, hayan pasado o no por
el SRI, atenuadas, con el número tachado y dos etiquetas: **Eliminada** y lo que
pasó con ella en el SRI (**No enviada al SRI**, **SRI: NO AUTORIZADA**, **SRI:
RECIBIDA**, etc.). El filtro se combina con los demás, por ejemplo
`estado:eliminada serie:001-001`. Para los demás usuarios no muestra nada.

Al hacer clic en una fila se pide confirmación y la guía se **restaura como
borrador** con su mismo número; el listado se actualiza solo. Qué tener en cuenta:

- Solo se restauran guías que se eliminaron **en borrador**. Una guía **anulada**
  que luego se eliminó no se restaura.
- No se restaura si su **período contable está cerrado** o si otra guía vigente de
  la misma serie y ambiente ya usa ese número (pasa con las que nunca llegaron al
  SRI o quedaron NO AUTORIZADAS: su número queda libre y la siguiente guía lo toma).
- La restauración queda en el registro de auditoría (acción *RESTAURAR*).

## Pestaña SRI: mensajes del SRI

El **Historial de envíos** muestra cada intento con su fecha y hora
(`dd-mm-aaaa hh:mm:ss`), el ambiente (**PRUEBAS** o **PRODUCCIÓN**) y el
resultado (*Enviando*, *Recibida*, *Devuelta*, *Autorizado*, *No autorizado*,
*En proceso*). Cuando el SRI rechaza la guía se listan **todos sus errores** con
el código, el mensaje y la **información adicional**, que es donde el SRI
explica la causa real (por ejemplo, qué fecha o qué campo no acepta). La misma
lista sale en el aviso que aparece al pulsar **Enviar al SRI**, y el historial se
actualiza solo después de cada intento.

## Pestaña Información

Visible solo para **administradores y superadministradores** (niveles 2 y 3).
Muestra, en modo de solo lectura, quién creó y quién modificó la guía (con fecha
y hora) y la línea de tiempo de sus acciones (crear, modificar, anular,
eliminar). Se puede ocultar por usuario desde el selector de pestañas del modal.
Como la guía no mueve inventario, no tiene sección de movimientos de stock.
Detalle en la guía *Pestaña Información*.

## La guía no mueve inventario

Emitir una guía **no descuenta stock**: solo ampara el traslado. El movimiento de
inventario lo genera el documento que corresponda (la factura de venta, o el
traslado entre bodegas).

## Errores frecuentes

- **«Guía guardada con otro número»**: el número que mostraba la pantalla lo usó otra
  guía de la misma serie mientras usted la llenaba. El sistema tomó el siguiente libre
  y le dice cuál quedó; no hay que hacer nada. Antes salía *"El número de secuencial ya
  existe para este punto de emisión"* y había que recargar.
- **"Ingrese la placa del vehículo transportista"**: es obligatoria aunque el
  transporte sea propio.
- **"Seleccione el transportista"**: regístrelo primero en Transportistas o con
  el botón **Registrar nuevo transportista** de la barra del modal.
- **"La fecha de inicio de transporte ya pasó"**: el SRI toma esa fecha como la
  fecha del comprobante —es la que va dentro de la clave de acceso—, así que
  debe ser hoy o posterior. Corríjala en la guía y vuelva a enviar.
- **El SRI responde "error en la estructura de la clave de acceso"**: la clave
  dejó de corresponder con los datos de la guía. Al enviar se recalcula sola;
  si el error persiste, revise que la fecha de inicio de transporte sea válida.
- **"Ingrese el número del documento de sustento o elija «Sin documento sustento»"**:
  eligió un tipo de documento de sustento pero no escribió su número. Complételo
  (con su fecha) o cambie el tipo a *Sin documento sustento*.
- **El SRI responde "[35] ARCHIVO NO CUMPLE ESTRUCTURA XML … codigoInterno"**: una
  línea del detalle no tenía código (concepto escrito a mano o línea de una
  factura sin producto). Ya no ocurre: si la línea no tiene código se usa el del
  producto vinculado y, si tampoco hay, la guía se envía sin código en esa línea
  (el SRI lo permite). Basta con volver a pulsar **Enviar al SRI**.
- **El stock no bajó al emitir la guía**: es correcto, la guía no mueve
  inventario.

## Guía a partir de una transferencia de inventario

Si el traslado corresponde a una **Transferencia de Inventario entre
establecimientos**, no hace falta volver a escribir el detalle: en el documento
de la transferencia hay un botón **Guía de remisión** que abre este módulo con la
fecha, el motivo, las direcciones de partida y destino y los productos ya
cargados. Solo queda completar el **destinatario**, el **transportista** y la
**placa**, y emitirla como cualquier otra guía.

## Historial de cambios

- **1.25** (22-12-2026) — La personalización del PDF suma tipo de hoja, tamaño de letra, ancho de columnas, cambio de lado y orden de los cuadros, y más datos que se pueden quitar.
- **1.24** (22-12-2026) — El PDF se puede personalizar por empresa en *Plantillas PDF → Personalizar*. Sin personalizar, sale igual que antes.
- **1.23** (22-12-2026) — PDF: el código de barras de la clave de acceso queda centrado dentro de su recuadro; antes se salía por los lados.
- **1.22** — Al **enviar al SRI**, si en la misma serie hay números **anteriores sin autorizar** (borradores, devueltos o no autorizados) o números libres por debajo, aparece el aviso *Hay secuenciales anteriores sin autorizar* con la lista (los del mismo mes, resaltados). Solo avisa: se puede continuar o cancelar. Ver el artículo *Comprobantes eliminados y números del SRI*.
- **1.21** — Al guardar con un **campo obligatorio vacío**, el aviso deja el cursor en ese campo y lo resalta en rojo (antes el texto de ejemplo del campo hacía creer que ya estaba lleno). La revisión se hace antes de enviar al servidor.

- **1.20** — **Documento de sustento**: si se elige un tipo, el número y la fecha son obligatorios; con *Sin documento sustento* no se piden y no viajan al SRI (antes la guía se enviaba con el tipo y sin número, y el SRI la devolvía por fecha inválida). La **pestaña SRI** muestra ahora el detalle completo de cada error del SRI (código, mensaje e información adicional), el ambiente y la fecha y hora correctas (antes salía «Invalid Date»). Nueva **pestaña Información** (niveles 2 y 3). Las líneas **sin código** ya no hacen que el SRI devuelva la guía con el error 35 (*codigoInterno*): se usa el código del producto o se omite. Al cargar los productos desde una factura, las líneas sin producto del catálogo toman el código que tenía la factura.

- **1.19** — En el listado, la columna que muestra el estado ante el SRI (borrador, autorizado, anulado…) se llama ahora **Estado SRI** (antes solo «Estado»), igual en el selector de columnas, el filtro y las exportaciones a PDF y Excel, para no confundirla con el estado de pago o de correo.
- **1.18** — Se quitó el aviso del triángulo amarillo junto al Secuencial (números omitidos): su consulta hacía lento el sistema. Los documentos eliminados se siguen viendo y restaurando desde el listado con `estado:eliminada`.
- **1.17** — Cuando una guía nueva **salta un número** porque el SRI ya tiene registrada una guía eliminada con ese número, aparece un **triángulo amarillo** junto al Secuencial que lo explica. El **superadministrador** puede ver las guías eliminadas con `estado:eliminada` en el buscador y **restaurarlas como borrador** con su mismo número (también desde el aviso del número saltado). Ver *Número saltado: guía eliminada que ya pasó por el SRI*.
- **1.16** — Al **guardar una guía nueva**, el número se reserva en ese momento. Si otra persona de la misma serie ya usó el que mostraba la pantalla, la guía se guarda con el **siguiente libre** y aparece el aviso *«Guía guardada con otro número»*, en vez de rechazarse con *"El número de secuencial ya existe"*.
- **1.15** — La cantidad del detalle se muestra con los decimales del **establecimiento de la serie** elegida (antes, los del primer establecimiento de la empresa). El PDF, el XML y el correo ya usaban el establecimiento de la guía; ahora, en guías antiguas sin establecimiento guardado, lo toman de su punto de emisión.
- **1.14** — Al crear un **transportista** desde la guía, su ficha se cierra sola y queda seleccionado en la guía. Editar un cliente o transportista existente ya no cambia el de la guía.
- **1.13** — Al hacer clic en los avisos de la barra superior (*Documentos con novedad
  del SRI* y documentos en borrador pendientes de enviar) el listado se abre ya
  filtrado con esos documentos. Nuevo filtro **Novedad SRI** en la ventana de filtros.
- **1.12** — En la ventana de filtros, la pestaña *Detalles* se llama ahora
  **Búsqueda por detalle**, y la ventana ya no tiene barra de desplazamiento
  vertical propia: se muestra completa.
- **1.11** — El botón **PDF** del documento pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **1.10** — Corregido: al buscar un **número de documento** en el cuadro aparecían
  también documentos que no lo tenían. La búsqueda libre miraba dentro de la **clave de
  acceso** (49 dígitos, que llevan la fecha, el RUC y el número del documento) y cualquier
  número corto caía ahí por casualidad. Ahora la clave se consulta en la ventana de
  filtros,
  junto con el **número de autorización**; los **productos transportados** pasan a la
  pestaña *Detalles*, que sí muestra qué línea coincidió.

- **1.9** — Nuevo buscador del listado: el cuadro ya no despliega sugerencias;
  lo que se escribe se busca en las columnas de la guía (y en direcciones,
  ruta, documento de sustento, clave de acceso y productos), salvo Estado y
  Correo. Los filtros pasan a una **ventana propia** (botón del embudo, se
  aplican con *Aplicar*) con dos pestañas: **Guía** (filtros por campo, con
  criterios nuevos: N° guía, usuario y transportista como lista, fecha de
  autorización, clave de acceso, fin del transporte, direcciones, ruta,
  documento de sustento y RUC del destinatario) y **Detalles** (búsqueda dentro
  de los productos y la información adicional). El filtro de estado ya no
  ofrece *No autorizado* ni *Devuelta*, que las guías nunca toman. Los filtros
  activos se ven como etiquetas dentro del cuadro y la tabla se atenúa mientras
  carga.
- **1.8** — Al elegir el transportista, debajo de su nombre se muestra ahora su
  **correo** junto a la identificación y la placa; el RIDE imprime el correo
  debajo del nombre del transportista (varios correos, uno por línea) y las
  plantillas personalizadas cuentan con el campo `{gr_transportista_email}`.
  Al abrir una guía cuyo documento de sustento es una factura del sistema y no
  tiene grabada la **fecha del documento de sustento** (o su autorización), se
  completan desde la factura, tanto en el formulario como en el RIDE; al
  guardar la guía quedan registradas. Se corrige además que, al reabrir una
  guía guardada, la identificación del transportista aparecía vacía.
  El correo automático tras la autorización va ahora **también al
  transportista** (antes solo al cliente); se agrega el botón **Enviar por
  correo** en el modal y la columna **Correo** (con filtro `correo:`) en el
  listado. Una guía que ya se envió al SRI queda **totalmente en solo lectura**
  (antes algunos campos, como la fecha del documento de sustento, seguían
  editables y una guía nueva abierta después heredaba los controles
  bloqueados). Al crear la guía **desde el modal de Facturas de Venta**, la
  **fecha del documento de sustento** se completa con la fecha de la factura
  (antes quedaba vacía) y se copian también la dirección y el correo del
  cliente. Toda guía nueva propone **motivo VENTA**, **partida** = dirección
  del establecimiento y **destino** y **ruta** = dirección del cliente, sin
  pisar lo que el usuario escriba a mano.
- **1.7** — La barra superior del modal se ve también en una guía **nueva** e
  incluye los botones **Registrar nuevo cliente** y **Registrar nuevo
  transportista** (según permiso de crear en cada módulo). El registro creado
  queda seleccionado en la guía al guardarlo.
- **1.6** — La guía se puede precargar desde una **Transferencia de Inventario**
  entre establecimientos (productos, direcciones y motivo ya cargados).
- **1.5** — Nuevo botón **Excel** junto al de PDF en el modal: descarga el mismo
  comprobante en `.xlsx`, adaptado a un documento de transporte (sin totales
  monetarios): cabecera de traslado, transportista y detalle de productos/cantidades.
- **1.4** — Las fechas se validan en orden (emisión → salida → llegada) y el
  modal impide elegirlas fuera de ese orden. **Anular** queda disponible solo
  para guías autorizadas y comprueba contra el SRI que ya no lo estén, igual que
  en factura de venta. Al enviar, la clave de acceso se recalcula si quedó
  desfasada y se avisa si la fecha de salida ya pasó.
- **1.3** — Corregida la clave de acceso: lleva la **fecha de inicio del
  transporte** (la que el SRI considera fecha del comprobante en una guía) y el
  **ambiente** de la empresa, que antes el formulario fijaba siempre en
  «pruebas». La clave se regenera al editar el borrador conservando su código
  numérico. El XML incluye ahora agente de retención, régimen RIMPE y
  contribuyente especial del emisor, como el resto de comprobantes. Los errores
  que devuelve el SRI se muestran completos y sin entradas vacías.
- **1.2** — El documento de sustento guarda ahora su **fecha de emisión** y su
  **número de autorización** (se completan solos al elegir la factura), y el
  RIDE los imprime. La clave y la fecha de autorización se recuperan del sobre
  del SRI cuando faltan en la guía. En Información Adicional siempre hay una
  línea lista para escribir.
- **1.1** — El PDF pasa a usar el diseño estándar del sistema (mismo encabezado
  que factura y nota de crédito, con logo, datos del emisor, autorización y
  código de barras). Se añaden los bloques de transportista, destinatario y
  documento de sustento, y el mensaje personalizado de la empresa.
- **1.0** — Versión inicial.
