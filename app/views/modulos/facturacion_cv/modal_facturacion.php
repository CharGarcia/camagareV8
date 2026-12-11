<?php
/** @var array $perm */
/** @var array $puntos */
/** @var array $vendedores */
/** @var array $formasPago */
?>
<style>
    .modal-factura .modal-header { background-color: #f8f9fa; border-bottom: 1px solid #dee2e6; padding: 0.75rem 1rem; }
    .modal-factura .modal-body { padding: 0 !important; }
    .modal-factura .nav-tabs .nav-link { font-size: 0.875rem; }
    .modal-factura label { font-size: 0.85rem; font-weight: 600; color: #495057; margin-bottom: 3px !important; }
    .modal-factura .table-detalle th { font-size: 0.7rem !important; padding: 4px 8px !important; text-transform: uppercase; background-color: #f8f9fa; }
    .modal-factura .table-detalle td { padding: 4px 8px !important; vertical-align: middle; }
    .modal-factura .row-detalle:hover { background-color: rgba(13, 110, 253, 0.03); }
    .modal-factura .row-detalle:hover .remove-row { opacity: 1; }
    .modal-factura .remove-row { color: #dc3545; opacity: 0; transition: opacity 0.2s; }
    .modal-factura .input-detalle { border: 1px solid #dee2e6; background: #fff; height: 28px !important; font-size: 0.82rem !important; padding: 2px 6px !important; border-radius: 4px; }
    .modal-factura .input-detalle:focus { box-shadow: inset 0 0 0 1px #0d6efd; outline: none; }

    /* Sub-modal "Cargar consignación": fondo más oscuro para diferenciarlo del modal base */
    #modalFaccvCargar .modal-content { background-color: #e4e8ee; border: 1px solid #c4ccd6; }
    #modalFaccvCargar .modal-header { background-color: #d3dae3; border-bottom: 1px solid #c4ccd6; }
    #modalFaccvCargar .modal-footer { background-color: #d3dae3; border-top: 1px solid #c4ccd6; }
    #modalFaccvCargar .table { background-color: #fff; }

    /* Ítems adicionales (no vienen de una consignación): controles en la fila */
    .modal-factura .faccv-extra .input-detalle { height: 26px !important; }
    .modal-factura .faccv-extra select.input-detalle { padding-right: 22px !important; min-width: 120px; }
    /* Lista flotante del buscador de ítems adicionales: va en <body> (position:fixed) y debe quedar
       SOBRE el modal, que en este sistema usa z-index 5060 (public/css/app.css). */
    #faccv_prod_dd { position: fixed; z-index: 6000; max-height: 260px; overflow-y: auto; min-width: 360px; background:#fff; }
</style>

<div class="modal fade modal-factura" id="modalFacturacionCv" data-bs-backdrop="static" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fs-6 fw-bold"><i class="bi bi-receipt-cutoff me-2"></i><span id="faccv_titulo">Nueva facturación de consignación</span></h5>
                <span id="faccv_badge" class="badge d-none ms-2" style="font-size:0.72rem;vertical-align:middle;"></span>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body p-0 position-relative">
                <!-- Loader mientras carga la información completa de la facturación vía AJAX -->
                <div id="faccv-modal-loader" class="d-none position-absolute top-0 start-0 w-100 h-100 d-flex flex-column align-items-center justify-content-center bg-white bg-opacity-75" style="z-index: 1055;">
                    <div class="spinner-border text-primary mb-2" role="status"></div>
                    <div class="small text-muted">Cargando información...</div>
                </div>
                <form id="formFaccv" autocomplete="off">
                    <input type="hidden" id="faccv_id">
                    <input type="hidden" id="faccv_id_factura">
                    <input type="hidden" id="faccv_estado">

                    <!-- Barra de Acciones Superior -->
                    <div class="px-3 py-2 bg-light border-bottom d-flex gap-1 align-items-center flex-wrap">
                        <button type="button" class="btn btn-outline-primary btn-sm px-2" onclick="faccvNuevoCliente()" title="Registrar nuevo cliente"><i class="bi bi-person-plus fs-6"></i></button>
                        <div class="vr mx-1"></div>
                        <button type="button" class="btn btn-outline-danger btn-sm px-2" onclick="faccvPdf()" title="Exportar PDF"><i class="bi bi-file-earmark-pdf"></i></button>
                        <button type="button" class="btn btn-outline-success btn-sm px-2" onclick="faccvExcel()" title="Exportar Excel"><i class="bi bi-file-earmark-excel"></i></button>
                        <button type="button" class="btn btn-outline-info btn-sm px-2" onclick="faccvEmail()" title="Enviar por correo"><i class="bi bi-envelope"></i></button>
                        <button type="button" class="btn btn-outline-success btn-sm px-2" onclick="faccvWhatsapp()" title="Enviar por WhatsApp"><i class="bi bi-whatsapp"></i></button>
                        <div class="vr mx-1"></div>
                        <button type="button" class="btn btn-outline-primary btn-sm px-2 d-none" id="faccv_btn_duplicar" onclick="faccvDuplicar()" title="Crear nueva facturación desde esta"><i class="bi bi-copy"></i></button>
                        <div class="ms-auto d-flex gap-2 align-items-center">
                            <span id="faccv_num_factura_wrap" class="badge bg-light text-dark border d-none" style="font-size:0.78rem;" title="Factura de venta generada">
                                <i class="bi bi-receipt me-1"></i>Factura <span id="faccv_num_factura" class="fw-bold"></span>
                            </span>
                            <button type="button" class="btn btn-primary btn-sm" id="faccv_btn_cargar" onclick="faccvAbrirCargar()" title="Cargar consignación"><i class="bi bi-box-arrow-in-down me-1"></i> Cargar consignación</button>
                        </div>
                    </div>

                    <!-- Registro generado por un Cambio de productos: solo lectura -->
                    <div id="faccv_aviso_cambio" class="alert alert-info border-0 rounded-0 small d-flex align-items-center gap-2 mb-0 py-2 px-3 d-none">
                        <i class="bi bi-arrow-left-right"></i>
                        <span>Registro generado por un <strong>cambio de productos</strong>: estas unidades se entregaron a cambio y quedaron facturadas en la factura de venta indicada. No tiene factura nueva, movimiento de inventario ni asiento propio; se anula desde el cambio.</span>
                    </div>

                    <!-- Pestañas -->
                    <div class="d-flex align-items-center bg-light px-3 pt-2">
                        <ul class="nav nav-tabs border-bottom-0 flex-grow-1" id="tabsFaccv" role="tablist">
                            <li class="nav-item"><a class="nav-link active py-2 small" id="faccv-tab-general-btn" data-bs-toggle="tab" href="#faccv-tab-general" role="tab" style="white-space:nowrap;"><i class="bi bi-receipt me-1"></i> Facturación de consignación</a></li>
                            <?php if (\App\Helpers\AsientoPestana::puedeVer()): // solo con acceso a Contabilidad → Asientos Contables ?>
                            <li class="nav-item"><a class="nav-link py-2 small" id="faccv-tab-asiento-btn" data-bs-toggle="tab" href="#faccv-tab-asiento" role="tab" style="white-space:nowrap;"><i class="bi bi-calculator me-1"></i> Asiento contable</a></li>
                            <?php endif; ?>
                        </ul>
                    </div>
                    <div class="border-bottom bg-light mb-0"></div>

                    <div class="tab-content border-top">
                        <!-- Pestaña principal -->
                        <div class="tab-pane fade show active" id="faccv-tab-general" role="tabpanel">
                            <!-- Cabecera -->
                            <div class="p-3 bg-white border-bottom">
                                <div class="row g-2 align-items-end">
                                    <div class="col-md-2">
                                        <label class="x-small fw-bold text-muted mb-1">Fecha</label>
                                        <input type="date" class="form-control form-control-sm border-primary border-opacity-10" style="height:31px;" id="faccv_fecha">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="x-small fw-bold text-muted mb-1">Serie</label>
                                        <select class="form-select form-select-sm border-primary border-opacity-25" id="faccv_select_serie" style="height:31px;" onchange="faccvSerieChange()">
                                            <?php if (empty($puntos)): ?>
                                                <option value="">— Sin secuencial —</option>
                                            <?php else: foreach ($puntos as $p): ?>
                                                <option value="<?= (int)$p['id'] ?>" data-cod-est="<?= htmlspecialchars($p['cod_establecimiento'] ?? '') ?>" data-cod-punto="<?= htmlspecialchars($p['codigo_punto'] ?? '') ?>">
                                                    <?= htmlspecialchars(($p['cod_establecimiento'] ?? '') . '-' . ($p['codigo_punto'] ?? '')) ?>
                                                </option>
                                            <?php endforeach; endif; ?>
                                        </select>
                                        <input type="hidden" id="faccv_serie">
                                        <input type="hidden" id="faccv_id_punto_emision">
                                        <input type="hidden" id="faccv_establecimiento">
                                        <input type="hidden" id="faccv_punto_emision">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="x-small fw-bold text-muted mb-1">Secuencial</label>
                                        <input type="text" class="form-control form-control-sm border-primary border-opacity-25 text-center bg-light" style="height:31px;" id="faccv_secuencial" placeholder="000000000" readonly>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="x-small fw-bold text-muted mb-1">Vendedor<?php
                                            $faccvVendObl = (($empresa['mostrar_vendedor_factura'] ?? false) === 'true' || ($empresa['mostrar_vendedor_factura'] ?? false) === true);
                                            if ($faccvVendObl): ?> <span class="text-danger" title="Obligatorio según la configuración de facturación">*</span><?php endif; ?></label>
                                        <select class="form-select form-select-sm border-primary border-opacity-10" id="faccv_id_vendedor" style="height:31px;" onchange="faccvInfoVendedor()">
                                            <option value="">Seleccione...</option>
                                            <?php foreach (($vendedores ?? []) as $v): ?>
                                                <option value="<?= (int)$v['id'] ?>"><?= htmlspecialchars($v['nombre'] ?? '') ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="x-small fw-bold text-muted mb-1">Observaciones</label>
                                        <!-- maxlength 300: mismo tope que ventas_cabecera.observaciones. Esta nota NO viaja a la
                                             info adicional de la factura: la fila "Observaciones" de esa pestaña se escribe aparte. -->
                                        <input type="text" class="form-control form-control-sm border-primary border-opacity-10" id="faccv_observaciones" style="height:31px;" maxlength="300" placeholder="Nota interna del documento">
                                    </div>
                                </div>

                                <!-- Cliente a facturar (buscador + info) -->
                                <div class="col-12 mt-2">
                                    <div class="p-2 border rounded-3 bg-light bg-opacity-10">
                                        <div class="row g-2 align-items-center">
                                            <div class="col-md-12 position-relative">
                                                <div class="input-group input-group-sm flex-grow-1 rounded-pill overflow-hidden border">
                                                    <span class="input-group-text bg-white border-0 text-primary"><i class="bi bi-search"></i></span>
                                                    <input type="text" class="form-control border-0 px-1" id="faccv_cliente_busqueda" placeholder="Buscar cliente a facturar por identificación o nombre..." oninput="faccvBuscarClientes(this.value)" autocomplete="off">
                                                    <input type="hidden" id="faccv_id_cliente">
                                                    <input type="hidden" id="faccv_cliente_email">
                                                </div>
                                                <div id="faccv_clientes_dd" class="list-group shadow position-absolute d-none" style="z-index:1080; width:100%; max-height:240px; overflow-y:auto; top:38px;"></div>
                                            </div>

                                            <div class="col-12 px-3 mt-1 d-none" id="faccv_info_cliente">
                                                <div class="d-flex flex-wrap align-items-center gap-x-3 gap-y-1" style="font-size:0.72rem; color:#6c757d;">
                                                    <span class="border-end pe-2 me-1 fw-bold text-dark" id="faccv_lbl_ruc"></span>
                                                    <div class="d-flex align-items-center gap-1"><i class="bi bi-geo-alt"></i><span id="faccv_lbl_direccion"></span></div>
                                                    <div class="d-flex align-items-center gap-1 border-start ps-2"><i class="bi bi-envelope"></i><span id="faccv_lbl_correo"></span></div>
                                                </div>
                                            </div>

                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Detalle -->
                            <div class="p-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <h6 class="mb-0 fw-bold text-secondary small"><i class="bi bi-box-seam me-1"></i> Productos a facturar</h6>
                                    <span id="faccv_lineas_info" class="small text-muted"></span>
                                </div>
                                <div class="border rounded-3 overflow-hidden bg-white shadow-sm">
                                    <div class="table-responsive" style="max-height:340px;">
                                        <table class="table table-sm table-detalle mb-0 text-nowrap" id="tablaFaccvLineas">
                                            <thead>
                                                <tr class="table-light border-bottom">
                                                    <th class="ps-3 py-2 small fw-bold text-muted">Consignación</th>
                                                    <th class="py-2 small fw-bold text-muted">Producto</th>
                                                    <th class="py-2 small fw-bold text-muted">Lote</th>
                                                    <th class="py-2 small fw-bold text-muted">Bodega</th>
                                                    <th class="py-2 small fw-bold text-muted text-end" style="width:100px;">Precio</th>
                                                    <th class="py-2 small fw-bold text-muted text-end" style="width:90px;">Cant.</th>
                                                    <th class="py-2 small fw-bold text-muted text-end" style="width:120px;">Desc.</th>
                                                    <th class="py-2 small fw-bold text-muted text-center" style="width:70px;">IVA</th>
                                                    <th class="py-2 small fw-bold text-muted text-end pe-3">Subtotal</th>
                                                    <th style="width:36px;"></th>
                                                </tr>
                                            </thead>
                                            <tbody id="faccv_lineas_body">
                                                <tr><td colspan="10" class="text-center text-muted py-4">Use <b>Cargar consignación</b> para agregar productos.</td></tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <div class="p-2 border-top bg-light d-flex justify-content-between align-items-center">
                                        <div class="d-flex align-items-center gap-3">
                                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-bold" id="faccv_btn_add_item" onclick="faccvAgregarItemExtra()" title="Agregar un producto o servicio que no viene de una consignación"><i class="bi bi-plus-circle me-1"></i> Agregar ítem adicional</button>
                                            <span class="small text-muted"><i class="bi bi-info-circle me-1"></i> Los productos provienen de consignaciones entregadas con saldo; los ítems adicionales salen de la bodega elegida.</span>
                                        </div>
                                        <div class="small fw-bold text-muted pe-2">Items: <span id="faccv_count_items">0</span></div>
                                    </div>
                                </div>
                            </div>

                            <!-- Pie: totales -->
                            <div class="p-3 border-top bg-light">
                                <div class="row g-3">
                                    <div class="col-md-8">
                                        <ul class="nav nav-tabs nav-tabs-sm mb-2" role="tablist">
                                            <li class="nav-item"><button class="nav-link active py-1 small" data-bs-toggle="tab" data-bs-target="#faccv-sub-info" type="button"><i class="bi bi-info-circle me-1"></i>Info. Adicional</button></li>
                                            <li class="nav-item"><button class="nav-link py-1 small" data-bs-toggle="tab" data-bs-target="#faccv-sub-pago" type="button"><i class="bi bi-cash-coin me-1"></i>Forma de pago SRI</button></li>
                                            <li class="nav-item"><button class="nav-link py-1 small" data-bs-toggle="tab" data-bs-target="#faccv-sub-credito" type="button"><i class="bi bi-calendar-check me-1"></i>Crédito</button></li>
                                        </ul>
                                        <div class="tab-content bg-white border p-2 rounded-bottom" style="min-height:120px;">
                                            <!-- Info. Adicional -->
                                            <div class="tab-pane fade show active" id="faccv-sub-info" role="tabpanel">
                                                <div class="border rounded-2 overflow-hidden bg-white">
                                                    <div class="table-responsive" style="max-height:180px;">
                                                        <table class="table table-sm mb-0">
                                                            <thead class="table-light">
                                                                <tr>
                                                                    <th class="ps-2 py-0 small fw-bold text-muted" style="width:40%;">Concepto</th>
                                                                    <th class="py-0 small fw-bold text-muted" style="width:50%;">Detalle</th>
                                                                    <th class="py-0" style="width:10%;"></th>
                                                                </tr>
                                                            </thead>
                                                            <tbody id="faccv_tbody_info"></tbody>
                                                        </table>
                                                    </div>
                                                    <div class="p-1 border-top bg-light">
                                                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-bold ms-2" id="faccv_btn_add_info" onclick="faccvAgregarInfo()"><i class="bi bi-plus-circle me-1"></i> Agregar línea</button>
                                                    </div>
                                                </div>
                                            </div>
                                            <!-- Forma de pago SRI -->
                                            <div class="tab-pane fade" id="faccv-sub-pago" role="tabpanel">
                                                <div id="faccv_pagos_container">
                                                    <div class="row g-2 align-items-center mb-1 faccv-row-pago">
                                                        <div class="col-7">
                                                            <select class="form-select form-select-sm border-0 bg-light faccv-fpago">
                                                                <option value="" data-id="">-- Seleccione forma de pago --</option>
                                                                <?php foreach (($formasPago ?? []) as $fp): ?>
                                                                    <option value="<?= htmlspecialchars($fp['codigo'] ?? '') ?>" data-id="<?= (int)($fp['id'] ?? 0) ?>"><?= htmlspecialchars($fp['nombre'] ?? '') ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                        <div class="col-4">
                                                            <input type="text" inputmode="decimal" class="form-control form-control-sm text-end border-0 bg-light fw-bold faccv-vpago faccv-num" value="0.00">
                                                        </div>
                                                        <div class="col-1 text-center"><span></span></div>
                                                    </div>
                                                </div>
                                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none small mt-1 ms-1" id="faccv_btn_add_pago" onclick="faccvAgregarPago()"><i class="bi bi-plus-circle me-1"></i>Añadir pago</button>
                                            </div>
                                            <!-- Crédito -->
                                            <div class="tab-pane fade" id="faccv-sub-credito" role="tabpanel">
                                                <div class="row g-2 p-1">
                                                    <div class="col-md-6">
                                                        <label class="x-small text-muted mb-1">Días de crédito</label>
                                                        <input type="text" inputmode="numeric" class="form-control form-control-sm faccv-num" id="faccv_dias_credito" value="0">
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label class="x-small text-muted mb-1">Plazo</label>
                                                        <select class="form-select form-select-sm" id="faccv_plazo_unidad">
                                                            <option value="dias">Días</option>
                                                            <option value="meses">Meses</option>
                                                            <option value="anios">Años</option>
                                                        </select>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="bg-white border rounded p-2 shadow-sm" style="font-size:0.75rem;">
                                            <div class="d-flex justify-content-between align-items-center mb-1 fw-bold border-bottom pb-1">
                                                <span class="text-muted">Subtotal</span><span id="faccv_tot_subtotal">0.00</span>
                                            </div>
                                            <div id="faccv_tot_sub_grupos" class="mb-1"></div>
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <span class="text-muted">(-) Descuento</span><span id="faccv_tot_desc">0.00</span>
                                            </div>
                                            <div id="faccv_tot_iva_grupos" class="mb-1"></div>
                                            <hr class="my-1 opacity-25">
                                            <div class="d-flex justify-content-between align-items-center bg-light border py-1 px-2 rounded">
                                                <span class="fw-bold text-dark" style="font-size:0.8rem;">TOTAL</span>
                                                <span class="fw-bold text-dark" style="font-size:1rem;" id="faccv_tot_total">0.00</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Pestaña: Asiento contable (reversa de la consignación: Debe Inventario / Haber Mercadería en Consignación, a costo) -->
                        <?php if (\App\Helpers\AsientoPestana::puedeVer()): ?>
                        <div class="tab-pane fade p-3" id="faccv-tab-asiento" role="tabpanel">
                            <div class="alert alert-light border small d-flex align-items-center gap-2 mb-2 py-2">
                                <i class="bi bi-info-circle text-primary"></i>
                                <span>Reversa (a costo) de la consignación: <em>Inventario</em> contra <em>Mercadería en consignación</em>. La mercadería vuelve del poder de terceros para poder facturarla.</span>
                            </div>
                            <?php $prefijo = 'faccv'; require MVC_APP . '/views/partials/asiento_tab.php'; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <div class="modal-footer justify-content-between bg-light border-top p-2">
                <div>
                    <button type="button" class="btn btn-outline-danger btn-sm px-3 d-none" id="faccv_btn_eliminar" onclick="faccvEliminar()"><i class="bi bi-trash3 me-1"></i> Eliminar borrador</button>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i>Cerrar</button>
                    <button type="button" class="btn btn-primary px-4 btn-sm" id="faccv_btn_guardar" onclick="faccvGuardar()"><i class="bi bi-check2-circle me-1"></i> Guardar</button>
                    <button type="button" class="btn btn-success px-3 btn-sm d-none" id="faccv_btn_generar" onclick="faccvGenerar()"><i class="bi bi-receipt-cutoff me-1"></i> Generar factura</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Sub-modal: Cargar consignación -->
<div class="modal fade" id="modalFaccvCargar" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header py-2">
                <h5 class="modal-title fs-6 fw-bold"><i class="bi bi-box-arrow-in-down me-2"></i> Cargar consignación</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning py-2 px-3 small mb-2 d-flex align-items-center gap-2">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    <span>Solo se muestran consignaciones en estado <strong>Entregada</strong> con saldo pendiente de facturar.</span>
                </div>
                <div class="position-relative mb-2">
                    <label class="x-small fw-bold text-muted mb-1">Buscar por cliente o N° de consignación</label>
                    <input type="text" class="form-control form-control-sm" id="faccv_cg_busqueda" placeholder="Escriba cliente o número (mín. 2 caracteres)..." oninput="faccvCgBuscar(this.value)" autocomplete="off">
                    <div id="faccv_cg_dd" class="list-group shadow position-absolute d-none" style="z-index:1090; width:100%; max-height:220px; overflow-y:auto;"></div>
                </div>
                <div id="faccv_cg_consinfo" class="small text-muted mb-2"></div>
                <div class="table-responsive border rounded-3" style="max-height:46vh; overflow:auto;">
                    <table class="table table-sm table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr class="small">
                                <th class="text-center" style="width:34px;"><input type="checkbox" id="faccv_cg_all" onchange="faccvCgToggleAll(this)" title="Seleccionar todo"></th>
                                <th>Código</th>
                                <th>Descripción</th>
                                <th class="text-end">Saldo</th>
                                <th>Lote</th>
                                <th>NUP</th>
                                <th>Precios</th>
                                <th class="text-end">Precio</th>
                                <th class="text-end">Cant.</th>
                                <th class="text-end">Desc.</th>
                                <th class="text-end pe-2">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody id="faccv_cg_body">
                            <tr><td colspan="11" class="text-center text-muted py-4">Busque una consignación por cliente o número.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2 justify-content-between">
                <span class="small text-muted" id="faccv_cg_info"></span>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="btn btn-primary btn-sm" onclick="faccvCgAgregar()"><i class="bi bi-plus-lg me-1"></i> Agregar seleccionados</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Sub-modal: Descuento rápido (mismo comportamiento que Factura de Venta) -->
<div class="modal fade" id="modalFaccvDescuento" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered" style="max-width:320px;">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-light py-1 px-3 border-bottom-0">
                <h6 class="modal-title small text-primary" style="font-size:0.85rem;"><i class="bi bi-percent me-1"></i> Aplicar Descuento</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" style="font-size:0.5rem;padding:0.8rem;"></button>
            </div>
            <div class="modal-body py-2 px-3">
                <div class="mb-2 text-center">
                    <label class="small text-muted mb-1 d-block text-start" style="font-size:0.75rem;">Modo</label>
                    <div class="btn-group w-100 btn-group-sm" role="group">
                        <input type="radio" class="btn-check" name="faccvTipoDesc" id="faccvDescPorc" value="P" checked onchange="faccvDescCalc()">
                        <label class="btn btn-outline-primary py-1" for="faccvDescPorc" style="font-size:0.75rem;">Porcentaje (%)</label>
                        <input type="radio" class="btn-check" name="faccvTipoDesc" id="faccvDescVal" value="V" onchange="faccvDescCalc()">
                        <label class="btn btn-outline-primary py-1" for="faccvDescVal" style="font-size:0.75rem;">Valor ($)</label>
                    </div>
                </div>

                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="small text-muted mb-1 d-block" style="font-size:0.75rem;">Ingreso</label>
                        <input type="text" inputmode="decimal" id="faccv_desc_ingreso" class="form-control form-control-sm text-center shadow-none border-secondary-subtle faccv-num" value="0" oninput="faccvDescCalc()" style="font-size:0.9rem;">
                    </div>
                    <div class="col-6">
                        <label class="small text-muted mb-1 d-block" style="font-size:0.75rem;">Calculado ($)</label>
                        <input type="text" id="faccv_desc_calculado" class="form-control form-control-sm text-center shadow-none border-0 bg-light text-primary" value="0" readonly style="font-size:0.9rem;">
                    </div>
                </div>

                <div class="form-check form-switch mb-1" style="min-height:auto;">
                    <input class="form-check-input" type="checkbox" id="faccv_desc_todos" style="height:1rem;width:1.8rem;margin-top:0.2rem;">
                    <label class="form-check-label text-muted ms-1" for="faccv_desc_todos" style="font-size:0.7rem;vertical-align:middle;">Aplicar a todos los ítems</label>
                </div>
            </div>
            <div class="modal-footer bg-light p-2 border-top-0 justify-content-center">
                <button type="button" class="btn btn-primary btn-sm w-100 py-1" onclick="faccvDescConfirmar()" style="font-size:0.8rem;">Confirmar</button>
            </div>
        </div>
    </div>
</div>

<script>
// Bodegas que el usuario puede usar para los ítems adicionales (BodegaRepository::getBodegasPermitidas).
window.FACCV_BODEGAS = <?= json_encode(array_map(static fn($b) => [
    'id'         => (int) $b['id'],
    'nombre'     => (string) ($b['nombre'] ?? ''),
    'es_default' => in_array($b['es_default'] ?? false, [true, 't', 'true', 1, '1'], true),
], $bodegas ?? []), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
// Configuración de facturación (Empresa → Facturación) por punto de emisión, que cumplen los
// ítems adicionales según la serie del documento (FacturacionCvController::configFacturacionJs).
window.FACCV_CFG_PUNTO = <?= json_encode((object) ($cfgFactPunto ?? [])) ?>;
window.FACCV_CFG_DEF   = <?= json_encode((object) ($cfgFactDefecto ?? [])) ?>;
window.FACCV_TARIFAS   = <?= json_encode(array_map(static fn($t) => [
    'id'    => (int) $t['id'],
    'porc'  => (float) ($t['porcentaje_iva'] ?? 0),
    'nombre'=> (string) ($t['tarifa'] ?? ''),
], $tarifasIva ?? []), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
(function () {
    const RUTA = window.RUTA_MODULO_FACCV;
    const DEC_P = (window.EMPRESA_CONFIG && window.EMPRESA_CONFIG.decimales_precio) || 2;
    // Edición manual del descuento por línea, igual que en Factura de Venta: la empresa
    // la puede apagar con el switch `editar_descuento_factura` de la ficha de Empresa
    // ("¿Se puede editar el descuento en un producto o servicio en la factura?").
    const EDITAR_DESC = !(window.EMPRESA_CONFIG && window.EMPRESA_CONFIG.editar_descuento_factura === false);
    let modal, tCli = null;
    // Documento generado por un Cambio de productos: sus líneas llevan id_cambio_detalle y
    // las gestiona el cambio, así que NUNCA se reescriben desde aquí (ver faccvGenerar).
    let faccvDeCambio = false;
    const added = new Set();

    function getModal() { if (!modal) modal = new bootstrap.Modal(document.getElementById('modalFacturacionCv')); return modal; }
    // La coma se acepta como separador decimal por si algún valor llega con ella (pegado,
    // autocompletado del navegador): el sistema trabaja SIEMPRE con punto.
    function num(v) { const n = parseFloat(typeof v === 'string' ? v.replace(',', '.') : v); return isNaN(n) ? 0 : n; }
    // Redondeo a centavos igual que el backend (ConsignacionFacturaService::normalizarDetalles):
    // se redondea POR LÍNEA antes de sumar, no solo al final, para que el total de este modal
    // coincida centavo a centavo con lo que se guarda y con la Factura de Venta generada.
    function round2(n) { return window.CMG_r2(n); } // redondeo común (public/js/app.js)
    function esc(s) { return String(s ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c])); }

    // ── Separador decimal: SIEMPRE punto ──────────────────────────────────────
    // Los campos de importes de este modal son `type="text" inputmode="decimal"` a
    // propósito, NO `type="number"`: en un campo numérico el navegador considera
    // "1,50" un valor inválido y `.value` devuelve CADENA VACÍA, así que un descuento
    // tecleado con coma llegaba al servidor como CERO aunque en pantalla se siguiera
    // leyendo "1,50" — y la factura salía sin descuento. Con `text` sí se puede
    // convertir la coma en punto mientras se escribe.
    // El teclado numérico del móvil se mantiene gracias a `inputmode`.
    function faccvNormalizarDecimal(el) {
        const antes = el.value;
        let pos = null;
        try { pos = el.selectionStart; } catch (e) {}
        let v = antes.replace(/,/g, '.').replace(/[^0-9.]/g, ''); // coma → punto; fuera el resto
        const partes = v.split('.');
        if (partes.length > 2) v = partes.shift() + '.' + partes.join(''); // un solo separador
        if (v === antes) return;
        el.value = v;
        if (pos !== null) {
            const caret = pos + (v.length - antes.length);
            try { el.setSelectionRange(caret, caret); } catch (e) {}
        }
    }
    // En fase de CAPTURA para que corra ANTES de los `oninput` de cada campo
    // (faccvCgRowCalc / faccvLineaDesc / faccvDescCalc): así todos leen el valor ya normalizado.
    document.addEventListener('input', (e) => {
        const el = e.target;
        if (el && el.classList && el.classList.contains('faccv-num')) faccvNormalizarDecimal(el);
    }, true);
    function $(id) { return document.getElementById(id); }
    function fmt(v, d) { return num(v).toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d }); }

    function resetForm() {
        $('formFaccv').reset();
        ['faccv_id','faccv_id_factura','faccv_estado','faccv_serie','faccv_id_punto_emision','faccv_establecimiento','faccv_punto_emision','faccv_id_cliente','faccv_cliente_email','faccv_secuencial'].forEach(id => $(id).value = '');
        $('faccv_lineas_body').innerHTML = '<tr><td colspan="10" class="text-center text-muted py-4">Use <b>Cargar consignación</b> para agregar productos.</td></tr>';
        $('faccv_lineas_info').textContent = '';
        $('faccv_info_cliente').classList.add('d-none');
        $('faccv_tbody_info').innerHTML = '';
        faccvCargarPagos([]);
        resetAsiento();
        $('faccv_num_factura_wrap').classList.remove('text-bg-success', 'border-success', 'text-bg-danger', 'border-danger');
        $('faccv_num_factura_wrap').classList.add('d-none', 'bg-light', 'text-dark', 'border');
        cgClienteId = null;
        faccvDeCambio = false;
        added.clear();
        recalc();
    }

    function setEditable(editable) {
        ['faccv_fecha','faccv_select_serie','faccv_cliente_busqueda','faccv_id_vendedor','faccv_observaciones','faccv_dias_credito','faccv_plazo_unidad'].forEach(id => { const el = $(id); if (el) el.disabled = !editable; });
        const bc = $('faccv_btn_cargar'); if (bc) bc.style.display = editable ? '' : 'none';
        const bi = $('faccv_btn_add_item'); if (bi) bi.classList.toggle('d-none', !editable);
        const ba = $('faccv_btn_add_pago'); if (ba) ba.classList.toggle('d-none', !editable);
        document.querySelectorAll('#faccv_pagos_container .faccv-fpago, #faccv_pagos_container .faccv-vpago').forEach(el => { el.disabled = !editable; });
        $('faccv_btn_add_info').classList.toggle('d-none', !editable);
        $('faccv_btn_guardar').classList.toggle('d-none', !editable);
    }

    function resetTabs() {
        try { new bootstrap.Tab($('faccv-tab-general-btn')).show(); } catch (e) {}
    }

    window.abrirModalFacturacionNueva = async function () {
        resetForm(); resetTabs(); setEditable(true);
        $('faccv_titulo').textContent = 'Nueva facturación de consignación';
        $('faccv_badge').className = 'badge bg-secondary bg-opacity-10 text-secondary ms-2';
        $('faccv_badge').textContent = 'Nuevo';
        $('faccv_estado').value = '';
        $('faccv_btn_eliminar').classList.add('d-none');
        $('faccv_btn_generar').classList.add('d-none');
        $('faccv_btn_duplicar').classList.add('d-none');
        $('faccv_aviso_cambio').classList.add('d-none');
        $('faccv_select_serie').disabled = false;
        $('faccv_fecha').value = CMG_fechaLocal();
        $('faccv_tbody_info').innerHTML = ''; faccvAgregarInfo('Observaciones'); faccvInfoDerivadas();
        // Forma de pago por defecto de la empresa (hasta elegir cliente).
        if (window.EMPRESA_CONFIG && EMPRESA_CONFIG.id_forma_pago_sri_def) faccvAplicarFormaPago(EMPRESA_CONFIG.id_forma_pago_sri_def);
        const sel = $('faccv_select_serie');
        if (sel.value) { sel.selectedIndex = 0; await faccvSerieChange(); }
        getModal().show();
    };

    window.abrirModalFacturacionVer = async function (tr) {
        const row = JSON.parse(tr.dataset.row);
        const editable = (row.estado === 'borrador') && window.FACCV_PERM.actualizar;
        resetForm(); resetTabs(); setEditable(editable);
        $('faccv_id').value = row.id;
        $('faccv_estado').value = row.estado || '';
        $('faccv_id_factura').value = row.id_factura || '';
        $('faccv_titulo').textContent = 'Facturación ' + (row.serie || '') + '-' + (row.secuencial || '');
        pintarBadge(row.estado);
        $('faccv_btn_guardar').innerHTML = '<i class="bi bi-check2-circle me-1"></i> Actualizar';
        $('faccv_btn_eliminar').classList.toggle('d-none', !(row.estado === 'borrador' && window.FACCV_PERM.eliminar));
        $('faccv_btn_generar').classList.toggle('d-none', !(row.estado === 'borrador' && window.FACCV_PERM.actualizar));
        // Registro generado por un cambio de productos: solo lectura, se gestiona desde el cambio.
        const deCambio = !!row.id_cambio_producto;
        faccvDeCambio = deCambio;
        $('faccv_aviso_cambio').classList.toggle('d-none', !deCambio);
        // "Crear nueva desde esta": disponible en documentos ya emitidos (facturada/anulada).
        $('faccv_btn_duplicar').classList.toggle('d-none', deCambio || !((row.estado === 'anulada' || row.estado === 'facturada') && window.FACCV_PERM.crear));
        getModal().show();
        // Mostrar loader: la carga completa vía AJAX puede tardar y sin esto el
        // usuario ve el modal "vacío" y piensa que la facturación no tiene datos.
        $('faccv-modal-loader')?.classList.remove('d-none');
        await cargarDetalle(row.id, editable);
    };

    async function cargarDetalle(id, editable) {
        const body = $('faccv_lineas_body');
        body.innerHTML = '<tr><td colspan="10" class="text-center py-3"><div class="spinner-border spinner-border-sm text-primary"></div></td></tr>';
        try {
        const res = await fetch(`${RUTA}/getDetalleAjax?id=${id}`);
        const data = await res.json();
        if (!data.ok) { body.innerHTML = '<tr><td colspan="10" class="text-center text-danger py-4">No se pudo cargar.</td></tr>'; return; }
        const r = data.data;

        $('faccv_titulo').textContent = 'Facturación ' + (r.serie || '') + '-' + (r.secuencial || '');
        // Número de la factura de venta asociada (barra de acciones, derecha).
        // Color según su estado: verde si autorizada, rojo si anulada, gris en el resto.
        const wrapFactura = $('faccv_num_factura_wrap');
        if (r.numero_factura) {
            $('faccv_num_factura').textContent = r.numero_factura;
            wrapFactura.classList.remove('d-none', 'bg-light', 'text-dark', 'border', 'text-bg-success', 'border-success', 'text-bg-danger', 'border-danger');
            const estadoFactura = (r.estado_factura || '').toLowerCase();
            if (estadoFactura === 'anulado') {
                wrapFactura.classList.add('text-bg-danger', 'border-danger');
            } else if (estadoFactura === 'autorizado') {
                wrapFactura.classList.add('text-bg-success', 'border-success');
            } else {
                wrapFactura.classList.add('bg-light', 'text-dark', 'border');
            }
        } else {
            wrapFactura.classList.add('d-none');
        }
        $('faccv_serie').value = r.serie || '';
        const sel = $('faccv_select_serie');
        if (r.id_punto_emision && sel.querySelector(`option[value="${r.id_punto_emision}"]`)) sel.value = r.id_punto_emision;
        sel.disabled = true;
        $('faccv_id_punto_emision').value = r.id_punto_emision || '';
        $('faccv_establecimiento').value = r.establecimiento || '';
        $('faccv_punto_emision').value = r.punto_emision || '';
        // Mostrar el número completo (serie-secuencial), igual que consignaciones en modo ver.
        $('faccv_secuencial').value = (r.serie ? r.serie + '-' : '') + (r.secuencial || '');
        $('faccv_secuencial').dataset.sec = r.secuencial || '';
        if (r.fecha_emision) $('faccv_fecha').value = String(r.fecha_emision).slice(0, 10);
        $('faccv_id_cliente').value = r.id_cliente || '';
        $('faccv_cliente_email').value = r.cliente_email || '';
        $('faccv_cliente_busqueda').value = (r.cliente_identificacion || '') + ' — ' + (r.cliente_nombre || '');
        pintarInfoCliente({ identificacion: r.cliente_identificacion, direccion: r.cliente_direccion, email: r.cliente_email });
        if (r.id_vendedor) $('faccv_id_vendedor').value = r.id_vendedor;
        $('faccv_observaciones').value = r.observaciones || '';

        // Crédito y forma de pago.
        if ($('faccv_dias_credito')) $('faccv_dias_credito').value = parseInt(r.dias_credito, 10) || 0;
        if ($('faccv_plazo_unidad') && r.plazo_unidad) $('faccv_plazo_unidad').value = r.plazo_unidad;
        faccvCargarPagos(r.pagos_sri || []);
        if (!editable) document.querySelectorAll('#faccv_pagos_container .faccv-fpago, #faccv_pagos_container .faccv-vpago').forEach(el => el.disabled = true);

        // Info adicional: el "Correo del cliente" y las filas derivadas se recrean
        // como filas fijas. Las derivadas se pintan PRIMERO para saber cuáles quedaron
        // repuestas desde la cabecera; una fila guardada con ese mismo concepto se
        // descarta solo si ya está repuesta — si no (campo vacío, interruptor apagado,
        // documento anterior a este cambio), se conserva tal cual para no perderla.
        const tbInfo = $('faccv_tbody_info');
        tbInfo.innerHTML = '';
        faccvInfoDerivadas(editable);
        const DERIVADAS = ['vendedor', 'cajero'];
        let hayObservaciones = false;
        (r.info_adicional || []).forEach(ia => {
            const nombre = ia.nombre || ia.concepto || '';
            const valor = ia.valor || ia.detalle || '';
            if (nombre === 'Correo del cliente') { faccvInfoCorreo(valor); return; }
            const tipo = nombre.trim().toLowerCase();
            if (DERIVADAS.includes(tipo) && tbInfo.querySelector(`tr[data-tipo="${tipo}"]`)) return;
            if (tipo === 'observaciones') hayObservaciones = true;
            faccvAgregarInfo(nombre, valor, !editable);
        });
        // La fila "Observaciones" (concepto fijo, detalle libre) se ofrece siempre en un
        // borrador; si se guardó sin detalle no viene en info_adicional y se vuelve a pintar.
        if (editable && !hayObservaciones) faccvAgregarInfo('Observaciones');

        const dets = r.detalles || [];
        body.innerHTML = ''; added.clear();
        dets.forEach(d => addLinea({
            idcd: d.id_consignacion_detalle,
            numero: (d.consignacion_serie || '') + '-' + (d.consignacion_secuencial || ''),
            producto_codigo: d.producto_codigo, producto_nombre: d.producto_nombre, lote: d.lote, nup: d.nup, bodega_nombre: d.bodega_nombre,
            precio: d.precio_unitario, porc: d.porcentaje_impuesto,
            saldo: editable ? num(d.saldo_facturable) : num(d.cantidad),
            cantidad: num(d.cantidad), descuento: num(d.descuento), readonly: !editable,
            permitirDuplicado: true // pintar TODAS las líneas guardadas (ver addLinea)
        }));
        (r.items_extra || []).forEach(x => addItemExtra({
            id_producto: x.id_producto, producto_codigo: x.producto_codigo, producto_nombre: x.producto_nombre,
            es_bien: esBienProducto(x), id_bodega: x.id_bodega,
            precio: x.precio_unitario, cantidad: x.cantidad, descuento: x.descuento, porc: x.porcentaje_impuesto,
            id_impuesto: x.id_impuesto, lote: x.lote, fecha_caducidad: x.fecha_caducidad, nup: x.nup,
            readonly: !editable
        }));
        if (!dets.length && !(r.items_extra || []).length) body.innerHTML = '<tr><td colspan="10" class="text-center text-muted py-4">Sin líneas.</td></tr>';
        recalc();
        } catch (err) {
            console.error('Error cargando facturación de consignación:', err);
            body.innerHTML = '<tr><td colspan="10" class="text-center text-danger py-4">No se pudo cargar.</td></tr>';
        } finally {
            $('faccv-modal-loader')?.classList.add('d-none');
        }
    }

    function pintarBadge(estado) {
        const b = $('faccv_badge');
        b.textContent = (estado || '').charAt(0).toUpperCase() + (estado || '').slice(1);
        let cls = 'bg-warning bg-opacity-10 text-warning';
        if (estado === 'facturada') cls = 'bg-success bg-opacity-10 text-success';
        else if (estado === 'anulada') cls = 'bg-danger bg-opacity-10 text-danger';
        b.className = 'badge ms-2 ' + cls;
    }
    function pintarInfoCliente(c) {
        $('faccv_lbl_ruc').textContent = c.identificacion || '';
        $('faccv_lbl_direccion').textContent = c.direccion || '—';
        $('faccv_lbl_correo').textContent = c.email || '—';
        $('faccv_info_cliente').classList.toggle('d-none', !(c.identificacion || c.direccion || c.email));
    }

    window.faccvSerieChange = async function () {
        const sel = $('faccv_select_serie'); const opt = sel.options[sel.selectedIndex]; const idPunto = sel.value;
        if (!idPunto || !opt) { $('faccv_serie').value=''; $('faccv_id_punto_emision').value=''; $('faccv_secuencial').value=''; return; }
        const est = opt.dataset.codEst || '', punto = opt.dataset.codPunto || '';
        $('faccv_serie').value = est + '-' + punto; $('faccv_establecimiento').value = est; $('faccv_punto_emision').value = punto; $('faccv_id_punto_emision').value = idPunto;
        recalc(); // otra serie puede ser de otro establecimiento, con otro modo de IVA
        faccvExtraAplicarCfg(); // …y con otra configuración de facturación para los adicionales
        const res = await fetch(`${RUTA}/getSecuencialAjax?id_punto_emision=${idPunto}&fecha=${encodeURIComponent(document.getElementById('faccv_fecha')?.value || '')}`);
        const data = await res.json();
        if (!data.ok) { $('faccv_secuencial').value=''; Swal.fire('Atención', data.msg || 'No hay secuencial configurado.', 'warning'); return; }
        $('faccv_secuencial').value = data.formateado || String(data.secuencial || '').padStart(9, '0');
        $('faccv_secuencial').dataset.sec = data.secuencial || '';
    };

    window.faccvBuscarClientes = function (q) {
        clearTimeout(tCli); const dd = $('faccv_clientes_dd');
        if (!q || q.length < 2) { dd.classList.add('d-none'); return; }
        tCli = setTimeout(async () => {
            const res = await fetch(`${RUTA}/getClientesAjax?q=${encodeURIComponent(q)}`); const data = await res.json();
            dd.innerHTML = '';
            (data.data || []).forEach(c => {
                const a = document.createElement('a'); a.href = '#'; a.className = 'list-group-item list-group-item-action py-1 small';
                a.innerHTML = `<span class="fw-bold">${esc(c.nombre)}</span> <span class="text-muted">${c.identificacion ? '· ' + esc(c.identificacion) : ''}</span>`;
                a.onclick = (ev) => { ev.preventDefault(); faccvSelCliente(c); };
                dd.appendChild(a);
            });
            if (!data.data || !data.data.length) dd.innerHTML = '<span class="list-group-item small text-muted">Sin resultados.</span>';
            dd.classList.remove('d-none');
        }, 300);
    };
    /**
     * Fila fija de info adicional (como en factura de venta): la mantiene el modal,
     * no se escribe a mano. Se identifica con data-tipo y se coloca al final.
     * Si el valor viene vacío, la fila se elimina.
     *
     * `derivada = true` marca las filas que salen de OTRO campo del documento
     * (vendedor, cajero): se muestran para que se vea qué llevará la factura, pero
     * NO se guardan en `info_adicional` del documento — al generar la factura las
     * vuelve a armar el servidor desde la cabecera
     * (ConsignacionFacturaService::conCamposDeCabecera), así nunca quedan
     * desfasadas respecto del campo del que salen.
     *
     * "Observaciones" NO es una fila derivada: es una fila libre con el concepto
     * prellenado (ver faccvAgregarInfo) cuyo detalle escribe el usuario; no se copia
     * desde el campo Observaciones del documento ni desde la consignación.
     */
    function faccvInfoFija(tipo, concepto, valor, titulo, opts) {
        const o = opts || {};
        const tb = $('faccv_tbody_info');
        let fila = tb.querySelector(`tr[data-tipo="${tipo}"]`);
        const v = String(valor || '').trim();
        if (!v) { if (fila) fila.remove(); return; }
        if (fila) { fila.querySelector('.input-info-detalle').value = v; return; }
        const tr = document.createElement('tr');
        tr.className = 'row-faccv-info' + (o.derivada ? ' faccv-info-derivada' : '');
        tr.dataset.tipo = tipo;
        tr.innerHTML = `
            <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-concepto" style="padding:0 4px;height:22px;font-size:0.78rem;" value="${esc(concepto)}" readonly></td>
            <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-detalle" style="padding:0 4px;height:22px;font-size:0.78rem;" maxlength="300" value="${esc(v)}" ${o.detalleEditable ? '' : 'readonly'}></td>
            <td class="p-0 text-center pe-1"><span class="text-muted small" title="${esc(titulo)}"><i class="bi bi-lock-fill"></i></span></td>`;
        tb.appendChild(tr);
    }

    // Fila fija "Correo del cliente" en info adicional (como en factura de venta).
    function faccvInfoCorreo(email) {
        faccvInfoFija('correo-cliente', 'Correo del cliente', email, 'Se actualiza al cambiar el cliente', { detalleEditable: true });
    }

    /**
     * Filas derivadas de la cabecera del documento que viajan a la factura de venta:
     * Vendedor y Cajero según la configuración del establecimiento (los mismos
     * interruptores que usa Factura de Venta).
     */
    window.faccvInfoVendedor = function () {
        if (!(window.EMPRESA_CONFIG && EMPRESA_CONFIG.mostrar_vendedor_factura)) return;
        const sel = $('faccv_id_vendedor');
        const nombre = (sel && sel.value) ? (sel.options[sel.selectedIndex]?.text || '') : '';
        faccvInfoFija('vendedor', 'Vendedor', nombre === 'Seleccione...' ? '' : nombre, 'Sale del Vendedor del documento', { derivada: true });
    };
    // El cajero solo se anticipa mientras el documento es un borrador: en uno ya
    // facturado el cajero real es quien generó esa factura, no quien lo está viendo.
    function faccvInfoCajero(mostrar) {
        if (!(window.EMPRESA_CONFIG && EMPRESA_CONFIG.mostrar_cajero_factura)) return;
        faccvInfoFija('cajero', 'Cajero', mostrar ? (window.FACCV_USUARIO_NOMBRE || '') : '', 'Usuario que genera la factura', { derivada: true });
    }

    /** Refresca las filas derivadas de una sola vez. */
    function faccvInfoDerivadas(editable) {
        faccvInfoVendedor();
        faccvInfoCajero(editable !== false);
    }
    // Preselecciona la forma de pago SRI (data-id) en la PRIMERA fila y, si es la única
    // y su valor está en 0, le asigna el total del documento.
    function faccvAplicarFormaPago(idFp) {
        const sel = document.querySelector('#faccv_pagos_container .faccv-row-pago .faccv-fpago');
        if (!sel) return;
        if (idFp) {
            const target = String(idFp);
            for (let i = 0; i < sel.options.length; i++) {
                if (sel.options[i].getAttribute('data-id') === target) { sel.selectedIndex = i; break; }
            }
        }
        const rows = document.querySelectorAll('#faccv_pagos_container .faccv-row-pago');
        if (rows.length === 1) {
            const vinp = rows[0].querySelector('.faccv-vpago');
            if (vinp && num(vinp.value) === 0) vinp.value = num($('faccv_tot_total').textContent).toFixed(2);
        }
    }

    // Añade una fila de forma de pago (clona las opciones de la primera).
    window.faccvAgregarPago = function () {
        const cont = $('faccv_pagos_container');
        const first = cont.querySelector('.faccv-fpago');
        const opts = first ? Array.from(first.options).map(o => `<option value="${o.value}" data-id="${o.dataset.id || ''}">${esc(o.text)}</option>`).join('') : '';
        const div = document.createElement('div');
        div.className = 'row g-2 align-items-center mb-1 faccv-row-pago';
        div.innerHTML = `
            <div class="col-7"><select class="form-select form-select-sm border-0 bg-light faccv-fpago">${opts}</select></div>
            <div class="col-4"><input type="text" inputmode="decimal" class="form-control form-control-sm text-end border-0 bg-light fw-bold faccv-vpago faccv-num" value="0.00"></div>
            <div class="col-1 text-center"><button type="button" class="btn btn-link btn-sm p-0 text-danger shadow-none" onclick="this.closest('.faccv-row-pago').remove();" title="Eliminar"><i class="bi bi-x-circle-fill"></i></button></div>`;
        cont.appendChild(div);
        div.querySelector('.faccv-vpago').focus();
    };

    function collectPagos() {
        const out = [];
        document.querySelectorAll('#faccv_pagos_container .faccv-row-pago').forEach(row => {
            const forma = row.querySelector('.faccv-fpago')?.value || '';
            const valor = num(row.querySelector('.faccv-vpago')?.value);
            if (forma) out.push({ forma_pago: forma, valor });
        });
        return out;
    }

    function faccvCargarPagos(pagos) {
        const cont = $('faccv_pagos_container');
        const rows = cont.querySelectorAll('.faccv-row-pago');
        for (let i = rows.length - 1; i >= 1; i--) rows[i].remove();
        const base = cont.querySelector('.faccv-row-pago');
        if (!pagos || !pagos.length) {
            if (base) { base.querySelector('.faccv-fpago').value = ''; base.querySelector('.faccv-vpago').value = '0.00'; }
            return;
        }
        pagos.forEach((p, i) => {
            if (i === 0 && base) {
                base.querySelector('.faccv-fpago').value = p.forma_pago || '';
                base.querySelector('.faccv-vpago').value = num(p.valor).toFixed(2);
            } else {
                faccvAgregarPago();
                const all = cont.querySelectorAll('.faccv-row-pago');
                const row = all[all.length - 1];
                row.querySelector('.faccv-fpago').value = p.forma_pago || '';
                row.querySelector('.faccv-vpago').value = num(p.valor).toFixed(2);
            }
        });
    }

    function faccvSelCliente(c) {
        $('faccv_id_cliente').value = c.id;
        $('faccv_cliente_email').value = c.email || '';
        $('faccv_cliente_busqueda').value = (c.identificacion || '') + ' — ' + (c.nombre || '');
        $('faccv_clientes_dd').classList.add('d-none');
        pintarInfoCliente(c);
        // Vendedor del cliente.
        const selV = $('faccv_id_vendedor');
        if (c.id_vendedor && selV && selV.querySelector(`option[value="${c.id_vendedor}"]`)) selV.value = c.id_vendedor;
        faccvInfoVendedor(); // asignar por código no dispara el onchange del select

        // Correo del cliente → info adicional.
        faccvInfoCorreo(c.email || '');
        // Días de crédito del cliente.
        if (c.plazo !== undefined && c.plazo !== null && $('faccv_dias_credito')) $('faccv_dias_credito').value = parseInt(c.plazo, 10) || 0;
        // Forma de pago: la del cliente o la configurada por defecto.
        const idFp = c.id_forma_pago_sri || (window.EMPRESA_CONFIG && EMPRESA_CONFIG.id_forma_pago_sri_def) || null;
        faccvAplicarFormaPago(idFp);
    }

    // ── Sub-modal "Cargar consignación" ─────────────────────────────────────
    let cgModal = null, tCg = null, cgLineas = {}, cgClienteId = null;
    function getCgModal() { if (!cgModal) cgModal = new bootstrap.Modal(document.getElementById('modalFaccvCargar')); return cgModal; }

    // Manejo de modal anidado: apilar por encima del modal principal y, al cerrar,
    // restaurar el body y quitar backdrops sobrantes (si no, un backdrop bloquea la edición).
    function apilarModalAnidado(id) {
        const el = document.getElementById(id);
        if (!el) return;
        el.addEventListener('shown.bs.modal', () => {
            const abiertos = document.querySelectorAll('.modal.show').length;
            const z = 1055 + abiertos * 20;
            el.style.zIndex = z;
            const bds = document.querySelectorAll('.modal-backdrop');
            if (bds.length) bds[bds.length - 1].style.zIndex = z - 5;
        });
        el.addEventListener('hidden.bs.modal', () => {
            const abiertos = document.querySelectorAll('.modal.show').length;
            if (abiertos > 0) {
                document.body.classList.add('modal-open');
                const bds = document.querySelectorAll('.modal-backdrop');
                for (let i = bds.length - 1; i >= abiertos; i--) bds[i].remove();
            }
        });
    }
    apilarModalAnidado('modalFaccvCargar');
    // El de descuento rápido se puede abrir sobre el modal principal o sobre el
    // sub-modal "Cargar consignación": necesita el mismo apilado/limpieza.
    apilarModalAnidado('modalFaccvDescuento');

    window.faccvAbrirCargar = function () {
        $('faccv_cg_busqueda').value = '';
        $('faccv_cg_dd').classList.add('d-none');
        $('faccv_cg_consinfo').textContent = '';
        $('faccv_cg_body').innerHTML = '<tr><td colspan="11" class="text-center text-muted py-4">Busque una consignación por cliente o número.</td></tr>';
        $('faccv_cg_info').textContent = '';
        cgLineas = {};
        getCgModal().show();
        setTimeout(() => $('faccv_cg_busqueda').focus(), 350);
    };

    window.faccvCgBuscar = function (q) {
        clearTimeout(tCg); const dd = $('faccv_cg_dd');
        if (!q || q.length < 2) { dd.classList.add('d-none'); return; }
        tCg = setTimeout(async () => {
            const res = await fetch(`${RUTA}/buscarConsignacionesAjax?q=${encodeURIComponent(q)}`); const data = await res.json();
            dd.innerHTML = '';
            (data.data || []).forEach(c => {
                const numero = (c.serie || '') + '-' + (c.secuencial || '');
                const a = document.createElement('a'); a.href = '#'; a.className = 'list-group-item list-group-item-action py-1 small';
                a.innerHTML = `<span class="fw-bold text-primary">${esc(numero)}</span> <span class="ms-1">${esc(c.cliente_nombre)}</span> <span class="text-muted">${c.cliente_identificacion ? '· ' + esc(c.cliente_identificacion) : ''}</span>`;
                a.onclick = (ev) => { ev.preventDefault(); faccvCgSelect(c.id_consignacion, numero, c.cliente_nombre, c.id_cliente); };
                dd.appendChild(a);
            });
            if (!data.data || !data.data.length) dd.innerHTML = '<span class="list-group-item small text-muted">Sin consignaciones con saldo.</span>';
            dd.classList.remove('d-none');
        }, 300);
    };

    async function faccvCgSelect(idCons, numero, cliente, idCliente) {
        cgClienteId = idCliente || null;
        $('faccv_cg_dd').classList.add('d-none');
        $('faccv_cg_busqueda').value = numero + ' · ' + cliente;
        $('faccv_cg_consinfo').innerHTML = '<i class="bi bi-box-seam me-1"></i> Consignación <b>' + esc(numero) + '</b> — ' + esc(cliente);
        const body = $('faccv_cg_body');
        body.innerHTML = '<tr><td colspan="11" class="text-center py-3"><div class="spinner-border spinner-border-sm text-primary"></div></td></tr>';
        const res = await fetch(`${RUTA}/getLineasFacturablesAjax?id=${idCons}`); const data = await res.json();
        const lineas = (data.ok && data.data) ? data.data : [];
        if (!lineas.length) { body.innerHTML = '<tr><td colspan="11" class="text-center text-muted py-4">Sin saldo facturable.</td></tr>'; $('faccv_cg_info').textContent = ''; return; }
        body.innerHTML = lineas.map(l => {
            const idcd = parseInt(l.id_consignacion_detalle, 10);
            cgLineas[idcd] = { idcd, numero, producto_codigo: l.producto_codigo, producto_nombre: l.producto_nombre, lote: l.lote, nup: l.nup, bodega_nombre: l.bodega_nombre, porc: num(l.porcentaje_impuesto), saldo: num(l.saldo_facturable) };
            const ya = added.has(idcd);
            const precioCons = num(l.precio_unitario), saldo = num(l.saldo_facturable);
            let opts = `<option value="${precioCons}">P. Consignación ($${precioCons.toFixed(2)})</option>`;
            (l.precios_lista || []).forEach(pl => { opts += `<option value="${num(pl.precio)}">${esc(pl.nombre_precio)} ($${num(pl.precio).toFixed(2)})</option>`; });
            return `<tr data-idcd="${idcd}" class="${ya ? 'table-warning' : ''}">
                <td class="text-center"><input type="checkbox" class="cg-chk" ${ya ? 'disabled title="Ya agregado"' : 'checked'}></td>
                <td class="small">${esc(l.producto_codigo || '—')}</td>
                <td class="small">${esc(l.producto_nombre || '')}</td>
                <td class="text-end small">${saldo.toFixed(2)}</td>
                <td class="small">${esc(l.lote && l.lote !== 'sin_lote' ? l.lote : '—')}</td>
                <td class="small">${esc(l.nup || '—')}</td>
                <td><select class="form-select form-select-sm cg-precios" style="min-width:130px;font-size:.78rem;" onchange="faccvCgPrecioSel(this)" ${ya ? 'disabled' : ''}>${opts}</select></td>
                <td><input type="text" inputmode="decimal" class="form-control form-control-sm text-end cg-precio faccv-num" style="width:80px;font-size:.78rem;" value="${precioCons.toFixed(DEC_P)}" oninput="faccvCgRowCalc(this)" ${ya ? 'disabled' : ''}></td>
                <td><input type="text" inputmode="decimal" class="form-control form-control-sm text-end cg-cant faccv-num" style="width:70px;font-size:.78rem;" value="${saldo}" oninput="faccvCgRowCalc(this)" ${ya ? 'disabled' : ''}></td>
                <td>
                    <div class="d-flex align-items-center">
                        <input type="text" inputmode="decimal" class="form-control form-control-sm text-end cg-desc faccv-num" style="width:70px;font-size:.78rem;" value="0.00" oninput="faccvCgRowCalc(this)" ${(ya || !EDITAR_DESC) ? 'disabled' : ''}>
                        ${(ya || !EDITAR_DESC) ? '' : `<button type="button" class="btn btn-link btn-sm p-0 ps-1 text-primary shadow-none border-0" onclick="faccvAbrirDescuento(this)" title="Aplicar descuento rápido (% o $)"><i class="bi bi-plus-circle"></i></button>`}
                    </div>
                </td>
                <td class="text-end small pe-2 cg-subtotal">0.00</td>
            </tr>`;
        }).join('');
        document.querySelectorAll('#faccv_cg_body .cg-cant').forEach(inp => faccvCgRowCalc(inp));
        $('faccv_cg_info').textContent = lineas.length + ' producto(s) con saldo';
    }

    window.faccvCgPrecioSel = function (sel) {
        const tr = sel.closest('tr'); tr.querySelector('.cg-precio').value = num(sel.value).toFixed(DEC_P); faccvCgRowCalc(tr.querySelector('.cg-precio'));
    };
    window.faccvCgRowCalc = function (inp) {
        const tr = inp.closest('tr'); const meta = cgLineas[parseInt(tr.dataset.idcd, 10)]; if (!meta) return;
        const saldo = num(meta.saldo);
        const cantEl = tr.querySelector('.cg-cant'), precioEl = tr.querySelector('.cg-precio'), descEl = tr.querySelector('.cg-desc');
        let cant = num(cantEl.value); if (cant < 0) cant = 0; if (cant > saldo) { cant = saldo; cantEl.value = saldo; }
        let precio = num(precioEl.value); if (precio < 0) { precio = 0; precioEl.value = 0; }
        const bruto = precio * cant;
        let desc = num(descEl.value); if (desc < 0) desc = 0; if (desc > bruto) { desc = bruto; descEl.value = bruto.toFixed(2); }
        tr.querySelector('.cg-subtotal').textContent = (bruto - desc).toFixed(2);
    };
    window.faccvCgToggleAll = function (chk) {
        document.querySelectorAll('#faccv_cg_body .cg-chk:not(:disabled)').forEach(c => c.checked = chk.checked);
    };
    window.faccvCgAgregar = function () {
        let agregadas = 0;
        document.querySelectorAll('#faccv_cg_body tr[data-idcd]').forEach(tr => {
            const chk = tr.querySelector('.cg-chk');
            if (!chk || !chk.checked || chk.disabled) return;
            const idcd = parseInt(tr.dataset.idcd, 10); const meta = cgLineas[idcd]; if (!meta) return;
            const cant = num(tr.querySelector('.cg-cant').value); if (cant <= 0) return;
            const precio = num(tr.querySelector('.cg-precio').value);
            const desc = num(tr.querySelector('.cg-desc').value);
            const ok = addLinea({ idcd, numero: meta.numero, producto_codigo: meta.producto_codigo, producto_nombre: meta.producto_nombre, lote: meta.lote, nup: meta.nup, bodega_nombre: meta.bodega_nombre, precio, saldo: meta.saldo, cantidad: cant, descuento: desc, porc: meta.porc, readonly: false });
            if (ok) agregadas++;
        });
        recalc();
        getCgModal().hide();
        // Si el documento aún no tiene cliente, tomar el de la consignación (con su vendedor,
        // días de crédito, forma de pago y correo en info adicional).
        if (agregadas > 0 && !$('faccv_id_cliente').value && cgClienteId) {
            fetch(`${RUTA}/getClienteAjax?id=${cgClienteId}`)
                .then(r => r.json())
                .then(d => { if (d.ok && d.data) faccvSelCliente(d.data); })
                .catch(() => {});
        }
        if (agregadas === 0) Swal.fire('Info', 'No se agregó ningún producto (marque al menos uno con cantidad > 0).', 'info');
    };

    // cfg: {idcd, numero, producto_codigo, producto_nombre, lote, nup, bodega_nombre, precio, saldo, cantidad, descuento, porc, readonly}
    // Precio y cantidad se definen en el sub-modal "Cargar consignación" y aquí se muestran
    // como valores fijos (para cambiarlos se quita la línea y se vuelve a cargar). El
    // DESCUENTO sí es editable aquí, igual que en Factura de Venta: input por línea más el
    // botón de descuento rápido (% o $, con opción de aplicarlo a todos los ítems).
    // Los valores vigentes viven siempre en los data-* de la fila.
    function addLinea(cfg) {
        const idcd = parseInt(cfg.idcd, 10);
        // `added` evita agregar DOS VECES la misma línea de consignación desde el sub-modal
        // "Cargar consignación". Al CARGAR un documento ya guardado (cfg.permitirDuplicado)
        // no se filtra: hay documentos —los migrados del sistema anterior— cuyas líneas
        // comparten id_consignacion_detalle, y filtrarlos escondía ítems que sí están en la
        // base (una factura de 43 ítems por NUP se veía con 5).
        if (cfg.permitirDuplicado !== true && added.has(idcd)) return false;
        added.add(idcd);
        const body = $('faccv_lineas_body');
        if (body.querySelector('td[colspan]')) body.innerHTML = '';
        const loteNup = [cfg.lote, cfg.nup].filter(x => x && x !== 'sin_lote').join(' / ') || '—';
        const precio = num(cfg.precio), porc = num(cfg.porc), cant = num(cfg.cantidad), desc = num(cfg.descuento);
        const neto = Math.max(0, precio * cant - desc);
        const tr = document.createElement('tr'); tr.className = 'row-detalle';
        tr.dataset.idcd = idcd; tr.dataset.porc = porc;
        // Las líneas de consignación van siempre antes que los ítems adicionales.
        const primerExtra = body.querySelector('tr[data-extra]');
        tr.dataset.precio = precio; tr.dataset.cant = cant; tr.dataset.desc = desc;
        tr.innerHTML = `
            <td class="ps-3 small">${esc(cfg.numero || '')}</td>
            <td class="small">${cfg.producto_codigo ? esc(cfg.producto_codigo) + ' · ' : ''}${esc(cfg.producto_nombre || '')}</td>
            <td class="small">${esc(loteNup)}</td>
            <td class="small">${esc(cfg.bodega_nombre || '—')}</td>
            <td class="text-end small">${precio.toFixed(DEC_P)}</td>
            <td class="text-end small">${cant.toFixed(2)}</td>
            <td class="text-end">${(!cfg.readonly && EDITAR_DESC) ? `
                <div class="d-flex align-items-center justify-content-end">
                    <input type="text" inputmode="decimal" class="form-control form-control-sm input-detalle text-end text-danger faccv-input-desc faccv-num" style="width:74px;" value="${desc.toFixed(2)}" oninput="faccvLineaDesc(this)" onblur="faccvLineaDescBlur(this)">
                    <button type="button" class="btn btn-link btn-sm p-0 ps-1 text-primary shadow-none border-0" onclick="faccvAbrirDescuento(this)" title="Aplicar descuento rápido (% o $)"><i class="bi bi-plus-circle"></i></button>
                </div>` : `<span class="small">${desc.toFixed(2)}</span>`}</td>
            <td class="text-center small">${fmtPct(porc)}</td>
            <td class="text-end small pe-3 fw-semibold faccv-sub">${neto.toFixed(2)}</td>
            <td class="text-center">${cfg.readonly ? '' : `<i class="bi bi-x-circle remove-row" role="button" onclick="faccvQuitar(this)" title="Quitar"></i>`}</td>`;
        body.insertBefore(tr, primerExtra);
        $('faccv_lineas_info').textContent = contarLineas() + ' línea(s)';
        return true;
    }

    // Filas de la tabla principal: líneas de consignación (data-idcd) + ítems adicionales (data-extra).
    const SEL_FILAS = '#faccv_lineas_body tr[data-idcd], #faccv_lineas_body tr[data-extra]';

    // Número de líneas realmente pintadas. NO usar added.size: un documento puede tener
    // varias líneas con el mismo id_consignacion_detalle (ver addLinea).
    function contarLineas() { return document.querySelectorAll(SEL_FILAS).length; }

    // ── Ítems adicionales ────────────────────────────────────────────────────
    // Productos o servicios del catálogo que NO vienen de una consignación (transporte, un
    // producto extra…). Precio, cantidad y descuento se editan en la fila; un bien
    // inventariable necesita bodega: la factura generada saca de ahí su stock. El servidor
    // vuelve a leer nombre e IVA del catálogo (ConsignacionFacturaService::normalizarItemsExtra).
    function esBienProducto(p) {
        const inv = p.inventariable;
        const esInv = inv === true || inv === 't' || inv === 'true' || inv === 1 || inv === '1';
        return esInv && String(p.tipo_produccion || '01') !== '02';
    }
    function bodegaPorDefecto() {
        const lista = window.FACCV_BODEGAS || [];
        const def = lista.find(b => b.es_default) || lista[0];
        return def ? def.id : '';
    }
    function opcionesBodega(sel) {
        const lista = window.FACCV_BODEGAS || [];
        let html = '<option value="">— Sin bodega —</option>';
        lista.forEach(b => { html += `<option value="${b.id}" ${String(b.id) === String(sel) ? 'selected' : ''}>${esc(b.nombre)}</option>`; });
        return html;
    }
    function nombreBodega(id) {
        const b = (window.FACCV_BODEGAS || []).find(x => String(x.id) === String(id));
        return b ? b.nombre : '';
    }

    // cfg: {id_producto, producto_codigo, producto_nombre, es_bien, id_bodega, bodega_nombre, precio, cantidad, descuento, porc, readonly}
    function addItemExtra(cfg) {
        const body = $('faccv_lineas_body');
        if (body.querySelector('td[colspan]')) body.innerHTML = '';
        const precio = num(cfg.precio), porc = num(cfg.porc), cant = cfg.cantidad === undefined ? 1 : num(cfg.cantidad), desc = num(cfg.descuento);
        const neto = round2(Math.max(0, round2(precio * cant) - desc));
        const tr = document.createElement('tr');
        tr.className = 'row-detalle faccv-extra';
        tr.dataset.extra = '1';
        tr.dataset.idprod = cfg.id_producto || '';
        tr.dataset.esbien = cfg.es_bien ? '1' : '0';
        tr.dataset.porc = porc; tr.dataset.precio = precio; tr.dataset.cant = cant; tr.dataset.desc = desc;
        tr.dataset.idimp = cfg.id_impuesto || '';
        tr.dataset.lote = cfg.lote || ''; tr.dataset.cad = cfg.fecha_caducidad || ''; tr.dataset.nup = cfg.nup || '';
        tr.dataset.precios = JSON.stringify(cfg.id_producto ? [{ precio: precio, nombre: '' }] : []);
        const etiqueta = cfg.id_producto ? ((cfg.producto_codigo ? cfg.producto_codigo + ' · ' : '') + (cfg.producto_nombre || '')) : '';
        const badge = '<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25" title="Ítem adicional: no viene de una consignación">Adicional</span>';
        if (cfg.readonly) {
            tr.dataset.ro = '1';
            tr.innerHTML = `
                <td class="ps-3 small">${badge}</td>
                <td class="small">${esc(etiqueta)}</td>
                <td class="small">${esc(textoLoteExtra(cfg)) || '—'}</td>
                <td class="small">${esc(cfg.bodega_nombre || nombreBodega(cfg.id_bodega) || '—')}</td>
                <td class="text-end small">${precio.toFixed(DEC_P)}</td>
                <td class="text-end small">${cant.toFixed(2)}</td>
                <td class="text-end small">${desc.toFixed(2)}</td>
                <td class="text-center small">${fmtPct(porc)}</td>
                <td class="text-end small pe-3 fw-semibold faccv-sub">${neto.toFixed(2)}</td>
                <td></td>`;
        } else {
            const idBod = (cfg.id_bodega !== undefined && cfg.id_bodega !== null) ? cfg.id_bodega : bodegaPorDefecto();
            tr.innerHTML = `
                <td class="ps-3 small">${badge}</td>
                <td style="min-width:260px;">
                    <input type="text" class="form-control form-control-sm input-detalle faccv-extra-prod" placeholder="Buscar producto o servicio..." value="${esc(etiqueta)}" autocomplete="off"
                           oninput="faccvExtraBuscar(this)" onkeydown="faccvExtraTecla(event, this)" ${cfg.id_producto ? 'readonly' : ''}>
                    <div class="faccv-extra-stock x-small text-muted" style="font-size:.68rem;"></div>
                </td>
                <td class="faccv-extra-lote-td" style="min-width:120px;"></td>
                <td><select class="form-select form-select-sm input-detalle faccv-extra-bodega" onchange="faccvExtraBodega(this)">${opcionesBodega(idBod)}</select></td>
                <td class="text-end faccv-extra-precio-td"></td>
                <td class="text-end"><input type="text" inputmode="decimal" class="form-control form-control-sm input-detalle text-end faccv-extra-cant faccv-num" style="width:70px;" value="${cant}" oninput="faccvExtraCalc(this)" onblur="faccvExtraCantBlur(this)"></td>
                <td class="text-end faccv-extra-desc-td"></td>
                <td class="text-center small faccv-extra-iva"></td>
                <td class="text-end small pe-3 fw-semibold faccv-sub">${neto.toFixed(2)}</td>
                <td class="text-center"><i class="bi bi-x-circle remove-row" role="button" onclick="faccvQuitar(this)" title="Quitar"></i></td>`;
            tr.dataset.bodega = idBod || '';
        }
        body.appendChild(tr);
        if (!cfg.readonly) pintarControlesExtra(tr);
        $('faccv_lineas_info').textContent = contarLineas() + ' línea(s)';
        return tr;
    }

    window.faccvAgregarItemExtra = function () {
        const tr = addItemExtra({ cantidad: 1, precio: 0, descuento: 0, porc: 0 });
        recalc();
        const inp = tr.querySelector('.faccv-extra-prod');
        if (inp) inp.focus();
    };

    // Precio o cantidad cambiados en la fila: actualiza data-*, capea el descuento y repinta.
    window.faccvExtraCalc = function (inp) {
        const tr = inp.closest('tr'); if (!tr) return;
        const inpP = tr.querySelector('.faccv-extra-precio');
        let precio = inpP ? num(inpP.value) : num(tr.dataset.precio); if (precio < 0) precio = 0;
        let cant = num(tr.querySelector('.faccv-extra-cant')?.value); if (cant < 0) cant = 0;
        tr.dataset.precio = precio; tr.dataset.cant = cant;
        const inpDesc = tr.querySelector('.faccv-input-desc');
        if (inpDesc) { faccvLineaDesc(inpDesc); return; } // capea el descuento al nuevo bruto y recalcula
        const bruto = round2(precio * cant);
        if (num(tr.dataset.desc) > bruto) tr.dataset.desc = bruto;
        tr.querySelector('.faccv-sub').textContent = round2(Math.max(0, bruto - num(tr.dataset.desc))).toFixed(2);
        recalc();
    };

    window.faccvExtraBodega = function (sel) {
        const tr = sel.closest('tr'); if (!tr) return;
        tr.dataset.bodega = sel.value || '';
        const info = tr.querySelector('.faccv-extra-stock'); if (info) info.textContent = '';
        tr._lotes = undefined; tr.dataset.lote = ''; tr.dataset.cad = '';
        pintarLoteExtra(tr);
    };

    // Buscador de producto de la fila: lista flotante (position:fixed en <body>), si no el
    // scroll de la tabla la recortaría.
    let tProd = null, prodInput = null;
    function prodDropdown() {
        let dd = $('faccv_prod_dd');
        if (!dd) {
            dd = document.createElement('div');
            dd.id = 'faccv_prod_dd';
            dd.className = 'list-group shadow d-none'; // mismo contenedor que la lista de Factura de Venta
            document.body.appendChild(dd);
        }
        return dd;
    }
    function cerrarProdDropdown() { const dd = $('faccv_prod_dd'); if (dd) dd.classList.add('d-none'); }

    window.faccvExtraBuscar = function (inp) {
        clearTimeout(tProd);
        prodInput = inp;
        const q = inp.value.trim();
        if (q.length < 2) { cerrarProdDropdown(); return; }
        const dd = prodDropdown();
        const posicionar = () => {
            const r = inp.getBoundingClientRect();
            dd.style.left = r.left + 'px';
            dd.style.top = (r.bottom + 2) + 'px';
            dd.style.width = Math.max(r.width, 400) + 'px';
        };
        tProd = setTimeout(async () => {
            const tr = inp.closest('tr');
            const idBod = tr ? (tr.dataset.bodega || '') : '';
            posicionar();
            dd.innerHTML = '<div class="list-group-item small text-muted">Buscando...</div>';
            dd.classList.remove('d-none');
            let data;
            try {
                const res = await fetch(`${RUTA}/getProductosAjax?q=${encodeURIComponent(q)}&id_bodega=${encodeURIComponent(idBod)}`);
                data = await res.json();
            } catch (e) {
                if (prodInput === inp) dd.innerHTML = '<div class="list-group-item small text-danger">No se pudo buscar (conexión). Vuelva a escribir para reintentar.</div>';
                return;
            }
            if (prodInput !== inp || inp.value.trim() !== q) return; // ya se busca otra cosa u otra fila
            dd.innerHTML = '';
            const lista = (data && data.ok && data.data) ? data.data : [];
            // Misma tarjeta que la lista de productos de Factura de Venta: nombre en negrita,
            // código (y código de barras) debajo; a la derecha el saldo en la bodega de la fila
            // (verde con stock, rojo sin stock; solo bienes) y el precio.
            lista.forEach(p => {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'list-group-item list-group-item-action small py-1 border-bottom';
                let saldoHtml = '';
                if (p.es_bien && p.stock !== null && p.stock !== undefined) {
                    const saldo = num(p.stock);
                    const cls = saldo > 0 ? 'success' : 'danger';
                    saldoHtml = `<span class="badge bg-${cls} bg-opacity-10 text-${cls} border border-${cls} border-opacity-10" title="Saldo disponible en la bodega de la fila">
                                    <i class="bi bi-box-seam me-1"></i>${saldo.toFixed(2)}
                                 </span>`;
                }
                b.innerHTML = `
                    <div class="d-flex justify-content-between align-items-center text-start">
                        <div class="pe-3">
                            <div class="fw-bold text-dark">${esc(p.nombre)}</div>
                            <div class="x-small text-muted">${esc(p.codigo || '')} ${p.codigo_barras ? '| ' + esc(p.codigo_barras) : ''}</div>
                        </div>
                        <div class="d-flex align-items-center gap-1 flex-shrink-0">
                            ${saldoHtml}
                            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-10">$${num(p.precio_base).toFixed(2)}</span>
                        </div>
                    </div>`;
                b.onmousedown = (ev) => { ev.preventDefault(); faccvExtraSeleccionar(inp, p); };
                dd.appendChild(b);
            });
            if (!lista.length) dd.innerHTML = '<div class="list-group-item small text-muted">Sin coincidencias en el catálogo</div>';
            posicionar();
            dd.classList.remove('d-none');
        }, 400);
    };

    function faccvExtraSeleccionar(inp, p) {
        const tr = inp.closest('tr'); if (!tr) return;
        cerrarProdDropdown();
        tr.dataset.idprod = p.id;
        tr.dataset.esbien = p.es_bien ? '1' : '0';
        tr.dataset.porc = num(p.porcentaje_impuesto);
        tr.dataset.idimp = p.id_impuesto || '';
        tr.dataset.precio = num(num(p.precio_base).toFixed(DEC_P));
        // Precios que se pueden elegir aunque la serie no permita editar el precio: el base y los
        // de su lista de precios (el servidor acepta solo esos: getPreciosPermitidos).
        const precios = [{ precio: num(p.precio_base), nombre: 'Precio base' }];
        (p.precios_lista || []).forEach(pl => {
            const v = num(pl.precio);
            if (!precios.some(x => Math.abs(x.precio - v) < 0.000001)) precios.push({ precio: v, nombre: pl.nombre_precio || '' });
        });
        tr.dataset.precios = JSON.stringify(precios);
        tr._lotes = undefined; tr.dataset.lote = ''; tr.dataset.cad = ''; tr.dataset.nup = '';
        inp.value = (p.codigo ? p.codigo + ' · ' : '') + (p.nombre || '');
        inp.readOnly = true; // selección tipo "chip": Backspace/Delete la limpia entera
        const info = tr.querySelector('.faccv-extra-stock');
        if (info) info.textContent = (p.es_bien && p.stock !== null && p.stock !== undefined) ? 'Stock en la bodega: ' + num(p.stock).toFixed(2) : '';
        pintarControlesExtra(tr);
        faccvExtraCalc(tr.querySelector('.faccv-extra-cant'));
        const inpCant = tr.querySelector('.faccv-extra-cant');
        if (inpCant) { inpCant.focus(); inpCant.select(); }
    }

    window.faccvExtraTecla = function (ev, inp) {
        const tr = inp.closest('tr'); if (!tr) return;
        if (tr.dataset.idprod && (ev.key === 'Backspace' || ev.key === 'Delete')) {
            ev.preventDefault();
            tr.dataset.idprod = ''; tr.dataset.esbien = '0'; tr.dataset.porc = 0; tr.dataset.idimp = '';
            tr.dataset.precios = '[]'; tr._lotes = undefined; tr.dataset.lote = ''; tr.dataset.cad = ''; tr.dataset.nup = '';
            inp.value = ''; inp.readOnly = false;
            pintarControlesExtra(tr);
            const info = tr.querySelector('.faccv-extra-stock'); if (info) info.textContent = '';
            cerrarProdDropdown();
            recalc();
        } else if (ev.key === 'Escape') {
            cerrarProdDropdown();
        } else if (ev.key === 'Enter') {
            ev.preventDefault();
            const dd = $('faccv_prod_dd');
            const b = (dd && !dd.classList.contains('d-none') && prodInput === inp) ? dd.querySelector('button') : null;
            if (b && b.onmousedown) b.onmousedown(new MouseEvent('mousedown'));
        }
    };

    // ── Configuración de facturación de la serie aplicada a los adicionales ──
    // Igual que Factura de Venta: precio / descuento / IVA editables o no, y lote, caducidad
    // y NUP obligatorios para bienes inventariables. El servidor lo vuelve a revisar.
    function cfgFact() {
        const id = $('faccv_id_punto_emision')?.value || '';
        return Object.assign({ editar_precio: true, editar_descuento: true, editar_iva: true,
                               obligatorio_lotes: false, obligatorio_cad: false, obligatorio_nup: false },
                             window.FACCV_CFG_DEF || {}, (window.FACCV_CFG_PUNTO || {})[id] || {});
    }
    function fechaCorta(iso) {
        const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(iso || ''));
        return m ? `${m[3]}-${m[2]}-${m[1]}` : '';
    }
    function textoLoteExtra(x) {
        const partes = [];
        if (x.lote) partes.push(x.lote === 'sin_lote' ? 'Sin lote' : 'Lote ' + x.lote);
        if (x.fecha_caducidad) partes.push('Vence ' + fechaCorta(x.fecha_caducidad));
        if (x.nup) partes.push('NUP ' + x.nup);
        return partes.join(' · ');
    }
    function pintarControlesExtra(tr) {
        if (!tr || tr.dataset.ro) return;
        const c = cfgFact();
        const precio = num(tr.dataset.precio), desc = num(tr.dataset.desc), porc = num(tr.dataset.porc);

        // Precio
        const tdP = tr.querySelector('.faccv-extra-precio-td');
        if (tdP) {
            let precios = []; try { precios = JSON.parse(tr.dataset.precios || '[]'); } catch (e) {}
            if (c.editar_precio) {
                tdP.innerHTML = `<input type="text" inputmode="decimal" class="form-control form-control-sm input-detalle text-end faccv-extra-precio faccv-num" style="width:86px;" value="${precio.toFixed(DEC_P)}" oninput="faccvExtraCalc(this)">`;
            } else if (precios.length > 1) {
                tdP.innerHTML = `<select class="form-select form-select-sm input-detalle text-end faccv-extra-precio-sel" style="min-width:96px;" onchange="faccvExtraPrecioSel(this)" title="La serie no permite editar el precio: elija uno de la lista del producto">`
                    + precios.map(pp => `<option value="${pp.precio}" ${Math.abs(pp.precio - precio) < 0.000001 ? 'selected' : ''}>${num(pp.precio).toFixed(DEC_P)}${pp.nombre ? ' · ' + esc(pp.nombre) : ''}</option>`).join('')
                    + `</select>`;
            } else {
                tdP.innerHTML = `<span class="small" title="La serie no permite editar el precio en la factura">${precio.toFixed(DEC_P)}</span>`;
            }
        }

        // Descuento
        const tdD = tr.querySelector('.faccv-extra-desc-td');
        if (tdD) {
            if (c.editar_descuento) {
                tdD.innerHTML = `<div class="d-flex align-items-center justify-content-end">
                        <input type="text" inputmode="decimal" class="form-control form-control-sm input-detalle text-end text-danger faccv-input-desc faccv-num" style="width:74px;" value="${desc.toFixed(2)}" oninput="faccvLineaDesc(this)" onblur="faccvLineaDescBlur(this)">
                        <button type="button" class="btn btn-link btn-sm p-0 ps-1 text-primary shadow-none border-0" onclick="faccvAbrirDescuento(this)" title="Aplicar descuento rápido (% o $)"><i class="bi bi-plus-circle"></i></button>
                    </div>`;
            } else {
                tr.dataset.desc = 0; // la serie no permite descuentos en la factura
                tdD.innerHTML = `<span class="small" title="La serie no permite descuentos en la factura">0.00</span>`;
            }
        }

        // IVA
        const tdI = tr.querySelector('.faccv-extra-iva');
        if (tdI) {
            const tarifas = window.FACCV_TARIFAS || [];
            if (c.editar_iva && tr.dataset.idprod && tarifas.length) {
                const idSel = String(tr.dataset.idimp || '');
                tdI.innerHTML = `<select class="form-select form-select-sm input-detalle text-center faccv-extra-iva-sel" style="min-width:70px;" onchange="faccvExtraIva(this)">`
                    + tarifas.map(t => `<option value="${t.id}" data-porc="${t.porc}" ${String(t.id) === idSel ? 'selected' : ''}>${esc(t.nombre || fmtPct(t.porc))}</option>`).join('')
                    + `</select>`;
            } else {
                tdI.textContent = fmtPct(porc);
            }
        }

        pintarLoteExtra(tr);
        const sub = tr.querySelector('.faccv-sub');
        if (sub) sub.textContent = round2(Math.max(0, round2(num(tr.dataset.precio) * num(tr.dataset.cant)) - num(tr.dataset.desc))).toFixed(2);
    }

    // Lote / caducidad (selector con los lotes con saldo de la bodega) y NUP, solo para
    // bienes inventariables y solo si la serie los exige.
    function pintarLoteExtra(tr) {
        const td = tr.querySelector('.faccv-extra-lote-td'); if (!td) return;
        const c = cfgFact();
        const esBien = tr.dataset.esbien === '1' && !!tr.dataset.idprod;
        const pideLote = esBien && (c.obligatorio_lotes || c.obligatorio_cad);
        const pideNup  = esBien && c.obligatorio_nup;
        if (!pideLote && !pideNup) {
            tr.dataset.lote = ''; tr.dataset.cad = ''; tr.dataset.nup = '';
            td.innerHTML = '<span class="small text-muted">—</span>';
            return;
        }
        let html = '';
        if (pideLote) {
            if (!tr.dataset.bodega) {
                html += '<div class="small text-muted">Elija la bodega</div>';
            } else if (tr._lotes === undefined) {
                html += '<div class="small text-muted">Cargando lotes…</div>';
                cargarLotesExtra(tr);
            } else {
                const lotes = tr._lotes || [];
                const sel = tr.dataset.lote || '';
                let opts = '<option value="">Lote…</option>';
                let hay = false;
                lotes.forEach(l => {
                    const v = l.numero_lote || 'sin_lote';
                    const cad = l.fecha_caducidad ? String(l.fecha_caducidad).substring(0, 10) : '';
                    if (v === sel) hay = true;
                    opts += `<option value="${esc(v)}" data-cad="${esc(cad)}" ${v === sel ? 'selected' : ''}>${esc(v === 'sin_lote' ? 'Sin lote' : v)}${cad ? ' · ' + fechaCorta(cad) : ''} (${num(l.stock_lote).toFixed(2)})</option>`;
                });
                // Lote guardado que ya no tiene saldo: se conserva para no perderlo al editar.
                if (sel && !hay) opts += `<option value="${esc(sel)}" data-cad="${esc(tr.dataset.cad || '')}" selected>${esc(sel === 'sin_lote' ? 'Sin lote' : sel)}${tr.dataset.cad ? ' · ' + fechaCorta(tr.dataset.cad) : ''}</option>`;
                html += `<select class="form-select form-select-sm input-detalle faccv-extra-lote" style="font-size:.72rem;" onchange="faccvExtraLote(this)">${opts}</select>`;
                if (!lotes.length && !sel) html += '<div class="text-danger" style="font-size:.66rem;">Sin lotes con saldo en la bodega</div>';
            }
        }
        if (pideNup) {
            html += `<input type="text" class="form-control form-control-sm input-detalle faccv-extra-nup mt-1" style="font-size:.72rem;" placeholder="NUP / serie" maxlength="100" value="${esc(tr.dataset.nup || '')}" oninput="this.closest('tr').dataset.nup = this.value">`;
        }
        td.innerHTML = html;
    }

    async function cargarLotesExtra(tr) {
        const idProd = tr.dataset.idprod, idBod = tr.dataset.bodega;
        if (!idProd || !idBod) return;
        const clave = idProd + '_' + idBod;
        if (tr._lotesCargando === clave) return;
        tr._lotesCargando = clave;
        let lotes = [];
        try {
            const res = await fetch(`${RUTA}/getLotesAjax?id_producto=${encodeURIComponent(idProd)}&id_bodega=${encodeURIComponent(idBod)}`);
            const data = await res.json();
            lotes = (data && data.ok && Array.isArray(data.data)) ? data.data : [];
        } catch (e) { lotes = []; }
        tr._lotesCargando = null;
        if (tr.dataset.idprod !== idProd || tr.dataset.bodega !== idBod) return; // la fila cambió mientras tanto
        tr._lotes = lotes;
        pintarLoteExtra(tr);
    }

    window.faccvExtraLote = function (sel) {
        const tr = sel.closest('tr'); if (!tr) return;
        const opt = sel.options[sel.selectedIndex];
        tr.dataset.lote = sel.value || '';
        tr.dataset.cad = (opt && opt.dataset.cad) || '';
    };
    window.faccvExtraPrecioSel = function (sel) {
        const tr = sel.closest('tr'); if (!tr) return;
        tr.dataset.precio = num(sel.value);
        faccvExtraCalc(sel);
    };
    window.faccvExtraIva = function (sel) {
        const tr = sel.closest('tr'); if (!tr) return;
        const opt = sel.options[sel.selectedIndex];
        tr.dataset.idimp = sel.value || '';
        tr.dataset.porc = num(opt ? opt.dataset.porc : 0);
        recalc();
    };
    // Cantidad con los decimales de la serie (CMG_decimalesPunto), como en Factura de Venta.
    window.faccvExtraCantBlur = function (inp) {
        const d = (typeof window.CMG_decimalesPunto === 'function')
            ? (window.CMG_decimalesPunto($('faccv_id_punto_emision')?.value) || {}).cantidad : null;
        if (d !== null && d !== undefined && inp.value !== '') {
            inp.value = num(num(inp.value).toFixed(d));
            faccvExtraCalc(inp);
        }
    };
    // Serie cambiada: repintar los controles de cada adicional editable.
    window.faccvExtraAplicarCfg = function () {
        document.querySelectorAll('#faccv_lineas_body tr[data-extra]').forEach(tr => {
            if (tr.querySelector('.faccv-extra-precio-td')) pintarControlesExtra(tr);
        });
        recalc();
    };

    function collectItemsExtra() {
        const out = [];
        let error = null;
        document.querySelectorAll('#faccv_lineas_body tr[data-extra]').forEach(tr => {
            if (error) return;
            const idProd = parseInt(tr.dataset.idprod, 10) || 0;
            if (!idProd) { error = 'Elija el producto de cada ítem adicional o quite la fila vacía.'; return; }
            const cant = num(tr.dataset.cant);
            if (cant <= 0) { error = 'Indique la cantidad de cada ítem adicional.'; return; }
            const idBod = parseInt(tr.dataset.bodega, 10) || null;
            if (tr.dataset.esbien === '1' && !idBod) { error = 'Elija la bodega de los ítems adicionales inventariables: la factura saca de ahí su stock.'; return; }
            const c = cfgFact();
            const nombre = (tr.querySelector('.faccv-extra-prod')?.value || 'ítem adicional');
            if (tr.dataset.esbien === '1') {
                if (c.obligatorio_lotes && !tr.dataset.lote) { error = `${nombre}: elija el lote (la configuración de facturación de la serie lo exige).`; return; }
                if (c.obligatorio_cad && !tr.dataset.cad) { error = `${nombre}: elija un lote con fecha de caducidad (la configuración de facturación de la serie la exige).`; return; }
                if (c.obligatorio_nup && !(tr.dataset.nup || '').trim()) { error = `${nombre}: escriba el NUP / número de serie (la configuración de facturación de la serie lo exige).`; return; }
            }
            out.push({
                id_producto: idProd, id_bodega: idBod, cantidad: cant, precio_unitario: num(tr.dataset.precio), descuento: num(tr.dataset.desc),
                id_impuesto: parseInt(tr.dataset.idimp, 10) || null,
                lote: tr.dataset.lote || null, fecha_caducidad: tr.dataset.cad || null, nup: (tr.dataset.nup || '').trim() || null
            });
        });
        return { items: out, error };
    }

    // ── Descuento por línea en la tabla principal ───────────────────────────
    // El descuento se capea al subtotal bruto de la línea (precio × cantidad), igual
    // que hace el servidor en ConsignacionFacturaService::normalizarDetalles(), que
    // rechaza el documento si el descuento supera ese bruto.
    window.faccvLineaDesc = function (inp) {
        const tr = inp.closest('tr'); if (!tr) return;
        const bruto = round2(num(tr.dataset.precio) * num(tr.dataset.cant));
        let d = num(inp.value);
        if (d < 0) { d = 0; inp.value = '0.00'; }
        if (d > bruto) { d = bruto; inp.value = bruto.toFixed(2); }
        tr.dataset.desc = d;
        const sub = tr.querySelector('.faccv-sub');
        if (sub) sub.textContent = round2(Math.max(0, bruto - d)).toFixed(2);
        recalc();
    };
    window.faccvLineaDescBlur = function (inp) { inp.value = num(inp.value).toFixed(2); };

    // ── Descuento rápido (% o $) — mismo comportamiento que Factura de Venta ──
    // Sirve para las dos tablas del módulo: las filas de la tabla principal (precio y
    // cantidad viven en data-*) y las del sub-modal "Cargar consignación" (viven en
    // inputs). `descCtx()` normaliza ambos casos para que el modal sea uno solo.
    let descModal = null, descTr = null;

    function descCtx(tr) {
        if (!tr) return null;
        const inpCg = tr.querySelector('.cg-desc');
        if (inpCg) return {
            input: inpCg,
            precio: num(tr.querySelector('.cg-precio')?.value),
            cant: num(tr.querySelector('.cg-cant')?.value),
            aplicar: () => faccvCgRowCalc(inpCg)
        };
        const inpLn = tr.querySelector('.faccv-input-desc');
        if (!inpLn) return null;
        return {
            input: inpLn,
            precio: num(tr.dataset.precio),
            cant: num(tr.dataset.cant),
            aplicar: () => faccvLineaDesc(inpLn)
        };
    }

    function descFilas(tr) {
        return tr && tr.querySelector('.cg-desc')
            ? document.querySelectorAll('#faccv_cg_body tr[data-idcd]')
            : document.querySelectorAll(SEL_FILAS);
    }

    window.faccvAbrirDescuento = function (btn) {
        descTr = btn.closest('tr');
        const ctx = descCtx(descTr); if (!ctx) return;
        if (!descModal) descModal = new bootstrap.Modal(document.getElementById('modalFaccvDescuento'));
        const actual = num(ctx.input.value);
        $('faccv_desc_ingreso').value = actual;
        // Si la línea ya trae un descuento, se asume que fue en $; si no, se parte en %.
        $('faccvDescVal').checked  = actual > 0;
        $('faccvDescPorc').checked = actual <= 0;
        $('faccv_desc_todos').checked = false;
        faccvDescCalc();
        descModal.show();
        setTimeout(() => { const i = $('faccv_desc_ingreso'); i.focus(); i.select(); }, 400);
    };

    window.faccvDescCalc = function () {
        const ctx = descCtx(descTr); if (!ctx) return;
        const tipo = document.querySelector('input[name="faccvTipoDesc"]:checked').value;
        const v = num($('faccv_desc_ingreso').value);
        const bruto = ctx.precio * ctx.cant;
        $('faccv_desc_calculado').value = round2(tipo === 'P' ? bruto * (v / 100) : v).toFixed(2);
    };

    window.faccvDescConfirmar = function () {
        const tipo = document.querySelector('input[name="faccvTipoDesc"]:checked').value;
        const v = num($('faccv_desc_ingreso').value);
        if (v < 0) { Swal.fire('Valor inválido', 'El valor no puede ser negativo.', 'warning'); return; }
        const filas = $('faccv_desc_todos').checked ? descFilas(descTr) : [descTr];
        filas.forEach(tr => {
            const c = descCtx(tr);
            if (!c || c.input.disabled || c.input.readOnly) return;
            const d = (tipo === 'P') ? (c.precio * c.cant) * (v / 100) : v;
            c.input.value = round2(d).toFixed(2);
            c.aplicar(); // capea al bruto de la línea y repinta subtotal/totales
        });
        descModal.hide();
    };

    window.faccvQuitar = function (btn) {
        const tr = btn.closest('tr'); const esExtra = !!tr.dataset.extra; const idcd = parseInt(tr.dataset.idcd, 10); tr.remove();
        if (esExtra) cerrarProdDropdown();
        // Solo se libera el id_consignacion_detalle si ya no queda ninguna otra fila con él.
        else if (!document.querySelector(`#faccv_lineas_body tr[data-idcd="${idcd}"]`)) added.delete(idcd);
        if (!$('faccv_lineas_body').children.length) $('faccv_lineas_body').innerHTML = '<tr><td colspan="10" class="text-center text-muted py-4">Use <b>Cargar consignación</b> para agregar productos.</td></tr>';
        const n = contarLineas();
        $('faccv_lineas_info').textContent = n ? n + ' línea(s)' : '';
        recalc();
    };

    function fmtPct(p) { p = num(p); return (p % 1 === 0 ? p.toFixed(0) : p.toFixed(2)) + '%'; }

    function recalc() {
        let bruto = 0, desc = 0, netTotal = 0;
        const grupos = {}; // pct -> { pct, base(net), iva }
        document.querySelectorAll(SEL_FILAS).forEach(tr => {
            const cant = num(tr.dataset.cant), precio = num(tr.dataset.precio), d = num(tr.dataset.desc), pct = num(tr.dataset.porc);
            // Mismo orden de redondeo que el servidor: bruto -> neto (bruto-desc) -> iva,
            // cada uno a centavos, ANTES de acumular. Sumar primero y redondear al final
            // (como se hacía antes) puede diferir en 1 centavo del total ya guardado.
            const b = round2(precio * cant);
            const net = round2(Math.max(0, b - d));
            const iva = round2(net * pct / 100);
            bruto = round2(bruto + b); desc = round2(desc + d); netTotal = round2(netTotal + net);
            const key = pct.toFixed(2);
            if (!grupos[key]) grupos[key] = { pct, base: 0, iva: 0 };
            grupos[key].base = round2(grupos[key].base + net);
            grupos[key].iva  = round2(grupos[key].iva + iva);
        });
        const lista = Object.values(grupos).sort((a, b) => a.pct - b.pct);
        // Configuración de facturación "al subtotal": el IVA de cada tarifa es r2(Σ bases × %),
        // no la suma de los IVA por línea (igual que el servidor y Facturas de Venta).
        if (window.CMG_modoIvaPunto($('faccv_id_punto_emision').value, (window.EMPRESA_CONFIG || {}).calculo_iva) === 'subtotal') {
            lista.forEach(g => { g.iva = round2(round2(g.base) * g.pct / 100); });
        }
        let ivaTotal = 0; lista.forEach(g => ivaTotal = round2(ivaTotal + g.iva));

        $('faccv_tot_subtotal').textContent = bruto.toFixed(2);

        // Subtotales netos por tarifa de IVA (igual que factura).
        const cs = $('faccv_tot_sub_grupos'); cs.innerHTML = '';
        lista.forEach(g => {
            const div = document.createElement('div');
            div.className = 'd-flex justify-content-between align-items-center mb-1 text-muted';
            div.innerHTML = `<span>Subtotal ${fmtPct(g.pct)}</span><span>${g.base.toFixed(2)}</span>`;
            cs.appendChild(div);
        });

        $('faccv_tot_desc').textContent = desc.toFixed(2);

        // IVA por tarifa (solo tarifas > 0 con valor > 0).
        const ci = $('faccv_tot_iva_grupos'); ci.innerHTML = '';
        lista.forEach(g => {
            if (g.pct > 0 && g.iva > 0.0001) {
                const div = document.createElement('div');
                div.className = 'd-flex justify-content-between align-items-center mb-1';
                div.innerHTML = `<span class="text-muted">(+) IVA ${fmtPct(g.pct)}</span><span>${g.iva.toFixed(2)}</span>`;
                ci.appendChild(div);
            }
        });

        $('faccv_tot_total').textContent = round2(netTotal + ivaTotal).toFixed(2);
        $('faccv_count_items').textContent = contarLineas();
    }

    document.addEventListener('click', (e) => {
        if (!e.target.closest('#faccv_cliente_busqueda') && !e.target.closest('#faccv_clientes_dd')) $('faccv_clientes_dd').classList.add('d-none');
        if (!e.target.closest('#faccv_cg_busqueda') && !e.target.closest('#faccv_cg_dd')) { const dd = $('faccv_cg_dd'); if (dd) dd.classList.add('d-none'); }
        if (!e.target.closest('.faccv-extra-prod') && !e.target.closest('#faccv_prod_dd')) cerrarProdDropdown();
    });
    // La lista flotante del buscador de producto no sigue al input si la tabla o el modal hacen scroll.
    document.addEventListener('scroll', (e) => {
        if (e.target && e.target.closest && e.target.closest('#faccv_prod_dd')) return;
        cerrarProdDropdown();
    }, true);
    document.getElementById('modalFacturacionCv').addEventListener('hidden.bs.modal', cerrarProdDropdown);

    // ── Info. Adicional ──────────────────────────────────────────────────────
    window.faccvAgregarInfo = function (concepto, detalle, readonly) {
        const tb = $('faccv_tbody_info');
        const tr = document.createElement('tr'); tr.className = 'row-faccv-info';
        const dis = readonly ? 'readonly' : '';
        // maxlength 300: concepto y detalle van a ventas_adicional (VARCHAR(300) en las dos columnas).
        tr.innerHTML = `
            <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-concepto" style="padding:0 4px;height:22px;font-size:0.78rem;" maxlength="300" placeholder="Concepto..." value="${esc(concepto || '')}" ${dis}></td>
            <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-detalle" style="padding:0 4px;height:22px;font-size:0.78rem;" maxlength="300" placeholder="Detalle..." value="${esc(detalle || '')}" ${dis}></td>
            <td class="p-0 text-center pe-1">${readonly ? '' : `<button type="button" class="btn btn-link btn-sm p-0 m-0 text-danger shadow-none" onclick="this.closest('tr').remove();"><i class="bi bi-x-circle-fill"></i></button>`}</td>`;
        // Siempre antes de la primera fila fija (data-tipo): las fijas van al final.
        const primeraFija = tb.querySelector('tr[data-tipo]');
        if (primeraFija) tb.insertBefore(tr, primeraFija); else tb.appendChild(tr);
        // Fila vacía (botón "Agregar línea"): foco en el concepto. Con concepto
        // prellenado (p. ej. "Observaciones" al abrir el modal) no se roba el foco.
        if (!readonly && !concepto) tr.querySelector('.input-info-concepto').focus();
    };
    function collectInfo() {
        const out = [];
        // Las filas derivadas (Vendedor / Cajero) no se guardan: se arman solas desde
        // la cabecera, aquí y al generar la factura (ver faccvInfoFija). "Observaciones"
        // sí se guarda, como cualquier fila libre, solo si tiene detalle.
        document.querySelectorAll('#faccv_tbody_info .row-faccv-info:not(.faccv-info-derivada)').forEach(tr => {
            const nombre = (tr.querySelector('.input-info-concepto')?.value || '').trim();
            const valor  = (tr.querySelector('.input-info-detalle')?.value || '').trim();
            if (nombre && valor) out.push({ nombre, valor });
        });
        return out;
    }

    // ── Guardar / Generar / Eliminar / Anular ────────────────────────────────

    /**
     * Arma el documento TAL COMO ESTÁ EN PANTALLA. Devuelve null (y avisa) si falta
     * algo obligatorio. Está separado de faccvGuardar() porque "Generar factura"
     * también lo necesita: ver faccvGenerar().
     */
    function faccvPayload() {
        if (!$('faccv_id_cliente').value) { Swal.fire('Atención', 'Seleccione el cliente a facturar.', 'warning'); return null; }
        if (!$('faccv_secuencial').value) { Swal.fire('Atención', 'Falta el secuencial. Configure el punto de emisión.', 'warning'); return null; }
        // «Mostrar nombre del vendedor en la factura» (Reglas de Facturación) lo vuelve obligatorio.
        if (window.EMPRESA_CONFIG && EMPRESA_CONFIG.mostrar_vendedor_factura && !$('faccv_id_vendedor').value) {
            Swal.fire('Atención', 'Seleccione el vendedor: la configuración de facturación exige un vendedor en la factura.', 'warning');
            $('faccv_id_vendedor').focus();
            return null;
        }
        const detalles = [];
        document.querySelectorAll('#faccv_lineas_body tr[data-idcd]').forEach(tr => {
            const c = num(tr.dataset.cant);
            if (c > 0) detalles.push({
                id_consignacion_detalle: parseInt(tr.dataset.idcd, 10),
                cantidad: c,
                precio_unitario: num(tr.dataset.precio),
                descuento: num(tr.dataset.desc)
            });
        });
        if (!detalles.length) { Swal.fire('Atención', 'Indique la cantidad a facturar en al menos una línea de consignación.', 'warning'); return null; }
        const extras = collectItemsExtra();
        if (extras.error) { Swal.fire('Atención', extras.error, 'warning'); return null; }
        return {
            items_extra: extras.items,
            id: $('faccv_id').value || null, fecha_emision: $('faccv_fecha').value,
            serie: $('faccv_serie').value, secuencial: $('faccv_secuencial').dataset.sec || $('faccv_secuencial').value,
            id_punto_emision: $('faccv_id_punto_emision').value, establecimiento: $('faccv_establecimiento').value, punto_emision: $('faccv_punto_emision').value,
            id_cliente: parseInt($('faccv_id_cliente').value, 10), id_vendedor: $('faccv_id_vendedor').value || null,
            observaciones: $('faccv_observaciones').value, info_adicional: collectInfo(),
            dias_credito: parseInt($('faccv_dias_credito').value, 10) || 0,
            plazo_unidad: ($('faccv_plazo_unidad') && $('faccv_plazo_unidad').value) || 'dias',
            pagos_sri: collectPagos(),
            detalles
        };
    }

    /** POST a /store (crear o actualizar). Devuelve {id, msg}; lanza si el servidor rechaza. */
    async function faccvPersistir(payload) {
        const res = await fetch(`${RUTA}/store`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
        const data = await res.json();
        if (!data.ok) throw new Error(data.error || 'Error al guardar');
        return { id: parseInt(data.id, 10) || parseInt($('faccv_id').value, 10) || 0, msg: data.msg };
    }

    window.faccvGuardar = async function () {
        const payload = faccvPayload(); if (!payload) return;
        const btn = $('faccv_btn_guardar'); const orig = btn.innerHTML;
        btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Guardando...';
        try {
            const guardado = await faccvPersistir(payload);
            // NO se cierra el modal: se recarga el documento guardado dentro del modal
            // (queda en modo edición con su id; aparece "Generar factura"). Igual que factura de venta.
            if (typeof cargarGrid === 'function') cargarGrid();
            if (guardado.id > 0) {
                await abrirModalFacturacionVer({ dataset: { row: JSON.stringify({ id: guardado.id, estado: 'borrador' }) } });
            }
            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: guardado.msg || 'Guardado', showConfirmButton: false, timer: 2500, timerProgressBar: true });
        } catch (err) { Swal.fire('Error', err.message, 'error'); }
        finally { btn.disabled = false; btn.innerHTML = orig; }
    };

    window.faccvGenerar = async function () {
        const id = $('faccv_id').value;
        if (!id) { Swal.fire('Atención', 'Guarde el documento primero.', 'warning'); return; }
        const c = await Swal.fire({ title: '¿Generar factura?', html: 'Se <b>guardarán los cambios pendientes</b>, se reingresará la mercadería al inventario y se generará una <b>Factura de Venta</b> al cliente del documento.', icon: 'question', showCancelButton: true, confirmButtonText: 'Sí, generar', cancelButtonText: 'Cancelar' });
        if (!c.isConfirmed) return;
        const btn = $('faccv_btn_generar'); const orig = btn.innerHTML;
        btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Generando...';
        try {
            // Guardar ANTES de generar: generarFacturaAjax solo recibe el id y el servidor
            // factura lo que está en la BASE, así que un descuento (o una línea) editado y
            // no guardado se perdía en silencio. Se omite en los registros generados por un
            // Cambio de productos: sus líneas llevan id_cambio_detalle y actualizar() las
            // reescribiría como líneas normales.
            if (!faccvDeCambio && !$('faccv_btn_guardar').classList.contains('d-none')) {
                const payload = faccvPayload();
                if (!payload) return;                 // el propio faccvPayload() ya avisó
                await faccvPersistir(payload);
            }
            const fd = new FormData(); fd.append('id', id);
            const res = await fetch(`${RUTA}/generarFacturaAjax`, { method: 'POST', body: fd }); const data = await res.json();
            if (!data.ok) throw new Error(data.error || 'No se pudo generar la factura.');
            getModal().hide();
            if (typeof cargarGrid === 'function') cargarGrid();
            const numFactura = (data.data && data.data.numero_factura) ? String(data.data.numero_factura) : '';
            const puedeIrAFacturas = !!(window.FACCV_PERM && window.FACCV_PERM.ver_factura_venta && window.RUTA_MODULO_FACTURA_VENTA && numFactura);
            if (puedeIrAFacturas) {
                // Solo se ofrece si el usuario puede ver Facturas de Venta (bandera calculada en PHP
                // con sus permisos). El listado destino se abre ya filtrado por el número generado.
                const ir = await Swal.fire({
                    icon: 'success', title: 'Factura generada', html: `${data.msg}<br><br>¿Desea ir al módulo de <b>Facturas de Venta</b> para ver la factura?`,
                    showCancelButton: true, confirmButtonText: '<i class="bi bi-receipt me-1"></i> Ir a Facturas de Venta', cancelButtonText: 'Quedarme aquí'
                });
                if (ir.isConfirmed) {
                    window.location.href = `${window.RUTA_MODULO_FACTURA_VENTA}?b=${encodeURIComponent(numFactura)}`;
                    return;
                }
            } else {
                await Swal.fire({ icon: 'success', title: 'Factura generada', text: data.msg, timer: 2400, showConfirmButton: false });
            }
        } catch (err) { Swal.fire('Error', err.message, 'error'); }
        finally { btn.disabled = false; btn.innerHTML = orig; }
    };

    window.faccvDuplicar = async function () {
        const id = $('faccv_id').value; if (!id) return;
        const c = await Swal.fire({ title: '¿Crear nueva facturación?', html: 'Se creará un <b>nuevo borrador</b> copiando el cliente, las formas de pago y las líneas de este documento. Las cantidades se ajustan al saldo facturable disponible.', icon: 'question', showCancelButton: true, confirmButtonText: 'Sí, crear', cancelButtonText: 'Cancelar' });
        if (!c.isConfirmed) return;
        const btn = $('faccv_btn_duplicar'); const orig = btn.innerHTML;
        btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Creando...';
        try {
            const fd = new FormData(); fd.append('id', id);
            const res = await fetch(`${RUTA}/duplicarAjax`, { method: 'POST', body: fd }); const data = await res.json();
            if (!data.ok) throw new Error(data.error || 'No se pudo crear la facturación.');
            if (typeof cargarGrid === 'function') cargarGrid();
            await Swal.fire({ icon: 'success', title: 'Borrador creado', text: data.msg, timer: 1800, showConfirmButton: false });
            await abrirModalFacturacionVer({ dataset: { row: JSON.stringify({ id: data.id, estado: 'borrador' }) } });
        } catch (err) { Swal.fire('Error', err.message, 'error'); }
        finally { btn.disabled = false; btn.innerHTML = orig; }
    };

    window.faccvEliminar = async function () {
        const id = $('faccv_id').value; if (!id) return;
        const c = await Swal.fire({ title: '¿Eliminar documento?', text: 'Se eliminará el borrador.', icon: 'warning', showCancelButton: true, confirmButtonText: 'Sí, eliminar', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc3545' });
        if (!c.isConfirmed) return;
        try {
            const fd = new FormData(); fd.append('id', id);
            const res = await fetch(`${RUTA}/eliminar`, { method: 'POST', body: fd }); const data = await res.json();
            if (!data.ok) throw new Error(data.error || 'Error');
            getModal().hide(); await Swal.fire('Eliminado', data.msg, 'success');
            if (typeof cargarGrid === 'function') cargarGrid();
        } catch (err) { Swal.fire('Error', err.message, 'error'); }
    };

    // ── Acciones documento ───────────────────────────────────────────────────
    window.faccvPdf = function () {
        const id = $('faccv_id').value; if (!id) return Swal.fire('Atención', 'Guarde el documento primero.', 'warning');
        CMG_pdfDocumento(`${RUTA}/pdf?id=${id}`);
    };
    window.faccvExcel = function () {
        const id = $('faccv_id').value; if (!id) return Swal.fire('Atención', 'Guarde el documento primero.', 'warning');
        CMG_descargar(`${RUTA}/excel?id=${id}`);
    };
    window.faccvEmail = async function () {
        const id = $('faccv_id').value; if (!id) return Swal.fire('Atención', 'Guarde el documento primero.', 'warning');
        const { value: correos, isConfirmed } = await Swal.fire({ title: 'Enviar por correo', input: 'text', inputLabel: 'Correo(s) destino, separados por coma.', inputValue: $('faccv_cliente_email').value || '', target: document.getElementById('modalFacturacionCv'), showCancelButton: true, confirmButtonText: 'Enviar', cancelButtonText: 'Cancelar' });
        if (!isConfirmed) return;
        Swal.fire({ title: 'Enviando...', allowOutsideClick: false, target: document.getElementById('modalFacturacionCv'), didOpen: () => Swal.showLoading() });
        try {
            const fd = new FormData(); fd.append('id', id); fd.append('correos', correos || '');
            const res = await fetch(`${RUTA}/enviarCorreoAjax`, { method: 'POST', body: fd }); const data = await res.json();
            Swal.fire(data.ok ? 'Enviado' : 'Error', data.mensaje || '', data.ok ? 'success' : 'error');
        } catch (e) { Swal.fire('Error', 'No se pudo enviar el correo.', 'error'); }
    };
    window.faccvWhatsapp = function () {
        if (!$('faccv_id').value) return Swal.fire('Atención', 'Guarde el documento primero.', 'warning');
        Swal.fire('Info', 'Enviando por WhatsApp...', 'info');
    };
    window.faccvNuevoCliente = function () {
        if (typeof window.abrirModalClienteCrear === 'function') window.abrirModalClienteCrear();
        else Swal.fire('Info', 'Abra el módulo Clientes para registrar uno nuevo.', 'info');
    };

    // ── Pestaña Asiento contable (reversa de la consignación, a costo) ────────
    // Componente compartido (public/js/modulos/asiento_contable_tab.js): muestra el asiento de
    // reingreso registrado —también el histórico migrado enlazado en id_asiento_reingreso— y,
    // con permiso de actualizar en Asientos Contables, deja corregirlo y guardarlo contra el
    // módulo de asientos (período cerrado, cuadre, permisos y auditoría). Sin asiento registrado
    // muestra la vista previa del reingreso o el motivo (getAsientoAjax), como antes.
    let _faccvAsientoTab = null;
    function faccvAsientoTab() {
        // Sin permiso sobre Asientos Contables la pestaña no se renderiza: nada que inicializar.
        if (!$('faccv-asiento-tbody')) return null;
        if (!_faccvAsientoTab && typeof window.crearAsientoTab === 'function') {
            _faccvAsientoTab = window.crearAsientoTab({
                prefijo: 'faccv',
                moduloOrigen: 'FACTURACION_CV',
                previewUrl: `${RUTA}/getAsientoAjax`,
                cuentasUrl: `${window.BASE_URL}/modulos/plan-cuentas/searchAjaxCuentas`,
                asientosUrl: `${window.BASE_URL}/modulos/asientos-contables`
            });
        }
        return _faccvAsientoTab;
    }
    function resetAsiento() {
        if (_faccvAsientoTab) _faccvAsientoTab.limpiar();
    }
    function cargarAsiento() {
        const tab = faccvAsientoTab();
        if (!tab) return;
        const id = $('faccv_id').value;
        if (!id) { tab.limpiar(); return; }
        tab.cargar(id);
    }
    const _faccvAsientoBtn = document.getElementById('faccv-tab-asiento-btn');
    if (_faccvAsientoBtn) _faccvAsientoBtn.addEventListener('shown.bs.tab', cargarAsiento);

    document.addEventListener('clienteGuardado', async (ev) => {
        let ident = '';
        if (ev.detail && ev.detail.data && ev.detail.data.identificacion) ident = String(ev.detail.data.identificacion).trim();
        else { const f = $('cliente_identificacion'); ident = f ? f.value.trim() : ''; }
        if (!ident || ev.detail?.nuevo === false) return; // editar un cliente no cambia la factura
        // Solo con la factura abierta y editable (CLAUDE.md §9, crear al vuelo).
        if (!$('modalFacturacionCv')?.classList.contains('show') || $('faccv_cliente_busqueda')?.disabled) return;
        try {
            const res = await fetch(`${RUTA}/getClientesAjax?q=${encodeURIComponent(ident)}`); const data = await res.json();
            const lista = data.data || []; const match = lista.find(c => String(c.identificacion || '') === ident) || lista[0];
            if (match) faccvSelCliente(match);
        } catch (e) {}
    });
})();
    // Cambiar la fecha del documento puede cambiar su número: con numeración por fecha
    // de emisión (Empresa → Secuenciales), cada periodo lleva su propio correlativo.
    // Se vuelve a pedir la vista previa disparando el 'change' del selector de serie.
    (function _recalcularSecuencialPorFecha() {
        const enganchar = () => {
            const inputFecha = document.getElementById('faccv_fecha');
            const selSerie   = document.getElementById('faccv_select_serie');
            if (!inputFecha || !selSerie) return;
            inputFecha.addEventListener('change', () => {
                if (selSerie.value) selSerie.dispatchEvent(new Event('change'));
            });
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', enganchar);
        } else {
            enganchar();
        }
    })();
</script>
