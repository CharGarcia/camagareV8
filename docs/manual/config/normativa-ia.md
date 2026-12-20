---
titulo: Normativa para la IA
resumen: Biblioteca de normas (NIIF, NIC, LORTI, resoluciones de SRI y Supercías) que cita el Asistente IA de Estados Financieros al proponer asientos de ajuste.
categoria: Configuración
ruta_modulo: config/normativa-ia
tipo: modulo
visibilidad: superadmin
etiquetas: normativa, normas, biblioteca, niif, niif para las pymes, nic, nic 8, nic 7, nic 12, sección 10, lorti, reglamento lorti, ley de régimen tributario, resoluciones sri, superintendencia de compañías, supercías, ley de compañías, citas, fundamento legal, base legal, asistente ia, inteligencia artificial, ajustes, estados financieros
version: 1.0
orden: 0
estado: activo
---

Biblioteca única para todo el sistema con los textos de las normas que el **Asistente IA** de
Estados Financieros puede citar. La IA nunca cita normas «de memoria»: solo lo que encuentra aquí y
que rige a la fecha del asiento que propone. Solo la administra el superadministrador (nivel 3).

## Qué es y para qué sirve

Cuando el asistente propone un asiento de ajuste, busca en esta biblioteca la norma que lo respalda
y la cita en la tarjeta de la propuesta (fuente, artículo o sección, vigencia y un extracto). Si no
encuentra respaldo, la propuesta sale en **amarillo** con la marca «sin cita normativa».

- Es **global**: un documento cargado sirve a todas las empresas.
- Los documentos **NIIF** se usan según el **marco contable** de cada empresa (NIIF para las PYMES o
  NIIF completas, en Estados Financieros → Datos societarios). Si la empresa no tiene marco elegido,
  se usan todos.
- Los documentos **tributarios**, **societarios** y **otros** se usan siempre.

## Requisitos previos

- Haber aplicado en la base el SQL `database/2026-12-19_asistente_ajustes_eeff_fase3.sql` (crea la
  biblioteca y la tarjeta en Configuración).
- Tener los textos de las normas: un PDF con texto (no escaneado) o el texto copiado.

## Cómo se usa

1. Entre a **Configuración → Normativa para la IA → Administrar**.
2. Pulse **Nuevo documento** y complete título, fuente, marco y desde cuándo rige (y hasta cuándo,
   si ya fue reemplazado).
3. Suba el **PDF** o **pegue el texto** y pulse **Cargar**. El sistema divide el texto en fragmentos
   y detecta en cada uno el artículo, la sección, la NIC/NIIF o el párrafo al que pertenece.
4. Revise la **vista previa** (botón del ojo): cada fragmento debe mostrar su referencia. Si sale
   «sin referencia detectada», la IA citará la página.
5. Use **Probar la búsqueda** para ver qué encontraría la IA con unas palabras, a una fecha y para un
   marco contable.

Primera carga recomendada: NIIF para las PYMES (secciones 2, 3, 4, 5, 6, 7, 10 y 29), NIC 1, 7, 8 y
12 (para empresas con NIIF completas), la LORTI y su Reglamento (deducibilidad, conciliación
tributaria, participación de trabajadores) y las resoluciones del SRI y de la Superintendencia de
Compañías sobre presentación y declaraciones sustitutivas.

## Campos

| Campo | Qué poner |
|---|---|
| Título | Nombre del documento, p. ej. «NIIF para las PYMES — Sección 10». |
| Versión | Edición o última reforma (p. ej. «2015», «reforma 2024»). |
| Fuente | Cómo se cita: «NIIF para las PYMES», «LORTI», «Resolución SRI», etc. |
| Marco | NIIF para las PYMES, NIIF completas / NIC, Tributario, Societario u Otro. |
| Rige desde / hasta | Vigencia. Fuera de ese rango la IA no lo cita. Vacío «hasta» = vigente. |
| Archivo PDF | Con texto seleccionable, hasta 25 MB. Se guarda como respaldo en el servidor. |
| Texto | Si no hay PDF (o es escaneado), el texto pegado, mínimo 200 caracteres. |

## Dar de baja, reactivar y eliminar

- **Dar de baja**: la IA deja de citarlo. Las propuestas que ya lo citaron conservan la cita.
- **Reactivar**: vuelve a citarse.
- **Eliminar**: lo quita de la biblioteca (eliminación lógica). Si la norma solo dejó de regir, es
  mejor poner la fecha «hasta» o darla de baja.

Cada carga, baja, reactivación y eliminación queda en el Log del sistema.

## Permisos

Solo el superadministrador (nivel 3). Los usuarios de las empresas no ven esta pantalla; ven las
citas dentro de las tarjetas de propuesta del Asistente IA.

## Errores frecuentes

- **«El PDF no tiene texto que extraer»**: es un PDF escaneado (imagen). Copie el texto desde otra
  fuente y péguelo.
- **La IA dice que no encontró respaldo**: revise con **Probar la búsqueda** a la fecha del asiento
  y con el marco de la empresa; puede faltar el documento, estar de baja o no regir a esa fecha.
- **Un documento NIIF no aparece para una empresa**: la empresa tiene el otro marco contable en
  Datos societarios.

## Historial de cambios

- **1.0** (19-12-2026) — Primera versión: biblioteca global con PDF o texto, fragmentos con
  referencia detectada, vigencia, marco, búsqueda de prueba, baja, reactivación y eliminación.
