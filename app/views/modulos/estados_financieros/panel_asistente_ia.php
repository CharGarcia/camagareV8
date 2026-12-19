<?php
/**
 * Panel lateral «Asistente IA» de Estados Financieros (fase 1: diagnóstico de solo lectura).
 * Diseño: docs/diseno/asistente-ajustes-eeff.md §3. JS: public/js/modulos/estados_financieros_asistente_ia.js
 * Sin fondo (data-bs-backdrop="false") para que el reporte siga visible mientras se conversa.
 */
?>
<style>
    /* Sobre el encabezado y el menú (z-index 5000 en app.css) y debajo de los modales (5060) y de
       SweetAlert, para que un asiento o una confirmación abiertos desde la página se vean encima.
       Sin fondo (data-bs-backdrop="false"), así que no hay .offcanvas-backdrop que acotar. */
    #offcanvasAsistenteIa { width: 440px; max-width: 100vw; z-index: 5058 !important; }
    #offcanvasAsistenteIa .eia-mensajes { flex: 1 1 auto; overflow-y: auto; background: #f8f9fa; }
    #offcanvasAsistenteIa .eia-burbuja { max-width: 92%; font-size: .82rem; line-height: 1.4; white-space: normal; word-wrap: break-word; }
    #offcanvasAsistenteIa .eia-user { background: #0d6efd; color: #fff; margin-left: auto; }
    #offcanvasAsistenteIa .eia-assistant { background: #fff; border: 1px solid #dee2e6; }
    #offcanvasAsistenteIa .eia-assistant ul { padding-left: 1.1rem; margin: .25rem 0; }
    #offcanvasAsistenteIa .eia-assistant p { margin: 0 0 .35rem; }
    #offcanvasAsistenteIa .eia-rapidas .btn { font-size: .72rem; }
    #offcanvasAsistenteIa textarea { font-size: .82rem; resize: none; }
</style>
<div class="offcanvas offcanvas-end" tabindex="-1" id="offcanvasAsistenteIa" data-bs-scroll="true" data-bs-backdrop="false" aria-labelledby="offcanvasAsistenteIaLabel">
    <div class="offcanvas-header border-bottom py-2 px-3">
        <h6 class="offcanvas-title fw-bold mb-0" id="offcanvasAsistenteIaLabel"><i class="bi bi-stars me-2 text-primary"></i>Asistente de ajustes (IA)</h6>
        <div class="d-flex align-items-center gap-1">
            <div class="dropdown">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown" title="Conversaciones anteriores"><i class="bi bi-clock-history"></i></button>
                <ul class="dropdown-menu dropdown-menu-end" id="eia-historial" style="max-height:300px; overflow-y:auto; min-width:260px; font-size:.78rem;"></ul>
            </div>
            <button type="button" class="btn btn-sm btn-outline-primary" onclick="EIA_nueva()" title="Nueva conversación"><i class="bi bi-plus-lg"></i></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="EIA_ocultar()" title="Ocultar el panel (la IA sigue trabajando; un aviso abajo a la derecha lo vuelve a mostrar)"><i class="bi bi-dash-lg"></i></button>
            <button type="button" class="btn-close ms-1" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
        </div>
    </div>
    <div class="offcanvas-body p-0 d-flex flex-column">
        <div class="px-3 py-2 border-bottom small text-muted" id="eia-contexto" style="font-size:.72rem;"></div>
        <div class="eia-mensajes p-3 d-flex flex-column gap-2" id="eia-mensajes"></div>
        <div class="border-top p-2">
            <div class="eia-rapidas d-flex flex-wrap gap-1 mb-2" id="eia-rapidas"></div>
            <form id="eia-form" class="d-flex gap-1 align-items-end" onsubmit="event.preventDefault(); EIA_enviar();">
                <textarea class="form-control form-control-sm" id="eia-texto" rows="2" maxlength="2000"
                          placeholder="Ej.: ¿Por qué Caja está en negativo? ¿Cómo lo cruzo con Bancos?"></textarea>
                <button type="submit" class="btn btn-sm btn-primary" id="eia-enviar" title="Enviar (Enter)"><i class="bi bi-send"></i></button>
            </form>
            <div class="d-flex justify-content-between mt-1 text-muted" style="font-size:.68rem;">
                <span>Propone asientos; nunca contabiliza solo.</span>
                <span id="eia-creditos"></span>
            </div>
        </div>
    </div>
</div>
