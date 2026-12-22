---
titulo: Anular en el SRI desde el sistema
resumen: El botón Anular anula el comprobante primero en el SRI y luego en el sistema, sin entrar al portal.
categoria: Ventas
ruta_modulo: modulos/factura-venta
tipo: guia
visibilidad: todos
etiquetas: anular en el sri, anular liquidacion de compra en el sri, liquidacion de compra, anular nota de credito en el sri, anular retencion en el sri, anular factura de reembolso en el sri, nota de credito, retencion de compra, comprobante de retencion, factura de reembolso, esperando al receptor, pendiente de aceptacion del receptor, el receptor debe aceptar, sin efecto, solicitud trabada, anulacion quedo en proceso, volver a intentar anular, clave del sri incorrecta, clave del sri rechazada, donde registro la clave del sri, anulacion sri, anular factura en el sri, anular sin entrar al portal, solicitud de anulacion de comprobantes, srienlinea, portal del sri, anular automatico, anular directo, el sri sigue autorizada, primero hay que anularla en el portal, anulacion pendiente, anulacion en curso, no se pudo anular en el sri, clave del sri, contraseña sri, descargas sri, correo del receptor, primer correo, varios correos, permiso anular en el sri, acciones especiales, casilla anular en el sri, solicitudes de anulacion
version: 1.7
orden: 40
estado: activo
---

El botón **Anular** de una factura autorizada puede anularla **en el SRI y en el
sistema en un solo paso**: el sistema entra al portal del SRI por usted, en segundo
plano, llena la *Solicitud de anulación de comprobantes* con los datos de la factura y,
cuando el SRI la acepta, la anula también aquí (stock, cobros y asiento). No hace falta
abrir el portal ni copiar la clave de acceso.

## Qué es y para qué sirve

Antes, para anular una factura autorizada había que entrar al portal del SRI, anularla
allí con los datos de la pestaña **SRI** y luego volver al sistema y pulsar **Anular**.
Ahora el mismo botón **Anular** hace las dos cosas, en ese orden: primero el SRI y
después el sistema. No hay un botón nuevo.

Disponible en estos documentos:

| Documento | Receptor (a quien se informa) | Cuándo queda anulado |
|-----------|-------------------------------|----------------------|
| Facturas de Venta | Cliente | En el acto |
| Factura de reembolso | Cliente | En el acto |
| Liquidaciones de compra | Proveedor | En el acto |
| Notas de crédito | Cliente | Cuando el cliente acepta la anulación en el SRI |
| Retenciones de compras | Proveedor (sujeto retenido) | Cuando el proveedor acepta la anulación en el SRI |

Las **guías de remisión** no se anulan desde el sistema. Del receptor se envían la
identificación y el correo tal como figuran en el comprobante.

### Notas de crédito y retenciones: el receptor debe aceptar

En la nota de crédito y en la retención, el SRI no anula en el acto: recibe la
solicitud y le da al receptor **5 días hábiles** para aceptarla. Mientras tanto el
documento queda **Esperando al receptor** y **no se anula en el sistema**. El sistema
consulta al SRI cada hora: cuando el SRI lo da por **ANULADO**, lo anula aquí solo
(inventario, asiento, declaración). Si el receptor no acepta a tiempo, la solicitud
queda **Sin efecto**, el comprobante sigue autorizado y puede volver a pulsar
**Anular** si hace falta.

## Requisitos previos

> **¿Prefiere anular usted mismo en el portal del SRI?** No necesita nada de esto. Anule el
> comprobante en el portal y luego pulse **Anular** aquí: el sistema primero consulta al SRI
> y, si ya no está autorizado, lo anula solo en el sistema, sin pedir la clave del SRI.

Para la anulación directa hace falta:

- La **clave del SRI** de la empresa registrada en **Descargas SRI → botón «Contraseña
  SRI»** (el RUC y la clave con que entra a SRI en línea; la misma que usa la descarga
  de comprobantes). Si no está, la pestaña SRI del documento lo avisa. Al pulsar Anular
  un comprobante que sigue autorizado, el mensaje trae el botón **Registrar clave del SRI**.
- La factura **autorizada en producción**. Un borrador o una factura del ambiente de
  pruebas no van al SRI: se anulan solo en el sistema, como siempre.
- Las **reglas del SRI para anular**: dentro del plazo (hasta el día 7 del mes
  siguiente) y que no sea a Consumidor Final. Fuera de esas reglas el SRI la rechaza, así
  que el sistema ni lo intenta.
- Permiso para anular en el SRI (ver *Quién puede anular en el SRI*).

## Cómo se usa

1. Abra la factura y pulse **Anular**.
2. El sistema revisa la factura (unos segundos). Si se puede anular en el SRI, aparece
   la confirmación **¿Anular en el SRI y en el sistema?** con los datos que se enviarán:
   tipo de comprobante, fecha de autorización, clave de acceso, identificación y correo
   del receptor.
3. Si el cliente no tiene correo, escríbalo ahí mismo (el SRI lo exige).
4. Pulse **Sí, anular**. Verá el avance: *Ingresando al SRI*, *Llenando la solicitud*,
   *Esperando la respuesta del SRI*… Suele tardar menos de un minuto; no cierre la
   ventana.
5. Si el SRI la acepta, la factura queda **anulada en el SRI y en el sistema** y el
   inventario se reintegra.

La anulación **no se puede revertir**, ni en el SRI ni en el sistema.

## El correo que se envía al SRI

El SRI pide el correo del receptor tal como figura en el comprobante. El sistema toma
el del XML autorizado (campo *Correo del cliente* de la información adicional) y, si no
lo tiene, el de la ficha del cliente.

**Si el cliente tiene varios correos, se envía solo el primero.** La pestaña SRI lo
avisa cuando ocurre, y la confirmación muestra cuál se usará.

## Qué se ve en la pestaña SRI

- En el recuadro amarillo de *Plazos permitidos para anular una factura*, un aviso
  **Puede anular esta factura directamente con el botón Anular** (o, si falta la clave
  del SRI, dónde registrarla).
- La tabla **Solicitudes de anulación en el SRI**: cada intento, con fecha, usuario,
  estado y la respuesta del SRI.

| Estado | Qué significa |
|--------|---------------|
| Enviando al SRI | El sistema está en el portal en este momento. |
| Anulada en el SRI y en el sistema | Terminado. |
| Anulada en el SRI, falta el sistema | El SRI la anuló, pero el sistema no pudo (por ejemplo, el período contable está cerrado). Corrija la causa y pulse **Anular** otra vez: solo hace la parte del sistema. |
| Por verificar | Se envió la solicitud pero no se pudo leer la respuesta del SRI. El sistema lo verifica solo cada 15 minutos; mientras tanto no deja enviar otra. |
| Esperando al receptor | Nota de crédito o retención: el SRI recibió la solicitud y espera que el cliente o proveedor la acepte. Se anula aquí sola cuando el SRI la marque ANULADA. |
| Sin efecto | El receptor no aceptó en el plazo del SRI: el comprobante sigue autorizado. Puede volver a pulsar Anular. |
| No anulada | El SRI no la aceptó (o no se llegó a enviar); el detalle dice por qué. Puede corregir y volver a pulsar Anular. |

## Quién puede anular en el SRI

- **Superadministrador (nivel 3)**: siempre.
- **Administrador (nivel 2)**: con permiso **Modificar** en el módulo del documento, salvo
  que un superadministrador le haya quitado la casilla **Anular en el SRI** en **Permisos
  de módulos → Acciones especiales**. Solo un superadministrador se la puede devolver.
- **Usuario (nivel 1)**: con permiso **Modificar** y, además, la casilla **Anular en el
  SRI** marcada en **Permisos de módulos → Acciones especiales**. Sin la casilla, el botón
  Anular le dice que pida a un administrador que la anule o le dé el permiso.
- Sin **Acceso total** (niveles 1 y 2), cada usuario solo anula los documentos que él
  registró, tanto en el SRI como solo en el sistema, y solo ve las solicitudes de esos.

La función está habilitada para todos los usuarios con estos permisos. Si soporte la
limita temporalmente al superadministrador, los demás ven el aviso *La anulación directa
en el SRI está en prueba y por ahora solo la puede hacer un superadministrador* y siguen
anulando como antes (primero en el portal, luego con Anular).

## Reglas de negocio

- Primero el SRI, después el sistema. Si el SRI rechaza, la factura queda intacta.
- Una sola solicitud viva por comprobante: un doble clic o un segundo usuario no envían
  otra mientras la primera está en curso o por verificar.
- Una sola conexión al portal por empresa a la vez (ni dos anulaciones simultáneas).
- Si la clave del SRI es incorrecta, se bloquea igual que en Descargas SRI, para no
  seguir intentando y que el SRI no bloquee la cuenta.
- El sistema **nunca** resuelve captchas. Si el SRI llegara a pedir uno, la anulación
  se detiene y se avisa.
- La clave del SRI no se guarda en registros ni se muestra; viaja solo al proceso que
  entra al portal.
- Cada solicitud y su resultado quedan en la auditoría (`log_sistema`, tabla
  `sri_anulaciones`).

## Errores frecuentes

- **«Este documento lo registró otro usuario»**: usted no tiene **Acceso total** en ese
  módulo. Pida a un administrador que lo anule o que le dé ese permiso en **Permisos de
  módulos**.
- **«El portal del SRI no terminó en 150 s (se quedó en: …)»**: el SRI no respondió a
  tiempo; no se envió nada y no cambió nada. Vuelva a intentar en unos minutos. El
  mensaje dice en qué paso se quedó y el sistema guarda una captura de la pantalla para
  soporte.
- **«El SRI muestra un aviso de obligaciones pendientes… y no se encontró cómo
  cerrarlo»**: la empresa tiene declaraciones o pagos pendientes en el SRI y el aviso
  no tiene un botón para continuar. Revise esas obligaciones en el portal del SRI.
- **«Hay otra conexión al SRI en curso para esta empresa»**: otra anulación se está
  procesando. Espere un minuto y vuelva a intentar.
- **«Sigue autorizado en el SRI»**: la empresa no usa la anulación directa y el SRI todavía
  reporta el comprobante como AUTORIZADO. Anúlelo en el portal del SRI y vuelva a pulsar
  Anular; si acaba de anularlo, espere a que el SRI lo refleje. Registrar la clave del SRI
  es opcional: solo sirve para que el sistema lo anule en el SRI por usted.
- **«No se pudo confirmar con el SRI»**: el SRI no respondió, o ya no permite consultar el
  comprobante porque su fecha es muy antigua. Vuelva a intentar en unos minutos.
- **El mensaje dice que el SRI rechazó el RUC o la clave guardados**: el SRI no aceptó el RUC o la clave guardados (por
  ejemplo, se cambió la clave en el SRI). El sistema dejó de usarla para que el SRI no
  bloquee el usuario. Actualícela en **Descargas SRI → Contraseña SRI**: al guardarla se
  desbloquea y puede volver a pulsar Anular.
- **Una anulación quedó «Por verificar» o «Enviando al SRI» y no avanza** (por ejemplo,
  se cortó la conexión): en facturas, facturas de reembolso y liquidaciones, el sistema
  consulta al SRI a los 15 minutos. Si el SRI sigue diciendo **AUTORIZADO**, la solicitud
  no llegó a registrarse: queda **No anulada** y puede volver a pulsar Anular. Si dice
  **ANULADO**, solo falta la parte del sistema y el botón Anular la completa. Lo mismo
  pasa si vuelve a pulsar Anular antes: el sistema consulta al SRI en ese momento. En
  notas de crédito y retenciones la espera es de 24 horas, porque dependen del receptor.
- **«Anulación pendiente»** tras perderse la conexión: no vuelva a pulsar Anular de
  inmediato; revise la tabla de solicitudes en la pestaña SRI en unos minutos.
- **El SRI respondió que el comprobante no existe o que los datos no coinciden**: el
  SRI compara con lo que dice el comprobante. Revise la identificación y el correo del
  receptor en el XML autorizado.

## Historial de cambios

- **1.7** (22-12-2026) — Un superadministrador puede quitarle a un administrador el permiso de anular en el SRI, por empresa y módulo.
- **1.6** (22-12-2026) — Una anulación que quedaba *Por verificar* aunque el SRI ya la había anulado ahora se resuelve: el sistema también reconoce como anulado un comprobante que el SRI ya no devuelve como autorizado. Vale para todos los documentos. El mensaje *Anulación en curso* dice qué respondió el SRI y qué hacer.
- **1.5** (22-12-2026) — Sin **Acceso total**, un usuario ya no puede anular (ni solo en el sistema) documentos que registró otro, ni ver sus solicitudes de anulación. Una solicitud trabada solo la destraba quien puede anular en el SRI. El aviso de anulación directa y el botón Anular solo aparecen a quien tiene permiso.
- **1.4** (22-12-2026) — Si el comprobante ya se anuló en el portal del SRI, el botón Anular lo reconoce también cuando el SRI responde que ya no tiene autorización para esa clave, y lo anula en el sistema sin pedir la clave del SRI. Si sigue autorizado, el mensaje lo dice primero y registrar la clave queda como opción.
- **1.3** (21-12-2026) — También en **Notas de crédito**, **Retenciones de compras** y **Factura de reembolso**. En la nota de crédito y la retención el SRI espera que el receptor acepte: la solicitud queda *Esperando al receptor* y el sistema la anula aquí solo cuando el SRI la marque ANULADA (o *Sin efecto* si el receptor no acepta). Las anulaciones que quedaron trabadas (*Por verificar* o *Enviando al SRI*) se pueden volver a intentar: el sistema consulta al SRI y, si el comprobante sigue autorizado, deja pedirla otra vez. Si falta la clave del SRI o el SRI la rechazó, el mensaje dice dónde registrarla y trae el botón *Ir a Descargas SRI*. La función queda habilitada para todos los usuarios con permiso (ya no solo el superadministrador). La factura de reembolso con cobros vigentes no se envía al SRI (antes hay que anular esos ingresos).

- **1.2** (21-12-2026) — La conexión al portal sigue los mismos pasos que la descarga del SRI (mismo navegador, entrada por el menú Facturación electrónica) y escribe la clave **una sola vez**: si el SRI vuelve a pedirla, se detiene sin reintentar para no bloquear el usuario. Si el SRI no responde, el mensaje dice en qué paso se quedó. Ya dentro del SRI, espera a que se pinte el formulario de anulación y reconoce sus campos aunque el SRI cambie un poco los textos. Entra a la anulación por el menú del SRI (Facturación electrónica → Producción o Pruebas → Anulación → «Solicitud de anulación de comprobantes», según el ambiente del documento), llena el formulario, pulsa «Solicitar», confirma con «Enviar» y acepta la pregunta del SRI «¿está seguro de enviar la solicitud de anulación?», después de comprobar que la confirmación muestra la misma clave de acceso, como el usuario. El SRI responde con el recuadro verde «… se encuentra anulado». Si el SRI muestra el aviso de **obligaciones pendientes** de la empresa, lo cierra con su botón (Continuar/Aceptar) como lo haría el usuario; nunca pulsa pagar ni declarar.
- **1.1** (21-12-2026) — También en **Liquidaciones de compra** (receptor = proveedor). El sistema lee bien el XML guardado dentro de `<autorizaciones>`, que antes se ignoraba.
- **1.0** (21-12-2026) — Primera versión: anulación en el SRI desde el botón Anular de
  Facturas de Venta, casilla *Anular en el SRI* por usuario y seguimiento automático de
  las solicitudes pendientes.
