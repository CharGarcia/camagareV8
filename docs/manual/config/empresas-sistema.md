---
titulo: Empresas del Sistema
resumen: Panel del superadministrador para dar de alta empresas, gestionar sus establecimientos, usuarios, documentos y suscripción.
categoria: Configuración global
ruta_modulo: config/empresas-sistema
tipo: modulo
visibilidad: superadmin
etiquetas: empresas del sistema, cupo de empleados, limite de empleados, maximo de empleados, empleados activos, plan de empleados, plan de nomina, ampliar empleados, empresas excedidas, consultar ruc, buscar ruc en el sri, datos del sri, establecimiento del sri, sucursal del ruc, desactivar empresa, empresa inactiva, cerrar sesiones, sacar usuarios, sesion cerrada, prestador de servicios turisticos, prestador turistico, empresa de turismo, turismo, iva 8 feriados, aviso empresas sin suscripcion, aviso navbar, empresas por revisar, empresas sin suscripcion, sin suscripcion, suscripcion por asignar, falta asignar suscripcion, reventa, se factura a otra empresa, cliente facturado, varias suscripciones, no pagan, empresas que no pagan, regalia, sin cobro, cortesia, plan sin costo, exonerar suscripcion, empresa gratis, empresa administradora, administradora de suscripciones, empresa que controla las suscripciones, controladora, suscripcion por defecto, crear empresa, alta de empresa, establecimientos, sucursales, matriz, usuarios asignados, documentos legales, suscripcion, empresas del grupo, eliminar establecimiento, establecimiento activo, un solo establecimiento activo, buscar empresa, filtrar empresas, filtros de empresas, exportar empresas, pdf de empresas, excel de empresas, ordenar empresas, columnas del listado, telefono de la empresa, correo de la empresa, empresa como cliente, registrar cliente automaticamente, cliente de la controladora, facturar a la empresa
version: 1.27
orden: 1
estado: activo
---

**Empresas del Sistema** (`Configuración → Empresas del sistema`) es el panel
exclusivo del **superadministrador** (nivel 3) para administrar todas las
empresas que corren en la plataforma: crearlas, editar sus datos, asignarles
usuarios y establecimientos, y ver su estado de suscripción y de documentos
legales. Es distinto del módulo **Empresa** (autoservicio), que cada empresa
usa para configurarse a sí misma — aquí se administran **todas** las empresas
del sistema.

## Qué es y para qué sirve

Punto de entrada para dar de alta una empresa nueva (con su primer
establecimiento, un usuario administrador opcional y el envío de los
documentos legales), y para intervenir en la configuración de una empresa ya
existente cuando hace falta ayuda que el propio cliente no puede resolver
desde el módulo Empresa: agregar/quitar establecimientos, revisar usuarios
asignados, reenviar documentos legales, etc.

## Crear una empresa: buscar en el SRI por RUC y establecimiento

En la ventana **Crear empresa**, el primer campo es el **Establecimiento**
(3 dígitos, por defecto `001`) y luego el **RUC**. Con los dos datos, el
sistema consulta al SRI y llena el formulario con la información de **ese
establecimiento** del contribuyente:

1. Escriba el código del establecimiento (por ejemplo `002`; si escribe `2`
   el sistema lo completa a `002`).
2. Escriba el RUC (13 dígitos). Al salir del campo, o al pulsar la lupa, se
   consulta al SRI.
3. Se llenan:
   - **Razón social**: la del contribuyente (es la misma en todos sus
     establecimientos).
   - **Nombre comercial, dirección, provincia y ciudad**: los del
     establecimiento escrito.
4. Debajo aparece la lista de **establecimientos que el RUC tiene en el SRI**
   (la matriz y los cerrados vienen marcados; al pasar el mouse se ve el nombre
   y la dirección de cada uno).

Si cambia el código del establecimiento después de consultar, los datos se
vuelven a llenar con los del nuevo establecimiento, sin consultar otra vez al
SRI. Si cambia el RUC, se hace una consulta nueva.

- Si el establecimiento **no existe** en el SRI para ese RUC, aparece un aviso
  con los establecimientos que sí tiene; solo se llena la razón social.
- Si el establecimiento figura **CERRADO** en el SRI, sus datos se llenan igual,
  pero con un aviso para revisarlo antes de crear la empresa.
- Si la provincia o la ciudad del SRI no se reconocen en el catálogo, quedan
  vacías y se eligen a mano.

## Buscar, filtrar y exportar el listado

El listado tiene el mismo diseño que los módulos operativos (por ejemplo
Proveedores): el buscador, los filtros, el selector de columnas, los botones
**PDF** y **Excel** y la paginación van en la cabecera de la tarjeta de la
tabla.

- **Buscar**: lo que se escribe en la caja busca a la vez en razón social,
  nombre comercial, RUC, establecimiento, dirección, teléfono, correo,
  provincia y ciudad, por palabras y sin distinguir mayúsculas ni tildes.
  Las columnas **Estado**, **Documentos** y los datos de cobro **no** entran
  en esa búsqueda: se filtran desde el modal.
- **Filtros**: el botón del embudo abre un modal con todos los filtros
  (identificación, contacto, provincia y ciudad, estado, documentos legales,
  obligado a contabilidad, cupo de usuarios, cupo de empleados, empleados activos, fecha de registro y operadora de
  transporte). El superadministrador ve además el grupo **Cobro y vigencia**
  (estado de pago, vigencia desde/hasta, valor de cobro, regalía, empresa
  que controla las suscripciones). Se aplican con **Aplicar** y quedan como
  chips junto a la caja; cada chip se quita con su «×».
- **Columnas**: el botón de columnas permite ocultar o mostrar cualquier
  columna (incluidas las nuevas **Teléfono** y **Correo**) y el ancho que se
  arrastre en cada encabezado se recuerda por usuario.
- **Ordenar**: clic en un encabezado ordena por esa columna; **Shift + clic**
  encadena hasta tres columnas (cada encabezado muestra su prioridad). También
  se puede ordenar por **Usuarios** (asignados), **Empleados** (activos) y **Documentos** (estado del
  envío de documentos legales).
- **PDF / Excel**: descargan el listado completo con el buscador, los filtros
  y el orden que están en pantalla (no solo la página visible).

## Establecimientos de una empresa

Cada empresa puede tener uno o varios **establecimientos** (locales físicos)
registrados, aunque en la práctica solo opera con **uno a la vez**. Desde la
ficha de la empresa, pestaña Establecimiento, el superadministrador puede:

- **Crear** uno nuevo (código de 3 dígitos, nombre, dirección, tipo Matriz o
  Sucursal, estado).
- **Editar** cualquiera, incluido el matriz (código, tipo y estado).
- **Solo un establecimiento puede estar Activo por empresa a la vez.** Al
  marcar uno como Activo, el sistema pasa automáticamente a **Inactivo**
  cualquier otro establecimiento de esa empresa que lo estuviera. Ese cambio
  es exclusivo de este módulo: en **Empresa → pestaña Establecimiento**
  (autoservicio) el cliente solo ve y edita el establecimiento que está
  Activo, y ahí el código, el tipo y el estado son de solo lectura — edita
  nombre, dirección y logo.
- **Eliminar** uno, siempre que:
  - **no sea el matriz** (código `001` o tipo `Matriz`) — el matriz nunca se
    elimina, solo se puede marcar inactivo;
  - **quede al menos otro establecimiento** en la empresa (activo o
    inactivo) — una empresa no puede quedarse sin ningún establecimiento;
  - **ninguno de sus puntos de emisión tenga documentos ya emitidos** — si los
    tiene, el mensaje de error indica en cuál punto y qué módulo lo está
    usando.

  Al eliminar un establecimiento sin uso, se dan de baja en cascada sus
  puntos de emisión y los tipos de secuencial configurados en ellos, para no
  dejar registros huérfanos.

  Cuando no se puede eliminar (por ser el matriz, o por tener documentos),
  la alternativa es marcarlo **Inactivo** desde la misma edición — deja de
  ofrecerse para emitir documentos nuevos, sin perder el historial.

## Suscripción del sistema: empresa que controla las suscripciones

Cada empresa cliente paga el uso del sistema con una suscripción registrada en
otra empresa, la **controladora**: la que vende y factura esa suscripción.

- **Empresas nuevas**: al crear una empresa, el campo **Empresa que controla
  las suscripciones** es **obligatorio** y viene lleno con la **misma
  controladora de la última empresa creada**. Si es otra, se cambia con el
  buscador.
- **Cambiar la controladora** de una empresa: *Editar → Cobro y vigencia*,
  campo **Empresa que controla las suscripciones** (buscador por nombre o RUC).
  Si la empresa no tiene controladora, se usa la de otra empresa con el mismo
  RUC (sucursal). Para encontrar las que no tienen ninguna, use el filtro
  **Controladora asignada → Sin controladora**.
- Si la controladora guardada fue eliminada, el campo aparece vacío. Al guardar
  la empresa se limpia ese vínculo; conviene elegir la correcta.
- **La controladora cuenta con todos sus establecimientos**: si la empresa que
  vende el sistema tiene varios establecimientos (varias filas con el mismo RUC,
  p. ej. 001 y 002), la suscripción del cliente se busca en **todos** ellos. Da
  igual cuál de los establecimientos se elija como controladora. El buscador
  *Empresa a la que facturamos* muestra clientes de todos los establecimientos e
  indica en cuál está cada uno.

### La empresa nueva queda registrada como cliente

Al crear una empresa, el sistema la registra automáticamente en **Clientes** de
la **empresa controladora**, para poder facturarle la suscripción sin digitarla
de nuevo. Toma de la empresa: razón social (nombre), RUC (tipo RUC; cédula si
tiene 10 dígitos), correo, teléfono, dirección, provincia y ciudad. Queda activa
y con plazo 0; vendedor y formas de cobro se configuran después en Clientes.

- Si en la controladora **ya existe** un cliente con ese RUC (por ejemplo, otro
  establecimiento de la misma compañía), **no se crea otro**: se usa el existente
  sin cambiar sus datos. Si estaba eliminado, se reactiva tal como estaba.
- Si no se puede registrar (por ejemplo, la empresa no tiene correo o el RUC no es
  válido), **la empresa se crea igual** y el aviso final lo indica; el cliente se
  puede crear a mano desde Clientes.
- Solo ocurre al **crear** la empresa; editarla después no modifica el cliente.

Con esto se resuelve la suscripción que muestra el módulo **Empresa** y los
avisos de vencimiento (ver el manual del módulo Empresa).

### Ver las empresas que no tienen suscripción

En el modal de **Filtros** → **Cobro y vigencia** → **Suscripción del sistema**,
elija **Sin suscripción** (y, si quiere solo las activas, **Estado: Activa**).
El listado muestra las empresas que no tienen una suscripción del sistema
vigente; desde ahí se pueden exportar a PDF o Excel. Las otras opciones del
filtro son *Por asignar*, *Con suscripción*, *Regalía* y *Vende el sistema*.

Se considera que una empresa **tiene** suscripción con la misma regla que usa
su ficha de Empresa: la suscripción asignada a mano, la del cliente que paga
(reventa) o la de un cliente con su mismo RUC, en cualquier establecimiento de
la empresa que controla las suscripciones, y que no esté cancelada. No cuentan
como «sin suscripción» las empresas por **regalía** vigente ni las que **venden**
el sistema.

**Por asignar**: la empresa se factura a nombre de otra (*Empresa a la que
facturamos*, reventa), ese cliente tiene **varias** suscripciones vigentes y en
la empresa no se eligió cuál es la suya (campo *Suscripción* vacío). Su ficha
avisa que falta asignarla y no recibe avisos de vencimiento hasta que se elija.
Se corrige en *Editar → Cobro y vigencia → Suscripción*. Si el cliente tiene
una sola suscripción vigente, se toma esa y la empresa cuenta como *Con
suscripción*.

### Aviso en la barra superior: empresas por revisar

Cuando un superadministrador trabaja dentro de la **empresa que vende el
sistema** (la que es «Empresa que controla las suscripciones» de otras, o un
establecimiento con su mismo RUC), en la barra superior aparece un ícono de
edificio con un número: el total de **empresas activas** que hay que revisar.
Al abrirlo muestra hasta tres líneas:

- **Sin empresa controladora**: empresas que no tienen asignada la empresa que
  controla sus suscripciones (ni la heredan de otro establecimiento).
- **Sin suscripción**: empresas sin una suscripción del sistema vigente.
- **Suscripción por asignar**: empresas que se facturan a nombre de otra que
  tiene varias suscripciones, sin elegir cuál es la suya (ver *Por asignar*).

Cada línea abre **Empresas del sistema** ya filtrado con esas empresas, con
los mismos filtros del modal (*Controladora asignada* y *Suscripción del
sistema*). No cuentan las empresas que venden el sistema ni las de regalía
vigente. El número se actualiza cada pocos minutos.

### Empresas por regalía (sin cobro de suscripción)

Para una empresa a la que no se le cobra el sistema (socio, convenio, empresa
del grupo, demo comercial…): *Editar → Cobro y vigencia* → interruptor
**Sin cobro de suscripción**. Solo lo ve el superadministrador.

- **Motivo** (obligatorio): queda como dato interno; el cliente no lo ve.
- **Hasta** (opcional): vacío = indefinida. Al pasar la fecha, la empresa
  vuelve a tratarse como normal y recibe los avisos de vencimiento.
- Mientras la regalía está vigente, la empresa **no recibe avisos ni la ventana
  de vencimiento**, y su ficha de Empresa muestra **«Plan sin costo»**.
- En el listado aparece la etiqueta **Regalía** (o **Regalía vencida** si ya
  terminó), y el filtro **Regalía (sin cobro)** permite verlas todas.
- Marcarla, cambiarla o quitarla queda registrado en la bitácora del sistema
  (`log_sistema`: REGALIA_ACTIVAR / REGALIA_MODIFICAR / REGALIA_QUITAR), con
  quién lo hizo y los datos anteriores y nuevos.
- Requiere el SQL `database/20261009_empresas_regalia_suscripcion.sql`.

## Prestador de servicios turísticos (IVA 8% en feriados)

El interruptor **Prestador de servicios turísticos** (crear y editar empresa) habilita en
**Productos** el botón *IVA temporal*, con el que la propia empresa programa el
cambio de tarifa de IVA durante los feriados decretados (ver la guía
[Cambio temporal de IVA en feriados](guias/iva-temporal-feriados)).

- Solo lo cambia el **superadministrador**: un administrador (nivel 2) que edita
  su propia empresa no ve el interruptor y el servidor ignora el valor.
- Márquelo solo a empresas con **Registro de Turismo** y **LUAF**.
- Marcarlo o quitarlo queda en la bitácora (`log_sistema`: PRESTADOR_TURISTICO_ACTIVAR /
  PRESTADOR_TURISTICO_QUITAR). Si se quita con un cambio de IVA programado, ese cambio se
  cancela al llegar su fecha; uno ya aplicado se restaura igual al terminar.
- Filtro *Prestador de servicios turísticos* en el modal de filtros (`prestador_turistico:si`).
- Requiere el SQL `database/2026-10-31_iva_cambios_temporales.sql`.

## Cupo de empleados activos por empresa

Cada empresa tiene un número máximo de **empleados activos**, según el plan que
contrató. Todas empiezan con **5**, tanto las que ya existían como las nuevas.

- **Cambiarlo**: abra la empresa y, en la pestaña General, escriba el número en
  **Empleados** (junto a *Usuarios*) y guarde. Solo lo cambia el superadministrador
  y cada cambio queda en la auditoría. Con **0**, la empresa no puede tener
  empleados activos.
- **Qué cuenta**: solo los empleados en estado *Activo*. Los inactivos y los
  eliminados no ocupan lugar. Cada establecimiento registrado como empresa tiene su
  propio cupo.
- **Qué se bloquea**: con el cupo lleno no se puede crear un empleado activo ni
  reactivar a uno inactivo, ni a mano ni con la carga desde Excel o el IESS.
- **Si ya tenía más que su cupo** (o se lo bajan): no se inactiva a nadie, sus
  empleados se pueden editar y siguen saliendo en los roles. Solo no puede agregar
  más hasta que se le suba el cupo o inactive a los que sobran.
- La migración desde el sistema anterior trae a todos los empleados, aunque pasen
  del cupo.

El cupo y la suscripción **no están enlazados**: si el cliente amplía su plan, hay
que cambiar el cupo aquí y el valor en su suscripción.

### Reporte de empresas que superan su cupo

1. Pulse el embudo del buscador y en **Cupo de empleados** elija *Excedido*.
2. Pulse **Aplicar**. La columna **Empleados** muestra *activos/permitidos* (en rojo,
   las excedidas); haga clic en el encabezado para ordenar por cantidad.
3. Para llevarlo a un archivo, pulse **Excel**: trae *Empleados activos*, *Máx.
   empleados* y *Empleados excedidos*.
4. Haga clic en cada empresa para ajustar su cupo.

Requiere el SQL `database/2026-12-28_empresas_max_empleados.sql`; sin él no se aplica
ningún límite.

## Desactivar una empresa cierra las sesiones de sus usuarios

Al poner una empresa **inactiva** (o eliminarla), los usuarios que estén trabajando
en ella salen del sistema solos **en un máximo de 5 minutos**, con el aviso *«La
empresa a la que pertenece su sesión fue desactivada. Contacte al administrador.»*
No hace falta esperar a que cierren el navegador. Al volver a entrar solo pueden
elegir empresas activas.

Los **superadministradores** no salen: pueden seguir entrando a una empresa
inactiva para revisarla o reactivarla.

## Permisos

Exclusivo de nivel 3 (superadministrador) para crear empresas y eliminar
establecimientos/empresas. Algunas consultas (listar usuarios, documentos,
establecimientos de una empresa) están disponibles desde nivel 2 solo para
las empresas que ese usuario tiene asignadas.

Un administrador (nivel 2) puede editar los datos generales de sus empresas, pero
**no** los del plan contratado: los cupos de **Usuarios** y **Empleados** se ven
bloqueados y la pestaña **Cobro y vigencia** (valor, estado de pago, vigencia y
suscripción) no aparece.

## Errores frecuentes

- **"El establecimiento matriz no puede ser eliminado"**: es intencional — el
  código `001`/tipo `Matriz` está protegido. Si necesita desactivarlo, use el
  estado Inactivo en vez de eliminarlo.
- **"No se puede eliminar: la empresa debe tener siempre al menos un
  establecimiento disponible"**: la empresa se quedaría sin ningún
  establecimiento activo. Cree o active otro antes de eliminar este.
- **"Ya tiene documentos emitidos"**: el establecimiento (o alguno de sus
  puntos de emisión) ya numeró comprobantes reales; no se puede perder esa
  numeración eliminándolo. Márquelo Inactivo en su lugar.
- **Cambié el código del establecimiento y no se actualizó en el módulo
  Empresa (autoservicio), pestaña Información General**: corregido desde la
  versión 1.5 — antes, ese campo (`empresas.establecimiento`, usado también
  en XML, clave de acceso, PDF y el navbar) no se resincronizaba al editar
  `empresa_establecimiento.codigo`. Si el problema persiste, es un dato
  desactualizado de antes del fix; edite el establecimiento una vez más
  (aunque sea el mismo valor) para forzar la resincronización.

## Historial de cambios

- **1.27** — El cupo de usuarios y los datos de *Cobro y vigencia* solo los puede cambiar el superadministrador.
- **1.26** — Nuevo **cupo de empleados activos** por empresa (5 por defecto): campo *Empleados* al crear y editar, columna y filtros en el listado, y columnas en el Excel para ver las empresas excedidas.
- **1.25** — Las empresas que se facturan a nombre de otra con **varias** suscripciones, sin
  elegir cuál es la suya, ya no cuentan como «con suscripción»: nueva opción **Por asignar** en
  el filtro *Suscripción del sistema* y línea **Suscripción por asignar** en el aviso de la
  barra superior.
- **1.24** — Al crear una empresa, primero se escribe el **establecimiento** y luego el RUC: la
  consulta al SRI llena el nombre comercial, la dirección, la provincia y la ciudad de **ese
  establecimiento** (antes, siempre los de la matriz) y muestra los establecimientos del RUC.

- **1.23** — Desactivar o eliminar una empresa **cierra en máximo 5 minutos** las sesiones de los usuarios que trabajan en ella (salvo superadministradores). Antes seguían trabajando hasta cerrar sesión.
- **1.22** — Nuevo interruptor **Prestador de servicios turísticos** (solo superadministrador): habilita el
  cambio temporal de IVA en Productos (8% en feriados). Filtro *Prestador de servicios turísticos*.
- **1.21** — Al crear una empresa, queda registrada automáticamente como cliente de su
  empresa controladora de suscripciones (sin duplicar si ya existe con ese RUC).
- **1.20** — Aviso en la barra superior (superadministrador, dentro de la empresa que vende el
  sistema) con las empresas activas sin controladora y sin suscripción; cada línea abre el
  listado ya filtrado.
- **1.19** — Los avisos de éxito (guardar, eliminar, enviar) son un mensaje rápido en la
  esquina superior derecha que se va solo; los errores y advertencias siguen en ventana.
- **1.18** — Se quita el botón **Sin suscripción** junto a Excel: las empresas sin
  suscripción se ven con el filtro *Suscripción del sistema → Sin suscripción*.
- **1.17** — Nuevo filtro **Controladora asignada** (Cobro y vigencia): *Sin controladora*,
  *Asignada* o *Hereda de otro establecimiento* (el campo está vacío pero otra empresa con el
  mismo RUC la tiene).
- **1.16** — Al guardar, los modales de crear y editar ya no se cierran ni recargan la página:
  avisan con SweetAlert y el listado se actualiza detrás. El modal de edición tiene en el pie
  los botones **Cerrar** y **Guardar cambios** (a la derecha); Guardar aplica a la pestaña
  abierta (General o Cobro y vigencia) y no aparece en las demás. Tras crear una empresa, el
  botón **Crear empresa** se oculta hasta volver a abrir el modal, para no duplicarla.
- **1.15** — Los mensajes tras guardar, eliminar o asignar usuarios ya no aparecen como franja
  sobre la lista: se muestran en una ventana SweetAlert (los de éxito se cierran solos).
- **1.14** — Botón **Sin suscripción** junto a Excel (contador de empresas activas sin
  suscripción del sistema; al hacer clic filtra el listado) y filtro *Suscripción del sistema*
  en el modal de filtros.
- **1.13** — Confirmaciones y mensajes con ventanas SweetAlert (eliminar empresa, establecimiento,
  documento o usuario; guardar; consultar RUC; enviar documentos legales) en lugar de las
  alertas del navegador y los avisos dentro del formulario. Un error de validación al guardar ya
  no se muestra como «Error de conexión».
- **1.12** — Se quita el interruptor «Esta empresa vende las suscripciones»: al crear una
  empresa, *Empresa que controla las suscripciones* viene con la misma de la última empresa
  creada. Se quita la etiqueta *Administradora* y su filtro del listado.
- **1.11** — Empresas por **regalía** (sin cobro de suscripción): interruptor, motivo y
  fecha hasta en *Cobro y vigencia*, etiqueta y filtro en el listado, auditoría en
  `log_sistema`. Al crear una empresa, *Empresa que controla las suscripciones* pasa a ser
  obligatoria.
- **1.10** — Al marcar «Esta empresa vende las suscripciones» ya no se borra ni se bloquea la
  empresa asignada en «Empresa que controla las suscripciones».
- **1.9** — La suscripción se busca en todos los establecimientos de la controladora (mismo
  RUC), no solo en el elegido: antes, una suscripción registrada en el establecimiento 002 no
  se encontraba si la controladora configurada era el 001.
- **1.8** — Empresa administradora de suscripciones: etiqueta **Administradora** en el
  listado; las empresas nuevas quedan controladas por la administradora aunque el campo se
  deje vacío; al marcar la administradora se vacía y bloquea su propia controladora; un
  vínculo a una controladora eliminada ya no deja a la empresa sin suscripción (se usa la
  administradora y se limpia al guardar). Aviso en el alta cuando no hay administradora marcada.
- **1.7** — El listado adopta el diseño estándar de los listados de módulo
  (como Proveedores): buscador de texto libre en todas las columnas, modal de
  **filtros** con chips, selector de **columnas** por usuario, orden de hasta
  **tres columnas** (Shift + clic) y exportación a **PDF** y **Excel** con los
  filtros y el orden de pantalla. Se agregaron las columnas **Teléfono** y
  **Correo**, y las columnas Usuarios y Documentos pasan a ser ordenables.
  Nueva sección «Buscar, filtrar y exportar el listado».
- **1.6** — La pestaña **Establecimientos** de la ficha de empresa (en este
  módulo) pasa a llamarse **Establecimiento** (singular), igual que en el
  módulo Empresa (autoservicio). Corregido además el sentido inverso del fix
  1.5: editar el campo **Establecimiento** desde la pestaña **General** de la
  misma ficha (columna `empresas.establecimiento`) ahora también actualiza el
  código del establecimiento Activo en la pestaña Establecimiento — antes solo
  se sincronizaba al revés. Si el nuevo código choca con el de otro
  establecimiento de la misma empresa, el guardado se rechaza con el mismo
  mensaje de error que ya usa la pestaña Establecimiento. La UI del modal
  también se refresca en vivo (sin recargar la página) al guardar desde
  cualquiera de las dos pestañas.

- **1.5** — Corregido: al editar el **código** de un establecimiento (o al
  activarlo) desde este módulo, el cambio no se reflejaba en la pestaña
  Información General del módulo Empresa (autoservicio), porque esa pestaña
  lee el campo `establecimiento` de la propia tabla `empresas` — separado de
  `empresa_establecimiento.codigo` — y no se resincronizaba. Ahora, cada vez
  que se guarda un establecimiento, el sistema actualiza `empresas.establecimiento`
  con el código del que quede Activo.

- **1.4** — El módulo Empresa (autoservicio) renombró su pestaña
  "Establecimientos" a "Establecimiento" (singular), ya que solo opera sobre
  el que está Activo. Se actualizaron las referencias a esa pestaña en este
  artículo. La pestaña propia de este módulo (Empresas del Sistema) no
  cambia de nombre.

- **1.3** — Aclarado: el módulo Empresa (autoservicio) no ofrece un selector
  entre varios establecimientos — solo ve y edita el que está Activo, con
  código, tipo y estado de solo lectura ahí. Cualquier otro dato/gestión de
  establecimientos queda exclusiva de este módulo.

- **1.2** — Aclarado: activar/desactivar un establecimiento es exclusivo de
  este módulo. El módulo Empresa (autoservicio) solo lo muestra de forma
  informativa (campo Estado de solo lectura), no lo puede cambiar.

- **1.1** — Nueva regla: **solo un establecimiento puede estar Activo por
  empresa a la vez**. Activar uno desactiva automáticamente los demás — este
  cambio es exclusivo de este módulo. El que está activo es siempre el que
  se muestra en el módulo Empresa (autoservicio), pestaña Establecimiento,
  donde el cliente puede consultarlo pero no cambiarlo.

- **1.0** — Primera versión del artículo: documenta la gestión de
  establecimientos, incluida la opción de **eliminar** un establecimiento
  (bloqueada para el matriz, si es el único, o si ya tiene documentos
  emitidos), con baja en cascada de sus puntos de emisión y secuenciales.
