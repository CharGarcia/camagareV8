/** Configuración del seguimiento a clientes: reglas, guion y preguntas. */
document.addEventListener('DOMContentLoaded', () => {
    'use strict';
    const URL_BASE = window.SEG_CONFIG_URL;
    const f = document.getElementById('sq-form');
    const modal = new bootstrap.Modal(document.getElementById('modalSegPregunta'));
    let ocupado = false;

    async function enviar(accion, fd, alTerminar) {
        if (ocupado) return;
        ocupado = true;
        try {
            const j = await (await fetch(`${URL_BASE}/${accion}`, { method: 'POST', body: fd })).json();
            if (!j.ok) { Swal.fire('No se pudo completar', j.mensaje || 'Error desconocido.', 'error'); return; }
            await Swal.fire({ icon: 'success', title: j.mensaje, timer: 1600, showConfirmButton: false });
            if (alTerminar) alTerminar();
        } catch (e) { Swal.fire('Error de conexión', 'No se pudo contactar al servidor.', 'error'); } finally { ocupado = false; }
    }

    function porTipo() {
        const t = f.tipo.value;
        document.getElementById('sq-w-opciones').classList.toggle('d-none', t !== 'opciones');
        document.getElementById('sq-w-na').classList.toggle('d-none', !t.startsWith('escala'));
    }

    function abrir(p) {
        if (!window.SEG_CONFIG_EDITA) return;
        f.reset();
        f.elements.id.value = p ? p.id : 0;
        if (p) {
            ['texto', 'tipo', 'opciones', 'texto_na', 'orden', 'estado'].forEach(k => { f.elements[k].value = p[k]; });
            f.elements.obligatoria.checked = p.obligatoria;
        }
        f.querySelectorAll('[name="etapas[]"]').forEach(c => { c.checked = p ? p.etapas.includes(c.value) : true; });
        document.getElementById('sq-eliminar').classList.toggle('d-none', !p);
        porTipo();
        modal.show();
    }

    document.getElementById('seg-config').addEventListener('submit', (e) => { e.preventDefault(); enviar('guardarConfigAjax', new FormData(e.target)); });
    document.getElementById('sq-nueva')?.addEventListener('click', () => abrir(null));
    document.querySelectorAll('[data-pregunta]').forEach(tr => tr.addEventListener('click', () => abrir(JSON.parse(tr.dataset.pregunta))));
    f.tipo.addEventListener('change', porTipo);
    f.addEventListener('submit', (e) => { e.preventDefault(); enviar('guardarPreguntaAjax', new FormData(f), () => location.reload()); });
    document.getElementById('sq-eliminar').addEventListener('click', async () => {
        const r = await Swal.fire({ icon: 'warning', title: '¿Eliminar la pregunta?', text: 'Las respuestas ya guardadas se conservan.', showCancelButton: true, confirmButtonText: 'Sí, eliminar', cancelButtonText: 'Volver', confirmButtonColor: '#dc3545' });
        if (!r.isConfirmed) return;
        const fd = new FormData();
        fd.append('id', f.elements.id.value);
        enviar('eliminarPreguntaAjax', fd, () => location.reload());
    });
});
