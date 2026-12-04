---
titulo: Documentos anulados en los listados
resumen: Cómo se distingue en cualquier listado un documento anulado: fila en gris, tachada y con una franja roja a la izquierda.
categoria: Primeros pasos
tipo: guia
visibilidad: todos
etiquetas: anulado, anulada, documento anulado, factura anulada, fila tachada, fila gris, franja roja, texto tachado, por que sale tachado, identificar anulados, marca de anulado, listado, estado anulado
version: 1.0
orden: 38
estado: activo
---

## Qué es la marca de anulado

En todos los listados del sistema (Facturas de Venta, Notas de Crédito, Compras,
Retenciones, Ingresos, Egresos, Guías de Remisión, Asientos, etc.) la fila de un
documento con estado **Anulado** se muestra distinta al resto:

- una **franja roja** en el borde izquierdo de la fila;
- el texto en **gris**;
- los datos **tachados**.

Las etiquetas de estado (por ejemplo *Anulado* en rojo) conservan su color y no se
tachan, para que el motivo se lea sin esfuerzo.

## Cómo se usa

No hay que activar nada. La marca aparece sola al abrir el listado, al buscar, al
cambiar de página o de orden, y en el momento en que se anula un documento.

El documento anulado se puede seguir abriendo con un clic, igual que antes: la marca
solo cambia cómo se ve la fila.

## Dónde no aplica

- En las tablas **dentro de una ventana** (modal), como el historial de cobros de una
  factura: ahí cada módulo mantiene su propio estilo.
- En las exportaciones a **PDF y Excel**: llevan la columna *Estado* con el texto
  *Anulado*, sin tachado.
- En los documentos **eliminados** o en **borrador**: la marca es solo para el estado
  anulado.

## Errores frecuentes

- **Un documento anulado no sale marcado**: ese listado no muestra el estado del
  documento en la fila. Avise a soporte indicando el módulo.
- **Oculté la columna Estado y la marca sigue**: es correcto; la marca no depende de
  que la columna esté visible.

## Historial de cambios

- **1.0** — Marca visual de documentos anulados en todos los listados.
