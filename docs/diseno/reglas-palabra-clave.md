# Reglas por palabra clave (Configuración Contable → Adquisiciones de Compras) — Diseño

> Documento de diseño para revisión. **No es el manual del usuario** (ese se actualiza en
> `docs/manual/modulos/configuracion-contable.md` al construirlo) y no se publica en
> `/documentacion`. Fecha: 10-12-2026. Estado: **fase 1 construida el 10-12-2026** (SQL `database/2026-12-10_reglas_palabra_clave.sql`, prueba `tools/test_palabra_clave.php`, manual v1.48). Ajuste al construir: en el reparto normal el ítem exacto también le gana a una regla con proveedor (§4); la regla con proveedor solo pasa por encima de las cuentas propias del proveedor.
> Relacionados: `docs/diseno/asistente-cuentas-contables.md`, `docs/diseno/asignacion-cuentas-en-bloque.md`.

## 1. Problema

En compras, la cuenta de cada línea se decide hoy así (si el proveedor no tiene cuentas propias):
**ítem exacto → categoría → marca → General**.

- La regla por **ítem** compara el texto **exacto** de la descripción (`TRIM(descripcion)`). Los
  proveedores escriben lo mismo de mil formas («GASOLINA EXTRA», «EXTRA CON ETANOL», «GAS. EXTRA
  GL 3.25»), así que una regla por ítem casi nunca vuelve a servir. Base local, empresa 1:
  **4.805 líneas, 2.472 descripciones distintas, 1.812 vistas una sola vez**.
- **Categoría y marca** casi no aplican en compras: solo 10 de 6.523 líneas tienen producto.
- Resultado: casi todo cae en **General** o en las cuentas del **proveedor**, que es una cuenta
  por proveedor, no por lo que se compró (un supermercado vende comida, limpieza y regalos).

Medido en la base local: `gasolina|extra|super|diesel|ecopais` aparece en **159 líneas, 43
descripciones distintas y 38 proveedores**. Una sola regla cubriría lo que hoy exige 43 reglas
por ítem (y las que vengan en el futuro).

## 2. Qué es

Una regla que dice: **«si la descripción de la línea contiene alguna de estas palabras (y ninguna
de estas otras), usa estas cuentas»**.

Ejemplos:

| Regla | Palabras | Excluir | Proveedor | Subtotal |
|---|---|---|---|---|
| Combustibles | gasolina, extra, super, diesel, ecopais | aceite, huevo, virgen, premium | — | Combustibles y lubricantes |
| Útiles de oficina | papel, resma, esfero, lápiz, carpeta, tóner | papel higiénico | — | Suministros de oficina |
| Agasajos | caramelo, chocolate, torta, bocadito | — | — | Agasajos al personal |
| Limpieza en Supermaxi | detergente, cloro, desinfectante | — | Supermaxi | Suministros de limpieza |

## 3. Cómo coincide

- **Palabra completa, sin importar mayúsculas ni tildes**: «extra» coincide con «GASOLINA EXTRA»
  y con «Extra con etanol», pero **no** con «extragrande» ni «extrajudicial».
- Una «palabra» puede ser una **frase**: «papel higiénico» coincide solo con esas dos palabras
  seguidas.
- **Alguna** de las palabras basta (O). Si aparece **cualquiera** de las de *Excluir*, no coincide.
- Opcional: **solo para un proveedor** (la regla aplica solo a sus compras).
- No hay comodines ni expresiones regulares para el usuario: el sistema arma el patrón, escapando
  todo lo que escribe (nadie puede inyectar una expresión).

**Normalización** (la misma en el asiento, en la vista previa y en el probador):
`lower()` + `translate()` de tildes/ñ/ü (á→a, ñ→n…). Se usa `translate()` y **no** la extensión
`unaccent`, para no depender de una extensión en el armado del asiento (que es la parte más
delicada del sistema). El patrón guardado es `\m(palabra1|frase 2)\M` (`\m`/`\M`: límites de palabra
de PostgreSQL), con las palabras ya normalizadas y escapadas.

### Varias reglas coinciden con la misma línea

Gana, en este orden:
1. La regla **con proveedor** (más específica) sobre la general.
2. La de **menor número de prioridad** (1 antes que 2). Por defecto todas tienen 100.
3. La más antigua (desempate estable).

La pantalla avisa de los choques (§6.3) para que el usuario no tenga que adivinar.

## 4. Dónde entra en el asiento (cascada)

Por línea, en compras y liquidaciones de compra:

**ítem exacto → palabra clave → categoría → marca → General**

- El **ítem exacto** sigue ganando: es la decisión más específica posible (alguien eligió esa
  cuenta para ese texto exacto).
- Va **antes que categoría y marca** porque en compras esas casi no aplican y, cuando aplican,
  la palabra clave la escribió el usuario pensando en compras.
- Cada concepto (Subtotal, Inventario, Por pagar) resuelve su propia cascada, igual que hoy
  (`repartirAdquisicionPorLinea()`): lo que la regla deja vacío pasa al nivel siguiente.
- **IVA por tarifa**: proveedor → ítem → **palabra clave** → categoría → marca → General.

### Con el proveedor que tiene cuentas propias — decidido 10-12-2026

Hoy, si el proveedor tiene cuentas propias, **mandan sobre toda la compra** (no hay reparto por
línea). Decisión del usuario (10-12-2026):

- Las reglas **generales** (sin proveedor) **no** cambian eso: el proveedor sigue mandando.
- Las reglas **con proveedor** sí se aplican a las líneas que coinciden **aunque ese proveedor
  tenga cuentas propias**: son justamente la excepción que el usuario escribió para él
  («Supermaxi va a Suministros, salvo lo de limpieza»). El resto de sus líneas sigue con sus
  cuentas propias.

## 5. Datos

### 5.1 Tabla nueva `reglas_palabra_clave` (operativa)

| Campo | Tipo | Nota |
|---|---|---|
| id | serial | |
| id_empresa | int | multiempresa (§4 CLAUDE.md) |
| tipo_asiento | varchar(40) | `adquisiciones_compras` (preparado para ampliar) |
| nombre | varchar(120) | «Combustibles» |
| palabras | jsonb | `["gasolina","extra"]`, tal como las escribió (se muestran así) |
| excluir | jsonb | `["aceite"]` |
| patron | text | patrón normalizado de *palabras* (lo arma el Service) |
| patron_excluir | text | patrón de *excluir*, NULL si no hay |
| id_proveedor | int NULL | solo para ese proveedor |
| prioridad | smallint | default 100 |
| estado | varchar(10) | `activo` / `inactivo` (apagar sin borrar) |
| created_at, updated_at, created_by, updated_by, eliminado, deleted_at, deleted_by | | §5 CLAUDE.md |

Índice: `(id_empresa, tipo_asiento) WHERE eliminado = false AND estado = 'activo'`.
Única: `(id_empresa, tipo_asiento, lower(nombre)) WHERE eliminado = false`.

SQL: `database/2026-12-xx_reglas_palabra_clave.sql` (con `IF NOT EXISTS`; va primero en producción).

### 5.2 Las cuentas, en `asientos_programados`

`tipo_referencia = 'palabra_clave'`, `id_referencia = reglas_palabra_clave.id`. Así se reutiliza
todo lo que ya existe: celdas de la tabla, Personalizar (Debe/Haber), IVA por tarifa
(`id_asiento_tipo = 0` + `codigo_tarifa_iva`), Copiar de General, validación de naturaleza de la
cuenta, **asignación en bloque**, historial y `getReglasDeEntidades()`.

## 6. Pantalla

Nueva sección del acordeón, solo en *Adquisiciones de Compras*, después de «Reglas por Productos /
Servicios»: **Reglas por Palabra Clave**.

### 6.1 La tabla

La misma tabla de reglas que Proveedores/Ítems (`ASIENTOPROG_htmlTabla`, dimensión
`palabra_clave`), con:

- **Nombre** y debajo las palabras como chips (las de *Excluir* tachadas en gris), el proveedor si
  lo tiene y la prioridad.
- **Cobertura**: «coincide con 87 líneas de 43 ítems (23 proveedores)» según el año elegido, con
  enlace a ver cuáles (§6.3).
- Columnas **Subtotal** e **Inventario**, Personalizar, Copiar de General, y botones **Editar** /
  **Apagar** / **Eliminar** (lógico).
- Botón **Nueva regla** en la barra, junto al buscador.
- Casillas y barra de **asignación en bloque**, que ya existen.

### 6.2 Crear / editar (modal)

Campos: **Nombre**, **Palabras** (campo de chips: Enter o coma agrega), **Excluir** (chips),
**Solo para el proveedor** (buscador opcional, Backspace/Delete limpia la selección — §9), **Prioridad**.

Mientras se escribe, una **vista previa** en el mismo modal (consulta al servidor con espera de
400 ms):

- Los ítems que coincidirían, con cuántas líneas y la palabra resaltada.
- Marcados aparte los que **no cambiarían** porque los gana otra cosa: «tiene regla de ítem
  exacto», «lo gana la regla *X* (prioridad 10)», «su proveedor tiene cuentas propias».
- Los que quedaron fuera **por una palabra de Excluir** (para comprobar que excluye lo correcto).

Al guardar se pide la cuenta del Subtotal en el mismo modal (opcional; se puede poner después en
la tabla).

### 6.3 Choques

Si dos reglas activas coinciden con el mismo ítem, la fila muestra un aviso «choca con *X* en
5 ítems; gana *X*» y la vista previa lo explica. No se impide guardar: a veces es lo buscado (la
prioridad decide).

### 6.4 Probar una descripción

En la barra, **Probar texto**: se escribe «GASOLINA EXTRA CON ETANOL» (y opcionalmente un
proveedor) y el sistema dice qué cuenta usaría cada concepto y **por qué** («regla por palabra
clave *Combustibles*, palabra *extra*»), recorriendo la cascada completa. Sirve también para
explicar asientos que salieron con una cuenta inesperada.

### 6.5 Cambios en otras partes

- **Tabla de Ítems de compra**: el texto gris de cada celda sin cuenta propia dice de dónde
  saldrá: «Palabra clave *Combustibles*: 5.2.2.01.003…» en lugar de «General: …».
- **Sugerencia de palabras** (fase 2): «Palabras frecuentes en ítems sin cuenta» (`pollo`,
  `jugo`, `queso`…) con un clic para crear la regla con esa palabra.
- **Aviso de asientos pendientes** (fase 2): junto a «asignar al ítem», ofrecer «crear regla por
  palabra clave» con la palabra más significativa del ítem.

## 7. Servidor

- **Repository** `ReglaPalabraClaveRepository` (`app/repositories/modulos/`): CRUD, listado
  para la tabla, cobertura por regla, vista previa, choques. Toda consulta con `id_empresa` y
  `eliminado = false`.
- **Rules** `ReglaPalabraClaveRules`: nombre obligatorio y único; al menos una palabra; cada
  palabra de 2 a 60 caracteres, como máximo 100 palabras y 100 exclusiones (subido de 30 el 17-12-2026); una palabra no puede
  estar a la vez en Palabras y en Excluir; proveedor de la empresa; prioridad 1–999.
- **Service** `ReglaPalabraClaveService`: normaliza, arma y escapa los patrones; crear /
  editar / apagar / eliminar en transacción con `LogSistemaService`. Eliminar la regla elimina
  también (lógico) sus filas de `asientos_programados`.
- **Controller**: acciones nuevas en `ConfiguracionContableController` (`requireCrear` /
  `requireActualizar` / `requireEliminar`). Las cuentas de la regla usan los endpoints de reglas
  que ya existen, con `tipo_referencia = 'palabra_clave'`.
- **Asiento** (`AsientoBuilderService`):
  - `repartirComprasPorItem()`: un `LEFT JOIN LATERAL` que busca, para la línea, la regla activa
    que coincide (`translate(lower(d.descripcion)) ~ r.patron AND NOT … ~ r.patron_excluir`,
    filtrada por proveedor), ordenada según §3, `LIMIT 1`; y su cuenta para ese concepto. Entra en
    el `COALESCE` entre ítem y categoría. Lo mismo en el modo desglose.
  - Cascada de IVA de compras y de liquidaciones: un nivel más entre ítem y categoría.
  - Proveedor con cuentas propias: hoy se salta el reparto por línea. Se cambia a: si el proveedor tiene cuentas propias **y** hay reglas activas con ese proveedor, se reparte por línea solo entre «regla con proveedor» y «cuentas propias del proveedor» (las líneas que no coinciden siguen con sus cuentas propias, como hoy). Sin reglas con proveedor, el asiento sale idéntico al de hoy.
  - `generarAsientoSugerido` / la vista previa del asiento muestran «por palabra clave *X*» en el
    desglose de la línea, para que el contador vea de dónde salió.
- **Rendimiento**: una empresa tendrá decenas de reglas, no miles; el `LATERAL` se evalúa por
  línea del documento (pocas). La cobertura de la tabla y la vista previa recorren las
  descripciones distintas de la empresa (miles): se calculan sobre `SELECT DISTINCT` y se miden
  con `EXPLAIN ANALYZE` antes de publicar.

## 8. Lo que NO hace

- **No cambia asientos ya generados**: aplica a lo que se contabilice desde ahora (o al regenerar
  un asiento, como cualquier cambio de esta pantalla).
- **No aplica a ventas ni recibos**: ahí las líneas son productos del catálogo, que ya tienen
  producto, categoría y marca.
- No usa datos de otras empresas (decisión del 09-12-2026).

## 9. Prueba y manual

- `tools/test_palabra_clave.php` (transacción revertida): coincidencia de palabra completa y de
  frase, tildes y mayúsculas, exclusiones, «extragrande» no coincide, caracteres especiales en la
  palabra (`(`, `.`, `+`) no rompen el patrón, prioridad y proveedor, cascada (ítem exacto gana;
  palabra gana a categoría y General), IVA por tarifa, asiento cuadrado de una compra real, y que
  sin reglas el asiento sale **idéntico** al de hoy.
- Manual: nueva sección *Reglas por palabra clave* en `configuracion-contable.md`, la cascada
  actualizada en «De lo general a lo específico», etiquetas (palabra clave, contiene, descripción
  del ítem, combustible, regla por texto, ítems que cambian de nombre) e historial.

## 10. Decisiones pendientes

1. ~~Proveedor con cuentas propias~~ — **decidido (10-12-2026): la regla con proveedor gana** a sus
   cuentas propias en las líneas que coinciden; las reglas generales no lo tocan.
2. **Orden frente a categoría/marca**: propuesta, palabra clave antes. ¿De acuerdo?
3. **Fase 1** propuesta: §5, §6.1–6.4, §7 y la columna de §6.5 en Ítems. **Fase 2**: sugerencia
   de palabras frecuentes y la opción en el aviso de asientos pendientes.

---

# Fase 2 — Sugerir reglas y crearlas desde el aviso (diseño, 10-12-2026)

Estado: **construida el 10-12-2026** con las tres propuestas de §17 (sin SQL nuevo). Parte de la
fase 1 (tabla `reglas_palabra_clave`, cascada en el asiento, ventana con vista previa, «Probar
texto»). Lo que cambió al construir está en §15 y §16 (marcado «Construido»).

## 11. Qué resuelve

La fase 1 obliga a que el usuario **sepa** qué palabras sirven. Lo difícil es justamente eso:
mirar miles de descripciones y darse cuenta de que «pollo», «jugo» o «extra» agrupan decenas de
ítems. La fase 2 hace dos cosas:

1. **Sugerencias** en Configuración Contable: el sistema propone palabras (y, cuando hay
   evidencia, la cuenta) a partir de las compras de **la propia empresa**.
2. **Aviso de asientos pendientes**: cuando varias líneas quedan sin cuenta, ofrece una fila
   por palabra común («pollo — 12 ítems») en lugar de obligar a asignar ítem por ítem.

Regla que no cambia (decisión del 09-12-2026): **solo datos de la empresa actual**. Nada de
patrones, palabras ni cuentas de otras empresas.

## 12. Lo que dicen los datos (base local, empresa 1)

- 4.805 líneas de compra, 2.472 descripciones distintas. Las palabras de 3+ letras que aparecen
  en 3 o más ítems salen en **260 ms** (una sola consulta con `regexp_split_to_table`).
- Las más frecuentes mezclan palabras útiles (`pollo` 49 ítems/19 proveedores, `jugo` 44/21,
  `queso` 35/9, `cafe` 24/12, `extra` 21/31) con **ruido**: `con` (60), `sin`, `del`, `para`,
  `tipo`, `grande`, `premium`, `pack`, `granel`, `mix`. Hace falta una lista de palabras
  ignoradas y que el usuario pueda ocultar las que no le sirven.
- **Evidencia de cuenta**: de 165 compras contabilizadas, todas las que tienen una sola cuenta
  de gasto la tienen en la **General** (5.2.1.05.001). Es decir, en esta base la historia no
  enseña nada: cualquier palabra «apunta» a la General. Por eso la evidencia **descarta la
  cuenta General** y, en una base así, las sugerencias salen **sin cuenta propuesta** (solo la
  palabra). Producción puede tener más variedad (proveedores e ítems configurados); no se midió
  porque no entramos a producción.
- `extra` aparece en 31 proveedores y 21 ítems: es el caso típico de gasolineras nuevas, que es
  donde más rinde una regla.

## 13. Sugerencias en Configuración Contable

Botón **Sugerencias** en la barra del acordeón *Reglas por Palabra Clave* (junto a *Nueva regla*),
con un contador como el de *Sugerencias* de proveedores. Abre una ventana con dos bloques.

### 13.1 «Con cuenta probable» (solo si hay evidencia)

Una propuesta por **cuenta**, que agrupa las palabras que apuntan a ella:

> **Combustibles** → 5.2.2.01.003 Combustibles y lubricantes
> Palabras: `extra` `super` `diesel` `ecopais` · 159 líneas, 43 ítems, 38 proveedores
> Por qué: el 96 % de esas líneas ya se contabilizó en esa cuenta (31 proveedores con esa cuenta
> propia, 4 ítems configurados).
> [Crear regla] [Ocultar]

Cómo se calcula, por palabra y solo con la empresa actual:

1. **Evidencia** de qué cuenta de Subtotal/Inventario «le corresponde» a cada línea que tiene la
   palabra, en este orden de confianza:
   - la línea es de un **ítem configurado** (`item_compra`);
   - la línea es de un **proveedor con cuenta propia** de Subtotal;
   - la línea es de una compra **ya contabilizada** cuyo asiento tiene **una sola** cuenta de
     gasto/costo/inventario al Debe (entonces todas sus líneas fueron a esa cuenta).
2. La **cuenta General** nunca se propone (no informa nada: es lo que pasa sin regla), pero sus
   líneas SÍ cuentan en el total: si el 95 % fue a la General, otra cuenta no llega al 80 %.
   Tampoco se proponen cuentas que ya no existen o no son de movimiento.
3. Hay propuesta si la cuenta más votada (que no sea la General) tiene **≥ 80 %** de las líneas con evidencia y al menos
   **5 líneas** de **2 o más** ítems, y es compatible con el concepto
   (`AsientoProgramadoService::cuentaCompatible`).
4. Las palabras con la misma cuenta propuesta se juntan en una sola regla (hasta 10 palabras,
   por líneas). Nombre propuesto: el de la cuenta, acortado («Combustibles»).

### 13.2 «Palabras frecuentes sin regla»

Lista de palabras que se repiten en líneas que **hoy van a la General o quedan sin cuenta**
(no tienen ítem exacto ni regla que las tome, y su proveedor no tiene cuentas propias):

> `pollo` — 49 ítems · 19 proveedores · ej.: *POLLO ENTERO*, *PECHUGA DE POLLO*, *Pollo
> apanado…* [Crear regla] [Ocultar]

- Mínimo 3 ítems distintos. Orden: líneas afectadas.
- No se listan las que ya cubre una regla activa (≥ 80 % de sus líneas ya coinciden con alguna).
- Filtro de **año** (el mismo selector del acordeón) y buscador.

### 13.3 Crear desde una sugerencia

**Crear regla** abre la **misma ventana de la fase 1** ya llena (nombre, palabras y, si hay, la
cuenta de Subtotal), con su vista previa. El usuario revisa, quita o agrega palabras y guarda.
No se crea nada sin pasar por esa ventana: una regla afecta a todas las compras futuras y la
vista previa es lo que deja ver ese alcance.

### 13.4 Palabras ignoradas

- Lista fija en `PalabraClave::IGNORADAS`: artículos y preposiciones (`con`, `sin`, `de`, `del`,
  `para`, `por`, `los`, `las`…), unidades y envases (`kg`, `gr`, `ml`, `lt`, `und`, `unidad`,
  `caja`, `pack`, `paq`, `funda`, `granel`), tamaños y adjetivos de marketing (`grande`,
  `mediano`, `pequeno`, `premium`, `especial`, `clasico`, `natural`, `original`, `nuevo`, `mix`,
  `tipo`, `sabor`, `surtido`, `varios`). Solo letras, 3+ caracteres, sin números.
- Además se descarta la palabra que aparece en **más del 15 %** de los ítems de la empresa
  (demasiado general para separar cuentas).
- **Ocultar**: el usuario esconde una sugerencia que no le sirve. Se guarda en sus preferencias
  (`UsuarioPreferenciaService`, módulo `configuracion_contable`, campo
  `__palabras_ocultas__`): **sin SQL**. Ver decisión §17.1.

## 14. Aviso de asientos pendientes

Hoy, cuando una compra queda sin asiento porque **líneas** no tienen cuenta (General sin Subtotal
y sin regla por ítem/categoría/marca), la pestaña *Adquisiciones de Compras* del aviso ofrece la
vista **Por ítem**: una fila por descripción. Con muchos ítems distintos es lento.

Se agrega la vista **Por palabra clave** en el selector *Ver por*:

| Nombre | Doc. | Subtotal | Inventario |
|---|---|---|---|
| 🔤 `pollo` — 12 ítems | 8 | [Buscar cuenta…] | — |
| 🔤 Regla «Combustibles» (sin cuenta de Inventario) | 3 | ✔ | [Buscar cuenta…] |

- **Filas de palabra**: se arman con los ítems sin cuenta de **esos documentos pendientes**. Se
  eligen palabras que comparten **2 o más** ítems pendientes (misma lista de ignoradas de §13.4),
  de forma que cada ítem quede en **una sola** fila: primero la palabra que cubre más ítems, luego
  la siguiente con los que quedan (cobertura codiciosa). Los ítems que no comparten palabra siguen
  en *Por ítem*.
- Al pulsar el nombre se abre la ventanita (como la de proveedores) con los ítems pendientes que
  cubre y **cuántos ítems de toda la empresa** tendrían la palabra (el alcance real de la regla).
- **Elegir la cuenta** crea, en una sola transacción, la regla general «Pollo» (palabra `pollo`,
  prioridad 100) **y** su cuenta para ese concepto. Igual que el resto del aviso: se guarda al
  elegir y luego *Volver a generar*.
- **Filas de regla existente**: si una regla activa ya coincide con ítems pendientes pero le
  falta la cuenta de ese concepto (por eso quedan pendientes), la fila es esa regla y la celda
  completa su cuenta. Así no se crea otra regla encima.
- Reintento o doble clic: si ya existe una regla activa general cuyo único criterio es esa
  palabra, se reutiliza (no se crea «Pollo 2»). Si existe una con ese **nombre** pero otras
  palabras, el nombre nuevo lleva sufijo («Pollo 2»).
- La vista solo aparece en *Adquisiciones de Compras*, si la tabla existe y si hay al menos una
  fila de palabra. Las demás vistas no cambian.
- Proveedores con cuentas propias: no entran (sus líneas no se reparten; no quedan pendientes
  por ítem). Una regla general tampoco les cambiaría nada.

## 15. Servidor

- **`PalabraClave`**: `IGNORADAS`, `tokens(string $texto): array` (normaliza, parte, filtra) y su
  equivalente SQL (`regexp_split_to_table(norm, '[^a-z0-9]+')` + `w ~ '^[a-z]{3,}$'` + lista).
- **`ReglaPalabraClaveRepository`**:
  - `palabrasFrecuentes($idEmpresa, ?$anio, $min)`: palabra → ítems, proveedores, líneas, 3 ejemplos,
    solo líneas que hoy van a General/sin cuenta (sin `item_compra`, sin regla activa que coincida,
    proveedor sin cuentas propias).
  - `evidenciaCuentas($idEmpresa, $palabras, $idCuentaGeneral)`: palabra → cuenta → líneas, por fuente
    (ítem configurado, proveedor, asiento de cuenta única). Una consulta con tres `UNION ALL`.
  - `agruparPorPalabra($idEmpresa, array $items)`: para el aviso; palabras de los ítems pendientes
    y el total de ítems de la empresa con cada una.
  - `reglaDePalabraUnica($idEmpresa, $palabra)`: para reutilizar en el reintento.
- **`ReglaPalabraClaveService`**:
  - `sugerencias($idEmpresa, $idUsuario, ?$anio)`: arma §13.1 y §13.2, quita las ocultas.
  - `ocultarSugerencia($idUsuario, $idEmpresa, $palabra)`.
  - `crearDesdeAviso($palabra, $idAsientoTipo, $idCuenta, $idEmpresa, $idUsuario)`: valida la cuenta
    (`cuentaCompatible`, nivel de movimiento) **antes** de crear; regla + cuenta en una transacción,
    con `pg_advisory_xact_lock('reglas_palabra:' || empresa)`; `log_sistema`
    *CREAR REGLA PALABRA CLAVE (aviso)*. Para eso `guardar()` deja de hacer commit propio de la cuenta
    aparte: la cuenta se graba dentro de la misma transacción (hoy, en la fase 1, se graba después y,
    si falla, se avisa).
- **`SincronizadorAsientosService`**: junto a las filas `clase = 'item'`, filas `clase = 'palabra'`
  (`palabra`, `id_regla` opcional, `items`, `items_empresa`) con la misma clave de concepto, el mismo
  tope por concepto (`MAX_ASIGNABLES_POR_CONCEPTO`) y el mismo `datosConcepto()`.
- **`AsientoProgramadoService::asignarCuentaDesdeAviso()`**: `clase = 'palabra'` → con `id_regla`,
  `guardarReglaDimension(palabra_clave)`; sin él, `ReglaPalabraClaveService::crearDesdeAviso()`.
- **Controller**: `sugerenciasPalabraClaveAjax` (`requireLeer`), `ocultarSugerenciaPalabraClaveAjax`
  (`requireLeer`, es una preferencia), y el aviso usa el `asignarCuentaAvisoAjax` existente
  (`requireCrear`).
- **JS**: `configuracion_contable_palabra_clave.js` (ventana de sugerencias y «Crear regla» que
  llama a `PCLAVE_abrir` con datos precargados); `asientos_pendientes.js`: vista
  `palabra` en `VISTAS`, `vistaDe()`, `etiquetaVista()` («Por palabra clave») y la ventanita de ítems.
- **Rendimiento**: sugerencias ≈ 350 ms en la empresa local (260 ms palabras + 85 ms evidencia); se
  calculan al abrir la ventana, no al cargar la pantalla. El contador del botón usa solo la
  consulta de palabras con `LIMIT`. En el aviso, las palabras salen solo de los ítems pendientes
  (decenas), así que no pesa.

**Construido (10-12-2026), diferencias con lo de arriba:**
- No hubo `agruparPorPalabra()` ni `crearDesdeAviso()`. Las filas «Por palabra clave» se arman en el
  **navegador** (`agregarFilasPalabra()` de `asientos_pendientes.js`) a partir de las filas de ítem
  acumuladas de todos los pasos: así la cobertura codiciosa ve todos los ítems a la vez. El servidor
  solo agrega a cada fila de ítem sus `palabras` (`PalabraClave::tokens()`, lista única de ignoradas en
  PHP) y la `regla` general que hoy lo toma (`ReglaPalabraClaveService::reglaGeneralDeItems()`). La vista
  se llama `palabra_clave` (así la abre por defecto `usoDimensiones` si la empresa usa esas reglas).
- El alcance en toda la empresa («la regla tomaría N ítems») se pide al abrir la ventanita, con el
  `vistaPreviaPalabraClaveAjax` de la fase 1.
- Alta desde el aviso: `AsientoProgramadoService::asignarPalabraDesdeAviso()` abre la transacción,
  `ReglaPalabraClaveService::reglaDePalabraEnTransaccion()` crea o reutiliza la regla (candado
  `reglas_palabra:` + empresa; nombre «Pollo», «Pollo 2»…) y el
  `guardarReglaDesdeAviso()` de siempre pone la cuenta. La cuenta se valida antes de crear nada.
- `guardar()` del modal **no** cambió (la cuenta opcional sigue grabándose después y se avisa si falla):
  `guardarReglaDimension()` abre su propia transacción y no se quiso tocar.
- Ocultas: preferencia `configuracion_contable_palabras` → `__palabras_ocultas__` (por usuario y empresa).
- Rendimiento medido: palabras frecuentes 150 ms y evidencia 350 ms (80 palabras) en la empresa local;
  la ventana completa ~0,5–1,2 s. Las sugerencias se limitan a las 80 palabras con más líneas.

## 16. Prueba y manual

- **Construido**: `tools/test_palabra_clave_fase2.php` (transacción revertida, TODO OK). El armado de
  filas del aviso se probó con node sobre `agregarFilasPalabra()` (no queda en el repositorio). Manual:
  `configuracion-contable.md` v1.49 y `asientos-contables.md` v1.59.
- Plan original — ampliar `tools/test_palabra_clave.php` (transacción revertida):
  - las ignoradas y las demasiado generales no salen; una palabra ya cubierta por una regla tampoco;
  - la evidencia: 80 % sí propone, 70 % no; la General nunca se propone; una cuenta de **otra
    empresa** no aparece aunque tenga los mismos ítems;
  - ocultar quita la sugerencia solo para ese usuario;
  - aviso: cobertura codiciosa (cada ítem en una sola fila), crear desde el aviso deja regla +
    cuenta (o nada si la cuenta no es compatible), el reintento no crea otra regla, la fila de
    regla existente completa su cuenta, y tras asignar el documento genera asiento.
- Manual `configuracion-contable.md` v1.49: sección *Sugerencias de palabras*; en la guía del
  aviso de asientos pendientes, la vista *Por palabra clave*. Etiquetas: sugerir palabra,
  palabras frecuentes, crear regla desde el aviso.

## 17. Decisiones (aprobadas el 10-12-2026: las tres propuestas)

1. **Ocultar sugerencias: por usuario o por empresa.** Propuesta: por usuario, en preferencias
   (sin SQL; normalmente configura una sola persona). Por empresa exige una tabla pequeña nueva.
2. **En el aviso, crear la regla al elegir la cuenta, sin confirmar.** Propuesta: sí, como el resto
   del aviso; la fila ya dice el alcance («12 ítems pendientes · 49 en la empresa»). Alternativa:
   un «¿Crear la regla Pollo?» antes de guardar.
3. **Usar los asientos ya contabilizados como evidencia** (§13.1, tercera fuente). Propuesta: sí; es
   historia de la propia empresa (fuente ya aprobada para el asistente). En la base local no aporta
   porque todo fue a la General, pero en empresas con proveedores configurados sí.

## 18. Proveedores de una regla y «Aplicar a compras ya contabilizadas» (construido 10-12-2026)

- **Lista de proveedores** (`proveedoresReglaPalabraClaveAjax` → `ReglaPalabraClaveService::proveedoresDeRegla()`
  → repositorio `proveedoresDeRegla()`): por proveedor, líneas que coinciden (mismas que la cobertura) y
  en cuántas se aplica; cada línea cae en un estado en el orden del asiento: cuentas propias del proveedor
  (solo regla general) → ítem exacto → otra regla le gana → se aplica. Botón **Proveedores** en la tabla y
  **Ver proveedores** en la ventana de editar (modal apilado a 5080).
- **Aplicar a compras ya contabilizadas** (`AplicarReglaPalabraClaveService`): vista previa que arma con
  `AsientoBuilderService` el asiento de cada compra/liquidación con asiento vivo y alguna línea de la regla,
  lo compara por cuenta con el actual y lista solo los que cambian. `aplicar()` recalcula los confirmados y
  llama a `procesarAsientoContablePorSincronizacion()` de Compras/Liquidaciones (actualiza el mismo asiento;
  cada documento en su transacción), relee y verifica. Un registro en `log_sistema` con cada documento.
- Se dejan fuera: sin asiento vivo, migrados (mapa de migración o asiento con otro `modulo_origen`),
  período cerrado, `editado_manual`, y el caso descubierto al probar: **asiento que no es el que encontraría
  `getAsientoPorOrigen()`** (otro ambiente que el actual de la empresa, o duplicados) — rehacerlo **crearía un
  asiento nuevo** en vez de corregir el existente.
- Tope 300 documentos por vez (se acota con el año). Prueba: secciones 6 y 7 de `tools/test_palabra_clave_fase2.php`.

## 19. Ítems sin regla (construido 17-12-2026)

Pedido del usuario: al crear una regla, ver qué descripciones todavía no toma ninguna regla para ir
armándola con sus palabras. Sin SQL nuevo.

- **Qué lista**: las descripciones (por ítem, no por palabra: incluye las que salen una sola vez) cuyas
  líneas hoy van a la General: sin `item_compra`, proveedor sin cuentas propias y sin regla activa que las
  tome. Es la misma condición que `palabrasFrecuentes()`, ahora en `ReglaPalabraClaveRepository::sqlCondSinRegla()`
  (la comparten). Con proveedor elegido: solo sus compras y **sin** descartar sus cuentas propias (una regla
  con proveedor les gana); el ítem exacto deja de frenar si ese proveedor tiene cuentas propias (igual que la
  vista previa). Al editar, la regla propia no cuenta como «otra regla».
- **Borrador**: con las palabras/excluir de la ventana, cada ítem trae `cubre` (líneas que tomaría) y
  «Ocultar los que ya toma esta regla» los saca de la página (filtro en el servidor, para que la paginación
  cuadre). Totales siempre sin el buscador: `total_items`, `total_lineas`, `cubiertos`.
- **Servidor**: `ReglaPalabraClaveRepository::itemsSinRegla()` (una consulta: totales + página en un
  `LATERAL`, 100 por página), `ReglaPalabraClaveService::itemsSinRegla()` (ignora palabras inválidas,
  valida el proveedor de la empresa, agrega `PalabraClave::tokens()` por ítem) y
  `itemsSinReglaPalabraClaveAjax` (`requireLeer`).
- **Pantalla**: pestaña *Ítems sin regla* junto a *Vista previa* (clic en palabra → Palabras, ⊘ → Excluir,
  + → la descripción como frase; se recarga con la vista previa) y botón *Ítems sin regla* en el acordeón
  (se eligen palabras y *Crear regla* abre la ventana ya llena).
- Medido en la base local (empresa 1, 2.474 ítems): ~45-80 ms. Prueba: sección 8 de `tools/test_palabra_clave_fase2.php`.
