---
titulo: Flujo de caja
resumen: Entradas y salidas de dinero por día, semana o mes, con el saldo real hasta hoy y la proyección de lo que viene. Se puede mostrar sin el saldo acumulado.
categoria: Tesorería
ruta_modulo: modulos/flujo-caja
tipo: modulo
visibilidad: todos
etiquetas: flujo de caja, cash flow, entradas y salidas, liquidez, disponible, movimiento de dinero, tesoreria, proyeccion de caja, saldo proyectado, sin saldo, ocultar saldo, saldo acumulado, historial del saldo, personalizar flujo de caja, flujo del año, movimiento del año, flujo anual, flujo por mes, solo real, solo proyectado, grafico del flujo, ocultar grafico, tipo de grafico
version: 1.2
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

- Cuentas de efectivo y banco configuradas con su cuenta contable en
  **Configuración Contable → Formas de Cobro/Pago**. Sin eso, el módulo muestra un
  aviso y no puede calcular el flujo.

## De dónde salen las cifras

- **Real (hasta hoy)**: los movimientos de las cuentas de caja y banco, tal como
  los ve la Conciliación Bancaria, sumando todas las cuentas.
- **Proyectado (desde mañana)**: lo que se espera cobrar o pagar según su fecha de
  vencimiento: cuentas por cobrar y por pagar pendientes (también los saldos
  iniciales), roles de pago programados y cheques posfechados recibidos y emitidos.

Los traspasos entre formas de pago no alteran el total: el dinero solo cambia de
sitio.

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
3. Presione **Mostrar**. **Limpiar** vuelve a los valores por defecto y lo muestra.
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
**Personalizar** del encabezado:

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
  registrar; el flujo solo ve lo que está en el sistema.
- **La proyección no incluye una factura**: solo entran las que tienen saldo
  pendiente y fecha de vencimiento dentro del rango.
- **No aparece la columna Saldo**: un administrador la ocultó en Personalizar.

## Historial de cambios

- **1.2** (10-12-2026) — Filtro **Período** (este mes, este año, un año, un mes…) y filtro **Movimiento** (solo real / solo proyectado) para ver, por ejemplo, solo el movimiento del año. Gráfico en tarjeta plegable con elección de datos y tipo (líneas, área, barras, pastel, dona). PDF con el formato común (logo, filtros, indicadores, totales). Fila de totales e indicador Neto.
- **1.1** (10-12-2026) — Nuevo diseño con tarjeta de control fija (filtros,
  indicadores y botones Limpiar / Mostrar). Botón **Personalizar**: columnas por
  empresa en pantalla, Excel y PDF y orientación del PDF; permite mostrar el
  flujo sin el saldo acumulado y agregar la columna Neto.
- **1.0** — Versión inicial.
