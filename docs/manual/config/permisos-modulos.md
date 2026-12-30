---
titulo: Permisos de módulos
resumen: Cómo se asignan los accesos por submódulo y qué significa cada permiso.
categoria: Configuración
ruta_modulo: config/permisos-modulos
tipo: modulo
visibilidad: superadmin
requiere_permiso_modulo: no
etiquetas: permisos, accesos, roles, niveles, usuarios, modulos asignados, acceso total, buscar usuario, buscar por correo, buscar por cedula, identificacion, email, buscador, buscar empresa, ruc, razon social, nombre comercial, asignar empresa, empresa no asignada, crear usuario, invitacion, correo existente, pdf, imprimir, imprimir permisos, reporte de permisos, descargar permisos, acta de permisos, vendedores que puede ver, reporte de ventas por vendedor, supervisor de ventas, ver ventas de otros vendedores, jefe de ventas, pestañas que puede ver, ocultar pestañas, pestañas por usuario, pestañas del reporte de inventarios, no ve la pestaña, quitar pestaña a un usuario, vendedores que puede ver por reporte, ocultar vendedores a un usuario, limitar vendedores, coordinador de zona, ver solo algunos vendedores, acciones especiales, anular en el sri, permiso anular sri, casilla anular en el sri, ver la nomina, pestaña nomina, permiso para ver sueldos
version: 1.27
orden: 10
estado: activo
---

Esta pantalla define **qué puede hacer cada usuario en cada submódulo** del
sistema, empresa por empresa.

## Niveles de usuario

- **Nivel 3 — Superadministrador**: acceso total a todos los módulos, empresas y
  configuraciones. No necesita asignaciones.
- **Nivel 2 — Administrador**: accede a los módulos y configuraciones que el
  superadministrador le asigne.
- **Nivel 1 — Usuario**: accede solo a los módulos y empresas asignados.

Ningún usuario, salvo el nivel 3, puede ver información de empresas que no tenga
asignadas.

## Los cinco permisos

- **Ver**: consultar el listado del submódulo.
- **Crear**: registrar nuevos documentos.
- **Modificar**: editar los existentes.
- **Eliminar**: dar de baja (siempre de forma lógica).
- **Acceso total**: ver los registros de *toda la empresa*.

### Modificar y Eliminar de un administrador

Solo un **superadministrador** puede cambiar **Modificar** (columna *Actualizar*) y
**Eliminar** de un usuario administrador (nivel 2). Otro administrador ve esas dos
casillas bloqueadas, también en su propio usuario; sí puede cambiar Ver, Crear y Ver
Todo. Por lo mismo, un administrador no puede copiar permisos hacia otro administrador,
porque la copia reemplaza todos. Con los usuarios de nivel 1 nada cambia.

## Registros propios frente a acceso total

Es la distinción que más consultas genera. Si un usuario **no** tiene acceso
total, ve únicamente *los registros que él mismo creó*. Con acceso total ve los
de todos los usuarios de esa empresa.

Por eso un vendedor nuevo entra y ve el listado vacío: no es un error, todavía no
ha creado nada y no tiene acceso total.

## Cómo asignar permisos

1. **Busque el usuario.** El primer campo es un buscador: escriba parte del
   **nombre**, de la **cédula / identificación** (cédula, RUC o pasaporte) o del
   **correo** y elija de la lista. Puede combinar varias palabras (por ejemplo
   `maria gmail`): se muestran los usuarios que contengan todas ellas en
   cualquiera de esos datos. Cada opción muestra el correo debajo del nombre.
   Arranca vacío (antes mostraba su propio nombre, lo que hacía pensar que no se
   podía cambiar). Si el usuario no
   aparece entre los primeros de la lista, siga escribiendo: al teclear dos o más
   letras se consulta el resto de usuarios.
2. Elija la empresa en el segundo campo de la **misma fila** (también es un
   buscador; se habilita en cuanto hay un usuario elegido y carga sus empresas
   solo). Se puede escribir parte del **nombre comercial**, de la **razón
   social** o del **RUC**; cada opción muestra el nombre comercial con el RUC y,
   debajo, la razón social cuando es distinta. Al elegir o cambiar el usuario,
   se preselecciona su **primera empresa asignada** (se puede cambiar por otra).
   Al cambiar el usuario o la empresa, la lista de módulos y las tarjetas de
   abajo se ocultan hasta pulsar **Mostrar módulos**.
   - Para el **superadministrador** el desplegable muestra primero las empresas
     que el usuario **ya tiene asignadas**, en negrita, con el check verde y la
     marca **Asignada**; debajo, atenuadas y con la marca **No asignada**, el
     resto de empresas del sistema (se le asignan al guardar los permisos).
     La marca también queda visible en el campo una vez elegida la empresa.
3. Pulse **Mostrar módulos**. El botón **Limpiar** vacía la selección y vuelve
   a empezar.
4. Marque los permisos submódulo por submódulo.
5. Guarde. El cambio se aplica en la siguiente pantalla que abra el usuario.

## Vendedores que puede ver (Reporte de Ventas por Vendedor)

Al mostrar los módulos de un usuario de **nivel 1**, debajo de la tabla de
permisos aparece la tarjeta **Vendedores que puede ver**. Sirve para que un
asesor (por ejemplo, un supervisor) consulte en el *Reporte de Ventas por
Vendedor* las ventas de otros vendedores concretos, sin darle *Ver Todo*, que le
abriría las de todos.

- Lista los vendedores de la empresa elegida. Marque los que podrá ver; cada
  casilla se guarda al instante.
- Su propio vendedor aparece marcado y bloqueado: ese lo ve siempre.
- Si tiene *Ver Todo* en el submódulo *Reporte de Ventas por Vendedor*, ve a
  todos sin importar esta lista.
- No aparece para usuarios de nivel 2 o 3: ya ven a todos los vendedores.
- Solo afecta a ese reporte. Cada cambio queda en `log_sistema`.
- Requiere haber ejecutado `database/usuarios_vendedores_visibles.sql`; si no,
  la tarjeta lo avisa.

## Pestañas que puede ver (pestañas de un módulo por usuario)

Debajo de la tarjeta anterior, también solo para usuarios de **nivel 1**,
aparece una tarjeta **Pestañas que puede ver** por cada módulo que admite esta
configuración: **Reporte de Inventarios** (Existencias, Movimientos,
Valorización, Consignaciones y Auditoría), **Proyectos** (Documentos y Avance) y
**Centros de costo** (Documentos y Resumen) y **Reporte de Ventas** (Rentabilidad
(costo y utilidad): las vistas de rentabilidad de *Agrupar por*, que muestran el
costo de los productos) y **Pronósticos** (Ventas, Temporadas, Productos, Clientes, Precios de venta, Compras, Precios de compra y *Ganancia
estimada*, que muestra el margen y los productos sin costo) y **Seguimiento a clientes** (Llamadas, Pendientes y Referidos). Sirve para que un usuario entre al
reporte pero vea solo las pestañas que le corresponden: por ejemplo, un bodeguero
con Existencias y Movimientos, sin Valorización ni Auditoría.

- **Sin configurar nada, el usuario ve todas las pestañas.** Desmarque las que
  no debe ver; cada casilla se guarda al instante.
- Para entrar al reporte sigue necesitando el permiso de **Ver** sobre ese
  submódulo, en la tabla de permisos de arriba. Esta tarjeta solo decide qué
  pestañas aparecen dentro.
- Una pestaña oculta no se puede abrir escribiendo la dirección a mano: sus
  datos, su PDF y su Excel responden *No tiene permiso para esta acción*.
- No aparece para usuarios de nivel 2 o 3: ven todas las pestañas siempre.
- La configuración es por **usuario y empresa**: lo que se oculta en una empresa
  no afecta a las demás.
- Cada cambio queda en `log_sistema` (tabla `usuarios_pestanas_ocultas`).
- Requiere haber ejecutado `database/2026-10-06_usuarios_pestanas_ocultas.sql`;
  si no, la tarjeta lo avisa y, mientras tanto, todos ven todas las pestañas.

Cuando otro módulo con pestañas se sume a esta configuración, su tarjeta
aparecerá aquí sola, con el mismo funcionamiento.

## Acciones especiales (Anular en el SRI)

Para usuarios de **nivel 1** (y para administradores, si quien entra es un
**superadministrador**), las tarjetas **Acciones especiales —
Factura de venta**, **Liquidación de compra**, **Notas de crédito**, **Retenciones de compras** y **Factura de reembolso** tienen la casilla
**Anular en el SRI**. Marcada, el usuario puede usar el botón **Anular** de ese módulo
para anular documentos autorizados **en el SRI y en el sistema**
(ver la guía *Anular en el SRI desde el sistema*).

- **Sin marcarla, el usuario de nivel 1 no anula en el SRI**, aunque tenga permiso de
  Modificar. Puede seguir anulando lo que no va al SRI (borradores, ambiente de
  pruebas, facturas ya anuladas en el portal).
- Igual necesita el permiso **Modificar** del submódulo en la tabla de arriba.
- **Administradores (nivel 2)**: la casilla sale **marcada**; con Modificar ya pueden.
  Solo un **superadministrador** ve la tarjeta de un administrador y puede desmarcarla
  para quitarle el permiso en esa empresa, o volver a marcarla. Un administrador no puede
  quitárselo ni devolvérselo a otro, ni a sí mismo.
- Un administrador **sin** la casilla tampoco puede dársela a un usuario de nivel 1 en esa
  empresa y módulo (sí puede quitársela). Los que ya la tenían la conservan hasta que
  alguien se la desmarque.
- **Superadministradores (nivel 3)**: pueden siempre; no se les puede quitar.
- Es por **usuario y empresa**, se guarda al instante y queda en `log_sistema`
  (tabla `usuarios_acciones_permitidas`).
- Requiere `database/2026-12-21_usuarios_acciones_permitidas.sql`; si no se ejecutó,
  la tarjeta lo avisa.

### Ver la pestaña Nómina de Pronósticos

La tarjeta **Acciones especiales — Pronósticos** tiene la casilla **Ver la pestaña
Nómina**: el costo del personal cada mes, solo en totales. Sigue las mismas reglas:
el usuario de nivel 1 **no la ve hasta que se la marquen** y el administrador la ve
salvo que un superadministrador se la quite. En vez de *Modificar*, el usuario de
nivel 1 necesita **acceso total** en Pronósticos.

Por eso Nómina no aparece en la tarjeta **Pestañas que puede ver**.

## Vendedores que puede ver por módulo (Reporte de Ventas)

También solo para usuarios de **nivel 1**, aparece una tarjeta **Vendedores que
puede ver** por cada módulo que admite limitar los vendedores. Hoy son tres:
**Reporte de Ventas**, **Cuentas por Cobrar** y **Pronósticos**, cada uno con su propia lista.
Sirve para que un usuario que ve toda la empresa en ese módulo vea únicamente
los documentos de ciertos vendedores: por ejemplo, un coordinador de zona con
los asesores de su zona.

- **Sin configurar nada, el usuario ve las ventas de todos los vendedores.**
  Desmarque los que no debe ver; cada casilla se guarda al instante.
- En el módulo, los documentos de los vendedores desmarcados desaparecen de la
  tabla, de las tarjetas de totales, de todas las agrupaciones y vistas, del
  PDF y del Excel (y, en el Reporte de Ventas, del resumen de la app móvil). En
  Cuentas por Cobrar tampoco se puede cobrar, ver el historial ni notificar un
  documento de un vendedor desmarcado. El selector *Vendedor* solo ofrece los
  marcados (si queda uno solo, el filtro se fija en él).
- Lo que no lleva vendedor cuenta por el vendedor asignado al cliente: un
  documento sin vendedor de un cliente de un vendedor desmarcado tampoco se ve.
- Aplica al usuario con **Ver Todo** en el submódulo *Reporte de Ventas*. Un
  usuario sin *Ver Todo* ya ve solo lo de su propio vendedor (ver *Quién ve
  qué* en el manual del reporte), y esta tarjeta no le cambia nada.
- Siempre debe quedar al menos un vendedor marcado: si el usuario no debe ver
  el reporte, quítele el permiso de **Ver**.
- No es lo mismo que la tarjeta *Vendedores que puede ver — Reporte de Ventas
  por Vendedor* de más arriba: aquella **suma** vendedores a un usuario que ve
  solo lo suyo; esta **quita** vendedores a uno que ve todo.
- No aparece para usuarios de nivel 2 o 3: ven a todos siempre. La
  configuración es por usuario y empresa. Cada cambio queda en `log_sistema`
  (tabla `usuarios_vendedores_ocultos`).
- Requiere haber ejecutado `database/2026-10-06_usuarios_vendedores_ocultos.sql`;
  si no, la tarjeta lo avisa y, mientras tanto, todos ven a todos.

## Qué alcance tiene cada quien al buscar

El buscador de usuarios y el de empresas no muestran lo mismo según quién entre:

- **Superadministrador (nivel 3)**: busca entre **todos los usuarios activos del
  sistema** y entre **todas las empresas activas**, estén o no asignadas a ese
  usuario. En el desplegable de empresas se separan en dos grupos: *Empresas
  asignadas al usuario* y *Otras empresas del sistema*.
- **Administrador (nivel 2)**: solo las empresas que él mismo tiene asignadas y
  solo los usuarios de esas empresas. **Nunca ve superadministradores.** De esos
  usuarios administra únicamente los módulos que él tiene asignados en cada
  empresa: lo que el administrador no tiene, no aparece en la lista y no lo puede
  entregar.

En ningún caso se listan usuarios inactivos ni eliminados.

## Asignar una empresa desde esta pantalla

Cuando el superadministrador elige una empresa que el usuario todavía **no**
tiene asignada, la pantalla lo advierte y ofrece dos caminos, ambos válidos:

- **Asignar empresa ahora**: el botón del aviso crea la asignación de inmediato.
- **Marcar permisos y guardar**: la asignación se crea sola al guardar el primer
  permiso. No hace falta salir a *Asignar empresas*.

Esto importa porque el permiso y la asignación son cosas distintas: sin la
asignación de empresa, un usuario de nivel 1 o 2 no puede entrar a la empresa
aunque tenga permisos guardados en ella. Un superadministrador no necesita
asignación: siempre ve todas las empresas.

La asignación creada aquí queda registrada en el log del sistema, igual que si se
hubiera hecho desde *Asignar empresas*.

## Crear un usuario desde esta pantalla

El botón **Crear usuario** pide solo dos cosas: el **correo** y la **empresa**
que se le asignará (un buscador, igual que los demás). El administrador solo ve
ahí sus propias empresas; el superadministrador, cualquier empresa activa.

Qué pasa según el correo:

- **Correo nuevo**: se crea el usuario y se le envía la invitación para que
  complete su registro y defina su contraseña. El nombre no se pide aquí: queda
  uno provisional tomado del correo y la persona escribe el suyo al registrarse.
- **Correo que ya existe en el sistema**: **no** se crea otro usuario ni se le
  reenvía ninguna invitación. Solo se le asigna la empresa y la pantalla lo avisa
  ("el usuario ya existe y fue asignado a la empresa").

En ambos casos, al aceptar el mensaje la pantalla entra directamente a los
permisos de ese usuario en esa empresa, que es el paso que sigue.

El cupo de usuarios se valida contra la **empresa elegida en el modal**, no
contra la empresa en la que esté trabajando: un administrador puede tener una
empresa llena y otra con espacio.

## Imprimir los módulos asignados (PDF)

El botón **PDF** de la barra del listado descarga los permisos del usuario que
está en pantalla, en la empresa seleccionada. Sirve para dejar constancia de qué
se le entregó a cada persona: firmarlo, adjuntarlo a un expediente o revisarlo
sin entrar al sistema.

Qué trae el documento:

- Empresa y RUC, nombre y cédula del usuario, su nivel y la fecha de generación.
- La lista **agrupada por módulo**, con una **X** en cada permiso concedido
  (Ver, Crear, Actualizar, Eliminar y Ver Todo) y un guion donde no lo hay.
- Al pie, el recordatorio de qué significa *Ver Todo*.

Dos detalles a tener en cuenta:

- **Solo se imprime lo asignado.** Los submódulos sin ninguna casilla marcada no
  aparecen; el PDF es la lista de lo que el usuario puede hacer, no el catálogo
  completo del sistema.
- **Se imprime lo mismo que usted ve.** Un administrador obtiene solo los
  submódulos que él administra, igual que en la pantalla. Si necesita el detalle
  completo de un usuario, debe generarlo un superadministrador.

Para un usuario de nivel 3 el PDF indica que es superadministrador y que accede
a todo el sistema sin necesidad de asignación.

## Por qué un módulo manda al tablero

Cuando un usuario entra a un módulo y el sistema lo devuelve al tablero, es
porque no tiene el permiso **VER** de ese submódulo en la empresa activa. Revise
en este orden:

1. **El permiso está marcado para esa empresa.** Los permisos son por empresa: un
   usuario puede tener Movimientos de Inventario en una empresa y no en otra.
   Cambie la empresa en el selector de esta pantalla y confírmelo.
2. **Está marcado VER, no solo Crear o Modificar.** Sin VER no se abre el módulo.
   Desde esta versión el menú tampoco muestra los submódulos sin VER, así que un
   enlace que ya no aparece suele ser esto.
3. **El submódulo está activo** en el menú (los desactivados ya no se muestran).
4. **La ruta del submódulo coincide** con la del módulo (por ejemplo
   `modulos/inventario`). Si está mal escrita, el sistema no puede relacionar el
   permiso con el módulo.

El usuario debe recargar la pantalla después de que le asignen el permiso: el
cambio se aplica en la siguiente página que abra.

## Historial de cambios

- **1.27** (30-12-2026) — **Seguimiento a clientes** se suma a las tarjetas **Pestañas que puede ver**.
- **1.26** (24-12-2026) — En **Pronósticos**, la pestaña **Precios** ahora se llama **Precios de venta**.
- **1.25** (24-12-2026) — Nueva tarjeta **Acciones especiales — Pronósticos** con la casilla **Ver la pestaña Nómina**.
- **1.24** (24-12-2026) — **Pronósticos** agrega las pestañas **Compras** y **Precios de compra**. Ocultar *Ganancia estimada* también esconde Precios de compra, porque muestra lo que se paga a los proveedores.
- **1.23** (24-12-2026) — **Pronósticos** agrega la pestaña **Precios**. Ocultar *Ganancia estimada* también esconde ahí el costo y el margen.
- **1.22** (24-12-2026) — **Pronósticos** agrega la pestaña **Clientes** a **Pestañas que puede ver**.
- **1.21** (24-12-2026) — **Pronósticos** agrega la pestaña **Productos** a **Pestañas que puede ver**.
- **1.20** (24-12-2026) — **Pronósticos** se suma a las tarjetas **Pestañas que puede ver** (Ventas, Temporadas y Ganancia estimada) y **Vendedores que puede ver**.
- **1.19** (24-12-2026) — En *Copiar permisos a otro usuario* y *Copiar desde otra empresa* vuelve a funcionar el buscador, y la confirmación muestra el nombre del usuario o de la empresa en lugar de su número interno.
- **1.18** (22-12-2026) — **Modificar** y **Eliminar** de un administrador solo los cambia un superadministrador; tampoco se pueden copiar permisos hacia un administrador si quien copia no lo es.
- **1.17** (22-12-2026) — Un superadministrador puede quitarle a un administrador (nivel 2) la acción especial **Anular en el SRI**, por empresa y módulo. Entre administradores no se puede cambiar, y quien no la tiene no puede dársela a otros.
- **1.16** (21-12-2026) — La tarjeta **Acciones especiales** incluye **Notas de crédito**, **Retenciones de compras** y **Factura de reembolso** (casilla *Anular en el SRI*).
- **1.15** (21-12-2026) — La tarjeta **Acciones especiales** incluye **Liquidación de compra** (casilla *Anular en el SRI*).
- **1.14** (21-12-2026) — Nueva tarjeta **Acciones especiales** (usuarios de nivel 1) con la casilla **Anular en el SRI** de Facturas de Venta.
- **1.13** (20-11-2026) — Nueva tarjeta **Pestañas que puede ver — Reporte de Ventas** con la casilla **Rentabilidad (costo y utilidad)**: al desmarcarla, el usuario deja de ver las agrupaciones de rentabilidad (costo, utilidad y margen) del Reporte de Ventas.
- **1.12** — Las tarjetas **Pestañas que puede ver** incluyen **Proyectos** (Documentos, Avance) y **Centros de costo** (Documentos, Resumen).
- **1.11** — Nuevas tarjetas **Vendedores que puede ver — Reporte de Ventas** y
  **— Cuentas por Cobrar** (usuarios de nivel 1): el administrador desmarca los
  vendedores cuyos documentos el usuario no debe ver en ese módulo; sin
  configurar nada, ve a todos.
- **1.10** — Nueva tarjeta **Pestañas que puede ver** (usuarios de nivel 1): una
  por cada módulo con pestañas configurables, hoy el *Reporte de Inventarios*.
  El administrador desmarca las pestañas que el usuario no debe ver; sin
  configurar nada, las ve todas. Además, al cambiar el usuario o la empresa en
  los selectores, la lista de módulos y las tarjetas de abajo se ocultan hasta
  pulsar **Mostrar módulos**, para no confundirlas con la selección anterior.
- **1.9** — Selector rediseñado: **usuario y empresa en la misma fila** (ya no
  hay paso «Seleccionar empresa»; elegir el usuario carga sus empresas), la
  pantalla usa **todo el ancho**, el botón **Mostrar módulos** es compacto y, para
  el superadministrador, el desplegable de empresas **distingue con claridad** las
  que el usuario ya tiene asignadas (negrita, check verde y marca «Asignada») de
  las demás (atenuadas, marca «No asignada»). Nuevo botón **Limpiar**.
- **1.8** — Nueva tarjeta **Vendedores que puede ver** (usuarios de nivel 1): el
  administrador elige qué vendedores, además del suyo, puede consultar el usuario
  en el *Reporte de Ventas por Vendedor*.
- **1.7** — El buscador de usuario (selección principal y *Copiar permisos a
  otro usuario*) busca también por **correo**, además de nombre y cédula /
  identificación, y acepta varias palabras combinadas. Cada opción muestra el
  correo del usuario debajo del nombre.
- **1.6** — Nuevo botón **PDF**: descarga los módulos y submódulos asignados al
  usuario en la empresa seleccionada, agrupados por módulo y con el detalle de
  cada permiso. Incluye los datos del usuario y de la empresa para poder
  archivarlo o firmarlo.
- **1.5** — Los buscadores de empresa de esta pantalla (selección principal,
  *Copiar desde otra empresa*, *Copiar permisos a otro usuario* y *Crear usuario*)
  buscan por **nombre comercial, razón social y RUC**. Antes la razón social no se
  tenía en cuenta y una empresa cuyo nombre comercial no coincide con su razón
  social no se encontraba. Cada opción muestra ahora la razón social debajo del
  nombre comercial.
- **1.4** — El modal **Crear usuario** pide solo correo y empresa (buscador), con
  el alcance de cada nivel: el administrador solo puede asignar sus empresas. Si el
  correo ya está registrado no se reenvía la invitación: se asigna la empresa y se
  avisa que el usuario ya existía. Al terminar se entra directo a los permisos de
  ese usuario. El cupo de usuarios se valida contra la empresa elegida y no contra
  la empresa activa. Los usuarios inactivos o eliminados dejaron de aparecer en el
  buscador.
- **1.3** — El superadministrador busca ahora entre todos los usuarios activos y
  todas las empresas activas del sistema, no solo las empresas ya asignadas al
  usuario. Las empresas sin asignar aparecen en un grupo aparte del desplegable y
  se pueden asignar desde la misma pantalla (botón del aviso) o automáticamente al
  guardar el primer permiso. Antes, un usuario sin empresas asignadas dejaba la
  pantalla sin salida.
- **1.2** — El campo de usuario ahora se comporta como buscador: empieza vacío,
  con la indicación de escribir nombre o cédula, y busca también en el servidor
  cuando el usuario no está en la lista precargada. Antes aparecía seleccionado el
  usuario en sesión y daba la impresión de que no se podía buscar.
- **1.1** — El menú deja de mostrar submódulos sin permiso VER o desactivados
  (antes aparecían y al abrirlos devolvían al tablero). El permiso se relaciona
  con el módulo por su ruta registrada en el menú, no por un número fijo, así que
  ya no depende de que los identificadores coincidan entre instalaciones. Se
  amplió el apartado "Por qué un módulo manda al tablero".
- **1.0** — Versión inicial.
