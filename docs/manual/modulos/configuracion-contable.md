---
titulo: Configuración contable
resumen: Qué cuentas usa cada tipo de documento al generar su asiento automático.
categoria: Contabilidad
ruta_modulo: modulos/configuracion-contable
tipo: modulo
visibilidad: admin
etiquetas: configuracion contable, palabra clave, items sin regla, que falta por configurar, items que van a la general, descripciones sin regla, que me falta, lineas sin cuenta, armar regla con palabras, aplicar a compras ya contabilizadas, rehacer asientos, corregir asientos de compras, cuenta equivocada en asientos anteriores, gasolina en diesel, regenerar asientos, a que proveedores se aplica la regla, proveedores de la regla, lista de proveedores, por que no se aplica, reglas por palabra clave, sugerencias de palabras, palabras frecuentes, sugerir reglas, cuenta probable, ocultar sugerencia, crear regla desde el aviso, cuenta por descripcion, cuenta por nombre del item, combustibles, gasolina, cuentas por documento, asiento por empleado, un asiento por empleado, un solo asiento del rol, asiento general de nomina, asiento del rol mensual, asiento automatico, parametrizacion, ventas, compras, cierre, tipo de produccion, bien, servicio, filtro por año, periodo, listado de proveedores, listado de clientes, cobros y pagos, ingresos y egresos, forma de pago, cuenta bancaria, efectivo, misma cuenta en los dos bloques, formas hermanas, cheques y transferencias, mismo banco, numero de cuenta, nomina, rol de pagos, prestamo quirografario, prestamo hipotecario, prestamo empresa, prestamos iess, cuentas opcionales, fondos de reserva pagados en rol, decimo mensualizado, fondos de reserva por pagar iess, planilla iess, ingresos no gravados, costo de ventas, costo de venta, inventario, asiento sin costo, no sale el costo, cuenta de iva del cliente, reglas por cliente, buscar proveedor, buscar cliente, buscar ficha, filtrar fichas, muchos proveedores, cuentas faltantes, modulos que contabilizan, apagar asientos, no generar asientos, no contabilizar, desactivar contabilidad, interruptor, consignaciones sin asiento, aviso de asientos pendientes, asientos pendientes en el balance, proveedores sin cuentas, clientes sin cuentas, productos sin cuentas, pendientes de configurar, retenciones en venta, retenciones en compra, retencion de renta, no aparecen las retenciones, codigo de retencion, catalogo de retenciones sri, codigo ats, codigo del anexo, retencion mal asignada, codigo de retencion no existe, en que documento esta el error, retencion con codigo invalido, sugerencias, sugerir cuentas, proveedores que compran lo mismo, copiar cuentas de otro proveedor, misma cuenta para varios proveedores, gasolineras, proveedores parecidos, por que se sugiere, cuentas del proveedor de origen, porcentaje de coincidencia, elegir proveedor de origen, asignar en bloque, asignacion masiva, que compra cada proveedor, proveedores que no compran lo mismo, quitar proveedor de la seleccion, marcar pagina sin buscador, varios proveedores a la vez, varios items a la vez, seleccionar todos, marcar varios, misma cuenta a muchos, solo sin cuenta propia, copiar de general a varios, reemplazar cuentas, subtotal de compras, cuenta de gasto del proveedor, mostrar las demas cuentas, ver todas las cuentas, tipo de asiento no aparece, falta tipo de asiento en el selector, modulo apagado, personalizar asiento contable, tabla de proveedores, detalle de compras, cuenta de subtotal por proveedor, recibos de venta, copiar configuracion de facturas, recibos con otras cuentas, recibo sin asiento, igualar recibos y facturas, ajustes de inventario, asiento de ajustes, sobrante de inventario, faltante de inventario, merma, perdida de inventario, baja de inventario, iva al gasto, iva en compras al gasto, iva no deducible, cuenta de gasto en el iva, iva como costo, centro de costo en el buscador, proyecto en el buscador, ver centro de costo de la cuenta, produccion, cuentas de produccion, productos en proceso, materia prima, producto terminado, mano de obra aplicada, costos indirectos aplicados, merma anormal, orden de produccion, asignar categoria, asignar marca, producto sin categoria, producto sin marca, red contable, cuentas propuestas por la red, propuesta de cuenta, cuentas para asientos
version: 1.55
orden: 5
estado: activo
---

Esta pantalla es la que hace que la contabilidad funcione sola. Define **qué
cuentas del plan usa cada tipo de documento** al generar su asiento: qué cuenta
se debita al facturar, cuál se acredita al cobrar, dónde va el IVA, dónde el
costo de ventas.

Sin esto configurado, los documentos no generan asiento.

## Cómo está organizado

Cada tipo de operación (venta con factura, compra, cobro, pago, traspaso,
consignación, cierre del ejercicio…) tiene su configuración con las cuentas que
necesita.

El selector **Seleccionar Tipo de Asiento** solo lista los tipos que la empresa usa:
los que tienen algún registro en su módulo (por ejemplo, *Suscripciones - Devengo*
aparece cuando hay al menos una suscripción) o que ya tienen alguna cuenta
configurada. *Cierre del Ejercicio* aparece siempre. Si llega desde otra pantalla
con un tipo de asiento ya elegido (por ejemplo, desde Configuración de Producción),
el tipo pedido se muestra aunque no cumpla esa regla.

Al pulsar **Configurar**, la tarjeta **Configuración para: …** trae un recuadro
**Cómo funciona** con la ayuda **de ese tipo de asiento**: qué documento lo
genera, qué cuentas pide, qué reglas específicas admite y qué pasa si falta una
cuenta. Cambia al elegir otro tipo.

## De lo general a lo específico

Las cuentas se resuelven por **especificidad**: si una entidad concreta —un
producto, un cliente, una forma de pago— tiene su propia cuenta configurada, esa
manda sobre la configuración general.

Dicho al revés: la configuración general es el valor por defecto, y lo que se
configura en la ficha concreta lo sobreescribe. Es lo que permite que casi todo
funcione con una configuración única y solo las excepciones necesiten atención.

En **Ventas con Factura** (incluye Notas de Crédito, que reusan la misma
configuración) y **Recibos de Venta**, el orden exacto de la cascada es:

1. **Cliente** — si el cliente del documento tiene reglas, todo el documento se
   contabiliza con sus cuentas; lo que no le configuró pasa directo a General.
2. **Producto → Categoría → Marca** — solo si el documento no tiene cliente con
   reglas. Cada línea usa la cuenta de su producto; si no tiene, la de su
   categoría; si no, la de su marca.
3. **Tipo de Producción (Bien / Servicio)** — solo para las líneas que no
   resolvieron cuenta en el paso anterior. Es la dimensión menos específica
   (solo existen dos valores posibles), por eso se evalúa al final, justo antes
   de caer a General.
4. **General** — lo que ningún nivel anterior resolvió.

Qué cuenta como «el cliente tiene reglas»: solo las cuentas que se le asignaron
en ese mismo tipo de asiento. Su **cuenta de IVA por tarifa** no cuenta (el IVA
tiene su propia cascada) ni tampoco las reglas que tenga en otro tipo de asiento,
por ejemplo en Recibos de Venta.

En **Adquisiciones de Compras** (y Liquidaciones de Compra, que usan la misma
configuración) la cascada es:

1. **Proveedor** — si el proveedor tiene cuentas propias, toda la compra va a sus
   cuentas, salvo las líneas que tome una **regla por palabra clave de ese mismo
   proveedor** (ver *Reglas por palabra clave*).
2. Si el proveedor no tiene cuentas propias, cada línea busca, en este orden:
   **Ítem exacto** (la descripción idéntica) → **Palabra clave** → **Categoría** →
   **Marca**.
3. **General** — lo que ningún nivel anterior resolvió.

### Costo de Ventas e Inventario

El costo sale del kardex de cada producto, así que estos dos conceptos se
resuelven **siempre por línea** (Producto → Categoría → Marca → Tipo de
Producción → General), aunque el cliente tenga reglas propias y aunque la
factura lleve descuento. La única excepción es que el propio cliente tenga
configurado Costo de Ventas o Inventario: entonces manda su cuenta para ese
concepto.

Si ninguna regla que aplique al producto tiene cuenta de costo, el asiento se
genera **sin** el costo. Lo mismo ocurre si solo una de las dos cuentas (Costo de
Ventas o Inventario) resuelve y la otra no: el bloque de costo entra completo o
no entra.

## Cómo se leen las reglas por entidad

Las reglas por **Proveedor, Cliente, Producto (o Ítem de compra), Categoría,
Marca y Tipo de Producción** se muestran en una **tabla** (ver la sección
siguiente). Las de **Empleado** siguen en **tarjetas** (ver *Tarjetas: Empleado*).

En los dos formatos, cada cuenta se edita en un campo donde se escribe o se busca
la cuenta. El campo dice de un vistazo cómo está ese concepto hoy:

- **Con cuenta propia**: muestra la cuenta asignada a esa entidad y, al lado, el
  botón para quitarla.
- **Vacío con la nota gris `General: …`**: la entidad no tiene cuenta propia, pero
  la configuración General resuelve ese concepto. La nota trae el código y el
  nombre de esa cuenta (por ejemplo `General: 1.1.4.01.001 - IVA en compras`); si
  no cabe entera, se lee completa al pasar el mouse sobre el campo. No hay nada
  que hacer, salvo que se quiera una cuenta distinta para esta entidad en concreto.
- **Vacío con la nota roja `sin cuenta` y el borde rojo**: no hay cuenta ni en
  esta ficha ni en la General. Esos son los que hay que atender: dejan el asiento
  incompleto.

Cada cuenta **se guarda sola** al elegirla de la lista, sin botón de guardar; si
se borra el contenido del campo, esa cuenta se quita.

Las reglas de un proveedor o de un cliente también se pueden ver y editar desde su
propia ficha, en la pestaña **Contable** de los módulos *Proveedores* y *Clientes*
(y de cualquier pantalla que abra esa ficha, como Compras, Liquidaciones o
Facturas de Venta). Es la misma regla: lo que se cambie en un lado se ve en el otro.

## Tablas de reglas: Proveedores, Clientes, Productos, Categorías, Marcas y Tipo de Producción

Al abrir la regla se listan **todas las entidades con movimiento**, sin tener que
agregarlas antes:

| Regla | Qué lista |
|---|---|
| Por Proveedores (compras) | Proveedores con compras o liquidaciones de compra |
| Por Clientes (ventas o recibos) | Clientes con facturas (o con recibos, en *Recibos de Venta*) |
| Por Productos, en ventas o recibos | Productos vendidos en esos documentos |
| Por Productos, en compras | Los **ítems** de las compras y liquidaciones (por su descripción) |
| Por Categorías y Marcas | Todas; con un año elegido, solo las de productos con movimiento ese año |
| Por Tipo de Producción (ventas o recibos) | Siempre las dos filas: **Bien** y **Servicio** |

La regla por Tipo de Producción se aplica según la clasificación Bien/Servicio del
producto de cada línea, solo cuando esa línea no resolvió cuenta por Producto,
Categoría ni Marca. Como son solo dos filas, no tiene buscador, año ni páginas, y
no admite cuentas de IVA por tarifa.

Primero salen las que **todavía no tienen cuenta propia en las columnas de la
tabla** y después las que ya la tienen; cada grupo, en orden alfabético (de la A
a la Z). Se muestran de 25 en 25 (flechas abajo para cambiar de página). Arriba
están el **buscador**, el selector de **año** y el interruptor **Solo sin cuenta
propia**, que deja solo las filas que todavía no tienen cuenta en las columnas; en
Proveedores, además, el botón **Sugerencias**. Cada fila tiene una casilla para
asignar una cuenta a varias a la vez (ver la sección siguiente).

Cada fila tiene:

- **El nombre** (con RUC, identificación o código cuando lo hay). Si tiene más
  cuentas propias que las de las columnas, lo indica (*+N personalizada(s)*).
- **Las cuentas que normalmente cambian** en esa regla, una por columna:

| Regla | Columnas |
|---|---|
| Por Proveedor | Subtotal de la compra (gasto o costo) |
| Por Cliente (ventas o recibos) | Subtotal (cuenta de ventas) |
| Por Producto, Categoría, Marca o Tipo de Producción, en ventas o recibos | Subtotal, Costo de Ventas e Inventario |
| Por Ítem de compra, Categoría o Marca, en compras | Subtotal de la compra e Inventario |

- **Detalle de compras** (proveedores) o **Detalle de ventas** (clientes): lo que
  se le ha comprado o vendido, según el año elegido, para decidir la cuenta.
- **Copiar de General**: le pone de una vez las cuentas de la configuración
  General en los conceptos que aún no tenga. No pisa lo que ya esté asignado.
- **Personalizar asiento contable** (debajo del nombre): despliega debajo de la
  fila **las demás cuentas** (cuenta por cobrar o por pagar, descuento, ICE,
  propina, IVA por tarifa, redondeo…) en dos columnas, Debe y Haber, para cambiar
  las que hagan falta. Ahí mismo está **Quitar todas sus cuentas**, que la devuelve
  a la configuración General (pide confirmación). Solo afecta al tipo de asiento
  que se esté viendo: si el mismo producto tiene reglas en Compras, esas se
  conservan.

Las entidades sin movimiento no aparecen en la tabla. Las cuentas de un proveedor
o cliente sin documentos se pueden poner desde la pestaña **Contable** de su ficha.

## Asignar una cuenta a varias filas a la vez

En las tablas de Proveedores, Clientes, Productos (o Ítems de compra), Categorías
y Marcas se puede poner **la misma cuenta a muchas filas de una sola vez**, en
lugar de elegirla fila por fila. Ejemplo: todas las gasolineras al gasto de
*Combustibles*.

1. Filtre lo que quiere configurar: escriba en el buscador (por ejemplo
   `gasolinera`), elija el año si hace falta y active **Solo sin cuenta propia**
   para trabajar solo sobre lo pendiente.
2. Marque las casillas de las filas. La casilla del encabezado marca **toda la
   página**.
   - En **Proveedores**, la casilla del encabezado y «Seleccionar los N…» solo
     funcionan **después de escribir algo en el buscador** (por ejemplo
     `gasolinera`). El nombre de un proveedor no dice qué le vende, y marcar la
     primera página tal como se abre le pondría la misma cuenta a proveedores que
     no tienen nada en común. Fila por fila se puede marcar siempre.
3. Aparece una barra azul encima de la tabla. Si lo filtrado ocupa más de una
   página, use **Seleccionar los N que coinciden con el filtro** para incluirlas
   todas, no solo las 25 visibles.
4. En la barra elija el **concepto** (las columnas de la tabla: Subtotal,
   Inventario, Costo de Ventas…; si hay una sola, ya está elegida) y busque la
   **cuenta**. El buscador ofrece solo cuentas de la naturaleza que admite ese
   concepto.
5. Pulse **Asignar**. Antes de guardar, el sistema muestra qué va a pasar:
   - las filas **sin cuenta propia** en ese concepto reciben la cuenta;
   - las que **ya tienen esa misma cuenta** no cambian;
   - las que **ya tienen otra cuenta se dejan como están**. Para cambiarlas
     también, marque **Reemplazar también esas N** (puede ver cuáles son y qué
     cuenta tienen hoy).

   En **Proveedores**, la confirmación muestra además **qué se le compra a cada
   uno** (sus ítems más frecuentes, de las compras y liquidaciones de la empresa):
   - Si la mayoría compra lo mismo (por ejemplo *gasolina*), lo dice; los que no
     compran nada de eso salen **primero y en amarillo**, y el botón **Quitar los
     que no encajan** los desmarca de una vez.
   - Si ninguna palabra se repite en la mayoría, avisa que **estos proveedores no
     compran lo mismo**.
   - Los proveedores sin compras registradas se indican aparte: no se puede saber
     qué venden.
   - Cada proveedor tiene su casilla: **desmarque** los que no deban llevar la
     cuenta y solo se asigna a los que quedan marcados.

En la misma barra, **Copiar de General** hace lo mismo que el botón de cada fila,
pero para todas las seleccionadas: a cada una le pone las cuentas de la
configuración General que todavía no tenga, sin cambiar ninguna ya puesta.

Detalles:

- Se aplica **exactamente lo filtrado**: con «Seleccionar los N…», el sistema
  vuelve a calcular la lista con el mismo buscador, año y *Solo sin cuenta propia*.
- Cambiar el buscador, el año o el interruptor **quita la selección**, para no
  aplicar sobre una lista que ya no se ve. **Quitar selección** la limpia a mano.
- Hasta **2.000 filas** por vez. Si son más, acote con el buscador o el año.
- Repetir la misma asignación no duplica nada: lo que ya tiene esa cuenta no cambia.
- Queda registrado en el historial del sistema (*ASIGNAR CUENTA EN BLOQUE* o
  *COPIAR GENERAL EN BLOQUE*), con la cuenta anterior de lo que se reemplazó.
- Como cualquier cambio de esta pantalla, se aplica a los documentos que se
  contabilicen **desde ahora**; los asientos ya generados no cambian.
- Reemplazar cuentas exige, además del permiso de crear, el de **modificar**.
- No está en Tipo de Producción (solo tiene dos filas) ni en las tarjetas de Empleado.

## Reglas por palabra clave (compras)

Sirven para no configurar ítem por ítem lo que se reconoce por **una palabra de la
descripción**. Ejemplo: una regla *Combustibles* con las palabras `gasolina`,
`diesel`, `extra`, `super` y `ecopais` manda al gasto de combustibles todas las
líneas de compra que digan *GASOLINA EXTRA*, *DIESEL PREMIUM*, *Gasolina Super 95*…,
de cualquier proveedor, incluidas las que todavía no se han comprado nunca.

Están en el acordeón **Reglas por Palabra Clave**, solo en *Adquisiciones de
Compras*. Se aplican también a las **Liquidaciones de Compra**.

### Cómo coincide una palabra

- Por **palabra completa**: `extra` coincide con *GASOLINA EXTRA* pero no con
  *HUEVO EXTRAGRANDE*.
- Sin importar **mayúsculas ni tildes**: `cafe` coincide con *Café molido*.
- Se admiten **frases**: `papel higienico` coincide con *PAPEL HIGIÉNICO x 4*.
- Basta **una** de las palabras de la lista.
- **Excluir**: si la descripción tiene alguna de esas palabras, la regla no se
  aplica (por ejemplo `aceite`, para que *ACEITE EXTRA VIRGEN* no vaya a
  combustibles).
- Cada palabra lleva de 2 a 60 caracteres: letras, números, espacios y `. - / &`,
  y empieza y termina en letra o número. Hasta 100 palabras por lista.

### Crear una regla

1. Pulse **Nueva regla**.
2. Escriba el **nombre** (por ejemplo *Combustibles*) y las **palabras**: cada una
   se agrega con Enter o con coma. Opcional: palabras para **Excluir**, un
   **proveedor** (la regla solo vale para sus compras) y la **prioridad**.
3. Mientras escribe, la **Vista previa** muestra con qué ítems de las compras
   registradas coincide, cuántas líneas cambiarían y, aparte, los que coinciden
   pero **no cambian** y por qué (tienen regla de ítem exacto, los gana otra
   regla, su proveedor tiene cuentas propias) y los que quita *Excluir*. Si elige
   un año en el acordeón, la vista previa cuenta solo ese año.
   La pestaña **Ítems sin regla**, al lado, muestra lo que todavía falta (ver
   *Ítems sin regla: qué falta por configurar*).
4. Opcional: la **cuenta de Subtotal / Gasto**, para dejarla lista al guardar.
5. **Guardar**. Las demás cuentas (Inventario, Por pagar, IVA por tarifa…) se
   ponen en la tabla, como en cualquier otra regla: en las columnas o en
   **Personalizar asiento contable**, y **Copiar de General** funciona igual.

En la tabla, cada regla muestra sus palabras, el proveedor, la prioridad y su
**cobertura**: cuántas líneas, ítems y proveedores de las compras coinciden. Si
otra regla le gana en algunas líneas, lo dice en rojo («3 línea(s) las gana
«Pollo»»).

### ¿A qué proveedores se aplica?

El botón **Proveedores** de cada regla en la tabla (con el número de proveedores,
por ejemplo *Proveedores 33*) abre una ventana con **la lista de esos
proveedores** (nombre y RUC o cédula). También se abre con **Ver proveedores**,
junto a la *Vista previa* en la ventana de editar la regla; ahí muestra la regla
**tal como está guardada** (guarde primero si cambió las palabras). Para cada
proveedor:

- **Líneas** e **ítems** de sus compras y liquidaciones que tienen alguna de las
  palabras (sin los que quita *Excluir*), con algunos ítems de ejemplo.
- **Se aplica**: en cuántas de esas líneas la regla pone sus cuentas.
- **Estado**: *Se aplica* (en todas), *En parte* o *No se aplica*.
- **Por qué no**, cuando corresponde: el proveedor tiene **cuentas propias** (una
  regla general no cambia sus compras), el ítem tiene **cuenta propia** (ítem
  exacto) o le gana **otra regla**, que se nombra.

Arriba resume cuántos proveedores y líneas coinciden y en cuántos se aplica. Se
puede buscar por nombre o RUC y filtrar por estado. Si eligió un año en el
acordeón, cuenta solo ese año.

La lista dice qué cuenta usaría la regla al contabilizar **desde ahora**: los
asientos ya generados no cambian solos (ver abajo). Una regla apagada o sin
coincidencias no muestra el botón en la tabla.

### Aplicar a compras ya contabilizadas

Sirve para corregir asientos de compras anteriores. Ejemplo: las gasolinas se
contabilizaron en *Diésel*. Corrija primero la regla (su cuenta, o sepárela en una
regla *Gasolina* y otra *Diésel*) y luego:

1. Abra **Proveedores** de la regla y pulse **Aplicar a compras ya contabilizadas**
   (abajo a la izquierda).
2. El sistema arma de nuevo, sin guardar nada, el asiento de cada compra y
   liquidación ya contabilizada que tiene alguna línea que la regla toma, y muestra
   **solo las que cambian**, cada una con la cuenta de antes y la de después
   (*Debe 20,00 → 0,00*). Si eligió un año en el acordeón, revisa solo ese año.
3. Desmarque lo que no quiera rehacer y pulse **Rehacer N asiento(s)**. Pide
   confirmación.

Importante:

- El asiento se rehace **completo** con la configuración contable de hoy, igual
  que al volver a guardar la compra. Si desde que se contabilizó cambió otra cuenta
  (por pagar, IVA…), también cambia: la lista lo muestra.
- **Se dejan como están**, con su motivo: los asientos **corregidos a mano** (use
  *Restaurar automático* en el asiento si quiere rehacerlo), los de **períodos
  cerrados**, las compras **migradas** del sistema anterior y las que tienen el
  asiento en **otro ambiente** (pruebas/producción) o más de un asiento (revíselas
  en Auditoría Contable).
- **No se pueden rehacer** las que, con la configuración de hoy, no arman asiento
  (por ejemplo, falta la cuenta de *Ajuste por redondeo*): se dice el motivo.
- Se revisan hasta **300** compras por vez; si son más, elija un año y repita año
  por año.
- Se actualiza el mismo asiento (no se crea otro) y repetirlo no cambia nada.
- Requiere permiso de **modificar** y queda en el historial del sistema
  (*APLICAR REGLA PALABRA CLAVE A ASIENTOS*, con cada documento y sus cambios).

**Editar** abre la misma ventana. **Apagar** deja de aplicarla sin perder sus
palabras ni sus cuentas (**Encender** la vuelve a usar). **Eliminar**, en la
ventana, quita la regla y sus cuentas.

### Qué regla gana

Si varias reglas coinciden con la misma línea, se usa **una sola**:

1. La que tiene **proveedor** (el de la compra) antes que la general.
2. La de **menor número de prioridad** (1 antes que 2). Por defecto todas tienen 100.
3. La más antigua.

La regla elegida se usa concepto por concepto: si no tiene cuenta para uno (por
ejemplo Inventario), ese concepto sigue con la categoría, la marca o la General.

### Con el proveedor que tiene cuentas propias

- Las reglas **generales** (sin proveedor) **no** cambian las compras de un
  proveedor con cuentas propias: sus cuentas siguen mandando en toda la compra.
- Una regla **de ese proveedor** sí se aplica a las líneas que coinciden, aunque
  tenga cuentas propias. Es la forma de decir «todo lo de este supermercado va a
  Suministros, **salvo** lo de limpieza».

### Probar texto

**Probar texto** recibe una descripción (y, si quiere, un proveedor) y muestra,
para Subtotal, Inventario y Por pagar, **qué cuenta se usaría y por qué**: «Regla
por palabra clave Combustibles (palabra extra)», «Regla del ítem exacto»,
«Cuentas propias del proveedor…» o «Configuración General». Un texto suelto no
tiene producto, así que no considera categoría ni marca.

### En la tabla de Ítems de compra

Si un ítem no tiene cuenta propia y le corresponde una regla general por palabra
clave, el campo vacío lo dice: `Palabra clave «Combustibles»: 5.2.01… - Combustibles`
en lugar de `General: …`.

### Sugerencias de palabras

¿Qué palabras conviene usar? El botón **Sugerencias** (junto a *Probar texto*)
revisa las compras de **su empresa** y propone palabras que se repiten en líneas
que hoy van a la cuenta General (sin ítem configurado, sin regla por palabra clave
y de proveedores sin cuentas propias). Toma el año elegido en el filtro de la tabla.
Nunca usa datos de otras empresas.

La ventana tiene dos bloques:

- **Con cuenta probable**: palabras agrupadas por la cuenta de Subtotal a la que
  ya van sus líneas, según lo que su empresa ya configuró o contabilizó (ítems con
  cuenta propia, cuentas propias de proveedores y compras ya contabilizadas con una
  sola cuenta de gasto). Solo aparece si al menos el **80 %** de esas líneas (y
  mínimo 5) fue a la misma cuenta y esa cuenta **no es la General**. Ej.:
  *Combustibles → 5.2.2… Combustibles: extra, diesel, ecopais*.
- **Palabras frecuentes sin regla**: cada palabra con cuántos ítems, proveedores y
  líneas la tienen, y algunos ejemplos. Solo palabras de 3 o más letras que estén
  en 3 o más ítems.

**Crear regla** abre la ventana de la regla **ya llena** (nombre, palabras y, si la
hay, la cuenta de Subtotal) con su vista previa: revise qué ítems toma, quite o
agregue palabras y guarde. Nada se crea sin pasar por esa ventana.

No se sugieren artículos, preposiciones, unidades ni envases (*con, para, kg, ml,
caja, pack, funda…*), adjetivos de tamaño o de marketing (*grande, premium,
especial, mix…*) ni las palabras que aparecen en más del 15 % de los ítems. Si una
sugerencia no le sirve, el ojo tachado la **oculta** solo para usted; **Volver a
mostrar** las devuelve.

### Ítems sin regla: qué falta por configurar

Para saber qué descripciones de compras todavía no toma ninguna regla —y por eso
van a la cuenta **General** o quedan sin cuenta— hay dos accesos:

- **En la ventana de la regla** (Nueva o Editar), la pestaña **Ítems sin regla**,
  junto a *Vista previa*. Su número dice cuántos ítems faltan.
- **En el acordeón**, el botón **Ítems sin regla** (junto a *Sugerencias*), para
  revisar lo que falta sin abrir una regla.

Un ítem está «sin regla» cuando sus líneas no tienen regla de ítem exacto, no las
toma ninguna regla por palabra clave **activa** y su proveedor no tiene cuentas
propias. Cada fila muestra la descripción, cuántas líneas y cuántos proveedores la
tienen (al pasar el mouse, el nombre de uno), de la que más líneas tiene a la que
menos. Debajo de cada descripción salen sus **palabras como chips**, sin las que no
sirven para una regla (*con, kg, caja, grande…*). Toma el año elegido en el
acordeón; el buscador filtra por la descripción y **Ver más** trae los siguientes 100.

En la **ventana de la regla**:

- **Clic en una palabra**: se agrega a *Palabras*. El ícono ⊘ de la palabra la
  agrega a *Excluir*. El **+** de la fila agrega la descripción completa como frase.
- La lista se actualiza mientras arma la regla: los ítems que la regla tomaría
  dicen **La toma** (o «3 de 5» si *Excluir* deja fuera algunas líneas). Con
  **Ocultar los que ya toma esta regla** (marcada al abrir) desaparecen, así que
  la lista se va achicando y siempre ve solo lo que falta.
- Si eligió **Solo para el proveedor**, la lista muestra solo las compras de ese
  proveedor, **aunque tenga cuentas propias**: una regla con proveedor les gana.
- Al **editar** una regla, sus propios ítems siguen apareciendo (como *La toma*),
  para que vea todo lo que cubre.

En la **ventana del acordeón**, un clic en una palabra la marca como **elegida**
(otro clic la desmarca) y **Crear regla** abre la ventana de la regla ya llena con
esas palabras y su vista previa, para revisarla y guardarla.

### A tener en cuenta

- El **ítem exacto** gana siempre a la palabra clave (salvo en un proveedor con
  cuentas propias, donde no hay reparto por ítem).
- Las reglas valen para los documentos que se contabilicen **desde ahora**; los
  asientos ya generados no cambian.
- Crear, editar, apagar y eliminar quedan en el historial del sistema
  (*CREAR / EDITAR / APAGAR / ENCENDER / ELIMINAR REGLA PALABRA CLAVE*).
- Requiere haber aplicado en la base el SQL `database/2026-12-10_reglas_palabra_clave.sql`;
  sin él el acordeón no aparece y las compras se contabilizan como siempre.

## Tarjetas: Empleado

En las reglas por **Empleado** (Nómina) lo configurado se muestra en **una
tarjeta por empleado**, plegada al entrar. Su cabecera indica *faltan N* o
*completa*, y al desplegarla reúne todas las cuentas en dos columnas, **Debe** y
**Haber**.

El alta se hace en dos pasos:

1. En el buscador de la parte superior se elige el empleado y se pulsa
   **Agregar**. Su tarjeta aparece arriba de la lista, ya desplegada y todavía sin
   cuentas.
2. Dentro de la tarjeta se va asignando la cuenta de cada concepto.

Una ficha sin ninguna cuenta asignada no queda registrada: si se agrega un
empleado y no se le pone nada, al volver a entrar simplemente no aparece.

Dentro de cada tarjeta, **Copiar cuentas de General** rellena de una vez los
conceptos que aún no tienen cuenta propia, y la papelera de la cabecera elimina
**toda la configuración de esa entidad** (pide confirmación).

## Sugerencias: proveedores que compran lo mismo

En *Adquisiciones de Compras/Servicios → Reglas por Proveedores*, el botón
**Sugerencias** (con el número de sugerencias al lado) lista los proveedores que
**todavía no tienen cuentas propias** pero a los que se les compra lo mismo que a
un proveedor **ya configurado**. Ejemplo: si la gasolinera ATIMASA ya tiene sus
cuentas y a otras gasolineras también se les compra *EXTRA*, se sugiere darles
las mismas cuentas.

- Cada sugerencia muestra el proveedor sin cuentas, el proveedor del que se
  copiarían y, debajo:
  - **Por qué**: cuántos de sus ítems compra igual que ese proveedor (por ejemplo
    *3 de 5 ítems*), el **% de coincidencia** (verde desde 70 %, amarillo desde
    40 %) y cuáles son esos ítems, escritos como llegaron en la compra. Si son
    muchos, **ver N más** despliega el resto.
  - **Cuentas de …**: las cuentas propias del proveedor de origen, concepto por
    concepto (código y nombre, también el IVA por tarifa). Son exactamente las que
    se copiarán al **Asignar**.
- Si varios proveedores configurados comparten ítems con el mismo proveedor, se
  sugiere el que más ítems tiene en común y aparece una lista para **elegir de
  cuál copiar** (hasta los 5 que más comparten). Al cambiarlo se actualizan el
  porqué y las cuentas, y **Asignar** copia las del elegido.
- **Asignar** le copia **todas** las cuentas propias de ese proveedor (conceptos
  e IVA por tarifa). Después se pueden ajustar en su tarjeta como cualquier otra.
- **Asignar las visibles** aplica de una vez las sugerencias que queden tras
  usar el filtro del modal (busca por proveedor, ítem o cuenta); pide confirmación antes.
- Nunca se modifica un proveedor que ya tenga cuentas propias: por eso solo
  aparecen proveedores sin configurar.
- Se comparan las **descripciones** de los ítems de compras y liquidaciones de
  compra, sin distinguir mayúsculas, tildes ni signos. Si en el filtro de año hay
  un año elegido, solo se toman las compras de ese año.

Es una sugerencia: revise que el proveedor de verdad sea del mismo giro antes de
asignar. Un ítem genérico (por ejemplo *SERVICIO*) puede emparejar proveedores
que no tienen nada que ver.

## Recibos de Venta: copiar la configuración de Facturas de Venta

Recibos de Venta tiene **su propia configuración**, separada de la de Facturas de
Venta: los mismos conceptos (Cuenta por cobrar, Subtotal, Descuento, Costo,
Inventario, Propina, ICE, Ajuste por redondeo e IVA por tarifa), pero con sus
cuentas aparte. Así se puede, si se quiere, llevar los recibos a cuentas distintas
de las facturas. Si Recibos se deja vacío, **los recibos no generan asiento**: no
toman las cuentas de Facturas por su cuenta.

Para usar en Recibos las mismas cuentas de Facturas, elija **Recibos de Venta**
en el selector y pulse **Copiar configuración de Facturas de Venta** (arriba,
junto al título). Antes de cambiar nada, el sistema muestra la comparación:

- **Faltan en Recibos**: cuentas que Facturas tiene y Recibos no.
- **Cuenta distinta en Recibos**: el mismo concepto con otra cuenta (se ve la
  cuenta actual y la de Facturas).
- **Solo existen en Recibos**: reglas que Facturas no tiene.

Se copia todo: la configuración General, el IVA por tarifa y las reglas por
Cliente, Producto, Categoría, Marca y Tipo de producción. Luego se elige:

| Opción | Qué hace |
|---|---|
| **Completar lo que falta** | Solo crea las cuentas que Recibos no tiene. No cambia ninguna cuenta ya puesta. |
| **Dejar igual a Facturas** | Además reemplaza las cuentas distintas y elimina las reglas que solo están en Recibos. Recibos queda idéntico a Facturas. Requiere permiso de modificar y eliminar. |

Una cuenta que no corresponde a la naturaleza del concepto, o que ya no existe en
el plan de cuentas, no se copia y se avisa en la comparación. Cada copia queda
registrada en el historial del sistema. Después, cualquier cuenta de Recibos se
puede cambiar a mano como siempre.

Los asientos ya generados no cambian; los recibos que estaban sin asiento lo
generan con la nueva configuración en la siguiente sincronización de
contabilidad.

## Cobros y Pagos: cheques posfechados

En el tipo **Cobros y Pagos**, la sección **Cheques posfechados** tiene dos cuentas
opcionales: *Cheques posfechados por cobrar* (activo) y *Cheques posfechados por
pagar* (pasivo). Con ellas, un cheque con fecha posterior a la del ingreso o egreso
no va a Bancos sino a esa cuenta, hasta que se registra su Fecha Banco en Conciliación
Bancaria. Aplican a los documentos con fecha desde el día en que se asignan (la
pantalla muestra *Aplica desde*); lo anterior se ajusta a mano. Ver [Cheques posfechados en la contabilidad](../guias/cheques-posfechados.md).

## Suscripciones - Devengo: ingresos diferidos y por facturar

El tipo **Suscripciones - Devengo** tiene dos cuentas, que se usan solo con las
suscripciones que reconocen el ingreso *durante el período* (ver
[Suscripciones](modulos/suscripciones)):

- **Ingresos diferidos por suscripciones** (pasivo): la parte de una factura cobrada
  por adelantado que corresponde a meses que aún no se prestan. El devengo mensual la
  pasa a la cuenta de ingreso de cada servicio (la misma que usa la factura).
- **Ingresos devengados por facturar** (activo): el servicio de mes caído ya prestado
  que aún no se factura; la factura del período la cancela.

Se configuran solo en **General** (toda la empresa). En el asiento de la factura o del
recibo, la cuenta de ingreso recibe solo la parte que corresponde al mes de emisión, y el
resto va a estas cuentas. Si una factura tiene ingreso diferido y falta la cuenta, su
asiento **no se genera**: aparece en el aviso de asientos pendientes indicando la cuenta, y
se genera solo al asignarla. Si se reconociera como ingreso, se duplicaría con el que luego
registra el devengo mensual.

## Buscar en las tablas y en las tarjetas

En las **tablas** de reglas (Proveedores, Clientes, Productos, Categorías y
Marcas), el buscador de arriba filtra la tabla mientras se escribe, por nombre y
por RUC, identificación o código. No distingue mayúsculas ni tildes, y admite
varias palabras en cualquier orden: `comercial ferreteria` encuentra
"FERRETERÍA COMERCIAL S.A.". A la derecha se ve cuántas entidades coinciden.

En las **tarjetas** de Empleado, encima de la lista hay un campo **Buscar en las
fichas ya agregadas**, que funciona igual, y la casilla **Solo con cuentas
faltantes**, que deja a la vista únicamente las fichas con el aviso rojo
*faltan N*. El filtro se mantiene al guardar una cuenta, y la ficha recién
agregada con **Agregar** se muestra siempre.

## Al elegir una cuenta: centro de costo y proyecto

Cuando escribe en el campo de una cuenta, cada cuenta sugerida muestra junto a
su nombre el **centro de costo** (azul) y el **proyecto** (verde) que tiene
vigentes hoy en el Plan de Cuentas, si los tiene. Así se distingue, por ejemplo,
entre dos cuentas de gasto iguales asignadas a proyectos distintos. Si la cuenta
no tiene centro ni proyecto, solo se ve el código y el nombre.

## Cada concepto admite un solo tipo de cuenta

Cada concepto (*Cuenta por cobrar*, *Subtotal*, *IVA*, *Costo de Ventas*,
*Inventario*…) admite cuentas de una naturaleza concreta: la cartera solo acepta
cuentas de **activo**, el subtotal solo cuentas de **ingreso**, el IVA solo de
**pasivo** (en ventas), y así. El buscador de cuentas de cada campo ya ofrece
únicamente las cuentas de esa naturaleza.

**Excepción: el IVA de las compras.** En *Adquisiciones Compras*, el IVA por
tarifa admite cuentas de **activo** (IVA en compras, crédito tributario) y también
de **costo o gasto**. Use una cuenta de gasto cuando ese IVA no se recupera como
crédito tributario (por ejemplo, un gasto no deducible o una empresa que no
compensa el IVA): el asiento de la compra lo carga directamente al gasto, en
lugar de al crédito tributario. Vale igual para la configuración General y para
las reglas por Proveedor, Ítem, Categoría y Marca.

Esta cuenta solo cambia el **asiento**. La Declaración de IVA y el ATS se arman
con los datos de las compras (su IVA y su sustento tributario), no con la
cuenta: si ese IVA no debe tomarse como crédito tributario, revise el sustento
tributario de la compra.

Si aun así se intenta guardar una cuenta que no corresponde, el sistema la
rechaza con un mensaje que dice qué tipo de cuenta espera ese concepto. La
comprobación aplica igual a la configuración General y a las reglas por Cliente,
Producto, Categoría, Marca y Tipo de Producción.

Esto evita el error más caro de esta pantalla: poner la cuenta de ventas en el
campo *Cuenta por cobrar* de un producto o un cliente. Como esa regla gana a la
general, todas las facturas de ese producto o cliente pasan a debitar ingresos en
lugar de cartera, y el error solo se nota al revisar el balance.

## Cobros y Pagos, Ingresos y Egresos: la misma cuenta en los dos bloques

Estos dos tipos de asiento se muestran en **dos bloques** — Cobros y Pagos, o
Ingresos y Egresos — y un mismo concepto puede salir en los dos a la vez:

- una **forma de cobro/pago** cuyo campo *Aplica en* está en **Ambas** (el caso
  normal de una cuenta bancaria, del efectivo o de una tarjeta: el mismo dinero
  entra y sale por ahí);
- una **opción de ingreso/egreso** marcada a la vez para Ingresos y para Egresos.

Cuando se asigna la cuenta contable en uno de los bloques y ese mismo concepto
aparece en el otro con **otra cuenta o sin cuenta**, el sistema lo avisa y
propone aplicar allí la misma:

> *Banco Pichincha Cta. Cte. también se usa en Pagos y aún no tiene cuenta
> contable. ¿Aplicar ahí también 1.1.02.01 - Bancos?*

Si el otro bloque ya tenía una cuenta distinta, el aviso muestra **cuál es** y
pregunta si se reemplaza. Nada se cambia sin aceptar: al responder que no, cada
bloque conserva su cuenta.

Las cuentas del bloque **Cobros y Pagos** también se pueden ver y cambiar desde
[Formas de cobro y pago](formas-cobros-pagos.md), en la ficha de cada forma
(*Cuenta Contable — Cobros* y *Cuenta Contable — Pagos*). Es la misma
configuración vista desde las dos pantallas: lo que se cambie en una aparece en
la otra.

### Formas distintas sobre la misma cuenta bancaria

La propuesta también alcanza a las **formas hermanas**: dos formas de pago
distintas que representan la misma cuenta del banco, como *Transferencias
Pichincha* y *Cheques Pichincha*. Son registros separados porque son dos medios
de cobro/pago, pero el dinero es el mismo y la cuenta contable debería ser una
sola.

Para que el sistema las reconozca como la misma cuenta, las dos formas deben
tener:

- **Tipo** *Banco* o *Cheque* (una puede ser Banco y la otra Cheque);
- el **mismo banco**;
- el **mismo número de cuenta**. Da igual cómo esté escrito — `3380-2300-04` y
  `33802300 04` se toman como el mismo número, porque se comparan solo las letras
  y los dígitos.

**El número de cuenta es obligatorio para el emparejamiento.** Dos formas del
mismo banco con el número vacío no se emparejan: podrían ser la cuenta corriente
y la de ahorros, y el sistema no tiene cómo distinguirlas.

Cuando hay varias filas que actualizar, el aviso las lista todas — el bloque, el
nombre y la cuenta que tiene hoy cada una — y se aplican de una sola vez al
aceptar:

> Este mismo dinero se registra en otras filas que hoy no tienen
> **1.1.02.01 - Bancos**:
> - **Pagos** · Transferencias Pichincha — *sin cuenta*
> - **Cobros** · Cheques Pichincha — 1.1.01.02 - Caja
> - **Pagos** · Cheques Pichincha — 1.1.01.02 - Caja
>
> ¿Aplicarla en todas?

El efectivo, las tarjetas y las demás formas no bancarias solo se emparejan
consigo mismas (su propia fila en el otro bloque): al no haber banco ni número de
cuenta, dos formas de efectivo distintas son cajas distintas.

Lo habitual es aceptar: una cuenta bancaria es la misma cuenta contable cobre o
pague y sea cual sea el medio, y tenerla distinta en cada fila descuadra la
conciliación de esa cuenta en Conciliación Bancaria.

## Filtrar los listados por año

En las tablas de reglas por **Proveedor**, **Cliente**, **Producto**,
**Categoría** y **Marca**, el selector de año de arriba muestra solo los años en
los que la empresa tuvo movimientos. Al elegir uno, la tabla muestra únicamente
las entidades que tuvieron movimiento ese año: proveedores con compras del año,
clientes con ventas del año, productos o ítems que se movieron ese año, y las
categorías y marcas de esos productos.

Con **Todos los años** la tabla muestra todas las entidades con movimiento (y, en
categorías y marcas, todas las registradas, para poder configurarlas por
adelantado).

El módulo del que salen los movimientos depende del tipo de asiento: en
*Adquisiciones de Compras/Servicios* se miran las compras y liquidaciones; en
*Ventas con Factura*, las facturas; en *Recibos de Venta*, los recibos.

## Cierre del ejercicio

Entre los tipos configurables está el **cierre del ejercicio**, con cuatro
cuentas de patrimonio que usa el módulo **Cierre del Ejercicio**:

- *Cuenta de Utilidad del Ejercicio* y *Cuenta de Pérdida del Ejercicio*: el
  asiento de cierre (31-12) manda ahí el resultado del año, según su signo. El
  balance también muestra en ellas el resultado del año en curso.
- *Cuenta de Utilidades Acumuladas* y *Cuenta de Pérdidas Acumuladas*: el asiento
  de apertura (01-01) traslada ahí el resultado del año cerrado.

Si solo configura una cuenta de cada par, se usa para los dos signos. Las de
resultados acumulados deben ser distintas de las del ejercicio. Las empresas
nuevas las reciben ya mapeadas desde el plan de cuentas por defecto.

## Retenciones en venta y en compra: qué códigos aparecen

En **Retenciones en Venta** y **Retenciones en Compra** la lista no es fija: muestra
cada **código de retención** (de renta y de IVA) que la empresa ya usó en sus
retenciones, más los que ya tienen una cuenta configurada. Se cuentan las
retenciones de cualquier ambiente (pruebas o producción), porque la cuenta
contable no depende del ambiente. Primero van los de renta y después los de IVA.

Los códigos de **renta** se muestran y se cruzan con el catálogo por su **código
ATS** (el que viene en el comprobante electrónico: 312, 323, 3440…). Los de **IVA**,
por el código del comprobante (1, 2, 3, 9, 10…), no por su código ATS (725, 730…).
Si con ese código no se encuentra el concepto, se busca por el otro código del
catálogo. Si el mismo concepto está varias veces en el catálogo (por vigencias
distintas), todas sus retenciones usan una sola fila y una sola cuenta.

Si un documento trae un código que **no existe en el catálogo de retenciones del
SRI**, la fila aparece en rojo con el aviso *No existe en el catálogo de
retenciones SRI* y no deja elegir cuenta: el asiento de esas retenciones sale sin
esa línea hasta que se corrija el código en el documento o se agregue al
catálogo. El aviso solo aparece si alguna de esas retenciones tiene **valor
retenido**: una línea con valor cero no genera asiento, así que no hay nada que
corregir ni que configurar.

Debajo del aviso se listan las **retenciones que usan ese código** (número,
fecha y cliente o proveedor; las de ambiente de pruebas llevan la marca
*Pruebas*). Cada número es un enlace que abre, en otra pestaña, el listado de
Retenciones en Ventas o en Compras ya filtrado por ese documento, para
corregir el código ahí. Si son más de 50, se muestran las 50 más recientes y
el total.

## Nómina: cuentas de los préstamos

En el tipo **Nómina** hay tres conceptos para las cuotas de préstamo que se
descuentan en el rol mensual:

- **Préstamos Quirografarios por Pagar** (pasivo): cuota del préstamo
  quirografario del IESS, que la empresa retiene y paga al IESS.
- **Préstamos Hipotecarios por Pagar** (pasivo): cuota del préstamo hipotecario.
- **Préstamos Empresa por Cobrar** (activo): cuota de un préstamo que la empresa
  le dio al empleado; reduce lo que el empleado le debe. Use la misma cuenta de
  activo con la que se registró el desembolso del préstamo.

Los tres son **opcionales**: si se dejan vacíos, la cuota se contabiliza en
**Descuentos**, igual que antes, y la pantalla no los marca como faltantes. Se
configuran en General y también en las **Reglas por Empleado**, donde la cuenta
del empleado manda sobre la General.

## Nómina: fondos de reserva y décimos según cómo se pagan

Cuatro conceptos **opcionales** separan los beneficios según la forma de pago
elegida en la pestaña *Laboral* de cada empleado:

| Concepto | Lado | Se usa para | Sin cuenta, usa |
|----------|------|-------------|-----------------|
| **Fondos de Reserva pagados en rol** | Debe | Fondos de reserva *En Rol Mensual* (o *a partir del año*, ya cumplido) | Gasto Fondos de Reserva → Ingresos No Gravados |
| **Décimo Tercero mensualizado** | Debe | Décimo tercero *Mensualiza* | Gasto Décimo Tercero → Ingresos No Gravados |
| **Décimo Cuarto mensualizado** | Debe | Décimo cuarto *Mensualiza* | Gasto Décimo Cuarto → Ingresos No Gravados |
| **Fondos de Reserva por Pagar IESS** | Haber | Provisión de fondos de reserva por *Planilla IESS* | Fondos de Reserva por Pagar |

Antes, lo pagado en el rol iba a **Ingresos No Gravados**. Ahora, aunque no
configure nada nuevo, va al **Gasto** de su beneficio si ese concepto tiene
cuenta; solo cae en Ingresos No Gravados si tampoco la tiene. Así ningún rol deja
de contabilizarse por estos conceptos.

Las **Reglas por Empleado** también se editan desde la pestaña **Contable** de la
ficha del empleado, que muestra solo los conceptos que corresponden a su forma de
pago. Si un empleado tiene cuenta propia en un concepto de respaldo (por ejemplo,
su propio *Gasto Fondos de Reserva*), esa cuenta se usa antes que la General del
concepto opcional.

## Nómina: un solo asiento o uno por cada empleado

Al elegir **Nómina** y abrir **1. Configuración General**, arriba de las cuentas
está **Asiento de los empleados con esta configuración General**, con dos
botones. La opción decide cómo se contabilizan **solo los empleados que usan las
cuentas generales**:

| Opción | Qué genera al contabilizar un rol |
|--------|-----------------------------------|
| **Un solo asiento para todos** (por defecto) | Un asiento con todos esos empleados juntos, sumado por cuenta. |
| **Un asiento por cada empleado** | Un asiento por cada uno, con su nombre en el concepto (*Rol … - Nombre*), usando las cuentas generales. |

Un empleado con **cuentas personalizadas** (*Reglas por Empleado* o pestaña
**Contable** de su ficha) **no depende de esta opción**: siempre genera su propio
asiento con sus cuentas, y en los conceptos que no personalizó usa la General.

- Se guarda al hacer clic y queda registrado en el log del sistema. Cambiarlo
  requiere permiso de modificar.
- Rige para los roles que se contabilicen desde ese momento. Si se vuelve a
  contabilizar un rol que ya tenía asientos, se reacomodan: se actualizan los que
  existían y se anulan los que sobran, sin duplicar la nómina.

## Ajustes de Inventario: sobrantes y faltantes

El tipo **Ajustes de Inventario** da las cuentas del asiento que genera cada ajuste
(entrada o salida) del módulo **Inventario**, a costo:

- **Inventario**: sube con una entrada y baja con una salida. Si se deja vacía, se usa
  la cuenta de Inventario de *Ventas con Factura*.
- **Sobrante de inventario**: contrapartida de las **entradas** por ajuste (sobrantes
  de un conteo físico). Normalmente una cuenta de otros ingresos.
- **Faltante / merma de inventario**: contrapartida de las **salidas** por ajuste
  (faltantes, mermas, daños). Normalmente una cuenta de gasto.

Aparece en el selector cuando la empresa tiene algún **producto inventariable** (que no sea
servicio), movimientos de inventario o alguna de estas cuentas configurada: así se pueden dejar
las cuentas listas antes del primer ajuste. Se configuran solo en **General**. Mientras falte una cuenta, los ajustes se guardan sin
asiento y aparecen en el aviso de asientos pendientes con el nombre de la cuenta que
falta; al configurarla se contabilizan solos. Ver
[Inventario](modulos/inventario), sección *Asiento contable del ajuste*.

## Producción: cuentas de las órdenes de producción

El tipo **Producción** da las cuentas de los asientos de las
[Órdenes de producción](modulos/produccion-ordenes). Solo aparece en el selector (y su
interruptor en *Módulos que contabilizan*) cuando la empresa **tiene el módulo Producción**
(algún submódulo de Producción asignado a sus usuarios) y ya guardó la
[Configuración de Producción](modulos/produccion-configuracion). Además, el usuario debe
tener permiso de ver alguno de los submódulos de Producción (el nivel 3 no lo necesita).

| Concepto | Obligatorio | Uso |
|----------|-------------|-----|
| Inventario de materia prima | Sí | Sale con cada consumo de insumos. |
| Productos en proceso | Sí | Recibe los consumos y se salda al cerrar la orden. |
| Inventario de producto terminado | Sí | Entra al cerrar la orden, con el costo real de lo producido. |
| Mano de obra aplicada | Si hay mano de obra | Contrapartida de la mano de obra sumada al costo. |
| Costos indirectos aplicados | Si hay CIF o máquina | Contrapartida de los costos indirectos sumados al costo. |
| Merma anormal | Si se registra merma anormal | Gasto por la merma fuera de lo normal. |

Si un insumo o un producto fabricado tiene su propia **cuenta de inventario** en la ficha de
Productos, el asiento usa esa en lugar de la de materia prima o producto terminado. Se
configuran solo en **General**. Mientras falte una cuenta obligatoria, la orden se guarda y
muestra el aviso; las órdenes cerradas pendientes se contabilizan solas al configurarla
(asientos pendientes) o con el botón **Generar asiento** de la orden. Los asientos se numeran
con el prefijo **PR-**.

## Módulos que contabilizan: apagar los asientos de un módulo

El botón **Módulos que contabilizan** (arriba, junto a *Configurar*)
abre la lista de módulos que generan asientos automáticos, agrupados en Ventas,
Compras, Tesorería, Consignaciones, Inventario y Nómina. Cada uno tiene un interruptor. Por
defecto todos están **encendidos**.

Se apaga un módulo cuando la empresa **no quiere asientos automáticos** de sus
documentos. El caso típico son las **consignaciones**: muchas empresas no
reclasifican la mercadería entregada a *Mercadería en consignación*. La dejan en
*Inventario* y solo la factura mueve cuentas.

Con un módulo apagado:

- Sus documentos **nuevos no generan asiento**, ni al guardar, ni al abrir el
  módulo, ni al sincronizar Estados Financieros.
- **No aparecen como pendientes** en el aviso que sale al entrar a Balance de
  comprobación, Mayores, Asientos contables o Estados Financieros. Tampoco se
  avisan las cuentas que les falten (por ejemplo, conceptos de Ingresos/Egresos
  sin cuenta cuando ambos módulos están apagados).
- Los documentos que **ya tenían asiento lo conservan** y se siguen actualizando
  si se editan, para que asiento y documento no queden descuadrados.
- Cuando **todos** los módulos que usan un tipo de asiento están apagados, ese
  tipo **deja de aparecer** en el selector *Seleccionar Tipo de Asiento*: no hay
  nada que configurar. Por ejemplo, *Ventas con Factura* solo desaparece si están
  apagados Facturas de Venta, Notas de Crédito, Notas de Débito y Cambios de
  Productos; *Cobros y Pagos*, si lo están Ingresos, Egresos, Conciliación de
  Tarjetas y Traspasos. El selector se actualiza en el momento; al volver a
  encender un módulo, su tipo de asiento reaparece. *Cierre del Ejercicio* y
  *Activos Fijos - Depreciación* no dependen de ningún interruptor y siempre se
  muestran.
- **Suscripciones (devengo de ingresos)**, en el grupo Ventas: apagado, las facturas
  nuevas de suscripciones reconocen todo el ingreso al facturar y el cierre no
  provisiona el mes caído. Lo que ya estaba diferido se sigue devengando mes a mes,
  para que no quede detenido en el pasivo.

**Retornos** y **Facturación de consignaciones** no tienen interruptor propio:
aparecen con la etiqueta *Sigue a Consignaciones en Ventas*. Su asiento es el
inverso del de la consignación, así que solo se genera cuando la consignación de
origen tiene asiento.

Al **apagar Consignaciones**, si la cuenta *Mercadería en consignación* tiene
saldo, el sistema lo muestra: corresponde a consignaciones ya contabilizadas y se
descargará con sus retornos y facturaciones, o con un asiento manual.

Al **volver a encender** un módulo, los documentos que quedaron sin asiento se
contabilizan solos al abrir el módulo o al sincronizar Estados Financieros,
salvo los de períodos cerrados.

Cada cambio queda registrado en el historial del sistema (`log_sistema`) con el
usuario, la fecha y el valor anterior. Para usar el interruptor hace falta el
permiso **Actualizar** de este módulo.

## Cuándo tocar esta pantalla

- Al poner en marcha la empresa.
- Al cambiar el plan de cuentas.
- Cuando un asiento automático va a una cuenta equivocada de forma sistemática.

Si el error es en un solo documento, el problema no está aquí sino en ese
documento o en la ficha de la entidad implicada.

## Desde el aviso de asientos pendientes

El aviso de asientos sin generar (Asientos Contables, Mayores, Estados
Financieros y Balance de Comprobación) ya no trae un enlace a esta pantalla: la
mayoría de las cuentas que faltan se asignan en el propio aviso, en la pestaña de
cada tipo de asiento (ver *Asientos contables → Asignar las cuentas que faltan
desde el aviso*). Lo que el aviso no puede asignar (IVA por tarifa, códigos de
retención, cuentas eliminadas) se configura aquí. En *Adquisiciones de Compras*, la
vista **Por palabra clave** del aviso crea una regla general por palabra clave con
la cuenta que elija (ver *Asientos contables*).

## Cuentas que propone la Red Contable

Si la empresa pidió a la **Red Contable** un trabajo de **Cuentas para asientos**, sus miembros
proponen la cuenta que falta para los documentos sin asiento del periodo: una cuenta que ya existe
en el plan o el nombre de una nueva. Al **aprobarse** (desde *Red Contable → Propuestas de
cuenta*, por el administrador o el contador de la empresa, o por el supervisor de CMG):

- La cuenta queda puesta en esta pantalla **solo donde faltaba**, en el mismo lugar que se usaría
  desde el aviso de asientos pendientes (proveedor, cliente, producto, forma de cobro o pago,
  concepto, etc.). Una cuenta que ya estaba configurada **nunca** se cambia: si alguien la puso
  antes, la propuesta queda *Ya resuelta*.
- Si era una cuenta nueva, se crea en el **plan de cuentas** bajo la cuenta madre propuesta.
- Se generan los asientos pendientes del periodo.

Como cualquier cambio de esta pantalla, la cuenta rige también para los documentos futuros. Cada
aprobación queda en el historial (log del sistema) con quién la aprobó.

## Errores frecuentes

- **Un documento no genera asiento**: falta configurar su tipo de operación.
- **"No se puede generar el asiento de ventas: «X» no tiene categoría asignada"**
  (o *marca*): las cuentas de ese asiento están configuradas por categoría (o por
  marca) y el producto o servicio X no la tiene. Lo que falta no es una cuenta:
  asígnele la categoría (o marca) en **Productos** y vuelva a generar el asiento.
- **"Faltan cuentas por configurar: la categoría «C» (de «X») no tiene la cuenta
  «Cuenta por cobrar»"**: el producto sí tiene categoría, pero esa categoría no
  tiene la cuenta del concepto y no hay General de respaldo. Configúrela en la
  regla de esa categoría. Si el mensaje dice *«Cuenta por cobrar» para PRODUCTO X*,
  el producto no entra en ninguna regla (producto, categoría, marca o tipo de
  producción) ni hay General: elija la regla que corresponda a su forma de
  trabajar. No es obligatorio usar la General.
- **Avisos al generar asientos sobre productos**: *"Ventas con Factura se
  contabiliza por categorías, pero hay N producto(s)/servicio(s) sin categoría
  asignada"* (lo mismo con marcas, y con Recibos de Venta y Compras) pide asignarla
  en **Productos**. *"Hay N producto(s)/servicio(s) cuya categoría, marca o tipo de
  producción no tiene la cuenta de Ventas con Factura"* pide configurar la cuenta
  en la regla de esa categoría/marca.
- **No aparece una retención (de renta o IVA) para configurar**: la lista solo
  muestra códigos ya usados en retenciones de la empresa. Si el código sale con el
  aviso de que no existe en el catálogo SRI, el problema es el código del
  documento, no la configuración.
- **El asiento va a una cuenta que no corresponde**: revise primero la ficha del
  producto, cliente o forma de pago; su cuenta manda sobre la general.
- **La misma cuenta bancaria contabiliza distinto al cobrar que al pagar**: la
  forma de pago tiene una cuenta en el bloque de Cobros y otra en el de Pagos.
  Vuelva a asignar la cuenta correcta en uno de los dos y acepte la propuesta de
  aplicarla también en el otro.
- **El sistema no propone copiar la cuenta entre dos formas del mismo banco**:
  revise en *Formas de Cobros y Pagos* que las dos tengan el número de cuenta
  escrito y que su tipo sea Banco o Cheque. Sin número de cuenta no se emparejan.
- **El asiento de la factura sale sin Costo de Ventas**: revise, en este orden,
  que el producto sea inventariable, que la línea tenga bodega y que la salida de
  inventario tenga costo (si el producto se vendió sin haber entrado antes con
  costo, la salida queda en 0 y no hay costo que contabilizar). Si todo eso está
  bien, falta la cuenta de Costo de Ventas o la de Inventario en algún nivel de
  la cascada.
- **Todas las facturas debitan una cuenta de ventas en lugar de la cartera**:
  hay una regla por Cliente o por Producto con la cuenta de ingresos puesta en el
  concepto *Cuenta por cobrar*. Corríjala en la pestaña de esa dimensión (o
  bórrela para que herede la cuenta general) y vuelva a generar los asientos de
  los documentos afectados.
- **"Está contabilizando por categorías: hay N producto(s)/servicio(s) sin categoría asignada"**
  (o *por marcas … sin marca*): aparece arriba de la configuración cuando el tipo de
  asiento elegido tiene reglas por categoría (o por marca) y hay productos o servicios
  sin ella. Mientras no la tengan, sus documentos no usan las cuentas de la categoría
  (o marca): toman la General o, si no la hay, no generan asiento. Los productos con
  regla propia no se listan.

  Cada producto de la lista tiene el botón **Asignar categoría** (o **Asignar marca**):
  abre una ventana pequeña para elegirla y, al guardar, el producto sale de la lista. Se
  necesita permiso de **modificar en Productos**; sin acceso total en Productos solo se
  pueden cambiar los productos que uno registró. El cambio queda en el historial del
  producto (log del sistema). También se puede hacer desde **Productos**.

## Historial de cambios

- **1.55** — **Ítems sin regla** en *Reglas por palabra clave*: pestaña en la ventana de la regla y botón en el acordeón con las descripciones de compras que hoy no toma ninguna regla (van a la General). Un clic en una palabra la agrega a la regla (o a *Excluir*); la lista marca y esconde lo que la regla ya tomaría, así se ve qué falta. Cada regla admite ahora hasta **100** palabras y 100 exclusiones (antes 30).
- **1.54** — Sección **Cuentas que propone la Red Contable**: al aprobarse una propuesta, la cuenta se pone solo donde faltaba y se generan los asientos del periodo.
- **1.53** — **Aplicar a compras ya contabilizadas** en la lista de proveedores de una regla por palabra clave: muestra qué asientos ya generados cambian (cuenta de antes y de después) y los rehace con la configuración de hoy. Deja fuera los corregidos a mano, los de períodos cerrados, los migrados y los de otro ambiente.
- **1.52** — El acceso a la lista de proveedores de una regla por palabra clave es un botón **Proveedores** en la tabla y también **Ver proveedores** en la ventana de editar la regla.
- **1.51** — Reglas por palabra clave: el número de proveedores de cada regla abre la lista de esos proveedores, con las líneas en que la regla se aplica y, si no, por qué (cuentas propias del proveedor, ítem exacto u otra regla).
- **1.50** — Asignación en bloque en **Proveedores**: marcar la página completa o «todos los del filtro» exige escribir antes en el buscador; la confirmación muestra qué se le compra a cada proveedor, destaca los que no compran lo mismo que la mayoría y permite desmarcarlos antes de asignar.
- **1.49** — Botón **Sugerencias** en *Reglas por palabra clave*: palabras que se repiten en las compras que hoy van a la General y, cuando lo que la empresa ya configuró o contabilizó lo respalda (80 % o más), la cuenta probable. *Crear regla* abre la ventana ya llena; las sugerencias se pueden ocultar por usuario. El aviso de asientos pendientes ofrece la vista *Por palabra clave*.
- **1.48** — Nuevas **Reglas por palabra clave** en *Adquisiciones de Compras* (también Liquidaciones de Compra): una línea cuya descripción tiene alguna de las palabras de la regla usa sus cuentas. Palabra completa, sin importar mayúsculas ni tildes, con frases, exclusiones, proveedor opcional y prioridad. Vista previa en vivo, cobertura y choques en la tabla, **Probar texto**, y el marcador de la tabla de Ítems de compra indica la regla que le toca. Cascada de compras: ítem exacto → palabra clave → categoría → marca → General; una regla con proveedor se aplica aunque el proveedor tenga cuentas propias.
- **1.47** — **Asignar una cuenta a varias filas a la vez** en las tablas de reglas (Proveedores, Clientes, Productos/Ítems, Categorías y Marcas): casillas por fila, «Seleccionar los N que coinciden con el filtro», confirmación que no pisa las cuentas ya puestas (salvo «Reemplazar») y **Copiar de General** para todas las seleccionadas. Nuevo interruptor **Solo sin cuenta propia** junto al año.
- **1.46** — **Sugerencias** de proveedores: cada sugerencia explica por qué se propone (ítems en común y % de coincidencia) y muestra las cuentas que tiene el proveedor de origen, que son las que se copiarán. Si hay varios proveedores candidatos se puede elegir de cuál copiar. El filtro también busca por cuenta.
- **1.45** — El recuadro **Cómo funciona** de la tarjeta *Configuración para: …* muestra la ayuda propia de cada tipo de asiento (antes era el mismo texto de ventas y compras para todos). Nómina: nueva opción en Configuración General para que los empleados que usan las cuentas generales salgan en un solo asiento (por defecto) o en uno por cada empleado. El empleado con cuentas personalizadas siempre tiene su propio asiento. Reemplaza a la opción que estaba en Configuración de Empresa.
- **1.44** — Nómina incorpora cuatro conceptos opcionales según la forma de pago de los beneficios: *Fondos de Reserva pagados en rol*, *Décimo Tercero mensualizado*, *Décimo Cuarto mensualizado* y *Fondos de Reserva por Pagar IESS*. Lo pagado en el rol deja de ir a *Ingresos No Gravados* cuando el gasto del beneficio tiene cuenta. Las reglas por empleado también se editan desde la pestaña **Contable** de la ficha del empleado.
- **1.43** — El aviso de asientos pendientes ya no trae el enlace **Configurar** a esta pantalla: las cuentas que faltan
  se asignan en el propio aviso, en la pestaña de cada tipo de asiento. Lo que el aviso no puede asignar se configura aquí.
- **1.42** — En el aviso de productos sin categoría o marca, cada producto tiene **Asignar categoría** / **Asignar marca** para cambiarla ahí mismo, sin abrir Productos.
- **1.41** — Nuevo tipo de asiento **Producción** (materia prima, productos en proceso, producto terminado, mano de obra, costos indirectos y merma), visible solo en las empresas que usan el módulo Producción y para los usuarios con acceso a él, con su interruptor en *Módulos que contabilizan*.
- **1.40** — Al buscar una cuenta, cada sugerencia muestra el **centro de costo** y el **proyecto** vigentes de la cuenta, si los tiene.
- **1.39** — En *Adquisiciones Compras*, el **IVA por tarifa** admite también cuentas de **costo o gasto**, para enviar al gasto el IVA que no se usa como crédito tributario.
- **1.38** — *Cierre del Ejercicio* suma las cuentas de **Utilidades Acumuladas** y **Pérdidas
  Acumuladas**, que usa el nuevo módulo Cierre del Ejercicio para la apertura del año siguiente.

- **1.37** — Nuevo tipo de asiento **Ajustes de Inventario** (Inventario, Sobrante y
  Faltante / merma) para el asiento automático de los ajustes del módulo Inventario, y
  su interruptor en *Módulos que contabilizan* (grupo Inventario).

- **1.36** — El selector de tipos de asiento solo lista los que la empresa usa (con registros
  en su módulo o con alguna cuenta configurada).

- **1.35** — Nuevo tipo de asiento **Suscripciones - Devengo**: cuentas de ingresos diferidos
  (pasivo) e ingresos devengados por facturar (activo) para el devengado de suscripciones.
  En **Módulos que contabilizan**, nuevo interruptor *Suscripciones (devengo de ingresos)*.

- **1.34** — Cobros y Pagos: cuentas de **cheques posfechados** por cobrar y por pagar.
- **1.33** — En Recibos de Venta, botón **Copiar configuración de Facturas de Venta**: compara las
  dos configuraciones y permite completar lo que falta o dejar Recibos igual a Facturas. El aviso
  de productos sin categoría o marca ahora también considera el IVA configurado por categoría o
  marca en Recibos.
- **1.32** — Cuando el asiento se contabiliza por categoría o marca y un producto no la tiene,
  el mensaje dice que falta asignarle la categoría (o marca) en Productos, en lugar de pedir
  una cuenta. Igual en los avisos al generar asientos y en el aviso de esta pantalla.
- **1.31** — Aviso preventivo al generar asientos: productos y servicios sin categoría o sin
  marca (o sin ninguna regla) que se quedarían sin cuenta en Ventas con Factura. Además, en esta
  pantalla: si el tipo de asiento elegido se contabiliza **por categorías** (o **por marcas**), se
  comprueba que todos los productos y servicios tengan una categoría (o marca) asignada y se
  listan los que no, con enlace a Productos.
- **1.30** — Si un producto de una venta, recibo, nota de crédito o compra no tiene cuenta en
  ninguna regla (ni producto, ni categoría, ni marca, ni tipo de producción) ni en la General,
  el asiento ya no se genera sin esa línea: se detiene y dice qué producto y qué cuenta faltan.
- **1.29** — La regla por Tipo de Producción también pasa a la tabla: dos filas fijas (Bien y
  Servicio) con Subtotal, Costo de Ventas e Inventario como columnas y *Personalizar asiento
  contable* para el resto; se quitó su formulario *Nueva Asociación*.
- **1.28** — Las reglas por Clientes, Productos (e Ítems de compra), Categorías y Marcas
  pasan al mismo diseño de tabla que Proveedores: todas las entidades con movimiento, las
  cuentas principales como columnas, *Personalizar asiento contable* para el resto y sin el
  formulario *Nueva Asociación*. Primero las que no tienen esas cuentas, de la A a la Z.
- **1.27** — *Reglas por Proveedores* pasa a ser una tabla con todos los proveedores con
  compras: nombre, cuenta del Subtotal, *Detalle de compras* y *Copiar de General*; las
  demás cuentas se abren con *Personalizar asiento contable*. Se quitó el formulario
  *Nueva Asociación por Proveedor*. Primero salen los proveedores sin cuenta de Subtotal,
  de la A a la Z.
- **1.26** — Los tipos de asiento cuyos módulos están todos apagados en *Módulos que
  contabilizan* ya no aparecen en el selector de tipo de asiento.
- **1.25** — La vista resumida se extiende a las reglas por Cliente (cuenta de ventas) y
  a las de Producto, Categoría, Marca, Tipo de Producción e Ítem de compra (Subtotal,
  Costo e Inventario según el asiento).
- **1.24** — Las tarjetas de proveedor muestran de entrada solo la cuenta del Subtotal de
  la compra; las demás se despliegan con *Mostrar las demás cuentas*.
- **1.23** — En las tarjetas de reglas por entidad, la nota gris `General: …` muestra
  también el nombre de la cuenta, no solo su código.
- **1.22** — Nuevo botón **Sugerencias** en *Reglas por Proveedores*: propone copiar las
  cuentas de un proveedor ya configurado a los proveedores sin cuentas a los que se les
  compra lo mismo.
- **1.21** — El aviso *No existe en el catálogo de retenciones SRI* (retenciones en
  venta y en compra) lista las retenciones que usan ese código, con enlace a cada una,
  y solo aparece si esas retenciones tienen valor retenido.
- **1.20** — Las reglas por **Proveedor** y por **Cliente** se pueden editar también desde la
  pestaña **Contable** de la ficha del proveedor o del cliente.
- **1.19** — La pantalla se puede abrir desde el enlace **Configurar** del aviso
  de asientos pendientes: carga sola el tipo de asiento y despliega la sección
  donde falta la cuenta.
- **1.18** — El botón *Configurar Asientos* pasa a llamarse **Configurar** y es
  más compacto, para que *Crear Cuenta Contable* y *Módulos que contabilizan*
  quepan en la misma fila que el selector de tipo de asiento.
- **1.17** — Las retenciones de renta se identifican por su **código ATS**, tanto
  en esta pantalla como en el asiento. Antes se cruzaban por otro código del
  catálogo y, cuando no coincidían (por ejemplo 323 y 323I), la cuenta se asignaba
  a un concepto distinto del que traía el documento. Si el código no se encuentra
  así, se busca por el otro código del catálogo. Revise las cuentas de sus
  retenciones de renta: algún código puede aparecer ahora sin cuenta.
- **1.16** — En Retenciones en Venta y en Compra aparecen todos los códigos
  usados por la empresa, también los de renta que antes no salían: la lista ya no
  se limita al ambiente actual e incluye los códigos que ya tienen cuenta. Los
  códigos que no existen en el catálogo SRI se muestran con un aviso en vez de
  ocultarse.
- **1.15** — En los listados de entidades de las reglas por Proveedor, Cliente,
  Producto, Categoría y Marca, las que no tienen cuentas asignadas se muestran
  primero. En cada ficha de Proveedor se agregó el botón *Información de
  adquisiciones* para ver lo comprado mientras se asignan las cuentas.
- **1.14** — **Módulos que contabilizan**: un interruptor por módulo para que la
  empresa deje de generar asientos automáticos (por ejemplo, de consignaciones).
  Los módulos apagados no figuran como pendientes en Balance, Mayores ni Estados
  Financieros; retornos y facturaciones de consignación siguen a su consignación
  de origen.
- **1.13** — Buscador sobre las fichas ya agregadas en las reglas por Cliente,
  Proveedor, Empleado, Producto, Categoría y Marca, con opción de ver solo las
  fichas con cuentas faltantes.
- **1.12** — Costo de Ventas e Inventario se resuelven siempre por producto,
  categoría, marca y tipo de producción, salvo que el cliente los tenga
  configurados. Antes el costo no se contabilizaba en tres casos aunque estuviera
  configurado por producto o categoría: cuando el cliente tenía reglas propias,
  cuando solo tenía una cuenta de IVA propia (o reglas de otro tipo de asiento) y
  cuando la factura llevaba descuento con cuenta de Descuento configurada. En ese
  último caso la Cuenta por Cobrar y el ICE configurados por categoría también se
  ignoraban. Aplica a Facturas de Venta, Recibos de Venta y Notas de Crédito.
- **1.11** — Se retiró el botón "Configurar cuentas sugeridas" de Configuración
  General, porque asignaba cuentas equivocadas. Las cuentas se asignan a mano en
  cada concepto. Las cuentas que ese botón ya había asignado no cambian:
  revíselas y corrija las que no correspondan.
- **1.10** — Nómina incorpora tres conceptos opcionales para las cuotas de préstamo
  (quirografario, hipotecario y empresa), configurables en General y por
  empleado. Si quedan sin cuenta, la cuota sigue yendo a Descuentos.
- **1.9** — Las cuentas del bloque Ingresos y Egresos también se administran desde
  el módulo Opciones de ingreso y egreso, en la ficha de cada concepto libre: es
  la misma configuración, sincronizada en las dos pantallas. Los conceptos atados
  a un módulo (Compras, Liquidaciones, Facturas y Recibos de Venta, Nómina) siguen
  tomando su cuenta de la sección de ese módulo. Además, el asiento del ingreso o
  del egreso usa ahora exactamente la cuenta que muestra esta pantalla: antes leía
  solo la cuenta guardada en el módulo de conceptos, así que una cuenta cargada
  por la importación de configuración contable se veía puesta pero no llegaba al
  asiento.
- **1.8** — Las cuentas del bloque Cobros y Pagos se pueden administrar también
  desde el módulo Formas de cobro y pago, en la ficha de cada forma: es la misma
  configuración, sincronizada en las dos pantallas.
- **1.7** — En Cobros y Pagos y en Ingresos y Egresos, al asignar la cuenta de un
  concepto que también aparece en el bloque contrario (forma con *Aplica en:
  Ambas*, u opción marcada para ingresos y egresos), el sistema propone aplicar
  allí la misma cuenta. La propuesta alcanza además a las **formas hermanas**:
  otras formas de tipo Banco o Cheque con el mismo banco y el mismo número de
  cuenta, en los dos bloques, que se actualizan de una sola vez. Si alguna fila
  ya tenía otra cuenta, el aviso la muestra y pregunta si se reemplaza; no cambia
  nada sin confirmación.
- **1.6** — El alta de reglas por entidad se divide en dos pasos: primero se
  agrega la entidad y luego se asignan las cuentas dentro de su tarjeta, que se
  guardan una a una al elegirlas. Cada tarjeta incorpora *Copiar cuentas de
  General* y un botón para eliminar toda su configuración de golpe.
- **1.5** — Las reglas por entidad (Cliente, Proveedor, Producto, Categoría,
  Marca, Tipo de Producción, Ítem de compra) pasan de una tabla plana a **una
  tarjeta plegable por entidad**, una por fila y ordenadas por nombre, con sus
  cuentas separadas en Debe y Haber, aviso de los conceptos que quedan sin cuenta
  en ningún nivel y resumen de los que se resuelven con la configuración General.
  Las tarjetas arrancan plegadas; su cabecera ya indica si falta alguna cuenta.
- **1.4** — Cada concepto acepta únicamente cuentas de la naturaleza que le
  corresponde (la cartera de ventas, solo cuentas de activo). El sistema rechaza
  el guardado si la cuenta no cuadra, tanto en la configuración General como en
  las reglas por entidad.
- **1.3** — Nuevo botón "Configurar cuentas sugeridas" en Configuración
  General: asigna las cuentas del plan de cuentas modelo a los conceptos que
  estén sin cuenta, sin tocar los que ya la tienen.
- **1.2** — Los listados de entidades (Proveedores con compras, Clientes con
  ventas, Ítems de compras, Categorías, Marcas) ahora respetan el selector de
  año. Se agregó ese selector a las reglas por Categoría y por Marca.
- **1.1** — Se agregó la regla por Tipo de Producción (Bien / Servicio) en la
  cascada de Ventas con Factura, Notas de Crédito y Recibos de Venta, entre
  Producto/Categoría/Marca y General.
- **1.0** — Versión inicial.
