---
titulo: Recorrido de usuarios
resumen: Dónde estaba cada usuario de la app móvil al registrar pedidos, facturas, cobros y demás, en un mapa y en una lista en orden de hora.
categoria: Reportes
ruta_modulo: modulos/recorrido-usuarios
tipo: modulo
visibilidad: todos
etiquetas: elegir paradas, seleccionar paradas, google maps, my maps, kml, exportar ruta, copiar recorrido, quien tiene movimientos, usuarios con movimientos, maximo 7 dias, recorrido, ruta del vendedor, ruta, seguimiento, rastreo, ubicacion, ubicación, gps, mapa, donde estuvo, donde estaba el vendedor, visitas, control de vendedores, control de campo, geolocalizacion, app movil, celular, lejos del cliente, ubicacion falsa, gps falso
version: 1.8
orden: 0
estado: activo
---

Muestra en un mapa y en una lista **dónde estaba un usuario de la app móvil
cada vez que registró algo**, en orden de hora. Por ejemplo: a las 10:30 creó un
cliente en un punto, a las 11:30 registró un pedido en el local del cliente 2 y
a las 12:10 cobró una factura en otro lugar.

## Qué es y para qué sirve

Sirve para controlar el trabajo de campo de vendedores, cobradores,
repartidores y técnicos que usan la app móvil.

El sistema **no sigue al usuario todo el tiempo**. Guarda la ubicación solo en
el momento en que el usuario guarda algo en la app, y con la app abierta. El
recorrido se arma uniendo esas paradas. Entre una parada y otra no se sabe por
dónde fue: la línea del mapa es en línea recta.

Las acciones que dejan parada son:

| Acción en la app | Aparece como |
|---|---|
| Crear un pedido, una factura, una proforma, una orden de servicio | Registro |
| Crear un cliente o un proveedor | Registro |
| Cobrar una factura | Cobro |
| Cargar una compra por número de autorización | Carga de compra |
| Pagar una compra | Pago |
| Confirmar una entrega de consignación | Entrega |
| Marcar asistencia | Asistencia |

Las entregas y la asistencia guardan su ubicación siempre, como antes. Las demás
acciones solo si la empresa lo activa.

## Requisitos previos

1. **Activar el registro de ubicación** en *Configuración de Empresa → pestaña
   Recorrido de usuarios → «Registrar la ubicación de las acciones de la app
   móvil»*. Sin esto la pantalla solo muestra entregas y asistencia. Esa
   pestaña solo aparece si algún usuario de la empresa tiene habilitada la app
   móvil (Usuarios del Sistema → App móvil).
2. **Avisar al personal.** La ubicación del celular es un dato personal: el
   empleado debe saber que se registra. La app además le muestra un aviso la
   primera vez.
3. **App actualizada** en cada celular. Las versiones anteriores de la app no
   envían la ubicación: sus paradas salen como «App sin actualizar».
4. Para que aparezcan las marcaciones de **asistencia** de un usuario, su ficha
   de empleado debe estar vinculada a su usuario del sistema.
5. Para la alerta **«Lejos del cliente»**, el cliente o proveedor debe tener su
   ubicación registrada en su ficha.

## Cómo se usa

1. Entre a **Recorrido de usuarios**.
2. Elija las fechas. Al cambiar **Desde**, **Hasta** se marca sola para completar
   7 días seguidos (sin pasar de hoy); puede acortarla. Si elige una **Hasta** más
   lejana, se mueve **Desde**. Si quiere, elija también el **Tipo** de acción.
3. Toque **Mostrar**. Con **Usuario = Todos** (así empieza si tiene acceso total)
   aparece la franja **Usuarios con movimientos**: el nombre de cada usuario que
   registró algo en esas fechas y cuántas paradas tiene. Toque un nombre para ver
   su recorrido. Al pasar el cursor se ve la hora de su última parada.
4. La pantalla ocupa todo el ancho: en la computadora el **mapa** va a la izquierda y la **lista** a la derecha, mitad y mitad, llenando el alto de la ventana (la lista tiene su propio desplazamiento). En el celular la lista va debajo del mapa.
   En el **mapa**, cada parada tiene un número en orden de hora y una línea las
   une. Toque un número para ver la hora, el documento, el cliente, la precisión
   y el enlace a Google Maps.
5. En la **lista**, toque una fila para centrar el mapa en esa parada; al tocar un número del mapa, la lista baja hasta su fila y la resalta.
6. Escriba en **Filtrar tabla...** para buscar dentro de la lista (documento, cliente, acción o alerta), sin volver a consultar.
7. Use los botones **PDF** y **Excel** de la lista para descargarla (se activan cuando hay un recorrido en pantalla). Si marca casillas en la lista, salen solo esas paradas; ver *Elegir paradas*.
8. **Limpiar** vuelve los filtros a hoy y a todas las acciones, y deja la pantalla vacía hasta tocar **Mostrar**.

### Llevar el recorrido a Google Maps

Con un recorrido en pantalla, el botón **Google Maps** (sobre el mapa) ofrece:

- **Abrir la ruta en Google Maps**: abre las paradas en orden, con la ruta por
  calles. Hay una opción por día. Google admite 11 puntos por ruta: si el día
  tiene más, sale dividido en tramos (cada uno empieza donde terminó el
  anterior). Las paradas seguidas en el mismo lugar cuentan como un solo punto.
- **Descargar todo para Google My Maps (KML)**: descarga un archivo con todas las
  paradas. En google.com/mymaps elija **Crear un mapa → Importar** y suba el
  archivo. Cada punto muestra la fecha, la acción, el documento y el cliente.

La ruta por calles es la que **sugiere Google**, no la que hizo el usuario. Las
paradas sin ubicación no se incluyen. El archivo lleva los mismos datos que el
Excel, también nombres de clientes: lo que se oculte en el Excel con
**Personalizar** tampoco sale en él.

### Elegir paradas

Marque la casilla de las paradas que quiere y use **PDF**, **Excel** o **Google
Maps**: salen solo esas. Junto a la lista se ve cuántas hay marcadas.

- **Sin ninguna marcada van todas.**
- La casilla del título marca todas las que se ven: escriba antes en **Filtrar
  tabla...** (un cliente, por ejemplo) para marcar solo ese grupo.
- En el PDF, los indicadores (paradas, sin ubicación, lejos y distancia) se
  calculan solo con las elegidas, y el título del PDF y del Excel lo indica.
- Una parada **sin ubicación** se puede marcar: sale en PDF y Excel, no en
  Google Maps.
- La selección se borra al tocar **Mostrar** o con **Google Maps → Quitar la
  selección**.

### Elegir las columnas (botón Personalizar)

Todo usuario ve el botón **Personalizar** junto al título: con **Solo para mí**
oculta columnas para sí mismo (sin poder mostrar lo que la empresa ocultó). Los
administradores (niveles 2 y 3), con **Toda la empresa**, deciden para todos qué columnas de la lista salen en
pantalla, en Excel y en PDF, y si el PDF va vertical u horizontal. Por defecto
la pantalla no muestra las coordenadas (el mapa ya las ubica) y el Excel y el
PDF sí. El número de parada solo existe en pantalla, porque es el del mapa.
Ver la guía *Personalizar reportes*.

Colores de los números: azul = registro, verde = cobro, morado = compra o pago,
naranja = entrega, turquesa = asistencia, rojo = tiene una alerta, gris (solo
en la lista) = sin ubicación.

## Campos del formulario

| Campo | Obligatorio | Qué significa |
|-------|-------------|---------------|
| Usuario | Sí | De quién es el recorrido, o **Todos** para ver quiénes tienen movimientos. Sin acceso total solo aparece usted. |
| Desde / Hasta | Sí | Días a consultar. Máximo 7 días por consulta: la otra fecha se ajusta sola. |
| Tipo | No | Todas las acciones, solo documentos de la app, solo entregas, solo asistencia o solo las paradas con alertas. |

Indicadores de la tarjeta:

| Indicador | Qué significa |
|---|---|
| Paradas | Acciones en el periodo. |
| Sin ubicación | Acciones guardadas sin coordenadas (permiso negado, GPS apagado, sin señal o app sin actualizar). |
| Lejos del cliente | Acciones hechas a más de la distancia configurada del cliente o proveedor. |
| Distancia aprox. | Suma en línea recta entre paradas. La distancia real recorrida es mayor. |

## Permisos

- **Ver**: entra al módulo.
- **Acceso total**: elige a cualquier usuario de la empresa y ve la franja *Usuarios con movimientos*. **Sin acceso
  total** solo ve su propio recorrido.
- Nivel 3 (superadministrador) ve a todos.
- Activar o desactivar el registro se hace en Configuración de Empresa.

## Reglas de negocio

- La ubicación se toma **solo con la app abierta**, nunca en segundo plano.
- La app empieza a buscar la ubicación al abrir el formulario, para que el
  usuario no espere al guardar. Al guardar espera como máximo 5 segundos.
- **Si el usuario niega el permiso o no hay señal, el documento se guarda
  igual** y la parada queda «sin ubicación» con el motivo. Con la opción
  **«Exigir la ubicación para guardar»**, la app no deja guardar sin ubicación.
- Un mismo documento deja **una sola parada**, aunque el guardado se reintente.
- **GPS simulado**: en Android, si la ubicación viene de una app que falsea el
  GPS, la parada se marca con esa alerta.
- **Lejos del cliente**: se compara con la ubicación registrada en la ficha del
  cliente o proveedor. La distancia de la alerta se elige en la configuración
  (100 m, 200 m, 500 m o 1 km; por defecto 200 m).
- Como todo reporte, muestra solo documentos de **producción**. Los documentos
  hechos en ambiente de pruebas no aparecen. Clientes, proveedores y asistencia
  no tienen ambiente y aparecen siempre.
- La hora de cada parada es la del celular en el momento de guardar.

## Integraciones con otros módulos

- **App móvil**: es la que envía la ubicación (ver la guía *App móvil*).
- **Configuración de Empresa → Recorrido de usuarios**: activa el registro y
  define las opciones.
- **Entregas de consignaciones** y **Control de asistencia**: sus ubicaciones se
  leen de sus propios registros.
- **Clientes / Proveedores**: su ubicación registrada alimenta la alerta «Lejos
  del cliente».

## Errores frecuentes

- **«Ningún usuario tiene movimientos en el periodo»**: nadie registró nada desde
  la app en esas fechas, la empresa no activó el registro, o los documentos se
  hicieron en ambiente de pruebas.
- **«El recorrido aún no está habilitado en la base de datos»**: falta una
  actualización del sistema. Avise al administrador.
- **Solo aparecen entregas y asistencia**: la empresa no activó el registro, o
  el usuario usa una versión anterior de la app.
- **Muchas paradas «Permiso de ubicación negado»**: el usuario no dio permiso.
  Se cambia en los ajustes del celular → CaMaGaRe → Ubicación → «Mientras se
  usa la app».
- **«Tu empresa exige registrar la ubicación para guardar»** en la app: está
  activa la opción de exigir la ubicación y el celular no la obtuvo. Hay que
  prender el GPS y dar el permiso.
- **No sale la asistencia del usuario**: su ficha de empleado no está vinculada
  a su usuario del sistema.
- **Un documento no aparece**: se hizo en ambiente de pruebas, o desde la web
  (la web no registra ubicación).

## Historial de cambios

- **1.8** (28-12-2026) — El PDF y el Excel también salen solo con las paradas marcadas.
- **1.7** (28-12-2026) — Casillas en la lista para elegir qué paradas se llevan a Google Maps o a My Maps.
- **1.6** (28-12-2026) — Botón **Google Maps**: abre la ruta del día en Google Maps y descarga todas las paradas para Google My Maps.
- **1.5** (28-12-2026) — Nueva franja **Usuarios con movimientos** y opción **Todos** en el filtro Usuario. Las fechas se ajustan solas al máximo de 7 días. La pantalla ya no carga datos hasta tocar **Mostrar**.
- **1.4** (12-12-2026) — El botón **Personalizar** lo tiene ahora todo usuario: con *Solo para mí* oculta columnas para sí mismo (sin poder mostrar lo que la empresa ocultó); los administradores eligen además *Toda la empresa*. También se pueden **ocultar filtros** de la tarjeta (un filtro oculto deja de filtrar); ver la guía *Personalizar un reporte*.
- **1.3** (05-12-2026) — Pantalla completa: mapa y lista lado a lado (50% cada uno) llenando el alto de la ventana; al tocar una parada en el mapa, la lista baja hasta su fila.
- **1.2** (05-12-2026) — Diseño de los demás reportes: tarjeta de filtros fija con botón **Limpiar**, botón **Personalizar** (columnas de pantalla, Excel y PDF y orientación del PDF), **Filtrar tabla** y botones PDF/Excel junto a la lista; al tocar una parada en el mapa se resalta su fila.
- **1.1** — La pestaña de configuración solo aparece si algún usuario de la empresa tiene habilitada la app móvil.
- **1.0** — Versión inicial: mapa y lista de paradas, alertas (sin ubicación,
  lejos del cliente, GPS simulado, asistencia sospechosa), PDF y Excel.
