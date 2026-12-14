# Red Contable CaMaGaRe — Diseño de la fase 2: Revisión contable y Cuentas para asientos

> Documento de diseño para revisión. **No es el manual del usuario** (irá en
> `docs/manual/` cuando exista) y no se publica en `/documentacion`.
> Fecha: 13-12-2026. Estado: **aprobado por el usuario (13-12-2026) con todas las recomendaciones de §12; en construcción**.
> Parte de la fase 1 ya construida: `docs/diseno/red-contadores-fase1.md`.

## 1. Objetivo

Sumar a la Red dos trabajos nuevos, pensados para los niveles **Contador** y **Auditor**:

1. **Revisión contable**: la empresa pide que revisen su contabilidad de un periodo. El
   miembro **solo lee** (balance, mayores, asientos, documentos sin asiento, hallazgos de
   Auditoría Contable) y entrega un **informe de observaciones**.
2. **Cuentas para asientos**: el miembro revisa los documentos que **no generaron asiento**
   porque les falta una cuenta y **propone** con qué cuenta contabilizarlos: una cuenta que la
   empresa **ya tiene**, o, si no existe, el **nombre de una cuenta sugerida**. Nada se aplica
   hasta que alguien autorizado lo **aprueba**. Al aprobarse, se guarda la regla y se generan
   los asientos pendientes.

## 2. Principio rector (pedido del usuario, 13-12-2026)

**Los miembros de la Red no entran al sistema ni ven nada del sistema.** Todo lo que necesitan
se les muestra **dentro de su propio módulo** (`/red-contadores/…`), armado para la Red:

- Pantallas propias de la Red (vistas en `app/views/red_contadores/…`), nunca las pantallas de
  Mayores, Balance, Configuración Contable o Auditoría Contable.
- Los datos salen de los **Services/Repositories que ya existen** (`MayoresService`,
  `BalanceComprobacionService`, `AuditoriaContableService`, `SincronizadorAsientosService`,
  `AsientoProgramadoService`, `PlanCuentaRepository`). Se reutiliza la lógica, no la pantalla.
- Siempre con el **seudónimo** de la empresa; sin navbar, menú, PDF, Excel, correo ni enlaces
  a módulos del sistema.
- Cada consulta pasa por un candado único: **acceso de lectura de la tarea** (§6), que
  confirma miembro asignado, tarea vigente, fecha de acceso y periodo.

> **Ingresos y Egresos quedan para después (decisión del usuario, 13-12-2026).** Además de usar
> el «modo tarea» (la pantalla real de Ingresos/Egresos, contra este principio), el miembro de la
> Red **no puede saber cómo se cobró o se pagó** cada documento (banco, forma de pago, a qué
> facturas aplica): eso solo lo sabe la empresa. Se dejan de ofrecer como trabajos de la Red; el
> código de la fase 1 se conserva para retomarlos cuando haya cómo darle esa información al
> miembro. Ver §12-1.

## 3. Alcance

**Entra**

1. Dos trabajos nuevos en `RedContadores::TRABAJOS`: `revision_contable` y `cuentas_asientos`,
   con nivel mínimo **Contador** (`NIVEL_MINIMO_TRABAJO`).
2. La empresa los activa en **Configurar la Red** (mismos términos, más un párrafo propio de
   cada trabajo) y los pide con un **periodo** (desde/hasta).
3. **Expediente de solo lectura** dentro del módulo de la Red: resumen, balance de comprobación,
   mayores, asientos, documentos sin asiento y hallazgos de Auditoría Contable del periodo.
4. **Observaciones** (revisión contable): el miembro las escribe y las entrega; se revisan una
   por una; al aprobarlas, CMG publica el **informe** a la empresa.
5. **Propuestas de cuenta** (cuentas para asientos): el miembro propone una cuenta de la empresa
   o sugiere el nombre de una nueva; se aprueban una por una; al aprobarse se guarda la regla y
   se generan los asientos pendientes.
6. Aprobación por la **Red**, por el **contador de la propia empresa** o por el **supervisor**.
7. Conteo para el pago: observaciones aprobadas y propuestas aprobadas por miembro.

**No entra**

- Que el miembro **corrija** asientos o documentos (solo observa o propone).
- Que el miembro **cree** cuentas en el plan de cuentas (solo sugiere el nombre).
- Que una propuesta **cambie** una cuenta que la empresa ya configuró (solo llena huecos).
- Liquidación de pagos (sigue pendiente, ver §12-5).

## 4. Actores y quién aprueba

| Actor | En Revisión contable | En Cuentas para asientos |
|---|---|---|
| **Miembro asignado** (contador o auditor) | Lee el expediente, escribe y entrega observaciones | Lee los pendientes, escribe y entrega propuestas |
| **Revisor de la Red** (otro miembro, ver regla abajo) | Aprueba, devuelve o descarta cada observación | Aprueba, devuelve o rechaza cada propuesta con cuenta existente |
| **Contador de la empresa** (usuario cuya cédula = `empresas.ruc_contador`) o admin nivel 2/3 de la empresa | Recibe el informe | Aprueba o rechaza propuestas, **incluidas las de cuenta nueva** (la crea él) |
| **Supervisor CMG** | Última palabra; publica el informe | Última palabra; puede aprobar todo, incluso crear la cuenta sugerida |

**Regla de quién revisa** (pedido del usuario: «el auditor u otro contador o el contador de la
misma empresa»):

- Nunca quien hizo el trabajo.
- El revisor de la Red debe ser **Contador o Auditor**. Para este trabajo se permite el **mismo
  nivel** (otro contador revisa a un contador), a diferencia de la fase 1, donde revisa siempre un
  nivel más alto. El trabajo de un **auditor** lo revisa otro auditor o el supervisor.
- Una **cuenta nueva** solo la aprueban el **contador o admin de la empresa** o el **supervisor**,
  porque cambia el plan de cuentas de la empresa (recomendación, §12-3).

## 5. Flujo

### 5.1 Revisión contable

1. La empresa pide «Revisión contable» del periodo (p. ej. 01-11-2026 a 30-11-2026), con
   indicaciones y adjuntos.
2. El supervisor asigna miembro (nivel Contador o más), revisor y fecha de acceso; puede fijar
   el valor acordado (§12-5).
3. El miembro abre **Trabajar** en su panel y ve el **expediente** (§7): todo de solo lectura.
4. Desde cualquier fila (una cuenta del balance, una línea de mayor, un asiento, un documento
   sin asiento, un hallazgo) pulsa **Observar** y escribe:
   tipo (*Error*, *Riesgo*, *Mejora*), importancia (*Alta*, *Media*, *Baja*), qué encontró y
   qué recomienda. La observación queda enlazada a lo que la originó.
5. Escribe una **conclusión general** y pulsa **Entregar a revisión**.
6. El revisor aprueba, devuelve (con motivo) o descarta cada observación. Devueltas → vuelve al
   miembro, que corrige y entrega otra vez (igual que la fase 1).
7. Con todo decidido, el supervisor ve el **informe** armado (conclusión + observaciones
   aprobadas) y pulsa **Publicar a la empresa**. La empresa lo ve en su módulo Red Contable y
   puede descargarlo en PDF. El miembro **no** descarga nada.

### 5.2 Cuentas para asientos

1. La empresa pide «Cuentas para asientos» del periodo. Alternativa útil: el supervisor puede
   sugerírselo a la empresa cuando su contabilidad tiene documentos sin asiento.
2. Asignación igual que en 5.1.
3. El miembro ve **Pendientes de asiento**: los documentos del periodo sin asiento, **agrupados
   por lo que les falta** (§8). Ejemplo: «Cuenta por cobrar — producto SERVICIO GO WOMAN (sin
   categoría) — 7 facturas».
4. En cada grupo elige:
   - **Usar una cuenta de la empresa**: buscador solo sobre el plan de cuentas de esa empresa,
     solo cuentas de movimiento y activas; y **a qué nivel** aplicarla, entre los que el sistema
     ofrece para ese hueco (producto, categoría, marca, cliente/proveedor, tipo de producción,
     concepto o general). El sistema muestra el **impacto**: cuántos documentos pendientes
     resuelve y que también regirá para los documentos futuros de ese nivel.
   - **Sugerir una cuenta nueva**: nombre propuesto y cuenta madre sugerida (del plan de la
     empresa). Opcional: el código, si lo sabe.
   - Una **justificación** (obligatoria, la lee quien aprueba).
5. **Entregar a revisión**. Las propuestas pasan al revisor de la Red y, en paralelo, aparecen
   en el módulo Red Contable de la empresa, pestaña **Propuestas de cuenta**, para su contador.
6. Al **aprobar** (ver §9): se crea la cuenta si era nueva, se guarda la regla en Configuración
   Contable y se generan los asientos de los documentos pendientes afectados. El resultado se
   guarda en la propuesta (cuántos se generaron, cuáles no y por qué).
7. Rechazada → queda cerrada con su motivo. Devuelta → el miembro la corrige.

## 6. Acceso de lectura de la tarea

Pieza común nueva: `App\Services\modulos\RedLecturaService` (o similar), única puerta del
miembro a los datos de la empresa:

- Recibe `id_tarea` y el usuario en sesión; valida que sea el **miembro asignado o el revisor**,
  que la tarea esté abierta, dentro de `acceso_hasta`, y que el trabajo sea de solo lectura.
- Devuelve `id_empresa` y el **periodo de la tarea**; toda consulta se acota a ese periodo (el
  miembro no puede pedir otros meses cambiando la URL).
- Llama a los Services existentes **con el ambiente de producción** (`AmbienteReporte`), como
  todo reporte.
- No usa `empresa_asignada` ni el «modo tarea» (`RedTarea` en sesión): el miembro sigue en su
  panel, nunca «entra» a la empresa.
- Registra cada consulta en `log_sistema` (qué vio y cuándo), para la auditoría de la Red.

## 7. Expediente de solo lectura (lo que ve el miembro)

Pestañas dentro de la tarea, en `/red-contadores/expediente?id=N`:

| Pestaña | Fuente | Contenido |
|---|---|---|
| **Resumen** | Varias | Totales del periodo: asientos, documentos sin asiento, hallazgos por tipo, asientos descuadrados |
| **Balance** | `BalanceComprobacionService` | Balance de comprobación del periodo; clic en una cuenta abre su mayor |
| **Mayores** | `MayoresService` | Movimientos por cuenta con saldo; clic en una línea abre el asiento |
| **Asientos** | `AsientoContableRepository` | Asiento con sus líneas, solo lectura, con el documento de origen resumido |
| **Sin asiento** | `SincronizadorAsientosService` + diagnóstico §8 | Documentos del periodo sin asiento y qué les falta |
| **Hallazgos** | `AuditoriaContableService` | Incidencias del periodo (faltante, duplicado, descuadrado, monto no coincide…), **foto** tomada al asignar |

Notas:

- Los nombres de **clientes, proveedores y productos** sí se ven: sin ellos no se puede revisar.
  Los cubre el acuerdo de confidencialidad. El **nombre y RUC de la empresa**, no.
- Los **hallazgos** se toman como foto al asignar la tarea (corrida de Auditoría Contable acotada
  al periodo) para que todos revisen lo mismo; el supervisor puede **actualizar la foto**.
- Para Cuentas para asientos se muestran solo **Resumen**, **Sin asiento** y **Mayores** (para
  ver cómo se contabilizaron casos parecidos).

## 8. Diagnóstico estructurado de lo que falta (pieza técnica clave)

Hoy, cuando un documento no puede generar su asiento, `AsientoBuilderService` **lanza un texto**
(«Faltan cuentas por configurar: «Cuenta por cobrar» para PRODUCTO X…») y
`SincronizadorAsientosService` lo resume en `getAcciones()`. Para proponer cuentas hace falta el
**mismo cálculo, pero en datos**:

- Nuevo modo «diagnóstico» del builder: arma la distribución del documento **sin guardar ni
  lanzar excepción** y devuelve una lista de huecos:
  `{tipo_asiento, id_asiento_tipo, concepto, codigo_tarifa_iva?, niveles_posibles:[{tipo_referencia, id_referencia|referencia_texto, etiqueta}], motivo}`.
  Ejemplos de `niveles_posibles`: producto 512 / categoría 74 / tipo de producción Servicio /
  General; o proveedor 88 / ítem «ARRIENDO LOCAL» / General.
- Debe salir de los **mismos** métodos que deciden el asiento (`repartirVentasCascada`,
  `repartirComprasPorItem`, `motivoLineasSinCuenta`, `getConceptosFaltantesEntidad`…), no de una
  copia: si el diagnóstico y el asiento difieren, la propuesta aprobada no resolvería nada.
- Cuando el motivo es de **clasificación** («el producto no tiene categoría»), no se ofrece
  cuenta: se informa, y el miembro puede proponer el nivel General o el de tipo de producción.
- Los huecos se **agrupan** (mismo concepto + mismo nivel posible) para que una propuesta
  resuelva muchos documentos a la vez.
- Prueba obligatoria: para N documentos reales sin asiento, aplicar en una transacción revertida
  la cuenta propuesta en el nivel elegido y comprobar que el asiento **sí** se genera y cuadra.

## 9. Aprobar una propuesta: qué hace el sistema

En una transacción (§8 de CLAUDE.md), con candado por empresa + concepto + nivel
(`pg_advisory_xact_lock(hashtext('red_cuenta:'||empresa||':'||tipo||':'||ref))`):

1. Revalida: la tarea sigue abierta; la cuenta es de la empresa, de movimiento y activa; **el
   hueco sigue existiendo** (nadie configuró esa cuenta mientras tanto). Si ya no existe, la
   propuesta queda «Ya resuelta» y no se guarda nada.
2. Si es **cuenta nueva**: el aprobador confirma o corrige nombre, código y cuenta madre, y se
   crea con `PlanCuentaService::crear()` (con su auditoría).
3. Guarda la regla con `AsientoProgramadoService::guardarReglaDimension()` (o el guardado de
   regla General que corresponda): **solo llena el hueco**, nunca reemplaza una cuenta ya puesta.
4. Marca la propuesta aprobada con `id_regla`, `id_cuenta` y quién aprobó (Red, empresa o CMG).
5. `log_sistema` en la propuesta y en la regla.
6. **Después del COMMIT**: genera los asientos de los documentos pendientes afectados, uno por
   uno, con `procesarAsientoContablePorSincronizacion()` (como Auditoría Contable). Respeta
   periodos cerrados (los omite y lo dice). Guarda en la propuesta: generados / omitidos /
   todavía con otro hueco.

La empresa ve en su Configuración Contable la regla nueva como cualquier otra; en el Historial de
la regla se ve que vino de la Red (propuesta N).

## 10. Modelo de datos (esbozo)

```sql
-- Periodo de la tarea (trabajos de solo lectura) y valor acordado
ALTER TABLE red_tareas ADD COLUMN IF NOT EXISTS periodo_desde DATE NULL;
ALTER TABLE red_tareas ADD COLUMN IF NOT EXISTS periodo_hasta DATE NULL;
ALTER TABLE red_tareas ADD COLUMN IF NOT EXISTS conclusion    TEXT NULL;   -- revisión contable
ALTER TABLE red_tareas ADD COLUMN IF NOT EXISTS informe_publicado_at TIMESTAMP NULL;
ALTER TABLE red_tareas ADD COLUMN IF NOT EXISTS informe_publicado_by INT NULL;

CREATE TABLE IF NOT EXISTS red_observaciones (
    id SERIAL PRIMARY KEY,
    id_tarea INT NOT NULL REFERENCES red_tareas (id),
    id_empresa INT NOT NULL,
    tipo VARCHAR(10) NOT NULL,            -- error | riesgo | mejora
    importancia VARCHAR(5) NOT NULL,      -- alta | media | baja
    ref_tipo VARCHAR(20) NOT NULL,        -- cuenta | asiento | documento | hallazgo | general
    ref_id BIGINT NULL, ref_origen VARCHAR(50) NULL, ref_etiqueta VARCHAR(200) NULL,
    hallazgo TEXT NOT NULL, recomendacion TEXT NULL,
    estado VARCHAR(12) NOT NULL DEFAULT 'pendiente', -- pendiente | aprobada | devuelta | descartada
    observacion_revisor TEXT NULL, decidido_por INT NULL, decidido_at TIMESTAMP NULL,
    -- auditoría §5
    created_at, updated_at, created_by, updated_by, eliminado, deleted_at, deleted_by
);

CREATE TABLE IF NOT EXISTS red_propuestas_cuenta (
    id SERIAL PRIMARY KEY,
    id_tarea INT NOT NULL REFERENCES red_tareas (id),
    id_empresa INT NOT NULL,
    tipo_asiento VARCHAR(50) NOT NULL, id_asiento_tipo INT NULL, concepto VARCHAR(100) NOT NULL,
    codigo_tarifa_iva VARCHAR(5) NULL,
    tipo_referencia VARCHAR(30) NOT NULL, id_referencia INT NULL, referencia_texto VARCHAR(300) NULL,
    documentos JSONB NOT NULL DEFAULT '[]'::jsonb,   -- [{origen,id}] al proponer (impacto)
    id_cuenta INT NULL,                              -- cuenta existente propuesta
    cuenta_nueva_nombre VARCHAR(200) NULL, cuenta_nueva_codigo VARCHAR(50) NULL,
    cuenta_nueva_madre INT NULL,
    justificacion TEXT NOT NULL,
    estado VARCHAR(12) NOT NULL DEFAULT 'pendiente', -- pendiente | aprobada | devuelta | rechazada | resuelta
    aprobado_como VARCHAR(12) NULL,                  -- red | empresa | supervisor
    observacion_revisor TEXT NULL, decidido_por INT NULL, decidido_at TIMESTAMP NULL,
    id_cuenta_creada INT NULL, id_regla INT NULL,
    resultado JSONB NULL,                            -- {generados, omitidos, pendientes, errores[]}
    created_at, updated_at, created_by, updated_by, eliminado, deleted_at, deleted_by
);
```

`red_tareas_items` (fase 1) no se usa para estos trabajos: allí cada fila es un documento
registrado; aquí lo que se revisa son observaciones y propuestas, con sus propias tablas.

## 11. Pantallas y rutas

| Ruta | Quién | Qué |
|---|---|---|
| `/red-contadores/expediente?id=N` | Miembro y revisor | Expediente de solo lectura (§7) |
| `/red-contadores/observaciones?id=N` | Miembro | Escribir, editar y entregar observaciones |
| `/red-contadores/propuestas?id=N` | Miembro | Pendientes agrupados, proponer y entregar |
| `/red-contadores/revisar?id=N` | Revisor de la Red | Ya existe: se amplía para observaciones y propuestas |
| `modulos/red-contadores-empresa` | Empresa | Pestañas nuevas **Informes** y **Propuestas de cuenta** (aprobar/rechazar, crear la cuenta nueva) |
| `modulos/red-contadores-supervision/revisar` | Supervisor | Ya existe: se amplía; **Publicar informe** y **Actualizar hallazgos** |

Todas las del miembro son de la Red (layout del panel, sin navbar del sistema). Ninguna enlaza a
módulos del sistema.

## 12. Decisiones pendientes (con recomendación)

1. **Ingresos y Egresos de la fase 1** — **RESUELTA (13-12-2026): quedan para después.** El
   miembro no puede saber cómo se cobraron o pagaron los documentos, y además trabajaba dentro
   de la pantalla real del sistema. Se dejan de ofrecer (la empresa no los puede activar ni
   pedir); las tareas ya abiertas, si las hubiera, terminan normalmente. El código y las tablas
   de la fase 1 se conservan. Consecuencias:
   - Los únicos trabajos de la Red pasan a ser **Revisión contable** y **Cuentas para asientos**,
     ambos de nivel mínimo **Contador**: el nivel **Auxiliar contable** se queda sin trabajo
     propio. Opciones: dejar de aceptar auxiliares por ahora, o mantenerlos en espera.
   - La página web `/red-contable`, el carrusel y los textos de Instagram/LinkedIn dicen
     «registrar cobros y pagos»: hay que cambiarlos por revisión contable y asignación de
     cuentas antes de publicarlos.
   - Manuales de la Red (guía, empresa, supervisión) a actualizar en el mismo cambio.
2. **Revisión contable: solo observar**. Recomendado: **sí, solo observa**; las correcciones
   salen como tareas aparte (Cuentas para asientos, Ingresos, Egresos) o las hace la empresa.
3. **Cuenta nueva**: ¿la puede aprobar un revisor de la Red, o solo el contador/admin de la
   empresa y el supervisor? Recomendado: **solo empresa y supervisor**, porque cambia su plan de
   cuentas. Las propuestas con cuenta existente las aprueba cualquiera de los tres.
4. **Mismo nivel revisa**: ¿un contador puede aprobar la propuesta de otro contador? Tu mensaje
   lo pide; recomendado: **sí, en estos dos trabajos**, y en Ingresos/Egresos sigue «un nivel más
   alto».
5. **Pago**: Revisión contable no se puede pagar por transacción. Recomendado: **valor fijo por
   tarea** que el supervisor anota al asignar (columna `valor_acordado`), y en Cuentas para
   asientos, **por propuesta aprobada**. La liquidación sigue siendo otra fase.
6. **Cobro a la empresa**: fuera del sistema por ahora (lo acuerda CMG con la empresa).
7. **Solo este documento** (asiento a mano para un caso suelto) en lugar de una regla: recomendado
   **no** en esta fase; una regla bien puesta resuelve el documento y los futuros, y un asiento a
   mano por la Red sería una corrección (fuera del principio de solo proponer).

## 13. Orden de construcción

> **Avance (13-12-2026):** fase 2 completa (pasos 0 a 8) y probados en local (sin commit). El paso 3
> dejó `RedLecturaRepository` + `RedLecturaService` y la página `/red-contadores/expediente` con
> Resumen, Balance, Mayores y Asientos; se registran la apertura y cada mayor/asiento consultado
> (no cada pestaña, para no llenar el historial de la solicitud). El SQL está en
> `database/2026-12-13_red_contable_fase2.sql`. Pendiente: la web y el carrusel todavía dicen
> «registrar cobros y pagos» (el usuario decidió dejarlo así por ahora).
>
> **Paso 4, cómo quedó:** en vez de reescribir el builder para un «modo diagnóstico», se **ensaya la
> generación real**: `SincronizadorAsientosService::ensayarEnRango()` corre, documento por documento
> del periodo, el mismo `procesarAsientoContablePorSincronizacion()` de la sincronización, cada uno
> en su SAVEPOINT que se deshace, y toma el motivo y las filas «asignables» que ya arma
> `registrarAsignables()` (concepto × proveedor/cliente/ítem/producto/categoría/marca/forma/concepto).
> Corre sobre `App\core\ConexionEnsayo` (conexión aparte dentro de una transacción que siempre se
> revierte; `Database::reemplazarConexion()`), con `lock_timeout` 3 s y tope de 300 documentos /
> 25 s. Es pesado, así que lo dispara el supervisor (**Diagnosticar**, y solo al asignar) y se
> guarda como foto en `red_tareas.diagnostico` (JSONB, armada por `RedContadores::fotoDiagnostico`);
> el miembro la lee en la pestaña **Sin asiento** y nunca dispara el ensayo. Prueba obligatoria del
> §8 hecha en `tools/test_red_contable.php` §10 (aplicar la cuenta propuesta en una transacción que
> se revierte → el ensayo dice que se genera y el asiento real cuadra). Las filas guardan en `ref`
> lo necesario para el paso 5 (propuestas).
>
> **Paso 5, cómo quedó:** `RedPropuestaService` (+ `RedPropuestaRules`, `RedPropuestaRepository`).
> El miembro propone desde la fila de la foto (botón **Proponer** en *Sin asiento*): la propuesta se
> arma desde la `ref` guardada en la foto (nunca desde ids que mande el navegador). Una propuesta viva
> por hueco. **Entregar** exige al menos una pendiente y ninguna devuelta. Deciden: revisor de la Red
> (solo cuenta existente), empresa (nivel 2/3 o su contador registrado, en la pestaña **Propuestas de
> cuenta** de la solicitud) y supervisor (todas, en la ficha). Aprobar = una transacción con orden de
> candados tarea → propuesta → hueco: crea la cuenta (`PlanCuentaService::crearMovimientoEnTransaccion`,
> candado de la madre, siguiente código con `siguienteCodigoHijo()` que ahora comparte el Plan de
> Cuentas) y llama `AsientoProgramadoService::asignarCuentaDesdeAviso()`, que ya no abre su propia
> transacción si el llamador tiene una. Si el hueco ya tenía otra cuenta, `ROLLBACK TO SAVEPOINT` y la
> propuesta queda **resuelta** (no se crea la cuenta ni se pisa nada). Después del COMMIT:
> `SincronizadorAsientosService::generarEnRango()` genera de verdad los asientos del periodo
> (resultado guardado en la propuesta) y se renueva la foto. Cierre de la tarea igual que la fase 1.
> Componente JS común para empresa y supervisor: `public/js/modulos/red_propuestas_decidir.js`.
> Probado en `tools/test_red_contable.php` §11.
>
> **Paso 6, cómo quedó:** hallazgos = foto JSON en `red_tareas.hallazgos` (+ `hallazgos_at/by`,
> columnas nuevas en el mismo SQL), tomada con `AuditoriaContableRepository::detectarTodos()` (solo
> lectura, no graba incidencias) por `RedSupervisionService::actualizarHallazgos()`; se toma sola al
> asignar y el supervisor la renueva con **Actualizar hallazgos** (tope 400 filas,
> `RedContadores::fotoHallazgos`). Observaciones: `RedObservacionService` (+ Rules, Repository) con
> referencia validada en el servidor (cuenta del plan, asiento del periodo en producción, n.º de
> hallazgo de la foto, o general) y etiqueta armada por el servidor. Conclusión obligatoria (≥30)
> para entregar; el revisor de la Red o el supervisor aprueban/devuelven/descartan; cierre igual que
> la fase 1, más **Terminar la revisión** cuando no hay observaciones. El supervisor publica el
> informe (solo con la tarea aprobada, una vez) y deja un mensaje a la empresa; la empresa ve la
> pestaña **Informe** y su PDF (`RedContadoresEmpresaController::informePdf`, Html2Pdf vertical).
> El miembro revisa y observa desde el expediente (pestañas Observaciones y Hallazgos, botón Observar
> en Balance y en el asiento); el panel ya no muestra «Revisar» en los trabajos de la fase 2.
> Probado en `tools/test_red_contable.php` §12.
>
> **Paso 7, cómo quedó:** columna nueva `red_tareas.aprobada_at` (en el mismo SQL, con relleno de
> las ya terminadas), la pone `RedRevisionRepository::cambiarEstadoTarea()` al pasar a *aprobada*.
> `RedPagoRepository` / `RedPagoService` cuentan por miembro y periodo: trabajos terminados y su
> `valor_acordado` (por `aprobada_at`), trabajos revisados, propuestas aprobadas (no las
> «resueltas»), observaciones aprobadas y transacciones de la fase 1 (por la fecha de decisión).
> Pantalla `modulos/red-contadores-supervision/pagos` (listado con periodo, buscador, orden,
> columnas, Excel/PDF y detalle por trabajo) y bloque «Lo aprobado de tu trabajo» en el panel del
> miembro (mes y total). La liquidación sigue fuera. Probado en `tools/test_red_contable.php` §13.
> 
> **Paso 8, cómo quedó:** manuales al día (guía de la Red v2.3, supervisión v2.0, empresa v1.6,
> Configuración Contable v1.54 con «Cuentas que propone la Red Contable», Auditoría Contable v1.5)
> y prueba permanente `tools/test_red_contable.php` con las secciones 7 a 13 de la fase 2. Queda
> pendiente fuera del código: aplicar el SQL en producción, la revisión legal de los textos y
> actualizar la web y el carrusel («registrar cobros y pagos»).

0. **Retirar Ingresos y Egresos de la oferta** (§12-1): la empresa ya no los ve en Configurar la
   Red ni en Nueva solicitud; textos de la web, el carrusel y los manuales al día.
1. **SQL** (`database/2026-12-xx_red_contable_fase2.sql`): columnas de `red_tareas`, tablas
   nuevas, trabajos nuevos aceptados en `empresas_red.trabajos`. Listo para pgAdmin.
2. **Trabajos y periodo**: catálogos en `RedContadores`, empresa los activa y los pide con
   periodo; supervisor asigna con las reglas de §4.
3. **Acceso de lectura** (§6) + **expediente** (§7) con Balance, Mayores, Asientos y Resumen.
4. **Diagnóstico estructurado** (§8) en `AsientoBuilderService` + pestaña **Sin asiento**, con su
   prueba contra documentos reales.
5. **Propuestas de cuenta**: proponer, entregar, revisar (Red), aprobar desde la empresa y el
   supervisor, aplicar la regla y generar los asientos (§9).
6. **Observaciones e informe**: escribir, entregar, revisar, publicar, PDF del informe para la
   empresa. Pestaña **Hallazgos** con la foto de Auditoría Contable.
7. **Conteo para el pago** en la supervisión (observaciones y propuestas aprobadas, valor fijo).
8. **Manuales** (guía de la Red, supervisión, empresa, Configuración Contable) y prueba
   permanente `tools/test_red_contable.php` ampliada.

## 14. Riesgos

- **Una regla afecta más que el periodo**: rige también para documentos futuros. Por eso se
  muestra el impacto al proponer y al aprobar, y solo se llenan huecos.
- **Diagnóstico distinto del asiento real**: mitigado usando los mismos métodos del builder y
  con la prueba de §8.
- **Volumen**: generar cientos de asientos al aprobar puede tardar; si una propuesta afecta más
  de ~200 documentos, se procesa por lotes con barra de avance, como la regeneración de Auditoría
  Contable.
- **Confidencialidad**: el expediente muestra toda la contabilidad del periodo. Se limita al
  periodo, se registra cada consulta y lo cubre el acuerdo; la empresa decide si activa estos
  trabajos.
