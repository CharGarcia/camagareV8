/* Pronósticos (Reportes): pestañas Ventas, Temporadas, Productos, Clientes y Precios.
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
    const PORCENTAJES = ['variacion', 'desvio', 'indice', 'var_unidades', 'var_precio', 'efecto', 'margen', 'equilibrio'];
    const ENTEROS = ['compras', 'cada', 'sin_comprar'];
    const ICONOS = { fuerte: 'bi-arrow-up-circle-fill text-primary', debil: 'bi-arrow-down-circle-fill text-danger', normal: 'bi-dash-circle text-secondary', sin_confirmar: 'bi-hourglass-split text-secondary' };

    let turno = 0;        // descarta respuestas de una consulta anterior
    let datos = null;     // última respuesta
    let ganancia = null;  // null = calculando
    let filtros = '';     // filtros con los que se cargó lo que se ve (los usan PDF y Excel)
    let grafico = null;
    let cargado = '';     // grupo que se está viendo tras «Mostrar»: 'ventas' | 'productos' | 'clientes' | 'precios'
    let lista = null;     // última respuesta de Productos, Clientes o Precios
    const lectura = { productos: '', clientes: 'dejando', precios: '' }; // lectura elegida en cada lista ('' = todas)

    const pestana = () => (document.querySelector('#prTabs .nav-link.active') || {}).dataset?.prPestana || '';
    window.CMG_vistaReporteActual = () => ({ temporadas: 'TEMPORADAS', productos: 'PRODUCTOS', clientes: 'CLIENTES', precios: 'PRECIOS' })[pestana()] || 'PRONOSTICO';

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
    const grupo = () => LISTAS[pestana()] ? pestana() : 'ventas';

    function vaciar() {
        turno++;
        datos = ganancia = lista = null;
        cargado = '';
        const invita = aviso('light border', 'bi-search', 'Elija los filtros y presione <strong>Mostrar</strong>.');
        ['pr-mensaje', 'pr-temp-mensaje', 'pr-productos-mensaje', 'pr-clientes-mensaje', 'pr-precios-mensaje'].forEach(id => { if ($(id)) $(id).innerHTML = invita; });
        ['pr-card-grafico', 'pr-card-pronostico', 'pr-card-precision', 'pr-card-temporadas', 'pr-productos-card', 'pr-clientes-card', 'pr-precios-card'].forEach(id => mostrar(id, false));
        if ($('pr-ganancia')) $('pr-ganancia').innerHTML = '';
        if ($('pr-kpi-cierre')) indicadores(null);
        Object.keys(LISTAS).forEach(k => indicadoresLista(k, null));
        document.querySelectorAll('[data-pr-exportar]').forEach(b => { b.disabled = true; });
        $('pr-mostrar').disabled = false;
    }

    function cargar() {
        vaciar();
        cargado = grupo();
        filtros = new URLSearchParams(new FormData(form)).toString();
        return LISTAS[cargado] ? cargarLista(cargado) : cargarVentas();
    }

    async function cargarVentas() {
        const mio = turno;
        const boton = $('pr-mostrar');
        boton.disabled = true;
        try {
            const j = await pedir('generarAjax');
            if (mio !== turno) return;
            datos = j;
            ganancia = null;
            if (j.ventas) pintarVentas();
            if (j.temporadas) pintarTemporadas();
            if (j.ver_ganancia) cargarGanancia(mio);
        } catch (e) {
            if (mio !== turno) return;
            datos = null;
            ['pr-card-grafico', 'pr-card-pronostico', 'pr-card-precision', 'pr-card-temporadas'].forEach(id => mostrar(id, false));
            const html = aviso('danger', 'bi-exclamation-triangle', esc(e.message));
            if ($('pr-ganancia')) $('pr-ganancia').innerHTML = '';
            if ($('pr-mensaje')) { $('pr-mensaje').innerHTML = html; indicadores(null); }
            if ($('pr-temp-mensaje')) $('pr-temp-mensaje').innerHTML = html;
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
        pintarPronostico();
    }

    // ── Tablas ─────────────────────────────────────────────────────────────
    function celda(clave, v) {
        if (v == null || v === '') return '<span class="text-muted">—</span>';
        if (typeof v !== 'number') return esc(v);
        if (ENTEROS.includes(clave)) return num(v, 0);
        if (clave === 'uds' || clave === 'uds_antes') return num(v, 2);
        if (clave === 'precio' || clave === 'precio_antes') return '$' + num(v, v < 1 ? 4 : 2);
        return PORCENTAJES.includes(clave) ? pct(v, clave !== 'desvio' && clave !== 'margen') : dinero(v);
    }
    function tabla(id, columnas, filas, pintar) {
        const t = $(id);
        t.tHead.innerHTML = '<tr>' + columnas.map(c => '<th class="' + c.clase + '"' + (c.tip ? ' title="' + esc(c.tip) + '"' : '') + '>' + esc(c.titulo) + '</th>').join('') + '</tr>';
        t.tBodies[0].innerHTML = filas.map(f => '<tr>' + columnas.map(c => pintar(c, f)).join('') + '</tr>').join('');
    }
    const td = (c, html) => '<td class="' + c.clase + '">' + html + '</td>';

    // ── Pestaña Ventas ─────────────────────────────────────────────────────
    function indicadores(v) {
        const poner = (k, t) => { $('pr-kpi-' + k).textContent = t; };
        const listo = v && v.estado === 'ok';
        poner('cierre', listo ? dinero(v.cierre.valor) : '—');
        poner('vendido', v ? dinero(v.vendido) : '—');
        poner('total', listo ? dinero(v.total) : '—');
        poner('error', listo && v.error != null ? pct(v.error) : '—');
        $('pr-kpi-cierre-lbl').textContent = v ? 'Cierre estimado de ' + v.mes_actual : 'Cierre estimado del mes';
        $('pr-kpi-total-lbl').textContent = listo ? 'Próximos ' + v.horizonte + ' meses' : 'Próximos meses';
    }

    function mensajeVentas(v) {
        const pausa = v.pausa ? ' Hubo una pausa de varios meses sin ventas: solo se usa lo vendido después de ella.' : '';
        const meses = v.meses_historial + (v.meses_historial === 1 ? ' mes cerrado' : ' meses cerrados');
        if (v.estado === 'poco_historial') {
            return aviso('warning', 'bi-hourglass-split', '<strong>Todavía no hay historial suficiente para pronosticar.</strong> Hay ' + meses
                + ' de ventas con estos filtros y se necesitan al menos 6. ' + (v.meses_faltan === 1 ? 'Falta ' : 'Faltan ') + v.meses_faltan + '.' + pausa);
        }
        if (v.estado === 'sin_ventas_recientes') {
            return aviso('warning', 'bi-pause-circle', '<strong>No hay ventas en los últimos 3 meses cerrados con estos filtros.</strong> Un pronóstico no tendría en qué apoyarse.');
        }
        if (v.estado === 'pocos_meses_con_ventas') {
            return aviso('warning', 'bi-calendar-x', '<strong>Las ventas son muy salteadas con estos filtros.</strong> Hay demasiados meses sin ventas para pronosticar con seriedad.');
        }
        const p = [];
        p.push('<strong>' + esc(v.mes_actual) + ' cerraría en unos ' + dinero(v.cierre.valor) + '</strong>, probablemente entre '
            + dinero(v.cierre.min) + ' y ' + dinero(v.cierre.max) + '. A esta altura del mes suele estar hecho el ' + pct(v.avance) + ' de la venta.');
        if (v.crecimiento != null) {
            p.push('Los próximos ' + v.horizonte + ' meses sumarían ' + dinero(v.total) + ': ' + pct(Math.abs(v.crecimiento))
                + (v.crecimiento >= 0 ? ' más' : ' menos') + ' que los mismos meses del año anterior.');
        }
        if (v.horizonte < Number($('pr-horizonte').value)) {
            p.push('Se muestran ' + v.horizonte + ' meses porque hay ' + meses + ' de historial.');
        }
        return aviso('info', 'bi-info-circle', p.join(' ') + pausa);
    }

    function pintarVentas() {
        const v = datos.ventas;
        const listo = v.estado === 'ok';
        indicadores(v);
        $('pr-mensaje').innerHTML = mensajeVentas(v);
        $('pr-ganancia').innerHTML = '';
        mostrar('pr-card-grafico', v.historia.length > 0);
        mostrar('pr-card-pronostico', listo);
        mostrar('pr-card-precision', listo);
        document.querySelectorAll('[data-pr-de="ventas"]').forEach(b => { b.disabled = !listo; });
        if (pestana() === 'ventas') dibujar();
        if (!listo) return;
        $('pr-metodo').textContent = 'Método elegido: ' + v.metodo;
        pintarPronostico();
        tabla('pr-tabla-precision', datos.columnas_precision, v.precision, (c, f) => td(c, celda(c.clave, f[c.clave])));
        const e = v.error;
        $('pr-precision-txt').textContent = e == null ? ''
            : 'Se pronosticó cada mes ya cerrado usando solo lo que se sabía antes. En promedio se desvió ' + pct(e) + ': '
            + (e <= 10 ? 'precisión muy buena.' : e <= 20 ? 'precisión buena.' : e <= 35 ? 'precisión regular; use el rango, no el valor exacto.'
                : 'precisión baja; tómelo solo como una referencia.');
    }

    function pintarPronostico() {
        const calculando = datos.ver_ganancia && ganancia === null;
        tabla('pr-tabla-pronostico', datos.columnas_ventas, datos.ventas.filas, (c, f) => {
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

    function dibujar() {
        if (!datos || !datos.ventas || typeof Chart === 'undefined') return;
        const v = datos.ventas;
        const h = v.historia, f = v.filas;
        if (grafico) { grafico.destroy(); grafico = null; }
        if (!h.length) return;
        const corto = m => { const [a, b] = m.split('-'); return ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'][b - 1] + ' ' + a.slice(2); };
        const vacios = Array(Math.max(0, h.length - 1)).fill(null);
        const ultimo = h[h.length - 1].venta;
        // El pronóstico y su rango nacen en el último mes cerrado, para que la línea no se corte.
        const desde = k => f.length ? vacios.concat([ultimo], f.map(x => x[k])) : [];
        const banda = { borderWidth: 0, pointRadius: 0, pointHoverRadius: 0, backgroundColor: 'rgba(37,125,224,.18)', tension: 0 };
        const linea = { borderColor: AZUL, backgroundColor: AZUL, borderWidth: 2, pointRadius: 0, pointHoverRadius: 5, tension: 0 };
        document.querySelectorAll('#pr-leyenda > span').forEach((s, i) => { s.hidden = i > 0 && !f.length; });
        grafico = new Chart($('pr-canvas'), {
            type: 'line',
            data: {
                labels: h.map(x => corto(x.mes)).concat(f.map(x => corto(x.clave))),
                datasets: [
                    Object.assign({ label: 'Máximo', data: desde('maximo'), fill: '+1' }, banda),
                    Object.assign({ label: 'Mínimo', data: desde('minimo'), fill: false }, banda),
                    Object.assign({ label: 'Pronóstico', data: desde('pronostico'), borderDash: [6, 4] }, linea),
                    Object.assign({ label: 'Venta real', data: h.map(x => x.venta) }, linea)
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false, animation: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        // En el punto de unión solo vale la venta real.
                        filter: i => i.dataset.label === 'Venta real' || i.dataIndex >= h.length,
                        itemSort: (a, b) => ['Venta real', 'Máximo', 'Pronóstico', 'Mínimo'].indexOf(a.dataset.label) - ['Venta real', 'Máximo', 'Pronóstico', 'Mínimo'].indexOf(b.dataset.label),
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

    // ── Pestañas Productos, Clientes y Precios ──────────────────────────────────────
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
            if (c.clave === 'producto' || c.clave === 'cliente') return '<td title="' + esc(v) + '" style="max-width:340px;overflow:hidden;text-overflow:ellipsis;">' + esc(v) + '</td>';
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
                    + (i === activo ? ' active' : '') + '" data-i="' + i + '" style="font-size:.78rem;"><strong>' + esc(x.nombre) + '</strong><br><small>' + esc(x.clave) + '</small></button>').join('')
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
        document.querySelectorAll('[data-pr-solo]').forEach(x => { x.classList.toggle('d-none', x.dataset.prSolo !== pestana()); });
    }
    form.addEventListener('submit', e => { e.preventDefault(); cargar(); });
    $('pr-limpiar').addEventListener('click', () => { form.reset(); vaciar(); });
    $('prTabs').addEventListener('shown.bs.tab', () => {
        soloDePestana();
        if (pestana() === 'ventas') dibujar(); // oculto no tiene ancho: se dibuja al verse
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
