/**
 * Lógica compartida para el Modal de Proveedores
 * Requiere que BASE_URL esté definido globalmente.
 */

(function (window, document) {
    'use strict';

    const urlBaseProv = BASE_URL + '/modulos/proveedores';
    let modalInstProv = null;
    let catalogosCargadosProv = false;
    let datosCatalogosProv = null;
    let sriDebounceTimer = null;

    // Declarar funciones globales inmediatamente
    window.PROV_abrirModalCrear = async function () { await abrirModalCrearInternal(); };
    window.PROV_abrirModalEditar = async function (data) { await abrirModalEditarInternal(data); };
    window.abrirModalProveedorCrear = window.PROV_abrirModalCrear;
    window.abrirModalProveedorEditar = window.PROV_abrirModalEditar;

    function getModalProv() {
        const el = document.getElementById('modalProveedor');
        if (!el) return null;
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            return bootstrap.Modal.getOrCreateInstance(el);
        }
        return null;
    }

    // --- Helpers para el campo identificación ---
    function getTipoNormalizadoProv() {
        const sel = document.getElementById('prov_tipo_id');
        if (!sel) return '';
        const codigo = (sel.value || '').trim().toUpperCase();
        const textoOpt = (sel.options[sel.selectedIndex]?.text || '').toUpperCase();
        
        if (textoOpt.includes('CEDULA') || textoOpt.includes('CÉDULA') || codigo === '05' || codigo === '5') return 'CEDULA';
        if (textoOpt.includes('RUC') || codigo === '04' || codigo === '4') return 'RUC';
        if (textoOpt.includes('PASAPORTE')) return 'PASAPORTE';
        return codigo;
    }

    function soloNumerosEnInputProv(e) {
        const tipo = getTipoNormalizadoProv();
        if (tipo === 'RUC' || tipo === 'CEDULA') {
            const permitidos = ['Backspace', 'Delete', 'Tab', 'Enter', 'ArrowLeft', 'ArrowRight', 'Home', 'End'];
            if (e.ctrlKey || e.metaKey) return;
            if (!permitidos.includes(e.key) && !/^\d$/.test(e.key)) {
                e.preventDefault();
            }
        }
    }

    function toggleOperacionBancaria(forceId = null) {
        const selFp = document.getElementById('prov_forma_pago');
        const divOp = document.getElementById('prov_div_op_bancaria');
        const selOp = document.getElementById('prov_tipo_operacion_bancaria');
        if (!selFp || !divOp || !selOp) return;

        // Si forceId es un objeto Event (cuando se llama desde addEventListener), lo ignoramos
        if (forceId && typeof forceId === 'object') {
            forceId = null;
        }

        const val = parseInt(forceId !== null ? forceId : selFp.value, 10) || 0;
        const fp = datosCatalogosProv?.formas_pago?.find(x => parseInt(x.id, 10) === val);

        if (fp && fp.tipo && fp.tipo.toUpperCase() === 'BANCO') {
            divOp.classList.remove('d-none');
        } else {
            divOp.classList.add('d-none');
            selOp.value = '';
        }
        toggleChequeProv();
        toggleBotonPagosPendientes();
    }

    /**
     * El botón de generación retroactiva solo aplica a un proveedor ya guardado
     * y con forma de pago predeterminada configurada.
     */
    function toggleBotonPagosPendientes() {
        const div = document.getElementById('prov_div_pagos_pendientes');
        if (!div) return; // El usuario no tiene permiso para crear egresos
        const idProv = document.getElementById('prov_id')?.value || '';
        const idFp   = document.getElementById('prov_forma_pago')?.value || '';
        div.classList.toggle('d-none', !(idProv && idFp));
    }

    // ─── Cheque: bloque solo informativo ─────────────────────────────────────
    // El número y la fecha de cobro reales se resuelven al generar el egreso,
    // no al configurar el proveedor.
    function toggleChequeProv() {
        const selOp  = document.getElementById('prov_tipo_operacion_bancaria');
        const divOp  = document.getElementById('prov_div_op_bancaria');
        const divChq = document.getElementById('prov_div_cheque');
        if (!selOp || !divOp || !divChq) return;

        const esCheque = !divOp.classList.contains('d-none') && selOp.value === 'CHEQUE';
        divChq.classList.toggle('d-none', !esCheque);
        if (esCheque) actualizarReglaFechaChequeProv();
    }

    /** Refleja los días de crédito vigentes en la nota de la fecha de cobro. */
    function actualizarReglaFechaChequeProv() {
        const el = document.getElementById('prov_cheque_plazo_txt');
        if (!el) return;
        const plazo = parseInt(document.getElementById('prov_plazo')?.value, 10) || 0;
        el.textContent = plazo > 0 ? ` (actualmente ${plazo} día(s))` : ' (actualmente sin días de crédito)';
    }

    async function cargarCatalogosInitProv() {
        if (catalogosCargadosProv) {
            poblarCatalogosProv();
            return;
        }
        try {
            const resp = await fetch(`${urlBaseProv}/catalogos`);
            const json = await resp.json();
            if (!json.ok) throw new Error(json.error || 'Error al cargar catálogos');

            datosCatalogosProv = json.data;
            catalogosCargadosProv = true;
            poblarCatalogosProv();
        } catch (e) {
            console.error('Error cargando catálogos de proveedores:', e);
        }
    }

    function poblarCatalogosProv() {
        if (!datosCatalogosProv) return;

        const selTipos = document.getElementById('prov_tipo_id');
        if (selTipos) {
            selTipos.innerHTML = ''; // Sin placeholder
            if (datosCatalogosProv.tipos_id) {
                datosCatalogosProv.tipos_id.forEach(item => {
                    // Omitir Consumidor Final en proveedores
                    if (item.nombre.toUpperCase().includes('CONSUMIDOR FINAL')) return;
                    
                    const opt = document.createElement('option');
                    opt.value = item.codigo;
                    opt.textContent = item.nombre;
                    selTipos.appendChild(opt);
                });
            }
        }
        const selEmp = document.getElementById('prov_tipo_empresa');
        if (selEmp) {
            selEmp.innerHTML = '<option value="">-- Ninguno --</option>';
            datosCatalogosProv.tipos_empresa.forEach(x => {
                const opt = document.createElement('option');
                opt.value = x.id;
                opt.textContent = x.nombre;
                selEmp.appendChild(opt);
            });
        }

        const selBanco = document.getElementById('prov_banco');
        if (selBanco) {
            selBanco.innerHTML = '<option value="">-- Ninguno --</option>';
            datosCatalogosProv.bancos.forEach(x => {
                const opt = document.createElement('option');
                opt.value = x.id;
                opt.textContent = x.nombre;
                selBanco.appendChild(opt);
            });
        }

        // Retenciones removidas de poblarCatalogosProv ya que ahora usan búsqueda Ajax
        poblarSeriesRetencionProv();

        const selProv = document.getElementById('prov_provincia');
        if (selProv) {
            selProv.innerHTML = '<option value="">-- Seleccione --</option>';
            datosCatalogosProv.provincias.forEach(p => {
                const opt = document.createElement('option');
                opt.value = p.codigo;
                opt.textContent = p.nombre;
                selProv.appendChild(opt);
            });
        }

        const selFp = document.getElementById('prov_forma_pago');
        if (selFp && datosCatalogosProv.formas_pago) {
            selFp.innerHTML = '<option value="">— Seleccione forma de pago —</option>';
            datosCatalogosProv.formas_pago.forEach(fp => {
                const opt = document.createElement('option');
                opt.value = fp.id;
                
                let label = fp.nombre;
                if (fp.tipo === 'BANCO' && fp.banco_nombre) {
                    label += ` — ${fp.banco_nombre}`;
                    if (fp.numero_cuenta) {
                        const tCta = fp.tipo_cuenta ? fp.tipo_cuenta.toLowerCase() : 'cta';
                        label += ` (${tCta}: ${fp.numero_cuenta})`;
                    }
                }
                
                opt.textContent = label;
                selFp.appendChild(opt);
            });
        }

        const selSustento = document.getElementById('prov_id_sustento_tributario');
        if (selSustento && datosCatalogosProv.sustento_tributario) {
            selSustento.innerHTML = '<option value="">-- Seleccione Sustento --</option>';
            datosCatalogosProv.sustento_tributario.forEach(s => {
                const opt = document.createElement('option');
                opt.value = s.id;
                opt.textContent = s.nombre;
                selSustento.appendChild(opt);
            });
        }

        const selConcepto = document.getElementById('prov_id_egreso_concepto');
        if (selConcepto && datosCatalogosProv.conceptos_egreso) {
            selConcepto.innerHTML = '<option value="">-- Seleccione --</option>';
            let idCompraDefault = null;
            let fallbackDefault = null;
            
            datosCatalogosProv.conceptos_egreso.forEach(c => {
                const opt = document.createElement('option');
                opt.value = c.id;
                opt.textContent = c.nombre;
                
                if (c.comportamiento === 'COMPRA') {
                    idCompraDefault = c.id;
                } else {
                    const n = (c.nombre || '').toLowerCase();
                    if (n.includes('compra') || n.includes('proveedor')) {
                        fallbackDefault = c.id;
                    }
                }
                selConcepto.appendChild(opt);
            });
            
            if (!idCompraDefault && fallbackDefault) {
                idCompraDefault = fallbackDefault;
            }
            
            // Auto-seleccionar siempre el concepto por defecto de Compras (porque está deshabilitado)
            if (idCompraDefault) {
                selConcepto.value = idCompraDefault;
            }
            
            // Sincronizar siempre el hidden
            const hdConcepto = document.getElementById('prov_id_egreso_concepto_hidden');
            if (hdConcepto) hdConcepto.value = selConcepto.value;
        }
    }

    window.buscarRetencionSRI = async function (el, tipo) {
        const query = el.value.trim();
        const resultsDiv = document.getElementById(tipo === 'RENTA' ? 'results_retencion_renta' : 'results_retencion_iva');
        const hiddenId = document.getElementById(tipo === 'RENTA' ? 'prov_id_retencion_renta' : 'prov_id_retencion_iva');

        if (query.length < 1) {
            resultsDiv.classList.add('d-none');
            hiddenId.value = '';
            return;
        }

        try {
            console.log('Buscando retenciones:', query, 'tipo:', tipo);
            const resp = await fetch(`${urlBaseProv}/getRetencionesSriAjax?q=${encodeURIComponent(query)}&tipo=${tipo}`);
            const json = await resp.json();

            if (json.ok && json.data.length > 0) {
                resultsDiv.innerHTML = '';
                json.data.forEach(item => {
                    const div = document.createElement('div');
                    div.className = 'list-group-item list-group-item-action small py-2 cursor-pointer ac-item border-0';
                    div.innerHTML = `<strong>${item.codigo_ret}</strong> - ${item.concepto_ret} <span class="badge bg-primary bg-opacity-10 text-primary float-end">${item.porcentaje_ret}%</span>`;
                    div.onclick = () => seleccionarRetencionSRI(item, tipo);
                    resultsDiv.appendChild(div);
                });
                resultsDiv.classList.remove('d-none');
            } else {
                resultsDiv.innerHTML = '<div class="p-2 small text-muted text-center">Sin resultados</div>';
                resultsDiv.classList.remove('d-none');
            }
        } catch (e) {
            console.error('Error en búsqueda de retenciones:', e);
            resultsDiv.classList.add('d-none');
        }
    };

    function seleccionarRetencionSRI(item, tipo) {
        const inputBusqueda = document.getElementById(tipo === 'RENTA' ? 'busqueda_retencion_renta' : 'busqueda_retencion_iva');
        const hiddenId = document.getElementById(tipo === 'RENTA' ? 'prov_id_retencion_renta' : 'prov_id_retencion_iva');
        const resultsDiv = document.getElementById(tipo === 'RENTA' ? 'results_retencion_renta' : 'results_retencion_iva');

        inputBusqueda.value = `${item.codigo_ret} - ${item.concepto_ret} (${item.porcentaje_ret}%)`;
        hiddenId.value = item.id;
        resultsDiv.classList.add('d-none');
    }

    /**
     * Quita el concepto de retención (renta o IVA) del proveedor: limpia el texto,
     * el id oculto y cierra la lista. Al guardar, el proveedor queda sin ese concepto
     * y la retención automática ya no lo incluye.
     */
    window.quitarRetencionSRI = function (tipo) {
        const inputBusqueda = document.getElementById(tipo === 'RENTA' ? 'busqueda_retencion_renta' : 'busqueda_retencion_iva');
        const hiddenId = document.getElementById(tipo === 'RENTA' ? 'prov_id_retencion_renta' : 'prov_id_retencion_iva');
        const resultsDiv = document.getElementById(tipo === 'RENTA' ? 'results_retencion_renta' : 'results_retencion_iva');
        if (inputBusqueda) inputBusqueda.value = '';
        if (hiddenId) hiddenId.value = '';
        if (resultsDiv) resultsDiv.classList.add('d-none');
        if (inputBusqueda) inputBusqueda.focus();
    };

    // Con un concepto ya elegido, Backspace/Supr limpia toda la selección de una vez
    // (regla de buscadores tipo "chip", CLAUDE.md §9 Controles).
    window.teclaRetencionSRI = function (e, tipo) {
        if (e.key !== 'Backspace' && e.key !== 'Delete') return;
        const hiddenId = document.getElementById(tipo === 'RENTA' ? 'prov_id_retencion_renta' : 'prov_id_retencion_iva');
        if (!hiddenId || !hiddenId.value) return;
        e.preventDefault();
        window.quitarRetencionSRI(tipo);
    };

    /** Selector "Serie de la retención": series con secuencial de Retenciones de compras. */
    function poblarSeriesRetencionProv() {
        const sel = document.getElementById('prov_id_punto_emision_retencion');
        if (!sel || !datosCatalogosProv) return;
        const div = document.getElementById('prov_div_serie_retencion');
        // Sin el SQL aplicado la serie no se puede guardar: no se muestra el campo.
        if (div) div.classList.toggle('d-none', !datosCatalogosProv.soporta_serie_retencion);
        const previo = sel.value;
        sel.innerHTML = '<option value="">— Primera serie con retenciones —</option>';
        (datosCatalogosProv.series_retencion || []).forEach(s => {
            const opt = document.createElement('option');
            opt.value = s.id;
            opt.textContent = s.serie;
            sel.appendChild(opt);
        });
        if (previo) sel.value = previo;
    }



    /**
     * Cabecera del modal: "Editar Proveedor — NOMBRE" para que se vea de quién es la
     * ficha abierta; sin nombre (alta) queda "Nuevo Proveedor".
     */
    function tituloModalProv(nombre) {
        const el = document.getElementById('prov_tituloModal');
        if (!el) return;
        const limpio = (nombre || '').trim();
        if (!limpio) {
            el.textContent = 'Nuevo Proveedor';
            el.removeAttribute('title');
            return;
        }
        el.innerHTML = 'Editar Proveedor <span class="fw-normal text-muted">— ' + escapeHtmlProv(limpio) + '</span>';
        el.setAttribute('title', limpio);
    }

    // ─── Interruptor de Estado ───────────────────────────────────────────────
    // El valor real va en el oculto #prov_status (1/0), que es el que leen la
    // estrella de favorito (favoritos.js trabaja con .value) y el guardado. El
    // interruptor #prov_status_switch solo lo muestra y lo cambia.
    function provSincronizarStatusSwitch() {
        const oculto = document.getElementById('prov_status');
        const sw     = document.getElementById('prov_status_switch');
        if (oculto && sw) sw.checked = String(oculto.value) !== '0';
    }

    function provInitStatusSwitch() {
        const oculto = document.getElementById('prov_status');
        const sw     = document.getElementById('prov_status_switch');
        if (!oculto || !sw || sw.dataset.iniciado === '1') return;
        sw.dataset.iniciado = '1';
        sw.addEventListener('change', () => {
            oculto.value = sw.checked ? '1' : '0';
            oculto.dispatchEvent(new Event('change')); // actualiza la estrella de favorito
        });
        // aplicarFavoritosModal() fija el oculto y dispara 'change'.
        oculto.addEventListener('change', provSincronizarStatusSwitch);
    }

    async function abrirModalCrearInternal() {
        const form = document.getElementById('prov_formProveedor');
        if (!form) return;
        form.reset();
        // form.reset() no toca los campos ocultos: el estado vuelve a Activo a mano.
        provInitStatusSwitch();
        const statusOculto = document.getElementById('prov_status');
        if (statusOculto) statusOculto.value = '1';
        provSincronizarStatusSwitch();
        _provResetMapa();
        const elId = document.getElementById('prov_id');
        if (elId) elId.value = '';
        
        const divOp = document.getElementById('prov_div_op_bancaria');
        if (divOp) divOp.classList.add('d-none');
        const selOp = document.getElementById('prov_tipo_operacion_bancaria');
        if (selOp) selOp.value = '';
        const divChq = document.getElementById('prov_div_cheque');
        if (divChq) divChq.classList.add('d-none');
        const divPP = document.getElementById('prov_div_pagos_pendientes');
        if (divPP) divPP.classList.add('d-none');
        const brenta = document.getElementById('busqueda_retencion_renta');
        if (brenta) brenta.value = '';
        const biva = document.getElementById('busqueda_retencion_iva');
        if (biva) biva.value = '';
        // form.reset() no toca los ocultos: sin esto un alta heredaría los conceptos
        // del último proveedor abierto.
        const hRenta = document.getElementById('prov_id_retencion_renta');
        if (hRenta) hRenta.value = '';
        const hIva = document.getElementById('prov_id_retencion_iva');
        if (hIva) hIva.value = '';
        tituloModalProv('');

        const btnDlt = document.getElementById('prov_btnEliminar');
        const btnSave = document.getElementById('prov_btnGuardar');
        if (btnDlt) {
            btnDlt.classList.add('d-none');
            btnDlt.disabled = false;
            btnDlt.innerHTML = '<i class="bi bi-trash3 me-1"></i> Eliminar';
        }
        if (btnSave) {
            btnSave.disabled = false;
            btnSave.innerHTML = '<i class="bi bi-check-lg"></i> Guardar';
        }

        // Mostrar modal inmediatamente
        const modal = getModalProv();
        if (modal) modal.show();

        if (typeof bootstrap !== 'undefined' && bootstrap.Tab) {
            const tabBtn = document.getElementById('prov-tab-general-btn');
            if (tabBtn) bootstrap.Tab.getOrCreateInstance(tabBtn).show();
        }

        if (window.resetearInfoExtraProv) window.resetearInfoExtraProv();
        if (typeof window.limpiarBadgeSri === 'function') window.limpiarBadgeSri();

        inicializarReplicarUIProv();

        // Cargar catálogos
        await cargarCatalogosInitProv();
        
        // Forzar selección de RUC por defecto (después de cargar si es necesario)
        setTimeout(() => {
            const selTipos = document.getElementById('prov_tipo_id');
            // El favorito del usuario manda: RUC es solo el valor por defecto
            // cuando no hay favorito (o el favorito ya no existe en el catálogo).
            const favTipo = (typeof APP_FAVORITOS !== 'undefined') ? APP_FAVORITOS['tipo_id_proveedor'] : undefined;
            const hayFavTipo = selTipos && favTipo !== undefined && favTipo !== null && favTipo !== ''
                && Array.from(selTipos.options).some(o => o.value === String(favTipo));
            if (hayFavTipo) {
                selTipos.value = String(favTipo);
            } else if (selTipos) {
                for (let i = 0; i < selTipos.options.length; i++) {
                    if (selTipos.options[i].text.toUpperCase().includes('RUC') || selTipos.options[i].value === '04') {
                        selTipos.selectedIndex = i;
                        break;
                    }
                }
            }
            // Seleccionar sustento 01 por defecto
            const selSustento = document.getElementById('prov_id_sustento_tributario');
            if (selSustento) {
                for (let i = 0; i < selSustento.options.length; i++) {
                    if (selSustento.options[i].textContent.trim().startsWith('01')) {
                        selSustento.selectedIndex = i;
                        break;
                    }
                }
            }
            actualizarRestriccionesIdProv();
        }, 300);
        
        // Si existe la función de favoritos, aplicarla primero
        if (typeof window.aplicarFavoritosModal === 'function') window.aplicarFavoritosModal('#modalProveedor');

        console.log('Abriendo modal crear proveedor');
        if (modal) modal.show();

        setTimeout(() => {
            const e = document.getElementById('prov_identificacion');
            if (e) e.focus();
        }, 150);
    };

    /**
     * Vuelca los datos de un proveedor en los campos del formulario.
     * No toca pestañas, mapa ni botones: sirve tanto al abrir la ficha para
     * editar como para refrescarla en sitio después de guardar.
     */
    async function poblarCamposProv(data) {
        if (!data) return;
        const setVal = (id, val) => { const el = document.getElementById(id); if (el) el.value = val || ''; };

        setVal('prov_id', data.id);
        setVal('prov_tipo_id', data.tipo_id_proveedor);
        setVal('prov_identificacion', data.identificacion);
        setVal('prov_razon', data.razon_social);
        setVal('prov_nombre_comercial', data.nombre_comercial);
        setVal('prov_email', data.email);
        setVal('prov_telefono', data.telefono);
        setVal('prov_direccion', data.direccion);
        setVal('prov_tipo_empresa', (data.tipo_empresa || '').toString().trim());
        setVal('prov_provincia', data.provincia);

        if (data.provincia) {
            await window.cargarCiudadesProv(data.provincia);
            setVal('prov_ciudad', data.ciudad);
        } else {
            const selC = document.getElementById('prov_ciudad');
            if (selC) selC.innerHTML = '<option value="">-- Seleccione Provincia --</option>';
        }

        setVal('prov_plazo', data.plazo);
        const esRelacionado = data.relacionado === true || data.relacionado === 'true' || data.relacionado === 1 || data.relacionado === '1' || data.relacionado === 't';
        setVal('prov_relacionado', esRelacionado ? '1' : '0');

        setVal('prov_banco', data.id_banco);
        setVal('prov_tipo_cta', data.tipo_cta);
        setVal('prov_numero_cta', data.numero_cta);

        setVal('prov_id_retencion_renta', data.id_retencion_renta);
        setVal('busqueda_retencion_renta', data.nombre_retencion_renta);
        setVal('prov_id_retencion_iva', data.id_retencion_iva);
        setVal('busqueda_retencion_iva', data.nombre_retencion_iva);
        setVal('prov_id_punto_emision_retencion', data.id_punto_emision_retencion);
        setVal('prov_id_sustento_tributario', data.id_sustento_tributario);

        setVal('prov_forma_pago', data.id_forma_pago_predeterminada);
        setVal('prov_tipo_operacion_bancaria', data.tipo_operacion_bancaria_predeterminada);
        toggleOperacionBancaria(data.id_forma_pago_predeterminada);
        setVal('prov_monto_minimo', data.monto_minimo_auto_pago);
        setVal('prov_monto_maximo', data.monto_maximo_auto_pago);
        if (data.id_egreso_concepto_predeterminado) {
            setVal('prov_id_egreso_concepto', data.id_egreso_concepto_predeterminado);
            setVal('prov_id_egreso_concepto_hidden', data.id_egreso_concepto_predeterminado);
        }
        const statusVal = (data.status === false || data.status === 'false' || data.status === 0) ? '0' : '1';
        setVal('prov_status', statusVal);
        provInitStatusSwitch();
        provSincronizarStatusSwitch();
    }

    async function abrirModalEditarInternal(rowOrData) {
        console.log('Iniciando abrirModalProveedorEditar');
        const data = (rowOrData instanceof HTMLElement) ? JSON.parse(rowOrData.dataset.row) : rowOrData;
        const form = document.getElementById('prov_formProveedor');
        if (!form) return;
        form.reset();
        _provResetMapa();

        const modal = getModalProv();
        if (modal) modal.show();

        await cargarCatalogosInitProv();

        await poblarCamposProv(data);

        // Coordenadas
        if (data.latitud && data.longitud) {
            const lat = parseFloat(data.latitud);
            const lng = parseFloat(data.longitud);
            setVal('prov_latitud',  lat);
            setVal('prov_longitud', lng);
            const setT = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
            setT('prov_geo_lat_txt', lat);
            setT('prov_geo_lng_txt', lng);
            document.getElementById('prov_geo_coords_display')?.classList.remove('d-none');
            document.getElementById('prov_geo_no_coords')?.classList.add('d-none');
            document.getElementById('prov_btnLimpiarCoordenadas')?.classList.remove('d-none');
            if (data.geocodificado_en) {
                const ft = document.getElementById('prov_geo_fecha_txt');
                if (ft) ft.textContent = '(geocodificado: ' + data.geocodificado_en + ')';
            }
            _provPendingCoords = { lat, lng };
        }

        tituloModalProv(data.razon_social || data.nombre_comercial || '');

        inicializarReplicarUIProv();

        if (typeof window.limpiarBadgeSri === 'function') window.limpiarBadgeSri();

        const btnDlt = document.getElementById('prov_btnEliminar');
        const btnSave = document.getElementById('prov_btnGuardar');
        if (btnDlt) {
            btnDlt.classList.remove('d-none');
            btnDlt.disabled = false;
            btnDlt.innerHTML = '<i class="bi bi-trash3 me-1"></i> Eliminar';
        }
        if (btnSave) {
            btnSave.disabled = false;
            btnSave.innerHTML = '<i class="bi bi-check-lg"></i> Guardar';
        }

        if (typeof bootstrap !== 'undefined' && bootstrap.Tab) {
            const tabBtn = document.getElementById('prov-tab-general-btn');
            if (tabBtn) bootstrap.Tab.getOrCreateInstance(tabBtn).show();
        }


        window.fetchInformacionExtraProv(data.id);

        setTimeout(() => {
            actualizarRestriccionesIdProv();
            toggleOperacionBancaria(data.id_forma_pago_predeterminada);
        }, 200);
    };

    window.limpiarBadgeSri = function () {
        const b = document.getElementById('prov_sriBadge');
        const sw = document.getElementById('prov_sriSpinnerWrap');
        if (b) { b.className = 'badge d-none'; b.textContent = ''; }
        if (sw) sw.classList.add('d-none');
        window.CMG_Identificacion?.pintarAviso(document.getElementById('prov_identificacion'), null);
    };

    window.mostrarBadgeSri = function (texto, cls) {
        const b = document.getElementById('prov_sriBadge');
        if (b) { b.textContent = texto; b.className = 'badge ' + cls; b.classList.remove('d-none'); }
    };

    function actualizarRestriccionesIdProv() {
        const sel = document.getElementById('prov_tipo_id');
        const inp = document.getElementById('prov_identificacion');
        if (!sel || !inp) return;

        const tipo = getTipoNormalizadoProv();
        window.limpiarBadgeSri();

        if (tipo === 'CEDULA') {
            inp.setAttribute('maxlength', '10');
            inp.setAttribute('inputmode', 'numeric');
            inp.placeholder = '10 dígitos';
        } else if (tipo === 'RUC') {
            inp.setAttribute('maxlength', '13');
            inp.setAttribute('inputmode', 'numeric');
            inp.placeholder = '13 dígitos';
        } else {
            inp.setAttribute('maxlength', '30');
            inp.setAttribute('inputmode', 'text');
            inp.placeholder = 'Identificación';
        }
    }

    window.cargarCiudadesProv = async function (codProvincia, valorSel = null) {
        const selCiudad = document.getElementById('prov_ciudad');
        if (!selCiudad) return;
        selCiudad.innerHTML = '<option value="">-- Cargando --</option>';
        if (!codProvincia) { selCiudad.innerHTML = '<option value="">-- Seleccione Provincia --</option>'; return; }
        try {
            const resp = await fetch(`${urlBaseProv}/ciudades?cod_prov=${encodeURIComponent(codProvincia)}`);
            const data = await resp.json();
            selCiudad.innerHTML = '<option value="">-- Seleccione --</option>';
            if (data.ok) {
                data.data.forEach(x => {
                    const opt = document.createElement('option');
                    opt.value = x.codigo || x.nombre;
                    opt.textContent = x.nombre;
                    selCiudad.appendChild(opt);
                });
                if (valorSel) selCiudad.value = valorSel;
            }
        } catch (e) { selCiudad.innerHTML = '<option value="">-- Error --</option>'; }
    };

    /**
     * Deja el modal listo para seguir trabajando tras guardar, sin cerrarlo:
     * repuebla los campos con lo que quedó realmente en la base (razón social en
     * mayúsculas, etiquetas de retención…), pasa a modo edición si era un alta y
     * actualiza el resumen comercial.
     */
    async function refrescarModalTrasGuardar(json, eraNuevo) {
        // El id manda siempre: sin él el siguiente guardado crearía un duplicado.
        // Se fija ANTES de repoblar, por si la recarga de campos falla.
        const elId = document.getElementById('prov_id');
        if (elId && json.id) elId.value = json.id;

        if (json.data) {
            await poblarCamposProv(json.data);
        }
        if (elId && json.id) elId.value = json.id;

        const idProv = elId?.value || '';

        // La razón social pudo cambiar al guardar (el backend la guarda en mayúsculas)
        tituloModalProv(json.data?.razon_social || document.getElementById('prov_razon')?.value || '');

        if (eraNuevo) {
            // A partir de aquí el formulario edita la ficha recién creada
            document.getElementById('prov_btnEliminar')?.classList.remove('d-none');
        }

        // El modal no se cierra al guardar: limpiar la selección de empresas para que
        // un segundo guardado no vuelva a lanzar la replicación sin pedirlo.
        resetReplicarUIProv();

        if (idProv) window.fetchInformacionExtraProv(idProv);
        toggleBotonPagosPendientes();
    }

    // Inicialización de eventos al cargar el script (si el DOM ya existe)
    function initProvModalEvents() {
        // Botón masivo del listado: solo visible si el usuario tiene otras empresas
        // donde crear proveedores. Se evalúa ya al cargar la página (no solo al abrir
        // el modal de ficha), para que no dependa de que el usuario lo abra primero.
        const btnMasivoProv = document.getElementById('btnCopiarProveedoresEmpresa');
        if (btnMasivoProv) {
            cargarEmpresasDestinoProv().then(empresas => {
                btnMasivoProv.classList.toggle('d-none', empresas.length === 0);
            });
        }

        const replicarToggleProv = document.getElementById('prov_replicar_toggle');
        if (replicarToggleProv) {
            replicarToggleProv.addEventListener('change', () => {
                const listaWrap = document.getElementById('prov_replicar_lista_wrap');
                if (listaWrap) listaWrap.classList.toggle('d-none', !replicarToggleProv.checked);
                if (!replicarToggleProv.checked && tsReplicarEmpresasProv) {
                    tsReplicarEmpresasProv.clear(true);
                }
            });
        }

        const form = document.getElementById('prov_formProveedor');
        if (form) {
            // Bandera "en curso" (§8): un Enter repetido o un doble clic no envían otro guardado.
            let guardandoProveedor = false;
            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (guardandoProveedor) return;
                guardandoProveedor = true;
                const btnSave = document.getElementById('prov_btnGuardar');
                const alertEl = document.getElementById('prov_modalAlert');
                const idEl = document.getElementById('prov_id');
                const id = idEl ? idEl.value : '';
                const url = id ? `${urlBaseProv}/update` : `${urlBaseProv}/store`;

                btnSave.disabled = true;
                btnSave.innerHTML = '<span class="spinner-grow spinner-grow-sm me-1"></span>Guardando...';
                if (alertEl) alertEl.classList.add('d-none');
                // Aviso mientras el servidor guarda (no se puede cerrar hasta que responda).
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        title: id ? 'Actualizando proveedor...' : 'Guardando proveedor...',
                        text: 'Por favor espere, no cierre esta ventana.',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        showConfirmButton: false,
                        didOpen: () => Swal.showLoading()
                    });
                }

                try {
                    // Habilitar temporalmente prov_tipo_id para que el FormData lo capture si está deshabilitado
                    const selIdInput = document.getElementById('prov_tipo_id');
                    const wasDisabled = selIdInput ? selIdInput.disabled : false;
                    if (selIdInput && wasDisabled) selIdInput.disabled = false;

                    const fd = new FormData(form);

                    if (selIdInput && wasDisabled) selIdInput.disabled = true;

                    const resp = await fetch(url, { method: 'POST', body: fd });
                    const json = await resp.json();

                    if (json.ok) {
                        btnSave.disabled = false;
                        btnSave.innerHTML = '<i class="bi bi-check-lg"></i> Guardar';

                        // Refrescar el listado de fondo y avisar a quien escuche
                        // (compras, liquidaciones y órdenes seleccionan el proveedor).
                        if (typeof window.fetchSearch === 'function') {
                            window.fetchSearch(window.currentPage || 1);
                        } else if (typeof window.LC_fetchSearch === 'function') {
                            window.LC_fetchSearch(1);
                        }

                        document.dispatchEvent(new CustomEvent('proveedorGuardado', {
                            detail: {
                                ...json,
                                nombre: json.data ? (json.data.razon_social || json.data.nombre) : '',
                                nuevo: !id
                            }
                        }));

                        // Creado al vuelo desde un documento (hay otro modal debajo: compra,
                        // egreso, retención…): el documento ya lo tomó por 'proveedorGuardado',
                        // así que se cierra para seguir con el documento. Desde el listado de
                        // Proveedores (o al editar) el modal no se cierra: se refresca en sitio.
                        const alVuelo = !id && typeof window.CMG_modalSobreOtro === 'function'
                            && window.CMG_modalSobreOtro(document.getElementById('modalProveedor'));
                        if (alVuelo) {
                            getModalProv()?.hide();
                        } else {
                            await refrescarModalTrasGuardar(json, !id);
                        }

                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                toast: true,
                                position: 'top-end',
                                icon: 'success',
                                title: alVuelo ? 'Proveedor creado y seleccionado.' : (json.msg || 'Guardado correctamente'),
                                timer: 2200,
                                showConfirmButton: false
                            });

                            const htmlReplicado = resumenReplicadoProv(json.replicado);
                            if (htmlReplicado) {
                                setTimeout(() => {
                                    Swal.fire({ icon: 'info', title: 'Replicación en otras empresas', html: htmlReplicado, confirmButtonText: 'Entendido' });
                                }, 400);
                            }
                        }
                    } else {
                        btnSave.disabled = false;
                        btnSave.innerHTML = '<i class="bi bi-check-lg"></i> Guardar';
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({ icon: 'error', title: 'Atención', text: json.msg || json.error || 'Error al guardar' });
                        }
                    }
                } catch (err) {
                    btnSave.disabled = false;
                    btnSave.innerHTML = '<i class="bi bi-check-lg"></i> Guardar';
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({ icon: 'error', title: 'Error de Red', text: 'No se pudo comunicar con el servidor' });
                    }
                } finally {
                    guardandoProveedor = false;
                }
            });
        }
        
        const inpId = document.getElementById('prov_identificacion');
        const selT = document.getElementById('prov_tipo_id');
        if (inpId && selT) {
            selT.addEventListener('change', () => {
                actualizarRestriccionesIdProv();
                inpId.value = '';
            });

            inpId.addEventListener('keydown', soloNumerosEnInputProv);

            inpId.addEventListener('input', function() {
                const valor = this.value.trim();
                const tipo = getTipoNormalizadoProv();
                window.limpiarBadgeSri();
                clearTimeout(sriDebounceTimer);

                const longEsperada = (tipo === 'RUC') ? 13 : ((tipo === 'CEDULA') ? 10 : 0);

                if (valor.length === longEsperada && longEsperada > 0) {
                    window.CMG_Identificacion?.pintarAviso(this, window.CMG_Identificacion.aviso(tipo, valor));
                    sriDebounceTimer = setTimeout(() => {
                        ejecutarConsultaSriProv(valor);
                    }, 500);
                }
            });
        }
        
        const selP = document.getElementById('prov_provincia');
        if (selP) selP.addEventListener('change', () => window.cargarCiudadesProv(selP.value));

        const selFp = document.getElementById('prov_forma_pago');
        if (selFp) {
            selFp.addEventListener('change', toggleOperacionBancaria);
        }

        const selOpBanco = document.getElementById('prov_tipo_operacion_bancaria');
        if (selOpBanco) selOpBanco.addEventListener('change', toggleChequeProv);

        const inpPlazo = document.getElementById('prov_plazo');
        if (inpPlazo) inpPlazo.addEventListener('input', actualizarReglaFechaChequeProv);

        // Tab Ubicación: inicializar/actualizar mapa cuando el contenedor ya es visible
        const tabUbicBtn = document.getElementById('prov-tab-ubicacion-btn');
        if (tabUbicBtn) {
            tabUbicBtn.addEventListener('shown.bs.tab', function() {
                if (_provPendingCoords) {
                    const { lat, lng } = _provPendingCoords;
                    _provPendingCoords = null;
                    _provMapInicializarVisible(lat, lng);
                } else if (_provMapa) {
                    setTimeout(() => _provMapa.invalidateSize(), 150);
                } else {
                    _provMapCrearBase();
                }
            });
        }
    }

    async function ejecutarConsultaSriProv(ruc) {
        const sw = document.getElementById('prov_sriSpinnerWrap');
        if (sw) sw.classList.remove('d-none');
        window.mostrarBadgeSri('Consultando...', 'bg-secondary');
        const fd = new FormData(); fd.append('identificacion', ruc);
        try {
            const resp = await fetch(`${urlBaseProv}/consultarSri`, { method: 'POST', body: fd });
            const data = await resp.json();
            if (sw) sw.classList.add('d-none');
            // Aviso de dígito verificador (no bloquea): se retira si el SRI confirma el número.
            window.CMG_Identificacion?.avisoTrasSri(document.getElementById('prov_identificacion'), getTipoNormalizadoProv(), data);
            if (data.ok) {
                window.mostrarBadgeSri('✓ SRI', 'bg-success');
                if (data.data) {
                    const d = data.data;
                    document.getElementById('prov_razon').value = d.nombre || '';
                    if (d.nombre_comercial) document.getElementById('prov_nombre_comercial').value = d.nombre_comercial;
                    if (d.direccion) document.getElementById('prov_direccion').value = d.direccion;
                    if (d.cod_prov) {
                        document.getElementById('prov_provincia').value = d.cod_prov;
                        await window.cargarCiudadesProv(d.cod_prov, d.cod_ciudad || '');
                    }
                }
            } else { window.mostrarBadgeSri(data.error || 'No encontrado', 'bg-warning text-dark'); }
        } catch (e) { if (sw) sw.classList.add('d-none'); window.mostrarBadgeSri('Error', 'bg-danger'); }
    }

    function fmtMoneyProv(n) {
        // en-US: punto decimal y coma de miles (1,234.56), igual que clientes_modal.js
        return (parseFloat(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    window.fetchInformacionExtraProv = async function(id) {
        try {
            const resp = await fetch(`${urlBaseProv}/getDetalleAjax?id=${id}`);
            const json = await resp.json();
            if (json.ok) {
                const d = json.data;
                const elCom = document.getElementById('info_compras');
                if (elCom) elCom.textContent = d.compras_realizadas || '0';

                const setStat = (idEl, val) => { const el = document.getElementById(idEl); if (el) el.value = val; };
                const s = d.stats || {};
                setStat('stat_documentos', (parseInt(s.documentos_recibidos, 10) || 0).toLocaleString('en-US'));
                setStat('stat_total', fmtMoneyProv(s.total_compras));
                setStat('stat_por_pagar', fmtMoneyProv(s.por_pagar));

                // Inhabilitar identificación si el proveedor ya está en uso (mismo
                // criterio que valida el backend al actualizar).
                const inUso = d.en_uso === true;
                const selId = document.getElementById('prov_tipo_id');
                const inpId = document.getElementById('prov_identificacion');
                if (selId) {
                    selId.disabled = inUso;
                    selId.title = inUso ? 'No se puede modificar porque tiene compras generadas' : '';
                }
                if (inpId) {
                    inpId.readOnly = inUso;
                    inpId.title = inUso ? 'No se puede modificar porque tiene compras generadas' : '';
                }
            }
        } catch (e) {}
    };

    window.resetearInfoExtraProv = function() {
        const el = document.getElementById('info_compras');
        if (el) el.textContent = '0';
        ['stat_documentos', 'stat_total', 'stat_por_pagar'].forEach(id => {
            const inp = document.getElementById(id);
            if (inp) inp.value = (id === 'stat_documentos') ? '0' : '0.00';
        });

        const selId = document.getElementById('prov_tipo_id');
        const inpId = document.getElementById('prov_identificacion');
        if (selId) { selId.disabled = false; selId.title = ''; }
        if (inpId) { inpId.readOnly = false; inpId.title = ''; }
    };
    
    /**
     * Aviso bloqueante con spinner mientras se revisan/generan los pagos pendientes.
     * Lo reemplaza el siguiente Swal.fire (confirmación, resultado o error).
     */
    function provMostrarProgresoPagos(titulo, texto) {
        Swal.fire({
            title: titulo,
            html: `<div class="small text-muted">${texto}</div>`,
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => Swal.showLoading()
        });
    }

    /**
     * Genera los egresos de las compras del proveedor emitidas hasta hoy que aún
     * no tienen pago. Primero previsualiza (cuántos y por cuánto) y pide confirmar.
     */
    window.provGenerarPagosPendientes = async function () {
        const idProv = document.getElementById('prov_id')?.value || '';
        if (!idProv) return;

        const btn = document.getElementById('prov_btnGenerarPagos');
        const htmlOriginal = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Revisando...';
        provMostrarProgresoPagos(
            'Revisando compras pendientes…',
            'Buscando las compras de este proveedor emitidas hasta hoy que aún no tienen pago registrado. Espere un momento.'
        );

        let prev;
        try {
            const resp = await fetch(`${urlBaseProv}/previsualizarPagosPendientesAjax?id=${encodeURIComponent(idProv)}`);
            prev = await resp.json();
        } catch (e) {
            prev = { ok: false, error: 'No se pudo comunicar con el servidor.' };
        } finally {
            btn.disabled = false;
            btn.innerHTML = htmlOriginal;
        }

        if (!prev.ok) {
            Swal.fire({ icon: 'warning', title: 'No se puede generar', text: prev.error || 'Revise la configuración de pagos del proveedor.' });
            return;
        }

        if (!prev.cantidad) {
            const extra = prev.cantidad_omitidas
                ? ` Hay ${prev.cantidad_omitidas} compra(s) sin pago que quedan fuera (sin saldo o fuera del rango de monto configurado).`
                : '';
            Swal.fire({ icon: 'info', title: 'Nada por generar', text: 'Este proveedor no tiene compras pendientes de pago hasta hoy.' + extra });
            return;
        }

        const filas = (prev.detalle || []).map(d =>
            `<tr><td class="text-start">${d.numero_documento}</td><td class="text-center">${d.fecha_emision}</td><td class="text-end">$${fmtMoneyProv(d.monto)}</td></tr>`
        ).join('');
        const resto = prev.cantidad - (prev.detalle || []).length;

        const html = `
            <p class="mb-2">Se generarán <b>${prev.cantidad}</b> pago(s) por un total de <b>$${fmtMoneyProv(prev.total)}</b>.</p>
            <div style="max-height:220px;overflow:auto;">
              <table class="table table-sm table-bordered mb-1" style="font-size:0.78rem;">
                <thead class="table-light"><tr><th>Documento</th><th>Fecha</th><th class="text-end">Monto</th></tr></thead>
                <tbody>${filas}</tbody>
              </table>
            </div>
            ${resto > 0 ? `<div class="small text-muted">…y ${resto} documento(s) más.</div>` : ''}
            ${prev.cantidad_omitidas ? `<div class="small text-warning mt-2"><i class="bi bi-exclamation-triangle me-1"></i>${prev.cantidad_omitidas} compra(s) quedan fuera (sin saldo o fuera del rango de monto).</div>` : ''}
            <div class="small text-muted mt-2">Cada pago usa la forma de pago y el concepto configurados en esta pestaña.</div>
        `;

        const confirmacion = await Swal.fire({
            icon: 'question',
            title: '¿Generar los pagos?',
            html: html,
            width: 620,
            showCancelButton: true,
            confirmButtonText: `Sí, generar ${prev.cantidad}`,
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#0d6efd',
            cancelButtonColor: '#6c757d'
        });
        if (!confirmacion.isConfirmed) return;

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Generando...';
        provMostrarProgresoPagos(
            `Generando ${prev.cantidad} pago(s)…`,
            'Se están creando los egresos de cada compra con la forma de pago y el concepto configurados. '
            + 'Esto puede tardar si son muchos documentos; no cierre esta ventana hasta que termine.'
        );

        try {
            const fd = new FormData();
            fd.append('id', idProv);
            const resp = await fetch(`${urlBaseProv}/generarPagosPendientesAjax`, { method: 'POST', body: fd });
            const json = await resp.json();

            if (!json.ok) {
                Swal.fire({ icon: 'error', title: 'Error', text: json.error || 'No se pudieron generar los pagos.' });
                return;
            }

            const fallidos = json.fallidos || [];
            let detalleFallos = '';
            if (fallidos.length) {
                detalleFallos = '<div class="text-start small mt-2"><b>No se pudieron generar:</b><ul class="mb-0 ps-3">'
                    + fallidos.map(f => `<li>${f.numero_documento}: ${f.error}</li>`).join('')
                    + '</ul></div>';
            }

            Swal.fire({
                icon: fallidos.length ? 'warning' : 'success',
                title: `${json.generados} pago(s) generado(s)`,
                html: `<p class="mb-0">Total: <b>$${fmtMoneyProv(json.total)}</b></p>${detalleFallos}`,
                width: fallidos.length ? 620 : undefined
            });

            // Refrescar el resumen comercial (el saldo por pagar cambió)
            window.fetchInformacionExtraProv(idProv);
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error de Red', text: 'No se pudo comunicar con el servidor.' });
        } finally {
            btn.disabled = false;
            btn.innerHTML = htmlOriginal;
        }
    };

    window.eliminarProveedor = async function () {
        const id = document.getElementById('prov_id').value;
        if (!id) return;

        const result = await Swal.fire({
            title: '¿Está seguro?',
            text: "Se realizará una eliminación lógica del proveedor.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar'
        });

        if (!result.isConfirmed) return;

        const btnDlt = document.getElementById('prov_btnEliminar');
        const alertEl = document.getElementById('prov_modalAlert');

        btnDlt.disabled = true;
        btnDlt.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Eliminando...';

        try {
            const fd = new FormData();
            fd.append('id_eliminar', id);
            const resp = await fetch(`${urlBaseProv}/delete`, { method: 'POST', body: fd });
            const json = await resp.json();

            if (json.ok) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({ icon: 'success', title: 'Eliminado', text: json.msg, timer: 1500, showConfirmButton: false });
                }
                setTimeout(() => {
                    getModalProv().hide();
                    if (typeof window.fetchSearch === 'function') window.fetchSearch(window.currentPage || 1);
                }, 800);
            } else {
                btnDlt.disabled = false;
                btnDlt.innerHTML = '<i class="bi bi-trash3 me-1"></i> Eliminar';
                if (typeof Swal !== 'undefined') {
                    Swal.fire({ icon: 'error', title: 'Error', text: json.error || 'No se pudo eliminar' });
                }
            }
        } catch (err) {
            btnDlt.disabled = false;
            btnDlt.innerHTML = '<i class="bi bi-trash3 me-1"></i> Eliminar';
        }
    };

    // ─── Mapa Leaflet (Proveedor) ─────────────────────────────────────────────
    let _provMapa      = null;
    let _provMarcador  = null;
    let _provPendingCoords = null;

    const _PROV_DEFAULT_LAT  = -1.8312;
    const _PROV_DEFAULT_LNG  = -78.1834;
    const _PROV_DEFAULT_ZOOM = 6;

    function _provMapCrearBase() {
        if (_provMapa) return;
        const ph = document.getElementById('prov_mapa_placeholder');
        if (ph) ph.style.display = 'none';

        _provMapa = L.map('prov_mapa_proveedor', { preferCanvas: true })
            .setView([_PROV_DEFAULT_LAT, _PROV_DEFAULT_LNG], _PROV_DEFAULT_ZOOM);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
            maxZoom: 19
        }).addTo(_provMapa);
        setTimeout(() => _provMapa.invalidateSize(), 150);
    }

    function _provMapInicializarVisible(lat, lng) {
        const ph = document.getElementById('prov_mapa_placeholder');
        if (ph) ph.style.display = 'none';

        if (!_provMapa) {
            _provMapa = L.map('prov_mapa_proveedor', { preferCanvas: true }).setView([lat, lng], 15);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
                maxZoom: 19
            }).addTo(_provMapa);
        } else {
            _provMapa.setView([lat, lng], 15);
        }

        if (_provMarcador) {
            _provMarcador.setLatLng([lat, lng]);
        } else {
            _provMarcador = L.marker([lat, lng], { draggable: true })
                .addTo(_provMapa)
                .bindPopup('Arrastra para ajustar la posición exacta.')
                .openPopup();
            _provMarcador.on('dragend', (e) => {
                const p = e.target.getLatLng();
                _provActualizarCoordenadas(p.lat, p.lng);
            });
        }
        setTimeout(() => _provMapa.invalidateSize(), 150);
        _provActualizarCoordenadas(lat, lng);
    }

    function _provTabUbicacionActiva() {
        const pane = document.getElementById('prov-pane-ubicacion');
        return pane && pane.classList.contains('active') && pane.classList.contains('show');
    }

    function _provProcesarCoordenadas(lat, lng) {
        // Guardar en los inputs ocultos DE INMEDIATO para que FormData los capture
        // aunque el usuario guarde sin abrir la pestaña Ubicación
        const latR = parseFloat(lat.toFixed(8));
        const lngR = parseFloat(lng.toFixed(8));
        const setV = (id, v) => { const el = document.getElementById(id); if (el) el.value = v; };
        const setT = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
        setV('prov_latitud',  latR);
        setV('prov_longitud', lngR);
        setT('prov_geo_lat_txt', latR);
        setT('prov_geo_lng_txt', lngR);
        document.getElementById('prov_geo_coords_display')?.classList.remove('d-none');
        document.getElementById('prov_geo_no_coords')?.classList.add('d-none');
        document.getElementById('prov_btnLimpiarCoordenadas')?.classList.remove('d-none');

        if (_provTabUbicacionActiva()) {
            _provMapInicializarVisible(lat, lng);
        } else {
            _provPendingCoords = { lat, lng };
            _provIrTabUbicacion();
        }
    }

    function _provActualizarCoordenadas(lat, lng) {
        const latR = parseFloat(lat.toFixed(8));
        const lngR = parseFloat(lng.toFixed(8));
        const setV = (id, v) => { const el = document.getElementById(id); if (el) el.value = v; };
        const setT = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
        setV('prov_latitud',  latR);
        setV('prov_longitud', lngR);
        setT('prov_geo_lat_txt', latR);
        setT('prov_geo_lng_txt', lngR);
        document.getElementById('prov_geo_coords_display')?.classList.remove('d-none');
        document.getElementById('prov_geo_no_coords')?.classList.add('d-none');
        document.getElementById('prov_btnLimpiarCoordenadas')?.classList.remove('d-none');
    }

    window.provLimpiarCoordenadas = function() {
        const setV = (id, v) => { const el = document.getElementById(id); if (el) el.value = v; };
        setV('prov_latitud',  '');
        setV('prov_longitud', '');
        document.getElementById('prov_geo_coords_display')?.classList.add('d-none');
        document.getElementById('prov_geo_no_coords')?.classList.remove('d-none');
        document.getElementById('prov_btnLimpiarCoordenadas')?.classList.add('d-none');
        const ft = document.getElementById('prov_geo_fecha_txt');
        if (ft) ft.textContent = '';
        if (_provMarcador && _provMapa) {
            _provMapa.removeLayer(_provMarcador);
            _provMarcador = null;
        }
        if (_provMapa) {
            _provMapa.setView([_PROV_DEFAULT_LAT, _PROV_DEFAULT_LNG], _PROV_DEFAULT_ZOOM);
        }
    };

    function _provMostrarGeoAlert(msg, tipo) {
        const el = document.getElementById('prov_geo_alert');
        if (!el) return;
        el.textContent = msg;
        el.className = `alert py-1 px-2 small border-0 alert-${tipo}`;
        el.classList.remove('d-none');
        setTimeout(() => el.classList.add('d-none'), 6000);
    }

    function _provIrTabUbicacion() {
        const tabEl = document.getElementById('prov-tab-ubicacion-btn');
        if (tabEl && typeof bootstrap !== 'undefined') {
            (bootstrap.Tab.getInstance(tabEl) || new bootstrap.Tab(tabEl)).show();
        }
    }

    function _provResetMapa() {
        if (_provMapa) {
            _provMapa.remove();
            _provMapa = null;
        }
        _provMarcador     = null;
        _provPendingCoords = null;
        const ph = document.getElementById('prov_mapa_placeholder');
        if (ph) ph.style.display = '';
        // Limpiar inputs y display
        ['prov_latitud', 'prov_longitud'].forEach(id => { const el = document.getElementById(id); if (el) el.value = ''; });
        document.getElementById('prov_geo_coords_display')?.classList.add('d-none');
        document.getElementById('prov_geo_no_coords')?.classList.remove('d-none');
        document.getElementById('prov_btnLimpiarCoordenadas')?.classList.add('d-none');
        document.getElementById('prov_geo_alert')?.classList.add('d-none');
        const ft = document.getElementById('prov_geo_fecha_txt');
        if (ft) ft.textContent = '';
    }

    window.provGeocodificarDesdeAPI = async function() {
        const direccion = (document.getElementById('prov_direccion')?.value || '').trim();
        const selProv   = document.getElementById('prov_provincia');
        const selCiud   = document.getElementById('prov_ciudad');
        const provincia = selProv?.options[selProv.selectedIndex]?.text || '';
        const ciudad    = selCiud?.options[selCiud.selectedIndex]?.text || '';

        const partes = [
            direccion,
            ciudad    !== '-- Seleccione --' && ciudad    !== '-- Cargando --' ? ciudad    : '',
            provincia !== '-- Seleccione --'                                   ? provincia : '',
            'Ecuador',
        ].filter(Boolean);

        if (!partes.length) {
            _provMostrarGeoAlert('Complete primero la dirección en la pestaña General.', 'warning');
            _provIrTabUbicacion();
            return;
        }

        const btn = document.getElementById('prov_btnGeocodificar');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Buscando...';

        try {
            const fd = new FormData();
            fd.append('direccion', partes.join(', '));
            const resp = await fetch(urlBaseProv + '/geocodificar', { method: 'POST', body: fd });
            const json = await resp.json();

            if (!json.ok) {
                _provMostrarGeoAlert(json.error || 'No se encontraron coordenadas.', 'warning');
                return;
            }

            const msgExito = json.msg
                ? '⚠ ' + json.msg
                : '✓ Ubicación encontrada. Puede arrastrar el marcador para ajustar.';
            _provMostrarGeoAlert(msgExito, json.msg ? 'warning' : 'success');
            _provProcesarCoordenadas(json.data.latitud, json.data.longitud);

        } catch (e) {
            _provMostrarGeoAlert('Error de conexión al geocodificar.', 'danger');
            console.error(e);
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-search me-1"></i> Obtener desde dirección';
        }
    };

    // Muestrea el GPS con CMG_Geo (public/js/geo_precisa.js) y se queda con la lectura más
    // precisa: getCurrentPosition devolvía la primera (aproximada por red) o una en caché.
    window.provUsarGps = async function() {
        if (!navigator.geolocation) {
            _provMostrarGeoAlert('Su navegador no soporta geolocalización.', 'warning');
            return;
        }
        const btn = document.getElementById('prov_btnUsarGps');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Obteniendo...';

        const { ubic, errorCode } = await CMG_Geo.obtener({
            onLectura: (u) => {
                if (u.precision != null) {
                    btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span> Afinando GPS… ±${u.precision} m`;
                }
            },
        });
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-crosshair2 me-1"></i> Usar mi ubicación (GPS)';

        if (!ubic) {
            _provMostrarGeoAlert(CMG_Geo.mensajeError(errorCode), 'danger');
            return;
        }
        const txtPrec = ubic.precision != null ? ` (±${ubic.precision} m)` : '';
        if (CMG_Geo.esAproximada(ubic)) {
            _provMostrarGeoAlert(`⚠ Ubicación aproximada${txtPrec}: el dispositivo no está usando GPS. Arrastre el marcador al punto exacto o active el GPS y reintente.`, 'warning');
        } else {
            _provMostrarGeoAlert(`GPS capturado${txtPrec}. Cargando mapa...`, 'success');
        }
        _provProcesarCoordenadas(ubic.lat, ubic.lon);
    };

    // ─── Replicar proveedor en otras empresas del usuario ───────────────────
    // Mismo comportamiento que Clientes: el checkbox del modal aplica la ficha en
    // las empresas elegidas al guardar, y el botón del listado copia todas.
    let empresasDestinoCacheProv = null;

    function escapeHtmlProv(str) {
        const div = document.createElement('div');
        div.textContent = str == null ? '' : String(str);
        return div.innerHTML;
    }

    async function cargarEmpresasDestinoProv() {
        if (empresasDestinoCacheProv) return empresasDestinoCacheProv;
        try {
            const resp = await fetch(urlBaseProv + '/empresasDestinoAjax');
            const json = await resp.json();
            empresasDestinoCacheProv = json.ok ? (json.data || []) : [];
        } catch (e) {
            empresasDestinoCacheProv = [];
        }
        return empresasDestinoCacheProv;
    }

    // TomSelect (ya cargado globalmente vía partials/scripts.php) para poder buscar
    // entre muchas empresas en vez de pintar un checkbox por cada una.
    let tsReplicarEmpresasProv = null;

    function pintarReplicarListaProv(empresas) {
        const wrap = document.getElementById('prov_replicar_wrap');
        const sel = document.getElementById('prov_replicar_select');
        if (!wrap || !sel) return;

        if (!empresas.length) {
            wrap.classList.add('d-none');
            return;
        }
        wrap.classList.remove('d-none');

        if (!tsReplicarEmpresasProv && typeof TomSelect !== 'undefined') {
            tsReplicarEmpresasProv = new TomSelect(sel, {
                plugins: ['remove_button'],
                placeholder: 'Busque y agregue empresas...',
                valueField: 'id_empresa',
                labelField: 'texto',
                searchField: ['texto'],
                options: empresas,
                items: [],
                maxOptions: null,
            });
        } else if (tsReplicarEmpresasProv) {
            tsReplicarEmpresasProv.clearOptions();
            tsReplicarEmpresasProv.addOptions(empresas);
        }
    }

    function resetReplicarUIProv() {
        const toggle = document.getElementById('prov_replicar_toggle');
        const listaWrap = document.getElementById('prov_replicar_lista_wrap');
        if (toggle) toggle.checked = false;
        if (listaWrap) listaWrap.classList.add('d-none');
        if (tsReplicarEmpresasProv) tsReplicarEmpresasProv.clear(true);
    }

    /** Prepara la sección "Aplicar también en otras empresas" del modal de ficha. */
    async function inicializarReplicarUIProv() {
        const empresas = await cargarEmpresasDestinoProv();
        pintarReplicarListaProv(empresas);
        resetReplicarUIProv();
        const btnMasivo = document.getElementById('btnCopiarProveedoresEmpresa');
        if (btnMasivo) btnMasivo.classList.toggle('d-none', empresas.length === 0);
    }
    window.PROV_inicializarReplicarUI = inicializarReplicarUIProv;

    function nombreEmpresaDestinoProv(id) {
        const emp = (empresasDestinoCacheProv || []).find(e => String(e.id_empresa) === String(id));
        return escapeHtmlProv(emp ? emp.texto : ('Empresa #' + id));
    }

    /** Arma el HTML resumen de la replicación individual (respuesta de store/update). */
    function resumenReplicadoProv(replicado) {
        if (!replicado) return '';
        const grupos = { creado: [], reactivado: [], omitido: [], sin_permiso: [], error: [] };
        Object.entries(replicado).forEach(([id, r]) => {
            const grupo = grupos[r.estado];
            if (grupo) grupo.push(nombreEmpresaDestinoProv(id) + (r.estado === 'error' && r.mensaje ? ` (${escapeHtmlProv(r.mensaje)})` : ''));
        });

        let html = '';
        if (grupos.creado.length) html += `<div class="small text-success mb-1"><i class="bi bi-check-circle me-1"></i>Creado en: ${grupos.creado.join(', ')}</div>`;
        if (grupos.reactivado.length) html += `<div class="small text-primary mb-1"><i class="bi bi-arrow-clockwise me-1"></i>Reactivado en: ${grupos.reactivado.join(', ')}</div>`;
        if (grupos.omitido.length) html += `<div class="small text-muted mb-1"><i class="bi bi-dash-circle me-1"></i>Ya existía (sin cambios) en: ${grupos.omitido.join(', ')}</div>`;
        if (grupos.sin_permiso.length) html += `<div class="small text-warning mb-1"><i class="bi bi-exclamation-triangle me-1"></i>Sin permiso en: ${grupos.sin_permiso.join(', ')}</div>`;
        if (grupos.error.length) html += `<div class="small text-danger mb-1"><i class="bi bi-x-circle me-1"></i>Error en: ${grupos.error.join(', ')}</div>`;
        return html;
    }
    window.PROV_resumenReplicado = resumenReplicadoProv;

    // ─── Modal masivo: copiar TODOS los proveedores a otra empresa ──────────
    let tsCopiarEmpresaProv = null;

    window.abrirModalCopiarProveedoresEmpresa = async function () {
        const modalEl = document.getElementById('modalCopiarProveedoresEmpresa');
        if (!modalEl || typeof bootstrap === 'undefined') return;

        const sel = document.getElementById('copiarProveedoresEmpresaSelect');
        const empresas = await cargarEmpresasDestinoProv();

        if (!tsCopiarEmpresaProv && sel && typeof TomSelect !== 'undefined') {
            tsCopiarEmpresaProv = new TomSelect(sel, {
                placeholder: 'Busque la empresa destino...',
                valueField: 'id_empresa',
                labelField: 'texto',
                searchField: ['texto'],
                maxOptions: null,
            });
        }
        if (tsCopiarEmpresaProv) {
            tsCopiarEmpresaProv.clearOptions();
            tsCopiarEmpresaProv.addOptions(empresas);
            tsCopiarEmpresaProv.clear(true);
        }

        new bootstrap.Modal(modalEl).show();
    };

    window.confirmarCopiarProveedoresEmpresa = async function () {
        const idEmpresaDestino = tsCopiarEmpresaProv
            ? tsCopiarEmpresaProv.getValue()
            : (document.getElementById('copiarProveedoresEmpresaSelect')?.value || '');
        if (!idEmpresaDestino) {
            Swal.fire({ icon: 'warning', title: 'Seleccione una empresa destino.' });
            return;
        }
        const empresaTexto = nombreEmpresaDestinoProv(idEmpresaDestino); // ya viene escapado

        const confirmacion = await Swal.fire({
            icon: 'question',
            title: '¿Copiar todos los proveedores?',
            html: `Se copiarán los proveedores de esta empresa hacia <b>${empresaTexto}</b>.<br>Los que ya existan allí (misma identificación) no se duplican ni se sobrescriben.`,
            showCancelButton: true,
            confirmButtonText: 'Sí, copiar',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#0d6efd',
            cancelButtonColor: '#6c757d'
        });
        if (!confirmacion.isConfirmed) return;

        const btn = document.getElementById('btnConfirmarCopiarProveedores');
        const htmlOriginal = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Copiando...';

        try {
            const fd = new FormData();
            fd.append('id_empresa_destino', idEmpresaDestino);
            const resp = await fetch(urlBaseProv + '/replicarTodosAjax', { method: 'POST', body: fd });
            const json = await resp.json();

            if (!json.ok) {
                Swal.fire({ icon: 'error', title: 'Error', text: json.error || 'No se pudo copiar.' });
                return;
            }

            const modalEl = document.getElementById('modalCopiarProveedoresEmpresa');
            if (modalEl && typeof bootstrap !== 'undefined') {
                (bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl)).hide();
            }

            Swal.fire({
                icon: 'success',
                title: 'Copia completada',
                html: `
                    <div class="small text-start">
                        <div>Total revisados: <b>${json.total}</b></div>
                        <div class="text-success">Creados: <b>${json.creados}</b></div>
                        <div class="text-primary">Reactivados: <b>${json.reactivados}</b></div>
                        <div class="text-muted">Ya existían (sin cambios): <b>${json.omitidos}</b></div>
                        ${json.errores ? `<div class="text-danger">Errores: <b>${json.errores}</b></div>` : ''}
                    </div>
                `
            });
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error de Red', text: 'No se pudo comunicar con el servidor.' });
        } finally {
            btn.disabled = false;
            btn.innerHTML = htmlOriginal;
        }
    };

    // ─── Pestañas Transacciones y Estado de cuenta ──────────────────────────
    // Componente compartido con la ficha de clientes (public/js/components/ficha_consultas.js,
    // lo carga el partial views/partials/ficha_consultas.php). Si la vista no lo incluyó
    // —el usuario no puede ver ninguna de las dos pestañas— no hay nada que iniciar.
    function initPestanasConsultaProv() {
        if (!window.FichaConsultas) return;
        window.FichaConsultas.iniciar({
            urlBase: urlBaseProv,
            idInput: 'prov_id',
            modalId: 'modalProveedor',
            eventoGuardado: 'proveedorGuardado',
            transacciones: {
                panel: 'prov-tab-transacciones',
                boton: 'prov-tab-transacciones-btn',
                textos: {
                    documentos: 'Veces comprado',
                    ultimaFecha: 'Última compra',
                    vacio: 'Todavía no hay compras ni liquidaciones de este proveedor.',
                },
                // Vista «Por documento», columna «Det. Adicional» y detalle del documento con un clic
                documento: {
                    origenes: { COMPRA: 'Compra', LIQUIDACION: 'Liquidación de compra' },
                    urlPdf: (origen, id) => origen === 'LIQUIDACION'
                        ? `${BASE_URL}/modulos/liquidacion-compra/exportarPdfDoc?id=${encodeURIComponent(id)}`
                        : `${BASE_URL}/modulos/compras/exportarPdfAjax?id=${encodeURIComponent(id)}`,
                },
            },
            estadoCuenta: {
                panel: 'prov-tab-estado-cuenta',
                boton: 'prov-tab-estado-cuenta-btn',
                textos: { sinPagos: 'No hay pagos en el período.' },
                // Botón PDF: el estado de cuenta del Reporte de Cartera con el período elegido
                pdf: { url: `${BASE_URL}/modulos/reporte_cartera/exportPdf`, tipo: 'PROVEEDOR' },
                origenes: {
                    COMPRA: 'Compra', LIQUIDACION: 'Liquidación', IMPORTACION: 'Importación',
                    NOTA_DEBITO: 'Nota de débito', SALDO_INICIAL: 'Saldo inicial',
                    PAGO: 'Pago', RETENCION: 'Retención', NOTA_CREDITO: 'Nota de crédito',
                },
                // Cada pago es un egreso: se despliega con /modulos/egresos/getEgresoAjax
                pago: {
                    origen: 'PAGO',
                    titulo: 'Egreso',
                    tituloFila: 'Ver el egreso',
                    icono: 'bi-cash-coin',
                    urlDetalle: id => `${BASE_URL}/modulos/egresos/getEgresoAjax?id=${encodeURIComponent(id)}`,
                    urlPdf: id => `${BASE_URL}/modulos/egresos/pdf?id=${encodeURIComponent(id)}&_=${Date.now()}`,
                    numero: e => e.numero_egreso,
                    sujeto: e => e.sujeto_nombre,
                    etiquetaSujeto: 'Pagado a',
                    montoLinea: 'monto_pagado',
                    formaNombre: 'forma_pago_nombre',
                    tituloDocs: 'Documentos pagados',
                    tituloFormas: 'Formas de pago',
                    tiposDoc: {
                        COMPRA: 'Compra', LIQUIDACION: 'Liquidación', IMPORTACION: 'Importación',
                        SALDO_INICIAL: 'Saldo inicial', ROL: 'Rol de pago',
                    },
                },
            },
            anticipos: {
                panel: 'prov-tab-anticipos',
                boton: 'prov-tab-anticipos-btn',
                textos: { vacio: 'Este proveedor no tiene anticipos registrados.' },
            },
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initPestanasConsultaProv);
    } else {
        initPestanasConsultaProv();
    }

    // Aliases movidos al inicio del script para mayor seguridad

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initProvModalEvents);
    } else {
        initProvModalEvents();
    }

})(window, document);
