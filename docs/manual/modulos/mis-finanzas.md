---
titulo: Mis Finanzas
resumen: Anote lo que gana, gasta y debe. El sistema le dice cómo está, qué valores ajustar y qué pasaría si hace un gasto nuevo. Solo usted ve su información.
categoria: Finanzas personales
ruta_modulo: modulos/mis-finanzas
tipo: modulo
visibilidad: todos
etiquetas: consolidar deudas, una sola deuda, cuanto prestamo necesito, con iva, sin iva, ingresos fijos, ingresos variables, honorarios, ingresos extra, finanzas personales, mis finanzas, planificador financiero, presupuesto personal, presupuesto familiar, gastos personales, mis gastos, mis ingresos, sueldo, deudas, prestamos personales, tabla de amortizacion, prestamo hipotecario, biess, seguro de desgravamen, capital reducido, tarjeta de credito, compra a cuotas, diferido, puedo comprar, me alcanza, no me alcanza la plata, ahorro, fondo de emergencia, semaforo financiero, salir de deudas, que deuda pagar primero, refinanciar, simulador de compra, privacidad, enlazar facturas, enlazar ventas, enlazar compras, enlazar rol de pagos, mi sueldo automatico, codigo rol de pagos, proximos meses, proyeccion personal, cuanto me va a faltar, ganar mas, mejorar ingresos, clientes que dejaron de comprar, buscar empresa, enlazar por mes, factura recurrente, cliente fijo, proveedor fijo, contar siempre, recordatorios, recordar pago, recordar cobro, recordar facturar, aviso de pago, me deben, quien me debe, lista de deudores, clientes que me deben, correo diario, confirmar pago, recomendaciones, consejos, saldo a favor, saldo en contra, que hago con lo que me sobra
version: 1.41
orden: 1
estado: activo
---

**Mis Finanzas** es para su dinero, no para el de la empresa. Usted anota lo que recibe, gasta y debe, y el
sistema le dice cómo está, qué puede mejorar y qué pasaría si hace un gasto nuevo.

## Quién puede ver mi información

**Solo usted.** Ni el administrador de la empresa ni el superadministrador ven sus finanzas en el sistema. El
historial de acciones guarda que hubo un registro, pero no los valores ni las descripciones.

Sus datos son los mismos aunque cambie de empresa. Para abrir el módulo necesita tener el permiso en la
empresa que está usando.

## Cómo se empieza

No hay que configurar nada ni llenar meses anteriores: anote **de hoy en adelante**.

1. Presione **+ Ingreso** o **+ Gasto**.
2. Escriba el valor y elija de dónde viene o en qué lo gastó.
3. En un gasto, en **¿Se repite?** elija **Cada mes** (arriendo) o **Cada quincena** (empleada que se paga dos veces). En un
   ingreso, elija arriba cuál es: vea **Ingresos fijos y otros ingresos**.

**Cada quincena**: escriba el valor de **una** quincena. Con fecha 15 se repite el 15 y el último día del mes; con otra
fecha, ese día y quince días después o antes. Quedan dos registros en **Se repiten cada mes**, uno por pago: cada
uno se confirma, se modifica o se deja de repetir por separado. Si la registra después del 15, la primera quincena de este
mes sale en **Por confirmar**; si no le toca, presione la **x**. Si cambia el valor, cámbielo en los dos.

**Algo que empieza después**: si elige una **fecha futura**, por ejemplo el próximo 15, se elige **Cada mes**
solo (puede cambiarlo a **Cada quincena**) y el registro queda **programado**, sin contarse todavía como pagado o recibido. Cuando llegue ese mes saldrá
en **Por confirmar**, y desde ese mes se suma en **Próximos meses**. Lo verá en **Movimientos → Se repiten cada
mes**. Puede ser hasta dentro de dos años.

Todo se recalcula con cada registro, también si corrige, elimina o anota algo con fecha pasada.

## Ingresos fijos y otros ingresos

Al presionar **+ Ingreso** elija una opción:

| Opción | Para qué | Cómo cuenta |
|---|---|---|
| **Ya lo recibí** | Un servicio que le pagaron, una venta | Solo en su mes |
| **Fijo cada mes** | Sueldo, honorarios, arriendo que cobra | Todos los meses. Es la base del semáforo |
| **Puede que lo reciba** | Un servicio que se puede dar o no | No se suma hasta que marque **Ya lo recibí** |

**Ejemplo**: gana 1.000 de honorarios fijos, gasta 1.150, ya cobró 200 por un servicio y espera 300 de otro. En **Su mes** y
en **Mi mes** verá tres líneas: solo con lo fijo le faltan 150; con lo que ya recibió le quedan 50; si además recibe lo que
espera, le quedarían 350.

- **Lo que puede darse** está en **Mi mes → Puede que lo reciba**. Presione el visto cuando lo reciba, o la **x** para quitarlo
  o pasarlo al mes siguiente. También queda como recordatorio de cobro, y le avisa ese día.
- **El semáforo, Próximos meses y ¿Qué pasa si…?** usan solo sus ingresos fijos, para no comprometer dinero que no es seguro.
  Lo que suele recibir de otros ingresos se muestra aparte, cuando ya tiene un mes completo.
- **También cuentan como fijos** el sueldo de su rol enlazado y las ventas de clientes marcados con **Contar siempre** en **Enlaces**.
- **Si no tiene ningún ingreso fijo**, se usa lo que suele recibir en un mes.

## Qué muestra Mi situación

| Lo que ha registrado | Qué muestra |
|---|---|
| Solo gastos | Cuánto lleva gastado. Sin semáforo, hasta que anote un ingreso |
| Primer mes con ingresos y gastos | Semáforo y valores sugeridos **preliminares** |
| Un mes completo o más | Semáforo y valores sugeridos con el promedio de sus meses |

La tarjeta de arriba queda siempre visible, con el resumen del mes, lo que debe y lo que tiene hoy. A la derecha
del resumen están los botones **Ingreso** y **Gasto**.

- **Cómo está hoy**: el semáforo y sus gráficos. Tres medidores con el valor ideal de cada uno; en qué se va su dinero en
  un mes normal (gastos, cuotas y lo que le queda); y, desde el segundo mes, lo que entró y salió cada mes. Pase el
  mouse o toque una barra para ver los valores. En la lista de cada gráfico elija el tipo: barras o velocímetros; una
  barra, dona o barras separadas; columnas, líneas o solo lo que quedó. Se recuerda en ese navegador.
- **Su mes**: cómo va y cómo cerraría el mes. **Hasta hoy** es lo registrado; **Falta**, lo que está por confirmar
  más lo que suele recibir y gastar según sus meses anteriores (desde que complete un mes); **Aproximado del mes**, la
  suma. En cada gasto verá cuánto pagó y cuánto falta. En la tarjeta de arriba, los valores no incluyen esa estimación.
- **Para atender hoy**: lo que toca hoy o ya venció: por confirmar, recordatorios y ventas enlazadas vencidas. Son los
  mismos avisos que cuenta el ícono de la barra. Lo que vence después sale en **Por confirmar más adelante**.
- **Por confirmar**: sueldos, gastos fijos y cuotas que tocan. Presione **Ya lo pagué** o **Ya lo recibí** y
  queda registrado con ese valor, sin abrir otra ventana. Si el valor o la fecha fueron distintos, presione el
  lápiz. Para rechazarlo, presione la **x**:
  - **Sueldo o gasto fijo**: ese mes no ocurre. Para deshacerlo, abra ese registro en **Movimientos**.
  - **Compra enlazada**: deja de contarse aquí; la compra no cambia. Para volver a contarla, márquela en
    **Enlaces → Revisar**.
  - **Cuota de una deuda**: se sigue debiendo, así que le ofrece cambiar la fecha del próximo pago.
  - Mientras no lo confirme ni lo rechace, el sistema supone que sí ocurre. Las compras enlazadas se marcan
    solas al registrar el pago en CaMaGaRe.
- **Ventas por cobrar**: lo que le deben sus ventas enlazadas. **Ver quiénes** abre la lista de clientes, primero los más
  vencidos; presione uno para ver sus facturas y recibos. Puede buscar o ver solo lo vencido. La lista muestra lo que
  debe cobrar, con IVA; la tarjeta, con IVA o sin IVA, según **Ver mis ventas y compras con IVA**.
- **Próximos meses**: una tarjeta por mes con lo que entra, sale, le queda y va acumulando. Elija ver 3, 6, 12 o
  24. Son los mismos valores de la pestaña **Próximos meses**.
- **Recordatorios**: los que debe atender hoy, los vencidos y los que pidió con anticipación.

## Mis cuentas: cuánto tengo y si me alcanza

En **Mi situación → Mis cuentas** presione **Agregar** y escriba cuánto tiene hoy en cada una: banco, cooperativa o
efectivo. Indique si es **Para gastar** o **Ahorro para emergencias**. Solo pide un nombre y un valor: no escriba números de
cuenta ni claves.

| Qué ve | Cómo se calcula |
|---|---|
| **Tiene para gastar hoy** | El saldo que escribió, más lo que anotó después. No incluye los ahorros |
| **Cerraría el mes con** | Lo anterior, más lo que falta recibir, menos lo que falta pagar y lo que suele gastar |
| **No le alcanzaría** | El primer día, de los próximos 30, en que se quedaría sin dinero, y cuánto le faltaría |
| **Puede gastar hasta** | Lo que puede usar sin quedarse corto en 30 días, aparte de lo previsto. No cuenta los ingresos aproximados |

- **Actualizar**: hágalo una vez por semana. No tiene que decir de qué cuenta salió cada gasto. Después de 7 días le recuerda
  revisar los saldos.
- **Si el saldo no coincide** con lo que anotó, le dice cuánto falta o sobra y puede anotarlo ahí mismo, sin que cambie el
  saldo.
- Comprar con **tarjeta de crédito** no baja el saldo; pagarla, sí.
- **Ventas y compras enlazadas**: se suman sin IVA o con IVA, como lo haya elegido en **Enlaces**. Las cobradas o pagadas el mismo día en que actualizó se dan por incluidas.
- Lo que tenía en **Ahorros** pasó a ser una cuenta de ahorro. Los ahorros se usan en el semáforo y en los consejos.
- **Próximos meses** parte de lo que tendría al cerrar este mes, más sus ahorros.
- El sistema no se conecta con su banco ni mueve dinero.

## Mi mes: lo que entra y lo que sale

En la pestaña **Mi mes** está todo lo que compone el mes, en dos listas: **Entra** y **Sale**. Cada línea dice si ya lo
**recibió o pagó**, si **falta** y cuándo, o si es **aproximado** según sus meses anteriores.

- En **Entra**, la columna **Fijo mensual** muestra un **visto verde** si el ingreso es fijo y una **x roja** si no lo es.
- **Entra** separa los **Ingresos fijos**, que recibe todos los meses, de los **Otros ingresos**, que solo entraron ese mes. Cada
  grupo tiene su total. En cada ingreso puede:
  - **Marcar como fijo**: se repetirá cada mes por ese valor. Si es de una venta enlazada, deja fijo al cliente, con todas sus
    ventas, igual que **Contar siempre** en **Enlaces**.
  - **No es fijo**: elija **Nunca fue fijo** para pasarlo a **Otros ingresos**, o **Hasta este mes** si dejará de recibirlo.
  - **Editar**: cambia el valor, la fecha o la descripción, o lo elimina. Los enlazados solo se ven, con la opción de no contarlos:
    se corrigen en su módulo. El sueldo de su rol siempre es fijo.
- **Falta algo**: presione **Agregar** si ya ocurrió. Si todavía no, use **Falta pagar** o **Puede que reciba**. Para lo que se
  repite, en **Agregar** elija cada mes o cada quincena.
- **Sobra algo**: presione la **x**. Si se repite, elija **Solo este mes** o **Ya no se repite**. Lo que quitó solo este mes
  queda en **Quitados este mes**, con **Volver a contar**.
- **Ya ocurrió**: presione el visto, o el lápiz si el valor o la fecha cambiaron.
- **Puede que lo reciba**: lo que espera o le deben este mes, y lo que suele recibir aparte. No se suma, pero le dice cómo cerraría si lo cobra.
- **Compras con tarjeta que ya se contaron**: contaron al comprarlas, así que se restan del pago de la tarjeta.

### Ver un mes futuro

Arriba de **Mi mes** elija el mes en la lista o avance con las flechas, hasta 24 meses. También puede presionar el nombre
de un mes en **Próximos meses**. Verá lo que se repite, sus cuotas, sus recordatorios de pago y lo que suele gastar.

- **Agregar**: en **Sale** use **Se repite** o **Una sola vez**; en **Entra**, **Fijo** o **Puede que reciba**.
- **Quitar**: presione la **x** y elija **Solo ese mes** o **Desde ese mes ya no**. Lo verá en **Quitados de ese mes**, con
  **Volver a contar**.
- **Cambiar**: el lápiz cambia el valor o el día en todos los meses que faltan, no solo en el que está viendo.
- Un mes futuro no se confirma: cuando llegue, saldrá en **Por confirmar**.

## Qué le recomendamos

Al inicio de **Mi situación** verá hasta tres pasos con valores. Aparecen cuando hay al menos un ingreso y un gasto, y
cambian con cada registro.

| Su caso | Qué le recomienda |
|---|---|
| Gasta más de lo que gana | Qué gastos bajar y a cuánto, cobrar sus ventas vencidas y no tomar otra deuda. Si ni así alcanza, cuánto le falta |
| Sus ingresos fijos no cubren sus gastos | Cuánto necesita de otros ingresos cada mes y no comprometerlos en una cuota |
| Lo fijo le alcanza y recibió algo aparte | Usarlo para una deuda o para emergencias |
| Le sobra y tiene deudas | Primero juntar un mes de gastos; después, cuánto pagar de más y en cuál deuda |
| Le sobra y no tiene deudas | Guardar hasta tener 3 meses de gastos; después, separar para una meta |
| Le queda menos del 10 % | Además, qué bajar para llegar a ese ahorro |
| Este mes no le alcanza, aunque lo normal es que sí | Cuánto le faltaría y dejar para después lo que pueda esperar |

Lo que sobra va a un solo lugar a la vez. Son sugerencias según lo que anotó: el sistema no mueve dinero ni cambia sus
registros.

## Cómo se calcula el semáforo

| | Verde | Amarillo | Rojo |
|---|---|---|---|
| Lo que le queda de lo que gana | 10 % o más | De 0 a 10 % | Gasta más de lo que gana |
| Lo que se va en cuotas y tarjetas | Hasta 30 % | De 30 a 40 % | Más de 40 % |
| Ahorros para emergencias | 3 meses de gastos o más | De 1 a 3 meses | Menos de 1 mes |

Manda el peor de los tres. Los ahorros solo cuentan si los anota en **Mis cuentas**.

Usa un **mes normal**: sus ingresos y gastos fijos, sus cuotas y el promedio de lo que gasta en lo variable en los últimos
6 meses completos. Si no tiene ingresos fijos, toma el valor del medio de lo que recibió cada mes, para que un mes muy bueno no engañe.

## Cómo se sugieren los valores

Primero busca que no gaste más de lo que gana y, si ya lo logra, que ahorre el 10 %. Baja antes lo que se
puede dejar (comidas fuera, ropa, diversión), después lo que se puede reducir un poco (mercado, transporte,
servicios) y nunca lo fijo (arriendo, salud, educación, cuotas). Si ni así alcanza, se lo dice.

## Cómo registro mis deudas

En **Deudas**, presione **Agregar**. Para un préstamo hay dos formas de llenarlo:

**Tengo la tabla del banco** (la más segura). En su tabla de amortización busque la **última cuota que ya pagó** y
copie cuatro valores de esa fila: **capital**, **interés**, **total de la cuota** y **saldo o capital reducido**. El
sistema calcula el interés anual y los seguros, y le dice cuántas cuotas faltan y cuándo termina: compárelo con su
tabla. Si ya pagó la cuota de este mes, use esa fila y active **Ya pagué la cuota de este mes**.

**No la tengo**. Escriba el **saldo total que le falta pagar**, el interés anual y la cuota
**o** cuántas cuotas faltan. Verá cuándo termina, cuánto pagará de interés y su siguiente paso.

- **Saldo total que le falta pagar**: todo lo que falta para terminar la deuda, no solo la cuota del mes ni lo
  vencido. En el banco aparece como *saldo de capital*. Si solo sabe cuánto suman las cuotas que faltan, escriba
  ese total y deje el interés vacío, porque ya lo incluye.
- **Cuota mensual o cuotas que faltan**: la cuota es la que paga completa, con capital, interés y seguros. Llene solo una; la otra se bloquea y se calcula. Para cambiar, borre la
  que llenó.
- **Seguros y otros cargos**: la parte de la cuota que no es capital ni interés, como el seguro de desgravamen o de
  incendio. No baja la deuda; si no la separa, el sistema creerá que termina antes.
- **Marcar pagado**: el botón de cada deuda registra el pago de este mes. Si el saldo que anotó **ya tenía descontado**
  ese pago, actívelo ahí y lo que debe no cambia. Después la deuda dice **Pagado este mes** y el botón pasa a ser
  **Abonar**, para otro pago.
- **Si ya pagó la cuota de este mes**, también puede activar **Ya pagué la cuota de este mes** al agregar la deuda o al abrirla para
  modificarla, y escriba cuánto debe con esa cuota ya pagada. El pago queda en **Movimientos** y suma en este mes, sin cambiar lo que escribió que
  debe.
- **Pagos**: el interés del mes y los seguros se descuentan solos y el resto baja la deuda. Un segundo pago en el mismo mes es
  un abono y baja la deuda completo.
- **Tarjetas**: al anotar un gasto elija con qué tarjeta lo pagó. La compra sube la deuda, y al pagar la
  tarjeta no se cuenta otra vez.
- **Cambiar el tipo**: abra la deuda y elija otro en **Tipo**. Lo que debe y sus pagos se conservan. Una tarjeta con gastos
  anotados no puede pasar a otro tipo: primero quíteles la tarjeta en **Movimientos** y elimine los que se repiten con ella.
- **Si el saldo no coincide con el del banco**, abra la deuda y corrija el saldo total.

## Qué deuda pagar primero

**Cómo terminar antes** compara pagar como hoy con poner un valor adicional cada mes:

- **Primero la de más interés**: la que menos le cuesta.
- **Primero la más pequeña**: termina antes la primera deuda, aunque puede costar un poco más.

Si a una deuda no le anotó el interés, se toma que lo que debe **ya lo incluye**: adelantarla no ahorra intereses, salvo que el
banco se los descuente al cancelar antes.

## Cómo consulto antes de comprar

1. Abra **¿Qué pasa si…?** y elija la consulta: comprar algo, pedir un préstamo, gastar o ganar más o menos.
2. Escriba el valor y, si es a plazos, las cuotas y el interés.
3. Presione **Ver qué pasaría**.

**Nada se guarda.** Si decide hacerlo, presione **Sí, la compré** y guarde la deuda con sus cuotas. Si no,
**Solo era una consulta**.

## Qué pasa si cobro lo que me deben

1. En **¿Qué pasa si…?** elija **Cobro lo que me deben**, o presione **¿Y si lo cobro?** en **Ventas por cobrar** o en
   **Puede que lo reciba**.
2. Deje el valor vacío para cobrar todo, o escriba solo una parte. Cuenta sus ventas por cobrar y sus recordatorios de cobrar.
3. Presione **Ver qué pasaría**.

Muestra cómo cerraría el mes, cuánto tendría en sus cuentas y en qué conviene usarlo: primero lo que falta este mes, luego
un mes de ahorros, después la deuda de más interés y al final hasta tres meses de ahorros. **Es dinero de una sola vez**: no
cambia lo que le queda en un mes normal. **Nada se guarda**: el cobro se registra como siempre.

## Cuánto préstamo necesito para tener una sola deuda

1. En **¿Qué pasa si…?** elija **Quiero una sola deuda: ¿cuánto pido?**
2. Marque las deudas que quiere cancelar.
3. Si el banco ya le dijo el **interés anual**, escríbalo. Es opcional.
4. En **Datos del banco** agregue los costos del préstamo y lo que cobran por cancelar antes, si los sabe.
5. Presione **Ver qué pasaría**.

Le muestra:

- **El préstamo que necesita**: la suma de esas deudas más los costos.
- **Su única cuota** en varios plazos. Sin el interés, es solo el capital y dice hasta qué interés pagaría menos que hoy. Con el
  interés, dice también si paga más o menos en total y cuánto le queda al mes.

**¿Me conviene?**, junto a cada plazo, abre la comparación completa con esos mismos datos. **Nada se guarda.**

Pida a cada banco el **valor para cancelar hoy**: si lo que anotó ya incluye los intereses, suele ser menos y necesitaría un préstamo menor.

## Me conviene unir mis deudas en un préstamo

Compara seguir pagando sus deudas como hoy con cancelarlas con un solo préstamo.

1. En **¿Qué pasa si…?** elija **Uno mis deudas en un préstamo**, o en **Deudas** presione **¿Me conviene unirlas?**
2. Marque las deudas que cancelaría. Si a una no le anotó el interés, escriba **cuántas cuotas le
   faltan** y el sistema calcula el que ya va en la cuota. Es opcional y vale solo para esta consulta: vacío, se toma que lo que debe ya lo incluye.
3. Escriba los meses y el interés anual que le ofrecen. Deje vacío **¿Cuánto le prestan?** para pedir lo justo.
4. En **Datos del banco** escriba, si los sabe, la cuota final, los costos del préstamo y lo que cobran por cancelar antes.
5. Presione **Ver qué pasaría**.

| Resultado | Qué significa |
|---|---|
| Le conviene | Paga menos en total y la cuota no sube |
| Le conviene, si puede pagar una cuota mayor | Paga menos en total, pero la cuota sube |
| Pagaría menos cada mes, pero más en total | Sirve solo si hoy no le alcanza para sus cuotas |
| Hay una opción mejor | Pagar esa misma cuota a sus deudas de hoy le cuesta menos que el préstamo |
| Cuesta menos, pero no le alcanza | Le faltaría dinero cada mes o se iría demasiado en cuotas |
| No le conviene | Paga más en total y su cuota no baja |

También dice hasta qué interés y cuántos meses le sigue conviniendo. **Nada se guarda.** Si ya pidió el préstamo,
presione **Ya lo pedí** para agregarlo y después elimine en **Deudas** las que canceló.

## Próximos meses

Está en la pestaña **Próximos meses**, junto a **Mi situación**.

Repite un mes normal suyo durante 3, 6, 12 o 24 meses y descuenta cada deuda hasta que termina. Muestra cuánto
le quedaría o le faltaría cada mes, cuándo termina cada deuda y, si anotó lo que tiene, cuándo se acabaría.

Los pagos de sus **recordatorios** se suman en su mes. Si uno se repite cada mes, solo se suma lo que pase de lo que ya
suele gastar en esa categoría, para no contarlo dos veces.

**Por cobrar** y **Compras por pagar** salen solo de referencia, según su vencimiento: no se suman, porque
ya están en sus promedios.

## Recordatorios de facturar, cobrar y pagar

En **Recordatorios**, presione **Agregar**:

1. Elija el tipo: **Pagar**, **Cobrar**, **Facturar** u **Otro**.
2. Escriba qué es, a quién (opcional), el valor (opcional) y la fecha.
3. Indique si se repite cada mes o cada año, y con cuántos días de anticipación avisarle.

El aviso aparece en **Mi situación → Para atender hoy** y en la barra superior, en el ícono de billetera, en las empresas
donde tiene este módulo. Presione el ícono para ver cuáles son. El número suma sus recordatorios, lo que falta confirmar hasta hoy y, como un solo aviso, sus ventas
enlazadas vencidas.

- **Hecho**: en pagar y cobrar puede registrar de una vez el gasto o el ingreso, con el valor y la fecha reales.
  Si ya lo anotó, elija **Solo marcar como hecho**. Si se repite, pasa solo a la siguiente fecha.
- **Recordar después** (el reloj): deja de avisarle uno, tres o siete días. La fecha en que vence no cambia.
- **Facturar** solo le recuerda: no crea la factura.
- Lo que debe **pagar** este mes, o ya venció, se resta en **Su mes**. Lo que le deben se muestra, pero no se suma
  hasta que lo cobre.
- No cree recordatorios de sus cuotas, de lo que se repite cada mes ni de lo enlazado: ya avisan solos y se
  contarían dos veces.

**Aviso por correo**: está apagado. Si lo activa, recibirá en la mañana un correo los días que tenga algo
pendiente. Solo dice cuántos avisos tiene, sin nombres ni valores.

## Ideas para mejorar sus ingresos

En **Próximos meses** verá cuánto le falta al mes y por semana para no gastar más de lo que gana o para
ahorrar el 10 %. Si enlazó sus ventas, también:

- Las ventas vencidas que puede cobrar.
- Los clientes que compraban seguido y dejaron de hacerlo.

Son ideas, no ingresos seguros. Para precios, productos y temporadas use el módulo **Pronósticos**.

## Enlazar mis ventas y compras

Así no anota dos veces lo que ya está en CaMaGaRe. Empieza apagado; se activa por empresa en **Enlaces**:

| Opción | Qué hace |
|---|---|
| No enlazar | No toma nada |
| Elegir una por una | Solo entran los documentos que usted marque |
| Automático | Entran todos. En compras: solo las de **gasto personal**, o **todas** |

Si tiene varias empresas, búsquela por nombre o RUC. Con más de cinco, al abrir se muestran solo las que ya
enlazó.

Con **Elegir** o **Revisar** ve sus ventas o compras **por mes**:

- Marque la casilla de un mes para contar todos sus documentos, o quítela para no contar ninguno.
- Presione **Ver** para abrir el mes, elegir uno por uno y cambiar la categoría.
- El buscador encuentra documentos por nombre o número: en todos los meses o, si abrió uno, solo en ese.

Si le cobra al mismo cliente cada mes, o le compra siempre al mismo proveedor, abra uno de sus documentos y
presione **Contar siempre**. Desde ahí sus documentos, los anteriores y los próximos, se cuentan solos y en la
misma categoría. Puede quitar uno sin afectar a los demás. Para dejar de hacerlo, presione la **x** junto a su
nombre en **Siempre se cuentan**: lo que ya se contaba se mantiene.

El mes es el de **emisión** del documento, pero el dinero suma en el mes en que se cobró o se pagó. La fecha
indica desde cuándo se toman los cobros y pagos; puede ser hasta 12 meses atrás.

- **Ventas** (facturas y recibos): cuenta lo **cobrado**, sin IVA salvo que elija verlo con IVA. Lo que le deben sale aparte, en **Ventas por
  cobrar**, y no se suma a su dinero.
- **Compras** (y liquidaciones): cuenta lo **pagado**. En las de gasto personal, con IVA; en las del negocio,
  sin IVA salvo que elija verlo con IVA. Las que vencen este mes o ya vencieron se suman a lo que le falta pagar.
- No cuentan los documentos anulados ni de pruebas, ni lo pagado con formas que no mueven dinero (anticipos
  y cruces).
- Si se corrige o anula el documento en su módulo, aquí cambia solo. **Mis Finanzas nunca modifica una
  factura, compra, cobro o pago.**
- Solo entran documentos que usted puede ver. Si pierde el acceso a la empresa, dejan de contar.

### Ver los valores con IVA o sin IVA

Active o apague **Ver mis ventas y compras con IVA** en **Enlaces** o en la tarjeta **Ventas por cobrar**. Empieza apagado.
Vale para todas sus empresas y cambia todo a la vez: ingresos, gastos, semáforo, por cobrar y próximos meses, también en meses
anteriores. Las facturas y compras no se modifican, y puede cambiarlo cuando quiera.

| | Cobra una factura de 100 más 15 de IVA | Cuando paga el IVA al SRI |
|---|---|---|
| **Sin IVA** | Suma 100, lo que es suyo | No lo anote como gasto: ya está descontado |
| **Con IVA** | Suma 115, lo que entró a su banco | Anótelo como gasto, o parecerá que tiene más |

- **Sin IVA** es mejor para saber cuánto gana. **Con IVA** coincide con lo que ve en su banco.
- Las compras de **gasto personal** siempre van con IVA. Lo que anota a mano queda como lo escribió.

Si la empresa es una **sociedad**, lo que vende es de la empresa, no suyo: anote mejor su sueldo o utilidades.

## Enlazar mi rol de pagos

Si hay un empleado activo con su cédula en una empresa de CaMaGaRe, lo verá en **Enlaces**. Como cualquiera
puede escribir una cédula ajena, debe comprobar que es usted:

1. **Enviar código**: llega al correo de su **ficha de empleado**, que puede ser distinto del de su usuario.
   Vence en 10 minutos y admite 5 intentos.
2. **Pedir aprobación a la empresa**: si no usa ese correo, está vacío o lo comparten varios empleados. La
   empresa aprueba en **Empleados → Solicitudes** y nunca ve sus finanzas.

Desde entonces entra solo lo que la empresa le **paga**: sueldo neto, quincenas, anticipos, décimos y
utilidades. Un préstamo de la empresa no cuenta como ingreso; verá cuánto le falta por descontar. No lo
anote como deuda, porque ya se resta de su sueldo.

## Avisos

- **Parece contado dos veces**: algo que anotó a mano también llegó enlazado. Elimine el que anotó.
- **Se repite cada mes y además está enlazado**: marque el sueldo o la venta fija como **Ya no se repite**.
- **También lo anotó el mes pasado**: con **Sí, repetir** queda como fijo.

## Marcar lo que se repite como pagado

En **Movimientos → Se repiten cada mes**, la columna **Este mes** dice cómo va cada uno en el mes actual. Si falta,
presione **Marcar pagado** o **Marcar recibido**, revise el valor y la fecha, y guarde. Si ese mes no ocurre, use
**Este mes no** en la misma ventana. Es lo mismo que confirmarlo en **Por confirmar**. Lo pendiente de meses
anteriores se confirma ahí. Si dice **Incluir este mes**, empieza el próximo; presiónelo para contarlo desde ahora.

## Eliminar algo que se repite

En **Movimientos → Se repiten cada mes**:

- **Lo anotó por error**: presione el **basurero** rojo. Si ya registró algún pago con él, puede marcar que se elimine
  también; si no, ese pago se conserva como un registro suelto.
- **Era correcto, pero ya terminó**: haga clic en la fila y presione **Ya no se repite**. Lo registrado se conserva.

Lo quincenal tiene dos filas: elimine las dos.

## Personalizar las opciones de gastos e ingresos

Presione **Opciones**, arriba, o elija **Personalizar opciones…** en la lista al registrar un gasto o ingreso.

- **Nombre**: escríbalo como prefiera. Si borra el nombre de una opción del sistema, vuelve al original.
- **Este gasto…**: si lo puede bajar o no. Con eso se calculan los valores sugeridos.
- **Usar**: desmarque las que no necesita. No salen al registrar, pero lo ya registrado se conserva.
- **Agregar otra**: crea una opción nueva, como *Empleada de casa*.

Los cambios son solo suyos; se aplican también a lo ya registrado, al PDF y al Excel. Quedan al presionar
**Guardar**; las que agrega se guardan en el momento.

## Buscar movimientos

En **Movimientos**, escriba en el buscador o presione el embudo para filtrar por fecha, valor, tipo, categoría
o descripción, o por el nombre de una empresa. El PDF y el Excel salen con los mismos filtros.

La columna **Proviene de** dice si el registro es de una **Venta**, una **Compra** o su **Rol de pagos**, y de qué
empresa. Lo que usted escribió sale como **Anotado por usted**.

## Permisos

| Permiso | Qué permite |
|---|---|
| Ver | Abrir el módulo y consultar |
| Crear | Anotar ingresos, gastos, deudas, pagos, ahorros y recordatorios; marcarlos como hechos; activar y quitar enlaces |
| Modificar | Corregir registros y recordatorios, dejar de repetir un fijo y personalizar las opciones |
| Eliminar | Eliminar registros, lo que se repite, deudas y recordatorios |

**Acceso total** no cambia nada aquí: nadie ve los datos de otra persona.

## Integraciones con otros módulos

Solo lee, si usted lo activa: **Facturas de Venta**, **Recibos de Venta**, **Compras**, **Liquidaciones de
Compra**, **Ingresos**, **Egresos** y **Roles de Pago**. No crea ni cambia nada en ellos.

## Errores frecuentes

- **No aparece la pestaña Enlaces**: falta aplicar en la base `2026-12-28_mis_finanzas_enlaces.sql`.
- **No aparece «Tengo la tabla del banco»**: falta aplicar en la base `2027-01-01_mis_finanzas_seguros.sql`.
- **No aparece el botón Opciones**: falta aplicar en la base `2026-12-31_mis_finanzas_categorias.sql`, o su
  usuario no tiene permiso de modificar.
- **No aparece la pestaña Recordatorios**: falta aplicar en la base `2026-12-30_mis_finanzas_recordatorios.sql`.
- **«Este recordatorio ya estaba hecho o cambió»**: ya se marcó antes, quizá en otra ventana. Actualice la página.
- **Mi venta enlazada no aparece**: revise que tenga un cobro registrado en Ingresos, desde la fecha del enlace.
- **«El código es incorrecto o ya venció»**: pida otro. Se envían hasta 3 por hora.
- **«La empresa no aprobó su solicitud»**: hable con quien administra los empleados, o use el código.
- **«Falta aplicar en la base de datos el archivo…»**: el administrador del sistema debe ejecutar ese archivo.
- **«La fecha no puede ser posterior a hoy»**: un gasto o ingreso suelto se anota cuando ya ocurrió. Lo futuro debe
  tener **Cada mes** o **Cada quincena** en **¿Se repite?**; para algo de una sola vez, use un **Recordatorio**.
- **«Con $… queda pagada»**: el pago es mayor que la deuda. Si debe más, corrija primero lo que debe.
- **«Hay gastos que se repiten cada mes con esta tarjeta»**: en **Movimientos**, abra ese gasto en *Se repiten
  cada mes* y presione **Ya no se repite**; después elimine la tarjeta.
- **«Revise los datos»** en la columna Termina: con lo anotado, la cuota no cubre ni el interés del mes, así que la
  deuda no bajaría. Casi siempre es un dato mal puesto: el interés debe ser el **porcentaje anual** (no mensual ni en
  dólares), la cuota debe ser la de **todo el mes** y el saldo, todo lo que falta pagar. Si no sabe el interés, déjelo vacío.
  Si todo está bien, hay que pagar más o renegociar.

Los resultados son una guía con los datos que usted anota; no reemplazan la asesoría de un profesional.

## Historial de cambios

- **1.41** — Nuevo diseño de las pestañas, igual en todo el sistema.
- **1.40** — Nueva consulta **Quiero una sola deuda: ¿cuánto pido?**: el préstamo que necesita y la cuota según los meses.
- **1.39** — Ya no se pide el interés de las deudas: vacío significa que lo que debe **ya lo incluye**. Al unir deudas puede escribir
  cuántas cuotas faltan para que el sistema lo calcule.
- **1.38** — **Uno mis deudas en un préstamo**: la lista de deudas ya no queda vacía al recargar la página.
- **1.37** — **¿Qué pasa si…?** incluye **Cobro lo que me deben**.
- **1.36** — **Enlaces → Revisar**: la casilla de un mes solo se marca o se desmarca (ya no queda en «-») y puede tocar varias
  seguidas sin que se pierda ninguna.
- **1.35** — **¿Qué pasa si…?** compara unir sus deudas en un préstamo. Columna **Fijo mensual** en **Mi mes → Entra**. Correcciones:
  lo que le debe un cliente fijo ya no se suma dos veces; un ingreso anotado antes de marcarlo como fijo ya no cuenta también
  como otro ingreso; **Mis cuentas** usa siempre el valor completo que llega al banco, aunque vea sus ventas sin IVA.
- **1.34** — **Mi mes → Entra**: en cada ingreso, **Marcar como fijo**, **No es fijo** y **Editar**.
- **1.33** — **Mi mes → Entra** separa los **ingresos fijos** de los **otros ingresos**, cada grupo con su total.
- **1.32** — **Ver mis ventas y compras con IVA**: elige si lo enlazado se cuenta con IVA o sin IVA.
- **1.31** — **Ingresos fijos y otros**: al anotar un ingreso elige si ya lo recibió, si es fijo o si puede que lo reciba. El semáforo, los próximos meses y las consultas usan solo lo fijo.
- **1.30** — **Mis cuentas**: cuánto tiene hoy, con cuánto cerraría el mes, si se quedaría corto y cuánto puede gastar. Reemplaza a **Ahorros**.
- **1.29** — En **Deudas** se puede cambiar el tipo de una deuda ya registrada.
- **1.28** — **Mi mes** muestra también los meses futuros, para agregar o quitar con tiempo. **Próximos meses** suma los pagos de sus recordatorios.
- **1.27** — Pestaña **Mi mes** con todo lo que entra y sale, para agregar, confirmar o quitar.
- **1.26** — En **Cómo está hoy** se elige el tipo de cada gráfico.
- **1.25** — **Ventas por cobrar** muestra la lista de quiénes le deben.
- **1.24** — Gráficos en **Cómo está hoy**.
- **1.23** — Tarjeta **Qué le recomendamos** al inicio de **Mi situación**.
- **1.22** — El ícono de la barra muestra la lista de avisos, y **Mi situación** los reúne en **Para atender hoy**.
- **1.21** — **Su mes** muestra lo que va, lo que falta y el aproximado del mes.
- **1.20** — Agregar un préstamo copiando una fila de la tabla del banco, y seguros dentro de la cuota.
- **1.19** — El aviso de la cuota dice hasta cuánto puede ser el saldo de capital.
- **1.18** — Los botones **Ingreso** y **Gasto** pasan al pie de la tarjeta, a la derecha.
- **1.17** — Marcar como pagado o recibido desde **Se repiten cada mes**.
- **1.16** — En Deudas, botón **Marcar pagado** y aviso de lo ya pagado este mes.
- **1.15** — Personalizar las opciones de gastos e ingresos, y eliminar lo que se repite.
- **1.14** — En Deudas, el saldo se explica mejor y se llena solo la cuota o las cuotas que faltan.
- **1.13** — En Deudas, explica por qué no se puede calcular cuándo termina y avisa al escribir los datos.
- **1.12** — Al agregar o modificar una deuda, indicar que la cuota de este mes ya se pagó.
- **1.11** — Gastos e ingresos **cada quincena**.
- **1.10** — Gastos e ingresos fijos con fecha futura.
- **1.9** — La pestaña **Próximos meses** queda junto a **Mi situación**.
- **1.8** — Corregido: el botón **Guardar** no hacía nada en deudas, movimientos, pagos, fijos y recordatorios.
- **1.7** — En Movimientos, columna **Proviene de**, también en el PDF y el Excel.
- **1.6** — En Por confirmar, rechazar desde la misma tarjeta.
- **1.5** — Recordatorios de facturar, cobrar y pagar, con aviso en la barra superior y correo opcional. En Mi situación, confirmar con un clic y tarjetas de los próximos meses.
- **1.4** — En Enlaces, **Contar siempre** a un cliente o proveedor.
- **1.3** — En Enlaces, elegir las ventas y compras por mes completo.
- **1.2** — Pantallas con el mismo diseño de los demás módulos, buscador con filtros en Movimientos y buscador de empresas en Enlaces.
- **1.1** — Enlace con ventas, compras y rol de pagos; próximos meses, ideas para mejorar los ingresos y avisos de registros repetidos.
- **1.0** — Versión inicial: registro, deudas, situación, valores sugeridos y consultas antes de comprar.
