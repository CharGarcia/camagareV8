/**
 * Mi perfil → Asistente por WhatsApp: vincular / desvincular el celular.
 * El usuario ENVÍA «VINCULAR 123456» desde su WhatsApp; así queda probado que el
 * número es suyo. El token CSRF lo adjunta public/js/csrf.js.
 */
(function () {
    'use strict';

    const cfg = window.PERFIL_WA || {};
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => (
        { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
    ));
    let enCurso = false;

    async function post(accion) {
        const res = await (await fetch(`${cfg.url}/${accion}`, { method: 'POST' })).json();
        if (!res.ok) throw new Error(res.mensaje || 'No se pudo completar.');
        return res;
    }

    function avisar(icono, titulo, texto) {
        if (typeof Swal !== 'undefined') return Swal.fire({ icon: icono, title: titulo, text: texto || '' });
        alert(titulo + (texto ? '\n\n' + texto : ''));
        return Promise.resolve();
    }

    window.PERFIL_waCodigo = async function () {
        if (enCurso) return;
        enCurso = true;
        const caja = document.getElementById('perfil-wa-codigo');
        try {
            const r = await post('whatsapp-codigo');
            const texto = `VINCULAR ${r.codigo}`;
            let html = `<div class="border rounded-3 p-2 bg-light">
                Envía este mensaje desde tu WhatsApp (vence en ${r.minutos} minutos):
                <div class="fs-5 fw-bold font-monospace my-1">${esc(texto)}</div>`;
            if (cfg.central) {
                html += `<a class="btn btn-success btn-sm" target="_blank" rel="noopener"
                            href="https://wa.me/${encodeURIComponent(cfg.central)}?text=${encodeURIComponent(texto)}">
                            <i class="bi bi-whatsapp me-1"></i>Abrir WhatsApp y enviar</a>
                         <div class="text-muted mt-1">Al número de CaMaGaRe +${esc(cfg.central)}.</div>`;
            }
            if (cfg.propias && cfg.propias.length) {
                html += `<div class="text-muted mt-1">${cfg.central ? 'O al' : 'Al'} número de WhatsApp de: ${cfg.propias.map(esc).join(', ')}.</div>`;
            }
            html += `<div class="text-muted mt-1">Cuando el asistente te confirme, recarga esta página.</div></div>`;
            caja.innerHTML = html;
            caja.classList.remove('d-none');
        } catch (e) {
            await avisar('error', 'No se pudo generar el código', e.message);
        } finally {
            enCurso = false;
        }
    };

    window.PERFIL_waDesvincular = async function () {
        const ok = typeof Swal !== 'undefined'
            ? (await Swal.fire({ icon: 'warning', title: '¿Desvincular este celular?', text: 'Ya no podrás usar el asistente hasta vincularlo de nuevo.', showCancelButton: true, confirmButtonText: 'Desvincular', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc3545' })).isConfirmed
            : confirm('¿Desvincular este celular?');
        if (!ok || enCurso) return;
        enCurso = true;
        try {
            await post('whatsapp-desvincular');
            location.reload();
        } catch (e) {
            await avisar('error', 'No se pudo desvincular', e.message);
        } finally {
            enCurso = false;
        }
    };
})();
