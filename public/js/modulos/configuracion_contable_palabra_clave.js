/**
 * Configuración Contable → Reglas por Palabra Clave (compras y liquidaciones de compra).
 * La tabla la pinta configuracion_contable_modal.js (dimensión 'palabra_clave', igual que las demás
 * tablas de reglas); aquí viven el resumen y las acciones de cada fila, la ventana de la regla
 * (palabras como chips, proveedor, prioridad, vista previa en vivo) y «Probar texto».
 * Diseño: docs/diseno/reglas-palabra-clave.md · Manual: modulos/configuracion-contable.
 */
(function () {
    'use strict';
    if (window.__CMG_palabraClave) return;
    window.__CMG_palabraClave = true;

    const API = `${window.BASE_URL || ''}/modulos/configuracion-contable`;
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const $ = (id) => document.getElementById(id);
    const recargar = () => window.ASIENTOPROG_cargarDim && window.ASIENTOPROG_cargarDim('palabra_clave');
    const toast = (icon, title) => window.Swal
        ? Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 2200, timerProgressBar: true }).fire({ icon, title })
        : alert(title);
    const errorMsg = (msg) => window.Swal ? Swal.fire('No se pudo completar', msg, 'error') : alert(msg);

    async function postJson(accion, datos) {
        const fd = new FormData();
        Object.entries(datos).forEach(([k, v]) => fd.append(k, typeof v === 'object' ? JSON.stringify(v) : v));
        const r = await fetch(`${API}/${accion}`, { method: 'POST', body: fd });
        return r.json();
    }

    const chipsHtml = (lista, clase) => (lista || []).map(p =>
        `<span class="badge ${clase} fw-normal me-1 mb-1">${esc(p)}</span>`).join('');

    // ── Fila de la tabla ────────────────────────────────────────────────────────────────────
    /** Resumen (debajo del nombre) y acciones de una regla en la tabla. */
    window.PCLAVE_htmlFila = function (ent) {
        const inactiva = ent.estado !== 'activo';
        const cob = ent.cobertura;
        let lineaCob = '';
        if (inactiva) {
            lineaCob = '<span class="badge bg-secondary bg-opacity-10 text-secondary border">Apagada</span>';
        } else if (cob) {
            lineaCob = cob.lineas
                ? `<span title="Líneas de compras y liquidaciones con alguna de las palabras">${cob.lineas} línea(s) · ${cob.items} ítem(s) · ${cob.proveedores} proveedor(es)</span>`
                : '<span class="text-warning">Todavía no coincide con ninguna línea de compra</span>';
            if (cob.lineas_perdidas > 0) {
                lineaCob += ` <span class="text-danger" title="Otra regla coincide con las mismas líneas y le gana (proveedor, prioridad o antigüedad)">
                    <i class="bi bi-exclamation-triangle"></i> ${cob.lineas_perdidas} línea(s) las gana ${esc((cob.contra || []).map(n => `«${n}»`).join(', '))}</span>`;
            }
        }
        const resumen = `
            <div style="font-size:.72rem;" class="mt-1">
                <div>${chipsHtml(ent.palabras, 'bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25')}${(ent.excluir || []).length
                    ? `<span class="text-muted me-1">excepto</span>${chipsHtml(ent.excluir, 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25')}` : ''}</div>
                <div class="text-muted">${ent.proveedor ? `<i class="bi bi-truck me-1"></i>Solo ${esc(ent.proveedor)} · ` : ''}Prioridad ${esc(ent.prioridad)}${lineaCob ? ' · ' + lineaCob : ''}</div>
            </div>`;
        const conProveedores = !inactiva && cob && cob.lineas > 0;
        const acciones = `
            ${conProveedores ? `<button type="button" class="btn btn-outline-info btn-sm py-0" style="font-size:.75rem;" onclick="event.stopPropagation(); PCLAVE_verProveedores(${parseInt(ent.clave, 10)})"
                    title="Ver a qué proveedores se aplica la regla y, si no, por qué">
                <i class="bi bi-truck me-1"></i>Proveedores <span class="badge bg-info bg-opacity-25 text-info-emphasis">${cob.proveedores}</span>
            </button>` : ''}
            <button type="button" class="btn btn-outline-primary btn-sm py-0" style="font-size:.75rem;" onclick="PCLAVE_abrir(${parseInt(ent.clave, 10)})" title="Palabras, proveedor y prioridad">
                <i class="bi bi-pencil me-1"></i>Editar
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm py-0" style="font-size:.75rem;" onclick="PCLAVE_alternar(${parseInt(ent.clave, 10)}, ${inactiva ? 1 : 0})"
                    title="${inactiva ? 'Volver a aplicarla en los asientos' : 'Deja de aplicarse sin perder sus palabras ni sus cuentas'}">
                <i class="bi ${inactiva ? 'bi-toggle-off' : 'bi-toggle-on'} me-1"></i>${inactiva ? 'Encender' : 'Apagar'}
            </button>`;
        return { resumen, acciones, inactiva };
    };

    window.PCLAVE_alternar = async function (id, activar) {
        try {
            const res = await postJson('estadoReglaPalabraClaveAjax', { id, activa: activar ? '1' : '0' });
            if (!res.ok) return errorMsg(res.error);
            toast('success', activar ? 'Regla encendida.' : 'Regla apagada.');
            recargar();
        } catch (e) { console.error(e); errorMsg('Error de conexión.'); }
    };

    // ── Chips de palabras ───────────────────────────────────────────────────────────────────
    function chips(contId, inputId, clase) {
        const cont = $(contId), input = $(inputId);
        let lista = [];
        const pintar = () => {
            cont.querySelectorAll('.pclave-chip').forEach(c => c.remove());
            lista.forEach((p, i) => {
                const chip = document.createElement('span');
                chip.className = `badge ${clase} fw-normal pclave-chip d-inline-flex align-items-center gap-1`;
                chip.innerHTML = `${esc(p)} <i class="bi bi-x" role="button" title="Quitar"></i>`;
                chip.querySelector('i').addEventListener('click', () => { lista.splice(i, 1); pintar(); cambio(); });
                cont.insertBefore(chip, input);
            });
        };
        const agregar = (texto) => {
            texto.split(',').map(t => t.trim().replace(/\s+/g, ' ')).filter(Boolean).forEach(t => {
                const n = t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
                if (!lista.some(x => x.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '') === n)) lista.push(t);
            });
            input.value = '';
            pintar();
            cambio();
        };
        let cambio = () => {};
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ',') {
                e.preventDefault();
                if (input.value.trim()) agregar(input.value);
            } else if (e.key === 'Backspace' && input.value === '' && lista.length) {
                lista.pop(); pintar(); cambio();
            }
        });
        input.addEventListener('blur', () => { if (input.value.trim()) agregar(input.value); });
        input.addEventListener('paste', () => setTimeout(() => { if (input.value.includes(',')) agregar(input.value); }, 0));
        cont.addEventListener('click', (e) => { if (e.target === cont) input.focus(); });
        return {
            get: () => lista.slice().concat(input.value.trim() ? [input.value.trim()] : []),
            set: (v) => { lista = (v || []).slice(); input.value = ''; pintar(); },
            onChange: (fn) => { cambio = fn; },
        };
    }

    // ── Buscadores con selección (proveedor, cuenta) ────────────────────────────────────────
    function buscador(inputId, hiddenId, buscar, pintarOpcion, alElegir) {
        const input = $(inputId), hidden = $(hiddenId), sug = $(`${inputId}_sug`);
        let timer = null;
        input.addEventListener('input', () => {
            hidden.value = '';
            alElegir && alElegir();
            const q = input.value.trim();
            clearTimeout(timer);
            if (q.length < 2) { sug.style.display = 'none'; return; }
            timer = setTimeout(async () => {
                try {
                    const lista = await buscar(q);
                    sug.innerHTML = '';
                    lista.forEach(item => {
                        const b = document.createElement('button');
                        b.type = 'button';
                        b.className = 'list-group-item list-group-item-action py-1 px-2 border-0 small text-dark bg-white';
                        b.innerHTML = pintarOpcion(item);
                        b.addEventListener('click', () => {
                            hidden.value = item.id;
                            input.value = item.etiqueta;
                            sug.style.display = 'none';
                            alElegir && alElegir();
                        });
                        sug.appendChild(b);
                    });
                    sug.style.display = lista.length ? 'block' : 'none';
                } catch (e) { console.error(e); }
            }, 300);
        });
        input.addEventListener('blur', () => setTimeout(() => { sug.style.display = 'none'; }, 200));
        return {
            set: (id, etiqueta) => { hidden.value = id || ''; input.value = etiqueta || ''; },
            id: () => parseInt(hidden.value, 10) || 0,
        };
    }

    const buscarProveedor = async (q) => {
        const lista = await (await fetch(`${API}/searchEntidadesAjax?tipo=proveedor&q=${encodeURIComponent(q)}`)).json();
        return (Array.isArray(lista) ? lista : []).map(p => ({ id: p.id, etiqueta: p.text, ident: p.identificacion }));
    };
    const pintarProveedor = (p) => `${esc(p.etiqueta)}${p.ident ? ` <span class="text-muted">${esc(p.ident)}</span>` : ''}`;

    // ── Ventana de la regla ─────────────────────────────────────────────────────────────────
    let ui = null;
    let guardando = false;
    let timerPrevia = null;
    let pedidoPrevia = 0;

    function iniciarModal() {
        if (ui) return ui;
        const tipoCuentaSubtotal = ((window.CONCEPTOS_CONFIGURADOS || []).find(c => c.codigo === 'SUBTOTALFACTURACOMPRA') || {}).tipo_cuenta || '';
        ui = {
            modal: bootstrap.Modal.getOrCreateInstance($('modalPalabraClave')),
            palabras: chips('pclavePalabras', 'pclavePalabrasInput', 'bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25'),
            excluir: chips('pclaveExcluir', 'pclaveExcluirInput', 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25'),
            proveedor: buscador('pclaveProveedor', 'pclaveIdProveedor', buscarProveedor, pintarProveedor, () => programarPrevia()),
            cuenta: buscador('pclaveCuenta', 'pclaveIdCuenta', async (q) => {
                const res = await (await fetch(`${window.BASE_URL}/modulos/plan-cuentas/searchAjaxCuentas?q=${encodeURIComponent(q)}&tipo=${encodeURIComponent(tipoCuentaSubtotal)}`)).json();
                return (res.ok && Array.isArray(res.data) ? res.data : []).map(c => ({ id: c.id, etiqueta: `${c.codigo} - ${c.nombre}` }));
            }, (c) => esc(c.etiqueta)),
        };
        ui.palabras.onChange(programarPrevia);
        ui.excluir.onChange(programarPrevia);
        $('pclavePrioridad').addEventListener('input', programarPrevia);
        $('pclaveGuardar').addEventListener('click', guardar);
        $('pclaveEliminar').addEventListener('click', eliminar);
        $('pclaveVerProv').addEventListener('click', verProveedoresDesdeEditar);
        // Pestaña «Ítems sin regla»
        $('pclaveSrBuscar').addEventListener('input', () => { clearTimeout(sr.timer); sr.timer = setTimeout(() => cargarSinRegla(false), 400); });
        $('pclaveSrSoloPend').addEventListener('change', () => cargarSinRegla(false));
        $('pclaveSrLista').addEventListener('click', clicSinReglaModal);
        return ui;
    }

    function datosModal() {
        return {
            id: parseInt($('pclaveId').value, 10) || 0,
            nombre: $('pclaveNombre').value.trim(),
            palabras: ui.palabras.get(),
            excluir: ui.excluir.get(),
            id_proveedor: ui.proveedor.id() || '',
            prioridad: $('pclavePrioridad').value || '100',
        };
    }

    /**
     * Abre la ventana de la regla: id > 0 para editar; sin id, una nueva. `pre` (opcional, para una
     * nueva) la deja ya llena: { nombre, palabras: [], id_cuenta, cuenta } (desde «Sugerencias»).
     */
    window.PCLAVE_abrir = async function (id, pre) {
        iniciarModal();
        $('pclaveId').value = '0';
        $('pclaveNombre').value = '';
        $('pclavePrioridad').value = '100';
        ui.palabras.set([]);
        ui.excluir.set([]);
        ui.proveedor.set('', '');
        ui.cuenta.set('', '');
        $('pclaveTitulo').textContent = id ? 'Editar regla por palabra clave' : 'Nueva regla por palabra clave';
        $('pclaveEliminar').classList.toggle('d-none', !id);
        $('pclaveVerProv').classList.toggle('d-none', !id);
        // La cuenta del modal es un atajo para una regla nueva; en una existente se edita en la tabla.
        $('pclaveCuentaCol').classList.toggle('d-none', !!id);
        $('pclavePrevia').innerHTML = '<span class="text-muted">Escriba al menos una palabra para ver con qué ítems coincide.</span>';
        $('pclavePreviaResumen').textContent = '';
        bootstrap.Tab.getOrCreateInstance($('pclaveTabPrevia')).show();
        $('pclaveSrBuscar').value = '';
        $('pclaveSrSoloPend').checked = true;
        $('pclaveSrLista').innerHTML = '';
        $('pclaveSrResumen').textContent = '';
        $('pclaveSinReglaCont').textContent = '';
        sr.res = null;
        if (id) {
            try {
                const res = await (await fetch(`${API}/obtenerReglaPalabraClaveAjax?id=${id}`)).json();
                if (!res.ok) return errorMsg(res.error);
                const r = res.data;
                $('pclaveId').value = r.id;
                $('pclaveNombre').value = r.nombre;
                $('pclavePrioridad').value = r.prioridad;
                ui.palabras.set(r.palabras);
                ui.excluir.set(r.excluir);
                ui.proveedor.set(r.id_proveedor, r.proveedor || '');
                programarPrevia();
            } catch (e) { console.error(e); return errorMsg('Error de conexión.'); }
        }
        if (!id && pre) {
            $('pclaveNombre').value = pre.nombre || '';
            ui.palabras.set(pre.palabras || []);
            if (pre.id_cuenta) ui.cuenta.set(pre.id_cuenta, pre.cuenta || '');
            programarPrevia();
        }
        ui.modal.show();
        cargarSinRegla(false);   // también para el contador de la pestaña
        setTimeout(() => $(id || pre ? 'pclavePalabrasInput' : 'pclaveNombre').focus(), 300);
    };

    function programarPrevia() {
        clearTimeout(timerPrevia);
        timerPrevia = setTimeout(() => { cargarPrevia(); cargarSinRegla(false); }, 400);
    }

    async function cargarPrevia() {
        const d = datosModal();
        const cont = $('pclavePrevia'), resumen = $('pclavePreviaResumen');
        if (!d.palabras.length) {
            cont.innerHTML = '<span class="text-muted">Escriba al menos una palabra para ver con qué ítems coincide.</span>';
            resumen.textContent = '';
            return;
        }
        const nro = ++pedidoPrevia;
        resumen.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        try {
            const res = await postJson('vistaPreviaPalabraClaveAjax', { ...d, anio: ($('dim_anio_palabra_clave') || {}).value || '' });
            if (nro !== pedidoPrevia) return;   // llegó una respuesta vieja
            if (!res.ok) { resumen.textContent = ''; cont.innerHTML = `<span class="text-danger">${esc(res.error)}</span>`; return; }
            pintarPrevia(res.data);
        } catch (e) { console.error(e); }
    }

    function pintarPrevia(p) {
        const tabla = (filas, conMotivos) => `
            <div class="border rounded" style="max-height:220px; overflow:auto;">
                <table class="table table-sm mb-0 small" data-sin-marca-anulado>
                    <thead class="table-light"><tr><th>Ítem</th><th class="text-end">Líneas</th><th class="text-end">Prov.</th><th>Palabra</th>${conMotivos ? '<th>Nota</th>' : ''}</tr></thead>
                    <tbody>${filas.slice(0, 150).map(f => `
                        <tr><td class="text-truncate" style="max-width:320px;" title="${esc(f.item)}">${esc(f.item)}</td>
                            <td class="text-end">${f.lineas}</td><td class="text-end">${f.proveedores}</td>
                            <td>${esc(f.palabra || '')}</td>
                            ${conMotivos ? `<td class="text-warning-emphasis">${esc((f.motivos || []).join('; '))}</td>` : ''}</tr>`).join('')}
                    </tbody>
                </table>
            </div>`;
        const anio = ($('dim_anio_palabra_clave') || {}).value;
        $('pclavePreviaResumen').textContent = `Cambiaría ${p.lineas} línea(s) de ${p.items} ítem(s)${anio ? ` en ${anio}` : ''}.`;
        let html = p.aplica.length
            ? tabla(p.aplica, p.aplica.some(f => (f.motivos || []).length))
            : '<div class="text-muted">Ninguna línea de compra coincide todavía. Revise las palabras (se comparan palabras completas: «extra» no coincide con «extragrande»).</div>';
        if (p.no_cambian.length) {
            html += `<div class="fw-bold mt-2 mb-1 text-secondary"><i class="bi bi-slash-circle me-1"></i>Coinciden pero no cambian (${p.no_cambian.length})</div>` + tabla(p.no_cambian, true);
        }
        if (p.excluidos.length) {
            html += `<div class="fw-bold mt-2 mb-1 text-danger"><i class="bi bi-x-circle me-1"></i>Quitados por Excluir (${p.excluidos.length})</div>` + tabla(p.excluidos, false);
        }
        $('pclavePrevia').innerHTML = html;
    }

    async function guardar() {
        if (guardando) return;
        guardando = true;
        const btn = $('pclaveGuardar');
        btn.disabled = true;
        try {
            const d = datosModal();
            const nueva = !d.id;
            if (nueva && ui.cuenta.id()) d.id_cuenta = ui.cuenta.id();
            const res = await postJson('guardarReglaPalabraClaveAjax', d);
            if (!res.ok) return errorMsg(res.error);
            // Ya existe: un segundo clic edita esta misma regla en vez de crear otra.
            $('pclaveId').value = res.id;
            ui.modal.hide();
            if (res.aviso_cuenta) {
                errorMsg(`La regla se guardó, pero no su cuenta: ${res.aviso_cuenta} Póngala en la tabla.`);
            } else {
                toast('success', nueva ? 'Regla creada. Ponga sus cuentas en la tabla.' : 'Regla guardada.');
            }
            recargar();
        } catch (e) {
            console.error(e);
            errorMsg('Error de conexión.');
        } finally {
            guardando = false;
            btn.disabled = false;
        }
    }

    async function eliminar() {
        const id = parseInt($('pclaveId').value, 10) || 0;
        if (!id) return;
        if (window.Swal) {
            const c = await Swal.fire({
                title: '¿Eliminar la regla?',
                html: 'Se quitan la regla y sus cuentas. Las líneas que tomaba vuelven a contabilizarse por ítem, categoría, marca o General.<br><small class="text-muted">Para dejar de usarla sin perderla, use «Apagar».</small>',
                icon: 'warning', showCancelButton: true, confirmButtonColor: '#d33',
                confirmButtonText: 'Sí, eliminar', cancelButtonText: 'Cancelar',
            });
            if (!c.isConfirmed) return;
        } else if (!confirm('¿Eliminar la regla y sus cuentas?')) {
            return;
        }
        try {
            const res = await postJson('eliminarReglaPalabraClaveAjax', { id });
            if (!res.ok) return errorMsg(res.error);
            ui.modal.hide();
            toast('success', 'Regla eliminada.');
            recargar();
        } catch (e) { console.error(e); errorMsg('Error de conexión.'); }
    }

    // ── Ítems sin regla ─────────────────────────────────────────────────────────────────────
    // Descripciones de compras cuyas líneas hoy no toma ninguna regla (itemsSinReglaPalabraClaveAjax).
    // Dos lugares: la pestaña de la ventana de la regla (marca lo que tomaría la regla escrita y un clic
    // agrega la palabra) y la ventana del acordeón (se eligen palabras y se crea la regla con ellas).
    const norm = (s) => String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim();
    /** Descripción completa como frase válida para la regla (letras, dígitos y « .-/&», máx. 60). */
    const fraseDe = (t) => String(t || '').replace(/[^\p{L}\p{N} .\-\/&]+/gu, ' ').replace(/\s+/g, ' ').trim()
        .replace(/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/gu, '').slice(0, 60).trim();

    /**
     * Tabla de ítems. o = { conEstado, conExcluir, marcadas: Set, excluidas: Set } (palabras ya
     * normalizadas que se resaltan). Las acciones van por data-sr-w / data-sr-x / data-sr-frase / data-sr-mas.
     */
    function htmlSinRegla(res, items, o) {
        if (!items.length) {
            return `<div class="text-muted">${res.total_items
                ? 'Ningún ítem con ese filtro.'
                : 'No hay ítems sin regla: todas las líneas de sus compras las toma alguna regla o su proveedor tiene cuentas propias.'}</div>`;
        }
        const chip = (w) => {
            const n = norm(w);
            const cls = o.marcadas.has(n) ? 'bg-primary text-white border-primary'
                : (o.excluidas.has(n) ? 'bg-danger bg-opacity-10 text-danger border-danger text-decoration-line-through'
                    : 'bg-light text-dark border-secondary border-opacity-25');
            return `<span class="badge border fw-normal me-1 ${cls}" role="button" data-sr-w="${esc(w)}" title="Agregar «${esc(w)}» a las palabras">${esc(w)}${o.conExcluir
                ? ` <i class="bi bi-slash-circle ms-1 opacity-75" data-sr-x="${esc(w)}" title="Agregar «${esc(w)}» a Excluir"></i>` : ''}</span>`;
        };
        const estado = (f) => {
            if (!o.conEstado || !f.cubre) return '';
            return f.cubre >= f.lineas
                ? '<span class="text-success text-nowrap"><i class="bi bi-check2-circle me-1"></i>La toma</span>'
                : `<span class="text-warning-emphasis text-nowrap" title="Las demás líneas tienen una palabra de Excluir">${f.cubre} de ${f.lineas}</span>`;
        };
        const mas = items.length < res.filtrados
            ? `<div class="text-center mt-1"><button type="button" class="btn btn-link btn-sm" data-sr-mas="1">Ver ${numero(Math.min(res.por_pagina, res.filtrados - items.length))} más (${numero(items.length)} de ${numero(res.filtrados)})</button></div>`
            : '';
        return `
            <div class="border rounded" style="max-height:${o.conEstado ? 260 : 420}px; overflow:auto;">
                <table class="table table-sm mb-0 small align-middle" data-sin-marca-anulado data-sin-cabecera-fija>
                    <thead class="table-light" style="position:sticky; top:0; z-index:1;"><tr><th>Ítem y sus palabras</th><th class="text-end">Líneas</th><th class="text-end">Prov.</th>${o.conEstado ? '<th></th>' : ''}<th style="width:34px;"></th></tr></thead>
                    <tbody>${items.map((f, i) => `
                        <tr><td><div class="text-truncate" style="max-width:520px;" title="${esc(f.item)}">${esc(f.item)}</div>
                                <div>${(f.palabras || []).map(chip).join('') || '<span class="text-muted" style="font-size:.7rem;">sin palabras sugeribles</span>'}</div></td>
                            <td class="text-end">${numero(f.lineas)}</td>
                            <td class="text-end" title="${esc(f.proveedor)}${f.proveedores > 1 ? ' y otros' : ''}">${numero(f.proveedores)}</td>
                            ${o.conEstado ? `<td>${estado(f)}</td>` : ''}
                            <td class="p-1"><button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1" data-sr-frase="${i}" title="Agregar la descripción completa como frase"><i class="bi bi-plus-lg"></i></button></td></tr>`).join('')}
                    </tbody>
                </table>
            </div>${mas}`;
    }

    const sr = { res: null, items: [], pagina: 1, pedido: 0, timer: null };

    /** Carga (o agrega la página siguiente, con mas = true) la pestaña de la ventana de la regla. */
    async function cargarSinRegla(mas) {
        const pagina = mas ? sr.pagina + 1 : 1;
        const n = ++sr.pedido;
        if (!mas) $('pclaveSrResumen').innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        try {
            const res = await postJson('itemsSinReglaPalabraClaveAjax', {
                ...datosModal(), anio: ($('dim_anio_palabra_clave') || {}).value || '',
                solo_pendientes: $('pclaveSrSoloPend').checked ? '1' : '0', buscar: $('pclaveSrBuscar').value.trim(), pagina,
            });
            if (n !== sr.pedido) return;
            if (!res.ok) { $('pclaveSrResumen').innerHTML = `<span class="text-danger">${esc(res.error)}</span>`; return; }
            const r = res.data;
            sr.res = r;
            sr.pagina = pagina;
            sr.items = mas ? sr.items.concat(r.items) : r.items;
            const pendientes = r.total_items - (r.con_regla ? r.cubiertos : 0);
            $('pclaveSinReglaCont').textContent = numero(pendientes);
            const anio = ($('dim_anio_palabra_clave') || {}).value;
            $('pclaveSrResumen').textContent = `${numero(r.total_items)} ítem(s) sin regla (${numero(r.total_lineas)} líneas)${anio ? ` en ${anio}` : ''}`
                + (datosModal().id_proveedor ? ' de este proveedor' : '')
                + (r.con_regla ? ` · esta regla tomaría ${numero(r.cubiertos)} por completo · faltan ${numero(pendientes)}.` : '.');
            pintarSinReglaModal();
        } catch (e) { console.error(e); if (n === sr.pedido) $('pclaveSrResumen').innerHTML = '<span class="text-danger">Error de conexión.</span>'; }
    }

    function pintarSinReglaModal() {
        if (!sr.res) return;
        $('pclaveSrLista').innerHTML = htmlSinRegla(sr.res, sr.items, {
            conEstado: sr.res.con_regla, conExcluir: true,
            marcadas: new Set(ui.palabras.get().map(norm)), excluidas: new Set(ui.excluir.get().map(norm)),
        });
    }

    /** Agrega una palabra a una lista de chips (sin repetir) y recalcula. */
    function agregarAChips(lista, w) {
        const actuales = lista.get();
        if (w && !actuales.some(x => norm(x) === norm(w))) lista.set(actuales.concat([w]));
        pintarSinReglaModal();
        programarPrevia();
    }

    function clicSinReglaModal(e) {
        const x = e.target.closest('[data-sr-x]');
        const w = e.target.closest('[data-sr-w]');
        const fr = e.target.closest('[data-sr-frase]');
        if (e.target.closest('[data-sr-mas]')) return cargarSinRegla(true);
        if (x) {
            const p = x.getAttribute('data-sr-x');
            ui.palabras.set(ui.palabras.get().filter(q => norm(q) !== norm(p)));
            return agregarAChips(ui.excluir, p);
        }
        if (w) {
            const p = w.getAttribute('data-sr-w');
            ui.excluir.set(ui.excluir.get().filter(q => norm(q) !== norm(p)));
            return agregarAChips(ui.palabras, p);
        }
        if (fr) {
            const f = sr.items[parseInt(fr.getAttribute('data-sr-frase'), 10)];
            if (f) agregarAChips(ui.palabras, fraseDe(f.item));
        }
    }

    // Ventana del acordeón: se eligen palabras y «Crear regla» abre la ventana de la regla ya llena.
    const srv = { ui: null, res: null, items: [], pagina: 1, pedido: 0, timer: null, elegidas: [] };

    window.PCLAVE_abrirSinRegla = function () {
        if (!srv.ui) {
            srv.ui = { modal: bootstrap.Modal.getOrCreateInstance($('modalPalabraClaveSinRegla')) };
            $('pclaveSrvBuscar').addEventListener('input', () => { clearTimeout(srv.timer); srv.timer = setTimeout(() => cargarSinReglaVentana(false), 400); });
            $('pclaveSrvLista').addEventListener('click', clicSinReglaVentana);
            $('pclaveSrvElegidas').addEventListener('click', (e) => {
                const q = e.target.closest('[data-srv-quitar]');
                if (!q) return;
                srv.elegidas.splice(parseInt(q.getAttribute('data-srv-quitar'), 10), 1);
                pintarSinReglaVentana();
            });
            $('pclaveSrvCrear').addEventListener('click', () => {
                if (!srv.elegidas.length) return;
                const palabras = srv.elegidas.slice();
                srv.ui.modal.hide();
                PCLAVE_abrir(0, { nombre: capital(palabras[0]).slice(0, 120), palabras });
            });
        }
        $('pclaveSrvBuscar').value = '';
        srv.elegidas = [];
        srv.res = null;
        $('pclaveSrvLista').innerHTML = '';
        srv.ui.modal.show();
        cargarSinReglaVentana(false);
    };

    async function cargarSinReglaVentana(mas) {
        const pagina = mas ? srv.pagina + 1 : 1;
        const n = ++srv.pedido;
        const anio = ($('dim_anio_palabra_clave') || {}).value || '';
        if (!mas) $('pclaveSrvResumen').innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Revisando sus compras…';
        try {
            const res = await postJson('itemsSinReglaPalabraClaveAjax', { anio, buscar: $('pclaveSrvBuscar').value.trim(), pagina });
            if (n !== srv.pedido) return;
            if (!res.ok) { $('pclaveSrvResumen').innerHTML = `<span class="text-danger">${esc(res.error)}</span>`; return; }
            srv.res = res.data;
            srv.pagina = pagina;
            srv.items = mas ? srv.items.concat(res.data.items) : res.data.items;
            $('pclaveSrvResumen').textContent = `${numero(srv.res.total_items)} ítem(s) sin regla · ${numero(srv.res.total_lineas)} líneas · ${anio ? `compras de ${anio}` : 'todos los años'}`;
            pintarSinReglaVentana();
        } catch (e) { console.error(e); if (n === srv.pedido) $('pclaveSrvResumen').innerHTML = '<span class="text-danger">Error de conexión.</span>'; }
    }

    function pintarSinReglaVentana() {
        $('pclaveSrvElegidas').innerHTML = srv.elegidas.length
            ? srv.elegidas.map((w, i) => `<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 fw-normal me-1">${esc(w)} <i class="bi bi-x" role="button" data-srv-quitar="${i}" title="Quitar"></i></span>`).join('')
            : 'ninguna';
        $('pclaveSrvCrear').disabled = !srv.elegidas.length;
        if (!srv.res) return;
        $('pclaveSrvLista').innerHTML = htmlSinRegla(srv.res, srv.items, {
            conEstado: false, conExcluir: false, marcadas: new Set(srv.elegidas.map(norm)), excluidas: new Set(),
        });
    }

    function clicSinReglaVentana(e) {
        const w = e.target.closest('[data-sr-w]');
        const fr = e.target.closest('[data-sr-frase]');
        if (e.target.closest('[data-sr-mas]')) return cargarSinReglaVentana(true);
        let p = w ? w.getAttribute('data-sr-w') : (fr ? fraseDe((srv.items[parseInt(fr.getAttribute('data-sr-frase'), 10)] || {}).item) : '');
        if (!p) return;
        const i = srv.elegidas.findIndex(q => norm(q) === norm(p));
        if (i >= 0) srv.elegidas.splice(i, 1); else if (srv.elegidas.length < 100) srv.elegidas.push(p);
        pintarSinReglaVentana();
    }

    // ── Sugerencias (fase 2) ────────────────────────────────────────────────────────────────
    let sug = null;          // última respuesta del servidor
    let uiSug = null;
    let pedidoSug = 0;

    const numero = (n) => Number(n || 0).toLocaleString('es');
    const capital = (w) => w.charAt(0).toUpperCase() + w.slice(1);

    // ── ¿A qué proveedores se aplica? ──────────────────────────────────────────────────────
    // Ventana con los proveedores de una regla guardada (proveedoresReglaPalabraClaveAjax): líneas
    // que coinciden y en cuántas se aplica; si no, por qué (cuentas propias, ítem exacto, otra regla).
    let uiProv = null;
    let datosProv = null;

    const estadoProv = (r) => r.aplica === r.lineas ? 'aplica' : (r.aplica > 0 ? 'parcial' : 'no');

    function motivosProv(r) {
        const m = [];
        if (r.propio) m.push(`${r.propio} línea(s): el proveedor tiene cuentas propias`);
        if (r.item) m.push(`${r.item} línea(s): el ítem tiene cuenta propia (ítem exacto)`);
        if (r.otra) m.push(`${r.otra} línea(s): las gana ${(r.otras || []).map(n => `«${n}»`).join(', ') || 'otra regla'}`);
        return m;
    }

    function pintarProveedores() {
        const cont = $('pclaveProvRes');
        if (!datosProv) return;
        const q = $('pclaveProvBuscar').value.trim().toLowerCase();
        const filtro = $('pclaveProvFiltro').value;
        const filas = datosProv.proveedores.filter(r =>
            (!q || `${r.proveedor} ${r.identificacion}`.toLowerCase().includes(q)) && (!filtro || estadoProv(r) === filtro));
        $('pclaveProvCuenta').textContent = `${filas.length} de ${datosProv.proveedores.length} proveedor(es)`;
        if (!filas.length) {
            cont.innerHTML = '<div class="text-muted">Ningún proveedor cumple el filtro.</div>';
            return;
        }
        const badge = {
            aplica: '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Se aplica</span>',
            parcial: '<span class="badge bg-warning bg-opacity-10 text-warning-emphasis border border-warning border-opacity-25">En parte</span>',
            no: '<span class="badge bg-secondary bg-opacity-10 text-secondary border">No se aplica</span>',
        };
        cont.innerHTML = `
            <div class="border rounded" style="max-height:52vh; overflow:auto;">
                <table class="table table-sm table-hover mb-0 align-middle" data-sin-marca-anulado>
                    <thead class="table-light" style="position:sticky; top:0; z-index:1;"><tr>
                        <th>Proveedor</th><th class="text-end">Líneas</th><th class="text-end">Ítems</th>
                        <th class="text-end" title="Líneas en las que la regla pone sus cuentas">Se aplica</th><th>Estado</th><th>Por qué no / ítems</th>
                    </tr></thead>
                    <tbody>${filas.map(r => {
                        const motivos = motivosProv(r);
                        return `<tr>
                            <td><div class="fw-semibold">${esc(r.proveedor || '(sin proveedor)')}</div><div class="text-muted" style="font-size:.72rem;">${esc(r.identificacion)}</div></td>
                            <td class="text-end">${r.lineas}</td>
                            <td class="text-end">${r.items}</td>
                            <td class="text-end fw-bold">${r.aplica}</td>
                            <td>${badge[estadoProv(r)]}</td>
                            <td style="font-size:.75rem;">${motivos.length ? `<div class="text-warning-emphasis">${motivos.map(esc).join('<br>')}</div>` : ''}
                                <div class="text-muted text-truncate" style="max-width:360px;" title="${esc((r.ejemplos || []).join(' · '))}">${esc((r.ejemplos || []).join(' · '))}</div></td>
                        </tr>`;
                    }).join('')}</tbody>
                </table>
            </div>`;
    }

    // ── Aplicar a compras ya contabilizadas ────────────────────────────────────────────────
    // Dentro de la misma ventana: vista previa (vistaPreviaAplicarPalabraClaveAjax) con la cuenta de
    // antes y después de cada asiento, casillas para elegir, y «Rehacer» (aplicarPalabraClaveAjax).
    // Ver AplicarReglaPalabraClaveService.
    let idReglaProv = 0;
    let aplicando = false;
    let anioApl = '';

    const dinero = (v) => Number(v || 0).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function mostrarVistaProv(proveedores) {
        $('pclaveProvVista').classList.toggle('d-none', !proveedores);
        $('pclaveAplVista').classList.toggle('d-none', proveedores);
        $('pclaveAplAbrir').classList.toggle('d-none', !proveedores);
        $('pclaveAplVolver').classList.toggle('d-none', proveedores);
        $('pclaveAplConfirmar').classList.toggle('d-none', proveedores);
    }

    function actualizarBotonAplicar() {
        const n = $('pclaveAplVista').querySelectorAll('[data-apl-doc]:checked').length;
        const btn = $('pclaveAplConfirmar');
        btn.disabled = aplicando || n === 0;
        btn.innerHTML = `<i class="bi bi-arrow-repeat me-1"></i>Rehacer ${n} asiento(s)`;
    }

    function textoCambio(c) {
        const partes = [];
        if (Math.abs(c.antes_debe - c.despues_debe) >= 0.005) partes.push(`Debe ${dinero(c.antes_debe)} → <b>${dinero(c.despues_debe)}</b>`);
        if (Math.abs(c.antes_haber - c.despues_haber) >= 0.005) partes.push(`Haber ${dinero(c.antes_haber)} → <b>${dinero(c.despues_haber)}</b>`);
        return `<div class="text-nowrap"><span class="text-truncate d-inline-block align-bottom" style="max-width:260px;" title="${esc(c.cuenta)}">${esc(c.cuenta)}</span>: ${partes.join(' · ')}</div>`;
    }

    const tipoDoc = (o) => o === 'compra' ? 'Compra' : 'Liquidación';

    function pintarAplicar(p) {
        const t = p.totales;
        const docs = (lista, extra) => lista.map(d => `
            <tr><td class="text-nowrap">${tipoDoc(d.origen)} <b>${esc(d.numero)}</b><div class="text-muted" style="font-size:.72rem;">${esc(d.fecha)}${d.asiento ? ` · asiento ${esc(d.asiento)}` : ''}</div></td>
                <td>${esc(d.proveedor)}</td><td class="text-warning-emphasis">${esc(d[extra])}</td></tr>`).join('');
        let html = `
            ${p.regla.activa ? '' : '<div class="alert alert-warning py-2 px-2 mb-2"><i class="bi bi-pause-circle me-1"></i>La regla está <b>apagada</b>: rehacer los asientos ahora no la usa.</div>'}
            <div class="mb-2">Compras y liquidaciones <b>ya contabilizadas</b> con alguna línea que toma la regla${p.anio ? ` en <b>${p.anio}</b>` : ''}: <b>${t.documentos}</b>.
                Cambian <b>${t.cambian}</b>${t.sin_cambio ? `, ya están bien <b>${t.sin_cambio}</b>` : ''}${t.excluidos ? `, se dejan <b>${t.excluidos}</b>` : ''}${t.errores ? `, no se pueden rehacer <b>${t.errores}</b>` : ''}.</div>
            <div class="alert alert-info py-2 px-2 mb-2"><i class="bi bi-info-circle me-1"></i>
                Cada asiento se rehace <b>completo</b> con la configuración contable de hoy, igual que al volver a guardar la compra.
                Si desde que se contabilizó cambió otra cuenta (por pagar, IVA…), también cambia: revise la lista. Desmarque lo que no quiera rehacer.</div>`;
        if (p.cambian.length) {
            html += `
            <div class="border rounded mb-2" style="max-height:46vh; overflow:auto;">
                <table class="table table-sm mb-0 align-middle" data-sin-marca-anulado>
                    <thead class="table-light" style="position:sticky; top:0; z-index:1;"><tr>
                        <th style="width:26px;"><input type="checkbox" class="form-check-input m-0" data-apl-todos checked title="Marcar o desmarcar todos"></th>
                        <th>Documento</th><th>Proveedor</th><th>Qué cambia en el asiento (antes → después)</th></tr></thead>
                    <tbody>${p.cambian.map(d => `
                        <tr><td><input type="checkbox" class="form-check-input m-0" data-apl-doc value="${esc(d.clave)}" checked></td>
                            <td class="text-nowrap">${tipoDoc(d.origen)} <b>${esc(d.numero)}</b><div class="text-muted" style="font-size:.72rem;">${esc(d.fecha)}${d.asiento ? ` · asiento ${esc(d.asiento)}` : ''}</div></td>
                            <td>${esc(d.proveedor)}</td>
                            <td style="font-size:.75rem;">${d.cambios.map(textoCambio).join('')}</td></tr>`).join('')}
                    </tbody>
                </table>
            </div>`;
        } else {
            html += '<div class="text-success mb-2"><i class="bi bi-check-circle me-1"></i>No hay asientos que cambiar: los ya contabilizados coinciden con la configuración de hoy.</div>';
        }
        if (p.excluidos.length) {
            html += `<details class="mb-2"><summary class="text-secondary">Se dejan como están (${p.excluidos.length})</summary>
                <table class="table table-sm mb-0 mt-1" data-sin-marca-anulado><tbody>${docs(p.excluidos, 'motivo')}</tbody></table></details>`;
        }
        if (p.errores.length) {
            html += `<details class="mb-2"><summary class="text-danger">No se pueden rehacer (${p.errores.length})</summary>
                <table class="table table-sm mb-0 mt-1" data-sin-marca-anulado><tbody>${docs(p.errores, 'error')}</tbody></table></details>`;
        }
        $('pclaveAplVista').innerHTML = html;
        actualizarBotonAplicar();
    }

    async function abrirAplicar() {
        if (!idReglaProv) return;
        mostrarVistaProv(false);
        anioApl = ($('dim_anio_palabra_clave') || {}).value || '';
        $('pclaveAplVista').innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Armando los asientos con la configuración de hoy…';
        $('pclaveAplConfirmar').disabled = true;
        try {
            const res = await postJson('vistaPreviaAplicarPalabraClaveAjax', { id: idReglaProv, anio: anioApl });
            if (!res.ok) {
                $('pclaveAplVista').innerHTML = `<div class="text-danger">${esc(res.error)}</div>`;
                return;
            }
            pintarAplicar(res.data);
        } catch (e) {
            console.error(e);
            $('pclaveAplVista').innerHTML = '<div class="text-danger">Error de conexión.</div>';
        }
    }

    async function confirmarAplicar() {
        if (aplicando) return;
        const claves = [...$('pclaveAplVista').querySelectorAll('[data-apl-doc]:checked')].map(c => c.value);
        if (!claves.length) return;
        aplicando = true;
        actualizarBotonAplicar();
        try {
            if (window.Swal) {
                const conf = await Swal.fire({
                    title: `¿Rehacer ${claves.length} asiento(s)?`,
                    html: 'Se rehacen con la configuración contable de hoy, tal como muestra la lista. Queda registrado en el historial del sistema.',
                    icon: 'warning', showCancelButton: true, confirmButtonText: 'Rehacer', cancelButtonText: 'Cancelar',
                });
                if (!conf.isConfirmed) return;
            } else if (!confirm(`¿Rehacer ${claves.length} asiento(s)?`)) {
                return;
            }
            const res = await postJson('aplicarPalabraClaveAjax', { id: idReglaProv, anio: anioApl, claves });
            if (!res.ok) return errorMsg(res.error);
            const r = res.data;
            let msg = `Se rehicieron ${r.rehechos} asiento(s).`;
            if (r.sin_cambio) msg += ` ${r.sin_cambio} ya estaban bien.`;
            if (r.dejados) msg += ` ${r.dejados} se dejaron (cambiaron entre medio: corregidos a mano o período cerrado).`;
            if (r.fallidos.length) {
                const lista = r.fallidos.map(f => `<li><b>${esc(f.numero)}</b>: ${esc(f.error)}</li>`).join('');
                if (window.Swal) await Swal.fire({ icon: 'warning', title: 'Terminado con avisos', html: `${esc(msg)}<ul class="text-start small mt-2">${lista}</ul>` });
                else alert(msg);
            } else if (window.Swal) {
                await Swal.fire({ icon: 'success', title: 'Listo', text: msg });
            } else {
                alert(msg);
            }
            abrirAplicar();   // se vuelve a calcular: lo rehecho ya no aparece
        } catch (e) {
            console.error(e);
            errorMsg('Error de conexión.');
        } finally {
            aplicando = false;
            actualizarBotonAplicar();
        }
    }
    window.PCLAVE_verProveedores = async function (id) {
        if (!uiProv) {
            const el = $('modalPalabraClaveProveedores');
            uiProv = { modal: bootstrap.Modal.getOrCreateInstance(el) };
            // Encima de la ventana de editar la regla: el CSS global fija todos los modales en 5060
            // con !important, así que el de arriba sube con un inline important (y su fondo a 5075).
            el.addEventListener('show.bs.modal', () => {
                if (!window.CMG_modalSobreOtro || !CMG_modalSobreOtro(el)) return;
                el.style.setProperty('z-index', '5080', 'important');
                setTimeout(() => {
                    const fondos = document.querySelectorAll('.modal-backdrop');
                    if (fondos.length > 1) fondos[fondos.length - 1].style.setProperty('z-index', '5075', 'important');
                }, 0);
            });
            el.addEventListener('hidden.bs.modal', () => {
                el.style.removeProperty('z-index');
                // Bootstrap quita modal-open al cerrar: si queda la de editar abierta, se repone.
                if (document.querySelector('.modal.show')) document.body.classList.add('modal-open');
            });
            $('pclaveProvBuscar').addEventListener('input', pintarProveedores);
            $('pclaveProvFiltro').addEventListener('change', pintarProveedores);
            $('pclaveAplAbrir').addEventListener('click', abrirAplicar);
            $('pclaveAplVolver').addEventListener('click', () => mostrarVistaProv(true));
            $('pclaveAplConfirmar').addEventListener('click', confirmarAplicar);
            $('pclaveAplVista').addEventListener('change', (e) => {
                if (e.target.matches('[data-apl-todos]')) {
                    $('pclaveAplVista').querySelectorAll('[data-apl-doc]').forEach(c => { c.checked = e.target.checked; });
                }
                actualizarBotonAplicar();
            });
        }
        datosProv = null;
        idReglaProv = id;
        mostrarVistaProv(true);
        $('pclaveProvBuscar').value = '';
        $('pclaveProvFiltro').value = '';
        $('pclaveProvTitulo').textContent = 'Proveedores de la regla';
        $('pclaveProvResumen').innerHTML = '';
        $('pclaveProvCuenta').textContent = '';
        $('pclaveProvRes').innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Revisando las compras…';
        uiProv.modal.show();
        const anio = ($('dim_anio_palabra_clave') || {}).value || '';
        try {
            const res = await (await fetch(`${API}/proveedoresReglaPalabraClaveAjax?id=${encodeURIComponent(id)}&anio=${encodeURIComponent(anio)}`)).json();
            if (!res.ok) { $('pclaveProvRes').innerHTML = `<span class="text-danger">${esc(res.error)}</span>`; return; }
            datosProv = res.data;
            const t = datosProv.totales, rg = datosProv.regla;
            $('pclaveProvTitulo').textContent = `Proveedores de la regla «${rg.nombre}»`;
            $('pclaveProvResumen').innerHTML = `
                ${rg.activa ? '' : '<div class="text-danger mb-1"><i class="bi bi-pause-circle me-1"></i>La regla está <b>apagada</b>: hoy no se aplica a ninguno. Se muestra lo que haría al encenderla.</div>'}
                ${rg.proveedor ? `<div class="mb-1"><i class="bi bi-truck me-1"></i>Regla solo para <b>${esc(rg.proveedor)}</b>.</div>` : ''}
                <b>${t.proveedores}</b> proveedor(es) con <b>${t.lineas}</b> línea(s) que coinciden${datosProv.anio ? ` en ${datosProv.anio}` : ''}.
                Se aplica en <b>${t.aplica}</b> línea(s) de <b>${t.con_aplica}</b> proveedor(es)${t.sin_aplica ? `; en <b>${t.sin_aplica}</b> no se aplica en ninguna línea` : ''}.
                <span class="text-muted">Vale para lo que se contabilice desde ahora; los asientos ya generados no cambian.</span>`;
            pintarProveedores();
        } catch (e) {
            console.error(e);
            $('pclaveProvRes').innerHTML = '<span class="text-danger">Error de conexión.</span>';
        }
    };
    /** Desde la ventana de editar: la lista de la regla tal como está guardada. */
    function verProveedoresDesdeEditar() {
        const id = parseInt($('pclaveId').value, 10) || 0;
        if (id) window.PCLAVE_verProveedores(id);
    }

    window.PCLAVE_abrirSugerencias = function () {
        if (!uiSug) {
            uiSug = { modal: bootstrap.Modal.getOrCreateInstance($('modalPalabraClaveSugerencias')) };
            $('pclaveSugBuscar').addEventListener('input', pintarSugerencias);
            $('pclaveSugRes').addEventListener('click', clicSugerencia);
            $('pclaveSugMostrarOcultas').addEventListener('click', async () => {
                const res = await postJson('ocultarSugerenciaPalabraClaveAjax', { palabra: '' });
                if (!res.ok) return errorMsg(res.error);
                cargarSugerencias();
            });
        }
        $('pclaveSugBuscar').value = '';
        uiSug.modal.show();
        cargarSugerencias();
    };

    async function cargarSugerencias() {
        const anio = ($('dim_anio_palabra_clave') || {}).value || '';
        $('pclaveSugAnio').textContent = anio ? `Compras de ${anio}` : 'Compras de todos los años';
        $('pclaveSugRes').innerHTML = '<div class="text-muted"><span class="spinner-border spinner-border-sm me-1"></span>Revisando sus compras…</div>';
        const n = ++pedidoSug;
        try {
            const res = await postJson('sugerenciasPalabraClaveAjax', { anio });
            if (n !== pedidoSug) return;
            if (!res.ok) { $('pclaveSugRes').innerHTML = `<span class="text-danger">${esc(res.error)}</span>`; return; }
            sug = res.data;
            const btn = $('pclaveSugMostrarOcultas');
            btn.classList.toggle('d-none', !sug.ocultas);
            btn.textContent = `Volver a mostrar ${sug.ocultas} oculta(s)`;
            pintarSugerencias();
        } catch (e) { console.error(e); $('pclaveSugRes').innerHTML = '<span class="text-danger">Error de conexión.</span>'; }
    }

    const chipPalabra = (p) => `<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 fw-normal me-1 mb-1"
        title="${numero(p.items)} ítems · ${numero(p.proveedores)} proveedores · ${numero(p.lineas)} líneas">${esc(p.palabra)} <span class="text-muted">${numero(p.items)}</span></span>`;

    function pintarSugerencias() {
        if (!sug) return;
        const q = $('pclaveSugBuscar').value.trim().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
        const pasa = (w) => !q || w.includes(q);
        let html = '';

        const grupos = sug.con_cuenta.map((g, i) => ({ ...g, i, palabras: g.palabras.filter(p => pasa(p.palabra)) })).filter(g => g.palabras.length);
        if (grupos.length) {
            html += `<div class="fw-bold mb-1"><i class="bi bi-check2-circle text-success me-1"></i>Con cuenta probable</div>`;
            html += grupos.map(g => `
                <div class="border rounded-2 p-2 mb-2">
                    <div class="d-flex align-items-start gap-2">
                        <div class="flex-grow-1">
                            <div><b>${esc(g.nombre)}</b> <i class="bi bi-arrow-right mx-1 text-muted"></i><span class="text-success">${esc(g.cuenta)}</span></div>
                            <div class="mt-1">${g.palabras.map(chipPalabra).join('')}</div>
                            <div class="text-muted" style="font-size:.72rem;">El ${g.pct} % de las líneas con esas palabras ya se contabilizó en esa cuenta (ítems configurados, cuentas propias de proveedores o asientos anteriores).</div>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm text-nowrap" data-sug-grupo="${g.i}"><i class="bi bi-plus-lg me-1"></i>Crear regla</button>
                    </div>
                </div>`).join('');
        }

        const frec = sug.frecuentes.filter(p => pasa(p.palabra));
        if (frec.length) {
            html += `<div class="fw-bold mb-1 mt-2"><i class="bi bi-fonts text-primary me-1"></i>Palabras frecuentes sin regla</div>
                <table class="table table-sm table-bordered align-middle mb-0" style="font-size:.78rem;" data-sin-marca-anulado>
                    <thead class="table-light"><tr><th>Palabra</th><th class="text-end">Ítems</th><th class="text-end">Proveedores</th><th class="text-end">Líneas</th><th>Ejemplos</th><th style="width:150px;"></th></tr></thead>
                    <tbody>${frec.map(p => `
                        <tr><td class="fw-semibold">${esc(p.palabra)}</td>
                            <td class="text-end">${numero(p.items)}</td><td class="text-end">${numero(p.proveedores)}</td><td class="text-end">${numero(p.lineas)}</td>
                            <td class="text-muted text-truncate" style="max-width:300px;" title="${esc(p.ejemplos.join(' · '))}">${esc(p.ejemplos.join(' · '))}</td>
                            <td class="text-nowrap p-1">
                                <button type="button" class="btn btn-outline-primary btn-sm py-0" data-sug-palabra="${esc(p.palabra)}"><i class="bi bi-plus-lg"></i> Crear regla</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm py-0" data-sug-ocultar="${esc(p.palabra)}" title="No volver a sugerir esta palabra"><i class="bi bi-eye-slash"></i></button>
                            </td></tr>`).join('')}
                    </tbody>
                </table>`;
        }
        $('pclaveSugRes').innerHTML = html || `<div class="text-muted">${q ? 'Ninguna sugerencia con ese filtro.' : 'No hay palabras que se repitan en líneas sin regla: sus compras ya están cubiertas.'}</div>`;
    }

    async function clicSugerencia(e) {
        const bg = e.target.closest('[data-sug-grupo]');
        const bp = e.target.closest('[data-sug-palabra]');
        const bo = e.target.closest('[data-sug-ocultar]');
        if (bg) {
            const g = sug.con_cuenta[parseInt(bg.getAttribute('data-sug-grupo'), 10)];
            uiSug.modal.hide();
            PCLAVE_abrir(0, { nombre: g.nombre, palabras: g.palabras.map(p => p.palabra), id_cuenta: g.id_cuenta, cuenta: g.cuenta });
        } else if (bp) {
            const w = bp.getAttribute('data-sug-palabra');
            uiSug.modal.hide();
            PCLAVE_abrir(0, { nombre: capital(w), palabras: [w] });
        } else if (bo) {
            const w = bo.getAttribute('data-sug-ocultar');
            bo.disabled = true;
            try {
                const res = await postJson('ocultarSugerenciaPalabraClaveAjax', { palabra: w });
                if (!res.ok) { bo.disabled = false; return errorMsg(res.error); }
                sug.frecuentes = sug.frecuentes.filter(p => p.palabra !== w);
                sug.ocultas++;
                const btn = $('pclaveSugMostrarOcultas');
                btn.classList.remove('d-none');
                btn.textContent = `Volver a mostrar ${sug.ocultas} oculta(s)`;
                pintarSugerencias();
            } catch (err) { console.error(err); bo.disabled = false; errorMsg('Error de conexión.'); }
        }
    }
    // ── Probar texto ────────────────────────────────────────────────────────────────────────
    let uiProbar = null;
    window.PCLAVE_abrirProbar = function () {
        if (!uiProbar) {
            uiProbar = {
                modal: bootstrap.Modal.getOrCreateInstance($('modalPalabraClaveProbar')),
                proveedor: buscador('pclaveProbarProv', 'pclaveProbarIdProv', buscarProveedor, pintarProveedor, null),
            };
            $('pclaveProbarBtn').addEventListener('click', probar);
            $('pclaveProbarTexto').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); probar(); } });
        }
        $('pclaveProbarRes').innerHTML = '';
        uiProbar.modal.show();
        setTimeout(() => $('pclaveProbarTexto').focus(), 300);
    };

    async function probar() {
        const texto = $('pclaveProbarTexto').value.trim();
        const cont = $('pclaveProbarRes');
        if (!texto) { cont.innerHTML = '<span class="text-danger">Escriba una descripción.</span>'; return; }
        cont.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        try {
            const res = await postJson('probarPalabraClaveAjax', { texto, id_proveedor: uiProbar.proveedor.id() || '' });
            if (!res.ok) { cont.innerHTML = `<span class="text-danger">${esc(res.error)}</span>`; return; }
            const r = res.data;
            const reglas = [];
            if (r.regla_proveedor) reglas.push(`Regla del proveedor: <b>«${esc(r.regla_proveedor.nombre)}»</b> (palabra «${esc(r.regla_proveedor.palabra)}»)`);
            if (r.regla_general) reglas.push(`Regla general: <b>«${esc(r.regla_general.nombre)}»</b> (palabra «${esc(r.regla_general.palabra)}»)${r.regla_general_ignorada
                ? ' <span class="text-muted">— no se usa: ' + (r.proveedor_propio ? 'el proveedor tiene cuentas propias' : 'gana la regla del proveedor') + '</span>' : ''}`);
            if (!reglas.length) reglas.push('<span class="text-muted">Ninguna regla por palabra clave coincide con este texto.</span>');
            cont.innerHTML = `
                <div class="mb-2">${reglas.join('<br>')}</div>
                <table class="table table-sm small mb-0" data-sin-marca-anulado>
                    <thead class="table-light"><tr><th>Concepto</th><th>Cuenta</th><th>Por qué</th></tr></thead>
                    <tbody>${r.conceptos.map(c => `
                        <tr><td>${esc(c.concepto)}</td>
                            <td>${c.cuenta ? esc(c.cuenta) : '<span class="text-danger">Sin cuenta</span>'}</td>
                            <td class="text-muted">${esc(c.origen)}</td></tr>`).join('')}
                    </tbody>
                </table>
                <div class="text-muted mt-1" style="font-size:.72rem;">Un texto suelto no tiene producto: no se consideran categoría ni marca. El IVA por tarifa sigue el mismo orden.</div>`;
        } catch (e) { console.error(e); cont.innerHTML = '<span class="text-danger">Error de conexión.</span>'; }
    }
})();
