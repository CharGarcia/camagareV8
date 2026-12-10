# Asignación de cuentas en bloque (Configuración Contable) — Diseño

> Documento de diseño para revisión. **No es el manual del usuario** (ese se actualiza en
> `docs/manual/modulos/configuracion-contable.md` al construirlo) y no se publica en
> `/documentacion`. Fecha: 10-12-2026. Estado: **construido el 10-12-2026** (prueba: `php tools/test_asignacion_bloque.php`; el §4.4 también: la celda ya guarda vía `AsientoProgramadoService::guardarReglaDimension()`).
> Relacionado: `docs/diseno/asistente-cuentas-contables.md` (el asistente usará esta misma pieza
> para aplicar sus sugerencias).

## 1. Objetivo

En las tablas de reglas de Configuración Contable, **marcar varias filas y ponerles la misma
cuenta de una vez**, en lugar de elegir la cuenta fila por fila. Ejemplo: filtrar «gasolinera»,
marcar las 50 que aparecen y asignarles *Combustibles* en tres clics.

No cambia cómo se arma el asiento: crea las mismas reglas que hoy se crean una por una.

## 2. Dónde aplica

En **todas** las tablas de reglas que ya existen (`ASIENTOPROG_DIMS_TABLA`), porque comparten la
misma vista y el mismo guardado:

| Tabla | Ejemplo de uso en bloque |
|---|---|
| Reglas por Proveedores (compras) | 50 gasolineras → Subtotal: Combustibles |
| Reglas por Productos, en compras (**ítems**) | 120 ítems de papelería → Subtotal: Suministros |
| Reglas por Clientes (ventas o recibos) | Clientes del exterior → Subtotal: Ventas exportación |
| Reglas por Productos / Categorías / Marcas (ventas o recibos) | Productos de servicio → Subtotal: Ingresos por servicios |

Tipo de Producción queda fuera (solo tiene dos filas).

## 3. Cómo se ve

### 3.1 Casillas y barra de acciones

- Cada fila de la tabla gana una **casilla** a la izquierda del nombre, y el encabezado una casilla
  para **marcar toda la página**.
- Al marcar al menos una fila aparece, pegada arriba de la tabla, una **barra de acciones en
  bloque**:

```
[✓] 12 seleccionados · Seleccionar los 87 que coinciden con el filtro · Quitar selección
Concepto: [Subtotal ▾]   Cuenta: [buscador de cuentas……]   [Asignar]   [Copiar de General]
```

- **Concepto**: las columnas de la tabla (las cuentas principales de esa regla: en proveedores el
  Subtotal; en ítems de compra Subtotal e Inventario; en productos de venta Subtotal, Costo e
  Inventario). Si hay una sola columna, se elige sola.
- **Cuenta**: el mismo buscador de cuentas de cada celda, que ya ofrece solo las cuentas de la
  naturaleza que admite ese concepto.
- **Asignar**: pone esa cuenta en ese concepto a todas las filas marcadas.
- **Copiar de General**: lo mismo que el botón de cada fila, para todas las marcadas (solo llena
  lo que les falta).

### 3.2 Seleccionar más allá de la página

La tabla muestra 25 filas por página. Al marcar toda la página aparece el enlace **«Seleccionar
los N que coinciden con el filtro»** (mismo patrón que Gmail). Con eso la acción aplica a **todas
las filas que cumplen el buscador, el año y el filtro de §3.3**, no solo a las visibles. El
servidor vuelve a calcular esa lista con los mismos filtros: lo que se aplica es exactamente lo
que el usuario filtró.

### 3.3 Filtro nuevo: «Solo sin cuenta»

Junto al buscador y el año, un interruptor **Solo sin cuenta propia** (en el concepto principal).
Hoy la tabla ya pone primero las filas sin cuenta, pero sin filtrarlas; con el interruptor se
trabaja solo sobre lo pendiente. Combinado con el buscador: «gasolinera» + «Solo sin cuenta» →
marcar todas → Asignar.

### 3.4 Confirmación antes de aplicar

Antes de escribir, el sistema muestra lo que va a pasar, calculado en el servidor:

> Se asignará **5.2.2.01.003 Combustibles y Lubricantes** como **Subtotal** a **50 proveedores**:
> - **46** no tienen cuenta propia en ese concepto → se les asigna.
> - **4** ya tienen otra cuenta → **se dejan como están**. ☐ Reemplazar también esas 4 (ver cuáles)

- Por defecto **no se pisa** ninguna cuenta ya puesta; reemplazar es una casilla explícita, con
  la lista de esas filas y su cuenta actual.
- Si la cuenta no es de la naturaleza que admite el concepto, se rechaza antes de mostrar la
  confirmación, con el mismo mensaje que hoy da una celda.

### 3.5 Después de aplicar

- Aviso con el resultado: «Se asignó la cuenta a 46 proveedores; 4 se dejaron como estaban».
- La tabla se recarga en la misma página y con los mismos filtros; la selección se limpia.

## 4. Servidor

### 4.1 Endpoints (en `ConfiguracionContableController`, solo reciben y delegan)

| Acción | Para qué |
|---|---|
| `previsualizarAsignacionBloqueAjax` | Recibe la selección (lista de claves **o** «todas las del filtro» + filtros), el concepto y la cuenta. Devuelve los conteos de §3.4 y la lista de filas que ya tienen otra cuenta. No escribe. |
| `asignarCuentaBloqueAjax` | Mismos datos + `reemplazar` (sí/no). Escribe. |
| `copiarGeneralBloqueAjax` | Selección + filtros. Copia de General lo que le falte a cada una. |

Permisos: `requireCrear()` (igual que guardar una celda hoy).

### 4.2 Service: `AsientoProgramadoService`

`asignarCuentaEnBloque(tipoAsiento, dimension, idAsientoTipo | tarifaIva, idCuenta, seleccion, reemplazar, idEmpresa, idUsuario)`:

1. Valida la cuenta: existe, es de la empresa, no está eliminada y su naturaleza es compatible con
   el concepto (`validarNaturalezaCuenta()` / `cuentaCompatible()`, que ya existen).
2. Resuelve la selección: si es «todas las del filtro», vuelve a listar las entidades con
   `listarEntidadesRegla()` **sin paginar** (mismos filtros); si es una lista, comprueba que cada
   clave pertenezca a la empresa. Tope: **2.000 filas** por operación.
3. **Una transacción**:
   - Candado `pg_advisory_xact_lock(hashtext('reglas_dim:' || id_empresa || ':' || tipo_referencia))`
     antes de leer, para que dos usuarios aplicando a la vez no creen reglas duplicadas (§8 de CLAUDE.md).
   - Lee de una vez las reglas existentes de esas entidades para ese concepto.
   - Inserta las que faltan y, si `reemplazar`, actualiza las que tenían otra cuenta.
   - **Un registro en `log_sistema`** con la acción `ASIGNAR CUENTA EN BLOQUE`: concepto, cuenta,
     cantidad, ids creados, y antes/después de las reemplazadas.
4. Devuelve los conteos (asignadas, reemplazadas, omitidas).

`copiarGeneralEnBloque(...)` reutiliza la lógica del «Copiar de General» de una fila, dentro de
una sola transacción y con el mismo candado.

**Reintentos**: la operación es idempotente (una segunda vez no encuentra nada que crear y no
duplica), así que no hace falta `GuardadoUnicoService`. El navegador igual desactiva el botón con
la bandera «en curso».

### 4.3 Repository: `AsientoProgramadoRepository`

- `getReglasDeEntidades(idEmpresa, tipoReferencia, claves[], idAsientoTipo | tarifa)` — una sola
  consulta para todas las entidades (no una por fila).
- `insertarReglasEnBloque(...)` / `actualizarCuentaReglas(...)` — inserción y actualización en
  lote, con consultas preparadas.
- `listarEntidadesRegla()` gana el parámetro **`soloSinCuenta`** (§3.3) y un modo sin paginar que
  devuelve solo las claves.

### 4.4 Deuda que conviene saldar de paso

Hoy `guardarReglaDimensionAjax` (guardar una celda) tiene **consultas SQL en el controlador**, lo
que va contra §3 de CLAUDE.md. Como la asignación en bloque necesita la misma lógica («¿ya existe
la regla? → crear o actualizar»), se propone moverla al Service/Repository y que **la celda y el
bloque usen el mismo código**. Así no quedan dos versiones de la misma regla.

## 5. Datos

**No requiere SQL nuevo**: usa la tabla `asientos_programados` como hoy. Índice recomendado si no
existe (revisar antes en producción): `(id_empresa, tipo_referencia, id_asiento_tipo) WHERE eliminado = false`.

## 6. Manual

`docs/manual/modulos/configuracion-contable.md`: nueva sección *Asignar una cuenta a varios a la
vez* (casillas, seleccionar todo el filtro, Solo sin cuenta, confirmación, reemplazar), etiquetas
(asignar en bloque, varios proveedores a la vez, asignación masiva, seleccionar todos) y línea en el
historial de cambios.

## 7. Prueba

`tools/test_asignacion_bloque.php` (transacción revertida, como `tools/test_red_contable.php`):
asignar a una lista, a «todas las del filtro», sin pisar, reemplazando, cuenta de naturaleza
incorrecta (rechazo), reintento (no duplica) y Copiar de General en bloque.

## 8. Pendientes de decidir

- Si además de las columnas principales, la barra debe permitir elegir **cualquier concepto**
  (por ejemplo, la cuenta por pagar o el IVA por tarifa) en una segunda versión.
- Si se agrega **«Quitar cuentas»** en bloque. No está en esta versión: es la acción más delicada
  (las filas vuelven a la General) y se puede hacer fila por fila.
- Si se ofrece **deshacer la última asignación en bloque** (el log guarda el antes/después).

## 9. Protección en Proveedores (10-12-2026, construido)

Problema: marcar la página tal como se abre ponía la misma cuenta a 25 proveedores sin relación; la
confirmación solo contaba filas. Tres cambios:

1. **Filtro obligatorio para la selección masiva**: en `proveedor`, la casilla del encabezado sale
   deshabilitada y «Seleccionar los N…» oculto mientras el buscador esté vacío
   (`ASIENTOPROG_bloqueMasivoPermitido()`). El servidor rechaza `todas` sin `q`
   (`resolverSeleccionBloque`). Fila por fila, siempre.
2. **Qué se compra a cada uno**: `previsualizarAsignacionBloque` devuelve `compras` (solo en
   proveedores) con `AsientoProgramadoRepository::getItemsCompradosPorProveedor()` (compras +
   liquidaciones de la empresa, 40 ítems con más líneas por proveedor). La confirmación lista hasta
   200 proveedores con sus 5 ítems principales.
3. **Los que no encajan**: `AsientoProgramadoService::analizarComprasProveedores()` toma las palabras
   de los ítems (`PalabraClave::tokens`) y llama «comunes» a las que están en más de la mitad de los
   proveedores con compras. Sin ninguna común en un proveedor → no encaja (amarillo, primero, botón
   «Quitar los que no encajan»). Sin palabras comunes en absoluto → aviso general. Cada proveedor
   tiene casilla; los desmarcados viajan como `excluir` y el servidor los quita después del tope.

Prueba: sección 9 de `tools/test_asignacion_bloque.php`.
