/**
 * Asistente WhatsApp — configuración de la empresa (modulos/asistente-whatsapp-config).
 * El token CSRF lo adjunta public/js/csrf.js.
 */
(function () {
    'use strict';
    const URL_MOD = window.AWC_URL;
    let guardando = false;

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
})();
