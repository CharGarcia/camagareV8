---
titulo: Décimo tercero
resumen: Declaración del décimo tercer sueldo, su cálculo, el archivo para el Ministerio y su pago.
categoria: Nómina
ruta_modulo: modulos/decimo-tercero
tipo: modulo
visibilidad: todos
etiquetas: decimo tercero, decimo, bono navideno, declaracion, ministerio de trabajo, acumulado, mensualizado, base de calculo, solo lo que aporta iess, todos los ingresos, aporta iess, total ganado, recalcular, volver a calcular, actualizar al abrir, recalculo automatico, decimo bajo, decimo incompleto, roles migrados, sistema anterior, roles anulados, fuera del sistema, ingresos fuera del sistema, ingresos anteriores, empleado migrado, empleado nuevo en el sistema, meses sin rol, meses con rol, faltan roles, periodo completo
version: 1.6
orden: 50
estado: activo
---

Este módulo prepara la declaración del **décimo tercer sueldo**: calcula lo que
corresponde a cada empleado, genera el archivo para el Ministerio y permite
registrar su pago.

## El recorrido

1. **Cree la declaración** del año.
2. **Calcule**: el sistema determina el valor de cada empleado según la base de cálculo elegida.
3. **Revise** los valores empleado por empleado, sobre todo los que tengan el aviso de *Meses con rol*.
4. **Revise en PDF** (opcional): descargue el **PDF borrador** para revisarlo o hacerlo aprobar.
5. **Exporte** el archivo para el Ministerio.
6. **Pague**: los pagos se registran como egresos.

El orden importa: **no se puede exportar sin haber calculado antes**.

## El listado de declaraciones

- **Buscar**: escriba en el buscador para filtrar por cualquier columna (año, base, fecha límite, empleados, total o estado).
- **Filtros**: el botón del embudo abre una ventana con todos los filtros: año, base de cálculo, estado, rango de empleados, rango de total, fecha límite y fecha de registro. Los filtros activos quedan a la vista como etiquetas y se quitan con un clic.
- **Ordenar**: clic en el encabezado de una columna. Con **Shift + clic** se encadenan hasta tres columnas.
- **Columnas**: el botón de columnas permite ocultar o mostrar las que quiera; se recuerda por usuario.
- **PDF y Excel**: descargan el listado con la búsqueda, los filtros y el orden que tenga en pantalla.
- El ícono de hoja de cálculo al final de cada fila descarga el **archivo CSV para el Ministerio** de esa declaración; no es lo mismo que el Excel del listado.
- El ícono rojo de PDF al final de cada fila descarga el **PDF borrador** de esa declaración (ver abajo).

## Cómo se calcula el valor

El décimo de cada empleado es su **total ganado** en el período dividido para 12.
El período va del 1 de diciembre del año anterior al 30 de noviembre.

**Total ganado = Ganado en roles + Fuera del sistema**

| Columna de la grilla | Qué es |
|----------------------|--------|
| Días | Días laborados en el período, según las fechas de ingreso y salida de la ficha del empleado (máximo 360) |
| Meses con rol | Cuántos meses del período tienen rol mensual en el sistema, frente a los meses laborados |
| Ganado en roles | Lo que suman los roles mensuales del sistema, según la base de cálculo |
| Fuera del sistema | Lo que el empleado ganó en los meses que no tienen rol en el sistema. Lo escribe usted |
| Total Ganado | La suma de las dos anteriores. Es lo que va al archivo del Ministerio |
| Valor | Total ganado ÷ 12. Es cero si el empleado cobra el décimo mensualizado |

## Empleados que ya trabajaban antes de usar el sistema

Un empleado que se cargó o migró al sistema a mitad del período tiene sus días
completos, pero el sistema solo conoce los roles que se generaron aquí. Sin
corregirlo, su décimo sale menor: por ejemplo, con tres roles en el sistema
saldría tres sueldos divididos para 12.

Cómo se reconoce y se corrige:

1. Abra la declaración y vaya a la pestaña **Detalle**.
2. Arriba de la tabla aparece un aviso con cuántos empleados tienen menos meses de rol que meses laborados. En la columna **Meses con rol** esos empleados salen resaltados, por ejemplo *3 de 12*.
3. En **Fuera del sistema** escriba el total que ese empleado ganó en los meses que faltan, con el mismo criterio de la base de cálculo elegida (si la base es *Solo lo que aporta IESS*, solo lo que aportó).
4. Al salir del campo se guarda: el total ganado, el valor del empleado y el total de la declaración se actualizan solos.

### El valor sugerido (la varita)

Para no calcularlo a mano, el sistema propone el valor a cada empleado al que le faltan meses de rol:

**Sugerido = sueldo base × meses sin rol**

Los meses sin rol se cuentan en días: días laborados menos 30 por cada mes con rol, y el resultado por el sueldo base ÷ 30. Con 330 días laborados y 3 meses con rol son 240 días, es decir 8 sueldos. Lo ganado en los roles que sí están en el sistema (horas extra, comisiones) no se toca.

- Junto a la casilla aparece una **varita**. Al pasar el ratón muestra el cálculo; con un clic el valor queda puesto y guardado.
- Usa el **sueldo base actual** de la ficha del empleado. Si el sueldo era otro en los meses que faltan, o en esos meses hubo horas extra o comisiones, corrija el valor a mano.
- No aparece en quien tiene todos sus meses con rol.

**Con la base *Solo lo que aporta IESS* el sistema lo pone solo.** Al calcular, a cada empleado con meses faltantes se le aplica el valor sugerido, y la casilla muestra un ícono de procesador para distinguirlo. Ese valor automático se vuelve a calcular cada vez que recalcula la declaración, así que si luego carga los roles que faltaban no se cuenta dos veces. Si usted escribe otro valor (incluso cero), queda el suyo.

Lo que conviene saber:

- El valor de **Fuera del sistema** que usted escribe o acepta con la varita se **conserva al volver a calcular**. El que pone el sistema con la base *Solo lo que aporta IESS* se recalcula.
- Solo corrige esta declaración. El año siguiente el empleado ya tendrá sus doce roles y no hará falta.
- No sume ahí meses que sí tienen rol en el sistema: se contarían dos veces.
- Si la empresa viene del sistema anterior, la alternativa es migrar sus roles de pago; en ese caso los meses aparecen como roles y no hay que escribir nada.
- El aviso no aparece en las declaraciones calculadas antes del 02-12-2026 hasta que se vuelvan a calcular.

## Base de cálculo: todos los ingresos o solo lo que aporta al IESS

Al calcular se elige qué parte de lo percibido suma el **ganado en roles** de
cada empleado.

| Base | Qué suma |
|------|----------|
| **Solo lo que aporta IESS** (la opción por defecto) | Los ingresos del rol que aportan al IESS: el sueldo siempre; horas extra, vacaciones, rubros fijos y otros ingresos cuando van marcados como que aportan |
| **Todos los ingresos** | Todos los ingresos del rol, aporten o no al IESS |

En las dos bases:

- Se suman los **roles mensuales** del período. Las quincenas y semanas no suman aparte, porque ya están dentro del rol mensual.
- **No suman** los fondos de reserva ni los décimos que el empleado cobra mensualizados.
- **No suman los roles anulados.**
- Los roles **traídos del sistema anterior** cuentan igual que los generados aquí: su sueldo aporta al IESS.

## Volver a calcular una declaración

**Al abrir una declaración ya generada, el sistema la vuelve a calcular sola** (mismo
año y misma base) antes de mostrarla, así refleja los roles nuevos o corregidos
sin pulsar nada. Esto solo ocurre si el usuario tiene permiso de **Crear**; si no lo
tiene, ve la declaración tal como quedó guardada. Si la actualización automática
falla, se avisa en el encabezado de la ventana y se muestra lo último guardado.

También se puede usar el botón **Calcular** del listado: calcular de nuevo el mismo
año **actualiza** la declaración existente; no crea
otra. Se puede cambiar la base de cálculo.

- Se recalculan los días, los meses con rol, lo ganado en roles y el valor de cada empleado **sin pago registrado**.
- Se conservan **Fuera del sistema** (el escrito a mano o aceptado con la varita), el tipo de pago, la discapacidad, la retención y los nombres editados en la grilla.
- Los empleados **con pago registrado** (egreso) no se tocan. Si su valor tendría que cambiar, la diferencia se resuelve aparte.

Lo que sí queda bloqueado con pagos es **anular** la declaración: primero hay que
anular los egresos.

## PDF borrador para revisar antes del Ministerio

Antes de subir el archivo al Sistema de Salarios en Línea del Ministerio del Trabajo
conviene revisar los valores en papel o pasarlos a quien aprueba. Para eso está el
**PDF borrador**:

- Se descarga con el ícono rojo de PDF al final de cada fila del listado, o, dentro de la declaración, con el botón rojo de PDF de la barra de arriba (junto a **CSV Ministerio**). Desde la declaración pregunta si quiere imprimirlo, descargarlo o verlo.
- Tiene el mismo formato que los demás reportes del sistema: el logo y el nombre de la empresa con su RUC, una banda roja de BORRADOR y, en recuadros, el período, la base de cálculo, la fecha límite de pago y una fila por empleado con lo mismo que va al archivo del Ministerio, más el **valor del décimo**, la **retención** y el **neto a pagar**, con totales al pie.
- Abajo tiene espacios para firmar *Elaborado por*, *Revisado por* y *Aprobado por*.
- Cada página dice **BORRADOR**: no reemplaza el formulario del Ministerio, que se saca después desde su portal con el archivo CSV.
- Se puede descargar aunque la declaración todavía no esté calculada (saldrá sin empleados) y cuantas veces haga falta: muestra siempre lo que está guardado en ese momento.

## Tipos de pago

Cada empleado se marca con el tipo que le corresponde:

| Código | Significado |
|--------|-------------|
| P | Pago directo |
| A | Acreditación en cuenta |
| RP | Retención, pago directo |
| RA | Retención, acreditación en cuenta |

Cualquier otro valor se rechaza.

## Lo pagado no se recalcula

Lo que ya se pagó queda fijo: al volver a calcular, los empleados con pago
registrado conservan su valor (ver *Volver a calcular una declaración*).

Es deliberado. Recalcularlos cambiaría valores que ya se pagaron y dejaría los
egresos apuntando a cifras que dejaron de existir. Si de verdad hay que corregir
a uno de ellos, primero se anula su pago y luego se vuelve a calcular.

Sí se puede escribir **Fuera del sistema** en un empleado ya pagado: su valor
sube y la diferencia queda como saldo pendiente para pagarla en Egresos.

## Permisos

- **Ver**: abrir las declaraciones y exportar el archivo.
- **Crear**: calcular o volver a calcular (también la actualización automática al abrir una declaración).
- **Modificar**: editar la grilla de empleados, incluido *Fuera del sistema*.
- **Eliminar**: anular la declaración.

Cada cambio de *Fuera del sistema* queda en el registro de auditoría con el valor anterior y el nuevo.

## Errores frecuentes

- **El décimo de un empleado sale mucho menor de lo esperado**: revise su columna *Meses con rol*. Si le faltan meses, complete **Fuera del sistema** (ver *Empleados que ya trabajaban antes de usar el sistema*).
- **"No se puede anular: ya hay pagos (Egresos) registrados sobre esta declaración"**: anule primero los egresos.
- **"Calcule la declaración antes de exportar el archivo"**: falta el paso 2.
- **"El tipo de pago no es válido"**: use P, A, RP o RA.
- **"Los ingresos fuera del sistema deben ser un valor igual o mayor a cero"**: escriba un valor positivo, o cero para quitarlo.
- **Un empleado no aparece**: compruebe que esté activo y con su fecha de ingreso registrada.
- **El décimo sale bajo en los meses traídos del sistema anterior** (base *Solo lo que aporta IESS*): los roles migrados antes guardaban el sueldo como si no aportara al IESS, así que no se sumaba. Lo corrige el superadministrador; después hay que volver a calcular la declaración. Los empleados ya pagados no se recalculan: su diferencia se paga aparte.
- **El décimo bajó al volver a calcular**: los roles anulados ya no suman al total ganado.
- **Ya no puedo escribir el Total Ganado**: ahora se arma solo. Lo que antes se corregía ahí se escribe en *Fuera del sistema*.

## Historial de cambios

- **1.6** — La ventana de la declaración tiene una sola pestaña, **Detalle**, con la tabla de empleados; el resumen (año, base, período, fecha límite, empleados, total y pagado) queda fijo arriba como encabezado y, al bajar por la lista de empleados, solo se desplaza la tabla.
- **1.5** — Nuevo **PDF borrador** de la declaración, para revisar los valores (y firmarlos) antes de subir el archivo al Ministerio del Trabajo.

- **1.4** — Al abrir una declaración ya generada se vuelve a calcular automáticamente (mismo año y base), como en Décimo cuarto: ya no hace falta pulsar *Calcular* para ver los cambios de los roles. Solo para usuarios con permiso de Crear; conserva lo editado a mano y no toca a los empleados con pago.
- **1.3** — **Fuera del sistema** ahora trae un valor sugerido (sueldo base × meses sin rol) que se toma con un clic. Con la base *Solo lo que aporta IESS* el sistema lo aplica solo a quien le faltan meses de rol y lo vuelve a calcular en cada recálculo.
- **1.2** — Nueva columna **Fuera del sistema** para los empleados que ya trabajaban antes de usar el sistema: se suma a lo ganado en roles y se conserva al volver a calcular. Nueva columna **Meses con rol** y aviso de los empleados a los que les faltan meses. El Total Ganado deja de escribirse a mano. Al cambiar un valor se actualiza también el total de la declaración. El listado estrena buscador con ventana de filtros, orden por columnas, columnas configurables, las columnas Período y Registrado, y descarga en PDF y Excel.
- **1.1** — Se explican las dos bases de cálculo y qué suma cada una. El sueldo de los roles traídos del sistema anterior cuenta para la base *Solo lo que aporta IESS*, como en los roles generados aquí, y los roles anulados dejan de sumar al total ganado. Se corrige la explicación de volver a calcular: con pagos registrados se recalcula a los empleados sin pago (antes decía que no se podía recalcular).
- **1.0** — Versión inicial.
