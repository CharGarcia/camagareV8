---
titulo: Plantillas PDF
resumen: Diseño de los documentos impresos: facturas, comprobantes, cheques.
categoria: Configuración de empresa
ruta_modulo: modulos/plantillas-pdf
tipo: modulo
visibilidad: admin
etiquetas: tamaño de hoja de la proforma, media hoja recibo, ancho de columnas nota de credito, letra grande guia, mover totales, mover cuadros, cambiar de lado, totales a la izquierda, logo a la derecha, orden de los cuadros, distribucion, tipo de hoja, tamaño de papel, carta, oficio, media hoja, a5, horizontal, ancho de columnas, letra mas grande, quitar sin logo, quitar vendedor de la factura, quitar plazo, que diseño usa la factura, saber si esta personalizado, documentos personalizados, diseño estandar, personalizar guia de remision, color de la guia, firma del transportista, personalizar liquidacion de compra, personalizar retencion, color de la retencion, diseño de retencion, personalizar recibo, color del recibo, quitar subsidio del recibo, hoja en blanco de mas, personalizar proforma, personalizar nota de credito, color de la proforma, diseño de proforma, diseño de nota de credito, aceptado por el cliente, plantillas pdf, diseno de factura, formato de impresion, cheques, calibrar, membrete, personalizar documento, banco, plantilla por banco, plantilla original, tipos de documento, diseñador, personalizar factura, color de la factura, modelo de factura, logo mas grande, mover logo, ocultar columna, quitar columna, orden de columnas, cuentas bancarias en la factura, texto al pie, condiciones, codigo qr en la factura, firma recibi conforme, numero de pagina, cambiar diseño de factura, vista previa, no puedo activar plantilla de factura, buscar plantilla, filtrar plantillas, filtros, embudo, plantilla activa, borrador
version: 1.15
orden: 30
estado: activo
---

Este módulo controla **cómo se ven los documentos impresos** de la empresa: 17
tipos de documento en total (factura, cheque, comprobantes de ingreso/egreso,
retenciones, guía de remisión, y más — ver la lista completa más abajo).

## Para qué se usa

- **Personalizar la factura, la proforma, la nota de crédito, el recibo de venta,
  la liquidación de compra, la retención en compras y la guía de remisión**: modelo, color, logo,
  columnas y textos propios, con vista previa (ver *Personalizar factura y otros
  documentos*).
- Ajustar el diseño de los demás documentos al papel membretado de la empresa.
- **Calibrar la impresión de cheques**, que es el caso más delicado: los campos
  tienen que caer exactamente en las casillas preimpresas del talonario.
- Personalizar comprobantes internos (egresos, ingresos, consignaciones,
  retenciones…) que antes solo tenían un diseño fijo de fábrica.

## Personalizar factura y otros documentos

Documentos disponibles: **factura, proforma, nota de crédito, recibo de venta,
liquidación de compra, retención en compras y guía de remisión**.

El botón **Personalizar** permite elegir el documento; las pestañas de arriba
cambian de uno a otro. **Cada documento guarda su propio diseño**: cambiar la
factura no cambia la proforma. La pantalla muestra las opciones a la
izquierda y una **vista previa** a la derecha, que se actualiza sola. Nada cambia
en los documentos hasta pulsar **Guardar**.

| Opción | Qué permite |
|---|---|
| Modelo | *Clásico* (el de siempre), *Moderno* (líneas suaves y títulos de color), *Compacto* (letra más pequeña, entran más ítems) y *Con franja* (franja de color en cada hoja). |
| Color de los títulos | Un color de la lista o cualquier otro. La letra se pone blanca o negra sola para que se lea. |
| Letra y logo | Tipo de letra, tamaño y posición del logo. El logo se carga en los datos de la empresa. |
| Columnas de los ítems | Cambiar el título (hasta 20 letras) y el orden, y ocultar *Cód. Auxiliar*, *Detalle Adicional* o *Descuento*. En la proforma: *Código*, *Descuento* o *IVA*. En el recibo, también los códigos. En la liquidación: *Det. Adicional* o *Desc.* En la guía: *Cod. Auxiliar*. En la retención no se oculta ninguna. |
| Datos que se muestran | Correo y teléfono de la empresa y del cliente, guía de remisión vacía, totales en cero, observaciones, leyenda y número de página. Cada documento ofrece solo los datos que imprime; la proforma agrega la fecha *Válida hasta*, y el recibo, la placa vacía y la etiqueta *Con impuestos / Sin impuestos*; la liquidación, la dirección del proveedor; la guía, el correo del transportista y el código de destino vacío. |
| Textos propios | Hasta 3 textos al final: cuentas bancarias, condiciones, garantía, etc. |
| Código QR | Un enlace (página web, WhatsApp) con un texto al lado. |
| Firmas | *Recibí conforme*, o *Entregué y recibí conforme*. En la proforma: *Aceptado por el cliente*, sola o con *Elaborado por*. En la liquidación: *Firma del proveedor*, sola o con *Por la empresa*. En la retención: *Recibí conforme*, o *Agente de retención* y *Sujeto retenido*. En la guía, además: *Transportista* y *Destinatario*. |

En la vista previa puede elegir un ejemplo **corto** o uno **largo** (45 ítems)
para ver cómo queda en varias hojas. Los datos del cliente y los ítems son
inventados; el logo y los datos de la empresa son los suyos.

### Hoja, letra, cuadros, anchos y campos

En los siete documentos, cada uno con los cuadros que realmente tiene:

| Opción | Qué permite |
|---|---|
| Tipo de hoja | A4 (la de siempre), Carta, Oficio (216 × 330 mm), Media hoja A5 horizontal o A4 horizontal. |
| Tamaño de letra | Pequeña, Normal o Grande, para los ítems, los datos del cliente y el pie. |
| Encabezado | Empresa y logo a la izquierda (como siempre) o a la derecha, y cuál de los dos cuadros es más ancho. |
| Totales | A la derecha (como siempre) o a la izquierda, y su ancho. |
| Orden junto a los totales | Con las flechas: *Información Adicional*, *Observaciones* y *Forma de pago* (los que tenga el documento). |
| Orden al final | Con las flechas: leyenda (si el documento la lleva), textos propios, código QR y firmas. |
| Ancho mm | Ancho de cada columna de ítems, de 10 a 80 mm. Vacío = automático. La *Descripción* toma lo que sobra. |
| Datos que se muestran | Además de los anteriores: dirección del cliente, nombre comercial, aviso «SIN LOGO», número bajo el código de barras, totales de descuento, *Días Crédito* y *Plazo*, *Vendedor* y *Cajero*. Cada documento ofrece solo los suyos. |
| Datos de la información adicional que no se imprimen | Los nombres de las filas que no quiere en el PDF, separados por comas, escritos como salen en el documento. |

Lo que no aplica en algún documento:

| Documento | Diferencia |
|---|---|
| Guía de Remisión | No tiene totales: sus cuadros van a todo el ancho, debajo de los ítems. |
| Nota de Crédito | No tiene *Forma de pago*. |
| Proforma | Las observaciones y la información adicional van juntas: se ordena solo lo del final. No es un documento del SRI, así que no tiene clave ni código de barras. |
| Recibo de Venta | No tiene clave ni código de barras. |
| Retención en Compras | Su información adicional no se quita, y se ordena solo lo del final. |

- Los totales de descuento y el plazo solo se quitan cuando el documento **no** tiene
  descuento o es de contado. Si los tiene, salen siempre.
- Las filas que se quitan de la información adicional siguen en el **XML** de los documentos electrónicos. La fila
  *RUC Proveedor* no se puede quitar: la exige el SRI.
- Si un número no cabe en el ancho elegido, se condensa dentro de su celda. Si los
  anchos no dejan sitio a la descripción, las demás columnas se reducen.
- En la **media hoja**, el encabezado ocupa más de la mitad de la primera página, así
  que los totales, y a veces también los ítems, suelen pasar a la segunda.
- Elija en la impresora el mismo tamaño de papel, o la hoja saldrá recortada o reducida.
- En la vista previa, **Ejemplo de contado, sin descuento** muestra cómo quedan los
  datos que solo se quitan en esas ventas.

### Saber qué diseño usa cada documento

La lista de Plantillas PDF empieza con los documentos que se personalizan, y la
columna **Estado** dice con qué diseño se imprimen hoy en la empresa:

| Estado | Con qué se imprime |
|---|---|
| **Personalizado** | Con el diseño que guardó la empresa. *Descripción* muestra el modelo, la fecha y quién lo cambió. |
| **Estándar** | Con el diseño general del sistema. |
| **Activa** | Con esa plantilla del diseñador (egresos, ingresos, cheques y otros). |
| **Borrador** | La plantilla existe, pero no se usa hasta activarla. |
| **No se usa** | Plantilla antigua de un documento que ahora se diseña con **Personalizar**. |

Los personalizados salen primero. El botón de la **paleta** abre directamente su
personalización. Con el embudo, *Estado → Personalizado* deja solo esos.

Un documento que no está en la lista, o que solo tiene plantillas en borrador, se
imprime con el diseño estándar.

### Qué debe saber

- El diseño es **por empresa** y rige para todos sus establecimientos.
- Se usa en todas las salidas del documento: descarga, impresión, correo,
  WhatsApp, app móvil y descargas masivas. También al **volver a imprimir
  documentos ya emitidos**.
- El **XML del SRI no cambia**: solo cambia la presentación del PDF.
- Las columnas con candado y los datos obligatorios no se pueden ocultar. La
  columna *Descuento*, aunque la oculte, aparece en los documentos que tengan
  descuento.
- En el **recibo de venta**, las columnas *Subsidio* y *Precio sin Subsidio* salen
  solo si algún ítem tiene subsidio. La **tirilla** (ticket térmico) del recibo no
  usa este diseño.
- Ocultar los totales en cero no esconde valores: si el documento tiene ICE o
  valores exentos, sus filas salen.
- **Restablecer** borra lo personalizado y vuelve al diseño estándar.
- Ver y probar requiere el permiso **Ver**; guardar y restablecer, **Modificar**.

### Por qué ya no se activan plantillas de estos documentos

El diseñador coloca cada elemento en un punto fijo de la hoja. Con muchos ítems,
la tabla se encimaba con los totales y salían hojas de más. Por eso ya no se
crean ni se activan plantillas de *Factura de Venta*, *Proforma*, *Nota de
Crédito*, *Recibo de Venta*, *Liquidación de Compra*, *Retención en Compras* ni *Guía de Remisión*; las que existan se pueden
abrir, pero no se usan al imprimir.

## Tipos de documento soportados

| Documento | Tiene plantilla original | Notas |
|---|---|---|
| Factura de Venta | — | No usa plantillas del diseñador: se cambia con el botón **Personalizar**. |
| Nota de Crédito | — | Igual que la factura: botón **Personalizar**. |
| Nota de Débito | No | Sin flujo de emisión propio todavía; el tipo existe pero no se usa. |
| Guía de Remisión | — | Igual que la factura: botón **Personalizar**. |
| Liquidación de Compra | — | Igual que la factura: botón **Personalizar**. |
| Compras (documento recibido) | Sí | Reconstruye el PDF a partir del XML del proveedor; la plantilla cambia la presentación, no los datos. |
| Retención en Compras | — | Igual que la factura: botón **Personalizar**. |
| Retención en Ventas | Sí | Solo aplica a retenciones **manuales**; las que tienen XML autorizado del SRI siempre se imprimen desde ese XML. |
| Recibo de Venta | — | Igual que la factura: botón **Personalizar**. |
| Egreso | Sí | Incluye tabla del asiento contable. |
| Ingreso | Sí | Incluye tabla del asiento contable. |
| Traspaso | Sí | Incluye tabla del asiento contable. |
| Proforma | — | Igual que la factura: botón **Personalizar**. |
| Retorno de Consignación | Sí | |
| Consignación en Ventas | Sí | |
| Facturación de Consignación | Sí | |
| Cambio de Productos | Sí | Dos tablas (lo que devuelve / lo que entrega a cambio). |
| Cheque | Sí | Única con plantilla **por banco** además de por empresa (ver más abajo). |

Si una empresa no tiene ninguna plantilla activa para un tipo, el sistema usa
el diseño de fábrica de siempre (nada cambia hasta que se crea y activa una
plantilla propia).

## Buscar y filtrar plantillas

El cuadro de búsqueda encuentra lo que escriba en el nombre, la descripción, el
tipo de documento o el banco de la plantilla.

El **embudo** junto al cuadro abre la ventana de filtros: nombre, tipo de
documento, banco, estado (activa o borrador) y descripción. El filtro de tipo de
documento reemplaza a la lista «Todos los tipos» que había junto al buscador.

Los filtros que use a diario se pueden **fijar** en la barra del buscador; ver
[Filtros fijos en la barra del buscador](../guias/filtros-fijos-buscador.md).

## Calibrar un cheque

La calibración es un ajuste de milímetros: se imprime una prueba sobre un cheque
en blanco (o una fotocopia), se mide la desviación y se corrigen las posiciones.
Repetir hasta que cuadre.

Conviene hacerlo con la **misma impresora y el mismo talonario** que se usarán
después: un cambio de impresora suele obligar a recalibrar.

## Partir de la plantilla original o en blanco

Al pulsar **Nueva plantilla**, después de elegir el tipo de documento el
sistema pregunta de dónde partir:

- **Plantilla original del sistema**: la nueva plantilla nace con los mismos
  campos y el mismo orden que el diseño de fábrica de ese tipo de documento,
  ya colocados en la hoja. Es la opción recomendada: se ajustan posiciones en
  vez de armar el documento desde cero.
- **En blanco**: la plantilla nace vacía (hoja A4 en blanco), para armar el
  diseño completamente a gusto.

Si el tipo de documento todavía no tiene una plantilla original registrada
(hoy solo Nota de Débito, que no tiene flujo de emisión), la opción "Plantilla
original" queda deshabilitada y se avisa que se creará en blanco.

Importante: la plantilla original es una **aproximación** del diseño de
fábrica (mismos campos, mismo orden), no una copia exacta pixel a pixel —
varios diseños de fábrica ajustan alturas según el contenido, algo que una
posición fija no puede replicar del todo. Sirve como punto de partida para
ajustar, no como un clon perfecto.

## Por empresa

Las plantillas son de cada empresa, así que cada una puede tener su propio
diseño sin afectar a las demás.

## Plantilla de cheque por banco

Cada banco imprime su chequera con un formato distinto, así que el cheque es la
única plantilla que además se puede tener **una por banco** (las demás siguen
siendo una sola por empresa). Al crear o editar una plantilla de tipo **Cheque**
aparece el selector **Banco**:

- Con un banco elegido, esa plantilla es la que se usa para los cheques de ese
  banco (independientemente de si hay otra activa para otro banco).
- En blanco ("Genérica de la empresa"), es la que se usa cuando un banco no
  tiene su propia plantilla.

Activar una plantilla de un banco solo desactiva la anterior **de ese mismo
banco**; no afecta a las de otros bancos ni a la genérica.

La forma más rápida de llegar aquí es desde **Egresos**: el icono de engranaje
junto a "Imprimir cheque" (o junto al selector de Cuenta/Banco en el modal de
impresión en lote) crea automáticamente la plantilla del banco correspondiente
si todavía no existe (con una hoja A4 vertical y posiciones iniciales) y abre
este diseñador directamente. Ver [Egresos](modulos/egresos).

## Errores frecuentes

- **No puedo activar una plantilla de factura, proforma, nota de crédito,
  recibo, liquidación, retención en compras o guía de remisión** (sale un candado): esos documentos se diseñan con el botón **Personalizar**.
- **El cheque se imprime desplazado**: recalibre; compruebe también que la
  impresora no esté escalando la página (debe imprimir al 100%, sin "ajustar al
  papel").
- **La hoja sale en horizontal y el talonario es una hoja vertical**: en
  Página, cambie Orientación a "Vertical" y Formato a "A4" (o el que use su
  impresora), y reubique los campos donde caen en esa hoja. Las plantillas de
  cheque nuevas ya se crean así por defecto.
- **El logo no aparece**: revise que esté cargado en los datos de la empresa.
- **El documento sale con el diseño antiguo**: compruebe que la plantilla editada
  sea la de esa empresa y ese tipo de documento.

## Historial de cambios

- **1.15** — Nuevo diseño de las pestañas, igual en todo el sistema.
- **1.14** (22-12-2026) — Tipo de hoja, letra, anchos, cambio de lado, orden de los cuadros y datos que se quitan, también en Proforma, Nota de Crédito, Recibo de Venta, Liquidación de Compra, Retención en Compras y Guía de Remisión.
- **1.13** (22-12-2026) — Factura de Venta: cambiar de lado el encabezado y los totales, su ancho y el orden de los cuadros.
- **1.12** (22-12-2026) — Factura de Venta: tipo de hoja, tamaño de letra, ancho de cada columna y más datos que se pueden quitar.
- **1.11** (22-12-2026) — La lista muestra con qué diseño se imprime cada documento (**Personalizado** o **Estándar**) y un botón que lleva a su personalización. Las plantillas antiguas de esos documentos dicen **No se usa**.
- **1.10** (22-12-2026) — La personalización con vista previa llega a **Guías de Remisión**; sus plantillas del diseñador ya no se crean ni se activan.
- **1.9** (22-12-2026) — La personalización con vista previa llega a **Liquidaciones de Compra** y **Retenciones en Compras**; sus plantillas del diseñador ya no se crean ni se activan.
- **1.8** (22-12-2026) — Recibo de venta: las dos columnas de subsidio salen solo si algún ítem lo tiene; ya no hay que ocultarlas a mano.
- **1.7** (22-12-2026) — La personalización con vista previa llega a **Recibos de Venta**; sus plantillas del diseñador ya no se crean ni se activan. Corregido: con *Número de página* activado, los documentos de varias hojas salían con hojas en blanco de más.
- **1.6** (22-12-2026) — La personalización con vista previa llega a **Proformas** y **Notas de Crédito**, cada una con su propio diseño. Sus plantillas del diseñador ya no se crean ni se activan.
- **1.5** (22-12-2026) — Nueva pantalla **Personalizar factura** con vista previa: modelo, color, letra, logo, columnas, datos visibles, textos propios, código QR y firmas. Las plantillas de *Factura de Venta* del diseñador ya no se crean ni se activan.
- **1.4** — El buscador pasa al diseño estándar: embudo con filtros (nombre, tipo de documento, banco, estado y descripción) y filtros fijos en la barra. El tipo de documento, que era una lista aparte, es ahora un filtro del embudo.
- **1.3** — En la tabla de ítems, la columna **Det. Adicional** se oculta
  automáticamente cuando ningún ítem del documento trae ese dato; su espacio
  pasa a la descripción.
- **1.2** — Se amplió de 6 a 17 tipos de documento soportados (retenciones,
  recibo de venta, egreso, ingreso, traspaso, proforma, retorno de
  consignación, consignación en ventas, facturación de consignación, cambio de
  productos, compras). Nueva opción al crear una plantilla: partir del diseño
  original del sistema o en blanco.
- **1.1** — Plantilla de cheque por banco: selector Banco al crear/editar,
  activación con alcance por banco, y creación automática desde Egresos.
- **1.0** — Versión inicial.
