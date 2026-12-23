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
    /* Ceja del borde derecho para volver a mostrar el panel oculto (como un menú lateral). */
    .eia-ceja { position: fixed; right: 0; top: 50%; transform: translateY(-50%); z-index: 5040;
        display: flex; flex-direction: column; align-items: center; gap: .35rem; padding: .6rem .3rem;
        border: 1px solid var(--bs-primary); border-right: 0; border-radius: .6rem 0 0 .6rem;
        background: #fff; color: var(--bs-primary); box-shadow: -2px 2px 8px rgba(0,0,0,.15); font-size: .8rem; cursor: pointer; }
    .eia-ceja:hover { background: var(--bs-primary); color: #fff; }
    .eia-ceja__texto { writing-mode: vertical-rl; transform: rotate(180deg); font-size: .7rem; font-weight: 600; white-space: nowrap; }
    .eia-ceja--trabajando { background: var(--bs-primary); color: #fff; }
    .eia-ceja--lista { border-color: var(--bs-success); color: var(--bs-success); }
    .eia-ceja--lista:hover { background: var(--bs-success); color: #fff; }
    .eia-ceja__punto { width: .55rem; height: .55rem; border-radius: 50%; background: var(--bs-success); }
</style>
<div class="offcanvas offcanvas-end" tabindex="-1" id="offcanvasAsistenteIa" data-bs-scroll="true" data-bs-backdrop="false" aria-labelledby="offcanvasAsistenteIaLabel">
    <div class="offcanvas-header border-bottom py-2 px-3">
        <h6 class="offcanvas-title fw-bold mb-0" id="offcanvasAsistenteIaLabel"><i class="bi bi-stars me-2 text-primary"></i>Asistente IA de Estados Financieros</h6>
        <div class="d-flex align-items-center gap-1">
            <div class="dropdown">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown" title="Conversaciones anteriores"><i class="bi bi-clock-history"></i></button>
                <ul class="dropdown-menu dropdown-menu-end" id="eia-historial" style="max-height:300px; overflow-y:auto; min-width:260px; font-size:.78rem;"></ul>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="eia-btn-config" onclick="EIA_config()" title="Configuración del asistente: cuentas protegidas y topes (niveles 2 y 3)"><i class="bi bi-gear"></i></button>
            <button type="button" class="btn btn-sm btn-outline-primary" onclick="EIA_nueva()" title="Nueva conversación"><i class="bi bi-plus-lg"></i></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="EIA_ocultar()" title="Ocultar a la derecha (la IA sigue trabajando; la ceja del borde lo vuelve a mostrar)"><i class="bi bi-chevron-double-right"></i></button>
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

<!-- Configuración del asistente en la empresa (fases 3 y 5): topes, cuentas protegidas, renta declarada y no deducibles. Niveles 2 y 3. -->
<div class="modal fade" id="modalEiaConfig" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header py-2"><h6 class="modal-title"><i class="bi bi-gear me-1"></i>Configuración del Asistente IA</h6>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body small">
            <div class="fw-semibold mb-1">Topes por propuesta de asiento</div>
            <form id="eia-cfg-topes" class="d-flex flex-wrap align-items-start gap-2 mb-3">
                <div style="width:150px"><label class="form-label d-block mb-1">Máximo de líneas</label>
                    <input type="number" class="form-control form-control-sm" name="max_lineas" min="2" max="50" required></div>
                <div style="width:180px"><label class="form-label d-block mb-1">Monto máximo (vacío = sin tope)</label>
                    <input type="text" inputmode="decimal" class="form-control form-control-sm" name="max_monto" placeholder="Sin tope"></div>
                <div><label class="form-label d-block mb-1">&nbsp;</label>
                    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check-lg me-1"></i>Guardar topes</button></div>
            </form>

            <div class="fw-semibold mb-1">Cuentas protegidas</div>
            <div class="text-muted mb-2">Una cuenta en <strong>rojo</strong> nunca se ajusta con el asistente; en <strong>amarillo</strong> siempre pide soporte y confirmación.
                Las cuentas de impuestos de meses declarados, el capital y la reserva legal ya están protegidos por el sistema.</div>
            <form id="eia-cfg-protegida" class="d-flex flex-wrap align-items-start gap-2 mb-2">
                <div style="width:300px"><label class="form-label d-block mb-1">Cuenta</label>
                    <input type="text" class="form-control form-control-sm" name="codigo" list="eia-cfg-cuentas" required placeholder="Escriba el código o el nombre">
                    <datalist id="eia-cfg-cuentas"></datalist></div>
                <div style="width:120px"><label class="form-label d-block mb-1">Nivel</label>
                    <select class="form-select form-select-sm" name="nivel"><option value="rojo">Rojo</option><option value="amarillo">Amarillo</option></select></div>
                <div style="width:250px"><label class="form-label d-block mb-1">Motivo</label>
                    <input type="text" class="form-control form-control-sm" name="motivo" maxlength="300" required placeholder="p. ej. Cuenta auditada, no tocar"></div>
                <div><label class="form-label d-block mb-1">&nbsp;</label>
                    <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-shield-lock me-1"></i>Proteger</button></div>
            </form>
            <table class="table table-sm mb-0"><thead class="table-light"><tr><th>Cuenta</th><th>Nivel</th><th>Motivo</th><th>Registrado</th><th></th></tr></thead>
                <tbody id="eia-cfg-lista"></tbody></table>

            <div id="eia-cfg-fase5" class="d-none">
                <hr>
                <div class="fw-semibold mb-1">Ejercicios con impuesto a la renta declarado</div>
                <div class="text-muted mb-2">Con un ejercicio registrado aquí, el asistente <strong>bloquea</strong> los ajustes que cambian el resultado, el patrimonio o las cuentas de impuestos de ese año (corresponde una declaración sustitutiva) y avisa en las reclasificaciones de balance.</div>
                <form id="eia-cfg-renta" class="d-flex flex-wrap align-items-start gap-2 mb-2">
                    <div style="width:90px"><label class="form-label d-block mb-1">Ejercicio</label>
                        <input type="number" class="form-control form-control-sm" name="anio" min="2000" required></div>
                    <div style="width:90px"><label class="form-label d-block mb-1">Formulario</label>
                        <select class="form-select form-select-sm" name="formulario"><option value="F101">F101</option><option value="F102">F102</option></select></div>
                    <div style="width:140px"><label class="form-label d-block mb-1">Presentada el</label>
                        <input type="date" class="form-control form-control-sm" name="fecha_presentacion" required></div>
                    <div style="width:150px"><label class="form-label d-block mb-1">Nº de formulario</label>
                        <input type="text" class="form-control form-control-sm" name="numero_formulario" maxlength="40" placeholder="Opcional"></div>
                    <div style="width:110px"><label class="form-label d-block mb-1">&nbsp;</label>
                        <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="sustitutiva" value="1" id="eia-cfg-sust">
                            <label class="form-check-label" for="eia-cfg-sust">Sustitutiva</label></div></div>
                    <div><label class="form-label d-block mb-1">&nbsp;</label>
                        <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-calendar-check me-1"></i>Registrar</button></div>
                </form>
                <table class="table table-sm mb-3"><thead class="table-light"><tr><th>Ejercicio</th><th>Formulario</th><th>Presentada</th><th>Nº</th><th>Registrado por</th><th></th></tr></thead>
                    <tbody id="eia-cfg-renta-lista"></tbody></table>

                <div class="fw-semibold mb-1">Cuentas de gastos no deducibles</div>
                <div class="text-muted mb-2">El asistente bloquea pasar un gasto no deducible a una cuenta deducible sin la factura o el comprobante que lo respalde, y avisa cuando lo reduce o elimina.
                    Las cuentas de costos y gastos cuyo nombre dice «no deducible» se detectan solas<span id="eia-cfg-nd-nombre"></span>.</div>
                <form id="eia-cfg-nodeducible" class="d-flex flex-wrap align-items-start gap-2 mb-2">
                    <div style="width:300px"><label class="form-label d-block mb-1">Cuenta (clase 5 o 6)</label>
                        <input type="text" class="form-control form-control-sm" name="codigo" list="eia-cfg-cuentas" required placeholder="Escriba el código o el nombre"></div>
                    <div style="width:250px"><label class="form-label d-block mb-1">Motivo</label>
                        <input type="text" class="form-control form-control-sm" name="motivo" maxlength="300" placeholder="Opcional, p. ej. Multas e intereses"></div>
                    <div><label class="form-label d-block mb-1">&nbsp;</label>
                        <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-slash-circle me-1"></i>Marcar</button></div>
                </form>
                <table class="table table-sm mb-0"><thead class="table-light"><tr><th>Cuenta</th><th>Motivo</th><th>Registrado por</th><th></th></tr></thead>
                    <tbody id="eia-cfg-nd-lista"></tbody></table>
            </div>
        </div>
    </div></div>
</div>
