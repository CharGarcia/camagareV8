---
titulo: Gestión de videos de ayuda
resumen: Subir videos, elegir en qué módulos se muestran y permitir que se compartan con un enlace público.
categoria: Configuración
tipo: modulo
visibilidad: superadmin
etiquetas: videos de ayuda, gestion de videos, subir video, asociar video a modulo, ver video, compartir video, enlace publico, whatsapp, vistas
version: 1.8
orden: 0
estado: activo
---

Los videos de ayuda son los mismos para todas las empresas. Se administran en
`/videos-ayuda/gestion`, con el botón **Administrar** del visor. Solo el
superadministrador puede hacerlo.

## Cómo subir un video

1. Pulse **Subir video**.
2. Complete los datos y elija el archivo.
3. Marque los módulos donde se muestra.
4. Si quiere enviarlo a clientes, active **Se puede compartir**.
5. Pulse **Guardar**.

## Campos del formulario

| Campo | Obligatorio | Qué significa |
|-------|-------------|---------------|
| Título | Sí | Nombre del video. También va en el mensaje de WhatsApp |
| Categoría | No | Agrupa los videos en el visor |
| Descripción | No | Se muestra bajo el video, también en el enlace público |
| Etiquetas | No | Palabras con las que se encuentra en el buscador |
| Orden | No | El número menor sale primero |
| Estado | Sí | Un video inactivo no se ve en ningún sitio |
| Archivo de video | Sí, al subir | Al editar, solo si quiere reemplazarlo |
| Módulos donde se muestra | No | En esos módulos aparece el botón **Video**. También puede elegir la pantalla **Inicio** |
| Se puede compartir | No | Permite enviar el video con un enlace público |

## Módulos donde se muestra

Un video puede ir en varios módulos y un módulo puede tener varios videos. El ícono
aparece solo, junto al título del módulo, y cada usuario puede
desactivarlo en los módulos que quiera. No sale en las pantallas que no usan la
barra superior del sistema: punto de venta, mesas y cocina.

La primera opción de la lista, **Inicio**, muestra el video en la pantalla que se abre
al ingresar. Sirve para videos generales, como el de personalizar el sistema.

## Compartir con un enlace

- Está **apagado** en todos los videos hasta que se active uno por uno.
- Antes de activarlo, compruebe que el video **no muestre datos reales de clientes**:
  cualquiera que tenga el enlace puede verlo.
- Con la opción activa, cualquier usuario del sistema puede enviar ese video.
- Si apaga la opción, desactiva o elimina el video, el enlace deja de funcionar. Al
  volver a activarla sirve el mismo enlace.
- Reemplazar el archivo no cambia el enlace.

## Vistas

La columna **Vistas** muestra dos números: el del ojo son las reproducciones de
usuarios del sistema (al pulsarlo se ve quiénes) y el verde, las del enlace compartido,
que son anónimas. Recargar la página no suma otra vista.

## Errores frecuentes

- **No aparece el ícono de ayuda en un módulo**: revise que el video esté activo, que ese
  módulo esté marcado y que el usuario no lo haya desactivado (se reactiva en el visor, en
  **Íconos en los módulos**).
- **No aparecen los botones de WhatsApp y copiar**: falta activar **Se puede compartir**
  o el video está inactivo.

## Buscar un video

El buscador de la gestión revisa el título, las etiquetas, los módulos asociados, la
categoría y la descripción:

- No importan las **tildes** ni las mayúsculas: *nomina* encuentra *nómina*.
- Reconoce **singular, plural y formas parecidas**: *empleados* encuentra *empleado*, y
  *pagar* encuentra *pagos*.
- Con **varias palabras**, el video debe tenerlas todas, en cualquier orden. Las palabras
  como *cómo*, *hacer*, *para* o *video* se ignoran.
- Sale primero lo más parecido: pesa más el título, luego las **etiquetas**. Si ordena
  por una columna, manda esa columna.

El buscador del visor funciona igual, pero ahí basta con que coincida **alguna** palabra.

Para que un video aparezca con otra palabra (*trabajador* en el video de empleados),
agréguela en sus **Etiquetas**.

## Historial de cambios

- **1.8** — El buscador ignora tildes, reconoce singular y plural, y busca también en etiquetas y módulos. Lo mismo en el visor.
- **1.7** — Un video se puede mostrar también en la pantalla **Inicio**.
- **1.6** — El botón «Video» sale también en Cargar documentos sri, Dashboard, Empresa, Citas, Campañas de WhatsApp y Balances consolidados.
- **1.5** — El botón muestra el ícono de reproducción con el texto «Video».
- **1.4** — Junto al «?» se muestra también el ícono de reproducción.
- **1.3** — El ícono es un «?», con un aviso la primera vez que cada usuario lo ve.
- **1.2** — Cada usuario activa o desactiva el ícono módulo por módulo.
- **1.1** — En los módulos se muestra solo el ícono, y cada usuario puede ocultarlo.
- **1.0** — Módulos donde se muestra cada video, enlace público para compartir y conteo de vistas del enlace.
