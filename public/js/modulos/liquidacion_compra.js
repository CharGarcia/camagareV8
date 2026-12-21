(function() {
    'use strict';

    // Priorizar B_URL y R_MODULO inyectados desde PHP
    const B_BASE = (typeof B_URL !== 'undefined') ? B_URL : (window.location.origin + '/sistema/public');
    const API_URL = (typeof R_MODULO !== 'undefined') ? (B_BASE + '/' + R_MODULO) : (B_BASE + '/modulos/liquidacion-compra');

    let detalles = [];
    let pagos = [];
    let infoAdicional = [];
    let liquidacionActual = null;
    let sriDebounceTimer = null;
    const LC_STORAGE_KEY = `lc_borrador_${typeof ID_EMPRESA !== 'undefined' ? ID_EMPRESA : 0}_${typeof ID_USUARIO !== 'undefined' ? ID_USUARIO : 0}`;
    let _egresoDepsCargados = false;
    let _egresoDeps = null;
    // Documento autorizado o anulado: su contenido es historia y no se toca (lo fija
    // liqAplicarBloqueoEdicion al abrir el modal).
    let LC_BLOQUEADO = false;

    // Detalle de ítems como en Factura de Venta: Descripción y Adicional crecen en alto
    // con su texto y Código / Descripción / Adicional se ensanchan arrastrando el borde
    // del encabezado (ancho por usuario). Ver public/js/components/detalle_columnas.js.
    // Sin el componente (caché, despliegue a medias) el módulo sigue funcionando.
    const LC_DET = typeof window.CMG_detalleColumnas !== 'function'
        ? { engancharDescripcion() {}, ajustarDescripciones() {}, pausarAjuste() {} }
        : window.CMG_detalleColumnas({
            tabla:   '#liq-tabla-detalle',
            tbody:   '#tbodyDetalles',
            modal:   '#modalLiquidacion',
            anchos:  window.LC_DET_ANCHOS || {},
            modulo:  (typeof R_MODULO !== 'undefined') ? R_MODULO : 'modulos/liquidacion-compra',
            urlBase: (typeof B_URL !== 'undefined') ? B_URL : (window.location.origin + '/sistema/public'),
        });


    const r2 = v => window.CMG_r2(v); // redondeo común (public/js/app.js): 98,10 × 15% = 14,72, no 14,71

    // Configuración de facturación de la empresa (empresa_establecimiento), inyectada
    // por la vista. Los decimales son los mismos con los que se muestran precio y
    // cantidad en el resto del sistema: fijarlos en 2 recortaba el precio de las
    // empresas configuradas con más decimales, tanto al cargar un producto como al
    // reabrir la liquidación (y ese valor recortado era el que se volvía a guardar).
    const LC_CFG = window.LC_EMPRESA_CONFIG || {};
    // Decimales del establecimiento DE LA SERIE elegida (liq-punto): la config de
    // facturación es por establecimiento, igual que el modo de IVA. LC_CFG es el respaldo.
    const decPrecioLc = () => window.CMG_decimalesPunto(document.getElementById('liq-punto')?.value, 'precio',   LC_CFG.decimales_precio ?? 2);
    const decCantLc   = () => window.CMG_decimalesPunto(document.getElementById('liq-punto')?.value, 'cantidad', LC_CFG.decimales_cantidad ?? 2);
    // Modo de IVA del establecimiento de la serie elegida; LC_CFG.calculo_iva es el respaldo.
    const modoIva = () => window.CMG_modoIvaPunto(document.getElementById('liq-punto')?.value, LC_CFG.calculo_iva);

    // Campo normativo del SRI en la información adicional (Res. NAC-DGERCGC26-00000027):
    // el RUC del proveedor del sistema de facturación. Lo agrega y lo vuelve a forzar el
    // servidor en cada guardado desde la configuración global (SriProveedorHelper), así
    // que en pantalla es solo informativo: no se edita ni se elimina. Vacío = la empresa
    // todavía no configuró el RUC en /config/sri-proveedor.
    const LC_RUC_PROVEEDOR       = String(window.LC_RUC_PROVEEDOR_SRI || '').trim();
    const LC_CAMPO_RUC_PROVEEDOR = String(window.LC_CAMPO_RUC_PROVEEDOR_SRI || 'RUC Proveedor');

    /** Escapa un texto para interpolarlo dentro de un atributo HTML entre comillas dobles. */
    const lcAttr = v => String(v ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;')
                                       .replace(/</g, '&lt;').replace(/>/g, '&gt;');

    /**
     * Formatea con los decimales configurados, pero nunca por debajo de la precisión
     * real del valor (tope 6, el máximo del SRI). Al reabrir un borrador cuyo precio
     * traía más decimales que la configuración, recortarlo en el input cambiaría el
     * importe del documento al volver a guardarlo. Mismo criterio que
     * XmlLiquidacionCompraService::decConfig().
     */
    const lcFmt = (v, dec) => {
        const n = parseFloat(v) || 0;
        const limpio = n.toFixed(6).replace(/0+$/, '').replace(/\.$/, '');
        const pos = limpio.indexOf('.');
        const real = pos === -1 ? 0 : limpio.length - pos - 1;
        return n.toFixed(Math.min(6, Math.max(dec, real)));
    };

    // --- Funciones Globales ---
    window.abrirModalLiquidacion = abrirModalLiquidacionFn;
    window.abrirModalLiquidacionVer = abrirModalLiquidacionVerFn;
    window.LC_fetchSearch = fetchSearchFn;

    // Liquidación restaurada desde el listado (filtro estado:eliminada): repintar por AJAX
    // en vez de recargar la página. Solo para las de este módulo.
    document.addEventListener('documentoSriRestaurado', (e) => {
        if (!document.getElementById('tbodyLiquidaciones')) return;
        if (!String(e.detail?.url || '').startsWith(API_URL + '/')) return;
        e.preventDefault();
        fetchSearchFn(1);
    });

    // Exportación del LISTADO: usa el filtro y el orden vigentes en la vista.
    function lcUrlExportListado(tipo) {
        const b    = document.getElementById('buscar')?.value || '';
        const sort = window.LC_ordenCol || 'fecha_emision';
        const dir  = window.LC_ordenDir || 'DESC';
        return `${API_URL}/${tipo}?b=${encodeURIComponent(b)}&sort=${encodeURIComponent(sort)}&dir=${encodeURIComponent(dir)}`;
    }
    window.exportarPdfListado   = () => CMG_descargar(lcUrlExportListado('export-pdf'));
    window.exportarExcelListado = () => CMG_descargar(lcUrlExportListado('export-excel'));
    window.LC_agregarFila = agregarFilaFn;
    window.LC_removerFila = removerFilaFn;
    window.seleccionarProveedor = seleccionarProveedorFn;
    window.LC_guardar = guardarFn;
    window.LC_syncSecuencial = syncSecuencialFn;
    window.LC_agregarPago = agregarPagoFn;
    window.LC_agregarInfoAdicional = agregarInfoAdicionalFn;
    window.liqCopiarCampoSri = function(inputId) {
        const el = document.getElementById(inputId);
        const val = el ? el.value.trim() : '';
        if (!val) return;
        navigator.clipboard.writeText(val).then(() => {
            const btn = el.nextElementSibling;
            if (btn) {
                const icon = btn.querySelector('i');
                if (icon) { icon.classList.replace('bi-clipboard', 'bi-clipboard-check'); btn.classList.replace('btn-outline-secondary', 'btn-outline-success'); }
                setTimeout(() => {
                    if (icon) { icon.classList.replace('bi-clipboard-check', 'bi-clipboard'); btn.classList.replace('btn-outline-success', 'btn-outline-secondary'); }
                }, 2000);
            }
        }).catch(() => { if (el) { el.select(); document.execCommand('copy'); } });
    };
    window.liqCopiarClaveAcceso = function() { window.liqCopiarCampoSri('liq-sri-clave-acceso'); };

    document.addEventListener('DOMContentLoaded', () => {
        initSortableHeaders();
        initProviderSearch();

        ['liq-pago-loc-ext', ...LC_IDS_PAGO_EXT].forEach(id => {
            document.getElementById(id)?.addEventListener('change', lcSincronizarPagoExterior);
        });

        // Escuchar cuando se guarda un proveedor desde el modal compartido
        document.addEventListener('proveedorGuardado', (e) => {
            const res = e.detail;
            // Proveedor creado desde el modal de retención: no es para esta liquidación.
            if (document.getElementById('modalRetencion')?.classList.contains('show')) return;
            if (res.ok && res.data) {
                // Seleccionar automáticamente al nuevo proveedor
                seleccionarProveedorFn({
                    id: res.id,
                    nombre: res.nombre || res.data.razon_social || res.data.nombre,
                    identificacion: res.data.identificacion,
                    tipo_id: res.data.tipo_id_proveedor,
                    email: res.data.email
                });
            }
        });
        
        // Registrar auto-guardado
        lcRegistrarAutoGuardado();

        // Listeners para pestañas de Pagos y Retenciones
        const tabPagos = document.getElementById('tab-liq-pagos-btn');
        if (tabPagos) {
            tabPagos.addEventListener('shown.bs.tab', () => {
                window.LC_cargarPagosTab();
            });
        }
        const tabRet = document.getElementById('tab-liq-retenciones-btn');
        if (tabRet) {
            tabRet.addEventListener('shown.bs.tab', () => {
                window.LC_cargarRetencionesCompra();
            });
        }
        // Al cerrar el modal de retención (emitida, anulada o eliminada desde ahí),
        // refrescar la pestaña Retenciones de la liquidación que sigue abierta.
        const modalRetEl = document.getElementById('modalRetencion');
        if (modalRetEl) {
            modalRetEl.addEventListener('hidden.bs.modal', () => {
                const idLiq = (document.getElementById('liq-id') || {}).value;
                if (idLiq) window.LC_cargarRetencionesCompra();
            });
        }
        // Pestaña «Asiento contable»: solo existe con acceso a Contabilidad → Asientos Contables.
        const tabAsi = document.getElementById('tab-liq-asiento-btn');
        if (tabAsi) {
            tabAsi.addEventListener('shown.bs.tab', () => {
                const tab = lcAsientoTab();
                if (tab) tab.cargar(document.getElementById('liq-id')?.value || 0);
            });
        }

        // Cada vez que se alza el modal arranca en la pestaña «Liquidación». Si quedaba
        // activa otra (Pagos, Retenciones, Asiento…) de la liquidación vista antes, esa
        // pestaña no volvía a dispararse (ya estaba activa) y mostraba los datos viejos.
        const modalLiqEl = document.getElementById('modalLiquidacion');
        if (modalLiqEl) {
            modalLiqEl.addEventListener('show.bs.modal', (e) => {
                if (e.target === modalLiqEl) lcMostrarPestanaLiquidacion();
            });
        }
    });

    function lcMostrarPestanaLiquidacion() {
        const tabBtn = document.getElementById('tab-liq-compra-btn');
        if (tabBtn) bootstrap.Tab.getOrCreateInstance(tabBtn).show();
        // Sub-pestañas del pie (Info. Adicional / Pagos SRI / Sustento): la primera.
        const subTab = document.querySelector('#modalLiquidacion [data-bs-target="#subtab-info-extra"]');
        if (subTab) bootstrap.Tab.getOrCreateInstance(subTab).show();
    }

    // ── Pestaña Asiento contable ─────────────────────────────────────────────
    // Componente compartido: muestra el asiento de la liquidación y —con permiso de actualizar
    // en Asientos Contables— permite corregirlo y guardarlo validando el cuadre vs. el documento.
    let _lcAsientoTab = null;
    function lcAsientoTab() {
        if (!document.getElementById('liq-asiento-tbody')) return null;
        if (!_lcAsientoTab && typeof window.crearAsientoTab === 'function') {
            _lcAsientoTab = window.crearAsientoTab({
                prefijo: 'liq',
                moduloOrigen: 'liquidacion_compra',
                cuentasUrl: `${window.BASE_URL}/modulos/plan-cuentas/searchAjaxCuentas`,
                asientosUrl: `${window.BASE_URL}/modulos/asientos-contables`
            });
        }
        return _lcAsientoTab;
    }


    function initSortableHeaders() {
        document.querySelectorAll('.sortable-header').forEach(th => {
            th.addEventListener('click', () => {
                const sort = th.dataset.sort;
                const urlParams = new URLSearchParams(window.location.search);
                // Preferencia inicial desde el servidor; si no, parámetros de URL; si no, defaults
                const currentSort = window.LC_ordenCol || urlParams.get('sort') || 'fecha_emision';
                const currentDir  = window.LC_ordenDir || urlParams.get('dir') || 'DESC';
                let dir = (sort === currentSort && currentDir === 'ASC') ? 'DESC' : 'ASC';
                if (typeof window.guardarOrdenacionVista === 'function') {
                    window.guardarOrdenacionVista('liquidacion_compra', sort, dir);
                }
                fetchSearchFn(1, sort, dir);
            });
        });
    }

    function fetchSearchFn(page = 1, sort = '', dir = '') {
        const buscarEl = document.getElementById('buscar');
        const buscar = buscarEl ? buscarEl.value : '';
        const url = new URL(API_URL + '/searchAjax', window.location.origin);
        url.searchParams.append('page', page);
        url.searchParams.append('b', buscar);
        if (sort) url.searchParams.append('sort', sort);
        if (dir) url.searchParams.append('dir', dir);

        // Mismo indicador que el buscador (FiltrosModal): la tabla se atenúa mientras
        // carga, también al paginar y ordenar. Se devuelve la promesa para que el
        // componente apague su spinner cuando termine.
        const tbodyCarga = document.getElementById('tbodyLiquidaciones');
        if (tbodyCarga) tbodyCarga.classList.add('fm-cargando-target');
        // Solo vale la ÚLTIMA búsqueda: la anterior se cancela y nunca pinta encima.
        if (window.LC_busquedaCtrl) window.LC_busquedaCtrl.abort();
        const ctrl = new AbortController();
        window.LC_busquedaCtrl = ctrl;
        return fetch(url, { signal: ctrl.signal })
            .then(r => r.json())
            .then(res => {
                if (ctrl !== window.LC_busquedaCtrl) return;
                const tbody = document.getElementById('tbodyLiquidaciones');
                const pInfo = document.getElementById('paginationInfo');
                if (res.ok && tbody) {
                    tbody.innerHTML = res.rows;
                    if (pInfo) pInfo.innerText = res.info;
                    updatePaginationUI(page, res.totalPages);
                }
            })
            .catch(err => { if (err.name !== 'AbortError') console.error("Error LC_fetchSearch:", err); })
            .finally(() => {
                if (tbodyCarga && ctrl === window.LC_busquedaCtrl) tbodyCarga.classList.remove('fm-cargando-target');
            });
    }

    function updatePaginationUI(currentPage, totalPages) {
        const container = document.getElementById('paginationContainer');
        if (!container) return;
        container.innerHTML = `
            <button type="button" class="btn btn-outline-secondary" ${currentPage <= 1 ? 'disabled' : ''} onclick="window.LC_fetchSearch(${currentPage - 1})"><i class="bi bi-chevron-left"></i></button>
            <button type="button" class="btn btn-outline-secondary" ${currentPage >= totalPages ? 'disabled' : ''} onclick="window.LC_fetchSearch(${currentPage + 1})"><i class="bi bi-chevron-right"></i></button>
        `;
    }

    // --- Modal Logic ---
    function lcResetearYMostrar() {
        liquidacionActual = null;
        // Sin esto, LC_ID_ACTIVO conserva el id de la liquidación abierta antes: las
        // acciones de documento (anular, eliminar) apuntarían al registro equivocado.
        window.LC_ID_ACTIVO = null;
        detalles = [];
        const defaultPago = document.getElementById('liq-pago-fav') ? document.getElementById('liq-pago-fav').value : '';
        pagos = [{ id: Date.now(), id_forma_pago: defaultPago, total: 0 }];
        infoAdicional = [];

        document.getElementById('formLiquidacion').reset();
        document.getElementById('liq-id').value = '';
        document.getElementById('liq-id-proveedor').value = '';
        document.getElementById('search-proveedor').value = '';
        lcCargarPagoExterior({});
        document.getElementById('tituloModalLiq').textContent = 'Nueva Liquidación de Compras y Servicios';
        liqResetSri();

        document.getElementById('tbodyDetalles').innerHTML = '';
        
        lcMostrarPestanaLiquidacion();

        const pt = document.getElementById('liq-punto');
        if (pt && pt.value) syncSecuencialFn(pt.value);

        agregarFilaFn();
        renderPagos();
        renderInfoAdicional();
        LC_calcTotales();
        liqAplicarBloqueoEdicion({ estado: 'borrador' }); // desbloquear edición
        liqActualizarBadgeEstado(''); // sin número aún: ocultar badge

        if (typeof window.aplicarFavoritosModal === 'function') {
            window.aplicarFavoritosModal('#modalLiquidacion');
        }

        const modalEl = document.getElementById('modalLiquidacion');
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    function abrirModalLiquidacionFn() {
        const modalEl = document.getElementById('modalLiquidacion');
        
        // Verificar si hay un borrador guardado
        let borrador = null;
        try {
            const raw = localStorage.getItem(LC_STORAGE_KEY);
            if (raw) borrador = JSON.parse(raw);
        } catch (e) {}

        if (borrador && (borrador.id_proveedor || borrador.detalles.length > 0)) {
            const div = document.createElement('div');
            div.id = 'lc-borrador-aviso';
            div.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,.45);z-index:9999;display:flex;align-items:center;justify-content:center;';
            div.innerHTML = `
                <div class="bg-white rounded-3 shadow-lg p-4" style="max-width:420px;width:90%;">
                    <div class="d-flex align-items-center gap-2 mb-3">
                        <i class="bi bi-exclamation-triangle-fill text-warning fs-4"></i>
                        <h6 class="fw-bold mb-0">Liquidación sin guardar</h6>
                    </div>
                    <p class="small text-muted mb-4">Hay una liquidación en borrador del proveedor <strong>${borrador.search_proveedor || 'desconocido'}</strong> que no fue guardada. ¿Qué desea hacer?</p>
                    <div class="d-flex gap-2 justify-content-end">
                        <button class="btn btn-sm btn-outline-secondary" id="lc-aviso-nueva">
                            <i class="bi bi-file-earmark-plus me-1"></i> Nueva liquidación
                        </button>
                        <button class="btn btn-sm btn-primary" id="lc-aviso-restaurar">
                            <i class="bi bi-arrow-counterclockwise me-1"></i> Cargar borrador
                        </button>
                    </div>
                </div>`;
            document.body.appendChild(div);

            document.getElementById('lc-aviso-restaurar').onclick = () => {
                div.remove();
                lcResetearYMostrar(); // Inicializa pero luego sobreescribimos con el restaurar
                setTimeout(() => lcRestaurar(borrador), 100);
            };

            document.getElementById('lc-aviso-nueva').onclick = () => {
                lcLimpiarBorrador();
                div.remove();
                lcResetearYMostrar();
            };
            return;
        }

        lcResetearYMostrar();
    }



    // Id de tarifa por defecto para filas nuevas: 15% (vigente) si existe,
    // de lo contrario la primera tarifa activa del catálogo. Evita el id 2 (12%,
    // inactivo) que no está en el dropdown y hacía que el <select> cayera en 0%.
    function ivaDefaultId() {
        const tarifas = window.TARIFAS_IVA || [];
        const t15 = tarifas.find(t => parseFloat(t.porcentaje_iva) === 15);
        if (t15) return t15.id;
        return tarifas.length ? tarifas[0].id : 0;
    }

    // Deriva el id de tarifa_iva (para el <select> de IVA) desde el impuesto
    // guardado del detalle: primero por código SRI (distingue 0%/No Objeto/Exento),
    // luego por porcentaje como respaldo.
    function resolverIdTarifaIva(d) {
        if (d.id_tarifa_iva) return d.id_tarifa_iva;
        const imp = (Array.isArray(d.impuestos) && d.impuestos.length) ? d.impuestos[0] : null;
        if (!imp) return 0;
        const tarifas = window.TARIFAS_IVA || [];
        let match = tarifas.find(t => String(t.codigo) === String(imp.codigo_porcentaje));
        if (!match) match = tarifas.find(t => parseFloat(t.porcentaje_iva) === parseFloat(imp.tarifa));
        return match ? match.id : 0;
    }

    // Bloquea/desbloquea la edición del modal según el estado. Los comprobantes
    // AUTORIZADOS por el SRI (o ANULADOS) son inmutables: solo lectura.
    function liqAplicarBloqueoEdicion(cab) {
        const estado = (cab && cab.estado ? String(cab.estado) : '').toLowerCase();
        const bloqueado = estado === 'autorizado' || estado === 'anulado';
        LC_BLOQUEADO = bloqueado;

        // Campos de cabecera
        ['liq-fecha', 'liq-punto', 'liq-secuencial', 'liq-sustento', 'search-proveedor'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.disabled = bloqueado;
        });

        // Controles dentro de detalles, pagos e info adicional
        document.querySelectorAll(
            '#tbodyDetalles input, #tbodyDetalles textarea, #tbodyDetalles select, #tbodyDetalles button, ' +
            '#container-pagos input, #container-pagos select, #container-pagos button, ' +
            '#container-info-adicional input, #container-info-adicional select, #container-info-adicional button'
        ).forEach(el => { el.disabled = bloqueado; });

        // Botones de agregar línea/pago/info
        document.querySelectorAll('[onclick*="LC_agregarFila"], [onclick*="LC_agregarPago"], [onclick*="LC_agregarInfoAdicional"]')
            .forEach(el => { el.style.display = bloqueado ? 'none' : ''; });

        // Guardar y Enviar al SRI
        const btnGuardar = document.getElementById('btnGuardarLiq');
        if (btnGuardar) btnGuardar.style.display = bloqueado ? 'none' : '';
        const btnSri = document.getElementById('btnEnviarSri');
        if (btnSri) btnSri.style.display = (estado === 'autorizado') ? 'none' : '';

        // Pago al exterior: respeta el bloqueo y, si no lo hay, la dependencia
        // tipo de pago → país/convenio/retención.
        lcSincronizarPagoExterior();

        // Eliminar: solo con la liquidación ya guardada y en BORRADOR (un comprobante
        // emitido se anula, no se borra). El botón no existe si el usuario no tiene
        // permiso de eliminar (lo condiciona la vista).
        const btnEliminar = document.getElementById('btnEliminarLiq');
        if (btnEliminar) {
            const tieneId = !!(cab && cab.id);
            const puedeEliminar = tieneId && (estado === '' || estado === 'borrador');
            btnEliminar.classList.toggle('d-none', !puedeEliminar);
        }
    }

    // Badge de estado junto al número, en el encabezado del modal.
    function liqActualizarBadgeEstado(estado) {
        const badge = document.getElementById('liq-badge-estado');
        if (!badge) return;
        const e = (estado || '').toLowerCase();
        const mapa = {
            'borrador':      ['bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25', 'Borrador'],
            'contabilizado': ['bg-info bg-opacity-10 text-info border border-info border-opacity-25',                'Contabilizado'],
            'autorizado':    ['bg-success bg-opacity-10 text-success border border-success border-opacity-25',       'Autorizado'],
            'aprobado':      ['bg-success bg-opacity-10 text-success border border-success border-opacity-25',       'Aprobado'],
            'anulado':       ['bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25',          'Anulado'],
        };
        if (!e || !mapa[e]) { badge.className = 'badge ms-2 d-none'; badge.textContent = ''; return; }
        const [cls, lbl] = mapa[e];
        badge.className = 'badge ms-2 ' + cls;
        badge.style.fontSize = '0.72rem';
        badge.style.verticalAlign = 'middle';
        badge.textContent = lbl;
    }

    function abrirModalLiquidacionVerFn(row) {
        const data = JSON.parse(row.dataset.row);
        // Solo pinta la ÚLTIMA liquidación pedida: si se abren dos seguidas, la respuesta
        // tardía de la primera no debe sobrescribir el modal de la segunda.
        const token = (window.LC_aperturaToken = (window.LC_aperturaToken || 0) + 1);
        fetch(`${API_URL}/getLiquidacionAjax?id=${data.id}`, { cache: 'no-store' })
            .then(r => r.json())
            .then(res => {
                if (token !== window.LC_aperturaToken) return;
                if (res.ok) {
                    lcMostrarPestanaLiquidacion();
                    liquidacionActual = res.cabecera;
                    detalles = res.detalles.map(d => ({
                        ...d,
                        id_temp: Date.now() + Math.random(),
                        // El IVA del ítem vive en la tabla de impuestos, no en el detalle.
                        // Resolver el id de la tarifa desde el impuesto guardado para que
                        // el <select> conserve el IVA real y no se resetee al abrir/guardar.
                        id_tarifa_iva: resolverIdTarifaIva(d),
                        adicional: d.info_adicional || '',
                        // El subtotal de la línea es el GUARDADO (lo que se emitió); solo
                        // si faltara se recalcula. Recalcularlo siempre mostraba un
                        // centavo distinto al del documento cuando cantidad × precio no
                        // daba un número exacto de centavos.
                        total: (d.precio_total_sin_impuesto !== undefined && d.precio_total_sin_impuesto !== null && d.precio_total_sin_impuesto !== '')
                            ? parseFloat(d.precio_total_sin_impuesto)
                            : Math.max(0, r2(r2(parseFloat(d.cantidad) * parseFloat(d.precio_unitario)) - parseFloat(d.descuento)))
                    }));
                    // La BD/getPagos devuelve la columna `forma_pago`, pero el render y el resto del JS
                    // usan `id_forma_pago`. Se normaliza para que el <select> muestre la forma de pago
                    // (aplica tanto a liquidaciones migradas como a las nativas al reabrirlas).
                    pagos = (res.pagos || []).map(p => ({ ...p, id_forma_pago: p.id_forma_pago ?? p.forma_pago }));
                    infoAdicional = res.info_adicional;

                    poblarFormulario(res.cabecera);
                    liqCargarHistorialSri(res.cabecera.id);
                    renderDetalles();
                    renderPagos();
                    renderInfoAdicional();
                    // El bloqueo va ANTES de recalcular: LC_calcTotales() sincroniza el
                    // monto del pago único y necesita saber si el documento ya está
                    // emitido para no pisar el valor con el que se emitió.
                    liqAplicarBloqueoEdicion(res.cabecera);
                    LC_calcTotales();
                    liqActualizarBadgeEstado(res.cabecera.estado);

                    const seqCompleto = `${res.cabecera.establecimiento || '001'}-${res.cabecera.punto_emision || '001'}-${res.cabecera.secuencial || ''}`;
                    document.getElementById('tituloModalLiq').textContent = 'Liquidación de compras y servicios ' + seqCompleto;

                    window.LC_ID_ACTIVO = res.cabecera.id;

                    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalLiquidacion')).show();
                }
            });
    }

    function poblarFormulario(cab) {
        document.getElementById('liq-id').value = cab.id;
        document.getElementById('liq-fecha').value = cab.fecha_emision;
        document.getElementById('liq-punto').value = cab.id_punto_emision;
        document.getElementById('liq-secuencial').value = cab.secuencial;
        // Liquidación existente: sin aviso de números omitidos (solo aplica a una nueva).
        document.getElementById('liq-id-proveedor').value = cab.id_proveedor;
        document.getElementById('search-proveedor').value = cab.proveedor_nombre || '';
        document.getElementById('liq-sustento').value = cab.id_sustento_tributario || '';
        lcCargarPagoExterior(cab);

        // Poblar datos SRI
        liqPoblarSri(cab);
    }

    function liqResetSri() {
        const set = (id, v) => { const el = document.getElementById(id); if (el) el.value = v || ''; };
        set('liq-sri-clave-acceso', '');
        set('liq-sri-ambiente', '');
        set('liq-sri-tipo-emision', '');
        set('liq-sri-numero-autorizacion', '');
        set('liq-sri-fecha-autorizacion', '');
        set('liq-sri-numero-documento', '');
        set('liq-sri-identificacion-proveedor', '');
        set('liq-sri-correo-proveedor', '');
        window.LC_FECHA_EMISION   = null;
        window.LC_PROVEEDOR_RUC   = '';
        const badge = document.getElementById('liq-sri-badge-estado');
        if (badge) { badge.textContent = 'Sin enviar'; badge.className = 'badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-2'; }
        const hist = document.getElementById('liq-sri-tbody-historial');
        if (hist) hist.innerHTML = '<tr><td colspan="4" class="text-center py-3 text-muted">Sin historial de envíos.</td></tr>';
        const btnAnular = document.getElementById('btnAnularLiq');
        if (btnAnular) btnAnular.classList.add('d-none');
        // Anulación en el SRI: aviso y solicitudes eran del documento anterior.
        document.getElementById('liq-sri-aviso-anular-directo')?.classList.add('d-none');
        document.getElementById('liq-sri-anulaciones-wrap')?.classList.add('d-none');
    }

    function liqPoblarSri(cab) {
        liqResetSri();
        const set = (id, v) => { const el = document.getElementById(id); if (el) el.value = v || ''; };
        set('liq-sri-clave-acceso', cab.clave_acceso || '');

        const elAmb     = document.getElementById('liq-sri-ambiente');
        const elEmision = document.getElementById('liq-sri-tipo-emision');
        if (elAmb)     { const esPruebas = String(cab.tipo_ambiente) === '1'; elAmb.value = cab.tipo_ambiente ? (esPruebas ? '1 - PRUEBAS' : '2 - PRODUCCIÓN') : '—'; }
        if (elEmision) { elEmision.value = String(cab.tipo_emision) === '1' ? '1 - NORMAL' : (cab.tipo_emision || '—'); }

        // Número de documento
        const elNroDoc = document.getElementById('liq-sri-numero-documento');
        if (elNroDoc) {
            const est = (cab.establecimiento  || '').toString().padStart(3, '0');
            const pto = (cab.punto_emision    || '').toString().padStart(3, '0');
            const sec = (cab.secuencial       || '').toString().padStart(9, '0');
            elNroDoc.value = `${est}-${pto}-${sec}`;
        }

        // Identificación y correo del proveedor
        set('liq-sri-identificacion-proveedor', cab.proveedor_ruc   || '');
        set('liq-sri-correo-proveedor',         cab.proveedor_email || '');

        // Guardar globales para validaciones de anulación
        window.LC_FECHA_EMISION = (cab.fecha_emision || '').split(' ')[0].split('T')[0] || null;
        window.LC_PROVEEDOR_RUC = (cab.proveedor_ruc || '').trim();

        // Datos para acciones de documento (correo / WhatsApp)
        window.LC_PROVEEDOR_EMAIL    = (cab.proveedor_email    || '').trim();
        window.LC_PROVEEDOR_TELEFONO = (cab.proveedor_telefono || '').trim();
        window.LC_PROVEEDOR_NOMBRE   = (cab.proveedor_nombre   || '').trim();
        window.LC_NRO_DOC = `${(cab.establecimiento||'001').toString().padStart(3,'0')}-${(cab.punto_emision||'001').toString().padStart(3,'0')}-${(cab.secuencial||'').toString().padStart(9,'0')}`;

        // Mostrar botón anular si el estado lo permite
        const btnAnular = document.getElementById('btnAnularLiq');
        if (btnAnular) {
            const estado = (cab.estado || '').toLowerCase();
            if (estado !== 'anulado' && estado !== 'borrador') {
                btnAnular.classList.remove('d-none');
            } else {
                btnAnular.classList.add('d-none');
            }
        }

        // Anulación en el SRI desde el botón Anular (public/js/anulacion-sri.js): aviso y solicitudes.
        if (window.CMG_AnulacionSri && cab.id) {
            CMG_AnulacionSri.cargarPestana({
                urlBase: API_URL, id: cab.id, idActual: () => window.LC_ID_ACTIVO,
                estado: cab.estado, tipoAmbiente: cab.tipo_ambiente, correo: cab.proveedor_email,
                aviso: 'liq-sri-aviso-anular-directo', wrap: 'liq-sri-anulaciones-wrap',
                tbody: 'liq-sri-tbody-anulaciones', nombre: 'esta liquidación', pestana: '#tab-liq-sri'
            });
        }
        window.LC_CAB_SRI = { id: cab.id, estado: cab.estado, tipo_ambiente: cab.tipo_ambiente, proveedor_email: cab.proveedor_email };

        // Delegar el estado, la fecha formateada y los mensajes a la función unificada
        liqActualizarPestanhaSri({
            estado_sri: cab.estado,
            numero_autorizacion: cab.numero_autorizacion || cab.clave_acceso,
            fecha_autorizacion: cab.fecha_autorizacion,
            mensajes_sri: cab.mensajes_sri
        });
    }

    function ucFirst(s) { return s ? s.charAt(0).toUpperCase() + s.slice(1) : s; }

    // --- Details Grid ---
    function agregarFilaFn(item = null) {
        // Validación: No permitir agregar si la última fila no tiene descripción
        if (!item) {
            const lastRow = document.querySelector('#tbodyDetalles .row-detalle:last-child');
            if (lastRow) {
                const lastDesc = lastRow.querySelector('.input-descripcion').value.trim();
                if (!lastDesc) {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Atención',
                            text: 'Debe completar la descripción del ítem actual antes de agregar uno nuevo.',
                            timer: 2000,
                            showConfirmButton: false
                        });
                    }
                    lastRow.querySelector('.input-descripcion').focus();
                    return;
                }
            }
        }

        const tbody = document.getElementById('tbodyDetalles');
        const tr = document.createElement('tr');
        tr.className = 'row-detalle';
        
        // Determinar valores iniciales
        const id_producto = item ? (item.id_producto || '') : '';
        const codigo = item ? (item.codigo_principal || item.codigo || '') : '';
        const descripcion = item ? (item.descripcion || '') : '';
        const adicional = item ? (item.info_adicional || item.adicional || '') : '';
        const cantidad = item ? (item.cantidad || 1) : 1;
        const p_unitario = item ? parseFloat(item.precio_unitario || 0) : 0;
        const descuento = item ? parseFloat(item.descuento || 0) : 0;
        const id_tarifa = item ? (item.id_tarifa_iva || item.tarifa_iva || ivaDefaultId()) : ivaDefaultId();
        const total = item ? parseFloat(item.total || 0) : 0;

        tr.innerHTML = `
            <td class="ps-3">
                <input type="text" class="input-detalle input-codigo" placeholder="Código">
                <input type="hidden" class="input-id-producto">
            </td>
            <td><textarea rows="2" class="input-detalle input-descripcion" placeholder="Descripción"></textarea></td>
            <td><textarea rows="2" class="input-detalle input-adicional" placeholder="Info extra..."></textarea></td>
            <td><input type="number" class="input-detalle text-center input-cantidad" value="${lcFmt(cantidad, decCantLc())}" step="any" oninput="window.LC_calcFila(this)"></td>
            <td><input type="number" class="input-detalle text-end input-precio" value="${lcFmt(p_unitario, decPrecioLc())}" step="any" oninput="window.LC_calcSinImp(this)"></td>
            <td><input type="number" class="input-detalle text-end input-desc" value="${descuento.toFixed(2)}" step="0.01" oninput="window.LC_calcFila(this)"></td>
            <td>
                <select class="form-select form-select-sm border-0 bg-transparent py-0 input-iva" style="font-size:0.8rem" onchange="window.LC_syncPrecioIva(this)">
                    ${(window.TARIFAS_IVA || []).map(t => {
                        const pct = parseFloat(t.porcentaje_iva || t.porcentaje || 0);
                        const label = t.nombre || t.descripcion || t.tarifa || ('IVA ' + pct + '%');
                        return `<option value="${pct}" data-id="${t.id}" ${parseInt(id_tarifa) === parseInt(t.id) ? 'selected' : ''}>${label}</option>`;
                    }).join('')}
                </select>
            </td>
            <td class="text-end fw-bold pt-2 pe-4">$<span class="subtotal-line">${total.toFixed(2)}</span></td>
            <td class="text-center pt-1">
                <button type="button" class="btn btn-link btn-sm text-danger p-0 shadow-none border-0" onclick="window.LC_removerFila(this)" title="Eliminar ítem">
                    <i class="bi bi-trash3 fs-6"></i>
                </button>
            </td>
        `;

        tbody.appendChild(tr);

        // Manejo de navegación con Enter
        const inputCant = tr.querySelector('.input-cantidad');
        const inputPrec = tr.querySelector('.input-precio');
        const inputDesc = tr.querySelector('.input-descripcion');
        const inputAdic = tr.querySelector('.input-adicional');
        const inputCod = tr.querySelector('.input-codigo');

        // Valores por .value (no interpolados en el HTML): comillas o "<" del texto no
        // rompen la fila. Descripción y Adicional crecen en alto con su texto.
        LC_DET.engancharDescripcion(inputDesc);
        LC_DET.engancharDescripcion(inputAdic);
        inputCod.value = codigo;
        tr.querySelector('.input-id-producto').value = id_producto;
        inputDesc.value = descripcion;
        inputAdic.value = adicional;
        // Sin saltos de línea (el SRI los recibe como un solo texto): al salir del campo
        // se colapsan los espacios y saltos que vengan de un pegado.
        [inputDesc, inputAdic].forEach(ta => ta.addEventListener('blur', () => {
            const limpio = ta.value.replace(/\s+/g, ' ').trim();
            if (limpio !== ta.value) ta.value = limpio;
        }));

        inputDesc.addEventListener('keydown', e => {
            if (e.key === 'Enter') { e.preventDefault(); inputAdic.focus(); inputAdic.select(); }
        });
        inputAdic.addEventListener('keydown', e => {
            if (e.key === 'Enter') { e.preventDefault(); inputCant.focus(); inputCant.select(); }
        });
        inputCant.addEventListener('keydown', e => {
            if (e.key === 'Enter') { e.preventDefault(); inputPrec.focus(); inputPrec.select(); }
        });
        inputPrec.addEventListener('keydown', e => {
            if (e.key === 'Enter') { 
                e.preventDefault(); 
                // Al presionar enter en precio, si es la última fila, agregar una nueva
                const isLast = tr === tbody.lastElementChild;
                if (isLast) agregarFilaFn();
                else {
                    const nextRow = tr.nextElementSibling;
                    if (nextRow) nextRow.querySelector('.input-descripcion').focus();
                }
            }
        });
        
        // inputCod.addEventListener('focus', function() { initProductSearchFn(this, 'codigo'); });
        // inputDesc.addEventListener('focus', function() { initProductSearchFn(this, 'nombre'); });

        actualizarContadorItems();
        if (!item) {
            inputDesc.focus();
            LC_calcTotales();
        }
    }

    function removerFilaFn(btn) {
        btn.closest('tr').remove();
        actualizarContadorItems();
        LC_calcTotales();
    }

    function renderDetalles() {
        const tbody = document.getElementById('tbodyDetalles');
        tbody.innerHTML = '';
        // Carga en bloque: medir el alto de cada descripción al asignarla sería O(n²);
        // se miden todas juntas al reanudar.
        LC_DET.pausarAjuste(true);
        try { detalles.forEach(d => agregarFilaFn(d)); }
        finally { LC_DET.pausarAjuste(false); }
    }

    function actualizarContadorItems() {
        const count = document.querySelectorAll('#tbodyDetalles .row-detalle').length;
        const el = document.getElementById('liq-count-items');
        if (el) el.textContent = count;
    }

    window.LC_syncPrecioIva = function(el) {
        window.LC_calcFila(el);
    };

    window.LC_calcSinImp = function(el) {
        window.LC_calcFila(el);
    };

    window.LC_calcFila = function(el) {
        const tr = el.closest('tr');
        const cant = parseFloat(tr.querySelector('.input-cantidad').value) || 0;
        const prec = parseFloat(tr.querySelector('.input-precio').value) || 0;
        const desc = parseFloat(tr.querySelector('.input-desc').value) || 0;

        const subtotalBruto = r2(cant * prec);
        // Nunca negativo: un descuento mayor al bruto deja la línea en 0, igual que
        // lo guarda el service (un neto negativo no existe en el XML del SRI).
        const subtotalNeto = Math.max(0, r2(subtotalBruto - desc));

        tr.querySelector('.subtotal-line').textContent = subtotalNeto.toFixed(2);
        LC_calcTotales();
    };

    // --- Totals Calculation ---
    function LC_calcTotales() {
        const modoIvaDoc = modoIva();
        // subtotalGeneral es NETO (el descuento de cada línea ya está restado), igual
        // que en Facturas de Venta: es el número que se guarda en total_sin_impuestos
        // y el que el SRI compara contra importeTotal = totalSinImpuestos + Σ IVA.
        let subtotalGeneral = 0;
        let descuentoTotal = 0;
        // Agrupado por ID de tarifa, no por porcentaje: 0%, Exento y No Objeto de IVA
        // comparten tarifa 0 pero son conceptos distintos, y así los separan el PDF y
        // el XML (códigos 0 / 7 / 6).
        const grupos = {};

        document.querySelectorAll('#tbodyDetalles .row-detalle').forEach(tr => {
            const cant = parseFloat(tr.querySelector('.input-cantidad').value) || 0;
            const prec = parseFloat(tr.querySelector('.input-precio').value) || 0;
            const desc = parseFloat(tr.querySelector('.input-desc').value) || 0;
            const ivaSelect = tr.querySelector('.input-iva');
            const optIva = ivaSelect.options[ivaSelect.selectedIndex];
            const ivaPct = parseFloat(ivaSelect.value) || 0;
            const key = optIva.dataset.id || ivaPct.toFixed(2);

            const bruto = r2(cant * prec);
            const neto = Math.max(0, r2(bruto - desc));

            subtotalGeneral = r2(subtotalGeneral + neto);
            descuentoTotal = r2(descuentoTotal + desc);

            if (!grupos[key]) {
                grupos[key] = {
                    pct: ivaPct,
                    base: 0,
                    iva: 0,
                    nombre: optIva.text
                };
            }
            grupos[key].base = r2(grupos[key].base + neto);
            // Modo línea a línea: se acumula el IVA ya redondeado de cada renglón.
            if (modoIvaDoc === 'linea_linea') {
                grupos[key].iva = r2(grupos[key].iva + r2(neto * ivaPct / 100));
            }
        });

        // Modo al subtotal: el IVA se calcula sobre la base acumulada de cada tarifa.
        if (modoIvaDoc === 'subtotal') {
            Object.values(grupos).forEach(g => {
                g.iva = r2(g.base * g.pct / 100);
            });
        }

        const ivaTotal = Object.values(grupos).reduce((acc, g) => r2(acc + g.iva), 0);
        // subtotalGeneral ya es neto: NO volver a restar descuentoTotal aquí.
        const totalFinal = r2(subtotalGeneral + ivaTotal);

        document.getElementById('liq-lbl-subtotal').innerText = subtotalGeneral.toFixed(2);
        document.getElementById('liq-lbl-descuento').innerText = descuentoTotal.toFixed(2);
        document.getElementById('liq-lbl-total').innerText = totalFinal.toFixed(2);

        // Render bases grouping
        const subTotalesDiv = document.getElementById('liq-lbl-subtotales-iva');
        if (subTotalesDiv) {
            subTotalesDiv.innerHTML = '';
            Object.values(grupos).forEach(g => {
                subTotalesDiv.innerHTML += `
                    <div class="d-flex justify-content-between align-items-center mb-1 text-muted">
                        <span class="small">Subtotal ${g.nombre}</span>
                        <span class="fw-bold">${g.base.toFixed(2)}</span>
                    </div>
                `;
            });
        }

        // Render iva grouping
        const ivasDiv = document.getElementById('liq-lbl-ivas-grupo');
        if (ivasDiv) {
            ivasDiv.innerHTML = '';
            Object.values(grupos).forEach(g => {
                if (g.iva > 0) {
                    ivasDiv.innerHTML += `
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-muted small">(+) ${g.nombre}</span>
                            <span class="fw-bold">${g.iva.toFixed(2)}</span>
                        </div>
                    `;
                }
            });
        }

        // Sync first payment if exists — solo mientras la liquidación se puede editar.
        // En una autorizada o anulada esto pisaba el monto REAL ya guardado con el total
        // recién recalculado, que puede diferir en centavos si el modo de cálculo del
        // IVA de la empresa cambió después de emitida.
        const inputPago = document.querySelector('#container-pagos input');
        if (!LC_BLOQUEADO && inputPago && document.querySelectorAll('#container-pagos .row').length === 1) {
            inputPago.value = totalFinal.toFixed(2);
        }
    }

    // =====================================================================
    // LOCAL STORAGE — Auto-guardado de borrador
    // =====================================================================

    function lcCapturarEstado() {
        const estado = {
            id_proveedor: document.getElementById('liq-id-proveedor')?.value || '',
            search_proveedor: document.getElementById('search-proveedor')?.value || '',
            id_sustento_tributario: document.getElementById('liq-sustento')?.value || '',
            fecha_emision: document.getElementById('liq-fecha')?.value || '',
            id_punto_emision: document.getElementById('liq-punto')?.value || '',
            pago_exterior: lcRecolectarPagoExterior(),
            detalles: [],
            pagos: [],
            info_adicional: []
        };

        // Detalles
        document.querySelectorAll('#tbodyDetalles .row-detalle').forEach(tr => {
            const desc = tr.querySelector('.input-descripcion').value.trim();
            if (!desc) return;

            estado.detalles.push({
                codigo: tr.querySelector('.input-codigo').value,
                id_producto: tr.querySelector('.input-id-producto').value,
                descripcion: desc,
                adicional: tr.querySelector('.input-adicional').value,
                cantidad: tr.querySelector('.input-cantidad').value,
                precio_unitario: tr.querySelector('.input-precio').value,
                descuento: tr.querySelector('.input-desc').value,
                id_tarifa_iva: tr.querySelector('.input-iva').options[tr.querySelector('.input-iva').selectedIndex].dataset.id
            });
        });

        // Pagos
        document.querySelectorAll('#container-pagos .row-pago').forEach(div => {
            estado.pagos.push({
                id_forma_pago: div.querySelector('.input-pago-id').value,
                total: div.querySelector('.input-pago-total').value
            });
        });

        // Info adicional
        document.querySelectorAll('#container-info-adicional .row-info-extra').forEach(tr => {
            const nombre = tr.querySelector('.input-info-nombre').value;
            const valor = tr.querySelector('.input-info-valor').value;
            if (nombre && valor) {
                estado.info_adicional.push({ nombre, valor, tipo: tr.dataset.tipo || '' });
            }
        });

        return estado;
    }

    function lcAutoGuardar() {
        const idLiq = document.getElementById('liq-id').value;
        if (idLiq) return; // No auto-guardar si estamos editando una existente

        try {
            const estado = lcCapturarEstado();
            if (!estado.id_proveedor && estado.detalles.length === 0) {
                localStorage.removeItem(LC_STORAGE_KEY);
                return;
            }
            localStorage.setItem(LC_STORAGE_KEY, JSON.stringify(estado));
        } catch (e) {}
    }

    // Auto-guardado debounced (ver lcRegistrarAutoGuardado). lcLimpiarBorrador() lo cancela:
    // un guardado programado por la última tecla antes de "Guardar" disparaba después del
    // limpiado —mientras la liquidación recién creada aún no tenía liq-id— y volvía a dejar
    // en localStorage un documento ya hecho ("sin guardar" sin motivo).
    let lcDebouncedGuardar = null;

    function lcLimpiarBorrador() {
        try {
            localStorage.removeItem(LC_STORAGE_KEY);
        } catch (e) {}
        if (lcDebouncedGuardar) lcDebouncedGuardar.cancel();
    }

    function lcRestaurar(estado) {
        // Resetear y poblar
        document.getElementById('formLiquidacion').reset();
        document.getElementById('liq-id').value = '';
        document.getElementById('liq-id-proveedor').value = estado.id_proveedor || '';
        document.getElementById('search-proveedor').value = estado.search_proveedor || '';
        document.getElementById('liq-sustento').value = estado.id_sustento_tributario || '';
        document.getElementById('liq-fecha').value = estado.fecha_emision || '';
        document.getElementById('liq-punto').value = estado.id_punto_emision || '';

        // Detalles
        const tbody = document.getElementById('tbodyDetalles');
        tbody.innerHTML = '';
        if (estado.detalles && estado.detalles.length > 0) {
            LC_DET.pausarAjuste(true);
            try { estado.detalles.forEach(d => agregarFilaFn(d)); }
            finally { LC_DET.pausarAjuste(false); }
        } else {
            agregarFilaFn();
        }

        // Pagos
        const containerPagos = document.getElementById('container-pagos');
        containerPagos.innerHTML = '';
        if (estado.pagos && estado.pagos.length > 0) {
            estado.pagos.forEach((p, idx) => {
                agregarPagoFn();
                const rows = containerPagos.querySelectorAll('.row-pago');
                const row = rows[rows.length - 1];
                if (row) {
                    row.querySelector('.input-pago-id').value = p.id_forma_pago;
                    row.querySelector('.input-pago-total').value = p.total;
                }
            });
        } else {
            agregarPagoFn();
        }

        // Info adicional: se pinta con renderInfoAdicional() para que el borrador
        // restaurado reciba también la fila fija del RUC del proveedor.
        infoAdicional = (estado.info_adicional || []).map(ia => ({ nombre: ia.nombre, valor: ia.valor }));
        renderInfoAdicional();

        lcCargarPagoExterior(estado.pago_exterior || {});

        LC_calcTotales();
    }

    function lcRegistrarAutoGuardado() {
        const form = document.getElementById('formLiquidacion');
        if (!form) return;
        lcDebouncedGuardar = debounce(lcAutoGuardar, 800);
        form.addEventListener('input', lcDebouncedGuardar);
        form.addEventListener('change', lcDebouncedGuardar);
    }

    function debounce(func, wait) {
        let timeout;
        const debounced = function(...args) {
            clearTimeout(timeout);
            timeout = setTimeout(() => func.apply(this, args), wait);
        };
        debounced.cancel = () => clearTimeout(timeout);
        return debounced;
    }


    // --- Search Logic ---
    function initProviderSearch() {
        const input = document.getElementById('search-proveedor');
        const dropdown = document.getElementById('dropdown-proveedores');
        if (!input || !dropdown) return;

        input.addEventListener('input', () => {
            const q = input.value;
            if (q.length < 2) { dropdown.classList.add('d-none'); return; }

            fetch(`${API_URL}/getProveedoresAjax?q=${q}`)
                .then(r => r.json())
                .then(res => {
                    if (res.ok && res.data.length > 0) {
                        dropdown.innerHTML = res.data.map(p => {
                            const pJson = JSON.stringify(p).replace(/'/g, "&#39;").replace(/"/g, "&quot;");
                            return `
                                <button type="button" class="list-group-item list-group-item-action py-2" onclick='window.seleccionarProveedor(${pJson})'>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="fw-bold x-small">${p.nombre}</span>
                                        <span class="badge bg-light text-dark border x-small">${p.identificacion}</span>
                                    </div>
                                </button>
                            `;
                        }).join('');
                        dropdown.classList.remove('d-none');
                    } else dropdown.classList.add('d-none');
                });
        });

        document.addEventListener('click', e => {
            if (!input.contains(e.target) && !dropdown.contains(e.target)) dropdown.classList.add('d-none');
        });
    }

    function seleccionarProveedorFn(p) {
        if (!p) return;
        document.getElementById('liq-id-proveedor').value = p.id;
        document.getElementById('search-proveedor').value = p.nombre;
        document.getElementById('dropdown-proveedores').classList.add('d-none');

        // Proveedor con identificación del exterior (08): servicios de un no
        // residente → sugerir pago al exterior. El pasaporte (06) no se sugiere:
        // suele ser una persona que vende o presta el servicio en el país.
        if (String(p.tipo_id || '').padStart(2, '0') === '08'
            && document.getElementById('liq-pago-loc-ext').value !== '02') {
            document.getElementById('liq-pago-loc-ext').value = '02';
        }
        lcSincronizarPagoExterior();

        // Automatización del correo
        const container = document.getElementById('container-info-adicional');
        if (container) {
            // Eliminar fila de correo previa si existe
            const prev = container.querySelector('tr[data-tipo="email"]');
            if (prev) prev.remove();

            if (p.email) {
                agregarInfoAdicionalFn('correo del proveedor', p.email, 'email');
            }
        }

        // Poner el cursor en la descripción de la primera fila
        const firstDesc = document.querySelector('#tbodyDetalles .input-descripcion');
        if (firstDesc) {
            firstDesc.focus();
        }
    }

    // =====================================================================
    // PAGO AL EXTERIOR — bloque <pagoExterior> del ATS
    //
    // Con pago local (01) país/convenio/retención se reportan como "NA" y aquí
    // quedan deshabilitados; con pago al exterior (02) son obligatorios y
    // LiquidacionCompraRules los verifica en el servidor. Mismo criterio que Compras.
    // =====================================================================

    const LC_IDS_PAGO_EXT = ['liq-cod-pais-pago', 'liq-aplic-conv-dob-trib', 'liq-pag-ext-suj-ret', 'liq-cod-ret-air-ext'];

    /** Habilita los campos dependientes y marca la pestaña si falta algo. */
    function lcSincronizarPagoExterior() {
        const sel = document.getElementById('liq-pago-loc-ext');
        if (!sel) return;
        const esExterior = sel.value === '02';
        const campos = LC_IDS_PAGO_EXT.map(id => document.getElementById(id)).filter(Boolean);

        sel.disabled = LC_BLOQUEADO;
        campos.forEach(el => {
            if (!esExterior) el.value = '';
            el.disabled = LC_BLOQUEADO || !esExterior;
        });

        // Con convenio (SI) la ficha del ATS no pide «sujeto a retención»: sale "NA".
        const sujRet = document.getElementById('liq-pag-ext-suj-ret');
        const conConvenio = document.getElementById('liq-aplic-conv-dob-trib').value === 'SI';
        if (esExterior && conConvenio) {
            sujRet.value = '';
            sujRet.disabled = true;
        }

        // El concepto de Renta es opcional (solo si no hay retención).
        const incompleto = esExterior && campos.some(el =>
            el.id !== 'liq-cod-ret-air-ext' && !(el.id === 'liq-pag-ext-suj-ret' && conConvenio) && !el.value);
        document.getElementById('liq-badge-pago-exterior')?.classList.toggle('d-none', !incompleto);
    }

    /** Vuelca en el formulario el pago al exterior de una liquidación (o lo limpia). */
    function lcCargarPagoExterior(d) {
        document.getElementById('liq-pago-loc-ext').value        = d.pago_loc_ext === '02' ? '02' : '01';
        document.getElementById('liq-cod-pais-pago').value       = d.cod_pais_pago || '';
        document.getElementById('liq-aplic-conv-dob-trib').value = d.aplic_conv_dob_trib || '';
        document.getElementById('liq-pag-ext-suj-ret').value     = d.pag_ext_suj_ret_nor_leg || '';
        const concepto = document.getElementById('liq-cod-ret-air-ext');
        if (concepto) concepto.value = d.cod_ret_air_exterior || '';
        lcSincronizarPagoExterior();
    }

    /** Campos del pago al exterior para el payload de guardado. */
    function lcRecolectarPagoExterior() {
        const esExterior = document.getElementById('liq-pago-loc-ext').value === '02';
        return {
            pago_loc_ext:            esExterior ? '02' : '01',
            cod_pais_pago:           esExterior ? document.getElementById('liq-cod-pais-pago').value : '',
            aplic_conv_dob_trib:     esExterior ? document.getElementById('liq-aplic-conv-dob-trib').value : '',
            pag_ext_suj_ret_nor_leg: esExterior ? document.getElementById('liq-pag-ext-suj-ret').value : '',
            cod_ret_air_exterior:    esExterior ? (document.getElementById('liq-cod-ret-air-ext')?.value || '') : '',
        };
    }

    /**
     * Avisa antes de enviar si el pago al exterior está incompleto (el servidor lo
     * rechaza igual; esto ahorra el viaje y abre la subpestaña). false = corregir.
     */
    function lcValidarPagoExterior() {
        if (document.getElementById('liq-pago-loc-ext').value !== '02') return true;

        const faltantes = [
            ['liq-cod-pais-pago',       'el país donde se efectuó el pago'],
            ['liq-aplic-conv-dob-trib', 'si aplica convenio de doble tributación'],
            ['liq-pag-ext-suj-ret',     'si está sujeto a retención según la norma legal'],
        ].filter(([id]) => !(id === 'liq-pag-ext-suj-ret'
                && document.getElementById('liq-aplic-conv-dob-trib').value === 'SI')
            && !document.getElementById(id).value).map(([, texto]) => texto);

        if (!faltantes.length) return true;

        const msg = `La liquidación está marcada como pago al exterior. Falta indicar ${faltantes.join(', ')} (subpestaña «Pago al exterior»).`;
        if (typeof Swal !== 'undefined') Swal.fire('Pago al exterior', msg, 'warning');
        else alert(msg);

        const tab = document.getElementById('liq-tab-pago-exterior');
        if (tab && window.bootstrap) bootstrap.Tab.getOrCreateInstance(tab).show();
        return false;
    }

    function syncSecuencialFn(idPunto) {
        if (!idPunto) return;
        LC_calcTotales(); // otra serie puede ser de otro establecimiento, con otro modo de IVA
        fetch(`${API_URL}/getSecuencialAjax?id_punto_emision=${idPunto}`)
            .then(r => r.json())
            .then(res => {
                if (!res.ok) return;
                const inputSec = document.getElementById('liq-secuencial');
                inputSec.value = res.formateado;
                // Números que el SRI ya tiene recibidos/autorizados de liquidaciones que se
                // eliminaron: se saltaron. El superadmin puede restaurar la eliminada.
            });
    }

    // --- Auxiliary Renders ---
    function agregarPagoFn() {
        const id = Date.now();
        const defaultPago = document.getElementById('liq-pago-fav') ? document.getElementById('liq-pago-fav').value : '';
        const container = document.getElementById('container-pagos');
        const div = document.createElement('div');
        div.className = 'row g-2 mb-2 align-items-center row-pago';
        div.innerHTML = `
            <div class="col-8">
                <select class="form-select form-select-sm input-pago-id">
                    <option value="">-- Seleccione forma de pago --</option>
                    ${(window.FORMAS_PAGO_SRI || []).map(f => `<option value="${f.codigo}" ${f.codigo == defaultPago ? 'selected' : ''}>${f.nombre}</option>`).join('')}
                </select>
            </div>
            <div class="col-3">
                <input type="number" class="form-control form-control-sm text-end input-pago-total" value="0.00" step="0.01">
            </div>
            <div class="col-1"><i class="bi bi-trash text-danger" role="button" onclick="this.closest('.row-pago').remove()"></i></div>
        `;
        container.appendChild(div);
    }

    function renderPagos() {
        const container = document.getElementById('container-pagos');
        container.innerHTML = '';
        if (pagos.length === 0) {
            agregarPagoFn();
        } else {
            pagos.forEach((p, index) => {
                const isFirst = index === 0;
                const div = document.createElement('div');
                div.className = 'row g-2 mb-2 align-items-center row-pago';
                div.innerHTML = `
                    <div class="col-8">
                        <div class="d-flex align-items-center gap-1">
                            ${isFirst ? (window.STAR_PAGO_HTML || '') : ''}
                            <select class="form-select form-select-sm input-pago-id" ${isFirst ? 'id="liq-pago-fav"' : ''}>
                                <option value="">-- Seleccione forma de pago --</option>
                                ${(window.FORMAS_PAGO_SRI || []).map(f => `<option value="${f.codigo}" ${p.id_forma_pago == f.codigo ? 'selected' : ''}>${f.nombre}</option>`).join('')}
                            </select>
                        </div>
                    </div>
                    <div class="col-3">
                        <input type="number" class="form-control form-control-sm text-end input-pago-total" value="${parseFloat(p.total || 0).toFixed(2)}" step="0.01">
                    </div>
                    <div class="col-1"><i class="bi bi-trash text-danger" role="button" onclick="this.closest('.row-pago').remove()"></i></div>
                `;
                container.appendChild(div);
            });
        }
    }

    /**
     * Una fila de la información adicional. `tipo` separa las filas que controla el
     * sistema de las que escribe el usuario:
     *
     *   ''              libre: concepto y detalle editables, con botón de eliminar.
     *   'email'         correo del proveedor: el concepto es fijo y la fila no se
     *                   elimina, pero el detalle se puede corregir a mano.
     *   'ruc-proveedor' RUC del proveedor del sistema (Res. NAC-DGERCGC26-00000027):
     *                   ni se edita ni se elimina. El servidor lo repone con el valor
     *                   de la configuración global en cada guardado, así que cambiarlo
     *                   aquí no tendría ningún efecto sobre el comprobante.
     */
    function agregarInfoAdicionalFn(nombre = '', valor = '', tipo = '') {
        const container   = document.getElementById('container-info-adicional');
        const fija        = tipo !== '';
        const soloLectura = tipo === 'ruc-proveedor';

        const tr = document.createElement('tr');
        tr.className = 'row-info-extra border-bottom';
        if (fija) tr.dataset.tipo = tipo;

        const accion = soloLectura
            ? '<i class="bi bi-shield-check text-success" title="Campo obligatorio del SRI (Res. NAC-DGERCGC26-00000027): lo agrega el sistema y no se puede editar ni eliminar"></i>'
            : (fija
                ? '<i class="bi bi-lock-fill text-muted opacity-50" title="Campo obligatorio"></i>'
                : '<i class="bi bi-x-circle-fill text-danger" role="button" onclick="this.closest(\'tr\').remove()"></i>');

        // maxlength: liquidaciones_adicional.nombre es VARCHAR(100) (la más corta de todos los
        // documentos) y valor VARCHAR(300). Sin el tope visible el guardado fallaba entero.
        tr.innerHTML = `
            <td class="p-0">
                <input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-nombre"
                    placeholder="Concepto" maxlength="100" value="${lcAttr(nombre)}" ${fija ? 'readonly' : ''} style="font-size:0.8rem">
            </td>
            <td class="p-0">
                <input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-valor"
                    placeholder="Detalle" maxlength="300" value="${lcAttr(valor)}" ${soloLectura ? 'readonly' : ''} style="font-size:0.8rem">
            </td>
            <td class="p-1 text-center">
                ${accion}
            </td>
        `;

        if (fija) container.prepend(tr);
        else container.appendChild(tr);

        if (!nombre && !fija) tr.querySelector('.input-info-nombre').focus();
    }

    /** Tipo de fila (ver agregarInfoAdicionalFn) que le corresponde a un campo guardado. */
    function lcTipoInfoAdicional(nombre) {
        const n = String(nombre || '').trim().toLowerCase();
        if (n === LC_CAMPO_RUC_PROVEEDOR.toLowerCase()) return 'ruc-proveedor';
        if (n.includes('correo')) return 'email';
        return '';
    }

    function renderInfoAdicional() {
        const container = document.getElementById('container-info-adicional');
        container.innerHTML = '';

        let tieneRucProveedor = false;
        (infoAdicional || []).forEach(info => {
            const tipo = lcTipoInfoAdicional(info.nombre);
            if (tipo === 'ruc-proveedor') tieneRucProveedor = true;
            agregarInfoAdicionalFn(info.nombre, info.valor, tipo);
        });

        // Mientras la liquidación se pueda editar (nueva o en borrador), se muestra por
        // adelantado el campo que el servidor va a agregar al guardar, para que el
        // usuario lo vea como parte del documento. En una autorizada o anulada no se
        // inventa: si no lo tiene guardado es porque se emitió antes de la resolución, y
        // la pantalla no debe hacer creer lo contrario sobre un XML que ya viajó al SRI.
        const estado   = String(liquidacionActual?.estado || '').toLowerCase();
        const editable = estado !== 'autorizado' && estado !== 'anulado';
        if (!tieneRucProveedor && editable && LC_RUC_PROVEEDOR) {
            agregarInfoAdicionalFn(LC_CAMPO_RUC_PROVEEDOR, LC_RUC_PROVEEDOR, 'ruc-proveedor');
        }
    }

    // --- Save Logic ---
    function guardarFn() {
        const btn = document.getElementById('btnGuardarLiq');
        
        // Recolectar detalles del DOM
        const detallesDom = [];
        document.querySelectorAll('#tbodyDetalles .row-detalle').forEach(tr => {
            const ivaSelect = tr.querySelector('.input-iva');

            detallesDom.push({
                id_producto: tr.querySelector('.input-id-producto').value,
                codigo: tr.querySelector('.input-codigo').value.trim(),
                descripcion: tr.querySelector('.input-descripcion').value.trim(),
                adicional: tr.querySelector('.input-adicional').value,
                cantidad: tr.querySelector('.input-cantidad').value,
                precio_unitario: tr.querySelector('.input-precio').value,
                descuento: tr.querySelector('.input-desc').value,
                id_tarifa_iva: ivaSelect.options[ivaSelect.selectedIndex].dataset.id,
                total: tr.querySelector('.subtotal-line').textContent
            });
        });

        // Código y descripción son obligatorios en cada línea del XML: sin ellos el SRI
        // devuelve el comprobante por estructura, ya guardado y numerado, y sin decir qué
        // línea falla. Se avisa antes de guardar, diciendo exactamente qué ítem corregir.
        if (lcAvisarItemsIncompletos()) return;

        // Recolectar pagos
        const pagosDom = [];
        document.querySelectorAll('#container-pagos .row-pago').forEach(div => {
            pagosDom.push({
                id_forma_pago: div.querySelector('.input-pago-id').value,
                total: div.querySelector('.input-pago-total').value
            });
        });

        // Con placeholder, un monto sin forma de pago seleccionada no es válido.
        if (pagosDom.some(p => parseFloat(p.total || 0) > 0 && !p.id_forma_pago)) {
            if (typeof Swal !== 'undefined') Swal.fire('Atención', 'Seleccione la forma de pago SRI para cada monto ingresado.', 'warning');
            else alert('Seleccione la forma de pago SRI para cada monto ingresado.');
            return;
        }

        if (!lcValidarPagoExterior()) return;

        // Recolectar info adicional
        const infoDom = [];
        document.querySelectorAll('#container-info-adicional .row-info-extra').forEach(div => {
            const nombre = div.querySelector('.input-info-nombre').value;
            const valor = div.querySelector('.input-info-valor').value;
            if (nombre && valor) infoDom.push({ nombre, valor });
        });

        const puntoSelect = document.getElementById('liq-punto');
        const puntoOpt = puntoSelect.options[puntoSelect.selectedIndex];

        // Los totales viajan para que el servidor pueda comparar, pero NO son los que
        // se guardan: LiquidacionCompraService los recalcula con la configuración de
        // facturación de la empresa. "liq-lbl-subtotal" ya es el subtotal neto.
        const data = {
            id: document.getElementById('liq-id').value,
            id_proveedor: document.getElementById('liq-id-proveedor').value,
            id_sustento_tributario: document.getElementById('liq-sustento').value,
            fecha_emision: document.getElementById('liq-fecha').value,
            id_punto_emision: puntoSelect.value,
            id_establecimiento: puntoOpt.dataset.idEst,
            establecimiento: puntoOpt.dataset.est,
            punto_emision: puntoOpt.dataset.punto,
            secuencial: document.getElementById('liq-secuencial').value,
            total_sin_impuestos: document.getElementById('liq-lbl-subtotal').innerText,
            total_descuento: document.getElementById('liq-lbl-descuento').innerText,
            importe_total: document.getElementById('liq-lbl-total').innerText,
            ...lcRecolectarPagoExterior(),
            detalles: detallesDom,
            pagos: pagosDom,
            info_adicional: infoDom
        };

        if (!data.id_proveedor) { 
            if (typeof Swal !== 'undefined') Swal.fire('Atención', 'Debe seleccionar un proveedor', 'warning');
            else alert("Debe seleccionar un proveedor"); 
            return; 
        }
        if (detallesDom.length === 0) { 
            if (typeof Swal !== 'undefined') Swal.fire('Atención', 'Debe agregar al menos un ítem', 'warning');
            else alert("Debe agregar al menos un ítem"); 
            return; 
        }

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Guardando...';

        fetch(`${API_URL}/guardarAjax`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'data=' + encodeURIComponent(JSON.stringify(data))
        })
        .then(r => r.json())
        .then(res => {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-save me-1"></i> Guardar';
            if (res.ok) {
                // Capturar antes de recargar/limpiar (el reload cambia liq-id).
                const idPrevio   = parseInt(document.getElementById('liq-id')?.value || '0');
                const idGuardado = parseInt(res.id) || idPrevio;
                lcLimpiarBorrador();
                // Fijar el id ya, sin esperar el fetch de abrirModalLiquidacionVer:
                // mientras liq-id esté vacío el auto-guardado la trata como nueva.
                if (idGuardado > 0) document.getElementById('liq-id').value = idGuardado;

                // NO se cierra el modal: el usuario lo cierra a mano. Así puede
                // corregir la fecha y reenviar al SRI sin reabrir.
                fetchSearchFn();
                if (idGuardado > 0 && typeof window.abrirModalLiquidacionVer === 'function') {
                    window.abrirModalLiquidacionVer({ dataset: { row: JSON.stringify({ id: idGuardado }) } });
                }
                if (typeof Swal !== 'undefined') {
                    Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: res.mensaje || 'Guardado', showConfirmButton: false, timer: 2500, timerProgressBar: true });
                }
            } else {
                if (typeof Swal !== 'undefined') Swal.fire('Error', res.mensaje || "Error al guardar", 'error');
                else alert(res.mensaje || "Error al guardar");
            }
        })
        .catch(err => {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-save me-1"></i> Guardar';
            console.error(err);
        });
    }

    /**
     * Ítems de la pantalla a los que les falta el código o la descripción, dos campos
     * que el SRI exige en cada `<detalle>` del comprobante.
     *
     * @returns {{sinCodigo:number[], sinDescripcion:number[], primerInput:HTMLElement|null}}
     */
    function lcItemsIncompletos() {
        const sinCodigo = [], sinDescripcion = [];
        let primerInput = null;

        document.querySelectorAll('#tbodyDetalles .row-detalle').forEach((tr, i) => {
            const inputCodigo = tr.querySelector('.input-codigo');
            const inputDesc   = tr.querySelector('.input-descripcion');

            if (!inputCodigo.value.trim()) {
                sinCodigo.push(i + 1);
                if (!primerInput) primerInput = inputCodigo;
            }
            if (!inputDesc.value.trim()) {
                sinDescripcion.push(i + 1);
                if (!primerInput) primerInput = inputDesc;
            }
        });

        return { sinCodigo, sinDescripcion, primerInput };
    }

    /**
     * Avisa de los ítems incompletos y deja el cursor en el primer campo que falta.
     * @returns {boolean} true si había algo que corregir (el llamador debe detenerse).
     */
    function lcAvisarItemsIncompletos() {
        const { sinCodigo, sinDescripcion, primerInput } = lcItemsIncompletos();
        if (!sinCodigo.length && !sinDescripcion.length) return false;

        const lista = (nums, campo) =>
            `Sin <strong>${campo}</strong>: ${nums.length > 1 ? 'ítems' : 'ítem'} ${nums.join(', ')}.`;

        const detalle = [];
        if (sinCodigo.length)      detalle.push(lista(sinCodigo, 'código'));
        if (sinDescripcion.length) detalle.push(lista(sinDescripcion, 'descripción'));

        const html = '<p class="mb-2">El SRI exige código y descripción en cada ítem. Si falta alguno, '
            + 'rechazará la liquidación al enviarla a autorizar.</p>'
            + `<p class="mb-0 small text-start">${detalle.join('<br>')}</p>`;

        if (typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'warning',
                title: 'Ítems incompletos',
                html,
                confirmButtonText: 'Corregir',
                confirmButtonColor: '#0d6efd',
                target: document.getElementById('modalLiquidacion'),
            }).then(() => { if (primerInput) primerInput.focus(); });
        } else {
            alert(html.replace(/<[^>]+>/g, ' '));
            if (primerInput) primerInput.focus();
        }
        return true;
    }

    // ── SRI ────────────────────────────────────────────────────────────────

    // ── Acciones de documento: PDF / XML / Correo / WhatsApp ─────────────────

    function liqIdGuardado() {
        const id = parseInt(document.getElementById('liq-id')?.value || '0');
        if (!id) {
            Swal.fire({ icon: 'warning', title: 'Aviso', text: 'Primero guarda la liquidación.' });
            return 0;
        }
        return id;
    }

    window.LC_exportarPdf = function() {
        const id = liqIdGuardado();
        if (!id) return;
        CMG_pdfDocumento(`${API_URL}/exportarPdfDoc?id=${id}`);
    };

    window.LC_exportarXml = function() {
        const id = liqIdGuardado();
        if (!id) return;
        CMG_descargar(`${API_URL}/descargarXmlOriginalAjax?id=${id}`);
    };

    window.LC_exportarExcel = function() {
        const id = liqIdGuardado();
        if (!id) return;
        CMG_descargar(`${API_URL}/exportarExcelDoc?id=${id}`);
    };

    window.LC_enviarCorreo = async function() {
        const id = liqIdGuardado();
        if (!id) return;

        const { value: correos } = await Swal.fire({
            title: 'Enviar por correo',
            input: 'text',
            inputLabel: 'Correo(s) del destinatario (separa con coma)',
            inputValue: window.LC_PROVEEDOR_EMAIL || '',
            inputPlaceholder: 'correo@ejemplo.com',
            showCancelButton: true,
            confirmButtonText: '<i class="bi bi-envelope me-1"></i> Enviar',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#0dcaf0',
            inputValidator: (v) => (!v || !v.trim()) ? 'Ingresa al menos un correo' : undefined,
            // El popup se abre con el modal de la liquidación abierto detrás: tiene que colgar
            // DENTRO del modal. Colgado de <body> el focus trap de Bootstrap le devuelve el
            // foco al modal y el campo del correo no deja escribir.
            target: document.getElementById('modalLiquidacion'),
        });
        if (!correos) return;

        Swal.fire({ title: 'Enviando correo...', html: '<div class="spinner-border text-info" role="status"></div>', allowOutsideClick: false, showConfirmButton: false });
        try {
            const fd = new FormData();
            fd.append('id', id);
            fd.append('correos', correos.trim());
            const resp = await fetch(`${API_URL}/reenviarCorreoAjax`, { method: 'POST', body: fd });
            const json = await resp.json();
            if (json.ok) {
                Swal.fire({ icon: 'success', title: 'Enviado', text: json.mensaje || 'Correo enviado.', confirmButtonColor: '#0dcaf0' });
            } else {
                Swal.fire({ icon: 'error', title: 'No enviado', text: json.mensaje || 'No se pudo enviar el correo.', confirmButtonColor: '#dc3545' });
            }
        } catch (err) {
            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo conectar con el servidor.' });
        }
    };

    window.LC_enviarWhatsapp = function() {
        const id = liqIdGuardado();
        if (!id) return;

        const tel = (window.LC_PROVEEDOR_TELEFONO || '').replace(/[^0-9]/g, '');
        // Normalizar a formato internacional Ecuador (09xxxxxxxx -> 5939xxxxxxxx)
        let destino = tel;
        if (destino.startsWith('0')) destino = '593' + destino.substring(1);

        const nro    = window.LC_NRO_DOC || '';
        const mensaje = `Estimado/a ${window.LC_PROVEEDOR_NOMBRE || ''}, le compartimos su Liquidación de Compra N° ${nro}.`.trim();

        const url = destino
            ? `https://wa.me/${destino}?text=${encodeURIComponent(mensaje)}`
            : `https://wa.me/?text=${encodeURIComponent(mensaje)}`;
        window.open(url, '_blank');
    };

    window.enviarSri = async function() {
        const id = parseInt(document.getElementById('liq-id')?.value || '0');
        if (!id) {
            Swal.fire({ icon: 'warning', title: 'Aviso', text: 'Primero guarda la liquidación antes de enviarla al SRI.' });
            return;
        }

        // Aviso antes de firmar y enviar: el SRI devolvería el comprobante por estructura
        // si algún ítem no tiene código o descripción. El servidor lo vuelve a comprobar
        // sobre lo realmente guardado (SriEnvioService), por si la pantalla tiene cambios
        // sin guardar.
        if (lcAvisarItemsIncompletos()) return;

        // Números anteriores de la serie sin autorizar: se avisa antes de enviar (app.js).
        if (!(await CMG_confirmarSecuencialesAnteriores('modulos/liquidacion-compra', id))) return;

        const confirmar = await Swal.fire({
            icon: 'question',
            title: 'Enviar al SRI',
            html: 'Se firmará la liquidación con el certificado de la empresa y se enviará al SRI para su autorización.<br><small class="text-muted">Este proceso puede tardar unos segundos.</small>',
            showCancelButton: true,
            confirmButtonText: '<i class="bi bi-cloud-arrow-up me-1"></i> Enviar',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#0d6efd',
        });
        if (!confirmar.isConfirmed) return;

        CMG_sriEsperando(); // cuenta regresiva del tiempo máximo + "Seguir en segundo plano" (app.js)

        try {
            const fd = new FormData();
            fd.append('id', id);
            const resp = await fetch(`${window.B_URL}/${window.R_MODULO}/enviar-sri-ajax`, { method: 'POST', body: fd });
            const json = await resp.json();

            if (json.ok) {
                liqActualizarPestanhaSri({
                    estado_sri:           json.estado,
                    numero_autorizacion:  json.numero_autorizacion || '',
                    fecha_autorizacion:   json.fecha_autorizacion  || '',
                    mensajes_sri:         json.errores?.length ? JSON.stringify(json.errores) : null,
                });
                liqCargarHistorialSri(id);
                // Autorizada por el SRI → bloquear edición de inmediato.
                if (String(json.estado).toLowerCase() === 'autorizado') {
                    if (liquidacionActual) liquidacionActual.estado = 'autorizado';
                    liqAplicarBloqueoEdicion({ estado: 'autorizado' });
                    liqActualizarBadgeEstado('autorizado');
                    // Ya autorizada: habilitar Emitir Retención si la pestaña ya se pintó.
                    if (document.getElementById('tab-liq-retenciones')?.classList.contains('active')) {
                        window.LC_cargarRetencionesCompra();
                    }
                }
                Swal.fire({
                    icon: 'success',
                    title: 'Autorizado',
                    text: 'Comprobante autorizado por el SRI.',
                    confirmButtonColor: '#0d6efd',
                });
            } else {
                let errHtml = `<p class="text-danger">${json.mensaje || 'Error al enviar.'}</p>`;
                if (json.errores?.length) {
                    errHtml += '<ul class="text-start small mt-2">';
                    json.errores.forEach(e => {
                        errHtml += `<li><strong>[${e.tipo || 'ERROR'}]</strong> ${e.mensaje || ''}`;
                        if (e.info) errHtml += `<br><small class="text-muted">${e.info}</small>`;
                        errHtml += '</li>';
                    });
                    errHtml += '</ul>';
                }
                if (json.estado) liqActualizarPestanhaSri({ estado_sri: json.estado, mensajes_sri: json.errores?.length ? JSON.stringify(json.errores) : null });
                liqCargarHistorialSri(id);
                Swal.fire({ icon: 'error', title: 'No autorizado', html: errHtml, confirmButtonColor: '#dc3545' });
            }
        } catch (err) {
            liqCargarHistorialSri(id);
            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo conectar con el servidor.' });
        }
    };

    function liqActualizarPestanhaSri(data = {}) {
        const badge = document.getElementById('liq-sri-badge-estado');
        if (badge) {
            const estado = (data.estado_sri || data.estado || 'pendiente').toLowerCase();
            const map = {
                'autorizado':       ['bg-success bg-opacity-10 text-success border-success',         'Autorizado'],
                'no_autorizado':    ['bg-danger bg-opacity-10 text-danger border-danger',             'No autorizado'],
                'devuelta':         ['bg-danger bg-opacity-10 text-danger border-danger',             'Devuelta'],
                'en_procesamiento': ['bg-warning bg-opacity-10 text-warning border-warning',          'En procesamiento'],
                'recibida':         ['bg-info bg-opacity-10 text-info border-info',                   'Recibida'],
                'enviando':         ['bg-primary bg-opacity-10 text-primary border-primary',          'Enviando…'],
                'error':            ['bg-danger bg-opacity-10 text-danger border-danger',             'Error'],
                'pendiente':        ['bg-secondary bg-opacity-10 text-secondary border-secondary',    'Sin enviar'],
            };
            const [cls, lbl] = map[estado] ?? map['pendiente'];
            badge.className = `badge ${cls} border border-opacity-25 px-2`;
            badge.textContent = lbl;
        }
        const elAut = document.getElementById('liq-sri-numero-autorizacion');
        if (elAut && data.numero_autorizacion != null) elAut.value = data.numero_autorizacion;

        const elFecha = document.getElementById('liq-sri-fecha-autorizacion');
        if (elFecha && data.fecha_autorizacion) {
            try {
                const d = new Date(data.fecha_autorizacion);
                elFecha.value = isNaN(d) ? data.fecha_autorizacion :
                    d.toLocaleDateString('es-EC', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
            } catch { elFecha.value = data.fecha_autorizacion; }
        }

    }

    async function liqCargarHistorialSri(id) {
        const tbody = document.getElementById('liq-sri-tbody-historial');
        if (!tbody || !id) return;
        tbody.innerHTML = '<tr><td colspan="4" class="text-center py-2 text-muted small"><span class="spinner-border spinner-border-sm me-1"></span>Cargando...</td></tr>';
        try {
            const resp = await fetch(`${window.B_URL}/${window.R_MODULO}/getHistorialSriAjax?id=${id}&tipo=liquidacion_compra`);
            const json = await resp.json();
            if (!json.ok || !json.data.length) {
                tbody.innerHTML = '<tr><td colspan="4" class="text-center py-3 text-muted small">Sin historial de envíos.</td></tr>';
                return;
            }
            const accionMap = {
                'enviando':         ['bg-primary', 'bi-cloud-arrow-up',       'Enviando'],
                'recibida':         ['bg-info',    'bi-check-circle',          'Recibida'],
                'devuelta':         ['bg-danger',  'bi-x-circle',              'Devuelta'],
                'autorizado':       ['bg-success', 'bi-patch-check-fill',      'Autorizado'],
                'no_autorizado':    ['bg-danger',  'bi-patch-minus',           'No autorizado'],
                'en_procesamiento': ['bg-warning', 'bi-hourglass-split',       'En proceso'],
                'error':            ['bg-danger',  'bi-exclamation-triangle',  'Error'],
            };
            tbody.innerHTML = json.data.map(row => {
                const [bgCls, icon, lbl] = accionMap[row.accion] ?? ['bg-secondary', 'bi-question', row.accion];
                const esPruebas = row.tipo_ambiente === '1';
                const ambienteLbl = esPruebas
                    ? '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25" style="font-size:0.65rem;">PRUEBAS</span>'
                    : '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25" style="font-size:0.65rem;">PRODUCCIÓN</span>';
                let detalle = row.mensaje || '';
                if (row.detalle_json) {
                    try {
                        const errs = JSON.parse(row.detalle_json);
                        if (Array.isArray(errs) && errs.length) {
                            detalle += '<ul class="mb-0 ps-3 mt-1" style="font-size:0.7rem;">';
                            errs.forEach(e => { detalle += `<li><strong>[${e.tipo||e.id||''}]</strong> ${e.mensaje||''} ${e.info ? '<br><em class="text-muted">'+e.info+'</em>' : ''}</li>`; });
                            detalle += '</ul>';
                        }
                    } catch (e) {}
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
        } catch (e) {
            tbody.innerHTML = '<tr><td colspan="4" class="text-center py-2 text-danger small">Error al cargar historial.</td></tr>';
        }
    }

    window.duplicar = () => alert('Funcionalidad de duplicar en desarrollo.');

    // --- Gestión de Pagos (Egresos) ---
    // opts.sinMonto: tras registrar un pago el monto queda VACÍO (no se precarga el saldo
    // restante), para que un segundo clic o un Enter en el formulario no pague todo el
    // saldo con la misma forma de pago sin que el usuario lo escriba a propósito.
    window.LC_cargarPagosTab = async function(opts = {}) {
        const idLiq = document.getElementById('liq-id').value;
        const totalLiq = parseFloat(document.getElementById('liq-lbl-total').textContent) || 0;
        
        const alertaNueva = document.getElementById('pagoAlertaNueva');
        const alertaPagada = document.getElementById('pagoAlertaPagada');
        const cardRegistro = document.getElementById('pagoCardRegistro');
        const tbody = document.getElementById('pagoTbodyHistorial');
        
        if (!alertaNueva || !alertaPagada || !cardRegistro || !tbody) return;

        // Resetear estados visuales
        alertaNueva.classList.remove('d-none');
        alertaPagada.classList.add('d-none');
        cardRegistro.classList.add('d-none');
        tbody.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-muted"><i class="spinner-border spinner-border-sm me-2"></i>Cargando historial...</td></tr>';

        // Mostrar total dinámico de la UI
        document.getElementById('pagoTotalCompra').textContent = totalLiq.toFixed(2);

        if (!idLiq) {
            document.getElementById('pagoTotalAbonado').textContent = '0.00';
            document.getElementById('pagoTotalRetencion').textContent = '0.00';
            document.getElementById('pagoSaldoPendiente').textContent = totalLiq.toFixed(2);
            tbody.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-muted">Guarda la liquidación para poder registrar pagos internos.</td></tr>';
            return;
        }

        alertaNueva.classList.add('d-none');

        try {
            // 1. Cargar catálogos si no están
            if (!_egresoDepsCargados) {
                const respDeps = await fetch(`${API_URL}/getEgresoDependenciesAjax`);
                const resDeps = await respDeps.json();
                if (resDeps.ok) {
                    _egresoDeps = resDeps.data;
                    _egresoDepsCargados = true;
                    
                    const comboPto = document.getElementById('pagoPuntoEmision');
                    if (comboPto) {
                        comboPto.innerHTML = '<option value="">— Seleccione Punto —</option>' + 
                            (_egresoDeps.puntos || []).map(p => `<option value="${p.id_punto}">${p.estab}-${p.punto}</option>`).join('');
                        if (_egresoDeps.puntos.length > 0) comboPto.selectedIndex = 1;
                    }
                    const comboConc = document.getElementById('pagoConcepto');
                    if (comboConc) {
                        comboConc.innerHTML = '<option value="">— Seleccione Concepto —</option>' + 
                            (_egresoDeps.conceptos || []).map(c => `<option value="${c.id}">${c.nombre}</option>`).join('');
                        const cCompra = (_egresoDeps.conceptos || []).find(c => c.comportamiento === 'COMPRA');
                        if (cCompra) comboConc.value = cCompra.id;
                    }
                    const comboFP = document.getElementById('pagoFormaPago');
                    if (comboFP) {
                        comboFP.innerHTML = '<option value="">— Seleccione Forma —</option>' + 
                            (_egresoDeps.formas_pago || []).map(fp => `<option value="${fp.id}">${fp.nombre}</option>`).join('');
                    }
                    const comboBanco = document.getElementById('pagoBancoId');
                    if (comboBanco) {
                        comboBanco.innerHTML = '<option value="">— Opcional —</option>' + 
                            (_egresoDeps.bancos || []).map(b => `<option value="${b.id}">${b.nombre_banco}</option>`).join('');
                    }
                }
            }

            // 2. Cargar datos actualizados (egresos vinculados y retenciones guardadas)
            const resp = await fetch(`${API_URL}/getLiquidacionAjax?id=${idLiq}`);
            const res = await resp.json();
            if (!res.ok) throw new Error(res.mensaje);

            const cab = res.cabecera;
            // Tomamos el total del documento directamente de la UI para reflejar cambios no guardados
            const totalLiq = parseFloat(document.getElementById('liq-lbl-total').textContent) || 0;
            
            let totalAbonado = 0;
            tbody.innerHTML = '';

            if (res.egresos_vinculados && res.egresos_vinculados.length > 0) {
                res.egresos_vinculados.forEach(eg => {
                    const esAnulado = (eg.estado || '').toLowerCase() === 'anulado';
                    const montoVal = parseFloat(eg.monto_pagado || 0);
                    if (!esAnulado) totalAbonado += montoVal;

                    const tr = document.createElement('tr');
                    if (esAnulado) tr.classList.add('table-danger', 'text-decoration-line-through', 'opacity-50');
                    const fEmis = eg.fecha_emision ? eg.fecha_emision.slice(0,10).split('-').reverse().join('/') : '—';
                    
                    tr.innerHTML = `
                        <td class="ps-3">${fEmis}</td>
                        <td><code class="text-secondary fw-bold">${eg.numero_egreso || ''}</code></td>
                        <td>
                            <div class="fw-medium">${eg.concepto_nombre || ''}</div>
                            <small class="text-muted" style="font-size: 0.65rem;">${eg.formas_pago || '—'}</small>
                        </td>
                        <td class="text-end fw-bold pe-3">$ ${montoVal.toFixed(2)}</td>
                    `;
                    tbody.appendChild(tr);
                });
            } else {
                tbody.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-muted">No hay egresos registrados aún.</td></tr>';
            }

            // Retenciones (vienen calculadas del servidor para lo guardado)
            const totalRetenido = parseFloat(res.total_retenido || 0);

            // Pagada en el sistema anterior (liquidación migrada hasta 2020, que allá no registraba
            // pagos): saldo 0 sin egreso, igual que en Cuentas por pagar y en el listado.
            const pagadaAnterior = cab.pagada_sistema_anterior === true || cab.pagada_sistema_anterior === 't';
            const restante = Math.max(0, totalLiq - totalAbonado - totalRetenido);
            const saldo = pagadaAnterior ? 0 : restante;
            const txtPagada = alertaPagada.querySelector('p');
            if (txtPagada) {
                txtPagada.textContent = (pagadaAnterior && Math.round(restante * 100) > 0)
                    ? 'Pagada en el sistema anterior: al migrarla no tenía pagos registrados (antes de 2021 ese sistema no los guardaba).'
                    : 'El saldo pendiente de esta liquidación es de $0.00.';
            }
            document.getElementById('pagoTotalCompra').textContent = totalLiq.toFixed(2);
            document.getElementById('pagoTotalRetencion').textContent = totalRetenido.toFixed(2);
            document.getElementById('pagoTotalAbonado').textContent = totalAbonado.toFixed(2);
            document.getElementById('pagoSaldoPendiente').textContent = saldo.toFixed(2);

            if (Math.round(saldo * 100) <= 0) {
                alertaPagada.classList.remove('d-none');
                cardRegistro.classList.add('d-none');
            } else {
                alertaPagada.classList.add('d-none');
                cardRegistro.classList.remove('d-none');
                document.getElementById('pagoMontoPagar').value = opts.sinMonto ? '' : saldo.toFixed(2);
                // Mismo texto que el modal de Egresos ("Pago liquidación de compra 45;
                // Pagado con … $…"), y se actualiza solo al cambiar monto o forma.
                const numLiq = `${cab.establecimiento}-${cab.punto_emision}-${cab.secuencial}`;
                const obsAuto = _lcObsAuto();
                if (obsAuto) obsAuto.reset(numLiq);
                else document.getElementById('pagoObservaciones').value = `Pago liquidación de compra ${numLiq}`;
            }
        } catch (e) {
            tbody.innerHTML = `<tr><td colspan="4" class="text-center py-4 text-danger">Error: ${e.message}</td></tr>`;
        }
    };

    window.LC_toggleEgresoBancoForm = function(formaPagoId) {
        const divBanco = document.getElementById('pagoDivDetalleBanco');
        if (!divBanco) return;
        const fp = (_egresoDeps?.formas_pago || []).find(x => x.id == formaPagoId);
        if (fp && fp.tipo === 'BANCO') divBanco.classList.remove('d-none');
        else divBanco.classList.add('d-none');
    };

    // Muestra la fecha de cobro solo cuando la operación bancaria es CHEQUE (posfechados).
    window.LC_toggleChequeFecha = function(val) {
        const wrap = document.getElementById('pagoWrapFechaCobro');
        if (!wrap) return;
        const esCheque = (val === 'CHEQUE');
        wrap.classList.toggle('d-none', !esCheque);
        if (!esCheque) document.getElementById('pagoFechaCobro').value = '';
    };

    // Bandera "en curso" (CLAUDE.md §8).
    let _lcPagando = false;

    // Observaciones automáticas del pago (CMG_obsAutoDocumento, app.js), creadas al primer uso.
    let _lcObsAutoInst = null;
    function _lcObsAuto() {
        if (!_lcObsAutoInst && typeof window.CMG_obsAutoDocumento === 'function') {
            _lcObsAutoInst = window.CMG_obsAutoDocumento({
                tipo: 'pago', documento: 'liquidación de compra',
                obs: 'pagoObservaciones', monto: 'pagoMontoPagar', forma: 'pagoFormaPago',
                operacion: 'pagoTipoOp', referencia: 'pagoNumOp', banco: 'pagoDivDetalleBanco',
            });
        }
        return _lcObsAutoInst;
    }

    window.LC_registrarPagoEgre = async function(e) {
        if (e) e.preventDefault();
        _lcObsAuto()?.actualizar();
        const idLiq = document.getElementById('liq-id').value;
        if (!idLiq) return;

        const btn = document.getElementById('pagoBtnRegistrar');
        const payload = {
            id_compra: parseInt(idLiq),
            monto_pagar: parseFloat(document.getElementById('pagoMontoPagar').value),
            id_punto_emision: document.getElementById('pagoPuntoEmision').value,
            fecha_emision: document.getElementById('pagoFechaEmision').value,
            id_egreso_concepto: document.getElementById('pagoConcepto').value,
            id_forma_pago: document.getElementById('pagoFormaPago').value,
            tipo_operacion_bancaria: document.getElementById('pagoTipoOp').value,
            numero_operacion: document.getElementById('pagoNumOp').value,
            banco_id: document.getElementById('pagoBancoId').value,
            observaciones: document.getElementById('pagoObservaciones').value
        };

        // Cheque: fecha en que se podrá cobrar (insumo para el control de posfechados)
        const divBancoLC = document.getElementById('pagoDivDetalleBanco');
        if (divBancoLC && !divBancoLC.classList.contains('d-none') && payload.tipo_operacion_bancaria === 'CHEQUE') {
            const fc = document.getElementById('pagoFechaCobro').value;
            if (!fc) { return Swal.fire('Cheque', 'Indique la fecha de cobro del cheque.', 'warning'); }
            payload.fecha_cobro = fc;
        }

        if (!payload.monto_pagar || payload.monto_pagar <= 0) {
            return Swal.fire('Atención', 'El monto a pagar debe ser mayor a cero.', 'warning');
        }
        if (_lcPagando) return;

        _lcPagando   = true;
        btn.disabled = true;
        try {
            // Confirmación explícita: muestra monto y forma de pago, para que ningún pago
            // (en especial el del saldo restante) se registre por un clic o Enter de más.
            const selFP = document.getElementById('pagoFormaPago');
            const nombreForma = selFP && selFP.selectedIndex >= 0 ? (selFP.options[selFP.selectedIndex].text || '').trim() : '';
            const saldoActual = parseFloat(document.getElementById('pagoSaldoPendiente').textContent) || 0;
            const esTodoSaldo = saldoActual > 0 && Math.abs(payload.monto_pagar - saldoActual) < 0.005;
            const conf = await Swal.fire({
                icon: 'question',
                title: 'Registrar pago',
                html: `¿Registrar un pago de <strong>$${payload.monto_pagar.toFixed(2)}</strong>`
                    + (nombreForma ? ` con <strong>${nombreForma.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')}</strong>` : '')
                    + `?<br><small class="text-muted">Saldo pendiente: $${saldoActual.toFixed(2)}`
                    + (esTodoSaldo ? ' — este pago deja la liquidación totalmente pagada.' : '') + '</small>',
                showCancelButton: true,
                confirmButtonText: '<i class="bi bi-check-circle me-1"></i> Registrar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#198754',
                focusCancel: true,
                target: document.getElementById('modalLiquidacion') || 'body',
            });
            if (!conf.isConfirmed) return;

            const resp = await fetch(`${API_URL}/registrarEgresoAjax`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const res = await resp.json();
            if (res.ok) {
                Swal.fire('Éxito', res.msg, 'success');
                // El botón no se reactiva hasta que el panel ya muestra el pago nuevo
                // y el monto quedó vacío (§8, «un guardado = un registro»).
                await window.LC_cargarPagosTab({ sinMonto: true });
                fetchSearchFn(1);
            } else throw new Error(res.error);
        } catch (err) {
            Swal.fire('Error', err.message, 'error');
        } finally { _lcPagando = false; btn.disabled = false; }
    };

    // --- Gestión de Retenciones ---
    window.LC_cargarRetencionesCompra = async function() {
        const idLiq = document.getElementById('liq-id').value;
        const tbody = document.getElementById('lc-tbody-retenciones');
        const btn = document.getElementById('btnNuevaRetencionLiq');
        const info = document.getElementById('lc-retenciones-info');

        // btn no existe si el usuario no puede crear retenciones (permisos del módulo
        // Retenciones en compras); el listado igual se muestra.
        if (!tbody) return;

        // Sin acceso al módulo de Retenciones la vista no incluye su modal ni su JS.
        if (typeof window.RET_abrirModal !== 'function') {
            if (btn) btn.disabled = true;
            tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted">No tiene acceso al módulo de Retenciones en compras.</td></tr>';
            return;
        }

        tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted"><i class="spinner-border spinner-border-sm me-2"></i>Cargando retenciones...</td></tr>';

        if (!idLiq) {
            if (btn) btn.disabled = true;
            if (info) info.innerHTML = '';
            tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted">Guarda la liquidación para emitir retenciones.</td></tr>';
            return;
        }

        // La retención solo se emite sobre una liquidación ya AUTORIZADA por el SRI
        // (misma regla en el servidor: RetencionCompraRules). En borrador o no
        // autorizada el botón queda inhabilitado y se explica el motivo; las ya
        // emitidas se listan igual.
        const autorizada = liqEstaAutorizada();
        if (btn) {
            btn.disabled = !autorizada;
            btn.title = autorizada ? '' : 'La liquidación debe estar autorizada por el SRI para emitir la retención.';
        }
        if (info) {
            info.innerHTML = autorizada
                ? ''
                : '<span class="small text-warning"><i class="bi bi-lock me-1"></i>La retención se emite cuando la liquidación esté autorizada por el SRI.</span>';
        }
        try {
            const resp = await fetch(`${B_BASE}/modulos/retenciones_compras/getPorCompraAjax?id_liquidacion=${idLiq}`);
            const res = await resp.json();
            tbody.innerHTML = '';

            if (res.ok && res.rows && res.rows.length > 0) {
                res.rows.forEach(r => {
                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td class="ps-3"><code>${r.establecimiento}-${r.punto_emision}-${r.secuencial}</code></td>
                        <td>${r.fecha_emision}</td>
                        <td class="text-end fw-bold">$ ${parseFloat(r.total_retenido).toFixed(2)}</td>
                        <td class="text-center"><span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25">${r.estado}</span></td>
                        <td class="text-center"><button class="btn btn-sm btn-link p-0" onclick="window.RET_abrirModalDesdeLista(${r.id})"><i class="bi bi-eye"></i></button></td>
                    `;
                    tbody.appendChild(tr);
                });
            } else {
                tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted">No hay retenciones emitidas.</td></tr>';
            }
        } catch (e) {
            tbody.innerHTML = `<tr><td colspan="5" class="text-center py-4 text-danger">Error: ${e.message}</td></tr>`;
        }
    };

    /** La liquidación abierta ya está autorizada por el SRI (única que admite retención). */
    function liqEstaAutorizada() {
        return String(liquidacionActual?.estado || '').toLowerCase() === 'autorizado';
    }

    window.LC_nuevaRetencionDesdeLiq = function() {
        const idLiq = document.getElementById('liq-id').value;
        if (!idLiq) return;
        if (!liqEstaAutorizada()) {
            Swal.fire({
                icon: 'warning',
                title: 'Liquidación sin autorizar',
                text: 'La retención solo se puede emitir sobre una liquidación de compra ya autorizada por el SRI. Envíela desde la pestaña SRI y espere la autorización.',
                confirmButtonColor: '#0d6efd',
            });
            return;
        }
        if (typeof window.RET_nuevaRetencionDesdeLiquidacion === 'function') {
            window.RET_nuevaRetencionDesdeLiquidacion(idLiq);
        } else {
            Swal.fire('Error', 'Módulo de retenciones no cargado.', 'error');
        }
    };

    window.RET_abrirModalDesdeLista = function(id) {
        if (typeof window.RET_abrirModal === 'function') {
            const tr = { dataset: { row: JSON.stringify({ id: id }) } };
            window.RET_abrirModal(tr);
        }
    };

    /**
     * Calcula el último día hábil permitido para anular según las reglas del SRI:
     * Día 7 del mes siguiente a la emisión. Si cae en sábado/domingo, corre al lunes.
     */
    function liqFechaLimiteAnulacion(fechaEmision) {
        const [y, m] = fechaEmision.split('-').map(Number);
        const mesLimite  = m === 12 ? 0 : m;
        const anioLimite = m === 12 ? y + 1 : y;
        let limite = new Date(anioLimite, mesLimite, 7);
        if (limite.getDay() === 6) limite.setDate(9); // sábado → lunes
        if (limite.getDay() === 0) limite.setDate(8); // domingo → lunes
        return limite;
    }

    // Bandera «anulación en curso» (CLAUDE.md §8): antes del primer await, para que un doble
    // clic no abra dos confirmaciones ni mande dos solicitudes al SRI.
    let lcAnulando = false;
    window.LC_anularLiquidacion = async function() {
        if (!window.LC_ID_ACTIVO || lcAnulando) return;
        lcAnulando = true;
        try {
            await lcAnularLiquidacionFlujo();
        } finally {
            lcAnulando = false;
        }
    };

    async function lcAnularLiquidacionFlujo() {

        // ── Regla: Plazo del día 7 del mes siguiente ─────────────────────────
        if (window.LC_FECHA_EMISION) {
            const hoy = new Date();
            hoy.setHours(0, 0, 0, 0);
            const limiteAnulacion = liqFechaLimiteAnulacion(window.LC_FECHA_EMISION);
            limiteAnulacion.setHours(23, 59, 59, 999);

            if (hoy > limiteAnulacion) {
                const fmtLimite = limiteAnulacion.toLocaleDateString('es-EC', { day: '2-digit', month: '2-digit', year: 'numeric' });
                await Swal.fire({
                    icon: 'error',
                    title: 'Fuera de plazo',
                    html: `El plazo para anular esta liquidación venció el <strong>${fmtLimite}</strong>.<br>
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
                urlBase: API_URL, id: window.LC_ID_ACTIVO, modal: 'modalLiquidacion',
                nombre: 'la liquidación', boton: 'btnAnularLiq',
                alFallar: () => {
                    const c = window.LC_CAB_SRI;
                    if (!c || String(c.id) !== String(window.LC_ID_ACTIVO)) return;
                    CMG_AnulacionSri.cargarPestana({
                        urlBase: API_URL, id: c.id, idActual: () => window.LC_ID_ACTIVO,
                        estado: c.estado, tipoAmbiente: c.tipo_ambiente, correo: c.proveedor_email,
                        aviso: 'liq-sri-aviso-anular-directo', wrap: 'liq-sri-anulaciones-wrap',
                        tbody: 'liq-sri-tbody-anulaciones', nombre: 'esta liquidación', pestana: '#tab-liq-sri'
                    });
                }
            });
            if (rSri === 'anulada') {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalLiquidacion')).hide();
                if (typeof window.LC_fetchSearch === 'function') window.LC_fetchSearch(window.LC_currentPage || 1);
                else location.reload();
            }
            if (rSri !== 'solo_sistema') return;
            // solo_sistema: borrador, pruebas o ya anulada en el portal → como siempre.
        }

        const result = await Swal.fire({
            title: '¿Anular Liquidación?',
            text: 'Esta acción marcará la liquidación como ANULADA. No se puede revertir.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#f59e0b',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="bi bi-slash-circle me-2"></i>Sí, anular',
            cancelButtonText: 'Cancelar',
            reverseButtons: true
        });

        if (!result.isConfirmed) return;

        const btn = document.getElementById('btnAnularLiq');
        const btnOrigHtml = btn?.innerHTML;
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Anulando...'; }

        try {
            const fd = new FormData();
            fd.append('id', window.LC_ID_ACTIVO);
            const resp = await fetch(`${API_URL}/anularAjax`, { method: 'POST', body: fd });
            const json = await resp.json();

            if (json.ok) {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalLiquidacion')).hide();
                Swal.fire({ icon: 'success', title: 'Anulada', text: json.mensaje || 'Liquidación anulada correctamente.', timer: 3000 });
                if (typeof window.LC_fetchSearch === 'function') {
                    window.LC_fetchSearch(window.LC_currentPage || 1);
                } else {
                    location.reload();
                }
            } else {
                Swal.fire({ icon: 'error', title: 'Error al anular', text: json.mensaje || 'No se pudo completar la operación.', confirmButtonColor: '#d33' });
            }
        } catch (err) {
            console.error(err);
            Swal.fire({ icon: 'error', title: 'Error de conexión', text: 'Intente nuevamente.', confirmButtonColor: '#d33' });
        } finally {
            if (btn) { btn.disabled = false; btn.innerHTML = btnOrigHtml; }
        }
    }

    // Eliminar (borrado lógico). Solo aplica a liquidaciones en BORRADOR: un comprobante
    // ya emitido se anula, no se borra. El Service repite la validación del estado.
    window.LC_eliminar = async function() {
        const id = document.getElementById('liq-id')?.value || window.LC_ID_ACTIVO;
        if (!id) return;

        const result = await Swal.fire({
            title: '¿Eliminar liquidación?',
            html: 'Se eliminará esta liquidación en <strong>borrador</strong>.<br>' +
                  '<small class="text-muted">También se anularán su asiento contable y los pagos (egresos) vinculados, si los tiene.</small>',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="bi bi-trash3 me-2"></i>Sí, eliminar',
            cancelButtonText: 'Cancelar',
            reverseButtons: true
        });
        if (!result.isConfirmed) return;

        const btn = document.getElementById('btnEliminarLiq');
        const btnOrigHtml = btn?.innerHTML;
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Eliminando...'; }

        try {
            const fd = new FormData();
            fd.append('id', id);
            const resp = await fetch(`${API_URL}/eliminarAjax`, { method: 'POST', body: fd });
            const json = await resp.json();

            if (json.ok) {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalLiquidacion')).hide();
                Swal.fire({ icon: 'success', title: 'Eliminada', text: json.mensaje || 'Liquidación eliminada correctamente.', timer: 3000 });
                if (typeof window.LC_fetchSearch === 'function') {
                    window.LC_fetchSearch(window.LC_currentPage || 1);
                } else {
                    location.reload();
                }
            } else {
                Swal.fire({ icon: 'error', title: 'No se pudo eliminar', text: json.mensaje || 'No se pudo completar la operación.', confirmButtonColor: '#d33' });
            }
        } catch (err) {
            console.error(err);
            Swal.fire({ icon: 'error', title: 'Error de conexión', text: 'Intente nuevamente.', confirmButtonColor: '#d33' });
        } finally {
            if (btn) { btn.disabled = false; btn.innerHTML = btnOrigHtml; }
        }
    };

})();



