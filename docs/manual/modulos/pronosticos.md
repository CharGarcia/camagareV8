---
titulo: Pronósticos
resumen: Estima cuánto se venderá este mes y los próximos, qué meses del año son fuertes o débiles, qué productos suben o caen, qué clientes están dejando de comprar, qué pasó al cambiar los precios, cuánto se comprará, qué proveedores subieron de precio y cuánto costará la nómina.
categoria: Reportes
ruta_modulo: modulos/pronosticos
tipo: modulo
visibilidad: todos
etiquetas: pronostico, pronosticos, proyeccion de ventas, prediccion, estimar ventas, cuanto voy a vender, cierre del mes, cierre estimado, ventas futuras, proximos meses, tendencia, temporada, temporadas, meses fuertes, meses debiles, temporada alta, temporada baja, estacionalidad, ganancia estimada, margen, utilidad futura, presupuesto de ventas, meta de ventas, precision del pronostico, productos que suben, productos que caen, productos que bajan, productos que dejaron de venderse, producto que ya no se vende, productos nuevos, caida de ventas por producto, comparar con el año anterior, clientes perdidos, clientes que dejaron de comprar, clientes inactivos, clientes dormidos, recuperar clientes, a quien llamar, frecuencia de compra, cada cuanto compra un cliente, precios, cambio de precio, subir precios, bajar precios, efecto del precio, precio sugerido, simulador de precios, punto de equilibrio, margen por producto, elasticidad, buscar producto, buscar cliente, compras, pronostico de compras, cuanto voy a comprar, proyeccion de compras, precios de compra, proveedor subio el precio, proveedores mas caros, costo de compra, aumento de costos, comparar precios de proveedores, buscar proveedor, nomina, pronostico de nomina, costo de la nomina, cuanto cuesta el personal, proyeccion de sueldos, sueldos futuros, decimos por pagar, provision de decimos, ahorrar para decimos, cuanto guardar para decimos, meses pesados, nomina contra ventas, aporte patronal, no veo la pestaña nomina
version: 1.9
orden: 16
estado: activo
---

**Pronósticos** usa las ventas y las compras pasadas de la empresa para estimar las que vienen.
Responde a ocho preguntas: *¿cuánto voy a vender?*, *¿en qué meses vendo más o
menos?*, *¿qué productos suben o caen?*, *¿qué clientes están dejando de
comprar?*, *¿qué pasó cuando cambié un precio?*, *¿cuánto voy a comprar?*,
*¿qué proveedores me subieron los precios?* y *¿cuánto me costará la nómina?* Es de solo consulta: no guarda ni cambia ningún documento.

## Qué es y para qué sirve

Tiene ocho pestañas:

- **Ventas**: cómo cerraría el mes en curso, cuánto se vendería en los próximos
  meses y qué tan confiable es esa estimación.
- **Temporadas**: qué meses del año suelen ser fuertes o débiles.
- **Productos**: cuáles suben, cuáles caen, cuáles dejaron de venderse y cuánto
  dinero representa cada cambio.
- **Clientes**: quiénes ya se pasaron de su ritmo de compra, quiénes dejaron de
  comprar y cuánto compraban al mes.
- **Precios de venta**: cómo reaccionaron las ventas a cada cambio de precio y cuánto se
  puede perder en unidades si se sube.
- **Compras**: cuánto se comprará este mes y los próximos.
- **Precios de compra**: qué productos subieron o bajaron de precio con cada
  proveedor y cuánto más o menos se paga al mes.
- **Nómina**: cuánto costará el personal cada mes, cuándo se pagan los décimos y
  qué parte de la venta representa. Solo la ve quien tiene permiso.

Un pronóstico es una estimación, no una promesa. No sabe de una promoción que
usted prepara, de un cliente grande que se va ni de un feriado nuevo.

## Requisitos previos

Lo que se puede mostrar depende de cuántos **meses cerrados** de ventas hay (el
mes en curso no cuenta, porque está incompleto). En **Compras** es igual, con los
meses de compras:

| Historial | Qué se obtiene |
|-----------|----------------|
| Menos de 6 meses | Sin pronóstico; se indica cuántos meses faltan |
| De 6 a 11 meses | Hasta 3 meses hacia adelante |
| De 12 a 23 meses | Hasta 6 meses, con la tendencia del negocio |
| 24 meses o más | Hasta 12 meses, con las temporadas del año |

**Nómina** no necesita historial: se calcula con las fichas de los empleados. Deben
estar **activos**, con su **sueldo** y su **período de trabajo** registrados.

## Cómo se usa

1. Entre a **Reportes → Pronósticos** y elija la pestaña.
2. Ajuste los filtros si lo necesita.
3. Presione **Mostrar**. Mientras no lo haga, no se muestran datos; **Limpiar**
   vacía la pantalla. Ventas y Temporadas se cargan juntas; las
   demás, cada una aparte.
4. Use **PDF** o **Excel** en la barra de la tabla para llevárselo.

## Filtros

| Filtro | Qué hace |
|--------|----------|
| Pronosticar | Solo en Ventas, Compras y Nómina: 3, 6 o 12 meses. Si el historial no alcanza, se muestran menos y se avisa |
| Comparar los últimos | En Productos, 3 o 6 meses cerrados. En Precios de compra, los últimos 3 o 6 meses hasta hoy |
| Contra | Solo en Productos: los mismos meses del año anterior (recomendado) o los inmediatamente anteriores |
| ¿Y si el precio…? | Solo en Precios de venta y con permiso de ganancia: simula que sube o baja 5, 10 o 15 % |
| Buscar | Solo en Productos y Precios de venta (código o nombre) y en Clientes (nombre, cédula o RUC); en Precios de compra, producto o proveedor. Cada pestaña tiene el suyo |
| Documentos | Facturas y recibos menos notas de crédito (por defecto), solo facturas menos notas de crédito, o solo recibos |
| Establecimientos | Solo en la matriz: suma todos los establecimientos del mismo RUC a los que tiene acceso |
| Vendedor | Pronostica solo las ventas de un vendedor |
| Categoría | Pronostica solo los productos de una categoría |

**Documentos**, **Vendedor** y **Categoría** son filtros de ventas: no aparecen en
Compras, Precios de compra ni Nómina.

Cuanto más se filtra, menos ventas quedan para calcular y menos precisa es la
estimación.

Al escribir dos letras o más, **Buscar** muestra una lista de productos o clientes.
Si elige uno, con el ratón o con las flechas y Enter, sale solo ese. La lista viene
del catálogo: puede incluir alguno sin ventas en el período. Al borrar, lo elegido
se quita de una vez.

También puede buscar sin elegir de la lista: acepta varias palabras en cualquier orden, sin importar tildes ni
mayúsculas, y se aplica al presionar **Mostrar** o Enter. Busca en todos los
registros, también en los que no caben en pantalla. Los totales, el **PDF** y el
**Excel** quedan solo con lo encontrado; los cálculos de cada fila no cambian.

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

## Pestaña Productos

Compara la venta **promedio por mes** de los últimos meses cerrados con la de un
período anterior. Los cambios de dinero más grandes salen primero.

| Lectura | Qué significa |
|---------|---------------|
| Cae / Sube | Cambió al menos un 15 % y más que su vaivén normal de un mes a otro |
| Dejó de venderse | Se vendía seguido y no tiene ventas en los últimos meses |
| Producto nuevo | Aún no se vendía al empezar el período con que se compara |
| Estable | El cambio es pequeño o normal para ese producto |
| Venta esporádica | Se vende muy de vez en cuando; no alcanza para decir si sube o cae |

- **Cambio al mes**: el dinero que ese producto vende de más o de menos cada mes.
- **Unidades**: el cambio en cantidad. Si el dinero cae y las unidades no, bajó el
  precio o subieron los descuentos.
- **Últimos 12 meses**: una línea con su historia; el punto es el último mes.
- Los botones sobre la tabla filtran por lectura. El **PDF** y el **Excel** llevan
  la lectura elegida.
- La pantalla y el PDF muestran hasta 200 productos por lectura elegida, los de
  mayor cambio. El Excel los lleva todos.

Compare contra **los mismos meses del año anterior** siempre que pueda: así la
temporada no se confunde con una caída. Necesita 15 meses de historial (18 si
compara 6 meses); si no los hay, el sistema usa los meses anteriores y lo avisa.

Aunque el sistema descarta los cambios normales, en un catálogo grande alguno
puede salir marcado por casualidad. Mire la línea de 12 meses antes de decidir.

## Pestaña Clientes

Compara los días que cada cliente lleva sin comprar con **su propio ritmo**. Quien
compra cada semana preocupa mucho antes que quien compra cada tres meses.

| Lectura | Qué significa |
|---------|---------------|
| Dejando de comprar | Ya se pasó de su ritmo. Conviene llamarlo primero |
| Dejó de comprar | Lleva más del doble de esa espera sin comprar |
| Al día | Sigue dentro de su ritmo normal |
| Ocasional | Compró menos de 4 días en 24 meses; no se conoce su ritmo |

- **Compra cada (días)**: lo que suele pasar entre una compra y la siguiente.
- **Días sin comprar** y **Última compra**: desde cuándo no se le vende.
- **Compras**: en cuántos días distintos compró en los últimos 24 meses.
- **Compraba al mes**: su promedio mensual, sin IVA, en su último año de compras.
  Es lo que está en juego si el cliente no vuelve. Los clientes que más compran
  salen primero.

Un cliente se marca cuando pasa el **doble de su ritmo normal**, o su pausa larga
de siempre si esta es mayor, y nunca antes de 15 días. Ejemplo: quien compra cada
30 días se marca después de 60 y pasa a *Dejó de comprar* después de 120.

La pestaña abre en **Dejando de comprar**; los botones sobre la tabla muestran las
otras lecturas. El **PDF** y el **Excel** llevan la lectura elegida. La pantalla y
el PDF muestran hasta 200 clientes por lectura; el Excel los lleva todos. El
**teléfono** viene oculto y se activa en **Personalizar**.

Es un aviso, no una certeza: alrededor de 1 de cada 10 clientes que compran sin
un orden fijo puede salir marcado aunque siga activo.

## Pestaña Precios de venta

Busca en el último año el cambio de precio más claro de cada producto y compara
las unidades vendidas antes y después. Usa el precio **cobrado de verdad**: sin
IVA y con los descuentos ya restados.

| Lectura | Qué significa |
|---------|---------------|
| Subió y vende menos | Al subir el precio se perdieron unidades |
| Subió y no perdió ventas | Subió y las unidades se mantuvieron o crecieron |
| Bajó y vende más | La rebaja trajo más unidades |
| Bajó y no vende más | Se cobra menos y se vende lo mismo |
| Efecto no claro | Cambió el precio, pero las ventas varían demasiado para saber |
| Precio sin cambios | No hay un cambio claro en el último año |
| Pocos datos | Menos de 6 meses con ventas |

- **Efecto en unidades**: descuenta cómo se movió el resto del negocio. Si todo
  bajó 20 %, que el producto baje 20 % no se le achaca al precio.
- **Efecto en venta, al mes**: dinero que entra de más o de menos frente a lo
  esperado con el precio anterior.
- **Efecto en ganancia**, **Margen** y **Unidades para ganar igual**: solo en los
  productos con costo registrado y para quien puede ver la ganancia.

Hacen falta al menos 3 meses cerrados con ventas antes y 3 después del cambio, así
que un cambio reciente todavía no aparece. Se marca desde un 3 % de diferencia y
solo si se distingue de los descuentos habituales del producto.

### Simular un cambio de precio

Elija en **¿Y si el precio…?** cuánto subiría o bajaría y mire **Unidades para
ganar igual**. Ejemplo con un margen de 30 %:

- **Sube 5 %** → *-14.3 %*: aunque pierda hasta ese porcentaje de unidades, gana
  lo mismo o más.
- **Baja 10 %** → *+50 %*: tendría que vender la mitad más solo para ganar igual.

El sistema **no propone un precio** ni cambia ninguno. Lo que pasó una vez es una
pista, no una regla: una promoción, un competidor o la falta de stock también
mueven las ventas.

## Pestaña Compras

Funciona igual que **Ventas**, pero con lo comprado: cierre estimado del mes,
próximos meses, rango probable y qué tan bien habría acertado.

- Suma las compras registradas y las **liquidaciones de compra**, y resta las
  **notas de crédito** de proveedores. Incluye todo lo que entra por Compras:
  mercadería, servicios y gastos.
- Va **sin IVA**. No es lo que hay que pagar en el mes: no toma en cuenta los
  plazos de crédito. Para eso está *Cuentas por Pagar*.
- Las compras suelen variar más que las ventas, así que el rango puede ser ancho.
  Una compra grande de una sola vez, como un vehículo o una máquina, lo mueve.

## Pestaña Precios de compra

Compara el precio de su **última compra** con el de la **compra anterior** a los
meses elegidos, al mismo proveedor. Son dos facturas reales, con su fecha, para
que pueda comprobarlo. La compra anterior se busca hasta 12 meses atrás.

| Lectura | Qué significa |
|---------|---------------|
| Subió / Bajó | El precio cambió al menos un 3 % |
| Sin cambio | Cuesta prácticamente lo mismo |
| Precio variable | Sube y baja casi en cada compra (energía, fletes, honorarios) |
| Cambio muy grande | Cuesta 3 veces más o menos. Suele ser otra presentación: una caja en vez de una unidad |
| Sin compra anterior | No hay con qué comparar en los 12 meses previos |

- **Paga de más al mes**: la diferencia de precio por las unidades que compra al
  mes. Con signo menos, paga de menos. Solo se calcula en *Subió* y *Bajó*.
- El precio es **por unidad, sin IVA** y con el descuento de la línea ya restado.
- La pestaña abre en **Subió**; los botones sobre la tabla muestran las otras
  lecturas. El **PDF** y el **Excel** llevan la lectura elegida.
- En **Personalizar** puede activar el código, el RUC del proveedor, las unidades,
  la compra al mes y el número de la última factura.

El producto se reconoce por **el nombre que trae la factura del proveedor**. Si el
proveedor cambia ese nombre, sale como *Sin compra anterior*. El mismo artículo
comprado a dos proveedores son dos filas: búsquelo por nombre para compararlos.

## Pestaña Nómina

Calcula cada mes con **las fichas de hoy** de los empleados, igual que lo haría
*Roles de Pago*, y le suma el promedio de lo que varía (horas extra, comisiones,
vacaciones) en los roles del último año. Muestra **solo totales**: en ningún lugar
sale el sueldo de una persona.

- **Sueldos e ingresos**: todo lo que gana el personal en el rol del mes, antes de
  descuentos. Incluye los décimos y los fondos de reserva que se pagan cada mes.
- **IESS de la empresa**: el aporte patronal y los fondos de reserva que se pagan
  por planilla. El aporte personal no, porque ya está dentro del sueldo.
- **Décimos por pagar**: los décimos **acumulados**, en el mes en que se pagan:
  el tercero en diciembre; el cuarto, en marzo (Costa y Galápagos) o en agosto
  (Sierra y Oriente).
- **Apartar para décimos**: lo que se acumula ese mes para los próximos décimos.
- **Parte de la venta**: sueldos, IESS y lo apartado para décimos, contra la venta
  pronosticada sin IVA. Los décimos van repartidos para que un mes de pago no
  parezca malo. Ejemplo: 25 % quiere decir que de cada $100 vendidos, $25 son nómina.

Un mes que ya tiene su rol mensual sale como **Rol generado** y usa ese rol; los
demás son **Estimado**.

**Próximos décimos** lista los de los 12 meses siguientes. Si el décimo ya se calculó
en su módulo, se usa ese valor (*Ya calculado*). Si aún no ha apartado nada, divida
el valor para los meses que faltan.

**Lo que costaron los roles pasados** muestra hasta 12 meses cerrados, para comparar.
Si la estimación se aparta un 15 % o más del último rol, un aviso lo dice.

No incluye utilidades, liquidaciones de quienes salen, la provisión de vacaciones y
desahucio ni contrataciones o aumentos futuros. Si aún no está cargado el salario
básico del próximo año, usa el vigente y lo avisa.

## Permisos

- **La pestaña Nómina nace oculta para los usuarios de nivel 1**, al revés que las
  demás. Un administrador se la habilita en *Permisos por módulo*, tarjeta **Acciones
  especiales — Pronósticos**, casilla **Ver la pestaña Nómina**; además necesita
  **acceso total** en Pronósticos. Los administradores la ven, salvo que un
  superadministrador se la quite.
- La comparación con la venta solo sale para quien ve las ventas de toda la empresa.
- Necesita el permiso de **Ver** del submódulo.
- Con **acceso total** se pronostica sobre las ventas de toda la empresa. Sin él,
  solo sobre las del vendedor vinculado al usuario (o las que él registró). En las
  dos pestañas de compras, sin acceso total solo cuentan las que el usuario registró.
- El administrador puede ocultar a un usuario de nivel 1 las pestañas **Ventas**,
  **Temporadas**, **Productos**, **Clientes**, **Precios de venta**, **Compras** y **Precios
  de compra**, y por separado la **Ganancia estimada** (también oculta el costo y el
  margen en Precios de venta, y la pestaña Precios de compra completa), en *Permisos por módulo*, tarjeta **Pestañas que puede ver**. Quien tiene oculta la
  *Rentabilidad* del Reporte de Ventas tampoco ve la ganancia aquí.
- También puede limitar los vendedores en **Vendedores que puede ver**.

## Reglas de negocio

- Los valores son **sin IVA** y solo de documentos de **producción**; las notas
  de crédito restan. Coinciden con los del *Reporte de Ventas* y, en Compras, con las bases
  del *Reporte de Compras*.
- Se usan hasta 48 meses. Un mes sin ventas cuenta como cero.
- Si hubo más de 6 meses seguidos sin vender, se usa solo lo posterior.
- Si la primera venta fue después del día 7, ese primer mes no se cuenta, porque
  está a medias.
- Se prueban varios métodos (promedios, tendencia y tendencia con temporadas) y
  se usa el que menos se equivocó con las ventas de su empresa. Su nombre aparece
  sobre la tabla.
- En Productos, un mismo código es un solo producto, también entre
  establecimientos. Las líneas sin código se juntan por su nombre. Se revisan los
  últimos 24 meses cerrados.
- En Clientes no se incluye al **consumidor final**. La cédula y el RUC de una
  misma persona cuentan como un solo cliente, también entre establecimientos. Se
  revisan los últimos 24 meses, incluido el mes en curso.
- En Precios de venta solo salen los productos vendidos en los últimos 6 meses cerrados. El
  costo es el promedio de esos meses.
- En Precios de compra no entran las notas de crédito ni de débito, ni los
  descuentos que el proveedor factura como una línea aparte. Si el mismo día se
  compró a dos precios, se usa el promedio.
- En Nómina solo cuentan los roles **mensuales** de producción, sin los borradores ni los
  anulados. Las quincenas y semanas no se suman aparte: ya están dentro del mensual.
- En Nómina, los descuentos, anticipos y préstamos no bajan el costo: solo cambian
  cuánto recibe el empleado.
- El décimo tercero estimado suma lo ganado de diciembre a noviembre y lo divide para
  12; en los meses sin rol usa el sueldo de la ficha. El cuarto usa el salario básico
  y los días trabajados.
- El pronóstico cambia al registrar o anular ventas o compras, porque se calcula en el
  momento.

## Integraciones con otros módulos

Lee las ventas y los costos del *Reporte de Ventas* (facturas, recibos, notas de
crédito e inventario) y las compras del *Reporte de Compras* (compras,
liquidaciones y notas de crédito). En Nómina, lee las fichas de *Empleados*, *Roles de Pago*,
*Décimo Tercero* y *Décimo Cuarto*. No genera asientos ni movimientos.

## Errores frecuentes

- **La pantalla está vacía al entrar o al cambiar de pestaña**: presione
  **Mostrar**.
- **Un producto que vendo hace meses sale como nuevo**: al comparar con el año
  anterior, es nuevo si entonces no se vendía. Compare con los meses anteriores.
- **Un cliente sale perdido y sí me compra**: revise los filtros. Con un vendedor
  o una categoría elegidos solo cuentan esas ventas, y puede que ahora compre con
  otro vendedor u otros productos.
- **Cambié un precio y no aparece**: aún no hay 3 meses cerrados después del
  cambio, o los descuentos lo compensaron y se cobró casi lo mismo.
- **Un producto muestra un cambio de precio que no hice**: suele venderse en
  unidades distintas (por caja y suelto) o cambió la proporción de descuentos.
- **Margen y Unidades para ganar igual salen con una raya**: el producto no tiene
  costo registrado, o con ese precio no quedaría ganancia.
- **«Todavía no hay historial suficiente para pronosticar»**: hay menos de 6 meses
  cerrados con esos filtros. Quite el vendedor o la categoría, o espere.
- **«No hay ventas en los últimos 3 meses cerrados»** o **«Las ventas son muy
  salteadas»**: no hay en qué apoyar una estimación seria.
- **Pedí 12 meses y salen 3 o 6**: es lo que permite el historial.
- **Un proveedor me subió el precio y no aparece**: revise *Sin compra anterior* (el
  proveedor cambió el nombre del producto), *Precio variable* y *Cambio muy grande*.
- **No veo la pestaña Precios de compra**: el administrador la tiene oculta para
  usted, o tiene oculta la ganancia.
- **No veo la pestaña Nómina**: pida a un administrador que se la habilite y revise que
  tenga acceso total en Pronósticos.
- **La nómina sale más baja de lo real**: un empleado sin período de trabajo vigente no
  entra en el cálculo, y uno sin sueldo casi no suma. El aviso dice cuántos son.
- **La nómina no coincide con el último rol**: revise si hubo ingresos o salidas, o si un
  sueldo cambió en la ficha. La estimación usa las fichas de hoy.
- **No aparece la ganancia**: falta costo en los productos (el aviso dice en
  cuáles) o el administrador la tiene oculta para usted.

## Historial de cambios

- **1.9** — Nuevo diseño de las pestañas, igual en todo el sistema.
- **1.8** (24-12-2026) — La pestaña **Precios** ahora se llama **Precios de venta**.
- **1.7** (24-12-2026) — Pestaña **Nómina**, visible solo para quien tenga permiso.
- **1.6** (24-12-2026) — Pestañas **Compras** y **Precios de compra**.
- **1.5** (24-12-2026) — El buscador muestra una lista de sugerencias para elegir.
- **1.4** (24-12-2026) — Buscador en **Productos**, **Clientes** y **Precios**.
- **1.3** (24-12-2026) — Pestaña **Precios**, con simulador para productos con costo.
- **1.2** (24-12-2026) — Pestaña **Clientes**.
- **1.1** (24-12-2026) — Pestaña **Productos**. Los datos salen solo al presionar **Mostrar**.
- **1.0** (24-12-2026) — Versión inicial: pestañas Ventas y Temporadas.
