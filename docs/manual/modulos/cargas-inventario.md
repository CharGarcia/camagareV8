---
titulo: Cargas de inventario
resumen: Movimientos masivos de stock desde un archivo, con aprobación previa si la empresa la exige.
categoria: Inventario
ruta_modulo: modulos/cargas-inventario
tipo: modulo
visibilidad: todos
etiquetas: carga de inventario, errores de carga, no se puede aprobar, lineas con error, comprobada, corregir carga, ajuste masivo, entrada masiva, salida masiva, conteo fisico, inventario fisico, toma fisica, cuadrar stock, saldo contado, diferencia de inventario, faltantes, sobrantes, importar stock, aprobacion, buscar, filtrar, ordenar, columnas, observacion, observaciones, observacion de la linea, creado por, aprobado por, exportar, buscador, filtros, filtrar cargas, buscar por producto, cargas pendientes, chips, detalle de la carga, lineas de la carga, ver lineas, motivo, fila del excel, descargar pdf, descargar excel, exportar lineas, cargando archivo, importar excel, rechazar carga, eliminar carga, anular carga, anular carga aprobada, reversar carga, revertir carga, deshacer carga, modificar carga aprobada, editar carga aprobada, corregir carga aprobada, carga anulada, productos ya usados, no se puede anular, nup, serie, series, serial, numero de serie, varias series, lote, ajuste por lote, imprimir, impresora, quien aprueba, aprobar salida, salida no se aprueba, sin aprobadores, aprobacion automatica, editar observacion, cambiar observacion, corregir observacion, crear bodega, bodega no existe, bodega inexistente, servicio, servicios, cantidad cero, cantidad 0, filas omitidas, filas no cargadas, revisar archivo, advertencias, resumen de importacion, stock insuficiente, sin stock, stock negativo, saldo negativo, stock positivo, trabajar con stock positivo, stock insuficiente en el lote, que producto no tiene stock, aprobar solo las que tienen stock, aprobacion parcial, aprobar en parte, lineas no aplicadas, no se aplico, lote obligatorio, exige lote, sin lote, numero de lote, configuracion de facturacion, caducidad obligatoria, fecha de caducidad, vencimiento, nup obligatorio, serie obligatoria, salida sin nup, salida sin serie, advertencia nup, formato de fecha, fecha no valida, date/time field value out of range
version: 2.8
orden: 25
estado: activo
---

Este módulo registra **muchos movimientos de inventario de una vez** desde un
archivo. Es lo que se usa tras un conteo físico o para cargar un stock inicial
extenso.

## Tipos de movimiento

Cada carga es de un tipo, y solo se admiten tres:

| Tipo | Qué hace |
|------|----------|
| Entrada | Suma la cantidad de cada línea |
| Salida | Resta la cantidad de cada línea |
| Ajuste | Conteo físico: cada producto queda con la cantidad contada; se registra solo la diferencia (ver *Ajuste por conteo físico*) |

## Cómo se usa

1. Pulse **Importar carga** y, si no la tiene, baje la **plantilla** de Excel. Cada fila del archivo es una línea: código del producto, bodega, cantidad y costo (más lote, caducidad, NUP y observación, opcionales). Si arma su propio archivo, los títulos de las columnas pueden llevar tildes, mayúsculas o espacios: *Código producto*, *Costo unitario* u *Observación* (también *Observaciones*) se reconocen igual que `codigo_producto`, `costo_unitario` y `observacion`.
2. Elija el **tipo de movimiento** y, si quiere, escriba una observación.
3. Seleccione el archivo y pulse **Importar**. Primero aparece **Revisando archivo…**: el sistema comprueba cada fila **sin grabar nada**. Si encuentra bodegas que no existen, filas que no se cargarán o líneas con error, muestra la ventana **Revise antes de generar la carga** y pregunta **¿Desea generar la carga?** (ver *Revisión antes de generar la carga*). Si todo está bien, sigue sin preguntar.
4. Mientras se genera la carga aparece **Cargando archivo…**; no cierre la ventana hasta que termine (con archivos grandes tarda unos segundos).
5. Al terminar, un aviso resume el resultado (y, al pie, las bodegas que se crearon y las filas que **no se cargaron**, con su motivo):
   - **Carga aplicada al inventario**: todas las líneas estaban bien y la empresa no exige aprobación; el stock ya se actualizó.
   - **Carga registrada**: queda pendiente de aprobación.
   - **Carga registrada, pero no se aplicó al inventario**: debía aplicarse sola pero falló (p. ej. una salida sin stock suficiente); muestra el motivo y la carga queda pendiente (ver *Aprobación*).
   - **Carga registrada con errores**: lista cada línea que falló con su número de fila del Excel; la carga no se podrá aprobar hasta corregirlas (ver *Errores frecuentes*).

El botón **Ver líneas** del aviso abre la carga recién importada. El listado se
actualiza solo, sin perder la búsqueda ni los filtros.

En las cargas de entrada y salida las filas con cantidad **0 o vacía no se cargan**
(se avisan antes); una cantidad negativa o con texto queda como línea con error. En
un ajuste la cantidad es lo contado y puede ser 0. La carga debe tener al menos
una línea. Todos los avisos del módulo (resultado de la importación, confirmar
una aprobación, el motivo de un rechazo, eliminar, errores) salen en una ventana
emergente.

## Revisión antes de generar la carga

Antes de grabar nada, el sistema revisa el archivo y, si hay algo que avisar,
muestra una ventana con todo junto y pregunta si se genera la carga:

| Aviso | Qué pasa |
|-------|----------|
| **Bodegas que no existen** | Cada bodega del archivo que no está registrada en la empresa aparece con una casilla **Crear la bodega …** (marcada) y las filas que la usan. Las que deje marcadas se crean al generar la carga, con el nombre en mayúsculas y sin establecimiento (puede completarla después en el módulo **Bodegas**). Las filas de las bodegas que desmarque **no se cargan**. Sin permiso de crear en el módulo Bodegas, solo se listan y sus filas no se cargan. |
| **Servicios** | Una fila cuyo código es de un producto de tipo **servicio** no se carga: los servicios no llevan inventario. |
| **Cantidad en 0** | En entradas y salidas, una fila con cantidad 0 o vacía no se carga. En un **ajuste** el 0 sí se carga, porque es un conteo (deja el saldo en cero). |
| **Líneas con error** | Se cargan, pero la carga queda **pendiente** y no se podrá aprobar hasta corregirlas (ver *Errores frecuentes*). |

- **Sí, generar la carga** crea las bodegas marcadas y genera la carga solo con
  las filas que se pueden cargar. Si no se genera la carga, tampoco se crean las
  bodegas.
- **Cancelar** no graba nada: puede corregir el archivo e importarlo de nuevo.
- Si al final no queda ninguna fila para cargar, la ventana no deja continuar.

Las filas que no se cargan **no quedan en la carga**: se informan en el aviso
final con su número de fila del Excel y el motivo, para que pueda revisarlas.

## Series (NUP)

La columna `nup` es opcional, **aunque la configuración de facturación tenga activado
*NUP obligatorio***: ese switch rige al facturar, no al cargar inventario. Una celda puede traer una serie o varias, una por
renglón (en Excel, **Alt + Enter** dentro de la celda):

| La celda trae | Qué se registra |
|---------------|-----------------|
| Una serie | Un movimiento con la **cantidad completa** de la línea y esa serie (igual que en compras, ventas e importaciones) |
| Varias series | Un movimiento de **1 unidad por serie**. La cantidad de la línea debe ser igual al número de series; si no, la línea queda con error |

Por ejemplo, *cantidad 3* con las series *A1*, *A2* y *A3* en la misma celda entra
como tres unidades, una por serie; *cantidad 1* con dos series es un error.

Las cargas de ajuste no admiten NUP.

## Lote y caducidad obligatorios según la configuración de facturación

El lote y la fecha de caducidad son obligatorios u opcionales
según los switches **Lote obligatorio** y **Caducidad obligatoria** de la configuración de facturación (Empresa → Facturación) del
**establecimiento al que pertenece la bodega** de cada fila. Con un switch
apagado, ese dato es opcional, como siempre.

| Switch activado | Entrada | Salida | Ajuste |
|-----------------|---------|--------|--------|
| **Lote obligatorio** | Debe traer `numero_lote` | Debe traer `numero_lote` | Debe traer `numero_lote` |
| **Caducidad obligatoria** | Debe traer `fecha_caducidad` | No se pide (sale de un lote que ya tiene su caducidad) | Debe traer `fecha_caducidad`, salvo que el lote ya exista en la bodega con su caducidad |
| **NUP obligatorio** | No se exige | No se exige | No se exige (un ajuste no lleva series) |

- Escribir *sin lote* cuenta como lote vacío.
- La fila a la que le falta un dato exigido queda con error y la carga no se
  puede aprobar hasta corregir el archivo e importarlo de nuevo.
- Una bodega **sin establecimiento asignado** exige cada dato si **algún**
  establecimiento de la empresa lo tiene activado.
- La hoja **Bodegas** de la plantilla trae las columnas **LOTE OBLIGATORIO** y
  **CADUCIDAD OBLIGATORIA** (SÍ/NO), y la ventana de
  importación avisa en qué bodegas se exige cada uno.
- Se revisa al importar y otra vez **al aprobar**: si activó un switch después de
  importar una carga pendiente, esa carga no se aprueba con filas sin ese dato.

## Ajuste por conteo físico

Una carga de **Ajuste** sirve para cuadrar el sistema con lo que hay en la bodega.
La cantidad de cada línea es **lo que se contó**, no lo que se suma: al aprobar la
carga, el sistema compara lo contado con el saldo que tiene **en ese momento** y
registra solo la diferencia.

| Situación al aprobar | Qué se registra |
|----------------------|-----------------|
| Se contó más de lo que dice el sistema | Una **entrada** por la diferencia, al costo de la línea (si la línea no trae costo, al costo promedio) |
| Se contó menos | Una **salida** por la diferencia, al costo promedio |
| Coincide | Nada: la línea queda con diferencia 0 |

En el Kardex esos movimientos aparecen como entrada o salida, con la observación
*Ajuste por conteo físico, carga #N: saldo X, contado Y* (y la observación de la
línea, si tiene). Como son entradas y salidas normales, su costo cuenta en el
costo promedio.

**Reglas del archivo de ajuste:**

- La cantidad es obligatoria y puede ser **0** (no hay unidades). Una celda vacía
  no se toma como cero: es un error.
- **Lotes**: una línea con lote ajusta el saldo de ese lote; un lote que no está
  en el archivo no se toca. Una línea **sin lote** ajusta el **total** del producto
  en la bodega: si falta, la salida se reparte primero entre las unidades sin lote
  y luego entre los lotes con saldo, por caducidad más próxima; si sobra, entra sin
  lote. Si la configuración de facturación de la bodega exige lote, cada línea
  debe traerlo. Escribir *sin lote* en la columna equivale a dejarla vacía.
- Cada producto va **una sola vez** por bodega y lote, y se cuenta en total o por
  lotes, no de las dos formas en el mismo archivo.
- **Sin NUP**: las series se registran con cargas de entrada o de salida.
- Al entrar a un lote que ya existe sin indicar caducidad, se conserva la del lote.

**Antes de aprobar**, la ventana de una carga de ajuste pendiente muestra el
**saldo actual** de cada línea y la **diferencia estimada** si se aprobara ahora.
Es una estimación: si el stock cambia (una venta, una compra) antes de aprobar,
la diferencia se recalcula con el saldo de ese momento. Después de aprobada, la
ventana, el PDF y el Excel muestran el **saldo del sistema** y la **diferencia**
que se registraron.

## Ver las líneas de una carga

Un clic en una fila del listado abre la carga. Arriba muestra la fecha, el tipo,
el estado, si está **comprobada** (todas sus líneas sin error), la observación
general de la carga, el motivo del rechazo, quién la anuló y por qué (si está
anulada) y, si está pendiente y usted no puede aprobarla, quién debe hacerlo.

### Editar la observación general

La **observación general** de la carga (la que se escribe al importar) se puede
corregir desde esta misma ventana: escriba en el cuadro *Observación* y pulse
**Actualizar**, abajo junto a Cerrar (se activa solo si el texto cambió). Para quitarla, deje el cuadro
vacío y guarde. Admite hasta 1000 caracteres.

- Se puede en cualquier estado (pendiente, aprobada o rechazada), salvo en una
  carga **anulada**, que queda como constancia.
- Necesita permiso de **modificar** en el módulo; sin acceso total, solo en sus
  propias cargas. Sin ese permiso la observación se ve pero no se edita.
- Es solo texto: no cambia las líneas, el stock ni la aprobación. El cambio queda
  en el historial del sistema con el texto anterior y el nuevo.
- En las cargas **migradas** del sistema anterior la observación trae la línea
  técnica completa; si borra la parte *Ref: …*, el listado deja de mostrar esa
  referencia.

Debajo está la lista de líneas, en el mismo orden del archivo:

| Columna | Qué muestra |
|---------|-------------|
| Código | Código del producto; si el producto no se encontró, el código tal como venía en el archivo |
| Producto | Nombre del producto (vacío si el código no existe) |
| Bodega | Bodega de la línea |
| Cantidad | Cantidad del movimiento. En un ajuste se llama **Contado** |
| Saldo sistema / Saldo actual | Solo en ajustes: el saldo que tenía el sistema al aprobar o, si la carga está pendiente, el de hoy |
| Diferencia / Diferencia estimada | Solo en ajustes: lo que se registró (o se registraría hoy); positivo = entrada, negativo = salida |
| Costo | Costo unitario |
| Observación | La observación de esa línea en el archivo (columna `observacion`). Es distinta de la observación general que se escribe al importar, que aparece arriba |
| OK | Visto verde si la línea pasó la comprobación; X roja si tiene error |
| Motivo | Solo en las líneas con error: la fila del Excel y qué falló, por ejemplo *Fila 5: La bodega "Norte" no existe en la empresa.* |

La ventana **no crece** con la cantidad de líneas: la lista tiene su propio
desplazamiento vertical y los títulos de las columnas quedan fijos al bajar. Junto
a los botones de arriba se ve el total de líneas y cuántas tienen error.

**Descargar**: los botones **PDF** y **Excel** de la barra superior bajan esas
mismas columnas —incluida la **Observación** de cada línea y, en un ajuste, el
saldo y la diferencia—, con los datos de la carga (número, fecha, tipo, estado,
comprobada, líneas, creado por, aprobado por, observación, motivo de rechazo y, si
está anulada, quién la anuló, cuándo y el motivo) al inicio. En un ajuste pendiente
el archivo indica la fecha y hora de la estimación. En el Excel las cantidades y el
costo quedan como números, y los códigos como texto (un código como *0012* o *12E5*
no se altera).

Los botones de abajo dependen del estado:

| Estado | Botones |
|--------|---------|
| Pendiente | **Aprobar** y **Rechazar** (solo quien puede aprobar; el rechazo pide el motivo) y **Eliminar** |
| Rechazada | **Eliminar** |
| Aprobada | **Anular** (ver *Anular o corregir una carga aprobada*) |
| Anulada | Ninguno: queda como constancia |

Cada uno pide confirmación y muestra el resultado en una ventana emergente.

## El listado

La pantalla principal muestra una carga por fila, con estas columnas:

| Columna | Qué muestra |
|---------|-------------|
| N° | Número interno de la carga, correlativo por empresa |
| Fecha | Fecha de la carga |
| Tipo | Entrada, Salida o Ajuste |
| Líneas | Cuántas filas trae el archivo |
| Estado | Pendiente, Aprobada, Rechazada o Anulada. El triángulo naranja avisa que hay líneas con error y que la carga no se podrá aprobar hasta corregirlas. En una carga anulada, el motivo se lee al dejar el cursor sobre el estado |
| Creado por | Usuario que subió la carga |
| Aprobado por | Usuario que la aprobó (vacío mientras esté pendiente) |
| Observación | El comentario escrito al importar. En las cargas que vienen de la migración del sistema anterior muestra **solo la referencia**: el texto completo del registro migrado aparece al dejar el cursor sobre la celda, y también en el detalle de la carga |

Con el botón de columnas se **oculta o muestra** cada una, y el ancho de cada
columna se puede arrastrar; ambas cosas quedan guardadas para el usuario.

**Ordenar**: un clic en el encabezado ordena por esa columna (otro clic invierte
el sentido). Con **Shift + clic** se encadenan hasta tres columnas —por ejemplo
Estado y, dentro de cada estado, Fecha—; el número junto a la flecha indica la
prioridad de cada una. El orden elegido se conserva para la próxima vez y viaja
también a los archivos de PDF y Excel.

**Buscar y filtrar**: ver la sección siguiente, *Buscar y filtrar el listado*.

## Buscar y filtrar el listado

Arriba de la tabla hay un solo grupo: el botón del **embudo**, el cuadro de
búsqueda y los botones de columnas, PDF y Excel.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en las columnas del listado: número, fecha
(tal como se ve, por ejemplo *08-07-2026*), cantidad de líneas, creado por,
aprobado por y observación. Además busca en el motivo del rechazo y en los
**productos de las líneas** (el código que traía el archivo, el código del
sistema y el nombre). Las columnas **Tipo** y **Estado** ya no entran en la
búsqueda libre: para filtrar por ellas use la ventana de filtros. Puede escribir
varias palabras en cualquier orden y no importan mayúsculas ni tildes. Para
limpiar, borre el texto o pulse Escape en el cuadro. Mientras busca, aparece un
**círculo girando** al final del cuadro y la tabla se ve atenuada.

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios,
en dos pestañas. Llene los que necesite y pulse **Aplicar**; nada se aplica
hasta ese momento. La ventana solo se cierra con la X, Cancelar, Aplicar o
Limpiar filtros. Los antiguos botones rápidos (*Pendientes*, *Aprobadas*,
*Entradas*…) pasan a ser opciones de los selectores de estado y tipo.

**Pestaña Carga:**

| Bloque | Filtros |
|--------|---------|
| Carga | Fecha de la carga (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), tipo (entrada / salida / ajuste), estado (pendiente / aprobada / rechazada / anulada), N° de carga y líneas (con mínimo y máximo), pendientes con líneas en error, observación o referencia, motivo de rechazo |
| Personas | Creado por, aprobado por, fecha de aprobación |
| Líneas | Producto (código o nombre) y bodega: la carga aparece si **alguna** de sus líneas coincide |

Los selectores de *Creado por*, *Aprobado por* y *Bodega* listan solo lo que
aparece en las cargas de la empresa. *Pendiente con líneas en error* son las
cargas que muestran el triángulo naranja en la columna Estado.

**Pestaña Búsqueda por detalle** (lo que hay dentro de la carga). Es un único cuadro,
**Buscar libremente dentro de las cargas**: escriba un código o nombre de
producto, una bodega, un lote, un NUP, una observación de línea, un mensaje de
error o una cantidad, y aparece la lista de **cada línea que coincide** con la
carga a la que pertenece (número, fecha, tipo y estado). Un clic en la fila deja
el listado mostrando solo esa carga; el ícono de la derecha abre directamente
su detalle.

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**. La **×** quita solo ese filtro, y con el cuadro vacío la tecla
**Retroceso** quita el último. Quien ya conoce la sintaxis `clave:valor` puede
seguir escribiéndola (`estado:pendiente`, `numero:10..30`, `creado:"maria perez"`,
`-estado:aprobada`); los enlaces guardados siguen funcionando.

**Exportar**: los botones **PDF** y **Excel** bajan lo que está en pantalla —con
la búsqueda, los filtros y el orden aplicados, y con la columna Observación
incluida—.

## Aprobación

La empresa puede exigir que las cargas de inventario sean **aprobadas** antes de
afectar el stock. Con esa opción activa, la carga queda pendiente hasta que un
aprobador la revise, y se avisa por correo a quien corresponda.

Es una medida sensata: una carga masiva mal hecha altera el stock de cientos de
productos de golpe.

Se configura en el módulo **Aprobaciones** (`modulos/aprobaciones-config`): ahí
se activa el proceso *Cargas de inventario*, se eligen los aprobadores y, si se
quiere, un **monto mínimo** por debajo del cual la carga se aplica directamente.
Antes esta configuración estaba en *Empresa → Inventario*.

### Cuándo se aplica sola

Al importar, la carga se aplica al stock en el acto (sin que nadie la apruebe) si
**todas sus líneas están bien** y además la aprobación está desactivada, no tiene
aprobadores elegidos o la carga no llega al monto mínimo. El valor que se compara
con el monto mínimo es:

| Tipo | Valor de la carga |
|------|-------------------|
| Entrada | Cantidad × costo del archivo (si una línea no trae costo, al costo promedio) |
| Salida | Cantidad × **costo promedio** de la bodega, que es como sale (el costo del archivo no cuenta) |
| Ajuste | Diferencia estimada con el saldo de hoy × costo del archivo o costo promedio |

Si debía aplicarse sola pero no se pudo —lo común es una **salida sin stock
suficiente** en ese momento—, el aviso lo dice con el motivo y la carga queda
**pendiente**: se avisa por correo a los aprobadores (si los hay) y se aprueba
luego como cualquier otra, una vez corregida la causa. Las cargas que quedaron
así antes de esta corrección (pendientes sin enlace ni aviso) se rescatan solas la
primera vez que alguien abre el módulo: reciben su enlace y se avisa a los
aprobadores una sola vez.

### Salidas sin stock: aprobar solo lo que sí se puede aplicar

El control de stock depende del switch **«¿Trabajar con stock positivo?»** de la
configuración de facturación del **establecimiento** al que pertenece la bodega:

- **Apagado**: la salida se aplica aunque el saldo quede **negativo**, igual que
  en la facturación. No aparece *Stock insuficiente*.
- **Encendido**: una carga de **salida** no puede sacar más de lo que hay en la
  bodega (ni en el lote, si la bodega exige lote).

Con el switch encendido, el sistema revisa **todas** las líneas y las informa juntas,
cada una con su fila del Excel, código y nombre del producto, bodega, cantidad y
lo disponible. Lo que sacan las filas anteriores de la misma carga ya se descuenta.

**Salida sin lote de un producto con lotes.** Si la configuración de facturación
de la bodega **no** exige lote y la línea no indica uno, el sistema reparte la
salida solo: primero saca las unidades del producto que no pertenecen a ningún
lote y luego de los lotes con saldo, empezando por el de caducidad más próxima.
En el Kardex queda un movimiento por cada lote del que salió. Basta con que
alcance el stock total de la bodega. Si la fila **sí** trae lote, sale primero de
ese lote (escrito **exactamente** como está en el kardex) y, si el lote no tiene
saldo suficiente o no existe, lo que falta se reparte de la misma forma. Si la
bodega **sí** exige lote, la salida sale solo del lote indicado y, si no alcanza,
la línea no se aplica (ver *Lote y caducidad obligatorios*).

Al **abrir** una salida pendiente, las líneas que hoy no se pueden aplicar (sin stock o sin lote) aparecen con
un triángulo amarillo y la explicación en la columna **Motivo**, y arriba de la
tabla se indica cuántas son. Es el stock de ese momento: al aprobar se revisa de
nuevo.

Con líneas así, el botón **Aprobar** ofrece **aprobar solo las líneas aplicables**:

- Las líneas que sí se pueden aplicar mueven el inventario.
- Las demás **no se aplican** y quedan en la carga con X roja y el motivo
  (*No se aplicó. Stock insuficiente…* o *No se aplicó. Falta el lote…*), también
  en el PDF y el Excel de la carga.
- La carga queda **aprobada**. Lo no aplicado ya no se aplica desde ella:
  regístrelo en una carga nueva, con su lote y cuando haya stock.
- Si ninguna línea se puede aplicar, no hay nada que aprobar: ingrese primero el
  stock, o elimine la carga e impórtela corregida.

La otra opción sigue siendo ingresar el stock que falta y aprobar la carga completa,
o eliminarla e importarla corregida. La aprobación desde el **enlace del correo**
y la que el sistema hace sola al importar no aplican cargas en parte: si falta
stock, la carga queda pendiente con la lista de líneas.

### Quién aprueba

| Caso | Quién puede aprobar o rechazar |
|------|--------------------------------|
| Hay aprobadores elegidos | Solo ellos y el superadministrador, con permiso de **modificar** en este módulo. Quien registró la carga no la aprueba ni la rechaza (salvo el superadministrador): debe hacerlo otro aprobador |
| No hay aprobadores elegidos | **Cualquier usuario** con permiso de **modificar** en este módulo, incluso quien registró la carga, sea entrada, salida o ajuste |

Sin **acceso total**, el usuario solo ve sus propias cargas; con aprobadores
elegidos, un aprobador necesita acceso total para ver las cargas de los demás.

## Anular o corregir una carga aprobada

Una carga aprobada ya movió el stock, así que **no se edita ni se elimina**: se
**anula**. Anular deshace sus movimientos de inventario —el stock vuelve a como
estaba antes de aplicarla— y la carga queda en el listado con estado **Anulada**,
con quién la anuló, cuándo y el motivo.

**Para corregir una carga aprobada** (cantidades, costos, lotes, productos o
bodegas equivocados): anúlela y luego importe el archivo corregido como una carga
nueva. Al terminar la anulación, el aviso ofrece el botón **Importar archivo
corregido**, que abre la importación con la observación *Corrige la carga #N*.

**Quién puede anular.** Los aprobadores de cargas de inventario (módulo
Aprobaciones) y el superadministrador, que además tengan permiso de **eliminar** en
este módulo. Igual que al aprobar, quien registró la carga no la anula: debe
hacerlo otro aprobador (salvo el superadministrador). Si la empresa **no tiene
aprobadores elegidos**, anula cualquier usuario con permiso de **eliminar**,
incluso quien registró la carga.

**Cómo se hace.** Abra la carga y pulse **Anular**. Antes de pedir el motivo, el
sistema comprueba si se puede; si se puede, indica cuántos movimientos se van a
reversar y pide el **motivo** (obligatorio). Un ajuste cuyo conteo coincidió en
todo con el sistema no movió el stock: se puede anular igual, y solo queda como
anulado.

**Cuándo no se puede anular:**

| Caso | Por qué |
|------|---------|
| Sus productos ya se usaron después de aplicarla | Ver el detalle abajo |
| La carga viene de la migración del sistema anterior | Sus movimientos de inventario no están enlazados a la carga: no hay nada que reversar desde aquí |
| Su período contable está cerrado | La fecha de la carga o la de su aprobación cae en un período cerrado |
| La carga se aplicó en otro ambiente | Se aprobó en pruebas y la empresa hoy está en producción, o al revés |
| No tiene acceso a una de sus bodegas | Usuarios con bodegas restringidas |

**Productos ya usados.** El sistema recorre, en orden cronológico, todos los
movimientos de cada producto en cada bodega de la carga y calcula el saldo que
habría habido **sin la carga**, desde el momento en que se aplicó. Si ese saldo
habría quedado negativo en algún momento, las unidades de la carga ya salieron
(en una factura, consignación, transferencia, etc.) y no se puede anular. Lo mismo
se revisa por **lote** y por **NUP** (serie) de cada línea.

- No basta con que hoy haya stock: si se vendieron 7 unidades de la carga y después
  entraron 20 más por una compra, la carga igual está usada.
- Si antes de la carga el saldo ya era negativo, la carga cubrió salidas anteriores
  y tampoco se puede anular.
- En una carga de **salida** con NUP, no se anula si la serie volvió a entrar
  después: quedaría dos veces en stock.

La ventana lista cada producto con el problema, por ejemplo *P001 - Arroz en
Central, lote L1: sin esta carga el saldo del lote habría quedado en -5 el
12-09-2026 10:15:00 (Salida por Factura # 001-001-000000123)*. Para anularla,
primero anule o elimine esos documentos; o, sin anular la carga, corrija el stock
con una carga nueva de entrada o salida.

**En el Kardex**, los movimientos de una carga anulada dejan de contar para el
stock y se ven con el filtro *Ver anulados*, con la observación terminada en
*ANULADO*. Una carga anulada no genera movimientos nuevos de reverso.

## Errores frecuentes

- **"Tipo de movimiento inválido"**: debe ser entrada, salida o ajuste.
- **"La carga no contiene líneas para procesar"**: el archivo llegó vacío o ninguna fila se pudo interpretar.
- **"La cantidad debe ser mayor a cero"**: revise las filas con cantidad negativa o con texto (en una carga de entrada o salida). Las filas en 0 o vacías no dan error: no se cargan y se avisan antes.
- **"Ninguna fila del archivo se puede cargar…"**: todas las filas eran servicios, tenían cantidad 0 o eran de bodegas que no se crearon. No se generó la carga ni se crearon bodegas.
- **"No tiene permiso para crear bodegas"**: pida el permiso de crear en el módulo Bodegas, o cree antes las bodegas.
- **"La celda NUP trae N series y la cantidad es M"**: con varias series en la celda, la cantidad debe ser igual al número de series (ver *Series (NUP)*).
- **"Falta la cantidad contada o no es un número"**: en un ajuste la cantidad es obligatoria; si no hay unidades, escriba 0.
- **"Este producto ya se contó en la fila N…"**: en un ajuste cada producto va una vez por bodega y lote, en total o por lotes.
- **"Una carga de ajuste no admite NUP"**: quite la serie o registre esas unidades con una carga de entrada o salida.
- **"La configuración de facturación de esta bodega exige lote / fecha de caducidad"**: el establecimiento de la bodega tiene activado ese switch. Llene la columna `numero_lote` o `fecha_caducidad` (ver *Lote y caducidad obligatorios según la configuración de facturación*).
- **"…exige NUP…"**: mensaje de cargas importadas antes de la versión 2.8; el NUP ya no se exige. Elimine esa carga y vuelva a importar el mismo archivo.
- **Un error de los anteriores aparece recién al aprobar** (termina en *Elimine la carga y vuelva a importarla corregida*): la carga se importó antes de que existiera esa regla, o el producto empezó a manejar lotes después de importar el ajuste. Elimínela e impórtela de nuevo.
- **"Para aprobar cargas de ajuste falta aplicar en la base de datos el script…"**: aviso para soporte técnico; falta una actualización de la base de datos.
- **"Fila N: código - producto, bodega X, salida de C. Stock insuficiente en el lote 'L'. Disponible: D."** (o *Stock insuficiente en bodega*): al aplicar o aprobar la carga, esa línea pide sacar más de lo que hay. El mensaje indica la fila del Excel, el producto, la bodega y la cantidad, y lista todas las líneas en esa situación. Puede aprobar solo las líneas que sí tienen stock, ingresar primero el stock que falta, o eliminar la carga e importarla corregida (ver *Salidas sin stock* en *Aprobación*).
- **"Stock insuficiente en el lote 'X'. Disponible: 0"** cuando el producto sí tiene stock (solo en bodegas que **exigen** lote; en las demás lo que falta en el lote sale de los otros lotes): el lote está escrito distinto en el kardex (se compara exacto), el stock está en otra bodega o entró sin lote. Revise el Kardex del producto en esa bodega.
- **"Ninguna línea de la carga se puede aplicar (sin stock suficiente o sin lote)"**: todas las líneas de la salida piden más de lo disponible.
- **Carga aprobada con líneas en X roja y motivo "No se aplicó…"**: se aprobó en parte; esas líneas no movieron el stock.
- **La carga no afecta el stock**: puede estar pendiente de aprobación, o anulada.
- **No aparece la observación de las líneas**: en las cargas importadas antes de la versión 1.6 con un archivo propio cuyo título de columna llevaba tilde o era plural (*Observación*, *Observaciones*), la observación de cada línea no se guardó y no se puede recuperar. Desde la 1.6 esos títulos se reconocen.
- **"No se puede eliminar una carga ya aprobada"**: una carga aprobada se anula, no se elimina (ver *Anular o corregir una carga aprobada*).
- **"No se puede anular la carga #N: sus productos ya se usaron después de aplicarla"**: la lista indica qué producto, lote o NUP y qué documento lo consumió.
- **"No puede anular una carga que usted mismo registró"**: debe anularla otro aprobador.
- **"Solo los aprobadores de cargas de inventario pueden anular una carga aprobada"**: pida que lo agreguen como aprobador en el módulo Aprobaciones.
- **"Esta carga no tiene movimientos de inventario enlazados"**: es una carga migrada del sistema anterior; no se puede anular desde aquí.
- **"Para anular cargas aprobadas falta aplicar en la base de datos el script…"**: aviso para soporte técnico; falta una actualización de la base de datos.
- **"La carga no está comprobada: corrija las líneas con error antes de aprobar"** (o el botón **Aprobar** aparece deshabilitado y la carga tiene el triángulo naranja en el listado): al importar, cada fila del archivo se comprobó contra la empresa y al menos una falló.

El aviso que aparece al terminar la importación lista todos los errores; después,
al abrir la carga, cada línea con X roja trae en la columna **Motivo** el número de
fila del Excel y qué falló (la fila 1 es el encabezado, así que "Fila 5" es la
quinta fila del archivo). Con el botón **Excel** del detalle puede bajar la lista
para corregir el archivo. Los motivos posibles son:

  | Mensaje | Causa | Cómo corregirlo |
  |---------|-------|-----------------|
  | *Falta el código del producto* | La celda de código está vacía | Escriba el código principal del producto |
  | *El producto con código "X" no existe en la empresa* | El código no coincide con ninguno de la hoja **Productos** de la plantilla (se compara exacto, sin espacios al inicio o al final) | Copie el código tal como aparece en la hoja **Productos**, o cree primero el producto en el módulo Productos |
  | *El código "X" corresponde a un servicio y no puede cargarse al inventario* | Cargas importadas antes de la versión 2.3; desde entonces los servicios no se cargan y se avisan antes | Quite la fila o cambie el producto a tipo bien |
  | *Falta la bodega* | La celda de bodega está vacía | Escriba el nombre de la bodega |
  | *La bodega "X" no existe en la empresa* | Cargas importadas antes de la versión 2.3; desde entonces la bodega se ofrece crear antes de generar la carga | Use el nombre exacto de la hoja **Bodegas** de la plantilla |
  | *La cantidad debe ser mayor a cero* | La celda es negativa o tiene texto (entradas y salidas) | Escriba una cantidad numérica mayor a cero |
  | *La celda NUP trae N series y la cantidad es M* | Varias series en la celda con otra cantidad | Ponga como cantidad el número de series, o una serie por línea |
  | *Falta la cantidad contada…* / *La cantidad contada no puede ser negativa* | Ajuste con la cantidad vacía, con texto o negativa | Escriba lo contado; 0 si no hay unidades |
  | *Este producto ya se contó en la fila N…* | El mismo producto, bodega y lote dos veces, o contado en total y por lotes | Deje una sola forma y una sola línea |
  | *Una carga de ajuste no admite NUP* | Ajuste con series | Quite la serie o use una carga de entrada o salida |
  | *La configuración de facturación de esta bodega exige lote…* | Fila sin lote en una bodega con *Lote obligatorio* | Escriba el número de lote |
  | *…exige fecha de caducidad…* | Entrada o ajuste sin caducidad en una bodega con *Caducidad obligatoria* | Escriba la fecha de caducidad |
  | *La fecha de caducidad "…" no es válida* | Fecha imposible o en otro formato | Use día-mes-año (28-03-2026) o año-mes-día (2026-03-28) |
  | *…exige NUP…* | Carga importada antes de la versión 2.8 | Elimine la carga e importe de nuevo el mismo archivo |

  Las líneas de una carga **no se editan** desde el sistema: corrija el archivo,
  **elimine** la carga pendiente (botón Eliminar del detalle) e impórtela de
  nuevo. Las líneas correctas no se aplican al stock hasta que toda la carga se
  apruebe, así que eliminarla no deja movimientos a medias.

## Historial de cambios

- **2.8** — El **NUP ya no se exige** en las cargas de inventario aunque la configuración de facturación tenga activado *NUP obligatorio*: las entradas sin serie se importan y aprueban, y las bodegas con ese switch vuelven a admitir cargas de ajuste. En las salidas sin serie tampoco se muestra ya la advertencia de la revisión previa. La hoja **Bodegas** de la plantilla ya no trae la columna *NUP OBLIGATORIO*. Las líneas que quedaron con ese error en cargas anteriores requieren eliminar la carga e importar otra vez el archivo.
- **2.7** — En las cargas de **salida**, el **NUP obligatorio** de la configuración de facturación ya no deja la línea con error: la revisión previa a la importación muestra las *salidas sin NUP* como advertencia y el usuario decide si genera la carga así (se puede aprobar) o cancela para completar la columna `nup`. En las entradas el NUP sigue siendo obligatorio. La columna `fecha_caducidad` acepta ahora **día-mes-año** (28-03-2026 o 28/03/2026), año-mes-día (2026-03-28) y las fechas con formato de fecha de Excel; antes una fecha día-mes-año impedía importar el archivo (*date/time field value out of range*). Una fecha imposible (31-02-2026) deja solo esa línea con error.
- **2.6** — Cuando la configuración de facturación de la bodega **no** exige lote, ya no se pide lote a los productos que tienen stock por lotes: una **salida sin lote** se reparte sola (primero las unidades sin lote y luego los lotes por caducidad más próxima, un movimiento por lote) y un **ajuste sin lote** cuenta el total del producto en la bodega (el faltante sale con el mismo reparto; el sobrante entra sin lote). Desaparecen los mensajes *Falta el lote…* y *El producto tiene stock por lotes en esta bodega…*. Una salida **con** un lote sin saldo suficiente (o que no existe) ya no se rechaza con *Stock insuficiente en el lote*: sale lo que tenga ese lote y el resto se reparte igual; solo se rechaza si no alcanza el stock de la bodega. Además, el control de stock de las salidas sigue el switch **«¿Trabajar con stock positivo?»** del establecimiento de la bodega: si está apagado, la salida se aplica aunque el saldo quede negativo.
- **2.5** — **Lote, caducidad y NUP obligatorios según la configuración de facturación**: si el establecimiento de la bodega tiene activado *Lote obligatorio*, *Caducidad obligatoria* o *NUP obligatorio*, las filas deben traer ese dato (lote en todo movimiento; caducidad en entradas y ajustes; NUP en entradas y salidas, y con NUP obligatorio no se admiten ajustes). Se revisa al importar y al aprobar. Con los switches apagados esos datos siguen siendo opcionales. La hoja **Bodegas** de la plantilla indica qué exige cada bodega y la ventana de importación lo avisa.
- **2.4** — Cuando una línea no se puede aplicar al inventario (p. ej. *Stock insuficiente en el lote*), el mensaje ahora dice **qué línea es**: fila del Excel, código y nombre del producto, bodega y cantidad. En las **salidas** se listan **todas** las líneas sin stock (no solo la primera), se marcan al abrir la carga pendiente y se puede **aprobar solo las que tienen stock**: las demás quedan en la carga como no aplicadas. Una **salida sin lote** de un producto con stock por lotes ya no se aplica: debe indicar el lote.
- **2.3** — **Revisión antes de generar la carga**: al importar, el sistema revisa el archivo sin grabar nada y, si hay avisos, pregunta si se genera la carga. Las **bodegas que no existen** se pueden crear en ese momento (las que no se crean dejan sus filas sin cargar); las filas de **servicios** y, en entradas y salidas, las de **cantidad 0** ya no dejan la carga con error: no se cargan. El aviso final resume las bodegas creadas y las filas que no se cargaron. El motivo de cada línea con error conserva la fila real del Excel aunque se hayan omitido filas.
- **2.2** — **Importar** una carga registra una sola vez: un reintento tras «Error de conexión» ya no crea una segunda carga (que, sin aprobación exigida, se aplicaba sola). Rechazar o eliminar una carga mientras otro usuario la aprueba ya no la deja «rechazada» con su stock aplicado: quien llega segundo ve el estado real.
- **2.1** — La **observación general** de la carga se puede editar desde la ventana
  de la carga (botón **Actualizar**, al pie de la ventana), en cualquier estado salvo anulada y con permiso
  de modificar. No cambia líneas ni stock.
- **2.0** — **Aprobación de salidas**: el monto mínimo se compara con el valor de la
  salida al costo promedio (antes, sin costo en el archivo, una salida valía 0 y se
  aplicaba sola aunque la empresa exigiera aprobación). Si una carga que debía
  aplicarse sola falla (p. ej. sin stock), queda pendiente con aviso a los aprobadores
  y el motivo real (antes decía *No se pudo leer el archivo* y la carga quedaba
  trabada). Las cargas que ya habían quedado trabadas así se rescatan solas al abrir
  el módulo: reciben su enlace y se avisa una vez a los aprobadores. **Sin aprobadores elegidos**, cualquier usuario con permiso de modificar
  aprueba o rechaza, incluso sus propias cargas, y cualquiera con permiso de eliminar
  anula una carga aprobada, incluso la suya. Los botones Aprobar y Rechazar
  solo aparecen con permiso de modificar.
- **1.9** — En la ventana de filtros, la pestaña *Detalles* se llama ahora
  **Búsqueda por detalle**, y la ventana ya no tiene barra de desplazamiento
  vertical propia: se muestra completa.
- **1.8** — Los botones y enlaces de **PDF** de los documentos preguntan ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **1.0** — Versión inicial.
- **1.1** — La configuración de la aprobación se movió al módulo **Aprobaciones**; se agrega monto mínimo.
- **1.2** — El listado pasa al estándar del sistema: buscador por campos con filtros rápidos, ordenamiento por encabezado (incluido el orden por varias columnas con Shift + clic), paginación sin recargar la página y nueva columna **Observación**, también en el PDF y el Excel. En las cargas migradas esa columna muestra solo la referencia.
- **1.3** — El detalle de una carga pendiente con errores muestra la lista completa de errores de comprobación y una columna **Motivo** por línea (antes solo se veían al pasar el cursor sobre la X roja). Se documentan los mensajes y cómo corregir cada uno.
- **1.4** — Nuevo buscador del listado: el cuadro ya no despliega sugerencias; lo que se escribe se busca en las columnas del listado (incluida la fecha), el motivo de rechazo y los productos de las líneas, salvo Tipo y Estado. Los filtros pasan a una **ventana propia** (botón del embudo, se aplican con *Aplicar*) con dos pestañas: **Carga** (criterios nuevos: pendientes con líneas en error, motivo de rechazo, creado por y aprobado por como lista, fecha de aprobación, producto y bodega de las líneas) y **Detalles**, un cuadro de **búsqueda libre dentro de las líneas** de las cargas que dice a qué carga pertenece cada coincidencia. Los botones rápidos pasan a ser opciones de los selectores de estado y tipo. Los filtros activos se ven como etiquetas dentro del cuadro y la tabla se atenúa mientras busca.
- **1.5** — La ventana de una carga muestra las líneas con las columnas **Código**, Producto, Bodega, Cantidad, Costo, OK y Motivo (el motivo incluye la fila del Excel), en una lista con desplazamiento propio: la ventana ya no crece con la cantidad de líneas. Nuevos botones **PDF** y **Excel** para bajar esas líneas. Al importar aparece el aviso **Cargando archivo…** y el resultado se muestra en una ventana emergente con el botón **Ver líneas**; todos los avisos del módulo (confirmar aprobación, motivo del rechazo, eliminar, errores) pasan a ventanas emergentes y el listado se actualiza sin recargar la página. Sin acceso total, solo se abren y descargan las cargas propias, igual que en el listado.
- **1.6** — La ventana de una carga, su PDF y su Excel muestran la **Observación de cada línea** (antes no aparecía en ninguno). Al importar, los títulos de columna con tildes, mayúsculas, espacios o en plural (*Observación*, *Observaciones*, *Código producto*, *Costo unitario*) se reconocen; antes esas columnas se ignoraban sin avisar. Nuevo botón **Anular** para cargas aprobadas: reversa su stock y deja la carga como **Anulada** con quién, cuándo y el motivo; solo si sus productos no se usaron después (se revisa el historial por producto, lote y NUP), el período contable está abierto y lo hace otro aprobador. Para corregir una carga aprobada se anula y se importa el archivo corregido. Nuevo estado *Anulada* en el listado, los filtros y las descargas; las cargas anuladas no se eliminan.
- **1.7** — **Ajuste por conteo físico**: una carga de tipo Ajuste ya no suma la cantidad; cada producto queda con lo contado y al aprobar se registra solo la diferencia (entrada o salida, así su costo cuenta en el costo promedio), por lote si el producto maneja lotes. Admite cantidad 0, no admite NUP y cada producto va una vez por bodega y lote. La ventana, el PDF y el Excel del ajuste muestran el saldo y la diferencia (estimados mientras está pendiente). **Series (NUP)**: una celda con una serie mueve la cantidad completa de la línea (antes entraba o salía solo 1 unidad); con varias series la cantidad debe coincidir con el número de series, o la línea queda con error. Dos aprobaciones simultáneas de la misma carga ya no la aplican dos veces.
