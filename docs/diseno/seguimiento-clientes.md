# Seguimiento a clientes (postventa) — diseño

Aprobado y construido (fase 1) el 29-12-2026. Desde el 30-12-2026 lo usan también las demás empresas (versión básica).
Manual: `docs/manual/modulos/seguimiento-clientes.md` (empresas) y `docs/manual/guias/seguimiento-clientes-camagare.md` (quien vende el sistema).

## Piezas
- SQL `database/2026-12-29_seguimiento_clientes.sql` (requiere `2026-12-24_videos_ayuda_modulos_compartir.sql`), `2026-12-30_seguimiento_clientes_por_empresa.sql` y `2026-12-31_seguimiento_intentos_persona.sql` (opcional: sin él la ficha no muestra la última llamada de cada usuario).
- `SeguimientoClientesController` → `Service` → `Rules` → `Repository`; catálogos y textos en `App\Helpers\Seguimiento`.
- Público: `/encuesta/{token}` (`EncuestaClienteController`), sin sesión; el token vale solo con la empresa activa.
- El formulario se pinta con `public/js/components/seguimiento_formulario.js` en la ficha y en la página pública.
- Prueba: `php tools/test_seguimiento_clientes.php` (debe terminar en `TODO OK`).

## Dos modos (los decide `usarEmpresa()` con la empresa activa)
| | Vende el sistema | Las demás |
|---|---|---|
| Clientes | Empresas cuya `id_empresa_suscripciones` es de su RUC (las que no tienen, para la primera vendedora) | Su módulo Clientes (`id_cliente`) |
| `id_empresa` / clave `ruc` | Empresa atendida / RUC | Ella misma / `C` + id_cliente |
| Contacto | Usuarios o datos de la empresa (`contacto_tipo`) | Siempre la ficha del cliente, **nunca** usuarios del sistema |
| Cuándo | Alta y uso del sistema | Primera y última factura autorizada de producción |
| Videos, referidos | Sí | No (bloqueados en el servidor) |
| Correo y marca | Notificaciones, CaMaGaRe | Correo, nombre y logo de la empresa |
| `log_sistema.id_empresa` | NULL | La empresa |

## Decisiones
- **Aislamiento**: `id_empresa_gestora` (quien hace el seguimiento). El repositorio la exige: sin `usarEmpresa()` lanza excepción. En el enlace público la pone `porToken()`.
- Un seguimiento abierto por cliente y gestora. Los establecimientos de quien vende el sistema comparten la lista.
- La configuración y las preguntas de cada empresa se crean la primera vez que entra (`Seguimiento::CONFIG_EMPRESA` / `PREGUNTAS_EMPRESA`).
- Sin cron: la lista se rearma al abrir la pantalla (cada 6 h) bajo candado. Cupo diario para periódicos e inactivos.
- Los correos salen fuera de la transacción; si fallan, no se marca como enviado.
- El referido se guarda aunque falle el CRM (botón para reintentar). Al cliente del enlace no se le dice si el referido ya nos conocía.
- La comisión la calcula el servidor (porcentaje fijado al registrar el referido); el sistema no paga.

## Fases sin aprobar
Para las empresas quedaron fuera: recompra, después de un servicio, encuesta sin llamada y referidos.
2. Indicadores, semáforo de clientes y avisos. 3. Resumen y clasificación con IA.
