# Mis Finanzas — Diseño

> Documento de diseño para revisión. **No es el manual del usuario** y no se publica en
> `/documentacion`. Fecha: 27-12-2026. Estado: **aprobado por el usuario el 27-12-2026; fases 1 (web) y 2 (enlaces y próximos meses) construidas; fases 3 y 4 pendientes.**
> Reemplaza la versión anterior del mismo día, que proponía una app y cuentas aparte: el usuario
> aclaró que es **un módulo más del sistema, que también esté en la app CaMaGaRe actual**.

## 1. Qué es

Un módulo donde cada usuario anota sus ingresos, gastos, préstamos, tarjetas y pagos, y el sistema:

1. le dice **cómo están sus finanzas**;
2. le **sugiere valores** para cada gasto;
3. le dice **qué pasaría** si hace un gasto nuevo, antes de hacerlo;
4. puede tomar solo sus **facturas de venta** y sus **compras** ya registradas en CaMaGaRe.

Ruta `modulos/mis-finanzas`, con el usuario, los permisos y la API que ya existen.

## 2. Pantallas

| Pestaña | Contenido |
|---|---|
| **Mi situación** | Semáforo, resultado del mes, valores sugeridos y vencimientos próximos |
| **Movimientos** | Ingresos y gastos, únicos o fijos cada mes. Los enlazados se distinguen con un ícono |
| **Deudas** | Préstamos, tarjetas y compras diferidas: cuotas, interés, saldo y orden de pago sugerido |
| **¿Qué pasa si…?** | Simulador |
| **Próximos meses** | Proyección a 3, 6, 12 y 24 meses |
| **Enlaces** | Qué ventas y compras de CaMaGaRe se incluyen |

### 2.1 Se empieza sin configurar nada

Decisión del usuario (27-12-2026): no se pide un registro inicial de ingresos ni gastos. La persona anota
**de hoy en adelante** y el sistema recalcula con cada registro, cambio o eliminación.

- La situación se **calcula al consultarla**, no se guarda: también se corrige sola si se anota algo con
  fecha pasada.
- El saldo inicial, los gastos fijos y las deudas anteriores son opcionales y se agregan en cualquier momento.
- Al anotar un arriendo, sueldo o cuota se pregunta una vez «¿se repite cada mes?». En la fase 2, si
  al mes siguiente aparece uno parecido sin marcar, se sugiere hacerlo fijo.

**Lo que se muestra depende de lo que se sabe**, para no alarmar con datos incompletos:

| Datos | Qué se muestra |
|---|---|
| Solo gastos, sin ingresos | Cuánto lleva gastado y en qué. Sin semáforo: «Anota tu ingreso para saber cómo estás» |
| Primer mes con ingresos y gastos | Semáforo y valores sugeridos **preliminares**, con los días registrados |
| Un mes completo | Semáforo y valores sugeridos normales |
| Tres meses o más | Tendencias, comparación entre meses y proyección más confiable |

- El mes en curso no se multiplica por los días que faltan: un arriendo pagado el día 2 no se repite.
  Se suma lo registrado más los fijos que aún no llegan.
- Si el simulador necesita un dato que falta, pide **solo ese dato** y permite usarlo sin guardarlo.

## 3. Enlace con ventas y compras

### 3.1 Lo que ya existe y se aprovecha

- Cada cobro queda unido a su factura (`ingresos_detalle`, tipo `FACTURA` o `RECIBO`) y cada pago a su
  compra (`egresos_detalle`, tipo `COMPRA` o `LIQUIDACION`). Se sabe cuánto se cobró o pagó y cuándo.
- **Las compras ya se pueden marcar como «gasto personal» con su rubro** (vivienda, salud, educación,
  alimentación, vestimenta, turismo): `compras_cabecera.deducible` y `rubro_gasto_personal`. Esas
  compras entran directo con su categoría, sin volver a clasificarlas.

### 3.2 Cómo lo configura el usuario

Por cada empresa a la que tiene acceso:

| Opción | Ventas | Compras |
|---|---|---|
| **No enlazar** (por defecto) | — | — |
| **Elegir una por una** | Marca las facturas que son ingreso suyo | Marca las compras que son gasto suyo |
| **Automático desde una fecha** | Todas las que puede ver | Solo las marcadas como gasto personal, o todas |

Cualquier documento enlazado se puede excluir.

### 3.3 Qué valor se toma

| Caso | Mis Finanzas |
|---|---|
| Factura cobrada | Ingreso, en la fecha y por el monto del **cobro** |
| Factura pendiente | **Ingreso esperado** en su vencimiento; no cuenta como dinero disponible |
| Cobro parcial | Lo cobrado es ingreso; el saldo queda como esperado |
| IVA de la venta | No es ingreso del usuario: se descuenta en proporción a lo cobrado |
| Retención o nota de crédito | No es dinero recibido: baja lo que falta por cobrar |
| Compra pagada | Gasto, en la fecha del pago |
| Compra pendiente | **Pago por vencer** |
| Compra personal | Valor completo, con IVA |
| Compra del negocio | Sin IVA cuando da crédito tributario |
| Documento anulado o eliminado | Desaparece solo |

### 3.4 Reglas

- **Se enlaza, no se copia.** Se guarda la referencia y el valor se lee del documento. Si cambia, cambia
  aquí. Mis Finanzas **nunca** modifica una venta, compra, ingreso ni egreso.
- **Sin duplicados**: un documento se enlaza una vez por usuario. Si se anota a mano un ingreso con monto
  y fecha parecidos a uno enlazado, el sistema avisa.
- **Permisos**: solo se ofrecen documentos que el usuario puede ver (permiso del módulo, registros
  propios y vendedores visibles, con `AlcanceRegistros`). Si pierde el acceso, dejan de sumar.
- **Solo producción** (`tipo_ambiente = '2'`), como los reportes.
- **Persona natural o sociedad**: en una sociedad, las ventas son de la empresa, no del usuario. El
  sistema lo advierte y sugiere registrar el sueldo o las utilidades recibidas.
- Un empleado que factura para la empresa tampoco debe tomar esas ventas como suyas: por eso el enlace
  nace apagado.

### 3.5 Tipo de ingreso

No se pregunta al entrar. Al anotar cada ingreso se elige de dónde viene: sueldo, ventas o facturas,
trabajo ocasional u otro. Una persona puede tener varios a la vez.

### 3.6 Enlace con el rol de pagos (fase 2)

El sistema busca la **cédula del usuario** entre los empleados activos de todas las empresas y, si
coincide, le ofrece registrar solo su sueldo. Al aceptar:

- Con cada rol **pagado** entra el neto como ingreso, en su fecha de pago; también quincenas, décimos y
  utilidades. De los préstamos de la empresa se muestra lo que falta por descontar, solo informativo: la
  cuota ya viene descontada del neto.
- **La coincidencia de cédula solo sugiere, no autoriza**: cada usuario escribe su cédula al registrarse
  y nadie la comprueba, así que otra persona podría poner la de un compañero y ver su sueldo.
- **Confirmación**: código enviado al correo de la **ficha del empleado** (no tiene que ser igual al del
  usuario; se muestra oculto en parte). Nunca se envía a un correo que escriba el usuario ni al de su
  cuenta si es distinto.
- **Si no se puede usar ese correo** (sin acceso, vacío, equivocado o compartido por varios empleados),
  la solicitud va a la empresa: quien administra los empleados ve nombre, cédula y usuario, y aprueba o
  rechaza. La empresa nunca ve las finanzas de la persona.
- El vínculo se guarda en `mf_vinculos_rol`, no en `empleados.id_usuario_sistema`: ese campo cambiaría quién
  figura como creador de las marcaciones de asistencia.
- Mientras tanto el sueldo se anota a mano. Al enlazar, se avisa si uno anotado coincide con uno del rol.

## 4. Cálculo

Matemática pura en PHP, sin base de datos, como `PronosticoCalculo`, con prueba propia.

### 4.1 Semáforo

| Indicador | Verde | Amarillo | Rojo |
|---|---|---|---|
| Resultado / ingreso | 10 % o más | 0 a 10 % | negativo |
| Cuotas y tarjetas / ingreso | hasta 30 % | 30 a 40 % | más de 40 % |
| Reserva (meses de gasto) | 3 o más | 1 a 3 | menos de 1 |

Manda el peor, y siempre se dice cuál fue. Si los ingresos varían, se usa la mediana de 6 meses.

### 4.2 Valores sugeridos

1. Los compromisos (arriendo, cuotas) no se tocan.
2. Se calcula cuánto falta para llegar a cero y luego para ahorrar 10 %.
3. Se reparte primero en lo prescindible y después en lo ajustable, con un mínimo por categoría.
4. Si no alcanza, se dice con claridad y se propone un plan para las deudas.

### 4.3 Ejemplo de prueba

Ingreso 1.000; arriendo 500, mercado 200, cuotas 200, pasajes 50, tarjetas 300.

| | Sin bicicleta | Bicicleta de 600 a 6 meses sin interés |
|---|---|---|
| Resultado mensual | −250 | −350 |
| Falta en 6 meses | 1.500 | 2.100 |
| Cuotas y tarjetas / ingreso | 50 % | 60 % |
| Semáforo | Rojo | Rojo |

### 4.4 Reglas que evitan errores

- Comprar con tarjeta es gasto; **pagar** la tarjeta no lo es otra vez.
- De una cuota, el interés es gasto y el capital baja la deuda. En la caja del mes cuenta completa.
- Recibir un préstamo no es un ingreso.
- El simulador no guarda nada hasta que el usuario pulsa «Sí la compré».

### 4.5 Plan para atacar las deudas

El plan depende de la etapa en que está la persona; el sistema muestra solo el paso siguiente:

| Etapa | Condición | Qué recomienda |
|---|---|---|
| 1. Frenar | Gasta más de lo que gana | No tomar otra deuda y cerrar el faltante con los valores sugeridos |
| 2. Cumplir | No alcanza para todas las cuotas | Cubrir primero lo esencial y negociar plazos **antes** de atrasarse |
| 3. Protegerse | Sin reserva | Juntar una reserva pequeña para no volver a la tarjeta |
| 4. Atacar | Le sobra dinero | Poner el sobrante en una deuda y, al terminarla, pasar toda su cuota a la siguiente |

- Se comparan **avalancha** (mayor interés primero) y **bola de nieve** (menor saldo primero).
- **Refinanciar o unificar**: se compara el **costo total**, no solo la cuota. Una cuota menor con más
  plazo puede salir más cara, y se dice.
- Si falta la tasa de una deuda, se pide; no se supone.

Ejemplo de prueba (interés mensual = tasa anual / 12): tarjeta 1.200 al 16 % con pago de 60; préstamo
2.500 al 12 % con pago de 120; almacén 400 al 10 % con pago de 40.

| | Solo los pagos actuales | 50 más, avalancha | 50 más, bola de nieve |
|---|---|---|---|
| Meses para terminar | 24 | 17 | 17 |
| Interés total | 542,05 | 394,78 | 401,62 |
| Primera deuda terminada | mes 11 | mes 11 | mes 5 |

### 4.6 Ideas para mejorar los ingresos

Primero se calcula **cuánto falta** (para el equilibrio, una meta o una deuda) y luego de dónde podría salir:

| Fuente | Sugerencia | Base existente |
|---|---|---|
| Facturas vencidas | Cobrar primero las de mayor monto | Cuentas por cobrar |
| Clientes que dejaron de comprar | Contactarlos | `PronosticoCalculo::ritmoCliente()` |
| Productos con mejor margen | Impulsarlos (solo si el costo está registrado) | Pronósticos |
| Precios | Revisar los que no cambian hace tiempo o ya no dejan margen | `cambioPrecio()`, `equilibrio()` |
| Meses fuertes | Prepararse con tiempo | `temporadas()` |
| Persona sin ventas | Traducir el faltante a algo concreto: horas extra, trabajo adicional, vender lo que no usa | Lo que la persona indique |

- Las del negocio exigen los permisos de esos módulos y el enlace de ventas activo.
- Siempre como «si logras X, tu situación queda en Y». **Nunca** se promete un ingreso, ni se sugieren
  inversiones, apuestas o préstamos como ingreso.
- Con IA, y solo si la persona cuenta qué sabe hacer, el asistente puede dar ideas a su medida.

Fases: el plan de deudas va en la 1; las ideas de ingresos por ventas, en la 2; las de IA, en la 4.

## 5. Asistente con IA

Reutiliza `app/Services/Ia/` y los créditos existentes. PHP calcula y la IA explica. Se pide permiso antes
de enviar datos y no se mandan cédula, clientes ni proveedores. El módulo funciona completo sin IA.

## 6. Datos

Tablas nuevas, por `id_usuario`, con los campos de auditoría de CLAUDE.md §5:

| Tabla | Guarda |
|---|---|
| `mf_perfil` | Ahorros disponibles (opcional). En la fase 4, el permiso de IA |
| `mf_categorias` | Generales (`id_usuario` vacío) y propias, con tipo: fija, ajustable o prescindible |
| `mf_movimientos` | Ingresos, gastos y pagos de deudas |
| `mf_fijos` | Los que se repiten cada mes |
| `mf_deudas` | Préstamos, tarjetas y compras a cuotas. Las cuotas y el saldo se **calculan**; no se guardan |
| `mf_enlaces` | Fase 2. Por usuario y empresa: modo y fecha de inicio de ventas, compras y rol |
| `mf_enlaces_documentos` | Fase 2. Documento incluido o excluido y su categoría; único por usuario y documento |
| `mf_vinculos_rol` | Fase 2. Comprobación de que el usuario es ese empleado: código o aprobación |

Las metas de ahorro (`mf_metas`) se crean cuando se construya esa función.

**Privacidad**: cada usuario ve solo lo suyo; ni el administrador ni el superadministrador lo ven en el
sistema. `log_sistema` registra la acción, sin montos ni descripciones.

**Excepciones a CLAUDE.md**: §4, las tablas `mf_*` usan `id_usuario` y no `id_empresa`; §6, el nivel 3 no
ve estos datos ni aplica «acceso total».

## 7. App móvil

Las mismas funciones en la app CaMaGaRe actual, por `/api/v1/mis-finanzas`. Requiere versión nueva en las
tiendas. No cambia la regla de equipos en iPhone ni agrega pagos (CLAUDE.md §13).

## 8. Fases

| Fase | Entrega | Tiempo de Claude |
|---|---|---|
| 1 | Módulo web: movimientos, deudas, situación, valores sugeridos y simulador | 2 a 3 horas |
| 2 | Enlace con ventas y compras, y próximos meses | 1 a 2 horas |
| 3 | App móvil | 1 a 2 horas |
| 4 | Asistente con IA y avisos | cerca de 1 hora |

No incluye las pruebas del usuario ni la revisión de las tiendas.

## 9. Decisiones aprobadas (27-12-2026)

1. Finanzas privadas por usuario, con las dos excepciones de §6.
2. Ventas: se cuenta lo **cobrado**, sin IVA; lo pendiente, como ingreso esperado.
3. Compras: por defecto, solo las marcadas como gasto personal.
4. Enlace apagado hasta que el usuario lo active.
5. Umbrales del semáforo.
