---
titulo: Servicio de car wash
resumen: Órdenes de servicio por vehículo (lavado, cambio de aceite, mecánica ligera) que luego se facturan o se cobran con recibo, con historial por vehículo y por cliente.
categoria: Servicios
ruta_modulo: modulos/car-wash
tipo: modulo
visibilidad: todos
etiquetas: car wash, no se ve el saldo, no muestra el stock, saldo con lector, historial se queda cargando, historial no carga, lector de codigo de barras, escaner, pistola lectora, no sale la descripcion, codigo de barras no carga el producto, lavado, lavadora de autos, lubricadora, cambio de aceite, mecanica, taller, orden de servicio, orden mecanica, orden de trabajo, vehiculo, placa, historial del vehiculo, historial del cliente, visitas, ultima visita, facturar orden, recibo de venta, refacturar, factura anulada, proxima cita, proximo chequeo, editar cliente, editar vehiculo, corregir placa, cambiar datos del cliente, actualizar correo, migracion, sistema anterior, numeracion por fecha, numero con el año, reiniciar numeracion, reinicio anual, reinicio mensual, correlativo por año, correlativo por mes, modo de numeracion, buscar orden, buscar placa, buscador, filtros, filtrar ordenes, filtro de fechas, buscar por servicio, buscar producto en historial, que ordenes tienen este servicio, chips, imprimir, impresora, aviso, avisos, ordenes en borrador, ordenes sin facturar, pendientes de facturar, barra superior, sin saldo, sin stock, productos similares, productos equivalentes, equivalencias, reemplazo, otra marca, sugerir otro producto, misma categoria, usar este, pdf en dos hojas, segunda hoja casi vacia, totales en otra pagina, el pdf corta la pagina, hoja de mas, historial del vehiculo, transacciones del vehiculo, que se le hizo al carro, reporte de salida, acta de salida, informe de entrega, entrega del vehiculo, trabajo realizado, recomendaciones, proxima cita, anular orden, orden anulada, devolver repuestos, stock descontado dos veces, mantenimiento, mantenimientos, proximo cambio de aceite, aceite de motor, aceite de caja, cambio de aceite de caja, kilometraje, km, cada cuantos km, intervalo, filtro de aire, servicios de mantenimiento, sticker de aceite, vencido, cambio pendiente, aviso de cambio de aceite, avisar al cliente, aviso automatico de mantenimiento, km estimado
version: 1.35
orden: 10
estado: activo
---

El módulo de **car wash** registra cada ingreso de un vehículo: qué vehículo es, de
qué cliente, qué servicios y productos se le hicieron, las novedades encontradas y
la fecha de la próxima cita. Desde la misma orden se emite la **factura
electrónica** o el **recibo de venta**.

Sirve igual para una lavadora de autos, una lubricadora o un taller de mecánica
ligera: la orden es el control interno del trabajo y el documento de venta es lo que
se le entrega al cliente.

## Qué es y para qué sirve

- Llevar el registro de cada vehículo atendido, con su placa, kilometraje y nivel de
  combustible al ingresar.
- Cobrar el servicio sin volver a digitar nada: la orden se convierte en factura o
  recibo con un clic.
- Consultar el **historial** de un vehículo o de un cliente: cuántas veces vino, qué
  se le hizo y cuándo fue su última visita.
- Saber en qué factura o recibo se cobró cada orden.

## Requisitos previos

- Un **punto de emisión** con numeración para *Ordenes car-wash* (Empresa →
  Secuenciales). Si no se configura, arranca en 1.
- Para facturar: numeración de *Facturas de venta* o *Recibos de venta* en el mismo
  punto de emisión, y firma electrónica vigente en el caso de la factura.
- Los vehículos se crean desde el propio modal (botón del carrito) o desde el módulo
  **Vehículos**; los clientes y los servicios, igual.

## Cómo se usa

1. Pulse **Nuevo** para abrir la orden. El cursor empieza en **Vehículo**: escriba
   la placa, la marca o el propietario y elija. Si el vehículo no existe, pulse el
   botón **Vehículo** de la barra superior: al guardarlo queda **asignado a la orden
   de inmediato**, siempre que la orden todavía no tenga un vehículo elegido. Si ya
   había uno, el nuevo solo se crea (se puede elegir después desde el buscador).
2. Elija el **cliente** (opcional al registrar, obligatorio para facturar), la
   **bodega** y, si quiere, kilometraje, combustible y **próxima cita**. El botón
   **Cliente** funciona igual: el cliente recién creado se asigna solo si la orden
   aún no tiene cliente.

   Con un cliente o vehículo ya elegido aparece el enlace **Editar** junto a su
   rótulo: abre su ficha encima de la orden para corregir, por ejemplo, la placa,
   el correo o el teléfono. Al guardar, la orden muestra los datos nuevos. La
   ficha (del cliente o del vehículo) **no se cierra sola**: ciérrela con
   **Cerrar** para volver a la orden.
3. Agregue los **servicios y productos** en la grilla (igual que en una factura).
4. Anote las novedades en **Info. Adicional** y pulse **Guardar**. La orden **no se cierra**:
   queda abierta, ya guardada y con su número, en la misma pestaña en que estaba, para
   seguir trabajando (mantenimientos, factura, PDF, correo). Se cierra con **Cerrar**.
5. Para cobrar, pulse **Factura** o **Recibo** en la barra superior y
   confirme. La **forma de pago SRI** no se pregunta: se toma de la ficha del
   **cliente** o, si no la tiene, de la **configuración de facturación** (Empresa →
   Facturación); si ninguna está definida, se usa *01 - Sin utilización del sistema
   financiero*. La orden pasa a **Facturado** y queda
   bloqueada.

El modal tiene cuatro pestañas:

- **General**: la orden en sí (cabecera, servicios, info adicional y totales).
- **Mantenimiento**: cambios de aceite y demás servicios por kilometraje (ver abajo).
- **Historial**: todas las órdenes de un **vehículo** o de un **cliente** (ver abajo).
- **Facturación**: en qué factura(s) o recibo(s) se emitió esta orden y el estado
  actual de cada documento.

Cada usuario puede ocultar las pestañas que no use con el engranaje a la derecha de
las pestañas.

## Orden sin guardar: se recupera

Mientras llena una orden, lo que escribe se guarda en su navegador. Si cierra el
modal, recarga la página o se corta la conexión antes de pulsar **Guardar**, al volver
a abrir la orden (o una orden nueva) el sistema pregunta si quiere **Recuperar** los
cambios o **Descartarlos**. El borrador es de su usuario y empresa, queda solo en ese
navegador y se borra al guardar o eliminar la orden.

## Ambiente de pruebas y de producción

Como en Facturas y Recibos, cada orden pertenece al ambiente en que está la empresa
(**Empresa → Tipo de ambiente**). Las órdenes de pruebas no aparecen en producción ni
ocupan sus números, y al pasar a producción la numeración de las órdenes empieza en
la configurada para ese ambiente.

## La bodega es una sola para toda la orden

La bodega se elige **una vez**, en la cabecera, y aplica a todos los productos de la
orden: de ahí se descuenta el inventario al guardar y de ahí sale la factura o el
recibo. Las líneas ya no tienen una columna de bodega propia.

Al abrir una **orden nueva** la bodega ya viene marcada, igual que en Consignaciones,
con este orden de prioridad:

1. La **bodega favorita** del usuario (la estrella junto al campo), si la fijó.
2. La **bodega asignada** al usuario en Bodegas → pestaña *Accesos* (predeterminada).
3. Si el usuario solo tiene **una bodega**, esa.

Si ninguna aplica (varias bodegas, sin favorita ni asignada), el campo queda en
*Seleccione...* y hay que elegirla a mano. Si la favorita ya no está disponible
(bodega inactiva o acceso revocado) se usa la asignada o la única.

## La grilla de servicios y productos

Es la misma de **Facturas de venta**: **Código** (busca por código; Enter toma el
primero), **Descripción** (busca por nombre), Adicional, Cantidad, P. Sin Imp.,
P. Con Imp., Descuento, IVA y Subtotal. Las columnas **Medida** y **Precios** solo
aparecen cuando algún ítem tiene unidades de medida o listas de precios.

**Descripción completa.** Como en la factura, la descripción de cada línea crece en alto
hasta mostrar todo su texto (pasadas unas 10 líneas aparece una barra dentro del
campo). Las columnas **Código** y **Descripción** se ensanchan arrastrando el borde
derecho de su encabezado; con **doble clic** en ese borde se ajustan al texto más
largo. El ancho queda guardado para cada usuario.

**Descuento rápido.** Junto al descuento de cada línea está el botón **+** (si la
empresa permite editar descuentos): abre una ventana para aplicar el descuento por
**porcentaje** o por **valor**, a esa línea o, con *Aplicar a todos los ítems*, a toda
la orden. Muestra el valor calculado antes de confirmar. No acepta más del 100 % ni un
valor mayor que el subtotal de la línea, y deja el descuento con 2 decimales, igual
que en la factura o el recibo que se emite.

**Al guardar.** Las filas **sin descripción** no se guardan (aunque tengan cantidad o
precio): se ignoran sin aviso. Si una fila **tiene descripción pero no tiene
cantidad** (vacía o 0), la orden no se guarda: aparece el aviso *Falta la cantidad*
con la lista de esas líneas, la celda de cantidad se marca en rojo y el cursor queda
en la primera. La marca se quita al escribir la cantidad.

## Condiciones de ingreso y Acta de ingreso del vehículo

Junto a **Info. Adicional** está la pestaña **Condiciones de ingreso**: un editor de
texto con formato (negrita, colores, listas), igual al de *Condiciones* de la
Proforma, para describir cómo llega el vehículo (golpes, rayones, objetos que deja,
accesorios).

Con la orden guardada, el botón del portapapeles de la barra superior (o **Acta de
ingreso** dentro de la pestaña) genera el **Acta de ingreso del vehículo**: un PDF
aparte, sin datos tributarios, con los datos del vehículo (placa, marca, modelo, año,
color, chasis, motor, kilometraje, combustible), del cliente, las condiciones de
ingreso, las novedades, la próxima cita y las firmas de quien recibe (taller) y de quien entrega (cliente).
Deja constancia de cómo ingresa el vehículo; no lleva servicios, productos ni valores.

Para enviarla, pulse **Correo** y elija el documento *Acta de ingreso del vehículo*
(o *Orden de servicio*).

## Reporte de salida del vehículo

Junto a **Condiciones de ingreso** está la pestaña **Reporte de salida**, con el mismo
editor de texto con formato. Ahí se anota lo que se entrega al cliente con el vehículo:
el trabajo realizado, las recomendaciones (por ejemplo, «pastillas al 30 %») y lo que
se debe hacer en la **próxima cita**.

- Se guarda con el botón **Guardar** de la orden mientras esté en borrador.
- Una orden **ya facturada** sigue de solo lectura, pero el reporte de salida se puede
  completar igual: en esa pestaña aparece **Guardar reporte**, que guarda solo ese
  texto y no cambia la factura ni el recibo. En una orden anulada no se puede editar.

Con la orden guardada, el botón de salida de la barra superior (o **Reporte de salida**
dentro de la pestaña) genera el PDF **Reporte de salida del vehículo**. Lleva:

- los datos del vehículo y del cliente;
- el **documento de venta** emitido: factura o recibo, su número y fecha (o
  *Pendiente de facturar* si todavía no se emite o si el documento se anuló);
- los **servicios y productos aplicados**, con su cantidad (sin precios);
- el texto del reporte de salida y la próxima cita sugerida;
- las firmas de quien entrega (taller) y de quien recibe conforme (cliente).

Para enviarlo, pulse **Correo** y elija *Reporte de salida*. Por defecto va al correo
del cliente.

## La orden sigue la configuración de facturación

La orden aplica la misma configuración de facturación del establecimiento que la
**Factura de venta**, así que no acepta nada que luego la factura o el recibo
rechazarían:

- **Facturación libre** apagada: solo servicios y productos del catálogo.
- **Lote**, **caducidad** y **NUP / serie** obligatorios: en los productos
  inventariables aparecen esas columnas. Al elegir el producto se cargan los lotes y
  vencimientos disponibles en la bodega de la orden (lote y vencimiento van juntos:
  elegir uno elige el otro). Sin ellos la orden no se guarda. Los servicios y los
  productos no inventariables no los piden.
- **Unidad de medida**: la unidad elegida en la línea se guarda y la factura o el
  recibo descuentan el inventario en esa unidad (por ejemplo, una caja de 12).

Lote, caducidad, NUP y unidad pasan tal cual a la factura o al recibo.

## Producto sin saldo: productos equivalentes y similares

Al elegir un producto que controla inventario, debajo de su descripción queda visible
su **Saldo** en la bodega de la orden (verde si tiene, rojo si no). Así se ve también
cuando se usa el **lector de código de barras**, que elige el producto al instante y
pasa a la cantidad sin que alcance a verse la lista. Al **reabrir una orden guardada**
(por ejemplo, un borrador) cada línea vuelve a mostrar su saldo actual, y si se cambia
la **Bodega** de la orden los saldos se actualizan a la nueva bodega. Lo que ya tomó
la misma orden no se descuenta de ese saldo.

Si elige un producto que **no tiene saldo** en la bodega de la orden, se abre una
ventana con **productos que sí tienen saldo**: primero sus **equivalentes** (los que
se agregaron en la ficha del producto, pestaña **Referencias**, con la etiqueta
*Equivalente*), luego los de la misma categoría, después los de la misma marca o con
un nombre parecido, ordenados por
parecido y saldo (hasta ocho). Cada uno muestra su saldo y precio; **Usar este**
reemplaza el producto en la línea. **Mantener el producto** deja el que eligió.

Se configura en **Empresa → Facturación** con dos interruptores, que vienen apagados:
**Mostrar equivalencias** y **Mostrar sugerencias de productos similares**. La ventana
solo sale si al menos uno está encendido, la empresa tiene **"La facturación afecta al
inventario"** y la orden tiene bodega; muestra solo lo que esté encendido. Si no hay nada
que sugerir, con **"¿Trabajar con stock positivo?"** se avisa *Sin saldo*; con stock
negativo permitido el producto se agrega sin aviso. Es la misma ventana que usa
**Facturas de Venta**.

## Mantenimientos: próximo cambio de aceite (motor, caja y otros)

La pestaña **Mantenimiento** de la orden controla los cambios que se hacen **por
kilometraje**: aceite de motor, aceite de caja y cualquier otro servicio que la
empresa agregue (filtro de aire, refrigerante, frenos…). Todo se basa en los **km
registrados**; no depende de los productos de la orden.

Al elegir el vehículo, la tabla muestra por cada servicio:

| Columna | Qué es |
|---------|--------|
| Último cambio | Km, fecha y orden del cambio anterior. |
| Cada (km) | Cada cuántos km se hace el servicio **en este vehículo**. El ícono dice de dónde sale: propio del vehículo, sugerido por otros vehículos de la misma marca, o el valor por defecto del servicio. |
| ¿Se cambió? | Márquelo si el cambio se hizo en esta orden. |
| Próximo cambio (km) | Se calcula solo: km de la orden + *Cada (km)*. Se puede corregir (p. ej. un aceite sintético que dura más). |
| Estado | *Al día*, *Próximo* (faltan menos km que los de aviso del servicio) o *Vencido*, con el km de la orden. |

**Cómo se registra un cambio de aceite:**

1. Escriba el **Kilometraje** de la orden en la pestaña General.
2. En **Mantenimiento**, marque **¿Se cambió?** en *Aceite de motor* (o el que corresponda).
3. Revise el **Próximo cambio** y guarde la orden.

En la pestaña General, bajo el vehículo, aparece un aviso con lo que está **próximo** o
**vencido** (p. ej. *Aceite de motor: vencido hace 800 km*), para ofrecerle el servicio
al cliente. Si el km escrito es menor que el último registrado del vehículo, también
se avisa y al guardar se pide confirmar.

**Cada (km) por vehículo y sugerencia por marca:** cambiar *Cada (km)* lo deja como el
intervalo de ese vehículo para las próximas visitas. Un vehículo que aún no tiene
intervalo toma el más usado entre los vehículos de la empresa con la misma **marca y
modelo y el mismo motor**; si no hay, de la misma marca y modelo; luego de la misma
marca; y si no hay ninguno, el del servicio. El botón del diagrama junto a *Cada (km)*
aplica ese intervalo a los demás vehículos de la misma marca y modelo o de toda la
marca (los próximos cambios ya registrados no cambian).

**No aplica a este vehículo:** el botón del ojo tachado de cada línea oculta un servicio que
no corresponde a ese vehículo (deja de avisarse); el enlace **Mostrar servicios que no
aplican** permite volver a activarlo. Requiere permiso de modificar en Car-Wash.

**Servicios:** el botón **Servicios** abre la lista de la empresa: nombre, cada cuántos
km, cuántos km antes avisar, orden y si está activo. La primera vez se crean *Aceite de
motor* (5.000 km, avisar 500 km antes) y *Aceite de caja* (50.000 km, avisar 3.000 km
antes). Un servicio nuevo aparece de inmediato en la orden abierta. Cada línea se guarda
con su botón **✓**: una línea nueva o modificada queda resaltada en amarillo hasta
guardarla y, si se cierra la ventana con líneas pendientes, el sistema avisa y ofrece
**Guardar y cerrar**, **Cerrar sin guardar** o **Seguir editando**.

**Dónde sale:** en el PDF de la orden y en el Reporte de salida (tabla *Próximos
mantenimientos*), en el correo de la orden, y en la **Información adicional** de la
factura o recibo emitido desde la orden (*Próximo cambio Aceite de motor: 85.000 km*).

**Orden facturada:** la pestaña se puede completar igual y se guarda con su botón
**Guardar mantenimientos**. **Anular** la orden quita sus cambios (vuelven si se
reactiva) y **eliminarla** también los quita: el próximo cambio vuelve al anterior.

La misma información se ve en la ficha del vehículo (pestaña **Mantenimiento**), donde
además se registra a mano un cambio hecho en otro lugar.

**Avisos al cliente:** con la automatización **Car-Wash → Aviso de próximo mantenimiento**
el sistema avisa solo, por correo o WhatsApp, cuando el km estimado del vehículo llega a
los km de aviso del servicio o lo pasa (con recordatorios si sigue vencido). También se
puede avisar a mano desde la ficha del vehículo. Detalle en el manual de Vehículos
(*Avisos de próximo mantenimiento al cliente*).

## Historial por vehículo o por cliente

En la pestaña **Historial** elija **Buscar por**: *Vehículo* o *Cliente*.

- Al entrar, se carga solo el historial del vehículo (o cliente) de la orden abierta.
  El botón **De esta orden** vuelve a cargarlo.
- Para consultar otro, escriba la placa, marca o propietario (o el nombre o la
  identificación del cliente). Se aceptan varias palabras en cualquier orden y no
  importan mayúsculas ni tildes.
- Arriba se resume: número de órdenes, total facturado (sin las anuladas), fecha de
  la última visita, la **próxima cita** pendiente y la **placa** del vehículo (o,
  por cliente, cuántos vehículos distintos aparecen).
- Columnas: **Fecha, N° Orden, Cliente, Total y Estado**. Todas las órdenes aparecen
  encogidas; un clic en la fila **despliega sus servicios y productos** (código,
  cantidad × precio, descuento y total de cada línea) y, al pie, el kilometraje, el
  documento emitido (factura o recibo) y los botones **PDF de la orden** y **PDF de
  la factura** o **PDF del recibo**; cada uno pregunta si imprimir, descargar o ver
  el PDF. El de la factura o recibo solo aparece si el documento sigue vigente: uno
  anulado se marca *(anulado)* y no ofrece PDF.
- **La orden que tiene abierta aparece primero y resaltada**, con lo que
  está en pantalla en ese momento: si todavía no la guardó se marca *En curso · sin
  guardar*, y si ya está guardada, *Orden abierta* (con los cambios que aún no haya
  guardado). Al volver a la pestaña se actualiza.
- **Buscar un producto o servicio dentro de las órdenes**: en el campo **Producto o
  servicio** escriba el código o parte de la descripción (p. ej. *aceite 20w50*,
  *pulverizado*). Quedan solo las órdenes que tienen esa línea, ya desplegadas y
  mostrando únicamente las líneas que coinciden (el Total de la fila sigue siendo el de toda la orden); el resumen indica cuántas órdenes de las cargadas la tienen y la
  cantidad y el valor de esas líneas (sin las órdenes anuladas). Se aceptan varias
  palabras en cualquier orden y no importan mayúsculas ni tildes. Al borrar el campo
  vuelven todas. El filtro se mantiene si cambia de vehículo o cliente.

Se muestran hasta las 500 órdenes más recientes.

## Facturación: en qué documento se emitió la orden

La pestaña **Facturación** lista cada documento emitido desde la orden con su fecha,
tipo (factura o recibo), número, total, **estado actual** (autorizado, borrador,
anulado o eliminado), origen (*Car-Wash* o *Sistema anterior*) y usuario. El ícono
rojo abre el PDF del documento (Imprimir / Descargar / Ver).

**Volver a facturar una orden.** Si la factura o el recibo se **anula** o se
**elimina** en su módulo, en ese mismo momento la orden vuelve a **Borrador** y
**vuelve a descontar su inventario** (el documento anulado devolvió lo suyo, así que
los productos quedan otra vez comprometidos por la orden). Se puede corregir y volver
a emitir. El documento anulado se conserva en esta pestaña, así que siempre queda el
rastro completo.

## Campos del formulario

| Campo | Para qué sirve |
|-------|----------------|
| Fecha ingreso | Fecha y hora en que el vehículo llegó. |
| Serie / Secuencial | Punto de emisión y número de la orden. |
| Cliente | A quién se le factura. Opcional al registrar. |
| Vehículo | Placa del vehículo atendido. Obligatorio. |
| Kilometraje / Combustible | Estado del vehículo al ingresar. |
| Próx. cita | Fecha sugerida para la siguiente visita (no puede ser anterior a hoy al crear la orden). |
| Bodega | De dónde se toman los productos. Aplica a toda la orden. En una orden nueva viene marcada: la favorita, la asignada al usuario o la única que hay. |
| Servicios / productos | Grilla igual a la de la factura: precio, descuento e IVA por línea. |
| Reporte de salida | Trabajo realizado, recomendaciones y qué hacer en la próxima cita. Sale en el PDF Reporte de salida; se puede completar aunque la orden ya esté facturada. |
| Info. Adicional | Novedades, observaciones y el correo del cliente; viajan a la factura y al recibo. Cada línea tiene Concepto y Detalle (hasta 300 caracteres cada uno, tope del SRI); si solo se llena uno de los dos, se guarda con el concepto **Observación**. |

## Permisos

- **Ver**: consultar órdenes, su historial y su facturación.
- **Crear**: registrar órdenes y emitir la factura o el recibo.
- **Modificar**: editar órdenes no facturadas (o cuyo documento se anuló).
- **Eliminar**: eliminar órdenes sin documento vigente.
- **Acceso total**: ver las órdenes de toda la empresa; sin él, cada usuario ve solo
  las que registró (también en el Historial).

En la pestaña **Mantenimiento**, marcar un cambio va con el guardado de la orden (crear
o modificar). Cambiar **Cada (km)**, aplicar el intervalo a otros vehículos y editar la
lista de **Servicios** requieren permiso de **modificar** en Car-Wash (no hace falta
permiso en Vehículos).

Los botones **PDF**, **Correo** y **WhatsApp** del documento generado usan los
módulos de Facturas y Recibos de venta, así que requieren permiso de lectura en ellos.

Los enlaces **Editar** de Cliente y Vehículo solo aparecen a quien tiene permiso de
**ver** y **modificar** en los módulos Clientes y Vehículos. En una orden facturada o
anulada también aparecen: se corrige la ficha, pero la orden conserva los datos con
que se guardó.

## Reglas de negocio

- **Inventario:** la orden descuenta al guardarse (si el establecimiento trabaja con
  inventario); al editarla se recalcula. Al emitir la factura o el recibo, lo de la
  orden se devuelve y el documento hace su propia salida: el stock nunca se descuenta
  dos veces. Si el documento se anula o elimina, la orden vuelve a descontar. Al
  eliminar una orden sin documento, se devuelve lo que consumió. **Al anularla** también
  se devuelve, y si se reactiva vuelve a descontar. Funciona también con stock negativo
  cuando la empresa lo permite.
- Toda la emisión (número del documento, inventario, documento y marca de la orden)
  ocurre en una sola operación: si algo falla, nada queda a medias.
- La factura y el recibo llevan en Info. Adicional la **placa** y el **número de orden**,
  además de todo lo que se haya escrito en la Info. Adicional de la orden.
- Una orden con documento vigente no se puede editar, eliminar ni volver a facturar. Al
  abrirla se muestra en **solo lectura**: un aviso indica en qué factura o recibo se
  emitió, las líneas, la Info. Adicional y las condiciones no se pueden cambiar y no
  aparecen los botones de agregar, quitar ni descontar. Para corregirla, anule o elimine
  primero ese documento; la orden se libera. Lo mismo aplica a las órdenes anuladas.
- **Solo se factura a clientes activos.** El buscador de clientes muestra solo los
  activos; si el cliente de una orden se desactiva después, la orden muestra el aviso
  *Cliente inactivo* y los botones Factura y Recibo quedan deshabilitados (el sistema
  lo vuelve a comprobar al emitir).
- **Los importes son exactos**: la pantalla, la orden guardada, la factura y el recibo
  calculan subtotal, descuento, IVA y total con la misma regla (cantidad y precio a 6
  decimales, descuento a 2, IVA línea a línea o al subtotal según el establecimiento
  de la serie). El documento sale con el mismo total que la orden, al centavo.

## Integraciones con otros módulos

- **Facturas de venta** y **Recibos de venta**: reciben el documento emitido; ahí se
  envía al SRI, se anula o se cobra.
- **Inventario**: movimientos de salida por la orden y luego por el documento.
- **Vehículos** y **Clientes**: catálogos que usa la orden. La ficha del vehículo muestra
  sus órdenes (pestaña Transacciones) y envía los recordatorios de la próxima cita.
- **Migración desde el sistema anterior** (`/config/migrar-mysql`, solo
  superadministrador): la entidad *Órdenes de servicio (Car-Wash / mecánica)* trae las
  órdenes del módulo *Orden mecánica* del sistema anterior (ver abajo).

## Órdenes migradas del sistema anterior

La migración trae cada orden con sus servicios y productos, el vehículo (se crea en
**Vehículos** si no existe, uno por placa), el cliente, la fecha y hora de recepción
y de entrega, la próxima cita y sus observaciones (en Info. Adicional, junto con la
persona a cargo del vehículo). Conserva el **número de orden** del sistema anterior
como secuencial.

- Las órdenes **cerradas** llegan como **Facturado**; las que estaban *En taller* o
  *En espera*, como **Borrador**.
- La pestaña **Facturación** muestra la factura o el recibo en que se emitió cada
  una (origen *Sistema anterior*). Si esas facturas y recibos ya se migraron, quedan
  enlazados y se ve su estado y su PDF; conviene migrar **Facturas** y **Recibos**
  antes que las órdenes. Si se migran después, basta volver a correr la entidad de
  órdenes: re-enlaza los documentos sin duplicar nada.
- Las órdenes migradas **no mueven inventario**: el kardex del sistema anterior se
  migra aparte, como dato.

## Buscar y filtrar el listado

Arriba de la tabla hay un solo grupo: el botón del **embudo**, el cuadro de
búsqueda y los botones de columnas, PDF y Excel.

El listado muestra las columnas Fecha, N° Orden, Placa, **Marca** (del vehículo),
Cliente, Total y Estado. Cada una se ordena con un clic en su encabezado y se puede
ocultar desde el botón de columnas.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en las columnas de la orden: fecha, N°
orden, serie, secuencial, placa, cliente (nombre y RUC / cédula) y total.
Además busca en la marca y el modelo del vehículo, las observaciones y
novedades, el número del documento de venta generado, el usuario que registró
la orden y los **servicios y productos** de la orden (código y descripción). La
columna **Estado** y el tipo de documento generado no entran en la búsqueda
libre: para filtrar por ellos use la ventana de filtros. Puede escribir varias
palabras en cualquier orden y no importan mayúsculas ni tildes. Para limpiar,
borre el texto o pulse Escape en el cuadro. Mientras busca, aparece un
**círculo girando** al final del cuadro y la tabla se ve atenuada.

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios,
en dos pestañas. Llene los que necesite y pulse **Aplicar**; nada se aplica
hasta ese momento. La ventana solo se cierra con la X, Cancelar, Aplicar o
Limpiar filtros.

**Pestaña Orden** (datos de la cabecera):

| Bloque | Filtros |
|--------|---------|
| Orden | Fecha de ingreso (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), estado (borrador, facturado, anulado), serie, N° orden, secuencial, total (mínimo y máximo), con o sin documento de venta generado, tipo de documento (factura o recibo de venta), N° del documento generado, fecha de entrega y próxima cita |
| Vehículo | Placa, marca, modelo y kilometraje (mínimo y máximo) |
| Cliente y registro | Cliente, RUC / cédula, usuario que registró (lista), observaciones / novedades |

Los selectores *Serie* y *Usuario que registró* listan solo lo que la empresa ya
usó en sus órdenes.

**Pestaña Búsqueda por detalle** (lo que hay dentro de la orden). Es un único cuadro,
**Buscar libremente dentro de las órdenes**: escriba un servicio, un producto,
un código o una novedad, y aparece la lista de **cada línea que coincide** con
la orden a la que pertenece (número, fecha, placa, cliente y estado). Un clic en
la fila deja el listado mostrando solo esa orden; el ícono de la derecha la abre
directamente.

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**. La **×** quita solo ese filtro, y con el cuadro vacío la tecla
**Retroceso** quita el último.

Si no tiene **acceso total** al módulo, tanto el listado como la pestaña
Detalles muestran solo las órdenes que usted registró.

### Aviso de órdenes en borrador (barra superior)

En la barra superior aparece el ícono de un **auto** con un número amarillo: son
las órdenes en **borrador**, es decir, las que todavía no tienen factura ni
recibo. Al hacer clic se abre este listado ya filtrado con **Estado: Borrador**.
El filtro aparece como una etiqueta en el cuadro de búsqueda; quítela con la **×**
para volver a ver todas las órdenes.

El aviso solo se muestra a quien tiene permiso de ver el módulo y cuenta las
órdenes del ambiente actual (pruebas o producción). Si su usuario solo ve sus
propios registros, el aviso cuenta los de toda la empresa pero el listado muestra
solo los suyos.

## Errores frecuentes

- **"Falta la cantidad"** al guardar: hay líneas con descripción y sin cantidad
  (vacía o 0). Escriba la cantidad en las celdas marcadas en rojo o borre esas líneas.
- **"Ingrese el kilometraje de la orden para registrar el cambio de…"**: se marcó
  *¿Se cambió?* sin escribir el kilometraje en la pestaña General.
- **La pestaña Mantenimiento avisa que falta el SQL**: el administrador debe ejecutar
  `database/migrations/20261030_vehiculos_mantenimientos.sql`.
- **No puedo cambiar *Cada (km)* ni veo el botón Servicios**: requiere permiso de
  modificar en Car-Wash.
- **La pestaña Reporte de salida avisa que falta el SQL**: el administrador debe
  ejecutar `database/migrations/20261029_carwash_reporte_salida.sql`.

- **El lector de código de barras deja el código pero no la descripción**: corregido en la versión 1.33 (el Enter llegaba antes que la respuesta del servidor). Si la lista muestra *No se pudo buscar (conexión)*, presione Enter otra vez en el campo Código.
- **Con el lector de código de barras no se ve el saldo del producto**: corregido en la versión 1.35; el saldo queda debajo de la descripción de la línea.
- **La pestaña Historial se queda cargando**: corregido en la versión 1.34. Si aparece *tardó demasiado en responder* o *No se pudo conectar*, use **Reintentar**.
- **La orden no aparece en ventas**: falta emitir la factura o el recibo desde la orden.
- **"Debe asignar un cliente a la orden antes de facturar"**: elija el cliente y
  guarde antes de pulsar Factura o Recibo.
- **"El cliente seleccionado está inactivo o eliminado"**: actívelo en **Clientes**
  o elija otro cliente activo, guarde y vuelva a facturar.
- **"Esta orden ya generó un documento vigente"**: para volver a facturarla, anule
  primero ese documento en Facturas o Recibos de venta.
- **"No se permite el ingreso de ítems libres"**: la empresa no admite servicios
  escritos a mano; use un servicio del catálogo (botón de la caja para crearlo).
- **Varias órdenes en borrador muestran la placa de un vehículo recién creado**: era un
  error de la pantalla corregido en la versión 1.12. Las órdenes afectadas se reparan
  con el SQL indicado en el historial; desde entonces la placa, marca y modelo de la
  orden salen siempre del vehículo elegido.
- **No puedo editar una orden migrada del sistema anterior**: si estaba cerrada allá,
  llega como Facturado y queda bloqueada, igual que las facturadas aquí.

## Numeración por fecha de emisión

Por defecto el número de estos documentos es un **correlativo corrido** que nunca
se reinicia (`000000017`). En **Empresa → Secuenciales** se puede configurar, por
cada punto de emisión, que el correlativo **vuelva a empezar en cada periodo**:

- **Anual** → `202600017` (documento 17 del año 2026)
- **Mensual** → `202609017` (documento 17 de septiembre de 2026)

Estos documentos no llevan una fecha de emisión editable: se numeran por la fecha
en que se registran. Los documentos ya emitidos conservan siempre el número que
tenían.

El detalle completo (qué tipos lo permiten, qué pasa al cambiar de modo y cuántos
documentos admite cada periodo) está en el manual de **Empresa**, sección
*Secuenciales por punto de emisión*.

## Historial de cambios

- **1.35** — Detalle de la orden: el **saldo** del producto en la bodega de la orden queda visible debajo de su descripción al elegirlo. Antes solo salía en la lista del buscador, que con el lector de código de barras se cierra al instante y no alcanzaba a verse. También se muestra al reabrir una orden guardada (borrador) y se actualiza al cambiar la bodega de la orden.
- **1.34** — Pestaña **Historial**: ya no se queda en *Buscando...*. La consulta tiene un tiempo máximo (30 s) y, si vence o falla la conexión, se avisa con un botón **Reintentar**; una respuesta atrasada (de otra orden o de una búsqueda anterior) ya no pisa la actual, y el servidor atiende esta consulta sin hacer fila detrás de las demás que abre la orden. En el detalle, si el Enter del lector llega antes que la lista y no hay coincidencia exacta, la lista queda abierta para elegir.

- **1.33** — Detalle de la orden: con el **lector de código de barras**, el producto se completa siempre aunque el internet esté lento. El Enter del lector espera la búsqueda del código, elige el producto cuyo código o código de barras coincide exactamente y descarta respuestas atrasadas de búsquedas anteriores. Si la conexión falla, la lista lo indica y basta presionar Enter de nuevo.

- **1.32** — Al **editar el cliente o el vehículo** desde la orden, su ficha ya no se cierra sola al guardar: la orden toma los datos nuevos y la ficha se cierra con **Cerrar**, igual que en Facturas de Venta.
- **1.31** — Ventana **Servicios** de mantenimiento: las líneas nuevas o modificadas sin guardar se resaltan y, al cerrar, se avisa que hay servicios sin guardar (Guardar y cerrar / Cerrar sin guardar / Seguir editando).
- **1.30** — Pestaña **Historial**: nuevo campo **Producto o servicio** para ver solo las órdenes que tienen un producto o servicio (por código o descripción), mostrando solo las líneas que coinciden y su cantidad y valor en el resumen.
- **1.29** — Al guardar, una línea con descripción y sin cantidad ya no se descarta sin aviso: se muestra *Falta la cantidad* con la lista de líneas y se marca la celda. Las filas sin descripción no se guardan (antes el servidor rechazaba la orden si alguna traía cantidad sin descripción).
- **1.28** — Al pulsar **Guardar**, la orden ya no se cierra: queda abierta y guardada (con su número) en la misma pestaña; se cierra con **Cerrar**.
- **1.27** — Pestaña Mantenimiento: botón **No aplica a este vehículo** por servicio (reversible).
- **1.26** — Avisos automáticos y manuales del próximo mantenimiento al cliente (correo y WhatsApp), con el km estimado de cada vehículo. Ver el manual de Vehículos. Requiere el SQL `database/migrations/20261031_mantenimientos_avisos.sql`.
- **1.25** — Nueva pestaña **Mantenimiento**: control del próximo cambio de aceite de motor, de caja y de otros servicios por kilometraje. Se marca *¿Se cambió?*, el próximo cambio se calcula con el km de la orden y el intervalo del vehículo (sugerido por la marca y el motor), y sale en el PDF, el Reporte de salida, el correo y la información adicional de la factura o recibo. Aviso de mantenimientos próximos o vencidos bajo el vehículo. Requiere el SQL `database/migrations/20261030_vehiculos_mantenimientos.sql`.
- **1.24** — La pestaña **Historial** se ve como Transacciones del vehículo: cada orden se despliega con sus servicios y productos, muestra el kilometraje y la próxima cita, y la orden abierta aparece primero con lo que está en pantalla (aunque no se haya guardado); todas las órdenes aparecen encogidas hasta hacer clic. Columnas: Fecha, N° Orden, Cliente, Total y Estado; la placa va en el resumen y cada orden desplegada tiene el PDF de la orden y el de su factura o recibo vigente. Ahora muestra hasta 500 órdenes.
- **1.23** — Nueva pestaña **Reporte de salida** (junto a Condiciones de ingreso) para anotar el trabajo realizado, las recomendaciones y lo que se debe hacer en la próxima cita; se puede completar aunque la orden ya esté facturada. Nuevo PDF **Reporte de salida del vehículo** con los servicios y productos aplicados y el número de la factura o recibo emitido; se imprime o se envía por correo. Requiere el SQL `database/migrations/20261029_carwash_reporte_salida.sql`.
- **1.22** — La **Info. Adicional** ya no se pierde al guardar: una línea con solo Concepto o solo Detalle se descartaba sin aviso; ahora se guarda con el concepto «Observación» y pasa a la factura o recibo. Cada campo admite hasta 300 caracteres (tope del SRI), así un texto largo ya no hace fallar el recibo.
- **1.21** — **Anular una orden devuelve al stock** lo que consumió (y reactivarla lo vuelve a descontar); antes la orden anulada seguía consumiendo stock hasta eliminarla.
- **1.20** — Si un producto no tiene saldo, la ventana de sugerencias muestra primero sus **productos equivalentes** (ficha del producto, pestaña Referencias). La ventana ahora se enciende en Empresa → Facturación con «Mostrar equivalencias» y «Mostrar sugerencias de productos similares» (vienen apagados); antes salía sola con stock positivo.
- **1.19** — Enlace **Editar** junto a Cliente y Vehículo en la orden: abre la ficha
  encima de la orden y, al guardar, la orden muestra los datos nuevos (solo si está
  en borrador). Requiere permiso de modificar en Clientes o Vehículos.
- **1.18** — El producto creado desde **Registrar nuevo producto** se agrega solo al detalle de la orden.
- **1.17** — El PDF ya no manda los **totales y la información adicional** de la orden a una segunda hoja cuando
  caben en la primera. Antes saltaba de página siempre que el detalle pasara de cierta
  altura, aunque quedara espacio libre; ahora mide el alto real de ese bloque y solo lo pasa
  a la hoja siguiente si de verdad no cabe. Las **firmas** viajan con ese bloque, para que no queden solas
  en una hoja.
- **1.16** — Al abrir una **orden nueva** la **bodega** ya viene seleccionada, como
  en Consignaciones: la favorita del usuario (estrella); si no hay, la asignada al
  usuario en Bodegas → Accesos; y si solo tiene una bodega, esa.
- **1.15** — La ventana de **productos similares con saldo** solo se abre cuando la
  empresa, además de afectar el inventario, tiene marcado **"¿Trabajar con stock
  positivo?"**. Si se permite stock negativo, el producto sin saldo se agrega sin aviso.
- **1.14** — La ventana de **productos similares con saldo** solo se abre cuando la
  empresa tiene activado "La facturación afecta al inventario" y la orden tiene bodega;
  antes se abría aunque la facturación no descontara inventario. La búsqueda de
  similares ahora es compartida con Facturas de Venta.
- **1.13** — Al **crear un vehículo o un cliente** desde la orden (botones *Vehículo* /
  *Cliente*), el registro nuevo se **asigna de inmediato a la orden** si esta aún no
  tenía vehículo o cliente. Si la orden ya tenía uno elegido, no se reemplaza: el
  nuevo queda creado y disponible en el buscador. Editar una ficha ya existente no
  cambia lo asignado.
- **1.12** — Corregido: tras **crear un vehículo** (botón *Vehículo* de la orden), las
  órdenes en borrador que se abrían y guardaban después quedaban con la **placa, marca
  y modelo de ese vehículo nuevo**, aunque conservaban su vehículo real. La pantalla
  arrastraba los datos del último vehículo elegido o creado. Ahora la placa, marca y
  modelo que se guardan en la orden se leen **siempre del vehículo seleccionado** y el
  formulario se limpia al abrir cada orden. Las órdenes ya afectadas se reparan con el
  SQL `database/20261006_carwash_placa_ordenes_borrador.sql`.
- **1.11** — Nuevo aviso en la barra superior con las **órdenes en borrador**
  (sin factura ni recibo); al hacer clic abre el listado filtrado por ellas.
- **1.10** — El listado de órdenes muestra la columna **Marca** junto a la placa;
  se puede ordenar y ocultar como las demás.

- **1.9** — En la ventana de filtros, la pestaña *Detalles* se llama ahora
  **Búsqueda por detalle**, y la ventana ya no tiene barra de desplazamiento
  vertical propia: se muestra completa.
- **1.8** — En **iPad/iPhone** (Safari y Chrome) la lista de productos del
  detalle se despliega pegada al campo de código o descripción: antes quedaba
  escondida detrás del teclado en pantalla. Al tocar el campo, este se sube a la
  vista para dejar sitio a la lista.

- **1.7** — La grilla de la orden muestra la **descripción completa** de cada ítem (el
  campo crece con el texto) y las columnas Código y Descripción se pueden ensanchar
  arrastrando o con doble clic en el encabezado, igual que en Factura de venta. Una
  orden facturada (o anulada) se abre en **solo lectura** con un aviso del documento
  que la bloquea; antes las líneas parecían editables aunque no se podían guardar.
- **1.6** — El modal se organiza en pestañas: **General**, **Historial** (todas las
  órdenes de un vehículo o de un cliente, con resumen de visitas) y **Facturación**
  (en qué factura o recibo se emitió la orden, con su estado actual y PDF). La
  **bodega** se elige una sola vez en la cabecera; se quitó la columna de bodega de
  cada línea y se quitó el saldo que se mostraba bajo cada ítem; la grilla ahora es
  igual a la de Factura de venta (columna **Código**, Medida y Precios solo cuando se
  usan). Si un producto no tiene saldo, se ofrecen **productos similares con saldo**.
  El **PDF de la orden** usa el mismo diseño que el RIDE de la factura en el cuerpo
  (Cód. Principal, Cantidad, Descripción, Detalle Adicional con lote/caducidad/NUP,
  Precio Unitario, Descuento, Precio Total), los **totales** (subtotal por tarifa, no
  objeto, exento, sin impuestos, descuento, ICE, IVA por tarifa y VALOR TOTAL) y la
  **información adicional**, más observaciones y la leyenda del PDF de la empresa.
  La **forma de pago SRI** ya no se pide al emitir: sale del cliente o de la
  configuración de facturación, como en Factura de venta.
  Al **anular o eliminar** la factura o el recibo, la orden vuelve a Borrador y vuelve a
  descontar su inventario. Corregido: con stock negativo permitido no se podía facturar
  ni eliminar la orden.
  Al generar la factura o el recibo ya no se ofrece "Ver PDF" (el PDF está en la pestaña
  Facturación). Los **recordatorios de la próxima cita** se envían desde la ficha del
  vehículo (pestaña Recordatorios) o automáticamente con Automatizaciones → Car-Wash.
  **Descuento rápido** por porcentaje o valor, por línea o a todos los ítems (como la
  factura).
  Nueva pestaña **Condiciones de ingreso** y nuevo PDF **Acta de ingreso del vehículo**,
  que se imprime y se envía por correo. Al editar una orden ya no se borran sus
  observaciones (p. ej. las de órdenes migradas). La factura y el recibo llevan una sola
  vez el **correo del cliente**, siempre el vigente (antes el recibo podía llevar un
  correo viejo o no llevarlo).
  Solo se puede facturar a **clientes activos**. La orden sigue la **configuración de
  facturación** del establecimiento igual que la factura: ítems libres, **lote,
  caducidad y NUP** obligatorios (con la carga de lotes disponibles) y la **unidad de
  medida** por línea, que pasan a la factura o recibo. Las órdenes respetan el **ambiente**
  (pruebas / producción): antes toda orden se guardaba como pruebas y, con la empresa
  en producción, no se podía registrar ninguna ("El secuencial ya existe"). La orden
  que no se alcanzó a guardar se **recupera** al volver a abrirla. Subtotales, IVA y total son
  **exactos** entre la pantalla, la orden, la factura y el recibo (antes podía haber
  diferencias de un centavo o usar el modo de IVA de otro establecimiento). Si la
  factura o el recibo se anula o elimina, la orden se libera para corregirla y
  volver a facturarla. Correcciones al facturar: la factura ahora queda
  con su **XML** listo para enviar al SRI y con el **código** de cada ítem; usa el
  IVA elegido en cada línea de la orden; lleva la placa y el número de orden en la
  información adicional; y si la emisión falla, el inventario ya no se descuenta dos
  veces. Nueva migración de las órdenes del módulo *Orden mecánica* del sistema
  anterior.
- **1.5** — La orden y la factura o recibo que se genera desde ella respetan ahora el IVA
  **al subtotal** configurado en la empresa. Antes el sistema guardaba siempre
  el IVA línea por línea, aunque la pantalla mostrara el total calculado al
  subtotal.
- **1.4** — El botón **PDF** del documento pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **1.3** — Con **"La facturación afecta al inventario"** apagada en Empresa, la orden
  ya no descuenta stock ni exige bodega en los productos (antes lo hacía igual por un
  error al leer la opción).
- **1.2** — Nuevo buscador del listado: el cuadro ya no despliega sugerencias;
  lo que se escribe se busca en las columnas de la orden y en sus servicios y
  productos, salvo el Estado. Los filtros pasan a una **ventana propia** (botón
  del embudo, se aplican con *Aplicar*) con dos pestañas: **Orden** (filtros por
  campo, con criterios nuevos: fechas de ingreso, entrega y próxima cita, total,
  documento generado, marca, modelo, kilometraje, RUC, usuario y observaciones)
  y **Detalles**, un cuadro de búsqueda libre dentro de las órdenes. Se quitaron
  los accesos *En proceso* y *Terminados*, que filtraban estados que las órdenes
  ya no usan. Nueva sección *Buscar y filtrar el listado*.

- **1.1** — El número del documento puede numerarse **por fecha de emisión**,
  reiniciando el correlativo cada año o cada mes (`202600017`, `202609017`). Se
  activa por punto de emisión en **Empresa → Secuenciales**; por defecto sigue
  siendo el correlativo corrido de siempre.

- **1.0** — Versión inicial.
