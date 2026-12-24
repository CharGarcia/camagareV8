/* Pronósticos (Reportes): pestañas Ventas, Temporadas, Productos, Clientes, Precios de venta,
   Compras, Precios de compra y Nómina.
   Manual: docs/manual/modulos/pronosticos.md */
(function () {
    'use strict';
    const URL_MOD = window.PRONOSTICOS.url;
    const AZUL = '#257de0';
    const $ = id => document.getElementById(id);
    const form = $('form-filtros-pronosticos');
    const esc = t => String(t == null ? '' : t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const num = (v, d) => Math.abs(v).toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d });
    const dinero = v => (v < 0 ? '-$' : '$') + num(v, 2);
    const pct = (v, signo) => (v < 0 ? '-' : (signo && v > 0 ? '+' : '')) + num(v, 1) + ' %';
    const mesCorto = m => { const [a, b] = m.split('-'); return ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'][b - 1] + ' ' + a.slice(2); };
    const PORCENTAJES = ['variacion', 'desvio', 'indice', 'var_unidades', 'var_precio', 'efecto', 'margen', 'equilibrio', 'peso'];
    const ENTEROS = ['compras', 'cada', 'sin_comprar', 'personas', 'faltan'];
    const ICONOS = { fuerte: 'bi-arrow-up-circle-fill text-primary', debil: 'bi-arrow-down-circle-fill text-danger', normal: 'bi-dash-circle text-secondary', sin_confirmar: 'bi-hourglass-split text-secondary' };

    let turno = 0;        // descarta respuestas de una consulta anterior
    let datos = null;     // última respuesta
    let ganancia = null;  // null = calculando
    let filtros = '';     // filtros con los que se cargó lo que se ve (los usan PDF y Excel)
    const graficos = {};  // uno por pestaña de pronóstico
    let cargado = '';     // grupo que se está viendo tras «Mostrar»: 'ventas' | 'compras' | 'nomina' | una de LISTAS
    let lista = null;     // última respuesta de una pestaña de LISTAS
    const lectura = { productos: '', clientes: 'dejando', precios: '', costos: 'subio' }; // lectura elegida en cada lista ('' = todas)

    // Pestañas de pronóstico: mismas piezas, con su prefijo de id y sus palabras.
    const PRON = {
        ventas: { pre: 'pr-', ajax: 'generarAjax', real: 'Venta real', plural: 'ventas', Plural: 'Las ventas', de: 'de la venta' },
        compras: { pre: 'pr-compras-', ajax: 'comprasAjax', real: 'Compra real', plural: 'compras', Plural: 'Las compras', de: 'de la compra' }
    };
    const pid = (k, id) => $(PRON[k].pre + id);

    const pestana = () => (document.querySelector('#prTabs .nav-link.active') || {}).dataset?.prPestana || '';
    window.CMG_vistaReporteActual = () => ({ temporadas: 'TEMPORADAS', productos: 'PRODUCTOS', clientes: 'CLIENTES', precios: 'PRECIOS', compras: 'COMPRAS', costos: 'COSTOS', nomina: 'NOMINA' })[pestana()] || 'PRONOSTICO';

    function aviso(tipo, icono, html) {
        return '<div class="alert alert-' + tipo + ' shadow-sm rounded-3 py-2 px-3 small" role="alert"><i class="bi ' + icono + ' me-2"></i>' + html + '</div>';
    }
    function mostrar(id, si) { $(id)?.classList.toggle('d-none', !si); }

    function pedir(accion) {
        return fetch(URL_MOD + '/' + accion, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: filtros
        }).then(r => r.json()).then(j => {
            if (!j.ok) throw new Error(j.error || 'No se pudo completar la consulta.');
            return j;
        });
    }

    // ── Carga ──────────────────────────────────────────────────────────────
    // Regla: sin presionar «Mostrar» no se muestran datos (ni al entrar, ni al cambiar de
    // pestaña, ni con «Limpiar»). Ventas y Temporadas salen de la misma consulta.
    const grupo = () => LISTAS[pestana()] || PRON[pestana()] || pestana() === 'nomina' ? pestana() : 'ventas';

    function vaciar() {
        turno++;
        datos = ganancia = lista = null;
        cargado = '';
        const invita = aviso('light border', 'bi-search', 'Elija los filtros y presione <strong>Mostrar</strong>.');
        if ($('pr-temp-mensaje')) $('pr-temp-mensaje').innerHTML = invita;
        mostrar('pr-card-temporadas', false);
        Object.keys(PRON).forEach(k => vaciarPronostico(k, invita));
        vaciarNomina(invita);
        Object.keys(LISTAS).forEach(k => {
            if ($('pr-' + k + '-mensaje')) $('pr-' + k + '-mensaje').innerHTML = invita;
            mostrar('pr-' + k + '-card', false);
            indicadoresLista(k, null);
        });
        document.querySelectorAll('[data-pr-exportar]').forEach(b => { b.disabled = true; });
        $('pr-mostrar').disabled = false;
    }

    function vaciarPronostico(k, html) {
        if (!pid(k, 'mensaje')) return; // pestaña oculta para este usuario
        pid(k, 'mensaje').innerHTML = html;
        ['card-grafico', 'card-pronostico', 'card-precision'].forEach(id => mostrar(PRON[k].pre + id, false));
        pid(k, 'ganancia').innerHTML = '';
        indicadores(k, null);
    }

    function cargar() {
        vaciar();
        cargado = grupo();
        filtros = new URLSearchParams(new FormData(form)).toString();
        if (cargado === 'nomina') return cargarNomina();
        return LISTAS[cargado] ? cargarLista(cargado) : cargarPronostico(cargado);
    }

    /** Con «ventas» llegan también las Temporadas: salen de la misma consulta. */
    async function cargarPronostico(k) {
        const mio = turno;
        const boton = $('pr-mostrar');
        boton.disabled = true;
        try {
            const j = await pedir(PRON[k].ajax);
            if (mio !== turno) return;
            datos = j;
            ganancia = null;
            if (j[k]) pintarPestana(k);
            if (j.temporadas) pintarTemporadas();
            if (j.ver_ganancia) cargarGanancia(mio);
        } catch (e) {
            if (mio !== turno) return;
            datos = null;
            const html = aviso('danger', 'bi-exclamation-triangle', esc(e.message));
            vaciarPronostico(k, html);
            if (k === 'ventas') {
                mostrar('pr-card-temporadas', false);
                if ($('pr-temp-mensaje')) $('pr-temp-mensaje').innerHTML = html;
            }
        } finally {
            if (mio === turno) boton.disabled = false;
        }
    }

    async function cargarLista(k) {
        const mio = turno;
        const boton = $('pr-mostrar');
        const mensaje = $('pr-' + k + '-mensaje');
        boton.disabled = true;
        mensaje.innerHTML = aviso('light border', 'bi-hourglass-split', LISTAS[k].cargando);
        try {
            const j = await pedir(k + 'Ajax');
            if (mio !== turno) return;
            lista = j;
            pintarLista(k);
        } catch (e) {
            if (mio !== turno) return;
            lista = null;
            indicadoresLista(k, null);
            mostrar('pr-' + k + '-card', false);
            mensaje.innerHTML = aviso('danger', 'bi-exclamation-triangle', esc(e.message));
        } finally {
            if (mio === turno) boton.disabled = false;
        }
    }

    async function cargarGanancia(mio) {
        try {
            const j = await pedir('gananciaAjax');
            if (mio !== turno) return;
            ganancia = j.ganancia;
        } catch (e) {
            if (mio !== turno) return;
            ganancia = { confiable: false, error: e.message };
        }
        pintarGanancia();
        pintarPronostico('ventas');
    }

    // ── Tablas ─────────────────────────────────────────────────────────────
    function celda(clave, v) {
        if (v == null || v === '') return '<span class="text-muted">—</span>';
        if (typeof v !== 'number') return esc(v);
        if (ENTEROS.includes(clave)) return num(v, 0);
        if (clave === 'uds' || clave === 'uds_antes') return num(v, 2);
        if (clave === 'precio' || clave === 'precio_antes') return '$' + num(v, v < 1 ? 4 : 2);
        return PORCENTAJES.includes(clave) ? pct(v, !['desvio', 'margen', 'peso'].includes(clave)) : dinero(v);
    }
    function tabla(id, columnas, filas, pintar) {
        const t = $(id);
        t.tHead.innerHTML = '<tr>' + columnas.map(c => '<th class="' + c.clase + '"' + (c.tip ? ' title="' + esc(c.tip) + '"' : '') + '>' + esc(c.titulo) + '</th>').join('') + '</tr>';
        t.tBodies[0].innerHTML = filas.map(f => '<tr>' + columnas.map(c => pintar(c, f)).join('') + '</tr>').join('');
    }
    const td = (c, html) => '<td class="' + c.clase + '">' + html + '</td>';

    // ── Pestañas Ventas y Compras ─────────────────────────────────────────────────────
    function indicadores(p, v) {
        const poner = (k, t) => { pid(p, 'kpi-' + k).textContent = t; };
        const listo = v && v.estado === 'ok';
        poner('cierre', listo ? dinero(v.cierre.valor) : '—');
        poner('vendido', v ? dinero(v.vendido) : '—');
        poner('total', listo ? dinero(v.total) : '—');
        poner('error', listo && v.error != null ? pct(v.error) : '—');
        pid(p, 'kpi-cierre-lbl').textContent = v ? 'Cierre estimado de ' + v.mes_actual : 'Cierre estimado del mes';
        pid(p, 'kpi-total-lbl').textContent = listo ? 'Próximos ' + v.horizonte + ' meses' : 'Próximos meses';
    }

    function mensajePronostico(k, v) {
        const t = PRON[k];
        const pausa = v.pausa ? ' Hubo una pausa de varios meses sin ' + t.plural + ': solo se usa lo posterior a ella.' : '';
        const meses = v.meses_historial + (v.meses_historial === 1 ? ' mes cerrado' : ' meses cerrados');
        if (v.estado === 'poco_historial') {
            return aviso('warning', 'bi-hourglass-split', '<strong>Todavía no hay historial suficiente para pronosticar.</strong> Hay ' + meses
                + ' de ' + t.plural + ' con estos filtros y se necesitan al menos 6. ' + (v.meses_faltan === 1 ? 'Falta ' : 'Faltan ') + v.meses_faltan + '.' + pausa);
        }
        if (v.estado === 'sin_ventas_recientes') {
            return aviso('warning', 'bi-pause-circle', '<strong>No hay ' + t.plural + ' en los últimos 3 meses cerrados con estos filtros.</strong> Un pronóstico no tendría en qué apoyarse.');
        }
        if (v.estado === 'pocos_meses_con_ventas') {
            return aviso('warning', 'bi-calendar-x', '<strong>' + t.Plural + ' son muy salteadas con estos filtros.</strong> Hay demasiados meses sin ' + t.plural + ' para pronosticar con seriedad.');
        }
        const p = [];
        p.push('<strong>' + esc(v.mes_actual) + ' cerraría en unos ' + dinero(v.cierre.valor) + '</strong>, probablemente entre '
            + dinero(v.cierre.min) + ' y ' + dinero(v.cierre.max) + '. A esta altura del mes suele estar hecho el ' + pct(v.avance) + ' ' + t.de + '.');
        if (v.crecimiento != null) {
            p.push('Los próximos ' + v.horizonte + ' meses sumarían ' + dinero(v.total) + ': ' + pct(Math.abs(v.crecimiento))
                + (v.crecimiento >= 0 ? ' más' : ' menos') + ' que los mismos meses del año anterior.');
        }
        if (v.horizonte < Number($('pr-horizonte').value)) {
            p.push('Se muestran ' + v.horizonte + ' meses porque hay ' + meses + ' de historial.');
        }
        return aviso('info', 'bi-info-circle', p.join(' ') + pausa);
    }

    function pintarPestana(k) {
        const v = datos[k];
        const listo = v.estado === 'ok';
        indicadores(k, v);
        pid(k, 'mensaje').innerHTML = mensajePronostico(k, v);
        pid(k, 'ganancia').innerHTML = '';
        mostrar(PRON[k].pre + 'card-grafico', v.historia.length > 0);
        mostrar(PRON[k].pre + 'card-pronostico', listo);
        mostrar(PRON[k].pre + 'card-precision', listo);
        document.querySelectorAll('[data-pr-de="' + k + '"]').forEach(b => { b.disabled = !listo; });
        if (pestana() === k) dibujar(k);
        if (!listo) return;
        pid(k, 'metodo').textContent = 'Método elegido: ' + v.metodo;
        pintarPronostico(k);
        tabla(PRON[k].pre + 'tabla-precision', datos.columnas_precision, v.precision, (c, f) => td(c, celda(c.clave, f[c.clave])));
        const e = v.error;
        pid(k, 'precision-txt').textContent = e == null ? ''
            : 'Se pronosticó cada mes ya cerrado usando solo lo que se sabía antes. En promedio se desvió ' + pct(e) + ': '
            + (e <= 10 ? 'precisión muy buena.' : e <= 20 ? 'precisión buena.' : e <= 35 ? 'precisión regular; use el rango, no el valor exacto.'
                : 'precisión baja; tómelo solo como una referencia.');
    }

    function pintarPronostico(k) {
        const calculando = datos.ver_ganancia && ganancia === null;
        tabla(PRON[k].pre + 'tabla-pronostico', datos['columnas_' + k], datos[k].filas, (c, f) => {
            if (c.clave === 'ganancia') {
                if (calculando) return td(c, '<span class="text-muted">Calculando…</span>');
                const m = ganancia && ganancia.margen;
                return td(c, celda('ganancia', m == null ? null : f.pronostico * m / 100));
            }
            if (c.clave === 'tipo') {
                return td(c, '<span class="badge bg-' + (f.vendido != null ? 'success' : 'primary') + ' bg-opacity-10 text-' + (f.vendido != null ? 'success' : 'primary') + '">' + esc(f.tipo) + '</span>');
            }
            const t = celda(c.clave, f[c.clave]);
            return td(c, c.clave === 'pronostico' ? '<strong>' + t + '</strong>' : t);
        });
    }

    function pintarGanancia() {
        const g = ganancia;
        const caja = $('pr-ganancia');
        if (g.error) {
            caja.innerHTML = aviso('warning', 'bi-exclamation-triangle', 'No se pudo calcular la ganancia: ' + esc(g.error));
        } else if (g.confiable) {
            caja.innerHTML = aviso('light border', 'bi-cash-coin', '<strong>Ganancia estimada con un margen de ' + pct(g.margen)
                + '</strong>, el de los últimos 12 meses. Tiene costo el ' + pct(g.cobertura) + ' de lo vendido. Es ganancia sobre el costo de los productos: no descuenta sueldos, arriendo ni otros gastos.');
        } else {
            const lista = g.sin_costo.map(p => '<li>' + esc((p.codigo ? p.codigo + ' · ' : '') + p.nombre) + ' <span class="text-muted">(' + dinero(p.venta) + ')</span></li>').join('');
            caja.innerHTML = aviso('light border', 'bi-cash-coin', '<strong>Tiene costo en el ' + pct(g.cobertura) + ' de lo vendido en los últimos 12 meses.</strong> Para estimar la ganancia hace falta al menos el '
                + num(g.cobertura_minima, 0) + ' %; con menos, saldría más alta de lo que es.'
                + (lista ? '<div class="mt-1">Empiece por registrar el costo de estos productos, los que más vendió sin costo'
                    + (g.sin_costo_total > g.sin_costo.length ? ' (' + g.sin_costo.length + ' de ' + g.sin_costo_total + ')' : '') + ':</div><ul class="mb-0">' + lista + '</ul>' : ''));
        }
    }

    function dibujar(k) {
        if (!datos || !datos[k] || typeof Chart === 'undefined') return;
        const v = datos[k], real = PRON[k].real;
        const h = v.historia, f = v.filas;
        if (graficos[k]) { graficos[k].destroy(); graficos[k] = null; }
        if (!h.length) return;
        const vacios = Array(Math.max(0, h.length - 1)).fill(null);
        const ultimo = h[h.length - 1].venta;
        // El pronóstico y su rango nacen en el último mes cerrado, para que la línea no se corte.
        const desde = k => f.length ? vacios.concat([ultimo], f.map(x => x[k])) : [];
        const banda = { borderWidth: 0, pointRadius: 0, pointHoverRadius: 0, backgroundColor: 'rgba(37,125,224,.18)', tension: 0 };
        const linea = { borderColor: AZUL, backgroundColor: AZUL, borderWidth: 2, pointRadius: 0, pointHoverRadius: 5, tension: 0 };
        document.querySelectorAll('#' + PRON[k].pre + 'leyenda > span').forEach((s, i) => { s.hidden = i > 0 && !f.length; });
        graficos[k] = new Chart(pid(k, 'canvas'), {
            type: 'line',
            data: {
                labels: h.map(x => mesCorto(x.mes)).concat(f.map(x => mesCorto(x.clave))),
                datasets: [
                    Object.assign({ label: 'Máximo', data: desde('maximo'), fill: '+1' }, banda),
                    Object.assign({ label: 'Mínimo', data: desde('minimo'), fill: false }, banda),
                    Object.assign({ label: 'Pronóstico', data: desde('pronostico'), borderDash: [6, 4] }, linea),
                    Object.assign({ label: real, data: h.map(x => x.venta) }, linea)
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false, animation: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        // En el punto de unión solo vale el dato real.
                        filter: i => i.dataset.label === real || i.dataIndex >= h.length,
                        itemSort: (a, b) => [real, 'Máximo', 'Pronóstico', 'Mínimo'].indexOf(a.dataset.label) - [real, 'Máximo', 'Pronóstico', 'Mínimo'].indexOf(b.dataset.label),
                        callbacks: { label: i => i.dataset.label + ': ' + dinero(i.parsed.y) }
                    }
                },
                scales: {
                    x: { grid: { display: false }, ticks: { color: '#6c757d', maxRotation: 0, autoSkipPadding: 12 } },
                    y: { beginAtZero: true, border: { display: false }, grid: { color: '#eef0f2' }, ticks: { color: '#6c757d', maxTicksLimit: 6, callback: x => '$' + Number(x).toLocaleString('en-US') } }
                }
            }
        });
    }

    // ── Pestaña Nómina ─────────────────────────────────────────────────────
    let nomina = null; // última respuesta

    function vaciarNomina(html) {
        nomina = null;
        if (!$('pr-nomina-mensaje')) return; // pestaña oculta para este usuario
        $('pr-nomina-mensaje').innerHTML = html;
        ['grafico', 'nomina', 'decimos', 'roles'].forEach(k => mostrar('pr-nomina-card-' + k, false));
        indicadoresNomina(null);
    }

    function indicadoresNomina(p) {
        const poner = (k, valor, texto) => {
            $('pr-nomina-kpi-' + k).textContent = p && valor != null ? valor : '—';
            $('pr-nomina-kpi-' + k + '-lbl').textContent = texto;
        };
        poner('mes', p && dinero(p.mes.costo), p ? 'Sueldos e IESS, ' + p.mes.nombre : 'Sueldos e IESS del mes');
        poner('apartar', p && dinero(p.apartar), 'Apartar al mes para décimos');
        poner('pesado', p && dinero(p.pesado.total), p ? 'Más pesado: ' + p.pesado.nombre : 'Mes más pesado');
        poner('peso', p && p.peso != null ? pct(p.peso) : null, 'Parte de la venta');
    }

    async function cargarNomina() {
        const mio = turno;
        const boton = $('pr-mostrar');
        boton.disabled = true;
        $('pr-nomina-mensaje').innerHTML = aviso('light border', 'bi-hourglass-split', 'Calculando la nómina de cada mes…');
        try {
            const j = await pedir('nominaAjax');
            if (mio !== turno) return;
            nomina = j;
            pintarNomina();
        } catch (e) {
            if (mio === turno) vaciarNomina(aviso('danger', 'bi-exclamation-triangle', esc(e.message)));
        } finally {
            if (mio === turno) boton.disabled = false;
        }
    }

    function mensajeNomina(p) {
        const t = ['<strong>' + esc(p.mes.nombre) + ' cuesta ' + dinero(p.mes.costo) + '</strong> entre sueldos e IESS de la empresa.'];
        if (p.pesado.decimos > 0) {
            t.push('El mes más pesado es <strong>' + esc(p.pesado.nombre) + '</strong>, con ' + dinero(p.pesado.total) + ': ' + dinero(p.pesado.decimos) + ' son décimos.');
        }
        if (p.apartar > 0) t.push('Para llegar sin apuros, conviene apartar unos <strong>' + dinero(p.apartar) + ' al mes</strong>.');
        if (p.peso != null) t.push('De cada $100 que vendería, ' + dinero(p.peso) + ' se van en nómina.');
        else if (!p.ver_venta) t.push('No se compara con la venta porque usted no ve las ventas de toda la empresa.');
        else t.push('No se compara con la venta porque no hay historial suficiente para pronosticarla.');

        const a = [], n = p.avisos;
        if (n.sin_roles) a.push('No hay roles mensuales de producción en el último año: se calcula solo con las fichas, sin horas extra ni comisiones.');
        if (n.diferencia) a.push('La estimación (' + dinero(n.diferencia.estimado) + ') es ' + pct(Math.abs(n.diferencia.pct)) + (n.diferencia.pct > 0 ? ' mayor' : ' menor') + ' que el rol de ' + esc(n.diferencia.mes) + ' (' + dinero(n.diferencia.real)
            + '). Suele deberse a ingresos o salidas de personal; si no los hubo, revise los sueldos y los períodos en las fichas.');
        if (n.sin_periodo) a.push(n.sin_periodo + (n.sin_periodo === 1 ? ' empleado activo no tiene' : ' empleados activos no tienen') + ' período de trabajo vigente y no ' + (n.sin_periodo === 1 ? 'entra' : 'entran') + ' en el cálculo.');
        if (n.sin_sueldo) a.push(n.sin_sueldo + (n.sin_sueldo === 1 ? ' empleado no tiene' : ' empleados no tienen') + ' sueldo en su ficha.');
        if (p.sbu) a.push('Se usa el salario básico de ' + p.sbu.anio + ' (' + dinero(p.sbu.valor) + '). Si sube, el costo será mayor.');
        return aviso('info', 'bi-info-circle', t.join(' '))
            + (a.length ? aviso('warning', 'bi-exclamation-triangle', a.length === 1 ? a[0] : 'Tenga en cuenta:<ul class="mb-0"><li>' + a.join('</li><li>') + '</li></ul>') : '');
    }

    function pintarNomina() {
        const p = nomina.nomina;
        const listo = p.estado === 'ok';
        indicadoresNomina(listo ? p : null);
        $('pr-nomina-mensaje').innerHTML = listo ? mensajeNomina(p)
            : aviso('warning', 'bi-person-x', '<strong>No hay empleados con qué calcular.</strong> Se necesitan empleados activos, con sueldo y con su período de trabajo registrado en la ficha.');
        mostrar('pr-nomina-card-grafico', listo);
        mostrar('pr-nomina-card-nomina', listo);
        mostrar('pr-nomina-card-decimos', listo && p.decimos.length > 0);
        mostrar('pr-nomina-card-roles', listo && p.historia.length > 0);
        document.querySelectorAll('[data-pr-de="nomina"]').forEach(b => { b.disabled = !listo; });
        if (!listo) return;
        const pintar = (c, f) => {
            if (c.clave === 'tipo' || c.clave === 'origen') {
                const color = f[c.clave] === 'Estimado' ? 'primary' : 'success';
                return td(c, '<span class="badge bg-' + color + ' bg-opacity-10 text-' + color + '">' + esc(f[c.clave]) + '</span>');
            }
            const t = celda(c.clave, c.clave === 'decimos' && !f.decimos ? null : f[c.clave]);
            return td(c, c.clave === 'total' || c.clave === 'valor' ? '<strong>' + t + '</strong>' : t);
        };
        tabla('pr-nomina-tabla-nomina', nomina.columnas_nomina, p.filas, pintar);
        tabla('pr-nomina-tabla-decimos', nomina.columnas_decimos, p.decimos, pintar);
        tabla('pr-nomina-tabla-roles', nomina.columnas_roles, p.historia.slice().reverse(), pintar);
        if (pestana() === 'nomina') dibujarNomina();
    }

    function dibujarNomina() {
        if (!nomina || nomina.nomina.estado !== 'ok' || typeof Chart === 'undefined') return;
        if (graficos.nomina) { graficos.nomina.destroy(); graficos.nomina = null; }
        const p = nomina.nomina, x = p.historia.concat(p.filas);
        const corte = x.findIndex(f => f.tipo === 'Estimado');
        const serie = (label, k, color) => ({ label: label, data: x.map(f => f[k]), backgroundColor: color, borderColor: '#fff', borderWidth: { top: 2 }, maxBarThickness: 38, stack: 'n' });
        graficos.nomina = new Chart($('pr-nomina-canvas'), {
            type: 'bar',
            data: {
                labels: x.map(f => mesCorto(f.clave)),
                datasets: [serie('Sueldos e ingresos', 'rol', AZUL), serie('IESS de la empresa', 'iess', '#f47230'), serie('Décimos', 'decimos', '#00b894')]
            },
            options: {
                responsive: true, maintainAspectRatio: false, animation: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        filter: i => i.parsed.y > 0,
                        callbacks: {
                            title: i => i.length ? x[i[0].dataIndex].mes + (x[i[0].dataIndex].tipo === 'Estimado' ? ' (estimado)' : '') : '',
                            label: i => i.dataset.label + ': ' + dinero(i.parsed.y),
                            footer: i => i.length ? 'Total: ' + dinero(x[i[0].dataIndex].total) : ''
                        }
                    }
                },
                scales: {
                    x: { stacked: true, grid: { display: false }, ticks: { color: '#6c757d', maxRotation: 0, autoSkipPadding: 12 } },
                    y: { stacked: true, beginAtZero: true, border: { display: false }, grid: { color: '#eef0f2' }, ticks: { color: '#6c757d', maxTicksLimit: 6, callback: v => '$' + Number(v).toLocaleString('en-US') } }
                }
            },
            plugins: [{
                // Línea entrecortada donde termina lo real y empieza lo estimado.
                id: 'corte',
                afterDatasetsDraw(c) {
                    if (corte < 1) return;
                    const px = (c.scales.x.getPixelForValue(corte - 1) + c.scales.x.getPixelForValue(corte)) / 2;
                    c.ctx.save();
                    c.ctx.strokeStyle = '#6c757d';
                    c.ctx.setLineDash([5, 4]);
                    c.ctx.beginPath();
                    c.ctx.moveTo(px, c.chartArea.top);
                    c.ctx.lineTo(px, c.chartArea.bottom);
                    c.ctx.stroke();
                    c.ctx.restore();
                }
            }]
        });
    }

    // ── Pestaña Temporadas ─────────────────────────────────────────────────
    /** Azul = más de lo normal, rojo = menos; gris cerca de cero. Siempre claro, para leer el texto. */
    function color(p) {
        if (p == null) return '';
        if (Math.abs(p) < 5) return '#efefef';
        const a = (0.15 + 0.45 * Math.min(1, Math.abs(p) / 50)).toFixed(2);
        return p > 0 ? 'rgba(37,125,224,' + a + ')' : 'rgba(236,70,71,' + a + ')';
    }

    function pintarTemporadas() {
        const t = datos.temporadas;
        const hay = t.meses_historial > 0;
        const nombres = l => t.filas.filter(f => f.lectura === l).sort((a, b) => Math.abs(b.indice) - Math.abs(a.indice)).map(f => f.mes + ' (' + pct(f.indice, true) + ')').join(', ');
        let html;
        if (!hay) {
            html = aviso('warning', 'bi-calendar-x', 'No hay meses cerrados con ventas para estos filtros.');
        } else if (t.meses_faltan > 0) {
            html = aviso('warning', 'bi-hourglass-split', '<strong>Aún no se pueden confirmar temporadas.</strong> Hay ' + t.meses_historial
                + (t.meses_historial === 1 ? ' mes' : ' meses') + ' de historial y se necesitan 24, para ver si lo mismo se repite en dos años. ' + (t.meses_faltan === 1 ? 'Falta ' : 'Faltan ') + t.meses_faltan + '. El mapa muestra lo que hay hasta ahora.');
        } else {
            const f = nombres('fuerte'), d = nombres('debil');
            html = aviso('info', 'bi-info-circle', !f && !d ? '<strong>No hay temporadas marcadas:</strong> ningún mes se aparta de lo normal de forma repetida.'
                : (f ? '<strong>Meses fuertes:</strong> ' + esc(f) + '. ' : '') + (d ? '<strong>Meses débiles:</strong> ' + esc(d) + '.' : ''));
        }
        $('pr-temp-mensaje').innerHTML = html;
        mostrar('pr-card-temporadas', hay);
        document.querySelectorAll('[data-pr-de="temporadas"]').forEach(b => { b.disabled = !hay; });
        if (!hay) return;

        const cols = datos.columnas_temporadas.slice();
        cols.splice(1, 0, ...t.anios.map(a => ({ clave: 'a' + a, anio: a, titulo: String(a), clase: 'text-end' })));
        tabla('pr-tabla-temporadas', cols, t.filas, (c, f) => {
            if (c.anio) {
                const x = f.anios[c.anio];
                if (!x) return '<td class="pr-celda"><span class="text-muted">—</span></td>';
                return '<td class="pr-celda" style="background-color:' + color(x.pct) + '"' + (x.pct == null ? '' : ' title="' + esc(f.mes + ' ' + c.anio + ': ' + pct(x.pct, true) + ' contra un mes normal de esa época') + '"') + '>'
                    + dinero(x.venta) + (x.pct == null ? '' : '<small>' + pct(x.pct, true) + '</small>') + '</td>';
            }
            if (c.clave === 'lectura') return td(c, '<i class="bi ' + ICONOS[f.lectura] + ' me-1"></i>' + esc(t.lecturas[f.lectura]));
            if (c.clave === 'mes') return td(c, '<strong>' + esc(f.mes) + '</strong>');
            return td(c, celda(c.clave, f[c.clave]));
        });
    }

    // ── Pestañas Productos, Clientes, Precios y Precios de compra ──────────────────────────────────────
    /** Línea de los últimos 12 meses, con el último punto marcado. */
    function linea(v, nombre) {
        const max = Math.max(...v, 0.01), an = 90, al = 20, paso = v.length > 1 ? (an - 6) / (v.length - 1) : 0;
        const xy = v.map((y, i) => [(3 + i * paso).toFixed(1), (al - 3 - Math.max(0, y) / max * (al - 6)).toFixed(1)]);
        const u = xy[xy.length - 1];
        return '<svg width="' + an + '" height="' + al + '" role="img" aria-label="' + esc('Ventas de los últimos meses de ' + nombre) + '"><title>'
            + esc(v.map(dinero).join(' · ')) + '</title><polyline points="' + xy.map(p => p.join(',')).join(' ') + '" fill="none" stroke="' + AZUL + '" stroke-width="1.5"/>'
            + '<circle cx="' + u[0] + '" cy="' + u[1] + '" r="2.5" fill="' + AZUL + '"/></svg>';
    }

    function mensajeProductos(p) {
        if (p.estado !== 'ok') {
            return aviso('warning', 'bi-hourglass-split', '<strong>Todavía no hay historial suficiente para comparar.</strong> Hay ' + p.meses_historial
                + (p.meses_historial === 1 ? ' mes cerrado' : ' meses cerrados') + ' con estos filtros y se necesitan ' + (2 * p.ventana) + '.');
        }
        let t = 'Se compara el promedio mensual de <strong>' + esc(p.periodo_ahora) + '</strong> con el de <strong>' + esc(p.periodo_antes) + '</strong>.';
        if (p.negocio != null) {
            t += ' En conjunto, la venta ' + (Math.abs(p.negocio) < 0.05 ? 'no cambió' : (p.negocio > 0 ? 'subió ' : 'bajó ') + pct(Math.abs(p.negocio))) + '.';
        }
        if (p.base === 'anterior') {
            t += (p.pedida === 'anio' ? ' No hay historial para comparar con el año anterior, así que se usan los meses previos.' : '')
                + ' Parte del cambio puede deberse a la temporada.';
        }
        return aviso('info', 'bi-info-circle', t);
    }

    function mensajeClientes(p) {
        const r = p.resumen.dejando, d = p.resumen.dejo;
        let t = r.cuantos
            ? '<strong>' + r.cuantos + (r.cuantos === 1 ? ' cliente ya se pasó' : ' clientes ya se pasaron') + ' de su ritmo de compra.</strong> Compraba' + (r.cuantos === 1 ? '' : 'n') + ' ' + dinero(r.mensual) + ' al mes: son los primeros a quienes conviene llamar.'
            : '<strong>Ningún cliente se ha pasado de su ritmo de compra recientemente.</strong>';
        if (d.cuantos) t += ' ' + (d.cuantos === 1 ? 'Otro lleva' : 'Otros ' + d.cuantos + ' llevan') + ' más tiempo sin comprar.';
        if (p.consumidor_final > 0) t += ' No se incluye a consumidor final.';
        return aviso('info', 'bi-info-circle', t);
    }

    function mensajePrecios(p) {
        if (p.estado !== 'ok') {
            return aviso('warning', 'bi-hourglass-split', '<strong>Todavía no hay historial suficiente para revisar precios.</strong> Hay ' + p.meses_historial
                + (p.meses_historial === 1 ? ' mes cerrado' : ' meses cerrados') + ' con estos filtros y se necesitan 6.');
        }
        const n = ['subio_menos', 'subio_igual', 'bajo_mas', 'bajo_igual', 'dudoso'].reduce((s, l) => s + p.resumen[l].cuantos, 0);
        let t = n ? 'En el último año ' + (n === 1 ? 'cambió de precio <strong>1 producto</strong>' : 'cambiaron de precio <strong>' + n + ' productos</strong>')
            + '. El efecto ya descuenta cómo se movió el resto del negocio, pero otras causas (una promoción, un competidor) también influyen: tómelo como una pista.'
            : 'No se ven cambios claros de precio en el último año.';
        if (p.ver_ganancia) {
            t += p.con_costo
                ? ' <strong>Unidades para ganar igual</strong> supone que el precio ' + (p.simular > 0 ? 'sube ' : 'baja ') + Math.abs(p.simular) + ' %: '
                    + (p.simular > 0 ? 'es lo máximo que podría perder en unidades sin ganar menos.' : 'es lo que tendría que vender de más para no ganar menos.')
                    + ' Hay costo en ' + p.con_costo + ' de ' + Object.values(p.resumen).reduce((s, r) => s + r.cuantos, 0) + ' productos.'
                : ' Ningún producto tiene costo registrado, así que no se puede calcular la ganancia.';
        }
        return aviso('info', 'bi-info-circle', t);
    }

    function mensajeCostos(p) {
        const s = p.resumen.subio, b = p.resumen.bajo, neto = s.impacto + b.impacto;
        const cuantos = n => n + (n === 1 ? ' producto' : ' productos');
        let t = s.cuantos
            ? '<strong>' + cuantos(s.cuantos) + (s.cuantos === 1 ? ' subió' : ' subieron') + ' de precio</strong>: le cuestan ' + dinero(s.impacto) + ' más al mes.'
            : '<strong>Ningún producto subió de precio.</strong>';
        if (b.cuantos) t += ' ' + cuantos(b.cuantos) + (b.cuantos === 1 ? ' bajó' : ' bajaron') + ', y le ahorran ' + dinero(-b.impacto) + '. En total, ' + (Math.abs(neto) < 0.01 ? 'paga casi lo mismo' : neto > 0 ? 'paga ' + dinero(neto) + ' más' : 'paga ' + dinero(-neto) + ' menos') + ' al mes.';
        t += ' Se compara lo comprado desde el ' + esc(p.desde) + ' con la última compra anterior al mismo proveedor.';
        if (p.resumen.revisar.cuantos) t += ' En <strong>Cambio muy grande</strong> suele haber otra presentación (caja en vez de unidad): revise esas facturas.';
        return aviso('info', 'bi-info-circle', t);
    }

    /** Lo propio de cada lista; todo lo demás es común. `dinero` = campo que suma su resumen. */
    const LISTAS = {
        productos: {
            cargando: 'Comparando productos…', uno: ' producto', varios: ' productos', dinero: 'cambio', kpis: ['cae', 'dejo', 'sube', 'nuevo'],
            primeros: 'Los cambios más grandes: ', vacio: 'No se vendieron productos en los períodos comparados con estos filtros.', mensaje: mensajeProductos,
            iconos: {
                cae: 'bi-arrow-down-circle-fill text-danger', dejo: 'bi-x-circle-fill text-danger', sube: 'bi-arrow-up-circle-fill text-primary',
                nuevo: 'bi-stars text-secondary', estable: 'bi-dash-circle text-secondary', esporadico: 'bi-question-circle text-secondary'
            }
        },
        clientes: {
            cargando: 'Revisando el ritmo de cada cliente…', uno: ' cliente', varios: ' clientes', dinero: 'mensual', kpis: ['dejando', 'dejo', 'al_dia'],
            primeros: 'Los que más compran: ', vacio: 'No hay clientes con compras en los últimos 24 meses con estos filtros.', mensaje: mensajeClientes,
            iconos: {
                dejando: 'bi-exclamation-circle-fill text-warning', dejo: 'bi-x-circle-fill text-danger',
                al_dia: 'bi-check-circle-fill text-success', ocasional: 'bi-question-circle text-secondary'
            }
        },
        precios: {
            cargando: 'Revisando los precios cobrados…', uno: ' producto', varios: ' productos', dinero: 'impacto', kpis: ['subio_menos', 'subio_igual', 'bajo_mas', 'bajo_igual'],
            primeros: 'Los de mayor efecto: ', vacio: 'No se vendieron productos en los últimos 6 meses con estos filtros.', mensaje: mensajePrecios,
            iconos: {
                subio_menos: 'bi-arrow-up-circle-fill text-danger', subio_igual: 'bi-arrow-up-circle-fill text-success', bajo_mas: 'bi-arrow-down-circle-fill text-primary',
                bajo_igual: 'bi-arrow-down-circle-fill text-warning', dudoso: 'bi-question-circle text-secondary', sin_cambio: 'bi-dash-circle text-secondary', pocos: 'bi-hourglass-split text-secondary'
            }
        },
        costos: {
            cargando: 'Comparando los precios de sus proveedores…', uno: ' producto', varios: ' productos', dinero: 'impacto', kpis: ['subio', 'bajo'],
            primeros: 'Los de mayor efecto: ', vacio: 'No hay compras en los meses elegidos.', mensaje: mensajeCostos,
            iconos: {
                subio: 'bi-arrow-up-circle-fill text-danger', bajo: 'bi-arrow-down-circle-fill text-success', igual: 'bi-dash-circle text-secondary',
                variable: 'bi-shuffle text-secondary', revisar: 'bi-exclamation-circle-fill text-warning', nuevo: 'bi-stars text-secondary'
            }
        }
    };

    function indicadoresLista(k, p) {
        LISTAS[k].kpis.forEach(l => {
            const x = $('pr-' + k + '-' + l);
            if (!x) return; // pestaña oculta para este usuario
            const r = p && p.estado === 'ok' ? p.resumen[l] : null;
            x.textContent = r ? r.cuantos + ' · ' + dinero(r[LISTAS[k].dinero]) : '—';
        });
    }

    function pintarLista(k) {
        const p = lista.lista;
        const hay = p.estado === 'ok' && p.filas.length > 0;
        indicadoresLista(k, p);
        const buscado = p.estado === 'ok' && p.buscado;
        $('pr-' + k + '-mensaje').innerHTML = buscado ? aviso(hay ? 'info' : 'warning', 'bi-search', (hay ? 'Solo se muestra lo que coincide con' : 'No hay resultados para')
            + ' <strong>' + esc(buscado) + '</strong>. Para verlo todo, borre la búsqueda y presione <strong>Mostrar</strong>.') : p.estado === 'ok' && !hay ? aviso('warning', 'bi-calendar-x', LISTAS[k].vacio) : LISTAS[k].mensaje(p);
        mostrar('pr-' + k + '-card', hay);
        document.querySelectorAll('[data-pr-de="' + k + '"]').forEach(b => { b.disabled = !hay; });
        if (!hay) return;
        // Al llegar datos nuevos se conserva la lectura elegida si todavía tiene filas; al buscar
        // se ven todas, para que lo buscado no quede escondido en otra lectura.
        if (buscado || lectura[k] && !p.resumen[lectura[k]].cuantos) lectura[k] = '';
        pintarFilas(k);
    }

    function pintarFilas(k) {
        const p = lista.lista, def = LISTAS[k], textos = window.PRONOSTICOS.lecturas[k], elegida = lectura[k];
        const total = Object.values(p.resumen).reduce((s, r) => s + r.cuantos, 0);
        const boton = (l, texto, n) => '<button type="button" class="btn btn-outline-secondary' + (l === elegida ? ' active' : '') + '" data-pr-lectura="' + l + '" aria-pressed="' + (l === elegida) + '">'
            + esc(texto) + ' (' + n + ')</button>';
        $('pr-' + k + '-lecturas').innerHTML = boton('', 'Todos', total) + Object.keys(textos).filter(l => p.resumen[l].cuantos).map(l => boton(l, textos[l], p.resumen[l].cuantos)).join('');
        const filas = p.filas.filter(f => !elegida || f.lectura === elegida);
        const de = elegida ? p.resumen[elegida].cuantos : total;
        $('pr-' + k + '-cuenta').textContent = filas.length < de
            ? def.primeros + filas.length + ' de ' + de + '. El Excel los lleva todos.' : de + (de === 1 ? def.uno : def.varios);
        tabla('pr-' + k + '-tabla', lista.columnas, filas, (c, f) => {
            const v = f[c.clave];
            if (c.clave === 'lectura') return td(c, '<i class="bi ' + def.iconos[v] + ' me-1"></i>' + esc(textos[v]));
            if (c.clave === 'tendencia') return td(c, linea(v, f.producto));
            if (c.clave === 'producto' || c.clave === 'cliente' || c.clave === 'proveedor') return '<td title="' + esc(v) + '" style="max-width:340px;overflow:hidden;text-overflow:ellipsis;">' + esc(v) + '</td>';
            const t = celda(c.clave, v);
            if (c.clave === 'cambio' || (c.clave === 'impacto' && v != null)) return td(c, '<strong>' + (v > 0 ? '+' : '') + t + '</strong>');
            return td(c, c.clave === 'mensual' ? '<strong>' + t + '</strong>' : t);
        });
    }

    // ── Buscador con lista de sugerencias ──────────────────────────────────
    // Elegir una solo llena el campo: los datos salen al presionar «Mostrar», como siempre.
    function buscador(input) {
        const k = input.dataset.prBuscar;
        const elegido = $('pr-elegido-' + k), lista = $('pr-sugerencias-' + k);
        let espera = null, pedido = 0, items = [], activo = -1;

        function cerrar() {
            clearTimeout(espera);
            pedido++; // descarta una respuesta que venga en camino
            activo = -1;
            lista.classList.add('d-none');
            input.setAttribute('aria-expanded', 'false');
        }
        function pintar() {
            lista.innerHTML = items.length
                ? items.map((x, i) => '<button type="button" role="option" tabindex="-1" aria-selected="' + (i === activo) + '" class="list-group-item list-group-item-action py-1 px-2'
                    + (i === activo ? ' active' : '') + '" data-i="' + i + '" style="font-size:.78rem;"><strong>' + esc(x.nombre) + '</strong>' + (x.clave ? '<br><small>' + esc(x.clave) + '</small>' : '') + '</button>').join('')
                : '<div class="list-group-item text-muted small py-1 px-2">No se encontraron coincidencias</div>';
            lista.classList.remove('d-none');
            input.setAttribute('aria-expanded', 'true');
        }
        function elegir(i) {
            const x = items[i];
            input.value = x.clave ? x.clave + ' - ' + x.nombre : x.nombre;
            elegido.value = x.clave;
            cerrar();
        }
        input.addEventListener('input', () => {
            elegido.value = '';
            cerrar();
            const q = input.value.trim();
            if (q.length < 2) return;
            espera = setTimeout(async () => {
                const mio = pedido;
                const alcance = $('pr-alcance') ? '&alcance=' + encodeURIComponent($('pr-alcance').value) : '';
                try {
                    const j = await fetch(URL_MOD + '/sugerirAjax?pestana=' + k + '&q=' + encodeURIComponent(q) + alcance, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(r => r.json());
                    if (mio !== pedido || !j.ok) return;
                    items = j.items;
                    pintar();
                } catch (e) { /* sin sugerencias se puede buscar igual */ }
            }, 250);
        });
        input.addEventListener('keydown', e => {
            if ((e.key === 'Backspace' || e.key === 'Delete') && elegido.value) {
                e.preventDefault(); // lo elegido se borra de una vez, no letra por letra
                input.value = elegido.value = '';
                cerrar();
                return;
            }
            if (e.key === 'Escape') { cerrar(); return; }
            if (lista.classList.contains('d-none') || !items.length) { if (e.key === 'Enter') cerrar(); return; }
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                activo = (activo + (e.key === 'ArrowDown' ? 1 : (activo < 0 ? 0 : -1)) + items.length) % items.length;
                pintar();
                lista.querySelector('.active')?.scrollIntoView({ block: 'nearest' });
            } else if (e.key === 'Enter') {
                if (activo >= 0) { e.preventDefault(); elegir(activo); } else cerrar();
            }
        });
        lista.addEventListener('mousedown', e => e.preventDefault()); // que el campo no pierda el foco antes del clic
        lista.addEventListener('click', e => { const b = e.target.closest('[data-i]'); if (b) elegir(+b.dataset.i); });
        input.addEventListener('blur', cerrar);
        // reset() no limpia los campos ocultos.
        form.addEventListener('reset', () => { elegido.value = ''; cerrar(); });
    }
    document.querySelectorAll('[data-pr-buscar]').forEach(buscador);

    // ── Eventos ────────────────────────────────────────────────────────────
    function soloDePestana() {
        document.querySelectorAll('[data-pr-solo]').forEach(x => { x.classList.toggle('d-none', !x.dataset.prSolo.split(' ').includes(pestana())); });
    }
    form.addEventListener('submit', e => { e.preventDefault(); cargar(); });
    $('pr-limpiar').addEventListener('click', () => { form.reset(); vaciar(); });
    $('prTabs').addEventListener('shown.bs.tab', () => {
        soloDePestana();
        if (PRON[pestana()]) dibujar(pestana()); // oculto no tiene ancho: se dibuja al verse
        if (pestana() === 'nomina') dibujarNomina();
    });
    document.addEventListener('click', e => {
        const l = e.target.closest('[data-pr-lectura]');
        if (l) { lectura[pestana()] = l.dataset.prLectura; pintarFilas(pestana()); return; }
        const b = e.target.closest('[data-pr-exportar]');
        if (b) {
            CMG_descargar(URL_MOD + '/' + b.dataset.prExportar + '?' + filtros + '&pestana=' + b.dataset.prDe
                + (lectura[b.dataset.prDe] ? '&lectura=' + lectura[b.dataset.prDe] : ''));
        }
    });
    document.addEventListener('reportePersonalizado', () => { if (cargado && cargado === grupo()) cargar(); else vaciar(); });

    soloDePestana();
    vaciar();
})();
