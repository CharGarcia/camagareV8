(function () {
    'use strict';

    let centrosCosto = [];
    let proyectos = [];
    let datosCargados = false;
    let modalInstance = null;
    // Cuadre contra el documento origen del asiento abierto (null = asiento de Diario o de un
    // origen cuyo total no es comparable). Lo arma el backend en getDetalleAjax.
    let cuadreDocumento = null;
    // Fecha y concepto tal como están guardados en el asiento abierto: referencia para que
    // la copia de «Duplicar» no sea idéntica al original.
    let asientoCargado = null;
    // Mientras se arma una copia: { id, numero, fecha, concepto } del original.
    let duplicadoDe = null;
    // Saldo de cada cuenta justo antes del asiento abierto (id_cuenta => saldo), calculado como en
    // el Mayor. null = asiento nuevo, en borrador o de pruebas: la columna «Saldo inicial» no se ve.
    let saldosIniciales = null;

    // Constantes de URLs
    const API_ASIENTOS = `${window.BASE_URL || ''}/modulos/asientos_contables`;
    const API_CUENTAS = `${window.BASE_URL || ''}/modulos/plan-cuentas`;

    // modulo_origen con documento mapeado en App\Helpers\DocumentoOrigenAsiento::DOCUMENTOS.
    // Nómina, activos fijos, declaraciones, traspasos y migración no tienen un documento con
    // tercero identificable que mostrar, así que el botón "Ver Documento" ni se ofrece para ellos.
    const MODULOS_CON_DOCUMENTO_ORIGEN = [
        'factura_venta', 'compra', 'ingreso', 'egreso', 'recibo_venta',
        'nota_credito', 'nota_debito', 'retencion_compra', 'retencion_venta',
        'liquidacion_compra', 'importacion', 'consignacion_venta', 'retorno_cv',
        'cambio_producto_cv', 'FACTURACION_CV',
    ];

    function swalError(texto) {
        return Swal.fire({ icon: 'error', title: 'Error', text: texto, confirmButtonText: 'Aceptar' });
    }

    function swalWarning(texto) {
        return Swal.fire({ icon: 'warning', title: 'Atención', text: texto, confirmButtonText: 'Aceptar' });
    }

    function swalExito(texto) {
        return Swal.fire({ icon: 'success', title: 'Éxito', text: texto, timer: 2000, showConfirmButton: false });
    }

    async function cargarDatosAuxiliares() {
        if (datosCargados) return;
        try {
            const resp = await fetch(`${API_ASIENTOS}/getSelectDataAjax`);
            const data = await resp.json();
            if (data.ok) {
                centrosCosto = data.data.centros_costo || [];
                proyectos = data.data.proyectos || [];
                datosCargados = true;
            }
        } catch (e) {
            console.error("Error cargando centros/proyectos:", e);
        }
    }

    // Centro de costo y proyecto solo se muestran si la empresa tiene registros activos de
    // cada uno: sin ninguno, la columna solo tendría un select vacío. La celda sigue en el
    // DOM (oculta) para que ASIENTO_guardar() lea su valor igual que siempre.
    function aplicarColumnasOpcionales() {
        const mostrarCentro = centrosCosto.length > 0;
        const mostrarProyecto = proyectos.length > 0;
        const mostrarSaldo = saldosIniciales !== null;
        document.querySelectorAll('#tablaAsientoDetalles .asiento-col-centro')
            .forEach(el => el.classList.toggle('d-none', !mostrarCentro));
        document.querySelectorAll('#tablaAsientoDetalles .asiento-col-proyecto')
            .forEach(el => el.classList.toggle('d-none', !mostrarProyecto));
        document.querySelectorAll('#tablaAsientoDetalles .asiento-col-saldo')
            .forEach(el => el.classList.toggle('d-none', !mostrarSaldo));
        // Cuenta + Documento/Ref + Detalle, más las opcionales (centro, proyecto). La columna
        // «Saldos» va al final, después de la de quitar línea: no entra en el colspan.
        const colspan = 3 + (mostrarCentro ? 1 : 0) + (mostrarProyecto ? 1 : 0);
        document.querySelectorAll('#tablaAsientoDetalles .asiento-colspan-etiqueta')
            .forEach(el => { el.colSpan = colspan; });
    }

    function generarSelectOptions(lista, valueKey, textKey, selectedValue, nombreActual) {
        const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        let html = '<option value="">-- Seleccionar --</option>';
        let esta = false;
        lista.forEach(item => {
            const sel = (item[valueKey] == selectedValue);
            if (sel) esta = true;
            html += `<option value="${esc(item[valueKey])}" ${sel ? 'selected' : ''}>${esc(item[textKey])}</option>`;
        });
        // La lista trae solo los activos: uno ya inactivo que tiene la línea se agrega igual,
        // si no el select quedaba vacío y al guardar se borraba sin que el usuario lo notara.
        if (selectedValue && !esta) {
            html += `<option value="${esc(selectedValue)}" selected>${esc(nombreActual || ('#' + selectedValue))} (inactivo)</option>`;
        }
        return html;
    }

    function getCurrentLocalDate() {
        const d = new Date();
        const year = d.getFullYear();
        const month = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    }

    window.ASIENTO_abrirModal = async function (id = 0) {
        if (!modalInstance) {
            const el = document.getElementById('modalAsientoContable');
            if(el) modalInstance = new bootstrap.Modal(el);
        }

        document.getElementById('formAsientoContable').reset();
        document.getElementById('asiento_id').value = id > 0 ? id : '';
        document.getElementById('asiento_modulo_origen').value = 'manual';
        document.getElementById('asiento_id_referencia_origen').value = '';
        document.getElementById('tbodyAsientoDetalles').innerHTML = '';
        document.getElementById('btnAnularAsiento').classList.add('d-none');
        document.getElementById('btnRestablecerAsiento').classList.add('d-none');
        document.getElementById('btnGuardarAsiento').classList.remove('d-none');
        document.getElementById('asientoBarraAcciones').classList.toggle('d-none', !(id > 0));
        document.getElementById('btnVerDocumentoOrigenAsiento').classList.add('d-none');
        reiniciarDuplicado();
        cuadreDocumento = null;
        saldosIniciales = null;
        aplicarModoLecturaAsiento(false);
        document.getElementById('asientoModalTitle').textContent = id > 0 ? 'Editar Asiento' : 'Nuevo Asiento';
        document.getElementById('asiento_fecha').value = getCurrentLocalDate();
        document.getElementById('asiento_tipo').value         = 'diario';
        document.getElementById('asiento_tipo_label').value   = 'Diario';
        document.getElementById('asiento_estado').value       = 'contabilizado';
        document.getElementById('asiento_estado_label').value = 'Contabilizado';
        document.getElementById('asiento_numero').value       = '';
        pintarDocumentoOrigen(null);

        await cargarDatosAuxiliares();
        aplicarColumnasOpcionales();

        if (id > 0) {
            try {
                const resp = await fetch(`${API_ASIENTOS}/getDetalleAjax?id=${id}`);
                const res = await resp.json();
                if (res.ok) {
                    cargarDatosAsiento(res.data);
                } else {
                    await swalError(res.error || 'Error al cargar el asiento.');
                    return;
                }
            } catch (e) {
                console.error(e);
                await swalError('Error de conexión al cargar el asiento.');
                return;
            }
        } else {
            // Asiento nuevo: agregar 2 filas por defecto
            window.ASIENTO_agregarFila();
            window.ASIENTO_agregarFila();
        }

        calcularTotales();
        if(modalInstance) modalInstance.show();
    };

    /**
     * Abre el modal como asiento NUEVO con una propuesta ya escrita, para que el usuario la
     * revise, complete y guarde (nada se guarda solo). Lo usa el "asiento de ajuste" de la
     * Comprobación con Contabilidad.
     *   p = { fecha: 'Y-m-d', concepto, lineas: [{ id_cuenta_contable, codigo_cuenta, nombre_cuenta,
     *         debe, haber, referencia_detalle }] }  — una línea sin cuenta queda para elegirla.
     */
    window.ASIENTO_abrirModalPropuesto = async function (p) {
        p = p || {};
        await window.ASIENTO_abrirModal(0);
        // Origen opcional para un asiento sin documento (p. ej. 'ajuste_eeff' desde Estados Financieros).
        if (p.modulo_origen) {
            document.getElementById('asiento_modulo_origen').value = p.modulo_origen;
            pintarDocumentoOrigen(null);
        }
        if (p.fecha) document.getElementById('asiento_fecha').value = p.fecha;
        document.getElementById('asiento_concepto').value = p.concepto || '';
        document.getElementById('tbodyAsientoDetalles').innerHTML = '';
        (p.lineas || []).forEach(l => window.ASIENTO_agregarFila({
            id_cuenta_contable: l.id_cuenta_contable || '',
            codigo_cuenta: l.codigo_cuenta || '',
            nombre_cuenta: l.nombre_cuenta || '',
            id_centro_costo: l.id_centro_costo || '', id_proyecto: l.id_proyecto || '',
            documento_referencia: l.documento_referencia || '',
            referencia_detalle: l.referencia_detalle || '',
            debe: l.debe || 0, haber: l.haber || 0,
        }));
        calcularTotales();
    };

    /**
     * Lo que está escrito en el modal, tal como está (sin validar): para que la pantalla que lo
     * abrió guarde un asiento en curso y lo vuelva a abrir con ASIENTO_abrirModalPropuesto().
     */
    window.ASIENTO_leerFormulario = function () {
        const lineas = [];
        document.querySelectorAll('#tbodyAsientoDetalles tr').forEach((tr) => {
            const etiqueta = tr.querySelector('.cuenta-search')?.value || '';
            const corte = etiqueta.indexOf(' - ');
            const idCuenta = tr.querySelector('.cuenta-id')?.value || '';
            lineas.push({
                id_cuenta_contable: idCuenta,
                codigo_cuenta: idCuenta && corte > 0 ? etiqueta.slice(0, corte) : '',
                nombre_cuenta: idCuenta && corte > 0 ? etiqueta.slice(corte + 3) : (idCuenta ? etiqueta : ''),
                id_centro_costo: tr.querySelector('.centro-costo')?.value || '',
                id_proyecto: tr.querySelector('.proyecto')?.value || '',
                documento_referencia: tr.querySelector('.doc-ref')?.value || '',
                referencia_detalle: tr.querySelector('.ref-detalle')?.value || '',
                debe: parseFloat(tr.querySelector('.input-debe')?.value) || 0,
                haber: parseFloat(tr.querySelector('.input-haber')?.value) || 0,
            });
        });
        return {
            id: Number(document.getElementById('asiento_id')?.value) || 0,
            modulo_origen: document.getElementById('asiento_modulo_origen')?.value || '',
            fecha: document.getElementById('asiento_fecha')?.value || '',
            concepto: document.getElementById('asiento_concepto')?.value || '',
            lineas,
        };
    };

    window.ASIENTO_abrirModalDesdeOrigen = async function (modulo, idRef) {
        if (!modalInstance) {
            const el = document.getElementById('modalAsientoContable');
            if(el) modalInstance = new bootstrap.Modal(el);
        }

        document.getElementById('formAsientoContable').reset();
        document.getElementById('asiento_id').value = '';
        document.getElementById('asiento_modulo_origen').value = modulo;
        document.getElementById('asiento_id_referencia_origen').value = idRef;
        document.getElementById('tbodyAsientoDetalles').innerHTML = '';
        document.getElementById('btnAnularAsiento').classList.add('d-none');
        document.getElementById('btnRestablecerAsiento').classList.add('d-none');
        document.getElementById('btnGuardarAsiento').classList.remove('d-none');
        document.getElementById('btnVerDocumentoOrigenAsiento').classList.add('d-none');
        reiniciarDuplicado();
        cuadreDocumento = null;
        saldosIniciales = null;
        aplicarModoLecturaAsiento(false);
        document.getElementById('asiento_fecha').value = getCurrentLocalDate();

        await cargarDatosAuxiliares();
        aplicarColumnasOpcionales();

        try {
            const resp = await fetch(`${API_ASIENTOS}/getDetalleAjax?modulo=${modulo}&id_ref=${idRef}`);
            const res = await resp.json();
            if (res.ok && res.data) {
                cargarDatosAsiento(res.data);
                document.getElementById('asientoModalTitle').textContent = `Asiento de ${modulo.replace('_', ' ').toUpperCase()}`;
            } else {
                // No existe asiento aún para este origen: formulario en blanco, sin cuentas ni
                // valores sugeridos — el usuario arma las líneas a mano con "Agregar línea".
                // El backend manda igual el importe del documento, así que el pie del modal
                // puede ir avisando en vivo si lo que se está armando lo refleja o no.
                cuadreDocumento = res.cuadre_documento || null;
                pintarDocumentoOrigen(res.documento_origen || null);
                document.getElementById('asientoModalTitle').textContent = `Nuevo Asiento - ${modulo.replace('_', ' ').toUpperCase()}`;
                document.getElementById('asiento_tipo').value = modulo;
                document.getElementById('asiento_tipo_label').value = modulo.replace(/_/g, ' ');
                document.getElementById('asiento_estado').value = 'borrador';
                document.getElementById('asiento_estado_label').value = 'Borrador';
                window.ASIENTO_agregarFila();
                window.ASIENTO_agregarFila();
            }
        } catch (e) {
            console.error(e);
        }

        calcularTotales();
        if(modalInstance) modalInstance.show();
    };

    function cargarDatosAsiento(data) {
        const tipoVal   = (data.tipo_comprobante || '').toLowerCase().trim();
        const estadoVal = (data.estado || '').toLowerCase().trim();

        document.getElementById('asiento_id').value            = data.id;
        document.getElementById('asiento_fecha').value         = data.fecha_asiento;
        document.getElementById('asiento_tipo').value          = tipoVal;
        document.getElementById('asiento_tipo_label').value    = tipoVal.replace(/_/g, ' ');
        document.getElementById('asiento_numero').value        = data.numero_comprobante || '';
        document.getElementById('asiento_estado').value        = estadoVal;
        document.getElementById('asiento_estado_label').value  = estadoVal.charAt(0).toUpperCase() + estadoVal.slice(1);
        document.getElementById('asiento_concepto').value      = data.concepto;

        cuadreDocumento = data.cuadre_documento || null;

        if (data.modulo_origen) document.getElementById('asiento_modulo_origen').value = data.modulo_origen;
        if (data.id_referencia_origen) document.getElementById('asiento_id_referencia_origen').value = data.id_referencia_origen;
        pintarDocumentoOrigen(data.documento_origen || null);

        const esAnulado = estadoVal === 'anulado';
        const esDiario  = tipoVal === 'diario';
        // Un asiento anulado solo es editable si es de tipo Diario; los demás quedan en solo lectura.
        const soloLectura = esAnulado && !esDiario;

        document.getElementById('btnAnularAsiento').classList.toggle('d-none', esAnulado);
        document.getElementById('btnRestablecerAsiento').classList.toggle('d-none', !(esAnulado && esDiario));
        document.getElementById('btnGuardarAsiento').classList.toggle('d-none', soloLectura);
        document.getElementById('asientoBarraAcciones').classList.toggle('d-none', !(data.id > 0));

        const tieneOrigen = !!(data.id_referencia_origen && MODULOS_CON_DOCUMENTO_ORIGEN.includes(data.modulo_origen));
        document.getElementById('btnVerDocumentoOrigenAsiento').classList.toggle('d-none', !tieneOrigen);

        // Solo los asientos de Diario se duplican: los demás son el reflejo de un documento.
        asientoCargado = {
            id: data.id,
            numero: data.numero_comprobante || '',
            fecha: (data.fecha_asiento || '').substring(0, 10),
            concepto: data.concepto || '',
        };
        document.getElementById('btnDuplicarAsiento')
            .classList.toggle('d-none', !(window.ASIENTO_PUEDE_DUPLICAR && esDiario && data.id > 0));

        const si = data.saldos_iniciales;
        saldosIniciales = (si && typeof si === 'object' && Object.keys(si).length) ? si : null;

        if (data.detalles && data.detalles.length > 0) {
            data.detalles.forEach(d => window.ASIENTO_agregarFila(d));
        } else {
            window.ASIENTO_agregarFila();
        }

        aplicarModoLecturaAsiento(soloLectura);
        aplicarColumnasOpcionales();
    }

    /**
     * Campo «Documento origen» de la cabecera: «Nota de crédito en compras 001-001-000123 ·
     * PROVEEDOR S.A.». Lo resuelve el servidor (DocumentoOrigenService::resumen); sin dato
     * (asiento nuevo o manual) muestra «Asiento manual (sin documento)».
     */
    function pintarDocumentoOrigen(doc) {
        const input = document.getElementById('asiento_documento_origen');
        if (!input) return;
        // Orígenes sin documento con nombre propio (App\Helpers\OrigenAsiento).
        const SIN_DOCUMENTO = { ajuste_eeff: 'Ajuste desde Estados Financieros', ajuste_ia: 'Ajuste asistido (IA)' };
        const origen = (document.getElementById('asiento_modulo_origen') || {}).value || '';
        const texto = doc
            ? [doc.etiqueta, doc.numero].filter(Boolean).join(' ') + (doc.tercero ? ` · ${doc.tercero}` : '')
            : (SIN_DOCUMENTO[origen] ? SIN_DOCUMENTO[origen] + ' (sin documento)' : 'Asiento manual (sin documento)');
        input.value = texto;
        input.title = texto;
    }

    /**
     * Tipo del asiento: en los manuales se elige Diario o Apertura (saldos iniciales); en los demás
     * (documentos, cierre, migrados) y en los anulados solo se muestra. El valor que se envía es
     * siempre el del campo oculto `asiento_tipo`. Mismo criterio que
     * AsientoContableService::validarTipoManual().
     */
    function pintarTipo() {
        const select = document.getElementById('asiento_tipo_select');
        const label = document.getElementById('asiento_tipo_label');
        if (!select || !label) return;
        const tipo = document.getElementById('asiento_tipo').value;
        const elegible = document.getElementById('asiento_modulo_origen').value === 'manual'
            && document.getElementById('asiento_estado').value !== 'anulado'
            && ['diario', 'apertura'].includes(tipo);
        if (elegible) select.value = tipo;
        select.classList.toggle('d-none', !elegible);
        label.classList.toggle('d-none', elegible);
        document.getElementById('asiento_tipo_ayuda').classList.toggle('d-none', !(elegible && tipo === 'apertura'));
    }

    window.ASIENTO_cambiarTipo = function (tipo) {
        document.getElementById('asiento_tipo').value = tipo;
        document.getElementById('asiento_tipo_label').value = tipo;
        pintarTipo();
    };

    function reiniciarDuplicado() {
        asientoCargado = null;
        duplicadoDe = null;
        document.getElementById('asiento_duplicado_de').value = '';
        document.getElementById('btnDuplicarAsiento').classList.add('d-none');
    }

    // Mismo criterio que AsientoContableRules::validarDuplicado(): mayúsculas y espacios no
    // cuentan como cambio de concepto.
    function normalizarConcepto(txt) {
        return String(txt || '').trim().replace(/\s+/g, ' ').toLowerCase();
    }

    function esCopiaIdentica(fecha, concepto) {
        return !!duplicadoDe
            && fecha === duplicadoDe.fecha
            && normalizarConcepto(concepto) === normalizarConcepto(duplicadoDe.concepto);
    }

    /**
     * Convierte el asiento abierto en un asiento nuevo con las mismas líneas. Antes pide la
     * fecha y el concepto de la copia: no puede quedar idéntica al original, así que al menos
     * uno de los dos tiene que cambiar. La copia no se guarda hasta que el usuario pulse Guardar.
     */
    window.ASIENTO_duplicar = async function () {
        if (!asientoCargado || !(asientoCargado.id > 0)) return;
        if ((document.getElementById('asiento_tipo').value || '') !== 'diario') {
            await swalWarning('Solo se pueden duplicar asientos de tipo Diario.');
            return;
        }

        const original = { ...asientoCargado };
        const r = await Swal.fire({
            title: 'Duplicar asiento',
            icon: 'info',
            html: `
                <div class="text-start small">
                    <div class="alert alert-warning py-2 small mb-3">
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        La copia no puede ser idéntica al original: cambie la <b>fecha</b> o el <b>concepto</b>.
                    </div>
                    <label class="form-label small fw-medium mb-1 d-block">Fecha</label>
                    <input type="date" id="dupAsientoFecha" class="form-control form-control-sm mb-2">
                    <label class="form-label small fw-medium mb-1 d-block">Concepto / Glosa</label>
                    <input type="text" id="dupAsientoConcepto" class="form-control form-control-sm">
                </div>`,
            showCancelButton: true,
            confirmButtonText: '<i class="bi bi-copy me-1"></i> Duplicar',
            cancelButtonText: 'Cancelar',
            reverseButtons: true,
            focusConfirm: false,
            didOpen: () => {
                // Valores asignados por propiedad (no interpolados en el HTML) para no tener
                // que escapar comillas o etiquetas del concepto.
                document.getElementById('dupAsientoFecha').value = original.fecha;
                document.getElementById('dupAsientoConcepto').value = original.concepto;
            },
            preConfirm: () => {
                const fecha = document.getElementById('dupAsientoFecha').value;
                const concepto = document.getElementById('dupAsientoConcepto').value.trim();
                if (!fecha) {
                    Swal.showValidationMessage('La fecha es obligatoria.');
                    return false;
                }
                if (!concepto) {
                    Swal.showValidationMessage('El concepto es obligatorio.');
                    return false;
                }
                if (fecha === original.fecha
                    && normalizarConcepto(concepto) === normalizarConcepto(original.concepto)) {
                    Swal.showValidationMessage('Cambie la fecha o el concepto: la copia no puede ser idéntica al original.');
                    return false;
                }
                return { fecha, concepto };
            },
        });
        if (!r.isConfirmed || !r.value) return;

        duplicadoDe = original;
        document.getElementById('asiento_duplicado_de').value = original.id;
        document.getElementById('asiento_id').value = '';
        document.getElementById('asiento_numero').value = '';
        document.getElementById('asiento_modulo_origen').value = 'manual';
        document.getElementById('asiento_id_referencia_origen').value = '';
        document.getElementById('asiento_fecha').value = r.value.fecha;
        document.getElementById('asiento_concepto').value = r.value.concepto;
        // Si el original estaba anulado, la copia nace viva: calcularTotales() decide
        // contabilizado/borrador según el cuadre (no toca un estado 'anulado').
        document.getElementById('asiento_estado').value = 'contabilizado';

        document.getElementById('asientoModalTitle').textContent =
            `Copia del asiento ${original.numero || '#' + original.id}`;
        document.getElementById('asientoBarraAcciones').classList.add('d-none');
        document.getElementById('btnAnularAsiento').classList.add('d-none');
        document.getElementById('btnRestablecerAsiento').classList.add('d-none');
        document.getElementById('btnGuardarAsiento').classList.remove('d-none');
        cuadreDocumento = null;
        saldosIniciales = null;
        aplicarColumnasOpcionales(); // la copia es otro asiento: su saldo previo no se conoce
        aplicarModoLecturaAsiento(false);
        calcularTotales();
    };

    function aplicarModoLecturaAsiento(soloLectura) {
        const fecha = document.getElementById('asiento_fecha');
        const concepto = document.getElementById('asiento_concepto');
        if (fecha) fecha.disabled = soloLectura;
        if (concepto) concepto.disabled = soloLectura;

        document.querySelectorAll('#tbodyAsientoDetalles input, #tbodyAsientoDetalles select')
            .forEach(el => { el.disabled = soloLectura; });
        // El botón «Saldos» es solo de consulta: sigue visible en modo lectura.
        document.querySelectorAll('#tbodyAsientoDetalles button:not(.btn-saldos-linea)')
            .forEach(el => { el.style.display = soloLectura ? 'none' : ''; });

        const btnAgregar = document.getElementById('btnAgregarLineaAsiento');
        if (btnAgregar) btnAgregar.style.display = soloLectura ? 'none' : '';

        // El botón Guardar se oculta con d-none en modo lectura, pero además hay que
        // devolverle el estado habilitado: ASIENTO_guardar() lo deshabilita mientras envía
        // y el modal se reutiliza entre aperturas sin recargar la página.
        const btnGuardar = document.getElementById('btnGuardarAsiento');
        if (btnGuardar) btnGuardar.disabled = soloLectura;
    }

    window.ASIENTO_agregarFila = function (datos = null) {
        const tbody = document.getElementById('tbodyAsientoDetalles');
        const tr = document.createElement('tr');
        if (datos && datos.casillero) tr.dataset.casillero = datos.casillero;

        const idCuenta = datos ? datos.id_cuenta_contable : '';
        const codigoNombre = datos && datos.id_cuenta_contable ? `${datos.codigo_cuenta} - ${datos.nombre_cuenta}` : '';
        const idCentro = datos ? datos.id_centro_costo : '';
        const idProyecto = datos ? datos.id_proyecto : '';
        const docRef = datos ? (datos.documento_referencia || '') : '';
        // Detalle de la línea (referencia_detalle): es la "Glosa" del Mayor. Lo traen los
        // asientos migrados (detalle de cada línea del sistema anterior) y los que generan los
        // módulos (p. ej. "Gasto depreciación - Equipo de computación"); sin esta columna el
        // modal no lo mostraba y el usuario tampoco podía escribirlo en un asiento de diario.
        const refDet = datos ? (datos.referencia_detalle || '') : '';
        const debe = datos ? parseFloat(datos.debe).toFixed(2) : '0.00';
        const haber = datos ? parseFloat(datos.haber).toFixed(2) : '0.00';
        // Saldo de la cuenta antes de este asiento (solo informativo; se borra si cambia la cuenta).
        // El botón de la columna «Saldos» lo muestra junto con el saldo final, que se calcula
        // al hacer clic con los valores de la pantalla (saldosDeFila()).
        const tieneSaldo = !!(saldosIniciales && idCuenta && saldosIniciales[idCuenta] !== undefined);
        if (tieneSaldo) {
            tr.dataset.saldoIni = String(saldosIniciales[idCuenta]);
            // Naturaleza, igual que en el Mayor: 1, 5 y 6 deudoras; el resto acreedoras.
            tr.dataset.signo = ['1', '5', '6'].includes(String(datos.codigo_cuenta || '').charAt(0)) ? '1' : '-1';
        }

        tr.innerHTML = `
            <td>
                <div class="position-relative">
                    <input type="text" class="form-control form-control-sm cuenta-search" placeholder="Buscar cuenta..." value="${codigoNombre}" autocomplete="off" required>
                    <input type="hidden" class="cuenta-id" value="${idCuenta}">
                    <div class="list-group position-absolute shadow cuenta-results" style="z-index: 1050; max-height: 250px; min-width: 450px; max-width: 600px; width: max-content; overflow-y: auto; display: none;"></div>
                </div>
            </td>
            <td class="asiento-col-centro${centrosCosto.length ? '' : ' d-none'}">
                <select class="form-select form-select-sm centro-costo">
                    ${generarSelectOptions(centrosCosto, 'id', 'nombre', idCentro, datos ? datos.nombre_centro_costo : '')}
                </select>
            </td>
            <td class="asiento-col-proyecto${proyectos.length ? '' : ' d-none'}">
                <select class="form-select form-select-sm proyecto">
                    ${generarSelectOptions(proyectos, 'id', 'nombre', idProyecto, datos ? datos.nombre_proyecto : '')}
                </select>
            </td>
            <td><input type="text" class="form-control form-control-sm doc-ref" value="${docRef}"></td>
            <td><input type="text" class="form-control form-control-sm ref-detalle" value="${refDet}" maxlength="500" placeholder="Detalle de la línea"></td>
            <td><input type="number" step="0.01" min="0" class="form-control form-control-sm text-end input-debe" value="${debe}" onfocus="this.select()"></td>
            <td><input type="number" step="0.01" min="0" class="form-control form-control-sm text-end input-haber" value="${haber}" onfocus="this.select()"></td>
            <td class="text-center">
                <button type="button" class="btn btn-outline-danger btn-sm py-0 px-1 border-0 btn-eliminar-linea" title="Quitar línea"><i class="bi bi-x"></i></button>
            </td>
            <td class="asiento-col-saldo text-center${saldosIniciales ? '' : ' d-none'}">
                <button type="button" class="btn btn-outline-primary btn-sm py-0 px-1 border-0 btn-saldos-linea" title="Ver saldo inicial y final de la cuenta"${tieneSaldo ? '' : ' disabled'}><i class="bi bi-calculator"></i></button>
            </td>
        `;

        tbody.appendChild(tr);

        // Eventos
        const inputDebe = tr.querySelector('.input-debe');
        const inputHaber = tr.querySelector('.input-haber');
        const searchInput = tr.querySelector('.cuenta-search');
        // Otra cuenta: los saldos mostrados ya no corresponden.
        searchInput.addEventListener('input', () => {
            if (tr.dataset.saldoIni === undefined) return;
            delete tr.dataset.saldoIni;
            delete tr.dataset.signo;
            const btnSaldos = tr.querySelector('.btn-saldos-linea');
            cerrarPopoverSaldos();
            if (btnSaldos) btnSaldos.disabled = true;
        });

        tr.querySelector('.btn-saldos-linea').addEventListener('click', function (ev) {
            ev.stopPropagation();
            mostrarPopoverSaldos(this, tr);
        });

        // Quitar la línea. El listener va acá y no como onclick en el HTML porque los
        // manejadores en línea se evalúan en el ámbito global: calcularTotales() vive dentro
        // de este IIFE, así que desde el atributo daba ReferenceError y la fila se borraba
        // dejando los totales, la diferencia y el cuadre contra el documento sin actualizar.
        tr.querySelector('.btn-eliminar-linea').addEventListener('click', function () {
            cerrarPopoverSaldos();
            tr.remove();
            calcularTotales();
        });

        inputDebe.addEventListener('input', function() {
            if (parseFloat(this.value) > 0) inputHaber.value = '0.00';
            calcularTotales();
        });

        inputDebe.addEventListener('blur', function() {
            if(!this.value) this.value = '0.00';
            this.value = parseFloat(this.value).toFixed(2);
        });

        inputHaber.addEventListener('input', function() {
            if (parseFloat(this.value) > 0) inputDebe.value = '0.00';
            calcularTotales();
        });

        inputHaber.addEventListener('blur', function() {
            if(!this.value) this.value = '0.00';
            this.value = parseFloat(this.value).toFixed(2);
        });

        setupAutocomplete(searchInput, tr.querySelector('.cuenta-id'), tr.querySelector('.cuenta-results'));
    };

    // Centro de costo / proyecto que la cuenta sugiere a la fecha del asiento (Plan de
    // Cuentas → periodos). Solo llena lo que la línea tiene vacío: nunca pisa lo que el
    // usuario ya eligió, y lo guardado sigue siendo lo de la línea.
    async function precargarDimension(tr, idCuenta) {
        if (!tr || !idCuenta || (!centrosCosto.length && !proyectos.length)) return;
        const selCentro = tr.querySelector('.centro-costo');
        const selProyecto = tr.querySelector('.proyecto');
        if ((!selCentro || selCentro.value) && (!selProyecto || selProyecto.value)) return;
        const fecha = document.getElementById('asiento_fecha')?.value || '';
        try {
            const resp = await fetch(`${API_ASIENTOS}/getDimensionSugeridaAjax?id_cuenta=${encodeURIComponent(idCuenta)}&fecha=${encodeURIComponent(fecha)}`);
            const json = await resp.json();
            // La línea pudo cambiar de cuenta mientras llegaba la respuesta.
            if (!json.ok || !json.data || tr.querySelector('.cuenta-id')?.value !== String(idCuenta)) return;
            const ponerSi = (sel, valor) => {
                if (sel && !sel.value && !sel.disabled && valor && sel.querySelector(`option[value="${valor}"]`)) sel.value = String(valor);
            };
            ponerSi(selCentro, json.data.id_centro_costo);
            ponerSi(selProyecto, json.data.id_proyecto);
        } catch (e) { }
    }

    function setupAutocomplete(input, hiddenInput, resultsDiv) {
        let timeout = null;

        input.addEventListener('input', function () {
            clearTimeout(timeout);
            const q = this.value.trim();
            // Editar el texto suelta la cuenta elegida: si no, borrar unas letras dejaría
            // guardada la cuenta anterior aunque el texto ya no la muestre. La cuenta es la que
            // decide si el asiento tiene su línea de cartera, así que al quedarse sin cuenta hay
            // que repintar el cuadre contra el documento.
            const teniaCuenta = hiddenInput.value !== '';
            hiddenInput.value = '';
            if (teniaCuenta) calcularTotales();
            if (q.length < 2) {
                resultsDiv.style.display = 'none';
                return;
            }

            timeout = setTimeout(async () => {
                try {
                    const resp = await fetch(`${API_CUENTAS}/searchAjaxCuentas?q=${encodeURIComponent(q)}&tipo=movimiento`);
                    const res = await resp.json();
                    if (res.ok && res.data.length > 0) {
                        resultsDiv.innerHTML = '';
                        res.data.forEach(item => {
                            const a = document.createElement('a');
                            a.href = '#';
                            a.className = 'list-group-item list-group-item-action py-1 px-2 small';
                            a.innerHTML = `<strong>${item.codigo}</strong> - ${item.nombre}`;
                            a.addEventListener('click', (e) => {
                                e.preventDefault();
                                input.value = `${item.codigo} - ${item.nombre}`;
                                hiddenInput.value = item.id;
                                resultsDiv.style.display = 'none';
                                // Cambiar de cuenta puede poner o quitar la línea de cartera
                                // del documento: hay que reevaluar el cuadre en vivo.
                                calcularTotales();
                                precargarDimension(input.closest('tr'), item.id);
                            });
                            resultsDiv.appendChild(a);
                        });
                        resultsDiv.style.display = 'block';
                    } else {
                        resultsDiv.style.display = 'none';
                    }
                } catch (e) { }
            }, 300);
        });

        document.addEventListener('click', function(e) {
            if(!input.contains(e.target) && !resultsDiv.contains(e.target)) {
                resultsDiv.style.display = 'none';
            }
        });
    }

    /**
     * Monto del asiento que debe reflejar el importe del documento origen. Si la empresa tiene
     * configurada la cuenta de cartera (por cobrar/por pagar) se mide sobre esas líneas; el
     * Debe total no sirve de referencia en ventas, porque también lleva costo de ventas y
     * descuento. Mismo criterio que AsientoContableRules::evaluarCuadreDocumento() en el
     * servidor, que es quien decide al guardar.
     */
    function montoComparableConDocumento() {
        const cuentas = (cuadreDocumento.cuentas_cartera || []).map(Number);
        const lado = cuadreDocumento.lado === 'haber' ? 'haber' : 'debe';

        let totalDebe = 0;
        let montoCartera = 0;
        let hayLineaCartera = false;

        document.querySelectorAll('#tbodyAsientoDetalles tr').forEach(tr => {
            const idCuenta = parseInt(tr.querySelector('.cuenta-id')?.value || 0, 10);
            totalDebe += parseFloat(tr.querySelector('.input-debe')?.value || 0);

            if (cuentas.length > 0 && cuentas.includes(idCuenta)) {
                hayLineaCartera = true;
                montoCartera += parseFloat(tr.querySelector(lado === 'haber' ? '.input-haber' : '.input-debe')?.value || 0);
            }
        });

        return hayLineaCartera
            ? { monto: montoCartera, base: 'cartera' }
            : { monto: totalDebe, base: cuentas.length > 0 ? 'sin_cartera' : 'total_debe' };
    }

    /** Fila "TOTAL DOCUMENTO" del pie del modal: solo existe en asientos con documento origen. */
    function renderCuadreDocumento() {
        const fila = document.getElementById('asientoFilaCuadreDoc');
        if (!fila) return;

        if (!cuadreDocumento) {
            fila.classList.add('d-none');
            return;
        }

        fila.classList.remove('d-none');

        const total = parseFloat(cuadreDocumento.total_documento || 0);
        const tolerancia = parseFloat(cuadreDocumento.tolerancia || 0.03);
        const doc = cuadreDocumento.etiqueta
                  + (cuadreDocumento.numero_documento ? ' ' + cuadreDocumento.numero_documento : '');

        document.getElementById('asientoCuadreDocEtiqueta').textContent = doc.toUpperCase();
        document.getElementById('asientoCuadreDocTotal').textContent = `$${total.toFixed(2)}`;

        const { monto, base } = montoComparableConDocumento();
        const dif = Math.abs(total - monto);
        const estado = document.getElementById('asientoCuadreDocEstado');

        if (base === 'sin_cartera') {
            estado.textContent = 'Falta la línea de la cuenta por ' + (cuadreDocumento.lado === 'haber' ? 'pagar' : 'cobrar');
            estado.className = 'small fw-bold text-danger';
        } else if (dif <= tolerancia) {
            estado.textContent = base === 'cartera'
                ? 'Coincide con la cartera del asiento'
                : 'Coincide con el total del asiento';
            estado.className = 'small text-success';
        } else {
            estado.textContent = (base === 'cartera' ? 'Cartera del asiento: ' : 'Asiento: ')
                               + monto.toFixed(2) + ' · diferencia: ' + dif.toFixed(2);
            estado.className = 'small fw-bold text-danger';
        }
    }

    /**
     * Línea con valor y SIN cuenta contable: se pinta en rojo (clase `asiento-linea-sin-cuenta`,
     * estilo común en app.css, el mismo de la pestaña «Asiento contable» de los documentos).
     * Se reevalúa en cada calcularTotales(): al elegir la cuenta la marca se quita sola.
     */
    function marcarLineasSinCuenta() {
        document.querySelectorAll('#tbodyAsientoDetalles tr').forEach(tr => {
            const inp = tr.querySelector('.cuenta-search');
            const hid = tr.querySelector('.cuenta-id');
            if (!inp || !hid) return;
            const d = parseFloat(tr.querySelector('.input-debe')?.value || 0) || 0;
            const h = parseFloat(tr.querySelector('.input-haber')?.value || 0) || 0;
            const sinCuenta = !hid.value && (d > 0 || h > 0);
            tr.classList.toggle('asiento-linea-sin-cuenta', sinCuenta);
            if (sinCuenta) {
                inp.title = 'Falta la cuenta contable de esta línea';
                inp.placeholder = 'Falta la cuenta contable: buscar cuenta...';
            } else if (inp.title) {
                inp.title = '';
                inp.placeholder = 'Buscar cuenta...';
            }
        });
    }

    // Únicos orígenes que se pueden guardar sin cuadrar (quedan en borrador): los hechos directamente
    // desde Estados Financieros. El servidor aplica la misma regla: AsientoContableRules::ORIGENES_SIN_CUADRAR.
    const ORIGENES_SIN_CUADRAR = ['ajuste_eeff'];
    const puedeQuedarSinCuadrar = () =>
        ORIGENES_SIN_CUADRAR.includes(document.getElementById('asiento_modulo_origen').value);

    function calcularTotales() {
        let totDebe = 0;
        let totHaber = 0;
        let itemCount = 0;

        marcarLineasSinCuenta();

        document.querySelectorAll('.input-debe').forEach(el => {
            totDebe += parseFloat(el.value || 0);
            itemCount++;
        });
        document.querySelectorAll('.input-haber').forEach(el => totHaber += parseFloat(el.value || 0));

        document.getElementById('asientoTotalDebe').textContent = `$${totDebe.toFixed(2)}`;
        document.getElementById('asientoTotalHaber').textContent = `$${totHaber.toFixed(2)}`;

        const countSpan = document.getElementById('m-count-items-asiento');
        if (countSpan) countSpan.textContent = itemCount;

        const dif = Math.abs(totDebe - totHaber).toFixed(2);
        const elDif = document.getElementById('asientoDiferencia');
        const cuadrado = dif === '0.00' && totDebe > 0;

        if (cuadrado) {
            elDif.textContent = 'CUADRADO';
            elDif.className = 'text-center fw-bold fs-6 text-success';
        } else {
            elDif.textContent = `-$${dif}`;
            elDif.className = 'text-center fw-bold fs-6 text-warning';
        }

        // Sin cuadrar solo se guardan, como 'borrador'/temporal, los asientos hechos desde Estados
        // Financieros; en los demás ASIENTO_guardar() lo impide.
        // No tocar el estado si el asiento cargado ya está 'anulado': eso se maneja aparte con
        // Anular/Restablecer, no debe cambiar solo porque se edite un monto.
        const estadoInput = document.getElementById('asiento_estado');
        const estadoLabel = document.getElementById('asiento_estado_label');
        if (estadoInput && estadoInput.value !== 'anulado') {
            estadoInput.value = cuadrado ? 'contabilizado' : 'borrador';
            if (estadoLabel) estadoLabel.value = cuadrado ? 'Contabilizado'
                : (puedeQuedarSinCuadrar() ? 'Borrador (temporal)' : 'Sin cuadrar');
        }

        pintarTipo(); // todas las formas de abrir el asiento terminan aquí
        renderCuadreDocumento();
        cerrarPopoverSaldos(); // si cambian los montos, el saldo final mostrado ya no vale
    }

    function formatoSaldo(v) {
        let n = parseFloat(v) || 0;
        if (Math.abs(n) < 0.005) n = 0; // sin «-0.00» por residuos de coma flotante
        return n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    /**
     * Saldos de una línea: inicial = saldo de la cuenta antes del asiento; final = inicial + lo
     * que mueven TODAS las líneas de esa cuenta en el asiento (por su naturaleza). Se calcula con
     * los valores de la pantalla en el momento del clic, así que acompaña la edición. Mismo valor
     * que el Mayor tras la última línea del asiento en esa cuenta. null = la línea no tiene saldo.
     */
    function saldosDeFila(tr) {
        if (tr.dataset.saldoIni === undefined) return null;
        const cta = tr.querySelector('.cuenta-id')?.value || '';
        let mov = 0;
        document.querySelectorAll('#tbodyAsientoDetalles tr').forEach(f => {
            if (f.dataset.saldoIni === undefined) return;
            if ((f.querySelector('.cuenta-id')?.value || '') !== cta) return;
            const de = parseFloat(f.querySelector('.input-debe')?.value || 0) || 0;
            const ha = parseFloat(f.querySelector('.input-haber')?.value || 0) || 0;
            mov += de - ha;
        });
        const ini = parseFloat(tr.dataset.saldoIni);
        return { ini, fin: ini + parseInt(tr.dataset.signo, 10) * mov };
    }

    // Popover de la columna «Saldos»: uno abierto a la vez; se cierra al hacer clic fuera,
    // al cambiar montos o cuenta, al quitar la línea y al cerrar el modal.
    let popoverSaldos = null;

    function cerrarPopoverSaldos() {
        if (!popoverSaldos) return;
        popoverSaldos.dispose();
        popoverSaldos = null;
    }

    function mostrarPopoverSaldos(btn, tr) {
        const abiertoEnEste = popoverSaldos && popoverSaldos._element === btn;
        cerrarPopoverSaldos();
        if (abiertoEnEste) return; // segundo clic en el mismo botón: solo cierra
        const s = saldosDeFila(tr);
        if (!s || typeof bootstrap === 'undefined' || !bootstrap.Popover) return;
        const cuenta = tr.querySelector('.cuenta-search')?.value || '';
        const esc = (t) => String(t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const contenido = `
            <div class="small text-muted mb-1 text-truncate" style="max-width:240px;">${esc(cuenta)}</div>
            <table class="table table-sm mb-0 small" style="min-width:200px;">
                <tr><td class="text-muted border-0 ps-0">Saldo inicial</td><td class="text-end border-0 pe-0">${formatoSaldo(s.ini)}</td></tr>
                <tr><td class="fw-semibold border-0 ps-0">Saldo final</td><td class="text-end fw-semibold border-0 pe-0">${formatoSaldo(s.fin)}</td></tr>
            </table>`;
        popoverSaldos = new bootstrap.Popover(btn, {
            container: document.getElementById('modalAsientoContable') || 'body',
            html: true,
            sanitize: false,
            trigger: 'manual',
            placement: 'left',
            title: 'Saldos de la cuenta',
            content: contenido,
        });
        popoverSaldos.show();
    }

    document.addEventListener('click', (ev) => {
        if (!popoverSaldos) return;
        if (ev.target.closest('.popover') || ev.target.closest('.btn-saldos-linea')) return;
        cerrarPopoverSaldos();
    });
    // Delegado: en algunas vistas este JS se carga antes que el HTML del modal.
    document.addEventListener('hide.bs.modal', (ev) => {
        if (ev.target && ev.target.id === 'modalAsientoContable') cerrarPopoverSaldos();
    });

    window.ASIENTO_guardar = async function () {
        const id = document.getElementById('asiento_id').value;
        const url = id ? `${API_ASIENTOS}/update` : `${API_ASIENTOS}/store`;

        const detalles = [];
        let error = false;

        document.querySelectorAll('#tbodyAsientoDetalles tr').forEach((tr) => {
            const idCuenta = tr.querySelector('.cuenta-id').value;
            if (!idCuenta) {
                error = true;
                tr.querySelector('.cuenta-search').classList.add('is-invalid');
            } else {
                tr.querySelector('.cuenta-search').classList.remove('is-invalid');
            }

            detalles.push({
                id_cuenta_contable: idCuenta,
                id_centro_costo: tr.querySelector('.centro-costo').value,
                id_proyecto: tr.querySelector('.proyecto').value,
                documento_referencia: tr.querySelector('.doc-ref').value,
                referencia_detalle: tr.querySelector('.ref-detalle').value,
                debe: tr.querySelector('.input-debe').value,
                haber: tr.querySelector('.input-haber').value
            });
        });

        if (error) {
            await swalWarning('Debe seleccionar una cuenta contable válida en todas las filas.');
            return;
        }

        const suma = (campo) => detalles.reduce((t, d) => t + (parseFloat(d[campo]) || 0), 0);
        const debe = suma('debe');
        const haber = suma('haber');
        const diferencia = Math.abs(debe - haber).toFixed(2);
        if (diferencia !== '0.00' && !puedeQuedarSinCuadrar()) {
            await swalWarning(`El asiento no cuadra: Debe ${debe.toFixed(2)}, Haber ${haber.toFixed(2)}, diferencia ${diferencia}. Corríjalo para poder guardarlo.`);
            return;
        }

        // La copia pudo volver a la fecha y concepto del original editando el formulario.
        if (esCopiaIdentica(document.getElementById('asiento_fecha').value,
                            document.getElementById('asiento_concepto').value)) {
            await swalWarning('La copia no puede ser idéntica al asiento original: cambie la fecha o el concepto.');
            return;
        }

        const btn = document.getElementById('btnGuardarAsiento');
        const textOrig = btn.innerHTML;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Guardando...';
        btn.disabled = true;

        const fd = new FormData(document.getElementById('formAsientoContable'));
        fd.append('detalles_json', JSON.stringify(detalles));

        try {
            // Gancho opcional de la pantalla que abrió el modal (p. ej. Estados Financieros muestra
            // avisos antes de guardar un ajuste). Si devuelve false, no se guarda. Va con el botón ya
            // deshabilitado, para que un doble clic no lo dispare dos veces.
            if (typeof window.ASIENTO_antesDeGuardar === 'function') {
                const seguir = await window.ASIENTO_antesDeGuardar({
                    id: id ? Number(id) : 0,
                    modulo_origen: document.getElementById('asiento_modulo_origen').value,
                    fecha: document.getElementById('asiento_fecha').value,
                    estado: document.getElementById('asiento_estado').value,
                    detalles,
                });
                if (seguir === false) return;
            }
            let resp = await fetch(url, { method: 'POST', body: fd });
            let res = await resp.json();

            // El asiento no refleja el importe del documento origen (factura, compra, …). No se
            // impide guardarlo —puede haber un ajuste legítimo—, pero se avisa y la confirmación
            // queda registrada en la auditoría del sistema. También pide confirmar una segunda
            // apertura en el mismo año: el servidor manda entonces su propio título y campo.
            if (!res.ok && res.requiere_confirmacion) {
                const confirmar = await Swal.fire({
                    icon: 'warning',
                    title: res.titulo || 'El asiento no cuadra con el documento',
                    text: res.mensaje,
                    showCancelButton: true,
                    confirmButtonText: 'Guardar de todos modos',
                    cancelButtonText: 'Revisar el asiento',
                    confirmButtonColor: '#d33',
                    reverseButtons: true,
                });
                if (!confirmar.isConfirmed) {
                    return;
                }
                fd.append(res.campo_confirmar || 'confirmar_descuadre', '1');
                resp = await fetch(url, { method: 'POST', body: fd });
                res = await resp.json();
            }

            if (res.ok) {
                const estadoGuardado = document.getElementById('asiento_estado').value;
                // Hook genérico para que quien haya abierto el modal (p. ej. la Declaración de
                // IVA/Retenciones) reaccione al guardado sin que este archivo sepa nada de ellos.
                document.dispatchEvent(new CustomEvent('asiento:guardado', {
                    detail: {
                        id: res.id,
                        estado: estadoGuardado,
                        modulo_origen: document.getElementById('asiento_modulo_origen').value,
                        id_referencia_origen: document.getElementById('asiento_id_referencia_origen').value,
                    }
                }));
                if (window.cambiarPaginaAjax) window.cambiarPaginaAjax(window.currentPage || 1);
                if (modalInstance) modalInstance.hide();
                const msg = estadoGuardado === 'borrador'
                    ? 'Guardado como borrador (temporal). Complételo y vuelva a guardar cuando esté cuadrado para registrarlo.'
                    : (res.msg || 'Asiento registrado correctamente.');
                await swalExito(msg);
            } else {
                await swalError(res.error || 'Error al guardar el asiento.');
            }
        } catch (e) {
            console.error(e);
            await swalError('Error de red. Verifique su conexión e intente nuevamente.');
        } finally {
            btn.innerHTML = textOrig;
            btn.disabled = false;
            calcularTotales();
        }
    };

    window.ASIENTO_exportarPdf = function() {
        const id = document.getElementById('asiento_id').value;
        if (!id) return;
        CMG_pdfDocumento(`${API_ASIENTOS}/exportarPdfAjax?id=${id}`);
    };

    window.ASIENTO_exportarExcel = function() {
        const id = document.getElementById('asiento_id').value;
        if (!id) return;
        CMG_descargar(`${API_ASIENTOS}/exportarExcelAjax?id=${id}`);
    };

    window.ASIENTO_verDocumentoOrigen = function() {
        const modulo = document.getElementById('asiento_modulo_origen').value;
        const idRef = document.getElementById('asiento_id_referencia_origen').value;
        if (!modulo || modulo === 'manual' || !idRef) return;
        if (typeof window.DOCORIGEN_abrirModal === 'function') {
            window.DOCORIGEN_abrirModal(modulo, idRef);
        }
    };

    window.ASIENTO_anular = async function() {
        const id = document.getElementById('asiento_id').value;
        if (!id) return;

        const confirmacion = await Swal.fire({
            title: '¿Anular asiento?',
            text: 'Esta acción no se puede deshacer. El asiento quedará marcado como anulado.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="bi bi-x-circle me-1"></i> Sí, anular',
            cancelButtonText: 'Cancelar',
        });

        if (!confirmacion.isConfirmed) return;

        const fd = new FormData();
        fd.append('id', id);

        try {
            const resp = await fetch(`${API_ASIENTOS}/anular`, { method: 'POST', body: fd });
            const res = await resp.json();
            if (res.ok) {
                if (window.cambiarPaginaAjax) window.cambiarPaginaAjax(window.currentPage || 1);
                if (modalInstance) modalInstance.hide();
                document.dispatchEvent(new CustomEvent('asiento:anulado', { detail: { id: Number(id) } }));
                await swalExito(res.msg || 'Asiento anulado correctamente.');
            } else {
                await swalError(res.error || 'Error al anular el asiento.');
            }
        } catch (e) {
            console.error(e);
            await swalError('Error de red. Verifique su conexión e intente nuevamente.');
        }
    };

    window.ASIENTO_restablecer = async function() {
        const id = document.getElementById('asiento_id').value;
        if (!id) return;

        const confirmacion = await Swal.fire({
            title: '¿Restablecer asiento?',
            text: 'El asiento volverá al estado Contabilizado.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#198754',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="bi bi-arrow-counterclockwise me-1"></i> Sí, restablecer',
            cancelButtonText: 'Cancelar',
        });

        if (!confirmacion.isConfirmed) return;

        const fd = new FormData();
        fd.append('id', id);

        try {
            const resp = await fetch(`${API_ASIENTOS}/restablecer`, { method: 'POST', body: fd });
            const res = await resp.json();
            if (res.ok) {
                if (window.cambiarPaginaAjax) window.cambiarPaginaAjax(window.currentPage || 1);
                if (modalInstance) modalInstance.hide();
                await swalExito(res.msg || 'Asiento restablecido correctamente.');
            } else {
                await swalError(res.error || 'Error al restablecer el asiento.');
            }
        } catch (e) {
            console.error(e);
            await swalError('Error de red. Verifique su conexión e intente nuevamente.');
        }
    };

})();
