---
titulo: Comprobantes eliminados y números del SRI
resumen: Qué pasa con el número de una factura, nota de crédito, retención u otro comprobante electrónico que se elimina, cuándo se vuelve a usar y cómo el superadministrador lo restaura.
categoria: Ventas
tipo: concepto
visibilidad: todos
etiquetas: secuencial, numero saltado, se salto un numero, falta un numero, no sigue el secuencial, secuencial no consecutivo, secuencial inicial, eliminada, eliminado, documento eliminado, ver eliminadas, estado:eliminada, restaurar, recuperar documento eliminado, revivir factura, deshacer eliminar, no autorizada, no autorizado, devuelta, error 45, secuencial registrado, reusar numero, volver a usar numero, factura, nota de credito, nota de debito, retencion, guia de remision, liquidacion de compra, factura de reembolso, sri, secuenciales anteriores sin autorizar, borrador anterior, autorizar fuera de orden, numeracion desordenada, saltar secuencial, factura anterior pendiente
version: 1.3
orden: 6
estado: activo
---

Esto aplica a los siete comprobantes que se envían a autorizar al SRI: **factura
de venta**, **nota de crédito**, **nota de débito**, **retención de compra**,
**guía de remisión**, **liquidación de compra** y **factura de reembolso**.

## Qué pasa con el número de un comprobante eliminado

El SRI no guarda el número suelto: guarda la **clave de acceso**, que se arma con
la fecha de emisión, el RUC, el ambiente, la serie, el número y un código. Por eso
lo que importa es lo **último** que respondió el SRI antes de eliminar el
comprobante:

| Último resultado del SRI | ¿Se vuelve a usar el número? |
|---|---|
| Nunca se envió | Sí: el siguiente comprobante nuevo lo toma. |
| **DEVUELTA** | Sí: el SRI no lo registró. |
| **NO AUTORIZADA** | Sí: el SRI acepta ese número con otra clave de acceso (otra fecha). |
| **RECIBIDA** o **EN PROCESAMIENTO** | No: el SRI todavía puede autorizarlo. Se salta. |
| **AUTORIZADA** | No: el número ya es de ese comprobante. Se salta. |

Un número que se salta, usado en un comprobante nuevo, sería rechazado con
*«ERROR 45 SECUENCIAL REGISTRADO»*. Por eso el sistema propone el siguiente libre.

El número de un comprobante nuevo sale del **secuencial inicial** configurado en
la empresa: desde ahí se toma el primer número libre (un hueco que dejó un
comprobante eliminado también cuenta como libre). Solo si no hay ninguno se usa
"el último + 1".

Si nota que falta un número en la serie, el PDF **Secuenciales faltantes** de
**Empresa → Puntos de Emisión y Secuenciales** lista todos los números que faltan,
por qué (eliminado, retenido por el SRI o sin documento), quién eliminó cada
documento y cuándo. El superadministrador también puede buscarlo en el listado
del módulo con `estado:eliminada` (ver abajo).

## Aviso al autorizar: números anteriores sin autorizar

Al pulsar **Enviar al SRI** en cualquiera de estos siete comprobantes, el sistema
revisa la serie (establecimiento y punto de emisión) antes de enviar. Si encuentra
números **anteriores** que todavía no están autorizados, muestra el aviso
*Hay secuenciales anteriores sin autorizar*:

- Lista los comprobantes con número menor que siguen en **borrador**, **devueltos**,
  **no autorizados** o **en procesamiento**, con su fecha y su estado. Los del
  **mismo mes** que el comprobante que se va a autorizar salen resaltados.
- Indica si hay **números libres** por debajo (de comprobantes eliminados o de una
  migración): el sistema los dará a los próximos comprobantes, que saldrán con un
  número menor que otros ya autorizados.

Si se autoriza de todos modos, la numeración autorizada queda **fuera de orden**:
los anteriores se autorizarán después, con una fecha posterior. El aviso **no
impide** el envío: **Continuar de todos modos** sigue con el envío normal y
**Cancelar** permite autorizar primero los anteriores, o eliminar los borradores que
ya no sirven.

Un usuario sin **acceso total** ve los números y estados, pero no el cliente o
proveedor de los comprobantes que no son suyos.

El aviso sale al enviar desde la ventana del comprobante. No sale en los envíos
automáticos (reintentos programados), en la app móvil ni en el cobro del punto de
venta. El **envío en lote** autoriza siempre en orden de número.

## Ver los comprobantes eliminados (superadministrador)

En el buscador del listado de cada uno de esos módulos, el superadministrador
escribe:

```
estado:eliminada
```

Aparecen los comprobantes eliminados del ambiente actual, atenuados y con el
número tachado, con dos etiquetas: **Eliminada** y lo que pasó con él en el SRI
(**No enviada al SRI**, **SRI: NO AUTORIZADA**, **SRI: RECIBIDA**, etc.). Se
combina con los demás filtros, por ejemplo `estado:eliminada serie:001-001`. Para
los demás usuarios este filtro no muestra nada.

## Restaurar un comprobante eliminado

Solo el **superadministrador** restaura. Se hace con un clic en la fila del
listado `estado:eliminada`. El comprobante vuelve como **borrador**, con su mismo
número, para corregirlo y reenviarlo al SRI. Al reenviarlo con la fecha de hoy la clave de
acceso cambia, y el SRI lo acepta con el mismo número cuando antes quedó NO
AUTORIZADO.

No se restaura si:

- No se eliminó en borrador (o, en retenciones, no autorizada).
- Su **período contable está cerrado**.
- Al eliminarlo se **revirtió inventario** (p. ej. una factura del POS o una nota
  de crédito que devolvió mercadería): hay que emitirlo de nuevo.
- Tiene un vínculo que el borrado deshizo y no se puede rehacer solo (p. ej. una
  factura generada desde Facturación de consignaciones o desde una orden Car-Wash).
  El mensaje dice cuál.
- Otro comprobante vigente ya usa ese número. Pasa con los que nunca llegaron al
  SRI o quedaron NO AUTORIZADOS: su número quedó libre y el siguiente comprobante
  nuevo lo tomó.

Lo que se anuló al eliminarlo (cobros, pagos) **no se recupera**: si hace falta,
se registra de nuevo. La restauración queda en el historial del sistema con la
acción *RESTAURAR*.
