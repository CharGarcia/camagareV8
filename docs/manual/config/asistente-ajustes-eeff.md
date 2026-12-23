---
titulo: Asistente IA de Estados Financieros
resumen: Encendido, modelo de IA, créditos y límites del Asistente IA de Estados Financieros, qué empresas usan los créditos de CaMaGaRe, y su consumo.
categoria: Configuración
ruta_modulo: config/asistente-ajustes-eeff
tipo: modulo
visibilidad: superadmin
etiquetas: compartir ia, compartir créditos, ia de camagare, ia por empresa, asignar plan, tope de gasto, eeff, asistente ia, asistente de ajustes, estados financieros, inteligencia artificial, créditos, consumo, costo, modelo, claude, apagar asistente, encender asistente, mantenimiento, límites, consultas por día, ajustes contables, propuestas de asiento
version: 1.1
orden: 0
estado: activo
---

Pantalla de CaMaGaRe (solo nivel 3) que fija cómo funciona el **Asistente IA** de Estados
Financieros, **qué empresas usan la IA y los créditos de CaMaGaRe**, y cuánto se está usando. Lo que cada empresa
configura por su cuenta (topes, cuentas protegidas, renta declarada, gastos no deducibles) se hace
en el engranaje del panel del asistente, dentro de Estados Financieros.

## Requisitos previos

- SQL `database/2026-12-19_asistente_ajustes_eeff_fase5.sql` aplicado (después de los de las fases
  1, 2 y 3). Crea la configuración con los valores que ya regían y la tarjeta en Configuración.
- SQL `database/2026-12-23_asistente_ajustes_eeff_ia_empresas.sql` aplicado, para asignar la IA por
  empresa y el tope propio.
- Para compartir la IA de CaMaGaRe: la clave de Anthropic y los planes de
  **Configuración → Asistente WhatsApp**, y un tope mensual en USD (allí o en esta pantalla).

## Cómo se usa

Entre a **Configuración → Asistente IA de Estados Financieros → Administrar**.

- **Asistente encendido**: apagado, ninguna empresa puede preguntarle; el panel muestra el
  **mensaje si está apagado** (p. ej. «En mantenimiento hasta las 18h00»). Las conversaciones y las
  propuestas ya hechas no se borran.
- **Modelo de IA**: por defecto, el más capaz. Se puede elegir uno más económico.
- **Tope de gasto por mes en Estados Financieros (USD)**: al llegar a ese monto, el asistente se
  detiene hasta el mes siguiente en las empresas que usan la IA de CaMaGaRe. Con un tope aquí, este
  gasto no suma al del Asistente WhatsApp ni lo detiene. Vacío, los dos comparten un solo tope.
- **Créditos por consulta** (1 por defecto) y **por propuesta** (2 por defecto): se descuentan a las
  empresas que usan la IA de CaMaGaRe, o que se pusieron un límite propio en el Asistente WhatsApp. Una pregunta que no consulta la
  contabilidad no cobra. En 0, no se cobra.
- **Consultas por usuario y día** (60 por defecto).
- **Herramientas por pregunta** (8 por defecto): cuántas veces la IA puede consultar datos antes de
  responder. Más vueltas dan respuestas más completas y cuestan más.

Los cambios rigen desde la siguiente pregunta y quedan en el Log del sistema.

## Compartir la IA de CaMaGaRe con una empresa

En la sección **Empresas**, busque la empresa, elija la **IA que usa** y guarde la fila:

| Opción | Qué hace |
|---|---|
| **Igual que WhatsApp** (inicial) | Usa lo que tenga en el Asistente WhatsApp: compartido, los créditos de CaMaGaRe; propio o apagado, su IA propia |
| **Créditos de CaMaGaRe** | Usa la IA de CaMaGaRe con el **plan** elegido, aunque no tenga WhatsApp |
| **IA propia** | Usa la clave de Anthropic de la empresa (IA Soporte → Configuración) |

- Si su WhatsApp ya es compartido, los dos usan **el mismo saldo y plan**; por eso el plan no se elige
  aquí y el saldo dice «junto con WhatsApp».
- Si no, Estados Financieros lleva **su propio saldo**, que no se mezcla con el de WhatsApp.
- Con **+** se agrega un paquete (vence al cerrar el mes siguiente) o una cortesía (vence este mes),
  al saldo que la empresa está usando.
- El plan se renueva cada mes y no se acumula. Un plan nuevo rige de inmediato y conserva lo consumido.
- Si después se activa o se apaga el WhatsApp compartido de la empresa, cambia el saldo que se usa.
  Los créditos del otro saldo no se pasan: quedan guardados hasta que vencen.

## Consumo

La tarjeta de la derecha muestra, para los últimos 7, 30 o 90 días o el último año: consultas,
empresas que lo usaron, créditos descontados, costo estimado en dólares (según el precio del
modelo), propuestas de asiento hechas y cuántas se crearon como borrador, errores de la IA, y las
15 empresas que más lo usan.

## Permisos

Solo el superadministrador (nivel 3).

## Errores frecuentes

- **Una empresa dice que el asistente está desactivado**: está apagado aquí.
- **Una empresa dice que llegó al máximo de consultas por hoy**: suba «Consultas por usuario y día»
  o espere al día siguiente.
- **El costo sube mucho**: elija un modelo más económico o baje «Herramientas por pregunta».

- **Una empresa dice que no tiene créditos**: agréguele con **+** o cámbiela de plan.
- **Una empresa con «Créditos de CaMaGaRe» tiene saldo 0 y sin plan**: usaba el plan de su WhatsApp
  compartido y se lo quitaron. Elija un plan y guarde.
- **El asistente está «en pausa temporal» en todas las empresas**: se llegó al tope mensual en USD.
- **«En pausa por mantenimiento»**: está puesta la pausa manual del Asistente WhatsApp, que detiene
  también esta IA en las empresas que usan la de CaMaGaRe.

## Historial de cambios

- **1.1** (23-12-2026) — Sección **Empresas** para compartir la IA y los créditos de CaMaGaRe sin
  activar WhatsApp, tope mensual en USD propio y nombre nuevo de la pantalla (antes «Asistente de
  ajustes (EEFF)»).
- **1.0** (19-12-2026) — Primera versión: encendido general, modelo, créditos por consulta y por
  propuesta, consultas por día, herramientas por pregunta y consumo.
