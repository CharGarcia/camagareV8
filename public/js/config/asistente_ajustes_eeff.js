/**
 * Asistente de ajustes (EEFF) (/config/asistente-ajustes-eeff, solo nivel 3).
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
            if (!j.ok) { Swal.fire('Asistente de ajustes', j.mensaje || 'No se pudo guardar.', 'warning'); return; }
            await Swal.fire({ icon: 'success', title: 'Guardado', text: j.mensaje, timer: 1800, showConfirmButton: false });
            location.reload();
        } catch (e) {
            console.error(e);
            Swal.fire('Asistente de ajustes', 'Error de conexión. Recargue la página para ver si se guardó.', 'error');
        } finally {
            guardando = false;
            btn.disabled = false;
        }
    });
})();
