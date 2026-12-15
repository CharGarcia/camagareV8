---
titulo: Anexo transaccional (ATS)
resumen: Genera el archivo XML del anexo transaccional del periodo, con su validación y un Excel de revisión.
categoria: Impuestos
ruta_modulo: modulos/anexo-ats
tipo: modulo
visibilidad: todos
etiquetas: ats, anexo transaccional, xml, dimm, declaracion, compras, ventas, anulados, sri, sin ventas, solo compras, nota de debito, valores en cero, forma de pago, 500, pago al exterior, no residente, tipo de regimen, 332, fecha de retencion, retencion anterior, fecha documento sustento, excluir, ingresar en dimm, ingresar a mano, dimm rechaza, ya generado, ya presentado, presentado en el sri, marcar como presentado, sustitutiva, cargar dos veces, mes pasado
version: 1.15
orden: 30
estado: activo
---

El **anexo transaccional (ATS)** reporta al SRI el detalle de las transacciones
del periodo. Este módulo lo genera a partir de lo ya registrado en el sistema.

## Qué incluye

| Sección | De dónde sale |
|---------|---------------|
| Compras | Compras, liquidaciones de compra y retenciones emitidas |
| Ventas | Facturas de venta y demás comprobantes de venta *(opcional, ver abajo)* |
| Anulados | Los comprobantes anulados del periodo |

## Generar el anexo sin ventas

Reportar el módulo de ventas no le corresponde a todos los contribuyentes. Por
eso el formulario trae la opción **Incluir el módulo de ventas**, que viene **desactivada**: márquela si
le corresponde reportar ventas.

- **Activada**: el anexo lleva el detalle de ventas por cliente y el resumen
  por establecimiento.
- **Desactivada** (por defecto): el anexo sale solo con compras, liquidaciones y retenciones.
  El total de ventas del informante va en 0.00 y el Excel de revisión no trae la
  hoja *Ventas*.

Los **comprobantes anulados** se reportan en los dos casos: en el anexo son una
sección aparte, no forman parte del módulo de ventas.

El resultado indica siempre con qué se generó, para que no quede duda al
presentarlo: cuántos registros de compras y de ventas entraron, o un aviso
**Sin módulo de ventas** cuando la opción está desactivada.

Si no está seguro de qué le corresponde presentar, consúltelo con su contador:
el sistema respeta lo que usted elija, no decide por usted.

## Qué no incluye

No cubre RECAP, fideicomisos ni rendimientos financieros. Si la empresa tiene ese
tipo de operaciones, esa parte del anexo hay que completarla aparte.

## El resultado

Al generar se obtienen tres cosas:

- El **XML** del anexo, listo para cargar.
- Un **ZIP** con el archivo.
- Un **Excel de revisión** con el detalle en varias hojas, para cuadrar antes de
  presentar.

## Revisión antes de generar

Al pulsar **Generar**, el sistema primero **revisa** los documentos del periodo
con las mismas reglas que aplica el SRI al cargar el anexo. Si encuentra
errores, los lista abiertos, cada uno con el documento o la ficha que hay que
corregir, y **no genera el archivo**. Corríjalos y vuelva a pulsar
**Generar**. Si aun así necesita el archivo (p. ej. para revisarlo con su
contador), el botón **Generar de todas formas** lo crea con los errores
pendientes. Si la revisión no encuentra errores, el anexo se genera
directamente.

## Datos que el anexo toma de las fichas

Buena parte de lo que el SRI revisa no está en el documento, sino en la ficha del
proveedor o del cliente. Conviene tenerlas completas antes de generar:

| Dato | De dónde sale | Cuándo lo exige el SRI |
|------|---------------|------------------------|
| Sustento tributario | Campo del documento en **Compras** | Siempre, y tiene que ser uno de los permitidos para ese tipo de comprobante |
| Tipo de empresa del proveedor | Ficha del **proveedor** | Cuando el proveedor se identifica con pasaporte o identificación del exterior |
| Razón social del proveedor | Ficha del **proveedor** | Igual que el anterior (obligatoria desde mayo de 2016) |
| Tipo de identificación del cliente | Ficha del **cliente** | Siempre; en ventas el anexo solo admite RUC, cédula, pasaporte y consumidor final |
| Pago al exterior | Pestaña **ATS** del documento en Compras | Siempre; si el pago fue al exterior hay que indicar además país, convenio de doble tributación y sujeción a retención |
| Autorización del comprobante modificado | La factura (u otro comprobante) registrada en **Compras** que corrige la nota de crédito o débito | En toda nota de crédito o débito de compra |

Los clientes y proveedores del exterior se reportan como **pasaporte**: es el
código que el anexo usa para la identificación del exterior.

## Notas de crédito y débito de compra

Cada nota de crédito o débito recibida se reporta junto con el comprobante que
modifica: su tipo, su número y **su número de autorización**. El SRI pide la
autorización de ese comprobante, no la de la nota. Como la nota no la trae, el
sistema la busca entre las compras registradas:

- Mismo **proveedor** (por su RUC o cédula), mismo **número** de comprobante y
  mismo **ambiente** (pruebas o producción).
- En cualquier establecimiento del mismo RUC al que usted tenga acceso,
  empezando por el de la nota.
- Si el XML de la nota indica el tipo del comprobante modificado (por ejemplo,
  factura), solo vale un comprobante de ese tipo. Ese mismo tipo es el que se
  reporta; si la nota se registró a mano, se toma el del comprobante encontrado
  o, en último caso, factura.

Si no encuentra el comprobante, el anexo se genera igual con **9999999999**
como autorización, para que el archivo se pueda cargar, y la validación lo
avisa. Ese valor no es real: registre el comprobante y vuelva a generar el
anexo antes de presentarlo.

### Valores de las notas de débito sin desglose

Las bases e IVA de cada compra salen de las líneas registradas en **Compras**.
Hay notas de débito que no tienen ese desglose: las que llegaron del SRI antes
del 11-09-2026, las migradas sin líneas o las cargadas a mano sin tarifa. Antes
salían en el anexo con todos los valores en 0,00. Ahora el anexo las completa
solo:

1. Con los impuestos del **XML autorizado** de la nota, si está guardado. El
   aviso *nota(s) de débito sin desglose de IVA registrado en Compras; las bases
   e IVA se tomaron del XML* las lista.
2. Si no hay XML, las **estima** con la cabecera: la base es el total sin
   impuestos y la diferencia con el importe total es el IVA (sin diferencia, va
   como base 0%). El aviso *las bases se ESTIMARON* las lista: revise cada una y
   registre sus líneas en **Compras** antes de presentar.

Una nota de débito que ya tiene sus líneas con IVA se reporta tal como está.

## Formas de pago desde USD 500

Toda compra o liquidación de **USD 500 o más** (USD 1000 antes de 2024) debe
llevar su forma de pago en el anexo; las notas de crédito no la llevan. El
anexo usa las formas de pago registradas en el documento en **Compras**:

- Si una **nota de débito** no tiene ninguna (su XML muchas veces no las trae),
  se reportan las de la **factura que modifica**, si está registrada.
- Si aun así no hay ninguna, se reporta **20** (otros con utilización del
  sistema financiero) para que el SRI no rechace el archivo, y el aviso
  *sin ninguna registrada; se reportaron con 20* lista los documentos. Complete
  la forma de pago real en **Compras** y vuelva a generar el anexo.

## Cómo se usa

1. Elija el **periodo**. La pantalla propone el **mes pasado** (en enero,
   diciembre del año anterior), que es el que normalmente se presenta.
   **Limpiar** vuelve a esa sugerencia.
2. Decida si **incluye el módulo de ventas**.
3. Pulse **Generar** (abajo a la derecha de la tarjeta). Si la revisión previa
   muestra errores, corríjalos y vuelva a generar. El pie de la tarjeta resume
   el último periodo revisado: compras, ventas y errores encontrados.
4. Revise el **Excel** y cuadre los totales con sus declaraciones.
5. Descargue el XML o el ZIP y preséntelo.
6. Después de cargarlo en el SRI, pulse **Marcar como presentado en el SRI**
   (ver la sección siguiente).

## Aviso de ATS ya generado o presentado

Para no cargar dos veces el mismo anexo en el SRI, al elegir un periodo la
pantalla muestra, debajo de la tarjeta, lo que ya se hizo con él en **todo el
RUC** (todos los establecimientos a los que tiene acceso):

- **Aviso amarillo — ya generado**: cuántas veces se generó y se descargó el
  anexo de ese periodo, la última vez y por quién. Si ya lo cargó en el SRI,
  márquelo como presentado.
- **Aviso rojo — ya presentado**: el periodo está marcado como **presentado en
  el SRI**, con la fecha, el número de comprobante del SRI si se anotó y quién
  lo marcó. No lo vuelva a cargar.

**Marcar como presentado en el SRI**: botón del aviso. Pide la **fecha de
presentación** (no puede ser futura ni anterior al periodo), el **número de
comprobante del SRI** (opcional) y una observación. La primera marca del
periodo es la **original**; si el periodo se vuelve a presentar, la siguiente
marca queda como **sustitutiva**. Con el permiso de eliminar se puede
**Quitar** una marca puesta por error; solo cambia el sistema, no el SRI.

**Al pulsar Generar** sobre un periodo:

- ya **presentado**, se pide confirmar que se trata de una **declaración
  sustitutiva**;
- ya **descargado** pero no marcado, se pide confirmar que se quiere generar de
  nuevo.

Las generaciones y descargas salen de la auditoría del sistema; la marca de
presentado la pone el usuario, porque el sistema no se entera de la carga en el
SRI. Marcar el periodo requiere el permiso de **crear** del módulo.

## Errores frecuentes

- **Faltan compras del periodo**: compruebe que estén registradas y con la fecha
  correcta.
- **Un proveedor sale mal identificado**: revise su ficha; el anexo usa esos datos
  tal cual.
- **Los totales no cuadran con la declaración de IVA**: compare el Excel de
  revisión contra la declaración; suele ser un documento con fecha fuera del
  periodo.
- **"IdInformante debe tener 13 dígitos" o "debe terminar en 001"**: el RUC de
  la empresa está mal registrado en su ficha. El sistema solo comprueba el
  largo y la terminación; ya no aplica el algoritmo del dígito verificador,
  porque los RUC nuevos emitidos por el SRI no lo cumplen.
- **"El código de sustento tributario NN no está permitido para comprobantes
  tipo NN"**: cada sustento sirve solo para ciertos tipos de comprobante. Abra
  el documento en **Compras** y elija uno de los que ofrece la lista: al
  seleccionar el tipo de comprobante, el sistema ya filtra los válidos.
- **"Sin código de sustento tributario"** (aparece como advertencia): el
  documento no tiene el dato. El anexo reporta uno permitido para ese tipo de
  comprobante para que el archivo se pueda cargar, pero conviene completarlo en
  **Compras**: es una decisión contable, no un valor por defecto.
- **"Falta el tipo de proveedor" o "falta la razón o denominación social"**:
  ocurre con proveedores del exterior. Complete el **tipo de empresa** y la
  **razón social** en la ficha del proveedor.
- **"El tipo de identificación del cliente no es válido en Ventas"**: la ficha
  del cliente tiene un tipo de identificación que el anexo no reconoce. Elija en
  la ficha el que corresponda (RUC, cédula, pasaporte, identificación del
  exterior o consumidor final).
- **"Es un comprobante emitido en el exterior declarado como pago local"**
  (advertencia): abra la compra y complete la tarjeta *Pago al exterior* de su
  pestaña **ATS**. Una compra al exterior necesita el país del pago, el convenio
  de doble tributación y la sujeción a retención.
- **"El comprobante que modifica (…) no está registrado en Compras con su número
  de autorización"** (advertencia): una nota de crédito o débito corrige un
  comprobante que el sistema no encontró. Ocurre cuando la factura no se
  registró, se registró con otro proveedor, en el otro ambiente, como otro tipo
  de comprobante o sin número de autorización. Regístrela o corríjala en
  **Compras** y vuelva a generar el anexo. Mientras tanto la nota sale con
  autorización 9999999999, que no es un dato real.
- **"Al menos una base (baseNoGraIva, baseImponible, baseImpGrav o baseImpExe)
  debe ser mayor a 0.00"**: la compra no tiene ninguna base de IVA en su
  detalle, así que el anexo la reporta con las cuatro bases en cero y el SRI la
  rechaza. El aviso *Compras: N comprobante(s) tipo NN sin ninguna base de IVA*
  lista los documentos afectados. Abra cada uno en **Compras** y registre sus
  líneas con la tarifa de IVA que indica el comprobante. Dos casos frecuentes,
  ambos en **notas de débito (tipo 05)** del SRI:
  - El emisor declaró el impuesto con **base 0,00** aunque el total sin impuestos
    sea mayor (intereses por mora, código 6 = no objeto de IVA). Desde la versión
    2.25 de Compras el sistema corrige la base al registrar la nota y lo anota en
    sus Observaciones; para las ya registradas, el administrador ejecuta
    `database/2026-10-06_compras_nota_debito_base_cero.sql`.
  - La nota llegó antes del 11-09-2026 y quedó **sin detalle ni impuestos**,
    porque su XML no trae líneas sino *motivos*. El administrador ejecuta
    `database/2026-10-06_compras_nota_debito_detalle_desde_xml.sql`, que
    reconstruye el detalle desde el XML autorizado guardado en la compra (y
    después el anterior, por si esa nota también traía base 0,00). Las que no
    tengan XML se completan a mano.
- **"Debe seleccionar un tipo de régimen cuando el pago es a no residente"**:
  aparecía en las compras marcadas como pago al exterior. Desde la versión
  1.10 el anexo reporta el **régimen general** con el país del pago; basta con
  volver a generarlo. Si el proveedor está en un paraíso fiscal o en un
  régimen fiscal preferente, el sistema todavía no captura ese dato: avise a
  soporte.
- **"El concepto de retención en la fuente reportado [332] no es válido para
  tipo de pago"** o **"Es un pago al exterior sin retención de Renta"**: el
  332 (*no sujeto a retención*) solo sirve para pagos a residentes, y para
  pagos al exterior no existe un concepto equivalente. Si la compra **no**
  lleva retención (p. ej. bienes comprados a un país con convenio, como
  Colombia), abra la compra y en la pestaña **ATS**, tarjeta *Pago al
  exterior*, elija el **Concepto de Renta si no hay retención** (por ejemplo
  501): el anexo lo reporta con la base de la compra al 0 %. Si sí lleva
  retención, regístrela en **Retenciones en Compras** con su concepto 500 a
  525. Luego vuelva a generar el anexo.
- **"El ID CLIENTE [...] no es válido para el TIPO [C]"** o **"la cédula ... no
  es válida (no cumple el dígito verificador)"**: el cliente (o proveedor) está
  registrado con cédula, pero el número no cumple el dígito verificador, casi
  siempre por un error de digitación. Corrija la identificación en su ficha. Si
  es un extranjero, regístrelo con pasaporte o identificación del exterior.
  Las ventas ya emitidas no cambian; el anexo toma la identificación de la
  ficha al generarse.
- **"la retención ... tiene fecha ..., anterior a la del documento que
  sustenta"**: la retención se emitió antes que la compra o liquidación que la
  respalda. La Ley de Régimen Tributario Interno (art. 50) pide retener al pago
  o crédito en cuenta y entregar la retención dentro de los 5 días de recibido
  el comprobante de venta, así que no puede ser anterior a él. El DIMM del SRI
  **rechaza el anexo** con este documento (*"La FECHA DE EMISIÓN DEL
  COMPROBANTE DE RETENCIÓN [...] es anterior a la FECHA DE EMISIÓN DEL
  COMPROBANTE DE VENTA [...]"*). Qué hacer:
  - **Dentro del plazo de anulación** (hasta el día 7 del mes siguiente a la
    retención, o el lunes si cae en fin de semana): anúlela y emítala de nuevo
    con fecha igual o posterior al documento.
  - **Fuera de plazo**: en la revisión pulse **Generar sin N documento(s) con
    retención anterior (ingresarlos a mano en el DIMM)**. El XML sale sin esas
    compras o liquidaciones ni sus retenciones, y el **Excel de revisión** trae
    la hoja **«Ingresar en DIMM»** con todos sus datos (proveedor, serie, fechas,
    autorización, bases, IVA, retenciones de IVA, formas de pago, comprobante de
    retención y cada concepto de Renta en su propia fila) para ingresarlos a
    mano en el programa del SRI. La pantalla y las advertencias dicen cuántos
    documentos se excluyeron y cuáles. Queda registrado en la auditoría del
    módulo.
- **Aviso "Retenciones: ... declaran una fecha del documento de sustento
  distinta"**: la fecha del documento sustento escrita en la retención no es la
  fecha real de la compra o liquidación (p. ej. la liquidación se emitió otro
  día). El anexo reporta la fecha real del documento, así que no hay nada que
  corregir para presentarlo. Igual que en el caso anterior, solo se puede
  anular si todavía está en plazo.

Desde la versión 1.40 del módulo de **Retenciones en compras**, estas
retenciones ya no se pueden emitir: el sistema compara las fechas con las de la
compra o liquidación vinculada.

## Historial de cambios

- **1.15** — Al elegir un periodo, **aviso de ATS ya generado o descargado** (desde la auditoría, en todo el RUC) y nuevo botón **Marcar como presentado en el SRI** (fecha, número de comprobante del SRI, original/sustitutiva). Generar un periodo ya presentado o ya descargado pide confirmación. Las descargas del XML y del ZIP quedan en la auditoría. Ver *Aviso de ATS ya generado o presentado*.

- **1.14** — La revisión marca como **error** la retención con fecha **anterior** a la compra o liquidación que sustenta, porque el DIMM rechaza el anexo; si la retención ya no se puede anular, el botón **Generar sin … documento(s) con retención anterior** los saca del XML y el Excel los lista en la hoja **«Ingresar en DIMM»** para ingresarlos a mano. Además **avisa** cuando la fecha del documento sustento escrita en la retención no es la fecha real del documento. Los mensajes de la revisión identifican las liquidaciones como *Liquidación de compra* (antes decían *Compra*). La pantalla usa la misma tarjeta que los reportes (periodo arriba; resumen, **Limpiar** y **Generar** en el pie) y propone el **mes pasado**.

- **1.13** — Las **facturas de reembolso recibidas** se reportan como comprobante **tipo 41** (*emitido por reembolso*), como exige el SRI para el bloque *reembolsos*; con tipo 01 lo rechazaba. Si la compra tiene el sustento 08 (que el tipo 41 no admite y que el sistema asignaba por error), el anexo reporta 01 y lo avisa para corregirlo en Compras. El tipo 41 sale **sin retenciones** (ni el 332 automático): el SRI no las admite en ese comprobante; si la compra tiene una retención registrada, el anexo la omite y lo avisa. Los avisos de la revisión muestran cada comprobante con el **nombre del proveedor** (p. ej. *001-002-000014179 (PROVEEDOR S.A.)*), para ubicarlo en Compras.
- **1.12** — **Facturas de reembolso de gastos** (sustento 08): los comprobantes de los terceros reembolsados salían como campos sueltos dentro de la compra y el SRI rechazaba el archivo con *"El XML esta mal formado"*. Ahora la compra sale una sola vez, con todos sus terceros dentro del bloque *reembolsos* al final del detalle, y el total de bases reembolsadas suma los de todos. El monto de ICE de cada reembolso sale como *montoIceRemb*, el nombre que exige el SRI.
- **1.11** — Pago al exterior sin retención: el anexo reporta el **concepto de Renta** elegido en la compra o liquidación (500 a 525) con la base del documento al 0 %. Con convenio de doble tributación **SI**, *pagExtSujRetNorLeg* sale como "NA", como pide la ficha.
- **1.10** — **Revisión antes de generar**: el botón *Generar* primero revisa
  el periodo y, si hay errores, los muestra sin crear el archivo (queda la
  opción *Generar de todas formas*). La revisión detecta además las cédulas de
  clientes y proveedores que no cumplen el dígito verificador. Pago al
  exterior: el anexo reporta el tipo de régimen fiscal del exterior (régimen
  general) y el país en su campo, que el SRI exige al pagar a un no residente.
  Una compra al exterior sin retención de Renta ya no sale con el concepto 332,
  que el SRI rechaza para no residentes: la revisión pide registrar la
  retención con su concepto 500 a 525. La opción *Incluir el módulo de ventas*
  viene ahora desactivada por defecto.

- **1.9** — Las notas de débito de compra sin desglose de IVA ya no salen con
  los valores en 0,00: se toman del XML autorizado o, sin XML, se estiman con
  los totales de la cabecera, con un aviso en cada caso (ver *Valores de las
  notas de débito sin desglose*). Las compras de USD 500 o más sin forma de
  pago registrada ya no salen sin ella: las notas de débito toman la de la
  factura que modifican y, si no hay ninguna, se reporta 20 con un aviso (ver
  *Formas de pago desde USD 500*).
- **1.8** — El reporte muestra solo documentos de **producción**, aunque la empresa esté configurada en pruebas (ver el artículo *Los reportes solo muestran documentos de producción*).
- **1.7** — Nuevo aviso *Compras: N comprobante(s) sin ninguna base de IVA en su
  detalle*, con la lista de documentos y qué hacer, para explicar el error del
  SRI "al menos una base debe ser mayor a 0.00". Reparación de las notas de
  débito de compra registradas sin detalle desde el XML del SRI (ver *Errores
  frecuentes*).

- **1.6** — En las compras, el código de retención de renta (`codRetAir`) se informa
  siempre con el código del **Catálogo del ATS** (Tablas 3.x, p. ej. 312A), aunque la
  retención se haya registrado con otro código del catálogo (p. ej. 3120).

- **1.5** — Las notas de crédito y débito de compra reportan como autorización
  del comprobante modificado la de la **factura registrada en Compras**; antes
  se reportaba por error la de la propia nota. El tipo del comprobante
  modificado se toma del documento registrado o del XML del SRI (antes siempre
  factura). Si la factura no está registrada, la validación lo advierte. Nueva
  sección *Notas de crédito y débito de compra*.

- **1.4** — Nueva opción **Incluir el módulo de ventas** al generar: permite
  presentar el anexo solo con compras, liquidaciones y retenciones. Los
  comprobantes anulados siguen reportándose en ambos casos, y el resultado
  indica con qué se generó el archivo.
- **1.3** — El bloque de **pago al exterior** deja de salir siempre como pago
  local: se reporta lo que indique la compra en su pestaña *ATS* (tipo de pago,
  país, convenio de doble tributación y sujeción a retención). La
  validación previa avisa cuando un comprobante emitido en el exterior está
  declarado como pago local, o cuando un pago al exterior está incompleto.
- **1.2** — Correcciones de rechazos del SRI: el tipo y la denominación del
  proveedor se reportan en todos los comprobantes con pasaporte (antes solo en
  liquidaciones de compra) y el tipo de proveedor se deriva bien del tipo de
  empresa; el tipo de identificación del cliente en ventas se traduce al
  catálogo del anexo; y cuando el documento no tiene sustento tributario ya no
  se asume uno que el SRI rechace para ese tipo de comprobante. La validación
  previa detecta estos casos e identifica cada documento por su serie.
- **1.1** — Se elimina la validación del dígito verificador del RUC del
  informante; los RUC nuevos del SRI ya no siguen el algoritmo módulo 10/11.
- **1.0** — Versión inicial.
