---
titulo: Ventana de filtros y filtros fijos en la barra del buscador
resumen: Cómo dejar siempre a la vista, junto al embudo de cualquier listado, los filtros que más usa, incluido Año / Mes / Día, y cómo ocultar el cuadro de búsqueda.
categoria: Primeros pasos
tipo: guia
visibilidad: todos
etiquetas: filtros fijos, fijar filtro, pin, chincheta, filtro siempre visible, filtro por anio, filtro por mes, filtro por dia, anio mes dia, periodo, filtrar por mes, filtrar por año, personalizar buscador, barra del buscador, quitar buscador, ocultar buscador, ocultar cuadro de busqueda, embudo, ventana de filtros, filtros que mas uso, restablecer buscador, secciones de filtros, pestañas de filtros, filtros amontonados, ventana de filtros ordenada, orden de los filtros
version: 1.1
orden: 37
estado: activo
---

## Qué son los filtros fijos

En cada listado del sistema, arriba de la tabla, está la **barra del buscador**:
el botón del **embudo**, el cuadro de búsqueda y los botones de columnas, PDF y
Excel. El embudo abre la ventana con todos los filtros del módulo.

Cada usuario puede **fijar** en esa barra los filtros que usa a diario, para
cambiarlos con un clic sin abrir la ventana. Por ejemplo, **Año / Mes / Día**
para pasar de un periodo a otro, o **Estado** y **Vendedor**.

La barra es **suya**: se guarda por usuario, por empresa y por módulo. Lo que
fije en Facturas de Venta no cambia la barra de Compras ni la de sus compañeros.
Mientras no fije nada, la barra se ve como siempre.

## Cómo está ordenada la ventana de filtros

Todos los listados ordenan su ventana de filtros con la misma regla, para que no
estén amontonados:

- **Más de 10 filtros**: una pestaña por sección. En los documentos (facturas,
  compras, retenciones, ingresos, órdenes…) el orden es:
  1. **Fecha**: los rangos de fecha, con *Año / Mes / Día*.
  2. **Estados**: estado, estado de pago, correo, novedad SRI, asiento contable,
     aprobación, prioridad…
  3. Las secciones propias del módulo: *Documento*, *Valores*, *Cliente*,
     *Proveedor*, *Vehículo*, *Empleado*…
  4. **Búsqueda por detalle**, donde exista.

  En los catálogos (clientes, proveedores, productos, empleados, vendedores…) no
  hay *Fecha* ni *Estados*: solo sus secciones, con **Registro** (fecha de
  registro y usuario) al final.
- **10 filtros o menos**: una sola página, con las secciones como subtítulos y las
  fechas primero.

Cada pestaña muestra cuántos filtros tiene activos. La ventana no cambia de tamaño
al pasar de una sección a otra, y cada fila de filtros queda completa.

## Cómo fijar un filtro

1. Pulse el **embudo**.
2. Elija una de estas dos formas:
   - Pulse el **pin** (📌) junto al nombre del filtro. Se pone azul cuando está
     fijado; púlselo otra vez para quitarlo.
   - Abra el menú **Barra del buscador**, en la cabecera de la ventana, y marque
     o desmarque lo que quiere ver. Están todos los filtros, ordenados por sección,
     y también el **Buscador de texto**.

El cambio se ve al instante en la barra y queda guardado; no hace falta pulsar
Aplicar.

## Año / Mes / Día

En los listados que tienen una fecha principal (emisión, registro, movimiento…),
debajo de ese rango de fechas aparecen **tres listas: Año, Mes y Día**. Sirven
para elegir un periodo sin escribir fechas:

| Elige | El listado muestra |
|-------|--------------------|
| Solo el año | Todo ese año |
| Año y mes | Ese mes completo |
| Año, mes y día | Solo ese día |

Si elige un mes sin año, se toma el año en curso; un día sin mes, el mes en curso.
Las listas y el rango de fechas se llenan uno al otro: al elegir *Marzo 2026* el
rango queda del 01-03-2026 al 31-03-2026, y si escribe en el rango un año, un mes
o un día completos, las listas lo muestran. Con otro rango quedan vacías.

Con el pin de esas listas (o con **Año / Mes / Día** en el menú *Barra del
buscador*) quedan fijas en la barra como tres listas pequeñas. Para quitar el
filtro, deje las tres vacías.

## Ocultar el cuadro de búsqueda

Si nunca escribe en el cuadro, desmarque **Buscador de texto** en el menú *Barra
del buscador*: la barra queda solo con el embudo y sus filtros fijos. Al ocultarlo
se borra lo que hubiera escrito. Sin el cuadro, los filtros que no están fijos se
ven solo en el número del embudo.

## Cómo se ven los filtros fijos

- Se aplican en cuanto cambia su valor, sin pulsar Aplicar.
- Cuando tienen un valor se pintan en **azul claro** y no se repiten como
  etiqueta dentro del cuadro de búsqueda.
- Si un filtro fijo tiene un valor que la barra no puede mostrar (por ejemplo, un
  rango de fechas que no es un año, un mes o un día completos), sigue apareciendo
  también como etiqueta.
- Los botones **PDF** y **Excel** exportan exactamente lo que se ve, con los
  filtros fijos incluidos.

## Volver a la barra original

En el menú **Barra del buscador**, pulse **Restablecer**: queda solo el cuadro de
búsqueda, como al principio.

## Preguntas frecuentes

**¿Otro usuario ve mis filtros fijos?** No. Cada usuario arma su propia barra.

**Fijé muchos filtros y la barra no cabe.** En pantallas angostas la barra pasa a
una segunda línea. Quite los que use menos con el pin o desde el menú.

**No aparece Año / Mes / Día.** Solo se muestra en los listados que tienen un
filtro de rango de fechas.

## Historial de cambios

- **1.1** — La ventana de filtros de todos los listados se ordena en secciones (Fecha, Estados, secciones del módulo, Búsqueda por detalle; Registro al final en los catálogos) con filas completas.
- **1.0** — Filtros fijos en la barra del buscador y Año / Mes / Día en todos los listados con buscador de filtros.
