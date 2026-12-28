/**
 * Recorrido de usuarios: mapa (Leaflet) + tabla de paradas en orden de hora.
 * Datos: {url}/recorrido-ajax?usuario=&desde=&hasta=&tipo=
 * Con usuario=0 (Todos) el servidor devuelve solo `usuarios`: quiénes tienen movimientos.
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
    const MAX_DIAS = CFG.maxDias || 7;
    const MSG_INICIAL = '<span class="text-muted">Elija los filtros y presione Mostrar.</span>';
    let mensajeVacio = MSG_INICIAL; // lo que se ve en la tabla mientras no hay un recorrido cargado
    let consultado = '';            // parámetros del recorrido en pantalla ('' = ninguno)
    const elegidas = new Set();     // índices de las paradas marcadas para exportar o llevar a Google Maps (vacío = todas)
    let peticion = 0;               // descarta la respuesta de una consulta que ya fue reemplazada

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

    /** 'YYYY-MM-DD' + n días. */
    function sumarDias(iso, n) {
        const [y, m, d] = iso.split('-').map(Number);
        return new Date(Date.UTC(y, m - 1, d + n)).toISOString().slice(0, 10);
    }

    // Mientras se teclea el año el campo pasa por valores como 0002-…: no son una fecha elegida.
    const fechaCompleta = (iso) => /^[12]\d{3}-\d\d-\d\d$/.test(iso);

    /** Al elegir «Desde», «Hasta» se marca sola al máximo permitido, sin pasar de hoy. */
    function ajustarHasta() {
        const desde = $('rec-desde').value;
        if (!fechaCompleta(desde)) return;
        const tope = sumarDias(desde, MAX_DIAS - 1);
        $('rec-hasta').value = desde > CFG.hoy ? desde : (tope > CFG.hoy ? CFG.hoy : tope);
    }

    /** Al elegir «Hasta» fuera del rango permitido, se mueve «Desde» para que siempre valga. */
    function ajustarDesde() {
        const desde = $('rec-desde').value;
        const hasta = $('rec-hasta').value;
        if (!fechaCompleta(desde) || !fechaCompleta(hasta)) return;
        if (hasta < desde) $('rec-desde').value = hasta;
        else if (hasta > sumarDias(desde, MAX_DIAS - 1)) $('rec-desde').value = sumarDias(hasta, 1 - MAX_DIAS);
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
        $('rec-thead').innerHTML = '<tr><th class="rec-check"><input type="checkbox" class="form-check-input" id="rec-todas" title="Marcar las paradas para PDF, Excel y Google Maps" aria-label="Marcar todas"></th>' + visibles().map((c) =>
            `<th class="${c.clase || ''}"${c.px ? ` style="width:${c.px}px"` : ''}${c.tip ? ` title="${esc(c.tip)}"` : ''}>${esc(c.titulo)}</th>`
        ).join('') + '</tr>';
    }

    /** Filas de la tabla tras «Filtrar tabla...», con su índice en `paradas`. */
    function filasVisibles() {
        return paradas
            .map((p, i) => ({ p, i }))
            .filter(({ p }) => !filtroTexto || textoFila(p).includes(filtroTexto));
    }

    /** «15 paradas», «3 de 15 paradas» (con filtro) y cuántas están marcadas. */
    function pintarContador() {
        const n = filasVisibles().length;
        $('rec-count-label').textContent = !consultado || !paradas.length ? ''
            : (n === paradas.length ? `${n} paradas` : `${n} de ${paradas.length} paradas`)
                + (elegidas.size ? ` · ${elegidas.size} marcada${elegidas.size === 1 ? '' : 's'}` : '');
    }

    /** Casilla del título: marcada si lo están todas las paradas visibles. Actualiza el contador. */
    function refrescarCasillaTodas() {
        pintarContador();
        const casilla = $('rec-todas');
        if (!casilla) return;
        const marcables = consultado ? filasVisibles() : [];
        const n = marcables.filter(({ i }) => elegidas.has(i)).length;
        casilla.disabled = !marcables.length;
        casilla.checked = n > 0 && n === marcables.length;
        casilla.indeterminate = n > 0 && n < marcables.length;
    }

    function celdaCasilla(i) {
        return `<td class="rec-check"><input type="checkbox" class="form-check-input" data-elegir="${i}"${elegidas.has(i) ? ' checked' : ''}` +
            ` aria-label="Elegir la parada ${i + 1}"></td>`;
    }

    function pintarTabla() {
        pintarCabecera();
        if (!consultado) {
            mensajeTabla(mensajeVacio);
            refrescarCasillaTodas();
            return;
        }
        const cols = visibles();
        const tbody = $('rec-filas');
        const filas = filasVisibles();
        refrescarCasillaTodas();


        if (!filas.length) {
            tbody.innerHTML = `<tr><td colspan="${cols.length + 1}" class="text-center text-muted py-5">${paradas.length ? 'Ninguna parada coincide con el filtro.' : 'Sin paradas en el periodo.'}</td></tr>`;
            return;
        }
        tbody.innerHTML = filas.map(({ p, i }) =>
            `<tr data-i="${i}">` + celdaCasilla(i) + cols.map((c) => `<td class="${c.clase || ''}">${celda(c.clave, p, i)}</td>`).join('') + '</tr>'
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

    /** Google Maps admite inicio + 9 intermedias + fin por enlace. */
    const MAX_PUNTOS_RUTA = 11;
    const MISMO_LUGAR_M = 30;

    /**
     * Paradas con ubicación partidas en rutas que Google Maps puede abrir: una por día y,
     * si pasa del máximo, en tramos encadenados (el fin de uno es el inicio del siguiente).
     * Si hay paradas marcadas en la lista, solo entran esas.
     * Varias paradas seguidas en el mismo lugar van como un solo punto.
     */
    function tramosGoogle() {
        const dias = new Map();
        paradas.forEach((p, i) => {
            if (p.latitud === null || (elegidas.size && !elegidas.has(i))) return;
            const dia = fechaHora(p).slice(0, 10);
            if (!dias.has(dia)) dias.set(dia, []);
            const puntos = dias.get(dia);
            const ultimo = puntos[puntos.length - 1];
            if (ultimo && L.latLng(ultimo.lat, ultimo.lon).distanceTo([p.latitud, p.longitud]) < MISMO_LUGAR_M) {
                ultimo.nums.push(i + 1);
                return;
            }
            puntos.push({ lat: p.latitud, lon: p.longitud, nums: [i + 1] });
        });
        const tramos = [];
        dias.forEach((puntos, dia) => {
            for (let k = 0; k === 0 || k < puntos.length - 1; k += MAX_PUNTOS_RUTA - 1) {
                const t = puntos.slice(k, k + MAX_PUNTOS_RUTA);
                tramos.push({ texto: `${dia} · ${textoNumeros(t.flatMap((x) => x.nums))}`, url: urlGoogle(t) });

            }
        });
        return tramos;
    }

    /** «paradas 1 a 11»; si se eligieron salteadas, «paradas 2, 5, 9». */
    function textoNumeros(nums) {
        if (nums.length === 1) return `parada ${nums[0]}`;
        const ultimo = nums[nums.length - 1];
        if (!elegidas.size || ultimo - nums[0] === nums.length - 1) return `paradas ${nums[0]} a ${ultimo}`;
        return `paradas ${nums.length > 8 ? `${nums.slice(0, 7).join(', ')}… ${ultimo}` : nums.join(', ')}`;
    }

    function urlGoogle(puntos) {
        const c = puntos.map((p) => `${p.lat},${p.lon}`);
        if (c.length === 1) {
            return 'https://www.google.com/maps/search/?' + new URLSearchParams({ api: '1', query: c[0] });
        }
        const q = { api: '1', origin: c[0], destination: c[c.length - 1], travelmode: 'driving' };
        if (c.length > 2) q.waypoints = c.slice(1, -1).join('|');
        return 'https://www.google.com/maps/dir/?' + new URLSearchParams(q);
    }

    function pintarMenuGoogle() {
        const tramos = typeof L === 'undefined' ? [] : tramosGoogle();
        // Marcadas que sí se pueden llevar al mapa; las que no tienen ubicación van solo al PDF y Excel.
        const n = [...elegidas].filter((i) => paradas[i].latitud !== null).length;
        const hay = elegidas.size ? n > 0 : paradas.some((p) => p.latitud !== null);
        $('rec-btn-google').disabled = !hay;
        $('rec-google-n').textContent = elegidas.size ? ` (${n})` : '';
        const cuantas = elegidas.size ? (n === 1 ? 'la parada elegida' : `las ${n} paradas elegidas`) : 'todo';
        $('rec-menu-google').innerHTML = !hay ? '' :
            '<li><h6 class="dropdown-header">Abrir la ruta en Google Maps</h6></li>' +
            tramos.map((t) => `<li><a class="dropdown-item" href="${esc(t.url)}" target="_blank" rel="noopener"><i class="bi bi-signpost-split me-2 text-primary"></i>${esc(t.texto)}</a></li>`).join('') +
            '<li><hr class="dropdown-divider"></li>' +
            '<li><button type="button" class="dropdown-item" onclick="REC_exportar(\'kml\')"><i class="bi bi-download me-2 text-success"></i>Descargar ' + cuantas + ' para Google My Maps (KML)</button></li>' +
            (elegidas.size
                ? '<li><button type="button" class="dropdown-item" onclick="REC_quitarElegidas()"><i class="bi bi-x-circle me-2 text-secondary"></i>Quitar la selección</button></li>'
                : '<li><span class="dropdown-item-text text-muted">Para llevar solo algunas, márquelas en la lista.</span></li>');
    }

    function pintar(data) {
        paradas = data.paradas || [];
        elegidas.clear();
        const r = data.resumen || {};
        $('rec-stat-paradas').textContent = r.paradas ?? 0;
        $('rec-stat-sinubic').textContent = r.sin_ubicacion ?? 0;
        $('rec-stat-lejos').textContent = r.lejos ?? 0;
        $('rec-stat-alerta').textContent = r.alerta_m ?? 200;
        $('rec-stat-km').textContent = (r.distancia_km ?? 0).toLocaleString('es-EC', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
        pintarTabla();
        pintarMapa();
        pintarMenuGoogle();
    }

    /** Deja la pantalla sin recorrido (al abrir, al limpiar, con «Todos» o ante un error). */
    function vaciar(mensaje) {
        mensajeVacio = mensaje;
        fijarConsultado('');
        pintar({});
    }

    /** PDF y Excel salen de lo que está en pantalla: sin recorrido, desactivados. */
    function fijarConsultado(valor) {
        consultado = valor;
        $('rec-btn-pdf').disabled = !valor;
        $('rec-btn-excel').disabled = !valor;
    }

    /** Botones de los usuarios con movimientos (null = ocultar; sin acceso total no existe). */
    function pintarUsuarios(usuarios) {
        const caja = $('rec-usuarios');
        if (!caja) return;
        caja.classList.toggle('d-none', !usuarios);
        const elegido = $('rec-usuario').value;
        $('rec-usuarios-n').textContent = (usuarios || []).length;
        $('rec-usuarios-lista').innerHTML = (usuarios || []).map((u) => {
            const titulo = `Última: ${fechaHora({ hora: u.ultima })}` + (u.sin_ubicacion ? ` · ${u.sin_ubicacion} sin ubicación` : '');
            return `<button type="button" class="btn btn-sm ${String(u.id) === elegido ? 'btn-primary' : 'btn-outline-primary'}" ` +
                `data-usuario="${Number(u.id)}" data-nombre="${esc(u.nombre)}" title="${esc(titulo)}">` +
                `${esc(u.nombre)} <span class="badge bg-light text-dark border ms-1">${Number(u.paradas)}</span></button>`;
        }).join('') || '<span class="small text-muted pt-1">Ninguno en las fechas y el tipo elegidos.</span>';
        ajustarAlto();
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
        $('rec-filas').innerHTML = `<tr><td colspan="${visibles().length + 1}" class="text-center py-5">${html}</td></tr>`;
    }

    window.REC_cargar = async function () {
        ajustarDesde();
        const n = ++peticion;
        const params = String(parametros());
        const todos = $('rec-usuario').value === '0';
        vaciar('<span class="text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Cargando…</span>');
        try {
            const resp = await fetch(`${CFG.url}/recorrido-ajax?${params}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await resp.json();
            if (n !== peticion) return;
            if (!data.ok) {
                pintarUsuarios(null);
                vaciar(`<span class="text-danger">${esc(data.mensaje || 'No se pudo cargar el recorrido.')}</span>`);
                return;
            }
            pintarUsuarios(data.usuarios || null);
            if (todos) {
                vaciar(`<span class="text-muted">${(data.usuarios || []).length
                    ? 'Elija arriba un usuario con movimientos para ver su recorrido.'
                    : 'Ningún usuario tiene movimientos en el periodo.'}</span>`);
                return;
            }
            fijarConsultado(params);
            pintar(data);
        } catch (e) {
            if (n !== peticion) return;
            pintarUsuarios(null);
            vaciar('<span class="text-danger">Error de conexión.</span>');
        }
    };

    window.REC_limpiarFiltros = function () {
        $('rec-desde').value = CFG.hoy;
        $('rec-hasta').value = CFG.hoy;
        $('rec-tipo').value = '';
        $('rec-buscador').value = '';
        filtroTexto = '';
        if ($('rec-usuarios')) $('rec-usuario').value = '0';
        peticion++;
        pintarUsuarios(null);
        vaciar(MSG_INICIAL);
        ajustarAlto();
    };

    window.REC_filtrarTabla = function (texto) {
        filtroTexto = sinAcentos(texto.trim());
        pintarTabla();
    };

    window.REC_exportar = function (medio) {
        if (!consultado) return;
        const solo = elegidas.size && elegidas.size < paradas.length
            ? '&paradas=' + [...elegidas].sort((a, b) => a - b).map((i) => i + 1).join(',') : '';
        window.CMG_descargar(`${CFG.url}/exportar-${medio}?${consultado}${solo}`);
    };

    window.REC_quitarElegidas = function () {
        elegidas.clear();
        pintarTabla();
        pintarMenuGoogle();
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
        const btn = ev.target.closest('#rec-usuarios-lista [data-usuario]');
        if (btn) {
            const sel = $('rec-usuario');
            const id = btn.dataset.usuario;
            // Puede no estar en el filtro (usuario inactivo o superadministrador no asignado).
            if (![...sel.options].some((o) => o.value === id)) sel.add(new Option(btn.dataset.nombre, id));
            sel.value = id;
            window.REC_cargar();
            return;
        }
        if (ev.target.closest('.rec-check')) return; // marcar no mueve el mapa
        const tr = ev.target.closest('#rec-filas tr[data-i]');
        if (tr) marcarFila(Number(tr.dataset.i), true);
    });

    // Casillas: una parada, o todas las que se ven en la lista (respeta «Filtrar tabla...»).
    document.addEventListener('change', (ev) => {
        const t = ev.target;
        const poner = (i) => (t.checked ? elegidas.add(i) : elegidas.delete(i));
        if (t.id === 'rec-todas') {
            filasVisibles().forEach(({ i }) => poner(i));
            pintarTabla();
        } else if (t.dataset && t.dataset.elegir !== undefined) {
            poner(Number(t.dataset.elegir));
            refrescarCasillaTodas();
        } else {
            return;
        }
        pintarMenuGoogle();
    });

    document.addEventListener('DOMContentLoaded', () => {
        ajustarAlto();
        iniciarMapa();
        let t = null;
        window.addEventListener('resize', () => { clearTimeout(t); t = setTimeout(ajustarAlto, 120); });
        // El menú lateral o el aviso de «no activa» pueden cambiar el alto al terminar de cargar.
        window.addEventListener('load', ajustarAlto);
        $('rec-desde').addEventListener('change', ajustarHasta);
        // Al salir del campo (no en cada tecla): también se revisa al pulsar Mostrar.
        $('rec-hasta').addEventListener('blur', ajustarDesde);
        // Sin carga automática: los datos salen al presionar Mostrar.
        vaciar(MSG_INICIAL);
    });
})();
