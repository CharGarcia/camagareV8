---
titulo: Empleados
resumen: Ficha del personal de la empresa; base de la nómina, las novedades y el control de asistencia.
categoria: Nómina
ruta_modulo: modulos/empleados
tipo: modulo
visibilidad: todos
etiquetas: empleados, cupo de empleados, limite de empleados, maximo de empleados, no puedo crear empleados, no deja crear empleado, ampliar plan, vacaciones mensualizadas, provision de vacaciones, desahucio, provision de desahucio, no provisionar, pestaña contable, cuentas contables del empleado, asiento personalizado, asiento general, cuenta propia del empleado, fondos de reserva, decimo tercero, decimo cuarto, mensualiza, acumula, planilla iess, empleado, personal, trabajadores, nomina, ficha, cedula, sueldo, contratacion, credencial, qr personal, asistencia, marcar, rostro, reconocimiento facial, probar rostro, no me reconoce, vacaciones del empleado, periodos de vacaciones, saldo de vacaciones, vacaciones tomadas, vacaciones pagadas, empleados de otro sistema, horario, turno, asignar turno, punto de servicio, atrasos, tratamiento de atrasos, descuento por atrasos, solicitud de vacaciones, solicitar vacaciones, enviar solicitud por correo, aprobar vacaciones, detalle de vacaciones pdf, cedula falsa, cedula invalida, cedula incorrecta, ruc invalido, digito verificador, validar cedula, comprobar cedula, sueldo neto, cuanto gana, liquido a recibir, resumen de sueldo, imprimir, impresora, pestaña informacion, quien creo el empleado, quien modifico el empleado, historial de cambios del empleado, pdf de empleados, listado de empleados pdf, exportar empleados, descargar empleados, buscar empleado, buscador, filtros, filtrar empleados, empleados inactivos, empleados por cargo, empleados por departamento, empleados por sueldo, chips, relacion de trabajo iess, jornada parcial, codigo sectorial, carga de empleados, importar desde el iess, solicitudes, aprobar rol de pagos, mis finanzas
version: 1.24
orden: 10
estado: activo
---

El módulo de **Empleados** es el registro del personal. Alimenta los roles de
pago, las novedades, las vacaciones, los décimos y el control de asistencia: sin
la ficha, el empleado no existe para ninguno de esos procesos.

## Cómo se registra

1. Pulse **Nuevo**.
2. Elija el **tipo de identificación** e ingrese el número.
3. Complete **nombres y apellidos**.
4. Añada el resto de datos personales y laborales.
5. Deje encendido el interruptor **Estado** (*Activo*); apáguelo para dejar al
   empleado inactivo.
6. Pulse **Guardar**.

Mientras se guarda aparece el aviso **Guardando empleado...** (o **Actualizando
empleado...** si ya existía); espere a que termine. La ficha **no se cierra** al
guardar: queda abierta con lo guardado para seguir completándola.

## Cuántos empleados activos permite su plan

Junto al botón **Nuevo** se ve cuántos empleados activos tiene la empresa y cuántos
permite su plan, por ejemplo **4/5 activos**. Cuando está lleno (en rojo) no se puede
crear un empleado activo ni reactivar a uno inactivo.

Si pulsa **Nuevo** con el cupo lleno, aparece el aviso **Cupo de empleados lleno** antes
de llenar la ficha: **Cancelar**, o **Continuar como inactivo** para registrarlo con el
**Estado** apagado y activarlo cuando haya lugar. Sale también al crear un empleado
desde Egresos.

- Solo cuentan los empleados **activos**: al inactivar o eliminar a uno se libera su
  lugar.
- Registrar la **fecha de salida** no inactiva al empleado: apague además el
  interruptor **Estado**. Hágalo **después** de generar su último rol, porque los
  inactivos no salen en los roles.
- Los empleados que ya están activos se pueden editar siempre.
- Para tener más empleados, solicite ampliar el plan a su proveedor del sistema.

El número incluye a todos los empleados de la empresa, aunque usted solo vea los que
registró.

## Buscar y filtrar empleados

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo. Busca en identificación, nombres y apellidos, correo, teléfono, dirección,
cargo, departamento, banco y número de cuenta, por **palabras sueltas** en
cualquier orden y **sin distinguir tildes ni mayúsculas**. Tipo de
identificación, sexo, región y estado no entran en la búsqueda libre: se filtran
desde la ventana de filtros.

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios,
llene los que necesite y pulse **Aplicar**.

| Bloque | Filtros |
|--------|---------|
| Identificación | Tipo de identificación, identificación, nombres y apellidos, estado (activo / inactivo) |
| Datos personales | Sexo, fecha de nacimiento (desde / hasta), con o sin discapacidad, cargas familiares (mínimo y máximo) |
| Contacto | Correo, con o sin correo registrado, teléfono, dirección |
| Trabajo | Cargo, departamento, lugar de trabajo, región |
| Remuneración | Sueldo base, valor semanal y valor quincena (mínimo y máximo) |
| Beneficios | Aporta al IESS, participa en utilidades, fondos de reserva, décimo tercero, décimo cuarto, vacaciones, desahucio |
| Pago | Banco, tipo de cuenta, con o sin cuenta bancaria |
| Registro | Fecha de registro (con atajos *Hoy*, *Este mes*, etc.), usuario que registró |

Los selectores de cargo, departamento, lugar de trabajo, banco y usuario listan
solo lo que la empresa ya usa en sus empleados. Cada filtro aplicado queda como
una etiqueta (**chip**) dentro del cuadro de búsqueda; la **×** lo quita.

También se puede escribir la sintaxis `clave:valor` directamente, por ejemplo
`estado:inactivo`, `sueldo:500..1000`, `region:sierra` o `-aporta_iess:si`. Los
botones **PDF** y **Excel** exportan con la misma búsqueda, filtros y orden de la
pantalla.

## PDF del listado

El botón **PDF** descarga el listado en una hoja A4 horizontal con el logo y el
nombre de la empresa, la búsqueda aplicada, un resumen (número de empleados,
activos, inactivos y total de sueldos base) y la fila de **totales** de sueldo
base, valor semanal y valor quincena. Incluye las mismas columnas que se ven en
pantalla: si oculta una columna con el botón de columnas, tampoco sale en el PDF
y su espacio se reparte entre las columnas de texto.

## Validaciones

| Campo | Regla |
|-------|-------|
| Tipo de identificación | Obligatorio |
| Identificación | Obligatoria |
| Cédula | Si es cédula, exactamente **10 dígitos** |
| Nombres y apellidos | Obligatorios |
| Correo electrónico | Si se llena, debe tener formato válido |
| Sexo | Debe ser uno de los valores admitidos |
| Cargas familiares | Número entero, 0 o más. Vacío equivale a 0 |
| % de discapacidad | De 0 a 100. Con *Discapacidad = Sí* es obligatorio y mayor a 0; con *No* queda en 0 |

## Aviso de cédula o RUC mal digitados (dígito verificador)

Al terminar de escribir una cédula (10 dígitos) o un RUC (13 dígitos), el
sistema comprueba su **dígito verificador**, el cálculo que tienen todas las
cédulas y RUC ecuatorianos. Si no cuadra, aparece debajo de *Identificación* un
**aviso en color ámbar**: «Cédula incorrecta, revisar.» (en un RUC: «RUC
incorrecto, revisar.»).

- Es **solo un aviso**: **no impide guardar**. Existen cédulas y RUC reales que
  no cumplen ese cálculo, así que la decisión es suya.
- Si el SRI **encuentra** el número, el aviso **desaparece solo**: el número
  existe aunque no cumpla el cálculo.
- Si el SRI responde **No encontrado**, se añade «El SRI no encontró este
  número.». Casi siempre es un dígito cambiado:
  corríjalo antes de guardar el empleado.
- Pasaporte, consumidor final e identificación del exterior no tienen este
  cálculo y no muestran aviso.

## Cargas familiares

En la pestaña **General**, en el campo **Cargas** de la fila de la dirección
(junto al contacto de emergencia), se registra el **número de cargas
familiares** del empleado (0 si no tiene). Es
un dato general de la ficha y sale en el PDF y el Excel del empleado.

También se puede cargar por Excel: la plantilla del botón *Importar* del módulo
trae la columna **CARGAS_FAMILIARES**, y la entidad *Empleados* del Importador
desde Excel (Configuración) tiene la misma columna. En ambos casos es opcional:
vacía deja el valor en 0.

> No confundir con las cargas que se declaran **por año** en la pestaña de
> gastos personales (formulario SRI-GP): esas son las que determinan la rebaja
> del Impuesto a la Renta y se registran aparte, año por año.

## Discapacidad

En la pestaña **General**, en la fila de la dirección, junto a las cargas familiares, se marca si el empleado
tiene **discapacidad** y su **porcentaje** según el carné. El porcentaje solo se
puede escribir con *Discapacidad = Sí*; al cambiar a *No* vuelve a 0.

- Los módulos **Décimo Tercero** y **Décimo Cuarto** toman la marca para el
  archivo del Ministerio del Trabajo (columna de discapacidad).
- El **Anexo RDEP** toma la marca y el porcentaje: el trabajador sale con la
  condición *Trabajador con discapacidad* y, desde el 30%, con la exoneración que
  corresponde a su grado. Sin el porcentaje, el anexo lo señala como observación
  grave.

## Participa en utilidades

En la pestaña **Laboral**, junto a los décimos, el campo **Participa en
utilidades** (por defecto *Sí*) decide si el empleado entra al reparto del 15%
en el módulo **Utilidades**. Con *No* queda fuera: no recibe y sus días no cuentan
en el total, así el 10% y el 5% se reparten solo entre quienes tienen derecho.
Se usa, por ejemplo, para el dueño o el representante legal nombrado por
mandato, que no están en relación de dependencia. Ante la duda sobre un caso,
consulte al contador. El cambio se aplica al calcular o recalcular las
utilidades; un cálculo con pagos ya registrados no se puede recalcular.

Ambos campos salen en el PDF de la ficha y se pueden cargar con la plantilla del
botón *Importar* del módulo (columnas **PARTICIPA_UTILIDADES** y
**PORCENTAJE_DISCAPACIDAD** al final, opcionales). El Importador desde Excel de
Configuración crea los empleados con *Participa = Sí* y sin discapacidad.

Las tres formas de cargar empleados por Excel (botón *Importar*, módulo
**Carga de Empleados** y entidad *Empleados* del Importador desde Excel) guardan
con la misma carga: misma validación de cédula, mismo periodo laboral y mismos
aportes al IESS.

## Cómo se pagan fondos de reserva, décimos, vacaciones y desahucio

En la pestaña **Laboral**, **Fondos de Reserva** (*No se paga*, *En Rol
Mensual*, *Se paga a partir del año*, *Planilla IESS*), **Décimo Tercero** y
**Décimo Cuarto** (*Acumula*, *Mensualiza*, *No recibe*) deciden si el beneficio
se paga cada mes en el rol o se provisiona, y también **a qué cuentas va en el
asiento del rol** (ver *Roles de pago → Fondos de reserva y décimos según cómo se
pagan*).

**Vacaciones** y **Desahucio** (también en la pestaña **Laboral**) deciden
si el rol mensual los provisiona:

| Opción | Vacaciones | Desahucio |
|--------|------------|-----------|
| **Provisiona** (por defecto) | Cada mes se acumula 1/24 de la base gravada como *Vacaciones por Pagar* | Cada mes se acumula el 25 % de la base gravada / 12 como *Desahucio por Pagar* |
| **Mensualiza (en rol)** | Ese mismo 1/24 se paga cada mes en el rol como *Vacaciones mensualizadas* y ya no se provisiona | No existe: el desahucio solo se paga al terminar la relación laboral |
| **No se provisiona** | No genera gasto ni pasivo (p. ej. el dueño o el representante legal) | No genera gasto ni pasivo |

Las *Vacaciones mensualizadas* no aportan al IESS ni entran en la base del
Décimo Tercero, igual que los décimos mensualizados. Con *Mensualiza*, las
vacaciones que el empleado tome se registran en el módulo Vacaciones **sin**
marcar *Afecta al rol*: ya se pagaron mes a mes.

Los empleados registrados antes de esta opción quedan en *Provisiona*, que es
lo que el rol hacía siempre.

Cambiar estas opciones rige para los roles que se generen desde ese momento: los
roles ya generados guardan la forma de pago con la que se calcularon. Si el rol
del mes todavía no está pagado, al guardar el sistema avisa y lo vuelve a
generar.

## Pestaña Contable: cuentas del asiento del rol

La pestaña **Contable** muestra a qué cuentas va el rol mensual de este empleado
y permite asignarle cuentas propias. Aparece solo si:

- usted puede **ver** *Configuración Contable* (los permisos son los de ese
  módulo, no los de Empleados), y
- la empresa **contabiliza Roles de Pago** (*Configuración Contable → Módulos
  que contabilizan*).

Arriba se elige el **Asiento contable**:

- **General** (por defecto): se ven las cuentas que usará cada concepto según la
  configuración General de la empresa, y también se pueden **cambiar ahí mismo**.
  Como esa cuenta es la de **todos los empleados**, antes de guardar el sistema
  lo advierte y pide confirmar (*Sí, cambiar para todos*). La papelera quita la
  cuenta General del concepto, también con confirmación; Retroceso solo limpia el
  campo para escribir otra cuenta, no la quita. Es lo mismo que cambiarla en
  *Configuración Contable → Nómina → General*, con los mismos permisos (*crear*
  para cambiar, *eliminar* para quitar).
- **Personalizado**: cada cuenta que elija queda como propia del empleado y se
  guarda al elegirla (para quitarla, vacíe el campo). Lo que deje vacío sigue
  usando la cuenta que se muestra en gris. **Copiar cuentas de General** copia
  como propias las de la General que aún no tenga. Para elegir cuentas hace falta
  permiso de *crear* en Configuración Contable.
- Volver a **General** quita todas las cuentas propias del empleado (pide
  confirmación y permiso de *eliminar*).

Solo aparecen los conceptos que corresponden a lo elegido en la pestaña
**Laboral**, y la lista cambia en cuanto se cambia una opción. Por ejemplo, con
Fondos de Reserva *En Rol Mensual* sale *Fondos de Reserva pagados en rol*; con
*Planilla IESS*, *Gasto Fondos de Reserva* y *Fondos de Reserva por Pagar IESS*;
con un décimo en *Acumula*, su gasto y su pasivo; con Vacaciones *Mensualiza*,
*Vacaciones mensualizadas*; con Vacaciones o Desahucio en *No se provisiona*,
sus conceptos no aparecen. Una cuenta propia de un
concepto que ya no aplica no se borra: se muestra atenuada con la marca **no se
usa**, por si la opción vuelve.

En un concepto vacío, el texto en gris dice qué cuenta se usará: *General: …*, o
*Usa «Gasto Fondos de Reserva» (General): …* cuando el concepto es opcional y no
tiene cuenta, o *Usa la cuenta propia de «…»* cuando el empleado tiene propia en
el concepto de respaldo.

Es la misma configuración que *Configuración Contable → Nómina → Reglas por
Empleado*: lo que se cambia en un lado se ve en el otro. Los cambios rigen para
los roles que se contabilicen desde ese momento. Un empleado con
cuentas personalizadas siempre tiene su propio asiento del rol, con sus cuentas
(y la General en los conceptos que no personalizó). Los que usan la General salen
juntos o uno por uno según *Configuración Contable → Nómina → Configuración
General*.

## Ficha en PDF y Excel

En la barra superior del modal (junto al título) hay dos botones para exportar
la ficha del empleado ya guardado: el ícono rojo descarga el **PDF** y el ícono
verde descarga el **Excel**. Ambos incluyen los mismos datos —generales,
laborales, bancarios, historial de periodos y rubros fijos—; el Excel los
organiza en secciones con pares etiqueta/valor. Los dos quedan deshabilitados
(avisan "Guarde primero") mientras el empleado no se ha guardado.

### Resumen de sueldo mensual en el PDF y el Excel

Al final del PDF y del Excel sale el **Resumen de sueldo mensual (estimado)**: cuánto recibe
el empleado en un mes normal, con los ingresos a la izquierda, los descuentos a
la derecha y el **Neto a recibir**. Se calcula con el mismo motor del Rol de
Pagos, usando solo lo fijo de la ficha:

- **Ingresos**: sueldo base, rubros fijos de ingreso y, si están configurados en
  el rol, fondos de reserva y décimos mensualizados.
- **Descuentos**: aporte personal al IESS (si aporta), rubros fijos de descuento e
  Impuesto a la Renta proyectado (según tramos del año y gastos personales).

Es una referencia: toma el mes actual completo (30 días) y **no** incluye
novedades (horas extra, anticipos, préstamos, descuentos del mes), vacaciones ni
días no laborados, así que el rol real puede ser distinto.

## Pestaña Vacaciones: períodos y saldo

La pestaña **Vacaciones**, después de *Periodos*, muestra el saldo de vacaciones
del empleado y el cuadro de sus años de trabajo, contados desde la fecha de
ingreso. Es el mismo cuadro del módulo **Vacaciones**: ahí se marcan los
períodos que el empleado ya **tomó** o **cobró** antes de usar el sistema, para
dejar al día el saldo de quien viene de otro sistema con varios años en la
empresa.

1. Abra el empleado (debe estar guardado) y pase a la pestaña **Vacaciones**.
2. Arriba ve el resumen: ingreso, antigüedad, derecho acumulado, lo tomado o
   pagado antes del sistema, lo gozado en el sistema y el saldo pendiente.
3. Marque la casilla de cada período ya tomado o pagado. Si solo tomó una parte,
   cambie los días de la fila.
4. Pulse **Marcar como tomados** o **Marcar como pagados** y confirme. El saldo
   se actualiza al momento.

En la columna **Situación**, los períodos marcados como tomados se ven como
*Vacaciones tomadas* y los marcados como pagados, como *Pagado antes del
sistema*.

Las marcas se guardan al pulsar esos botones: no hace falta el botón *Guardar*
del empleado. Para quitar una marca, use la flecha circular de la fila.

### Solicitudes y PDF del detalle

Arriba del cuadro, la sección **Solicitudes** sirve para que el empleado pida sus
vacaciones sin entrar al sistema:

- **Enviar solicitud** le manda por correo un enlace personal (sirve una vez y
  caduca a los 15 días). Se propone el correo de la ficha. Si el correo no sale,
  el sistema avisa y deja **copiar el enlace** para enviarlo por otro medio.
- Cuando el empleado lo llena, su solicitud aparece aquí como *Esperando
  aprobación*: **✔** la aprueba —y registra la vacación con sus días y su valor—
  y **✘** la rechaza pidiendo el motivo. En ambos casos se le puede avisar por
  correo.
- El botón **PDF** de cada fila imprime la solicitud con las firmas.
- **Detalle PDF** descarga el historial de vacaciones del empleado: períodos,
  saldo y cada vacación con su valor (y el total ya pagado, si lo hay).

El detalle de cómo funciona cada estado está en el artículo del módulo
*Vacaciones*.

### Registrar vacaciones desde la ficha

Debajo de las solicitudes está la lista de **vacaciones registradas** del
empleado —fechas, días, valor, mes del rol, estado y observación—, con el total
de días y de dinero junto al título (sin contar las anuladas).

- **Registrar vacación** abre el mismo formulario del módulo *Vacaciones* con el
  empleado ya fijado: fechas, días gozados (se sugieren con el rango elegido),
  valor calculado con su sueldo, mes y año del rol (salen de la fecha *desde*),
  si se incluye en el rol de pagos y observación. Arriba se recuerda su saldo.
- Pulsando una fila se abre para **editar**; desde ahí también se **elimina**
  (botón a la izquierda del pie).
- Al registrar, el estado es siempre *Registrado*; al editar se puede cambiar a
  *Pagado* o *Anulado*.
- El saldo y los períodos de abajo se actualizan al momento.

Es lo mismo que registrarlas desde el módulo *Vacaciones*: mismas validaciones
—incluido el bloqueo cuando el rol mensual de ese período ya está pagado—, misma
auditoría, y el valor entra igual al rol del mes indicado.

El cuadro usa la fecha de ingreso **guardada** en la pestaña *Periodos*. Si la
corrige, guarde el empleado y el cuadro se recalcula.

La pestaña aparece solo a quien tiene permiso para **ver** el módulo Vacaciones.
Marcar períodos, enviar la solicitud al empleado y aprobarla requieren el permiso
de **crear** de ese módulo; rechazar una solicitud o anular un enlace, el de
**actualizar**; y quitar la marca de un período, el de **eliminar**. Los detalles (cómo se reparten las vacaciones entre
los períodos, marcas parciales, avisos) están en el artículo del módulo
*Vacaciones*.

## Pestaña Horario: tratamiento de atrasos y turnos

La pestaña **Horario** reúne lo que el control de asistencia necesita del
empleado, en dos secciones: **Atrasos** arriba y **Horarios** debajo. Ambas se
guardan con el botón **Guardar** del empleado.

> El tratamiento de atrasos estaba antes en una pestaña propia, *Atrasos*, que
> ya no existe: ahora es la primera sección de esta pestaña.

### Atrasos

El campo **Tratamiento de atrasos** decide qué pasa con los atrasos que el
empleado acumula en el mes cuando se usa *Generar Novedades* en el módulo
Jornadas:

| Opción | Qué genera para el rol |
|--------|------------------------|
| Se descuenta según horas | Una novedad de **Descuento** = horas de atraso × (sueldo base ÷ 240) |
| No se descuenta | Nada: el atraso solo se ve en Jornadas. Es la opción que trae un empleado nuevo |
| Solo informativo | Una novedad de registro con valor **$0**, para que quede constancia del atraso en el rol |

Por ejemplo, con un sueldo base de $480 y 3 horas de atraso en el mes, *Se
descuenta según horas* genera un descuento de 3 × ($480 ÷ 240) = **$6,00**. El
desplegable *Aquí la explicación con ejemplo*, debajo del campo, muestra este
mismo detalle. Solo aplica a empleados que marcan asistencia.

### Horarios

Asigne al empleado su **turno** y, si hace falta, su **punto de servicio**, con
las fechas *Vigente desde* y *Vigente hasta*. Use **Agregar asignación** para
sumar una fila. El módulo Jornadas usa el turno vigente para calcular atrasos,
horas extra y faltas.

## Credencial de asistencia (QR personal y rostro)

La pestaña **Credenciales** entrega al empleado lo que necesita para marcar su
asistencia desde el celular. Se habilita cuando el empleado ya está guardado.

- **Generar QR** crea su **credencial personal**: un código propio (empieza con
  `EMP-`) y un **enlace personal**. El empleado abre ese enlace **una sola vez**
  desde su teléfono —escaneando el QR o tocando el enlace— y el teléfono queda
  vinculado. Desde ahí en adelante solo escanea el QR del punto de servicio para
  marcar.
- **Copiar enlace** copia la dirección completa, con el dominio, para enviarla
  por WhatsApp o correo. **Copiar código** copia solo el código, para quien no
  puede escanear y lo escribe a mano en la pantalla de marcación.
- **Regenerar** entrega un código nuevo y **anula el anterior**: el teléfono que
  ya estaba vinculado deja de marcar hasta que el empleado abra el enlace nuevo.
- **Registrar rostro** guarda un vector facial (no una foto) para confirmar que
  quien marca es el empleado. Es **opcional** y requiere su consentimiento
  (LOPDP). Sin rostro registrado, la marcación se valida solo con la credencial
  y el GPS.
- **Probar reconocimiento** aparece una vez registrado el rostro y sirve para
  comprobarlo **ahí mismo**, con el empleado delante, en vez de que se entere en
  el punto de servicio de que no lo reconocen. Abre la cámara, compara lo que ve
  con el rostro guardado y responde:
  - **Reconocido**, con el porcentaje de coincidencia: el registro sirve.
  - **No coincide**: si es la persona correcta, vuelva a registrar el rostro con
    mejor luz, de frente y sin gorra ni lentes.
  - **No se detectó ningún rostro**: la cámara no ve una cara completa.

  La prueba **no guarda nada** y no genera ninguna marcación: solo compara.

El código distingue mayúsculas de minúsculas; al dictarlo o escribirlo a mano hay
que respetarlo tal cual, aunque la pantalla de marcación corrige por su cuenta el
caso más frecuente: el código escrito todo en mayúsculas.

## Relación de trabajo IESS

En la pestaña **Puesto**, junto al código sectorial, el campo **Relación de
Trabajo IESS** guarda la relación con la que el empleado está afiliado, tal como
la muestra el IESS (por ejemplo *06-CODIGO DEL TRABAJO - CT* o *16-CTTO TIEMPO
Y/O JORNADA PARCIAL*). Lo llena el módulo **Carga de Empleados** al subir el rol
de empleados del IESS, y también se puede escribir a mano.

## Importar empleados (IESS o plantilla)

El botón **Importar** del listado abre la carga de empleados: la **misma** del
módulo **Carga de Empleados**. Acepta el rol de empleados del IESS tal como se
descarga y la plantilla de Excel; crea los nuevos (cada uno con su fecha de
ingreso y su región) y, de los que ya existen, muestra las diferencias para que
usted elija cuáles actualizar. Al terminar, el listado se actualiza solo. Detalle
completo en el artículo *Carga de Empleados*.

## Solicitudes para ver el rol de pagos

Un empleado que usa **Mis Finanzas** puede pedir que sus pagos entren solos en sus finanzas personales. Si no
puede usar el correo de su ficha, la solicitud llega aquí: aparece el botón **Solicitudes** junto al título.

Compare el usuario con el empleado y presione **Aprobar** solo si está seguro de que es la misma persona:
podrá ver los pagos que la empresa le hace. La empresa no ve sus finanzas. Nadie aprueba su propia solicitud.

El botón solo sale a quien tiene **Modificar** y **Acceso total** en Empleados, cuando hay solicitudes.

## Un catálogo por empresa

Los empleados pertenecen a una empresa. A diferencia de los comprobantes
electrónicos, **la ficha del empleado no distingue entre ambiente de pruebas y
producción**: es un catálogo maestro, siempre el mismo.

## Errores frecuentes

- **"El plan de la empresa permite 5 empleados activos y ya tiene 5"**: el cupo está
  lleno. Inactive a quien ya no trabaje o solicite ampliar el plan.
- **Aviso ámbar «Cédula incorrecta, revisar.»**: revise el número, lo más
  probable es un dígito mal digitado. Si está seguro de que es correcto (el SRI lo
  encuentra, o el documento físico lo confirma), puede guardar igual: el aviso no
  bloquea.
- **"La cédula debe tener exactamente 10 dígitos"**: revise el número o cambie el
  tipo de identificación si es un extranjero con pasaporte.
- **No aparece al generar el rol de pago**: compruebe que esté activo y en la
  empresa correcta.
- **"La credencial guardada en este teléfono ya no es válida"** o **"Ese código
  no corresponde a una credencial activa"**: la credencial fue regenerada, el
  empleado está inactivo o el código se escribió mal. Abra la pestaña
  *Credenciales* y reenvíele el enlace o el código vigente.
- **Al escanear el QR de la credencial el celular no abre nada**: vuelva a abrir
  la pestaña *Credenciales* y reenvíe el enlace. Los QR generados antes de esta
  corrección guardaban una dirección incompleta (sin el dominio) y ningún lector
  podía abrirla.
- **No veo la pestaña Contable**: su usuario no puede ver Configuración
  Contable, o la empresa no contabiliza Roles de Pago.
- **No puedo elegir cuentas en la pestaña Contable**: le falta el permiso de
  crear en Configuración Contable.

## Historial de cambios

- **1.24** — Con el cupo lleno, el botón **Nuevo** avisa antes de llenar la ficha y permite continuar como inactivo.
- **1.23** — Límite de empleados activos según el plan de la empresa, con el contador *activos/permitidos* junto al botón Nuevo.
- **1.22** — Botón **Solicitudes** para aprobar que un empleado vea su rol de pagos en Mis Finanzas.
- **1.21** — Nuevas opciones **Vacaciones** (*Provisiona*, *Mensualiza (en rol)*, *No se provisiona*) y **Desahucio** (*Provisiona*, *No se provisiona*) en la pestaña Laboral. Antes el rol provisionaba ambos a todos los empleados. También salen en los filtros del listado y en el PDF y Excel de la ficha.
- **1.20** — Nuevo campo **Relación de Trabajo IESS** en la pestaña Puesto. El botón **Importar** abre ahora la misma carga del módulo **Carga de Empleados**: acepta el rol de empleados del IESS además de la plantilla, pide fecha de ingreso y región por empleado y compara con los que ya existen (antes solo creaba).
- **1.19** — El empleado con cuentas personalizadas siempre tiene su propio asiento del rol. Para los que usan la General, la opción un solo asiento / uno por empleado pasa de Configuración de Empresa a Configuración Contable → Nómina.
- **1.18** — En la pestaña **Contable**, con el asiento en *General*, las cuentas se pueden cambiar ahí mismo: se cambia la cuenta General de la empresa (todos los empleados), con aviso y confirmación.
- **1.17** — Nueva pestaña **Contable**: cuentas del asiento del rol del empleado, con el selector *General / Personalizado* y solo los conceptos que corresponden a su forma de pago de fondos de reserva, décimos y aporte al IESS. Cambiar esas opciones en la pestaña Laboral ya no altera los roles generados antes.

- **1.16** — El listado usa el mismo buscador que Proveedores: búsqueda libre por palabras en más columnas y botón **embudo** con filtros por estado, sexo, cargo, departamento, región, sueldo, beneficios, banco, fecha de registro y más, que quedan como chips en el cuadro. El Excel respeta los filtros y el orden de la pantalla. El botón **PDF** del listado, que antes no generaba nada, descarga ahora el listado con las columnas visibles, un resumen y totales.
- **1.15** — El **Estado** de la ficha pasa a ser un interruptor (*Activo*), igual que en Productos, Clientes, Proveedores y Vendedores; la estrella de favorito sigue funcionando. Al guardar aparece el aviso *Guardando / Actualizando empleado...* mientras el servidor responde.
- **1.14** — Nueva pestaña **Información** en la ventana del empleado (solo niveles 2 y 3, solo lectura): quién lo creó y modificó, con fecha y hora, y sus acciones registradas. Ver la guía *Pestaña Información*.
- **1.13** — Campos **Discapacidad** y **% de discapacidad** (pestaña General) y
  **Participa en utilidades** (pestaña Laboral). Salen en el PDF de la ficha y en la
  plantilla de importación; los usan Utilidades y el Anexo RDEP.

- **1.12** — El botón **PDF** del documento pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **1.11** — El PDF de la ficha incluye un resumen del sueldo mensual estimado:
  ingresos, descuentos (IESS, rubros fijos, Impuesto a la Renta) y neto a recibir.
  Nuevo encabezado con el logo del establecimiento, dirección y teléfono de la
  empresa, igual al del Rol de Pago. El Excel de la ficha también incluye el resumen del sueldo.
- **1.10** — Aviso (sin bloquear) cuando la cédula o el RUC no supera el
  dígito verificador; se retira solo si el SRI encuentra el número y se refuerza
  si el SRI no lo encuentra.
- **1.9** — Corregido: en la pestaña *Vacaciones*, sección **Solicitudes**, los cuadros para
  escribir —el correo al enviar la solicitud, el comentario al aprobar y el motivo al
  rechazar— no aceptaban texto: se veían, pero al escribir no pasaba nada. Ya se puede
  escribir con normalidad.

- **1.8** — En la pestaña *Vacaciones*, lista de **vacaciones registradas** del
  empleado y botón **Registrar vacación**: el mismo formulario del módulo
  Vacaciones con el empleado ya fijado, con editar y eliminar desde la propia
  ficha.
- **1.7** — En la pestaña *Vacaciones*, sección **Solicitudes**: se le envía al
  empleado un enlace por correo para que pida sus vacaciones, y desde ahí se
  aprueban o se rechazan. Nuevos PDF de la solicitud y del detalle de vacaciones
  del empleado.
- **1.6** — Se quita la pestaña *Atrasos*: el tratamiento de atrasos pasa a la
  pestaña *Horario*, en su propia sección arriba de los horarios. En la pestaña
  *Vacaciones*, la situación de los períodos marcados como tomados se muestra
  como *Vacaciones tomadas* (antes *Tomado antes del sistema*).
- **1.5** — Pestaña *Vacaciones* después de *Periodos*: saldo de vacaciones del
  empleado y cuadro de sus años de trabajo, donde se marcan los períodos ya
  tomados o pagados antes de usar el sistema.
- **1.4** — Botón *Probar reconocimiento* en la pestaña *Credenciales*: comprueba
  con la cámara si el sistema reconoce el rostro ya registrado, sin guardar nada.
- **1.3** — Se documenta la pestaña *Credenciales*. El enlace y el QR personal
  ahora llevan la dirección completa con el dominio; los anteriores no se podían
  abrir al escanearlos desde el celular.
- **1.2** — Campo *Cargas familiares* en la pestaña General, en la ficha
  PDF/Excel y como columna opcional en las plantillas de importación.
- **1.1** — Botón para exportar la ficha del empleado a Excel, junto al de PDF.
- **1.0** — Versión inicial.
