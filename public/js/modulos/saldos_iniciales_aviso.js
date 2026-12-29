/**
 * Estados Financieros y Balance de Comprobación — botón «Resolver ahora» del aviso «Saldos iniciales»: falta el asiento de
 * apertura en la fecha inicial del reporte. Llama al Cierre del Ejercicio del año anterior
 * (modulos/cierre_ejercicio: calcularAjax = vista previa, generar = asientos y bloqueo del año), que
 * es quien valida, y vuelve a generar el reporte. No tiene lógica contable propia.
 *
 * Usa de la vista: urlBase (con avisoPeriodosAjax), generarReporte() y, si está, ASIENTO_abrirModal().
 */
(function () {
    'use strict';

    const raiz = () => String(window.BASE_URL || '').replace(/\/$/, '') + '/modulos/';
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const dinero = v => '$' + Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const fechaDMY = iso => String(iso || '').substring(0, 10).split('-').reverse().join('-');

    let ocupado = false;

    // Dónde se corrige cada error que devuelve el cierre (claves de CierreEjercicioService::calcular → pasos).
    const PASOS = {
        cuentas:   { texto: 'Configurar las cuentas', ruta: 'configuracion-contable', icono: 'bi-gear' },
        periodos:  { texto: 'Abrir Períodos Contables', ruta: 'periodos_contables', icono: 'bi-calendar-range' },
        descuadre: { texto: 'Abrir Auditoría Contable', ruta: 'auditoria_contable', icono: 'bi-search' },
        asientos:  { texto: 'Abrir Asientos Contables', ruta: 'asientos_contables', icono: 'bi-journal-text' },
        plan:      { texto: 'Abrir Plan de Cuentas', ruta: 'plan-cuentas', icono: 'bi-list-nested' },
    };

    /** HTML del botón (o de la indicación) debajo del aviso. */
    window.EF_botonSaldosIniciales = function (s) {
        if (!s || !/^\d{4}-\d{2}-\d{2}$/.test(s.desde || '')) return '';
        const anio = Number(s.desde.substring(0, 4));
        const caja = html => `<div class="d-flex flex-wrap align-items-center gap-2 mt-2 ef-aviso-asientos" style="white-space:normal"><span class="fw-semibold">Saldos iniciales:</span>${html}</div>`;
        // El reporte empieza a mitad de año: lo que corresponde es consultarlo desde enero.
        if (!s.desde.endsWith('-01-01')) {
            return caja(`<button type="button" class="btn btn-sm btn-primary py-0 px-2" onclick="EF_consultarDesdeEnero(${anio})"><i class="bi bi-calendar-check me-1"></i>Consultar desde el 01-01-${anio}</button>`);
        }
        if (!s.es_activa) return caja('<span>para resolverlo, cambie de empresa al establecimiento indicado y genere allí este reporte.</span>');
        if (!s.puede_cerrar) return caja('<span>pida a su administrador que genere el Cierre del Ejercicio ' + (anio - 1) + ' (usted no tiene ese permiso).</span>');
        return caja(`<button type="button" class="btn btn-sm btn-primary py-0 px-2" onclick="EF_resolverSaldosIniciales(${anio - 1})"><i class="bi bi-magic me-1"></i>Resolver ahora</button>`
            + `<span class="text-muted">Trae los saldos del ${anio - 1}. Antes de guardar se muestra un resumen.</span>`);
    };

    window.EF_consultarDesdeEnero = function (anio) {
        const f = document.getElementById('fecha_inicio');
        f.value = `${anio}-01-01`;
        f.dispatchEvent(new Event('change', { bubbles: true }));
        generarReporte();
    };

    async function pedir(url, opts = {}) {
        const resp = await fetch(url, { ...opts, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        return resp.json();
    }

    /** Problemas del año que se va a cerrar (documentos sin asiento, borradores…): después queda bloqueado. */
    async function problemasDelAnio(anio) {
        try {
            const json = await pedir(`${urlBase}/avisoPeriodosAjax?fecha_inicio=${anio}-01-01&fecha_fin=${anio}-12-31`);
            if (!json.success) throw new Error(json.error);
            // La falta de apertura de ese año no importa aquí: el cierre acumula todo lo anterior.
            return String(json.avisoPeriodosCerrados || '').split('\n').filter(l => l && !l.startsWith('Saldos iniciales:'));
        } catch (e) {
            return [`No se pudo revisar si el ${anio} tiene documentos sin asiento.`];
        }
    }

    const lista = (lineas, tipo) => lineas.length
        ? `<div class="alert alert-${tipo} small text-start py-2 mb-2"><ul class="mb-0 ps-3">${lineas.map(l => `<li>${esc(l)}</li>`).join('')}</ul></div>` : '';

    const botonPaso = p => `<button type="button" class="btn btn-sm btn-outline-primary" data-ef-paso="${p}"><i class="bi ${PASOS[p].icono} me-1"></i>${PASOS[p].texto}</button>`;
    const botonAsiento = a => `<button type="button" class="btn btn-sm btn-outline-dark" data-ef-asiento="${Number(a.id)}"><i class="bi bi-pencil-square me-1"></i>Abrir ${esc(a.numero)}</button>`;

    /** Un botón por asiento; si la pantalla no tiene el modal del asiento, uno solo hacia Asientos Contables. */
    const botonesAsientos = asientos => !asientos.length ? []
        : (typeof window.ASIENTO_abrirModal === 'function' ? asientos.map(botonAsiento) : [botonPaso('asientos')]);

    /** Botones de la ventana: abrir un asiento aquí mismo, o la pantalla donde se corrige en otra pestaña. */
    function enlazarBotones() {
        Swal.getHtmlContainer().querySelectorAll('[data-ef-asiento]').forEach(b => b.addEventListener('click', () => {
            Swal.close();
            ASIENTO_abrirModal(Number(b.dataset.efAsiento)); // al anularlo o guardarlo el reporte se recarga solo
        }));
        Swal.getHtmlContainer().querySelectorAll('[data-ef-paso]').forEach(b => b.addEventListener('click', async () => {
            const paso = b.dataset.efPaso;
            const url = raiz() + PASOS[paso].ruta;
            const pestana = window.open('about:blank', '_blank'); // antes del await: si no, el navegador la bloquea
            if (paso === 'cuentas') {
                // La pantalla se abre directo en «Cierre del Ejercicio» (viaja en sesión, ver entrarAjax()).
                await pedir(`${url}/entrarAjax`, { method: 'POST', body: new URLSearchParams({ tipo: 'cierre_ejercicio', seccion: 'general' }) }).catch(() => null);
            }
            if (pestana) pestana.location.href = url; else window.location.href = url;
        }));
    }

    window.EF_resolverSaldosIniciales = async function (anio) {
        if (ocupado) return;
        ocupado = true;
        const token = window.CMG_nuevoTokenGuardado(); // el mismo en todos los intentos de esta ventana
        try {
            while (await intentar(anio, token)) { /* «Volver a revisar» */ }
        } catch (e) {
            console.error(e);
            Swal.fire('Error de conexión', 'Presione Mostrar para ver si los saldos ya se registraron antes de volver a intentarlo.', 'error');
        } finally {
            ocupado = false;
        }
    };

    /** Vista previa → confirmación → generar. Devuelve true si hay que volver a revisar. */
    async function intentar(anio, token) {
        Swal.fire({ title: 'Calculando los saldos…', text: `Se revisa la contabilidad hasta el 31-12-${anio}.`, allowOutsideClick: false, didOpen: () => Swal.showLoading() });
        const [calculo, problemas] = await Promise.all([
            pedir(`${raiz()}cierre_ejercicio/calcularAjax?anio=${anio}`),
            problemasDelAnio(anio),
        ]);
        const d = calculo.ok ? calculo.data : { errores: [calculo.error || 'No se pudo calcular.'] };

        if ((d.errores || []).length) {
            const botones = botonesAsientos(d.aperturas_ajenas || []).concat((d.pasos || []).filter(p => PASOS[p]).map(botonPaso));
            const r = await Swal.fire({
                icon: 'warning', title: 'Falta un paso antes', width: 640,
                html: lista(d.errores, 'danger') + (botones.length
                    ? `<div class="d-flex flex-wrap justify-content-center gap-2">${botones.join('')}</div><p class="small text-muted mt-2 mb-0">Corríjalo y pulse «Volver a revisar».</p>` : ''),
                showCancelButton: true, confirmButtonText: 'Volver a revisar', cancelButtonText: 'Cerrar',
                didOpen: enlazarBotones,
            });
            return r.isConfirmed;
        }

        const posibles = d.posibles_aperturas || [];
        const resultado = Number(d.resultado || 0);
        const fila = (t, v) => `<tr><td class="text-start">${t}</td><td class="text-end fw-semibold">${dinero(v)}</td></tr>`;
        const r = await Swal.fire({
            title: `Traer los saldos del ${anio}`, width: 680,
            html: `<table class="table table-sm small mb-2" data-sin-cabecera-fija><tbody>
                    ${fila(`Activos al 31-12-${anio}`, d.total_activos)}${fila(`Pasivos al 31-12-${anio}`, d.total_pasivos)}${fila(`Patrimonio al 31-12-${anio}`, d.total_patrimonio)}
                    ${fila(`${resultado >= 0 ? 'Utilidad' : 'Pérdida'} del ${anio} (pasa a resultados acumulados)`, Math.abs(resultado))}</tbody></table>`
                + (problemas.length ? `<p class="small text-start fw-semibold mb-1">Revise antes el ${anio}: lo que falte no entrará en los saldos.</p>` + lista(problemas, 'warning') : '')
                + lista(d.avisos || [], 'warning')
                + (posibles.length ? `<div class="d-flex flex-wrap justify-content-center gap-2 mb-2">${botonesAsientos(posibles).join('')}</div>` : '')
                + `<div class="small text-start">Al aceptar:<ul class="mb-2 ps-3">
                    <li>Se registran los saldos iniciales con fecha ${esc(fechaDMY(d.fecha_apertura))}.</li>
                    <li>Se cierra el ejercicio ${anio}: <b>ya no se podrán registrar ni modificar documentos de ese año</b>.</li>
                    <li>Se puede deshacer en <b>Cierre del Ejercicio → Revertir cierre</b>.</li></ul>
                    <span class="text-muted">Para elegir desde qué fecha se suman los saldos («Saldos desde»), use el módulo Cierre del Ejercicio.</span></div>`,
            input: 'checkbox',
            inputPlaceholder: posibles.length ? 'Revisé esos asientos: no son saldos iniciales' : `La contabilidad del ${anio} está completa`,
            inputValidator: v => v ? undefined : 'Marque la casilla para continuar.',
            showCancelButton: true, focusCancel: true, reverseButtons: true,
            confirmButtonText: `Traer saldos y cerrar ${anio}`, cancelButtonText: 'Cancelar',
            didOpen: enlazarBotones,
        });
        if (!r.isConfirmed) return false;

        Swal.fire({ title: 'Registrando los saldos iniciales…', allowOutsideClick: false, allowEscapeKey: false, didOpen: () => Swal.showLoading() });
        const cuerpo = new FormData();
        cuerpo.append('anio', anio);
        cuerpo.append('saldos_desde', d.saldos_desde || ''); // el mismo punto de partida de la vista previa
        cuerpo.append('observaciones', 'Generado desde el aviso de saldos iniciales');
        cuerpo.append('token_guardado', token);
        const json = await pedir(`${raiz()}cierre_ejercicio/generar`, { method: 'POST', body: cuerpo });
        if (!json.ok) {
            await Swal.fire({ icon: 'error', title: 'No se registraron los saldos', text: json.error || 'Intente de nuevo.' });
            return false;
        }
        await Swal.fire({ icon: 'success', title: 'Listo', text: `Los saldos del ${anio} ya están en el reporte.`, timer: 2500 });
        generarReporte();
        return false;
    }
})();
