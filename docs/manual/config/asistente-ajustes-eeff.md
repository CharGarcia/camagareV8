---
titulo: Asistente de ajustes (EEFF)
resumen: Encendido, modelo de IA, créditos y límites del Asistente IA de Estados Financieros para todas las empresas, y su consumo.
categoria: Configuración
ruta_modulo: config/asistente-ajustes-eeff
tipo: modulo
visibilidad: superadmin
etiquetas: asistente ia, asistente de ajustes, estados financieros, inteligencia artificial, créditos, consumo, costo, modelo, claude, apagar asistente, encender asistente, mantenimiento, límites, consultas por día, ajustes contables, propuestas de asiento
version: 1.0
orden: 0
estado: activo
---

Pantalla de CaMaGaRe (solo nivel 3) que fija cómo funciona el **Asistente IA** de Estados
Financieros en **todas las empresas** y muestra cuánto se está usando. Lo que cada empresa
configura por su cuenta (topes, cuentas protegidas, renta declarada, gastos no deducibles) se hace
en el engranaje del panel del asistente, dentro de Estados Financieros.

## Requisitos previos

- SQL `database/2026-12-19_asistente_ajustes_eeff_fase5.sql` aplicado (después de los de las fases
  1, 2 y 3). Crea la configuración con los valores que ya regían y la tarjeta en Configuración.
- Para que el asistente responda, la empresa necesita IA: el modo compartido del Asistente WhatsApp
  (créditos de CaMaGaRe) o su IA propia de IA Soporte.

## Cómo se usa

Entre a **Configuración → Asistente de ajustes (EEFF) → Administrar**.

- **Asistente encendido**: apagado, ninguna empresa puede preguntarle; el panel muestra el
  **mensaje si está apagado** (p. ej. «En mantenimiento hasta las 18h00»). Las conversaciones y las
  propuestas ya hechas no se borran.
- **Modelo de IA**: por defecto, el más capaz. Se puede elegir uno más económico.
- **Créditos por consulta** (1 por defecto) y **por propuesta** (2 por defecto): se descuentan de la
  bolsa del Asistente WhatsApp solo en el modo compartido. Una pregunta que no consulta la
  contabilidad no cobra. En 0, no se cobra.
- **Consultas por usuario y día** (60 por defecto).
- **Herramientas por pregunta** (8 por defecto): cuántas veces la IA puede consultar datos antes de
  responder. Más vueltas dan respuestas más completas y cuestan más.

Los cambios rigen desde la siguiente pregunta y quedan en el Log del sistema.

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

## Historial de cambios

- **1.0** (19-12-2026) — Primera versión: encendido general, modelo, créditos por consulta y por
  propuesta, consultas por día, herramientas por pregunta y consumo.
