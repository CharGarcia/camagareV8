# Anulación en el SRI desde el sistema — Diseño de la fase 1 (Factura de venta)

> Documento de diseño para revisión. **No es el manual del usuario** (ese irá en
> `docs/manual/guias/anulacion-en-el-sri.md` cuando exista) y no se publica en
> `/documentacion`. Fecha: 21-12-2026. Estado: **fase 1 implementada (Factura de venta), pendiente de la primera anulación real**.

## 1. Objetivo

Que el usuario anule un comprobante electrónico **en el SRI y en el sistema con un solo
botón**, sin entrar al portal. El servidor de CaMaGaRe abre un navegador invisible, inicia
sesión con el RUC y la clave del SRI que la empresa ya guardó en *Descargas SRI*, llena el
formulario *Solicitud de anulación de comprobantes*, lo envía, lee la respuesta y, cuando el
SRI confirma, ejecuta la anulación interna que el módulo ya tiene (`anular()`).

La fase 1 cubre **Factura de venta**. El diseño es común para que los demás módulos se
sumen después (ver §11).

## 2. Lo verificado en el portal (21-12-2026)

| Punto | Resultado |
|---|---|
| Pantalla | `.../comprobantes-electronicos-internet/pages/solicitud/anulacion/menuAnulacion.jsf` |
| Captcha en el formulario | **No hay**: 0 coincidencias de `recaptcha` en el DOM y sin el logo de reCAPTCHA |
| Captcha en el inicio de sesión | No hay (el login Keycloak de `scripts/sri_scraper.js` ya funciona sin él) |
| Campos (todos obligatorios) | Tipo de comprobante (select), Fecha autorización (`dd/mm/aaaa`), Clave acceso, No. Autorización, Identificación receptor, Correo electrónico receptor |
| Nota del SRI | *"La información ingresada debe ser igual a la información consignada en el comprobante electrónico."* |

**Sin verificar todavía** porque no había ningún documento real que anular. Se verificará
con la primera anulación real, mirando juntos:

- El mensaje exacto que devuelve el SRI al pulsar **Solicitar** (éxito y errores).
- Si aparece algún captcha al pulsar Solicitar (filtro `recaptcha` en la pestaña Network).
- Si la factura pasa a *Anulado* de inmediato o queda *Pendiente de anular*.
- Qué responde después el webservice de autorización para esa clave (ver §7.3).
- Los `value` del select *Tipo de comprobante* (el script elige por el **texto** de la
  opción, así que no dependemos de ellos).

**Regla fija del diseño**: el sistema **no usa 2captcha ni ningún mecanismo para resolver
captchas** en la anulación. Si en el futuro el SRI pone un captcha en este formulario, la
anulación pasa al modo extensión (§10), donde el usuario lo resuelve en su navegador.

## 3. Dónde corre

En el **servidor de CaMaGaRe**, igual que la descarga automática: Node.js + Playwright
(Chromium), lanzado desde PHP con `proc_open`. En Linux corre bajo `xvfb-run`; en Windows
(local) corre directo. La clave del SRI viaja a Node por **stdin**, nunca por argumentos
ni por variables de entorno, igual que hoy.

La anulación usa **navegador sin perfil persistente** (`usarPerfil = false`). No necesita la
reputación de reCAPTCHA, y así no compite por el perfil `.sri_profile` con una descarga que
corra al mismo tiempo.

## 4. Datos que se envían al SRI (Factura de venta)

| Campo del SRI | Origen |
|---|---|
| Tipo de comprobante | `Factura` (código `01` de la clave de acceso, posiciones 9-10) |
| Fecha autorización | `ventas_cabecera.fecha_autorizacion` en `d/m/Y` |
| Clave acceso | `ventas_cabecera.clave_acceso` |
| No. Autorización | La misma clave de acceso (en ventas no hay `numero_autorizacion`: el número es la clave) |
| Identificación receptor | `cliente_ruc` de la factura, **como quedó en el comprobante** |
| Correo electrónico receptor | **Primer correo** (ver §4.1) |

### 4.1 Correo del receptor: solo el primero

Un cliente puede tener varios correos en su ficha (`ana@x.com; pagos@x.com`). Al SRI se
envía **solo el primero**:

1. Fuente principal: el campo adicional **«Correo del cliente»** de la propia factura, porque
   el SRI exige que el dato sea igual al del comprobante, y la ficha del cliente puede haber
   cambiado después de emitir. Ese campo lo pone `conCorreoClienteInfoAdicional()`.
2. Si la factura no lo tiene: el campo `email` de la ficha del cliente.
3. De ese texto se toma el **primer correo válido**, separando por espacios, `,` y `;` (el
   mismo separador que usa el envío de comprobantes, `preg_split('/[\s,;]+/')`) y validando
   con `FILTER_VALIDATE_EMAIL`. Se respeta tal cual está escrito: no se pasa a minúsculas.
4. Si no hay ningún correo válido, el modal pide escribir uno antes de enviar. No se envía
   la solicitud sin correo.

Pieza común nueva: `App\Helpers\Correos::primero(?string $texto): ?string`, que comparte
la lógica de separación con `PortalComprobantesService::correosValidos()`.

## 5. Reglas antes de conectarse al SRI (servidor)

En `App\Rules\SriAnulacionRules` (común) más las reglas propias de cada módulo. Si alguna
falla, no se abre el navegador.

1. Estado `autorizado` y clave de acceso de 49 dígitos.
2. **Producción** (`tipo_ambiente = '2'`). Un documento de pruebas no existe en el portal
   de producción: se anula solo en el sistema, como hoy.
3. **Plazo**: hasta el día 7 del mes siguiente a la emisión (`PlazoAnulacionSri::vencido()`).
4. **No es Consumidor Final** (`FacturaVentaRules::validarReglasAnulacion()`).
5. **Sin nota de crédito vigente** (`verificarSinNotasCredito()`).
6. **Período contable abierto**: si no, el SRI la anularía y el sistema no podría reflejarlo.
7. **Credenciales SRI configuradas** y `login_bloqueado = false` en `sri_config_descarga_auto`.
8. **Sin otra solicitud activa** para la misma clave (§6).
9. **El usuario puede anular en el SRI** (§9.1): nivel 3, nivel 2 con permiso *Actualizar*, o
   nivel 1 con permiso *Actualizar* **y** la casilla *Anular en el SRI* encendida.

La excepción de superadministrador para anular fuera de las reglas **no aplica** aquí: el
SRI rechazaría la solicitud igual. Esa excepción sigue existiendo solo en el botón actual
*Anular* (solo en el sistema).

## 6. Base de datos

Tabla operativa nueva `sri_anulaciones` (`database/2026-12-21_sri_anulaciones.sql`):

| Campo | Tipo | Nota |
|---|---|---|
| `id` | serial PK | |
| `id_empresa` | int | §4 |
| `modulo` | varchar(40) | `factura_venta` (después `nota_credito`, `retencion_compra`, …) |
| `id_documento` | int | id en la tabla del módulo |
| `tipo_comprobante` | char(2) | `01`, `03`, `04`, `05`, `06`, `07` |
| `clave_acceso` | varchar(49) | |
| `fecha_autorizacion` | timestamp | la enviada |
| `identificacion_receptor` | varchar(20) | la enviada |
| `correo_receptor` | varchar(150) | la enviada (solo el primer correo) |
| `estado` | varchar(20) | ver abajo |
| `mensaje_sri` | text | texto que devolvió el portal |
| `intentos` | smallint | |
| `enviado_at`, `confirmado_at` | timestamp | |
| `token_guardado` | varchar(64) | §8 |
| auditoría §5 | | `created_at/by`, `updated_at/by`, `eliminado`, `deleted_at/by` |

Índice único parcial: `(id_empresa, clave_acceso) WHERE eliminado = false AND estado IN
('procesando','enviada','pendiente_receptor','anulada_sri')`. Así es imposible tener dos
solicitudes vivas para el mismo comprobante.

**Estados**

```
procesando ──► enviada ──► anulada_sri ──► completada      (anulado también en el sistema)
     │            │              └────────► error_sistema   (SRI anuló; el sistema no pudo: período cerrado, etc.)
     │            └──► pendiente_receptor ──► anulada_sri / sin_efecto   (fase 3: NC, ND, retenciones)
     ├──► rechazada_sri      (el SRI respondió con un error: datos no coinciden, fuera de plazo…)
     └──► error_verificar    (se cortó la conexión: no sabemos si el SRI la recibió)
```

## 7. Flujo

### 7.1 Pantalla (Factura de venta): el mismo botón **Anular**

**No se agrega ningún botón.** Se usa el botón **Anular** que ya existe en el pie del modal
(`btnAnularFacturaModal` → `window.anularFactura()`). Lo que cambia es lo que hace después de
las validaciones que ya tiene (Consumidor Final y plazo del día 7, con la excepción del
superadministrador):

1. Antes de la confirmación consulta `prepararAnulacionAjax` (rápido, sin abrir el
   navegador). El servidor responde uno de estos **modos**:

   | Modo | Cuándo | Qué hace el botón |
   |---|---|---|
   | `solo_sistema` | Borrador, ambiente de pruebas, o el webservice ya **no** la reporta como AUTORIZADO (se anuló a mano en el portal) | Igual que hoy: confirma y llama a `anularAjax` |
   | `sri_y_sistema` | Autorizada en producción, sigue AUTORIZADO en el SRI y la empresa tiene la clave SRI configurada y no bloqueada | Confirmación nueva (abajo) y anulación en el SRI + sistema |
   | `sin_credenciales` | Autorizada en producción, pero sin clave SRI o con el login bloqueado | Aviso: *anúlela en el portal del SRI o registre la clave en Descargas SRI → Contraseña SRI* (nivel 2). No anula |
   | `en_curso` | Ya hay una solicitud viva para esa clave | Muestra el estado de esa solicitud. No envía otra |
   | `sin_permiso_sri` | Autorizada en producción, pero el usuario es nivel 1 sin la casilla *Anular en el SRI* (§9.1) | Aviso: *«La anulación en el SRI la hace un administrador. Pídasela, o anúlela en el portal del SRI y luego pulse Anular.»* No anula |

   Superadministrador **fuera de las reglas** (Consumidor Final o plazo vencido): el SRI
   rechazaría la solicitud, así que sigue el flujo de hoy (`solo_sistema`, con motivo
   obligatorio). Ese flujo sigue exigiendo que el SRI ya no la reporte como AUTORIZADO.

2. Confirmación en modo `sri_y_sistema`: título *¿Anular en el SRI y en el sistema?*, los 6
   datos que se enviarán (correo editable solo si está vacío) y el aviso *«Se anulará primero
   en el SRI y luego en el sistema. No se puede revertir»*. Botón *Sí, anular*.
3. Progreso en vivo dentro del mismo Swal que hoy dice *Procesando anulación…*: *Ingresando al
   SRI… / Llenando la solicitud… / Enviando… / Verificando… / Anulando en el sistema…*. Dura
   unos 20 a 40 s. El botón queda desactivado con la bandera `anulandoFactura` (hoy solo se
   desactiva el botón; la bandera se agrega antes del primer `await`, §8).

**Aviso en la pestaña SRI.** El recuadro amarillo *Plazos permitidos para anular una factura*
suma una línea, según el caso:

- Con clave SRI configurada: *«Puede anular esta factura **directamente con el botón Anular**:
  el sistema la anula primero en el SRI y luego aquí, sin entrar al portal.»*
- Sin clave SRI: *«Para anular en el SRI desde el sistema, registre la clave del SRI en
  Descargas SRI → Contraseña SRI. Mientras tanto, anúlela en el portal y luego pulse Anular.»*

El recuadro *Datos para anular en el SRI* se queda (sirve para anular a mano si hace falta),
pero el campo **Correo del Cliente** muestra solo el **primer correo**, el mismo que se enviará.
- Resultado:
  - **Completada**: *«Anulada en el SRI y en el sistema»*. El modal recarga y la fila queda
    tachada (marca global de anulados).
  - **Rechazada por el SRI**: se muestra el mensaje del SRI tal cual; no cambia nada.
  - **Error, verificar**: *«No se pudo confirmar la respuesta del SRI. Se volverá a verificar
    automáticamente; no la envíe de nuevo»*.
  - **SRI anuló pero el sistema no pudo**: aviso con el motivo y el botón **Anular** normal
    habilitado (ya pasará la verificación SRI).
- En la pestaña SRI, una tabla *Solicitudes de anulación* muestra el historial (fecha,
  usuario, estado, mensaje del SRI).

### 7.2 Servidor

```
FacturaVentaController::prepararAnulacionAjax()    (requireActualizar, como anularAjax)
  └─ SriAnulacionService::modo('factura_venta', $id, …)  → solo_sistema | sri_y_sistema | sin_credenciales | en_curso
                                                           + los 6 datos a enviar

FacturaVentaController::anularAjax()               (el mismo endpoint de hoy, requireActualizar)
  ├─ modo solo_sistema → FacturaVentaService::anular() como hoy (respuesta JSON)
  └─ modo sri_y_sistema → respuesta en líneas JSON con progreso (como ejecutarDescargaManualAjax)
       └─ SriAnulacionService::solicitar('factura_venta', $id, $idEmpresa, $idUsuario, $token, $correoManual)
       1. Transacción corta:
          - GuardadoUnicoService::previo($token) → si ya existe, devolver esa solicitud.
          - pg_advisory_xact_lock(hashtext('anulacion_sri:' || id_empresa || ':' || clave))
          - Rules (§5) + INSERT sri_anulaciones estado = 'procesando'
          - GuardadoUnicoService::registrar(...) · LogSistemaService 'SOLICITAR_ANULACION_SRI'
          COMMIT
       2. Fuera de la transacción (no se mantiene una transacción abierta 40 s):
          proc_open node scripts/sri_anulacion.js  ← stdin: credenciales + 6 campos
          lee líneas JSON: progress / credenciales_invalidas / finish
       3. Según el resultado: actualizar estado + mensaje_sri + log.
          credenciales_invalidas → SriConfigDescarga::bloquearLogin() (igual que la descarga).
       4. Si quedó 'enviada': verificar (§7.3) y, si procede, anular en el sistema (§7.4).
```

`SriAnulacionService` no conoce los detalles de cada módulo. Cada módulo registra un
adaptador en `App\Helpers\AnulacionSri::CATALOGO`: tabla, cómo leer los 6 datos, reglas
propias y qué método `anular()` llamar. Mismo patrón que `InformacionRegistro::CATALOGO`.

### 7.3 Cómo se confirma que quedó anulada

Dos fuentes, en este orden:

1. **El mensaje del portal** al pulsar Solicitar (éxito o error). Es la respuesta directa.
2. **El webservice de autorización** (`SriEnvioService::verificarAutorizacion`), sin captcha.
   Si deja de reportar `AUTORIZADO`, queda confirmado.

**Riesgo conocido**: un comentario de `FacturaVentaService::anular()` dice que en documentos
migrados el webservice sigue reportando `AUTORIZADO` aunque el documento esté dado de baja.
Si eso pasa también con una anulación hecha por el portal, la confirmación tiene que salir
del portal: el script consultaría el estado en la opción de consulta de solicitudes del menú
de anulación. Se decide con la primera anulación real (§2).

### 7.4 Anulación en el sistema

`FacturaVentaService::anular()` recibe un parámetro nuevo, `?int $idAnulacionSri`. Cuando
viene, la verificación contra el webservice (paso 1 del método) acepta como prueba la
solicitud en estado `anulada_sri`, aunque el webservice siga diciendo `AUTORIZADO`. **Todo lo
demás corre igual**: nota de crédito, período, ingresos, asiento, inventario, consignación,
casilleros 104, log y correo de aviso. No se usa `$verificarSri = false`, porque ese
parámetro también se salta la validación de notas de crédito.

### 7.5 Cron (seguimiento)

Nueva sección en `app/cron/cron_runner.php`: `SriAnulacionSeguimientoService::procesar()`.

- `error_verificar` (máximo 24 h): consulta el webservice. Si ya no está autorizada, pasa a
  `anulada_sri` y anula en el sistema. Si sigue autorizada, la marca `rechazada_sri` con
  *«El SRI no registró la solicitud; puede enviarla otra vez»*.
- `anulada_sri` con error al anular en el sistema: reintenta una vez al día y avisa.
- (Fase 3) `pendiente_receptor`: revisión diaria hasta 5 días hábiles; luego `sin_efecto`.
- Aviso en el navbar (`ContadoresNavbarService`) cuando una solicitud termina en algo
  distinto de *completada*.

## 8. Concurrencia y doble clic

- **Navegador**: bandera `anulandoSri` antes del primer `await` y botón desactivado (§8 de
  CLAUDE.md). `token_guardado = CMG_nuevoTokenGuardado()` al abrir la ventana de confirmación.
- **Servidor**: `GuardadoUnicoService` + candado `anulacion_sri:` + índice único parcial. Un
  reintento tras *Error de conexión* devuelve la solicitud existente; no envía otra al SRI.
- **Antes de reenviar** una solicitud en `error_verificar`, se consulta el webservice.
- **Una sesión SRI por empresa a la vez**: candado de sesión de PostgreSQL
  (`pg_try_advisory_lock(hashtext('sri_portal:' || id_empresa))`) mientras corre Node. Si
  hay una descarga automática o asistida corriendo, responde *«Hay otra conexión al SRI en
  curso para esta empresa; intente en un momento»*. La descarga toma el mismo candado.

## 9. Seguridad y auditoría

- La clave SRI se descifra solo en `SriAnulacionService` y va por stdin. **Nunca** se guarda
  en `log_sistema`, en `mensaje_sri` ni en el log de depuración.
- Las capturas de pantalla de error se guardan en `storage/sri_anulacion/{id_empresa}/`, **no**
  en `public/`. Hoy `sri_scraper.js` las guarda en `public/sri_debug`, que es accesible por
  URL: conviene moverlas también, en un cambio aparte.
- `log_sistema`: `SOLICITAR_ANULACION_SRI`, `RESPUESTA_ANULACION_SRI` (estado + mensaje),
  `ANULAR` (el de siempre, con `id_anulacion_sri`). Se ven en la pestaña *Información*.
- Solo producción, solo documentos de la empresa en sesión, con el permiso del módulo y los
  registros propios de §6 (un usuario sin acceso total solo anula lo que él creó).

### 9.1 Quién puede anular en el SRI (decidido 21-12-2026)

Anular en el SRI no se puede revertir, así que pide más que la anulación interna:

| Nivel | Puede anular en el SRI |
|---|---|
| 3 Superadministrador | Siempre |
| 2 Administrador | Con el permiso **Actualizar** del módulo (el mismo que hoy exige Anular) |
| 1 Usuario | Con **Actualizar** **y** la casilla **Anular en el SRI** encendida por un administrador. **Apagada por defecto** |

Un nivel 1 sin la casilla sigue pudiendo anular **solo en el sistema** lo que el SRI ya no
reporta como autorizado (modo `solo_sistema`), igual que hoy.

**Casilla por usuario — pieza común nueva, mismo patrón que `PestanasModulo` /
`VendedoresModulo`, pero al revés (lista de habilitados, no de ocultos):**

- Catálogo `App\Helpers\AccionesModulo::CATALOGO`: ruta MVC → acciones especiales, p. ej.
  `'modulos/factura_venta' => ['titulo' => 'Factura de venta', 'acciones' => ['anular_sri' =>
  ['titulo' => 'Anular en el SRI', 'icono' => 'bi-slash-circle']]]`. Las fases 2 y 3 suman
  sus módulos aquí.
- Tabla `usuarios_acciones_permitidas` (`id_empresa`, `id_usuario`, `ruta`, `accion` + campos
  de auditoría): una fila = acción habilitada. Sin fila = no puede. Es **por empresa**.
- En `/config/permisos-modulos` aparece sola la tarjeta **Acciones especiales — {módulo}**,
  con una casilla por acción para el usuario de nivel 1 seleccionado. Para niveles 2 y 3 se
  muestra marcada y deshabilitada (*«Los administradores siempre pueden»*). Habilitar o
  quitar queda en `log_sistema` (`HABILITAR_ACCION` / `QUITAR_ACCION`).
- `AccionesModuloService::crear()->puede($idUsuario, $nivel, $idEmpresa, $ruta, 'anular_sri')`
  es la única función que lo resuelve. La llaman `SriAnulacionService::modo()` (pantalla) y
  `SriAnulacionService::solicitar()` (servidor, otra vez, aunque la pantalla ya lo filtró).
- Manual: sección nueva en `docs/manual/config/permisos-modulos.md`.

## 10. Plan B: modo extensión

Si el SRI agrega un captcha a este formulario, el sistema no lo resuelve (§2). En ese caso
la solicitud queda en `procesando` y la extensión de Chrome (nueva versión) abre
`menuAnulacion.jsf` con los 6 campos llenos. El usuario resuelve el captcha y pulsa
Solicitar, y la extensión envía el resultado a `anulacionResultadoAjax` con su token, como
hoy hace con los comprobantes recibidos. El resto del flujo (§7.3–7.5) no cambia.

## 11. Fases

| Fase | Alcance |
|---|---|
| **1** | Tabla, `SriAnulacionService`, `SriAnulacionRules`, `Correos::primero()`, `scripts/sri_anulacion.js` (login reutilizado), cron de seguimiento, Factura de venta, manual |
| 2 | Liquidación de compra, Guía de remisión, Factura de reembolso (anulación directa, igual que la factura) |
| 3 | Nota de crédito, Nota de débito, Retenciones en compras: estado `pendiente_receptor` y seguimiento de 5 días hábiles |
| 4 (idea) | Bandeja *Solicitudes de anulación recibidas*: aceptar o rechazar desde el sistema las anulaciones que otros piden sobre comprobantes emitidos a la empresa |

## 12. Archivos de la fase 1

| Archivo | Qué |
|---|---|
| `database/2026-12-21_sri_anulaciones.sql` | Tabla + índices |
| `database/2026-12-21_usuarios_acciones_permitidas.sql` | Casilla por usuario (§9.1) |
| `app/Helpers/AccionesModulo.php` + `app/Services/AccionesModuloService.php` (+ Repository, Rules) | Catálogo, `puede()`, guardar casillas |
| Tarjeta *Acciones especiales* en `/config/permisos-modulos` | Vista + endpoint de guardado |
| `app/repositories/modulos/SriAnulacionRepository.php` | CRUD, `getBaseWhere` |
| `app/Rules/SriAnulacionRules.php` | Reglas comunes §5 |
| `app/Services/Sri/SriAnulacionService.php` | Orquesta §7.2 |
| `app/Services/Sri/SriAnulacionSeguimientoService.php` | Cron §7.5 |
| `app/Helpers/AnulacionSri.php` | Catálogo de módulos (adaptadores) |
| `app/Helpers/Correos.php` | `primero()` |
| `scripts/sri_portal_comun.js` | `loginKeycloak`, `ir`, detección de credenciales inválidas, salida JSON (extraídos del scraper, sin cambiar su comportamiento) |
| `scripts/sri_anulacion.js` | Login → menú anulación → llenar → Solicitar → leer respuesta |
| `FacturaVentaService::anular()` | Parámetro `$idAnulacionSri` (§7.4) |
| `FacturaVentaController::prepararAnulacionAjax()` + `anularAjax()` | Modo de anulación; `anularAjax` suma el camino con progreso |
| `factura_venta/index.php` | `anularFactura()` consulta el modo y muestra la confirmación y el progreso; aviso en la pestaña SRI; primer correo en *Datos para anular*; historial de solicitudes. **Sin botón nuevo** |
| `app/cron/cron_runner.php` | Sección de seguimiento |
| `tools/test_anulacion_sri.php` | Reglas, primer correo, estados, doble envío (sin tocar el SRI) |
| `docs/manual/guias/anulacion-en-el-sri.md` + `docs/manual/modulos/factura-venta.md` | Manual |

## 13. Decisiones pendientes

| # | Tema | Propuesta |
|---|---|---|
| 1 | Botón | **Decidido (21-12-2026)**: se usa el botón **Anular** existente; no hay botón nuevo. Aviso en la pestaña SRI |
| 2 | Permiso | **Decidido (21-12-2026)**: nivel 3 siempre; nivel 2 con *Actualizar*; nivel 1 con *Actualizar* + casilla *Anular en el SRI* por usuario y empresa (§9.1). La opción de solicitar la anulación para que la apruebe un administrador (módulo Aprobaciones) queda para después |
| 3 | Correo vacío | Pedirlo en la ventana de confirmación (no se guarda en la ficha) |
| 4 | Primera anulación real | Hacerla con la consola abierta para cerrar los puntos de §2 antes de liberar el botón a todos |

## 14. Cómo quedó implementada la fase 1 (21-12-2026)

Diferencias con lo diseñado arriba:

- **Dos endpoints, un solo botón**: el botón **Anular** de siempre llama primero a
  `prepararAnulacionAjax` (decide el modo, consulta el webservice) y, si corresponde,
  a `anularEnSriAjax` (líneas NDJSON de avance + resultado final, `ignore_user_abort`).
  `anularAjax` queda igual para el flujo «solo sistema» y la excepción del superadmin
  fuera de reglas (esa nunca va al SRI).
- **Puesta en marcha**: `config/app.php` → `sri_anulacion.modo` = `off` | `superadmin`
  (por defecto) | `todos`. Pasar a `todos` después de la primera anulación real exitosa.
- **Casilla por usuario**: tarjeta **Acciones especiales** en `/config/permisos-modulos`,
  solo para usuarios de nivel 1 (igual que las demás tarjetas por usuario). Catálogo
  `App\Helpers\AccionesModulo`, tabla `usuarios_acciones_permitidas`.
- **Ensayo sin enviar**: `php tools/sri_anulacion_prueba.php --empresa=ID --factura=ID`
  llena el formulario del portal, lo relee y se detiene antes de «Solicitar». No graba
  nada. Hacerlo en producción con una factura real antes de la primera anulación.
- **Prueba sin SRI**: `php tools/test_anulacion_sri.php` (dobles de portal, credenciales
  y documento; debe terminar en `TODO OK`).
- **Cron**: `SriAnulacionSeguimientoService` en `app/cron/cron_runner.php`; nunca reenvía
  al portal, solo consulta el webservice; cada solicitud se mira cada 15 min como máximo.
- `scripts/sri_portal_comun.js` es una copia de las piezas de login del scraper;
  `sri_scraper.js` no se tocó.
- Pendiente aparte: `sri_scraper.js` guarda capturas en `public/sri_debug` (accesible
  por URL) y la descarga no toma el candado `sri_portal:` que sí toma la anulación.

### 14.1 Liquidación de compra (21-12-2026)

- Adaptador `LiquidacionCompraAnulable` (código 03, receptor = proveedor; correo del campo
  adicional «correo del proveedor»). Reglas en `LiquidacionCompraService::validarAnulableEnSri()`:
  no anulada, plazo del día 7 (también en el servidor) y período contable abierto.
- Piezas comunes nuevas, para los módulos que siguen: `XmlComprobanteSri` (lee factura,
  liquidación, NC, ND y retención, sueltos o dentro de `<autorizacion>`/`<autorizaciones>`),
  `App\Traits\AnulacionSriAjaxTrait` (los tres endpoints; el controlador solo define
  `moduloAnulacionSri()`) y `public/js/anulacion-sri.js` (`CMG_AnulacionSri.intentar()` /
  `cargarPestana()`). Factura de venta pasó a usarlas.
- Opciones del select «Tipo de comprobante» del portal (captura del usuario, 21-12-2026):
  *Factura*, *Liquidación de compra de bienes y prestación de servicios*, *Notas de Crédito*,
  *Notas de Débito*, *Guías de Remisión*, *Comprobante de Retención*. Cada adaptador envía el
  texto exacto en `tipo_texto`; el script conserva búsqueda por prefijo/«contiene»/código como respaldo.

### 14.2 Nota de crédito, retención de compra y factura de reembolso (21-12-2026)

- Adaptadores `NotaCreditoAnulable` (04, receptor = cliente, `modulos/notas_credito`),
  `RetencionCompraAnulable` (07, receptor = proveedor/sujeto retenido, `modulos/retenciones_compras`,
  estado propio «autorizada»/«anulada») y `FacturaReembolsoAnulable` (01 «Factura», receptor =
  cliente, `modulos/factura-reembolso`). Guías de remisión: no se anulan desde el sistema (decisión
  del usuario).
- `App\Services\Sri\Anulacion\GuardiaAnulacionSri`: piezas comunes de los Services —
  `exigirNoAutorizada()` (no anular en el sistema mientras el webservice diga AUTORIZADO, salvo
  solicitud del sistema aceptada: `enviada`/`anulada_sri`, mismo módulo, documento y clave) y
  `validarPlazo()`. Cada Service expone `validarAnulableEnSri()` con las mismas reglas que exige
  después `anular()` (reembolso: sin cobros vigentes), para no anular en el SRI algo que el sistema
  luego rechazaría. `anular()` recibe `?int $idAnulacionSri` al final (llamadas existentes intactas).
- **Aceptación del receptor** (NC, retención): el script lee «… se encuentra en estado X»; X =
  ANULADO → `aceptada`; otro estado → `pendiente_receptor`. «Enviada con éxito» sin estado →
  `aceptada` solo para 01/03, si no `pendiente_receptor`. `aplicarResultado()` deja la solicitud en
  `pendiente_receptor` sin tocar el documento; el seguimiento la revisa cada hora (webservice
  ANULADO → `anulada_sri` + completar) y a las 240 h la deja `sin_efecto`. **No verificado aún
  contra el portal real**: confirmar con la primera NC/retención anulada.
- **Solicitudes trabadas** (pruebas durante la puesta en marcha): para 01/03, si la solicitud está
  en `error_verificar` o en `procesando` hace más de 10 min, `modo()` consulta el webservice al
  pulsar Anular: AUTORIZADO → `rechazada_sri` (se puede pedir otra vez); ANULADO → `anulada_sri`
  (completar en el sistema). El seguimiento hace lo mismo a los 15 min (24 h para 04/07).
- Sin clave del SRI / clave rechazada: `modo()` devuelve `sin_credenciales` con `clave_bloqueada`,
  el motivo y `enlace` = `modulos/descargas_sri`; la pantalla ofrece *Ir a Descargas SRI*. Guardar
  la clave en Descargas SRI pone `login_bloqueado = false`.
