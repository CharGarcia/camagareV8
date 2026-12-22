# Publicar "CaMaGaRe — Descarga SRI" en la Chrome Web Store

Todo lo de aquí es para **copiar/pegar** en el formulario de la tienda. Yo ya dejé el paquete
listo (`extension.zip`); tú haces los pasos de cuenta, subida y envío.

---

## 0. Lo que necesitas hacer tú (resumen)
1. Crear cuenta de **desarrollador** en la Chrome Web Store (pago único **US$5**).
2. Subir el archivo **`extension.zip`**.
3. Pegar los textos de abajo en el formulario.
4. Subir **capturas de pantalla** (ver sección 5).
5. Poner la **URL de la política de privacidad** (ver sección 6).
6. Enviar a revisión. Google suele tardar de **horas a unos días**.

Panel: https://chrome.google.com/webstore/devconsole/

---

## 1. Datos básicos
- **Nombre:** CaMaGaRe — Descarga SRI
- **Categoría sugerida:** Productividad (Workflow & Planning)
- **Idioma principal:** Español (Latinoamérica)

## 2. Descripción corta (máx. 132 caracteres)
```
Descarga tus comprobantes recibidos del SRI y los envía a tu sistema CaMaGaRe con un clic.
```

## 3. Descripción larga (para el campo "Descripción")
```
CaMaGaRe — Descarga SRI agiliza la descarga de tus comprobantes electrónicos recibidos del portal del SRI (Ecuador) hacia tu sistema contable CaMaGaRe.

Cómo funciona:
1. En tu sistema CaMaGaRe pulsas "Generar descarga del SRI".
2. Tu sistema ingresa al SRI con el RUC y la clave de la empresa activa, y la extensión abre "Comprobantes electrónicos recibidos" cuando ya está lista.
3. Eliges el período (año, mes, día) y el tipo de documento y das clic en Consultar (tú resuelves el captcha, como siempre).
4. Pulsas "Enviar comprobantes al sistema": la extensión consulta a tu sistema qué comprobantes faltan, descarga del portal del SRI el archivo XML de cada uno de ellos y los envía a tu sistema para registrarlos.

Ventajas:
- Sin teclear el RUC y la clave en cada empresa.
- Te lleva directo al listado de comprobantes recibidos.
- Descarga varios períodos seguidos.
- Solo descarga lo que te falta: los comprobantes ya registrados no se vuelven a bajar.
- Botón para cerrar sesión y cambiar de empresa rápido.

Requiere una cuenta activa en el sistema CaMaGaRe. La extensión no funciona por sí sola: es un complemento de ese sistema.
```

## 4. Propósito único (campo "Single purpose")
```
Conectar el portal del SRI (Ecuador) con el sistema contable CaMaGaRe del usuario: ingresar al SRI con las credenciales de la empresa activa, ubicar los comprobantes electrónicos recibidos y enviar al sistema del usuario sus claves de acceso y los archivos XML descargados del portal, para registrarlos en su contabilidad.
```

## 5. Justificación de permisos (campo por campo)
- **storage:** "Guardar localmente el token de acceso y la URL del sistema del usuario, para no pedirlos cada vez."
- **cookies:** "Colocar en el navegador la sesión del SRI que el sistema CaMaGaRe del propio usuario inició con sus credenciales, para abrir directamente sus comprobantes recibidos; y cerrar la sesión anterior del SRI eliminando sus cookies, para cambiar de empresa de forma limpia. Solo se usan cookies del dominio sri.gob.ec."
- **Host `*.sri.gob.ec`:** "Operar dentro del portal del SRI: completar el inicio de sesión, leer las claves de acceso de los comprobantes recibidos y descargar el archivo XML de cada comprobante (el mismo que el usuario puede bajar a mano con el botón «XML» de cada fila)."
- **Host del sistema CaMaGaRe (erp.camagare.com.ec):** "Recibir el token del usuario, consultar qué comprobantes faltan por registrar y enviar al sistema las claves de acceso y los archivos XML para su registro contable."
- **Uso de código remoto:** No. Todo el código va dentro del paquete.

> Nota: si Google observa los permisos `http://localhost/*` y `http://127.0.0.1/*` (son solo para
> pruebas en desarrollo), podemos quitarlos del paquete y volver a subir. Avísame y te paso un zip
> sin ellos.

## 6. Política de privacidad (OBLIGATORIA)
Ya está publicada en tu sistema (archivo `public/privacidad-extension.html`). Tras hacer `git pull`
en el servidor, pega esta URL en el campo "Política de privacidad" del formulario:
```
https://erp.camagare.com.ec/privacidad-extension.html
```
(Ábrela primero en el navegador para confirmar que carga.)

## 7. Capturas de pantalla (necesitas subir al menos 1)
Tamaño: **1280×800** o **640×400** px. Sugeridas (las tomas tú, de tu pantalla):
1. La pantalla "Descargas SRI" de tu sistema con el botón "Generar descarga del SRI".
2. El portal del SRI ya en "Comprobantes recibidos" con el botón azul "Enviar comprobantes al sistema".
3. El aviso verde de resultado ("Nuevos / Ya existían / Errores").

## 8. Visibilidad
Si es solo para tus clientes y no quieres que aparezca en búsquedas, elige **"No listada"
(Unlisted)**: solo entra quien tenga el enlace. Si quieres que cualquiera la encuentre, **"Pública"**.

---

## 9. Después de publicar
Me pasas el **enlace** de la extensión publicada y yo:
- Reemplazo el enlace placeholder en la pantalla de Descargas SRI por el real.
- Actualizo el texto para que diga "Instalar con un clic".
