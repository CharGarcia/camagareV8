---
titulo: Balance de comprobación
resumen: Debe, haber y saldo de cada cuenta contable en un rango de fechas, con validación de cuadre.
categoria: Contabilidad
ruta_modulo: modulos/balance-comprobacion
tipo: modulo
visibilidad: todos
etiquetas: balance de comprobacion, balance de sumas y saldos, cuadre contable, debe haber, saldo deudor acreedor, comprobacion de saldos, sumas y saldos, periodo cerrado, documentos sin asiento, balance incompleto, integridad del balance, asientos anulados, partida doble, asientos repetidos, saldos iniciales
version: 1.6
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

1. Indique el **rango de fechas** (año/mes, o fecha desde-hasta libre).
2. Elija el **nivel** de agrupación: nivel 5 muestra cada cuenta de detalle;
   niveles 1 a 4 agrupan por cuenta mayor, sumando el movimiento de todas sus
   cuentas hijas.
3. Genere el informe.

Los valores mostrados corresponden **solo al movimiento dentro del rango
filtrado**: el reporte no calcula ni arrastra un saldo inicial de periodos
anteriores (igual criterio que Mayores y Estados Financieros).

## El cuadre

El sistema valida que la suma de **debe** sea igual a la suma de **haber** de
todas las cuentas y muestra un aviso:

- ✅ **El balance cuadra.**
- ⚠️ **El balance no cuadra**: revise si hay asientos pendientes de generar, si
  el rango de fechas es el correcto, o si existe un asiento descuadrado.

## Asientos pendientes

Al abrir el módulo, si hay documentos sin su asiento contable generado, el
sistema **pregunta** si desea generarlos antes de continuar. Conviene aceptar:
un balance calculado con asientos pendientes queda incompleto.

Mientras el sistema verifica si hay asientos pendientes, y hasta que usted
responda el aviso (o termine la generación), el botón **Generar** y las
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

## Errores frecuentes

- **El balance no cuadra**: casi siempre son asientos pendientes de generar;
  acepte la generación al abrir el módulo. Si ya se generaron, revise el Mayor
  de las cuentas con saldo inusual para ubicar el asiento descuadrado.
- **Una cuenta con movimiento no aparece**: verifique el **nivel** elegido; si
  seleccionó un nivel agrupador (1-4) y la cuenta no tiene movimiento propio
  directo, solo se ve reflejada dentro del saldo de su cuenta padre.

## Años cerrados

El balance de comprobación ignora el asiento de cierre que genera el módulo **Cierre del
Ejercicio**: muestra las cuentas de resultados del año con su saldo, como antes del cierre.
El asiento de apertura del año siguiente cuenta solo si cae en el primer día del rango.

## Historial de cambios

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
