---
titulo: Conciliación de Tarjetas
resumen: Cruza el estado de cuenta de Payphone, Nuvei o el datáfono contra los cobros con tarjeta ya registrados.
categoria: Tesorería
ruta_modulo: modulos/conciliacion-tarjetas
tipo: modulo
visibilidad: todos
etiquetas: conciliar tarjetas, cobros individuales en el banco, cobro por cobro, voucher por voucher, recaps diners, interdin, visa, mastercard, discover, asiento no generado, asiento pendiente, contabilizar conciliacion, payphone, nuvei, datafono, tarjeta de credito, liquidacion, comision de tarjeta, deposito de tarjeta, retenciones tarjeta, cuadrar tarjetas, cobros por depositar, asiento del deposito, imprimir, impresora, pago con dos tarjetas, cruce parcial, pago parcial, cobro dividido, otras tarjetas, emisores distintos, saldo del cobro
version: 2.7
orden: 66
estado: activo
---

Cuando un cliente paga con tarjeta, el sistema da la factura por cobrada en ese
mismo momento. Pero el dinero no llega ese día: la procesadora lo deposita días
después y descontando su comisión y las retenciones. Este módulo cierra ese
ciclo.

## Qué es y para qué sirve

Cruza el **estado de cuenta que emite la procesadora** contra los **cobros con
tarjeta que ya están registrados** en el sistema. Del cruce salen tres
respuestas:

- **Cobros confirmados**: la procesadora sí depositó ese dinero.
- **Cobros sin depositar**: siguen pendientes. O aún no los liquidan, o ese
  cobro nunca ocurrió aunque la factura figure pagada.
- **Depósitos sin documento**: entró dinero que no corresponde a ningún cobro
  registrado. Aquí solo se reporta; el documento se registra en su módulo.

Al cerrar, usted elige **a qué forma de cobro entró el dinero** (normalmente un
banco) y, si la empresa lleva contabilidad, se genera el asiento del depósito.

No se confunda con **Conciliación de Cobros**: ese módulo lee el estado de
cuenta del banco y *genera* ingresos contra facturas pendientes. Aquí los
ingresos ya existen y lo que se determina es cuáles se depositaron de verdad.

## Requisitos previos

- Tener al menos una forma de cobro de tipo **Payphone**, **Nuvei** o
  **Tarjeta** en *Formas de Cobro/Pago*. El módulo trabaja con esas y solo con
  esas: son las que cobran hoy y depositan después. Los selectores
  **Procesadora** y **Depositado en** solo muestran las formas **activas** allí;
  una conciliación ya creada con una forma que después se desactivó se sigue
  pudiendo abrir y trabajar (la forma aparece marcada como *inactiva*).
- Un **perfil de lectura** para el archivo de su procesadora, si va a cargar el
  estado de cuenta. Los perfiles son un catálogo del sistema que administra el
  **superadministrador** en *Configuración → Perfiles de lectura de tarjetas*
  (ver `config/conciliacion-tarjetas-perfiles`). Si el suyo no está, pídale que
  lo cree.
- **Solo si lleva contabilidad**: la forma de cobro de la tarjeta debe apuntar a
  una **cuenta puente** (por ejemplo "Tarjetas de crédito por liquidar"), no a
  la cuenta del banco. El saldo de esa cuenta es justamente lo que la
  procesadora aún le debe.

La contabilidad es opcional. Sin cuentas configuradas el módulo concilia igual;
solo avisa que no generará el asiento.

## Configuración de la procesadora (cuentas y valores por defecto)

Las cuentas de comisión, IVA de la comisión y retenciones, los porcentajes, los
**días de liquidación** y la **tolerancia** se configuran en la pestaña
**Configuración** del modal de la conciliación (se abre con **Nueva
conciliación** o al abrir una existente). La pestaña muestra la configuración de
la procesadora elegida en ese modal.

Lo que se guarda ahí queda **para la procesadora**, no solo para esa
conciliación: se aplica a la que tiene abierta y a todas las siguientes. Se
necesita permiso de **Modificar** para ver la pestaña, y cada usuario puede
ocultarla con el engranaje de las pestañas.

## Cómo se usa

1. La pantalla muestra el listado de **conciliaciones** registradas. Para ver los
   cobros con tarjeta que siguen pendientes de depósito, abra una conciliación:
   la lista **Cobros del sistema** muestra los de esa procesadora: la factura (o
   facturas) que cubrió cada cobro con su **fecha de emisión**, el cliente, el
   monto y un semáforo de días de atraso. Las facturas de **saldos iniciales**
   (anteriores al sistema) cobradas con tarjeta aparecen marcadas con **S.I.**
2. Pulse **Nueva** (arriba a la derecha) y llene el encabezado, todo en una sola
   fila: procesadora, fecha del depósito, banco donde se depositó (*Depositado en*)
   y neto depositado.
3. En el mismo encabezado elija el **Perfil de lectura** (el formato del archivo)
   y el **Estado de cuenta** (el archivo), y pulse **Cargar**: la conciliación se
   crea, el archivo se lee en ese mismo paso y debajo aparecen, cada una en su
   tarjeta, las listas **Estado de cuenta de la procesadora** y **Cobros del
   sistema** con los totales. La lista de perfiles muestra solo
   los de esa procesadora (Payphone, Nuvei o Tarjeta) y del banco de la forma de
   cobro, más los genéricos. Si el archivo no se puede leer, la conciliación queda
   guardada igual: corrija el perfil o el archivo y vuelva a pulsar **Cargar**.
   Elegir otro archivo en una conciliación que ya tiene líneas las reemplaza
   (el sistema lo pregunta antes). También puede agregar líneas a mano con
   **Línea manual** (ícono **+** en el encabezado de la tarjeta *Estado de cuenta de la procesadora*). Una vez cargado, el botón **Guardar** del pie guarda los
   cambios del encabezado mientras hace el cruce.
4. Pulse **Cruzar automáticamente** (ícono de varita, junto al anterior): se abre
   **Cruces sugeridos** con cada línea del estado de cuenta, el cobro o cobros que
   le corresponderían y el **criterio** con que se encontró (autorización,
   referencia, monto y fecha, suma del depósito o *solo monto*). Nada se cruza
   todavía: desmarque lo que no corresponda y pulse **Cruzar seleccionadas**. Las
   sugerencias de *solo monto* son las menos seguras y llegan sin marcar; si la
   suma de los cobros no coincide con el bruto de la línea, el monto sale en rojo.
   Lo que quede suelto se cruza a mano — clic en la línea de la izquierda y luego
   en el cobro de la derecha. La línea **sigue marcada** después de cada cruce,
   así que puede seguir haciendo clic en más cobros de la derecha (p. ej. para un
   depósito que agrupa varios cobros); para desmarcarla, vuelva a hacer clic en ella.
5. Las líneas que no correspondan a ningún cobro márquelas con el triángulo de
   aviso: quedan reportadas como *sin documento*.
6. Indique **Depositado en** (el banco) y el **Neto depositado**, revise que la
   diferencia sea cero y pulse **Conciliar y cerrar**. Cada cobro cruzado queda
   registrado **por separado** en ese banco (uno por línea del estado de cuenta,
   por su neto), así que en Conciliación Bancaria se ven los mismos movimientos
   que en el estado de cuenta de la tarjeta.
7. Si la conciliación generó asiento, puede revisarlo en la pestaña **Asiento
   contable** del mismo modal. Una conciliación cerrada se anula con el botón
   **Anular** de la barra de acciones superior.

## Pago con dos tarjetas registrado como un solo cobro (cruce parcial)

Pasa cuando el cliente paga una factura con **dos tarjetas** (por ejemplo $60 con
una y $40 con otra) y en el sistema se registró **un solo cobro** de $100 con
tarjeta. El estado de cuenta trae dos valores, y muchas veces en estados de
cuenta distintos, porque cada tarjeta es de otro emisor. El cobro se concilia
**por partes**, sin modificar el ingreso:

1. Seleccione la línea del estado de cuenta (la de $60) y haga clic en el cobro de
   $100. Como el cobro es mayor que la línea, el sistema pregunta **¿Cruzar como
   pago parcial?** e indica cuánto se cruza y cuánto queda pendiente. Acepte.
2. El cobro **sigue en la lista** por lo que le falta: muestra $40 y debajo *saldo
   de $100*. Bajo la línea, el cruce queda marcado **parcial de $100**.
3. El resto se cruza igual, con la línea que le corresponde:
   - **Misma tarjeta**: seleccione la otra línea (la de $40) y haga clic en el cobro.
   - **Otra tarjeta (otro emisor)**: abra o cree la conciliación de esa otra
     tarjeta. El cobro aparece **solo** en su lista de cobros, con la etiqueta de la
     forma de cobro con la que se registró, porque ya tiene una parte conciliada.
     Seleccione la línea de $40 y haga clic en él.

Si todavía no se ha cruzado ninguna parte y necesita un cobro registrado con
**otra** forma de tarjeta, active el interruptor **Otras tarjetas** del encabezado
de *Cobros del sistema*: la lista suma los cobros pendientes de las demás formas
de cobro con tarjeta, cada uno con su etiqueta. Apagado, solo se ven los de la
procesadora que se concilia (y los que ya tienen una parte conciliada).

**Cruzar automáticamente** también ayuda: propone como *Cobro dividido — revisar*
dos o tres líneas del mismo estado de cuenta que suman exactamente un cobro (llega
sin marcar, para que usted lo confirme), y propone el resto de un cobro ya cruzado
en parte cuando coincide con una línea.

Puede cerrar una conciliación aunque al cobro le quede saldo: lo que falta sigue
pendiente y se ofrece en la siguiente. Al **deshacer** un cruce o **anular** la
conciliación, esa parte vuelve al saldo del cobro.

## Listado: buscar, filtrar, ordenar y páginas

- **Buscar**: escriba en el buscador; busca en número, observaciones,
  procesadora, banco destino y nombre del archivo.
- **Filtrar**: el botón del embudo, a la izquierda del buscador, abre todos los
  filtros —número, estado, fecha de depósito (con atajos: hoy, este mes…),
  procesadora, depositado en, neto depositado y diferencia—. Se aplican con
  **Aplicar** y quedan como etiquetas junto al buscador; cada etiqueta se quita
  con su ×.
- **Ordenar**: clic en el encabezado de una columna; otro clic invierte el
  sentido. Con **Shift + clic** en otra columna se ordena por varias a la vez
  (hasta tres). El orden se recuerda para su usuario y es el mismo que sale en
  el PDF y el Excel.
- **Mostrar u ocultar columnas**: botón de columnas, a la izquierda de PDF.
- **Ancho de columnas**: arrastre el borde del encabezado; se recuerda para su
  usuario.
- **Páginas**: el listado muestra 50 filas por página; use las flechas de la
  derecha. El contador indica qué filas está viendo y el total.
- **PDF / Excel**: exportan lo que cumple la búsqueda y los filtros, en el mismo
  orden de la pantalla.

## Pestaña Depósitos al banco

Muestra, **cobro por cobro**, lo que entra al banco elegido en *Depositado en*: una
fila por cada línea cruzada del estado de cuenta, con su fecha, autorización,
cliente, ingreso, bruto, descuentos (comisión, IVA, retenciones y otros) y el
**neto al banco**. Es exactamente lo que se registra al cerrar y lo que luego se ve
en Conciliación Bancaria, así que sirve para compararlo con el estado de cuenta de
la tarjeta antes de cerrar.

Mientras la conciliación está en borrador se actualiza al cruzar cobros y al
digitar el **Neto depositado**: si este difiere del neto calculado, la diferencia
se suma al cobro de mayor valor (lo marca un ícono de aviso) y el total del pie
queda igual a lo depositado. Se puede ocultar con el engranaje de las pestañas.

## Pestaña Asiento contable

Aparece solo si usted tiene acceso a **Contabilidad → Asientos Contables**, y
puede ocultarla con el engranaje de las pestañas. Muestra el asiento del
depósito que se generó al cerrar la conciliación; si no hay asiento, explica por
qué (conciliación en borrador, anulada o cerrada sin cuentas contables). Quien
además puede modificar asientos contables puede corregirlo ahí mismo.

## Asientos que se generan solos al abrir el módulo

Si una conciliación se cerró sin asiento (faltaba una cuenta, o el período
contable estaba cerrado), no hace falta anularla y volver a cerrarla. Complete la
configuración —cuenta puente de la tarjeta y del banco en *Formas de Cobro/Pago*,
y las cuentas de comisión, IVA y retenciones en la pestaña **Configuración** de
la conciliación— y la próxima vez que alguien abra el módulo el sistema genera,
en segundo plano y sin mensajes, los asientos que falten. Es el mismo mecanismo
de Facturas de Venta, Ingresos o Compras. También los genera la sincronización
de **Contabilidad → Asientos Contables**, que además muestra el detalle de qué
cuenta falta. Si la empresa apagó este módulo en *Configuración Contable →
Módulos que contabilizan*, no se genera ninguno.

## Campos del formulario

| Campo | Obligatorio | Qué significa |
|-------|-------------|---------------|
| Procesadora | Sí | La forma de cobro con tarjeta que se está conciliando. No se cambia después de crear la conciliación |
| Fecha depósito | Sí | El día en que el dinero entró al banco |
| Depositado en | Sí, al cerrar | La forma de cobro (banco) donde entró el dinero |
| Neto depositado | No | Lo que realmente le acreditaron. Si lo deja vacío se asume el neto calculado |
| Bruto | Sí | Valor de la venta antes de descuentos, tal como lo cobró el cliente |
| Comisión / IVA comisión | No | Lo que cobra la procesadora por el servicio |
| Retención renta / IVA | No | Lo que la procesadora retuvo. Se digita del comprobante: el sistema no aplica porcentajes |
| Otros descuentos | No | Cualquier otro rubro descontado. Se contabiliza junto con la comisión |

## Permisos

- **Ver**: consultar las conciliaciones y los cobros pendientes de cada una.
- **Crear**: crear conciliaciones y cargar el estado de cuenta.
- **Modificar**: cruzar, descruzar, cerrar y anular.
- **Eliminar**: eliminar conciliaciones en borrador y líneas.
- **Acceso total**: sin él, el usuario solo ve los cobros que él mismo registró.
  Con él, ve los de toda la empresa.

## Reglas de negocio

- **Un cobro no se concilia por más de su valor.** Cada cobro tiene un **saldo
  por conciliar** (su monto menos lo ya cruzado, en cualquier conciliación) y
  nunca se cruza más que ese saldo, incluso si dos personas concilian al mismo
  tiempo tarjetas distintas. El mismo cobro no se cruza dos veces con la misma
  línea.
- **Un cobro puede repartirse entre varias líneas** (pago con dos tarjetas): cada
  cruce toma una parte y el cobro sigue pendiente por el resto. El ingreso no se
  modifica: sigue registrado con la forma de cobro original y por su valor total.
- **Los cobros de una línea no pasan de su bruto.** Se cruza por el **bruto** (lo
  que pagó el cliente), no por el neto: la comisión y las retenciones de la línea
  se descuentan al cerrar, en el asiento. Por eso, si el cobro supera lo que falta
  de la línea, solo se cruza esa parte, y únicamente cuando usted acepta el **pago
  parcial**. Se admite la tolerancia de la configuración (redondeos de centavos).
  Bajo el bruto de cada línea se ve cuánto **falta** cruzar o si está
  **completa**; con una línea marcada, la lista de cobros muestra **Falta por
  cruzar**.
- **Lo que no aparece, vuelve.** Un cobro sin línea en el estado de cuenta sigue
  pendiente y se vuelve a ofrecer en la siguiente conciliación, como un cheque
  girado y no cobrado.
- **Solo se contabiliza lo cruzado.** Una línea marcada *sin documento* no entra
  al asiento: registre primero el documento que falta y vuelva a conciliar.
- **La diferencia tiene tope.** Si el neto depositado no coincide con lo
  calculado por más que la tolerancia configurada, el cierre se bloquea hasta
  que revise las comisiones y retenciones.
- **Cargar el archivo empieza de cero**: reemplaza las líneas y los cruces que ya
  tuviera esa conciliación.
- **Anular devuelve todo atrás**: revierte el asiento y los cobros vuelven a
  quedar pendientes.
- Una conciliación **cerrada** no se edita ni se elimina: primero se anula.

## Integraciones con otros módulos

- **Formas de Cobro/Pago**: de ahí sale qué formas se concilian aquí (tipo
  Payphone, Nuvei o Tarjeta) y la cuenta puente de cada una.
- **Ingresos**: la unidad que se concilia es la línea de cobro del ingreso, sin
  importar si nació de un link de pago, del POS o de un cobro digitado.
- **Payphone y Nuvei**: aportan el código de autorización de cada transacción,
  que es la llave más confiable para cruzar.
- **Contabilidad**: al cerrar genera un asiento — Banco **una línea por cobro**
  (el neto de cada línea del estado de cuenta, con el cliente y la autorización),
  más comisión, IVA y retenciones, contra la cuenta puente por el bruto. Si se
  cruzó la parte de un cobro registrado con **otra** tarjeta, esa parte se acredita
  a la cuenta puente de la forma con la que se registró el cobro (la que se debitó
  al cobrar), y el asiento lleva una línea de Haber por cada cuenta puente.
- **Conciliación Bancaria**: una conciliación **cerrada** aparece en la cuenta bancaria
  destino **cobro por cobro**: un depósito por cada línea cruzada del estado de
  cuenta, por su neto (bruto − comisión − IVA − retenciones − otros), a nombre del
  cliente y con la autorización como documento. Cada uno se concilia con su
  Fecha Banco. Si el neto depositado difirió del calculado (dentro de la
  tolerancia), esa diferencia se suma al cobro de mayor valor, para que el total
  sea exactamente lo depositado. Las conciliaciones en borrador o anuladas no aparecen.
- **Estados financieros** (*Cuadre con Módulos*): la fila *Tarjetas por liquidar*
  compara lo cobrado con cada tarjeta menos lo liquidado en conciliaciones
  cerradas contra la cuenta puente.

## Errores frecuentes

- **"El valor por cruzar del cobro es superior al que falta cruzar en la línea"**:
  ese cobro no cabe en lo que le falta a la línea. Si el cliente pagó con más de
  una tarjeta, crúcelo a mano y acepte el **pago parcial**; si no, revise si
  corresponde a otra línea, o deshaga el cruce equivocado (la **x** junto al cobro
  cruzado) y vuelva a cruzar.
- **"Ese cobro ya está cruzado con esta línea"**: para cambiar el valor cruzado,
  deshaga ese cruce y vuelva a hacerlo.
- **"Se cruzó un cobro registrado con la forma de cobro … que no tiene cuenta
  contable"**: la otra tarjeta también necesita su cuenta puente en *Formas de
  Cobro/Pago*. La conciliación se cierra igual, sin asiento, y el asiento se
  genera solo cuando la cuenta esté asignada.
- **"La forma de cobro no tiene cuenta contable asignada"**: la conciliación se
  guarda igual, pero sin asiento. Asigne una cuenta puente en *Formas de
  Cobro/Pago* si lleva contabilidad; el asiento se genera solo al volver a abrir
  el módulo.
- **"Apunta a la misma cuenta contable que el banco destino"**: el cobro ya
  debitó esa cuenta; contabilizar el depósito la duplicaría. La tarjeta necesita
  una cuenta puente propia, distinta de la del banco.
- **"No se pudo leer ninguna línea del archivo"**: casi siempre es la fila de
  inicio o el mapeo de columnas del perfil. El superadministrador puede subir el
  archivo como muestra en *Configuración → Perfiles de lectura de tarjetas* y
  usar **Ver / Probar** para ver qué está leyendo.
- **"No hay perfiles para esta procesadora"** o **"El perfil es para otra
  procesadora"**: no hay un perfil activo del tipo (o del banco) de la forma de
  cobro. Pida al superadministrador que lo cree o que lo deje como genérico.
- **Las cifras no cuadran por centavos**: pida revisar el separador decimal del
  perfil (punto o coma) y suba la tolerancia si su procesadora redondea distinto.
- **Un cobro no aparece para cruzar**: revise primero los filtros **Desde / Hasta**
  y el buscador del encabezado de la lista. Puede estar ya conciliado completo en
  otra conciliación, haberse registrado con otra forma de cobro con tarjeta (active
  **Otras tarjetas**), o pertenecer a otro usuario si usted no tiene acceso total. La fecha del cobro no lo oculta: se
  muestran todos los cobros pendientes de la procesadora.

## Períodos contables cerrados

Lo que mueve inventario o contabilidad no puede tocar un período ya cerrado.
Cerrarla se rechaza si la fecha de conciliación cae en un mes cerrado: el cierre
genera el asiento con esa fecha.

Al modificar se revisan **las dos fechas** —la nueva y aquella con la que está
registrado—: mover un documento de un mes cerrado a uno abierto lo alteraría
igual. Los períodos se abren y se cierran en **Contabilidad → Períodos
Contables**; reabrir el período permite la operación de inmediato.

## Historial de cambios

- **2.7** — **Cruce parcial**: un cobro registrado como un solo pago con tarjeta,
  pero pagado con dos tarjetas, se reparte entre varias líneas del estado de
  cuenta, incluso de tarjetas de emisores distintos (interruptor **Otras
  tarjetas**). Cada cobro muestra su saldo por conciliar; el asiento acredita la
  cuenta puente de la forma con la que se registró el cobro. Nueva sugerencia
  *Cobro dividido — revisar* en **Cruzar automáticamente**.

- **2.6** — Al cerrar, los cobros se registran **de forma individual** en el banco
  elegido en *Depositado en* (uno por línea cruzada del estado de cuenta, por su
  neto), en lugar de un solo depósito por el total: así Conciliación Bancaria y el
  mayor del banco coinciden con el estado de cuenta de la tarjeta. El asiento lleva
  una línea de banco por cobro, con el cliente y la autorización. Las
  conciliaciones ya cerradas se ven cobro por cobro en las cuentas sin
  contabilidad; en las que tienen contabilidad, su asiento anterior sigue
  consolidado hasta que se anule y se vuelva a cerrar. Nueva pestaña **Depósitos
  al banco** en el modal con ese desglose, antes y después de cerrar.
- **2.5** — La liquidación de una conciliación cerrada aparece en **Conciliación
  Bancaria** como depósito del neto en la cuenta destino, y el saldo por
  liquidar de cada tarjeta se compara con su cuenta puente en el *Cuadre con
  Módulos* de Estados financieros.
- **2.4** — Al asignar un cobro a una línea, el sistema **valida que no pase del bruto** de la línea (con la tolerancia de la configuración) y avisa *"El valor del cobro es superior al que falta cruzar"*; también en el cruce automático. Cada línea muestra cuánto **falta** cruzar o si está **completa**, y con una línea marcada la lista de cobros indica **Falta por cruzar** y atenúa los cobros que no caben.

- **2.3** — Al cruzar a mano, la línea del estado de cuenta **queda marcada** después de cada cruce: se pueden seguir eligiendo cobros de la derecha sin volver a seleccionarla. Se desmarca con otro clic sobre la misma línea.

- **2.2** — Se pueden cargar los **recaps de Diners / Interdin** (un Excel con una hoja por marca y columnas ocultas) con los perfiles *Diners/Interdin - Recaps*: el de todas las marcas lee todas las hojas y pone la marca en la descripción; los de cada hoja leen solo esa marca. La descripción de cada línea muestra también el **lote** y la **fecha de pago**. Ver *Perfiles de Lectura de Tarjetas*.

- **2.1** — El modal ajusta su alto a lo que muestra cada pestaña, como la ficha de Clientes: **Conciliación** (con el estado de cuenta ya cargado) usa casi toda la pantalla para las dos listas; **Asiento contable**, **Configuración** y una conciliación nueva se ajustan a su contenido y quedan centradas.

- **2.0** — Nuevo diseño de los PDF. El **comprobante** de la conciliación lleva el
  **logo** del establecimiento y el nombre de la empresa, una caja con los datos de la
  conciliación (procesadora, banco, fecha, estado, perfil, archivo y asiento), una banda
  de totales (bruto, comisión + IVA, retenciones, neto calculado, neto depositado y
  diferencia) y el detalle del estado de cuenta con sus cobros cruzados y fila de
  totales. El PDF del **listado** usa el mismo formato, en horizontal, con totales. En
  ambos, las columnas tienen ancho fijo y el texto largo se parte en líneas: todo cabe
  en la hoja y se numeran las páginas.

- **1.9** — El botón **PDF** del documento pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **1.8** — Las listas **Estado de cuenta de la procesadora** y **Cobros del sistema** son más altas (el modal usa casi toda la pantalla). Cada una tiene en su encabezado un filtro **Desde / Hasta**: el del estado de cuenta filtra por fecha del movimiento y, mientras está activo, los **totales** (bruto, comisión, IVA, retenciones, neto y diferencia) se calculan solo con las líneas filtradas; un aviso recuerda que **al cerrar se contabiliza todo lo cruzado** y muestra ese neto y el de cobros por la **fecha de la factura** (si el cobro cubrió varias, basta con que una esté en el rango). El filtro de cobros —fechas y **buscador de texto**— también afecta los totales: solo cuentan los cruces de los cobros que pasan el filtro; si una línea del depósito se cruzó con varios cobros y solo algunos pasan, su comisión, IVA y retenciones se prorratean en esa proporción. No cambian lo que se cruza ni lo que se cierra. El buscador de cobros pasa al encabezado de su tarjeta y ya no se borra al seleccionar una línea.
- **1.7** — El encabezado queda en **una sola fila**: Procesadora, Fecha depósito, Depositado en, Neto depositado, Perfil de lectura, archivo y **Cargar**. Se retiran los campos **Período desde / hasta**: la lista *Cobros del sistema* muestra todos los cobros pendientes de la procesadora, sin filtrar por fecha. En el PDF, el período solo aparece en las conciliaciones antiguas que lo tenían.
- **1.6** — La lista **Cobros del sistema** muestra la **fecha de emisión de cada factura** cobrada (columna *Fecha fact.*; el filtro también busca por esa fecha) y marca con **S.I.** las facturas de **saldos iniciales** cobradas con tarjeta. Los cobros pendientes **anteriores al período** de la conciliación ya no se ocultan (antes quedaban fuera de la lista aunque siguieran sin depositar).
- **1.5** — Las conciliaciones **cerradas sin asiento** ya no se quedan así: al
  abrir el módulo se generan solos los asientos que falten, en cuanto la
  configuración contable esté completa (igual que en Facturas de Venta). Se
  respeta el interruptor *Módulos que contabilizan*. Corrección: si el asiento
  fallaba por un error de base de datos al cerrar, el cierre entero fallaba;
  ahora la conciliación se cierra y el asiento queda pendiente.
- **1.4** — La pantalla pasa al diseño estándar de listados (como Proveedores):
  botón **Nueva** arriba, buscador con embudo de filtros y etiquetas, columnas,
  PDF, Excel y paginación. Se retiran la tarjeta de filtros con indicadores y
  la vista **Pendientes por depositar** con sus botones de cambio de vista: los
  cobros pendientes de cada procesadora se ven dentro del modal de la
  conciliación (lista *Cobros del sistema*).
- **1.3** — Los **perfiles de lectura** ya no se crean por empresa en la
  configuración del módulo: pasan a un catálogo global en *Configuración →
  Perfiles de lectura de tarjetas*, que administra el nivel 3. Cada perfil se
  asocia a un tipo de procesadora (y, si hace falta, a un banco) en lugar de a
  una forma de cobro de la empresa. La configuración contable (cuentas, días de
  liquidación, tolerancia) deja de tener botón propio en el listado y pasa a la
  pestaña **Configuración** del modal de la conciliación; se sigue guardando por
  procesadora, para las siguientes conciliaciones. En pantallas grandes, el modal de la conciliación ya no se
  desplaza entero: datos, totales y botones quedan fijos y solo se recorren las
  listas del estado de cuenta y de los cobros. El perfil y el archivo del estado
  de cuenta se eligen en el encabezado del modal y se leen con el botón **Cargar**
  (desaparecen el botón *Cargar estado de cuenta* y su ventana aparte): una
  conciliación nueva se crea y carga el archivo en un solo paso. La vista ocupa
  todo el ancho de la pantalla, como Reporte de Ventas. Corrección: la cuenta
  puente de la tarjeta y la del banco destino se toman igual que en el asiento
  del cobro —primero la regla de *Configuración Contable / Formas de Cobros y
  Pagos*, luego la cuenta de la forma—; antes se leía solo la segunda y el módulo
  decía «no tiene cuenta contable asignada» a formas que sí la tenían.
- **1.2** — Listado con **paginación** (antes mostraba solo las primeras 100
  conciliaciones), **orden por columnas** (también por varias), columnas que se
  pueden ocultar y ancho recordado. **Pendientes por depositar** ya no exige
  elegir una procesadora: muestra todas y agrega la columna Procesadora. Los
  indicadores ahora suman todo el filtro (antes solo las 100 primeras filas).
  Nueva pestaña **Asiento contable** en el modal, y **Anular** pasa a la barra
  de acciones superior.
- **1.1** — El módulo respeta ahora el **cierre contable**: no se puede operar
  sobre una conciliación cuyo período esté cerrado. Antes no se comprobaba.
- **1.0** — Versión inicial.
