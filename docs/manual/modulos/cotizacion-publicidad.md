---
titulo: Cotización de Publicidad
resumen: Cotizaciones de servicios publicitarios con comisión de agencia, versiones, costos reales por proveedor, utilidad y generación de la factura de venta.
categoria: Ventas
ruta_modulo: modulos/cotizacion-publicidad
tipo: modulo
visibilidad: todos
etiquetas: cotizacion de publicidad, cotizacion publicidad, cotizaciones de publicidad, publicidad, agencia de publicidad, agencia, medios, campana, campana publicitaria, pauta, proyecto, presupuesto, cotizar, cotizacion, proforma de publicidad, oferta, ordenar, ordenamiento, ordenar columnas, comision de agencia, comision, fee de agencia, ejecutivo, ejecutivo de cuenta, vendedor, ciudades, dias, categorias, categoria de servicio, version, nueva version, versiones, v1, v2, aprobar cotizacion, rechazar cotizacion, anular cotizacion, convertida, costos, costo real, costos por proveedor, factura del proveedor, utilidad, margen, perdida, rentabilidad, resumen, generar factura, facturar cotizacion, factura de venta, enviar por correo, correo, pdf, exportar excel, favorito, estrella, valor por defecto, informacion, quien creo, historial, auditoria, exportar pdf, pdf del listado, descargar listado, doble clic, cotizacion duplicada, factura duplicada, error de conexion, codigo de porcentaje, codigoPorcentaje, iva 5%, iva al subtotal, iva linea a linea, informacion adicional, info adicional, campos adicionales, orden de compra, dias de credito, plazo, credito, vencimiento, plazo en meses, plazo en anos, meses de credito, unidad de tiempo, carpetas, agrupar por cliente, vista agrupada, vista de lista, arbol, expandir, contraer, cotizaciones por cliente, ultima version
version: 1.7
orden: 0
estado: activo
---

La **Cotización de Publicidad** sirve para presupuestar servicios publicitarios a
un cliente: cada línea es un servicio con su categoría, precio, ciudades, días y
cantidad, y sobre el subtotal se suma la **comisión de agencia** y el IVA. La
cotización se puede versionar, aprobar, enviar por correo y, una vez aprobada,
convertir en una **factura de venta**. Además permite registrar lo que realmente
costó cada servicio a los proveedores y ver la **utilidad** obtenida.

## Qué es y para qué sirve

- Arma el presupuesto de un proyecto publicitario para un cliente.
- Lleva un número propio por cliente y año, con **versiones** (V1, V2…) para
  las revisiones que pida el cliente.
- Registra los **costos reales** de cada línea por proveedor y compara lo
  cotizado contra lo gastado.
- Genera la **factura de venta** cuando el cliente aprueba.

La cotización no tiene efecto tributario ni contable: eso lo hace la factura que
se genera desde ella.

## Requisitos previos

- **Clientes** registrados (se puede crear uno desde el propio modal).
- **Tarifas de IVA** activas.
- Para generar la factura: una **serie** de facturación configurada y los
  **productos** del catálogo con que se va a facturar.
- Para registrar costos: los **proveedores**; si se quiere tomar el costo de una
  factura de compra, esa compra debe estar registrada en **Compras**.

## Estados de la cotización

| Desde | Puede pasar a |
|-------|---------------|
| Borrador | Aprobada, Anulada |
| Aprobada | Rechazada, Anulada |

Cualquier otro cambio se rechaza. Al generar la factura, la cotización pasa a
**Convertida**.

- **Borrador**: se está preparando. Es el único estado en que se puede editar.
- **Aprobada**: el cliente la aceptó. Ya se puede facturar.
- **Rechazada**: el cliente no la tomó.
- **Anulada**: se descarta. El sistema pide confirmar porque no se puede deshacer.
- **Convertida**: ya generó una factura de venta.

Los botones **Aprobar**, **Rechazar** y **Anular** de la barra superior solo
aparecen en los estados en que esa acción es posible.

## Cómo se usa

1. Pulse **Nueva**.
2. Complete la **Fecha**, el **Proyecto**, el **Presupuesto** del cliente, el
   **Ejecutivo**, el **Cliente** y el **Contacto**.
3. Elija la **Tarifa IVA** y la **Comisión (%)** (por defecto 17%).
4. Agregue las líneas con **Agregar línea**: categoría, descripción, precio,
   ciudades, días y cantidad.
5. Pulse **Guardar**. El número se genera al guardar y la cotización queda en
   **Borrador**.
6. Envíela al cliente con **PDF** o **Enviar por correo**.
7. Si la acepta, pulse **Aprobar**.
8. Pulse **Generar factura de venta** (barra superior) o **Generar Factura**
   (pestaña Facturas).

## Campos del formulario

| Campo | Obligatorio | Qué significa |
|-------|-------------|---------------|
| Fecha | Sí | Fecha de emisión. Su año forma parte del número. |
| N° Cotización | — | Lo asigna el sistema al guardar. |
| Proyecto | No | Nombre del proyecto o campaña. |
| Presupuesto | No | Lo que el cliente tiene previsto gastar. Se compara con el total en la pestaña Resumen. |
| Ejecutivo | No | Vendedor responsable. Se puede fijar uno favorito con la estrella. |
| Cliente | Sí | Se busca por RUC o razón social. |
| Contacto | No | Persona de contacto del cliente. |
| Observaciones | No | Notas internas. |
| Tarifa IVA | Sí | Tarifa que se aplica a toda la cotización. Se puede fijar una favorita con la estrella. |
| Comisión (%) | No | Comisión de agencia, entre 0 y 100. Por defecto 17; se puede fijar otra favorita con la estrella. |

### Líneas de la cotización

| Columna | Qué significa |
|---------|---------------|
| Categoría | Tipo de servicio publicitario (ver *Categorías*). |
| Descripción | Texto libre del servicio. Obligatoria. |
| Precio | Precio unitario. No puede ser negativo. |
| Ciudades / Días | Datos informativos: **no** afectan el cálculo. |
| Cant. | Cantidad. Debe ser mayor a cero. |
| Subtotal | Precio × Cantidad. |

## Cómo se calcula el total

1. **Subtotal** = suma de Precio × Cantidad de todas las líneas.
2. **Comisión de agencia** = Subtotal × Comisión (%).
3. **IVA** = (Subtotal + Comisión) × tarifa de IVA elegida.
4. **TOTAL** = Subtotal + Comisión + IVA.

## Número y versiones

El número se forma con un correlativo **por cliente y por año**, el año y la
versión: por ejemplo `001-2026 V1`. La primera cotización de un cliente en un año
es la 001, la siguiente de ese mismo cliente la 002, y así.

El botón **Nueva versión** crea una copia con el **mismo número** y la versión
siguiente (V2, V3…):

- Queda en **Borrador**, con la fecha del día.
- Copia el cliente, ejecutivo, contacto, proyecto, presupuesto, tarifa de IVA,
  comisión, observaciones y las líneas.
- **No** copia los costos: cada versión registra los suyos.

La versión original no cambia.

Aunque dos personas guarden al mismo tiempo cotizaciones del mismo cliente (o
pulsen **Nueva versión** a la vez), cada una recibe su propio número o versión:
nunca salen dos iguales.

## Costos reales por proveedor (pestaña Costos)

Después de guardar la cotización, la pestaña **Costos** muestra cada línea
cotizada con su valor y permite registrar lo que costó realmente. Una línea puede
tener costos de varios proveedores: use el botón **+** de la línea para agregar otro.

En cada fila de costo:

- **Proveedor**: se busca por nombre o identificación.
- **N° Factura**: se puede escribir libremente o buscar entre las facturas de
  compra ya registradas de ese proveedor. Al elegir una, el **Costo** se llena
  con el subtotal (sin impuestos) de esa compra. No se ofrecen notas de crédito
  ni de débito, ni las facturas que ya se usaron en otra línea de esta cotización.
- **Costo** y **Observación**.

Pulse **Guardar costos**. Debajo se ve la **Utilidad** (o **Pérdida**) y su
porcentaje: lo que se cobra (subtotal + comisión, sin IVA) menos el costo
registrado. Las filas sin proveedor, factura ni costo no se guardan.

Guardar costos no cambia el estado ni los valores cotizados.

## Resumen de la cotización (pestaña Resumen)

Muestra:

- Tarjetas con **Subtotal cotizado**, **Comisión agencia**, **IVA**, **Total
  cotizado**, **Costo real** y **Utilidad** o **Pérdida** con su margen.
- Un aviso si hay líneas que todavía no tienen costo: la utilidad puede no ser
  definitiva.
- La comparación del **presupuesto del cliente** contra el total cotizado.
- Tablas **Detalle por línea**, **Por categoría** (cotizado, costo, utilidad y
  margen) y **Por proveedor** (facturas usadas y costo total).
- Si ya se facturó, la fecha en que se facturó.

## Generar la factura de venta

Solo se puede generar si la cotización está **Aprobada** (o **Convertida** cuya
factura anterior fue anulada) y **no existe otra factura activa** generada desde
ella. Requiere permiso de **crear** en este módulo.

1. Pulse **Generar factura de venta** (barra superior) o **Generar Factura**
   (pestaña Facturas).
2. En la ventana **Generar Factura de Venta**:
   - **Fecha**: viene con la fecha de hoy.
   - **Serie** y **Secuencial**: el secuencial se carga solo al elegir la serie.
     Con la estrella junto a **Serie** se fija la serie favorita, que viene
     elegida la próxima vez.
   - **Cliente**: viene el de la cotización; se puede cambiar.
   - **Productos**: cada línea debe ser un **producto del catálogo**, con su
     cantidad y precio. La primera línea trae como precio el subtotal de la
     cotización (sin comisión ni IVA). El IVA de cada línea sale de la tarifa del
     producto, y los totales de la ventana se calculan igual que la factura:
     según la configuración de facturación del establecimiento de la serie
     elegida (IVA al subtotal o línea por línea). Si cambia de serie, los totales
     se recalculan.
   - **Info. Adicional** (pestaña bajo los productos): viene propuesta con el
     **Proyecto**, la **Cotización de publicidad origen** (número y versión) y el
     **Contacto**, si los hay. Puede cambiar o quitar cualquiera y agregar otras
     con **Agregar línea** (por ejemplo, la orden de compra del cliente). Cada
     línea necesita concepto y detalle; máximo 300 caracteres en cada uno.
   - **Crédito**: el plazo de la factura, con un número (**Días de crédito**) y
     su unidad (**Plazo**: Días, Meses o Años). Viene con el plazo de la ficha
     del cliente, en días, y cambia si elige otro cliente; se puede modificar.
     Máximo 10 años (3.650 días, 121 meses o 10 años).
3. Pulse **Generar Factura**.

La factura **no** copia las líneas de la cotización: se factura con los
productos que elija en esa ventana. Además:

- Lleva el ejecutivo de la cotización como vendedor y sus observaciones.
- Lleva la **Info. Adicional** que dejó en la ventana. El sistema agrega además,
  como en toda factura, los campos obligatorios del SRI (p. ej. RUC del
  proveedor) y el correo del cliente.
- Se registra con forma de pago SRI 01 por el total, con el plazo y la unidad
  elegidos (así salen en el XML y en el RIDE, p. ej. «3 Meses»). La factura
  guarda además sus días equivalentes (30 por mes, 365 por año), y de ahí sale
  la fecha de vencimiento en Cuentas por Cobrar.
- El IVA se calcula según la configuración de facturación del establecimiento de
  la serie elegida, y cada tarifa sale con su código del SRI (5 %, 13 %, exento,
  no objeto, etc.).

Al terminar aparece el aviso *«Se ha generado una factura de venta para que sea
revisada y autorizada.»*, la cotización pasa a **Convertida** y la factura se ve
en la pestaña **Facturas** (fecha, número, valor total y estado). La revisión y
el envío al SRI se hacen desde **Facturas de Venta**.

## Enviar por correo y PDF

- **PDF**: genera la cotización con los datos del cliente, proyecto, contacto y
  fecha, las líneas (categoría, descripción, ciudades, días, cantidad, precio y
  subtotal) y los totales: subtotal, comisión de agencia, IVA y total.
- **Enviar por correo**: pide los correos destino, separados por coma. Si lo
  deja vacío, se usa el correo del cliente. El correo lleva el PDF adjunto con el
  asunto *Cotización de Publicidad* y el número.

Ambos botones aparecen cuando la cotización ya está guardada.

## Categorías

El botón **Gestionar categorías** de la barra superior abre la lista de
categorías de servicio publicitario de la empresa: se pueden agregar, renombrar
y eliminar. Una categoría que ya se usa en alguna cotización no se puede eliminar.

## Vista agrupada por cliente (carpetas)

Con los botones **Agrupada** y **Lista** (arriba a la derecha, junto a la
paginación) se elige cómo ver el listado. La elección se recuerda para cada
usuario; la primera vez se ve **Agrupada**.

La vista **Agrupada** funciona como carpetas en tres niveles:

1. **Cliente**: nombre, RUC / CI, cuántas cotizaciones tiene y su total.
2. **Cotización** (por ejemplo `001-2026`): al abrir el cliente se ve cada
   cotización con los datos de su **última versión** (fecha, proyecto,
   ejecutivo, presupuesto, comisión, total y estado) y cuántas versiones tiene.
3. **Versiones**: al abrir la cotización se ven sus versiones (V3, V2, V1…), de la
   más nueva a la más antigua. Un clic en una versión abre la cotización, como en
   la lista.

Haga clic en la fila del cliente o de la cotización (o pulse Enter sobre ella)
para abrirla o cerrarla. Los botones con flechas abren o cierran todas las
carpetas de la página. Las carpetas que abrió siguen abiertas al guardar,
cambiar de página u ordenar.

**Totales**: el total del cliente suma **solo la última versión** de cada
cotización. Las versiones anteriores no se suman, porque son la misma cotización
corregida (sumarlas contaría la misma venta varias veces).

Otras reglas de la vista agrupada:

- Se pagina por **cliente**: «1-25/40 clientes» son 25 clientes de 40.
- El buscador y los filtros funcionan igual que en la lista. Entran los clientes y
  cotizaciones que tienen al menos una versión que cumple la búsqueda, y las
  carpetas salen **abiertas** para ver lo encontrado. Bajo cada cotización se ven
  las versiones que cumplen la búsqueda, pero la fila de la cotización siempre
  muestra su última versión real.
- **Orden**: los clientes van por nombre (A-Z; Z-A si ordena Cliente de mayor a
  menor). Las demás columnas ordenan las cotizaciones dentro de cada cliente,
  según los datos de su última versión.
- **PDF y Excel** salen agrupados igual: una fila por cliente, por cotización y
  por versión. El Excel trae la columna **Tipo** (Cliente, Cotización, Versión)
  para filtrar en Excel, y el total final suma solo las últimas versiones.

## Buscar y filtrar el listado

El listado muestra Número, Fecha, Cliente, Contacto, Proyecto, Ejecutivo,
Presupuesto, Comisión %, Total, Estado y Observaciones, y se puede descargar en **PDF** y **Excel** con el mismo filtro
y el mismo orden que se ve en pantalla (el PDF trae el total de las cotizaciones
listadas).

Los filtros permiten buscar por fecha de emisión, estado, Nº cotización (por
ejemplo `001-2026 V1`), número, versión, categoría, usuario que registró, rangos
de valores (total, presupuesto, comisión %, subtotal, valor de comisión, IVA),
cliente, RUC / CI, ejecutivo, contacto, proyecto, observaciones y factura
generada.

### Ordenar el listado

Haga clic en el título de una columna para ordenar por ella; un segundo clic
invierte el sentido. Con **Shift + clic** en otra columna se agregan más criterios
(hasta tres): por ejemplo, Cliente y, dentro de cada cliente, Número. Ordenar no
borra los filtros aplicados, el orden elegido se recuerda la próxima vez y el
Excel sale en el mismo orden. La columna **Número** ordena por año, número y
versión, tal como se muestra (`001-2026 V1`), y **Presupuesto** ordena como valor
numérico.

La búsqueda libre dentro de las cotizaciones encuentra descripciones,
categorías, valores, proveedores y facturas de proveedor de la pestaña Costos.

## Permisos

| Acción | Permiso |
|--------|---------|
| Ver el listado, abrir cotizaciones, PDF, correo y Excel | Ver |
| Crear cotizaciones, nuevas versiones, categorías y generar la factura | Crear |
| Modificar, aprobar, rechazar, anular, guardar costos y renombrar categorías | Actualizar |
| Eliminar cotizaciones y categorías | Eliminar |

Sin **acceso total**, el usuario solo ve las cotizaciones que él registró.

## Reglas de negocio

- Solo se edita una cotización en **Borrador**.
- Una cotización **Convertida** no se puede eliminar.
- No puede haber dos facturas activas generadas desde la misma cotización: para
  generar otra hay que anular la anterior.
- Al editar, las líneas que se conservan mantienen sus costos; si se quita una
  línea, se borran también sus costos.
- **Un guardado = un registro**: un doble clic en **Guardar** o en **Generar
  Factura**, o volver a pulsarlo después de un *«Error de conexión»*, no crea una
  segunda cotización ni una segunda factura. Si el primer intento sí llegó a
  guardarse, el sistema avisa *«La cotización ya estaba registrada; no se creó
  otra.»* o *«La factura ya estaba generada; no se creó otra.»*.
- Si dos personas intentan generar la factura de la misma cotización a la vez,
  solo una lo logra; la otra recibe *«Ya existe una factura activa para esta
  cotización…»*.

## Integraciones con otros módulos

- **Facturas de Venta**: recibe la factura generada, que queda enlazada a la
  cotización.
- **Compras**: sus facturas se pueden usar como costo real de una línea.
- **Clientes**, **Productos**, **Proveedores** y **Vendedores**: catálogos que se
  usan en la cotización y en la factura. Desde la barra superior se puede
  registrar un cliente o un producto nuevo.

## Errores frecuentes

- **Debe seleccionar un cliente.** / **Debe seleccionar la tarifa de IVA.**:
  complete esos campos antes de guardar.
- **Debe agregar al menos un ítem a la cotización.**: agregue una línea.
- **Fila …: la descripción es obligatoria.** / **Fila …: la cantidad debe ser
  mayor a cero.**: corrija la línea indicada.
- **La comisión de agencia debe estar entre 0 y 100.**: revise el porcentaje.
- **Solo se pueden editar cotizaciones en estado borrador.**: para cambiar una
  cotización ya aprobada, cree una **Nueva versión**.
- **No se puede cambiar de '…' a '…'.**: ese cambio de estado no está permitido
  (ver *Estados de la cotización*).
- **La cotización debe estar aprobada para generar una factura.**: apruébela primero.
- **Ya existe una factura activa para esta cotización. Anúlela antes de generar
  otra.**: revise la pestaña Facturas.
- **Seleccione un producto del catálogo en cada línea**: en la ventana de
  factura, cada línea debe tener un producto elegido de la lista.
- **Complete el concepto y el detalle de cada línea de Info. Adicional (o quite
  la línea)**: en la pestaña Info. Adicional hay una línea a medias.
- **El plazo debe ser un número entero entre 0 y … (máximo 10 años)** / **El
  plazo de crédito: el máximo permitido es 3.650 días…**: revise la pestaña
  Crédito: el número y su unidad (que no tenga un teléfono o una fecha escritos).
- **El cliente no tiene correo registrado. Ingrese uno manualmente.**: escriba el
  correo en la ventana de envío o regístrelo en la ficha del cliente.
- **No se pudo enviar el correo. Verifica la configuración de correo o el
  destinatario.**: revise la configuración de correo de la empresa o la dirección.
- **No se puede eliminar una cotización ya convertida a factura.**
- **No se puede eliminar: la categoría está en uso en una o más cotizaciones.**

## Historial de cambios

- **1.0** — Versión inicial del manual.
- **1.1** — Ordenamiento corregido: ya no recarga la página ni borra los filtros, admite varias columnas (Shift + clic), Número ordena por año/número/versión y Presupuesto como número; el Excel sale en el mismo orden.
- **1.2** — Listado con el diseño estándar del sistema: botón **PDF** del listado (junto a Excel, con aviso de descarga), todas las columnas ordenables (también Contacto y Observaciones) y encabezados fijos al bajar.
- **1.3** — Ventana con el diseño estándar: encabezado y pestañas como el resto de documentos, pestaña **Información** (quién creó y modificó la cotización y su historial; solo administradores), estrellas de favorito en **Comisión (%)** y en la **Serie** de Generar Factura, y las estrellas se actualizan al abrir otra cotización.
- **1.4** — Un doble clic o un reintento tras un error de conexión ya no duplica la cotización ni la factura; el número y la versión se asignan sin repetirse aunque se guarde a la vez. Generar Factura: los totales de la ventana usan el modo de IVA de la serie elegida (igual que la factura) y cada tarifa sale con su código del SRI correcto (antes 5 %, 13 %, exento y no objeto salían con un código equivocado).
- **1.5** — Generar Factura: pestañas **Info. Adicional** (propuesta con Proyecto, cotización origen y Contacto; editable, con Agregar línea) y **Crédito** (días de crédito, por defecto el plazo del cliente), como en Factura de Venta.
- **1.6** — Generar Factura: selector **Plazo** (Días, Meses o Años) junto a los días de crédito; la forma de pago y el XML llevan esa unidad y el vencimiento usa sus días equivalentes.
- **1.7** — Vista **Agrupada** por cliente (carpetas Cliente → Cotización → Versiones) junto a la vista **Lista**; el total del cliente suma solo la última versión de cada cotización; PDF y Excel agrupados.
