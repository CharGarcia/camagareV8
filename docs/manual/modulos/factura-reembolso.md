---
titulo: Factura de Reembolso
resumen: Factura electrónica para reembolsar gastos pagados a nombre del cliente (Anexo ATS código 41), con su propia numeración.
categoria: Ventas
ruta_modulo: modulos/factura-reembolso
tipo: modulo
visibilidad: todos
etiquetas: factura de reembolso, reembolso de gastos, cobrar factura de reembolso, cobro, saldo pendiente, cobros, ingresos, no deja anular, tiene cobros registrados, ats 41, comprobante de venta emitido por reembolso, intermediario, terceros reembolsados, sri, comprobante electronico, buscar factura de reembolso, buscador, filtros, filtrar facturas de reembolso, buscar por proveedor, comprobante de terceros, filtro de fechas, chips, aparecen documentos que no busque, resultados que no corresponden, la busqueda trae otros documentos, informacion adicional, info adicional, limite de caracteres, maximo 300 caracteres, value too long, no se pudo guardar, imprimir, impresora, pdf en dos hojas, segunda hoja casi vacia, totales en otra pagina, el pdf corta la pagina, hoja de mas, asiento contable, no deja agregar lineas al asiento, registrar asiento a mano, asiento manual, factura autorizada sin asiento, factura de reembolso eliminada, restaurar factura de reembolso, recuperar factura eliminada, estado:eliminada, numero saltado, se salto un numero, error 45, secuencial registrado, anular factura de reembolso, anular en el sri, anular sin entrar al portal, sigue autorizada en el sri
version: 2.8
orden: 21
estado: activo
---

El módulo de **Factura de Reembolso** es para empresas que actúan como
**intermediarias**: pagan gastos a proveedores terceros en nombre de su
cliente (por ejemplo, una agencia que paga hospedaje o pasajes) y luego se
los re-facturan. Es un documento **SRI real** (sigue siendo `codDoc=01`,
Factura), pero se declara ante el SRI con la clasificación **ATS código 41
"Comprobante de venta emitido por reembolso"**, y por eso vive como módulo
**separado** de Facturas de Venta, con su propia numeración.

## Qué es y para qué sirve

Cuando el valor que factura la empresa corresponde, en todo o en parte, a un
gasto que pagó por cuenta del cliente (no un ingreso propio), ese documento
se emite aquí en vez de en Factura de Venta. El sistema declara ante el SRI
tanto el detalle normal de la factura como el sustento de cada gasto
reembolsado (proveedor, documento y su IVA).

## Requisitos previos

- Firma electrónica de la empresa configurada.
- Secuencial inicial para el tipo de documento **"Facturas de reembolso"**
  configurado en **Empresa → Secuenciales** (independiente del secuencial de
  Facturas de Venta). Sin esto el botón **Nueva** queda deshabilitado.
- Al menos un establecimiento/punto de emisión con ese secuencial asignado.
- Si se quiere vincular un tercero a una compra ya registrada, esa compra
  debe existir en el módulo de **Compras**.

## Cómo se usa

1. Pulse **Nueva**.
2. Elija el cliente y la serie (punto de emisión).
3. En la pestaña **Factura de reembolso**, agregue una línea por cada gasto
   reembolsado (marcada como "Reembolso") y, si la empresa cobra honorarios
   propios por la gestión, una línea adicional sin marcar (esa sí lleva IVA
   normal).
4. En la pestaña **Terceros reembolsados**, agregue el sustento de cada
   gasto: busque la compra ya registrada (autocompleta proveedor, documento
   e impuestos) o ingrésela manualmente si el proveedor no está en Compras.
   **Es obligatorio al menos un tercero** — sin eso la factura no tiene
   sentido como reembolso.
5. Guarde. Con la factura guardada (borrador), use la barra de acciones
   superior para **Enviar al SRI**.
6. Autorizada, ya se pueden usar los botones de **PDF**, **XML**, **Excel** y
   **Correo** (el correo también se envía automáticamente al autorizarse).
   El botón **Excel** (icono verde) descarga el detalle, los terceros
   reembolsados y los totales en una hoja de cálculo.
7. Para registrar el pago del cliente vaya a **Ingresos**, pulse el concepto
   **Factura de reembolso** y elija la factura (ver *Cobrar la factura de
   reembolso*).

## Cobrar la factura de reembolso

El cobro se registra en **Ingresos**, igual que el de una factura de venta:

1. En Ingresos pulse **Nuevo** y el botón de concepto **Factura de reembolso**.
   Solo aparece si hay facturas de reembolso **autorizadas** con saldo pendiente.
2. Busque la factura por número, cliente o RUC, y ajuste el valor que se cobra
   (puede ser un abono parcial).
3. Agregue la forma de cobro (caja, banco, cheque…) y guarde.

En la factura de reembolso, la sub-pestaña **Cobros** (junto a *Formas de
pago* y *Crédito*) lista los ingresos que la cobraron. Bajo el total se ven
**Cobrado** y **Saldo pendiente**: el saldo sale en rojo mientras falte cobrar
y en verde cuando ya está cancelada.

Si la empresa no tiene el concepto «Facturas de reembolso», créelo en
*Opciones de Ingreso/Egreso* con el comportamiento **Módulo factura de
reembolso** y tipo *Ingreso*. Las empresas nuevas ya lo traen.

## Buscar y filtrar el listado

Arriba de la tabla hay un solo grupo: el botón del **embudo**, el cuadro de
búsqueda y los botones de columnas, PDF y Excel.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en las columnas de la factura: número,
secuencial, fecha, cliente, identificación, cantidad de terceros, valor
reembolsado, total y usuario; además, en las observaciones. Puede escribir varias
palabras en cualquier orden y no importan mayúsculas ni tildes. Para limpiar,
borre el texto o pulse Escape en el cuadro. Mientras busca, aparece un **círculo
girando** al final del cuadro y la tabla se ve atenuada.

**Lo que NO entra en la búsqueda libre, y dónde buscarlo.** Para que el cuadro
devuelva solo facturas donde se vea por qué coinciden, estos datos se consultan
en la ventana de filtros (botón del embudo):

| Dato | Dónde se busca |
|------|----------------|
| Clave de acceso y N° de autorización | Pestaña *Factura de reembolso* |
| Descripciones de las líneas | Pestaña *Búsqueda por detalle* |
| Comprobantes de terceros (proveedor, RUC y número) | Pestaña *Búsqueda por detalle* |
| Estado SRI | Pestaña *Factura de reembolso* |

En un comprobante electrónico la clave de acceso y el número de autorización son
el mismo número de 49 dígitos, que lleva dentro la fecha, el RUC y el número del
documento. Al escribir un número de documento en el cuadro aparecían facturas
ajenas cuya clave contenía por casualidad esa secuencia; ahora ese número solo
encuentra la factura que realmente lo tiene.

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios,
en dos pestañas. Llene los que necesite y pulse **Aplicar**; nada se aplica
hasta ese momento. La ventana solo se cierra con la X, Cancelar, Aplicar o
Limpiar filtros.

**Pestaña Factura de reembolso** (datos de la cabecera):

| Bloque | Filtros |
|--------|---------|
| Documento | Fecha de emisión (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), estado (borrador, autorizado, anulado), correo (enviado o pendiente), serie, número, secuencial, con o sin asiento contable, fecha de autorización, usuario que registró |
| Valores | Total, reembolsado (base + IVA, como la columna), base del reembolso, subtotal, descuento y cantidad de comprobantes de terceros (cada uno con mínimo y máximo) |
| Terceros reembolsados | Proveedor del gasto, RUC del proveedor, N° del comprobante y su fecha (basta con que un comprobante coincida) |
| Cliente | Cliente, RUC / cédula, observaciones, N° autorización, clave de acceso |

El selector *Usuario que registró* lista solo a quienes ya registraron facturas
de reembolso en la empresa, y *Serie* solo las series con facturas guardadas.

**Pestaña Búsqueda por detalle** (lo que hay dentro de la factura). Es un único cuadro,
**Buscar libremente dentro de las facturas de reembolso**: escriba una
descripción, un proveedor, un RUC, el número de un comprobante de terceros,
una forma de pago o un dato de la información adicional, y aparece la lista de
**cada línea que coincide** con la factura a la que pertenece (número, fecha,
cliente y estado). Un clic en la fila deja el listado mostrando solo esa
factura; el ícono de la derecha la abre directamente.

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**. La **×** quita solo ese filtro, y con el cuadro vacío la tecla
**Retroceso** quita el último.

## Número saltado: factura de reembolso eliminada que ya pasó por el SRI

La regla es la misma para todos los comprobantes electrónicos: ver
[Comprobantes eliminados y números del SRI](../conceptos/comprobantes-eliminados-y-secuenciales.md).

El número de una factura de reembolso nueva no siempre es "la última + 1". Qué
pasa con el número de una eliminada depende de lo **último** que respondió el SRI:

| Último resultado del SRI | ¿Se vuelve a usar el número? |
|---|---|
| Nunca se envió, **DEVUELTA** o **NO AUTORIZADA** | Sí: la siguiente factura de reembolso nueva lo toma. |
| **RECIBIDA** o **EN PROCESAMIENTO** (sin resolver) | No: el SRI todavía puede autorizarla. Se salta. |
| **AUTORIZADA** | No: el número ya es de ese comprobante. Se salta. |

Cuando se salta un número, una factura nueva con ese número sería rechazada con
*«ERROR 45 SECUENCIAL REGISTRADO»*, por eso el sistema propone el siguiente libre.
Para revisar qué factura se eliminó con un número que falta, o para recuperarla,
el superadministrador usa el listado con `estado:eliminada` (ver abajo); los demás
usuarios deben pedírselo.

### Ver y restaurar facturas de reembolso eliminadas desde el listado

El superadministrador puede ver las facturas de reembolso eliminadas escribiendo
en el buscador:

```
estado:eliminada
```

Aparecen **todas** las eliminadas del ambiente actual, hayan pasado o no por el
SRI, atenuadas, con el número tachado, el cliente, el total y dos etiquetas:
**Eliminada** y lo que pasó con ella en el SRI (**No enviada al SRI**, **SRI: NO
AUTORIZADA**, **SRI: RECIBIDA**, etc.). El filtro se combina con los demás, por
ejemplo `estado:eliminada serie:001-002`. Para los demás usuarios no muestra nada.

Al hacer clic en una fila se pide confirmación y la factura se **restaura como
borrador** con su mismo número; el listado se actualiza solo. Qué tener en cuenta:

- Solo se restauran las que se eliminaron **en borrador** (es el único estado en
  que se pueden eliminar).
- No se restaura si su **período contable está cerrado** o si otra factura de
  reembolso vigente de la misma serie y ambiente ya usa ese número (pasa con las
  que nunca llegaron al SRI o quedaron NO AUTORIZADAS: su número queda libre y la
  siguiente lo toma).
- La restauración queda en el registro de auditoría (acción *RESTAURAR*).

## Campos del formulario

| Campo | Obligatorio | Qué significa |
|-------|-------------|----------------|
| Cliente | Sí | A quién se le factura el reembolso. |
| Serie / Secuencial | Sí | Numeración propia de Facturas de Reembolso. |
| Línea de detalle | Sí (≥1) | Cada ítem facturado; marcar "Reembolso" si es un gasto puro (sin IVA propio) o dejarlo sin marcar si es honorario propio (con IVA). |
| Tercero reembolsado | Sí (≥1) | El comprobante del proveedor que la empresa pagó a nombre del cliente: identificación, tipo, documento (serie/secuencial/fecha/autorización) y su base + IVA. |
| Formas de pago | Sí | Igual que cualquier factura; debe cuadrar con el total. |
| Info. Adicional | No | Pares concepto/detalle que viajan en el XML y salen en el RIDE. Concepto hasta **300** caracteres, detalle hasta **500**; un texto más largo que llegue por otra vía se recorta en vez de rechazar el documento. |

## Permisos

Mismo esquema que el resto de módulos operativos: **ver/crear/actualizar/eliminar**
por submódulo, y **acceso total** para ver los documentos de toda la empresa
en vez de solo los propios. El permiso se administra en `/config/permisos-modulos`,
bajo el submódulo "Factura de Reembolso" (colgado junto a Factura de Venta).

## Reglas de negocio

- El detalle de las líneas marcadas "Reembolso" usa el código de IVA **6 – No
  objeto de impuesto** (no es una venta propia, no genera IVA de la empresa).
- Los 3 totales agregados que exige el SRI cuando `codDocReembolso = 41`
  (`totalComprobantesReembolso`, `totalBaseImponibleReembolso`,
  `totalImpuestoReembolso`) se calculan automáticamente desde los terceros —
  no son editables a mano.
- Solo se puede editar o eliminar una factura en estado **borrador**. Una vez
  autorizada por el SRI, solo se puede **anular**.
- Una factura con **cobros vigentes** en Ingresos no se puede anular: primero
  hay que anular esos ingresos. El mensaje dice cuáles son.
- El cobro, en su asiento, cancela la **misma Cuenta por Cobrar** que cargó el
  asiento de la factura. Si la factura todavía no tiene asiento, usa la cuenta
  *Cuentas por Cobrar Cliente* del concepto **Factura de Reembolso** o, si no
  está configurada, la de Ventas con Factura.
- El asiento contable se genera recién cuando el SRI autoriza el documento
  (no al guardar el borrador), para no contabilizar documentos que se anulan
  antes de enviarse.

## Integraciones con otros módulos

- **Compras**: el buscador de la pestaña "Terceros reembolsados" toma los
  datos del proveedor y sus impuestos de una compra ya registrada.
- **Contabilidad**: genera un asiento de "cuenta puente" — Debe Cuentas por
  Cobrar Cliente, Haber "Reembolso a Terceros" (el gasto pasado, que NO es
  ingreso propio) + Ingresos por Honorarios/IVA si hay línea de honorarios.
  Las cuentas se configuran en Contabilidad → Configuración contable,
  concepto **"Factura de Reembolso"**. Si no se configuran las propias, el
  sistema reutiliza las mismas cuentas de Cuentas por Cobrar/Ventas/IVA que
  ya tenga configuradas Factura de Venta (salvo la cuenta puente, que es
  nueva y no tiene equivalente).
- **Cuentas por Cobrar / Ingresos**: el cliente debe el total de la factura y
  su cobro se registra en Ingresos (ver *Cobrar la factura de reembolso*). *(Nota: por ahora el documento
  todavía no aparece en el listado principal ni en la antigüedad de saldos de
  Cuentas por Cobrar — es una integración más profunda pendiente.)*
- **Correo**: al autorizarse en el SRI, se envía automáticamente el PDF + XML
  al correo del cliente (o a los que se indiquen manualmente con el botón de
  correo).

## Errores frecuentes

- **En Ingresos no aparece el botón «Factura de reembolso»**: no hay facturas de
  reembolso autorizadas con saldo pendiente, o falta el concepto con el
  comportamiento *Módulo factura de reembolso* en Opciones de Ingreso/Egreso.
  Un borrador todavía no se puede cobrar.
- **«No se puede anular la factura de reembolso porque tiene cobros
  registrados en Ingresos»**: anule primero los ingresos que se nombran y luego
  la factura.

- **Botón "Nueva" deshabilitado**: falta configurar el secuencial inicial
  para "Facturas de reembolso" en Empresa → Secuenciales.
- **"Debe agregar al menos un tercero reembolsado"**: es obligatorio — una
  factura de reembolso sin sustento de terceros no es válida.
- **El asiento contable no se genera / queda descuadrado**: falta asignar
  alguna cuenta del concepto "Factura de Reembolso" en Configuración
  Contable (especialmente la cuenta puente "Reembolso a Terceros", que no
  tiene una cuenta de respaldo automática).
- **Factura autorizada sin asiento / no deja agregar líneas**: abra la factura →
  pestaña **Asiento contable**. Si el asiento no se pudo generar al autorizarla,
  la pestaña muestra el motivo y las líneas que el sistema sí pudo armar:
  complete las cuentas que falten, agregue o quite líneas y pulse **Guardar
  asiento**. Queda enlazado a la factura y marcado como editado a mano. Requiere
  permiso de actualizar en Factura de Reembolso y en Asientos Contables. En un
  **borrador** la pestaña es solo una vista previa: el asiento se registra al
  autorizar en el SRI.

## Períodos contables cerrados

Lo que mueve inventario o contabilidad no puede tocar un período ya cerrado.
Emitirla, modificarla, anularla y eliminarla se rechazan si la fecha cae en un
mes cerrado.

Al modificar se revisan **las dos fechas** —la nueva y aquella con la que está
registrado—: mover un documento de un mes cerrado a uno abierto lo alteraría
igual. Los períodos se abren y se cierran en **Contabilidad → Períodos
Contables**; reabrir el período permite la operación de inmediato.

## Anular una factura de reembolso (también en el SRI)

Una factura de reembolso **autorizada** se anula con el botón **Anular**. Si la empresa
tiene registrada la clave del SRI en **Descargas SRI** y el usuario puede *Anular en el
SRI*, el mismo botón la anula primero en el portal del SRI (en segundo plano) y luego
aquí. Ver la guía *Anular en el SRI desde el sistema*.

- El SRI la anula **en el acto**, como una factura.
- Con **cobros vigentes** en Ingresos no se envía al SRI: primero hay que anular esos
  ingresos.
- Mientras el SRI la reporte **AUTORIZADA**, no se puede anular solo en el sistema: el
  servidor lo comprueba. Si ya la anuló en el portal del SRI, pulse Anular y se anula aquí.
- Plazo: hasta el **día 7 del mes siguiente** a la emisión.

## Historial de cambios

- **2.8** (22-12-2026) — PDF: el código de barras de la clave de acceso queda centrado dentro de su recuadro; antes se salía por los lados.
- **2.7** — **Anular en el SRI** desde el botón Anular: la factura se anula en el portal del SRI y luego aquí, sin entrar al portal. Mientras el SRI la reporte autorizada, el servidor no deja anularla solo en el sistema.
- **2.6** — Al **enviar al SRI**, si en la misma serie hay números **anteriores sin autorizar** (borradores, devueltos o no autorizados) o números libres por debajo, aparece el aviso *Hay secuenciales anteriores sin autorizar* con la lista (los del mismo mes, resaltados). Solo avisa: se puede continuar o cancelar. Ver el artículo *Comprobantes eliminados y números del SRI*.
- **2.5** — En el listado, la columna que muestra el estado ante el SRI (borrador, autorizado, anulado…) se llama ahora **Estado SRI** (antes solo «Estado»), igual en el selector de columnas, el filtro y las exportaciones a PDF y Excel, para no confundirla con el estado de pago o de correo.
- **2.4** — Al elegir el cliente, la **forma de pago SRI** que se pone sola ya es la correcta. Antes, en algunos casos se ponía otra: por ejemplo, *Otros con utilización del sistema financiero* en lugar de *Sin utilización del sistema financiero*, o *Dinero electrónico* en lugar de *Tarjeta de crédito*.
- **2.3** — Se quitó el aviso del triángulo amarillo junto al Secuencial (números omitidos): su consulta hacía lento el sistema. Los documentos eliminados se siguen viendo y restaurando desde el listado con `estado:eliminada`.
- **2.2** — Cuando una factura de reembolso nueva **salta un número** porque el SRI ya tiene registrada una eliminada con ese número, aparece un **triángulo amarillo** junto al Secuencial que lo explica. El **superadministrador** puede ver las eliminadas con `estado:eliminada` en el buscador y **restaurarlas como borrador** con su mismo número (también desde el aviso del número saltado). Ver *Número saltado: factura de reembolso eliminada que ya pasó por el SRI*.

- **2.1** — Cobro desde **Ingresos**: el asiento del cobro cancela la Cuenta por
  Cobrar de la propia factura de reembolso. Nueva sub-pestaña **Cobros** y
  líneas **Cobrado** y **Saldo pendiente** en el modal. Ya no se puede anular
  una factura que tiene cobros vigentes. Las empresas nuevas traen el concepto
  de ingreso «Facturas de reembolso».

- **2.0** — Si una factura **autorizada** se quedó sin asiento contable (por
  ejemplo, faltaba la cuenta puente «Reembolso a Terceros»), la pestaña
  **Asiento contable** permite ahora armarlo a mano: agregar líneas, elegir
  cuentas y guardarlo enlazado a la factura.
- **1.9** — El PDF ya no manda los **totales y la información adicional** a una segunda hoja cuando
  caben en la primera. Antes saltaba de página siempre que el detalle pasara de cierta
  altura, aunque quedara espacio libre; ahora mide el alto real de ese bloque y solo lo pasa
  a la hoja siguiente si de verdad no cabe. Además, la tabla **Detalle de comprobante de reembolso** y la de
  formas de pago ya no se reparten de a una fila por hoja cuando no caben: continúan
  en la hoja siguiente repitiendo su encabezado.
- **1.8** — En la ventana de filtros, la pestaña *Detalles* se llama ahora
  **Búsqueda por detalle**, y la ventana ya no tiene barra de desplazamiento
  vertical propia: se muestra completa.
- **1.7** — El botón **PDF** del documento pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **1.5** — Las filas de **Info. Adicional** tienen tope en pantalla (concepto
  300 caracteres, detalle 500), el largo que admite cada línea del comprobante.
  Un texto más largo que llegue por otra vía se recorta en lugar de hacer fallar
  el guardado completo del documento sin explicación.

- **1.4** — Corregido: al buscar un **número de documento** en el cuadro aparecían
  también documentos que no lo tenían. La búsqueda libre miraba dentro de la **clave de
  acceso** (49 dígitos, que llevan la fecha, el RUC y el número del documento) y cualquier
  número corto caía ahí por casualidad. Ahora la clave se consulta en la ventana de
  filtros,
  junto con el **número de autorización**; las **descripciones de las líneas** y los
  **comprobantes de terceros** pasan a la pestaña *Detalles*, que sí muestra cuál
  coincidió.

- **1.3** — Nuevo buscador del listado: el cuadro ya no despliega sugerencias;
  lo que se escribe se busca en las columnas de la factura (incluidos terceros y
  reembolsado) y en autorización, clave de acceso, líneas y comprobantes de
  terceros, salvo Estado. Los filtros pasan a una **ventana propia** (botón del
  embudo, se aplican con *Aplicar*) con dos pestañas: **Factura de reembolso**
  (filtros por campo, con criterios nuevos: correo, con/sin asiento, fecha de
  autorización, usuario como lista, reembolsado, subtotal, descuento, cantidad
  de terceros, proveedor, RUC y comprobante de reembolso, observaciones,
  autorización y clave) y **Detalles** (búsqueda dentro de líneas, comprobantes
  de terceros, formas de pago e información adicional). Los filtros activos se
  ven como etiquetas dentro del cuadro y la tabla se atenúa mientras carga.
- **1.2** — El módulo respeta ahora el **cierre contable**: no se puede operar
  sobre una factura de reembolso cuyo período esté cerrado. Antes no se comprobaba.
- **1.0** — Versión inicial: creación, edición, terceros reembolsados
  (vinculados a Compras o manuales), envío al SRI, asiento contable de
  cuenta puente, PDF y correo. Sin WhatsApp e integración simple con
  Cuentas por Cobrar (sin aparecer aún en su listado/antigüedad de saldos).
- **1.1** — Botón **Excel** en la barra de acciones del modal: exporta
  detalle, terceros reembolsados, totales y forma de pago a una hoja de
  cálculo (mismo patrón que Factura de Venta).
