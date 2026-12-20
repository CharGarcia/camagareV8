/**
 * Estados Financieros — reemplazar una cuenta por otra desde el Mayor.
 *
 * Botón «Reemplazar cuenta» en la cabecera del Mayor auxiliar (solo en el establecimiento
 * activo). Abre una ventana encima del Mayor donde se elige la cuenta nueva y el motivo, se ve
 * qué cambiaría (líneas, asientos, totales, lo que se salta y los avisos) y se aplica. Debajo,
 * los reemplazos anteriores de la cuenta con su botón «Deshacer».
 *
 * Las mismas líneas que muestra el Mayor: fechas, centro de costo y proyecto del reporte en el
 * momento de abrirlo. La lógica y las protecciones viven en ReemplazoCuentaService.
 *
 * Lo carga app/views/modulos/estados_financieros/index.php solo si el usuario puede modificar en
 * Asientos Contables. Usa del inline de la vista: urlBase, EF_EMPRESA_ACTUAL, verMayorAuxiliar(),
 * generarReporte().
 */
(function () {
    'use strict';

    const URL = (accion) => `${urlBase}/${accion}`;
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const dinero = (v) => (Number(v) || 0).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const fechaVer = (f) => (f ? String(f).split('-').reverse().join('-') : '');

    let mayor = null;      // {codigo, nombre, idEmpresa, fecha_desde, fecha_hasta, id_centro_costo, id_proyecto}
    let cuenta = null;     // cuenta del Mayor {id, codigo, nombre}
    let previa = null;     // última vista previa (para aplicar exactamente lo que se vio)
    let enCurso = false;
    let modal = null;

    // ── Gancho al abrir el Mayor ─────────────────────────────────────────────
    const ganchoPrevio = window.EF_mayorAbierto;
    window.EF_mayorAbierto = function (codigo, nombre, idEmpresa) {
        if (typeof ganchoPrevio === 'function') ganchoPrevio(codigo, nombre, idEmpresa);
        const propia = idEmpresa === EF_EMPRESA_ACTUAL;
        mayor = {
            codigo: String(codigo), nombre: String(nombre), idEmpresa,
            fecha_desde: document.getElementById('fecha_inicio')?.value || '',
            fecha_hasta: document.getElementById('fecha_fin')?.value || '',
            id_centro_costo: propia ? (document.getElementById('filtro_centro_costo')?.value || '') : '',
            id_proyecto: propia ? (document.getElementById('filtro_proyecto')?.value || '') : '',
        };
        const btn = document.getElementById('btnMayorReemplazar');
        if (btn) btn.classList.toggle('d-none', !propia);
    };

    // ── Ventana ──────────────────────────────────────────────────────────────
    function crearModal() {
        if (modal) return modal;
        const div = document.createElement('div');
        div.innerHTML = `
<div class="modal fade" id="modalReemplazoCuenta" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content shadow">
      <div class="modal-header bg-light py-2">
        <h5 class="modal-title fw-bold"><i class="bi bi-arrow-left-right text-primary me-2"></i>Reemplazar cuenta</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <div class="small mb-2" id="rcOrigen"></div>
        <div class="alert alert-light border small py-2 mb-3">
          Cambia la cuenta en las líneas de asiento que muestra este Mayor (mismas fechas, centro de costo y proyecto),
          solo en asientos contabilizados. Las líneas de períodos cerrados, años con Cierre del Ejercicio, el asiento de
          apertura y las marcadas en Conciliación Bancaria no se tocan. Se puede deshacer.
        </div>
        <div class="mb-2 position-relative">
          <label class="form-label small fw-semibold d-block mb-1" for="rcDestinoTxt">Cuenta nueva (de movimiento)</label>
          <input type="text" class="form-control form-control-sm" id="rcDestinoTxt" autocomplete="off" placeholder="Código o nombre de la cuenta…">
          <input type="hidden" id="rcDestino">
          <div class="dropdown-menu w-100 shadow-sm" id="rcDestinoLista" style="max-height:260px;overflow:auto;"></div>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold d-block mb-1" for="rcMotivo">Motivo (queda en la auditoría)</label>
          <input type="text" class="form-control form-control-sm" id="rcMotivo" maxlength="300" placeholder="Ej.: la cuenta se usó por error en lugar de…">
        </div>
        <div class="text-end mb-3">
          <button type="button" class="btn btn-sm btn-outline-primary" id="rcBtnPrevia"><i class="bi bi-eye me-1"></i>Ver qué cambiaría</button>
        </div>
        <div id="rcPrevia"></div>
        <div id="rcHistorial" class="mt-3"></div>
      </div>
      <div class="modal-footer py-2">
        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cerrar</button>
        <button type="button" class="btn btn-sm btn-primary" id="rcBtnAplicar" disabled><i class="bi bi-arrow-left-right me-1"></i>Reemplazar</button>
      </div>
    </div>
  </div>
</div>`;
        const el = div.firstElementChild;
        document.body.appendChild(el); // hermano del Mayor, no dentro (modal sobre modal)
        el.addEventListener('show.bs.modal', () => {
            el.style.setProperty('z-index', '5080', 'important');
            setTimeout(() => {
                const fondos = document.querySelectorAll('.modal-backdrop');
                if (fondos.length) fondos[fondos.length - 1].style.setProperty('z-index', '5075', 'important');
            }, 0);
        });
        configurarBuscador();
        document.getElementById('rcBtnPrevia').addEventListener('click', verPrevia);
        document.getElementById('rcBtnAplicar').addEventListener('click', aplicar);
        document.getElementById('rcMotivo').addEventListener('input', actualizarBoton);
        modal = bootstrap.Modal.getOrCreateInstance(el);
        return modal;
    }

    function configurarBuscador() {
        const txt = document.getElementById('rcDestinoTxt');
        const hid = document.getElementById('rcDestino');
        const lista = document.getElementById('rcDestinoLista');
        let t = null;
        const limpiar = () => { hid.value = ''; txt.value = ''; lista.classList.remove('show'); invalidarPrevia(); };
        // Con una cuenta elegida, Backspace/Delete limpia toda la selección (regla de los buscadores tipo chip).
        txt.addEventListener('keydown', (e) => {
            if (hid.value && (e.key === 'Backspace' || e.key === 'Delete')) { e.preventDefault(); limpiar(); }
        });
        txt.addEventListener('input', () => {
            hid.value = '';
            invalidarPrevia();
            clearTimeout(t);
            const q = txt.value.trim();
            if (!q) { lista.classList.remove('show'); return; }
            t = setTimeout(async () => {
                try {
                    const r = await (await fetch(URL('reemplazoCuentaBuscarAjax') + '?' + new URLSearchParams({ q, excluir: cuenta ? cuenta.id : 0 }),
                        { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
                    const cs = (r && r.success && r.cuentas) || [];
                    lista.innerHTML = cs.length
                        ? cs.map(c => `<button type="button" class="dropdown-item small" data-id="${c.id}" data-etq="${esc(c.codigo + ' - ' + c.nombre)}">${esc(c.codigo)} — ${esc(c.nombre)}</button>`).join('')
                        : '<span class="dropdown-item-text small text-muted">Sin cuentas de movimiento activas que coincidan.</span>';
                    lista.classList.add('show');
                } catch (e) { console.error(e); }
            }, 250);
        });
        lista.addEventListener('click', (e) => {
            const b = e.target.closest('[data-id]');
            if (!b) return;
            hid.value = b.dataset.id;
            txt.value = b.dataset.etq;
            lista.classList.remove('show');
            invalidarPrevia();
        });
        txt.addEventListener('blur', () => setTimeout(() => lista.classList.remove('show'), 200));
    }

    function datosBase() {
        return {
            id_cuenta_origen: cuenta ? cuenta.id : 0,
            id_cuenta_destino: document.getElementById('rcDestino').value || 0,
            fecha_desde: mayor.fecha_desde, fecha_hasta: mayor.fecha_hasta,
            id_centro_costo: mayor.id_centro_costo, id_proyecto: mayor.id_proyecto,
        };
    }

    async function post(accion, datos) {
        const fd = new FormData();
        Object.entries(datos).forEach(([k, v]) => fd.append(k, v ?? ''));
        const resp = await fetch(URL(accion), { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        let json = null;
        try { json = await resp.json(); } catch (e) { /* respuesta no JSON */ }
        if (!json) throw new Error('El servidor no respondió correctamente.');
        if (!json.success) throw new Error(json.error || 'No se pudo completar.');
        return json;
    }

    function invalidarPrevia() {
        previa = null;
        const p = document.getElementById('rcPrevia');
        if (p) p.innerHTML = '';
        actualizarBoton();
    }

    function actualizarBoton() {
        const b = document.getElementById('rcBtnAplicar');
        const motivo = (document.getElementById('rcMotivo')?.value || '').trim();
        if (b) b.disabled = enCurso || !previa || previa.lineas === 0 || motivo.length < 10;
    }

    // ── Abrir ────────────────────────────────────────────────────────────────
    window.EF_reemplazarCuentaMayor = async function () {
        if (!mayor || mayor.idEmpresa !== EF_EMPRESA_ACTUAL) return;
        crearModal();
        document.getElementById('rcDestino').value = '';
        document.getElementById('rcDestinoTxt').value = '';
        document.getElementById('rcMotivo').value = '';
        invalidarPrevia();
        document.getElementById('rcOrigen').innerHTML = `<span class="text-muted">Cuenta del Mayor:</span> <strong>${esc(mayor.codigo)} - ${esc(mayor.nombre)}</strong>
            <span class="text-muted ms-2">del ${esc(fechaVer(mayor.fecha_desde))} al ${esc(fechaVer(mayor.fecha_hasta))}${mayor.id_centro_costo || mayor.id_proyecto ? ' · con el filtro de centro de costo / proyecto del reporte' : ''}</span>`;
        document.getElementById('rcHistorial').innerHTML = '<div class="small text-muted">Cargando…</div>';
        modal.show();
        await cargarInfo();
    };

    async function cargarInfo() {
        const h = document.getElementById('rcHistorial');
        try {
            const r = await (await fetch(URL('reemplazoCuentaInfoAjax') + '?' + new URLSearchParams({ codigo: mayor.codigo }),
                { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
            if (!r || !r.success) throw new Error((r && r.error) || 'No se pudo leer la cuenta.');
            if (!r.disponible) {
                h.innerHTML = '<div class="alert alert-warning small py-2 mb-0">Falta aplicar el SQL del reemplazo de cuentas en la base de datos.</div>';
                document.getElementById('rcBtnPrevia').disabled = true;
                return;
            }
            document.getElementById('rcBtnPrevia').disabled = false;
            cuenta = r.cuenta;
            pintarHistorial(r.historial || []);
        } catch (e) {
            h.innerHTML = `<div class="alert alert-danger small py-2 mb-0">${esc(e.message)}</div>`;
        }
    }

    function pintarHistorial(hs) {
        const h = document.getElementById('rcHistorial');
        if (!hs.length) { h.innerHTML = ''; return; }
        h.innerHTML = `<div class="fw-semibold small mb-1"><i class="bi bi-clock-history me-1"></i>Reemplazos anteriores de esta cuenta</div>
          <div class="table-responsive"><table class="table table-sm table-bordered mb-0" style="font-size:.78rem;">
            <thead class="table-light"><tr><th>Fecha</th><th>Cambio</th><th>Rango</th><th class="text-end">Líneas</th><th>Motivo</th><th>Estado</th><th></th></tr></thead>
            <tbody>${hs.map(x => `<tr>
              <td class="text-nowrap">${esc(x.fecha)}<div class="text-muted">${esc(x.usuario || '')}</div></td>
              <td>${esc(x.origen)} <i class="bi bi-arrow-right"></i> ${esc(x.destino)}</td>
              <td class="text-nowrap">${esc(x.rango)}</td>
              <td class="text-end">${x.lineas}<div class="text-muted">${x.asientos} asiento(s)</div></td>
              <td>${esc(x.motivo)}</td>
              <td>${x.estado === 'aplicado'
                ? '<span class="badge bg-success bg-opacity-10 text-success border border-success">Aplicado</span>'
                : `<span class="badge bg-secondary bg-opacity-10 text-secondary border">Deshecho</span><div class="text-muted">${esc(x.deshecho || '')}${x.lineas_revertidas !== null ? ' · ' + x.lineas_revertidas + ' línea(s)' : ''}</div>`}</td>
              <td class="text-center">${x.estado === 'aplicado'
                ? `<button type="button" class="btn btn-sm btn-outline-danger py-0" onclick="EF_deshacerReemplazo(${x.id})" title="Devolver las líneas a la cuenta original"><i class="bi bi-arrow-counterclockwise"></i> Deshacer</button>` : ''}</td>
            </tr>`).join('')}</tbody></table></div>`;
    }

    // ── Vista previa ─────────────────────────────────────────────────────────
    async function verPrevia() {
        const p = document.getElementById('rcPrevia');
        if (!document.getElementById('rcDestino').value) {
            p.innerHTML = '<div class="alert alert-warning small py-2">Elija la cuenta nueva de la lista.</div>';
            return;
        }
        p.innerHTML = '<div class="small text-muted"><span class="spinner-border spinner-border-sm me-1"></span>Revisando el Mayor…</div>';
        try {
            const r = await post('reemplazoCuentaVistaPreviaAjax', datosBase());
            previa = r.previa;
            pintarPrevia(previa);
        } catch (e) {
            previa = null;
            p.innerHTML = `<div class="alert alert-danger small py-2">${esc(e.message)}</div>`;
        }
        actualizarBoton();
    }

    function pintarPrevia(v) {
        const p = document.getElementById('rcPrevia');
        const saltadas = v.saltadas.length
            ? `<div class="mt-2"><span class="fw-semibold">No se cambian ${v.lineas_saltadas} línea(s):</span><ul class="mb-0 ps-3">${v.saltadas.map(s => `<li>${s.lineas} ${esc(s.texto)}</li>`).join('')}</ul></div>` : '';
        const avisos = v.avisos.length
            ? `<ul class="list-unstyled mb-0 mt-2">${v.avisos.map(a => `<li class="mb-1"><i class="bi ${a.nivel === 'alto' ? 'bi-exclamation-octagon text-danger' : 'bi-exclamation-triangle text-warning'} me-1"></i>${esc(a.texto)}</li>`).join('')}</ul>` : '';
        const clase = v.cambia_clase
            ? `<div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="rcConfirmaClase">
                 <label class="form-check-label small fw-semibold text-danger" for="rcConfirmaClase">Confirmo que quiero pasar estos saldos de ${esc(v.origen.clase)} a ${esc(v.destino.clase)}.</label></div>` : '';
        p.innerHTML = `<div class="border rounded-3 p-2 small ${v.lineas ? 'bg-light' : ''}">
            <div class="mb-1"><strong>${esc(v.origen.codigo)} ${esc(v.origen.nombre)}</strong> <i class="bi bi-arrow-right mx-1"></i> <strong>${esc(v.destino.codigo)} ${esc(v.destino.nombre)}</strong></div>
            ${v.lineas
                ? `<div>Se cambian <strong>${v.lineas}</strong> línea(s) en <strong>${v.asientos}</strong> asiento(s): debe <strong>${dinero(v.total_debe)}</strong>, haber <strong>${dinero(v.total_haber)}</strong>.
                     ${v.asientos_documento ? `<span class="text-muted">${v.asientos_documento} asiento(s) vienen de documentos.</span>` : ''}</div>
                   ${v.lineas > v.max_lineas ? `<div class="text-danger mt-1">Son más de ${v.max_lineas} líneas: achique el rango de fechas y hágalo por partes.</div>` : ''}`
                : '<div class="text-muted">No hay líneas que se puedan cambiar en este Mayor.</div>'}
            ${saltadas}${avisos}${clase}
          </div>`;
    }

    // ── Aplicar ──────────────────────────────────────────────────────────────
    async function aplicar() {
        if (enCurso || !previa) return;
        enCurso = true;
        actualizarBoton();
        try {
            const confirmaClase = !!document.getElementById('rcConfirmaClase')?.checked;
            if (previa.cambia_clase && !confirmaClase) {
                await Swal.fire({ icon: 'warning', title: 'Falta confirmar', text: 'La cuenta nueva es de otra clase: marque la confirmación para continuar.' });
                return;
            }
            const ok = await Swal.fire({
                icon: previa.avisos.some(a => a.nivel === 'alto') ? 'warning' : 'question',
                title: '¿Reemplazar la cuenta?',
                html: `Se cambian <strong>${previa.lineas}</strong> línea(s) en <strong>${previa.asientos}</strong> asiento(s) de
                       <strong>${esc(previa.origen.codigo)}</strong> a <strong>${esc(previa.destino.codigo)}</strong>.<br>
                       <span class="small text-muted">Se puede deshacer desde esta misma ventana.</span>`,
                showCancelButton: true, confirmButtonText: 'Sí, reemplazar', cancelButtonText: 'Cancelar', reverseButtons: true,
            });
            if (!ok.isConfirmed) return;
            const r = await post('reemplazoCuentaAplicarAjax', {
                ...datosBase(), motivo: document.getElementById('rcMotivo').value,
                lineas_previa: previa.lineas, confirmar_clase: confirmaClase ? 1 : 0,
            });
            const x = r.resultado;
            await Swal.fire({
                icon: 'success', title: 'Cuenta reemplazada',
                html: `${x.lineas} línea(s) en ${x.asientos} asiento(s).`
                    + (x.saltadas ? `<br>${x.saltadas} línea(s) no se cambiaron (ver el motivo en la vista previa).` : '')
                    + (x.marcados_editado_manual ? `<br>${x.marcados_editado_manual} asiento(s) de documentos quedaron como editados a mano.` : ''),
            });
            document.getElementById('rcDestino').value = '';
            document.getElementById('rcDestinoTxt').value = '';
            document.getElementById('rcMotivo').value = '';
            invalidarPrevia();
            await cargarInfo();
            refrescar();
        } catch (e) {
            await Swal.fire({ icon: 'error', title: 'No se reemplazó', text: e.message });
        } finally {
            enCurso = false;
            actualizarBoton();
        }
    }

    // ── Deshacer ─────────────────────────────────────────────────────────────
    window.EF_deshacerReemplazo = async function (id) {
        if (enCurso) return;
        enCurso = true;
        try {
            const ok = await Swal.fire({
                icon: 'question', title: '¿Deshacer el reemplazo?',
                text: 'Las líneas que siguen con la cuenta nueva vuelven a la cuenta original. Las que se editaron o anularon después, o quedaron en un período cerrado, no se tocan.',
                showCancelButton: true, confirmButtonText: 'Sí, deshacer', cancelButtonText: 'Cancelar', reverseButtons: true,
            });
            if (!ok.isConfirmed) return;
            const r = await post('reemplazoCuentaDeshacerAjax', { id });
            const x = r.resultado;
            const no = x.no_revertidas || {};
            await Swal.fire({
                icon: (no.ya_no_esta || no.cerrado) ? 'warning' : 'success', title: 'Reemplazo deshecho',
                html: `${x.revertidas} línea(s) volvieron a la cuenta original.`
                    + (no.ya_no_esta ? `<br>${no.ya_no_esta} línea(s) ya no estaban con la cuenta nueva (el asiento se editó, anuló o eliminó).` : '')
                    + (no.cerrado ? `<br>${no.cerrado} línea(s) están ahora en un período o año cerrado y no se tocaron.` : ''),
            });
            await cargarInfo();
            refrescar();
        } catch (e) {
            await Swal.fire({ icon: 'error', title: 'No se deshizo', text: e.message });
        } finally {
            enCurso = false;
        }
    };

    /** Recarga el Mayor abierto y el reporte. */
    function refrescar() {
        const el = document.getElementById('modalMayor');
        if (mayor && el && el.classList.contains('show') && typeof verMayorAuxiliar === 'function') {
            verMayorAuxiliar(mayor.codigo, mayor.nombre, mayor.idEmpresa);
        }
        if (typeof generarReporte === 'function' && document.querySelector('#content-reporte table')) generarReporte();
    }
})();
