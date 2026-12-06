# Red Contable CaMaGaRe — Diseño de la fase 1

> Documento de diseño para revisión. **No es el manual del usuario** (ese irá en
> `docs/manual/modulos/` cuando el módulo exista) y no se publica en `/documentacion`.
> Fecha: 05-12-2026. Estado: **aprobado por el usuario (05-12-2026), listo para construir**.

## 1. Objetivo

Que una empresa pueda delegar parte de su trabajo contable (en la fase 1: **Ingresos y
Egresos**) a una **red contable** inscritos en CaMaGaRe. Un contador de la red hace el
trabajo dentro del sistema, otro de mayor rango lo revisa, y solo lo aprobado cuenta como
transacción completada (base del pago, que se define después). CMG supervisa todo.

## 2. Decisiones tomadas (05-12-2026)

| # | Tema | Decisión |
|---|------|----------|
| 1 | Qué es | Una **red contable**: una sola base. Los usuarios del sistema y los externos que se registran desde la web entran igual a esa base. |
| 2 | Entrada a la empresa | La **empresa activa la opción** («¿Quieres que la Red Contable de CaMaGaRe se encargue de tus transacciones?»). Sin eso, nadie de la red entra. |
| 3 | Plataforma | **Solo web.** Nada en la app móvil ni en la API v1. |
| 4 | Confidencialidad | El contador externo **no ve la identidad de la empresa**: ve un **seudónimo** y solo se comunica con el supervisor o con el sistema, nunca con la empresa. |
| 5 | Pago | **Por transacción aprobada.** Montos y forma de liquidar: se definen después (fuera de la fase 1). |
| 6 | Supervisor | **Personal de CMG.** Ve la empresa real, habla con ella, publica o asigna las tareas y resuelve las dudas de la red. |
| 7 | Saldo en revisión | Un ingreso/egreso «En revisión» **sí reserva el saldo** de lo que cobra o paga; se libera si se rechaza. |
| 8 | Quién aprueba | En la fase 1 **solo la red (un nivel superior) y CMG**. La empresa ve lo registrado pero no lo aprueba ni lo edita mientras está en revisión. |
| 9 | Evaluación de entrada | Fase 1: **formulario + revisión del supervisor**. Cuestionario y prueba práctica, en la fase 2. |
| 10 | Formulario web | **Dentro del sistema** (`/red-contadores/registro`); la web de CaMaGaRe solo enlaza. |
| 11 | Textos legales | Acuerdo de confidencialidad del contador y términos para la empresa: **los redacta o revisa un abogado**. El sistema guarda versión, fecha, usuario e IP de cada aceptación. |
| 12 | Niveles de la Red | **Tres niveles** (decisión del 06-12-2026, reemplaza preparador&revisor): **Auxiliar contable** (registros básicos de poco impacto, como cargar facturas), **Contador** (trabajo contable completo, hasta preparar declaraciones) y **Auditor** (trabajo especializado). El postulante indica al que aspira; el supervisor fija el nivel al aprobar y puede cambiarlo. **Revisa siempre un nivel más alto**: auxiliar → contador o auditor; contador → auditor; auditor → supervisor CMG. Cada trabajo tiene un nivel mínimo (`RedContadores::NIVEL_MINIMO_TRABAJO`; Ingresos y Egresos: auxiliar). |
| 13 | Nombre | **Red Contable CaMaGaRe** (decisión del 06-12-2026; antes «Red de Contadores»), porque la red incluye auxiliares y auditores, no solo contadores. Solo cambian los textos visibles: tablas (`red_contadores`, `empresas_red`, `red_tareas`), rutas (`modulos/red-contadores-…`, `/red-contadores`) y clases conservan su nombre. |

## 3. Alcance de la fase 1

**Entra**

1. Activación de la Red por empresa (aceptación de términos, seudónimo, trabajos que delega).
2. Solicitudes de trabajo de la empresa, con adjuntos.
3. Registro en la red: desde el sistema («Unirme a la Red») y desde la web (formulario público).
   Aprobación por el supervisor. Cuentas **solo de red** para los externos.
4. Bandeja del supervisor: postulaciones, solicitudes, publicar o asignar tareas, mensajes.
5. **Modo tarea**: el contador entra a la empresa del cliente, con seudónimo, solo a lo que la
   tarea permite, y sale cuando termina.
6. Estado nuevo **«En revisión»** en Ingresos y Egresos: lo que registra la red no genera asiento
   hasta que se aprueba.
7. Revisión ítem por ítem (aprobar / devolver / rechazar) y cierre de la tarea.
8. Conteo de transacciones aprobadas por contador (sin liquidación de pagos).

**No entra (fases siguientes)**

- Compras, Asientos manuales y carga de documentos (XML/SRI).
- Niveles y calificaciones automáticos; prueba práctica en una empresa demo.
- Precios, liquidaciones y facturación del servicio.
- Bolsa abierta donde los contadores toman tareas solos (en la fase 1 el supervisor asigna).

## 4. Actores

| Actor | Quién es | Qué hace |
|---|---|---|
| **Empresa cliente** | Administrador (nivel 2/3) de la empresa | Activa la Red, solicita trabajos, ve el avance y lo registrado (con marca «En revisión»). |
| **Supervisor CMG** | Usuario con el permiso del submódulo de supervisión en la empresa administradora (CMG) — nivel 3 siempre | Aprueba postulaciones, recibe solicitudes, crea y asigna tareas, nombra revisores, media los mensajes, puede revisar y tiene la última palabra. |
| **Miembro de la red (quien hace el trabajo)** | Miembro aprobado, de cualquier nivel que alcance el mínimo del trabajo | Toma la tarea asignada, entra en modo tarea, registra y entrega. |
| **Miembro revisor** | Miembro de un nivel **más alto** que quien hizo el trabajo (`RedContadores::puedeRevisar()`); al auditor lo revisa el supervisor | Revisa ítems de tareas ajenas: aprueba, devuelve con observación o rechaza. Nunca revisa lo suyo. |

**Contador de la propia empresa.** Si `usuarios.cedula` coincide con los 10 primeros dígitos de
`empresas.ruc_contador` y esa persona es miembro de la red, el supervisor la ve marcada como
«Contador de la empresa» y puede preferirla al asignar. Ella **sí ve el nombre real** (ya lo
conoce). Igual un usuario que ya tiene esa empresa asignada en `empresa_asignada`. El seudónimo
aplica a todos los demás.

## 5. Cuentas y acceso

### 5.1 Una identidad por cédula

- **Usuario del sistema** → «Unirme a la Red» desde su sesión: llena el mismo registro. Su cuenta
  queda enlazada a su perfil de la red (`red_contadores.id_usuario`).
- **Externo** → formulario web. Al aprobarlo, el supervisor genera una cuenta con
  `usuarios.solo_red = true`, nivel 1, **sin filas en `empresa_asignada`**. Recibe un correo para
  fijar su contraseña (mismo mecanismo de recuperación de clave). Si su cédula ya existía como
  usuario del sistema, se enlaza esa cuenta en vez de crear otra.
- Al iniciar sesión, una cuenta `solo_red` va directo al **panel de la red** (`/red-contadores`).
  No tiene selector de empresas ni menú de módulos.
- **Solo con RUC de persona natural** (06-12-2026, pedido del usuario): `red_contadores.ruc` y la
  cédula son sus 10 primeros dígitos. Al escribirlo, el formulario llama a
  `/red-contadores/consultar-ruc` (acción pública, CSRF, tope `CONSULTAS_RUC_POR_IP_HORA` por IP
  con archivo en `storage/red/consultas_ruc`) y llena nombres y ciudad. Al postular, el servidor
  vuelve a consultar con `SriIdentificationService` (sin empresa: no mira clientes/proveedores de
  nadie): si consta, nombres = razón social del SRI (salvo el usuario del sistema, que conserva el
  de su cuenta) y se guardan `razon_social`, `direccion`, `cod_provincia`, `cod_ciudad`,
  `obligado_contabilidad`, `ruc_verificado_at` para crearlo como **proveedor** al pagarle; si no
  consta se rechaza; si el SRI no responde entra sin verificar (si supera el dígito verificador) y
  la ficha del supervisor lo marca en rojo. Columnas en `database/2026-12-05_red_contadores.sql`
  (CREATE + `ALTER … IF NOT EXISTS`).

### 5.2 Por qué nunca `empresa_asignada`

- `Empresa::contarUsuariosRealesAsignados()` (regla de Apple, CLAUDE.md §13) cuenta esas filas:
  un contador de la red completaría artificialmente el «equipo» de una empresa de un usuario.
- Consumiría `max_usuarios` de la empresa.
- Daría acceso a toda la empresa, no solo a la tarea.

### 5.3 Solo web

- `api/v1/AuthController`: rechazar el login de una cuenta `solo_red` con un mensaje claro:
  «Esta cuenta solo funciona en la web».
- `ApiAuthMiddleware`: rechazar cualquier JWT con modo tarea (defensa en profundidad).
- La app móvil no recibe ninguna pantalla ni texto de la red.

## 6. Modo tarea

### 6.1 Entrar y salir

1. En su panel, el contador pulsa **Trabajar** en una tarea asignada.
2. `RedContadoresController::entrar()` valida, en una sola consulta: tarea asignada a él, en
   estado `en_progreso` o `devuelta`, acceso vigente, empresa con la Red activa,
   `empresas.estado = '1' AND eliminado = false`.
3. Guarda la empresa que tenía (si es usuario del sistema) en `$_SESSION['red_previo']` y fija
   `$_SESSION['id_empresa']`, `ruc_empresa`, etc. de la empresa de la tarea, más
   `$_SESSION['red_tarea'] = ['id' => …, 'id_empresa' => …, 'seudonimo' => …, 'identidad_visible' => bool, 'modulos' => [...]]`.
4. Redirige al primer módulo permitido (Ingresos o Egresos).
5. **Salir del modo tarea** (botón fijo en la barra) restaura la sesión previa y vuelve al panel.

### 6.2 Lista blanca central (deny by default)

Nuevo `App\middleware\RedTareaGuard::handle($controller, $action)`, llamado desde
`Application::run()` justo **antes** de `AuthMiddleware::handle()` cuando existe
`$_SESSION['red_tarea']`:

- Solo deja pasar los controladores de los módulos de la tarea (`modulos\Ingresos`,
  `modulos\Egresos`), el propio `RedContadores`, `Auth` (logout), `Preferencias` y los endpoints
  de búsqueda que esos modales usan (clientes, proveedores, documentos pendientes, formas de pago,
  cuentas).
- Dentro de esos controladores, **bloquea** toda acción cuyo nombre coincida con
  `pdf|excel|export|correo|mail|whatsapp|sri|xml|imprimir|cheque|eliminar` y cualquier otra que no
  esté en la lista explícita del módulo. La lista vive en un catálogo
  (`App\Helpers\RedTareaCatalogo::ACCIONES`), igual que `InformacionRegistro::CATALOGO`.
- Cambiar de empresa (`Empresa::setEmpresa`) queda bloqueado.
- Revalida la tarea cada 60 s (estado, vigencia, Red activa). Si ya no vale, sale del modo tarea
  y lleva al panel con el motivo. En AJAX responde 403 con JSON.

### 6.3 Permisos dentro de la tarea

Un solo punto: `App\Helpers\Permisos::porRutaEnEmpresa()`. Si hay modo tarea y la empresa
consultada es la de la tarea:

- Ruta incluida en la tarea → `ver`, `crear`, `actualizar` = true; `eliminar` = false;
  **`todo` = false**.
- Cualquier otra ruta → todo en false.

Con `todo = false`, el mecanismo de registros propios (§6 CLAUDE.md, `getBaseWhere()` con
`created_by`) hace que el contador **solo vea en el listado lo que él registró**. Las búsquedas
de documentos pendientes y de clientes/proveedores sí traen datos de la empresa: son
imprescindibles para trabajar.

### 6.4 Seudónimo

Se genera al activar la Red: `R-` + 4 dígitos, único global (`empresas_red.seudonimo`). Si
`identidad_visible` es falso:

- **Navbar**: en lugar del selector de empresa, una franja «Modo tarea · Cliente R-0427 ·
  Tarea #15 · Salir».
- **Ocultar en vistas**: el nombre o RUC de la empresa donde aparezca dentro de Ingresos/Egresos
  (encabezados, modales, nombre del establecimiento o del punto de emisión). Helper único
  `RedTarea::nombreEmpresaVisible()` para reemplazar esas salidas.
- **Bloqueado por la lista blanca**: PDF, RIDE, correo, WhatsApp, exportaciones, SRI, cheques.
- Los datos internos (`$_SESSION['ruc_empresa']`, secuenciales, claves) siguen siendo los reales:
  el seudónimo es solo de pantalla.

**Límite conocido**: los clientes y proveedores son reales, y un documento externo (XML) trae el
RUC de la empresa. El seudónimo reduce el riesgo, no lo elimina. Lo completan el acuerdo de
confidencialidad con sanción, la auditoría de cada acción y la regla de no contacto.

## 7. Estado «En revisión» en Ingresos y Egresos

> Corrección a lo conversado: hoy `ingresos_cabecera.estado` y `egresos.estado` solo usan
> `registrado` y `anulado`. El «borrador» que aparece en esos repositorios es el de las
> **facturas que se cobran**, no del ingreso. Hay que agregar el estado nuevo.

- Valor nuevo: `en_revision`. Lo pone el Service al crear **si hay modo tarea** (se decide en el
  servidor, nunca desde `$_POST`).
- **No genera asiento**: `generarAsientoContableSeguro()` y la sincronización masiva de asientos
  lo omiten (lección de Compras: la sincronización lo creaba por detrás).
- **Sí reserva el saldo** de las facturas o compras que cobra o paga (las consultas de saldo ya
  excluyen solo `anulado`, así que no cambian). Así dos personas no cobran dos veces lo mismo.
- Quien lo hizo puede editarlo mientras esté `en_revision` y la tarea esté abierta. Nadie puede
  eliminarlo desde el modo tarea.
- La empresa lo ve en su listado con la insignia «En revisión (Red)» y **no** puede editarlo
  mientras está en revisión.
- **Aprobar** → `registrado` + genera el asiento (método nuevo `aprobarRevision()` en cada
  Service, con transacción y `LogSistemaService`).
- **Devolver** → sigue `en_revision`; el ítem queda «devuelto» con la observación.
- **Rechazar** → se anula con el flujo de anulación que ya existe (libera el saldo).
- Bloquear para `en_revision`: impresión de cheques, lotes bancarios, PDF y envío por correo. **Hecho** (cheques por `whereBaseCheques`, lotes en `TransferenciaLoteRepository`, PDF y correo en los controladores).
- **Revisión de impacto obligatoria**: hay ~45 repositorios/modelos que leen el estado de
  ingresos/egresos. Clasificarlos uno por uno (saldo → vigente; asiento/contabilidad → excluir;
  bancos/cheques → excluir; listados → insignia) antes de programar.

> **Hecho (paso 6, 06-12-2026).** `RedRevisionService` concentra las reglas: `estadoAlCrear()`
> (en_revision solo en modo tarea; un `estado=en_revision` que venga de otro lado se guarda como
> `registrado`), `validarEdicion()` (en la tarea: autor + ítem de ESA tarea en pendiente/devuelto;
> fuera: bloqueado) y `validarNoEnRevision()` (anular, eliminar, asiento manual).
> Ingresos/Egresos: sin asiento (`procesarAsientoContable` y `AsientoBuilderService` lo ignoran),
> sin emitir recibos ni sincronizar nómina hasta aprobar. Revisión de impacto: no había ninguna
> consulta con `estado = 'registrado'`; casi todas usaban `<> 'anulado'`, así que el saldo ya lo
> reservaba. Se cambiaron a `NOT IN ('anulado','en_revision')` ~50 consultas de contabilidad
> (sincronizador, auditoría, comprobaciones CxC/CxP/caja/anticipos), bancos (Conciliación
> Bancaria, cheques, posfechados, lotes de transferencia, tarjetas), caja/POS/restaurante, tablero,
> reportes (Ingresos/Egresos, Resumen Diario) y RDEP; guardas por id en Fecha Banco, lotes y
> protesto. Anticipo **asimétrico**: el generado en revisión no da saldo; el aplicado sí reserva.
> `ReciboVentaRepository::emitirSiPagado` no cuenta cobros en revisión (al aprobar hay que volver
> a llamarlo). Se dejaron con saldo reservado (a propósito): CxC/CxP, Cartera, saldos de facturas
> en reportes de ventas y nómina (anticipos/préstamos/neteo). Pendiente del paso 7: al aprobar,
> `registrado` + asiento + `emitirSiPagado` + `sincronizarNominaMensual`; al rechazar, anular por
> el flujo normal con un permiso explícito que hoy `validarNoEnRevision` niega.

## 8. Seguimiento de lo que hace el contador

En `LogSistemaService::registrar()`: si hay modo tarea, además de `log_sistema` se inserta o
actualiza la fila en `red_tareas_items` (tabla e id del registro) para las acciones CREAR y
ACTUALIZAR sobre las tablas de la tarea. Va por la misma conexión, dentro de la misma
transacción del Service. Así ningún módulo necesita código propio para «contar» transacciones.

## 9. Modelo de datos (esbozo)

Todas con `created_at, updated_at, created_by, updated_by, eliminado, deleted_at, deleted_by`.

```sql
-- GLOBAL (sin id_empresa): miembros de la red
CREATE TABLE red_contadores (
  id SERIAL PRIMARY KEY,
  id_usuario INTEGER UNIQUE REFERENCES usuarios(id),   -- NULL mientras es postulante web
  cedula VARCHAR(13) NOT NULL,
  nombres VARCHAR(150) NOT NULL, correo VARCHAR(150) NOT NULL, telefono VARCHAR(20),
  ciudad VARCHAR(80),
  origen VARCHAR(10) NOT NULL,              -- 'sistema' | 'web'
  estado VARCHAR(15) NOT NULL,              -- 'postulante' | 'aprobado' | 'rechazado' | 'suspendido'
  nivel VARCHAR(15) NOT NULL DEFAULT 'auxiliar',   -- 'auxiliar' | 'contador' | 'auditor' (lo fija el supervisor)
  nivel_solicitado VARCHAR(15),                    -- al que aspira el postulante
  titulo VARCHAR(150), registro_profesional VARCHAR(50), anios_experiencia SMALLINT,
  especialidades JSONB, experiencia TEXT, conoce_camagare BOOLEAN,
  acuerdo_version VARCHAR(10), acuerdo_aceptado_at TIMESTAMP, acuerdo_ip VARCHAR(45),
  correo_verificado_at TIMESTAMP,
  resuelto_por INTEGER, resuelto_at TIMESTAMP, motivo TEXT
  -- + auditoría
);

-- Columna nueva
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS solo_red BOOLEAN NOT NULL DEFAULT false;

-- OPERATIVA: la Red activada por la empresa
CREATE TABLE empresas_red (
  id SERIAL PRIMARY KEY,
  id_empresa INTEGER NOT NULL REFERENCES empresas(id),
  activo BOOLEAN NOT NULL DEFAULT true,
  seudonimo VARCHAR(10) NOT NULL UNIQUE,
  trabajos JSONB NOT NULL,                  -- ["ingresos","egresos"]
  terminos_version VARCHAR(10) NOT NULL, aceptado_por INTEGER NOT NULL, aceptado_at TIMESTAMP NOT NULL
  -- + auditoría; índice único (id_empresa) WHERE eliminado = false
);

-- OPERATIVA: tareas
CREATE TABLE red_tareas (
  id SERIAL PRIMARY KEY,
  id_empresa INTEGER NOT NULL REFERENCES empresas(id),
  numero INTEGER NOT NULL,                  -- correlativo global para mostrar (#15)
  tipo VARCHAR(20) NOT NULL,                -- 'ingresos' | 'egresos'
  titulo VARCHAR(200) NOT NULL, descripcion TEXT,
  estado VARCHAR(15) NOT NULL,              -- solicitada | asignada | en_progreso | entregada | en_revision | devuelta | aprobada | cancelada
  id_contador INTEGER REFERENCES red_contadores(id),
  id_revisor  INTEGER REFERENCES red_contadores(id),
  fecha_limite DATE, acceso_hasta TIMESTAMP,
  solicitada_por INTEGER NOT NULL
  -- + auditoría; CHECK (id_revisor IS NULL OR id_revisor <> id_contador)
);

CREATE TABLE red_tareas_adjuntos (id SERIAL PRIMARY KEY, id_tarea INTEGER NOT NULL REFERENCES red_tareas(id),
  id_empresa INTEGER NOT NULL, ruta VARCHAR(300) NOT NULL, nombre VARCHAR(200) NOT NULL /* + auditoría */);

CREATE TABLE red_tareas_items (
  id SERIAL PRIMARY KEY,
  id_tarea INTEGER NOT NULL REFERENCES red_tareas(id),
  id_empresa INTEGER NOT NULL,
  tabla VARCHAR(60) NOT NULL, id_registro INTEGER NOT NULL,
  estado_revision VARCHAR(12) NOT NULL DEFAULT 'pendiente',  -- pendiente | aprobado | devuelto | rechazado
  observacion TEXT, revisado_por INTEGER, revisado_at TIMESTAMP,
  UNIQUE (id_tarea, tabla, id_registro)
  -- + auditoría
);

CREATE TABLE red_tareas_mensajes (
  id SERIAL PRIMARY KEY,
  id_tarea INTEGER NOT NULL REFERENCES red_tareas(id),
  id_usuario INTEGER NOT NULL,
  canal VARCHAR(10) NOT NULL,               -- 'red' (contador↔supervisor) | 'empresa' (empresa↔supervisor)
  mensaje TEXT NOT NULL
  -- + auditoría
);
```

Las tablas `red_*` cruzan empresas **a propósito** para el supervisor (como la bandeja del chat
de soporte). Cada consulta lo filtra explícitamente según quién pregunta: la empresa por su
`id_empresa`, el contador por `id_contador`/`id_revisor`, el supervisor sin filtro de empresa.

## 10. Pantallas y rutas

| Ruta | Para quién | Contenido |
|---|---|---|
| `/red-contadores/registro` (público) | Externos | Formulario de postulación + acuerdo de confidencialidad + verificación de correo. Enlazado desde la web de CaMaGaRe. |
| `/red-contadores` | Miembros de la red | Panel: mis tareas (Trabajar / Entregar), mis revisiones, mensajes con el supervisor, transacciones aprobadas. Usuarios del sistema: «Unirme a la Red» si aún no son miembros. |
| `/modulos/red-contadores-empresa` | Empresa (nivel 2/3) | Activar o desactivar la Red, elegir trabajos, solicitar trabajos con adjuntos, ver el estado y los mensajes con el supervisor. |
| `/modulos/red-contadores-supervision` | Supervisor CMG | Pestañas: Postulaciones, Miembros (nivel, suspender), Solicitudes y tareas (asignar contador y revisor), Mensajes, Resumen de transacciones aprobadas. |

**Formulario público** (`RedContadoresRegistroController` en `$publicControllers`): límite de
intentos por IP, campo trampa (honeypot), token propio contra CSRF (los públicos están exentos del
central), verificación del correo antes de pasar a la bandeja. Si la cédula ya está registrada,
la respuesta es la misma que para una nueva (no revela si existe).

**Revisión**: el revisor abre el ítem en modo tarea **de solo lectura** (mismo seudónimo y lista
blanca, permisos solo `ver`) y decide con los botones Aprobar / Devolver / Rechazar.

> **Cambio al construirlo (paso 7, 06-12-2026)**: el revisor **no** entra en modo tarea. Revisa
> desde una página de su panel, `/red-contadores/revisar?id=N` (`RedContadoresController::revisar`,
> vista `red_contadores/revisar.php`), que muestra cada documento completo (líneas con cuenta y
> formas de cobro/pago) con el seudónimo y decide con un POST a `/red-contadores/resolver-item`.
> Motivo: no hace falta abrir la empresa ni cambiar la sesión para leer un documento ya armado, y
> así el revisor nunca toca el módulo (ni por error) ni ve más que esos registros. El supervisor
> tiene su propia página con la empresa real, `…/red-contadores-supervision/revisar?id=N`, con la
> misma pieza (`red_contadores/_revision.php`).

## 11. Seguridad y auditoría

- Todo pasa por `LogSistemaService`, incluido entrar y salir del modo tarea.
- El acuerdo de confidencialidad y los términos que acepta la empresa guardan versión, fecha,
  usuario e IP.
- Desactivar la Red en la empresa o suspender al contador corta el acceso en la siguiente
  revalidación (≤ 60 s).
- Adjuntos en `storage/red/{id_empresa}/`, servidos por el controlador con validación (nunca
  públicos).
- La pestaña Información y los reportes de la empresa muestran quién de la red registró cada cosa
  (con el nombre real para la empresa: la confidencialidad es en una sola dirección).

## 12. Decisiones pendientes

> **Resueltas el 05-12-2026**: el usuario aceptó las cinco recomendaciones (ver §2, filas 7 a 11).
> Se conserva el texto original como referencia. Solo queda fuera del sistema conseguir los
> textos legales revisados por un abogado (sin ellos no se puede abrir la Red al público).

1. **Saldo reservado**: ¿un ingreso/egreso «En revisión» cuenta ya como cobro/pago para el saldo
   de las facturas? Recomendado: **sí** (evita cobros dobles); se libera si se rechaza.
2. **La empresa y lo «En revisión»**: ¿la empresa también puede aprobar, o solo la red/CMG?
   Recomendado para la fase 1: **solo la red/CMG**; la empresa ve.
3. **Evaluación de entrada en la fase 1**: solo formulario + revisión del supervisor
   (recomendado), o también un cuestionario corto del sistema (habría que redactar las preguntas).
4. **Formulario web**: dentro del sistema (`/red-contadores/registro`, recomendado) o dentro del
   sitio Astro que envía los datos al sistema.
5. **Textos legales**: acuerdo de confidencialidad del contador y términos para la empresa
   (protección de datos, LOPDP). Los debe redactar o revisar un abogado.

## 13. Orden de construcción

1. SQL: tablas `red_*`, `empresas_red`, `usuarios.solo_red` → **hecho** en
   `database/2026-12-05_red_contadores.sql` (aplicado y probado en local). El menú, los permisos
   y el registro en `config/modulos_mvc.php` los hace el usuario (rutas en §10).
2. Empresa: activar la Red y solicitar trabajos → **hecho** (`RedContadoresEmpresaController`,
   `RedEmpresaService`, vista `red_contadores_empresa`, manual `modulos/red-contadores-empresa`).
   Probado en local con el Service en transacción revertida (40 casos) y el controlador
   (listado, búsqueda, abrir, Excel, PDF). Falta probar en el navegador la subida real de archivos.
3. Registro: formulario web, «Unirme a la Red», bandeja de postulaciones, cuentas `solo_red`,
   login a `/red-contadores`, bloqueo en la API → **hecho** (`RedContadoresController` con
   acciones públicas `registro`/`registrar`/`verificar` en `$publicActions`; panel e «Unirme» con
   sesión; `RedContadorService`/`RedContadorRules`/`RedContadorRepository`; bandeja en
   `RedContadoresSupervisionController` (pestañas Postulaciones/Miembros/Rechazados/Todos);
   lista blanca de cuentas `solo_red` en `Application::run()`; login web a `/red-contadores` y
   `SOLO_WEB` en `api/v1/AuthController`; acceso para usuarios del sistema en **Mi perfil**).
   `usuarios.solo_red` se lee con `Usuario::esSoloRed()` aparte y tolerante, para que el login no
   falle si el SQL aún no está aplicado. Sin SQL nuevo. Manuales `modulos/red-contadores-supervision`
   y `guias/red-contable`.
4. Supervisión: tareas, asignación, mensajes → **hecho** (bandeja `…/red-contadores-supervision/tareas`
   en el mismo controlador y permiso; `RedSupervisionService`/`RedSupervisionRules`/
   `RedSupervisionRepository`, que cruza empresas a propósito). Asignar miembro (nivel ≥ mínimo
   del trabajo) y revisor (nivel más alto, o el supervisor), acceso hasta (vacío = fecha límite o
   7 días; máx. 60), instrucciones como primer mensaje del canal `red`, aviso por correo con el
   seudónimo; quien hace el trabajo solo se cambia en `solicitada`/`asignada`. Mensajes en los dos
   canales; cancelar con motivo (no si hay ítems por revisar). Empresa inactiva o Red desactivada:
   no se asigna (pausa). El panel del miembro muestra **Mis trabajos** con seudónimo y el canal
   `red`, nunca el título/descripción de la empresa (pueden nombrarla). Sin SQL nuevo. Probado
   con 50 casos de servicio y el controlador (bandeja, búsqueda, ficha, acciones, PDF, Excel, panel).
5. Modo tarea → **hecho**. «Trabajar» en el panel (`RedContadoresController::trabajar`, POST) →
   `RedModoTareaService::entrar()` valida en una consulta (`RedModoTareaRepository::getTrabajable`:
   miembro dueño y aprobado, estado `asignada`/`en_progreso`/`devuelta`, acceso vigente, empresa
   activa, Red activa para ese trabajo), pasa `asignada` → `en_progreso` y audita `RED_TAREA_ENTRAR`.
   La sesión la maneja `App\Helpers\RedTarea` (`red_tarea` + `red_previo`; nivel 1 mientras dure).
   `App\middleware\RedTareaGuard` va en `Application::run()` **antes** de `AuthMiddleware` (que ya no
   revalida la empresa en modo tarea): revalida cada 60 s y saca de la tarea sin cerrar la sesión;
   lista blanca por acción en `RedContadores::MODO_TAREA` (+ `MODO_TAREA_CONTROLADORES_LIBRES`, sin
   login ni empresa favorita). `Permisos::porRutaEnEmpresa()` da ver (y crear/actualizar cuando
   `MODO_TAREA_PUEDE_GUARDAR`) solo en la ruta de la tarea, nunca eliminar ni todo, aun con nivel 3.
   `layouts/main.php` cambia navbar y menú por `partials/red_tarea_barra.php` (siempre el
   seudónimo) y omite contabilidad_auto, soporte y novedades; la extensión SRI no se conecta. El
   login limpia un modo tarea que quedó en la sesión. Fue solo consulta hasta el paso 6.
   Probado: 47 casos de servicio/sesión/permisos y el controlador (panel, trabajar, ajena, salir,
   Ingresos renderiza sin nombre ni RUC reales, guardar y Egresos rechazados). Sin SQL nuevo.
6. ~~Ingresos y Egresos: estado `en_revision` y seguimiento en `LogSistemaService`.~~ **Hecho
   (06-12-2026).** Ver §7 (resumen de la revisión de impacto). Seguimiento: `LogSistemaService::
   registrar()` llama `RedRevisionService::seguir()` en la misma transacción (CREAR/ACTUALIZAR* de
   la tabla de la tarea en su empresa → `red_tareas_items`, devuelto vuelve a pendiente).
   `MODO_TAREA_PUEDE_GUARDAR = true`; Egresos suma `actualizarPagosAjax` y `getUltimoChequeAjax`.
   Los botones de crear al vuelo (cliente, proveedor, concepto, forma de pago) no aparecen porque
   dependen del permiso de esos módulos, que en modo tarea es cero: en la fase 1 el miembro solo
   elige lo que existe. Probado: 26 casos (crear en revisión sin asiento ni saldo de anticipo,
   ítem, edición por autor/tarea/estado, bloqueos fuera de la tarea) + suites anteriores. Sin SQL
   nuevo (usa `red_tareas_items` del script del paso 1).
7. ~~Revisión y cierre de tareas; resumen de transacciones aprobadas.~~ **Hecho (06-12-2026).**
   `RedRevisionService::entregar()` (dueño aprobado, estado `en_progreso`/`devuelta`, ≥1 ítem
   pendiente y ninguno devuelto → `entregada`, correo al revisor; si estaba dentro de esa tarea sale
   del modo tarea). `resolver()` bloquea tarea → ítem (`FOR UPDATE`, orden fijo) y decide:
   **aprobar** → `IngresoService`/`EgresoService::aprobarRevision()` (`en_revision` → `registrado`,
   valida el período; Ingresos emite los recibos pagados) y, tras el COMMIT, `tareasPostCommit()`
   (asiento, saldos); **devolver** → el documento no cambia; **rechazar** → `anular(..., true)`
   (solo un `en_revision`). Observación obligatoria (5–1000) para devolver/rechazar. La tarea pasa
   `entregada` → `en_revision` con la primera decisión y, sin pendientes, a `aprobada` (nada
   devuelto) o `devuelta`, con correo a quien la hizo. Revisor: miembro aprobado asignado, distinto
   del que la hizo, con la empresa y su Red activas; decide en `entregada`/`en_revision` lo
   pendiente. Supervisor: además lo devuelto y con la tarea `devuelta` (última palabra), aun con la
   Red pausada, y en `en_progreso` para destrabar una tarea abandonada (con ítems por revisar no se
   cancela); en ese estado la tarea no se cierra sola. Auditoría `RED_TAREA_ENTREGAR`, `RED_ITEM_APROBAR|DEVOLVER|RECHAZAR`,
   `RED_TAREA_REVISION`, `APROBAR_REVISION_RED`. Panel: registros por estado, observaciones de lo
   devuelto/rechazado, **Entregar a revisión**, **Revisar**, **Transacciones aprobadas** (ítems
   aprobados de sus trabajos, base del pago). Ficha del supervisor: conteo y **Revisar registros**.
   Probado: 47 casos de servicio, 6 de egresos y 9 de vistas (panel, revisión del miembro sin la
   empresa real, revisión del supervisor, ficha) y suites anteriores, sin dejar nada grabado. Sin
   SQL nuevo. Pendiente (fase 2): resumen de pagos por miembro en la supervisión.
8. ~~Manual en `docs/manual/modulos/` y pruebas.~~ **Hecho (06-12-2026).** Manuales al día con
   todo el flujo: `guias/red-contable` 1.6 (miembro: trabajar, entregar, revisar),
   `modulos/red-contadores-supervision` 1.4 (revisar registros, columna **Aprobadas**),
   `modulos/red-contadores-empresa` 1.2 (qué ve la empresa en Ingresos/Egresos), `ingresos` 3.32 y
   `egresos` 1.59. Alcance §3 punto 8: **Aprobadas** por miembro en el listado de supervisión
   (orden, PDF y Excel) y en su ficha (`RedContadorRepository::SQL_APROBADAS`). Prueba permanente
   **`php tools/test_red_contable.php`** (debe terminar en `TODO OK`): de punta a punta con
   Ingresos y Egresos (modo tarea, entregar, aprobar, devolver, corregir, rechazar, tarea
   abandonada, Red pausada, aprobadas), busca solos sus datos, corre en una transacción que se
   revierte, comprueba que la base queda igual y no corre con `app.env = production`. Correrla
   después de tocar la Red, `RedRevisionService` o los estados de Ingresos/Egresos.

**Fase 1 terminada en código.** Falta fuera del sistema: los textos legales revisados por un
abogado (§12.5) antes de abrir el formulario público; y en producción, aplicar el SQL y crear los
submódulos (§10).

## 14. Archivos existentes que se tocan

- `app/core/Application.php` — llamar al guard del modo tarea; registrar el controlador público.
- `app/Helpers/Permisos.php` — permisos de la tarea.
- `app/Services/LogSistemaService.php` — seguimiento de ítems.
- `app/Services/modulos/IngresoService.php`, `EgresoService.php` y sus repositorios — estado
  `en_revision`, asiento al aprobar.
- `app/views/partials/navbar.php` — franja del modo tarea.
- `app/controllers/AuthController.php`, `HomeController.php` — destino de las cuentas `solo_red`.
- `app/controllers/api/v1/AuthController.php`, `app/middleware/ApiAuthMiddleware.php` — bloqueo móvil.
- `config/modulos_mvc.php` — rutas nuevas (**a cargo del usuario**, igual que el menú y los permisos).
