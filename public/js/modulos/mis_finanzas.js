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
    const abierto = () => document.querySelector('#mfModalCat.show') || document.querySelector('.modal.show') || document.body;
    const falla = e => Swal.fire({ icon: 'warning', title: 'Revise', text: e.message, target: abierto() });
    const listo = t => Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: t, timer: 2000, showConfirmButton: false });
    const preguntar = (title, text, si) => Swal.fire({ icon: /^Sí, (eliminar|quitar)/.test(si) ? 'warning' : 'question', title, text, showCancelButton: true, confirmButtonText: si, confirmButtonColor: /^Sí, (eliminar|quitar)/.test(si) ? '#dc3545' : '#0d6efd', cancelButtonText: 'Cancelar', target: abierto() }).then(r => r.isConfirmed);
    const modal = id => bootstrap.Modal.getOrCreateInstance($(id));

    /** Guarda, cierra el modal, recalcula y devuelve la respuesta. Si falla, el formulario queda como estaba para reintentar. */
    async function guardar(accion, datos, idModal, ok) {
        if (ocupado) return false;
        ocupado = true;
        const botones = idModal ? $(idModal).querySelectorAll('.modal-footer button') : [];
        botones.forEach(b => { b.disabled = true; });
        try {
            const j = await pedir(accion, datos);
            if (idModal) modal(idModal).hide();
            listo(ok);
            document.dispatchEvent(new Event('cmg:contadores'));   // aviso de la barra superior
            await Promise.all([cargarSituacion(), listar(pagina)]);
            return j;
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
            if (['unir', 'cuanto'].includes($('mfSimTipo').value)) simDeudas();
            if ($('mfSimTipo').value === 'cobro') notaDeben();
            pintarIndicadores();
            pintarSituacion();
            pintarDeudas();
            pintarRecordatorios();
            pintarProximos();
            mesFilas = null;
            if ($('mfPane-mes').classList.contains('active')) cargarMes();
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

    /** Sus cuentas para gastar, o null si no ha dicho cuánto tiene. */
    const conSaldo = () => S.cuentas && S.cuentas.disponible !== null ? S.cuentas : null;
    /** Indicadores de la tarjeta fija. */
    function pintarIndicadores() {
        const m = S.mes, s = S.semaforo.estado, falta = m.resultado < 0;
        const poner = (k, v) => { $('mfKpi-' + k).textContent = v; };
        const color = (k, c, i) => { $('mfKpiIco-' + k).className = 'bi ' + i + ' bg-' + c + ' bg-opacity-10 text-' + c; };
        poner('estado', s ? ESTADO[s] : 'Faltan datos');
        color('estado', s ? COLOR[s] : 'secondary', 'bi-speedometer2');
        poner('entra', dinero(m.ingresos));
        poner('sale', dinero(m.salidas));
        const k = conSaldo();
        poner('queda', k ? dinero(k.corto ? k.corto.falta : k.libre) : m.ingresos > 0 ? dinero(Math.abs(m.resultado)) : '—');
        $('mfKpiLbl-queda').textContent = (k ? k.corto : falta && m.ingresos > 0) ? 'Le falta' : 'Puede gastar';
        color('queda', (k ? k.corto : falta && m.ingresos > 0) ? 'danger' : 'primary', 'bi-wallet2');
        poner('debe', dinero(S.plan.total));
        poner('ahorros', k ? dinero(k.disponible) : S.reserva === null ? '—' : dinero(S.reserva));
        $('mfKpiLbl-ahorros').textContent = k ? 'Tiene hoy' : 'Ahorros';
    }

    function textoMotivo(s) {
        const t = S.tipico, r = t.resultado, i = s.indicadores;
        if (s.estado === 'verde') return 'Le quedan ' + dinero(r) + ' al mes' + (t.seguro ? ' solo con lo fijo' : '') + ' y sus cuotas están en un nivel sano.';
        const o = t.otros, m = { resultado: r < 0 && t.seguro
                ? 'Sus ingresos fijos no cubren sus gastos: le faltan ' + dinero(-r) + ' cada mes.' + (o < 0.01 ? '' : ' Suele recibir ' + dinero(o) + ' más de otros ingresos, pero no son seguros.')
                : r < 0
                ? 'Gasta ' + dinero(-r) + ' más de lo que gana cada mes. En un año le faltarían ' + dinero(-r * 12) + '.'
                : 'Le quedan ' + dinero(r) + ' al mes. Lo recomendable es que le quede al menos el 10 % de lo que gana.' };
        m.cuotas = 'Las cuotas y tarjetas se llevan el ' + pct(i.cuotas.valor) + ' de lo que gana. Lo recomendable es hasta el 30 %.';
        m.reserva = i.reserva ? 'Sus ahorros alcanzan para ' + num(i.reserva.valor, 1) + ' meses de gastos. Lo recomendable son 3.' : '';
        return m[s.motivo] || '';
    }

    // ── Gráficos de «Cómo está hoy» (HTML puro: no cargan ninguna librería) ──
    /** Tipos que se pueden elegir; el primero es el de siempre. La elección queda en este navegador. */
    const TIPOS_GRAF = {
        medidores: { barra: 'Barras', reloj: 'Velocímetros' },
        reparto: { barra: 'Una barra', dona: 'Dona', barras: 'Barras separadas' },
        meses: { columnas: 'Columnas', lineas: 'Líneas', resultado: 'Solo lo que quedó' }
    };
    const tipoGraf = k => {
        let v = null;
        try { v = localStorage.getItem('mf_graf_' + k); } catch (e) { /* navegador sin almacenamiento */ }
        return Object.hasOwn(TIPOS_GRAF[k], v) ? v : Object.keys(TIPOS_GRAF[k])[0];
    };
    const subtitulo = (t, k) => '<div class="d-flex justify-content-between align-items-center gap-2 border-top pt-2 mt-3 mb-2"><span class="small fw-bold">' + t + '</span><select class="form-select form-select-sm mfin-tipo" data-mf-graf="' + k + '" aria-label="Tipo de gráfico: ' + t + '">'
        + Object.entries(TIPOS_GRAF[k]).map(([v, n]) => '<option value="' + v + '"' + (v === tipoGraf(k) ? ' selected' : '') + '>' + n + '</option>').join('') + '</select></div>';
    /** Los tramos son los mismos límites del semáforo del servidor. */
    const MEDIDORES = [
        { k: 'resultado', t: 'Le queda de lo que gana', v: v => pct(v), min: -10, tramos: [[0, 'danger'], [10, 'warning'], [30, 'success']], ideal: '10 % o más' },
        { k: 'cuotas', t: 'Se va en cuotas y tarjetas', v: v => pct(v), min: 0, tramos: [[30, 'success'], [40, 'warning'], [60, 'danger']], ideal: 'hasta 30 %' },
        { k: 'reserva', t: 'Ahorros para emergencias', v: v => num(v, 1) + ' meses', min: 0, tramos: [[1, 'danger'], [3, 'warning'], [6, 'success']], ideal: '3 meses o más' }
    ];
    function medidor(m, x) {
        const max = m.tramos[2][0], pos = Math.min(100, Math.max(0, (x.valor - m.min) / (max - m.min) * 100));
        let desde = m.min;
        if (tipoGraf('medidores') === 'reloj') {
            const pt = (p, r) => (50 - r * Math.cos(Math.PI * p)).toFixed(2) + ' ' + (50 - r * Math.sin(Math.PI * p)).toFixed(2);
            const arcos = m.tramos.map(z => {
                const a = (desde - m.min) / (max - m.min), b = (z[0] - m.min) / (max - m.min);
                desde = z[0];
                return '<path d="M' + pt(a + (a > 0 ? 0.008 : 0), 42) + ' A42 42 0 0 1 ' + pt(b - (b < 1 ? 0.008 : 0), 42) + '" fill="none" stroke="var(--bs-' + z[1] + ')" stroke-width="9"/>';
            }).join('');
            return '<div class="col-sm-4 text-center"><div class="small text-muted">' + m.t + '</div><svg viewBox="0 0 100 56" style="width:100%;max-width:150px;" aria-hidden="true">' + arcos + '<path d="M50 50 L' + pt(pos / 100, 33) + '" stroke="#212529" stroke-width="2.5" stroke-linecap="round"/><circle cx="50" cy="50" r="4" fill="#212529"/></svg>'
                + '<div class="fw-bold">' + m.v(x.valor) + ' <span class="small fw-normal text-muted">· ' + ESTADO[x.estado] + '</span></div><div class="small text-muted">Ideal: ' + m.ideal + '</div></div>';
        }
        const zonas = m.tramos.map(z => { const a = z[0] - desde; desde = z[0]; return '<span class="bg-' + z[1] + '" style="flex:' + a + ' 1 0;"></span>'; }).join('');
        return '<div class="col-sm-4"><div class="small text-muted">' + m.t + '</div><div class="fw-bold">' + m.v(x.valor) + ' <span class="small fw-normal text-muted">· ' + ESTADO[x.estado] + '</span></div>'
            + '<div class="mfin-medidor" aria-hidden="true">' + zonas + '<i style="left:' + pos.toFixed(1) + '%"></i></div><div class="small text-muted">Ideal: ' + m.ideal + '</div></div>';
    }

    /** En qué se reparte un mes normal. Si gasta de más, la línea marca hasta dónde llega lo que gana. */
    function graficoReparto() {
        const t = S.tipico, base = Math.max(t.ingreso, t.salidas), mal = t.salidas > t.ingreso;
        if (!(t.ingreso > 0)) return '';
        const partes = [['Gastos', t.salidas - t.cuotas, '#0d6efd'], ['Cuotas y tarjetas', t.cuotas, '#fd7e14'], ['Le queda', t.ingreso - t.salidas, '#198754']].filter(p => p[1] > 0.004);
        const de = v => num(v / t.ingreso * 100, 0) + ' % de lo que gana';
        const titulo = subtitulo('En qué se va su dinero en un mes normal', 'reparto'), tipo = tipoGraf('reparto');
        const tip = p => ' data-mf-tip="' + p[0] + ': ' + dinero(p[1]) + ', ' + de(p[1]) + '"';
        const nota = mal ? 'Gana ' + dinero(t.ingreso) + ' y gasta ' + dinero(t.salidas) + ': no cubre ' + dinero(t.salidas - t.ingreso) + '.' : 'Los porcentajes son de los ' + dinero(t.ingreso) + (t.seguro ? ' de sus ingresos fijos.' : ' que gana.');
        if (tipo === 'barras') {
            return titulo + partes.map(p => '<div class="mb-2"' + tip(p) + '><div class="d-flex justify-content-between small"><span><span class="mfin-punto" style="background:' + p[2] + '"></span>' + p[0] + '</span><span><strong>' + dinero(p[1]) + '</strong> <span class="text-muted">· ' + num(p[1] / t.ingreso * 100, 0) + ' %</span></span></div>'
                + '<div class="progress" style="height:12px;"><div class="progress-bar" style="width:' + (p[1] / base * 100).toFixed(1) + '%;background:' + p[2] + '"></div></div></div>').join('') + '<div class="form-text mb-0">' + nota + '</div>';
        }
        if (tipo === 'dona') {
            const vuelta = 2 * Math.PI * 38, hueco = partes.length > 1 ? 1.5 : 0;
            let ya = 0;
            const arcos = partes.map(p => {
                const largo = p[1] / base * vuelta, a = '<circle cx="50" cy="50" r="38" fill="none" stroke="' + p[2] + '" stroke-width="16" stroke-dasharray="' + Math.max(0.5, largo - hueco).toFixed(2) + ' ' + vuelta.toFixed(2) + '" stroke-dashoffset="' + (-ya).toFixed(2) + '"' + tip(p) + '/>';
                ya += largo;
                return a;
            }).join('');
            return titulo + '<div class="d-flex flex-wrap align-items-center gap-3"><div class="position-relative" style="width:150px;"><svg viewBox="0 0 100 100" style="width:150px;transform:rotate(-90deg);" role="img" aria-label="' + partes.map(p => p[0] + ' ' + dinero(p[1])).join(', ') + '">' + arcos + '</svg>'
                + '<div class="position-absolute top-50 start-50 translate-middle text-center small" style="pointer-events:none;"><div class="text-muted">' + (mal ? 'Gasta' : 'Gana') + '</div><strong>' + dinero(base) + '</strong></div></div><div class="small">'
                + partes.map(p => '<div class="mb-1"><span class="mfin-punto" style="background:' + p[2] + '"></span>' + p[0] + ' <strong>' + dinero(p[1]) + '</strong> <span class="text-muted">· ' + num(p[1] / t.ingreso * 100, 0) + ' %</span></div>').join('') + '</div></div><div class="form-text mb-0">' + nota + '</div>';
        }
        return titulo + '<div class="mfin-reparto">'
            + partes.map(p => '<span style="flex:' + (p[1] / base).toFixed(5) + ' 1 0;background:' + p[2] + '"' + tip(p) + '></span>').join('')
            + (mal ? '<i style="left:' + (t.ingreso / base * 100).toFixed(1) + '%"></i>' : '') + '</div><div class="d-flex flex-wrap column-gap-3 row-gap-1 small mt-2">'
            + partes.map(p => '<span><span class="mfin-punto" style="background:' + p[2] + '"></span>' + p[0] + ' <strong>' + dinero(p[1]) + '</strong> <span class="text-muted">· ' + num(p[1] / t.ingreso * 100, 0) + ' %</span></span>').join('') + '</div>'
            + '<div class="form-text mb-0">' + (mal ? 'Gana ' + dinero(t.ingreso) + ': es la línea punteada. Lo que queda a su derecha no lo cubre.' : nota) + '</div>';
    }

    /** Lo que entró y salió cada mes; los valores exactos están también en la tabla «Cómo le ha ido». */
    function graficoMeses() {
        const l = S.historia, max = Math.max(0, ...l.map(h => Math.max(h.ingresos, h.salidas)));
        if (l.length < 2 || max <= 0) return '';
        const col = (v, c) => '<span class="bg-' + c + '" style="height:' + (v / max * 100).toFixed(1) + '%"></span>';
        const tipo = tipoGraf('meses'), res = tipo === 'resultado', alto = v => (v / max * 100).toFixed(1);
        // «Solo lo que quedó»: hacia arriba lo que quedó y hacia abajo lo que faltó, desde la misma línea de cero.
        const arriba = Math.max(0, ...l.map(h => h.resultado)), abajo = Math.max(0, ...l.map(h => -h.resultado)), rango = arriba + abajo || 1, cero = abajo / rango * 100;
        const dibujo = h => res ? '<div class="mfin-par mfin-suelto border-0"><u style="bottom:' + cero.toFixed(1) + '%"></u><em class="bg-' + (h.resultado < 0 ? 'danger' : 'success') + '" style="height:' + (Math.abs(h.resultado) / rango * 100).toFixed(1) + '%;bottom:' + (h.resultado < 0 ? cero + h.resultado / rango * 100 : cero).toFixed(1) + '%;border-radius:' + (h.resultado < 0 ? '0 0 4px 4px' : '4px 4px 0 0') + '"></em></div>'
            : tipo === 'lineas' ? '<div class="mfin-par mfin-suelto"><b class="bg-success" style="bottom:' + alto(h.ingresos) + '%"></b><b class="bg-danger" style="bottom:' + alto(h.salidas) + '%"></b></div>'
            : '<div class="mfin-par">' + col(h.ingresos, 'success') + col(h.salidas, 'danger') + '</div>';
        const linea = (k, c) => '<polyline points="' + l.map((h, i) => ((i + 0.5) / l.length * 100).toFixed(2) + ',' + (100 - alto(h[k])).toFixed(1)).join(' ') + '" fill="none" stroke="var(--bs-' + c + ')" stroke-width="2" vector-effect="non-scaling-stroke"/>';
        const punto = (c, t) => '<span><span class="mfin-punto bg-' + c + '"></span>' + t + '</span>';
        return subtitulo(res ? 'Lo que le quedó o faltó cada mes' : 'Lo que entró y salió cada mes', 'meses') + '<div class="d-flex gap-3 small mb-1">' + punto('success', res ? 'Quedó' : 'Entró') + punto('danger', res ? 'Faltó' : 'Salió') + '</div><div' + (tipo === 'lineas' ? ' class="mfin-lineas"><svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">' + linea('ingresos', 'success') + linea('salidas', 'danger') + '</svg>' : '>') + '<div class="mfin-columnas">'
            + l.map(h => {
                const tip = mesTxt(h.periodo) + (h.periodo === P ? ' (en curso)' : '') + '. Entró ' + dinero(h.ingresos) + ', salió ' + dinero(h.salidas) + '. ' + (h.resultado < 0 ? 'Faltaron ' : 'Quedaron ') + dinero(Math.abs(h.resultado));
                return '<div tabindex="0" role="img" aria-label="' + tip + '" data-mf-tip="' + tip + '">' + dibujo(h) + '<div class="text-muted">' + mesTxt(h.periodo).slice(0, 3) + (h.periodo === P ? '*' : '') + '</div>'
                    + '<div class="fw-bold">' + (h.resultado < 0 ? '-$' : '$') + num(h.resultado, 0) + '</div></div>';
            }).join('') + '</div></div><div class="form-text mb-0">Debajo de cada mes, lo que quedó o faltó. * Mes en curso, con lo que falta confirmar.</div>';
    }

    function pintarSemaforo() {
        const s = S.semaforo;
        if (!s.estado) {
            return '<div class="d-flex align-items-center gap-3">' + luz('secondary', 'bi-hourglass-split') + '<div><div class="fw-bold">'
                + (s.falta === 'ingreso' ? 'Anote su ingreso para saber cómo está' : 'Anote sus gastos para saber cómo está')
                + '</div><div class="small text-muted">' + (s.falta === 'ingreso' ? 'Ya tenemos sus salidas; falta saber cuánto gana.' : 'Ya tenemos su ingreso; falta saber en qué lo usa.') + '</div></div></div>';
        }
        const icono = { verde: 'bi-check-lg', amarillo: 'bi-exclamation-lg', rojo: 'bi-x-lg' }[s.estado];
        const ind = MEDIDORES.filter(x => s.indicadores[x.k]).map(x => medidor(x, s.indicadores[x.k])).join('');
        return '<div class="d-flex align-items-center gap-3 mb-3">' + luz(COLOR[s.estado], icono) + '<div><div class="fw-bold fs-6">' + ESTADO[s.estado]
            + (S.preliminar ? ' <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25">Preliminar: ' + S.dias + (S.dias === 1 ? ' día registrado' : ' días registrados') + '</span>' : '')
            + '</div><div class="small">' + esc(textoMotivo(s)) + '</div></div></div>' + subtitulo('Sus tres medidas', 'medidores') + '<div class="row g-3">' + ind + '</div>' + graficoReparto() + graficoMeses();
    }

    /** Hasta tres pasos concretos; el servidor elige cuáles y con qué valores. */
    const PASO = {
        bajar: x => ['bi-scissors', x.meta === 'equilibrio' ? 'Baje ' + dinero(x.total) + ' de gastos al mes' : 'Baje ' + dinero(x.total) + ' al mes para llegar a ahorrar el 10 %',
            x.lineas.map(l => esc(l.nombre) + ' de ' + dinero(l.hoy) + ' a <strong>' + dinero(l.sugerido) + '</strong>').join('; ') + '.' + (x.mas ? ' El resto está en «Valores sugeridos por mes».' : '')],
        falta: x => ['bi-graph-up-arrow', (x.solo ? 'Le faltan ' : 'Aún le faltarían ') + dinero(x.monto) + ' al mes', 'Bajar gastos no alcanza: necesita ganar más' + (x.cuotas ? ' o pedir que le amplíen el plazo de sus deudas, antes de atrasarse' : '') + '. En «Próximos meses» hay ideas.'],
        otros: x => ['bi-graph-up-arrow', 'Necesita ' + dinero(x.monto) + ' de otros ingresos cada mes', 'Sus ingresos fijos no cubren sus gastos.' + (x.suele < 0.01 ? ' Baje gastos o busque otro ingreso.' : ' Suele recibir ' + dinero(x.suele) + ' aparte: ' + (x.suele >= x.monto ? 'le alcanza mientras se den, así que guarde algo en los meses buenos.' : 'aun así le faltarían ' + dinero(x.monto - x.suele) + '.'))],
        extra: x => ['bi-stars', 'Aproveche ' + dinero(x.monto) + ' que recibió aparte', 'Sus ingresos fijos ya cubren el mes. ' + (x.deuda ? 'Abónelo a <strong>' + esc(x.deuda) + '</strong>, al capital.' : 'Guárdelo para emergencias antes de gastarlo.')],
        cobrar: x => ['bi-cash-coin', 'Cobre lo que ya venció: ' + dinero(x.monto), 'Son ventas enlazadas que ya debieron pagarle, ' + ivaTxt() + '.'],
        no_deuda: () => ['bi-sign-stop', 'No tome otra deuda ni compre a cuotas', S.tipico.seguro ? 'Una cuota es fija; no la comprometa con ingresos que pueden no darse.' : 'Mientras gaste más de lo que gana, cada cuota nueva aumenta lo que le falta.'],
        este_mes: x => ['bi-calendar-x', 'Este mes le faltarían ' + dinero(x.monto), 'En un mes normal le alcanza. Deje para el próximo lo que pueda esperar.'],
        guardar: x => ['bi-piggy-bank', 'Guarde ' + dinero(x.monto) + ' cada mes', 'Hasta juntar ' + dinero(x.objetivo) + ' para emergencias, es decir, ' + (x.gastos === 1 ? 'un mes' : x.gastos + ' meses') + ' de sus gastos. Lo lograría en ' + meses(x.meses) + '.'
            + (x.luego ? ' Después, use ese dinero para adelantar pagos de <strong>' + esc(x.luego) + '</strong>.' : '') + (x.sin_anotar ? ' Si ya tiene ahorros, anótelos en «Mis cuentas» y ajustamos este consejo.' : '')],
        deuda: x => ['bi-credit-card', 'Pague ' + dinero(x.monto) + ' más cada mes en ' + esc(x.nombre), (x.antes > 0 ? 'Terminaría sus deudas ' + meses(x.antes) + ' antes' + (x.ahorra >= 1 ? ' y ahorraría ' + dinero(x.ahorra) + ' en intereses' : '') + '.' : 'Es la que conviene terminar primero.') + ' Pida que el pago adicional se abone al capital.'],
        meta: x => ['bi-flag', 'Separe ' + dinero(x.monto) + ' cada mes para una meta', 'Ya tiene ahorros para 3 meses de gastos. Apártelo apenas cobre, para no gastarlo sin darse cuenta.'],
        cuotas: x => ['bi-hourglass-bottom', 'Evite nuevas cuotas', 'Ya se llevan el ' + pct(x.pct) + ' de lo que gana. Lo recomendable es hasta el 30 %.']
    };
    function pintarRecomendado() {
        const l = S.recomendado || [], r = S.tipico.resultado;
        if (!l.length) return '';
        return tarjeta('<i class="bi bi-lightbulb-fill me-2 text-warning"></i>Qué le recomendamos', '<div class="small mb-2">En un mes normal' + (S.tipico.seguro ? ', solo con sus ingresos fijos, ' : ' ') + (r < 0 ? 'le faltan <strong class="text-danger">' + dinero(-r) : 'le quedan <strong class="text-success">' + dinero(r)) + '</strong>.'
            + (S.preliminar ? ' <span class="text-muted">Es preliminar: mejora cuando complete un mes.</span>' : '') + '</div>'
            + l.map((x, i) => {
                const [icono, titulo, texto] = PASO[x.que](x);
                return '<div class="d-flex gap-2 py-2 border-top"><span class="badge rounded-pill bg-primary align-self-start">' + (i + 1) + '</span><div class="small"><div class="fw-bold"><i class="bi ' + icono + ' me-1 text-muted"></i>' + titulo + '</div>' + texto + '</div></div>';
            }).join(''));
    }

    /** Lo que puede darse o no este mes. Lo que suele recibir solo cuenta en lo que pasa de lo ya anotado, para no repetirlo. */
    function puedeEntrar() {
        const cobros = S.recordatorios.filter(x => x.tipo === 'cobrar' && x.monto !== null && x.fecha.slice(0, 7) <= P), ventas = S.por_cobrar.vencido + (S.por_cobrar.meses[P] || 0);
        const m = S.mes, anotado = CMG_r2(cobros.reduce((a, x) => a + x.monto, 0) + ventas), suele = CMG_r2(Math.max(0, m.suele_posible - (anotado - m.cobrar_fijo)));
        // Lo que ya está sumado en el mes como aproximado no se cuenta otra vez.
        const repetido = S.tipico.seguro ? m.cobrar_ya_contado : Math.min(anotado, m.ingresos_estimado);
        return { cobros, ventas, suele, repetido, hay: anotado + suele > 0, total: CMG_r2(anotado + suele - repetido) };
    }
    /** Cómo cierra el mes solo con lo fijo, con lo que ya recibió y con lo que espera. */
    function escalones() {
        const m = S.mes, entra = m.ingresos + m.ingresos_estimado, sale = m.salidas + m.salidas_estimado, puede = puedeEntrar().total;
        if (!S.tipico.seguro) {
            return entra > 0 && C.perm.crear ? '<div class="form-text mt-0 mb-3"><i class="bi bi-info-circle me-1"></i>No tiene ingresos fijos, así que usamos lo que suele recibir. Si alguno es seguro cada mes, regístrelo como <strong>Fijo cada mes</strong>.</div>' : '';
        }
        if (m.otros_hecho < 0.01 && puede < 0.01) return '';
        const f = (t, v) => { const q = CMG_r2(v - sale); return '<tr><td>' + t + '</td><td class="mfin-num">' + dinero(v) + '</td><td class="mfin-num fw-bold text-' + (q < 0 ? 'danger' : 'success') + '">' + (q < 0 ? 'Le faltan ' : 'Le quedan ') + dinero(Math.abs(q)) + '</td></tr>'; };
        return '<div class="mfin-scroll border rounded mb-3">' + TABLA + '<tr><th>Sus ingresos del mes</th><th class="text-end">Suman</th><th class="text-end">Cómo cierra</th></tr></thead><tbody>' + f('Solo con lo fijo', entra - m.otros_hecho)
            + (m.otros_hecho >= 0.01 ? f('Más lo que ya recibió aparte', entra) : '') + (puede >= 0.01 ? f('Si además recibe lo que puede darse', entra + puede) : '') + '</tbody></table></div>';
    }
    /** Cómo va el mes y cómo cerraría: lo registrado, lo que falta y la suma aproximada. */
    function resumenMes() {
        const m = S.mes, entra = m.ingresos + m.ingresos_estimado, sale = m.salidas + m.salidas_estimado, r0 = m.ingresos_hecho - m.salidas_hecho, r = entra - sale;
        const fila = (t, hecho, todo, c) => '<tr><td>' + t + '</td><td class="mfin-num">' + dinero(hecho) + '</td><td class="mfin-num text-muted">' + dinero(Math.max(0, todo - hecho)) + '</td><td class="mfin-num fw-bold text-' + c + '">' + dinero(todo) + '</td></tr>';
        const est = [m.ingresos_estimado > 0 ? dinero(m.ingresos_estimado) + ' de ingresos' : '', m.salidas_estimado > 0 ? dinero(m.salidas_estimado) + ' de gastos' : ''].filter(Boolean).join(' y ');
        return '<div class="mfin-scroll border rounded mb-2">' + TABLA + '<tr><th></th><th class="text-end">Hasta hoy</th><th class="text-end">Falta</th><th class="text-end">Aproximado del mes</th></tr></thead><tbody>'
            + fila('Entra', m.ingresos_hecho, entra, 'success') + fila('Sale', m.salidas_hecho, sale, 'danger') + '</tbody>'
            + (entra > 0 ? '<tfoot class="table-light"><tr class="fw-bold"><td>' + (r < 0 ? 'Le faltaría' : 'Le quedaría') + '</td><td class="mfin-num">' + dinero(r0) + '</td><td></td><td class="mfin-num text-' + (r < 0 ? 'danger' : 'primary') + '">' + dinero(Math.abs(r)) + '</td></tr></tfoot>' : '') + '</table></div>'
            + '<div class="form-text mt-0 mb-3">' + (S.meses_base ? 'Suma lo que falta confirmar' + (est ? ' y, según sus meses anteriores, unos ' + est + ' que suele tener y aún no anota' : '') + '.'
                : 'Suma lo que falta confirmar. Cuando complete un mes, también lo que suele gastar en lo que no es fijo, como comida o transporte.') + '</div>' + escalones();
    }
    function pintarMes() {
        const total = g => g.monto + g.estimado, max = S.gastos.length ? total(S.gastos[0]) : 0, sale = S.mes.salidas + S.mes.salidas_estimado;
        return resumenMes() + S.gastos.map(g => {
            const falta = total(g) - g.hecho;
            return '<div class="mb-2"><div class="d-flex justify-content-between small"><span><i class="bi ' + esc(g.icono) + ' me-1 text-muted"></i>' + esc(g.nombre) + '</span><span class="mfin-num">' + dinero(total(g))
                + ' <span class="text-muted">· ' + num(total(g) / sale * 100, 0) + ' %</span></span></div><div class="progress mfin-barra"><div class="progress-bar bg-primary" style="width:' + (g.hecho / max * 100).toFixed(1) + '%"></div><div class="progress-bar bg-primary bg-opacity-25" style="width:' + (falta / max * 100).toFixed(1) + '%"></div></div>'
                + (falta > 0.004 ? '<div class="small text-muted">' + (g.hecho > 0 ? 'Pagado ' + dinero(g.hecho) + ' · falta ' : 'Falta ') + dinero(falta) + (g.estimado > 0 ? ' (aproximado)' : '') + '</div>' : '') + '</div>';
        }).join('');
    }

    // ── Mi mes: todo lo que entra y sale, para revisar qué falta o sobra ──
    const MESES_FUTUROS = 24;   // los que calcula el servidor
    const sumarMes = (p, n) => { const [a, m] = p.split('-').map(Number), t = a * 12 + m - 1 + n; return Math.floor(t / 12) + '-' + String(t % 12 + 1).padStart(2, '0'); };
    let mesFilas = null, turnoMes = 0, mesVer = P, mesDet = null;   // mesFilas: lo registrado; mesDet: el mes futuro que se ve
    async function cargarMes() {
        const n = ++turnoMes;
        try {
            const j = await pedir('mesAjax', mesVer === P ? null : { mes: mesVer }, true);
            if (n !== turnoMes || !S) return;
            mesFilas = j.rows;
            mesDet = j.detalle || null;
            mesDet ? pintarMesFuturo() : pintarMiMes();
        } catch (e) {
            if (n === turnoMes) $('mfPane-mes').innerHTML = '<div class="alert alert-warning shadow-sm rounded-3"><i class="bi bi-exclamation-triangle me-2"></i>' + esc(e.message) + '</div>';
        }
    }
    const lineaMes = (icono, nombre, detalle, monto, botones, apagado) => '<div class="d-flex justify-content-between align-items-center gap-2 py-2 border-bottom' + (apagado ? ' text-muted' : '') + '"><div class="small" style="min-width:0;"><div class="fw-medium text-break"><i class="bi ' + esc(icono) + ' me-1 text-muted"></i>' + esc(nombre) + '</div><div class="text-muted">' + detalle
        + '</div></div><div class="d-flex align-items-center gap-2"><span class="mfin-num fw-bold">' + monto + '</span>' + (botones || '') + '</div></div>';
    /** Qué mes se ve: con flechas o de la lista. */
    const elegirMes = () => {
        const flecha = (n, icono, texto, no) => '<button type="button" class="btn btn-outline-secondary btn-sm py-0" data-mf="ver-mes" data-p="' + sumarMes(mesVer, n) + '" title="' + texto + '" aria-label="' + texto + '"' + (no ? ' disabled' : '') + '><i class="bi ' + icono + '"></i></button>';
        return '<div class="d-flex gap-1">' + flecha(-1, 'bi-chevron-left', 'Mes anterior', mesVer <= P)
            + '<select id="mfMesVer" class="form-select form-select-sm py-0" style="width:auto;" aria-label="Mes">' + Array.from({ length: MESES_FUTUROS + 1 }, (_, i) => sumarMes(P, i)).map(p => '<option value="' + p + '"' + (p === mesVer ? ' selected' : '') + '>' + mesTxt(p) + (p === P ? ' (actual)' : '') + '</option>').join('') + '</select>'
            + flecha(1, 'bi-chevron-right', 'Mes siguiente', mesVer >= sumarMes(P, MESES_FUTUROS)) + '</div>';
    };
    const listaMes = (filas, vacio) => filas.join('') || '<p class="small text-muted text-center py-3 mb-0">' + vacio + '</p>';
    /** Los ingresos en dos grupos con su total: los de todos los meses y los que solo entraron en ese. l = [{fijo, monto, html}] */
    function entraMes(l, futuro) {
        const COL = 'flex-shrink-0 d-flex align-items-center justify-content-center text-center';
        /** La línea con su columna «Fijo mensual»: visto verde o x roja. */
        const conFijo = x => '<div class="d-flex"><div class="flex-grow-1" style="min-width:0;">' + x.html + '</div><div class="' + COL + ' border-bottom" style="width:58px;"><i class="bi ' + (x.fijo ? 'bi-check-circle-fill text-success' : 'bi-x-circle-fill text-danger') + ' fs-6" role="img" title="' + (x.fijo ? 'Es fijo mensual' : 'No es fijo mensual') + '" aria-label="' + (x.fijo ? 'Es fijo mensual' : 'No es fijo mensual') + '"></i></div></div>';
        const titulos = !l.length ? '' : '<div class="d-flex align-items-end small text-muted fw-bold mb-1"><div class="flex-grow-1 px-2">Ingreso</div><div class="' + COL + ' lh-sm" style="width:58px;">Fijo mensual</div></div>';
        const grupo = (fijo, icono, t, nota, nada) => {
            const g = l.filter(x => x.fijo === fijo);
            return '<div class="d-flex justify-content-between align-items-center bg-light rounded px-2 py-1 small' + (fijo ? '' : ' mt-3') + '"><div><i class="bi ' + icono + ' me-1 text-success"></i><strong>' + t + '</strong><div class="text-muted">' + nota + '</div></div><strong class="mfin-num text-success">' + dinero(CMG_r2(g.reduce((a, x) => a + x.monto, 0))) + '</strong></div>'
                + (g.map(conFijo).join('') || '<p class="small text-muted px-2 py-2 mb-0">' + nada + '</p>');
        };
        return titulos + grupo(true, 'bi-arrow-repeat', 'Ingresos fijos', 'Los recibe todos los meses', 'No tiene ingresos fijos.' + (C.perm.crear ? ' Agregue uno con «Fijo cada mes».' : ''))
            + (futuro && !l.some(x => !x.fijo) ? '' : grupo(false, 'bi-lightning-charge', 'Otros ingresos', futuro ? 'Cambian de un mes a otro' : 'Solo entraron este mes', 'Este mes no ha recibido otros ingresos.'));
    }
    const pieMes = (t, v, c) => '<div class="d-flex justify-content-between fw-bold pt-2"><span>' + t + '</span><span class="mfin-num text-' + c + '">' + dinero(v) + '</span></div>';
    const agregarMes = (tipo, texto, rec, t) => !C.perm.crear ? '' : '<div class="d-flex gap-1"><button type="button" class="btn btn-' + (tipo === 'ingreso' ? 'success' : 'danger') + ' btn-sm py-0" data-mf="nuevo" data-tipo="' + tipo + '"><i class="bi bi-plus-lg me-1"></i>' + texto + '</button>'
        + ($('mfModalRec') ? '<button type="button" class="btn btn-outline-secondary btn-sm py-0" ' + (rec === 'cobrar' ? 'data-mf="nuevo" data-tipo="ingreso" data-clase="puede"' : 'data-mf="nuevo-rec" data-tipo="' + rec + '"') + '>' + t + '</button>' : '') + '</div>';
    const TIT_MES = '<i class="bi bi-calendar-check me-2 text-primary"></i>Mi mes: ', TIT_ENTRA = '<i class="bi bi-arrow-down-circle me-2 text-success"></i>Entra', TIT_SALE = '<i class="bi bi-arrow-up-circle me-2 text-danger"></i>Sale',
        TIT_PODRIA = '<i class="bi bi-hourglass-split me-2 text-primary"></i>Puede que lo reciba';

    function pintarMesFuturo() {
        const caja = $('mfPane-mes'), d = mesDet, t = d.total;
        if (!t) {
            caja.innerHTML = tarjeta(TIT_MES + mesTxt(mesVer), '<p class="small text-muted mb-0">Anote al menos un ingreso y sus gastos para ver los próximos meses.</p>', elegirMes());
            return;
        }
        const linea = (x, i) => {
            const b = x.que === 'fijo' ? (C.perm.actualizar ? boton('editar-fut', 'data-i="' + i + '"', 'bi-pencil', 'Cambiar el valor o el día') : '') + (C.perm.crear || C.perm.actualizar ? boton('quitar-fut', 'data-i="' + i + '"', 'bi-x-lg', 'Quitar', 'danger') : '')
                : x.que === 'recordatorio' && C.perm.actualizar ? boton('abrir-rec', 'data-id="' + x.id + '"', 'bi-pencil', 'Modificar o eliminar') : '';
            const nota = x.que === 'aprox' ? 'Aproximado, según ' + (S.meses_base ? 'sus meses anteriores' : 'lo que va de este mes')
                : (x.tipo === 'ingreso' ? 'Lo recibe' : 'Vence') + ' el ' + fecha(x.fecha) + (x.que === 'recordatorio' ? ' · recordatorio' : x.que === 'fijo' ? ' · se repite' : x.tarjeta ? ' · sin contar las compras de ese mes' : ' · cuota');
            return lineaMes(x.icono || ICONO_REC.pagar, x.nombre, nota, dinero(x.monto), '<div class="d-inline-flex gap-1">' + b + '</div>', x.que === 'aprox');
        };
        const salidas = listaMes(d.filas.map((x, i) => x.tipo === 'ingreso' ? '' : linea(x, i)), 'No hay nada previsto.');
        const sale = t.gastos + t.cuotas, mal = t.resultado < 0, ventas = S.por_cobrar.meses[mesVer] || 0, compras = S.por_pagar_enlazado.meses[mesVer] || 0;
        const cifra = (n, v, c) => '<div class="col-4"><div class="small text-muted">' + n + '</div><div class="mfin-num fw-bold text-' + c + '">' + dinero(v) + '</div></div>';
        const quitados = d.quitados.map((x, i) => lineaMes(x.icono, x.nombre, x.hasta ? 'Se repite solo hasta ' + mesTxt(x.hasta) : 'Marcó que ese mes no ocurre', dinero(x.monto),
            (x.hasta ? C.perm.actualizar : C.perm.eliminar) ? '<button type="button" class="btn btn-outline-secondary btn-sm py-0 text-nowrap" data-mf="restaurar-fut" data-i="' + i + '">Volver a contar</button>' : '', true)).join('');
        caja.innerHTML = tarjeta(TIT_MES + mesTxt(mesVer), '<div class="row g-2 text-center">' + cifra('Entraría', t.ingreso, 'success') + cifra('Saldría', sale, 'danger') + cifra(mal ? 'Le faltaría' : 'Le quedaría', Math.abs(t.resultado), mal ? 'danger' : 'success') + '</div>'
            + '<div class="form-text mb-0">Es una proyección' + (S.preliminar ? ' preliminar: mejora cuando complete un mes' : '') + '. Con los meses anteriores acumularía <strong>' + dinero(t.acumulado) + '</strong>.' + (t.terminan.length ? ' Ese mes termina de pagar ' + t.terminan.map(esc).join(', ') + '.' : '') + '</div>', elegirMes())
            + '<div class="row g-3"><div class="col-lg-6">' + tarjeta(TIT_ENTRA, entraMes(d.filas.map((x, i) => ({ x, i })).filter(({ x }) => x.tipo === 'ingreso').map(({ x, i }) => ({ fijo: x.que !== 'aprox' || S.tipico.seguro, monto: x.monto, html: linea(x, i) })), true) + pieMes('Total previsto', t.ingreso, 'success'), agregarMes('ingreso', 'Fijo', 'cobrar', 'Puede que reciba'))
            + (d.cobrar.length || ventas > 0 || d.suele > 0 ? tarjeta(TIT_PODRIA, d.cobrar.map(x => lineaMes(ICONO_REC.cobrar, x.titulo + (x.a_quien ? ' - ' + x.a_quien : ''), fecha(x.fecha) + ' · recordatorio', dinero(x.monto), C.perm.actualizar ? boton('abrir-rec', 'data-id="' + x.id + '"', 'bi-pencil', 'Modificar o eliminar') : '')).join('')
                + (ventas > 0 ? lineaMes('bi-receipt', 'Ventas por cobrar', 'Vencen ese mes, ' + ivaTxt() + '. Pueden ser parte de lo que suele recibir', dinero(ventas), '<button type="button" class="btn btn-outline-primary btn-sm py-0 text-nowrap" data-mf="quienes-deben">Ver quiénes</button>') : '')
                + (d.suele > 0 ? lineaMes('bi-graph-up', 'Otros ingresos que suele tener', 'Aproximado, según sus meses anteriores. Puede incluir lo de esta lista', dinero(d.suele), '', true) : '')
                + '<div class="small pt-2">No está sumado arriba, porque no es seguro.</div>') : '')
            + '</div><div class="col-lg-6">' + tarjeta(TIT_SALE, salidas + pieMes('Total previsto', sale, 'danger') + (compras > 0 ? '<div class="form-text mb-0">Tiene compras enlazadas por ' + dinero(compras) + ' que vencen ese mes. No se suman: ya están en lo que suele gastar.</div>' : ''), agregarMes('gasto', 'Se repite', 'pagar', 'Una sola vez'))
            + (quitados ? tarjeta('<i class="bi bi-slash-circle me-2 text-muted"></i>Quitados de ese mes', quitados) : '') + '</div></div>';
    }
    const boton = (accion, datos, icono, texto, c = 'secondary') => '<button type="button" class="btn btn-outline-' + c + ' btn-sm py-0" data-mf="' + accion + '" ' + datos + ' title="' + texto + '" aria-label="' + texto + '"><i class="bi ' + icono + '"></i></button>';

    function pintarMiMes() {
        const caja = $('mfPane-mes'), m = S.mes, entra = m.ingresos + m.ingresos_estimado, sale = m.salidas + m.salidas_estimado;
        const lados = { ingreso: [], sale: [] };   // [fecha, valor, html, ¿ingreso fijo?]
        /** Marcar o quitar como fijo, en la misma línea. El rol siempre es fijo: no se elige. */
        const marcaFijo = (r, i) => {
            const fijo = !!r.id_fijo || !!r.estable, si = r.origen === 'rol' ? false : r.origen ? C.perm.crear : fijo ? C.perm.actualizar || C.perm.eliminar : C.perm.actualizar;
            return !si ? '' : '<div><button type="button" class="btn btn-link btn-sm p-0" style="font-size:inherit" data-mf="' + (fijo ? 'no-es-fijo' : 'es-fijo') + '" data-i="' + i + '"><i class="bi ' + (fijo ? 'bi-x-circle' : 'bi-arrow-repeat') + ' me-1"></i>' + (fijo ? 'No es fijo' : 'Marcar como fijo') + '</button></div>';
        };
        const botonFila = (r, i) => '<button type="button" class="btn btn-outline-secondary btn-sm py-0 text-nowrap" data-mf="abrir-mes" data-i="' + i + '"><i class="bi ' + (r.origen ? 'bi-eye' : 'bi-pencil') + ' me-1"></i>' + (r.origen ? 'Ver' : 'Editar') + '</button>';
        const poner = (ing, f, v, html, fijo) => lados[ing ? 'ingreso' : 'sale'].push([f, v, html, !!fijo]);
        mesFilas.forEach((r, i) => {
            const v = parseFloat(r.monto), ing = r.tipo === 'ingreso';
            if (v === 0) return;
            poner(ing, r.fecha, v, lineaMes(r.icono || 'bi-credit-card', r.descripcion || r.categoria, '<span class="text-success"><i class="bi bi-check-circle me-1"></i>' + (ing ? 'Recibido' : 'Pagado') + ' el ' + fecha(r.fecha) + '</span>'
                + (r.tarjeta ? ' · con ' + esc(r.tarjeta) : '') + (r.origen ? ' · enlazado' : '') + (ing ? marcaFijo(r, i) : ''), dinero(v), botonFila(r, i)), !!r.id_fijo || !!r.estable);
        });
        S.pendientes.forEach((x, i) => {
            if (x.periodo !== P) return;
            const ing = x.tipo === 'ingreso', b = !C.perm.crear ? '' : (x.que === 'compra' ? '' : boton('confirmar-ya', 'data-i="' + i + '"', 'bi-check-lg', ing ? 'Ya lo recibí' : 'Ya lo pagué', 'success') + boton('confirmar', 'data-i="' + i + '"', 'bi-pencil', 'Confirmar con otro valor o fecha'))
                + boton('quitar-mes', 'data-i="' + i + '"', 'bi-x-lg', 'Quitar', 'danger');
            poner(ing, x.fecha, x.monto, lineaMes(x.icono, x.nombre, (x.vencido ? '<span class="text-danger">Falta: ' + (ing ? 'debió recibirlo' : 'venció') + ' el ' + fecha(x.fecha) + '</span>' : 'Falta: ' + (ing ? 'lo recibe' : 'vence') + ' el ' + fecha(x.fecha)) + (x.que === 'compra' ? ' · enlazado' : ''), dinero(x.monto), '<div class="d-inline-flex gap-1">' + b + '</div>'), true);
        });
        const tocaMes = x => x.monto !== null && x.fecha.slice(0, 7) <= P;
        const recMes = x => lineaMes(ICONO_REC[x.tipo], x.titulo + (x.a_quien ? ' - ' + x.a_quien : ''), x.tipo === 'cobrar' ? (x.vencido ? 'Lo esperaba el ' : 'Podría ser el ') + fecha(x.fecha) : 'Falta: ' + cuandoRec(x) + ' · recordatorio', dinero(x.monto), '<div class="d-inline-flex gap-1">' + (C.perm.crear ? boton('hecho-rec', 'data-id="' + x.id + '"', 'bi-check-lg', x.tipo === 'cobrar' ? 'Ya lo recibí' : 'Hecho', 'success') : '')
            + (x.tipo === 'cobrar' && x.repite === 'no' && (C.perm.actualizar || C.perm.eliminar) ? boton('no-se-dio', 'data-id="' + x.id + '"', 'bi-x-lg', 'No se dio', 'danger') : '') + (C.perm.actualizar ? boton('abrir-rec', 'data-id="' + x.id + '"', 'bi-pencil', 'Modificar o eliminar') : '') + '</div>');
        S.recordatorios.filter(x => x.tipo === 'pagar' && tocaMes(x)).forEach(x => poner(false, x.fecha, x.monto, recMes(x)));
        const fin = P + '-99';   // lo aproximado, al final
        if (m.ingresos_estimado > 0) poner(true, fin, m.ingresos_estimado, lineaMes('bi-graph-up', S.tipico.seguro ? 'Rol de pagos y clientes fijos' : 'Otros ingresos que suele tener', 'Aproximado, según sus meses anteriores', dinero(m.ingresos_estimado), '', true), S.tipico.seguro);
        S.gastos.filter(g => g.estimado > 0).forEach(g => poner(false, fin, g.estimado, lineaMes(g.icono, g.nombre + ': lo que suele gastar', 'Aproximado. Baja solo a medida que anote', dinero(g.estimado), '', true)));
        // Pagar la tarjeta no es otro gasto si la compra ya está en la lista.
        const doble = lados.sale.reduce((a, x) => a + x[1], 0) - sale;
        if (doble > 0.009) poner(false, fin, -doble, lineaMes('bi-credit-card', 'Compras con tarjeta que ya se contaron', 'Contaron al comprarlas; se restan del pago para no contarlas dos veces', '-' + dinero(doble), '', true));
        const NADA = 'Todavía no hay nada este mes.', lista = k => lados[k].sort((a, b) => a[0] < b[0] ? -1 : a[0] > b[0] ? 1 : 0);

        // Lo que le deben no se suma hasta cobrarlo; aquí se ve cuánto cambiaría el mes.
        const { cobros, ventas, suele, repetido, hay, total: porEntrar } = puedeEntrar();
        const podria = !hay ? '' : tarjeta(TIT_PODRIA, cobros.map(recMes).join('')
            + (ventas > 0 ? lineaMes('bi-receipt', 'Ventas por cobrar', 'Vencidas y las que vencen este mes, ' + ivaTxt(), dinero(ventas), '<button type="button" class="btn btn-outline-primary btn-sm py-0 text-nowrap" data-mf="quienes-deben">Ver quiénes</button>') : '')
            + (suele > 0 ? lineaMes('bi-graph-up', 'Otros ingresos que suele tener', 'Aproximado, según sus meses anteriores', dinero(suele), '', true) : '')
            + '<div class="small pt-2">' + (repetido >= 0.01 ? 'De esto, ' + dinero(repetido) + ' ya está arriba como aproximado; el resto no se suma porque no es seguro.' : 'No está sumado arriba, porque no es seguro.') + ' Si recibe todo, el mes cerraría con <strong class="text-' + (entra + porEntrar - sale < 0 ? 'danger' : 'success') + '">' + dinero(entra + porEntrar - sale) + '</strong>.</div>', ventas + cobros.length > 0 ? botonCobro(ventas + cobros.reduce((a, x) => a + x.monto, 0)) : '');
        const quitados = mesFilas.map((r, i) => parseFloat(r.monto) !== 0 ? '' : lineaMes(r.icono || 'bi-tag', r.descripcion || r.categoria, 'Marcó que este mes no ocurre', '', C.perm.eliminar ? '<button type="button" class="btn btn-outline-secondary btn-sm py-0" data-mf="restaurar-mes" data-i="' + i + '">Volver a contar</button>' : '', true)).join('');
        caja.innerHTML = tarjeta(TIT_MES + mesTxt(P), resumenMes().replace('mb-3', 'mb-0'), elegirMes())
            + '<div class="row g-3"><div class="col-lg-6">' + tarjeta(TIT_ENTRA, entraMes(lista('ingreso').map(x => ({ fijo: x[3], monto: x[1], html: x[2] }))) + pieMes('Aproximado del mes', entra, 'success'), agregarMes('ingreso', 'Agregar', 'cobrar', 'Puede que reciba')) + podria + '</div><div class="col-lg-6">'
            + tarjeta(TIT_SALE, listaMes(lista('sale').map(x => x[2]), NADA) + pieMes('Aproximado del mes', sale, 'danger'), agregarMes('gasto', 'Agregar', 'pagar', 'Falta pagar')) + (quitados ? tarjeta('<i class="bi bi-slash-circle me-2 text-muted"></i>Quitados este mes', quitados) : '') + '</div></div>';
    }
    function abrirFijo(x) {
        campo('mfFijoForm', 'id').value = x.id;
        $('mfFijoTitulo').textContent = x.categoria;
        $('mfFijoMonto').value = x.monto;
        $('mfFijoDia').value = x.dia;
        $('mfFijoDesc').value = x.descripcion || '';
        modal('mfModalFijo').show();
    }
    /** Abre un registro según lo que es: enlazado, pago o movimiento propio. */
    const abrirFila = r => { r.origen ? verEnlazado(r) : r.tipo === 'pago' || parseFloat(r.monto) === 0 ? verPago(r) : ($('mfModalMov') && abrirMov(r.tipo, r)); };

    const TIT_RECHAZO = { fijo: 'Rechazar: este mes no', compra: 'Rechazar: no contar esta compra', deuda: 'Rechazar: no toca este pago' };
    /** Con «hoy» en true, los que tocan hoy o ya vencieron; si no, los que vienen. */
    function pintarPendientes(hoy) {
        return S.pendientes.map((x, i) => {
            if ((x.fecha <= C.hoy) !== hoy) return '';
            const entra = x.tipo === 'ingreso';
            const cuando = x.vencido ? '<span class="text-danger">' + (entra ? 'Debió recibirlo' : 'Venció') + ' el ' + fecha(x.fecha) + '</span>' : (entra ? 'Lo recibe' : 'Vence') + ' el ' + fecha(x.fecha);
            return '<div class="d-flex justify-content-between align-items-center gap-2 py-2 border-bottom"><div class="small"><div class="fw-medium"><i class="bi ' + esc(x.icono) + ' me-1 text-muted"></i>' + esc(x.nombre) + '</div><div class="text-muted">' + cuando
                + '</div></div><div class="d-flex align-items-center gap-2"><span class="mfin-num fw-bold text-' + (entra ? 'success' : 'body') + '">' + dinero(x.monto) + '</span>'
                + (x.que === 'compra' ? '<span class="badge bg-light text-muted border" title="Se marca sola cuando registre el pago en CaMaGaRe">Enlazada</span>' : C.perm.crear ? '<button type="button" class="btn btn-outline-primary btn-sm py-0 text-nowrap" data-mf="confirmar-ya" data-i="' + i + '" title="Confirmar con este valor">' + (entra ? 'Ya lo recibí' : 'Ya lo pagué') + '</button><button type="button" class="btn btn-outline-secondary btn-sm py-0" data-mf="confirmar" data-i="' + i + '" title="Cambiar el valor o la fecha" aria-label="Cambiar el valor o la fecha"><i class="bi bi-pencil"></i></button>' : '')
                + (C.perm.crear ? '<button type="button" class="btn btn-outline-danger btn-sm py-0" data-mf="rechazar" data-i="' + i + '" title="' + TIT_RECHAZO[x.que] + '" aria-label="' + TIT_RECHAZO[x.que] + '"><i class="bi bi-x-lg"></i></button>' : '') + '</div></div>';
        }).join('');
    }

    const botonMes = p => '<button type="button" class="btn btn-link btn-sm p-0 fw-bold" style="font-size:inherit" data-mf="ver-mes" data-p="' + p + '" title="Ver qué entra y qué sale">' + mesTxt(p) + '</button>';
    const notaFijo = () => !S.tipico.seguro ? '' : ', solo con sus ingresos fijos' + (S.tipico.otros >= 0.01 ? ' (los otros, unos ' + dinero(S.tipico.otros) + ' al mes, no se suman)' : '');
    /** Tarjetas con la proyección; el usuario elige cuántos meses. Los valores son los de «Próximos meses». */
    function pintarFuturo() {
        const titulo = '<i class="bi bi-graph-up me-2 text-primary"></i>Próximos meses', n = Number(sessionStorage.getItem('mf_meses')) || 3;
        if (!S.proximos) return tarjeta(titulo, '<p class="small text-muted mb-0">Anote al menos un ingreso y sus gastos para ver los próximos meses.</p>');
        const linea = (t, v, c) => '<div class="d-flex justify-content-between"><span class="text-muted">' + t + '</span><span class="mfin-num' + (c || '') + '">' + v + '</span></div>';
        const h = S.proximos.meses.slice(0, n).map(m => {
            const r = S.recordado[m.periodo] || {}, mal = m.resultado < 0;
            return '<div class="col-sm-6 col-xl-4"><div class="border border-' + (mal ? 'danger' : 'success') + ' border-opacity-25 rounded-3 p-2 h-100 small"><div class="mb-1">' + botonMes(m.periodo) + '</div>'
                + linea('Entra', dinero(m.ingreso)) + linea('Sale', dinero(m.gastos + m.cuotas)) + linea(mal ? 'Le falta' : 'Le queda', dinero(Math.abs(m.resultado)), ' fw-bold text-' + (mal ? 'danger' : 'success')) + linea('Acumulado', dinero(m.acumulado), m.acumulado < 0 ? ' text-danger' : '')
                + (r.pagar ? '<div class="border-top mt-1 pt-1">Incluye pagar ' + dinero(r.pagar) + ' de sus recordatorios' + '</div>' : '') + (r.cobrar ? '<div class="border-top mt-1 pt-1">Recordatorio: cobrar ' + dinero(r.cobrar) + '</div>' : '')
                + (m.terminan.length ? '<div class="text-success mt-1"><i class="bi bi-check-circle me-1"></i>Termina ' + m.terminan.map(esc).join(', ') + '</div>' : '') + '</div></div>';
        }).join('');
        return tarjeta(titulo, '<div class="row g-2">' + h + '</div><div class="form-text mb-0">' + (S.preliminar ? 'Es preliminar: mejora cuando complete un mes. ' : '') + 'Repite un mes normal suyo' + notaFijo() + ' y descuenta sus deudas hasta que terminan.' + (Object.values(S.recordado).some(r => r.cobrar) ? ' Lo que recuerda cobrar se muestra aparte, sin sumarlo.' : '') + '</div>',
            '<div class="btn-group btn-group-sm" role="group" aria-label="Cuántos meses ver">' + [3, 6, 12, 24].map(k => '<button type="button" class="btn btn-outline-primary py-0' + (k === n ? ' active' : '') + '" data-mf="ver-meses" data-n="' + k + '">' + k + '</button>').join('') + '</div>');
    }

    const ivaTxt = () => S.con_iva ? 'con IVA' : 'sin IVA';
    /** Interruptor para contar las ventas y compras enlazadas con IVA. Vacío si todavía no se puede elegir. */
    const opcionIva = id => typeof S?.con_iva !== 'boolean' ? '' : '<div class="form-check form-switch mt-2 mb-0"><input class="form-check-input" type="checkbox" role="switch" data-iva id="' + id + '"' + (S.con_iva ? ' checked' : '') + '><label class="form-check-label small" for="' + id + '">Ver mis ventas y compras con IVA</label></div>';
    const notaIva = () => S.con_iva ? 'Incluye el IVA que después paga al SRI: cuando lo pague, anótelo como gasto.' : 'El IVA de sus ventas no cuenta como suyo: no anote el pago al SRI como gasto.';

    const botonCobro = v => '<button type="button" class="btn btn-outline-primary btn-sm py-0" data-mf="probar-cobro" data-monto="' + CMG_r2(v).toFixed(2) + '">¿Y si lo cobro?</button>';
    function pintarPorCobrar() {
        const c = S.por_cobrar;
        if (!c.total) return '';
        return tarjeta('<i class="bi bi-hourglass-split me-2 text-primary"></i>Ventas por cobrar', '<div class="d-flex justify-content-between small"><span>Le deben</span><strong>' + dinero(c.total) + '</strong></div>'
            + (c.vencido ? '<div class="d-flex justify-content-between small text-danger"><span>Ya vencido (' + c.n_vencidos + ')</span><strong>' + dinero(c.vencido) + '</strong></div>' : '') + '<div class="form-text mb-0">' + (S.con_iva ? 'Con' : 'Sin') + ' IVA. No cuenta como dinero disponible hasta que lo cobre.</div>' + opcionIva('mfIvaCobrar'),
            '<div class="d-flex gap-1">' + botonCobro(c.total) + '<button type="button" class="btn btn-outline-primary btn-sm py-0" data-mf="quienes-deben">Ver quiénes</button></div>');
    }

    let deben = null;   // null: cargando
    const debenAbiertos = new Set();
    /** Un renglón por cliente; al abrirlo, sus facturas y recibos. */
    function pintarDeben() {
        const caja = $('mfDebenLista');
        if (!deben) { caja.innerHTML = '<div class="text-center text-muted small py-4"><span class="spinner-border spinner-border-sm me-2"></span>Cargando…</div>'; return; }
        const plano = t => String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
        const palabras = plano($('mfDebenBuscar').value).split(/\s+/).filter(Boolean), solo = $('mfDebenVencido').checked;
        const varias = new Set(deben.flatMap(c => c.docs.map(d => d.empresa))).size > 1;
        const l = deben.map((c, i) => ({ c, i, docs: c.docs.filter(d => (!solo || d.dias > 0) && palabras.every(p => plano(c.nombre + ' ' + d.numero).includes(p))) })).filter(x => x.docs.length);
        const suma = (docs, f) => docs.reduce((a, d) => a + (f && d.dias <= 0 ? 0 : d.saldo), 0);
        if (!l.length) { caja.innerHTML = '<p class="text-muted text-center small py-4 mb-0">' + (deben.length ? 'Nadie coincide con esa búsqueda.' : 'Nadie le debe por sus ventas enlazadas.') + '</p>'; return; }
        const todos = l.flatMap(x => x.docs), venc = suma(todos, true);
        caja.innerHTML = '<div class="mfin-scroll border rounded">' + TABLA + '<tr><th>Cliente</th><th>Vence</th><th class="text-end">Vencido</th><th class="text-end">Le debe</th></tr></thead>'
            + l.map(({ c, i, docs }) => {
                const ab = debenAbiertos.has(i), v = suma(docs, true), peor = Math.max(...docs.map(d => d.dias));
                return '<tbody><tr class="mfin-fila" tabindex="0" data-mf="abrir-debe" data-i="' + i + '" aria-expanded="' + ab + '"><td><i class="bi bi-chevron-' + (ab ? 'down' : 'right') + ' me-1 text-muted"></i><span class="fw-medium">' + esc(c.nombre) + '</span> <span class="text-muted">(' + docs.length + ')</span></td><td>' + cuandoDebe(peor, docs[0].vence)
                    + '</td><td class="mfin-num text-danger">' + (v > 0 ? dinero(v) : '') + '</td><td class="mfin-num fw-bold">' + dinero(suma(docs)) + '</td></tr>'
                    + (ab ? docs.map(d => '<tr class="table-light"><td class="ps-4">' + d.documento + ' ' + esc(d.numero) + (varias ? '<div class="text-muted">' + esc(d.empresa) + '</div>' : '') + '</td><td>' + fecha(d.vence) + '<div>' + cuandoDebe(d.dias) + '</div></td><td class="mfin-num text-danger">' + (d.dias > 0 ? dinero(d.saldo) : '') + '</td><td class="mfin-num">' + dinero(d.saldo) + '</td></tr>').join('') : '') + '</tbody>';
            }).join('')
            + '<tfoot class="table-light"><tr class="fw-bold"><td>Total: ' + l.length + (l.length === 1 ? ' cliente' : ' clientes') + '</td><td></td><td class="mfin-num text-danger">' + dinero(venc) + '</td><td class="mfin-num">' + dinero(suma(todos)) + '</td></tr></tfoot></table></div>'
            + '<div class="form-text">Es lo que debe cobrar, con IVA' + (S.con_iva ? '' : '; por eso puede ser más que en la tarjeta') + '. Presione un cliente para ver sus documentos. Cuando registre el cobro en CaMaGaRe, sale solo de esta lista.</div>';
    }
    const dias = n => n + (n === 1 ? ' día' : ' días');
    const cuandoDebe = (n, f) => n > 0 ? '<span class="text-danger">Hace ' + dias(n) + '</span>' : n === 0 ? 'Hoy' : f ? fecha(f) : 'En ' + dias(-n);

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
            cuota_corta: a => 'Con los datos anotados de <strong>' + esc(a.nombre) + '</strong>, ' + dinero(a.cuota) + ' al mes no alcanzan para terminar de pagarla. Revise en «Deudas» el saldo total, la cuota y el interés anual.',
            gasto_alto: a => 'Este mes lleva ' + dinero(a.monto) + ' en <strong>' + esc(a.nombre) + '</strong>, ' + a.pct + ' % más que lo normal (' + dinero(a.normal) + ').',
            fijo_doble: a => '<strong>' + esc(a.nombre) + '</strong> se repite cada mes y además ' + (a.origen === 'rol' ? 'su rol de pagos está enlazado' : 'sus ventas están enlazadas') + '. Si es el mismo dinero, en «Movimientos» márquelo como «Ya no se repite».',
            doble: a => 'Parece contado dos veces: <strong>' + esc(a.nombre) + '</strong> por ' + dinero(a.monto) + ' del ' + fecha(a.fecha) + ' también llegó enlazado (' + esc(a.enlazado) + '). Si es el mismo, elimine el que anotó a mano.',
            parece_fijo: a => '<strong>' + esc(a.nombre) + '</strong> también lo anotó el mes pasado. ¿Se repite cada mes?' + (C.perm.actualizar ? ' <button type="button" class="btn btn-outline-primary btn-sm py-0 ms-1" data-mf="hacer-fijo" data-id="' + a.id + '">Sí, repetir</button>' : '')
        };
        return S.avisos.map(a => '<div class="alert alert-' + (a.tipo === 'parece_fijo' ? 'info' : 'warning') + ' shadow-sm rounded-3 py-2 px-3 small mb-2"><i class="bi ' + (a.tipo === 'parece_fijo' ? 'bi-arrow-repeat' : 'bi-exclamation-triangle') + ' me-1"></i>' + texto[a.tipo](a) + '</div>').join('');
    }

    // ── Mis cuentas ──
    const TIT_CUENTAS = '<i class="bi bi-bank me-2 text-success"></i>Mis cuentas';
    function pintarCuentas() {
        const k = S.cuentas, abrir = t => C.perm.crear && C.perm.actualizar ? '<button type="button" class="btn btn-outline-primary btn-sm py-0" data-mf="cuentas">' + t + '</button>' : '';
        if (!k) return tarjeta(TIT_CUENTAS, '<p class="small text-muted mb-0">Anote cuánto tiene hoy y le diremos si le alcanza, qué día podría quedarse corto y cuánto puede gastar.</p>', abrir('Agregar'));
        const fila = (t, v, c = '') => '<div class="d-flex justify-content-between gap-2 small' + c + '"><span>' + t + '</span><span class="mfin-num">' + v + '</span></div>';
        let h = k.lista.map(x => fila('<i class="bi ' + (x.uso === 'ahorro' ? 'bi-piggy-bank' : 'bi-wallet2') + ' me-1 text-muted"></i>' + esc(x.nombre) + (x.uso === 'ahorro' ? ' <span class="badge bg-light text-muted border">Ahorro</span>' : ''), dinero(x.saldo), ' py-1')).join('');
        const viejo = k.dias > 7;
        h += '<div class="small ' + (viejo ? 'text-danger' : 'text-muted') + '">' + (k.dias === 0 ? 'Actualizado hoy.' : 'Actualizado el ' + fecha(k.fecha) + (viejo ? ', hace ' + k.dias + ' días. Revise los saldos para que el cálculo sea correcto.' : '.')) + '</div>';
        if (k.disponible === null) return tarjeta(TIT_CUENTAS, h + '<div class="form-text mb-0">Agregue también la cuenta o el efectivo que usa para gastar y le diremos si le alcanza.</div>', abrir('Actualizar'));
        const est = CMG_r2(S.mes.ingresos_estimado - S.mes.salidas_estimado), signo = v => (v < 0 ? '-' : '+') + dinero(Math.abs(v));
        h += '<div class="border-top mt-2 pt-2">' + (Math.abs(k.movido) >= 0.01 ? fila('Con lo que anotó después (' + signo(k.movido) + ')', '') : '') + fila('Tiene para gastar hoy', dinero(k.disponible), ' fw-bold')
            + fila('Falta recibir este mes', '+' + dinero(k.por_recibir)) + fila('Falta pagar este mes', '-' + dinero(k.por_pagar)) + (Math.abs(est) >= 0.01 ? fila('Aproximado que suele tener', signo(est)) : '')
            + fila(k.cierre < 0 ? 'Al cerrar el mes le faltarían' : 'Cerraría el mes con', dinero(Math.abs(k.cierre)), ' fw-bold border-top mt-1 pt-1 text-' + (k.cierre < 0 ? 'danger' : 'success')) + '</div>';
        if (k.corto) {
            h += '<div class="alert alert-danger py-2 px-3 small mt-2 mb-0"><i class="bi bi-exclamation-triangle me-1"></i>' + (k.corto.fecha === C.hoy ? 'Hoy ya no le alcanza' : 'Desde el ' + fecha(k.corto.fecha) + ' no le alcanzaría') + ': le faltarían hasta <strong>' + dinero(k.corto.falta) + '</strong>. Cobre antes lo que le deben o deje para después lo que pueda esperar.</div>';
        } else {
            const cara = S.deudas.filter(d => d.saldo > 0 && d.tasa > 0).sort((a, b) => b.tasa - a.tasa)[0];
            const consejo = k.libre < 1 ? '' : S.reserva === null || S.reserva < S.tipico.salidas ? ' Antes de gastarlo, guarde una parte para emergencias.' : cara ? ' También puede usar una parte para adelantar pagos de <strong>' + esc(cara.nombre) + '</strong>.' : '';
            h += '<div class="alert alert-' + (k.libre < 1 ? 'warning' : 'success') + ' py-2 px-3 small mt-2 mb-0">' + (k.libre < 1 ? 'Le alcanza hasta el ' + fecha(k.hasta) + ', pero sin dinero libre para algo más.'
                : 'Puede gastar hasta <strong>' + dinero(k.libre) + '</strong> sin quedarse corto hasta el ' + fecha(k.hasta) + ', aparte de lo que ya tiene previsto.' + consejo) + '</div>';
        }
        return tarjeta(TIT_CUENTAS, h, abrir('Actualizar'));
    }
    const filasCuentas = () => [...$('mfCuentasFilas').querySelectorAll('.mf-cuenta')];
    const valCuenta = (f, k) => f.querySelector('[data-cta="' + k + '"]');
    function agregarCuenta(x) {
        const f = $('mfCuentaFila').content.firstElementChild.cloneNode(true);
        f.dataset.id = x ? x.id : 0;
        valCuenta(f, 'nombre').value = x ? x.nombre : '';
        valCuenta(f, 'uso').value = x ? x.uso : 'diario';
        valCuenta(f, 'saldo').value = x ? x.saldo : '';
        $('mfCuentasFilas').append(f);
        if (x && x.id && !C.perm.eliminar) f.querySelector('[data-mf]').classList.add('d-none');
    }
    const totalCuentas = () => { $('mfCuentasTotal').textContent = dinero(filasCuentas().reduce((a, f) => a + (parseFloat(valCuenta(f, 'saldo').value) || 0), 0)); };
    function abrirCuentas() {
        nuevoToken();
        $('mfCuentasFilas').replaceChildren();
        const l = S.cuentas ? S.cuentas.lista : [], k = conSaldo();
        l.length ? l.forEach(agregarCuenta) : agregarCuenta();
        $('mfCuentasNota').textContent = k && Math.abs(k.movido) >= 0.01 ? 'Según lo que anotó desde el ' + fecha(k.fecha) + ', hoy debería tener ' + dinero(k.disponible) + ' para gastar. Escriba lo que tiene de verdad.' : '';
        totalCuentas();
        modal('mfModalCuentas').show();
    }
    async function guardarCuentas() {
        const cuentas = JSON.stringify(filasCuentas().map(f => ({ id: Number(f.dataset.id), nombre: valCuenta(f, 'nombre').value, uso: valCuenta(f, 'uso').value, saldo: valCuenta(f, 'saldo').value })));
        const j = await guardar('guardarCuentasAjax', { cuentas, token_guardado: token }, 'mfModalCuentas', 'Saldos actualizados');
        const d = j ? j.diferencia : null;
        if (d === null || d === undefined || Math.abs(d) < 1) return;
        const tipo = d < 0 ? 'gasto' : 'ingreso';
        const r = await Swal.fire({ icon: 'info', titleText: 'Tiene ' + dinero(Math.abs(d)) + (d < 0 ? ' menos' : ' más') + ' de lo esperado', text: 'Quizás falta anotar un ' + tipo + '. Si lo anota ahora, sus saldos no cambian.',
            showCancelButton: true, confirmButtonText: 'Anotar el ' + tipo, cancelButtonText: 'Dejarlo así' });
        if (!r.isConfirmed) return;
        abrirMov(tipo, null, null);
        campo('mfMovForm', 'ya_en_saldo').value = 1;
        $('mfMovMonto').value = Math.abs(d).toFixed(2);
        $('mfMovRepetirCaja').classList.add('d-none');
        $('mfMovFecha').max = C.hoy;
    }

    function pintarSituacion() {
        const caja = $('mfPane-situacion');
        if (S.vacio) {
            caja.innerHTML = '<div class="card border-0 shadow-sm rounded-3"><div class="card-body text-center py-5"><i class="bi bi-wallet2 fs-3 text-success"></i><h6 class="fw-bold mt-3">Empiece hoy, sin configurar nada</h6>'
                + '<p class="text-muted mb-3">Anote lo que recibe y lo que gasta. Con cada registro, el sistema recalcula cómo está y qué puede mejorar.</p>'
                + (C.perm.crear ? '<button type="button" class="btn btn-success btn-sm px-3 me-2 shadow-sm" data-mf="nuevo" data-tipo="ingreso"><i class="bi bi-plus-lg me-1"></i>Ingreso</button><button type="button" class="btn btn-danger btn-sm px-3 shadow-sm" data-mf="nuevo" data-tipo="gasto"><i class="bi bi-plus-lg me-1"></i>Gasto</button>' : '')
                + '<p class="small text-muted mt-3 mb-0"><i class="bi bi-lock-fill me-1"></i>Solo usted ve esta información.</p></div></div>';
            return;
        }
        const reserva = '<div class="d-flex justify-content-between align-items-center gap-2"><div class="small">' + (S.reserva === null
            ? 'Díganos cuánto tiene guardado y lo tomaremos en cuenta.' : 'Tiene <strong>' + dinero(S.reserva) + '</strong> para emergencias.') + '</div>'
            + (C.perm.crear ? '<button type="button" class="btn btn-outline-secondary btn-sm py-0" data-mf="reserva">' + (S.reserva === null ? 'Anotar' : 'Cambiar') + '</button>' : '') + '</div>';
        const hist = S.historia.length > 1 ? tarjetaTabla('<i class="bi bi-calendar3 me-2 text-primary"></i>Cómo le ha ido', TABLA + '<tr><th>Mes</th><th class="text-end">Entró</th><th class="text-end">Salió</th><th class="text-end">Resultado</th></tr></thead><tbody>'
            + S.historia.slice().reverse().map(h => '<tr><td>' + mesTxt(h.periodo) + (h.periodo === P ? ' <span class="text-muted">(en curso)</span>' : '') + '</td><td class="mfin-num">' + dinero(h.ingresos) + '</td><td class="mfin-num">' + dinero(h.salidas)
                + '</td><td class="mfin-num fw-bold text-' + (h.resultado < 0 ? 'danger' : 'success') + '">' + dinero(h.resultado) + '</td></tr>').join('') + '</tbody></table>') : '';
        const luego = pintarPendientes(false);
        document.querySelectorAll('.tooltip').forEach(t => t.remove());   // el del gráfico que se va a repintar
        caja.innerHTML = pintarRecomendado() + pintarAtender() + pintarAvisos() + '<div class="row g-3"><div class="col-lg-7">' + tarjeta('<i class="bi bi-speedometer2 me-2 text-primary"></i>Cómo está hoy', pintarSemaforo()) + tarjeta('<i class="bi bi-calendar-check me-2 text-primary"></i>Su mes: ' + mesTxt(S.mes.periodo), pintarMes(), '<button type="button" class="btn btn-outline-primary btn-sm py-0" data-mf="ver-mes" data-p="' + P + '">Ver detalle</button>') + pintarFuturo() + hist + '</div><div class="col-lg-5">' + ($('mfModalCuentas') ? pintarCuentas() : '')
            + (luego ? tarjeta('<i class="bi bi-bell me-2 text-primary"></i>Por confirmar más adelante', luego) : '') + pintarSugeridos() + pintarPorCobrar() + ($('mfModalCuentas') ? '' : tarjeta('<i class="bi bi-piggy-bank me-2 text-success"></i>Ahorros', reserva)) + '</div></div>';
    }

    // ── Recordatorios ──
    const ICONO_REC = { facturar: 'bi-receipt', cobrar: 'bi-arrow-down-circle', pagar: 'bi-arrow-up-circle', otro: 'bi-pin-angle' };
    const VERBO_REC = { facturar: 'Facturar', cobrar: 'Cobrar', pagar: 'Pagar', otro: '' };
    const cuandoRec = x => (x.vencido ? '<span class="text-danger">Venció el ' + fecha(x.fecha) + '</span>' : x.fecha === C.hoy ? '<span class="text-danger fw-bold">Hoy</span>' : fecha(x.fecha))
        + (x.recordar_desde && x.recordar_desde > C.hoy ? ' <span class="text-muted">· Se lo recordamos el ' + fecha(x.recordar_desde) + '</span>' : '');
    const queRec = x => '<div class="fw-medium"><i class="bi ' + ICONO_REC[x.tipo] + ' me-1 text-muted"></i>' + (VERBO_REC[x.tipo] ? VERBO_REC[x.tipo] + ': ' : '') + esc(x.titulo) + '</div>' + (x.a_quien ? '<div class="text-muted">' + esc(x.a_quien) + '</div>' : '');
    const botonesRec = x => C.perm.crear ? '<div class="d-inline-flex gap-1"><button type="button" class="btn btn-outline-primary btn-sm py-0" data-mf="hecho-rec" data-id="' + x.id + '">Hecho</button>'
        + (x.avisa ? '<button type="button" class="btn btn-outline-secondary btn-sm py-0" data-mf="posponer-rec" data-id="' + x.id + '" title="Recordar después" aria-label="Recordar después"><i class="bi bi-clock-history"></i></button>' : '') + '</div>' : '';

    /** Todo lo que cuenta el ícono de la barra, en una sola tarjeta: por confirmar, recordatorios y ventas vencidas. */
    function pintarAtender() {
        const l = S.recordatorios.filter(x => x.avisa), v = S.atender.find(x => x.que === 'ventas');
        if (!S.atender.length) return '';
        return tarjeta('<i class="bi bi-bell-fill me-2 text-danger"></i>Para atender hoy <span class="badge rounded-pill bg-danger ms-1">' + S.atender.length + '</span>', pintarPendientes(true)
            + (v ? '<div class="d-flex justify-content-between align-items-center gap-2 py-2 border-bottom"><div class="small"><div class="fw-medium"><i class="bi ' + esc(v.icono) + ' me-1 text-muted"></i>' + esc(v.nombre) + '</div><div class="text-muted">' + esc(v.texto) + '. Deja de avisar cuando las cobre en CaMaGaRe.</div></div><div class="d-flex align-items-center gap-2"><span class="mfin-num fw-bold text-success">' + dinero(v.monto) + '</span><button type="button" class="btn btn-outline-primary btn-sm py-0 text-nowrap" data-mf="quienes-deben">Ver quiénes</button></div></div>' : '')
            + l.map(x => '<div class="d-flex justify-content-between align-items-center gap-2 py-2 border-bottom"><div class="small">' + queRec(x) + '<div class="text-muted">' + cuandoRec(x) + '</div></div><div class="d-flex align-items-center gap-2">'
            + (x.monto !== null ? '<span class="mfin-num fw-bold text-' + (x.tipo === 'cobrar' ? 'success' : 'body') + '">' + dinero(x.monto) + '</span>' : '') + botonesRec(x) + '</div></div>').join('')
            + (S.por_cobrar_recordado ? '<div class="form-text mb-0">Por cobrar hasta fin de mes: ' + dinero(S.por_cobrar_recordado) + '. No cuenta como dinero disponible hasta que lo cobre.</div>' : ''));
    }

    function pintarRecordatorios() {
        const caja = $('mfPane-recordatorios');
        if (!caja) return;
        const l = S.recordatorios, a = S.aviso_correo, nuevo = C.perm.crear ? '<button type="button" class="btn btn-primary btn-sm shadow-sm" data-mf="nuevo-rec"><i class="bi bi-plus-lg me-1"></i>Agregar</button>' : '';
        const titulo = '<i class="bi bi-alarm me-2 text-primary"></i>Mis recordatorios';
        const lista = !l.length ? tarjeta(titulo, '<p class="text-muted text-center py-3 mb-0">Anote a quién debe facturar, cobrar o pagar, y le avisamos ese día.</p>', nuevo)
            : tarjetaTabla(titulo, TABLA + '<tr><th>Qué</th><th>Cuándo</th><th>Se repite</th><th class="text-end">Valor</th><th></th></tr></thead><tbody>'
                + l.map(x => '<tr class="mfin-fila" tabindex="0" data-mf="abrir-rec" data-id="' + x.id + '"><td>' + queRec(x) + '</td><td>' + cuandoRec(x) + '</td><td>' + esc(C.repite[x.repite]) + '</td><td class="mfin-num">' + (x.monto !== null ? dinero(x.monto) : '') + '</td><td class="text-end">' + botonesRec(x) + '</td></tr>').join('')
                + '</tbody></table>', { extra: nuevo, pie: 'Lo que debe pagar este mes ya está restado en «Mi situación». Lo que le deben no se suma hasta que lo cobre.' });
        const correo = tarjeta('<i class="bi bi-envelope me-2 text-primary"></i>Aviso por correo', '<div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="mfAvisoCorreo"' + (a.activo ? ' checked' : '') + '><label class="form-check-label small" for="mfAvisoCorreo">Enviarme un correo los días que tenga algo pendiente</label></div>'
            + '<div class="form-text mb-0">' + (a.correo ? 'Llega en la mañana a ' + esc(a.correo) + ', desde el día siguiente de activarlo. ' : '') + 'Solo dice cuántos avisos tiene, sin nombres ni valores.</div>')
            + tarjeta('<i class="bi bi-info-circle me-2 text-primary"></i>No hace falta anotar todo', '<p class="small mb-0">Sus cuotas, lo que se repite cada mes y lo que tiene enlazado ya entran en los avisos. Si les crea un recordatorio, se contarían dos veces.</p>');
        caja.innerHTML = '<div class="row g-3"><div class="col-lg-8">' + lista + '</div><div class="col-lg-4">' + correo + '</div></div>';
    }

    // ── Deudas ──
    const ETAPAS = {
        frenar: ['Primero, deje de endeudarse', 'Hoy gasta más de lo que gana. No tome otra deuda y baje gastos con los valores sugeridos de «Mi situación».'],
        cumplir: ['Negocie antes de atrasarse', 'Ni bajando gastos le alcanza para todas las cuotas. Cubra primero lo esencial (vivienda, comida, salud) y pida ampliar el plazo de sus deudas antes de dejar de pagar.'],
        proteger: ['Junte un pequeño ahorro primero', 'Le queda algo cada mes. Guarde el equivalente a un mes de gastos, para que un imprevisto no lo devuelva a la tarjeta. Si ya lo tiene, anótelo en «Mis cuentas».'],
        atacar: ['Es momento de atacar sus deudas', 'Ponga lo que le sobra en una sola deuda. Al terminarla, pase toda su cuota a la siguiente.']
    };

    function pintarPlan(plan) {
        const o = plan.opciones, act = o.actual, una = o.interes.orden.length === 1, con = plan.extra > 0;
        const col = [['actual', 'Como paga hoy']].concat(!con ? [] : una ? [['interes', 'Con ' + dinero(plan.extra) + ' más']] : [['interes', 'Primero la de más interés'], ['saldo', 'Primero la más pequeña']]);
        const celda = (k, f) => col.map(c => '<td class="mfin-num">' + f(o[c[0]]) + '</td>').join('');
        let msg = '';
        if (con && o.interes.meses !== null) {
            if (act.meses === null) msg = 'Como paga hoy no terminaría nunca. Con ' + dinero(plan.extra) + ' más al mes termina en ' + meses(o.interes.meses) + '.';
            else msg = 'Con ' + dinero(plan.extra) + ' más al mes termina ' + meses(act.meses - o.interes.meses) + ' antes' + (act.interes - o.interes.interes >= 0.01 ? ' y ahorra ' + dinero(act.interes - o.interes.interes) + ' en intereses.' : '.');
            if (!una && o.saldo.meses !== null) {
                const dif = o.saldo.interes - o.interes.interes;
                msg += ' Empiece por <strong>' + esc(o.interes.orden[0]) + '</strong>.' + (o.interes.orden[0] !== o.saldo.orden[0]
                    ? ' Si prefiere ver resultados pronto, empiece por <strong>' + esc(o.saldo.orden[0]) + '</strong>' + (dif > 0 ? ': le cuesta ' + dinero(dif) + ' más.' : '.') : '');
            }
        }
        return '<div class="d-flex align-items-center gap-2 mb-2 small"><label for="mfExtra">Si paga cada mes</label><div class="input-group input-group-sm" style="width:130px;"><span class="input-group-text">$</span><input id="mfExtra" type="number" min="0" step="1" inputmode="decimal" class="form-control" value="' + plan.extra + '"></div><span>adicionales:</span></div>'
            + '<div class="mfin-scroll border rounded mb-2">' + TABLA + '<tr><th></th>' + col.map(c => '<th class="text-end">' + c[1] + '</th>').join('') + '</tr></thead><tbody>'
            + '<tr><td>Termina en</td>' + celda('meses', x => x.meses === null ? 'Nunca' : meses(x.meses)) + '</tr><tr><td>' + (plan.sin_tasa.length ? 'Interés que se suma' : 'Interés total') + '</td>' + celda('interes', x => x.interes === null ? '—' : dinero(x.interes)) + '</tr>'
            + (una ? '' : '<tr><td>Primera que termina</td>' + celda('primera', x => x.primera ? esc(x.primera.nombre) + ' (mes ' + x.primera.mes + ')' : '—') + '</tr>') + '</tbody></table></div>'
            + (msg ? '<p class="small mb-1">' + msg + '</p>' : '') + '<p class="small text-muted mb-0">Es una estimación: supone que las tasas no cambian y que no compra más con las tarjetas.' + (plan.sin_tasa.length ? ' En las deudas sin interés anotado, se toma que lo que debe ya lo incluye.' : '') + '</p>';
    }

    const interesMes = (saldo, tasa) => saldo * (tasa || 0) / 1200;
    /** Por qué no se puede decir cuándo termina, con los valores para que la persona vea cuál revisar. */
    function sinFin(d) {
        const i = interesMes(d.saldo, d.tasa) + d.seguros;
        return d.cuota <= i + 0.005 ? '<div class="text-danger fw-medium">Revise los datos</div><div class="text-muted text-wrap" style="min-width:150px;">El interés' + (d.seguros > 0 ? ' y los seguros serían ' : ' sería ') + dinero(i) + ' al mes y paga ' + dinero(d.cuota) + '</div>'
            : '<span class="text-danger">En más de 50 años</span>';
    }

    function pintarDeudas() {
        const tituloDeudas = '<i class="bi bi-credit-card me-2 text-primary"></i>Préstamos, tarjetas y compras a cuotas';
        const vivas = S.deudas.filter(d => d.saldo > 0), nueva = C.perm.crear ? '<button type="button" class="btn btn-primary btn-sm py-0" data-mf="nueva-deuda"><i class="bi bi-plus-lg me-1"></i>Agregar</button>' : '';
        const f = S.deudas.map(d => '<tr class="mfin-fila" role="button" tabindex="0" data-mf="editar-deuda" data-id="' + d.id + '"><td><div class="fw-medium">' + esc(d.nombre) + '</div><div class="text-muted">' + esc(C.tiposDeuda[d.tipo]) + '</div>' + (d.pagado_mes ? '<div class="text-success"><i class="bi bi-check-circle me-1"></i>Pagado este mes</div>' : '') + '</td><td class="mfin-num fw-bold">' + dinero(d.saldo) + '</td><td class="mfin-num">'
            + dinero(d.cuota) + '</td><td class="mfin-num">' + (d.tasa === null ? '<span class="text-muted" title="Lo que debe ya incluye el interés">Incluido</span>' : num(d.tasa, 2) + ' %') + '</td><td class="text-nowrap">' + (d.saldo <= 0 ? '<span class="text-success">Sin deuda</span>' : d.meses === null ? sinFin(d) : mesTxt(d.termina))
            + '</td><td class="text-end">' + (d.saldo > 0 && C.perm.crear ? '<button type="button" class="btn btn-outline-primary btn-sm py-0" data-mf="pagar" data-id="' + d.id + '">' + (d.pagado_mes ? 'Abonar' : 'Marcar pagado') + '</button>' : '') + '</td></tr>').join('');
        $('mfPane-deudas').innerHTML = '<div class="row g-3"><div class="col-lg-7">' + (S.deudas.length
            ? tarjetaTabla(tituloDeudas, TABLA + '<tr><th>Deuda</th><th class="text-end">Debe</th><th class="text-end">Paga al mes</th><th class="text-end">Interés anual</th><th>Termina</th><th></th></tr></thead><tbody>' + f + '</tbody>'
                + (vivas.length > 1 ? '<tfoot class="table-light"><tr class="fw-bold"><td>Total</td><td class="mfin-num">' + dinero(S.plan.total) + '</td><td class="mfin-num">' + dinero(vivas.reduce((a, d) => a + d.cuota, 0)) + '</td><td colspan="3"></td></tr></tfoot>' : '') + '</table>', { extra: nueva })
            : tarjeta(tituloDeudas, '<p class="text-muted text-center py-3 mb-0">No ha anotado deudas. Si tiene un préstamo o una tarjeta, agréguelo para saber cuándo termina y cuál pagar primero.</p>', nueva)) + '</div><div class="col-lg-5">'
            + (S.etapa ? tarjeta('<i class="bi bi-signpost me-2 text-primary"></i>Su siguiente paso', '<div class="fw-bold mb-1">' + ETAPAS[S.etapa][0] + '</div><div class="small">' + ETAPAS[S.etapa][1] + '</div>') : '')
            + (vivas.length ? tarjeta('<i class="bi bi-trophy me-2 text-warning"></i>Cómo terminar antes', '<div id="mfPlan">' + pintarPlan(S.plan) + '</div>', vivas.length > 1 ? '<button type="button" class="btn btn-outline-primary btn-sm py-0" data-mf="probar-unir">¿Me conviene unirlas?</button>' : '') : '') + '</div></div>';
    }

    // ── Próximos meses ──
    let alcance = 6, ideasListas = false;
    function pintarProximos() {
        const p = S.proximos, caja = $('mfProximos'), titulo = '<i class="bi bi-graph-up me-2 text-primary"></i>Próximos meses';
        if (!p) {
            caja.innerHTML = tarjeta(titulo, '<p class="text-muted text-center py-3 mb-0">Anote al menos un ingreso y sus gastos para ver los próximos meses.</p>');
            return;
        }
        const ms = p.meses.slice(0, alcance), fin = ms[ms.length - 1], ahorro = S.tiene !== null;
        const cobrar = S.por_cobrar.meses, pagar = S.por_pagar_enlazado.meses, hayC = ms.some(m => cobrar[m.periodo]), hayP = ms.some(m => pagar[m.periodo]);
        const sin = p.sin_dinero && p.sin_dinero <= fin.periodo ? p.sin_dinero : null;
        const res = fin.acumulado < 0 ? 'Si sigue igual, en ' + meses(alcance) + ' le faltarían <strong class="text-danger">' + dinero(-fin.acumulado) + '</strong>.' : 'Si sigue igual, en ' + meses(alcance) + ' tendría <strong class="text-success">' + dinero(fin.acumulado) + '</strong>' + (ahorro ? ', contando lo que tiene hoy.' : '.');
        const f = ms.map(m => '<tr><td class="text-nowrap">' + botonMes(m.periodo) + (m.terminan.length ? '<div class="text-success"><i class="bi bi-check-circle me-1"></i>Termina ' + m.terminan.map(esc).join(', ') + '</div>' : '') + '</td><td class="mfin-num">' + dinero(m.ingreso) + '</td><td class="mfin-num">' + dinero(m.gastos) + '</td><td class="mfin-num">' + dinero(m.cuotas)
            + '</td><td class="mfin-num text-' + (m.resultado < 0 ? 'danger' : 'success') + '">' + dinero(m.resultado) + '</td><td class="mfin-num fw-bold text-' + (m.acumulado < 0 ? 'danger' : 'body') + '">' + dinero(m.acumulado) + '</td>'
            + (hayC ? '<td class="mfin-num text-muted">' + (cobrar[m.periodo] ? dinero(cobrar[m.periodo]) : '') + '</td>' : '') + (hayP ? '<td class="mfin-num text-muted">' + (pagar[m.periodo] ? dinero(pagar[m.periodo]) : '') + '</td>' : '') + '</tr>').join('');
        caja.innerHTML = tarjetaTabla(titulo, TABLA + '<tr><th>Mes</th><th class="text-end">Entra</th><th class="text-end">Gasta</th><th class="text-end">Cuotas</th><th class="text-end">Le queda</th><th class="text-end">Acumulado</th>' + (hayC ? '<th class="text-end">Por cobrar</th>' : '') + (hayP ? '<th class="text-end">Compras por pagar</th>' : '') + '</tr></thead><tbody>' + f + '</tbody></table>', {
            antes: res + (sin && ahorro && S.tiene > 0 ? ' Lo que tiene se acabaría en <strong>' + mesTxt(sin) + '</strong>.' : '') + (S.preliminar ? ' <span class="text-muted">Es preliminar: mejora cuando complete un mes.</span>' : ''),
            pie: 'Repite un mes normal suyo' + notaFijo() + ', suma los pagos de sus recordatorios y descuenta cada deuda hasta que termina. Presione un mes para ver el detalle.' + (hayC || hayP ? ' Lo pendiente de cobrar y pagar es solo de referencia: ya está representado en sus promedios.' : ''),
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
            + '<div id="mfEmpresas">' + lista + '</div>' + (opcionIva('mfIvaEnlaces') ? '<div class="border-top pt-1 mt-3">' + opcionIva('mfIvaEnlaces') + '<div class="form-text mb-0">' + notaIva() + '</div></div>' : '')) + '</div><div class="col-lg-5">'
            + tarjeta('<i class="bi bi-cash-coin me-2 text-success"></i>Rol de pagos', rol || '<p class="small text-muted mb-0">No encontramos un empleado activo con su cédula. Anote su sueldo como ingreso y en «¿Se repite?» elija «Cada mes» o «Cada quincena».</p>') + '</div></div>';
    }

    /** Escribe un cambio de enlace y vuelve a pintar todo lo que depende de él. */
    async function enlazar(accion, datos, ok) {
        const bien = await guardar(accion, datos, null, ok);
        enlacesListos = false;
        await cargarEnlaces();
        return bien;
    }

    // Ventana «Revisar»: primero los meses; al abrir uno, o al buscar, los documentos.
    let docsDe = null, turnoDocs = 0, docs = [], mesesDocs = [], mesDoc = '', fijosDocs = null;
    const fuenteDocs = () => ({ tipo: docsDe.tipo, id_empresa: docsDe.id_empresa });
    const casilla = (datos, titulo, marcada) => '<input type="checkbox" class="form-check-input" ' + datos + ' aria-label="' + esc(titulo) + '" title="' + esc(titulo) + '"' + (marcada ? ' checked' : '') + (C.perm.crear ? '' : ' disabled') + '>';
    const tablaDocs = (titulos, filas, vacio) => '<div class="mfin-scroll border rounded">' + TABLA + '<tr>' + titulos + '</tr></thead><tbody>' + (filas || '<tr><td colspan="6" class="text-center py-5 text-muted">' + vacio + '</td></tr>') + '</tbody></table></div>';
    const siempreDoc = (d, i) => d.fijo ? ' · <span class="text-primary"><i class="bi bi-pin-angle-fill me-1"></i>Siempre se cuenta</span>'
        : fijosDocs && d.id_tercero && C.perm.crear ? ' · <button type="button" class="btn btn-link btn-sm p-0 align-baseline" style="font-size:inherit" data-mf="fijar-enl" data-i="' + i + '"><i class="bi bi-pin-angle me-1"></i>Contar siempre</button>' : '';
    let colaDocs = Promise.resolve(), enColaDocs = 0, recargarDocs = false;
    /** Guarda cada casilla en el orden en que se tocó, sin perder las que se tocan mientras se guarda otra. */
    function guardarDoc(accion, datos, recargar) {
        enColaDocs++;
        recargarDocs = recargarDocs || recargar;
        if (recargar) turnoDocs++;   // una lista pedida antes de este clic ya no vale
        colaDocs = colaDocs.then(() => pedir(accion, datos)).then(() => true, e => { recargarDocs = true; falla(e); return false; }).then(ok => {
            if (--enColaDocs) return;
            if (ok) listo('Guardado');
            if (recargarDocs) listarDocs();
            recargarDocs = false;
            document.dispatchEvent(new Event('cmg:contadores'));
            cargarSituacion();
            listar(pagina);
        });
    }
    async function listarDocs() {
        const n = ++turnoDocs, b = $('mfDocsBuscar').value.trim(), caja = $('mfDocsLista');
        try {
            const j = b || mesDoc ? await pedir('documentosAjax', { ...fuenteDocs(), b, mes: mesDoc }) : await pedir('mesesDocumentosAjax', fuenteDocs());
            if (n !== turnoDocs) return;
            const venta = docsDe.tipo === 'ventas', regla = 'Cada ' + (venta ? 'cobro' : 'pago') + ' suma en el mes en que se hizo, desde el ' + fecha(docsDe.desde) + '.';
            if (!b && !mesDoc) {
                mesesDocs = j.rows;
                fijosDocs = j.fijos;
                const siempre = !fijosDocs ? '' : '<div class="small mb-2"><i class="bi bi-pin-angle-fill me-1 text-primary"></i><strong>Siempre se cuentan:</strong> ' + (fijosDocs.map(f => '<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 me-1 mb-1 text-wrap">' + esc(f.nombre)
                    + (C.perm.crear ? ' <button type="button" class="btn btn-link btn-sm p-0 ms-1 align-baseline" data-mf="quitar-fijo-enl" data-id="' + f.id + '" title="Dejar de contar siempre" aria-label="Dejar de contar siempre a ' + esc(f.nombre) + '"><i class="bi bi-x-lg"></i></button>' : '') + '</span>').join('')
                    || '<span class="text-muted">ninguno. Abra un mes o busque ' + (venta ? 'al cliente' : 'al proveedor') + ' y presione «Contar siempre».</span>') + '</div>';
                caja.innerHTML = siempre + tablaDocs('<th>Contar</th><th>Mes de emisión</th><th class="text-end">Documentos</th><th class="text-end">Total</th><th class="text-end">Se cuenta</th><th></th>', mesesDocs.map(m =>
                    '<tr class="mfin-fila" data-mf="mes-docs" data-mes="' + m.mes + '"><td data-mf="casilla">' + casilla('data-doc-mes="' + m.mes + '"', (m.marcados ? 'No contar nada de ' : 'Contar todo ') + mesTxt(m.mes), m.marcados > 0) + '</td><td class="text-capitalize fw-medium">' + mesTxt(m.mes) + '</td><td class="mfin-num">' + m.marcados + ' de ' + m.n
                    + '</td><td class="mfin-num">' + dinero(m.total) + '</td><td class="mfin-num">' + dinero(m.contado) + '</td><td class="text-end"><button type="button" class="btn btn-outline-primary btn-sm py-0" data-mf="mes-docs" data-mes="' + m.mes + '">Ver</button></td></tr>').join(''), 'No hay documentos en los últimos meses.');
                $('mfDocsNota').textContent = 'Marque un mes para contar todos sus documentos y desmárquelo para no contar ninguno. Si dice «3 de 5», se cuentan solo algunos: ábralo para elegir uno por uno. ' + regla;
                return;
            }
            docs = j.rows;
            const cats = categorias.filter(c => c.tipo === (venta ? 'ingreso' : 'gasto')), sirven = d => cats.filter(c => !c.oculta || c.id == d.id_categoria), no = C.perm.crear ? '' : ' disabled';
            const m = mesDoc ? mesesDocs.find(x => x.mes === mesDoc) : null;
            caja.innerHTML = '<div class="d-flex align-items-center gap-2 mb-2"><button type="button" class="btn btn-outline-secondary btn-sm" data-mf="mes-docs" data-mes=""><i class="bi bi-arrow-left me-1"></i>Meses</button><span class="mfin-titulo text-capitalize">' + (mesDoc ? mesTxt(mesDoc) : 'Todos los meses') + '</span></div>'
                + tablaDocs('<th>Contar</th><th>Fecha</th><th>Documento</th><th class="text-end">Total</th><th>Categoría</th>', docs.map((d, i) => '<tr><td>' + casilla('data-doc="incluido" data-i="' + i + '"', 'Contar este documento', d.incluido) + '</td><td class="text-nowrap">' + fecha(d.fecha) + '</td><td>' + esc(d.nombre) + '<div class="text-muted">' + esc(d.numero) + siempreDoc(d, i) + '</div></td><td class="mfin-num">' + dinero(d.total)
                + '</td><td><select class="form-select form-select-sm shadow-none" data-doc="id_categoria" data-i="' + i + '" aria-label="Categoría"' + no + '>' + sirven(d).map(c => '<option value="' + c.id + '"' + (c.id == d.id_categoria ? ' selected' : '') + '>' + esc(c.nombre) + '</option>').join('') + '</select></td></tr>').join(''), 'No se encontraron documentos.');
            const corte = mesDoc ? (!b && m && m.n > docs.length ? 'Se muestran los ' + docs.length + ' más recientes de ' + m.n + '. ' : '') : (docs.length >= 60 ? 'Se muestran los 60 más recientes. ' : '');
            $('mfDocsNota').textContent = corte + regla;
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
    /** Cómo va ese fijo en el mes actual, o el botón para marcarlo. */
    function esteMes(x, i) {
        const entra = x.tipo === 'ingreso';
        if (x.desde > P) return x.desde === mesSiguiente(P + '-01').slice(0, 7) && C.perm.actualizar
            ? '<button type="button" class="btn btn-outline-secondary btn-sm py-0" data-mf="incluir-fijo" data-i="' + i + '" title="Empieza el próximo mes. Presione para contarlo también en este">Incluir este mes</button>' : '<span class="text-muted">Todavía no</span>';
        if (x.este_mes === null) return C.perm.crear ? '<button type="button" class="btn btn-outline-primary btn-sm py-0" data-mf="pagar-fijo" data-i="' + i + '">Marcar ' + (entra ? 'recibido' : 'pagado') + '</button>' : '<span class="text-muted">Pendiente</span>';
        return Number(x.este_mes) > 0 ? '<span class="text-success"><i class="bi bi-check-circle me-1"></i>' + (entra ? 'Recibido' : 'Pagado') + '</span>' : '<span class="text-muted">Este mes no</span>';
    }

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
                    + esc(r.categoria) + (r.id_fijo ? ' <i class="bi bi-arrow-repeat text-muted" title="Se repite cada mes"></i>' : '') + (r.origen ? ' <i class="bi bi-link-45deg text-primary" title="Enlazado desde CaMaGaRe"></i>' : '') + '</td><td data-col="descripcion" class="text-truncate" style="max-width:260px;">' + esc(omitido ? 'Este mes no' : r.descripcion) + '</td><td data-col="proviene" class="text-truncate' + (r.origen ? '' : ' text-muted') + '" style="max-width:240px;" title="' + esc(r.proviene) + '">' + esc(r.proviene) + '</td><td data-col="tarjeta">' + esc(r.tarjeta) + '</td><td class="mfin-num fw-medium text-' + (r.tipo === 'ingreso' ? 'success' : 'body') + '" data-col="monto">' + (r.tipo === 'ingreso' ? '' : '-') + dinero(parseFloat(r.monto)) + '</td></tr>';
            }).join('') || '<tr><td colspan="7" class="text-center text-muted py-5"><i class="bi bi-inbox fs-3 d-block mb-2"></i>No se encontraron movimientos.</td></tr>';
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
            $('mfFijos').innerHTML = fijos.map((x, i) => '<tr' + (C.perm.actualizar ? ' class="mfin-fila" role="button" tabindex="0" data-mf="abrir-fijo" data-i="' + i + '"' : '') + '><td><i class="bi ' + esc(x.icono) + ' me-1 text-muted"></i>' + esc(x.descripcion || x.categoria) + (x.tarjeta ? ' <span class="text-muted">· ' + esc(x.tarjeta) + '</span>' : '') + (x.desde > C.hoy.slice(0, 7) ? ' <span class="badge bg-light text-muted border">Desde ' + mesTxt(x.desde) + '</span>' : '') + (x.hasta ? ' <span class="badge bg-light text-muted border">Hasta ' + mesTxt(x.hasta) + '</span>' : '')
                + '</td><td>' + insignia(x.tipo) + '</td><td>' + x.dia + '</td><td class="mfin-num fw-medium text-' + (x.tipo === 'ingreso' ? 'success' : 'body') + '">' + (x.tipo === 'ingreso' ? '' : '-') + dinero(parseFloat(x.monto)) + '</td><td class="text-nowrap">' + esteMes(x, i) + '</td>' + (C.perm.eliminar ? '<td class="text-end"><button type="button" class="btn btn-outline-danger btn-sm py-0" data-mf="eliminar-fijo" data-i="' + i + '" title="Eliminar" aria-label="Eliminar ' + esc(x.descripcion || x.categoria) + '"><i class="bi bi-trash3"></i></button></td>' : '') + '</tr>').join('');
        } catch (e) {
            if (n === turnoLista) $('mfFilas').innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">' + esc(e.message) + '</td></tr>';
        }
    }

    // ── Formularios ──
    const campo = (f, n) => $(f).elements.namedItem(n);
    function opcionesCategoria(tipo, valor) {
        $('mfMovCat').innerHTML = '<option value="">Elija…</option>' + categorias.filter(c => c.tipo === tipo && (!c.oculta || c.id == valor)).map(c => '<option value="' + c.id + '">' + esc(c.nombre) + '</option>').join('')
            + (C.perm.crear ? '<option value="nueva">+ Otra categoría…</option>' : '') + (C.personalizar ? '<option value="personalizar">Personalizar opciones…</option>' : '');
        $('mfMovCat').value = valor || '';
        $('mfCatNueva').classList.add('d-none');
        $('mfCatClaseCaja').classList.toggle('d-none', tipo !== 'gasto');
    }

    // ── Opciones de gastos e ingresos ──
    let cats = [], catTipo = 'gasto';   // copia que se edita; se guarda completa con el botón Guardar
    const copiaCat = c => ({ ...c, cambio: false });
    function abrirCat(tipo) {
        cats = categorias.map(copiaCat);
        verCat(tipo);
        const el = $('mfModalCat');
        // Puede abrirse sobre el formulario de un gasto: app.css fija el mismo z-index para todos los modales.
        el.style.setProperty('z-index', '5080', 'important');
        modal('mfModalCat').show();
        const fondos = document.querySelectorAll('.modal-backdrop');
        if (fondos.length) fondos[fondos.length - 1].style.setProperty('z-index', '5075', 'important');
    }

    function verCat(tipo) {
        catTipo = tipo;
        const g = tipo === 'gasto';
        ['gasto', 'ingreso'].forEach(t => $('mfCatVer-' + t).classList.toggle('active', t === tipo));
        $('mfCatOtraClaseCaja')?.classList.toggle('d-none', !g);
        $('mfCatLista').innerHTML = '<div class="table-responsive"><table class="table table-sm align-middle small mb-0" data-sin-cabecera-fija><thead class="table-light"><tr><th>Usar</th><th>Nombre</th>' + (g ? '<th>Este gasto…</th>' : '') + '</tr></thead><tbody>'
            + cats.map((c, i) => c.tipo !== tipo ? '' : '<tr><td><input type="checkbox" class="form-check-input" data-cat="oculta" data-i="' + i + '"' + (c.oculta ? '' : ' checked') + ' aria-label="Usar ' + esc(c.nombre) + '"></td><td><div class="input-group input-group-sm"><span class="input-group-text"><i class="bi ' + esc(c.icono) + '"></i></span><input class="form-control" maxlength="60" data-cat="nombre" data-i="' + i + '" value="' + esc(c.nombre) + '" placeholder="' + esc(c.propia ? '' : c.original) + '" aria-label="Nombre"></div></td>'
                + (g ? '<td><select class="form-select form-select-sm" data-cat="clase" data-i="' + i + '" aria-label="Qué tanto puede bajarlo">' + Object.entries(C.clases).map(([k, t]) => '<option value="' + k + '"' + (k === c.clase ? ' selected' : '') + '>' + esc(t) + '</option>').join('') + '</select></td>' : '') + '</tr>').join('') + '</tbody></table></div>';
    }

    function catEditada(el) {
        const c = cats[el.dataset.i];
        c[el.dataset.cat] = el.dataset.cat === 'oculta' ? !el.checked : el.value;
        c.cambio = true;
    }

    /** Pone las opciones nuevas en el formulario abierto y en el filtro, sin perder lo elegido. */
    function usarCategorias(l) {
        categorias = l;
        if ($('mfModalMov')?.classList.contains('show')) opcionesCategoria(campo('mfMovForm', 'tipo').value, $('mfMovCat').value);
        const f = (C.filtros || []).find(x => x.key === 'categoria');
        if (f && Array.isArray(f.options)) f.options.splice(0, f.options.length, ...[...new Set(l.map(c => c.nombre))].map(n => ({ v: n, l: n })));
    }

    /** Qué ingreso es: el que ya recibió, el fijo o el que puede darse o no. '' = no se pregunta (gastos y ediciones). */
    const claseIngreso = () => $('mfMovClase').classList.contains('d-none') ? '' : ['fijo', 'puede'].find(k => $('mfMovClase-' + k)?.checked) || 'recibi';
    function ajustarClase() {
        const c = claseIngreso(), puede = c === 'puede', rep = $('mfMovRepetir'), f = $('mfMovFecha');
        $('mfMovClaseNota').textContent = { recibi: 'Un ingreso que ya tiene, como un servicio que le pagaron. Cuenta solo en su mes.', fijo: 'Lo que recibe siempre, como sueldo, honorarios o arriendo. Con esto calculamos si le alcanza.',
            puede: 'Algo que se puede dar o no. No se suma hasta que marque que ya lo recibió.' }[c] || '';
        $('mfMovFechaLbl').textContent = puede ? '¿Cuándo podría ser? *' : 'Fecha *';
        $('mfMovDescLbl').textContent = puede ? '¿Qué espera recibir? *' : 'Descripción';
        $('mfMovDesc').placeholder = puede ? 'Servicio para un cliente' : 'Opcional';
        $('mfMovDesc').required = puede;
        $('mfMovDesc').maxLength = puede ? 120 : 200;
        $('mfMovCatCaja').classList.toggle('d-none', puede);
        $('mfMovCat').required = !puede;
        if (puede) $('mfCatNueva').classList.add('d-none');
        rep.options[0].hidden = rep.options[0].disabled = c === 'fijo';
        if (!c) return;
        $('mfMovRepetirCaja').classList.toggle('d-none', c !== 'fijo');
        rep.value = c === 'fijo' ? rep.value || 'mes' : '';
        f.max = c === 'recibi' ? C.hoy : '';
        if (c === 'recibi' && f.value > C.hoy) f.value = C.hoy;
        if (c === 'fijo') ajustarFuturo();
    }

    /** clase: con cuál empieza un ingreso nuevo; null = no preguntarlo. */
    function abrirMov(tipo, r, clase = 'recibi') {
        const f = $('mfMovForm');
        f.reset();
        nuevoToken();
        campo('mfMovForm', 'id').value = r ? r.id : '';
        campo('mfMovForm', 'tipo').value = tipo;
        campo('mfMovForm', 'id_recordatorio').value = campo('mfMovForm', 'fecha_recordatorio').value = campo('mfMovForm', 'ya_en_saldo').value = '';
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
        $('mfMovFecha').max = r ? C.hoy : '';
        $('mfMovClase').classList.toggle('d-none', tipo !== 'ingreso' || !!r || clase === null);
        if (clase && $('mfMovClase-' + clase)) $('mfMovClase-' + clase).checked = true;
        ajustarClase();
        ajustarFuturo();
        $('mfMovEliminar')?.classList.toggle('d-none', !r);
        f.querySelector('[type=submit]').classList.toggle('d-none', !!r && !C.perm.actualizar);
        modal('mfModalMov').show();
    }

    /** Con fecha futura solo se puede programar algo que se repite. */
    const esFuturo = () => !$('mfMovFecha').max && $('mfMovFecha').value > C.hoy;
    function ajustarFuturo() {
        if (claseIngreso() === 'puede') return;
        const si = esFuturo(), rep = $('mfMovRepetir');
        if (si && !rep.value) rep.value = 'mes';
        const dia = Number($('mfMovFecha').value.slice(8)), [a, m] = $('mfMovFecha').value.split('-'), fin = dia > 15 && dia === new Date(a, m, 0).getDate();
        // Los mismos días que calcula el servidor (MisFinanzasCalculo::quincena).
        const otro = dia === 15 ? 'el último día' : fin ? 'el 15' : 'el ' + (dia < 15 ? dia + 15 : Math.min(15, dia - 15));
        const nota = !dia ? '' : rep.value === 'quincena' ? 'El valor es el de cada quincena. Se repite ' + (fin ? 'el último día' : 'el ' + dia) + ' y ' + otro + ' de cada mes. ' + (dia > 15 && $('mfMovFecha').value.slice(0, 7) === P ? 'La primera quincena de este mes saldrá en «Por confirmar»; si no le toca, presione la x. ' : '') : '';
        $('mfMovFuturo').classList.toggle('d-none', !si && !nota);
        $('mfMovFuturo').textContent = nota + (!si ? '' : 'Queda programado desde el ' + fecha($('mfMovFecha').value) + '. Todavía no se registra como ' + (campo('mfMovForm', 'tipo').value === 'ingreso' ? 'recibido' : 'pagado') + ': ese mes saldrá en «Por confirmar».');
    }

    /** Registrar lo que recordaba: el mismo formulario de ingreso o gasto, que al guardar lo deja hecho. */
    function abrirMovRec(x) {
        abrirMov(x.tipo === 'cobrar' ? 'ingreso' : 'gasto', null, null);
        campo('mfMovForm', 'id_recordatorio').value = x.id;
        campo('mfMovForm', 'fecha_recordatorio').value = x.fecha;
        $('mfMovMonto').value = x.monto !== null ? x.monto.toFixed(2) : '';
        $('mfMovDesc').value = x.titulo + (x.a_quien ? ' - ' + x.a_quien : '');
        if (x.id_categoria) opcionesCategoria(x.tipo === 'cobrar' ? 'ingreso' : 'gasto', x.id_categoria);
        $('mfMovRepetirCaja').classList.add('d-none');
        $('mfMovFecha').max = C.hoy;
    }

    function ajustarRec() {
        const t = $('mfRecTipo').value;
        $('mfRecQue').placeholder = { facturar: 'Servicio mensual', cobrar: 'Préstamo', pagar: 'Seguro del auto', otro: 'Renovar la licencia' }[t];
        $('mfRecNota').textContent = { facturar: 'Solo le recuerda. La factura la hace usted en su módulo.', cobrar: 'Al marcarlo como hecho puede registrar el ingreso.', pagar: 'Al marcarlo como hecho puede registrar el gasto.', otro: '' }[t];
    }

    function abrirRec(x) {
        $('mfRecForm').reset();
        nuevoToken();
        campo('mfRecForm', 'id').value = x ? x.id : '';
        $('mfRecTitulo').textContent = x ? 'Modificar recordatorio' : 'Nuevo recordatorio';
        $('mfRecFecha').value = x ? x.fecha : C.hoy;
        if (x) {
            $('mfRecTipo').value = x.tipo;
            $('mfRecQue').value = x.titulo;
            $('mfRecQuien').value = x.a_quien || '';
            $('mfRecMonto').value = x.monto !== null ? x.monto : '';
            $('mfRecRepite').value = x.repite;
            $('mfRecAntes').value = x.anticipacion;
        }
        $('mfRecEliminar')?.classList.toggle('d-none', !x);
        $('mfRecForm').querySelector('[type=submit]').classList.toggle('d-none', !!x && !C.perm.actualizar);
        ajustarRec();
        modal('mfModalRec').show();
    }

    async function verPago(r) {
        const cero = parseFloat(r.monto) === 0;
        const res = await Swal.fire({
            titleText: cero ? 'Este mes no' : 'Pago de ' + r.categoria,
            html: cero ? 'Marcó que «' + esc(r.descripcion || r.categoria) + '» no ocurrió ese mes.' : fecha(r.fecha) + ' · <strong>' + dinero(parseFloat(r.monto)) + '</strong><br><span class="small text-muted">Interés estimado y seguros ' + dinero(parseFloat(r.interes)) + ' · Bajó la deuda ' + dinero(parseFloat(r.capital)) + '</span>',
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
        $('mfPagoTitulo').textContent = x.nombre + ' · ' + mesTxt(x.periodo);
        $('mfPagoMonto').value = x.monto.toFixed(2);
        $('mfPagoFecha').value = x.fecha < C.hoy ? x.fecha : C.hoy;
        $('mfPagoYaCaja').classList.toggle('d-none', x.que !== 'deuda');
        ajustarPago();
        $('mfPagoOmitir').classList.toggle('d-none', x.que !== 'fijo');
        modal('mfModalPago').show();
    }

    /** Dice cómo queda lo que debe según si el saldo ya tenía descontado el pago. */
    function ajustarPago() {
        const d = pagoDe.que === 'deuda' && S.deudas.find(x => x.id === pagoDe.id);
        $('mfPagoNota').textContent = !d ? '' : $('mfPagoYa').checked ? 'Seguirá debiendo ' + dinero(d.saldo) + '; solo se registra el pago.'
            : 'Hoy debe ' + dinero(d.saldo) + '. El interés del mes' + (d.seguros > 0 ? ' y los seguros se descuentan solos' : ' se calcula solo') + '; el resto baja la deuda.';
    }

    function ajustarDeuda() {
        const t = $('mfDeudaTipo').value, tarj = t === 'tarjeta';
        if (tarj) $('mfDeudaPlazo').value = '';
        if (tarj && $('mfDeudaSeguros')) $('mfDeudaSeguros').value = '';
        verModo();
        $('mfDeudaCuotaLbl').textContent = tarj ? '¿Cuánto paga al mes? *' : 'Cuota mensual';
        $('mfDeudaNota').textContent = tarj ? 'Lo que compre con esta tarjeta y anote como gasto se suma solo a la deuda. Al pagarla no se cuenta otra vez.'
            : 'Llene solo uno: la cuota mensual completa (capital, interés y seguros) o las cuotas que faltan. El otro se calcula. Para cambiar de uno a otro, borre el que llenó.';
        $('mfDeudaSaldoNota').textContent = tarj ? 'Todo lo que debe en la tarjeta a la fecha, no solo el pago mínimo ni lo vencido.'
            : 'Todo lo que le falta para terminar de pagar, no solo la cuota de este mes ni lo vencido. En el banco aparece como «saldo de capital» o «capital reducido».';
        unoDeDos();
        revisarDeuda();
    }

    /** Cuota mensual o cuotas que faltan: con una llena, la otra se bloquea. */
    function unoDeDos() {
        const c = $('mfDeudaCuota'), p = $('mfDeudaPlazo'), tarj = $('mfDeudaTipo').value === 'tarjeta';
        if (c.value && p.value) p.value = '';
        c.disabled = !tarj && !!p.value;
        p.disabled = !!c.value;
        c.placeholder = c.disabled ? 'Se calcula' : '';
        p.placeholder = p.disabled ? 'Se calcula' : '';
    }

    const deLaTabla = () => $('mfDeudaTipo').value !== 'tarjeta' && !!$('mfDeudaModoBanco')?.checked;

    /** Con la tabla del banco se copian cuatro valores de una fila; sin ella, se llena a mano. */
    function verModo() {
        const tarj = $('mfDeudaTipo').value === 'tarjeta', banco = deLaTabla();
        $('mfDeudaModo')?.classList.toggle('d-none', tarj);
        $('mfDeudaBanco')?.classList.toggle('d-none', !banco);
        $('mfDeudaForm').querySelectorAll('.mf-manual').forEach(x => x.classList.toggle('d-none', banco));
        if (tarj) ['mfDeudaPlazoCaja', 'mfDeudaSegurosCaja'].forEach(x => $(x)?.classList.add('d-none'));
        // Un campo obligatorio escondido impediría guardar sin decir por qué.
        $('mfDeudaSaldo').required = !banco;
        $('mfDeudaForm').querySelectorAll('.mf-tabla').forEach(x => { x.required = banco; });
    }

    /** Saca de la fila del banco el saldo, el interés anual, la cuota y los seguros. */
    function leerTabla() {
        const v = ['Capital', 'Interes', 'Total', 'Queda'].map(k => $('mfTabla' + k).value);
        const nota = (t, mal) => { $('mfTablaNota').className = 'small mt-2 ' + (mal ? 'text-danger' : 'text-success'); $('mfTablaNota').textContent = t; };
        ['mfDeudaSaldo', 'mfDeudaTasa', 'mfDeudaCuota', 'mfDeudaPlazo', 'mfDeudaSeguros'].forEach(x => { $(x).value = ''; });
        if (v.some(x => x === '')) return nota('');
        const [cap, int, tot, queda] = v.map(Number), otros = CMG_r2(tot - cap - int), tasa = CMG_r2(int * 1200 / (queda + cap));
        if (otros < 0) return nota('El total de la cuota debe ser igual o mayor que el capital más el interés. Revise que sean de la misma fila.', true);
        if (queda <= 0) return nota('Si ya no queda saldo, la deuda está pagada y no hace falta anotarla.', true);
        if (!(cap > 0) || tasa > 100) return nota('Revise los valores: el capital y el interés no corresponden a ese saldo.', true);
        $('mfDeudaSaldo').value = queda;
        $('mfDeudaTasa').value = tasa;
        $('mfDeudaCuota').value = tot;
        $('mfDeudaSeguros').value = otros || '';
        nota('Calculado: interés ' + num(tasa, 2) + ' % anual' + (otros > 0 ? ' y ' + dinero(otros) + ' al mes de seguros y otros cargos.' : ', sin otros cargos.'));
    }

    /** Dice cuándo terminaría, para comparar con el banco, o avisa si la cuota no cubre el interés: casi siempre es un dato mal puesto. */
    function revisarDeuda() {
        const n = id => parseFloat($(id)?.value) || 0, s = n('mfDeudaSaldo'), t = n('mfDeudaTasa'), i = interesMes(s, t), c = n('mfDeudaCuota'), sg = n('mfDeudaSeguros'), neta = c - sg;
        const mal = c > 0 && neta <= i + 0.005, r = t / 1200;
        $('mfDeudaAviso').classList.toggle('d-none', !mal);
        if (mal) $('mfDeudaAviso').textContent = neta <= 0 ? 'Los seguros y otros cargos son solo una parte de la cuota: deben ser menores que ella.'
            : 'Revise el saldo. Con ' + num(t, 2) + ' % anual, ' + dinero(s) + ' generan ' + dinero(i) + ' de interés al mes, y de su cuota quedan ' + dinero(neta) + ' para capital e interés. Para esa cuota, el saldo de capital debe ser menor que ' + dinero(neta * 1200 / t) + '. Si el saldo que escribió es la suma de las cuotas que faltan, ya incluye los intereses: deje vacío el interés anual.';
        // Mismo criterio del servidor: un resto de hasta el 1 % de la cuota va en la última.
        const m = mal || !(c > 0) || !(s > 0) ? 0 : Math.max(1, Math.ceil((r > 0 ? -Math.log(1 - s * r / neta) / Math.log(1 + r) : s / neta) - 0.01));
        $('mfDeudaFin').classList.toggle('d-none', !m || m > 600 || $('mfDeudaTipo').value === 'tarjeta');
        if (m) {
            const [a, q] = ($('mfDeudaPago').value || C.hoy).split('-').map(Number), f = new Date(a, q - 1 + m - 1, 1);
            $('mfDeudaFin').textContent = 'Con estos datos ' + (m === 1 ? 'le falta 1 cuota' : 'le faltan ' + m + ' cuotas') + ' y termina en ' + mesTxt(f.getFullYear() + '-' + (f.getMonth() + 1)) + '. Compárelo con lo que dice el banco' + (t > 0 ? '.' : '; si no coincide, falta el interés anual.');
        }
    }

    function abrirDeuda(d) {
        $('mfDeudaForm').reset();
        nuevoToken();
        const v = d || {};
        campo('mfDeudaForm', 'id').value = v.id || '';
        $('mfDeudaTitulo').textContent = v.id ? 'Modificar deuda' : 'Nueva deuda';
        $('mfDeudaTipo').value = v.tipo || 'prestamo';
        $('mfDeudaNombre').value = v.nombre || '';
        $('mfDeudaSaldo').value = v.saldo != null ? v.saldo : '';
        $('mfDeudaTasa').value = v.tasa != null ? v.tasa : '';
        $('mfDeudaCuota').value = v.cuota || '';
        $('mfDeudaPlazo').value = v.plazo || '';
        if ($('mfDeudaSeguros')) {
            $('mfDeudaSeguros').value = v.seguros || '';
            $(d ? 'mfDeudaModoManual' : 'mfDeudaModoBanco').checked = true;
            $('mfTablaNota').textContent = '';
        }
        $('mfDeudaPago').min = P + '-01';
        $('mfDeudaPago').value = v.proximo_pago || C.hoy;
        $('mfDeudaEliminar')?.classList.toggle('d-none', !v.id);
        $('mfDeudaForm').querySelector('[type=submit]').classList.toggle('d-none', !!v.id && !C.perm.actualizar);
        $('mfDeudaYaCaja').classList.toggle('d-none', !!v.pagado_mes || !C.perm.crear);
        $('mfDeudaYaHecho').classList.toggle('d-none', !v.pagado_mes);
        $('mfDeudaYaFecha').value = C.hoy;
        ajustarYaPago();
        ajustarDeuda();
        modal('mfModalDeuda').show();
    }

    function ajustarYaPago() {
        const si = $('mfDeudaYa').checked;
        $('mfDeudaYaDatos').classList.toggle('d-none', !si);
        $('mfDeudaYaFecha').required = si;
        // Si este mes ya está pagado, lo próximo es el mes que viene.
        if (si && $('mfDeudaPago').value.slice(0, 7) === P) $('mfDeudaPago').value = mesSiguiente($('mfDeudaPago').value);
        revisarDeuda();
    }

    /** Mismo día del mes siguiente (el 31 pasa al último día). */
    function mesSiguiente(desde) {
        const [a, m, d] = (desde || C.hoy).split('-').map(Number), y = m === 12 ? a + 1 : a, n = m === 12 ? 1 : m + 1;
        return y + '-' + String(n).padStart(2, '0') + '-' + String(Math.min(d, new Date(y, n, 0).getDate())).padStart(2, '0');
    }

    // ── ¿Qué pasa si…? ──
    function ajustarSim() {
        const t = $('mfSimTipo').value;
        document.querySelectorAll('[data-sim]').forEach(x => x.classList.toggle('d-none', !x.dataset.sim.split(' ').includes(t)));
        $('mfSimMontoLbl').textContent = { compra: '¿Cuánto cuesta?', prestamo: '¿Cuánto le prestan?', mas_gasto: '¿Cuánto gastaría al mes?', menos_gasto: '¿Cuánto menos al mes?', mas_ingreso: '¿Cuánto más al mes?', menos_ingreso: '¿Cuánto menos al mes?', unir: '¿Cuánto le prestan? (opcional)', cobro: '¿Cuánto cobraría?' }[t] || '';
        const unir = t === 'unir', cobro = t === 'cobro', cuanto = t === 'cuanto';
        $('mfSimMontoCaja').classList.toggle('d-none', cuanto);
        $('mfSimTasaCaja').className = cuanto ? 'col-12' : 'col-6';
        $('mfSimTasaLbl').textContent = cuanto ? 'Interés anual que le ofrecen % (opcional)' : 'Interés anual %';
        if (cobro) { $('mfSimIngresoCaja').classList.add('d-none'); notaDeben(); }
        $('mfSimNombre').placeholder = t === 'prestamo' ? 'Banco' : 'Bicicleta';
        $('mfSimMonto').required = !unir && !cobro && !cuanto;
        $('mfSimTasa').required = $('mfSimPlazo').required = unir;
        $('mfSimTasa').placeholder = unir ? '' : cuanto ? 'Si no lo sabe, vacío' : '0';
        if (unir || cuanto) {
            $('mfSimIngresoCaja').classList.add('d-none');
            simDeudas();
        }
        limpiarSim();
    }
    /** Todo lo que tiene anotado por cobrar: ventas enlazadas y recordatorios de cobrar. */
    const meDeben = () => S ? CMG_r2(S.por_cobrar.total + S.recordatorios.reduce((a, x) => a + (x.tipo === 'cobrar' ? x.monto || 0 : 0), 0)) : 0;
    function notaDeben() {
        const v = meDeben();
        $('mfSimDeben').textContent = v > 0 ? 'Le deben ' + dinero(v) + (S.por_cobrar.total > 0 ? ' (ventas ' + ivaTxt() + ')' : '') + '. Vacío: todo. También puede escribir solo una parte.' : 'No tiene nada anotado por cobrar. Escriba cuánto cobraría.';
    }
    /** Las deudas que puede unir; conserva las que desmarcó. */
    function simDeudas() {
            const l = S ? S.deudas.filter(d => d.saldo > 0) : [],
                no = [...document.querySelectorAll('#mfSimDeudas [type=checkbox]:not(:checked)')].map(x => x.value),
                faltan = Object.fromEntries([...document.querySelectorAll('#mfSimDeudas [name^=faltan]')].map(x => [x.name.replace(/\D/g, ''), x.value]));
            if (!S) { $('mfSimDeudas').innerHTML = '<div class="small text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Cargando sus deudas…</div>'; return; }
            $('mfSimDeudas').innerHTML = l.map(d => '<div class="form-check small"><input class="form-check-input" type="checkbox" name="deudas[]" value="' + d.id + '" id="mfSimD' + d.id + '"' + (no.includes(String(d.id)) ? '' : ' checked') + '><label class="form-check-label d-flex justify-content-between gap-2" for="mfSimD' + d.id + '"><span class="text-break">' + esc(d.nombre) + (d.tasa === null ? '' : ' <span class="text-muted">' + pct(d.tasa) + '</span>') + '</span><span class="mfin-num">' + dinero(d.saldo) + '</span></label>'
                + (d.tasa === null ? '<div class="input-group input-group-sm my-1"><span class="input-group-text">Cuotas que faltan</span><input type="number" step="1" min="1" max="360" inputmode="numeric" class="form-control" name="faltan[' + d.id + ']" value="' + esc(faltan[d.id] || '') + '" aria-label="Cuotas que faltan de ' + esc(d.nombre) + '" placeholder="Opcional"><span class="input-group-text">de ' + dinero(d.cuota) + '</span></div>' : '') + '</div>').join('')
                + (l.some(d => d.tasa === null) ? '<div class="form-text">Si escribe cuántas cuotas faltan, el sistema calcula el interés que ya va en la cuota.</div>' : '')
                || '<div class="small text-muted">No tiene deudas anotadas. Agréguelas primero en <strong>Deudas</strong>.</div>';
    }
    function limpiarSim() {
        turnoSim++;
        $('mfSimResultado').innerHTML = '<div class="card border-0 shadow-sm rounded-3"><div class="card-body text-center text-muted py-5"><i class="bi bi-question-circle fs-3 d-block mb-2"></i>Escriba el valor y vea qué pasaría con sus finanzas.</div></div>';
    }

    /** Resultado de cobrar lo pendiente: cómo cierra el mes y en qué conviene usarlo. */
    function pintarCobro(r) {
        const bien = r.despues >= 0, color = v => v < 0 ? 'danger' : 'success', queda = v => '<span class="text-' + color(v) + '">' + dinero(v) + '</span>';
        const fila = (t, x, y) => '<tr><td>' + t + '</td><td class="mfin-num">' + x + '</td><td class="mfin-num fw-bold">' + y + '</td></tr>';
        const ahorro = x => (x.termina ? ' La termina de pagar' : x.antes > 0 ? ' Termina ' + meses(x.antes) + ' antes' : '') + (x.ahorra >= 1 ? (x.termina || x.antes > 0 ? ' y ahorra ' : ' Ahorra ') + dinero(x.ahorra) + ' de intereses' : '') + (x.termina || x.antes > 0 || x.ahorra >= 1 ? '.' : '');
        const PASO = {
            mes: () => ['Cubra lo que le falta este mes', ''],
            guardar: x => ['Guárdelo para emergencias', 'La meta es tener ' + (x.gastos === 1 ? 'un mes' : x.gastos + ' meses') + ' de sus gastos.'],
            deuda: x => ['Adelante a ' + x.nombre, ahorro(x).trim()],
            libre: () => ['Le queda libre', 'Para ahorrar, una meta o terminar una deuda.']
        };
        const enDeuda = l => l.reduce((a, x) => a + (x.que === 'deuda' ? x.monto : 0), 0), notas = [];
        if (r.repetido >= 0.01) notas.push('De los ' + dinero(r.monto) + ', ' + dinero(r.repetido) + ' ya estaban contados en su mes como aproximado. No se suman dos veces.');
        if (r.normal !== null) notas.push('Es dinero de una sola vez: ' + (r.normal < 0 ? 'en un mes normal le seguirán faltando ' + dinero(-r.normal) + (r.nuevo >= -r.normal ? '. Lo cobrado cubre eso por ' + meses(Math.floor(r.nuevo / -r.normal)) : '') + '.' : 'no cambia lo que le queda en un mes normal.'));
        if (enDeuda(r.todo_deuda) - enDeuda(r.pasos) >= 1) { const x = r.todo_deuda[0]; notas.push('Si prefiere usarlo en deudas, empiece por <strong>' + esc(x.nombre) + '</strong> con ' + dinero(x.monto) + '.' + ahorro(x)); }
        if (r.libera) notas.push('Con ' + dinero(r.libera.saldo) + ' termina <strong>' + esc(r.libera.nombre) + '</strong> y deja de pagar ' + dinero(r.libera.cuota) + ' cada mes.');
        if (r.sin_tasa.length) notas.push('En las deudas sin interés anotado, lo que debe ya lo incluye. Antes de adelantarlas, pregunte si le descuentan los intereses que faltan: solo así ahorra.');
        const sd = r.sin_dinero, mesO = p => p ? mesTxt(p) : 'No se acaba en 24 meses';
        $('mfSimResultado').innerHTML = '<div class="card border-0 shadow-sm rounded-3">' + cabecera('<i class="bi bi-calculator me-2 text-primary"></i>Resultado') + '<div class="card-body p-3"><div class="d-flex align-items-center gap-3 mb-3">' + luz(bien ? 'success' : 'warning', bien ? 'bi-check-lg' : 'bi-exclamation-lg') + '<div><div class="fw-bold fs-6">' + (bien ? 'Este mes le quedarían ' + dinero(r.despues) : 'Este mes todavía le faltarían ' + dinero(-r.despues)) + '</div><div class="small">Si cobra ' + dinero(r.monto) + (r.antes < 0 ? '. Sin cobrarlos, le faltarían ' + dinero(-r.antes) + '.' : '. Sin cobrarlos, le quedarían ' + dinero(r.antes) + '.') + '</div></div></div>'
            + '<div class="mfin-scroll border rounded mb-3">' + TABLA + '<tr><th></th><th class="text-end">Sin cobrar</th><th class="text-end">Si cobra</th></tr></thead><tbody>' + fila('Cómo cierra este mes', queda(r.antes), queda(r.despues))
            + (r.caja ? fila('Dinero en sus cuentas a fin de mes', queda(r.caja[0]), queda(r.caja[1])) : '') + (sd && sd[0] ? fila('Su dinero se acabaría en', mesO(sd[0]), mesO(sd[1])) : '') + '</tbody></table></div>'
            + (r.pasos.length ? '<div class="fw-bold small mb-1">En qué le conviene usarlo, en este orden</div><ol class="small ps-3 mb-3">' + r.pasos.map(x => { const [t, d] = PASO[x.que](x); return '<li class="mb-1"><strong>' + dinero(x.monto) + '</strong> · ' + esc(t) + (d ? '<div class="text-muted">' + d + '</div>' : '') + '</li>'; }).join('') + '</ol>' : '')
            + (notas.length ? '<ul class="small ps-3 mb-2">' + notas.map(t => '<li class="mb-1">' + t + '</li>').join('') + '</ul>' : '')
            + (r.sin_gastos ? '<p class="small text-warning-emphasis mb-0"><i class="bi bi-exclamation-triangle me-1"></i>Todavía no ha anotado gastos, así que este resultado es demasiado optimista.</p>' : r.preliminar ? '<p class="small text-muted mb-0">Es preliminar: se calcula con lo que ha registrado hasta hoy.</p>' : '') + '</div></div>';
    }

    /** Resultado de unir deudas: hoy contra el préstamo nuevo, y qué hacer. */
    function pintarUnir(r) {
        const caja = $('mfSimResultado');
        const v = r.veredicto, h = r.hoy, a = r.antes, d = r.despues, baja = CMG_r2(h.cuota - r.cuota), nunca = h.costo === null, sabe = d.estado !== null;
        const [color, icono, titulo] = { conviene: ['success', 'bi-check-lg', 'Le conviene'], rapido: ['success', 'bi-check-lg', 'Le conviene, si puede pagar una cuota mayor'], alivia: ['warning', 'bi-exclamation-lg', 'Pagaría menos cada mes, pero más en total'],
            mejor_sin: ['danger', 'bi-x-lg', 'No le conviene: hay una opción mejor'], no_alcanza: ['danger', 'bi-x-lg', 'Cuesta menos, pero no le alcanza para esa cuota'], no: ['danger', 'bi-x-lg', 'No le conviene'] }[v];
        const menos = nunca ? 'Con las cuotas de hoy no terminaría de pagar sus deudas; con el préstamo, sí.' : 'Pagaría ' + dinero(r.ahorra) + ' menos en intereses y costos.';
        const cuotaTxt = Math.abs(baja) < 0.01 ? 'La cuota sería la misma.' : baja > 0 ? 'La cuota bajaría ' + dinero(baja) + ' al mes.' : 'La cuota subiría ' + dinero(-baja) + ' al mes.';
        let texto = { conviene: menos + ' ' + cuotaTxt, rapido: menos + ' ' + cuotaTxt, no_alcanza: menos + ' ' + cuotaTxt,
            alivia: cuotaTxt + ' A cambio, ' + (r.ahorra < 0 ? 'pagaría ' + dinero(-r.ahorra) + ' más en intereses y costos.' : 'el costo total sería casi el mismo.') + (sabe && a.resultado >= 0 ? ' Hoy ya le alcanza para sus cuotas, así que no lo necesita.' : ' Sirve solo si hoy no le alcanza para sus cuotas.'),
            mejor_sin: 'Si paga esos mismos ' + dinero(r.sin.paga) + ' cada mes a sus deudas de hoy, empezando por la de más interés, termina en ' + meses(r.sin.meses) + ' y le cuesta ' + dinero(r.sin.costo) + ', sin pedir el préstamo.',
            no: (r.ahorra < -0.99 ? 'Pagaría ' + dinero(-r.ahorra) + ' más en intereses y costos. ' : 'No ahorraría casi nada. ') + cuotaTxt }[v];
        if (sabe) texto += d.resultado < 0 ? ' Con el préstamo le faltarían ' + dinero(-d.resultado) + ' cada mes' + (a.resultado < 0 ? '; hoy le faltan ' + dinero(-a.resultado) + '.' : '.') : ' Le quedarían ' + dinero(d.resultado) + ' cada mes.';
        if (r.seguro) texto += ' Se calcula solo con sus ingresos fijos.';
        const fila = (t, x, y) => '<tr><td>' + t + '</td><td class="mfin-num">' + x + '</td><td class="mfin-num fw-bold">' + y + '</td></tr>', cuotas = s => s.indicadores.cuotas ? pct(s.indicadores.cuotas.valor) : '-';
        const queda = x => (x < 0 ? '-' : '') + dinero(Math.abs(x)), punto = t => '<li class="mb-1">' + t + '</li>', ideas = [];
        if (r.plazo_max && r.plazo_min && r.plazo_min <= r.plazo_max) ideas.push('Con ese interés, le conviene entre <strong>' + r.plazo_min + ' y ' + meses(r.plazo_max) + '</strong>: con menos sube la cuota y con más paga de más.');
        else if (r.plazo_max) ideas.push('Con ese interés, pagaría menos en total hasta en <strong>' + meses(r.plazo_max) + '</strong>, pero con una cuota mayor que la de hoy.');
        if (r.tasa_max !== null) ideas.push('Con ' + meses(r.plazo) + ', busque un interés de hasta <strong>' + pct(r.tasa_max) + '</strong> anual para no pagar más que hoy.');
        else if (!nunca) ideas.push('Con ' + meses(r.plazo) + ', ningún interés le haría pagar menos que hoy.');
        if ((v === 'conviene' || v === 'rapido') && r.sin.costo !== null && r.sin.costo < r.costo) ideas.push('Sin préstamo le costaría todavía menos: pague ' + dinero(r.sin.paga) + ' cada mes hasta terminar y, cuando acabe una deuda, pase su cuota a la siguiente.');
        if (r.halladas.length) ideas.push('Interés anual que hoy va en sus cuotas: ' + r.halladas.map(x => '<strong>' + esc(x.nombre) + '</strong> ' + pct(x.tasa)).join(', ') + '.');
        if (r.incluidas.length) ideas.unshift('En <strong>' + r.incluidas.map(esc).join(', ') + '</strong> se toma que lo que debe ya incluye los intereses. Al cancelar antes suelen cobrar menos: pregunte ese valor o escriba cuántas cuotas le faltan, porque el resultado puede mejorar.');
        if (r.sobra > 0) ideas.push('Le sobrarían ' + dinero(r.sobra) + '. También pagaría interés por eso: pida solo lo que necesita.');
        if (r.poner > 0) ideas.push('Tendría que poner ' + dinero(r.poner) + ' de su dinero para cancelarlas todas.');
        if (r.tarjetas.length) ideas.push('Si vuelve a deber en <strong>' + r.tarjetas.map(esc).join(', ') + '</strong>, tendría el préstamo y otra vez la tarjeta.');
        if (r.una_vez === 0 && !r.seguros) ideas.push('Falta sumar seguros y costos. Pida al banco la cuota final y escríbala en <strong>Datos del banco</strong>.');
        caja.innerHTML = '<div class="card border-0 shadow-sm rounded-3">' + cabecera('<i class="bi bi-calculator me-2 text-primary"></i>Resultado') + '<div class="card-body p-3"><div class="d-flex align-items-center gap-3 mb-3">' + luz(color, icono) + '<div><div class="fw-bold fs-6">' + titulo + '</div><div class="small">' + texto + '</div></div></div>'
            + '<div class="mfin-scroll border rounded mb-3">' + TABLA + '<tr><th></th><th class="text-end">Como hoy</th><th class="text-end">Con el préstamo</th></tr></thead><tbody>' + fila('Cuota de estas deudas', dinero(h.cuota), dinero(r.cuota))
            + fila('Intereses, seguros y costos', nunca ? 'No termina' : dinero(h.costo), dinero(r.costo)) + fila('Total que pagaría', nunca ? 'No termina' : dinero(r.saldo + h.costo), dinero(r.saldo + r.costo)) + fila('Termina', r.termina[0] ? mesTxt(r.termina[0]) : 'Nunca', mesTxt(r.termina[1]))
            + (sabe ? fila('Le queda o le falta cada mes', queda(a.resultado), queda(d.resultado)) + fila('Se va en cuotas y tarjetas', cuotas(a), cuotas(d)) : '') + (r.cortos[0] === null ? '' : fila('Meses que no le alcanzaría, de los próximos 24', r.cortos[0], r.cortos[1])) + '</tbody></table></div>'
            + '<p class="small mb-2">Préstamo de <strong>' + dinero(r.monto) + '</strong> en ' + r.plazo + ' cuotas de <strong>' + dinero(r.cuota) + '</strong>.</p>' + (ideas.length ? '<ul class="small ps-3 mb-2">' + ideas.map(punto).join('') + '</ul>' : '')
            + (!sabe ? '<p class="small text-muted mb-2">Anote sus ingresos y gastos para saber también si le alcanza la cuota.</p>' : r.preliminar ? '<p class="small text-muted mb-2">Es preliminar: se calcula con lo que ha registrado hasta hoy.</p>' : '')
            + (C.perm.crear ? '<div class="d-flex gap-2 flex-wrap"><button type="button" class="btn btn-outline-secondary btn-sm" data-mf="sim-no">Solo era una consulta</button><button type="button" class="btn btn-primary btn-sm" data-mf="sim-si">Ya lo pedí</button></div><div class="form-text">Si ya lo pidió, agregue el préstamo y después elimine en Deudas las que canceló: sus pagos se conservan.</div>' : '') + '</div></div>';
        caja.dataset.deuda = JSON.stringify({ tipo: 'prestamo', nombre: '', saldo: r.monto, cuota: r.cuota, seguros: r.seguros || '', tasa: r.tasa, proximo_pago: mesSiguiente() });
    }

    /** Cuánto pedir para quedar con una sola deuda, y la cuota según los meses. */
    function pintarCuanto(r) {
        const conTasa = r.tasa !== null, una = r.deudas.length === 1, hayTope = !conTasa && r.opciones.some(o => o.tasa_total !== null), sabe = r.alcanza !== null, num2 = t => '<td class="mfin-num">' + t + '</td>', ideas = [];
        const fila = (t, v, c) => '<tr class="' + (c || '') + '"><td>' + t + '</td>' + num2(v) + '</tr>';
        const signo = v => '<td class="mfin-num ' + (v < 0 ? 'text-danger' : 'text-success') + '">' + (v < 0 ? '-' : '') + dinero(Math.abs(v)) + '</td>';
        const ops = r.opciones.map(o => '<tr><td class="text-nowrap">' + meses(o.plazo) + '</td><td class="mfin-num fw-bold">' + dinero(o.cuota) + '</td>' + (conTasa ? num2(o.ahorra === null ? '-' : '<span class="text-' + (o.ahorra < 0 ? 'danger">Paga ' + dinero(-o.ahorra) + ' más' : 'success">Ahorra ' + dinero(o.ahorra)) + '</span>') + (sabe ? signo(CMG_r2(r.alcanza - o.cuota)) : '')
            : hayTope ? num2(o.tasa_total === null ? 'Ninguno' : 'hasta ' + pct(o.tasa_total)) : '') + '<td class="text-end"><button type="button" class="btn btn-outline-primary btn-sm py-0" data-mf="cuanto-unir" data-plazo="' + o.plazo + '">¿Me conviene?</button></td></tr>').join('');
        const buena = conTasa ? r.opciones.filter(o => o.veredicto === 'conviene' && (!sabe || r.alcanza >= o.cuota)).pop() : null;
        if (buena) ideas.push('De estos plazos, le conviene <strong>' + meses(buena.plazo) + '</strong>: pagaría menos en total y su cuota no sube.');
        else if (conTasa) ideas.push('Con ese interés, ninguno de estos plazos baja a la vez la cuota y el total que paga' + (sabe ? ' y le alcanza' : '') + '. Pruebe con un interés menor o pregunte a cada banco cuánto le cobra por cancelar hoy.');
        else ideas.push('A esa cuota le falta sumar el interés del préstamo. Cuando el banco se lo diga, escríbalo y verá la cuota completa.');
        if (sabe) ideas.push(r.alcanza > 0 ? 'Sin las cuotas de hoy le quedarían ' + dinero(r.alcanza) + ' al mes' + (r.seguro ? ', contando solo sus ingresos fijos' : '') + ': la nueva cuota no debe pasar de ahí.' : 'Aun sin esas cuotas, sus gastos se llevan todo lo que gana. Antes de pedir el préstamo, baje sus gastos.');
        if (r.incluidas.length) ideas.push('En <strong>' + r.incluidas.map(esc).join(', ') + '</strong> lo que debe ya incluye los intereses. Pregunte cuánto le cobran por cancelar hoy: suele ser menos, y podría pedir menos.');
        if (r.halladas.length) ideas.push('Interés anual que hoy va en sus cuotas: ' + r.halladas.map(x => '<strong>' + esc(x.nombre) + '</strong> ' + pct(x.tasa)).join(', ') + '.');
        if (!r.gastos && !r.cancelar) ideas.push('Falta sumar los costos del préstamo y de cancelar antes, si le cobran. Escríbalos en <strong>Datos del banco</strong>.');
        $('mfSimResultado').innerHTML = '<div class="card border-0 shadow-sm rounded-3">' + cabecera('<i class="bi bi-calculator me-2 text-primary"></i>Resultado') + '<div class="card-body p-3"><div class="d-flex align-items-center gap-3 mb-3">' + luz('primary', 'bi-cash-stack') + '<div><div class="fw-bold fs-6">Necesita un préstamo de ' + dinero(r.necesita) + '</div><div class="small">'
            + (una ? 'Con eso cancela esa deuda y se queda con el préstamo.' : 'Con eso cancela ' + r.deudas.length + ' deudas y se queda con una sola.') + ' Hoy paga ' + dinero(r.hoy.cuota) + ' al mes por ' + (una ? 'ella' : 'ellas') + '.</div></div></div>'
            + '<div class="mfin-scroll border rounded mb-3">' + TABLA + '<tr><th>Para cancelar</th><th class="text-end">Valor</th></tr></thead><tbody>' + r.deudas.map(d => fila(esc(d.nombre), dinero(d.saldo))).join('') + (r.cancelar ? fila('Costo por cancelar antes', dinero(r.cancelar)) : '') + (r.gastos ? fila('Costos del préstamo', dinero(r.gastos)) : '') + fila('Préstamo que necesita', dinero(r.necesita), 'fw-bold table-light') + '</tbody></table></div>'
            + '<div class="fw-medium small mb-1">' + (conTasa ? 'Su única cuota, con ' + pct(r.tasa) + ' anual' : 'Su única cuota, todavía sin el interés') + '</div><div class="mfin-scroll border rounded mb-3">' + TABLA + '<tr><th>Plazo</th><th class="text-end">Cuota al mes</th>' + (conTasa ? '<th class="text-end">En total, frente a hoy</th>' + (sabe ? '<th class="text-end">Le queda al mes</th>' : '') : hayTope ? '<th class="text-end">Interés para pagar menos que hoy</th>' : '') + '<th></th></tr></thead><tbody>' + ops + '</tbody></table></div>'
            + '<ul class="small ps-3 mb-0">' + ideas.map(t => '<li class="mb-1">' + t + '</li>').join('') + '</ul>' + (r.preliminar && sabe ? '<p class="small text-muted mb-0 mt-2">Es preliminar: se calcula con lo que ha registrado hasta hoy.</p>' : '') + '</div></div>';
    }

    async function simular() {
        const n = ++turnoSim, tipo = $('mfSimTipo').value;
        try {
            const r = (await pedir('simularAjax', new FormData($('mfSimForm')))).data;
            if (n !== turnoSim) return;
            if (tipo === 'unir') return pintarUnir(r);
            if (tipo === 'cobro') return pintarCobro(r);
            if (tipo === 'cuanto') return pintarCuanto(r);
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
            if (r.seguro) texto += ' Se calcula solo con sus ingresos fijos.' + (deuda && res < 0 && r.otros + res >= 0 ? ' Con los otros que suele recibir le alcanzaría, pero si un mes no se dan, igual tendrá que pagar la cuota.' : '');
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

    const recordatorio = b => S.recordatorios.find(x => x.id == b.dataset.id);

    // ── Acciones ──
    const ACCIONES = {
        nuevo: b => {
            const fut = b.closest('#mfPane-mes') && mesVer !== P;
            abrirMov(b.dataset.tipo, null, b.dataset.clase || (fut ? 'fijo' : 'recibi'));
            if (fut) { $('mfMovFecha').value = mesVer + '-01'; ajustarFuturo(); }
        },
        'ver-mes': b => {
            mesVer = b.dataset.p;
            mesFilas = null;
            if (!$('mfPane-mes').classList.contains('active')) return bootstrap.Tab.getOrCreateInstance($('mfTab-mes')).show();
            cargarMes();
        },
        'editar-fut': b => abrirFijo(mesDet.filas[b.dataset.i]),
        'quitar-fut': async b => {
            const x = mesDet.filas[b.dataset.i], mes = mesVer;
            const res = await Swal.fire({ icon: 'question', titleText: '¿Quitar «' + x.nombre + '»?', text: 'Los meses anteriores a ' + mesTxt(mes) + ' no cambian.', showCancelButton: true, cancelButtonText: 'Cancelar',
                showConfirmButton: !!C.perm.crear, confirmButtonText: 'Solo ese mes', showDenyButton: !!C.perm.actualizar, denyButtonText: 'Desde ese mes ya no' });
            if (res.isConfirmed) guardar('confirmarFijoAjax', { id: x.id, periodo: mes, omitir: 1 }, null, 'Ese mes no se contará');
            if (res.isDenied) guardar('terminarFijoAjax', { id: x.id, desde: mes }, null, 'Dejará de repetirse');
        },
        'restaurar-fut': b => {
            const x = mesDet.quitados[b.dataset.i];
            x.hasta ? guardar('reanudarFijoAjax', { id: x.id }, null, 'Vuelve a contarse') : guardar('eliminarMovimientoAjax', { id: x.id_mov }, null, 'Vuelve a contarse');
        },
        'abrir-mov': b => abrirFila(filas[b.dataset.i]),
        'abrir-mes': b => abrirFila(mesFilas[b.dataset.i]),
        'es-fijo': async b => {
            const r = mesFilas[b.dataset.i], n = r.descripcion || r.categoria;
            if (r.origen) {
                const c = n.split(' · ')[0];
                if (await preguntar('¿Es un cliente fijo?', 'Todas las ventas a ' + c + ', las anteriores y las próximas, se contarán solas como ingreso fijo.', 'Sí, es fijo')) guardar('fijarAjax', { documento: r.documento, id_documento: r.id_documento, id_empresa: r.id_empresa }, null, 'Marcado como fijo');
                return;
            }
            // Si ya hay uno fijo parecido sin recibir, marcar este lo contaría dos veces.
            const ya = S.pendientes.find(x => x.que === 'fijo' && x.tipo === 'ingreso' && x.periodo === P && (x.nombre === n || x.nombre === r.categoria || Math.abs(x.monto - r.monto) < 0.01));
            if (await preguntar('¿Lo recibe todos los meses?', '«' + n + '» se repetirá cada mes por ' + dinero(parseFloat(r.monto)) + '.' + (ya ? ' Ojo: ya tiene fijo «' + ya.nombre + '» por ' + dinero(ya.monto) + ', que falta recibir. Si es el mismo, cancele y elimine este registro; después marque aquel como recibido.' : ''), 'Sí, es fijo')) guardar('hacerFijoAjax', { id: r.id }, null, 'Marcado como fijo');
        },
        'no-es-fijo': async b => {
            const r = mesFilas[b.dataset.i], n = r.descripcion || r.categoria;
            if (r.origen) {
                if (await preguntar('¿Ya no es un cliente fijo?', 'Lo que ya se contaba de ' + n.split(' · ')[0] + ' se mantiene, en «Otros ingresos».', 'Sí, pasar a otros')) guardar('quitarFijoAjax', { documento: r.documento, id_documento: r.id_documento, id_empresa: r.id_empresa }, null, 'Pasó a otros ingresos');
                return;
            }
            const res = await Swal.fire({ icon: 'question', titleText: '¿«' + n + '» ya no es fijo?', text: 'Nunca fue fijo: pasa a «Otros ingresos», también en los meses anteriores. Lo recibió hasta este mes: queda como fijo y deja de repetirse desde el próximo.', showCancelButton: true, cancelButtonText: 'Cancelar',
                showConfirmButton: C.perm.eliminar, confirmButtonText: 'Nunca fue fijo', showDenyButton: C.perm.actualizar, denyButtonText: 'Hasta este mes', denyButtonColor: '#6c757d' });
            if (res.isConfirmed) guardar('eliminarFijoAjax', { id: r.id_fijo, con_registros: 0 }, null, 'Pasó a otros ingresos');
            else if (res.isDenied) guardar('terminarFijoAjax', { id: r.id_fijo }, null, 'Dejará de repetirse');
        },
        'restaurar-mes': b => guardar('eliminarMovimientoAjax', { id: mesFilas[b.dataset.i].id }, null, 'Vuelve a contarse'),
        'quitar-mes': async b => {
            const x = S.pendientes[b.dataset.i];
            if (x.que !== 'fijo') return ACCIONES.rechazar(b);
            const res = await Swal.fire({ icon: 'question', titleText: '¿Quitar «' + x.nombre + '»?', text: 'Lo que ya registró en otros meses se conserva.', showCancelButton: true, cancelButtonText: 'Cancelar', confirmButtonText: 'Solo este mes',
                showDenyButton: !!C.perm.actualizar, denyButtonText: 'Ya no se repite' });
            if (res.isConfirmed) return ACCIONES.rechazar(b);
            if (res.isDenied) guardar('terminarFijoAjax', { id: x.id }, null, 'Ya no se repetirá');
        },
        'eliminar-mov': async () => { if (await preguntar('¿Eliminar este registro?', 'Sus resultados se calcularán de nuevo.', 'Sí, eliminar')) guardar('eliminarMovimientoAjax', { id: campo('mfMovForm', 'id').value }, 'mfModalMov', 'Eliminado'); },
        'personalizar-cat': () => abrirCat('gasto'),
        'ver-cat': b => verCat(b.dataset.tipo),
        'agregar-cat': async () => {
            if (ocupado) return;
            ocupado = true;
            try {
                const j = await pedir('crearCategoriaAjax', { tipo: catTipo, nombre: $('mfCatOtra').value, clase: $('mfCatOtraClase').value });
                usarCategorias(j.categorias);
                const c = copiaCat(j.categorias.find(x => x.id == j.id)), i = cats.findIndex(x => x.id == j.id);   // lo editado sin guardar se conserva
                if (i < 0) cats.push(c); else cats[i].oculta = false;
                $('mfCatOtra').value = '';
                verCat(catTipo);
                listo('Agregada');
            } catch (e) { falla(e); } finally { ocupado = false; }
        },
        'guardar-cat': async b => {
            const l = cats.filter(c => c.cambio).map(c => ({ id: c.id, nombre: c.nombre, clase: c.clase, oculta: c.oculta ? 1 : 0 }));
            if (!l.length) return modal('mfModalCat').hide();
            if (ocupado) return;
            ocupado = b.disabled = true;
            try {
                usarCategorias((await pedir('personalizarCategoriasAjax', { cambios: JSON.stringify(l) })).categorias);
                modal('mfModalCat').hide();
                listo('Opciones guardadas');
                await Promise.all([cargarSituacion(), listar(pagina)]);
            } catch (e) { falla(e); } finally { ocupado = b.disabled = false; }
        },
        'crear-categoria': async () => {
            if (ocupado) return;
            ocupado = true;
            try {
                const tipo = campo('mfMovForm', 'tipo').value;
                const j = await pedir('crearCategoriaAjax', { tipo, nombre: $('mfCatNombre').value, clase: $('mfCatClase').value });
                usarCategorias(j.categorias);
                opcionesCategoria(tipo, j.id);
                $('mfCatNombre').value = '';
            } catch (e) { falla(e); } finally { ocupado = false; }
        },
        'confirmar-ya': b => {
            if (ocupado) return;
            const x = S.pendientes[b.dataset.i];
            nuevoToken();
            guardar(x.que === 'deuda' ? 'pagarDeudaAjax' : 'confirmarFijoAjax', { id: x.id, periodo: x.periodo, monto: x.monto.toFixed(2), fecha: x.fecha < C.hoy ? x.fecha : C.hoy, token_guardado: token }, null, x.nombre + ': ' + dinero(x.monto) + ' confirmado');
        },
        rechazar: async b => {
            if (ocupado) return;
            const x = S.pendientes[b.dataset.i];
            if (x.que === 'fijo') return guardar('confirmarFijoAjax', { id: x.id, periodo: x.periodo, omitir: 1 }, null, x.nombre + ': este mes no');
            if (x.que === 'compra') return guardar('marcarDocumentoAjax', { documento: x.documento, id_documento: x.id, id_empresa: x.id_empresa, incluido: 0 }, null, 'Ya no se cuenta aquí');
            // Una cuota no desaparece por rechazarla: se sigue debiendo. Lo que se corrige es cuándo toca.
            if (!C.perm.actualizar) return falla(new Error('Esta cuota se sigue debiendo. Si no toca este mes, pida el permiso de modificar para cambiar la fecha del próximo pago.'));
            if (await preguntar('¿Este pago no toca?', 'Mientras tenga saldo, la cuota se sigue debiendo. Si la fecha es otra, cambie el próximo pago de la deuda.', 'Cambiar la fecha')) abrirDeuda(S.deudas.find(d => d.id === x.id));
        },
        'quienes-deben': async () => {
            deben = null;
            debenAbiertos.clear();
            $('mfDebenBuscar').value = '';
            $('mfDebenVencido').checked = false;
            pintarDeben();
            modal('mfModalDeben').show();
            try {
                deben = (await pedir('porCobrarAjax', {}, true)).data;
                pintarDeben();
            } catch (e) {
                $('mfDebenLista').innerHTML = '<p class="text-danger text-center small py-4 mb-0">' + esc(e.message || 'No se pudo cargar la lista.') + '</p>';
            }
        },
        'abrir-debe': b => { const i = Number(b.dataset.i); debenAbiertos.has(i) ? debenAbiertos.delete(i) : debenAbiertos.add(i); pintarDeben(); },
        'ver-meses': b => { sessionStorage.setItem('mf_meses', b.dataset.n); pintarSituacion(); },
        confirmar: b => abrirPago(S.pendientes[b.dataset.i]),
        pagar: b => {
            const d = S.deudas.find(x => x.id == b.dataset.id);
            abrirPago(S.pendientes.find(x => x.que === 'deuda' && x.id === d.id) || { que: 'deuda', id: d.id, nombre: d.nombre, monto: Math.min(d.cuota, d.saldo), periodo: P, fecha: C.hoy });
        },
        omitir: () => guardar('confirmarFijoAjax', { id: pagoDe.id, periodo: pagoDe.periodo, omitir: 1 }, 'mfModalPago', 'Anotado'),
        'abrir-fijo': b => abrirFijo(fijos[b.dataset.i]),
        'pagar-fijo': b => {
            const x = fijos[b.dataset.i], [a, m] = P.split('-');
            abrirPago({ que: 'fijo', id: Number(x.id), tipo: x.tipo, nombre: x.descripcion || x.categoria, monto: parseFloat(x.monto), periodo: P,
                fecha: P + '-' + String(Math.min(x.dia, new Date(a, m, 0).getDate())).padStart(2, '0') });
        },
        'incluir-fijo': b => guardar('incluirFijoAjax', { id: fijos[b.dataset.i].id }, null, 'Ya cuenta en este mes'),
        'eliminar-fijo': async b => {
            const x = fijos[b.dataset.i], n = Number(x.registrados);
            const res = await Swal.fire({ icon: 'warning', titleText: '¿Eliminar «' + (x.descripcion || x.categoria) + '»?', showCancelButton: true, confirmButtonText: 'Sí, eliminar', confirmButtonColor: '#dc3545', cancelButtonText: 'Cancelar',
                text: n ? 'Ya no se repetirá ni saldrá en «Por confirmar».' : 'Ya no se repetirá ni saldrá en «Por confirmar». No tiene nada registrado.',
                ...(n ? { input: 'checkbox', inputValue: 0, inputPlaceholder: n === 1 ? 'Eliminar también lo que ya registró' : 'Eliminar también los ' + n + ' registros que ya hizo' } : {}) });
            if (res.isConfirmed) guardar('eliminarFijoAjax', { id: x.id, con_registros: n && res.value ? 1 : 0 }, null, 'Eliminado');
        },
        'terminar-fijo': async () => { if (await preguntar('¿Ya no se repite?', 'Lo que ya registró se conserva.', 'Sí, dejar de repetir')) guardar('terminarFijoAjax', { id: campo('mfFijoForm', 'id').value }, 'mfModalFijo', 'Ya no se repetirá'); },
        'nueva-deuda': () => abrirDeuda(),
        'editar-deuda': b => $('mfModalDeuda') && abrirDeuda(S.deudas.find(x => x.id == b.dataset.id)),
        'eliminar-deuda': async () => { if (await preguntar('¿Eliminar esta deuda?', 'Los pagos que ya registró se conservan. Si la terminó de pagar, no hace falta eliminarla.', 'Sí, eliminar')) guardar('eliminarDeudaAjax', { id: campo('mfDeudaForm', 'id').value }, 'mfModalDeuda', 'Deuda eliminada'); },
        cuentas: () => abrirCuentas(),
        'agregar-cuenta': () => { agregarCuenta(); filasCuentas().pop().querySelector('input').focus(); },
        'quitar-cuenta': b => { b.closest('.mf-cuenta').remove(); totalCuentas(); },
        reserva: async () => {
            const r = await Swal.fire({ title: '¿Cuánto tiene ahorrado?', input: 'number', inputValue: S.reserva === null ? '' : S.reserva, inputAttributes: { min: 0, step: '0.01', inputmode: 'decimal' }, text: 'Solo el dinero que podría usar en una emergencia.', showCancelButton: true, confirmButtonText: 'Guardar', cancelButtonText: 'Cancelar' });
            if (r.isConfirmed) guardar('guardarReservaAjax', { reserva: r.value }, null, 'Guardado');
        },
        'hacer-fijo': b => guardar('hacerFijoAjax', { id: b.dataset.id }, null, 'Se repetirá cada mes'),
        alcance: b => { alcance = Number(b.dataset.n); pintarProximos(); },
        'probar-cobro': b => { bootstrap.Tab.getOrCreateInstance($('mfTab-simulador')).show(); $('mfSimTipo').value = 'cobro'; $('mfSimMonto').value = b.dataset.monto; ajustarSim(); simular(); },
        /** Del plazo elegido al análisis completo, con las mismas deudas y costos. */
        'cuanto-unir': b => {
            $('mfSimTipo').value = 'unir'; $('mfSimMonto').value = ''; $('mfSimPlazo').value = b.dataset.plazo;
            ajustarSim();
            if ($('mfSimTasa').value) simular(); else $('mfSimTasa').focus();
        },
        'probar-unir': () => { bootstrap.Tab.getOrCreateInstance($('mfTab-simulador')).show(); $('mfSimTipo').value = 'unir'; $('mfSimMonto').value = ''; $('mfSimTasa').value = ''; $('mfSimPlazo').value = ''; ajustarSim(); },
        'probar-ingreso': b => { bootstrap.Tab.getOrCreateInstance($('mfTab-simulador')).show(); $('mfSimTipo').value = 'mas_ingreso'; ajustarSim(); $('mfSimMonto').value = b.dataset.monto; simular(); },
        'ver-empresas': () => { verTodas = true; pintarEnlaces(true); },
        docs: b => {
            const e = E.empresas[b.dataset.i];
            docsDe = { tipo: b.dataset.tipo, id_empresa: e.id_empresa, desde: e[b.dataset.tipo].desde };
            mesDoc = '';
            $('mfDocsTitulo').textContent = (docsDe.tipo === 'ventas' ? 'Ventas de ' : 'Compras de ') + e.empresa;
            $('mfDocsBuscar').value = '';
            $('mfDocsLista').innerHTML = '';
            $('mfDocsNota').textContent = '';
            modal('mfModalDocs').show();
            listarDocs();
        },
        'fijar-enl': async b => {
            const d = docs[b.dataset.i], v = docsDe.tipo === 'ventas', c = categorias.find(x => x.id == d.id_categoria);
            if (!await preguntar('¿Contar siempre a ' + d.nombre + '?', 'Todas sus ' + (v ? 'ventas' : 'compras') + ', las anteriores y las próximas, se contarán solas en «' + (c ? c.nombre : '') + '». Puede quitar una sin afectar a las demás.', 'Sí, contar siempre')) return;
            await guardar('fijarAjax', { documento: d.documento, id_documento: d.id, id_empresa: docsDe.id_empresa }, null, 'Se contará siempre');
            listarDocs();
        },
        'quitar-fijo-enl': async b => {
            if (!await preguntar('¿Dejar de contarlo siempre?', 'Lo que ya se contaba se mantiene. Los próximos documentos ya no entrarán por esta opción.', 'Sí, quitar')) return;
            await guardar('quitarFijoAjax', { ...fuenteDocs(), id: b.dataset.id }, null, 'Quitado');
            listarDocs();
        },
        'mes-docs': b => { mesDoc = b.dataset.mes; $('mfDocsBuscar').value = ''; listarDocs(); },
        'rol-codigo': async b => {
            const id = b.dataset.id;
            if (!await enlazar('rolCodigoAjax', { id_empleado: id }, 'Código enviado')) return;
            const r = await Swal.fire({ title: 'Escriba el código', text: 'Lo enviamos al correo de su ficha de empleado. Vence en 10 minutos.', input: 'text', inputAttributes: { inputmode: 'numeric', maxlength: 10, autocomplete: 'one-time-code' }, showCancelButton: true, confirmButtonText: 'Verificar', cancelButtonText: 'Cancelar', allowOutsideClick: false, showLoaderOnConfirm: true,
                preConfirm: async codigo => { try { await pedir('rolVerificarAjax', { id_empleado: id, codigo }); return true; } catch (e) { Swal.showValidationMessage(esc(e.message)); return false; } } });
            if (r.isConfirmed) { listo('Rol enlazado'); enlacesListos = false; cargarEnlaces(); cargarSituacion(); listar(1); }
        },
        'rol-solicitar': async b => { if (await preguntar('¿Pedir aprobación a la empresa?', 'Quien administra los empleados verá su nombre, cédula y correo. No verá sus finanzas.', 'Sí, pedir')) enlazar('rolSolicitarAjax', { id_empleado: b.dataset.id }, 'Solicitud enviada'); },
        'rol-quitar': async b => { if (await preguntar('¿Quitar el enlace con su rol?', 'Sus pagos dejarán de aparecer aquí. Para volver a enlazarlo hará falta otro código.', 'Sí, quitar')) enlazar('rolQuitarAjax', { id_empleado: b.dataset.id }, 'Enlace quitado'); },
        'nuevo-rec': b => { abrirRec(); if (b.dataset.tipo) { $('mfRecTipo').value = b.dataset.tipo; ajustarRec(); } if (b.closest('#mfPane-mes') && mesVer !== P) $('mfRecFecha').value = mesVer + '-01'; },
        'abrir-rec': b => $('mfModalRec') && abrirRec(recordatorio(b)),
        'eliminar-rec': async () => { if (await preguntar('¿Eliminar este recordatorio?', 'Ya no se le avisará. Lo que haya registrado se conserva.', 'Sí, eliminar')) guardar('eliminarRecordatorioAjax', { id: campo('mfRecForm', 'id').value }, 'mfModalRec', 'Eliminado'); },
        'hecho-rec': async b => {
            const x = recordatorio(b), sigue = x.repite === 'no' ? '' : 'Volverá a avisarle ' + (x.repite === 'mes' ? 'el próximo mes.' : 'el próximo año.');
            const hecho = () => guardar('recordatorioHechoAjax', { id: x.id, fecha: x.fecha }, null, 'Hecho');
            if (x.tipo !== 'cobrar' && x.tipo !== 'pagar') {
                if (await preguntar('¿Ya lo hizo?', x.titulo + (sigue ? '. ' + sigue : ''), 'Sí, hecho')) hecho();
                return;
            }
            const r = await Swal.fire({ icon: 'question', title: x.tipo === 'cobrar' ? '¿Registra el ingreso?' : '¿Registra el gasto?', text: 'Si ya lo anotó, elija «Solo marcar como hecho» para no contarlo dos veces. ' + sigue,
                showDenyButton: true, showCancelButton: true, confirmButtonText: 'Sí, registrar', denyButtonText: 'Solo marcar como hecho', denyButtonColor: '#6c757d', cancelButtonText: 'Cancelar' });
            if (r.isConfirmed) abrirMovRec(x);
            else if (r.isDenied) hecho();
        },
        'no-se-dio': async b => {
            const x = recordatorio(b), f = mesSiguiente(x.fecha > C.hoy ? x.fecha : C.hoy);
            const r = await Swal.fire({ icon: 'question', titleText: x.titulo, text: '¿Ya no lo espera o puede darse después?', showCancelButton: true, cancelButtonText: 'Cancelar', showConfirmButton: C.perm.actualizar, confirmButtonText: 'Pasar al ' + fecha(f), showDenyButton: C.perm.eliminar, denyButtonText: 'Ya no lo espero' });
            if (r.isConfirmed) guardar('guardarRecordatorioAjax', { id: x.id, tipo: x.tipo, titulo: x.titulo, a_quien: x.a_quien || '', monto: x.monto, fecha: f, repite: x.repite, anticipacion: x.anticipacion }, null, 'Pasó al ' + fecha(f));
            else if (r.isDenied) guardar('eliminarRecordatorioAjax', { id: x.id }, null, 'Quitado');
        },
        'posponer-rec': async b => {
            const r = await Swal.fire({ title: '¿Cuándo se lo recordamos?', text: 'La fecha en que vence no cambia.', input: 'select', inputOptions: C.posponer, inputValue: '1', showCancelButton: true, confirmButtonText: 'Guardar', cancelButtonText: 'Cancelar' });
            if (r.isConfirmed) guardar('posponerRecordatorioAjax', { id: b.dataset.id, dias: r.value }, null, 'Se lo recordaremos después');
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
    raiz.addEventListener('change', ev => {
        const k = ev.target.dataset?.mfGraf;
        if (!k) return;
        try { localStorage.setItem('mf_graf_' + k, ev.target.value); } catch (e) { return; }
        pintarSituacion();
        raiz.querySelector('[data-mf-graf="' + k + '"]')?.focus();
    });
    raiz.addEventListener('keydown', ev => {
        if ((ev.key === 'Enter' || ev.key === ' ') && ev.target.matches('tr[data-mf]')) { ev.preventDefault(); ACCIONES[ev.target.dataset.mf](ev.target); }
    });
    raiz.addEventListener('submit', ev => {
        ev.preventDefault();
        // No usar f.id: los formularios tienen un campo llamado «id» y el navegador devuelve ese campo.
        const f = ev.target, cual = f.getAttribute('id'), d = new FormData(f);
        d.append('token_guardado', token);
        if (cual === 'mfSimForm') return simular().then(() => {
            // En el celular el resultado queda debajo del formulario.
            const c = $('mfSimResultado');
            if (c.scrollIntoView && c.getBoundingClientRect().top > window.innerHeight * 0.7) c.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
        if (cual === 'mfMovForm' && claseIngreso() === 'puede') {
            return guardar('guardarRecordatorioAjax', { tipo: 'cobrar', titulo: $('mfMovDesc').value, monto: $('mfMovMonto').value, fecha: $('mfMovFecha').value, repite: 'no', anticipacion: 0, token_guardado: token }, 'mfModalMov', 'Anotado como posible');
        }
        if (cual === 'mfMovForm') return guardar('guardarMovimientoAjax', d, 'mfModalMov', esFuturo() ? 'Quedó programado' : 'Guardado');
        if (cual === 'mfDeudaForm') return guardar('guardarDeudaAjax', d, 'mfModalDeuda', 'Deuda guardada').then(ok => { if (ok) limpiarSim(); });
        if (cual === 'mfRecForm') return guardar('guardarRecordatorioAjax', d, 'mfModalRec', 'Guardado');
        if (cual === 'mfCuentasForm') return guardarCuentas();
        if (cual === 'mfFijoForm') return guardar('guardarFijoAjax', d, 'mfModalFijo', 'Guardado');
        if (cual === 'mfPagoForm') return guardar(pagoDe.que === 'deuda' ? 'pagarDeudaAjax' : 'confirmarFijoAjax', d, 'mfModalPago', 'Guardado');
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
        if (x.docMes) {
            guardarDoc('marcarMesAjax', { ...fuenteDocs(), mes: x.docMes, incluido: ev.target.checked ? 1 : 0 }, true);
        }
        if (x.doc) {
            const d = docs[x.i];
            guardarDoc('marcarDocumentoAjax', { documento: d.documento, id_documento: d.id, id_empresa: docsDe.id_empresa, [x.doc]: x.doc === 'incluido' ? (ev.target.checked ? 1 : 0) : ev.target.value }, false);
        }
        if (ev.target.id === 'mfMovCat') {
            if (ev.target.value === 'personalizar') { ev.target.value = ''; abrirCat(campo('mfMovForm', 'tipo').value); }
            $('mfCatNueva').classList.toggle('d-none', ev.target.value !== 'nueva');
        }
        if (ev.target.dataset.cat) catEditada(ev.target);
        if (ev.target.id === 'mfMesVer') { mesVer = ev.target.value; mesFilas = null; cargarMes(); }
        if (ev.target.name === 'clase') ajustarClase();
        if (ev.target.id === 'mfMovFecha' || ev.target.id === 'mfMovRepetir') ajustarFuturo();
        if (ev.target.id === 'mfPagoYa') ajustarPago();
        if (ev.target.id === 'mfDeudaYa') ajustarYaPago();
        if (['mfDeudaTipo', 'mfDeudaModoBanco', 'mfDeudaModoManual'].includes(ev.target.id)) ajustarDeuda();
        if (ev.target.id === 'mfDeudaPago') revisarDeuda();
        if (ev.target.id === 'mfSimTipo') ajustarSim();
        if (ev.target.id === 'mfRecTipo') ajustarRec();
        if (ev.target.matches('[data-iva]')) {
            const con = ev.target.checked;
            if (!await guardar('conIvaAjax', { activo: con ? 1 : 0 }, null, con ? 'Ahora ve sus valores con IVA' : 'Ahora ve sus valores sin IVA')) ev.target.checked = !con;
            else if (con) Swal.fire({ icon: 'info', titleText: 'Valores con IVA', text: notaIva(), confirmButtonText: 'Entendido' });
            if (E) pintarEnlaces();
        }
        if (ev.target.id === 'mfAvisoCorreo' && !await guardar('avisoCorreoAjax', { activo: ev.target.checked ? 1 : 0 }, null, ev.target.checked ? 'Correo activado' : 'Correo apagado')) pintarRecordatorios();
    });
    let espera;
    raiz.addEventListener('input', ev => { if (ev.target.classList?.contains('mf-tabla')) { leerTabla(); unoDeDos(); revisarDeuda(); } if (['mfDeudaSaldo', 'mfDeudaTasa', 'mfDeudaCuota', 'mfDeudaSeguros'].includes(ev.target.id)) revisarDeuda(); if (['mfDeudaCuota', 'mfDeudaPlazo'].includes(ev.target.id)) unoDeDos(); if (ev.target.id === 'mfEmpBuscar') { buscaEmpresa = ev.target.value; pintarEnlaces(true); } });
    $('mfCuentasFilas')?.addEventListener('input', totalCuentas);
    $('mfDebenBuscar')?.addEventListener('input', pintarDeben);
    $('mfDebenVencido')?.addEventListener('change', pintarDeben);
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
            if (b.dataset.mfTab === 'mes' && S && !mesFilas) cargarMes();
            if (b.dataset.mfTab === 'proximos') cargarIdeas();
            if (b.dataset.mfTab === 'enlaces') cargarEnlaces();
            if (b.dataset.mfTab === 'simulador' && ['unir', 'cuanto'].includes($('mfSimTipo').value)) simDeudas();
            if (b.dataset.mfTab === 'simulador' && $('mfSimTipo').value === 'cobro') notaDeben();
        }));
        const t = document.querySelector('#mfTabs [data-mf-tab="' + (sessionStorage.getItem('mf_tab') || '').replace(/[^a-z]/g, '') + '"]');
        if (t) bootstrap.Tab.getOrCreateInstance(t).show();
        if ($('mfPane-situacion')) new bootstrap.Tooltip($('mfPane-situacion'), { selector: '[data-mf-tip]', title: el => el.dataset.mfTip, trigger: 'hover focus', container: 'body' });
        ajustarSim();
        cargarSituacion();
        listar(1);
    });
})();
