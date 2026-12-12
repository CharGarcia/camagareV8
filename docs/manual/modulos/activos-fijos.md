---
titulo: Activos fijos
resumen: Registro de los bienes de la empresa y su depreciación mensual.
categoria: Contabilidad
ruta_modulo: modulos/activos-fijos
tipo: modulo
visibilidad: todos
etiquetas: activos fijos, comprobar con contabilidad, cuadre de activos fijos, depreciacion no cuadra, activo, depreciacion, bienes, maquinaria, vehiculos, muebles, vida util, linea recta, buscar activo, filtrar activos, filtros, embudo, filtro por categoria, filtro por año, filtro por mes, valor en libros
version: 1.5
orden: 60
estado: activo
---

El módulo de **Activos fijos** registra los bienes de la empresa —vehículos,
maquinaria, muebles, equipos— y calcula su **depreciación** mes a mes.

## Dar de alta un activo

Hay dos caminos:

- **Desde una compra**: se toma el bien de una factura de compra ya registrada,
  con su valor.
- **Manual**: se captura directamente, para bienes que ya existían antes de usar
  el sistema.

En ambos casos hay que elegir la **categoría** del activo, que debe existir y
estar **activa**.

## Buscar y filtrar activos

El cuadro de búsqueda encuentra lo que escriba en cualquier columna del listado:
código, nombre, categoría, proveedor, fecha de adquisición (como se ve en pantalla,
por ejemplo *15-03-2026*), valores y cuentas contables.

El **embudo** junto al cuadro abre la ventana de filtros, ordenada en secciones:

| Sección | Filtros |
|---|---|
| Fecha | Fecha de adquisición (con atajos como *Este mes* o *Este año*) y Año / Mes / Día |
| Activo | Estado (activo o depreciado total), código, nombre, categoría y origen (compra o manual) |
| Valores | Valor de adquisición, valor en libros y depreciación acumulada (desde / hasta) |
| Proveedor y registro | Proveedor y usuario que registró el activo |

Los filtros que use a diario se pueden **fijar** en la barra del buscador con la
chincheta de cada uno; ver [Filtros fijos en la barra del buscador](../guias/filtros-fijos-buscador.md).
Los archivos PDF y Excel salen con los mismos filtros que tenga aplicados.

## Las cuentas contables van en el activo

Las tres cuentas contables (activo, depreciación acumulada y gasto por
depreciación) se configuran **en cada activo**, no en su categoría. La categoría
agrupa y propone; el activo manda.

Es la parte que más confusión genera: si la depreciación va a una cuenta que no
esperaba, revise las cuentas del activo concreto, no las de la categoría.

## Depreciación

Se calcula por **línea recta** y se ejecuta **en lote, una vez al mes**,
generando un único asiento consolidado en lugar de un asiento por bien. Así la
contabilidad no se llena de cientos de movimientos mensuales.

## Datos obligatorios

| Campo | Regla |
|-------|-------|
| Categoría | Obligatoria, debe existir y estar activa |
| Nombre / descripción | Obligatorio |

## Qué pasa al eliminar un activo

Un activo con **depreciaciones ya contabilizadas no se puede eliminar** — eso no
cambió.

Si todavía no depreció, sí se elimina, y al hacerlo se **anula también su asiento
de alta**. Antes ese asiento sobrevivía al activo y seguía sumando en el Balance.
El asiento no se borra: queda en estado **anulado**, así que el rastro se conserva.

Si la fecha de alta cae en un **período contable cerrado**, la eliminación se
rechaza. Reabra el período si realmente necesita eliminarlo.

## Comprobar con la contabilidad

El botón **Comprobar con Contabilidad** (en la cabecera de la tabla, junto a PDF y
Excel) ofrece dos comparaciones. No modifican nada:

- **Costo de los activos**: el valor de adquisición de cada activo, a su fecha de
  adquisición, contra la **cuenta del activo**. El alta manual se cruza con su
  propio asiento; el activo que viene de una compra, con el asiento de esa compra
  (si ese asiento no usó la cuenta del activo, sale como *Asiento sin cuenta del
  activo*).
- **Depreciación acumulada**: lo depreciado en cada lote mensual, al último día de
  su mes, contra la **cuenta de depreciación acumulada**. La depreciación anterior
  al sistema (activos que ya venían depreciados) solo está en contabilidad y
  aparece en el saldo inicial.

Solo lo ve quien tiene acceso a **Estados financieros**. Las dos comparaciones
también están en el *Cuadre con Módulos* de Estados financieros. Cómo leer la
pantalla: [Comprobar un módulo con la contabilidad](../conceptos/comprobacion-con-contabilidad.md).

## Errores frecuentes

- **"La categoría seleccionada está inactiva"**: actívela o elija otra.
- **La depreciación va a la cuenta equivocada**: revise las cuentas del activo,
  no las de la categoría.
- **Un activo no deprecia**: compruebe su fecha de alta, su vida útil y que no
  esté ya totalmente depreciado.
- **"No se puede eliminar: el activo ya tiene depreciaciones contabilizadas"**:
  es correcto. Dé de baja el activo en lugar de eliminarlo.
- **"No se puede registrar el asiento: la fecha ... corresponde a un período
  contable cerrado"** al eliminar: la eliminación anula el asiento de alta, y eso
  no se puede hacer en un período cerrado.

## Períodos contables cerrados

Lo que mueve inventario o contabilidad no puede tocar un período ya cerrado.
Registrar el activo (por su fecha de adquisición), modificarlo, eliminarlo y
generar la depreciación mensual se rechazan si la fecha cae en un mes cerrado.

Al modificar se revisan **las dos fechas** —la nueva y aquella con la que está
registrado—: mover un documento de un mes cerrado a uno abierto lo alteraría
igual. Los períodos se abren y se cierran en **Contabilidad → Períodos
Contables**; reabrir el período permite la operación de inmediato.

## Historial de cambios

- **1.5** — El buscador del listado pasa al diseño estándar: embudo con filtros por secciones (fecha con Año / Mes / Día, estado, categoría, origen, valores, proveedor y usuario), filtros fijos en la barra, y el texto libre busca también en fecha, valores y cuentas.
- **1.4** — Nuevo botón **Comprobar con Contabilidad** (costo y depreciación
  acumulada contra sus cuentas).
- **1.3** — Asiento de **alta** de los activos manuales: si faltaba una cuenta o el período estaba cerrado, el documento quedaba sin asiento y nada lo volvía a intentar. Ahora, al completar la configuración contable, el asiento se genera solo la próxima vez que alguien abra el módulo (igual que en Facturas de Venta), o desde la sincronización de Asientos Contables. Respeta el interruptor *Módulos que contabilizan*.
- **1.2** — El módulo respeta ahora el **cierre contable**: no se puede operar
  sobre un activo cuyo período esté cerrado. Antes no se comprobaba.
- **1.1** — Eliminar un activo fijo ahora **anula su asiento de alta**. Antes ese
  asiento sobrevivía al activo y seguía sumando en el Balance. Efecto secundario
  esperado: ya no se puede eliminar un activo cuya fecha de alta esté en un
  período contable cerrado.
- **1.0** — Versión inicial.
