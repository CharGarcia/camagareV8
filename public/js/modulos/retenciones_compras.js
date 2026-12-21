(function () {
    'use strict';

    // ── Estado ──────────────────────────────────────────────────────────────────
    let modalRet;
    let lineasData = [];   // [{codigo_impuesto, codigo_retencion, concepto, base_imponible, porcentaje_retener, valor_retenido}]
    let currentSort = (typeof window.RET_ordenCol !== 'undefined' && window.RET_ordenCol) ? window.RET_ordenCol : 'fecha_emision';
    let currentDir  = (typeof window.RET_ordenDir !== 'undefined' && window.RET_ordenDir) ? window.RET_ordenDir : 'DESC';
    let retIdActual = 0;
    // Estado de la retención abierta: RET_eliminar() lo usa para el aviso de eliminación forzada (superadmin).
    let retEstadoActual = '';
    // Bloquea la carga del secuencial SOLO mientras se abre una retención existente,
    // para no sobrescribir el número guardado. Se libera al terminar la carga, de modo
    // que un cambio manual de serie sí recargue el siguiente consecutivo (igual que factura).
    let retBloquearSecuencial = false;
    // Documento sustento vinculado (compra o liquidación de compra), o null si el
    // número se capturó a mano. Solo se usa en pantalla: lo que viaja al servidor
    // son los hidden ret_id_compra / ret_id_liquidacion.
    let docVinculado = null;

    const BASE = window.RET_rutaBase || (typeof BASE_URL !== 'undefined' ? BASE_URL : '') + '/modulos/retenciones_compras';

    // ── Init ─────────────────────────────────────────────────────────────────────

    // Retención restaurada desde el listado (filtro estado:eliminada): repintar por AJAX en
    // vez de recargar la página. Solo en el propio listado de Retenciones: incluido desde
    // Compras o Liquidaciones, el evento es de ese módulo y lo resuelve él (o recarga).
    document.addEventListener('documentoSriRestaurado', (e) => {
        if (!document.getElementById('ret-table-body')) return;
        if (!String(e.detail?.url || '').includes('/retenciones_compras/')) return;
        e.preventDefault();
        window.RET_fetchSearch(1);
    });

    document.addEventListener('DOMContentLoaded', () => {
        initModal();

        // Buscar proveedor
        const provUrl = (typeof BASE_URL !== 'undefined' ? BASE_URL : '') + '/modulos/proveedores/getProveedoresAjax';
        const seleccionarProveedor = (item) => {
            // El documento vinculado tiene que ser del proveedor retenido: si se
            // cambia de proveedor, el vínculo anterior ya no vale.
            if (docVinculado && String(docVinculado.id_proveedor) !== String(item.id)) {
                desvincularDocumento(true);
            }
            document.getElementById('ret_id_proveedor').value = item.id;
            document.getElementById('ret_proveedor_search').value = item.razon_social || item.nombre;
            mostrarInfoProveedor(item);
            document.getElementById('ret_proveedor_dropdown').classList.add('d-none');
            // Pasar el foco al número de documento retenido
            const numDoc = document.getElementById('ret_num_doc_sustento');
            if (numDoc) numDoc.focus();
        };
        busquedaPredictiva('ret_proveedor_search', 'ret_proveedor_dropdown', provUrl, seleccionarProveedor);

        // El proveedor creado desde «nuevo proveedor» queda seleccionado en la retención.
        // Se vuelve a pedir por getProveedoresAjax para traer los mismos campos que la búsqueda.
        document.addEventListener('proveedorGuardado', async (e) => {
            const res = e.detail;
            if (!res || !res.ok || res.nuevo !== true || !res.data) return;
            const idNuevo = res.id || res.data.id;
            if (!idNuevo) return;
            if (!document.getElementById('modalRetencion')?.classList.contains('show')) return;
            if (document.getElementById('ret_proveedor_search')?.disabled) return;

            const termino = String(res.data.identificacion || res.data.razon_social || '').trim();
            if (!termino) return;
            try {
                const resp = await fetch(`${provUrl}?q=${encodeURIComponent(termino)}`);
                const json = await resp.json();
                const p = (json.data || []).find(x => String(x.id) === String(idNuevo));
                if (p) seleccionarProveedor(p);
            } catch (err) {
                console.error('Error al recuperar el proveedor recién creado:', err);
            }
        });

        // Aplicar máscara al número de documento
        const numDocInput = document.getElementById('ret_num_doc_sustento');
        if (numDocInput) {
            // Hasta 9 dígitos sin guiones se dejan tal cual (es el secuencial): al salir
            // del campo se completa como 001-001-secuencial. Antes "1311" quedaba "131-1".
            numDocInput.addEventListener('input', (e) => {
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

            numDocInput.addEventListener('blur', (e) => {
                let parts = e.target.value.split('-');
                if (parts.length === 1 && parts[0].length > 0) {
                    // Si solo escribió números sin guiones
                    let v = parts[0];
                    if (v.length <= 9) {
                        e.target.value = `001-001-${v.padStart(9, '0')}`;
                    }
                } else if (parts.length === 3) {
                    let p1 = parts[0].padStart(3, '0');
                    let p2 = parts[1].padStart(3, '0');
                    let p3 = parts[2].padStart(9, '0');
                    e.target.value = `${p1}-${p2}-${p3}`;
                }
            });

            initBuscadorDocumento(numDocInput);
        }



        // Totales del documento sustento escritos a mano: se marcan para que el
        // autollenado desde las líneas no los pise (ver autollenarDocSustento).
        ['ret_doc_subtotal', 'ret_doc_iva'].forEach((id) => {
            const el = document.getElementById(id);
            if (el) el.addEventListener('input', () => { el.dataset.editado = '1'; });
        });

        // Buscar input
        const buscarEl = document.getElementById('buscarRet');
        if (buscarEl) {
            buscarEl.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') { e.preventDefault(); RET_fetchSearch(1); }
            });
        }

        // Recargar el asiento contable al abrir su pestaña
        const tabAsientoBtn = document.getElementById('tab-ret-asiento-btn');
        if (tabAsientoBtn) {
            tabAsientoBtn.addEventListener('shown.bs.tab', () => cargarAsientoContable(retIdActual));
        }
    });

    function initModal() {
        const el = document.getElementById('modalRetencion');
        if (el && typeof bootstrap !== 'undefined' && !modalRet) {
            modalRet = new bootstrap.Modal(el);
        }
    }

    // ── LISTADO ──────────────────────────────────────────────────────────────────

    window.RET_cambiarPagina = (page) => window.RET_fetchSearch(page);

    window.RET_ordenar = (col) => {
        currentDir  = (currentSort === col && currentDir === 'ASC') ? 'DESC' : 'ASC';
        currentSort = col;
        if (typeof window.guardarOrdenacionVista === 'function') {
            window.guardarOrdenacionVista('retenciones_compras', currentSort, currentDir);
        }
        window.RET_fetchSearch(1);
    };

    window.RET_fetchSearch = async (page = 1) => {
        const buscar = (document.getElementById('buscarRet') || {}).value || '';
        const url = `${BASE}/searchAjax?b=${encodeURIComponent(buscar)}&page=${page}&sort=${currentSort}&dir=${currentDir}`;
        // Mismo indicador que el buscador (FiltrosModal): la tabla se atenúa mientras
        // carga, también al paginar y ordenar, que llaman a esta función directo.
        const tbody = document.getElementById('ret-table-body');
        // Incluido desde Compras o Liquidaciones no hay listado de retenciones que refrescar.
        if (!tbody) return;
        tbody.classList.add('fm-cargando-target');
        try {
            const res  = await fetch(url);
            const data = await res.json();
            if (data.ok) {
                document.getElementById('ret-table-body').innerHTML    = data.rows;
                document.getElementById('ret-pagination').innerHTML    = data.pagination;
                document.getElementById('ret-pagination-info').textContent = data.info;
            }
        } catch (e) {
            console.error('Error buscando retenciones:', e);
        } finally {
            if (tbody) tbody.classList.remove('fm-cargando-target');
        }
    };

    // ── MODAL — ABRIR ─────────────────────────────────────────────────────────────

    window.RET_abrirModalNuevo = () => {
        initModal();
        retIdActual = 0;
        retBloquearSecuencial = false; // nueva retención: permitir carga del consecutivo
        lineasData  = [];
        resetForm();
        setTitulo('Nueva Retención en Compras', true);
        toggleBotones(false);
        RET_cargarSecuencial();

        // Cargar el catálogo de sustento filtrado por el tipo de documento por defecto
        const tipoDefault = (document.getElementById('ret_tipo_doc_sustento') || {}).value || '01';
        window.RET_filtrarSustentos(tipoDefault);

        // Iniciar con una línea lista para capturar la retención
        if (typeof window.RET_agregarLinea === 'function') window.RET_agregarLinea();
        
        // Fecha actual por defecto (Local)
        const d = new Date();
        const hoy = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        
        const fEmision = document.getElementById('ret_fecha_emision');
        const fDoc = document.getElementById('ret_fecha_emision_doc_sustento');
        if (fEmision) fEmision.value = hoy;
        if (fDoc) fDoc.value = hoy;

        window.RET_actualizarPeriodoFiscal(hoy);
        limpiarSriTab();
        cargarAsientoContable(0);

        calcTotales();
        modalRet && modalRet.show();
        if (typeof window.aplicarFavoritosModal === 'function') {
            window.aplicarFavoritosModal('#modalRetencion');
            // Recargar el consecutivo según la serie favorita aplicada
            RET_cargarSecuencial();
        }

        // Foco inicial en el buscador de proveedor
        setTimeout(() => {
            const p = document.getElementById('ret_proveedor_search');
            if (p) p.focus();
        }, 400);
    };

    window.RET_abrirModal = async (row) => {
        initModal();
        resetForm();
        const data = JSON.parse(row.dataset.row);
        retIdActual = data.id;
        // Bloquear la carga del secuencial mientras se cargan los datos guardados.
        retBloquearSecuencial = true;

        try {
            const res  = await fetch(`${BASE}/getByIdAjax?id=${data.id}`);
            const resp = await res.json();
            if (!resp.ok) { mostrarAlerta(resp.mensaje || 'Error al cargar retención', 'danger'); return; }

            const cab    = resp.cabecera;
            const lineas = resp.lineas || [];

            cargarCabecera(cab);
            // Retención existente: sin aviso de números omitidos (solo aplica a una nueva).
            // `sri_porcentaje` es la tarifa del catálogo (viene del JOIN de getDetalle):
            // si está definida, el porcentaje de esa línea no se puede cambiar. Sin
            // enlace al catálogo queda editable y el servidor lo comprueba al guardar.
            lineasData = lineas.map(l => ({
                ...l,
                porcentaje_fijo: parseFloat(l.sri_porcentaje || 0) > 0,
            }));
            renderLineas();
            calcTotales();

            setTitulo(`Retención ${cab.establecimiento}-${cab.punto_emision}-${cab.secuencial}`, false);

            const esEditable = cab.estado === 'borrador';
            toggleBotones(true, esEditable, cab);
            cargarSriTab(cab);
            cargarAsientoContable(retIdActual);

            window.RET_ID_ACTIVO = retIdActual;

            modalRet && modalRet.show();
            if (typeof window.aplicarFavoritosModal === 'function') window.aplicarFavoritosModal('#modalRetencion');
        } catch (e) {
            console.error(e);
            mostrarAlerta('Error al cargar datos de la retención.', 'danger');
        } finally {
            // Liberar el bloqueo: a partir de aquí, cambiar la serie recarga el
            // siguiente consecutivo con normalidad (igual que factura de venta).
            retBloquearSecuencial = false;
        }
    };

    // ── MODAL — GUARDAR ─────────────────────────────────────────────────────────

    window.RET_guardar = async () => {
        if (lineasData.length === 0) {
            mostrarAlerta('Debe agregar al menos una línea de retención.', 'warning');
            return;
        }
        // Código escrito a mano (sin elegirlo del buscador) que repite otra línea.
        for (let i = 0; i < lineasData.length; i++) {
            const j = retLineaConCodigo(lineasData[i].codigo_retencion, lineasData[i].codigo_impuesto, i);
            if (j >= 0 && j < i) {
                mostrarAlerta(`Línea ${i + 1}: el código de retención ${lineasData[i].codigo_retencion} ya está en la línea ${j + 1}. No se puede ingresar el mismo código más de una vez.`, 'warning');
                return;
            }
        }

        // El período fiscal es el mes de la fecha de emisión y el servidor lo exige
        // así. Se recalcula aquí porque el campo es readonly: si viene desfasado de
        // una retención antigua, el usuario no tendría cómo corregirlo a mano.
        window.RET_actualizarPeriodoFiscal(document.getElementById('ret_fecha_emision')?.value || '');

        const payload = recopilarFormulario();

        if (!payload.id_proveedor) {
            mostrarAlerta('Debe seleccionar el proveedor (sujeto retenido).', 'warning');
            document.getElementById('ret_proveedor_search')?.focus();
            return;
        }

        if (!payload.num_doc_sustento) {
            mostrarAlerta('Ingrese el número del documento retenido.', 'warning');
            document.getElementById('ret_num_doc_sustento')?.focus();
            return;
        }

        if (!payload.fecha_emision) {
            mostrarAlerta('La fecha de emisión es obligatoria.', 'warning');
            document.getElementById('ret_fecha_emision')?.focus();
            return;
        }

        // La retención no puede ser anterior a su documento: eso el SRI lo rechaza y
        // no hay nada que confirmar. El plazo de emisión, en cambio, ya no se
        // comprueba aquí: lo evalúa el servidor en días hábiles y llega como
        // advertencia a confirmar (ver el bloque requiere_confirmacion más abajo).
        if (payload.fecha_emision && payload.fecha_emision_doc_sustento) {
            const fRet = new Date(payload.fecha_emision + 'T00:00:00');
            const fDoc = new Date(payload.fecha_emision_doc_sustento + 'T00:00:00');

            if (fRet < fDoc) {
                mostrarAlerta('La fecha de la retención no puede ser anterior a la del documento retenido.', 'warning');
                document.getElementById('ret_fecha_emision_doc_sustento')?.focus();
                return;
            }
        }

        // Documento sustento no registrado (captura manual): exigir sus totales,
        // necesarios para el XML 2.0.0 (totalSinImpuestos / importeTotal).
        const vinculado = payload.id_compra || payload.id_liquidacion;
        if (!vinculado) {
            const subSustento   = parseFloat(payload.doc_sustento_subtotal || 0) || 0;
            const totalSustento  = parseFloat(payload.doc_sustento_total || 0) || 0;
            if (subSustento <= 0 && totalSustento <= 0) {
                mostrarAlerta('El documento sustento no está registrado: ingrese sus totales (Subtotal e IVA) en la tarjeta "Documento sustento".', 'warning');
                document.getElementById('ret_doc_subtotal')?.focus();
                return;
            }
        }
        const url  = `${BASE}/guardarAjax`;

        const btn = document.getElementById('ret-btn-guardar');
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Guardando...'; }

        try {
            let data = await enviarRetencion(url, payload);

            // Segundo nivel de validación: la retención es guardable, pero el
            // servidor encontró reparos tributarios (plazo de emisión, porcentaje
            // fuera del catálogo, base bajo el mínimo…). No se guardó nada: se
            // reenvía solo si el usuario los acepta uno a uno en el diálogo.
            if (!data.ok && data.requiere_confirmacion) {
                const aceptado = await confirmarAdvertencias(data.advertencias || []);
                if (!aceptado) {
                    mostrarAlerta('La retención no se guardó.', 'warning');
                    return;
                }
                data = await enviarRetencion(url, { ...payload, confirmar_advertencias: 1 });
            }

            if (data.ok) {
                mostrarAlerta(data.mensaje, 'success');
                const idPrevio   = parseInt(retIdActual) || 0;
                const idGuardado = parseInt(data.id) || idPrevio;
                retIdActual = idGuardado;

                // NO se cierra el modal: el usuario lo cierra a mano (para corregir
                // fecha y reenviar al SRI sin reabrir).
                // Refrescar listado principal si existe.
                if (typeof RET_fetchSearch === 'function') setTimeout(() => RET_fetchSearch(1), 300);

                // Refrescar listado en el modal de compras si existe la función global.
                if (typeof window.CMG_cargarRetencionesCompra === 'function') {
                    setTimeout(() => window.CMG_cargarRetencionesCompra(), 400);
                }
                // Ídem en el modal de Liquidaciones de compra.
                if (typeof window.LC_cargarRetencionesCompra === 'function') {
                    setTimeout(() => window.LC_cargarRetencionesCompra(), 400);
                }

                // Recargar la retención guardada dentro del modal (modo edición).
                if (idGuardado > 0 && typeof window.RET_abrirModal === 'function') {
                    window.RET_abrirModal({ dataset: { row: JSON.stringify({ id: idGuardado }) } });
                }
            } else {
                // Los errores de validación pueden traer varios reparos encadenados:
                // en un toast de tres segundos no se alcanzan a leer.
                mostrarError(data.mensaje || 'Error al guardar.');
            }
        } catch (e) {
            mostrarAlerta('Error de red al guardar.', 'danger');
        } finally {
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-floppy-disk me-1"></i>Guardar'; }
        }
    };

    // ── MODAL — ELIMINAR / ANULAR ────────────────────────────────────────────────

    window.RET_eliminar = async () => {
        if (!retIdActual) return;
        const esForzado = !!window.RET_ES_SUPERADMIN && !['borrador', 'no_autorizada'].includes(retEstadoActual);
        const ok = await confirmar(
            '¿Eliminar esta retención?',
            esForzado
                ? `Esta retención está "${retEstadoActual}", no en borrador. Como superadmin puedes eliminarla igual: se revertirán el asiento contable y los casilleros de IVA, y podrás volver a cargarla. En el SRI no se anula nada. No se puede deshacer.`
                : 'Esta acción no se puede deshacer.'
        );
        if (!ok) return;

        try {
            const res  = await fetch(`${BASE}/eliminarAjax`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `id=${retIdActual}`,
            });
            const data = await res.json();
            if (data.ok) {
                mostrarAlerta(data.mensaje, 'success');
                modalRet && modalRet.hide();
                setTimeout(() => RET_fetchSearch(1), 400);
            } else {
                mostrarAlerta(data.mensaje, 'danger');
            }
        } catch (e) {
            mostrarAlerta('Error al eliminar.', 'danger');
        }
    };

    /** Impuesto normalizado (mismo criterio que RetencionCompraRules::normalizarImpuesto). */
    function retImpuestoNorm(imp) {
        const c = String(imp ?? '').trim().toUpperCase();
        if (c === '1' || c === 'RENTA') return 'RENTA';
        if (c === '2' || c === 'IVA') return 'IVA';
        if (c === '3' || c === '6' || c === 'ISD') return 'ISD';
        return c;
    }

    /**
     * Índice de otra línea (distinta de `excepto`) con el mismo código de retención del mismo
     * impuesto, o -1. Un mismo número puede existir en IVA y en Renta, por eso va con el impuesto.
     */
    function retLineaConCodigo(codigo, impuesto, excepto) {
        const cod = String(codigo ?? '').trim();
        if (cod === '') return -1;
        const imp = retImpuestoNorm(impuesto);
        return lineasData.findIndex((l, k) => k !== excepto
            && String(l.codigo_retencion ?? '').trim() === cod
            && retImpuestoNorm(l.codigo_impuesto) === imp);
    }

    function retFechaLimiteAnulacion(fechaEmision) {
        const [y, m] = fechaEmision.split('-').map(Number);
        const mesLimite  = m === 12 ? 0 : m;
        const anioLimite = m === 12 ? y + 1 : y;
        let limite = new Date(anioLimite, mesLimite, 7);
        if (limite.getDay() === 6) limite.setDate(9); // sábado → lunes
        if (limite.getDay() === 0) limite.setDate(8); // domingo → lunes
        return limite;
    }

    window.RET_anular = async () => {
        if (!retIdActual) return;

        // ── ¿Se anula también en el SRI? (public/js/anulacion-sri.js) ──
        // Va primero: si el SRI todavía la tiene autorizada, la anulación empieza allá.
        if (window.CMG_AnulacionSri) {
            const rSri = await CMG_AnulacionSri.intentar({
                urlBase: BASE, id: retIdActual, modal: 'modalRetencion',
                nombre: 'la retención', boton: 'ret-btn-anular',
                alFallar: () => retCargarAnulacionSri()
            });
            if (rSri === 'anulada') {
                RET_fetchSearch(1);
                window.RET_abrirModal({ dataset: { row: JSON.stringify({ id: retIdActual }) } });
            }
            if (rSri !== 'solo_sistema') return;
            // solo_sistema: borrador, pruebas o ya anulada en el portal → como siempre.
        }

        // Igual que Facturas de Venta: el plazo es normativa SRI, así que solo el superadmin
        // (nivel 3) puede saltárselo; se le avisa qué omite y debe dejar el motivo, que queda
        // en la auditoría de la anulación. Para el resto sigue bloqueando.
        const infraccionesNormativa = [];

        // ── Regla: Plazo del día 7 del mes siguiente ─────────────────────────
        if (window.RET_FECHA_EMISION) {
            const hoy = new Date();
            hoy.setHours(0, 0, 0, 0);
            const limiteAnulacion = retFechaLimiteAnulacion(window.RET_FECHA_EMISION);
            limiteAnulacion.setHours(23, 59, 59, 999);

            if (hoy > limiteAnulacion) {
                const fmtLimite = limiteAnulacion.toLocaleDateString('es-EC', { day: '2-digit', month: '2-digit', year: 'numeric' });
                if (!window.RET_ES_SUPERADMIN) {
                    await Swal.fire({
                        icon: 'error',
                        title: 'Fuera de las reglas de anulación',
                        html: `El plazo para anular esta retención venció el <strong>${fmtLimite}</strong>.<br>
                               <small class="text-muted">El SRI permite anular hasta el día 7 del mes siguiente a la emisión<br>
                               (o el siguiente día hábil si cae en fin de semana).</small>
                               <div class="mt-2">Fuera de plazo solo un <strong>superadministrador</strong> puede anularla.</div>`,
                        confirmButtonText: 'Entendido',
                        confirmButtonColor: '#dc3545'
                    });
                    return;
                }
                infraccionesNormativa.push(`El plazo del SRI para anular venció el <strong>${fmtLimite}</strong> (día 7 del mes siguiente a la emisión).`);
            }
        }

        const avisoNormativa = infraccionesNormativa.length
            ? `<div class="alert alert-danger text-start small mb-3">
                   <strong><i class="bi bi-exclamation-triangle-fill me-1"></i>Como superadmin estás omitiendo estas restricciones de normativa SRI:</strong>
                   <ul class="mb-0 mt-1">${infraccionesNormativa.map(t => `<li>${t}</li>`).join('')}</ul>
               </div>`
            : '';

        const fueraDeReglas = infraccionesNormativa.length > 0;
        const swalAnularOpts = {
            title: fueraDeReglas ? 'Anulación fuera de las reglas del SRI' : '¿Anular esta retención?',
            html: avisoNormativa + (fueraDeReglas
                ? 'Está anulando esta retención <strong>fuera de las reglas de anulación permitidas</strong>. Esta acción anulará el comprobante y no se podrá reactivar.'
                : 'Esta acción anulará el comprobante. No se podrá reactivar.'),
            icon: fueraDeReglas ? 'error' : 'warning',
            showCancelButton: true,
            confirmButtonColor: '#f59e0b',
            cancelButtonColor: '#6c757d',
            confirmButtonText: fueraDeReglas
                ? '<i class="bi bi-slash-circle me-2"></i>Sí, anular fuera de las reglas'
                : '<i class="bi bi-slash-circle me-2"></i>Sí, anular',
            cancelButtonText: 'Cancelar',
            reverseButtons: true
        };
        if (infraccionesNormativa.length) {
            swalAnularOpts.input = 'text';
            swalAnularOpts.inputLabel = 'Motivo de la excepción (queda en la auditoría)';
            swalAnularOpts.inputPlaceholder = 'Ej: Solicitado por el proveedor';
            swalAnularOpts.inputValidator = (v) => (!v || !v.trim()) ? 'Debes indicar el motivo de la excepción.' : undefined;
        }

        const result = await Swal.fire(swalAnularOpts);

        if (!result.isConfirmed) return;
        const motivoExcepcion = infraccionesNormativa.length ? (result.value || '').trim() : '';

        const btn = document.getElementById('ret-btn-anular');
        const btnOrigHtml = btn?.innerHTML;
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Anulando...'; }

        // Progreso mientras se verifica el estado en el SRI y se anula (igual que factura)
        Swal.fire({
            title: 'Procesando anulación...',
            html: 'Estamos <strong>verificando el estado en el SRI</strong> y anulando el comprobante.<br>Esto puede tardar unos segundos, por favor espere.',
            allowOutsideClick: false,
            allowEscapeKey: false,
            didOpen: () => { Swal.showLoading(); }
        });

        try {
            const res = await fetch(`${BASE}/anularAjax`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ id: retIdActual, observacion_excepcion: motivoExcepcion }).toString(),
            });
            const data = await res.json();
            if (data.ok) {
                await Swal.fire((fueraDeReglas || data.fuera_de_reglas)
                    ? { icon: 'warning', title: 'Retención anulada fuera de las reglas', text: data.mensaje || 'La retención fue anulada como excepción del superadministrador.', confirmButtonText: 'Entendido' }
                    : { icon: 'success', title: 'Retención anulada', text: data.mensaje || 'La retención fue anulada.', timer: 2200, showConfirmButton: false });
                RET_fetchSearch(1);
                const row = { dataset: { row: JSON.stringify({ id: retIdActual }) } };
                window.RET_abrirModal(row);
            } else {
                await Swal.fire({ icon: 'error', title: 'No se pudo anular', text: data.mensaje || 'No se pudo anular la retención.', confirmButtonColor: '#dc3545' });
            }
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error', text: 'Error al anular la retención.' });
        } finally {
            if (btn) { btn.disabled = false; btn.innerHTML = btnOrigHtml; }
        }
    };

    // ── ENVIAR AL SRI ────────────────────────────────────────────────────────────

    window.RET_enviarSRI = async () => {
        if (!retIdActual) return;
        // Números anteriores de la serie sin autorizar: se avisa antes de enviar (app.js).
        if (!(await CMG_confirmarSecuencialesAnteriores('modulos/retenciones_compras', retIdActual))) return;

        // Confirmación (mismo mensaje que factura de venta)
        const confirmar = await Swal.fire({
            icon: 'question',
            title: 'Enviar al SRI',
            html: 'Se firmará el comprobante con el certificado de la empresa y se enviará al SRI para su autorización.<br><small class="text-muted">Este proceso puede tardar unos segundos.</small>',
            showCancelButton: true,
            confirmButtonText: '<i class="fa-solid fa-cloud-arrow-up me-1"></i> Enviar',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#0d6efd',
        });
        if (!confirmar.isConfirmed) return;

        // Progreso (bloqueante) — "Enviando al SRI..."
        CMG_sriEsperando(); // cuenta regresiva del tiempo máximo + "Seguir en segundo plano" (app.js)

        const btn = document.getElementById('ret-btn-sri');
        if (btn) btn.disabled = true;

        try {
            const res  = await fetch(`${BASE}/autorizarSRIAjax`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `id=${retIdActual}`,
            });
            const data = await res.json();

            if (data.ok) {
                await Swal.fire({
                    icon: 'success',
                    title: 'Autorizado',
                    text: 'Comprobante autorizado por el SRI.',
                    confirmButtonColor: '#0d6efd',
                });
            } else {
                // Mostrar el detalle real devuelto por el SRI (tipo / mensaje / info)
                let errHtml = `<p class="text-danger">${data.mensaje || 'Error al enviar.'}</p>`;
                if (data.errores?.length) {
                    errHtml += '<ul class="text-start small mt-2">';
                    data.errores.forEach(e => {
                        errHtml += `<li><strong>[${e.tipo || 'ERROR'}]</strong> ${e.mensaje || ''}`;
                        if (e.info) errHtml += `<br><small class="text-muted">${e.info}</small>`;
                        errHtml += '</li>';
                    });
                    errHtml += '</ul>';
                }
                await Swal.fire({
                    icon: 'error',
                    title: 'No autorizada',
                    html: errHtml,
                    confirmButtonColor: '#dc3545',
                });
            }

            // Recargar datos del modal y del listado
            const row = { dataset: { row: JSON.stringify({ id: retIdActual }) } };
            window.RET_abrirModal(row);
            RET_fetchSearch(1);
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo conectar con el servidor.' });
        } finally {
            if (btn) btn.disabled = false;
        }
    };

    // ── EXPORTAR ─────────────────────────────────────────────────────────────────

    window.RET_exportarPdf = () => {
        if (!retIdActual) return;
        // Pregunta Imprimir / Descargar / Ver (piloto; ver CMG_pdfDocumento en app.js).
        CMG_pdfDocumento(`${BASE}/exportPdfDoc?id=${retIdActual}`, { archivo: 'retencion.pdf' });
    };

    window.RET_exportarXml = () => {
        if (!retIdActual) return;
        CMG_descargar(`${BASE}/exportXmlDoc?id=${retIdActual}`);
    };

    window.RET_exportarExcel = () => {
        if (!retIdActual) return;
        CMG_descargar(`${BASE}/exportExcelDoc?id=${retIdActual}`);
    };

    window.RET_enviarPorCorreo = async () => {
        const id = parseInt(retIdActual) || 0;
        if (!id) return;

        // Correo actual del proveedor mostrado en la interfaz
        const mailLbl = document.getElementById('ret_lbl_proveedor_email');
        const correoActual = (mailLbl && mailLbl.textContent && mailLbl.textContent !== '—') ? mailLbl.textContent.trim() : '';

        const { value: correos, isConfirmed } = await Swal.fire({
            title: 'Enviar por correo',
            input: 'text',
            inputLabel: 'Correos electrónicos (separados por coma o espacio)',
            inputValue: correoActual,
            target: document.getElementById('modalRetencion'),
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
            target: document.getElementById('modalRetencion'),
            didOpen: () => { Swal.showLoading(); }
        });

        try {
            const fd = new FormData();
            fd.append('id', id);
            fd.append('correos', correos);

            const resp = await fetch(`${BASE}/reenviarCorreoAjax`, { method: 'POST', body: fd });
            const textResponse = await resp.text();

            let json;
            try {
                json = JSON.parse(textResponse);
            } catch (err) {
                console.error('RAW RESPONSE:', textResponse);
                Swal.fire({
                    icon: 'error', title: 'Respuesta inválida',
                    html: '<pre style="text-align:left; max-height:200px; overflow:auto;">' + textResponse.substring(0, 500) + '</pre>',
                    target: document.getElementById('modalRetencion')
                });
                return;
            }

            if (json.ok) {
                Swal.fire({ icon: 'success', title: '¡Enviado!', text: json.mensaje, timer: 2500, showConfirmButton: false });
                if (typeof RET_fetchSearch === 'function') RET_fetchSearch(1);
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: json.mensaje || 'No se pudo enviar el correo.' });
            }
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error', text: 'Error de conexión al enviar el correo.' });
        }
    };

    // ── LÍNEAS DE RETENCIÓN ───────────────────────────────────────────────────────

    window.RET_agregarLinea = () => {
        let baseSugerida = '';
        const formEl = document.getElementById('formRetencion');
        if (formEl && formEl.dataset.compraSubtotal) {
            baseSugerida = formEl.dataset.compraSubtotal;
        }

        lineasData.push({
            codigo_impuesto:    '1',
            id_retencion_sri:   '',
            codigo_retencion:   '',
            concepto:           '',
            base_imponible:     baseSugerida,
            porcentaje_retener: '',
            valor_retenido:     0,
            porcentaje_fijo:    false,
        });
        renderLineas();
        const tbody = document.getElementById('ret_lineas_body');
        const lastRow = tbody && tbody.querySelector('tr:last-child');
        lastRow && lastRow.querySelector('select')?.focus();
    };

    window.RET_eliminarLinea = (idx) => {
        lineasData.splice(idx, 1);
        renderLineas();
        calcTotales();
        autollenarDocSustento();
    };

    let searchTimer;
    window.RET_onLineCambio = (idx, campo, valor) => {
        if (!lineasData[idx]) return;
        lineasData[idx][campo] = valor;

        // Reescribir el código o el concepto a mano deshace la elección del catálogo:
        // el porcentaje vuelve a ser editable hasta que se elija otro código de la
        // lista, que es quien decide si la tarifa es fija o variable.
        if (campo === 'codigo_retencion' || campo === 'concepto') {
            lineasData[idx].porcentaje_fijo  = false;
            lineasData[idx].id_retencion_sri = '';
        }

        // El catálogo SRI se puede buscar desde cualquiera de las tres columnas
        // (código, concepto o porcentaje); el backend busca en todas las columnas.
        const CAMPO_BUSQUEDA = {
            codigo_retencion:   'codigo',
            concepto:           'concepto',
            porcentaje_retener: 'porcentaje',
        };
        if (CAMPO_BUSQUEDA[campo]) {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => {
                window.RET_buscarCodigoSri(idx, CAMPO_BUSQUEDA[campo]);
            }, 300);
        }

        if (campo === 'codigo_impuesto') {
            const formEl = document.getElementById('formRetencion');
            if (formEl) {
                const subtotalNeto = parseFloat(formEl.dataset.compraSubtotal || 0);
                const totalIva     = parseFloat(formEl.dataset.compraIva || 0);
                if (valor == '1' && subtotalNeto > 0) lineasData[idx].base_imponible = subtotalNeto;
                else if (valor == '2' && totalIva > 0) lineasData[idx].base_imponible = totalIva;
            }
            renderLineas();
        }

        if (campo === 'base_imponible' || campo === 'porcentaje_retener') {
            const base = parseFloat(lineasData[idx]['base_imponible'] || 0);
            const pct  = parseFloat(lineasData[idx]['porcentaje_retener'] || 0);
            lineasData[idx]['valor_retenido'] = Math.round(base * pct / 100 * 100) / 100;
            const tr = document.getElementById('ret_lineas_body').querySelectorAll('tr')[idx];
            if (tr) {
                const valEl = tr.querySelector('.ret-val-retenido');
                if (valEl) valEl.textContent = '$' + lineasData[idx]['valor_retenido'].toFixed(2);
            }
        }

        calcTotales();
        if (campo === 'base_imponible' || campo === 'codigo_impuesto') autollenarDocSustento();
    };

    // Campo de la línea que alimenta la búsqueda, según la columna desde la que se dispara
    const CAMPO_POR_TIPO_BUSQUEDA = {
        codigo:     'codigo_retencion',
        concepto:   'concepto',
        porcentaje: 'porcentaje_retener',
    };

    window.RET_buscarCodigoSri = async (idx, tipoBusqueda) => {
        const campo = CAMPO_POR_TIPO_BUSQUEDA[tipoBusqueda] || 'codigo_retencion';
        const q = String(lineasData[idx]?.[campo] ?? '');
        const fEmision = document.getElementById('ret_fecha_emision').value || '';
        const url = `${BASE}/getRetencionesSriAjax?q=${encodeURIComponent(q)}&fecha=${fEmision}`
            + `&campo=${encodeURIComponent(tipoBusqueda)}`;
        try {
            const res  = await fetch(url);
            const data = await res.json();
            // Códigos que coinciden pero no están vigentes a la fecha de emisión
            // (columnas Desde/Hasta del catálogo). Se avisa siempre: si no, la lista
            // parece incompleta —o vacía— sin explicar por qué.
            const avisoVigencia = (data.ok && data.fuera_vigencia > 0)
                ? `${data.fuera_vigencia} código(s) más coinciden, pero no están vigentes al `
                  + `${fmtFechaCorta(fEmision)} (Configuración → Retenciones SRI).`
                : '';

            if (data.ok && data.data.length > 0) {
                mostrarDropdownCodigos(idx, data.data, tipoBusqueda, avisoVigencia);
            } else if (avisoVigencia) {
                mostrarAvisoCodigos(idx, tipoBusqueda, avisoVigencia);
            } else {
                // Sin coincidencias: cerrar la lista anterior para no dejarla desfasada
                document.querySelector('.ret-cod-dropdown')?.remove();
            }
        } catch (e) {
            console.error(e);
        }
    };

    // Fecha ISO (aaaa-mm-dd) → dd-mm-aaaa, para los mensajes al usuario
    function fmtFechaCorta(iso) {
        const m = String(iso || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
        return m ? `${m[3]}-${m[2]}-${m[1]}` : (iso || '');
    }

    /**
     * Crea el panel flotante bajo el input de la columna desde la que se buscó
     * (1=código, 2=concepto, 5=% retención) y devuelve {drop, input}.
     */
    function crearPanelCodigos(idx, tipoBusqueda) {
        const tr = document.getElementById('ret_lineas_body').querySelectorAll('tr')[idx];
        if (!tr) return null;

        const COLUMNA_POR_TIPO = { codigo: 1, concepto: 2, porcentaje: 5 };
        const nCol = COLUMNA_POR_TIPO[tipoBusqueda] || 1;
        const input = tr.querySelector(`td:nth-child(${nCol}) input`);
        if (!input) return null;

        // Eliminar panel previo si existe
        document.querySelector('.ret-cod-dropdown')?.remove();

        const drop = document.createElement('div');
        drop.className = 'list-group shadow position-fixed ret-cod-dropdown';

        // Calcular posición
        const rect = input.getBoundingClientRect();
        drop.style.cssText = `
            z-index: 10000;
            width: 550px;
            max-height: 250px;
            overflow-y: auto;
            top: ${rect.bottom}px;
            left: ${rect.left}px;
        `;
        document.body.appendChild(drop);

        return { drop, input };
    }

    // Panel informativo (sin opciones que elegir), p. ej. códigos fuera de vigencia
    function mostrarAvisoCodigos(idx, tipoBusqueda, mensaje) {
        const panel = crearPanelCodigos(idx, tipoBusqueda);
        if (!panel) return;
        panel.drop.innerHTML = `<div class="list-group-item small py-2 text-muted">
            <i class="fa-solid fa-triangle-exclamation text-warning me-1"></i>${escHtml(mensaje)}
        </div>`;
        registrarCierrePanel(panel.drop, panel.input);
    }

    function mostrarDropdownCodigos(idx, items, tipoBusqueda, avisoVigencia = '') {
        const panel = crearPanelCodigos(idx, tipoBusqueda);
        if (!panel) return;
        const drop  = panel.drop;
        const input = panel.input;

        drop.innerHTML = '';
        items.forEach(item => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'list-group-item list-group-item-action small py-1';
            const isIva   = (item.impuesto_ret == '2' || String(item.impuesto_ret).toLowerCase().includes('iva'));
            const isIsd   = (item.impuesto_ret == '6' || String(item.impuesto_ret).toLowerCase().includes('isd'));
            const labelImp = isIva ? `IVA (${item.impuesto_ret})` : (isIsd ? `ISD (${item.impuesto_ret})` : `RENTA (${item.impuesto_ret})`);
            btn.innerHTML = `<div class="d-flex justify-content-between">
                <span><strong>${item.codigo_sri || item.codigo_ret}</strong> — ${item.concepto_ret}</span>
                <span class="badge bg-light text-dark border ms-2">${labelImp} — ${item.porcentaje_ret}%</span>
            </div>`;
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                // El mismo código (del mismo impuesto) no puede ir en dos líneas; el servidor
                // también lo rechaza al guardar (RetencionCompraRules::validarLineas).
                const repetida = retLineaConCodigo(item.codigo_sri || item.codigo_ret, item.impuesto_ret, idx);
                if (repetida >= 0) {
                    drop.remove();
                    Swal.fire({
                        icon: 'warning',
                        title: 'Código repetido',
                        html: `El código <strong>${escHtml(item.codigo_sri || item.codigo_ret)}</strong> ya está en la línea ${repetida + 1}.<br>
                               <small class="text-muted">No se puede ingresar el mismo código de retención más de una vez; sume las bases en esa línea.</small>`,
                        confirmButtonText: 'Entendido',
                    });
                    return;
                }
                lineasData[idx].codigo_retencion   = item.codigo_sri || item.codigo_ret;   // renta: código ATS (ficha técnica)
                lineasData[idx].concepto           = item.concepto_ret;
                lineasData[idx].porcentaje_retener = item.porcentaje_ret;
                lineasData[idx].codigo_impuesto    = item.impuesto_ret;
                lineasData[idx].id_retencion_sri   = item.id;
                // El catálogo manda: con una tarifa definida el porcentaje queda fijo;
                // con 0 el concepto es de porcentaje variable (dividendos, pagos al
                // exterior según convenio) y se escribe el que corresponda al caso.
                lineasData[idx].porcentaje_fijo    = parseFloat(item.porcentaje_ret || 0) > 0;
                
                // Sugerir base imponible si existe contexto de compra
                const formEl = document.getElementById('formRetencion');
                if (formEl) {
                    const subtotalNeto = parseFloat(formEl.dataset.compraSubtotal || 0);
                    const totalIva     = parseFloat(formEl.dataset.compraIva || 0);
                    
                    const isRenta = (item.impuesto_ret == '1' || String(item.impuesto_ret).toLowerCase().includes('renta'));
                    const isIva   = (item.impuesto_ret == '2' || String(item.impuesto_ret).toLowerCase().includes('iva'));

                    if (isRenta && subtotalNeto > 0) {
                        lineasData[idx].base_imponible = subtotalNeto;
                    } else if (isIva && totalIva > 0) {
                        lineasData[idx].base_imponible = totalIva;
                    }
                }
                
                const base = parseFloat(lineasData[idx].base_imponible || 0);
                const pct  = parseFloat(lineasData[idx].porcentaje_retener || 0);
                lineasData[idx].valor_retenido = Math.round(base * pct / 100 * 100) / 100;

                renderLineas();
                calcTotales();
                drop.remove();

                // Mover foco a base imponible
                setTimeout(() => {
                    const row = document.getElementById('ret_lineas_body').querySelectorAll('tr')[idx];
                    if (row) {
                        const inputBase = row.querySelector('input[oninput*="base_imponible"]');
                        if (inputBase) {
                            inputBase.focus();
                            inputBase.select();
                        }
                    }
                }, 100);
            });
            drop.appendChild(btn);
        });

        if (avisoVigencia) {
            const pie = document.createElement('div');
            pie.className = 'list-group-item small py-1 text-muted bg-light';
            pie.innerHTML = `<i class="fa-solid fa-triangle-exclamation text-warning me-1"></i>${escHtml(avisoVigencia)}`;
            drop.appendChild(pie);
        }

        registrarCierrePanel(drop, input);
    }

    // Cierra el panel al hacer clic fuera o al presionar Escape (útil al teclear el % a mano)
    function registrarCierrePanel(drop, input) {
        const cerrar = () => {
            drop.remove();
            document.removeEventListener('click', closeDrop);
            document.removeEventListener('keydown', closeEsc);
        };
        const closeDrop = (e) => {
            if (!input.contains(e.target) && !drop.contains(e.target)) cerrar();
        };
        const closeEsc = (e) => { if (e.key === 'Escape') cerrar(); };
        setTimeout(() => {
            document.addEventListener('click', closeDrop);
            document.addEventListener('keydown', closeEsc);
        }, 10);
    }

    // Nombre del impuesto a partir del código SRI (1=Renta, 2=IVA, 6=ISD)
    function nombreImpuesto(cod) {
        const c = String(cod || '').toUpperCase();
        if (c === '1' || c === 'RENTA') return 'Renta';
        if (c === '2' || c === 'IVA')   return 'IVA';
        if (c === '6' || c === 'ISD')   return 'ISD';
        return c || '—';
    }

    function renderLineas() {
        const tbody = document.getElementById('ret_lineas_body');
        if (!tbody) return;

        if (lineasData.length === 0) {
            tbody.innerHTML = `<tr id="ret_lineas_empty"><td colspan="7" class="text-center py-4 text-muted">
                <i class="fa-regular fa-file-lines d-block mb-1"></i>Agregue al menos una línea de retención.</td></tr>`;
            return;
        }

        tbody.innerHTML = lineasData.map((l, i) => `
        <tr>
            <!-- Código -->
            <td class="p-0" style="position:relative;">
                <input type="text" class="form-control form-control-sm border-0 bg-transparent"
                       style="padding:0 4px;height:28px;font-size:0.78rem;" placeholder="Código"
                       value="${escHtml(l.codigo_retencion)}"
                       oninput="window.RET_onLineCambio(${i},'codigo_retencion',this.value)"
                       onfocus="window.RET_buscarCodigoSri(${i},'codigo')">
            </td>
            <!-- Concepto -->
            <td class="p-0" style="position:relative;">
                <input type="text" class="form-control form-control-sm border-0 bg-transparent"
                       style="padding:0 4px;height:28px;font-size:0.78rem;" placeholder="Concepto de retención..."
                       value="${escHtml(l.concepto)}"
                       oninput="window.RET_onLineCambio(${i},'concepto',this.value)"
                       onfocus="window.RET_buscarCodigoSri(${i},'concepto')">
            </td>
            <!-- Impuesto -->
            <td class="p-0 align-middle text-center">
                <span class="small fw-bold ${(l.codigo_impuesto == '2' || l.codigo_impuesto == 'IVA') ? 'text-primary' : 'text-success'}">
                    ${nombreImpuesto(l.codigo_impuesto)}
                </span>
            </td>
            <!-- Base Imponible -->
            <td class="p-0">
                <input type="number" class="form-control form-control-sm border-0 bg-transparent text-end fw-bold"
                       style="padding:0 8px;height:28px;font-size:0.85rem;" placeholder="0.00" step="0.01" min="0"
                       value="${parseFloat(l.base_imponible || 0).toFixed(2)}"
                       oninput="window.RET_onLineCambio(${i},'base_imponible',this.value)"
                       onblur="this.value = parseFloat(this.value || 0).toFixed(2)">
            </td>
            <!-- % Retención. Con una tarifa definida en el catálogo el campo queda
                 bloqueado; con 0 (concepto de porcentaje variable) se puede escribir.
                 Mientras no haya código elegido sigue editable, porque desde aquí
                 también se busca en el catálogo por porcentaje. -->
            <td class="p-0">
                <input type="number" class="form-control form-control-sm border-0 text-center${l.porcentaje_fijo ? ' bg-light text-muted' : ' bg-transparent'}"
                       style="padding:0 4px;height:28px;font-size:0.78rem;" placeholder="0" step="0.01" min="0" max="100"
                       value="${l.porcentaje_retener}"
                       ${l.porcentaje_fijo ? 'readonly title="Lo fija el catálogo del SRI para este código. Para cambiarlo, edite el código en Configuración → Retenciones SRI."' : ''}
                       oninput="window.RET_onLineCambio(${i},'porcentaje_retener',this.value)"
                       onfocus="window.RET_buscarCodigoSri(${i},'porcentaje')">
            </td>
            <!-- Valor Retenido -->
            <td class="p-0 text-end">
                <span class="ret-val-retenido small fw-bold text-danger px-2">$${parseFloat(l.valor_retenido || 0).toFixed(2)}</span>
            </td>
            <!-- Acciones -->
            <td class="p-0 text-center">
                <button type="button" class="btn btn-link btn-sm text-danger p-0" onclick="window.RET_eliminarLinea(${i})" title="Eliminar">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </td>
        </tr>`).join('');

        const countEl = document.getElementById('ret_count_items');
        if (countEl) countEl.textContent = lineasData.length;
    }

    // ── TOTALES ──────────────────────────────────────────────────────────────────

    function calcTotales() {
        let totalRenta = 0;
        let totalIva   = 0;
        let totalIsd   = 0;

        lineasData.forEach(l => {
            const valor = parseFloat(l.valor_retenido || 0);
            const codImp = String(l.codigo_impuesto || '');

            if (codImp === '1' || codImp === 'RENTA')           totalRenta += valor;
            else if (codImp === '2' || codImp === 'IVA')        totalIva   += valor;
            else if (codImp === '6' || codImp === 'ISD')        totalIsd   += valor;
            else                                                totalRenta += valor;
        });

        const totalRet = totalRenta + totalIva + totalIsd;

        const set = (id, v) => { 
            const el = document.getElementById(id); 
            if (el) el[el.tagName === 'INPUT' ? 'value' : 'textContent'] = typeof v === 'number' ? v.toFixed(2) : v; 
        };

        set('ret_lbl_renta',   '$' + totalRenta.toFixed(2));
        set('ret_lbl_iva',     '$' + totalIva.toFixed(2));
        set('ret_lbl_isd',     '$' + totalIsd.toFixed(2));
        set('ret_lbl_total',   '$' + totalRet.toFixed(2));

        set('ret_total_renta',    totalRenta.toFixed(2));
        set('ret_total_iva',      totalIva.toFixed(2));
        set('ret_total_isd',      totalIsd.toFixed(2));
        set('ret_total_retenido', totalRet.toFixed(2));
    }

    // Autollena la tarjeta "Documento sustento" desde las líneas cuando el documento
    // NO está vinculado a una compra/liquidación (captura manual): el Subtotal se toma
    // de la base de las líneas de Renta y el IVA de la base de las líneas de IVA.
    function autollenarDocSustento() {
        const idCompra = (document.getElementById('ret_id_compra') || {}).value || '';
        const idLiq    = (document.getElementById('ret_id_liquidacion') || {}).value || '';
        if (idCompra || idLiq) return; // vinculado → los valores vienen del documento

        let subtotal = 0, iva = 0;
        lineasData.forEach(l => {
            const base = parseFloat(l.base_imponible || 0) || 0;
            const cod  = String(l.codigo_impuesto || '').toUpperCase();
            if (cod === '1' || cod === 'RENTA')    subtotal += base;
            else if (cod === '2' || cod === 'IVA') iva += base;
        });

        // Lo que el usuario escribió a mano no se toca: son los totales REALES de la
        // factura y es contra ellos que el servidor comprueba que la base de IVA sea
        // el IVA del documento y no su subtotal. Si se sobrescribieran en cada
        // tecleo, esa comprobación no tendría contra qué contrastar.
        const elSub = document.getElementById('ret_doc_subtotal');
        const elIva = document.getElementById('ret_doc_iva');
        if (elSub && elSub.dataset.editado !== '1') elSub.value = subtotal > 0 ? subtotal.toFixed(2) : '';
        if (elIva && elIva.dataset.editado !== '1') elIva.value = iva > 0 ? iva.toFixed(2) : '';
        if (typeof window.RET_calcTotalSustento === 'function') window.RET_calcTotalSustento();
    }

    // Filtra el catálogo de sustento tributario según el Tipo de Documento
    // (columna tipo_comprobante, igual que en compras).
    window.RET_filtrarSustentos = (tipo, selectedId = null) => {
        const el = document.getElementById('ret_id_sustento_tributario');
        if (!el || !Array.isArray(window.RET_SUSTENTOS)) return;
        tipo = String(tipo || '').padStart(2, '0');
        if (selectedId == null) selectedId = el.value || null; // conservar selección actual

        const opts = window.RET_SUSTENTOS.filter(s => {
            const tipos = String(s.tipo_comprobante || '').split(',').map(t => t.trim());
            return !tipo || tipos.includes(tipo);
        });

        el.innerHTML = '<option value="">-- Seleccione --</option>' + opts.map(s =>
            `<option value="${s.id}" ${String(selectedId) === String(s.id) ? 'selected' : ''}>${escHtml(s.codigo)} - ${escHtml(s.nombre)}</option>`
        ).join('');

        // Si la selección previa ya no aplica, preseleccionar 01 (Crédito Tributario IVA) si existe
        if (!el.value) {
            const cred = opts.find(s => s.codigo === '01');
            if (cred) el.value = cred.id;
        }
    };

    // ── SECUENCIAL ───────────────────────────────────────────────────────────────

    window.RET_cargarSecuencial = async () => {
        const sel = document.getElementById('ret_id_punto_emision');
        if (!sel || !sel.value) return;

        const inputSec = document.getElementById('ret_secuencial');
        if (inputSec) inputSec.placeholder = 'Cargando...';

        const idPuntoPedido = sel.value;
        try {
            const res  = await fetch(`${BASE}/getSecuencialAjax?id_punto_emision=${idPuntoPedido}`);
            const data = await res.json();
            // La serie cambió mientras se pedía este consecutivo (p. ej. se preseleccionó
            // la serie del proveedor): esta respuesta ya no vale, manda la más reciente.
            if (sel.value !== idPuntoPedido) return;
            if (data.ok) {
                if (!retBloquearSecuencial && inputSec) {
                    inputSec.value = data.formateado || String(data.secuencial).padStart(9, '0');
                    
                    // Indicador visual de gap (como en facturación)
                    if (data.es_gap) {
                        inputSec.classList.add('border-warning');
                        inputSec.title = data.detalle || 'Número faltante recuperado';
                    } else {
                        inputSec.classList.remove('border-warning');
                        inputSec.title = data.detalle || 'Siguiente consecutivo';
                    }

                    // Números que el SRI ya tiene recibidos/autorizados de retenciones que se
                    // eliminaron: se saltaron. El superadmin puede restaurar la eliminada.
                }
            }
        } catch (e) {
            console.warn('No se pudo cargar el secuencial:', e);
        }
    };

    // ── PROVEEDOR INFO ────────────────────────────────────────────────────────────

    function mostrarInfoProveedor(item) {
        const el = document.getElementById('ret_proveedor_info');
        if (!el) return;
        
        const lblRuc = document.getElementById('ret_lbl_proveedor_ruc');
        const lblDir = document.getElementById('ret_lbl_proveedor_direccion');
        const lblEmail = document.getElementById('ret_lbl_proveedor_email');

        if (lblRuc) lblRuc.textContent = item.identificacion || item.ruc || '—';
        if (lblDir) lblDir.textContent = item.direccion || '—';
        if (lblEmail) lblEmail.textContent = item.email || item.correo || '—';

        el.classList.remove('d-none');
    }

    /**
     * Fila fija "RUC Proveedor" de la información adicional (Res. NAC-DGERCGC26-00000027),
     * solo lectura. En una retención nueva muestra el valor de configuración, que el
     * servidor congela al crearla (RetencionCompraService::crear); en una guardada, el que
     * quedó en su cabecera. Vacío = esa retención no lo lleva (anterior al cambio o
     * requisito apagado): se oculta, igual que no sale en su XML ni en su PDF.
     */
    function mostrarRucProveedor(valor) {
        const bloque = document.getElementById('ret_info_adicional');
        if (!bloque) return;
        const ruc = String(valor || '').trim();
        const el = document.getElementById('ret_ruc_proveedor_valor');
        if (el) el.textContent = ruc;
        bloque.classList.toggle('d-none', ruc === '');
    }

    window.RET_actualizarPeriodoFiscal = (fecha) => {
        if (!fecha) return;
        const [y, m] = fecha.split('-');
        const el = document.getElementById('ret_periodo_fiscal');
        if (el) el.value = `${m}/${y}`;
    };

    // Solo definir un fallback si el modal compartido de proveedores no cargó su
    // propia función (proveedores_modal.js define window.PROV_abrirModalCrear /
    // window.abrirModalProveedorCrear). No sobrescribir esa función correcta.
    if (typeof window.abrirModalProveedorCrear !== 'function') {
        window.abrirModalProveedorCrear = () => {
            if (typeof window.PROV_abrirModalCrear === 'function') {
                window.PROV_abrirModalCrear();
            } else {
                console.error('No se encontró la función para crear proveedor.');
            }
        };
    }



    // ── CARGAR DATOS ─────────────────────────────────────────────────────────────

    function cargarCabecera(cab) {
        const set = (id, val) => { const el = document.getElementById(id); if (el) el.value = val ?? ''; };

        set('ret_id', cab.id);
        set('ret_fecha_emision', cab.fecha_emision || '');
        set('ret_periodo_fiscal', cab.periodo_fiscal || '');
        set('ret_num_doc_sustento', cab.num_doc_sustento || '');
        set('ret_fecha_emision_doc_sustento', cab.fecha_emision_doc_sustento || '');
        set('ret_num_aut_sustento', cab.numero_autorizacion_sustento || '');
        set('ret_doc_subtotal', cab.doc_sustento_subtotal != null ? cab.doc_sustento_subtotal : '');
        set('ret_doc_iva',      cab.doc_sustento_iva      != null ? cab.doc_sustento_iva      : '');
        set('ret_doc_total',    cab.doc_sustento_total    != null ? cab.doc_sustento_total    : '');

        // Los totales guardados son los del documento real: cuentan como escritos a
        // mano para que el autollenado desde las líneas no los reemplace al editar.
        [['ret_doc_subtotal', cab.doc_sustento_subtotal], ['ret_doc_iva', cab.doc_sustento_iva]]
            .forEach(([id, valor]) => {
                const el = document.getElementById(id);
                if (!el) return;
                if (parseFloat(valor || 0) > 0) el.dataset.editado = '1';
                else delete el.dataset.editado;
            });
        // Filtrar sustento según el tipo de documento y seleccionar el guardado
        window.RET_filtrarSustentos(cab.tipo_doc_sustento || '01', cab.id_sustento_tributario || null);
        set('ret_observaciones', cab.observaciones || '');
        set('ret_id_proveedor', cab.id_proveedor || '');
        set('ret_id_compra', cab.id_compra || '');
        set('ret_id_liquidacion', cab.id_liquidacion || '');
        docVinculado = cab.id_compra
            ? { origen: 'compra', id: cab.id_compra, id_proveedor: cab.id_proveedor }
            : (cab.id_liquidacion ? { origen: 'liquidacion', id: cab.id_liquidacion, id_proveedor: cab.id_proveedor } : null);
        setBadgeVinculo(docVinculado);

        // Proveedor search display
        const provEl = document.getElementById('ret_proveedor_search');
        if (provEl) provEl.value = cab.proveedor_razon_social || cab.proveedor_nombre || '';

        // Tipo doc sustento
        const selectTipo = document.getElementById('ret_tipo_doc_sustento');
        if (selectTipo) selectTipo.value = cab.tipo_doc_sustento || '01';

        // Punto de emisión
        const selectPunto = document.getElementById('ret_id_punto_emision');
        if (selectPunto && cab.id_punto_emision) selectPunto.value = cab.id_punto_emision;

        set('ret_secuencial', String(cab.secuencial || '').padStart(9, '0'));

        // Proveedor labels
        const lblRuc = document.getElementById('ret_lbl_proveedor_ruc');
        const lblDir = document.getElementById('ret_lbl_proveedor_direccion');
        const lblEmail = document.getElementById('ret_lbl_proveedor_email');
        if (lblRuc) lblRuc.textContent = cab.proveedor_identificacion || '—';
        if (lblDir) lblDir.textContent = cab.proveedor_direccion || '—';
        if (lblEmail) lblEmail.textContent = cab.proveedor_email || '—';
        const infoProv = document.getElementById('ret_proveedor_info');
        if (infoProv) infoProv.classList.remove('d-none');

        // RUC Proveedor: el que quedó guardado con esta retención.
        mostrarRucProveedor(cab.ruc_proveedor_sistema);

        // Badge de estado
        actualizarBadgeEstado(cab.estado || 'borrador');
    }

    window.RET_copiarCampoSri = function(inputId) {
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

    function cargarSriTab(cab) {
        const set = (id, v) => { const el = document.getElementById(id); if (el) el.value = v || ''; };
        set('ret-sri-clave-acceso', cab.clave_acceso || '');
        set('ret-sri-autorizacion', cab.numero_autorizacion || '');
        set('ret-sri-fecha-autorizacion', cab.fecha_autorizacion ? formatFecha(cab.fecha_autorizacion) : '');
        set('ret-sri-ambiente',     cab.tipo_ambiente == '2' ? '2 - PRODUCCIÓN' : '1 - PRUEBAS');
        set('ret-sri-tipo-emision', cab.tipo_emision  == '1' ? '1 - NORMAL'     : (cab.tipo_emision || ''));

        // Número de documento
        const elNroDoc = document.getElementById('ret-sri-numero-documento');
        if (elNroDoc) {
            const est = String(cab.establecimiento || '').padStart(3, '0');
            const pto = String(cab.punto_emision   || '').padStart(3, '0');
            const sec = String(cab.secuencial      || '').padStart(9, '0');
            elNroDoc.value = `${est}-${pto}-${sec}`;
        }
        set('ret-sri-identificacion-proveedor', cab.proveedor_identificacion || '');
        set('ret-sri-correo-proveedor',         cab.proveedor_email          || '');

        // Guardar globales para validaciones de anulación
        window.RET_FECHA_EMISION   = (cab.fecha_emision || '').split(' ')[0].split('T')[0] || null;
        window.RET_PROVEEDOR_RUC   = (cab.proveedor_identificacion || '').trim();

        actualizarBadgeSriEstado(cab.estado || 'borrador');
        cargarHistorialSri(cab.id);
        window.RET_CAB_SRI = { id: cab.id, estado: cab.estado, tipo_ambiente: cab.tipo_ambiente, proveedor_email: cab.proveedor_email };
        retCargarAnulacionSri();
    }

    // Anulación en el SRI desde el botón Anular (public/js/anulacion-sri.js): aviso y solicitudes.
    function retCargarAnulacionSri() {
        const c = window.RET_CAB_SRI;
        if (!window.CMG_AnulacionSri || !c || !c.id) return;
        CMG_AnulacionSri.cargarPestana({
            urlBase: BASE, id: c.id, idActual: () => window.RET_ID_ACTIVO,
            estado: c.estado, tipoAmbiente: c.tipo_ambiente, correo: c.proveedor_email,
            aviso: 'ret-sri-aviso-anular-directo', wrap: 'ret-sri-anulaciones-wrap',
            tbody: 'ret-sri-tbody-anulaciones', nombre: 'esta retención', pestana: '#tab-ret-sri'
        });
    }

    async function cargarHistorialSri(id) {
        const tbody = document.getElementById('ret-sri-tbody-historial');
        if (!tbody || !id) return;

        tbody.innerHTML = '<tr><td colspan="4" class="text-center py-2 text-muted small"><span class="spinner-border spinner-border-sm me-1"></span>Cargando...</td></tr>';

        try {
            const res  = await fetch(`${BASE}/getHistorialSriAjax?id=${id}`);
            const json = await res.json();

            if (!json.ok || !json.data || !json.data.length) {
                tbody.innerHTML = '<tr><td colspan="4" class="text-center py-3 text-muted small">Sin historial de envíos.</td></tr>';
                return;
            }

            const accionMap = {
                'enviando':         ['bg-primary', 'bi-cloud-arrow-up',      'Enviando'],
                'recibida':         ['bg-info',    'bi-check-circle',        'Recibida'],
                'devuelta':         ['bg-danger',  'bi-x-circle',            'Devuelta'],
                'autorizada':       ['bg-success', 'bi-patch-check-fill',    'Autorizada'],
                'autorizado':       ['bg-success', 'bi-patch-check-fill',    'Autorizado'],
                'no_autorizada':    ['bg-danger',  'bi-patch-minus',         'No autorizada'],
                'no_autorizado':    ['bg-danger',  'bi-patch-minus',         'No autorizado'],
                'en_procesamiento': ['bg-warning', 'bi-hourglass-split',     'En proceso'],
                'anulada':          ['bg-danger',  'bi-slash-circle',        'Anulada'],
                'error':            ['bg-danger',  'bi-exclamation-triangle','Error'],
            };

            tbody.innerHTML = json.data.map(row => {
                const [bgCls, icon, lbl] = accionMap[row.accion] ?? ['bg-secondary', 'bi-question', row.accion || ''];
                const cls = bgCls.replace('bg-', '');
                const esPruebas = row.tipo_ambiente === '1';
                const ambienteLbl = esPruebas
                    ? '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25" style="font-size:0.65rem;">PRUEBAS</span>'
                    : '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25" style="font-size:0.65rem;">PRODUCCIÓN</span>';

                // Detalle: mensaje + errores del json (incluye informacionAdicional)
                let detalle = escHtml(row.mensaje || '');
                if (row.detalle_json) {
                    try {
                        const errs = JSON.parse(row.detalle_json);
                        if (Array.isArray(errs) && errs.length) {
                            detalle += '<ul class="mb-0 ps-3 mt-1" style="font-size:0.7rem;">';
                            errs.forEach(e => {
                                detalle += `<li><strong>[${escHtml(e.tipo || e.id || '')}]</strong> ${escHtml(e.mensaje || '')}${e.info ? '<br><em class="text-muted">' + escHtml(e.info) + '</em>' : ''}</li>`;
                            });
                            detalle += '</ul>';
                        }
                    } catch (e) {}
                }
                if (row.numero_autorizacion && (row.accion === 'autorizada' || row.accion === 'autorizado')) {
                    detalle += `<div class="font-monospace mt-1" style="font-size:0.65rem;word-break:break-all;">${escHtml(row.numero_autorizacion)}</div>`;
                }

                return `<tr>
                    <td class="ps-2 py-1 text-nowrap" style="font-size:0.72rem;">${escHtml(row.created_at || '')}</td>
                    <td class="py-1">${ambienteLbl}</td>
                    <td class="py-1"><span class="badge ${bgCls} bg-opacity-10 text-${cls} border border-${cls} border-opacity-25" style="font-size:0.65rem;"><i class="bi ${icon} me-1"></i>${lbl}</span></td>
                    <td class="py-1" style="font-size:0.72rem;">${detalle}</td>
                </tr>`;
            }).join('');
        } catch (e) {
            tbody.innerHTML = '<tr><td colspan="4" class="text-center py-2 text-danger small">Error al cargar historial.</td></tr>';
        }
    }

    // ── Pestaña Asiento Contable ────────────────────────────────────────────────
    // Componente compartido (public/js/modulos/asiento_contable_tab.js): muestra el asiento de
    // la retención y —con permiso de actualizar en Asientos Contables— permite corregirlo y
    // guardarlo, validando que siga cuadrando con el total retenido.
    let _retcAsientoTab = null;
    function retcAsientoTab() {
        // Sin permiso sobre Asientos Contables la pestaña no se renderiza: nada que inicializar.
        if (!document.getElementById('retc-asiento-tbody')) return null;
        if (!_retcAsientoTab && typeof window.crearAsientoTab === 'function') {
            _retcAsientoTab = window.crearAsientoTab({
                prefijo: 'retc',
                moduloOrigen: 'retencion_compra',
                previewUrl: `${BASE}/getAsientoContableAjax`,
                cuentasUrl: `${window.BASE_URL}/modulos/plan-cuentas/searchAjaxCuentas`,
                asientosUrl: `${window.BASE_URL}/modulos/asientos-contables`
            });
        }
        return _retcAsientoTab;
    }

    function cargarAsientoContable(id) {
        const tab = retcAsientoTab();
        if (tab) tab.cargar(id);
    }


    function limpiarSriTab() {
        ['ret-sri-clave-acceso','ret-sri-autorizacion','ret-sri-fecha-autorizacion',
         'ret-sri-ambiente','ret-sri-tipo-emision','ret-sri-numero-documento',
         'ret-sri-identificacion-proveedor','ret-sri-correo-proveedor'].forEach(id => {
            const el = document.getElementById(id); if (el) el.value = '';
        });
        window.RET_FECHA_EMISION = null;
        window.RET_PROVEEDOR_RUC = '';
        window.RET_CAB_SRI = null;
        ['ret-sri-aviso-anular-directo', 'ret-sri-anulaciones-wrap'].forEach(i => document.getElementById(i)?.classList.add('d-none'));
        const h = document.getElementById('ret-sri-tbody-historial');
        if (h) h.innerHTML = '<tr><td colspan="4" class="text-center py-3 text-muted small">Sin historial de envíos.</td></tr>';
        actualizarBadgeSriEstado('borrador');
    }

    // ── TOGGLES DE BOTONES ────────────────────────────────────────────────────────

    function toggleBotones(tieneId, esEditable = false, cab = {}) {
        const btnGuardar  = document.getElementById('ret-btn-guardar');
        const btnSri      = document.getElementById('ret-btn-sri');
        const btnPdf      = document.getElementById('ret-btn-pdf');
        const btnXml      = document.getElementById('ret-btn-xml');
        const btnExcel    = document.getElementById('ret-btn-excel');
        const btnCorreo   = document.getElementById('ret-btn-correo');
        const btnEliminar = document.getElementById('ret-btn-eliminar');
        const btnAnular   = document.getElementById('ret-btn-anular');

        if (btnGuardar)  btnGuardar.disabled  = !esEditable && tieneId;
        // Bloquear también los CAMPOS del formulario cuando la retención no es editable (no solo el
        // botón Guardar): una retención ya autorizada/anulada no debe permitir modificar sus datos.
        bloquearFormularioRet(!esEditable && tieneId);
        if (btnSri) {
            const puedeEnviar = tieneId && cab.estado === 'borrador';
            btnSri.disabled = !puedeEnviar;
        }
        if (btnPdf) btnPdf.disabled = !tieneId;
        if (btnXml) btnXml.disabled = !tieneId;
        if (btnExcel) btnExcel.disabled = !tieneId;
        if (btnCorreo) btnCorreo.disabled = !(tieneId && cab.estado === 'autorizada');

        retEstadoActual = tieneId ? (cab.estado || '') : '';
        if (btnEliminar) {
            // El superadmin (nivel 3) puede eliminar en cualquier estado (p. ej. una retención
            // cargada con errores desde el SRI); el servidor vuelve a validarlo.
            const puedeEliminar = tieneId && (['borrador', 'no_autorizada'].includes(cab.estado) || !!window.RET_ES_SUPERADMIN);
            btnEliminar.classList.toggle('d-none', !puedeEliminar);
        }
        if (btnAnular) {
            const puedeAnular = tieneId && cab.estado === 'autorizada';
            btnAnular.classList.toggle('d-none', !puedeAnular);
            // Está dentro de #formRetencion: bloquearFormularioRet() acaba de deshabilitarlo (una
            // autorizada no es editable), así que se reactiva aquí como PDF/XML/Correo.
            btnAnular.disabled = !puedeAnular;
        }
    }

    // Habilita/deshabilita todos los controles del formulario de la retención (fecha, proveedor,
    // secuencial, tipo doc, líneas y sus botones). Deja intactos los botones de acción del encabezado
    // (PDF/XML/Correo/Anular/Guardar), que gestiona toggleBotones. Los hidden no se tocan (llevan ids).
    function bloquearFormularioRet(bloquear) {
        const form = document.getElementById('formRetencion');
        if (!form) return;
        form.querySelectorAll('input:not([type=hidden]), select, textarea, button').forEach(el => {
            // La pestaña «Asiento contable» no se bloquea con la retención: su asiento (también el
            // histórico de una retención migrada) se corrige y guarda contra el módulo de asientos,
            // que valida permisos, período contable cerrado, cuadre y auditoría. Sus botones los
            // gestiona el propio componente (asiento_contable_tab.js).
            if (el.closest('#tab-ret-asiento')) return;
            el.disabled = bloquear;
        });
        form.classList.toggle('ret-bloqueada', bloquear);
    }

    function actualizarBadgeEstado(estado) {
        const el = document.getElementById('ret_estado_badge');
        if (!el) return;
        if (!estado || estado === 'borrador') { el.innerHTML = ''; return; }
        const clases = {
            autorizada:     'bg-success bg-opacity-10 text-success border-success',
            no_autorizada:  'bg-warning bg-opacity-10 text-warning border-warning',
            anulada:        'bg-danger bg-opacity-10 text-danger border-danger',
        };
        const cls = clases[estado] || 'bg-primary bg-opacity-10 text-primary border-primary';
        el.innerHTML = `<span class="badge border ${cls} px-2">${ucfirst(estado.replace('_', ' '))}</span>`;
    }

    function actualizarBadgeSriEstado(estado) {
        const el = document.getElementById('ret-sri-badge-estado');
        if (!el) return;
        const cfg = {
            borrador:       ['bg-secondary bg-opacity-10 text-secondary border-secondary', 'Borrador'],
            autorizada:     ['bg-success bg-opacity-10 text-success border-success', 'Autorizada'],
            no_autorizada:  ['bg-warning bg-opacity-10 text-warning border-warning', 'No autorizada'],
            anulada:        ['bg-danger bg-opacity-10 text-danger border-danger', 'Anulada'],
        };
        const [cls, label] = cfg[estado] || ['bg-secondary bg-opacity-10 text-secondary border-secondary', 'Sin enviar'];
        el.className = `badge ${cls} border border-opacity-25 px-2`;
        el.textContent = label;
    }

    // ── HELPERS ──────────────────────────────────────────────────────────────────

    function recopilarFormulario() {
        const get = (id) => (document.getElementById(id) || {}).value || '';
        return {
            id:                             retIdActual || '',
            id_punto_emision:               get('ret_id_punto_emision'),
            id_establecimiento:             '',
            establecimiento:                '',
            punto_emision:                  '',
            secuencial:                     get('ret_secuencial'),
            fecha_emision:                  get('ret_fecha_emision'),
            periodo_fiscal:                 get('ret_periodo_fiscal'),
            id_proveedor:                   get('ret_id_proveedor'),
            id_compra:                      get('ret_id_compra') || null,
            id_liquidacion:                 get('ret_id_liquidacion') || null,
            tipo_doc_sustento:              get('ret_tipo_doc_sustento'),
            id_sustento_tributario:         get('ret_id_sustento_tributario') || null,
            num_doc_sustento:               get('ret_num_doc_sustento'),
            fecha_emision_doc_sustento:     get('ret_fecha_emision_doc_sustento'),
            numero_autorizacion_sustento:   get('ret_num_aut_sustento'),
            doc_sustento_subtotal:          get('ret_doc_subtotal') || 0,
            doc_sustento_iva:               get('ret_doc_iva') || 0,
            doc_sustento_total:             get('ret_doc_total') || 0,
            observaciones:                  '', // Eliminado del modal según solicitud previa
            total_retenido_renta:           get('ret_total_renta'),
            total_retenido_iva:             get('ret_total_iva'),
            total_retenido_isd:             get('ret_total_isd'),
            total_retenido:                 get('ret_total_retenido'),
            lineas: lineasData,
        };
    }

    // Total del documento sustento = subtotal + IVA
    window.RET_calcTotalSustento = () => {
        const get = (id) => parseFloat((document.getElementById(id) || {}).value) || 0;
        const el = document.getElementById('ret_doc_total');
        if (el) el.value = (get('ret_doc_subtotal') + get('ret_doc_iva')).toFixed(2);
    };

    function resetForm() {
        const form = document.getElementById('formRetencion');
        if (form) form.reset();

        // Siempre abrir en la pestaña "Retención": Bootstrap conserva la última
        // pestaña activa (Asiento contable / SRI) entre aperturas del modal.
        const tabPrincipal = document.getElementById('tab-ret-principal-btn');
        if (tabPrincipal && typeof bootstrap !== 'undefined') {
            bootstrap.Tab.getOrCreateInstance(tabPrincipal).show();
        }
        document.getElementById('ret_id').value = '';
        retIdActual = 0;
        lineasData  = [];
        const elIdComp = document.getElementById('ret_id_compra');
        if (elIdComp) elIdComp.value = '';
        const elIdLiq = document.getElementById('ret_id_liquidacion');
        if (elIdLiq) elIdLiq.value = '';
        docVinculado = null;
        setBadgeVinculo(null);
        // Base sugerida de la compra/liquidación abierta antes: no aplica a esta.
        if (form) { delete form.dataset.compraSubtotal; delete form.dataset.compraIva; }

        // El documento sustento de la retención anterior ya no aplica: sin esto, sus
        // totales quedarían marcados como escritos a mano y no se autollenarían.
        ['ret_doc_subtotal', 'ret_doc_iva'].forEach((id) => {
            const el = document.getElementById(id);
            if (el) delete el.dataset.editado;
        });

        renderLineas();

        // Limpiar búsquedas
        const provSearch = document.getElementById('ret_proveedor_search');
        if (provSearch) provSearch.value = '';
        document.getElementById('ret_id_proveedor').value = '';
        const provInfo = document.getElementById('ret_proveedor_info');
        if (provInfo) provInfo.classList.add('d-none');
        
        const lblRuc = document.getElementById('ret_lbl_proveedor_ruc');
        const lblDir = document.getElementById('ret_lbl_proveedor_direccion');
        const lblEmail = document.getElementById('ret_lbl_proveedor_email');
        if (lblRuc) lblRuc.textContent = '';
        if (lblDir) lblDir.textContent = '';
        if (lblEmail) lblEmail.textContent = '';



        // RUC Proveedor: vista previa del valor de configuración (retención nueva);
        // cargarCabecera() lo cambia por el guardado al abrir una existente.
        const bloqueRuc = document.getElementById('ret_info_adicional');
        mostrarRucProveedor(bloqueRuc ? bloqueRuc.dataset.rucConfig : '');

        // Resetear estado badge
        actualizarBadgeEstado('borrador');
    }

    function setTitulo(texto, esNuevo) {
        const el = document.getElementById('modalRetTitulo');
        if (el) el.innerHTML = `<i class="fa-solid fa-file-invoice-dollar text-primary me-2"></i>${escHtml(texto)}`;
    }

    function formatFecha(str) {
        if (!str) return '';
        try {
            return new Date(str).toLocaleString('es-EC', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
        } catch (e) { return str; }
    }

    function escHtml(str) {
        return String(str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function ucfirst(str) {
        return str ? str.charAt(0).toUpperCase() + str.slice(1) : '';
    }

    function mostrarAlerta(msg, tipo = 'info') {
        if (typeof Swal !== 'undefined') {
            Swal.fire({ icon: tipo === 'danger' ? 'error' : tipo === 'warning' ? 'warning' : tipo === 'success' ? 'success' : 'info', text: msg, timer: 3000, showConfirmButton: false, toast: true, position: 'top-end' });
        } else {
            alert(msg);
        }
    }

    async function confirmar(titulo, texto = '') {
        if (typeof Swal !== 'undefined') {
            const result = await Swal.fire({ title: titulo, text: texto, icon: 'question', showCancelButton: true, confirmButtonText: 'Sí, continuar', cancelButtonText: 'Cancelar' });
            return result.isConfirmed;
        }
        return confirm(titulo + '\n' + texto);
    }

    /**
     * Error al guardar. Un mensaje corto va como toast, igual que siempre; uno
     * largo —varios reparos de validación encadenados— va en un diálogo que
     * espera al usuario, porque en tres segundos no se alcanza a leer.
     */
    function mostrarError(mensaje) {
        if (typeof Swal === 'undefined' || String(mensaje).length <= 90) {
            mostrarAlerta(mensaje, 'danger');
            return;
        }
        Swal.fire({
            icon: 'error',
            title: 'No se pudo guardar la retención',
            html: `<div class="text-start small">${escHtml(mensaje)}</div>`,
            confirmButtonText: 'Entendido',
            width: '38rem',
        });
    }

    /** POST del formulario de retención; devuelve la respuesta ya decodificada. */
    async function enviarRetencion(url, payload) {
        const res = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'data=' + encodeURIComponent(JSON.stringify(payload)),
        });
        return await res.json();
    }

    /**
     * Diálogo de los reparos tributarios que el servidor devolvió. La retención NO
     * se guardó: hasta que el usuario acepte expresamente, no se reenvía nada. El
     * botón por defecto es Cancelar, para que aceptar sea un acto deliberado.
     */
    async function confirmarAdvertencias(advertencias) {
        // Cada advertencia trae {texto, base_legal}: la norma que la sustenta se
        // muestra debajo, en gris, para que el usuario pueda ir a comprobarla en
        // lugar de tener que creerse el aviso.
        const items = (advertencias || []).map(a => (typeof a === 'string' ? { texto: a } : (a || {})));

        const lista = items.map(a => `<li class="mb-2">${escHtml(a.texto || '')}`
            + (a.base_legal
                ? `<div class="text-muted fst-italic mt-1" style="font-size:.78rem;line-height:1.3;">
                     <i class="bi bi-journal-text me-1"></i>${escHtml(a.base_legal)}</div>`
                : '')
            + '</li>').join('');

        if (typeof Swal === 'undefined') {
            return confirm('Revise antes de emitir:\n\n'
                + items.map(a => '• ' + (a.texto || '') + (a.base_legal ? '\n  ' + a.base_legal : '')).join('\n')
                + '\n\n¿Emitir la retención de todos modos?');
        }

        const result = await Swal.fire({
            icon: 'warning',
            title: 'Revise antes de emitir',
            html: `<ul class="text-start small mb-0 ps-3">${lista}</ul>`
                + '<p class="text-muted small mt-3 mb-0">La retención no se ha guardado todavía. '
                + 'Si continúa, quedará constancia en la auditoría de lo que aceptó.</p>',
            showCancelButton: true,
            focusCancel: true,
            confirmButtonText: 'Emitir de todos modos',
            cancelButtonText: 'Corregir',
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d',
            width: '38rem',
        });
        return result.isConfirmed;
    }

    function busquedaPredictiva(inputId, dropId, url, onSelect) {
        const input = document.getElementById(inputId);
        const drop  = document.getElementById(dropId);
        if (!input || !drop) return;

        let timer;
        input.addEventListener('input', () => {
            clearTimeout(timer);
            const q = input.value.trim();
            if (q.length < 2) { drop.classList.add('d-none'); drop.innerHTML = ''; return; }
            timer = setTimeout(async () => {
                try {
                    const res  = await fetch(`${url}?q=${encodeURIComponent(q)}`);
                    const data = await res.json();
                    const items = data.data || data.rows || [];
                    if (!items.length) { drop.classList.add('d-none'); return; }
                    drop.innerHTML = items.map((item, i) => {
                        const label = item.razon_social || item.nombre || item.numero || item.num_doc || JSON.stringify(item);
                        const sub   = item.identificacion || item.ruc || item.proveedor_nombre || '';
                        return `<button type="button" class="list-group-item list-group-item-action py-1 small" data-idx="${i}">
                            <strong>${escHtml(label)}</strong>${sub ? `<br><small class="text-muted">${escHtml(sub)}</small>` : ''}
                        </button>`;
                    }).join('');
                    drop.querySelectorAll('button').forEach((btn, i) => {
                        btn.addEventListener('click', () => onSelect(items[i]));
                    });
                    drop.classList.remove('d-none');
                } catch (e) { console.error(e); }
            }, 300);
        });

        document.addEventListener('click', (e) => {
            if (!input.contains(e.target) && !drop.contains(e.target)) drop.classList.add('d-none');
        });
    }

    function escHtml(str) {
        if (!str) return '';
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    // ── DOCUMENTO SUSTENTO (compra / liquidación de compra) ────────────────────────

    const ETIQUETA_ORIGEN = { compra: 'Compra', liquidacion: 'Liquidación de compra' };

    /** Una liquidación de compra solo se retiene cuando el SRI ya la autorizó. */
    function liquidacionAutorizada(doc) {
        return String(doc?.estado || '').toLowerCase() === 'autorizado';
    }

    /**
     * Buscador del Nº Doc. Retenido: al enfocarlo con un proveedor elegido lista sus
     * compras y liquidaciones; al escribir el número/secuencial filtra (de todos los
     * proveedores si aún no hay uno). Elegir un resultado vincula la retención a ese
     * documento. Con un documento vinculado, Backspace/Supr lo desvincula de una vez
     * (regla de los inputs tipo chip); escribir otro número también lo desvincula.
     */
    function initBuscadorDocumento(input) {
        const drop = document.getElementById('ret_doc_dropdown');
        if (!drop) return;
        let timer = null;
        let ultimoReq = 0;

        const buscar = async () => {
            const idProv = (document.getElementById('ret_id_proveedor') || {}).value || '';
            const q = input.value.trim();
            if (!idProv && q.replace(/\D/g, '').length < 3) { ocultar(); return; }

            const req = ++ultimoReq;
            try {
                const params = new URLSearchParams({ q, id_proveedor: idProv });
                const res  = await fetch(`${BASE}/buscarDocumentosSustentoAjax?${params}`);
                const data = await res.json();
                if (req !== ultimoReq) return; // llegó tarde: hay una búsqueda más nueva
                pintar(data.ok ? (data.data || []) : []);
            } catch (e) { console.error(e); ocultar(); }
        };

        const ocultar = () => { drop.classList.add('d-none'); drop.innerHTML = ''; };

        const pintar = (items) => {
            if (!items.length) {
                drop.innerHTML = '<div class="list-group-item small text-muted py-1">Sin compras ni liquidaciones registradas. Puede escribir el número a mano.</div>';
                drop.classList.remove('d-none');
                return;
            }
            drop.innerHTML = items.map((d, i) => {
                const esLiq = d.origen === 'liquidacion';
                const retenida = d.tiene_retencion === true || d.tiene_retencion === 't';
                // Una liquidación de compra solo se retiene ya autorizada por el SRI: se
                // muestra (para que se entienda por qué no se puede elegir) pero inhabilitada.
                const sinAutorizar = esLiq && !liquidacionAutorizada(d);
                return `<button type="button" class="list-group-item list-group-item-action py-1 small${sinAutorizar ? ' disabled opacity-75' : ''}" data-idx="${i}"${sinAutorizar ? ' disabled aria-disabled="true"' : ''}>
                    <div class="d-flex justify-content-between gap-2">
                        <strong class="font-monospace">${escHtml(d.num_comprobante)}</strong>
                        <span class="badge ${esLiq ? 'bg-warning text-warning' : 'bg-primary text-primary'} bg-opacity-10 border border-opacity-25 ${esLiq ? 'border-warning' : 'border-primary'}">${ETIQUETA_ORIGEN[d.origen] || ''}</span>
                    </div>
                    <div class="d-flex justify-content-between gap-2 text-muted">
                        <span class="text-truncate">${escHtml(d.proveedor_nombre || '')}</span>
                        <span class="text-nowrap">${escHtml(String(d.fecha_emision || '').substring(0, 10).split('-').reverse().join('-'))} · $${(parseFloat(d.importe_total) || 0).toFixed(2)}</span>
                    </div>
                    ${sinAutorizar ? '<div class="text-danger" style="font-size:.7rem;"><i class="bi bi-lock me-1"></i>Sin autorizar en el SRI: no se puede retener hasta que esté autorizada</div>' : ''}
                    ${retenida ? '<div class="text-danger" style="font-size:.7rem;"><i class="bi bi-exclamation-triangle me-1"></i>Ya tiene una retención registrada</div>' : ''}
                </button>`;
            }).join('');
            drop.querySelectorAll('button[data-idx]:not([disabled])').forEach((btn) => {
                btn.addEventListener('mousedown', (e) => e.preventDefault()); // no perder el foco antes del click
                btn.addEventListener('click', () => {
                    window.RET_aplicarDocumentoSustento(items[parseInt(btn.dataset.idx, 10)]);
                    ocultar();
                });
            });
            drop.classList.remove('d-none');
        };

        input.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') { ocultar(); return; }
            if (docVinculado && (e.key === 'Backspace' || e.key === 'Delete')) {
                e.preventDefault();
                desvincularDocumento(true);
                buscar();
            }
        });

        input.addEventListener('input', () => {
            if (docVinculado) desvincularDocumento(false);
            clearTimeout(timer);
            timer = setTimeout(buscar, 300);
        });

        input.addEventListener('focus', () => {
            if (!docVinculado && input.value.trim() === '') buscar();
        });

        input.addEventListener('blur', () => setTimeout(ocultar, 150));
    }

    function setBadgeVinculo(doc) {
        const badge = document.getElementById('ret_doc_vinculo');
        if (!badge) return;
        if (doc && doc.origen) {
            badge.innerHTML = `<i class="bi bi-link-45deg"></i> ${ETIQUETA_ORIGEN[doc.origen] || ''}`;
            badge.title = 'Retención vinculada a este documento. Backspace/Supr en el número lo desvincula.';
            badge.classList.remove('d-none');
        } else {
            badge.innerHTML = '';
            badge.classList.add('d-none');
        }
    }

    /**
     * Quita el vínculo con la compra/liquidación. `limpiarNumero` borra además el
     * número y los totales que venían del documento; sin él, se conservan como
     * captura manual (el usuario está corrigiendo el número a mano).
     */
    function desvincularDocumento(limpiarNumero) {
        docVinculado = null;
        const set = (id, v) => { const el = document.getElementById(id); if (el) el.value = v; };
        set('ret_id_compra', '');
        set('ret_id_liquidacion', '');
        const form = document.getElementById('formRetencion');
        if (form) { delete form.dataset.compraSubtotal; delete form.dataset.compraIva; }
        if (limpiarNumero) {
            set('ret_num_doc_sustento', '');
            set('ret_doc_subtotal', '');
            set('ret_doc_iva', '');
            ['ret_doc_subtotal', 'ret_doc_iva'].forEach((id) => {
                const el = document.getElementById(id);
                if (el) delete el.dataset.editado;
            });
            if (typeof window.RET_calcTotalSustento === 'function') window.RET_calcTotalSustento();
        }
        setBadgeVinculo(null);
    }

    /**
     * Vincula la retención a una compra o liquidación de compra (fila de
     * buscarDocumentosSustentoAjax / getDocumentoSustentoAjax) y llena con ella el
     * proveedor, el número, la fecha, el tipo de documento, el sustento y los totales.
     */
    window.RET_aplicarDocumentoSustento = function (doc) {
        if (!doc || !doc.id) return;
        if (doc.origen === 'liquidacion' && !liquidacionAutorizada(doc)) {
            mostrarAlerta(`La liquidación de compra ${doc.num_comprobante || ''} aún no está autorizada por el SRI. Envíela y espere la autorización antes de emitir la retención.`, 'warning');
            return;
        }
        const set = (id, v) => { const el = document.getElementById(id); if (el) el.value = v ?? ''; };
        const subtotal = (parseFloat(doc.subtotal) || 0).toFixed(2);
        const iva      = (parseFloat(doc.iva) || 0).toFixed(2);

        docVinculado = doc;
        set('ret_id_compra',      doc.origen === 'compra' ? doc.id : '');
        set('ret_id_liquidacion', doc.origen === 'liquidacion' ? doc.id : '');

        set('ret_id_proveedor', doc.id_proveedor);
        set('ret_proveedor_search', doc.proveedor_nombre);
        mostrarInfoProveedor({ identificacion: doc.proveedor_ruc, direccion: doc.proveedor_direccion, email: doc.proveedor_email });

        set('ret_num_doc_sustento', doc.num_comprobante);
        if (doc.fecha_emision) set('ret_fecha_emision_doc_sustento', String(doc.fecha_emision).substring(0, 10));

        const tipo = String(doc.tipo_doc_sri || '').padStart(2, '0');
        const selTipo = document.getElementById('ret_tipo_doc_sustento');
        if (selTipo && [...selTipo.options].some(o => o.value === tipo)) {
            selTipo.value = tipo;
            window.RET_filtrarSustentos(tipo, doc.id_sustento_tributario || null);
        }

        const form = document.getElementById('formRetencion');
        if (form) { form.dataset.compraSubtotal = subtotal; form.dataset.compraIva = iva; }

        set('ret_doc_subtotal', subtotal);
        set('ret_doc_iva', iva);
        ['ret_doc_subtotal', 'ret_doc_iva'].forEach((id) => {
            const el = document.getElementById(id);
            if (el) delete el.dataset.editado;
        });
        if (typeof window.RET_calcTotalSustento === 'function') window.RET_calcTotalSustento();

        // Líneas aún sin base: la de renta toma el subtotal y la de IVA el IVA del documento.
        let cambio = false;
        lineasData.forEach((l) => {
            if (parseFloat(l.base_imponible || 0) > 0) return;
            const cod = String(l.codigo_impuesto || '').toUpperCase();
            let base = null;
            if ((cod === '1' || cod === 'RENTA') && parseFloat(subtotal) > 0) base = subtotal;
            else if ((cod === '2' || cod === 'IVA') && parseFloat(iva) > 0) base = iva;
            if (base === null) return;
            l.base_imponible = base;
            l.valor_retenido = Math.round(parseFloat(base) * parseFloat(l.porcentaje_retener || 0) / 100 * 100) / 100;
            cambio = true;
        });
        if (cambio) { renderLineas(); calcTotales(); }

        setBadgeVinculo(doc);

        if (doc.tiene_retencion === true || doc.tiene_retencion === 't') {
            mostrarAlerta('Este documento ya tiene una retención registrada.', 'warning');
        }
    };

    /**
     * Nueva retención sobre una compra o liquidación de compra (botón de la pestaña
     * Retenciones de esos modales). Los datos se piden al servidor en lugar de leerlos
     * del formulario del documento: así valen los guardados, no lo que esté a medio
     * editar en pantalla, y la retención queda vinculada (con su aviso) igual que al
     * elegir el documento en el buscador.
     */
    async function nuevaRetencionDesdeDocumento(origen, id) {
        if (!id || typeof window.RET_abrirModalNuevo !== 'function') return;
        const nombre = origen === 'compra' ? 'la compra' : 'la liquidación';
        let doc = null;
        try {
            const res  = await fetch(`${BASE}/getDocumentoSustentoAjax?origen=${origen}&id=${encodeURIComponent(id)}`);
            const data = await res.json();
            if (!data.ok) { mostrarAlerta(data.mensaje || `No se pudo cargar ${nombre}.`, 'danger'); return; }
            doc = data.data;
        } catch (e) {
            mostrarAlerta(`Error de red al cargar ${nombre}.`, 'danger');
            return;
        }
        window.RET_abrirModalNuevo();
        window.RET_aplicarDocumentoSustento(doc);
        aplicarRetencionesSugeridas(doc);
        aplicarSerieProveedor(doc);
    }

    /**
     * Serie elegida en la ficha del proveedor (pestaña Retenciones): se preselecciona
     * y se recalcula el consecutivo de esa serie. Si la serie ya no está en el
     * selector (sin secuencial de retenciones, inactiva), se deja la que había.
     */
    function aplicarSerieProveedor(doc) {
        const idSerie = doc?.id_punto_emision_retencion;
        const sel = document.getElementById('ret_id_punto_emision');
        if (!idSerie || !sel) return;
        const existe = Array.from(sel.options).some(o => String(o.value) === String(idSerie));
        if (!existe || String(sel.value) === String(idSerie)) return;
        sel.value = String(idSerie);
        window.RET_cargarSecuencial();
    }

    /**
     * Conceptos de retención asignados al proveedor (renta / IVA): reemplazan la línea
     * vacía inicial con la base del documento (renta → subtotal, IVA → IVA). Si el
     * documento no tiene IVA, la retención de IVA no se sugiere. El usuario puede
     * cambiarlas o quitarlas como cualquier otra línea.
     */
    function aplicarRetencionesSugeridas(doc) {
        const sugeridas = Array.isArray(doc?.retenciones_sugeridas) ? doc.retenciones_sugeridas : [];
        if (!sugeridas.length) return;
        // Solo si el usuario aún no capturó nada (la única línea es la vacía inicial)
        if (lineasData.some(l => l.id_retencion_sri || String(l.codigo_retencion || '').trim() !== '')) return;

        const subtotal = parseFloat(doc.subtotal) || 0;
        const iva      = parseFloat(doc.iva) || 0;
        const r2 = (v) => (typeof window.CMG_r2 === 'function' ? window.CMG_r2(v) : Math.round(v * 100) / 100);

        const nuevas = [];
        sugeridas.forEach((item) => {
            const imp     = String(item.impuesto_ret || '').toUpperCase();
            const esIva   = imp === '2' || imp.includes('IVA');
            const base    = esIva ? iva : subtotal;
            if (esIva && base <= 0) return;
            const pct = parseFloat(item.porcentaje_ret || 0);
            nuevas.push({
                codigo_impuesto:    item.impuesto_ret,
                id_retencion_sri:   item.id,
                codigo_retencion:   item.codigo_sri || item.codigo_ret,
                concepto:           item.concepto_ret,
                base_imponible:     base.toFixed(2),
                porcentaje_retener: item.porcentaje_ret,
                valor_retenido:     r2(base * pct / 100),
                porcentaje_fijo:    pct > 0,
            });
        });
        if (!nuevas.length) return;

        lineasData = nuevas;
        renderLineas();
        calcTotales();
        mostrarAlerta('Se sugirieron los conceptos de retención asignados al proveedor.', 'info');
    }

    window.RET_nuevaRetencionDesdeLiquidacion = (idLiq) => nuevaRetencionDesdeDocumento('liquidacion', idLiq);
    window.RET_nuevaRetencionDesdeCompra      = (idCompra) => nuevaRetencionDesdeDocumento('compra', idCompra);
})();


