# Seguimiento a clientes (postventa) — diseño

Aprobado y construido (fase 1) el 29-12-2026. Manual: `docs/manual/modulos/seguimiento-clientes.md`.

## Piezas
- SQL `database/2026-12-29_seguimiento_clientes.sql` (requiere `2026-12-24_videos_ayuda_modulos_compartir.sql`).
- `SeguimientoClientesController` → `Service` → `Rules` → `Repository`; catálogos y textos en `App\Helpers\Seguimiento`.
- Público: `/encuesta/{token}` (`EncuestaClienteController`), sin sesión; el token vale solo con la empresa activa.
- El formulario se pinta con `public/js/components/seguimiento_formulario.js` en la ficha y en la página pública.
- Prueba: `php tools/test_seguimiento_clientes.php` (debe terminar en `TODO OK`).

## Decisiones
- `id_empresa` es la empresa **atendida**; los listados no filtran por la empresa activa. Cliente = RUC, un seguimiento abierto por RUC.
- Sin cron: la lista se rearma al abrir la pantalla (cada 6 h) bajo candado. Cupo diario para periódicos e inactivos.
- Los correos salen fuera de la transacción; si fallan, no se marca como enviado.
- El referido se guarda aunque falle el CRM (botón para reintentar). Al cliente del enlace no se le dice si el referido ya nos conocía.
- La comisión la calcula el servidor (porcentaje fijado al registrar el referido); el sistema no paga.
- `log_sistema` va con `id_empresa` NULL.

## Fases sin aprobar
2. Indicadores, semáforo de clientes y avisos. 3. Resumen y clasificación con IA.
