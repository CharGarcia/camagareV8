/**
 * Asistente IA de Estados Financieros (/config/asistente-ajustes-eeff, solo nivel 3).
 */
(function () {
    'use strict';
    let guardando = false;
    document.getElementById('form-aeg')?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (guardando) return;
        const f = ev.target;
        if (!f.activo.checked) {
            const ok = await Swal.fire({ icon: 'warning', title: '¿Apagar el asistente?', text: 'Ninguna empresa podrá usar el Asistente IA de Estados Financieros hasta que lo vuelva a encender.',
                showCancelButton: true, confirmButtonText: 'Apagar y guardar', cancelButtonText: 'Cancelar' });
            if (!ok.isConfirmed) return;
        }
        guardando = true;
        const btn = f.querySelector('button[type=submit]');
        btn.disabled = true;
        try {
            const datos = new FormData(f);
            if (!f.activo.checked) datos.set('activo', '0');
            const r = await fetch(window.AEG_URL + '?action=guardar', { method: 'POST', body: datos, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const j = await r.json();
            if (!j.ok) { Swal.fire('Asistente IA de Estados Financieros', j.mensaje || 'No se pudo guardar.', 'warning'); return; }
            await Swal.fire({ icon: 'success', title: 'Guardado', text: j.mensaje, timer: 1800, showConfirmButton: false });
            location.reload();
        } catch (e) {
            console.error(e);
            Swal.fire('Asistente IA de Estados Financieros', 'Error de conexión. Recargue la página para ver si se guardó.', 'error');
        } finally {
            guardando = false;
            btn.disabled = false;
        }
    });
})();

/** Sección «Empresas»: qué IA usa cada una, su plan y su saldo. */
(function () {
    'use strict';
    const body = document.getElementById('aeg-empresas');
    if (!body) return;
    const TITULO = 'Asistente IA de Estados Financieros';
    const $ = (id) => document.getElementById(id);
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const MODOS_WA = { compartido: 'compartido', propio: 'propio', apagado: 'apagado' };
    let pagina = 1, enCurso = false, pedido = 0;

    const opcion = (v, t, sel) => `<option value="${v}" ${v === sel ? 'selected' : ''}>${t}</option>`;

    function fila(e) {
        const planes = (window.AEG_PLANES || []).map((p) =>
            `<option value="${p.id}" ${String(p.id) === String(e.id_plan) ? 'selected' : ''}>${esc(p.nombre)} (${p.creditos_mes})</option>`).join('');
        const compartido = e.modo === 'compartido';
        const wa = 'WhatsApp: ' + (MODOS_WA[e.modo_whatsapp] || 'apagado') + (e.modo_whatsapp === 'compartido' && e.plan_whatsapp ? ' · ' + e.plan_whatsapp : '');
        const saldo = !compartido || e.saldo === null ? '—'
            : `${e.saldo} <span class="text-muted">(${e.usado_pct}% usado)</span>${e.ambito === 'asistente' ? '<div class="text-muted">junto con WhatsApp</div>' : ''}`;
        return `<tr data-empresa="${e.id_empresa}" data-wa="${esc(e.modo_whatsapp)}">
            <td><div class="fw-semibold">${esc(e.nombre_comercial || e.nombre)}</div><div class="text-muted">${esc(e.ruc)}${e.establecimiento ? ' · ' + esc(e.establecimiento) : ''}</div></td>
            <td><select class="form-select form-select-sm" name="ia_origen">
                ${opcion('asistente', 'Igual que WhatsApp', e.ia_origen)}${opcion('compartido', 'Créditos de CaMaGaRe', e.ia_origen)}${opcion('propio', 'IA propia', e.ia_origen)}
                </select><div class="text-muted">${esc(wa)}</div></td>
            <td><select class="form-select form-select-sm" name="id_plan"><option value="">—</option>${planes}</select></td>
            <td class="text-end">${saldo}</td>
            <td class="text-end text-nowrap">
                <button type="button" class="btn btn-outline-success btn-sm" data-accion="guardar" title="Guardar"><i class="bi bi-save"></i></button>
                ${compartido ? '<button type="button" class="btn btn-outline-primary btn-sm" data-accion="creditos" title="Agregar créditos"><i class="bi bi-plus-circle"></i></button>' : ''}
            </td></tr>`;
    }

    // El plan solo se elige con «Créditos de CaMaGaRe» y sin WhatsApp compartido (ahí rige el plan de WhatsApp).
    function ajustarPlan(tr) {
        const sel = tr.querySelector('[name=id_plan]');
        const origen = tr.querySelector('[name=ia_origen]').value;
        const usaWa = tr.dataset.wa === 'compartido';
        sel.disabled = origen !== 'compartido' || usaWa;
        sel.title = origen === 'compartido' && usaWa ? 'Usa el plan de su Asistente WhatsApp' : '';
        if (sel.disabled) sel.value = '';
    }

    async function cargar(p) {
        if (p) pagina = p;
        const n = ++pedido;
        body.innerHTML = '<tr><td colspan="5" class="text-muted">Cargando…</td></tr>';
        try {
            const q = new URLSearchParams({ action: 'empresas', q: $('aeg-buscar').value.trim(), pagina, por_pagina: $('aeg-por-pagina').value });
            const j = await (await fetch(window.AEG_URL + '?' + q, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
            if (n !== pedido) return;
            if (!j.ok) { body.innerHTML = `<tr><td colspan="5" class="text-danger">${esc(j.mensaje)}</td></tr>`; return; }
            pagina = j.pagina;
            body.innerHTML = j.empresas.map(fila).join('') || '<tr><td colspan="5" class="text-muted">Sin resultados.</td></tr>';
            body.querySelectorAll('tr[data-empresa]').forEach(ajustarPlan);
            $('aeg-info').textContent = j.total ? `Mostrando ${(j.pagina - 1) * j.por_pagina + 1}–${Math.min(j.total, j.pagina * j.por_pagina)} de ${j.total} empresas` : '';
            $('aeg-ant').disabled = j.pagina <= 1;
            $('aeg-sig').disabled = j.pagina >= j.paginas;
        } catch (e) {
            console.error(e);
            if (n === pedido) body.innerHTML = '<tr><td colspan="5" class="text-danger">Error de conexión.</td></tr>';
        }
    }

    async function enviar(accion, datos) {
        if (enCurso) return;
        enCurso = true;
        try {
            const fd = new FormData();
            Object.entries(datos).forEach(([k, v]) => fd.append(k, v));
            const j = await (await fetch(window.AEG_URL + '?action=' + accion, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
            if (!j.ok) { Swal.fire(TITULO, j.mensaje || 'No se pudo guardar.', 'warning'); return; }
            Swal.fire({ icon: 'success', title: 'Listo', text: j.mensaje, timer: 1800, showConfirmButton: false });
            await cargar();
        } catch (e) {
            console.error(e);
            Swal.fire(TITULO, 'Error de conexión. Busque de nuevo la empresa para ver si se guardó.', 'error');
        } finally {
            enCurso = false;
        }
    }

    async function pedirCreditos(tr) {
        const r = await Swal.fire({
            title: 'Agregar créditos',
            html: `<div class="small mb-2">${esc(tr.querySelector('.fw-semibold').textContent)}</div>
                <select id="aeg-c-tipo" class="form-select form-select-sm mb-2">
                    <option value="paquete">Paquete (vence al cerrar el mes siguiente)</option>
                    <option value="ajuste">Cortesía / ajuste (vence este mes)</option></select>
                <input id="aeg-c-n" type="number" min="1" class="form-control form-control-sm mb-2" placeholder="Créditos" value="50">
                <input id="aeg-c-nota" type="text" maxlength="200" class="form-control form-control-sm" placeholder="Nota (p. ej. factura 001-001-…)">`,
            showCancelButton: true, confirmButtonText: 'Agregar', cancelButtonText: 'Cancelar',
            preConfirm: () => ({ tipo: $('aeg-c-tipo').value, creditos: $('aeg-c-n').value, nota: $('aeg-c-nota').value }),
        });
        if (r.isConfirmed) enviar('agregarCreditos', { id_empresa: tr.dataset.empresa, ...r.value });
    }

    body.addEventListener('change', (ev) => { if (ev.target.name === 'ia_origen') ajustarPlan(ev.target.closest('tr')); });
    body.addEventListener('click', (ev) => {
        const btn = ev.target.closest('[data-accion]');
        if (!btn) return;
        const tr = btn.closest('tr');
        if (btn.dataset.accion === 'creditos') { pedirCreditos(tr); return; }
        enviar('asignarEmpresa', { id_empresa: tr.dataset.empresa, ia_origen: tr.querySelector('[name=ia_origen]').value, id_plan: tr.querySelector('[name=id_plan]').value });
    });
    $('aeg-btn-buscar').addEventListener('click', () => cargar(1));
    $('aeg-buscar').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); cargar(1); } });
    $('aeg-por-pagina').addEventListener('change', () => cargar(1));
    $('aeg-ant').addEventListener('click', () => cargar(pagina - 1));
    $('aeg-sig').addEventListener('click', () => cargar(pagina + 1));
    cargar(1);
})();
