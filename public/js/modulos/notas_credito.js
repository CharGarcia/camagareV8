(function () {
    'use strict';

    // Variables de estado
    let modalNC;
    let formNC;
    let tableBody;
    
    let NC_idActual = null;
    let NC_estadoActual = 'borrador';
    let listadoTarifasIva = [];

    // Detalle de ítems como en Factura de Venta: la Descripción crece en alto con su
    // texto y Código / Descripción se ensanchan arrastrando el borde del encabezado
    // (ancho por usuario). Ver public/js/components/detalle_columnas.js. Se crea la
    // primera vez que se pinta una fila: este modal también vive dentro de Factura de
    // Venta, donde el componente puede cargarse en otro orden. Sin el componente, el
    // módulo sigue funcionando igual.
    let _ncDet = null;
    function ncDet() {
        if (_ncDet) return _ncDet;
        _ncDet = typeof window.CMG_detalleColumnas !== 'function'
            ? { engancharDescripcion() {}, ajustarDescripciones() {}, pausarAjuste() {} }
            : window.CMG_detalleColumnas({
                tabla:   '#nc_tabla_detalle',
                tbody:   '#nc_detalles_body',
                modal:   '#modalNC',
                anchos:  window.NC_DET_ANCHOS || {},
                modulo:  window.NC_RUTA_MODULO || 'modulos/notas_credito',
                urlBase: (typeof BASE_URL !== 'undefined') ? BASE_URL : (window.BASE_URL || ''),
            });
        return _ncDet;
    }

    /** Pinta varias filas de una vez sin medir el alto de cada descripción (O(n²)). */
    function ncEnBloque(fn) {
        ncDet().pausarAjuste(true);
        try { fn(); } finally { ncDet().pausarAjuste(false); }
    }

    // Botón Guardar / Actualizar: "Actualizar" SOLO si la NC ya existe y el usuario
    // cambió algo respecto de lo cargado del servidor; recién abierta o recién guardada
    // dice "Guardar" (mismo criterio que Facturas de Venta).
    let NC_firmaCargada = null;
    let NC_hayCambios   = false;
    let NC_timerCambios = null;

    /** Lo editable de la NC, sin textos informativos del cliente. */
    function NC_firmaEdicion() {
        const e = NC_capturarEstado();
        delete e.cliente_nombre;
        delete e.cliente_ruc;
        delete e.cliente_direccion;
        delete e.cliente_correo;
        return JSON.stringify(e);
    }

    function NC_pintarBotonGuardar() {
        const btn = document.getElementById('btnGuardarNC');
        if (!btn) return;
        const existente  = !!document.getElementById('nc_id')?.value;
        const actualizar = existente && NC_hayCambios;
        btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> ' + (actualizar ? 'Actualizar' : 'Guardar');
        btn.title = actualizar ? 'Guardar los cambios hechos en esta nota de crédito' : '';
    }

    function NC_marcarSinCambios() {
        NC_firmaCargada = document.getElementById('nc_id')?.value ? NC_firmaEdicion() : null;
        NC_hayCambios = false;
        NC_pintarBotonGuardar();
    }

    function NC_sinReferencia() {
        NC_firmaCargada = null;
        NC_hayCambios = false;
        clearTimeout(NC_timerCambios);
        NC_pintarBotonGuardar();
    }

    function NC_revisarCambios() {
        if (NC_firmaCargada === null || !document.getElementById('nc_id')?.value) return;
        const hay = NC_firmaEdicion() !== NC_firmaCargada;
        if (hay !== NC_hayCambios) { NC_hayCambios = hay; NC_pintarBotonGuardar(); }
    }

    // Solo acciones del usuario (isTrusted): la carga dispara eventos por código y no
    // cuenta como cambio. En el documento, porque los desplegables van fuera del modal.
    ['input', 'change', 'click'].forEach(tipo => {
        document.addEventListener(tipo, ev => {
            if (!ev.isTrusted || NC_firmaCargada === null) return;
            if (!document.getElementById('modalNC')?.classList.contains('show')) return;
            clearTimeout(NC_timerCambios);
            NC_timerCambios = setTimeout(NC_revisarCambios, 250);
        }, true);
    });

    // Redondeo monetario a 2 decimales: los importes del documento (y del XML del SRI)
    // son siempre de 2 decimales, sin importar los decimales de presentación de la empresa.
    const r2 = v => window.CMG_r2(v); // redondeo común (public/js/app.js): 98,10 × 15% = 14,72, no 14,71

    // Inicialización al cargar el script
    document.addEventListener('DOMContentLoaded', () => {
        console.log('Notas de Crédito: DOM listo, inicializando...');
        initModal();
        cargarTarifasIva();
        
        // El ordenamiento inicial proviene de la preferencia del usuario que el
        // controlador ya aplicó (window.NC_ORDEN_COL / NC_ORDEN_DIR inyectados en
        // la vista). Solo se usa el default si la vista no los definió.
        if (!window.currentSort) window.currentSort = window.NC_ORDEN_COL || 'fecha_emision';
        if (!window.currentDir)  window.currentDir  = window.NC_ORDEN_DIR || 'DESC';
    });

    // ─── FUNCIONES DE LISTADO (INDEX) ──────────────────────────────────────────

    window.NC_cambiarPaginaAjax = (page) => {
        window.NC_fetchSearch(page);
    };

    window.NC_buscarAjax = (e) => {
        if (e) e.preventDefault();
        window.NC_fetchSearch(1);
    };

    window.NC_ordenar = (col) => {
        const dir = (window.currentSort === col && window.currentDir === 'ASC') ? 'DESC' : 'ASC';
        window.currentSort = col;
        window.currentDir = dir;

        // Guardar preferencia de ordenamiento en la vista (__vista__), que es lo
        // que lee el controlador (getPreferenciasVista → __ordenCol__/__ordenDir__).
        if (typeof window.guardarOrdenacionVista === 'function') {
            window.guardarOrdenacionVista('notas_credito', col, dir);
        }

        window.NC_fetchSearch(1);
    };

    window.NC_fetchSearch = async (page = 1) => {
        const buscar = document.getElementById('buscarNC')?.value || '';
        const sort   = window.currentSort || 'fecha_emision';
        const dir    = window.currentDir  || 'DESC';
        const url = `${BASE_URL}/modulos/notas_credito/searchAjax?b=${encodeURIComponent(buscar)}&page=${page}&sort=${encodeURIComponent(sort)}&dir=${encodeURIComponent(dir)}`;
        // Mismo indicador que el buscador (FiltrosModal): la tabla se atenúa mientras
        // carga (también al paginar y ordenar, que llaman a esta función directo).
        const tbody = document.getElementById('nc-table-body');
        if (tbody) tbody.classList.add('fm-cargando-target');
        // Solo vale la ÚLTIMA búsqueda: la anterior se cancela y nunca pinta encima.
        if (window.NC_busquedaCtrl) window.NC_busquedaCtrl.abort();
        const ctrl = new AbortController();
        window.NC_busquedaCtrl = ctrl;

        try {
            const resp = await fetch(url, { signal: ctrl.signal });
            if (!resp.ok) return;
            const data = await resp.json();
            if (ctrl !== window.NC_busquedaCtrl || !data.ok) return;

            if (tbody) tbody.innerHTML = data.rows ?? '';
            const pg = document.getElementById('nc-pagination');
            if (pg) pg.innerHTML = data.pagination ?? '';
            const pgInfo = document.getElementById('nc-pagination-info');
            if (pgInfo) pgInfo.textContent = data.info ?? '';

            const btnPdf = document.getElementById('btnExportPdf');
            if (btnPdf && data.pdf_url) btnPdf.href = data.pdf_url;
            const btnExcel = document.getElementById('btnExportExcel');
            if (btnExcel && data.excel_url) btnExcel.href = data.excel_url;

            NC_actualizarIconosOrden(sort, dir);
        } catch (e) {
            if (e.name !== 'AbortError') console.error('Error al buscar NC:', e);
        } finally {
            if (tbody && ctrl === window.NC_busquedaCtrl) tbody.classList.remove('fm-cargando-target');
        }
    };

    // Refleja la columna/dirección activa en los íconos del encabezado (en vivo).
    function NC_actualizarIconosOrden(sort, dir) {
        document.querySelectorAll('th.sortable-header').forEach(th => {
            const icon = th.querySelector('i.bi');
            if (!icon) return;
            const m = (th.getAttribute('onclick') || '').match(/NC_ordenar\('([^']+)'\)/);
            const thCol = m ? m[1] : null;
            if (!thCol) return;
            if (thCol === sort) {
                icon.className = `bi ${dir === 'ASC' ? 'bi-sort-alpha-down' : 'bi-sort-alpha-up'} text-primary ms-1`;
            } else {
                icon.className = 'bi bi-arrow-down-up small text-muted ms-1';
            }
        });
    }

    // ─── FUNCIONES DEL MODAL ──────────────────────────────────────────────────

    function initModal() {
        if (!formNC) formNC = document.getElementById('formNC');
        if (!tableBody) tableBody = document.getElementById('nc_detalles_body');

        if (modalNC) return true;
        
        const modalEl = document.getElementById('modalNC');
        if (modalEl && typeof bootstrap !== 'undefined') {
            modalNC = new bootstrap.Modal(modalEl);
            console.log('Modal NC inicializado con éxito');

            // Enter en Motivo → pasar el cursor a la descripción del primer detalle.
            const inpMotivo = document.getElementById('nc_motivo');
            if (inpMotivo) {
                inpMotivo.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        const body = document.getElementById('nc_detalles_body');
                        const primeraDesc = body && body.querySelector('[name="det_descripcion[]"]');
                        if (primeraDesc) primeraDesc.focus();
                    }
                });
                // Colapsar espacios dobles y recortar extremos al salir del campo.
                inpMotivo.addEventListener('blur', () => {
                    inpMotivo.value = inpMotivo.value.replace(/\s+/g, ' ').trim();
                });
            }
            return true;
        }
        
        if (!modalEl) console.error('Elemento #modalNC no encontrado en el DOM');
        if (typeof bootstrap === 'undefined') console.error('Bootstrap no está definido');
        
        return false;
    }

    window.NC_abrirModalNuevo = () => {
        try {
            if (!initModal()) return;
            NC_idActual = null;
            
            // Verificar borrador antes de abrir
            const borradorRaw = localStorage.getItem(window.NC_STORAGE_KEY);
            if (borradorRaw) {
                // El autoguardado escribe { data, timestamp } y el respaldo ante un fallo
                // de red escribe el estado plano: se acepta cualquiera de los dos formatos.
                const borradorRawObj = JSON.parse(borradorRaw);
                const borrador = (borradorRawObj && borradorRawObj.data) ? borradorRawObj.data : borradorRawObj;
                const divAviso = document.createElement('div');
                divAviso.id = 'nc-borrador-aviso';
                divAviso.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,.45);z-index:9999;display:flex;align-items:center;justify-content:center;';
                const clienteName = borrador.cliente_nombre || 'desconocido';
                divAviso.innerHTML = `
                    <div class="bg-white rounded-3 shadow-lg p-4" style="max-width:420px;width:90%;">
                        <div class="d-flex align-items-center gap-2 mb-3">
                            <i class="bi bi-exclamation-triangle-fill text-warning fs-4"></i>
                            <h6 class="fw-bold mb-0">Nota de crédito sin guardar</h6>
                        </div>
                        <p class="small text-muted mb-4">Hay una nota de crédito en borrador del cliente <strong>${clienteName}</strong> que no fue guardada. ¿Qué desea hacer?</p>
                        <div class="d-flex gap-2 justify-content-end">
                            <button class="btn btn-sm btn-outline-secondary" id="nc-aviso-nueva">
                                <i class="bi bi-file-earmark-plus me-1"></i> Nueva nota
                            </button>
                            <button class="btn btn-sm btn-primary" id="nc-aviso-restaurar">
                                <i class="bi bi-arrow-counterclockwise me-1"></i> Cargar borrador
                            </button>
                        </div>
                    </div>`;
                document.body.appendChild(divAviso);
                document.getElementById('nc-aviso-restaurar').onclick = () => {
                    divAviso.remove();
                    NC_resetearYMostrar(borrador);
                };
                document.getElementById('nc-aviso-nueva').onclick = () => {
                    window.NC_eliminarRespaldo();
                    divAviso.remove();
                    NC_resetearYMostrar();
                };
                return;
            }

            NC_resetearYMostrar();

        } catch (err) {
            console.error('Error crítico al abrir modal nuevo:', err);
        }
    };

    // Muestra en «Bodega Reintegro» la bodega guardada en la NC. Si el usuario ya no la tiene
    // en su combo (acceso revocado o bodega inactiva) se agrega como opción temporal, para que
    // la NC no aparente otra bodega. Con id null solo quita esas opciones temporales.
    function NC_setBodega(idBodega, nombre = '') {
        const sel = document.getElementById('nc_id_bodega');
        if (!sel) return;
        sel.querySelectorAll('option[data-temporal]').forEach(o => o.remove());
        if (idBodega == null || idBodega === '') return;

        const id = String(idBodega);
        if (!Array.from(sel.options).some(o => o.value === id)) {
            const opt = document.createElement('option');
            opt.value = id;
            opt.dataset.temporal = '1';
            opt.textContent = `${nombre || 'Bodega #' + id} (sin acceso)`;
            sel.appendChild(opt);
        }
        sel.value = id;
    }

    // Muestra el vendedor guardado en la NC. Si ya no está en el combo (vendedor inactivo)
    // se agrega como opción temporal, igual que la bodega. Con id vacío deja «Seleccione...».
    function NC_setVendedor(idVendedor, nombre = '') {
        const sel = document.getElementById('nc_id_vendedor');
        if (!sel) return;
        sel.querySelectorAll('option[data-temporal]').forEach(o => o.remove());
        if (idVendedor == null || idVendedor === '' || Number(idVendedor) === 0) { sel.value = ''; return; }

        const id = String(idVendedor);
        if (!Array.from(sel.options).some(o => o.value === id)) {
            const opt = document.createElement('option');
            opt.value = id;
            opt.dataset.temporal = '1';
            opt.textContent = `${nombre || 'Vendedor #' + id} (inactivo)`;
            sel.appendChild(opt);
        }
        sel.value = id;
    }

    function NC_resetearYMostrar(borrador = null) {
        try {
            // Estado interno: una NC nueva arranca siempre como borrador sin id.
            // Sin esto quedaba el estado de la NC anterior (p. ej. 'autorizado'
            // después de enviarla al SRI) y el modal se abría bloqueado.
            NC_idActual         = null;
            NC_estadoActual     = 'borrador';
            window.NC_ID_ACTIVO = null;
            window.NC_CAB_SRI = null;
            ['nc-sri-aviso-anular-directo', 'nc-sri-anulaciones-wrap'].forEach(i => document.getElementById(i)?.classList.add('d-none'));

            NC_limpiarDropdownsProducto();
            NC_setBodega(null);
            NC_setVendedor(null);
            if (formNC) formNC.reset();
            const idInput = document.getElementById('nc_id');
            if (idInput) idInput.value = '';
            
            document.getElementById('modalNCTitulo').innerHTML = '<i class="bi bi-file-earmark-minus text-primary me-2"></i>Nueva Nota de Crédito';
            
            // Limpiar tabla
            if (tableBody) tableBody.innerHTML = '<tr><td colspan="10" class="text-center py-4 text-muted">Seleccione una factura para cargar los detalles.</td></tr>';
            
            // Limpiar datos de cliente/factura
            setEl('nc_info_factura_modificada', 'innerHTML', '');
            setEl('nc_lbl_cliente_ruc', 'textContent', '');
            setEl('nc_lbl_cliente_direccion', 'textContent', '');
            setEl('nc_lbl_cliente_correo', 'textContent', '');
            setEl('nc_factura_search', 'value', '');
            setEl('nc_fecha_emision_docs_sustento', 'value', '');
            setEl('nc_id_cliente', 'value', '');
            const infoCli = document.getElementById('nc_info_cliente');
            if (infoCli) infoCli.classList.add('d-none');
            NC_limpiarInfoAdicional();
            // Auditoría y badge de estado del documento anterior.
            resetInfoAuditoria();
            // Cerrar dropdowns predictivos que hubieran quedado abiertos.
            ['nc_cliente_dropdown', 'nc_factura_dropdown'].forEach(id => {
                const dd = document.getElementById(id);
                if (dd) { dd.innerHTML = ''; dd.classList.add('d-none'); }
            });
            // NC nueva: campos editables.
            NC_setModoLectura(false);
            // Barra de acciones y pie: sin documento guardado no hay SRI/PDF/XML/
            // correo/anular/eliminar, y Guardar vuelve a estar activo (quedaba
            // deshabilitado si la NC anterior se había autorizado).
            toggleBotonesAccion(false, 'borrador');
            // NC nueva: sin foto de referencia, el botón dice "Guardar".
            NC_sinReferencia();
            // En una NC nueva, el documento a modificar arranca deshabilitado
            // hasta que se seleccione un cliente.
            NC_setFacturaHabilitada(false);
            
            window.NC_cargarSecuencial();
            
            // Resetear sección SRI
            setEl('nc-sri-clave-acceso',           'value', '');
            setEl('nc-sri-autorizacion',            'value', '');
            setEl('nc-sri-fecha-autorizacion',      'value', '');
            setEl('nc-sri-numero-documento',        'value', '');
            setEl('nc-sri-identificacion-cliente',  'value', '');
            setEl('nc-sri-correo-cliente',          'value', '');
            setEl('nc-sri-ambiente',                'value', '');
            setEl('nc-sri-tipo-emision',            'value', '');
            const badgeSri = document.getElementById('nc-sri-badge-estado');
            if (badgeSri) {
                badgeSri.className   = 'badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-2';
                badgeSri.textContent = 'Sin enviar';
            }
            window.NC_FECHA_EMISION = null;
            window.NC_CLIENTE_RUC   = '';
            const tbodySri = document.getElementById('nc-sri-tbody-historial');
            if (tbodySri) tbodySri.innerHTML = '<tr><td colspan="4" class="text-center py-3 text-muted">Sin historial de envíos.</td></tr>';

            // Asiento contable: el de la NC anterior no aplica a la nueva.
            if (typeof window.NC_limpiarAsientoTab === 'function') window.NC_limpiarAsientoTab();

            // Volver a la primera pestaña: tras un rechazo del SRI el modal
            // quedaba abierto en la pestaña SRI.
            const tabPrincipal = document.getElementById('tab-nc-principal-btn');
            if (tabPrincipal && typeof bootstrap !== 'undefined') {
                try { bootstrap.Tab.getOrCreateInstance(tabPrincipal).show(); } catch (e) {}
            }

            modalNC.show();

            document.getElementById('modalNC').addEventListener('shown.bs.modal', function onShown() {
                if (borrador) window.NC_restaurarRespaldo(borrador);
                // NC nueva: el cursor inicia en Cliente (Motivo va después de la fecha del documento).
                const inpCli = document.getElementById('nc_cliente_search');
                if (inpCli) inpCli.focus();
                this.removeEventListener('shown.bs.modal', onShown);
            });

            window.NC_registrarAutoGuardado();

            if (typeof window.aplicarFavoritosModal === 'function') window.aplicarFavoritosModal('#modalNC');

            setTimeout(() => {
                try { calcTotales(); } catch (e) { }
            }, 100);
        } catch(e) { console.error(e); }
    }

    window.NC_abrirModalNC = async (row) => {
        try {
            console.log('Abriendo modal edición...');
            if (!initModal()) return;
            
            const data = JSON.parse(row.dataset.row);
            NC_idActual = data.id;
            NC_estadoActual = 'edicion';
            document.getElementById('nc_id').value = data.id;
            const est = String(data.establecimiento || '000').padStart(3, '0');
            const pto = String(data.punto_emision || '000').padStart(3, '0');
            const sec = String(data.secuencial || '0').padStart(9, '0');
            const num = `${est}-${pto}-${sec}`;
            const cliente = data.cliente_nombre ? ` - ${data.cliente_nombre}` : '';

            document.getElementById('modalNCTitulo').innerHTML = `<i class="bi bi-file-earmark-minus text-primary me-2"></i>Nota de Crédito ${num}${cliente}`;
            
            // Cargar datos cabecera (con guardas: al recargar solo con {id} estos
            // valores llegan vacíos y luego se repueblan desde getNcAjax).
            document.getElementById('nc_fecha_emision').value = (data.fecha_emision || '').split(' ')[0].split('T')[0];
            document.getElementById('nc_id_punto_emision').value = data.id_punto_emision || '';
            document.getElementById('nc_secuencial').value = data.secuencial != null ? String(data.secuencial).padStart(9, '0') : '';
            document.getElementById('nc_id_cliente').value = data.id_cliente || '';
            document.getElementById('nc_cliente_search').value = data.cliente_nombre || '';
            // En edición el documento a modificar siempre está habilitado.
            NC_setFacturaHabilitada(true);
            const fechaSustento = (data.fecha_emision_docs_sustento || '').split(' ')[0].split('T')[0];
            document.getElementById('nc_factura_search').value = data.num_doc_modificado || '';
            document.getElementById('nc_fecha_emision_docs_sustento').value = fechaSustento;
            document.getElementById('nc_motivo').value = data.motivo || '';
            // Se repuebla luego desde getNcAjax (que trae además el nombre si está inactivo).
            NC_setVendedor(data.id_vendedor ?? null);

            document.getElementById('nc_info_factura_modificada').innerHTML = `
                <div class="d-flex gap-3 flex-wrap">
                    <span><i class="bi bi-file-earmark-text me-1"></i> ${data.num_doc_modificado || '—'}</span>
                    <span><i class="bi bi-calendar me-1"></i> ${fechaSustento || '—'}</span>
                </div>
            `;

            // Info Auditoría (Solo si existen los elementos)
            setEl('nc_info_created_by', 'textContent', data.usuario_nombre || '—');
            setEl('nc_info_created_at', 'textContent', data.created_at || '—');
            setEl('nc_info_updated_by', 'textContent', data.updated_by_nombre || '—');
            setEl('nc_info_updated_at', 'textContent', data.updated_at || '—');
            
            actualizarBadgeEstado(data.estado);
            toggleBotonesAccion(true, data.estado);
            // Mientras carga no hay foto de referencia: "Guardar" (no arrastra el
            // "Actualizar" de la NC que estaba abierta antes).
            NC_sinReferencia();
            let ncCargaOk = false;
            let ncLotes = null;
            const ncToken = (window.NC_aperturaToken = (window.NC_aperturaToken || 0) + 1);

            // Cargar detalles y datos completos del cliente (incluye cliente_email)
            try {
                const token = ncToken;
                const resp = await fetch(`${BASE_URL}/modulos/notas_credito/getNcAjax?id=${data.id}`, { cache: 'no-store' });
                const result = await resp.json();
                // Solo pinta la ÚLTIMA nota pedida: si se abren dos seguidas, la
                // respuesta tardía de la primera no debe sobrescribir la segunda.
                if (token !== window.NC_aperturaToken) return;
                if (result.ok) {
                    renderDetalles(result.detalles);
                    NC_renderInfoAdicional(result.info_adicional);
                    calcTotales();

                    const cab = result.cabecera || {};
                    const soloDia = (f) => (f || '').split(' ')[0].split('T')[0];

                    // Repoblar la cabecera desde el registro autoritativo (permite
                    // recargar la NC pasando solo {id}, p. ej. después de guardar).
                    if (cab.id_punto_emision != null) document.getElementById('nc_id_punto_emision').value = cab.id_punto_emision;
                    if (cab.secuencial != null)        document.getElementById('nc_secuencial').value = String(cab.secuencial).padStart(9, '0');
                    if (cab.fecha_emision)             document.getElementById('nc_fecha_emision').value = soloDia(cab.fecha_emision);
                    if (cab.id_cliente != null)        document.getElementById('nc_id_cliente').value = cab.id_cliente;
                    if (cab.cliente_nombre != null)    document.getElementById('nc_cliente_search').value = cab.cliente_nombre;
                    if (cab.num_doc_modificado != null) {
                        NC_setFacturaHabilitada(true);
                        document.getElementById('nc_factura_search').value = cab.num_doc_modificado;
                    }
                    if (cab.fecha_emision_docs_sustento) document.getElementById('nc_fecha_emision_docs_sustento').value = soloDia(cab.fecha_emision_docs_sustento);
                    if (cab.motivo != null)            document.getElementById('nc_motivo').value = cab.motivo;
                    // Bodega donde reintegró la NC (NC anteriores al campo id_bodega: sin dato,
                    // solo se quitan las opciones temporales de la NC abierta antes).
                    NC_setBodega(cab.id_bodega ?? null, cab.bodega_nombre);
                    NC_setVendedor(cab.id_vendedor ?? null, cab.vendedor_nombre);

                    // Tarjeta de info del cliente
                    setEl('nc_lbl_cliente_ruc', 'textContent', cab.cliente_ruc || '');
                    setEl('nc_lbl_cliente_direccion', 'textContent', cab.cliente_direccion || '');
                    setEl('nc_lbl_cliente_correo', 'textContent', cab.cliente_email || '');
                    const infoCli = document.getElementById('nc_info_cliente');
                    if (infoCli && cab.id_cliente) infoCli.classList.remove('d-none');

                    // Título y estado desde el registro real
                    if (cab.secuencial != null) {
                        const estN = String(cab.establecimiento || '000').padStart(3, '0');
                        const ptoN = String(cab.punto_emision || '000').padStart(3, '0');
                        const secN = String(cab.secuencial || '0').padStart(9, '0');
                        const cliN = cab.cliente_nombre ? ` - ${cab.cliente_nombre}` : '';
                        document.getElementById('modalNCTitulo').innerHTML = `<i class="bi bi-file-earmark-minus text-primary me-2"></i>Nota de Crédito ${estN}-${ptoN}-${secN}${cliN}`;
                    }
                    // Estado efectivo: si el SRI ya autorizó/anuló (estado_sri) pero el
                    // estado del documento quedó rezagado, se manda igual el real para
                    // que NO se pueda editar ni reenviar al SRI.
                    const estadoEfectivo =
                        (cab.estado === 'autorizado' || cab.estado_sri === 'autorizado') ? 'autorizado' :
                        (cab.estado === 'anulado'    || cab.estado_sri === 'anulado')    ? 'anulado'    :
                        (cab.estado || 'borrador');
                    actualizarBadgeEstado(estadoEfectivo);
                    toggleBotonesAccion(true, estadoEfectivo);

                    // cliente_email solo viene en getPorId (no en el listado), lo tomamos aquí
                    const elCorreo = document.getElementById('nc-sri-correo-cliente');
                    if (elCorreo) elCorreo.value = cab.cliente_email || '';
                    const elIdentif = document.getElementById('nc-sri-identificacion-cliente');
                    if (elIdentif && !elIdentif.value) elIdentif.value = cab.cliente_ruc || '';
                    window.NC_CLIENTE_RUC = (cab.cliente_ruc || '').trim();

                    // Modo solo lectura para NC guardadas (ver NC_setModoLectura).
                    const soloLectura = (data && data._soloLectura === true) || (estadoEfectivo !== 'borrador');
                    NC_setModoLectura(!!soloLectura);
                    // Columnas Lote / NUP con la serie y la factura ya repobladas.
                    ncLotes = NC_cargarLotesFactura();
                    ncCargaOk = true;
                }
            } catch (e) {
                console.error('Error al cargar datos NC:', e);
            }

            // Llenar campos SRI
            const elClaveAcceso  = document.getElementById('nc-sri-clave-acceso');
            const elAmbiente     = document.getElementById('nc-sri-ambiente');
            const elTipoEmision  = document.getElementById('nc-sri-tipo-emision');
            const elAutorizacion = document.getElementById('nc-sri-autorizacion');
            const elFechaAut     = document.getElementById('nc-sri-fecha-autorizacion');
            const elBadge        = document.getElementById('nc-sri-badge-estado');

            if (elClaveAcceso)  elClaveAcceso.value = data.clave_acceso || '';

            if (elAmbiente) {
                const amb = String(data.tipo_ambiente ?? '1');
                elAmbiente.value = amb === '2' ? '2 - PRODUCCIÓN' : '1 - PRUEBAS';
            }
            if (elTipoEmision) {
                const te = String(data.tipo_emision ?? '1');
                elTipoEmision.value = te === '2' ? '2 - Offline / Indisponibilidad' : '1 - NORMAL';
            }
            if (elAutorizacion) elAutorizacion.value = data.numero_autorizacion || data.clave_acceso || '';
            if (elFechaAut)     elFechaAut.value     = data.fecha_autorizacion || '';

            // Número de documento
            const elNroDoc = document.getElementById('nc-sri-numero-documento');
            if (elNroDoc) {
                const est = String(data.establecimiento  || '').padStart(3, '0');
                const pto = String(data.punto_emision    || '').padStart(3, '0');
                const sec = String(data.secuencial       || '').padStart(9, '0');
                elNroDoc.value = `${est}-${pto}-${sec}`;
            }
            const elIdentif = document.getElementById('nc-sri-identificacion-cliente');
            if (elIdentif) elIdentif.value = data.cliente_ruc   || '';
            const elCorreo  = document.getElementById('nc-sri-correo-cliente');
            if (elCorreo)   elCorreo.value  = data.cliente_email || '';

            // Guardar globales para validaciones de anulación
            window.NC_FECHA_EMISION  = (data.fecha_emision || '').split(' ')[0].split('T')[0] || null;
            window.NC_CLIENTE_RUC    = (data.cliente_ruc  || '').trim();

            // Badge de estado SRI
            if (elBadge) {
                const estadoMap = {
                    'autorizado':    ['bg-success bg-opacity-10 text-success border-success',       'Autorizado'],
                    'anulado':       ['bg-danger bg-opacity-10 text-danger border-danger',           'Anulado'],
                    'no_autorizado': ['bg-danger bg-opacity-10 text-danger border-danger',           'No autorizado'],
                    'enviando':      ['bg-primary bg-opacity-10 text-primary border-primary',        'Enviando…'],
                    'recibida':      ['bg-info bg-opacity-10 text-info border-info',                 'Recibida'],
                    'error':         ['bg-danger bg-opacity-10 text-danger border-danger',           'Error'],
                };
                const [cls, lbl] = estadoMap[data.estado] ?? ['bg-secondary bg-opacity-10 text-secondary border-secondary', 'Sin enviar'];
                elBadge.className = `badge ${cls} border border-opacity-25 px-2`;
                elBadge.textContent = lbl;
            }

            // Cargar historial SRI
            ncCargarHistorialSri(data.id);
            window.NC_CAB_SRI = { id: data.id, estado: data.estado, tipo_ambiente: data.tipo_ambiente, cliente_email: data.cliente_email };
            ncCargarAnulacionSri();

            window.NC_ID_ACTIVO = data.id;

            // Aplicar favoritos (estrellas)
            if (typeof window.aplicarFavoritosModal === 'function') window.aplicarFavoritosModal('#modalNC');

            modalNC.show();

            // Foto de lo cargado (cuando ya se pintaron los lotes): desde aquí solo un
            // cambio del usuario pasa el botón a "Actualizar".
            if (ncCargaOk) {
                Promise.resolve(ncLotes).catch(() => {}).then(() => setTimeout(() => {
                    if (ncToken === window.NC_aperturaToken) NC_marcarSinCambios();
                }, 0));
            }
        } catch (err) {
            console.error('Error al abrir modal edición:', err);
            Swal.fire('Error', 'Ocurrió un error al cargar la nota de crédito.', 'error');
        }
    };

    function toggleBotonesAccion(habilitar, estado = 'borrador') {
        NC_estadoActual = estado; // usado por NC_eliminar() para el aviso de eliminación forzada
        const esAutorizado = (estado === 'autorizado');
        const esAnulado = (estado === 'anulado');
        const esBorrador = (estado === 'borrador');

        document.getElementById('nc-btn-sri').disabled = !habilitar || esAutorizado || esAnulado;
        document.getElementById('nc-btn-pdf').disabled = !habilitar;
        document.getElementById('nc-btn-xml').disabled = !habilitar;
        document.getElementById('nc-btn-excel').disabled = !habilitar;
        document.getElementById('nc-btn-correo').disabled = !habilitar || !esAutorizado;
        // Guardar sigue activo en una NC emitida: ahí solo actualiza el vendedor (el servidor
        // descarta el resto), igual que en Factura de Venta.
        document.getElementById('btnGuardarNC').disabled = false;

        // Botones footer (Eliminar/Anular). Eliminar también aparece fuera de
        // borrador para el superadmin (nivel 3) — ver NotaCreditoService::eliminar().
        const btnEliminar = document.getElementById('btnEliminarNC');
        const btnAnular = document.getElementById('btnAnularNC');
        const puedeEliminarForzado = !!window.NC_ES_SUPERADMIN && !esBorrador;

        if (btnEliminar) {
            btnEliminar.classList.toggle('d-none', !habilitar || !(esBorrador || puedeEliminarForzado));
            btnEliminar.innerHTML = puedeEliminarForzado
                ? '<i class="bi bi-trash3 me-1"></i> Eliminar (superadmin)'
                : '<i class="bi bi-trash3 me-1"></i> Eliminar';
            btnEliminar.title = puedeEliminarForzado
                ? 'Elimina la NC aunque no esté en borrador. Solo superadmin.'
                : '';
        }
        if (btnAnular) btnAnular.classList.toggle('d-none', !habilitar || !esAutorizado);
    }

    /**
     * Pone la NC en modo solo lectura (campos bloqueados) o edición.
     * Los botones de acción (SRI, PDF, XML, correo, cerrar) NO se tocan aquí:
     * los gestiona toggleBotonesAccion. En modo lectura se ocultan además los
     * controles de edición (agregar/eliminar línea, guardar, registrar cliente).
     */
    function NC_setModoLectura(lock) {
        const modal = document.getElementById('modalNC');
        if (!modal) return;

        modal.classList.toggle('nc-lectura', !!lock);

        const campos = ['nc_fecha_emision', 'nc_id_punto_emision', 'nc_id_bodega',
            'nc_motivo', 'nc_cliente_search', 'nc_factura_search', 'nc_fecha_emision_docs_sustento'];
        campos.forEach(id => {
            const el = document.getElementById(id);
            if (!el) return;
            if (el.tagName === 'SELECT') el.disabled = !!lock;
            else el.readOnly = !!lock;
        });

        // Detalle e información adicional
        modal.querySelectorAll('#nc_detalles_body input, #nc_detalles_body textarea, #nc_detalles_body select, #nc-tbody-info-adicional input')
            .forEach(el => {
                if (el.tagName === 'SELECT') el.disabled = !!lock;
                else el.readOnly = !!lock;
            });

        // Vendedor y Guardar quedan disponibles en modo lectura: en una NC ya emitida lo
        // único que se puede cambiar es el vendedor (ver NotasCreditoController::guardarAjax).
        const selVend = document.getElementById('nc_id_vendedor');
        if (selVend) selVend.disabled = false;
        const btnGuardar = document.getElementById('btnGuardarNC');
        if (btnGuardar) btnGuardar.classList.remove('d-none');
    }

    function setEl(id, prop, val) {
        const el = document.getElementById(id);
        if (el) el[prop] = val;
    }

    function resetInfoAuditoria() {
        setEl('nc_info_created_by', 'textContent', '—');
        setEl('nc_info_created_at', 'textContent', '—');
        setEl('nc_info_updated_by', 'textContent', '—');
        setEl('nc_info_updated_at', 'textContent', '—');
        setEl('nc_info_factura_modificada', 'innerHTML', '');
        setEl('nc_estado_badge', 'innerHTML', '');
    }

    function actualizarBadgeEstado(estado) {
        const badge = document.getElementById('nc_estado_badge');
        if (!badge) return;
        const badgeClass = matchEstadoClass(estado);
        badge.innerHTML = `<span class="badge ${badgeClass} bg-opacity-10 border border-opacity-25">${estado.toUpperCase()}</span>`;
    }

    function matchEstadoClass(estado) {
        return {
            'autorizado': 'bg-success text-success border-success',
            'anulado': 'bg-danger text-danger border-danger',
            'borrador': 'bg-secondary text-secondary border-secondary',
        }[estado] || 'bg-primary text-primary border-primary';
    }

    // Modo de IVA (al subtotal / línea a línea) del establecimiento de la serie elegida;
    // window.nc_calculo_iva es solo el respaldo si el punto no está en el mapa.
    window.NC_modoIva = () => window.CMG_modoIvaPunto(
        document.getElementById('nc_id_punto_emision')?.value, window.nc_calculo_iva
    );

    // Decimales de precio del establecimiento de la serie elegida (misma regla que el IVA);
    // window.nc_dec_p es el respaldo si el punto no está en el mapa.
    window.NC_decPrecio = () => window.CMG_decimalesPunto(
        document.getElementById('nc_id_punto_emision')?.value, 'precio', window.nc_dec_p || 2
    );

    // Decimales de cantidad, misma regla (respaldo: window.nc_dec_c).
    window.NC_decCantidad = () => window.CMG_decimalesPunto(
        document.getElementById('nc_id_punto_emision')?.value, 'cantidad', window.nc_dec_c || 2
    );

    // Cantidad y precio se muestran con los decimales de la configuración de facturación.
    // `redondear` = true cuando el usuario escribe el valor (se ajusta a esos decimales);
    // false al cargar una nota o las líneas de una factura: si el valor guardado trae más
    // decimales significativos que la configuración, se muestra completo para no alterar
    // el importe del documento.
    function NC_fmtDec(valor, dec, redondear) {
        const n = parseFloat(valor);
        if (!isFinite(n)) return (0).toFixed(dec);
        const f = Math.pow(10, dec);
        const red = Math.round(parseFloat((n * f).toPrecision(12))) / f;
        if (redondear || Math.abs(red - n) < 1e-9) return red.toFixed(dec);
        return String(parseFloat(n.toFixed(6)));
    }
    const NC_cantCfg   = (v, redondear = false) => NC_fmtDec(v, window.NC_decCantidad(), redondear);
    const NC_precioCfg = (v, redondear = false) => NC_fmtDec(v, window.NC_decPrecio(), redondear);

    // Al salir del campo: cantidad y precio a los decimales configurados; descuento a 2.
    window.NC_formatearCampo = (inp) => {
        if (!inp || inp.value === '') return;
        if (inp.name === 'det_cantidad[]') inp.value = NC_cantCfg(inp.value, true);
        else if (inp.name === 'det_precio_unitario[]') inp.value = NC_precioCfg(inp.value, true);
        else if (inp.name === 'det_descuento[]') inp.value = NC_fmtDec(inp.value, 2, true);
        window.NC_calcFila(inp);
    };

    // Otra serie puede ser de otro establecimiento, con otros decimales: se vuelve a
    // dar formato a las filas ya cargadas (sin recortar valores guardados).
    function NC_reformatearFilas() {
        if (!tableBody) return;
        tableBody.querySelectorAll('tr.row-det').forEach(tr => {
            const c = tr.querySelector('input[name="det_cantidad[]"]');
            const p = tr.querySelector('input[name="det_precio_unitario[]"]');
            if (c && c.value !== '') c.value = NC_cantCfg(c.value);
            if (p && p.value !== '') p.value = NC_precioCfg(p.value);
        });
    }

    window.NC_cargarSecuencial = () => {
        const idPt = document.getElementById('nc_id_punto_emision').value;
        if (!idPt) return;
        NC_reformatearFilas();
        // Otra serie puede ser de otro establecimiento, con otro modo de cálculo del IVA.
        window.NC_calcFila();
        // ...y con otra configuración de lotes / NUP (columnas del detalle).
        NC_cargarLotesFactura();

        const url = `${BASE_URL}/modulos/notas_credito/getSecuencialAjax?id_punto=${idPt}`;
        fetch(url)
            .then(r => r.json())
            .then(data => {
                if (data.ok) {
                    const padSec = String(data.secuencial).padStart(9, '0');
                    document.getElementById('nc_secuencial').value = padSec;
                    // Números que el generador saltó porque el SRI ya los tiene (NC eliminadas
                    // después de recibidas/autorizadas). Solo en una NC nueva.
                    const esNueva = !document.getElementById('nc_id')?.value;
                }
            });
    };


    // Fila de una NC eliminada (estado:eliminada, solo superadmin): tras restaurarla, app.js
    // emite `documentoSriRestaurado`; aquí se repinta el listado por AJAX en vez de recargar.
    document.addEventListener('documentoSriRestaurado', (ev) => {
        const url = ev.detail?.url || '';
        if (!url.includes('/notas_credito/restaurarAjax')) return;
        if (!document.getElementById('nc-table-body') || typeof window.NC_fetchSearch !== 'function') return;
        ev.preventDefault();
        window.NC_fetchSearch(1);
    });

    // ─── AUTOCOMPLETE CLIENTES ──────────────────────────────────────────────

    const searchCliente = document.getElementById('nc_cliente_search');
    const dropdownCliente = document.getElementById('nc_cliente_dropdown');

    if (searchCliente) {
        searchCliente.addEventListener('input', debounce(async () => {
            const term = searchCliente.value.trim();
            if (term.length < 2) {
                dropdownCliente.classList.add('d-none');
                return;
            }

            const resp = await fetch(`${BASE_URL}/modulos/notas_credito/getClientesAjax?q=${encodeURIComponent(term)}`);
            const data = await resp.json();
            if (data.ok && data.data.length > 0) {
                dropdownCliente.innerHTML = data.data.map(c => `
                    <a href="#" class="list-group-item list-group-item-action py-2" onclick="window.NC_seleccionarCliente(${JSON.stringify(c).replace(/"/g, '&quot;')})">
                        <div class="fw-bold small">${c.nombre}</div>
                        <small class="text-muted" style="font-size:0.7rem;">${c.identificacion}</small>
                    </a>
                `).join('');
                dropdownCliente.classList.remove('d-none');
            } else {
                dropdownCliente.classList.add('d-none');
            }
        }, 300));
    }

    // Enter en la fecha del documento → saltar a Motivo (que ahora va a su derecha).
    const inpFechaDoc = document.getElementById('nc_fecha_emision_docs_sustento');
    if (inpFechaDoc) {
        inpFechaDoc.addEventListener('keydown', (e) => {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            const inpMotivo = document.getElementById('nc_motivo');
            if (inpMotivo) inpMotivo.focus();
        });
    }

    // Habilita/inhabilita la sección de "documento a modificar" según haya cliente.
    function NC_setFacturaHabilitada(habilitar) {
        const inpFactura = document.getElementById('nc_factura_search');
        const inpFecha   = document.getElementById('nc_fecha_emision_docs_sustento');
        if (inpFactura) {
            inpFactura.disabled = !habilitar;
            inpFactura.placeholder = habilitar
                ? 'Buscar factura del cliente o escribir el número...'
                : 'Seleccione un cliente primero...';
        }
        if (inpFecha) inpFecha.disabled = !habilitar;
    }

    window.NC_seleccionarCliente = (c, opciones = {}) => {
        if (c.identificacion === '9999999999999') {
            Swal.fire('Atención', 'No se puede emitir una Nota de Crédito a Consumidor Final.', 'warning');
            document.getElementById('nc_cliente_search').value = '';
            document.getElementById('nc_id_cliente').value = '';
            return;
        }
        document.getElementById('nc_id_cliente').value = c.id;
        searchCliente.value = c.nombre;
        if (dropdownCliente) dropdownCliente.classList.add('d-none');

        // Vendedor asignado al cliente (el usuario puede cambiarlo después). Si el cliente
        // no tiene o su vendedor no está activo, queda en «Seleccione...».
        const selVend = document.getElementById('nc_id_vendedor');
        if (selVend) {
            NC_setVendedor(null);
            const idVend = c.id_vendedor ? String(c.id_vendedor) : '';
            if (idVend && Array.from(selVend.options).some(o => o.value === idVend)) selVend.value = idVend;
        }

        // Info detallada del cliente
        setEl('nc_lbl_cliente_ruc', 'textContent', c.identificacion || '');
        setEl('nc_lbl_cliente_direccion', 'textContent', c.direccion || '');
        setEl('nc_lbl_cliente_correo', 'textContent', c.email || '');
        const infoCli = document.getElementById('nc_info_cliente');
        if (infoCli) infoCli.classList.remove('d-none');
        window.NC_CLIENTE_RUC = (c.identificacion || '').trim();

        // Correo del cliente como información adicional (fila fija)
        NC_actualizarCorreoCliente(c.email || '');

        // Campos de la pestaña SRI (usados como default al "Enviar por correo"): solo se
        // llenaban al cargar el documento; si se cambiaba el cliente en la misma edición
        // quedaban con los datos del cliente anterior.
        const elCorreoSri = document.getElementById('nc-sri-correo-cliente');
        if (elCorreoSri) elCorreoSri.value = c.email || '';
        const elIdentifSri = document.getElementById('nc-sri-identificacion-cliente');
        if (elIdentifSri) elIdentifSri.value = c.identificacion || '';

        // Habilitar el documento a modificar
        NC_setFacturaHabilitada(true);

        // Si el cambio viene de elegir un cliente (no al cargar una factura),
        // limpiar el documento previo para evitar inconsistencias.
        if (!opciones.conservarDoc) {
            const inpFactura = document.getElementById('nc_factura_search');
            const inpFecha   = document.getElementById('nc_fecha_emision_docs_sustento');
            if (inpFactura) inpFactura.value = '';
            if (inpFecha)   inpFecha.value = '';
            setEl('nc_info_factura_modificada', 'innerHTML', '');
            // Aún no hay factura del sistema cargada: dejar la grilla con una
            // línea vacía lista para ingresar manualmente.
            NC_grillaListaParaIngresar();
            // Tras elegir el cliente, llevar el cursor a la factura.
            if (inpFactura) inpFactura.focus();
        }
    };

    // Deja la grilla de detalles con una sola línea vacía lista para capturar.
    function NC_grillaListaParaIngresar() {
        if (!tableBody) return;
        NC_limpiarDropdownsProducto();
        tableBody.innerHTML = '';
        agregarFila();
        calcTotales();
    }

    // ─── AUTOCOMPLETE FACTURAS ─────────────────────────────────────────────

    const searchFactura = document.getElementById('nc_factura_search');
    const dropdownFactura = document.getElementById('nc_factura_dropdown');

    // Normaliza una fecha (puede venir como 'YYYY-MM-DD HH:MM:SS' o ISO) a 'YYYY-MM-DD'.
    function NC_fechaSoloDia(f) {
        if (!f) return '';
        return String(f).split(' ')[0].split('T')[0];
    }

    // Máscara de comprobante 000-000-000000000 (3-3-9) para entrada manual.
    // Hasta 9 dígitos sin guiones se dejan tal cual: es un secuencial y así se busca
    // la factura por su número (antes "1311" se convertía en "131-1" y no encontraba nada).
    function NC_aplicarMascaraNroDoc(el) {
        if (!el) return;
        el.addEventListener('input', (e) => {
            const conGuion = e.target.value.includes('-');
            let v = e.target.value.replace(/\D/g, '');
            if (v.length > 15) v = v.slice(0, 15);
            if (!conGuion && v.length <= 9) { e.target.value = v; return; }
            let res = '';
            if (v.length > 0) res += v.slice(0, 3);
            if (v.length > 3) res += '-' + v.slice(3, 6);
            if (v.length > 6) res += '-' + v.slice(6, 15);
            e.target.value = res;
        });
        el.addEventListener('blur', (e) => {
            const parts = e.target.value.split('-');
            if (parts.length === 1 && parts[0].length > 0) {
                const v = parts[0];
                if (v.length <= 9) e.target.value = `001-001-${v.padStart(9, '0')}`;
            } else if (parts.length === 3) {
                e.target.value = `${parts[0].padStart(3, '0')}-${parts[1].padStart(3, '0')}-${parts[2].padStart(9, '0')}`;
            }
        });
    }

    // Carga el listado de documentos (facturas + saldos iniciales) del cliente seleccionado.
    async function NC_cargarFacturasCliente(term = '') {
        // En modo lectura no se permite cambiar el documento a modificar.
        if (searchFactura && (searchFactura.readOnly || searchFactura.disabled)) {
            dropdownFactura.classList.add('d-none');
            return;
        }
        const idCliente = document.getElementById('nc_id_cliente').value;
        if (!idCliente) {
            dropdownFactura.classList.add('d-none');
            return;
        }

        const url = `${BASE_URL}/modulos/notas_credito/buscarFacturasAjax?q=${encodeURIComponent(term)}&id_cliente=${idCliente}`;
        try {
            const resp = await fetch(url);
            const data = await resp.json();
            if (data.ok && data.data.length > 0) {
                dropdownFactura.innerHTML = data.data.map(f => {
                    const json = JSON.stringify(f).replace(/"/g, '&quot;');
                    const esSaldo = f.origen === 'saldo_inicial';
                    const badge = esSaldo
                        ? '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25" style="font-size:0.62rem;">SALDO INICIAL</span>'
                        : `<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25" style="font-size:0.62rem;">${(f.estado || '').toUpperCase()}</span>`;
                    const total = parseFloat(f.importe_total || 0).toFixed(2);
                    const saldo = parseFloat(f.saldo || 0).toFixed(2);
                    return `
                        <a href="#" class="list-group-item list-group-item-action py-2" onclick="window.NC_seleccionarFactura(${json})">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="fw-bold small">${f.num}</span>
                                ${badge}
                            </div>
                            <small class="text-muted" style="font-size:0.7rem;"><i class="bi bi-calendar me-1"></i>${NC_fechaSoloDia(f.fecha_emision)} &middot; Total $${total} &middot; <span class="text-danger fw-semibold">Saldo $${saldo}</span></small>
                        </a>
                    `;
                }).join('');
                dropdownFactura.classList.remove('d-none');
            } else {
                dropdownFactura.innerHTML = '<div class="list-group-item small text-muted py-2"><i class="bi bi-info-circle me-1"></i>Sin documentos con saldo pendiente para este cliente. Puede escribir el número manualmente.</div>';
                dropdownFactura.classList.remove('d-none');
            }
        } catch (e) {
            console.error('Error al buscar documentos del cliente:', e);
            dropdownFactura.classList.add('d-none');
        }
    }

    if (searchFactura) {
        // Máscara 000-000-000000000 en la entrada manual del número de documento.
        NC_aplicarMascaraNroDoc(searchFactura);
        // Al escribir: el valor tecleado ES el num_doc_modificado (entrada manual)
        // y a la vez se filtra el listado de documentos del cliente.
        searchFactura.addEventListener('input', debounce(() => {
            NC_cargarFacturasCliente(searchFactura.value.trim());
        }, 300));
        // Al enfocar: mostrar todos los documentos del cliente.
        searchFactura.addEventListener('focus', () => {
            NC_cargarFacturasCliente(searchFactura.value.trim());
        });
        // Al completar manualmente el documento (commit con 'change'): limpiar la
        // grilla y dejar una línea lista para capturar. La selección desde el
        // dropdown fija el valor por código (no dispara 'change'), por lo que no
        // afecta a los detalles cargados de una factura del sistema.
        searchFactura.addEventListener('change', () => {
            NC_grillaListaParaIngresar();
        });
        // Cerrar el dropdown al hacer clic fuera.
        document.addEventListener('click', (e) => {
            if (dropdownFactura && !dropdownFactura.contains(e.target) && e.target !== searchFactura) {
                dropdownFactura.classList.add('d-none');
            }
        });
    }

    window.NC_seleccionarFactura = async (f) => {
        if (f.cliente_ruc === '9999999999999') {
            Swal.fire('Atención', 'No se puede emitir una Nota de Crédito a un documento de Consumidor Final.', 'warning');
            return;
        }
        const fechaDia = NC_fechaSoloDia(f.fecha_emision);
        // Desde Factura de Venta el número llega en partes (establecimiento, punto, secuencial).
        const numDePartes = (f.establecimiento && f.punto_emision && f.secuencial)
            ? `${String(f.establecimiento).padStart(3, '0')}-${String(f.punto_emision).padStart(3, '0')}-${String(f.secuencial).padStart(9, '0')}`
            : '';
        searchFactura.value = f.num_doc || f.num || numDePartes;
        document.getElementById('nc_fecha_emision_docs_sustento').value = fechaDia;
        dropdownFactura.classList.add('d-none');
        // Tras elegir la factura, llevar el cursor a la fecha del documento.
        document.getElementById('nc_fecha_emision_docs_sustento').focus();

        const esSaldo = f.origen === 'saldo_inicial';
        const tipoLbl = esSaldo ? 'SALDO INICIAL' : (f.estado || '').toUpperCase();

        // Vendedor de la factura modificada (la NC se le descuenta a quien hizo la venta, aunque
        // el cliente tenga hoy otro vendedor). Saldo inicial o factura sin vendedor: se deja el
        // que ya había (el del cliente). Si está inactivo, NC_setVendedor lo muestra marcado.
        if (!esSaldo && f.id_vendedor) NC_setVendedor(f.id_vendedor, f.vendedor_nombre || '');
        document.getElementById('nc_info_factura_modificada').innerHTML = `
            <div class="d-flex gap-3 flex-wrap">
                <span><i class="bi bi-calendar me-1"></i> ${fechaDia}</span>
                <span><i class="bi bi-cash me-1"></i> $${parseFloat(f.importe_total || 0).toFixed(2)}</span>
                <span class="${esSaldo ? 'text-warning' : 'text-primary'} fw-bold">${tipoLbl}</span>
            </div>
        `;

        if (esSaldo) {
            // Los saldos iniciales no tienen detalle de productos: dejar una línea
            // vacía lista para que el usuario capture los ítems manualmente.
            NC_grillaListaParaIngresar();
            return;
        }

        try {
            const resp = await fetch(`${BASE_URL}/modulos/notas_credito/getFacturaDetallesAjax?id_factura=${f.id}`);
            const result = await resp.json();
            if (result.ok) {
                renderDetallesFromFactura(result.detalles);
                NC_cargarLotesFactura();
                calcTotales();
            }
        } catch (e) {
            console.error('Error al cargar detalles de factura:', e);
        }
    };

    // ─── MANEJO DE DETALLES ────────────────────────────────────────────────

    /**
     * Resuelve el id de la tarifa IVA a partir de los impuestos del detalle.
     * Orden: id_tarifa_iva directo → código SRI + porcentaje → solo código → solo porcentaje.
     * El código va antes que el porcentaje porque varias tarifas comparten 0%
     * (0%, Exento, No objeto): por porcentaje la NC salía con el código equivocado.
     * El catálogo incluye inactivas, así que una factura con 12% (cód. 2) conserva su 12%.
     * Si no encuentra nada, retorna el id de la primera tarifa activa.
     */
    function resolverIdTarifa(impuestos, id_tarifa_iva_directo) {
        // 1. Si viene directo el id
        if (id_tarifa_iva_directo && id_tarifa_iva_directo > 0) return id_tarifa_iva_directo;

        if (impuestos && impuestos.length > 0) {
            // Solo el IVA (codigo_impuesto 2): la línea puede traer también ICE u otros.
            const imp = impuestos.find(i => String(i.codigo_impuesto ?? '2') === '2');
            if (imp) {
                // 2. Si el impuesto ya trae id_tarifa_iva
                if (imp.id_tarifa_iva) return imp.id_tarifa_iva;
                const cod = (imp.codigo_porcentaje ?? '') !== '' ? String(imp.codigo_porcentaje).trim() : null;
                const pct = parseFloat(imp.tarifa);
                const mismoPct = t => !isNaN(pct) && Math.abs(parseFloat(t.porcentaje_iva) - pct) < 0.001;
                // 3. Código SRI y porcentaje a la vez
                let found = cod !== null ? listadoTarifasIva.find(t => String(t.codigo).trim() === cod && mismoPct(t)) : null;
                // 4. Solo código SRI
                if (!found && cod !== null) found = listadoTarifasIva.find(t => String(t.codigo).trim() === cod);
                // 5. Solo porcentaje (impuesto sin código)
                if (!found && !isNaN(pct)) found = listadoTarifasIva.find(mismoPct);
                if (found) return found.id;
            }
        }

        // 6. Fallback: primera tarifa ACTIVA (el catálogo ahora incluye inactivas)
        const act = listadoTarifasIva.find(t => t.status == 1 || t.status === '1');
        return act ? act.id : (listadoTarifasIva.length > 0 ? listadoTarifasIva[0].id : 0);
    }

    function renderDetallesFromFactura(detalles) {
        NC_limpiarDropdownsProducto();
        tableBody.innerHTML = '';
        NC_CARGANDO_FILAS = true;
        try {
        ncDet().pausarAjuste(true);   // carga en bloque: los altos se miden al final
        detalles.forEach(d => {
            const idTarifa = resolverIdTarifa(d.impuestos, d.id_tarifa_iva);
            agregarFila({
                // Oculto: la línea de la factura de la que viene el ítem. El servidor toma de
                // ahí el lote / NUP / caducidad que la nota devuelve al inventario.
                id_venta_detalle: d.id,
                id_producto: d.id_producto,
                codigo_principal: d.codigo_principal,
                descripcion: d.descripcion,
                cantidad: d.cantidad,
                precio_unitario: d.precio_unitario,
                descuento: d.descuento,
                id_tarifa_iva: idTarifa
            });
        });
        } finally {
            NC_CARGANDO_FILAS = false;
            ncDet().pausarAjuste(false);
        }
        calcTotales();
    }

    function renderDetalles(detalles) {
        NC_limpiarDropdownsProducto();
        tableBody.innerHTML = '';
        NC_CARGANDO_FILAS = true;
        try {
        ncDet().pausarAjuste(true);   // carga en bloque: los altos se miden al final
        detalles.forEach(d => {
            const idTarifa = resolverIdTarifa(d.impuestos, d.id_tarifa_iva);
            agregarFila({ ...d, id_tarifa_iva: idTarifa });
        });
        } finally {
            NC_CARGANDO_FILAS = false;
            ncDet().pausarAjuste(false);
        }
        calcTotales();
    }

    // ─── LOTE / NUP DE LA DEVOLUCIÓN ───────────────────────────────────────
    // Si el establecimiento de la serie exige lote y/o NUP (Empresa → Facturación), el detalle
    // muestra las columnas Lote / NUP con los que salieron en la factura modificada y lo que aún
    // se puede devolver de cada uno; el usuario elige a cuál regresa la mercadería. El servidor
    // vuelve a validar al guardar (InventarioService::tramosLoteElegido). Sin elección, la
    // devolución se reparte sola como siempre.
    let NC_LOTES = { lotes: false, nup: false, productos: {} };
    let NC_lotesToken = 0;

    const NC_escAttr = (s) => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const NC_fmtCant = (n) => String(Math.round((parseFloat(n) || 0) * 1e6) / 1e6);
    // 'sin_lote' es el centinela que graba la factura cuando el lote no era obligatorio.
    const NC_loteReal = (v) => { const s = String(v ?? '').trim(); return s === 'sin_lote' ? '' : s; };

    async function NC_cargarLotesFactura() {
        const tabla = document.getElementById('nc_tabla_detalle');
        if (!tabla) return;
        const token = ++NC_lotesToken;
        const params = new URLSearchParams({
            num_doc: (document.getElementById('nc_factura_search')?.value || '').trim(),
            id_punto_emision: document.getElementById('nc_id_punto_emision')?.value || '',
            id_nc: document.getElementById('nc_id')?.value || ''
        });
        let res = null;
        try {
            res = await (await fetch(`${BASE_URL}/modulos/notas_credito/getLotesDevolucionAjax?${params}`, { cache: 'no-store' })).json();
        } catch (e) {
            console.error('Error al cargar lotes de la factura:', e);
        }
        if (token !== NC_lotesToken) return;   // llegó la respuesta de una petición anterior
        NC_LOTES = (res && res.ok)
            ? { lotes: !!res.lotes, nup: !!res.nup, productos: res.productos || {} }
            : { lotes: false, nup: false, productos: {} };
        tabla.classList.toggle('nc-con-lote', NC_LOTES.lotes);
        tabla.classList.toggle('nc-con-nup', NC_LOTES.nup);
        tableBody.querySelectorAll('tr.row-det').forEach(NC_pintarLotesFila);
    }

    // Llena los selectores Lote / NUP de una fila con los de su producto en la factura,
    // conservando lo ya elegido (o lo que traía la línea de la factura / la nota guardada).
    function NC_pintarLotesFila(tr) {
        const selLote = tr.querySelector('select[name="det_lote[]"]');
        const selNup  = tr.querySelector('select[name="det_nup[]"]');
        if (!selLote || !selNup) return;
        const idProd = tr.querySelector('input[name="det_id_producto[]"]')?.value || '';
        const lista  = (idProd && NC_LOTES.productos[idProd]) || [];

        const preLote = selLote.value || selLote.dataset.pre || '';
        const lotes = [];
        lista.forEach(l => {
            if (!l.lote) return;
            let g = lotes.find(x => x.lote === l.lote);
            if (!g) lotes.push(g = { lote: l.lote, caducidad: l.caducidad, disponible: 0 });
            g.disponible += parseFloat(l.disponible) || 0;
            if (!g.caducidad && l.caducidad) g.caducidad = l.caducidad;
        });
        let opts = lotes.length ? '<option value="">Seleccione…</option>' : '<option value="">—</option>';
        opts += lotes.map(g => `<option value="${NC_escAttr(g.lote)}">${NC_escAttr(g.lote)}`
            + `${g.caducidad ? ' · vence ' + NC_escAttr(g.caducidad) : ''} · disp. ${NC_fmtCant(g.disponible)}</option>`).join('');
        // Lote guardado que ya no está en la lista (nota emitida, factura sin salida registrada).
        if (preLote && !lotes.some(g => g.lote === preLote)) {
            opts += `<option value="${NC_escAttr(preLote)}">${NC_escAttr(preLote)}</option>`;
        }
        selLote.innerHTML = opts;
        selLote.value = preLote;
        selLote.dataset.pre = '';

        const preNup = selNup.value || selNup.dataset.pre || '';
        const loteSel = selLote.value;
        const nups = lista.filter(l => l.nup && (!loteSel || l.lote === loteSel));
        let optsN = nups.length ? '<option value="">Seleccione…</option>' : '<option value="">—</option>';
        optsN += nups.map(l => `<option value="${NC_escAttr(l.nup)}" data-lote="${NC_escAttr(l.lote)}">${NC_escAttr(l.nup)}`
            + ` · disp. ${NC_fmtCant(l.disponible)}</option>`).join('');
        if (preNup && !nups.some(l => l.nup === preNup)) {
            optsN += `<option value="${NC_escAttr(preNup)}">${NC_escAttr(preNup)}</option>`;
        }
        selNup.innerHTML = optsN;
        selNup.value = preNup;
        selNup.dataset.pre = '';
    }

    window.NC_cambioLoteFila = (sel) => {
        const tr = sel.closest('tr');
        if (!tr) return;
        if (sel.name === 'det_lote[]') {
            // Otro lote: el NUP elegido puede no ser de ese lote.
            const selNup = tr.querySelector('select[name="det_nup[]"]');
            if (selNup) selNup.value = '';
            NC_pintarLotesFila(tr);
        } else if (sel.value) {
            // Elegir un NUP fija su lote.
            const lote = sel.selectedOptions[0]?.dataset.lote || '';
            const selLote = tr.querySelector('select[name="det_lote[]"]');
            if (selLote && lote && NC_LOTES.lotes) selLote.value = lote;
        }
    };

    // Lote / NUP elegidos en una fila (vacíos si la columna no está activa).
    function NC_loteFila(tr) {
        return {
            lote: NC_LOTES.lotes ? (tr.querySelector('select[name="det_lote[]"]')?.value || '') : '',
            nup:  NC_LOTES.nup   ? (tr.querySelector('select[name="det_nup[]"]')?.value || '')  : ''
        };
    }

    // Acepta datos opcionales: el botón "Agregar línea" la llama sin argumentos
    // (fila en blanco) y la restauración del borrador la llama con la línea guardada.
    window.NC_agregarFila = (data) => {
        agregarFila(data && !(data instanceof Event) ? data : {});
    };

    function agregarFila(data = {}) {
        const tr = document.createElement('tr');
        tr.className = 'row-det';
        
        const idProducto = data.id_producto || '';
        const idVentaDetalle = data.id_venta_detalle || '';
        const codigoPrincipal = data.codigo_principal || '';
        const descripcion = data.descripcion || '';
        const cantidad = data.cantidad || 0;
        const precioUnitario = data.precio_unitario || 0;
        const descuento = data.descuento || 0;
        const idTarifaIva = data.id_tarifa_iva || 1;
        // Lote / NUP: el elegido (borrador local), el de la nota guardada o el de la línea de la factura.
        const loteIni = NC_loteReal(data.lote_elegido ?? data.numero_lote);
        const nupIni  = String(data.nup_elegido ?? data.nup ?? '').trim();
        // Cantidad, precio y descuento no admiten negativos: el signo "-" (y la "e" de
        // notación científica) dejaban el subtotal de la línea en negativo al escribir.
        const sinNegativos = `min="0" onkeydown="if(event.key==='-'||event.key==='e'||event.key==='E')event.preventDefault()"`;

        tr.innerHTML = `
            <td class="ps-3">
                <input type="hidden" name="det_id_producto[]" value="${idProducto}">
                <input type="hidden" name="det_id_venta_detalle[]" value="${idVentaDetalle}">
                <input type="text" name="det_codigo_principal[]" class="form-control form-control-sm input-detalle input-codigo" value="${String(codigoPrincipal).replace(/"/g, '&quot;')}" placeholder="Código" autocomplete="off">
            </td>
            <td class="position-relative">
                <textarea rows="2" name="det_descripcion[]" class="form-control form-control-sm input-detalle input-descripcion" placeholder="Buscar producto/servicio o escribir..." autocomplete="off"></textarea>
            </td>
            <td class="nc-col-lote">
                <select name="det_lote[]" class="form-select form-select-sm input-detalle" style="font-size:0.75rem;" data-pre="${NC_escAttr(loteIni)}" onchange="window.NC_cambioLoteFila(this)"></select>
            </td>
            <td class="nc-col-nup">
                <select name="det_nup[]" class="form-select form-select-sm input-detalle" style="font-size:0.75rem;" data-pre="${NC_escAttr(nupIni)}" onchange="window.NC_cambioLoteFila(this)"></select>
            </td>
            <td>
                <input type="number" name="det_cantidad[]" class="form-control form-control-sm input-detalle text-center" value="${NC_cantCfg(cantidad)}" step="any" ${sinNegativos} oninput="window.NC_calcFila(this)" onchange="window.NC_formatearCampo(this)">
            </td>
            <td>
                <input type="number" name="det_precio_unitario[]" class="form-control form-control-sm input-detalle text-end" value="${NC_precioCfg(precioUnitario)}" step="any" ${sinNegativos} oninput="window.NC_calcFila(this)" onchange="window.NC_formatearCampo(this)">
            </td>
            <td>
                <input type="number" name="det_descuento[]" class="form-control form-control-sm input-detalle text-end text-danger" value="${NC_fmtDec(descuento, 2, false)}" step="any" ${sinNegativos} oninput="window.NC_calcFila(this)" onchange="window.NC_formatearCampo(this)">
            </td>
            <td>
                <select name="det_id_tarifa_iva[]" class="form-select form-select-sm input-detalle text-center" onchange="window.NC_calcFila(this)">
                    ${listadoTarifasIva.filter(t => t.status == 1 || t.status === '1' || t.id == idTarifaIva).map(t => `<option value="${t.id}" data-porcentaje="${t.porcentaje_iva}" data-codigo="${t.codigo}" ${t.id == idTarifaIva ? 'selected' : ''}>${t.tarifa}</option>`).join('')}
                </select>
            </td>
            <td class="text-end pe-4 align-middle nc-fila-total">0.00</td>
            <td class="text-center p-0 align-middle" style="width: 40px;">
                <button type="button" class="btn btn-link btn-sm text-danger p-0 shadow-none border-0 nc-edit-only" onclick="window.NC_removerFila(this)" title="Eliminar ítem">
                    <i class="bi bi-trash3 fs-6"></i>
                </button>
            </td>
        `;
        
        // Quitar el aviso de tabla vacía («No hay items.» / «Seleccione una factura…») antes de la primera línea.
        const aviso = tableBody.firstElementChild;
        if (aviso && !aviso.classList.contains('row-det')) aviso.remove();
        tableBody.appendChild(tr);

        // Descripción completa, como en Factura de Venta: textarea que crece en alto con
        // su texto. El valor va por .value (no interpolado en el HTML): comillas o "<"
        // del texto ya no rompen la fila.
        const taDesc = tr.querySelector('[name="det_descripcion[]"]');
        ncDet().engancharDescripcion(taDesc);
        taDesc.value = descripcion;
        // Sin saltos de línea (el SRI la recibe como un solo texto): Enter no escribe
        // uno y, al salir, se colapsan los espacios y saltos de un texto pegado.
        taDesc.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
        taDesc.addEventListener('blur', () => {
            const limpio = taDesc.value.replace(/\s+/g, ' ').trim();
            if (limpio !== taDesc.value) taDesc.value = limpio;
        });

        NC_pintarLotesFila(tr);
        NC_attachProductoAutocomplete(tr);
        window.NC_calcFila(tr.querySelector('input[name="det_cantidad[]"]'));
    }

    // Quita los dropdowns de productos colgados del <body> antes de reconstruir
    // la grilla, para no dejar elementos huérfanos.
    function NC_limpiarDropdownsProducto() {
        if (!tableBody) return;
        tableBody.querySelectorAll('tr').forEach(tr => { if (tr._ncDdProd) tr._ncDdProd.remove(); });
    }

    // Autocomplete de productos/servicios sobre los campos código y descripción de la fila.
    function NC_attachProductoAutocomplete(tr) {
        const inpDesc = tr.querySelector('[name="det_descripcion[]"]');
        const inpId   = tr.querySelector('input[name="det_id_producto[]"]');
        if (!inpDesc) return;
        let inpActivo = inpDesc;   // input bajo el cual se posiciona el dropdown

        // El dropdown se cuelga del <body> con position:fixed para escapar el
        // overflow de la tabla/modal. Se crea recién cuando la fila busca algo: antes
        // cada fila creaba el suyo al nacer (500 divs en el <body> por una nota grande).
        let dd = null;
        function obtenerDd() {
            if (dd) return dd;
            dd = document.createElement('div');
            dd.className = 'list-group shadow d-none nc-dd-prod';
            dd.style.cssText = 'position:fixed;z-index:20000;min-width:320px;max-height:240px;overflow-y:auto;background:#fff;border:1px solid #dee2e6;border-radius:0 0 6px 6px;box-shadow:0 4px 16px rgba(0,0,0,.12);';
            document.body.appendChild(dd);
            tr._ncDdProd = dd;   // referencia para limpieza al eliminar la fila
            dd._ncTr = tr;       // referencia inversa para la selección
            dd._ncPosicionar = posicionar;
            dd._ncInputs = [inpDesc, inpCod].filter(Boolean);
            return dd;
        }

        function posicionar() {
            if (!dd) return;
            const r = inpActivo.getBoundingClientRect();
            dd.style.top   = r.bottom + 'px';
            dd.style.left  = r.left + 'px';
            dd.style.width = Math.max(r.width, 320) + 'px';
        }

        const inpCod = tr.querySelector('input[name="det_codigo_principal[]"]');
        const inpVd  = tr.querySelector('input[name="det_id_venta_detalle[]"]');
        let timer;
        const buscar = (inp) => {
            clearTimeout(timer);
            inpActivo = inp;
            // Al editar manualmente el código o la descripción se rompe el vínculo con el
            // producto y con la línea de la factura de la que venía el ítem. Si se edita la
            // descripción, el código deja de corresponder y se limpia; si se edita el código,
            // la descripción se conserva (puede ser un ítem libre con código propio).
            if (inpId) inpId.value = '';
            if (inpVd) inpVd.value = '';
            // Sin producto no hay lote que elegir.
            const conLote = tr.querySelector('select[name="det_lote[]"]');
            if (conLote && (conLote.value || conLote.options.length > 1)) {
                tr.querySelectorAll('select[name="det_lote[]"], select[name="det_nup[]"]').forEach(s => { s.value = ''; s.dataset.pre = ''; });
                NC_pintarLotesFila(tr);
            }
            if (inp === inpDesc && inpCod) inpCod.value = '';
            const q = inp.value.trim();
            if (q.length < (inp === inpCod ? 1 : 2)) { if (dd) dd.classList.add('d-none'); return; }
            timer = setTimeout(async () => {
                const dd = obtenerDd();
                try {
                    const res = await (await fetch(`${BASE_URL}/modulos/notas_credito/getProductosAjax?q=${encodeURIComponent(q)}`)).json();
                    if (!res.ok || !res.data || !res.data.length) {
                        dd.innerHTML = '<div class="list-group-item text-muted small py-2 px-3">Sin resultados — puede dejar la descripción manual.</div>';
                    } else {
                        // El producto no viaja serializado dentro del onclick (un apóstrofo lo rompía).
                        dd.innerHTML = res.data.map((p, i) =>
                            `<div class="list-group-item list-group-item-action py-1 px-3" style="font-size:0.8rem;cursor:pointer;" data-idx="${i}">
                                <span class="fw-semibold">${(p.codigo || '')} — ${(p.nombre || '')}</span>
                                <span class="text-muted ms-2 float-end">$${parseFloat(p.precio_base || 0).toFixed(2)}</span>
                            </div>`
                        ).join('');
                        dd.querySelectorAll('[data-idx]').forEach(el => {
                            el.addEventListener('click', () => window.NC_seleccionarProducto(el, res.data[+el.dataset.idx]));
                        });
                    }
                    posicionar();
                    dd.classList.remove('d-none');
                } catch (e) { console.error('Error al buscar productos NC:', e); }
            }, 280);
        };
        inpDesc.addEventListener('input', () => buscar(inpDesc));
        if (inpCod) inpCod.addEventListener('input', () => buscar(inpCod));

        // Un solo listener de scroll por tabla (antes uno por fila, que se acumulaban
        // cada vez que se abría otra nota). Reposiciona el dropdown abierto, si hay.
        const tabla = tr.closest('.table-responsive');
        if (tabla && !tabla._ncScrollDd) {
            tabla._ncScrollDd = true;
            tabla.addEventListener('scroll', () => {
                document.querySelectorAll('.nc-dd-prod:not(.d-none)').forEach(d => d._ncPosicionar && d._ncPosicionar());
            });
        }
    }

    // Cerrar el dropdown de productos abierto al hacer clic fuera. UN solo listener
    // para toda la página: antes cada fila registraba el suyo en document y nunca se
    // quitaba, así que con 500 líneas cada clic corría 500 funciones, y se sumaban
    // otras 500 cada vez que se abría otra nota.
    document.addEventListener('click', (e) => {
        document.querySelectorAll('.nc-dd-prod:not(.d-none)').forEach(d => {
            const dentro = d.contains(e.target) || (d._ncInputs || []).some(i => i.contains(e.target));
            if (!dentro) d.classList.add('d-none');
        });
    });

    window.NC_seleccionarProducto = (el, p) => {
        const dd = el.closest('.list-group');
        const tr = dd && dd._ncTr;
        if (!tr) return;

        const inpId   = tr.querySelector('input[name="det_id_producto[]"]');
        const inpCod  = tr.querySelector('input[name="det_codigo_principal[]"]');
        const inpDesc = tr.querySelector('[name="det_descripcion[]"]');
        const inpCant = tr.querySelector('input[name="det_cantidad[]"]');
        const inpPrec = tr.querySelector('input[name="det_precio_unitario[]"]');
        const selIva  = tr.querySelector('select[name="det_id_tarifa_iva[]"]');

        if (inpId)   inpId.value = p.id || '';
        if (inpCod)  inpCod.value = p.codigo || '';
        if (inpDesc) inpDesc.value = p.nombre || '';
        if (inpCant && (!inpCant.value || parseFloat(inpCant.value) <= 0)) inpCant.value = NC_cantCfg(1);
        if (inpPrec) inpPrec.value = NC_precioCfg(p.precio_base || 0, true);

        // Asignar tarifa IVA: por id directo y, como respaldo, por porcentaje.
        if (selIva) {
            let opt = p.tarifa_iva ? Array.from(selIva.options).find(o => o.value == p.tarifa_iva) : null;
            if (!opt && p.porcentaje_iva_final != null) {
                const pct = parseFloat(p.porcentaje_iva_final);
                opt = Array.from(selIva.options).find(o => Math.abs(parseFloat(o.dataset.porcentaje || 0) - pct) < 0.001);
            }
            if (opt) selIva.value = opt.value;
        }

        dd.classList.add('d-none');
        // Otro producto: sus lotes son otros.
        tr.querySelectorAll('select[name="det_lote[]"], select[name="det_nup[]"]').forEach(s => { s.value = ''; s.dataset.pre = ''; });
        NC_pintarLotesFila(tr);
        window.NC_calcFila(inpCant || inpPrec);
        if (inpCant) inpCant.focus();
    };

    window.NC_removerFila = (btn) => {
        const tr = btn.closest('tr');
        if (tr && tr._ncDdProd) tr._ncDdProd.remove();   // limpiar dropdown colgado del body
        tr.remove();
        if (tableBody.children.length === 0) {
            tableBody.innerHTML = '<tr><td colspan="10" class="text-center py-4 text-muted">No hay items.</td></tr>';
        }
        calcTotales();
    };

    // ─── INFORMACIÓN ADICIONAL ─────────────────────────────────────────────────

    const NC_INFO_INPUT_STYLE = 'padding:0 4px;height:20px;font-size:0.78rem;';

    window.NC_agregarInfoAdicional = (concepto = '', detalle = '') => {
        const tbody = document.getElementById('nc-tbody-info-adicional');
        if (!tbody) return;
        const tr = document.createElement('tr');
        tr.className = 'row-info-adicional-nc';
        // maxlength: notas_credito_adicional.nombre es VARCHAR(300) y valor VARCHAR(500).
        tr.innerHTML = `
            <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-concepto-nc" style="${NC_INFO_INPUT_STYLE}" maxlength="300" placeholder="Concepto..." value="${(concepto || '').replace(/"/g, '&quot;')}"></td>
            <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-detalle-nc" style="${NC_INFO_INPUT_STYLE}" maxlength="500" placeholder="Detalle..." value="${(detalle || '').replace(/"/g, '&quot;')}"></td>
            <td class="p-0 text-center pe-1">
                <button type="button" class="btn btn-link btn-sm p-0 m-0 text-danger shadow-none nc-edit-only" onclick="this.closest('tr').remove();">
                    <i class="bi bi-x-circle-fill"></i>
                </button>
            </td>`;
        // Insertar antes de la fila fija (correo del cliente) si existe.
        const filaFija = tbody.querySelector('tr[data-tipo]');
        if (filaFija) tbody.insertBefore(tr, filaFija);
        else tbody.appendChild(tr);
        if (!concepto) tr.querySelector('.input-info-concepto-nc').focus();
    };

    // Fila fija con el correo del cliente; se actualiza al cambiar de cliente.
    function NC_actualizarCorreoCliente(email) {
        const tbody = document.getElementById('nc-tbody-info-adicional');
        if (!tbody) return;
        let fila = tbody.querySelector('tr[data-tipo="correo-cliente"]');
        if (!email) { if (fila) fila.remove(); return; }

        if (fila) {
            fila.querySelector('.input-info-detalle-nc').value = email;
        } else {
            fila = document.createElement('tr');
            fila.className = 'row-info-adicional-nc';
            fila.dataset.tipo = 'correo-cliente';
            fila.innerHTML = `
                <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-concepto-nc" style="${NC_INFO_INPUT_STYLE}" value="Correo del cliente" readonly></td>
                <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-detalle-nc" style="${NC_INFO_INPUT_STYLE}" maxlength="500" value="${(email || '').replace(/"/g, '&quot;')}"></td>
                <td class="p-0 text-center pe-1"><span class="text-muted small" title="Se actualiza al cambiar el cliente"><i class="bi bi-lock-fill"></i></span></td>`;
            tbody.appendChild(fila);
        }
    }

    function NC_capturarInfoAdicional() {
        const items = [];
        document.querySelectorAll('#nc-tbody-info-adicional tr.row-info-adicional-nc').forEach(tr => {
            const nombre = (tr.querySelector('.input-info-concepto-nc')?.value || '').trim();
            const valor  = (tr.querySelector('.input-info-detalle-nc')?.value || '').trim();
            if (nombre && valor) items.push({ nombre, valor });
        });
        return items;
    }

    function NC_limpiarInfoAdicional() {
        const tbody = document.getElementById('nc-tbody-info-adicional');
        if (tbody) tbody.innerHTML = '';
    }

    // Renderiza la info adicional guardada; el correo del cliente va a la fila fija.
    function NC_renderInfoAdicional(items) {
        NC_limpiarInfoAdicional();
        let correo = '';
        (items || []).forEach(ia => {
            const nombre = ia.nombre ?? '';
            const valor  = ia.valor ?? '';
            const n = nombre.trim().toLowerCase();
            if (n === 'correo del cliente' || n === 'correo') {
                correo = valor;
            } else {
                window.NC_agregarInfoAdicional(nombre, valor);
            }
        });
        if (correo) NC_actualizarCorreoCliente(correo);
    }

    // El subtotal de cada línea lo pinta calcTotales() (neto, sin IVA). Aquí solo se
    // dispara el recálculo: si esta función también escribiera la celda, calcTotales()
    // la sobreescribiría enseguida con otro valor y otro formato.
    // Al cargar una nota o las líneas de una factura se crean todas las filas de golpe:
    // calcTotales() recorre TODAS las filas, así que llamarlo por cada una era O(n²).
    // renderDetalles*() lo llaman una sola vez al terminar. `var` y no `let`: la
    // bandera se lee desde agregarFila(), que puede correr antes de esta línea.
    var NC_CARGANDO_FILAS = false;
    window.NC_calcFila = () => {
        if (!NC_CARGANDO_FILAS) calcTotales();
    };

    // ─── CÁLCULOS GENERALES ─────────────────────────────────────────────────

    async function cargarTarifasIva() {
        try {
            const resp = await fetch(`${BASE_URL}/modulos/notas_credito/getTarifasIvaAjax`);
            const data = await resp.json();
            if (data.ok) {
                listadoTarifasIva = data.data;
                console.log('Tarifas IVA cargadas:', listadoTarifasIva.length);
            }
        } catch (e) {
            console.error('Error al cargar tarifas IVA:', e);
        }
    }

    function calcTotales() {
        if (!tableBody) return;
        
        let subtotalSinImp = 0;
        let totalDescuento = 0;
        
        // Agrupadores por tarifa
        const subtotalesPorTarifa = {};
        const ivasPorTarifa = {};
        const pctPorTarifa = {};

        const rows = tableBody.querySelectorAll('tr.row-det');
        // Contador del pie del detalle ("Items: N", como en Facturas de Venta).
        const ncCountItems = document.getElementById('nc_count_items');
        if (ncCountItems) ncCountItems.textContent = rows.length;
        rows.forEach(tr => {
            const cantInput = tr.querySelector('input[name="det_cantidad[]"]');
            const precInput = tr.querySelector('input[name="det_precio_unitario[]"]');
            const descInput = tr.querySelector('input[name="det_descuento[]"]');
            const selIva = tr.querySelector('select[name="det_id_tarifa_iva[]"]');
            
            if (!cantInput || !precInput || !descInput || !selIva) return;

            const cant = parseFloat(cantInput.value) || 0;
            const prec = parseFloat(precInput.value) || 0;
            const desc = parseFloat(descInput.value) || 0;
            const optIva = selIva.options[selIva.selectedIndex];
            if (!optIva) return;
            
            const porcIva = parseFloat(optIva.dataset.porcentaje) || 0;
            const nombreIva = optIva.text;

            const baseFila    = r2(cant * prec);
            const baseConDesc = r2(baseFila - desc);
            const valorIva    = r2(baseConDesc * (porcIva / 100));

            subtotalSinImp = r2(subtotalSinImp + baseFila);
            totalDescuento = r2(totalDescuento + desc);

            // Los subtotales por tarifa acumulan la base NETA (con descuento aplicado),
            // que es la base imponible real que va al XML y al RIDE.
            if (!subtotalesPorTarifa[nombreIva]) subtotalesPorTarifa[nombreIva] = 0;
            subtotalesPorTarifa[nombreIva] = r2(subtotalesPorTarifa[nombreIva] + baseConDesc);

            if (porcIva > 0) {
                if (!ivasPorTarifa[nombreIva]) ivasPorTarifa[nombreIva] = 0;
                ivasPorTarifa[nombreIva] = r2(ivasPorTarifa[nombreIva] + valorIva);
                pctPorTarifa[nombreIva] = porcIva;
            }

            // El subtotal de la línea muestra el neto (después de descuento, SIN IVA):
            // es el mismo valor que se guarda en precio_total_sin_impuesto.
            // Importe: siempre 2 decimales (los decimales configurados son solo de cantidad y precio).
            const decP = 2;
            const totalFilaEl = tr.querySelector('.nc-fila-total');
            if (totalFilaEl) {
                totalFilaEl.textContent = baseConDesc.toFixed(decP);
                // Un valor pegado o precargado puede traer negativos o un descuento mayor
                // que la línea: se marca en rojo y NC_validarObligatorios() no deja guardar.
                const invalida = baseConDesc < 0 || cant < 0 || prec < 0 || desc < 0;
                totalFilaEl.classList.toggle('text-danger', invalida);
                totalFilaEl.title = invalida ? 'El descuento no puede superar Cantidad × P. Unitario y ningún valor puede ser negativo.' : '';
            }
        });

        // IVA "al subtotal" (misma config que Facturas de Venta): el IVA de cada tarifa
        // se calcula una vez sobre la suma de sus bases, no sumando el de cada línea.
        // Así una NC que devuelve la factura completa lleva exactamente su mismo IVA.
        if (window.NC_modoIva() === 'subtotal') {
            Object.keys(ivasPorTarifa).forEach(nombre => {
                ivasPorTarifa[nombre] = r2(subtotalesPorTarifa[nombre] * pctPorTarifa[nombre] / 100);
            });
        }

        // Subtotales, descuento, IVA y total: siempre 2 decimales.
        const decP = 2;

        const updateLabel = (id, val, isHtml = false) => {
            const el = document.getElementById(id);
            if (el) {
                if (isHtml) el.innerHTML = val;
                else el.textContent = val;
            }
        };

        const updateValue = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.value = val;
        };

        // Renderizar subtotales por tarifa
        let htmlSubtotales = '';
        for (const [nombre, valor] of Object.entries(subtotalesPorTarifa)) {
            htmlSubtotales += `
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="text-muted small">Subtotal ${nombre}</span>
                    <span class="fw-medium">${valor.toFixed(decP)}</span>
                </div>`;
        }
        updateLabel('nc_lbl_subtotales_iva', htmlSubtotales, true);

        // Renderizar IVAs por tarifa
        let htmlIvas = '';
        let totalIva = 0;
        for (const [nombre, valor] of Object.entries(ivasPorTarifa)) {
            totalIva = r2(totalIva + valor);
            htmlIvas += `
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="text-muted small">IVA ${nombre}</span>
                    <span class="fw-bold">${valor.toFixed(decP)}</span>
                </div>`;
        }
        updateLabel('nc_lbl_ivas_grupo', htmlIvas, true);

        const totalSinImp = r2(subtotalSinImp - totalDescuento);
        const totalNC     = r2(totalSinImp + totalIva);

        updateLabel('nc_lbl_subtotal', subtotalSinImp.toFixed(decP));
        updateLabel('nc_lbl_descuento', totalDescuento.toFixed(decP));
        updateLabel('nc_lbl_total', totalNC.toFixed(decP));

        updateValue('nc_total_sin_impuestos', totalSinImp.toFixed(decP));
        updateValue('nc_total_descuento', totalDescuento.toFixed(decP));
        updateValue('nc_importe_total', totalNC.toFixed(decP));
    }

    // ─── OPERACIONES CRUD ───────────────────────────────────────────────────

    window.NC_copiarCampoSri = (inputId) => {
        const input = document.getElementById(inputId);
        const val = input ? input.value.trim() : '';
        if (!val) return;
        navigator.clipboard.writeText(val).then(() => {
            const btn = input.nextElementSibling;
            if (btn) {
                const icon = btn.querySelector('i');
                if (icon) { icon.classList.replace('bi-clipboard', 'bi-clipboard-check'); btn.classList.replace('btn-outline-secondary', 'btn-outline-success'); }
                setTimeout(() => {
                    if (icon) { icon.classList.replace('bi-clipboard-check', 'bi-clipboard'); btn.classList.replace('btn-outline-success', 'btn-outline-secondary'); }
                }, 2000);
            }
        }).catch(() => { if (input) { input.select(); document.execCommand('copy'); } });
    };
    window.NC_copiarClaveAcceso = () => window.NC_copiarCampoSri('nc-sri-clave-acceso');

    // Muestra el aviso y, al cerrarlo, deja el cursor en el campo que falta completar.
    // El campo queda además marcado en rojo hasta que el usuario lo corrige: el placeholder
    // de un campo vacío se confunde con un dato ya escrito.
    function NC_focusYError(el, mensaje, titulo = 'Falta completar', icono = 'warning') {
        // Asegurar que la pestaña principal esté visible antes de enfocar.
        let espera = 150; // deja terminar el cierre del aviso, que devuelve el foco al botón
        try {
            const pane = document.getElementById('tab-nc-principal');
            const tabBtn = document.getElementById('tab-nc-principal-btn');
            if (el && pane && !pane.classList.contains('active') && tabBtn && typeof bootstrap !== 'undefined') {
                bootstrap.Tab.getOrCreateInstance(tabBtn).show();
                espera = 350;
            }
        } catch (e) {}
        Swal.fire({
            title: titulo, text: mensaje, icon: icono,
            returnFocus: !el,
            didClose: () => {
                if (!el || el.disabled) return;
                setTimeout(() => {
                    el.classList.add('is-invalid');
                    const limpiar = () => {
                        el.classList.remove('is-invalid');
                        el.removeEventListener('input', limpiar);
                        el.removeEventListener('change', limpiar);
                    };
                    el.addEventListener('input', limpiar);
                    el.addEventListener('change', limpiar);
                    el.scrollIntoView({ block: 'nearest' });
                    el.focus();
                    if (typeof el.select === 'function' && el.type !== 'date') { try { el.select(); } catch (e) {} }
                }, espera);
            }
        });
    }

    // Campo al que se refiere un mensaje de validación que devolvió el servidor
    // (NotaCreditoRules); null si el mensaje no corresponde a un campo.
    function NC_campoPorMensaje(mensaje) {
        const msg = String(mensaje || '');
        const porId = id => document.getElementById(id);
        if (msg.includes('cliente es obligatorio')) return porId('nc_cliente_search');
        if (msg.includes('establecimiento es obligatorio') || msg.includes('punto de emisión es obligatorio')
            || msg.includes('secuencial es obligatorio')) return porId('nc_id_punto_emision');
        if (msg.includes('documento modificado')) return porId('nc_factura_search');
        if (msg.includes('fecha del documento sustento')) return porId('nc_fecha_emision_docs_sustento');
        if (msg.includes('motivo de la nota de crédito')) return porId('nc_motivo');
        if (msg.includes('bodega de reintegro')) return porId('nc_id_bodega');
        if (msg.includes('vendedor seleccionado')) return porId('nc_id_vendedor');

        const det = msg.match(/del detalle (\d+) /);
        if (det) {
            const tr = tableBody.querySelectorAll('tr.row-det')[parseInt(det[1], 10) - 1];
            if (!tr) return null;
            const campo = msg.startsWith('La descripción') ? 'det_descripcion[]'
                : msg.startsWith('La cantidad') ? 'det_cantidad[]'
                : msg.startsWith('El precio') ? 'det_precio_unitario[]'
                : 'det_descuento[]';
            return tr.querySelector(`[name="${campo}"]`);
        }
        return null;
    }

    // Valida los campos obligatorios en orden y enfoca el primero que falte.
    function NC_validarObligatorios() {
        const idCliente = document.getElementById('nc_id_cliente').value;
        if (!idCliente) { NC_focusYError(document.getElementById('nc_cliente_search'), 'Debe seleccionar el cliente.'); return false; }

        const serie = document.getElementById('nc_id_punto_emision');
        if (!serie || !serie.value) { NC_focusYError(serie, 'Debe seleccionar la serie (punto de emisión).'); return false; }

        // Sin bodega la NC no devuelve el stock: se exige solo si alguna línea lleva producto
        // (una NC de descuento con líneas libres no mueve inventario). Con el combo vacío
        // (empresa sin bodegas o usuario sin acceso) decide el servidor, que sabe si el
        // producto es inventariable.
        const bodega = document.getElementById('nc_id_bodega');
        const conProducto = [...document.querySelectorAll('input[name="det_id_producto[]"]')].some(i => i.value !== '');
        if (conProducto && bodega && bodega.options.length > 0 && !bodega.value) { NC_focusYError(bodega, 'Seleccione la bodega de reintegro: la nota devuelve productos al inventario.'); return false; }

        const factura = document.getElementById('nc_factura_search');
        if (!factura || !factura.value.trim()) { NC_focusYError(factura, 'Debe indicar la factura o documento a modificar.'); return false; }

        const fechaDoc = document.getElementById('nc_fecha_emision_docs_sustento');
        if (!fechaDoc || !fechaDoc.value) { NC_focusYError(fechaDoc, 'Debe indicar la fecha del documento a modificar.'); return false; }

        const motivo = document.getElementById('nc_motivo');
        if (!motivo || !motivo.value.trim()) { NC_focusYError(motivo, 'El motivo de la nota de crédito es obligatorio.'); return false; }

        const rows = Array.from(tableBody.querySelectorAll('tr.row-det'));
        if (rows.length === 0) { NC_focusYError(document.getElementById('nc_factura_search'), 'Debe agregar al menos un ítem a la nota de crédito.'); return false; }
        for (const tr of rows) {
            const desc = tr.querySelector('[name="det_descripcion[]"]');
            const cant = tr.querySelector('input[name="det_cantidad[]"]');
            if (!desc.value.trim()) { NC_focusYError(desc, 'La descripción del ítem es obligatoria.'); return false; }
            if (!(parseFloat(cant.value) > 0)) { NC_focusYError(cant, 'La cantidad del ítem debe ser mayor a cero.'); return false; }
            // Lote / NUP: obligatorios si el establecimiento los exige y la factura sacó alguno
            // de ese producto (la lista trae más que la opción vacía).
            if (tr.querySelector('input[name="det_id_producto[]"]').value) {
                const selL = tr.querySelector('select[name="det_lote[]"]');
                const selN = tr.querySelector('select[name="det_nup[]"]');
                if (NC_LOTES.lotes && selL && selL.options.length > 1 && !selL.value) {
                    NC_focusYError(selL, `Seleccione el lote al que regresa «${desc.value.trim()}».`); return false;
                }
                if (NC_LOTES.nup && selN && selN.options.length > 1 && !selN.value) {
                    NC_focusYError(selN, `Seleccione el NUP / serial que regresa de «${desc.value.trim()}».`); return false;
                }
            }
            const prec  = tr.querySelector('input[name="det_precio_unitario[]"]');
            const dscto = tr.querySelector('input[name="det_descuento[]"]');
            if ((parseFloat(prec.value) || 0) < 0) { NC_focusYError(prec, 'El precio unitario no puede ser negativo.'); return false; }
            const vDscto = parseFloat(dscto.value) || 0;
            if (vDscto < 0) { NC_focusYError(dscto, 'El descuento no puede ser negativo.'); return false; }
            if (vDscto > r2((parseFloat(cant.value) || 0) * (parseFloat(prec.value) || 0))) {
                NC_focusYError(dscto, 'El descuento no puede ser mayor que Cantidad × P. Unitario: el subtotal de la línea quedaría negativo.');
                return false;
            }
        }
        return true;
    }

    // NC ya emitida: solo se envía el vendedor, sin validar el resto del formulario (que
    // está bloqueado y el servidor ignora). Mismo criterio que Factura de Venta.
    async function NC_guardarSoloVendedor(id) {
        const btn = document.getElementById('btnGuardarNC');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Guardando...';
        try {
            const payload = { id, id_vendedor: document.getElementById('nc_id_vendedor')?.value || '' };
            const resp = await fetch(`${BASE_URL}/modulos/notas_credito/guardarAjax`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `data=${encodeURIComponent(JSON.stringify(payload))}`
            });
            const data = await resp.json();
            if (!data.ok) { Swal.fire('Error', data.mensaje, 'error'); return; }
            window.NC_fetchSearch();
            // Vendedor guardado: lo que se ve ya es lo guardado.
            NC_marcarSinCambios();
            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: data.mensaje || 'Guardado', showConfirmButton: false, timer: 2500, timerProgressBar: true });
        } catch (e) {
            console.error('Error al actualizar el vendedor de la NC:', e);
            Swal.fire('Error', 'No se pudo actualizar el vendedor.', 'error');
        } finally {
            btn.disabled = false;
            NC_pintarBotonGuardar();
        }
    }

    /**
     * Advierte si el documento modificado no existe en el sistema (factura o saldo inicial),
     * está anulado o es de otro cliente. Una NC a un número inexistente no se cruza en la
     * cartera (p. ej. 001-001-… escrito en vez de 001-101-…). No bloquea: el usuario puede
     * continuar (facturas de otro sistema). Devuelve true si se sigue con el guardado.
     */
    async function NC_confirmarDocModificado() {
        const num = (document.getElementById('nc_factura_search')?.value || '').trim();
        if (!num) return true;
        const idCliente = document.getElementById('nc_id_cliente')?.value || '';
        let r;
        try {
            const resp = await fetch(`${BASE_URL}/modulos/notas_credito/verificarDocumentoModificadoAjax?num=${encodeURIComponent(num)}&id_cliente=${encodeURIComponent(idCliente)}`);
            r = await resp.json();
        } catch (e) {
            return true; // Si no se pudo verificar, no se bloquea el guardado.
        }
        if (!r || !r.ok) return true;

        const esc = (s) => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
        let titulo = '', html = '';
        if (!r.existe) {
            titulo = 'La factura no existe en el sistema';
            html = `No se encontró la factura <b>${esc(num)}</b> ni un saldo inicial con ese número en esta empresa.<br><br>`
                 + 'Si el número está mal (por ejemplo, otro punto de emisión), la nota de crédito <b>no se cruzará</b> con la factura en la cartera '
                 + 'y, una vez autorizada por el SRI, habría que anularla y emitir otra.<br><br>Revise el número antes de continuar.';
        } else if (r.anulado) {
            titulo = 'La factura está anulada';
            html = `La factura <b>${esc(r.documento?.numero || num)}</b> está <b>anulada</b> en el sistema.`;
        } else if (r.otro_cliente) {
            titulo = 'La factura es de otro cliente';
            html = `La factura <b>${esc(r.documento?.numero || num)}</b> pertenece a <b>${esc(r.documento?.cliente || 'otro cliente')}</b>, no al cliente de esta nota de crédito.`;
        } else {
            return true;
        }

        const res = await Swal.fire({
            icon: 'warning',
            title: titulo,
            html: `<div class="text-start small">${html}</div>`,
            showCancelButton: true,
            confirmButtonText: 'Guardar de todas formas',
            cancelButtonText: 'Revisar el número',
            reverseButtons: true,
            focusCancel: true
        });
        if (!res.isConfirmed) {
            document.getElementById('nc_factura_search')?.focus();
            return false;
        }
        return true;
    }

    let NC_verificandoDoc = false;

    window.NC_guardar = async () => {
        const idActual = document.getElementById('nc_id').value;
        if (idActual && NC_estadoActual && !['borrador', 'edicion'].includes(NC_estadoActual)) {
            return NC_guardarSoloVendedor(idActual);
        }

        if (!NC_validarObligatorios()) return;

        // Verificar el documento modificado antes de guardar (bandera: un doble clic no
        // abre dos avisos ni lanza dos guardados mientras se espera la respuesta).
        if (NC_verificandoDoc) return;
        NC_verificandoDoc = true;
        let seguir;
        try {
            seguir = await NC_confirmarDocModificado();
        } finally {
            NC_verificandoDoc = false;
        }
        if (!seguir) return;

        const formData = new FormData(formNC);
        const detalles = [];
        const rows = tableBody.querySelectorAll('tr.row-det');
        
        rows.forEach(tr => {
            const selIva = tr.querySelector('select[name="det_id_tarifa_iva[]"]');
            const optIva = selIva.options[selIva.selectedIndex];
            
            const cant = parseFloat(tr.querySelector('input[name="det_cantidad[]"]').value);
            const prec = parseFloat(tr.querySelector('input[name="det_precio_unitario[]"]').value);
            const desc = parseFloat(tr.querySelector('input[name="det_descuento[]"]').value) || 0;
            // Mismo redondeo que calcTotales(): lo que se guarda coincide al centavo
            // con lo que el usuario ve en la grilla y con lo que se emite en el XML.
            const base = r2(r2(cant * prec) - desc);
            const porcIva = parseFloat(optIva.dataset.porcentaje) || 0;
            const valorIva = r2(base * (porcIva / 100));

            const loteFila = NC_loteFila(tr);
            detalles.push({
                id_producto: tr.querySelector('input[name="det_id_producto[]"]').value,
                id_venta_detalle: (tr.querySelector('input[name="det_id_venta_detalle[]"]')?.value || null),
                codigo_principal: (tr.querySelector('input[name="det_codigo_principal[]"]')?.value || ''),
                descripcion: tr.querySelector('[name="det_descripcion[]"]').value,
                lote_elegido: loteFila.lote,
                nup_elegido: loteFila.nup,
                cantidad: cant,
                precio_unitario: prec,
                descuento: desc,
                precio_total_sin_impuesto: base,
                impuestos: [{
                    codigo_impuesto: '2',
                    codigo_porcentaje: optIva.dataset.codigo,
                    tarifa: porcIva,
                    base_imponible: base,
                    valor: valorIva
                }]
            });
        });
        // IVA al subtotal: cuadrar Σ IVA por línea con el IVA de la tarifa (public/js/app.js).
        window.CMG_repartirIvaSubtotal(detalles, window.NC_modoIva());

        const payload = {
            id: document.getElementById('nc_id').value,
            id_punto_emision: document.getElementById('nc_id_punto_emision').value,
            secuencial: document.getElementById('nc_secuencial').value,
            fecha_emision: document.getElementById('nc_fecha_emision').value,
            id_cliente: document.getElementById('nc_id_cliente').value,
            num_doc_modificado: document.getElementById('nc_factura_search').value,
            fecha_emision_docs_sustento: document.getElementById('nc_fecha_emision_docs_sustento').value,
            motivo: document.getElementById('nc_motivo').value,
            id_bodega: document.getElementById('nc_id_bodega').value,
            id_vendedor: document.getElementById('nc_id_vendedor')?.value || '',
            total_sin_impuestos: document.getElementById('nc_total_sin_impuestos').value,
            total_descuento: document.getElementById('nc_total_descuento').value,
            importe_total: document.getElementById('nc_importe_total').value,
            detalles: detalles,
            info_adicional: NC_capturarInfoAdicional()
        };

        const btn = document.getElementById('btnGuardarNC');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Guardando...';

        try {
            const resp = await fetch(`${BASE_URL}/modulos/notas_credito/guardarAjax`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `data=${encodeURIComponent(JSON.stringify(payload))}`
            });
            const data = await resp.json();
            if (data.ok) {
                // Capturar antes de recargar (el reload resetea NC_ID_ACTIVO).
                const idPrevio   = parseInt(window.NC_ID_ACTIVO) || 0;
                const idGuardado = parseInt(data.id) || idPrevio;
                // "Registrar nueva" solo al crear, y solo desde el propio módulo: embebida en
                // Factura de Venta / Recibos la NC nace de una factura, no tiene sentido una en blanco.
                const eraNueva = !idPrevio && !payload.id;
                const embebida = typeof window.fvRefrescarDatosModal === 'function'
                              || typeof window.refrescarDesdeModuloHijo === 'function';
                window.NC_eliminarRespaldo();

                // NO se cierra el modal: el usuario lo cierra a mano (para corregir
                // fecha y reenviar al SRI sin reabrir). Refrescar y recargar en edición.
                window.NC_fetchSearch();
                if (idGuardado > 0 && typeof window.NC_abrirModalNC === 'function') {
                    // Recargar en modo solo lectura: la NC ya está guardada; el usuario
                    // usa los botones (SRI, PDF, XML, correo) sin editar los campos.
                    // Se ESPERA la recarga: hasta que nc_id tiene el id creado, otro clic en
                    // Guardar crearía una segunda NC (el botón sigue deshabilitado mientras tanto).
                    await window.NC_abrirModalNC({ dataset: { row: JSON.stringify({ id: idGuardado, _soloLectura: true }) } });
                }
                // Notificar al módulo padre si existe una función de refresco.
                if (typeof window.fvRefrescarDatosModal === 'function') {
                    window.fvRefrescarDatosModal();
                } else if (typeof window.refrescarDesdeModuloHijo === 'function') {
                    window.refrescarDesdeModuloHijo();
                }
                // La factura ya tenía cobros o retención y con esta NC queda cobrada de más:
                // se avisa el saldo a favor del cliente (solo informa; la NC ya se guardó).
                if (data.aviso_saldo_favor) {
                    await Swal.fire({
                        icon: 'warning',
                        title: 'Saldo a favor del cliente',
                        html: '<div class="text-start small">' + String(data.aviso_saldo_favor)
                            .replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]))
                            .replace(/\n/g, '<br><br>') + '</div>',
                        confirmButtonText: 'Entendido'
                    });
                }
                if (eraNueva && !embebida && idGuardado > 0) {
                    NC_preguntarRegistrarOtra(data.mensaje);
                } else {
                    Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: data.mensaje || 'Guardado', showConfirmButton: false, timer: 2500, timerProgressBar: true });
                }
            } else {
                // Si el servidor rechaza por un campo, el cursor queda en ese campo.
                NC_focusYError(NC_campoPorMensaje(data.mensaje), data.mensaje, 'Error', 'error');
            }
        } catch (e) {
            console.error('Error al guardar NC:', e);
            // Se respalda el estado del formulario (no el payload de la API): es el
            // formato que NC_restaurarRespaldo sabe volver a pintar en el modal.
            window.NC_guardarRespaldo(NC_capturarEstado());
            Swal.fire('Error', 'No se pudo guardar la nota de crédito. Se ha guardado un borrador local.', 'error');
        } finally {
            btn.disabled = false;
            // Texto según haya cambios sin guardar: tras guardar bien, la recarga toma la
            // foto nueva y dice "Guardar"; si falló, sigue "Actualizar".
            NC_pintarBotonGuardar();
        }
    };

    // Tras crear una NC (mismo modelo que Ingresos): "Registrar nueva" limpia el modal para
    // empezar otra en el acto; "Seguir en esta" deja abierta la recién guardada (SRI, PDF, correo).
    function NC_preguntarRegistrarOtra(mensaje) {
        Swal.fire({
            icon: 'success',
            title: mensaje || 'Nota de crédito guardada',
            text: '¿Desea registrar una nueva nota de crédito o seguir en esta?',
            showCancelButton: true,
            confirmButtonText: '<i class="bi bi-plus-circle me-1"></i> Registrar nueva',
            cancelButtonText: 'Seguir en esta',
            reverseButtons: true,
            allowOutsideClick: false
        }).then(r => {
            if (r.isConfirmed) window.NC_abrirModalNuevo();
        });
    }

    function NC_capturarEstado() {
        const detalles = [];
        const rows = tableBody.querySelectorAll('tr.row-det');
        rows.forEach(tr => {
            detalles.push({
                id_producto: tr.querySelector('input[name="det_id_producto[]"]').value,
                id_venta_detalle: (tr.querySelector('input[name="det_id_venta_detalle[]"]')?.value || ''),
                codigo_principal: (tr.querySelector('input[name="det_codigo_principal[]"]')?.value || ''),
                descripcion: tr.querySelector('[name="det_descripcion[]"]').value,
                lote_elegido: tr.querySelector('select[name="det_lote[]"]')?.value || '',
                nup_elegido: tr.querySelector('select[name="det_nup[]"]')?.value || '',
                cantidad: tr.querySelector('input[name="det_cantidad[]"]').value,
                precio_unitario: tr.querySelector('input[name="det_precio_unitario[]"]').value,
                descuento: tr.querySelector('input[name="det_descuento[]"]').value,
                id_tarifa_iva: tr.querySelector('select[name="det_id_tarifa_iva[]"]').value
            });
        });

        return {
            id_punto_emision: document.getElementById('nc_id_punto_emision').value,
            secuencial: document.getElementById('nc_secuencial').value,
            fecha_emision: document.getElementById('nc_fecha_emision').value,
            id_cliente: document.getElementById('nc_id_cliente').value,
            cliente_nombre: document.getElementById('nc_cliente_search').value,
            cliente_ruc: document.getElementById('nc_lbl_cliente_ruc').textContent,
            cliente_direccion: document.getElementById('nc_lbl_cliente_direccion').textContent,
            cliente_correo: document.getElementById('nc_lbl_cliente_correo').textContent,
            num_doc_modificado: document.getElementById('nc_factura_search').value,
            fecha_emision_docs_sustento: document.getElementById('nc_fecha_emision_docs_sustento').value,
            motivo: document.getElementById('nc_motivo').value,
            id_bodega: document.getElementById('nc_id_bodega').value,
            id_vendedor: document.getElementById('nc_id_vendedor')?.value || '',
            detalles: detalles,
            info_adicional: NC_capturarInfoAdicional()
        };
    }

    function NC_autoGuardar() {
        const idActual = document.getElementById('nc_id').value;
        if (idActual) return; // Solo auto-guardar para nuevas NC

        const estado = NC_capturarEstado();
        if (!estado.id_cliente && !estado.detalles.length && !estado.motivo) {
            localStorage.removeItem(window.NC_STORAGE_KEY);
            return;
        }
        localStorage.setItem(window.NC_STORAGE_KEY, JSON.stringify({ data: estado, timestamp: new Date().getTime() }));
    }

    window.NC_registrarAutoGuardado = () => {
        const modal = document.getElementById('modalNC');
        if (!modal) return;
        // Se llama en cada apertura de "Nueva NC": sin este guard se acumulaba
        // un par de listeners por apertura sobre el mismo modal.
        if (modal.dataset.ncAutoguardado === '1') return;
        modal.dataset.ncAutoguardado = '1';
        const auto = debounce(NC_autoGuardar, 1000);
        modal.addEventListener('input', (e) => {
            const idActual = document.getElementById('nc_id').value;
            if (!idActual) auto();
        });
        modal.addEventListener('change', (e) => {
            const idActual = document.getElementById('nc_id').value;
            if (!idActual) auto();
        });
    };

    // `data` debe tener el formato de NC_capturarEstado(), que es el que lee
    // NC_restaurarRespaldo() al volver a abrir el modal.
    window.NC_guardarRespaldo = (data) => {
        localStorage.setItem(window.NC_STORAGE_KEY, JSON.stringify(data));
    };

    window.NC_eliminarRespaldo = () => {
        localStorage.removeItem(window.NC_STORAGE_KEY);
        const alertRespaldo = document.getElementById('nc-alert-respaldo');
        if (alertRespaldo) alertRespaldo.classList.add('d-none');
    };

    window.NC_verificarRespaldo = () => {
        // Obsoleto, la lógica se movió a NC_abrirModalNuevo
    };

    window.NC_restaurarRespaldo = async (data) => {
        if (!data) return;

        // Sin el catálogo de tarifas el <select> de IVA de cada línea saldría vacío y
        // el borrador se restauraría con la tarifa perdida.
        if (!listadoTarifasIva.length) await cargarTarifasIva();
        
        document.getElementById('nc_id_punto_emision').value = data.id_punto_emision || '';
        document.getElementById('nc_secuencial').value = data.secuencial || '';
        document.getElementById('nc_fecha_emision').value = data.fecha_emision || '';
        
        // Cliente
        setEl('nc_id_cliente', 'value', data.id_cliente || '');
        setEl('nc_cliente_search', 'value', data.cliente_nombre || '');
        setEl('nc_lbl_cliente_ruc', 'textContent', data.cliente_ruc || '');
        setEl('nc_lbl_cliente_direccion', 'textContent', data.cliente_direccion || '');
        setEl('nc_lbl_cliente_correo', 'textContent', data.cliente_correo || '');
        const infoCli = document.getElementById('nc_info_cliente');
        if (data.id_cliente && infoCli) infoCli.classList.remove('d-none');

        // Habilitar el documento a modificar si hay cliente en el borrador.
        NC_setFacturaHabilitada(!!data.id_cliente);
        setEl('nc_factura_search', 'value', data.num_doc_modificado || '');
        document.getElementById('nc_fecha_emision_docs_sustento').value = (data.fecha_emision_docs_sustento || '').split(' ')[0].split('T')[0];
        document.getElementById('nc_motivo').value = data.motivo || '';
        document.getElementById('nc_id_bodega').value = data.id_bodega || '';
        NC_setVendedor(data.id_vendedor || null);

        if (tableBody) {
            NC_limpiarDropdownsProducto();
            tableBody.innerHTML = '';
            ncEnBloque(() => (data.detalles || []).forEach(det => {
                window.NC_agregarFila(det);
            }));
        }

        NC_renderInfoAdicional(data.info_adicional);

        calcTotales();
        NC_cargarLotesFactura();
        if (typeof mostrarToast === 'function') mostrarToast('Borrador de NC restaurado.', 'info');
    };

    // Pinta el resultado del SRI en la pestaña SRI (badge + panel de mensajes),
    // El detalle de los mensajes del SRI queda registrado en el Historial de Envíos;
    // aquí solo se refleja el estado en el badge de la pestaña SRI.
    function NC_pintarMensajesSri(estado) {
        const badge = document.getElementById('nc-sri-badge-estado');
        if (!badge) return;
        const map = {
            'autorizado':       ['bg-success bg-opacity-10 text-success border-success', 'Autorizado'],
            'no_autorizado':    ['bg-danger bg-opacity-10 text-danger border-danger',   'No autorizado'],
            'devuelta':         ['bg-danger bg-opacity-10 text-danger border-danger',   'Devuelta'],
            'en_procesamiento': ['bg-warning bg-opacity-10 text-warning border-warning','En procesamiento'],
            'recibida':         ['bg-info bg-opacity-10 text-info border-info',         'Recibida'],
            'error':            ['bg-danger bg-opacity-10 text-danger border-danger',   'Error'],
        };
        const [cls, lbl] = map[estado] || ['bg-secondary bg-opacity-10 text-secondary border-secondary', 'Sin enviar'];
        badge.className = `badge ${cls} border border-opacity-25 px-2`;
        badge.textContent = lbl;
    }

    function NC_irPestanaSri() {
        const tabBtn = document.getElementById('tab-nc-sri-btn');
        if (tabBtn && typeof bootstrap !== 'undefined') {
            try { bootstrap.Tab.getOrCreateInstance(tabBtn).show(); } catch (e) {}
        }
    }

    window.NC_enviarSRI = async () => {
        const id = document.getElementById('nc_id').value;
        if (!id) return;
        // Números anteriores de la serie sin autorizar: se avisa antes de enviar (app.js).
        if (!(await CMG_confirmarSecuencialesAnteriores('modulos/notas_credito', id))) return;

        Swal.fire({
            title: 'Enviar al SRI',
            text: '¿Está seguro de enviar este comprobante al SRI para su autorización?',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Sí, enviar',
            cancelButtonText: 'Cancelar'
        }).then(async (result) => {
            if (result.isConfirmed) {
                // Progreso persistente mientras se firma/envía (igual que factura):
                // no se cierra al hacer clic afuera y no tiene botón de confirmar.
                CMG_sriEsperando(); // cuenta regresiva del tiempo máximo + "Seguir en segundo plano" (app.js)
                try {
                    const resp = await fetch(`${BASE_URL}/modulos/notas_credito/autorizarSRIAjax`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: `id=${id}`
                    });
                    const data = await resp.json();

                    // El mensaje del SRI queda fijo en la pestaña SRI (badge + panel)
                    // y en el historial, para que permanezca a la vista del usuario.
                    const estadoSri = (data.estado || (data.ok ? 'autorizado' : 'error')).toLowerCase();
                    NC_pintarMensajesSri(estadoSri);
                    ncCargarHistorialSri(id);

                    if (data.ok) {
                        // Autorizada: bloquear edición y actualizar el badge de estado.
                        actualizarBadgeEstado('autorizado');
                        toggleBotonesAccion(true, 'autorizado');
                        NC_setModoLectura(true);
                        window.NC_fetchSearch();
                        Swal.fire({ icon: 'success', title: 'Autorizado', text: 'Comprobante autorizado por el SRI.' });
                    } else {
                        NC_irPestanaSri(); // dejar el mensaje a la vista
                        const esc = (s) => String(s ?? '').replace(/[&<>]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]));
                        let html = `<div class="text-start small">${esc(data.mensaje || 'Error desconocido')}</div>`;
                        if (data.errores && data.errores.length > 0) {
                            html += '<ul class="text-start small mt-2 mb-0 ps-3">';
                            data.errores.forEach(e => {
                                if (typeof e === 'string') { html += `<li>${esc(e)}</li>`; return; }
                                const id   = e.id ? `[${esc(e.id)}] ` : '';
                                const mens = esc(e.mensaje || '');
                                const info = e.info ? `<br><em class="text-muted">${esc(e.info)}</em>` : '';
                                html += `<li>${id}${mens}${info}</li>`;
                            });
                            html += '</ul>';
                        }
                        html += '<div class="text-muted small mt-2">El detalle queda registrado en la pestaña <strong>SRI</strong>.</div>';
                        Swal.fire({ icon: 'error', title: 'El SRI rechazó el comprobante', html });
                    }
                } catch (e) {
                    console.error('Error SRI:', e);
                    Swal.fire('Error', 'Error de comunicación con el servidor.', 'error');
                }
            }
        });
    };

    window.NC_exportarPdf = () => {
        const id = document.getElementById('nc_id').value;
        if (id) CMG_pdfDocumento(`${BASE_URL}/modulos/notas_credito/exportPdfDoc?id=${id}`);
    };

    window.NC_exportarXml = () => {
        const id = document.getElementById('nc_id').value;
        if (id) CMG_descargar(`${BASE_URL}/modulos/notas_credito/exportXmlDoc?id=${id}`);
    };

    window.NC_exportarExcel = () => {
        const id = document.getElementById('nc_id').value;
        if (id) CMG_descargar(`${BASE_URL}/modulos/notas_credito/exportExcelDoc?id=${id}`);
    };

    window.NC_enviarPorCorreo = async () => {
        const id = document.getElementById('nc_id').value;
        if (!id) return;

        const modalEl = document.getElementById('modalNC');

        // Correo actual del cliente (se puede ver y editar antes de enviar).
        const correoInput  = document.getElementById('nc-sri-correo-cliente');
        const correoActual = correoInput ? (correoInput.value || '').trim() : '';

        const { value: correos, isConfirmed } = await Swal.fire({
            title: 'Enviar por correo',
            input: 'text',
            inputLabel: 'Correos electrónicos (separados por coma)',
            inputValue: correoActual,
            target: modalEl,
            showCancelButton: true,
            confirmButtonText: '<i class="bi bi-send me-1"></i> Enviar',
            cancelButtonText: 'Cancelar',
            inputValidator: (value) => {
                if (!value.trim()) return 'Debes ingresar al menos un correo válido!';
            }
        });
        if (!isConfirmed) return;

        Swal.fire({
            title: 'Enviando correo...',
            text: 'Por favor espera',
            allowOutsideClick: false,
            target: modalEl,
            didOpen: () => Swal.showLoading()
        });

        try {
            const fd = new FormData();
            fd.append('id', id);
            fd.append('correos', correos);

            const resp = await fetch(`${BASE_URL}/modulos/notas_credito/enviarCorreoAjax`, {
                method: 'POST',
                body: fd
            });
            const data = await resp.json();

            if (data.ok) {
                Swal.fire({ icon: 'success', title: '¡Enviado!', text: data.mensaje, timer: 2500, showConfirmButton: false, target: modalEl });
                window.NC_fetchSearch();
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: data.mensaje || 'No se pudo enviar el correo.', target: modalEl });
            }
        } catch (e) {
            console.error('Error Correo:', e);
            Swal.fire({ icon: 'error', title: 'Error', text: 'Error de conexión al enviar el correo.', target: modalEl });
        }
    };

    // Abre el modal compartido de clientes (clientes_modal.js). Antes llamaba a un
    // window.ClienteService que no existe y siempre respondía «no está disponible».
    window.NC_abrirModalClienteCrear = () => {
        if (typeof window.abrirModalClienteCrear === 'function') {
            window.abrirModalClienteCrear();
        } else {
            Swal.fire('Información', 'El módulo de creación rápida de clientes no está disponible.', 'info');
        }
    };

    // El cliente creado desde el botón «nuevo cliente» queda seleccionado en la nota.
    // Se vuelve a pedir por getClientesAjax para traer los mismos campos que usa la búsqueda.
    document.addEventListener('clienteGuardado', async (e) => {
        const res = e.detail;
        if (!res || !res.ok || res.nuevo !== true || !res.data || !res.data.id) return;
        if (!document.getElementById('modalNC')?.classList.contains('show')) return;
        if (document.getElementById('nc_cliente_search')?.disabled) return;

        const termino = String(res.data.identificacion || res.data.nombre || '').trim();
        if (!termino) return;
        try {
            const resp = await fetch(`${BASE_URL}/modulos/notas_credito/getClientesAjax?q=${encodeURIComponent(termino)}`);
            const json = await resp.json();
            const c = (json.data || []).find(x => String(x.id) === String(res.data.id));
            if (c) window.NC_seleccionarCliente(c);
        } catch (err) {
            console.error('Error al recuperar el cliente recién creado:', err);
        }
    });

    window.NC_eliminar = async () => {
        const id = document.getElementById('nc_id').value;
        if (!id) return;

        const esForzado = !!window.NC_ES_SUPERADMIN && NC_estadoActual !== 'borrador';

        const result = await Swal.fire({
            title: '¿Eliminar Borrador?',
            text: esForzado
                ? `Esta Nota de Crédito está "${NC_estadoActual}", no en borrador. Como superadmin puedes eliminarla igual: se revertirán inventario, asiento contable y casilleros de IVA. No se puede deshacer.`
                : 'Esta acción eliminará permanentemente la nota de crédito.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Sí, eliminar',
            confirmButtonColor: '#d33'
        });

        if (result.isConfirmed) {
            try {
                const resp = await fetch(`${BASE_URL}/modulos/notas_credito/eliminarAjax`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `id=${id}`
                });
                const data = await resp.json();
                if (data.ok) {
                    Swal.fire('Eliminado', data.mensaje, 'success');
                    modalNC.hide();
                    window.NC_fetchSearch();
                    // Notificar al módulo padre si existe una función de refresco
                    if (typeof window.fvRefrescarDatosModal === 'function') {
                        window.fvRefrescarDatosModal();
                    } else if (typeof window.refrescarDesdeModuloHijo === 'function') {
                        window.refrescarDesdeModuloHijo();
                    }
                } else {
                    Swal.fire('Error', data.mensaje, 'error');
                }
            } catch (e) {
                console.error('Error Eliminar:', e);
            }
        }
    };

    function ncFechaLimiteAnulacion(fechaEmision) {
        const [y, m] = fechaEmision.split('-').map(Number);
        const mesLimite  = m === 12 ? 0 : m;
        const anioLimite = m === 12 ? y + 1 : y;
        let limite = new Date(anioLimite, mesLimite, 7);
        if (limite.getDay() === 6) limite.setDate(9); // sábado → lunes
        if (limite.getDay() === 0) limite.setDate(8); // domingo → lunes
        return limite;
    }

    window.NC_anular = async () => {
        const id = document.getElementById('nc_id').value;
        if (!id) return;

        // ── Regla: Plazo del día 7 del mes siguiente ─────────────────────────
        if (window.NC_FECHA_EMISION) {
            const hoy = new Date();
            hoy.setHours(0, 0, 0, 0);
            const limiteAnulacion = ncFechaLimiteAnulacion(window.NC_FECHA_EMISION);
            limiteAnulacion.setHours(23, 59, 59, 999);

            if (hoy > limiteAnulacion) {
                const fmtLimite = limiteAnulacion.toLocaleDateString('es-EC', { day: '2-digit', month: '2-digit', year: 'numeric' });
                await Swal.fire({
                    icon: 'error',
                    title: 'Fuera de plazo',
                    html: `El plazo para anular esta nota de crédito venció el <strong>${fmtLimite}</strong>.<br>
                           <small class="text-muted">El SRI permite anular hasta el día 7 del mes siguiente a la emisión<br>
                           (o el siguiente día hábil si cae en fin de semana).</small>`,
                    confirmButtonText: 'Entendido',
                    confirmButtonColor: '#dc3545'
                });
                return;
            }
        }

        // ── ¿Se anula también en el SRI? (public/js/anulacion-sri.js) ──
        if (window.CMG_AnulacionSri) {
            const rSri = await CMG_AnulacionSri.intentar({
                urlBase: `${BASE_URL}/modulos/notas_credito`, id, modal: 'modalNC',
                nombre: 'la nota de crédito', boton: 'btnAnularNC',
                alFallar: () => ncCargarAnulacionSri()
            });
            if (rSri === 'anulada') {
                modalNC.hide();
                window.NC_fetchSearch();
                if (typeof window.fvRefrescarDatosModal === 'function') window.fvRefrescarDatosModal();
                else if (typeof window.refrescarDesdeModuloHijo === 'function') window.refrescarDesdeModuloHijo();
            }
            if (rSri !== 'solo_sistema') return;
            // solo_sistema: borrador, pruebas o ya anulada en el portal → como siempre.
        }

        const result = await Swal.fire({
            title: '¿Anular Nota de Crédito?',
            text: 'Esta acción anulará el comprobante autorizado. No se puede revertir.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#f59e0b',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="bi bi-slash-circle me-2"></i>Sí, anular',
            cancelButtonText: 'Cancelar',
            reverseButtons: true
        });

        if (!result.isConfirmed) return;

        const btn = document.getElementById('btnAnularNC');
        const btnOrigHtml = btn?.innerHTML;
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Anulando...'; }

        try {
            const resp = await fetch(`${BASE_URL}/modulos/notas_credito/anularAjax`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `id=${id}`
            });
            const data = await resp.json();
            if (data.ok) {
                modalNC.hide();
                Swal.fire({ icon: 'success', title: 'Anulada', text: data.mensaje, timer: 3000 });
                window.NC_fetchSearch();
                if (typeof window.fvRefrescarDatosModal === 'function') window.fvRefrescarDatosModal();
                else if (typeof window.refrescarDesdeModuloHijo === 'function') window.refrescarDesdeModuloHijo();
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: data.mensaje, confirmButtonColor: '#d33' });
            }
        } catch (e) {
            console.error('Error Anular:', e);
            Swal.fire({ icon: 'error', title: 'Error de conexión', text: 'Intente nuevamente.', confirmButtonColor: '#d33' });
        } finally {
            if (btn) { btn.disabled = false; btn.innerHTML = btnOrigHtml; }
        }
    };

    // Anulación en el SRI desde el botón Anular (public/js/anulacion-sri.js): aviso y solicitudes.
    function ncCargarAnulacionSri() {
        const c = window.NC_CAB_SRI;
        if (!window.CMG_AnulacionSri || !c || !c.id) return;
        CMG_AnulacionSri.cargarPestana({
                urlBase: `${BASE_URL}/modulos/notas_credito`, id: c.id, idActual: () => window.NC_ID_ACTIVO,
                estado: c.estado, tipoAmbiente: c.tipo_ambiente, correo: c.cliente_email,
                aviso: 'nc-sri-aviso-anular-directo', wrap: 'nc-sri-anulaciones-wrap',
                tbody: 'nc-sri-tbody-anulaciones', nombre: 'esta nota de crédito', pestana: '#tab-nc-sri'
        });
    }

    // ─── HISTORIAL SRI ───────────────────────────────────────────────────────

    async function ncCargarHistorialSri(id) {
        const tbody = document.getElementById('nc-sri-tbody-historial');
        if (!tbody || !id) return;

        tbody.innerHTML = '<tr><td colspan="4" class="text-center py-2 text-muted small"><span class="spinner-border spinner-border-sm me-1"></span>Cargando...</td></tr>';

        try {
            const resp = await fetch(`${BASE_URL}/modulos/notas_credito/getHistorialSriAjax?id=${id}&tipo=nota_credito`);
            const json = await resp.json();

            if (!json.ok || !json.data || !json.data.length) {
                tbody.innerHTML = '<tr><td colspan="4" class="text-center py-3 text-muted small">Sin historial de envíos.</td></tr>';
                return;
            }

            const accionMap = {
                'enviando':         ['bg-primary',  'bi-cloud-arrow-up',       'Enviando'],
                'recibida':         ['bg-info',     'bi-check-circle',         'Recibida'],
                'devuelta':         ['bg-danger',   'bi-x-circle',             'Devuelta'],
                'autorizado':       ['bg-success',  'bi-patch-check-fill',     'Autorizado'],
                'no_autorizado':    ['bg-danger',   'bi-patch-minus',          'No autorizado'],
                'en_procesamiento': ['bg-warning',  'bi-hourglass-split',      'En proceso'],
                'error':            ['bg-danger',   'bi-exclamation-triangle', 'Error'],
            };

            tbody.innerHTML = json.data.map(row => {
                const [bgCls, icon, lbl] = accionMap[row.accion] ?? ['bg-secondary', 'bi-question', row.accion];
                const esPruebas   = row.tipo_ambiente === '1';
                const ambienteLbl = esPruebas
                    ? '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25" style="font-size:0.65rem;">PRUEBAS</span>'
                    : '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25" style="font-size:0.65rem;">PRODUCCIÓN</span>';

                let detalle = row.mensaje || '';
                if (row.detalle_json) {
                    try {
                        const errs = JSON.parse(row.detalle_json);
                        if (Array.isArray(errs) && errs.length) {
                            detalle += '<ul class="mb-0 ps-3 mt-1" style="font-size:0.7rem;">';
                            errs.forEach(e => {
                                detalle += `<li><strong>[${e.tipo||e.id||''}]</strong> ${e.mensaje||''} ${e.info ? '<br><em class="text-muted">'+e.info+'</em>' : ''}</li>`;
                            });
                            detalle += '</ul>';
                        }
                    } catch(e) {}
                }
                if (row.numero_autorizacion && row.accion === 'autorizado') {
                    detalle += `<div class="font-monospace mt-1" style="font-size:0.65rem;word-break:break-all;">${row.numero_autorizacion}</div>`;
                }

                return `<tr>
                    <td class="ps-2 py-1 text-nowrap" style="font-size:0.72rem;">${row.created_at}</td>
                    <td class="py-1">${ambienteLbl}</td>
                    <td class="py-1"><span class="badge ${bgCls} bg-opacity-10 text-${bgCls.replace('bg-','')} border border-${bgCls.replace('bg-','')} border-opacity-25" style="font-size:0.65rem;"><i class="bi ${icon} me-1"></i>${lbl}</span></td>
                    <td class="py-1" style="font-size:0.72rem;">${detalle}</td>
                </tr>`;
            }).join('');

        } catch(e) {
            console.error('Error al cargar historial SRI:', e);
            tbody.innerHTML = '<tr><td colspan="4" class="text-center py-2 text-danger small">Error al cargar historial.</td></tr>';
        }
    }

    // ─── HELPERS ────────────────────────────────────────────────────────────

    function debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }

})();

// ─── Pestaña Asiento Contable (vista previa reutilizable) ───────────────────────
(function () {
    let _ncAsientoTab = null;
    function ncAsientoTab() {
        // Sin permiso sobre Asientos Contables la pestaña no se renderiza: nada que inicializar.
        if (!document.getElementById('nc-asiento-tbody')) return null;
        if (!_ncAsientoTab && typeof window.crearAsientoTab === 'function') {
            _ncAsientoTab = window.crearAsientoTab({
                prefijo: 'nc',
                moduloOrigen: 'nota_credito',
                previewUrl: `${BASE_URL}/modulos/notas_credito/getAsientoSugeridoAjax`,
                cuentasUrl: `${BASE_URL}/modulos/plan-cuentas/searchAjaxCuentas`,
                asientosUrl: `${BASE_URL}/modulos/asientos-contables`
            });
        }
        return _ncAsientoTab;
    }

    // Lo usa NC_resetearYMostrar para no arrastrar el asiento de la NC anterior.
    // Solo limpia si la pestaña ya se había inicializado (si no, no hay nada pintado).
    window.NC_limpiarAsientoTab = function () {
        if (_ncAsientoTab) _ncAsientoTab.limpiar();
    };

    document.addEventListener('DOMContentLoaded', function () {
        const btnTab = document.getElementById('tab-nc-contable-btn');
        if (btnTab) {
            btnTab.addEventListener('shown.bs.tab', function () {
                const tab = ncAsientoTab();
                const idEl = document.getElementById('nc_id');
                if (tab) tab.cargar(idEl ? idEl.value : 0);
            });
        }

        // Cada vez que se alza el modal arranca en la pestaña «Nota de crédito». Al abrir
        // una nota existente quedaba activa la pestaña de la anterior (Asiento, SRI), que
        // no volvía a dispararse y mostraba los datos de esa otra nota.
        const modalNcEl = document.getElementById('modalNC');
        if (modalNcEl) {
            modalNcEl.addEventListener('show.bs.modal', function (e) {
                if (e.target !== modalNcEl) return;
                const tabPrincipal = document.getElementById('tab-nc-principal-btn');
                if (tabPrincipal) bootstrap.Tab.getOrCreateInstance(tabPrincipal).show();
            });
        }
    });
})();


