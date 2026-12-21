---
titulo: Usar el asistente por WhatsApp
resumen: Cómo vincular tu celular y qué le puedes pedir al asistente de CaMaGaRe por WhatsApp — stock, precios, saldos de clientes, ventas, reportes en Excel o PDF, facturas, pedidos y proformas que confirmas con SÍ, envío de facturas al SRI y cobros de facturas.
categoria: Guías
tipo: guia
visibilidad: todos
etiquetas: whatsapp, char, cobrar saldo inicial, saldos iniciales por whatsapp, cartera anterior, asistente char, responder con número, opciones numeradas, elegir opción, contestar 1 o 2, crear cliente por whatsapp, cliente nuevo, registrar cliente, nuevo cliente, alta de cliente, quién es char, compras por mes, compras por año, compras por proveedor, saldo por whatsapp, cuentas por pagar por whatsapp, ventas por mes, ventas por año, ventas por cliente, en qué empresa estoy, empresa actual, servicio nuevo, crear servicio por whatsapp, registro libre, facturar servicio, cobro con transferencia, cobro con depósito, cobro con cheque, operación bancaria, asistente, vincular celular, vincular whatsapp, código de vinculación, mi perfil, consultar stock, consultar saldo, consultar ventas, reporte por whatsapp, excel por whatsapp, pdf por whatsapp, bot, inteligencia artificial, desvincular, facturar por whatsapp, factura por whatsapp, pedido por whatsapp, proforma por whatsapp, cotización por whatsapp, confirmar con sí, foto de pedido, enviar factura al cliente, nota de voz, audio, mensaje de voz, hablarle al asistente, reporte programado, reporte automático, reporte diario por whatsapp, enviar al sri por whatsapp, autorizar factura, factura en borrador, cobrar factura, cobro por whatsapp, registrar cobro, registrar pago de cliente, abono, ingreso por whatsapp, saldo de créditos, cuántos créditos me quedan, tokens, saldo de tokens, créditos por vencer, aviso de créditos, varias empresas, cambiar de empresa, elegir empresa, otra empresa, no pregunta la empresa
version: 1.14
orden: 0
estado: activo
---

El asistente de CaMaGaRe por WhatsApp se llama **Char**. Si tu empresa lo activó y el
administrador te habilitó, puedes consultar datos del sistema escribiéndole por WhatsApp, sin
abrir el sistema.

Cada respuesta empieza con **🤖 Char**, así sabes que te responde el asistente; si trabajas con
varias empresas, en la misma línea va la empresa (*🤖 Char · 🏢 Mi Empresa*).

## Vincular tu celular

1. Entra al sistema y abre **Configuración → Mi perfil**.
2. En la tarjeta **Asistente por WhatsApp**, pulsa **Vincular mi celular**.
3. Aparece un mensaje como **VINCULAR123456** (todo junto). Envíalo **desde tu WhatsApp**:
   - Con el botón **Abrir WhatsApp y enviar** (número central de CaMaGaRe), o
   - al número de WhatsApp de tu empresa, si tu empresa usa su propio número.
4. El asistente te confirma que el celular quedó vinculado.

Si lo escribes a mano, da igual usar mayúsculas o minúsculas, o dejar espacios
(*vincular 123456* también vale). El código vence en 15 minutos y sirve una sola vez. Como lo envías tú, queda comprobado que el
celular es tuyo. Un celular solo puede estar vinculado a un usuario.

## Qué le puedes preguntar

Escribe como le escribirías a un compañero:

- *stock martillo* — precio y existencias por bodega.
- *datos de Juan Pérez* — identificación, teléfono y correo del cliente.
- *¿cuánto debe Juan Pérez?* — saldo, lo vencido y los documentos más antiguos.
- *¿quién me debe más?* — el total por cobrar y los clientes con mayor saldo.
- *¿cuánto le debo a Ferretería López?* · *¿a quién le debo más?* — cuentas por pagar.
- *ventas de este mes* · *compras de este año por mes* — totales de un período (ver *Saldos, ventas y compras*, abajo).

Solo verás lo que ya puedes ver en el sistema con tus permisos.

## Responder con el número de la opción

Cada vez que Char te da a elegir (cómo quieres la información, cuál de varios clientes con el
mismo nombre, la forma de cobro, el tipo de operación bancaria, la empresa…), las opciones
llegan **numeradas** y basta con responder el número, por ejemplo **2**. También vale
*opción 2* o escribir la opción.

En las propuestas (facturas, pedidos, proformas, cobros, clientes, envío al SRI o por correo):

- **1** = **SÍ** (confirmar) y **2** = **NO** (cancelar). Escribir *SÍ* o *NO* sigue sirviendo.
- El **1** y el **2** valen solo como respuesta **inmediata** a la propuesta. Si después escribiste
  otra cosa, un número responde a las opciones nuevas de Char y la propuesta solo se confirma
  escribiendo **SÍ** (así un «1» nunca emite un documento por error).

## Saldos, ventas y compras: en pantalla, Excel o PDF

Cuando preguntas por **cuentas por cobrar**, **cuentas por pagar**, **ventas** o **compras** sin decir cómo
lo quieres, el asistente te pregunta primero: **¿en pantalla, en Excel o en PDF?**

- **En pantalla**: te responde en el mismo chat con los números (1 crédito, como cualquier
  consulta).
- **En Excel o PDF**: te envía el reporte del sistema como archivo, con los mismos filtros
  (2 créditos).
- Si ya lo dices en el mensaje (*ventas del año por mes en Excel*), no te pregunta.

Las **ventas** son netas (facturas menos notas de crédito, solo documentos de producción) y
puedes pedirlas:

| Pides | Ejemplo | En Excel/PDF sale |
|-------|---------|-------------------|
| Total del período | *ventas de este mes* | Reporte de Ventas detallado |
| Por mes | *ventas de este año por mes* | Reporte de Ventas por mes |
| Por año | *ventas de los últimos 3 años por año* | Reporte de Ventas por mes |
| Por cliente | *ventas del año por cliente* (los 20 que más compraron, con lo pendiente de cobro) | Reporte de Ventas por cliente |
| De uno o varios clientes | *¿cuánto le vendí a Juan Pérez y a Ana Torres este año, por mes?* | El mismo, filtrado por esos clientes |

- En pantalla, hasta **cinco años**; en Excel o PDF, hasta un año el detallado y cinco los
  agrupados (por mes o por cliente).
- Si un cliente no aparece o hay varios parecidos, el asistente te pregunta cuál.

Las **compras** funcionan igual (netas: las notas de crédito de compra restan, como en el Reporte
de Compras): *compras de este año por mes*, *compras de los últimos 3 años por año*, *compras del
año por proveedor* (las 20 mayores) o *¿cuánto le compré a Ferretería López este año, por mes?*.
En Excel o PDF sale el Reporte de Compras por mes, por proveedor o detallado, filtrado por esos
proveedores.
- Las cuentas por cobrar y por pagar son los saldos pendientes **a hoy**, de un cliente o
  proveedor o de todos (con el total); en Excel o PDF salen agrupadas por cliente o proveedor.

## Pedir un reporte en Excel o PDF

Pide el reporte con sus palabras y el asistente te lo envía como archivo en el mismo chat:

- *reporte de ventas por cliente de este mes en Excel*
- *compras por proveedor del mes pasado en PDF*
- *cuentas por cobrar por antigüedad*
- *cuentas por pagar por proveedor en Excel*

| Reporte | Vistas | Período |
|---------|--------|---------|
| Ventas | detallado, por cliente, por producto, por día, por mes, por cajero | Entre dos fechas (detallado hasta un año; agrupado hasta cinco) |
| Compras | detallado, por proveedor, por producto, por día, por mes | Entre dos fechas (detallado hasta un año; agrupado hasta cinco) |
| Cuentas por cobrar | por documento, por cliente, por antigüedad | Saldos pendientes a hoy |
| Cuentas por pagar | por documento, por proveedor, por antigüedad | Saldos pendientes a hoy |

- Si no dices el formato, llega en **Excel**. En ventas y compras, si no dices el período, el
  asistente te lo pregunta.
- El archivo es **el mismo** que descargarías desde el reporte en el sistema: con tus permisos,
  solo lo tuyo si no tienes acceso total, y las columnas que tu empresa o tú personalizaron.
- Solo salen documentos de producción, como en todos los reportes.
- Hasta 2 reportes por mensaje y 20 por día. Para períodos más largos, usa el sistema.

## Emitir facturas, pedidos y proformas

Si tu empresa lo habilitó y tienes permiso para **crear** ese documento en el sistema, pídelo con
tus palabras:

- *factúrale 2 martillos y 1 taladro a Juan Pérez*
- *hazle un pedido a Ferretería López de 10 cajas de clavos*
- *proforma para Ana Torres: 3 sillas a $45*

El asistente busca el cliente y los productos (si hay varios parecidos, te pregunta cuál) y te
muestra una **propuesta**: cliente, serie, cada producto con su precio, subtotal, IVA, total y, en
las facturas, la forma de pago. **Nada se guarda todavía.**

- Responde **1** (SÍ) para crearla, o **2** (NO) para cancelarla.
- ¿Algo no está bien? Dilo (*cámbiale la cantidad a 3*) y te muestra una propuesta nueva: solo
  la **última** se puede confirmar.
- La propuesta vence a los **10 minutos**; después hay que pedirla de nuevo (con los precios de
  ese momento).
- Al confirmar, el documento se guarda con **tu usuario**, como si lo hubieras hecho en el sistema
  (mismas validaciones de stock, período y numeración), y te llega su **PDF** por el chat.
- Las **facturas** se guardan primero en **borrador** (ver *Enviar la factura al SRI*, abajo).
- Los precios son los del catálogo, salvo que tú digas otro (sale marcado como *precio indicado*).
- Por WhatsApp no se anulan, eliminan ni modifican documentos ya emitidos, ni se hacen notas de
  crédito, egresos o pagos: eso se hace en el sistema.

### Facturar un servicio que no está en el catálogo

Si el asistente no encuentra lo que quieres facturar y el establecimiento de la serie tiene
activo **«Permitir ingreso de registros libremente (solo servicios)»** (Empresa → Configuración
de facturación), te **pregunta si deseas crear el servicio** y a qué precio sin IVA. Si aceptas:

- La propuesta muestra la línea con 🆕 y el aviso *Servicio nuevo: al confirmar se crea en el
  catálogo…*, con el IVA por defecto para ítems libres de esa configuración.
- El servicio se crea en **Productos** (con código automático) **solo al responder SÍ**; si
  cancelas, no se crea nada.
- Si ya existe un producto con ese mismo nombre, se usa el del catálogo (no se duplica).
- Vale para **facturas y proformas**. Los **pedidos** solo admiten productos del catálogo, y un
  producto con inventario hay que registrarlo en el sistema.

Si la opción está apagada, el asistente te dice que primero hay que crearlo en Productos.

## Crear clientes

Si el cliente no existe (por ejemplo, al ir a facturarle a alguien nuevo), Char te pregunta si
deseas crearlo. También puedes pedirlo directamente: *crea el cliente Ana Torres, cédula
1712345678, correo ana@correo.com*.

- **Datos obligatorios**: nombre o razón social, **cédula, RUC o pasaporte** y **correo**.
  Teléfono y dirección son opcionales. Si falta alguno, Char te lo pide.
- El tipo de identificación se deduce: **10 dígitos** es cédula y **13** es RUC (debe terminar en
  001 o 002). Si no es ninguno de los dos, Char te pregunta si es un **pasaporte**.
- Se validan igual que en el módulo **Clientes**; si un dato no es válido, Char te dice cuál.
- Si ya existe un cliente con esa identificación, Char te avisa y usa ese: **no se duplica**.
- Te muestra la **propuesta de cliente nuevo** y el cliente se crea **solo al responder SÍ**,
  con tu usuario y con plazo 0 días. El resto de su ficha (vendedor, provincia, plazo, etc.) se
  completa después en el módulo Clientes.
- Necesitas permiso de **Crear** en el módulo Clientes de esa empresa.

### Enviar la factura al SRI

Con tu primer **SÍ**, la factura se guarda en **borrador** (todavía no va al SRI) y el asistente
te pregunta: *¿La envío al SRI para autorizarla?*

- Responde **1** (SÍ) para enviarla. Si el SRI la autoriza, te llega su **PDF** y el cliente la
  recibe por correo como siempre. Si el SRI no la autoriza, el mensaje dice el motivo y la
  factura sigue en borrador para revisarla en Facturas de Venta.
- Responde **NO** (o deja pasar 10 minutos) y la factura queda en **borrador**: la envías cuando
  quieras desde Facturas de Venta.
- Si alguien ya la envió desde el sistema, el asistente te lo dice y no la vuelve a enviar.
- Enviarla al SRI no consume créditos adicionales.
- Si la factura supera el monto máximo que fijó tu empresa, queda en borrador y el asistente no
  ofrece enviarla: alguien debe revisarla en Facturas de Venta.

### Enviar el documento al cliente

Pide *envíale el pedido al cliente* (o la proforma o la factura). El asistente te muestra a qué
correo se enviará (el registrado en la ficha del cliente) y lo envía cuando respondes **SÍ**.
Solo se pueden enviar los documentos que emitiste por WhatsApp.

### Enviar una foto

Puedes mandar la **foto** de una lista o un pedido escrito (con o sin texto): el asistente la lee
y la usa para armar la propuesta, que igual debes confirmar con **SÍ**. Lee hasta 3 fotos por
mensaje (JPG, PNG o WEBP); no lee otros archivos.

## Registrar cobros de facturas

Si tu empresa habilitó los cobros y tienes permiso para **crear** en Ingresos, cuéntale al
asistente el cobro con tus palabras:

- *Juan Pérez pagó $50 en efectivo de la factura 123*
- *cobra completa la factura 001-001-000000456 de Ferretería López, transferencia Pichincha, ref. 98765*
- *¿qué facturas me debe Ana Torres?* y luego *cóbrale la 120 y la 121 en efectivo*

El asistente busca el cliente y sus facturas pendientes (puedes decir solo el secuencial de la
factura) y te muestra una **propuesta de cobro**: cada factura con lo que se cobra (*saldo
completo* o *abono*), la forma de cobro y el total. **Nada se guarda todavía.**

- Responde **1** (SÍ) para registrarlo, o **2** (NO) para cancelarlo. Vence a los **10 minutos**.
- Al confirmar se crea un **Ingreso** con tu usuario, igual que en el módulo Ingresos (mismas
  validaciones de saldo, período y numeración), y te llega su **PDF**.
- Sin monto, se cobra todo el saldo de la factura. No se puede cobrar más que el saldo.
- La forma de cobro es una de las configuradas en tu empresa (Efectivo, bancos, tarjetas…); si
  no la dices o no coincide, el asistente te pregunta cuál.
- Si la forma de cobro es una **cuenta bancaria**, igual que en Ingresos el asistente te pregunta
  la **operación bancaria**: *transferencia*, *depósito* o *cheque* (y la referencia, si la
  tienes). Con **cheque** te pide además el **número del cheque** y su **fecha de cobro** (*hoy*
  si es al día; máximo un año adelante). La propuesta lo muestra y el Ingreso lo guarda igual
  que si lo registraras en el sistema.
- Se cobran las **facturas de venta** y los **saldos iniciales** de cartera (las facturas
  anteriores al sistema que se cargaron en Saldos Iniciales): salen en la lista de pendientes
  marcados como *saldo inicial* y se cobran igual, por su número. Los recibos de venta, los
  anticipos y la anulación de cobros se hacen en el sistema.

## Hablarle con notas de voz

Si tu empresa tiene activas las notas de voz, puedes **grabar** lo que necesitas en lugar de
escribirlo: el asistente la escucha y responde igual que a un texto. Hasta 2 notas por mensaje
(de hasta 4 MB cada una, unos 4 minutos).

- Habla claro y di los nombres como están en el sistema; si entendió mal un cliente o producto,
  te preguntará.
- Un documento **nunca** se emite por voz: el **SÍ** de confirmación hay que **escribirlo**.
- Si no están activas, el asistente te pide que escribas (no se cobra).

## Recibir reportes programados

Puedes recibir un reporte en tu WhatsApp todos los días, semanas o meses, sin pedirlo. Se crea en
**Automatizaciones** → *Nueva* → módulo **Asistente WhatsApp** → **Enviar reporte por WhatsApp**:
eliges el reporte, el período (ayer, hoy, la semana anterior, el mes en curso o el anterior), Excel
o PDF y cuándo se envía.

- Llega **solo a quien creó la automatización**, a su celular vinculado, y con **sus** permisos.
- Si no le escribiste al asistente en las últimas 24 horas, WhatsApp exige enviarlo con una
  plantilla aprobada (cuesta 2 créditos más). En el número de CaMaGaRe la pone CaMaGaRe; con el
  número propio de la empresa, se elige en la automatización.
- Si algo falla (sin créditos, sin permiso, celular sin vincular) no se cobra y el motivo queda en
  el historial de la automatización.

## Trabajar con varias empresas

Tu celular se vincula a tu **usuario**, así que con un mismo número puedes trabajar con todas las
empresas donde tengas el asistente habilitado:

1. La primera vez, el asistente te muestra la lista de tus empresas; respondes con el número o el
   nombre.
2. Desde ahí todo lo que pidas es de esa empresa, también los días siguientes, hasta que la
   cambies.
3. Para cambiar escribe **cambiar empresa** (te muestra la lista) o directamente **cambiar a**
   y el nombre (basta una parte, sin tildes) o **empresa** y el número de la lista.

Si trabajas con **más de una empresa**, cada respuesta empieza con **🏢 y el nombre de la
empresa** de la que es la información, para que siempre sepas en cuál estás. Además, toda
propuesta (factura, pedido, proforma, cobro, envío por correo) muestra **🏢 Empresa** debajo del
título, y la *ayuda* y los *créditos* también dicen en qué empresa estás.

En **Mi perfil**, la tarjeta *Asistente por WhatsApp* muestra si tu celular está vinculado, el
número al que escribir y la lista de empresas con las que puedes trabajar. Si en alguna de tus
empresas el asistente está activo pero tu usuario aún no está habilitado, aparece en el recuadro
**Falta habilitar tu usuario**: el administrador de esa empresa debe activar el interruptor
*Habilitado* de tu usuario en **Configuración → Asistente WhatsApp**, pestaña **Usuarios**.

Si solo te pregunta por una empresa (o nunca te pregunta), es porque solo en esa tienes el
asistente habilitado: en cada otra empresa, el administrador debe activarlo en **Configuración →
Asistente WhatsApp** y habilitar tu usuario. Si una empresa usa **su propio número** de WhatsApp,
lo que escribas a ese número es siempre de esa empresa.

## Comandos

| Escribe | Qué hace |
|---------|----------|
| ayuda | Muestra lo que puedes consultar y la empresa con la que estás trabajando. |
| créditos | Créditos que le quedan a tu empresa y cuándo vencen. |
| cambiar empresa | Si trabajas con varias empresas, muestra la lista para elegir otra. |
| cambiar a *nombre* / empresa *número* | Cambia de empresa en un solo paso (p. ej. *cambiar a Ferretería Sur*, *empresa 2*). |
| desvincular | Quita la vinculación de este celular. |

## Créditos

Cada consulta de datos usa 1 crédito de tu empresa; cada reporte, foto o nota de voz, 2 (un
reporte programado fuera de las 24 horas, 4); cada documento
emitido o cobro registrado, 3 (enviar la factura al SRI no consume más); enviarlo por correo o crear un cliente, 1. Conversar no consume. Si el reporte, la foto o el documento
no se pueden hacer, no se cobra. Si se acaban, el asistente te avisa y se
renuevan el mes siguiente (o el administrador puede pedir más).

### Consultar tu saldo de créditos

Escribe **créditos** (también vale *saldo de créditos*, *¿cuántos créditos me quedan?* o
*mis tokens*). El asistente responde con los créditos disponibles, el porcentaje usado y, por
cada bolsa (plan del mes, paquete extra o cortesía), cuántos quedan y **hasta qué fecha** se
pueden usar. Consultarlo no consume créditos. No lo confunde con las *notas de crédito* ni con
las *ventas a crédito*.

### Aviso de créditos por agotarse o por vencer

Al final de una respuesta que consumió créditos, el asistente agrega un **⚠ Aviso de créditos**
cuando:

- la empresa ya usó el **80 %** o más de sus créditos, o
- un **paquete extra** con saldo vence en los próximos **7 días** (los créditos del plan no se
  avisan: se renuevan solos cada mes).

El aviso completo sale **una vez al día** por conversación; después, solo una línea corta con el
saldo que queda.

## Errores frecuentes

- **«Este número no está vinculado»**: vincula tu celular desde Mi perfil.
- **«Ese código no es válido o ya venció»**: genera uno nuevo. Tras 5 intentos fallidos hay que
  esperar una hora.
- **No ves la tarjeta en Mi perfil**: tu usuario no está habilitado en ninguna empresa; pídeselo
  al administrador (Configuración → Asistente WhatsApp → pestaña Usuarios de tu empresa).
- **«Tu usuario no tiene el asistente habilitado en ninguna empresa»** al pedir el código, o
  **«…ya no tiene el asistente habilitado…»** al enviarlo: solo pueden vincular su celular los
  usuarios habilitados en el asistente de alguna empresa activa a la que estén asignados.
- **«No pude enviarte el archivo»**: WhatsApp no aceptó el archivo (por ejemplo, demasiado
  grande). No se cobró: acota el período o descárgalo desde el sistema.
- **«El usuario no tiene permiso»** al pedir un reporte: necesitas permiso para ver ese reporte en
  el sistema.
- **«Ese documento no está habilitado»**: tu empresa no activó ese documento para WhatsApp o no
  tienes permiso de crear en ese módulo.
- **«Esa propuesta venció»**: pasaron más de 10 minutos; pídela de nuevo.
- **«No se pudo emitir: …»**: el sistema rechazó el documento (por ejemplo, sin stock o período
  cerrado). El motivo viene en el mensaje; no se cobró.
- **«No se pudo enviar la factura … al SRI»** o **«el SRI aún no la autoriza»**: la factura sigue
  en borrador; revísala y envíala desde Facturas de Venta.
- **«La factura … no está entre las pendientes del cliente»**: ya está cobrada, es de otro
  cliente o el número no coincide; el asistente te muestra las pendientes.
- **«… ahora tiene saldo …, menor que lo que se iba a cobrar»**: alguien registró otro cobro
  mientras tanto; pide el cobro de nuevo.
- **«El cliente no tiene correo registrado»**: regístralo en la ficha del cliente.
- **«Las notas de voz no están activas en esta empresa»**: escribe el mensaje; el administrador
  puede activarlas (ver *Asistente WhatsApp* en Configuración).
- **El reporte programado no llegó**: abre la automatización y revisa el historial; el mensaje
  dice el motivo (celular sin vincular, sin permiso, sin créditos o sin plantilla).

## Historial de cambios

- **1.0** — Versión inicial (16-12-2026).
- **1.1** — Reportes de ventas, compras, cuentas por cobrar y por pagar en Excel o PDF (16-12-2026).
- **1.2** — Facturas, pedidos y proformas con confirmación **SÍ**, envío al cliente por correo y
  lectura de fotos (16-12-2026).
- **1.3** — Notas de voz y reportes programados desde Automatizaciones (16-12-2026).
- **1.4** — La factura se guarda en borrador y el asistente pregunta si la envía al SRI (segundo
  **SÍ**); cobros de facturas de venta por WhatsApp (crean un Ingreso) (16-12-2026).
- **1.5** — El código de vinculación se muestra todo junto (VINCULAR123456) y se reconoce aunque
  se escriba en minúsculas, con espacios o signos (17-12-2026).
- **1.6** — Consulta del saldo de créditos con su vencimiento por bolsa (*créditos*, *¿cuántos
  tokens me quedan?*…) y aviso de créditos por agotarse o paquetes por vencer (17-12-2026).
- **1.7** — Varias empresas: *cambiar a* nombre o *empresa* número en un paso, y el nombre de la
  empresa en cada propuesta, en la ayuda y en los créditos; Mi perfil muestra las empresas con
  las que puedes usar el asistente; solo vincula su celular quien está habilitado en el asistente
  de alguna empresa; Mi perfil avisa en qué empresas falta habilitar al usuario (17-12-2026).
- **1.8** — Crear al facturar un servicio que no existe (con «Permitir ingreso de registros
  libremente»); en cobros con cuenta bancaria, operación (transferencia, depósito o cheque, con
  número y fecha de cobro del cheque) como en Ingresos (17-12-2026).
- **1.9** — Saldos y ventas: el asistente pregunta si los quieres en pantalla, Excel o PDF;
  ventas por mes, por año o por cliente, de uno o varios clientes; cuentas por pagar; con varias
  empresas, cada respuesta dice de qué empresa es (18-12-2026).
- **1.10** — Compras por WhatsApp: del período, por mes, por año o por proveedor, de uno o varios
  proveedores, en pantalla, Excel o PDF (18-12-2026).
- **1.11** — El asistente se llama **Char**: se presenta así y cada respuesta empieza con
  «🤖 Char» (18-12-2026).
- **1.12** — Crear clientes por WhatsApp: Char pide los datos, valida la identificación como el
  módulo Clientes, no duplica y crea el cliente al responder SÍ (18-12-2026).
- **1.13** — Opciones numeradas: Char numera siempre las opciones y se responde con el número; en
  las propuestas, 1 = SÍ y 2 = NO (solo como respuesta inmediata) (18-12-2026).
- **1.14** — Cobros por WhatsApp de **saldos iniciales** de cartera: antes el saldo del cliente
  salía en la consulta pero el cobro respondía que no tenía facturas pendientes (21-12-2026).
