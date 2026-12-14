<?php
$vistaConfigInv = \App\Helpers\PreferenciasHelper::getPreferenciasVista('inventario');
echo \App\Helpers\PreferenciasHelper::renderEstilosPestanasOcultas($vistaConfigInv, 'estiloVistaPestanasInv');
?>
<style>
    /* Dropdown predictivo del buscador de productos: se superpone sobre el formulario del modal.
       Autónomo (no depende de estilos del index.php). El contenedor padre tiene position-relative. */
    #modalAjuste .dropdown-predictivo {
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        z-index: 1080;
        max-height: 240px;
        overflow-y: auto;
        background: #fff;
        border: 1px solid #dee2e6;
        border-radius: .375rem;
        box-shadow: 0 .5rem 1rem rgba(0, 0, 0, .15);
    }
    #modalAjuste .predictivo-item {
        cursor: pointer;
        font-size: 0.85rem;
        padding: 8px 12px;
        border-bottom: 1px solid #f1f1f1;
        background: #fff;
    }
    #modalAjuste .predictivo-item:last-child { border-bottom: 0; }
    #modalAjuste .predictivo-item:hover,
    #modalAjuste .predictivo-item.active {
        background-color: #f8f9fa;
        color: #0d6efd;
    }
    #modalAjuste .predictivo-item .item-codigo {
        font-weight: bold;
        color: #6c757d;
        margin-right: 8px;
    }
</style>
<!-- Modal para Nuevo Movimiento de Inventario -->
<div class="modal fade" id="modalAjuste" tabindex="-1" aria-labelledby="modalAjusteLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold text-dark" id="modalAjusteLabel">
                    <i class="bi bi-arrow-left-right text-primary me-2"></i>Registrar Movimiento
                </h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <!-- Barra de Acciones Superior -->
                <div class="px-3 py-2 bg-light border-bottom d-flex gap-1 align-items-center flex-wrap">
                    <button type="button" class="btn btn-outline-danger btn-sm px-2 d-none" id="ajuste_btn_pdf" title="Imprimir comprobante del movimiento (PDF)">
                        <i class="bi bi-file-earmark-pdf fs-6"></i>
                    </button>
                    <span class="small text-muted" id="ajuste_acciones_vacio">Guarde el movimiento para habilitar las acciones del documento.</span>
                </div>

                <form id="formAjuste">
                    <input type="hidden" name="id" id="ajuste_id_mov">

                    <!-- Pestañas -->
                    <div class="d-flex align-items-center bg-light px-3 pt-2">
                        <ul class="nav nav-tabs border-bottom-0 flex-grow-1 tab-pestaña" id="tabsInventario" role="tablist">
                            <li class="nav-item" role="presentation">
                                <a class="nav-link active py-2 small" id="tab-inv-general-btn" data-bs-toggle="tab" href="#pane-inv-general" role="tab">
                                    <i class="bi bi-box-seam me-1"></i> General
                                </a>
                            </li>
                            <?php if (\App\Helpers\AsientoPestana::puedeVer()): // solo con acceso a Contabilidad → Asientos Contables ?>
                            <li class="nav-item" role="presentation">
                                <a class="nav-link py-2 small" id="tab-inv-asiento-btn" data-bs-toggle="tab" data-bs-target="#pane-inv-asiento" href="#pane-inv-asiento" role="tab">
                                    <i class="bi bi-calculator me-1"></i> Asiento contable
                                </a>
                            </li>
                            <?php endif; ?>
                        </ul>
                        <div class="ms-2">
                            <?php
                            // La pestaña del asiento solo es configurable si el usuario la ve.
                            $pestanasConfigInv = \App\Helpers\AsientoPestana::puedeVer()
                                ? ['pane-inv-asiento' => 'Asiento contable']
                                : [];
                            if ($pestanasConfigInv) {
                                echo \App\Helpers\PreferenciasHelper::renderDropdownPestanas($pestanasConfigInv, $vistaConfigInv ?? [], 'inventario', '__pestanas_ocultas__', 'estiloVistaPestanasInv');
                            }
                            ?>
                        </div>
                    </div>
                    <div class="border-bottom bg-light mb-0"></div>

                    <div class="tab-content border-top px-4 py-4" id="tabsInventarioContent">
                        <div class="tab-pane fade show active" id="pane-inv-general" role="tabpanel">
                            <div class="row g-3">
                                <!-- Producto -->
                                <div class="col-md-8 position-relative">
                                    <label class="form-label small fw-bold text-muted">Producto <span class="text-danger">*</span></label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                                        <input type="text" id="ajuste_busqueda_prod" class="form-control" placeholder="Buscar por código o nombre..." autocomplete="off" required>
                                        <input type="hidden" name="id_producto" id="ajuste_id_producto" required>
                                    </div>
                                    <div id="ajuste_resultados_prod" class="dropdown-predictivo border-0 shadow-sm p-0 d-none"></div>
                                </div>

                                <!-- Bodega -->
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold text-muted">Bodega <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('inventario', 'ajuste_id_bodega', 'id_bodega') ?> <span class="text-danger">*</span></label>
                                    <select name="id_bodega" id="ajuste_id_bodega" class="form-select form-select-sm" required>
                                        <option value="">Seleccione bodega...</option>
                                        <?php foreach($bodegas as $b): ?>
                                            <option value="<?= $b['id'] ?>"><?= $b['nombre'] ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-12"><hr class="my-1 opacity-25"></div>

                                <!-- Movimiento -->
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold text-muted">Tipo Movimiento <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('inventario', 'ajuste_tipo_mov', 'tipo_movimiento') ?> <span class="text-danger">*</span></label>
                                    <select name="tipo_movimiento" id="ajuste_tipo_mov" class="form-select form-select-sm fw-bold" required>
                                        <option value="entrada">ENTRADA (+)</option>
                                        <option value="salida">SALIDA (-)</option>
                                    </select>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label small fw-bold text-muted">Cantidad <span class="text-danger">*</span> 
                                        <span id="ajuste_stock_info" class="badge bg-secondary bg-opacity-10 text-secondary border d-none ms-1">Stock: 0</span>
                                    </label>
                                    <input type="number" name="cantidad" id="ajuste_cantidad" class="form-control form-control-sm text-end fw-bold" step="0.01" min="0.01" required>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label small fw-bold text-muted">Costo Unitario</label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-light">$</span>
                                        <input type="number" name="costo_unitario" id="ajuste_costo" class="form-control text-end" step="0.000001" min="0">
                                    </div>
                                </div>

                                <!-- Unidad de Medida -->
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-muted">Unidad de Medida <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('inventario', 'ajuste_id_medida', 'id_medida') ?> <span class="text-danger">*</span></label>
                                    <select name="id_medida" id="ajuste_id_medida" class="form-select form-select-sm" required>
                                        <option value="">Seleccione medida...</option>
                                    </select>
                                </div>

                                <!-- Lote y Caducidad -->
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-muted">Número de Lote</label>
                                    <div id="ajuste_lote_container">
                                        <input type="text" name="numero_lote" id="ajuste_lote_input" class="form-control form-control-sm" placeholder="Ej: LOT-2024-001">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-muted">Fecha de Caducidad</label>
                                    <input type="date" name="fecha_caducidad" class="form-control form-control-sm">
                                </div>

                                <?php
                                // NUP / serial: este modal no los registra (se registran desde cargas de
                                // inventario, compras o importaciones). Al editar un movimiento que ya
                                // tiene NUP se muestra y se reenvía tal cual: sin el campo, guardar lo borraba.
                                ?>
                                <div class="col-12 d-none" id="ajuste_div_nup">
                                    <label class="form-label small fw-bold text-muted">NUP / Serial</label>
                                    <input type="text" id="ajuste_nup_ver" class="form-control form-control-sm font-monospace" readonly>
                                    <input type="hidden" name="nup" id="ajuste_nup">
                                </div>

                                <!-- Observaciones -->
                                <div class="col-12">
                                    <label class="form-label small fw-bold text-muted">Observaciones / Motivo</label>
                                    <textarea name="observaciones" class="form-control form-control-sm" rows="2" placeholder="Describa el motivo del ajuste..."></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- PESTAÑA ASIENTO CONTABLE (ajustes del módulo: AjusteInventarioAsientoService) -->
                        <?php if (\App\Helpers\AsientoPestana::puedeVer()): ?>
                        <div class="tab-pane fade" id="pane-inv-asiento" role="tabpanel">
                            <?php $prefijo = 'inv'; require MVC_APP . '/views/partials/asiento_tab.php'; ?>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div id="ajuste_mensaje" class="alert mx-3 mb-3 py-2 small d-none shadow-sm border-0"></div>

                    <div class="modal-footer justify-content-between bg-light border-top p-2">
                        <div>
                            <?php if ($perm['eliminar']): ?>
                                <button type="button" id="ajuste_btn_eliminar" class="btn btn-outline-danger btn-sm px-3 d-none">
                                    <i class="bi bi-slash-circle me-1"></i> Anular
                                </button>
                                <button type="button" id="ajuste_btn_habilitar" class="btn btn-outline-success btn-sm px-3 d-none">
                                    <i class="bi bi-arrow-counterclockwise me-1"></i> Habilitar
                                </button>
                            <?php endif; ?>
                        </div>
                        <div>
                            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">
                                <i class="fa-solid fa-xmark me-1"></i>Cerrar
                            </button>
                            <button type="submit" id="ajuste_btn_guardar" class="btn btn-primary btn-sm px-4">
                                <i class="bi bi-check2-circle me-1"></i> Confirmar Registro
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    // ─── Helpers SweetAlert (compartidos por el modal y el listado de inventario) ───
    window.INV_toast = function(icon, title) {
        Swal.fire({
            toast: true, position: 'top-end', icon, title,
            showConfirmButton: false, timer: 2800, timerProgressBar: true
        });
    };
    window.INV_error = function(html) {
        return Swal.fire({ icon: 'error', title: 'Error', html, confirmButtonColor: '#0d6efd', confirmButtonText: 'Aceptar' });
    };
    window.INV_confirm = function(opts) {
        return Swal.fire(Object.assign({
            icon: 'warning', showCancelButton: true,
            confirmButtonColor: '#dc3545', cancelButtonColor: '#6c757d',
            confirmButtonText: 'Sí, continuar', cancelButtonText: 'Cancelar'
        }, opts || {}));
    };

    (function() {
        // Editar un movimiento existente exige permiso de modificar (el servidor también lo valida).
        const INV_PUEDE_ACTUALIZAR = <?= !empty($perm['actualizar']) ? 'true' : 'false' ?>;
        const form = document.getElementById('formAjuste');
        const inputBusqueda = document.getElementById('ajuste_busqueda_prod');
        const inputIdProd = document.getElementById('ajuste_id_producto');
        const resDiv = document.getElementById('ajuste_resultados_prod');
        const divNup = document.getElementById('ajuste_div_nup');
        const inputNup = document.getElementById('ajuste_nup');
        const inputNupVer = document.getElementById('ajuste_nup_ver');
        const resMsg = document.getElementById('ajuste_mensaje');
        const selectTipoMov = document.getElementById('ajuste_tipo_mov');
        const selectBodega = document.getElementById('ajuste_id_bodega');
        const selectMedida = document.getElementById('ajuste_id_medida');
        const inputLote = document.getElementById('ajuste_lote_input');
        const inputCaducidad = document.querySelector('input[name="fecha_caducidad"]');
        const inputCosto = document.getElementById('ajuste_costo');
        const loteContainer = document.getElementById('ajuste_lote_container');

        const btnGuardar = document.getElementById('ajuste_btn_guardar');
        const btnEliminar = document.getElementById('ajuste_btn_eliminar');
        const btnPdf = document.getElementById('ajuste_btn_pdf');
        const avisoAcciones = document.getElementById('ajuste_acciones_vacio');

        // Las acciones de documento solo tienen sentido sobre un movimiento ya guardado.
        function mostrarAccionesDocumento(mostrar) {
            if (btnPdf) btnPdf.classList.toggle('d-none', !mostrar);
            if (avisoAcciones) avisoAcciones.classList.toggle('d-none', mostrar);
        }

        // ── Pestaña «Asiento contable» (public/js/modulos/asiento_contable_tab.js) ──
        // Solo existe con acceso a Contabilidad → Asientos Contables. soloRegistrado: muestra el
        // asiento ya generado; si falta, getAsientoSugeridoAjax intenta generarlo y dice por qué no.
        let invAsientoTab = null;
        function cargarAsientoMovimiento(id) {
            if (!document.getElementById('inv-asiento-tbody') || typeof window.crearAsientoTab !== 'function') return;
            if (!invAsientoTab) {
                invAsientoTab = window.crearAsientoTab({
                    prefijo: 'inv',
                    moduloOrigen: 'ajuste_inventario',
                    soloRegistrado: true,
                    previewUrl: `<?= BASE_URL ?>/modulos/inventario/getAsientoSugeridoAjax`,
                    cuentasUrl: `<?= BASE_URL ?>/modulos/plan-cuentas/searchAjaxCuentas`,
                    asientosUrl: `<?= BASE_URL ?>/modulos/asientos-contables`
                });
            }
            invAsientoTab.cargar(id || 0);
        }
        // Enter dentro de la tabla del asiento no debe enviar el formulario del movimiento.
        const paneAsiento = document.getElementById('pane-inv-asiento');
        if (paneAsiento) {
            paneAsiento.addEventListener('keydown', e => {
                if (e.key === 'Enter' && e.target.tagName === 'INPUT') e.preventDefault();
            });
        }
        let timerBusqueda;
        let modalObj = null;
        const spanStock = document.getElementById('ajuste_stock_info');
        const inputCant = document.getElementById('ajuste_cantidad');

        let stockActualGlobal = 0;
        let stockActualLote = null; // null significa que no hay lote seleccionado o no aplica
        let listaLotes = [];
        let originalId = null;
        let originalQty = 0;
        let originalTipo = '';
        // Movimiento de un documento (compra, consignación, reingreso, factura): se
        // edita todo menos producto y tipo: el submit va a editarDocumentoAjax, no a ajusteAjax.
        let modoCorreccion = false;
        let corrigiendo = false;

        const inputIdMov = document.getElementById('ajuste_id_mov');
        const modalLabel = document.getElementById('modalAjusteLabel');

        window.abrirModalAjuste = async function(id = null) {
            if (!modalObj) {
                const modalEl = document.getElementById('modalAjuste');
                if (modalEl) modalObj = new bootstrap.Modal(modalEl);
            }
            
            if (modalObj) {
                form.reset();
                inputIdMov.value = '';
                inputIdProd.value = '';
                resMsg.className = 'alert mx-3 mb-3 py-2 small d-none shadow-sm border-0';
                divNup.classList.add('d-none');
                inputNup.value = '';
                inputNupVer.value = '';
                spanStock.classList.add('d-none');
                btnGuardar.disabled = false;
                btnGuardar.classList.remove('d-none');
                modoCorreccion = false;
                stockActualGlobal = 0;
                costoFicha = null;
                costoPrecargado = false;
                restablecerCampoLote();
                if (btnEliminar) btnEliminar.classList.add('d-none');
                if (btnHabilitar) btnHabilitar.classList.add('d-none');
                mostrarAccionesDocumento(false);
                form.querySelectorAll('input, select, textarea').forEach(el => el.disabled = false);
                const tabGeneral = document.getElementById('tab-inv-general-btn');
                if (tabGeneral) bootstrap.Tab.getOrCreateInstance(tabGeneral).show();
                cargarAsientoMovimiento(id || 0);

                if (id) {
                    modalLabel.innerHTML = `<i class="bi bi-pencil-square me-2"></i>Editar Movimiento`;
                    btnGuardar.innerHTML = `<i class="bi bi-save me-1"></i>Guardar Cambios`;
                    try {
                        const resp = await fetch(`<?= BASE_URL ?>/modulos/inventario/getByIdAjax?id=${id}`);
                        const json = await resp.json();
                        if (json.ok) {
                            const d = json.data;
                            originalId = d.id;
                            originalQty = Math.abs(parseFloat(d.cantidad));
                            originalTipo = d.tipo_movimiento;

                            inputIdMov.value = d.id;
                            mostrarAccionesDocumento(true);
                            inputIdProd.value = d.id_producto;
                            inputBusqueda.value = `[${d.producto_codigo}] ${d.producto_nombre}`;
                            selectBodega.value = d.id_bodega;
                            selectTipoMov.value = d.tipo_movimiento;
                            inputCant.value = originalQty;
                            document.querySelector('input[name="costo_unitario"]').value = d.costo_unitario;
                            document.querySelector('textarea[name="observaciones"]').value = d.observaciones;
                            
                            // Siempre (aunque el movimiento no guarde unidad): la corrección de
                            // cantidad necesita el selector para escribir en otra unidad.
                            await cargarMedidasProducto(d.id_producto, d.id_medida || null);
                                
                            if (d.numero_lote) {
                                await verificarCargaDatos(); 
                                const selectLote = document.getElementById('ajuste_lote_select');
                                if (selectLote) {
                                    selectLote.value = d.numero_lote;
                                    seleccionarLote(d.numero_lote);
                                } else {
                                    const inputLoteText = document.getElementById('ajuste_lote_input');
                                    if (inputLoteText) inputLoteText.value = d.numero_lote;
                                }
                            }
                            if (d.fecha_caducidad) {
                                inputCaducidad.value = d.fecha_caducidad.split(' ')[0];
                            }
                            if (d.nup) {
                                inputNup.value = d.nup;
                                inputNupVer.value = d.nup;
                                divNup.classList.remove('d-none');
                            }

                            const estaAnulado = d.eliminado === true || d.eliminado === 't';
                            if (estaAnulado) {
                                // Un movimiento anulado no se edita: solo se puede habilitar de vuelta.
                                if (btnEliminar) btnEliminar.classList.add('d-none');
                                if (btnHabilitar) btnHabilitar.classList.remove('d-none');
                                btnGuardar.classList.add('d-none');
                                form.querySelectorAll('input, select, textarea').forEach(el => el.disabled = true);
                                resMsg.className = 'alert mx-3 mb-3 py-2 small alert-secondary border-0 shadow-sm';
                                resMsg.innerHTML = '<i class="bi bi-slash-circle me-1"></i> Este movimiento está <strong>ANULADO</strong> y no afecta el stock actual.';
                                resMsg.classList.remove('d-none');
                            } else {
                                // editable/anulable los calcula el servidor (InventarioService::marcarEdicion)
                                // con las mismas reglas que valida al guardar o anular. Si no vienen (falló
                                // el cálculo), se comporta como antes y decide el servidor al guardar.
                                const puedeEditar = d.editable !== false && INV_PUEDE_ACTUALIZAR;
                                if (btnEliminar) btnEliminar.classList.toggle('d-none', d.anulable === false);
                                if (btnHabilitar) btnHabilitar.classList.add('d-none');
                                if (d.editable === false && d.corregible_cantidad) {
                                    // Lo generó un documento (compra, consignación, reingreso, factura):
                                    // se edita todo menos el producto y el tipo de movimiento.
                                    modoCorreccion = true;
                                    inputBusqueda.disabled = true;
                                    selectTipoMov.disabled = true;
                                    btnGuardar.innerHTML = '<i class="bi bi-save me-1"></i>Guardar Cambios';
                                    resMsg.className = 'alert mx-3 mb-3 py-2 small alert-info border-0 shadow-sm';
                                    resMsg.innerHTML = '<i class="bi bi-info-circle me-1"></i><strong>Movimiento de un documento:</strong> '
                                        + 'se puede editar todo menos el producto y el tipo. Cantidad y costo van en la unidad elegida '
                                        + '(6 CAJA X25 = 150; el costo, por caja). Costo vacío = se mantiene el costo total. '
                                        + 'Solo cambia el inventario: el documento conserva sus datos. Si la compra que ingresó el '
                                        + 'producto también está mal, corrígela primero.';
                                    resMsg.classList.remove('d-none');
                                } else if (!puedeEditar) {
                                    btnGuardar.classList.add('d-none');
                                    form.querySelectorAll('input, select, textarea').forEach(el => el.disabled = true);
                                    const motivo = d.editable === false
                                        ? d.motivo_bloqueo
                                        : 'No tiene permiso para modificar movimientos de inventario.';
                                    resMsg.className = 'alert mx-3 mb-3 py-2 small alert-warning border-0 shadow-sm';
                                    resMsg.innerHTML = '<i class="bi bi-lock-fill me-1"></i><strong>Solo lectura.</strong> ';
                                    resMsg.append(document.createTextNode(motivo || 'Este movimiento no se puede editar desde Inventario.'));
                                    resMsg.classList.remove('d-none');
                                }
                            }
                        }
                    } catch (e) {
                        console.error('Error al cargar datos:', e);
                    }
                } else {
                    originalId = null;
                    originalQty = 0;
                    originalTipo = '';
                    modalLabel.innerHTML = `<i class="bi bi-plus-lg me-2"></i>Registrar Movimiento`;
                    btnGuardar.innerHTML = `<i class="bi bi-check-lg me-1"></i>Confirmar Registro`;
                    aplicarFavoritosNuevo();
                }

                modalObj.show();
            } else {
                console.error('No se pudo inicializar el modal: elemento #modalAjuste no encontrado.');
            }
        };

        // Mantener compatibilidad con el botón "Nuevo"
        window.abrirModalNuevoAjuste = () => window.abrirModalAjuste();

        // Aplica los valores favoritos del usuario al registrar un movimiento nuevo.
        // (La medida se aplica en cargarMedidasProducto, tras cargar las opciones.)
        function aplicarFavoritosNuevo() {
            if (typeof APP_FAVORITOS === 'undefined') return;
            if (APP_FAVORITOS.id_bodega) {
                selectBodega.value = APP_FAVORITOS.id_bodega;
                selectBodega.dispatchEvent(new Event('change'));
            }
            if (APP_FAVORITOS.tipo_movimiento) {
                selectTipoMov.value = APP_FAVORITOS.tipo_movimiento;
                selectTipoMov.dispatchEvent(new Event('change'));
            }
        }

        // Al reconstruir el campo de lote ya no hay lote elegido: se limpia su stock, que
        // si no sobrevivía entre aperturas del modal y la cantidad se validaba contra el
        // lote de un movimiento anterior.
        function restablecerCampoLote() {
            stockActualLote = null;
            listaLotes = [];
            loteContainer.innerHTML = `<input type="text" name="numero_lote" id="ajuste_lote_input" class="form-control form-control-sm" placeholder="Ej: LOT-2024-001">`;
        }

        // Detectar cambios para cargar lotes y stock
        async function verificarCargaDatos() {
            const idProd = inputIdProd.value;
            const idBod = selectBodega.value;
            const tipo = selectTipoMov.value;

            if (idProd && idBod) {
                // Cargar Stock General
                try {
                    const respStock = await fetch(`<?= BASE_URL ?>/modulos/inventario/getStockAjax?id_producto=${idProd}&id_bodega=${idBod}`);
                    const jsonStock = await respStock.json();
                    if (jsonStock.ok) {
                        stockActualGlobal = parseFloat(jsonStock.stock);
                        actualizarBadgeStock();
                    }
                } catch (e) {
                    console.error('Error al cargar stock:', e);
                }

                // Cargar Lotes si es salida
                if (tipo === 'salida') {
                    try {
                        const respLotes = await fetch(`<?= BASE_URL ?>/modulos/inventario/getLotesAjax?id_producto=${idProd}&id_bodega=${idBod}`);
                        const jsonLotes = await respLotes.json();
                        if (jsonLotes.ok && jsonLotes.lotes.length > 0) {
                            listaLotes = jsonLotes.lotes;
                            renderSelectLotes(jsonLotes.lotes);
                        } else {
                            restablecerCampoLote();
                            listaLotes = [];
                        }
                    } catch (e) {
                        console.error('Error al cargar lotes:', e);
                    }
                } else {
                    restablecerCampoLote();
                }
            } else {
                spanStock.classList.add('d-none');
                restablecerCampoLote();
            }
        }

        function renderSelectLotes(lotes) {
            let html = `<select name="numero_lote" id="ajuste_lote_select" class="form-select form-select-sm" required onchange="seleccionarLote(this.value)">`;
            html += `<option value="">Seleccione un lote...</option>`;
            lotes.forEach(l => {
                html += `<option value="${l.numero_lote}">${l.numero_lote} (Disp: ${parseFloat(l.stock_lote)})</option>`;
            });
            html += `</select>`;
            loteContainer.innerHTML = html;
            stockActualLote = null;
        }

        function actualizarBadgeStock() {
            if (!inputIdProd.value || !selectBodega.value) {
                spanStock.classList.add('d-none');
                return;
            }

            let displayGlobal = stockActualGlobal;
            let displayLote = stockActualLote;

            // Si estamos editando una SALIDA, el stock disponible para el usuario 
            // debe incluir la cantidad que ese movimiento ya está ocupando.
            if (originalId && originalTipo === 'salida' && originalId == inputIdMov.value) {
                displayGlobal += originalQty;
                if (displayLote !== null) displayLote += originalQty;
            }

            // El stock de referencia es el del lote si hay uno seleccionado, si no el global.
            let stockReferencia = (displayLote !== null) ? displayLote : displayGlobal;

            spanStock.textContent = `Disponible: ${stockReferencia}`;
            spanStock.classList.remove('d-none', 'bg-danger', 'text-danger', 'bg-success', 'text-success', 'bg-warning', 'text-warning');
            
            if (stockReferencia <= 0) {
                spanStock.classList.add('bg-danger', 'bg-opacity-10', 'text-danger');
            } else {
                spanStock.classList.add('bg-success', 'bg-opacity-10', 'text-success');
            }
        }

        window.seleccionarLote = function(numLote) {
            const lote = listaLotes.find(l => l.numero_lote === numLote);
            if (lote) {
                if (lote.fecha_caducidad) inputCaducidad.value = lote.fecha_caducidad.split(' ')[0];
                stockActualLote = parseFloat(lote.stock_lote);
            } else {
                inputCaducidad.value = '';
                stockActualLote = null;
            }
            actualizarBadgeStock();
            validarCantidad();
        };

        async function cargarMedidasProducto(idProd, idSeleccionada = null) {
            if (!idProd) return;
            try {
                const resp = await fetch(`<?= BASE_URL ?>/modulos/inventario/getMedidasProductoAjax?id_producto=${idProd}`);
                const json = await resp.json();
                if (json.ok) {
                    const medidas = json.medidas || [];

                    // Determinar la medida por defecto:
                    //   1) la que viene seleccionada (edición)
                    //   2) el favorito del usuario (solo en alta)
                    //   3) la medida base del producto
                    //   4) la unidad llamada "Unidad"
                    //   5) la primera de la lista
                    const favMedida = (typeof APP_FAVORITOS !== 'undefined') ? APP_FAVORITOS.id_medida : null;
                    let defaultId = '';
                    if (idSeleccionada && medidas.some(m => m.id == idSeleccionada)) {
                        defaultId = idSeleccionada;
                    } else if (favMedida && medidas.some(m => m.id == favMedida)) {
                        defaultId = favMedida;
                    } else if (json.id_medida_base && medidas.some(m => m.id == json.id_medida_base)) {
                        defaultId = json.id_medida_base;
                    } else {
                        const unidad = medidas.find(m => (m.nombre || '').trim().toLowerCase() === 'unidad');
                        defaultId = unidad ? unidad.id : (medidas[0] ? medidas[0].id : '');
                    }

                    let html = '<option value="">Seleccione medida...</option>';
                    medidas.forEach(m => {
                        const selected = (m.id == defaultId) ? 'selected' : '';
                        html += `<option value="${m.id}" ${selected}>${m.nombre} (${m.abreviatura})</option>`;
                    });
                    selectMedida.innerHTML = html;
                    selectMedida.dispatchEvent(new Event('change')); // sincroniza la estrella de favorito
                }
            } catch (e) {
                console.error('Error al cargar medidas:', e);
            }
        }

        // Validación de cantidad máxima
        function validarCantidad() {
            const cant = parseFloat(inputCant.value) || 0;
            const tipo = selectTipoMov.value;
            
            if (tipo === 'salida') {
                // Stock base para validación (global o lote si aplica)
                let base = (stockActualLote !== null) ? stockActualLote : stockActualGlobal;
                
                // Si estamos editando el MISMO movimiento de salida, sumamos su cantidad al disponible
                if (originalId && originalTipo === 'salida' && originalId == inputIdMov.value) {
                    base += originalQty;
                }

                if (cant > base) {
                    inputCant.classList.add('is-invalid');
                    btnGuardar.disabled = true;
                    return;
                }
            }
            
            inputCant.classList.remove('is-invalid');
            btnGuardar.disabled = false;
        }

        inputCant.addEventListener('input', validarCantidad);

        selectTipoMov.addEventListener('change', () => {
            precargarCostoFicha();
            verificarCargaDatos().then(validarCantidad);
        });
        selectBodega.addEventListener('change', () => {
            verificarCargaDatos().then(validarCantidad);
        });

        // Búsqueda de productos
        inputBusqueda.addEventListener('input', () => {
            const q = inputBusqueda.value.trim();
            resDiv.classList.add('d-none');
            resDiv.classList.remove('show');
            inputIdProd.value = '';
            
            if (q.length < 2) return;

            clearTimeout(timerBusqueda);
            timerBusqueda = setTimeout(async () => {
                try {
                    const resp = await fetch('<?= BASE_URL ?>/modulos/productos/searchAjaxSimple?q=' + encodeURIComponent(q));
                    const json = await resp.json();
                    if (json.ok && json.data.length > 0) {
                        renderResultados(json.data);
                    }
                } catch (e) {
                    console.error('Error en búsqueda de productos:', e);
                }
            }, 400);
        });

        // Se arma con nodos DOM + listener (no onclick inline con el nombre interpolado):
        // un nombre con comillas dobles (p. ej. TUBO 1/2"), barra invertida o un código
        // vacío rompía el atributo onclick y el clic sobre el resultado no hacía nada.
        function renderResultados(items) {
            resDiv.innerHTML = '';
            items.forEach(item => {
                const cod = item.codigo == null ? '' : String(item.codigo);
                const nom = item.nombre == null ? '' : String(item.nombre);

                const div = document.createElement('div');
                div.className = 'predictivo-item';
                const spCod = document.createElement('span');
                spCod.className = 'item-codigo';
                spCod.textContent = `[${cod}]`;
                const spNom = document.createElement('span');
                spNom.className = 'item-nombre';
                spNom.textContent = nom;
                div.append(spCod, spNom);

                // mousedown: se dispara antes que cualquier cierre por clic/blur.
                div.addEventListener('mousedown', (ev) => {
                    ev.preventDefault();
                    window.seleccionarProducto(item.id, cod, nom, item.costo_producto);
                });
                resDiv.appendChild(div);
            });
            resDiv.classList.remove('d-none');
            resDiv.classList.add('show');
        }

        window.seleccionarProducto = (id, cod, nom, costo = null) => {
            inputIdProd.value = id;
            inputBusqueda.value = `[${cod}] ${nom}`;
            resDiv.classList.add('d-none');
            resDiv.classList.remove('show');
            costoFicha = parseFloat(costo) > 0 ? parseFloat(costo) : null;
            precargarCostoFicha();
            cargarMedidasProducto(id);
            verificarCargaDatos();
        };

        // Costo de la ficha del producto: se propone en las ENTRADAS (el usuario puede cambiarlo).
        // En las SALIDAS se deja vacío para que el servidor las valore al costo promedio.
        // Nunca pisa un costo escrito a mano: solo toca el campo si está vacío o si lo llenó esta precarga.
        let costoFicha = null;
        let costoPrecargado = false;
        function precargarCostoFicha() {
            if (inputCosto.value !== '' && !costoPrecargado) return;
            if (selectTipoMov.value === 'entrada' && costoFicha !== null) {
                inputCosto.value = costoFicha;
                costoPrecargado = true;
            } else {
                inputCosto.value = '';
                costoPrecargado = false;
            }
        }
        inputCosto.addEventListener('input', () => { costoPrecargado = false; });

        // Guardar Ajuste
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (modoCorreccion) {
                await corregirCantidad();
                return;
            }
            if (!inputIdProd.value) {
                window.INV_error('Debe seleccionar un producto válido.');
                return;
            }

            btnGuardar.disabled = true;
            Swal.fire({
                title: 'Procesando movimiento...',
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading()
            });

            const fd = new FormData(form);
            try {
                const resp = await fetch('<?= BASE_URL ?>/modulos/inventario/ajusteAjax', {
                    method: 'POST',
                    body: fd
                });
                const json = await resp.json();

                if (json.ok) {
                    await Swal.fire({
                        icon: 'success',
                        title: json.mensaje || 'Movimiento registrado',
                        timer: 1400,
                        showConfirmButton: false
                    });
                    modalObj.hide();
                    if (typeof window.fetchSearch === 'function') window.fetchSearch(window.currentPage || 1);
                    else location.reload();
                } else {
                    btnGuardar.disabled = false;
                    window.INV_error(json.mensaje || 'No se pudo registrar el movimiento.');
                }
            } catch (e) {
                btnGuardar.disabled = false;
                window.INV_error('Error de conexión con el servidor.');
            }
        });

        // Edición de un movimiento de documento (InventarioController::editarDocumentoAjax): todo
        // menos producto y tipo, que el servidor fija. Bandera "en curso" antes del primer await (§8).
        async function corregirCantidad() {
            if (corrigiendo) return;
            const cant = parseFloat(inputCant.value || '0');
            if (!(cant > 0)) {
                window.INV_error('La cantidad debe ser mayor a cero.');
                return;
            }
            corrigiendo = true;
            btnGuardar.disabled = true;
            try {
                const unidad = selectMedida.selectedOptions[0] ? selectMedida.selectedOptions[0].textContent : '';
                const ok = await Swal.fire({
                    icon: 'question', title: 'Guardar cambios del movimiento',
                    html: `Cantidad: <b>${cant} ${unidad.replace(/</g, '&lt;')}</b> (se convierte a la unidad del producto).<br>Se ajusta el stock de la bodega; el documento no cambia.`,
                    showCancelButton: true, confirmButtonText: 'Guardar', cancelButtonText: 'Cancelar',
                });
                if (!ok.isConfirmed) return;

                const fd = new FormData(form); // los deshabilitados (producto, tipo) no viajan
                fd.set('id', inputIdMov.value);
                const resp = await fetch('<?= BASE_URL ?>/modulos/inventario/editarDocumentoAjax', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: fd,
                });
                const json = await resp.json();
                if (!json.ok) {
                    window.INV_error(json.mensaje || 'No se pudo guardar el movimiento.');
                    return;
                }
                await Swal.fire(json.aviso
                    ? { icon: 'warning', title: 'Movimiento actualizado', text: json.aviso }
                    : { icon: 'success', title: json.mensaje || 'Movimiento actualizado', timer: 1400, showConfirmButton: false });
                modalObj.hide();
                if (typeof window.fetchSearch === 'function') window.fetchSearch(window.currentPage || 1);
                else location.reload();
            } catch (err) {
                console.error(err);
                window.INV_error('Error de conexión con el servidor.');
            } finally {
                corrigiendo = false;
                btnGuardar.disabled = false;
            }
        }

        if (btnPdf) {
            btnPdf.addEventListener('click', () => {
                const id = inputIdMov.value;
                if (!id) {
                    window.INV_error('Primero guarde el movimiento para poder imprimirlo.');
                    return;
                }
                // Cache-buster: evita que el navegador reuse un PDF anterior del mismo movimiento.
                CMG_pdfDocumento(`<?= BASE_URL ?>/modulos/inventario/pdf?id=${id}&_=${Date.now()}`);
            });
        }

        if (btnEliminar) {
            btnEliminar.addEventListener('click', async () => {
                const id = inputIdMov.value;
                if (!id) return;

                if (typeof window.eliminarMovimiento === 'function') {
                    const ok = await window.eliminarMovimiento(id);
                    if (ok) modalObj.hide();
                }
            });
        }

        const btnHabilitar = document.getElementById('ajuste_btn_habilitar');
        if (btnHabilitar) {
            btnHabilitar.addEventListener('click', async () => {
                const id = inputIdMov.value;
                if (!id) return;

                if (typeof window.habilitarMovimiento === 'function') {
                    const ok = await window.habilitarMovimiento(id);
                    if (ok) modalObj.hide();
                }
            });
        }

        // Cerrar dropdown si se hace clic fuera
        document.addEventListener('click', (e) => {
            if (!resDiv.contains(e.target) && e.target !== inputBusqueda) {
                resDiv.classList.add('d-none');
            }
        });
    })();
</script>
