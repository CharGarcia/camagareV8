/**
 * Red Contable — expediente de una tarea (fase 2, pasos 3 a 6): consulta de solo lectura; en
 * Cuentas para asientos, las propuestas de cuenta, y en Revisión contable, los hallazgos y las
 * observaciones con la conclusión (escribir, entregar y, el revisor, decidir).
 * Página: app/views/red_contadores/expediente.php · Datos: /red-contadores/expediente-datos
 * (el servidor valida el acceso y acota todo al periodo de la tarea en cada llamada).
 */
(function () {
    'use strict';

    const CFG = window.EXP_CFG;
    const $ = (id) => document.getElementById(id);
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const fmt = (n) => Number(n || 0).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const num = (n, vacioSiCero = false) => (vacioSiCero && Math.abs(Number(n || 0)) < 0.005) ? '' : fmt(n);
    const cargando = '<div class="text-muted small py-4 text-center"><span class="spinner-border spinner-border-sm me-2"></span>Cargando…</div>';
    const aviso = (msg) => `<div class="alert alert-warning small mb-0">${esc(msg)}</div>`;
    const cargadas = {};
    let modalAsiento = null;

    async function pedir(vista, extra = {}) {
        const qs = new URLSearchParams({ id: CFG.id, vista, ...extra });
        const r = await fetch(`${CFG.url}?${qs.toString()}`, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
        let json = null;
        try { json = await r.json(); } catch (e) { /* respuesta no JSON */ }
        if (!json) throw new Error('No se pudo cargar la información.');
        if (!json.ok) throw new Error(json.mensaje || 'No se pudo cargar la información.');
        return json.datos;
    }

    async function pintarEn(cont, vista, extra, pintor) {
        cont.innerHTML = cargando;
        try {
            cont.innerHTML = pintor(await pedir(vista, extra));
        } catch (e) {
            cont.innerHTML = aviso(e.message);
        }
    }

    // ─── Resumen ───────────────────────────────────────────────────────────────

    function kpi(valor, etiqueta, clase = '') {
        return `<div class="exp-kpi"><div class="v ${clase}">${valor}</div><div class="l">${esc(etiqueta)}</div></div>`;
    }

    function pintarResumen(d) {
        let h = '<div class="d-flex flex-wrap gap-2 mb-3">';
        h += kpi(d.asientos, 'Asientos contabilizados');
        h += kpi(d.descuadrados, 'Asientos descuadrados', d.descuadrados ? 'text-danger' : 'text-success');
        h += kpi(fmt(d.total_debe), 'Total Debe');
        h += kpi(fmt(d.total_haber), 'Total Haber');
        if (d.otros) h += kpi(d.otros, 'Asientos sin contabilizar');
        if (d.sin_lineas) h += kpi(d.sin_lineas, 'Asientos sin líneas', 'text-danger');
        h += '</div>';
        h += d.cuadrado
            ? '<div class="small text-success mb-3"><i class="bi bi-check-circle me-1"></i>El periodo cuadra: el Debe es igual al Haber.</div>'
            : '<div class="small text-danger mb-3"><i class="bi bi-exclamation-triangle me-1"></i>El periodo no cuadra: el Debe y el Haber no son iguales.</div>';
        if (d.por_origen.length) {
            h += '<h6 class="fw-bold small mb-2">Asientos por origen</h6><div class="exp-scroll"><table class="table table-sm table-bordered exp-tabla mb-0" style="max-width:420px"><thead><tr><th>Origen</th><th class="num">Asientos</th></tr></thead><tbody>';
            h += d.por_origen.map(o => `<tr><td>${esc(o.origen)}</td><td class="num">${o.asientos}</td></tr>`).join('');
            h += '</tbody></table></div>';
        } else {
            h += '<div class="text-muted small">No hay asientos contabilizados en el periodo.</div>';
        }
        return h;
    }

    // ─── Balance ───────────────────────────────────────────────────────────────

    function pintarBalance(d) {
        if (!d.cuentas.length) return '<div class="text-muted small">No hay movimientos en el periodo.</div>';
        const conMayor = CFG.pestanas.includes('mayores');
        let h = '<div class="exp-scroll"><table class="table table-sm table-hover exp-tabla mb-0"><thead><tr>'
            + '<th>Código</th><th>Cuenta</th><th class="num">Debe</th><th class="num">Haber</th><th class="num">Saldo deudor</th><th class="num">Saldo acreedor</th>' + (CFG.observar ? '<th></th>' : '') + '</tr></thead><tbody>';
        h += d.cuentas.map(c => {
            const nombre = (conMayor && c.nivel === 5)
                ? `<span class="exp-link" data-mayor="${c.id_cuenta}">${esc(c.nombre)}</span>` : esc(c.nombre);
            return `<tr class="exp-nivel-${c.nivel}"><td>${esc(c.codigo)}</td><td style="padding-left:${(c.nivel - 1) * 12 + 6}px">${nombre}</td>`
                + `<td class="num">${num(c.debe, true)}</td><td class="num">${num(c.haber, true)}</td>`
                + `<td class="num">${num(c.saldo_deudor, true)}</td><td class="num">${num(c.saldo_acreedor, true)}</td>`
                + (CFG.observar ? `<td>${botonObservar('cuenta', c.id_cuenta, `Cuenta ${c.codigo} - ${c.nombre}`)}</td>` : '') + '</tr>';
        }).join('');
        const t = d.totales;
        h += `</tbody><tfoot><tr class="fw-bold"><td colspan="2">TOTAL</td><td class="num">${fmt(t.debe)}</td><td class="num">${fmt(t.haber)}</td>`
            + `<td class="num">${fmt(t.saldo_deudor)}</td><td class="num">${fmt(t.saldo_acreedor)}</td>${CFG.observar ? '<td></td>' : ''}</tr></tfoot></table></div>`;
        if (!d.cuadrado) h += '<div class="small text-danger mt-2"><i class="bi bi-exclamation-triangle me-1"></i>El balance no cuadra.</div>';
        return h;
    }

    // ─── Mayores ───────────────────────────────────────────────────────────────

    async function cargarCuentas() {
        const sel = $('exp-cuenta');
        try {
            const cuentas = await pedir('cuentas');
            sel.innerHTML = '<option value="">Elige una cuenta…</option>' + cuentas.map(c =>
                `<option value="${c.id_cuenta}">${esc(c.codigo)} — ${esc(c.nombre)}</option>`).join('');
            if (!cuentas.length) {
                sel.innerHTML = '<option value="">No hay cuentas con movimiento en el periodo</option>';
            }
        } catch (e) {
            sel.innerHTML = '<option value="">No se pudieron cargar las cuentas</option>';
            $('exp-mayor').innerHTML = aviso(e.message);
        }
    }

    function pintarMayor(d) {
        let h = `<div class="small mb-2"><strong>${esc(d.cuenta.codigo)} — ${esc(d.cuenta.nombre)}</strong></div>`;
        h += '<div class="exp-scroll"><table class="table table-sm table-hover exp-tabla mb-0"><thead><tr>'
            + '<th>Fecha</th><th>Comprobante</th><th>Documento</th><th>Tercero</th><th>Concepto</th>'
            + '<th class="num">Debe</th><th class="num">Haber</th><th class="num">Saldo</th></tr></thead><tbody>';
        h += `<tr class="table-light"><td colspan="7"><em>Saldo inicial</em></td><td class="num">${fmt(d.saldo_inicial)}</td></tr>`;
        h += d.movimientos.map(m => {
            const comp = m.id_asiento ? `<span class="exp-link" data-asiento="${m.id_asiento}">${esc(m.comprobante)}</span>` : esc(m.comprobante);
            return `<tr${m.apertura ? ' class="table-light"' : ''}><td>${esc(m.fecha)}</td><td>${comp}</td><td>${esc(m.documento)}</td>`
                + `<td>${esc(m.tercero)}</td><td>${esc(m.concepto)}</td>`
                + `<td class="num">${num(m.debe, true)}</td><td class="num">${num(m.haber, true)}</td><td class="num">${fmt(m.saldo)}</td></tr>`;
        }).join('');
        if (!d.movimientos.length) h += '<tr><td colspan="8" class="text-muted text-center">Sin movimientos en el periodo.</td></tr>';
        h += `</tbody><tfoot><tr class="fw-bold"><td colspan="5">TOTAL DEL PERIODO</td><td class="num">${fmt(d.total_debe)}</td>`
            + `<td class="num">${fmt(d.total_haber)}</td><td class="num">${fmt(d.saldo_final)}</td></tr></tfoot></table></div>`;
        return h;
    }

    function abrirMayor(idCuenta) {
        if (!CFG.pestanas.includes('mayores')) return;
        mostrarPestana('mayores');
        const sel = $('exp-cuenta');
        const elegir = () => { sel.value = String(idCuenta); verMayor(); };
        // Si el selector todavía está cargando, espera a que termine.
        if (sel.options.length > 1) elegir(); else cargarCuentas().then(elegir);
    }

    function verMayor() {
        const id = $('exp-cuenta').value;
        if (!id) { $('exp-mayor').innerHTML = ''; return; }
        pintarEn($('exp-mayor'), 'mayor', { cuenta: id }, pintarMayor);
    }

    // ─── Asientos ──────────────────────────────────────────────────────────────

    function pintarAsientos(d) {
        if (!d.filas.length) return '<div class="text-muted small">No hay asientos que coincidan.</div>';
        let h = `<div class="small text-muted mb-2">${d.total} asiento(s)</div>`;
        h += '<div class="exp-scroll"><table class="table table-sm table-hover exp-tabla mb-2"><thead><tr>'
            + '<th>Fecha</th><th>Comprobante</th><th>Origen</th><th>Concepto</th><th>Estado</th>'
            + '<th class="num">Debe</th><th class="num">Haber</th><th></th></tr></thead><tbody>';
        h += d.filas.map(a => `<tr><td>${esc(a.fecha)}</td><td><span class="exp-link" data-asiento="${a.id}">${esc(a.comprobante)}</span></td>`
            + `<td>${esc(a.origen)}</td><td>${esc(a.concepto)}</td><td>${esc(a.estado)}</td>`
            + `<td class="num">${fmt(a.debe)}</td><td class="num">${fmt(a.haber)}</td>`
            + `<td>${a.cuadrado ? '' : '<span class="badge bg-danger bg-opacity-10 text-danger">Descuadrado</span>'}</td></tr>`).join('');
        h += '</tbody></table></div>';
        if (d.paginas > 1) {
            h += '<div class="d-flex gap-2 align-items-center small">';
            h += `<button class="btn btn-sm btn-outline-secondary" data-pagina="${d.pagina - 1}" ${d.pagina <= 1 ? 'disabled' : ''}><i class="bi bi-chevron-left"></i></button>`;
            h += `<span>Página ${d.pagina} de ${d.paginas}</span>`;
            h += `<button class="btn btn-sm btn-outline-secondary" data-pagina="${d.pagina + 1}" ${d.pagina >= d.paginas ? 'disabled' : ''}><i class="bi bi-chevron-right"></i></button>`;
            h += '</div>';
        }
        return h;
    }

    function verAsientos(pagina = 1) {
        pintarEn($('exp-asientos'), 'asientos', { q: $('exp-buscar').value, pagina }, pintarAsientos);
    }

    // ─── Asiento (modal) ───────────────────────────────────────────────────────

    function pintarAsiento(a) {
        const conMayor = CFG.pestanas.includes('mayores');
        let h = '<dl class="row small mb-2">'
            + `<dt class="col-sm-2">Fecha</dt><dd class="col-sm-4">${esc(a.fecha)}</dd>`
            + `<dt class="col-sm-2">Estado</dt><dd class="col-sm-4">${esc(a.estado)}</dd>`
            + `<dt class="col-sm-2">Origen</dt><dd class="col-sm-4">${esc(a.origen)}${a.documento ? ' · ' + esc(a.documento) : ''}</dd>`
            + `<dt class="col-sm-2">Concepto</dt><dd class="col-sm-4">${esc(a.concepto)}</dd>`;
        if (a.observaciones) h += `<dt class="col-sm-2">Observaciones</dt><dd class="col-sm-10">${esc(a.observaciones)}</dd>`;
        h += '</dl><div class="exp-scroll"><table class="table table-sm exp-tabla mb-0"><thead><tr>'
            + '<th>Cuenta</th><th>Tercero</th><th>Detalle</th><th>Centro / proyecto</th><th class="num">Debe</th><th class="num">Haber</th></tr></thead><tbody>';
        h += a.lineas.map(l => {
            const cuenta = (conMayor && l.id_cuenta) ? `<span class="exp-link" data-mayor="${l.id_cuenta}" data-bs-dismiss="modal">${esc(l.cuenta)}</span>` : esc(l.cuenta);
            return `<tr><td>${cuenta}</td><td>${esc(l.tercero)}</td><td>${esc(l.detalle)}</td><td>${esc(l.centro)}</td>`
                + `<td class="num">${num(l.debe, true)}</td><td class="num">${num(l.haber, true)}</td></tr>`;
        }).join('');
        h += `</tbody><tfoot><tr class="fw-bold"><td colspan="4">TOTAL</td><td class="num">${fmt(a.total_debe)}</td><td class="num">${fmt(a.total_haber)}</td></tr></tfoot></table></div>`;
        if (!a.cuadrado) h += '<div class="small text-danger mt-2"><i class="bi bi-exclamation-triangle me-1"></i>El asiento no cuadra.</div>';
        if (CFG.observar) {
            h += `<div class="mt-3"><button type="button" class="btn btn-sm btn-outline-primary" data-obs-ref="asiento" data-obs-id="${a.id}" `
               + `data-obs-sobre="${esc('Asiento ' + a.comprobante + ' del ' + a.fecha)}"><i class="bi bi-chat-square-text me-1"></i>Observar este asiento</button></div>`;
        }
        return h;
    }

    async function abrirAsiento(id) {
        $('exp-asiento-titulo').textContent = 'Asiento';
        $('exp-asiento-cuerpo').innerHTML = cargando;
        modalAsiento.show();
        try {
            const a = await pedir('asiento', { asiento: id });
            $('exp-asiento-titulo').textContent = `Asiento ${a.comprobante}`;
            $('exp-asiento-cuerpo').innerHTML = pintarAsiento(a);
        } catch (e) {
            $('exp-asiento-cuerpo').innerHTML = aviso(e.message);
        }
    }

    // ─── Sin asiento ───────────────────────────────────────────────────────────

    /** Documentos del periodo sin asiento y qué cuenta les falta (foto que toma el supervisor). */
    function pintarSinAsiento(d) {
        if (!d.disponible) {
            return '<div class="text-muted small">Todavía no hay diagnóstico de los documentos sin asiento de este periodo. '
                + 'Lo prepara el supervisor de CMG; si lo necesitas, pídeselo por los mensajes de la tarea.</div>';
        }
        const t = d.totales || {};
        let h = `<div class="small text-muted mb-2">Diagnóstico del ${esc(d.tomado)}. Se ensayó la generación de cada asiento sin grabar nada.</div>`;
        if (d.otro_periodo) h += aviso('El periodo de la tarea cambió después de este diagnóstico: pide al supervisor que lo vuelva a tomar.');
        if (t.truncado) h += '<div class="alert alert-info small py-2">Son muchos documentos: se ensayó solo una parte. Lo que se ve es una muestra.</div>';
        h += '<div class="d-flex flex-wrap gap-2 my-3">';
        h += kpi(t.pendientes || 0, 'Documentos sin asiento', t.pendientes ? 'text-danger' : 'text-success');
        h += kpi(t.generables || 0, 'Se generarían ya');
        h += kpi(t.huecos || 0, 'Cuentas por definir', t.huecos ? 'text-danger' : 'text-success');
        h += '</div>';
        if (!t.pendientes) return h + '<div class="small text-success"><i class="bi bi-check-circle me-1"></i>Todos los documentos del periodo tienen su asiento.</div>';

        if ((d.grupos || []).length) {
            h += '<h6 class="fw-bold small mb-1">Cuentas que faltan</h6>'
               + '<div class="small text-muted mb-2">Cada bloque es una cuenta que falta; las filas son dónde se puede poner '
               + '(en ese proveedor, cliente, producto, forma…). Usa siempre cuentas que la empresa ya tiene.</div>';
            d.grupos.forEach(g => {
                h += `<div class="border rounded-3 mb-2"><div class="px-2 py-1 bg-light fw-semibold small d-flex justify-content-between gap-2">`
                   + `<span>${esc(g.titulo)}</span><span class="text-muted fw-normal">${g.documentos} documento(s)</span></div>`;
                h += '<div class="exp-scroll"><table class="table table-sm exp-tabla mb-0"><thead><tr><th style="width:170px">Dónde</th><th>Nombre</th><th class="num" style="width:110px">Documentos</th>' + (CFG.proponer ? '<th style="width:110px"></th>' : '') + '</tr></thead><tbody>';
                h += g.filas.map(f => {
                    let nom = esc(f.nombre) + (f.inactiva ? ' <span class="badge bg-secondary bg-opacity-10 text-secondary">inactiva</span>' : '');
                    if (f.items && f.items.length) {
                        const mas = (f.items_total || 0) - f.items.length;
                        nom += `<div class="text-muted" style="font-size:.72rem">${f.items.map(esc).join(' · ')}${mas > 0 ? ` y ${mas} más` : ''}</div>`;
                    }
                    const clave = f.ref && f.ref.clave;
                    if (clave) filasPorClave[clave] = { f, g };
                    const btn = CFG.proponer ? `<td class="text-end">${clave ? `<button type="button" class="btn btn-sm btn-outline-primary py-0" data-prop-clave="${esc(clave)}"><i class="bi bi-lightbulb me-1"></i>Proponer</button>` : ''}</td>` : '';
                    return `<tr><td>${esc(f.nivel_txt)}</td><td>${nom}</td><td class="num">${f.documentos}</td>${btn}</tr>`;
                }).join('');
                if (g.mas) h += `<tr><td colspan="${CFG.proponer ? 4 : 3}" class="text-muted small">Y ${g.mas} más con la misma cuenta faltante.</td></tr>`;
                h += '</tbody></table></div></div>';
            });
        }

        h += '<h6 class="fw-bold small mt-3 mb-2">Por tipo de documento</h6>';
        (d.modulos || []).forEach(m => {
            h += `<div class="mb-2"><div class="small fw-semibold">${esc(m.nombre)} <span class="text-muted fw-normal">· ${m.pendientes} sin asiento`
               + `${m.generables ? `, ${m.generables} se generarían ya` : ''}${m.ensayados < m.pendientes ? ` (ensayados ${m.ensayados})` : ''}</span></div>`;
            m.problemas.forEach(p => {
                const docs = p.documentos.length ? `<div class="text-muted" style="font-size:.72rem">${p.documentos.map(esc).join(', ')}${p.total > p.documentos.length ? ` y ${p.total - p.documentos.length} más` : ''}</div>` : '';
                h += `<div class="small border-start border-3 ps-2 my-1"><span class="fw-semibold">${p.total}</span> — ${esc(p.motivo)}${docs}</div>`;
            });
            h += '</div>';
        });
        return h;
    }

    // ─── Propuestas de cuenta (Cuentas para asientos, paso 5) ─────────────────

    const filasPorClave = {};
    let modalProp = null;
    let guardandoProp = false;
    let tipoCuentaProp = '';

    async function enviarPropuesta(datos) {
        const fd = new FormData();
        Object.entries(datos).forEach(([k, v]) => fd.append(k, v ?? ''));
        const r = await fetch(CFG.urlPropuesta, { method: 'POST', body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
        let json = null;
        try { json = await r.json(); } catch (e) { /* respuesta no JSON */ }
        if (!json) throw new Error('No se pudo guardar. Intenta de nuevo.');
        if (!json.ok) throw new Error(json.mensaje || 'No se pudo guardar.');
        return json.mensaje || 'Listo.';
    }

    function avisoArriba(cont, msg, tipo) {
        const div = document.createElement('div');
        div.className = `alert alert-${tipo} small py-2 alert-dismissible`;
        div.innerHTML = `${esc(msg)}<button type="button" class="btn-close" data-bs-dismiss="alert"></button>`;
        cont.prepend(div);
    }

    function recargar(p) {
        cargadas[p] = false;
        if (!$('exp-panel-' + p).classList.contains('d-none')) { mostrarPestana(p); }
    }

    function cambiarModoProp() {
        const nueva = $('exp-prop-modo-nueva').checked;
        $('exp-prop-existe').classList.toggle('d-none', nueva);
        $('exp-prop-nueva').classList.toggle('d-none', !nueva);
    }

    function abrirPropuesta({ id = '', clave = '', titulo = '', donde = '', conGeneral = false, tipoCuenta = '', p = null }) {
        $('exp-prop-id').value = id;
        $('exp-prop-clave').value = clave;
        $('exp-prop-hueco').innerHTML = `<div class="fw-semibold">${esc(titulo)}</div><div class="text-muted">${esc(donde)}</div>`;
        $('exp-prop-wrap-nivel').classList.toggle('d-none', !conGeneral || !!id);
        $('exp-prop-nivel-fila').checked = true;
        $('exp-prop-nivel-fila-txt').textContent = 'Solo en ' + donde;
        tipoCuentaProp = tipoCuenta;
        $('exp-prop-wrap-tipo').classList.toggle('d-none', !tipoCuenta);
        $('exp-prop-solo-tipo').checked = true;
        $('exp-prop-solo-tipo-txt').textContent = `Solo cuentas de ${tipoCuenta}`;
        $('exp-prop-cuenta').value = p && p.id_cuenta ? p.id_cuenta : '';
        $('exp-prop-cuenta-txt').value = p && p.id_cuenta ? p.cuenta : '';
        $('exp-prop-madre').value = p && p.id_madre ? p.id_madre : '';
        $('exp-prop-madre-txt').value = p && p.id_madre ? p.madre : '';
        $('exp-prop-nombre').value = p ? p.nueva_nombre : '';
        $('exp-prop-codigo').value = p ? p.nueva_codigo : '';
        $('exp-prop-justificacion').value = p ? p.justificacion : '';
        $('exp-prop-modo-' + (p && p.es_nueva ? 'nueva' : 'existe')).checked = true;
        cambiarModoProp();
        modalProp.show();
    }

    /** Buscador con chip: al elegir fija el id; Backspace/Supr con una selección la borra entera. */
    function buscadorCuenta(txtId, hidId, listaId, vista, extra) {
        const txt = $(txtId), hid = $(hidId), lista = $(listaId);
        let timer = null;
        const cerrar = () => { lista.classList.add('d-none'); lista.innerHTML = ''; };
        txt.addEventListener('keydown', (ev) => {
            if ((ev.key === 'Backspace' || ev.key === 'Delete') && hid.value) {
                ev.preventDefault(); hid.value = ''; txt.value = ''; cerrar();
            }
        });
        txt.addEventListener('input', () => {
            hid.value = '';
            clearTimeout(timer);
            const q = txt.value.trim();
            if (q.length < 2) { cerrar(); return; }
            timer = setTimeout(async () => {
                try {
                    const filas = await pedir(vista, { q, ...extra() });
                    lista.innerHTML = filas.length
                        ? filas.map(c => `<button type="button" class="list-group-item list-group-item-action small py-1" data-id="${c.id}" data-txt="${esc(c.codigo + ' - ' + c.nombre)}">${esc(c.codigo)} — ${esc(c.nombre)}</button>`).join('')
                        : '<div class="list-group-item small text-muted py-1">Sin resultados.</div>';
                    lista.classList.remove('d-none');
                } catch (e) { lista.innerHTML = `<div class="list-group-item small text-danger py-1">${esc(e.message)}</div>`; lista.classList.remove('d-none'); }
            }, 250);
        });
        lista.addEventListener('click', (ev) => {
            const b = ev.target.closest('[data-id]');
            if (!b) return;
            hid.value = b.dataset.id; txt.value = b.dataset.txt; cerrar();
        });
        txt.addEventListener('blur', () => setTimeout(cerrar, 200));
    }

    async function guardarPropuesta() {
        if (guardandoProp) return;
        guardandoProp = true;
        const boton = $('exp-prop-guardar');
        boton.disabled = true;
        try {
            const nueva = $('exp-prop-modo-nueva').checked;
            const id = $('exp-prop-id').value;
            const nivel = $('exp-prop-nivel-general').checked && !$('exp-prop-wrap-nivel').classList.contains('d-none') ? 'general' : 'fila';
            const msg = await enviarPropuesta({
                accion: id ? 'corregir' : 'proponer', id, id_tarea: CFG.id, clave: $('exp-prop-clave').value, nivel,
                id_cuenta: nueva ? '' : $('exp-prop-cuenta').value,
                cuenta_nueva_nombre: nueva ? $('exp-prop-nombre').value : '',
                cuenta_nueva_madre: nueva ? $('exp-prop-madre').value : '',
                cuenta_nueva_codigo: nueva ? $('exp-prop-codigo').value : '',
                justificacion: $('exp-prop-justificacion').value,
            });
            modalProp.hide();
            recargar('propuestas');
            avisoArriba($(id ? 'exp-panel-propuestas' : 'exp-panel-sin_asiento'), msg, 'success');
        } catch (e) {
            alert(e.message);
        } finally {
            guardandoProp = false;
            boton.disabled = false;
        }
    }

    function pintarPropuestas(d) {
        const n = d.conteo || {};
        let h = '<div class="small text-muted mb-2">';
        h += d.papel === 'trabajo'
            ? 'Tus propuestas de cuenta. Se hacen desde la pestaña <strong>Sin asiento</strong> y, cuando termines, se entregan a revisión. '
              + 'Las de una cuenta que ya existe las revisa el revisor de la Red; las de una cuenta nueva, la empresa o el supervisor de CMG.'
            : 'Propuestas de cuenta del trabajo. Te toca decidir las de una cuenta que la empresa ya tiene; las de una cuenta nueva las decide la empresa o el supervisor de CMG.';
        h += '</div><div class="d-flex flex-wrap gap-2 mb-3">';
        h += kpi(n.pendiente || 0, 'Por revisar', n.pendiente ? 'text-warning' : '');
        h += kpi(n.devuelta || 0, 'Devueltas', n.devuelta ? 'text-danger' : '');
        h += kpi(n.aprobada || 0, 'Aprobadas', n.aprobada ? 'text-success' : '');
        h += kpi((n.rechazada || 0) + (n.resuelta || 0), 'Rechazadas o ya resueltas');
        h += '</div>';
        if (d.entregable) {
            h += `<div class="mb-3"><button type="button" class="btn btn-sm btn-success" data-prop-entregar ${n.pendiente && !n.devuelta ? '' : 'disabled'}>`
               + '<i class="bi bi-send me-1"></i>Entregar a revisión</button>'
               + (n.devuelta ? '<span class="small text-danger ms-2">Corrige las devueltas antes de entregar.</span>' : '') + '</div>';
        }
        if (!(d.filas || []).length) return h + '<div class="text-muted small">Todavía no hay propuestas.</div>';
        h += d.filas.map(p => {
            const cuenta = p.es_nueva
                ? `<span class="badge bg-info bg-opacity-10 text-info me-1">Cuenta nueva</span>${esc(p.nueva_nombre)}${p.nueva_codigo ? ` (${esc(p.nueva_codigo)})` : ''}<div class="text-muted" style="font-size:.72rem">Bajo ${esc(p.madre)}${p.creada ? ` · creada: ${esc(p.creada)}` : ''}</div>`
                : esc(p.cuenta);
            let pie = '';
            if (p.observacion) pie += `<div class="small mt-1"><span class="fw-semibold">Observación:</span> ${esc(p.observacion)}</div>`;
            if (p.como) pie += `<div class="small text-muted">Aprobada por: ${esc(p.como)} · ${esc(p.decidido)}</div>`;
            if (p.resultado) pie += `<div class="small text-muted">Al aprobar se generaron ${p.resultado.generados || 0} asiento(s)${p.resultado.siguen ? `; ${p.resultado.siguen} documento(s) siguen sin asiento` : ''}.</div>`;
            if (p.editable) {
                pie += `<div class="mt-2 d-flex gap-1"><button type="button" class="btn btn-sm btn-outline-primary" data-prop-corregir="${p.id}"><i class="bi bi-pencil me-1"></i>Corregir</button>`
                     + `<button type="button" class="btn btn-sm btn-outline-danger" data-prop-quitar="${p.id}"><i class="bi bi-trash me-1"></i>Quitar</button></div>`;
            }
            if (p.puede_decidir) {
                pie += `<div class="mt-2"><textarea class="form-control form-control-sm mb-1" rows="2" maxlength="2000" id="exp-prop-obs-${p.id}" placeholder="Observación (obligatoria para devolver o rechazar)"></textarea>`
                     + `<div class="d-flex gap-1"><button type="button" class="btn btn-sm btn-success" data-prop-decidir="aprobar" data-id="${p.id}"><i class="bi bi-check-lg me-1"></i>Aprobar</button>`
                     + `<button type="button" class="btn btn-sm btn-outline-warning" data-prop-decidir="devolver" data-id="${p.id}"><i class="bi bi-arrow-return-left me-1"></i>Devolver</button>`
                     + `<button type="button" class="btn btn-sm btn-outline-danger" data-prop-decidir="rechazar" data-id="${p.id}"><i class="bi bi-x-lg me-1"></i>Rechazar</button></div></div>`;
            }
            return `<div class="border rounded-3 p-2 mb-2"><div class="d-flex justify-content-between gap-2 flex-wrap">`
                 + `<div><div class="fw-semibold small">${esc(p.concepto)}</div><div class="small text-muted">${esc(p.donde)} · ${p.documentos} documento(s)</div></div>`
                 + `<span class="badge bg-${p.estado_color} bg-opacity-10 text-${p.estado_color} align-self-start">${esc(p.estado_txt)}</span></div>`
                 + `<div class="small mt-1"><span class="fw-semibold">Cuenta:</span> ${cuenta}</div>`
                 + `<div class="small text-muted mt-1" style="white-space:pre-line">${esc(p.justificacion)}</div>${pie}</div>`;
        }).join('');
        return h;
    }

    let propuestasCache = [];
    async function verPropuestas() {
        const cont = $('exp-panel-propuestas');
        cont.innerHTML = cargando;
        try {
            const d = await pedir('propuestas');
            propuestasCache = d.filas || [];
            cont.innerHTML = pintarPropuestas(d);
        } catch (e) {
            cont.innerHTML = aviso(e.message);
        }
    }

    async function accionPropuesta(boton, datos, confirmar) {
        if (confirmar && !confirm(confirmar)) return;
        boton.disabled = true;
        try {
            const msg = await enviarPropuesta(datos);
            await verPropuestas();
            cargadas.sin_asiento = false;
            avisoArriba($('exp-panel-propuestas'), msg, 'success');
        } catch (e) {
            alert(e.message);
            boton.disabled = false;
        }
    }

    function clicPropuestas(ev) {
        const prop = ev.target.closest('[data-prop-clave]');
        if (prop) {
            const x = filasPorClave[prop.dataset.propClave];
            if (x) abrirPropuesta({ clave: prop.dataset.propClave, titulo: x.g.titulo, donde: `${x.f.nivel_txt} «${x.f.nombre}»`,
                conGeneral: ['entidad', 'item', 'dimension'].includes(x.f.ref.clase), tipoCuenta: x.g.tipo_cuenta || '' });
            return true;
        }
        const cor = ev.target.closest('[data-prop-corregir]');
        if (cor) {
            const p = propuestasCache.find(x => String(x.id) === cor.dataset.propCorregir);
            if (p) abrirPropuesta({ id: p.id, titulo: p.concepto, donde: p.donde, p });
            return true;
        }
        const qui = ev.target.closest('[data-prop-quitar]');
        if (qui) { accionPropuesta(qui, { accion: 'quitar', id: qui.dataset.propQuitar }, '¿Quitar esta propuesta?'); return true; }
        const ent = ev.target.closest('[data-prop-entregar]');
        if (ent) { accionPropuesta(ent, { accion: 'entregar', id_tarea: CFG.id }, '¿Entregar las propuestas a revisión? Mientras se revisan no podrás cambiarlas.'); return true; }
        const dec = ev.target.closest('[data-prop-decidir]');
        if (dec) {
            const obs = ($('exp-prop-obs-' + dec.dataset.id) || {}).value || '';
            accionPropuesta(dec, { accion: 'decidir', id: dec.dataset.id, decision: dec.dataset.propDecidir, observacion: obs },
                dec.dataset.propDecidir === 'aprobar' ? '¿Aprobar? La cuenta quedará en la configuración contable de la empresa.' : '');
            return true;
        }
        return false;
    }

    // ─── Revisión contable: hallazgos y observaciones (paso 6) ────────────────

    let modalObs = null;
    let guardandoObs = false;
    let observacionesCache = [];

    /** Botón «Observar» para una fila (cuenta, asiento, hallazgo). Solo quien hace la revisión. */
    function botonObservar(refTipo, refId, sobre) {
        if (!CFG.observar) return '';
        return `<button type="button" class="btn btn-sm btn-outline-primary py-0 px-1" title="Observar" data-obs-ref="${refTipo}" data-obs-id="${refId}" data-obs-sobre="${esc(sobre)}"><i class="bi bi-chat-square-text"></i></button>`;
    }

    async function enviarObservacion(datos) {
        const fd = new FormData();
        Object.entries(datos).forEach(([k, v]) => fd.append(k, v ?? ''));
        const r = await fetch(CFG.urlObservacion, { method: 'POST', body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
        let json = null;
        try { json = await r.json(); } catch (e) { /* respuesta no JSON */ }
        if (!json) throw new Error('No se pudo guardar. Intenta de nuevo.');
        if (!json.ok) throw new Error(json.mensaje || 'No se pudo guardar.');
        return json.mensaje || 'Listo.';
    }

    function abrirObservacion({ id = '', refTipo = 'general', refId = '', sobre = 'General', o = null }) {
        $('exp-obs-id').value = id;
        $('exp-obs-ref-tipo').value = refTipo;
        $('exp-obs-ref-id').value = refId;
        $('exp-obs-sobre').textContent = sobre;
        $('exp-obs-titulo').textContent = id ? 'Corregir observación' : 'Nueva observación';
        $('exp-obs-tipo').value = o ? o.tipo : 'error';
        $('exp-obs-importancia').value = o ? o.importancia : 'media';
        $('exp-obs-hallazgo').value = o ? o.hallazgo : '';
        $('exp-obs-recomendacion').value = o ? o.recomendacion : '';
        if (modalAsiento) modalAsiento.hide();
        modalObs.show();
    }

    async function guardarObservacion() {
        if (guardandoObs) return;
        guardandoObs = true;
        const boton = $('exp-obs-guardar');
        boton.disabled = true;
        try {
            const id = $('exp-obs-id').value;
            const msg = await enviarObservacion({
                accion: id ? 'corregir' : 'observar', id, id_tarea: CFG.id,
                ref_tipo: $('exp-obs-ref-tipo').value, ref_id: $('exp-obs-ref-id').value,
                tipo: $('exp-obs-tipo').value, importancia: $('exp-obs-importancia').value,
                hallazgo: $('exp-obs-hallazgo').value, recomendacion: $('exp-obs-recomendacion').value,
            });
            modalObs.hide();
            cargadas.observaciones = false;
            if (!$('exp-panel-observaciones').classList.contains('d-none')) await verObservaciones();
            const visible = document.querySelector('.exp-panel:not(.d-none)');
            if (visible) avisoArriba(visible, msg, 'success');
        } catch (e) {
            alert(e.message);
        } finally {
            guardandoObs = false;
            boton.disabled = false;
        }
    }

    function pintarHallazgos(d) {
        if (!d.disponible) {
            return '<div class="text-muted small">Todavía no hay hallazgos de este periodo. Los toma el supervisor de CMG; si los necesitas, pídeselos por los mensajes de la tarea.</div>';
        }
        let h = `<div class="small text-muted mb-2">Revisión automática de la contabilidad del periodo (la misma de Auditoría Contable), tomada el ${esc(d.tomado)}. `
              + 'Son indicios para revisar, no conclusiones: confírmalos en los asientos y mayores.</div>';
        if (d.otro_periodo) h += aviso('El periodo de la tarea cambió después de esta foto: pide al supervisor que la vuelva a tomar.');
        h += '<div class="d-flex flex-wrap gap-2 my-3">' + kpi(d.total, 'Hallazgos', d.total ? 'text-danger' : 'text-success');
        (d.tipos || []).forEach(t => { h += kpi(t.total, t.tipo_txt); });
        h += '</div>';
        if (!d.total) return h + '<div class="small text-success"><i class="bi bi-check-circle me-1"></i>No se encontraron hallazgos en el periodo.</div>';
        if (d.truncado) h += `<div class="alert alert-info small py-2">Se muestran los primeros ${d.filas.length} de ${d.total}.</div>`;
        const conAsientos = CFG.pestanas.includes('asientos');
        h += '<div class="exp-scroll"><table class="table table-sm exp-tabla mb-0"><thead><tr><th>N.º</th><th>Hallazgo</th><th>Origen</th><th>Documento</th>'
           + '<th>Cliente / proveedor</th><th>Fecha</th><th class="num">Documento $</th><th class="num">Asiento $</th><th class="num">Diferencia</th><th>Detalle</th>'
           + (CFG.observar ? '<th></th>' : '') + '</tr></thead><tbody>';
        h += d.filas.map(f => {
            const doc = (f.id_asiento && conAsientos) ? `<span class="exp-link" data-asiento="${f.id_asiento}">${esc(f.numero || 'ver asiento')}</span>` : esc(f.numero);
            const sobre = `Hallazgo ${f.n}: ${f.tipo_txt} — ${f.origen_txt}${f.numero ? ' ' + f.numero : ''}`;
            return `<tr><td>${f.n}</td><td>${esc(f.tipo_txt)}</td><td>${esc(f.origen_txt)}</td><td>${doc}</td><td>${esc(f.entidad)}</td><td>${esc(f.fecha)}</td>`
                + `<td class="num">${f.monto_documento === null ? '' : fmt(f.monto_documento)}</td><td class="num">${f.monto_asiento === null ? '' : fmt(f.monto_asiento)}</td>`
                + `<td class="num">${f.diferencia === null ? '' : fmt(f.diferencia)}</td><td style="min-width:240px">${esc(f.detalle)}</td>`
                + (CFG.observar ? `<td>${botonObservar('hallazgo', f.n, sobre)}</td>` : '') + '</tr>';
        }).join('');
        return h + '</tbody></table></div>';
    }

    function pintarObservaciones(d) {
        const n = d.conteo || {};
        let h = '<div class="small text-muted mb-2">';
        h += d.papel === 'trabajo'
            ? 'Tus observaciones de la revisión. Escríbelas con el botón <i class="bi bi-chat-square-text"></i> de cada cuenta (Balance), asiento u hallazgo, o una general aquí. '
              + 'Cuando termines, escribe la conclusión y entrega a revisión. Las aprobadas forman el informe que el supervisor de CMG publica a la empresa.'
            : 'Observaciones de la revisión. Aprueba, devuelve (con lo que hay que corregir) o descarta cada una.';
        h += '</div><div class="d-flex flex-wrap gap-2 mb-3">';
        h += kpi(n.pendiente || 0, 'Por revisar', n.pendiente ? 'text-warning' : '');
        h += kpi(n.devuelta || 0, 'Devueltas', n.devuelta ? 'text-danger' : '');
        h += kpi(n.aprobada || 0, 'Aprobadas', n.aprobada ? 'text-success' : '');
        h += kpi(n.descartada || 0, 'Descartadas');
        h += '</div>';

        h += '<div class="border rounded-3 p-2 mb-3"><div class="fw-semibold small mb-1">Conclusión general</div>';
        if (d.editable) {
            h += `<textarea class="form-control form-control-sm mb-2" rows="5" maxlength="8000" id="exp-conclusion" placeholder="Resumen de la revisión: estado general de la contabilidad del periodo, lo más importante que encontraste y qué debería priorizar la empresa.">${esc(d.conclusion)}</textarea>`
               + '<div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-sm btn-outline-primary" data-obs-accion="conclusion"><i class="bi bi-save me-1"></i>Guardar conclusión</button>'
               + '<button type="button" class="btn btn-sm btn-outline-primary" data-obs-ref="general" data-obs-id="" data-obs-sobre="General"><i class="bi bi-plus-lg me-1"></i>Observación general</button>'
               + `<button type="button" class="btn btn-sm btn-success" data-obs-accion="entregar" ${n.devuelta ? 'disabled' : ''}><i class="bi bi-send me-1"></i>Entregar a revisión</button>`
               + (n.devuelta ? '<span class="small text-danger align-self-center">Corrige las devueltas antes de entregar.</span>' : '') + '</div>';
        } else {
            h += d.conclusion ? `<div class="small" style="white-space:pre-line">${esc(d.conclusion)}</div>` : '<div class="small text-muted">Sin conclusión todavía.</div>';
        }
        h += '</div>';
        if (d.puede_terminar) {
            h += '<div class="alert alert-light border small d-flex flex-wrap gap-2 align-items-center">No queda ninguna observación por revisar.'
               + ' <button type="button" class="btn btn-sm btn-success" data-obs-accion="terminar"><i class="bi bi-check2-all me-1"></i>Terminar la revisión</button></div>';
        }
        if (!(d.filas || []).length) return h + '<div class="text-muted small">Todavía no hay observaciones.</div>';
        h += d.filas.map(o => {
            const sobre = o.id_asiento && CFG.pestanas.includes('asientos')
                ? `<span class="exp-link" data-asiento="${o.id_asiento}">${esc(o.sobre)}</span>` : esc(o.sobre);
            let pie = '';
            if (o.observacion) pie += `<div class="small mt-1"><span class="fw-semibold">Observación del revisor:</span> ${esc(o.observacion)}</div>`;
            if (o.editable) {
                pie += `<div class="mt-2 d-flex gap-1"><button type="button" class="btn btn-sm btn-outline-primary" data-obs-corregir="${o.id}"><i class="bi bi-pencil me-1"></i>Corregir</button>`
                     + `<button type="button" class="btn btn-sm btn-outline-danger" data-obs-quitar="${o.id}"><i class="bi bi-trash me-1"></i>Quitar</button></div>`;
            }
            if (o.puede_decidir) {
                pie += `<div class="mt-2"><textarea class="form-control form-control-sm mb-1" rows="2" maxlength="2000" id="exp-obs-rev-${o.id}" placeholder="Observación (obligatoria para devolver o descartar)"></textarea>`
                     + `<div class="d-flex gap-1"><button type="button" class="btn btn-sm btn-success" data-obs-decidir="aprobar" data-id="${o.id}"><i class="bi bi-check-lg me-1"></i>Aprobar</button>`
                     + `<button type="button" class="btn btn-sm btn-outline-warning" data-obs-decidir="devolver" data-id="${o.id}"><i class="bi bi-arrow-return-left me-1"></i>Devolver</button>`
                     + `<button type="button" class="btn btn-sm btn-outline-secondary" data-obs-decidir="descartar" data-id="${o.id}"><i class="bi bi-x-lg me-1"></i>Descartar</button></div></div>`;
            }
            const colorImp = { alta: 'danger', media: 'warning', baja: 'secondary' }[o.importancia] || 'secondary';
            return `<div class="border rounded-3 p-2 mb-2"><div class="d-flex justify-content-between gap-2 flex-wrap"><div class="small">`
                 + `<span class="badge bg-${colorImp} bg-opacity-10 text-${colorImp} me-1">${esc(o.importancia_txt)}</span>`
                 + `<span class="fw-semibold">${esc(o.tipo_txt)}</span> · ${sobre}</div>`
                 + `<span class="badge bg-${o.estado_color} bg-opacity-10 text-${o.estado_color} align-self-start">${esc(o.estado_txt)}</span></div>`
                 + `<div class="small mt-1" style="white-space:pre-line">${esc(o.hallazgo)}</div>`
                 + (o.recomendacion ? `<div class="small mt-1" style="white-space:pre-line"><span class="fw-semibold">Recomendación:</span> ${esc(o.recomendacion)}</div>` : '')
                 + `${pie}</div>`;
        }).join('');
        return h;
    }

    async function verObservaciones() {
        const cont = $('exp-panel-observaciones');
        cont.innerHTML = cargando;
        try {
            const d = await pedir('observaciones');
            observacionesCache = d.filas || [];
            cont.innerHTML = pintarObservaciones(d);
            cargadas.observaciones = true;
        } catch (e) {
            cont.innerHTML = aviso(e.message);
        }
    }

    async function accionObservacion(boton, datos, confirmar) {
        if (confirmar && !confirm(confirmar)) return;
        boton.disabled = true;
        try {
            const msg = await enviarObservacion(datos);
            await verObservaciones();
            avisoArriba($('exp-panel-observaciones'), msg, 'success');
        } catch (e) {
            alert(e.message);
            boton.disabled = false;
        }
    }

    function clicObservaciones(ev) {
        const obs = ev.target.closest('[data-obs-ref]');
        if (obs) { abrirObservacion({ refTipo: obs.dataset.obsRef, refId: obs.dataset.obsId, sobre: obs.dataset.obsSobre }); return true; }
        const cor = ev.target.closest('[data-obs-corregir]');
        if (cor) {
            const o = observacionesCache.find(x => String(x.id) === cor.dataset.obsCorregir);
            if (o) abrirObservacion({ id: o.id, refTipo: o.ref_tipo, sobre: o.sobre, o });
            return true;
        }
        const qui = ev.target.closest('[data-obs-quitar]');
        if (qui) { accionObservacion(qui, { accion: 'quitar', id: qui.dataset.obsQuitar }, '¿Quitar esta observación?'); return true; }
        const acc = ev.target.closest('[data-obs-accion]');
        if (acc) {
            const a = acc.dataset.obsAccion;
            if (a === 'conclusion') accionObservacion(acc, { accion: 'conclusion', id_tarea: CFG.id, conclusion: $('exp-conclusion').value });
            if (a === 'entregar') accionObservacion(acc, { accion: 'entregar', id_tarea: CFG.id },
                '¿Entregar la revisión? Guarda antes la conclusión. Mientras la revisan no podrás cambiar las observaciones.');
            if (a === 'terminar') accionObservacion(acc, { accion: 'terminar', id_tarea: CFG.id }, '¿Terminar la revisión? La tarea quedará aprobada.');
            return true;
        }
        const dec = ev.target.closest('[data-obs-decidir]');
        if (dec) {
            const obsRev = ($('exp-obs-rev-' + dec.dataset.id) || {}).value || '';
            accionObservacion(dec, { accion: 'decidir', id: dec.dataset.id, decision: dec.dataset.obsDecidir, observacion: obsRev });
            return true;
        }
        return false;
    }

    // ─── Pestañas ──────────────────────────────────────────────────────────────

    function mostrarPestana(p) {
        document.querySelectorAll('#exp-tabs [data-pestana]').forEach(b => b.classList.toggle('active', b.dataset.pestana === p));
        document.querySelectorAll('.exp-panel').forEach(el => el.classList.toggle('d-none', el.id !== `exp-panel-${p}`));
        if (cargadas[p]) return;
        cargadas[p] = true;
        if (p === 'resumen') pintarEn($('exp-panel-resumen'), 'resumen', {}, pintarResumen);
        if (p === 'balance') pintarEn($('exp-panel-balance'), 'balance', {}, pintarBalance);
        if (p === 'propuestas') verPropuestas();
        if (p === 'observaciones') verObservaciones();
        if (p === 'hallazgos') pintarEn($('exp-panel-hallazgos'), 'hallazgos', {}, pintarHallazgos);
        if (p === 'sin_asiento') pintarEn($('exp-panel-sin_asiento'), 'sin_asiento', {}, pintarSinAsiento);
        if (p === 'mayores') cargarCuentas();
        if (p === 'asientos') verAsientos(1);
    }

    document.addEventListener('DOMContentLoaded', () => {
        modalAsiento = new bootstrap.Modal($('exp-modal-asiento'));
        if ($('exp-modal-observacion')) {
            modalObs = new bootstrap.Modal($('exp-modal-observacion'));
            $('exp-obs-guardar').addEventListener('click', guardarObservacion);
        }
        if ($('exp-modal-propuesta')) {
            modalProp = new bootstrap.Modal($('exp-modal-propuesta'));
            document.querySelectorAll('[name="exp-prop-modo"]').forEach(r => r.addEventListener('change', cambiarModoProp));
            $('exp-prop-guardar').addEventListener('click', guardarPropuesta);
            buscadorCuenta('exp-prop-cuenta-txt', 'exp-prop-cuenta', 'exp-prop-cuenta-lista', 'cuentas_plan',
                () => ({ tipo: $('exp-prop-solo-tipo').checked ? tipoCuentaProp : '' }));
            buscadorCuenta('exp-prop-madre-txt', 'exp-prop-madre', 'exp-prop-madre-lista', 'cuentas_madre', () => ({}));
        }
        document.querySelectorAll('#exp-tabs [data-pestana]').forEach(b =>
            b.addEventListener('click', () => mostrarPestana(b.dataset.pestana)));
        $('exp-cuenta').addEventListener('change', verMayor);
        $('exp-form-asientos').addEventListener('submit', (ev) => { ev.preventDefault(); verAsientos(1); });
        document.body.addEventListener('click', (ev) => {
            if (clicPropuestas(ev)) return;
            if (clicObservaciones(ev)) return;
            const m = ev.target.closest('[data-mayor]');
            if (m) { abrirMayor(m.dataset.mayor); return; }
            const a = ev.target.closest('[data-asiento]');
            if (a) { abrirAsiento(a.dataset.asiento); return; }
            const pg = ev.target.closest('#exp-asientos [data-pagina]');
            if (pg && !pg.disabled) verAsientos(parseInt(pg.dataset.pagina, 10));
        });
        mostrarPestana(CFG.pestanas[0] || 'resumen');
    });
})();
