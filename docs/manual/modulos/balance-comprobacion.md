---
titulo: Balance de comprobación
resumen: Debe, haber y saldo de cada cuenta contable en un rango de fechas, con validación de cuadre.
categoria: Contabilidad
ruta_modulo: modulos/balance-comprobacion
tipo: modulo
visibilidad: todos
etiquetas: personalizar, ocultar columnas, quitar codigo de cuenta, pdf horizontal, ocultar filtros, demora, lento, elegir meses, rango de meses, de enero a julio, desde mes hasta mes, balance de comprobacion, balance de sumas y saldos, cuadre contable, debe haber, saldo deudor acreedor, comprobacion de saldos, sumas y saldos, periodo cerrado, documentos sin asiento, balance incompleto, integridad del balance, asientos anulados, partida doble, asientos repetidos, saldos iniciales, resolver ahora, traer saldos del año anterior
version: 1.10
orden: 45
estado: activo
---

El **balance de comprobación** lista, para cada cuenta del plan de cuentas, el
total de **debe** y **haber** dentro de un rango de fechas y su **saldo neto**
(deudor o acreedor). Es la primera verificación de que la contabilidad del
periodo está cuadrada antes de armar los Mayores o los Estados Financieros.

A diferencia del Mayor (que muestra línea por línea cada movimiento), aquí cada
fila **es una cuenta** con sus totales ya sumados.

## Cómo se genera

1. Indique el período: **Año**, **Desde mes** y **Hasta mes**, o escriba las fechas.
2. Elija el **nivel** de agrupación: nivel 5 muestra cada cuenta de detalle;
   niveles 1 a 4 agrupan por cuenta mayor, sumando el movimiento de todas sus
   cuentas hijas.
3. Presione **Mostrar**. **Limpiar** devuelve los filtros a como estaban al abrir.

Los valores mostrados corresponden **solo al movimiento dentro del rango
filtrado**: el reporte no calcula ni arrastra un saldo inicial de periodos
anteriores (igual criterio que Mayores y Estados Financieros).

### Elegir el período por meses

Al elegir **Año**, **Desde mes** y **Hasta mes**, *Fecha Inicio* y *Fecha Fin* se llenan
solas, del primer día del primer mes al último día del último.

- **De enero a julio**: basta con poner **Julio** en *Hasta mes*, porque *Desde mes* ya
  está en Enero.
- **Un solo mes**: elija el mismo mes en los dos.
- Si elige los meses al revés, el otro se iguala al que acaba de poner.
- Para un corte a mitad de mes o un rango de varios años, escriba las fechas: los
  meses muestran «—» cuando las fechas no son meses completos de un mismo año.

## El cuadre

El sistema valida que la suma de **debe** sea igual a la suma de **haber** de
todas las cuentas. El resultado sale en el pie de la tarjeta de filtros, junto al número
de cuentas y los totales de Debe y Haber:

- ✅ **Cuadra**, con 0,00.
- ⚠️ **Diferencia Debe − Haber**, con el valor, y un aviso amarillo sobre el balance: revise si hay asientos pendientes de generar, si
  el rango de fechas es el correcto, o si existe un asiento descuadrado.

## Asientos pendientes

Al abrir el módulo, si hay documentos sin su asiento contable generado, el
sistema **pregunta** si desea generarlos antes de continuar. Conviene aceptar:
un balance calculado con asientos pendientes queda incompleto.

Mientras el sistema verifica si hay asientos pendientes, y hasta que usted
responda el aviso (o termine la generación), el botón **Mostrar** y las
exportaciones quedan bloqueados: así el balance nunca se calcula con asientos
que faltan sin que usted lo haya decidido.

Si al terminar quedan asientos sin generar, el aviso final tiene el botón
**Descargar PDF**: entrega la lista completa de lo que falta configurar, para
tenerla a la vista sin volver a generar.

Los documentos con fecha en un **período contable cerrado** no se cuentan como
pendientes. Si las fechas del balance incluyen alguno de esos documentos sin
asiento, al generar aparece un aviso amarillo que dice cuántos son y de qué
módulos: el balance no los refleja. Si deben reflejarse, reabra el período en
Períodos Contables y genere sus asientos.

## Controles de integridad

Al generar, el balance revisa las fechas elegidas con las mismas reglas con que suma
(solo asientos contabilizados y de producción; los anulados y eliminados nunca suman) y
avisa, una línea por problema: documentos sin asiento, asientos cuyo Debe no cuadra con
su Haber, asientos de documentos anulados, eliminados o de pruebas, documentos con
asientos repetidos, asientos en borrador y falta de asiento de apertura. El detalle de
cada línea y cómo corregirla está en [Estados Financieros](modulos/estados-financieros),
sección *Controles de integridad*.

Si faltan los **saldos iniciales**, el aviso trae el botón **Resolver ahora**: muestra los
saldos al 31-12 del año anterior y, al confirmar, genera el
[Cierre del Ejercicio](modulos/cierre-ejercicio) y vuelve a cargar el balance. **Bloquea el año
anterior** y requiere permiso de **crear** en Cierre del Ejercicio. Los pasos son los mismos que en
Estados Financieros.

El balance sale primero y estos avisos aparecen unos instantes después. Si no se pudieron
revisar, la pantalla lo dice.

## Errores frecuentes

- **El balance no cuadra**: casi siempre son asientos pendientes de generar;
  acepte la generación al abrir el módulo. Si ya se generaron, revise el Mayor
  de las cuentas con saldo inusual para ubicar el asiento descuadrado.
- **Una cuenta con movimiento no aparece**: verifique el **nivel** elegido; si
  seleccionó un nivel agrupador (1-4) y la cuenta no tiene movimiento propio
  directo, solo se ve reflejada dentro del saldo de su cuenta padre.

## Personalizar columnas, filtros y PDF

El botón **Personalizar**, arriba a la derecha, permite elegir por separado para la
**pantalla**, el **Excel** y el **PDF** qué columnas se ven: *Código*, *Debe*, *Haber*,
*Saldo Deudor* y *Saldo Acreedor*. La columna *Cuenta* siempre se muestra.

También permite escoger si el PDF sale vertical u horizontal y ocultar los filtros
*Nivel*, *C. Costo* y *Proyecto*. Un filtro oculto deja de filtrar: el nivel queda en 5 y
se incluyen todos los centros de costo y proyectos.

Cada usuario lo ajusta para sí mismo; los administradores (nivel 2 y 3) también para toda
la empresa. Los totales y el control de cuadre no cambian. Detalle completo en el artículo
*Personalizar un reporte*.

## Años cerrados

El balance de comprobación ignora el asiento de cierre que genera el módulo **Cierre del
Ejercicio**: muestra las cuentas de resultados del año con su saldo, como antes del cierre.
El asiento de apertura del año siguiente cuenta solo si cae en el primer día del rango.

## Historial de cambios

- **1.10** (29-12-2026) — Botón **Resolver ahora** en el aviso de saldos iniciales: trae los
  saldos del año anterior sin salir del balance.
- **1.9** (23-12-2026) — El **PDF** sale más rápido y ya no parte una cuenta entre dos hojas:
  si no cabe completa, pasa a la hoja siguiente. Mientras se genera el PDF o el Excel se puede
  seguir trabajando en el sistema.
- **1.8** (23-12-2026) — Botón **Personalizar**: columnas en pantalla, Excel y PDF,
  orientación del PDF y filtros visibles. En el PDF, los valores ahora quedan alineados con
  sus títulos.
- **1.7** (23-12-2026) — **Más rápido y con selector de meses.** El balance ya no espera a
  los avisos de control y se calcula en menos tiempo. El filtro *Mes* se reemplaza por
  **Desde mes** y **Hasta mes**. Nuevo diseño en tarjetas, como los demás reportes: los
  filtros y los totales quedan fijos arriba, el botón **Generar** ahora es **Mostrar** y se
  agrega **Limpiar**.
- **1.6** (17-12-2026) — Controles de integridad al generar: documentos sin asiento,
  asientos descuadrados, de documentos anulados o de pruebas, repetidos, en borrador y
  falta de asiento de apertura.
- **1.5** — Botón **Descargar PDF** en el aviso que queda al terminar de generar asientos.
- **1.4** — Aviso al generar cuando las fechas incluyen documentos sin asiento de períodos
  contables cerrados.
- **1.3** — Ignora el asiento de cierre del **Cierre del Ejercicio** y cuenta su apertura solo
  al inicio del rango, igual que los Estados Financieros.
- **1.2** — El reporte muestra solo documentos de **producción**, aunque la empresa esté configurada en pruebas (ver el artículo *Los reportes solo muestran documentos de producción*).
- **1.1** — El aviso de asientos pendientes ya no muestra la sección **Otros
  avisos**; mientras el aviso no se resuelve, **Generar** y las exportaciones
  quedan bloqueados.
- **1.0** — Versión inicial.
