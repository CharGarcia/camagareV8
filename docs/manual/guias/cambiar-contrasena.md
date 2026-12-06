---
titulo: Cambiar mi contraseña
resumen: Cómo cambiar la contraseña de acceso desde Mi perfil, viendo lo que se escribe.
categoria: General
ruta_modulo: auth/cambiar-clave
tipo: guia
visibilidad: todos
etiquetas: cambiar contraseña, contraseña segura, contraseña fuerte, nivel de seguridad, seguridad de la clave, iniciar sesión, login, ingreso, bloq mayús, mayúsculas, contraseña incorrecta, olvidé mi contraseña, restablecer contraseña, recuperar clave, cambiar clave, clave, password, contraseña nueva, no coinciden, ver contraseña, mostrar clave, perfil
version: 1.6
orden: 0
estado: activo
---

Cualquier usuario con sesión iniciada puede cambiar su propia contraseña desde
**Mi perfil → Cambiar contraseña** (dirección `/auth/cambiar-clave`).

## Cómo se cambia la contraseña

1. Abra **Mi perfil** y pulse **Cambiar contraseña**.
2. Escriba su **contraseña actual**.
3. Escriba la **nueva contraseña** (debe llegar al nivel de seguridad *Fuerte*) y
   repítala en **Repetir contraseña**.
4. Pulse **Actualizar contraseña**.

## Ver lo que se está escribiendo

Cada campo tiene un botón con un **ojo** a la derecha. Al pulsarlo se muestra el
texto escrito; al pulsarlo otra vez se vuelve a ocultar. Úselo para comprobar que
no haya un error de tipeo o que el navegador no haya rellenado el campo por su cuenta.

## Aviso de coincidencia

Mientras escribe en **Repetir contraseña**, debajo aparece en verde *Las
contraseñas coinciden* o en rojo *Las contraseñas no coinciden*. Si no coinciden,
el botón no envía el formulario hasta corregirlo. Los espacios al inicio o al
final no cuentan.

## Nivel de seguridad de la contraseña nueva

Debajo de **Nueva contraseña** (al cambiarla desde el perfil y al restablecerla
desde el correo) aparece una barra con el nivel de seguridad: *Muy débil*,
*Débil*, *Aceptable*, *Fuerte* o *Muy fuerte*. Debajo de la barra hay una lista
de recomendaciones que se marcan en verde a medida que se cumplen:

- Al menos 8 caracteres (con 12 o más sube un nivel).
- Una letra minúscula.
- Una letra mayúscula.
- Un número.
- Un símbolo, por ejemplo `! @ # $ % *`.

Algunas contraseñas quedan en *Muy débil* aunque cumplan las recomendaciones,
porque se adivinan fácilmente: las que tienen solo números (como la cédula o una
fecha), un mismo carácter repetido o palabras muy usadas como *password*, *123456*,
*admin* o el nombre del sistema. En ese caso aparece el aviso *Es una contraseña
fácil de adivinar*.

### Nivel mínimo exigido: Fuerte

La contraseña nueva **debe llegar al menos al nivel *Fuerte***; si no, el sistema
no la guarda y explica qué le falta. Se llega a *Fuerte*, por ejemplo, con:

- 8 caracteres o más y tres de estos tipos: minúscula, mayúscula, número, símbolo
  (por ejemplo `Abcdef1!` o `Mañana2026`).
- 12 caracteres o más y dos de esos tipos (por ejemplo `arbolverde12`).

Una frase con palabras separadas por símbolos (por ejemplo `Tres.Perros-Azul7`)
es fácil de recordar y llega a *Muy fuerte*.

La exigencia aplica solo al **crear una contraseña nueva** (cambiarla desde el
perfil o restablecerla desde el correo). Las contraseñas que ya tienen los
usuarios siguen funcionando para iniciar sesión.

## Ver la contraseña al iniciar sesión

En la pantalla de ingreso, el campo **Contraseña** también tiene el **ojo** para
ver lo escrito antes de pulsar *Iniciar sesión*. Si la tecla **Bloq Mayús** está
activada mientras escribe, debajo aparece el aviso *Bloq Mayús está activado*:
las contraseñas distinguen mayúsculas de minúsculas, así que con Bloq Mayús
activado el sistema responde *Usuario o contraseña incorrectos*.

## Restablecer la contraseña olvidada

Si no recuerda su contraseña, use *¿Olvidó su contraseña?* en la pantalla de
ingreso. Le llega un correo con un enlace que abre la página **Restablecer
contraseña**, con los campos **Nueva contraseña** y **Confirmar contraseña**.
Funciona igual que el cambio desde el perfil: cada campo tiene el **ojo** para ver
lo escrito y aparece el aviso de si las contraseñas coinciden. Si se equivoca
(no coinciden o no llega al nivel *Fuerte*), la página muestra el error y deja
el formulario para corregir, sin tener que volver a abrir el enlace del correo.

## Errores frecuentes

- **La contraseña nueva no es lo bastante segura**: no llega al nivel *Fuerte*.
  El mensaje dice qué le falta (más caracteres, una mayúscula, un número o un
  símbolo); agréguelo hasta que la barra marque *Fuerte*.
- **La contraseña nueva es fácil de adivinar**: es solo números (como la cédula),
  un carácter repetido o contiene una palabra muy usada (*password*, *123456*,
  *admin*, *clave*, *ecuador*, el nombre del sistema). Elija otra distinta.
- **Las contraseñas nuevas no coinciden**: lo escrito en *Nueva* y *Repetir* es
  distinto. Pulse el ojo en ambos campos para compararlos. Una causa habitual era
  el autocompletado del navegador, que rellenaba uno de los campos con la
  contraseña guardada; los campos ahora le indican al navegador que es una
  contraseña nueva para que no lo haga.
- **La contraseña actual no es correcta**: la contraseña actual escrita no es la
  vigente. Revísela con el ojo: si ya cambió la contraseña antes, el navegador
  puede estar completando la contraseña antigua que tenía guardada. Bórrela y
  escriba la vigente. Si no la recuerda, cierre sesión y use *¿Olvidó su
  contraseña?* en la pantalla de ingreso. Recargar la página después de un
  cambio exitoso ya no produce este error.

## Historial de cambios

- **1.6** — Recargar la página de éxito (o pulsar dos veces Actualizar) ya no muestra
  *La contraseña actual no es correcta*; lo mismo al restablecer, que ya no muestra
  *Enlace inválido o expirado* al recargar.
- **1.5** — Se exige el nivel *Fuerte* al crear una contraseña nueva (cambiar y
  restablecer); antes bastaban 4 caracteres. Las contraseñas actuales no cambian.
- **1.4** — Nivel de seguridad de la contraseña nueva (barra y recomendaciones) al cambiarla y al restablecerla.
- **1.3** — Inicio de sesión: ojo para ver la contraseña y aviso de Bloq Mayús activado.
- **1.2** — Restablecer contraseña (enlace del correo): mismo ojo y aviso de
  coincidencia, y ante un error se vuelve a mostrar el formulario.
- **1.1** — Botón para ver/ocultar cada contraseña, aviso en vivo de coincidencia y
  campos marcados para que el navegador no los autocomplete con la clave guardada.
- **1.0** — Versión inicial.
