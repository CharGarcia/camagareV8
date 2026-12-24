---
titulo: Pronósticos
resumen: Estima cuánto se venderá este mes y los próximos, y muestra qué meses del año son fuertes o débiles.
categoria: Reportes
ruta_modulo: modulos/pronosticos
tipo: modulo
visibilidad: todos
etiquetas: pronostico, pronosticos, proyeccion de ventas, prediccion, estimar ventas, cuanto voy a vender, cierre del mes, cierre estimado, ventas futuras, proximos meses, tendencia, temporada, temporadas, meses fuertes, meses debiles, temporada alta, temporada baja, estacionalidad, ganancia estimada, margen, utilidad futura, presupuesto de ventas, meta de ventas, precision del pronostico
version: 1.0
orden: 16
estado: activo
---

**Pronósticos** usa las ventas pasadas de la empresa para estimar las que vienen.
Responde a dos preguntas: *¿cuánto voy a vender?* y *¿en qué meses vendo más o
menos?* Es de solo consulta: no guarda ni cambia ningún documento.

## Qué es y para qué sirve

Tiene dos pestañas:

- **Ventas**: cómo cerraría el mes en curso, cuánto se vendería en los próximos
  meses y qué tan confiable es esa estimación.
- **Temporadas**: qué meses del año suelen ser fuertes o débiles.

Un pronóstico es una estimación, no una promesa. No sabe de una promoción que
usted prepara, de un cliente grande que se va ni de un feriado nuevo.

## Requisitos previos

Lo que se puede mostrar depende de cuántos **meses cerrados** de ventas hay (el
mes en curso no cuenta, porque está incompleto):

| Historial | Qué se obtiene |
|-----------|----------------|
| Menos de 6 meses | Sin pronóstico; se indica cuántos meses faltan |
| De 6 a 11 meses | Hasta 3 meses hacia adelante |
| De 12 a 23 meses | Hasta 6 meses, con la tendencia del negocio |
| 24 meses o más | Hasta 12 meses, con las temporadas del año |

## Cómo se usa

1. Entre a **Reportes → Pronósticos**. Se carga solo, con toda la empresa.
2. Elija cuántos meses pronosticar y, si quiere, un vendedor o una categoría.
3. Presione **Mostrar**.
4. Use **PDF** o **Excel** en la barra de la tabla para llevárselo.

## Filtros

| Filtro | Qué hace |
|--------|----------|
| Pronosticar | 3, 6 o 12 meses. Si el historial no alcanza, se muestran menos y se avisa |
| Documentos | Facturas y recibos menos notas de crédito (por defecto), solo facturas menos notas de crédito, o solo recibos |
| Establecimientos | Solo en la matriz: suma todos los establecimientos del mismo RUC a los que tiene acceso |
| Vendedor | Pronostica solo las ventas de un vendedor |
| Categoría | Pronostica solo los productos de una categoría |

Cuanto más se filtra, menos ventas quedan para calcular y menos precisa es la
estimación.

## Pestaña Ventas

- **Cierre estimado del mes**: lo ya vendido más lo que falta. Toma en cuenta la
  costumbre del negocio: si suele facturar casi todo a fin de mes, llevar poco el
  día 20 no se toma como una caída.
- **Gráfico**: línea continua, ventas reales; línea entrecortada, pronóstico; la
  franja es el **rango probable**.
- **Mínimo y Máximo**: los límites del rango. La venta real debería caer dentro
  en alrededor de 8 de cada 10 casos. Si la franja es ancha, sus ventas varían
  mucho de un mes a otro.
- **¿Qué tan bien habría acertado?**: el sistema pronostica meses que ya pasaron,
  usando solo lo que se sabía entonces, y los compara con la venta real. El
  **desvío promedio** resume esa prueba:

| Desvío promedio | Cómo leerlo |
|-----------------|-------------|
| Hasta 10 % | Precisión muy buena |
| De 10 % a 20 % | Precisión buena |
| De 20 % a 35 % | Regular: use el rango, no el valor exacto |
| Más de 35 % | Baja: tómelo solo como referencia |

## Ganancia estimada

Aplica al pronóstico el margen de los últimos 12 meses cerrados. Solo se muestra
si **al menos el 80 % de lo vendido tiene costo**; con menos, la ganancia saldría
más alta de lo que es. En ese caso se indica qué porcentaje tiene costo y cuáles
son los productos más vendidos a los que les falta.

El costo es el mismo que usa la **Rentabilidad** del Reporte de Ventas. No se
descuentan sueldos, arriendo ni otros gastos.

## Pestaña Temporadas

Una fila por mes y una columna por año. Azul es más de lo normal y rojo, menos.
«Normal» es el promedio de los 12 meses de alrededor, así que el crecimiento del
negocio no se confunde con una temporada.

- **Contra un mes normal**: cuánto más o menos se vende en ese mes.
- **Se repite**: en cuántos de los años ocurrió hacia ese mismo lado.
- **Lectura**: *Mes fuerte* o *Mes débil* solo si se aparta al menos un 10 % y se
  repite en al menos 2 de cada 3 años.

Con menos de 24 meses se ve el mapa, pero la lectura dice *Falta historial*: con
un solo año no se sabe si fue temporada o casualidad.

## Permisos

- Necesita el permiso de **Ver** del submódulo.
- Con **acceso total** se pronostica sobre las ventas de toda la empresa. Sin él,
  solo sobre las del vendedor vinculado al usuario (o las que él registró).
- El administrador puede ocultar a un usuario de nivel 1 las pestañas **Ventas**
  y **Temporadas**, y por separado la **Ganancia estimada**, en *Permisos por
  módulo*, tarjeta **Pestañas que puede ver**. Quien tiene oculta la
  *Rentabilidad* del Reporte de Ventas tampoco ve la ganancia aquí.
- También puede limitar los vendedores en **Vendedores que puede ver**.

## Reglas de negocio

- Los valores son **sin IVA** y solo de documentos de **producción**; las notas
  de crédito restan. Coinciden con los del *Reporte de Ventas*.
- Se usan hasta 48 meses. Un mes sin ventas cuenta como cero.
- Si hubo más de 6 meses seguidos sin vender, se usa solo lo posterior.
- Si la primera venta fue después del día 7, ese primer mes no se cuenta, porque
  está a medias.
- Se prueban varios métodos (promedios, tendencia y tendencia con temporadas) y
  se usa el que menos se equivocó con las ventas de su empresa. Su nombre aparece
  sobre la tabla.
- El pronóstico cambia al registrar o anular ventas, porque se calcula en el
  momento.

## Integraciones con otros módulos

Lee las ventas y los costos del *Reporte de Ventas* (facturas, recibos, notas de
crédito e inventario). No genera asientos ni movimientos.

## Errores frecuentes

- **«Todavía no hay historial suficiente para pronosticar»**: hay menos de 6 meses
  cerrados con esos filtros. Quite el vendedor o la categoría, o espere.
- **«No hay ventas en los últimos 3 meses cerrados»** o **«Las ventas son muy
  salteadas»**: no hay en qué apoyar una estimación seria.
- **Pedí 12 meses y salen 3 o 6**: es lo que permite el historial.
- **No aparece la ganancia**: falta costo en los productos (el aviso dice en
  cuáles) o el administrador la tiene oculta para usted.

## Historial de cambios

- **1.0** (24-12-2026) — Versión inicial: pestañas Ventas y Temporadas.
