---
titulo: Perfiles de Mapeo de Cobros Bancarios
resumen: Catálogo global con el formato del estado de cuenta de cada banco (Excel/CSV o PDF), que usan Conciliación de Cobros y la carga del estado de cuenta de Conciliación Bancaria.
categoria: Configuración
ruta_modulo: config/conciliacion-perfiles
requiere_permiso_modulo: no
tipo: modulo
visibilidad: superadmin
etiquetas: conciliacion bancaria, entradas y salidas, debitos, salidas, columna debito, columna saldo, cheques pagados, cargar estado de cuenta, pdf protegido, pdf con contraseña, seccion del extracto, valores acreditados, fecha sin año, meses en español, perfiles de mapeo, formato del banco, formato de extracto, estado de cuenta, extracto bancario, mapeo de columnas, conciliacion de cobros, cobros bancarios, excel csv pdf, regex, patron de linea, pichincha, produbanco, guayaquil, pacifico, signo, credito, debito, fecha formato estados unidos
version: 1.3
orden: 0
estado: activo
---

Cada banco entrega el estado de cuenta con su propio formato: columnas en otro
orden, fechas escritas distinto, montos con coma o con punto, o un PDF sin
columnas. En esta pantalla se describe **una sola vez** cómo leer el extracto de
cada banco, y **Conciliación de Cobros** (`modulos/conciliacion-cobros`) usa ese
formato en todas las empresas.

## Qué es y para qué sirve

Es un **catálogo global del sistema**: no pertenece a ninguna empresa y lo que se
configura aquí lo ven todas. Cada fila es un **perfil de mapeo** (formato de
banco): el tipo de archivo y dónde está, dentro del archivo, la fecha, la
descripción, el monto y la referencia de cada movimiento.

Al subir un extracto en Conciliación de Cobros, el usuario elige la cuenta
bancaria y el **Formato del Banco**. Esa lista sale de esta pantalla.

Solo el **nivel 3 (superadministrador)** entra aquí. Se abre desde
**Configuración**, tarjeta **Perfiles de mapeo de cobros**.

## Requisitos previos

- Un **archivo de muestra** del banco: el mismo Excel/CSV o PDF que se descarga de
  la banca en línea. Sirve para ver la estructura real y probar el mapeo antes de
  guardar. El archivo de muestra no se guarda.
- Si quiere atar el perfil a un banco, el banco debe existir en **Bancos del
  Ecuador**. Un perfil sin banco queda como **genérico**.

## Cómo se usa

1. Pulse **Crear nuevo**.
2. Escriba el nombre (p. ej. *Banco Pichincha - Excel*) y elija el **Banco**.
3. Elija el **Tipo de archivo**: *Excel / CSV* o *PDF*.
4. Seleccione el archivo de muestra y pulse **Ver / Probar**: aparece el contenido
   del archivo tal como lo lee el sistema.
5. Indique **dónde está cada dato**:
   - **Excel / CSV**: el número de columna de la fecha, la descripción, el monto
     (crédito) y, si existe, la referencia. La primera columna es la **0**. En
     **Filas de encabezado a saltar** ponga cuántas hay antes del primer
     movimiento. Si el banco trae el monto siempre en positivo y marca en otra
     columna si es ingreso o egreso, indique esa columna en **Tipo / signo** y el
     **Valor "es crédito"** (p. ej. `+` o `C`): así solo se importan los cobros y
     no los pagos, comisiones ni retenciones.
   - **PDF**: un patrón (regex) que reconozca la línea que cierra cada movimiento,
     con los grupos `(?<fecha>...)` y `(?<monto>...)` obligatorios. El botón
     **Sugerir patrón** analiza el PDF y propone uno; revíselo con **Probar**.
     Si el banco lista los créditos en un bloque aparte (con el mismo formato que
     los débitos), indique el título de ese bloque en **Sección: empieza en**.
6. En la pestaña **Probar con archivo**, pulse **Ver / Probar** otra vez y revise
   la tabla **Resultado de aplicar el mapeo actual**: son exactamente los
   movimientos que se importarían. Luego pulse **Crear** (al editar, **Guardar**).

Para cambiar un perfil, haga clic en su fila. Para dejar de ofrecerlo sin
borrarlo, cambie su **Estado** a *Inactivo* y guarde. Los encabezados de la tabla
ordenan el listado con un clic, y el orden elegido se recuerda para su usuario.

## Ejemplo: Produbanco (Excel)

El estado de cuenta en Excel de Produbanco trae 9 filas de datos de la cuenta,
una fila de títulos y luego los movimientos con estas columnas: `FECHA`,
`REFERENCIA`, `REFERENCIA2`, `DESCRIPCION`, `+/-`, `VALOR`, `SALDO CONTABLE`…
Tiene tres particularidades:

- La fecha viene en formato de **Estados Unidos** (mes/día/año con hora):
  `09/01/2026 05:04:00 AM` es el 1 de septiembre.
- El **VALOR** siempre es positivo; el signo va en la columna `+/-`.
- El nombre de quien paga viene en **REFERENCIA2**; **DESCRIPCION** solo dice el
  tipo de transacción (*TRANSF BCE RECIBIDA SPI2*, *PAGO SERVICIOS VARIOS CASH*…).

Perfil a usar:

| Campo | Valor |
|-------|-------|
| Tipo de archivo | Excel / CSV |
| Formato de fecha | `m/d/Y h:i:s A` |
| Separador decimal | Punto |
| Filas de encabezado a saltar | 10 |
| Fecha | 0 |
| Descripción | 2 (REFERENCIA2, quien paga) |
| Descripción adicional | 3 (DESCRIPCION, tipo de transacción) |
| Monto | 5 (VALOR) |
| Referencia | 1 (REFERENCIA) |
| Tipo / signo | 4 (`+/-`) |
| Valor "es crédito" | `+` |

Los intereses *overnight* también son créditos y se importan; como no son cobros
de clientes quedan sin cliente sugerido y se pueden **ignorar** en la revisión.

## Cómo lee el sistema un PDF

- **PDF protegido**: muchos bancos (p. ej. el Pacífico) entregan el PDF protegido
  contra copia aunque se abra sin contraseña. El sistema lo abre solo. Si el PDF
  pide contraseña para abrirse, o usa un cifrado que el sistema no conoce, sale un
  aviso: imprímalo con *Microsoft Print to PDF* y suba esa copia, o use el Excel.
- **Descripción**: por defecto es el texto que va **antes** de la fecha (bancos que
  parten la descripción en varias líneas). Si va en la misma línea **después** de
  la fecha, márquela en el patrón con el grupo `(?<descripcion>...)`.
- **Montos con signo**: si el banco escribe los créditos como `+500.00` y los
  débitos como `-100.00`, los negativos se descartan solos.
- **Fechas**: los meses pueden venir en español o inglés (`Nov 5`, `Dic 3`,
  `Ago 15`), con el formato `M j`. Si la fecha no trae año, se toma de la fecha de
  corte que aparece en el extracto (*Del 01 Nov 2026 Al 30 Nov 2026*); un
  extracto de diciembre cargado en enero queda con el año correcto.
- **Sección**: con **Sección: empieza en** solo se leen las líneas que vienen
  después de ese texto, hasta **Sección: termina en**. Si el bloque continúa en la
  página siguiente con el mismo título, se sigue leyendo.

## Ejemplo: Produbanco (PDF, Estado Digital de Cuenta)

Cada movimiento es una línea: ciudad, fecha sin año (`Nov 5`), número,
descripción, valor con signo y los dos saldos. La ciudad va antes de la fecha, por
eso la descripción se marca con su grupo.

| Campo | Valor |
|-------|-------|
| Tipo de archivo | PDF |
| Formato de fecha | `M j` |
| Separador decimal | Punto |
| Patrón | `/(?<fecha>[A-Za-z]{3,10}\.?\s+\d{1,2})\s+(?<documento>[A-Za-z0-9\-]+)\s+(?<descripcion>.+?)\s+(?<monto>[+-]?[\d,]+\.\d{2})\s+[+-]?[\d,]+\.\d{2}\s+[+-]?[\d,]+\.\d{2}\s*$/` |

**Sugerir patrón** propone este mismo patrón a partir del PDF.

## Ejemplo: Banco del Pacífico (PDF, cuenta corriente)

El PDF viene protegido (el sistema lo abre solo) y trae los movimientos en
bloques: *VALORES ACREDITADOS*, *CHEQUES PAGADOS*, *VALORES DEBITADOS* y *SALDOS
DIARIOS*, todos con la fecha `2026-11-26` al inicio. Solo interesa el primero.

| Campo | Valor |
|-------|-------|
| Tipo de archivo | PDF |
| Formato de fecha | `Y-m-d` |
| Separador decimal | Punto |
| Patrón | `/^(?<fecha>\d{4}-\d{2}-\d{2})\s+(?<descripcion>.+?)\s+(?<monto>[\d,]+\.\d{2})\s+[\d,]+\.\d{2}\s*$/` |
| Sección: empieza en | `VALORES ACREDITADOS` |
| Sección: termina en | `TOTAL DE VALORES ACREDITADOS` |

Aquí **Sugerir patrón** no sirve: sin la sección tomaría los saldos diarios. Use
el patrón de la tabla.

## Ejemplo: Banco Pichincha (Excel de movimientos)

El archivo de movimientos en Excel del Banco Pichincha (hoja *Movimientos*) tiene
una sola fila de títulos y luego las columnas `Concepto`, `Fecha`, `Documento`,
`Monto`, `Tipo`, `Oficina`, `Codigo`, `Saldo`. La fecha viene como día/mes/año
(`22/09/2026`) y el nombre de quien paga ya viene en **Concepto** (*DIRECTA DE
…*, *INTERBANCARIA DE …*). El monto siempre es positivo: la columna **Tipo**
dice `C` (crédito) o `D` (débito).

| Campo | Valor |
|-------|-------|
| Tipo de archivo | Excel / CSV |
| Formato de fecha | `d/m/Y` |
| Separador decimal | Punto |
| Filas de encabezado a saltar | 1 |
| Fecha | 1 |
| Descripción | 0 (Concepto) |
| Monto | 3 |
| Referencia | 2 (Documento) |
| Tipo / signo | 4 (Tipo) |
| Valor "es crédito" | `C` |

Los depósitos en corresponsal (*DEP CNB 1001486511001*) traen la cédula o el RUC
de quien deposita: el sistema la usa para reconocer al cliente.

## Entradas y salidas (Conciliación Bancaria)

Conciliación de Cobros solo necesita los **créditos** del extracto. La carga del
estado de cuenta de **Conciliación Bancaria** necesita **todo**: entradas y
salidas (pagos, cheques cobrados, débitos, comisiones). Un formato solo se ofrece
allí si se completa el bloque **Entradas y salidas** de la pestaña de mapeo:

| Cómo se reconocen las salidas | Cuándo usarlo | Qué hay que llenar |
|-------------------------------|---------------|--------------------|
| El monto viene negativo | El banco pone `-12.50`, `12.50-` o `(12.50)` en las salidas | Nada más (la columna *Monto*) |
| Columnas separadas de débito y crédito | Solo Excel: una columna para lo que sale y otra para lo que entra | **Columna Débito**; la de *Monto* es la de créditos |
| Por la columna / grupo de tipo (C / D) | El monto viene siempre positivo y otra columna (o el grupo `(?<tipo>)` del PDF) dice si es crédito o débito | **Valor "es crédito"** y, opcional, **Valor "es débito"** (si se deja vacío, todo lo que no es crédito es débito) |
| Por secciones del PDF | Solo PDF: el extracto trae un bloque de créditos y otro de débitos | **Sección de débitos: empieza en** y, opcional, **termina en**; los créditos son la sección *Sección: empieza en* de arriba. Varios títulos se separan con una barra vertical |

Opcionales: la **Columna Saldo** (Excel) o el grupo `(?<saldo>...)` en el patrón
(PDF) dan el saldo del banco, con el que se calculan el saldo inicial y final del
extracto.

**Ver / Probar** muestra, cuando el formato lee salidas, el monto con su signo
(las salidas en rojo) y el saldo. En la lista, los formatos que sirven para
Conciliación Bancaria llevan la etiqueta **Entradas y salidas**.

Completar este bloque **no cambia** lo que lee Conciliación de Cobros: allí se
siguen importando solo los créditos.
## Campos del formulario

| Campo | Obligatorio | Qué significa |
|-------|-------------|---------------|
| Nombre del perfil | Sí | Cómo lo verá el usuario en Conciliación de Cobros, junto al banco |
| Banco | No | Banco al que corresponde. Vacío = genérico (se ofrece con cualquier cuenta) |
| Tipo de archivo | Sí | Excel / CSV o PDF |
| Separador decimal | Sí | Punto (1234.56) o coma (1234,56) en los montos del extracto |
| Formato de fecha | Sí | Cómo viene escrita la fecha, p. ej. `d/m/Y` para 31/12/2026 |
| Filas de encabezado a saltar | No | Solo Excel: filas de encabezado antes del primer movimiento |
| Estado | Sí | Activo se ofrece en Conciliación de Cobros; Inactivo no |
| Columnas Fecha / Descripción / Monto | Sí (Excel) | Número de columna de cada dato (0 = primera) |
| Columna Referencia | No | Número de documento o referencia del banco |
| Descripción adicional | No | Solo Excel: segunda columna que se une a la descripción (`descripción - adicional`) |
| Tipo / signo | No | Solo Excel: columna que indica si el movimiento es ingreso o egreso |
| Valor "es crédito" (Excel) | Sí, si hay Tipo / signo | Valor de esa columna que marca un ingreso (p. ej. `+`); las demás filas se descartan |
| Patrón (regex) de línea de datos | Sí (PDF) | Reconoce la línea con la fecha y el monto de cada movimiento |
| Valor "es crédito" (PDF) | No | Si el patrón captura `(?<tipo>...)`, el valor que indica un ingreso (p. ej. `C`) |
| Sección: empieza en (PDF) | No | Texto del título del bloque de créditos; solo se leen las líneas que vienen después |
| Sección: termina en (PDF) | No | Texto que cierra ese bloque (p. ej. la línea del total). Requiere *empieza en* |
| Cómo se reconocen las salidas | No | Solo para Conciliación Bancaria. Vacío = el formato solo sirve para Conciliación de Cobros |
| Columna Débito | Sí, con *columnas separadas* | Solo Excel: columna de las salidas |
| Valor "es débito" | No | Con *columna de tipo*: valor que marca una salida (p. ej. `D`) |
| Columna Saldo | No | Solo Excel: saldo del banco después de cada movimiento |
| Sección de débitos: empieza en / termina en | Sí / No, con *secciones* | Solo PDF: títulos del bloque de salidas |

## Permisos

Solo el **nivel 3** ve la tarjeta y puede crear, editar, activar/desactivar o
eliminar perfiles. Los niveles 1 y 2 no entran a esta pantalla: solo **eligen**
un perfil activo al subir el extracto en Conciliación de Cobros.

## Reglas de negocio

- Los perfiles son **globales**: un cambio aquí afecta a todas las empresas que lo
  usen desde ese momento. Las cargas ya procesadas no se vuelven a leer.
- En Conciliación de Cobros, al elegir la cuenta bancaria se muestran los perfiles
  **de ese banco** y los **genéricos**. Si el banco de la cuenta no tiene ninguno,
  se muestran todos.
- Solo se ofrecen los perfiles **activos**. Si un perfil se desactiva mientras un
  usuario tiene la pantalla abierta, al subir el extracto se rechaza con *El
  formato del banco seleccionado no existe o está inactivo*.
- **Eliminar** es lógico: el perfil deja de listarse, pero las cargas antiguas
  siguen mostrando su nombre en *Cargas anteriores*.
- Cada creación, cambio (incluido el de estado) y eliminación queda en el log
  del sistema (tabla `conciliacion_perfiles`, sin empresa).

## Integraciones con otros módulos

- **Conciliación de Cobros** (`modulos/conciliacion-cobros`): usa el perfil
  elegido para leer el extracto y sugerir el cliente/factura de cada línea.
- **Conciliación Bancaria** (`modulos/control-bancario`): botón *Cargar estado de cuenta*; usa los formatos activos del banco de la cuenta (y los genéricos) que tienen configurado el bloque *Entradas y salidas*.
- **Bancos del Ecuador**: de ahí sale la lista de bancos.

## Errores frecuentes

- **Falta indicar en qué columna está el campo "monto"**: en Excel, la fecha, la
  descripción y el monto son obligatorios.
- **El patrón debe incluir el grupo nombrado (?<fecha>...)**: el regex de PDF
  necesita los grupos `fecha` y `monto` con esos nombres exactos.
- **El PDF viene protegido por el banco con un cifrado que el sistema no puede abrir** /
  **protegido con contraseña de apertura**: imprima el PDF con *Microsoft Print to
  PDF* y suba esa copia, o descargue el extracto en Excel.
- **Salen débitos o saldos como si fueran cobros**: el banco usa el mismo formato
  para todos los bloques; indique **Sección: empieza en** con el título del bloque
  de créditos.
- **El patrón no encontró ninguna línea de datos**: el regex no coincide con el
  texto del PDF. Use **Sugerir patrón** o ajuste el patrón mirando el texto que
  muestra **Ver / Probar**.
- **Un perfil no aparece en Conciliación de Cobros**: está **inactivo**, o es de
  otro banco distinto al de la cuenta elegida (y ese banco sí tiene perfiles
  propios).

## Historial de cambios

- **1.3** (14-12-2026) — Bloque **Entradas y salidas**: cómo se reconocen las salidas (monto negativo, columnas de débito y crédito, columna de tipo o secciones del PDF) y columna de saldo, para usar el formato en la carga del estado de cuenta de Conciliación Bancaria. Los CSV que terminan en una línea en blanco ahora se leen bien (antes no se encontraba ningún movimiento).
- **1.2** — PDF: se abren los PDF protegidos por el banco (Banco del Pacífico), grupo opcional `(?<descripcion>...)` para la descripción que va después de la fecha, meses en español y fechas sin año (se completa con la fecha de corte del extracto), montos con signo y campos **Sección: empieza en / termina en**. **Sugerir patrón** reconoce fechas como `Nov 5`, montos con signo y documentos con letras. **Ver / Probar** muestra todas las líneas del PDF. Perfiles listos para Produbanco y Banco del Pacífico en PDF.
- **1.1** — Excel: nuevas columnas opcionales **Tipo / signo** + **Valor "es crédito"** (importa solo los créditos cuando el monto viene siempre en positivo) y **Descripción adicional** (une dos columnas). **Ver / Probar** muestra ahora también en Excel los movimientos que se importarían, y usa el formato de fecha y separador del perfil. Ejemplos de perfil para Produbanco y Banco Pichincha.
- **1.0** — Versión inicial. Los perfiles de mapeo, que antes creaba cada empresa
  desde Conciliación de Cobros con el botón *Perfiles de Mapeo*, pasan a este
  catálogo global administrado por el nivel 3. Se agregan el banco del perfil, el
  estado activo/inactivo y la eliminación.
