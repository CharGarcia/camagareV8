# Recorrido de usuarios de la app móvil — Diseño

> Documento de diseño para revisión. **No es el manual del usuario** (ese se escribe en
> `docs/manual/modulos/recorrido-usuarios.md` al implementar) y no se publica en
> `/documentacion`. Fecha: 01-12-2026. Estado: **decisiones de §3 aprobadas por el usuario
> (01-12-2026)**. Para §10.2 y §10.3 se toman las propuestas: menú Reportes y recorrido solo en
> la web en la fase 1.

## 0. Estado de la implementación (01-12-2026)

Fases 1 y 2 hechas (servidor, pantalla web y app). Cambios respecto de lo diseñado abajo:

- **Entregas y asistencia no escriben en `actividad_ubicaciones`** (§4.3): el recorrido las lee
  de sus propias tablas con un `UNION` (`ActividadUbicacionRepository::recorrido()`). Así no se
  tocaron sus Services y el recorrido también muestra lo anterior a esta fecha. La asistencia
  se cruza por `empleados.id_usuario_sistema`.
- La tabla guarda **`tipo_tercero` + `id_tercero`** (cliente o proveedor) en vez de
  `id_cliente`, y `distancia_tercero_m`.
- **`capturado_en` es la hora de la acción** en el celular, no la de la lectura GPS (la
  lectura puede tener hasta 2 minutos).
- Compras: «cargar por autorización» busca la compra por su clave de acceso
  (`compraPorAutorizacion()`), porque esa carga puede registrar ventas o retenciones con ids de
  otras tablas.
- `EntregaScreen` y `AsistenciaScreen` **no** pasaron al hook común: siguen con su propia
  captura (§6.1).
- Aviso al empleado: se guarda solo en el celular (SecureStore, por empresa), no en el servidor.
- El endpoint de configuración es `GET /api/v1/menu/configuracion` (la respuesta del menú no
  cambia, para no romper apps instaladas).
- Sin tabla de visitas (§5.4, fase 3) ni ubicación en la pestaña Información.

Archivos: `database/2026-12-01_actividad_ubicaciones.sql`,
`app/{repositories,Rules,Services}/modulos/ActividadUbicacion*.php`,
`app/controllers/modulos/RecorridoUsuariosController.php`,
`app/views/modulos/recorrido_usuarios/index.php`, `public/js/modulos/recorrido_usuarios.js`,
`ApiBaseController::exigirUbicacion()/registrarUbicacion()`,
`mobile/src/hooks/useUbicacionAccion.ts`, `mobile/src/api/configuracion.ts`. Manual:
`docs/manual/modulos/recorrido-usuarios.md`.

## 1. Objetivo

Un cliente pide saber **dónde estaba cada usuario cuando registró algo desde la app móvil** y
poder ver su **recorrido del día**. Ejemplo: a las 10:30 estaba en el cliente 1 y a las 11:30
registró un pedido donde el cliente 2.

Hoy el sistema solo guarda la ubicación en dos acciones:

| Acción | Tabla | Qué guarda |
|---|---|---|
| Confirmar entrega de consignación | `consignaciones_ventas_entregas` | latitud, longitud, precisión, hora del celular |
| Marcar asistencia | `asistencia_marcaciones` | latitud, longitud |

Los pedidos, facturas, cobros, proformas, clientes, proveedores, servicios externos y compras
que se hacen desde la app **no guardan ubicación**. Tampoco existe una pantalla que una los
puntos de un usuario en orden de hora.

## 2. Alcance y lo que NO se hace

**Se hace: seguimiento por acciones («paradas»).** Se guarda la ubicación **solo en el momento
en que el usuario registra algo** en la app. El recorrido se arma uniendo esas paradas en orden
de hora.

**No se hace: rastreo continuo en segundo plano.** Seguir al usuario aunque no registre nada
exige el permiso de ubicación «Siempre» y un servicio en segundo plano:

- Apple lo revisa con mucho rigor (Guideline 5.1.1 y 2.5.4). Puede rechazar la versión o pedir
  justificar el uso, y pone en riesgo la aprobación del 25-09-2026 (CLAUDE.md §13).
- Gasta batería y genera muchos datos.
- La Ley Orgánica de Protección de Datos Personales del Ecuador exige que el tratamiento sea
  proporcional a su finalidad. Un rastreo permanente de empleados es difícil de justificar.

Si un cliente necesitara de verdad el rastreo continuo, sería otro proyecto con su propia
consulta a Apple. Queda fuera de este diseño.

**Complemento opcional: «Registrar visita».** Para cubrir el «estuvo en el punto 1 a las 10:30»
aunque ahí no hubo pedido, se propone un botón en la app para marcar una visita a un cliente
(con resultado y nota). Es una acción más y deja su parada (§5.4).

## 3. Decisiones a confirmar con el usuario

| # | Tema | Propuesta |
|---|---|---|
| 1 | Activación | **Por empresa, apagado por defecto.** Si la empresa no lo activa, la app no pide ubicación en esas acciones (solo en entregas y asistencia, como hoy). |
| 2 | Si el usuario niega el permiso o no hay señal | **El documento se guarda igual** y la parada queda «sin ubicación» con el motivo. La opción de empresa `ubicacion_obligatoria` (apagada por defecto) bloquea el guardado sin ubicación. |
| 3 | Acciones que dejan parada | Crear pedido, factura, proforma, cliente, proveedor, servicio externo; cobrar factura; cargar compra y registrar su pago; entrega; asistencia; visita. No se registran las consultas ni las ediciones. |
| 4 | Visitas | Se incluye «Registrar visita» (§5.4). Puede pasar a una segunda fase. |
| 5 | Quién ve el recorrido | Submódulo con permisos normales (§6 de CLAUDE.md): con acceso total ve a todos los usuarios de la empresa; sin acceso total solo ve su propio recorrido. |
| 6 | Aviso al empleado | La app muestra una vez por empresa un aviso: «Esta empresa registra la ubicación de tus acciones en la app». Se guarda la aceptación. |

## 4. Modelo de datos

### 4.1 Tabla nueva `actividad_ubicaciones` (operativa)

Una sola tabla común para todas las acciones, como `guardados_formulario`. No se agregan
columnas de ubicación a cada tabla de documentos.

| Campo | Tipo | Uso |
|---|---|---|
| id | BIGSERIAL | |
| id_empresa | INT NOT NULL | |
| id_usuario | INT NOT NULL | Quién hizo la acción. |
| modulo | VARCHAR(60) | Ruta MVC: `modulos/pedidos`, `modulos/factura-venta`… |
| accion | VARCHAR(30) | `crear`, `cobrar`, `entrega`, `asistencia`, `visita`, `pago`. |
| tabla | VARCHAR(60) | Tabla del registro (`pedidos_cabecera`…), igual que en `log_sistema`. |
| id_registro | BIGINT | Id del documento creado. |
| referencia | VARCHAR(120) | Texto para mostrar: «Pedido 001-002-000123». |
| id_cliente | INT NULL | Cliente o proveedor del documento, si tiene. |
| tipo_ambiente | CHAR(1) NULL | Copiado del documento cuando lo tiene (§7). |
| latitud, longitud | NUMERIC(10,7) NULL | NULL si no hubo ubicación. |
| precision_m | NUMERIC(8,2) NULL | |
| simulada | BOOLEAN DEFAULT false | Android informa si la ubicación viene de una app que falsea el GPS (`mocked`). |
| motivo_sin_ubicacion | VARCHAR(30) NULL | `sin_permiso`, `gps_apagado`, `sin_senal`, `empresa_no_activa`. |
| distancia_cliente_m | INT NULL | Distancia a la ubicación registrada del cliente, si el cliente la tiene. |
| capturado_en | TIMESTAMP | Hora de la lectura GPS en el celular. |
| dispositivo_id | VARCHAR(64) NULL | Mismo identificador que ya usa Entregas. |
| created_at, updated_at, created_by, updated_by, eliminado, deleted_at, deleted_by | | Auditoría §5. |

Índices: `(id_empresa, id_usuario, capturado_en) WHERE eliminado = false` para el recorrido, y
`(tabla, id_registro)` para mostrar la ubicación desde un documento.

### 4.2 Configuración por empresa

Se usa la pieza común `config_modulos` (catálogo `ConfigModulo::CATALOGO`), sin SQL nuevo.
Módulo `modulos/recorrido-usuarios`:

| Clave | Tipo | Defecto |
|---|---|---|
| `ubicacion_acciones` | bool | false |
| `ubicacion_obligatoria` | bool | false |
| `distancia_alerta_m` | select (100/200/500/1000) | 200 |

### 4.3 Entregas y asistencia

Siguen guardando su ubicación donde lo hacen hoy. Además, al registrar, escriben su parada en
`actividad_ubicaciones` para que el recorrido lea **una sola tabla**. Lo anterior a la fecha de
implementación no se migra: el recorrido empieza ese día.

## 5. Servidor

### 5.1 Pieza común

- `app/repositories/modulos/ActividadUbicacionRepository.php` (extiende `BaseRepository`):
  `insertar()`, `recorrido($idEmpresa, $idUsuario, $desde, $hasta, $idUsuarioFiltro)`,
  `porRegistro($tabla, $id, $idEmpresa)`, `usuariosConActividad()`.
- `app/Rules/modulos/ActividadUbicacionRules.php`: lat entre -90 y 90, lon entre -180 y 180,
  precisión ≥ 0, `capturado_en` no posterior a la hora del servidor + 5 min ni anterior a 24 h.
- `app/Services/modulos/ActividadUbicacionService.php`:
  - `registrar(array $ubic, string $modulo, string $accion, string $tabla, int $id, …)`.
    Lee la configuración de la empresa; si `ubicacion_acciones` está apagado y la acción no es
    entrega ni asistencia, no hace nada. Calcula `distancia_cliente_m` con haversine contra
    `clientes.latitud/longitud`.
  - `exigida($idEmpresa)`: true si `ubicacion_obligatoria`.

### 5.2 Cuándo se escribe

El controlador de la API llama al Service **después** de que el Service del documento devuelve
el id. La ubicación es un dato auxiliar:

- Si falla al guardarse, **no se deshace el documento**. Se registra el error en el log de
  errores y la respuesta es la misma.
- Si la empresa exige ubicación (`ubicacion_obligatoria`), la validación va **antes** de crear
  el documento: sin ubicación responde 422 `UBICACION_REQUERIDA` y no se crea nada.
- Reintento de guardado único (`GuardadoUnicoService::previo()` devolvió un id existente): no se
  vuelve a escribir la parada. Se comprueba con `(tabla, id_registro, accion)`.

### 5.3 Endpoints de la API que cambian

Todos aceptan un objeto opcional `ubicacion` en el cuerpo:

```json
"ubicacion": {
  "latitud": -0.1807, "longitud": -78.4678, "precision_m": 12,
  "capturado_en": "2026-12-01 10:30:15", "simulada": false,
  "motivo": null, "dispositivo_id": "…"
}
```

| Controlador (`api/v1`) | Acción |
|---|---|
| `PedidosController` | `crear` |
| `FacturasVentaController` | `crear`, `cobrar` |
| `ProformasController` | `crear` |
| `ClientesController` | `crear` |
| `ProveedoresController` | `crear` |
| `ServicioExternoController` | `crear` |
| `ComprasController` | `cargarPorAutorizacion`, `registrarPago` |
| `EntregasController` | `registrar` (además de lo que ya guarda) |
| Asistencia | marcación (además de lo que ya guarda) |

Una app vieja que no envía `ubicacion` sigue funcionando (la parada queda sin ubicación con
motivo `app_antigua`), salvo que la empresa la exija.

`MenuController::index` (o la respuesta de `seleccionarEmpresa`) agrega
`config.ubicacion = { activa, obligatoria }` para que la app sepa si debe pedirla.

### 5.4 Visitas (opcional)

Tabla operativa `visitas_clientes`: `id_cliente`, `resultado` (`sin_pedido`, `cliente_ausente`,
`cobro_pendiente`, `otro`), `nota`, auditoría completa. Endpoint `api/v1/visitas/registrar` con
`GuardadoUnicoService`. Deja su parada con `accion = 'visita'`.

## 6. App móvil

### 6.1 Captura sin hacer esperar al usuario

Hoy `EntregaScreen` muestrea el GPS hasta ±20 m o 20 s. Pedirlo al tocar Guardar haría esperar
hasta 20 s en cada pedido. En su lugar:

- Se extrae esa lógica a `mobile/src/lib/ubicacion.ts` y un hook `useUbicacionAccion()`.
- El hook **empieza a muestrear al abrir el formulario** y guarda la mejor lectura mientras el
  usuario llena el pedido. Al guardar se envía esa lectura. Si aún no hay ninguna, espera como
  máximo 5 s y, si no llega, envía el motivo.
- Mismo criterio de precisión que hoy: objetivo 20 m, aviso sobre 100 m (en esta pantalla solo
  se marca, no se pregunta al usuario).
- Si la empresa no lo tiene activo, el hook no hace nada y no pide permiso.
- `AsistenciaScreen` pasa a usar la misma pieza (hoy usa `getCurrentPositionAsync`).

### 6.2 Pantallas que cambian

`PedidoFormScreen`, `FacturaVentaFormScreen` (y su cobro), `ProformaFormScreen`,
`ClienteFormScreen`, `ProveedorFormScreen`, `ServicioExternoFormScreen`, `CompraCargarScreen`,
`CompraPagoScreen`. Solo agregan el hook y envían `ubicacion`. Opcional: un indicador pequeño
«📍 ±12 m» junto al botón Guardar.

### 6.3 Apple y tiendas (CLAUDE.md §13)

- **Solo «mientras se usa la app»**. No se agrega `UIBackgroundModes: location` ni se pide
  «Siempre».
- **Texto del permiso** en `mobile/app.json` (`locationWhenInUsePermission`). El actual dice que
  la ubicación se usa solo en entregas y asistencia; debe decir la verdad:
  «CaMaGaRe usa tu ubicación solo mientras usas la app, cuando tu empresa lo activa: al
  registrar pedidos, facturas, cobros, visitas y entregas y al marcar tu asistencia, para dejar
  constancia de dónde se hicieron.»
  Revisar también `locationAlwaysAndWhenInUsePermission` y `locationAlwaysPermission`: si no se
  usan, quitarlos.
- **Etiqueta de privacidad** en App Store Connect: «Ubicación precisa», vinculada al usuario,
  uso «Funcionalidad de la app». Confirmar cómo está declarada hoy por Entregas.
- **Se publica como versión nueva** por la tienda, no por EAS Update: cambia el texto del
  permiso (configuración nativa) y es una función nueva.
- En las notas para el revisor: la ubicación se toma solo al registrar una acción, con la app
  abierta, y la empresa puede desactivarla.

## 7. Pantalla web «Recorrido de usuarios»

Ruta `modulos/recorrido-usuarios`, submódulo en el menú de Reportes (o donde el usuario decida).
Controlador `RecorridoUsuariosController` (extiende `BaseModuloController`).

**Tarjeta de control** (`cmg-control-card`, §9 de CLAUDE.md), con el app-shell desactivado:

- Filtros: Usuario, Fecha (un día por defecto; rango máximo 7 días), Tipo de acción. Botón
  «Mostrar».
- Pie con indicadores: paradas, paradas sin ubicación, paradas lejos del cliente, distancia
  recorrida aproximada (suma en línea recta entre paradas).

**Cuerpo en dos columnas:**

- **Mapa** (Leaflet local, teselas OpenStreetMap como Clientes y Entregas): un marcador
  numerado por parada, unidos por una línea en orden de hora. Color por tipo de acción. Rojo si
  está lejos del cliente o la ubicación es simulada. Círculo de precisión al tocar.
- **Lista** de paradas: hora, acción, referencia (enlace al documento), cliente, precisión,
  distancia al cliente y alertas. Al tocar una fila se centra el mapa en esa parada.

**Ambiente SRI (§4 de CLAUDE.md):** se muestran las paradas sin ambiente (clientes, visitas,
asistencia) y las de documentos de producción (`tipo_ambiente = '2'`), con
`AmbienteReporte::condicion()`. Los documentos de pruebas no aparecen.

**Exportación:** Excel y PDF de la lista. El PDF agrega una imagen estática del mapa solo si es
viable sin servicios externos; si no, solo la lista.

**Desde el documento:** en la pestaña Información de Pedidos y Facturas se puede mostrar
«Registrado desde la app en (mapa)» con `porRegistro()`. Va a una segunda fase.

## 8. Fases

| Fase | Contenido |
|---|---|
| 1 | Tabla, configuración por empresa, Service, cambios en la API (todos opcionales), pantalla web de recorrido con mapa y lista. Entregas y asistencia escriben su parada. |
| 2 | App: hook de ubicación en las pantallas de §6.2, aviso al empleado, texto de permiso. Versión nueva en las tiendas. |
| 3 | Registrar visita, ubicación en la pestaña Información, exportaciones con mapa. |

Las fases 1 y 2 van juntas para el cliente. La fase 1 puede subir a producción antes, porque la
API acepta la ubicación como opcional y no cambia nada para las apps actuales.

## 9. Archivos

**Nuevos**
- `database/2026-12-xx_actividad_ubicaciones.sql`
- `app/repositories/modulos/ActividadUbicacionRepository.php`
- `app/Rules/modulos/ActividadUbicacionRules.php`
- `app/Services/modulos/ActividadUbicacionService.php`
- `app/controllers/modulos/RecorridoUsuariosController.php`
- `app/views/modulos/recorrido_usuarios/index.php`
- `public/js/modulos/recorrido_usuarios.js`
- `mobile/src/lib/ubicacion.ts`
- `docs/manual/modulos/recorrido-usuarios.md`

**Modificados**
- Controladores `api/v1` de §5.3 y `MenuController`.
- `App\Helpers\ConfigModulo::CATALOGO` (tres claves).
- `config/modulos_mvc.php`, `ColumnasReporte::CATALOGO` (si se usa «Personalizar»).
- Pantallas móviles de §6.2, `EntregaScreen.tsx`, `AsistenciaScreen.tsx`, `mobile/app.json`.
- Manuales de los módulos móviles afectados (línea en su historial de cambios).

**Menú y permisos:** el usuario registra el submódulo en `submodulos_menu` y sus permisos.

## 10. Pendiente de confirmar

1. Las seis decisiones de §3.
2. En qué menú va «Recorrido de usuarios».
3. Si el cliente necesita ver también la ruta en la app (un supervisor desde el celular) o solo
   en la web. Propuesta: solo web en la fase 1.
4. Cómo está declarada hoy la ubicación en la etiqueta de privacidad de App Store Connect.
