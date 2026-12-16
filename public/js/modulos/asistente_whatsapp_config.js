/**
 * Asistente WhatsApp — configuración de la empresa (modulos/asistente-whatsapp-config).
 * El token CSRF lo adjunta public/js/csrf.js.
 */
(function () {
    'use strict';
    const URL_MOD = window.AWC_URL;
    let guardando = false;

    // ?tab=consumo (aviso de créditos del navbar) abre directo esa pestaña.
    const tabInicial = new URLSearchParams(location.search).get('tab');
    if (tabInicial && /^[a-z]+$/.test(tabInicial)) {
        const btn = document.querySelector(`[data-bs-target="#awc-${tabInicial}"]`);
        if (btn && window.bootstrap) bootstrap.Tab.getOrCreateInstance(btn).show();
    }

    function avisar(icono, titulo, texto) {
        if (typeof Swal !== 'undefined') return Swal.fire({ icon: icono, title: titulo, text: texto || '', confirmButtonColor: '#198754' });
        alert(titulo + (texto ? '\n\n' + texto : ''));
        return Promise.resolve();
    }

    async function post(accion, fd) {
        const res = await (await fetch(`${URL_MOD}/${accion}`, { method: 'POST', body: fd })).json();
        if (!res.ok) throw new Error(res.mensaje || 'No se pudo guardar.');
        return res;
    }

    window.AWC_guardar = async function () {
        if (guardando) return;
        guardando = true;
        const btn = document.getElementById('awc-guardar');
        btn.disabled = true;
        try {
            const res = await post('guardarAjax', new FormData(document.getElementById('awc-form')));
            if (typeof Swal !== 'undefined') await Swal.fire({ icon: 'success', title: res.mensaje, timer: 1100, showConfirmButton: false });
            location.reload();
        } catch (e) {
            await avisar('error', 'No se pudo guardar', e.message);
            btn.disabled = false;
        } finally {
            guardando = false;
        }
    };

    // ── Paquetes de créditos (fase 4) ───────────────────────────────────────

    window.AWC_solicitarPaquete = async function () {
        if (guardando) return;
        const form = document.getElementById('awc-form-paquete');
        const creditos = form.querySelector('[name=creditos]').value;
        if (typeof Swal !== 'undefined') {
            const r = await Swal.fire({ icon: 'question', title: `¿Solicitar ${creditos} créditos a CaMaGaRe?`,
                text: 'Se suman cuando CaMaGaRe confirme el pago.', showCancelButton: true,
                confirmButtonText: 'Solicitar', cancelButtonText: 'Cancelar', confirmButtonColor: '#198754' });
            if (!r.isConfirmed) return;
        }
        guardando = true;
        const btn = document.getElementById('awc-solicitar');
        btn.disabled = true;
        try {
            const res = await post('solicitarPaqueteAjax', new FormData(form));
            if (typeof Swal !== 'undefined') await Swal.fire({ icon: 'success', title: res.mensaje, confirmButtonColor: '#198754' });
            location.href = `${URL_MOD}?tab=consumo`;
        } catch (e) {
            await avisar('error', 'No se pudo solicitar', e.message);
            btn.disabled = false;
        } finally {
            guardando = false;
        }
    };

    window.AWC_cancelarSolicitud = async function (id) {
        if (guardando) return;
        const ok = typeof Swal !== 'undefined'
            ? (await Swal.fire({ icon: 'warning', title: '¿Cancelar la solicitud?', showCancelButton: true, confirmButtonText: 'Sí, cancelar', cancelButtonText: 'No', confirmButtonColor: '#dc3545' })).isConfirmed
            : confirm('¿Cancelar la solicitud?');
        if (!ok) return;
        guardando = true;
        const fd = new FormData();
        fd.append('id', id);
        try {
            await post('cancelarSolicitudAjax', fd);
            location.href = `${URL_MOD}?tab=consumo`;
        } catch (e) {
            await avisar('error', 'No se pudo cancelar', e.message);
        } finally {
            guardando = false;
        }
    };

    window.AWC_usuario = async function (chk, idUsuario) {
        chk.disabled = true;
        const fd = new FormData();
        fd.append('id_usuario', idUsuario);
        fd.append('habilitado', chk.checked ? '1' : '0');
        try {
            await post('usuarioAjax', fd);
        } catch (e) {
            chk.checked = !chk.checked;
            await avisar('error', 'No se pudo cambiar', e.message);
        } finally {
            chk.disabled = false;
        }
    };

    // ── Probar: conversación con el asistente sin WhatsApp ─────────────────
    const chat = document.getElementById('awc-chat');
    const formProbar = document.getElementById('awc-form-probar');
    if (chat && formProbar) {
        const entrada = document.getElementById('awc-probar-texto');
        const btnEnviar = document.getElementById('awc-probar-enviar');
        let historial = [];
        let enCurso = false;

        // Formato de WhatsApp (*negrita*, _cursiva_) sobre texto ya escapado.
        const formatear = (t) => t.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))
            .replace(/\*([^*\n]+)\*/g, '<strong>$1</strong>')
            .replace(/(^|\s)_([^_\n]+)_/g, '$1<em>$2</em>')
            .replace(/\n/g, '<br>');

        function burbuja(rol, texto, pie) {
            const fila = document.createElement('div');
            fila.className = 'd-flex mb-2 ' + (rol === 'user' ? 'justify-content-end' : 'justify-content-start');
            const b = document.createElement('div');
            b.className = 'px-2 py-1 rounded-3 shadow-sm ' + (rol === 'user' ? 'bg-success bg-opacity-25' : 'bg-white');
            b.style.maxWidth = '80%';
            b.innerHTML = formatear(texto) + (pie ? `<div class="text-muted mt-1" style="font-size:.7rem;">${formatear(pie)}</div>` : '');
            fila.appendChild(b);
            chat.appendChild(fila);
            chat.scrollTop = chat.scrollHeight;
            return fila;
        }

        formProbar.addEventListener('submit', async function (ev) {
            ev.preventDefault();
            const texto = entrada.value.trim();
            if (!texto || enCurso) return;
            enCurso = true;
            btnEnviar.disabled = true;
            entrada.value = '';
            burbuja('user', texto);
            const espera = burbuja('assistant', 'Escribiendo…');
            const fd = new FormData();
            fd.append('texto', texto);
            fd.append('historial', JSON.stringify(historial));
            try {
                // Mismo texto dos veces es intencional (dos preguntas iguales): no se agrupa.
                const res = await (await fetch(`${URL_MOD}/probarAjax`, { method: 'POST', body: fd, headers: { 'X-Permitir-Repetido': '1' } })).json();
                espera.remove();
                if (!res.ok) {
                    burbuja('assistant', '⚠ ' + (res.mensaje || 'No se pudo procesar.'));
                    return;
                }
                const pie = res.creditos > 0 ? `${res.creditos} crédito(s) consumido(s)` : 'Sin costo';
                burbuja('assistant', res.respuesta, pie);
                historial.push({ rol: 'user', texto: texto }, { rol: 'assistant', texto: res.respuesta });
                historial = historial.slice(-12);
            } catch (e) {
                espera.remove();
                burbuja('assistant', '⚠ Error de conexión. Intenta de nuevo.');
            } finally {
                enCurso = false;
                btnEnviar.disabled = false;
                entrada.focus();
            }
        });

        document.getElementById('awc-probar-limpiar').addEventListener('click', function () {
            historial = [];
            chat.innerHTML = '';
            entrada.focus();
        });
    }
    // Ícono (?) de ayuda de cada campo. Bootstrap se carga al final de la página, después de este archivo.
    window.addEventListener('load', () => {
        if (typeof bootstrap === 'undefined') return;
        document.querySelectorAll('.awc-ayuda[data-bs-toggle="tooltip"]').forEach(el => new bootstrap.Tooltip(el, { trigger: 'hover focus' }));
    });
})();
