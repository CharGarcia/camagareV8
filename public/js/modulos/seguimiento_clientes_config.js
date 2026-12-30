/** Seguimiento a clientes: modal de configuración (reglas, comisión, guion y preguntas). Solo niveles 2 y 3. */
document.addEventListener('DOMContentLoaded', () => {
    'use strict';
    const CFG = window.SEG_CFG;
    const $ = (id) => document.getElementById(id);
    const btn = $('seg-btn-config');
    const f = $('sq-form');
    if (!btn || !f) return;
    const cuerpo = $('sc-cuerpo');
    const guardar = $('sc-guardar');   // no existe sin permiso de Modificar
    const modal = new bootstrap.Modal($('modalSegConfig'));
    const elPregunta = $('modalSegPregunta');
    const modalPregunta = new bootstrap.Modal(elPregunta);
    let ocupado = false;

    async function contenido() {
        try {
            const j = await (await fetch(`${CFG.url}/configuracionAjax`)).json();
            if (j.ok) return j.html;
            Swal.fire('No se pudo completar', j.mensaje || 'Error desconocido.', 'error');
        } catch (e) { Swal.fire('Error de conexión', 'No se pudo contactar al servidor.', 'error'); }
        return null;
    }

    async function abrirConfig() {
        if (ocupado) return;
        ocupado = true;
        btn.disabled = true;
        const html = await contenido();
        ocupado = false;
        btn.disabled = false;
        if (html === null) return;
        cuerpo.innerHTML = html;
        guardar?.classList.remove('d-none');
        modal.show();
    }

    /** Repinta solo las tablas: lo escrito en las otras pestañas no se pierde. */
    async function refrescarTablas() {
        modalPregunta.hide();
        const html = await contenido();
        if (html === null) return;
        const doc = new DOMParser().parseFromString(html, 'text/html');
        ['sq-tabla', 'sx-tabla'].forEach(id => $(id).replaceWith(document.importNode(doc.getElementById(id), true)));
    }

    async function enviar(accion, fd, alTerminar) {
        if (ocupado) return;
        ocupado = true;
        try {
            const j = await (await fetch(`${CFG.url}/${accion}`, { method: 'POST', body: fd })).json();
            if (!j.ok) { Swal.fire('No se pudo completar', j.mensaje || 'Error desconocido.', 'error'); return; }
            await alTerminar();
            Swal.fire({ icon: 'success', title: j.mensaje, timer: 1600, showConfirmButton: false });
        } catch (e) { Swal.fire('Error de conexión', 'No se pudo contactar al servidor.', 'error'); } finally { ocupado = false; }
    }

    function guardarConfig() {
        const form = $('seg-config');
        const malo = form.querySelector('input:invalid, textarea:invalid, select:invalid');
        if (malo) {   // el campo puede estar en otra pestaña: se muestra antes de avisar
            bootstrap.Tab.getOrCreateInstance(cuerpo.querySelector(`[data-bs-target="#${malo.closest('.tab-pane').id}"]`)).show();
            malo.reportValidity();
            return;
        }
        enviar('guardarConfigAjax', new FormData(form), () => { modal.hide(); window.SEG_pagina(1); });
    }

    function porTipo() {
        const t = f.tipo.value;
        $('sq-w-opciones').classList.toggle('d-none', t !== 'opciones');
        $('sq-w-na').classList.toggle('d-none', !t.startsWith('escala'));
    }

    function abrirPregunta(p) {
        if (!CFG.editar) return;
        f.reset();
        f.elements.id.value = p ? p.id : 0;
        if (p) {
            ['texto', 'tipo', 'opciones', 'texto_na', 'orden', 'estado'].forEach(k => { f.elements[k].value = p[k]; });
            f.elements.obligatoria.checked = p.obligatoria;
        }
        f.querySelectorAll('[name="etapas[]"]').forEach(c => { c.checked = p ? p.etapas.includes(c.value) : true; });
        $('sq-eliminar').classList.toggle('d-none', !p);
        porTipo();
        modalPregunta.show();
    }

    btn.addEventListener('click', abrirConfig);
    guardar?.addEventListener('click', guardarConfig);
    cuerpo.addEventListener('submit', (e) => { e.preventDefault(); if (guardar && !guardar.classList.contains('d-none')) guardarConfig(); });
    cuerpo.addEventListener('shown.bs.tab', (e) => guardar?.classList.toggle('d-none', ['#sc-preguntas', '#sc-excluidos'].includes(e.target.dataset.bsTarget)));
    cuerpo.addEventListener('click', (e) => {
        if (e.target.closest('#sq-nueva')) { abrirPregunta(null); return; }
        const inc = e.target.closest('[data-incluir]');
        if (inc) {
            const fd = new FormData();
            fd.append('ruc', inc.dataset.incluir);
            enviar('incluirClienteAjax', fd, async () => { await refrescarTablas(); window.SEG_pagina(1); });
            return;
        }
        const tr = e.target.closest('[data-pregunta]');
        if (tr) abrirPregunta(JSON.parse(tr.dataset.pregunta));
    });
    // app.css fija todos los modales en 5060: el de la pregunta va encima del de configuración.
    elPregunta.addEventListener('show.bs.modal', () => {
        elPregunta.style.setProperty('z-index', '5080', 'important');
        setTimeout(() => [...document.querySelectorAll('.modal-backdrop')].pop()?.style.setProperty('z-index', '5075', 'important'), 0);
    });
    f.tipo.addEventListener('change', porTipo);
    f.addEventListener('submit', (e) => { e.preventDefault(); enviar('guardarPreguntaAjax', new FormData(f), refrescarTablas); });
    $('sq-eliminar').addEventListener('click', async () => {
        const r = await Swal.fire({ icon: 'warning', title: '¿Eliminar la pregunta?', text: 'Las respuestas ya guardadas se conservan.', showCancelButton: true, confirmButtonText: 'Sí, eliminar', cancelButtonText: 'Volver', confirmButtonColor: '#dc3545' });
        if (!r.isConfirmed) return;
        const fd = new FormData();
        fd.append('id', f.elements.id.value);
        enviar('eliminarPreguntaAjax', fd, refrescarTablas);
    });
});
