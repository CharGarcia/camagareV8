/**
 * Conciliación Bancaria › Cargar estado de cuenta (fase 1).
 * Sube el extracto, muestra el cruce propuesto por el servidor (ControlBancarioExtractoService)
 * y deja confirmarlo, corregirlo, aplicarlo (Fecha Banco) o anularlo.
 * Vista: app/views/modulos/control_bancario/_extracto_modales.php.
 */
(function () {
    'use strict';

    const st = {
        idExtracto: 0,
        detalle: null,
        token: '',
        enCurso: false,
        elegir: { idLinea: 0, objetivo: 0, seleccion: {}, timer: null },
        selBanco: new Set(),
        reg: { lineas: [], sentido: '', conceptos: [], timerProv: null, enCurso: false },
    };

    const $ = (id) => document.getElementById(id);

    function esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function money(v) {
        const n = Number(v || 0);
        return (n < 0 ? '-' : '') + '$' + Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    /** d-m-Y (y H:i:s si trae hora), estándar del sistema. */
    function fecha(v) {
        if (!v) return '—';
        const m = String(v).match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}):(\d{2}))?/);
        if (!m) return esc(v);
        return m[4] ? `${m[3]}-${m[2]}-${m[1]} ${m[4]}:${m[5]}:${m[6]}` : `${m[3]}-${m[2]}-${m[1]}`;
    }

    function cuentaActual() {
        return parseInt($('cb-forma')?.value || '0', 10) || 0;
    }

    function error(titulo, texto) {
        Swal.fire({ icon: 'error', title: titulo, text: texto || 'Error desconocido.' });
    }

    async function getJson(accion, params) {
        const qs = new URLSearchParams(params || {});
        const resp = await fetch(`${CB_URL_BASE}/${accion}?${qs}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const ct = resp.headers.get('content-type') || '';
        if (!ct.includes('application/json')) throw new Error(`Respuesta inesperada del servidor (HTTP ${resp.status}).`);
        return resp.json();
    }

    async function postJson(accion, payload) {
        const resp = await fetch(`${CB_URL_BASE}/${accion}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(payload || {}),
        });
        const ct = resp.headers.get('content-type') || '';
        if (!ct.includes('application/json')) throw new Error(`Respuesta inesperada del servidor (HTTP ${resp.status}).`);
        return resp.json();
    }

    function loader(on, texto) {
        $('cbx-loader').classList.toggle('d-none', !on);
        if (texto) $('cbx-loader-texto').textContent = texto;
    }

    const ESTADO_CARGA = {
        borrador: '<span class="badge bg-warning bg-opacity-25 text-warning-emphasis border border-warning border-opacity-50">En revisión</span>',
        aplicado: '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Aplicada</span>',
        anulado: '<span class="badge bg-secondary bg-opacity-10 text-secondary border">Anulada</span>',
    };

    const REGLAS = {
        cheque: 'N.º de cheque y monto',
        monto_cheque: 'Monto (cheque)',
        monto_fecha: 'Monto y fecha',
        monto_fecha_cercana: 'Monto y fecha cercana',
        manual: 'A mano',
        manual_varios: 'A mano (varios)',
    };

    function textoRegla(r) {
        if (!r) return '';
        const partes = String(r).split('+');
        let t = REGLAS[partes[0]] || partes[0];
        if (partes.includes('ref')) t += ' + referencia';
        if (partes.includes('tercero')) t += ' + nombre';
        return t;
    }

    // ── 1. Ventana de carga ─────────────────────────────────────────────────

    window.CBX_abrirCarga = async function () {
        const forma = cuentaActual();
        if (!forma) {
            error('Falta la cuenta', 'Seleccione primero la cuenta bancaria.');
            return;
        }
        $('cbx-carga-cuenta').textContent = $('cb-forma').selectedOptions[0]?.textContent.trim() || '';
        $('cbx-carga-aviso').innerHTML = '';
        $('cbx-tbody-cargas').innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">Cargando…</td></tr>';
        if ($('cbx-form-carga')) {
            $('cbx-form-carga').reset();
            st.token = window.CMG_nuevoTokenGuardado ? window.CMG_nuevoTokenGuardado() : '';
        }
        bootstrap.Modal.getOrCreateInstance($('modalExtractoCargaCB')).show();

        try {
            const json = await getJson('extractoInicioAjax', { forma });
            if (!json.ok) throw new Error(json.error);
            const d = json.data;
            if (!d.disponible) {
                $('cbx-carga-aviso').innerHTML = '<div class="alert alert-warning small py-2">La carga del estado de cuenta todavía no está habilitada en esta base de datos (falta aplicar su script SQL). Avise al administrador del sistema.</div>';
                if ($('cbx-btn-subir')) $('cbx-btn-subir').disabled = true;
            }
            pintarFormatos(d.formatos || []);
            pintarCargas(d.cargas || []);
        } catch (e) {
            $('cbx-tbody-cargas').innerHTML = `<tr><td colspan="6" class="text-danger small">${esc(e.message)}</td></tr>`;
        }
    };

    function pintarFormatos(formatos) {
        const sel = $('cbx-perfil');
        if (!sel) return;
        if (!formatos.length) {
            sel.innerHTML = '<option value="">— Sin formatos disponibles —</option>';
            $('cbx-btn-subir').disabled = true;
            $('cbx-carga-aviso').innerHTML = '<div class="alert alert-warning small py-2 mb-3"><i class="bi bi-exclamation-triangle me-1"></i>No hay un <strong>formato de banco</strong> que lea entradas y salidas para el banco de esta cuenta. Pida al administrador del sistema (nivel 3) que lo configure en <em>Configuración › Perfiles de mapeo de cobros</em> (sección «Entradas y salidas»).</div>';
            return;
        }
        $('cbx-btn-subir').disabled = false;
        sel.innerHTML = formatos.map((f) => `<option value="${f.id}">${esc(f.nombre_perfil)} (${f.tipo_archivo === 'PDF' ? 'PDF' : 'Excel / CSV'})${f.es_del_banco ? '' : ' — genérico'}</option>`).join('');
    }

    function pintarCargas(cargas) {
        const tb = $('cbx-tbody-cargas');
        if (!cargas.length) {
            tb.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">Aún no se ha cargado ningún estado de cuenta de esta cuenta.</td></tr>';
            return;
        }
        tb.innerHTML = cargas.map((c) => `
            <tr role="button" onclick="CBX_abrirCruce(${c.id})" title="Abrir el cruce de esta carga">
                <td class="small">${fecha(c.created_at)}<div class="text-muted">${esc(c.creado_por || '')}</div></td>
                <td class="small text-truncate" style="max-width:200px">${esc(c.nombre_archivo)}</td>
                <td class="small">${fecha(c.fecha_desde)} al ${fecha(c.fecha_hasta)}</td>
                <td class="text-end small">${c.lineas_cruzadas} / ${c.total_lineas}</td>
                <td class="text-end small">${c.saldo_final_banco !== null ? money(c.saldo_final_banco) : '—'}</td>
                <td>${ESTADO_CARGA[c.estado] || esc(c.estado)}</td>
            </tr>`).join('');
    }

    window.CBX_subir = async function () {
        if (st.enCurso) return;
        const archivo = $('cbx-archivo').files[0];
        if (!$('cbx-perfil').value) {
            error('Falta el formato', 'Elija el formato del banco.');
            return;
        }
        if (!archivo) {
            error('Falta el archivo', 'Seleccione el archivo del estado de cuenta.');
            return;
        }
        st.enCurso = true;
        const btn = $('cbx-btn-subir');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Leyendo y cruzando…';
        try {
            const fd = new FormData();
            fd.append('forma', cuentaActual());
            fd.append('id_perfil', $('cbx-perfil').value);
            fd.append('archivo', archivo);
            fd.append('saldo_final', $('cbx-saldo-final').value);
            fd.append('token_guardado', st.token);
            const resp = await fetch(`${CB_URL_BASE}/extractoCargarAjax`, {
                method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: fd,
            });
            const json = await resp.json();
            if (!json.ok) {
                error('No se pudo cargar el estado de cuenta', json.error);
                return;
            }
            st.token = window.CMG_nuevoTokenGuardado ? window.CMG_nuevoTokenGuardado() : '';
            bootstrap.Modal.getInstance($('modalExtractoCargaCB'))?.hide();
            if (json.data.ya_existia) {
                Swal.fire({ icon: 'info', title: 'Ya estaba cargado', text: 'Este estado de cuenta ya se había cargado; no se creó otra carga.', timer: 2500, showConfirmButton: false });
            }
            await window.CBX_abrirCruce(json.data.id);
        } catch (e) {
            error('No se pudo cargar el estado de cuenta', e.message);
        } finally {
            st.enCurso = false;
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-upload me-1"></i> Cargar y cruzar';
        }
    };

    // ── 2. Ventana del cruce ────────────────────────────────────────────────

    window.CBX_abrirCruce = async function (id) {
        bootstrap.Modal.getInstance($('modalExtractoCargaCB'))?.hide();
        st.idExtracto = id;
        bootstrap.Modal.getOrCreateInstance($('modalExtractoCruceCB')).show();
        await recargar();
    };

    async function recargar() {
        loader(true, 'Cargando el cruce…');
        try {
            const json = await getJson('extractoDetalleAjax', { id: st.idExtracto });
            if (!json.ok) throw new Error(json.error);
            st.detalle = json.data;
            pintarDetalle();
        } catch (e) {
            error('No se pudo abrir el cruce', e.message);
        } finally {
            loader(false);
        }
    }

    function stat(icono, color, valor, etiqueta, title) {
        return `<div class="cmg-control-card__stat"${title ? ` title="${esc(title)}"` : ''}>
            <i class="bi ${icono} bg-${color} bg-opacity-10 text-${color}"></i>
            <div><div class="cmg-control-card__stat-value">${valor}</div><div class="cmg-control-card__stat-label">${etiqueta}</div></div>
        </div>`;
    }

    function pintarDetalle() {
        const d = st.detalle;
        const x = d.extracto;
        const borrador = x.estado === 'borrador';
        const editable = borrador && window.CBX_PERM.actualizar;

        $('cbx-titulo-estado').innerHTML = ESTADO_CARGA[x.estado] || '';
        $('cbx-info').innerHTML = `<i class="bi bi-bank me-1"></i>${esc(x.cuenta_nombre || '')} · <i class="bi bi-file-earmark me-1"></i>${esc(x.nombre_archivo)} (${esc(x.nombre_perfil || '')}) · Del ${fecha(x.fecha_desde)} al ${fecha(x.fecha_hasta)} · Cargado ${fecha(x.created_at)} por ${esc(x.creado_por || '')}`
            + (x.aplicado_at ? ` · Aplicado ${fecha(x.aplicado_at)} por ${esc(x.aplicado_por || '')}` : '');

        const dif = (x.saldo_final_banco !== null && d.saldo_sistema !== null) ? Math.round((x.saldo_final_banco - d.saldo_sistema) * 100) / 100 : null;
        $('cbx-stats').innerHTML = [
            stat('bi-list-ol', 'secondary', x.total_lineas, 'Líneas del banco'),
            stat('bi-arrow-down-circle', 'success', money(x.total_creditos), 'Entradas (banco)'),
            stat('bi-arrow-up-circle', 'danger', money(x.total_debitos), 'Salidas (banco)'),
            stat('bi-bank2', 'primary', x.saldo_final_banco !== null ? money(x.saldo_final_banco) : '—', `Saldo banco al ${fecha(x.fecha_hasta)}`),
            stat('bi-calculator', 'info', d.saldo_sistema !== null ? money(d.saldo_sistema) : '—', `Saldo sistema al ${fecha(x.fecha_hasta)}`, 'Saldo de esta pantalla al fin del extracto: los cheques cuentan desde su Fecha Banco'),
            stat(dif === null ? 'bi-dash-circle' : (Math.abs(dif) < 0.005 ? 'bi-check-circle' : 'bi-exclamation-triangle'),
                dif === null ? 'secondary' : (Math.abs(dif) < 0.005 ? 'success' : 'warning'),
                dif === null ? '—' : money(dif), 'Diferencia',
                dif === null ? 'El archivo no trae el saldo: indíquelo al cargar para comparar' : 'Saldo banco menos saldo sistema. Se explica con lo «Solo en el banco» y lo «Solo en el sistema».'),
        ].join('');

        let aviso = '';
        if (borrador && d.conteo.sugeridas > 0) {
            aviso = `<div class="alert alert-warning small py-1 px-2 mb-2"><i class="bi bi-info-circle me-1"></i>Hay <strong>${d.conteo.sugeridas}</strong> cruces sugeridos sin confirmar. Revíselos y confírmelos (✓ o «Confirmar sugeridos»): solo lo confirmado se aplica.</div>`;
        } else if (x.estado === 'aplicado') {
            aviso = '<div class="alert alert-success small py-1 px-2 mb-2"><i class="bi bi-check-circle me-1"></i>Carga aplicada: la Fecha Banco de los movimientos cruzados ya quedó registrada. Para corregir algo, anule la carga.</div>';
        } else if (x.estado === 'anulado') {
            aviso = '<div class="alert alert-secondary small py-1 px-2 mb-2">Carga anulada: las Fechas Banco volvieron a como estaban antes de aplicarla.</div>';
        }
        $('cbx-aviso-estado').innerHTML = aviso;

        document.querySelectorAll('#modalExtractoCruceCB .cbx-solo-borrador').forEach((b) => { b.style.display = borrador ? '' : 'none'; });
        document.querySelectorAll('#modalExtractoCruceCB .cbx-solo-aplicado').forEach((b) => { b.style.display = x.estado === 'aplicado' ? '' : 'none'; });

        const cruzados = d.lineas.filter((l) => l.estado === 'sugerido' || l.estado === 'confirmado');
        const banco = d.lineas.filter((l) => l.estado === 'sin_cruce' || l.estado === 'ambiguo');
        const otras = d.lineas.filter((l) => l.estado === 'ignorado' || l.estado === 'duplicada');
        $('cbx-n-cruzados').textContent = cruzados.length;
        $('cbx-n-banco').textContent = banco.length;
        $('cbx-n-sistema').textContent = d.solo_sistema.length;
        $('cbx-n-otras').textContent = otras.length;

        const montoCelda = (m) => `<td class="text-end text-nowrap ${m < 0 ? 'text-danger' : 'text-success'}">${money(m)}</td>`;
        const btn = (cls, icono, title, onclick) => `<button type="button" class="btn btn-outline-${cls} btn-sm py-0 px-1" title="${esc(title)}" onclick="${onclick}"><i class="bi ${icono}"></i></button>`;

        $('cbx-tbody-cruzados').innerHTML = cruzados.length ? cruzados.map((l) => {
            const movs = l.cruces.map((c) => {
                const m = c.mov;
                if (!m) return `<div class="cbx-mov text-muted">${esc(c.origen_tipo)} #${c.origen_id} · ${money(c.monto)}</div>`;
                const reg = c.documento_creado ? ' <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25" title="Este egreso/ingreso se registró desde esta carga">Registrado aquí</span>' : '';
                return `<div class="cbx-mov"><strong>${esc(m.comprobante)}</strong>${reg} · ${fecha(m.fecha)} · ${esc(m.tipo)}${m.numero_cheque ? ' N.º ' + esc(m.numero_cheque) : ''}${l.cruces.length > 1 ? ' · ' + money(m.monto) : ''}<div class="text-muted text-truncate" style="max-width:320px">${esc(m.tercero || m.glosa)}</div></div>`;
            }).join('');
            const estado = x.estado === 'aplicado' && l.estado === 'confirmado'
                ? '<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25">Aplicado</span>'
                : (l.estado === 'confirmado'
                    ? '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Confirmado</span>'
                    : '<span class="badge bg-warning bg-opacity-25 text-warning-emphasis border border-warning border-opacity-50">Sugerido</span>');
            const acciones = editable ? [
                l.estado === 'sugerido' ? btn('success', 'bi-check-lg', 'Confirmar este cruce', `CBX_accion('confirmar', ${l.id})`) : '',
                btn('primary', 'bi-search', 'Cambiar: elegir otro movimiento', `CBX_abrirElegir(${l.id})`),
                btn('danger', 'bi-x-lg', 'Quitar el cruce', `CBX_quitar(${l.id})`),
            ].join(' ') : '';
            return `<tr>
                <td class="text-nowrap">${fecha(l.fecha)}</td>
                <td class="cbx-desc" title="${esc(l.descripcion)}">${esc(l.descripcion)}${l.referencia ? `<div class="text-muted small">Ref. ${esc(l.referencia)}</div>` : ''}</td>
                ${montoCelda(l.monto)}
                <td>${movs}</td>
                <td class="small text-muted">${esc(textoRegla(l.regla))}</td>
                <td class="text-center">${estado}</td>
                <td class="text-end text-nowrap">${acciones}</td>
            </tr>`;
        }).join('') : '<tr><td colspan="7" class="text-center text-muted py-4">Ninguna línea del banco quedó cruzada.</td></tr>';

        $('cbx-tbody-banco').innerHTML = banco.length ? banco.map((l) => {
            const estado = l.estado === 'ambiguo'
                ? '<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25" title="Hay varios movimientos que calzan igual de bien: elija el correcto con la lupa">Ambigua</span>'
                : '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Sin cruce</span>';
            const puedeReg = editable && d.registro_disponible && (l.monto < 0 ? window.CBX_PERM.egreso : window.CBX_PERM.ingreso);
            const acciones = editable ? [
                btn('primary', 'bi-search', 'Cruzar a mano', `CBX_abrirElegir(${l.id})`),
                puedeReg ? btn('primary', 'bi-journal-plus', l.monto < 0 ? 'Registrar como egreso (comisión, débito…)' : 'Registrar como ingreso (interés, depósito…)', `CBX_abrirRegistrar(${l.id})`) : '',
                btn('secondary', 'bi-eye-slash', 'Ignorar con un motivo', `CBX_ignorar(${l.id})`),
            ].join(' ') : '';
            return `<tr>
                <td>${puedeReg ? `<input type="checkbox" class="form-check-input cbx-chk-banco" data-id="${l.id}" ${st.selBanco.has(l.id) ? 'checked' : ''}>` : ''}</td>
                <td class="text-nowrap">${fecha(l.fecha)}</td>
                <td class="cbx-desc" title="${esc(l.descripcion)}">${esc(l.descripcion)}</td>
                <td class="small">${esc(l.referencia || '')}</td>
                ${montoCelda(l.monto)}
                <td class="text-center">${estado}</td>
                <td class="text-end text-nowrap">${acciones}</td>
            </tr>`;
        }).join('') : '<tr><td colspan="7" class="text-center text-muted py-4">Todo lo del banco está cruzado o ignorado.</td></tr>';
        // La selección solo conserva líneas que siguen pendientes.
        const pendientes = new Set(banco.map((l) => l.id));
        st.selBanco.forEach((id) => { if (!pendientes.has(id)) st.selBanco.delete(id); });
        actualizarSeleccionBanco();

        $('cbx-tbody-sistema').innerHTML = d.solo_sistema.length ? d.solo_sistema.map((m) => `
            <tr>
                <td class="text-nowrap">${fecha(m.fecha)}</td>
                <td class="fw-semibold">${esc(m.comprobante)}</td>
                <td class="small">${esc(m.tipo)}${m.numero_cheque ? ' N.º ' + esc(m.numero_cheque) : ''}</td>
                <td class="small text-truncate" style="max-width:220px">${esc(m.tercero)}</td>
                <td class="small text-muted text-truncate" style="max-width:260px">${esc(m.glosa)}</td>
                ${montoCelda(m.monto)}
                <td class="small">${m.en_circulacion
                    ? '<span class="badge bg-warning bg-opacity-25 text-warning-emphasis border border-warning border-opacity-50">Cheque en circulación</span>'
                    : (m.monto > 0 ? 'Depósito en tránsito o no acreditado' : 'Pago que el banco no muestra')}</td>
            </tr>`).join('') : '<tr><td colspan="7" class="text-center text-muted py-4">Todo lo registrado en el período aparece en el banco.</td></tr>';

        $('cbx-tbody-otras').innerHTML = otras.length ? otras.map((l) => `
            <tr class="text-muted">
                <td class="text-nowrap">${fecha(l.fecha)}</td>
                <td class="cbx-desc" title="${esc(l.descripcion)}">${esc(l.descripcion)}</td>
                ${montoCelda(l.monto)}
                <td class="small">${l.estado === 'duplicada'
                    ? `Repetida: ya está en la ${esc((l.regla || '').replace('carga', 'carga N.º'))}`
                    : 'Ignorada: ' + esc(l.motivo_ignorado || '')}</td>
                <td class="text-end">${editable && l.estado === 'ignorado' ? btn('secondary', 'bi-arrow-counterclockwise', 'Volver a «Solo en el banco»', `CBX_accion('reactivar', ${l.id})`) : ''}</td>
            </tr>`).join('') : '<tr><td colspan="5" class="text-center text-muted py-4">Ninguna.</td></tr>';
    }

    window.CBX_accion = async function (accion, idLinea, extra) {
        if (st.enCurso) return;
        st.enCurso = true;
        loader(true, 'Guardando…');
        try {
            const json = await postJson('extractoAccionAjax', Object.assign({ accion, id_linea: idLinea || 0, id_extracto: st.idExtracto }, extra || {}));
            if (!json.ok) {
                error('No se pudo guardar', json.error);
                return false;
            }
            if (accion === 'confirmar_todos' && json.data && json.data.confirmadas === 0) {
                Swal.fire({ icon: 'info', title: 'Nada que confirmar', text: 'No hay cruces sugeridos pendientes.', timer: 2000, showConfirmButton: false });
            }
            return true;
        } catch (e) {
            error('No se pudo guardar', e.message);
            return false;
        } finally {
            st.enCurso = false;
            loader(false);
            await recargar();
        }
    };

    window.CBX_ignorar = async function (idLinea) {
        const r = await Swal.fire({
            title: 'Ignorar línea del banco',
            input: 'text',
            inputLabel: '¿Por qué? (p. ej. «comisión bancaria: se registra después»)',
            inputAttributes: { maxlength: 300 },
            showCancelButton: true,
            confirmButtonText: 'Ignorar',
            cancelButtonText: 'Cancelar',
            inputValidator: (v) => (!v || !v.trim() ? 'Indique el motivo.' : undefined),
        });
        if (!r.isConfirmed) return;
        await window.CBX_accion('ignorar', idLinea, { motivo: r.value.trim() });
    };

    window.CBX_aplicar = async function () {
        if (st.enCurso) return;
        const d = st.detalle;
        const confirmadas = d.lineas.filter((l) => l.estado === 'confirmado').length;
        const sugeridas = d.conteo.sugeridas;
        let confirmarAntes = false;
        if (sugeridas > 0) {
            const r = await Swal.fire({
                icon: 'question',
                title: 'Hay cruces sin confirmar',
                html: `<strong>${sugeridas}</strong> cruces siguen como <em>sugeridos</em> y no se aplicarían.<br>¿Los confirma todos y aplica?`,
                showDenyButton: confirmadas > 0,
                showCancelButton: true,
                confirmButtonText: 'Confirmar todos y aplicar',
                denyButtonText: `Aplicar solo los ${confirmadas} confirmados`,
                cancelButtonText: 'Revisar primero',
            });
            if (r.isDismissed) return;
            confirmarAntes = r.isConfirmed;
        } else {
            const r = await Swal.fire({
                icon: 'question',
                title: 'Aplicar la carga',
                html: `Se registrará la <strong>Fecha Banco</strong> (la fecha del extracto) en los movimientos de <strong>${confirmadas}</strong> líneas confirmadas. Los cheques pasan a cobrados.<br><br>Se puede deshacer anulando la carga.`,
                showCancelButton: true,
                confirmButtonText: 'Aplicar',
                cancelButtonText: 'Cancelar',
            });
            if (!r.isConfirmed) return;
        }

        st.enCurso = true;
        const btnAplicar = $('cbx-btn-aplicar');
        btnAplicar.disabled = true;
        loader(true, 'Registrando las Fechas Banco…');
        try {
            if (confirmarAntes) {
                const j1 = await postJson('extractoAccionAjax', { accion: 'confirmar_todos', id_extracto: st.idExtracto });
                if (!j1.ok) throw new Error(j1.error);
            }
            const json = await postJson('extractoAplicarAjax', { id_extracto: st.idExtracto });
            if (!json.ok) {
                error('No se pudo aplicar', json.error);
                return;
            }
            Swal.fire({
                icon: 'success',
                title: json.data.ya_estaba ? 'Ya estaba aplicada' : 'Carga aplicada',
                text: json.data.ya_estaba ? 'Esta carga ya se había aplicado.' : `Se registró la Fecha Banco de ${json.data.movimientos} movimientos.`,
                timer: 2500, showConfirmButton: false,
            });
            if (typeof window.CB_fetchSearch === 'function') window.CB_fetchSearch(1);
        } catch (e) {
            error('No se pudo aplicar', e.message);
        } finally {
            st.enCurso = false;
            btnAplicar.disabled = false;
            loader(false);
            await recargar();
        }
    };

    window.CBX_anular = async function () {
        if (st.enCurso) return;
        const r = await Swal.fire({
            icon: 'warning',
            title: 'Anular la carga',
            html: 'Los movimientos cruzados vuelven a la <strong>Fecha Banco</strong> que tenían antes de aplicarla (los cheques vuelven a «No cobrado» si no la tenían). La carga queda anulada y el archivo se puede volver a subir.',
            showCancelButton: true,
            confirmButtonText: 'Anular',
            confirmButtonColor: '#dc3545',
            cancelButtonText: 'Cancelar',
        });
        if (!r.isConfirmed) return;
        st.enCurso = true;
        loader(true, 'Deshaciendo…');
        try {
            const json = await postJson('extractoAnularAjax', { id_extracto: st.idExtracto });
            if (!json.ok) {
                error('No se pudo anular', json.error);
                return;
            }
            Swal.fire({ icon: 'success', title: 'Carga anulada', timer: 2000, showConfirmButton: false });
            if (typeof window.CB_fetchSearch === 'function') window.CB_fetchSearch(1);
        } catch (e) {
            error('No se pudo anular', e.message);
        } finally {
            st.enCurso = false;
            loader(false);
            await recargar();
        }
    };

    window.CBX_descartar = async function () {
        if (st.enCurso) return;
        const r = await Swal.fire({
            icon: 'warning',
            title: 'Descartar la carga',
            text: 'Se elimina esta carga y su revisión. La cuenta no cambia (todavía no se aplicó).',
            showCancelButton: true,
            confirmButtonText: 'Descartar',
            confirmButtonColor: '#dc3545',
            cancelButtonText: 'Cancelar',
        });
        if (!r.isConfirmed) return;
        st.enCurso = true;
        try {
            const json = await postJson('extractoDescartarAjax', { id_extracto: st.idExtracto });
            if (!json.ok) {
                error('No se pudo descartar', json.error);
                return;
            }
            bootstrap.Modal.getInstance($('modalExtractoCruceCB'))?.hide();
            Swal.fire({ icon: 'success', title: 'Carga descartada', timer: 1800, showConfirmButton: false });
        } catch (e) {
            error('No se pudo descartar', e.message);
        } finally {
            st.enCurso = false;
        }
    };

    // ── 3. Elegir movimientos a mano ────────────────────────────────────────

    window.CBX_abrirElegir = async function (idLinea) {
        const l = st.detalle.lineas.find((x) => x.id === idLinea);
        if (!l) return;
        st.elegir = { idLinea, objetivo: l.monto, seleccion: {}, timer: null, filas: {} };
        l.cruces.forEach((c) => { st.elegir.seleccion[`${c.origen_tipo}:${c.origen_id}`] = c.monto; });
        $('cbx-elegir-linea').innerHTML = `<strong>${fecha(l.fecha)}</strong> · ${esc(l.descripcion)}${l.referencia ? ' · Ref. ' + esc(l.referencia) : ''} · <strong class="${l.monto < 0 ? 'text-danger' : 'text-success'}">${money(l.monto)}</strong>`;
        $('cbx-elegir-objetivo').textContent = money(l.monto);
        $('cbx-elegir-buscar').value = '';
        bootstrap.Modal.getOrCreateInstance($('modalExtractoElegirCB')).show();
        await buscarCandidatos();
    };

    async function buscarCandidatos() {
        const tb = $('cbx-tbody-elegir');
        tb.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">Buscando…</td></tr>';
        try {
            const json = await getJson('extractoCandidatosAjax', { id_linea: st.elegir.idLinea, b: $('cbx-elegir-buscar').value.trim() });
            if (!json.ok) throw new Error(json.error);
            const filas = json.data || [];
            filas.forEach((m) => { st.elegir.filas[m.clave] = m; });
            tb.innerHTML = filas.length ? filas.map((m) => `
                <tr role="button" onclick="CBX_toggleElegir('${esc(m.clave)}', event)" class="${m.mismo_monto ? 'table-success' : ''}">
                    <td><input type="checkbox" class="form-check-input" data-clave="${esc(m.clave)}" ${st.elegir.seleccion[m.clave] !== undefined ? 'checked' : ''}></td>
                    <td class="text-nowrap">${fecha(m.fecha)}</td>
                    <td class="fw-semibold">${esc(m.comprobante)}</td>
                    <td>${esc(m.tipo)}${m.numero_cheque ? ' N.º ' + esc(m.numero_cheque) : ''}${m.fecha_banco ? `<div class="text-muted">F. banco ${fecha(m.fecha_banco)}</div>` : ''}</td>
                    <td class="text-truncate" style="max-width:260px">${esc(m.tercero)}<div class="text-muted text-truncate">${esc(m.glosa)}</div></td>
                    <td class="text-end text-nowrap ${m.monto < 0 ? 'text-danger' : 'text-success'}">${money(m.monto)}</td>
                </tr>`).join('') : '<tr><td colspan="6" class="text-center text-muted py-3">No hay movimientos disponibles en ese sentido. Si falta registrar el cobro o pago, regístrelo en Ingresos/Egresos y pulse «Volver a proponer».</td></tr>';
        } catch (e) {
            tb.innerHTML = `<tr><td colspan="6" class="text-danger small">${esc(e.message)}</td></tr>`;
        }
        actualizarSuma();
    }

    window.CBX_toggleElegir = function (clave, ev) {
        const fila = st.elegir.filas[clave];
        if (!fila) return;
        if (st.elegir.seleccion[clave] !== undefined) {
            delete st.elegir.seleccion[clave];
        } else {
            st.elegir.seleccion[clave] = fila.monto;
        }
        const chk = document.querySelector(`#cbx-tbody-elegir input[data-clave="${CSS.escape(clave)}"]`);
        if (chk) chk.checked = st.elegir.seleccion[clave] !== undefined;
        actualizarSuma();
    };

    function actualizarSuma() {
        const suma = Math.round(Object.values(st.elegir.seleccion).reduce((a, b) => a + Number(b), 0) * 100) / 100;
        const dif = Math.round((st.elegir.objetivo - suma) * 100) / 100;
        $('cbx-elegir-suma').textContent = money(suma);
        const n = Object.keys(st.elegir.seleccion).length;
        $('cbx-elegir-diferencia').innerHTML = n === 0 ? ''
            : (Math.abs(dif) < 0.005 ? '<span class="text-success"><i class="bi bi-check-circle"></i> cuadra</span>' : `<span class="text-danger">falta ${money(dif)}</span>`);
        $('cbx-btn-elegir').disabled = !(n > 0 && Math.abs(dif) < 0.005);
    }

    window.CBX_guardarEleccion = async function () {
        const origenes = Object.keys(st.elegir.seleccion).map((k) => {
            const [origen_tipo, origen_id] = k.split(':');
            return { origen_tipo, origen_id: parseInt(origen_id, 10) };
        });
        const btn = $('cbx-btn-elegir');
        btn.disabled = true;
        const ok = await window.CBX_accion('cruzar', st.elegir.idLinea, { origenes });
        if (ok) bootstrap.Modal.getInstance($('modalExtractoElegirCB'))?.hide();
        else btn.disabled = false;
    };

    // ── 4. Registrar como egreso / ingreso (fase 2) ─────────────────────────

    function actualizarSeleccionBanco() {
        const btn = $('cbx-btn-registrar-sel');
        if (btn) {
            btn.disabled = st.selBanco.size === 0;
            btn.innerHTML = `<i class="bi bi-journal-plus me-1"></i> Registrar marcadas${st.selBanco.size ? ` (${st.selBanco.size})` : ''}`;
        }
        const todos = $('cbx-chk-banco-todos');
        const chks = document.querySelectorAll('#cbx-tbody-banco .cbx-chk-banco');
        if (todos) {
            todos.disabled = chks.length === 0;
            todos.checked = chks.length > 0 && st.selBanco.size === chks.length;
        }
    }

    window.CBX_quitar = async function (idLinea) {
        const l = st.detalle.lineas.find((x) => x.id === idLinea);
        const creados = (l?.cruces || []).filter((c) => c.documento_creado);
        if (creados.length) {
            const nums = creados.map((c) => c.mov?.comprobante || '').filter(Boolean).join(', ');
            const r = await Swal.fire({
                icon: 'warning',
                title: 'Quitar el cruce',
                html: `El documento <strong>${esc(nums)}</strong> se registró desde esta carga y <strong>seguirá registrado</strong> (con su asiento). Si no corresponde, anúlelo en ${l.monto < 0 ? 'Egresos' : 'Ingresos'}.`,
                showCancelButton: true,
                confirmButtonText: 'Quitar el cruce',
                cancelButtonText: 'Cancelar',
            });
            if (!r.isConfirmed) return;
        }
        await window.CBX_accion('quitar', idLinea);
    };

    window.CBX_abrirRegistrar = async function (idLinea) {
        if (st.enCurso) return;
        const ids = idLinea ? [idLinea] : Array.from(st.selBanco);
        const lineas = st.detalle.lineas.filter((l) => ids.includes(l.id));
        if (!lineas.length) return;
        const salidas = lineas.filter((l) => l.monto < 0).length;
        if (salidas && salidas !== lineas.length) {
            error('Elija líneas del mismo tipo', 'Las salidas se registran como egresos y las entradas como ingresos: márquelas por separado.');
            return;
        }
        const sentido = salidas ? 'egreso' : 'ingreso';
        st.reg.lineas = lineas;
        st.reg.sentido = sentido;

        let datos;
        try {
            const json = await getJson('extractoRegistroDatosAjax', { id_extracto: st.idExtracto, sentido });
            if (!json.ok) throw new Error(json.error);
            datos = json.data;
        } catch (e) {
            error('No se puede registrar', e.message);
            return;
        }
        if (!datos.puntos.length) {
            error('Falta la serie', `No hay ninguna serie con el secuencial de ${sentido === 'egreso' ? 'Egresos' : 'Ingresos'} configurado. Configúrelo en Empresa → Secuenciales.`);
            return;
        }
        if (!datos.conceptos.length) {
            error('Falta el concepto', `No hay un concepto general de ${sentido === 'egreso' ? 'egreso' : 'ingreso'} activo (p. ej. «Comisiones bancarias» o «Intereses ganados»). Créelo en la configuración de opciones de ingresos y egresos.`);
            return;
        }
        st.reg.conceptos = datos.conceptos;
        const pref = datos.preferido || {};
        const total = lineas.reduce((a, l) => a + Math.abs(l.monto), 0);

        $('cbx-reg-titulo').textContent = sentido === 'egreso' ? 'Registrar como egreso' : 'Registrar como ingreso';
        $('cbx-reg-resumen').innerHTML = lineas.length === 1
            ? `<strong>${fecha(lineas[0].fecha)}</strong> · ${esc(lineas[0].descripcion)} · <strong class="${lineas[0].monto < 0 ? 'text-danger' : 'text-success'}">${money(lineas[0].monto)}</strong>`
            : `<strong>${lineas.length}</strong> líneas del banco por <strong>${money(sentido === 'egreso' ? -total : total)}</strong>: se crea un ${sentido} por cada una.`;
        $('cbx-reg-punto').innerHTML = datos.puntos.map((p) => `<option value="${p.id}">${esc(p.texto)}</option>`).join('');
        if (pref.id_punto && datos.puntos.some((p) => p.id === Number(pref.id_punto))) $('cbx-reg-punto').value = String(pref.id_punto);
        $('cbx-reg-concepto').innerHTML = (datos.conceptos.length > 1 ? '<option value="">— Elija —</option>' : '')
            + datos.conceptos.map((c) => `<option value="${c.id}">${esc(c.nombre)}</option>`).join('');
        if (pref.id_concepto && datos.conceptos.some((c) => c.id === Number(pref.id_concepto))) $('cbx-reg-concepto').value = String(pref.id_concepto);
        mostrarCuentaConcepto();

        document.querySelectorAll('#modalExtractoRegistrarCB .cbx-reg-egreso').forEach((e) => { e.style.display = sentido === 'egreso' ? '' : 'none'; });
        document.querySelectorAll('#modalExtractoRegistrarCB .cbx-reg-ingreso').forEach((e) => { e.style.display = sentido === 'ingreso' ? '' : 'none'; });
        fijarProveedor(pref.id_proveedor && pref.proveedor ? { id: pref.id_proveedor, nombre: pref.proveedor } : null);
        $('cbx-reg-recibo').value = pref.recibo_de || '';
        $('cbx-reg-observacion').value = '';
        $('cbx-btn-registrar').disabled = false;
        bootstrap.Modal.getOrCreateInstance($('modalExtractoRegistrarCB')).show();
    };

    function mostrarCuentaConcepto() {
        const c = st.reg.conceptos.find((x) => String(x.id) === $('cbx-reg-concepto').value);
        $('cbx-reg-cuenta').innerHTML = !c ? ''
            : (c.cuenta ? `Cuenta contable: ${esc(c.cuenta)}` : '<span class="text-warning-emphasis"><i class="bi bi-exclamation-triangle me-1"></i>Este concepto no tiene cuenta contable: el documento se registra pero su asiento no se genera hasta configurarla.</span>');
    }

    function fijarProveedor(p) {
        $('cbx-reg-id-proveedor').value = p ? p.id : '';
        $('cbx-reg-proveedor').value = p ? p.nombre : '';
        $('cbx-reg-proveedor-lista').classList.add('d-none');
    }

    async function buscarProveedores() {
        const lista = $('cbx-reg-proveedor-lista');
        try {
            const json = await getJson('extractoProveedoresAjax', { q: $('cbx-reg-proveedor').value.trim() });
            if (!json.ok) throw new Error(json.error);
            const filas = json.data || [];
            lista.innerHTML = filas.length
                ? filas.map((p) => `<button type="button" class="list-group-item list-group-item-action py-1 small" data-id="${p.id}" data-nombre="${esc(p.nombre)}">${esc(p.nombre)}<span class="text-muted ms-2">${esc(p.identificacion)}</span></button>`).join('')
                : '<div class="list-group-item small text-muted py-1">Sin resultados. Cree el banco como proveedor en Proveedores.</div>';
            lista.classList.remove('d-none');
        } catch (e) {
            lista.innerHTML = `<div class="list-group-item small text-danger py-1">${esc(e.message)}</div>`;
            lista.classList.remove('d-none');
        }
    }

    window.CBX_registrar = async function () {
        if (st.reg.enCurso) return;
        const datos = {
            id_punto: $('cbx-reg-punto').value,
            id_concepto: $('cbx-reg-concepto').value,
            id_proveedor: $('cbx-reg-id-proveedor').value,
            recibo_de: $('cbx-reg-recibo').value.trim(),
            observacion: $('cbx-reg-observacion').value.trim(),
        };
        if (!datos.id_concepto) { error('Falta el concepto', 'Elija el concepto.'); return; }
        if (st.reg.sentido === 'egreso' && !datos.id_proveedor) { error('Falta el proveedor', 'Elija el proveedor de la lista (normalmente, el propio banco).'); return; }
        if (st.reg.sentido === 'ingreso' && !datos.recibo_de) { error('Falta «Recibido de»', 'Indique de quién se recibe (normalmente, el propio banco).'); return; }

        st.reg.enCurso = true;
        const btn = $('cbx-btn-registrar');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Registrando…';
        let cerrar = false;
        try {
            const json = await postJson('extractoRegistrarAjax', {
                id_extracto: st.idExtracto,
                sentido: st.reg.sentido,
                lineas: st.reg.lineas.map((l) => l.id),
                datos,
            });
            if (!json.ok) {
                error('No se pudo registrar', json.error);
                return;
            }
            const r = json.data;
            cerrar = r.registradas.length > 0;
            r.registradas.forEach((x) => st.selBanco.delete(x.id_linea));
            const doc = r.sentido === 'egreso' ? 'Egreso' : 'Ingreso';
            let html = r.registradas.length
                ? `<div class="text-start small"><strong>${r.registradas.length}</strong> registrado(s) y cruzado(s):<ul class="mb-1">${r.registradas.map((x) => `<li>${doc} ${esc(x.numero)} · ${money(x.monto)}</li>`).join('')}</ul></div>`
                : '';
            if (r.errores.length) {
                html += `<div class="text-start small text-danger"><strong>${r.errores.length}</strong> no se registraron:<ul class="mb-0">${r.errores.map((x) => `<li>${fecha(x.fecha)} · ${money(x.monto)}: ${esc(x.error)}</li>`).join('')}</ul></div>`;
            }
            Swal.fire({ icon: r.errores.length ? (r.registradas.length ? 'warning' : 'error') : 'success', title: r.errores.length ? 'Registro parcial' : 'Registrado', html });
        } catch (e) {
            error('No se pudo registrar', e.message);
        } finally {
            st.reg.enCurso = false;
            btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Registrar';
            // Tras crear documentos no se reactiva: la ventana se cierra y se recarga el cruce (§8).
            if (cerrar) {
                bootstrap.Modal.getInstance($('modalExtractoRegistrarCB'))?.hide();
            } else {
                btn.disabled = false;
            }
            await recargar();
        }
    };
    document.addEventListener('DOMContentLoaded', () => {
        // Submodal sobre la ventana del cruce: por encima de la regla global de z-index (5060).
        ['modalExtractoElegirCB', 'modalExtractoRegistrarCB'].forEach((idModal) => {
            const el = $(idModal);
            el?.addEventListener('show.bs.modal', () => {
                el.style.setProperty('z-index', '5080', 'important');
                setTimeout(() => {
                    const fondos = document.querySelectorAll('.modal-backdrop');
                    fondos[fondos.length - 1]?.style.setProperty('z-index', '5075', 'important');
                }, 0);
            });
        });

        $('cbx-tbody-banco')?.addEventListener('change', (ev) => {
            const chk = ev.target.closest('.cbx-chk-banco');
            if (!chk) return;
            const id = parseInt(chk.dataset.id, 10);
            if (chk.checked) st.selBanco.add(id); else st.selBanco.delete(id);
            actualizarSeleccionBanco();
        });
        $('cbx-chk-banco-todos')?.addEventListener('change', (ev) => {
            document.querySelectorAll('#cbx-tbody-banco .cbx-chk-banco').forEach((c) => {
                c.checked = ev.target.checked;
                const id = parseInt(c.dataset.id, 10);
                if (c.checked) st.selBanco.add(id); else st.selBanco.delete(id);
            });
            actualizarSeleccionBanco();
        });

        $('cbx-reg-concepto')?.addEventListener('change', mostrarCuentaConcepto);
        const prov = $('cbx-reg-proveedor');
        prov?.addEventListener('input', () => {
            $('cbx-reg-id-proveedor').value = '';
            clearTimeout(st.reg.timerProv);
            st.reg.timerProv = setTimeout(buscarProveedores, 300);
        });
        prov?.addEventListener('focus', () => { if (!$('cbx-reg-id-proveedor').value) buscarProveedores(); });
        // Con un proveedor elegido, Retroceso o Supr limpian toda la selección de una vez (CLAUDE.md §9).
        prov?.addEventListener('keydown', (ev) => {
            if ((ev.key === 'Backspace' || ev.key === 'Delete') && $('cbx-reg-id-proveedor').value) {
                ev.preventDefault();
                fijarProveedor(null);
            }
        });
        $('cbx-reg-proveedor-lista')?.addEventListener('mousedown', (ev) => {
            const b = ev.target.closest('[data-id]');
            if (!b) return;
            ev.preventDefault();
            fijarProveedor({ id: b.dataset.id, nombre: b.dataset.nombre });
        });
        prov?.addEventListener('blur', () => setTimeout(() => $('cbx-reg-proveedor-lista').classList.add('d-none'), 150));
        $('cbx-elegir-buscar')?.addEventListener('input', () => {
            clearTimeout(st.elegir.timer);
            st.elegir.timer = setTimeout(buscarCandidatos, 300);
        });
    });
})();
