/**
 * Normativa para la IA (/config/normativa-ia, solo nivel 3).
 */
(function () {
    'use strict';
    const URL = window.NI_URL;
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    async function pedir(accion, opciones) {
        const sep = URL.includes('?') ? '&' : '?';
        const r = await fetch(URL + sep + 'action=' + accion + (opciones.query ? '&' + opciones.query : ''), {
            method: opciones.body ? 'POST' : 'GET', body: opciones.body || undefined,
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });
        return r.json();
    }

    let guardando = false;
    document.getElementById('ni-form')?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (guardando) return;
        guardando = true;
        const btn = document.getElementById('ni-guardar');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Procesando…';
        try {
            const j = await pedir('guardar', { body: new FormData(ev.target) });
            if (!j.ok) { Swal.fire('Normativa', j.mensaje || 'No se pudo cargar.', 'warning'); return; }
            await Swal.fire({ icon: 'success', title: 'Documento cargado', text: j.mensaje });
            location.reload();
        } catch (e) {
            console.error(e);
            Swal.fire('Normativa', 'Error de conexión. Revise la lista antes de volver a cargarlo.', 'error');
        } finally {
            guardando = false;
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-upload me-1"></i>Cargar';
        }
    });

    document.addEventListener('click', async (ev) => {
        const ver = ev.target.closest('[data-ni-ver]');
        const acc = ev.target.closest('[data-ni-accion]');
        if (ver) {
            const j = await pedir('fragmentos', { query: 'id=' + ver.dataset.niVer });
            const cont = document.getElementById('ni-fragmentos');
            cont.innerHTML = !j.ok ? esc(j.mensaje) : (j.fragmentos || []).map((f) =>
                '<div class="border rounded p-2 mb-2"><div class="fw-semibold mb-1">#' + (f.indice + 1)
                + (f.referencia ? ' · ' + esc(f.referencia) : ' · <span class="text-warning">sin referencia detectada</span>')
                + (f.pagina ? ' · pág. ' + f.pagina : '') + '</div><div class="text-muted">' + esc(f.contenido) + '…</div></div>').join('')
                || '<div class="text-muted">Sin fragmentos.</div>';
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalNormativaFragmentos')).show();
            return;
        }
        if (acc) {
            const textos = {
                baja: ['¿Dar de baja el documento?', 'La IA dejará de citarlo. Las propuestas que ya lo citaron conservan la cita.'],
                reactivar: ['¿Reactivar el documento?', 'La IA podrá volver a citarlo.'],
                eliminar: ['¿Eliminar el documento?', 'Se elimina de la biblioteca (eliminación lógica). Si solo dejó de regir, mejor dele de baja o ponga la fecha «hasta».'],
            }[acc.dataset.niAccion];
            const ok = await Swal.fire({ icon: 'question', title: textos[0], text: textos[1], showCancelButton: true, confirmButtonText: 'Sí', cancelButtonText: 'Cancelar' });
            if (!ok.isConfirmed) return;
            const j = await pedir(acc.dataset.niAccion, { body: new URLSearchParams({ id: acc.dataset.id }) });
            if (!j.ok) { Swal.fire('Normativa', j.mensaje || 'No se pudo.', 'warning'); return; }
            location.reload();
        }
    });

    document.getElementById('ni-probar')?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const q = new URLSearchParams(new FormData(ev.target)).toString();
        const cont = document.getElementById('ni-resultados');
        cont.innerHTML = '<span class="text-muted">Buscando…</span>';
        const j = await pedir('probar', { query: q });
        if (!j.ok) { cont.textContent = j.mensaje || 'No se pudo buscar.'; return; }
        cont.innerHTML = (j.resultados || []).map((r) =>
            '<div class="border rounded p-2 mb-1"><div class="fw-semibold">' + esc(r.fuente) + ' · ' + esc(r.referencia)
            + ' <span class="text-muted fw-normal">— ' + esc(r.documento) + ' · ' + esc(r.vigencia) + '</span></div>'
            + '<div class="text-muted">' + esc(String(r.texto).substring(0, 400)) + '…</div></div>').join('')
            || '<span class="text-muted">Ningún fragmento vigente coincide.</span>';
    });
})();
