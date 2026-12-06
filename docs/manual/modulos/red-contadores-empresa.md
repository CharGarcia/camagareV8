---
titulo: Red Contable
resumen: Activa la Red Contable de CaMaGaRe para que contadores inscritos registren por tu empresa los cobros y pagos que les pidas.
categoria: Contabilidad
ruta_modulo: modulos/red-contadores-empresa
tipo: modulo
visibilidad: todos
etiquetas: red contable, red de contadores, contador externo, delegar, tercerizar, outsourcing contable, ayuda contable, solicitar trabajo, registrar ingresos, registrar egresos, cobros, pagos, contador freelance, en revisión, revisión de la red, aprobado, rechazado, avance
version: 1.2
orden: 0
estado: activo
---

La Red Contable son contadores inscritos en CaMaGaRe que pueden registrar en el sistema,
por tu empresa, el trabajo que no alcanzas a hacer. Desde esta pantalla activas la Red, eliges
qué trabajos delegas y envías solicitudes. Un supervisor de CMG coordina cada solicitud.

## Qué es y para qué sirve

Sirve para delegar trabajo contable a contadores de confianza sin darles una cuenta en tu
empresa. Por ahora la Red puede registrar **Ingresos (cobros)** y **Egresos (pagos)**.

Así funciona:

1. Tu empresa activa la Red y envía una solicitud («Cobros de noviembre») con los archivos de respaldo.
2. El supervisor de CMG la revisa y se la asigna a un contador de la Red.
3. El contador registra el trabajo. Todo lo que registra queda **«En revisión»**: no genera asiento contable todavía.
4. Otro contador de mayor rango revisa cada registro y lo aprueba, lo devuelve para corregir o lo rechaza.
5. Lo aprobado queda como cualquier otro cobro o pago de la empresa, con su asiento.

**Confidencialidad:** los miembros de la Red no ven el nombre ni el RUC de tu empresa.
Trabajan con un código (seudónimo) y solo se comunican con el supervisor de CMG, nunca contigo
directamente. Solo entran a lo que cada solicitud permite y mientras está abierta. Todo lo que
hacen queda registrado.

## Requisitos previos

- Un **administrador** de la empresa debe activar la Red y aceptar los términos.
- Los usuarios que envían solicitudes necesitan permiso en este módulo
  (`/config/permisos-modulos`).

## Cómo se usa

### Activar la Red

1. Entra a **Red Contable** y pulsa **Activar la Red** (botón con engranaje, junto a **Excel**).
2. Marca los trabajos que delegas (Ingresos, Egresos o ambos).
3. Lee los términos, marca **Leí y acepto los términos** y pulsa **Activar**.

Luego el mismo botón se llama **Configurar la Red**. Ahí cambias los trabajos delegados o
desactivas la Red.

### Enviar una solicitud

1. Pulsa **Nueva solicitud** (arriba a la derecha).
2. Elige el trabajo, escribe un título y, si quieres, la fecha límite.
3. En **¿Qué necesitas?** describe el trabajo: periodo, documentos, cuentas, indicaciones.
4. Adjunta los archivos de respaldo: estados de cuenta, Excel, XML, PDF…
5. Pulsa **Enviar solicitud**.

### Seguir una solicitud

Haz clic en la fila para abrirla:

- **Solicitud**: los datos que enviaste. Se pueden cambiar mientras está *Solicitada* o *Asignada*.
- **Archivos**: agrega más respaldos mientras la solicitud está abierta.
- **Mensajes**: conversación con el supervisor de CMG.
- **Información** (solo administradores): quién la creó y la modificó, y su historial.

La columna **Avance** muestra cuántas transacciones registró la Red y cuántas ya están aprobadas
(por ejemplo *3/5*).

### Lo que registra la Red en Ingresos y Egresos

Cada cobro o pago que registra la Red aparece en **Ingresos** o **Egresos** con la insignia
**En revisión (Red)**. Mientras está así reserva el saldo de lo que cobra o paga, pero no tiene
asiento ni cuenta en bancos, caja ni reportes, y nadie de la empresa lo puede modificar ni anular.

Un contador de mayor nivel (o el supervisor de CMG) lo revisa:

- **Aprobado**: pasa a *Registrado*, se genera su asiento y cuenta en bancos y reportes como
  cualquier otro.
- **Devuelto**: vuelve al contador para corregirlo; sigue *En revisión (Red)*.
- **Rechazado**: queda *Anulado* y libera el saldo que reservaba.

Cuando todo está revisado, la solicitud pasa a *Terminada*.

## Campos del formulario

| Campo | Obligatorio | Qué significa |
|-------|-------------|---------------|
| Trabajo | Sí | Qué debe registrar la Red: Ingresos (cobros) o Egresos (pagos). Solo aparecen los trabajos que delegaste. |
| Título | Sí | Un nombre corto para reconocer la solicitud (hasta 200 caracteres). |
| Fecha límite | No | Hasta cuándo necesitas el trabajo. No puede ser anterior a hoy. |
| ¿Qué necesitas? | No | Las indicaciones para el contador. No escribas contraseñas ni claves. |
| Archivos de respaldo | No | Hasta 20 archivos de 10 MB cada uno (PDF, XML, Excel, CSV, imágenes, Word, ZIP, TXT). |

## Permisos

- **Activar, configurar o desactivar la Red**: solo administradores (nivel 2) y superadministradores (nivel 3).
- **Ver**: el listado de solicitudes.
- **Crear**: enviar solicitudes nuevas.
- **Modificar**: cambiar una solicitud, agregar o quitar archivos y cancelarla.
- **Acceso total**: ve las solicitudes de toda la empresa. Sin acceso total, cada usuario ve solo las que él envió.

## Reglas de negocio

- La Red solo puede entrar a la empresa mientras esté **activa**. Si la desactivas, nadie de la
  Red puede entrar desde ese momento. Las solicitudes abiertas quedan en pausa hasta que la
  vuelvas a activar, y al reactivarla hay que aceptar los términos otra vez.
- Solo puedes pedir trabajos que hayas delegado en la configuración.
- Una solicitud se puede **cambiar o cancelar** solo mientras está *Solicitada* o *Asignada*.
  Cuando el contador ya empezó, pide los cambios por **Mensajes**.
- Cancelar pide un motivo. La solicitud no se borra: queda en el listado como *Cancelada*.
- Enviar dos veces la misma solicitud (doble clic o reintento tras un error de conexión) no
  crea otra: el sistema avisa que ya estaba registrada.
- Los archivos quitados no se borran del servidor: quedan guardados para la auditoría.

Estados de una solicitud:

| Estado | Qué significa |
|--------|---------------|
| Solicitada | La enviaste; el supervisor todavía no la asigna. |
| Asignada | Ya tiene un contador, que aún no empieza. |
| En proceso | El contador está registrando. |
| Entregada / En revisión | El contador terminó y un revisor está revisando lo registrado. |
| En corrección | El revisor devolvió algún registro para corregirlo. |
| Terminada | Todo lo registrado fue revisado. |
| Cancelada | La cancelaste (o el supervisor la cerró); se muestra el motivo. |

## Integraciones con otros módulos

- **Ingresos y Egresos**: ahí aparece lo que registra la Red, marcado «En revisión (Red)» hasta
  que se aprueba (pasa a *Registrado*) o se rechaza (queda *Anulado*).
- **Contabilidad**: el asiento se genera recién cuando el revisor aprueba el registro.

## Errores frecuentes

- **«Solo un administrador de la empresa puede activar o desactivar la Red»**: pídele a un administrador que lo haga.
- **«La empresa no delegó ese trabajo a la Red»**: actívalo en **Configurar la Red**.
- **«La solicitud ya está en proceso»**: el contador ya empezó; escribe al supervisor en **Mensajes**.
- **«Los términos se actualizaron»**: recarga la página, vuelve a leer los términos y acéptalos.
- **«Tipo de archivo no permitido»**: convierte el archivo a PDF, Excel o ZIP.

## Historial de cambios

- **1.2** — Lo que registra la Red aparece en Ingresos y Egresos **En revisión (Red)** y, al revisarse, queda *Registrado* (aprobado) o *Anulado* (rechazado).
- **1.1** — El servicio pasa a llamarse **Red Contable CaMaGaRe** (antes Red de Contadores).
- **1.0** — Versión inicial: activar la Red, solicitudes con archivos y mensajes con el supervisor.
