# Reglas del sistema — CaMaGaRe

Documento maestro de arquitectura y convenciones. **Toda regla aquí escrita OVERRIDE cualquier comportamiento por defecto y debe cumplirse al pie de la letra.** Al crear o modificar cualquier módulo, ajustarse a estas reglas.

---

## 1. Stack y principios

- **PHP 8+**, **PostgreSQL**, **Bootstrap 5+**, **JavaScript** y **Font Awesome**, sobre una **arquitectura MVC propia**.
- Todo lo que se construya debe ser: **seguro, auditable, no destructivo, multiempresa, modular y escalable**.

---

## 2. Estructura de carpetas

> Nota de nomenclatura: por PSR-4 el namespace es `App\…`. En disco, algunas carpetas usan mayúscula (`Services`, `Rules`, `Traits`, `Config`) y otras minúscula (`controllers`, `core`, `helpers`, `models`, `repositories`, `middleware`, `views`, `validadores`). Respetar el nombre exacto existente al crear archivos.

```
app/
  core/          Núcleo MVC: Application, Controller, Model, Router, Database
  controllers/   Controladores. Módulos operativos en controllers/modulos/
  models/        Acceso a datos puro (extienden BaseModel). Catálogos globales aquí
  repositories/  Repositorios PDO. Módulos operativos en repositories/modulos/
  Services/      Lógica de negocio. Módulos operativos en Services/modulos/
  Rules/         Validaciones de negocio. Módulos operativos en Rules/modulos/
  Traits/        Traits reutilizables (p. ej. PermisoModuloTrait)
  middleware/    AuthMiddleware (autenticación/sesión)
  validadores/   Validaciones específicas centralizadas
  helpers/       Funciones y helpers (namespace App\Helpers)
  lib/           Librerías internas (correo, etc.)
  migrations/    Migraciones SQL a nivel app
  views/         Vistas. Módulos operativos en views/modulos/{nombre}/
config/          Config global del sistema (incluye modulos_mvc.php)
routes/          web.php (controlador/acción por defecto)
public/          Assets: css/, js/ (JS de módulos en public/js/modulos/)
database/        Esquema y migraciones SQL
storage/         Almacenamiento (archivos generados, logs)
legacy/          Código antiguo en migración (no es la arquitectura objetivo)
vendor/          Dependencias (TCPDF, etc.)
```

- **Patrón `modulos/`**: todo módulo **operativo** (depende de empresa) vive bajo `modulos/` en cada capa. Los **catálogos/configuración global** van en la raíz de cada capa (p. ej. `controllers/BancosEcuadorController.php`, `models/Provincia.php`).
- **Enrutamiento** (por convención, `app/core/Router.php`): `/modulos/{nombre}/{accion}` → `App\controllers\modulos\{Nombre}Controller::{accion}()`; `/{controlador}/{accion}` para el resto. Acción por defecto: `index`.

---

## 3. Separación de responsabilidades

Flujo obligatorio:

```
Controller → Service → Rules → Repository / Model → Base de datos
```

- **Controller**: solo recibe la solicitud, valida datos básicos, delega y responde. **Sin lógica de negocio.**
- **Service**: orquesta la lógica de negocio, transacciones y auditoría.
- **Rules**: validaciones de negocio específicas (centralizadas, reutilizables).
- **Repository / Model**: **único** punto de acceso a la base de datos. **Sin lógica de negocio.**
- Toda consulta a BD pasa por un repository o model. Nunca SQL directo en controllers o services.

---

## 4. Multiempresa (multitenant)

- El sistema es multiempresa. Regla central de `id_empresa`:
  - **SÍ** lleva `id_empresa`: tablas **operativas** y configuraciones **específicas por empresa** (clientes, productos, facturas, inventario, ingresos, egresos, adquisiciones, etc.).
  - **NO** lleva `id_empresa`: **configuración global** del sistema y catálogos globales (son únicos para toda la aplicación).
- **Toda consulta operativa DEBE filtrar siempre por `id_empresa` Y por `eliminado = false`.**
- Las consultas globales **NO** deben filtrar por `id_empresa`.
- Ningún módulo operativo se ejecuta sin validar `id_empresa`.
- Las configuraciones por empresa se almacenan en una tabla independiente con `id_empresa`; las globales en una tabla sin `id_empresa`.
- **Helper canónico**: los repositorios de módulo extienden `App\repositories\BaseRepository` y usan `getBaseWhere($idEmpresa, $alias, $idUsuarioFiltro)`, que arma el `WHERE` aplicando automáticamente `id_empresa = :id_empresa AND eliminado = false` (y el filtro de registros propios; ver §6). Usarlo en todos los listados.

**Excepción aprobada (27-12-2026): Mis Finanzas (`modulos/mis-finanzas`, tablas `mf_*`)**
- Son datos de la **persona**, no de la empresa: llevan `id_usuario` en lugar de `id_empresa` y toda consulta filtra por `id_usuario = (sesión)` + `eliminado = false`. No usar `getBaseWhere()` ahí.
- **Privacidad (excepción a §6)**: nadie ve los datos de otro usuario, tampoco con acceso total ni nivel 3. No crear reportes, consultas ni pantallas que los muestren a terceros.
- `log_sistema` registra la acción y el id **sin** datos anteriores ni nuevos, y los errores se guardan sin el mensaje de la base: ambos los lee el superadministrador.
- Los enlaces (`MisFinanzasEnlacesService`) solo **leen** ventas, compras y rol, con los permisos vigentes del usuario. El rol exige código al correo de la ficha o aprobación de la empresa: la cédula sola no autoriza.
- Después de tocar sus cálculos: `php tools/test_mis_finanzas.php` (debe terminar en `TODO OK`). Diseño: `docs/diseno/planificador-financiero.md`.

**Excepción aprobada (29-12-2026): Seguimiento a clientes (`modulos/seguimiento-clientes`, tablas `seguimiento*`)**
- El aislamiento lo da `id_empresa_gestora` (la empresa que **hace** el seguimiento), no `id_empresa`: toda consulta filtra por `gestora()`, que exige haber llamado antes a `usarEmpresa()`.
- **Si la empresa activa vende el sistema** (controladora de suscripciones): sus clientes son las empresas de CaMaGaRe y `id_empresa` es la **atendida**. Se ve solo contacto y uso del sistema: **nunca** agregar sus ventas, contabilidad ni documentos. `log_sistema` va con `id_empresa` NULL.
- **Las demás empresas**: sus clientes son los de su módulo Clientes, según sus facturas. **Nunca** mostrarles usuarios del sistema, uso del sistema, videos ni referidos de CaMaGaRe.
- Después de tocarlo: `php tools/test_seguimiento_clientes.php` (debe terminar en `TODO OK`). Diseño: `docs/diseno/seguimiento-clientes.md`.

**Ambiente SRI (pruebas `'1'` / producción `'2'`) en reportes**
- **Todo reporte o consulta de solo lectura muestra únicamente documentos de PRODUCCIÓN** (`tipo_ambiente = '2'`), sin importar el ambiente en que esté configurada la empresa. Usar `App\Helpers\AmbienteReporte` (`condicion($alias)`, `literal()`, `PRODUCCION`); nunca la subconsulta `(SELECT tipo_ambiente FROM empresas …)` en un reporte nuevo.
- **No aplica** a: los listados operativos de cada módulo (siguen el ambiente actual de la empresa para poder trabajar en pruebas); los `INSERT`/`UPDATE` (cada documento se guarda con su ambiente real); las declaraciones que guardan documento, asiento o egreso (Declaración de IVA, F103, Dividendos) y Auditoría contable; los reportes de caja/comandas (POS, Restaurante), cuyas tablas no llevan ambiente.
- La API móvil de reportes de ventas y compras llama `usarAmbienteEmpresa()` en el repositorio y conserva el ambiente de la empresa hasta revisar el impacto en la cuenta demo de Apple (§13).
- Manual: `docs/manual/conceptos/ambiente-produccion-reportes.md`.

---

## 5. Modelo de datos

**Clasificación de tablas**
- **Globales**: configuración general y catálogos. Sin `id_empresa`.
- **Operativas**: dependen de empresa. Con `id_empresa`.

**Campos obligatorios en toda tabla operativa**
```
id_empresa, created_at, updated_at, created_by, updated_by,
eliminado (boolean), deleted_at, deleted_by
```

**Eliminación lógica (obligatoria)**
- Ningún registro se borra físicamente. Eliminar = marcar `eliminado = true` (con `deleted_at`, `deleted_by`).

**Campo `estado`**
- Las tablas que lo requieran incluyen `estado` (activo, inactivo, borrador, aprobado, anulado, etc.).
- `estado` **no reemplaza** a `eliminado`; son independientes.

---

## 6. Seguridad, autenticación y permisos

**Niveles de usuario**
- **Nivel 3 (Superadministrador)**: acceso total sin restricciones a todos los módulos, configuraciones, empresas y usuarios. No requiere registro en `modulos_asignados`.
- **Nivel 2 (Administrador)**: acceso a módulos, submódulos y configuraciones asignadas por el superadmin.
- **Nivel 1 (Usuario)**: acceso solo a módulos, submódulos y empresas asignadas.

**Reglas**
- Ningún usuario (salvo Nivel 3) puede acceder a información de empresas que no tenga asignadas.
- Todo acceso a módulos/submódulos se valida con middleware: **autenticación → empresa activa → permisos**. `AuthMiddleware::handle()` lo invoca `Application::run()` en cada petición web con sesión (no en `$publicControllers` ni en `/api/v1`): token de otro dispositivo cada 60 s, empresa activa cada 5 min (salvo nivel 3) y respaldo del IVA temporal. Si cierra la sesión en un AJAX responde 401 + cabecera `X-Sesion-Cerrada` (la reconoce `public/js/csrf.js`); no volver a sacarlo de `Application::run()`.
- Permisos por submódulo (tabla `modulos_asignados`): `r` ver, `w` crear, `u` actualizar, `d` eliminar, `t` acceso total (`todo`).
- **Registros propios vs. acceso total**: si el usuario tiene `t` (acceso total) ve los registros de **toda la empresa**; si **no** lo tiene, solo ve/gestiona **los que él creó** (`created_by = id_usuario`). Mecanismo:
  - Controller: `$idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;` y se pasa al listado del repository.
  - Repository: `getBaseWhere(...)` añade `AND created_by = :id_usuario_filtro` cuando `$idUsuarioFiltro !== null`.
  - Nivel 3 (super admin) siempre ve todo.
- Seguridad técnica obligatoria: contraseñas con `password_hash`, **consultas preparadas (PDO)**, **CSRF**, validación de sesiones, control de acceso por middleware.

**CSRF (ya implementado, no reinventar)**
- Validación **centralizada** en `Application::run()`; el token lo inyecta `app/views/partials/csrf.php` (incluido en `partials/head.php`) y lo adjunta solo `public/js/csrf.js`, que envuelve `fetch`, `XMLHttpRequest` y los formularios. **Un módulo con layout estándar no debe hacer nada.**
- **Única regla a recordar**: si la vista es *standalone* (arma su propio `<head>` sin `partials/head.php`, como POS, KDS, mesas o comandas), añadir dentro de su `<head>`: `<?php require MVC_APP . "/views/partials/csrf.php"; ?>`. Sin eso, sus peticiones se rechazan con HTTP 419.
- Modo en `config/app.php` → `security.csrf` (`log` | `enforce` | `off`). Detalle en `SEGURIDAD_FASE3.md`.

**Piezas reutilizables (usarlas, no reinventar)**
- `app/controllers/modulos/BaseModuloController.php`: clase base de todo controlador de módulo. Implementar `getRutaModulo()` y usar `requireLeer()` / `requireCrear()` / `requireActualizar()` / `requireEliminar()`.
- `app/Traits/PermisoModuloTrait.php`: resuelve permisos por ruta y empresa.
- `getPermisos()` del controlador base entrega a la vista: `ver, crear, actualizar, eliminar, todo`.
- Administrar permisos en la UI: `/config/permisos-modulos`.
- **Pestañas por usuario (módulos con pestañas, p. ej. reportes)**: no condicionar las pestañas de un módulo al permiso de VER de *otros* módulos. Si un módulo necesita que el administrador decida qué pestañas ve cada usuario de nivel 1, se registra en el catálogo `App\Helpers\PestanasModulo::CATALOGO`; con eso la tarjeta **Pestañas que puede ver** aparece sola en `/config/permisos-modulos`. El controlador resuelve `PestanasModuloService::crear()->visibles(...)` una vez por petición y protege con ese resultado tanto la barra como los datos/exportaciones de cada pestaña (ref.: `ReporteInventariosController::pestanasPermitidas()` / `requirePestana()`); la vista dibuja la barra con `PestanasModulo::pestanas($rutaModulo)`. Sin configuración se ven todas; niveles 2 y 3 ven todas siempre. Tabla `usuarios_pestanas_ocultas` (`database/2026-10-06_usuarios_pestanas_ocultas.sql`).
- **Vendedores por usuario en reportes comerciales**: mismo patrón para limitar de qué vendedores ve la información un usuario de nivel 1 con acceso total. Catálogo `App\Helpers\VendedoresModulo::CATALOGO` (tarjeta **Vendedores que puede ver — {módulo}** en permisos-modulos, aparece sola); en el controlador, el alcance §6 pasa por `AlcanceRegistros::acotarAVendedoresVisibles($alcance, $idUsuario, $idsEmpresa, $ruta)` y el filtro Vendedor de pantalla por `acotarAVendedorElegido()` (ref.: `ReporteVentasController::alcanceUsuario()` / `resolverAlcance()`). Devuelve el modo vendedor normal, así que los repositorios no cambian. Sin ocultos ve a todos; a un usuario ya restringido no le cambia nada. Tabla `usuarios_vendedores_ocultos` (`database/2026-10-06_usuarios_vendedores_ocultos.sql`). No confundir con `usuarios_vendedores_visibles` (suma vendedores a un restringido; solo Reporte de Ventas por Vendedor).

**Endpoints públicos / sin login (obligatorio validar empresa activa)**
- Todo controlador registrado en `$publicControllers` (`app/core/Application.php`) sirve a usuarios **sin sesión** (clientes escaneando un QR, empleados marcando asistencia, aprobaciones por token en un correo, etc.). Ese flujo **nunca** pasa por `AuthMiddleware`, así que **nunca** recibe la revalidación de empresa activa que sí aplica a los usuarios logueados (`AuthMiddleware` → `Empresa::estaActiva()`, cada 5 min).
- **Regla**: cualquier endpoint público que identifique la empresa dueña del recurso por un token/QR (no por sesión) debe filtrar explícitamente `empresas.estado = '1' AND empresas.eliminado = false` en el mismo query que resuelve ese token — normalmente en el repository, con `JOIN empresas` sobre la tabla dueña del token. Si la empresa está inactiva, el token debe comportarse como si no existiera (mismo mensaje de error que "token inválido"), sin filtrar el motivo.
- Como defensa en profundidad, el Service que ejecuta la acción final (crear factura, registrar marca, etc.) debe repetir la validación antes de escribir en BD, por si el mismo Service se invoca también desde un flujo autenticado (aprobación manual) que no pasa por ese repository.
- Referencia de implementación: `FacturaExpressQrRepository::getPlantillaByToken()` + `FacturaExpressQrService::_facturarSolicitud()`, y `BiometriaRepository::getByQrToken()` + `AsistenciaPuntoRepository::getByQrToken()` (control de asistencia).

---

## 7. Auditoría

- Toda acción importante se registra en `log_sistema` vía `App\Services\LogSistemaService`.
- Firma: `registrar(int $idUsuario, ?int $idEmpresa, string $accion, string $tabla, ?int $idRegistro, ?array $antes, ?array $despues)`.
- Registra: usuario, empresa (cuando aplique), acción, tabla afectada, id del registro, datos anteriores y nuevos (más IP y user agent).
- En acciones sobre tablas globales, `id_empresa` puede ser `NULL`.
- Historial de un registro: `getHistorial($tabla, $id, $idEmpresa)` (expuesto en `getHistorialAjax`).

---

## 8. Transacciones

- Usar transacciones en **todos** los procesos que escriben datos. Si algo falla, revertir **todo** (rollback).

**Concurrencia: bloquear todo "leer → calcular → escribir" sobre un valor compartido**
- Regla general, para **todo el sistema** (no solo inventario): si un flujo hace *leer un valor
  agregado o cacheado → calcular el nuevo valor en PHP → escribirlo*, esa secuencia completa
  **debe** ir protegida por un bloqueo transaccional, dentro de la misma transacción, **antes**
  de la lectura. Sin esto, dos procesos concurrentes sobre la misma clave (mismo producto/bodega,
  mismo punto de emisión, mismo lo-que-sea) pueden leer el mismo valor de partida y el que escribe
  último sobreescribe silenciosamente el resultado del otro — el detalle (kardex, líneas, etc.)
  puede quedar completo, pero el valor cacheado/derivado queda desfasado. Este patrón ya causó una
  desincronización sistémica entre `productos_bodegas.stock_actual` y `inventario_kardex`
  (ver `docs/manual/modulos/reporte-inventarios.md`, pestaña Auditoría).
- **Mecanismo estándar**: `SELECT pg_advisory_xact_lock(hashtext('clave:' || ...))` — se libera solo
  al COMMIT/ROLLBACK de la transacción en curso, no requiere `UNLOCK` manual. Usar una clave de texto
  específica del recurso (`'stock:' || id_empresa || ':' || id_producto || ':' || id_bodega`,
  `'pedido_secuencial:' || id_punto || ':' || id_ambiente`, etc.) para no bloquear recursos que no
  se relacionan entre sí.
- **No reinventar el candado**: si el recurso es el stock de un producto/bodega, usar
  `InventarioRepository::lockStock($idProducto, $idBodega, $idEmpresa)` — llamarlo **antes** de
  `getStockActual()`/`getStockCache()` en cualquier flujo nuevo que luego escriba
  `registrarMovimiento()` + `actualizarStock()`. Si el recurso es el secuencial de un documento
  (factura, ingreso, egreso, etc.), el candado ya vive **dentro** de
  `SecuencialService::obtenerSiguienteSecuencial()` (vía `SecuencialRepository::lockSecuencial()`)
  — no hay que llamarlo aparte, pero sí hay que **abrir la transacción del llamador ANTES** de
  invocar `obtenerSiguienteSecuencial()` y mantenerla abierta hasta el `INSERT`/`UPDATE` final
  (el candado se libera solo al COMMIT/ROLLBACK; si no hay transacción abierta en ese momento, no
  protege nada). Otros ejemplos ya existentes del mismo mecanismo: `ComandaRepository`
  (`comanda_num`), `PedidoService` (`pedido_secuencial`).
- **Nunca duplicar en SQL crudo dentro de un controller** la lógica que ya vive en un
  Repository/Service (rompe además la regla de §3): si hace falta escribir stock, usar
  `InventarioRepository`/`InventarioService`, no reescribir el `INSERT`/`UPDATE` a mano.

**Un guardado = un registro (doble clic y reintentos) — obligatorio en todo módulo que cree documentos**
- Origen: la consignación 001-101-52654/52655 (05-10-2026) quedó duplicada desde el mismo pedido.
  Un doble clic, un Enter repetido o un reintento después de "Error de conexión" (el servidor sí
  guardó, se perdió la respuesta) **nunca** debe crear dos registros. Tres capas:
- **1. Navegador, global (ya implementado, no reinventar)**: `public/js/anti-doble-envio.js`, cargado
  en `partials/csrf.php` (layout estándar y vistas standalone). Si sale un POST/PUT/PATCH/DELETE
  idéntico (misma URL y cuerpo) mientras el primero sigue en curso, no se envía: reutiliza la
  respuesta. Un submit nativo repetido se ignora. **Excepción**: si repetir es intencional (tocar dos
  veces un producto = dos unidades), el `fetch` lleva la cabecera `X-Permitir-Repetido: 1`.
- **2. Navegador, en el módulo**: el botón Guardar se desactiva y se usa una bandera "en curso"
  (`if (guardando) return; guardando = true; … finally { guardando = false; }`) **antes del primer
  `await`** (verificar periodo, confirmaciones). Tras crear un registro, el botón **no** se reactiva
  hasta que el formulario ya tiene el id del registro creado (`await` de la recarga del modal o fijar
  el id en el acto); si no, el siguiente clic crea otro. Si la recarga falla, dejar puesto el id o
  esconder Guardar. Ref.: `guardarConsignacion()` (`consignaciones_ventas/modal_consignacion.php`),
  `guardarEgreso()` (`egresos/index.php`), `pvCobrando` (`caja_sesion/venta.php`).
- **3. Servidor, guardado único por formulario (`App\Services\GuardadoUnicoService`)**: cubre el
  reintento tras perderse la respuesta, que el navegador no puede resolver.
  - Al abrir un formulario de documento **nuevo**: `token = CMG_nuevoTokenGuardado()` (de
    `anti-doble-envio.js`); viaja como `token_guardado` en **todos** sus intentos y se renueva solo
    al abrir otro documento nuevo (en el POS: por venta/ticket, y se descarta al vaciar el carrito).
  - En el Service, dentro de la transacción: `previo($token, $idEmpresa, 'modulo')` **primero**
    —antes de validar secuencial, saldo o stock, que si no rechazarían el reintento con "ya existe"—;
    si devuelve algo, `rollBack()` y devolver ese `id_registro`. Al final, en la misma transacción,
    `registrar($token, $idEmpresa, 'modulo', $id, $numero, $idUsuario[, $respuesta])`.
  - El controller pasa `$_POST['token_guardado']` y, si el Service devolvió uno ya existente, avisa
    *"ya estaba registrado; no se creó otro"*.
  - Tabla común `guardados_formulario` (`database/20261005_guardados_formulario.sql`): **no**
    agregar una columna por tabla. Sin clave o sin la tabla el Service no hace nada (degrada).
  - Ya lo usan: Pedidos, Transferencias de inventario, Traspasos, Roles de pago (crear corrida),
    cobro del POS. Consignaciones de venta usa su propia columna `token_guardado` (anterior).
- Además, toda validación que dependa de un saldo/consumo compartido (p. ej. lo pendiente de un
  pedido) se **revalida en el servidor bajo candado** al guardar; lo que muestra el modal al abrir
  no basta (ref.: `ConsignacionVentaService::validarSaldoPedidos()`).

---

## 9. Estándar de UI/UX

**Tablas y vistas (listados principales)**
- Deben incluir: **ordenamiento, buscador, paginación, exportación a PDF y Excel**, y opción de **filtrar/mostrar columnas por usuario**.
- **Filas por página (automático, no reinventar)**: el controlador toma el tamaño de página con `$perPage = $this->porPagina();` (`BaseModuloController`; en `index()` **y** en el `searchAjax`). Eso lee la preferencia del usuario (`__por_pagina__` de la vista, opciones 25/50/75/100, por defecto 25) y deja registrado el módulo; `partials/scripts.php` lo expone como `window.CMG_POR_PAGINA` y `favoritos.js` (`CMG_initPorPagina`) inserta el selector pegado a las flechas del paginador. La vista no hace nada. Un controlador que no extiende `BaseModuloController` llama `PreferenciasHelper::porPaginaModulo('clave')`. Si el listado se carga solo por AJAX, `index()` también debe llamar `porPagina()` (si no, el selector no aparece). Una vista que repinta por AJAX sin recargar puede pintar su propio selector con `PreferenciasHelper::renderSelectorPorPagina()` (ref.: Facturas de Venta); el automático la detecta y no agrega otro. Nunca volver a fijar `$perPage = 20;` a mano. Manual: `docs/manual/guias/filas-por-pagina.md`.
- **Redimensionamiento de columnas**: los `<th>` usan `data-col`; el ancho se persiste por usuario con la clave `__columnas_anchos__` en preferencias.
- **Formato de celdas personalizadas**: `text-overflow: ellipsis`, `white-space: nowrap` cuando la celda tenga un ancho acotado (`max-width`/`data-col`).

**Pestañas de una vista (diseño único, no reinventar)**
- Toda barra de pestañas de una **página** (no de un modal) lleva la clase **`nav-tabs-cmg`**: barra gris redondeada con la pestaña activa en blanco. `<ul class="nav nav-tabs nav-tabs-cmg w-100 mb-3">`; **sin** `w-100` si comparte fila con botones o el título. Aplica a pestañas de Bootstrap, enlaces o botones propios que cambian de vista; nunca `nav-pills` ni botones sueltos.
- El estilo vive solo en `public/css/components/pestanas.css` (lo carga `partials/head.php`; una vista *standalone* lo enlaza en su `<head>`). El módulo **no** define CSS para sus pestañas ni pone en los `nav-link` clases de tamaño, peso o color (`py-*`, `px-*`, `small`, `fw-*`, `text-*`). Si no caben a lo ancho: `flex-nowrap` + `data-cmg-tabs-deslizables` (ref.: Empresa).
- El contenido de abajo es una tarjeta completa (`rounded-3`), no pegada a la barra (`rounded-top-0`, `border-top-0`). Los modales conservan sus pestañas normales. Ref.: `tareasObligaciones/index.php`, `reporte_inventarios/index.php`.

**Fila de documento anulado (automático, no reinventar)**
- Toda fila de un listado cuyo estado sea «Anulado/Anulada» se ve en gris, tachada y con franja roja: `public/js/app.js` (*Marca global de documentos ANULADOS*) le pone la clase `cmg-fila-anulada` (estilo en `app.css`) al detectar el badge de estado de la fila o el texto de su celda `data-col="estado"`, también tras repintar por AJAX. **El módulo no hace nada** ni define su propio tachado. Fila sin badge: `<tr data-anulado="1">`; impedirlo: `<tr data-anulado="0">` o `<table data-sin-marca-anulado>`. No aplica dentro de modales. Manual: `docs/manual/guias/documentos-anulados-en-listados.md`.

**Layout a pantalla completa (borde a borde) — obligatorio en todo listado con tabla**
- El listado ocupa **todo el ancho y alto disponibles**: la tarjeta de la tabla pega contra los filos izquierdo, derecho y el borde inferior de la ventana (justo sobre la barra de tareas). El título y el buscador/paginación quedan fijos; **solo hace scroll la tabla**.
- Es **automático**: lo aplica el *app-shell* en `public/css/app.css`. Se activa en cualquier página que contenga una tarjeta con la clase **`cmg-table-card`** (vía la clase JS `body.cmg-has-table` y, como respaldo en CSS puro, `body:not(.cmg-no-app-shell) .cmg-main-content:has(.cmg-table-card)`). **El controlador NO necesita `fullWidth`** para esto.
- **Excepción (reportes/dashboards con contenido sobre la tabla)**: el app-shell asume **título + una sola tabla** que llena el alto. Si la página tiene **filtros, tarjetas de KPI u otro contenido encima de la tabla** (p. ej. `reporte_ventas`, `reporte_compras`, `cuentas_por_cobrar`, `cuentas_por_pagar`), **debe desactivarse** el app-shell para que la página haga scroll normal; de lo contrario el `body` queda bloqueado (`overflow: hidden`) y la pantalla se ve **inmóvil**. Para desactivarlo, agregar al inicio de la vista: `<script>document.body.classList.add('cmg-no-app-shell');</script>`. Eso lo respetan tanto el JS como el CSS `:has()`. En ese caso, define tú el scroll de la tabla en la vista (p. ej. `.{modulo}-scroll { max-height: …; overflow: auto; }`).
- **Estructura requerida en la vista**:
  - Tarjeta del listado con la clase **`cmg-table-card`**.
  - Fila de título con un **`<h5>`** (así recibe la sangría horizontal correcta al ir borde a borde).
  - `card-body` con `p-0`, y dentro el **contenedor de scroll**.
- **Nombre del contenedor de scroll (regla crítica)**: debe llamarse **`{modulo}-scroll`** (p. ej. `compras-scroll`, `clientes-scroll`). Debe **contener `-scroll`** y **NO** debe contener el prefijo **`cmg-`**. El prefijo `cmg-` está reservado para clases del framework y queda **excluido** del app-shell (`:not([class*="cmg-"])`); usar `cmg-scroll` rompe el layout (la tabla no se estira ni recorta bien). El marcador interno que agrega el JS es `js-scroll-wrapped` (sin `cmg-`, a propósito): **no** marcar contenedores de scroll con clases `cmg-…`.
- **Comportamiento de columnas**: las columnas conservan su **ancho natural**. Si no caben, la tabla se ensancha y aparece **scroll horizontal** (las columnas NO se recortan). La tabla usa `table-layout: auto` con `min-width: 100%` (llena el ancho cuando sobra espacio).
- **Barras de scroll**: 14px de grosor (vertical y horizontal), definidas globalmente en `app.css` para `[class*="-scroll"]:not([class*="cmg-"])`. No redefinir por módulo.

**Tarjeta de control fija (reportes/listados con filtros + KPIs)**
- En páginas que ya aplican la excepción anterior (app-shell desactivado, filtros/KPI encima de la tabla), el título del módulo, los filtros y las tarjetas pequeñas de KPI **van dentro de una única tarjeta**, no sueltos como bloques separados.
- Esa tarjeta **no es colapsable/escondible**: siempre está totalmente visible y queda **fija (`position: sticky`) pegada justo debajo del navbar** al hacer scroll de la página.
- **Clase**: `cmg-control-card` (estilos globales ya definidos en `public/css/app.css`, sección "Tarjeta de control fija"). Usa `top: var(--cmg-sticky-h)`, la misma variable que ya mantiene actualizada `public/js/partials` con la altura real del header — no hay que calcular nada a mano.
- **Estructura interna — head / body / footer, como una `.card` estándar de Bootstrap**:
  - **`card-header`** (`bg-white border-bottom py-2 px-3`): solo el `<h5>` con **ícono + nombre del módulo** (p. ej. `<i class="bi bi-wallet2 me-2 text-success"></i>Cuentas por Cobrar`).
  - **`card-body`** (`p-3`): **únicamente el `<form>` de filtros/selectores** — sin botones de acción, sin acordeón, sin KPIs. Los botones Limpiar / Mostrar van en el `card-footer` (ver abajo). **El botón que ejecuta los filtros y carga los datos se rotula siempre «Mostrar»** (ícono `bi-search`), nunca «Aplicar» ni «Generar»; aplica a todo botón nuevo de este tipo.
    - **El `<form>` es flexbox puro (`d-flex flex-wrap align-items-start gap-2`), NO el grid `.row`/`.col-*` de Bootstrap.** Cada campo es un `<div>` sin clase `col-*`, con ancho fijo por `style="width:…px"` (o `position-relative` + ancho fijo para el buscador con dropdown). Se probó con `.row` mezclando columnas `col-md-auto` (ancho por contenido) y una `col-md-3` (ancho porcentual, para el buscador) y el resultado fue inconsistente: según el ancho disponible el grid partía la fila en puntos distintos, dejando el buscador o los botones saltando a su propia línea o desplazados — con `flex-wrap` simple y anchos fijos en cada campo, el punto de quiebre es predecible y todos los campos se comportan igual.
    - `align-items-start` (no `align-items-end`): cada campo empieza con su `<label>` (mismo estilo/alto en todos), así que las etiquetas — y por tanto los controles justo debajo — quedan siempre alineadas por arriba, sin depender de que cada control (select, input, `input-group` con ícono, botones) tenga exactamente el mismo alto renderizado. `align-items-end` se probó y se descartó: un campo con un `input-group` (p. ej. el buscador con ícono) puede renderizar unos px más alto/bajo que un `.form-select-sm` plano, y al alinear por abajo eso empuja el resto de campos hacia abajo dejándolos visualmente "más bajos" que ese campo — con `align-items-start` ese desajuste de alturas no se nota porque la alineación no depende de él.
    - Todos los `<label>` del formulario **llevan `d-block`** (no confiar en que `.form-label` sea block por defecto: `<label>` es `inline` salvo que se fuerce, y en un elemento inline el `margin-bottom` no genera espacio real — si solo un label tiene `d-block` y los demás no, ese campo gana un espaciado real que los otros no tienen, y eso desalinea la fila).
    - Si un campo tiene un contenedor auxiliar que puede quedar vacío (p. ej. chips de selección múltiple), neutralizar igualmente su margen con `#id-contenedor:empty { margin-top:0; }`.
    - **Altura de los controles, explícita y forzada — no confiar en que `-sm` rinda igual entre tipos de control.** `.form-select-sm`, `.form-control-sm`, `.input-group-sm` y `.btn-sm` de Bootstrap no siempre calculan el mismo alto en píxeles (el buscador con ícono dentro de un `.input-group` es el caso más propenso a diferir), y eso rompe la alineación incluso con `align-items-start`. Forzar el mismo alto por CSS sobre el `<form>` del módulo: `#form-filtros-{modulo} .form-select, .form-control, .input-group-text, .btn { height:28px; font-size:.75rem; }` — controles compactos, acorde al resto de la tarjeta.
    - Anchos de referencia (compactos): selects ~130-140px, fechas ~115px, buscador (cliente/proveedor/etc.) ~440px (más ancho que el resto para que el nombre no se corte).
  - **`card-footer`** (`bg-white border-top py-2 px-3`): un `<div class="cmg-control-card__stats">` con el resumen de documentos y demás indicadores en formato compacto: cada uno es un `<div class="cmg-control-card__stat">` con un ícono (`bg-{color} bg-opacity-10 text-{color}`) y, al lado, el valor (`cmg-control-card__stat-value`) y la etiqueta (`cmg-control-card__stat-label`) — p. ej. ícono de documentos + número de documentos, ícono de billetera + saldo total, etc. El borde/fondo del footer ya separa visualmente del body; no agregar otro borde dentro de `cmg-control-card__stats`.
    - **Botones del formulario en el footer, a la derecha** (pieza común de `app.css`, no reinventar): el footer lleva `<div class="cmg-control-card__pie">` con `cmg-control-card__stats` a la izquierda y `<div class="cmg-control-card__acciones">` a la derecha con **Limpiar** (`type="button"`) y **Mostrar** al final. Mostrar queda fuera del `<form>` y lo sigue enviando con `type="submit" form="form-filtros-{modulo}"` (Enter en un campo también funciona). Si el reporte no tiene indicadores, el pie lleva solo `cmg-control-card__acciones`. `cmg-control-card__acciones .btn` ya fija 28px de alto; no repetirlo por módulo. No van aquí la lupa de un `input-group` (es parte del buscador) ni los botones del `card-header` (Personalizar).
- **Títulos fijos, totales al pie y barra horizontal flotante (automático, no reinventar)**: en toda página con `cmg-control-card`, `public/js/app.js` (*Títulos fijos automáticos*) aplica `CMG_cabeceraFija` a cada tabla con `<thead>` del contenido: los títulos quedan bajo la tarjeta al bajar, la fila de totales final (última del `<tfoot>`, o última del `<tbody>` con clase «total» o que empieza por «TOTAL») queda al pie de la ventana, y si la tabla no cabe a lo ancho aparece una barra horizontal pegada abajo. **El módulo no hace nada.** Si su fila de totales no se detecta, llamar `CMG_cabeceraFija(tabla, { pie: 'selector' })` tras pintar (manda sobre el automático; ref.: `RC_fijarCabeceras()` en `reporte_cartera.js`). Excluir: `<table data-sin-cabecera-fija>`. No aplica en modales ni en tablas con scroll vertical propio o `<th>` sticky. Manual: `docs/manual/guias/titulos-fijos-en-reportes.md`.
- **La tabla debajo NO lleva scroll interno acotado**: a diferencia de la regla general de la excepción anterior (`.{modulo}-scroll { max-height: …; overflow: auto; }`), en páginas con `cmg-control-card` el listado se deja **libre para extenderse hacia abajo** — quien scrollea es la página completa, no un contenedor interno. La tarjeta de control ya resuelve "qué queda visible" quedándose fija arriba; el `.{modulo}-scroll` solo necesita `overflow-x: auto` (para el scroll horizontal si la tabla no cabe) y su `thead th` puede mantener `background`/`box-shadow` pero **sin `position: sticky`** (ya no hay un contenedor interno al cual pegarse). En el media query móvil (`max-width: 767.98px`), `app.css` fuerza `max-height` en cualquier `[class*="-scroll"]` con `!important`; hay que neutralizarlo explícitamente por módulo con un selector de mayor especificidad, p. ej. `#modulo-{ruta} .{modulo}-scroll { max-height:none !important; height:auto !important; overflow-y:visible !important; }`.
- **Referencia canónica**: `app/views/modulos/cuentas_por_cobrar/index.php`.
- No confundir con la tarjeta de listado (`cmg-table-card`, ver regla anterior): la tarjeta de control es la de **arriba** (filtros/KPI), la de listado es la de la **tabla**.

**Personalización del reporte (botón «Personalizar»: por usuario y por empresa) — pieza común, no reinventar**
- En los reportes con tarjeta de control, el botón **Personalizar** decide qué columnas se ven en pantalla, Excel y PDF, la orientación del PDF y qué **filtros** del formulario se ven. Dos capas: **Toda la empresa** (solo **niveles 2 y 3**; `reportes_personalizacion`, `database/2026-11-10_reportes_personalizacion.sql`, una fila por empresa, módulo y vista; los filtros en la vista reservada `__filtros__`) y **Solo para mí** (todo usuario; `usuarios_preferencias`, módulo `reporte:{ruta}`, campo `personalizacion`). **El usuario solo puede ocultar más**: lo que rige es lo de la empresa **más** lo suyo (`configuracionEfectiva()`); lo que la empresa ocultó sale con candado y no lo puede volver a mostrar. Su orientación, si la eligió, manda. Sin nada guardado, el reporte sale con sus valores por defecto. No confundir con las columnas ocultas de los listados (`PreferenciasHelper`, `__columnas_ocultas__`).
- **Todo reporte nuevo con tarjeta de control debe registrarse** en `App\Helpers\ColumnasReporte::CATALOGO` (ruta MVC → vistas → columnas, y opcionalmente `filtros`): es la única fuente de qué columnas tiene cada vista, qué ofrece la ventana y qué aceptan las Rules. Atributos por columna: `fija` (no se oculta), `pantalla` / `excel_def` / `pdf` en `false` (apagada por defecto en ese medio) y `no` (medios donde la columna no existe). Por vista: `auto` (orientación automática), `excel_propio` (el Excel se elige aparte de la pantalla) y `orden`.
- **Controlador**: resolver con `ReportePersonalizacionService::crear()->resolver($idEmpresa, $ruta, $vista)` → `pantalla`, `excel`, `pdf` (columnas visibles, clave => definición) y `horizontal` / `orientacion`; ya incluye lo del usuario en sesión, no hay que pasarlo. Pantalla, Excel y PDF se pintan **recorriendo ese resultado** (una celda por clave), nunca con listas de columnas escritas aparte. Los endpoints (`getPersonalizacionReporteAjax` / `guardarPersonalizacionReporteAjax`, con `ambito` = `usuario` | `empresa`) ya viven en `BaseModuloController`.
- **Filtros ocultables** (opt-in por reporte): en el catálogo, `'filtros' => [clave => ['titulo', 'param' => [parámetro => valor por defecto]]]`; en la vista, el `<div>` de cada filtro lleva `<div<?= ColumnasReporte::filtro($rutaModulo, 'clave') ?>>` (lo esconde si está oculto); en el controlador, los filtros leídos de la petición pasan por `ReportePersonalizacionService::crear()->aplicarFiltrosOcultos($idEmpresa, $ruta, $filtros)` **antes** de usarlos en pantalla y exportaciones. **Un filtro oculto no filtra**: el servidor fuerza su `param` aunque el navegador mande otro (p. ej. un favorito) y `personalizar-reporte.js` devuelve sus controles al valor inicial (los chips `hidden nombre[]` no; si cambia qué filtros se ven, la página se recarga). No se ofrecen el período ni los selectores de vista/agrupación. Ya lo usan los 11 reportes del catálogo; ref.: `CuentasPorCobrarController::getFiltros()`.
- **Vista**: `ColumnasReporte::boton($rutaModulo)` en el `card-header` de la tarjeta de control (que pasa a `d-flex justify-content-between align-items-center gap-2`) y `echo ColumnasReporte::modal($rutaModulo)` al final, fuera de otros modales. Los ve todo usuario; el selector «Toda la empresa» solo sale a niveles 2 y 3.
- **JS del módulo**: escuchar el evento `reportePersonalizado` (`detail.vistas` trae lo que rige para el usuario, ya guardado) y repintar; definir `window.CMG_vistaReporteActual()` si el reporte tiene varias vistas. La ventana es `public/js/personalizar-reporte.js`.
- **Regla de oro**: sin personalizar, el reporte debe salir **exactamente igual** que antes (los defaults del catálogo reproducen lo que cada medio mostraba). Las columnas que dependen de los datos (meses, categorías, Estab. del consolidado) no van al catálogo y siempre se muestran. En el PDF, el `width:%` se reparte entre las columnas visibles (`ColumnasReporte::anchosPdf()`) y va en cada `<th>`/`<td>`.
- Tres variantes ya implementadas, según cómo esté hecho el reporte: `ReporteComprasController` (pantalla y Excel comparten columnas; filas pintadas en el servidor), `CuentasPorCobrarController` / `CuentasPorPagarController` (tres medios, cualquier columna en cualquiera; filas pintadas en el JS con `pantallaJs()`) y `ReporteVentasController` (cada medio conserva sus columnas y solo se ocultan). Prueba: `php tools/test_personalizar_reporte.php` (debe terminar en `TODO OK`). Manual: `docs/manual/guias/personalizar-reportes.md` (agregar ahí el reporte nuevo).

**Búsqueda (buscador de listados)**
- El buscador usa el helper `App\Helpers\FiltrosBusqueda` (texto libre + filtros `clave:valor`). **Nunca** concatenar la entrada del usuario en el SQL: siempre pasa por este helper con PDO preparadas.
- Sintaxis soportada en el campo de búsqueda:
  - `texto` → busca en las columnas por defecto del módulo (ILIKE).
  - `clave:valor` → filtra por un campo; usar `clave:"valor con espacios"` para valores con espacios.
  - Operadores: `clave:>=2026-01-01`, `<=`, `>`, `<`, `=`.
  - Rango: `clave:2026-01..2026-03` (también numérico, p. ej. `100..500`).
  - Lista (IN): `clave:a,b,c`.
  - Negación: `-clave:valor`.
- En el repository (patrón estándar):
  1. `$parsed = FiltrosBusqueda::parsear($buscar);`
  2. Si `$parsed['texto_libre'] !== ''`, aplicar `ILIKE` del texto libre sobre las columnas por defecto del módulo.
  3. `FiltrosBusqueda::aplicarFiltros($where, $params, $parsed['filtros'], $mapas);` con el mapa de campos por tipo: `texto` (ILIKE), `exacto` (=/IN), `fecha` (rangos y fechas parciales), `numerico` (=/>/</BETWEEN).
- Las claves no incluidas en el mapa del módulo se ignoran de forma silenciosa.

**Ordenamiento de listados (una o varias columnas)**
- El `ORDER BY` es el único SQL que no se puede parametrizar con PDO: la columna y la dirección se interpolan. **Nunca** construirlo a mano en el repository; usar `App\Helpers\OrdenListado`, que centraliza los tres patrones que convivían (`in_array` + whitelist, `match($ordenCol)`, mapa `$cols[$ordenCol]`) y además admite **varios criterios**.
- **Repository**: declarar `public const MAPA_ORDEN = ['clave_data_sort' => 'expresión SQL', …]` — es la whitelist *y* el mapa; lo único que puede llegar al SQL sale de ahí. Luego:
  `$orderBy = OrdenListado::clausula($ordenMulti, self::MAPA_ORDEN, 'c.nombre', 'c.id DESC');` e interpolar `$orderBy` en la consulta. El **desempate** final (`c.id DESC`) es obligatorio: sin él, dos filas empatadas bailan entre páginas con `LIMIT/OFFSET`.
- **Controller**: `$orden = OrdenListado::leer($prefsVista, 'columna_por_defecto');` y pasar al service `OrdenListado::primeraCol($orden, 'defecto')`, `primeraDir($orden)` y `$orden`. A la vista van `aJson($orden)` (estado inicial del motor JS) y `aCadena($orden)` (para los enlaces de PDF/Excel, que viajan como `?orden=col:DIR,col:DIR`).
- **Vista/JS**: `CMG_initSort(modulo, (col, dir, sorts) => {…}, { sorts: window.currentSorts, multi: true })`. Con `multi` el usuario encadena columnas con **Shift+clic** (ASC → DESC → fuera del orden), y cada encabezado activo muestra su prioridad. Tope: 3 columnas (`OrdenListado::MAX_CRITERIOS`).
- **`multi` es opt-in a propósito**: sin el repository migrado a `MAPA_ORDEN`, la UI mostraría dos criterios y el listado aplicaría uno solo. Activarlo únicamente cuando las dos puntas estén hechas. Los módulos sin `multi` se comportan exactamente como siempre.
- **En modo `multi` el motor NO recarga la página** (encadenar columnas dispararía una recarga por clic): el callback del módulo debe repintar filas, paginación, contador y los enlaces de exportación. Fuera de `multi` sigue recargando, como siempre.
- La preferencia se guarda en `__ordenMulti__` y, **a la vez**, en `__ordenCol__`/`__ordenDir__` con el criterio principal: así los módulos que aún leen solo esas dos claves no se enteran del cambio.
- Referencia canónica: `ClienteRepository::MAPA_ORDEN` + `ClientesController::index()` + `app/views/modulos/clientes/index.php`.

**Preferencias de usuario (favoritos, columnas, pestañas)**
- Pieza central: `UsuarioPreferenciaService` (`guardarPreferencia` / `obtenerPreferencias`, por `idUsuario` + `idEmpresa` + `modulo` + `campo`) y `App\Helpers\PreferenciasHelper` (render). Persisten en la tabla `usuarios_preferencias` con `valor` en **JSON**. Endpoints en `PreferenciasController`.
- **Empresa favorita** (global del usuario, no por empresa): estrella del navbar → `/Preferencias/guardarEmpresaFavoritaAjax` → `Usuario::setEmpresaFavorita()` (columna en `usuarios`); en sesión `$_SESSION['id_empresa_favorita']`.
- **Favoritos de campos** (valor por defecto en formularios): `PreferenciasHelper::renderEstrellaFavorito($modulo, $idSelectUi, $campoDb)` coloca una estrella junto a un select/input para que el usuario fije un valor preferido que se precargue. Se guarda por campo con `/Preferencias/guardarAjax`. JS: `public/js/favoritos.js` (`APP_FAVORITOS`).
- **Vista de listados** (columnas, anchos, pestañas): se guardan en la clave `__vista__` del módulo vía `/Preferencias/guardarVistaAjax` (mezcla incremental). Sub-claves:
  - `__columnas_ocultas__`: columnas ocultas (por `data-col`).
  - `__columnas_anchos__`: ancho por columna (`data-col => px`).
  - `__pestanas_ocultas__`: pestañas ocultas en modales.
- **Render (usar estos helpers, no reinventar)**:
  - `getPreferenciasVista($modulo)` lee `__vista__`.
  - `renderDropdownColumnas($columnas, $vista, $modulo)` + `renderEstilosColumnasOcultas($vista)`: dropdown para mostrar/ocultar columnas y CSS de columnas ocultas/anchos.
  - `renderDropdownPestanas($pestanas, $vista, $modulo)` + `renderEstilosPestanasOcultas($vista)`: visibilidad de pestañas de modales.
  - `getJavascriptVariables($modulo)`: inyecta las variables JS (`APP_FAVORITOS`, `APP_FAVORITOS_URL`, `APP_VISTAS_URL`).
- Requisito: los `<th>`/`<td>` personalizables deben llevar `data-col`.

**Modales**
- Diseño estandarizado: mismos campos, botones, orden y estilo en todas.
- El botón **Eliminar** va en el **footer, a la izquierda**.
- Las **pestañas** dentro de un modal deben poder **ocultarse/mostrarse por cada usuario**.
- **Pestaña "Información" (pieza común, no reinventar)**: la pestaña *Información* de un modal
  es de **solo lectura** y muestra quién creó y quién modificó el registro (con fecha y hora), la
  línea de tiempo de sus acciones (`log_sistema`) y, si el documento mueve stock, los movimientos
  de inventario que generó (también los anulados). **Solo la ven los niveles 2 y 3.** **Nunca**
  lleva tarjeta de permisos (se administran en `/config/permisos-modulos`) y **nunca** se arma a
  mano en un módulo: se registra el módulo en `App\Helpers\InformacionRegistro::CATALOGO` (ruta →
  tabla, nombre, `kardex`) y en la vista van tres líneas — `InformacionRegistro::boton($prefijo)`
  en la barra de pestañas, `+= InformacionRegistro::pestanaConfigurable($prefijo)` en las pestañas
  configurables y `InformacionRegistro::panel($prefijo, $rutaModulo, $idInputRegistro)` en el
  `tab-content` (fuera del `<form>` si el modal deshabilita sus controles). Sin JS ni endpoint
  propios: `public/js/informacion-registro.js` (cargado en `partials/scripts.php`) consulta
  `{ruta}/getInformacionRegistroAjax`, de `BaseModuloController`, que aplica el nivel y los
  registros propios (§6). La tabla debe tener los campos de auditoría de §5 y el Service debe
  registrar sus acciones con `LogSistemaService` (§7), o la línea de tiempo sale vacía.
  Ref.: `consignaciones_ventas/modal_consignacion.php`. Manual: `docs/manual/guias/pestana-informacion.md`.
- **Crear al vuelo (modal sobre modal) — obligatorio**: todo botón de un documento que abre el
  modal de otro catálogo para registrar algo nuevo (cliente, proveedor, producto, vehículo,
  transportista, etc.) debe dejar lo creado **puesto en el documento** al guardar, sin pasos extra.
  - **El modal de catálogo** emite al guardar `document.dispatchEvent(new CustomEvent('{catalogo}Guardado', { detail: { ...json, nuevo: !id, … } }))`
    con `nuevo` (alta vs. edición) y lo que el documento necesita para buscarlo (`codigo`/`nombre`/`identificacion`).
    Si se abrió **encima de otro modal** (`CMG_modalSobreOtro(modalEl)`, `public/js/app.js`) y es un alta,
    **se cierra solo** y avisa *«… creado y seleccionado»*; desde su propio listado no se cierra.
    Ref.: `clientes_modal.js`, `proveedores_modal.js`, `productos_modal.js`, `empleados_modal.js`,
    `transportistas_modal.js`, `vendedores_modal.js` (`vendedorGuardado`), `vehiculos_modal.js`,
    `bodegas_modal.js` (`bodegaGuardado`; partial `bodegas/modal.php`; desde una pantalla sin modal
    se abre con `abrirModalBodegaCrear({ cerrarAlCrear: true })`, ref. Configuración de Producción).
    Un modal de catálogo que vive **dentro de otro partial** (p. ej. Categoría/Marca en `productos/modal.php`)
    lo incluye el partial **junto con su JS**, y ese JS se protege contra doble carga
    (`if (window.__CMG_xModal) return;`), para que funcione en toda página que abra el partial.
    Variante por callback (catálogos de configuración): `modal_forma_pago.php` → `window.onFormaPagoCreada(id, nombre, info)`
    y `modal_opcion.php` → `window.onOpcionCreada(id, nombre, comportamiento, cuenta, aplica)`: el documento
    define el callback, el modal se cierra **sin** un aviso que aceptar y el callback agrega la opción al
    `<select>`/botón con los mismos `data-*` que pinta el servidor y la deja seleccionada (respetando a qué
    documento aplica). Ref.: Ingresos/Egresos.
  - **El documento** escucha ese evento y lo coloca: solo si `detail.nuevo === true`, si **su** modal
    está abierto (`.show`) y si el documento es **editable** (borrador / buscador no `disabled`).
    Lo vuelve a pedir por **su propio** endpoint de búsqueda (`getClientesAjax`, `getProductosAjax`…)
    filtrando por el `id` creado y llama a **la misma función** que usa el buscador manual
    (`seleccionarCliente`, `…SeleccionarProductoEnFila`), nunca un llenado aparte. Producto: primera
    fila vacía del detalle o una nueva. Si no aparece en su buscador, avisar y no colocar.
  - **Página con varios modales de documento** (p. ej. NC/ND o retención embebidas en Factura/Compras):
    el listener del documento de abajo se abstiene si el de arriba está abierto, para no tomar lo
    que se creó para el otro.
  - **Incluir el partial del modal de catálogo fuera del modal del documento** (hermano, en la vista
    `index.php`, con `include_once`) y su JS; sin el partial el botón no hace nada. Ver z-index de
    modales anidados.
  - Ref. completa: `factura_venta/index.php` (listeners `clienteGuardado` / `productoGuardado`).
    Manual: `docs/manual/guias/crear-registros-desde-documentos.md` (agregar ahí el documento nuevo).
- Tablas dentro de modales con **filas compactas**: `<td class="p-0">` e inputs con
  `style="padding:0 4px;height:20px;font-size:0.78rem;"`.
- **Barra de acciones de documento (regla general)**: los botones de **PDF, Correo y WhatsApp** (y otras acciones de documento como XML, ticket, duplicar, enviar al SRI) van en una **barra de acciones superior** al **inicio del cuerpo del modal**, **antes de las pestañas/contenido** — NO sueltos dentro de una pestaña. Es una fila horizontal `d-flex gap-1 align-items-center flex-wrap` con borde inferior; los botones son `btn btn-sm btn-outline-*` solo con ícono (`bi-file-earmark-pdf` rojo, `bi-envelope` info, `bi-whatsapp` verde) y `title`. Agrupar sets con un separador `<div class="vr mx-1"></div>`. Referencia canónica: el modal de **Facturas de Venta** (`app/views/modulos/factura_venta/index.php`, "Barra de Acciones Superior"). Cada acción valida primero que el documento esté guardado.
- **PDF de un documento desde un modal (obligatorio)**: el botón PDF (o Imprimir) de **todo** modal, existente o futuro, llama a **`CMG_pdfDocumento(url)`** (`public/js/app.js`), que genera el PDF con el aviso "Generando PDF…" y luego pregunta **Imprimir / Descargar / Ver**. Imprimir abre el cuadro de impresión del navegador con el PDF ya cargado (iframe oculto); en celulares abre el PDF en otra pestaña. **Nunca** usar para esto `window.open(...)`, un `<a>` temporal con `click()` ni `CMG_descargar()`. Imprimir sin el cuadro de impresión es imposible desde una página web; no intentarlo.
  - Aplica a cualquier PDF de **un** registro: documento principal y documentos derivados (informe técnico, precuenta, rol por empleado, factura generada desde una orden, etc.).
  - **Enlaces armados como HTML** (celdas de tablas dentro de modales, pestañas de fichas, filas que devuelve el servidor): basta el atributo **`data-pdf-documento`** en el `<a href="…">` (sin `target="_blank"` ni `download`); un listener global de `app.js` lo intercepta y llama a `CMG_pdfDocumento`. Funciona aunque el enlace tenga `onclick="event.stopPropagation()"`.
  - **No aplica** a los PDF de **listados y reportes** (el botón PDF junto a Excel): esos siguen con `CMG_descargar()` o con el listener automático de `/export-pdf`.
  - El endpoint debe devolver el PDF (`Output 'D'` o `'I'`, ambos sirven) y, ante un error, un JSON `{error|mensaje}` cuando la petición es AJAX; un texto suelto con `die()` se muestra como error genérico.
  - Referencia: `window.RET_exportarPdf` en `public/js/modulos/retenciones_compras.js`. Manual de usuario: `docs/manual/guias/descargar-archivos.md`.

**Controles**
- Todos los botones, inputs, selects, etc. comparten diseño, color y tamaño.
- **Inputs de búsqueda con selección tipo "chip" (autocomplete que fija un valor, ej. buscador de cuenta/cliente/proveedor)**: cuando el input ya tiene una selección activa (input oculto con el id/código fijado y el texto mostrando una etiqueta tipo "código - nombre"), presionar **Backspace o Delete debe limpiar toda la selección de una vez** (input visible + input oculto + cerrar dropdown), no borrar la etiqueta letra por letra. Referencia de implementación: `setupTypeahead()` en `app/views/modulos/mayores/index.php`.



**Tarjeta de permisos (badges)**
- Muestra los badges **VER, CREAR, MODIFICAR, ELIMINAR** y **ACCESO TOTAL**.
- Clase del contenedor: `p-2 border rounded-3 bg-white shadow-sm mb-3 mx-3`.
- Colores suaves con opacidad (`bg-opacity-10`) y bordes adaptados:
  - Activo: `bg-success` / `text-success`.
  - Inactivo: `bg-secondary text-opacity-50` / `text-secondary`.
  - Acceso Total (si aplica): `bg-info` / `text-info`.

**Fechas**
- Mostrar siempre con formato **`d-m-Y H:i:s`**.

**Cálculo del IVA (obligatorio en todo documento, existente o futuro)**
- El IVA **siempre** depende de la configuración de facturación (`empresa_establecimiento.calculo_iva_facturacion`) del establecimiento de la **serie (punto de emisión) del documento**, nunca del primer establecimiento de la empresa:
  - `subtotal`: IVA de cada tarifa = `round(Σ bases netas de la tarifa × %, 2)` **una sola vez** (subtotal general menos descuentos; el 0%/exento/no objeto no paga IVA y cada tarifa > 0 va por separado, como exige el SRI). El IVA por línea que pide el XML es solo el reparto de ese valor (`IvaSubtotal::repartir`).
  - `linea_linea`: IVA de cada línea = `round(base × %, 2)` y se suman.
- **Servidor**: el modo sale de `IvaSubtotal::modoPunto($idPunto, $idEmpresa, $respaldo)`; el reparto, de `IvaSubtotal::repartir()`. **Nunca** calcular el IVA a mano con otra fórmula. Facturas, Notas de Crédito, Recibos y Notas de Débito ya pasan por `App\Helpers\CalculoIvaDocumento` en su Service (recalcula antes de guardar; la última forma de pago absorbe hasta 0,05 de redondeo y más se rechaza): un módulo que cree esos documentos debe hacerlo **siempre** a través de su Service, nunca con SQL propio.
- **Pantalla (JS)**: modo con `CMG_modoIvaPunto(idPuntoElegido, respaldo)` (la vista incluye `app/views/partials/iva_modos_punto.php`) y redondeo con `CMG_r2()` / `CMG_iva(base, pct)` de `public/js/app.js`; al cambiar de serie, recalcular totales. **Prohibido** `Math.round(v * 100) / 100` y `base * (pct / 100)`: con 98,10 × 15% dan 14,71 en vez de 14,72. Una vista *standalone* sin `app.js` replica el mismo redondeo (`toPrecision(12)`, medio hacia arriba).
- **Lo que se ve = lo que se guarda = lo que imprime el PDF/XML**: los PDF leen el IVA guardado, no lo recalculan con la configuración vigente.
- Después de tocar cualquier cálculo de IVA, correr `php tools/test_calculo_iva.php` (debe terminar en `TODO OK`). Detalle para el usuario: `docs/manual/conceptos/calculo-iva.md`.

---

## 10. Cómo crear un módulo nuevo (checklist)

Todo módulo nuevo debe contemplar desde el diseño: **multiempresa, permisos, auditoría, eliminación lógica y seguridad**.

1. **Base de datos** (`database/` o `app/migrations/`): crear la tabla operativa con `id_empresa`, los campos de auditoría obligatorios (§5), `eliminado` y, si aplica, `estado`.
2. **Repository** en `app/repositories/modulos/{Nombre}Repository.php`: extiende `BaseRepository`, PDO con consultas preparadas. Usar `getBaseWhere($idEmpresa, $alias, $idUsuarioFiltro)` para filtrar siempre por `id_empresa` + `eliminado = false` (y registros propios cuando aplique), y `FiltrosBusqueda` para el buscador (ver §9).
3. **Rules** en `app/Rules/modulos/{Nombre}Rules.php`: validaciones de negocio.
4. **Service** en `app/Services/modulos/{Nombre}Service.php`: lógica de negocio, **transacciones** y **auditoría** (`LogSistemaService`). Si crea documentos: **guardado único** con `GuardadoUnicoService` (`previo()` al inicio de la transacción, `registrar()` antes del commit) y, en la vista, botón con bandera "en curso" + `token_guardado = CMG_nuevoTokenGuardado()` al abrir un documento nuevo (§8, *Un guardado = un registro*).
5. **Model** en `app/models/` solo si se necesita acceso a datos adicional (extiende `BaseModel`).
6. **Controller** en `app/controllers/modulos/{Nombre}Controller.php`: extiende `BaseModuloController`, implementa `getRutaModulo()` (p. ej. `'modulos/productos'`) y llama `requireLeer/requireCrear/requireActualizar/requireEliminar` en cada acción. Para el listado, calcular `$idUsuarioFiltro = empty($this->getPermisos()['todo']) ? (int)$_SESSION['id_usuario'] : null` y pasarlo al repository (registros propios). Sin lógica de negocio.
7. **Vista** en `app/views/modulos/{nombre}/`: tabla estándar (§9) y modales estándar (§9). El botón PDF del modal usa `CMG_pdfDocumento(url)` (§9, *PDF de un documento desde un modal*). Si el modal tiene botones para crear cliente/proveedor/producto u otro catálogo, lo creado debe quedar puesto en el documento (§9, *Crear al vuelo*); si el módulo **es** un catálogo con modal reutilizable, su guardado emite `{catalogo}Guardado` con `nuevo` y se cierra solo cuando está sobre otro modal. Para columnas visibles/anchos, pestañas y favoritos usar `PreferenciasHelper` (ver §9, *Preferencias de usuario*). Si el módulo es un **reporte con tarjeta de control**, registrarlo en `ColumnasReporte::CATALOGO` y pintar pantalla, Excel y PDF desde ahí (§9, *Personalización del reporte*).
8. **JS** en `public/js/modulos/{nombre}.js`. Al referenciarlo desde la vista, la versión del
   asset se pone con el helper `asset_ver()`, **nunca con `time()`**:
   `<script src="<?= $base ?>/js/modulos/{nombre}.js?v=<?= asset_ver('/js/modulos/{nombre}.js') ?>"></script>`.
   `asset_ver()` devuelve el `filemtime` del archivo, así que la URL cambia solo cuando el archivo
   cambia: el navegador cachea lo que no se tocó y vuelve a descargar lo que el despliegue modificó
   (y `git pull` actualiza el mtime, así que la garantía de "nadie se queda con JS viejo tras un
   deploy" se mantiene). Con `time()` la URL era distinta en cada petición y **el navegador
   redescargaba todo el CSS y el JS en cada carga de página**. Mismo criterio para el CSS.
9. **Registrar la ruta** en `config/modulos_mvc.php` con `id_submodulo` y `legacy_rutas` (ese archivo documenta el procedimiento exacto).
10. **Menú y permisos** (BD): registrar/actualizar el submódulo en `submodulos_menu` (campo `ruta` = ruta MVC, p. ej. `modulos/productos`) y asignar permisos en `modulos_asignados`. Verificar en `/config/permisos-modulos`.
11. **Documentar el módulo** en `docs/manual/modulos/{ruta-mvc}.md` siguiendo `docs/manual/_PLANTILLA.md`. **Sin ese archivo el módulo no está terminado** (ver §12).

---

## 11. Convenciones de trabajo (para el asistente)

- **Responder siempre en español.**
- **Nunca** usar herramientas de simulación de pantalla ni agentes de navegación (browser_subagent, etc.) para comprobar o validar, bajo ninguna circunstancia.

---

## 12. Documentación obligatoria (Manual del Sistema)

El manual que leen los usuarios vive en **`/documentacion`** y su contenido son
**archivos Markdown del repositorio**, en `docs/manual/`. La documentación es
parte del entregable, no un extra posterior.

**Regla:** todo módulo nuevo, y todo cambio que altere lo que el usuario ve o
hace, incluye su archivo `.md` **en el mismo cambio que el código**. Un módulo
sin `.md` no está terminado.

- **Dónde**: la ruta del archivo es la dirección del artículo.
  `docs/manual/modulos/clientes.md` → `modulos/clientes`. Carpetas: `modulos/`,
  `config/`, `guias/` (procesos que cruzan módulos) y `conceptos/`.
- **Cómo**: copiar `docs/manual/_PLANTILLA.md` y respetar sus secciones (qué es,
  requisitos, cómo se usa, campos, permisos, reglas de negocio, integraciones,
  errores frecuentes, historial de cambios).
- **Al modificar un módulo ya documentado**: actualizar las secciones afectadas y
  añadir una línea al *Historial de cambios* con la nueva versión.
- **Publicación**: `git pull` en el servidor y luego el botón **Sincronizar** de
  `/documentacion/gestion` (solo nivel 3). El sincronizador cruza por `slug`,
  detecta cambios por hash y **nunca sobrescribe** los artículos escritos desde
  la pantalla (`origen = 'manual'`).
- **Configuración**: los artículos bajo `config/` se fuerzan automáticamente a
  `visibilidad = 'superadmin'` por su ruta. No depende de marcarlo a mano.
- **Formato**: Markdown acotado (`App\lib\MarkdownSimple`): encabezados
  `##`/`###`/`####`, listas, tablas, citas, bloques de código, énfasis y
  enlaces. El HTML crudo se escapa y se ve como texto.
- Cada `##` se indexa por separado y el buscador lleva directo a esa sección:
  los títulos deben decir de qué tratan. Las **etiquetas** del front-matter pesan
  igual que el título, así que deben incluir los sinónimos que usaría alguien
  que no conoce el sistema.

---

## 13. App móvil y reglas de Apple (App Store) — no negociables

La app iOS (`mobile/`, bundle `com.camagare.mobile`) fue **aprobada por Apple el 2026-09-25** bajo condiciones concretas. **Nunca** se hace un cambio, en la app o en el servidor, que se salte, relaje o esquive esas condiciones, aunque sea "temporal", "solo para un cliente" o para una prueba.

- **Guideline 3.1.1 / 3.1.3(c) — solo equipos de trabajo en iOS**: CaMaGaRe se cobra fuera de la App Store (sin In-App Purchase), así que en iPhone/iPad solo pueden entrar empresas con equipo. La regla vive en `AuthController::validarEquipoRealParaIOS()` (`app/controllers/api/v1/AuthController.php`, constante `MIN_USUARIOS_EMPRESA_IOS = 2`) + `Empresa::contarUsuariosRealesAsignados()`. No bajar el mínimo, no quitar la validación, no crear usuarios ficticios para superarla, no exentar empresas ni usuarios de nivel 1/2, y no dejar de enviar `plataforma` desde la app.
- **Nada de pagos, precios ni enlaces para comprar/suscribirse dentro de la app iOS** (botones de pago, links a Payphone/Nuvei/planes, textos tipo "suscríbete en la web"). Cobrar dentro de la app exigiría In-App Purchase.
- **Actualizaciones directas (EAS Update / `expo-updates`)**: solo para correcciones y mejoras menores. Nunca para agregar funciones nuevas importantes ni cambiar lo que hace la app evitando la revisión de Apple/Google.
- **Permisos del dispositivo** (cámara, ubicación, fotos, micrófono): cada uno con su texto de uso real en `mobile/app.json`; no pedir permisos que la app no usa.
- **Cuenta demo para revisores**: debe pertenecer a una empresa que cumpla la regla de equipo (≥2 usuarios reales) y mantenerse funcionando.
- **Ante la duda, avisar antes de cambiar**: si un cambio (en `mobile/` o en `api/v1`) puede chocar con una guideline de Apple, detenerse y consultarlo con el usuario en lugar de implementarlo.

---

## 14. Despliegue a producción (para el asistente)

- El usuario publica con **`tools/deploy.ps1`** (PowerShell, en su PC, a menudo vía el acceso directo **«Deploy CaMaGaRe»** del escritorio). El script trabaja sobre **`main`** en **5 pasos**: commit de los cambios locales → `pull --rebase origin main` → revisión de SQL/composer/docs → `push origin main` → `git pull` + reload de Apache en el servidor por SSH. Opciones: un mensaje de commit como primer argumento y `-SoloDeploy`. Sin cambios locales, el paso 3 consulta por SSH el commit del servidor: si producción ya está al día con `main` termina; si está atrasada, revisa SQL/docs de lo que llega y ofrece desplegar sin push. **No fusiona ramas `claude/*`** (esa versión se retiró a pedido del usuario).
- **Flujo acordado con el usuario para las sesiones de Claude en la nube**: los cambios se suben **directo a `main`** (`git push origin HEAD:main`; el usuario lo autorizó explícitamente), no se dejan en una rama `claude/...`. Antes de subir: `git fetch origin main` y fusionar/avanzar sobre `origin/main` para no pisar sus commits. Verificar después que `origin/main` tenga el commit.
- Al terminar, decirle al usuario que ejecute su acceso directo **«Deploy CaMaGaRe»** (flujo normal `.\tools\deploy.ps1`, sin parámetros): trae lo de `main` a su PC y lo despliega en producción, tenga o no cambios propios. No hace falta indicarle `git pull` ni `-SoloDeploy` (este queda solo para reintentar un deploy fallido).
- Si el cambio trae SQL, avisarlo y entregarlo listo para pgAdmin: **el SQL va primero** en producción (el script pregunta si ya se aplicó). Si toca `docs/manual/`, recordar **Sincronizar** en `/documentacion/gestion`.
- Guía completa (también cómo configurar una PC nueva): `docs/manual/config/despliegue.md`. Si se cambia el script, actualizar esa guía y esta sección.
