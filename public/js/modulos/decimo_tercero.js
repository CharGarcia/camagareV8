/**
 * Décimo Tercero (Nómina): calcular declaración, editar empleados y exportar CSV.
 * El pago se hace desde Egresos → Nómina (no desde aquí).
 */
(function (window, document) {
    'use strict';

    const urlModulo = BASE_URL + '/modulos/decimo-tercero';
    const $ = (id) => document.getElementById(id);
    const money = (v) => '$' + (parseFloat(v) || 0).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const fecha = (v) => v ? new Date(v + 'T00:00:00').toLocaleDateString('es-EC') : '—';

    let modalCalcularInst = null;
    let modalDetalleInst = null;
    const getModalCalcular = () => modalCalcularInst || (modalCalcularInst = new bootstrap.Modal($('modalCalcularDt')));
    const getModalDetalle = () => modalDetalleInst || (modalDetalleInst = new bootstrap.Modal($('modalDetalleDt')));

    // ─── Calcular ────────────────────────────────────────────────────────────
    window.abrirModalCalcular = function () {
        const form = $('formCalcularDt');
        if (form) form.reset();
        $('dt_calc_anio').value = window.DT_ANIO_ACTUAL || new Date().getFullYear();
        getModalCalcular().show();
    };

    const formCalcular = $('formCalcularDt');
    if (formCalcular) {
        formCalcular.addEventListener('submit', async () => {
            const btn = $('btnCalcularDt');
            const restaurar = () => { btn.disabled = false; btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Calcular'; };
            btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>';
            try {
                const resp = await fetch(`${urlModulo}/calcularAjax`, { method: 'POST', body: new FormData(formCalcular) });
                const json = await resp.json();
                if (json.ok) {
                    Swal.fire({ icon: 'success', title: 'Calculado', text: json.msg, timer: 1400, showConfirmButton: false });
                    setTimeout(() => {
                        restaurar();
                        getModalCalcular().hide();
                        window.dispatchEvent(new CustomEvent('decimoTerceroActualizado'));
                    }, 1400);
                } else {
                    Swal.fire({ icon: 'error', title: 'Atención', text: json.error || 'No se pudo calcular.' });
                    restaurar();
                }
            } catch (e) {
                Swal.fire({ icon: 'error', title: 'Error de Red', text: 'No se pudo conectar con el servidor.' });
                restaurar();
            }
        });
    }

    // ─── Ver / detalle ───────────────────────────────────────────────────────
    // Al abrir un décimo ya generado se recalcula automáticamente (mismo año y base)
    // para reflejar roles nuevos o corregidos antes de mostrar el detalle, igual que
    // Décimo Cuarto. El recálculo conserva lo editado a mano y no toca a los empleados
    // con pago registrado (DecimoTerceroService::calcular). Solo si el usuario puede crear.
    window.abrirModalVer = async function (tr) {
        const rowData = (tr instanceof HTMLElement) ? JSON.parse(tr.dataset.row) : tr;
        const id = rowData.id;
        if (!id) return;
        $('dt_det_id').value = id;
        getModalDetalle().show();
        document.getElementById('dt-modal-loader')?.classList.remove('d-none');

        try {
            let avisoRecalculo = '';
            if (window.DT_PUEDE_CALCULAR && rowData.anio && rowData.base_calculo) {
                try {
                    const fdCalc = new FormData();
                    fdCalc.append('anio', rowData.anio);
                    fdCalc.append('base_calculo', rowData.base_calculo);
                    const respCalc = await fetch(`${urlModulo}/calcularAjax`, { method: 'POST', body: fdCalc });
                    const jsonCalc = await respCalc.json();
                    if (jsonCalc.ok) {
                        window.dispatchEvent(new CustomEvent('decimoTerceroActualizado'));
                    } else {
                        avisoRecalculo = jsonCalc.error || 'No se pudo actualizar automáticamente.';
                    }
                } catch (e) {
                    avisoRecalculo = 'No se pudo actualizar automáticamente (sin conexión).';
                }
            }

            const resp = await fetch(`${urlModulo}/getDetalleAjax?id=${id}`);
            const res = await resp.json();
            if (!res.ok) return;
            const totalPagado = (res.detalle || []).reduce((s, f) => s + (parseFloat(f.monto_pagado) || 0), 0);
            pintarResumen(res.cabecera, totalPagado, avisoRecalculo);
            pintarEmpleados(res.detalle);
        } catch (e) {
        } finally {
            document.getElementById('dt-modal-loader')?.classList.add('d-none');
        }
    };

    function pintarResumen(c, totalPagado, avisoRecalculo) {
        $('dt_det_titulo').textContent = `${c.anio}`;
        $('dt_r_anio').textContent = c.anio;
        $('dt_r_base').textContent = c.base_calculo === 'todos' ? 'Todos los ingresos' : 'Solo IESS';
        $('dt_r_periodo').textContent = `${fecha(c.fecha_desde)} — ${fecha(c.fecha_hasta)}`;
        $('dt_r_limite').textContent = fecha(c.fecha_limite_pago);
        $('dt_r_empleados').textContent = c.total_empleados;
        $('dt_r_total').textContent = money(c.total_valor);
        $('dt_r_pagado').textContent = money(totalPagado);

        const tienePagos = totalPagado > 0;
        const btnAnular = $('btnAnularDt');
        if (btnAnular) btnAnular.classList.toggle('d-none', tienePagos);

        const avisoEl = $('dt_aviso_recalculo');
        if (avisoEl) {
            avisoEl.textContent = avisoRecalculo || '';
            avisoEl.classList.toggle('d-none', !avisoRecalculo);
        }
    }

    function tipoPagoSelect(valorActual, idDetalle) {
        const opciones = [['P', 'Pago Directo'], ['A', 'Acreditación'], ['RP', 'Retención Pago Directo'], ['RA', 'Retención Acreditación']];
        return `<select class="form-select form-select-sm shadow-none" style="padding:0 4px;height:24px;font-size:0.78rem;"
                        onchange="window.guardarCampoDt(${idDetalle}, 'tipo_pago', this.value)">
                    ${opciones.map(([v, l]) => `<option value="${v}" ${v === valorActual ? 'selected' : ''}>${l}</option>`).join('')}
                </select>`;
    }

    function pintarEmpleados(filas) {
        const tbody = $('dt_tbody_empleados');
        if (!tbody) return;
        const aviso = $('dt_aviso_meses');
        if (!filas.length) {
            tbody.innerHTML = '<tr><td colspan="14" class="text-center text-muted py-3">Sin empleados.</td></tr>';
            if (aviso) aviso.classList.add('d-none');
            return;
        }
        // Empleados con menos meses de rol que meses laborados y sin nada cargado como
        // "fuera del sistema": su décimo está saliendo corto.
        let incompletos = 0;
        tbody.innerHTML = filas.map(f => {
            const mensualiza = (f.mensualiza === true || f.mensualiza === 't' || f.mensualiza === '1');
            const discapacidad = (f.discapacidad === true || f.discapacidad === 't' || f.discapacidad === '1');
            const pagado = parseFloat(f.monto_pagado) || 0;
            const fuera = parseFloat(f.ingresos_fuera_sistema) || 0;
            const enRoles = Math.max(0, Math.round(((parseFloat(f.total_ganado) || 0) - fuera) * 100) / 100);
            // meses_con_rol llega null en declaraciones calculadas antes de existir la columna.
            const mesesRol = (f.meses_con_rol === null || f.meses_con_rol === undefined || f.meses_con_rol === '') ? null : parseInt(f.meses_con_rol, 10);
            const mesesLab = Math.min(12, Math.ceil((parseInt(f.dias_laborados, 10) || 0) / 30));
            const faltan = mesesRol === null ? 0 : Math.max(0, mesesLab - mesesRol);
            let celdaMeses = '<span class="text-muted">—</span>';
            if (mesesRol !== null) {
                if (faltan > 0 && fuera <= 0 && !mensualiza) {
                    incompletos++;
                    celdaMeses = `<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25" title="Faltan ${faltan} mes(es) de rol: el total ganado no incluye esos meses. Complete «Fuera del sistema».">${mesesRol} de ${mesesLab}</span>`;
                } else if (faltan > 0) {
                    celdaMeses = `<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25" title="Faltan ${faltan} mes(es) de rol${fuera > 0 ? ', ya completados con «Fuera del sistema»' : ''}.">${mesesRol} de ${mesesLab}</span>`;
                } else {
                    celdaMeses = `<span class="text-muted">${mesesRol} de ${mesesLab}</span>`;
                }
            }
            // Sugerido = sueldo base ÷ 30 × días sin rol (lo calcula el servidor, solo para
            // quien tiene menos meses de rol que meses laborados).
            const sugerido = parseFloat(f.fuera_sugerido) || 0;
            const esManual = (f.fuera_sistema_manual === true || f.fuera_sistema_manual === 't' || f.fuera_sistema_manual === '1');
            const sueldo = parseFloat(f.sueldo_base) || 0;
            const diasSinRol = parseInt(f.dias_sin_rol, 10) || 0;
            let ayudaFuera = '';
            if (sugerido > 0 && Math.abs(sugerido - fuera) >= 0.005) {
                ayudaFuera = `<button type="button" class="btn btn-link p-0 text-warning" style="line-height:1;font-size:0.85rem;"
                        title="Sugerido: ${money(sugerido)} = sueldo base ${money(sueldo)} ÷ 30 × ${diasSinRol} días sin rol. Clic para usarlo."
                        onclick="window.guardarCampoDt(${f.id}, 'ingresos_fuera_sistema', '${sugerido.toFixed(2)}')"><i class="bi bi-magic"></i></button>`;
            } else if (fuera > 0 && !esManual) {
                ayudaFuera = `<i class="bi bi-cpu text-info" style="font-size:0.8rem;" title="Valor puesto por el sistema: sueldo base ${money(sueldo)} ÷ 30 × ${diasSinRol} días sin rol. Se vuelve a calcular en cada recálculo; si lo cambia a mano, se conserva el suyo."></i>`;
            }
            return `<tr>
                <td><code class="text-secondary">${f.identificacion || ''}</code></td>
                <td><input class="form-control form-control-sm shadow-none" style="padding:0 4px;height:24px;font-size:0.78rem;" value="${(f.nombres || '').replace(/"/g, '&quot;')}" onchange="window.guardarCampoDt(${f.id}, 'nombres', this.value)"></td>
                <td><input class="form-control form-control-sm shadow-none" style="padding:0 4px;height:24px;font-size:0.78rem;" value="${(f.apellidos || '').replace(/"/g, '&quot;')}" onchange="window.guardarCampoDt(${f.id}, 'apellidos', this.value)"></td>
                <td class="text-center">${f.dias_laborados}</td>
                <td class="text-center">${celdaMeses}</td>
                <td class="text-end text-muted">${money(enRoles)}</td>
                <td class="text-end"><div class="d-flex align-items-center justify-content-end gap-1">${ayudaFuera}<input type="number" step="0.01" min="0" class="form-control form-control-sm shadow-none text-end" style="padding:0 4px;height:24px;font-size:0.78rem;min-width:90px;" value="${fuera}" title="Lo ganado en los meses que no tienen rol en el sistema" onchange="window.guardarCampoDt(${f.id}, 'ingresos_fuera_sistema', this.value)"></div></td>
                <td class="text-end">${money(f.total_ganado)}</td>
                <td class="text-end fw-bold" id="dt_valor_${f.id}">${money(f.valor)}</td>
                <td class="text-end ${pagado > 0 ? 'text-success fw-bold' : 'text-muted'}">${money(pagado)}</td>
                <td class="text-center">${mensualiza ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<span class="text-muted">—</span>'}</td>
                <td>${tipoPagoSelect(f.tipo_pago, f.id)}</td>
                <td class="text-center"><input type="checkbox" class="form-check-input" ${discapacidad ? 'checked' : ''} onchange="window.guardarCampoDt(${f.id}, 'discapacidad', this.checked ? 1 : 0)"></td>
                <td><input type="number" step="0.01" min="0" class="form-control form-control-sm shadow-none text-end" style="padding:0 4px;height:24px;font-size:0.78rem;" value="${parseFloat(f.valor_retencion) || 0}" onchange="window.guardarCampoDt(${f.id}, 'valor_retencion', this.value)"></td>
            </tr>`;
        }).join('');
        if (aviso) {
            aviso.classList.toggle('d-none', incompletos === 0);
            aviso.innerHTML = incompletos === 0 ? '' :
                `<i class="bi bi-exclamation-triangle me-1"></i><b>${incompletos} empleado(s)</b> tienen menos meses de rol en el sistema que meses laborados, así que su décimo está saliendo menor. Si ya trabajaban antes de usar el sistema, escriba en <b>Fuera del sistema</b> lo que ganaron en esos meses, o use la varita <i class="bi bi-magic"></i> para tomar el valor sugerido (sueldo base × meses sin rol).`;
        }
    }

    window.guardarCampoDt = async function (idDetalle, campo, valor) {
        try {
            const fd = new FormData();
            fd.append('id', idDetalle);
            fd.append(campo, valor);
            const resp = await fetch(`${urlModulo}/actualizarDetalleAjax`, { method: 'POST', body: fd });
            const json = await resp.json();
            if (!json.ok) {
                Swal.fire({ icon: 'error', title: 'No se pudo guardar', text: json.error });
                return;
            }
            // Si se editó lo ganado fuera del sistema, el backend recalculó el total ganado,
            // el valor y el total de la declaración: refrescamos grilla y resumen.
            if (campo === 'ingresos_fuera_sistema') {
                const id = $('dt_det_id').value;
                const resp2 = await fetch(`${urlModulo}/getDetalleAjax?id=${id}`);
                const res2 = await resp2.json();
                if (res2.ok) {
                    const totalPagado = (res2.detalle || []).reduce((s, f) => s + (parseFloat(f.monto_pagado) || 0), 0);
                    pintarResumen(res2.cabecera, totalPagado);
                    pintarEmpleados(res2.detalle);
                    window.dispatchEvent(new CustomEvent('decimoTerceroActualizado')); // total del listado
                }
            }
        } catch (e) {}
    };

    // ─── Anular ──────────────────────────────────────────────────────────────
    window.anularDecimoTercero = async function () {
        const id = $('dt_det_id').value;
        if (!id) return;
        const r = await Swal.fire({ title: '¿Anular esta declaración?', text: 'Se eliminará lógicamente y podrá volver a calcularla.', icon: 'warning', showCancelButton: true, confirmButtonColor: '#d33', confirmButtonText: 'Sí, anular', cancelButtonText: 'Cancelar' });
        if (!r.isConfirmed) return;
        try {
            const fd = new FormData(); fd.append('id', id);
            const resp = await fetch(`${urlModulo}/anularAjax`, { method: 'POST', body: fd });
            const json = await resp.json();
            if (json.ok) {
                Swal.fire({ icon: 'success', title: 'Anulada', timer: 1300, showConfirmButton: false });
                setTimeout(() => {
                    getModalDetalle().hide();
                    window.dispatchEvent(new CustomEvent('decimoTerceroActualizado'));
                }, 1300);
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: json.error });
            }
        } catch (e) {}
    };

    // ─── Exportar CSV ────────────────────────────────────────────────────────
    window.exportarCsv = function (id) {
        const idFinal = id || $('dt_det_id').value;
        if (!idFinal) return;
        CMG_descargar(`${urlModulo}/exportarCsv?id=${idFinal}`);
    };

    // ─── PDF borrador (revisión antes del formulario del Ministerio) ─────────
    window.exportarBorradorPdf = function (id) {
        const idFinal = id || $('dt_det_id').value;
        if (!idFinal) return;
        CMG_pdfDocumento(`${urlModulo}/exportarBorradorPdf?id=${idFinal}`);
    };

})(window, document);
