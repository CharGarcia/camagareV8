/* ============================================================================
 * Descargas Masivas
 * «Mostrar» cuenta cuántos documentos cumplen los filtros (contarAjax) y pinta
 * los indicadores del pie de la tarjeta de control y la tarjeta «Resumen de la
 * descarga» (debajo de la ayuda); si está dentro del límite esa tarjeta trae
 * «Descargar», que lo pide con CMG_descargar (aviso «Generando…» mientras tarda). El
 * servidor decide si entrega un solo PDF o un ZIP según la cantidad y la entrega.
 * ========================================================================== */
(function () {
    'use strict';

    const app  = document.getElementById('dm-app');
    const BASE = app.dataset.base || '';
    const RUTA = app.dataset.ruta || 'modulos/descargas-masivas';
    const URL  = (accion) => `${BASE}/${RUTA}/${accion}`;

    const leerJson = (txt, defecto) => { try { return JSON.parse(txt || ''); } catch (e) { return defecto; } };
    const TIPOS_SIN_XML    = leerJson(app.dataset.tiposSinXml, []);
    const TERCERO_POR_TIPO = leerJson(app.dataset.terceroPorTipo, {});

    const $ = (id) => document.getElementById(id);
    const elTipo      = $('dm-tipo');
    const elModo      = $('dm-modo');
    const elFormato   = $('dm-formato');
    const elEntrega   = $('dm-entrega');
    const elBloqueEntrega = $('dm-bloque-entrega');
    const elAlerta    = $('dm-resultado-alert');
    const btnVerificar = $('dm-btn-verificar');
    const btnDescargar = $('dm-btn-descargar');

    const dos = (n) => String(n).padStart(2, '0');
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // ── Indicadores y resultado ─────────────────────────────────────────────

    function pintarStats(cantidad, salida, limite) {
        $('dm-stat-cantidad').textContent = cantidad;
        $('dm-stat-salida').textContent = salida;
        $('dm-stat-limite').textContent = limite;
    }

    const elResCard = $('dm-resultado-card');
    const elResPie  = $('dm-res-pie');

    /** Cualquier cambio de filtro invalida el resumen: hay que volver a «Mostrar». */
    function ocultarResultado() {
        elResCard.style.display = 'none';
        elAlerta.style.display = 'none';
        elResPie.style.display = 'none';
        pintarStats('—', '—', '—');
    }

    function mostrarAlerta(html, clase) {
        elAlerta.className = 'alert py-2 small mt-3 mb-0 ' + clase;
        elAlerta.innerHTML = html;
        elAlerta.style.display = '';
    }

    const textoSelect = (sel) => (sel.options[sel.selectedIndex] || {}).text || '';
    const fechaDmy = (iso) => { const [a, m, d] = String(iso).split('-'); return `${d}-${m}-${a}`; };

    /** Descripción legible de los filtros que se aplicaron (lo que se va a descargar). */
    function describirFiltros(f) {
        const modo = elModo.value;
        let periodo;
        if (modo === 'anio') {
            periodo = `Año ${$('dm-anio').value}`;
        } else if (modo === 'mes') {
            periodo = `${textoSelect($('dm-mes'))} ${$('dm-anio').value}`;
        } else if (modo === 'numero') {
            periodo = `Número ${f.numero_desde} al ${f.numero_hasta}`;
        } else {
            periodo = `Del ${fechaDmy(f.desde)} al ${fechaDmy(f.hasta)}`;
        }
        const filas = [
            ['Documento', textoSelect(elTipo)],
            ['Período', periodo],
            [elTerEtiqueta.textContent, elTerId.value ? elTerTexto.value : 'Todos'],
            ['Formato', textoSelect(elFormato)],
        ];
        if (f.formato === 'pdf') {
            filas.push(['Entrega', textoSelect(elEntrega)]);
        }
        return filas;
    }

    function pintarResumen(f, j) {
        $('dm-res-cantidad').textContent = j.cantidad;
        const filas = describirFiltros(f);
        if (j.cantidad > 0) {
            filas.push(['Se entrega como', j.salida === 'pdf' ? 'Un solo PDF' : 'ZIP']);
        }
        $('dm-res-detalle').innerHTML = filas.map(([k, v]) =>
            `<tr><td class="text-muted py-0" style="width:150px;">${esc(k)}</td><td class="fw-semibold py-0">${esc(v)}</td></tr>`
        ).join('');
        elResCard.style.display = '';
    }

    // ── Período: Año / Mes / Rango de fechas / Número ─────────────────────────

    function actualizarBloquesModo() {
        const modo = elModo.value;
        document.querySelectorAll('[data-dm-modo]').forEach((el) => {
            el.style.display = el.dataset.dmModo.split(' ').includes(modo) ? '' : 'none';
        });
        ocultarResultado();
    }

    /** Año y Mes son atajos de fechas: se convierten a un rango desde/hasta. */
    function rangoPeriodo(modo) {
        const anio = parseInt($('dm-anio').value, 10);
        if (modo === 'anio') {
            return { desde: `${anio}-01-01`, hasta: `${anio}-12-31` };
        }
        const mes = parseInt($('dm-mes').value, 10);
        const ultimo = new Date(anio, mes, 0).getDate();
        return { desde: `${anio}-${dos(mes)}-01`, hasta: `${anio}-${dos(mes)}-${dos(ultimo)}` };
    }

    // ── Formato y entrega ───────────────────────────────────────────────────

    function actualizarFormatoDisponible() {
        const sinXml = TIPOS_SIN_XML.includes(elTipo.value);
        elFormato.querySelectorAll('option').forEach((o) => {
            o.disabled = sinXml && o.value !== 'pdf';
        });
        if (sinXml) {
            elFormato.value = 'pdf';
        }
        actualizarEntrega();
    }

    /** «Entrega del PDF» solo aplica al formato PDF (XML/Ambos siempre van en ZIP). */
    function actualizarEntrega() {
        elBloqueEntrega.style.display = elFormato.value === 'pdf' ? '' : 'none';
        ocultarResultado();
    }

    // ── Filtro opcional Cliente / Proveedor ─────────────────────────────────
    // Selección tipo "chip": con un tercero elegido, Backspace/Supr limpia todo.

    const elTerTexto = $('dm-tercero-texto');
    const elTerId = $('dm-tercero-id');
    const elTerLista = $('dm-tercero-lista');
    const elTerLimpiar = $('dm-tercero-limpiar');
    const elTerEtiqueta = $('dm-tercero-etiqueta');
    let terTimer = null;
    let terPeticion = 0;

    function cerrarListaTercero() {
        elTerLista.style.display = 'none';
        elTerLista.innerHTML = '';
    }

    function limpiarTercero() {
        elTerId.value = '';
        elTerTexto.value = '';
        elTerLimpiar.style.display = 'none';
        cerrarListaTercero();
        ocultarResultado();
    }

    function seleccionarTercero(t) {
        elTerId.value = String(t.id);
        elTerTexto.value = (t.identificacion ? t.identificacion + ' - ' : '') + t.nombre;
        elTerLimpiar.style.display = '';
        cerrarListaTercero();
        ocultarResultado();
    }

    function actualizarTipoTercero() {
        const nuevo = TERCERO_POR_TIPO[elTipo.value] === 'proveedor' ? 'Proveedor' : 'Cliente';
        // Cambiar entre cliente y proveedor invalida la selección anterior.
        if (elTerEtiqueta.textContent !== nuevo) {
            limpiarTercero();
        }
        elTerEtiqueta.textContent = nuevo;
    }

    async function buscarTercero(q) {
        const idPeticion = ++terPeticion;
        try {
            const params = new URLSearchParams({ tipo: elTipo.value, q });
            const r = await fetch(`${URL('buscarTercerosAjax')}?${params.toString()}`);
            const j = await r.json();
            if (idPeticion !== terPeticion || elTerId.value) return;
            const lista = (j && j.ok && Array.isArray(j.terceros)) ? j.terceros : [];
            if (!lista.length) {
                elTerLista.innerHTML = '<div class="list-group-item small text-muted">Sin resultados</div>';
            } else {
                elTerLista.innerHTML = lista.map((t, i) =>
                    `<button type="button" class="list-group-item list-group-item-action py-1" data-i="${i}">` +
                    `<span class="fw-semibold">${esc(t.nombre)}</span>` +
                    (t.identificacion ? ` <span class="text-muted">${esc(t.identificacion)}</span>` : '') +
                    '</button>'
                ).join('');
                elTerLista.querySelectorAll('button[data-i]').forEach((b) => {
                    b.addEventListener('mousedown', (ev) => {
                        ev.preventDefault();
                        seleccionarTercero(lista[parseInt(b.dataset.i, 10)]);
                    });
                });
            }
            elTerLista.style.display = '';
        } catch (e) {
            cerrarListaTercero();
        }
    }

    elTerTexto.addEventListener('keydown', (ev) => {
        if (elTerId.value && (ev.key === 'Backspace' || ev.key === 'Delete')) {
            ev.preventDefault();
            limpiarTercero();
        } else if (ev.key === 'Escape') {
            cerrarListaTercero();
        } else if (ev.key === 'Enter' && elTerLista.style.display !== 'none') {
            // Enter con la lista abierta no envía el formulario.
            ev.preventDefault();
        }
    });
    elTerTexto.addEventListener('input', () => {
        if (elTerId.value) return;
        ocultarResultado();
        clearTimeout(terTimer);
        const q = elTerTexto.value.trim();
        if (q.length < 2) { cerrarListaTercero(); return; }
        terTimer = setTimeout(() => buscarTercero(q), 250);
    });
    elTerTexto.addEventListener('blur', () => setTimeout(cerrarListaTercero, 150));
    elTerLimpiar.addEventListener('click', () => { limpiarTercero(); elTerTexto.focus(); });

    // ── Eventos e inicio ────────────────────────────────────────────────────

    elModo.addEventListener('change', actualizarBloquesModo);
    elTipo.addEventListener('change', () => { actualizarFormatoDisponible(); actualizarTipoTercero(); });
    elFormato.addEventListener('change', actualizarEntrega);
    elEntrega.addEventListener('change', ocultarResultado);
    // Cualquier cambio de filtro (incluso mientras se escribe un número o una fecha)
    // oculta la tarjeta de resumen y su botón Descargar: hay que volver a «Mostrar».
    ['dm-anio', 'dm-mes', 'dm-desde', 'dm-hasta', 'dm-numero-desde', 'dm-numero-hasta']
        .forEach((id) => {
            $(id).addEventListener('change', ocultarResultado);
            $(id).addEventListener('input', ocultarResultado);
        });

    actualizarBloquesModo();
    actualizarFormatoDisponible();
    actualizarTipoTercero();

    // ── Filtros, verificación y descarga ────────────────────────────────────

    function filtros() {
        const modo = elModo.value;
        const f = {
            tipo:    elTipo.value,
            formato: elFormato.value || 'pdf',
            // Año y Mes viajan al servidor como un rango de fechas normal.
            modo:    modo === 'numero' ? 'numero' : 'fecha',
            entrega: elEntrega.value || 'unico',
        };
        if (modo === 'numero') {
            f.numero_desde = $('dm-numero-desde').value;
            f.numero_hasta = $('dm-numero-hasta').value;
        } else if (modo === 'anio' || modo === 'mes') {
            Object.assign(f, rangoPeriodo(modo));
        } else {
            f.desde = $('dm-desde').value;
            f.hasta = $('dm-hasta').value;
        }
        if (elTerId.value) {
            f.id_tercero = elTerId.value;
        }
        return f;
    }

    function validar(f) {
        if (elTerTexto.value.trim() !== '' && !elTerId.value) {
            return [`${elTerEtiqueta.textContent} sin elegir`, 'Elige uno de la lista o borra el texto para descargar todos.'];
        }
        if (f.modo === 'numero') {
            if (!f.numero_desde || !f.numero_hasta) return ['Faltan números', 'Indica el número "desde" y "hasta".'];
            if (parseInt(f.numero_desde, 10) > parseInt(f.numero_hasta, 10)) return ['Rango inválido', 'El número "desde" no puede ser mayor al "hasta".'];
        } else {
            if (!f.desde || !f.hasta) return ['Faltan fechas', 'Selecciona el rango de fechas.'];
            if (f.desde > f.hasta) return ['Rango inválido', 'La fecha "desde" no puede ser posterior a "hasta".'];
        }
        return null;
    }

    let verificando = false;
    // Resultado del último «Mostrar»: arma el texto del aviso de descarga.
    let ultimaCantidad = 0;
    let ultimaSalida = 'zip';

    async function verificar() {
        if (verificando) return;
        const f = filtros();
        const error = validar(f);
        if (error) {
            Swal.fire({ icon: 'info', title: error[0], text: error[1] });
            return;
        }

        verificando = true;
        btnVerificar.disabled = true;
        btnVerificar.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Mostrando…';
        ocultarResultado();

        try {
            const params = new URLSearchParams(f);
            const r = await fetch(`${URL('contarAjax')}?${params.toString()}`);
            const j = await r.json();
            if (!j.ok) throw new Error(j.mensaje || 'No se pudo verificar.');

            const comoPdf = j.salida === 'pdf';
            const salida = j.cantidad === 0 ? '—' : (comoPdf ? 'Un solo PDF' : 'ZIP');
            pintarStats(j.cantidad, salida, j.limite);
            pintarResumen(f, j);
            ultimaCantidad = j.cantidad;
            ultimaSalida = j.salida;

            if (j.cantidad === 0) {
                mostrarAlerta('No se encontraron documentos con esos filtros.', 'alert-secondary');
            } else if (!j.dentro_limite) {
                mostrarAlerta(
                    `Se encontraron <strong>${j.cantidad}</strong> documentos y el máximo por descarga es ` +
                    `<strong>${j.limite}</strong>. Reduce el período.`,
                    'alert-warning'
                );
            } else {
                btnDescargar.innerHTML = comoPdf
                    ? '<i class="bi bi-download me-1"></i>Descargar PDF'
                    : '<i class="bi bi-download me-1"></i>Descargar ZIP';
                elResPie.style.display = '';
                elResCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        } catch (e) {
            $('dm-res-cantidad').textContent = '—';
            $('dm-res-detalle').innerHTML = '';
            elResCard.style.display = '';
            mostrarAlerta(esc(e.message), 'alert-danger');
        } finally {
            verificando = false;
            btnVerificar.disabled = false;
            btnVerificar.innerHTML = '<i class="bi bi-search me-1"></i>Mostrar';
        }
    }

    let descargando = false;

    /**
     * Descarga con la pieza común CMG_descargar (app.js): mientras el servidor arma
     * el PDF/ZIP —puede tardar con muchos documentos— muestra el aviso «Generando
     * N documentos…» con un botón Cancelar, y al terminar guarda el archivo. Si el
     * servidor responde un error, el aviso muestra el motivo.
     */
    async function descargar() {
        if (descargando || elResPie.style.display === 'none') return;
        descargando = true;
        btnDescargar.disabled = true;

        const url = `${URL('descargarAjax')}?${new URLSearchParams(filtros()).toString()}`;
        const nombre = ultimaCantidad === 1 ? '1 documento' : `${ultimaCantidad} documentos`;
        const archivo = ultimaSalida === 'pdf' ? 'descarga.pdf' : 'descarga.zip';
        try {
            await window.CMG_descargar(url, { nombre, archivo, cancelable: true });
        } finally {
            descargando = false;
            btnDescargar.disabled = false;
        }
    }

    function limpiar() {
        const hoy = new Date();
        // Rango de fechas por defecto: el mes actual completo (día 1 al último día).
        const ultimoDia = new Date(hoy.getFullYear(), hoy.getMonth() + 1, 0).getDate();
        const ym = `${hoy.getFullYear()}-${dos(hoy.getMonth() + 1)}`;
        elModo.value = 'mes';
        $('dm-mes').value = String(hoy.getMonth() + 1);
        $('dm-anio').value = String(hoy.getFullYear());
        $('dm-desde').value = `${ym}-01`;
        $('dm-hasta').value = `${ym}-${dos(ultimoDia)}`;
        $('dm-numero-desde').value = '';
        $('dm-numero-hasta').value = '';
        elFormato.value = 'pdf';
        elEntrega.value = 'unico';
        limpiarTercero();
        actualizarBloquesModo();
        actualizarFormatoDisponible();
    }

    window.DM = { verificar, descargar, limpiar };
})();
