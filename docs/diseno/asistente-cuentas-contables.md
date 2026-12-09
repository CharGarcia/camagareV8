# Asistente de cuentas contables — Diseño

> Documento de diseño para revisión. **No es el manual del usuario** (ese se actualiza en
> `docs/manual/modulos/configuracion-contable.md` cuando se construya) y no se publica en
> `/documentacion`. Fecha: 09-12-2026. Estado: **pendiente de revisión antes de construir**.

## 1. Objetivo

Configurar las cuentas de muchos proveedores e ítems de compra **de una sola vez**, en lugar de
uno por uno. El sistema propone la cuenta de cada proveedor o ítem sin cuentas propias, explica
por qué, y se aplican en bloque.

## 2. Decisiones tomadas (09-12-2026)

| # | Tema | Decisión |
|---|------|----------|
| 1 | Datos de otras empresas | **No se usan.** El sistema no sugiere cuentas a partir de la configuración ni de los asientos de otras empresas, ni siquiera de forma anónima o agregada. Cada sugerencia sale **solo de los datos de la empresa actual**. (Se descartó la tabla global de patrones y el cambio de los documentos legales.) |
| 2 | Códigos Supercías / casillero SRI | No se usan para clasificar cuentas: no todas las empresas presentan balances a Supercías ni llenan esos códigos. |
| 3 | Ítem antes que proveedor | Si lo que decide la cuenta es el **ítem**, se propone la **regla por ítem** (sirve con cualquier proveedor); si es el proveedor, la regla por proveedor. |
| 4 | Nada automático | El usuario confirma antes de aplicar. Todo en una transacción, con `log_sistema`. |

## 3. Fuentes de las sugerencias (solo la empresa actual)

Por orden de confianza.

| # | Fuente | De dónde sale |
|---|--------|---------------|
| A | **Su propia historia** | Asientos ya contabilizados o migrados de las compras del proveedor (`compras_cabecera.id_asiento_contable` → `asientos_contables_detalle`, líneas al debe de costo, gasto o inventario): la cuenta que más usó y en cuántas compras. |
| B | **Proveedor configurado que compra lo mismo** | La sugerencia que ya existe (ítems en común con un proveedor que ya tiene cuentas, con sus cuentas a la vista). |
| C | **Ítem ya configurado** | Si el proveedor compra ítems que ya tienen regla por ítem, la cuenta de esos ítems. |
| D | **Nombre del ítem ↔ nombre de la cuenta** | Parecido entre la descripción del ítem o el nombre del proveedor y los nombres de las cuentas de costo/gasto **del plan de la empresa** («EXTRA» / «DIESEL» → «Combustibles»; «… SEGUROS S.A.» → «Seguros»), con `pg_trgm` + `unaccent` y una lista de sinónimos propia del sistema. Confianza menor. |

Si varias fuentes no coinciden, gana la de mayor confianza y las demás quedan como alternativas
en la misma fila.

## 4. Confianza

- **Alta**: fuente A con una cuenta en ≥ 80 % de sus compras (mínimo 3 compras); o fuente C con
  todos sus ítems en la misma cuenta.
- **Media**: fuente A por debajo de ese umbral; fuente B; fuente D con parecido alto.
- Lo demás no se muestra.

## 5. Pantalla: Asistente de cuentas

Botón **Asistente de cuentas** en *Adquisiciones de Compras → Reglas por Proveedores* (junto a
**Sugerencias**, que pasa a ser la fuente B). Ventana grande con dos pestañas:

- **Proveedores** sin cuentas propias e **Ítems de compra** sin cuenta.
- Una fila por entidad: nombre, cuenta sugerida, **confianza** (Alta / Media) y **porqué**:
  - A: «Sus 12 compras anteriores se contabilizaron en esta cuenta (10 de 12)».
  - B: ítems en común y cuentas del proveedor de origen (lo que ya muestra hoy).
  - C: «Sus ítems EXTRA y DIESEL ya están en esta cuenta».
  - D: «El nombre del ítem se parece a esta cuenta».
- La cuenta sugerida se puede cambiar en la misma fila (buscador de cuentas habitual).
- Casillas para elegir; filtros por confianza y fuente; **Agrupar por cuenta**
  («32 proveedores → Combustibles»).
- **Aplicar seleccionadas**: resumen («Se asignarán cuentas a M proveedores / ítems») y
  confirmación.
- **Descartar**: oculta la sugerencia para esta empresa.
- **Asignación masiva manual**: en la tabla de Reglas por Proveedores, marcar varios y ponerles
  la misma cuenta.

## 6. Datos nuevos (SQL)

| Tabla | Tipo | Para qué |
|-------|------|----------|
| `sugerencias_cuentas_descartadas` | Operativa (`id_empresa` + auditoría + `eliminado`) | Sugerencias que la empresa descartó: `tipo_clave` (`proveedor` / `item`), `clave`, `id_cuenta` |

El SQL va primero en producción.

## 7. Reglas técnicas

- **Capas**: acciones en `ConfiguracionContableController` → `AsistenteCuentasService` →
  `AsistenteCuentasRules` → `AsientoProgramadoRepository` / repositorio nuevo de lectura.
- **Multiempresa**: toda consulta filtra por `id_empresa` y `eliminado = false`.
- **Una transacción por «Aplicar»**: crear reglas + `log_sistema`. Si falla una, no queda ninguna.
- **Concurrencia**: el candado de reglas por proveedor que ya existe (`lockReglasProveedor`) y uno
  equivalente para ítems.
- **Doble clic / reintento**: `GuardadoUnicoService` con `token_guardado` en «Aplicar».
- **Permisos**: crear en Configuración Contable.
- Solo se llenan proveedores e ítems **sin** cuentas propias; nunca se cambia una cuenta ya puesta.

## 8. Etapas de construcción

1. **Asistente con fuentes A, B y C** + aplicar en bloque + descartes.
2. **Fuente D** (parecido de nombres y sinónimos) y asignación masiva manual en la tabla.
3. **Manual**: `docs/manual/modulos/configuracion-contable.md` (sección del asistente, versión e
   historial) en cada etapa.

Prueba de punta a punta en `tools/test_asistente_cuentas.php` (transacción revertida, como
`tools/test_red_contable.php`).

## 9. Pendientes

- Lista inicial de sinónimos para la fuente D.
- Si se agrega más adelante la opción de **crear una cuenta que falte** a partir del **plan modelo
  propio del sistema** (`PlanCuentaService`, no de otras empresas). No está en este diseño.
