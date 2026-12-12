---
titulo: Formas de cobro y pago
resumen: Medios por los que entra o sale el dinero: efectivo, bancos, tarjetas y anticipos.
categoria: Tesorería
ruta_modulo: modulos/formas_cobros_pagos
tipo: modulo
visibilidad: todos
etiquetas: formas de pago, formas de cobro, efectivo, caja, banco, tarjeta, payphone, anticipo, transferencia, cheque, orden, ordenar formas de pago, primera forma de pago, orden en ingresos, orden en egresos, saldo, mostrar saldo, ocultar saldo, saldo disponible, saldo de caja, saldo del banco, mueve dinero, monetario, no monetario, otros, cruce, compensación, nuvei, bancaria, cuentas bancarias, datos bancarios, número de cuenta, a qué cuenta depositar, depósito, enviar cuenta al cliente, pdf cuentas bancarias, copiar cuenta, buscar forma de pago, filtrar formas de pago, filtros, embudo
version: 2.0
orden: 70
estado: activo
---

Las **formas de cobro y pago** son los medios por los que el dinero entra o sale:
la caja, cada cuenta bancaria, las tarjetas, los anticipos. Cada una lleva su
propio saldo y su cuenta contable.

Son la base de los ingresos, los egresos y los traspasos: todo movimiento de
dinero indica por qué forma pasó.

## Tipos

El tipo determina cómo se comporta la forma de pago y si **mueve dinero** (entra o
sale de caja o bancos):

| Tipo | Uso | ¿Mueve dinero? |
|------|-----|----------------|
| Efectivo | Caja física | Sí |
| Bancaria | Cuenta bancaria: transferencias, depósitos, cheques | Sí |
| Tarjeta | Cobro con tarjeta presente (datáfono). Sirve para cobros y pagos | Sí |
| Payphone | Cobro en línea. **Solo para ingresos** | Sí |
| Nuvei | Cobro en línea con enlace de pago. **Solo para ingresos** | Sí |
| Anticipo | Dinero entregado por adelantado, que después se aplica a documentos | **No** |
| Otros | Cruces, compensaciones y demás formas que no pasan por caja ni bancos | **No** |

La separación entre **Tarjeta** y **Payphone** es deliberada: una es la tarjeta
física en el local y la otra el cobro en línea, y no se comportan igual.

### Formas que no mueven dinero

Al elegir el tipo, debajo del selector se indica si **mueve dinero**; en el
listado, las formas que no lo mueven llevan el ícono ⊘ (círculo tachado) junto a su
tipo. Lo que se cobra o paga con ellas **no suma** como entrada o salida de dinero
en el **Reporte de Ingresos y Egresos** (indicador *No monetario*, filtro *Solo
monetarios*):

- **Anticipo**: el dinero entró (o salió) cuando se registró el anticipo; aplicarlo
  a una factura no es dinero nuevo, y contarlo otra vez lo duplicaría.
- **Otros**: no pasa por caja ni bancos.

Si una forma que sí mueve dinero quedó como **Otros**, cámbiele el tipo al que
corresponda (Efectivo, Bancaria…): de lo contrario el reporte no la contará como
dinero.

## Anticipos

Una forma de pago de tipo **anticipo** no tiene un saldo bancario: acumula lo
entregado por adelantado (por un cliente o a un proveedor) y se va consumiendo a
medida que se aplica a documentos.

Su saldo es lo recibido menos lo ya aplicado. Por eso una forma de tipo anticipo
no sirve como origen de un traspaso.

## Buscar y filtrar formas de pago

El cuadro de búsqueda encuentra lo que escriba en cualquier columna del listado:
nombre, tipo, aplica en, banco y número de cuenta, y las cuentas contables de
cobros y de pagos.

El **embudo** junto al cuadro abre la ventana de filtros:

| Sección | Filtros |
|---|---|
| Forma de pago | Nombre, tipo, aplica en (ingresos, egresos o ambos), muestra saldo (sí / no) y estado (activo / inactivo) |
| Banco y cuentas contables | Banco / cuenta, cuenta contable de cobros y cuenta contable de pagos |

Los filtros que use a diario se pueden **fijar** en la barra del buscador; ver
[Filtros fijos en la barra del buscador](../guias/filtros-fijos-buscador.md).
El PDF y el Excel salen con los mismos filtros.

## Orden y saldo en Ingresos y Egresos

Al registrar un ingreso o un egreso, la forma de cobro o pago se elige de una
lista. Dos campos de la forma deciden cómo aparece en esa lista:

| Campo | Qué hace |
|-------|----------|
| **Orden** | Posición de la forma en la lista: **1** es la primera. Las formas sin orden van al final, por nombre. Es opcional y admite un número entero de 1 a 9999 |
| **Mostrar saldo** | Marcado, el saldo actual de la forma se ve junto a su nombre (*Pichincha — $350.00*) y, al elegirla, debajo de la lista (*Saldo disponible*). Desmarcado, la forma aparece solo con su nombre |

En una forma de tipo **Anticipo**, el saldo que se ve es el del cliente o
proveedor elegido en el documento; **Mostrar saldo** también lo oculta.

Por ejemplo, para que el banco más usado salga primero y la caja segunda, basta
con poner **Orden 1** al banco y **Orden 2** a la caja: las demás formas siguen
después, en orden alfabético. Dos formas con el mismo número se ordenan por
nombre entre sí.

Las formas existentes empiezan **sin orden y con el saldo visible**, así que la
lista se ve igual que antes hasta que se configuren. Los dos campos aparecen
también en el listado del módulo, en las columnas **Orden** y **Saldo**, y se
puede ordenar por ellas.

Estos campos solo cambian lo que se **muestra** al registrar Ingresos y Egresos:
no alteran el saldo, ni la contabilidad, ni el orden de las formas en otros
módulos (Compras, Traspasos, punto de venta…), que siguen listándolas por nombre.

## Enviar las cuentas bancarias a un cliente

Cuando un cliente pregunta **a qué cuenta depositar o transferir**, el botón
**Cuentas** (junto a PDF y Excel) arma el mensaje con los datos bancarios de la
empresa, listo para enviar.

1. Pulse **Cuentas**. Se abre una ventana con las cuentas bancarias de la empresa.
2. En **Cuentas a incluir**, desmarque las que no quiera enviar. El mensaje se
   rearma solo.
3. Si hace falta, ajuste el texto en **Mensaje para el cliente**.
4. Pulse **PDF** para obtener una hoja con el **logo y el nombre de la empresa** y
   las cuentas marcadas, lista para imprimir, descargar o ver y enviarla al
   cliente. O pulse **Copiar** y pegue el texto donde quiera enviarlo (WhatsApp,
   correo, chat…).

El PDF lleva solo las cuentas marcadas, con el banco, el tipo y el número de cada
una, y debajo el titular, el RUC y el correo. El logo es el del establecimiento
(o el del punto de emisión, si solo se cargó ahí); sin logo, sale el nombre de la
empresa centrado.

El mensaje incluye, por cada cuenta, el banco, el tipo de cuenta y el número, y al
final el **titular** (razón social de la empresa), su **RUC** y su correo.

Aparecen las formas que cumplen todo esto:

- son de tipo **Bancaria** y están **activas**;
- aplican a **Ingresos** (o a ambos);
- tienen banco y **número de cuenta**.

Dos formas que comparten la misma cuenta física (p. ej. *Cheques Pichincha* y
*Transferencias Pichincha*) salen **una sola vez**. Para usar el botón basta el
permiso de **ver** el módulo; no modifica nada.

## Cuenta contable

Cada forma de pago apunta a una cuenta contable. Es lo que hace que un cobro en
efectivo y uno por banco terminen en cuentas distintas sin que nadie lo indique
en cada documento.

La cuenta se pide **separada por flujo**: *Cuenta Contable — Cobros* y *Cuenta
Contable — Pagos*. Solo aparece la de los flujos marcados en **Aplica para**: una
forma que solo aplica a Ingresos pide una sola cuenta. Al elegir la cuenta de un
flujo, se propone la misma en el otro si allí todavía no hay ninguna — lo normal
es que el dinero entre y salga por la misma cuenta —, y basta cambiarla si en su
empresa no es así.

Cada flujo es independiente: cambiar la cuenta de Cobros no cambia la de Pagos.
Y **dejar un flujo sin cuenta lo deja realmente sin cuenta** — no hereda la del
otro —, así que un cobro por esa forma quedará sin la contrapartida del dinero
mientras siga vacía.

**Es la misma cuenta que se administra en
[Configuración Contable](configuracion-contable.md), en el bloque *Cobros y
Pagos*.** No son dos configuraciones distintas: lo que se cambia aquí se ve allá
y al revés, y la columna del listado muestra siempre la cuenta que la
contabilidad va a usar de verdad. Antes esta pantalla mostraba y guardaba una
cuenta propia que Configuración Contable podía estar sobrescribiendo, así que
podía verse una cuenta y contabilizarse otra.

**Formas inactivas: la cuenta se pone aquí.** Configuración Contable solo lista
las formas **activas**. Si una forma inactiva ya se usó en ingresos, egresos,
traspasos o conciliaciones y no tiene cuenta, esos asientos no se pueden generar,
y el aviso de asientos pendientes lo indica nombrando la forma. Para resolverlo,
edítela aquí (se puede sin volver a activarla) y llene su *Cuenta Contable*.

Al crear una empresa, las formas por defecto nacen **sin cuenta**, porque en ese
momento todavía no existe el plan de cuentas. Se les asigna sola al pulsar
**Cargar Plan Modelo** en [Plan de cuentas](plan-cuentas.md): Efectivo recibe
Caja General, y las dos de Anticipos sus cuentas de anticipo. **Tarjeta,
Payphone y Nuvei quedan a propósito sin cuenta**: por esas vías el dinero no
entra al instante ni por su valor nominal (llega con la liquidación del
procesador, ya neta de comisión), así que la cuenta se decide por empresa y se
asigna aquí a mano. Mientras no la tengan, un cobro por esas vías genera un
asiento sin la contrapartida del dinero.

**Una cuenta de tipo Banco/Cheque no puede compartirse con una forma que no
sea bancaria.** [Conciliación Bancaria](control-bancario.md) arma el mayor de una
cuenta bancaria filtrando directamente por esa cuenta contable, sin importar
qué forma de pago se usó. Si una forma de **Efectivo**, **Tarjeta** u otro tipo
no bancario reutiliza la cuenta de un banco, sus movimientos se mezclan en la
conciliación de ese banco como si fueran transacciones bancarias reales. El
sistema bloquea el guardado en ese caso con el mensaje "Esa cuenta contable ya
está asignada a...". Sí es válido que **dos formas bancarias** (Banco y
Cheque) compartan la misma cuenta: representan la misma cuenta física vista
por dos medios (p. ej. "Cheques Pichincha" y "Transferencias Pichincha").

## Errores frecuentes

- **"No se puede eliminar esta forma de cobro/pago porque ya registra movimientos en: …"**:
  una forma que ya se usó no se puede eliminar, en ningún módulo (Ingresos, Egresos,
  Traspasos, Conciliación Bancaria, Impresión de Cheques, Saldos Iniciales, Conciliación de
  Cobros y de Tarjetas, Transferencias, Payphone, Nuvei). El mensaje dice dónde se usa.
  Si ya no la necesita, desactívela: deja de ofrecerse en los formularios y sus
  movimientos siguen visibles en los reportes.
- **No aparece al registrar un cobro**: puede estar inactiva, o ser de un tipo que
  no admite esa operación (Payphone no admite egresos).
- **Al registrar un ingreso o egreso, una forma no muestra su saldo**: tiene
  desmarcado **Mostrar saldo**. Edítela y márquelo.
- **"El orden debe ser un número entero entre 1 y 9999, o dejarse vacío."**: el
  campo **Orden** solo admite enteros de 1 a 9999. Déjelo vacío si esa forma no
  necesita una posición fija.
- **"No se pudo determinar el saldo de la forma de pago de origen"** en un
  traspaso: es de tipo anticipo o está inactiva.
- **Los cobros van a la cuenta contable equivocada**: revise la cuenta asignada a
  esa forma de pago.
- **"Esa cuenta contable ya está asignada a..."**: está intentando guardar una
  forma no bancaria (Efectivo, Tarjeta...) con la misma cuenta contable que ya
  usa una forma de tipo Banco o Cheque. Elija una cuenta distinta para la forma
  no bancaria, o si en realidad es un movimiento de banco, cambie su tipo a
  Banco y complete los datos bancarios.
- **En Conciliación Bancaria aparecen movimientos que no son del banco** (de una
  forma Efectivo/Tarjeta, etc.): la causa es la anterior pero ya sucedida —
  edite esa forma de pago y cambie su cuenta contable a una que no sea la del
  banco (o conviértala a tipo Banco si de verdad corresponde a esa cuenta).

- **El botón Cuentas dice que no hay cuentas bancarias para mostrar**: ninguna forma
  cumple las condiciones. Revise que la forma del banco sea de tipo **Bancaria**,
  esté activa, aplique a **Ingresos** y tenga banco y número de cuenta.
- **El titular o el RUC del mensaje no son correctos**: salen de los datos de la
  empresa; corríjalos allí.

## Historial de cambios

- **2.0** — El buscador del listado pasa al diseño estándar: embudo con filtros (tipo, aplica en, muestra saldo, estado, banco y cuentas contables de cobros y pagos) y filtros fijos en la barra; el texto libre busca también en tipo y cuentas contables.
- **1.9** — Nuevo botón **Cuentas**, junto a PDF y Excel: arma el mensaje con los datos de las cuentas bancarias de la empresa (banco, tipo, número, titular y RUC) para sacarlo en **PDF con el logo de la empresa** o copiarlo como texto, y enviarlo al cliente que pregunta a qué cuenta depositar.
- **1.8** — Cada tipo indica si **mueve dinero**: el modal lo muestra debajo del selector y el listado marca con un ícono las formas que no lo mueven (Anticipo y Otros). El Reporte de Ingresos y Egresos usa esa marca para separar lo no monetario de la entrada y salida de dinero. Se agregan Bancaria y Nuvei a la tabla de tipos.
- **1.7** — Se documenta que la cuenta de una forma **inactiva** que ya se usa se asigna
  desde este módulo (Configuración Contable solo muestra las activas).
- **1.6** — La dirección del navegador queda limpia al buscar, cambiar de página u
  ordenar el listado; la búsqueda y la página se conservan al recargar.
- **1.5** — Una forma de cobro/pago con movimientos ya no se puede eliminar aunque
  solo se haya usado fuera de Ingresos y Egresos (traspasos, Conciliación Bancaria, cheques,
  saldos iniciales, conciliaciones, transferencias, Payphone, Nuvei). El aviso dice en
  qué módulos se usa y sugiere desactivarla.
- **1.4** — Dos campos nuevos en la forma: **Orden**, la posición en la lista de
  formas al registrar Ingresos y Egresos (las que no tienen orden van al final,
  por nombre), y **Mostrar saldo**, que decide si esa lista muestra el saldo de la
  forma junto a su nombre. El listado del módulo suma las columnas *Orden* y
  *Saldo*. Las formas existentes quedan sin orden y con el saldo visible, como
  hasta ahora. Nueva sección *Orden y saldo en Ingresos y Egresos*.
- **1.3** — La cuenta contable de la forma pasa a pedirse **separada por flujo**
  (Cobros y Pagos) y es la misma que administra Configuración Contable: lo que se
  cambia en una pantalla se ve en la otra. El listado muestra ahora dos columnas
  —*Cta. Contable (Cobros)* y *Cta. Contable (Pagos)*— con la cuenta que la
  contabilidad usa de verdad. Antes esta pantalla mostraba y guardaba una cuenta
  propia que la configuración contable podía estar sobrescribiendo: se podía ver
  una cuenta y contabilizarse otra, y el cambio hecho aquí no tenía efecto.
- **1.2** — La carga del plan modelo ahora asigna sola la cuenta de las formas
  por defecto (Efectivo y las dos de Anticipos). Tarjeta, Payphone y Nuvei
  siguen sin cuenta a propósito.
- **1.1** — Nueva validación: una forma NO bancaria ya no puede guardar la
  misma cuenta contable que una forma de tipo Banco/Cheque (causaba que sus
  movimientos aparecieran mezclados en Conciliación Bancaria).
- **1.0** — Versión inicial.
