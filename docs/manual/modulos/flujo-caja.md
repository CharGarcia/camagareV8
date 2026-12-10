---
titulo: Flujo de caja
resumen: Entradas y salidas de dinero por día, semana o mes, con el saldo real hasta hoy y la proyección de lo que viene. Se puede mostrar sin el saldo acumulado.
categoria: Tesorería
ruta_modulo: modulos/flujo-caja
tipo: modulo
visibilidad: todos
etiquetas: flujo de caja, cash flow, entradas y salidas, liquidez, disponible, movimiento de dinero, tesoreria, proyeccion de caja, saldo proyectado, sin saldo, ocultar saldo, saldo acumulado, historial del saldo, personalizar flujo de caja
version: 1.1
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

1. En la tarjeta de arriba, elija **Desde**, **Hasta** y **Agrupar por** (día,
   semana o mes).
2. Presione **Mostrar**. **Limpiar** vuelve al rango por defecto (30 días atrás y
   30 días adelante) y lo muestra.
3. En el pie de la tarjeta se ven el saldo inicial del período, el saldo de hoy y
   el total de entradas y salidas del rango.
4. Debajo están el gráfico y la tabla por período; desde la tabla se exporta a
   **PDF** o **Excel**.

La tarjeta con los filtros queda fija arriba al bajar por la página.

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

Sin la columna Saldo en pantalla, el gráfico cambia de las líneas del saldo a
**barras de entradas y salidas** por período. Sin Saldo en el PDF, su encabezado
no muestra el saldo inicial. Detalle de la ventana en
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

- **1.1** (10-12-2026) — Nuevo diseño con tarjeta de control fija (filtros,
  indicadores y botones Limpiar / Mostrar). Botón **Personalizar**: columnas por
  empresa en pantalla, Excel y PDF y orientación del PDF; permite mostrar el
  flujo sin el saldo acumulado y agregar la columna Neto.
- **1.0** — Versión inicial.
