---
titulo: Estados financieros
resumen: Estado de resultados y estado de situación financiera a partir de los asientos contables.
categoria: Contabilidad
ruta_modulo: modulos/estados_financieros
tipo: modulo
visibilidad: todos
etiquetas: demora, lento, elegir meses, rango de meses, de enero a julio, desde mes hasta mes, comparar con ventas, comparar con compras, ventas menos notas de credito, ventas vs ingresos, compras vs gastos, diferencia por mes, estados financieros, cuadre con modulos, cartera migrada no cuadra, cuentas por cobrar migradas, proveedores migrados, asientos migrados, ventas migradas no cuadran, cuenta del sistema anterior, compras vs gastos, gastos no cuadran con compras, cuadre de gastos, compras sin asiento, ventas vs contabilidad, ventas no cuadran con ingresos, cuadre de ventas, costo de ventas vs kardex, cuadre del estado de resultados, tarjetas por liquidar, cuenta puente de tarjetas, activos fijos vs contabilidad, depreciacion acumulada vs contabilidad, cuadre de caja, caja vs contabilidad, anticipos vs contabilidad, cuadre de anticipos, cuadrar contabilidad con modulos, contabilidad vs bancos, contabilidad vs cartera, contabilidad vs inventario, comprobar con contabilidad, no cuadra con el modulo, balance, estado de resultados, situacion financiera, perdidas y ganancias, activo pasivo patrimonio, reportes por periodos, comparativo mensual, horizontal por mes, editar cuenta desde el balance, codigo sri, supercias, entidades de control, pdf con logo, firma del contador, firma del representante legal, balances firmados, excel por niveles, columnas por nivel, exportar excel, establecimiento, varios establecimientos, sucursal, sucursales, mismo ruc, todos los establecimientos, matriz, asientos pendientes de otro establecimiento, balance descuadrado, no cuadra, partida doble, asiento descuadrado, donde esta la diferencia, diferencia del balance, cuenta eliminada, periodo cerrado, documentos sin asiento, balance incompleto, saldo final del mayor auxiliar, saldo inicial del mayor auxiliar, saldo anterior, datos societarios, socios, accionistas, nomina de socios, administradores, gerente general, presidente, comisario, capital suscrito, capital pagado, expediente supercias, objeto social, niif para pymes, marco contable, representante legal, correo del contador, personalizar, quitar columna codigo, ocultar filtros, pdf horizontal, presentacion anual, paquete anual, estados financieros comparativos, año anterior, notas explicativas, notas a los estados financieros, supercias, superintendencia de compañias, balance anual, estado de cambios en el patrimonio pdf, estado de flujos de efectivo pdf, cerrar presentacion, actualizar cifras, informe de gerencia, informe del gerente, informe del comisario, acta de junta general, acta de junta universal, junta ordinaria, quorum, convocatoria, destino de utilidades, reserva legal, dividendos, utilidades acumuladas, nomina de administradores, documentos para la superintendencia, aprobacion de balances, firma electronica, firmar balances, firmar estados financieros, firma del contador, firma de socios, p12, pfx, firmaec, enlace de firma, firmar por correo, documentos firmados, varias firmas en un pdf, zip, paquete de entrega, cargar a la superintendencia, portal supercias, informe de auditoria externa, auditoria externa, anexos, subir pdf, primer ejercicio, primer año, compañia nueva, sin año anterior, sin comparativo, un solo año, borrador del informe, redactar informe de gerencia, redactar acta, sello de firma, firma visible, firmado electronicamente por, ver la firma en el pdf, integridad del balance, controles del balance, asientos anulados no suman, partida doble, asientos repetidos, saldos iniciales, resolver ahora, traer saldos del año anterior, faltan saldos iniciales, asiento de apertura, documentos sin asiento, comparar con cuentas por cobrar, comparar con cuentas por pagar, comparar con bancos, cartera vs contabilidad, bancos vs contabilidad, saldo por mes, boton comparar, comparar costo de ventas, comparar caja, comparar inventarios, comparar anticipos, comparar activos fijos, patente municipal, patente, impuesto de patente, 1.5 por mil, 1,5 por mil, uno punto cinco por mil, activos totales, impuesto municipal, municipio, ordenanza, tabla de la patente, cuanto pago de patente, pasivo corriente, pasivos contingentes, cootad, patente quito, patente guayaquil, tabla de referencia, compartir tabla, tarifa unica 15 dolares, no obligados a llevar contabilidad, asistente ia, inteligencia artificial, chat, preguntar a la ia, caja en negativo, saldo negativo, saldo contrario, cuadrar el balance, ajustes, asiento de ajuste, reclasificacion, por que no cuadra, diagnostico, creditos del asistente, propuesta de asiento, asiento borrador, ajuste asistido, normativa, cuentas protegidas, declaración sustitutiva, cifra objetivo, reserva legal, participación trabajadores, otro resultado integral, apertura, renta declarada, F101, gastos no deducibles, ajuste asistido, nuevo asiento, asiento manual, hacer un ajuste, asiento desde el balance, ajustar una cuenta, ajuste desde estados financieros, corregir saldo, registrar asiento, dejar en cero una cuenta, asiento en curso, no se pierde el asiento, cerrar el modal sin perder, agregar varias cuentas al asiento, continuar asiento, saldar cuenta, cerrar saldo de una cuenta, reemplazar cuenta, cambiar cuenta, cambiar una cuenta por otra, cuenta equivocada, reclasificar cuenta, mover saldos de cuenta, unificar cuentas, deshacer reemplazo, pdf firmado, balance firmado electronicamente, firmar el pdf del balance
version: 1.61
orden: 50
estado: activo
---

Este módulo arma los dos informes contables principales a partir de los asientos:

- **Estado de resultados**: ingresos menos gastos de un periodo. Dice si se ganó
  o se perdió.
- **Estado de situación financiera**: activo, pasivo y patrimonio a una fecha.
  Dice qué se tiene y qué se debe.

También permite consultar el **mayor auxiliar** de una cuenta y exportar los
informes.

## Antes de generarlos

Los estados financieros solo son fiables si la contabilidad está completa. Por
eso, al abrir el módulo, el sistema **pregunta si desea generar los asientos
pendientes** cuando detecta documentos sin contabilizar. No cuenta las facturas de
venta en cero que no tienen valor que contabilizar (p. ej. descuento del 100 % sin
cuenta de Descuento): esas no requieren configuración y nunca tendrán asiento.

Mientras busca, abajo a la derecha aparece el aviso **Buscando asientos
contables pendientes…** con el tiempo que lleva; el botón **Mostrar** queda
inactivo hasta que termina. En empresas con muchos documentos la búsqueda
puede tardar. **Omitir** corta la búsqueda y deja usar el reporte enseguida
(equivale a continuar sin generar).

Al pulsar **Generar ahora**, la ventana *Generando asientos…* muestra el módulo
que se está procesando, cuántos documentos lleva de ese módulo (por ejemplo
*350 de 2.000*), los asientos generados hasta el momento y el tiempo
transcurrido. Los módulos con muchos documentos se procesan por partes, así
que la barra avanza aunque haya miles. **Cancelar** detiene el proceso al
terminar la parte en curso y conserva lo ya generado.

### Descargar el aviso en PDF

Si al terminar quedan asientos sin generar, el aviso final dice qué falta
configurar, en qué documentos y qué cuentas. El botón **Descargar PDF** de ese
aviso lo entrega completo (todos los grupos de documentos, no solo los primeros
que caben en la ventana) para **imprimirlo, descargarlo o verlo**. Así puede ir
a Configuración Contable con la lista a la vista, sin volver a generar solo para
leer el aviso otra vez. Al cerrar el PDF el aviso sigue en pantalla. El mismo
botón está en Asientos Contables, Balance de Comprobación y Mayores.

Si continúa sin generarlos, los informes saldrán sin esos movimientos. Es válido
para una consulta rápida, pero no para presentar nada.

Si la empresa activa es la **matriz** de un RUC con varios establecimientos, el
mismo aviso lista además **los otros establecimientos que tienen asientos
pendientes** y cuántos documentos le faltan a cada uno. Desde la matriz solo se
avisan: **Generar ahora** genera los del establecimiento activo; los de cada
uno de los demás se generan cambiando a ese establecimiento y abriendo este
módulo. Si solo los otros tienen pendientes, el aviso lo dice y permite
continuar.

## Controles de integridad: qué revisa el sistema en cada balance

Cada vez que genera el Estado de Resultados, el Estado de Situación Financiera o el
Balance de Comprobación, el sistema revisa las fechas elegidas con **las mismas
reglas con que suma el reporte**. Si encuentra algo, sobre el reporte aparece un
aviso amarillo con **una línea por problema**: cuántos son, hasta cinco ejemplos y
cómo se corrige. El reporte se muestra igual: el aviso dice qué le falta o qué
está sumando mal.

**Qué suma el reporte** (las reglas, siempre las mismas):

- Solo asientos **contabilizados**. Los **anulados** y los **eliminados** nunca
  suman, ni ninguna de sus líneas.
- Solo asientos de **producción** (ambiente 2), aunque la empresa esté trabajando
  en pruebas.
- Solo el movimiento **dentro de las fechas**, más el asiento de apertura del
  primer día. El asiento de cierre del ejercicio no se cuenta.
- Solo cuentas vigentes del plan de cuentas.

**Qué avisa:**

| Línea del aviso | Qué significa | Cómo se corrige |
|---|---|---|
| Faltan asientos | Documentos del rango (de períodos abiertos) que siguen sin asiento: el reporte no los refleja | No cuenta los documentos en cero que no tienen valor que contabilizar. **Generar ahora** en el aviso de asientos pendientes; si alguno no se genera, ese aviso dice qué cuenta falta |
| Partida doble | Asientos cuyo Debe no suma lo mismo que su Haber | Con los botones **Corregir aquí** del mismo aviso, en Asientos Contables o en la pestaña *Asiento contable* del documento |
| Asientos de documentos que no valen | Asientos que suman aunque su documento está **anulado**, **eliminado** o es **de pruebas** | Anularlos en Asientos Contables o desde Auditoría Contable |
| Asientos repetidos | Un documento con más de un asiento contabilizado: su valor se cuenta dos veces | Dejar uno solo (anular los demás) o **Regenerar** en Auditoría Contable |
| Asientos que no se suman | Asientos del rango en **borrador** (u otro estado) o sin ambiente | Con los botones **Corregir aquí** del mismo aviso, o en Asientos Contables: cuadrarlos y guardarlos, o anularlos |
| Saldos iniciales | Hay movimientos de activo, pasivo o patrimonio **antes** de la fecha inicial y no hay asiento de apertura ese día: el Estado de Situación y los saldos del Balance de Comprobación no traen lo acumulado | Con el botón **Resolver ahora** del mismo aviso (ver *Resolver los saldos iniciales desde el aviso*), con el **Cierre del Ejercicio** del año anterior o registrando el asiento de apertura en esa fecha |
| Documentos en borrador | Facturas, notas de crédito y de débito de venta en borrador: ya suman en Cuentas por Cobrar pero no tienen asiento | Autorizarlas o anularlas |
| Períodos cerrados | Documentos sin asiento con fecha en un período cerrado | Reabrir el período y generar sus asientos |

**Corregir desde el aviso.** Debajo del texto, **Corregir aquí** trae un botón por
cada asiento en borrador o descuadrado (hasta 50 de cada tipo). Al pulsarlo se abre
el asiento en esta misma pantalla: corríjalo hasta que cuadre y pulse *Guardar*
(queda contabilizado), o anúlelo si no corresponde. El reporte y el aviso se vuelven
a cargar solos.

- Aparece solo si tiene permiso de **modificar** en Asientos Contables.
- Salen los asientos de la **empresa activa**. Para los de otro establecimiento,
  cambie de empresa.
- No sale botón para los asientos *sin ambiente* ni para los de un ambiente (pruebas
  o producción) distinto del que tiene configurado la empresa.
- Si la fecha del asiento está en un **período cerrado**, no se guarda hasta
  reabrirlo.

### Resolver los saldos iniciales desde el aviso

1. Pulse **Resolver ahora** debajo del aviso. El sistema calcula los saldos al 31-12 del
   año anterior. Todavía no guarda nada.
2. Revise el resumen: activos, pasivos, patrimonio y resultado del año. Si a ese año le
   faltan asientos o tiene borradores, la ventana lo dice: corríjalo antes, porque lo que
   falte no entrará en los saldos.
3. Marque la casilla de confirmación y pulse **Traer saldos y cerrar**. El reporte se vuelve a
   cargar con los saldos incluidos.

- Es el mismo [Cierre del Ejercicio](modulos/cierre-ejercicio): registra la apertura al 01-01 y
  **bloquea el año anterior**. Se deshace en ese módulo con *Revertir cierre*.
- Si falta un paso previo (cuentas sin configurar, una apertura ya registrada, asientos
  descuadrados), la ventana muestra un botón para ir a corregirlo. Después, pulse **Volver a revisar**.
- Requiere permiso de **crear** en Cierre del Ejercicio. Sin él, el aviso indica que lo pida
  al administrador.
- Trabaja con la **empresa activa**. Para otro establecimiento, cambie de empresa.
- Si el reporte empieza a mitad de año, el botón es **Consultar desde el 01-01**.

Cuenta como apertura la que genera el Cierre del Ejercicio, la registrada con tipo
*apertura* y un asiento de ese día que solo usa cuentas de activo, pasivo y
patrimonio con cuatro líneas o más.

Con **Todos los establecimientos** y en el **Consolidado por RUC**, cada línea
dice de qué establecimiento es. Un balance sin aviso cumple todas estas reglas en
las fechas elegidas.

## Reportes de períodos cerrados con documentos sin asiento

Los documentos con fecha en un **período contable cerrado** no se cuentan como
asientos pendientes (ver [Períodos contables](modulos/periodos-contables)). Si
las fechas del reporte incluyen alguno de esos documentos sin asiento, sobre el
reporte aparece un aviso amarillo, por ejemplo: *«Este reporte no incluye 2
documento(s) sin asiento contable de períodos cerrados dentro de las fechas
elegidas (Recibos de Venta 2)…»*. El reporte se muestra igual; el aviso solo
indica que no los refleja.

- Solo mira las fechas del reporte: un balance de 2025 no avisa por documentos
  de 2022 que se decidió no contabilizar.
- Con **Todos los establecimientos** y en el **Consolidado por RUC**, el aviso
  indica qué establecimiento tiene esos documentos.
- Si deben reflejarse, reabra el período, genere sus asientos y vuelva a
  cerrarlo.

## Cómo se generan

1. Indique el período (ver *Elegir el período por meses*) o escriba las **fechas**.
2. Elija el estado que necesite y presione **Mostrar**.
3. Expórtelo si va a presentarlo o archivarlo.

### Elegir el período por meses

No hace falta escribir las fechas: elija el **Año**, **Desde mes** y **Hasta mes**, y
*Fecha Inicio* y *Fecha Fin* se llenan solas, del primer día del primer mes al último
día del último.

- **De enero a julio**: basta con poner **Julio** en *Hasta mes*, porque *Desde mes* ya
  está en Enero.
- **Un solo mes**: elija el mismo mes en los dos.
- **Todo el año**: Enero y Diciembre (así abre la pantalla).
- Si elige los meses al revés, el otro se iguala al que acaba de poner.
- Para un corte a mitad de mes o un rango de varios años, escriba las fechas: los
  meses muestran «—» cuando las fechas no son meses completos de un mismo año.

Después presione **Mostrar**.

### Los avisos de control aparecen después del reporte

El reporte sale primero y los avisos (documentos sin asiento, asientos descuadrados,
etc.) aparecen encima unos instantes después. Si no se pudieron revisar, la pantalla
lo dice.

### Cómo está organizada la pantalla

- Arriba, una **tarjeta fija** (no se esconde al bajar por el reporte) con el
  título y los filtros. Su pie muestra, a la derecha, el botón **Mostrar** y,
  a la izquierda, los **totales del
  reporte mostrado**: en Situación Financiera, *Activos*, *Pasivos*,
  *Patrimonio* y si **cuadra** (o la diferencia entre Activo y Pasivo +
  Patrimonio); en Resultados, *Ingresos*, *Costos*, *Gastos* y la *utilidad o
  pérdida del ejercicio*. En los reportes por periodos, Situación muestra el
  último periodo y Resultados el total.
- Debajo, el **reporte**, con las exportaciones (PDF, Excel, Renta SRI,
  Supercias…) y *Consolidado por RUC* en su cabecera. La
  página completa baja al recorrer el reporte.
- En la cabecera de la tarjeta, a la derecha: **Datos societarios** (solo
  sociedades, ver más abajo) y **Personalizar**.

### Personalizar el reporte

El botón **Personalizar** permite, a cada usuario para sí mismo y a los
administradores (nivel 2 y 3) para toda la empresa:

- Quitar la columna **Código** (en pantalla y en el PDF; su espacio pasa a la
  columna Cuenta) y la columna **Ent. control** (solo existe en pantalla).
- Quitar la columna **Cuadre** (botones *Revisar*) de Situación Financiera y
  Resultados. Oculta, el sistema tampoco hace la comparación con los módulos.
- Elegir si el **PDF** sale vertical u horizontal. *Automática* es lo de
  siempre: vertical para un periodo y horizontal para el comparativo por meses.
- Ocultar los filtros **Nivel**, **C. Costo** y **Proyecto**. Un filtro oculto
  deja de filtrar: el reporte sale con todos los niveles, todos los centros de
  costo y todos los proyectos.

Se configura por separado para *Situación financiera y resultados* y para *Por
periodos*. Las columnas de valores (niveles o meses) siempre se muestran y el
**Excel** conserva su diseño. Sin personalizar, el reporte sale igual que
antes. Ver [Personalizar un reporte](guias/personalizar-reportes).

### Formatos de exportación

- **PDF** y **Excel**: el reporte tal como se ve, con el nivel de agrupación
  elegido.
- **Formato del PDF**: cada página lleva en la cabecera el **logo** de la
  empresa, su razón social, RUC, dirección y contacto, el nombre del estado y
  el periodo ("Del … al …" en resultados, "Al …" en situación financiera), más
  la línea de filtros aplicados (nivel, centro de costo y proyecto). Las
  cuentas se muestran con sangría y peso según su nivel, y los **valores van
  escalonados** al estilo contable: los de nivel 1 y los totales pegados al
  borde derecho y cada nivel más profundo un poco más a la izquierda (en el
  comparativo por meses solo cuando la columna del mes deja espacio). Los
  totales y el resultado del ejercicio van resaltados (verde utilidad, rojo
  pérdida). Al
  final aparecen las **firmas del Representante Legal y del Contador** con su
  nombre y C.I./RUC. Esos datos, igual que el logo, se toman de
  **Configuración › Empresas** (campos *Representante legal*, *Cédula/RUC del
  representante*, *Contador* y *RUC del contador*); si están vacíos, la línea
  de firma sale sin nombre para llenarla a mano. El pie muestra la fecha de
  emisión y "Página N de M".
- **PDF firmado**: el mismo PDF con firma electrónica. Ver *PDF firmado
  electrónicamente*, más abajo.
- **Formato del Excel**: el mismo diseño del PDF (cabecera con logo y datos de
  la empresa, título, periodo, filtros, secciones, totales resaltados y firmas).
  En el reporte de un solo periodo el saldo de cada cuenta va en la **columna de
  su nivel**: *Nivel 5 … Nivel 1*, con el nivel 1 y los totales en la última
  columna a la derecha. Así se puede sumar o filtrar cada nivel por separado. En
  el comparativo por meses se mantiene una columna por mes (y *Total* en
  resultados), con la misma sangría y resaltado por nivel. Al imprimir, la hoja
  se ajusta al ancho de la página y repite el encabezado de la tabla.
- **Formato SRI**: archivo XML para el formulario de renta. Agrupa las cuentas
  de nivel 5 por su **Código SRI** y suma sus saldos; el RUC va en el concepto
  80. Las cuentas sin Código SRI no se incluyen.
- **Supercias ESF, ERI, ECP y EFE**: solo aparecen (junto con **Revisar
  Supercias**) si la empresa es una **sociedad** según su RUC (tercer dígito 9
  o 6); una persona natural no los ve. Son archivos de texto (`.txt`) para cargar en
  el portal de la Superintendencia de Compañías. Cada línea es
  `casillero espacio valor` (en ECP, `fila espacio columna espacio valor`), con
  punto decimal y sin separador de miles. El archivo trae **todos** los
  casilleros del formulario, incluidos los que valen 0.00: el portal los exige
  completos (376 en ESF, 246 en ERI, 320 en ECP y 83 en EFE) y rechaza el
  archivo entero si falta uno, con el mensaje "El número total de cuentas no es
  el correcto".

Los archivos Supercias se calculan **con los mismos datos que el reporte en
pantalla**: mismo rango de fechas, mismo centro de costo y proyecto, y solo
asientos contabilizados del ambiente activo. Cada cuenta de nivel 5 aporta su
saldo al casillero que tenga asignado en **Supercias ESF**, **ERI** o **ECP**
(código y subcódigo); la fila *Utilidad o Pérdida del Ejercicio* del balance se
suma al casillero de la cuenta de cierre configurada. Después se resuelven las
fórmulas de la estructura (`/config/supercias`) para obtener los casilleros de
totales. El filtro de nivel no altera el archivo.

Si un casillero sale en cero cuando debería tener valor, revise que las cuentas
correspondientes tengan asignado el código Supercias (columna *Ent. control* del
reporte, o pulse el código de la cuenta para completarlo). El ECP y el EFE no
usan un casillero propio por cuenta: se calculan a partir de los asientos y del
mapeo ESF/ERI, como se explica en las dos secciones siguientes.

### Revisar Supercias: qué falta configurar

El botón **Revisar Supercias** revisa la empresa para el rango elegido y lista
todo lo que impide que los cuatro archivos salgan completos y cuadrados:
cuentas con movimiento sin casillero ESF o ERI, casilleros que no existen o
que son de totales, patrimonio sin columna ECP, caja y bancos sin identificar,
cuenta de cierre del ejercicio sin configurar, saldos iniciales sin tipo
*apertura*, impuesto o participación registrados solo como pasivo, fórmulas de
totales pendientes en la estructura global, y los cuadres del balance, del ECP
y del EFE.

Para cada cuenta el sistema **sugiere el casillero** según su nombre. Con
permiso de actualizar en Plan de Cuentas se aplica con un clic, fila por fila
o todo el hallazgo; la sugerencia nunca se guarda sola. Al pulsar cualquier
descarga de Supercias la revisión se ejecuta antes; si hay hallazgos en rojo
se muestran y el usuario decide si descarga de todos modos. El recorrido
completo está en la guía *Presentar los estados financieros a Supercías*.

### Supercias ECP (Estado de Cambios en el Patrimonio)

El ECP es una matriz: **filas** por concepto del cambio y **columnas** por
componente del patrimonio (301 Capital, 302 Aportes, 303 Prima, 30401 y 30402
Reservas, 30501 a 30504 Otros resultados integrales, 30601 a 30607 Resultados
acumulados, 30701 Ganancia neta, 30702 Pérdida neta). El sistema lo arma así:

- **Columna**: la que tiene cada cuenta de patrimonio en *Supercias ECP
  Columna* (Plan de Cuentas). Sin ese dato la cuenta no entra al ECP.
- **990101 Saldo del período anterior**: los asientos de tipo **apertura**
  dentro del rango, que es como este sistema registra el saldo con que arranca
  el período.
- **9902xx Cambios del año**: el resto de asientos del rango, en la fila que
  corresponde a la columna: capital a 990201, aportes a 990202, prima a 990203,
  reservas y resultados acumulados a 990205, otros resultados integrales a
  990209. Si el movimiento de una cuenta va a otra fila (por ejemplo una cuenta
  de dividendos declarados a 990204), fíjela en *Supercias ECP Fila de cambios*.
- **990210 Resultado del año**: la utilidad o pérdida del ejercicio del
  balance, en 30701 si es ganancia o en 30702 (negativo) si es pérdida.
- **9901, 9902 y 99**: totales. La fila 99 suele tener fórmula `[ESF:…]` en
  `/config/supercias`, y en ese caso toma el valor del balance.

El botón **Ver ECP** muestra la matriz completa antes de descargar el archivo,
con una fila *Diferencia* que compara 99 con 9901 + 9902 por columna. Debe ser
cero; si no lo es, abajo se listan las cuentas que alimentan cada columna con su
saldo inicial y su movimiento, para ubicar la que falta o sobra. Lo que la
contabilidad no puede distinguir por sí sola (un dividendo frente a una
transferencia a reservas, cambios de políticas, corrección de errores) se
resuelve con cuentas separadas y su fila fijada, o retocando en el portal.

### Supercias EFE (Estado de Flujos de Efectivo)

El EFE tiene dos bloques que deben cuadrar entre sí: el **método directo**
(casilleros 95xx) y la **conciliación** con la utilidad (96 a 9820). El sistema
los arma sin ningún mapeo adicional, a partir de los asientos y de los
casilleros ESF y ERI que ya tienen las cuentas.

**Cuentas de efectivo.** Son las que tienen casillero ESF que empieza por 10101
(Caja, bancos públicos y privados). Sin ese mapeo no hay flujo que calcular.

**Método directo.** Se toma cada asiento contabilizado del rango (sin los de
apertura) que mueva una cuenta de efectivo. El efecto en efectivo de cada
contrapartida es su importe con signo contrario, y esa contrapartida se
clasifica según su casillero:

| Contrapartida | Entrada | Salida |
|---|---|---|
| Clientes, anticipos de clientes, ingresos (ERI 4) | 95010101 cobros de ventas | |
| Proveedores, inventario, anticipos a proveedores, costos y gastos (ERI 5 y 6) | | 95010201 pagos a proveedores |
| Sueldos y beneficios, IESS, participación trabajadores | | 95010203 pagos a empleados |
| Impuesto a la renta por pagar o anticipado | | 950107 |
| Intereses ganados / gastos financieros | 950106 | 950105 |
| Propiedad, planta y equipo, propiedades de inversión, activos biológicos | 950208 | 950209 |
| Activos intangibles | 950210 | 950211 |
| Inversiones y activos financieros | 950204 | 950205 |
| Préstamos bancarios y de accionistas | 950304 | 950305 |
| Valores emitidos | 950302 | 950305 |
| Arrendamientos | 950310 | 950306 |
| Capital y aportes | 950301 | 950303 |
| Dividendos por pagar y otras cuentas de patrimonio | 950301 | 950308 |
| Cualquier otra | 95010105 otros cobros | 95010205 otros pagos |

Las líneas de IVA, retenciones y crédito tributario no se clasifican solas: su
importe se suma a la contrapartida principal del asiento, así una venta de
contado con IVA entra completa en cobros de ventas. Los asientos de nómina y de
alta de activos fijos se clasifican por su origen aunque la contrapartida sea
genérica. Las transferencias entre caja y bancos no generan flujo.

**Conciliación.** 96 es la ganancia antes de participación e impuesto (ERI 600;
si ese casillero no tiene fórmula se reconstruye desde la utilidad del balance).
9701 suma las depreciaciones y amortizaciones del ERI. 9709 y 9710 llevan en
**negativo** el impuesto a la renta (ERI 603) y la participación de trabajadores
(ERI 601): son gasto devengado que no salió de caja, y su pago real entra por
950107 o por la variación del pasivo en 9807. Los casilleros
9801 a 9810 toman la variación del año de las cuentas de capital de trabajo
según su ESF: clientes (9801), otras cuentas por cobrar (9802), anticipos a
proveedores (9803), inventarios (9804), otros activos corrientes (9805),
proveedores (9806), otras cuentas por pagar (9807), beneficios a empleados
(9808), anticipos de clientes (9809) y otros pasivos (9810). Un aumento de
activo resta y un aumento de pasivo suma. Los ajustes que la contabilidad no
identifica (deterioro, provisiones, diferencias de cambio, 9702 a 9711) quedan
en cero; si aplican, se completan con fórmula en `/config/supercias`.

**Totales.** 9506 es el efectivo de los asientos de apertura, 9505 la suma de
operación, inversión y financiación, 9507 = 9506 + 9505, y 9820 = 96 + 97 + 98.

El botón **Ver EFE** muestra los casilleros con su valor, tres controles que
deben estar en cero (9507 contra el ESF 10101, 9505 contra el movimiento
contable del efectivo, y 9820 contra 9501) y, a la derecha, cada asiento de
efectivo con sus contrapartidas y el casillero asignado. Lo que cae en *otros
cobros* u *otros pagos* se marca en amarillo: casi siempre es una cuenta sin
casillero ESF o ERI, y se corrige asignándoselo desde Plan de Cuentas o pulsando
el código en el reporte. Si el tercer control no cuadra, revise cuentas de
capital de trabajo sin ESF, asientos de saldos iniciales sin tipo *apertura* y
ajustes sin efectivo pendientes de fórmula.

## Datos societarios: compañía, socios y administradores

Solo en **sociedades** (tercer dígito del RUC 9 o 6). El botón **Datos
societarios** de la tarjeta de filtros abre una ventana con tres pestañas. Son
la base de los documentos que la compañía presenta cada año a la
Superintendencia de Compañías: las notas a los estados financieros (ver
*Presentación anual*), el informe de gerencia, el informe del comisario, el acta
de la junta y la nómina de administradores y socios (pestaña *Documentos*).

- **Compañía**: tipo (S.A., Cía. Ltda., S.A.S. u otra), expediente de la
  Superintendencia, capital suscrito y pagado, valor nominal de cada acción o
  participación, fechas de constitución e inscripción en el Registro Mercantil,
  plazo, objeto social, marco contable (NIIF para PYMES o NIIF completas), si
  tiene **comisario** y los correos del representante legal y del contador. Se
  guarda con **Guardar datos de la compañía**.
- **Socios / accionistas**: identificación (cédula, RUC o pasaporte; la cédula y
  el RUC se validan), nombre, tipo de persona, nacionalidad, capital, número de
  acciones o participaciones, correo y estado. El **%** de cada socio se calcula
  sobre el capital de los socios **activos**. No se puede registrar dos veces la
  misma identificación.
- **Administradores**: cargo (Gerente General, Presidente, Comisario,
  Secretario u otro), identificación, nombre, correo, fecha de nombramiento,
  período en años, inscripción en el Registro Mercantil y estado. Solo **uno**
  puede estar marcado como **representante legal**: al marcar a otro, el
  anterior se desmarca solo. Un administrador inactivo no puede ser
  representante legal.

Arriba de las pestañas aparecen avisos, sin impedir guardar, cuando el capital
de los socios activos no suma el capital suscrito, cuando ningún administrador
activo es representante legal o cuando la compañía tiene comisario y no hay
ninguno activo.

El nombre y la cédula del representante legal y del contador que salen en las
**firmas del PDF y del Excel** de los reportes se siguen tomando de
*Configuración › Empresas*. En la **presentación anual** firma como representante
legal el administrador activo marcado como tal (si no hay, el de la empresa).

**Permisos**: ver la ventana es parte de ver el módulo; guardar los datos de la
compañía y editar un socio o administrador piden **actualizar**, registrar uno
nuevo pide **crear** y eliminar pide **eliminar**. Los socios y administradores
son de toda la empresa (no se limitan a los registros propios). Cada cambio
queda en el registro de auditoría y eliminar no borra el registro (queda
marcado como eliminado).

## Presentación anual a la Superintendencia: estados comparativos y notas

Solo en **sociedades**. El botón **Presentación anual** de la tarjeta de filtros abre
el paquete del año que la compañía presenta a la Superintendencia de Compañías.

### Crear la presentación de un año

Pulse **Nueva presentación**, elija el **año** y el **nivel de cuentas** que
mostrarán los estados, y pulse **Crear**. Puede tardar unos segundos: el sistema
calcula los cuatro estados del año y del año anterior. Hay **una presentación por
año**.

**¿Por qué aparecen dos años?** Los estados que se presentan a la Superintendencia
son **comparativos**: junto a las cifras del año (por ejemplo, 2026) va la columna
del año anterior (2025), como exige la NIC 1. La presentación sigue siendo la del
año elegido.

**Primer ejercicio.** Si la compañía está en su **primer año de operación**, marque
**Primer ejercicio** al crear la presentación (o después, en el Resumen, mientras
esté en borrador). Los estados, las notas y los informes salen con **un solo
año**, sin la columna del año anterior ni la variación, y los títulos dicen «Por el
ejercicio terminado el 31 de diciembre de…». Al marcarlo o desmarcarlo, el sistema
ajusta solo las frases que él escribió en las notas («Período cubierto» y la primera
línea de cada nota de cuenta); revise las que usted redactó.

Las cifras son una **copia fija** de la contabilidad en ese momento: asientos de
producción de toda la empresa, sin centro de costo ni proyecto, con los mismos
cálculos del reporte en pantalla. Si después corrige un asiento, la presentación
no cambia sola: use **Actualizar cifras** (las notas se conservan).

### Pestaña Resumen

Totales del año y del anterior (activo, pasivo, patrimonio, ingresos, costos,
gastos y resultado) y avisos si el estado de situación no cuadra o si el Estado
de cambios en el patrimonio o el de flujos de efectivo no se pudieron calcular
(revise el mapeo con *Revisar Supercias* y actualice las cifras). Aquí se cambia
el **nivel de cuentas** y se escriben observaciones internas, que no salen en el
PDF.

### Pestaña Notas

Al crear la presentación se generan notas base que se deben revisar y completar:

- **Información general** y **Bases de preparación**, con los Datos societarios
  (lo que falta aparece entre corchetes, p. ej. *[describa el objeto social]*).
- **Resumen de las principales políticas contables**: texto base para ajustar.
- **Una nota por cuenta** con saldo y subcuentas (nivel 3 del estado de situación
  y nivel 2 del de resultados), que lleva al final el **detalle de la cuenta** con
  los dos años.
- **Capital social**, con la lista de socios o accionistas activos.
- **Hechos posteriores** y **Aprobación de los estados financieros**.

Cada nota se edita con un editor de texto (negrita, listas, títulos, alineación).
En **Agregar al final** se elige si la nota termina con el detalle de una cuenta
o con los socios; esas tablas se toman siempre de las cifras de la presentación y
de Datos societarios, no se escriben a mano. Las notas se **numeran por orden** al
imprimir y se reordenan con las flechas. En los estados, la columna **Nota**
indica qué nota detalla cada cuenta.

### Pestaña Documentos: informes, acta y nómina

Además de los estados y las notas, la Superintendencia pide documentos redactados.
La pestaña **Documentos** los prepara:

| Documento | Firma | Cuándo aplica |
|---|---|---|
| Informe de gerencia a la junta | Representante legal | Siempre |
| Informe del comisario | Comisario | S.A. o compañía marcada con comisario en Datos societarios |
| Acta de la junta general | Presidente y secretario (y todos los asistentes si es universal) | Siempre |
| Nómina de administradores y socios | Representante legal | Siempre |

Pulse el lápiz de un documento, complete sus datos y pulse **Generar texto
base**: el sistema redacta el documento con esos datos, las cifras de la
presentación y los Datos societarios. Después lo puede editar como una nota y
pulsar **Guardar**. Volver a generar reemplaza el texto escrito (lo pregunta antes).

El **informe de gerencia** y el **acta** salen como un **borrador completo**:

- **Informe de gerencia**: gestión del año, cumplimiento de las resoluciones de la
  junta, hechos extraordinarios, un análisis escrito con las cifras (ingresos,
  costos y gastos, resultado, activos, pasivos, patrimonio y endeudamiento, con su
  variación frente al año anterior) y recomendaciones que cambian según el año: si
  hubo pérdida, si bajaron las ventas o si el endeudamiento es alto.
- **Acta**: la resolución de cada punto del orden del día, la convocatoria, la hora
  de cierre (una hora después del inicio) y, si hubo pérdida, que se compense con
  utilidades de los años siguientes.

Son textos **propuestos**: léalos y ajústelos a lo que realmente pasó en la
compañía y en la junta antes de guardar. Lo que el sistema no puede saber (por
ejemplo, la ciudad o el lugar si no los llenó) va **[entre corchetes]**.

Las marcas `[[CIFRAS]]`, `[[INDICADORES]]`, `[[DESTINO_UTILIDADES]]`,
`[[ASISTENTES]]`, `[[ADMINISTRADORES]]` y `[[SOCIOS]]` se cambian por tablas en
el PDF, con los datos del momento. Puede moverlas o borrarlas, pero no cambiar
su texto.

Datos de cada documento (todos piden **fecha**, posterior al 31 de diciembre del
año, y **ciudad**):

- **Informe de gerencia**: 15 % de trabajadores e impuesto a la renta (solo si
  todavía no están registrados como gasto), **reserva legal %** (10 % en S.A. y
  S.A.S., 5 % en Cía. Ltda., editable) y **dividendos**. La ventana muestra el
  cálculo: utilidad a distribuir, reserva legal, dividendos y lo que queda como
  utilidades acumuladas. Los dividendos no pueden pasar de lo que queda después
  de la reserva.
- **Informe del comisario**: nombre e identificación (se proponen del
  administrador con cargo Comisario).
- **Acta de la junta**: tipo de junta, convocatoria, hora, lugar, quién preside,
  secretario (con su C.I., necesaria para firmar) y **asistentes** (con quién los representa, si es el caso). El
  destino de utilidades del acta es el del informe de gerencia.
- **Nómina**: solo fecha y ciudad; las tablas salen de Datos societarios.

**Quórum** (sobre el capital de los socios activos): la junta **universal**
necesita todo el capital presente; la **ordinaria en primera convocatoria**,
más de la mitad; en **segunda convocatoria** se instala con los presentes. La
ventana lo indica con un visto o una alerta y el sistema no guarda un acta sin
quórum.

Cada documento tiene su **PDF** con las firmas que le corresponden. Los
documentos solo se editan con la presentación en borrador; generarlos o
guardarlos pide permiso de **actualizar**.

### Pestaña Firmas: firma electrónica de los documentos

Con la presentación **cerrada**, la pestaña **Firmas** firma electrónicamente
los PDF que se presentan a la Superintendencia.

1. Pulse **Iniciar firmas**. El sistema genera el PDF de los estados
   financieros con sus notas y el de cada documento ya guardado, y arma la
   lista de firmantes: cada persona aparece **una sola vez**, con todos los
   documentos que le toca firmar (por ejemplo, el gerente firma los estados,
   el informe de gerencia, la nómina y, si preside la junta, el acta).
2. **Representante legal**: el botón de la pluma firma sus documentos con la
   **firma electrónica de la empresa** (Configuración › Empresas). Solo funciona
   si el certificado trae la cédula del representante; si no, envíele el enlace.
3. **Los demás** (contador, comisario, socios, presidente y secretario de la
   junta): escriba su correo, guárdelo con el visto y pulse el sobre. Les llega
   un correo con los PDF adjuntos y un enlace. En el enlace ven sus documentos,
   suben el archivo de su firma (.p12 o .pfx) y escriben su clave. **La firma y
   la clave no se guardan**: se usan solo para firmar en ese momento.

Cada firma se agrega al final del PDF sin alterar las anteriores, así que el
documento final lleva todas las firmas válidas (se pueden revisar en Adobe
Reader o en el validador de FirmaEC).

**Sello visible.** Cada firma se ve en la página como un recuadro celeste sobre
la línea de firma de esa persona: «Firmado electrónicamente por», su nombre, la
fecha y hora, y el emisor del certificado. Si la persona firma el mismo documento
en varios lugares (por ejemplo, los estados financieros llevan las firmas al pie
de cada estado), el sello va en el **primero**; la firma electrónica cubre el
documento completo. Las firmas iniciadas antes de esta versión se ven solo en el
panel de firmas, sin sello. El sistema comprueba antes de firmar que
el certificado esté **vigente** y que sea **de esa persona** (su identificación
debe estar en el certificado). El botón PDF de cada documento descarga la
versión con las firmas que lleve hasta ese momento; el **Registro de firmas**
muestra quién firmó, cuándo, con qué certificado, de qué forma y desde qué IP.

Requisitos: cada firmante necesita **nombre e identificación** (socios y
administradores en Datos societarios; el contador en Configuración › Empresas,
su RUC de persona natural vale; en el acta, la C.I. de quien preside y del
secretario).

Cosas a saber:

- Después de **8 intentos fallidos** (clave o certificado equivocados) el
  enlace se bloquea; **reenviarlo** lo desbloquea.
- El enlace solo funciona mientras la presentación siga cerrada y la empresa
  esté activa. **Reabrir la presentación anula todas las firmas** y los enlaces
  enviados: al volver a cerrarla hay que iniciar las firmas otra vez.
- Iniciar, firmar con la firma de la empresa y enviar enlaces piden permiso de
  **actualizar**; cada acción queda en el registro de auditoría.

### Pestaña Entrega: ZIP para el portal de la Superintendencia

La pestaña **Entrega** muestra todo lo que se carga en el portal de la
Superintendencia de Compañías y en qué estado está cada documento: **Firmado**,
**Firmas pendientes** (con los nombres de quienes faltan), **Generado sin
firmar**, **Falta** (todavía no se generó en la pestaña Documentos) o **No
aplica** (por ejemplo, el informe del comisario en una compañía sin comisario).

**Adjuntos.** Los documentos que no hace el sistema se suben en PDF (hasta
20 MB):

- **Informe de auditoría externa**, si la compañía está obligada. Hay uno solo;
  si sube otro, reemplaza al anterior.
- **Otro anexo**, con una descripción (por ejemplo, un certificado o un
  poder). Puede subir varios.

Cada adjunto se puede ver y eliminar. El sistema guarda su huella digital y
avisa si el archivo cambió en el servidor después de subirlo.

**Descargar ZIP** (con la presentación cerrada) arma un solo archivo con todo,
numerado en el orden de entrega:

1. Estados financieros y notas.
2. Informe de gerencia, informe del comisario, acta de la junta y nómina (los
   que apliquen y estén generados).
3. Informe de auditoría externa y los demás anexos.
4. `00_Indice.txt`, con el contenido, el estado de firmas de cada documento y
   la lista de lo que quedó pendiente.

Si se iniciaron las firmas, cada documento va con las firmas que lleve (el
nombre termina en `_firmado` cuando ya las tiene todas). Si hay documentos sin
firmar o pendientes, el sistema lo avisa antes de descargar. Cada descarga del
ZIP queda en el registro de auditoría.

### PDF del paquete

El botón PDF genera, en un solo archivo: portada, **Estado de situación
financiera** y **Estado de resultados integrales** (año y año anterior), **Estado
de cambios en el patrimonio** (año), **Estado de flujos de efectivo** (año y año
anterior) y las **notas**, cada parte con las firmas del representante legal y
del contador. Los valores negativos van entre paréntesis y los ceros como guion.

### Cerrar y reabrir

**Cerrar** deja la presentación como se presentó: ya no se actualizan las cifras
ni se editan las notas. **Reabrir** la vuelve a borrador. Solo se elimina en
borrador.

**Permisos**: ver es parte de ver el módulo; crear una presentación o una nota
pide **crear**; actualizar cifras, editar, ordenar, cerrar y reabrir piden
**actualizar**; eliminar pide **eliminar**. Las presentaciones son de toda la
empresa y cada cambio queda en el registro de auditoría.

## Hacer un asiento de ajuste desde el reporte

Mientras revisa el balance puede registrar un ajuste a mano sin ir a Asientos
Contables. Se abre el mismo modal de **Asientos Contables**, con sus mismas
validaciones: partida doble, cuentas de movimiento y períodos cerrados.

- **Botón Nuevo asiento** (cabecera de la tarjeta, junto a *Asistente IA*): abre
  un asiento de Diario en blanco con la **fecha final del período** que está
  viendo. La fecha se puede cambiar.
- **Ícono Ajustar** (un cuaderno con un +, junto al código de cada cuenta de
  nivel 5): abre el asiento con esa cuenta y **el saldo que muestra el reporte
  en el lado que la deja en cero**, con la misma regla que *Ajustar esta cuenta*
  (abajo). En el comparativo por períodos toma la columna *Total* del Estado de
  Resultados o el último mes del Estado de Situación. Con saldo cero se abre solo
  con la cuenta y la glosa «Ajuste de la cuenta …».
- **Ajustar esta cuenta** (cabecera del Mayor auxiliar de una cuenta): abre el
  asiento con la cuenta y su **saldo final del Mayor ya puesto en el lado que la
  deja en cero**: en una cuenta deudora (activo, costos y gastos) un saldo
  positivo va al *Haber*; en una acreedora (pasivo, patrimonio e ingresos), al
  *Debe*; un saldo negativo, al revés. La segunda línea trae el mismo valor en el
  otro lado y sin cuenta: elija la contrapartida. Los valores se pueden cambiar
  si el ajuste es solo por una parte. Si el saldo es cero, se abre solo con la
  cuenta. Si el reporte está filtrado por centro de costo o proyecto, el saldo es
  el de ese filtro.

Al guardar, el reporte se vuelve a generar y, si el Mayor está abierto, también
se recarga: ve en el momento cómo queda la cifra.

### El asiento en curso no se pierde: armarlo con varias cuentas del reporte

Lo que escribe en un asiento abierto desde este reporte se guarda solo en su
navegador mientras trabaja, hasta que lo **guarde** (contabilizado o borrador)
o lo **descarte**. Así puede cerrar el modal, revisar el reporte y seguir:

- Al cerrar el modal aparece abajo a la derecha la barra **Asiento en curso**,
  con cuántas cuentas lleva y la diferencia entre Debe y Haber (o *cuadrado*).
  **Volver** lo abre tal como lo dejó; la papelera lo **descarta** (pide
  confirmación y no se puede recuperar).
- Mientras haya un asiento en curso, el **ícono Ajustar** del reporte y el botón
  **Ajustar esta cuenta** del Mayor **le agregan** la cuenta con su saldo en el
  lado que la deja en cero, en lugar de abrir otro asiento. No agregan una
  contrapartida en cada cuenta: la diferencia de la barra dice cuánto falta para
  cuadrar. Si la cuenta ya está en el asiento, avisa y no la repite.
- Puede abrir otros asientos (por ejemplo, desde el Mayor) para consultarlos: el
  que está armando sigue guardado y vuelve a él con **Volver**.
- **Nuevo asiento** con uno en curso pregunta si lo continúa o empieza uno nuevo
  (empezar uno nuevo descarta el anterior).
- Si recarga la página o vuelve otro día, la barra sigue ahí.

El respaldo queda **en ese navegador y en ese equipo**, por empresa y usuario:
desde otra computadora no se ve. Para dejarlo disponible en cualquier equipo,
guárdelo como **borrador**.

Los asientos hechos aquí son los **únicos que se pueden guardar sin cuadrar**:
quedan en *Borrador (temporal)* y no suman en los reportes hasta que cuadren y se
vuelvan a guardar. En los demás módulos, un asiento que no cuadra no se guarda.

### Origen del asiento

El asiento queda en Asientos Contables con origen **«Ajuste desde Estados
Financieros»**. Para verlos todos, elija ese origen o busque `origen:ajuste_eeff`.
Es un asiento de Diario normal: se edita, se duplica o se anula como cualquier
otro.

### Avisos antes de guardar

Antes de guardar, el sistema revisa las mismas protecciones que usa el
Asistente IA y, si encuentra algo, lo muestra en un aviso:

- cuentas **protegidas** por la empresa (en rojo o amarillo, con su motivo);
- reducir un **gasto no deducible**;
- cuentas de **impuestos** o **ingresos** de un mes con IVA o retenciones
  declarados;
- un ejercicio con **impuesto a la renta declarado**.

A diferencia del asistente, **aquí nada se bloquea**: puede elegir *Guardar de
todos modos* o *Revisar el asiento*. El asiento queda registrado a su nombre en
la auditoría. Un asiento guardado como **borrador** no muestra avisos, porque no
suma en los estados financieros.

### Quién lo puede hacer

Los botones solo los ven quienes tienen permiso de **crear en Asientos
Contables**; ver Estados Financieros no basta. Los asientos se registran en la
empresa activa: si el filtro *Establecimiento* muestra otro establecimiento o
*Todos*, el botón queda deshabilitado y los íconos no aparecen.

## Reemplazar una cuenta por otra desde el Mayor

Cuando una cuenta se usó por error (por ejemplo, gastos registrados en *Caja
General* que eran de *Caja Chica*), en el **Mayor** de esa cuenta el botón
**Reemplazar cuenta** cambia la cuenta, de una sola vez, en las líneas de
asiento que muestra ese Mayor. La contrapartida de cada asiento no se toca y el
asiento sigue cuadrado: solo cambia la cuenta de esas líneas.

### Qué líneas cambia

Las mismas que se ven en el Mayor: las fechas, el centro de costo y el proyecto
del reporte en el momento de abrirlo, solo asientos **contabilizados** de
producción (ni borradores ni anulados). Para cambiar solo una parte, achique el
rango de fechas del reporte antes de abrir el Mayor.

Nunca se cambian, y la ventana dice cuántas son y por qué:

- las líneas de un **período contable cerrado**;
- las de un año con **Cierre del Ejercicio** vigente;
- las del **asiento de apertura** del ejercicio;
- las marcadas en **Conciliación Bancaria** (perderían la marca).

### Cómo se hace

1. Abra el Mayor de la cuenta y pulse **Reemplazar cuenta**.
2. Elija la **cuenta nueva** (de movimiento, nivel 5, activa) y escriba el
   **motivo** (queda en la auditoría).
3. Pulse **Ver qué cambiaría**: muestra cuántas líneas y asientos se cambian,
   el total de debe y haber, cuántos asientos vienen de documentos, lo que se
   salta y los avisos.
4. Pulse **Reemplazar** y confirme. El Mayor y el reporte se actualizan solos.

Si la cuenta nueva es de **otra clase** (por ejemplo, de activo a gasto), hay
que marcar además una confirmación: ese cambio mueve saldos entre el balance y
el estado de resultados y cambia la utilidad.

### Avisos

No impiden el reemplazo, pero conviene leerlos: cuentas protegidas por la
empresa, gastos no deducibles, cuentas de impuestos o ingresos en meses ya
declarados, ejercicios con impuesto a la renta declarado y cuentas bancarias de
una forma de pago (Conciliación Bancaria sigue mostrando sus documentos, así que
su saldo dejará de coincidir).

### Asientos que vienen de documentos

Si una línea es de un asiento generado por un documento (factura, compra,
cobro…), ese asiento queda como **editado a mano**: así el documento no lo
vuelve a generar con la cuenta vieja, pero tampoco se actualiza solo si después
se modifica el documento. Los documentos **nuevos** seguirán usando la cuenta
vieja hasta que la cambie en **Configuración Contable**.

### Deshacer

En la misma ventana aparecen los reemplazos anteriores de la cuenta (como
origen o como destino), con fecha, usuario, motivo y el botón **Deshacer**. Al
deshacer, las líneas que siguen con la cuenta nueva vuelven a la original y los
asientos de documentos recuperan su estado. No se tocan las que se editaron,
anularon o eliminaron después, ni las que ahora están en un período cerrado; el
aviso final dice cuántas fueron.

### Quién lo puede hacer

Quien tiene permiso de **modificar en Asientos Contables**, y solo en la
empresa activa (en el Mayor de otro establecimiento o de *Todos* el botón no
aparece). Cada reemplazo y cada asiento tocado quedan en el registro de
actividad.
## Ver o editar una cuenta desde el reporte

En cualquiera de los cuatro reportes, el **código** de cada cuenta de nivel 2 a
5 es un enlace. Al pulsarlo se abre la ficha de esa cuenta, la misma del módulo
Plan de Cuentas, sin salir del balance:

- **Código y nivel**: solo lectura. El código de una cuenta nunca se cambia una
  vez creada, ni desde aquí ni desde Plan de Cuentas.
- **Nombre y estado**: editables en todos los niveles (en niveles 2 a 4 el
  nombre va en mayúsculas).
- **Centro de costo y proyecto**: solo en cuentas de nivel 5.
- **Códigos de entidades de control** (sección *Configurar códigos entidades de
  control*, solo nivel 5): Código SRI, Supercias ESF, ERI y ECP (código y
  subcódigo). Son los que usan los formatos de exportación **Renta SRI** y
  **Supercias**, así que este es el lugar natural para completarlos cuando, al
  revisar el balance, una cuenta aparece sin mapear.

Los grupos de nivel 1 (Activo, Pasivo, Patrimonio, Ingresos, Costos, Gastos) no
se editan desde el reporte.

### Columna "Ent. control"

Junto al código, la columna **Ent. control** muestra en etiquetas los códigos
de entidades de control que la cuenta tiene asignados: **SRI** (casillero del
formulario de renta), **ESF**, **ERI** y **ECP** (casilleros Supercias; el ECP
se ve como `código.subcódigo`). Una cuenta de nivel 5 con la celda vacía es una
cuenta que todavía no se ha mapeado: pulse su código para completarla. Esta
columna es solo de pantalla; no sale en las exportaciones a PDF y Excel.

Al guardar, el reporte se vuelve a generar para reflejar el nombre nuevo.

El **nombre** de la cuenta sigue abriendo el **mayor auxiliar**; el código abre
la ficha. Si el usuario no tiene permiso de *actualizar* en Plan de Cuentas, la
ficha se abre en modo consulta: se ven todos los datos pero sin botón Guardar.

El mayor auxiliar abre con la fila **SALDO INICIAL**, el saldo de la cuenta al día
anterior a la fecha inicial, calculado igual que en el módulo **Mayores**: parte
de la última apertura del ejercicio y, en las cuentas de resultados, del 01-01
del año. El saldo de cada movimiento parte de ahí. Al final van la fila
**TOTALES** (Debe y Haber del rango) y la fila **SALDO FINAL**, el saldo de la
cuenta a la fecha final. En una cuenta padre, los saldos suman los de todas sus
cuentas.

Si el rango empieza el día de la apertura (p. ej. desde el 01-01), el saldo
inicial es cero y el saldo final es el mismo valor del reporte. Si empieza a
mitad de año, el reporte muestra solo lo que se movió en el rango, mientras que
el saldo final del auxiliar es el saldo real de la cuenta (saldo inicial +
movimientos).

## Reportes por periodos (comparativo mensual)

Además de los dos informes de un solo corte, el selector **Tipo de Reporte**
incluye dos variantes horizontales que muestran una **columna por mes** dentro
del rango de fechas elegido (por ejemplo, del 01-01 al 31-08 muestra columnas
de Enero a Agosto):

- **Estado de Resultados por Periodos**: cada columna es el **movimiento propio
  de ese mes** (no acumulado), más una columna final de **Total** con la suma
  del rango. Sirve para ver la tendencia mes a mes de ingresos, costos y gastos.
- **Estado de Situación Financiera por Periodos**: cada columna es el **saldo
  acumulado** desde la fecha de inicio hasta el fin de ese mes (un balance es
  una fotografía a una fecha, no un movimiento del mes). Por eso no lleva
  columna de Total: el último mes ya es el saldo final del rango.

En ambos, cada cuenta de nivel 5 sigue siendo clickeable para abrir su **mayor
auxiliar**. El rango de fechas está limitado a 36 meses para no generar una
tabla horizontal inmanejable. Los formatos **Renta SRI** y **Supercias** no
aplican a estas variantes (son formatos de un solo corte) y se ocultan al
seleccionarlas; **PDF** y **Excel** sí exportan el comparativo completo (el PDF
en orientación horizontal).

**Meses sin movimiento no se muestran como columna.** Si un mes no tuvo ningún
asiento contabilizado (en ninguna cuenta), esa columna se omite — no aparece
como una columna en cero. El criterio se evalúa siempre sobre el movimiento
propio de ese mes, incluso en el Estado de Situación Financiera por Periodos
(donde el saldo mostrado es acumulado): un mes sin movimiento repetiría el
mismo saldo del mes anterior, así que no aporta una columna nueva.

## Varios establecimientos del mismo RUC: elegir uno o ver todos

Si el RUC tiene más de un establecimiento (empresa) al que el usuario tenga
acceso, los filtros muestran el selector **Establecimiento**. Por defecto está
el establecimiento activo.

- **Otro establecimiento**: el reporte, el mayor auxiliar y los archivos (PDF,
  Excel, Renta SRI, Supercias, ECP, EFE, Revisar Supercias) salen con la
  contabilidad de ese establecimiento, sin tener que cambiar de empresa.
- **Todos los establecimientos**: muestra el reporte elegido de **cada
  establecimiento por separado**, uno debajo del otro, con su nombre como
  título. Los totales de la tarjeta de arriba son la **suma simple** de todos.
  Para un solo balance del RUC sin duplicar lo que se repite entre
  establecimientos (capital, cuentas entre ellos) use **Consolidado por RUC**.
  Con esta opción los archivos no se descargan: elija un establecimiento.

Al consultar un establecimiento distinto del activo:

- **Centro de costo** y **Proyecto** se desactivan (son catálogos de cada
  establecimiento).
- El código de la cuenta no abre la ficha para editarla, el número de asiento
  del mayor no abre el asiento y no salen los botones de **cuadre con módulos**: eso
  se hace entrando a ese establecimiento. El documento de la columna
  *Documento Ref.* del mayor sí se puede ver.
- Solo se listan los establecimientos asignados al usuario (nivel 3 ve todos).

## Consolidado por RUC

Si el RUC activo tiene más de un establecimiento (empresa) al que el usuario
tenga acceso, aparece el botón **Consolidado por RUC**. Abre un modal con:

- **Total General Consolidado**: un solo Estado de Situación Financiera y un
  solo Estado de Resultados para **todo el RUC**, sin duplicar nada. Cada
  concepto mapeado en [Balances Consolidados](modulos/balances-consolidados) aparece
  **una sola vez** (sumado entre establecimientos, o con el valor de un solo
  establecimiento si así se configuró — ver "Cuenta única" abajo); cada cuenta
  que no está mapeada se lista aparte, identificada con su propio
  establecimiento. Incluye subtotales (Total Activos, Total Pasivos, Total
  Patrimonio, Total Pasivo + Patrimonio, Utilidad Bruta, Utilidad Neta).
- **Detalle de conceptos consolidados**: cómo se armó cada valor del Total
  General — de qué establecimiento(s) viene y con qué cuenta.
- **Totales por establecimiento**: el resumen de cada establecimiento por
  separado, tal cual su propio reporte individual, como referencia.

**Cuenta única (no se suma entre establecimientos)**: algunos conceptos —
típicamente **Capital** y otras cuentas de Patrimonio — no son un valor
independiente por establecimiento: son el mismo capital de la misma empresa,
aunque cada establecimiento lleve su propia contabilidad. Sumarlos infla el
total. Por eso, en Balances Consolidados un grupo se puede marcar como
"cuenta única": el Total General toma el valor de **un solo** establecimiento
(el que se configuró como fuente) y no suma los demás — que igual se muestran
en el detalle, tachados, solo como referencia.

La **Utilidad/Pérdida del Ejercicio** del Total General sí se suma entre
todos los establecimientos (a diferencia del capital, el resultado del
período es propio de cada uno y legítimamente aditivo).

## Años cerrados con el Cierre del Ejercicio

Los reportes **ignoran el asiento de cierre** del módulo Cierre del Ejercicio: un año
cerrado se ve igual que antes de cerrarlo (el Estado de Resultados no sale en cero y la
utilidad del año sigue en el balance). El **asiento de apertura** del año siguiente
cuenta solo cuando cae en el primer día del rango consultado. Así, el balance de un
año nuevo arranca con los saldos al 31-12 del anterior, y un rango que cruza años no
suma dos veces lo que la apertura repite.

## Si el balance no cuadra

Cuando Activos no es igual a Pasivo + Patrimonio, el reporte muestra el aviso
*«El balance no cuadra con el principio de partida doble»* con la diferencia y el
botón **Ver dónde está la diferencia**. Ese botón lista **los asientos que causan
el descuadre** (con el mismo rango de fechas y filtros del reporte):

- **Fecha, número de asiento y concepto**: haga clic en el número para abrir el
  asiento y corregirlo (o corríjalo desde el documento que lo generó).
- **Diferencia** de cada asiento: la suma de la columna es la diferencia del aviso.
- **Causa**, que puede ser:
  - *El asiento no cuadra*: el debe y el haber de sus líneas no son iguales.
  - Una línea usa una **cuenta que el balance no cuenta**: cuenta eliminada del
    plan de cuentas, de otra empresa, inexistente, de una clase que no es 1 a 6,
    o de clase 7 que no es de movimiento. Cambie la línea a una cuenta válida.

Si hay un filtro de **centro de costo o proyecto**, el balance toma solo las
líneas de ese centro/proyecto y un asiento correcto puede verse descuadrado:
quite el filtro para revisar el descuadre real.

Si la lista sale vacía, revise además:

1. **Asientos pendientes** de generar.
2. **Periodos** correctos: que el rango de fechas sea el que cree.
3. El **resultado del ejercicio**: si el resultado del periodo no está cerrado
   contra patrimonio, el balance puede mostrar un descuadre que en realidad es la
   utilidad acumulada del propio ejercicio.

## Cuadre con módulos: la contabilidad contra Bancos, Caja, Tarjetas, Cartera, Inventarios, Anticipos y Activos Fijos

Al mostrar el **Estado de Situación Financiera**, el sistema compara las
cuentas contables con el saldo que lleva cada módulo. Si alguna no cuadra, al
final de la tabla aparece la columna **Cuadre**, con un botón amarillo
**Revisar** en la fila de **cada cuenta que no cuadra** con su módulo. Las
cuentas que cuadran dejan la celda vacía, y si todo cuadra la columna no
aparece. La comparación no modifica nada y se hace después de pintar el
reporte, así que la columna puede tardar unos segundos en aparecer. No sale en
el PDF ni en el Excel. Quien no quiera verla la quita con el botón
**Personalizar**.

| Módulo | Saldo del módulo | Contra qué cuentas |
|------|------------------|--------------------|
| Banco: (una por cuenta bancaria) | Según Ingresos/Egresos, como en [Conciliación bancaria](control-bancario.md) | La cuenta contable de la cuenta bancaria (o la de su regla en Configuración Contable) |
| Cuentas por Cobrar | Según la cartera de [Cuentas por cobrar](cuentas-por-cobrar.md) | Las cuentas por cobrar de Facturas y Recibos de Venta |
| Cuentas por Pagar | Según la cartera de [Cuentas por pagar](cuentas-por-pagar.md) | Las cuentas por pagar de Compras e Importaciones |
| Inventarios | Según el kardex, como en el [Reporte de inventarios](reporte-inventarios.md) | Las cuentas de inventario |
| Caja: (una por forma de pago que no es banco ni tarjeta: efectivo, otros) | Saldo inicial + cobros − pagos ± traspasos, el mismo saldo que muestra [Traspasos](traspasos.md) | La cuenta contable de la forma de pago (o la de su regla en Configuración Contable) |
| Tarjetas por liquidar: (una por forma Tarjeta, Nuvei o Payphone) | Lo cobrado con la tarjeta que la procesadora todavía no liquida: cobros − pagos ± traspasos − lo cruzado en las conciliaciones **cerradas** de [Conciliación de tarjetas](conciliacion-tarjetas.md) | La cuenta puente de la tarjeta |
| Activos Fijos: costo | El valor de adquisición de los activos de [Activos fijos](activos-fijos.md), a su fecha de adquisición | La cuenta del activo de cada activo |
| Activos Fijos: depreciación acumulada | Lo depreciado en cada lote mensual, al último día de su mes | La cuenta de depreciación acumulada de cada activo |
| Anticipos de Clientes | Saldo inicial + anticipos recibidos − aplicados a cobros: el total de la pestaña Anticipos de las fichas de cliente | Las cuentas de las opciones de anticipo de clientes y de la forma de pago Anticipo |
| Anticipos a Proveedores | Saldo inicial + anticipos entregados − aplicados a pagos | Las cuentas de las opciones de anticipo de proveedores y de la forma de pago Anticipo |

- Se comparan los saldos a la fecha **Hasta** del reporte. El botón aparece si
  la cuenta no cuadra a esa fecha, o si cuadra pero ya venía descuadrada **al
  inicio** del período.
- Al pasar el cursor sobre el botón se ve con qué módulo no cuadra, el saldo
  según el módulo, según la contabilidad y la diferencia.
- Una cuenta que no cuadra con dos módulos muestra dos botones **Revisar**.
- El botón abre la comparación documento por documento del período, la misma
  que tiene cada módulo en su botón *Comprobar con Contabilidad*, y desde ahí
  se abre cada asiento para corregirlo. Cómo leerla:
  [Comprobar un módulo con la contabilidad](../conceptos/comprobacion-con-contabilidad.md).
- Dentro de esa ventana, si la diferencia no tiene otra corrección, el botón
  **Generar asiento de ajuste** propone un asiento por la diferencia para
  revisarlo y guardarlo (requiere permiso de crear en Asientos Contables). Ver
  [Generar un asiento de ajuste](../conceptos/comprobacion-con-contabilidad.md).
- Si el reporte se muestra en un **nivel** que no llega a la cuenta, el botón
  sale en la cuenta superior más cercana que sí se ve.
- Un módulo que compara contra varias cuentas pone el botón en cada una.
- No hay botones con filtro de **centro de costo** o **proyecto** (los módulos
  no los distinguen), en los reportes **por periodos**, ni al ver **otro
  establecimiento**: el cuadre es del establecimiento activo.
- Un módulo **sin cuenta contable configurada** no compara nada.
- **Cartera migrada del sistema anterior**: el asiento migrado de una factura,
  recibo o nota de crédito puede llevar la cartera a la cuenta de clientes que
  se usaba allá, y el de una compra o liquidación, a la cuenta de proveedores de
  allá, aunque ninguna esté configurada hoy. Cuentas por Cobrar y Cuentas por
  Pagar también comparan contra esa cuenta: es la línea del asiento migrado por
  el **total del documento** (debe en facturas y recibos, haber en notas de
  crédito de venta, compras y liquidaciones; debe en notas de crédito de compra),
  y solo si su código empieza en 1 (por cobrar) o en 2 (por pagar). Si esa
  cuenta también se usó para otras cosas, esos movimientos entran a la
  comparación y el cuadre los marca. Inventarios no se ajusta así.

Lo ve quien tiene acceso a Estados Financieros; no hace falta tener permiso en
los otros módulos.

## Patente municipal y 1,5 por mil (valor aproximado)

En **Tipo de Reporte**, la opción **Patente municipal y 1,5 por mil** calcula un
**valor aproximado** de los dos impuestos municipales anuales, con los saldos del
Estado de Situación Financiera. Sirve para saber cuánto se va a pagar antes de
declarar en el municipio. **No reemplaza la declaración**: el valor oficial lo da el
municipio.

**Cómo se usa:**

1. Elija **Patente municipal y 1,5 por mil**. El sistema propone el **año anterior**
   (del 01-01 al 31-12): esos impuestos se declaran con el balance del año anterior.
   Puede cambiar las fechas.
2. Quito y Guayaquil ya tienen su tabla. En otro cantón, la primera vez pulse
   **Tabla de la patente** y cargue los tramos de la ordenanza (ver abajo).
3. Si la empresa tiene **pasivos contingentes** (garantías, avales, juicios
   probables), escriba el valor en ese campo. El sistema no los lleva.
4. Pulse **Mostrar**. PDF y Excel salen con el logo, la cabecera y las firmas de los
   estados financieros.

**Impuesto del 1,5 por mil sobre los activos totales** (COOTAD art. 553):

| Línea | De dónde sale |
|-------|---------------|
| Activos totales | Total de Activos del Estado de Situación |
| (−) Pasivo corriente | Obligaciones de hasta un año plazo: cuentas de pasivo con casilla Supercías 201 (o de su cuenta padre); si no tienen casilla, las de código 2.1 |
| (−) Pasivos contingentes | Lo que escribe el usuario |
| Base imponible × 0,0015 | Impuesto |

- Solo lo pagan los **obligados a llevar contabilidad**. Se toma como obligada a toda
  sociedad (RUC con tercer dígito 9 o 6) y a la persona natural marcada así en la
  Configuración de Empresa. Si no lo es, sale «No aplica».
- Las deudas a más de un año (pasivo no corriente) **no** se restan.
- Si hay pasivos sin clasificar (sin casilla Supercías ni código 2.1/2.2), **no se
  restan** y el aviso los lista para que los clasifique en el Plan de Cuentas. El
  estimado queda más alto, nunca más bajo.
- Un pasivo corriente con saldo deudor es un error de registro: no se resta y se avisa.

**Impuesto de patente municipal** (COOTAD art. 548):

- Se calcula sobre el **patrimonio**: el total de Patrimonio del Estado de Situación,
  con la utilidad o pérdida del ejercicio.
- Cada municipio fija su tabla por ordenanza. La ley solo pone el **mínimo de USD 10**
  y el **máximo de USD 25.000** al año, y el sistema siempre ajusta el resultado a esos
  límites.
- El reporte muestra el tramo usado, la fracción básica, el excedente por el
  porcentaje y, si aplica, el ajuste al mínimo o al máximo.

**Tabla de la patente** (una por empresa o establecimiento):

| Campo | Qué es |
|-------|--------|
| Desde | Patrimonio desde el que rige el tramo (fracción básica) |
| Hasta | Patrimonio hasta el que rige; vacío en el último tramo («en adelante») |
| Fracción básica | Impuesto fijo del tramo (USD) |
| % sobre el excedente | Porcentaje sobre lo que el patrimonio pasa de «Desde» |

- Impuesto = fracción básica + (patrimonio − desde) × % ÷ 100.
- Los tramos no pueden superponerse, y solo el último puede quedar sin «Hasta».
- Una **tarifa fija** es un solo tramo desde 0, con esa fracción básica y 0 %. Por
  ejemplo, en Quito quien no lleva contabilidad paga USD 15.
- Guardarla necesita permiso de **modificar** Estados Financieros. Verla, solo de ver.
  Cada cambio queda en la auditoría del sistema.

**Tablas de referencia por cantón (Quito, Guayaquil y las que compartan las empresas):**

- Cada cantón puede tener una **tabla de referencia**, común a todas las empresas del
  sistema de ese cantón. El cantón se toma de la **ciudad** de la Configuración de
  Empresa.
- Si la empresa **no tiene tabla propia**, el cálculo usa la de referencia de su
  cantón y lo indica en el reporte. Si la empresa no está obligada a llevar
  contabilidad y la referencia trae tarifa única, se usa esa tarifa.
- El sistema ya trae dos:

| Cantón | Fuente | No obligados |
|--------|--------|--------------|
| Quito | Código Municipal del DMQ, art. 1538.3 (Ordenanza 095-2025): 1 % hasta 10.000, y de ahí 1,2 %, 1,4 %, 1,6 %, 1,8 % y 2 % desde 50.000. Más los techos por rango de patrimonio (Ordenanza 0339): máximo 5.000 entre 250.000 y 750.000, 6.000 hasta 1.000.000, 7.000, 8.000, 10.000, 15.000, 20.000 y 25.000 desde 10.000.000 | USD 15 |
| Guayaquil | Ordenanza Sustitutiva del Impuesto Anual de Patente, R.O. E.E. 1037 del 29-01-2026: 13 tramos desde USD 10, con factor de 0,31 % a 0,41 % sobre el excedente, hasta USD 25.000 | USD 15 |

- En la ventana **Tabla de la patente** se ve la referencia del cantón con su fuente.
  El botón **Copiar a mi tabla** la pasa a la tabla propia para ajustarla.
- **Compartir:** al guardar su tabla, la empresa puede marcar **Compartir como
  referencia para las empresas de {cantón}**. Debe indicar la fuente (ordenanza,
  número y fecha) y, si quiere, la tarifa única para no obligados.
  - Si el cantón **no tiene** referencia, la tabla compartida pasa a serlo.
  - Si **ya tiene** una, solo el **superadministrador** puede reemplazarla. Cualquier
    otro usuario guarda su tabla solo para su empresa, y el sistema se lo avisa.
  - No se muestra qué empresa compartió la tabla. Las compartidas por empresas salen
    marcadas «verifíquela con la ordenanza». Cada cambio queda en la auditoría.

**Lo que el estimado no cubre:**

- Empresas con actividad en **varios cantones**: el 1,5 por mil se reparte entre ellos
  según los ingresos de cada uno, y la patente de cada cantón se calcula solo con el
  patrimonio que opera allí. El reporte calcula todo como si fuera un solo cantón.
- Rebajas por pérdidas, exoneraciones (artesanos calificados, entidades sin fines de
  lucro, etc.), intereses y multas.
- Si el balance tiene avisos (no cuadra, falta el asiento de apertura, hay documentos
  sin asiento), el estimado arrastra ese error: corríjalos primero.

## Comparar los módulos con la contabilidad (botón Comparar)

En la barra de botones del reporte, junto a los de Supercías, el botón **Comparar**
abre un menú con todas las comparaciones de los módulos contra la contabilidad. Usa
las **fechas de los filtros**: no hace falta haber generado el reporte.

**Estado de Resultados** (lo movido en el período, mes a mes):

| Opción | Columnas de documentos | Contra |
|--------|------------------------|--------|
| **Ventas vs. Ingresos** | Facturas, Recibos (si hay) y (−) Notas de crédito | Las cuentas de Subtotal y Descuento de Facturas y Recibos de Venta |
| **Costo de ventas vs. Kardex** | El costo con que salió la mercadería de cada factura y recibo, menos el que volvió con cada nota de crédito | Las cuentas de Costo de Ventas |
| **Compras vs. Gastos** | Compras, Liquidaciones (si hay) y (−) Notas de crédito | Las cuentas de Subtotal de Facturas de Compra |

- Cada mes muestra el total de documentos, lo de la contabilidad y la **diferencia**.
  Un visto verde indica que el mes cuadra.
- Ventas y compras van **sin IVA**: el subtotal ya con descuentos. En compras, los
  productos que van a inventario no se cuentan (van a Inventario, no al gasto).
- En un mes con diferencia, la lupa abre el detalle **documento por documento** de ese
  mes; **Ver documento por documento**, al pie, lo abre para todo el período.

**Estado de Situación** (saldo al cierre de cada mes): **Bancos**, **Caja**, **Tarjetas
por liquidar**, **Cuentas por Cobrar**, **Inventarios**, **Anticipos a Proveedores**,
**Activos Fijos (costo)**, **Depreciación acumulada**, **Cuentas por Pagar** y
**Anticipos de Clientes**. Como son cuentas de balance, comparan **saldos**: el del
módulo contra el de sus cuentas contables.

| Opción | Saldo del módulo |
|--------|------------------|
| Bancos | *Según Ingresos/Egresos*: saldo en libros de cada cuenta bancaria (saldo inicial, cobros, pagos y traspasos, con los cheques desde que se emiten) |
| Caja | *Según Ingresos/Egresos*: saldo inicial, cobros, pagos y traspasos de la caja |
| Tarjetas por liquidar | *Según Ingresos/Conciliación*: lo cobrado con la tarjeta que la procesadora todavía no liquida |
| Cuentas por Cobrar / por Pagar | *Según Cartera*: documentos y saldos iniciales menos cobros o pagos, retenciones y notas de crédito |
| Inventarios | *Según Kardex*: valor del inventario por movimientos |
| Anticipos | *Según Anticipos*: anticipos recibidos o entregados menos los aplicados |
| Activos Fijos / Depreciación | *Según Activos Fijos*: costo de los activos registrados y depreciación de los lotes generados |

- La primera fila es el **saldo al inicio** del período. Luego, por mes: lo que se
  movió en el módulo y en la contabilidad, la **Dif. del mes** y el **saldo al cierre**
  de cada lado con su diferencia.
- Una diferencia de saldo se arrastra a los meses siguientes. **Dif. del mes** dice en
  qué mes **nació** (o se corrigió): ahí está la lupa, que abre el detalle documento
  por documento de ese mes.
- En **Bancos**, **Caja** y **Tarjetas** el total suma todas las formas de pago, y
  debajo hay una fila por cuenta (las que comparten cuenta contable van juntas) con su
  botón **Revisar** para todo el período. La lupa de cada mes dice de cuál es. Las que
  no tienen cuenta contable se listan aparte y no se comparan.
- Es el mismo cálculo de la columna **Cuadre**, mes a mes: el saldo final coincide con
  ella.

**Cuándo no se puede usar:** las comparaciones son del **establecimiento activo** y no
distinguen **centro de costo** ni **proyecto**. Si el filtro de establecimiento tiene
otro, o hay centro de costo o proyecto elegidos, las opciones salen desactivadas y el
menú dice qué cambiar. Con «Todos los establecimientos» se compara el activo. No salen
en el PDF ni en el Excel. Con muchos meses o muchas cuentas puede tardar unos segundos.

## Cuadre en el Estado de Resultados: ventas contra ingresos, costo de ventas contra kardex y compras contra gastos

Al mostrar el **Estado de Resultados** aparece la misma columna **Cuadre**, con
el botón **Revisar** en las cuentas de ventas, de costo de ventas o de gastos que no
coinciden con lo que registran los documentos. Funciona igual que en el Estado
de Situación (aparece después de pintar el reporte, no sale en PDF ni Excel y
no hay botones con centro de costo, proyecto, por periodos ni en otro
establecimiento), con una diferencia: aquí se compara **solo lo movido entre
las fechas del reporte**, no un saldo acumulado, así que una diferencia de un
año anterior no aparece en el reporte de este año.

| Comparación | Según el módulo | Contra qué cuentas |
|-------------|-----------------|--------------------|
| Ventas | Subtotal sin impuestos (ya con descuentos) de las Facturas de Venta autorizadas y los Recibos de Venta emitidos, menos el de las Notas de Crédito autorizadas | Las cuentas de **Subtotal** y **Descuento** de Facturas y Recibos de Venta en Configuración Contable |
| Costo de Ventas | El costo con que salió la mercadería en el kardex con cada factura y recibo, menos el que volvió con cada nota de crédito | Las cuentas de **Costo de Ventas** de Facturas y Recibos de Venta |
| Gastos de Compras | Lo que cada compra y liquidación de compra manda al gasto: su subtotal menos las líneas de productos inventariables (esas van a Inventario), más los otros rubros de terceros; las notas de crédito de compra restan | Las cuentas de **Subtotal** de Facturas de Compra (por proveedor, ítem, categoría o general) |

- Las facturas en **borrador** y los recibos en **borrador** no cuentan como
  venta aquí, porque todavía no llevan asiento. Si una factura en borrador sí
  tiene asiento, sale en el detalle como *asiento de un documento que el módulo
  no cuenta*: su venta está en la contabilidad pero no en el Reporte de Ventas.
- Una venta sin asiento, un asiento de venta manual o un asiento cuyo valor no
  es el del documento salen en el detalle, documento por documento, con el
  botón para abrir cada asiento y corregirlo.
- En **Gastos de Compras** solo se comparan los asientos de compras y
  liquidaciones. Las mismas cuentas de gasto reciben también egresos, roles de
  pago, depreciaciones y asientos de diario: esos no entran en la comparación,
  porque no vienen de una compra. Entran las compras registradas, aprobadas o
  autorizadas (no las anuladas, rechazadas ni pendientes de aprobación) y las
  liquidaciones autorizadas.
- Una compra sin asiento sale en el detalle como *documento sin asiento*: el
  gasto está en Compras pero todavía no en la contabilidad.
- Diferencias de un centavo en una compra vienen del ajuste de redondeo del IVA
  que el asiento lleva al gasto.
- **Documentos migrados del sistema anterior**: su asiento migrado lleva la
  venta, el costo o el gasto a la cuenta que se usaba allá (por ejemplo
  «VENTAS TARIFA 12%»), que puede no ser la configurada hoy. El cuadre también
  compara contra esas cuentas: en Ventas, las de ingresos (código que empieza
  en 4) de los asientos migrados de facturas, recibos y notas de crédito; en
  Costo de Ventas y en Gastos de Compras, las de costos y gastos (5 y 6). Las de
  cartera, IVA e inventario no entran. Así esas ventas y compras no salen como
  descuadre si están bien contabilizadas.
- La descripción del botón dice el total del período según el módulo, según la
  contabilidad y la diferencia.

## Asistente IA de Estados Financieros: preguntar por qué un saldo o un balance no está bien

El botón **Asistente IA** (junto a **Personalizar**) abre un panel a la derecha donde puede preguntarle a la inteligencia artificial, con sus propias palabras, por qué algo de los estados financieros no está bien y qué conviene corregir. Cuando hace falta un ajuste, el asistente **propone el asiento**; usted decide si lo crea como borrador. Por ejemplo:

- «¿Por qué Caja está en negativo? ¿Cómo la cruzo con Bancos?»
- «Explícame los controles de integridad de este balance.»
- «¿Las ventas y el costo de ventas cuadran con los módulos?»
- «¿El efectivo final del flujo de efectivo cuadra con el Estado de Situación?»
- «¿Está bien el Estado de Cambios en el Patrimonio? ¿La apertura coincide con el cierre del año pasado?»
- «¿Me falta registrar la participación de trabajadores o la reserva legal?»
- «Hazme el asiento para cruzar Caja, que está en negativo, contra Bancos.»

El asistente trabaja con el **reporte, las fechas, el establecimiento, el centro de costo y el proyecto que tiene elegidos** en la pantalla en el momento de enviar cada pregunta; si en la pregunta pide otro período, usa ese.

- Toma lo que está escrito en los filtros, aunque todavía no haya pulsado **Mostrar**.
- La línea gris de arriba del chat muestra siempre ese contexto y se actualiza sola al cambiar un filtro o el reporte.
- Si cambia el reporte, las fechas o el establecimiento a mitad de una conversación, el chat lo avisa («Cambió el contexto desde el mensaje anterior…») y el asistente vuelve a consultar con el período nuevo: las cifras de sus respuestas anteriores pueden no valer para el nuevo.

### Qué revisa

Consulta la contabilidad con las mismas cifras de este módulo (solo documentos de producción): los cuatro estados (Situación, Resultados / ERI, Cambios en el Patrimonio y Flujo de Efectivo), las cuentas con saldo contrario a su naturaleza, el mayor de una cuenta (sus movimientos más grandes y de qué módulo vienen), los controles de integridad, el detalle de un balance descuadrado, el cuadre con módulos (también mes a mes), las conciliaciones bancarias y las declaraciones de IVA y retenciones guardadas.

### Controles por estado (Patrimonio, Flujo de Efectivo, Resultados Integral y Consolidado)

Si pregunta si un estado «está bien» o «cuadra», el asistente corre primero sus controles y explica los que están en error, luego los avisos:

- **Cambios en el Patrimonio (ECP)**: el resultado del ejercicio es igual a la utilidad del Estado de Resultados; el saldo final de cada componente es igual al saldo inicial más los cambios del año; ninguna cuenta de patrimonio con valor queda sin columna; el asiento de **apertura** del patrimonio coincide con el patrimonio al cierre del período anterior (incluido su resultado); y la **reserva legal** frente a su tope de referencia según el tipo de compañía de Datos societarios (S.A.: 10 % de la utilidad hasta el 50 % del capital; Cía. Ltda.: 5 % hasta el 20 %).
- **Flujo de Efectivo (EFE)**: el efectivo final es igual al del Estado de Situación; la variación del efectivo es igual al movimiento de las cuentas de efectivo; el método indirecto da lo mismo que el directo; el efectivo al inicio coincide con el efectivo al cierre del período anterior; y ningún movimiento quedó en «otros» por falta de regla ni sin entrar al flujo.
- **Resultados Integral (ERI)**: cuentas de ingresos, costos o gastos con saldo sin casillero ERI; el otro resultado integral del período (cuentas de patrimonio ESF 305), que va después de la utilidad y no paga impuesto; cuentas de resultados cuyo nombre sugiere otro resultado integral (revaluación, actuarial, conversión); y, si el reporte termina el 31 de diciembre con utilidad, si falta registrar la **participación de trabajadores** o el **impuesto a la renta**.
- **Consolidado por RUC** (si el RUC tiene varios establecimientos): que cada establecimiento y el total general cuadren, y que los saldos entre establecimientos (cuentas de sucursal, matriz o relacionadas) se compensen.

El período anterior es el año anterior si el reporte es un año calendario; si no, un período del mismo largo justo antes. Los porcentajes de la reserva legal y de la participación son de referencia: el asistente los confirma con la normativa cargada antes de proponer.

Hay controles que **no se corrigen con un asiento** sino en el mapeo Supercías del plan de cuentas: cuentas sin columna ECP o sin casillero ERI, movimientos del flujo en «otros» y cuentas de efectivo mal mapeadas. En esos casos el asistente le dice qué cuenta revisar y no propone asientos. Sí se corrigen con asiento, por ejemplo, una apertura que no coincide con el cierre anterior, la participación o el impuesto sin registrar y los saldos entre establecimientos que no se compensan.

### Lo que hace y lo que no

- **Nunca contabiliza solo.** El asistente diagnostica primero y, si corresponde, propone el asiento. La propuesta no toca la contabilidad: usted la crea como **borrador** y después se contabiliza en Asientos Contables, revisándola.
- **Una cifra objetivo es algo que se comprueba**, no una orden. Si pide que Bancos cierre en un valor, lo compara con la conciliación bancaria (el saldo del estado de cuenta); si no hay respaldo, se lo dice.
- **No sugiere ajustes que afecten impuestos ya declarados** ni que reduzcan impuestos sin soporte. Le avisa cuando una corrección cambia la utilidad (y con ella el impuesto a la renta y el 15 % de trabajadores) o cuando correspondería una declaración sustitutiva.
- Distingue las **reclasificaciones** (p. ej. Caja contra Bancos, sin efecto en resultados ni impuestos) de los ajustes que **afectan resultados**.
- Las respuestas se basan en los datos del sistema; aun así, revise siempre la conclusión antes de actuar.

### Propuestas de asiento: revisar, crear en borrador y contabilizar

Cuando el asistente propone un asiento, debajo de su respuesta aparece una **tarjeta** con:

- La fecha, la glosa y las líneas (cuenta, Debe, Haber y el detalle de cada línea), con un punto de color por línea.
- El **riesgo** de la propuesta:
  - **Verde — reclasificación**: solo mueve saldos entre cuentas de activo y pasivo (p. ej. Caja contra Bancos), sin cuentas de impuestos, y cita una norma de la biblioteca. No cambia la utilidad ni los impuestos.
  - **Amarillo — revisar soporte**: afecta resultados (cambia la utilidad y con ella el impuesto a la renta y el 15 % de trabajadores), toca patrimonio, toca una cuenta de impuestos de un mes sin declarar, aumenta ingresos de un mes declarado, usa una cuenta protegida en amarillo, busca una cifra objetivo sin respaldo o **no tiene cita normativa**. Para crearlo hay que escribir el **documento de soporte** (estado de cuenta, arqueo, acta, factura…) y marcar **«Entiendo el efecto contable y tributario»**.
  - **Rojo — bloqueada**: no se puede crear. Pasa cuando la fecha está en un período contable cerrado; cuando toca cuentas de IVA, retenciones o impuesto a la renta de un mes con declaración presentada, o rebaja ingresos de un mes con IVA declarado (corresponde una **declaración sustitutiva**); cuando toca capital o reserva legal sin un acta indicada en el soporte; cuando usa una cuenta protegida en rojo; o cuando la cifra objetivo **contradice** la conciliación bancaria. La tarjeta dice qué procede.
- **Normativa citada**: la fuente, el artículo o la sección, la vigencia y un extracto de cada norma que respalda el ajuste. La IA solo cita normas de la biblioteca que carga el superadministrador (**Configuración → Normativa para la IA**) y que rigen a la fecha del asiento; nunca de memoria.
- **Justificación y validaciones**: por qué corresponde el ajuste y lo que revisó el sistema (partida doble exacta, cuentas de movimiento vigentes, período abierto, efecto en resultados, declaraciones del mes, cifra objetivo contra la conciliación, normativa).
- **Efecto en los estados (antes → después)**: cómo quedarían el Estado de Situación, el de Resultados, el de Cambios en el Patrimonio y el efectivo final del Flujo de Efectivo. Es una simulación: no se graba nada.

Botones de la tarjeta:

- **Crear en borrador**: registra el asiento en **Asientos Contables** como borrador de Diario con origen **«Ajuste asistido (IA)»** (columna Origen; para verlos todos, busque `origen:ajuste_ia`), con la glosa «Ajuste asistido (IA): …» y, en Observaciones, el número de la propuesta, la justificación y el soporte. Un borrador **no** suma en los estados financieros. Pulsarlo dos veces no crea dos asientos.
- **Abrir asiento**: abre el borrador aquí mismo. Revíselo y pulse **Guardar**: al estar cuadrado queda **contabilizado** (necesita permiso Actualizar en Asientos Contables). Después pulse **Mostrar** para ver el reporte con el ajuste.
- **Descartar**: la propuesta queda descartada y el asistente lo sabrá en sus siguientes respuestas.

Reglas que el sistema aplica siempre, aunque la IA se equivoque:

- La partida doble debe ser exacta y cada línea va al Debe o al Haber.
- Solo cuentas de movimiento (nivel 5) vigentes del plan de cuentas de la empresa, de las clases 1 a 6.
- La fecha debe estar dentro del rango del reporte y en un período abierto.
- Máximo 20 líneas por propuesta y sin tope de monto, salvo que la empresa configure otros topes (las correcciones distintas van en propuestas separadas).
- Solo en la empresa activa: si el reporte es de otro establecimiento, hay que entrar a ese establecimiento.
- Si la empresa está en ambiente de pruebas, la tarjeta avisa que el asiento no se verá en los estados financieros (que muestran solo producción).
- Cruza la fecha con las declaraciones de IVA y de retenciones (F103) guardadas en el sistema. Una cuenta es «de impuestos» si está en la plantilla de asiento de las declaraciones, si la usó el asiento de una declaración, o si su mapeo Supercías es de impuestos corrientes (activos por impuestos, obligaciones con la administración tributaria). Una declaración presentada solo en el portal del SRI y no guardada aquí no se detecta: protéjala con una cuenta protegida o revise antes de crear.
- **Cifra objetivo**: si pide que una cuenta cierre en un valor, el sistema calcula en qué saldo quedaría con el ajuste y lo compara con la conciliación bancaria de esa cuenta al fin del reporte (saldo del estado de cuenta). Coincide → la cita como respaldo; no hay conciliación a esa fecha → amarillo «cifra sin respaldo»; la contradice → rojo.
- Si la fecha es de un ejercicio anterior y afecta resultados, la tarjeta recuerda que los errores de ejercicios cerrados se corrigen contra resultados acumulados (NIC 8 / sección 10) y pueden requerir sustitutiva del impuesto a la renta.

### Cuentas protegidas, topes, renta declarada y gastos no deducibles

Los **administradores (niveles 2 y 3)** ven en el panel el botón del engranaje (**Configuración del asistente**):

- **Topes por propuesta**: máximo de líneas (de 2 a 50; 20 por defecto) y monto máximo (vacío = sin tope). Una propuesta que los supera no se guarda: el asistente la divide o explica.
- **Cuentas protegidas**: elija una cuenta de movimiento, el nivel y el motivo. En **rojo** el asistente nunca la puede ajustar; en **amarillo** siempre pide soporte y confirmación. Volver a proteger la misma cuenta actualiza su nivel y motivo; el botón de la papelera quita la protección. Cada cambio queda en el Log del sistema.

- **Ejercicios con impuesto a la renta declarado**: registre el año, el formulario (F101 o F102), la fecha de presentación y, si quiere, el número de formulario y si fue sustitutiva. Desde ese momento el asistente **bloquea** (rojo) los ajustes con fecha de ese año que cambian el resultado o el patrimonio o tocan cuentas de impuestos (corresponde una declaración sustitutiva; el error se corrige en el ejercicio en curso contra resultados acumulados) y **avisa** (amarillo) en las reclasificaciones de balance de ese año, porque cambian estados financieros ya presentados. Registrar otra vez el mismo año actualiza sus datos. La declaración de renta no se guarda sola en el sistema: regístrela aquí cuando la presente.
- **Cuentas de gastos no deducibles**: marque las cuentas de costos o gastos (clases 5 y 6) que guardan gastos no deducibles (multas, intereses, gastos sin comprobante válido…). Las que dicen «no deducible» en el nombre se detectan solas. Pasar un gasto no deducible a una cuenta deducible queda en **rojo**, salvo que el soporte indique la factura o el comprobante que lo vuelve deducible (entonces **amarillo**); reducir o eliminar un gasto no deducible contra otra cuenta queda en **amarillo**, porque si el gasto existió debe quedar registrado y sumarse en la conciliación tributaria.

El capital, la reserva legal y las cuentas de impuestos de meses declarados ya están protegidos por el sistema: no hace falta agregarlos.

### Conversaciones

- El botón del reloj muestra sus conversaciones anteriores; puede retomarlas o eliminarlas. Cada usuario ve solo las suyas.
- El botón **+** empieza una conversación nueva.
- El botón **»** guarda el panel hacia la derecha para seguir mirando el reporte, también mientras la IA responde (la consulta continúa). En el borde derecho de la pantalla queda una **ceja «Asistente IA»**, como la de un menú lateral oculto: al pulsarla el panel vuelve. Mientras la IA trabaja la ceja dice **«Trabajando»** y, cuando termina, **«Respuesta lista»** con un punto verde. Durante una respuesta no se puede cambiar de conversación.
- Enter envía; Mayús + Enter hace un salto de línea.

### Quién lo puede usar y cuánto cuesta

- Lo ven los **administradores (niveles 2 y 3)** y los usuarios que tienen permiso **Crear** en Asientos Contables.
- Las cuentas protegidas y los topes los configuran solo los niveles 2 y 3; la biblioteca de normativa, solo el superadministrador.
- **Crear en borrador** exige permiso **Crear** en Asientos Contables; contabilizar el borrador, permiso **Actualizar**. Cada usuario solo crea las propuestas que el asistente le hizo a él.
- Usa la inteligencia artificial de la empresa: la de **CaMaGaRe** con créditos (si CaMaGaRe se la asignó, o si su Asistente WhatsApp es compartido) o la de **IA Soporte → Configuración** de la empresa.
- Cada pregunta que consulta la contabilidad descuenta **1 crédito** (del mismo saldo del Asistente WhatsApp si es compartido; si no, de un saldo propio de Estados Financieros); una respuesta que no necesitó consultar datos no cobra. Cada **propuesta de asiento** suma **2 créditos** (3 en total con la consulta); si el sistema la rechaza (no cuadra, cuenta no válida…), solo se cobra la consulta. Si la IA falla, el crédito se devuelve. El panel muestra los créditos disponibles.
- Hay un máximo de 60 preguntas por usuario y día.
- Esos valores (créditos por consulta y por propuesta, preguntas por día), el modelo de IA y el encendido del asistente para todas las empresas los fija CaMaGaRe en **Configuración → Asistente IA de Estados Financieros**; si lo apaga, el panel muestra su aviso.
- Cada pregunta, propuesta, creación de borrador y descarte queda registrada en el historial del sistema (Log del sistema).
## PDF firmado electrónicamente

El botón **PDF firmado**, junto a *PDF*, descarga el reporte que está en
pantalla con las firmas electrónicas. Sirve para todos los tipos de reporte y
pide permiso de **actualizar**.

1. Pulse **PDF firmado** y marque quién firma: uno de los dos o ambos.
2. **Representante legal**: firma con la firma electrónica de la empresa. El
   certificado debe traer la identificación del representante.
3. **Contador**: seleccione el archivo de su firma (.p12 o .pfx) y escriba su
   clave. **No se guardan**: se usan solo para firmar en ese momento.
4. Pulse **Firmar y descargar**.

Sobre la línea de cada persona sale el sello «Firmado electrónicamente por», con
su nombre, la fecha y hora, y el emisor del certificado. Quien no firma queda con
su nombre y la línea para firmar a mano.

- Los nombres e identificaciones se toman de **Configuración › Empresas**. Si
  falta alguno, la ventana lo indica y esa persona no se puede marcar.
- Al consultar otro establecimiento se usa la firma electrónica de la **empresa
  activa**. *Todos los establecimientos* no se puede firmar.
- El sistema **no guarda copia** del PDF: conserve el archivo descargado. Queda
  en la auditoría quién lo generó, quiénes firmaron y con qué certificado.
- Para que otras personas firmen desde un enlace por correo, use la *Presentación
  anual*, pestaña **Firmas**.

## Errores frecuentes

- **«El certificado no pertenece a…» en PDF firmado**: la identificación
  registrada en Configuración › Empresas no está en ese certificado. Corrija el
  dato o use la firma de esa persona.

- **Desapareció la barra Asiento en curso**: se guardó el asiento, se descartó,
  o está en otro navegador o equipo (el respaldo es de ese navegador).
- **No veo el botón Reemplazar cuenta en el Mayor**: necesita permiso de
  modificar en Asientos Contables y que el Mayor sea de la empresa activa.
- **«El Mayor cambió desde la vista previa»**: alguien registró o modificó
  asientos de la cuenta entretanto. Pulse otra vez *Ver qué cambiaría*.
- **El reemplazo dejó líneas sin cambiar**: son de períodos cerrados, años
  cerrados, el asiento de apertura o están conciliadas; la vista previa dice
  cuántas de cada una.
- **No veo el botón Nuevo asiento ni el ícono Ajustar**: necesita permiso de
  crear en Asientos Contables, y el filtro *Establecimiento* debe estar en la
  empresa activa. El ícono solo sale en las cuentas de nivel 5.
- **El ajuste no se guarda: «período cerrado»**: la fecha final del reporte cae
  en un período cerrado. Cambie la fecha del asiento a un período abierto.
- **Faltan movimientos del mes**: hay asientos pendientes; acéptelos al abrir.
- **"Revise la configuración contable" pero ya está todo configurado**: el aviso
  de conceptos sin cuenta ya no incluye los que toman su cuenta del propio módulo
  (Facturas de compra, Liquidaciones, Facturas de venta, Recibos de venta y
  Nómina): esos no se configuran en Configuración Contable y antes se avisaban
  igual. Si el aviso persiste, el concepto o la forma de cobro/pago que nombra sí
  está sin cuenta.
- **Un ingreso o egreso que nunca termina de generar su asiento**: abra "Ver
  detalle" del aviso. Si dice que no queda ningún cheque vigente o que no hay
  formas de cobro/pago, no falta configurar nada: ese documento no tiene valor que
  contabilizar. Los documentos **anulados** no se toman en cuenta.
- **"El asiento no está cuadrado. Total Debe (0) no coincide con Total Haber"**:
  ese aviso ya no debería aparecer en Ingresos ni en Egresos. En su lugar el
  detalle dice **qué cuenta falta y dónde se configura** — por ejemplo *"Falta la
  cuenta «Cuentas por Pagar» en Configuración Contable → Adquisiciones de
  Compras/Servicios, o las facturas de compra que paga este egreso todavía no
  tienen su propio asiento generado"*. Un Debe (o un Haber) en cero significa
  siempre lo mismo: la contrapartida se quedó sin cuenta, no que el documento
  esté mal.
- **Un egreso que paga varias facturas de compra no genera su asiento**: no es
  por tener varios documentos. Cada factura pagada toma su cuenta del asiento de
  **esa** factura, así que si las facturas todavía no están contabilizadas —o son
  documentos migrados, que no se sincronizan— el egreso se queda sin
  contrapartida. Genere primero los asientos de Facturas de Compra y vuelva a
  intentarlo; si aun así falta, configure la cuenta «Cuentas por Pagar» en
  Configuración Contable.
- **La utilidad no coincide con lo esperado**: compare con el mayor de las
  cuentas de ingreso y gasto para ver qué documento falta o sobra.

- **El asistente IA dice que la IA de la empresa no está configurada**: la empresa no tiene asignados los créditos de CaMaGaRe ni una clave de Anthropic en IA Soporte → Configuración. Pida los créditos a CaMaGaRe o configure su clave.
- **El asistente IA dice que no hay créditos**: se agotó la bolsa del mes del Asistente WhatsApp; el administrador puede solicitar un paquete en Configuración → Asistente WhatsApp.
- **No veo el botón Asistente IA**: lo ven los niveles 2 y 3 y quien tiene permiso Crear en Asientos Contables.
- **Creé el borrador y el reporte no cambia**: un borrador no suma en los estados financieros. Ábralo con **Abrir asiento**, guárdelo para contabilizarlo y pulse **Mostrar**.
- **La propuesta salió en rojo**: lea las validaciones de la tarjeta. Lo más común: una fecha de un período cerrado (se reabre en Períodos Contables o se pide otra fecha), una cuenta de impuestos de un mes declarado (corresponde sustitutiva), capital sin acta, una cuenta protegida o una cifra que contradice la conciliación.
- **Una propuesta de un año ya declarado sale en rojo «declaración sustitutiva»**: el ejercicio está registrado con renta presentada (engranaje del panel). Corrija con fecha del ejercicio en curso contra resultados acumulados o, si de verdad corresponde, quite el ejercicio de la lista antes de presentar la sustitutiva.
- **El panel dice que el asistente está desactivado**: CaMaGaRe lo apagó para todas las empresas (Configuración → Asistente IA de Estados Financieros); el aviso dice hasta cuándo.
- **Todas las propuestas salen en amarillo «sin cita normativa»**: la biblioteca de normativa está vacía o no tiene documentos vigentes a esa fecha; la carga el superadministrador en Configuración → Normativa para la IA.
## Historial de cambios

- **1.61** (29-12-2026) — El aviso de **Saldos iniciales** trae el botón **Resolver ahora**: muestra los saldos del año anterior y, al confirmar, genera el Cierre del Ejercicio sin salir del reporte.
- **1.60** (28-12-2026) — El aviso de asientos en borrador o descuadrados trae botones **Corregir aquí** para abrirlos y corregirlos sin salir del reporte.
- **1.59** (28-12-2026) — Los asientos hechos desde este reporte son los únicos que se pueden guardar sin cuadrar (en borrador); los demás ya no lo permiten.
- **1.58** (23-12-2026) — Botón **PDF firmado**: descarga el PDF del reporte con la firma electrónica del representante legal y, si se desea, la del contador, con sello visible.
- **1.57** (23-12-2026) — El **PDF** se genera más rápido, con el mismo formato, y se puede seguir trabajando en el sistema mientras se descargan los archivos.
- **1.56** (23-12-2026) — **Más rápido y con selector de meses.** El reporte ya no espera a los avisos de control, y se calcula en menos tiempo, sobre todo *por Periodos* y *Consolidado por RUC*. El filtro *Mes* se reemplaza por **Desde mes** y **Hasta mes**.
- **1.55** (23-12-2026) — El **Asistente IA** puede usar los créditos de CaMaGaRe solo para Estados Financieros, sin activar el Asistente WhatsApp; los asigna CaMaGaRe.
- **1.54** (22-12-2026) — **Personalizar** permite ocultar la columna **Cuadre**, para cada usuario o para toda la empresa.
- **1.53** (20-12-2026) — **Asiento en curso**: lo escrito en un asiento abierto desde el reporte se respalda en el navegador hasta guardarlo o descartarlo; al cerrar el modal queda la barra *Asiento en curso* (Volver / Descartar) y, mientras tanto, *Ajustar* agrega cuentas a ese asiento.
- **1.52** (20-12-2026) — *Ajustar esta cuenta* del Mayor y el ícono *Ajustar* del reporte ponen el saldo de la cuenta en el lado que la deja en cero, y la contrapartida por el mismo valor para elegir su cuenta.
- **1.51** (20-12-2026) — **Reemplazar una cuenta por otra desde el Mayor**: botón *Reemplazar cuenta* con vista previa, motivo obligatorio, avisos, confirmación aparte al cambiar de clase y *Deshacer*. Salta períodos y años cerrados, la apertura y las líneas conciliadas; los asientos de documentos quedan como editados a mano.
- **1.50** (20-12-2026) — **Asientos de ajuste desde el reporte**: botón *Nuevo asiento*, ícono *Ajustar* en cada cuenta de nivel 5 y botón *Ajustar esta cuenta* en el Mayor. Abren el modal de Asientos Contables con la fecha final del período, guardan con el origen «Ajuste desde Estados Financieros» y, antes de guardar, avisan (sin bloquear) de cuentas protegidas, gastos no deducibles y períodos declarados.
- **1.49** (19-12-2026) — **Asistente IA, fase 5**: los ejercicios con impuesto a la renta presentado (se registran en el engranaje del panel) bloquean los ajustes que cambian su resultado; las cuentas de gastos no deducibles (marcadas o con «no deducible» en el nombre) bloquean pasarlas a gastos deducibles sin factura; los asientos creados desde una propuesta llevan el origen «Ajuste asistido (IA)»; CaMaGaRe fija el encendido, el modelo, los créditos y los límites en Configuración → Asistente IA de Estados Financieros.
- **1.48** (19-12-2026) — **Asistente IA, fase 4 (controles por estado)**: al preguntar si el Estado de Cambios en el Patrimonio, el Flujo de Efectivo, el Resultados Integral o el Consolidado por RUC están bien, el asistente revisa sus cuadres (apertura del patrimonio y del efectivo contra el cierre del período anterior, reserva legal, otro resultado integral, participación e impuesto al cierre, saldos entre establecimientos) y separa lo que se corrige con un asiento de lo que se corrige en el mapeo Supercías.
- **1.47** (19-12-2026) — **Asistente IA, fase 3 (normativa y riesgo)**: las propuestas citan la normativa de la nueva biblioteca global (Configuración → Normativa para la IA) y sin cita salen en amarillo; quedan en rojo las cuentas de impuestos de meses con declaración guardada, los ingresos rebajados de un mes con IVA declarado, el capital y la reserva legal sin acta, las cuentas protegidas en rojo y las cifras objetivo que contradicen la conciliación bancaria; la cifra objetivo se compara con el estado de cuenta conciliado; los niveles 2 y 3 configuran cuentas protegidas y topes de líneas y monto por propuesta (engranaje del panel).
- **1.46** (19-12-2026) — Nuevo **Asistente IA**: panel para preguntar por qué un saldo, un descuadre o un control no está bien y qué corregir, y **propuestas de asiento** con riesgo, validaciones y simulación antes/después que se crean como borrador (nunca se contabilizan solas); usa los créditos del Asistente WhatsApp o la IA propia de la empresa. El aviso de asientos pendientes al abrir el módulo ya no cuenta las facturas en cero sin valor que contabilizar (seguía diciendo «1 pendiente» aunque «Generar ahora» no tenía nada que generar). En el asistente, la línea del contexto sigue a los filtros y el chat avisa si cambia el período dentro de una conversación; el panel se guarda a la derecha (también mientras la IA trabaja) y una ceja en el borde lo vuelve a mostrar.
- **1.45** (19-12-2026) — El control **Faltan asientos** ya no cuenta las facturas de venta en cero que no tienen valor que contabilizar (p. ej. descuento del 100 % sin cuenta de Descuento): son las mismas que el aviso de asientos pendientes muestra como «no requieren configuración».
- **1.44** (17-12-2026) — **Tablas de referencia por cantón**: Quito y Guayaquil ya vienen cargadas; una empresa sin tabla propia usa la de su cantón; al guardar su tabla, la empresa puede compartirla como referencia (reemplazar una existente solo lo hace el superadministrador). Botón **Copiar a mi tabla**.
- **1.43** (17-12-2026) — Nuevo tipo de reporte **Patente municipal y 1,5 por mil**: valor aproximado de los dos impuestos con el Estado de Situación del año anterior, con la **Tabla de la patente** de la ordenanza de cada cantón, el campo de pasivos contingentes, PDF y Excel.
- **1.42** (17-12-2026) — Un solo botón **Comparar**, junto a los de Supercías, con todas las comparaciones: Ventas, Costo de ventas y Compras (Estado de Resultados) y Bancos, Caja, Tarjetas, Cuentas por Cobrar, Inventarios, Anticipos, Activos Fijos, Depreciación y Cuentas por Pagar (Estado de Situación, saldo al cierre de cada mes). Usa las fechas de los filtros. Los botones de los títulos de grupo se retiraron.
- **1.41** (17-12-2026) — Botones **Comparar con cuentas por cobrar** y **Comparar con bancos** (ACTIVOS) y **Comparar con cuentas por pagar** (PASIVOS) en el Estado de Situación Financiera: saldo del módulo contra la contabilidad al inicio y al cierre de cada mes, con el mes en que nace cada diferencia y su detalle documento por documento.
- **1.40** (17-12-2026) — **Controles de integridad** en cada balance: documentos del rango sin asiento, asientos descuadrados, asientos de documentos anulados/eliminados/de pruebas, documentos con asientos repetidos, asientos en borrador o sin ambiente y falta de asiento de apertura. Una línea por problema. Los borradores de venta del aviso son ahora solo los de producción.
- **1.39** (17-12-2026) — Botones **Comparar con ventas** (INGRESOS) y **Comparar con compras** (COSTOS y GASTOS) en el Estado de Resultados: documentos del período contra la contabilidad, mes a mes, con el detalle de cada mes.
- **1.38** — Cuentas por Cobrar y Cuentas por Pagar del cuadre con módulos también comparan contra la cuenta de cartera de los asientos **migrados** (la línea por el total del documento): la cartera migrada ya no sale como descuadre por estar en una cuenta del sistema anterior.
- **1.37** — El cuadre del Estado de Resultados reconoce las cuentas de ingresos, costos y gastos que usan los asientos **migrados** del sistema anterior: las ventas y compras migradas ya no salen como descuadre por estar en una cuenta que no es la configurada hoy.
- **1.36** — El cuadre del **Estado de Resultados** compara también las **compras y liquidaciones** con las cuentas de gasto (Subtotal de Facturas de Compra).
- **1.35** — El **Estado de Resultados** también muestra la columna **Cuadre**: compara las ventas del período (facturas, recibos y notas de crédito) con las cuentas de ingresos por ventas, y el costo de ventas del kardex con las cuentas de costo de ventas.
- **1.34** — Las firmas electrónicas de la Presentación anual se ven en la página: sello sobre la línea de firma con el nombre, la fecha y el emisor del certificado.
- **1.33** — Opción **Primer ejercicio** en la Presentación anual: estados, notas e informes con un solo año, sin la columna del año anterior. El informe de gerencia y el acta salen como borrador completo, redactado con las cifras del año, en lugar de espacios en blanco.
- **1.32** — Pestaña **Entrega** en la Presentación anual: estado de cada documento, adjuntos en PDF (informe de auditoría externa y otros anexos) y **ZIP** de entrega con los documentos firmados, los adjuntos y un índice. Las firmas reconocen la cédula en cualquier campo de texto del certificado, también en las extensiones de la entidad certificadora.
- **1.31** — Pestaña **Firmas** en la Presentación anual: firma electrónica de los estados financieros y de los documentos; el representante firma con la firma de la empresa y los demás por un enlace enviado por correo con su propio .p12; varias firmas válidas en cada PDF y registro de firmas. En el acta, identificación de quien preside y del secretario.
- **1.30** — Pestaña **Documentos** en la Presentación anual: informe de gerencia (con destino de utilidades), informe del comisario, acta de la junta general (con control de quórum) y nómina de administradores y socios; texto base editable y PDF de cada uno con sus firmas.
- **1.29** — Botón **Presentación anual** (solo sociedades): paquete del año para la Superintendencia con copia fija de las cifras, los 4 estados comparativos en PDF (año y año anterior), notas explicativas editables con notas base, firmas y cierre de la presentación.
- **1.28** — Botón **Datos societarios** (solo sociedades): ficha de la compañía, socios o accionistas y administradores, base de los documentos para la Superintendencia de Compañías. Botón **Personalizar**: quitar las columnas Código y Ent. control, orientación del PDF y ocultar los filtros Nivel, C. Costo y Proyecto.
- **1.27** — El mayor auxiliar abre con la fila **SALDO INICIAL** (saldo al día anterior a la fecha inicial, con la regla del módulo Mayores) y el saldo de cada movimiento parte de él.
- **1.26** — El mayor auxiliar termina con las filas **TOTALES** y **SALDO FINAL** (saldo de la cuenta a la fecha final).
- **1.25** — El botón **Mostrar** pasa al pie de la tarjeta de filtros, a la derecha; arriba quedan solo los filtros.
- **1.24** — En la ventana que abre **Revisar**, botón **Generar asiento de ajuste**: propone
  un asiento por la diferencia entre el módulo y la contabilidad; el usuario elige la
  contrapartida y lo guarda. Al guardar un asiento, el balance se vuelve a generar.
- **1.23** — Si al cerrar una ventana (mayor, comprobación o asiento) quedaba el fondo oscuro
  bloqueando la pantalla, ahora se limpia solo, sin recargar la página.
- **1.22** — Los botones **Supercias** (ESF, ERI, ECP, EFE y Revisar Supercias) solo se
  muestran si la empresa es una sociedad según su RUC.
- **1.21** — El **cuadre con módulos** ya no es un botón general: en el Estado de Situación
  Financiera, cada cuenta que no cuadra con su módulo (al final o al inicio del período)
  muestra su propio botón **Revisar** en la columna **Cuadre**, al final de la tabla, que
  abre el detalle documento por documento.
- **1.20** — Las ventanas que se abren una sobre otra (Comprobación con
  Contabilidad → asiento contable; mayor de una cuenta → asiento, documento o cuenta) ya
  quedan siempre encima de la anterior. Antes el asiento podía abrirse por debajo y no se
  podía editar.
- **1.19** — El aviso que queda al terminar de generar asientos tiene el botón **Descargar PDF**:
  lista completa de lo que falta configurar, para no volver a generar solo para leerla.
- **1.18** — Aviso sobre el reporte cuando sus fechas incluyen documentos sin asiento de
  períodos contables cerrados (también en el Consolidado por RUC).
- **1.17** — Al abrir el módulo se muestra el aviso **Buscando asientos contables
  pendientes…** mientras dura la búsqueda, con el tiempo transcurrido y el botón
  **Omitir**. Antes la pantalla no decía nada y el botón Mostrar quedaba inactivo.
  La ventana *Generando asientos…* procesa los módulos grandes por partes y muestra
  documentos procesados, asientos generados y tiempo; antes se quedaba quieta.
- **1.16** — El aviso de balance descuadrado trae el botón **Ver dónde está la
  diferencia**: lista los asientos que causan la diferencia, con su causa y un
  enlace para abrirlos.
- **1.15** — Los reportes ignoran el asiento de cierre del **Cierre del Ejercicio** y
  cuentan su apertura solo si cae al inicio del rango consultado. Lo mismo aplica al
  Balance de Comprobación, al Supercías y a la ejecución de Presupuestos.
- **1.14** — Con varios establecimientos del mismo RUC, nuevo selector
  **Establecimiento**: ver el reporte de otro establecimiento o de **todos**
  (cada uno por separado, con la suma en los totales). Desde la **matriz**, el
  aviso de asientos pendientes incluye los de los demás establecimientos.
- **1.13** — El reporte muestra solo documentos de **producción**, aunque la empresa esté configurada en pruebas (ver el artículo *Los reportes solo muestran documentos de producción*).
- **1.12** — Nuevo botón **Cuadre con Módulos**: compara las cuentas contables con
  el saldo de cada cuenta bancaria, cada caja, Cuentas por Cobrar, Cuentas por
  Pagar, Inventarios y los anticipos de clientes y proveedores, con el detalle
  documento por documento, más **tarjetas por liquidar** y **activos fijos** (costo y
  depreciación acumulada). Pantalla reorganizada: título, filtros y totales del
  reporte en una **tarjeta fija** arriba, y el reporte debajo con sus
  exportaciones; el botón de los filtros se llama **Mostrar** (antes *Generar*).
- **1.11** — El **Excel** sale con el formato del PDF (cabecera de la empresa,
  secciones, totales resaltados y firmas) y, en el reporte de un periodo, con el
  saldo de cada cuenta en la **columna de su nivel** (Nivel 5 … Nivel 1).
- **1.10** — El aviso de asientos pendientes ya no muestra la sección **Otros
  avisos**; mientras el aviso no se resuelve (verificación, respuesta del
  usuario o generación en curso), **Generar** y las exportaciones quedan
  bloqueados.
- **1.9** — Nuevo botón **Revisar Supercias**: diagnóstico de la empresa con
  sugerencias de casillero por cuenta aplicables con un clic, y revisión
  automática antes de cada descarga Supercias. Guía nueva *Presentar los
  estados financieros a Supercías*.
- **1.8** — El **Supercias EFE** se calcula automáticamente: método directo
  clasificando cada asiento de efectivo por el casillero ESF/ERI de su
  contrapartida, y conciliación desde el ERI y la variación del capital de
  trabajo del ESF. Nuevo botón **Ver EFE** con casilleros, controles de cuadre y
  el detalle de asientos clasificados.
- **1.7** — Nuevo diseño del **PDF** de los estados financieros (un periodo y
  por periodos): cabecera con el logo y los datos de la empresa en todas las
  páginas, título y periodo del estado, filtros aplicados, filas con sangría
  por nivel de cuenta, totales resaltados y aviso de descuadre en situación
  financiera, pie con fecha de emisión y paginación, y bloque final de
  **firmas del Representante Legal y del Contador** con nombre y C.I./RUC
  tomados de Configuración › Empresas.
- **1.6** — El **Supercias ECP** se calcula como matriz: saldo de apertura
  (990101), movimientos del año por fila según la columna o la fila fijada en
  la cuenta (9902xx), resultado del ejercicio (990210) y totales. Nuevo botón
  **Ver ECP** con la matriz, la fila *Diferencia* y las cuentas que alimentan
  cada columna.
- **1.5** — El código de cada cuenta de nivel 2 a 5 del reporte abre la ficha de
  la cuenta (modal de Plan de Cuentas): se pueden ver y editar nombre y estado y,
  en nivel 5, centro de costo, proyecto y los códigos SRI / Supercias sin salir
  del balance. Se agrega la columna **Ent. control** con los códigos SRI, ESF,
  ERI y ECP de cada cuenta. Los archivos **Supercias** (ESF/ERI/ECP/EFE) se
  calculan ahora con los mismos datos del reporte en pantalla (fechas, centro
  de costo, proyecto, solo asientos contabilizados del ambiente activo) e
  incluyen el resultado del ejercicio; antes tomaban el año calendario completo
  sin esos filtros.
  El código y el nivel son de solo lectura. Sin permiso de actualizar en Plan de
  Cuentas la ficha se abre en modo consulta.
- **1.4** — Cuando el asiento de un ingreso o un egreso no se puede generar por
  cuentas sin configurar, el aviso dice **qué cuenta falta y en qué sección de
  Configuración Contable se asigna**, en lugar del genérico "El asiento no está
  cuadrado. Total Debe (0) no coincide con Total Haber". Los documentos que fallan
  por la misma causa se agrupan en un solo aviso.
- **1.3** — El control de asientos pendientes deja de avisar cuentas faltantes que
  no lo son: reconoce la cuenta configurada en Configuración Contable (no solo la
  del módulo de Opciones/Formas) y omite los conceptos cuya cuenta la define su
  propio módulo. Los avisos nombran ahora el concepto o la forma concreta, y los
  documentos sin formas de cobro/pago vigentes (p. ej. un egreso con todos sus
  cheques anulados) explican ese motivo en vez del genérico de configuración.
- **1.2** — El modal "Consolidado por RUC" agrega el Total General Consolidado:
  un solo Estado de Situación Financiera / Resultados por RUC, sin duplicar
  conceptos ya mapeados en Balances Consolidados (incluye el modo "cuenta
  única" para Capital y demás cuentas de Patrimonio que no deben sumarse).
- **1.1** — Se agregan las variantes "por periodos" (Estado de Resultados y
  Estado de Situación Financiera horizontales, una columna por mes), con
  exportación a PDF/Excel.
- **1.0** — Versión inicial.
