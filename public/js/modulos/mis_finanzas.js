/* Mis Finanzas: finanzas personales del usuario. Los números los calcula el servidor
   (MisFinanzasCalculo.php); aquí solo se muestran. Manual: docs/manual/modulos/mis-finanzas.md */
(function () {
    'use strict';
    const C = window.MIS_FINANZAS;
    if (!C) return;
    const $ = id => document.getElementById(id);
    const esc = t => String(t == null ? '' : t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const num = (v, d) => Math.abs(v).toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d });
    const dinero = v => (v < 0 ? '-$' : '$') + num(v, 2);
    const pct = v => (v < 0 ? '-' : '') + num(v, 1) + ' %';
    const fecha = f => f.split('-').reverse().join('-');
    const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    const mesTxt = p => { const [a, m] = p.split('-'); return MESES[m - 1] + ' ' + a; };
    const meses = n => n + (n === 1 ? ' mes' : ' meses');
    const P = C.hoy.slice(0, 7);
    const COLOR = { verde: 'success', amarillo: 'warning', rojo: 'danger' };

    let S = null;             // última situación
    let categorias = C.categorias;
    let ocupado = false;      // un guardado a la vez (CLAUDE.md §8)
    let token = '';
    let pagoDe = null;        // pendiente que se está confirmando
    let filas = [], fijos = [], pagina = 1, ultima = 1, orden = C.orden, turno = 0, turnoSim = 0;

    // ── Servidor ──
    async function pedir(accion, datos, get) {
        const q = datos instanceof FormData ? new URLSearchParams(datos) : new URLSearchParams(datos || {});
        const r = await fetch(C.url + '/' + accion + (get && q.toString() ? '?' + q : ''), {
            method: get ? 'GET' : 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            body: get ? undefined : q
        });
        let j = null;
        try { j = await r.json(); } catch (e) { /* respuesta que no es JSON */ }
        if (!j || !j.ok) throw new Error((j && (j.error || j.mensaje)) || 'No se pudo completar la acción. Intente de nuevo.');
        return j;
    }
    const nuevoToken = () => { token = window.CMG_nuevoTokenGuardado ? window.CMG_nuevoTokenGuardado() : ''; };
    const abierto = () => document.querySelector('.modal.show') || document.body;
    const falla = e => Swal.fire({ icon: 'warning', title: 'Revise', text: e.message, target: abierto() });
    const listo = t => Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: t, timer: 2000, showConfirmButton: false });
    const preguntar = (title, text, si) => Swal.fire({ icon: /^Sí, (eliminar|quitar)/.test(si) ? 'warning' : 'question', title, text, showCancelButton: true, confirmButtonText: si, confirmButtonColor: /^Sí, (eliminar|quitar)/.test(si) ? '#dc3545' : '#0d6efd', cancelButtonText: 'Cancelar', target: abierto() }).then(r => r.isConfirmed);
    const modal = id => bootstrap.Modal.getOrCreateInstance($(id));

    /** Guarda, cierra el modal y recalcula. Si falla, el formulario queda como estaba para reintentar. */
    async function guardar(accion, datos, idModal, ok) {
        if (ocupado) return false;
        ocupado = true;
        const botones = idModal ? $(idModal).querySelectorAll('.modal-footer button') : [];
        botones.forEach(b => { b.disabled = true; });
        try {
            await pedir(accion, datos);
            if (idModal) modal(idModal).hide();
            listo(ok);
            await Promise.all([cargarSituacion(), listar(pagina)]);
            return true;
        } catch (e) {
            falla(e);
            return false;
        } finally {
            ocupado = false;
            botones.forEach(b => { b.disabled = false; });
        }
    }

    // ── Mi situación ──
    async function cargarSituacion() {
        const n = ++turno;
        try {
            const j = await pedir('situacionAjax', null, true);
            if (n !== turno) return;
            S = j.data;
            pintarIndicadores();
            pintarSituacion();
            pintarDeudas();
            pintarProximos();
            ideasListas = false;
            if ($('mfPane-proximos').classList.contains('active')) cargarIdeas();
        } catch (e) {
            if (n === turno && !S) $('mfPane-situacion').innerHTML = '<div class="alert alert-warning shadow-sm rounded-3"><i class="bi bi-exclamation-triangle me-2"></i>' + esc(e.message) + '</div>';
        }
    }

    const cabecera = (titulo, extra) => '<div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2"><span class="mfin-titulo">' + titulo + '</span>' + (extra || '') + '</div>';
    const tarjeta = (titulo, cuerpo, extra) => '<div class="card border-0 shadow-sm rounded-3 mb-3">' + cabecera(titulo, extra) + '<div class="card-body p-3">' + cuerpo + '</div></div>';
    /** Tarjeta con una tabla de borde a borde; «antes» y «pie» son textos opcionales. */
    const tarjetaTabla = (titulo, tabla, o = {}) => '<div class="card border-0 shadow-sm rounded-3 mb-3">' + cabecera(titulo, o.extra) + '<div class="card-body p-0">' + (o.antes ? '<div class="small px-3 py-2">' + o.antes + '</div>' : '')
        + '<div class="mfin-scroll">' + tabla + '</div></div>' + (o.pie ? '<div class="card-footer bg-white border-top small text-muted px-3 py-2">' + o.pie + '</div>' : '') + '</div>';
    const TABLA = '<table class="table table-sm table-hover mfin-tabla" data-sin-cabecera-fija><thead class="table-light">';
    const luz = (color, icono) => '<div class="mfin-luz bg-' + color + ' bg-opacity-10 text-' + color + ' border border-' + color + ' border-opacity-25"><i class="bi ' + icono + '"></i></div>';
    const ESTADO = { verde: 'Va bien', amarillo: 'Cuidado', rojo: 'En riesgo' };

    /** Indicadores de la tarjeta fija. */
    function pintarIndicadores() {
        const m = S.mes, s = S.semaforo.estado, falta = m.resultado < 0;
        const poner = (k, v) => { $('mfKpi-' + k).textContent = v; };
        const color = (k, c, i) => { $('mfKpiIco-' + k).className = 'bi ' + i + ' bg-' + c + ' bg-opacity-10 text-' + c; };
        poner('estado', s ? ESTADO[s] : 'Faltan datos');
        color('estado', s ? COLOR[s] : 'secondary', 'bi-speedometer2');
        poner('entra', dinero(m.ingresos));
        poner('sale', dinero(m.salidas));
        poner('queda', m.ingresos > 0 ? dinero(Math.abs(m.resultado)) : '—');
        $('mfKpiLbl-queda').textContent = falta && m.ingresos > 0 ? 'Le falta' : 'Puede gastar';
        color('queda', falta && m.ingresos > 0 ? 'danger' : 'primary', 'bi-wallet2');
        poner('debe', dinero(S.plan.total));
        poner('ahorros', S.reserva === null ? '—' : dinero(S.reserva));
    }

    function textoMotivo(s) {
        const t = S.tipico, r = t.resultado, i = s.indicadores;
        if (s.estado === 'verde') return 'Le quedan ' + dinero(r) + ' al mes y sus cuotas están en un nivel sano.';
        const m = { resultado: r < 0
                ? 'Gasta ' + dinero(-r) + ' más de lo que gana cada mes. En un año le faltarían ' + dinero(-r * 12) + '.'
                : 'Le quedan ' + dinero(r) + ' al mes. Lo recomendable es que le quede al menos el 10 % de lo que gana.' };
        m.cuotas = 'Las cuotas y tarjetas se llevan el ' + pct(i.cuotas.valor) + ' de lo que gana. Lo recomendable es hasta el 30 %.';
        m.reserva = i.reserva ? 'Sus ahorros alcanzan para ' + num(i.reserva.valor, 1) + ' meses de gastos. Lo recomendable son 3.' : '';
        return m[s.motivo] || '';
    }

    function pintarSemaforo() {
        const s = S.semaforo;
        if (!s.estado) {
            return '<div class="d-flex align-items-center gap-3">' + luz('secondary', 'bi-hourglass-split') + '<div><div class="fw-bold">'
                + (s.falta === 'ingreso' ? 'Anote su ingreso para saber cómo está' : 'Anote sus gastos para saber cómo está')
                + '</div><div class="small text-muted">' + (s.falta === 'ingreso' ? 'Ya tenemos sus salidas; falta saber cuánto gana.' : 'Ya tenemos su ingreso; falta saber en qué lo usa.') + '</div></div></div>';
        }
        const icono = { verde: 'bi-check-lg', amarillo: 'bi-exclamation-lg', rojo: 'bi-x-lg' }[s.estado];
        const ind = [['resultado', 'Le queda de lo que gana', v => pct(v)], ['cuotas', 'Se va en cuotas y tarjetas', v => pct(v)], ['reserva', 'Ahorros para emergencias', v => num(v, 1) + ' meses']]
            .filter(x => s.indicadores[x[0]])
            .map(x => '<div class="col-sm-4"><div class="border-start border-3 border-' + COLOR[s.indicadores[x[0]].estado] + ' ps-2"><div class="small text-muted">' + x[1] + '</div><div class="fw-bold">' + x[2](s.indicadores[x[0]].valor) + '</div></div></div>').join('');
        return '<div class="d-flex align-items-center gap-3 mb-3">' + luz(COLOR[s.estado], icono) + '<div><div class="fw-bold fs-6">' + ESTADO[s.estado]
            + (S.preliminar ? ' <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25">Preliminar: ' + S.dias + (S.dias === 1 ? ' día registrado' : ' días registrados') + '</span>' : '')
            + '</div><div class="small">' + esc(textoMotivo(s)) + '</div></div></div><div class="row g-2">' + ind + '</div>';
    }

    function pintarMes() {
        const m = S.mes, max = S.gastos.length ? S.gastos[0].monto : 0;
        const cifra = (t, v, c, nota) => '<div class="col-4"><div class="small text-muted">' + t + '</div><div class="fs-6 fw-bold text-' + c + '">' + dinero(v) + '</div><div class="small text-muted">' + (nota || '') + '</div></div>';
        let h = '<div class="row g-2 mb-3">'
            + cifra('Entra', m.ingresos, 'success', m.por_recibir ? dinero(m.por_recibir) + ' por recibir' : '')
            + cifra('Sale', m.salidas, 'danger', m.por_pagar ? dinero(m.por_pagar) + ' por pagar' : '')
            + (m.ingresos > 0 ? cifra(m.resultado < 0 ? 'Le falta' : 'Puede gastar', Math.abs(m.resultado), m.resultado < 0 ? 'danger' : 'primary', 'hasta fin de mes') : '') + '</div>';
        h += S.gastos.map(g => '<div class="mb-2"><div class="d-flex justify-content-between small"><span><i class="bi ' + esc(g.icono) + ' me-1 text-muted"></i>' + esc(g.nombre) + '</span><span class="mfin-num">' + dinero(g.monto)
            + ' <span class="text-muted">· ' + num(g.monto / m.salidas * 100, 0) + ' %</span></span></div><div class="progress mfin-barra"><div class="progress-bar bg-primary" style="width:' + (g.monto / max * 100).toFixed(1) + '%"></div></div></div>').join('');
        return h;
    }

    function pintarPendientes() {
        return S.pendientes.map((x, i) => {
            const entra = x.tipo === 'ingreso';
            const cuando = x.vencido ? '<span class="text-danger">' + (entra ? 'Debió recibirlo' : 'Venció') + ' el ' + fecha(x.fecha) + '</span>' : (entra ? 'Lo recibe' : 'Vence') + ' el ' + fecha(x.fecha);
            return '<div class="d-flex justify-content-between align-items-center gap-2 py-2 border-bottom"><div class="small"><div class="fw-medium"><i class="bi ' + esc(x.icono) + ' me-1 text-muted"></i>' + esc(x.nombre) + '</div><div class="text-muted">' + cuando
                + '</div></div><div class="d-flex align-items-center gap-2"><span class="mfin-num fw-bold text-' + (entra ? 'success' : 'body') + '">' + dinero(x.monto) + '</span>'
                + (x.que === 'compra' ? '<span class="badge bg-light text-muted border" title="Se marca sola cuando registre el pago en CaMaGaRe">Enlazada</span>' : C.perm.crear ? '<button type="button" class="btn btn-outline-primary btn-sm py-0" data-mf="confirmar" data-i="' + i + '">' + (entra ? 'Ya lo recibí' : 'Ya lo pagué') + '</button>' : '') + '</div></div>';
        }).join('');
    }

    function pintarPorCobrar() {
        const c = S.por_cobrar;
        if (!c.total) return '';
        return tarjeta('<i class="bi bi-hourglass-split me-2 text-primary"></i>Ventas por cobrar', '<div class="d-flex justify-content-between small"><span>Le deben</span><strong>' + dinero(c.total) + '</strong></div>'
            + (c.vencido ? '<div class="d-flex justify-content-between small text-danger"><span>Ya vencido (' + c.n_vencidos + ')</span><strong>' + dinero(c.vencido) + '</strong></div>' : '') + '<div class="form-text mb-0">Sin IVA. No cuenta como dinero disponible hasta que lo cobre.</div>');
    }

    function pintarSugeridos() {
        const g = S.sugerencia;
        if (!g.meta) return '';
        const intro = g.falta > 0
            ? 'Aun bajando lo que se puede, le faltarían <strong>' + dinero(g.falta) + '</strong> al mes. Necesita más ingresos o negociar sus cuotas.'
            : (g.meta === 'equilibrio' ? 'Con estos valores dejaría de gastar más de lo que gana.' : 'Con estos valores ahorraría el 10 % de lo que gana.');
        const f = g.lineas.map(l => '<tr><td>' + esc(l.nombre) + '</td><td class="mfin-num">' + dinero(l.hoy) + '</td><td class="mfin-num ' + (l.sugerido < l.hoy ? 'fw-bold text-primary' : 'text-muted') + '">' + dinero(l.sugerido) + '</td></tr>').join('');
        return tarjetaTabla('<i class="bi bi-lightbulb me-2 text-warning"></i>Valores sugeridos por mes', TABLA + '<tr><th>Gasto</th><th class="text-end">Hoy</th><th class="text-end">Sugerido</th></tr></thead><tbody>' + f
            + '</tbody><tfoot class="table-light"><tr class="fw-bold"><td>Total</td><td class="mfin-num">' + dinero(S.tipico.salidas) + '</td><td class="mfin-num">' + dinero(g.total) + '</td></tr></tfoot></table>', { antes: intro + (S.preliminar ? ' <span class="text-muted">Es preliminar: mejora cuando complete un mes.</span>' : '') });
    }

    function pintarAvisos() {
        const texto = {
            cuota_corta: a => 'Con ' + dinero(a.cuota) + ' al mes nunca terminará de pagar <strong>' + esc(a.nombre) + '</strong>: el interés es mayor que la cuota.',
            gasto_alto: a => 'Este mes lleva ' + dinero(a.monto) + ' en <strong>' + esc(a.nombre) + '</strong>, ' + a.pct + ' % más que lo normal (' + dinero(a.normal) + ').',
            fijo_doble: a => '<strong>' + esc(a.nombre) + '</strong> se repite cada mes y además ' + (a.origen === 'rol' ? 'su rol de pagos está enlazado' : 'sus ventas están enlazadas') + '. Si es el mismo dinero, en «Movimientos» márquelo como «Ya no se repite».',
            doble: a => 'Parece contado dos veces: <strong>' + esc(a.nombre) + '</strong> por ' + dinero(a.monto) + ' del ' + fecha(a.fecha) + ' también llegó enlazado (' + esc(a.enlazado) + '). Si es el mismo, elimine el que anotó a mano.',
            parece_fijo: a => '<strong>' + esc(a.nombre) + '</strong> también lo anotó el mes pasado. ¿Se repite cada mes?' + (C.perm.actualizar ? ' <button type="button" class="btn btn-outline-primary btn-sm py-0 ms-1" data-mf="hacer-fijo" data-id="' + a.id + '">Sí, repetir</button>' : '')
        };
        return S.avisos.map(a => '<div class="alert alert-' + (a.tipo === 'parece_fijo' ? 'info' : 'warning') + ' shadow-sm rounded-3 py-2 px-3 small mb-2"><i class="bi ' + (a.tipo === 'parece_fijo' ? 'bi-arrow-repeat' : 'bi-exclamation-triangle') + ' me-1"></i>' + texto[a.tipo](a) + '</div>').join('');
    }

    function pintarSituacion() {
        const caja = $('mfPane-situacion');
        if (S.vacio) {
            caja.innerHTML = '<div class="card border-0 shadow-sm rounded-3"><div class="card-body text-center py-5"><i class="bi bi-wallet2 fs-3 text-success"></i><h6 class="fw-bold mt-3">Empiece hoy, sin configurar nada</h6>'
                + '<p class="text-muted mb-3">Anote lo que recibe y lo que gasta. Con cada registro, el sistema recalcula cómo está y qué puede mejorar.</p>'
                + (C.perm.crear ? '<button type="button" class="btn btn-primary btn-sm px-3 me-2 shadow-sm" data-mf="nuevo" data-tipo="ingreso"><i class="bi bi-plus-lg me-1"></i>Ingreso</button><button type="button" class="btn btn-primary btn-sm px-3 shadow-sm" data-mf="nuevo" data-tipo="gasto"><i class="bi bi-plus-lg me-1"></i>Gasto</button>' : '')
                + '<p class="small text-muted mt-3 mb-0"><i class="bi bi-lock-fill me-1"></i>Solo usted ve esta información.</p></div></div>';
            return;
        }
        const reserva = '<div class="d-flex justify-content-between align-items-center gap-2"><div class="small">' + (S.reserva === null
            ? 'Díganos cuánto tiene guardado y lo tomaremos en cuenta.' : 'Tiene <strong>' + dinero(S.reserva) + '</strong> para emergencias.') + '</div>'
            + (C.perm.crear ? '<button type="button" class="btn btn-outline-secondary btn-sm py-0" data-mf="reserva">' + (S.reserva === null ? 'Anotar' : 'Cambiar') + '</button>' : '') + '</div>';
        const hist = S.historia.length > 1 ? tarjetaTabla('<i class="bi bi-calendar3 me-2 text-primary"></i>Cómo le ha ido', TABLA + '<tr><th>Mes</th><th class="text-end">Entró</th><th class="text-end">Salió</th><th class="text-end">Resultado</th></tr></thead><tbody>'
            + S.historia.slice().reverse().map(h => '<tr><td>' + mesTxt(h.periodo) + (h.periodo === P ? ' <span class="text-muted">(en curso)</span>' : '') + '</td><td class="mfin-num">' + dinero(h.ingresos) + '</td><td class="mfin-num">' + dinero(h.salidas)
                + '</td><td class="mfin-num fw-bold text-' + (h.resultado < 0 ? 'danger' : 'success') + '">' + dinero(h.resultado) + '</td></tr>').join('') + '</tbody></table>') : '';
        caja.innerHTML = pintarAvisos() + '<div class="row g-3"><div class="col-lg-7">' + tarjeta('<i class="bi bi-speedometer2 me-2 text-primary"></i>Cómo está hoy', pintarSemaforo()) + tarjeta('<i class="bi bi-calendar-check me-2 text-primary"></i>Su mes: ' + mesTxt(S.mes.periodo), pintarMes()) + hist + '</div><div class="col-lg-5">'
            + (S.pendientes.length ? tarjeta('<i class="bi bi-bell me-2 text-primary"></i>Por confirmar', pintarPendientes()) : '') + pintarSugeridos() + pintarPorCobrar() + tarjeta('<i class="bi bi-piggy-bank me-2 text-success"></i>Ahorros', reserva) + '</div></div>';
    }

    // ── Deudas ──
    const ETAPAS = {
        frenar: ['Primero, deje de endeudarse', 'Hoy gasta más de lo que gana. No tome otra deuda y baje gastos con los valores sugeridos de «Mi situación».'],
        cumplir: ['Negocie antes de atrasarse', 'Ni bajando gastos le alcanza para todas las cuotas. Cubra primero lo esencial (vivienda, comida, salud) y pida ampliar el plazo de sus deudas antes de dejar de pagar.'],
        proteger: ['Junte un pequeño ahorro primero', 'Le queda algo cada mes. Guarde el equivalente a un mes de gastos, para que un imprevisto no lo devuelva a la tarjeta. Si ya lo tiene, anótelo en «Ahorros».'],
        atacar: ['Es momento de atacar sus deudas', 'Ponga lo que le sobra en una sola deuda. Al terminarla, pase toda su cuota a la siguiente.']
    };

    function pintarPlan(plan) {
        if (plan.sin_tasa.length) {
            return '<p class="small mb-0"><i class="bi bi-info-circle me-1"></i>Para decirle cuál pagar primero falta el interés de: <strong>' + plan.sin_tasa.map(esc).join(', ') + '</strong>. Lo encuentra en el contrato o en el estado de cuenta.</p>';
        }
        const o = plan.opciones, act = o.actual, una = o.interes.orden.length === 1, con = plan.extra > 0;
        const col = [['actual', 'Como paga hoy']].concat(!con ? [] : una ? [['interes', 'Con ' + dinero(plan.extra) + ' más']] : [['interes', 'Primero la de más interés'], ['saldo', 'Primero la más pequeña']]);
        const celda = (k, f) => col.map(c => '<td class="mfin-num">' + f(o[c[0]]) + '</td>').join('');
        let msg = '';
        if (con && o.interes.meses !== null) {
            if (act.meses === null) msg = 'Como paga hoy no terminaría nunca. Con ' + dinero(plan.extra) + ' más al mes termina en ' + meses(o.interes.meses) + '.';
            else msg = 'Con ' + dinero(plan.extra) + ' más al mes termina ' + meses(act.meses - o.interes.meses) + ' antes y ahorra ' + dinero(act.interes - o.interes.interes) + ' en intereses.';
            if (!una && o.saldo.meses !== null) {
                const dif = o.saldo.interes - o.interes.interes;
                msg += ' Empiece por <strong>' + esc(o.interes.orden[0]) + '</strong>.' + (o.interes.orden[0] !== o.saldo.orden[0]
                    ? ' Si prefiere ver resultados pronto, empiece por <strong>' + esc(o.saldo.orden[0]) + '</strong>' + (dif > 0 ? ': le cuesta ' + dinero(dif) + ' más.' : '.') : '');
            }
        }
        return '<div class="d-flex align-items-center gap-2 mb-2 small"><label for="mfExtra">Si paga cada mes</label><div class="input-group input-group-sm" style="width:130px;"><span class="input-group-text">$</span><input id="mfExtra" type="number" min="0" step="1" inputmode="decimal" class="form-control" value="' + plan.extra + '"></div><span>adicionales:</span></div>'
            + '<div class="mfin-scroll border rounded mb-2">' + TABLA + '<tr><th></th>' + col.map(c => '<th class="text-end">' + c[1] + '</th>').join('') + '</tr></thead><tbody>'
            + '<tr><td>Termina en</td>' + celda('meses', x => x.meses === null ? 'Nunca' : meses(x.meses)) + '</tr><tr><td>Interés total</td>' + celda('interes', x => x.interes === null ? '—' : dinero(x.interes)) + '</tr>'
            + (una ? '' : '<tr><td>Primera que termina</td>' + celda('primera', x => x.primera ? esc(x.primera.nombre) + ' (mes ' + x.primera.mes + ')' : '—') + '</tr>') + '</tbody></table></div>'
            + (msg ? '<p class="small mb-1">' + msg + '</p>' : '') + '<p class="small text-muted mb-0">Es una estimación: supone que las tasas no cambian y que no compra más con las tarjetas.</p>';
    }

    function pintarDeudas() {
        const tituloDeudas = '<i class="bi bi-credit-card me-2 text-primary"></i>Préstamos, tarjetas y compras a cuotas';
        const vivas = S.deudas.filter(d => d.saldo > 0), nueva = C.perm.crear ? '<button type="button" class="btn btn-primary btn-sm py-0" data-mf="nueva-deuda"><i class="bi bi-plus-lg me-1"></i>Agregar</button>' : '';
        const f = S.deudas.map(d => '<tr class="mfin-fila" role="button" tabindex="0" data-mf="editar-deuda" data-id="' + d.id + '"><td><div class="fw-medium">' + esc(d.nombre) + '</div><div class="text-muted">' + esc(C.tiposDeuda[d.tipo]) + '</div></td><td class="mfin-num fw-bold">' + dinero(d.saldo) + '</td><td class="mfin-num">'
            + dinero(d.cuota) + '</td><td class="mfin-num">' + (d.tasa === null ? '<span class="text-warning">Falta</span>' : num(d.tasa, 2) + ' %') + '</td><td class="text-nowrap">' + (d.saldo <= 0 ? '<span class="text-success">Sin deuda</span>' : d.meses === null ? '<span class="text-danger">Nunca, con esa cuota</span>' : mesTxt(d.termina))
            + '</td><td class="text-end">' + (d.saldo > 0 && C.perm.crear ? '<button type="button" class="btn btn-outline-primary btn-sm py-0" data-mf="pagar" data-id="' + d.id + '">Pagar</button>' : '') + '</td></tr>').join('');
        $('mfPane-deudas').innerHTML = '<div class="row g-3"><div class="col-lg-7">' + (S.deudas.length
            ? tarjetaTabla(tituloDeudas, TABLA + '<tr><th>Deuda</th><th class="text-end">Debe</th><th class="text-end">Paga al mes</th><th class="text-end">Interés anual</th><th>Termina</th><th></th></tr></thead><tbody>' + f + '</tbody>'
                + (vivas.length > 1 ? '<tfoot class="table-light"><tr class="fw-bold"><td>Total</td><td class="mfin-num">' + dinero(S.plan.total) + '</td><td class="mfin-num">' + dinero(vivas.reduce((a, d) => a + d.cuota, 0)) + '</td><td colspan="3"></td></tr></tfoot>' : '') + '</table>', { extra: nueva })
            : tarjeta(tituloDeudas, '<p class="text-muted text-center py-3 mb-0">No ha anotado deudas. Si tiene un préstamo o una tarjeta, agréguelo para saber cuándo termina y cuál pagar primero.</p>', nueva)) + '</div><div class="col-lg-5">'
            + (S.etapa ? tarjeta('<i class="bi bi-signpost me-2 text-primary"></i>Su siguiente paso', '<div class="fw-bold mb-1">' + ETAPAS[S.etapa][0] + '</div><div class="small">' + ETAPAS[S.etapa][1] + '</div>') : '')
            + (vivas.length ? tarjeta('<i class="bi bi-trophy me-2 text-warning"></i>Cómo terminar antes', '<div id="mfPlan">' + pintarPlan(S.plan) + '</div>') : '') + '</div></div>';
    }

    // ── Próximos meses ──
    let alcance = 6, ideasListas = false;
    function pintarProximos() {
        const p = S.proximos, caja = $('mfProximos'), titulo = '<i class="bi bi-graph-up me-2 text-primary"></i>Próximos meses';
        if (!p) {
            caja.innerHTML = tarjeta(titulo, '<p class="text-muted text-center py-3 mb-0">Anote al menos un ingreso y sus gastos para ver los próximos meses.</p>');
            return;
        }
        const ms = p.meses.slice(0, alcance), fin = ms[ms.length - 1], ahorro = S.reserva !== null;
        const cobrar = S.por_cobrar.meses, pagar = S.por_pagar_enlazado.meses, hayC = ms.some(m => cobrar[m.periodo]), hayP = ms.some(m => pagar[m.periodo]);
        const sin = p.sin_dinero && p.sin_dinero <= fin.periodo ? p.sin_dinero : null;
        const res = fin.acumulado < 0 ? 'Si sigue igual, en ' + meses(alcance) + ' le faltarían <strong class="text-danger">' + dinero(-fin.acumulado) + '</strong>.' : 'Si sigue igual, en ' + meses(alcance) + ' tendría <strong class="text-success">' + dinero(fin.acumulado) + '</strong>' + (ahorro ? ', contando sus ahorros.' : '.');
        const f = ms.map(m => '<tr><td class="text-nowrap">' + mesTxt(m.periodo) + (m.terminan.length ? '<div class="text-success"><i class="bi bi-check-circle me-1"></i>Termina ' + m.terminan.map(esc).join(', ') + '</div>' : '') + '</td><td class="mfin-num">' + dinero(m.ingreso) + '</td><td class="mfin-num">' + dinero(m.gastos) + '</td><td class="mfin-num">' + dinero(m.cuotas)
            + '</td><td class="mfin-num text-' + (m.resultado < 0 ? 'danger' : 'success') + '">' + dinero(m.resultado) + '</td><td class="mfin-num fw-bold text-' + (m.acumulado < 0 ? 'danger' : 'body') + '">' + dinero(m.acumulado) + '</td>'
            + (hayC ? '<td class="mfin-num text-muted">' + (cobrar[m.periodo] ? dinero(cobrar[m.periodo]) : '') + '</td>' : '') + (hayP ? '<td class="mfin-num text-muted">' + (pagar[m.periodo] ? dinero(pagar[m.periodo]) : '') + '</td>' : '') + '</tr>').join('');
        caja.innerHTML = tarjetaTabla(titulo, TABLA + '<tr><th>Mes</th><th class="text-end">Entra</th><th class="text-end">Gasta</th><th class="text-end">Cuotas</th><th class="text-end">Le queda</th><th class="text-end">Acumulado</th>' + (hayC ? '<th class="text-end">Por cobrar</th>' : '') + (hayP ? '<th class="text-end">Compras por pagar</th>' : '') + '</tr></thead><tbody>' + f + '</tbody></table>', {
            antes: res + (sin && ahorro && S.reserva > 0 ? ' Sus ahorros se acabarían en <strong>' + mesTxt(sin) + '</strong>.' : '') + (S.preliminar ? ' <span class="text-muted">Es preliminar: mejora cuando complete un mes.</span>' : ''),
            pie: 'Repite un mes normal suyo y descuenta cada deuda hasta que termina.' + (hayC || hayP ? ' Lo pendiente de cobrar y pagar es solo de referencia: ya está representado en sus promedios.' : ''),
            extra: '<div class="btn-group btn-group-sm" role="group" aria-label="Meses">' + [3, 6, 12, 24].map(n => '<button type="button" class="btn btn-outline-primary' + (n === alcance ? ' active' : '') + '" data-mf="alcance" data-n="' + n + '">' + n + '</button>').join('') + '</div>'
        });
    }

    async function cargarIdeas() {
        if (ideasListas) return;
        ideasListas = true;
        try {
            const d = (await pedir('ideasAjax', null, true)).data;
            let h = '';
            if (!d.sabe) h = '<p class="small text-muted mb-0">Cuando anote su ingreso y sus gastos, aquí verá cuánto le falta y de dónde podría salir.</p>';
            else if (d.falta <= 0) h = '<p class="small mb-0"><i class="bi bi-check-circle text-success me-1"></i>Hoy ya ahorra al menos el 10 % de lo que gana.</p>';
            else h = '<p class="small mb-0">' + (d.meta === 'equilibrio' ? 'Para no gastar más de lo que gana' : 'Para ahorrar el 10 % de lo que gana') + ' le faltan <strong>' + dinero(d.falta) + '</strong> al mes: unos <strong>' + dinero(d.semana) + '</strong> por semana.</p>';
            const v = d.vencidas;
            if (v.n) {
                h += '<div class="border-top pt-2 mt-2"><div class="fw-bold small">Cobre lo que ya le deben</div><p class="small mb-1">Tiene ' + v.n + (v.n === 1 ? ' venta vencida' : ' ventas vencidas') + ' por ' + dinero(v.saldo) + '.'
                    + (d.falta > 0 ? ' Si las cobra, cubriría lo que le falta de ' + (v.neto >= d.falta ? meses(Math.floor(v.neto / d.falta)) : 'una parte de este mes') + '.' : '') + '</p><ul class="small mb-0 ps-3">'
                    + v.lista.map(x => '<li>' + esc(x.nombre) + ' · ' + esc(x.numero) + ': ' + dinero(x.saldo) + ' <span class="text-muted">(venció el ' + fecha(x.vence) + ')</span></li>').join('') + '</ul></div>';
            }
            if (d.n_clientes) {
                h += '<div class="border-top pt-2 mt-2"><div class="fw-bold small">Llame a clientes que dejaron de comprar</div><ul class="small mb-0 ps-3">'
                    + d.clientes.map(x => '<li>' + esc(x.nombre) + ': compraba cada ' + x.cada + ' días y lleva ' + x.sin_comprar + '. Su compra normal es de ' + dinero(x.compra) + '.</li>').join('') + '</ul></div>';
            }
            if (d.falta > 0 && !d.ventas) {
                h += '<div class="border-top pt-2 mt-2"><div class="fw-bold small">De dónde podría salir</div><ul class="small mb-0 ps-3"><li>Horas extra o un trabajo adicional que le deje ' + dinero(d.semana) + ' por semana.</li><li>Vender algo que ya no usa: ayuda una vez, no todos los meses.</li><li>Bajar gastos con los valores sugeridos de «Mi situación».</li></ul></div>';
            }
            $('mfIdeas').innerHTML = tarjeta('<i class="bi bi-lightbulb me-2 text-warning"></i>Ideas para mejorar sus ingresos', h + (d.falta > 0 ? '<button type="button" class="btn btn-outline-primary btn-sm mt-3" data-mf="probar-ingreso" data-monto="' + d.falta + '">Ver cómo quedaría</button>' : ''));
        } catch (e) {
            ideasListas = false;
            $('mfIdeas').innerHTML = '';
        }
    }

    // ── Enlaces ──
    let E = null, enlacesListos = false;
    async function cargarEnlaces() {
        if (!C.enlaces || enlacesListos) return;
        enlacesListos = true;
        try { E = (await pedir('enlacesAjax', null, true)).data; pintarEnlaces(); } catch (e) { enlacesListos = false; $('mfPane-enlaces').innerHTML = '<div class="alert alert-warning shadow-sm rounded-3"><i class="bi bi-exclamation-triangle me-2"></i>' + esc(e.message) + '</div>'; }
    }

    let verTodas = false, buscaEmpresa = '';
    function pintarEnlaces(soloLista) {
        const no = C.perm.crear ? '' : ' disabled';
        const op = (v, act, t) => '<option value="' + v + '"' + (v === act ? ' selected' : '') + '>' + t + '</option>';
        const campoEnl = (t, c) => '<div><label class="form-label small fw-bold mb-1 d-block text-muted">' + t + '</label>' + c + '</div>';
        const bloque = (e, i, t) => {
            const x = e[t];
            if (!x) return '';
            const on = x.modo !== 'no';
            return '<div class="col-md-6"><div class="border rounded p-2 h-100"><div class="fw-bold small mb-1">' + (t === 'ventas' ? 'Mis ventas' : 'Mis compras') + '</div><div class="d-flex flex-wrap gap-2 align-items-end" data-i="' + i + '" data-tipo="' + t + '">'
                + campoEnl('Enlazar', '<select class="form-select form-select-sm" style="width:auto;" data-enl="modo" aria-label="Cómo enlazar"' + no + '>' + op('no', x.modo, 'No enlazar') + op('elegir', x.modo, 'Elegir una por una') + op('auto', x.modo, 'Automático') + '</select>')
                + (on && t === 'compras' && x.modo === 'auto' ? campoEnl('Qué compras', '<select class="form-select form-select-sm" style="width:auto;" data-enl="alcance" aria-label="Qué compras"' + no + '>' + op('personal', x.alcance, 'Solo gasto personal') + op('todas', x.alcance, 'Todas') + '</select>') : '')
                + (on ? campoEnl(t === 'ventas' ? 'Cobros desde' : 'Pagos desde', '<input type="date" class="form-control form-control-sm" style="width:145px;" data-enl="desde" value="' + x.desde + '" max="' + C.hoy + '" title="' + (t === 'ventas' ? 'Cobros' : 'Pagos') + ' desde esta fecha" aria-label="Desde"' + no + '>') + '<button type="button" class="btn btn-outline-primary btn-sm" data-mf="docs" data-i="' + i + '" data-tipo="' + t + '">' + (x.modo === 'elegir' ? 'Elegir' : 'Revisar') + '</button>' : '') + '</div></div></div>';
        };
        const activa = e => (e.ventas && e.ventas.modo !== 'no') || (e.compras && e.compras.modo !== 'no');
        const pocas = E.empresas.length <= 5, plano = t => String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
        // Sin texto: las enlazadas (o todas, si son pocas). Con texto: las que contienen todas las palabras.
        const palabras = plano(buscaEmpresa).split(/\s+/).filter(Boolean);
        const elegidas = E.empresas.map((e, i) => [e, i]).filter(([e]) => palabras.length ? palabras.every(p => plano(e.empresa + ' ' + e.ruc).includes(p)) : pocas || verTodas || activa(e));
        const tope = palabras.length ? 20 : elegidas.length;
        const emp = elegidas.slice(0, tope).map(([e, i]) => '<div class="mb-3"><div class="fw-medium small mb-1"><i class="bi bi-building me-1 text-muted"></i>' + esc(e.empresa) + ' <span class="text-muted">' + esc(e.ruc) + '</span></div>'
            + (e.sociedad && e.ventas ? '<div class="small text-warning-emphasis mb-1"><i class="bi bi-exclamation-triangle me-1"></i>Es una sociedad: lo que vende es de la empresa, no suyo. Anote mejor su sueldo o las utilidades que recibe.</div>' : '') + '<div class="row g-2">' + bloque(e, i, 'ventas') + bloque(e, i, 'compras') + '</div></div>').join('')
            + (elegidas.length > tope ? '<p class="small text-muted mb-0">Hay ' + (elegidas.length - tope) + ' más. Escriba algo más para encontrar la suya.</p>' : '');
        const vacio = palabras.length ? 'No se encontró ninguna empresa con ese nombre o RUC.' : E.empresas.length ? 'Todavía no ha enlazado ninguna. Busque la empresa por nombre o RUC.' : 'No tiene acceso a ventas ni compras en ninguna empresa.';
        const lista = (emp || '<p class="small text-muted mb-0">' + vacio + '</p>')
            + (!pocas && !verTodas && !palabras.length ? '<button type="button" class="btn btn-outline-secondary btn-sm mt-2" data-mf="ver-empresas">Ver mis ' + E.empresas.length + ' empresas</button>' : '');
        // Mientras se escribe solo cambia la lista: el cursor sigue en el buscador.
        if (soloLista) { $('mfEmpresas').innerHTML = lista; return; }
        const rol = E.rol.map(t => '<div class="border rounded p-2 mb-2 small"><div class="fw-medium">' + esc(t.empresa) + '</div>' + (t.estado === 'aprobado'
            ? '<div class="text-success mb-1"><i class="bi bi-check-circle me-1"></i>Enlazado: su sueldo entra solo cuando la empresa registra el pago.</div>' + (t.prestamo ? '<div class="mb-1">Le falta por descontar <strong>' + dinero(t.prestamo) + '</strong> de préstamos de la empresa. No los anote como deuda: ya se restan de su sueldo.</div>' : '')
                + '<div class="d-flex gap-2 align-items-center"><label>Pagos desde <input type="date" class="form-control form-control-sm d-inline-block" style="width:145px;" data-rol-desde="' + t.id_empleado + '" value="' + t.desde + '" max="' + C.hoy + '"' + no + '></label>' + (C.perm.crear ? '<button type="button" class="btn btn-outline-danger btn-sm" data-mf="rol-quitar" data-id="' + t.id_empleado + '">Quitar</button>' : '') + '</div>'
            : t.estado === 'solicitado' ? '<div class="text-muted"><i class="bi bi-hourglass-split me-1"></i>Esperando que la empresa lo apruebe.</div>' + (t.correo && C.perm.crear ? '<button type="button" class="btn btn-link btn-sm p-0" data-mf="rol-codigo" data-id="' + t.id_empleado + '">Usar un código en su lugar</button>' : '')
            : '<div class="mb-1">' + (t.estado === 'rechazado' ? 'La empresa no aprobó su solicitud.' : 'Hay un empleado activo con su cédula. ¿Es usted?') + '</div>' + (C.perm.crear ? '<div class="d-flex gap-2 flex-wrap">' + (t.correo ? '<button type="button" class="btn btn-primary btn-sm" data-mf="rol-codigo" data-id="' + t.id_empleado + '">Enviar código a ' + esc(t.correo) + '</button>' : '')
                + (t.estado !== 'rechazado' ? '<button type="button" class="btn btn-outline-secondary btn-sm" data-mf="rol-solicitar" data-id="' + t.id_empleado + '">' + (t.correo ? 'No uso ese correo' : 'Pedir aprobación a la empresa') + '</button>' : '') + '</div>' : '')) + '</div>').join('');
        $('mfPane-enlaces').innerHTML = '<div class="row g-3"><div class="col-lg-7">' + tarjeta('<i class="bi bi-link-45deg me-2 text-primary"></i>Ventas y compras', '<p class="small text-muted">Lo que cobre o pague en CaMaGaRe entra solo aquí, sin anotarlo otra vez. Las facturas y compras no se modifican.</p>'
            + (E.empresas.length > 1 ? '<div class="input-group input-group-sm mb-3"><span class="input-group-text bg-white text-muted"><i class="bi bi-search"></i></span><input type="search" id="mfEmpBuscar" class="form-control shadow-none" maxlength="100" placeholder="Buscar empresa por nombre o RUC" aria-label="Buscar empresa" autocomplete="off" value="' + esc(buscaEmpresa) + '"></div>' : '')
            + '<div id="mfEmpresas">' + lista + '</div>') + '</div><div class="col-lg-5">'
            + tarjeta('<i class="bi bi-cash-coin me-2 text-success"></i>Rol de pagos', rol || '<p class="small text-muted mb-0">No encontramos un empleado activo con su cédula. Anote su sueldo como ingreso y marque «Se repite cada mes».</p>') + '</div></div>';
    }

    /** Escribe un cambio de enlace y vuelve a pintar todo lo que depende de él. */
    async function enlazar(accion, datos, ok) {
        const bien = await guardar(accion, datos, null, ok);
        enlacesListos = false;
        await cargarEnlaces();
        return bien;
    }

    let docsDe = null, turnoDocs = 0, docs = [];
    async function listarDocs() {
        const n = ++turnoDocs;
        try {
            const j = await pedir('documentosAjax', { tipo: docsDe.tipo, id_empresa: docsDe.id_empresa, b: $('mfDocsBuscar').value });
            if (n !== turnoDocs) return;
            docs = j.rows;
            const cats = categorias.filter(c => c.tipo === (docsDe.tipo === 'ventas' ? 'ingreso' : 'gasto')), no = C.perm.crear ? '' : ' disabled';
            $('mfDocsFilas').innerHTML = docs.map((d, i) => '<tr><td><input type="checkbox" class="form-check-input" data-doc="incluido" data-i="' + i + '" aria-label="Contar este documento"' + (d.incluido ? ' checked' : '') + no + '></td><td class="text-nowrap">' + fecha(d.fecha) + '</td><td>' + esc(d.nombre) + '<div class="text-muted">' + esc(d.numero) + '</div></td><td class="mfin-num">' + dinero(d.total)
                + '</td><td><select class="form-select form-select-sm" data-doc="id_categoria" data-i="' + i + '" aria-label="Categoría"' + no + '>' + cats.map(c => '<option value="' + c.id + '"' + (c.id == d.id_categoria ? ' selected' : '') + '>' + esc(c.nombre) + '</option>').join('') + '</select></td></tr>').join('') || '<tr><td colspan="5" class="text-center text-muted py-4">No hay documentos.</td></tr>';
        } catch (e) { if (n === turnoDocs) falla(e); }
    }

    async function verEnlazado(r) {
        const conDoc = r.origen !== 'rol' && C.perm.crear;
        const res = await Swal.fire({ titleText: r.descripcion || r.categoria, html: fecha(r.fecha) + ' · <strong>' + dinero(parseFloat(r.monto)) + '</strong><br><span class="small text-muted">' + ({ ventas: 'Cobro de una venta', compras: 'Pago de una compra', rol: 'Pago de su rol' }[r.origen]) + ' en ' + esc(r.empresa) + '. Se corrige en su módulo, no aquí.</span>',
            showDenyButton: conDoc, denyButtonText: 'No contarlo', confirmButtonText: 'Cerrar' });
        if (res.isDenied) {
            await guardar('marcarDocumentoAjax', { documento: r.documento, id_documento: r.id_documento, id_empresa: r.id_empresa, incluido: 0 }, null, 'Ya no se cuenta');
        }
    }

    // ── Movimientos ──
    const filtros = () => ({ b: $('mfBuscar').value.trim(), orden: window.CMG_ordenParam ? window.CMG_ordenParam(orden) : '' });
    let turnoLista = 0;
    async function listar(p) {
        const n = ++turnoLista, f = filtros();
        try {
            const j = await pedir('listadoAjax', Object.assign({ page: p }, f), true);
            if (n !== turnoLista) return;
            ultima = Math.max(1, Math.ceil(j.total / j.perPage));
            if (p > ultima) return listar(ultima);   // se eliminó lo último de la página
            pagina = p;
            filas = j.rows;
            fijos = j.fijos;
            const insignia = t => { const c = { ingreso: 'success', gasto: 'danger', pago: 'primary' }[t]; return '<span class="badge bg-' + c + ' bg-opacity-10 text-' + c + ' border border-' + c + ' border-opacity-25">' + esc(C.tipos[t]) + '</span>'; };
            $('mfFilas').innerHTML = filas.map((r, i) => {
                const omitido = parseFloat(r.monto) === 0;
                return '<tr class="mfin-fila' + (omitido ? ' text-muted' : '') + '" role="button" tabindex="0" data-mf="abrir-mov" data-i="' + i + '"><td class="text-nowrap" data-col="fecha">' + fecha(r.fecha) + '</td><td data-col="tipo">' + insignia(r.tipo) + '</td><td data-col="categoria">'
                    + esc(r.categoria) + (r.id_fijo ? ' <i class="bi bi-arrow-repeat text-muted" title="Se repite cada mes"></i>' : '') + (r.origen ? ' <i class="bi bi-link-45deg text-primary" title="Enlazado desde CaMaGaRe"></i>' : '') + '</td><td data-col="descripcion" class="text-truncate" style="max-width:260px;">' + esc(omitido ? 'Este mes no' : r.descripcion) + '</td><td data-col="tarjeta">' + esc(r.tarjeta) + '</td><td class="mfin-num fw-medium text-' + (r.tipo === 'ingreso' ? 'success' : 'body') + '" data-col="monto">' + (r.tipo === 'ingreso' ? '' : '-') + dinero(parseFloat(r.monto)) + '</td></tr>';
            }).join('') || '<tr><td colspan="6" class="text-center text-muted py-5"><i class="bi bi-inbox fs-3 d-block mb-2"></i>No se encontraron movimientos.</td></tr>';
            const desde = j.total ? (p - 1) * j.perPage + 1 : 0;
            $('mfInfo').textContent = desde + '-' + Math.min(p * j.perPage, j.total) + '/' + j.total;
            const b = document.querySelectorAll('#paginationContainer [data-paso]');
            b[0].disabled = p <= 1;
            b[1].disabled = p >= ultima;
            $('mfTotales').innerHTML = '<span>Ingresos: <strong class="text-success">' + dinero(j.ingresos) + '</strong></span><span>Gastos: <strong class="text-danger">' + dinero(j.gastos) + '</strong></span><span>Pagos de deudas: <strong class="text-primary">' + dinero(j.pagos) + '</strong></span>';
            const q = new URLSearchParams(f).toString();
            $('mfPdf').href = C.url + '/export-pdf?' + q;
            $('mfExcel').href = C.url + '/export-excel?' + q;
            $('mfFijosCard').classList.toggle('d-none', !fijos.length);
            $('mfFijos').innerHTML = fijos.map((x, i) => '<tr' + (C.perm.actualizar ? ' class="mfin-fila" role="button" tabindex="0" data-mf="abrir-fijo" data-i="' + i + '"' : '') + '><td><i class="bi ' + esc(x.icono) + ' me-1 text-muted"></i>' + esc(x.descripcion || x.categoria) + (x.tarjeta ? ' <span class="text-muted">· ' + esc(x.tarjeta) + '</span>' : '')
                + '</td><td>' + insignia(x.tipo) + '</td><td>' + x.dia + '</td><td class="mfin-num fw-medium text-' + (x.tipo === 'ingreso' ? 'success' : 'body') + '">' + (x.tipo === 'ingreso' ? '' : '-') + dinero(parseFloat(x.monto)) + '</td></tr>').join('');
        } catch (e) {
            if (n === turnoLista) $('mfFilas').innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">' + esc(e.message) + '</td></tr>';
        }
    }

    // ── Formularios ──
    const campo = (f, n) => $(f).elements.namedItem(n);
    function opcionesCategoria(tipo, valor) {
        $('mfMovCat').innerHTML = '<option value="">Elija…</option>' + categorias.filter(c => c.tipo === tipo).map(c => '<option value="' + c.id + '">' + esc(c.nombre) + '</option>').join('')
            + (C.perm.crear ? '<option value="nueva">+ Otra categoría…</option>' : '');
        $('mfMovCat').value = valor || '';
        $('mfCatNueva').classList.add('d-none');
        $('mfCatClaseCaja').classList.toggle('d-none', tipo !== 'gasto');
    }

    function abrirMov(tipo, r) {
        const f = $('mfMovForm');
        f.reset();
        nuevoToken();
        campo('mfMovForm', 'id').value = r ? r.id : '';
        campo('mfMovForm', 'tipo').value = tipo;
        $('mfMovTitulo').textContent = (r ? 'Modificar ' : 'Nuevo ') + tipo;
        $('mfMovCatLbl').textContent = tipo === 'ingreso' ? '¿De dónde viene? *' : '¿En qué? *';
        $('mfMovFecha').value = r ? r.fecha : C.hoy;
        $('mfMovMonto').value = r ? r.monto : '';
        $('mfMovDesc').value = r ? r.descripcion || '' : '';
        opcionesCategoria(tipo, r && r.id_categoria);
        const tarjetas = (S ? S.deudas : []).filter(d => d.tipo === 'tarjeta').map(d => [d.id, d.nombre]);
        if (r && r.id_deuda && !tarjetas.some(t => t[0] == r.id_deuda)) tarjetas.push([r.id_deuda, r.tarjeta]);
        $('mfMovTarjeta').innerHTML = '<option value="">Efectivo, débito o transferencia</option>' + tarjetas.map(t => '<option value="' + t[0] + '">Tarjeta ' + esc(t[1]) + '</option>').join('');
        $('mfMovTarjeta').value = r && r.id_deuda ? r.id_deuda : '';
        $('mfMovTarjetaCaja').classList.toggle('d-none', tipo !== 'gasto' || !tarjetas.length);
        $('mfMovRepetirCaja').classList.toggle('d-none', !!(r && r.id_fijo));
        $('mfMovEliminar')?.classList.toggle('d-none', !r);
        f.querySelector('[type=submit]').classList.toggle('d-none', !!r && !C.perm.actualizar);
        modal('mfModalMov').show();
    }

    async function verPago(r) {
        const cero = parseFloat(r.monto) === 0;
        const res = await Swal.fire({
            titleText: cero ? 'Este mes no' : 'Pago de ' + r.categoria,
            html: cero ? 'Marcó que «' + esc(r.descripcion || r.categoria) + '» no ocurrió ese mes.' : fecha(r.fecha) + ' · <strong>' + dinero(parseFloat(r.monto)) + '</strong><br><span class="small text-muted">Interés estimado ' + dinero(parseFloat(r.interes)) + ' · Bajó la deuda ' + dinero(parseFloat(r.capital)) + '</span>',
            showDenyButton: C.perm.eliminar, denyButtonText: cero ? 'Deshacer' : 'Eliminar', confirmButtonText: 'Cerrar'
        });
        if (res.isDenied) guardar('eliminarMovimientoAjax', { id: r.id }, null, cero ? 'Vuelve a estar pendiente' : 'Pago eliminado');
    }

    function abrirPago(x) {
        pagoDe = x;
        nuevoToken();
        $('mfPagoForm').reset();
        campo('mfPagoForm', 'id').value = x.id;
        campo('mfPagoForm', 'periodo').value = x.periodo;
        $('mfPagoTitulo').textContent = x.nombre;
        $('mfPagoMonto').value = x.monto.toFixed(2);
        $('mfPagoFecha').value = x.fecha < C.hoy ? x.fecha : C.hoy;
        $('mfPagoNota').textContent = x.que === 'deuda' ? 'El interés del mes se calcula solo; el resto baja la deuda.' : '';
        $('mfPagoOmitir').classList.toggle('d-none', x.que !== 'fijo');
        modal('mfModalPago').show();
    }

    function ajustarDeuda() {
        const t = $('mfDeudaTipo').value, tarj = t === 'tarjeta';
        $('mfDeudaPlazoCaja').classList.toggle('d-none', tarj);
        if (tarj) $('mfDeudaPlazo').value = '';
        $('mfDeudaCuotaLbl').textContent = tarj ? '¿Cuánto paga al mes? *' : 'Cuota mensual';
        $('mfDeudaNota').textContent = tarj ? 'Lo que compre con esta tarjeta y anote como gasto se suma solo a la deuda. Al pagarla no se cuenta otra vez.'
            : 'Escriba la cuota o cuántas faltan. Si solo pone cuántas faltan, la cuota se calcula.';
    }

    function abrirDeuda(d) {
        $('mfDeudaForm').reset();
        nuevoToken();
        const v = d || {};
        campo('mfDeudaForm', 'id').value = v.id || '';
        $('mfDeudaTitulo').textContent = v.id ? 'Modificar deuda' : 'Nueva deuda';
        $('mfDeudaTipo').value = v.tipo || 'prestamo';
        $('mfDeudaTipo').querySelectorAll('option').forEach(o => { o.disabled = !!v.id && o.value !== v.tipo; });
        $('mfDeudaNombre').value = v.nombre || '';
        $('mfDeudaSaldo').value = v.saldo != null ? v.saldo : '';
        $('mfDeudaTasa').value = v.tasa != null ? v.tasa : '';
        $('mfDeudaCuota').value = v.cuota || '';
        $('mfDeudaPlazo').value = v.plazo || '';
        $('mfDeudaPago').min = P + '-01';
        $('mfDeudaPago').value = v.proximo_pago || C.hoy;
        $('mfDeudaEliminar')?.classList.toggle('d-none', !v.id);
        $('mfDeudaForm').querySelector('[type=submit]').classList.toggle('d-none', !!v.id && !C.perm.actualizar);
        ajustarDeuda();
        modal('mfModalDeuda').show();
    }

    /** Mismo día del mes siguiente (el 31 pasa al último día). */
    function mesSiguiente() {
        const [a, m, d] = C.hoy.split('-').map(Number), y = m === 12 ? a + 1 : a, n = m === 12 ? 1 : m + 1;
        return y + '-' + String(n).padStart(2, '0') + '-' + String(Math.min(d, new Date(y, n, 0).getDate())).padStart(2, '0');
    }

    // ── ¿Qué pasa si…? ──
    function ajustarSim() {
        const t = $('mfSimTipo').value;
        document.querySelectorAll('[data-sim]').forEach(x => x.classList.toggle('d-none', !x.dataset.sim.split(' ').includes(t)));
        $('mfSimMontoLbl').textContent = { compra: '¿Cuánto cuesta?', prestamo: '¿Cuánto le prestan?', mas_gasto: '¿Cuánto gastaría al mes?', menos_gasto: '¿Cuánto menos al mes?', mas_ingreso: '¿Cuánto más al mes?', menos_ingreso: '¿Cuánto menos al mes?' }[t];
        $('mfSimNombre').placeholder = t === 'prestamo' ? 'Banco' : 'Bicicleta';
        limpiarSim();
    }
    function limpiarSim() {
        turnoSim++;
        $('mfSimResultado').innerHTML = '<div class="card border-0 shadow-sm rounded-3"><div class="card-body text-center text-muted py-5"><i class="bi bi-question-circle fs-3 d-block mb-2"></i>Escriba el valor y vea qué pasaría con sus finanzas.</div></div>';
    }

    async function simular() {
        const n = ++turnoSim, tipo = $('mfSimTipo').value;
        try {
            const r = (await pedir('simularAjax', new FormData($('mfSimForm')))).data;
            if (n !== turnoSim) return;
            if (r.falta === 'ingreso') {
                $('mfSimIngresoCaja').classList.remove('d-none');
                $('mfSimIngreso').focus();
                return;
            }
            const deuda = tipo === 'compra' || tipo === 'prestamo', a = r.antes, d = r.despues, res = d.resultado;
            const color = { si: 'success', cuidado: 'warning', no: 'danger' }[r.veredicto];
            let titulo, texto;
            if (tipo === 'menos_gasto' || tipo === 'mas_ingreso') {
                titulo = 'Mejoraría ' + dinero(res - a.resultado) + ' al mes';
                texto = res < 0 ? 'Todavía le faltarían ' + dinero(-res) + ' cada mes.' : 'Le quedarían ' + dinero(res) + ' cada mes.';
            } else {
                titulo = tipo === 'menos_ingreso' ? { si: 'Podría manejarlo', cuidado: 'Quedaría ajustado', no: 'No le alcanzaría' }[r.veredicto] : { si: 'Puede hacerlo', cuidado: 'Puede, pero con cuidado', no: 'No le conviene ahora' }[r.veredicto];
                const peso = d.indicadores.cuotas ? d.indicadores.cuotas.valor : 0;
                texto = res < 0 ? 'Le faltarían ' + dinero(-res) + ' cada mes. ' + (deuda ? 'Para pagarlo sin endeudarse más, primero tendría que bajar sus gastos en ' + dinero(-res) + ' al mes.' : 'Tendría que bajar otros gastos en ese valor.')
                    : 'Le quedarían ' + dinero(res) + ' cada mes.' + (peso > 30 ? ' Pero el ' + pct(peso) + ' de lo que gana se iría en cuotas y tarjetas; lo recomendable es hasta el 30 %.' : '');
                if (tipo === 'compra' && r.meses_ahorro && r.plazo > 1) texto += ' Si en vez de eso ahorra lo que le queda, puede comprarlo sin deuda en ' + meses(r.meses_ahorro) + '.';
                if (deuda && r.veredicto === 'no' && r.cuota_max > 0) texto += ' La cuota que hoy puede pagar es de hasta ' + dinero(r.cuota_max) + '.';
            }
            const fila = (t, x, y) => '<tr><td>' + t + '</td><td class="mfin-num">' + x + '</td><td class="mfin-num fw-bold">' + y + '</td></tr>';
            const cuotas = s => s.indicadores.cuotas ? pct(s.indicadores.cuotas.valor) : '0.0 %';
            $('mfSimResultado').innerHTML = '<div class="card border-0 shadow-sm rounded-3">' + cabecera('<i class="bi bi-calculator me-2 text-primary"></i>Resultado') + '<div class="card-body p-3"><div class="d-flex align-items-center gap-3 mb-3">' + luz(color, { si: 'bi-check-lg', cuidado: 'bi-exclamation-lg', no: 'bi-x-lg' }[r.veredicto]) + '<div><div class="fw-bold fs-6">' + titulo + '</div><div class="small">' + texto + '</div></div></div>'
                + '<div class="mfin-scroll border rounded mb-3">' + TABLA + '<tr><th></th><th class="text-end">Hoy</th><th class="text-end">Si lo hace</th></tr></thead><tbody>' + fila('Le queda o le falta cada mes', dinero(a.resultado), dinero(res)) + fila('Acumulado en ' + meses(r.meses), dinero(a.acumulado), dinero(d.acumulado)) + fila('Se va en cuotas y tarjetas', cuotas(a), cuotas(d)) + '</tbody></table></div>'
                + (deuda ? '<p class="small mb-2">' + (r.plazo > 1 ? 'Pagaría <strong>' + r.plazo + ' cuotas de ' + dinero(r.cuota) + '</strong>' + (r.interes > 0 ? ', con ' + dinero(r.interes) + ' de interés.' : ', sin interés.') : 'Es un solo pago de <strong>' + dinero(r.cuota) + '</strong>.') + '</p>' : '')
                + (r.sin_gastos ? '<p class="small text-warning-emphasis mb-2"><i class="bi bi-exclamation-triangle me-1"></i>Todavía no ha anotado gastos, así que este resultado es demasiado optimista.</p>' : r.preliminar ? '<p class="small text-muted mb-2">Es preliminar: se calcula con lo que ha registrado hasta hoy.</p>' : '')
                + (deuda && C.perm.crear ? '<div class="d-flex gap-2 flex-wrap"><button type="button" class="btn btn-outline-secondary btn-sm" data-mf="sim-no">Solo era una consulta</button><button type="button" class="btn btn-primary btn-sm" data-mf="sim-si">' + (tipo === 'compra' ? 'Sí, la compré' : 'Sí, lo pedí') + '</button></div>' : '') + '</div></div>';
            // Lo que se consultó, por si cambia el formulario antes de confirmar.
            $('mfSimResultado').dataset.deuda = JSON.stringify({ tipo, nombre: $('mfSimNombre').value.trim(), saldo: $('mfSimMonto').value, plazo: r.plazo, tasa: $('mfSimTasa').value || 0, proximo_pago: mesSiguiente() });
        } catch (e) {
            if (n === turnoSim) falla(e);
        }
    }

    // ── Acciones ──
    const ACCIONES = {
        nuevo: b => abrirMov(b.dataset.tipo),
        'abrir-mov': b => { const r = filas[b.dataset.i]; r.origen ? verEnlazado(r) : r.tipo === 'pago' || parseFloat(r.monto) === 0 ? verPago(r) : ($('mfModalMov') && abrirMov(r.tipo, r)); },
        'eliminar-mov': async () => { if (await preguntar('¿Eliminar este registro?', 'Sus resultados se calcularán de nuevo.', 'Sí, eliminar')) guardar('eliminarMovimientoAjax', { id: campo('mfMovForm', 'id').value }, 'mfModalMov', 'Eliminado'); },
        'crear-categoria': async () => {
            if (ocupado) return;
            ocupado = true;
            try {
                const tipo = campo('mfMovForm', 'tipo').value;
                const j = await pedir('crearCategoriaAjax', { tipo, nombre: $('mfCatNombre').value, clase: $('mfCatClase').value });
                categorias = j.categorias;
                opcionesCategoria(tipo, j.id);
                $('mfCatNombre').value = '';
            } catch (e) { falla(e); } finally { ocupado = false; }
        },
        confirmar: b => abrirPago(S.pendientes[b.dataset.i]),
        pagar: b => {
            const d = S.deudas.find(x => x.id == b.dataset.id);
            abrirPago(S.pendientes.find(x => x.que === 'deuda' && x.id === d.id) || { que: 'deuda', id: d.id, nombre: d.nombre, monto: Math.min(d.cuota, d.saldo), periodo: P, fecha: C.hoy });
        },
        omitir: () => guardar('confirmarFijoAjax', { id: pagoDe.id, periodo: pagoDe.periodo, omitir: 1 }, 'mfModalPago', 'Anotado'),
        'abrir-fijo': b => {
            const x = fijos[b.dataset.i];
            campo('mfFijoForm', 'id').value = x.id;
            $('mfFijoTitulo').textContent = x.categoria;
            $('mfFijoMonto').value = x.monto;
            $('mfFijoDia').value = x.dia;
            $('mfFijoDesc').value = x.descripcion || '';
            modal('mfModalFijo').show();
        },
        'terminar-fijo': async () => { if (await preguntar('¿Ya no se repite?', 'Lo que ya registró se conserva.', 'Sí, dejar de repetir')) guardar('terminarFijoAjax', { id: campo('mfFijoForm', 'id').value }, 'mfModalFijo', 'Ya no se repetirá'); },
        'nueva-deuda': () => abrirDeuda(),
        'editar-deuda': b => $('mfModalDeuda') && abrirDeuda(S.deudas.find(x => x.id == b.dataset.id)),
        'eliminar-deuda': async () => { if (await preguntar('¿Eliminar esta deuda?', 'Los pagos que ya registró se conservan. Si la terminó de pagar, no hace falta eliminarla.', 'Sí, eliminar')) guardar('eliminarDeudaAjax', { id: campo('mfDeudaForm', 'id').value }, 'mfModalDeuda', 'Deuda eliminada'); },
        reserva: async () => {
            const r = await Swal.fire({ title: '¿Cuánto tiene ahorrado?', input: 'number', inputValue: S.reserva === null ? '' : S.reserva, inputAttributes: { min: 0, step: '0.01', inputmode: 'decimal' }, text: 'Solo el dinero que podría usar en una emergencia.', showCancelButton: true, confirmButtonText: 'Guardar', cancelButtonText: 'Cancelar' });
            if (r.isConfirmed) guardar('guardarReservaAjax', { reserva: r.value }, null, 'Guardado');
        },
        'hacer-fijo': b => guardar('hacerFijoAjax', { id: b.dataset.id }, null, 'Se repetirá cada mes'),
        alcance: b => { alcance = Number(b.dataset.n); pintarProximos(); },
        'probar-ingreso': b => { bootstrap.Tab.getOrCreateInstance($('mfTab-simulador')).show(); $('mfSimTipo').value = 'mas_ingreso'; ajustarSim(); $('mfSimMonto').value = b.dataset.monto; simular(); },
        'ver-empresas': () => { verTodas = true; pintarEnlaces(true); },
        docs: b => {
            const e = E.empresas[b.dataset.i];
            docsDe = { tipo: b.dataset.tipo, id_empresa: e.id_empresa };
            $('mfDocsTitulo').textContent = (docsDe.tipo === 'ventas' ? 'Ventas de ' : 'Compras de ') + e.empresa;
            $('mfDocsBuscar').value = '';
            $('mfDocsFilas').innerHTML = '';
            modal('mfModalDocs').show();
            listarDocs();
        },
        'rol-codigo': async b => {
            const id = b.dataset.id;
            if (!await enlazar('rolCodigoAjax', { id_empleado: id }, 'Código enviado')) return;
            const r = await Swal.fire({ title: 'Escriba el código', text: 'Lo enviamos al correo de su ficha de empleado. Vence en 10 minutos.', input: 'text', inputAttributes: { inputmode: 'numeric', maxlength: 10, autocomplete: 'one-time-code' }, showCancelButton: true, confirmButtonText: 'Verificar', cancelButtonText: 'Cancelar', allowOutsideClick: false, showLoaderOnConfirm: true,
                preConfirm: async codigo => { try { await pedir('rolVerificarAjax', { id_empleado: id, codigo }); return true; } catch (e) { Swal.showValidationMessage(esc(e.message)); return false; } } });
            if (r.isConfirmed) { listo('Rol enlazado'); enlacesListos = false; cargarEnlaces(); cargarSituacion(); listar(1); }
        },
        'rol-solicitar': async b => { if (await preguntar('¿Pedir aprobación a la empresa?', 'Quien administra los empleados verá su nombre, cédula y correo. No verá sus finanzas.', 'Sí, pedir')) enlazar('rolSolicitarAjax', { id_empleado: b.dataset.id }, 'Solicitud enviada'); },
        'rol-quitar': async b => { if (await preguntar('¿Quitar el enlace con su rol?', 'Sus pagos dejarán de aparecer aquí. Para volver a enlazarlo hará falta otro código.', 'Sí, quitar')) enlazar('rolQuitarAjax', { id_empleado: b.dataset.id }, 'Enlace quitado'); },
        'sim-no': limpiarSim,
        'sim-si': () => abrirDeuda(JSON.parse($('mfSimResultado').dataset.deuda)),
        pagina: b => { const p = pagina + Number(b.dataset.paso); if (p >= 1 && p <= ultima) listar(p); }
    };

    const raiz = $('modulo-mis-finanzas');
    raiz.addEventListener('click', ev => {
        const b = ev.target.closest('[data-mf]');
        if (b && !b.disabled) ACCIONES[b.dataset.mf]?.(b);
    });
    raiz.addEventListener('keydown', ev => {
        if ((ev.key === 'Enter' || ev.key === ' ') && ev.target.matches('tr[data-mf]')) { ev.preventDefault(); ACCIONES[ev.target.dataset.mf](ev.target); }
    });
    raiz.addEventListener('submit', ev => {
        ev.preventDefault();
        const f = ev.target, d = new FormData(f);
        d.append('token_guardado', token);
        if (f.id === 'mfSimForm') return simular();
        if (f.id === 'mfMovForm') return guardar('guardarMovimientoAjax', d, 'mfModalMov', 'Guardado');
        if (f.id === 'mfDeudaForm') return guardar('guardarDeudaAjax', d, 'mfModalDeuda', 'Deuda guardada').then(ok => { if (ok) limpiarSim(); });
        if (f.id === 'mfFijoForm') return guardar('guardarFijoAjax', d, 'mfModalFijo', 'Guardado');
        if (f.id === 'mfPagoForm') return guardar(pagoDe.que === 'deuda' ? 'pagarDeudaAjax' : 'confirmarFijoAjax', d, 'mfModalPago', 'Guardado');
    });
    raiz.addEventListener('change', async ev => {
        if (ev.target.id === 'mfExtra') {
            try { S.plan = (await pedir('planAjax', { extra: ev.target.value || 0 })).plan; $('mfPlan').innerHTML = pintarPlan(S.plan); } catch (e) { falla(e); }
        }
        const x = ev.target.dataset;
        if (x.enl) {
            const caja = ev.target.closest('[data-tipo]'), e = E.empresas[caja.dataset.i], a = e[caja.dataset.tipo], v = c => caja.querySelector('[data-enl="' + c + '"]')?.value;
            enlazar('guardarEnlaceAjax', { id_empresa: e.id_empresa, tipo: caja.dataset.tipo, modo: v('modo'), alcance: v('alcance') || a.alcance, desde: v('desde') || a.desde }, 'Guardado');
        }
        if (x.rolDesde) enlazar('rolDesdeAjax', { id_empleado: x.rolDesde, desde: ev.target.value }, 'Guardado');
        if (x.doc) {
            const d = docs[x.i];
            const ok = await guardar('marcarDocumentoAjax', { documento: d.documento, id_documento: d.id, id_empresa: docsDe.id_empresa, [x.doc]: x.doc === 'incluido' ? (ev.target.checked ? 1 : 0) : ev.target.value }, null, 'Guardado');
            if (!ok) listarDocs();
        }
        if (ev.target.id === 'mfMovCat') $('mfCatNueva').classList.toggle('d-none', ev.target.value !== 'nueva');
        if (ev.target.id === 'mfDeudaTipo') ajustarDeuda();
        if (ev.target.id === 'mfSimTipo') ajustarSim();
    });
    let espera;
    raiz.addEventListener('input', ev => { if (ev.target.id === 'mfEmpBuscar') { buscaEmpresa = ev.target.value; pintarEnlaces(true); } });
    $('mfDocsBuscar')?.addEventListener('input', () => { clearTimeout(espera); espera = setTimeout(listarDocs, 350); });

    document.addEventListener('DOMContentLoaded', () => {
        if (window.FiltrosModal) new FiltrosModal({
            estable: true, secciones: 'catalogo', fijables: C.fijables, containerId: 'fmBuscadorMF', hiddenInputId: 'mfBuscar', placeholder: 'Buscar en todas las columnas...',
            titulo: 'Filtros de movimientos', inputWidth: 320, extraId: 'fmExtraMF', fields: C.filtros, loadingTarget: '#mfFilas', onApply: () => listar(1)
        }).init();
        window.CMG_initSort?.('mis-finanzas', (c, d, s) => { orden = s; listar(1); }, { sorts: orden, multi: true });
        // La pestaña se recuerda mientras dure la sesión del navegador (p. ej. al cambiar columnas, que recarga).
        document.querySelectorAll('#mfTabs [data-mf-tab]').forEach(b => b.addEventListener('shown.bs.tab', () => {
            sessionStorage.setItem('mf_tab', b.dataset.mfTab);
            if (b.dataset.mfTab === 'proximos') cargarIdeas();
            if (b.dataset.mfTab === 'enlaces') cargarEnlaces();
        }));
        const t = document.querySelector('#mfTabs [data-mf-tab="' + (sessionStorage.getItem('mf_tab') || '').replace(/[^a-z]/g, '') + '"]');
        if (t) bootstrap.Tab.getOrCreateInstance(t).show();
        ajustarSim();
        cargarSituacion();
        listar(1);
    });
})();
