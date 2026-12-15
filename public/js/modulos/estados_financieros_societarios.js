/**
 * Estados Financieros › Datos societarios (Presentación Supercias, Fase 1).
 * Ficha de la compañía, socios/accionistas y administradores de la empresa activa.
 * Vista: app/views/modulos/estados_financieros/modal_datos_societarios.php.
 * Endpoints: {ruta}/getDatosSocietariosAjax, guardarDatosSocietariosAjax, guardarSocioAjax,
 * eliminarSocioAjax, guardarAdministradorAjax, eliminarAdministradorAjax.
 */
(function () {
    if (window.__CMG_dsSocietarios) return;
    window.__CMG_dsSocietarios = true;

    const modalEl = document.getElementById('modalDatosSocietarios');
    if (!modalEl) return;

    const URL_BASE = modalEl.dataset.url;
    const PUEDE = {
        crear: modalEl.dataset.crear === '1',
        actualizar: modalEl.dataset.actualizar === '1',
        eliminar: modalEl.dataset.eliminar === '1',
    };
    const CAT = window.DS_CATALOGOS || { cargos: {}, estados: {} };
    const CAMPOS_FICHA = ['tipo_compania', 'expediente_supercias', 'capital_suscrito', 'capital_pagado', 'valor_nominal',
        'fecha_constitucion', 'fecha_inscripcion_rm', 'plazo_duracion_anios', 'objeto_social', 'marco_contable',
        'correo_representante', 'correo_contador', 'observaciones'];
    const CAMPOS_SOCIO = ['tipo_identificacion', 'identificacion', 'nombre', 'tipo_persona', 'nacionalidad', 'capital',
        'numero_acciones', 'correo', 'telefono', 'fecha_ingreso', 'estado'];
    const CAMPOS_ADMIN = ['cargo', 'cargo_detalle', 'tipo_identificacion', 'identificacion', 'nombre', 'nacionalidad',
        'correo', 'fecha_nombramiento', 'periodo_anios', 'fecha_inscripcion_rm', 'estado'];

    let datos = { ficha: null, socios: [], administradores: [], avisos: [] };
    let guardando = false;

    const $ = id => document.getElementById(id);
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const dinero = v => (v === null || v === undefined || v === '') ? '' :
        Number(v).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const fecha = v => { if (!v) return ''; const [a, m, d] = String(v).substring(0, 10).split('-'); return `${d}-${m}-${a}`; };
    const fechaHora = v => {
        if (!v) return '';
        const s = String(v).replace('T', ' ');
        return fecha(s.substring(0, 10)) + (s.length >= 19 ? ' ' + s.substring(11, 19) : '');
    };
    const aviso = (icono, texto) => (window.Swal ? Swal.fire({ icon: icono, text: texto, target: modalEl }) : alert(texto));

    async function pedir(accion, cuerpo = null) {
        const opts = cuerpo ? { method: 'POST', body: cuerpo } : {};
        opts.headers = { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' };
        const r = await fetch(`${URL_BASE}/${accion}`, opts);
        let j;
        try { j = await r.json(); } catch (e) { throw new Error('Respuesta inesperada del servidor.'); }
        if (!j.success) throw new Error(j.error || j.mensaje || 'No se pudo completar la operación.');
        return j;
    }

    // ── Abrir y cargar ─────────────────────────────────────────────────────
    window.DS_abrir = async function () {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        DS_cerrarForm('socio');
        DS_cerrarForm('admin');
        $('ds-avisos').innerHTML = '<div class="text-muted small"><span class="spinner-border spinner-border-sm me-1"></span>Cargando…</div>';
        try {
            const j = await pedir('getDatosSocietariosAjax');
            if (j.sin_tablas) {
                $('ds-avisos').innerHTML = '<div class="alert alert-warning py-2 small mb-0"><i class="bi bi-database-exclamation me-1"></i>'
                    + 'Falta aplicar en la base de datos el script <code>database/2026-12-15_datos_societarios.sql</code>.</div>';
                modalEl.querySelectorAll('.tab-content input, .tab-content select, .tab-content textarea, .tab-content button, #ds-btn-compania, #ds-pane-socios > div > button, #ds-pane-admin > div > button')
                    .forEach(el => { el.disabled = true; });
                return;
            }
            pintar(j.data);
        } catch (e) {
            $('ds-avisos').innerHTML = `<div class="alert alert-danger py-2 small mb-0">${esc(e.message)}</div>`;
        }
    };

    function pintar(d) {
        datos = d || datos;
        pintarAvisos();
        pintarFicha();
        pintarSocios();
        pintarAdmins();
    }

    function pintarAvisos() {
        const av = datos.avisos || [];
        $('ds-avisos').innerHTML = av.length
            ? '<div class="alert alert-warning py-2 small mb-0"><i class="bi bi-exclamation-triangle me-1"></i>' + av.map(esc).join('<br>') + '</div>'
            : '';
    }

    function pintarFicha() {
        const f = datos.ficha || {};
        CAMPOS_FICHA.forEach(c => { const el = $('ds-' + c); if (el) el.value = f[c] ?? ''; });
        $('ds-requiere_comisario').checked = f.requiere_comisario === true || f.requiere_comisario === 't' || f.requiere_comisario === 1;
        const soloLectura = !PUEDE.actualizar;
        $('ds-form-compania').querySelectorAll('input, select, textarea').forEach(el => { el.disabled = soloLectura; });
        $('ds-compania-auditoria').textContent = f.id
            ? (f.updated_at ? `Última modificación: ${fechaHora(f.updated_at)}` : `Registrado: ${fechaHora(f.created_at)}`)
            : 'Aún no se han guardado los datos de la compañía.';
    }

    function badgeEstado(e) {
        return e === 'activo'
            ? '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Activo</span>'
            : '<span class="badge bg-secondary bg-opacity-10 text-secondary border">Inactivo</span>';
    }

    function botonesFila(tipo, id) {
        let h = '';
        if (PUEDE.actualizar) h += `<button type="button" class="btn btn-sm btn-link p-0 me-2" title="Editar" onclick="DS_editar('${tipo}', ${id})"><i class="bi bi-pencil-square"></i></button>`;
        if (PUEDE.eliminar) h += `<button type="button" class="btn btn-sm btn-link text-danger p-0" title="Eliminar" onclick="DS_eliminar('${tipo}', ${id})"><i class="bi bi-trash"></i></button>`;
        return h;
    }

    function pintarSocios() {
        const lista = datos.socios || [];
        $('ds-badge-socios').textContent = lista.filter(s => s.estado === 'activo').length;
        $('ds-total-capital').textContent = dinero(datos.capital_socios || 0);
        $('ds-tbody-socios').innerHTML = lista.length ? lista.map(s => `
            <tr data-anulado="0" class="${s.estado === 'activo' ? '' : 'text-muted'}">
                <td>${esc(s.identificacion)}</td>
                <td class="ds-nombre">${esc(s.nombre)}</td>
                <td>${esc(s.nacionalidad || '')}</td>
                <td class="text-end">${dinero(s.capital)}</td>
                <td class="text-end">${s.porcentaje === null ? '' : Number(s.porcentaje).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 4 }) + ' %'}</td>
                <td class="text-end">${s.numero_acciones === null ? '' : dinero(s.numero_acciones)}</td>
                <td>${esc(s.correo || '')}</td>
                <td class="text-center">${badgeEstado(s.estado)}</td>
                <td class="text-center">${botonesFila('socio', s.id)}</td>
            </tr>`).join('')
            : '<tr><td colspan="9" class="text-center text-muted py-3">Sin socios registrados.</td></tr>';
    }

    function pintarAdmins() {
        const lista = datos.administradores || [];
        $('ds-badge-admin').textContent = lista.filter(a => a.estado === 'activo').length;
        $('ds-tbody-admin').innerHTML = lista.length ? lista.map(a => {
            const cargo = a.cargo === 'OTRO' ? (a.cargo_detalle || 'Otro') : (CAT.cargos[a.cargo] || a.cargo);
            const rep = (a.es_representante_legal === true || a.es_representante_legal === 't')
                ? ' <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25" title="Representante legal">Rep. legal</span>' : '';
            return `
            <tr data-anulado="0" class="${a.estado === 'activo' ? '' : 'text-muted'}">
                <td>${esc(cargo)}${rep}</td>
                <td>${esc(a.identificacion)}</td>
                <td class="ds-nombre">${esc(a.nombre)}</td>
                <td>${esc(a.correo || '')}</td>
                <td>${fecha(a.fecha_nombramiento)}</td>
                <td class="text-center">${a.periodo_anios ? esc(a.periodo_anios) + ' años' : ''}</td>
                <td>${fecha(a.fecha_inscripcion_rm)}</td>
                <td class="text-center">${badgeEstado(a.estado)}</td>
                <td class="text-center">${botonesFila('admin', a.id)}</td>
            </tr>`;
        }).join('')
            : '<tr><td colspan="9" class="text-center text-muted py-3">Sin administradores registrados.</td></tr>';
    }

    // ── Compañía ───────────────────────────────────────────────────────────
    window.DS_guardarCompania = async function () {
        if (guardando || !PUEDE.actualizar) return;
        guardando = true;
        const btn = $('ds-btn-compania');
        if (btn) btn.disabled = true;
        try {
            const fd = new FormData($('ds-form-compania'));
            fd.set('requiere_comisario', $('ds-requiere_comisario').checked ? '1' : '0');
            const j = await pedir('guardarDatosSocietariosAjax', fd);
            pintar(j.data);
            aviso('success', j.mensaje);
        } catch (e) {
            aviso('error', e.message);
        } finally {
            guardando = false;
            if (btn) btn.disabled = false;
        }
    };

    // ── Socios y administradores (formulario en línea) ─────────────────────
    function llenarForm(tipo, reg) {
        const campos = tipo === 'socio' ? CAMPOS_SOCIO : CAMPOS_ADMIN;
        const form = $(`ds-form-${tipo}`);
        form.reset();
        $(`ds-${tipo}-id`).value = reg ? reg.id : 0;
        campos.forEach(c => {
            const el = $(`ds-${tipo}-${c}`);
            if (el && reg && reg[c] !== null && reg[c] !== undefined) el.value = reg[c];
        });
        if (tipo === 'admin') {
            $('ds-admin-es_representante_legal').checked = !!reg && (reg.es_representante_legal === true || reg.es_representante_legal === 't');
            DS_cargoCambio();
        }
        form.classList.remove('d-none');
        $(`ds-${tipo}-identificacion`).focus();
    }

    window.DS_nuevoSocio = () => { if (PUEDE.crear) llenarForm('socio', null); };
    window.DS_nuevoAdmin = () => { if (PUEDE.crear) llenarForm('admin', null); };

    window.DS_editar = function (tipo, id) {
        const lista = tipo === 'socio' ? datos.socios : datos.administradores;
        const reg = (lista || []).find(r => Number(r.id) === Number(id));
        if (reg) llenarForm(tipo, reg);
    };

    window.DS_cerrarForm = function (tipo) {
        const form = $(`ds-form-${tipo}`);
        if (!form) return;
        form.reset();
        $(`ds-${tipo}-id`).value = 0;
        form.classList.add('d-none');
    };

    window.DS_cargoCambio = function () {
        $('ds-admin-cargo-detalle-wrap').classList.toggle('d-none', $('ds-admin-cargo').value !== 'OTRO');
    };

    async function guardarDetalle(tipo) {
        if (guardando) return;
        const id = Number($(`ds-${tipo}-id`).value || 0);
        if (id > 0 ? !PUEDE.actualizar : !PUEDE.crear) return;
        guardando = true;
        const btn = $(`ds-btn-${tipo}`);
        btn.disabled = true;
        try {
            const fd = new FormData($(`ds-form-${tipo}`));
            if (tipo === 'admin') fd.set('es_representante_legal', $('ds-admin-es_representante_legal').checked ? '1' : '0');
            const j = await pedir(tipo === 'socio' ? 'guardarSocioAjax' : 'guardarAdministradorAjax', fd);
            // El formulario se cierra antes de reactivar el botón: un segundo clic no crea otro.
            DS_cerrarForm(tipo);
            pintar(j.data);
            aviso('success', j.mensaje);
        } catch (e) {
            aviso('error', e.message);
        } finally {
            guardando = false;
            btn.disabled = false;
        }
    }
    window.DS_guardarSocio = () => guardarDetalle('socio');
    window.DS_guardarAdmin = () => guardarDetalle('admin');

    window.DS_eliminar = async function (tipo, id) {
        if (!PUEDE.eliminar || guardando) return;
        const lista = tipo === 'socio' ? datos.socios : datos.administradores;
        const reg = (lista || []).find(r => Number(r.id) === Number(id));
        if (!reg) return;
        const quien = tipo === 'socio' ? 'el socio' : 'el administrador';
        const conf = window.Swal
            ? await Swal.fire({ icon: 'warning', title: '¿Eliminar?', text: `Se eliminará ${quien} ${reg.nombre}.`, showCancelButton: true,
                confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc3545', target: modalEl })
            : { isConfirmed: confirm(`¿Eliminar ${quien} ${reg.nombre}?`) };
        if (!conf.isConfirmed) return;
        guardando = true;
        try {
            const fd = new FormData();
            fd.set('id', id);
            const j = await pedir(tipo === 'socio' ? 'eliminarSocioAjax' : 'eliminarAdministradorAjax', fd);
            DS_cerrarForm(tipo);
            pintar(j.data);
        } catch (e) {
            aviso('error', e.message);
        } finally {
            guardando = false;
        }
    };

    // El botón «Guardar datos de la compañía» del pie solo aplica a la pestaña Compañía.
    modalEl.addEventListener('shown.bs.tab', e => {
        const btn = $('ds-btn-compania');
        if (btn) btn.classList.toggle('d-none', e.target.id !== 'ds-tab-compania');
    });
})();
