---
titulo: Flujo de caja
resumen: Entradas y salidas de dinero por día, semana o mes, con el saldo real hasta hoy y la proyección de lo que viene. Se puede mostrar sin el saldo acumulado.
categoria: Tesorería
ruta_modulo: modulos/flujo-caja
tipo: modulo
visibilidad: todos
etiquetas: flujo de caja, cash flow, entradas y salidas, liquidez, disponible, movimiento de dinero, tesoreria, proyeccion de caja, saldo proyectado, sin saldo, ocultar saldo, saldo acumulado, historial del saldo, personalizar flujo de caja, flujo del año, movimiento del año, flujo anual, flujo por mes, solo real, solo proyectado, grafico del flujo, ocultar grafico, tipo de grafico, nic 7, de donde salen los datos, ingresos y egresos, traspasos, tarjetas, cheques posfechados, excel flujo de caja
version: 1.4
orden: 80
estado: activo
---

El **flujo de caja** muestra el movimiento del dinero en un rango de fechas:
cuánto entró, cuánto salió y con qué saldo se termina cada período. Hasta hoy
muestra lo **real**; desde mañana, lo **proyectado**.

No es lo mismo que el estado de resultados. Una venta a crédito es utilidad pero
no es caja hasta que se cobra; una compra de mercadería es caja aunque todavía no
sea gasto. Este informe habla de dinero, no de resultado.

## Requisitos

- Formas de cobro y pago de tipo **Efectivo**, **Bancaria**, **Tarjeta**, **Payphone**
  o **Nuvei** en **Formas de Cobro y Pago**. No hace falta cuenta contable: el flujo
  funciona aunque la empresa no lleve contabilidad en el sistema.
- Para que el saldo arranque bien, el saldo de cada cuenta cargado en **Saldos
  Iniciales**.

## De dónde salen las cifras

El flujo sigue la NIC 7 / NIIF para PYMES (Sección 7): solo cuenta el dinero que
**entra o sale** del efectivo de la empresa (caja, bancos y cobros con tarjeta o
pasarela).

**Real (hasta hoy)**: sale de la tesorería, igual que la Conciliación Bancaria.

| Qué | Cuenta como | Fecha |
|-----|-------------|-------|
| Cobros de **Ingresos** con forma de efectivo, banco, tarjeta, Payphone o Nuvei | Entrada | La del ingreso |
| Pagos de **Egresos** con esas formas | Salida | La del egreso |
| Cheque recibido o emitido | Entrada o salida | La **Fecha Banco** marcada en Conciliación Bancaria; si no tiene, la fecha del cheque |
| **Traspaso** entre dos cuentas de efectivo (p. ej. caja → banco) | No cuenta | — |
| Traspaso con una cuenta que no es efectivo | Entrada o salida | La del traspaso |

**No cuentan**, porque no mueven dinero: la aplicación de un **anticipo** o un
cruce con forma **Otros**, las retenciones, las notas de crédito, los documentos
anulados o en revisión y los cheques anulados. El anticipo sí cuenta el día en que
se **recibió o pagó** con efectivo o banco.

**Saldo**: el saldo inicial de cada cuenta (Saldos Iniciales) más las entradas y
menos las salidas hasta la fecha. Solo se leen documentos del ambiente de
**producción**.

**Proyectado (desde mañana)**: lo que se espera cobrar o pagar.

| Qué | Cuenta como | Fecha |
|-----|-------------|-------|
| Cuentas por cobrar pendientes (facturas y saldos iniciales) | Entrada | Vencimiento |
| Cuentas por pagar pendientes (compras, liquidaciones, importaciones y saldos iniciales) | Salida | Vencimiento |
| Roles de pago programados y no pagados | Salida | Fecha de pago |
| Cheques posfechados recibidos / emitidos (también a empleados) y cobros o pagos registrados con fecha futura | Entrada / salida | Fecha del cheque o del documento |

Un cheque posfechado que ya se marcó cobrado en Conciliación Bancaria cuenta como
real en su Fecha Banco y deja de proyectarse.

### Tarjetas y pasarelas

El cobro con tarjeta, Payphone o Nuvei cuenta como entrada **el día del cobro**.
Por eso, cuando la procesadora deposita en el banco (Conciliación de Tarjetas), ese
depósito no se vuelve a contar: es el mismo dinero cambiando de cuenta. La
comisión de la procesadora solo aparece como salida si se registra como egreso.

### Diferencia con el Estado de Flujos de Efectivo

Este módulo es el flujo de **tesorería** (gestión diaria y proyección). El
**Estado de Flujos de Efectivo** formal para la Superintendencia de Compañías,
clasificado en actividades de operación, inversión y financiamiento, sale de la
contabilidad en **Estados Financieros**. Pueden diferir si hay movimientos
registrados solo con asientos manuales.

## Cómo se consulta

1. En la tarjeta de arriba elija el **Período**: 30 días atrás y adelante (por
   defecto), este mes, mes anterior, próximo mes, este trimestre, este año, año
   anterior, **Un año…** (aparece el selector de año) o **Un mes…** (año y mes).
   El período llena **Desde** y **Hasta**; si cambia esas fechas a mano, el
   período pasa a **Personalizado**. Al elegir un año completo, **Agrupar por**
   cambia a mes (puede volver a día o semana).
2. Elija **Agrupar por** (día, semana o mes) y **Movimiento**:
   - **Real y proyectado**: lo registrado hasta hoy y lo esperado desde mañana.
   - **Solo real**: únicamente lo que ya se movió en caja y bancos.
   - **Solo proyectado**: únicamente lo que se espera cobrar o pagar; el saldo
     parte del saldo de hoy.
3. Presione **Mostrar**: el informe se consulta solo entonces (al entrar al módulo la
   pantalla aparece vacía, sin consultar). **Limpiar** vuelve los filtros a sus
   valores por defecto y deja la pantalla vacía hasta el siguiente Mostrar.
4. En el pie de la tarjeta se ven el saldo inicial del período, el saldo de hoy,
   el total de entradas, el de salidas y el neto del rango. La tabla termina con
   una fila de **TOTALES** (entradas, salidas y neto; el saldo no se suma).
5. Desde la tabla se exporta a **PDF** o **Excel**.

Con la estrella junto a Período, Agrupar por y Movimiento, cada usuario deja su
valor favorito, que se carga al entrar. La tarjeta con los filtros queda fija
arriba al bajar por la página.

## Ver solo el movimiento del año

1. **Período**: *Este año* o *Un año…* y elija el año.
2. **Movimiento**: *Solo real* (si no quiere la proyección de los meses que faltan).
3. Presione **Mostrar**: sale una fila por mes con sus entradas, salidas y los
   totales del año.

Para que tampoco salga el saldo acumulado, un administrador lo quita con
**Personalizar** (ver más abajo).

## El gráfico

Va en una tarjeta que se abre y se cierra con su título o con la flecha de la
derecha; el sistema recuerda, por usuario, si la dejó abierta o cerrada.

- **Qué muestra**: *Saldo*, *Entradas y salidas* o *Neto por período*.
  *Automático* muestra el saldo si la empresa tiene visible la columna Saldo y,
  si no, entradas y salidas.
- **Tipo**: líneas, área, barras, pastel o dona. *Automático* usa área para el
  saldo y barras para lo demás. Pastel y dona comparan el total de entradas con
  el de salidas del rango.

Ambos selectores tienen estrella para dejar un favorito.

## El PDF

Sale con el mismo formato que los demás reportes: logo y nombre de la empresa,
caja **Filtros aplicados** (período, fechas, agrupación y movimiento), banda de
indicadores, la tabla con las columnas y la orientación que la empresa eligió en
**Personalizar**, y la fila de totales. Sin la columna Saldo en el PDF, los
indicadores no muestran los saldos. El gráfico no va en el PDF.

## Columnas de la tabla

| Columna | Qué muestra | Por defecto |
|---------|-------------|-------------|
| Período | Día, inicio de semana o mes | Siempre |
| Tipo | Real o Proyectado | Pantalla, Excel y PDF |
| Entradas | Dinero que entra en el período | Pantalla, Excel y PDF |
| Salidas | Dinero que sale en el período | Pantalla, Excel y PDF |
| Neto | Entradas menos salidas del período | Solo Excel |
| Saldo | Saldo acumulado al cierre del período | Pantalla, Excel y PDF |

## Mostrar el flujo sin el saldo acumulado

Si la empresa prefiere ver solo lo que entra y sale en cada período, sin el saldo
acumulado, un administrador (nivel 2 o 3) lo configura con el botón
**Personalizar** del encabezado, en **Toda la empresa** (cualquier usuario puede
hacerlo solo para sí mismo con **Solo para mí**):

1. Desmarque **Saldo** en Pantalla, Excel y/o PDF.
2. Si quiere ver el resultado de cada período, marque **Neto**.
3. Guarde. El cambio aplica a todos los usuarios de la empresa.

Sin la columna Saldo en pantalla, el gráfico automático cambia del saldo a las
**barras de entradas y salidas** y se ocultan los indicadores de saldo. Sin Saldo en el PDF, sus indicadores
no muestran los saldos. Detalle de la ventana en
[Personalizar un reporte](/documentacion/guias/personalizar-reportes).

## Permisos

- **Ver**: consultar el flujo y exportarlo.
- **Personalizar**: solo niveles 2 y 3.

## Para qué sirve de verdad

Para dos preguntas concretas: *¿alcanza para pagar lo que viene?* y *¿en qué se
está yendo el dinero?*. La parte proyectada permite anticipar un apuro de
liquidez antes de tenerlo encima.

## Errores frecuentes

- **El informe no cuadra con el banco**: revise si hay cobros o pagos sin
  registrar; el flujo solo ve lo que está en Ingresos, Egresos y Traspasos. Una
  comisión bancaria o un interés registrados solo con un asiento manual no
  aparecen: regístrelos como egreso o ingreso.
- **El saldo arranca mal**: falta cargar el saldo de alguna cuenta en Saldos
  Iniciales.
- **Un depósito de caja al banco no aparece**: es correcto; es un traspaso entre
  cuentas de efectivo y no es entrada ni salida.
- **No aparece un cheque de hoy**: si es posfechado, cuenta en la fecha del cheque
  (en la parte proyectada) o en su Fecha Banco cuando se marca cobrado.
- **No sale lo registrado en pruebas**: el flujo, como todo reporte, solo muestra
  documentos de producción.
- **La proyección no incluye una factura**: solo entran las que tienen saldo
  pendiente y fecha de vencimiento dentro del rango.
- **No aparece la columna Saldo**: un administrador la ocultó en Personalizar.

## Historial de cambios

- **1.4** (12-12-2026) — El botón **Personalizar** lo tiene ahora todo usuario: con *Solo para mí* oculta columnas para sí mismo (sin poder mostrar lo que la empresa ocultó); los administradores eligen además *Toda la empresa*. También se pueden **ocultar filtros** de la tarjeta (un filtro oculto deja de filtrar); ver la guía *Personalizar un reporte*.
- **1.3** (10-12-2026) — Lo real sale de **Ingresos y Egresos** (como Conciliación Bancaria), ya no de los asientos: no requiere cuenta contable, los traspasos entre cuentas de efectivo no cuentan, lo que no mueve dinero (anticipos aplicados, Otros) queda fuera y solo se lee producción (reglas NIC 7). El Excel sale como libro .xlsx con filtros, importes numéricos y fila de totales. La consulta es más rápida: los cheques posfechados salen de la misma consulta que lo real (antes se recorría la tesorería una vez por cada banco) y los dos saldos se calculan juntos. Al entrar al módulo ya no se consulta solo: los datos aparecen al pulsar Mostrar.
- **1.2** (10-12-2026) — Filtro **Período** (este mes, este año, un año, un mes…) y filtro **Movimiento** (solo real / solo proyectado) para ver, por ejemplo, solo el movimiento del año. Gráfico en tarjeta plegable con elección de datos y tipo (líneas, área, barras, pastel, dona). PDF con el formato común (logo, filtros, indicadores, totales). Fila de totales e indicador Neto.
- **1.1** (10-12-2026) — Nuevo diseño con tarjeta de control fija (filtros,
  indicadores y botones Limpiar / Mostrar). Botón **Personalizar**: columnas por
  empresa en pantalla, Excel y PDF y orientación del PDF; permite mostrar el
  flujo sin el saldo acumulado y agregar la columna Neto.
- **1.0** — Versión inicial.
