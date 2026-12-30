---
titulo: Índices financieros
resumen: Indicadores de liquidez, endeudamiento, rentabilidad y actividad, comparados con otro período y con su explicación.
categoria: Reportes
ruta_modulo: modulos/indices-financieros
tipo: modulo
visibilidad: todos
etiquetas: indices financieros, indicadores, ratios, razones financieras, liquidez, razon corriente, prueba acida, capital de trabajo, solvencia, endeudamiento, apalancamiento, rentabilidad, margen, roa, roe, dias de cobro, dias de pago, rotacion de inventario, analisis financiero, comparar periodos, excel, pdf
version: 2.2
orden: 90
estado: activo
---

Los **índices financieros** resumen la salud de la empresa en pocos números. Cada índice
muestra su valor, cuánto cambió frente a otro período, si está bien o hay que vigilarlo, y qué
significa.

## Requisitos previos

- Tener la contabilidad al día: los índices valen lo que valga la contabilidad.
- Tener el **asiento de apertura** del año, igual que para Estados Financieros.
- Clasificar las cuentas de activo y pasivo en la pestaña **Clasificación de Cuentas**. Sin eso
  no se calcula bien la liquidez.

## Ver los índices de un período

1. Elija el **Año** y los meses (**Desde mes** y **Hasta mes**), o escriba las fechas.
2. En **Comparar con**, elija el mismo período del año anterior, el período anterior o no comparar.
3. Pulse **Mostrar**. Al entrar al módulo no se calcula nada hasta que lo pulse.

La parte inferior de la tarjeta dice cuántos índices están **bien**, **por vigilar** o **en alerta**.

Si el período aún no termina, los días y la comparación se toman **hasta hoy**. Así no se compara
un año a medias con uno completo.

## Cómo leer la tabla

| Columna | Qué muestra |
|---|---|
| **Índice** | El nombre y una frase que explica el resultado |
| **Actual** | El valor en el período elegido |
| **Anterior** | El valor en el período comparado |
| **Cambio** | La diferencia: en verde si mejora, en rojo si empeora. Los porcentajes van en puntos (pts) |
| **Estado** | Bien, Vigilar o Alerta. «Sin referencia» si no hay un valor que sirva para todos los negocios |

**Haga clic en un índice** para ver de dónde sale: la fórmula con las cifras usadas.

### Referencias del estado

| Índice | Bien | Vigilar | Alerta |
|---|---|---|---|
| Razón Corriente | De 1 a 2 | Más de 2 | Menos de 1 |
| Prueba Ácida | 1 o más | De 0.50 a menos de 1 | Menos de 0.50 |
| Capital de Trabajo | Positivo | — | Negativo |
| Endeudamiento Total | Hasta 40% | Más de 40% y hasta 60% | Más de 60% |
| Márgenes, ROA y ROE | — | — | Negativos (hay pérdida) |
| Apalancamiento y ROE | — | — | Si el patrimonio es negativo |

Son referencias generales. Lo normal cambia según el negocio: compare también con sus propios
períodos anteriores.

## Cómo se calculan

- **Activo, pasivo y patrimonio**: el saldo a la fecha final, contado desde el 1 de enero de ese año.
- **Ingresos, costos, gastos y utilidad**: solo lo del período elegido.
- **Por cobrar y por pagar**: el saldo a la fecha final.
- **Inventario**: el valor de las existencias a la fecha final.
- **Ventas**: facturas y recibos, menos notas de crédito. **Compras**: menos notas de crédito.
- **Días** de cobro, de pago y de inventario: usan los días reales del período, no 365.

El **Activo Fijo Neto**, disponible para índices personalizados, es siempre el valor actual.

## Clasificar las cuentas

En **Clasificación de Cuentas** elija si cada cuenta es corriente (menos de un año) o no corriente.
Si faltan cuentas con saldo, el tablero muestra un aviso con el botón **Clasificar**. Al volver al
tablero los índices se calculan de nuevo.

## Crear grupos e índices propios

- **Grupos Personalizados**: junte varias cuentas para usarlas en una fórmula.
- **Índices Personalizados**: cree un índice con un numerador y, si hace falta, un denominador.
  Puede usar grupos, datos del sistema (incluidos los **Días del Período**) o un valor fijo.
- Los índices estándar no se editan, pero se pueden desactivar.

## Descargar en PDF o Excel

Los botones están arriba a la derecha. Los dos salen con las fechas y la comparación elegidas, y
con la explicación y la fórmula de cada índice. El PDF incluye los espacios para las firmas.

## Permisos

- **Ver**: consultar y descargar.
- **Crear**: grupos e índices personalizados.
- **Modificar**: clasificar cuentas, editar y activar o desactivar índices.
- **Eliminar**: grupos e índices personalizados.

## Errores frecuentes

- **Sale N/D**: no se puede calcular porque un dato es 0. La frase del índice dice cuál.
- **La liquidez sale en N/D o muy baja**: faltan cuentas por clasificar.
- **Activo o patrimonio muy bajos**: falta el asiento de apertura del año.
- **El patrimonio es negativo**: el apalancamiento y el ROE no se calculan, porque el resultado engañaría.
- **Un PDF anterior tiene otros valores**: la versión 2.0 corrigió los cálculos. Genere el PDF de nuevo.
- **No coinciden con los del contador**: revise el período y la clasificación de las cuentas.

## Historial de cambios

- **2.2** — Nuevo diseño de las pestañas, igual en todo el sistema.
- **2.1** (23-12-2026) — Los índices se calculan solo al pulsar **Mostrar**, no al entrar al módulo.
- **2.0** (23-12-2026) — Nueva pantalla con filtro por meses, comparación, estados, explicación y
  fórmula de cada índice, y descarga en Excel. **Cambian algunos valores**: los saldos de balance ya
  no se limitan al rango de fechas, los días usan el período real, el inventario se toma a la fecha
  final y las ventas restan las notas de crédito.
- **1.0** — Versión inicial.
