---
titulo: Décimo cuarto
resumen: Declaración del décimo cuarto sueldo por región, su cálculo, archivo y pago.
categoria: Nómina
ruta_modulo: modulos/decimo-cuarto
tipo: modulo
visibilidad: todos
etiquetas: decimo cuarto, bono escolar, recalcular, volver a calcular, actualizar al abrir, recalculo automatico, declaracion, ministerio de trabajo, region, sierra, costa, acumulado, filtros, buscar declaracion, ordenar, columnas, exportar pdf, exportar excel
version: 1.2
orden: 60
estado: activo
---

Este módulo prepara la declaración del **décimo cuarto sueldo**. Funciona igual
que el décimo tercero, con una diferencia importante: **depende de la región**.

## La región manda

El periodo del décimo cuarto no es el mismo en todo el país, así que la
declaración se hace por **región**. Elegirla mal cambia el periodo de cálculo y
las fechas de pago, así que es lo primero a verificar.

## El recorrido

1. **Cree la declaración** indicando el año y la **región**.
2. **Calcule** los valores de cada empleado.
3. **Revise** el detalle.
4. **Exporte** el archivo para el Ministerio.
5. **Pague**: los pagos se registran como egresos.

No se puede exportar sin haber calculado antes.

## El listado de declaraciones

- **Buscar**: escriba en el buscador para filtrar por cualquier columna (año, región, fecha límite, empleados, total o estado).
- **Filtros**: el botón del embudo abre una ventana con todos los filtros: año, región, estado, rango de empleados, rango de total, fecha límite y fecha de registro. Los filtros activos quedan a la vista como etiquetas y se quitan con un clic.
- **Ordenar**: clic en el encabezado de una columna. Con **Shift + clic** se encadenan hasta tres columnas.
- **Columnas**: el botón de columnas permite ocultar o mostrar las que quiera; se recuerda por usuario.
- **PDF y Excel**: descargan el listado con la búsqueda, los filtros y el orden que tenga en pantalla.
- El ícono de hoja de cálculo al final de cada fila descarga el **archivo CSV para el Ministerio** de esa declaración; no es lo mismo que el Excel del listado.

## Tipos de pago

| Código | Significado |
|--------|-------------|
| P | Pagado |
| A | Acumulado |
| RP | Reingreso pagado |
| RA | Reingreso acumulado |

## Volver a calcular una declaración

**Al abrir una declaración ya generada, el sistema la vuelve a calcular sola**
(mismo año y misma región) antes de mostrarla, así refleja los cambios recientes
en empleados y períodos sin pulsar nada. Esto solo ocurre si el usuario tiene
permiso de **Crear**; si no lo tiene, ve la declaración tal como quedó guardada.
Si la actualización automática falla, se avisa en el *Resumen* y se muestra lo
último guardado.

También se puede usar el botón **Calcular** del listado con el mismo año y región:
actualiza la declaración existente, no crea otra.

- Se recalculan los días y el valor de cada empleado **sin pago registrado**.
- Se conservan el tipo de pago, la discapacidad, la fecha de jubilación, la retención y los nombres editados en la grilla.
- Los empleados **con pago registrado** (egreso) no se tocan.

Lo que sí queda bloqueado con pagos es **anular** la declaración: primero hay que
anular los egresos.

## Errores frecuentes

- **"La región no es válida"**: elija una de las regiones admitidas.
- **"No se puede anular: ya hay pagos (Egresos) registrados"**: anule primero
  los egresos.
- **"Calcule la declaración antes de exportar el archivo"**: falta calcular.
- **Los valores no cuadran con lo esperado**: verifique que la región elegida sea
  la correcta, porque define el periodo de cálculo.

## Historial de cambios

- **1.2** — Se documenta que al abrir una declaración ya generada se vuelve a calcular sola (ahora solo para usuarios con permiso de Crear; los demás ven lo guardado sin aviso de error). Se corrige la explicación: con pagos registrados se recalcula a los empleados sin pago; lo que se bloquea es anular.
- **1.1** — El listado estrena buscador con ventana de filtros, orden por columnas (hasta tres con Shift + clic), columnas configurables, las columnas Período y Registrado, y descarga en PDF y Excel.
- **1.0** — Versión inicial.
