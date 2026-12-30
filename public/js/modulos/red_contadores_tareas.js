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
            if (b) b.className = 'badge rounded-pill ms-1 ' + (activa ? 'bg-primary bg-opacity-10 text-primary' : 'bg-secondary bg-opacity-10 text-secondary');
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

    /**
     * El revisor depende del nivel de quien hace el trabajo: niveles más altos; en los
     * trabajos de lectura (fase 2) también el mismo nivel, desde Contador.
     */
    function pintarRevisores() {
        if (!tarea) return;
        const idM = parseInt($('rct-miembro').value, 10) || 0;
        const m = tarea.miembros.find(x => x.id === idM);
        const nivel = m ? (ORDEN_NIVEL[m.nivel] || 0) : 0;
        const actual = parseInt($('rct-revisor').value, 10) || tarea.id_revisor || 0;
        const sirve = (r) => {
            const nr = ORDEN_NIVEL[r.nivel] || 0;
            return tarea.mismo_nivel ? (nr >= nivel && nr >= (ORDEN_NIVEL.contador || 2)) : nr > nivel;
        };
        const ops = tarea.miembros.filter(r => r.id !== idM && nivel > 0 && sirve(r));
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
        txt('rct-periodo', t.periodo_txt);
        $('rct-wrap-periodo').classList.toggle('d-none', !t.periodo_txt);
        $('rct-wrap-diagnostico').classList.toggle('d-none', !t.diagnosticable);
        txt('rct-diagnostico', t.diagnostico_txt || 'Aún no se diagnostica: la Red verá vacía la pestaña «Sin asiento».');
        txt('rct-revisor-ayuda', t.mismo_nivel
            ? 'Contador o auditor, del mismo nivel o más alto que quien lo hace. Sin revisor de la Red, revisa el supervisor de CMG.'
            : 'Siempre alguien de un nivel más alto. Sin revisor de la Red, revisa el supervisor de CMG.');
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
        mostrar('rct-wrap-propuestas', t.tipo === 'cuentas_asientos');
        mostrar('rct-wrap-revision', !!t.con_hallazgos);
        txt('rct-hallazgos', t.hallazgos_txt || 'Aún no se toman: la Red verá vacía la pestaña «Hallazgos».');
        $('rct-observaciones').innerHTML = '';
        $('rct-propuestas').innerHTML = '';
        mostrar('rct-aviso-pausa', t.abierta && !t.red_activa);

        pintarMiembros(t);
        $('rct-acceso').value = t.acceso_hasta || '';
        $('rct-instrucciones').value = '';
        $('rct-valor').value = t.valor_acordado || '';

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
        ['rct-revisor', 'rct-acceso', 'rct-valor', 'rct-instrucciones', 'rct-msg-empresa'].forEach(id => { $(id).disabled = !d; });
        $('rct-msg-red').disabled = !d || !t.id_miembro;
        $('rct-msg-red').placeholder = t.id_miembro ? 'Escribe un mensaje...' : 'Asigna primero la solicitud.';
        document.querySelectorAll('[data-enviar]').forEach(b => { b.disabled = !d || (b.dataset.enviar === 'red' && !t.id_miembro); });
        $('rct-btn-asignar').disabled = false;
        $('rct-btn-cancelar').disabled = false;
        $('rct-btn-diagnostico').disabled = false;
        mostrar('rct-btn-diagnostico', d && t.red_activa && t.diagnosticable);
        $('rct-btn-hallazgos').disabled = false;
        mostrar('rct-btn-hallazgos', d && t.red_activa && t.con_hallazgos);
        mostrar('rct-btn-asignar', d && t.red_activa);
        mostrar('rct-btn-cancelar', d);
    }

    /** Propuestas de cuenta de la Red: el supervisor decide todas (también cuentas nuevas). */
    function verPropuestas() {
        if (!tarea || !window.RedPropuestas) return;
        window.RedPropuestas.cargar($('rct-propuestas'), {
            urlListar: `${CFG.url}/propuestasTareaAjax`,
            urlDecidir: `${CFG.url}/decidirPropuestaAjax`,
            idTarea: tarea.id,
        });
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
            valor_acordado: $('rct-valor').value,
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

    /** Ensayo pesado (genera cada asiento y lo deshace): avisa mientras corre. */
    async function diagnosticar() {
        if (!tarea || ocupado) return;
        const boton = $('rct-btn-diagnostico');
        const html = boton.innerHTML;
        boton.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Diagnosticando…';
        try {
            await enviar('diagnosticoTareaAjax', {}, boton);
        } finally {
            boton.innerHTML = html;
        }
    }

    // ─── Revisión contable: hallazgos, observaciones e informe (fase 2, paso 6) ─

    async function actualizarHallazgos() {
        if (!tarea || ocupado) return;
        const boton = $('rct-btn-hallazgos');
        const html = boton.innerHTML;
        boton.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Revisando…';
        try {
            await enviar('hallazgosTareaAjax', {}, boton);
        } finally {
            boton.innerHTML = html;
        }
    }

    function tarjetaObservacion(o) {
        const colorImp = { alta: 'danger', media: 'warning', baja: 'secondary' }[o.importancia] || 'secondary';
        let h = `<div class="border rounded-3 p-2 mb-2"><div class="d-flex justify-content-between gap-2 flex-wrap"><div class="small">`
              + `<span class="badge bg-${colorImp} bg-opacity-10 text-${colorImp} me-1">${esc(o.importancia_txt)}</span>`
              + `<span class="fw-semibold">${esc(o.tipo_txt)}</span> · ${esc(o.sobre)}</div>`
              + `<span class="badge bg-${o.estado_color} bg-opacity-10 text-${o.estado_color} align-self-start">${esc(o.estado_txt)}</span></div>`
              + `<div class="small mt-1" style="white-space:pre-line">${esc(o.hallazgo)}</div>`
              + (o.recomendacion ? `<div class="small mt-1" style="white-space:pre-line"><span class="fw-semibold">Recomendación:</span> ${esc(o.recomendacion)}</div>` : '')
              + (o.observacion ? `<div class="small mt-1"><span class="fw-semibold">Observación del revisor:</span> ${esc(o.observacion)}</div>` : '');
        if (o.puede_decidir) {
            h += `<textarea class="form-control form-control-sm mt-2 mb-1" rows="2" maxlength="2000" data-ro-obs="${o.id}" placeholder="Observación (obligatoria para devolver o descartar)"></textarea>`
               + `<div class="d-flex gap-1"><button type="button" class="btn btn-sm btn-success" data-ro-decidir="aprobar" data-id="${o.id}">Aprobar</button>`
               + `<button type="button" class="btn btn-sm btn-outline-warning" data-ro-decidir="devolver" data-id="${o.id}">Devolver</button>`
               + `<button type="button" class="btn btn-sm btn-outline-secondary" data-ro-decidir="descartar" data-id="${o.id}">Descartar</button></div>`;
        }
        return h + '</div>';
    }

    async function verObservaciones() {
        if (!tarea) return;
        const cont = $('rct-observaciones');
        cont.innerHTML = '<div class="text-muted small py-2"><span class="spinner-border spinner-border-sm me-2"></span>Cargando…</div>';
        try {
            const res = await fetch(`${CFG.url}/observacionesTareaAjax?id=${encodeURIComponent(tarea.id)}`);
            const json = await res.json();
            if (!json.ok) { cont.innerHTML = `<div class="alert alert-warning small mb-0">${esc(json.mensaje || 'No se pudo cargar.')}</div>`; return; }
            const d = json.datos, n = d.conteo || {};
            let h = `<div class="small mb-2">Por revisar <strong>${n.pendiente || 0}</strong> · Aprobadas <strong>${n.aprobada || 0}</strong>`
                  + ` · Devueltas <strong>${n.devuelta || 0}</strong> · Descartadas <strong>${n.descartada || 0}</strong></div>`;
            h += '<div class="border rounded-3 p-2 mb-2 bg-light"><div class="fw-semibold small">Conclusión</div>'
               + (d.conclusion ? `<div class="small" style="white-space:pre-line">${esc(d.conclusion)}</div>` : '<div class="small text-muted">Sin conclusión todavía.</div>') + '</div>';
            if (d.publicado) h += `<div class="small text-success mb-2"><i class="bi bi-check-circle me-1"></i>Informe publicado a la empresa el ${esc(d.publicado)}.</div>`;
            const botones = [];
            if (d.puede_terminar && CFG.puedeDecidir) botones.push('<button type="button" class="btn btn-sm btn-outline-success" data-ro-accion="terminar"><i class="bi bi-check2-all me-1"></i>Terminar la revisión</button>');
            if (d.publicable && CFG.puedeDecidir) botones.push('<button type="button" class="btn btn-sm btn-success" data-ro-accion="publicar"><i class="bi bi-megaphone me-1"></i>Publicar informe a la empresa</button>');
            if (botones.length) h += `<div class="d-flex gap-2 mb-2">${botones.join('')}</div>`;
            h += (d.filas || []).length ? d.filas.map(o => tarjetaObservacion(CFG.puedeDecidir ? o : Object.assign({}, o, { puede_decidir: false }))).join('')
                : '<div class="text-muted small">Todavía no hay observaciones.</div>';
            cont.innerHTML = h;
        } catch (e) {
            cont.innerHTML = '<div class="alert alert-warning small mb-0">No se pudo contactar al servidor.</div>';
        }
    }

    async function accionObservacion(ev) {
        const b = ev.target.closest('[data-ro-decidir], [data-ro-accion]');
        if (!b || !tarea || ocupado) return;
        const datos = { id_tarea: tarea.id };
        if (b.dataset.roAccion) {
            datos.accion = b.dataset.roAccion;
            const txtConf = datos.accion === 'publicar'
                ? '¿Publicar el informe? La empresa verá la conclusión y las observaciones aprobadas.'
                : '¿Terminar la revisión? La tarea quedará aprobada.';
            const ok = await Swal.fire({ icon: 'question', title: txtConf, showCancelButton: true, confirmButtonText: 'Sí', cancelButtonText: 'No' });
            if (!ok.isConfirmed) return;
        } else {
            Object.assign(datos, { accion: 'decidir', id: b.dataset.id, decision: b.dataset.roDecidir,
                observacion: ($('rct-observaciones').querySelector(`[data-ro-obs="${b.dataset.id}"]`) || {}).value || '' });
        }
        ocupado = true;
        b.disabled = true;
        try {
            const fd = new FormData();
            Object.entries(datos).forEach(([k, v]) => fd.append(k, v));
            const res = await fetch(`${CFG.url}/observacionAccionAjax`, { method: 'POST', body: fd });
            const json = await res.json();
            if (!json.ok) { aviso(json); b.disabled = false; return; }
            if (json.tarea) pintar(json.tarea);
            Swal.fire({ icon: 'success', title: json.mensaje, timer: 2600, showConfirmButton: false });
            buscar(window.currentPage || 1);
        } catch (e) {
            Swal.fire('Error de conexión', 'No se pudo contactar al servidor.', 'error');
            b.disabled = false;
        } finally {
            ocupado = false;
            estadoControles();
        }
        await verObservaciones();
    }

    // ─── Arranque ───────────────────────────────────────────────────────────────

    document.addEventListener('DOMContentLoaded', () => {
        $('rct-btn-propuestas').addEventListener('click', verPropuestas);
        $('rct-btn-hallazgos').addEventListener('click', actualizarHallazgos);
        $('rct-btn-observaciones').addEventListener('click', verObservaciones);
        $('rct-observaciones').addEventListener('click', accionObservacion);
        modal = new bootstrap.Modal($('modalRedTarea'));
        window.currentPage = CFG.page || 1;

        document.querySelectorAll('#rct-vistas .nav-link').forEach(a => {
            a.addEventListener('click', (e) => { e.preventDefault(); if (a.dataset.vista !== vista) elegirVista(a.dataset.vista); });
        });
        $('rct-miembro').addEventListener('change', pintarRevisores);
        $('rct-btn-asignar').addEventListener('click', asignar);
        $('rct-btn-cancelar').addEventListener('click', cancelar);
        $('rct-btn-diagnostico').addEventListener('click', diagnosticar);
        document.querySelectorAll('[data-enviar]').forEach(b => b.addEventListener('click', () => mandarMensaje(b.dataset.enviar, b)));

        if (typeof window.CMG_initSort === 'function') {
            sorter = window.CMG_initSort(CFG.modulo, (col, dir, sorts) => {
                window.currentSorts = sorts;
                buscar(1);
            }, { sorts: window.currentSorts, multi: true });
        }
    });
})();
