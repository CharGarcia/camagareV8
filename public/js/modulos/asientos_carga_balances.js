/**
 * «Cargar balances» de Asientos Contables: revisa el Excel, muestra los asientos que se crearían
 * y los crea, contabilizados o en borrador según se elija. Los valores llegan del servidor en centavos con signo deudor.
 */
(function () {
    'use strict';
    const $ = id => document.getElementById(id);
    const modalEl = $('modalCargarBalances');
    if (!modalEl) return;
    const form = $('formCargarBalances');
    const url = $('cb-plantilla').dataset.url.replace(/plantillaBalances$/, 'cargarBalancesAjax');
    const num = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    let ocupado = false;
    let listo = false;    // la revisión vigente no tiene errores
    let creado = false;   // ya se crearon: no volver a crear hasta abrir de nuevo
    let token = '';
    let avisos = [];      // avisos de la revisión vigente, para repetirlos al crear

    const esc = t => String(t ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const dinero = c => num.format(c / 100);
    const fecha = f => f.split('-').reverse().join('-');
    const celdas = v => `<td class="text-end">${v > 0 ? dinero(v) : ''}</td><td class="text-end">${v < 0 ? dinero(-v) : ''}</td>`;

    function botones() {
        $('cb-revisar').disabled = ocupado || creado;
        $('cb-crear').disabled = ocupado || creado || !listo;
    }

    // Cambió algo del formulario: la revisión anterior ya no vale.
    function invalidar() {
        if (creado) return;
        listo = false;
        token = CMG_nuevoTokenGuardado();
        $('cb-resultado').innerHTML = '';
        botones();
    }

    function lista(clase, icono, titulo, textos) {
        if (!textos.length) return '';
        const visibles = textos.slice(0, 30);
        return `<div class="alert ${clase} py-2 px-3 mb-2"><div class="fw-bold"><i class="bi ${icono} me-1"></i>${titulo}</div>
            <ul class="mb-0 ps-3">${visibles.map(t => `<li>${esc(t)}</li>`).join('')}</ul>
            ${textos.length > visibles.length ? `<div>Y ${textos.length - visibles.length} más.</div>` : ''}</div>`;
    }

    function pintar(d) {
        let html = lista('alert-danger', 'bi-x-octagon', 'Corrija esto para continuar', d.errores)
            + lista('alert-warning', 'bi-exclamation-triangle', 'Tenga en cuenta', d.avisos);
        if (d.totales && d.cuentas.length) {
            const t = d.totales;
            html += `<div class="border rounded-3 p-2 mb-2"><div class="fw-bold mb-1">${d.errores.length ? 'Asientos del archivo' : 'Se crearán'}</div>`
                + d.asientos.map(a => {
                    const ap = a.tipo === 'apertura';
                    return `<div><span class="badge bg-primary bg-opacity-10 text-primary me-1">${ap ? 'Apertura' : 'Diario'}</span>${fecha(a.fecha)} · ${esc(a.concepto)} ·
                        Debe <strong>${dinero(ap ? t.inicial_debe : t.mov_debe)}</strong>, Haber <strong>${dinero(ap ? t.inicial_haber : t.mov_haber)}</strong></div>`;
                }).join('')
                + `<div class="mt-1">${d.utilidad >= 0 ? 'Utilidad' : 'Pérdida'} del movimiento: <strong class="${d.utilidad >= 0 ? 'text-success' : 'text-danger'}">${dinero(Math.abs(d.utilidad))}</strong>
                    <span class="text-muted">(compárela con la del sistema anterior)</span></div></div>`
                + `<div class="cb-cuentas border rounded-3"><table class="table table-sm table-hover mb-0 cb-tabla" data-sin-cabecera-fija>
                    <thead><tr><th>Cuenta</th><th>Nombre</th><th class="text-end">Inicial Debe</th><th class="text-end">Inicial Haber</th>
                    <th class="text-end">Final Debe</th><th class="text-end">Final Haber</th><th class="text-end">Movimiento Debe</th><th class="text-end">Movimiento Haber</th></tr></thead>
                    <tbody>${d.cuentas.map(c => `<tr><td>${esc(c.codigo)}</td><td>${esc(c.nombre)}</td>${celdas(c.inicial)}${celdas(c.final)}${celdas(c.movimiento)}</tr>`).join('')}</tbody>
                    <tfoot><tr class="fw-bold"><td colspan="2">Total</td>${['inicial', 'final', 'mov'].map(k =>
                        `<td class="text-end">${dinero(t[k + '_debe'])}</td><td class="text-end">${dinero(t[k + '_haber'])}</td>`).join('')}</tr></tfoot></table></div>`;
        }
        $('cb-resultado').innerHTML = html;
    }

    async function enviar(accion, extra) {
        const datos = new FormData(form);
        datos.append('accion', accion);
        datos.append('token_guardado', token);
        Object.entries(extra).forEach(([k, v]) => datos.append(k, v));
        const r = await fetch(url, { method: 'POST', body: datos, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        return r.json();
    }

    // Ejecuta una petición con los botones bloqueados; los errores van a la ventana.
    async function trabajar(boton, accion, alTerminar, extra = {}) {
        if (ocupado || creado) return;
        ocupado = true;
        botones();
        form.querySelectorAll('input').forEach(i => { i.dataset.previo = i.disabled ? '1' : ''; });
        const original = boton.innerHTML;
        boton.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Procesando…';
        try {
            const promesa = enviar(accion, extra);
            form.querySelectorAll('input').forEach(i => { i.disabled = true; }); // lo revisado no cambia a medio camino
            const res = await promesa;
            if (res.ok) alTerminar(res.data);
            else {
                listo = false;
                $('cb-resultado').innerHTML = lista('alert-danger', 'bi-x-octagon', 'No se pudo continuar', String(res.error || res.mensaje || 'Ocurrió un error.').split('\n'));
            }
        } catch (e) {
            console.error(e);
            // El token no cambia: si el servidor alcanzó a crear, reintentar devuelve los mismos asientos.
            Swal.fire({ icon: 'error', title: 'Error de conexión', text: 'No se pudo leer la respuesta. Vuelva a intentarlo; si cambió el archivo, selecciónelo otra vez.' });
        } finally {
            boton.innerHTML = original;
            form.querySelectorAll('input').forEach(i => { i.disabled = i.dataset.previo === '1' || creado; });
            ocupado = false;
            botones();
        }
    }

    form.addEventListener('submit', e => {
        e.preventDefault();
        if (!$('cb-archivo').files.length || !$('cb-corte').value) {
            Swal.fire({ icon: 'warning', title: 'Cargar balances', text: 'Seleccione el archivo e indique la fecha del saldo final.' });
            return;
        }
        listo = false;
        trabajar($('cb-revisar'), 'revisar', d => { listo = !d.errores.length; avisos = d.avisos; pintar(d); });
    });

    // Contabilizados o en borrador: lo decide el usuario al crear. null = canceló.
    async function preguntarEstado() {
        const r = await Swal.fire({
            icon: avisos.length ? 'warning' : 'question',
            title: '¿Contabilizar los asientos de una vez?',
            html: `<div class="text-start small"><p class="mb-2"><strong>Contabilizar ahora:</strong> los saldos salen de inmediato en los balances.</p>
                <p class="mb-2"><strong>Dejar en borrador:</strong> no salen en los balances hasta que abra cada asiento y lo guarde.</p>
                ${avisos.length ? `<div class="alert alert-warning py-2 px-3 mb-0"><strong>Revise antes de contabilizar:</strong><ul class="mb-0 ps-3">${avisos.map(a => `<li>${esc(a)}</li>`).join('')}</ul></div>` : ''}</div>`,
            showDenyButton: true,
            showCancelButton: true,
            confirmButtonText: 'Contabilizar ahora',
            denyButtonText: 'Dejar en borrador',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#198754',
            denyButtonColor: '#6c757d',
            focusDeny: avisos.length > 0,
        });
        return r.isConfirmed ? '1' : (r.isDenied ? '0' : null);
    }

    function crear(contabilizar) {
        return trabajar($('cb-crear'), 'crear', mostrarCreados, { contabilizar });
    }

    function mostrarCreados(d) {
        creado = true;
        // Manda el estado con que quedaron: al reintentar una carga ya hecha puede no ser el elegido ahora.
        const contabilizados = d.asientos.length > 0 && d.asientos.every(a => a.estado === 'contabilizado');
        $('cb-resultado').innerHTML = `<div class="alert alert-success mb-0"><div class="fw-bold mb-1"><i class="bi bi-check-circle me-1"></i>${
            d.repetido ? 'Los asientos ya estaban creados; no se crearon otros.' : (contabilizados ? 'Asientos creados y contabilizados.' : 'Asientos creados en borrador.')}</div>
            <div class="mb-2">${contabilizados ? 'Ya salen en los balances.' : 'Ábralos, revíselos y pulse Guardar Asiento: mientras estén en borrador no salen en los balances.'}</div>
            ${d.asientos.map(a => `<button type="button" class="btn btn-sm btn-outline-success me-2" data-cb-asiento="${Number(a.id)}">
                <i class="bi bi-journal-text me-1"></i>${a.tipo === 'apertura' ? 'Apertura' : 'Movimiento'} ${esc(a.numero)} · ${fecha(a.fecha)}</button>`).join('')}</div>`;
        if (typeof window.fetchSearch === 'function') window.fetchSearch(1);
    }

    $('cb-crear').addEventListener('click', async () => {
        if (ocupado || creado || !listo) return;
        const contabilizar = await preguntarEstado();
        if (contabilizar !== null) await crear(contabilizar);
    });

    $('cb-resultado').addEventListener('click', e => {
        const b = e.target.closest('[data-cb-asiento]');
        if (!b) return;
        // La ventana se cierra antes de abrir el asiento; los dos quedan en el listado.
        modalEl.addEventListener('hidden.bs.modal', () => window.ASIENTO_abrirModal(Number(b.dataset.cbAsiento)), { once: true });
        bootstrap.Modal.getOrCreateInstance(modalEl).hide();
    });

    form.addEventListener('change', invalidar);
    $('cb-plantilla').addEventListener('click', function () { CMG_descargar(this.dataset.url, { nombre: 'Excel', archivo: 'Plantilla_Balances.xlsx' }); });

    window.ASIENTO_cargarBalances = function () {
        if (!ocupado) {
            creado = false;
            form.querySelectorAll('input').forEach(i => { i.disabled = false; });
            form.reset();
            invalidar();
        }
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    };
})();
