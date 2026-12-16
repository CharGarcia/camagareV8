/**
 * Asistente por WhatsApp — configuración de CaMaGaRe (/config/asistente-whatsapp).
 * El token CSRF lo adjunta public/js/csrf.js envolviendo fetch.
 */
(function () {
    'use strict';

    const URL_BASE = window.AW_URL;
    let guardando = false;

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => (
        { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
    ));

    function avisar(icono, titulo, texto) {
        if (typeof Swal !== 'undefined') {
            return Swal.fire({ icon: icono, title: titulo, text: texto || '', confirmButtonColor: '#198754' });
        }
        alert(titulo + (texto ? '\n\n' + texto : ''));
        return Promise.resolve();
    }

    async function enviar(accion, fd, recargar = true) {
        if (guardando) return null;
        guardando = true;
        try {
            const res = await (await fetch(`${URL_BASE}?action=${accion}`, { method: 'POST', body: fd })).json();
            if (!res.ok) { await avisar('error', 'No se pudo guardar', res.mensaje); return null; }
            if (typeof Swal !== 'undefined') {
                await Swal.fire({ icon: 'success', title: res.mensaje, timer: 1100, showConfirmButton: false });
            }
            if (recargar) location.reload();
            return res;
        } catch (e) {
            await avisar('error', 'Error de conexión', 'No se pudo guardar.');
            return null;
        } finally {
            guardando = false;
        }
    }

    window.AW_guardarConfig = function (idForm) {
        const form = document.getElementById(idForm);
        const fd = new FormData(form);
        if (form.querySelector('input[type=checkbox][name=pausado]')) {
            fd.set('pausado', form.querySelector('[name=pausado]').checked ? '1' : '0');
        }
        // Notas de voz (fase 4): apagado también se envía.
        if (form.querySelector('input[type=checkbox][name=voz_activa]')) {
            fd.set('voz_activa', form.querySelector('[name=voz_activa]').checked ? '1' : '0');
        }
        enviar('guardarConfig', fd);
    };

    // ── Paquetes de créditos (fase 4) ───────────────────────────────────────

    window.AW_guardarPaquetes = function () {
        const fd = new FormData();
        fd.append('paquetes', document.getElementById('aw-paquetes').value);
        enviar('guardarPaquetes', fd);
    };

    window.AW_acreditar = async function (btn) {
        const tr = btn.closest('tr');
        const creditos = tr.children[3].textContent.trim();
        const empresa = tr.querySelector('.fw-semibold')?.textContent || '';
        let nota = '';
        if (typeof Swal !== 'undefined') {
            const r = await Swal.fire({
                title: `¿Acreditar ${creditos} créditos?`, text: empresa,
                input: 'text', inputPlaceholder: 'Nota (p. ej. factura 001-001-… o transferencia)', inputAttributes: { maxlength: 200 },
                showCancelButton: true, confirmButtonText: 'Acreditar', cancelButtonText: 'Cancelar', confirmButtonColor: '#198754',
            });
            if (!r.isConfirmed) return;
            nota = r.value || '';
        } else if (!confirm(`¿Acreditar ${creditos} créditos a ${empresa}?`)) {
            return;
        }
        const fd = new FormData();
        fd.append('id', tr.dataset.solicitud);
        fd.append('nota', nota);
        enviar('acreditarSolicitud', fd);
    };

    window.AW_rechazar = async function (btn) {
        const tr = btn.closest('tr');
        let motivo = '';
        if (typeof Swal !== 'undefined') {
            const r = await Swal.fire({
                title: 'Rechazar la solicitud', input: 'text', inputPlaceholder: 'Motivo (la empresa lo verá)', inputAttributes: { maxlength: 300 },
                inputValidator: (v) => (!v || !v.trim()) ? 'Escriba el motivo.' : undefined,
                showCancelButton: true, confirmButtonText: 'Rechazar', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc3545',
            });
            if (!r.isConfirmed) return;
            motivo = r.value;
        } else {
            motivo = prompt('Motivo del rechazo (la empresa lo verá):') || '';
            if (!motivo.trim()) return;
        }
        const fd = new FormData();
        fd.append('id', tr.dataset.solicitud);
        fd.append('motivo', motivo);
        enviar('rechazarSolicitud', fd);
    };

    function datosPlan(btn) {
        const tr = btn.closest('tr');
        const fd = new FormData();
        fd.append('id', tr.dataset.plan);
        ['nombre', 'creditos_mes', 'orden'].forEach(n => fd.append(n, tr.querySelector(`[name=${n}]`).value));
        fd.append('activo', tr.querySelector('[name=activo]').checked ? '1' : '0');
        return fd;
    }

    window.AW_guardarPlan = (btn) => enviar('guardarPlan', datosPlan(btn));

    window.AW_eliminarPlan = async function (btn) {
        const ok = typeof Swal !== 'undefined'
            ? (await Swal.fire({ icon: 'warning', title: '¿Eliminar este plan?', showCancelButton: true, confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc3545' })).isConfirmed
            : confirm('¿Eliminar este plan?');
        if (!ok) return;
        const fd = new FormData();
        fd.append('id', btn.closest('tr').dataset.plan);
        enviar('eliminarPlan', fd);
    };

    // ── Empresas ────────────────────────────────────────────────────────────

    const opcionesPlan = (sel) => (window.AW_PLANES || []).map(p =>
        `<option value="${p.id}" ${String(p.id) === String(sel) ? 'selected' : ''}>${esc(p.nombre)} (${p.creditos_mes})</option>`).join('');

    // Paginador de la pestaña Empresas (la página y el total los calcula el servidor).
    let paginaEmpresas = 1;

    function pintarPaginador(res) {
        const info = document.getElementById('aw-empresas-info');
        const ul = document.getElementById('aw-empresas-pag');
        if (!info || !ul) return;
        const desde = res.total ? (res.pagina - 1) * res.por_pagina + 1 : 0;
        const hasta = Math.min(res.total, res.pagina * res.por_pagina);
        info.textContent = res.total ? `Mostrando ${desde}–${hasta} de ${res.total} empresas` : '';
        const item = (p, txt, activo, deshab) => `<li class="page-item ${activo ? 'active' : ''} ${deshab ? 'disabled' : ''}">
            <a class="page-link" href="#" data-pagina="${p}">${txt}</a></li>`;
        const ini = Math.max(1, res.pagina - 2), fin = Math.min(res.paginas, res.pagina + 2);
        let h = item(1, '«', false, res.pagina === 1) + item(res.pagina - 1, '‹', false, res.pagina === 1);
        for (let p = ini; p <= fin; p++) h += item(p, p, p === res.pagina, false);
        h += item(res.pagina + 1, '›', false, res.pagina === res.paginas) + item(res.paginas, '»', false, res.pagina === res.paginas);
        ul.innerHTML = res.paginas > 1 ? h : '';
    }

    document.getElementById('aw-empresas-pag')?.addEventListener('click', (e) => {
        const a = e.target.closest('[data-pagina]');
        if (!a) return;
        e.preventDefault();
        if (a.parentElement.classList.contains('disabled') || a.parentElement.classList.contains('active')) return;
        AW_cargarEmpresas(parseInt(a.dataset.pagina, 10));
    });
    document.getElementById('aw-por-pagina')?.addEventListener('change', () => AW_cargarEmpresas(1));

    window.AW_cargarEmpresas = async function (pagina) {
        // Sin página (buscar) vuelve a la 1; al guardar una fila se recarga la página actual.
        if (typeof pagina === 'number') paginaEmpresas = pagina;
        const body = document.getElementById('aw-empresas-body');
        body.innerHTML = '<tr><td colspan="6" class="text-muted">Cargando…</td></tr>';
        try {
            const q = encodeURIComponent(document.getElementById('aw-buscar').value.trim());
            const pp = document.getElementById('aw-por-pagina')?.value || 25;
            const res = await (await fetch(`${URL_BASE}?action=empresas&q=${q}&pagina=${paginaEmpresas}&por_pagina=${pp}`)).json();
            if (!res.ok) { body.innerHTML = `<tr><td colspan="6" class="text-danger">${esc(res.mensaje)}</td></tr>`; return; }
            paginaEmpresas = res.pagina;
            pintarPaginador(res);
            if (!res.empresas.length) { body.innerHTML = '<tr><td colspan="6" class="text-muted">Sin resultados.</td></tr>'; return; }
            body.innerHTML = res.empresas.map(e => {
                const nombre = e.nombre_comercial || e.nombre;
                const propio = e.modo === 'propio';
                const saldo = e.saldo === null ? '—' : `${e.saldo} <span class="text-muted">(${e.usado_pct}% usado)</span>`;
                return `<tr data-empresa="${e.id_empresa}">
                    <td><div class="fw-semibold">${esc(nombre)}</div><div class="text-muted">${esc(e.ruc)}${e.establecimiento ? ' · ' + esc(e.establecimiento) : ''}</div></td>
                    <td><select class="form-select form-select-sm" name="modo" ${propio ? 'disabled title="Lo administra la empresa"' : ''}>
                        <option value="apagado" ${e.modo === 'apagado' ? 'selected' : ''}>Apagado</option>
                        <option value="compartido" ${e.modo === 'compartido' ? 'selected' : ''}>Compartido</option>
                        ${propio ? '<option value="propio" selected>Propio</option>' : ''}
                    </select></td>
                    <td><select class="form-select form-select-sm" name="id_plan" ${propio ? 'disabled' : ''}><option value="">—</option>${opcionesPlan(e.id_plan)}</select></td>
                    <td class="text-end">${e.usuarios}</td>
                    <td class="text-end">${saldo}</td>
                    <td class="text-end text-nowrap">
                        ${propio ? '' : '<button type="button" class="btn btn-outline-success btn-sm" title="Guardar" onclick="AW_asignar(this)"><i class="bi bi-save"></i></button>'}
                        ${e.modo !== 'apagado' ? '<button type="button" class="btn btn-outline-primary btn-sm" title="Agregar créditos" onclick="AW_creditos(this)"><i class="bi bi-plus-circle"></i></button>' : ''}
                    </td></tr>`;
            }).join('');
        } catch (e) {
            body.innerHTML = '<tr><td colspan="6" class="text-danger">Error de conexión.</td></tr>';
        }
    };

    window.AW_asignar = async function (btn) {
        const tr = btn.closest('tr');
        const fd = new FormData();
        fd.append('id_empresa', tr.dataset.empresa);
        fd.append('modo', tr.querySelector('[name=modo]').value);
        fd.append('id_plan', tr.querySelector('[name=id_plan]').value);
        if (await enviar('asignarEmpresa', fd, false)) AW_cargarEmpresas();
    };

    window.AW_creditos = async function (btn) {
        const tr = btn.closest('tr');
        if (typeof Swal === 'undefined') return;
        const r = await Swal.fire({
            title: 'Agregar créditos',
            html: `<select id="aw-c-tipo" class="form-select form-select-sm mb-2">
                     <option value="paquete">Paquete (vence al cerrar el mes siguiente)</option>
                     <option value="ajuste">Cortesía / ajuste (vence este mes)</option>
                   </select>
                   <input id="aw-c-n" type="number" min="1" class="form-control form-control-sm mb-2" placeholder="Créditos" value="50">
                   <input id="aw-c-nota" type="text" maxlength="200" class="form-control form-control-sm" placeholder="Nota (p. ej. factura 001-001-…)">`,
            showCancelButton: true, confirmButtonText: 'Agregar', cancelButtonText: 'Cancelar', confirmButtonColor: '#198754',
            preConfirm: () => ({
                tipo: document.getElementById('aw-c-tipo').value,
                creditos: document.getElementById('aw-c-n').value,
                nota: document.getElementById('aw-c-nota').value,
            }),
        });
        if (!r.isConfirmed) return;
        const fd = new FormData();
        fd.append('id_empresa', tr.dataset.empresa);
        Object.entries(r.value).forEach(([k, v]) => fd.append(k, v));
        if (await enviar('agregarCreditos', fd, false)) AW_cargarEmpresas();
    };

    document.getElementById('aw-tab-empresas')?.addEventListener('shown.bs.tab', () => AW_cargarEmpresas(1), { once: true });
    document.getElementById('aw-buscar')?.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); AW_cargarEmpresas(1); } });

    // Ícono (?) de ayuda de cada campo.
    // Bootstrap se carga al final de la página (partials/scripts.php), después de este archivo.
    window.addEventListener('load', () => {
        if (typeof bootstrap === 'undefined') return;
        document.querySelectorAll('.aw-ayuda[data-bs-toggle="tooltip"]').forEach(el => new bootstrap.Tooltip(el, { trigger: 'hover focus' }));
    });
})();
