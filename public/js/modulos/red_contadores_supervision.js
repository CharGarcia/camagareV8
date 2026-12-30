/**
 * Red Contable — supervisión de CMG (postulaciones y miembros).
 *
 * Listado con pestañas (Postulaciones / Miembros / Rechazados / Todos), buscador estándar,
 * orden múltiple, paginación y exportaciones; ficha del contador con las decisiones
 * (aprobar con un nivel, rechazar, suspender, reactivar, cambiar el nivel).
 *
 * Depende de window.RCS_CFG (lo inyecta la vista).
 */
(function () {
    'use strict';

    const CFG = window.RCS_CFG;
    const MODULO_PREF = 'red_contadores_supervision';

    let sorter = null;
    let modal = null;
    let miembro = null;
    let ocupado = false;

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const $ = (id) => document.getElementById(id);

    function aviso(json) {
        Swal.fire('No se pudo completar', (json && json.mensaje) || 'Error desconocido.', 'error');
    }

    // ─── Listado ────────────────────────────────────────────────────────────────

    window.currentSorts = CFG.sorts || [];
    let vista = CFG.vista;

    async function buscar(page = 1) {
        const term = $('rcs-buscar').value.trim();
        const orden = window.CMG_ordenParam ? window.CMG_ordenParam(window.currentSorts) : '';
        const tbody = $('tbodyRcs');
        tbody.classList.add('fm-cargando-target');
        try {
            const qs = `vista=${encodeURIComponent(vista)}&b=${encodeURIComponent(term)}&page=${page}&orden=${encodeURIComponent(orden)}`;
            const res = await fetch(`${CFG.url}/searchAjax?${qs}`);
            const data = await res.json();
            if (!data.ok) { aviso(data); return; }
            window.currentPage = page;
            tbody.innerHTML = data.rows;
            $('paginationContainer').innerHTML = data.pagination;
            $('paginationInfo').textContent = data.info;
            $('btnExportPdf').href = data.pdf_url;
            $('btnExportExcel').href = data.excel_url;
            pintarConteos(data.conteos || {});
            if (sorter) sorter.refreshIcons();
            history.replaceState(null, '', `${location.pathname}?vista=${encodeURIComponent(vista)}`);
        } catch (e) {
            console.error(e);
        } finally {
            tbody.classList.remove('fm-cargando-target');
        }
    }
    window.RCS_pagina = (n) => buscar(n);
    window.RCS_buscar = (n = 1) => buscar(n);

    function pintarConteos(conteos) {
        document.querySelectorAll('#rcs-vistas [data-conteo]').forEach(b => {
            b.textContent = conteos[b.dataset.conteo] ?? 0;
        });
    }

    function elegirVista(nueva) {
        vista = nueva;
        document.querySelectorAll('#rcs-vistas .nav-link').forEach(a => {
            const activa = a.dataset.vista === vista;
            a.classList.toggle('active', activa);
            const b = a.querySelector('[data-conteo]');
            if (b) b.className = 'badge rounded-pill ms-1 ' + (activa ? 'bg-primary bg-opacity-10 text-primary' : 'bg-secondary bg-opacity-10 text-secondary');
        });
        buscar(1);
    }

    // ─── Ficha ─────────────────────────────────────────────────────────────────

    const mostrar = (id, si) => $(id).classList.toggle('d-none', !si);
    const txt = (id, v) => { $(id).textContent = (v === null || v === undefined || v === '') ? '—' : String(v); };

    function pintar(m) {
        miembro = m;
        $('rcs-id').value = m.id;
        txt('rcs-nombre', m.nombres);
        $('rcs-estado').innerHTML = m.estado_badge;   // HTML armado en el servidor (escapado)
        txt('rcs-cedula', m.cedula);
        txt('rcs-ruc', m.ruc ? m.ruc + (m.ruc_verificado ? ' · verificado en el SRI' : ' · sin verificar en el SRI') : '');
        $('rcs-ruc').classList.toggle('text-danger', !!m.ruc && !m.ruc_verificado);
        txt('rcs-obligado', m.obligado_contabilidad === 'SI' ? 'Sí' : (m.obligado_contabilidad === 'NO' ? 'No' : ''));
        txt('rcs-direccion', m.direccion);
        txt('rcs-correo', m.correo);
        txt('rcs-telefono', m.telefono);
        txt('rcs-ciudad', m.ciudad);
        txt('rcs-titulo', m.titulo);
        txt('rcs-registro', m.registro_profesional);
        txt('rcs-anios', m.anios_experiencia);
        txt('rcs-conoce', m.conoce_camagare ? 'Sí, ya lo usa' : 'No');
        txt('rcs-origen', m.origen_txt);
        txt('rcs-especialidades', m.especialidades);
        txt('rcs-experiencia', m.experiencia);
        txt('rcs-fecha', m.fecha);
        txt('rcs-verificado', m.verificado);
        txt('rcs-acuerdo', m.acuerdo);
        txt('rcs-aprobadas', m.aprobadas);
        txt('rcs-cuenta', !m.tiene_cuenta
            ? (m.estado === 'postulante' ? 'Se crea o enlaza al aprobar' : 'Sin cuenta')
            : (m.cuenta_solo_red ? 'Cuenta solo de la Red' : 'Usuario del sistema'));
        txt('rcs-resuelto', m.resuelto);
        mostrar('rcs-wrap-resuelto', !!m.resuelto);
        $('rcs-motivo').textContent = m.motivo ? 'Motivo: ' + m.motivo : '';
        mostrar('rcs-motivo', !!m.motivo);
        txt('rcs-solicitado', m.nivel_solicitado_txt || '—');
        const desc = CFG.nivelesDesc[m.nivel_solicitado] || '';
        txt('rcs-nivel-desc', desc);
        mostrar('rcs-wrap-nivel-desc', !!desc && m.estado === 'postulante');
        // Al aprobar se propone el nivel al que aspira; el supervisor puede cambiarlo.
        $('rcs-nivel').value = m.estado === 'postulante' && m.nivel_solicitado ? m.nivel_solicitado : m.nivel;

        const d = CFG.puedeDecidir;
        const postulante = m.estado === 'postulante';
        const aprobado = m.estado === 'aprobado';
        mostrar('rcs-btn-rechazar', d && postulante);
        mostrar('rcs-btn-aprobar', d && postulante);
        mostrar('rcs-btn-suspender', d && aprobado);
        mostrar('rcs-btn-nivel', d && aprobado);
        mostrar('rcs-wrap-nivel', d && (postulante || aprobado));
        mostrar('rcs-btn-reactivar', d && m.estado === 'suspendido');
    }

    async function abrir(id) {
        try {
            const res = await fetch(`${CFG.url}/getMiembroAjax?id=${encodeURIComponent(id)}`);
            const json = await res.json();
            if (!json.ok) { aviso(json); return; }
            pintar(json.miembro);
            modal.show();
        } catch (e) {
            Swal.fire('Error de conexión', 'No se pudo contactar al servidor.', 'error');
        }
    }
    window.RCS_abrir = abrir;

    /** Envía una decisión. La bandera `ocupado` va antes del primer await (§8). */
    async function decidir(accion, extra, boton) {
        if (!miembro || ocupado) return;
        ocupado = true;
        if (boton) boton.disabled = true;
        try {
            const fd = new FormData();
            fd.append('id', miembro.id);
            Object.entries(extra || {}).forEach(([k, v]) => fd.append(k, v));
            const res = await fetch(`${CFG.url}/${accion}`, { method: 'POST', body: fd });
            const json = await res.json();
            if (!json.ok) { aviso(json); return; }
            if (json.miembro) pintar(json.miembro);
            Swal.fire({ icon: 'success', title: json.mensaje, timer: 2600, showConfirmButton: false });
            buscar(window.currentPage || 1);
        } catch (e) {
            Swal.fire('Error de conexión', 'No se pudo contactar al servidor.', 'error');
        } finally {
            ocupado = false;
            if (boton) boton.disabled = false;
        }
    }

    async function conMotivo(titulo, confirmar, placeholder) {
        const r = await Swal.fire({
            icon: 'warning',
            title: titulo,
            input: 'textarea',
            inputLabel: 'Motivo (nota interna, el contador no lo ve)',
            inputPlaceholder: placeholder,
            showCancelButton: true,
            confirmButtonText: confirmar,
            cancelButtonText: 'Volver',
            confirmButtonColor: '#dc3545',
            inputValidator: (v) => (!v || v.trim().length < 5) ? 'Escribe el motivo.' : undefined
        });
        return r.isConfirmed ? r.value : null;
    }

    async function aprobar() {
        if (!miembro) return;
        const sel = $('rcs-nivel');
        const nivel = sel.value;
        const etiqueta = sel.options[sel.selectedIndex] ? sel.options[sel.selectedIndex].text : nivel;
        const r = await Swal.fire({
            icon: 'question',
            title: `¿Aprobar a ${esc(miembro.nombres)}?`,
            html: `Entra a la Red como <strong>${esc(etiqueta)}</strong>.<br>`
                + (miembro.tiene_cuenta ? 'Se usará su usuario del sistema.' : 'Si su cédula no es usuario del sistema, se le crea una cuenta solo de la Red y recibe un correo para crear su contraseña.'),
            showCancelButton: true,
            confirmButtonText: 'Sí, aprobar',
            cancelButtonText: 'Volver'
        });
        if (r.isConfirmed) decidir('aprobarAjax', { nivel }, $('rcs-btn-aprobar'));
    }

    async function rechazar() {
        if (!miembro) return;
        const motivo = await conMotivo(`¿Rechazar a ${esc(miembro.nombres)}?`, 'Sí, rechazar', 'Ej.: experiencia insuficiente en tributación');
        if (motivo !== null) decidir('rechazarAjax', { motivo }, $('rcs-btn-rechazar'));
    }

    async function suspender() {
        if (!miembro) return;
        const motivo = await conMotivo(`¿Suspender a ${esc(miembro.nombres)}?`, 'Sí, suspender', 'Ej.: incumplió el acuerdo de confidencialidad');
        if (motivo !== null) decidir('suspenderAjax', { motivo }, $('rcs-btn-suspender'));
    }

    // ─── Arranque ───────────────────────────────────────────────────────────────

    document.addEventListener('DOMContentLoaded', () => {
        modal = new bootstrap.Modal($('modalRedMiembro'));
        window.currentPage = CFG.page || 1;

        document.querySelectorAll('#rcs-vistas .nav-link').forEach(a => {
            a.addEventListener('click', (e) => { e.preventDefault(); if (a.dataset.vista !== vista) elegirVista(a.dataset.vista); });
        });
        $('rcs-btn-aprobar').addEventListener('click', aprobar);
        $('rcs-btn-rechazar').addEventListener('click', rechazar);
        $('rcs-btn-suspender').addEventListener('click', suspender);
        $('rcs-btn-reactivar').addEventListener('click', () => decidir('reactivarAjax', {}, $('rcs-btn-reactivar')));
        $('rcs-btn-nivel').addEventListener('click', () => decidir('nivelAjax', { nivel: $('rcs-nivel').value }, $('rcs-btn-nivel')));

        if (typeof window.CMG_initSort === 'function') {
            sorter = window.CMG_initSort(MODULO_PREF, (col, dir, sorts) => {
                window.currentSorts = sorts;
                buscar(1);
            }, { sorts: window.currentSorts, multi: true });
        }
    });
})();
