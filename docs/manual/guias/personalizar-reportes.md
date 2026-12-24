---
titulo: Personalizar un reporte (para ti o para toda la empresa)
resumen: Cada usuario elige, para sí mismo, qué columnas y filtros ve en un reporte (pantalla, Excel y PDF) y si el PDF sale vertical u horizontal; el administrador puede fijarlo además para toda la empresa. Disponible en Reporte de Ventas, Reporte de Compras, Cuentas por Cobrar, Cuentas por Pagar, Reporte de Cartera, Reporte Consolidado, Reportes de producción, Flujo de Caja, Reporte de Ingresos y Egresos, Mayores, Conciliación Bancaria, Estados Financieros y Balance de Comprobación.
categoria: Reportes
tipo: guia
visibilidad: todos
etiquetas: personalizar reporte, solo para mí, para mí, mis columnas, personalizar para mi usuario, por usuario, toda la empresa, ocultar filtros, filtros visibles, quitar filtro, no quiero ver un filtro, filtros del reporte, candado de empresa, reportes de produccion, personalizar, columnas del reporte, ocultar columnas, mostrar columnas, quitar columna, no quiero ver una columna, columnas del pdf, columnas del excel, orientación del pdf, pdf horizontal, pdf vertical, hoja horizontal, hoja vertical, apaisado, retrato, configurar reporte, reporte por empresa, botón personalizar, no veo el botón personalizar, restablecer reporte, solo administradores, nivel 2, nivel 3, reporte de compras, reporte de ventas, cuentas por cobrar, cuentas por pagar, cartera, agregar columna, columna ruc, columna vendedor, raya, columna no disponible, reporte de cartera, estado de cuenta, reporte consolidado, flujo de caja, saldo acumulado, sin saldo, conciliacion bancaria, control bancario, movimientos del banco, estados financieros, balance, balance de comprobacion, quitar codigo de cuenta, ent. control, reporte de inventarios, consignaciones
version: 2.12
orden: 37
estado: activo
---

## Qué es personalizar un reporte

Con el botón **Personalizar** cada usuario decide **cómo quiere ver un reporte**:
qué columnas aparecen en la tabla, en el Excel y en el PDF, qué filtros ve arriba
y si la hoja del PDF va vertical u horizontal.

No cambia los datos ni los totales: solo qué columnas y filtros se muestran.

## Quién puede personalizar: solo para mí o toda la empresa

Hay dos niveles, uno encima del otro:

| Opción | Quién la usa | A quién aplica |
|--------|--------------|----------------|
| **Solo para mí** | Todos los usuarios | Solo a quien lo guarda |
| **Toda la empresa** | Administradores y superadministradores (nivel 2 y 3) | A todos los usuarios de la empresa |

La ventana siempre se abre en **Solo para mí**. Los administradores ven arriba
los dos botones y pasan a **Toda la empresa** cuando quieren fijarlo para todos;
el aviso azul o amarillo de la ventana recuerda a quién se aplicará.

**Regla: cada usuario solo puede ocultar más.** Lo que la empresa ocultó le
aparece con el ícono de **edificio con candado** y no lo puede volver a mostrar
solo para él. Así, si el administrador oculta una columna (por ejemplo, un costo)
o un filtro, ningún usuario la vuelve a ver ni la saca en su Excel o PDF. Lo que
el usuario sí puede es ocultar columnas o filtros adicionales y elegir su propia
orientación del PDF.

## En qué reportes está disponible

| Reporte | Disponible | Qué se personaliza |
|---------|------------|--------------------|
| Reporte de Compras | Sí | Todas sus vistas (detallado, por proveedor, por producto, por fecha, por mes) |
| Cuentas por Cobrar | Sí | La vista Detallado |
| Cuentas por Pagar | Sí | La vista Detallado |
| Reporte de Ventas | Sí | Todas sus agrupaciones; se eligen las columnas a ocultar |
| Reporte de Cartera | Sí | El estado de cuenta de cada cliente o proveedor (también lo que se envía por correo) y la pestaña Comportamiento de pago (se personaliza estando en esa pestaña) |
| Reporte Consolidado de Transacciones | Sí | La tabla y el PDF (resumen por documento). El Excel, que es el detalle por hoja, no se personaliza |
| Reportes de producción | Sí | Las cuatro pestañas (producción por producto, consumo de insumos, órdenes cerradas y costo por mes) |
| Recorrido de usuarios | Sí | La lista de paradas (pantalla, Excel y PDF por separado). El mapa no cambia |
| Flujo de Caja | Sí | La tabla por período (pantalla, Excel y PDF por separado). Sin la columna Saldo en pantalla, el gráfico muestra barras de entradas y salidas |
| Reporte de Ingresos y Egresos | Sí | Todas las formas de ver (documento agrupado y detalle, tercero, forma, día, mes, tiempo de cobro/pago —sus columnas por tramo como un solo grupo—, anticipos y los movimientos de anticipo de un cliente o proveedor); cada formato conserva sus columnas y se eligen las que se ocultan. La hoja *Cobros y pagos* del Excel no se personaliza |
| Mayores | Sí | Las ocho columnas de los movimientos (pantalla, Excel y PDF por separado) y la orientación del PDF; las filas de saldo, subtotal y total se acomodan solas |
| Conciliación Bancaria | Sí | Las 13 columnas de los movimientos (pantalla, Excel y PDF por separado) y la orientación del PDF. Los PDF y Excel de **Conciliación** (período conciliado) no se personalizan |
| Reporte de Inventarios | Sí, un botón en la tarjeta de **cada pestaña** (Existencias, Movimientos, Valorización, Consignaciones y Auditoría); abre en la vista de la pestaña que se está viendo | Una vista por cada Detalle / Agrupar por de la pestaña: pantalla, Excel y PDF. En Consignaciones · Detallado el Excel y el PDF van por línea y se eligen aparte, y se puede agregar *Valor saldo*. Auditoría solo tiene pantalla |
| Declaración de IVA | Sí | Solo las columnas de la hoja *Detalle Casilleros* del Excel. El Resumen 104 es el formulario oficial del SRI y no cambia |
| Estados Financieros | Sí | Situación financiera y resultados, de un periodo y por periodos: quitar la columna **Código** (pantalla y PDF) y **Ent. control** (pantalla), la columna **Cuadre** (pantalla, solo de un periodo), y la orientación del PDF. Las columnas de valores (niveles o meses) siempre se muestran. El Excel conserva su diseño |
| Balance de Comprobación | Sí | Las columnas Código, Debe, Haber, Saldo Deudor y Saldo Acreedor (pantalla, Excel y PDF por separado) y la orientación del PDF |
| Pronósticos | Sí | El pronóstico, la precisión con meses pasados, las temporadas, los productos que suben y que caen, los clientes que dejan de comprar, los cambios de precio, las compras, los precios de compra y la nómina (pantalla, Excel y PDF por separado) y la orientación del PDF. Las columnas de cada año siempre se muestran |

En Cuentas por Cobrar y Cuentas por Pagar las vistas *Por cliente / Por
proveedor*, *Por producto* y *Por antigüedad* tienen una estructura propia y no
se personalizan.

## Cómo se usa

1. Abra el reporte y pulse **Personalizar**, arriba a la derecha, en el
   encabezado de los filtros.
2. Si es administrador, elija **Solo para mí** o **Toda la empresa**.
3. En **Vista del reporte** elija la vista que quiere ajustar (por ejemplo
   *Detallado* o *Por proveedor*). Cada vista se configura por separado. La
   ventana se abre en la vista que tiene en pantalla.
4. Marque o desmarque las columnas. Hay una casilla por cada medio:
   - En el **Reporte de Compras**: **Pantalla y Excel** (la tabla y el Excel
     llevan las mismas columnas) y **PDF**.
   - En **Cuentas por Cobrar**, **Cuentas por Pagar**, el **Reporte de
     Ventas** y el **Reporte de Cartera**: **Pantalla**, **Excel** y **PDF**,
     cada uno por separado.
   - En el **Reporte Consolidado**: **Pantalla** y **PDF** (el Excel no cambia).
5. Elija la **Orientación del PDF**.
6. Si el reporte tiene la tabla **Filtro / Visible**, desmarque los filtros que
   no quiere ver arriba (ver *Ocultar filtros del reporte*).
7. Pulse **Guardar**. Si ya había generado el reporte, la tabla se actualiza
   sola con las columnas nuevas.

Puede cambiar varias vistas antes de guardar: se guardan todas juntas. Las
vistas ya personalizadas se marcan con un punto (•) en la lista.

## Columnas en pantalla, Excel y PDF

El PDF se elige aparte porque la hoja tiene un ancho limitado: es normal mostrar
todo en pantalla y dejar el PDF con menos columnas para que se lea mejor.

En el Reporte de Compras la pantalla y el Excel comparten las mismas columnas.
En Cuentas por Cobrar y Cuentas por Pagar el Excel también se elige aparte,
porque suele llevar más detalle que la pantalla (RUC, días, notas de crédito,
retenciones). Ahí **cualquier columna se puede activar en cualquier medio**: por
ejemplo, agregar el RUC a la pantalla o las retenciones al PDF.

En el **Reporte de Ventas** cada formato conserva sus columnas propias y se
elige cuáles ocultar. Una **raya (—)** en lugar de la casilla significa que esa
columna no existe en ese formato (por ejemplo, la *Clave de acceso* solo va en
el Excel). Las columnas que dependen de los datos —los meses, las categorías,
*Motivo* y *Estab.*— no aparecen en la ventana y siempre se muestran.

En el **Reporte de Cartera** las siete columnas del estado de cuenta existen en
los tres formatos. Si se oculta *Saldo*, el saldo anterior se escribe junto a su
etiqueta en la primera fila.

Las columnas con **candado** identifican la fila (por ejemplo el número de
documento o el nombre del proveedor) y siempre se muestran.

Al ocultar una columna de importes, su total también deja de mostrarse en la
fila de totales. Las tarjetas de resumen de arriba no cambian.

## Orientación del PDF: vertical u horizontal

| Opción | Qué hace |
|--------|----------|
| Automática | La orientación de siempre del reporte (se indica entre paréntesis) |
| Vertical | Hoja A4 en vertical |
| Horizontal | Hoja A4 en horizontal |

En **vertical** la hoja es más angosta. Las columnas se reparten el ancho
disponible y la letra se reduce cuando hay muchas; para que el PDF se lea bien
conviene dejar **9 columnas o menos** en vertical y **12 o menos** en
horizontal.

## Ocultar filtros del reporte

En los reportes que la tienen, la ventana muestra debajo de las columnas la tabla
**Filtro / Visible** con los filtros de la tarjeta de arriba (Documento, Estado,
Vendedor, fechas, Cliente, Producto…). Al desmarcar uno, desaparece del
formulario y los demás se reacomodan solos.

**Un filtro oculto deja de filtrar**: el reporte usa su valor inicial (por
ejemplo, *Estado: Saldo pendiente* o *Vendedor: Todos*), aunque antes se hubiera
elegido otro valor o se hubiera guardado uno como favorito con la estrella. Así
el reporte nunca sale recortado por un filtro que no se ve. Esto vale también
para el Excel y el PDF.

Al guardar un cambio en los filtros visibles, la página se vuelve a cargar sola
para dejar el formulario limpio (sin clientes o productos elegidos escondidos).
Hay que volver a pulsar **Mostrar**.

El **período** (año, mes, fecha desde y hasta) y los selectores que cambian la
forma de ver el reporte (*Agrupar por*, *Ver por*, la pestaña, Cliente/Proveedor
en Cartera) no se pueden ocultar: sin ellos el reporte no tendría sentido.

| Reporte | Filtros que se pueden ocultar |
|---------|-------------------------------|
| Cuentas por Cobrar | Documento, Estado, Vencimiento según, Vendedor, Establecimientos, Fecha desde, Fecha hasta, Cliente, Producto |
| Cuentas por Pagar | Estado, Tipo, Vencimiento según, Establecimientos, Fecha desde, Fecha hasta, Proveedor |
| Reporte de Ventas | Tipo de documento, Marca, Categoría, Tipo, Establecimientos, Cliente, Borradores, Anuladas, Vendedor, Cajero, Producto, Variante, Info adicional |
| Reporte de Compras | Tipo de documento, Establecimientos, Proveedor, Producto, Buscar en info adicional |
| Reporte de Cartera | Vencimiento según, Vendedor, Documento |
| Reporte Consolidado | Establecimientos, Buscar, Incluir anulados |
| Reporte de Ingresos y Egresos | Mostrar, Estado, Movimientos, Tercero, Vendedor, Forma de cobro/pago, Operación bancaria, Concepto, Proyecto, Tipo de documento, Monto mínimo y máximo, Búsqueda libre |
| Mayores | Centro de costo, Proyecto, Tercero, Cuenta |
| Conciliación Bancaria | Flujo, Tipo, Cheques |
| Flujo de Caja | Movimiento (real / proyectado) |
| Reportes de producción | Fórmula, Bodega de destino, Usuario, Responsable, Producto fabricado, Insumo |
| Pronósticos | Documentos, Establecimientos, Vendedor, Categoría |
| Recorrido de usuarios | Tipo de acción |
| Estados Financieros | Nivel, C. Costo, Proyecto |
| Balance de Comprobación | Nivel, C. Costo, Proyecto |
| Reporte de Inventarios (Consignaciones) | N° Consignación, Cliente, Producto, Bodega, Marca, Asesor, Responsable traslado, Caducidad, Lote, NUP, Estado, Saldo |

*Establecimientos* solo aparece en la empresa matriz que puede consolidar.

## Restablecer el reporte

El botón **Restablecer** (abajo a la izquierda) hace algo distinto según la
opción elegida arriba. Pide confirmación antes de hacerlo.

- En **Solo para mí**: borra su personalización y vuelve a ver el reporte como
  lo dejó la empresa.
- En **Toda la empresa**: devuelve **todas las vistas y filtros** del reporte a
  lo original, para todos. Lo que cada usuario ocultó para sí mismo se conserva.

## Reglas

- Lo de **Toda la empresa** es por empresa (establecimiento): cada una tiene lo
  suyo. En un reporte consolidado por RUC se usa lo de la empresa activa.
- Lo de **Solo para mí** es por usuario y por empresa: si trabaja en dos
  empresas, personaliza cada una por separado.
- Lo que el usuario ve y exporta es lo de la empresa **más** lo que él ocultó.
- Si nadie ha personalizado el reporte, se ve y se exporta como siempre.
- Cada cambio de **Toda la empresa** queda registrado en la auditoría del sistema
  (quién y cuándo).

## Errores frecuentes

| Qué pasa | Por qué | Qué hacer |
|----------|---------|-----------|
| No puedo marcar una columna o filtro: sale un edificio con candado | La empresa lo ocultó para todos | Pídalo a un administrador; él lo vuelve a marcar en **Toda la empresa** |
| No veo el botón **Toda la empresa** | Su usuario es de nivel 1 | Puede personalizar solo para usted; para todos, pídalo a un administrador |
| Ya no veo un filtro y el reporte no filtra por él | Lo ocultó usted o la empresa | Vuelva a marcarlo en Personalizar, o pídalo a un administrador si tiene candado |
| En el PDF vertical los valores se ven apretados | Hay demasiadas columnas para el ancho de la hoja | Desmarque columnas en **PDF** o use horizontal |
| Un usuario dice que le falta una columna | La ocultó él (Solo para mí) o el administrador (Toda la empresa) | Que pulse Restablecer en Solo para mí; si sigue faltando, márquela en Toda la empresa |
| «Falta ejecutar … reportes_personalizacion.sql» | La base de datos aún no tiene la tabla de esta función | Avise a soporte |

## Historial de cambios

- **2.12** (24-12-2026) — **Pronósticos**: se suman las tres vistas de nómina.
- **2.11** (24-12-2026) — **Pronósticos**: se suman las vistas de compras y de precios de compra.
- **2.10** (24-12-2026) — **Pronósticos**: se suma la vista de precios.
- **2.9** (24-12-2026) — **Pronósticos**: se suma la vista de clientes, con el teléfono oculto por defecto.
- **2.8** (24-12-2026) — **Pronósticos**: se suma la vista de productos.
- **2.7** (24-12-2026) — Disponible en **Pronósticos**.
- **2.6** (23-12-2026) — Disponible en **Balance de Comprobación**.
- **2.5** (22-12-2026) — **Estados Financieros**: también se puede ocultar la columna **Cuadre**.
- **2.4** (16-12-2026) — **Reporte de Inventarios**: el botón Personalizar llega a todas las pestañas (Existencias, Movimientos, Valorización y Auditoría, además de Consignaciones); cada una abre en la vista que se está viendo.
- **2.3** (15-12-2026) — Disponible en **Estados Financieros**: quitar las columnas Código y Ent. control, orientación del PDF y ocultar los filtros Nivel, C. Costo y Proyecto.
- **2.2** (13-12-2026) — Disponible en **Conciliación Bancaria** (Control Bancario): las 13 columnas de los movimientos en pantalla, Excel y PDF por separado, orientación del PDF y filtros Flujo, Tipo y Cheques.
- **2.1** (13-12-2026) — Disponible en la **Declaración de IVA** (columnas de la hoja *Detalle Casilleros* del Excel). Una vista que existe solo en el Excel muestra solo esa casilla, sin orientación del PDF.
- **2.0** (12-12-2026) — **Personalizar es para cada usuario** (*Solo para mí*): todos los usuarios tienen el botón y lo que guardan aplica solo a ellos; solo pueden ocultar más de lo que dejó la empresa. Los administradores eligen además **Toda la empresa**. Nueva tabla **Filtro / Visible** para ocultar filtros del formulario (un filtro oculto deja de filtrar) en los 11 reportes; ver *Ocultar filtros del reporte*.

- **1.11** (11-12-2026) — Reporte de Ingresos y Egresos: la nueva vista **Tiempo de cobro/pago** también se personaliza; sus columnas por tramo se muestran u ocultan como un solo grupo.
- **1.10** (11-12-2026) — Disponible en **Mayores** (sin la columna Fecha o Saldo, ese dato pasa a la etiqueta de SALDO INICIAL / FINAL).
- **1.9** (11-12-2026) — Disponible en el **Reporte de Ingresos y Egresos** (todas sus vistas; las hojas *Ingresos y Egresos* y *Detalle completo* del Excel siguen a las vistas Documento agrupado y detalle).
- **1.8** (10-12-2026) — Disponible en **Flujo de Caja**: se puede quitar la columna *Saldo* (saldo acumulado) y activar *Neto*.
- **1.7** (09-12-2026) — Disponible en la pestaña **Comportamiento de pago** del Reporte de Cartera (la columna *Días prom. por monto* viene apagada en el PDF).
- **1.6** (05-12-2026) — Disponible en **Recorrido de usuarios** (lista de paradas; las coordenadas vienen apagadas en pantalla y encendidas en Excel y PDF).
- **1.5** (19-11-2026) — Disponible en **Reportes de producción** (sus cuatro pestañas; en *Órdenes cerradas*, columnas opcionales Fórmula, Responsable y Bodega).
- **1.4** (16-11-2026) — Disponible en el **Reporte Consolidado de Transacciones** (pantalla y PDF).

- **1.3** (11-11-2026) — Disponible en el **Reporte de Cartera** (estado de cuenta por cliente o proveedor).
- **1.2** (10-11-2026) — Disponible en el **Reporte de Ventas** (todas sus agrupaciones).
- **1.1** (10-11-2026) — Disponible en **Cuentas por Cobrar** y **Cuentas por Pagar** (vista Detallado), con columnas elegibles por separado para pantalla, Excel y PDF.
- **1.0** (10-11-2026) — Versión inicial, disponible en el Reporte de Compras.
