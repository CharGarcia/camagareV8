/**
 * Red Contable — propuestas de cuenta de una tarea «Cuentas para asientos» para quien decide
 * desde el sistema: la empresa (Red Contable de la empresa) y el supervisor de CMG (Tareas).
 * Pieza común de las dos pantallas (fase 2, paso 5).
 *
 *   RedPropuestas.cargar(contenedor, { urlListar, urlDecidir, idTarea, alCambiar })
 *
 * urlListar  GET  ?id=<tarea>  → { ok, datos: { conteo, filas, puede_decidir } }
 * urlDecidir POST id, decision, observacion[, nombre, codigo]  → { ok, mensaje }
 */
(function () {
    'use strict';

    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const enCurso = new Set();

    async function pedirJson(url, opciones) {
        const r = await fetch(url, Object.assign({ headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } }, opciones || {}));
        let json = null;
        try { json = await r.json(); } catch (e) { /* respuesta no JSON */ }
        if (!json) throw new Error('No se pudo completar la acción.');
        if (!json.ok) throw new Error(json.mensaje || 'No se pudo completar la acción.');
        return json;
    }

    function tarjeta(p) {
        const cuenta = p.es_nueva
            ? `<span class="badge bg-info bg-opacity-10 text-info me-1">Cuenta nueva</span>${esc(p.nueva_nombre)}${p.nueva_codigo ? ` (${esc(p.nueva_codigo)})` : ''}`
              + `<div class="text-muted" style="font-size:.72rem">Bajo ${esc(p.madre)}${p.creada ? ` · creada: ${esc(p.creada)}` : ''}</div>`
            : esc(p.cuenta);
        let pie = '';
        if (p.observacion) pie += `<div class="small mt-1"><span class="fw-semibold">Observación:</span> ${esc(p.observacion)}</div>`;
        if (p.como) pie += `<div class="small text-muted">Aprobada por: ${esc(p.como)} · ${esc(p.decidido)}</div>`;
        if (p.resultado) pie += `<div class="small text-muted">Al aprobar se generaron ${p.resultado.generados || 0} asiento(s)${p.resultado.siguen ? `; ${p.resultado.siguen} documento(s) siguen sin asiento` : ''}.</div>`;
        if (p.puede_decidir) {
            if (p.es_nueva) {
                pie += `<div class="row g-1 mt-2"><div class="col-md-8"><input type="text" class="form-control form-control-sm" maxlength="200" data-rp-nombre="${p.id}" value="${esc(p.nueva_nombre)}" aria-label="Nombre de la cuenta nueva"></div>`
                     + `<div class="col-md-4"><input type="text" class="form-control form-control-sm" maxlength="50" data-rp-codigo="${p.id}" value="${esc(p.nueva_codigo)}" placeholder="Código: se asigna solo" aria-label="Código"></div></div>`
                     + '<div class="text-muted" style="font-size:.72rem">Puedes corregir el nombre o el código antes de aprobar; la cuenta se crea al aprobar.</div>';
            }
            pie += `<textarea class="form-control form-control-sm mt-2 mb-1" rows="2" maxlength="2000" data-rp-obs="${p.id}" placeholder="Observación (obligatoria para devolver o rechazar)"></textarea>`
                 + `<div class="d-flex gap-1"><button type="button" class="btn btn-sm btn-success" data-rp-decidir="aprobar" data-id="${p.id}"><i class="bi bi-check-lg me-1"></i>Aprobar</button>`
                 + `<button type="button" class="btn btn-sm btn-outline-warning" data-rp-decidir="devolver" data-id="${p.id}"><i class="bi bi-arrow-return-left me-1"></i>Devolver</button>`
                 + `<button type="button" class="btn btn-sm btn-outline-danger" data-rp-decidir="rechazar" data-id="${p.id}"><i class="bi bi-x-lg me-1"></i>Rechazar</button></div>`;
        }
        return `<div class="border rounded-3 p-2 mb-2"><div class="d-flex justify-content-between gap-2 flex-wrap">`
             + `<div><div class="fw-semibold small">${esc(p.concepto)}</div><div class="small text-muted">${esc(p.donde)} · ${p.documentos} documento(s) · ${esc(p.fecha)}</div></div>`
             + `<span class="badge bg-${p.estado_color} bg-opacity-10 text-${p.estado_color} align-self-start">${esc(p.estado_txt)}</span></div>`
             + `<div class="small mt-1"><span class="fw-semibold">Cuenta:</span> ${cuenta}</div>`
             + `<div class="small text-muted mt-1" style="white-space:pre-line">${esc(p.justificacion)}</div>${pie}</div>`;
    }

    function pintar(cont, d) {
        const n = d.conteo || {};
        let h = '<div class="small text-muted mb-2">Cuentas que propuso la Red para los documentos sin asiento del periodo. '
              + 'Al aprobar, la cuenta queda en la Configuración Contable (solo donde faltaba; nunca reemplaza una cuenta ya puesta) '
              + 'y se generan los asientos que estaban pendientes.</div>';
        h += `<div class="small mb-2"><span class="me-3">Por revisar: <strong>${n.pendiente || 0}</strong></span>`
           + `<span class="me-3">Aprobadas: <strong>${n.aprobada || 0}</strong></span>`
           + `<span class="me-3">Devueltas: <strong>${n.devuelta || 0}</strong></span>`
           + `<span>Rechazadas o ya resueltas: <strong>${(n.rechazada || 0) + (n.resuelta || 0)}</strong></span></div>`;
        if (!d.puede_decidir && n.pendiente) {
            h += '<div class="alert alert-light border small py-2">Las propuestas las aprueba un administrador de la empresa o su contador registrado.</div>';
        }
        h += (d.filas || []).length ? d.filas.map(tarjeta).join('') : '<div class="text-muted small">Todavía no hay propuestas.</div>';
        cont.innerHTML = h;
    }

    async function cargar(cont, cfg) {
        cont._rp = cfg;
        cont.innerHTML = '<div class="text-muted small py-3 text-center"><span class="spinner-border spinner-border-sm me-2"></span>Cargando…</div>';
        try {
            const sep = cfg.urlListar.includes('?') ? '&' : '?';
            pintar(cont, (await pedirJson(`${cfg.urlListar}${sep}id=${encodeURIComponent(cfg.idTarea)}`)).datos);
        } catch (e) {
            cont.innerHTML = `<div class="alert alert-warning small mb-0">${esc(e.message)}</div>`;
        }
        if (!cont._rpEscucha) {
            cont._rpEscucha = true;
            cont.addEventListener('click', (ev) => decidir(cont, ev));
        }
    }

    async function decidir(cont, ev) {
        const b = ev.target.closest('[data-rp-decidir]');
        if (!b || enCurso.has(b.dataset.id)) return;
        const id = b.dataset.id, decision = b.dataset.rpDecidir;
        const val = (sel) => { const el = cont.querySelector(sel); return el ? el.value : ''; };
        if (decision === 'aprobar' && !confirm('¿Aprobar? La cuenta quedará en la Configuración Contable de la empresa.')) return;
        enCurso.add(id);
        cont.querySelectorAll(`[data-rp-decidir][data-id="${id}"]`).forEach(x => { x.disabled = true; });
        try {
            const fd = new FormData();
            fd.append('id', id);
            fd.append('decision', decision);
            fd.append('observacion', val(`[data-rp-obs="${id}"]`));
            fd.append('nombre', val(`[data-rp-nombre="${id}"]`));
            fd.append('codigo', val(`[data-rp-codigo="${id}"]`));
            const r = await pedirJson(cont._rp.urlDecidir, { method: 'POST', body: fd });
            await cargar(cont, cont._rp);
            const div = document.createElement('div');
            div.className = 'alert alert-success small py-2';
            div.textContent = r.mensaje || 'Listo.';
            cont.prepend(div);
            if (typeof cont._rp.alCambiar === 'function') cont._rp.alCambiar(r);
        } catch (e) {
            alert(e.message);
            cont.querySelectorAll(`[data-rp-decidir][data-id="${id}"]`).forEach(x => { x.disabled = false; });
        } finally {
            enCurso.delete(id);
        }
    }

    window.RedPropuestas = { cargar };
})();
