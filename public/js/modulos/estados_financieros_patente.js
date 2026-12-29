/**
 * Estados Financieros — tipo de reporte «Patente municipal y 1,5 por mil».
 * Valor aproximado de los dos impuestos municipales con el Estado de Situación del rango
 * elegido (normalmente el año anterior al de la declaración). La tabla de la patente
 * (tramos de patrimonio de la ordenanza del cantón) la carga cada empresa.
 * Servidor: EstadosFinancierosController::patenteAjax / getPatenteTramosAjax /
 * guardarPatenteTramosAjax → App\Services\modulos\PatenteMunicipalService.
 *
 * Usa de la vista: urlBase, EF_establecimiento(), EF_avisoPeriodosCerrados(), CMG_fechasDesdeMeses().
 */
(function () {
    'use strict';

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const money = v => (Number(v) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const fechaDMY = f => f ? `${f.substring(8, 10)}-${f.substring(5, 7)}-${f.substring(0, 4)}` : '';
    const $ = id => document.getElementById(id);

    /** Al elegir (o dejar) el tipo de reporte: campos propios, indicadores y año anterior. */
    window.EF_patenteTipo = function (activo) {
        const campos = $('ef-patente-campos');
        if (campos) {
            campos.classList.toggle('d-none', !activo);
            campos.classList.toggle('d-flex', activo);
        }
        if (!activo) return;
        ['1,5 por mil', 'Patente', 'Total aproximado', 'Patrimonio'].forEach((r, i) => {
            const l = $(`ef-stat-label-${i + 1}`);
            if (l) l.textContent = r;
        });
        // Se declara con el balance del año anterior: se proponen esas fechas.
        const selAnio = $('filtro_anio');
        const anterior = String(new Date().getFullYear() - 1);
        if (selAnio && [...selAnio.options].some(o => o.value === anterior)) {
            selAnio.value = anterior;
            if ($('filtro_mes_desde')) { $('filtro_mes_desde').value = '1'; $('filtro_mes_hasta').value = '12'; }
            if (typeof CMG_fechasDesdeMeses === 'function') CMG_fechasDesdeMeses();
        } else {
            $('fecha_inicio').value = `${anterior}-01-01`;
            $('fecha_fin').value = `${anterior}-12-31`;
            if (typeof CMG_mesesDesdeFechas === 'function') CMG_mesesDesdeFechas();
        }
    };

    function stats(d) {
        const vals = [d.mil.valor, d.patente ? d.patente.valor : null, d.total, d.patrimonio];
        vals.forEach((v, i) => {
            const el = $(`ef-stat-valor-${i + 1}`);
            if (!el) return;
            el.textContent = v === null ? '—' : money(v);
            el.className = 'cmg-control-card__stat-value';
        });
    }

    function pintar(d, avisoPeriodos, asientosPorCorregir, saldosIniciales) {
        const fila = ([concepto, valor, tipo]) => {
            if (tipo === 'nota') {
                return `<tr><td colspan="2" class="small fst-italic text-muted ps-3">${esc(concepto)}</td></tr>`;
            }
            const cls = tipo === 'total' ? 'fw-bold table-light text-primary'
                : tipo === 'subtotal' ? 'fw-semibold text-primary' : '';
            return `<tr class="${cls}">
                <td class="${tipo === 'resta' ? 'ps-4' : ''}">${esc(concepto)}</td>
                <td class="text-end text-nowrap" style="width:160px;">${valor === null ? '' : money(valor)}</td>
            </tr>`;
        };
        const secciones = d.secciones.map(s => `
            <tr><th colspan="2" class="bg-primary bg-opacity-10 text-primary small">${esc(s.titulo)}</th></tr>
            ${s.filas.map(fila).join('')}`).join('');
        const avisos = (d.avisos || []).length
            ? `<div class="alert alert-warning small py-2 mb-3"><i class="bi bi-exclamation-triangle me-1"></i>${d.avisos.map(esc).join('<br>')}</div>` : '';
        const cab = [
            `Balance del ${fechaDMY(d.fecha_inicio)} al ${fechaDMY(d.fecha_fin)}`,
            `declaración ${d.anio_declaracion}`,
            d.canton ? `cantón ${esc(d.canton)}` : null,
            d.obligado ? 'obligado a llevar contabilidad' : 'no obligado a llevar contabilidad',
        ].filter(Boolean).join(' · ');

        $('content-reporte').innerHTML = (typeof EF_avisoPeriodosCerrados === 'function' ? EF_avisoPeriodosCerrados(avisoPeriodos, asientosPorCorregir, saldosIniciales) : '') + `
            <div class="mx-auto" style="max-width:820px;">
                <h6 class="fw-bold mb-1"><i class="bi bi-building me-2 text-primary"></i>Patente municipal y 1,5 por mil — valor aproximado</h6>
                <p class="small text-muted mb-2">${cab}</p>
                ${avisos}
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-2" data-sin-cabecera-fija>
                        <thead><tr><th>Concepto</th><th class="text-end">Valor (USD)</th></tr></thead>
                        <tbody>${secciones}</tbody>
                        <tfoot><tr class="fw-bold fs-6 text-primary" style="border-top:2px solid;">
                            <td>TOTAL APROXIMADO A PAGAR</td><td class="text-end">${money(d.total)}</td>
                        </tr></tfoot>
                    </table>
                </div>
                <p class="small text-muted mb-0"><i class="bi bi-info-circle me-1"></i>Es un estimado con el Estado de Situación del sistema
                    (mismos saldos que el reporte). El valor oficial lo da la declaración en el municipio. La patente usa la tabla que la
                    empresa cargó de la ordenanza de su cantón (botón <strong>Tabla de la patente</strong>); la ley la limita a un mínimo de
                    USD 10 y un máximo de USD 25.000 (COOTAD art. 548). El 1,5 por mil resta el pasivo corriente y los pasivos contingentes
                    (art. 553); si la empresa opera en varios cantones se reparte entre ellos según los ingresos de cada uno.</p>
            </div>`;
        stats(d);
    }

    /** «Mostrar» con el tipo de reporte Patente. */
    window.EF_patenteMostrar = async function () {
        const btn = $('btnGenerar');
        if (btn.disabled) return;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Calculando...';
        $('loader-reporte')?.classList.remove('d-none');
        $('content-reporte').innerHTML = '';
        try {
            const qs = new URLSearchParams({
                fecha_inicio: $('fecha_inicio').value,
                fecha_fin: $('fecha_fin').value,
                contingentes: $('ef-patente-contingentes').value || '0',
                id_establecimiento: typeof EF_establecimiento === 'function' ? EF_establecimiento() : '',
            });
            const resp = await fetch(`${urlBase}/patenteAjax?${qs}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const json = await resp.json();
            if (!json.success) throw new Error(json.error || 'No se pudo calcular.');
            pintar(json.data, json.avisoPeriodosCerrados, json.asientosPorCorregir, json.saldosIniciales);
        } catch (e) {
            $('content-reporte').innerHTML = `<div class="alert alert-danger small">${esc(e.message || 'Error de red o servidor.')}</div>`;
        } finally {
            $('loader-reporte')?.classList.add('d-none');
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-search me-1"></i>Mostrar';
        }
    };

    // ── Tabla de la patente (tramos de la ordenanza) ─────────────────────────────────────

    function modal() {
        let el = $('modalEfPatenteTramos');
        if (el) return el;
        const edita = !!window.EF_PATENTE_PUEDE_EDITAR;
        document.body.insertAdjacentHTML('beforeend', `
        <div class="modal fade" id="modalEfPatenteTramos" tabindex="-1" aria-hidden="true">
          <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
              <div class="modal-header py-2">
                <h6 class="modal-title fw-bold"><i class="bi bi-table text-primary me-2"></i>Tabla de la patente municipal</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
              </div>
              <div class="modal-body">
                <p class="small text-muted mb-2">Copie los tramos de la <strong>ordenanza de patente de su cantón</strong>
                  (tabla por patrimonio). Para cada tramo: <em>impuesto = fracción básica + (patrimonio − desde) × % sobre el excedente</em>.
                  Deje «Hasta» vacío en el último tramo («en adelante»). El resultado se ajusta siempre al mínimo de USD 10 y al
                  máximo de USD 25.000 de la ley. Una tarifa fija (p. ej. USD 15 en Quito para quien no lleva contabilidad) es un
                  solo tramo desde 0, con esa fracción básica y 0 %.</p>
                <div id="efPatenteReferencia" class="mb-2"></div>
                <table class="table table-sm align-middle mb-2">
                  <thead class="table-light"><tr>
                    <th>Desde (USD)</th><th>Hasta (USD)</th><th>Fracción básica (USD)</th><th>% sobre el excedente</th><th style="width:34px;"></th>
                  </tr></thead>
                  <tbody id="efPatenteTramosCuerpo"></tbody>
                </table>
                ${edita ? '<button type="button" class="btn btn-outline-primary btn-sm" id="efPatenteTramoAgregar"><i class="bi bi-plus-lg me-1"></i>Agregar tramo</button>'
                        : '<p class="small text-muted mb-0">Solo lectura: para cambiarla necesita permiso de modificar Estados Financieros.</p>'}
                ${edita ? `<div class="border rounded-3 p-2 mt-3 bg-light">
                  <div class="form-check mb-1">
                    <input class="form-check-input" type="checkbox" id="efPatenteCompartir">
                    <label class="form-check-label small fw-semibold" for="efPatenteCompartir" id="efPatenteCompartirLbl">Compartir como referencia para las empresas de mi cantón</label>
                  </div>
                  <div class="small text-muted mb-2" id="efPatenteCompartirNota">Las demás empresas de su cantón sin tabla propia la usarán para el cálculo. No se muestra qué empresa la compartió.</div>
                  <div class="d-flex flex-wrap gap-2 d-none" id="efPatenteCompartirCampos">
                    <div style="flex:1 1 320px;"><label class="form-label small mb-0" for="efPatenteFuente">Fuente (ordenanza, número y fecha) *</label>
                      <input type="text" maxlength="300" class="form-control form-control-sm" id="efPatenteFuente" placeholder="Ej.: Ordenanza … publicada en el R.O. … del dd-mm-aaaa"></div>
                    <div style="width:200px;"><label class="form-label small mb-0" for="efPatenteTno">Tarifa única no obligados (USD)</label>
                      <input type="number" min="0" step="0.01" class="form-control form-control-sm text-end" id="efPatenteTno" placeholder="Opcional"></div>
                  </div>
                </div>` : ''}
              </div>
              <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
                ${edita ? '<button type="button" class="btn btn-primary btn-sm" id="efPatenteTramosGuardar"><i class="bi bi-save me-1"></i>Guardar</button>' : ''}
              </div>
            </div>
          </div>
        </div>`);
        el = $('modalEfPatenteTramos');
        $('efPatenteTramoAgregar')?.addEventListener('click', () => {
            const filas = leerFilas();
            const ult = filas[filas.length - 1];
            agregarFila({ desde: ult && ult.hasta !== '' ? ult.hasta : '', hasta: '', fraccion_basica: '', porcentaje_excedente: '' });
        });
        $('efPatenteTramosGuardar')?.addEventListener('click', guardar);
        $('efPatenteCompartir')?.addEventListener('change', e => $('efPatenteCompartirCampos').classList.toggle('d-none', !e.target.checked));
        return el;
    }

    const inp = (campo, v, edita) => `<td class="p-0"><input type="number" min="0" step="0.0001" data-campo="${campo}"
        class="form-control form-control-sm border-0 text-end" style="padding:0 4px;height:24px;font-size:.8rem;"
        value="${v === null || v === undefined ? '' : esc(v)}" ${edita ? '' : 'disabled'}></td>`;

    function agregarFila(t) {
        const edita = !!window.EF_PATENTE_PUEDE_EDITAR;
        const tr = document.createElement('tr');
        tr.innerHTML = inp('desde', t.desde, edita) + inp('hasta', t.hasta, edita) + inp('fraccion_basica', t.fraccion_basica, edita)
            + inp('porcentaje_excedente', t.porcentaje_excedente, edita)
            + `<td class="p-0 text-center">${edita ? '<button type="button" class="btn btn-sm btn-link text-danger p-0" title="Quitar tramo"><i class="bi bi-x-lg"></i></button>' : ''}</td>`;
        tr.querySelector('button')?.addEventListener('click', () => tr.remove());
        $('efPatenteTramosCuerpo').appendChild(tr);
    }

    function leerFilas() {
        return [...$('efPatenteTramosCuerpo').querySelectorAll('tr')].map(tr => {
            const o = {};
            tr.querySelectorAll('input[data-campo]').forEach(i => { o[i.dataset.campo] = i.value.trim(); });
            return o;
        }).filter(o => Object.values(o).some(v => v !== ''));
    }

    /** Tabla de referencia del cantón: qué es, de dónde sale y botón para copiarla a la propia. */
    function pintarReferencia(json) {
        const caja = $('efPatenteReferencia');
        const ref = json.referencia;
        const canton = json.canton || 'su cantón';
        const edita = !!window.EF_PATENTE_PUEDE_EDITAR;
        if (!ref) {
            caja.innerHTML = `<div class="small text-muted"><i class="bi bi-info-circle me-1"></i>${esc(canton)} todavía no tiene tabla de
                referencia en el sistema${json.canton ? '' : ' (la empresa no tiene ciudad en su configuración)'}.</div>`;
        } else {
            const origen = ref.origen === 'sistema' ? 'cargada por el sistema' : 'compartida por otra empresa (verifíquela con la ordenanza)';
            caja.innerHTML = `<div class="alert alert-info small py-2 mb-0 d-flex flex-wrap align-items-center gap-2">
                <div class="flex-grow-1"><i class="bi bi-bookmark-check me-1"></i><strong>Referencia de ${esc(canton)}</strong>, ${origen}:
                    ${esc(ref.fuente || 'sin fuente')}${ref.actualizada ? ` · ${esc(ref.actualizada)}` : ''}. ${ref.tramos.length} tramos${
                    ref.tarifa_no_obligados !== null ? ` · no obligados: USD ${money(ref.tarifa_no_obligados)}` : ''}.
                    ${json.tramos.length ? '' : '<br><em>Mientras la empresa no guarde una tabla propia, el cálculo usa esta.</em>'}</div>
                ${edita ? '<button type="button" class="btn btn-sm btn-outline-primary" id="efPatenteUsarRef"><i class="bi bi-download me-1"></i>Copiar a mi tabla</button>' : ''}
            </div>`;
            $('efPatenteUsarRef')?.addEventListener('click', () => {
                $('efPatenteTramosCuerpo').innerHTML = '';
                ref.tramos.forEach(t => agregarFila({ ...t, hasta: t.hasta ?? '' }));
            });
        }
        // Compartir: si el cantón ya tiene referencia, solo el superadministrador la reemplaza.
        const chk = $('efPatenteCompartir');
        if (chk) {
            const bloqueado = !json.canton || (ref && !json.puede_reemplazar_referencia);
            chk.checked = false;
            chk.disabled = bloqueado;
            $('efPatenteCompartirCampos').classList.add('d-none');
            $('efPatenteCompartirLbl').textContent = ref
                ? `Reemplazar la tabla de referencia de ${canton}`
                : `Compartir como referencia para las empresas de ${canton}`;
            $('efPatenteCompartirNota').textContent = !json.canton
                ? 'Para compartirla, registre la ciudad de la empresa en su configuración.'
                : (ref && !json.puede_reemplazar_referencia)
                    ? 'Su cantón ya tiene tabla de referencia: solo el superadministrador puede reemplazarla.'
                    : 'Las demás empresas de su cantón sin tabla propia la usarán para el cálculo. No se muestra qué empresa la compartió.';
        }
    }

    window.EF_patenteTablaAbrir = async function () {
        const el = modal();
        $('efPatenteTramosCuerpo').innerHTML = '<tr><td colspan="5" class="text-center text-muted small py-3">Cargando…</td></tr>';
        bootstrap.Modal.getOrCreateInstance(el).show();
        try {
            const resp = await fetch(`${urlBase}/getPatenteTramosAjax`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const json = await resp.json();
            if (!json.success) throw new Error(json.error || 'No se pudo leer la tabla.');
            $('efPatenteTramosCuerpo').innerHTML = '';
            (json.tramos.length ? json.tramos : [{ desde: 0, hasta: '', fraccion_basica: '', porcentaje_excedente: '' }]).forEach(agregarFila);
            pintarReferencia(json);
        } catch (e) {
            $('efPatenteTramosCuerpo').innerHTML = `<tr><td colspan="5" class="text-danger small">${esc(e.message)}</td></tr>`;
        }
    };

    let guardando = false;
    async function guardar() {
        if (guardando) return;
        guardando = true;
        const btn = $('efPatenteTramosGuardar');
        btn.disabled = true;
        try {
            const compartir = !!$('efPatenteCompartir')?.checked;
            const body = new URLSearchParams({
                tramos: JSON.stringify(leerFilas()),
                compartir: compartir ? '1' : '0',
                fuente: compartir ? $('efPatenteFuente').value : '',
                tarifa_no_obligados: compartir ? $('efPatenteTno').value : '',
            });
            const resp = await fetch(`${urlBase}/guardarPatenteTramosAjax`, {
                method: 'POST', body, headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const json = await resp.json();
            if (!json.success) throw new Error(json.error || 'No se pudo guardar.');
            bootstrap.Modal.getOrCreateInstance(modal()).hide();
            Swal.fire({ icon: 'success', title: 'Tabla guardada', text: 'Pulse «Mostrar» para recalcular la patente.', timer: 2200, showConfirmButton: false });
        } catch (e) {
            Swal.fire({ icon: 'warning', title: 'Revise la tabla', text: e.message });
        } finally {
            guardando = false;
            btn.disabled = false;
        }
    }
})();
