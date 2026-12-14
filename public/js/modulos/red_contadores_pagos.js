/**
 * Red Contable — conteo para pago (supervisión de CMG, fase 2 paso 7).
 * La tabla la pinta el servidor; aquí: paginación, orden y el detalle de un miembro.
 */
(function () {
    'use strict';

    const CFG = window.RCP_CFG;
    const $ = (id) => document.getElementById(id);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const fmt = (n) => Number(n || 0).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const cero = (n) => (Number(n) ? esc(n) : '<span class="text-muted">—</span>');
    let modal = null;

    window.RCP_pagina = function (p) {
        const q = new URLSearchParams({ desde: CFG.desde, hasta: CFG.hasta, b: CFG.buscar, page: String(p) });
        window.location.href = `${CFG.url}/pagos?${q}`;
    };

    async function verDetalle(id, nombre) {
        $('rcp-titulo').textContent = `${nombre} — del ${CFG.desde.split('-').reverse().join('-')} al ${CFG.hasta.split('-').reverse().join('-')}`;
        const cont = $('rcp-detalle');
        cont.innerHTML = '<div class="text-muted small py-3"><span class="spinner-border spinner-border-sm me-2"></span>Cargando…</div>';
        modal.show();
        try {
            const q = new URLSearchParams({ id: String(id), desde: CFG.desde, hasta: CFG.hasta });
            const res = await fetch(`${CFG.url}/pagosDetalleAjax?${q}`);
            const json = await res.json();
            if (!json.ok) { cont.innerHTML = `<div class="alert alert-warning small mb-0">${esc(json.mensaje || 'No se pudo cargar.')}</div>`; return; }
            const d = json.datos;
            if (!d.filas.length) { cont.innerHTML = '<div class="text-muted small">No hay trabajos que cuenten en este periodo.</div>'; return; }
            let h = '<div class="small text-muted mb-2">El valor acordado cuenta en los trabajos que hizo y se terminaron en el periodo. '
                  + 'Las propuestas, observaciones y transacciones cuentan por la fecha en que se aprobaron.</div>'
                  + '<div class="table-responsive"><table class="table table-sm small align-middle mb-0"><thead class="table-light"><tr>'
                  + '<th>N.º</th><th>Empresa</th><th>Seudónimo</th><th>Trabajo</th><th>Periodo</th><th>Papel</th><th>Estado</th><th>Terminado</th>'
                  + '<th class="text-end">Valor</th><th class="text-end">Propuestas</th><th class="text-end">Observaciones</th><th class="text-end">Transacciones</th></tr></thead><tbody>';
            h += d.filas.map(f => `<tr><td>${f.id}</td><td>${esc(f.empresa)}</td><td>${esc(f.seudonimo)}</td><td>${esc(f.trabajo)}</td>`
                + `<td class="text-nowrap">${esc(f.periodo)}</td><td>${esc(f.papel)}</td><td>${esc(f.estado)}</td><td class="text-nowrap">${esc(f.terminada)}</td>`
                + `<td class="text-end">${f.valor === null ? '' : (f.sin_valor ? '<span class="text-warning" title="Sin valor acordado al asignar">0.00</span>' : fmt(f.valor))}</td>`
                + `<td class="text-end">${cero(f.propuestas)}</td><td class="text-end">${cero(f.observaciones)}</td><td class="text-end">${cero(f.transacciones)}</td></tr>`).join('');
            const t = d.totales;
            h += `</tbody><tfoot><tr class="fw-bold"><td colspan="8">TOTAL</td><td class="text-end">${fmt(t.valor)}</td>`
               + `<td class="text-end">${t.propuestas}</td><td class="text-end">${t.observaciones}</td><td class="text-end">${t.transacciones}</td></tr></tfoot></table></div>`;
            cont.innerHTML = h;
        } catch (e) {
            cont.innerHTML = '<div class="alert alert-warning small mb-0">No se pudo contactar al servidor.</div>';
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        modal = new bootstrap.Modal($('modalRedPago'));
        document.querySelectorAll('#modulo-red-contadores-pagos tr.red-sup-row').forEach(tr => {
            const abrir = () => verDetalle(tr.dataset.id, tr.dataset.nombre);
            tr.addEventListener('click', abrir);
            tr.addEventListener('keydown', (ev) => { if (ev.key === 'Enter') abrir(); });
        });
        if (typeof window.CMG_initSort === 'function') {
            // Sin «multi»: el motor guarda el orden y recarga la página (la tabla la pinta el servidor).
            window.CMG_initSort(CFG.modulo, () => {}, { sorts: CFG.sorts });
        }
    });
})();
