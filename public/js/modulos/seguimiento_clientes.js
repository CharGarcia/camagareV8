/**
 * Seguimiento a clientes: listados (llamadas, pendientes, referidos) y sus fichas.
 * Depende de window.SEG_CFG (lo inyecta la vista) y de SEG_Formulario.
 */
(function () {
    'use strict';

    const CFG = window.SEG_CFG;
    const $ = (id) => document.getElementById(id);
    const todos = (sel, fn) => document.querySelectorAll(sel).forEach(fn);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const mostrar = (el, si) => el.classList.toggle('d-none', !si);

    let sorter = null;
    let ocupado = false;
    let ficha = null;      // llamada abierta
    let registro = null;   // pendiente o referido abierto
    let tokenNuevo = '';
    let tokenReferido = '';

    const error = (m) => Swal.fire('No se pudo completar', m || 'Error desconocido.', 'error');
    const sinRed = () => Swal.fire('Error de conexión', 'No se pudo contactar al servidor.', 'error');
    const listo = (m) => Swal.fire({ icon: 'success', title: m, timer: 2200, showConfirmButton: false });

    // ─── Listado ────────────────────────────────────────────────────────────────

    async function buscar(page = 1) {
        const tbody = $('tbodySeg');
        tbody.classList.add('fm-cargando-target');
        try {
            const qs = new URLSearchParams({ seccion: CFG.seccion, b: $('seg-buscar').value.trim(), page, orden: window.CMG_ordenParam ? window.CMG_ordenParam(window.currentSorts) : '' });
            const d = await (await fetch(`${CFG.url}/searchAjax?${qs}`)).json();
            if (!d.ok) { error(d.mensaje); return; }
            window.currentPage = d.page;
            tbody.innerHTML = d.rows;
            $('paginationContainer').innerHTML = d.pagination;
            $('paginationInfo').textContent = d.info;
            $('btnExportPdf').href = d.pdf_url;
            $('btnExportExcel').href = d.excel_url;
            if (sorter) sorter.refreshIcons();
            marcados();
        } catch (e) { console.error(e); } finally { tbody.classList.remove('fm-cargando-target'); }
    }
    window.SEG_pagina = buscar;
    const refrescar = () => buscar(window.currentPage || 1);

    function marcados() {
        const ids = [...document.querySelectorAll('#tbodySeg .seg-marca input:checked')].map(i => i.value);
        if ($('seg-asignar')) { mostrar($('seg-asignar'), ids.length > 0); $('seg-n').textContent = ids.length ? `(${ids.length})` : ''; }
        if ($('seg-todos') && !ids.length) $('seg-todos').checked = false;
        return ids;
    }

    // ─── Peticiones ─────────────────────────────────────────────────────────────

    async function leer(accion, params) {
        try {
            const j = await (await fetch(`${CFG.url}/${accion}?${new URLSearchParams(params || {})}`)).json();
            if (j.ok) return j;
            error(j.mensaje);
        } catch (e) { sinRed(); }
        return null;
    }

    /**
     * Envía una acción. La bandera va antes del primer await (§8). Para WhatsApp la ventana se
     * abre en el mismo clic: si se abriera al volver del servidor, el navegador la bloquearía.
     */
    async function enviar(accion, datos, { boton, silencioso } = {}) {
        if (ocupado) return null;
        ocupado = true;
        if (boton) boton.disabled = true;
        const ventana = datos.medio === 'whatsapp' ? window.open('', '_blank') : null;
        let usada = false;
        try {
            const fd = new FormData();
            Object.entries(datos).forEach(([k, v]) => Array.isArray(v) ? v.forEach(x => fd.append(k + '[]', x)) : fd.append(k, v));
            const j = await (await fetch(`${CFG.url}/${accion}`, { method: 'POST', body: fd })).json();
            if (!j.ok) { error(j.mensaje); return null; }
            if (j.wa) {
                if (ventana) { ventana.opener = null; ventana.location.href = j.wa; usada = true; }
                else await Swal.fire({ icon: 'info', title: 'Abrir WhatsApp', html: `<a href="${esc(j.wa)}" target="_blank" rel="noopener">Pulse aquí para abrir el mensaje</a>` });
            }
            if (j.ficha) pintarFicha(j.ficha);
            if (j.mensaje && !silencioso) listo(j.mensaje);
            refrescar();
            return j;
        } catch (e) { sinRed(); return null; } finally {
            if (ventana && !usada) ventana.close();
            ocupado = false;
            if (boton) boton.disabled = false;
        }
    }

    // ─── Ficha de llamada ───────────────────────────────────────────────────────

    async function abrirFicha(id) {
        const j = await leer('fichaAjax', { id });
        if (!j) return;
        ficha = null;
        pintarFicha(j.ficha);
        bootstrap.Modal.getOrCreateInstance($('modalSeguimiento')).show();
    }

    const lista = (filas, vacio) => filas.length ? `<ul class="seg-lista">${filas.map(f => `<li>${f}</li>`).join('')}</ul>` : `<div class="small text-muted">${vacio}</div>`;

    function pintarFicha(f) {
        const abierta = f.estado === 'pendiente' || f.estado === 'enviado';
        const mismo = ficha && ficha.id === f.id && ficha.id_contacto === f.id_contacto;
        ficha = f;
        $('sg-titulo').textContent = f.empresa;
        $('sg-estado').innerHTML = f.estado_badge;
        $('sg-contacto').textContent = f.contacto;
        $('sg-empresa').textContent = `${f.empresa} · ${CFG.sistema ? 'RUC ' : ''}${f.ruc} · ${f.etapa}` + (f.asesor ? ` · Asesor: ${f.asesor}` : '');
        $('sg-telefono').value = f.telefono;
        $('sg-correo').value = f.correo;
        actualizarTel();

        let av = '';
        if (f.excluido) av += `<div class="alert alert-dark small py-2 d-flex justify-content-between align-items-center flex-wrap gap-2"><span>Este cliente está excluido de los seguimientos desde el ${esc(f.excluido.fecha)}${f.excluido.usuario ? ' por ' + esc(f.excluido.usuario) : ''}.${f.excluido.motivo ? ' Motivo: ' + esc(f.excluido.motivo) : ''}</span>${CFG.admin && CFG.editar ? '<button type="button" class="btn btn-sm btn-outline-dark" id="sg-incluir">Volver a incluir</button>' : ''}</div>`;
        if (f.no_contactar) av += `<div class="alert alert-danger small py-2 d-flex justify-content-between align-items-center">Esta persona pidió que no se la llame.${CFG.admin && CFG.editar ? '<button type="button" class="btn btn-sm btn-outline-danger" id="sg-permitir">Volver a permitir</button>' : ''}</div>`;
        if (f.sin_autorizacion && !f.no_contactar) av += '<div class="alert alert-warning small py-2">Esta persona no autorizó que la contacten para seguimiento. Elija a otro usuario de la empresa.</div>';
        if (f.volver_llamar) av += `<div class="alert alert-warning small py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">Respondió por el enlace y reportó un problema: llámelo para resolverlo.${CFG.editar ? '<span><button type="button" class="btn btn-sm btn-outline-secondary" data-llamada="no_contesto">No contestó</button> <button type="button" class="btn btn-sm btn-warning" data-llamada="contesto">Ya lo llamé</button></span>' : ''}</div>`;
        if (f.estado === 'enviado') av += `<div class="alert alert-info small py-2">Formulario enviado el ${esc(f.enviado)}.${f.recordatorio ? ' Recordatorio enviado el ' + esc(f.recordatorio) + '.' : ''} También puede responderlo ahora con el cliente.</div>`;
        $('sg-avisos').innerHTML = av;

        ['presentacion', 'modalidad', 'video', 'referido', 'cierre'].forEach(k => { $('sg-guion-' + k).textContent = f.guion[k]; });
        const u = f.uso, s = f.soporte, k = f.compras;
        $('sg-uso').innerHTML = k ? (k.ultima ? `Última compra: <b>${esc(k.ultima)}</b><br>En el año hasta esa compra: <b>${k.facturas}</b> factura(s) por <b>$${esc(k.total)}</b> sin IVA`
            + (f.modulos.length ? `<br>Lo último que compró: ${esc(f.modulos.slice(0, 5).map(m => m.nombre).join(', '))}` : '') : 'Todavía no tiene facturas autorizadas.') : `Último uso: <b>${esc(u.ultima || 'sin datos')}</b><br>Días con actividad (30 días): <b>${u.dias}</b> · Usuarios: <b>${u.usuarios}</b>`
            + (u.modulos.length ? `<br>Más usados: ${esc(u.modulos.join(', '))}` : '')
            + `<br>Chat de soporte (90 días): <b>${Number(s.total)}</b>${Number(s.abiertas) ? `, ${Number(s.abiertas)} abierta(s)` : ''}${s.calificacion ? ` · nota ${esc(s.calificacion)}` : ''}`;
        $('sg-historial').innerHTML = lista(
            f.intentos_lista.map(i => `${esc(i.fecha)} · <b>${esc(i.resultado)}</b>${i.rellamar ? ' → ' + esc(i.rellamar) : ''}${i.nota ? '<br>' + esc(i.nota) : ''}<br><span class="text-muted">${esc(i.usuario)}</span>`)
                .concat(f.anteriores.map(a => `${esc(a.fecha)} · ${esc(a.etapa)} ${a.estado_badge} ${esc(a.calificacion)}<br><span class="text-muted">${esc(a.contacto)}${a.asesor ? ' · ' + esc(a.asesor) : ''}</span>${a.pendientes ? '<br>' + esc(a.pendientes) : ''}${a.notas ? '<br><i>' + esc(a.notas) + '</i>' : ''}`)),
            'Es la primera vez que se lo llama.');

        pintarPersonas(f, abierta);

        // No se repinta el formulario a medio llenar cuando solo cambió otra cosa de la ficha.
        if (abierta && !(mismo && $('sg-form').children.length)) {
            SEG_Formulario.pintar($('sg-form'), f.preguntas, f.modulos, { alCambiarModulos: CFG.sistema ? (r) => cargarVideos(r) : null, productos: CFG.sistema ? null : CFG.motivos });
            $('sg-notas').value = f.notas;
        }
        if (!abierta) $('sg-form').innerHTML = '';
        mostrar($('sg-envio'), CFG.editar && !f.recordatorio);
        todos('.sg-envio-txt', e => { e.textContent = f.estado === 'enviado' ? 'Enviar recordatorio' : 'Enviar'; });

        mostrar($('sg-caja-respuestas'), f.estado === 'completado');
        $('sg-resumen').textContent = [f.completado, f.respondido_por, f.calificacion !== null ? `Calificación ${f.calificacion}%` : ''].filter(Boolean).join(' · ');
        $('sg-respuestas').innerHTML = lista(f.respuestas.map(r => `<span class="text-muted">${esc(r.pregunta)}</span><br><b style="white-space:pre-line">${esc(r.valor)}</b>`)
            .concat(f.pendientes.map(p => `${esc(p.tipo)} ${esc(p.modulo)} ${p.estado_badge}<br>${esc(p.detalle)}`))
            .concat(f.notas ? [`<i>${esc(f.notas)}</i>`] : []), 'Sin respuestas.');

        mostrar($('sg-caja-videos'), CFG.sistema && !f.excluido && !f.no_contactar && f.estado !== 'no_desea' || f.videos.length > 0);
        $('sg-videos-enviados').innerHTML = f.videos.length ? '<div class="mb-2">' + lista(f.videos.map(v => `<b>${esc(v.titulo)}</b> · ${esc(v.medio)} · ${esc(v.fecha)}<br>`
            + (v.ayudo === null ? (CFG.editar ? `¿Le ayudó? <button type="button" class="btn btn-sm btn-link p-0 mx-1" data-ayudo="1" data-id="${v.id}">Sí</button><button type="button" class="btn btn-sm btn-link p-0" data-ayudo="0" data-id="${v.id}">No</button>${v.revisar ? ' <span class="badge bg-warning bg-opacity-10 text-warning">Toca preguntar</span>' : ''}` : 'Sin respuesta')
                : (v.ayudo ? '<span class="text-success">Le ayudó</span>' : '<span class="text-danger">No le ayudó</span>'))), '') + '</div>' : '';
        if (!mismo) { $('sg-video-q').value = ''; $('sg-videos').innerHTML = ''; cargarVideos(f.pendientes.map(p => p.ruta).filter(Boolean)); }

        const oferta = f.puede_ofrecer || (f.oferta && f.estado === 'completado');
        mostrar($('sg-caja-oferta'), oferta || f.referidos.length > 0);
        mostrar($('sg-oferta-botones'), CFG.editar && f.puede_ofrecer);
        mostrar($('sg-form-referido'), CFG.editar && oferta);
        $('sg-referidos').innerHTML = (f.oferta ? `<div class="small text-success mb-2">Ofrecido el ${esc(f.oferta)}</div>` : '')
            + (f.referidos.length ? '<div class="mb-2">' + lista(f.referidos.map(r => `<b>${esc(r.nombre)}</b>${r.empresa ? ' — ' + esc(r.empresa) : ''} ${r.estado_badge}`), '') + '</div>' : '');
        if (!mismo) { $('sg-form-referido').reset(); tokenReferido = window.CMG_nuevoTokenGuardado(); }

        todos('#modalSeguimiento .sg-abierto', e => mostrar(e, abierta && (CFG.editar || !e.classList.contains('sg-edita'))));
        todos('#modalSeguimiento .sg-edita:not(.sg-abierto):not(#sg-envio):not(#sg-oferta-botones):not(#sg-form-referido)', e => mostrar(e, CFG.editar));
        mostrar($('sg-btn-eliminar'), CFG.eliminar);
        mostrar($('sg-btn-excluir'), CFG.admin && CFG.editar && !f.excluido);
    }

    function actualizarTel() {
        const t = $('sg-telefono').value.replace(/[^\d+]/g, '');
        if (t) $('sg-llamar').href = 'tel:' + t; else $('sg-llamar').removeAttribute('href');
        $('sg-llamar').classList.toggle('disabled', !t);
    }

    async function cargarVideos(rutas, q = '') {
        if (!CFG.sistema) return;
        if (!rutas.length && !q) { $('sg-videos').innerHTML = '<div class="small text-muted">Al marcar un módulo con problemas aparecen aquí sus videos.</div>'; return; }
        const elegidos = videosElegidos();
        const j = await leer('videosAjax', { rutas: rutas.join(','), q });
        if (!j) return;
        $('sg-videos').innerHTML = j.data.length ? j.data.map(v => `<label class="form-check small mb-1"><input class="form-check-input" type="checkbox" value="${v.id}" ${v.compartible ? '' : 'disabled'} ${elegidos.includes(String(v.id)) ? 'checked' : ''}> ${esc(v.titulo)}${v.compartible ? '' : ' <span class="text-muted">(no disponible para enviar)</span>'}</label>`).join('')
            : '<div class="small text-muted">Todavía no hay videos para esto. Queda anotado para grabarlo.</div>';
    }
    const videosElegidos = () => [...document.querySelectorAll('#sg-videos input:checked')].map(i => i.value);

    /** Guarda teléfono y correo si el asesor los cambió y no pulsó «Guardar datos». */
    async function contactoAlDia() {
        if ($('sg-telefono').value.trim() === ficha.telefono && $('sg-correo').value.trim() === ficha.correo) return true;
        return !!(await enviar('contactoAjax', { id: ficha.id, telefono: $('sg-telefono').value, correo: $('sg-correo').value }, { silencioso: true }));
    }

    /** Confirma el destino antes de enviar por WhatsApp o correo. */
    async function confirmarEnvio(que, medio) {
        if (!(await contactoAlDia())) return false;
        const destino = medio === 'correo' ? ficha.correo : ficha.telefono;
        if (!destino) { error(medio === 'correo' ? 'Escriba el correo del cliente.' : 'Escriba el celular del cliente.'); return false; }
        return (await Swal.fire({ icon: 'question', title: `¿Enviar ${que}?`, text: `Se enviará a ${ficha.contacto}: ${destino}. Confirme el dato con el cliente.`, showCancelButton: true, confirmButtonText: 'Sí, enviar', cancelButtonText: 'Volver' })).isConfirmed;
    }

    async function registrarLlamada(resultado, boton) {
        const d = { id: ficha.id, resultado };
        if (resultado === 'llamar_despues') {
            const r = await Swal.fire({ title: '¿Cuándo lo volvemos a llamar?', showCancelButton: true, confirmButtonText: 'Programar', cancelButtonText: 'Volver',
                html: '<input type="date" id="sw-f" class="form-control mb-2" aria-label="Fecha"><input type="time" id="sw-h" class="form-control mb-2" aria-label="Hora"><input id="sw-n" class="form-control" maxlength="500" placeholder="Nota (opcional)">',
                preConfirm: () => { const f = $('sw-f').value; if (!f) { Swal.showValidationMessage('Elija la fecha.'); return false; } return { fecha: f, hora: $('sw-h').value, nota: $('sw-n').value }; } });
            if (!r.isConfirmed) return;
            Object.assign(d, r.value);
        } else if (resultado !== 'contesto') {
            const t = { no_contesto: '¿Registrar que no contestó?', equivocado: '¿El número está equivocado?', no_desea: '¿No desea que lo llamemos?' }[resultado];
            const r = await Swal.fire({ icon: resultado === 'no_desea' ? 'warning' : 'question', title: t, text: resultado === 'no_desea' ? (ficha.id_contacto ? 'No se volverá a llamar a esta persona.' : 'No se volverá a llamar a este cliente.') : '', input: 'text', inputPlaceholder: 'Nota (opcional)', inputAttributes: { maxlength: 500 }, showCancelButton: true, confirmButtonText: 'Sí, registrar', cancelButtonText: 'Volver' });
            if (!r.isConfirmed) return;
            d.nota = r.value || '';
        }
        const j = await enviar('llamadaAjax', d, { boton });
        if (j && resultado !== 'equivocado' && resultado !== 'contesto') bootstrap.Modal.getInstance($('modalSeguimiento'))?.hide();
    }

    /** Todos los usuarios del cliente; se puede pasar la llamada a otro mientras el seguimiento esté abierto. */
    function pintarPersonas(f, abierta) {
        const puede = abierta && CFG.editar && !f.excluido;
        mostrar($('sg-caja-personas'), f.personas.some(p => p.id !== f.id_contacto) || f.personas.length > 1);
        $('sg-personas-n').textContent = `(${f.personas.length})`;
        $('sg-personas').innerHTML = lista(f.personas.map(p => {
            const actual = p.id === f.id_contacto;
            const lado = actual ? '<span class="badge bg-primary bg-opacity-10 text-primary">Se llama a</span>'
                : p.no_contactar ? '<span class="badge bg-danger bg-opacity-10 text-danger">No desea llamadas</span>'
                : p.sin_autorizacion ? '<span class="badge bg-danger bg-opacity-10 text-danger">No autorizó contacto</span>'
                : p.elegible ? (puede ? `<button type="button" class="btn btn-sm btn-outline-primary py-0" data-persona="${p.id}">Llamar</button>` : '')
                : (f.excluido ? '' : '<span class="badge bg-secondary bg-opacity-10 text-secondary" title="También está asignado a la empresa que vende el sistema">De su equipo</span>');
            return `<div class="d-flex justify-content-between align-items-start gap-2"><span class="fw-semibold">${esc(p.nombre)}</span>${lado}</div>`
                + `<div>${esc([p.telefono || 'Sin teléfono', p.correo].filter(Boolean).join(' · '))}</div>`
                + (p.nivel ? `<div class="text-muted">${esc(p.nivel)} · ${p.ultimo_uso ? `último uso ${esc(p.ultimo_uso)}, ${p.dias} día(s) en el último mes` : 'sin uso registrado'}</div>`
                    + `<div class="text-muted">${p.llamada ? 'Última llamada: ' + esc(p.llamada) : 'Sin llamadas registradas'}</div>` : '');
        }), '');
    }

    async function llamarA(id, boton) {
        const p = ficha.personas.find(x => x.id === id);
        if (!p) return;
        const r = await Swal.fire({ icon: 'question', title: `¿Llamar a ${p.nombre}?`, showCancelButton: true, confirmButtonText: 'Sí, cambiar', cancelButtonText: 'Volver',
            text: `Reemplaza a ${ficha.contacto} en este seguimiento.${ficha.estado === 'enviado' ? ' El enlace que ya se envió dejará de servir.' : ''} Lo que haya llenado del formulario sin guardar se pierde.` });
        if (r.isConfirmed) enviar('cambiarContactoAjax', { id: ficha.id, id_contacto: id }, { boton });
    }

    function enlazarFicha() {
        const m = $('modalSeguimiento');
        $('sg-telefono').addEventListener('input', actualizarTel);
        $('sg-btn-contacto').addEventListener('click', (e) => enviar('contactoAjax', { id: ficha.id, telefono: $('sg-telefono').value, correo: $('sg-correo').value }, { boton: e.currentTarget }));
        $('sg-btn-guardar').addEventListener('click', (e) => enviar('completarAjax', { id: ficha.id, respuestas: JSON.stringify(SEG_Formulario.leer($('sg-form'))), notas: $('sg-notas').value }, { boton: e.currentTarget }));
        let t = null;
        $('sg-video-q').addEventListener('input', (e) => { clearTimeout(t); const q = e.target.value.trim(); t = setTimeout(() => cargarVideos(ficha.pendientes.map(p => p.ruta).filter(Boolean), q), 350); });
        $('sg-form-referido').addEventListener('submit', async (e) => {
            e.preventDefault();
            const j = await enviar('referidoAjax', { ...Object.fromEntries(new FormData(e.target)), id: ficha.id, token_guardado: tokenReferido }, { boton: e.target.querySelector('button') });
            if (j) { e.target.reset(); tokenReferido = window.CMG_nuevoTokenGuardado(); }
        });
        $('sg-btn-eliminar').addEventListener('click', async (e) => {
            const boton = e.currentTarget;
            const r = await Swal.fire({ icon: 'warning', title: '¿Eliminar este seguimiento?', text: 'Dejará de verse en los listados, con sus respuestas y pendientes.', showCancelButton: true, confirmButtonText: 'Sí, eliminar', cancelButtonText: 'Volver', confirmButtonColor: '#dc3545' });
            if (r.isConfirmed && await enviar('eliminarAjax', { id: ficha.id }, { boton })) bootstrap.Modal.getInstance(m)?.hide();
        });
        $('sg-btn-excluir').addEventListener('click', async (e) => {
            const boton = e.currentTarget;
            const r = await Swal.fire({ icon: 'warning', title: '¿Excluir a este cliente?', text: `No se llamará ni se enviará el formulario a ${CFG.sistema ? 'ninguna persona de ' : ''}${ficha.empresa}. Se cancela lo que esté abierto.`, input: 'text', inputPlaceholder: 'Motivo (opcional)', inputAttributes: { maxlength: 300 }, showCancelButton: true, confirmButtonText: 'Sí, excluir', cancelButtonText: 'Volver' });
            if (r.isConfirmed) enviar('excluirClienteAjax', { id: ficha.id, motivo: r.value || '' }, { boton });
        });
        m.addEventListener('click', async (e) => {
            const b = e.target.closest('button');
            if (!b || !ficha) return;
            const d = b.dataset;
            if (b.id === 'sg-permitir') enviar('permitirAjax', { id: ficha.id }, { boton: b });
            else if (b.id === 'sg-incluir') { const id = ficha.id; if (await enviar('incluirClienteAjax', { ruc: ficha.clave }, { boton: b })) abrirFicha(id); }
            else if (d.persona) llamarA(Number(d.persona), b);
            else if (d.llamada) registrarLlamada(d.llamada, b);
            else if (d.formulario) { if (await confirmarEnvio('el formulario', d.formulario)) enviar('enviarFormularioAjax', { id: ficha.id, medio: d.formulario }, { boton: b }); }
            else if (d.video) {
                const v = videosElegidos();
                if (!v.length) { error('Marque al menos un video.'); return; }
                if (await confirmarEnvio(v.length > 1 ? 'los videos' : 'el video', d.video) && await enviar('enviarVideosAjax', { id: ficha.id, medio: d.video, videos: v }, { boton: b })) todos('#sg-videos input:checked', i => { i.checked = false; });
            } else if (d.oferta) { if (d.oferta === 'llamada' || await confirmarEnvio('las condiciones', d.oferta)) enviar('ofrecerAjax', { id: ficha.id, medio: d.oferta }, { boton: b }); }
            else if (d.ayudo) enviar('videoAyudoAjax', { id: d.id, ayudo: d.ayudo === '1' ? 1 : '' }, { boton: b });
        });
    }

    // ─── Seguimiento nuevo ──────────────────────────────────────────────────────

    function enlazarNuevo() {
        if (!$('seg-btn-nuevo')) return;
        const limpiar = () => { $('sn-ruc').value = ''; $('sn-contacto').innerHTML = '<option value="">Elija primero el cliente</option>'; $('sn-contacto').disabled = true; };
        $('seg-btn-nuevo').addEventListener('click', () => {
            tokenNuevo = window.CMG_nuevoTokenGuardado();
            $('sn-buscar').value = ''; $('sn-lista').innerHTML = ''; limpiar();
            bootstrap.Modal.getOrCreateInstance($('modalSegNuevo')).show();
        });
        let t = null;
        $('sn-buscar').addEventListener('keydown', (e) => { if ((e.key === 'Backspace' || e.key === 'Delete') && $('sn-ruc').value) { e.preventDefault(); e.target.value = ''; $('sn-lista').innerHTML = ''; limpiar(); } });
        $('sn-buscar').addEventListener('input', (e) => {
            clearTimeout(t); limpiar();
            const q = e.target.value.trim();
            if (q.length < 2) { $('sn-lista').innerHTML = ''; return; }
            t = setTimeout(async () => {
                const j = await leer('empresasAjax', { q });
                if (j) $('sn-lista').innerHTML = j.data.map(c => `<button type="button" class="list-group-item list-group-item-action py-1" data-ruc="${esc(c.ruc)}">${esc(c.empresa)} <span class="text-muted">${esc(c.identificacion)}</span></button>`).join('') || '<div class="text-muted p-2">Sin resultados.</div>';
            }, 300);
        });
        $('sn-lista').addEventListener('click', async (e) => {
            const b = e.target.closest('[data-ruc]');
            if (!b) return;
            $('sn-ruc').value = b.dataset.ruc; $('sn-buscar').value = b.textContent.trim(); $('sn-lista').innerHTML = '';
            const j = await leer('contactosAjax', { clave: b.dataset.ruc });
            if (!j || $('sn-ruc').value !== b.dataset.ruc) return;
            $('sn-contacto').innerHTML = j.data.map(c => `<option value="${c.id}">${esc(c.nombre)} — ${esc(c.telefono || 'sin teléfono')}</option>`).join('') || `<option value="">${CFG.sistema ? 'No tiene a quién llamar o está excluido' : 'Este cliente está excluido'}</option>`;
            $('sn-contacto').disabled = !j.data.length;
        });
        $('sn-btn').addEventListener('click', async (e) => {
            const boton = e.currentTarget;
            const d = { ruc: $('sn-ruc').value, id_usuario_contacto: $('sn-contacto').value, token_guardado: tokenNuevo };
            let j = await enviar('crearAjax', d, { boton, silencioso: true });
            if (j && j.confirmar) {
                const r = await Swal.fire({ icon: 'warning', title: 'Seguimiento reciente', text: j.confirmar, showCancelButton: true, confirmButtonText: 'Sí, crear', cancelButtonText: 'Volver' });
                if (!r.isConfirmed) return;
                j = await enviar('crearAjax', { ...d, confirmado: 1 }, { boton, silencioso: true });
            }
            if (j && j.id) { bootstrap.Modal.getInstance($('modalSegNuevo'))?.hide(); abrirFicha(j.id); }
        });
    }

    // ─── Pendientes ─────────────────────────────────────────────────────────────

    function pintarPendiente(p) {
        registro = p;
        const cerrado = p.estado === 'resuelto' || p.estado === 'descartado';
        $('sp-titulo').textContent = `${p.tipo}${p.modulo ? ' — ' + p.modulo : ''}`;
        $('sp-datos').textContent = [p.empresa, p.contacto, p.fecha, p.motivo].filter(Boolean).join(' · ');
        $('sp-detalle').textContent = p.detalle;
        $('sp-estado').value = p.estado; $('sp-responsable').value = String(p.id_responsable); $('sp-limite').value = p.fecha_limite;
        $('sp-solucion').value = p.solucion; $('sp-grave').checked = p.grave;
        mostrar($('sp-avisar'), cerrado && CFG.editar);
        $('sp-avisado').textContent = p.avisado ? 'Avisado el ' + p.avisado : '';
    }

    function enlazarPendiente() {
        $('sp-btn')?.addEventListener('click', async (e) => {
            const j = await enviar('pendienteAjax', { id: registro.id, estado: $('sp-estado').value, id_responsable: $('sp-responsable').value, fecha_limite: $('sp-limite').value, solucion: $('sp-solucion').value, grave: $('sp-grave').checked ? 1 : '' }, { boton: e.currentTarget });
            if (j) pintarPendiente(j.registro);
        });
        todos('[data-avisar]', b => b.addEventListener('click', async () => { const j = await enviar('avisarPendienteAjax', { id: registro.id, medio: b.dataset.avisar }, { boton: b }); if (j) pintarPendiente(j.registro); }));
        $('seg-btn-sinvideo')?.addEventListener('click', async () => {
            const j = await leer('modulosSinVideoAjax');
            if (j) Swal.fire({ title: 'Módulos sin video', width: 640, html: j.data.length ? '<p class="small text-muted">Los clientes reportaron problemas y no hay un video de ayuda. Conviene grabar primero los de arriba.</p><table class="table table-sm small text-start"><thead><tr><th>Módulo</th><th>No sabe usarlo</th><th>Problemas</th><th>Clientes</th></tr></thead><tbody>' + j.data.map(m => `<tr><td>${esc(m.modulo)}</td><td>${esc(m.dudas)}</td><td>${esc(m.problemas)}</td><td>${esc(m.clientes)}</td></tr>`).join('') + '</tbody></table>' : 'No hay módulos pendientes de video.' });
        });
    }

    // ─── Referidos ──────────────────────────────────────────────────────────────

    const hoy = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };

    function pintarReferido(r) {
        registro = r;
        $('sr-titulo').textContent = r.nombre; $('sr-estado').innerHTML = r.estado_badge;
        const dato = (t, v) => v ? `<dt class="col-4 col-md-3 text-muted fw-normal">${t}</dt><dd class="col-8 col-md-9 mb-1">${esc(v)}</dd>` : '';
        $('sr-datos').innerHTML = dato('Recomendado por', `${r.refiere} (${r.empresa})`) + dato('Empresa', r.empresa_referida) + dato('RUC', r.ruc) + dato('Teléfono', r.telefono) + dato('Correo', r.correo)
            + dato('Registrado', r.fecha) + dato('Vence', r.vence) + dato('Contrató', r.fecha_contrato) + dato('Primer pago sin IVA', r.valor_base ? '$' + r.valor_base : '')
            + dato('Comisión', r.comision ? `$${r.comision} (${r.porcentaje}%)` : '') + dato('Pagada', r.pagada ? `${r.pagada} · ${r.forma}${r.referencia ? ' · ' + r.referencia : ''}` : '') + dato('Motivo', r.motivo);
        mostrar($('sr-nollamar'), !r.acepta_llamada && r.estado === 'registrado');
        mostrar($('sr-avisar'), CFG.editar && (r.estado === 'por_pagar' || r.estado === 'pagada'));
        $('sr-avisado').textContent = r.avisado ? 'Avisado el ' + r.avisado : '';
        mostrar($('sr-btn-crm'), CFG.editar && !r.en_crm && ['registrado', 'contactado', 'contrato'].includes(r.estado));

        const boton = (e, t, c) => `<button type="button" class="btn btn-sm btn-${c}" data-paso="${e}">${t}</button>`;
        const campo = (id, t, html) => `<div><label class="form-label small mb-1 d-block" for="${id}">${t}</label>${html}</div>`;
        const fila = (h) => `<div class="d-flex flex-wrap gap-2 align-items-end border-top pt-3 mt-2">${h}</div>`;
        let h = '';
        if (CFG.editar) {
            if (r.pasos.includes('contactado')) h += fila(boton('contactado', 'Ya lo contactamos', 'outline-primary'));
            if (r.pasos.includes('contrato')) h += fila(campo('sr-fecha', 'Fecha en que contrató', `<input type="date" class="form-control form-control-sm" id="sr-fecha" value="${hoy()}">`) + campo('sr-ruc', 'RUC con que contrató', `<input class="form-control form-control-sm" id="sr-ruc" maxlength="13" value="${esc(r.ruc)}">`) + boton('contrato', 'Contrató', 'success'));
            if (r.pasos.includes('por_pagar')) h += CFG.admin
                ? fila(campo('sr-base', 'Primer pago sin IVA', '<input class="form-control form-control-sm" id="sr-base" inputmode="decimal" placeholder="0.00">') + '<button type="button" class="btn btn-sm btn-outline-secondary" id="sr-buscar-pago">Buscar su primer pago</button>' + boton('por_pagar', 'Calcular comisión', 'success') + '<div class="w-100 small text-muted" id="sr-pago-info">La comisión se gana cuando el cliente nuevo ya pagó.</div>')
                : fila('<span class="small text-muted">Un administrador calcula la comisión cuando el cliente nuevo ya pagó.</span>');
            if (r.pasos.includes('pagada') && CFG.admin) h += fila(campo('sr-forma', 'Cómo se entregó', '<select class="form-select form-select-sm" id="sr-forma"><option value="transferencia">Transferencia</option><option value="descuento">Descuento en su suscripción</option></select>') + campo('sr-fecha', 'Fecha', `<input type="date" class="form-control form-control-sm" id="sr-fecha" value="${hoy()}">`) + campo('sr-ref', 'Referencia', '<input class="form-control form-control-sm" id="sr-ref" maxlength="200">') + boton('pagada', 'Registrar pago', 'success') + '<div class="w-100 small text-muted">El sistema no transfiere dinero: aquí solo se registra lo que ya se entregó.</div>');
            if (r.pasos.includes('no_contrato')) h += fila(campo('sr-motivo', 'Motivo', '<input class="form-control form-control-sm" id="sr-motivo" maxlength="300">') + boton('no_contrato', 'No contrató', 'outline-danger'));
        }
        $('sr-pasos').innerHTML = h;
    }

    function enlazarReferido() {
        const val = (id) => $(id) ? $(id).value : '';
        $('sr-pasos').addEventListener('click', async (e) => {
            const b = e.target.closest('button');
            if (!b) return;
            if (b.id === 'sr-buscar-pago') {
                const j = await leer('primerPagoAjax', { id: registro.id });
                if (!j) return;
                if (j.pago) $('sr-base').value = j.pago.base;
                $('sr-pago-info').textContent = j.pago ? `Factura ${j.pago.numero} del ${j.pago.fecha}, pagada.` : 'No se encontró una factura pagada con ese RUC. Escriba el valor si ya pagó por otro medio.';
                return;
            }
            const estado = b.dataset.paso;
            const j = await enviar('moverReferidoAjax', { id: registro.id, estado, fecha: val('sr-fecha'), ruc: val('sr-ruc'), valor_base: val('sr-base'), forma_entrega: val('sr-forma'), referencia: val('sr-ref'), motivo: val('sr-motivo') }, { boton: b });
            if (j) pintarReferido(j.registro);
        });
        $('sr-btn-crm').addEventListener('click', async (e) => { const j = await enviar('referidoCrmAjax', { id: registro.id }, { boton: e.currentTarget }); if (j) pintarReferido(j.registro); });
        todos('[data-comision]', b => b.addEventListener('click', async () => { const j = await enviar('avisarComisionAjax', { id: registro.id, medio: b.dataset.comision }, { boton: b }); if (j) pintarReferido(j.registro); }));
    }

    async function abrirRegistro(id) {
        const j = await leer('hijoAjax', { seccion: CFG.seccion, id });
        if (!j) return;
        const pend = CFG.seccion === 'pendientes';
        (pend ? pintarPendiente : pintarReferido)(j.registro);
        bootstrap.Modal.getOrCreateInstance($(pend ? 'modalSegPendiente' : 'modalSegReferido')).show();
    }

    // ─── Arranque ───────────────────────────────────────────────────────────────

    document.addEventListener('DOMContentLoaded', () => {
        window.currentPage = CFG.page || 1;
        $('tbodySeg').addEventListener('click', (e) => {
            if (e.target.closest('.seg-marca')) { marcados(); return; }
            const tr = e.target.closest('.seg-row');
            if (tr) (CFG.seccion === 'llamadas' ? abrirFicha : abrirRegistro)(tr.dataset.id);
        });
        $('seg-todos')?.addEventListener('change', (e) => { todos('#tbodySeg .seg-marca input', i => { i.checked = e.target.checked; }); marcados(); });
        $('seg-btn-asignar')?.addEventListener('click', (e) => { if (!$('seg-asesor').value) { error('Elija el asesor.'); return; } enviar('asignarAjax', { ids: marcados(), id_asesor: $('seg-asesor').value }, { boton: e.currentTarget }); });
        todos('[data-ver-seguimiento]', b => mostrar(b, CFG.verFicha));
        todos('[data-ver-seguimiento]', b => b.addEventListener('click', () => { const id = registro.id_seguimiento; bootstrap.Modal.getInstance(b.closest('.modal'))?.hide(); abrirFicha(id); }));
        enlazarFicha(); enlazarNuevo(); enlazarPendiente(); enlazarReferido();
        if (typeof window.CMG_initSort === 'function') sorter = window.CMG_initSort(CFG.pref, (c, d, sorts) => { window.currentSorts = sorts; buscar(1); }, { sorts: window.currentSorts, multi: true });
    });
})();
