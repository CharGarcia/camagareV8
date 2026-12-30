---
titulo: Declaración de retenciones
resumen: Declaración mensual de las retenciones practicadas, con su asiento y el egreso del pago.
categoria: Impuestos
ruta_modulo: modulos/declaracion_retenciones
tipo: modulo
visibilidad: todos
etiquetas: cambiar casillero, editar casillero a mano, se pierde el cambio de casillero, retenciones, declaracion de retenciones, formulario 103, renta, impuesto a la renta, empleados, pagar retenciones
version: 1.4
orden: 20
estado: activo
---

Este módulo arma la **declaración mensual de retenciones**: lo retenido a
proveedores en las compras y lo retenido a los empleados en relación de
dependencia.

## Las dos fuentes

- **Compras**: las retenciones practicadas a proveedores en el periodo, tomadas
  de los comprobantes de retención emitidos.
- **Empleados**: la retención del impuesto a la renta del personal en relación de
  dependencia, calculada según su proyección anual.

## El recorrido

1. **Cree la declaración** del periodo (año y mes, de 1 a 12).
2. **Calcule**: el sistema reúne ambas fuentes.
3. **Revise** los valores por casillero.
4. **Guarde** la declaración.
5. **Genere el asiento** contable.
6. **Genere el egreso** del pago.

## Cambiar a mano el casillero de un valor

En el detalle, abra el documento y haga clic en el casillero que quiere cambiar.
El valor queda marcado con un triángulo amarillo (*Editado manualmente*) y pasa a
sumar en el casillero nuevo.

- El cambio **se conserva** al volver a generar el periodo.
- Para deshacerlo, escriba otra vez el casillero que tenía al inicio.
- Se descarta, y vuelve el casillero calculado, si después cambia el importe de la
  retención o el casillero de ese código en el catálogo. También si la retención
  se anula o se elimina.

## Con egreso generado, se bloquea

Como en la declaración de IVA: si ya existe el egreso del pago, la declaración
**no se puede modificar**. Hay que anular el egreso desde el módulo de Egresos.

Tampoco se puede generar un egreso de una declaración **sin valor a pagar**: si
el periodo no arroja saldo, no hay nada que pagar.

## Errores frecuentes

- **"No se puede reabrir la declaración de retenciones: su egreso de pago (o su asiento) … es de un período contable cerrado"**: reabra ese período en Periodos Contables antes de reabrir la declaración.
- **"Esta declaración ya tiene un egreso generado"**: anule el egreso primero.
- **"Esta declaración no tiene valor a pagar; no se puede generar un egreso"**: el
  periodo cerró sin saldo a pagar.
- **Faltan retenciones de compras**: compruebe que los comprobantes de retención
  del periodo estén emitidos y con la fecha correcta.

## Historial de cambios

- **1.4** — Nuevo diseño de las pestañas, igual en todo el sistema.
- **1.3** (23-12-2026) — **El casillero cambiado a mano ya no se pierde.** Antes, al guardar el cambio la pantalla regeneraba el periodo y volvía el casillero calculado. El cambio queda además en el registro de auditoría.
- **1.2** — Reabrir revisa primero que ni el egreso de pago ni el asiento estén en un período cerrado. Antes podía anular el egreso y fallar en el asiento, dejando la declaración a medio reabrir.
- **1.1** — Si una línea de retención no está enlazada al catálogo SRI, su casillero se
  busca primero por el **código ATS** y, si no se encuentra, por el otro código del
  catálogo. Antes solo se buscaba por este último, y una retención con código ATS
  (p. ej. 312A) quedaba sin casillero.

- **1.0** — Versión inicial.
