---
titulo: Asientos contables
resumen: Registro contable de cada operación; la mayoría se genera sola desde los documentos.
categoria: Contabilidad
ruta_modulo: modulos/asientos_contables
tipo: modulo
visibilidad: todos
etiquetas: asiento sin cuadrar, no deja guardar asiento, asiento en borrador, borrador temporal, asiento descuadrado, registrar saldos iniciales a mano, asiento de apertura manual, cambiar tipo de asiento, tipo de comprobante, diario o apertura, cargar balances, importar balance desde excel, balance inicial, asiento de apertura, vengo de otro sistema, empezar a mitad de año, saldos de otro sistema, asientos, por palabra clave, crear regla desde el aviso, muchos items sin cuenta, items parecidos, cuenta eliminada, cuenta configurada no funciona, asiento contable, diario, debe, haber, partida doble, cuadrado, comprobante, contabilidad, imprimir, pdf, excel, documento origen, cuadre con el documento, total de la factura, cuenta por cobrar, cartera, editar asiento desde el documento, pestaña asiento contable, editado a mano, restaurar asiento automático, permisos de contabilidad, documentos migrados, migración, sistema anterior, buscar asiento, buscador, filtros, filtrar asientos, buscar por cuenta, buscar por referencia, libro diario, chips, asiento descuadrado, búsqueda lenta, se queda buscando, filtrar por origen, origen del asiento, módulo de origen, vista previa, costo de ventas, asiento sin costo, duplicar asiento, copiar asiento, clonar asiento, repetir asiento, centro de costo sugerido, proyecto sugerido, cambiar centro de costo desde el documento, cambiar proyecto desde la compra, período cerrado, no generar asientos de años anteriores, excluir año, ingreso sin valor, egreso sin valor, cheques anulados, siempre salen pendientes, vuelve a pedir generar, dice que se generaron y siguen pendientes, no puedo editar el asiento, no aparecen las cuentas, buscador de cuentas vacío, de qué documento es el asiento, nota de crédito en compras, factura de compra, asiento de apertura, cambiar cuenta de la apertura, editar apertura del ejercicio, asignar cuenta desde el aviso, configurar cuenta de gasto, cuenta de costo del proveedor, falta subtotal factura de compras, asignar cuenta al proveedor, asignar cuenta al cliente, cuenta por cobrar del cliente, cuenta de ingreso, forma de pago sin cuenta, concepto sin cuenta, cuenta por ítem, muchos pendientes, asignar a todos, pestañas del aviso, ver por categoría, cuenta por categoría, cuenta por marca, cuenta por producto, volver a generar, que compró el proveedor, items comprados, que cuenta asignar, propina en venta, factura en cero, factura con total cero, pide cuenta de propina, saldo inicial, saldo anterior, botón saldos, ver saldos de la cuenta, saldo de la cuenta antes del asiento, saldo final, saldo después del asiento, lista de cuentas recortada, no se ve la lista de cuentas, lista de cuentas dentro de la tarjeta, borrador sin asiento, factura en borrador, documento migrado sin enlazar, asiento histórico sin enlazar, documento sin asiento, asiento descuadrado, debe no cuadra con haber, egreso con nota de crédito no cuadra, ajuste asistido, asistente ia, ajuste ia
version: 1.76
orden: 20
estado: activo
---

Los **asientos contables** son el registro de cada operación en las cuentas. La
inmensa mayoría **no se escribe a mano**: la genera el sistema al guardar una
factura, un ingreso, un egreso, una compra o un traspaso, según la configuración
contable de la empresa.

Este módulo sirve para consultarlos, y para registrar los asientos de diario que
no nacen de ningún documento (provisiones, depreciaciones, ajustes).

## Un asiento tiene que cuadrar

La regla que el sistema no deja saltarse: **el total del Debe debe ser igual al
total del Haber**. Si no cuadran, el mensaje muestra ambas cifras para que vea la
diferencia, **no se guarda nada** y el asiento conserva su versión anterior.

**Única excepción:** los asientos hechos directamente desde **Estados Financieros**
(origen *Ajuste desde Estados Financieros*) se pueden guardar sin cuadrar mientras
se arman. Quedan en **Borrador (temporal)** y no salen en los balances hasta que
cuadren y se vuelvan a guardar.

Si ya había un asiento sin cuadrar en borrador, de antes de esta regla, ábralo,
corríjalo hasta que diga **CUADRADO** y guárdelo: queda contabilizado. Mientras
tanto, Estados Financieros lo lista en el aviso *Asientos que no se suman*.

Además:

- Debe tener **al menos un detalle de cuenta**.
- Todos los valores deben ser **mayores a cero**.
- La suma de los detalles debe coincidir con el total del asiento.

## El asiento de un documento debe reflejar su importe

Cuando el asiento **viene de un documento** (factura de venta, recibo de venta,
factura de reembolso, compra, liquidación, nota de crédito, nota de débito,
retención, ingreso o egreso), cuadrar Debe con Haber no alcanza: el asiento tiene que seguir
reflejando el **importe de ese documento**. Al editarlo a mano, el modal lo
muestra en una fila al pie del detalle, junto a los totales:

| Lo que muestra | Qué significa |
|----------------|---------------|
| **TOTAL DOCUMENTO** con el número del documento | El importe contra el que se compara |
| *Coincide con la cartera del asiento* | Todo en orden |
| *Cartera del asiento: … · diferencia: …* | El asiento ya no refleja el documento |
| *Falta la línea de la cuenta por cobrar / pagar* | El asiento perdió la línea de cartera |

Esa fila se **actualiza sola mientras edita**: al cambiar un valor del Debe o del
Haber, al cambiar la cuenta de una línea o al quitar una línea, el aviso vuelve a
calcularse en el momento, sin esperar a guardar. También aparece cuando abre el
asiento de un documento que **todavía no se ha contabilizado** (formulario en
blanco), para armar las líneas sabiendo con qué importe tienen que cerrar.

**Contra qué se compara.** En facturas y recibos de venta, notas de débito,
facturas de reembolso, compras y liquidaciones se mide sobre la línea de la
**cuenta por cobrar** (o por pagar), que es la que el sistema fija en el total
del documento. El Debe total no sirve de referencia: en una venta incluye además
el costo de ventas y el descuento, así que compararlo con el total de la factura
daría diferencia estando todo bien. En los demás documentos —notas de crédito,
retenciones, ingresos y egresos— se compara el **total del Debe** del asiento.
Se aceptan diferencias de hasta **3 centavos**, que son redondeo.

**Qué pasa al guardar.**

- Si hay diferencia, el sistema **avisa y pregunta**: se puede guardar igual
  ("Guardar de todos modos"), y esa decisión queda registrada en la auditoría
  del sistema con las dos cifras.
- Si al asiento le **falta la línea de la cuenta por cobrar/pagar** configurada
  para ese documento, **no se guarda**: sin esa línea no hay forma de comprobar
  que el asiento refleje el documento. Agregue la línea con la cuenta de cartera
  y vuelva a guardar.
- **No se comprueba** cuando el asiento se guarda como **borrador** (igual que el
  cuadre Debe/Haber, se exige recién al registrarlo), en asientos de **diario**
  (no tienen documento), en documentos con total en cero, ni en los orígenes
  cuyo total no es comparable con el asiento por diseño: **nómina** (el asiento
  incluye aportes y provisiones), **consignaciones**, **retornos**, **cambios de
  producto** y los asientos **migrados** del sistema anterior.

## Datos obligatorios

| Campo | Regla |
|-------|-------|
| Fecha | Obligatoria |
| Tipo de comprobante | Obligatorio |
| Concepto | Obligatorio: explica de qué se trata el asiento |
| Detalle | Al menos una línea, cuadrada y con valores mayores a cero |

Toda línea con valor que **no tiene cuenta contable** se ve **en rojo** (fondo rojo
suave, franja roja a la izquierda y el buscador de la cuenta con borde rojo y el
texto *Falta la cuenta contable*). Vuelve a la normalidad al elegirle una cuenta.
Lo mismo se ve en la pestaña **Asiento contable** de los documentos (facturas,
compras, ingresos, egresos, etc.).

### Columnas Centro de Costo y Proyecto

En el detalle del asiento, las columnas **Centro Costo** y **Proyecto** solo
aparecen si la empresa tiene al menos un centro de costo o un proyecto
**activo**, respectivamente. Si no tiene ninguno, la columna no se muestra (no
habría nada que elegir). Al crear el primero, la columna vuelve a aparecer la
próxima vez que se cargue la página.

Al elegir la cuenta de una línea, si la cuenta tiene un centro de costo o un
proyecto para la **fecha del asiento** (Plan de Cuentas → *Centro de costo /
Proyecto por periodo*), se pone solo en la línea. Si la línea ya tenía uno, se
respeta. Por eso conviene escribir la fecha del asiento antes de las líneas.

Los asientos que **generan los documentos** (facturas, compras, nómina, etc.)
hacen lo mismo solos: cada línea lleva el centro de costo y el proyecto que su
cuenta tiene a la fecha del asiento, salvo que el documento ya traiga uno. No se
aplica a los asientos de cierre y apertura del ejercicio. Para los asientos ya
registrados, al guardar los periodos de la cuenta en el Plan de Cuentas se ofrece
completar solo sus líneas vacías (fuera de períodos cerrados).

### Columnas Documento/Ref y Detalle

Cada línea del asiento tiene dos textos libres, además de la cuenta y los
valores:

- **Documento/Ref**: el documento que respalda la línea (número de factura,
  cheque, transferencia, etc.). En los asientos que nacen de un documento se
  llena solo con su número.
- **Detalle**: la explicación de esa línea en particular (por ejemplo «Gasto
  depreciación - Equipo de computación» o «Pago de arriendo de octubre»). Es el
  texto que el **Mayor** muestra como *Glosa* de cada movimiento, y lo traen
  tanto los asientos generados por los módulos como los asientos migrados del
  sistema anterior (donde se escribía un detalle por línea). En un asiento de
  diario se escribe a mano; si se deja vacío, el Mayor muestra el concepto
  general del asiento.

Ambas columnas salen en el PDF y en el Excel del asiento.

## Asientos automáticos frente a asientos de diario

- **Automáticos**: nacen de un documento. Si el documento se modifica, el asiento
  se regenera; si se anula, el asiento se anula.
- **De diario**: los escribe el contador. No dependen de ningún documento.

**Un asiento automático que usted corrija a mano deja de regenerarse.** Desde el
momento en que lo guarda —da igual si lo hizo aquí o en la pestaña *Asiento
contable* del documento— el sistema lo marca como editado a mano y ya no lo
vuelve a armar cuando el documento se guarde otra vez: manda su corrección. Para
devolverlo al automático, use **Restaurar automático** en la pestaña del
documento (ver la sección siguiente).

## Editar el asiento desde el propio documento

Los modales de documento (compras, facturas y recibos de venta, notas de crédito
y débito, ingresos, egresos, liquidaciones de compra, retenciones, importaciones,
traspasos, factura de reembolso, consignaciones de venta, retornos y cambios de
producto) tienen la pestaña **Asiento contable**, y desde ahí se corrige el
asiento sin pasar por el Libro Diario.

**Quién la ve y quién la puede usar** — la pestaña depende del permiso sobre este
módulo (*Contabilidad → Asientos Contables*):

| Permiso | Qué ocurre |
| --- | --- |
| Sin *Ver* | La pestaña **no aparece** en el modal |
| Solo *Ver* | La pestaña se muestra en **solo lectura** |
| *Ver* + *Modificar* | Se puede editar el asiento y guardarlo desde la pestaña |

**Cómo se usa**

1. Abra el documento y vaya a la pestaña **Asiento contable**.
2. Corrija lo que haga falta: cambiar la cuenta (se busca escribiendo código o
   nombre; la lista de cuentas se abre flotando sobre el modal, debajo del
   campo o encima si abajo no cabe), el Debe o el Haber, el **centro de costo** o el **proyecto**, la
   referencia, agregar o quitar líneas. Las columnas de centro de costo y
   proyecto aparecen solo si la empresa tiene alguno registrado (o si una línea
   ya trae uno); al elegir otra cuenta se propone el de su periodo.
3. Pulse **Guardar asiento**.

**Lo que se comprueba al guardar** es exactamente lo mismo que en el Libro
Diario: que el Debe sea igual al Haber, que ninguna línea quede sin cuenta, que
el período contable no esté cerrado y que **el asiento siga cuadrando con el
documento** (ver *El asiento de un documento debe reflejar su importe*). El pie
de la pestaña muestra en vivo el importe del documento y si el asiento lo
refleja; si al guardar hay diferencia, se avisa y usted decide.

**Cuándo no se puede editar**

- Mientras el documento **no tenga asiento**: la pestaña muestra la vista previa
  de lo que armarán las reglas contables, y no hay nada que guardar todavía. El
  asiento se crea al guardar el documento o al generar la contabilidad. En
  facturas y recibos de venta ya guardados, la vista previa usa los datos reales
  del documento (incluido el Costo de Ventas que salió del inventario), así que
  muestra lo mismo que se va a registrar; solo mientras se editan sus líneas se
  calcula con los importes de la pantalla, y ahí todavía no puede incluir el costo.
- En un asiento **anulado** que no sea de tipo Diario.

**Excepción: consignaciones de venta, retornos y cambios de producto.** En estos
tres, el asiento (que va **a costo**) solo se registra si todas sus líneas tienen
cuenta; si a la configuración contable le falta alguna, el documento se guardaba
sin asiento y no había forma de arreglarlo desde la pantalla. Por eso ahí la
**vista previa sí es editable**: complete la cuenta que falte y el asiento se
registra al pulsar **Guardar** en el modal del documento — no hay botón *Guardar
asiento* porque todavía no existe un asiento que actualizar. Una vez registrado,
la pestaña funciona como en el resto: se corrige y se guarda desde ahí mismo.

**Restaurar automático** — el botón aparece en cuanto el asiento está marcado
como editado a mano. Descarta las correcciones, vuelve a armar el asiento con la
configuración contable de la empresa y deja el documento otra vez bajo el
automático. La operación queda registrada en la auditoría del sistema.

**Roles de pago** — su pestaña *Asiento contable* (dentro del detalle de cada
empleado) **es de solo lectura**, y también respeta el permiso de ver Asientos
Contables. No se edita ahí porque lo que muestra es el asiento **calculado de ese
empleado**, no un asiento registrado: según cómo se contabilice el rol, el
asiento real puede ser uno solo para toda la nómina o uno por empleado. El
asiento del rol se corrige desde el Libro Diario.

## Cada módulo genera lo suyo al abrirlo

Además de la sincronización que se lanza desde esta pantalla, **cada módulo
contabiliza sus propios documentos cuando se lo abre**: entrar a Facturas de
Venta genera los asientos que les falten a las facturas, entrar a Compras los de
las compras, y así con los demás. Ocurre en segundo plano, sin avisos y sin
intervención de nadie. Ver
[Generación automática de asientos contables](guias/generacion-automatica-de-asientos).

Eso no reemplaza al aviso de esta pantalla, que sigue siendo el lugar donde se
ve **qué quedó sin contabilizar y por qué**: la generación automática es
silenciosa a propósito, y lo que no puede resolver (una cuenta sin configurar, un
período cerrado) se sigue reportando aquí.

### Si faltan cuentas, el documento no muestra error

Que falte configurar una cuenta contable **no es un error del documento**. Al abrir
una factura (o cualquier documento con pestaña *Asiento contable*) que todavía no
puede generar su asiento porque faltan cuentas, la pestaña muestra en gris:
*«Este documento aún no tiene asiento contable. Se generará automáticamente cuando
la configuración contable esté completa.»* No aparece en rojo, no impide guardar ni
emitir, y no se anota en *Errores del sistema*.

Cuando se completan las cuentas en **Contabilidad → Configuración contable**, los
asientos que faltaban se generan solos. Lo que siga pendiente se ve en el aviso de
esta pantalla y conviene revisarlo **antes de generar los estados financieros**.

Siguen mostrándose como aviso los problemas que no son de configuración: un
documento cuyos totales no cuadran consigo mismos o uno sin líneas con valor.

## Asientos descuadrados en los reportes

Hoy el sistema no deja grabar un asiento descuadrado, pero puede haber alguno de antes de esta
validación o traído de la migración. Estados Financieros y Balance de Comprobación avisan cuando
hay asientos dentro de las fechas del reporte cuyo **Debe no suma lo mismo que su Haber**: muestran
hasta cinco números con su Debe y su Haber, porque descuadran el reporte. Se corrigen a mano desde
Asientos Contables o desde la pestaña *Asiento contable* del documento; Auditoría Contable los
lista como «descuadrado».

## Documentos cuyas reglas arman un asiento descuadrado

A veces todas las cuentas están configuradas y aun así las reglas arman un asiento que no cuadra
(por ejemplo, un egreso que paga compras y cruza una nota de crédito de forma que el armado no
contempla). Ese documento queda sin asiento y el aviso de **Generar ahora** lo dice tal cual:
«no cuadran aunque las cuentas estén configuradas», con los números de los documentos. No hace
falta buscar una cuenta: abra el documento → pestaña *Asiento contable*, revise las líneas que
propone, corrija la que falta o sobra y pulse **Guardar asiento**. Queda enlazado al documento y
marcado como editado a mano. Disponible en Facturas de Venta, Compras, Ingresos, Egresos y
Facturas de Reembolso.

## Documentos en borrador no tienen asiento

Una factura, nota de crédito o nota de débito de venta en **borrador** no tiene
asiento hasta autorizarla, y no se genera aunque se pulse **Generar ahora**. Como
ya suma en Cuentas por Cobrar, Estados Financieros y Balance de Comprobación
muestran un aviso con los borradores dentro de las fechas del reporte (hasta cinco
números por tipo) para autorizarlos o anularlos. Solo cuenta los del ambiente
de producción, igual que los reportes.

## Documentos de períodos cerrados no se generan

Un documento con fecha dentro de un **período contable cerrado** no aparece como
asiento pendiente y no se le genera asiento, ni desde esta pantalla ni al abrir
su módulo. Para dejar fuera un año que no se va a contabilizar (por ejemplo, los
documentos de 2022 de una empresa migrada), cree y cierre ese período en
[Períodos contables](modulos/periodos-contables). Reabrirlo los devuelve a la
lista de pendientes. El aviso de la sincronización informa cuántos quedaron fuera
por esta razón.

Esos documentos tampoco generan avisos de configuración: un concepto o una forma
de cobro/pago sin cuenta que solo se usa en períodos cerrados no se reclama, ni
el costo de venta pendiente ni las consignaciones sin asiento de esas fechas.
Siguen apareciendo los avisos que no dependen de la fecha de un documento, como
una cuenta con naturaleza que no corresponde al concepto o productos cuya
categoría no tiene la cuenta de ventas: afectan a los documentos que se registren
en adelante.

## Ingresos y egresos sin valor que contabilizar

Un ingreso o egreso **sin ningún cobro o pago con monto** (sin formas de
cobro/pago, con todas en 0.00 o, en egresos, con todos los cheques anulados) no
tiene nada que contabilizar: no aparece como asiento pendiente ni se intenta
generar. Antes se contaba en el aviso cada vez que se abría la pantalla y, al
generar, no se creaba nada. Si después se le registra un cobro o pago, vuelve a
aparecer como pendiente y se genera como los demás.

Un cobro o pago con monto cuya **forma ya no existe** sí sigue apareciendo: ahí
hay que corregir el documento.

## Documentos que ya tienen asiento y siguen pendientes

Algunas facturas, recibos y notas de crédito **ya tienen asiento** pero aparecen
como pendientes porque su **costo de venta** no se pudo contabilizar: falta la
cuenta de Costo de Ventas o la de Inventario (General, o por cliente, producto,
categoría o marca). Al generar se vuelven a procesar y, si la cuenta sigue
faltando, el resultado **no los cuenta como generados**: los deja en *Quedan
pendientes* y dice qué configurar, con el enlace a Configuración Contable.

Si el aviso dice que hay **productos con solo una de las dos cuentas del
costo**, el costo se arma producto por producto: cada uno toma la cuenta de su
regla por producto, categoría, marca o tipo de producción, o la General. Cuando
una regla tiene Costo de Ventas pero no Inventario (o al revés) y la General
tampoco tiene la que falta, el Debe y el Haber del costo no cuadran y el costo
no se registra. Configure las dos cuentas en la misma regla, o ambas en la
General.

Debajo del aviso se lista **qué falta y en qué documentos**, por ejemplo:
*«Sin cuenta «Inventario de Mercaderías» para Jabón — Recibos de Venta
001-101-000000004»*, o *«La categoría «Limpieza» (de «Jabón») no tiene la cuenta
«Inventario de Mercaderías»»* cuando el costo se contabiliza por categorías.

Los productos **sin categoría (o marca) asignada** van juntos en una sola línea,
aunque estén en muchos documentos: se muestran tres de ejemplo y cuántos más
hay, por ejemplo *«Jabón», «Shampoo», «Cloro» y 12 productos más no tienen
categoría asignada*. Asígneles la categoría en **Productos** (editar el
producto → Categoría).

Antes el resultado los daba por generados y, al volver a entrar, el aviso
reclamaba los mismos documentos. Una vez configurada la cuenta, la siguiente
generación los completa.

## Aviso antes de generar asientos en masa

Al sincronizar asientos, antes de contabilizar nada el sistema revisa la
configuración contable de la empresa y avisa de lo que encuentre: conceptos o
formas de cobro/pago sin cuenta, y **cuentas cuya naturaleza no corresponde al
concepto** (por ejemplo una cuenta de ventas puesta en *Cuenta por cobrar*, o una
cuenta de caja en un concepto de nómina).

De las formas de cobro/pago y de los conceptos de Ingresos/Egresos sin cuenta solo
se avisan los que **se usan** en documentos vigentes que generan asiento (las
formas, en pagos de Ingresos o Egresos, Traspasos o Conciliación de Tarjetas; los
conceptos, en Ingresos o Egresos): uno que nadie usa no deja ningún asiento
pendiente.

### Formas de pago y conceptos inactivos que ya se usan

Una forma de cobro/pago o un concepto de Ingresos/Egresos **inactivo** no aparece
en Configuración Contable (allí solo se listan los activos), pero si ya hay
documentos que lo usan, **sigue necesitando su cuenta**: sin ella, esos asientos
no se pueden generar. Inactivarlo solo impide elegirlo en documentos nuevos.

Por eso el aviso los muestra aparte, marcados como **inactivos**, y dice dónde
poner la cuenta:

- **Forma de cobro/pago inactiva** → módulo **Formas de Cobros y Pagos**: editar
  la forma y llenar *Cuenta Contable — Cobros* o *— Pagos*.
- **Concepto de ingreso/egreso inactivo** → módulo **Opciones de Ingreso/Egreso**:
  editar el concepto y llenar *Cuenta contable*.

Los dos módulos permiten editar un registro inactivo sin volver a activarlo.

Ese último aviso conviene atenderlo antes de continuar: la sincronización genera
los asientos con las cuentas tal como estén configuradas, así que un concepto mal
apuntado se propaga a todos los documentos de golpe y el error solo se nota al
revisar el balance.

## Qué dice el aviso cuando quedan asientos sin generar

Al terminar la generación, el aviso dice **qué hay que configurar**, una línea por
cada sección de Configuración Contable, aunque sean
cientos de documentos con el mismo problema. Si a una sección le faltan varias
cuentas distintas, la línea dice en general «Configure las cuentas contables de
…».

Debajo de cada línea, en letra pequeña, va el **detalle exacto**: qué documentos
no se pudieron contabilizar, de qué **proveedor o cliente** son y **qué cuentas
faltan**, agrupados por motivo. Por ejemplo:

> Configure las cuentas contables de Adquisiciones de Compras.
> - Facturas de Compra 002-004-000042869, 001-001-000000015 · proveedores:
>   LATAMPARTS S.A., BRIZUELA ALMIRA FIDEL — falta: «subtotal factura de compras»,
>   «IVA compras tarifa 15%»
>
> Configure las cuentas contables de Nómina.
> - Egresos 001-101-000000018 — falta: «Sueldos por Pagar», «Anticipos y Descuentos»

Un egreso de **nómina** (concepto de tipo Rol) cancela cada parte en su propia
cuenta de Configuración Contable → Nómina: el pago de un rol mensual va a *Sueldos
por Pagar*; el de una quincena o semana y el de un **anticipo** a empleado, a
*Anticipos y Descuentos*; el **desembolso de un Préstamo Empresa**, a *Préstamos
Empresa por Cobrar* (o a *Descuentos* si esa cuenta no está configurada), y los
décimos, a su cuenta por pagar. Si el mismo egreso paga además facturas de compra,
esa parte va a la Cuenta por Pagar de las compras.

Si el detalle nombra **proveedores o clientes**, esos tienen cuentas propias: la
cuenta que falta se asigna en su fila de *Reglas por Proveedores* o *Reglas por
Clientes* (o en la General, que la complementa). Cuando el motivo no nombra una
cuenta, el detalle muestra el **motivo exacto** después de «— motivo:», por ejemplo
*— motivo: No se ha configurado ninguna cuenta para este asiento o los montos son
cero*. Solo los errores técnicos (de base de datos) no se muestran: quedan en el
registro del servidor para soporte.

Hay dos casos que **no son de configuración** y el aviso los distingue:

- **«… no cuadran aunque las cuentas estén configuradas»**: el importe total del
  documento no es subtotal + IVA + ICE (un impuesto que el asiento no contempla,
  o un comprobante con totales inconsistentes por más del tope de redondeo).
  Abra el documento y vaya a la pestaña **Asiento contable**: ahí se ve el
  mensaje exacto con el Debe, el Haber y la diferencia.
- **«… no tienen líneas con valor»**: el documento no tiene detalle o lo tiene en
  cero, así que no hay nada que contabilizar.

Y un caso en que la cuenta **sí está configurada pero no sirve**:

- **«Algunas cuentas configuradas en … ya no se pueden usar»**: la regla (General o
  del cliente/proveedor) apunta a una cuenta que se **eliminó** del Plan de Cuentas,
  que es de otra empresa o que ya no existe. En Configuración Contable se sigue viendo
  asignada, por eso parece que todo está bien. El detalle nombra la cuenta, por
  ejemplo *«1.1.02.01 - Clientes» (eliminada)*: reactívela en el Plan de Cuentas o
  elija otra cuenta en esa regla.

Otros ejemplos de líneas:

- Falta configurar la Cuenta por Pagar en Adquisiciones de Compras.
- Falta configurar la Cuenta por Pagar en algunos proveedores con cuentas propias
  (Adquisiciones de Compras).
- Las formas de pago «Cheque Pichincha», «Transferencia Produbanco» no tienen
  cuenta contable (Cobros y Pagos).
- Configure las cuentas contables de Nómina.

En las líneas de formas de cobro/pago y de conceptos de Ingresos/Egresos se
**nombran** los que usan los documentos que no se pudieron contabilizar (hasta
cinco, y cuántos más). Los **activos** van en una línea que lleva a su sección de
Configuración Contable; los **inactivos**, en otra que indica el módulo donde
asignarles la cuenta (ver *Formas de pago y conceptos inactivos que ya se usan*).
Por ejemplo:

- La forma de pago «Cheque Pichincha» no tiene cuenta contable (Cobros y Pagos).
- La forma de pago «Caja chica 2019» no tiene cuenta contable y está inactiva: por
  eso no aparece en Configuración Contable. Asígnele la cuenta en Formas de Cobros
  y Pagos (editar la forma → Cuenta Contable); aunque esté inactiva, hay documentos
  que ya la usan.

Al final, el aviso cierra con el total: **«Quedan pendientes N asiento(s) por
generar»**. Cuenta solo los asientos que de verdad se deben generar: no incluye
los módulos apagados en *Módulos que contabilizan*, ni los documentos sin valor
que contabilizar, ni los cobros o pagos de documentos de un módulo apagado. Si
usted interrumpió la generación, cuenta solo los módulos que alcanzaron a
revisarse.

Las líneas no llevan enlace: lo que se puede asignar ahí mismo está en las
pestañas de cada tipo de asiento (ver la sección siguiente); lo demás se configura
en **Configuración Contable**.

Además:

- **Lo que se resuelve solo no se pide dos veces.** Un egreso que paga compras que
  todavía no tienen asiento no genera una línea aparte: se arregla al configurar
  las compras, y el aviso lo menciona como nota informativa (en azul).
- **Lo que no es de configuración va como nota.** Un egreso con todos los
  cheques anulados, o con formas de pago en cero, no tiene nada que contabilizar
  y no aparece como pendiente.
- **Los módulos apagados no se reclaman.** Si en *Módulos que contabilizan* la
  empresa apagó un módulo, el aviso nunca pide configurar sus cuentas. Si un
  ingreso o egreso cobra o paga documentos de ese módulo, se menciona solo como
  nota informativa.
- **Los errores que no son de cuentas no se disfrazan.** Van sin enlace y dicen
  qué pasa:
  - Documentos de un período cerrado: reabra el período si deben contabilizarse.
  - Ingresos o egresos con una forma de cobro/pago que ya no existe: edítelos y
    elija la forma correcta.
  - Documentos a los que les falta un dato que el asiento necesita (valores o
    formas de cobro/pago).
  - Cualquier otro motivo de negocio se muestra tal cual. Solo un error técnico
    (de base de datos) pide comunicarse con soporte; el detalle exacto y los
    números de documento quedan en el registro del servidor.

## Asignar las cuentas que faltan desde el aviso, sin salir

Cuando a los asientos les faltan cuentas que se pueden identificar sin dudas, el
aviso se abre **en pestañas**:

- **General**: lo de siempre. Cuántos asientos se generaron, qué falta configurar
  (sin enlace), las notas informativas y cuántos quedan
  pendientes.
- **Una pestaña por tipo de asiento con pendientes**: *Ventas con Factura*,
  *Recibos de Venta*, *Adquisiciones de Compras*, *Cobros y Pagos* e *Ingresos y
  Egresos*. Cada una lleva un contador con los **registros** que todavía tienen
  alguna cuenta por configurar en la vista que se está mostrando (por ejemplo, 4 si
  son 4 proveedores, aunque a todos les falte la misma cuenta); cuando ya no queda
  ninguno, muestra un visto bueno.

### La tabla rápida de cada pestaña

Cada pestaña de tipo de asiento muestra una tabla delgada:

| Columna | Qué tiene |
|---|---|
| **Nombre** | Quién necesita la cuenta: un proveedor, un cliente, un ítem, un producto, una categoría o una marca (una fila por registro) |
| **Doc.** | Cuántos documentos están detenidos por esa fila |
| **Una columna por cuenta que falta** | Normalmente solo la del subtotal (gasto o costo en compras, ingreso en ventas). Si en ese tipo de asiento falta otra cuenta (por ejemplo, la cuenta por pagar), aparece otra columna |

En *Adquisiciones de Compras*, vista por proveedor, el nombre del proveedor (con el
ícono de una bolsa) se puede **pulsar**: abre una ventanita con lo que se le compró
en los documentos pendientes de contabilizar (los ítems más repetidos primero). Sirve
para saber qué cuenta asignarle: si compró diésel y gasolina, combustibles; si compró
mercadería, inventario. Se cierra con la X, con Esc o pulsando fuera.

En cada celda se escribe parte del código o del nombre de la cuenta y se elige de
la lista (también con las flechas y Enter). **La cuenta se guarda al elegirla**:
no hay botón de guardar. La celda queda en verde con la cuenta. Un «—» significa
que a esa fila no le falta esa cuenta.

Cada fila guarda la cuenta **solo para ese registro** (ese proveedor, cliente, ítem,
producto, categoría o marca). El aviso no asigna cuentas a la configuración
General: para que una cuenta valga para todos, configúrela en la General de
Configuración Contable.

### «Ver por»: la tabla sigue cómo contabiliza su empresa

Arriba de la tabla, **Ver por** elige qué filas mostrar: *Por proveedor* (o *Por
cliente*), *Por ítem*, *Por palabra clave* (solo compras), *Por producto*, *Por categoría* o *Por marca*. Solo
aparecen las opciones que tienen algo pendiente.

La pestaña se abre en la vista de **la dimensión que su empresa más usa en sus
reglas de Configuración Contable** para ese tipo de asiento. Si la mayoría de sus
reglas de compras son por categoría, la pestaña de compras se abre por categoría.
Si la empresa no tiene reglas por ninguna dimensión, se abre por proveedor (o por
cliente).
Se puede cambiar de vista en cualquier momento sin perder lo guardado.

| Tipo de asiento | Por tercero | Por línea del documento |
|---|---|---|
| Adquisiciones de Compras (compras y liquidaciones) | Proveedor | Ítem (por su nombre), palabra clave, categoría o marca |
| Ventas con Factura (facturas y notas de crédito) | Cliente | Producto, categoría o marca |
| Recibos de Venta | Cliente | Producto, categoría o marca |

Las filas por producto, categoría o marca solo aparecen si la empresa ya usa esa
dimensión en sus reglas. Las líneas sin producto (o con un producto sin categoría o
marca) no se pueden configurar por esa dimensión: se resuelven con la vista por
proveedor o cliente, o con la cuenta General de Configuración Contable.

Si un proveedor o cliente todavía no tenía cuentas propias, al guardarle una sus
documentos **dejan de repartirse por ítem o producto, categoría o marca**: desde ese
momento manda él, y lo que no configure en él se toma de la General.

### «Por palabra clave»: varios ítems con una sola cuenta (compras)

Cuando muchas líneas de compra quedan sin cuenta, ir ítem por ítem es lento. La
vista **Por palabra clave** de *Adquisiciones de Compras* junta en una fila los
ítems pendientes que comparten una palabra: *pollo — 12 ítems*. Cada ítem aparece
en una sola fila (primero la palabra que junta más ítems); los que no comparten
palabra con otro siguen en *Por ítem*.

- Al pulsar el nombre se ven los ítems de la fila y cuántos ítems y líneas de
  **toda la empresa** tomaría la regla.
- Al **elegir la cuenta** se crea la regla general por palabra clave «Pollo» (en
  *Configuración Contable → Reglas por palabra clave*) con esa cuenta, y esos
  ítems quedan resueltos. Desde ahí la regla se puede editar, apagar o eliminar.
- Si una regla que ya existe toma esos ítems pero le falta la cuenta de ese
  concepto, la fila es **esa regla** (*Regla «Combustibles»*) y la cuenta se guarda
  en ella: no se crea otra.
- Elegir la cuenta dos veces no crea dos reglas. Si la cuenta no corresponde al
  concepto, no se guarda ni la regla ni la cuenta.
### Formas de cobro y pago, conceptos de ingresos y egresos

Las pestañas *Cobros y Pagos* e *Ingresos y Egresos* listan las formas y los
conceptos sin cuenta, **también los inactivos** (marcados así), con su flujo y una
sola columna de cuenta. En una forma que sirve para cobros y pagos, la cuenta vale
para los dos.

### Volver a generar

Al terminar, pulse **Volver a generar**, debajo de las pestañas: el sistema vuelve a
generar los asientos pendientes y muestra el aviso actualizado.

### Tenga en cuenta

- **Solo completa lo que falta.** Si ese lugar ya tiene cuenta (por ejemplo, otro
  usuario la puso mientras tanto), no se reemplaza: el aviso lo dice abajo y el
  cambio se hace en Configuración Contable.
- **Las formas y los conceptos se reconocen por su nombre.** Si hay dos sin cuenta
  con el mismo nombre, no se ofrecen aquí: el sistema no puede saber cuál es.
- **Los conceptos atados a un módulo** (Compra, Liquidación, Factura de Venta,
  Recibo, Rol) toman su cuenta de la configuración de ese módulo y no se asignan
  aquí.
- **Ítems de compra**: solo se ofrecen los nombres que el sistema encuentra tal cual
  en las compras de esos documentos. Un nombre con comas no se puede reconocer y se
  configura en Configuración Contable.
- Las pestañas de cuentas aparecen solo a quien tiene permiso de **crear** en
  Configuración Contable. Sin ese permiso, el aviso muestra solo la pestaña
  General y las cuentas se configuran en Configuración Contable.
- Las cuentas de **IVA por tarifa**, las cuentas eliminadas del plan, los códigos de
  retención y los documentos descuadrados no se ofrecen aquí: se configuran en
  Configuración Contable o en la pestaña Asiento contable del documento.
- Cada tabla muestra hasta 25 filas. Las demás no se dibujan, pero cuentan en el
  contador de la pestaña y en el «Y N más»: aparecen al volver a generar después
  de asignar las primeras, o se configuran en Configuración Contable.
- Cada cuenta asignada queda registrada en el historial del sistema (quién, cuándo
  y desde el aviso).

## Documentos migrados sin asiento contable

Un documento que llegó desde el sistema anterior por la migración trae su
contabilidad del diario histórico migrado. Si el sistema anterior **nunca le hizo
asiento**, se trata como un documento de este sistema: aparece en el aviso de
asientos por generar y se genera igual que los demás.

Se genera solo si se cumplen las tres condiciones:

- El documento es una factura, recibo, nota de crédito, compra, ingreso, egreso
  o retención (de venta o de compra). Lo demás nunca se contabilizaba en el
  sistema anterior (consignaciones, retornos, cambios de producto, liquidaciones,
  importaciones) y no recibe asiento.
- El diario histórico migrado **no trae** su asiento. Si lo trae pero el
  documento no quedó enlazado, no se genera otro (lo duplicaría): vuelva a
  migrar la **Contabilidad** desde la fecha del documento y la migración lo enlaza.
- Su fecha **no está en un período contable cerrado**. Los de períodos cerrados
  quedan como vinieron.

Si el sistema anterior sigue en uso y más adelante se contabiliza ahí un
documento al que este sistema ya le generó asiento, la migración de Contabilidad
**no lo reemplaza**: lo informa en su resultado para que anule el que sobre.

Si un documento migrado necesita asiento por otra razón puntual, se registra a
mano desde su pestaña *Asiento contable*.

**Documentos que ya tienen su asiento migrado.** Cuando la migración de
contabilidad trae el diario del sistema anterior, deja cada documento enlazado a
su asiento histórico (es el asiento que se ve en la pestaña *Asiento contable*
del documento). Un documento así **nunca recibe un asiento automático**, sin
importar cómo haya llegado al sistema: ni por la generación en masa, ni al
abrir el módulo, ni al guardar el documento, ni desde **Regenerar** en Asientos
Contables o en Auditoría Contable. Esto cubre también a los documentos que ya
existían en este sistema antes de migrar (por ejemplo, facturas descargadas del
SRI) y que la migración solo enlazó con su asiento histórico: si su contabilidad
ya vino del sistema anterior, no se vuelve a generar. Al intentar guardar a mano
un asiento nuevo sobre uno de estos documentos, el sistema avisa cuál es el
asiento migrado para corregirlo ahí.

**Documentos migrados con su asiento sin enlazar.** A veces la migración trae la
factura (u otro documento) y su asiento histórico, pero no los enlaza: el asiento
está en la contabilidad y el documento no lo tiene. El cuadre del módulo lo muestra
como «Documento sin asiento». Ahora cuenta como pendiente y **Generar ahora** lo
**enlaza** con su asiento histórico, sin crear otro, cuando el asiento está vigente,
es de la misma empresa, tiene el mismo valor y no está enlazado a otro documento.
El aviso dice cuántos enlazó y cada enlace queda en la auditoría. Si el asiento no
coincide en valor, está anulado o ya pertenece a otro documento, no se enlaza: el
aviso lo lista para revisarlo desde la pestaña *Asiento contable* del documento.
Aplica a facturas, recibos, notas de crédito, compras, ingresos, egresos y
retenciones en compra.

**Cómo saber si un documento es migrado.** Se creó en bloque el día de la
migración (todos los de esa carga comparten fecha y hora de creación) y su fecha
de emisión es anterior. Si aparece en el aviso de "asiento por generar", es
porque se creó en este sistema o porque el sistema anterior nunca lo contabilizó.

## Diferencias de centavos

En documentos con impuestos, la base y el IVA pueden dejar diferencias de
centavos al redondear. El sistema las lleva automáticamente a la cuenta de
**Ajuste por redondeo** del concepto (se configura en Configuración contable).
Un descuadre mayor que un redondeo sí detiene el proceso: eso indica un error
real, casi siempre una cuenta sin asignar o un documento cuyos totales no
coinciden con sus líneas.

**Cuánto se tolera.** Hasta **5 centavos** en todos los documentos (hasta octubre
de 2026 eran 3; una factura de banco autorizada por el SRI con el total 4 centavos
por debajo de subtotal + IVA no se podía contabilizar). En **facturas de compra y
liquidaciones de compra** el margen crece con el tamaño del documento:
**1 centavo por cada línea con IVA**, con un mínimo de 5. Una factura de proveedor
de 20 líneas tolera hasta 20 centavos, porque el IVA sumado línea a línea puede
alejarse legítimamente del total de cabecera cuando el emisor redondea distinto.
El ajuste queda visible como una línea más del asiento, contra la cuenta de
redondeo, y nunca enmascara un descuadre de dólares.

Si el asiento de una compra sigue sin cuadrar, el mensaje muestra la diferencia y
el tope aplicado. Lo que hay que revisar es el documento: que el subtotal, el IVA
de las líneas y el importe total sean consistentes. Al volver a guardar la compra
el sistema recalcula los totales desde las líneas.

## Buscar y filtrar el listado

Arriba de la tabla hay un solo grupo: el botón del **embudo**, el cuadro de
búsqueda y el botón de columnas.

**Búsqueda libre.** Escriba cualquier cosa en el cuadro y el listado se filtra
solo, sin menús ni sugerencias. Busca en las columnas del asiento: comprobante,
fecha (como *31-07-2026* o *2026-07-31*), concepto y total. Además busca en las
observaciones, el usuario que lo registró y los **documentos y referencias de
sus líneas** (por ejemplo *Egreso 001-101-000000003* o *pago planilla*). Las
columnas **Tipo**, **Origen** y **Estado** no entran en la búsqueda libre: para
filtrar por ellas use la ventana de filtros. Las cuentas contables tampoco (casi
todo asiento usa Caja o Bancos): búsquelas en la pestaña *Búsqueda por detalle* o con el
filtro *Cuenta contable*. Puede escribir varias palabras en cualquier orden y no
importan mayúsculas ni tildes. El total también se encuentra escrito con coma
decimal (*1078,09* encuentra *1.078,09*). Para limpiar, borre el texto o pulse
Escape en el cuadro. Mientras busca, aparece un **círculo girando** al final del
cuadro y la tabla se ve atenuada. Si sigue escribiendo, la búsqueda anterior se
cancela y el listado muestra solo el resultado de lo último que escribió.

**Filtros.** Pulse el **embudo** para abrir la ventana con todos los criterios,
en dos pestañas. Llene los que necesite y pulse **Aplicar**; nada se aplica
hasta ese momento. La ventana solo se cierra con la X, Cancelar, Aplicar o
Limpiar filtros.

**Pestaña Asiento**:

| Bloque | Filtros |
|--------|---------|
| Documento | Fecha del asiento (con atajos *Hoy*, *Esta semana*, *Este mes*, *Mes pasado*, *Este año*), estado (contabilizado, borrador, anulado), tipo, N° comprobante, origen, usuario que registró, total (mínimo y máximo), cuadrado o descuadrado (Debe = Haber), editado a mano, fecha de registro, concepto, observaciones |
| Líneas | Cuenta contable (código o nombre) y referencia / documento: el asiento aparece si **alguna** de sus líneas coincide |

El selector *Origen* lista **todos** los módulos que generan asientos, con su
nombre (factura de venta, compra, ingreso, egreso, retenciones, notas de crédito y
débito, importación, traspaso, conciliación de tarjetas, consignación, retorno y
cambio de productos, facturación de consignación, rol de pagos, activos fijos,
declaraciones de IVA y de retenciones, ajuste asistido (IA), ajuste desde Estados Financieros, asiento manual y migración
del sistema anterior), aunque la empresa todavía no tenga asientos de alguno; si la empresa
tiene asientos con otro origen, también aparece, al final. Los selectores *Tipo* y
*Usuario que registró* listan solo lo que la empresa ya tiene en sus asientos.

Los asientos con origen **Ajuste asistido (IA)** los crea una persona desde una propuesta del
Asistente IA de Estados Financieros: son asientos de Diario normales (se editan, se duplican y se
contabilizan como cualquier otro) y en Observaciones dicen de qué propuesta vienen. Para verlos
todos, elija ese origen o busque `origen:ajuste_ia`.

Los asientos con origen **Ajuste desde Estados Financieros** los registra una persona a mano
desde el reporte de Estados Financieros (botón *Nuevo asiento* o ícono *Ajustar* de una cuenta).
También son asientos de Diario normales. Para verlos todos, elija ese origen o busque
`origen:ajuste_eeff`.

Si en el Mayor de Estados Financieros se usa **Reemplazar cuenta**, las líneas de los asientos
cambian de cuenta pero el asiento conserva su origen; los que vienen de documentos quedan
como **editados a mano** (el documento ya no los regenera). El historial del asiento muestra el
cambio y el motivo. Ver *Estados Financieros → Reemplazar una cuenta por otra desde el Mayor*.

**Pestaña Búsqueda por detalle** (lo que hay dentro del asiento). Es un único cuadro,
**Buscar libremente dentro de los asientos**: escriba una cuenta (código o
nombre), una referencia, un documento, un cliente, proveedor o empleado, un
centro de costo, un proyecto o un valor del Debe o Haber, y aparece la lista de
**cada línea que coincide** con el asiento al que pertenece (número, fecha y
estado). Un clic en la fila deja el listado mostrando solo ese asiento; el
ícono de la derecha lo abre directamente. Si usted no tiene acceso total al
módulo, solo ve líneas de los asientos que registró.

**Chips.** Cada filtro aplicado aparece como una etiqueta **dentro del cuadro de
búsqueda**. La **×** quita solo ese filtro, y con el cuadro vacío la tecla
**Retroceso** quita el último.

## Imprimir en PDF o Excel

Al abrir un asiento ya guardado aparece, debajo del título del modal, una barra
con dos botones:

- **PDF** (ícono rojo): descarga el asiento con su cabecera, el detalle de
  cuentas (con centro de costo, proyecto y documento/ref) y los totales de
  Debe y Haber. Si el asiento tiene muchas líneas, sigue en otras hojas con los
  títulos de las columnas repetidos.
- **Excel** (ícono verde): la misma información en una hoja de cálculo.

Estos botones no aparecen en un asiento nuevo sin guardar, porque todavía no
tiene número de comprobante.

## Duplicar un asiento de Diario

Los asientos de tipo **Diario** (los que se registran a mano) se pueden copiar
para no volver a escribir las mismas cuentas. Abra el asiento y, en la barra de
arriba, pulse **Duplicar**.

- Se pide la **fecha** y el **concepto** de la copia, precargados con los del
  original. **La copia no puede ser idéntica al original**: hay que cambiar al
  menos la fecha o el concepto (cambiar solo mayúsculas o espacios no cuenta).
- Al aceptar, el modal pasa a ser un asiento **nuevo** con las mismas líneas
  (cuentas, centro de costo, proyecto, documento/ref y valores). Puede
  ajustarlas antes de guardar; la copia no existe hasta que pulse **Guardar
  Asiento**, y recibe el siguiente número de comprobante.
- Si el original estaba anulado, la copia nace como asiento normal.
- El botón no aparece en los asientos generados por documentos (facturas,
  compras, ingresos, etc.): su contabilidad sale del documento. Tampoco sin el
  permiso de *Crear* en Asientos Contables.
- La copia queda registrada en la auditoría del sistema indicando de qué
  asiento proviene.

## Registrar los saldos iniciales a mano (asiento de apertura)

En un asiento **manual**, el campo **Tipo Comprobante** permite elegir **Diario** o
**Apertura (saldos iniciales)**:

1. Pulse **Nuevo** y elija **Apertura (saldos iniciales)**.
2. Ponga la fecha en que empieza, normalmente el 1 de enero.
3. Agregue los saldos: los activos en el Debe; los pasivos y el patrimonio en el Haber.
4. Pulse **Guardar Asiento**.

- La apertura solo lleva cuentas de **activo, pasivo y patrimonio**. Los ingresos, costos y
  gastos acumulados van en otro asiento, de tipo **Diario**.
- Si ya hay otra apertura en ese año, el sistema pide confirmar. Si la generó el **Cierre del
  Ejercicio**, no permite otra: duplicaría los saldos.
- Si registró los saldos como **Diario**, abra el asiento, cambie el tipo y guarde. Conserva
  su número de comprobante.
- El tipo importa en los estados de **Cambios en el Patrimonio** y de **Flujos de Efectivo**:
  con un Diario, los saldos iniciales salen como movimientos del año.
- El tipo no se puede cambiar en los asientos anulados, los migrados ni los que vienen de
  un documento o del cierre.

Con muchas cuentas conviene cargarlos desde Excel, como se explica a continuación.

## Cargar los balances de otro sistema desde Excel

Si la empresa llega de otro sistema con el año empezado, no basta con registrar los
saldos de hoy: faltarían los ingresos, costos y gastos de los meses anteriores, y los
balances de la Superintendencia de Compañías y del SRI saldrían incompletos. El botón
**Cargar balances** (junto al buscador, al lado del botón de columnas, con permiso de *Crear*) lo resuelve con dos
asientos:

| Asiento | Fecha | Qué lleva |
|---------|-------|-----------|
| **Apertura** | 1 de enero del año | El saldo inicial de activo, pasivo y patrimonio |
| **Diario** | Fecha del saldo final | El movimiento: saldo final menos saldo inicial de cada cuenta |

### Pasos

1. Pulse **Cargar balances** y **descargue la plantilla**: trae todas las cuentas de
   último nivel de su Plan de Cuentas.
2. Llene, en Debe o en Haber:
   - **Inicial**: los saldos al 31 de diciembre del año anterior. La utilidad de ese
     año va en una cuenta de patrimonio.
   - **Final**: el balance de comprobación a la fecha de corte (por ejemplo, 30 de
     septiembre si empieza en octubre), **antes del cierre**, con los ingresos,
     costos y gastos acumulados del año. No ponga la utilidad del período en el
     patrimonio: el sistema la calcula.
3. Suba el archivo, indique la **fecha del saldo final** y pulse **Revisar**. Se ven los
   asientos que se crearán, cada cuenta con su movimiento y la utilidad, para
   compararla con la del sistema anterior. Todavía no se graba nada.
4. Pulse **Crear asientos** y elija cómo quedan:
   - **Contabilizar ahora**: los saldos salen de inmediato en los balances.
   - **Dejar en borrador**: para revisarlos antes. Abra cada asiento y pulse **Guardar
     Asiento**: ahí queda contabilizado. Mientras esté en borrador no sale en los balances.

   Si la revisión mostró avisos (por ejemplo, que ya hay asientos en el año), la pregunta
   los repite: compruébelos antes de contabilizar.

### Tenga en cuenta

- Los dos balances deben **cuadrar**; si no, se muestra la diferencia y no se crea nada.
- Las cuentas van con el **código de este sistema**. Si a una cuenta le corresponden
  varias del otro sistema, repita la fila: se suman. Las cuentas de grupo no se toman.
- Si ya registró los saldos con un asiento (por ejemplo, en octubre), **anúlelo**: si no,
  se contarían dos veces. La revisión avisa cuando encuentra uno.
- **Mes a mes**: para que los reportes salgan por mes, repita la carga con el balance de
  cada mes. En el saldo inicial va el final del mes anterior y, desde el segundo mes, se
  desmarca **Crear el asiento de apertura**.
- El detalle de cada factura o gasto de esos meses no se carga: se entrega desde el
  sistema anterior. La cartera, los bancos y el inventario pendientes se cargan en
  *Saldos iniciales*.

## Ver el documento que originó el asiento

En la cabecera del asiento, junto al concepto, el campo **Documento origen**
dice de qué documento salió, con su número y el cliente o proveedor. Por ejemplo:
*Factura de compra 001-001-000123 · PROVEEDOR S.A.*, *Nota de crédito en compras …*,
*Nota de crédito en ventas …*, *Ingreso …*. En compras distingue el tipo de
comprobante (factura, nota de crédito, nota de débito, nota de venta, etc.). Los
asientos escritos a mano dicen *Asiento manual (sin documento)*; los de nómina,
declaraciones o migrados muestran el nombre de ese proceso.

Cuando el asiento nace de un documento (factura de venta, compra, ingreso,
egreso, nota de crédito/débito, retención, liquidación de compra, importación,
consignación, etc.), la misma barra muestra el botón **Ver Documento**: abre
una ventana de solo lectura con el documento completo, sin salir del asiento.
El botón no aparece en asientos manuales (tipo Diario) ni en los generados por
nómina, activos fijos, declaraciones o traspasos, porque esos procesos no
tienen un documento individual con tercero que mostrar.

## Saldo inicial y saldo final de cada cuenta en el asiento

Al abrir un asiento **contabilizado** de producción, el detalle muestra al final,
después del botón para quitar la línea, una columna angosta **Saldos** con un
botón (ícono de calculadora) en cada línea. Al hacer clic se abre un recuadro
con dos valores de la cuenta de esa línea; se cierra al volver a hacer clic, al
hacer clic fuera o al cambiar un monto.

**Saldo inicial**: el saldo que tenía la cuenta **justo antes** de este asiento.
Es el mismo valor que el **Mayor** muestra en la fila anterior a este asiento:
parte de la última apertura del ejercicio, suma lo registrado hasta ese día y,
del mismo día, lo que se registró antes que este asiento. El saldo va según la
naturaleza de la cuenta (activos, costos y gastos en positivo al debe; pasivos,
patrimonio e ingresos en positivo al haber).

**Saldo final**: el saldo de la cuenta **después** del asiento: el saldo inicial
más lo que mueven todas las líneas de esa cuenta en el asiento. Si la cuenta
aparece en varias líneas, todas muestran el mismo saldo final. Se calcula con el
Debe y el Haber que hay en pantalla al hacer clic, así que se ve cómo quedaría la
cuenta antes de guardar. Es el mismo saldo que muestra el Mayor
tras este asiento.

Los saldos solo se consultan en pantalla: el **PDF** y el **Excel** del asiento
no los llevan; muestran Cuenta, Centro Costo, Proyecto, Documento/Ref, Detalle,
Debe y Haber.

Los saldos son solo informativos: no se editan ni se guardan, y el botón se
puede usar aunque el asiento esté en solo lectura. La columna **Saldos** no
aparece en un asiento nuevo, en borrador, anulado, de pruebas ni en la copia de
un asiento duplicado. Si en una línea se cambia la cuenta, su botón queda
desactivado porque los saldos ya no corresponden.

## Asientos de cierre y apertura del ejercicio

Los asientos con origen *Cierre del ejercicio* (CI-) y *Apertura del ejercicio* (AP-) los
genera el módulo **Cierre del Ejercicio**.

- **Apertura (AP-)**: se pueden cambiar sus cuentas y sus líneas (pasar un saldo a otra
  cuenta, repartirlo en dos) sin revertir el cierre. La fecha, el tipo y los totales deben
  quedar iguales y el asiento debe seguir contabilizado.
- **Cierre (CI-)**: no se edita.
- **Ninguno de los dos se anula desde aquí.** Para cambiar los saldos se revierte el cierre
  en ese módulo y se genera de nuevo.

## Errores frecuentes

- **"El asiento no cuadra: Debe …, Haber …, diferencia …"** o **"El asiento no
  está cuadrado"**: no se guardó. El mensaje muestra el total del Debe y del
  Haber; la diferencia le dice qué línea falta o sobra.
- **"El asiento duplicado no puede ser idéntico al original"**: al duplicar,
  cambie la fecha o el concepto de la copia.
- **"El asiento debe contener al menos un detalle de cuenta"**: falta añadir
  líneas.
- **"El asiento no cuadra con el documento"**: la cartera del asiento (o su total
  Debe) dejó de coincidir con el importe del documento. Revise la línea que
  cambió; si el ajuste es correcto, confirme con "Guardar de todos modos".
  En una **nota de crédito de compra** la cuenta por pagar va al **Debe** (es
  el reverso de la compra), y así se compara.
- **"El asiento no tiene ninguna línea con la cuenta de cartera configurada"**:
  falta la línea de la cuenta por cobrar/pagar del documento. Agréguela y
  vuelva a guardar.
- **No veo la pestaña "Asiento contable" en el documento**: no tiene permiso de
  *Ver* sobre Asientos Contables. Se asigna en `/config/permisos-modulos`.
- **Veo la pestaña pero no puedo escribir en ella**: tiene *Ver* pero no
  *Modificar* sobre Asientos Contables.
- **Al escribir la cuenta en una línea no aparece ninguna sugerencia** (y por eso
  no se puede corregir el asiento): basta con poder *Ver* Asientos Contables o el
  Plan de Cuentas. Antes hacía falta, sin avisarlo, permiso sobre el Plan de Cuentas.
- **Corregí el asiento y al reguardar el documento volvió a cambiar**: ya no
  ocurre. Desde que un asiento se guarda a mano queda marcado y el sistema no lo
  regenera. Si lo que quiere es justo lo contrario, use **Restaurar automático**.
- **"Aún no se ha generado el asiento contable"**: el documento todavía no está
  contabilizado. Guárdelo (o genere la contabilidad) y vuelva a la pestaña.

- **"El saldo inicial / final no cuadra"** (al cargar balances): en la plantilla, las
  diferencias de las columnas H e I deben quedar en cero.
- **"Ya hay un asiento de apertura en el año"** (al cargar balances): anúlelo o, si es
  correcto, desmarque *Crear el asiento de apertura*.

## Historial de cambios

- **1.76** (28-12-2026) — Ya no se puede guardar un asiento sin cuadrar, ni siquiera como borrador. La única excepción son los hechos directamente desde Estados Financieros. Antes, al guardar descuadrado un asiento contabilizado pasaba a borrador y dejaba de sumar en los balances.
- **1.75** (23-12-2026) — En los asientos manuales se puede elegir el tipo **Diario** o **Apertura (saldos iniciales)**, también para corregir uno ya guardado. Al guardar se comprueba que el asiento sea de la empresa activa.
- **1.74** (23-12-2026) — **Cargar balances** pregunta al crear si los asientos se contabilizan de una vez o quedan en borrador.
- **1.73** (23-12-2026) — El botón **Cargar balances** pasa junto al buscador, al lado del botón de columnas.
- **1.72** (23-12-2026) — Nuevo botón **Cargar balances**: con un Excel de saldos iniciales y finales crea en borrador el asiento de apertura y el del movimiento del año, para empresas que llegan de otro sistema con el año empezado.
- **1.71** (23-12-2026) — Corregido el **PDF** de los asientos con muchas líneas: desde la segunda hoja las filas salían unas encima de otras. Ahora continúa en las hojas que hagan falta, con los títulos de las columnas en cada una, y sale más rápido.
- **1.70** (20-12-2026) — Las líneas pueden cambiar de cuenta con **Reemplazar cuenta** desde el Mayor de Estados Financieros (con deshacer); los asientos de documentos quedan editados a mano.
- **1.69** (20-12-2026) — Nuevo origen **Ajuste desde Estados Financieros** para los asientos registrados a mano desde el reporte de Estados Financieros.
- **1.68** (19-12-2026) — Nuevo origen **Ajuste asistido (IA)** para los asientos creados desde una propuesta del Asistente IA de Estados Financieros (antes salían como asiento manual).
- **1.67** (17-12-2026) — Estados Financieros y Balance de Comprobación avisan los asientos del rango cuyo Debe no coincide con su Haber. El aviso de **Generar ahora** ya no manda a configurar cuentas cuando las reglas arman un asiento descuadrado con todas las cuentas puestas: indica corregirlo a mano en la pestaña *Asiento contable* del documento.
- **1.66** (17-12-2026) — **Generar ahora** enlaza los documentos migrados cuyo asiento del sistema anterior estaba en la contabilidad sin enlazar (antes quedaban fuera del aviso y el cuadre los veía sin asiento); los que no coinciden se listan para revisar. Estados Financieros y Balance de Comprobación avisan de las facturas, notas de crédito y notas de débito de venta en borrador dentro de las fechas.
- **1.65** — Las columnas **Saldo inicial** y **Saldo final** del detalle se reemplazan por una sola columna **Saldos** al final, con un botón que muestra ambos saldos al hacer clic. El PDF y el Excel del asiento ya no llevan las columnas de saldo.
- **1.64** — Pestaña **Asiento contable** de los documentos: la lista de cuentas que aparece al escribir ahora flota sobre el modal, pegada al campo (debajo, o encima si abajo no cabe). Antes se abría dentro de la tarjeta del asiento y quedaba recortada.
- **1.63** — El Excel del asiento muestra también el **Saldo inicial** y el **Saldo final** de cada cuenta (solo asientos contabilizados de producción).
- **1.62** — El PDF del asiento muestra también el **Saldo inicial** y el **Saldo final** de cada cuenta (solo asientos contabilizados de producción).
- **1.61** — Columna **Saldo final** en el detalle del asiento: saldo de cada cuenta después del asiento, recalculado al editar el Debe o el Haber.
- **1.60** — El detalle del asiento muestra la columna **Saldo inicial**: el saldo de cada cuenta justo antes del asiento, igual que en el Mayor (solo asientos contabilizados de producción).
- **1.59** — El aviso de asientos pendientes tiene la vista **Por palabra clave** en *Adquisiciones de Compras*: junta los ítems sin cuenta que comparten una palabra y, al elegir la cuenta, crea la regla general por palabra clave (o completa la regla que ya los toma).
- **1.58** — En el detalle del asiento, las líneas con valor y **sin cuenta contable** se ven en rojo hasta que se les elige una cuenta.
- **1.57** — Facturas de venta: el aviso ya no pide la cuenta de un concepto que la factura no tiene (pedía «Propina en venta» en facturas sin propina, también junto a la cuenta que de verdad faltaba). Una factura completamente en cero no se cuenta como pendiente, y si no le queda nada que registrar el aviso lo dice como nota informativa.
- **1.56** — En la pestaña *Adquisiciones de Compras* ya no está la columna «Compró»: al pulsar el nombre del proveedor se abre una ventanita con lo que se le compró en los documentos pendientes.
- **1.55** — En las pestañas del aviso de asientos pendientes ya no está la fila «Todos — en la General»: cada fila es un registro (proveedor, cliente, ítem, producto, categoría o marca) y la cuenta se guarda solo para él; para una cuenta General, Configuración Contable. El contador de cada pestaña cuenta los registros pendientes, no las cuentas. En compras, la columna «Compró» muestra qué se le compró a cada proveedor en los documentos pendientes. Las líneas de la pestaña General ya no llevan el enlace «Configurar».
- **1.54** — El aviso de asientos pendientes se abre en pestañas: «General» con lo de siempre y una por tipo de asiento (Ventas con Factura, Recibos, Adquisiciones de Compras, Cobros y Pagos, Ingresos y Egresos). Cada una tiene una tabla delgada (nombre, documentos y la cuenta que falta) que guarda la cuenta al elegirla, con la fila «Todos — en la General» y la vista «Ver por» (proveedor, cliente, ítem, producto, categoría o marca), que se abre según cómo contabiliza la empresa. Reemplaza las filas resumen de la versión 1.53.
- **1.53** — El aviso que queda al terminar de generar asientos pendientes permite **asignar ahí mismo** las cuentas que faltan, sin abrir Configuración Contable, y **volver a generar**: en compras y liquidaciones (en la General, solo para el proveedor o solo para un ítem de compra), en facturas, notas de crédito y recibos de venta (en la General o solo para el cliente), en formas de cobro y pago y en conceptos de ingresos y egresos (también inactivos). Cuando a muchos les falta la misma cuenta, una fila resumen la asigna en la General a todos de una vez. También en Estados Financieros, Balance de Comprobación y Mayores.
- **1.52** — El asiento de **apertura del ejercicio** se puede editar para cambiar sus cuentas (misma fecha y mismos totales), sin revertir el cierre. El de cierre sigue sin editarse.
- **1.51** — El aviso que queda al terminar de generar asientos pendientes tiene el botón **Descargar PDF**: entrega la lista completa de lo que falta configurar (documentos, terceros y cuentas) para imprimirla, descargarla o verla, sin volver a generar solo para leer el aviso. También en Estados Financieros, Balance de Comprobación y Mayores.
- **1.50** — Notas de crédito de compra: el cuadre contra el documento mide la cuenta por pagar en el **Debe**, donde la lleva su asiento. Antes la buscaba en el Haber y avisaba «la cartera del asiento es 0.00» con el asiento bien armado.
- **1.49** — Campo *Documento origen* en la cabecera del asiento: tipo de documento (factura de compra, nota de crédito en compras o en ventas, ingreso, etc.), número y tercero.
- **1.48** — El buscador de cuentas del asiento (en este módulo y en la pestaña *Asiento contable* de los documentos) funciona con permiso sobre Asientos Contables, aunque el usuario no tenga acceso al Plan de Cuentas. Antes no mostraba ninguna cuenta y el asiento no se podía editar.
- **1.47** — Si a un documento le faltan cuentas contables para su asiento, la pestaña *Asiento contable* ya no muestra el error en rojo: indica en gris que el asiento se generará automáticamente cuando la configuración esté completa, y no se anota en *Errores del sistema*. Aplica a facturas, recibos, notas de crédito y débito, compras, reembolsos, importaciones, ingresos, egresos, inventario y consignaciones.
- **1.46** — Al generar, un documento que ya tenía asiento y sigue pendiente (costo de venta sin
  cuenta) ya no se cuenta como generado: queda en *Quedan pendientes* con la cuenta que falta y
  el producto, categoría o marca que no la tiene. Los productos sin categoría/marca se resumen
  en una línea con tres ejemplos y «y N productos más».
- **1.45** — Los ingresos y egresos sin ningún cobro/pago con monto (o con todos los cheques
  anulados) ya no aparecen como asientos pendientes.
- **1.44** — Los documentos con fecha en un período contable cerrado ya no se cuentan como
  pendientes ni se generan, en todos los módulos (antes solo los migrados); el aviso informa
  cuántos quedaron fuera. Tampoco cuentan para los avisos de conceptos y formas de cobro/pago
  sin cuenta, costo de venta pendiente ni consignaciones sin asiento.
- **1.43** — En el modal del asiento, una línea con un centro de costo o proyecto **inactivo** lo muestra como «(inactivo)» en lugar de dejar el campo vacío; antes, guardar el asiento lo borraba sin aviso.
- **1.42** — La pestaña **Asiento contable** de los documentos (compras,
  ventas, ingresos, egresos, etc.) permite elegir el centro de costo y el
  proyecto de cada línea. Solo se aceptan los de la propia empresa.
- **1.41** — Los asientos que generan los documentos se registran con el centro
  de costo y el proyecto de cada cuenta vigentes a la fecha del asiento
  (excepto cierre y apertura del ejercicio). Desde el Plan de Cuentas se pueden
  completar las líneas vacías de los asientos ya registrados.
- **1.40** — Al elegir la cuenta de una línea se precarga el centro de costo y el
  proyecto que la cuenta tiene para la fecha del asiento (Plan de Cuentas, por
  periodo). No pisa lo que la línea ya tenía.
- **1.39** — Los documentos **migrados que el sistema anterior nunca contabilizó**
  vuelven a aparecer como asientos por generar y se generan como los demás, salvo
  que el diario histórico traiga su asiento o que su fecha esté en un período
  cerrado. La migración de Contabilidad ya no reemplaza el asiento que este
  sistema le generó a un documento: lo informa para revisar el duplicado.
- **1.38** — El aviso de asientos sin generar distingue la cuenta **configurada pero
  eliminada** del Plan de Cuentas (o de otra empresa) y la nombra; antes decía
  «Configure las cuentas contables de …» aunque la regla se viera completa. Una factura
  en cero se informa como «sin líneas con valor». Si el motivo no nombra una cuenta, el
  detalle muestra el motivo exacto, y una línea del asiento sin cuenta dice de qué
  concepto es.
- **1.37** — Los asientos del **Cierre del Ejercicio** (cierre al 31-12 y apertura al 01-01)
  no se pueden editar ni anular desde Asientos Contables; se revierten desde su módulo.
- **1.36** — El asiento de **facturas de compra** ya contabiliza el **ICE** (al
  Debe, con la cuenta *ice factura compra* de Adquisiciones de Compras, que existía
  en Configuración Contable pero no se usaba); antes una factura con ICE
  descuadraba por ese valor. El tope de redondeo sube de 3 a 5 centavos. Y el
  aviso de asientos pendientes ya no reporta como «Falta configurar cuentas … en
  proveedores con cuentas propias» un asiento que **no cuadra** por el importe
  del documento ni un documento **sin líneas con valor**: dice lo que es y remite
  a la pestaña Asiento contable del documento. Ver *Qué dice el aviso cuando
  quedan asientos sin generar*.
- **1.35** — El detalle de cada línea tiene su propia columna **Detalle** en el
  modal del asiento (editable), en el PDF y en el Excel. Antes solo se veía
  *Documento/Ref*, así que el detalle por línea de los asientos migrados y de
  los generados por los módulos no se mostraba, y en un asiento de diario no
  había dónde escribirlo. Ver *Columnas Documento/Ref y Detalle*.
- **1.34** — Los egresos de nómina que pagan un **anticipo** a empleado o el **desembolso de un
  Préstamo Empresa** ya generan su asiento (a *Anticipos y Descuentos* y a *Préstamos Empresa por
  Cobrar*). Antes no se contabilizaban y el aviso pedía «Sueldos por Pagar», «Anticipos y
  Descuentos» aunque estuvieran configuradas.
- **1.33** — Un asiento ya no se genera si alguna línea del documento se quedó sin cuenta
  contable (antes se omitía esa línea y el asiento cuadraba igual, perdiendo la venta sin aviso).
  El aviso de pendientes nombra el producto y la cuenta que faltan.
- **1.32** — El aviso de asientos pendientes vuelve a decir exactamente qué falta: debajo de
  cada línea muestra los documentos, de qué proveedor o cliente son y qué cuentas faltan.
- **1.31** — El aviso de conceptos de Ingresos/Egresos sin cuenta también se limita a los que ya
  se usan en documentos (activos o inactivos), igual que el de formas de cobro/pago.
- **1.30** — Formas de cobro/pago y conceptos de Ingresos/Egresos **inactivos** que ya se usan
  y no tienen cuenta: el aviso los separa y dice dónde configurarlos (Formas de Cobros y Pagos u
  Opciones de Ingreso/Egreso), porque en Configuración Contable no aparecen.
- **1.29** — El aviso de formas de cobro/pago sin cuenta solo incluye las activas y usadas en
  documentos que se contabilizan; cuando quedan asientos sin generar, nombra las formas
  y marca las inactivas.
- **1.28** — En la ventana de filtros, la pestaña *Detalles* se llama ahora
  **Búsqueda por detalle**, y la ventana ya no tiene barra de desplazamiento
  vertical propia: se muestra completa.
- **1.27** — El aviso de asientos sin generar dice **qué configurar** (una línea
  por sección, sin cifras) en lugar de contar documentos por módulo, y cada línea
  enlaza directo a la sección de Configuración Contable donde falta la cuenta.
  Distingue cuando la cuenta falta en algunos proveedores o clientes con cuentas
  propias. Los cobros/pagos que dependen de otro documento sin asiento y los
  documentos sin valor que contabilizar pasan a ser notas informativas. No pide
  configurar módulos apagados en *Módulos que contabilizan*. Se retira el
  desplegable con el detalle por documento. Al final indica cuántos asientos
  quedan pendientes por generar.
  Un ingreso, egreso o retención al que le faltan las cuentas de los dos lados (por
  ejemplo, la forma de pago y la cuenta por pagar) ya no queda sin asiento en silencio:
  el aviso dice qué cuentas faltan, en vez de «error inesperado».
- **1.26** — Nuevo botón **Duplicar** en los asientos de tipo Diario: copia las
  líneas a un asiento nuevo, exigiendo cambiar la fecha o el concepto para que
  no quede idéntico al original.

- **1.25** — El botón **PDF** del documento pregunta ahora si se quiere
  **Imprimir** (abre el cuadro de impresión con el documento ya cargado),
  **Descargar** o **Ver** en otra pestaña. Ver la guía *Descargar archivos*.

- **1.24** — Corregido: al generar asientos pendientes, algunos documentos que ya tenían asiento fallaban con «transacción abortada», un mensaje que no decía el motivo. Pasaba cuando la base de datos no tenía todavía alguna columna opcional (por ejemplo, la marca de asiento editado a mano). Ahora esos documentos se procesan normalmente.
- **1.23** — Corregido: la generación de asientos pendientes podía quedarse indefinidamente en «Generando asientos… Preparando…» mientras otro usuario trabajaba en Compras, Ingresos, Egresos, Notas de Crédito/Débito, Retenciones, Liquidaciones o Consignaciones (y, mientras esperaba, podía dejar lentos esos módulos para los demás). Ahora arranca de inmediato. Si un paso no responde en 3 minutos, la ventana lo avisa en lugar de quedarse esperando; lo generado hasta ese momento se conserva.
- **1.22** — En el modal del asiento, Retroceso y Supr vuelven a borrar un carácter a la vez; antes vaciaban el campo completo de una sola pulsación. Al editar el texto de la cuenta de una línea, la cuenta elegida se suelta y hay que volver a escogerla de la lista.
- **1.21** — La búsqueda libre del listado es mucho más rápida: medido con 150.000 asientos, de 1,6 a 4 segundos por búsqueda pasa a entre 0,01 y 0,6 segundos, y las palabras que aparecen en casi todos los asientos (por ejemplo *factura*), a 1 o 2 segundos. Encuentra exactamente lo mismo que antes. Requiere correr `database/20260923_busqueda_trigram_asientos.sql`.
- **1.20** — En el modal del asiento, las columnas *Centro Costo* y *Proyecto* se ocultan cuando la empresa no tiene centros de costo o proyectos activos.
- **1.19** — En facturas y recibos de venta guardados que aún no tienen asiento, la vista previa de la pestaña *Asiento contable* se arma con los datos reales del documento: ahora muestra el Costo de Ventas y el Inventario, el IVA por tarifa y el reparto por categoría, igual que el asiento que se registrará. Antes se calculaba con los importes de la pantalla y el costo salía siempre en 0 (o aparecía «El asiento no cuadra»).
- **1.18** — La búsqueda del listado y la de la pestaña *Detalles* son mucho más rápidas con muchos asientos: medido con 200.000 asientos, la búsqueda libre pasa de 7 a 33 segundos a entre 1,5 y 3 segundos, y en *Detalles* lo que aparece poco (un número de documento, un monto) pasa de hasta 40 segundos a entre 1 y 1,5 segundos. Encuentran lo mismo que antes; además, el total ahora también se encuentra escrito con coma decimal. Mientras se busca, el resto del sistema ya no queda esperando, y una búsqueda nueva cancela la anterior. El selector *Origen* de la ventana de filtros lista todos los orígenes con su nombre, aunque la empresa todavía no tenga asientos de alguno.
- **1.17** — Los **cambios de productos migrados** no reciben asiento por ninguna vía: ni en la generación en masa, ni desde Auditoría Contable, ni al abrir su pestaña *Asiento contable* (que ahora lo indica), ni al cambiarles el estado. Antes se les podía generar, aunque el sistema anterior no contabilizaba los cambios. Los que ya lo recibieron se detectan y se quitan (eliminación lógica) con `database/diagnosticos/20260916_cambios_migrados_con_asiento.sql`.
- **1.16** — Nuevo buscador del listado: el cuadro ya no despliega sugerencias;
  lo que se escribe se busca en las columnas del asiento (salvo Tipo, Origen y
  Estado) y en observaciones, usuario y documentos/referencias de las líneas.
  Los filtros pasan a una **ventana propia** (botón del embudo, se aplican con
  *Aplicar*) con dos pestañas: **Asiento** (criterios nuevos: estado borrador,
  tipo y origen como listas de lo usado, usuario, cuadrado/descuadrado, editado
  a mano, fecha de registro, observaciones, cuenta contable y referencia de las
  líneas) y **Detalles**, un cuadro de **búsqueda libre dentro de las líneas**
  (cuenta, referencia, tercero, centro de costo, proyecto, valores) que dice a
  qué asiento pertenece cada coincidencia. El filtro por tipo ya no distingue
  mayúsculas (*VENTAS* y *ventas* son el mismo tipo). Nueva sección *Buscar y
  filtrar el listado*.
- **1.15** — Un documento que ya está enlazado a su asiento migrado del sistema anterior no vuelve a recibir asiento automático por ninguna vía (generación en masa, apertura del módulo, guardado del documento, Regenerar en Asientos o Auditoría). Antes solo se protegían los documentos que la migración había insertado; los que ya existían y solo se enlazaron (p. ej. facturas descargadas del SRI) recibían un segundo asiento y quedaban duplicados.
- **1.14** — Los documentos migrados ya no se revisan: se retiran el aviso azul de "migrados sin asiento" y el botón **Generar asientos a los migrados**. Lo que vino de la migración sin asiento queda así; solo se revisan los documentos creados en este sistema.
- **1.13** — El aviso al abrir el módulo indica el módulo y los números de los documentos migrados sin asiento, no solo la cantidad.
- **1.12** — Las consignaciones migradas (y sus retornos, cambios y facturaciones) quedan fuera del aviso de migrados sin asiento y del botón de generar: el sistema anterior no las contabilizaba.
- **1.11** — Botón **Generar asientos a los migrados** en el aviso de documentos migrados sin asiento: genera, previa confirmación de que la migración de contabilidad ya se volvió a correr, los asientos de los migrados que el sistema anterior nunca contabilizó. Queda en la auditoría.
- **1.10** — Aviso de documentos migrados sin asiento contable: nota informativa (azul) al abrir los módulos contables y en el resumen de la generación en masa, con la cantidad por módulo y los documentos. No los genera; explica cómo resolverlo (re-migrar contabilidad o registrar el asiento desde el documento).
- **1.9** — El margen de redondeo en facturas y liquidaciones de compra ya no es fijo: 1 centavo por línea con IVA, mínimo 3. El mensaje de descuadre indica el tope aplicado y pide revisar los totales del documento.
- **1.8** — La pestaña llega también a consignaciones de venta, retornos y cambios de producto: ahí la vista previa se puede completar a mano para registrar el asiento junto con el documento cuando falta alguna cuenta. En roles de pago la pestaña sigue siendo de solo lectura (muestra el asiento calculado del empleado, no uno registrado).
- **1.7** — El asiento se puede corregir y guardar desde la pestaña *Asiento
  contable* del propio documento, con las mismas validaciones del Libro Diario.
  La pestaña solo aparece con permiso de ver Asientos Contables y solo se edita
  con permiso de modificar. Un asiento corregido a mano deja de regenerarse al
  reguardar el documento; se vuelve al automático con **Restaurar automático**.
- **1.6** — El aviso de cuadre contra el documento se actualiza en vivo al editar
  (montos, cuenta de la línea o líneas quitadas) y también se muestra al abrir el
  asiento de un documento que todavía no se ha contabilizado.
- **1.5** — Al editar el asiento de un documento, el modal muestra el total de ese
  documento y avisa si el asiento deja de reflejarlo; se puede guardar igual
  confirmando, salvo que falte la línea de la cuenta por cobrar/pagar.
- **1.4** — Corregido: el botón **Guardar Asiento** aparecía apagado y no dejaba
  registrar ni actualizar el asiento desde el modal.
- **1.3** — Cada módulo genera en segundo plano los asientos que le faltan al abrirlo, sin mostrar mensajes.
- **1.2** — Al sincronizar asientos, el resumen previo avisa también de las
  cuentas configuradas con una naturaleza que no corresponde al concepto, antes
  de generar los asientos.
- **1.1** — Botones de impresión en PDF y Excel del asiento, y botón para ver
  el documento origen (factura, compra, egreso, etc.) sin salir del modal.
- **1.0** — Versión inicial.
