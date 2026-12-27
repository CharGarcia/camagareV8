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
    const preguntar = (title, text, si) => Swal.fire({ icon: 'question', title, text, showCancelButton: true, confirmButtonText: si, cancelButtonText: 'Cancelar', target: abierto() }).then(r => r.isConfirmed);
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
            pintarSituacion();
            pintarDeudas();
        } catch (e) {
            if (n === turno && !S) $('mfPane-situacion').innerHTML = '<div class="alert alert-warning">' + esc(e.message) + '</div>';
        }
    }

    const tarjeta = (titulo, cuerpo, extra) => '<div class="card border-0 shadow-sm rounded-3 mb-3"><div class="card-header bg-white py-2 px-3 d-flex justify-content-between align-items-center gap-2"><span class="fw-bold small">'
        + titulo + '</span>' + (extra || '') + '</div><div class="card-body p-3">' + cuerpo + '</div></div>';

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
            return '<div class="d-flex align-items-center gap-3"><div class="mfin-luz bg-secondary"><i class="bi bi-hourglass-split"></i></div><div><div class="fw-bold">'
                + (s.falta === 'ingreso' ? 'Anote su ingreso para saber cómo está' : 'Anote sus gastos para saber cómo está')
                + '</div><div class="small text-muted">' + (s.falta === 'ingreso' ? 'Ya tenemos sus salidas; falta saber cuánto gana.' : 'Ya tenemos su ingreso; falta saber en qué lo usa.') + '</div></div></div>';
        }
        const nombre = { verde: 'Va bien', amarillo: 'Cuidado', rojo: 'En riesgo' }[s.estado];
        const icono = { verde: 'bi-check-lg', amarillo: 'bi-exclamation-lg', rojo: 'bi-x-lg' }[s.estado];
        const ind = [['resultado', 'Le queda de lo que gana', v => pct(v)], ['cuotas', 'Se va en cuotas y tarjetas', v => pct(v)], ['reserva', 'Ahorros para emergencias', v => num(v, 1) + ' meses']]
            .filter(x => s.indicadores[x[0]])
            .map(x => '<div class="col-sm-4"><div class="border-start border-3 border-' + COLOR[s.indicadores[x[0]].estado] + ' ps-2"><div class="small text-muted">' + x[1] + '</div><div class="fw-bold">' + x[2](s.indicadores[x[0]].valor) + '</div></div></div>').join('');
        return '<div class="d-flex align-items-center gap-3 mb-3"><div class="mfin-luz bg-' + COLOR[s.estado] + '"><i class="bi ' + icono + '"></i></div><div><div class="fw-bold fs-5">' + nombre
            + (S.preliminar ? ' <span class="badge bg-secondary bg-opacity-10 text-secondary border fw-normal" style="font-size:.7rem;">Preliminar: ' + S.dias + (S.dias === 1 ? ' día registrado' : ' días registrados') + '</span>' : '')
            + '</div><div>' + esc(textoMotivo(s)) + '</div></div></div><div class="row g-2">' + ind + '</div>';
    }

    function pintarMes() {
        const m = S.mes, max = S.gastos.length ? S.gastos[0].monto : 0;
        const cifra = (t, v, c, nota) => '<div class="col-4"><div class="small text-muted">' + t + '</div><div class="mfin-cifra text-' + c + '">' + dinero(v) + '</div><div class="small text-muted">' + (nota || '') + '</div></div>';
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
                + (C.perm.crear ? '<button type="button" class="btn btn-outline-primary btn-sm py-0" data-mf="confirmar" data-i="' + i + '">' + (entra ? 'Ya lo recibí' : 'Ya lo pagué') + '</button>' : '') + '</div></div>';
        }).join('');
    }

    function pintarSugeridos() {
        const g = S.sugerencia;
        if (!g.meta) return '';
        const intro = g.falta > 0
            ? 'Aun bajando lo que se puede, le faltarían <strong>' + dinero(g.falta) + '</strong> al mes. Necesita más ingresos o negociar sus cuotas.'
            : (g.meta === 'equilibrio' ? 'Con estos valores dejaría de gastar más de lo que gana.' : 'Con estos valores ahorraría el 10 % de lo que gana.');
        const f = g.lineas.map(l => '<tr><td>' + esc(l.nombre) + '</td><td class="mfin-num">' + dinero(l.hoy) + '</td><td class="mfin-num ' + (l.sugerido < l.hoy ? 'fw-bold text-primary' : 'text-muted') + '">' + dinero(l.sugerido) + '</td></tr>').join('');
        return tarjeta('<i class="bi bi-lightbulb me-1 text-warning"></i>Valores sugeridos por mes', '<p class="small mb-2">' + intro + (S.preliminar ? ' <span class="text-muted">Es preliminar: mejora cuando complete un mes.</span>' : '')
            + '</p><table class="table table-sm small mb-0"><thead><tr><th>Gasto</th><th class="text-end">Hoy</th><th class="text-end">Sugerido</th></tr></thead><tbody>' + f
            + '</tbody><tfoot><tr class="fw-bold"><td>Total</td><td class="mfin-num">' + dinero(S.tipico.salidas) + '</td><td class="mfin-num">' + dinero(g.total) + '</td></tr></tfoot></table>');
    }

    function pintarAvisos() {
        return S.avisos.map(a => '<div class="alert alert-warning py-2 px-3 small mb-2"><i class="bi bi-exclamation-triangle me-1"></i>' + (a.tipo === 'cuota_corta'
            ? 'Con ' + dinero(a.cuota) + ' al mes nunca terminará de pagar <strong>' + esc(a.nombre) + '</strong>: el interés es mayor que la cuota.'
            : 'Este mes lleva ' + dinero(a.monto) + ' en <strong>' + esc(a.nombre) + '</strong>, ' + a.pct + ' % más que lo normal (' + dinero(a.normal) + ').') + '</div>').join('');
    }

    function pintarSituacion() {
        const caja = $('mfPane-situacion');
        if (S.vacio) {
            caja.innerHTML = '<div class="card border-0 shadow-sm rounded-3"><div class="card-body text-center py-5"><i class="bi bi-wallet2 fs-1 text-success"></i><h6 class="fw-bold mt-3">Empiece hoy, sin configurar nada</h6>'
                + '<p class="text-muted mb-3">Anote lo que recibe y lo que gasta. Con cada registro, el sistema recalcula cómo está y qué puede mejorar.</p>'
                + (C.perm.crear ? '<button type="button" class="btn btn-success btn-sm px-3 me-2" data-mf="nuevo" data-tipo="ingreso"><i class="bi bi-plus-lg me-1"></i>Ingreso</button><button type="button" class="btn btn-danger btn-sm px-3" data-mf="nuevo" data-tipo="gasto"><i class="bi bi-dash-lg me-1"></i>Gasto</button>' : '')
                + '<p class="small text-muted mt-3 mb-0"><i class="bi bi-lock-fill me-1"></i>Solo usted ve esta información.</p></div></div>';
            return;
        }
        const reserva = '<div class="d-flex justify-content-between align-items-center gap-2"><div class="small">' + (S.reserva === null
            ? 'Díganos cuánto tiene guardado y lo tomaremos en cuenta.' : 'Tiene <strong>' + dinero(S.reserva) + '</strong> para emergencias.') + '</div>'
            + (C.perm.crear ? '<button type="button" class="btn btn-outline-secondary btn-sm py-0" data-mf="reserva">' + (S.reserva === null ? 'Anotar' : 'Cambiar') + '</button>' : '') + '</div>';
        const hist = S.historia.length > 1 ? tarjeta('<i class="bi bi-calendar3 me-1 text-primary"></i>Cómo le ha ido', '<table class="table table-sm small mb-0"><thead><tr><th>Mes</th><th class="text-end">Entró</th><th class="text-end">Salió</th><th class="text-end">Resultado</th></tr></thead><tbody>'
            + S.historia.slice().reverse().map(h => '<tr><td>' + mesTxt(h.periodo) + (h.periodo === P ? ' <span class="text-muted">(en curso)</span>' : '') + '</td><td class="mfin-num">' + dinero(h.ingresos) + '</td><td class="mfin-num">' + dinero(h.salidas)
                + '</td><td class="mfin-num fw-bold text-' + (h.resultado < 0 ? 'danger' : 'success') + '">' + dinero(h.resultado) + '</td></tr>').join('') + '</tbody></table>') : '';
        caja.innerHTML = pintarAvisos() + '<div class="row g-3"><div class="col-lg-7">' + tarjeta('Cómo está hoy', pintarSemaforo()) + tarjeta('Su mes: ' + mesTxt(S.mes.periodo), pintarMes()) + hist + '</div><div class="col-lg-5">'
            + (S.pendientes.length ? tarjeta('<i class="bi bi-bell me-1 text-primary"></i>Por confirmar', pintarPendientes()) : '') + pintarSugeridos() + tarjeta('<i class="bi bi-piggy-bank me-1 text-success"></i>Ahorros', reserva) + '</div></div>';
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
            + '<div class="mfin-scroll"><table class="table table-sm small mb-2"><thead><tr><th></th>' + col.map(c => '<th class="text-end">' + c[1] + '</th>').join('') + '</tr></thead><tbody>'
            + '<tr><td>Termina en</td>' + celda('meses', x => x.meses === null ? 'Nunca' : meses(x.meses)) + '</tr><tr><td>Interés total</td>' + celda('interes', x => x.interes === null ? '—' : dinero(x.interes)) + '</tr>'
            + (una ? '' : '<tr><td>Primera que termina</td>' + celda('primera', x => x.primera ? esc(x.primera.nombre) + ' (mes ' + x.primera.mes + ')' : '—') + '</tr>') + '</tbody></table></div>'
            + (msg ? '<p class="small mb-1">' + msg + '</p>' : '') + '<p class="small text-muted mb-0">Es una estimación: supone que las tasas no cambian y que no compra más con las tarjetas.</p>';
    }

    function pintarDeudas() {
        const vivas = S.deudas.filter(d => d.saldo > 0), nueva = C.perm.crear ? '<button type="button" class="btn btn-primary btn-sm py-0" data-mf="nueva-deuda"><i class="bi bi-plus-lg me-1"></i>Agregar</button>' : '';
        const f = S.deudas.map(d => '<tr class="mfin-fila" role="button" tabindex="0" data-mf="editar-deuda" data-id="' + d.id + '"><td><div class="fw-medium">' + esc(d.nombre) + '</div><div class="text-muted">' + esc(C.tiposDeuda[d.tipo]) + '</div></td><td class="mfin-num fw-bold">' + dinero(d.saldo) + '</td><td class="mfin-num">'
            + dinero(d.cuota) + '</td><td class="mfin-num">' + (d.tasa === null ? '<span class="text-warning">Falta</span>' : num(d.tasa, 2) + ' %') + '</td><td class="text-nowrap">' + (d.saldo <= 0 ? '<span class="text-success">Sin deuda</span>' : d.meses === null ? '<span class="text-danger">Nunca, con esa cuota</span>' : mesTxt(d.termina))
            + '</td><td class="text-end">' + (d.saldo > 0 && C.perm.crear ? '<button type="button" class="btn btn-outline-primary btn-sm py-0" data-mf="pagar" data-id="' + d.id + '">Pagar</button>' : '') + '</td></tr>').join('');
        $('mfPane-deudas').innerHTML = '<div class="row g-3"><div class="col-lg-7">' + tarjeta('Préstamos, tarjetas y compras a cuotas', S.deudas.length
            ? '<div class="mfin-scroll"><table class="table table-sm table-hover small mb-0 align-middle"><thead><tr><th>Deuda</th><th class="text-end">Debe</th><th class="text-end">Paga al mes</th><th class="text-end">Interés anual</th><th>Termina</th><th></th></tr></thead><tbody>' + f + '</tbody>'
                + (vivas.length > 1 ? '<tfoot><tr class="fw-bold"><td>Total</td><td class="mfin-num">' + dinero(S.plan.total) + '</td><td class="mfin-num">' + dinero(vivas.reduce((a, d) => a + d.cuota, 0)) + '</td><td colspan="3"></td></tr></tfoot>' : '') + '</table></div>'
            : '<p class="text-muted text-center py-3 mb-0">No ha anotado deudas. Si tiene un préstamo o una tarjeta, agréguelo para saber cuándo termina y cuál pagar primero.</p>', nueva) + '</div><div class="col-lg-5">'
            + (S.etapa ? tarjeta('<i class="bi bi-signpost me-1 text-primary"></i>Su siguiente paso', '<div class="fw-bold mb-1">' + ETAPAS[S.etapa][0] + '</div><div class="small">' + ETAPAS[S.etapa][1] + '</div>') : '')
            + (vivas.length ? tarjeta('<i class="bi bi-trophy me-1 text-warning"></i>Cómo terminar antes', '<div id="mfPlan">' + pintarPlan(S.plan) + '</div>') : '') + '</div></div>';
    }

    // ── Movimientos ──
    const filtros = () => ({ b: $('mfBuscar').value.trim(), mes: $('mfMes').value, tipo: $('mfTipo').value, orden: window.CMG_ordenParam ? window.CMG_ordenParam(orden) : '' });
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
            const color = { ingreso: 'success', gasto: 'danger', pago: 'primary' };
            $('mfFilas').innerHTML = filas.map((r, i) => {
                const omitido = parseFloat(r.monto) === 0;
                return '<tr class="mfin-fila' + (omitido ? ' text-muted' : '') + '" role="button" tabindex="0" data-mf="abrir-mov" data-i="' + i + '"><td class="ps-3 text-nowrap" data-col="fecha">' + fecha(r.fecha) + '</td><td data-col="tipo"><span class="badge bg-' + color[r.tipo] + ' bg-opacity-10 text-' + color[r.tipo] + ' border border-' + color[r.tipo] + ' border-opacity-25">' + esc(C.tipos[r.tipo]) + '</span></td><td data-col="categoria">'
                    + esc(r.categoria) + (r.id_fijo ? ' <i class="bi bi-arrow-repeat text-muted" title="Se repite cada mes"></i>' : '') + '</td><td data-col="descripcion" class="text-truncate" style="max-width:260px;">' + esc(omitido ? 'Este mes no' : r.descripcion) + '</td><td data-col="tarjeta">' + esc(r.tarjeta) + '</td><td class="mfin-num pe-3 fw-medium text-' + (r.tipo === 'ingreso' ? 'success' : 'body') + '" data-col="monto">' + (r.tipo === 'ingreso' ? '' : '-') + dinero(parseFloat(r.monto)) + '</td></tr>';
            }).join('') || '<tr><td colspan="6" class="text-center text-muted py-5"><i class="bi bi-inbox fs-3 d-block mb-2"></i>No hay movimientos.</td></tr>';
            const desde = j.total ? (p - 1) * j.perPage + 1 : 0;
            $('mfInfo').textContent = desde + '-' + Math.min(p * j.perPage, j.total) + '/' + j.total;
            const b = document.querySelectorAll('#paginationContainer [data-paso]');
            b[0].disabled = p <= 1;
            b[1].disabled = p >= ultima;
            $('mfTotales').innerHTML = '<span>Ingresos: <strong class="text-success">' + dinero(j.ingresos) + '</strong></span><span>Gastos: <strong class="text-danger">' + dinero(j.gastos) + '</strong></span><span>Pagos de deudas: <strong class="text-primary">' + dinero(j.pagos) + '</strong></span>';
            const sel = $('mfMes'), v = sel.value;
            sel.innerHTML = '<option value="">Todos los meses</option>' + j.meses.map(m => '<option value="' + m + '">' + mesTxt(m) + '</option>').join('');
            sel.value = j.meses.includes(v) ? v : '';
            if (v && !sel.value) return listar(1);
            const q = new URLSearchParams(f).toString();
            $('mfPdf').href = C.url + '/export-pdf?' + q;
            $('mfExcel').href = C.url + '/export-excel?' + q;
            $('mfFijosCard').classList.toggle('d-none', !fijos.length);
            $('mfFijos').innerHTML = fijos.map((x, i) => '<tr' + (C.perm.actualizar ? ' class="mfin-fila" role="button" tabindex="0" data-mf="abrir-fijo" data-i="' + i + '"' : '') + '><td class="ps-3"><i class="bi ' + esc(x.icono) + ' me-1 text-muted"></i>' + esc(x.descripcion || x.categoria) + (x.tarjeta ? ' <span class="text-muted">· ' + esc(x.tarjeta) + '</span>' : '')
                + '</td><td class="text-muted">Día ' + x.dia + '</td><td class="mfin-num pe-3 fw-medium text-' + (x.tipo === 'ingreso' ? 'success' : 'body') + '">' + (x.tipo === 'ingreso' ? '' : '-') + dinero(parseFloat(x.monto)) + '</td></tr>').join('');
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
        $('mfSimResultado').innerHTML = '<div class="text-center text-muted py-5"><i class="bi bi-question-circle fs-1 d-block mb-2"></i>Escriba el valor y vea qué pasaría con sus finanzas.</div>';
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
            $('mfSimResultado').innerHTML = '<div class="card border-0 shadow-sm rounded-3"><div class="card-body"><div class="d-flex align-items-center gap-3 mb-3"><div class="mfin-luz bg-' + color + '"><i class="bi ' + { si: 'bi-check-lg', cuidado: 'bi-exclamation-lg', no: 'bi-x-lg' }[r.veredicto] + '"></i></div><div><div class="fw-bold fs-5">' + titulo + '</div><div>' + texto + '</div></div></div>'
                + '<table class="table table-sm small"><thead><tr><th></th><th class="text-end">Hoy</th><th class="text-end">Si lo hace</th></tr></thead><tbody>' + fila('Le queda o le falta cada mes', dinero(a.resultado), dinero(res)) + fila('Acumulado en ' + meses(r.meses), dinero(a.acumulado), dinero(d.acumulado)) + fila('Se va en cuotas y tarjetas', cuotas(a), cuotas(d)) + '</tbody></table>'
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
        'abrir-mov': b => { const r = filas[b.dataset.i]; r.tipo === 'pago' || parseFloat(r.monto) === 0 ? verPago(r) : ($('mfModalMov') && abrirMov(r.tipo, r)); },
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
        if (ev.target.id === 'mfMovCat') $('mfCatNueva').classList.toggle('d-none', ev.target.value !== 'nueva');
        if (ev.target.id === 'mfDeudaTipo') ajustarDeuda();
        if (ev.target.id === 'mfSimTipo') ajustarSim();
        if (ev.target.id === 'mfMes' || ev.target.id === 'mfTipo') listar(1);
    });
    let espera;
    $('mfBuscar').addEventListener('input', () => { clearTimeout(espera); espera = setTimeout(() => listar(1), 350); });

    document.addEventListener('DOMContentLoaded', () => {
        window.CMG_initSort?.('mis-finanzas', (c, d, s) => { orden = s; listar(1); }, { sorts: orden, multi: true });
        // La pestaña se recuerda mientras dure la sesión del navegador (p. ej. al cambiar columnas, que recarga).
        document.querySelectorAll('#mfTabs [data-mf-tab]').forEach(b => b.addEventListener('shown.bs.tab', () => sessionStorage.setItem('mf_tab', b.dataset.mfTab)));
        const t = document.querySelector('#mfTabs [data-mf-tab="' + (sessionStorage.getItem('mf_tab') || '').replace(/[^a-z]/g, '') + '"]');
        if (t) bootstrap.Tab.getOrCreateInstance(t).show();
        ajustarSim();
        cargarSituacion();
        listar(1);
    });
})();
