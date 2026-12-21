---
titulo: Anular en el SRI desde el sistema
resumen: El botón Anular anula el comprobante primero en el SRI y luego en el sistema, sin entrar al portal.
categoria: Ventas
ruta_modulo: modulos/factura-venta
tipo: guia
visibilidad: todos
etiquetas: anular en el sri, anular liquidacion de compra en el sri, liquidacion de compra, anulacion sri, anular factura en el sri, anular sin entrar al portal, solicitud de anulacion de comprobantes, srienlinea, portal del sri, anular automatico, anular directo, el sri sigue autorizada, primero hay que anularla en el portal, anulacion pendiente, anulacion en curso, no se pudo anular en el sri, clave del sri, contraseña sri, descargas sri, correo del receptor, primer correo, varios correos, permiso anular en el sri, acciones especiales, casilla anular en el sri, solicitudes de anulacion
version: 1.2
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

Disponible en **Facturas de Venta** y **Liquidaciones de compra**. Los demás documentos
(guías de remisión, notas de crédito y débito, retenciones) se irán sumando.

En la **liquidación de compra** el receptor es el **proveedor**: se envían su
identificación y su correo tal como figuran en el comprobante. El SRI la anula
directamente, sin aceptación del proveedor, con el mismo plazo que la factura.

## Requisitos previos

- La **clave del SRI** de la empresa registrada en **Descargas SRI → Contraseña SRI**
  (la misma que usa la descarga de comprobantes). Si no está, la pestaña SRI de la
  factura lo avisa y el botón Anular sigue funcionando como antes (solo en el sistema).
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
| No anulada | El SRI no la aceptó (o no se llegó a enviar); el detalle dice por qué. Puede corregir y volver a pulsar Anular. |

## Quién puede anular en el SRI

- **Superadministrador (nivel 3)**: siempre.
- **Administrador (nivel 2)**: con permiso **Modificar** en el módulo (Facturas de Venta o Liquidaciones de compra).
- **Usuario (nivel 1)**: con permiso **Modificar** y, además, la casilla **Anular en el
  SRI** marcada en **Permisos de módulos → Acciones especiales**. Sin la casilla, el botón
  Anular le dice que pida a un administrador que la anule o le dé el permiso.
- Sin acceso total, cada usuario solo anula las facturas que él creó.

Mientras se pone en marcha, la función puede estar habilitada **solo para el
superadministrador**; en ese caso los demás ven el aviso *La anulación directa en el SRI
está en prueba y por ahora solo la puede hacer un superadministrador* y siguen anulando
como antes (primero en el portal, luego con Anular).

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

- **«El portal del SRI no terminó en 150 s (se quedó en: …)»**: el SRI no respondió a
  tiempo; no se envió nada y no cambió nada. Vuelva a intentar en unos minutos. El
  mensaje dice en qué paso se quedó y el sistema guarda una captura de la pantalla para
  soporte.
- **«El SRI muestra un aviso de obligaciones pendientes… y no se encontró cómo
  cerrarlo»**: la empresa tiene declaraciones o pagos pendientes en el SRI y el aviso
  no tiene un botón para continuar. Revise esas obligaciones en el portal del SRI.
- **«Hay otra conexión al SRI en curso para esta empresa»**: otra anulación se está
  procesando. Espere un minuto y vuelva a intentar.
- **«La empresa no tiene registrada la clave del SRI (o quedó bloqueada…)»**:
  regístrela o actualícela en Descargas SRI.
- **«Anulación pendiente»** tras perderse la conexión: no vuelva a pulsar Anular de
  inmediato; revise la tabla de solicitudes en la pestaña SRI en unos minutos.
- **El SRI respondió que el comprobante no existe o que los datos no coinciden**: el
  SRI compara con lo que dice el comprobante. Revise la identificación y el correo del
  receptor en el XML autorizado.

## Historial de cambios

- **1.2** (21-12-2026) — La conexión al portal sigue los mismos pasos que la descarga del SRI (mismo navegador, entrada por el menú Facturación electrónica) y escribe la clave **una sola vez**: si el SRI vuelve a pedirla, se detiene sin reintentar para no bloquear el usuario. Si el SRI no responde, el mensaje dice en qué paso se quedó. Ya dentro del SRI, espera a que se pinte el formulario de anulación y reconoce sus campos aunque el SRI cambie un poco los textos. Entra a la anulación por el menú del SRI (Facturación electrónica → Producción o Pruebas → Anulación → «Solicitud de anulación de comprobantes», según el ambiente del documento), llena el formulario, pulsa «Solicitar», confirma con «Enviar» y acepta la pregunta del SRI «¿está seguro de enviar la solicitud de anulación?», después de comprobar que la confirmación muestra la misma clave de acceso, como el usuario. El SRI responde con el recuadro verde «… se encuentra anulado». Si el SRI muestra el aviso de **obligaciones pendientes** de la empresa, lo cierra con su botón (Continuar/Aceptar) como lo haría el usuario; nunca pulsa pagar ni declarar.
- **1.1** (21-12-2026) — También en **Liquidaciones de compra** (receptor = proveedor). El sistema lee bien el XML guardado dentro de `<autorizaciones>`, que antes se ignoraba.
- **1.0** (21-12-2026) — Primera versión: anulación en el SRI desde el botón Anular de
  Facturas de Venta, casilla *Anular en el SRI* por usuario y seguimiento automático de
  las solicitudes pendientes.
