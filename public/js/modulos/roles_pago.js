/**
 * Roles de Pago (Nómina):
 *  - modalRol: Nuevo (tipo/mes/año + N° condicional) + Generar.
 *  - modalRolVer: listado de empleados del rol con buscador.
 *  - modalRolEmp: detalle de un empleado (General / Provisiones / Asiento contable).
 */
(function (window, document) {
    'use strict';

    const urlModulo = BASE_URL + '/modulos/roles-pago';
    let mNuevo = null, mVer = null, mEmp = null;
    let rolActual = null; // { id, estado } del rol abierto en modalRolVer
    const form = document.getElementById('formRol');

    const TIPOS = { MENSUAL: 'Rol Mensual', QUINCENA: 'Quincena', SEMANAL: 'Semanal' };
    const ESTILO_TIPO = { MENSUAL: { c: 'info', i: 'bi-calendar-month' }, QUINCENA: { c: 'dark', i: 'bi-calendar2-week' }, SEMANAL: { c: 'warning', i: 'bi-calendar-week' } };
    const ESTADOS = { borrador: 'Borrador', generado: 'Generado', pagado: 'Pagado', contabilizado: 'Contabilizado', anulado: 'Anulado' };
    const COLOR = { borrador: 'secondary', generado: 'info', pagado: 'success', contabilizado: 'primary', anulado: 'danger' };
    const MESES = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
    const PAGO = {
        pagado:    { c: 'success',   t: 'Pagado',         i: 'bi-check-circle-fill' },
        parcial:   { c: 'warning',   t: 'Pago parcial',   i: 'bi-hourglass-split' },
        pendiente: { c: 'secondary', t: 'Pago pendiente', i: 'bi-cash-coin' },
        en_contra: { c: 'danger',    t: 'En contra',      i: 'bi-exclamation-octagon-fill' },
        sin_valor: { c: 'secondary', t: 'Sin valor a pagar', i: 'bi-dash-circle' }
    };
    // Estado de pago de una línea: lo calcula el servidor (RolPagoRepository::estadoPago).
    const estadoPagoDe = d => PAGO[d.estado_pago] || PAGO.pendiente;
    // Badge del estado de pago. En el listado del rol (clicable=true) abre la ficha del
    // empleado directo en la pestaña «Pago», donde se ven los egresos que lo pagaron.
    const pagoBadge = (d, clicable) => {
        const p = estadoPagoDe(d);
        const pagado = money(d.pagado || 0);
        const saldo  = money(d.saldo != null ? d.saldo : d.neto);
        const title  = `Pagado ${pagado} · Saldo ${saldo}` + (clicable ? ' · Clic para ver el detalle del pago' : '');
        const click  = clicable ? ` role="button" onclick="event.stopPropagation(); window.rolEmpDetalle(${d.id}, 'pago')"` : '';
        return `<span class="badge bg-${p.c} bg-opacity-10 text-${p.c} border border-${p.c} border-opacity-25" style="font-size:0.66rem;${clicable ? 'cursor:pointer;' : ''}" title="${title}"${click}><i class="bi ${p.i} me-1"></i>${p.t}</span>`;
    };

    const $ = (id) => document.getElementById(id);
    const money = (v) => '$' + (parseFloat(v) || 0).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const esc = (s) => (s == null ? '' : String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c])));

    const modalNuevo = () => (mNuevo = mNuevo || (typeof bootstrap !== 'undefined' ? new bootstrap.Modal($('modalRol')) : null));
    const modalVer = () => (mVer = mVer || (typeof bootstrap !== 'undefined' ? new bootstrap.Modal($('modalRolVer')) : null));
    const modalEmp = () => (mEmp = mEmp || (typeof bootstrap !== 'undefined' ? new bootstrap.Modal($('modalRolEmp')) : null));

    // ─── Nuevo ───────────────────────────────────────────────────────────────
    window.rolToggleNumero = function () {
        const tipo = $('rol_tipo_rol').value;
        const cont = $('rol_container_numero'), sel = $('rol_numero_periodo'), lbl = $('rol_label_numero');
        if (tipo === 'MENSUAL') { sel.innerHTML = '<option value="0">-</option>'; cont.classList.add('d-none'); return; }
        // Una sola quincena por mes: no hay número que elegir.
        if (tipo === 'QUINCENA') { sel.innerHTML = '<option value="1">1</option>'; cont.classList.add('d-none'); return; }
        const max = 5;
        lbl.textContent = 'Semana';
        let opts = '';
        for (let i = 1; i <= max; i++) opts += `<option value="${i}">${i}</option>`;
        sel.innerHTML = opts;
        cont.classList.remove('d-none');
    };

    // Guardado único (CLAUDE.md §8): clave del formulario de corrida nueva + bandera en curso.
    let rolTokenGuardado = '';
    let rolGenerando = false;

    window.abrirModalCrear = function () {
        if (!form) return;
        rolTokenGuardado = window.CMG_nuevoTokenGuardado ? window.CMG_nuevoTokenGuardado() : '';
        form.reset();
        $('rol_id').value = '';
        window.rolToggleNumero();
        modalNuevo()?.show();
    };

    // Avisa si hay jornadas incompletas (requieren revisión) en el período: el rol
    // tomaría horas estimadas. No bloquea — si no se puede consultar, sigue igual.
    async function avisarJornadasIncompletas() {
        const mes = $('rol_periodo_mes')?.value, anio = $('rol_periodo_anio')?.value;
        if (!mes || !anio) return true;
        try {
            const resp = await fetch(`${BASE_URL}/modulos/jornadas/contarIncompletasAjax?mes=${mes}&anio=${anio}`);
            const j = await resp.json();
            if (!j.ok || !j.incompletas) return true;
            const conf = await Swal.fire({
                icon: 'warning', title: 'Hay jornadas por revisar',
                html: `El período tiene <b>${j.incompletas}</b> jornada(s) incompleta(s) (requieren revisión). ` +
                    `El rol tomaría sus horas <b>estimadas</b>. Conviene revisarlas en <b>Jornadas</b> antes de generar.`,
                showCancelButton: true, confirmButtonText: 'Generar de todos modos', cancelButtonText: 'Revisar primero'
            });
            return conf.isConfirmed;
        } catch (e) {
            return true; // sin acceso a jornadas o error de red: no bloquear
        }
    }

    window.generarRol = async function () {
        // Un generado a la vez: el aviso de jornadas (fetch + Swal) corre antes de desactivar el
        // botón, y un doble clic en esa espera creaba dos corridas.
        if (rolGenerando) return;
        rolGenerando = true;
        try {
            await generarRolInterno();
        } finally {
            rolGenerando = false;
        }
    };

    async function generarRolInterno() {
        if (!(await avisarJornadasIncompletas())) return;
        const btn = $('btnGenerarRol');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Generando...';
        try {
            const fdC = new FormData(form);
            fdC.append('token_guardado', rolTokenGuardado);
            const respC = await fetch(`${urlModulo}/store`, { method: 'POST', body: fdC });
            const jsonC = await respC.json();
            if (!jsonC.ok) { Swal.fire({ icon: 'error', title: 'Atención', text: jsonC.error || 'No se pudo crear.' }); btn.disabled = false; btn.innerHTML = '<i class="bi bi-gear-fill me-1"></i> Generar'; return; }
            const fd = new FormData(); fd.append('id', jsonC.id);
            const resp = await fetch(`${urlModulo}/generar`, { method: 'POST', body: fd });
            const json = await resp.json();
            if (json.ok) {
                modalNuevo()?.hide();
                renderVer(json.data);
                modalVer()?.show();
                window.dispatchEvent(new CustomEvent('rolGuardado'));
                avisarPendientes(json.data.avisos || [], json.data.empleados_sin_periodo || [], json.data.parciales_pendientes || [], json.data.quincena_en_novedades || [], json.data.en_contra || []);
            } else {
                Swal.fire({ icon: 'error', title: 'Atención', text: json.error || 'No se pudo generar.' });
            }
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error de Red', text: 'No se recibió respuesta del servidor. Vuelva a pulsar Generar: si la corrida ya se había creado, se usará la misma.' });
        }
        btn.disabled = false; btn.innerHTML = '<i class="bi bi-gear-fill me-1"></i> Generar';
    }

    // Botones del footer que dependen de rolActual: mientras se carga/recalcula un
    // rol (getDetalleAjax siempre intenta refrescarlo primero, ver refrescarSiCorresponde
    // en el backend) se deshabilitan para que nadie los use contra el rol anterior
    // que quedó pintado, o contra uno que todavía no terminó de recalcularse.
    function rolverBotonesCarga(cargando) {
        ['rolverBtnPdf', 'rolverBtnRecibos', 'rolverBtnExcel', 'rolverBtnEgresos', 'rolverBtnEliminar'].forEach(id => {
            const b = $(id);
            if (b) b.disabled = cargando;
        });
    }

    // ─── Ver rol: listado de empleados con buscador ──────────────────────────
    window.abrirModalVer = async function (tr) {
        const rowData = (tr instanceof HTMLElement) ? JSON.parse(tr.dataset.row) : tr;
        const id = rowData.id;
        if (!id) return;
        rolActual = null;
        rolverBotonesCarga(true);
        $('rolver_titulo').textContent = 'Rol de Pago';
        $('rolver_estado').classList.add('d-none');
        $('rolver_periodo').textContent = '';
        $('rolver_totales').innerHTML = '';
        $('rolver_avisos').innerHTML = '';
        $('rolver_conteo').textContent = '';
        // El rol puede tener muchos empleados: getDetalleAjax siempre lo recalcula
        // primero (para que quede al día con novedades/reglas actuales, aunque ya
        // esté pagado o contabilizado), así que esto puede tardar — se avisa explícito.
        $('rolver_lista').innerHTML = '<tr><td colspan="5" class="text-center py-5 text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Actualizando rol de pago…</td></tr>';
        $('rolver_buscar').value = '';
        modalVer()?.show();
        try {
            const resp = await fetch(`${urlModulo}/getDetalleAjax?id=${id}`);
            const res = await resp.json();
            if (res.ok) renderVer(res.data);
            else $('rolver_lista').innerHTML = '<tr><td colspan="5" class="text-center py-4 text-danger">No se pudo cargar.</td></tr>';
        } catch (e) {
            $('rolver_lista').innerHTML = '<tr><td colspan="5" class="text-center py-4 text-danger">Error de red.</td></tr>';
        } finally {
            rolverBotonesCarga(false);
        }
    };

    function renderVer(rol) {
        // El texto del período lo arma el servidor (CatalogoRol::nombrePeriodo), igual que en
        // el listado; el fallback solo cubre una respuesta sin ese campo.
        const mes = MESES[parseInt(rol.periodo_mes, 10)] || rol.periodo_mes;
        const num = parseInt(rol.numero_periodo, 10) > 0 ? ' #' + rol.numero_periodo : '';
        const periodoTexto = rol.periodo_texto || `${mes} ${rol.periodo_anio}${num}`;
        // Mismo distintivo por tipo que el listado (CatalogoRol::ESTILO_TIPO).
        const est = ESTILO_TIPO[rol.tipo_rol] || { c: 'secondary', i: 'bi-calendar' };
        $('rolver_titulo').innerHTML = `<i class="bi ${est.i} me-1 text-${est.c}"></i>${esc(TIPOS[rol.tipo_rol] || rol.tipo_rol)}`;
        const badge = $('rolver_estado');
        badge.textContent = ESTADOS[rol.estado] || rol.estado;
        badge.className = 'badge ms-2 bg-' + (COLOR[rol.estado] || 'secondary');
        badge.classList.remove('d-none');
        rolActual = { id: rol.id, estado: rol.estado, tipo_rol: rol.tipo_rol };
        $('rolver_periodo').textContent = periodoTexto;
        $('rolver_totales').innerHTML = `Ingresos <b>${money(rol.total_ingresos)}</b> · Egresos <b>${money(rol.total_egresos)}</b> · Neto <b>${money(rol.total_neto)}</b>`;
        saldoContraDisponible = !!rol.saldo_contra_disponible;
        renderAvisos(rol.avisos || [], rol.empleados_sin_periodo || [], rol.parciales_pendientes || [], rol.quincena_en_novedades || [], rol.en_contra || []);

        const det = rol.detalle || [];
        if (!det.length) { $('rolver_lista').innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted">Sin empleados con conceptos.</td></tr>'; $('rolver_conteo').textContent = ''; return; }

        let rows = '';
        det.forEach(d => {
            rows += `<tr class="rolver-row" role="button" data-nombre="${esc((d.nombres_apellidos || '').toLowerCase())}" data-ident="${esc(d.identificacion || '')}" onclick="window.rolEmpDetalle(${d.id})">
                <td class="ps-3"><b>${esc(d.nombres_apellidos)}</b> <span class="text-muted small">${esc(d.identificacion)}</span></td>
                <td class="text-end text-success">${money(d.total_ingresos)}</td>
                <td class="text-end text-danger">${money(d.total_egresos)}</td>
                <td class="text-end fw-bold${(parseFloat(d.neto) || 0) < 0 ? ' text-danger' : ''}">${money(d.neto)}</td>
                <td class="text-center pe-3" style="white-space:nowrap;">${pagoBadge(d, true)}</td></tr>`;
        });
        $('rolver_lista').innerHTML = rows;
        $('rolver_conteo').textContent = det.length + ' empleados';
    }

    // "Quincena 1 10/2026 de Juan Pérez: $250.00" — semanas/quincenas sin pagar (rol mensual).
    const liParcial = p => `<li>${esc(p.empleado)} — <b>${p.tipo_rol === 'SEMANAL' ? 'Semana' : 'Quincena'} ${esc(p.numero_periodo || '')}</b>: ${money(p.saldo)}</li>`;

    // Empleado en contra: "Juan Pérez — en contra -$45,20 (Préstamo Empresa $120,00; Descuento $30,00)".
    // Se listan los descuentos/cuotas de préstamo de Novedades del rol: son los que se pueden pasar al mes siguiente.
    // Con el SQL del descuento automático aplicado (saldo_contra_disponible), el saldo se descuenta
    // solo el mes siguiente; sin él, el rol no se contabiliza hasta corregirlo.
    let saldoContraDisponible = false;
    const textoEnContra = () => saldoContraDisponible
        ? `Sus descuentos superan lo que gana en este rol, así que el neto es negativo: no hay valor que pagarle. El sistema
           registró un <b>Descuento</b> por ese valor en el <b>mes siguiente</b> (Novedades), que se actualiza o elimina solo si
           este rol cambia. Revise el rol: si prefiere que no salga en contra, pase préstamos o descuentos al mes siguiente en
           <b>Novedades</b> (el rol se recalcula solo):`
        : `Sus descuentos superan lo que gana en este rol, así que el neto es negativo: no hay valor que pagarle
           y el rol <b>no se podrá contabilizar</b> mientras siga así. Revise el rol y, si corresponde, pase préstamos o descuentos
           al mes siguiente en <b>Novedades</b> (el rol se recalcula solo):`;
    const liEnContra = e => {
        const mov = (e.movibles || []).map(m => `${esc(m.concepto)} ${money(m.valor)}`).join('; ');
        let desc = '';
        if (saldoContraDisponible) {
            const d = e.descuento;
            const enContra = Math.abs(parseFloat(e.neto) || 0);
            if (!d) {
                desc = ' <span class="text-danger">— sin descuento registrado: el rol del mes siguiente ya está pagado</span>';
            } else {
                const per = `${MESES[d.periodo_mes] || d.periodo_mes} ${d.periodo_anio}`;
                desc = Math.abs(d.valor - enContra) > 0.004
                    ? ` <span class="text-danger">— el descuento de ${esc(per)} quedó en ${money(d.valor)}: ese rol ya está pagado y no se actualizó</span>`
                    : ` <span class="text-success">— descuento registrado en ${esc(per)}</span>`;
            }
        }
        return `<li>${esc(e.empleado)} <span class="text-muted">${esc(e.identificacion || '')}</span> — en contra <b class="text-danger">${money(e.neto)}</b>${mov ? ` <span class="text-muted">(${mov})</span>` : ''}${desc}</li>`;
    };

    // Avisos en acordeón (cerrados): (1) empleados activos NO incluidos por falta de período,
    // (2) anticipos/préstamos pendientes de desembolso (no se descuentan hasta pagarlos),
    // (3) solo mensual: semanas/quincenas del mes sin pagar (bloquean el pago del mensual).
    // Cerrados y con scroll propio para que, con muchos avisos, no tapen la tabla ni el footer.
    function renderAvisos(avisos, sinPeriodo, parciales, quincenaNov, enContra) {
        const box = $('rolver_avisos');
        if (!box) return;
        const item = (id, color, icono, titulo, cuerpo) => `
            <div class="accordion-item border-${color} border-opacity-50">
                <h2 class="accordion-header">
                    <button class="accordion-button collapsed py-2 px-3 small bg-${color} bg-opacity-10 text-${color === 'warning' ? 'dark' : color} shadow-none" type="button"
                            data-bs-toggle="collapse" data-bs-target="#${id}" aria-expanded="false" aria-controls="${id}">
                        <i class="bi ${icono} me-2"></i>${titulo}
                    </button>
                </h2>
                <div id="${id}" class="accordion-collapse collapse">
                    <div class="accordion-body py-2 px-3 small" style="max-height:28vh; overflow-y:auto;">${cuerpo}</div>
                </div>
            </div>`;
        let html = '';
        if (enContra && enContra.length) {
            html += item('rolver_av_encontra', 'danger', 'bi-exclamation-octagon-fill',
                `<b>${enContra.length} empleado(s) con valor a pagar en contra — revisar</b>`,
                `${textoEnContra()}<ul class="mb-0 mt-1">${enContra.map(liEnContra).join('')}</ul>`);
        }
        if (sinPeriodo && sinPeriodo.length) {
            const liSp = sinPeriodo.map(e =>
                `<li>${esc(e.nombres_apellidos)} <span class="text-muted">${esc(e.identificacion || '')}</span></li>`
            ).join('');
            html += item('rolver_av_sinperiodo', 'danger', 'bi-person-fill-exclamation',
                `<b>${sinPeriodo.length} empleado(s) activo(s) NO incluido(s) en este rol</b>`,
                `No tienen un período registrado que cubra este mes — regístrelo en su ficha (pestaña <b>Periodos</b>) y vuelva a abrir este rol:
                <ul class="mb-0 mt-1">${liSp}</ul>`);
        }
        if (avisos && avisos.length) {
            const li = avisos.map(a =>
                `<li>${esc(a.empleado)} — <b>${esc(a.concepto)}</b>: ${money(a.monto)} <span class="text-muted">(${a.tipo === 'anticipo' ? (a.concepto === 'Quincena' ? 'quincena sin pagar' : 'anticipo sin pagar') : 'préstamo sin desembolsar'})</span></li>`
            ).join('');
            html += item('rolver_av_desembolso', 'warning', 'bi-exclamation-triangle-fill',
                `<b>${avisos.length} novedad(es) pendiente(s) de desembolso</b>`,
                `Estas novedades NO se descuentan en el rol hasta pagarlas en <b>Egresos → Nómina</b>, y el rol de estos empleados
                <b>no se podrá pagar</b> mientras sigan pendientes (o cámbielas a otro período):
                <ul class="mb-0 mt-1">${li}</ul>`);
        }
        if (parciales && parciales.length) {
            html += item('rolver_av_parciales', 'danger', 'bi-calendar-x-fill',
                `<b>${parciales.length} semana(s)/quincena(s) del mes sin pagar</b>`,
                `El rol mensual solo descuenta lo ya pagado, así que estas NO se descontaron. El rol mensual de estos empleados
                <b>no se podrá pagar en Egresos</b> hasta pagarlas (el rol se recalcula solo) o anularlas:
                <ul class="mb-0 mt-1">${parciales.map(liParcial).join('')}</ul>`);
        }
        if (quincenaNov && quincenaNov.length) {
            html += item('rolver_av_quincenanov', 'info', 'bi-info-circle-fill',
                `<b>${quincenaNov.length} empleado(s) omitido(s): su quincena ya está en Novedades</b>`,
                `Tienen una novedad <b>Quincena</b> de este mes (cargada a mano o por plantilla), que descuenta el rol mensual. Para pagarles la quincena con este rol, elimine esa novedad y vuelva a abrir el rol:
                <ul class="mb-0 mt-1">${quincenaNov.map(e => `<li>${esc(e.empleado)} — ${money(e.valor)}</li>`).join('')}</ul>`);
        }
        box.innerHTML = html ?`<div class="accordion py-2" id="rolver_avisos_acc">${html}</div>` : '';
    }

    // Aviso emergente al generar, si hay empleados sin período o novedades sin desembolsar.
    function avisarPendientes(avisos, sinPeriodo, parciales, quincenaNov, enContra) {
        const hayEnContra = enContra && enContra.length;
        const hayAvisos = avisos && avisos.length;
        const haySinPeriodo = sinPeriodo && sinPeriodo.length;
        const hayParciales = parciales && parciales.length;
        const hayQuincenaNov = quincenaNov && quincenaNov.length;
        if (!hayAvisos && !haySinPeriodo && !hayParciales && !hayQuincenaNov && !hayEnContra) return;

        let html = '';
        if (hayEnContra) {
            html += `<div class="mb-2"><b class="text-danger">${enContra.length} empleado(s) con valor a pagar en contra.</b> ${textoEnContra()}
                <ul class="mt-1 mb-0">${enContra.map(liEnContra).join('')}</ul></div>`;
        }
        if (haySinPeriodo) {
            const liSp = sinPeriodo.map(e => `<li>${esc(e.nombres_apellidos)}</li>`).join('');
            html += `<div class="mb-2"><b>${sinPeriodo.length} empleado(s) activo(s) NO se incluyeron</b> en este rol porque no tienen un período registrado que cubra este mes:<ul class="mt-1 mb-0">${liSp}</ul></div>`;
        }
        if (hayAvisos) {
            const li = avisos.map(a => `<li>${esc(a.empleado)} — ${esc(a.concepto)}: ${money(a.monto)}</li>`).join('');
            html += `<div>Estos anticipos/préstamos <b>no se descontaron</b> en el rol porque aún no se han pagado en <b>Egresos → Nómina</b>. El rol de estos empleados <b>no se podrá pagar</b> hasta pagarlos o cambiarlos de período:<ul class="mt-1 mb-0">${li}</ul></div>`;
        }
        if (hayParciales) {
            html += `<div class="mt-2">Estas semanas/quincenas del mes <b>no se descontaron</b> porque aún no se han pagado. El rol mensual de estos empleados <b>no se podrá pagar</b> hasta pagarlas o anularlas:<ul class="mt-1 mb-0">${parciales.map(liParcial).join('')}</ul></div>`;
        }
        if (hayQuincenaNov) {
            html += `<div class="mt-2"><b>${quincenaNov.length} empleado(s) NO se incluyeron</b> porque su quincena de este mes ya está registrada en Novedades (la descuenta el rol mensual):<ul class="mt-1 mb-0">${quincenaNov.map(e => `<li>${esc(e.empleado)} — ${money(e.valor)}</li>`).join('')}</ul></div>`;
        }
        Swal.fire({
            icon: 'warning',
            title: 'Revise antes de continuar',
            html: `<div class="small text-start" style="max-height:50vh; overflow-y:auto;">${html}</div>`,
            confirmButtonText: 'Entendido'
        });
    }

    // ─── PDF / Excel generales del rol (todos los empleados) ─────────────────
    window.rolVerPdf = function () {
        if (!rolActual || !rolActual.id) return;
        CMG_pdfDocumento(`${urlModulo}/pdf?id=${rolActual.id}`);
    };

    // Recibos para firmar: una página por empleado (también los de neto 0 o en contra).
    window.rolVerRecibos = function () {
        if (!rolActual || !rolActual.id) return;
        CMG_pdfDocumento(`${urlModulo}/recibosPdf?id=${rolActual.id}`);
    };

    window.rolVerExcel = function () {
        if (!rolActual || !rolActual.id) return;
        const a = document.createElement('a');
        a.href = `${urlModulo}/excelGeneral?id=${rolActual.id}`;
        document.body.appendChild(a); a.click(); a.remove();
    };

    // ─── Generar egresos de nómina en lote (un egreso por empleado) ──────────
    let mEgLote = null;
    const modalEgLote = () => (mEgLote = mEgLote || (typeof bootstrap !== 'undefined' ? new bootstrap.Modal($('modalEgresoLote')) : null));

    window.abrirEgresoLote = async function () {
        if (!rolActual || !rolActual.id) return;
        if ($('egl_msg')) $('egl_msg').innerHTML = '';
        try {
            const resp = await fetch(`${urlModulo}/datosEgresoLoteAjax?id_rol=${rolActual.id}`);
            const res = await resp.json();
            if (!res.ok) { Swal.fire('Atención', res.error || 'No se pudieron cargar los datos.', 'warning'); return; }
            if (!res.tiene_concepto) {
                Swal.fire('Falta configurar', 'No existe un concepto de egreso de Nómina (comportamiento ROL). Créelo en opciones de ingreso/egreso antes de generar.', 'warning');
                return;
            }
            if (!res.pendientes) {
                Swal.fire('Sin saldos pendientes', 'Todos los empleados de este rol ya tienen su egreso generado. No hay nada que pagar.', 'info');
                return;
            }
            const selP = $('egl_punto'); selP.innerHTML = '';
            (res.puntos || []).forEach(p => {
                const est = String(p.cod_establecimiento || '').padStart(3, '0');
                const pto = String(p.codigo_punto || '').padStart(3, '0');
                const o = document.createElement('option'); o.value = p.id; o.textContent = `${est}-${pto}`;
                selP.appendChild(o);
            });
            const selF = $('egl_forma'); selF.innerHTML = '';
            (res.formas || []).forEach(f => {
                const o = document.createElement('option'); o.value = f.id; o.textContent = f.nombre;
                o.dataset.tipo = (f.tipo || '');
                selF.appendChild(o);
            });
            if (!selP.options.length) { Swal.fire('Atención', 'No hay puntos de emisión configurados.', 'warning'); return; }
            if (!selF.options.length) { Swal.fire('Atención', 'No hay formas de pago para egresos configuradas.', 'warning'); return; }
            eglPintarEmpleados(res.empleados || []);
            window.eglFormaChange();
            modalEgLote()?.show();
        } catch (e) {
            Swal.fire('Error de Red', 'No se pudo conectar con el servidor.', 'error');
        }
    };

    // ── Selección de empleados del lote ─────────────────────────────────────
    // Se listan solo los que tienen saldo pendiente; arrancan todos marcados
    // (es el caso habitual) y el usuario desmarca a quien no va a pagar ahora.
    function eglPintarEmpleados(lista) {
        const tb = $('egl_empleados');
        if (!tb) return;
        tb.innerHTML = '';

        lista.forEach(e => {
            const tr = document.createElement('tr');
            tr.style.cursor = 'pointer';
            tr.style.userSelect = 'none'; // evita seleccionar el texto al hacer clic repetido
            tr.title = 'Clic para marcar o desmarcar';
            // Marcar/desmarcar haciendo clic en cualquier parte de la fila. El clic
            // sobre la casilla se deja pasar tal cual (si no, se alternaría dos veces).
            tr.addEventListener('click', ev => {
                if (ev.target.classList.contains('egl-chk')) return;
                const chk = tr.querySelector('.egl-chk');
                if (!chk) return;
                chk.checked = !chk.checked;
                window.eglActualizarSeleccion();
            });

            const parcial = e.estado_pago === 'parcial'
                ? ` <span class="badge bg-warning bg-opacity-25 text-warning-emphasis border border-warning border-opacity-25">abonado ${money(e.pagado)}</span>`
                : '';
            tr.innerHTML =
                `<td class="text-center"><input type="checkbox" class="form-check-input m-0 egl-chk"
                     value="${e.id_detalle}" data-saldo="${e.saldo}" onchange="window.eglActualizarSeleccion()" checked></td>
                 <td>${esc(e.nombres_apellidos)}${parcial}<div class="text-muted" style="font-size:0.7rem;">${esc(e.identificacion || '')}</div></td>
                 <td class="text-end">${money(e.neto)}</td>
                 <td class="text-end fw-bold">${money(e.saldo)}</td>`;
            tb.appendChild(tr);
        });

        window.eglActualizarSeleccion();
    }

    window.eglMarcarTodos = function (marcar) {
        document.querySelectorAll('#egl_empleados .egl-chk').forEach(c => { c.checked = !!marcar; });
        window.eglActualizarSeleccion();
    };

    window.eglActualizarSeleccion = function () {
        const chks = Array.from(document.querySelectorAll('#egl_empleados .egl-chk'));
        const sel = chks.filter(c => c.checked);
        const total = sel.reduce((s, c) => s + (parseFloat(c.dataset.saldo) || 0), 0);

        // Resalta las filas marcadas para que la selección se vea de un vistazo.
        chks.forEach(c => c.closest('tr')?.classList.toggle('table-active', c.checked));

        if ($('egl_sel_conteo')) $('egl_sel_conteo').textContent = sel.length;
        if ($('egl_sel_total')) $('egl_sel_total').textContent = money(total);

        // Checkbox de la cabecera: marcado / vacío / indeterminado.
        const todos = $('egl_chk_todos');
        if (todos) {
            todos.checked = sel.length > 0 && sel.length === chks.length;
            todos.indeterminate = sel.length > 0 && sel.length < chks.length;
        }

        const btn = $('eglBtnConfirmar');
        if (btn) btn.disabled = sel.length === 0;
    };

    // Muestra/oculta el bloque bancario según la forma de pago seleccionada.
    window.eglFormaChange = function () {
        const sel = $('egl_forma'); const opt = sel.options[sel.selectedIndex];
        const esBanco = opt && String(opt.dataset.tipo || '').toUpperCase() === 'BANCO';
        $('egl_banco_wrap').classList.toggle('d-none', !esBanco);
        if (esBanco) { $('egl_tipo_op').value = 'TRANSFERENCIA'; window.eglTipoOpChange(); }
    };
    window.eglTipoOpChange = function () {
        const esCheque = $('egl_tipo_op').value === 'CHEQUE';
        document.querySelectorAll('.egl-cheque-campo').forEach(el => el.classList.toggle('d-none', !esCheque));
        if (!esCheque) { const f = $('egl_cheque_fecha'); if (f) f.value = ''; }
    };

    window.confirmarEgresoLote = async function () {
        if (!rolActual || !rolActual.id) return;
        const btn = $('eglBtnConfirmar');
        const fecha = $('egl_fecha').value, idPunto = $('egl_punto').value, idForma = $('egl_forma').value;
        if (!fecha || !idPunto || !idForma) { Swal.fire('Requerido', 'Complete fecha, punto y forma de pago.', 'warning'); return; }

        const marcados = Array.from(document.querySelectorAll('#egl_empleados .egl-chk:checked'));
        if (!marcados.length) { Swal.fire('Requerido', 'Marque al menos un empleado.', 'warning'); return; }
        const totalSel = marcados.reduce((s, c) => s + (parseFloat(c.dataset.saldo) || 0), 0);
        // Datos bancarios (si aplica).
        const esBanco = !$('egl_banco_wrap').classList.contains('d-none');
        let tipoOp = '', chequeIni = '', chequeFecha = '';
        if (esBanco) {
            tipoOp = $('egl_tipo_op').value;
            if (tipoOp === 'CHEQUE') {
                chequeIni = $('egl_cheque_ini').value;
                if (!chequeIni || parseInt(chequeIni, 10) <= 0) { Swal.fire('Requerido', 'Ingrese el número inicial del cheque.', 'warning'); return; }
                chequeFecha = $('egl_cheque_fecha').value;
                if (!chequeFecha) { Swal.fire('Requerido', 'Indique la fecha de cobro del cheque.', 'warning'); return; }
            }
        }
        const conf = await Swal.fire({
            icon: 'question', title: '¿Generar egresos?',
            html: `Se creará un egreso para <b>${marcados.length}</b> empleado(s) por un total de <b>${money(totalSel)}</b>.`,
            showCancelButton: true, confirmButtonText: 'Sí, generar', cancelButtonText: 'Cancelar'
        });
        if (!conf.isConfirmed) return;
        btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Generando...';
        try {
            const fd = new FormData();
            fd.append('id_rol', rolActual.id); fd.append('fecha', fecha); fd.append('id_punto_emision', idPunto); fd.append('id_forma_pago', idForma);
            marcados.forEach(c => fd.append('ids_detalle[]', c.value));
            if (esBanco) { fd.append('tipo_operacion_bancaria', tipoOp); if (tipoOp === 'CHEQUE') { fd.append('numero_cheque_inicial', chequeIni); fd.append('fecha_cobro', chequeFecha); } }
            const resp = await fetch(`${urlModulo}/generarEgresosLoteAjax`, { method: 'POST', body: fd });
            const res = await resp.json();
            if (!res.ok) { Swal.fire('Atención', res.error || 'No se pudo generar.', 'error'); }
            else {
                modalEgLote()?.hide();
                let html = `<div class="small text-start">Se generaron <b>${res.creados}</b> egreso(s) por <b>${money(res.total || 0)}</b>.`;
                if (res.omitidos) html += ` ${res.omitidos} ya estaban pagados.`;
                if (res.no_seleccionados) html += ` ${res.no_seleccionados} quedaron pendientes por no estar marcados.`;
                if (res.errores && res.errores.length) {
                    html += `<div class="alert alert-warning mt-2 mb-0 py-1 px-2"><b>${res.errores.length} con error:</b><ul class="mb-0 mt-1">` +
                        res.errores.map(e => `<li>${esc(e.empleado)}: ${esc(e.error)}</li>`).join('') + `</ul></div>`;
                }
                html += '</div>';
                Swal.fire({ icon: (res.errores && res.errores.length) ? 'warning' : 'success', title: 'Egresos generados', html });
                window.abrirModalVer({ id: rolActual.id }); // refrescar estado de pago
                window.dispatchEvent(new CustomEvent('rolGuardado'));
            }
        } catch (e) {
            Swal.fire('Error de Red', 'No se pudo conectar con el servidor.', 'error');
        }
        btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i>Generar egresos';
        window.eglActualizarSeleccion(); // rehabilita el botón solo si sigue habiendo marcados
    };

    window.rolEliminarModal = async function () {
        if (!rolActual) return;
        const r = await Swal.fire({ title: '¿Eliminar la corrida?', text: 'No podrá revertir esta acción.', icon: 'warning', showCancelButton: true, confirmButtonColor: '#d33', confirmButtonText: 'Sí, eliminar', cancelButtonText: 'Cancelar' });
        if (!r.isConfirmed) return;
        try {
            const fd = new FormData(); fd.append('id_eliminar', rolActual.id);
            const resp = await fetch(`${urlModulo}/delete`, { method: 'POST', body: fd });
            const json = await resp.json();
            if (json.ok) {
                Swal.fire({ icon: 'success', title: 'Eliminada', timer: 1300, showConfirmButton: false });
                modalVer()?.hide();
                window.dispatchEvent(new CustomEvent('rolGuardado'));
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: json.error });
            }
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error de Red', text: 'No se pudo conectar con el servidor.' });
        }
    };

    window.rolVerFiltrar = function () {
        const q = $('rolver_buscar').value.toLowerCase().trim();
        let vis = 0;
        $('rolver_lista').querySelectorAll('.rolver-row').forEach(tr => {
            const match = !q || (tr.dataset.nombre || '').includes(q) || (tr.dataset.ident || '').includes(q);
            tr.classList.toggle('d-none', !match);
            if (match) vis++;
        });
        $('rolver_conteo').textContent = vis + ' empleados';
    };

    // ─── Detalle de un empleado (pestañas) ───────────────────────────────────
    // `pestana`: 'pago' abre el modal directo en la pestaña Pago (desde el badge del
    // listado del rol); sin valor se abre en General, como siempre.
    window.rolEmpDetalle = async function (det, pestana) {
        $('rolemp_general_body').innerHTML = '<div class="text-center py-4 text-muted">Cargando…</div>';
        $('rolemp_prov_body').innerHTML = '';
        // La pestaña del asiento solo existe con acceso a Contabilidad → Asientos Contables.
        if ($('rolemp_asiento_body')) $('rolemp_asiento_body').innerHTML = '';
        if ($('rolemp_asist_body')) $('rolemp_asist_body').innerHTML = '';
        if ($('rolemp_pago_body')) $('rolemp_pago_body').innerHTML = '<div class="text-center py-4 text-muted">Cargando…</div>';
        if ($('rolemp_pago_badge')) $('rolemp_pago_badge').classList.add('d-none');
        const tabDestino = document.querySelector(pestana === 'pago' ? '#rolemp-tab-pago' : 'a[href="#rolemp-general"]');
        if (tabDestino && typeof bootstrap !== 'undefined') bootstrap.Tab.getOrCreateInstance(tabDestino).show();
        modalEmp()?.show();
        try {
            const resp = await fetch(`${urlModulo}/getEmpleadoAjax?det=${det}`);
            const res = await resp.json();
            if (!res.ok) { $('rolemp_general_body').innerHTML = '<div class="text-danger">No se pudo cargar.</div>'; return; }
            const d = res.data;
            // Usar SIEMPRE el id que devolvió el servidor (d.id), no el "det" con el
            // que se abrió el modal: si el rol se refrescó al pedir el detalle, la
            // fila puede haberse actualizado y su id ya no ser el mismo.
            const detActual = d.id || det;
            $('rolemp_nombre').textContent = d.nombres_apellidos;
            $('rolemp_ident').textContent = d.identificacion;
            $('rolemp_pdf').onclick = () => CMG_pdfDocumento(`${urlModulo}/pdfEmpleado?det=${detActual}`);
            $('rolemp_recibo').onclick = () => CMG_pdfDocumento(`${urlModulo}/reciboEmpleado?det=${detActual}`);
            $('rolemp_excel').onclick = () => {
                const a = document.createElement('a');
                a.href = `${urlModulo}/excelEmpleado?det=${detActual}`;
                document.body.appendChild(a); a.click(); a.remove();
            };
            const btnMail = $('rolemp_email');
            // Habilitado aunque la ficha no tenga correo: el destinatario se puede escribir al enviar.
            btnMail.disabled = false;
            btnMail.title = 'Enviar por correo';
            btnMail.onclick = () => window.rolEmailEmpleado(detActual, d.email || '');
            // Provisiones y Asiento contable solo aplican al rol MENSUAL (quincenas y semanas se
            // netean en él): en los demás tipos esas pestañas no se muestran.
            const esMensual = ((d.cabecera && d.cabecera.tipo_rol) || 'MENSUAL') === 'MENSUAL';
            document.querySelectorAll('#modalRolEmp [data-solo-mensual]').forEach(li => li.classList.toggle('d-none', !esMensual));
            if (!esMensual) {
                const activa = document.querySelector('#modalRolEmp [data-solo-mensual] .nav-link.active');
                const general = document.querySelector('a[href="#rolemp-general"]');
                if (activa && general && typeof bootstrap !== 'undefined') bootstrap.Tab.getOrCreateInstance(general).show();
            }
            renderGeneral(d);
            renderProvisiones(d);
            renderAsiento(d);
            renderAsistencia(d);
            renderPago(d);
        } catch (e) {
            $('rolemp_general_body').innerHTML = '<div class="text-danger">Error de red.</div>';
            if ($('rolemp_pago_body')) $('rolemp_pago_body').innerHTML = '<div class="text-danger">Error de red.</div>';
        }
    };

    // ─── Pestaña «Pago»: egresos que pagaron la línea del rol ─────────────────
    const fechaCorta = (s) => {
        if (!s) return '';
        const m = String(s).match(/^(\d{4})-(\d{2})-(\d{2})/);
        return m ? `${m[3]}-${m[2]}-${m[1]}` : esc(s);
    };
    const TIPO_OP = { TRANSFERENCIA: 'Transferencia', DEPOSITO: 'Depósito', CHEQUE: 'Cheque' };

    function renderPago(d) {
        const box = $('rolemp_pago_body');
        if (!box) return;
        const p = estadoPagoDe(d);
        // Icono en la pestaña, sin texto: visto verde si está pagado, reloj ámbar si es
        // parcial, guion gris sin valor a pagar, aspa roja si está pendiente o en contra.
        const badgeTab = $('rolemp_pago_badge');
        if (badgeTab) {
            const icono = d.estado_pago === 'pagado' ? 'bi-check-circle-fill text-success'
                        : d.estado_pago === 'parcial' ? 'bi-hourglass-split text-warning'
                        : d.estado_pago === 'sin_valor' ? 'bi-dash-circle text-secondary'
                        : 'bi-x-circle-fill text-danger';
            badgeTab.className = 'ms-1';
            badgeTab.style.fontSize = '';
            badgeTab.title = `${p.t} · Pagado ${money(d.pagado)} · Saldo ${money(d.saldo)}`;
            badgeTab.innerHTML = `<i class="bi ${icono}"></i>`;
        }
        const egresos = d.pagos || [];
        const puedeVerEgresos = !!d.puede_ver_egresos;

        let html = `
            <div class="d-flex flex-wrap align-items-center gap-3 border rounded-2 bg-light px-3 py-2 mb-3">
                <span class="badge bg-${p.c} bg-opacity-10 text-${p.c} border border-${p.c} border-opacity-25"><i class="bi ${p.i} me-1"></i>${p.t}</span>
                <span class="small">Neto del rol: <b>${money(d.neto)}</b></span>
                <span class="small">Pagado: <b class="text-success">${money(d.pagado)}</b></span>
                <span class="small">Saldo: <b class="${(parseFloat(d.saldo) || 0) > 0 ? 'text-danger' : 'text-muted'}">${money(d.saldo)}</b></span>
            </div>`;

        if (!egresos.length) {
            // Sin valor a pagar o en contra: no hay egreso que registrar; el respaldo es el
            // recibo firmado (PDF del rol del empleado, o «Recibos» en el rol).
            const sinEgreso = d.estado_pago === 'sin_valor' || d.estado_pago === 'en_contra';
            html += sinEgreso
                ? `<div class="text-muted text-center py-4"><i class="bi bi-pen fs-3 d-block mb-1"></i>
                    ${d.estado_pago === 'sin_valor' ? 'Este empleado no tiene valor a recibir en este rol' : 'Este empleado sale en contra en este rol'}:
                    no se registra egreso. Imprima su <b>Recibo</b> (botón con la pluma, arriba) o los <b>Recibos</b> del rol para que lo firme.</div>`
                : `<div class="text-muted text-center py-4"><i class="bi bi-cash-coin fs-3 d-block mb-1"></i>
                Aún no hay ningún egreso que pague este rol. Use <b>Generar egresos</b> en el rol o regístrelo en <b>Egresos → Nómina</b>.</div>`;
            box.innerHTML = html;
            return;
        }

        egresos.forEach(e => {
            const anulado = String(e.estado || '').toLowerCase() === 'anulado';
            const numero = e.numero_egreso || [e.establecimiento, e.punto_emision, e.secuencial].filter(Boolean).join('-') || ('#' + e.id);
            let pagos = '';
            (e.pagos || []).forEach(fp => {
                const partes = [];
                if (fp.banco_nombre) partes.push(esc(fp.banco_nombre));
                if (fp.tipo_operacion_bancaria) partes.push(TIPO_OP[fp.tipo_operacion_bancaria] || esc(fp.tipo_operacion_bancaria));
                if (fp.numero_cheque) partes.push('Cheque N° ' + esc(fp.numero_cheque));
                if (fp.referencia) partes.push('Ref. ' + esc(fp.referencia));
                if (fp.fecha_cobro) partes.push('Cobro ' + fechaCorta(fp.fecha_cobro));
                if (fp.estado_cheque && String(fp.estado_cheque).toLowerCase() === 'anulado') partes.push('<span class="text-danger">cheque anulado</span>');
                pagos += `<tr>
                    <td class="small ps-3">${esc(fp.forma_pago_nombre)}</td>
                    <td class="small text-muted">${partes.join(' · ') || '—'}</td>
                    <td class="small text-end pe-3">${money(fp.monto)}</td></tr>`;
            });
            if (!pagos) pagos = '<tr><td colspan="3" class="small text-muted text-center py-2">Sin formas de pago registradas.</td></tr>';

            const btnPdf = puedeVerEgresos
                ? `<button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" title="PDF del comprobante de egreso"
                      onclick="CMG_pdfDocumento('${BASE_URL}/modulos/egresos/pdf?id=${parseInt(e.id, 10)}')"><i class="bi bi-file-earmark-pdf"></i> PDF</button>`
                : '';

            html += `
            <div class="border rounded-2 mb-2 ${anulado ? 'border-danger border-opacity-50' : ''}">
                <div class="d-flex flex-wrap align-items-center gap-2 px-3 py-2 bg-light border-bottom">
                    <i class="bi bi-receipt text-success"></i>
                    <b>Egreso ${esc(numero)}</b>
                    <span class="small text-muted">${fechaCorta(e.fecha_emision)}</span>
                    ${anulado ? '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Anulado</span>' : ''}
                    <span class="ms-auto small">Aplicado a este rol: <b>${money(e.monto_pagado)}</b></span>
                    <span class="small text-muted">· Total del egreso ${money(e.monto_total)}</span>
                    ${btnPdf}
                </div>
                <div class="px-3 py-1 small text-muted">
                    ${e.pagado_a ? `Pagado a <b>${esc(e.pagado_a)}</b>` : ''}
                    ${e.usuario_nombre ? ` · Registró ${esc(e.usuario_nombre)}` : ''}
                    ${e.observaciones ? `<div class="fst-italic">${esc(e.observaciones)}</div>` : ''}
                </div>
                <table class="table table-sm mb-0 align-middle">
                    <thead class="table-light"><tr>
                        <th class="small ps-3">Forma de pago</th><th class="small">Detalle</th><th class="small text-end pe-3">Monto</th>
                    </tr></thead>
                    <tbody>${pagos}</tbody>
                </table>
            </div>`;
        });
        if (!puedeVerEgresos) {
            html += '<div class="small text-muted"><i class="bi bi-lock me-1"></i>El PDF del egreso requiere acceso al módulo Egresos.</div>';
        }
        box.innerHTML = html;
    }

    function renderGeneral(d) {
        const ing = (d.rubros || []).filter(r => r.tipo === 'ingreso');
        const egr = (d.rubros || []).filter(r => r.tipo === 'egreso');
        const filas = Math.max(ing.length, egr.length);
        // Observación de la novedad que originó el rubro: va bajo el concepto, en la
        // misma celda (no se agregan columnas al desglose).
        const obs = (r) => {
            const t = (r && r.novedad_observacion ? String(r.novedad_observacion) : '').trim();
            return t ? `<div class="text-muted fst-italic" style="font-size:0.72rem;white-space:pre-wrap;">${esc(t)}</div>` : '';
        };
        let body = '';
        for (let k = 0; k < filas; k++) {
            const a = ing[k], b = egr[k];
            body += `<tr>
                <td class="ps-3 small text-success">${a ? esc(a.concepto) + obs(a) : ''}</td>
                <td class="small text-success text-end">${a ? money(a.valor) : ''}</td>
                <td class="small text-danger">${b ? esc(b.concepto) + obs(b) : ''}</td>
                <td class="small text-danger text-end pe-3">${b ? money(b.valor) : ''}</td></tr>`;
        }
        $('rolemp_general_body').innerHTML = `
            <table class="table table-sm table-bordered align-middle mb-2">
                <thead class="table-light"><tr>
                    <th class="ps-3 small">Ingreso</th><th class="small text-end">Valor</th>
                    <th class="small">Egreso</th><th class="small text-end pe-3">Valor</th>
                </tr></thead>
                <tbody>${body}
                    <tr class="table-light fw-bold">
                        <td class="ps-3 small">Total Ingresos</td><td class="small text-end">${money(d.total_ingresos)}</td>
                        <td class="small">Total Egresos</td><td class="small text-end pe-3">${money(d.total_egresos)}</td>
                    </tr>
                </tbody>
            </table>
            <div class="d-flex justify-content-end"><span class="fs-6">Neto a recibir: <b class="text-primary">${money(d.neto)}</b></span></div>`;
    }

    function renderProvisiones(d) {
        const todas = d.provisiones || [];
        if (!todas.length) { $('rolemp_prov_body').innerHTML = '<div class="text-muted py-3 text-center">Las provisiones solo aplican al rol mensual.</div>'; return; }
        const prov = todas.filter(p => p.incluir && (parseFloat(p.valor) || 0) > 0);
        if (!prov.length) { $('rolemp_prov_body').innerHTML = '<div class="text-muted py-3 text-center">No hay provisiones para este empleado este mes.</div>'; return; }
        let rows = '', tot = 0;
        prov.forEach(p => {
            tot += parseFloat(p.valor) || 0;
            rows += `<tr>
                <td class="ps-3">${esc(p.concepto)}</td>
                <td class="text-end">${money(p.valor)}</td></tr>`;
        });
        $('rolemp_prov_body').innerHTML = `
            <p class="small text-muted">Beneficios sociales que la empresa acumula este mes por el empleado.</p>
            <table class="table table-sm table-bordered align-middle">
                <thead class="table-light"><tr><th class="ps-3">Concepto</th><th class="text-end">Valor mensual</th></tr></thead>
                <tbody>${rows}
                    <tr class="table-light fw-bold"><td class="ps-3">Total provisionado</td><td class="text-end">${money(tot)}</td></tr>
                </tbody>
            </table>`;
    }

    function renderAsiento(d) {
        // Sin permiso sobre Asientos Contables la pestaña no se renderiza: nada que pintar.
        if (!$('rolemp_asiento_body')) return;
        const a = d.asiento;
        if (!a) { $('rolemp_asiento_body').innerHTML = '<div class="text-muted py-3 text-center">El asiento contable solo aplica al rol mensual.</div>'; return; }

        const cuenta = (x) => x.cuenta_codigo
            ? `<span class="text-muted">${esc(x.cuenta_codigo)}</span> ${esc(x.cuenta_nombre)}`
            : `<span class="text-danger">${esc(x.cuenta_nombre)}</span>`;
        const fila = (x, lado) => `<tr>
            <td class="ps-3 small">${cuenta(x)}</td>
            <td class="text-end pe-3 small">${lado === 'debe' ? money(x.valor) : ''}</td>
            <td class="text-end pe-3 small">${lado === 'haber' ? money(x.valor) : ''}</td>
            <td class="small text-muted">${esc(x.concepto)}</td></tr>`;
        const rows = a.debe.map(x => fila(x, 'debe')).join('') + a.haber.map(x => fila(x, 'haber')).join('');
        const badge = a.cuadrado
            ? '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2"><i class="bi bi-check2-circle me-1"></i>Cuadrado</span>'
            : '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-2">Descuadrado (Dif: ' + money(a.total_debe - a.total_haber) + ')</span>';

        $('rolemp_asiento_body').innerHTML = `
            <p class="small text-muted">Asiento del empleado con sus cuentas resueltas (específica del empleado o general de nómina). Configúrelas en Configuración Contable → Nómina.</p>
            <div class="border rounded-3 overflow-hidden bg-white shadow-sm">
                <div class="table-responsive" style="max-height: 340px;">
                    <table class="table table-sm mb-0 text-nowrap align-middle">
                        <thead class="table-light border-bottom">
                            <tr>
                                <th class="ps-3 py-2 small fw-bold text-muted" style="width:45%;">Cuenta Contable</th>
                                <th class="py-2 small fw-bold text-muted text-end pe-3" style="width:20%;">Débito / Debe</th>
                                <th class="py-2 small fw-bold text-muted text-end pe-3" style="width:20%;">Crédito / Haber</th>
                                <th class="py-2 small fw-bold text-muted" style="width:15%;">Referencia</th>
                            </tr>
                        </thead>
                        <tbody>${rows}</tbody>
                        <tfoot class="bg-light fw-bold border-top">
                            <tr>
                                <td class="text-end py-2">Totales:</td>
                                <td class="text-end pe-3 py-2 text-primary">${money(a.total_debe)}</td>
                                <td class="text-end pe-3 py-2 text-primary">${money(a.total_haber)}</td>
                                <td class="py-2">${badge}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>`;
    }

    function renderAsistencia(d) {
        const cont = $('rolemp_asist_body');
        if (!cont) return;
        const a = d.asistencia || { dias: [], resumen: null };
        const dias = a.dias || [];
        if (!dias.length) {
            cont.innerHTML = '<div class="text-muted py-4 text-center"><i class="bi bi-clock-history me-1"></i>Sin marcaciones/jornadas registradas para este empleado en el período.</div>';
            return;
        }
        const r = a.resumen || {};
        const hm = (min) => { const m = parseInt(min, 10) || 0; return m > 0 ? (m + ' min') : '—'; };
        const hhmm = (ts) => ts ? String(ts).substring(11, 16) : '—';
        const estadoColor = { completa: 'success', incompleta: 'warning', falta: 'danger', permiso: 'info' };
        const cap = (s) => s ? s.charAt(0).toUpperCase() + s.slice(1) : '';

        const totFaltas = parseInt(r.dias_falta, 10) || 0;
        const totAtraso = parseInt(r.atraso_min, 10) || 0;
        const totExtra = parseInt(r.extra_min, 10) || 0;
        const totDias = dias.filter(x => (x.estado || '') !== 'falta').length;

        let filas = '';
        dias.forEach(x => {
            const ec = estadoColor[x.estado] || 'secondary';
            const atr = (parseInt(x.atraso_min, 10) || 0);
            const ext = (parseInt(x.extra_min, 10) || 0);
            filas += `<tr>
                <td class="ps-3 small">${esc(String(x.fecha).substring(0, 10).split('-').reverse().join('-'))}</td>
                <td class="text-center small">${hhmm(x.primera_entrada)}</td>
                <td class="text-center small">${hhmm(x.ultima_salida)}</td>
                <td class="text-center small fw-medium">${(parseFloat(x.horas_trabajadas) || 0).toFixed(2)}</td>
                <td class="text-center small ${atr > 0 ? 'text-danger fw-medium' : 'text-muted'}">${atr > 0 ? atr + ' min' : '—'}</td>
                <td class="text-center small ${ext > 0 ? 'text-success fw-medium' : 'text-muted'}">${ext > 0 ? ext + ' min' : '—'}</td>
                <td class="text-center"><span class="badge bg-${ec} bg-opacity-10 text-${ec} border border-${ec} border-opacity-25">${esc(cap(x.estado))}</span></td>
            </tr>`;
        });

        cont.innerHTML = `
            <div class="row g-2 mb-3">
                <div class="col"><div class="border rounded-3 p-2 text-center"><div class="small text-muted">Días trabajados</div><div class="fw-bold">${totDias}</div></div></div>
                <div class="col"><div class="border rounded-3 p-2 text-center"><div class="small text-muted">Faltas</div><div class="fw-bold text-danger">${totFaltas}</div></div></div>
                <div class="col"><div class="border rounded-3 p-2 text-center"><div class="small text-muted">Atraso total</div><div class="fw-bold text-danger">${hm(totAtraso)}</div></div></div>
                <div class="col"><div class="border rounded-3 p-2 text-center"><div class="small text-muted">Extra total</div><div class="fw-bold text-success">${hm(totExtra)}</div></div></div>
            </div>
            <div class="border rounded-3 overflow-hidden bg-white shadow-sm">
                <div class="table-responsive" style="max-height: 320px;">
                    <table class="table table-sm mb-0 text-nowrap align-middle">
                        <thead class="table-light border-bottom">
                            <tr>
                                <th class="ps-3 py-2 small fw-bold text-muted">Fecha</th>
                                <th class="py-2 small fw-bold text-muted text-center">Entrada</th>
                                <th class="py-2 small fw-bold text-muted text-center">Salida</th>
                                <th class="py-2 small fw-bold text-muted text-center">Horas</th>
                                <th class="py-2 small fw-bold text-muted text-center">Atraso</th>
                                <th class="py-2 small fw-bold text-muted text-center">Extra</th>
                                <th class="py-2 small fw-bold text-muted text-center">Estado</th>
                            </tr>
                        </thead>
                        <tbody>${filas}</tbody>
                    </table>
                </div>
            </div>
            <p class="small text-muted mt-2 mb-0"><i class="bi bi-info-circle me-1"></i>Asistencia del mes del rol. Los atrasos se trasladan al rol según el tratamiento de la ficha del empleado.</p>`;
    }

    // Igual que Factura de Venta: se ve y edita el destinatario (precargado con el correo de
    // la ficha); admite varios separados por coma o espacio.
    window.rolEmailEmpleado = async function (det, correoFicha) {
        const { value: correos, isConfirmed } = await Swal.fire({
            title: 'Enviar por correo',
            input: 'text',
            inputLabel: 'Correos electrónicos (separados por coma o espacio)',
            inputValue: correoFicha || '',
            target: document.getElementById('modalRolEmp'),
            showCancelButton: true,
            confirmButtonText: '<i class="bi bi-send me-1"></i> Enviar',
            cancelButtonText: 'Cancelar',
            inputValidator: (value) => {
                const lista = value.split(/[\s,;]+/).filter(Boolean);
                if (!lista.length) return 'Debes ingresar al menos un correo válido!';
                const malos = lista.filter(c => !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(c));
                if (malos.length) return 'Correo no válido: ' + malos.join(', ');
            }
        });
        if (!isConfirmed) return;
        Swal.fire({ title: 'Enviando…', target: document.getElementById('modalRolEmp'), allowOutsideClick: false, didOpen: () => Swal.showLoading() });
        try {
            const fd = new FormData(); fd.append('det', det); fd.append('correos', correos);
            const resp = await fetch(`${urlModulo}/enviarCorreoEmpleado`, { method: 'POST', body: fd });
            const json = await resp.json();
            if (json.ok) Swal.fire({ icon: 'success', title: 'Enviado', text: json.msg, timer: 1800, showConfirmButton: false });
            else Swal.fire({ icon: 'error', title: 'Atención', text: json.error });
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error de Red', text: 'No se pudo conectar con el servidor.' });
        }
    };

    // Eliminar una corrida se hace solo desde el botón Eliminar del modal del rol
    // (rolEliminarModal); el listado ya no tiene columna de papelera.

})(window, document);
