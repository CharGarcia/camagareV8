<?php

/** @var array $perm */
/** @var string $rutaModulo */
/** @var array $vistaConfig */
?>

<!-- Modal Retención en Ventas -->
<div class="modal fade modal-retv" id="modalRetencionVenta" data-bs-backdrop="static" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title fs-6 fw-bold" id="modalRetvTitulo">
                    <i class="fa-solid fa-file-invoice-dollar text-success me-2"></i>Nueva Retención Recibida
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <form id="formRetencionVenta">
                    <input type="hidden" name="id" id="retv_id">
                    <input type="hidden" name="id_venta" id="retv_id_venta">
                    <input type="hidden" name="origen" id="retv_origen" value="manual">
                    <input type="hidden" name="establecimiento" id="retv_establecimiento">
                    <input type="hidden" name="punto_emision" id="retv_punto_emision">
                    <input type="hidden" name="secuencial" id="retv_secuencial">

                    <!-- Barra de Acciones Superior (mismo estándar que Facturas de Venta / Compras:
                         botones btn-sm px-2 solo con ícono Bootstrap fs-6 y title) -->
                    <div class="px-3 py-2 bg-light border-bottom d-flex gap-1 align-items-center flex-wrap">
                        <?php if ($perm['crear'] ?? false): ?>
                            <button type="button" class="btn btn-outline-success btn-sm px-2" onclick="window.abrirModalCrearCliente()" title="Registrar nuevo cliente">
                                <i class="bi bi-person-plus fs-6"></i>
                            </button>
                        <?php endif; ?>
                        <button type="button" id="retv-btn-pdf"
                                class="btn btn-outline-danger btn-sm px-2 d-none"
                                onclick="window.RETV_descargarPdf()"
                                title="Descargar PDF">
                            <i class="bi bi-file-earmark-pdf fs-6"></i>
                        </button>
                        <button type="button" id="retv-btn-descargar-xml"
                                class="btn btn-outline-secondary btn-sm px-2 d-none"
                                onclick="window.RETV_descargarXml()"
                                title="Descargar XML del documento electrónico">
                            <i class="bi bi-file-earmark-code fs-6"></i>
                        </button>
                        <button type="button" id="retv-btn-excel"
                                class="btn btn-outline-success btn-sm px-2 d-none"
                                onclick="window.RETV_exportarExcel()"
                                title="Descargar Excel">
                            <i class="bi bi-file-earmark-excel fs-6"></i>
                        </button>
                        <!-- Reasignar a otro establecimiento del mismo RUC (solo si el RUC tiene varios). -->
                        <button type="button" id="retv-btn-reasignar-est"
                                class="btn btn-outline-primary btn-sm px-2 d-none"
                                onclick="window.RETV_reasignarEstablecimiento()"
                                title="Reasignar esta retención a otro establecimiento">
                            <i class="bi bi-shop fs-6"></i>
                        </button>
                        <div class="ms-auto" id="retv_estado_badge"></div>
                    </div>

                    <!-- Aviso: el RUC tiene varios establecimientos (reasignación individual / masiva) -->
                    <div id="retv-reasignar-est-aviso" class="alert alert-info d-flex align-items-center gap-2 py-1 px-3 mb-0 rounded-0 border-0 border-bottom d-none">
                        <i class="bi bi-shop"></i>
                        <span class="small" id="retv-reasignar-est-aviso-texto"></span>
                    </div>

                    <!-- Pestañas -->
                    <?php $verAsientoRetv = \App\Helpers\AsientoPestana::puedeVer(); // solo con acceso a Contabilidad → Asientos Contables ?>
                    <div class="d-flex align-items-center bg-light px-3 pt-2">
                        <ul class="nav nav-tabs border-bottom-0 flex-grow-1 tab-pestaña" id="tabsRetencion" role="tablist">
                            <li class="nav-item">
                                <a class="nav-link active py-2 small" id="retv-tab-general-btn" data-bs-toggle="tab" data-bs-target="#retv-tab-general" href="#retv-tab-general" role="tab" style="white-space:nowrap;">
                                    <i class="bi bi-receipt me-1"></i> Retención
                                </a>
                            </li>
                            <?php if ($verAsientoRetv): ?>
                            <li class="nav-item">
                                <a class="nav-link py-2 small" id="retv-tab-asiento-btn" data-bs-toggle="tab" data-bs-target="#retv-tab-asiento" href="#retv-tab-asiento" role="tab" style="white-space:nowrap;">
                                    <i class="bi bi-calculator me-1"></i> Asiento contable
                                </a>
                            </li>
                            <?php endif; ?>
                            <?php // Pestaña Información (pieza común, solo niveles 2 y 3): ver App\Helpers\InformacionRegistro. ?>
                            <?= \App\Helpers\InformacionRegistro::boton('retv', 'py-2 small') ?>
                        </ul>
                        <?php
                        // Mostrar/ocultar pestañas por usuario. Solo se ofrecen las que el usuario puede
                        // ver; el <style> que las oculta lo pinta index.php (renderEstilosPestanasOcultas).
                        $pestanasRetv = ($verAsientoRetv ? ['retv-tab-asiento' => 'Asiento contable'] : [])
                            + \App\Helpers\InformacionRegistro::pestanaConfigurable('retv');
                        ?>
                        <?php if ($pestanasRetv): ?>
                        <div class="ms-auto pb-1">
                            <?= \App\Helpers\PreferenciasHelper::renderDropdownPestanas($pestanasRetv, $vistaConfig ?? [], $rutaModulo) ?>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="tab-content border-top px-3 py-3">
                    <!-- Pestaña Información (solo lectura) -->
                    <?= \App\Helpers\InformacionRegistro::panel('retv', 'modulos/retenciones_ventas', 'retv_id') ?>

                    <div class="tab-pane fade show active" id="retv-tab-general" role="tabpanel">

                        <!-- Datos del comprobante del cliente -->
                        <div class="px-3 py-2 bg-white border-bottom">
                            <div class="row g-2 align-items-end">
                                <!-- Fecha Emisión -->
                                <div class="col-md-2 col-6">
                                    <label class="x-small fw-bold text-muted mb-1">Fecha Emisión <span class="text-danger">*</span></label>
                                    <input type="date" name="fecha_emision" id="retv_fecha_emision"
                                        class="form-control form-control-sm border-primary border-opacity-10 py-0"
                                        style="height:31px;" required
                                        onchange="window.RETV_actualizarPeriodoFiscal(this.value)">
                                </div>

                                <!-- Número de Retención (estab-pto-secuencial con máscara) -->
                                <div class="col-md-2 col-4">
                                    <label class="x-small fw-bold text-muted mb-1">Número de Retención <span class="text-danger">*</span></label>
                                    <input type="text" id="retv_numero_retencion"
                                        class="form-control form-control-sm border-primary border-opacity-25 text-center font-monospace py-0"
                                        style="height:31px;" placeholder="000-000-000000000" maxlength="17"
                                        oninput="window.RETV_aplicarMascaraNumero(this)"
                                        onblur="window.RETV_normalizarNumero(this)">
                                </div>

                                <!-- Período Fiscal -->
                                <div class="col-md-2 col-5">
                                    <label class="x-small fw-bold text-muted mb-1">Período Fiscal <span class="text-danger">*</span></label>
                                    <input type="text" name="periodo_fiscal" id="retv_periodo_fiscal"
                                        class="form-control form-control-sm border-primary border-opacity-25 text-center py-0"
                                        style="height:31px;" placeholder="MM/YYYY" maxlength="7" readonly>
                                </div>

                                <!-- Cliente -->
                                <div class="col-md-6 position-relative">
                                    <label class="x-small fw-bold text-muted mb-1">Cliente <span class="text-danger">*</span></label>
                                    <div class="input-group input-group-sm rounded-pill overflow-hidden border border-primary border-opacity-25">
                                        <span class="input-group-text bg-white border-0 text-primary"><i class="fa-solid fa-magnifying-glass"></i></span>
                                        <input type="text" class="form-control border-0 px-1" id="retv_cliente_search"
                                            placeholder="Buscar por RUC o Razón Social..." autocomplete="off">
                                        <input type="hidden" name="id_cliente" id="retv_id_cliente">
                                    </div>
                                    <div id="retv_cliente_dropdown"
                                        class="list-group shadow dropdown-predictivo position-absolute d-none"
                                        style="z-index:1050;width:100%;max-height:250px;overflow-y:auto;top:55px;"></div>
                                </div>
                            </div>

                            <!-- Información extra del cliente (oculta hasta seleccionar) -->
                            <div id="retv_cliente_info" class="mt-2 small text-muted d-none">
                                <div class="d-flex flex-wrap gap-3 px-2">
                                    <span><i class="fa-solid fa-id-card me-1"></i><span id="retv_lbl_cliente_ruc"></span></span>
                                    <span><i class="fa-solid fa-location-dot me-1"></i><span id="retv_lbl_cliente_direccion"></span></span>
                                    <span><i class="fa-solid fa-envelope me-1"></i><span id="retv_lbl_cliente_email"></span></span>
                                </div>
                            </div>
                        </div>

                        <!-- Líneas de Retención -->
                        <div class="px-3 py-2">
                            <div class="border rounded-3 overflow-hidden bg-white shadow-sm">
                                <div class="table-responsive" style="max-height:350px;">
                                    <?php // Ancho fijo por columna: sin esto, el <select> del tipo de documento ensancha
                                          // la tabla con su opción más larga y aplasta el concepto. ?>
                                    <table class="table table-sm table-detalle mb-0 text-nowrap" style="table-layout:fixed;min-width:1000px;">
                                        <thead>
                                            <tr class="table-light border-bottom">
                                                <th class="ps-3 py-2 small fw-bold text-muted" style="width:130px;">Tipo Doc.</th>
                                                <th class="py-2 small fw-bold text-muted" style="width:140px;">Doc. Sustento</th>
                                                <th class="py-2 small fw-bold text-muted" style="width:115px;">Fecha Doc.</th>
                                                <th class="py-2 small fw-bold text-muted" style="width:70px;">Código</th>
                                                <th class="py-2 small fw-bold text-muted">Concepto</th>
                                                <th class="py-2 small fw-bold text-muted text-center" style="width:75px;">Impuesto</th>
                                                <th class="py-2 small fw-bold text-muted text-end" style="width:115px;">Base Imponible</th>
                                                <th class="py-2 small fw-bold text-muted text-center" style="width:65px;">% Ret.</th>
                                                <th class="py-2 small fw-bold text-muted text-end pe-2" style="width:95px;">Valor Ret.</th>
                                                <th style="width:40px;"></th>
                                            </tr>
                                        </thead>
                                        <tbody id="retv_lineas_body">
                                            <tr id="retv_lineas_empty">
                                                <td colspan="10" class="text-center py-5 text-muted">
                                                    <i class="fa-regular fa-file-lines fs-3 d-block mb-2"></i>Agregue al menos una línea de retención.
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="p-2 border-top bg-light d-flex justify-content-between align-items-center">
                                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-bold" onclick="window.RETV_agregarLinea()">
                                        <i class="fa-solid fa-plus-circle me-1"></i> Agregar línea
                                    </button>
                                    <div class="small fw-bold text-muted pe-3">
                                        Líneas: <span id="retv_count_items">0</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Totales -->
                        <div class="px-3 py-1 border-top bg-light">
                            <div class="row g-2 justify-content-between align-items-start">
                                <div class="col-md-6">
                                    <div id="retv_access_key_container" class="bg-white border rounded p-2 shadow-sm d-none" style="font-size:0.78rem;">
                                        <div class="fw-bold text-muted mb-1"><i class="fa-solid fa-key me-1"></i>Clave de acceso</div>
                                        <div id="retv_access_key" class="font-monospace text-break"></div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="bg-white border rounded p-2 shadow-sm" style="font-size:0.78rem;">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <span class="text-muted">Total Retenido Renta</span>
                                            <span id="retv_lbl_renta" class="fw-bold">$0.00</span>
                                            <input type="hidden" name="total_renta" id="retv_total_renta">
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <span class="text-muted">Total Retenido IVA</span>
                                            <span id="retv_lbl_iva" class="fw-bold">$0.00</span>
                                            <input type="hidden" name="total_iva" id="retv_total_iva">
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <span class="text-muted">Total Retenido ISD</span>
                                            <span id="retv_lbl_isd" class="fw-bold">$0.00</span>
                                            <input type="hidden" name="total_isd" id="retv_total_isd">
                                        </div>
                                        <hr class="my-1 opacity-25">
                                        <div class="d-flex justify-content-between align-items-center bg-light border py-1 px-2 rounded">
                                            <span class="fw-bold" style="font-size:0.82rem;">TOTAL RETENIDO</span>
                                            <span class="fw-bold" style="font-size:1rem;" id="retv_lbl_total">$0.00</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div><!-- /retv-tab-general -->

                    <!-- ── TAB ASIENTO CONTABLE ───────────────── -->
                    <?php if (\App\Helpers\AsientoPestana::puedeVer()): ?>
                    <div class="tab-pane fade" id="retv-tab-asiento" role="tabpanel">
                        <div class="px-3 py-3">
                            <?php $prefijo = 'retv'; require MVC_APP . '/views/partials/asiento_tab.php'; ?>
                        </div>
                    </div><!-- /retv-tab-asiento -->
                    <?php endif; ?>

                    </div><!-- /tab-content -->
                </form>
            </div>

            <!-- Footer del Modal -->
            <div class="modal-footer justify-content-between bg-light border-top p-2">
                <div>
                    <?php if ($perm['eliminar'] ?? false): ?>
                        <button type="button" id="retv-btn-eliminar" class="btn btn-outline-danger btn-sm px-3 d-none" onclick="window.RETV_eliminar()">
                            <i class="bi bi-trash3 me-1"></i> Eliminar
                        </button>
                    <?php endif; ?>
                </div>
                <div>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">
                        <i class="fa-solid fa-xmark me-1"></i>Cerrar
                    </button>
                    <?php if (($perm['crear'] ?? false) || ($perm['actualizar'] ?? false)): ?>
                        <button type="button" id="retv-btn-guardar" class="btn btn-primary px-4 btn-sm" onclick="window.RETV_guardar()">
                            <i class="bi bi-check2-circle me-1"></i> Guardar
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>