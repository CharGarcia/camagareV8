(function () {
    'use strict';

    const API_PROG = `${window.BASE_URL || ''}/modulos/configuracion-contable`;
    let activeDropdown = null;
    let debounceTimer = null;

    // Acordeones de dimensión visibles por tipo de asiento (se muestran todos los aplicables;
    // la resolución de cuentas elige el más específico configurado, cayendo a General).
    const ACORDEONES_DIM = {
        ventas_factura:        ['accItemCliente', 'accItemProducto', 'accItemCategoria', 'accItemMarca', 'accItemTipoProduccion'],
        recibos_venta:         ['accItemCliente', 'accItemProducto', 'accItemCategoria', 'accItemMarca', 'accItemTipoProduccion'],
        adquisiciones_compras: ['accItemProveedor', 'accItemProducto', 'accItemPalabraClave', 'accItemCategoria', 'accItemMarca'],
        nomina:                ['accItemEmpleado']
    };
    const ACORDEONES_DIM_TODOS = ['accItemCliente', 'accItemProveedor', 'accItemProducto', 'accItemPalabraClave', 'accItemCategoria', 'accItemMarca', 'accItemTipoProduccion', 'accItemEmpleado'];

    // ¿La dimensión actual es la regla por NOMBRE del ítem de compra? (producto + adquisiciones_compras).
    // En ese caso la regla se guarda por texto (tipo_referencia='item_compra', clave = descripción del ítem).
    function ASIENTOPROG_esItemCompra(tipo) {
        const ta = (document.getElementById('tipoAsientoSelector') || {}).value || '';
        return tipo === 'producto' && ta === 'adquisiciones_compras';
    }

    // Módulo del que salen los movimientos de una dimensión: cliente siempre de ventas, proveedor
    // siempre de compras, y las dimensiones de línea (producto/categoría/marca) según el tipo de
    // asiento. Determina de qué documentos se sacan los años y contra qué se filtra el listado.
    function ASIENTOPROG_moduloDeDimension(tipo, tipoAsiento) {
        if (tipo === 'cliente') return 'ventas';
        if (tipo === 'proveedor') return 'compras';
        const ta = tipoAsiento || (document.getElementById('tipoAsientoSelector') || {}).value || '';
        return (ta === 'ventas_factura' || ta === 'recibos_venta') ? 'ventas' : 'compras';
    }

    function ASIENTOPROG_mostrarAcordeonesDim(tipoAsiento) {
        const visibles = ACORDEONES_DIM[tipoAsiento] || [];
        ACORDEONES_DIM_TODOS.forEach(id => {
            const el = document.getElementById(id);
            // Reglas por palabra clave: solo con el SQL de su tabla aplicado.
            const ok = visibles.includes(id) && (id !== 'accItemPalabraClave' || window.ASIENTOPROG_PALABRA_CLAVE);
            if (el) el.style.display = ok ? '' : 'none';
        });
    }

    // Retroceso/Suprimir limpia de golpe cualquier buscador del módulo cuando ya hay un valor
    // seleccionado (input + su hidden + su dropdown de sugerencias). Mientras se escribe una
    // búsqueda (sin selección) el borrado funciona carácter a carácter como siempre.
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Backspace' && e.key !== 'Delete') return;
        const el = e.target;
        if (!el || el.tagName !== 'INPUT' || el.type === 'hidden') return;
        const parent = el.parentElement;
        if (!parent) return;
        const hidden = parent.querySelector('input[type="hidden"]');
        const sug = parent.querySelector('.sugerencias-flotantes');
        if (!hidden || !sug) return; // no es un buscador de este módulo
        if (hidden.value) {
            e.preventDefault();
            el.value = '';
            hidden.value = '';
            sug.style.display = 'none';
            el.classList.remove('is-valid', 'is-invalid', 'border-danger');
        }
    });

    /**
     * Inicializa o actualiza la visualización de acordeones al presionar "Configurar Asientos".
     */
    /**
     * Reconstruye el selector de tipo de asiento sin los tipos cuyos módulos están todos apagados
     * en «Módulos que contabilizan» (lo llama configuracion_contable_interruptores.js tras cada
     * cambio). Si el tipo elegido deja de estar disponible, el selector vuelve a «Elija…».
     */
    window.ASIENTOPROG_aplicarTiposInactivos = function (inactivos) {
        const sel = document.getElementById('tipoAsientoSelector');
        const tipos = window.ASIENTOPROG_TIPOS || null;
        if (!sel || !tipos) return;
        const actual = sel.value;
        const fuera = new Set(inactivos || []);
        const esc = ASIENTOPROG_esc;
        sel.innerHTML = '<option value="" disabled>-- Elija un Tipo de Asiento --</option>'
            + Object.entries(tipos)
                .filter(([valor]) => !fuera.has(valor))
                .map(([valor, etiqueta]) => `<option value="${esc(valor)}">${esc(etiqueta)}</option>`)
                .join('');
        sel.value = (actual && !fuera.has(actual)) ? actual : '';
    };

    /**
     * Aviso por categoría/marca: si el tipo de asiento se contabiliza por categoría (o por marca),
     * todos los productos y servicios deben tenerla asignada. Lista los que no la tienen.
     * Datos: AsientoProgramadoRepository::getProductosSinClasificacion() (null = no se usa esa dimensión).
     */
    // Último aviso pintado: se vuelve a pintar sin el producto al asignarle la categoría/marca.
    let sinClasifData = null;

    window.ASIENTOPROG_renderSinClasificacion = function (data) {
        sinClasifData = data || null;
        const cont = document.getElementById('avisoSinClasificacion');
        if (!cont) return;
        const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        const puede = !!window.ASIENTOPROG_PUEDE_CLASIFICAR;
        const bloques = [['categoria', 'categorías', 'categoría'], ['marca', 'marcas', 'marca']].map(([dim, plural, singular]) => {
            const d = (data || {})[dim];
            if (!d || !d.total) return '';
            const filas = (d.items || []).map(p => {
                const btn = puede && p.id
                    ? ` <button type="button" class="btn btn-link btn-sm p-0 ms-1 align-baseline" style="font-size:inherit"`
                      + ` data-clasif-dim="${dim}" data-clasif-id="${p.id}" data-clasif-nombre="${esc(p.codigo)} - ${esc(p.nombre)}"`
                      + ` title="Asignar ${singular}"><i class="bi bi-pencil-square me-1"></i>Asignar ${singular}</button>`
                    : '';
                return `<li>${esc(p.codigo)} - ${esc(p.nombre)}`
                     + `<span class="text-muted"> · ${p.servicio ? 'Servicio' : 'Bien'}</span>${btn}</li>`;
            }).join('');
            const mas = d.total > (d.items || []).length ? `<li class="text-muted">y ${d.total - d.items.length} más…</li>` : '';
            return `
                <div class="alert alert-warning py-2 px-3 small mb-2">
                    <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle me-1"></i>
                        Está contabilizando por ${plural}: hay ${d.total} producto(s)/servicio(s) sin ${singular} asignada.</div>
                    <div class="mb-1">Asígneles una ${singular} en <b>Productos</b>; mientras no la tengan, sus documentos no usarán
                        las cuentas de la ${singular} (tomarán la cuenta General o, si no la hay, no generarán asiento).</div>
                    <ul class="mb-0 ps-3" style="max-height:180px;overflow:auto">${filas}${mas}</ul>
                </div>`;
        }).join('');
        cont.innerHTML = bloques;
        cont.style.display = bloques ? '' : 'none';
    };

    // ── Asignar categoría / marca a un producto del aviso (modal #modalClasificacionProducto) ──
    // Las opciones se piden una vez por dimensión; el guardado pasa por
    // ProductoClasificacionService (permiso de actualizar en Productos, registros propios, log).
    const clasifOpciones = {};
    let clasifActual = null;
    let clasifGuardando = false;

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-clasif-dim]');
        if (!btn || !btn.closest('#avisoSinClasificacion')) return;
        ASIENTOPROG_abrirClasificacion(btn.dataset.clasifDim, parseInt(btn.dataset.clasifId, 10), btn.dataset.clasifNombre || '');
    });

    window.ASIENTOPROG_abrirClasificacion = async function (dim, idProducto, nombre) {
        const modalEl = document.getElementById('modalClasificacionProducto');
        if (!modalEl || !idProducto) return;
        const singular = dim === 'marca' ? 'marca' : 'categoría';
        const sel = document.getElementById('clasifValor');
        try {
            if (!clasifOpciones[dim]) {
                const res = await fetch(`${API_PROG}/opcionesClasificacionAjax?dimension=${encodeURIComponent(dim)}`,
                    { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(r => r.json());
                if (!res.ok) throw new Error(res.error || `No se pudieron cargar las ${singular === 'marca' ? 'marcas' : 'categorías'}.`);
                clasifOpciones[dim] = res.opciones || [];
            }
        } catch (err) {
            Swal.fire('Error', err.message, 'error');
            return;
        }
        if (!clasifOpciones[dim].length) {
            Swal.fire('Atención', `No hay ${singular === 'marca' ? 'marcas' : 'categorías'} registradas. Créelas primero en Productos.`, 'warning');
            return;
        }
        const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        sel.innerHTML = `<option value="">-- Elija la ${singular} --</option>`
            + clasifOpciones[dim].map(o => `<option value="${o.id}">${esc(o.nombre)}</option>`).join('');
        document.getElementById('clasifTitulo').textContent = `Asignar ${singular}`;
        document.getElementById('clasifEtiqueta').textContent = singular.charAt(0).toUpperCase() + singular.slice(1);
        document.getElementById('clasifProducto').textContent = nombre;
        clasifActual = { dim, idProducto };
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    };

    document.addEventListener('click', async function (e) {
        const btn = e.target.closest('#clasifGuardar');
        if (!btn || !clasifActual) return;
        if (clasifGuardando) return;
        const sel = document.getElementById('clasifValor');
        const idValor = parseInt(sel.value, 10) || 0;
        if (!idValor) {
            sel.classList.add('is-invalid');
            return;
        }
        sel.classList.remove('is-invalid');
        clasifGuardando = true;
        btn.disabled = true;
        const { dim, idProducto } = clasifActual;
        try {
            const body = new URLSearchParams({ id_producto: idProducto, dimension: dim, id_valor: idValor });
            const res = await fetch(`${API_PROG}/cambiarClasificacionProductoAjax`, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
                body
            }).then(r => r.json());
            if (!res.ok) throw new Error(res.error || 'No se pudo guardar.');

            clasifActual = null;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalClasificacionProducto')).hide();
            // Fuera del aviso: ya tiene la categoría/marca.
            const d = sinClasifData && sinClasifData[dim];
            if (d) {
                d.items = (d.items || []).filter(p => p.id !== idProducto);
                d.total = Math.max(0, (d.total || 0) - 1);
                ASIENTOPROG_renderSinClasificacion(sinClasifData);
            }
            if (window.Swal) Swal.fire({ icon: 'success', title: 'Guardado', text: `Se asignó «${res.nombre}».`, timer: 1500, showConfirmButton: false });
        } catch (err) {
            Swal.fire('Error', err.message, 'error');
        } finally {
            clasifGuardando = false;
            btn.disabled = false;
        }
    });

    // Ayuda «Cómo funciona» del tipo de asiento elegido (paneles de AyudaConfiguracionContable);
    // si el tipo no tiene una propia, la general.
    function ASIENTOPROG_mostrarAyuda(tipoAsiento) {
        const paneles = document.querySelectorAll('.cc-ayuda-tipo');
        const propia = Array.from(paneles).some(p => p.dataset.tipo === tipoAsiento);
        paneles.forEach(p => {
            p.style.display = (p.dataset.tipo === (propia ? tipoAsiento : '_general')) ? '' : 'none';
        });
    }

    // ── Nómina: un solo asiento por rol o uno por empleado (asientos_preferencia_empresa) ──
    let metodoNominaActual = 'general';
    let metodoNominaGuardando = false;

    function ASIENTOPROG_marcarMetodoNomina(metodo) {
        const radio = document.getElementById(metodo === 'por_empleado' ? 'metodoNominaPorEmpleado' : 'metodoNominaGeneral');
        if (radio) radio.checked = true;
    }

    async function ASIENTOPROG_cargarMetodoNomina(tipoAsiento) {
        const cont = document.getElementById('metodoAsientoNomina');
        if (!cont) return;
        if (tipoAsiento !== 'nomina') {
            cont.style.display = 'none';
            return;
        }
        cont.style.display = '';
        try {
            const res = await fetch(`${API_PROG}/getMetodoPreferenciaAjax?tipo_asiento=nomina`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            }).then(r => r.json());
            if (res.ok) metodoNominaActual = res.metodo === 'por_empleado' ? 'por_empleado' : 'general';
        } catch (e) { /* sin respuesta: queda el valor por defecto */ }
        ASIENTOPROG_marcarMetodoNomina(metodoNominaActual);
    }

    document.addEventListener('change', async function (ev) {
        const radio = ev.target;
        if (!radio || radio.name !== 'metodo_asiento_nomina') return;
        const metodo = radio.value;
        if (metodoNominaGuardando || metodo === metodoNominaActual) return;
        metodoNominaGuardando = true;
        const radios = document.querySelectorAll('input[name="metodo_asiento_nomina"]');
        radios.forEach(r => { r.disabled = true; });
        try {
            const body = new URLSearchParams({ tipo_asiento: 'nomina', metodo });
            const res = await fetch(`${API_PROG}/guardarMetodoPreferenciaAjax`, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
                body
            }).then(r => r.json());
            if (!res.ok) throw new Error(res.error || 'No se pudo guardar.');
            metodoNominaActual = metodo;
            const texto = metodo === 'por_empleado'
                ? 'Desde ahora, cada empleado que usa la configuración General tendrá su propio asiento del rol.'
                : 'Desde ahora, los empleados que usan la configuración General irán juntos en un solo asiento del rol.';
            if (window.Swal) Swal.fire({ icon: 'success', title: 'Guardado', text: texto, timer: 2200, showConfirmButton: false });
        } catch (err) {
            ASIENTOPROG_marcarMetodoNomina(metodoNominaActual);
            if (window.Swal) Swal.fire('Error', err.message, 'error');
        } finally {
            radios.forEach(r => { r.disabled = false; });
            metodoNominaGuardando = false;
        }
    });

    window.ASIENTOPROG_configurar = async function () {
        const selector = document.getElementById('tipoAsientoSelector');
        const tipoAsiento = selector.value;

        if (!tipoAsiento) {
            if (window.Swal) Swal.fire('Atención', 'Por favor, elija un tipo de asiento del selector.', 'warning');
            else alert('Por favor, elija un tipo de asiento del selector.');
            return;
        }

        const btn = document.getElementById('btnConfigurarAsientos');
        const origText = btn.innerHTML;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Cargando...';
        btn.disabled = true;

        try {
            const resp = await fetch(`${API_PROG}/cargarConfiguracionAjax?tipo_asiento=${tipoAsiento}`);
            const res = await resp.json();

            if (res.ok) {
                const btnCopiaRecibo = document.getElementById('btnCopiarFacturaARecibo');
                if (btnCopiaRecibo) btnCopiaRecibo.style.display = tipoAsiento === 'recibos_venta' ? '' : 'none';
                ASIENTOPROG_mostrarAyuda(tipoAsiento);
                ASIENTOPROG_cargarMetodoNomina(tipoAsiento);
                ASIENTOPROG_renderSinClasificacion(res.sin_clasificacion);
                // Modos especiales con dos acordeones (referencias de otros módulos)
                if (res.modo === 'ingresos_egresos') {
                    ASIENTOPROG_renderModoIngresoEgreso(res, selector);
                    return;
                }
                if (res.modo === 'cobros_pagos') {
                    ASIENTOPROG_renderModoCobroPago(res, selector);
                    return;
                }

                // Resto de tipos: acordeón general estándar (asegurar visibilidad)
                const accGeneral = document.getElementById('acordeonConfiguracion');
                if (accGeneral) accGeneral.style.display = '';
                ['acordeonIngresoEgreso', 'acordeonCobroPago'].forEach(id => {
                    const el = document.getElementById(id);
                    if (el) el.style.display = 'none';
                });

                window.CONCEPTOS_CONFIGURADOS = res.data || [];
                const tbody = document.getElementById('tbodyConfiguracionGeneral');
                tbody.innerHTML = '';

                // Layout: ventas/compras y demás conceptos de naturaleza fija → dos columnas (Debe | Haber).
                // Las retenciones (venta y compra) conservan la tabla clásica (doble cuenta por fila).
                const esRetenciones = (tipoAsiento === 'retenciones_venta' || tipoAsiento === 'retenciones_compra');
                const usaDosColumnas = !esRetenciones;
                const dosColCont = document.getElementById('dosColumnasGeneral');
                const tablaWrap  = document.getElementById('tablaGeneralWrap');
                const colDebe    = document.getElementById('colDebeGeneral');
                const colHaber   = document.getElementById('colHaberGeneral');
                if (dosColCont) dosColCont.style.display = usaDosColumnas ? '' : 'none';
                if (tablaWrap)  tablaWrap.style.display  = usaDosColumnas ? 'none' : '';
                if (usaDosColumnas) {
                    if (colDebe)  colDebe.innerHTML  = '';
                    if (colHaber) colHaber.innerHTML = '';
                }

                // Actualizar dinámicamente la cabecera thead de la tabla general
                const thead = document.getElementById('theadConfiguracionGeneral');
                if (thead) {
                    if (esRetenciones) {
                        thead.innerHTML = `
                            <tr>
                                <th class="ps-4 py-2" style="width: 20%">Concepto</th>
                                <th class="py-2" style="width: 20%">Detalle</th>
                                <th class="py-2" style="width: 10%">Tipo Cuenta</th>
                                <th class="py-2" style="width: 20%">Cuenta Contable Debe</th>
                                <th class="py-2" style="width: 20%">Cuenta Contable Haber</th>
                                <th class="text-center py-2" style="width: 10%">Acción</th>
                            </tr>
                        `;
                    } else {
                        thead.innerHTML = `
                            <tr>
                                <th class="ps-4 py-2" style="width: 20%">Concepto</th>
                                <th class="py-2" style="width: 25%">Detalle</th>
                                <th class="py-2" style="width: 15%">Tipo Cuenta</th>
                                <th class="text-center py-2" style="width: 10%">Naturaleza</th>
                                <th class="py-2" style="width: 20%">Cuenta Contable</th>
                                <th class="text-center py-2" style="width: 10%">Acción</th>
                            </tr>
                        `;
                    }
                }

                if (res.data.length === 0) {
                    if (usaDosColumnas) {
                        const vacio = '<div class="text-center py-4 text-muted small"><i class="bi bi-info-circle me-1"></i> Sin conceptos.</div>';
                        if (colDebe)  colDebe.innerHTML  = vacio;
                        if (colHaber) colHaber.innerHTML = '';
                    } else {
                        tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted"><i class="bi bi-info-circle me-1"></i> No hay reglas predefinidas para este tipo de asiento.</td></tr>';
                    }
                } else {
                    res.data.forEach(item => {
                        const tr = document.createElement('tr');
                        
                        if (esRetenciones && item.sin_catalogo) {
                            // Código usado en documentos pero ausente del catálogo SRI: no se puede configurar.
                            // Se listan las retenciones que lo usan, con enlace al listado filtrado por número.
                            const escD = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
                            const esVentaSc = (tipoAsiento === 'retenciones_venta');
                            const rutaSc = `${window.BASE_URL || ''}/modulos/${esVentaSc ? 'retenciones_ventas' : 'retenciones_compras'}`;
                            const docs = item.documentos || { total: 0, items: [] };
                            const docsHtml = (docs.items || []).map(d => {
                                // Ventas: 'numero' busca en estab-punto-secuencial; compras: solo en el secuencial.
                                const filtro = esVentaSc ? d.numero : d.numero.split('-').pop();
                                const href = `${rutaSc}?b=${encodeURIComponent(`numero:"${filtro}"`)}`;
                                return `<li>
                                    <a href="${href}" target="_blank" class="text-decoration-none fw-semibold">${escD(d.numero)}</a>
                                    <span class="text-muted">· ${escD(d.fecha)}${d.tercero ? ` · ${escD(d.tercero)}` : ''}</span>
                                    ${d.pruebas ? '<span class="badge bg-secondary bg-opacity-10 text-secondary border ms-1">Pruebas</span>' : ''}
                                </li>`;
                            }).join('');
                            const resto = docs.total - (docs.items || []).length;
                            const docsBloque = docs.total > 0
                                ? `<div class="mt-1 text-dark">
                                       <span class="fw-semibold">${docs.total === 1 ? 'Documento afectado' : `Documentos afectados (${docs.total})`}:</span>
                                       <ul class="mb-0 ps-3" style="max-height: 160px; overflow-y: auto;">${docsHtml}</ul>
                                       ${resto > 0 ? `<div class="text-muted">… y ${resto} más.</div>` : ''}
                                   </div>`
                                : '';
                            tr.innerHTML = `
                                <td class="ps-4 fw-bold text-dark">${escD(item.concepto)}</td>
                                <td colspan="5" class="small text-danger">
                                    <i class="bi bi-exclamation-triangle me-1"></i>${escD(item.detalle)}: sus retenciones no generan línea contable hasta corregir el código en el documento o agregarlo al catálogo.
                                    ${docsBloque}
                                </td>
                            `;
                            tbody.appendChild(tr);
                        } else if (esRetenciones) {
                            // Compra: retención = pasivo (Debe: Cuentas por Pagar · Haber: Retención por pagar).
                            // Venta: retención = activo (Debe: Retención · Haber: Cuentas por Cobrar).
                            const esCompraRet = (tipoAsiento === 'retenciones_compra');
                            const retPrefix = esCompraRet ? 'retenciones_compra' : 'retenciones_venta';
                            const retTipoCuenta = esCompraRet ? 'pasivo' : 'activo';
                            const retBadge = esCompraRet
                                ? '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 py-1 px-2 m-1 small">Pasivo</span>'
                                : '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 py-1 px-2 m-1 small">Activo</span>';

                            const rvdSuffix = `rvd_${item.id_referencia}`;
                            const inputDebeId = `cuenta_search_${rvdSuffix}`;
                            const hiddenDebeId = `cuenta_hidden_${rvdSuffix}`;
                            const sugDebeId = `sug_${rvdSuffix}`;

                            const rvhSuffix = `rvh_${item.id_referencia}`;
                            const inputHaberId = `cuenta_search_${rvhSuffix}`;
                            const hiddenHaberId = `cuenta_hidden_${rvhSuffix}`;
                            const sugHaberId = `sug_${rvhSuffix}`;

                            const cuentaDebeVal = item.id_cuenta ? `${item.cuenta_codigo} - ${item.cuenta_nombre}` : '';
                            const idCuentaDebeVal = item.id_cuenta || '';

                            const cuentaHaberVal = item.haber_id_cuenta ? `${item.haber_cuenta_codigo} - ${item.haber_cuenta_nombre}` : '';
                            const idCuentaHaberVal = item.haber_id_cuenta || '';

                            const borderClassDebe = idCuentaDebeVal ? '' : 'is-invalid border-danger';
                            const borderClassHaber = idCuentaHaberVal ? '' : 'is-invalid border-danger';

                            tr.innerHTML = `
                                <td class="ps-4 fw-bold text-dark">${item.concepto}</td>
                                <td class="small text-muted">${item.detalle || 'Sin descripción.'}</td>
                                <td>${retBadge}</td>
                                <td class="autocomplete-celda">
                                    <input type="text" class="form-control form-control-sm ${borderClassDebe}" id="${inputDebeId}" placeholder="Cuenta Debe..." value="${cuentaDebeVal}" autocomplete="off">
                                    <input type="hidden" id="${hiddenDebeId}" value="${idCuentaDebeVal}">
                                    <div class="list-group sugerencias-flotantes" id="${sugDebeId}" style="display: none;"></div>
                                </td>
                                <td class="autocomplete-celda">
                                    <input type="text" class="form-control form-control-sm ${borderClassHaber}" id="${inputHaberId}" placeholder="Cuenta Haber..." value="${cuentaHaberVal}" autocomplete="off">
                                    <input type="hidden" id="${hiddenHaberId}" value="${idCuentaHaberVal}">
                                    <div class="list-group sugerencias-flotantes" id="${sugHaberId}" style="display: none;"></div>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-link text-danger p-0 border-0" onclick="ASIENTOPROG_eliminarAlVuelo(0, '${inputDebeId}', '${hiddenDebeId}', '${retPrefix}_debe', ${item.id_referencia}); ASIENTOPROG_eliminarAlVuelo(0, '${inputHaberId}', '${hiddenHaberId}', '${retPrefix}_haber', ${item.id_referencia})" title="Limpiar Cuentas">
                                        <i class="bi bi-trash fs-5"></i>
                                    </button>
                                </td>
                            `;
                            tbody.appendChild(tr);
                            ASIENTOPROG_vincularAutocomplete(0, inputDebeId, hiddenDebeId, sugDebeId, retTipoCuenta, `${retPrefix}_debe`, item.id_referencia);
                            ASIENTOPROG_vincularAutocomplete(0, inputHaberId, hiddenHaberId, sugHaberId, retTipoCuenta, `${retPrefix}_haber`, item.id_referencia);
                        } else {
                            const safeSuffix = ASIENTOPROG_esConceptoIva(item) ? `iva_${item.id_referencia}` : `at_${item.id_asiento_tipo}`;
                            const inputId = `cuenta_search_${safeSuffix}`;
                            const hiddenId = `cuenta_hidden_${safeSuffix}`;
                            const sugId = `sug_${safeSuffix}`;

                            const cuentaVal = item.id_cuenta ? `${item.cuenta_codigo} - ${item.cuenta_nombre}` : '';
                            const idCuentaVal = item.id_cuenta || '';
                            // Concepto opcional (p. ej. préstamos de nómina): vacío no es un error, su valor
                            // se contabiliza en el concepto de respaldo — no se pinta en rojo.
                            const borderClass = (idCuentaVal || item.respaldo_concepto) ? '' : 'is-invalid border-danger';
                            const placeholderCuenta = item.respaldo_concepto ? `Opcional: vacía usa ${item.respaldo_concepto}` : 'Buscar cuenta...';

                            // Cada concepto se ubica en su columna natural (Debe o Haber).
                            const esDebe = (item.debe_haber || 'debe').toLowerCase() === 'debe';
                            const cont = esDebe ? colDebe : colHaber;
                            if (!cont) return;

                            const card = document.createElement('div');
                            card.className = 'px-3 py-2 border-top';
                            card.innerHTML = `
                                <div class="d-flex justify-content-between align-items-start mb-1">
                                    <div class="pe-2">
                                        <div class="fw-bold text-dark small">${item.concepto}</div>
                                        ${item.detalle ? `<div class="text-muted" style="font-size:0.72rem;">${item.detalle}</div>` : ''}
                                    </div>
                                    <button type="button" class="btn btn-link text-danger p-0 border-0" onclick="ASIENTOPROG_eliminarAlVuelo(${item.id_asiento_tipo || 0}, '${inputId}', '${hiddenId}', '${item.tipo_referencia || ''}', ${item.id_referencia || 0})" title="Limpiar cuenta">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                                <div class="autocomplete-celda position-relative">
                                    <input type="text" class="form-control form-control-sm ${borderClass}" id="${inputId}" placeholder="${placeholderCuenta}" value="${cuentaVal}" autocomplete="off">
                                    <input type="hidden" id="${hiddenId}" value="${idCuentaVal}">
                                    <div class="list-group sugerencias-flotantes" id="${sugId}" style="display: none;"></div>
                                </div>
                            `;
                            cont.appendChild(card);

                            // Configurar autocompletado en caliente para este input filtrando por tipo de cuenta
                            ASIENTOPROG_vincularAutocomplete(item.id_asiento_tipo, inputId, hiddenId, sugId, item.tipo_cuenta || '', item.tipo_referencia || '', item.id_referencia || 0);
                        }
                    });
                }

                // Acordeones de dimensión visibles según el tipo de asiento
                ASIENTOPROG_mostrarAcordeonesDim(tipoAsiento);

                // Actualizar título y mostrar panel de acordeones
                const selectedText = selector.options[selector.selectedIndex].text;
                document.getElementById('conceptoSeleccionadoTitulo').innerHTML = `<i class="bi bi-gear-fill text-primary me-1"></i> Configuración para: <span class="text-primary fw-bold">${selectedText}</span>`;
                document.getElementById('seccionAcordeones').style.display = 'block';

                // Cerrar acordeones colapsados por defecto (excepto el general)
                ['Clientes', 'Proveedores', 'Productos', 'Categorias', 'Marcas', 'Ivas'].forEach(dim => {
                    const el = document.getElementById(`collapse${dim}`);
                    if (el && el.classList.contains('show')) {
                        const bsCollapse = bootstrap.Collapse.getInstance(el);
                        if (bsCollapse) bsCollapse.hide();
                    }
                });

                // Scroll suave hacia los acordeones
                document.getElementById('seccionAcordeones').scrollIntoView({ behavior: 'smooth' });

            } else {
                if (window.Swal) Swal.fire('Error', res.error || 'No se pudo cargar la configuración.', 'error');
                else alert(res.error || 'No se pudo cargar la configuración.');
            }
        } catch (e) {
            console.error(e);
            if (window.Swal) Swal.fire('Error', 'Error de red al intentar consultar.', 'error');
        } finally {
            btn.innerHTML = origText;
            btn.disabled = false;
        }
    };

    /**
     * Vincula el comportamiento de autocompletado reactivo en caliente a cada input de la tabla.
     */
    function ASIENTOPROG_vincularAutocomplete(idAsientoTipo, inputId, hiddenId, sugId, tipoCuenta, tipoReferencia = '', idReferencia = 0) {
        const input = document.getElementById(inputId);
        const hidden = document.getElementById(hiddenId);
        const sug = document.getElementById(sugId);

        if (!input) return;

        input.addEventListener('input', function () {
            const q = input.value.trim();
            
            // Si el usuario vacía el campo por completo, limpiamos al vuelo
            if (q === '') {
                hidden.value = '';
                sug.style.display = 'none';
                ASIENTOPROG_eliminarAlVuelo(idAsientoTipo, inputId, hiddenId, tipoReferencia, idReferencia);
                return;
            }

            if (q.length < 2) {
                sug.style.display = 'none';
                return;
            }

            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(async () => {
                try {
                    const r = await fetch(`${window.BASE_URL}/modulos/plan-cuentas/searchAjaxCuentas?q=${encodeURIComponent(q)}&tipo=${encodeURIComponent(tipoCuenta)}`);
                    const res = await r.json();

                    if (res.ok && res.data && res.data.length > 0) {
                        sug.innerHTML = '';
                        res.data.forEach(item => {
                            const btn = document.createElement('button');
                            btn.type = 'button';
                            btn.className = 'list-group-item list-group-item-action py-1 px-2 border-0 small';
                            ASIENTOPROG_pintarCuentaSugerida(btn, item);
                            btn.addEventListener('click', () => {
                                input.value = `${item.codigo} - ${item.nombre}`;
                                hidden.value = item.id;
                                sug.style.display = 'none';
                                ASIENTOPROG_guardarAlVuelo(idAsientoTipo, item.id, input, tipoReferencia, idReferencia);
                            });
                            sug.appendChild(btn);
                        });
                        sug.style.display = 'block';
                        activeDropdown = sug;
                    } else {
                        sug.style.display = 'none';
                    }
                } catch (e) {
                    console.error(e);
                }
            }, 300);
        });
    }

    /**
     * Registra o actualiza al vuelo una regla general de cuenta contable.
     */
    window.ASIENTOPROG_guardarAlVuelo = async function (idAsientoTipo, idCuenta, inputElement, tipoReferencia = '', idReferencia = 0) {
        // Tipos que se guardan sin id_asiento_tipo base (IVA por tarifa y retenciones venta/compra).
        const sinAsientoBase = [
            'iva_ventas_factura', 'iva_compras_factura', 'iva_recibos_venta',
            'retenciones_venta', 'retenciones_venta_debe', 'retenciones_venta_haber',
            'retenciones_compra', 'retenciones_compra_debe', 'retenciones_compra_haber'
        ];
        if ((!idAsientoTipo && !sinAsientoBase.includes(tipoReferencia)) || !idCuenta) return;

        // Añadir indicador visual de carga corta
        inputElement.classList.add('is-valid');
        const origBg = inputElement.style.backgroundColor;
        inputElement.style.backgroundColor = 'rgba(25, 135, 84, 0.08)';

        const fd = new FormData();
        fd.append('id_asiento_tipo', idAsientoTipo.toString());
        fd.append('id_cuenta', idCuenta.toString());
        if (tipoReferencia) fd.append('tipo_referencia', tipoReferencia);
        if (idReferencia) fd.append('id_referencia', idReferencia.toString());

        try {
            const resp = await fetch(`${API_PROG}/guardarReglaGeneralAjax`, {
                method: 'POST',
                body: fd
            });
            const res = await resp.json();

            if (res.ok) {
                inputElement.classList.remove('is-invalid', 'border-danger');
                // Alerta tipo Toast pequeña o destello visual
                if (window.Swal) {
                    const Toast = Swal.mixin({
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 2000,
                        timerProgressBar: true
                    });
                    Toast.fire({
                        icon: 'success',
                        title: res.msg
                    });
                }
            } else {
                inputElement.classList.remove('is-valid');
                inputElement.classList.add('is-invalid', 'border-danger');
                if (window.Swal) Swal.fire('Error', res.error || 'Error al guardar', 'error');
            }
        } catch (e) {
            console.error(e);
            inputElement.classList.remove('is-valid');
            inputElement.classList.add('is-invalid', 'border-danger');
        } finally {
            setTimeout(() => {
                inputElement.classList.remove('is-valid');
                // Si ya no es inválido (porque se guardó), no le volvemos a poner el is-invalid
                if (inputElement.value !== '') {
                    inputElement.classList.remove('is-invalid', 'border-danger');
                }
                inputElement.style.backgroundColor = origBg;
            }, 2000);
        }
    };

    /**
     * Elimina al vuelo de forma dinámica una regla general de cuenta.
     */
    window.ASIENTOPROG_eliminarAlVuelo = async function (idAsientoTipo, inputId, hiddenId, tipoReferencia = '', idReferencia = 0) {
        const sinAsientoBase = [
            'iva_ventas_factura', 'iva_compras_factura', 'iva_recibos_venta',
            'retenciones_venta', 'retenciones_venta_debe', 'retenciones_venta_haber',
            'retenciones_compra', 'retenciones_compra_debe', 'retenciones_compra_haber'
        ];
        if (!idAsientoTipo && !sinAsientoBase.includes(tipoReferencia)) return;

        const input = document.getElementById(inputId);
        const hidden = document.getElementById(hiddenId);

        if (hidden && hidden.value === '') {
            // No hay nada asignado, omitimos
            return;
        }

        const fd = new FormData();
        fd.append('id_asiento_tipo', idAsientoTipo.toString());
        if (tipoReferencia) fd.append('tipo_referencia', tipoReferencia);
        if (idReferencia) fd.append('id_referencia', idReferencia.toString());

        try {
            const resp = await fetch(`${API_PROG}/eliminarReglaGeneralAjax`, {
                method: 'POST',
                body: fd
            });
            const res = await resp.json();

            if (res.ok) {
                if (input) {
                    input.value = '';
                    input.classList.add('is-invalid', 'border-danger');
                }
                if (hidden) hidden.value = '';

                if (window.Swal) {
                    const Toast = Swal.mixin({
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 2000,
                        timerProgressBar: true
                    });
                    Toast.fire({
                        icon: 'info',
                        title: 'Cuenta desvinculada correctamente.'
                    });
                }
            } else {
                if (window.Swal) Swal.fire('Error', res.error || 'Error al desvincular', 'error');
            }
        } catch (e) {
            console.error(e);
        }
    };

    /* ============================================================
       MODOS ESPECIALES (referencias de otros módulos)
       Render genérico de dos acordeones con asignación de cuenta al vuelo.
       Usado por: Ingresos y Egresos (Opciones) y Cobros y Pagos (Formas).
       ============================================================ */

    /**
     * Escapa texto para insertarlo de forma segura en HTML.
     */
    function ASIENTOPROG_esc(str) {
        return String(str == null ? '' : str).replace(/[&<>"']/g, s => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[s]));
    }

    /**
     * Toast breve de SweetAlert (si está disponible).
     */
    function ASIENTOPROG_toast(icon, title) {
        if (!window.Swal) return;
        Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 2000, timerProgressBar: true })
            .fire({ icon, title });
    }

    // Tipos de cuenta para los badges informativos (quemados)
    const ASIENTOPROG_TIPOS_TODOS = [
        ['Activo', 'success'], ['Pasivo', 'danger'], ['Patrimonio', 'dark'],
        ['Ingresos', 'primary'], ['Costos', 'info'], ['Gastos', 'warning']
    ];

    /**
     * Construye los badges informativos de tipo de cuenta.
     */
    function ASIENTOPROG_badgesTipoCuenta(tipos) {
        return tipos.map(([label, color]) =>
            `<span class="badge bg-${color} bg-opacity-10 text-${color} border border-${color} border-opacity-25 py-1 px-1 me-1 mb-1 small">${label}</span>`
        ).join('');
    }

    // Mapa de valor de checkbox -> [label, color] para armar badges a partir de un CSV guardado
    const ASIENTOPROG_TIPO_MAP = {
        activo: ['Activo', 'success'], pasivo: ['Pasivo', 'danger'], patrimonio: ['Patrimonio', 'dark'],
        ingreso: ['Ingresos', 'primary'], costo: ['Costos', 'info'], gasto: ['Gastos', 'warning']
    };

    /**
     * Texto de una cuenta en las sugerencias del buscador: «código - nombre» y, si la cuenta
     * tiene centro de costo o proyecto vigente hoy (Plan de Cuentas → periodos), su nombre
     * al lado. Con textContent: los nombres no se interpretan como HTML.
     */
    function ASIENTOPROG_pintarCuentaSugerida(btn, c) {
        btn.textContent = `${c.codigo} - ${c.nombre}`;
        [['centro_costo_nombre', 'bi-diagram-3', 'primary', 'Centro de costo'],
         ['proyecto_nombre', 'bi-kanban', 'success', 'Proyecto']].forEach(([campo, icono, color, titulo]) => {
            if (!c[campo]) return;
            const b = document.createElement('span');
            b.className = `badge bg-${color} bg-opacity-10 text-${color} border border-${color} border-opacity-25 fw-normal ms-1`;
            b.title = titulo;
            const i = document.createElement('i');
            i.className = `bi ${icono} me-1`;
            b.appendChild(i);
            b.appendChild(document.createTextNode(c[campo]));
            btn.appendChild(b);
        });
    }

    /**
     * Badges de tipo de cuenta a partir del CSV configurado en la opción/forma (item.tipo_cuenta_contable).
     * Vacío o sin coincidencias = sin restricción, se muestran los 6 tipos como referencia (igual que antes).
     */
    function ASIENTOPROG_badgesPorTipoCuenta(csv) {
        const partes = (csv || '').split(',').map(p => p.trim().toLowerCase()).filter(Boolean);
        if (!partes.length) return ASIENTOPROG_badgesTipoCuenta(ASIENTOPROG_TIPOS_TODOS);
        const tipos = partes.map(p => ASIENTOPROG_TIPO_MAP[p]).filter(Boolean);
        return ASIENTOPROG_badgesTipoCuenta(tipos.length ? tipos : ASIENTOPROG_TIPOS_TODOS);
    }

    /**
     * Badge de naturaleza contable ('debe' | 'haber').
     */
    function ASIENTOPROG_naturalezaBadge(naturaleza) {
        return naturaleza === 'haber'
            ? '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 py-1 px-2 fw-bold small">HABER</span>'
            : '<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 py-1 px-2 fw-bold small">DEBE</span>';
    }

    /**
     * Prepara la vista para un modo especial: oculta el acordeón general y los demás
     * contenedores especiales, muestra el solicitado, fija título y despliega el panel.
     */
    function ASIENTOPROG_prepararModoEspecial(idContenedor, selector) {
        window.CONCEPTOS_CONFIGURADOS = [];

        const accGeneral = document.getElementById('acordeonConfiguracion');
        if (accGeneral) accGeneral.style.display = 'none';

        ['acordeonIngresoEgreso', 'acordeonCobroPago'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.style.display = (id === idContenedor) ? 'block' : 'none';
        });

        const selectedText = selector.options[selector.selectedIndex].text;
        document.getElementById('conceptoSeleccionadoTitulo').innerHTML =
            `<i class="bi bi-gear-fill text-primary me-1"></i> Configuración para: <span class="text-primary fw-bold">${selectedText}</span>`;

        const seccion = document.getElementById('seccionAcordeones');
        seccion.style.display = 'block';
        seccion.scrollIntoView({ behavior: 'smooth' });
    }

    /**
     * Modo Ingresos y Egresos (desde Opciones de Ingreso/Egreso).
     */
    function ASIENTOPROG_renderModoIngresoEgreso(res, selector) {
        ASIENTOPROG_prepararModoEspecial('acordeonIngresoEgreso', selector);

        // El tipo de cuenta esperado (badges + filtro del buscador) se calcula por cada opción
        // individual dentro de ASIENTOPROG_renderReferencias, a partir de item.tipo_cuenta_contable
        // (configurado en el modal de Opciones de Ingresos y Egresos) — no hay un tipo fijo por sección.
        const base = {
            idKey: 'id_opcion', refParam: 'id_opcion', selectorParam: 'naturaleza',
            detalle: 'Configurado en Opciones de Ingresos y Egresos',
            endpointGuardar: 'guardarReglaOpcionAjax', endpointEliminar: 'eliminarReglaOpcionAjax'
        };

        ASIENTOPROG_renderReferencias(res.ingresos || [], 'tbodyOpcIngresos', Object.assign({}, base, {
            prefijo: 'opc_ingreso', selectorValor: 'ingreso',
            naturalezaBadge: ASIENTOPROG_naturalezaBadge('haber'),
            vacioMsg: 'No hay opciones de ingreso activas. Créelas en el módulo "Opciones de Ingresos y Egresos".'
        }));
        ASIENTOPROG_renderReferencias(res.egresos || [], 'tbodyOpcEgresos', Object.assign({}, base, {
            prefijo: 'opc_egreso', selectorValor: 'egreso',
            naturalezaBadge: ASIENTOPROG_naturalezaBadge('debe'),
            vacioMsg: 'No hay opciones de egreso activas. Créelas en el módulo "Opciones de Ingresos y Egresos".'
        }));
    }

    /**
     * Modo Cobros y Pagos (desde Formas de Cobros/Pagos).
     */
    function ASIENTOPROG_renderModoCobroPago(res, selector) {
        ASIENTOPROG_prepararModoEspecial('acordeonCobroPago', selector);

        // Igual que en Ingresos/Egresos: el tipo esperado se calcula por cada forma individual
        // en ASIENTOPROG_renderReferencias, a partir de item.tipo_cuenta_contable.
        const base = {
            idKey: 'id_forma', refParam: 'id_forma', selectorParam: 'flujo',
            detalle: 'Configurado en Formas de Cobros y Pagos',
            endpointGuardar: 'guardarReglaFormaAjax', endpointEliminar: 'eliminarReglaFormaAjax'
        };

        ASIENTOPROG_renderReferencias(res.cobros || [], 'tbodyFormaCobros', Object.assign({}, base, {
            prefijo: 'forma_cobro', selectorValor: 'cobro',
            naturalezaBadge: ASIENTOPROG_naturalezaBadge('debe'),
            vacioMsg: 'No hay formas de cobro activas. Créelas en el módulo "Formas de Cobros y Pagos".'
        }));
        ASIENTOPROG_renderReferencias(res.pagos || [], 'tbodyFormaPagos', Object.assign({}, base, {
            prefijo: 'forma_pago', selectorValor: 'pago',
            naturalezaBadge: ASIENTOPROG_naturalezaBadge('haber'),
            vacioMsg: 'No hay formas de pago activas. Créelas en el módulo "Formas de Cobros y Pagos".'
        }));
        ASIENTOPROG_renderChequesPosfechados(res.cheques || []);
    }

    /**
     * Cuentas puente de cheques posfechados (conceptos generales de 'cobros_pagos'). Se guardan
     * como cualquier regla General (guardarReglaGeneralAjax). «Aplica desde» = día en que se
     * asignó la cuenta: solo los ingresos/egresos desde esa fecha usan la cuenta puente.
     */
    function ASIENTOPROG_renderChequesPosfechados(lista) {
        const tbody = document.getElementById('tbodyChequesPosfechados');
        if (!tbody) return;
        tbody.innerHTML = '';
        if (!lista.length) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted"><i class="bi bi-info-circle me-1"></i> Falta ejecutar la migración de cheques posfechados en la base de datos.</td></tr>';
            return;
        }
        const fmt = (f) => { const p = String(f || '').slice(0, 10).split('-'); return p.length === 3 ? `${p[2]}-${p[1]}-${p[0]}` : ''; };
        lista.forEach(item => {
            const suffix   = `cheque_${item.id_asiento_tipo}`;
            const inputId  = `cuenta_search_${suffix}`;
            const hiddenId = `cuenta_hidden_${suffix}`;
            const sugId    = `sug_${suffix}`;
            const cuentaVal = item.id_cuenta ? `${item.cuenta_codigo} - ${item.cuenta_nombre}` : '';
            const desde = item.id_cuenta && item.asignada_desde
                ? `<div class="text-success mt-1"><i class="bi bi-calendar-check me-1"></i>Aplica desde ${fmt(item.asignada_desde)}</div>`
                : '<div class="text-muted mt-1">Sin cuenta: los cheques van directo a Bancos.</div>';

            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td class="ps-4 fw-bold text-dark">${ASIENTOPROG_esc(item.concepto)}</td>
                <td class="small text-muted">${ASIENTOPROG_esc(item.detalle || '')}${desde}</td>
                <td>${ASIENTOPROG_badgesPorTipoCuenta(item.tipo_cuenta)}</td>
                <td class="text-center">${ASIENTOPROG_naturalezaBadge(item.debe_haber)}</td>
                <td class="autocomplete-celda">
                    <input type="text" class="form-control form-control-sm" id="${inputId}" placeholder="Escriba código o nombre..." value="${ASIENTOPROG_esc(cuentaVal)}" autocomplete="off">
                    <input type="hidden" id="${hiddenId}" value="${item.id_cuenta || ''}">
                    <div class="list-group sugerencias-flotantes" id="${sugId}" style="display: none;"></div>
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-link text-danger p-0 border-0" title="Quitar cuenta"
                            onclick="ASIENTOPROG_eliminarAlVuelo(${item.id_asiento_tipo}, '${inputId}', '${hiddenId}')">
                        <i class="bi bi-trash fs-5"></i>
                    </button>
                </td>`;
            tbody.appendChild(tr);
            ASIENTOPROG_vincularAutocomplete(item.id_asiento_tipo, inputId, hiddenId, sugId, item.tipo_cuenta || '');
        });
    }

    /**
     * Render genérico de filas de referencias (opciones o formas) en una tabla.
     * Cada fila permite asignar una cuenta contable con autocompletado al vuelo.
     */
    function ASIENTOPROG_renderReferencias(lista, tbodyId, cfg) {
        const tbody = document.getElementById(tbodyId);
        if (!tbody) return;
        tbody.innerHTML = '';

        if (!lista || lista.length === 0) {
            tbody.innerHTML = `<tr><td colspan="6" class="text-center py-4 text-muted"><i class="bi bi-info-circle me-1"></i> ${cfg.vacioMsg}</td></tr>`;
            return;
        }

        lista.forEach(item => {
            const idRef = item[cfg.idKey];
            const suffix = `${cfg.prefijo}_${idRef}`;
            const inputId = `cuenta_search_${suffix}`;
            const hiddenId = `cuenta_hidden_${suffix}`;
            const sugId = `sug_${suffix}`;

            const idCuentaVal = item.id_cuenta || '';
            const cuentaVal = item.id_cuenta ? `${item.cuenta_codigo} - ${item.cuenta_nombre}` : '';
            const borderClass = idCuentaVal ? '' : 'is-invalid border-danger';

            // Tipo esperado por ESTA opción/forma específica (configurado en su propio modal admin).
            // Vacío = sin restricción, igual comportamiento que antes.
            const cfgItem = Object.assign({}, cfg, {
                tipoCuentaFiltro: item.tipo_cuenta_contable || '',
                badgesHtml: ASIENTOPROG_badgesPorTipoCuenta(item.tipo_cuenta_contable)
            });

            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td class="ps-4 fw-bold text-dark">${ASIENTOPROG_esc(item.concepto)}</td>
                <td class="small text-muted">${cfg.detalle}</td>
                <td>${cfgItem.badgesHtml}</td>
                <td class="text-center">${cfg.naturalezaBadge}</td>
                <td class="autocomplete-celda">
                    <input type="text" class="form-control form-control-sm ${borderClass}" id="${inputId}" placeholder="Escriba código o nombre..." value="${ASIENTOPROG_esc(cuentaVal)}" autocomplete="off">
                    <input type="hidden" id="${hiddenId}" value="${idCuentaVal}">
                    <div class="list-group sugerencias-flotantes" id="${sugId}" style="display: none;"></div>
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-link text-danger p-0 border-0 btn-eliminar-ref" title="Quitar cuenta">
                        <i class="bi bi-trash fs-5"></i>
                    </button>
                </td>
            `;
            const btnDel = tr.querySelector('.btn-eliminar-ref');
            if (btnDel) btnDel.addEventListener('click', () => ASIENTOPROG_eliminarRefAlVuelo(idRef, inputId, hiddenId, cfgItem));
            tbody.appendChild(tr);

            ASIENTOPROG_vincularAutoRef(idRef, inputId, hiddenId, sugId, cfgItem);
        });
    }

    /**
     * Autocompletado de cuenta contable para una referencia, filtrado por tipo según cfg.
     */
    function ASIENTOPROG_vincularAutoRef(idRef, inputId, hiddenId, sugId, cfg) {
        const input = document.getElementById(inputId);
        const hidden = document.getElementById(hiddenId);
        const sug = document.getElementById(sugId);
        if (!input) return;

        input.addEventListener('input', function () {
            const q = input.value.trim();

            if (q === '') {
                hidden.value = '';
                sug.style.display = 'none';
                ASIENTOPROG_eliminarRefAlVuelo(idRef, inputId, hiddenId, cfg);
                return;
            }
            if (q.length < 2) {
                sug.style.display = 'none';
                return;
            }

            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(async () => {
                try {
                    const r = await fetch(`${window.BASE_URL}/modulos/plan-cuentas/searchAjaxCuentas?q=${encodeURIComponent(q)}&tipo=${encodeURIComponent(cfg.tipoCuentaFiltro)}`);
                    const res = await r.json();

                    if (res.ok && res.data && res.data.length > 0) {
                        sug.innerHTML = '';
                        res.data.forEach(c => {
                            const btn = document.createElement('button');
                            btn.type = 'button';
                            btn.className = 'list-group-item list-group-item-action py-1 px-2 border-0 small';
                            ASIENTOPROG_pintarCuentaSugerida(btn, c);
                            btn.addEventListener('click', () => {
                                input.value = `${c.codigo} - ${c.nombre}`;
                                hidden.value = c.id;
                                sug.style.display = 'none';
                                ASIENTOPROG_guardarRefAlVuelo(idRef, c.id, input, cfg);
                            });
                            sug.appendChild(btn);
                        });
                        sug.style.display = 'block';
                        activeDropdown = sug;
                    } else {
                        sug.style.display = 'none';
                    }
                } catch (e) {
                    console.error(e);
                }
            }, 300);
        });
    }

    /**
     * Guarda al vuelo la cuenta contable asignada a una referencia.
     */
    async function ASIENTOPROG_guardarRefAlVuelo(idRef, idCuenta, inputElement, cfg) {
        if (!idRef || !idCuenta) return;

        inputElement.classList.add('is-valid');
        const origBg = inputElement.style.backgroundColor;
        inputElement.style.backgroundColor = 'rgba(25, 135, 84, 0.08)';

        const fd = new FormData();
        fd.append(cfg.refParam, idRef.toString());
        fd.append('id_cuenta', idCuenta.toString());
        fd.append(cfg.selectorParam, cfg.selectorValor);

        try {
            const resp = await fetch(`${API_PROG}/${cfg.endpointGuardar}`, { method: 'POST', body: fd });
            const res = await resp.json();

            if (res.ok) {
                inputElement.classList.remove('is-invalid', 'border-danger');
                ASIENTOPROG_toast('success', res.msg);
                // El backend devuelve las demás filas del mismo dinero (el mismo concepto en el
                // bloque contrario, y las formas hermanas de la misma cuenta bancaria) que hoy no
                // tienen esta cuenta.
                if (res.sugerencia && res.sugerencia.length) {
                    ASIENTOPROG_sugerirReplica(res.sugerencia, idCuenta, inputElement.value, cfg);
                }
            } else {
                inputElement.classList.remove('is-valid');
                inputElement.classList.add('is-invalid', 'border-danger');
                if (window.Swal) Swal.fire('Error', res.error || 'Error al guardar', 'error');
            }
        } catch (e) {
            console.error(e);
            inputElement.classList.remove('is-valid');
            inputElement.classList.add('is-invalid', 'border-danger');
        } finally {
            setTimeout(() => {
                inputElement.classList.remove('is-valid');
                if (inputElement.value !== '') {
                    inputElement.classList.remove('is-invalid', 'border-danger');
                }
                inputElement.style.backgroundColor = origBg;
            }, 2000);
        }
    }

    /**
     * Texto del aviso: una frase cuando hay un solo destino, y una lista cuando son varios.
     */
    function ASIENTOPROG_htmlReplica(destinos, cuentaTexto) {
        const cuenta = ASIENTOPROG_esc(cuentaTexto);

        if (destinos.length === 1) {
            const d        = destinos[0];
            const concepto = ASIENTOPROG_esc(d.concepto);
            const bloque   = ASIENTOPROG_esc(d.bloque);
            const tambien  = d.es_misma_forma
                ? `<b>${concepto}</b> también se usa en <b>${bloque}</b>`
                : `<b>${concepto}</b> (<b>${bloque}</b>) es la misma cuenta bancaria`;
            return d.cuenta_actual
                ? `${tambien} y tiene asignada <b>${ASIENTOPROG_esc(d.cuenta_actual)}</b>.<br>¿Reemplazarla por <b>${cuenta}</b>?`
                : `${tambien} y aún no tiene cuenta contable.<br>¿Aplicar ahí también <b>${cuenta}</b>?`;
        }

        const items = destinos.map(d => {
            const actual = d.cuenta_actual
                ? ASIENTOPROG_esc(d.cuenta_actual)
                : '<i class="text-muted">sin cuenta</i>';
            return `<li><b>${ASIENTOPROG_esc(d.bloque)}</b> · ${ASIENTOPROG_esc(d.concepto)} — ${actual}</li>`;
        }).join('');

        return `Este mismo dinero se registra en otras filas que hoy no tienen <b>${cuenta}</b>:
                <ul class="text-start small mt-2 mb-2">${items}</ul>
                ¿Aplicarla en todas?`;
    }

    /**
     * Propone replicar la cuenta recién asignada en las demás filas que representan el mismo
     * dinero. El backend manda la lista: el mismo concepto en el bloque contrario (forma con
     * aplica_en = AMBAS, u opción marcada en Ingresos y Egresos) y las formas hermanas que son la
     * misma cuenta bancaria — mismo banco y mismo número — en los dos bloques. Nada se toca sin
     * que el usuario acepte; cada guardado lleva sin_sugerencia para no volver a sugerir en cadena.
     */
    async function ASIENTOPROG_sugerirReplica(destinos, idCuenta, cuentaTexto, cfg) {
        if (!window.Swal || !Array.isArray(destinos) || destinos.length === 0) return;

        const varios = destinos.length > 1;
        const conf = await Swal.fire({
            title: 'Aplicar la misma cuenta',
            html: ASIENTOPROG_htmlReplica(destinos, cuentaTexto),
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#0d6efd',
            cancelButtonColor: '#6c757d',
            confirmButtonText: varios ? `Sí, aplicar en las ${destinos.length}` : 'Sí, aplicar',
            cancelButtonText: 'No, dejar como está'
        });
        if (!conf.isConfirmed) return;

        let aplicados = 0;
        const fallos = [];

        for (const d of destinos) {
            const fd = new FormData();
            fd.append(cfg.refParam, String(d.id_referencia));
            fd.append('id_cuenta', String(idCuenta));
            fd.append(cfg.selectorParam, d.selector_valor);
            fd.append('sin_sugerencia', '1');

            try {
                const resp = await fetch(`${API_PROG}/${cfg.endpointGuardar}`, { method: 'POST', body: fd });
                const res = await resp.json();

                if (!res.ok) {
                    fallos.push(`${d.bloque} · ${d.concepto}: ${res.error || 'error al guardar'}`);
                    continue;
                }

                // Reflejar el cambio en esa fila, sin recargar todo el modal.
                const suffix = `${d.prefijo}_${d.id_referencia}`;
                const inputDestino  = document.getElementById(`cuenta_search_${suffix}`);
                const hiddenDestino = document.getElementById(`cuenta_hidden_${suffix}`);
                if (inputDestino) {
                    inputDestino.value = cuentaTexto;
                    inputDestino.classList.remove('is-invalid', 'border-danger');
                }
                if (hiddenDestino) hiddenDestino.value = String(idCuenta);
                aplicados++;
            } catch (e) {
                console.error(e);
                fallos.push(`${d.bloque} · ${d.concepto}: no se pudo contactar al servidor`);
            }
        }

        if (fallos.length) {
            Swal.fire({
                title: aplicados ? 'Aplicada solo en parte' : 'No se pudo aplicar',
                html: `${aplicados} de ${destinos.length} filas quedaron con la cuenta.
                       <ul class="text-start small mt-2 mb-0">${fallos.map(f => `<li>${ASIENTOPROG_esc(f)}</li>`).join('')}</ul>`,
                icon: aplicados ? 'warning' : 'error'
            });
            return;
        }

        ASIENTOPROG_toast('success', varios
            ? `Cuenta aplicada en ${aplicados} filas más.`
            : `Cuenta aplicada también en ${destinos[0].bloque}.`);
    }

    /**
     * Quita al vuelo la cuenta contable de una referencia.
     */
    async function ASIENTOPROG_eliminarRefAlVuelo(idRef, inputId, hiddenId, cfg) {
        const input = document.getElementById(inputId);
        const hidden = document.getElementById(hiddenId);

        if (hidden && hidden.value === '') {
            return;
        }

        const fd = new FormData();
        fd.append(cfg.refParam, idRef.toString());
        fd.append(cfg.selectorParam, cfg.selectorValor);

        try {
            const resp = await fetch(`${API_PROG}/${cfg.endpointEliminar}`, { method: 'POST', body: fd });
            const res = await resp.json();

            if (res.ok) {
                if (input) {
                    input.value = '';
                    input.classList.add('is-invalid', 'border-danger');
                }
                if (hidden) hidden.value = '';
                ASIENTOPROG_toast('info', res.msg || 'Cuenta desvinculada correctamente.');
            } else {
                if (window.Swal) Swal.fire('Error', res.error || 'Error al desvincular', 'error');
            }
        } catch (e) {
            console.error(e);
        }
    }

    /** ¿Este concepto (de CONCEPTOS_CONFIGURADOS) es un override de IVA por tarifa? */
    function ASIENTOPROG_esConceptoIva(item) {
        return !!item && (
            item.tipo_referencia === 'iva_ventas_factura' ||
            item.tipo_referencia === 'iva_compras_factura' ||
            item.tipo_referencia === 'iva_recibos_venta'
        );
    }

    // Clave única por concepto para IDs de elementos e input hidden: los conceptos normales usan su
    // id_asiento_tipo (siempre > 0); las tarifas de IVA comparten id_asiento_tipo=0 entre todas ellas,
    // así que se distinguen por su tarifa (id_referencia) en su lugar.
    function ASIENTOPROG_dimKey(item) {
        return ASIENTOPROG_esConceptoIva(item) ? `iva_${item.id_referencia}` : item.id_asiento_tipo;
    }

    /**
     * Indicador proactivo: al elegir una entidad/ítem en una regla específica, consulta qué
     * cuentas quedarían SIN asignar (ni en esta regla ni en la General) si esa entidad usa esta
     * configuración — para avisarle al usuario ANTES de que falle un asiento real (Opción 2:
     * "la entidad manda", ver AsientoBuilderService). Incluye el IVA por tarifa, que tiene su
     * propia cascada independiente de los demás conceptos.
     */
    window.ASIENTOPROG_mostrarFaltantesEntidad = async function (tipo) {
        const cont = document.getElementById(`dim_faltantes_${tipo}`);
        if (!cont) return;

        const tipoAsiento = (document.getElementById('tipoAsientoSelector') || {}).value || '';
        const refType = ASIENTOPROG_esItemCompra(tipo) ? 'item_compra' : tipo;
        const valor = (document.getElementById(`dim_id_${tipo}`) || {}).value || '';
        if (!tipoAsiento || !valor) { cont.innerHTML = ''; return; }

        cont.innerHTML = '<div class="small text-muted"><span class="spinner-border spinner-border-sm me-1"></span> Verificando cuentas...</div>';

        try {
            let url = `${API_PROG}/getFaltantesDimensionAjax?tipo_asiento=${encodeURIComponent(tipoAsiento)}&tipo_referencia=${encodeURIComponent(refType)}`;
            url += (refType === 'item_compra')
                ? `&referencia_texto=${encodeURIComponent(valor)}`
                : `&id_referencia=${encodeURIComponent(valor)}`;

            const r = await fetch(url);
            const res = await r.json();
            if (!res.ok || !res.data) { cont.innerHTML = ''; return; }

            const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            const faltan = [...(res.data.conceptos || []), ...(res.data.iva || [])];

            // Alcance real del motor (2026-08-01): en Ventas con Factura, Recibos de Venta y
            // Compras, Producto/Categoría/Marca (Ítem, en Compras) ya arman el asiento COMPLETO por
            // línea (Cuenta por Cobrar/Por Pagar, Subtotal/Gasto, Costo, Inventario e IVA) — Propina
            // y Descuento siempre quedan en Cliente/Proveedor/General. En Compras, ICE TAMPOCO se
            // reparte (el subtotal ya viene neto por línea) — a diferencia de Ventas/Recibos, donde
            // ICE sí tiene su propio reparto.
            const esDimensionPorLinea = ['producto', 'categoria', 'marca', 'tipo_produccion'].includes(tipo);
            const repartoCompletoImplementado = ['ventas_factura', 'recibos_venta', 'adquisiciones_compras'].includes(tipoAsiento);
            const esCompras = (tipoAsiento === 'adquisiciones_compras');
            let notaAlcance = '';
            if (esDimensionPorLinea && repartoCompletoImplementado) {
                notaAlcance = '<div class="small text-muted mt-1"><i class="bi bi-info-circle me-1"></i>'
                    + 'Esta regla arma el asiento completo de las líneas de esa dimensión ('
                    + (esCompras ? 'Por Pagar, Subtotal/Gasto e Inventario' : 'Cuenta por Cobrar, Subtotal, ICE, Costo e Inventario')
                    + `). Propina${esCompras ? ', Descuento e ICE' : ' y Descuento'} siempre se toman del Proveedor/Cliente `
                    + 'o de la Configuración General.</div>';
            } else if (esDimensionPorLinea) {
                notaAlcance = '<div class="small text-muted mt-1"><i class="bi bi-info-circle me-1"></i>'
                    + 'Por ahora, esta regla solo se usa para el Subtotal/Gasto de cada línea y el IVA por tarifa. '
                    + 'Los demás conceptos siempre se toman del Cliente/Proveedor o de la Configuración General, '
                    + 'aunque se asignen aquí (próximamente se ampliará, igual que ya funciona en Ventas con Factura).</div>';
            }

            if (faltan.length === 0) {
                cont.innerHTML = '<div class="alert alert-success py-2 px-3 small mb-0"><i class="bi bi-check-circle me-1"></i> '
                    + 'Con esta regla, todos los conceptos quedan cubiertos (por esta regla o por la Configuración General).'
                    + notaAlcance + '</div>';
            } else {
                cont.innerHTML = '<div class="alert alert-warning py-2 px-3 small mb-0"><i class="bi bi-exclamation-triangle me-1"></i> '
                    + 'Si esta entidad usa esta regla, el asiento quedaría INCOMPLETO — falta cuenta (ni aquí ni en la General) para: '
                    + `<strong>${faltan.map(esc).join(', ')}</strong>. `
                    + 'Puede asignarlas en la Configuración General para que apliquen a todos.'
                    + notaAlcance + '</div>';
            }
        } catch (e) {
            console.error(e);
            cont.innerHTML = '';
        }
    };

    /**
     * Carga dinámicamente las reglas correspondientes a una dimensión contable.
     */
    // abrirIdx: índice de la tarjeta que debe quedar desplegada tras recargar (al guardar una
    // cuenta se vuelve a pintar la lista y, sin esto, la ficha en edición se cerraría sola).
    window.ASIENTOPROG_cargarDim = async function (tipo, abrirIdx = null) {
        const selector = document.getElementById('tipoAsientoSelector');
        const tipoAsiento = selector.value;
        if (!tipoAsiento) return;

        const contFaltantes = document.getElementById(`dim_faltantes_${tipo}`);
        if (contFaltantes) contFaltantes.innerHTML = '';

        // Filtro de años (movimientos de la empresa) para las dimensiones con filtro de año.
        if (tipo === 'proveedor' || tipo === 'cliente' || tipo === 'producto' || tipo === 'categoria' || tipo === 'marca' || tipo === 'palabra_clave') {
            const modulo = ASIENTOPROG_moduloDeDimension(tipo, tipoAsiento);
            try {
                const ra = await fetch(`${API_PROG}/getAniosMovimientosAjax?modulo=${modulo}`);
                const ja = await ra.json();
                const selAnio = document.getElementById(`dim_anio_${tipo}`);
                if (selAnio && ja.ok && Array.isArray(ja.anios)) {
                    const prev = selAnio.value;
                    selAnio.innerHTML = '<option value="">Todos los años</option>' + ja.anios.map(a => `<option value="${a}">${a}</option>`).join('');
                    selAnio.value = ja.anios.map(String).includes(prev) ? prev : '';
                }
            } catch (e) { /* noop */ }
        }

        // Proveedores, clientes, productos, categorías y marcas: tabla de todas las entidades con
        // movimiento (no tarjetas de las ya agregadas). Tipo de producción y empleado siguen en tarjetas.
        if (ASIENTOPROG_DIMS_TABLA.includes(tipo)) {
            await ASIENTOPROG_cargarTabla(tipo);
            return;
        }

        // Los campos de cuenta ya no viven en el formulario de alta: se editan dentro de la
        // tarjeta de cada entidad (ver ASIENTOPROG_tarjetasDim), que es donde también se consultan.

        const cards = document.getElementById(`dimCards_${tipo}`);
        if (!cards) return;

        cards.innerHTML = '<div class="col-12 text-center py-3 text-muted small"><span class="spinner-border spinner-border-sm me-1"></span> Cargando asociaciones...</div>';

        try {
            const refType = ASIENTOPROG_esItemCompra(tipo) ? 'item_compra' : tipo;
            const resp = await fetch(`${API_PROG}/cargarReglasDimensionAjax?tipo_asiento=${tipoAsiento}&tipo_referencia=${refType}`);
            const res = await resp.json();

            if (res.ok) {
                const html = ASIENTOPROG_tarjetasDim(tipo, res.data);
                cards.innerHTML = html || `<div class="col-12 text-center py-3 text-muted small">No se han registrado asociaciones para ${tipo}s.</div>`;

                // Buscador sobre las fichas ya agregadas (con cientos de proveedores/clientes no
                // hay que bajar con el mouse): se conserva el texto escrito entre recargas.
                ASIENTOPROG_barraFiltroDim(tipo);
                ASIENTOPROG_filtrarDim(tipo);

                // Inicializar autocompletados: el del buscador de entidad y los de las cuentas de
                // cada tarjeta (que además guardan al vuelo).
                ASIENTOPROG_vincularDimAutocomplete(tipo);
                ASIENTOPROG_vincularCuentasTarjetas(tipo);
                if (tipo === 'proveedor') ASIENTOPROG_contarSugerenciasProveedor();

                // Al recargar tras guardar una cuenta, dejar abierta la ficha que se estaba editando.
                if (abrirIdx !== null && abrirIdx !== undefined && window.bootstrap) {
                    const panel = document.getElementById(`dimAcc_${tipo}_${abrirIdx}`);
                    if (panel) {
                        bootstrap.Collapse.getOrCreateInstance(panel).show();
                        const btn = panel.closest('.card')?.querySelector('.btn[data-bs-toggle="collapse"]');
                        if (btn) btn.classList.remove('collapsed');
                    }
                }
            } else {
                cards.innerHTML = `<div class="col-12 text-center py-3 text-danger small">Error: ${ASIENTOPROG_esc(res.error)}</div>`;
            }
        } catch (e) {
            console.error(e);
            cards.innerHTML = '<div class="col-12 text-center py-3 text-danger small">Error de conexión al cargar datos.</div>';
        }
    };

    /**
     * Una TARJETA por entidad (producto, cliente, categoría…) con sus conceptos repartidos en
     * Debe y Haber. Sustituye a la tabla plana, donde las reglas de una misma entidad se leían
     * como filas sueltas y no se veía qué le faltaba.
     *
     * Cada lado muestra:
     *   - los conceptos con cuenta PROPIA de esa entidad (con su cuenta y el botón de quitar);
     *   - los que no tienen cuenta ni aquí ni en la configuración General → en rojo, porque esos
     *     sí dejan el asiento incompleto.
     * Los que la entidad no configura pero la General sí resuelve no se listan uno a uno (no son
     * un problema: la cascada los cubre); se resumen en una línea al pie de la tarjeta.
     */
    /**
     * Entidad que el usuario acaba de agregar con el buscador de cada dimensión, por tipo:
     * { producto: {id, nombre}, cliente: {...} }. Vive solo en la pantalla — una ficha sin
     * ninguna cuenta asignada no se guarda en la base (no habría nada que guardar), así que se
     * recuerda aquí para poder mostrar su tarjeta vacía y que el usuario la llene.
     */
    const ASIENTOPROG_dimNueva = {};

    // Conceptos que se muestran de entrada en la tarjeta de cada dimensión (código de asientos_tipo),
    // por tipo de asiento. En cliente/proveedor lo que cambia de uno a otro es la cuenta de ventas o
    // de gasto/costo (Subtotal); en las dimensiones de línea (producto, categoría, marca, tipo de
    // producción) además el costo y el inventario. Cuenta por cobrar/pagar, descuento, ICE, IVA…
    // casi siempre son los de General y confundían al usuario. Las demás filas quedan tras «Mostrar
    // las demás cuentas» (salvo las que ya tienen cuenta propia o no tienen cuenta en ningún lado,
    // que siempre se ven). Tipo de asiento o dimensión sin entrada aquí: se muestra todo.
    // Mismo mapa en public/js/components/ficha_contable.js (CONCEPTOS_PRINCIPALES).
    const ASIENTOPROG_CONCEPTOS_PRINCIPALES = {
        ventas_factura: {
            entidad: ['SUBTOTALFACTURAVENTA'],
            linea:   ['SUBTOTALFACTURAVENTA', 'COSTOFACTURAVENTA', 'INVENTARIOFACTURAVENTA'],
        },
        recibos_venta: {
            entidad: ['SUBTOTALRECIBOVENTA'],
            linea:   ['SUBTOTALRECIBOVENTA', 'COSTORECIBOVENTA', 'INVENTARIORECIBOVENTA'],
        },
        adquisiciones_compras: {
            entidad: ['SUBTOTALFACTURACOMPRA'],
            linea:   ['SUBTOTALFACTURACOMPRA', 'INVENTARIOFACTURACOMPRA'],
        },
    };
    const ASIENTOPROG_DIM_ENTIDAD = ['cliente', 'proveedor'];
    const ASIENTOPROG_DIM_LINEA   = ['producto', 'categoria', 'marca', 'tipo_produccion'];

    /** Códigos visibles de entrada para la dimensión en el tipo de asiento elegido; null = todos. */
    function ASIENTOPROG_principalesDe(tipo) {
        const ta = (document.getElementById('tipoAsientoSelector') || {}).value || '';
        const mapa = ASIENTOPROG_CONCEPTOS_PRINCIPALES[ta];
        if (!mapa) return null;
        if (ASIENTOPROG_DIM_ENTIDAD.includes(tipo)) return mapa.entidad || null;
        if (ASIENTOPROG_DIM_LINEA.includes(tipo) || tipo === 'palabra_clave') return mapa.linea || null;
        return null;
    }
    // Tarjetas con «las demás cuentas» desplegadas ("tipo|id"): se respeta al repintar tras guardar.
    const ASIENTOPROG_dimExpandidas = new Set();

    window.ASIENTOPROG_alternarExtras = function (btn, tipo, refId, extras) {
        const body = btn.closest('.card-body');
        if (!body) return;
        const clave = `${tipo}|${refId}`;
        const compacta = body.classList.toggle('cc-compacta');
        if (compacta) ASIENTOPROG_dimExpandidas.delete(clave); else ASIENTOPROG_dimExpandidas.add(clave);
        btn.innerHTML = compacta
            ? `<i class="bi bi-chevron-down me-1"></i>Mostrar las demás cuentas (${extras})`
            : '<i class="bi bi-chevron-up me-1"></i>Ocultar las demás cuentas';
    };

    (function () {
        if (document.getElementById('cc-extra-estilos')) return;
        const st = document.createElement('style');
        st.id = 'cc-extra-estilos';
        st.textContent = `
            .cc-compacta .cc-extra, .cc-compacta .cc-col-extra { display: none !important; }
            .cc-compacta .cc-col-principal { flex: 0 0 100%; max-width: 100%; }`;
        document.head.appendChild(st);
    })();

    /** Texto para comparar en el buscador de fichas: minúsculas y sin tildes. */
    function ASIENTOPROG_normBuscar(s) {
        return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
    }

    /**
     * Barra de búsqueda sobre las fichas ya agregadas de una dimensión (proveedores, clientes,
     * productos…). Se crea una sola vez, justo encima del contenedor de tarjetas; filtra en el
     * navegador porque las fichas ya están todas cargadas.
     */
    function ASIENTOPROG_barraFiltroDim(tipo) {
        const cards = document.getElementById(`dimCards_${tipo}`);
        if (!cards || tipo === 'tipo_produccion') return;   // solo Bien/Servicio: no hace falta
        let barra = document.getElementById(`dim_filtro_bar_${tipo}`);
        if (!barra) {
            barra = document.createElement('div');
            barra.id = `dim_filtro_bar_${tipo}`;
            barra.className = 'd-flex flex-wrap align-items-center gap-2 mb-2';
            barra.innerHTML = `
                <div class="input-group input-group-sm" style="max-width:420px;">
                    <span class="input-group-text bg-white"><i class="bi bi-funnel"></i></span>
                    <input type="search" class="form-control" id="dim_filtro_${tipo}" autocomplete="off"
                           placeholder="Buscar en las fichas ya agregadas...">
                </div>
                <div class="form-check form-check-inline small mb-0">
                    <input class="form-check-input" type="checkbox" id="dim_filtro_faltan_${tipo}">
                    <label class="form-check-label" for="dim_filtro_faltan_${tipo}">Solo con cuentas faltantes</label>
                </div>
                <span class="small text-muted ms-auto" id="dim_filtro_cont_${tipo}"></span>`;
            cards.parentNode.insertBefore(barra, cards);
            const input = barra.querySelector(`#dim_filtro_${tipo}`);
            input.addEventListener('input', () => ASIENTOPROG_filtrarDim(tipo));
            input.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
            barra.querySelector(`#dim_filtro_faltan_${tipo}`).addEventListener('change', () => ASIENTOPROG_filtrarDim(tipo));
        }
        // Sin fichas no hay nada que buscar.
        barra.style.display = cards.querySelector('[data-dim-card]') ? '' : 'none';
    }

    /**
     * Muestra solo las fichas cuyo nombre contiene TODAS las palabras escritas (sin importar
     * tildes ni mayúsculas). La ficha recién agregada con "Agregar" se muestra siempre: es la que
     * el usuario está por llenar.
     */
    function ASIENTOPROG_filtrarDim(tipo) {
        const cards = document.getElementById(`dimCards_${tipo}`);
        const input = document.getElementById(`dim_filtro_${tipo}`);
        if (!cards || !input) return;
        const palabras = ASIENTOPROG_normBuscar(input.value).split(/\s+/).filter(Boolean);
        const soloFaltan = !!document.getElementById(`dim_filtro_faltan_${tipo}`)?.checked;

        const fichas = cards.querySelectorAll('[data-dim-card]');
        let visibles = 0;
        fichas.forEach(el => {
            const texto = el.dataset.buscar || '';
            const ok = el.dataset.nueva === '1'
                || ((!soloFaltan || el.dataset.faltan === '1') && palabras.every(p => texto.includes(p)));
            el.classList.toggle('d-none', !ok);
            if (ok) visibles++;
        });

        let vacio = cards.querySelector('[data-dim-filtro-vacio]');
        if (fichas.length && !visibles) {
            if (!vacio) {
                vacio = document.createElement('div');
                vacio.className = 'col-12 text-center py-3 text-muted small';
                vacio.dataset.dimFiltroVacio = '1';
                vacio.textContent = 'Ninguna ficha coincide con la búsqueda.';
                cards.appendChild(vacio);
            }
        } else if (vacio) {
            vacio.remove();
        }

        const cont = document.getElementById(`dim_filtro_cont_${tipo}`);
        if (cont) {
            const filtrando = palabras.length || soloFaltan;
            cont.textContent = filtrando ? `${visibles} de ${fichas.length} ficha(s)` : `${fichas.length} ficha(s)`;
        }
    }

    /**
     * Fila EDITABLE de un concepto: el input trae la cuenta propia si la tiene; si no, el marcador
     * de posición dice qué pasa hoy con ese concepto (lo cubre la General, un respaldo, o nadie).
     * Se guarda al vuelo al elegir cuenta y se quita al vaciarlo (ASIENTOPROG_vincularCuentasTarjetas).
     * opts.extra = fila oculta en la vista resumida; opts.sinEtiqueta = solo el campo (celda de tabla).
     */
    function ASIENTOPROG_htmlLineaConcepto(tipo, c, propia, idx, opts = {}) {
        const key       = ASIENTOPROG_dimKey(c);
        const inputId   = `dimc_${tipo}_${idx}_${key}`;
        const valor     = propia ? `${propia.cuenta_codigo} - ${propia.cuenta_nombre}` : '';
        const general   = c.cuenta_codigo ? `${c.cuenta_codigo} - ${c.cuenta_nombre || ''}` : '';
        // Concepto opcional sin cuenta en General: su valor va al concepto de respaldo, no falta.
        const marcador  = general ? `General: ${general}` : (c.respaldo_concepto ? `usa ${c.respaldo_concepto}` : 'sin cuenta');
        const claseSin  = (!propia && !c.id_cuenta && !c.respaldo_concepto) ? ' border-danger' : '';
        const etiqueta  = opts.sinEtiqueta ? ''
            : `<span class="small text-truncate" style="flex:0 0 42%;" title="${ASIENTOPROG_esc(c.concepto)}">${ASIENTOPROG_esc(c.concepto)}</span>`;
        return `
            <div class="d-flex align-items-center gap-1${opts.sinEtiqueta ? '' : ' border-bottom py-1'}${opts.extra ? ' cc-extra' : ''}">
                ${etiqueta}
                <div class="position-relative flex-grow-1">
                    <input type="text" class="form-control form-control-sm py-0 bg-white text-dark${claseSin}" style="height:26px; font-size:.78rem;"
                           id="${inputId}" value="${ASIENTOPROG_esc(valor)}" placeholder="${ASIENTOPROG_esc(marcador)}" autocomplete="off"
                           title="${ASIENTOPROG_esc(valor || marcador)}"
                           data-tipo="${tipo}" data-idx="${idx}"
                           data-asiento-tipo="${c.id_asiento_tipo}"
                           data-tarifa-iva="${ASIENTOPROG_esConceptoIva(c) ? c.id_referencia : ''}"
                           data-tipo-cuenta="${ASIENTOPROG_esc(c.tipo_cuenta || '')}"
                           data-regla="${propia ? propia.id : ''}">
                    <div class="list-group sugerencias-flotantes" id="${inputId}_sug" style="display:none;"></div>
                </div>
                <button type="button" class="btn btn-link text-danger p-0 border-0 lh-1${propia ? '' : ' invisible'}"
                        onclick="ASIENTOPROG_eliminarDim(${propia ? propia.id : 0}, '${tipo}')" title="Quitar esta cuenta">
                    <i class="bi bi-trash small"></i>
                </button>
            </div>`;
    }

    // ── Reglas por entidad: TABLA ────────────────────────────────────────────────────────────
    // Proveedores, Clientes, Productos (en compras: ítems), Categorías y Marcas. Una fila por
    // entidad con movimiento: nombre (y debajo «Personalizar asiento contable»), una columna por
    // cada cuenta principal de la regla (ASIENTOPROG_principalesDe) y los botones de detalle /
    // copiar de General. Personalizar despliega debajo de la fila las demás cuentas (Debe | Haber).
    // Cada fila lleva los mismos data-* que las tarjetas (data-dim-card, data-ref-id, data-ref-texto),
    // así que guardar, quitar, copiar de General y el detalle usan las mismas funciones.
    // Elementos de la vista por dimensión: dimTablaBuscar_{tipo}, dim_anio_{tipo},
    // dimTablaContador_{tipo}, dimCards_{tipo}, dimTablaPag_{tipo}.
    const ASIENTOPROG_DIMS_TABLA = ['proveedor', 'cliente', 'producto', 'categoria', 'marca', 'tipo_produccion', 'palabra_clave'];
    const ASIENTOPROG_dimTabla = {};      // tipo => { page, q, timer, tipoAsiento }
    const ASIENTOPROG_dimAbiertas = new Set();   // "tipo|clave" con «Personalizar» desplegado

    const ASIENTOPROG_tablaEstado = (tipo) =>
        (ASIENTOPROG_dimTabla[tipo] = ASIENTOPROG_dimTabla[tipo] || {
            page: 1, q: '', timer: null, tipoAsiento: '', soloSin: false, total: 0,
            // Asignación en bloque: claves marcadas (clave => nombre) o «todas las del filtro».
            sel: new Map(), todas: false, cuenta: null, enCurso: false,
        });

    /** Etiquetas de la tabla según la dimensión (en compras, «producto» es el ítem de compra). */
    function ASIENTOPROG_textosTabla(tipo) {
        const item = ASIENTOPROG_esItemCompra(tipo);
        return {
            proveedor: { col: 'Proveedor', plural: 'proveedor(es) con compras', vacio: 'No hay proveedores con compras registradas.' },
            cliente:   { col: 'Cliente', plural: 'cliente(s) con ventas', vacio: 'No hay clientes con ventas registradas.' },
            producto:  item
                ? { col: 'Ítem de compra', plural: 'ítem(s) comprados', vacio: 'No hay ítems de compras registrados.' }
                : { col: 'Producto / Servicio', plural: 'producto(s) vendidos', vacio: 'No hay productos vendidos.' },
            categoria: { col: 'Categoría', plural: 'categoría(s)', vacio: 'No hay categorías.' },
            marca:     { col: 'Marca', plural: 'marca(s)', vacio: 'No hay marcas.' },
            tipo_produccion: { col: 'Tipo de producción', plural: 'tipos de producción', vacio: '' },
            palabra_clave: { col: 'Regla', plural: 'regla(s) por palabra clave', vacio: 'Todavía no hay reglas. Use «Nueva regla» (p. ej. «Combustibles»: gasolina, diesel, extra).' },
        }[tipo];
    }

    async function ASIENTOPROG_cargarTabla(tipo) {
        const cont = document.getElementById(`dimCards_${tipo}`);
        const tipoAsiento = (document.getElementById('tipoAsientoSelector') || {}).value || '';
        if (!cont || !tipoAsiento) return;

        ASIENTOPROG_vincularBarraTabla(tipo);
        const st = ASIENTOPROG_tablaEstado(tipo);
        if (st.tipoAsiento !== tipoAsiento) { st.page = 1; st.tipoAsiento = tipoAsiento; ASIENTOPROG_bloqueLimpiar(tipo); }
        const anio = (document.getElementById(`dim_anio_${tipo}`) || {}).value || '';
        const principales = ASIENTOPROG_principalesDe(tipo) || [];
        if (!cont.querySelector('[data-dim-card]')) {
            cont.innerHTML = '<div class="text-center py-3 text-muted small"><span class="spinner-border spinner-border-sm me-1"></span> Cargando...</div>';
        }

        try {
            const refType = ASIENTOPROG_esItemCompra(tipo) ? 'item_compra' : tipo;
            const qs = new URLSearchParams({ tipo, tipo_asiento: tipoAsiento, principales: principales.join(','), q: st.q, anio, page: st.page,
                                             solo_sin_cuenta: st.soloSin ? '1' : '' });
            // Reglas por palabra clave: las filas son las reglas de la empresa (no entidades con movimiento).
            const urlLista = tipo === 'palabra_clave'
                ? `${API_PROG}/listarReglasPalabraClaveAjax?${qs}`
                : `${API_PROG}/getEntidadesReglaAjax?${qs}`;
            const [resLista, resReglas] = await Promise.all([
                fetch(urlLista).then(r => r.json()),
                fetch(`${API_PROG}/cargarReglasDimensionAjax?tipo_asiento=${encodeURIComponent(tipoAsiento)}&tipo_referencia=${refType}`).then(r => r.json()),
            ]);
            if (!resLista.ok) throw new Error(resLista.error || 'No se pudo cargar el listado.');
            if (!resReglas.ok) throw new Error(resReglas.error || 'No se pudieron cargar las cuentas.');

            // La página pedida ya no existe (p. ej. tras buscar): ir a la última.
            if (resLista.page > resLista.pages && resLista.total > 0) {
                st.page = resLista.pages;
                return ASIENTOPROG_cargarTabla(tipo);
            }

            cont.innerHTML = ASIENTOPROG_htmlTabla(tipo, resLista.data || [], resReglas.data || []);
            ASIENTOPROG_vincularCuentasTarjetas(tipo);

            const contador = document.getElementById(`dimTablaContador_${tipo}`);
            if (contador) contador.textContent = `${resLista.total} ${ASIENTOPROG_textosTabla(tipo).plural}${anio ? ` en ${anio}` : ''}`;
            ASIENTOPROG_paginacionTabla(tipo, resLista.page, resLista.pages);
            st.total = resLista.total;
            ASIENTOPROG_bloqueVincular(tipo);
            ASIENTOPROG_bloqueActualizar(tipo);
            if (tipo === 'proveedor') ASIENTOPROG_contarSugerenciasProveedor();
            if (ASIENTOPROG_esItemCompra(tipo) && window.ASIENTOPROG_PALABRA_CLAVE) ASIENTOPROG_marcarPalabraClaveItems(tipo);
        } catch (e) {
            console.error(e);
            cont.innerHTML = `<div class="text-center py-3 text-danger small">${ASIENTOPROG_esc(e.message || 'Error de conexión al cargar datos.')}</div>`;
        }
    }

    /**
     * Tabla de Ítems de compra: en las celdas sin cuenta propia, el marcador dice qué regla por
     * palabra clave GENERAL (sin proveedor) tomaría ese ítem y con qué cuenta, en lugar de «General:
     * …» (el ítem exacto le gana a la palabra clave; una regla con proveedor depende de cada compra).
     */
    async function ASIENTOPROG_marcarPalabraClaveItems(tipo) {
        const cont = document.getElementById(`dimCards_${tipo}`);
        const filas = cont ? [...cont.querySelectorAll('[data-dim-card][data-ref-texto]')] : [];
        const textos = filas.map(f => f.dataset.refTexto).filter(Boolean);
        if (!textos.length) return;
        try {
            const fd = new FormData();
            fd.append('textos', JSON.stringify(textos));
            const ta = (document.getElementById('tipoAsientoSelector') || {}).value || '';
            const [resReglas, resCuentas] = await Promise.all([
                fetch(`${API_PROG}/reglaGeneralDeItemsAjax`, { method: 'POST', body: fd, headers: { 'X-Permitir-Repetido': '1' } }).then(r => r.json()),
                fetch(`${API_PROG}/cargarReglasDimensionAjax?tipo_asiento=${encodeURIComponent(ta)}&tipo_referencia=palabra_clave`).then(r => r.json()),
            ]);
            if (!resReglas.ok || !resCuentas.ok) return;
            const cuentas = resCuentas.data || [];
            filas.forEach(f => {
                const regla = (resReglas.data || {})[(f.dataset.refTexto || '').trim()];
                if (!regla) return;
                f.querySelectorAll('input[data-asiento-tipo]').forEach(inp => {
                    if (inp.value) return;   // tiene cuenta propia: el ítem exacto gana
                    const tarifa = inp.dataset.tarifaIva || '';
                    const c = cuentas.find(x => String(x.id_referencia) === String(regla.id) && (tarifa
                        ? parseInt(x.id_asiento_tipo) === 0 && String(x.codigo_tarifa_iva) === tarifa
                        : String(x.id_asiento_tipo) === String(inp.dataset.asientoTipo)));
                    if (!c) return;
                    const txt = `Palabra clave «${regla.nombre}»: ${c.cuenta_codigo} - ${c.cuenta_nombre}`;
                    inp.placeholder = txt;
                    inp.title = txt;
                    inp.classList.remove('border-danger');
                });
            });
        } catch (e) { console.error(e); }
    }

    /** Buscador y año de la barra superior de la tabla (se enlazan una sola vez). */
    function ASIENTOPROG_vincularBarraTabla(tipo) {
        const st = ASIENTOPROG_tablaEstado(tipo);
        const buscar = document.getElementById(`dimTablaBuscar_${tipo}`);
        if (buscar && !buscar.dataset.bound) {
            buscar.dataset.bound = '1';
            buscar.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
            buscar.addEventListener('input', () => {
                clearTimeout(st.timer);
                st.timer = setTimeout(() => {
                    st.q = buscar.value.trim();
                    st.page = 1;
                    ASIENTOPROG_bloqueLimpiar(tipo);   // otra lista: la selección anterior ya no aplica
                    ASIENTOPROG_cargarTabla(tipo);
                }, 350);
            });
        }
        const anio = document.getElementById(`dim_anio_${tipo}`);
        if (anio && !anio.dataset.boundTabla) {
            anio.dataset.boundTabla = '1';
            anio.addEventListener('change', () => { st.page = 1; ASIENTOPROG_bloqueLimpiar(tipo); ASIENTOPROG_cargarTabla(tipo); });
        }
        // «Solo sin cuenta propia»: se agrega junto al año (las cinco tablas comparten la barra).
        if (anio && ASIENTOPROG_bloqueDisponible(tipo) && !document.getElementById(`dimSoloSin_${tipo}`)) {
            const sw = document.createElement('div');
            sw.className = 'form-check form-switch mb-0 small text-nowrap';
            sw.title = 'Mostrar solo las filas que todavía no tienen cuenta propia en las columnas de la tabla';
            sw.innerHTML = `<input class="form-check-input" type="checkbox" id="dimSoloSin_${tipo}">
                            <label class="form-check-label" for="dimSoloSin_${tipo}">Solo sin cuenta propia</label>`;
            anio.insertAdjacentElement('afterend', sw);
            sw.querySelector('input').addEventListener('change', (e) => {
                st.soloSin = e.target.checked;
                st.page = 1;
                ASIENTOPROG_bloqueLimpiar(tipo);
                ASIENTOPROG_cargarTabla(tipo);
            });
        }
    }

    function ASIENTOPROG_paginacionTabla(tipo, page, pages) {
        const cont = document.getElementById(`dimTablaPag_${tipo}`);
        if (!cont) return;
        if (pages <= 1) { cont.innerHTML = ''; return; }
        cont.innerHTML = `
            <button type="button" class="btn btn-outline-secondary btn-sm py-0" ${page <= 1 ? 'disabled' : ''} data-tabla-pag="${page - 1}"><i class="bi bi-chevron-left"></i></button>
            <span class="small text-muted">Página ${page} de ${pages}</span>
            <button type="button" class="btn btn-outline-secondary btn-sm py-0" ${page >= pages ? 'disabled' : ''} data-tabla-pag="${page + 1}"><i class="bi bi-chevron-right"></i></button>`;
        cont.querySelectorAll('[data-tabla-pag]').forEach(b => b.addEventListener('click', () => {
            ASIENTOPROG_tablaEstado(tipo).page = parseInt(b.dataset.tablaPag, 10) || 1;
            ASIENTOPROG_cargarTabla(tipo);
            cont.closest('.accordion-collapse')?.scrollIntoView({ block: 'start', behavior: 'smooth' });
        }));
    }

    /** «Personalizar asiento contable»: despliega/oculta las demás cuentas debajo de la fila. */
    window.ASIENTOPROG_alternarPersonalizar = function (btn, tipo) {
        const fila = btn.closest('[data-dim-card]');
        const panel = fila ? fila.querySelector('[data-dim-detalle]') : null;
        if (!panel) return;
        const abrir = panel.classList.contains('d-none');
        panel.classList.toggle('d-none', !abrir);
        btn.querySelector('i.bi')?.classList.replace(abrir ? 'bi-chevron-down' : 'bi-chevron-up', abrir ? 'bi-chevron-up' : 'bi-chevron-down');
        const clave = `${tipo}|${fila.dataset.refTexto || fila.dataset.refId}`;
        if (abrir) ASIENTOPROG_dimAbiertas.add(clave); else ASIENTOPROG_dimAbiertas.delete(clave);
    };

    function ASIENTOPROG_htmlTabla(tipo, entidades, filas) {
        const textos = ASIENTOPROG_textosTabla(tipo);
        if (!entidades.length) {
            return `<div class="text-center py-4 text-muted small"><i class="bi bi-info-circle me-1"></i> ${ASIENTOPROG_tablaEstado(tipo).q
                ? 'Nada coincide con la búsqueda.' : textos.vacio}</div>`;
        }
        const esc = ASIENTOPROG_esc;
        const esItem = ASIENTOPROG_esItemCompra(tipo);
        // Tipo de producción no admite cuentas de IVA por tarifa (el backend no las guarda por esa
        // dimensión): solo sus conceptos.
        const conceptos = (window.CONCEPTOS_CONFIGURADOS || [])
            .filter(c => tipo !== 'tipo_produccion' || !ASIENTOPROG_esConceptoIva(c));
        const codigos = ASIENTOPROG_principalesDe(tipo) || [];
        // Columnas: los conceptos principales, en el orden del mapa.
        const cols = codigos.map(cod => conceptos.find(c => c.codigo === cod)).filter(Boolean);
        const otros = conceptos.filter(c => !cols.includes(c));
        const esIvaFila = (f) => parseInt(f.id_asiento_tipo) === 0 && f.codigo_tarifa_iva != null;
        const esDebe = (x) => ((x.debe_haber || 'debe') + '').toLowerCase() === 'debe';

        // Reglas por entidad (en ítems de compra, por el texto del ítem).
        const porEntidad = new Map();
        filas.forEach(f => {
            const k = esItem ? String(f.dimension_nombre || '').trim() : String(f.id_referencia);
            if (!porEntidad.has(k)) porEntidad.set(k, []);
            porEntidad.get(k).push(f);
        });

        // Grilla de 12: acciones 3; nombre 4 (3 si hay 3+ cuentas); el resto, repartido entre las cuentas.
        const anchoNombre = cols.length >= 3 ? 3 : 4;
        const anchoCuenta = cols.length ? Math.max(2, Math.floor((12 - 3 - anchoNombre) / cols.length)) : 5;
        const conDetalle = tipo === 'proveedor' || tipo === 'cliente';
        const conBloque = ASIENTOPROG_bloqueDisponible(tipo);
        const stBloque = ASIENTOPROG_tablaEstado(tipo);

        const columna = (titulo, fondo, color, icono, html) => `
            <div class="col-md-6">
                <div class="fw-bold small mb-1 px-2 py-1 rounded" style="background:${fondo}; color:${color};">
                    <i class="bi ${icono} me-1"></i>${titulo}
                </div>
                ${html || '<div class="small text-muted py-1">—</div>'}
            </div>`;

        const cuerpo = entidades.map((ent, idx) => {
            const clave = String(ent.clave);
            const reglas = porEntidad.get(esItem ? clave.trim() : clave) || [];
            const propiaDe = (c) => parseInt(c.id_asiento_tipo) > 0
                ? reglas.find(f => parseInt(f.id_asiento_tipo) === parseInt(c.id_asiento_tipo))
                : reglas.find(f => esIvaFila(f) && String(f.codigo_tarifa_iva) === String(c.id_referencia));
            const propiasOtros = otros.filter(c => propiaDe(c)).length;
            const abierto = ASIENTOPROG_dimAbiertas.has(`${tipo}|${clave}`);

            const celdas = cols.length
                ? cols.map(c => `<div class="col-md-${anchoCuenta}">${ASIENTOPROG_htmlLineaConcepto(tipo, c, propiaDe(c), idx, { sinEtiqueta: true })}</div>`).join('')
                : `<div class="col-md-5"><span class="small text-muted">Configure primero la General.</span></div>`;
            const lineas = (lado) => otros.filter(c => (lado === 'debe') === esDebe(c))
                .map(c => ASIENTOPROG_htmlLineaConcepto(tipo, c, propiaDe(c), idx)).join('');
            const badge = propiasOtros
                ? `<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 ms-1" title="Cuentas propias además de las columnas de la tabla">+${propiasOtros} personalizada(s)</span>`
                : '';
            const detalle = !conDetalle ? '' : `
                <button type="button" class="btn btn-outline-primary btn-sm py-0" style="font-size:.75rem;"
                        onclick="ASIENTOPROG_abrirModalItemsTarjeta('${tipo}', ${idx})"
                        title="${tipo === 'proveedor' ? 'Detalle de compras o servicios de este proveedor' : 'Detalle de lo vendido a este cliente'}">
                    <i class="bi bi-box-seam me-1"></i>${tipo === 'proveedor' ? 'Detalle de compras' : 'Detalle de ventas'}
                </button>`;

            // Regla por palabra clave: palabras, proveedor, cobertura y Editar / Apagar / Eliminar
            // (configuracion_contable_palabra_clave.js). Una regla apagada se ve atenuada.
            const kw = tipo === 'palabra_clave' && window.PCLAVE_htmlFila ? window.PCLAVE_htmlFila(ent) : null;
            const chk = conBloque
                ? `<input type="checkbox" class="form-check-input m-0 flex-shrink-0" data-bloque-chk value="${esc(clave)}"${(stBloque.todas || stBloque.sel.has(clave)) ? ' checked' : ''} title="Seleccionar para asignar en bloque">`
                : '';
            return `
            <div class="border-bottom${kw && kw.inactiva ? ' opacity-50' : ''}" data-dim-card="${idx}" data-ref-id="${esc(esItem ? '' : clave)}" data-ref-texto="${esc(esItem ? clave : '')}" data-nombre="${esc(ent.nombre)}">
                <div class="row g-2 align-items-center py-2 px-2">
                    <div class="col-md-${anchoNombre}" style="min-width:0;">
                        <div class="d-flex align-items-center gap-2" style="min-width:0;">
                            ${chk}
                            <div class="fw-bold text-dark text-truncate small" title="${esc(ent.nombre)}">${esc(ent.nombre)}</div>
                        </div>
                        ${(ent.identificacion || badge) ? `<div class="text-muted" style="font-size:.72rem;">${esc(ent.identificacion || '')}${badge}</div>` : ''}
                        ${kw ? kw.resumen : ''}
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" style="font-size:.75rem;"
                                onclick="ASIENTOPROG_alternarPersonalizar(this, '${tipo}')">
                            <i class="bi ${abierto ? 'bi-chevron-up' : 'bi-chevron-down'} me-1"></i>Personalizar asiento contable
                        </button>
                    </div>
                    ${celdas}
                    <div class="col-md-3 d-flex flex-wrap gap-1 justify-content-md-end ms-auto">
                        ${detalle}
                        ${kw ? kw.acciones : ''}
                        <button type="button" class="btn btn-outline-secondary btn-sm py-0" style="font-size:.75rem;"
                                onclick="ASIENTOPROG_copiarDeGeneral('${tipo}', ${idx})" title="Copia las cuentas de la configuración General que aún no tenga">
                            <i class="bi bi-clipboard-check me-1"></i>Copiar de General
                        </button>
                    </div>
                </div>
                <div class="px-2 pb-2${abierto ? '' : ' d-none'}" data-dim-detalle="1">
                    <div class="border rounded p-2 bg-light">
                        <div class="row g-2">
                            ${columna('Debe',  '#E6F1FB', '#0C447C', 'bi-arrow-down-right', lineas('debe'))}
                            ${columna('Haber', '#FAEEDA', '#633806', 'bi-arrow-up-right',   lineas('haber'))}
                        </div>
                        <div class="text-end mt-2">
                            <button type="button" class="btn btn-outline-danger btn-sm py-0${reglas.length ? '' : ' d-none'}" style="font-size:.75rem;"
                                    onclick="ASIENTOPROG_eliminarConfiguracionEntidad('${tipo}', ${idx})" title="Quitar todas las cuentas propias">
                                <i class="bi bi-trash me-1"></i>Quitar todas sus cuentas
                            </button>
                        </div>
                    </div>
                </div>
            </div>`;
        }).join('');

        const encCols = cols.length
            ? cols.map(c => `<div class="col-md-${anchoCuenta}">${esc(c.concepto)}</div>`).join('')
            : '<div class="col-md-5">Cuenta</div>';
        return `
            <div class="border rounded">
                <div class="row g-2 px-2 py-2 bg-light border-bottom small fw-bold text-secondary d-none d-md-flex">
                    <div class="col-md-${anchoNombre}">
                        <div class="d-flex align-items-center gap-2">
                            ${conBloque ? (ASIENTOPROG_bloqueMasivoPermitido(tipo)
                                ? `<input type="checkbox" class="form-check-input m-0" data-bloque-pagina title="Seleccionar todas las filas de esta página">`
                                : `<input type="checkbox" class="form-check-input m-0" disabled title="Para marcar la página completa, primero escriba en el buscador qué proveedores busca (p. ej. gasolinera). También puede marcar fila por fila.">`) : ''}
                            ${esc(textos.col)}
                        </div>
                    </div>
                    ${encCols}
                    <div class="col-md-3 text-md-end ms-auto">Acciones</div>
                </div>
                ${cuerpo}
            </div>`;
    }

    // ── Asignación de cuentas en bloque (tablas de reglas por entidad) ──────────────────────
    // Casillas en cada fila + barra sobre la tabla: «Asignar» una cuenta en un concepto, o «Copiar
    // de General», a todas las marcadas (o a todas las que cumplen el filtro). El servidor vuelve
    // a calcular la selección y confirma antes de escribir. Diseño: docs/diseno/asignacion-cuentas-en-bloque.md
    function ASIENTOPROG_bloqueDisponible(tipo) {
        return tipo !== 'tipo_produccion' && tipo !== 'palabra_clave';
    }

    /**
     * ¿Se puede marcar en masa (página completa o «todos los del filtro»)? En Proveedores, solo con
     * algo escrito en el buscador: el nombre de un proveedor no dice qué vende, y marcar la primera
     * página tal como se abre ponía la misma cuenta a proveedores que no tienen nada en común.
     * Fila por fila se puede siempre. El servidor rechaza «todos los del filtro» sin buscador.
     */
    function ASIENTOPROG_bloqueMasivoPermitido(tipo) {
        if (tipo !== 'proveedor') return true;
        return !!(ASIENTOPROG_tablaEstado(tipo).q || '').trim();
    }

    function ASIENTOPROG_bloqueLimpiar(tipo) {
        const st = ASIENTOPROG_tablaEstado(tipo);
        st.sel = new Map();
        st.todas = false;
        ASIENTOPROG_bloqueActualizar(tipo);
    }

    /** Conceptos que ofrece la barra: las columnas de la tabla (cuentas principales de esa regla). */
    function ASIENTOPROG_bloqueConceptos(tipo) {
        const codigos = ASIENTOPROG_principalesDe(tipo) || [];
        const conceptos = window.CONCEPTOS_CONFIGURADOS || [];
        return codigos.map(cod => conceptos.find(c => c.codigo === cod && parseInt(c.id_asiento_tipo) > 0)).filter(Boolean);
    }

    /** Casillas de la tabla (delegado en el contenedor, se enlaza una sola vez). */
    function ASIENTOPROG_bloqueVincular(tipo) {
        const cont = document.getElementById(`dimCards_${tipo}`);
        if (!cont || !ASIENTOPROG_bloqueDisponible(tipo) || cont.dataset.bloqueBound) return;
        cont.dataset.bloqueBound = '1';
        cont.addEventListener('change', (e) => {
            const st = ASIENTOPROG_tablaEstado(tipo);
            const fila = (chk) => chk.closest('[data-dim-card]');
            if (e.target.matches('[data-bloque-chk]')) {
                const chk = e.target;
                if (st.todas && !chk.checked) {
                    // Se sale de «todas las del filtro»: quedan marcadas las demás filas de esta página.
                    st.todas = false;
                    st.sel = new Map();
                    cont.querySelectorAll('[data-bloque-chk]:checked').forEach(c => st.sel.set(c.value, fila(c)?.dataset.nombre || ''));
                } else if (chk.checked) {
                    st.sel.set(chk.value, fila(chk)?.dataset.nombre || '');
                } else {
                    st.sel.delete(chk.value);
                }
                ASIENTOPROG_bloqueActualizar(tipo);
            } else if (e.target.matches('[data-bloque-pagina]')) {
                const marcar = e.target.checked;
                if (!marcar && st.todas) { st.todas = false; st.sel = new Map(); }
                cont.querySelectorAll('[data-bloque-chk]').forEach(c => {
                    c.checked = marcar;
                    if (marcar) st.sel.set(c.value, fila(c)?.dataset.nombre || '');
                    else st.sel.delete(c.value);
                });
                ASIENTOPROG_bloqueActualizar(tipo);
            }
        });
    }

    /** Crea (una vez) la barra de acciones en bloque, justo encima de la tabla. */
    function ASIENTOPROG_bloqueBarra(tipo) {
        let barra = document.getElementById(`dimBloque_${tipo}`);
        if (barra) return barra;
        const cont = document.getElementById(`dimCards_${tipo}`);
        if (!cont) return null;
        barra = document.createElement('div');
        barra.id = `dimBloque_${tipo}`;
        barra.className = 'border border-primary border-opacity-25 bg-primary bg-opacity-10 rounded px-3 py-2 mb-2 d-none';
        barra.innerHTML = `
            <div class="d-flex flex-wrap align-items-center gap-2 small mb-2">
                <span class="fw-bold text-primary"><i class="bi bi-check2-square me-1"></i><span data-bloque-cont></span></span>
                <a href="#" class="text-decoration-none" data-bloque-todas></a>
                <a href="#" class="text-decoration-none text-secondary" data-bloque-limpiar><i class="bi bi-x-circle me-1"></i>Quitar selección</a>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <select class="form-select form-select-sm" style="width:auto; max-width:260px;" data-bloque-concepto title="Concepto (columna) al que se asigna la cuenta"></select>
                <div class="position-relative" style="width:340px; max-width:100%;">
                    <input type="text" class="form-control form-control-sm bg-white" data-bloque-cuenta autocomplete="off" placeholder="Buscar cuenta por código o nombre...">
                    <div class="list-group sugerencias-flotantes" data-bloque-sug style="display:none;"></div>
                </div>
                <button type="button" class="btn btn-primary btn-sm" data-bloque-asignar><i class="bi bi-check2-all me-1"></i>Asignar</button>
                <div class="vr mx-1"></div>
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bloque-copiar title="Copia a cada fila seleccionada las cuentas de la configuración General que todavía no tenga">
                    <i class="bi bi-clipboard-check me-1"></i>Copiar de General
                </button>
            </div>`;
        cont.parentNode.insertBefore(barra, cont);

        const st = ASIENTOPROG_tablaEstado(tipo);
        const input = barra.querySelector('[data-bloque-cuenta]');
        const sug = barra.querySelector('[data-bloque-sug]');
        const concepto = barra.querySelector('[data-bloque-concepto]');
        let timer = null;

        barra.querySelector('[data-bloque-todas]').addEventListener('click', (e) => {
            e.preventDefault();
            if (!ASIENTOPROG_bloqueMasivoPermitido(tipo)) return;
            st.todas = true;
            document.querySelectorAll(`#dimCards_${tipo} [data-bloque-chk], #dimCards_${tipo} [data-bloque-pagina]`).forEach(c => { c.checked = true; });
            ASIENTOPROG_bloqueActualizar(tipo);
        });
        barra.querySelector('[data-bloque-limpiar]').addEventListener('click', (e) => {
            e.preventDefault();
            ASIENTOPROG_bloqueLimpiar(tipo);
            document.querySelectorAll(`#dimCards_${tipo} [data-bloque-chk], #dimCards_${tipo} [data-bloque-pagina]`).forEach(c => { c.checked = false; });
        });
        concepto.addEventListener('change', () => {
            // Otro concepto puede admitir otra naturaleza de cuenta: se vuelve a elegir.
            st.cuenta = null;
            input.value = '';
        });

        // Buscador de cuentas (mismo endpoint y filtro por naturaleza que cada celda). Con una
        // cuenta ya elegida, Backspace/Delete la quita entera (CLAUDE.md §9, selección tipo chip).
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') e.preventDefault();
            if (st.cuenta && (e.key === 'Backspace' || e.key === 'Delete')) {
                e.preventDefault();
                st.cuenta = null;
                input.value = '';
                sug.style.display = 'none';
            }
        });
        input.addEventListener('input', () => {
            st.cuenta = null;
            const q = input.value.trim();
            clearTimeout(timer);
            if (q.length < 2) { sug.style.display = 'none'; return; }
            const c = ASIENTOPROG_bloqueConceptos(tipo).find(x => String(x.id_asiento_tipo) === concepto.value);
            timer = setTimeout(async () => {
                try {
                    const r = await fetch(`${window.BASE_URL}/modulos/plan-cuentas/searchAjaxCuentas?q=${encodeURIComponent(q)}&tipo=${encodeURIComponent((c && c.tipo_cuenta) || '')}`);
                    const res = await r.json();
                    sug.innerHTML = '';
                    if (!(res.ok && res.data && res.data.length)) { sug.style.display = 'none'; return; }
                    res.data.forEach(cta => {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'list-group-item list-group-item-action py-1 px-2 border-0 small text-dark bg-white';
                        ASIENTOPROG_pintarCuentaSugerida(btn, cta);
                        btn.addEventListener('click', () => {
                            st.cuenta = { id: cta.id, texto: `${cta.codigo} - ${cta.nombre}` };
                            input.value = st.cuenta.texto;
                            sug.style.display = 'none';
                        });
                        sug.appendChild(btn);
                    });
                    sug.style.display = 'block';
                    activeDropdown = sug;
                } catch (err) { console.error(err); }
            }, 300);
        });

        barra.querySelector('[data-bloque-asignar]').addEventListener('click', () => ASIENTOPROG_bloqueAsignar(tipo));
        barra.querySelector('[data-bloque-copiar]').addEventListener('click', () => ASIENTOPROG_bloqueCopiarGeneral(tipo));
        return barra;
    }

    /** Muestra/oculta la barra y pone al día el contador, los enlaces y los conceptos. */
    function ASIENTOPROG_bloqueActualizar(tipo) {
        if (!ASIENTOPROG_bloqueDisponible(tipo)) return;
        const st = ASIENTOPROG_tablaEstado(tipo);
        const hay = st.todas || st.sel.size > 0;
        const barra = hay ? ASIENTOPROG_bloqueBarra(tipo) : document.getElementById(`dimBloque_${tipo}`);
        if (!barra) return;
        barra.classList.toggle('d-none', !hay);

        const pagina = document.querySelector(`#dimCards_${tipo} [data-bloque-pagina]`);
        if (pagina) {
            const chks = [...document.querySelectorAll(`#dimCards_${tipo} [data-bloque-chk]`)];
            pagina.checked = chks.length > 0 && chks.every(c => c.checked);
        }
        if (!hay) return;

        const plural = ASIENTOPROG_textosTabla(tipo).plural.replace(/ con .*$| vendidos$| comprados$/, '');
        barra.querySelector('[data-bloque-cont]').textContent = st.todas
            ? `Los ${st.total} ${plural} que coinciden con el filtro están seleccionados`
            : `${st.sel.size} seleccionado(s)`;
        const todas = barra.querySelector('[data-bloque-todas]');
        todas.classList.toggle('d-none', st.todas || st.total <= st.sel.size || !ASIENTOPROG_bloqueMasivoPermitido(tipo));
        todas.textContent = `Seleccionar los ${st.total} que coinciden con el filtro`;

        // Conceptos: las columnas de la tabla. Se rearma solo si cambiaron (no pierde lo elegido).
        const sel = barra.querySelector('[data-bloque-concepto]');
        const conceptos = ASIENTOPROG_bloqueConceptos(tipo);
        const firma = conceptos.map(c => c.id_asiento_tipo).join(',');
        if (sel.dataset.firma !== firma) {
            sel.dataset.firma = firma;
            sel.innerHTML = conceptos.map(c => `<option value="${c.id_asiento_tipo}">${ASIENTOPROG_esc(c.concepto)}</option>`).join('');
            sel.classList.toggle('d-none', conceptos.length <= 1);
            st.cuenta = null;
            barra.querySelector('[data-bloque-cuenta]').value = '';
        }
        barra.querySelector('[data-bloque-asignar]').disabled = !conceptos.length;
    }

    /** Selección para el servidor: claves marcadas o «todas las del filtro» (con los filtros). */
    function ASIENTOPROG_bloqueDatos(tipo) {
        const st = ASIENTOPROG_tablaEstado(tipo);
        const fd = new FormData();
        fd.append('dim', tipo);
        fd.append('tipo_asiento', (document.getElementById('tipoAsientoSelector') || {}).value || '');
        fd.append('principales', (ASIENTOPROG_principalesDe(tipo) || []).join(','));
        if (st.todas) {
            fd.append('todas', '1');
            fd.append('q', st.q || '');
            fd.append('anio', (document.getElementById(`dim_anio_${tipo}`) || {}).value || '');
            fd.append('solo_sin_cuenta', st.soloSin ? '1' : '');
        } else {
            fd.append('claves', JSON.stringify([...st.sel.keys()]));
        }
        return fd;
    }

    async function ASIENTOPROG_bloquePost(accion, fd) {
        const res = await (await fetch(`${API_PROG}/${accion}`, { method: 'POST', body: fd })).json();
        if (!res.ok) throw new Error(res.error || 'No se pudo completar la operación.');
        return res.data;
    }

    function ASIENTOPROG_bloqueError(e) {
        console.error(e);
        if (window.Swal) Swal.fire('No se pudo completar', e.message || 'Error de conexión.', 'error');
        else alert(e.message || 'Error de conexión.');
    }

    /** Tras escribir: se limpia la selección y se recarga la tabla (misma página y filtros). */
    function ASIENTOPROG_bloqueTerminar(tipo, mensaje) {
        ASIENTOPROG_bloqueLimpiar(tipo);
        if (window.Swal) Swal.fire({ icon: 'success', title: 'Listo', text: mensaje, timer: 4000, showConfirmButton: true });
        ASIENTOPROG_cargarTabla(tipo);
    }

    /**
     * Confirmación de la asignación en bloque en Proveedores: qué se le compra a cada uno, si compran
     * lo mismo (palabras en común de la mayoría) y una casilla por proveedor para quitarlo antes de
     * asignar. Los que no compran lo mismo salen primero, en amarillo. Ver
     * AsientoProgramadoService::analizarComprasProveedores().
     */
    function ASIENTOPROG_bloqueHtmlCompras(c) {
        if (!c) return '';
        const esc = ASIENTOPROG_esc;
        let aviso = '';
        if (c.sin_comun) {
            aviso = `<div class="alert alert-warning py-2 px-2 mb-2"><i class="bi bi-exclamation-triangle-fill me-1"></i>
                <b>Estos proveedores no compran lo mismo:</b> ninguna palabra de lo que se les compra se repite en la mayoría.
                Revise la lista y desmarque los que no deban llevar esta cuenta.</div>`;
        } else if (c.no_encajan) {
            aviso = `<div class="alert alert-warning py-2 px-2 mb-2 d-flex align-items-start gap-2">
                <div class="flex-grow-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>
                La mayoría compra <b>${c.comunes.map(esc).join(', ')}</b>. <b>${c.no_encajan}</b> proveedor(es) no compran nada de eso
                (en amarillo): revíselos antes de asignar.</div>
                <button type="button" class="btn btn-sm btn-outline-dark text-nowrap" data-bloque-quitar-distintos>Quitar los que no encajan</button></div>`;
        } else if (c.comunes.length) {
            aviso = `<div class="text-success mb-2"><i class="bi bi-check-circle-fill me-1"></i>Todos los proveedores con compras compran <b>${c.comunes.map(esc).join(', ')}</b>.</div>`;
        }
        const sinCompras = c.sin_compras
            ? `<div class="text-muted mb-1">${c.sin_compras} proveedor(es) sin compras registradas: no se puede saber qué venden.</div>` : '';
        const filas = c.proveedores.map(x => `
            <tr class="${x.encaja === false ? 'table-warning' : ''}">
                <td class="p-1" style="width:24px;"><input type="checkbox" class="form-check-input m-0" data-bloque-prov data-encaja="${x.encaja === false ? 0 : 1}" value="${esc(x.clave)}" checked title="Desmarque para no asignarle la cuenta"></td>
                <td class="p-1 text-nowrap">${x.encaja === false ? '<i class="bi bi-exclamation-triangle-fill text-warning me-1" title="No compra lo mismo que la mayoría"></i>' : ''}<b>${esc(x.nombre)}</b></td>
                <td class="p-1 text-muted">${x.items.length
                    ? esc(x.items.join(' · ')) + (x.total_items > x.items.length ? ` <span class="text-nowrap">· y ${x.total_items - x.items.length} ítem(s) más</span>` : '')
                    : '<i>Sin compras registradas</i>'}</td>
            </tr>`).join('');
        const total = c.con_compras + c.sin_compras;
        const mas = total > c.proveedores.length
            ? `<div class="text-muted">Se muestran ${c.proveedores.length} de ${total}; los demás se asignan igual.</div>` : '';
        return `
            <div class="fw-bold mb-1 mt-2"><i class="bi bi-bag me-1"></i>Qué se le compra a cada proveedor</div>
            ${aviso}${sinCompras}
            <div style="max-height:240px; overflow:auto;" class="border rounded">
                <table class="table table-sm mb-0 align-middle" data-sin-marca-anulado><tbody>${filas}</tbody></table>
            </div>${mas}`;
    }

    /** «Asignar»: confirmación calculada en el servidor y, al aceptar, la asignación. */
    async function ASIENTOPROG_bloqueAsignar(tipo) {
        const st = ASIENTOPROG_tablaEstado(tipo);
        const barra = document.getElementById(`dimBloque_${tipo}`);
        if (st.enCurso || !barra) return;
        const idConcepto = barra.querySelector('[data-bloque-concepto]').value;
        if (!st.cuenta) {
            if (window.Swal) Swal.fire('Falta la cuenta', 'Busque y elija la cuenta que se asignará.', 'info');
            return;
        }
        st.enCurso = true;
        const boton = barra.querySelector('[data-bloque-asignar]');
        boton.disabled = true;
        try {
            const fd = ASIENTOPROG_bloqueDatos(tipo);
            fd.append('id_asiento_tipo', idConcepto);
            fd.append('id_cuenta', st.cuenta.id);
            const p = await ASIENTOPROG_bloquePost('previsualizarAsignacionBloqueAjax', fd);
            const esc = ASIENTOPROG_esc;

            if (p.nuevas === 0 && p.distintas === 0) {
                if (window.Swal) Swal.fire('Nada que cambiar', `Las ${p.total} filas seleccionadas ya tienen ${p.cuenta} como ${p.concepto}.`, 'info');
                return;
            }
            const lista = p.lista_distintas.map(x => `<li><b>${esc(x.nombre)}</b>: ${esc(x.cuenta)}</li>`).join('');
            const html = `
                <div class="text-start small">
                    <p class="mb-2">Se asignará <b>${esc(p.cuenta)}</b> como <b>${esc(p.concepto)}</b> a <b>${p.total}</b> fila(s):</p>
                    <ul class="mb-2">
                        <li><b>${p.nuevas}</b> no tienen cuenta propia en ese concepto: se les asigna.</li>
                        ${p.iguales ? `<li><b>${p.iguales}</b> ya tienen esa misma cuenta: no cambian.</li>` : ''}
                        ${p.distintas ? `<li><b>${p.distintas}</b> ya tienen otra cuenta: <b>se dejan como están</b>.</li>` : ''}
                    </ul>
                    ${p.distintas ? `
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="checkbox" id="bloqueReemplazar">
                        <label class="form-check-label" for="bloqueReemplazar">Reemplazar también esas ${p.distintas}</label>
                    </div>
                    <details><summary>Ver cuáles y su cuenta actual</summary>
                        <ul class="mt-1" style="max-height:180px; overflow:auto;">${lista}</ul>
                        ${p.distintas > p.lista_distintas.length ? `<div class="text-muted">… y ${p.distintas - p.lista_distintas.length} más.</div>` : ''}
                    </details>` : ''}
                    ${ASIENTOPROG_bloqueHtmlCompras(p.compras)}
                    <p class="text-muted mt-2 mb-0">Se aplica a los documentos que se contabilicen desde ahora.</p>
                </div>`;
            let reemplazar = false;
            let excluir = [];
            const hayAviso = !!(p.compras && (p.compras.sin_comun || p.compras.no_encajan));
            if (window.Swal) {
                const conf = await Swal.fire({
                    title: 'Asignar cuenta en bloque', html, icon: hayAviso ? 'warning' : 'question', width: p.compras ? 820 : 620,
                    showCancelButton: true, confirmButtonText: 'Asignar', cancelButtonText: 'Cancelar',
                    didOpen: (popup) => {
                        popup.querySelector('[data-bloque-quitar-distintos]')?.addEventListener('click', () => {
                            popup.querySelectorAll('[data-bloque-prov][data-encaja="0"]').forEach(c => { c.checked = false; });
                        });
                    },
                    preConfirm: () => {
                        const popup = Swal.getPopup();
                        reemplazar = !!popup.querySelector('#bloqueReemplazar')?.checked;
                        excluir = [...popup.querySelectorAll('[data-bloque-prov]:not(:checked)')].map(c => c.value);
                        if (excluir.length && excluir.length >= p.total) {
                            Swal.showValidationMessage('Desmarcó todos los proveedores: no queda nada que asignar.');
                            return false;
                        }
                    },
                });
                if (!conf.isConfirmed) return;
            } else if (!confirm(`Asignar ${p.cuenta} a ${p.nuevas} fila(s)?`)) {
                return;
            }
            if (!reemplazar && p.nuevas === 0) {
                if (window.Swal) Swal.fire('Nada que cambiar', 'No marcó «Reemplazar» y las demás ya tienen cuenta: no se cambió nada.', 'info');
                return;
            }

            const fd2 = ASIENTOPROG_bloqueDatos(tipo);
            fd2.append('id_asiento_tipo', idConcepto);
            fd2.append('id_cuenta', st.cuenta.id);
            fd2.append('reemplazar', reemplazar ? '1' : '');
            if (excluir.length) fd2.append('excluir', JSON.stringify(excluir));
            const r = await ASIENTOPROG_bloquePost('asignarCuentaBloqueAjax', fd2);
            let msg = `Se asignó la cuenta a ${r.asignadas} fila(s).`;
            if (r.reemplazadas) msg += ` Se reemplazó en ${r.reemplazadas}.`;
            if (r.omitidas) msg += ` ${r.omitidas} se dejaron como estaban.`;
            st.cuenta = null;
            barra.querySelector('[data-bloque-cuenta]').value = '';
            ASIENTOPROG_bloqueTerminar(tipo, msg);
        } catch (e) {
            ASIENTOPROG_bloqueError(e);
        } finally {
            st.enCurso = false;
            boton.disabled = false;
        }
    }

    /** «Copiar de General» para todas las seleccionadas (solo lo que a cada una le falta). */
    async function ASIENTOPROG_bloqueCopiarGeneral(tipo) {
        const st = ASIENTOPROG_tablaEstado(tipo);
        const barra = document.getElementById(`dimBloque_${tipo}`);
        if (st.enCurso || !barra) return;
        const cuantas = st.todas ? st.total : st.sel.size;
        if (window.Swal) {
            const conf = await Swal.fire({
                title: 'Copiar de General',
                html: `A cada una de las <b>${cuantas}</b> fila(s) seleccionadas se le pondrán, como cuentas propias,
                       las de la configuración General que todavía no tenga. <b>No se cambia ninguna cuenta ya puesta.</b>`,
                icon: 'question', showCancelButton: true, confirmButtonText: 'Copiar', cancelButtonText: 'Cancelar',
            });
            if (!conf.isConfirmed) return;
        } else if (!confirm(`Copiar de General a ${cuantas} fila(s)?`)) {
            return;
        }
        st.enCurso = true;
        const boton = barra.querySelector('[data-bloque-copiar]');
        boton.disabled = true;
        try {
            const r = await ASIENTOPROG_bloquePost('copiarGeneralBloqueAjax', ASIENTOPROG_bloqueDatos(tipo));
            ASIENTOPROG_bloqueTerminar(tipo, r.cuentas
                ? `Se copiaron ${r.cuentas} cuenta(s) de General a ${r.entidades} fila(s).`
                : 'Las filas seleccionadas ya tenían todas las cuentas de General.');
        } catch (e) {
            ASIENTOPROG_bloqueError(e);
        } finally {
            st.enCurso = false;
            boton.disabled = false;
        }
    }

    function ASIENTOPROG_tarjetasDim(tipo, filas) {
        const conceptos = (window.CONCEPTOS_CONFIGURADOS || []);
        // Clave de agrupación: el id de la entidad (o su nombre en los ítems de compra, que no
        // tienen id). Nunca el nombre a secas: dos entidades distintas pueden llamarse igual.
        const claveEnt = (f) => `${f.id_referencia != null ? f.id_referencia : ''}|${f.id_referencia == null ? (f.dimension_nombre || '') : ''}`;
        const esIvaFila = (f) => parseInt(f.id_asiento_tipo) === 0 && f.codigo_tarifa_iva != null;

        const grupos = new Map();

        // Entidad recién agregada con el buscador: todavía no tiene ninguna cuenta, así que el
        // backend no la devuelve. Se antepone aquí para que su ficha exista y se pueda llenar.
        const nueva = ASIENTOPROG_dimNueva[tipo];
        if (nueva) {
            grupos.set(`nueva:${nueva.id}`, { nombre: nueva.nombre, filas: [], refId: nueva.id, esNueva: true });
        }

        filas.forEach(f => {
            const k = claveEnt(f);
            // Si la entidad recién agregada ya tenía reglas, es la misma ficha: no duplicarla.
            const kNueva = nueva ? `nueva:${nueva.id}` : null;
            const mismaQueNueva = nueva && String(nueva.id) === String(ASIENTOPROG_esItemCompra(tipo) ? f.dimension_nombre : f.id_referencia);
            const clave = mismaQueNueva ? kNueva : k;
            if (!grupos.has(clave)) grupos.set(clave, { nombre: f.dimension_nombre || '(sin nombre)', filas: [] });
            grupos.get(clave).filas.push(f);
            if (mismaQueNueva) grupos.get(clave).nombre = f.dimension_nombre || nueva.nombre;
        });

        // Fila EDITABLE de un concepto dentro de la tarjeta (ver ASIENTOPROG_htmlLineaConcepto).
        const lineaConcepto = (c, propia, idx, extra = false) => ASIENTOPROG_htmlLineaConcepto(tipo, c, propia, idx, { extra });
        const columna = (titulo, fondo, color, icono, filasHtml, clases = '') => `
            <div class="col-6 ${clases}">
                <div class="fw-bold small mb-1 px-2 py-1 rounded" style="background:${fondo}; color:${color};">
                    <i class="bi ${icono} me-1"></i>${titulo}
                </div>
                ${filasHtml || '<div class="small text-muted py-1">—</div>'}
            </div>`;

        let html = '';
        let indice = 0;   // sufijo de los ids de los paneles plegables (únicos por dimensión)
        grupos.forEach(g => {
            const idx = indice;
            // Regla propia de la entidad para un concepto (el IVA se cruza por tarifa, no por id)
            const propiaDe = (c) => parseInt(c.id_asiento_tipo) > 0
                ? g.filas.find(f => parseInt(f.id_asiento_tipo) === parseInt(c.id_asiento_tipo))
                : g.filas.find(f => esIvaFila(f) && String(f.codigo_tarifa_iva) === String(c.id_referencia));

            const faltantes = conceptos.filter(c => !c.id_cuenta && !propiaDe(c) && !c.respaldo_concepto);   // ni aquí ni en General (un opcional nunca falta: va a su respaldo)
            const heredados = conceptos.filter(c => c.id_cuenta && !propiaDe(c)).length;

            const esDebe = (x) => ((x.debe_haber || 'debe') + '').toLowerCase() === 'debe';

            // Vista resumida: solo los conceptos principales de la dimensión en este tipo de asiento
            // (ASIENTOPROG_CONCEPTOS_PRINCIPALES), más los que ya tienen cuenta propia o no tienen
            // cuenta en ningún lado. El resto se despliega con «Mostrar las demás cuentas».
            const principales = ASIENTOPROG_principalesDe(tipo);
            const esExtra = (c) => !!principales && !principales.includes(c.codigo)
                && !propiaDe(c) && !faltantes.includes(c);
            const extras = principales ? conceptos.filter(esExtra).length : 0;
            const compacta = extras > 0 && !ASIENTOPROG_dimExpandidas.has(`${tipo}|${g.refId ?? (g.filas[0] ? g.filas[0].id_referencia : '')}`);
            const colClases = (lado) => {
                if (!extras) return '';
                const delLado = conceptos.filter(c => (lado === 'debe') === esDebe(c));
                return delLado.length && delLado.every(esExtra) ? 'cc-col-extra' : 'cc-col-principal';
            };
            const filasDe = (lado) => conceptos
                .filter(c => (lado === 'debe') === esDebe(c))
                .map(c => lineaConcepto(c, propiaDe(c), idx, esExtra(c)))
                .join('');

            // Sin la configuración General cargada no hay con qué comparar: se omite el estado en
            // vez de afirmar "completa" sin saberlo.
            const estado = !conceptos.length
                ? ''
                : (faltantes.length
                    ? `<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 small" title="Conceptos sin cuenta ni en esta ficha ni en la configuración General">faltan ${faltantes.length}</span>`
                    : '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 small" title="Ningún concepto queda sin cuenta: los que no están aquí los cubre la configuración General"><i class="bi bi-check2 me-1"></i>completa</span>');

            // Una entidad por fila, plegable. TODAS arrancan encogidas: el badge de estado de la
            // cabecera ya dice si a esa entidad le falta alguna cuenta, así que no hace falta
            // abrirlas para detectarlo.
            const idPanel = `dimAcc_${tipo}_${idx}`;

            // Clave de la entidad para guardar/eliminar: id numérico, salvo en los ítems de compra,
            // cuya regla se identifica por el NOMBRE (referencia_texto).
            const refId    = g.filas.length ? (g.filas[0].id_referencia ?? '') : (g.refId ?? '');
            const refTexto = ASIENTOPROG_esItemCompra(tipo) ? g.nombre : '';

            html += `
            <div class="col-12" data-dim-card="${idx}" data-ref-id="${ASIENTOPROG_esc(String(refId ?? ''))}" data-ref-texto="${ASIENTOPROG_esc(refTexto)}"
                 data-buscar="${ASIENTOPROG_esc(ASIENTOPROG_normBuscar(g.nombre))}" data-faltan="${faltantes.length ? '1' : '0'}"${g.esNueva ? ' data-nueva="1"' : ''}>
                <div class="card border">
                    <div class="card-header bg-white p-0 d-flex align-items-center">
                        <button class="btn btn-link flex-grow-1 d-flex justify-content-between align-items-center gap-2 py-2 px-3 text-decoration-none shadow-none collapsed"
                                type="button" data-bs-toggle="collapse" data-bs-target="#${idPanel}"
                                aria-expanded="false" aria-controls="${idPanel}">
                            <span class="fw-bold text-dark text-truncate" title="${ASIENTOPROG_esc(g.nombre)}">${ASIENTOPROG_esc(g.nombre)}</span>
                            <span class="d-flex align-items-center gap-1 text-nowrap">
                                <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 small">${g.filas.length} cuenta(s)</span>
                                ${estado}
                                <i class="bi bi-chevron-down text-muted small ms-1"></i>
                            </span>
                        </button>
                        <button type="button" class="btn btn-link text-danger px-3 border-0 shadow-none${g.filas.length ? '' : ' invisible'}"
                                onclick="ASIENTOPROG_eliminarConfiguracionEntidad('${tipo}', ${idx})"
                                title="Eliminar toda la configuración de esta ficha">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                    <div id="${idPanel}" class="collapse">
                        <div class="card-body p-2 border-top${compacta ? ' cc-compacta' : ''}">
                            <div class="row g-2">
                                ${columna('Debe',  '#E6F1FB', '#0C447C', 'bi-arrow-down-right', filasDe('debe'), colClases('debe'))}
                                ${columna('Haber', '#FAEEDA', '#633806', 'bi-arrow-up-right',   filasDe('haber'), colClases('haber'))}
                            </div>
                            ${extras ? `<button type="button" class="btn btn-link btn-sm p-0 mt-1 text-decoration-none" style="font-size:.78rem;"
                                    onclick="ASIENTOPROG_alternarExtras(this, '${tipo}', '${ASIENTOPROG_esc(String(refId ?? ''))}', ${extras})">
                                ${compacta ? `<i class="bi bi-chevron-down me-1"></i>Mostrar las demás cuentas (${extras})` : '<i class="bi bi-chevron-up me-1"></i>Ocultar las demás cuentas'}
                            </button>` : ''}
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-2">
                                <span class="small text-muted">
                                    ${heredados ? `<i class="bi bi-info-circle me-1"></i>Otros ${heredados} concepto(s) usan la cuenta de la configuración General.` : ''}
                                </span>
                                <span class="d-flex gap-1 flex-wrap">
                                    ${tipo === 'proveedor' ? `<button type="button" class="btn btn-outline-primary btn-sm py-0" style="font-size:.75rem;"
                                            onclick="ASIENTOPROG_abrirModalItemsTarjeta('${tipo}', ${idx})">
                                        <i class="bi bi-box-seam me-1"></i>Detalle de compras o servicios de este proveedor
                                    </button>` : ''}
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0" style="font-size:.75rem;"
                                            onclick="ASIENTOPROG_copiarDeGeneral('${tipo}', ${idx})">
                                        <i class="bi bi-clipboard-check me-1"></i>Copiar cuentas de General
                                    </button>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>`;
            indice++;
        });

        return html;
    }

    /**
     * Vincula el comportamiento autocomplete a los buscadores de la dimensión.
     */
    function ASIENTOPROG_vincularDimAutocomplete(tipo) {
        const searchInput = document.getElementById(`dim_search_${tipo}`);
        const hiddenInput = document.getElementById(`dim_id_${tipo}`);
        const sugDiv = document.getElementById(`dim_sug_${tipo}`);

        if (searchInput && !searchInput.dataset.autocompleteBound) {
            searchInput.dataset.autocompleteBound = "true";

            // Autocomplete de Entidad (Cliente, Proveedor, Producto, Categoría, Marca) por texto.
            // La lista completa con ✓ de configurados se ofrece aparte, en el modal de cada dimensión.
            searchInput.addEventListener('input', function () {
                const q = searchInput.value.trim();
                if (q === '') {
                    hiddenInput.value = '';
                    sugDiv.style.display = 'none';
                    const cont = document.getElementById(`dim_faltantes_${tipo}`);
                    if (cont) cont.innerHTML = '';
                    return;
                }
                if (q.length < 2) {
                    sugDiv.style.display = 'none';
                    return;
                }

                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(async () => {
                    try {
                        // Compras + producto → buscar ÍTEMS de compra; la clave de la regla es el nombre (texto).
                        if (ASIENTOPROG_esItemCompra(tipo)) {
                            // El autocompletado respeta el mismo año que el listado, para no ofrecer
                            // ítems fuera del período que el usuario está revisando.
                            const selAnioItem = document.getElementById('dim_anio_producto');
                            const anioItem = selAnioItem ? (selAnioItem.value || '') : '';
                            const ri = await fetch(`${API_PROG}/getItemsComprasAjax?q=${encodeURIComponent(q)}`
                                + (anioItem ? `&anio=${encodeURIComponent(anioItem)}` : ''));
                            const resi = await ri.json();
                            const items = (resi.ok && resi.data) ? resi.data : [];
                            sugDiv.innerHTML = '';
                            if (items.length > 0) {
                                items.slice(0, 60).forEach(it => {
                                    const btn = document.createElement('button');
                                    btn.type = 'button';
                                    btn.className = 'list-group-item list-group-item-action py-1 px-2 border-0 small text-dark bg-white d-flex justify-content-between align-items-center';
                                    const badge = (it.configurado == 1)
                                        ? '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 ms-2"><i class="bi bi-check-circle-fill"></i></span>'
                                        : (it.homologado == 1 ? '<span class="badge bg-secondary bg-opacity-10 text-secondary ms-2">homol.</span>' : '');
                                    const safe = (it.descripcion || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                                    btn.innerHTML = `<span>${safe}</span>${badge}`;
                                    btn.addEventListener('click', () => {
                                        searchInput.value = it.descripcion;
                                        hiddenInput.value = it.descripcion; // clave = nombre del ítem
                                        sugDiv.style.display = 'none';
                                        ASIENTOPROG_mostrarFaltantesEntidad(tipo);
                                    });
                                    sugDiv.appendChild(btn);
                                });
                                sugDiv.style.display = 'block';
                                activeDropdown = sugDiv;
                            } else {
                                sugDiv.style.display = 'none';
                            }
                            return;
                        }

                        const r = await fetch(`${API_PROG}/searchEntidadesAjax?tipo=${tipo}&q=${encodeURIComponent(q)}`);
                        const res = await r.json();

                        sugDiv.innerHTML = '';
                        if (res.length > 0) {
                            res.forEach(item => {
                                const btn = document.createElement('button');
                                btn.type = 'button';
                                btn.className = 'list-group-item list-group-item-action py-1 px-2 border-0 small text-dark bg-white';
                                btn.textContent = item.text + (item.identificacion ? ` (${item.identificacion})` : '');
                                btn.addEventListener('click', () => {
                                    searchInput.value = item.text;
                                    hiddenInput.value = item.id;
                                    sugDiv.style.display = 'none';
                                    ASIENTOPROG_mostrarFaltantesEntidad(tipo);
                                });
                                sugDiv.appendChild(btn);
                            });
                            sugDiv.style.display = 'block';
                            activeDropdown = sugDiv;
                        } else {
                            sugDiv.style.display = 'none';
                        }
                    } catch (e) {
                        console.error(e);
                    }
                }, 300);
            });
        }

        // Las cuentas ya no se escriben en este formulario (solo elige la entidad): cada concepto
        // se edita dentro de su tarjeta y se guarda al vuelo — ver ASIENTOPROG_vincularCuentasTarjetas.
    }

    /**
     * Agrega asíncronamente una nueva regla de dimensión.
     */
    /**
     * Copia a UNA ficha las cuentas que la configuración General ya tiene resueltas, guardándolas
     * al vuelo como reglas propias de esa entidad. Sirve para partir de la base y ajustar solo lo
     * que cambie. Los conceptos que ya tienen cuenta propia en la ficha no se tocan.
     */
    window.ASIENTOPROG_copiarDeGeneral = async function (tipo, idx) {
        const selTipo = document.getElementById('tipoAsientoSelector');
        const tipoAsiento = selTipo ? selTipo.value : '';
        const ref = ASIENTOPROG_refDeTarjeta(tipo, idx);
        if (!tipoAsiento || !ref) return;

        // Releer la configuración General MÁS RECIENTE (puede haber cambiado en esta sesión sin
        // recargar la página). Así se copian también las cuentas recién asignadas en General.
        let conceptos = window.CONCEPTOS_CONFIGURADOS || [];
        try {
            const res = await (await fetch(`${API_PROG}/cargarConfiguracionAjax?tipo_asiento=${tipoAsiento}`)).json();
            if (res.ok && Array.isArray(res.data)) {
                conceptos = res.data;
                window.CONCEPTOS_CONFIGURADOS = res.data;
            }
        } catch (e) { /* fallback: usar lo que ya está en memoria */ }

        const card = document.querySelector(`#dimCards_${tipo} [data-dim-card="${idx}"]`);
        if (!card) return;

        const esConceptoValido = (c) => parseInt(c.id_asiento_tipo) > 0 || ASIENTOPROG_esConceptoIva(c);
        const aplicables = conceptos.filter(c => esConceptoValido(c) && c.id_cuenta);
        const sinCuenta  = conceptos.filter(c => esConceptoValido(c) && !c.id_cuenta && !c.respaldo_concepto).length;   // los opcionales no cuentan: van a su respaldo

        let copiadas = 0;
        for (const item of aplicables) {
            const input = document.getElementById(`dimc_${tipo}_${idx}_${ASIENTOPROG_dimKey(item)}`);
            if (!input || input.dataset.regla) continue;   // ya tiene cuenta propia: no se pisa

            const fd = new FormData();
            fd.append('id_asiento_tipo', item.id_asiento_tipo.toString());
            fd.append('id_cuenta', item.id_cuenta);
            fd.append('tipo_asiento', tipoAsiento);
            if (ASIENTOPROG_esConceptoIva(item)) fd.append('codigo_tarifa_iva', item.id_referencia.toString());
            if (ASIENTOPROG_esItemCompra(tipo)) {
                fd.append('tipo_referencia', 'item_compra');
                fd.append('referencia_texto', ref.texto || ref.id);
            } else {
                fd.append('tipo_referencia', tipo);
                fd.append('id_referencia', ref.id);
            }
            try {
                const res = await (await fetch(`${API_PROG}/guardarReglaDimensionAjax`, { method: 'POST', body: fd })).json();
                if (res.ok) copiadas++;
            } catch (e) { console.error(e); }
        }

        let msg;
        if (copiadas === 0) {
            msg = 'No había cuentas de General que copiar (o esta ficha ya las tiene todas).';
        } else {
            msg = `Se copiaron ${copiadas} cuenta(s) de General.`;
            if (sinCuenta > 0) msg += ` (${sinCuenta} concepto(s) siguen sin cuenta en General: configúrelos allí.)`;
        }
        if (window.Swal) {
            Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 2600, timerProgressBar: true })
                .fire({ icon: copiadas > 0 ? 'success' : 'info', title: msg });
        }

        if (copiadas > 0) {
            delete ASIENTOPROG_dimNueva[tipo];
            ASIENTOPROG_cargarDim(tipo, idx);
        }
    };

    // ── Sugerencias de «Reglas por Proveedores» ──────────────────────────────────────────────
    // Proveedores sin cuentas propias que compran los mismos ítems que un proveedor ya configurado
    // (p. ej. gasolineras que venden «EXTRA»): «Asignar» le copia todas las cuentas de ese proveedor.
    let ASIENTOPROG_sugProv = [];
    // Cuentas propias de cada proveedor candidato ({id_proveedor: [{concepto, cuenta_codigo, cuenta_nombre}]})
    // y el candidato elegido por destino cuando el usuario cambia el sugerido ({id_destino: id_origen}).
    let ASIENTOPROG_sugCuentas = {};
    const ASIENTOPROG_sugElegido = {};

    const ASIENTOPROG_anioProveedor = () => (document.getElementById('dim_anio_proveedor') || {}).value || '';

    /** Candidatos de una sugerencia (el sugerido primero) y el que está elegido ahora. */
    function ASIENTOPROG_sugOpciones(s) {
        return (Array.isArray(s.opciones) && s.opciones.length)
            ? s.opciones
            : [{ id_origen: s.id_origen, origen: s.origen, comunes: s.comunes, cuentas: s.cuentas_origen, ejemplos: s.ejemplos || [] }];
    }
    function ASIENTOPROG_sugOpcionActual(s) {
        const ops = ASIENTOPROG_sugOpciones(s);
        const elegido = ASIENTOPROG_sugElegido[s.id_destino];
        return ops.find(o => String(o.id_origen) === String(elegido)) || ops[0];
    }

    async function ASIENTOPROG_fetchSugerenciasProveedor() {
        const anio = ASIENTOPROG_anioProveedor();
        const res = await (await fetch(`${API_PROG}/getSugerenciasProveedorAjax?anio=${encodeURIComponent(anio)}`)).json();
        if (!res.ok) throw new Error(res.error || 'No se pudieron calcular las sugerencias.');
        ASIENTOPROG_sugProv = Array.isArray(res.data) ? res.data : [];
        ASIENTOPROG_sugCuentas = res.cuentas || {};
        const badge = document.getElementById('sugProvContador');
        if (badge) {
            badge.textContent = ASIENTOPROG_sugProv.length;
            badge.classList.toggle('d-none', ASIENTOPROG_sugProv.length === 0);
        }
        return ASIENTOPROG_sugProv;
    }

    /** Solo actualiza el contador del botón (al abrir la sección de proveedores). */
    window.ASIENTOPROG_contarSugerenciasProveedor = function () {
        ASIENTOPROG_fetchSugerenciasProveedor().catch(() => { /* el contador es opcional */ });
    };

    /** Texto en el que busca el filtro: destino, todos los candidatos, sus ítems y sus cuentas. */
    function ASIENTOPROG_sugTextoFiltro(s) {
        const partes = [s.destino, s.destino_identificacion];
        ASIENTOPROG_sugOpciones(s).forEach(o => {
            partes.push(o.origen, ...(o.ejemplos || []));
            (ASIENTOPROG_sugCuentas[o.id_origen] || []).forEach(c => partes.push(c.concepto, c.cuenta_codigo, c.cuenta_nombre));
        });
        return partes.join(' ').toLowerCase();
    }

    function ASIENTOPROG_sugVisibles() {
        const filtro = ((document.getElementById('sugProvFiltro') || {}).value || '').trim().toLowerCase();
        return ASIENTOPROG_sugProv.filter(s => !filtro || ASIENTOPROG_sugTextoFiltro(s).includes(filtro));
    }

    /**
     * Una sugerencia: a quién se le asignan cuentas, POR QUÉ (cuántos ítems compra igual que el
     * proveedor de origen y cuáles) y QUÉ cuentas tiene ese proveedor (las que se copiarán).
     * Si hay otros proveedores configurados que también comparten ítems, se puede elegir de cuál copiar.
     */
    function ASIENTOPROG_htmlSugerencia(s) {
        const esc = ASIENTOPROG_esc;
        const ops = ASIENTOPROG_sugOpciones(s);
        const op = ASIENTOPROG_sugOpcionActual(s);
        const comunes = Number(op.comunes) || 0;
        const total = Number(s.items_destino) || 0;
        const pct = total > 0 ? Math.round(comunes * 100 / total) : 0;
        const colorPct = pct >= 70 ? 'success' : (pct >= 40 ? 'warning' : 'secondary');

        const ejemplos = op.ejemplos || [];
        const VISIBLES = 8;
        const badge = e => `<span class="badge bg-light text-dark border fw-normal me-1 mb-1">${esc(e)}</span>`;
        const resto = ejemplos.slice(VISIBLES);
        const noListados = comunes - ejemplos.length;
        const htmlItems = ejemplos.slice(0, VISIBLES).map(badge).join('')
            + (resto.length
                ? `<span class="d-none" data-sug-resto>${resto.map(badge).join('')}</span>`
                  + `<a href="#" class="small text-decoration-none" data-sug-vermas>ver ${resto.length} más</a>`
                : '')
            + (noListados > 0 ? ` <span class="text-muted">(+${noListados} sin listar)</span>` : '');

        const selector = ops.length > 1
            ? `<select class="form-select form-select-sm d-inline-block w-auto ms-1" data-sug-origen="${s.id_destino}" title="Otros proveedores configurados que también comparten ítems con este">
                   ${ops.map((o, i) => `<option value="${o.id_origen}" ${String(o.id_origen) === String(op.id_origen) ? 'selected' : ''}>${esc(o.origen)} — ${esc(o.comunes)} ítem(s) en común${i === 0 ? ' (sugerido)' : ''}</option>`).join('')}
               </select>`
            : `<b class="text-success">${esc(op.origen)}</b>`;
        const masOpciones = Number(s.alternativas) > ops.length - 1
            ? ` <span class="text-muted">(se muestran los ${ops.length} que más comparten)</span>` : '';

        const cuentas = ASIENTOPROG_sugCuentas[op.id_origen] || [];
        const filasCuentas = cuentas.length
            ? cuentas.map(c => `<tr>
                    <td class="text-muted text-nowrap pe-2">${esc(String(c.concepto || '').charAt(0).toUpperCase() + String(c.concepto || '').slice(1))}</td>
                    <td>${c.cuenta_codigo
                        ? `<span class="font-monospace">${esc(c.cuenta_codigo)}</span> - ${esc(c.cuenta_nombre || '')}`
                        : '<span class="text-danger"><i class="bi bi-exclamation-triangle me-1"></i>Cuenta eliminada del plan</span>'}</td>
                </tr>`).join('')
            : `<tr><td class="text-muted">No se pudieron leer las cuentas de este proveedor.</td></tr>`;

        return `<div class="list-group-item px-2 py-2" data-sug-destino="${s.id_destino}">
            <div class="d-flex align-items-start gap-2">
                <div class="flex-grow-1" style="min-width:0;">
                    <div class="fw-bold text-dark text-truncate">${esc(s.destino)}
                        <span class="text-muted fw-normal">${esc(s.destino_identificacion || '')}</span></div>
                    <div class="text-muted mt-1">
                        <i class="bi bi-arrow-return-right me-1"></i>copiar las cuentas de ${selector}${masOpciones}
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-outline-success text-nowrap" data-sug-asignar="${s.id_destino}">
                    <i class="bi bi-check2 me-1"></i> Asignar
                </button>
            </div>
            <div class="mt-2 ps-3 border-start border-2">
                <div class="mb-1">
                    <i class="bi bi-question-circle me-1 text-primary"></i><b>Por qué:</b>
                    compra <b>${esc(comunes)}</b> de sus <b>${esc(total)}</b> ítem(s) igual que ${esc(op.origen)}
                    <span class="badge bg-${colorPct} bg-opacity-10 text-${colorPct} border border-${colorPct} border-opacity-25">${pct}% de coincidencia</span>
                </div>
                <div class="mb-2">${htmlItems}</div>
                <div class="mb-1"><i class="bi bi-journal-bookmark me-1 text-success"></i><b>Cuentas de ${esc(op.origen)}</b>
                    <span class="text-muted">(se copiarán ${esc(cuentas.length || op.cuentas || 0)}):</span></div>
                <table class="table table-sm table-borderless mb-0 small"><tbody>${filasCuentas}</tbody></table>
            </div>
        </div>`;
    }

    function ASIENTOPROG_pintarSugerenciasProveedor() {
        const lista = document.getElementById('sugProvLista');
        const btnTodas = document.getElementById('sugProvAsignarTodas');
        if (!lista) return;
        const visibles = ASIENTOPROG_sugVisibles();

        if (!visibles.length) {
            lista.innerHTML = `<div class="text-muted text-center py-3"><i class="bi bi-info-circle me-1"></i> ${ASIENTOPROG_sugProv.length
                ? 'Ninguna sugerencia coincide con el filtro.'
                : 'No hay sugerencias: ningún proveedor sin cuentas compra lo mismo que un proveedor ya configurado.'}</div>`;
            btnTodas?.classList.add('d-none');
            return;
        }

        lista.innerHTML = visibles.map(ASIENTOPROG_htmlSugerencia).join('');
        if (btnTodas) {
            btnTodas.classList.toggle('d-none', visibles.length < 2);
            btnTodas.innerHTML = `<i class="bi bi-check2-all me-1"></i> Asignar las visibles (${visibles.length})`;
        }
    }

    async function ASIENTOPROG_asignarSugerencia(sug) {
        const fd = new FormData();
        fd.append('id_origen', ASIENTOPROG_sugOpcionActual(sug).id_origen);
        fd.append('id_destino', sug.id_destino);
        const res = await (await fetch(`${API_PROG}/copiarReglasProveedorAjax`, { method: 'POST', body: fd })).json();
        if (!res.ok) throw new Error(res.error || 'No se pudieron copiar las cuentas.');
        ASIENTOPROG_sugProv = ASIENTOPROG_sugProv.filter(s => s.id_destino !== sug.id_destino);
        return res.copiadas || 0;
    }

    function ASIENTOPROG_toastSug(icon, title) {
        if (window.Swal) {
            Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 3000, timerProgressBar: true })
                .fire({ icon, title });
        }
    }

    /** Tras asignar: repinta el modal, el contador y las tarjetas de proveedores. */
    function ASIENTOPROG_trasAsignarSugerencias() {
        ASIENTOPROG_pintarSugerenciasProveedor();
        const badge = document.getElementById('sugProvContador');
        if (badge) {
            badge.textContent = ASIENTOPROG_sugProv.length;
            badge.classList.toggle('d-none', ASIENTOPROG_sugProv.length === 0);
        }
        delete ASIENTOPROG_dimNueva['proveedor'];
        ASIENTOPROG_cargarDim('proveedor');
    }

    window.ASIENTOPROG_abrirSugerenciasProveedor = async function () {
        const modalEl = document.getElementById('modalSugerenciasProveedor');
        const lista = document.getElementById('sugProvLista');
        if (!modalEl || !lista) return;

        const anio = ASIENTOPROG_anioProveedor();
        const spanAnio = document.getElementById('sugProvAnio');
        if (spanAnio) {
            spanAnio.innerHTML = anio
                ? `<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 ms-1">compras ${ASIENTOPROG_esc(anio)}</span>`
                : '';
        }

        if (!modalEl.dataset.iniciado) {
            modalEl.dataset.iniciado = '1';
            document.getElementById('sugProvFiltro')?.addEventListener('input', ASIENTOPROG_pintarSugerenciasProveedor);

            // Elegir otro proveedor de origen: repinta solo esa sugerencia (su porqué y sus cuentas).
            lista.addEventListener('change', (e) => {
                const sel = e.target.closest('[data-sug-origen]');
                if (!sel) return;
                const sug = ASIENTOPROG_sugProv.find(s => String(s.id_destino) === sel.dataset.sugOrigen);
                const item = sel.closest('[data-sug-destino]');
                if (!sug || !item) return;
                ASIENTOPROG_sugElegido[sug.id_destino] = sel.value;
                item.outerHTML = ASIENTOPROG_htmlSugerencia(sug);
            });

            lista.addEventListener('click', async (e) => {
                const verMas = e.target.closest('[data-sug-vermas]');
                if (verMas) {
                    e.preventDefault();
                    verMas.previousElementSibling?.classList.remove('d-none');
                    verMas.remove();
                    return;
                }
                const btn = e.target.closest('[data-sug-asignar]');
                if (!btn) return;
                const sug = ASIENTOPROG_sugProv.find(s => String(s.id_destino) === btn.dataset.sugAsignar);
                if (!sug) return;
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
                try {
                    const n = await ASIENTOPROG_asignarSugerencia(sug);
                    ASIENTOPROG_toastSug('success', `${sug.destino}: se copiaron ${n} cuenta(s) de ${ASIENTOPROG_sugOpcionActual(sug).origen}.`);
                    ASIENTOPROG_trasAsignarSugerencias();
                } catch (err) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="bi bi-check2 me-1"></i> Asignar';
                    if (window.Swal) Swal.fire('Atención', err.message, 'warning');
                }
            });

            document.getElementById('sugProvAsignarTodas')?.addEventListener('click', async (e) => {
                const visibles = ASIENTOPROG_sugVisibles();
                if (!visibles.length) return;
                if (window.Swal) {
                    const ok = await Swal.fire({
                        icon: 'question',
                        title: 'Asignar sugerencias',
                        html: `Se copiarán las cuentas sugeridas a <b>${visibles.length}</b> proveedor(es).<br>Revise antes la lista: cada uno queda con las cuentas del proveedor indicado.`,
                        showCancelButton: true,
                        confirmButtonText: 'Sí, asignar',
                        cancelButtonText: 'Cancelar',
                    });
                    if (!ok.isConfirmed) return;
                }
                const boton = e.currentTarget;
                boton.disabled = true;
                let hechos = 0;
                const fallos = [];
                for (const sug of visibles) {
                    try { await ASIENTOPROG_asignarSugerencia(sug); hechos++; }
                    catch (err) { fallos.push(`${sug.destino}: ${err.message}`); }
                }
                boton.disabled = false;
                ASIENTOPROG_trasAsignarSugerencias();
                if (fallos.length && window.Swal) {
                    Swal.fire('Asignación parcial', `Se asignaron ${hechos}. No se pudo en ${fallos.length}:<br><small>${fallos.map(ASIENTOPROG_esc).join('<br>')}</small>`, 'warning');
                } else {
                    ASIENTOPROG_toastSug('success', `Se asignaron cuentas a ${hechos} proveedor(es).`);
                }
            });
        }

        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        lista.innerHTML = '<div class="text-muted small py-3 text-center"><span class="spinner-border spinner-border-sm me-1"></span> Buscando proveedores que compran lo mismo...</div>';
        try {
            await ASIENTOPROG_fetchSugerenciasProveedor();
            ASIENTOPROG_pintarSugerenciasProveedor();
        } catch (err) {
            lista.innerHTML = `<div class="text-danger text-center py-3">${ASIENTOPROG_esc(err.message)}</div>`;
        }
    };

    // Etiquetas para el título del modal de lista, según la dimensión.
    const ETIQUETA_ENTIDAD = {
        cliente:   'Clientes con ventas',
        proveedor: 'Proveedores con compras',
        producto:  'Productos con movimientos',
        categoria: 'Categorías',
        marca:     'Marcas',
        empleado:  'Empleados activos'
    };

    /**
     * Abre un modal con la lista de entidades de la dimensión (cliente/proveedor/producto/categoría/
     * marca), marcando con ✓ las que ya tienen cuentas. Al hacer clic, la selecciona y cierra el modal.
     */
    window.ASIENTOPROG_abrirModalEntidades = async function (tipo) {
        const modalEl  = document.getElementById('modalProveedoresCompras');
        const lista    = document.getElementById('modalProvLista');
        const buscador = document.getElementById('modalProvSearch');
        const titulo   = document.getElementById('modalEntidadesTitulo');
        if (!modalEl || !lista) return;

        // Para producto, el listado depende del módulo: en compras son los productos HOMOLOGADOS
        // (los ítems de compra son texto libre y entran al catálogo vía homologación); en ventas, los vendidos.
        const tipoAsiento = (document.getElementById('tipoAsientoSelector') || {}).value || '';
        const modulo = ASIENTOPROG_moduloDeDimension(tipo, tipoAsiento);
        let etiqueta = ETIQUETA_ENTIDAD[tipo] || 'Entidades';
        if (tipo === 'producto') etiqueta = (modulo === 'compras') ? 'Productos homologados (compras)' : 'Productos vendidos';

        // El listado respeta el año elegido en el selector de la dimensión (si lo hay y no es "Todos").
        const selAnio = document.getElementById(`dim_anio_${tipo}`);
        const anio = selAnio ? (selAnio.value || '') : '';

        if (titulo) {
            titulo.innerHTML = `<i class="bi bi-card-list me-1 text-primary"></i> ${etiqueta}`
                + (anio ? ` <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 ms-1">${anio}</span>` : '');
        }
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        lista.innerHTML = '<div class="text-muted small py-3 text-center"><span class="spinner-border spinner-border-sm me-1"></span> Cargando...</div>';

        // En compras, la regla por producto se basa en los ÍTEMS de las compras (texto libre), no en
        // el catálogo. El modal los lista con una columna que indica si están homologados (informativa).
        if (tipo === 'producto' && modulo === 'compras') {
            if (titulo) {
                titulo.innerHTML = '<i class="bi bi-card-list me-1 text-primary"></i> Ítems de compras'
                    + (anio ? ` <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 ms-1">${anio}</span>` : '');
            }
            const esc = (s) => (s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            let items = [];
            const pintarItems = (arr) => {
                lista.innerHTML = '';
                if (!arr.length) {
                    lista.innerHTML = `<div class="text-muted small py-3 text-center">Sin ítems${anio ? ` en ${anio}` : ''}.</div>`;
                    return;
                }
                arr.forEach(it => {
                    const row = document.createElement('button');
                    row.type = 'button';
                    row.className = 'list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2 gap-2';
                    const cfg = (it.configurado == 1)
                        ? '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25"><i class="bi bi-check-circle-fill me-1"></i>con cuentas</span>'
                        : '';
                    const homol = (it.homologado == 1)
                        ? '<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25">Homologado</span>'
                        : '<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25">Sin homologar</span>';
                    row.innerHTML = `<span class="small text-truncate" title="${esc(it.descripcion)}">${esc(it.descripcion)}</span><span class="text-nowrap d-flex gap-1">${cfg}${homol}</span>`;
                    row.addEventListener('click', () => {
                        const s = document.getElementById('dim_search_producto');
                        const h = document.getElementById('dim_id_producto');
                        if (s) { s.value = it.descripcion; s.classList.remove('is-invalid', 'border-danger'); }
                        if (h) h.value = it.descripcion; // clave de la regla = nombre del ítem
                        bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                        ASIENTOPROG_mostrarFaltantesEntidad('producto');
                    });
                    lista.appendChild(row);
                });
            };
            try {
                const r = await fetch(`${API_PROG}/getItemsComprasAjax${anio ? `?anio=${encodeURIComponent(anio)}` : ''}`);
                const res = await r.json();
                items = (res.ok && res.data) ? res.data : [];
                // Primero los ítems que aún no tienen cuentas asignadas (sort estable).
                items.sort((a, b) => (a.configurado == 1 ? 1 : 0) - (b.configurado == 1 ? 1 : 0));
                pintarItems(items);
            } catch (e) {
                lista.innerHTML = '<div class="text-danger small py-3 text-center">Error al cargar ítems.</div>';
            }
            if (buscador) {
                buscador.value = '';
                buscador.oninput = () => {
                    const q = buscador.value.trim().toLowerCase();
                    pintarItems(items.filter(it => (it.descripcion || '').toLowerCase().includes(q)));
                };
            }
            return;
        }

        let datos = [];
        const pintar = (arr) => {
            lista.innerHTML = '';
            if (!arr.length) {
                lista.innerHTML = `<div class="text-muted small py-3 text-center">Sin resultados${anio ? ` en ${anio}` : ''}.</div>`;
                return;
            }
            arr.forEach(p => {
                const a = document.createElement('button');
                a.type = 'button';
                a.className = 'list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2';
                const cfg = (p.configurado == 1) ? '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25"><i class="bi bi-check-circle-fill me-1"></i>con cuentas</span>' : '';
                a.innerHTML = `<span>${(p.nombre || '')}${p.identificacion ? ` <span class="text-muted">(${p.identificacion})</span>` : ''}</span>${cfg}`;
                a.addEventListener('click', () => {
                    const s = document.getElementById(`dim_search_${tipo}`);
                    const h = document.getElementById(`dim_id_${tipo}`);
                    if (s) { s.value = p.nombre; s.classList.remove('is-invalid', 'border-danger'); }
                    if (h) h.value = p.id;
                    bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                    ASIENTOPROG_mostrarFaltantesEntidad(tipo);
                });
                lista.appendChild(a);
            });
        };

        try {
            let url = `${API_PROG}/getEntidadesDimensionAjax?tipo=${encodeURIComponent(tipo)}`;
            if (tipo === 'producto' || tipo === 'categoria' || tipo === 'marca') url += `&modulo=${encodeURIComponent(modulo)}`;
            if (anio) url += `&anio=${encodeURIComponent(anio)}`;
            const r = await fetch(url);
            const res = await r.json();
            datos = (res.ok && res.data) ? res.data : [];
            // Primero las entidades que aún no tienen cuentas asignadas (lo pendiente arriba).
            // sort es estable, así que dentro de cada grupo se conserva el orden del servidor.
            datos.sort((a, b) => (a.configurado == 1 ? 1 : 0) - (b.configurado == 1 ? 1 : 0));
            pintar(datos);
        } catch (e) {
            lista.innerHTML = '<div class="text-danger small py-3 text-center">Error al cargar.</div>';
        }

        if (buscador) {
            buscador.value = '';
            buscador.oninput = () => {
                const q = buscador.value.trim().toLowerCase();
                pintar(datos.filter(p => (p.nombre || '').toLowerCase().includes(q) || (p.identificacion || '').toLowerCase().includes(q)));
            };
        }
    };

    /**
     * Abre un modal con las descripciones ÚNICAS de los ítems transados con la entidad seleccionada
     * (proveedor → compras; cliente → ventas), filtradas por el año elegido. Solo para cliente/proveedor.
     */
    window.ASIENTOPROG_abrirModalItems = async function (tipo, entidad = null) {
        const idEl     = document.getElementById(`dim_id_${tipo}`);
        const nombreEl = document.getElementById(`dim_search_${tipo}`);
        const anioSel  = document.getElementById(`dim_anio_${tipo}`);
        const modalEl  = document.getElementById('modalItemsProveedor');
        const body     = document.getElementById('modalItemsBody');
        const titProv  = document.getElementById('modalItemsProvNombre');
        if (!modalEl || !body) return;

        // La entidad llega explícita desde una ficha ya agregada; si no, se toma del buscador.
        const idEnt  = entidad ? entidad.id : (idEl ? idEl.value : '');
        const nombre = entidad ? entidad.nombre : (nombreEl ? nombreEl.value : '');
        if (!idEnt) {
            if (window.Swal) Swal.fire('Atención', 'Seleccione primero una entidad.', 'warning');
            else alert('Seleccione primero una entidad.');
            return;
        }
        const anio = anioSel ? anioSel.value : '';
        if (titProv) titProv.textContent = nombre ? `· ${nombre}` : '';
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        body.innerHTML = '<div class="text-muted small py-3 text-center"><span class="spinner-border spinner-border-sm me-1"></span> Cargando ítems...</div>';

        try {
            const r = await fetch(`${API_PROG}/getItemsEntidadAjax?tipo=${encodeURIComponent(tipo)}&id=${encodeURIComponent(idEnt)}&anio=${encodeURIComponent(anio)}`);
            const res = await r.json();
            if (!res.ok) { body.innerHTML = `<div class="text-danger small">${res.error || 'Error al cargar ítems.'}</div>`; return; }
            const items = res.data || [];
            if (items.length === 0) {
                body.innerHTML = `<div class="text-muted small py-3 text-center">Sin ítems${anio ? ` en ${anio}` : ''}.</div>`;
                return;
            }
            const esc = (s) => (s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            body.innerHTML = `<div class="small fw-bold text-muted mb-2">${items.length} ítem(s)${anio ? ` en ${anio}` : ' (todos los años)'}:</div>`
                + '<div class="d-flex flex-column gap-1">' + items.map(d => `<div class="border rounded px-2 py-1 small">${esc(d)}</div>`).join('') + '</div>';
        } catch (e) {
            body.innerHTML = '<div class="text-danger small">Error al cargar ítems.</div>';
        }
    };

    /**
     * Abre "Información de adquisiciones" para la entidad de una ficha ya agregada, para ver
     * qué se le ha comprado mientras se le asignan las cuentas.
     */
    window.ASIENTOPROG_abrirModalItemsTarjeta = function (tipo, idx) {
        const ref  = ASIENTOPROG_refDeTarjeta(tipo, idx);
        const card = document.querySelector(`#dimCards_${tipo} [data-dim-card="${idx}"]`);
        if (!ref) return;
        ASIENTOPROG_abrirModalItems(tipo, { id: ref.id, nombre: ASIENTOPROG_nombreDeTarjeta(card) });
    };

    /**
     * Paso 1 del alta: solo REGISTRA la entidad elegida y abre su ficha. Las cuentas se asignan
     * después, concepto por concepto, dentro de la propia tarjeta (se guardan al vuelo).
     *
     * Antes este mismo formulario pedía la entidad y las cuentas de todos los conceptos a la vez,
     * y no dejaba guardar si no se llenaba al menos una: para revisar o completar una ficha había
     * que rellenarla entera de nuevo.
     */
    window.ASIENTOPROG_agregarDim = async function (e, tipo) {
        e.preventDefault();

        const selector = document.getElementById('tipoAsientoSelector');
        const tipoAsiento = selector ? selector.value : '';
        if (!tipoAsiento) return;

        const esItem = ASIENTOPROG_esItemCompra(tipo);
        const idRef = document.getElementById(`dim_id_${tipo}`).value;
        const nombre = document.getElementById(`dim_search_${tipo}`).value.trim();
        if (!idRef) {
            const msg = esItem ? 'Debe seleccionar un ítem de compra de la lista.' : 'Debe seleccionar una entidad de la lista desplegable.';
            if (window.Swal) Swal.fire('Atención', msg, 'warning');
            else alert(msg);
            return;
        }

        ASIENTOPROG_dimNueva[tipo] = { id: idRef, nombre: nombre || idRef };

        document.getElementById(`dim_search_${tipo}`).value = '';
        document.getElementById(`dim_id_${tipo}`).value = '';

        await ASIENTOPROG_cargarDim(tipo);

        // Abrir la ficha recién agregada (siempre es la primera) para poder llenarla enseguida.
        const cards = document.getElementById(`dimCards_${tipo}`);
        const primera = cards ? cards.querySelector('[data-dim-card] .collapse') : null;
        if (primera && window.bootstrap) {
            bootstrap.Collapse.getOrCreateInstance(primera).show();
            const btn = cards.querySelector('[data-dim-card] .card-header .btn[data-bs-toggle="collapse"]');
            if (btn) btn.classList.remove('collapsed');
        }
    };

    /**
     * Autocompletado + guardado AL VUELO de las cuentas dentro de las tarjetas de dimensión.
     * Al elegir una cuenta se guarda esa regla sola; al vaciar el campo se elimina. Mismo
     * comportamiento que la configuración General, para no tener dos formas de guardar.
     */
    function ASIENTOPROG_vincularCuentasTarjetas(tipo) {
        const cont = document.getElementById(`dimCards_${tipo}`);
        if (!cont) return;

        cont.querySelectorAll('input[data-asiento-tipo]').forEach(input => {
            if (input.dataset.bound) return;
            input.dataset.bound = 'true';
            const sug = document.getElementById(`${input.id}_sug`);

            input.addEventListener('input', function () {
                const q = input.value.trim();
                if (q === '') {
                    // Campo vaciado: si esa regla existía, se quita (sin preguntar: es un solo concepto).
                    const idRegla = input.dataset.regla;
                    if (idRegla) ASIENTOPROG_quitarCuentaTarjeta(tipo, idRegla);
                    if (sug) sug.style.display = 'none';
                    return;
                }
                if (q.length < 2) { if (sug) sug.style.display = 'none'; return; }

                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(async () => {
                    try {
                        const r = await fetch(`${window.BASE_URL}/modulos/plan-cuentas/searchAjaxCuentas?q=${encodeURIComponent(q)}&tipo=${encodeURIComponent(input.dataset.tipoCuenta || '')}`);
                        const res = await r.json();
                        sug.innerHTML = '';
                        if (res.ok && res.data && res.data.length > 0) {
                            res.data.forEach(c => {
                                const btn = document.createElement('button');
                                btn.type = 'button';
                                btn.className = 'list-group-item list-group-item-action py-1 px-2 border-0 small text-dark bg-white';
                                ASIENTOPROG_pintarCuentaSugerida(btn, c);
                                btn.addEventListener('click', () => {
                                    input.value = `${c.codigo} - ${c.nombre}`;
                                    sug.style.display = 'none';
                                    ASIENTOPROG_guardarCuentaTarjeta(tipo, input, c.id);
                                });
                                sug.appendChild(btn);
                            });
                            sug.style.display = 'block';
                            activeDropdown = sug;
                        } else {
                            sug.style.display = 'none';
                        }
                    } catch (err) { console.error(err); }
                }, 300);
            });
        });
    }

    /** Nombre de la entidad de una tarjeta (o de una fila de la tabla de proveedores, data-nombre). */
    function ASIENTOPROG_nombreDeTarjeta(card) {
        if (!card) return '';
        if (card.dataset.nombre) return card.dataset.nombre;
        return (card.querySelector('.card-header .fw-bold')?.textContent || '').trim();
    }

    /** Datos de la entidad (id o nombre) a la que pertenece una tarjeta. */
    function ASIENTOPROG_refDeTarjeta(tipo, idx) {
        const card = document.querySelector(`#dimCards_${tipo} [data-dim-card="${idx}"]`);
        if (!card) return null;
        return { id: card.dataset.refId || '', texto: card.dataset.refTexto || '' };
    }

    /** Guarda (o actualiza) la cuenta de UN concepto de una ficha. */
    async function ASIENTOPROG_guardarCuentaTarjeta(tipo, input, idCuenta) {
        const selector = document.getElementById('tipoAsientoSelector');
        const tipoAsiento = selector ? selector.value : '';
        const ref = ASIENTOPROG_refDeTarjeta(tipo, input.dataset.idx);
        if (!tipoAsiento || !ref) return;

        const fd = new FormData();
        fd.append('id_asiento_tipo', input.dataset.asientoTipo || '0');
        fd.append('id_cuenta', idCuenta);
        fd.append('tipo_asiento', tipoAsiento);
        if (input.dataset.tarifaIva) fd.append('codigo_tarifa_iva', input.dataset.tarifaIva);
        if (ASIENTOPROG_esItemCompra(tipo)) {
            fd.append('tipo_referencia', 'item_compra');
            fd.append('referencia_texto', ref.texto || ref.id);
        } else {
            fd.append('tipo_referencia', tipo);
            fd.append('id_referencia', ref.id);
        }

        try {
            const res = await (await fetch(`${API_PROG}/guardarReglaDimensionAjax`, { method: 'POST', body: fd })).json();
            if (!res.ok) {
                if (window.Swal) Swal.fire('No se pudo guardar', res.error || 'Error al guardar la cuenta.', 'error');
                else alert(res.error || 'Error al guardar la cuenta.');
                return;
            }
            ASIENTOPROG_toastOk('Cuenta guardada.');
            delete ASIENTOPROG_dimNueva[tipo];          // ya tiene reglas: sale de la lista del backend
            ASIENTOPROG_cargarDim(tipo, input.dataset.idx);
        } catch (err) { console.error(err); }
    }

    /** Quita la cuenta de UN concepto (al vaciar su campo). */
    async function ASIENTOPROG_quitarCuentaTarjeta(tipo, idRegla) {
        const fd = new FormData();
        fd.append('id', idRegla);
        try {
            const res = await (await fetch(`${API_PROG}/eliminarReglaDimensionAjax`, { method: 'POST', body: fd })).json();
            if (res.ok) {
                ASIENTOPROG_toastOk('Cuenta quitada.');
                ASIENTOPROG_cargarDim(tipo);
            }
        } catch (err) { console.error(err); }
    }

    /** Elimina TODAS las cuentas configuradas para una ficha (botón de la cabecera del acordeón). */
    window.ASIENTOPROG_eliminarConfiguracionEntidad = async function (tipo, idx) {
        const selector = document.getElementById('tipoAsientoSelector');
        const tipoAsiento = selector ? selector.value : '';
        const ref = ASIENTOPROG_refDeTarjeta(tipo, idx);
        if (!tipoAsiento || !ref) return;

        const card = document.querySelector(`#dimCards_${tipo} [data-dim-card="${idx}"]`);
        const nombre = ASIENTOPROG_nombreDeTarjeta(card);

        if (window.Swal) {
            const conf = await Swal.fire({
                title: '¿Eliminar toda la configuración?',
                html: `Se quitarán <b>todas</b> las cuentas configuradas para <b>${ASIENTOPROG_esc(nombre)}</b>.<br>` +
                      'Esa entidad pasará a contabilizarse con la configuración General.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                confirmButtonText: 'Sí, eliminar todo',
                cancelButtonText: 'Cancelar'
            });
            if (!conf.isConfirmed) return;
        } else if (!confirm('¿Eliminar toda la configuración de esta ficha?')) {
            return;
        }

        const fd = new FormData();
        fd.append('tipo_asiento', tipoAsiento);
        fd.append('tipo_referencia', ASIENTOPROG_esItemCompra(tipo) ? 'item_compra' : tipo);
        if (ASIENTOPROG_esItemCompra(tipo)) fd.append('referencia_texto', ref.texto || ref.id);
        else fd.append('id_referencia', ref.id);

        try {
            const res = await (await fetch(`${API_PROG}/eliminarReglasEntidadAjax`, { method: 'POST', body: fd })).json();
            if (res.ok) {
                ASIENTOPROG_toastOk(res.msg || 'Configuración eliminada.');
                delete ASIENTOPROG_dimNueva[tipo];
                ASIENTOPROG_cargarDim(tipo);
            } else {
                if (window.Swal) Swal.fire('Error', res.error || 'No se pudo eliminar.', 'error');
                else alert(res.error || 'No se pudo eliminar.');
            }
        } catch (err) { console.error(err); }
    };

    /** Aviso breve, no bloqueante (mismo estilo que el resto del módulo). */
    function ASIENTOPROG_toastOk(titulo) {
        if (!window.Swal) return;
        Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 1600, timerProgressBar: true })
            .fire({ icon: 'success', title: titulo });
    }

    /**
     * Elimina una asociación de dimensión específica.
     */
    window.ASIENTOPROG_eliminarDim = async function (idRule, tipo) {
        if (!idRule) return;

        if (window.Swal) {
            const conf = await Swal.fire({
                title: '¿Está seguro de eliminar esta asociación?',
                text: "Esta regla ya no se aplicará para contabilizar de forma específica.",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar'
            });
            if (!conf.isConfirmed) return;
        } else {
            if (!confirm('¿Está seguro de eliminar esta asociación?')) return;
        }

        const fd = new FormData();
        fd.append('id', idRule.toString());

        try {
            const resp = await fetch(`${API_PROG}/eliminarReglaDimensionAjax`, {
                method: 'POST',
                body: fd
            });
            const res = await resp.json();

            if (res.ok) {
                if (window.Swal) {
                    const Toast = Swal.mixin({
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 2000,
                        timerProgressBar: true
                    });
                    Toast.fire({
                        icon: 'success',
                        title: res.msg
                    });
                }
                ASIENTOPROG_cargarDim(tipo);
            } else {
                if (window.Swal) Swal.fire('Error', res.error || 'Error al eliminar.', 'error');
            }
        } catch (e) {
            console.error(e);
        }
    };


    /**
     * «Copiar configuración de Facturas de Venta» (solo en Recibos de Venta): muestra qué cambiaría
     * y deja elegir entre completar lo que falta o dejar Recibos idéntico a Facturas.
     * Servidor: AsientoProgramadoService::previsualizarCopiaFacturaARecibo() / copiarConfiguracionFacturaARecibo().
     */
    window.ASIENTOPROG_copiarFacturaARecibo = async function () {
        if (!window.Swal) return;
        const btn = document.getElementById('btnCopiarFacturaARecibo');
        const puedeIgualar = btn && btn.dataset.puedeIgualar === '1';

        let prev;
        try {
            const resp = await fetch(`${API_PROG}/previsualizarCopiaFacturaReciboAjax`);
            const res = await resp.json();
            if (!res.ok) { Swal.fire('Error', res.error || 'No se pudo comparar la configuración.', 'error'); return; }
            prev = res.data;
        } catch (e) {
            console.error(e);
            Swal.fire('Error', 'Error de red al intentar consultar.', 'error');
            return;
        }

        const lista = (items, total) => {
            if (!items.length) return '';
            const mas = total > items.length ? `<li class="text-muted">y ${total - items.length} más…</li>` : '';
            return `<ul class="small mb-0 ps-3" style="max-height:150px;overflow:auto">${items.map(t => `<li>${ASIENTOPROG_esc(t)}</li>`).join('')}${mas}</ul>`;
        };
        const bloque = (titulo, color, items, total) => total ? `
            <div class="mb-2">
                <div class="fw-semibold text-${color}">${titulo} (${total})</div>
                ${lista(items, total)}
            </div>` : '';
        const omitidas = (prev.omitidas || []).length ? `
            <div class="alert alert-warning py-2 px-3 small mb-2">
                <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle me-1"></i>No se copiarán:</div>
                <ul class="mb-0 ps-3">${prev.omitidas.map(t => `<li>${ASIENTOPROG_esc(t)}</li>`).join('')}</ul>
            </div>` : '';

        const hayCambiosIgualar = prev.crear + prev.actualizar + prev.sobrantes > 0;
        if (!hayCambiosIgualar) {
            Swal.fire({
                title: 'Sin diferencias',
                html: `Recibos de Venta ya tiene la misma configuración que Facturas de Venta (${prev.iguales} cuenta(s)).${omitidas}`,
                icon: 'info'
            });
            return;
        }

        const html = `
            <div class="text-start">
                <p class="small mb-2">Comparación de Recibos de Venta contra Facturas de Venta
                   (General, IVA por tarifa y reglas por Cliente, Producto, Categoría, Marca y Tipo de producción).
                   ${prev.iguales ? `${prev.iguales} cuenta(s) ya coinciden.` : ''}</p>
                ${bloque('Faltan en Recibos — se crearán', 'success', prev.detalle.crear, prev.crear)}
                ${bloque('Cuenta distinta en Recibos — se reemplazará solo con «Dejar igual»', 'primary', prev.detalle.actualizar, prev.actualizar)}
                ${bloque('Solo existen en Recibos — se eliminarán solo con «Dejar igual»', 'danger', prev.detalle.sobrantes, prev.sobrantes)}
                ${omitidas}
                <div class="small text-muted border-top pt-2">
                    <b>Completar lo que falta</b>: solo crea las cuentas que Recibos no tiene; no cambia ninguna ya puesta.<br>
                    <b>Dejar igual a Facturas</b>: además reemplaza las cuentas distintas y elimina las que solo están en Recibos.
                    ${puedeIgualar ? '' : '<br><span class="text-danger">Para «Dejar igual» necesita permiso de modificar y eliminar.</span>'}
                </div>
            </div>`;

        const conf = await Swal.fire({
            title: 'Copiar configuración de Facturas de Venta',
            html,
            icon: 'question',
            width: 720,
            showConfirmButton: prev.crear > 0,
            confirmButtonText: `Completar lo que falta (${prev.crear})`,
            confirmButtonColor: '#198754',
            showDenyButton: puedeIgualar,
            denyButtonText: 'Dejar igual a Facturas',
            denyButtonColor: '#0d6efd',
            showCancelButton: true,
            cancelButtonText: 'Cancelar',
            cancelButtonColor: '#6c757d'
        });
        if (conf.isDismissed) return;
        const modo = conf.isConfirmed ? 'completar' : 'igualar';

        const fd = new FormData();
        fd.append('modo', modo);
        try {
            if (btn) btn.disabled = true;
            const resp = await fetch(`${API_PROG}/copiarConfiguracionFacturaReciboAjax`, { method: 'POST', body: fd });
            const res = await resp.json();
            if (!res.ok) { Swal.fire('Error', res.error || 'No se pudo copiar la configuración.', 'error'); return; }
            const d = res.data;
            const partes = [`${d.creadas} creada(s)`];
            if (modo === 'igualar') partes.push(`${d.actualizadas} reemplazada(s)`, `${d.eliminadas} eliminada(s)`);
            await window.ASIENTOPROG_configurar();
            Swal.fire({ title: 'Configuración copiada', html: `Cuentas de Recibos de Venta: ${partes.join(', ')}.`, icon: 'success' });
        } catch (e) {
            console.error(e);
            Swal.fire('Error', 'Error de red al intentar guardar.', 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    };

    // Cerrar sugerencias flotantes al hacer clic en otra parte de la pantalla
    document.addEventListener('click', function (e) {
        if (activeDropdown && !activeDropdown.contains(e.target) && !e.target.classList.contains('form-control')) {
            activeDropdown.style.display = 'none';
            activeDropdown = null;
        }
    });

    // Entrada con destino (p. ej. desde Configuración de Producción, vía entrarAjax): el tipo de
    // asiento y la sección llegan en window.ASIENTOPROG_ABRIR (la vista los toma de la sesión, vía
    // entrarAjax(); la URL queda limpia). Carga ese tipo de asiento y abre la sección.
    const SECCIONES_ENLACE = {
        general:   '#headingGeneral .accordion-button',
        cliente:   '#accItemCliente .accordion-button',
        proveedor: '#accItemProveedor .accordion-button',
        empleado:  '#accItemEmpleado .accordion-button',
        ingresos:  '[data-bs-target="#collapseOpcIngresos"]',
        egresos:   '[data-bs-target="#collapseOpcEgresos"]',
        cobros:    '[data-bs-target="#collapseFormaCobros"]',
        pagos:     '[data-bs-target="#collapseFormaPagos"]',
    };
    (async function ASIENTOPROG_abrirDesdeEnlace() {
        const abrir = window.ASIENTOPROG_ABRIR || {};
        const tipo = abrir.tipo;
        const selector = document.getElementById('tipoAsientoSelector');
        if (!tipo || !selector || !Array.from(selector.options).some(o => o.value === tipo)) return;

        selector.value = tipo;
        await window.ASIENTOPROG_configurar();

        const btn = document.querySelector(SECCIONES_ENLACE[abrir.seccion] || SECCIONES_ENLACE.general);
        if (btn && btn.offsetParent !== null) {
            if (btn.classList.contains('collapsed')) btn.click();
            btn.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    })();

})();
