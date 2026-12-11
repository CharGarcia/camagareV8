/**
 * Componente reutilizable: pestaña "Asiento Contable" de los modales de documento.
 *
 * Una sola pieza para Compras, Notas de crédito, Ingresos, Egresos, etc. — muestra el asiento
 * del documento, permite corregirlo a mano y lo guarda contra el módulo de Asientos Contables,
 * que es quien valida el cuadre contra el documento, los permisos y la auditoría.
 *
 * Reglas que implementa (ver app/helpers/AsientoPestana.php):
 *  - La pestaña solo existe si el usuario ve `modulos/asientos_contables` (lo decide la vista).
 *  - Solo se edita si además puede actualizar ese módulo Y el asiento ya está generado: sobre una
 *    vista previa no hay nada que guardar todavía.
 *  - El asiento debe cuadrar en base al documento: se avisa en vivo con el mismo criterio que
 *    aplica el servidor (línea de cartera si el documento tiene cuenta configurada; total Debe
 *    si no la tiene) y el guardado con diferencia exige confirmación.
 *
 * Uso (ids: los que genera app/views/partials/asiento_tab.php con el mismo prefijo):
 *   const tab = crearAsientoTab({
 *     prefijo: 'mc',                                     // → mc-asiento-tbody, mc-asiento-save, …
 *     previewUrl: `${CMG_urlBase}/getAsientoSugeridoAjax`, // { ok, detalles, es_guardado, asiento, cuadre_documento, aviso? }
 *     soloRegistrado: true,                              // opcional: sin asiento registrado no hay vista previa, solo el aviso
 *     manualUrl: `${CMG_urlBase}/registrarAsientoManualAjax`, // opcional: si la vista previa responde
 *                                                        // { ok:false, permite_manual:true, detalles, diferencia }
 *                                                        // (documento que no cuadra y no se puede corregir), deja
 *                                                        // armar el asiento a mano y lo registra en esta URL
 *                                                        // (POST id + detalles_json [+ confirmar_descuadre]). Hoy: Compras.
 *     cuentasUrl: `${BASE_URL}/modulos/plan-cuentas/searchAjaxCuentas`,
 *     asientosUrl: `${BASE_URL}/modulos/asientos-contables`,
 *     onGuardado: () => { … }                            // opcional: refrescar el documento
 *   });
 *   tab.cargar(idDocumento);   // idDocumento = 0 → "guarda el documento para generar el asiento"
 *
 * Compatibilidad: los módulos que aún pasan ids sueltos (tbodyId, debeId, …) siguen funcionando;
 * sin `prefijo` no hay botones de guardar y la pestaña se comporta como la vista previa anterior.
 */
(function () {
    function debounce(fn, ms) {
        let t;
        return function (...a) { clearTimeout(t); t = setTimeout(() => fn.apply(this, a), ms); };
    }

    function escHtml(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    // ── Lista de cuentas flotante ─────────────────────────────────────────────────────────
    // La tabla del asiento vive en una tarjeta con `overflow:hidden` y un `.table-responsive`
    // con scroll propio: una lista `position:absolute` dentro de la celda quedaba recortada por
    // la tarjeta. Por eso hay UNA sola lista para toda la página, colgada del <body> con
    // `position:fixed` y z-index por encima de los modales (5060), pegada al input que la abrió:
    // debajo, o encima si abajo no cabe. Si la página cargó js/components/dropdown_flotante.js
    // (CMG_anclarDropdown) se usa ese, que además resuelve el teclado del celular.
    let ddCuentas = null;      // la lista
    let ddDueno = null;        // input que la abrió
    let ddPropio = false;      // posicionada por este archivo (sin CMG_anclarDropdown)
    function listaCuentas() {
        if (!ddCuentas || !document.body.contains(ddCuentas)) {
            ddCuentas = document.createElement('div');
            ddCuentas.className = 'list-group shadow rounded-3 d-none';
            ddCuentas.style.cssText = 'position:fixed;z-index:9999;max-height:250px;overflow-y:auto;background:#fff;';
            document.body.appendChild(ddCuentas);
        }
        return ddCuentas;
    }
    function ocultarListaCuentas(input) {
        if (!ddCuentas || (input && ddDueno !== input)) return;
        ddCuentas.classList.add('d-none');
        ddDueno = null;
    }
    function posicionarListaCuentas(input) {
        const dd = ddCuentas;
        const r = input.getBoundingClientRect();
        const altoVista = document.documentElement.clientHeight || window.innerHeight;
        const anchoVista = document.documentElement.clientWidth || window.innerWidth;
        // Celda angosta: la lista se ensancha para que el nombre de la cuenta se lea entero.
        const ancho = Math.min(Math.max(r.width, 380), anchoVista - 16);
        dd.style.width = ancho + 'px';
        dd.style.left = Math.max(8, Math.min(r.left, anchoVista - ancho - 8)) + 'px';
        const abajo = altoVista - r.bottom - 8;
        const arriba = r.top - 8;
        if (abajo >= 150 || abajo >= arriba) {
            dd.style.top = (r.bottom + 2) + 'px';
            dd.style.bottom = 'auto';
            dd.style.maxHeight = Math.min(250, Math.max(120, abajo)) + 'px';
        } else {
            dd.style.top = 'auto';
            dd.style.bottom = (altoVista - r.top + 2) + 'px';
            dd.style.maxHeight = Math.min(250, arriba) + 'px';
        }
    }
    function mostrarListaCuentas(input) {
        const dd = listaCuentas();
        ddDueno = input;
        if (typeof window.CMG_anclarDropdown === 'function') {
            ddPropio = false;
            window.CMG_anclarDropdown(dd, input, { anchoMinimo: 380, altoMaximo: 250 });
            return;
        }
        ddPropio = true;
        dd.classList.remove('d-none');
        posicionarListaCuentas(input);
    }
    // Sin CMG_anclarDropdown: al scrollear el modal o la tabla la lista sigue al input, y se
    // cierra si el input sale de la vista. capture: el scroll de un contenedor no burbujea.
    window.addEventListener('scroll', () => {
        if (!ddPropio || !ddDueno || !ddCuentas || ddCuentas.classList.contains('d-none')) return;
        if (!document.body.contains(ddDueno) || ddDueno.getClientRects().length === 0) { ocultarListaCuentas(); return; }
        posicionarListaCuentas(ddDueno);
    }, { passive: true, capture: true });
    window.addEventListener('resize', () => { if (ddPropio && ddDueno) posicionarListaCuentas(ddDueno); }, { passive: true });
    // Al cerrar el modal (o cambiar de pestaña) la lista no puede quedar flotando sola.
    document.addEventListener('hide.bs.modal', () => ocultarListaCuentas());
    document.addEventListener('hide.bs.tab', () => ocultarListaCuentas());

    // Centros de costo y proyectos activos de la empresa: una sola consulta por página, la
    // comparten todas las pestañas de asiento que haya en ella.
    let opcionesDimPromesa = null;
    function cargarOpcionesDim(urlAsientos) {
        if (!opcionesDimPromesa) {
            opcionesDimPromesa = fetch(`${urlAsientos}/getSelectDataAjax`)
                .then(r => r.json())
                .then(j => ({
                    centros: (j && j.ok && j.data && j.data.centros_costo) || [],
                    proyectos: (j && j.ok && j.data && j.data.proyectos) || [],
                }))
                .catch(() => { opcionesDimPromesa = null; return { centros: [], proyectos: [] }; });
        }
        return opcionesDimPromesa;
    }

    window.crearAsientoTab = function (cfg) {
        const colspan = cfg.colspan || 5;
        const p = cfg.prefijo || null;
        // Los ids explícitos mandan sobre el prefijo: así los módulos que ya tenían su HTML
        // propio pueden migrar campo por campo sin romperse.
        const ids = {
            tbody:      cfg.tbodyId      || (p ? `${p}-asiento-tbody` : null),
            debe:       cfg.debeId       || (p ? `${p}-asiento-debe` : null),
            haber:      cfg.haberId      || (p ? `${p}-asiento-haber` : null),
            dif:        cfg.difId        || (p ? `${p}-asiento-dif` : null),
            badge:      cfg.badgeId      || (p ? `${p}-asiento-badge` : null),
            count:      cfg.countId      || (p ? `${p}-asiento-count` : null),
            status:     cfg.statusId     || (p ? `${p}-asiento-status` : null),
            add:        cfg.addBtnId     || (p ? `${p}-asiento-add` : null),
            save:       cfg.saveBtnId    || (p ? `${p}-asiento-save` : null),
            restore:    cfg.restoreBtnId || (p ? `${p}-asiento-restore` : null),
            docFila:    p ? `${p}-asiento-doc` : null,
            docEtiqueta:p ? `${p}-asiento-doc-etiqueta` : null,
            docTotal:   p ? `${p}-asiento-doc-total` : null,
            docEstado:  p ? `${p}-asiento-doc-estado` : null,
            cab:        p ? `${p}-asiento-cab` : null,
            numero:     p ? `${p}-asiento-numero` : null,
            fecha:      p ? `${p}-asiento-fecha` : null,
            pdf:        p ? `${p}-asiento-pdf` : null,
        };

        const $ = (id) => (id ? document.getElementById(id) : null);
        const filas = () => (ids.tbody ? document.querySelectorAll('#' + ids.tbody + ' .asiento-linea-row') : []);

        let manual = false;        // ¿el usuario tocó algo desde que se cargó?
        let guardable = false;     // ¿se puede guardar el asiento desde aquí? (asiento ya registrado)
        let cabecera = null;       // cabecera del asiento guardado (null = vista previa)
        let cuadreDoc = null;      // importe del documento y cuentas de cartera con qué comparar
        let editable = false;      // ¿esta carga admite edición?
        let nuevoManual = false;   // ¿se arma a mano un asiento que el sistema no pudo generar? (ver cfg.manualUrl)
        let guardando = false;     // un guardado en curso (§8: un guardado = un registro)
        let idDocumento = 0;
        let opcionesDim = { centros: [], proyectos: [] };
        let cargando = false;          // una carga en curso
        let pendienteGenerar = false;  // se cargó con la pestaña oculta y el documento no tiene asiento

        // ── Centro de costo / proyecto por línea ─────────────────────────────────

        /** <option> del select; si la línea trae uno que ya no está activo, se agrega igual para no perderlo. */
        function opcionesSelect(lista, valor, nombreActual) {
            let html = '<option value="">—</option>';
            let esta = false;
            lista.forEach(o => {
                const sel = String(o.id) === String(valor || '');
                if (sel) esta = true;
                html += `<option value="${escHtml(o.id)}"${sel ? ' selected' : ''}>${escHtml(o.nombre)}</option>`;
            });
            if (valor && !esta) {
                html += `<option value="${escHtml(valor)}" selected>${escHtml(nombreActual || ('#' + valor))} (inactivo)</option>`;
            }
            return html;
        }

        /** Cada columna se ve si la empresa tiene registros de ese tipo o si alguna línea ya trae uno. */
        function pintarColumnasDim() {
            const tabla = p ? $(`${p}-asiento-table`) : null;
            if (!tabla) return;
            let hayCentro = opcionesDim.centros.length > 0, hayProyecto = opcionesDim.proyectos.length > 0;
            filas().forEach(tr => {
                if (tr.querySelector('.input-centro-costo')?.value) hayCentro = true;
                if (tr.querySelector('.input-proyecto')?.value) hayProyecto = true;
            });
            tabla.classList.toggle('asiento-sin-centro', !hayCentro);
            tabla.classList.toggle('asiento-sin-proyecto', !hayProyecto);
        }

        /**
         * Al elegir la cuenta de una línea se proponen el centro / proyecto de su periodo
         * (Plan de Cuentas), solo en los selects que estén vacíos.
         */
        async function precargarDimension(tr, idCuenta) {
            const selCc = tr.querySelector('.input-centro-costo'), selPr = tr.querySelector('.input-proyecto');
            if (!selCc || !selPr || (selCc.value && selPr.value)) return;
            const fecha = (cabecera && cabecera.fecha_asiento) || new Date().toISOString().slice(0, 10);
            try {
                const j = await (await fetch(`${urlAsientos()}/getDimensionSugeridaAjax?id_cuenta=${encodeURIComponent(idCuenta)}&fecha=${encodeURIComponent(fecha)}`)).json();
                const s = j && j.ok ? j.data : null;
                if (!s) return;
                if (!selCc.value && s.id_centro_costo && selCc.querySelector(`option[value="${s.id_centro_costo}"]`)) selCc.value = String(s.id_centro_costo);
                if (!selPr.value && s.id_proyecto && selPr.querySelector(`option[value="${s.id_proyecto}"]`)) selPr.value = String(s.id_proyecto);
                pintarColumnasDim();
            } catch (err) { console.error('Centro / proyecto sugerido:', err); }
        }

        // ── Totales y cuadre ──────────────────────────────────────────────────────

        /**
         * Línea con valor y SIN cuenta contable: se pinta en rojo (clase `asiento-linea-sin-cuenta`,
         * estilo en app.css) para que se vea de inmediato cuál falta completar — p. ej. la diferencia
         * que propone el registro manual o una cuenta que la configuración contable no resolvió.
         * Se reevalúa en cada recalcular(): al elegir la cuenta la marca se quita sola.
         */
        function marcarSinCuenta(tr, debe, haber) {
            const inp = tr.querySelector('.input-cuenta-nombre');
            const sinCuenta = !tr.querySelector('.input-id-cuenta-contable')?.value && (debe > 0 || haber > 0);
            tr.classList.toggle('asiento-linea-sin-cuenta', sinCuenta);
            if (!inp) return;
            if (sinCuenta) {
                inp.title = 'Falta la cuenta contable de esta línea';
                if (!inp.dataset.phOriginal) inp.dataset.phOriginal = inp.placeholder || '';
                inp.placeholder = editable ? 'Falta la cuenta contable: escriba código o nombre...' : 'Falta la cuenta contable';
            } else {
                inp.classList.remove('is-invalid');
                if (inp.dataset.phOriginal !== undefined) {
                    inp.placeholder = inp.dataset.phOriginal;
                    delete inp.dataset.phOriginal;
                    inp.title = '';
                }
            }
        }

        function recalcular() {
            let td = 0, th = 0;
            filas().forEach(tr => {
                const d = parseFloat(tr.querySelector('.input-debe').value) || 0;
                const h = parseFloat(tr.querySelector('.input-haber').value) || 0;
                td += d;
                th += h;
                marcarSinCuenta(tr, d, h);
            });
            const lblD = $(ids.debe), lblH = $(ids.haber), lblDif = $(ids.dif), badge = $(ids.badge), cnt = $(ids.count);
            if (lblD) lblD.textContent = td.toFixed(2);
            if (lblH) lblH.textContent = th.toFixed(2);
            const diff = Math.abs(td - th);
            if (lblDif) {
                lblDif.textContent = diff.toFixed(2);
                lblDif.classList.toggle('text-danger', diff >= 0.005);
                lblDif.classList.toggle('text-success', diff < 0.005);
            }
            if (badge) {
                if (filas().length === 0) {
                    // Sin líneas (asiento aún no generado): no hay nada que calificar; un
                    // «Descuadrado» en rojo se leía como un error del documento.
                    badge.className = 'badge d-none';
                    badge.textContent = '';
                } else if (diff < 0.005 && (td > 0 || th > 0)) {
                    badge.className = 'badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2';
                    badge.textContent = 'Cuadrado';
                } else {
                    badge.className = 'badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-2';
                    badge.textContent = 'Descuadrado';
                }
            }
            if (cnt) cnt.textContent = filas().length;
            renderCuadreDocumento();
        }

        /**
         * Con qué monto del asiento se compara el importe del documento. Réplica exacta del
         * criterio del servidor (AsientoContableRules::evaluarCuadreDocumento): si el documento
         * tiene cuenta de cartera configurada se compara esa línea —el Debe total incluye costo
         * de ventas y descuentos, así que no sirve de referencia—; si no, el total Debe.
         */
        function montoComparableConDocumento() {
            const cuentas = (cuadreDoc.cuentas_cartera || []).map(Number);
            const lado = cuadreDoc.lado === 'haber' ? 'haber' : 'debe';

            let totalDebe = 0, montoCartera = 0, hayCartera = false;
            filas().forEach(tr => {
                const idCuenta = parseInt(tr.querySelector('.input-id-cuenta-contable')?.value || 0, 10);
                totalDebe += parseFloat(tr.querySelector('.input-debe')?.value || 0);
                if (cuentas.length > 0 && cuentas.includes(idCuenta)) {
                    hayCartera = true;
                    montoCartera += parseFloat(tr.querySelector(lado === 'haber' ? '.input-haber' : '.input-debe')?.value || 0);
                }
            });

            return hayCartera
                ? { monto: montoCartera, base: 'cartera' }
                : { monto: totalDebe, base: cuentas.length > 0 ? 'sin_cartera' : 'total_debe' };
        }

        function renderCuadreDocumento() {
            const fila = $(ids.docFila);
            if (!fila) return;

            if (!cuadreDoc || filas().length === 0) {
                fila.classList.add('d-none');
                return;
            }
            fila.classList.remove('d-none');

            const total = parseFloat(cuadreDoc.total_documento || 0);
            const tolerancia = parseFloat(cuadreDoc.tolerancia || 0.03);
            const doc = (cuadreDoc.etiqueta || 'Documento')
                      + (cuadreDoc.numero_documento ? ' ' + cuadreDoc.numero_documento : '');

            const elEtq = $(ids.docEtiqueta), elTot = $(ids.docTotal), elEst = $(ids.docEstado);
            if (elEtq) elEtq.textContent = doc;
            if (elTot) elTot.textContent = total.toFixed(2);
            if (!elEst) return;

            const { monto, base } = montoComparableConDocumento();
            const dif = Math.abs(total - monto);

            if (base === 'sin_cartera') {
                elEst.textContent = 'Falta la línea de la cuenta por ' + (cuadreDoc.lado === 'haber' ? 'pagar' : 'cobrar') + ': sin ella no se puede guardar.';
                elEst.className = 'small fw-bold text-danger';
            } else if (dif <= tolerancia) {
                elEst.textContent = base === 'cartera'
                    ? 'Coincide con la cuenta por ' + (cuadreDoc.lado === 'haber' ? 'pagar' : 'cobrar') + ' del asiento.'
                    : 'Coincide con el total del asiento.';
                elEst.className = 'small text-success';
            } else {
                elEst.textContent = (base === 'cartera' ? 'Cartera del asiento: ' : 'Asiento: ')
                                  + monto.toFixed(2) + ' · diferencia: ' + dif.toFixed(2);
                elEst.className = 'small fw-bold text-danger';
            }
        }

        /** Número (y fecha) del asiento registrado; se oculta mientras no haya asiento. */
        function pintarNumero() {
            const cab = $(ids.cab);
            if (!cab) return;
            const num = cabecera ? String(cabecera.numero_comprobante || (cabecera.id ? '#' + cabecera.id : '')) : '';
            if (!num) { cab.classList.add('d-none'); cab.classList.remove('d-flex'); return; }
            const elNum = $(ids.numero), elFecha = $(ids.fecha);
            if (elNum) elNum.textContent = num;
            if (elFecha) {
                const f = String(cabecera.fecha_asiento || '');
                elFecha.textContent = /^\d{4}-\d{2}-\d{2}$/.test(f) ? 'Fecha: ' + f.split('-').reverse().join('-') : '';
            }
            cab.classList.remove('d-none');
            cab.classList.add('d-flex');
        }

        // ── Desglose de una línea («¿De dónde sale este valor?») ─────────────────
        // El servidor arma el asiento que corresponde al documento con las líneas que forman cada
        // valor; aquí se buscan las de la misma cuenta y el mismo lado (Debe/Haber) que la fila.
        let desgloseCache = null;   // { id, promesa, json } — se pide una vez por documento abierto

        function pedirDesglose() {
            if (!desgloseCache || desgloseCache.id !== idDocumento) {
                const id = idDocumento;
                const entrada = { id, json: null };
                entrada.promesa = fetch(`${cfg.desgloseUrl}?id=${encodeURIComponent(id)}`)
                    .then(r => r.json())
                    .catch(() => ({ ok: false, error: 'No se pudo consultar el desglose. Verifique su conexión.' }))
                    .then(json => {
                        if (json.ok) entrada.json = json;                     // ya listo: la próxima vez no hay espera
                        else if (desgloseCache === entrada) desgloseCache = null; // un error no se queda guardado
                        return json;
                    });
                desgloseCache = entrada;
            }
            return desgloseCache.promesa;
        }

        async function abrirDesglose(tr) {
            if (!cfg.desgloseUrl || !idDocumento || typeof Swal === 'undefined') return;
            const idCuenta = parseInt(tr.querySelector('.input-id-cuenta-contable')?.value || '0', 10);
            const debe  = parseFloat(tr.querySelector('.input-debe')?.value || 0) || 0;
            const haber = parseFloat(tr.querySelector('.input-haber')?.value || 0) || 0;
            const lado  = debe > 0 ? 'debe' : 'haber';
            const valorLinea = lado === 'debe' ? debe : haber;
            const cuentaTxt = tr.querySelector('.input-cuenta-nombre')?.value || '';
            const fmt = (n) => (Number(n) || 0).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            const fmtCant = (n) => (n === null || n === undefined) ? '' : (Number(n) || 0).toLocaleString('es-EC', { maximumFractionDigits: 6 });

            // El aviso «Consultando…» solo cuando de verdad hay que esperar al servidor. Con el
            // desglose ya en memoria, abrirlo y reemplazarlo enseguida dejaba el spinner de su
            // didOpen (que corre tarde) pegado en la ventana del resultado: se quedaba cargando.
            let json = (desgloseCache && desgloseCache.id === idDocumento) ? desgloseCache.json : null;
            if (!json) {
                Swal.fire({ title: 'Consultando…', allowOutsideClick: false, showConfirmButton: false });
                Swal.showLoading();
                json = await pedirDesglose();
            }
            if (!json.ok) {
                Swal.fire({ title: 'Desglose no disponible', html: escHtml(json.error || 'No se pudo armar el desglose.'),
                            icon: 'info', showConfirmButton: true, didOpen: () => Swal.hideLoading() });
                return;
            }

            const lineas = (json.data || []).filter(l =>
                parseInt(l.id_cuenta_contable, 10) === idCuenta && (lado === 'debe' ? l.debe > 0 : l.haber > 0));
            // Una cuenta puede recibir valores de varios conceptos (p. ej. ventas e ICE): se agrupan
            // por concepto para que se vea de qué parte del documento viene cada uno.
            const variosConceptos = new Set(lineas.map(l => l.referencia_detalle)).size > 1;
            // Estilos en línea: la ventana (SweetAlert) centra el texto y parte palabras; así la
            // descripción va a la izquierda (y baja de renglón si es larga) y las cifras a la derecha, sin partirse.
            const CEL_D = 'text-align:left;white-space:normal;overflow-wrap:anywhere;vertical-align:middle;';
            const CEL_N = 'text-align:right;white-space:nowrap;vertical-align:middle;';
            let filas = '', total = 0, sinDetalle = [];
            lineas.forEach(l => {
                const items = Array.isArray(l.desglose) ? l.desglose : [];
                if (!items.length) { sinDetalle.push(l); return; }
                if (variosConceptos) {
                    filas += `<tr class="table-light"><td colspan="3" class="small fw-bold text-muted" style="${CEL_D}">${escHtml(l.referencia_detalle || 'Concepto')}</td></tr>`;
                }
                items.forEach(it => {
                    total += Number(it.valor) || 0;
                    filas += `<tr>
                        <td style="${CEL_D}">${escHtml(it.descripcion)}</td>
                        <td class="text-muted" style="${CEL_N}">${fmtCant(it.cantidad)}</td>
                        <td style="${CEL_N}">${fmt(it.valor)}</td></tr>`;
                });
            });
            sinDetalle.forEach(l => {
                const v = lado === 'debe' ? l.debe : l.haber;
                total += Number(v) || 0;
                filas += `<tr><td class="fst-italic" style="${CEL_D}">${escHtml(l.referencia_detalle || 'Valor del documento')}</td><td style="${CEL_N}"></td><td style="${CEL_N}">${fmt(v)}</td></tr>`;
            });
            total = typeof window.CMG_r2 === 'function' ? window.CMG_r2(total) : Number(total.toFixed(2));

            let html;
            if (!filas) {
                html = `<p class="mb-0 small text-muted">Este valor no sale de las líneas del documento con la configuración contable actual: puede ser una línea agregada o cambiada a mano en el asiento, o una cuenta que se cambió en Configuración contable después de generarlo.</p>`;
            } else {
                const difiere = Math.abs(total - valorLinea) >= 0.01;
                html = `
                    <div class="table-responsive" style="max-height:55vh;">
                      <table class="table table-sm table-hover mb-2" style="font-size:.8rem;width:100%;table-layout:fixed;">
                        <colgroup><col><col style="width:80px;"><col style="width:110px;"></colgroup>
                        <thead class="table-light"><tr><th style="${CEL_D}">Línea del documento</th><th style="${CEL_N}">Cant.</th><th style="${CEL_N}">Valor</th></tr></thead>
                        <tbody>${filas}</tbody>
                        <tfoot><tr class="fw-bold"><td style="${CEL_D}">Total</td><td style="${CEL_N}"></td><td style="${CEL_N}">${fmt(total)}</td></tr></tfoot>
                      </table>
                    </div>
                    ${difiere ? `<div class="alert alert-warning py-1 px-2 small mb-0 text-start"><i class="bi bi-exclamation-triangle me-1"></i>La suma (${fmt(total)}) no coincide con el valor de esta línea (${fmt(valorLinea)}): el asiento se editó a mano, lleva un ajuste por redondeo o la configuración contable cambió después de generarlo.</div>` : ''}`;
            }
            Swal.fire({
                title: `<span style="font-size:1rem;">${escHtml(cuentaTxt)}</span>`,
                html: `<div class="small text-muted mb-2">${lado === 'debe' ? 'Debe' : 'Haber'}: <strong>${fmt(valorLinea)}</strong></div>${html}`,
                width: 640,
                confirmButtonText: 'Cerrar',
                showConfirmButton: true,
                didOpen: () => Swal.hideLoading(),   // por si quedó un spinner de una consulta anterior
            });
        }

        // ── Líneas ────────────────────────────────────────────────────────────────

        function agregarLinea(idCuenta = '', codigo = '', nombre = '', debe = 0, haber = 0, referencia = '', extra = null) {
            const tbody = $(ids.tbody);
            if (!tbody) return;
            const ph = tbody.querySelector('td[colspan]');
            if (ph) tbody.innerHTML = '';

            const tr = document.createElement('tr');
            tr.className = 'asiento-linea-row';
            // Centro de costo y proyecto de la línea: se eligen aquí (p. ej. dos facturas del mismo
            // proveedor y la misma cuenta, cada una de un proyecto distinto) y viajan al guardar.
            const ex = extra || {};
            const dv = parseFloat(debe || 0), hv = parseFloat(haber || 0);
            const ro = editable ? '' : 'readonly';
            const dis = editable ? '' : 'disabled';
            const estiloSel = 'padding:0 4px;height:20px;font-size:0.78rem;';
            tr.innerHTML = `
                <td class="ps-3 position-relative align-middle p-0">
                    <div class="d-flex align-items-center">
                        ${cfg.desgloseUrl && idDocumento > 0 ? '<a href="#" role="button" class="btn btn-link btn-sm text-info p-0 ms-1 shadow-none border-0 btn-desglose-asiento-linea flex-shrink-0" title="¿De dónde sale este valor?"><i class="bi bi-info-circle"></i></a>' : ''}
                        <input type="text" class="form-control border-0 bg-transparent input-cuenta-nombre" ${ro} placeholder="${editable ? 'Escriba código o cuenta contable...' : ''}" value="${nombre ? (codigo ? codigo + ' - ' + nombre : nombre) : ''}" style="padding:0 4px;height:20px;font-size:0.78rem;">
                    </div>
                    <input type="hidden" class="input-id-cuenta-contable" value="${idCuenta}">
                </td>
                <td class="align-middle p-0"><input type="number" step="0.01" class="form-control text-end border-0 bg-transparent fw-medium input-debe text-primary" ${ro} placeholder="0.00" value="${dv.toFixed(2) === '0.00' ? '' : dv.toFixed(2)}" style="padding:0 4px;height:20px;font-size:0.78rem;"></td>
                <td class="align-middle p-0"><input type="number" step="0.01" class="form-control text-end border-0 bg-transparent fw-medium input-haber text-primary" ${ro} placeholder="0.00" value="${hv.toFixed(2) === '0.00' ? '' : hv.toFixed(2)}" style="padding:0 4px;height:20px;font-size:0.78rem;"></td>
                <td class="align-middle p-0 asiento-col-centro"><select class="form-select form-select-sm border-0 bg-transparent input-centro-costo" ${dis} style="${estiloSel}">${opcionesSelect(opcionesDim.centros, ex.id_centro_costo, ex.nombre_centro_costo)}</select></td>
                <td class="align-middle p-0 asiento-col-proyecto"><select class="form-select form-select-sm border-0 bg-transparent input-proyecto" ${dis} style="${estiloSel}">${opcionesSelect(opcionesDim.proyectos, ex.id_proyecto, ex.nombre_proyecto)}</select></td>
                <td class="align-middle p-0"><input type="text" class="form-control border-0 bg-transparent input-referencia text-muted fst-italic" ${ro} placeholder="${editable ? 'Referencia' : ''}" value="${escHtml(referencia)}" title="${escHtml(referencia)}" style="padding:0 4px;height:20px;font-size:0.78rem;min-width:320px;"></td>
                <td class="text-center p-0 align-middle" style="width:40px;">
                    ${editable ? '<button type="button" class="btn btn-link btn-sm text-danger p-0 shadow-none border-0 btn-del-asiento-linea" title="Eliminar línea"><i class="bi bi-trash3 fs-6"></i></button>' : ''}
                </td>`;
            tbody.appendChild(tr);
            // Enlace (no <button>) para que siga activo en modales de solo lectura.
            tr.querySelector('.btn-desglose-asiento-linea')?.addEventListener('click', (e) => { e.preventDefault(); abrirDesglose(tr); });

            const inpCuenta = tr.querySelector('.input-cuenta-nombre');
            const hiddenCuenta = tr.querySelector('.input-id-cuenta-contable');
            // La lista de cuentas es la flotante de la página (listaCuentas()), no un hijo de la celda.
            const inpDebe = tr.querySelector('.input-debe');
            const inpHaber = tr.querySelector('.input-haber');
            const inpRef = tr.querySelector('.input-referencia');
            // Referencias largas: el texto completo se ve al pasar el mouse.
            inpRef.addEventListener('input', () => { inpRef.title = inpRef.value; });

            pintarColumnasDim();
            if (!editable) { recalcular(); return; }

            tr.querySelector('.btn-del-asiento-linea').addEventListener('click', () => { tr.remove(); manual = true; recalcular(); });
            tr.querySelector('.input-centro-costo').addEventListener('change', () => { manual = true; });
            tr.querySelector('.input-proyecto').addEventListener('change', () => { manual = true; });

            inpCuenta.addEventListener('input', debounce(async (e) => {
                const q = e.target.value.trim();
                // El texto ya no describe la cuenta fijada: se suelta el id para que el cuadre en
                // vivo deje de contar esa línea como cartera hasta que se elija una cuenta real.
                hiddenCuenta.value = '';
                recalcular();
                if (q.length < 2) { ocultarListaCuentas(inpCuenta); return; }
                try {
                    const json = await (await fetch(`${cfg.cuentasUrl}?q=${encodeURIComponent(q)}`)).json();
                    const arr = json.data || json.cuentas || [];
                    // La respuesta llegó tarde y el usuario ya está en otra cuenta: no se pisa su lista.
                    if (document.activeElement !== inpCuenta) return;
                    const dropdown = listaCuentas();
                    dropdown.innerHTML = '';
                    if (arr.length) {
                        arr.forEach(c => {
                            const btn = document.createElement('button');
                            btn.type = 'button';
                            btn.className = 'list-group-item list-group-item-action py-1 px-2 border-0 small text-start';
                            btn.innerHTML = `<code class="text-secondary me-2">${c.codigo}</code> <span class="fw-medium">${c.nombre}</span>`;
                            btn.onmousedown = (evt) => {
                                evt.preventDefault();
                                hiddenCuenta.value = c.id;
                                inpCuenta.value = `${c.codigo} - ${c.nombre}`;
                                ocultarListaCuentas();
                                manual = true;
                                recalcular();
                                precargarDimension(tr, c.id);
                            };
                            dropdown.appendChild(btn);
                        });
                        mostrarListaCuentas(inpCuenta);
                    } else {
                        dropdown.innerHTML = '<div class="list-group-item small text-muted text-center py-2">Sin cuentas</div>';
                        mostrarListaCuentas(inpCuenta);
                    }
                } catch (err) { console.error('Autocompletar cuentas:', err); }
            }, 250));
            inpCuenta.addEventListener('blur', () => setTimeout(() => ocultarListaCuentas(inpCuenta), 200));
            inpDebe.addEventListener('input', () => { if (parseFloat(inpDebe.value) > 0) inpHaber.value = ''; manual = true; recalcular(); });
            inpHaber.addEventListener('input', () => { if (parseFloat(inpHaber.value) > 0) inpDebe.value = ''; manual = true; recalcular(); });
            inpRef.addEventListener('input', () => { manual = true; });

            recalcular();
        }

        function placeholder(msg, cls) {
            const tbody = $(ids.tbody);
            if (tbody) tbody.innerHTML = `<tr><td colspan="${colspan}" class="text-center py-4 ${cls || 'text-muted'}">${msg}</td></tr>`;
            recalcular();
        }

        function setStatus(html, cls) {
            const el = $(ids.status);
            if (!el) return;
            el.innerHTML = html || '';
            el.className = 'px-1 pt-2 small ' + (cls || 'text-muted');
        }

        /**
         * Muestra u oculta los botones según lo que admita esta carga.
         *
         * «Editable» y «guardable» no son lo mismo: en los módulos con `previewEditable`
         * (consignaciones, retornos y cambios de producto) las líneas de la VISTA PREVIA se
         * pueden completar a mano, pero no hay asiento que guardar todavía — esas líneas viajan
         * con el documento al pulsar Guardar en el modal.
         */
        function pintarBotones() {
            const add = $(ids.add), save = $(ids.save), restore = $(ids.restore);
            if (add) add.classList.toggle('d-none', !editable);
            if (save) save.classList.toggle('d-none', !guardable);
            if (restore) restore.classList.toggle('d-none', !(guardable && cabecera && cabecera.editado_manual));
        }

        // ── Carga ─────────────────────────────────────────────────────────────────

        function esVerdadero(v) { return v === true || v === 't' || v === '1' || v === 1; }

        /**
         * Asiento REAL del documento, tomado del módulo de Asientos Contables. Devuelve la
         * cabecera cuando ya existe (entonces la pestaña se puede editar y guardar) o null
         * cuando el documento todavía no se contabilizó — en ese caso deja igual el contexto
         * de cuadre, que el endpoint manda también en la rama "sin asiento" para que el
         * importe del documento se vea mientras se mira la vista previa.
         */
        async function cargarAsientoReal() {
            if (!cfg.moduloOrigen) return null;
            try {
                const url = `${urlAsientos()}/getDetalleAjax?modulo=${encodeURIComponent(cfg.moduloOrigen)}&id_ref=${idDocumento}`;
                const res = await (await fetch(url)).json();
                if (!res.ok || !res.data) {
                    cuadreDoc = res.cuadre_documento || null;
                    return null;
                }
                const d = res.data;
                cuadreDoc = d.cuadre_documento || null;
                const estado = String(d.estado || '').toLowerCase().trim();
                const tipo   = String(d.tipo_comprobante || '').toLowerCase().trim();
                return {
                    id: parseInt(d.id, 10),
                    fecha_asiento: String(d.fecha_asiento || '').slice(0, 10),
                    tipo_comprobante: d.tipo_comprobante || 'diario',
                    numero_comprobante: d.numero_comprobante || '',
                    concepto: d.concepto || '',
                    estado: d.estado || 'contabilizado',
                    observaciones: d.observaciones || '',
                    modulo_origen: d.modulo_origen || cfg.moduloOrigen,
                    // Un asiento de OTRO origen (p. ej. el histórico 'migracion' enlazado al
                    // documento) conserva su referencia tal cual: no se le escribe el id del
                    // documento al guardarlo.
                    id_referencia_origen: d.id_referencia_origen
                        || ((d.modulo_origen && d.modulo_origen !== cfg.moduloOrigen) ? '' : idDocumento),
                    editado_manual: esVerdadero(d.editado_manual),
                    // Un asiento anulado solo se modifica si es de tipo Diario: misma regla que
                    // aplica AsientosContablesController::update().
                    modificable: estado !== 'anulado' || tipo === 'diario',
                    detalles: d.detalles || [],
                };
            } catch (err) {
                console.error('Asiento del documento:', err);
                return null;
            }
        }

        /** ¿La pestaña se está viendo? (un tab-pane oculto o un modal cerrado no tienen cajas). */
        function pestanaVisible() {
            const tbody = $(ids.tbody);
            return !!(tbody && tbody.getClientRects().length > 0);
        }

        /**
         * Documento sin asiento: pide al servidor que lo genere en el acto (solo ese documento),
         * con la misma detección y reglas que la generación al abrir el módulo. Devuelve true si
         * quedó generado. Nunca lanza: si falla, la pestaña sigue con la vista previa de siempre,
         * que explica qué falta.
         */
        async function generarEnElActo() {
            if (!cfg.moduloOrigen || !idDocumento) return false;
            try {
                const fd = new FormData();
                fd.append('modulo_origen', cfg.moduloOrigen);
                fd.append('id', String(idDocumento));
                const base = (typeof BASE_URL !== 'undefined' ? BASE_URL : '').replace(/\/$/, '');
                const res = await (await fetch(`${base}/modulos/contabilidad-auto/generar-documento-ajax`, { method: 'POST', body: fd })).json();
                return !!(res && res.ok && res.generado);
            } catch (err) {
                console.error('Generar asiento del documento:', err);
                return false;
            }
        }

        // Si la pestaña se cargó oculta (el módulo precarga al abrir el modal) y el documento no
        // tenía asiento, generarlo cuando el usuario haga clic en ella. Los módulos que ya cargan
        // en 'shown.bs.tab' llaman a cargar() antes: entonces `cargando` corta este segundo intento.
        (function escucharPestana() {
            const tbody = $(ids.tbody);
            const pane = tbody ? tbody.closest('.tab-pane') : null;
            if (!pane || !pane.id) return;
            const sel = `[data-bs-target="#${pane.id}"], [href="#${pane.id}"]`;
            document.querySelectorAll(sel).forEach(btn => btn.addEventListener('shown.bs.tab', () => {
                setTimeout(() => {
                    if (pendienteGenerar && !cargando) cargar(idDocumento);
                }, 0);
            }));
        })();

        /**
         * @param {number} id id del documento.
         * @param {{vistaPrevia?: boolean}} [opciones] `vistaPrevia: true` salta el asiento
         *   registrado y muestra lo que armarían las reglas con los valores que hay AHORA en el
         *   formulario. Lo usa la factura de venta mientras se editan sus líneas.
         */
        async function cargar(id, opciones) {
            cargando = true;
            pendienteGenerar = false;
            try {
                return await cargarInterno(id, opciones);
            } finally {
                cargando = false;
            }
        }

        async function cargarInterno(id, opciones) {
            const soloVistaPrevia = !!(opciones && opciones.vistaPrevia);
            const tbody = $(ids.tbody);
            if (!tbody) return;
            idDocumento = parseInt(id) || 0;
            cabecera = null;
            desgloseCache = null;   // el asiento pudo regenerarse: el desglose se vuelve a pedir
            pintarNumero();
            cuadreDoc = null;
            editable = false;
            guardable = false;
            nuevoManual = false;
            pintarBotones();

            if (!idDocumento && !soloVistaPrevia) {
                placeholder('<i class="bi bi-info-circle me-1"></i> Guarda el documento para generar el asiento contable.');
                setStatus('');
                return;
            }
            placeholder('<i class="bi bi-hourglass-split me-1"></i> Cargando asiento contable...');
            setStatus('');
            // Las opciones de centro / proyecto deben estar antes de pintar las líneas.
            opcionesDim = await cargarOpcionesDim(urlAsientos());

            // Asiento ya registrado: es el que se edita.
            function pintarRegistrado() {
                // Solo se guarda desde aquí un asiento existente. Los botones existen solo si
                // el usuario puede actualizar asientos contables (la vista no los renderiza
                // sin ese permiso).
                pintarNumero();
                guardable = !!(ids.save && $(ids.save) && cabecera.modificable);
                editable = guardable;
                pintarBotones();

                tbody.innerHTML = '';
                cabecera.detalles.forEach(d => agregarLinea(
                    d.id_cuenta_contable,
                    d.codigo_cuenta || d.cuenta_codigo || '',
                    d.nombre_cuenta || d.cuenta_nombre || '',
                    parseFloat(d.debe || 0),
                    parseFloat(d.haber || 0),
                    d.documento_referencia || d.referencia_detalle || '',
                    { id_centro_costo: d.id_centro_costo, id_proyecto: d.id_proyecto, nombre_centro_costo: d.nombre_centro_costo || d.centro_costo, nombre_proyecto: d.nombre_proyecto || d.proyecto }
                ));
                manual = false;
                recalcular();

                if (cabecera.editado_manual) {
                    setStatus('<i class="bi bi-pencil-fill me-1"></i> Asiento editado a mano: el sistema ya no lo regenera al guardar el documento.', 'text-warning-emphasis');
                } else if (guardable) {
                    setStatus('<i class="bi bi-check-circle-fill me-1"></i> Asiento contable registrado. Puedes corregirlo aquí y guardarlo.', 'text-success');
                } else {
                    setStatus('<i class="bi bi-check-circle-fill me-1"></i> Asiento contable generado y registrado.', 'text-success');
                }
            }

            try {
                // 1. Asiento ya registrado.
                cabecera = soloVistaPrevia ? null : await cargarAsientoReal();
                if (cabecera && cabecera.detalles.length) {
                    pintarRegistrado();
                    return;
                }

                // 1b. Sin asiento: generarlo ahora, solo este documento y solo si el usuario está
                //     mirando la pestaña. Oculta, se deja anotado y se genera al hacer clic en ella.
                if (!soloVistaPrevia && cfg.moduloOrigen) {
                    if (pestanaVisible()) {
                        placeholder('<i class="bi bi-hourglass-split me-1"></i> Generando asiento contable...');
                        if (await generarEnElActo()) {
                            cabecera = await cargarAsientoReal();
                            if (cabecera && cabecera.detalles.length) {
                                pintarRegistrado();
                                return;
                            }
                        }
                        cabecera = null;
                    } else {
                        pendienteGenerar = true;
                    }
                }

                // `soloRegistrado`: el módulo muestra únicamente el asiento ya generado y completo
                // (consignaciones). Sin él no se muestran líneas a medias —importes sin cuenta—,
                // solo el motivo. El `previewUrl` igual se consulta: intenta generarlo en ese
                // momento (si la configuración contable ya está completa) y dice qué falta.
                if (cfg.soloRegistrado && !soloVistaPrevia) {
                    cabecera = null;
                    editable = false;
                    guardable = false;
                    pintarBotones();
                    let json = { ok: true };
                    if (cfg.previewUrl) {
                        json = await (await fetch(`${cfg.previewUrl}?${new URLSearchParams({ id: idDocumento }).toString()}`)).json();
                        if (json.ok && json.es_guardado) {
                            cabecera = await cargarAsientoReal();
                            if (cabecera && cabecera.detalles.length) {
                                pintarRegistrado();
                                return;
                            }
                            cabecera = null;
                        }
                    }
                    // `sin_configuracion`: faltan cuentas contables. No es un error del documento:
                    // el asiento se genera solo cuando la configuración esté completa (AsientoVistaPrevia).
                    placeholder(json.ok || json.sin_configuracion
                        ? '<i class="bi bi-info-circle me-1"></i> ' + (json.aviso || (json.sin_configuracion ? json.error : '') || 'A&uacute;n no se ha generado el asiento contable de este documento.')
                        : '<i class="bi bi-exclamation-triangle-fill me-1"></i> ' + (json.error || 'No se pudo consultar el asiento contable.'),
                        json.ok || json.sin_configuracion ? 'text-muted' : 'text-danger');
                    setStatus('');
                    return;
                }

                // 2. Todavía sin asiento: vista previa de lo que armarán las reglas contables.
                //    Los módulos que no ofrecen vista previa (no todos tienen un endpoint que la
                //    calcule) se quedan con el aviso de "sin asiento".
                cabecera = null;
                guardable = false;
                // `previewEditable`: el módulo persiste el asiento con el documento a partir de
                // estas líneas (enviándolas como `asiento_detalles`), así que la vista previa se
                // deja completar a mano — es la única forma de rellenar una cuenta que la
                // configuración contable no resolvió. Aun así no hay botón Guardar asiento: se
                // guarda con el documento.
                editable = !!(cfg.previewEditable && ids.add && $(ids.add));
                pintarBotones();
                if (!cfg.previewUrl) {
                    placeholder('<i class="bi bi-info-circle me-1"></i> A&uacute;n no se ha generado el asiento contable de este documento.');
                    setStatus('');
                    return;
                }
                // Parámetros extra de la vista previa: algunos módulos la calculan con los
                // valores que hay en el formulario, no solo con el id (ver factura de venta).
                const qs = new URLSearchParams({ id: idDocumento });
                if (typeof cfg.previewParams === 'function') {
                    const extra = cfg.previewParams(soloVistaPrevia) || {};
                    Object.keys(extra).forEach(k => qs.set(k, extra[k]));
                }
                const json = await (await fetch(`${cfg.previewUrl}?${qs.toString()}`)).json();
                const registrarAMano = !!(json.permite_manual && cfg.manualUrl && ids.save && $(ids.save) && !soloVistaPrevia);
                if (json.ok && json.detalles && json.detalles.length && !registrarAMano) {
                    tbody.innerHTML = '';
                    json.detalles.forEach(d => agregarLinea(
                        d.id_cuenta_contable,
                        d.cuenta_codigo || d.codigo_cuenta || '',
                        d.cuenta_nombre || d.nombre_cuenta || '',
                        parseFloat(d.debe || 0),
                        parseFloat(d.haber || 0),
                        d.documento_referencia || d.referencia_detalle || d.referencia || '',
                        { id_centro_costo: d.id_centro_costo, id_proyecto: d.id_proyecto, nombre_centro_costo: d.nombre_centro_costo || d.centro_costo, nombre_proyecto: d.nombre_proyecto || d.proyecto }
                    ));
                    manual = false;
                    recalcular();
                    setStatus(editable
                        ? '<i class="bi bi-info-circle me-1"></i> Vista previa: complete las cuentas que falten; el asiento se registra al guardar el documento.'
                        : '<i class="bi bi-info-circle me-1"></i> Vista previa: este asiento se generar&aacute; al guardar el documento. Una vez generado, se podr&aacute; corregir aqu&iacute;.',
                        'text-muted');
                } else if (registrarAMano) {
                    // El documento no tiene asiento y el módulo dueño deja registrarlo a mano
                    // (cfg.manualUrl), partiendo de lo que el sistema sí pudo calcular; al guardar
                    // lo enlaza al documento. Compras: solo un comprobante electrónico que no
                    // cuadra consigo mismo. Ingresos/Egresos: cualquiera sin asiento, con
                    // `mensaje_manual` (ver AsientoManualDocumentoService).
                    nuevoManual = true;
                    editable = true;
                    guardable = true;
                    pintarBotones();
                    tbody.innerHTML = '';
                    (json.detalles || []).forEach(d => agregarLinea(
                        d.id_cuenta_contable,
                        d.cuenta_codigo || d.codigo_cuenta || '',
                        d.cuenta_nombre || d.nombre_cuenta || '',
                        parseFloat(d.debe || 0),
                        parseFloat(d.haber || 0),
                        d.documento_referencia || d.referencia_detalle || d.referencia || '',
                        { id_centro_costo: d.id_centro_costo, id_proyecto: d.id_proyecto }
                    ));
                    // Lo que el sistema no pudo resolver se propone como UNA línea ya con su monto
                    // y sin cuenta: se ven las cuentas que sí están configuradas y solo queda
                    // elegir la que falta (antes había que agregar esa línea a mano).
                    const dif = parseFloat(json.diferencia || 0);
                    const hayFaltante = Math.abs(dif) >= 0.005;
                    if (hayFaltante) {
                        agregarLinea('', '', '', dif < 0 ? Math.abs(dif) : 0, dif > 0 ? dif : 0, '');
                    }
                    if (!filas().length) placeholder('<i class="bi bi-info-circle me-1"></i> Agregue las l&iacute;neas del asiento.');
                    manual = false;
                    recalcular();
                    const falta = hayFaltante
                        ? ' La &uacute;ltima l&iacute;nea (' + Math.abs(dif).toFixed(2) + ' al ' + (dif < 0 ? 'Debe' : 'Haber') + ') es la que falta: elija su cuenta contable.'
                        : '';
                    const esc = (s) => String(s || '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
                    if (json.mensaje_manual) {
                        setStatus((json.ok ? '<i class="bi bi-info-circle me-1"></i> ' : '<i class="bi bi-exclamation-triangle-fill me-1"></i> El sistema no pudo armar el asiento completo: ' + esc(json.error) + '<br>')
                            + esc(json.mensaje_manual) + falta, json.ok ? 'text-primary-emphasis' : 'text-warning-emphasis');
                    } else {
                        setStatus('<i class="bi bi-exclamation-triangle-fill me-1"></i> El sistema no pudo generar el asiento: ' + (json.error || '')
                            + '<br>El comprobante electr&oacute;nico no se puede corregir, as&iacute; que el asiento se registra a mano.' + falta
                            + ' Al guardarlo queda enlazado al documento y marcado como editado a mano.', 'text-warning-emphasis');
                    }
                } else if (json.sin_configuracion) {
                    // Faltan cuentas contables: texto neutro, no un error. El asiento lo genera la
                    // sincronización contable cuando la configuración esté completa; lo pendiente se
                    // revisa al generar los estados financieros.
                    editable = false;
                    pintarBotones();
                    placeholder('<i class="bi bi-info-circle me-1"></i> ' + json.error, 'text-muted');
                    setStatus('');
                } else if (!json.ok) {
                    placeholder('<i class="bi bi-exclamation-triangle-fill me-1"></i> ' + (json.error || 'No se pudo generar el asiento.'), 'text-danger');
                    setStatus('');
                } else if (json.aviso) {
                    // El documento no lleva asiento (p. ej. un cambio migrado): se explica y no se deja armar uno.
                    editable = false;
                    pintarBotones();
                    placeholder('<i class="bi bi-info-circle me-1"></i> ' + json.aviso);
                    setStatus('');
                } else {
                    placeholder('<i class="bi bi-info-circle me-1"></i> Sin asiento: guarda o actualiza el documento para generarlo.');
                    setStatus('');
                }
            } catch (err) {
                console.error('Error al cargar asiento contable:', err);
                placeholder('<i class="bi bi-exclamation-triangle-fill me-1"></i> Error al cargar el asiento contable.', 'text-danger');
                setStatus('');
            }
        }

        function capturar() {
            const detalles = [];
            filas().forEach(tr => {
                const idCuenta = tr.querySelector('.input-id-cuenta-contable').value;
                if (!idCuenta) return;
                detalles.push({
                    id_cuenta_contable: parseInt(idCuenta),
                    debe: parseFloat(tr.querySelector('.input-debe').value) || 0,
                    haber: parseFloat(tr.querySelector('.input-haber').value) || 0,
                    referencia_detalle: tr.querySelector('.input-referencia').value,
                    documento_referencia: tr.querySelector('.input-referencia').value,
                    id_centro_costo: tr.querySelector('.input-centro-costo').value || null,
                    id_proyecto: tr.querySelector('.input-proyecto').value || null
                });
            });
            return detalles;
        }

        // ── Guardado ──────────────────────────────────────────────────────────────

        function urlAsientos() {
            return cfg.asientosUrl
                || `${(typeof window.BASE_URL !== 'undefined' ? window.BASE_URL : '')}/modulos/asientos-contables`;
        }

        async function guardar() {
            if (!editable || (!cabecera && !nuevoManual)) return;
            if (guardando) return;

            // Toda línea debe tener cuenta: una fila a medias se descartaría en silencio y el
            // asiento quedaría descuadrado sin que se note.
            let incompleta = false;
            filas().forEach(tr => {
                const inp = tr.querySelector('.input-cuenta-nombre');
                const ok = !!tr.querySelector('.input-id-cuenta-contable').value;
                inp.classList.toggle('is-invalid', !ok);
                if (!ok) incompleta = true;
            });
            if (incompleta) {
                Swal.fire('Falta la cuenta contable', 'Seleccione una cuenta válida en todas las líneas del asiento.', 'warning');
                return;
            }

            const detalles = capturar();
            if (!detalles.length) {
                Swal.fire('Asiento vacío', 'Agregue al menos una línea al asiento.', 'warning');
                return;
            }

            const totalDebe = detalles.reduce((s, d) => s + d.debe, 0);
            const totalHaber = detalles.reduce((s, d) => s + d.haber, 0);
            if (Math.abs(totalDebe - totalHaber) >= 0.005) {
                Swal.fire('El asiento no cuadra', `Debe ${totalDebe.toFixed(2)} y Haber ${totalHaber.toFixed(2)} deben ser iguales.`, 'warning');
                return;
            }

            if (nuevoManual) {
                await guardarNuevoManual(detalles);
                return;
            }

            const btn = $(ids.save);
            const htmlOrig = btn ? btn.innerHTML : '';
            if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Guardando...'; }

            const fd = new FormData();
            fd.append('id', cabecera.id);
            fd.append('fecha_asiento', cabecera.fecha_asiento);
            fd.append('tipo_comprobante', cabecera.tipo_comprobante);
            fd.append('numero_comprobante', cabecera.numero_comprobante);
            fd.append('concepto', cabecera.concepto);
            fd.append('estado', cabecera.estado);
            fd.append('observaciones', cabecera.observaciones || '');
            fd.append('modulo_origen', cabecera.modulo_origen);
            fd.append('id_referencia_origen', cabecera.id_referencia_origen);
            fd.append('detalles_json', JSON.stringify(detalles));

            try {
                const url = `${urlAsientos()}/update`;
                let res = await (await fetch(url, { method: 'POST', body: fd })).json();

                // El asiento ya no refleja el importe del documento. No se impide guardarlo —puede
                // haber un ajuste legítimo—, pero se avisa y la confirmación queda en la auditoría.
                if (!res.ok && res.requiere_confirmacion) {
                    const conf = await Swal.fire({
                        icon: 'warning',
                        title: 'El asiento no cuadra con el documento',
                        text: res.mensaje,
                        showCancelButton: true,
                        confirmButtonText: 'Guardar de todos modos',
                        cancelButtonText: 'Revisar el asiento',
                        confirmButtonColor: '#d33',
                        reverseButtons: true,
                    });
                    if (!conf.isConfirmed) return;
                    fd.append('confirmar_descuadre', '1');
                    res = await (await fetch(url, { method: 'POST', body: fd })).json();
                }

                if (!res.ok) {
                    Swal.fire('No se pudo guardar', res.error || 'Error al guardar el asiento.', 'error');
                    return;
                }

                manual = false;
                await Swal.fire({ icon: 'success', title: 'Asiento guardado', text: res.msg || 'Asiento actualizado correctamente.', timer: 1800, showConfirmButton: false });
                if (typeof cfg.onGuardado === 'function') cfg.onGuardado(res);
                await cargar(idDocumento);
            } catch (e) {
                console.error('Guardar asiento:', e);
                Swal.fire('Error de red', 'Verifique su conexión e intente nuevamente.', 'error');
            } finally {
                if (btn) { btn.disabled = false; btn.innerHTML = htmlOrig; }
            }
        }

        /**
         * Primer registro, a mano, del asiento de un documento que el sistema no pudo generar
         * (cfg.manualUrl). El módulo dueño valida las condiciones, lo enlaza al documento y lo
         * deja marcado como editado a mano. Mientras la petición está en curso otro clic no hace
         * nada, y el servidor, bajo candado, devuelve el asiento ya registrado si llega un
         * reintento: un segundo clic no puede crear otro.
         */
        async function guardarNuevoManual(detalles) {
            guardando = true;
            const btn = $(ids.save);
            const htmlOrig = btn ? btn.innerHTML : '';
            if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Guardando...'; }

            const fd = new FormData();
            fd.append('id', idDocumento);
            fd.append('detalles_json', JSON.stringify(detalles));
            try {
                let res = await (await fetch(cfg.manualUrl, { method: 'POST', body: fd })).json();
                if (!res.ok && res.requiere_confirmacion) {
                    const conf = await Swal.fire({
                        icon: 'warning',
                        title: 'El asiento no cuadra con el documento',
                        text: res.mensaje,
                        showCancelButton: true,
                        confirmButtonText: 'Guardar de todos modos',
                        cancelButtonText: 'Revisar el asiento',
                        confirmButtonColor: '#d33',
                        reverseButtons: true,
                    });
                    if (!conf.isConfirmed) return;
                    fd.append('confirmar_descuadre', '1');
                    res = await (await fetch(cfg.manualUrl, { method: 'POST', body: fd })).json();
                }
                if (!res.ok) {
                    Swal.fire('No se pudo guardar', res.error || 'Error al registrar el asiento.', 'error');
                    return;
                }
                manual = false;
                await Swal.fire({ icon: res.ya_existia ? 'info' : 'success', title: 'Asiento registrado', text: res.msg || 'Asiento registrado.', timer: 2200, showConfirmButton: false });
                if (typeof cfg.onGuardado === 'function') cfg.onGuardado(res);
                // Recarga ANTES de soltar el botón: vuelve con el asiento ya registrado (modo
                // edición normal), así que el botón ya no puede crear otro.
                await cargar(idDocumento);
            } catch (e) {
                console.error('Registrar asiento manual:', e);
                Swal.fire('Error de red', 'Verifique su conexión e intente nuevamente. Si el asiento llegó a guardarse, al volver a abrir la pestaña lo verá registrado.', 'error');
            } finally {
                guardando = false;
                if (btn) { btn.disabled = false; btn.innerHTML = htmlOrig; }
            }
        }

        /** Descarta la edición manual y vuelve a armar el asiento con las reglas contables. */
        async function restaurar() {
            if (!cabecera) return;
            const conf = await Swal.fire({
                icon: 'question',
                title: '¿Restaurar el asiento automático?',
                text: 'Se descartan las correcciones hechas a mano y el asiento se vuelve a armar con la configuración contable.',
                showCancelButton: true,
                confirmButtonText: 'Restaurar',
                cancelButtonText: 'Cancelar',
                reverseButtons: true,
            });
            if (!conf.isConfirmed) return;

            const fd = new FormData();
            fd.append('id', cabecera.id);
            try {
                const res = await (await fetch(`${urlAsientos()}/restaurarAutomaticoAjax`, { method: 'POST', body: fd })).json();
                if (!res.ok) {
                    Swal.fire('No se pudo restaurar', res.error || 'Error al restaurar el asiento.', 'error');
                    return;
                }
                await Swal.fire({ icon: 'success', title: 'Listo', text: res.msg, timer: 2200, showConfirmButton: false });
                if (typeof cfg.onGuardado === 'function') cfg.onGuardado(res);
                await cargar(idDocumento);
            } catch (e) {
                console.error('Restaurar asiento:', e);
                Swal.fire('Error de red', 'Verifique su conexión e intente nuevamente.', 'error');
            }
        }

        // Botones del pie de la pestaña (solo existen si la vista los renderizó, es decir, si el
        // usuario tiene permiso de actualizar asientos contables).
        const btnAdd = $(ids.add);
        if (btnAdd) btnAdd.addEventListener('click', () => { agregarLinea(); manual = true; });
        const btnSave = $(ids.save);
        if (btnSave) btnSave.addEventListener('click', guardar);
        const btnRestore = $(ids.restore);
        if (btnRestore) btnRestore.addEventListener('click', restaurar);

        // PDF del asiento registrado (mismo PDF que el módulo Asientos Contables). El botón está
        // en la barra del número, que solo se ve cuando el documento ya tiene asiento.
        const btnPdf = $(ids.pdf);
        if (btnPdf) btnPdf.addEventListener('click', (e) => {
            e.preventDefault();   // es un <a href="#">: ver asiento_tab.php
            if (!cabecera || !cabecera.id) return;
            if (manual && guardable) {
                Swal.fire('Cambios sin guardar', 'Guarde el asiento antes de generar el PDF: el PDF muestra el asiento registrado.', 'info');
                return;
            }
            const url = `${urlAsientos()}/exportarPdfAjax?id=${cabecera.id}`;
            if (typeof window.CMG_pdfDocumento === 'function') window.CMG_pdfDocumento(url);
            else window.location.href = url;
        });

        return {
            cargar,
            capturar,
            recalcular,
            agregarLinea,
            guardar,
            limpiar: () => {
                cabecera = null; cuadreDoc = null; editable = false; guardable = false; nuevoManual = false; pintarBotones();
                placeholder('<i class="bi bi-info-circle me-1"></i> Guarda el documento para generar el asiento contable.');
                setStatus('');
            },
            isManual: () => manual,
            esEditable: () => editable,
            // ¿Lo cargado es un asiento registrado de OTRO origen (p. ej. el histórico
            // 'migracion' enlazado al documento)? Guardar el documento no lo regenera, así que
            // el módulo no debe taparlo con la vista previa mientras se edita el documento.
            esAsientoDeOtroOrigen: () => !!(cabecera && cabecera.id && cfg.moduloOrigen
                && cabecera.modulo_origen && cabecera.modulo_origen !== cfg.moduloOrigen)
        };
    };
})();
