/**
 * Red Contable — supervisión de CMG: solicitudes de trabajo de las empresas.
 *
 * Listado con pestañas (Por asignar / En curso / Por revisar / Cerradas / Todas), buscador
 * estándar, orden múltiple, paginación y exportaciones; ficha de la solicitud con la
 * asignación (miembro, revisor, acceso, instrucciones), los dos hilos de mensajes
 * (empresa y Red) y Cancelar.
 *
 * Depende de window.RCT_CFG (lo inyecta la vista).
 */
(function () {
    'use strict';

    const CFG = window.RCT_CFG;

    let sorter = null;
    let modal = null;
    let tarea = null;
    let ocupado = false;

    const $ = (id) => document.getElementById(id);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const mostrar = (id, si) => $(id).classList.toggle('d-none', !si);
    const txt = (id, v) => { $(id).textContent = (v === null || v === undefined || v === '') ? '—' : String(v); };

    function aviso(json) {
        Swal.fire('No se pudo completar', (json && json.mensaje) || 'Error desconocido.', 'error');
    }

    // ─── Listado ────────────────────────────────────────────────────────────────

    window.currentSorts = CFG.sorts || [];
    let vista = CFG.vista;

    async function buscar(page = 1) {
        const term = $('rct-buscar').value.trim();
        const orden = window.CMG_ordenParam ? window.CMG_ordenParam(window.currentSorts) : '';
        const tbody = $('tbodyRct');
        tbody.classList.add('fm-cargando-target');
        try {
            const qs = `vista=${encodeURIComponent(vista)}&b=${encodeURIComponent(term)}&page=${page}&orden=${encodeURIComponent(orden)}`;
            const res = await fetch(`${CFG.url}/searchTareasAjax?${qs}`);
            const data = await res.json();
            if (!data.ok) { aviso(data); return; }
            window.currentPage = page;
            tbody.innerHTML = data.rows;
            $('paginationContainer').innerHTML = data.pagination;
            $('paginationInfo').textContent = data.info;
            $('btnExportPdf').href = data.pdf_url;
            $('btnExportExcel').href = data.excel_url;
            document.querySelectorAll('#rct-vistas [data-conteo]').forEach(b => { b.textContent = (data.conteos || {})[b.dataset.conteo] ?? 0; });
            if (sorter) sorter.refreshIcons();
            history.replaceState(null, '', `${location.pathname}?vista=${encodeURIComponent(vista)}`);
        } catch (e) {
            console.error(e);
        } finally {
            tbody.classList.remove('fm-cargando-target');
        }
    }
    window.RCT_pagina = (n) => buscar(n);
    window.RCT_buscar = (n = 1) => buscar(n);

    function elegirVista(nueva) {
        vista = nueva;
        document.querySelectorAll('#rct-vistas .nav-link').forEach(a => {
            const activa = a.dataset.vista === vista;
            a.classList.toggle('active', activa);
            const b = a.querySelector('[data-conteo]');
            if (b) b.className = 'badge rounded-pill ms-1 ' + (activa ? 'bg-white text-primary' : 'bg-secondary bg-opacity-10 text-secondary');
        });
        buscar(1);
    }

    // ─── Ficha ─────────────────────────────────────────────────────────────────

    function etiquetaMiembro(m) {
        let t = `${m.nombres} — ${m.nivel_txt} · ${m.carga} abierta${m.carga === 1 ? '' : 's'}`;
        if (m.es_contador_empresa) t += ' · ★ contador de la empresa';
        else if (m.conoce_empresa) t += ' · ya trabaja en la empresa';
        if (!m.alcanza) t += ' (nivel insuficiente)';
        return t;
    }

    const ORDEN_NIVEL = { auxiliar: 1, contador: 2, auditor: 3 };

    function pintarMiembros(t) {
        const sel = $('rct-miembro');
        sel.innerHTML = '<option value="">— Elige un miembro —</option>' + t.miembros.map(m =>
            `<option value="${m.id}" ${m.alcanza ? '' : 'disabled'} ${m.id === t.id_miembro ? 'selected' : ''}>${esc(etiquetaMiembro(m))}</option>`
        ).join('');
        if (!t.miembros.length) {
            $('rct-miembro-ayuda').textContent = 'Todavía no hay miembros activos en la Red.';
        } else {
            $('rct-miembro-ayuda').textContent = t.reasignable || !t.id_miembro
                ? `«${t.tipo_txt}» pide como mínimo ${t.nivel_minimo_txt}.`
                : 'El trabajo ya empezó: no se puede cambiar a quien lo hace.';
        }
        pintarRevisores();
    }

    /** El revisor depende del nivel de quien hace el trabajo: solo niveles más altos. */
    function pintarRevisores() {
        if (!tarea) return;
        const idM = parseInt($('rct-miembro').value, 10) || 0;
        const m = tarea.miembros.find(x => x.id === idM);
        const nivel = m ? (ORDEN_NIVEL[m.nivel] || 0) : 0;
        const actual = parseInt($('rct-revisor').value, 10) || tarea.id_revisor || 0;
        const ops = tarea.miembros.filter(r => r.id !== idM && (ORDEN_NIVEL[r.nivel] || 0) > nivel && nivel > 0);
        $('rct-revisor').innerHTML = '<option value="">Supervisor de CMG</option>' + ops.map(r =>
            `<option value="${r.id}" ${r.id === actual ? 'selected' : ''}>${esc(r.nombres)} — ${esc(r.nivel_txt)}</option>`
        ).join('');
    }

    function pintarHilo(canal, mensajes) {
        const cont = $(`rct-hilo-${canal}`);
        const lista = mensajes.filter(m => m.canal === canal);
        cont.innerHTML = lista.length
            ? lista.map(m => {
                const quien = m.autor === 'supervisor' ? `Supervisor CMG · ${m.nombre}` : (m.autor === 'empresa' ? `Empresa · ${m.nombre}` : `Red · ${m.nombre}`);
                return `<div class="rct-msg ${m.autor === 'supervisor' ? 'sup' : 'otro'}"><small>${esc(quien)} · ${esc(m.fecha)}</small>${esc(m.texto)}</div>`;
            }).join('')
            : '<div class="text-muted small text-center py-3">Sin mensajes.</div>';
        cont.scrollTop = cont.scrollHeight;
    }

    function pintar(t) {
        tarea = t;
        txt('rct-titulo-modal', `Solicitud #${t.id}`);
        $('rct-estado').innerHTML = t.estado_badge;   // HTML armado y escapado en el servidor
        txt('rct-empresa', `${t.empresa} · RUC ${t.empresa_ruc}`);
        txt('rct-seudonimo', t.seudonimo);
        txt('rct-tipo', t.tipo_txt);
        txt('rct-minimo', t.nivel_minimo_txt);
        txt('rct-limite', t.fecha_limite);
        txt('rct-titulo', t.titulo);
        txt('rct-descripcion', t.descripcion);
        txt('rct-solicitante', t.solicitante);
        txt('rct-fecha', t.fecha);
        $('rct-adjuntos').innerHTML = t.adjuntos.length
            ? t.adjuntos.map(a => `<a href="${esc(a.url)}" class="d-block small text-truncate"><i class="bi bi-paperclip me-1"></i>${esc(a.nombre)}</a>`).join('')
            : '<span class="text-muted small">Sin archivos.</span>';
        txt('rct-motivo', t.motivo);
        // Registros de la Red (paso 7): conteo por estado y enlace a la pantalla de revisión.
        const c = t.conteo || {};
        const totalReg = (c.pendiente || 0) + (c.aprobado || 0) + (c.devuelto || 0) + (c.rechazado || 0);
        txt('rct-registros', totalReg
            ? `Por revisar ${c.pendiente || 0} · Aprobados ${c.aprobado || 0} · Devueltos ${c.devuelto || 0} · Rechazados ${c.rechazado || 0}`
            : 'Todavía no hay registros.');
        $('rct-revisar').href = t.url_revisar;
        mostrar('rct-revisar', totalReg > 0);
        mostrar('rct-wrap-motivo', !!t.motivo);
        mostrar('rct-aviso-pausa', t.abierta && !t.red_activa);

        pintarMiembros(t);
        $('rct-acceso').value = t.acceso_hasta || '';
        $('rct-instrucciones').value = '';

        pintarHilo('empresa', t.mensajes);
        pintarHilo('red', t.mensajes);

        estadoControles();
    }

    /** Qué se puede tocar según la solicitud y el permiso (también tras cada envío). */
    function estadoControles() {
        const t = tarea;
        if (!t) return;
        const d = CFG.puedeDecidir && t.abierta;
        $('rct-miembro').disabled = !d || !!(t.id_miembro && !t.reasignable);
        ['rct-revisor', 'rct-acceso', 'rct-instrucciones', 'rct-msg-empresa'].forEach(id => { $(id).disabled = !d; });
        $('rct-msg-red').disabled = !d || !t.id_miembro;
        $('rct-msg-red').placeholder = t.id_miembro ? 'Escribe un mensaje...' : 'Asigna primero la solicitud.';
        document.querySelectorAll('[data-enviar]').forEach(b => { b.disabled = !d || (b.dataset.enviar === 'red' && !t.id_miembro); });
        $('rct-btn-asignar').disabled = false;
        $('rct-btn-cancelar').disabled = false;
        mostrar('rct-btn-asignar', d && t.red_activa);
        mostrar('rct-btn-cancelar', d);
    }

    async function abrir(id) {
        try {
            const res = await fetch(`${CFG.url}/getTareaAjax?id=${encodeURIComponent(id)}`);
            const json = await res.json();
            if (!json.ok) { aviso(json); return; }
            pintar(json.tarea);
            modal.show();
        } catch (e) {
            Swal.fire('Error de conexión', 'No se pudo abrir la solicitud.', 'error');
        }
    }
    window.RCT_abrir = abrir;

    /** Envía una acción. La bandera `ocupado` va antes del primer await (§8). */
    async function enviar(accion, datos, boton, exito = true) {
        if (!tarea || ocupado) return false;
        ocupado = true;
        if (boton) boton.disabled = true;
        try {
            const fd = new FormData();
            fd.append('id', tarea.id);
            Object.entries(datos || {}).forEach(([k, v]) => fd.append(k, v));
            const res = await fetch(`${CFG.url}/${accion}`, { method: 'POST', body: fd });
            const json = await res.json();
            if (!json.ok) { aviso(json); return false; }
            if (json.tarea) pintar(json.tarea);
            if (exito) Swal.fire({ icon: 'success', title: json.mensaje, timer: 2600, showConfirmButton: false });
            buscar(window.currentPage || 1);
            return true;
        } catch (e) {
            Swal.fire('Error de conexión', 'No se pudo contactar al servidor.', 'error');
            return false;
        } finally {
            ocupado = false;
            estadoControles();
        }
    }

    function asignar() {
        enviar('asignarTareaAjax', {
            id_miembro: $('rct-miembro').value,
            id_revisor: $('rct-revisor').value,
            acceso_hasta: $('rct-acceso').value,
            instrucciones: $('rct-instrucciones').value
        }, $('rct-btn-asignar'));
    }

    async function mandarMensaje(canal, boton) {
        const area = $(`rct-msg-${canal}`);
        const mensaje = area.value.trim();
        if (!mensaje) return;
        const ok = await enviar('mensajeTareaAjax', { canal, mensaje }, boton, false);
        if (ok) $(`rct-msg-${canal}`).value = '';
    }

    async function cancelar() {
        if (!tarea) return;
        const r = await Swal.fire({
            icon: 'warning',
            title: `¿Cancelar la solicitud #${tarea.id}?`,
            html: '<div class="small">La Red deja de tener acceso. La empresa verá el motivo.</div>',
            input: 'textarea',
            inputLabel: 'Motivo',
            showCancelButton: true,
            confirmButtonText: 'Sí, cancelar',
            cancelButtonText: 'Volver',
            confirmButtonColor: '#dc3545',
            inputValidator: (v) => (!v || !v.trim()) ? 'Escribe el motivo.' : undefined
        });
        if (r.isConfirmed) enviar('cancelarTareaAjax', { motivo: r.value }, $('rct-btn-cancelar'));
    }

    // ─── Arranque ───────────────────────────────────────────────────────────────

    document.addEventListener('DOMContentLoaded', () => {
        modal = new bootstrap.Modal($('modalRedTarea'));
        window.currentPage = CFG.page || 1;

        document.querySelectorAll('#rct-vistas .nav-link').forEach(a => {
            a.addEventListener('click', (e) => { e.preventDefault(); if (a.dataset.vista !== vista) elegirVista(a.dataset.vista); });
        });
        $('rct-miembro').addEventListener('change', pintarRevisores);
        $('rct-btn-asignar').addEventListener('click', asignar);
        $('rct-btn-cancelar').addEventListener('click', cancelar);
        document.querySelectorAll('[data-enviar]').forEach(b => b.addEventListener('click', () => mandarMensaje(b.dataset.enviar, b)));

        if (typeof window.CMG_initSort === 'function') {
            sorter = window.CMG_initSort(CFG.modulo, (col, dir, sorts) => {
                window.currentSorts = sorts;
                buscar(1);
            }, { sorts: window.currentSorts, multi: true });
        }
    });
})();
