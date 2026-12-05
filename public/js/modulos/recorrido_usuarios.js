/**
 * Recorrido de usuarios: mapa (Leaflet) + tabla de paradas en orden de hora.
 * Datos: {url}/recorrido-ajax?usuario=&desde=&hasta=&tipo=
 * Columnas de la tabla: REC_CFG.columnas (catálogo ColumnasReporte, vista PARADAS, con
 * `visible` según la personalización de la empresa; ver botón «Personalizar»).
 * Diseño: docs/diseno/recorrido-usuarios-app-movil.md
 */
(function () {
    'use strict';

    const CFG = window.REC_CFG || {};
    const COLS = CFG.columnas || [];
    const COLOR = {
        crear: '#0d6efd', cobrar: '#198754', pago: '#6f42c1', cargar: '#6f42c1',
        entrega: '#fd7e14', asistencia: '#20c997'
    };
    const COLOR_ALERTA = '#dc3545';
    const COLOR_SIN_UBICACION = '#adb5bd';

    let mapa = null;
    let capa = null;
    let marcadores = [];
    let paradas = [];
    let filtroTexto = '';

    const $ = (id) => document.getElementById(id);
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const visibles = () => COLS.filter((c) => c.visible);
    const sinAcentos = (t) => String(t ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

    function iniciarMapa() {
        if (mapa || typeof L === 'undefined') return;
        mapa = L.map('rec-mapa', { preferCanvas: true }).setView([-1.83, -78.18], 7); // Ecuador
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap'
        }).addTo(mapa);
        capa = L.layerGroup().addTo(mapa);
    }

    function parametros() {
        return new URLSearchParams({
            usuario: $('rec-usuario').value,
            desde: $('rec-desde').value,
            hasta: $('rec-hasta').value || $('rec-desde').value,
            tipo: $('rec-tipo').value
        });
    }

    function colorDe(p) {
        if (p.latitud === null) return COLOR_SIN_UBICACION;
        if (p.alertas.includes('lejos') || p.alertas.includes('simulada') || p.alertas.includes('sospechosa')) return COLOR_ALERTA;
        return COLOR[p.accion] || '#6c757d';
    }

    /** 'YYYY-MM-DD HH:MM:SS' → 'dd-mm-YYYY HH:MM:SS' (formato de fechas del sistema). */
    function fechaHora(p) {
        const [f, t] = String(p.hora || '').split(' ');
        const [y, m, d] = (f || '').split('-');
        return `${d}-${m}-${y} ${(t || '').slice(0, 8)}`;
    }

    function textosAlertas(p) {
        const out = p.alertas.filter((a) => a !== 'sin_ubicacion').map((a) => CFG.alertas[a] || a);
        if (p.latitud === null) out.push(CFG.motivos[p.motivo] || CFG.alertas.sin_ubicacion);
        return [...new Set(out)];
    }

    /** HTML de una celda por clave de columna del catálogo. */
    function celda(clave, p, i) {
        switch (clave) {
            case 'num':
                return `<span class="rec-num" style="background:${colorDe(p)}">${i + 1}</span>`;
            case 'fecha':
                return esc(fechaHora(p));
            case 'accion':
                return `<span class="fw-semibold">${esc(CFG.acciones[p.accion] || p.accion)}</span>`;
            case 'documento':
                return esc(p.referencia);
            case 'tercero':
                return esc(p.tercero || '');
            case 'coordenadas':
                return p.latitud === null ? '' : `${p.latitud.toFixed(6)}, ${p.longitud.toFixed(6)}`;
            case 'precision':
                return p.precision_m !== null ? Math.round(p.precision_m).toLocaleString('es-EC') : '';
            case 'distancia':
                return p.distancia_m !== null ? p.distancia_m.toLocaleString('es-EC') : '';
            case 'alertas':
                return textosAlertas(p).map((t) => {
                    const gris = p.latitud === null && t === (CFG.motivos[p.motivo] || CFG.alertas.sin_ubicacion);
                    return `<span class="badge ${gris ? 'bg-secondary text-secondary' : 'bg-danger text-danger'} bg-opacity-10 rec-alerta">${esc(t)}</span>`;
                }).join(' ');
            default:
                return '';
        }
    }

    /** Texto plano de la fila para el filtro local («Filtrar tabla...»). */
    function textoFila(p) {
        return sinAcentos([fechaHora(p), CFG.acciones[p.accion] || p.accion, p.referencia, p.tercero, ...textosAlertas(p)].join(' '));
    }

    function pintarCabecera() {
        $('rec-thead').innerHTML = '<tr>' + visibles().map((c) =>
            `<th class="${c.clase || ''}"${c.px ? ` style="width:${c.px}px"` : ''}${c.tip ? ` title="${esc(c.tip)}"` : ''}>${esc(c.titulo)}</th>`
        ).join('') + '</tr>';
    }

    function pintarTabla() {
        pintarCabecera();
        const cols = visibles();
        const tbody = $('rec-filas');
        const filas = paradas
            .map((p, i) => ({ p, i }))
            .filter(({ p }) => !filtroTexto || textoFila(p).includes(filtroTexto));

        $('rec-count-label').textContent = paradas.length
            ? (filas.length === paradas.length ? `${paradas.length} paradas` : `${filas.length} de ${paradas.length} paradas`)
            : '';

        if (!filas.length) {
            tbody.innerHTML = `<tr><td colspan="${cols.length}" class="text-center text-muted py-5">${paradas.length ? 'Ninguna parada coincide con el filtro.' : 'Sin paradas en el periodo.'}</td></tr>`;
            return;
        }
        tbody.innerHTML = filas.map(({ p, i }) =>
            `<tr data-i="${i}">` + cols.map((c) => `<td class="${c.clase || ''}">${celda(c.clave, p, i)}</td>`).join('') + '</tr>'
        ).join('');
    }

    function pintarMapa() {
        iniciarMapa();
        if (!mapa) return;
        capa.clearLayers();
        marcadores = [];
        const puntos = [];
        paradas.forEach((p, i) => {
            if (p.latitud === null) { marcadores[i] = null; return; }
            const ll = [p.latitud, p.longitud];
            puntos.push(ll);
            const icono = L.divIcon({
                className: 'rec-marcador',
                html: `<span style="background:${colorDe(p)}">${i + 1}</span>`,
                iconSize: [26, 26], iconAnchor: [13, 13]
            });
            const m = L.marker(ll, { icon: icono }).addTo(capa).bindPopup(
                `<b>${i + 1}. ${esc(CFG.acciones[p.accion] || p.accion)}</b> · ${esc(fechaHora(p))}<br>` +
                `${esc(p.referencia)}<br>${esc(p.tercero || '')}` +
                (p.precision_m !== null ? `<br><small>Precisión ±${Math.round(p.precision_m)} m</small>` : '') +
                (p.distancia_m !== null ? `<br><small>A ${p.distancia_m.toLocaleString('es-EC')} m del cliente</small>` : '') +
                `<br><a href="https://www.google.com/maps?q=${p.latitud},${p.longitud}" target="_blank" rel="noopener">Ver en Google Maps</a>`
            );
            m.on('click', () => marcarFila(i, false));
            if (p.precision_m) {
                m.on('popupopen', () => { m._circulo = L.circle(ll, { radius: p.precision_m, color: colorDe(p), weight: 1, fillOpacity: .08 }).addTo(capa); });
                m.on('popupclose', () => { if (m._circulo) { capa.removeLayer(m._circulo); m._circulo = null; } });
            }
            marcadores[i] = m;
        });
        if (puntos.length > 1) {
            L.polyline(puntos, { color: '#0d6efd', weight: 3, opacity: .6, dashArray: '6 6' }).addTo(capa);
        }
        if (puntos.length) {
            mapa.fitBounds(L.latLngBounds(puntos), { padding: [30, 30], maxZoom: 17 });
        }
        setTimeout(() => mapa.invalidateSize(), 50);
    }

    function pintar(data) {
        paradas = data.paradas || [];
        const r = data.resumen || {};
        $('rec-stat-paradas').textContent = r.paradas ?? 0;
        $('rec-stat-sinubic').textContent = r.sin_ubicacion ?? 0;
        $('rec-stat-lejos').textContent = r.lejos ?? 0;
        $('rec-stat-alerta').textContent = r.alerta_m ?? 200;
        $('rec-stat-km').textContent = (r.distancia_km ?? 0).toLocaleString('es-EC', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
        pintarTabla();
        pintarMapa();
    }

    /** Resalta la fila de la parada i; con `centrar`, lleva el mapa a esa parada. */
    function marcarFila(i, centrar) {
        document.querySelectorAll('#rec-filas tr.rec-activa').forEach((x) => x.classList.remove('rec-activa'));
        const tr = document.querySelector(`#rec-filas tr[data-i="${i}"]`);
        if (tr) {
            tr.classList.add('rec-activa');
            // Desde el mapa: lleva la tabla (que tiene su propio scroll en escritorio) hasta la fila.
            if (!centrar && ladoALado()) tr.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
        const m = marcadores[i];
        if (centrar && m && mapa) {
            // En el celular el mapa queda arriba de la tabla: hay que subir a verlo.
            if (!ladoALado()) $('rec-mapa').scrollIntoView({ behavior: 'smooth', block: 'center' });
            mapa.setView(m.getLatLng(), Math.max(mapa.getZoom(), 16));
            m.openPopup();
        }
    }

    /** Escritorio (≥ 992 px): mapa y tabla van lado a lado. */
    function ladoALado() {
        return window.matchMedia('(min-width: 992px)').matches;
    }

    /**
     * Alto de los dos paneles para que lleguen justo al borde inferior de la ventana
     * (desde donde empiezan, con la página arriba del todo). Lo usa el CSS como --rec-alto.
     */
    function ajustarAlto() {
        const split = $('rec-split');
        if (!split) return;
        const top = split.getBoundingClientRect().top + window.scrollY;
        split.style.setProperty('--rec-alto', `${Math.max(420, window.innerHeight - top - 16)}px`);
        if (mapa) mapa.invalidateSize();
    }

    function mensajeTabla(html) {
        $('rec-filas').innerHTML = `<tr><td colspan="${Math.max(visibles().length, 1)}" class="text-center py-5">${html}</td></tr>`;
    }

    window.REC_cargar = async function () {
        pintarCabecera();
        mensajeTabla('<span class="text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Cargando…</span>');
        try {
            const resp = await fetch(`${CFG.url}/recorrido-ajax?${parametros()}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await resp.json();
            if (!data.ok) {
                mensajeTabla(`<span class="text-danger">${esc(data.mensaje || 'No se pudo cargar el recorrido.')}</span>`);
                return;
            }
            pintar(data);
        } catch (e) {
            mensajeTabla('<span class="text-danger">Error de conexión.</span>');
        }
    };

    window.REC_limpiarFiltros = function () {
        $('rec-desde').value = CFG.hoy;
        $('rec-hasta').value = CFG.hoy;
        $('rec-tipo').value = '';
        $('rec-buscador').value = '';
        filtroTexto = '';
        window.REC_cargar();
    };

    window.REC_filtrarTabla = function (texto) {
        filtroTexto = sinAcentos(texto.trim());
        pintarTabla();
    };

    window.REC_exportar = function (medio) {
        window.CMG_descargar(`${CFG.url}/${medio === 'pdf' ? 'exportar-pdf' : 'exportar-excel'}?${parametros()}`);
    };

    // Botón «Personalizar»: repinta la tabla con las columnas que el administrador dejó visibles.
    document.addEventListener('reportePersonalizado', (e) => {
        const vistas = e.detail && e.detail.vistas;
        const vista = Array.isArray(vistas) ? vistas.find((v) => v.vista === 'PARADAS') : null;
        if (!vista) return;
        const vis = {};
        vista.columnas.forEach((c) => { vis[c.clave] = !!c.pantalla; });
        COLS.forEach((c) => { if (c.clave in vis) c.visible = vis[c.clave]; });
        pintarTabla();
    });

    document.addEventListener('click', (ev) => {
        const tr = ev.target.closest('#rec-filas tr[data-i]');
        if (tr) marcarFila(Number(tr.dataset.i), true);
    });

    document.addEventListener('DOMContentLoaded', () => {
        ajustarAlto();
        iniciarMapa();
        let t = null;
        window.addEventListener('resize', () => { clearTimeout(t); t = setTimeout(ajustarAlto, 120); });
        // El menú lateral o el aviso de «no activa» pueden cambiar el alto al terminar de cargar.
        window.addEventListener('load', ajustarAlto);
        // El «hasta» sigue al «desde» si quedaría antes.
        $('rec-desde').addEventListener('change', () => {
            if ($('rec-hasta').value < $('rec-desde').value) $('rec-hasta').value = $('rec-desde').value;
        });
        window.REC_cargar();
    });
})();
