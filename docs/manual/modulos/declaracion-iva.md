---
titulo: Declaración de IVA
resumen: Cálculo de la declaración de IVA del periodo, su asiento y el egreso del pago.
categoria: Impuestos
ruta_modulo: modulos/declaracion_iva
tipo: modulo
visibilidad: todos
etiquetas: iva, cambiar casillero, editar casillero a mano, se pierde el cambio de casillero, demora, lento, se tarda en generar, mostrar mas documentos, valor a pagar, casillero 485, casillero 481, casillero 480, casillero 483, liquidacion diferida, ventas a credito, ventas a plazo, iva diferido, impuesto a liquidar el proximo mes, articulo 67, personalizar, columnas del excel, iva a pagar sale en cero, casillero 902, casillero 499, casillero 484, casillero 564, factor de proporcionalidad, casillero 563, casillero 419, saldo credito tributario proximo mes, casillero 615, casillero 617, credito del mes anterior, casillero 605, casillero 606, declaracion de iva, notas de credito, aviso nota de credito, tarifa distinta, no objeto de iva, casillero 441, casillero 413, casillero negativo, nota de credito no resta, devoluciones en ventas, casillero 411, casillero 421, valor neto, formulario 104, selector de año, no aparece el año, año anterior, impuesto, credito tributario, saldo a favor, pagar iva, casilleros, detalle de casilleros, excel, exportar, filtrar, sumas, cuadrar, casillero 609, retenciones de iva, retenciones que me hicieron, retenciones emitidas, retenciones en compras, agente de retencion, casilleros 721 a 731, codigo de retencion, formula, suma de casilleros, casillero en blanco, no calcula, no genera la declaracion, error al generar, value too long, invalid byte sequence, nombre de producto largo, tildes, acentos, caracteres raros, notas de venta, nota de venta, rise, rimpe, negocio popular, casillero 508, casillero 518, casillero 509, total adquisiciones, notas de credito superan las ventas, notas de credito mayores que las ventas, devoluciones mayores que ventas, ventas negativas, notas de credito por compensar, compensar proximo mes, casillero 442, casillero 443, casillero 453, casillero 543, casillero 544, casillero 554, notas de credito en compras, saldo pendiente de notas de credito
version: 1.22
orden: 10
estado: activo
---

Este módulo arma la **declaración de IVA** del periodo a partir de las ventas y
compras registradas, y permite dejarla guardada con su asiento contable y el
egreso del pago.

## Periodo mensual o semestral

La declaración puede ser **mensual** o **semestral**, según cómo declare la
empresa. Al crearla se indica el tipo y el periodo:

- Mensual: año y **mes** (1 a 12).
- Semestral: año y **semestre**.

El selector de **año** muestra todos los años en que la empresa tiene
transacciones que entran en la declaración: facturas de venta, notas de crédito
y de débito, compras, liquidaciones de compra, retenciones (las que le hicieron
y las que emitió) e importaciones (por su fecha de nacionalización). Solo se
cuentan los documentos del ambiente de la empresa (pruebas o producción).
Al entrar al módulo queda seleccionado el **año más reciente** de esa lista; si
la empresa aún no tiene movimientos, el año del mes anterior.

## El recorrido

1. **Cree la declaración** del periodo.
2. **Calcule**: el sistema toma las ventas y compras del periodo.
3. **Revise** las cifras contra sus registros.
4. **Guarde** la declaración.
5. **Genere el asiento** contable (es un paso aparte).
6. **Genere el egreso** del pago, eligiendo a quién se paga y con qué concepto.

## Notas de crédito de venta: qué casilleros restan

Las notas de crédito de venta **autorizadas** del periodo restan de las ventas
en los casilleros que indique la configuración de casilleros IVA de la empresa
(tipo de documento *Nota de crédito venta*). Con la configuración estándar:

| Tarifa | Valor neto | Impuesto generado |
| --- | --- | --- |
| IVA vigente (15 %) | 411 | 421 |
| IVA 5 % | 435 | 445 |
| IVA 0 % | 413 | — |
| Exento de IVA | 441 | — |
| No objeto de IVA | sin casillero (configurable) | — |

El **valor bruto** (401, 403…) no se toca: en el formulario 104 el bruto son
las ventas del mes y el neto es el bruto menos las notas de crédito. Si en un
casillero las notas de crédito superan a las ventas, el casillero queda en cero
y la diferencia pasa al mes siguiente (ver *Cuando las notas de crédito superan
a las ventas*). En la
pestaña **Detalle de Casilleros**, cada nota de crédito aparece con valor
negativo bajo el tipo *Notas de crédito*.

Si una tarifa no tiene casilleros configurados para notas de crédito (por
ejemplo, el IVA 12 % de años anteriores), esas notas no restan nada. Revise la
configuración de casilleros IVA de la empresa.

### Aviso: notas de crédito que no restan donde corresponde

Cada nota de crédito resta en los casilleros de **su propia tarifa de IVA**, no
en los de la factura que corrige. Si se emitió con otra tarifa, la resta cae en
el casillero equivocado. Por ejemplo, una factura vendida al **IVA 0 %** (403 y
413) con su nota de crédito emitida como **No objeto de IVA** (441): el 413 queda
sin rebajar y el 441 queda negativo, así que se muestra en cero.

Para que no pase inadvertido, al presionar **GENERAR** aparece sobre el
formulario un recuadro amarillo, *Notas de crédito que no restan en el casillero
que corresponde*, con dos tipos de aviso:

| Aviso | Qué significa |
| --- | --- |
| **NC … → factura …** | La nota de crédito lleva una tarifa de IVA que la factura no tiene. Indica ambas tarifas y la base afectada. Si la línea de la nota está enlazada a una línea de la factura, se compara contra esa línea. |
| **Casillero …** | Un casillero que no es de valor neto ni de impuesto (por ejemplo, el valor bruto) quedó negativo. El formulario lo muestra en 0. Revise la configuración de casilleros IVA: las notas de crédito no deben restar en el valor bruto. |

Los mismos avisos salen al final de la hoja *Resumen 104* del Excel.

La solución es corregir la nota de crédito: debe llevar la **misma tarifa de IVA
que la línea de la factura** que devuelve. No se omiten ni se mueven valores del
formulario automáticamente, porque el formulario debe coincidir con los
comprobantes autorizados por el SRI.

## Cuando las notas de crédito superan a las ventas

Pasa cuando en un mes se emiten notas de crédito (devoluciones o descuentos)
por más de lo que se vendió, por ejemplo al devolver una venta grande de un mes
anterior. El instructivo del SRI para el formulario 104 indica que el valor neto
y el impuesto **no van negativos**: quedan en cero, y el excedente se declara en
el casillero **Notas de crédito por compensar el próximo mes**, para restarlo de
las ventas de los meses siguientes.

El módulo lo hace solo, casillero por casillero:

| Lado | Tarifa 0 %, exento o no objeto (base) | Tarifa diferente de cero (base) | Tarifa diferente de cero (impuesto) |
| --- | --- | --- | --- |
| Ventas | 442 | 443 | 453 |
| Compras (notas de crédito recibidas) | 543 | 544 | 554 |

Los números salen de las filas *Notas de crédito … por compensar próximo mes*
de la estructura del formulario. Si hay una sola fila por lado, todo va a esa.
Las filas informativas (por ejemplo, reembolsos como intermediario 535/545/555)
no se arrastran.

Ejemplo (IVA 15 %):

| Mes | Ventas | Notas de crédito | 411 | 421 | 443 | 453 |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | 2.000 (IVA 300) | 10.000 (IVA 1.500) | 0 | 0 | 8.000 | 1.200 |
| 2 | 5.000 (IVA 750) | pendiente del mes 1 | 0 | 0 | 3.000 | 450 |
| 3 | 15.000 (IVA 2.250) | pendiente del mes 2 | 12.000 | 1.800 | 0 | 0 |

- Lo pendiente se resta del **mismo casillero** el mes siguiente, hasta agotarse.
- **No es crédito tributario**: no pasa al 605/615 ni se usa para pagar
  retenciones. Solo descuenta ventas (o, en compras, el crédito tributario de los
  meses siguientes).
- El arrastre sale de la **declaración guardada** del mes anterior. Si ese mes no
  se guardó con **GUARDAR DECLARACIÓN**, el mes siguiente no recibe nada
  pendiente: guarde los meses en orden. Si cambia una nota de crédito de un mes ya
  declarado, vuelva a guardar ese mes y luego los siguientes.
- Sobre el formulario aparece un recuadro azul, *Notas de crédito por compensar*,
  con cada casillero afectado: lo que venía del mes anterior, lo que se compensó y
  lo que pasa al próximo mes. La misma tabla sale al final de la hoja *Resumen
  104* del Excel.
- Si la estructura del formulario no tiene la fila *Notas de crédito por
  compensar el próximo mes*, el recuadro lo avisa. Créela en **Configuración →
  Casilleros SRI** para que los valores se vean en el formulario.

## Notas de venta recibidas (RISE / negocios populares)

Las **notas de venta** que le entregan sus proveedores RISE o RIMPE negocio
popular se registran en **Compras** con el tipo de comprobante **02 - Nota de
venta** y la opción *Declaración de IVA*. En el formulario se declaran
**completas en los casilleros 508 (valor bruto) y 518 (valor neto)**, sin
importar la tarifa con que se haya registrado cada línea (0 %, 15 %, exento o sin
impuesto). Así no se pierde ninguna por haber elegido otra tarifa al registrarla.

- La nota de venta **no da crédito tributario**: solo se declara su base, nunca
  un IVA.
- Los casilleros salen de *Empresa → Form 104 IVA → Notas de Venta (Compra)*. Se
  usa la fila **Exento de IVA** (la que llena la *Carga Rápida* con 508/518); si
  esa fila está vacía, la primera tarifa que tenga casilleros. Si ninguna tiene,
  la nota de venta no se declara.
- El **total de adquisiciones (509/519)** suma también los casilleros 507/517
  (compras al 0 %) y 508/518.
- Las notas de venta registradas **antes** de este cambio se corrigen solas al
  pulsar **GENERAR** en el período, que vuelve a armar los casilleros de cada
  documento.

## Cómo se ve el formulario

El **Resumen 104** se muestra completo, sin recuadro que lo encierre: las
secciones se suceden una tras otra y quien se desplaza es la página, no una caja
interna. Antes el formulario vivía apretado en media pantalla con su propio
scroll.

Para que no se pierdan de vista, el **título, los filtros del periodo, los
botones (GENERAR, EXCEL, GUARDAR…) y las pestañas quedan fijos** en la parte
superior mientras se recorre el formulario. Los botones están en el pie de esa
tarjeta, a la derecha (GENERAR es el último), junto a las pestañas; arriba quedan
solo los filtros. El interruptor **Solo valores** sigue
disponible ahí para esconder las filas en cero.

## Detalle de casilleros: filtrar y ver sumas

La pestaña **Detalle de Casilleros** muestra, documento por documento, a qué
casillero fue cada valor. Sobre ella hay una barra de filtros que se puede
combinar libremente:

| Filtro | Qué hace |
| --- | --- |
| Tipo de documento | Deja solo facturas de venta, compras, retenciones, notas de crédito… |
| Casillero | Deja solo los valores que fueron a ese casillero. |
| Documento | Busca por número (por ejemplo `001-101` o el número completo). |
| Cliente / Proveedor | Busca por nombre **o por identificación (RUC/cédula)**. |
| Buscar (todo) | Texto libre sobre número, entidad, concepto, casillero y tipo. |

Debajo de los filtros se muestran las **sumas de lo que está filtrado en ese
momento**: cantidad de documentos, cantidad de registros y el total, más un
desglose con la **suma por casillero**. Al hacer clic en uno de esos casilleros
se filtra por él; un segundo clic quita el filtro. El botón **Limpiar** deja
todo como al inicio.

Los filtros trabajan sobre lo ya cargado, así que responden al instante y no
hace falta volver a presionar GENERAR.

La lista muestra **100 documentos a la vez**; el botón **Mostrar más documentos**,
al final, trae los siguientes. Los filtros y las sumas siempre toman todos los
documentos del periodo, aunque no estén a la vista.

### Cambiar a mano el casillero de un valor

Abra el documento y haga clic en el casillero que quiere cambiar. El valor queda
marcado con un triángulo amarillo (*Editado manualmente*) y pasa a sumar en el
casillero nuevo.

- El cambio **se conserva** al presionar GENERAR y al volver a guardar el documento.
- Para deshacerlo, escriba otra vez el casillero que tenía al inicio.
- Se descarta, y vuelve el casillero calculado, si después cambia el importe o la
  descripción de ese ítem, o el casillero configurado para esa tarifa. También si
  el documento se anula o se elimina.

## Exportar a Excel

El botón **EXCEL** descarga tres hojas:

- **Resumen 104**: el formulario tal como se ve en pantalla, incluidos los
  ajustes manuales que tenga puestos en ese momento (casilleros 615, 617, 481,
  484, 486 y 902), aunque todavía no haya guardado la declaración. Al final, si
  existen, se listan aparte los **casilleros con valor que no tienen fila en la
  estructura del formulario**.
- **Detalle Casilleros**: una fila por documento y casillero, con autofiltro.
  Al filtrar en Excel, la fila **TOTAL FILTRADO** de abajo se recalcula sola.
  Con el botón **Personalizar** (arriba a la derecha) se eligen las columnas de
  esta hoja, para usted o para toda la empresa; *Documento*, *Casillero* y
  *Valor* siempre salen. El Resumen 104 es el formulario oficial del SRI y no se
  personaliza.
- **Por Casillero**: cuadre del formulario contra los documentos — cuántos
  documentos aportaron a cada casillero, la suma de esos documentos, el valor
  del formulario y la diferencia. La columna *Observación* señala los casos a
  revisar.

### Si en el Excel falta un casillero

Un casillero puede tener valores sincronizados y aun así **no aparecer en el
formulario** si nadie creó su fila en *Configuración → Casilleros SRI*. El caso
típico es el **609** (retenciones en la fuente de IVA que le efectuaron): el
sistema lo usa para calcular el saldo a favor, pero sin su fila no se dibuja en
pantalla.

Esos casilleros salen igualmente en el Excel: al final de la hoja *Resumen 104*
y marcados en rojo en la hoja *Por Casillero* con la observación "Sin fila en la
estructura". Para que aparezcan también en el formulario hay que crear la fila
correspondiente en la configuración de casilleros.

## Retenciones de IVA: de dónde sale cada valor

El formulario toma las retenciones de IVA del periodo de dos módulos:

| Retenciones | Módulo de origen | Casilleros (configuración estándar) | Cuáles cuentan |
| --- | --- | --- | --- |
| Las que **le hicieron** sus clientes | Retenciones en ventas | 609 | Todas las no eliminadas con fecha del periodo |
| Las que **usted emitió** como agente de retención | Retenciones en compras | 721 (10 %), 723 (20 %), 725 (30 %), 727 (50 %), 729 (70 %), 731 (100 %) | Solo las **autorizadas por el SRI** con fecha del periodo |

Cada línea de la retención se relaciona por su **código de retención del SRI**
(9 = 10 %, 10 = 20 %, 1 = 30 %, 11 = 50 %, 2 = 70 %, 3 = 100 %), no por el
porcentaje. Con ese código el sistema ubica el concepto en *Empresa → Form 104
IVA → Retenciones SRI - IVA* y usa el casillero escrito en **Cas. Ventas** (las
que le hicieron) o en **Cas. Compras** (las que emitió). Esa configuración es
**por establecimiento**: cada uno debe tener sus casilleros llenos.

Si una retención no aparece en el formulario:

- Revise que en ese establecimiento el concepto de la retención tenga el
  casillero lleno. La pantalla muestra el concepto y el porcentaje, pero no el
  código: si hay dos conceptos con el mismo porcentaje, el que vale es el del
  código que trae el documento.
- Si es una retención emitida, confirme que esté **autorizada**; las que siguen en
  borrador o pendientes no cuentan.
- Compruebe que la fecha de emisión de la retención caiga dentro del periodo.
- Presione **GENERAR** para que el sistema vuelva a leer los documentos.

## Casilleros que suman otros (fórmulas)

En *Configuración → Casilleros SRI* un casillero puede definirse como la suma de
otros escribiendo una fórmula, por ejemplo `401+402+405`. Se aceptan `+`, `-`,
`*`, `/` y **paréntesis**, con la precedencia matemática de siempre, y también
separar los casilleros por coma (`401,402,405`). Los paréntesis se pueden anidar:
`((411+412)*2)/419`.

### Divisiones: el denominador en cero da cero

Cuando una fórmula divide y **el denominador vale cero, el resultado de esa
división es cero**, no un error. Es lo que corresponde en el formulario:

- Un **factor de proporcionalidad** como
  `(411+412+420+435+415+416+417+418) / 419` vale cero si no hubo ventas en el
  periodo (casillero 419 en cero).

Solo se anula esa división, no el resto: en `411+412/419`, si el 419 es cero, el
resultado sigue siendo el valor del 411.

### Cuando un casillero con fórmula sale en blanco

Puede quedarse en blanco por cuatro motivos, y el módulo **lo dice en un aviso
amarillo** sobre el formulario (y en el Excel), en vez de mostrar un cero sin
explicación:

- **La fórmula está en una columna que no tiene casillero.** Cada fila tiene tres
  columnas (Bruto, Neto, Impuesto) con su propio casillero y su propia fórmula.
  La fórmula de la columna *Bruto* solo alimenta al casillero de la columna
  *Bruto*: si el casillero está en *Impuesto*, la fórmula hay que escribirla en
  *Fórmula Impuesto*.
- **La fila es de tipo "título".** Esas filas se dibujan como un encabezado a
  todo lo ancho, sin columnas de valor: el resultado se calcula pero no se ve.
  Hay que cambiarla a tipo *valor*.
- **La fórmula menciona casilleros que no existen** en la estructura. Esos
  cuentan como cero; el aviso indica cuáles son. Si el resultado le importa, cree
  la fila de esos casilleros (ver *Casilleros de ajuste* más abajo).
- **Está mal escrita**: falta cerrar un paréntesis, sobra uno, o hay un operador
  sin su valor. El aviso dice cuál de esos es el caso.

Las fórmulas pueden apoyarse unas en otras (el 485 usa el 482, que sale del 429):
el sistema las resuelve en cadena.

## Casilleros de ajuste (los que se llenan a mano)

Algunos casilleros del 104 no salen de ningún documento: son ajustes
excepcionales que solo el contribuyente conoce. En el sistema aparecen como un
**campo escribible** (fondo amarillo) dentro del formulario, y lo que escriba se
guarda junto con la declaración:

| Casillero | Qué es |
| --- | --- |
| 623 | Saldo de crédito tributario del mes anterior por fusión o absorción de sociedades. |
| 622 | IVA devuelto o descontado por ventas a adultos mayores o personas con discapacidad. |
| 610 | Ajuste por IVA devuelto o descontado en adquisiciones con medio electrónico. |
| 611 | Ajuste por IVA devuelto o descontado en adquisiciones en zonas afectadas (Ley de solidaridad). |
| 612 | Ajuste por IVA devuelto y rechazado en adquisiciones e importaciones, imputable al crédito tributario. |
| 613 | Ajuste por IVA devuelto y rechazado en retenciones de IVA, imputable al crédito tributario. |
| 614 | Ajuste por IVA devuelto por otras instituciones del sector público. |
| 898 | Imputación al pago: impuesto (solo en declaraciones sustitutivas). |
| 615 / 617 | Saldo de crédito tributario que se arrastra al próximo mes. Lo calcula el sistema (ver *Cómo se calcula el valor a pagar*); escríbalo solo si necesita corregirlo. |
| 481 / 484 / 486 | Liquidación diferida del IVA por ventas a crédito. El 481 y el 484 los propone el sistema (ver *Ventas a crédito: liquidación diferida y casillero 485*); el 484 solo se puede escribir si la empresa usa liquidación diferida. |

Al escribir en cualquiera de ellos, **los casilleros que dependen de él se
recalculan al instante**: por ejemplo el 620 (subtotal a pagar) suma el 610 al 614
y resta el 622 y el 623, y el 902 resta el 898 del 859. Mientras no se llenen
valen cero, que es el caso normal.

Cualquier casillero que se marque como *editable* en *Configuración → Casilleros
SRI* se comporta así, sin necesidad de tocar el sistema.

## Ventas a crédito: liquidación diferida y casillero 485

El casillero **485 (impuesto a liquidar en el próximo mes)** solo tiene valor
cuando la empresa usa **liquidación diferida** del IVA (art. 67 de la Ley de
Régimen Tributario Interno): quien vende a crédito con un plazo de **un mes o
más** puede declarar el IVA de esas ventas en el mes siguiente. Se activa en
*Empresa → pestaña Form 104 IVA → liquidación diferida de IVA por ventas a
plazo*.

- **Sin liquidación diferida** (lo normal): todo el IVA de ventas se liquida en
  el mes. 484 = 482, 485 = 0 y 481 = 0.
- **Con liquidación diferida** el sistema calcula solo:
  - **481** (ventas gravadas a crédito): la base gravada con tarifa distinta de
    cero de las facturas autorizadas del mes cuya **forma de pago tiene un plazo
    de 30 días o más** (o 1 mes o más). Si una factura tiene varias formas de
    pago, cuenta solo la parte con plazo. El plazo es el que lleva la factura en
    sus formas de pago (el mismo del XML).
  - **480** (ventas de contado) = total de ventas gravadas − 481.
  - **484** (se liquida este mes) = el IVA de las ventas de contado:
    482 × 480 ÷ (480 + 481).
  - **485** (pasa al mes siguiente) = 482 − 484, es decir, el IVA de las ventas
    a crédito. Al mes siguiente aparece como **483**, y 499 = 483 + 484.

Los tres (481, 484 y 485) se recalculan al instante si usted corrige el 481 o
escribe su propio 484. Una declaración ya guardada conserva lo que se guardó;
**GENERAR** los vuelve a proponer desde los documentos.

Ejemplo: ventas gravadas por 39,00, de las cuales 10,00 se vendieron a 1 mes
plazo. 482 = 5,85 → 481 = 10,00, 480 = 29,00, 484 = 4,35 y 485 = 1,50.

Si sus facturas a crédito salen con plazo 0, el 481 queda en cero y todo se
liquida en el mes: revise el plazo en la forma de pago al emitir la factura.

## Cómo se calcula el valor a pagar

El valor a pagar sigue la cadena del formulario 104:

1. **IVA en ventas del mes (499)**: si la empresa **no** usa liquidación diferida,
   el 484 es igual al 482 (todo el IVA de ventas del mes, casillero 429) y el 499
   también. Con liquidación diferida, el 484 es el IVA de las ventas de contado y
   el de las ventas a crédito pasa al mes siguiente (485 → 483); ver *Ventas a
   crédito: liquidación diferida y casillero 485*.
2. **Crédito tributario aplicable (564)**: el IVA de las compras con derecho a
   crédito, multiplicado por el **factor de proporcionalidad (563)**. El factor es
   ventas con derecho a crédito ÷ total de ventas (419): si parte de sus ventas
   son con tarifa 0 % sin derecho a crédito, solo se toma esa proporción del IVA
   de compras. Las compras *sin derecho a crédito* (522) no cuentan.
3. **Impuesto causado (601)** = 499 − 564. Si el crédito es mayor, la diferencia
   es crédito a favor (602).
4. Se descuenta, en este orden:
   - primero el **crédito de compras**: el del mes anterior (605) más el sobrante
     del mes;
   - después el **crédito por retenciones**: el del mes anterior (606) más las
     retenciones que le hicieron este mes (609).
5. Lo que sobra de cada bolsa es el **saldo para el próximo mes**: 615 (compras) y
   617 (retenciones). Estos dos los calcula el sistema; las fórmulas que se les
   pongan en *Configuración → Casilleros SRI* no se aplican.
6. **Total a pagar (902)**: el subtotal (620, con los ajustes 610 a 614, 622 y 623),
   más las **retenciones de IVA que usted hizo a sus proveedores** (799 → 801), y
   menos la imputación al pago (898).

Ejemplo: IVA en ventas 1.000, crédito de compras 400, crédito del mes anterior
100 y retenciones que le hicieron 50 → a pagar 450, sin saldo para el mes
siguiente. Si el mes anterior dejó 100 de crédito y este mes el impuesto causado
es 20, se paga 0 y pasan **80** al mes siguiente en el 615.

El aviso automático de IVA a pagar (Automatizaciones) usa este mismo cálculo.

## El importe del egreso

El egreso del pago se genera por el valor del casillero **902 (Total impuesto a
pagar)** tal como aparece en el formulario. Es decir:

- Si el 902 tiene una fórmula configurada (por ejemplo `902 = (859-898)`), manda
  el resultado de esa fórmula.
- Si no tiene fórmula pero usted escribió un valor en el campo, manda ese.
- Si no hay ni fórmula ni valor escrito, manda el neto que calcula el sistema
  (ver *Cómo se calcula el valor a pagar*).

El botón **Generar Egreso** aparece cuando el 902 de la declaración guardada es
mayor que cero.

En el modal de **Generar Egreso** ese importe llega precargado y todavía se puede
cambiar a mano, por si hubo un abono previo u otro ajuste.

El asiento contable es distinto: cuadra contra el neto calculado por el sistema,
porque tiene que cerrar contra las cuentas de IVA en ventas, crédito tributario y
retenciones.

## Saldo a favor

Cuando el periodo termina con **saldo a favor**, el sistema lo arrastra
automáticamente al periodo siguiente como crédito tributario. No hay que anotarlo
a mano.

## Con egreso generado, se bloquea

Una vez generado el egreso del pago, **la declaración no se puede modificar**. Si
necesita corregirla, primero hay que **anular el egreso desde el módulo de
Egresos**; el sistema lo indica con ese mismo mensaje.

Es la misma lógica de los décimos: no se cambia lo que ya se pagó.

## Errores frecuentes

- **"No se puede reabrir la declaración de IVA: su egreso de pago (o su asiento) … es de un período contable cerrado"**: reabra ese período en Periodos Contables antes de reabrir la declaración.
- **"Esta declaración ya tiene un egreso generado"**: anule el egreso para poder
  modificarla.
- **"El tipo de período debe ser mensual o semestral"**: revise el tipo elegido.
- **Las cifras no coinciden con lo que espera**: compruebe que todas las facturas
  y compras del periodo estén registradas, y que ninguna tenga fecha fuera del
  periodo. Para ubicar la diferencia, use la hoja **Por Casillero** del Excel:
  compara casillero por casillero el formulario contra la suma de los documentos.
- **En el Excel falta un casillero**: probablemente no tiene fila en
  *Configuración → Casilleros SRI*. Revise la lista del final de la hoja
  *Resumen 104*.
- **Un casillero configurado con fórmula sale en blanco**: lea el aviso amarillo
  sobre el formulario, que dice exactamente por qué no se aplicó (ver
  *Casilleros que suman otros*).
- **No salen las retenciones de IVA**: siga la lista de *Retenciones de IVA: de
  dónde sale cada valor*. Si son retenciones emitidas (721 a 731) de periodos
  generados antes de la versión 1.7, vuelva a presionar GENERAR y guarde de nuevo.
- **Una declaración guardada antes de la versión 1.12 muestra el total a pagar en
  cero o muy bajo, o un saldo a favor que no corresponde**: ábrala, elija
  *Recalcular desde documentos* (o presione GENERAR) y guárdela de nuevo. Hágalo
  **en orden, desde el mes más antiguo**, porque cada mes toma el saldo (615/617)
  del anterior. Si ya tiene egreso, primero hay que reabrirla.

## Historial de cambios

- **1.22** — Nuevo diseño de las pestañas, igual en todo el sistema.
- **1.21** (23-12-2026) — **Las retenciones de renta ya no se mezclan con el IVA.** Los valores del Formulario 103 por pagos al exterior (casilleros 402 a 433) se sumaban en los casilleros del mismo número de este formulario, y las retenciones de renta aparecían en *Detalle de Casilleros*. Si tuvo pagos al exterior con retención, presione GENERAR y revise el periodo.
- **1.20** (23-12-2026) — **El casillero cambiado a mano ya no se pierde.** Antes, al guardar el cambio la pantalla regeneraba el periodo y volvía el casillero calculado, aunque avisara «Casillero actualizado». El cambio queda además en el registro de auditoría.
- **1.19** (23-12-2026) — **GENERAR mucho más rápido.** Los documentos del periodo se procesan en bloque y no uno por uno. Mientras se genera, puede seguir trabajando en otras pestañas. Si algo falla a mitad, los casilleros quedan como estaban. En *Detalle de Casilleros* se muestran 100 documentos a la vez, con el botón **Mostrar más documentos**; los filtros y las sumas siguen tomando todos.
- **1.18** (21-12-2026) — **Notas de crédito que superan a las ventas o compras.** El casillero queda en 0 y el excedente pasa a *Notas de crédito por compensar el próximo mes* (442 al 0 % y 443/453 gravado en ventas; 543 y 544/554 en compras), que se resta solo del mismo casillero en la declaración del mes siguiente, como indica el instructivo del formulario 104. Antes esa diferencia se perdía. Nuevo recuadro azul en pantalla y tabla en el Excel.
- **1.17** (13-12-2026) — La tarjeta de filtros y el formulario (Resumen 104 / Detalle de Casilleros) se muestran como dos tarjetas separadas, igual que en los demás reportes.
- **1.16** (13-12-2026) — **Casillero 485 con liquidación diferida.** El 481 (ventas a crédito) se calcula desde el plazo de las formas de pago de las facturas (30 días o más), el 484 queda en el IVA de las ventas de contado y el 485 en el IVA de las ventas a crédito, que pasa al 483 del mes siguiente. Antes el 484 arrancaba igual al 482 y el 485 salía siempre en cero. Nuevo botón **Personalizar** para elegir las columnas de la hoja *Detalle Casilleros* del Excel.
- **1.15** — Los botones **GENERAR**, **EXCEL**, **GUARDAR DECLARACIÓN**, **GENERAR ASIENTO** y **GENERAR EGRESO** pasan al pie de la tarjeta de filtros, a la derecha; arriba quedan solo los filtros.
- **1.14** — Las **notas de venta** recibidas (compras tipo 02) se declaran completas en los casilleros 508/518, con cualquier tarifa en sus líneas. Antes solo entraban las líneas registradas como *Exento*: las de 0 %, 15 % o sin impuesto no llegaban a ningún casillero. El total 509/519 suma ahora también el 507/517 y el 508/518.
- **1.13** — Reabrir revisa primero que ni el egreso de pago ni el asiento estén en un período cerrado. Antes podía anular el egreso y fallar en el asiento, dejando la declaración a medio reabrir.
- **1.12** — **Corrección del valor a pagar.** El casillero 484 queda igual al
  482 cuando la empresa no usa liquidación diferida (antes quedaba en cero, y con
  él el 499, el 601 y el 902: el IVA en ventas no llegaba al total a pagar). Los
  saldos para el próximo mes (615 y 617) los calcula el sistema y ya no pierden
  el crédito del mes anterior ni las retenciones sobrantes. El factor de
  proporcionalidad (563) divide entre el total de **todas** las ventas (antes
  podía salir mayor a 1). El botón *Generar Egreso* se basa en el 902. El aviso
  automático de IVA a pagar usa el mismo cálculo que la declaración e incluye el
  crédito del mes anterior y las retenciones hechas a proveedores (etiquetas
  nuevas `{credito_anterior}` y `{retenciones_efectuadas}`; `{notas_credito}` y
  `{notas_credito_compra}` salen en cero porque el IVA ya viene neto).

- **1.11** — Aviso de **notas de crédito que no restan en el casillero que
  corresponde**: sale cuando la nota lleva una tarifa de IVA distinta a la de la
  factura que corrige (por ejemplo, venta al 0 % y nota como *No objeto*), o
  cuando un casillero queda negativo y el formulario lo muestra en cero. Aparece
  sobre el formulario y en el Excel.

- **1.10** — **Las notas de crédito de venta vuelven a restar en la
  declaración.** No restaban en ningún casillero: al guardarlas, el sistema
  buscaba su configuración de casilleros con un nombre que no existía y las
  omitía. Ahora restan en el valor neto y el impuesto de su tarifa (411/421,
  435/445…), aparecen en la pestaña *Detalle de Casilleros* y dejan de contarse
  si se anulan o eliminan. En los periodos ya generados, presione **GENERAR**
  para recalcular. Si el periodo ya estaba guardado, vuelva a guardarlo.

- **1.9** — El selector de año ya muestra todos los años con transacciones de
  la declaración: ventas, notas de crédito y de débito, compras, liquidaciones,
  retenciones e importaciones. Antes solo miraba las facturas de venta (y las
  compras únicamente si no había ninguna venta), así que un año con solo
  compras o retenciones no aparecía. Al abrir el módulo queda seleccionado el
  año más reciente con transacciones.

- **1.8** — **GENERAR y GUARDAR ya no fallan por un ítem con nombre largo y
  tildes.** Al sincronizar el periodo, cada casillero guarda el nombre del
  producto o servicio que lo originó. Ese nombre se recortaba mal: si el corte
  caía justo sobre una letra acentuada (*á*, *é*, *ó*, *ñ*…), el texto quedaba
  partido a la mitad y la base rechazaba la operación con un error técnico
  (*invalid byte sequence for encoding UTF8*), dejando el periodo sin generar.
  Ahora el recorte respeta los caracteres completos y deja sitio para las
  etiquetas "(Base)" y "(IVA)". Afecta a facturas de venta, compras,
  liquidaciones de compra y notas de crédito.

- **1.7** — Las retenciones de IVA emitidas como agente de retención (casilleros 721 a
  731) ya llegan al formulario. Antes ninguna entraba: el módulo buscaba las retenciones de
  compra con un estado que nunca tienen y, al presionar GENERAR, borraba incluso las que se
  habían registrado al guardarlas. Si las fórmulas de su formulario suman esos casilleros al
  total a pagar (799, 801, 859, 902), ese total y el egreso cambian al regenerar el periodo.
  Se documenta de dónde sale cada retención y con qué código se relaciona.
- **1.6** — El egreso se genera por el casillero 902 tal como se ve en el formulario: si el
  902 tiene fórmula configurada, esa manda sobre el neto calculado internamente. Antes la
  pantalla mostraba el resultado de la fórmula y el egreso salía por otro importe, y además
  quedaba bloqueado cuando el neto interno era cero.
- **1.5** — Se agregan a la estructura los casilleros de ajuste que faltaban (623, 622,
  610 a 614 y 898), con las descripciones del formulario oficial. Ahora cualquier casillero
  marcado como editable se guarda con la declaración y se exporta al Excel, no solo los seis
  que tienen columna propia en la tabla.
- **1.4** — Las fórmulas que dividen ya no fallan cuando el denominador es cero (factores
  de proporcionalidad como el 563 e interruptores como (615/615)*609): esa división vale
  cero. El aviso de fórmula no aplicada dice ahora el motivo exacto (paréntesis sin cerrar,
  operador sin valor…) en vez de un mensaje genérico de sintaxis.
- **1.3** — El Resumen 104 se muestra completo, sin la caja de media pantalla que lo
  encerraba: ahora se desplaza la página. El título, los filtros, los botones y las
  pestañas quedan fijos arriba. El detalle de casilleros también se extiende libre.
- **1.2** — Aviso cuando una fórmula configurada no se aplica (columna sin
  casillero, fila de tipo título, casilleros inexistentes o sintaxis inválida);
  antes el campo salía en blanco sin explicación. Las fórmulas ahora toleran
  comas como separador y prefijos o adornos alrededor del código, y se resuelven
  en más pasadas encadenadas. Se agrega la fila del casillero **609**
  (retenciones de IVA que le efectuaron) a la estructura del formulario.
- **1.1** — Filtros y sumas en la pestaña *Detalle de Casilleros* (por tipo de
  documento, casillero, número de documento y cliente/proveedor). El Excel pasa a
  tres hojas: se agregan el detalle plano con autofiltro y totales, y el cuadre
  *Por Casillero*; el Resumen 104 exporta los ajustes manuales que estén en
  pantalla y ya no oculta los casilleros sin fila en la estructura.
- **1.0** — Versión inicial.
