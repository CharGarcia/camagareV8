---
titulo: Carga de Empleados
resumen: Cree y actualice empleados de una vez desde el rol de empleados del IESS o desde la plantilla de Excel.
categoria: Nómina
ruta_modulo: modulos/carga-empleados
tipo: modulo
visibilidad: todos
etiquetas: fecha de ingreso, fecha de ingreso por empleado, region por empleado, empleados sin periodo, importar en empleados, carga de empleados, importar empleados, subir empleados, carga masiva, empleados desde el iess, archivo del iess, rol de empleados iess, consulta rol empleados, ConsultaRolEmpleados, iessXls, planilla iess, afiliados, afiliados activos, codigo sectorial, actividad sectorial, relacion de trabajo, jornada parcial, codigo del trabajo, plantilla de empleados, excel de empleados, migrar empleados, actualizar sueldos, comparar con el iess, aviso de entrada
version: 1.2
orden: 11
estado: activo
---

Este módulo sirve para registrar a muchos empleados de una sola vez. Acepta dos
archivos: el **rol de empleados que descarga del portal del IESS**, tal como sale,
y la **plantilla de Excel** de empleados. Las cédulas que no existen en el sistema
se **crean**. En las que ya existen, el sistema le muestra qué datos son
distintos y usted elige qué empleados actualizar. Nada se guarda hasta que usted
lo confirma, y desde aquí no se elimina ningún empleado.

Es **la misma carga** que abre el botón **Importar** del módulo **Empleados**:
desde cualquiera de los dos lados se ve la misma pantalla y se guarda igual.
Use la que tenga a mano (cada una respeta los permisos de su módulo). La entidad
*Empleados* del **Importador desde Excel** (Configuración) también guarda con
esta carga, aunque allí solo crea y sin pantalla de revisión; su plantilla se
puede subir aquí.

## Qué es y para qué sirve

- **Arrancar con la nómina completa**: en vez de crear empleado por empleado,
  suba el archivo del IESS y quedan todos registrados con su cargo, código
  sectorial, relación de trabajo y sueldo.
- **Comparar el sistema con el IESS**: vuelva a subir el archivo cuando quiera.
  El sistema le dice quién tiene un sueldo o cargo distinto al del IESS y qué
  empleados activos del sistema no aparecen en el IESS.
- **Completar datos con la plantilla**: correo, teléfono, banco, cuenta y demás
  datos que el IESS no entrega.

Los datos personales que tampoco están en la plantilla (dirección completa,
contacto de emergencia, cargas familiares en detalle) se completan en la ficha de
cada empleado, en el módulo **Empleados**.

## Requisitos previos

- Permiso **Crear** para dar de alta empleados nuevos y permiso **Modificar** para
  actualizar los que ya existen. Con uno solo de los dos, las filas del otro tipo
  salen con error y no se pueden marcar.
- Para el archivo del IESS: su usuario de empleador en el portal del IESS.

## Cómo se usa

1. Consiga el archivo:
   - **Desde el IESS**: en el portal del empleador, consulte el **rol de
     empleados** y descárguelo en Excel (normalmente se llama `iessXls.xls`). No
     cambie sus columnas; solo **agréguele al final dos columnas**:
     **FECHA INGRESO** y **REGION** (ver *Fecha de ingreso y región de cada
     empleado*).
   - **Con la plantilla**: pulse **Descargar plantilla**, llene una fila por
     empleado (la hoja *Referencia* explica cada columna) y guárdela. La fecha de
     ingreso y la región van junto al nombre.
2. Arrastre el archivo al recuadro (o haga clic para buscarlo) y pulse **Revisar
   archivo**.
3. Revise el resultado. Cada fila sale como:
   - **Nuevo**: no existe en el sistema; se creará. Sale **marcada**.
   - **Diferencias**: ya existe y algún dato es distinto. Se muestra el valor
     actual tachado en rojo y el nuevo en verde. Sale **sin marcar**: márquela si
     quiere actualizarla.
   - **Sin cambios**: ya existe y todo coincide.
   - **Error**: no se puede procesar; se explica el motivo.
4. Revise la **fecha de ingreso** y la **región** de cada empleado nuevo (vienen
   del archivo; puede corregirlas en las columnas *Fecha ingreso* y *Región*). Las fechas vacías se ven en amarillo; con
   el selector de la derecha, **Sin fecha de ingreso**, ve solo esas filas.
5. Use **Marcar nuevos**, **Marcar actualizaciones** o **Desmarcar todo**, y el
   selector de la derecha para ver solo un tipo de fila.
6. Pulse **Aplicar marcados** y confirme.

## Qué se toma del archivo del IESS

| Columna del IESS | Dato del empleado |
|---|---|
| Cédula | Identificación. Se conserva el 0 inicial |
| Nombre | Nombres y apellidos, tal como los tiene el IESS (apellidos primero) |
| Actividad | Cargo |
| Actividad Sectorial | Código sectorial IESS |
| Relación de Trabajo | Relación de trabajo IESS (p. ej. *06-Código del Trabajo* o *16-Jornada parcial*) |
| Sueldo | Sueldo base |
| % Aportación | Solo se revisa: si no es el porcentaje normal, se muestra un aviso |

Las demás columnas (forma de pago, cesantía, sueldo extra, días, total) son de la
planilla del mes y no se guardan en la ficha. La fila **Total Rol** se ignora.

A los empleados **nuevos** del IESS se les pone: aporta al IESS, décimos
acumulados, fondos de reserva *no se paga* (lo normal el primer año) y los
porcentajes de aporte vigentes. Revise esas opciones en la ficha si alguno es
distinto. El **sexo** queda vacío porque el IESS no lo entrega.

## Fecha de ingreso y región de cada empleado

La **fecha de ingreso** es el día en que la persona empezó a trabajar en la
empresa (normalmente la del aviso de entrada al IESS). Con ella se crea su
**periodo laboral**, del que dependen el rol de pago, los décimos, los fondos de
reserva, las vacaciones y las utilidades. La **región** (Costa, Sierra, Oriente,
Insular) define las fechas del décimo cuarto.

Las dos vienen **en el archivo, una por empleado**:

- **Plantilla**: columnas **FECHA_INGRESO** y **REGION**, justo después del nombre
  y resaltadas en amarillo. Las columnas se leen por su título, así que las
  plantillas descargadas antes (con esas dos columnas al final) siguen sirviendo.
- **Archivo del IESS**: el IESS no las trae; agréguelas usted al final, con los
  títulos **FECHA INGRESO** y **REGION** en la misma fila de títulos (la de
  *Cédula*, *Nombre*…).
- La fecha puede escribirse como 15/03/2024, 2024-03-15 o como fecha de Excel.
  La región: *costa*, *sierra*, *oriente* o *insular*.
- Una fecha o una región mal escrita deja esa fila en **Error**, con el valor
  que no se entendió.
- Si la región está vacía se propone la que más usan sus empleados.
- En la revisión puede corregir la fecha y la región de cada fila antes de
  aplicar.
- Si la columna REGION trae una región distinta a la de un empleado que ya
  existe, sale como diferencia para que decida si la actualiza.
- Un empleado nuevo **sin fecha** se crea sin periodo laboral y no entra en
  roles, décimos ni vacaciones hasta que se la ponga. Al confirmar se le avisa
  cuántos quedarían así.
- Si un empleado **ya existe pero no tiene periodo laboral** (por ejemplo, se
  creó sin fecha en una carga anterior), al volver a subir el archivo su fila
  muestra la fecha para escribirla: al escribirla se marca y, al aplicar, se le
  registra el periodo.
- A los empleados que ya tienen periodo, la carga **no les cambia** ni la fecha
  ni los periodos.

## Reglas de negocio

- **Solo cambia lo que se muestra.** En una actualización se cambian únicamente
  los datos que aparecen como diferencia; el resto de la ficha queda igual.
- **Una celda vacía no borra nada.** Si en el archivo un dato viene vacío, se
  conserva el que ya tiene la ficha.
- **Roles abiertos.** Si un empleado actualizado tiene roles de pago generados y
  sin pagar, se regeneran con los datos nuevos (igual que al guardar la ficha). Al
  terminar se listan los roles regenerados.
- **Empleados inactivos.** Si el IESS reporta a alguien que en el sistema está
  inactivo, se avisa en su fila. No se reactiva solo: si volvió a trabajar,
  regístrele un periodo nuevo en la ficha.
- **Cupo de empleados activos.** Se crean empleados hasta llenar el cupo del plan de la
  empresa, en el orden del archivo; los que no alcanzan se informan al final y no se
  guardan. Si marca más nuevos de los que caben, un aviso amarillo le dice cuántos se
  crearán **antes** de aplicar, para que desmarque los que no quiera.
- **Activos que no están en el IESS.** Al final del resultado se listan los
  empleados activos del sistema que no aparecen en el archivo del IESS: puede que
  ya no trabajen o que les falte el aviso de entrada. No se cambian desde aquí.
- **Cédulas.** Se valida el dígito verificador. Una cédula repetida en el archivo
  se procesa solo la primera vez.
- **Fila de ejemplo.** La fila de ejemplo de la plantilla (JUAN PEREZ) nunca se
  carga.
- **Un empleado a la vez.** Cada empleado se guarda por separado: si uno falla, los
  demás se guardan igual y el que falló se informa al final.
- Toda carga queda registrada en la auditoría del sistema, y cada empleado creado
  o modificado queda en su historial (pestaña *Información* de la ficha).

## Permisos

- **Ver**: entrar al módulo y descargar la plantilla.
- **Crear**: dar de alta empleados nuevos.
- **Modificar**: actualizar empleados que ya existen.
- **Acceso total**: sin él, solo se comparan y modifican los empleados que usted
  registró. Una cédula que pertenece a un empleado registrado por otro usuario sale
  con error.

## Integraciones con otros módulos

- **Empleados**: los empleados creados o actualizados aparecen allí al momento. El
  botón **Importar** de Empleados abre esta misma carga. La *Relación de trabajo
  IESS* se ve y se edita en la pestaña *Puesto* de la ficha.
- **Roles de Pago**: usan el sueldo, la región y el periodo laboral de la ficha.

## Errores frecuentes

- **"No se reconoce el archivo"**: suba el rol de empleados del IESS sin
  modificarlo, o la plantilla de este módulo sin cambiar sus encabezados.
- **"La cédula no es válida (dígito verificador)"**: revise el número en el
  archivo.
- **"Ya existe en la empresa un empleado con esta identificación registrado por
  otro usuario"**: no tiene acceso total y ese empleado lo creó otra persona.
  Pida que lo actualice alguien con acceso total.
- **Los nuevos no aparecen en el rol de pago**: les falta la fecha de ingreso.
  Póngala en la pestaña *Periodos* de la ficha, o vuelva a subir el archivo y
  escríbala en su fila.
- **"La fecha de ingreso no es válida"** o **"La región no es válida"** al
  aplicar: corrija ese empleado en la revisión; los demás se guardaron.
- **"La carga ya se aplicó, expiró o no existe"**: pasaron más de dos horas desde
  que revisó el archivo o ya pulsó Aplicar. Vuelva a subirlo: los que ya se crearon
  saldrán como *Sin cambios*.

## Historial de cambios

- **1.2** — Aviso, antes de aplicar, de cuántos empleados nuevos caben en el cupo.
- **1.1** — La carga respeta el cupo de empleados activos de la empresa.
- **1.0** — Versión inicial: carga desde el rol de empleados del IESS y desde la
  plantilla, con comparación de diferencias, selección, fecha de ingreso y región
  por empleado, leídas de las columnas FECHA INGRESO y REGION del archivo. Es la misma carga que el botón Importar del módulo Empleados y la
  entidad Empleados del Importador desde Excel (cuya plantilla también acepta).
