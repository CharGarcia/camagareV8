/**
 * Red Contable — pantalla de la empresa.
 *
 * Listado de solicitudes (buscador, orden múltiple, paginación, exportaciones),
 * modal para activar/configurar la Red y modal de la solicitud (datos, archivos,
 * mensajes con el supervisor de CMG).
 *
 * Depende de window.RCE_CFG (lo inyecta la vista).
 */
(function () {
    'use strict';

    const CFG = window.RCE_CFG;
    const MODULO_PREF = 'red_contadores_empresa';

    let sorter = null;
    let modalSol = null;
    let modalCfg = null;
    let solicitud = null;        // solicitud abierta (null = nueva)
    let tokenGuardado = null;    // guardado único de la solicitud nueva
    let guardando = false;

    const $ = (id) => document.getElementById(id);
    const esc = (t) => String(t ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

    async function postForm(accion, fd) {
        const res = await fetch(CFG.url + '/' + accion, { method: 'POST', body: fd });
        return res.json();
    }

    function aviso(json, titulo) {
        Swal.fire(titulo || 'No se pudo completar', (json && json.mensaje) || 'Error desconocido.', 'error');
    }

    // ─── Listado ────────────────────────────────────────────────────────────────

    window.currentSorts = CFG.sorts || [];

    async function buscar(page = 1) {
        const term = $('rce-buscar').value.trim();
        const orden = window.CMG_ordenParam ? window.CMG_ordenParam(window.currentSorts) : '';
        const tbody = $('tbodyRce');
        tbody.classList.add('fm-cargando-target');
        try {
            const res = await fetch(`${CFG.url}/searchAjax?b=${encodeURIComponent(term)}&page=${page}&orden=${encodeURIComponent(orden)}`);
            const data = await res.json();
            if (!data.ok) return;
            window.currentPage = page;
            tbody.innerHTML = data.rows;
            $('paginationContainer').innerHTML = data.pagination;
            $('paginationInfo').textContent = data.info;
            $('btnExportPdf').href = data.pdf_url;
            $('btnExportExcel').href = data.excel_url;
            if (sorter) sorter.refreshIcons();
        } catch (e) {
            console.error(e);
        } finally {
            tbody.classList.remove('fm-cargando-target');
        }
    }
    window.RCE_pagina = (n) => buscar(n);
    window.RCE_buscar = (n = 1) => buscar(n);

    // ─── Configurar / activar la Red ────────────────────────────────────────────

    function abrirConfig() {
        const red = CFG.red;
        const activa = !!(red && red.activo);
        CFG.ofrecidos.forEach(k => {
            $('rce-trab-' + k).checked = activa ? red.trabajos.includes(k) : true;
        });
        $('rce-acepta').checked = false;
        // Con términos anteriores a los vigentes, guardar pide aceptar los nuevos.
        const terminosViejos = activa && red.version !== CFG.terminosVersion;
        $('rce-config-terminos').classList.toggle('d-none', activa && !terminosViejos);
        $('rce-btn-desactivar').classList.toggle('d-none', !activa);
        $('rce-config-titulo').textContent = activa ? 'Configurar la Red Contable' : 'Activar la Red Contable';
        $('rce-btn-activar').querySelector('span').textContent = activa ? 'Guardar' : 'Activar';
        $('rce-config-aceptado').textContent = red && red.aceptado_at
            ? `Términos ${red.version} aceptados por ${red.aceptado_por} el ${red.aceptado_at}.`
            : '';
        modalCfg.show();
    }

    async function activar() {
        if (guardando) return;
        guardando = true;
        const btn = $('rce-btn-activar');
        btn.disabled = true;
        try {
            const fd = new FormData();
            CFG.ofrecidos.forEach(k => { if ($('rce-trab-' + k).checked) fd.append('trabajos[]', k); });
            if ($('rce-acepta').checked) fd.append('acepta_terminos', '1');
            fd.append('terminos_version', CFG.terminosVersion);
            const json = await postForm('activarAjax', fd);
            if (!json.ok) { aviso(json); return; }
            modalCfg.hide();
            await Swal.fire({ icon: 'success', title: json.mensaje, timer: 1400, showConfirmButton: false });
            window.location.reload();
        } catch (e) {
            Swal.fire('Error de conexión', 'No se pudo contactar al servidor.', 'error');
        } finally {
            guardando = false;
            btn.disabled = false;
        }
    }

    async function desactivar() {
        const conf = await Swal.fire({
            icon: 'warning',
            title: '¿Desactivar la Red Contable?',
            html: '<div class="small">Desde ese momento <strong>nadie de la Red puede entrar</strong> a esta empresa.<br>'
                + 'Las solicitudes abiertas quedan en pausa hasta que vuelvas a activarla (tendrás que aceptar los términos otra vez).</div>',
            showCancelButton: true,
            confirmButtonText: 'Sí, desactivar',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#dc3545'
        });
        if (!conf.isConfirmed) return;
        try {
            const json = await postForm('desactivarAjax', new FormData());
            if (!json.ok) { aviso(json); return; }
            modalCfg.hide();
            await Swal.fire({ icon: 'info', title: 'Red desactivada', text: json.mensaje });
            window.location.reload();
        } catch (e) {
            Swal.fire('Error de conexión', 'No se pudo contactar al servidor.', 'error');
        }
    }

    // ─── Modal de la solicitud ──────────────────────────────────────────────────

    function llenarTipos(seleccionado) {
        // Una solicitud nueva solo ofrece los trabajos activos que la Red ofrece hoy; una
        // existente conserva el suyo aunque se haya quitado o retirado después.
        const activos = (CFG.red && CFG.red.trabajos) || [];
        const claves = Object.keys(CFG.trabajos).filter(k => (activos.includes(k) && CFG.ofrecidos.includes(k)) || k === seleccionado);
        $('rce-tipo').innerHTML = claves.map(k =>
            `<option value="${k}" ${k === seleccionado ? 'selected' : ''}>${esc(CFG.trabajos[k])}</option>`).join('');
        mostrarPeriodo();
    }

    /** El periodo solo se pide en los trabajos de lectura (revisión contable, cuentas para asientos). */
    function mostrarPeriodo() {
        $('rce-wrap-periodo').classList.toggle('d-none', !CFG.conPeriodo.includes($('rce-tipo').value));
    }

    function pintarAdjuntos() {
        const lista = (solicitud && solicitud.adjuntos) || [];
        $('rce-n-adjuntos').textContent = lista.length ? lista.length : '';
        const puedeQuitar = solicitud && solicitud.editable && CFG.perm.actualizar;
        $('rce-lista-adjuntos').innerHTML = lista.length === 0
            ? '<div class="text-muted small text-center py-3">Sin archivos.</div>'
            : '<ul class="list-group list-group-flush border rounded-3">' + lista.map(a =>
                `<li class="list-group-item d-flex align-items-center gap-2 py-2">
                    <i class="bi bi-file-earmark text-muted"></i>
                    <a href="${esc(a.url)}" class="text-truncate">${esc(a.nombre)}</a>
                    <span class="text-muted small ms-auto text-nowrap">${(a.tamano / 1024).toFixed(0)} KB · ${esc(a.subido)}</span>
                    ${puedeQuitar ? `<button type="button" class="btn btn-sm btn-link text-danger p-0" title="Quitar" onclick="RCE_quitarAdjunto(${a.id})"><i class="bi bi-x-lg"></i></button>` : ''}
                </li>`).join('') + '</ul>';
        $('rce-wrap-agregar').classList.toggle('d-none', !(solicitud && solicitud.abierta && CFG.perm.actualizar));
    }

    function pintarMensajes() {
        const lista = (solicitud && solicitud.mensajes) || [];
        $('rce-n-mensajes').textContent = lista.length ? lista.length : '';
        const cont = $('rce-lista-mensajes');
        cont.innerHTML = lista.length === 0
            ? '<div class="text-muted small text-center py-3">Todavía no hay mensajes.</div>'
            : lista.map(m =>
                `<div class="rce-msg ${m.propio ? 'rce-msg-propio' : 'bg-white'} border rounded-3 px-2 py-1 mb-2">
                    <div class="small fw-bold">${esc(m.autor)} <span class="text-muted fw-normal">· ${esc(m.fecha)}</span></div>
                    <div class="small" style="white-space:pre-wrap;">${esc(m.texto)}</div>
                </div>`).join('');
        cont.scrollTop = cont.scrollHeight;
        $('rce-wrap-mensaje').classList.toggle('d-none', !(solicitud && solicitud.abierta));
    }

    function pintarSolicitud() {
        const s = solicitud;
        const nueva = !s;
        const editable = nueva ? CFG.perm.crear : (s.editable && CFG.perm.actualizar);

        $('rce-id').value = nueva ? '' : s.id;
        $('rce-sol-titulo').textContent = nueva ? 'Nueva solicitud' : `Solicitud #${s.id}`;
        $('rce-sol-estado').innerHTML = nueva ? '' : s.estado_badge;
        llenarTipos(nueva ? null : s.tipo);
        $('rce-titulo').value = nueva ? '' : s.titulo;
        $('rce-limite').value = nueva ? '' : s.fecha_limite;
        $('rce-periodo-desde').value = nueva ? '' : s.periodo_desde;
        $('rce-periodo-hasta').value = nueva ? '' : s.periodo_hasta;
        $('rce-descripcion').value = nueva ? '' : s.descripcion;
        $('rce-archivos-nuevos').value = '';
        ['rce-tipo', 'rce-titulo', 'rce-limite', 'rce-periodo-desde', 'rce-periodo-hasta', 'rce-descripcion'].forEach(id => { $(id).disabled = !editable; });

        $('rce-wrap-archivos-nuevos').classList.toggle('d-none', !nueva);
        // Archivos y mensajes viven en la solicitud ya creada.
        ['rce-tab-archivos-btn', 'rce-tab-mensajes-btn'].forEach(id => $(id).classList.toggle('disabled', nueva));

        const motivo = $('rce-motivo');
        motivo.classList.toggle('d-none', !(s && s.estado === 'cancelada' && s.motivo));
        motivo.innerHTML = s && s.motivo ? '<strong>Motivo de la cancelación:</strong> ' + esc(s.motivo) : '';

        const pie = $('rce-pie');
        pie.classList.toggle('d-none', nueva);
        pie.textContent = nueva ? '' : `Solicitada por ${s.solicitante} el ${s.creada}` + (s.items_total
            ? ` · ${s.items_aprobados} de ${s.items_total} transacciones aprobadas.` : '.');

        $('rce-btn-guardar').classList.toggle('d-none', !editable);
        $('rce-btn-guardar').querySelector('span').textContent = nueva ? 'Enviar solicitud' : 'Guardar cambios';
        $('rce-btn-cancelar-sol').classList.toggle('d-none', nueva || !s.editable || !CFG.perm.actualizar);

        pintarAdjuntos();
        pintarMensajes();

        // Propuestas de cuenta de la Red: solo en «Cuentas para asientos» ya creadas.
        const conPropuestas = !nueva && s.tipo === 'cuentas_asientos';
        $('rce-tab-propuestas-li').classList.toggle('d-none', !conPropuestas);
        $('rce-propuestas').innerHTML = '';

        // Informe de la Revisión contable: cuando el supervisor de CMG lo publicó.
        $('rce-tab-informe-li').classList.toggle('d-none', nueva || !s.con_informe);
        $('rce-informe').innerHTML = '';
    }

    function cargarPropuestas() {
        if (!solicitud || !window.RedPropuestas) return;
        window.RedPropuestas.cargar($('rce-propuestas'), {
            urlListar: `${CFG.url}/propuestasAjax`,
            urlDecidir: `${CFG.url}/decidirPropuestaAjax`,
            idTarea: solicitud.id,
        });
    }

    async function cargarInforme() {
        if (!solicitud) return;
        const cont = $('rce-informe');
        cont.innerHTML = '<div class="text-muted small py-2"><span class="spinner-border spinner-border-sm me-2"></span>Cargando…</div>';
        try {
            const res = await fetch(`${CFG.url}/informeAjax?id=${encodeURIComponent(solicitud.id)}`);
            const json = await res.json();
            if (!json.ok) { cont.innerHTML = `<div class="alert alert-warning small mb-0">${esc(json.mensaje || 'No se pudo cargar.')}</div>`; return; }
            const inf = json.informe;
            const colorImp = { alta: 'danger', media: 'warning', baja: 'secondary' };
            let h = `<div class="d-flex justify-content-between align-items-center mb-2"><div class="small text-muted">Revisión contable ${esc(inf.periodo)} · publicada el ${esc(inf.publicado)}</div>`
                  + `<button type="button" class="btn btn-sm btn-outline-danger" id="rce-informe-pdf" title="PDF"><i class="bi bi-file-earmark-pdf"></i></button></div>`
                  + `<div class="border rounded-3 p-2 mb-3 bg-light"><div class="fw-semibold small mb-1">Conclusión</div><div class="small" style="white-space:pre-line">${esc(inf.conclusion)}</div></div>`;
            h += inf.filas.length ? inf.filas.map((o, i) => `<div class="border rounded-3 p-2 mb-2"><div class="small mb-1"><strong>${i + 1}.</strong> `
                    + `<span class="badge bg-${colorImp[o.importancia] || 'secondary'} bg-opacity-10 text-${colorImp[o.importancia] || 'secondary'} me-1">${esc(o.importancia_txt)}</span>`
                    + `<span class="fw-semibold">${esc(o.tipo_txt)}</span> · ${esc(o.sobre)}</div>`
                    + `<div class="small" style="white-space:pre-line">${esc(o.hallazgo)}</div>`
                    + (o.recomendacion ? `<div class="small mt-1" style="white-space:pre-line"><span class="fw-semibold">Recomendación:</span> ${esc(o.recomendacion)}</div>` : '')
                    + '</div>').join('')
                : '<div class="text-muted small">La revisión no dejó observaciones.</div>';
            cont.innerHTML = h;
            $('rce-informe-pdf').addEventListener('click', () => window.CMG_pdfDocumento(inf.url_pdf));
        } catch (e) {
            cont.innerHTML = '<div class="alert alert-warning small mb-0">No se pudo contactar al servidor.</div>';
        }
    }

    function mostrarPestanaDatos() {
        const tab = document.querySelector('#modalRedSolicitud a[href="#rce-tab-datos"]');
        if (tab) bootstrap.Tab.getOrCreateInstance(tab).show();
    }

    function nueva() {
        if (!CFG.red || !CFG.red.activo) return;
        solicitud = null;
        tokenGuardado = window.CMG_nuevoTokenGuardado ? window.CMG_nuevoTokenGuardado() : null;
        pintarSolicitud();
        mostrarPestanaDatos();
        modalSol.show();
    }

    async function abrir(id) {
        try {
            const res = await fetch(`${CFG.url}/getSolicitudAjax?id=${id}`);
            const json = await res.json();
            if (!json.ok) { aviso(json, 'No se pudo abrir'); return; }
            solicitud = json.solicitud;
            tokenGuardado = null;
            pintarSolicitud();
            mostrarPestanaDatos();
            modalSol.show();
        } catch (e) {
            Swal.fire('Error de conexión', 'No se pudo contactar al servidor.', 'error');
        }
    }
    window.RCE_abrir = abrir;

    async function guardar() {
        // Bandera ANTES del primer await (CLAUDE.md §8): un doble clic no crea dos solicitudes.
        if (guardando) return;
        guardando = true;
        const btn = $('rce-btn-guardar');
        btn.disabled = true;
        let mantenerBloqueado = false;
        try {
            const fd = new FormData();
            if (solicitud) fd.append('id', solicitud.id);
            fd.append('tipo', $('rce-tipo').value);
            fd.append('titulo', $('rce-titulo').value);
            fd.append('fecha_limite', $('rce-limite').value);
            if (CFG.conPeriodo.includes($('rce-tipo').value)) {
                fd.append('periodo_desde', $('rce-periodo-desde').value);
                fd.append('periodo_hasta', $('rce-periodo-hasta').value);
            }
            fd.append('descripcion', $('rce-descripcion').value);
            if (!solicitud) {
                if (tokenGuardado) fd.append('token_guardado', tokenGuardado);
                Array.from($('rce-archivos-nuevos').files).forEach(f => fd.append('adjuntos[]', f));
            }
            const json = await postForm('guardarAjax', fd);
            if (!json.ok) { aviso(json, 'No se pudo guardar'); return; }

            // El formulario queda con el id de lo creado ANTES de reactivar el botón:
            // el siguiente clic edita, no crea otra.
            if (json.solicitud) {
                solicitud = json.solicitud;
                tokenGuardado = null;
                pintarSolicitud();
            } else {
                mantenerBloqueado = true;
            }
            Swal.fire({ icon: json.existia ? 'info' : 'success', title: json.mensaje, timer: 2200, showConfirmButton: false });
            buscar(1);
        } catch (e) {
            Swal.fire('Error de conexión', 'No se pudo confirmar el guardado. Revisa el listado antes de volver a enviar.', 'error');
        } finally {
            guardando = false;
            btn.disabled = mantenerBloqueado;
        }
    }

    async function cancelarSolicitud() {
        if (!solicitud) return;
        const r = await Swal.fire({
            icon: 'warning',
            title: `¿Cancelar la solicitud #${solicitud.id}?`,
            input: 'textarea',
            inputLabel: 'Motivo',
            inputPlaceholder: 'Ej.: ya lo hicimos nosotros',
            showCancelButton: true,
            confirmButtonText: 'Sí, cancelar',
            cancelButtonText: 'Volver',
            confirmButtonColor: '#dc3545',
            inputValidator: (v) => (!v || !v.trim()) ? 'Escribe el motivo.' : undefined
        });
        if (!r.isConfirmed) return;
        const fd = new FormData();
        fd.append('id', solicitud.id);
        fd.append('motivo', r.value);
        try {
            const json = await postForm('cancelarAjax', fd);
            if (!json.ok) { aviso(json); return; }
            modalSol.hide();
            Swal.fire({ icon: 'success', title: json.mensaje, timer: 1400, showConfirmButton: false });
            buscar(1);
        } catch (e) {
            Swal.fire('Error de conexión', 'No se pudo contactar al servidor.', 'error');
        }
    }

    async function agregarAdjuntos() {
        if (!solicitud || guardando) return;
        const files = Array.from($('rce-archivos-agregar').files);
        if (files.length === 0) { Swal.fire('Elige archivos', 'Selecciona uno o más archivos para agregar.', 'info'); return; }
        guardando = true;
        $('rce-btn-agregar').disabled = true;
        try {
            const fd = new FormData();
            fd.append('id', solicitud.id);
            files.forEach(f => fd.append('adjuntos[]', f));
            const json = await postForm('agregarAdjuntosAjax', fd);
            if (!json.ok) { aviso(json); return; }
            solicitud = json.solicitud;
            $('rce-archivos-agregar').value = '';
            pintarAdjuntos();
            buscar(window.currentPage || 1);
        } catch (e) {
            Swal.fire('Error de conexión', 'No se pudo contactar al servidor.', 'error');
        } finally {
            guardando = false;
            $('rce-btn-agregar').disabled = false;
        }
    }

    window.RCE_quitarAdjunto = async function (idAdjunto) {
        const conf = await Swal.fire({ icon: 'question', title: '¿Quitar el archivo?', showCancelButton: true, confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar' });
        if (!conf.isConfirmed) return;
        const fd = new FormData();
        fd.append('id_adjunto', idAdjunto);
        try {
            const json = await postForm('quitarAdjuntoAjax', fd);
            if (!json.ok) { aviso(json); return; }
            solicitud = json.solicitud;
            pintarAdjuntos();
        } catch (e) {
            Swal.fire('Error de conexión', 'No se pudo contactar al servidor.', 'error');
        }
    };

    async function enviarMensaje() {
        if (!solicitud || guardando) return;
        const texto = $('rce-mensaje').value.trim();
        if (!texto) return;
        guardando = true;
        $('rce-btn-mensaje').disabled = true;
        try {
            const fd = new FormData();
            fd.append('id', solicitud.id);
            fd.append('mensaje', texto);
            const json = await postForm('enviarMensajeAjax', fd);
            if (!json.ok) { aviso(json); return; }
            solicitud.mensajes = json.mensajes;
            $('rce-mensaje').value = '';
            pintarMensajes();
        } catch (e) {
            Swal.fire('Error de conexión', 'No se pudo contactar al servidor.', 'error');
        } finally {
            guardando = false;
            $('rce-btn-mensaje').disabled = false;
        }
    }

    // ─── Arranque ───────────────────────────────────────────────────────────────

    document.addEventListener('DOMContentLoaded', () => {
        modalSol = new bootstrap.Modal($('modalRedSolicitud'));
        $('rce-tab-propuestas-btn').addEventListener('shown.bs.tab', cargarPropuestas);
        $('rce-tab-informe-btn').addEventListener('shown.bs.tab', cargarInforme);
        modalCfg = new bootstrap.Modal($('modalRedConfig'));

        const btnCfg = $('rce-btn-config');
        if (btnCfg) btnCfg.addEventListener('click', abrirConfig);
        const btnNueva = $('rce-btn-nueva');
        if (btnNueva) btnNueva.addEventListener('click', nueva);
        $('rce-btn-activar').addEventListener('click', activar);
        $('rce-btn-desactivar').addEventListener('click', desactivar);
        $('rce-btn-guardar').addEventListener('click', guardar);
        $('rce-tipo').addEventListener('change', mostrarPeriodo);
        $('rce-btn-cancelar-sol').addEventListener('click', cancelarSolicitud);
        $('rce-btn-agregar').addEventListener('click', agregarAdjuntos);
        $('rce-btn-mensaje').addEventListener('click', enviarMensaje);
        $('rce-mensaje').addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); enviarMensaje(); }
        });

        if (typeof window.CMG_initSort === 'function') {
            sorter = window.CMG_initSort(MODULO_PREF, (col, dir, sorts) => {
                window.currentSorts = sorts;
                buscar(1);
            }, { sorts: window.currentSorts, multi: true });
        }
    });
})();
