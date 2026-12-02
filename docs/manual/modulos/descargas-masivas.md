---
titulo: Descargas Masivas
resumen: Descarga el PDF y/o XML de varios documentos (facturas, notas de crédito, retenciones, egresos, ingresos, cheques, etc.) de un rango de fechas o de números, de todos o de un solo cliente o proveedor, en un solo PDF o en un ZIP.
categoria: Documentos
ruta_modulo: modulos/descargas-masivas
tipo: modulo
visibilidad: todos
etiquetas: descarga masiva, descargas masivas, zip, exportar facturas, exportar xml, exportar pdf, backup de comprobantes, descargar todas las facturas, descargar notas de crédito, descargar retenciones, descargar guías de remisión, descargar compras, descargar egresos, descargar ingresos, descargar cheques, rango de número, rango numérico, desde número hasta número, por cliente, por proveedor, facturas de un cliente, compras de un proveedor, documentos de un cliente, retenciones de un proveedor, por año, por mes, descargar el mes, descargar el año, documentos individuales, pdf separados, un pdf por documento
version: 2.5
orden: 0
estado: activo
---

Descargas Masivas arma el PDF y/o XML de varios documentos electrónicos de un
mismo tipo, elegidos por un rango de fechas **o** por un rango de número. Sirve
para bajar de una sola vez, por ejemplo, todas las facturas de un mes para
entregarlas al contador, o los egresos del 100 al 150, sin tener que abrir
documento por documento. También se puede limitar a un solo **cliente** o
**proveedor** (p. ej. todas las facturas de un cliente o las compras de un
proveedor en el año).

## Qué es y para qué sirve

Cubre 11 tipos de documento: Facturas de Venta, Notas de Crédito, Notas de
Débito, Guías de Remisión, Retenciones de Venta, Retenciones de Compra,
Liquidaciones de Compra, Compras (facturas recibidas de proveedor), **Egresos**,
**Ingresos** y **Cheques** (impresión de cheques emitidos desde Egresos).

El archivo se genera **al momento** de la descarga y **no queda guardado** en
el sistema: no crea ninguna tabla ni deja un archivo pendiente en el servidor.
Cada descarga es un proceso de una sola vez — ver "Reglas de negocio".

## Cómo se usa

1. Elegir el **tipo de documento**.
2. Elegir cómo filtrar (son excluyentes, no se combinan):
   - **Año**: todo el año elegido (1 de enero al 31 de diciembre).
   - **Mes**: el mes y año elegidos, del día 1 al último día del mes. Es la
     opción que aparece seleccionada al entrar, con el mes actual.
   - **Rango de fechas**: cualquier rango desde/hasta; viene puesto con el mes
     actual completo (día 1 al último día). Sin límite de tamaño, un
     año con pocos documentos es tan válido como un solo día con muchos.
   - **Número**: descarga "desde el número X hasta el número Y" (sobre
     el secuencial del documento; en Cheques, sobre el número de cheque
     físico).
3. Elegir el **formato**: PDF, XML o ambos. Egresos, Ingresos y Cheques no son
   documentos electrónicos del SRI, así que **no tienen XML**: para esos tipos
   el formulario solo deja elegir PDF.
   Con formato PDF, elegir además la **entrega**: **Un solo PDF** (todos los
   documentos unidos en un archivo) o **Documentos individuales** (un ZIP con
   un PDF por documento).
4. Opcional: en **Cliente** / **Proveedor**, escribir parte del nombre o de la
   identificación y elegirlo de la lista para traer solo sus documentos. Se
   combina con el período elegido. Dejarlo vacío trae los de todos.
5. Presionar **Mostrar**. El sistema cuenta cuántos documentos cumplen el
   filtro sin generar nada todavía. Debajo de la tarjeta de ayuda aparece la
   tarjeta **Resumen de la descarga**, con la cantidad de documentos
   encontrados y los filtros aplicados (documento, período, cliente o
   proveedor, formato, entrega y si sale como un solo PDF o ZIP). El pie de
   la tarjeta de filtros también muestra la cantidad, la forma de entrega y
   el **Máximo por descarga**.
6. Si la cantidad está dentro del límite, la tarjeta de resumen trae el
   botón **Descargar PDF** o **Descargar ZIP**. Si no hay documentos o se
   supera el límite, la tarjeta lo avisa y no muestra el botón: hay que
   cambiar o acortar el período.
7. Al presionar **Descargar** aparece el aviso **«Generando N documentos…»**
   mientras el sistema arma el archivo: con muchos documentos puede tardar
   varios minutos, no hay que cerrar ni recargar la pantalla. Al terminar, el
   aviso se cierra solo y el navegador guarda el PDF o ZIP. El aviso trae un
   botón **Cancelar** para dejar de esperar. **Limpiar** deja los filtros como al
   entrar (mes actual, rango de fechas del mes actual, PDF, un solo PDF, sin
   cliente/proveedor).

Cambiar cualquier filtro después de **Mostrar** borra el resultado y vuelve a
esconde la tarjeta de resumen con su botón **Descargar**: hay que volver a
presionar **Mostrar**.

## Un solo PDF o un ZIP, según la cantidad

- Si el formato es **PDF**, la entrega es **Un solo PDF** y la cantidad de
  documentos es **menor o igual al umbral** (`config/app.php` → `descargas_masivas.umbral_pdf_unico`, 20 por
  defecto), se entrega **un solo archivo PDF** con todos los documentos
  fusionados en orden (uno detrás de otro, respetando sus páginas originales).
  No hay que descomprimir nada.
- Con entrega **Documentos individuales** se entrega **siempre un ZIP** con un
  PDF por documento, aunque sean pocos (por ejemplo, para enviar cada factura
  por separado). Cada archivo se llama con el número del documento.
- En cualquier otro caso —más documentos que el umbral, o formato XML/Ambos—
  se entrega un **ZIP**, como siempre.
- La fusión de PDF usa la librería `setasign/fpdi` (ya declarada en
  `composer.json`); si el servidor no la tiene instalada, hay que correr
  `composer install` antes de usar esta función.

## Campos del formulario

| Campo | Obligatorio | Qué significa |
|-------|-------------|---------------|
| Tipo de documento | Sí | Uno de los 11 tipos soportados; una descarga trae un solo tipo a la vez |
| Cliente / Proveedor | No | Limita la descarga a un solo tercero; la etiqueta cambia según el tipo de documento (ver "Filtro por cliente o proveedor") |
| Filtrar por | Sí | Año, Mes, Rango de fechas o Número (excluyentes) |
| Mes / Año | Sí, si el filtro es por Mes o Año | Período a descargar (Año: los últimos 11 años) |
| Desde / Hasta (fecha) | Sí, si el filtro es Rango de fechas | Rango de fecha de emisión del documento |
| Número desde / hasta | Sí, si el filtro es por número | Rango del secuencial del documento (o del número de cheque, en Cheques) |
| Formato | Sí | PDF, XML, o ambos (deshabilitado XML/Ambos para Egresos, Ingresos y Cheques) |
| Entrega del PDF | Sí, si el formato es PDF | Un solo PDF (si son hasta el umbral) o Documentos individuales (siempre ZIP) |

## Filtro por cliente o proveedor

El campo es opcional y se adapta al tipo de documento elegido:

| Busca en **Clientes** | Busca en **Proveedores** |
|-----------------------|--------------------------|
| Facturas de Venta, Notas de Crédito, Notas de Débito, Guías de Remisión, Retenciones de Venta, Ingresos | Compras, Retenciones de Compra, Liquidaciones de Compra, Egresos, Cheques |

- Se busca por nombre (o razón social) o por identificación, con al menos 2
  letras; solo aparecen los de la empresa activa.
- Al cambiar a un tipo que usa el otro catálogo (de Facturas a Compras, por
  ejemplo) el cliente/proveedor elegido se quita.
- Con un cliente/proveedor elegido, **Retroceso** o **Supr** lo quitan de una
  vez (o el botón ✕).
- Si se escribe un texto pero no se elige nada de la lista, al presionar **Mostrar** el
  sistema avisa: hay que elegir uno o borrar el texto.
- El nombre del archivo descargado lleva al final la identificación del
  cliente/proveedor.
- En **Cheques** e **Ingresos** se filtra por el proveedor del egreso y el
  cliente del ingreso, respectivamente; un ingreso o egreso sin
  cliente/proveedor no sale cuando se filtra por uno.

## Permisos

Requiere permiso de **ver** sobre `modulos/descargas-masivas`. Si el usuario
**no** tiene acceso total en este submódulo, la descarga solo incluye los
documentos que él mismo creó en el módulo de origen (mismo criterio de
"registros propios" que el resto del sistema). Con acceso total, incluye los de
toda la empresa. El permiso se administra en `/config/permisos-modulos`.

## Reglas de negocio

- **Sin límite de rango; sí de cantidad de documentos.** Cada descarga se
  acota por cuántos documentos matchean el filtro, no por cuántos días/meses o
  números se seleccionaron. El límite es configurable
  (`config/app.php` → `descargas_masivas.max_documentos_pdf` /
  `max_documentos_xml`, 500 y 2000 por defecto). XML tiene un tope más alto
  porque solo lee el XML ya autorizado; PDF genera el documento con TCPDF, más
  lento.
- **Rango de fechas y rango de número son excluyentes.** Se elige un modo u
  otro; no se puede acotar por fecha Y número a la vez en la misma descarga.
- **Solo documentos válidos.** Se excluyen borradores, anulados y rechazados
  (según el tipo); solo se incluyen los autorizados/aprobados/registrados.
  Cheques excluye los que pertenecen a un egreso anulado.
- **Nada se guarda.** El PDF/ZIP se arma en un archivo temporal
  (`storage/tmp/descargas_masivas/`) y se borra apenas se transmite al
  navegador (incluso si la descarga falla a medio camino). No hay historial de
  descargas para volver a bajar el mismo archivo: hay que generarlo de nuevo.
- **XML**: se sirve el XML autorizado ya guardado en el documento; si no está
  disponible, se regenera en memoria (sin guardarlo) para los tipos que lo
  permiten. Retenciones de Venta y Compras no regeneran XML: ese archivo lo
  emite la otra parte (el cliente que retiene, o el proveedor/SRI), así que si
  nunca se recibió, simplemente no hay XML que incluir para ese documento.
  Egresos, Ingresos y Cheques no tienen XML en absoluto (no son documentos del
  SRI).
- **Plantillas de PDF personalizadas no se usan aquí, salvo en Cheques**: la
  descarga masiva siempre usa el diseño de PDF estándar de cada tipo de
  documento, no la plantilla configurada en `/config/plantillas-pdf` (a
  diferencia de la descarga individual de cada módulo). La excepción es
  **Cheques**: como el formato del cheque físico varía por banco y no existe
  un "diseño estándar" separado, se usa la plantilla activa configurada por
  banco (`/config/plantillas-pdf`, tipo `cheque`) — la misma que usa
  `Egresos → Imprimir cheques`.
- **Descargar un cheque aquí no lo marca como impreso.** A diferencia de
  imprimirlo desde `Egresos → Imprimir cheques`, esta descarga es de solo
  lectura: no registra nada en `cheques_impresos`, así que no afecta el
  control de reimpresión.
- Cada descarga queda registrada en la auditoría (`log_sistema`): usuario,
  tipo, rango (de fecha o de número), cliente/proveedor (si se eligió),
  formato y cantidad de documentos.

## Integraciones con otros módulos

Lee de Facturas de Venta, Notas de Crédito, Notas de Débito, Guías de
Remisión, Retenciones de Venta, Retenciones de Compra, Liquidaciones de
Compra, Compras, Egresos, Ingresos y Cheques (a través de Egresos). No escribe
en ninguno de ellos.

## Errores frecuentes

- **"Se encontraron X documentos y el máximo por descarga es Y"**: acortar el
  período (año, mes, fechas o números) y volver a presionar **Mostrar**.
- **"No se encontraron documentos con esos filtros"**: revisar que el tipo,
  el rango y el cliente/proveedor sean correctos, y que existan documentos **autorizados/registrados**
  (no borradores) en ese rango.
- **"Este tipo de documento no tiene XML disponible"**: Egresos, Ingresos y
  Cheques solo admiten formato PDF; el formulario ya deshabilita XML/Ambos
  para estos tipos, pero un llamado directo al endpoint con `formato=xml`
  devuelve este error.
- **El PDF de algún documento sale sin logo o sin la leyenda personalizada**:
  la descarga masiva arma el encabezado de empresa con el primer
  establecimiento configurado; si el documento pertenece a otro
  establecimiento con logo/leyenda distintos, ese PDF individual puede no
  reflejarlos. Para ese caso puntual, usar la descarga individual del módulo
  de origen.
- **Error al generar el PDF único (fusión)**: si el servidor no tiene
  instalada la librería `setasign/fpdi` (`composer install` pendiente), la
  fusión de PDF falla. Como alternativa temporal, subir la cantidad de
  documentos por encima del umbral fuerza la salida en ZIP (que no depende de
  esa librería).

## Historial de cambios

- **2.5** — En «Filtrar por», la opción «Fechas libres» pasa a llamarse **Rango de fechas** y viene puesta por defecto con el mes actual completo. Al presionar **Descargar** se muestra el aviso «Generando N documentos…» hasta que el archivo está listo (con opción de cancelar), y si algo falla se muestra el motivo.
- **2.4** — Nuevo diseño con la **tarjeta de control** de los reportes: todos los filtros en una sola tarjeta fija arriba, el botón **Verificar cantidad** pasa a llamarse **Mostrar**, la cantidad, la forma de entrega y el máximo se ven en el pie de la tarjeta, y al presionar **Mostrar** aparece debajo la tarjeta **Resumen de la descarga** con los filtros aplicados y el botón **Descargar**. Nuevo botón **Limpiar**.
- **2.3** — Filtro por **Año** y por **Mes** además de Fechas libres y Número. Nueva entrega **Documentos individuales**: un ZIP con un PDF por documento aunque sean pocos.
- **2.2** — Nuevo filtro opcional por **cliente** o **proveedor** (según el tipo de documento), combinable con el rango de fechas o de número.
- **2.1** — Los PDF de facturas, notas de crédito y débito, guías, retenciones, liquidaciones, ingresos y egresos del paquete usan la configuración del **establecimiento de la serie** de cada documento (decimales, dirección, leyendas), no la del primer establecimiento de la empresa. El logo propio del punto de emisión sigue mandando.
- **2.0** — Se agregan Egresos, Ingresos y Cheques (11 tipos en total). Nuevo
  filtro por rango de número (alternativo al de fechas). Si el formato es PDF
  y la cantidad cabe en el umbral configurado, se entrega un solo PDF
  fusionado en vez de un ZIP (`setasign/fpdi`).
- **1.0** — Versión inicial: 8 tipos de documento, descarga síncrona sin
  persistencia, límite configurable por cantidad de documentos.
