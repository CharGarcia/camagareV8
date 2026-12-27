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
| IVA de la venta | No es ingreso del usuario: se descuenta en proporción a lo cobrado, salvo que active «con IVA» (`mf_perfil.con_iva`) |
| Retención o nota de crédito | No es dinero recibido: baja lo que falta por cobrar |
| Compra pagada | Gasto, en la fecha del pago |
| Compra pendiente | **Pago por vencer** |
| Compra personal | Valor completo, con IVA |
| Compra del negocio | Sin IVA cuando da crédito tributario, salvo que active «con IVA» |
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

### Cliente o proveedor fijo (27-12-2026)

`mf_enlaces_fijos` (`database/2026-12-29_mis_finanzas_fijos.sql`): cuenta siempre los documentos de ese tercero, con una
categoría. Orden: lo marcado en el documento, luego el fijo, luego el enlace. Al quitarlo, lo ya contado queda marcado
para no cambiar meses pasados. Sin su SQL, el módulo funciona igual y la opción no aparece.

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

### Ingresos seguros y posibles (hecho, 27-12-2026)

El mes típico usa solo el ingreso seguro: fijos, sueldo del rol y clientes «Contar siempre». Lo demás cuenta en su mes o se
muestra aparte. Sin ingresos seguros se usa la mediana de lo recibido. Lo posible es un recordatorio `cobrar`, sin tabla nueva.

### Propuesta: «¿Qué pasa si…?» con unir deudas e IA (27-12-2026: parte 1 hecha; parte 2 pospuesta por el usuario)

**Parte 1, sin IA: opción «Unir mis deudas en un préstamo».** Se marcan las deudas a cancelar y se escriben monto, tasa,
meses, gastos del préstamo nuevo y costo de cancelar antes. PHP compara seguir como hoy contra unirlas: cuota mensual, interés y
gastos hasta terminar, fecha final, semáforo y meses cortos. Veredicto: conviene (baja la cuota y el costo total), alivia el
mes pero cuesta más, o no conviene. Además da la tasa máxima y el plazo máximo con los que sigue conviniendo.

**Parte 2, con IA: escribirlo con sus palabras.** La IA identifica qué quiere hacer, pregunta lo que falte, pide el cálculo a
PHP con herramientas de solo lectura (`IaProviderHerramientasInterface`) y explica el resultado.
- La IA no calcula ni registra nada; las cifras de la pantalla las pone PHP, no el texto de la IA.
- Se envía: ingresos y gastos del mes por categoría, y saldo, tasa y cuota de cada deuda como «Deuda 1», «Deuda 2». No se envía
  nombre, cédula, correo, bancos, clientes ni proveedores. Permiso previo, que se puede retirar.
- Clave de CaMaGaRe, no la de la empresa: así el empleador no ve nada. La conversación no se guarda; del consumo solo queda el costo.
- Tope de consultas por persona y tope mensual en dólares, como el asistente de Estados Financieros.

## 6. Datos

Tablas nuevas, por `id_usuario`, con los campos de auditoría de CLAUDE.md §5:

| Tabla | Guarda |
|---|---|
| `mf_perfil` | En la fase 4, el permiso de IA. `reserva` ya no se usa: pasó a `mf_cuentas` |
| `mf_cuentas` | Lo que tiene hoy en cada cuenta: para gastar o de ahorro. Sin números de cuenta |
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

## 10. Cuenta personal desde la app (PROPUESTA, sin aprobar ni programar)

Decidido por el usuario el 27-12-2026: las personas nuevas se registran en la app, reciben solo Mis Finanzas y
es **gratis**. Descartado: agregarles un superadministrador para pasar la regla de equipos de Apple (CLAUDE.md §13).

### Registro e ingreso

1. En la pantalla de ingreso, «Crear cuenta personal»: nombre, correo y clave (mínimo 8), aceptación de la
   política de privacidad y declaración de ser mayor de edad.
2. Código de 6 dígitos al correo (10 minutos, 5 intentos, límite de envíos por correo e IP). La cuenta se crea
   al confirmar el código, no antes.
3. **No se pide cédula**: es única en `usuarios`, así que cualquiera podría ocupar la de otra persona e impedir
   que su empresa la invite. La cuenta entra con su **correo**; las de empresa siguen entrando con su cédula.
4. Si el correo ya existe, la pantalla responde igual y el aviso va al correo, para no revelar quién tiene cuenta.
5. «Olvidé mi clave» con el mismo código.

### Cuenta y permisos

- `usuarios.cuenta_personal` (boolean): nivel 1, sin `empresa_asignada`, con `puede_app_movil`. Precedente:
  `solo_red`.
- Lista blanca en la API: con `cuenta_personal` y sin empresa solo responden `auth` y `mis-finanzas`. El permiso
  de Mis Finanzas sale de la marca, no de `modulos_asignados` (que exige empresa).
- Al inicio funciona solo en la app; en la web el ingreso lo explica.
- Sin empresa no se muestran los enlaces con ventas, compras y rol.
- Si una empresa la invita después, conserva la misma cuenta y sus datos, y desde ahí rigen las reglas de empresa,
  incluida la de equipos en iPhone. Revisar el flujo de invitación: el correo también es único.
- No se muestran precios, planes ni invitaciones a contratar.

### Eliminar la cuenta

- Dentro de la app, con confirmación y clave, y en una página web pública (Google pide también un enlace web).
- Borra **físicamente** las filas `mf_*` y deja el usuario anónimo e inactivo. Es una excepción a la eliminación
  lógica (CLAUDE.md §5) que requiere aprobación: las tiendas exigen borrar los datos, no solo ocultarlos.
- Solo aplica a cuentas personales sin empresa.

### Tiendas

- `validarEquipoRealParaIOS()` no se toca: una cuenta personal no tiene empresa que validar. Ese caso se permite
  de forma expresa solo para `mis-finanzas`.
- Android primero. En iPhone, el registro va en una versión enviada a revisión y explicada en las notas; no se
  activa después desde el servidor ni con una actualización directa.
- Faltan: política de privacidad pública que cubra datos financieros personales, y las declaraciones de datos en
  App Store Connect y Play Console.

### Orden

| Paso | Entrega |
|---|---|
| 3a | API y pantallas de Mis Finanzas en la app, para los usuarios actuales |
| 3b | Cuenta personal: registro, ingreso con correo, recuperar clave y eliminar cuenta |
| 3c | Publicación en Android y luego envío a Apple |

### Por aprobar

1. Entrar con correo y no pedir cédula.
2. Borrado definitivo de los datos al eliminar la cuenta.
3. Cuenta personal solo en la app al inicio.

## 11. Recordatorios (HECHO el 27-12-2026)

Código: `mf_recordatorios` (`database/2026-12-30_mis_finanzas_recordatorios.sql`), `MisFinanzasService`
(sección Recordatorios), `MisFinanzasAvisoService` (correo) y `ContadoresNavbarService::contadorMisFinanzas()`.
Lo decidido al programar: el aviso de la barra solo sale en empresas donde el usuario puede abrir el módulo; las
ventas enlazadas vencidas cuentan como un solo aviso; la barra y el correo usan el mismo número (`avisosHoy()`);
«Hecho» con registro reutiliza `guardarMovimiento()` en la misma transacción.

Pedido del usuario el 27-12-2026: recordar que debe facturar a un cliente el próximo mes, cobrar a alguien o pagar.

- **Tipos**: facturar, cobrar, pagar y otro. Datos: qué, a quién (texto libre), valor opcional, fecha, repetición
  (una vez, cada mes, cada año) y días de anticipación (0, 1, 3 o 7).
- **Al cumplirlo**: «Hecho». En cobrar y pagar pregunta si registra el ingreso o el gasto, con el valor y la fecha
  reales. Si se repite, pasa solo a la siguiente fecha. También «Recordar después» y «Eliminar».
- **Facturar** solo recuerda: no crea ni emite la factura.
- **Cálculo**: igual que lo enlazado. Lo pendiente de pagar suma en lo que sale del mes; lo pendiente de cobrar se
  muestra, pero no es dinero disponible. Facturar no suma.
- **Sin duplicar**: los fijos, las cuotas y las compras y ventas enlazadas ya tienen fecha y entran al mismo aviso;
  no hay que crearles un recordatorio.
- **Dónde**: pestaña «Recordatorios», tarjeta en «Mi situación» y aviso en la barra superior con los vencidos y los
  de hoy. Es personal, sin importar la empresa activa.
- **Correo**: apagado hasta que el usuario lo active. Uno al día, por `cron_runner.php`, al estilo de
  `TareaRecordatorioService`. Dice cuántos tiene, **sin nombres ni valores**: sale de un buzón de CaMaGaRe que
  otras personas pueden leer.
- **App**: las notificaciones del celular van con la fase 3 (piden permiso nuevo y `expo-notifications`).
- **Datos**: tabla `mf_recordatorios`, por `id_usuario`, y la preferencia de correo en `mf_perfil`. SQL nuevo.
- No se usa Tareas y Obligaciones: se comparte con responsables y clientes, y esto es privado.
