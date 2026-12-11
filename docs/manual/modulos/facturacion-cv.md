---
titulo: Facturación de Consignaciones
resumen: Factura la mercadería consignada que el cliente sí vendió y genera la factura de venta.
categoria: Ventas
ruta_modulo: modulos/facturacion-cv
tipo: modulo
visibilidad: todos
etiquetas: facturacion de consignacion, registro de cambio, cambio de productos, reposicion, etiqueta cambio, buscar facturacion, buscador, filtros, filtrar facturaciones, buscar por producto, buscar por lote, buscar por consignacion, chips, facturar consignacion, consignacion vendida, liquidacion de consignacion, cobrar consignacion, descuento en consignacion, descuento por linea, descuento porcentaje, aplicar descuento a todos, precio de lista en consignacion, generar factura, borrador, saldo facturable, observaciones en la factura, informacion adicional, info adicional, cajero, vendedor en la factura, vendedor obligatorio, exige vendedor, seleccione el vendedor, lento, demora al generar factura, tarda en guardar, iva del registro de cambio, iva del producto, iva al subtotal, iva linea por linea, calculo del iva, diferencia de centavos en el iva, iva 5%, exento, no objeto de iva, codigo de tarifa, aparecen documentos que no busque, resultados que no corresponden, buscar por producto en el listado, el descuento no se aplica, la factura sale sin descuento, se pierde el descuento, descuento en cero, coma decimal, punto decimal, separador de decimales, escribir con coma, cambios sin guardar, no se pudo generar la factura, observaciones largas, no me deja escribir mas, limite de caracteres, maximo 300 caracteres, value too long, asiento de reingreso, no contabilizar consignaciones, sin reingreso, modulos que contabilizan, acceso denegado a la bodega, bodega no asignada, otra bodega, no me deja facturar, imprimir, impresora, asiento de documento anulado, asiento sigue contabilizado, no se anulo el asiento, no se pudo anular el asiento contable, item adicional, items adicionales, agregar item, agregar producto, agregar servicio, producto que no esta en la consignacion, cobrar transporte, flete, servicio adicional, otro producto en la factura, configuracion de facturacion, precio no editable, lote obligatorio, nup obligatorio, caducidad obligatoria, editar iva, lista de precios, facturacion migrada, asiento migrado, corregir asiento, editar asiento de reingreso, no deja modificar el asiento
version: 1.31
orden: 47
estado: activo
---

Cuando el cliente **sí vende** la mercadería que se le dejó en consignación, hay
que cobrársela. Este módulo arma ese cobro: se eligen las líneas vendidas de una
o varias consignaciones, se fijan precio y descuento, y al confirmarlo el sistema
emite la **factura de venta** correspondiente. Es la contraparte de
[Retornos de consignación](modulos/retornos-cv), que devuelve lo que **no** se
vendió.

## Qué es y para qué sirve

Es un documento propio, con su **fecha, serie y secuencial** independientes de la
factura de venta. Sirve para:

- Juntar en un solo cobro líneas de **varias consignaciones**, incluso de
  clientes distintos.
- Facturar a un **cliente distinto** del que recibió la consignación.
- Facturar **solo una parte** de lo consignado (el resto queda con saldo).
- Ajustar el **precio** y aplicar **descuentos** antes de emitir la factura.
- Agregar **ítems adicionales** que no vienen de una consignación (un servicio
  como el transporte, o un producto vendido en el momento), para que salgan en
  la misma factura.

El saldo facturable de cada línea es
`consignado − retornado − facturado − entregado a cambio`, y solo descuenta
documentos ya **facturados**: un borrador no reserva saldo.

**Registros de cambios de productos.** Cuando un
[Cambio de productos](modulos/cambio-producto-cv) entrega al cliente una unidad
que tenía en consignación, el sistema crea aquí, solo, un documento
**Facturada** con la **factura de venta** de la unidad que el cliente devolvió.
Se reconoce por la etiqueta **Cambio** junto al estado y por el aviso del modal:

- no genera factura nueva ni modifica la factura original;
- lleva el precio de la consignación y el **IVA vigente de cada producto**,
  igual que una facturación hecha aquí;
- no reingresa inventario ni tiene asiento propio (los lleva el cambio);
- tiene su propio número de esta serie y sus observaciones dicen de qué cambio
  viene;
- es de **solo lectura**: no se edita, duplica ni elimina aquí. Si el cambio
  pasa a borrador, se anula o se elimina, este documento queda **Anulado**.

Esa unidad cuenta como **facturada** en el saldo de la consignación. El
*entregado a cambio* de la fórmula solo queda para cambios anteriores a estos
registros.

El sistema anterior hacía lo mismo con cada cambio. Esas facturaciones migradas
quedan marcadas **Cambio** y en solo lectura cuando se migran (o se vuelven a
migrar) los Cambios de productos, que las enlazan a su cambio. Conservan su
número y sus observaciones originales.

## Requisitos previos

- Consignaciones en estado **Entregada** con saldo pendiente de facturar.
- Un **secuencial propio** configurado por punto de emisión, del tipo
  *Facturación consignaciones ventas* (Empresa → Secuenciales). Sin él no
  aparecen series en el modal y no se puede guardar.
- El secuencial de **Facturas de venta**, porque el segundo paso emite una
  factura normal.
- Permiso sobre el submódulo en `/config/permisos-modulos`.

## Cómo se usa

El listado muestra **Fecha, Secuencial, Cliente, Factura, Observaciones y
Estado**. Todas esas columnas se pueden ordenar, ocultar y redimensionar por
usuario, y el buscador filtra el listado (ver *Buscar y filtrar el listado*).
Al hacer clic en una fila se abre el documento.

El flujo tiene **dos pasos** a propósito: primero se arma y revisa el documento,
y solo cuando está correcto se emite la factura.

1. **Nueva** abre el modal. Se elige fecha y serie; el secuencial lo asigna el
   servidor al guardar.
2. **Cargar consignación**: se busca por número de consignación o por cliente y
   se marcan las líneas a facturar. En esa misma pantalla se define, por línea,
   el **precio** (el de la consignación o uno de la lista de precios), la
   **cantidad** (nunca mayor al saldo) y el **descuento**.
3. **Agregar seleccionados** lleva las líneas a la tabla del documento. Si aún no
   hay cliente, se toma el de la consignación junto con su vendedor, días de
   crédito, forma de pago y correo.
4. Se completan Info. Adicional, Forma de pago SRI y Crédito en el pie, igual que en una factura de venta. *Info. Adicional* arranca con una fila cuyo concepto ya dice **Observaciones** y el detalle en blanco: ahí se escribe lo que debe salir en la factura bajo ese concepto (si se deja vacío, la fila no viaja). Aparecen además, con un candado, las líneas que el sistema mantiene solo (correo del cliente, vendedor y cajero): no se editan ahí, se cambian en su propio campo, y son las que viajarán a la factura.
   Para cobrar algo que **no** salió en consignación, use **Agregar ítem adicional**
   (ver *Ítems adicionales*).
5. **Guardar** deja el documento en **Borrador**: todavía no toca inventario ni
   emite nada, y se puede seguir editando.
6. **Generar factura** guarda primero los cambios que estén en pantalla (por si
   se retocó un descuento o se añadió una línea después del último *Guardar*),
   reingresa la mercadería al inventario y emite la **factura de venta**. El
   documento pasa a **Facturada** y queda ligado a esa factura (el número se ve
   en la barra superior del modal). Si al guardar algo no cuadra —saldo
   insuficiente, período contable cerrado, descuento mayor al subtotal— se avisa
   y **no se emite nada**.
7. Si el usuario tiene permiso de ver **Facturas de Venta**, al terminar el
   sistema pregunta si desea **ir a ese módulo**: al aceptar, se abre el listado
   de facturas ya filtrado por el número recién generado. Si no tiene ese
   permiso, solo se muestra la confirmación y se queda en Facturación de
   Consignaciones.

## Buscar y filtrar el listado

Arriba de la tabla hay un solo grupo: el botón del **embudo**, el cuadro de
búsqueda y los botones de columnas, PDF y Excel.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en las columnas del documento: fecha,
número (serie y secuencial), cliente, factura de venta y observaciones. Puede
escribir varias palabras en cualquier orden y no importan mayúsculas ni tildes.
Mientras busca, aparece un **círculo girando** al final del cuadro y la tabla se
ve atenuada.

**Lo que NO entra en la búsqueda libre, y dónde buscarlo.** El cuadro devuelve
solo documentos donde se vea por qué coinciden; el resto se consulta en la
ventana de filtros (botón del embudo):

| Dato | Dónde se busca |
|------|----------------|
| Productos facturados, lote y NUP | Pestaña *Búsqueda por detalle* |
| N° de las consignaciones de origen | Pestaña *Búsqueda por detalle* |
| RUC o cédula del cliente | Pestaña *Facturación* → **RUC / cédula** |
| Vendedor, total, usuario que registró e información adicional | Pestaña *Facturación* |
| Estado | Pestaña *Facturación* |

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios,
en dos pestañas. Llene los que necesite y pulse **Aplicar**; nada se aplica
hasta ese momento. La ventana solo se cierra con la X, Cancelar, Aplicar o
Limpiar filtros.

**Pestaña Facturación** (datos de la cabecera):

| Bloque | Filtros |
|--------|---------|
| Documento | Fecha de emisión (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), estado (borrador, facturada, anulada), serie, Nº documento, secuencial, factura de venta, consignación de origen, con o sin asiento de reingreso, vendedor, usuario que registró |
| Valores | Total, subtotal e IVA (cada uno con mínimo y máximo) |
| Cliente | Cliente, RUC / cédula, observaciones |

Los selectores *Serie*, *Vendedor* y *Usuario que registró* listan solo lo que
la empresa ya usó en estos documentos.

**Pestaña Búsqueda por detalle** (lo que hay dentro del documento). Es un único cuadro,
**Buscar libremente dentro de las facturaciones**: escriba un producto, un
código, un lote, un NUP, una bodega, el número de una consignación de origen o
un dato de la información adicional (por ejemplo un correo), y aparece la lista
de **cada coincidencia** con el documento al que pertenece (número, fecha,
cliente y estado). Un clic en la fila deja el listado mostrando solo ese
documento; el ícono de la derecha lo abre directamente.

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**. La **×** quita solo ese filtro, y con el cuadro vacío la tecla
**Retroceso** quita el último. El PDF y el Excel del listado salen con los
mismos filtros.

## Ítems adicionales

Además de las líneas que vienen de las consignaciones, el documento puede llevar
**ítems adicionales**: productos o servicios del catálogo que no se dejaron en
consignación, por ejemplo el transporte o un producto extra que el cliente compra
en el momento. Salen en la misma factura de venta.

1. Debajo de la tabla, pulse **Agregar ítem adicional**. Aparece una fila con la
   etiqueta **Adicional** en la columna *Consignación*.
2. En *Producto* escriba el código o el nombre y elíjalo de la lista. La lista
   muestra el precio y, si es un bien, el stock de la bodega de la fila (los
   servicios se marcan **Servicio**). Para cambiar de producto, pulse
   **Retroceso** o **Suprimir** en el campo: se limpia la selección entera.
3. Elija la **Bodega**. Es obligatoria si el producto es inventariable: la
   factura saca de ahí su stock. Para un servicio puede quedar *Sin bodega*. Solo
   se ofrecen las bodegas asignadas al usuario.
4. Ajuste **Precio** (se propone el precio base del producto), **Cant.** y
   **Desc.**: se editan en la misma fila y el descuento rápido funciona igual.
   Lo que se puede cambiar depende de la configuración de facturación de la
   serie (ver *Configuración de facturación en los ítems adicionales*).
5. **Guardar** y **Generar factura** como siempre.

### Configuración de facturación en los ítems adicionales

Los ítems adicionales cumplen la **configuración de facturación del
establecimiento de la serie** elegida en el documento (Empresas → pestaña
Facturación), igual que una factura de venta. Si cambia de serie, la fila se
ajusta sola a la configuración de la nueva serie.

| Configuración | Qué pasa en el ítem adicional |
|---|---|
| ¿Se puede editar el precio en la factura? = No | El precio no se escribe: se usa el precio base del producto o se elige uno de su **lista de precios**. |
| ¿Se puede editar el descuento? = No | La fila no admite descuento (queda en 0.00). |
| ¿Se puede editar el IVA? = Sí | La columna IVA muestra un selector para cambiar la tarifa de esa fila. Con *No*, se usa siempre la del producto. |
| Lote obligatorio / Fecha de caducidad obligatoria | En la columna *Lote* aparece un selector con los lotes que tienen saldo en la bodega de la fila (con su vencimiento). Hay que elegir uno. Solo para productos inventariables. |
| NUP obligatorio | Aparece un campo para escribir el NUP o número de serie. Solo para productos inventariables. |
| Decimales de precio y cantidad | El precio y la cantidad se redondean a los decimales de la serie. |
| Facturar solo con stock positivo | Se revisa el stock de la bodega (y del lote, si se eligió) **al guardar** y otra vez **al generar la factura**. |
| Valor límite para consumidor final | Si el cliente es Consumidor Final y el total llega a ese valor, no se deja guardar. |

El servidor vuelve a revisar todas estas reglas al guardar, aunque la pantalla
ya las haya aplicado.

Reglas de los ítems adicionales:

- El documento necesita **al menos una línea de consignación**: los ítems
  adicionales no se facturan solos (para eso está Facturas de Venta).
- **No afectan el saldo** de ninguna consignación ni aparecen en retornos,
  cambios de productos o reportes de consignaciones.
- El nombre y el **IVA** salen siempre del catálogo del producto; el IVA se
  calcula junto con las líneas de consignación (en modo *al subtotal*, una misma
  tarifa suma las bases de ambas).
- **No tienen reingreso** ni entran al asiento de reingreso: no salieron en
  consignación. Si el establecimiento afecta inventario, la factura saca su
  stock de la bodega elegida, como cualquier venta.
- Si el establecimiento tiene *Facturar solo con stock positivo*, se revisa el
  stock de cada ítem adicional en su bodega al **Guardar** y otra vez al
  **Generar factura**; si no alcanza, no se guarda o no se emite nada.
- Se imprimen en el PDF y el Excel del documento, después de las líneas de
  consignación, y **Crear nueva desde esta** los copia tal cual.

## Descuentos

El descuento funciona igual que en [Facturas de Venta](modulos/factura-venta):

- **Columna Desc. editable** en la tabla del documento. Se escribe el valor en
  dólares de esa línea y el subtotal y los totales se recalculan al instante. No
  hace falta quitar la línea y volver a cargarla para corregir un descuento.
- **Botón `+` de descuento rápido**, al lado del campo. Abre una ventanita con:
  - **Modo**: *Porcentaje (%)* o *Valor ($)*.
  - **Ingreso**: lo que se teclea, y al lado el **Calculado ($)** que resultará.
  - **Aplicar a todos los ítems**: repite el mismo criterio en todas las líneas
    (si es porcentaje, cada línea calcula el suyo sobre su propio subtotal).
- El mismo botón está disponible en el sub-modal **Cargar consignación**, para
  dejar el descuento puesto desde el momento de agregar las líneas.
- El descuento **nunca puede superar el subtotal** de su línea (precio ×
  cantidad): si se excede, el sistema lo recorta a ese tope. El IVA se calcula
  siempre sobre la base ya descontada.
- **Los decimales se separan con punto, no con coma.** Si se teclea una coma, el
  sistema la convierte en punto solo (escribir `1,50` deja `1.50`). Aplica a
  descuento, precio, cantidad y valor de las formas de pago.
- Si en **Empresa** está apagado *«¿Se puede editar el descuento en un producto o
  servicio en la factura?»*, el campo y el botón no aparecen y el descuento se
  muestra solo como dato, exactamente igual que en la factura de venta.

## Campos del formulario

| Campo | Obligatorio | Qué significa |
|-------|-------------|---------------|
| Fecha | Sí | Fecha de emisión del documento. |
| Serie | Sí | Punto de emisión con secuencial de facturación de consignaciones. |
| Secuencial | — | Lo asigna el servidor al guardar; no se teclea. |
| Vendedor | Según configuración | Se precarga con el vendedor del cliente. Es **obligatorio** cuando el establecimiento tiene activo *Mostrar nombre del vendedor en la factura* (Reglas de Facturación); en ese caso la etiqueta muestra un asterisco rojo. |
| Observaciones | No | Nota interna del documento. Pasa al campo Observaciones de la factura de venta (se imprime en el PDF del sistema), pero **no** se copia a la información adicional: lo que deba salir ahí se escribe en la fila *Observaciones* de la pestaña Info. Adicional. Máximo **300 caracteres**. |
| Cliente a facturar | Sí | A quién se le emite. Puede ser distinto del cliente de la consignación. |
| Precio | Sí | Precio de la consignación o uno de la lista de precios del producto. |
| Cant. | Sí | Nunca mayor al saldo facturable de esa línea. |
| Desc. | No | Descuento en dólares de la línea; tope = precio × cantidad. |
| Ítem adicional: Producto | Sí, en cada fila agregada | Producto o servicio del catálogo. Una fila sin producto impide guardar: elíjalo o quite la fila. |
| Ítem adicional: Bodega | Si es inventariable | De dónde sale el stock en la factura. Solo bodegas asignadas al usuario. |
| Ítem adicional: Lote / caducidad / NUP | Según la configuración de la serie | Solo para productos inventariables. Viajan a la factura de venta. |
| Ítem adicional: IVA | No | Tarifa del producto; se puede cambiar solo si la serie permite editar el IVA. |
| Info. Adicional | No | Pares concepto/detalle que viajan a la factura. La primera fila trae el concepto **Observaciones** ya escrito y el detalle en blanco para completarlo a mano; si queda vacía no se guarda ni viaja. Las filas con candado (correo del cliente, vendedor, cajero) las completa el sistema. Concepto y detalle admiten **300 caracteres** cada uno. |
| Forma de pago SRI | No | Una o varias formas con su valor. Si no se indica ninguna, se emite una sola por el total. |
| Días de crédito / Plazo | No | Se precargan con el plazo del cliente. |

## Permisos

- **Ver** muestra el listado y permite abrir los documentos.
- **Crear** habilita *Nueva* y *Crear nueva desde esta* (duplicar).
- **Actualizar** permite editar un borrador y **Generar factura**. Para guardar
  el cambio de un documento existente basta este permiso: no hace falta tener
  además *Crear*.
- **Eliminar** permite borrar un borrador (nunca un documento ya facturado).
- Sin **acceso total**, el usuario ve y edita solo los documentos que él creó;
  con acceso total, los de toda la empresa. El superadministrador ve todo.
- **Bodegas**: para facturar **no** hace falta tener asignada la bodega de la
  consignación. La bodega no la elige quien factura: es la de la consignación de
  origen, y el reingreso y la salida de la factura se hacen en esa misma bodega.
  Los **ítems adicionales** sí usan una bodega elegida por el usuario, y solo
  puede elegir las que tiene asignadas.

## Reglas de negocio

- Solo se puede editar o eliminar un documento en **Borrador**.
- Al guardar y al generar la factura se **revalida el saldo** de cada línea: si
  entretanto otro documento consumió ese saldo, el sistema avisa y no deja
  continuar.
- El descuento se valida también en el servidor: si supera el subtotal de la
  línea, el documento se rechaza con el nombre del producto.
- La base imponible de cada línea es `precio × cantidad − descuento`, redondeada
  a centavos **antes** de calcular el IVA, para que el total del modal coincida
  al centavo con la factura emitida.
- El **IVA** sigue la configuración de facturación del establecimiento
  (*Empresa → Método de cálculo de IVA en facturación*), igual que Facturas de Venta:
  - **Línea por línea**: cada línea calcula su IVA y el total es la suma.
  - **Al subtotal**: el IVA de cada tarifa se calcula una sola vez sobre la
    suma de sus bases; los centavos se reparten entre las líneas para que
    cuadren con ese total.
  Al **Generar factura** el IVA se recalcula con la configuración vigente,
  aunque el borrador se haya guardado antes.
- Al generar la factura, el sistema completa su **información adicional** con lo que el documento ya tiene, sin teclear nada:
  - **Consignación**: el número de cada consignación facturada, solo el secuencial, sin la serie y sin los ceros de relleno (`001-001-000000012` se escribe `12`), separados por coma si son varias.
  - **Observaciones**: solo si el usuario escribió el detalle de la fila *Observaciones* en la pestaña Info. Adicional. El campo *Observaciones* de la cabecera **no** se copia aquí.
  - **Vendedor** y **Cajero**: el vendedor del documento y el usuario que genera la factura, siempre que la empresa los tenga activados en su ficha (*¿Mostrar el cajero / el vendedor en la factura?*).
  - **Correo del cliente** y **RUC Proveedor**: los agrega la factura de venta, igual que en cualquier otra factura.
- **Vendedor obligatorio**: si en *Empresa → Reglas de Facturación* está activo *Mostrar nombre del vendedor en la factura*, el documento no se guarda ni se genera la factura sin vendedor. Se revisa también al **Generar factura**, así que un borrador guardado antes de activar el interruptor debe completarse con su vendedor.
- Si el documento ya trae una línea de información adicional escrita a mano con uno de esos conceptos, manda la suya: el sistema no la duplica ni la pisa. Todas estas líneas salen en el **RIDE** y viajan en el **XML** autorizado.
- **Crear nueva desde esta** (duplicar) solo aparece en documentos *facturada* o
  *anulada*. Recorta cada cantidad al saldo vigente y **escala el descuento en la
  misma proporción**; las líneas sin saldo se omiten.
- Estados: **Borrador** → **Facturada** → **Anulada**.
- **Generar factura es un solo paso**: el reingreso a la bodega, la factura y la marca
  *Facturada* se graban juntos. Si algo falla, no queda nada a medias: ni reingreso
  sin factura ni factura sin consumir el saldo.
- La factura generada **no admite cambios de productos ni cantidades** desde
  Facturas de Venta (sí de cliente, pagos o información adicional): esas cantidades
  son las que se reingresaron y las que consumen el saldo de la consignación. Para
  corregirlas, elimine la factura (vuelve el documento) y genérela de nuevo.

## Integraciones con otros módulos

- **Inventario**: al generar la factura, la mercadería consignada **reingresa** a
  su bodega de origen (movimiento `FACTURACION_CV`) y acto seguido sale como
  venta normal por la factura.
- **Contabilidad**: se registra el asiento de reversa de la consignación (Debe
  *Inventario* / Haber *Mercadería en consignación*, a costo). La pestaña
  **Asiento contable** del modal lo muestra a quien tenga acceso a
  Contabilidad → Asientos Contables. Ese asiento **sigue a la consignación de
  origen**: solo se genera por las líneas cuya consignación tiene asiento. Si la
  empresa no contabiliza las consignaciones (Configuración contable → *Módulos que
  contabilizan*), la mercadería nunca salió de *Inventario*, así que no hay
  reingreso que registrar: la factura de venta descarga el costo directo de
  *Inventario*. La pestaña lo explica y el documento no figura como pendiente.
  El asiento de reingreso ya registrado (también el **migrado** del sistema
  anterior enlazado al documento) se puede **corregir** en esa pestaña con
  **Guardar asiento**, con permiso para modificar asientos contables y siempre que
  su fecha (la actual y la nueva) no esté en un período contable cerrado; un
  asiento corregido a mano ya no se regenera al guardar el documento.
- **Facturas de Venta**: el documento genera una factura de venta normal, con su
  propia numeración, que sigue el circuito habitual de firma y envío al SRI.
- **Consignaciones de venta**: la pestaña *Facturación* del modal de la
  consignación muestra estos documentos como historial de solo lectura.
- Si la factura de venta se **anula o elimina**, el sistema deshace el reingreso,
  anula el asiento, deja este documento en **Anulada** y libera el saldo. Los
  registros de cambios de productos que apuntan a esa misma factura **no** se
  tocan: se gestionan desde su cambio.
- **Cambios de productos**: crea y anula los documentos con etiqueta *Cambio*
  (ver *Qué es y para qué sirve*). La sincronización de asientos y Auditoría
  contable no los tratan como documentos sin asiento.

## Errores frecuentes

- **"No se pudo anular el asiento contable de reingreso de la consignación: …"**: al
  anular o eliminar la factura de venta generada desde este documento, su asiento
  contable se anula en la misma operación; si no se puede, no se cambia nada y el
  texto que sigue dice por qué (lo más común, un período contable cerrado en la fecha
  del asiento). Corrija esa causa y vuelva a intentarlo.
- **«Seleccione el vendedor: la configuración de facturación exige un vendedor
  en la factura»**: el establecimiento tiene activo *Mostrar nombre del vendedor
  en la factura*. Elija el vendedor en la cabecera, guarde y vuelva a generar.

- **No aparecen series en el modal**: falta configurar el secuencial *Facturación
  consignaciones ventas* en el punto de emisión.
- **«No puede facturar X de "Producto": el saldo facturable es Y»**: otro
  documento consumió el saldo mientras el borrador estaba abierto. Vuelva a
  cargar la consignación y ajuste la cantidad.
- **«El descuento de "Producto" no puede superar el subtotal»**: el descuento
  quedó por encima de precio × cantidad, normalmente tras bajar la cantidad
  después de fijarlo. Corrija el valor en la columna *Desc.*
- **No se ve la columna Desc. editable**: la empresa tiene apagada la opción
  *Editar descuento en factura*, o el documento ya no está en borrador.
- **La factura salió sin el descuento**: pasaba al escribirlo con **coma**
  (`1,50`) —el valor se veía en pantalla pero se guardaba en cero— o al retocarlo
  y pulsar *Generar factura* sin guardar. Ambas cosas están corregidas desde la
  versión 1.17. Las facturas ya emitidas no se corrigen solas: hay que anularlas
  (el documento vuelve a quedar disponible) y volver a facturar.
- **«Elija la bodega del ítem adicional …»**: el producto es inventariable y la
  fila quedó *Sin bodega*. Elija la bodega de donde sale.
- **«Stock insuficiente para el ítem adicional …»**: el establecimiento factura
  solo con stock positivo y la bodega elegida no tiene suficiente. Cambie la
  bodega o la cantidad, o registre primero el ingreso.
- **«El precio del ítem adicional … no se puede modificar»**: la serie no
  permite editar el precio. Use el precio base del producto o uno de su lista.
- **«El establecimiento no permite aplicar descuentos en la factura»**: la serie
  no permite descuentos; quite el descuento del ítem adicional.
- **«…: el número de lote es obligatorio…»** / **«…la fecha de caducidad es
  obligatoria…»** / **«…el número de serie (NUP) es obligatorio…»**: la serie
  exige esos datos para los productos inventariables. Elija el lote en la fila
  (si no aparece ninguno, la bodega no tiene saldo con lote) o escriba el NUP.
- **«Para ventas mayores o iguales a $… no se permite el uso de Consumidor
  Final»**: el total supera el límite de consumidor final del establecimiento;
  cambie el cliente.
- **«Para agregar ítems adicionales falta aplicar en la base de datos …»**: el
  sistema se actualizó antes que su base de datos. Avise al administrador.
- **Sin saldo facturable** al buscar una consignación: ya se facturó o se retornó
  toda su mercadería.
- **«No se pudo generar la factura»** con un documento cuyas *Observaciones* eran
  muy largas: hasta la versión 1.19 el campo no tenía tope y la línea de
  información adicional de la factura admite 300 caracteres, así que la emisión
  se cancelaba entera (y se deshacía el reingreso a bodega) sin decir por qué.
  Ahora el campo no deja escribir más de 300 y, si un texto más largo llegara
  por otra vía, la factura lo recorta a 300 en vez de fallar.
- **A un documento migrado del sistema anterior le faltan ítems**: ocurría con
  documentos que repiten el mismo producto en varias líneas (una por número de
  serie / NUP). Los ítems siempre estuvieron guardados; la pantalla los agrupaba
  por línea de consignación y mostraba solo el primero de cada grupo. Ya está
  corregido: basta recargar la página. Si además la consignación de origen
  aparece con saldo pendiente de mercadería que sí se facturó, hay que volver a
  ejecutar la migración de *Facturación de consignaciones* (y de *Retornos*),
  que repara el enlace de esas líneas.
- **«No se pudo generar la factura: Acceso denegado a la bodega seleccionada»**:
  pasaba hasta la versión 1.21 cuando el usuario no tenía asignada la bodega de la
  consignación. Ya está corregido.

## Historial de cambios

- **1.31** — Pestaña **Asiento contable**: el asiento de reingreso (también el de un documento **migrado**) ya se puede **corregir y guardar**; antes solo se mostraba. Líneas sin cuenta en rojo, número y PDF del asiento como en los demás documentos. Período contable cerrado lo sigue bloqueando.
- **1.30** — **Ítems adicionales**: además de las líneas de las consignaciones, el documento admite productos o servicios del catálogo (transporte, un producto extra…) con su bodega, precio, cantidad y descuento. Viajan a la factura de venta como líneas normales, sin reingreso ni efecto en el saldo de las consignaciones. Cumplen la configuración de facturación del establecimiento de la serie (precio, descuento e IVA editables o no, lote, caducidad y NUP obligatorios, decimales, solo stock positivo y límite de consumidor final). Requiere el SQL `database/2026-12-11_facturacion_cv_items_adicionales.sql`.
- **1.29** — **Generar factura** es un solo paso (reingreso, factura y marca *Facturada* juntos): un fallo ya no deja reingresos sin factura ni facturas sin consumir el saldo. La factura generada ya no admite cambiar productos ni cantidades desde Facturas de Venta, y ahora nace con su XML.
- **1.28** — Corrección: al anular o eliminar la factura de venta de origen, si el
  asiento de reingreso no se puede anular, la factura tampoco se anula y se muestra el
  motivo. Antes el documento quedaba Anulado con su asiento de reingreso todavía
  contabilizado y el error solo quedaba en el registro del servidor.
- **1.27** — El IVA se calcula con la configuración de facturación (al
  subtotal o línea por línea) del establecimiento de la **serie elegida**; antes
  se tomaba la del primer establecimiento de la empresa. Al cambiar de serie los
  totales se recalculan. Redondeo corregido (98,10 × 15% = 14,72). El registro
  que crea un *Cambio de productos* también respeta esa configuración (antes
  sumaba el IVA línea por línea sin redondear). Ver [Cómo se calcula el
  IVA](conceptos/calculo-iva).
- **1.26** — En la ventana de filtros, la pestaña *Detalles* se llama ahora
  **Búsqueda por detalle**, y la ventana ya no tiene barra de desplazamiento
  vertical propia: se muestra completa.
- **1.25** — El **IVA** respeta el *Método de cálculo de IVA en facturación* (línea por
  línea o al subtotal). Antes siempre se calculaba línea por línea, y en empresas
  configuradas al subtotal la factura podía salir con centavos de más frente a la
  misma venta hecha en Facturas de Venta. Además, la factura guarda el **código
  de tarifa del SRI** del producto: antes las ventas al 5% quedaban registradas
  como 14%, y las exentas o no objeto de IVA como 0%, y así pasaban a la
  Declaración de IVA y al ATS. Las facturas ya emitidas no cambian.

- **1.24** — El **Vendedor** pasa a ser obligatorio (al guardar y al generar la
  factura) cuando la configuración de facturación tiene activo *Mostrar nombre
  del vendedor en la factura*.

- **1.23** — El botón **PDF** del documento pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **1.22** — **Generar factura** ya no exige que el usuario tenga asignada la
  bodega de la consignación.
- **1.21** — El asiento de reingreso **sigue a la consignación de origen**:
  si la empresa no contabiliza las consignaciones (*Módulos que contabilizan*),
  no se genera y la factura descarga el costo directo de Inventario.
- **1.20** — La pestaña **Info. Adicional** arranca con una fila cuyo concepto es
  **Observaciones** y el detalle en blanco, para escribir a mano lo que debe salir
  en la factura bajo ese concepto. Ya no se copia ahí el campo *Observaciones*
  de la cabecera (ni al abrir el modal ni al generar la factura): ese campo es
  una nota del documento y pasa solo a las observaciones de la factura de venta.
  Si la fila se deja sin detalle, no se guarda ni viaja al comprobante; al
  reabrir un borrador vuelve a ofrecerse vacía.
- **1.19** — **Observaciones** y las filas de **Info. Adicional** (concepto y
  detalle) tienen un tope de **300 caracteres**, el mismo que admite cada línea
  de información adicional de la factura. Antes el campo no tenía límite y una
  observación más larga hacía fallar *Generar factura* con «No se pudo generar la
  factura», revirtiendo la emisión y el reingreso a bodega. Además, la factura
  de venta recorta a 300 cualquier valor de información adicional que le llegue,
  venga de donde venga, en vez de rechazar el documento.

- **1.18** — Los documentos **migrados desde el sistema anterior** habían quedado
  sin la **fecha de vencimiento** en sus líneas. Importa porque los *Cambios de
  productos* copian de aquí la fecha de lo que el cliente devuelve: sin ella, la
  unidad volvía al inventario sin vencimiento. Se corrigió la migración (la fecha
  se toma de la línea de consignación) y los documentos ya cargados se completan
  al volver a migrar.

- **1.17** — **El descuento ya no se pierde al facturar.** Dos arreglos: (1) los
  decimales se separan **siempre con punto**; si se teclea una coma el sistema la
  convierte sola. Antes, un descuento escrito como `1,50` se veía en pantalla pero
  el navegador lo entregaba vacío y se guardaba en **cero**, así que la factura
  salía sin descuento. (2) **Generar factura** guarda primero lo que haya en
  pantalla: antes emitía lo que estuviera en la base, de modo que un descuento (o
  una línea) editado y no guardado se descartaba en silencio.

- **1.16** — El cuadro de búsqueda del listado queda para lo que se ve en la tabla: fecha,
  número, cliente, factura y observaciones. Así el listado solo devuelve documentos donde
  se vea POR QUÉ coinciden. Los **productos** (con su lote y NUP) y los **documentos
  relacionados** pasan a la pestaña *Detalles* del modal de filtros, que además muestra
  cuál de ellos coincidió; el resto de datos que no son columna —RUC del cliente, montos,
  responsable, usuario— se consultan en sus filtros. Antes, el documento aparecía en la
  lista sin que se viera el motivo.
  El número de las consignaciones de origen se busca ahora en la pestaña *Detalles*.

- **1.15** — La búsqueda del listado y la de la pestaña **Detalles** responden más
  rápido en empresas con muchos documentos (encuentran exactamente lo mismo). Si se
  sigue escribiendo mientras busca, la búsqueda anterior se cancela y solo se muestra
  la última.
- **1.14** — Los registros que crea un **Cambio de productos** llevan el IVA
  vigente de cada producto, como una facturación hecha aquí; antes quedaban con
  IVA 0 y el total sin IVA. Los registros ya creados no se recalculan solos.
- **1.13** — Las facturaciones que el sistema anterior creaba con cada cambio de
  productos quedan enlazadas a ese cambio al migrar Cambios de productos: se
  ven con la etiqueta **Cambio** y son de solo lectura, como los registros de
  los cambios hechos aquí. Así la unidad entregada ya no se ofrece dos veces
  para devolver.
- **1.12** — **Generar factura** reingresa la mercadería a la bodega solo si
  **"La facturación afecta al inventario"** está activada en el establecimiento, que es
  cuando la factura la vuelve a descontar. Con la opción apagada no se hace ninguno de
  los dos movimientos y el stock queda como lo dejó la consignación.
- **1.11** — Guardar el borrador y **Generar factura** son más rápidos. El número
  de la serie se calcula sin comparar cada documento con todos los demás (con unos
  pocos miles de documentos en el punto de emisión podía tardar cerca de un
  segundo, y lo mismo al abrir el formulario), y la salida de inventario de la
  factura ya no carga la ficha completa de cada producto. Los números y los
  movimientos que se generan son los mismos.
- **1.10** — Documentos generados por **Cambios de productos**: lo que un cambio
  entrega desde consignación aparece aquí como *Facturada* con la factura de
  venta de lo devuelto, etiqueta **Cambio**, número propio de la serie y solo
  lectura (sin duplicar ni eliminar). No generan factura, inventario ni asiento, y
  anular la factura original no los revierte.
- **1.9** — Nuevo buscador del listado: el cuadro ya no despliega sugerencias;
  lo que se escribe se busca en las columnas del documento y además en el
  vendedor, el usuario, la información adicional, los productos facturados
  (código, nombre, lote, NUP) y las consignaciones de origen, salvo la columna
  Estado. Los filtros pasan a una **ventana propia** (botón del embudo, se
  aplican con *Aplicar*) con dos pestañas: **Facturación** (filtros por campo,
  con criterios nuevos: Nº documento, consignación de origen, con/sin asiento de
  reingreso, vendedor y usuario como listas, subtotal, IVA y RUC) y
  **Detalles**, un cuadro de **búsqueda libre dentro de las facturaciones** que
  dice a qué documento pertenece cada coincidencia. Los filtros activos se ven
  como etiquetas dentro del cuadro. Nueva sección *Buscar y filtrar el listado*.
- **1.8** — Al **generar la factura**, si el usuario puede ver *Facturas de
  Venta*, se le pregunta si desea ir a ese módulo; al aceptar se abre el
  listado filtrado por la factura recién emitida. Sin ese permiso no se ofrece.
- **1.7** — El saldo facturable descuenta también lo entregado **a cambio**
  desde la consignación (módulo Cambios de productos), en el buscador, en el
  sub-modal *Cargar consignación* y al revalidar un borrador.
- **1.6** — La factura generada ya lleva en su información adicional las **Observaciones** del documento y, según la configuración de la empresa, el **Vendedor** y el **Cajero**. Antes las observaciones solo se veían en el PDF del sistema y no viajaban en el comprobante.

- **1.5** — El PDF de una facturación con muchos productos ya no sale troceado.
  A partir de unas 20 líneas el documento se partía en decenas de hojas con un
  solo dato cada una (40 productos llegaban a producir 126 páginas) y los
  totales, las observaciones y la información adicional quedaban sueltos en
  hojas aparte. Ahora el listado continúa de forma normal en las páginas
  siguientes, repitiendo los encabezados de columna, y esos bloques se dibujan
  completos. Además, las descripciones largas ya no se recortan y un lote o
  código más ancho que su columna se ajusta dentro de la celda en vez de
  montarse sobre la siguiente.

- **1.4** — El permiso **Actualizar** ya sirve por sí solo: para guardar el
  cambio de un documento existente también se exigía *Crear*, así que quien solo
  podía corregir recibía *«No tiene permiso para esta acción»*.

- **1.3** — Los documentos que repiten un producto en varias líneas (una por NUP)
  ya muestran todos sus ítems; antes se agrupaban por línea de consignación.
- **1.2** — El listado muestra **Observaciones** en lugar de *Total*.
- **1.1** — La línea *Consignación* de la información adicional de la factura
  ahora lleva solo el número de la consignación: sin la serie y sin los ceros de
  relleno.
- **1.0** — Versión inicial. Documenta el flujo de dos pasos y el descuento por
  línea editable con descuento rápido (% o $, con opción de aplicarlo a todos los
  ítems), igual que en Facturas de Venta.
