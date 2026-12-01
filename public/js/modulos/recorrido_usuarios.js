/**
 * Recorrido de usuarios: mapa (Leaflet) + lista de paradas en orden de hora.
 * Datos: {url}/recorrido-ajax?usuario=&desde=&hasta=&tipo=
 * Diseño: docs/diseno/recorrido-usuarios-app-movil.md
 */
(function () {
    'use strict';

    const CFG = window.REC_CFG || {};
    const COLOR = {
        crear: '#0d6efd', cobrar: '#198754', pago: '#6f42c1', cargar: '#6f42c1',
        entrega: '#fd7e14', asistencia: '#20c997'
    };
    const COLOR_ALERTA = '#dc3545';

    let mapa = null;
    let capa = null;
    let marcadores = [];
    let paradas = [];

    const $ = (id) => document.getElementById(id);
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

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
        if (p.alertas.includes('lejos') || p.alertas.includes('simulada') || p.alertas.includes('sospechosa')) return COLOR_ALERTA;
        return COLOR[p.accion] || '#6c757d';
    }

    function hora(p, conFecha) {
        // 'YYYY-MM-DD HH:MM:SS' → 'HH:MM' o 'dd-mm-YYYY HH:MM:SS'
        const s = String(p.hora || '');
        const [f, t] = s.split(' ');
        if (!conFecha) return (t || '').slice(0, 5);
        const [y, m, d] = (f || '').split('-');
        return `${d}-${m}-${y} ${(t || '').slice(0, 8)}`;
    }

    function textoAlertas(p) {
        const out = p.alertas
            .filter((a) => a !== 'sin_ubicacion')
            .map((a) => `<span class="badge bg-danger bg-opacity-10 text-danger rec-alerta">${esc(CFG.alertas[a] || a)}</span>`);
        if (p.latitud === null) {
            const motivo = CFG.motivos[p.motivo] || CFG.alertas.sin_ubicacion;
            out.push(`<span class="badge bg-secondary bg-opacity-10 text-secondary rec-alerta">${esc(motivo)}</span>`);
        }
        return out.join(' ');
    }

    function pintar(data) {
        paradas = data.paradas || [];
        const r = data.resumen || {};
        $('rec-stat-paradas').textContent = r.paradas ?? 0;
        $('rec-stat-sinubic').textContent = r.sin_ubicacion ?? 0;
        $('rec-stat-lejos').textContent = r.lejos ?? 0;
        $('rec-stat-alerta').textContent = r.alerta_m ?? 200;
        $('rec-stat-km').textContent = (r.distancia_km ?? 0).toLocaleString('es-EC', { minimumFractionDigits: 1, maximumFractionDigits: 1 });

        // Lista
        const tbody = $('rec-filas');
        if (!paradas.length) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-4">Sin paradas en el periodo.</td></tr>';
        } else {
            const varios = paradas.some((p) => String(p.hora).slice(0, 10) !== String(paradas[0].hora).slice(0, 10));
            tbody.innerHTML = paradas.map((p, i) => `
                <tr data-i="${i}" title="${esc(hora(p, true))}">
                    <td><span class="rec-num" style="background:${p.latitud === null ? '#adb5bd' : colorDe(p)}">${i + 1}</span></td>
                    <td class="text-nowrap">${esc(varios ? hora(p, true).slice(0, 16) : hora(p, false))}</td>
                    <td>
                        <div class="fw-semibold">${esc(CFG.acciones[p.accion] || p.accion)}</div>
                        <div class="text-muted" style="font-size:.7rem">${esc(p.referencia)}</div>
                    </td>
                    <td>
                        <div>${esc(p.tercero || '')}</div>
                        <div>${textoAlertas(p)}${p.distancia_m !== null ? ` <span class="text-muted" style="font-size:.68rem">a ${p.distancia_m.toLocaleString('es-EC')} m</span>` : ''}</div>
                    </td>
                    <td class="text-end text-muted">${p.precision_m !== null ? Math.round(p.precision_m) : ''}</td>
                </tr>`).join('');
        }

        // Mapa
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
                `<b>${i + 1}. ${esc(CFG.acciones[p.accion] || p.accion)}</b> · ${esc(hora(p, true))}<br>` +
                `${esc(p.referencia)}<br>${esc(p.tercero || '')}` +
                (p.precision_m !== null ? `<br><small>Precisión ±${Math.round(p.precision_m)} m</small>` : '') +
                (p.distancia_m !== null ? `<br><small>A ${p.distancia_m.toLocaleString('es-EC')} m del cliente</small>` : '') +
                `<br><a href="https://www.google.com/maps?q=${p.latitud},${p.longitud}" target="_blank" rel="noopener">Ver en Google Maps</a>`
            );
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

    window.REC_cargar = async function () {
        const tbody = $('rec-filas');
        tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm me-2"></span>Cargando…</td></tr>';
        try {
            const resp = await fetch(`${CFG.url}/recorrido-ajax?${parametros()}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await resp.json();
            if (!data.ok) {
                tbody.innerHTML = `<tr><td colspan="5" class="text-center text-danger py-4">${esc(data.mensaje || 'No se pudo cargar el recorrido.')}</td></tr>`;
                return;
            }
            pintar(data);
        } catch (e) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center text-danger py-4">Error de conexión.</td></tr>';
        }
    };

    window.REC_exportar = function (accion) {
        window.CMG_descargar(`${CFG.url}/${accion === 'exportarPdf' ? 'exportar-pdf' : 'exportar-excel'}?${parametros()}`);
    };

    document.addEventListener('click', (ev) => {
        const tr = ev.target.closest('#rec-filas tr[data-i]');
        if (!tr) return;
        const i = Number(tr.dataset.i);
        document.querySelectorAll('#rec-filas tr.rec-activa').forEach((x) => x.classList.remove('rec-activa'));
        tr.classList.add('rec-activa');
        const m = marcadores[i];
        if (m && mapa) {
            mapa.setView(m.getLatLng(), Math.max(mapa.getZoom(), 16));
            m.openPopup();
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        iniciarMapa();
        // El «hasta» sigue al «desde» si quedaría antes.
        $('rec-desde').addEventListener('change', () => {
            if ($('rec-hasta').value < $('rec-desde').value) $('rec-hasta').value = $('rec-desde').value;
        });
        window.REC_cargar();
    });
})();
