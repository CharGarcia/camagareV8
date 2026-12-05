---
titulo: Portal «Mis comprobantes» para clientes y proveedores
resumen: Una página pública donde sus clientes y proveedores ven y descargan, con su cédula o RUC y un código enviado a su correo, el PDF y el XML de los comprobantes que usted les emitió.
categoria: Ventas
ruta_modulo: modulos/empresa
tipo: guia
visibilidad: todos
etiquetas: mis comprobantes, boton ver mis comprobantes, enlace del correo, copiar codigo, pegar codigo, portal de comprobantes, portal del cliente, consultar facturas, descargar factura, descargar xml, descargar pdf, ride, comprobantes electronicos, consulta de comprobantes, el cliente descarga su factura, el proveedor descarga su retencion, retenciones, notas de credito, notas de debito, guias de remision, liquidaciones de compra, cedula, ruc, codigo de verificacion, codigo al correo, perdi mi factura, reenviar factura, enlace para clientes, link de facturas, ver y descargar todos mis comprobantes, publicar comprobantes, portal publico
version: 1.3
orden: 0
estado: activo
---

El portal **Mis comprobantes** es una página pública, sin usuario ni contraseña,
donde cualquier cliente o proveedor ve y descarga los comprobantes electrónicos
que le emitieron las empresas que usan el sistema. Es la misma página para todas
las empresas: la persona entra con su cédula o RUC y, para proteger su
información, confirma un código que le llega a su correo registrado.

## Qué es y para qué sirve

Sirve para que sus clientes y proveedores no tengan que pedirle otra vez una
factura, una retención o su XML: los consultan solos, desde el celular o la
computadora, cuando los necesitan.

Muestra, de las empresas que lo emitieron:

| Lo ve un… | Comprobantes |
|-----------|--------------|
| Cliente | Facturas, notas de crédito, notas de débito y guías de remisión |
| Proveedor | Comprobantes de retención y liquidaciones de compra |

Si la misma persona es cliente y proveedor, ve las dos listas juntas.

## Cómo llega el cliente al portal

- **Desde el correo del comprobante**: cada correo de un comprobante autorizado
  trae el botón **Ver y descargar todos mis comprobantes**, siempre que la
  empresa tenga encendida la opción del portal (ver más abajo).
- **Con el enlace directo**: `https://…/mis-comprobantes` (la dirección del
  sistema seguida de `/mis-comprobantes`). Puede ponerlo en su página web, en un
  cartel con código QR o enviarlo por WhatsApp.

## Cómo se usa (lo que hace el cliente)

1. Escribe su **cédula, RUC o pasaporte** y pulsa **Continuar**. Si escribe la
   cédula también encuentra lo registrado con su RUC, y al revés.
2. El sistema le muestra los **correos registrados** en sus fichas, con parte del
   texto oculto (por ejemplo `in***@gm***.com`). Elige el suyo y pulsa
   **Enviar código**.
3. Le llega un correo con el botón **Ver mis comprobantes** y un **código de 6
   dígitos** (el asunto dice «Su código de verificación es …»; en Gmail suele
   aparecer además el botón **Copiar código** que pone el propio Gmail). Tiene
   dos caminos:
   - **Tocar el botón** del correo: se abre el portal con el código ya puesto y
     solo toca **Ver mis comprobantes**. Funciona aunque abra el correo en otro
     celular o computadora.
   - **Escribir o pegar el código** en la página: mantiene presionado el código
     del correo para copiarlo y pulsa **Pegar código**; al completar los 6
     dígitos entra solo.
4. Ve su lista de comprobantes, del más reciente al más antiguo, con filtros por
   tipo, empresa emisora, fechas y número. En cada uno tiene **Ver**, **PDF** y
   **XML**, y puede marcar varios y bajarlos juntos en un **ZIP** (hasta 50).
5. Si tiene otro correo registrado en otra empresa, pulsa **Verificar otro
   correo** para sumar también los comprobantes de esa empresa.
6. Al terminar pulsa **Salir**. Si deja la página sin usar 30 minutos, tendrá que
   pedir un código nuevo.

## Cómo se protege la información

- **El botón del correo vale lo mismo que el código**: sirve una sola vez, vence
  a los 10 minutos y pide un toque más en la página para entrar (así los
  antivirus de correo, que abren los enlaces solos, no lo gastan).
- **La cédula o el RUC solos no dan acceso**: sin el código que llega al correo
  no se ve nada. Así nadie puede ver los comprobantes de otra persona aunque
  conozca su RUC.
- **Solo correos que registró la empresa**: el código va únicamente a un correo
  que figura en la ficha del cliente o proveedor. La página nunca muestra el
  correo completo.
- **Cada correo abre solo sus empresas**: con un correo verificado se ven
  únicamente los comprobantes de las empresas que tienen ese correo en su ficha.
- **Límites**: el código vence a los 10 minutos y admite 5 intentos; también hay
  un tope de códigos y de consultas por hora.
- **Constancia**: queda registrado cada ingreso y cada descarga (identificación,
  documento, fecha y conexión).

## Activar o desactivar el portal para su empresa

Viene **encendido**. Para cambiarlo:

1. Entre a **Empresa** → pestaña **Configuración Correo**.
2. Use el interruptor **Publicar mis comprobantes en el portal «Mis
   comprobantes»**.
3. Pulse **Guardar Configuración SMTP**.

Si lo apaga, sus comprobantes dejan de verse en el portal y los correos ya no
llevan el botón.

## Reglas de negocio

- Solo se muestran comprobantes **autorizados por el SRI** y emitidos en
  **producción**. Los borradores y lo emitido en pruebas no aparecen.
- Un comprobante **anulado** aparece tachado y con la marca *Anulado*, sin
  botones de descarga.
- Solo se ven los comprobantes de empresas **activas**.
- El consumidor final (9999999999999) no puede consultar: agrupa compras de
  muchas personas.
- El XML se entrega en el mismo formato en que lo descarga el portal del SRI.
- Las facturas de reembolso y los comprobantes recibidos de terceros (retenciones
  de venta, compras) no forman parte del portal.

## Errores frecuentes

- **«No encontramos comprobantes con un correo registrado para esa
  identificación»**: la ficha del cliente o proveedor no tiene correo, o la
  identificación no tiene comprobantes en el sistema. Registre su correo en la
  ficha (Clientes o Proveedores) y pídale que vuelva a intentar.
- **El cliente no recibe el código**: que revise la carpeta de correo no deseado;
  si el correo de la ficha está mal escrito, corríjalo en la ficha.
- **No aparece una factura**: revise que esté autorizada por el SRI, emitida en
  producción y a nombre de ese cliente. Si fue emitida en ambiente de pruebas no
  se publica.
- **«Se pidieron demasiados códigos»**: espere unos minutos y vuelva a intentar.

## Historial de cambios

- **1.3** — Asunto «Su código de verificación es …» para que Gmail muestre su
  botón **Copiar código**.
- **1.2** — El correo del código trae el botón **Ver mis comprobantes**, que
  entra sin copiar ni escribir el código.
- **1.1** — Código más fácil de usar: va al inicio del asunto del correo, se
  selecciona entero con un toque y la página tiene el botón **Pegar código**
  (entra solo al completar los 6 dígitos).
- **1.0** — Versión inicial: portal único para todas las empresas, ingreso con
  cédula/RUC y código al correo registrado, filtros, descarga de PDF, XML y ZIP,
  y opción por empresa para publicar o no sus comprobantes.
